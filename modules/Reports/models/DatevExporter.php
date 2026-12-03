<?php

class Reports_DatevExporter_Model
{
    private $db;
    private $settings;
    private $mappings = array();
    private $errors = array();
    private $warnings = array();

    public function __construct()
    {
        require_once 'modules/Settings/Datev/models/Module.php';
        Settings_Datev_Module_Model::ensureSchema();
        $this->db = PearDatabase::getInstance();
        $this->settings = Settings_Datev_Module_Model::getSettings();
        foreach (Settings_Datev_Module_Model::getTaxMappings() as $mapping) {
            $key = $mapping['jurisdiction'].'|'.$this->rateKey($mapping['tax_rate']);
            $this->mappings[$key] = $mapping;
        }
    }

    public function preview($reportId, $periodFrom, $periodTo)
    {
        $this->resetMessages();
        $this->validateSettings();
        $invoiceIds = $this->getInvoiceIds($reportId);
        $invoices = $this->loadInvoices($invoiceIds, $periodFrom, $periodTo);
        $rows = $this->buildBookingRows($invoices);
        $debtors = $this->buildDebtorRows($invoices);
        $previouslyExported = $this->getPreviouslyExportedInvoiceIds(array_keys($invoices));
        if ($previouslyExported) {
            $this->warnings[] = count($previouslyExported).' invoice(s) were exported before.';
        }
        return array(
            'invoice_ids' => array_keys($invoices),
            'invoice_count' => count($invoices),
            'booking_count' => count($rows),
            'debtor_count' => count($debtors),
            'previously_exported' => $previouslyExported,
            'errors' => array_values(array_unique($this->errors)),
            'warnings' => array_values(array_unique($this->warnings)),
        );
    }

    public function export($reportId, $periodFrom, $periodTo, $allowReexport)
    {
        $preview = $this->preview($reportId, $periodFrom, $periodTo);
        if (!$allowReexport && $preview['previously_exported']) {
            $preview['errors'][] = 'Previously exported invoices require explicit confirmation.';
        }
        if ($preview['errors']) {
            throw new RuntimeException(implode("\n", $preview['errors']));
        }
        if (!$preview['invoice_count']) {
            throw new RuntimeException('The report and period do not contain invoices.');
        }
        $invoices = $this->loadInvoices($preview['invoice_ids'], $periodFrom, $periodTo);
        $rows = $this->buildBookingRows($invoices);
        $debtors = $this->buildDebtorRows($invoices);
        if ($this->errors) {
            throw new RuntimeException(implode("\n", array_values(array_unique($this->errors))));
        }
        $csv = $this->renderCsv($rows, $periodFrom, $periodTo);
        $debtorCsv = $this->renderDebtorCsv($debtors, $periodFrom);
        return array(
            'invoices' => $invoices,
            'rows' => $rows,
            'csv' => $csv,
            'debtors' => $debtors,
            'debtor_csv' => $debtorCsv,
        );
    }

    public function recordExport($reportId, $periodFrom, $periodTo, $filename, $csv, array $invoiceIds,
        $bookingCount, $userId, array $documentGuids = array())
    {
        $this->db->startTransaction();
        try {
            $this->db->pquery(
                'INSERT INTO berli_datev_export '
                .'(report_id,user_id,period_from,period_to,filename,invoice_count,booking_count,sha256,created_at) '
                .'VALUES (?,?,?,?,?,?,?,?,?)',
                array((int) $reportId, (int) $userId, $periodFrom, $periodTo, $filename,
                    count($invoiceIds), (int) $bookingCount, hash('sha256', $csv), date('Y-m-d H:i:s'))
            );
            $exportId = $this->db->getLastInsertID();
            foreach ($invoiceIds as $invoiceId) {
                $this->db->pquery(
                    'INSERT INTO berli_datev_export_invoice (export_id,invoice_id,document_guid) VALUES (?,?,?)',
                    array($exportId, (int) $invoiceId,
                        isset($documentGuids[$invoiceId]) ? $documentGuids[$invoiceId] : null)
                );
            }
            $this->db->completeTransaction();
        } catch (Throwable $exception) {
            $this->db->database->FailTrans();
            $this->db->completeTransaction();
            throw $exception;
        }
    }

    public function getSettings()
    {
        return $this->settings;
    }

    public function getCanonicalDocumentGuids(array $invoiceIds)
    {
        if (!$invoiceIds) {
            return array();
        }
        $result = $this->db->pquery(
            'SELECT invoice_id, document_guid FROM berli_datev_export_invoice '
            .'WHERE invoice_id IN ('.generateQuestionMarks($invoiceIds).') '
            .'AND document_guid IS NOT NULL AND document_guid <> ? ORDER BY invoice_id, export_id',
            array_merge($invoiceIds, array(''))
        );
        $guids = array();
        while ($row = $this->db->fetchByAssoc($result)) {
            $invoiceId = (int) $row['invoice_id'];
            if (!isset($guids[$invoiceId])) {
                $guids[$invoiceId] = (string) $row['document_guid'];
            }
        }
        return $guids;
    }

    public function renderCsvWithDocumentLinks(array $rows, $periodFrom, $periodTo, array $documentGuids)
    {
        foreach ($rows as &$row) {
            $invoiceId = isset($row['invoice_id']) ? (int) $row['invoice_id'] : 0;
            if (!$invoiceId || empty($documentGuids[$invoiceId])) {
                throw new RuntimeException('A DATEV document link is missing for a booking row.');
            }
            $row['document_guid'] = $documentGuids[$invoiceId];
        }
        unset($row);
        return $this->renderCsv($rows, $periodFrom, $periodTo);
    }

    private function validateSettings()
    {
        if (!preg_match('/\A\d{4,7}\z/', (string) $this->settings['advisor_number'])) {
            $this->errors[] = 'DATEV advisor number is missing or invalid.';
        }
        if (!preg_match('/\A\d{1,10}\z/', (string) $this->settings['client_number'])) {
            $this->errors[] = 'DATEV client number is missing or invalid.';
        }
        if (!preg_match('/\A[A-Z]{3}\z/', (string) $this->settings['base_currency'])) {
            $this->errors[] = 'DATEV base currency is invalid.';
        }
        if (!in_array((int) $this->settings['ledger_length'], range(4, 8), true)) {
            $this->errors[] = 'DATEV G/L account length is invalid.';
        }
    }

    private function getInvoiceIds($reportId)
    {
        $report = Reports_Record_Model::getInstanceById((int) $reportId);
        if (!$report || $report->getPrimaryModule() !== 'Invoice') {
            $this->errors[] = 'DATEV export is only available for invoice reports.';
            return array();
        }
        $sql = $report->getReportSQL(false, 'PDF');
        $result = $this->db->pquery($sql, array());
        if (!$result) {
            $this->errors[] = 'The invoice report could not be evaluated.';
            return array();
        }
        $ids = array();
        while ($row = $this->db->fetchByAssoc($result)) {
            foreach ($row as $key => $value) {
                if (strtolower($key) === 'invoice_lbl_action' || strtolower($key) === 'invoice_id') {
                    if (ctype_digit((string) $value) && Users_Privileges_Model::isPermitted('Invoice', 'DetailView', $value)) {
                        $ids[(int) $value] = (int) $value;
                    }
                    break;
                }
            }
        }
        return array_values($ids);
    }

    private function loadInvoices(array $invoiceIds, $periodFrom, $periodTo)
    {
        if (!$invoiceIds) {
            return array();
        }
        if (!$this->validDate($periodFrom) || !$this->validDate($periodTo) || $periodFrom > $periodTo) {
            $this->errors[] = 'The DATEV export period is invalid.';
            return array();
        }
        $vatExpression = $this->accountVatExpression();
        $sql = 'SELECT i.*, ce.label AS invoice_label, a.accountid, a.accountname, a.account_no, '
            .'a.datev_debtor_account, a.phone AS account_phone, a.email1 AS account_email, '
            .'a.website AS account_website, a.fax AS account_fax, '
            .$vatExpression.' AS datev_vat_id, iba.bill_country, ci.currency_code, '
            .'aba.bill_street AS account_bill_street, aba.bill_pobox AS account_bill_pobox, '
            .'aba.bill_code AS account_bill_code, aba.bill_city AS account_bill_city, '
            .'aba.bill_country AS account_bill_country, '
            .'ipr.lineitem_id, ipr.productid, ipr.quantity, ipr.listprice, ipr.discount_percent AS item_discount_percent, '
            .'ipr.discount_amount AS item_discount_amount, ipr.tax1, ipr.tax2, ipr.tax3, '
            .'itemce.setype AS item_type, p.productname, p.datev_revenue_account AS product_revenue_account, '
            .'s.servicename, s.datev_revenue_account AS service_revenue_account, '
            .'ship.shtax1, ship.shtax2, ship.shtax3 '
            .'FROM vtiger_invoice i '
            .'INNER JOIN vtiger_crmentity ce ON ce.crmid=i.invoiceid AND ce.deleted=0 '
            .'LEFT JOIN vtiger_account a ON a.accountid=i.accountid '
            .'LEFT JOIN vtiger_accountscf acf ON acf.accountid=a.accountid '
            .'LEFT JOIN vtiger_accountbillads aba ON aba.accountaddressid=a.accountid '
            .'LEFT JOIN vtiger_invoicebillads iba ON iba.invoicebilladdressid=i.invoiceid '
            .'LEFT JOIN vtiger_currency_info ci ON ci.id=i.currency_id '
            .'LEFT JOIN vtiger_inventoryproductrel ipr ON ipr.id=i.invoiceid '
            .'LEFT JOIN vtiger_crmentity itemce ON itemce.crmid=ipr.productid AND itemce.deleted=0 '
            .'LEFT JOIN vtiger_products p ON p.productid=ipr.productid AND itemce.setype="Products" '
            .'LEFT JOIN vtiger_service s ON s.serviceid=ipr.productid AND itemce.setype="Services" '
            .'LEFT JOIN vtiger_inventoryshippingrel ship ON ship.id=i.invoiceid '
            .'WHERE i.invoiceid IN ('.generateQuestionMarks($invoiceIds).') AND i.invoicedate BETWEEN ? AND ? '
            .'ORDER BY i.invoicedate, i.invoice_no, ipr.sequence_no';
        $params = $invoiceIds;
        $params[] = $periodFrom;
        $params[] = $periodTo;
        $result = $this->db->pquery($sql, $params);
        if (!$result) {
            $this->errors[] = 'Invoice accounting data could not be loaded. Run the database updater first.';
            return array();
        }
        $invoices = array();
        while ($row = $this->db->fetchByAssoc($result)) {
            $id = (int) $row['invoiceid'];
            if (!isset($invoices[$id])) {
                $invoices[$id] = $row;
                $invoices[$id]['lines'] = array();
            }
            if (!empty($row['lineitem_id'])) {
                $invoices[$id]['lines'][] = $row;
            }
        }
        return $invoices;
    }

    private function buildBookingRows(array $invoices)
    {
        $rows = array();
        foreach ($invoices as $invoice) {
            foreach ($this->buildInvoiceRows($invoice) as $row) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    private function buildDebtorRows(array $invoices)
    {
        $rows = array();
        $accountIds = array();
        $debtorAccounts = array();
        foreach ($invoices as $invoice) {
            $accountId = isset($invoice['accountid']) ? (int) $invoice['accountid'] : 0;
            if (!$accountId || isset($accountIds[$accountId])) {
                continue;
            }
            $accountIds[$accountId] = true;
            if (!Users_Privileges_Model::isPermitted('Accounts', 'DetailView', $accountId)) {
                $this->errors[] = 'The account for invoice '.$invoice['invoice_no'].' is not accessible.';
                continue;
            }

            $resolution = $this->resolveDebtorAccount($invoice);
            if ($resolution['source'] === 'collective') {
                $this->warnings[] = 'Account '.$invoice['accountname'].' is not included in DATEV master data because its invoices use the collective debtor account.';
                continue;
            }
            if ($resolution['account'] === '') {
                $this->errors[] = 'Account '.$invoice['accountname'].' has no individual DATEV debtor account.';
                continue;
            }
            if (isset($debtorAccounts[$resolution['account']])
                && $debtorAccounts[$resolution['account']] !== $accountId) {
                $this->errors[] = 'DATEV debtor account '.$resolution['account'].' is assigned to multiple accounts.';
                continue;
            }
            $debtorAccounts[$resolution['account']] = $accountId;
            $rows[] = $this->buildDebtorRow($invoice, $resolution['account']);
        }
        return $rows;
    }

    private function buildDebtorRow(array $invoice, $debtorAccount)
    {
        $name = $this->cleanText($invoice['accountname'], 50);
        if ($name === '') {
            $this->errors[] = 'DATEV debtor account '.$debtorAccount.' has no company name.';
        }
        $country = $this->datevCountryCode($invoice['account_bill_country']);
        $missing = array();
        foreach (array(
            'account_bill_street' => 'street',
            'account_bill_code' => 'postal code',
            'account_bill_city' => 'city',
            'account_bill_country' => 'country',
        ) as $field => $label) {
            if (trim((string) $invoice[$field]) === '') {
                $missing[] = $label;
            }
        }
        if (trim((string) $invoice['account_bill_country']) !== '' && $country === '') {
            $missing[] = 'valid ISO country';
        }
        if ($missing) {
            $this->warnings[] = 'Account '.$name.' has incomplete DATEV master data: '.implode(', ', array_unique($missing)).'.';
        }

        $vat = strtoupper(preg_replace('/[^A-Z0-9]/', '', html_entity_decode(
            (string) $invoice['datev_vat_id'], ENT_QUOTES | ENT_HTML5, 'UTF-8'
        )));
        $euCountry = '';
        $euVatId = '';
        if ($vat !== '') {
            if (preg_match('/\A([A-Z]{2})([A-Z0-9]{2,13})\z/', $vat, $matches)
                && in_array($matches[1], self::euCountries(), true)) {
                $euCountry = $matches[1];
                $euVatId = $matches[2];
            } else {
                $this->warnings[] = 'Account '.$name.' has an invalid EU VAT ID for DATEV master data.';
            }
        }

        $street = $this->cleanText($invoice['account_bill_street'], 36);
        $postOfficeBox = $this->cleanText($invoice['account_bill_pobox'], 10);
        return array(
            'account' => $debtorAccount,
            'name' => $name,
            'short_name' => $this->cleanText($name, 15),
            'eu_country' => $euCountry,
            'eu_vat_id' => $euVatId,
            'address_type' => $street !== '' ? 'STR' : ($postOfficeBox !== '' ? 'PF' : ''),
            'street' => $street,
            'post_office_box' => $postOfficeBox,
            'postal_code' => $this->cleanText($invoice['account_bill_code'], 10),
            'city' => $this->cleanText($invoice['account_bill_city'], 30),
            'country' => $country,
            'phone' => $this->optionalDebtorText($invoice['account_phone'], 60, $name, 'Telefon'),
            'email' => $this->optionalDebtorText($invoice['account_email'], 60, $name, 'E-Mail'),
            'website' => $this->optionalDebtorText($invoice['account_website'], 60, $name, 'Internet'),
            'fax' => $this->optionalDebtorText($invoice['account_fax'], 60, $name, 'Fax'),
            'customer_number' => $this->cleanText($invoice['account_no'], 15),
        );
    }

    private function buildInvoiceRows(array $invoice)
    {
        $invoiceNo = trim((string) $invoice['invoice_no']);
        if (!preg_match('/\A[A-Za-z0-9_$&%*+\-\/]{1,36}\z/', $invoiceNo)) {
            $this->errors[] = 'Invoice '.$invoiceNo.' has a DATEV-incompatible invoice number.';
        }
        if (in_array($invoice['invoicestatus'], array('Cancel', 'Cancelled'), true)) {
            $this->errors[] = 'Cancelled invoice '.$invoiceNo.' cannot be exported.';
        }
        if (!empty($invoice['datev_reverse_charge'])) {
            $this->errors[] = 'Invoice '.$invoiceNo.' is marked as a section 13b/reverse-charge transaction, which is not supported in DATEV export version 1.';
        }
        $debtor = $this->debtorAccount($invoice, $invoiceNo);
        if ($debtor === '') {
            $this->errors[] = 'Invoice '.$invoiceNo.' has no DATEV debtor account.';
        }
        $jurisdiction = $this->jurisdiction($invoice['bill_country'], $invoice['datev_vat_id'], $invoiceNo);
        $lineNetTotal = 0.0;
        $prepared = array();
        foreach ($invoice['lines'] as $line) {
            $net = (float) $line['quantity'] * (float) $line['listprice'];
            if ($line['item_discount_amount'] !== null && $line['item_discount_amount'] !== '') {
                $net -= (float) $line['item_discount_amount'];
            } elseif ((float) $line['item_discount_percent'] !== 0.0) {
                $net -= $net * (float) $line['item_discount_percent'] / 100;
            }
            $rate = round((float) $line['tax1'] + (float) $line['tax2'] + (float) $line['tax3'], 3);
            $override = $line['item_type'] === 'Services'
                ? $line['service_revenue_account'] : $line['product_revenue_account'];
            $prepared[] = array('line' => $line, 'net' => $net, 'rate' => $rate, 'override' => $override);
            $lineNetTotal += $net;
        }
        if (!$prepared) {
            $this->errors[] = 'Invoice '.$invoiceNo.' has no line items.';
            return array();
        }
        $discount = (float) $invoice['discount_amount'];
        if ($discount == 0.0 && (float) $invoice['discount_percent'] != 0.0) {
            $discount = $lineNetTotal * (float) $invoice['discount_percent'] / 100;
        }
        $buckets = array();
        foreach ($prepared as $item) {
            $net = $item['net'];
            if ($lineNetTotal != 0.0 && $discount != 0.0) {
                $net -= $discount * ($item['net'] / $lineNetTotal);
            }
            $mapping = $this->mapping($jurisdiction, $item['rate'], $invoiceNo);
            $account = $this->accountNumber($item['override'], $mapping ? $mapping['revenue_account'] : '');
            if ($account === '') {
                $this->errors[] = 'Invoice '.$invoiceNo.' has no revenue account for '.$item['rate'].'% tax.';
            }
            $key = $account.'|'.$this->rateKey($item['rate']).'|'.($mapping ? $mapping['bu_key'] : '');
            if (!isset($buckets[$key])) {
                $buckets[$key] = array('account' => $account, 'rate' => $item['rate'],
                    'bu_key' => $mapping ? $mapping['bu_key'] : '', 'gross' => 0.0);
            }
            $buckets[$key]['gross'] += $net * (1 + $item['rate'] / 100);
        }

        $shipping = (float) $invoice['s_h_amount'];
        if ($shipping != 0.0) {
            $shippingRate = round((float) $invoice['shtax1'] + (float) $invoice['shtax2'] + (float) $invoice['shtax3'], 3);
            $mapping = $this->mapping($jurisdiction, $shippingRate, $invoiceNo);
            $shippingAccount = $this->accountNumber($this->settings['shipping_account'], $mapping ? $mapping['revenue_account'] : '');
            if ($shippingAccount === '') {
                $this->errors[] = 'Invoice '.$invoiceNo.' has shipping charges but no shipping account.';
            }
            $key = $shippingAccount.'|'.$this->rateKey($shippingRate).'|'.($mapping ? $mapping['bu_key'] : '');
            if (!isset($buckets[$key])) {
                $buckets[$key] = array('account' => $shippingAccount, 'rate' => $shippingRate,
                    'bu_key' => $mapping ? $mapping['bu_key'] : '', 'gross' => 0.0);
            }
            $buckets[$key]['gross'] += $shipping * (1 + $shippingRate / 100);
        }

        $bucketTotal = 0.0;
        foreach ($buckets as $bucket) {
            $bucketTotal += $bucket['gross'];
        }
        $difference = round((float) $invoice['total'] - $bucketTotal, 2);
        if (abs($difference) <= 0.02 && $buckets) {
            $lastKey = array_key_last($buckets);
            $buckets[$lastKey]['gross'] += $difference;
        } elseif ($difference != 0.0) {
            $adjustmentAccount = $this->accountNumber($this->settings['adjustment_account']);
            if ($adjustmentAccount === '') {
                $this->errors[] = 'Invoice '.$invoiceNo.' has an unmapped adjustment of '.number_format($difference, 2, '.', '').'.';
            } else {
                $buckets[$adjustmentAccount.'|0.000|'] = array(
                    'account' => $adjustmentAccount, 'rate' => 0, 'bu_key' => '', 'gross' => $difference,
                );
            }
        }

        $credit = $invoice['invoicestatus'] === 'Credit Invoice';
        $result = array();
        foreach ($buckets as $bucket) {
            if (round($bucket['gross'], 2) == 0.0) {
                continue;
            }
            $amount = abs(round($bucket['gross'], 2));
            $currency = strtoupper((string) $invoice['currency_code']);
            $conversionRate = (float) $invoice['conversion_rate'];
            if ($currency !== $this->settings['base_currency'] && $conversionRate <= 0) {
                $this->errors[] = 'Invoice '.$invoiceNo.' has an invalid foreign-currency conversion rate.';
            }
            $result[] = array(
                'invoice_id' => (int) $invoice['invoiceid'],
                'amount' => $amount,
                'side' => $credit ? 'H' : 'S',
                'currency' => $currency === $this->settings['base_currency'] ? '' : $currency,
                'rate' => $currency === $this->settings['base_currency'] ? '' : $conversionRate,
                'base_amount' => $currency === $this->settings['base_currency'] || $conversionRate <= 0
                    ? '' : round($amount / $conversionRate, 2),
                'base_currency' => $currency === $this->settings['base_currency'] ? '' : $this->settings['base_currency'],
                'account' => $debtor,
                'counter_account' => $bucket['account'],
                'bu_key' => $bucket['bu_key'],
                'document_date' => date('dm', strtotime($invoice['invoicedate'])),
                'document_number' => $invoiceNo,
                'due_date' => empty($invoice['duedate']) ? '' : date('dmy', strtotime($invoice['duedate'])),
                'text' => $this->bookingText($invoice['accountname'], $invoiceNo),
                'eu_vat_id' => $jurisdiction === 'eu' ? strtoupper(preg_replace('/\s+/', '', $invoice['datev_vat_id'])) : '',
                'eu_rate' => $jurisdiction === 'eu' ? $bucket['rate'] : '',
                'tax_rate' => $bucket['rate'],
            );
        }
        return $result;
    }

    private function renderCsv(array $rows, $periodFrom, $periodTo)
    {
        $fiscalStart = $this->fiscalStartForPeriod($periodFrom);
        $header = array(
            $this->text('EXTF'), 700, 21, $this->text('Buchungsstapel'), 13,
            date('YmdHis').'000', '', $this->text($this->settings['origin_code']), $this->text(''), $this->text(''),
            $this->settings['advisor_number'], $this->settings['client_number'], $fiscalStart,
            (int) $this->settings['ledger_length'], str_replace('-', '', $periodFrom), str_replace('-', '', $periodTo),
            $this->text('berliCRM DATEV Export'), $this->text($this->settings['origin_code']), 1, 0, 0,
            $this->text($this->settings['base_currency']), '', $this->text(''), '', '', $this->text($this->chartCode()),
            '', '', $this->text(''), $this->text(''),
        );
        $lines = array($this->csvLine($header));
        $columns = self::bookingColumns();
        $lines[] = implode(';', array_map(array($this, 'quote'), $columns));
        foreach ($rows as $row) {
            $values = array_fill(0, count($columns), '');
            $this->setColumn($values, $columns, 'Umsatz (ohne Soll/Haben-Kz)', $this->number($row['amount']));
            $this->setColumn($values, $columns, 'Soll-/Haben-Kennzeichen', $this->text($row['side']));
            $this->setColumn($values, $columns, 'WKZ Umsatz', $this->text($row['currency']));
            $this->setColumn($values, $columns, 'Kurs', $row['rate'] === '' ? '' : $this->number($row['rate'], 6));
            $this->setColumn($values, $columns, 'Basis-Umsatz', $row['base_amount'] === '' ? '' : $this->number($row['base_amount']));
            $this->setColumn($values, $columns, 'WKZ Basis-Umsatz', $this->text($row['base_currency']));
            $this->setColumn($values, $columns, 'Konto', $row['account']);
            $this->setColumn($values, $columns, 'Gegenkonto (ohne BU-Schlüssel)', $row['counter_account']);
            $this->setColumn($values, $columns, 'BU-Schlüssel', $this->text($row['bu_key']));
            $this->setColumn($values, $columns, 'Belegdatum', $row['document_date']);
            $this->setColumn($values, $columns, 'Belegfeld 1', $this->text($row['document_number']));
            $this->setColumn($values, $columns, 'Belegfeld 2', $this->text($row['due_date']));
            $this->setColumn($values, $columns, 'Buchungstext', $this->text($row['text']));
            if (!empty($row['document_guid'])) {
                $this->setColumn($values, $columns, 'Beleglink',
                    $this->text('BEDI "'.$row['document_guid'].'"'));
            }
            $this->setColumn($values, $columns, 'EU-Land u. UStID (Bestimmung)', $this->text($row['eu_vat_id']));
            $this->setColumn($values, $columns, 'EU-Steuersatz (Bestimmung)', $row['eu_rate'] === '' ? '' : $this->number($row['eu_rate']));
            $this->setColumn($values, $columns, 'Festschreibung', 0);
            $lines[] = $this->csvLine($values);
        }
        $utf8 = implode("\r\n", $lines)."\r\n";
        $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $utf8);
        if ($encoded === false) {
            throw new RuntimeException('DATEV character encoding failed.');
        }
        return $encoded;
    }

    public function renderDebtorCsv(array $rows, $periodFrom)
    {
        $header = array(
            $this->text('EXTF'), 700, 16, $this->text('Debitoren/Kreditoren'), 5,
            date('YmdHis').'000', '', $this->text($this->settings['origin_code']), $this->text(''), $this->text(''),
            $this->settings['advisor_number'], $this->settings['client_number'],
            $this->fiscalStartForPeriod($periodFrom), (int) $this->settings['ledger_length'], '', '',
            $this->text('Debitorenstammdaten'), $this->text(''), '', '', '', $this->text(''), '', $this->text(''),
            '', '', $this->text($this->chartCode()), '', '', $this->text(''), $this->text(''),
        );
        $columns = self::debtorColumns();
        $lines = array($this->csvLine($header));
        $lines[] = implode(';', array_map(array($this, 'quote'), $columns));
        foreach ($rows as $row) {
            $values = array_fill(0, count($columns), '');
            $this->setColumn($values, $columns, 'Konto', $row['account']);
            $this->setColumn($values, $columns, 'Name (Adressattyp Unternehmen)', $this->text($row['name']));
            $this->setColumn($values, $columns, 'Adressattyp', $this->text('2'));
            $this->setColumn($values, $columns, 'Kurzbezeichnung', $this->text($row['short_name']));
            $this->setColumn($values, $columns, 'EU-Land', $this->text($row['eu_country']));
            $this->setColumn($values, $columns, 'EU-UStID', $this->text($row['eu_vat_id']));
            $this->setColumn($values, $columns, 'Adressart', $this->text($row['address_type']));
            $this->setColumn($values, $columns, 'Straße', $this->text($row['street']));
            $this->setColumn($values, $columns, 'Postfach', $this->text($row['post_office_box']));
            $this->setColumn($values, $columns, 'Postleitzahl', $this->text($row['postal_code']));
            $this->setColumn($values, $columns, 'Ort', $this->text($row['city']));
            $this->setColumn($values, $columns, 'Land', $this->text($row['country']));
            $this->setColumn($values, $columns, 'Kennz. Korrespondenzadresse', 1);
            $this->setColumn($values, $columns, 'Telefon', $this->text($row['phone']));
            $this->setColumn($values, $columns, 'E-Mail', $this->text($row['email']));
            $this->setColumn($values, $columns, 'Internet', $this->text($row['website']));
            $this->setColumn($values, $columns, 'Fax', $this->text($row['fax']));
            $this->setColumn($values, $columns, 'Kunden-/Lief.-Nr.', $this->text($row['customer_number']));
            $lines[] = $this->csvLine($values);
        }
        $utf8 = implode("\r\n", $lines)."\r\n";
        $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $utf8);
        if ($encoded === false) {
            throw new RuntimeException('DATEV debtor master data character encoding failed.');
        }
        return $encoded;
    }

    public static function bookingColumns()
    {
        return array(
            'Umsatz (ohne Soll/Haben-Kz)', 'Soll-/Haben-Kennzeichen', 'WKZ Umsatz', 'Kurs', 'Basis-Umsatz',
            'WKZ Basis-Umsatz', 'Konto', 'Gegenkonto (ohne BU-Schlüssel)', 'BU-Schlüssel', 'Belegdatum',
            'Belegfeld 1', 'Belegfeld 2', 'Skonto', 'Buchungstext', 'Postensperre', 'Diverse Adressnummer',
            'Geschäftspartnerbank', 'Sachverhalt', 'Zinssperre', 'Beleglink', 'Beleginfo - Art 1',
            'Beleginfo - Inhalt 1', 'Beleginfo - Art 2', 'Beleginfo - Inhalt 2', 'Beleginfo - Art 3',
            'Beleginfo - Inhalt 3', 'Beleginfo - Art 4', 'Beleginfo - Inhalt 4', 'Beleginfo - Art 5',
            'Beleginfo - Inhalt 5', 'Beleginfo - Art 6', 'Beleginfo - Inhalt 6', 'Beleginfo - Art 7',
            'Beleginfo - Inhalt 7', 'Beleginfo - Art 8', 'Beleginfo - Inhalt 8', 'KOST1 - Kostenstelle',
            'KOST2 - Kostenstelle', 'Kost-Menge', 'EU-Land u. UStID (Bestimmung)', 'EU-Steuersatz (Bestimmung)',
            'Abw. Versteuerungsart', 'Sachverhalt L+L', 'Funktionsergänzung L+L', 'BU 49 Hauptfunktionstyp',
            'BU 49 Hauptfunktionsnummer', 'BU 49 Funktionsergänzung', 'Zusatzinformation - Art 1',
            'Zusatzinformation- Inhalt 1', 'Zusatzinformation - Art 2', 'Zusatzinformation- Inhalt 2',
            'Zusatzinformation - Art 3', 'Zusatzinformation- Inhalt 3', 'Zusatzinformation - Art 4',
            'Zusatzinformation- Inhalt 4', 'Zusatzinformation - Art 5', 'Zusatzinformation- Inhalt 5',
            'Zusatzinformation - Art 6', 'Zusatzinformation- Inhalt 6', 'Zusatzinformation - Art 7',
            'Zusatzinformation- Inhalt 7', 'Zusatzinformation - Art 8', 'Zusatzinformation- Inhalt 8',
            'Zusatzinformation - Art 9', 'Zusatzinformation- Inhalt 9', 'Zusatzinformation - Art 10',
            'Zusatzinformation- Inhalt 10', 'Zusatzinformation - Art 11', 'Zusatzinformation- Inhalt 11',
            'Zusatzinformation - Art 12', 'Zusatzinformation- Inhalt 12', 'Zusatzinformation - Art 13',
            'Zusatzinformation- Inhalt 13', 'Zusatzinformation - Art 14', 'Zusatzinformation- Inhalt 14',
            'Zusatzinformation - Art 15', 'Zusatzinformation- Inhalt 15', 'Zusatzinformation - Art 16',
            'Zusatzinformation- Inhalt 16', 'Zusatzinformation - Art 17', 'Zusatzinformation- Inhalt 17',
            'Zusatzinformation - Art 18', 'Zusatzinformation- Inhalt 18', 'Zusatzinformation - Art 19',
            'Zusatzinformation- Inhalt 19', 'Zusatzinformation - Art 20', 'Zusatzinformation- Inhalt 20',
            'Stück', 'Gewicht', 'Zahlweise', 'Forderungsart', 'Veranlagungsjahr', 'Zugeordnete Fälligkeit',
            'Skontotyp', 'Auftragsnummer', 'Buchungstyp', 'USt-Schlüssel (Anzahlungen)', 'EU-Land (Anzahlungen)',
            'Sachverhalt L+L (Anzahlungen)', 'EU-Steuersatz (Anzahlungen)', 'Erlöskonto (Anzahlungen)',
            'Herkunft-Kz', 'Buchungs GUID', 'KOST-Datum', 'SEPA-Mandatsreferenz', 'Skontosperre',
            'Gesellschaftername', 'Beteiligtennummer', 'Identifikationsnummer', 'Zeichnernummer', 'Postensperre bis',
            'Bezeichnung SoBil-Sachverhalt', 'Kennzeichen SoBil-Buchung', 'Festschreibung', 'Leistungsdatum',
            'Datum Zuord. Steuerperiode', 'Fälligkeit', 'Generalumkehr (GU)', 'Steuersatz', 'Land',
            'Abrechnungsreferenz', 'BVV-Position', 'EU-Land u. UStID (Ursprung)', 'EU-Steuersatz (Ursprung)',
            'Abw. Skontokonto'
        );
    }

    public static function debtorColumns()
    {
        $columns = array(
            'Konto', 'Name (Adressattyp Unternehmen)', 'Unternehmensgegenstand',
            'Name (Adressattyp natürl. Person)', 'Vorname (Adressattyp natürl. Person)',
            'Name (Adressattyp keine Angabe)', 'Adressattyp', 'Kurzbezeichnung', 'EU-Land', 'EU-UStID',
            'Anrede', 'Titel/Akad. Grad', 'Adelstitel', 'Namensvorsatz', 'Adressart', 'Straße', 'Postfach',
            'Postleitzahl', 'Ort', 'Land', 'Versandzusatz', 'Adresszusatz', 'Abweichende Anrede',
            'Abw. Zustellbezeichnung 1', 'Abw. Zustellbezeichnung 2', 'Kennz. Korrespondenzadresse',
            'Adresse Gültig von', 'Adresse Gültig bis', 'Telefon', 'Bemerkung (Telefon)', 'Telefon GL',
            'Bemerkung (Telefon GL)', 'E-Mail', 'Bemerkung (E-Mail)', 'Internet', 'Bemerkung (Internet)',
            'Fax', 'Bemerkung (Fax)', 'Sonstige', 'Bemerkung (Sonstige)',
        );
        for ($bank = 1; $bank <= 5; ++$bank) {
            $columns = array_merge($columns, self::debtorBankColumns($bank));
        }
        $columns = array_merge($columns, array(
            'Leerfeld', 'Briefanrede', 'Grußformel', 'Kunden-/Lief.-Nr.', 'Steuernummer', 'Sprache',
            'Ansprechpartner', 'Vertreter', 'Sachbearbeiter', 'Diverse-Konto', 'Ausgabeziel',
            'Währungssteuerung', 'Kreditlimit (Debitor)', 'Zahlungsbedingung',
            'Fälligkeit in Tagen (Debitor)', 'Skonto in Prozent (Debitor)', 'Kreditoren-Ziel 1 Tg.',
            'Kreditoren-Skonto 1 %', 'Kreditoren-Ziel 2 Tg.', 'Kreditoren-Skonto 2 %',
            'Kreditoren-Ziel 3 Brutto Tg.', 'Kreditoren-Ziel 4 Tg.', 'Kreditoren-Skonto 4 %',
            'Kreditoren-Ziel 5 Tg.', 'Kreditoren-Skonto 5 %', 'Mahnung', 'Kontoauszug', 'Mahntext 1',
            'Mahntext 2', 'Mahntext 3', 'Kontoauszugstext', 'Mahnlimit Betrag', 'Mahnlimit %',
            'Zinsberechnung', 'Mahnzinssatz 1', 'Mahnzinssatz 2', 'Mahnzinssatz 3', 'Lastschrift',
            'Leerfeld', 'Mandantenbank', 'Zahlungsträger',
        ));
        for ($field = 1; $field <= 15; ++$field) {
            $columns[] = 'Indiv. Feld '.$field;
        }
        $columns = array_merge($columns, array(
            'Abweichende Anrede (Rechnungsadresse)', 'Adressart (Rechnungsadresse)',
            'Straße (Rechnungsadresse)', 'Postfach (Rechnungsadresse)',
            'Postleitzahl (Rechnungsadresse)', 'Ort (Rechnungsadresse)', 'Land (Rechnungsadresse)',
            'Versandzusatz (Rechnungsadresse)', 'Adresszusatz (Rechnungsadresse)',
            'Abw. Zustellbezeichnung 1 (Rechnungsadresse)', 'Abw. Zustellbezeichnung 2 (Rechnungsadresse)',
            'Adresse Gültig von (Rechnungsadresse)', 'Adresse Gültig bis (Rechnungsadresse)',
        ));
        for ($bank = 6; $bank <= 10; ++$bank) {
            $columns = array_merge($columns, self::debtorBankColumns($bank));
        }
        $columns[] = 'Nummer Fremdsystem';
        $columns[] = 'Insolvent';
        for ($mandate = 1; $mandate <= 10; ++$mandate) {
            $columns[] = 'SEPA-Mandatsreferenz '.$mandate;
        }
        return array_merge($columns, array(
            'Verknüpftes OPOS-Konto', 'Mahnsperre bis', 'Lastschriftsperre bis', 'Zahlungssperre bis',
            'Gebührenberechnung', 'Mahngebühr 1', 'Mahngebühr 2', 'Mahngebühr 3',
            'Pauschalenberechnung', 'Verzugspauschale 1', 'Verzugspauschale 2', 'Verzugspauschale 3',
            'Alternativer Suchname', 'Status', 'Anschrift manuell geändert (Korrespondenzadresse)',
            'Anschrift individuell (Korrespondenzadresse)',
            'Anschrift manuell geändert (Rechnungsadresse)',
            'Anschrift individuell (Rechnungsadresse)', 'Fristberechnung bei Debitor', 'Mahnfrist 1',
            'Mahnfrist 2', 'Mahnfrist 3', 'Letzte Frist',
        ));
    }

    private static function debtorBankColumns($bank)
    {
        return array(
            'Bankleitzahl '.$bank, 'Bankbezeichnung '.$bank, 'Bank-Kontonummer '.$bank,
            'Länderkennzeichen '.$bank, 'IBAN-Nr. '.$bank, 'Leerfeld', 'SWIFT-Code '.$bank,
            'Abw. Kontoinhaber '.$bank, 'Kennz. Hauptbankverb. '.$bank,
            'Bankverb '.$bank.' Gültig von', 'Bankverb '.$bank.' Gültig bis',
        );
    }

    private function jurisdiction($country, $vatId, $invoiceNo)
    {
        $country = $this->normalizeCountry($country);
        $own = $this->ownCountry();
        if ($country === '' || $country === $own) {
            return 'domestic';
        }
        if (in_array($country, self::euCountries(), true)) {
            if (!preg_match('/\A[A-Z]{2}[A-Z0-9]{6,14}\z/', strtoupper(preg_replace('/\s+/', '', (string) $vatId)))) {
                $this->errors[] = 'Invoice '.$invoiceNo.' is an EU transaction without a valid EU VAT ID.';
            }
            return 'eu';
        }
        $this->errors[] = 'Invoice '.$invoiceNo.' is a third-country transaction, which is not supported in DATEV export version 1.';
        return 'domestic';
    }

    private function mapping($jurisdiction, $rate, $invoiceNo)
    {
        $key = $jurisdiction.'|'.$this->rateKey($rate);
        if (!isset($this->mappings[$key])) {
            $this->errors[] = 'Invoice '.$invoiceNo.' uses unmapped tax rate '.$rate.'% for '.$jurisdiction.'.';
            return null;
        }
        return $this->mappings[$key];
    }

    private function accountNumber($primary, $fallback = '')
    {
        $value = preg_replace('/\D/', '', trim((string) $primary));
        if ($value === '') {
            $value = preg_replace('/\D/', '', trim((string) $fallback));
        }
        return strlen($value) <= 9 ? $value : '';
    }

    private function debtorAccount(array $invoice, $invoiceNo)
    {
        $resolution = $this->resolveDebtorAccount($invoice);
        if ($resolution['source'] === 'collective') {
            $this->warnings[] = 'Invoice '.$invoiceNo.' uses the configured collective debtor account because the customer has no DATEV debtor account.';
        }
        return $resolution['account'];
    }

    private function resolveDebtorAccount(array $invoice)
    {
        if (!empty($this->settings['derive_debtor_from_account_no'])) {
            $numericAccountNumber = preg_replace('/\D/', '', (string) $invoice['account_no']);
            if ($numericAccountNumber !== '' && (int) $numericAccountNumber < 70000) {
                return array(
                    'account' => (string) ((int) $numericAccountNumber + 10000),
                    'source' => 'generated',
                );
            }
        }

        $debtor = $this->accountNumber($invoice['datev_debtor_account']);
        if ($debtor !== '') {
            return array('account' => $debtor, 'source' => 'account');
        }
        $debtor = $this->accountNumber($this->settings['collective_debtor']);
        return array('account' => $debtor, 'source' => $debtor === '' ? 'none' : 'collective');
    }

    private function accountVatExpression()
    {
        $field = (string) $this->settings['vat_id_field'];
        $result = $this->db->pquery(
            'SELECT tablename,columnname FROM vtiger_field WHERE fieldname=? AND tabid=(SELECT tabid FROM vtiger_tab WHERE name=?)',
            array($field, 'Accounts')
        );
        if (!$this->db->num_rows($result)) {
            $this->warnings[] = 'Configured EU VAT ID field was not found; SIC Code is used.';
            return 'a.siccode';
        }
        $table = $this->db->query_result($result, 0, 'tablename');
        $column = $this->db->query_result($result, 0, 'columnname');
        if ($table === 'vtiger_account') {
            return 'a.`'.str_replace('`', '', $column).'`';
        }
        if ($table === 'vtiger_accountscf') {
            return 'acf.`'.str_replace('`', '', $column).'`';
        }
        $this->warnings[] = 'Configured EU VAT ID field uses an unsupported table; SIC Code is used.';
        return 'a.siccode';
    }

    private function ownCountry()
    {
        $result = $this->db->pquery('SELECT country FROM vtiger_organizationdetails ORDER BY organization_id LIMIT 1', array());
        return $this->db->num_rows($result) ? $this->normalizeCountry($this->db->query_result($result, 0, 'country')) : 'DE';
    }

    private function normalizeCountry($country)
    {
        $value = strtoupper(trim((string) $country));
        $map = array('DEUTSCHLAND' => 'DE', 'GERMANY' => 'DE', 'ÖSTERREICH' => 'AT', 'AUSTRIA' => 'AT',
            'FRANKREICH' => 'FR', 'FRANCE' => 'FR', 'NIEDERLANDE' => 'NL', 'NETHERLANDS' => 'NL',
            'BELGIEN' => 'BE', 'BELGIUM' => 'BE', 'ITALIEN' => 'IT', 'ITALY' => 'IT',
            'SPANIEN' => 'ES', 'SPAIN' => 'ES', 'POLEN' => 'PL', 'POLAND' => 'PL');
        if (isset($map[$value])) {
            return $map[$value];
        }
        return preg_match('/\A[A-Z]{2}\z/', $value) ? $value : $value;
    }

    private function datevCountryCode($country)
    {
        $value = $this->normalizeCountry($country);
        return preg_match('/\A[A-Z]{2}\z/', $value) ? $value : '';
    }

    private static function euCountries()
    {
        return array('AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','EL','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE');
    }

    private function getPreviouslyExportedInvoiceIds(array $invoiceIds)
    {
        if (!$invoiceIds) {
            return array();
        }
        $result = $this->db->pquery(
            'SELECT DISTINCT invoice_id FROM berli_datev_export_invoice WHERE invoice_id IN ('.generateQuestionMarks($invoiceIds).')',
            $invoiceIds
        );
        $ids = array();
        while ($row = $this->db->fetchByAssoc($result)) {
            $ids[] = (int) $row['invoice_id'];
        }
        return $ids;
    }

    private function fiscalStartForPeriod($periodFrom)
    {
        $year = (int) substr($periodFrom, 0, 4);
        $monthDay = substr($periodFrom, 5, 2).substr($periodFrom, 8, 2);
        if ($monthDay < $this->settings['fiscal_year_start']) {
            --$year;
        }
        return $year.$this->settings['fiscal_year_start'];
    }

    private function bookingText($accountName, $invoiceNo)
    {
        $accountName = html_entity_decode((string) $accountName, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[\x00-\x1F\x7F\p{Z}]+/u', ' ', trim($accountName.' '.$invoiceNo));
        return mb_substr($value, 0, 60, 'UTF-8');
    }

    private function cleanText($value, $maxLength)
    {
        $value = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[\x00-\x1F\x7F\p{Z}]+/u', ' ', trim($value));
        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }

    private function optionalDebtorText($value, $maxLength, $accountName, $fieldName)
    {
        $value = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[\x00-\x1F\x7F\p{Z}]+/u', ' ', trim($value));
        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            $this->warnings[] = 'Account '.$accountName.': DATEV field '.$fieldName.' exceeds '
                .$maxLength.' characters and was left empty.';
            return '';
        }
        return $value;
    }

    private function chartCode()
    {
        return preg_match('/\ASKR(\d{2})\z/', (string) $this->settings['chart'], $matches)
            ? $matches[1] : '';
    }

    private function validDate($value)
    {
        $date = DateTime::createFromFormat('!Y-m-d', (string) $value);
        return $date && $date->format('Y-m-d') === $value;
    }

    private function rateKey($rate)
    {
        return number_format((float) $rate, 3, '.', '');
    }

    private function resetMessages()
    {
        $this->errors = array();
        $this->warnings = array();
    }

    private function number($value, $decimals = 2)
    {
        return number_format((float) $value, $decimals, ',', '');
    }

    private function text($value)
    {
        return array('text' => (string) $value);
    }

    private function quote($value)
    {
        return '"'.str_replace('"', '""', (string) $value).'"';
    }

    private function csvLine(array $values)
    {
        $fields = array();
        foreach ($values as $value) {
            if (is_array($value) && array_key_exists('text', $value)) {
                $fields[] = $this->quote($value['text']);
            } else {
                $fields[] = (string) $value;
            }
        }
        return implode(';', $fields);
    }

    private function setColumn(array &$values, array $columns, $name, $value)
    {
        $index = array_search($name, $columns, true);
        if ($index !== false) {
            $values[$index] = $value;
        }
    }
}
