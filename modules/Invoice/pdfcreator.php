<?php

/*********************************************************************************
** The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  crm-now, www.crm-now.com
* Portions created by crm-now are Copyright (C)  crm-now c/o im-netz Neue Medien GmbH.
* All Rights Reserved.
 *
 ********************************************************************************/
//
// this file is included wherever a PDF is needed ... and then the function createpdffile() is called
//
use Sprain\SwissQrBill as QrBill;
use Symfony\Component\Intl\Countries;

/**
 * Four arguments retain UI defaults. A fifth format selects non-streaming storage.
 * The caller owns the returned file; intermediate e-invoice files are per call.
 */
function createpdffile($idnumber, $purpose = '', $path = __DIR__ . '/', $current_id = '', $format = null)
{
    if ($format !== null && (!is_string($format) || !in_array($format, ['pdf', 'zugferd', 'xrechnung'], true) || $purpose !== 'save')) {
        throw new InvalidArgumentException('Stored format requires save and pdf, zugferd or xrechnung.');
    }
    if ($purpose === 'ExportZugferd') {
        $purpose = 'print';
        $format = 'zugferd';
    }
    if ($format !== null && $format !== 'pdf' && !is_dir('vendor/horstoeko')) {
        throw new RuntimeException('The installed horstoeko e-invoice library is required.');
    }
    if ($format !== null && $purpose === 'save') {
        $resolvedPath = realpath($path);
        if ($resolvedPath === false || !is_dir($resolvedPath) || !is_writable($resolvedPath)) {
            throw new RuntimeException('Stored invoice destination must be a writable directory.');
        }
        // TCPDF's file:// wrapper requires an absolute local path.
        $path = rtrim($resolvedPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    }
    $xmlFile = null;
    if ($format !== 'pdf' && is_dir('vendor/horstoeko')) {
        $xmlFile = tempnam(sys_get_temp_dir(), 'berli-invoice-');
        if ($xmlFile === false) {
            throw new RuntimeException('Cannot allocate an e-invoice temporary file.');
        }
    }
    try {
        return berli_renderInvoiceFile($idnumber, $purpose, $path, $current_id, $format, $xmlFile);
    } finally {
        foreach ([$xmlFile, $xmlFile ? $xmlFile . '.pdf' : null, $xmlFile ? $xmlFile . '.watermark.pdf' : null] as $file) {
            if ($file !== null && is_file($file)) {
                unlink($file);
            }
        }
    }
}

function berli_renderInvoiceFile($idnumber, $purpose, $path, $current_id, $format, $eInvoiceXmlFile)
{
    global $qr_feature; // hast to be set in config.inc.php
    global $upload_badext;

    // needed for e-invoice extension
    $eInvoice = false;
    if ($format !== 'pdf' && is_dir('vendor/horstoeko')) {
        $eInvoice = true;
        require_once('vendor/autoload.php');
        // e-invoice settings from config.inc.php
        global $default_export_e_invoice, $e_invoice_watermark_pdf;
        if (empty($default_export_e_invoice)) {
            $default_export_e_invoice = 'zugferd'; // defaults to zugferd
        }
    }
    if (!is_dir('vendor/tecnickcom/tcpdf')) {
        require_once('libraries/tcpdf/tcpdf.php');
        require_once('libraries/tcpdf/config/tcpdf_config.php');
    } else {
        if (!defined('PDF_MARGIN_FOOTER')) {
            define('PDF_MARGIN_FOOTER', 40);
        }
    }
    require_once('modules/Invoice/Invoice.php');
    require_once('modules/Invoice/pdf_templates/footer.php');
    require_once('include/database/PearDatabase.php');
    require_once('include/utils/InventoryUtils.php');
    require_once('modules/Pdfsettings/helpers/PDFutils.php');

    // try to auto-set $qr_feature if not already set in config.inc.php
    if (!isset($qr_feature)) {
        /*
        if (is_dir('vendor/sprain/swiss-qr-bill')) {
            $qr_feature = true;
        } else {
            $qr_feature = false;
        }
        */
        $qr_feature = false;
    }

    global $FOOTER_PAGE, $default_font, $font_size_footer, $NUM_FACTURE_NAME, $pdf_strings, $quote_no, $footer_margin;

    // these vars for company details will be set as globals later on ...
    $pdfGlobals = [
        'org_management' => 'management',
        'org_irsname' => 'irsname', // Internal Revenue Service (Tax Authority)
        'org_name' => 'organizationname',
        'org_address' => 'address',
        'org_city' => 'city',
        'org_code' => 'code',
        'org_country' => 'country',
        'org_vatid' => 'vatid',
        'org_state' => 'state',
        'org_taxid' => 'tax_id',
        'org_phone' => 'phone',
        'org_website' => 'website',
        'org_fax' => 'fax',
        'logo_name' => 'logoname',
        'bank_name' => 'bankname',
        'bank_street' => 'bankstreet',
        'bank_city' => 'bankcity',
        'bank_zip' => 'bankzip',
        'bank_country' => 'bankcountry',
        'bank_account' => 'bankaccount',
        'bank_routing' => 'bankrouting',
        'bank_iban' => 'bankiban',
        'bank_swift' => 'bankswift',
    ];

    global $ORG_POSITION, $VAR_PAGE, $VAR_OF, $invoice_status;
    //bank information - labels from language files
    global $ACCOUNT_NUMBER, $ROUTING_NUMBER, $SWIFT_NUMBER, $IBAN_NUMBER;
    global $columns, $logoradio, $logo_name, $footerradio, $pageradio;
    global $adb, $app_strings, $focus, $current_user, $invoice_no, $purposefooter;
    $module = 'Invoice';

    //get the stored configuration values
    $pdf_config_details = getAllPDFDetails('Invoice');
    //set font
    $default_font = getTCPDFFontsname($pdf_config_details['fontid']);
    if ($default_font == '') {
        $default_font = 'freesans';
    }
    $font_size_header = $pdf_config_details['fontsizeheader'];
    $font_size_address = $pdf_config_details['fontsizeaddress'];
    $font_size_body = $pdf_config_details['fontsizebody'];
    $font_size_footer = $pdf_config_details['fontsizefooter'];

    //get users data
    //select language file
    include_once("modules/Invoice/language/" . $pdf_config_details['pdflang'] . ".lang.pdf.php");

    //footer: store purpose
    $purposefooter = $purpose;

    //internal number
    $id = $idnumber;

    //retreiving the Invoice  info
    $focus = new Invoice();
    $focus->retrieve_entity_info($id, "Invoice");

    // get several values from the account: account name, buyer reference, account number
    $sql = "select accountname, buyerreference, account_no, siccode, email1, phone from vtiger_account where accountid = ?";
    $acc_result = $adb->pquery($sql, [$focus->column_fields['account_id']]);
    $account_name = decode_html($adb->query_result($acc_result, 0, 'accountname'));
    $account_no = decode_html($adb->query_result($acc_result, 0, 'account_no'));
    $buyer_reference = trim(decode_html($adb->query_result($acc_result, 0, 'buyerreference')));
    if ($buyer_reference == '') {
        $buyer_reference = $account_no;
    }
    $account_email = decode_html($adb->query_result($acc_result, 0, 'email1'));
    $siccode = trim(decode_html((string) $adb->query_result($acc_result, 0, 'siccode')));

    $invoice_no = $focus->column_fields['invoice_no'];
    $storedDeliveryDate = $focus->column_fields['deliveryperiod'] ?? '';
    $deliveryDate = DateTimeImmutable::createFromFormat('!Y-m-d', $storedDeliveryDate);
    $deliveryDateDisplay = '';
    if ($deliveryDate && $deliveryDate->format('Y-m-d') === $storedDeliveryDate) {
        $deliveryDateDisplay = str_replace('-', '.', (string) getValidDisplayDate($storedDeliveryDate));
    } else {
        $deliveryDate = null;
    }
    $invoice_buyer_purchaseorder_no = $focus->column_fields['vtiger_purchaseorder']; // buyer purchase order number
    //file_put_contents('logs/ep4812.log', sprintf('%s %s %s', __LINE__, $invoice_no, $invoice_buyer_purchaseorder_no) . PHP_EOL, FILE_APPEND);
    //set currency format
    $sql = "select currency_symbol, currency_code from vtiger_currency_info where id= ?";
    $curr_result = $adb->pquery($sql, [$focus->column_fields['currency_id']]);
    $currency_symbol = $adb->query_result($curr_result, 0, 'currency_symbol');
    $currency_code = $adb->query_result($curr_result, 0, 'currency_code');
    switch ($currency_code) {
        //European Format
        case "EUR":
            $decimal_precision = 2;
            $decimals_separator = ',';
            $thousands_separator = '.';
            break;
            //US Format
        case "USD":
            $decimal_precision = 2;
            $decimals_separator = '.';
            $thousands_separator = ',';
            break;
            // CANADA Format
        case "CAD":
            $decimal_precision = 2;
            $decimals_separator = '.';
            $thousands_separator = ',';
            break;
        default:
            $decimal_precision = 2;
            $decimals_separator = ',';
            $thousands_separator = '.';
            break;
    }
    if (isset($current_user->currency_decimal_separator)) {
        $decimals_separator = $current_user->currency_decimal_separator;
    }

    if (isset($current_user->currency_grouping_separator)) {
        $thousands_separator = $current_user->currency_grouping_separator;
    }

    // credit note?
    $invoice_status = $focus->column_fields["invoicestatus"];
    $isSelfBilledInvoice = $invoice_status === Invoice::STATUS_SELF_BILLED;
    $isCreditDocument = $isSelfBilledInvoice || $invoice_status === 'Credit Invoice';
    $showPaymentQr = $qr_feature && !$isSelfBilledInvoice;
    if ($isSelfBilledInvoice) {
        $requestedEInvoice = $purpose === 'ExportXML' || in_array($format, ['xrechnung', 'zugferd'], true);
        if ($requestedEInvoice && !$eInvoice) {
            throw new RuntimeException('The installed horstoeko e-invoice library is required.');
        }
        $eInvoice = $requestedEInvoice;
        if ($eInvoice) {
            require_once 'modules/Invoice/models/SelfBilling.php';
        }
    }
    // set pdf information
    if ($invoice_status == 'Credit Invoice') {
        $doc_name = 'CREDIT';
        $invoiceTypeCode = 381;
        $invoiceReferenceNo = $focus->column_fields["inv_no_reference"]; // reference to original invoice number TT1452
        $signMultiplier = -1;
    } else {
        $doc_name = $isSelfBilledInvoice ? 'SELF_BILLED' : 'FACTURE';
        $invoiceTypeCode = $isSelfBilledInvoice ? 389 : 380;
        $invoiceReferenceNo = '';
        $signMultiplier = 1;
    }

    // get invoice date
    $invoice_date = $focus->column_fields["invoicedate"];
    $invoice_date = (string) getValidDisplayDate($invoice_date);
    $invoice_date = str_replace("-", ".", $invoice_date);

    //number of lines after headline
    $space_headline = $pdf_config_details['space_headline'];

    //display logo?
    $logoradio = $pdf_config_details['logoradio'];

    //get PO name
    $poname = $pdf_config_details['poname'];

    // get client id
    $clientid = $pdf_config_details['clientid'];

    //display summary?
    $summaryradio = $pdf_config_details['summaryradio'];

    //display footer?
    $footerradio = $pdf_config_details['footerradio'];
    //display footer page number?
    $pageradio = $pdf_config_details['pageradio'];
    // get company, tax and bank information from settings
    $organizationDetails = InventoryPdfGenerator::organizationDetails(true);

    //
    // using array of pdf globals to assign company
    // values to global variables for later use
    //
    foreach ($pdfGlobals as $key => $value) {
        if (array_key_exists($value, $organizationDetails)) {
            $GLOBALS[$key] = $organizationDetails[$value];
        } else {
            // if no company information is set, set a default value
            $GLOBALS[$key] = "$value not set";
        }
        global $$key; // set var as global
    }

    // get owner information
    $ownerDetails = InventoryPdfGenerator::ownerDetails($idnumber, $org_phone);
    $owner_lastname = $ownerDetails['last_name'];
    $owner_firstname = $ownerDetails['first_name'];
    $owner_id = $ownerDetails['id'];
    $owner_phone = $ownerDetails['phone'];
    $owner_mail = $ownerDetails['email'];
    $owner_title = $ownerDetails['title'];
    //display owner?
    $owner = $pdf_config_details['owner'];
    //display owner phone#?
    $ownerphone = $pdf_config_details['ownerphone'];
    //to display at product description based on tax type
    $gproddetails = InventoryPdfGenerator::productDetailMask($pdf_config_details, 'gprod');
    $iproddetails = InventoryPdfGenerator::productDetailMask($pdf_config_details, 'iprod');

    // SO Requisition Nummer
    $requisition_no = $focus->column_fields['vtiger_purchaseorder'];
    // CustomerMark
    $customermark = $focus->column_fields['customerno'];
    // get related Sales Order infomation (modified time)
    $salesorder_id = $focus->column_fields['salesorder_id'];

    if ($focus->column_fields["hdnTaxType"] == "individual") {
        $product_taxes = 'true';
    } else {
        $product_taxes = 'false';
    }

    // **************** BEGIN POPULATE DATA ********************
    $account_id = $focus->column_fields['account_id'];

    $valid_till = $focus->column_fields["duedate"];
    if ($valid_till != '') {
        $valid_till = getValidDisplayDate($valid_till);
    }
    $valid_till = str_replace("-", ".", $valid_till);

    $bill_street = decode_html($focus->column_fields["bill_street"]);
    $bill_city = decode_html($focus->column_fields["bill_city"]);
    $bill_state = decode_html($focus->column_fields["bill_state"]);
    $bill_code = decode_html($focus->column_fields["bill_code"]);
    $bill_country = decode_html($focus->column_fields["bill_country"]);

    //format contact name
    $contact_name = decode_html(getContactforPDF($focus->column_fields["contact_id"]));
    //get department of contact or account, contact wins
    $contact_department = '';
    //get contact department
    if (trim($focus->column_fields["contact_id"]) != '') {
        $sql = "select * from vtiger_contactdetails where contactid= ?";
        $result = $adb->pquery($sql, [$focus->column_fields["contact_id"]]);
        $contact_department = decode_html(trim($adb->query_result($result, 0, "department")));
        $contact_firstname = decode_html(trim($adb->query_result($result, 0, "firstname")));
        $contact_lastname = decode_html(trim($adb->query_result($result, 0, "lastname")));
        $contact_salutation = decode_html(trim($adb->query_result($result, 0, "salutation")));
    }
    //get account department
    if ($contact_department == '' and trim($account_id) != '') {
        $sql = "select * from vtiger_account where accountid= ?";
        $result = $adb->pquery($sql, [$account_id]);
        $contact_department = decode_html(trim($adb->query_result($result, 0, "tickersymbol")));
    }

    $ship_street = $focus->column_fields["ship_street"];
    $ship_city = $focus->column_fields["ship_city"];
    $ship_state = $focus->column_fields["ship_state"];
    $ship_code = $focus->column_fields["ship_code"];
    $ship_country = $focus->column_fields["ship_country"];

    // condition field for last page
    $conditions = decode_html($focus->column_fields["terms_conditions"]);
    // description field for first page
    $invoiceDescription = str_replace('$invoice-deliveryperiod$', $deliveryDateDisplay, (string) $focus->column_fields['description']);
    $description = str_replace(
        ['$contacts-salutation$', '$contacts-lastname$', '$contacts-firstname$'],
        [$contact_salutation, $contact_lastname, $contact_firstname],
        decode_html($invoiceDescription)
    );

    // ************************ BEGIN POPULATE DATA ***************************
    //get the Associated Products for this Invoice
    $invoice_received = (float) $focus->column_fields['received'];
    $focus->id = $focus->column_fields["record_id"];
    $associated_products = getAssociatedProducts("Invoice", $focus);
    $num_products = count($associated_products);

    //This $final_details array will contain the final total, discount, Group Tax, S&H charge, S&H taxes and adjustment
    $final_details = $associated_products[1]['final_details'];

    //getting the Net Total
    $price_subtotal = $final_details["hdnSubTotal"];
    $price_subtotal_formated = number_format($price_subtotal, $decimal_precision, $decimals_separator, $thousands_separator);

    //Final discount amount/percentage
    $discount_amount = $final_details["discountTotal_final"];
    $discount_percent = $final_details["discount_percentage_final"];

    if ($discount_amount != "" and $discount_amount != "0.00") {
        $price_discount = $signMultiplier * $discount_amount;
        $price_discount_formated = number_format($price_discount, $decimal_precision, $decimals_separator, $thousands_separator);
    } elseif ($discount_percent != "" and $discount_percent != "0.00") {
        //This will be displayed near Discount label
        $final_price_discount_percent = "(" . number_format($discount_percent, $decimal_precision, $decimals_separator, $thousands_separator) . " %)";
        $price_discount = ($discount_percent * $final_details["hdnSubTotal"]) / 100;
        $price_discount_formated = number_format($price_discount, $decimal_precision, $decimals_separator, $thousands_separator);
    } else {
        $price_discount = "0.00";
    }
    // calculate netto price
    $nettoprice = $price_subtotal - $price_discount;
    $nettoprice_formated = number_format($nettoprice, $decimal_precision, $decimals_separator, $thousands_separator);
    //Adjustment
    $price_adjustment = $final_details["adjustment"];
    $price_adjustment_formated = number_format($price_adjustment, $decimal_precision, $decimals_separator, $thousands_separator);
    //Grand Total
    $price_total = $final_details["grandTotal"];
    $price_total_formated = number_format($price_total, $decimal_precision, $decimals_separator, $thousands_separator);

    // Calculate the summarized tax for every invoice that is not using
    // individual line taxes. Older/imported invoices can have an empty tax
    // type even though their calculated final details contain valid taxes.
    if (($focus->column_fields['hdnTaxType'] ?? '') !== 'individual') {
        $group_tax_total = $final_details['tax_totalamount'];
        // old code before TT2092 (not shure, if really ok now)
        // $group_tax_total = $signMultiplier * $final_details['tax_totalamount'];
        $price_salestax = $group_tax_total;
        $price_salestax_formated = number_format($price_salestax, $decimal_precision, $decimals_separator, $thousands_separator);
        $group_total_tax_percent = '0.00';
        $group_tax_details = $final_details['taxes'];
        for ($i = 0; $i < count($group_tax_details); $i++) {
            $group_total_tax_percent = $group_total_tax_percent + $group_tax_details[$i]['percentage'];
        }
    }

    //S&H amount
    $sh_amount = $signMultiplier * $final_details['shipping_handling_charge'];
    $price_shipping_formated = number_format($sh_amount, $decimal_precision, $decimals_separator, $thousands_separator);

    //S&H taxes
    $sh_tax_details = $final_details['sh_taxes'] ?? [];    
    $sh_tax_percent = '0.00';
    for ($i = 0; $i < count($sh_tax_details); $i++) {
        $sh_tax_percent = $sh_tax_percent + $sh_tax_details[$i]['percentage'];
    }
    $sh_tax_amount = $signMultiplier * $final_details['shtax_totalamount'];
    $price_shipping_tax = number_format($sh_tax_amount, $decimal_precision, $decimals_separator, $thousands_separator);

    //to calculate the individuel tax amounts included we should get all available taxes and then retrieve the corresponding tax values
    $tax_details = getAllTaxes('available');
    $numer_of_tax_types = count($tax_details);
    for ($tax_count = 0; $tax_count < count($tax_details); $tax_count++) {
        $taxtype_listings['taxname' . $tax_count] = $tax_details[$tax_count]['taxname'];
        $taxtype_listings['percentage' . $tax_count] = $tax_details[$tax_count]['percentage'];
        $taxtype_listings['value' . $tax_count] = '0';
    }

    //Population of current date
    $addyear = strtotime("+0 year");
    if ($purpose == 'customerportal') {
        $dat_fmt = (($owner_id->date_format == '') ? ('dd-mm-yyyy') : ($owner_id->date_format));
    } else {
        $dat_fmt = (($current_user->date_format == '') ? ('dd-mm-yyyy') : ($current_user->date_format));
    }
    $date_issued = (($dat_fmt == 'dd-mm-yyyy') ? (date('d-m-Y', $addyear)) : (($dat_fmt == 'mm-dd-yyyy') ? (date('m-d-Y', $addyear)) : (($dat_fmt == 'yyyy-mm-dd') ? (date('Y-m-d', $addyear)) : (''))));

    //special output for shippig note
    if ($purpose == 'printsn' or $purpose == 'savesn') {
        // no summary
        $summaryradio = 'false';
        // no description
    }
    // ************************ END POPULATE DATA ***************************

    $selfBillingIban = '';
    if ($eInvoice) {
        if (!$isSelfBilledInvoice && trim((string)$bank_iban) === '') {
            throw new RuntimeException('E-invoice SEPA payment requires the organization IBAN (bankiban).');
        }
        if ($purpose == 'ExportXML' || $format === 'xrechnung') {
            $eInvoiceDocument = horstoeko\zugferd\ZugferdDocumentBuilder::CreateNew(horstoeko\zugferd\ZugferdProfiles::PROFILE_XRECHNUNG_3);
        } elseif ($format === 'zugferd' || ($format === null && $default_export_e_invoice == "zugferd")) {
            $eInvoiceDocument = horstoeko\zugferd\ZugferdDocumentBuilder::CreateNew(horstoeko\zugferd\ZugferdProfiles::PROFILE_EXTENDED);
        } else {
            $eInvoiceDocument = horstoeko\zugferd\ZugferdDocumentBuilder::CreateNew(horstoeko\zugferd\ZugferdProfiles::PROFILE_XRECHNUNG_3);
        }

        if (empty($valid_till)) {
            $valid_till = $invoice_date;
        }
        // set document information
        // file_put_contents('logs/ep4812.log', sprintf('%s %s %s', $invoice_no, $invoice_date, $invoice_buyer_purchaseorder_no) . PHP_EOL, FILE_APPEND);
        $eInvoiceDocument->setDocumentInformation(
            $invoice_no,
            $invoiceTypeCode,
            $isSelfBilledInvoice ? Invoice_SelfBilling::date((string) $focus->column_fields['invoicedate'], 'Invoice Date') : \DateTime::createFromFormat('d.m.Y', $invoice_date),
            $isSelfBilledInvoice ? Invoice_SelfBilling::currency((string) $currency_code) : 'EUR'
        );

        if (trim($description) !== '') {
            $eInvoiceDocument->addDocumentNote($description); // BT-22 invoice note
        }

        if ($isSelfBilledInvoice) {
            $selfBillingIban = Invoice_SelfBilling::populateParties(
                $eInvoiceDocument,
                $focus->column_fields['account_id'],
                [
                    'name' => $account_name, 'street' => $bill_street, 'postcode' => $bill_code,
                    'city' => $bill_city, 'country' => $bill_country, 'tax' => $siccode,
                    'email' => $account_email, 'phone' => $adb->query_result($acc_result, 0, 'phone'),
                ],
                $organizationDetails,
                (string) $owner_mail,
                $invoice_no,
                (string) $invoice_buyer_purchaseorder_no
            );
            $selfBillingDueDate = trim((string) $focus->column_fields['duedate']);
            if ($selfBillingDueDate !== '' || trim($conditions) !== '') {
                $eInvoiceDocument->addDocumentPaymentTerm(
                    trim($conditions) ?: null,
                    $selfBillingDueDate === '' ? null : Invoice_SelfBilling::date($selfBillingDueDate, 'Due Date')
                );
            }
        } else {
            $org_country_iso = getCountryISOCode($org_country);
            $bill_country_iso = getCountryISOCode($bill_country);
            $eInvoiceDocument
                ->addDocumentNote($org_name . ' | ' . $org_address . ' | ' . $org_code . ' ' . $org_city . ' | ' . $org_country . ' | ' . $org_management . ' | ' . $org_taxid, null, 'REG')
                ->setDocumentSupplyChainEvent(\DateTime::createFromFormat('d.m.Y', $invoice_date))
                ->setDocumentSeller($org_name, $org_taxid)
                ->addDocumentSellerGlobalId($org_taxid, "0088") // ! should be german HRB number instead of $org_taxid
                // ->addDocumentSellerGlobalId($HRB, "9930") // ! should be german HRB number instead of $org_taxid
                ->addDocumentSellerTaxRegistration("VA", $org_vatid)
                ->addDocumentPaymentTerm($conditions, \DateTime::createFromFormat('d.m.Y', $valid_till))
                ->setDocumentSellerAddress($org_address, "", "", $org_code, $org_city, $org_country_iso)
                // ->setDocumentSellerContact($owner_firstname . ' ' . $owner_lastname, "", $org_phone, $org_fax, $owner_mail) // CII-SR-236: FaxUniversalCommunication should not be present
                ->setDocumentSellerContact($owner_firstname . ' ' . $owner_lastname, "", $org_phone, '', $owner_mail)
                // ->setDocumentBuyer($contact_salutation . " " . $contact_firstname . " " . $contact_lastname, $account_no)
                ->setDocumentBuyer($account_name, $account_no)
                ->setDocumentBuyerReference($buyer_reference)
                ->setDocumentSellerCommunication('EM', $owner_mail)
                ->setDocumentBuyerCommunication('EM', $account_email)
                ->setDocumentBuyerOrderReferencedDocument($invoice_buyer_purchaseorder_no, null)
                ->setDocumentBuyerAddress($bill_street, "", "", $bill_code, $bill_city, $bill_country_iso)
                // ->addDocumentTax("S", "VAT", $price_subtotal, ($price_total - $price_subtotal), number_format($group_total_tax_percent, 0), null, null, $price_subtotal)
                ->addDocumentPaymentMean(horstoeko\zugferd\codelists\ZugferdPaymentMeans::UNTDID_4461_58, null, null, null, null, null, $bank_iban, null, null, null);
        }
        // ->addDocumentPaymentTerm($description);

        if (!empty($invoiceReferenceNo)) {
            $eInvoiceDocument->addDocumentInvoiceReferencedDocument($invoiceReferenceNo, null, new \DateTime($focus->column_fields["inv_date_reference"])); // Reference to original invoice in case of credit note
        }
        // add delivery date, if not empty
        if ($deliveryDate !== null) {
            $eInvoiceDocument->setDocumentSupplyChainEvent($deliveryDate);
        }
    }

    //
    // * This is the loop to get all prodcut details (line items) as row basis
    //

    $allItemsTaxTotal = 0.00;
    $eVatBuckets = [];
    $allItemsBaseAmountTotalS = 0.00;
    $allItemsBaseAmountTotalE = 0.00;
    for ($i = 1, $j = $i - 1; $i <= $num_products; $i++, $j++) {
        $product_code[$i] = $associated_products[$i]['hdnProductcode' . $i];                        // file product codes array
        $product_name[$i] = decode_html($associated_products[$i]['productName' . $i]);              // file products name array
        $prod_description[$i] = decode_html($associated_products[$i]['productDescription' . $i]);   // file products description array
        $qty[$i] = $associated_products[$i]['qty' . $i];                                            // file products quantity array
        $qty_formated[$i] = number_format((float) $associated_products[$i]['qty' . $i], $decimal_precision, $decimals_separator, $thousands_separator);
        $comment[$i] = decode_html($associated_products[$i]['comment' . $i]);                       // file products comment array

        $unit_price[$i] = number_format($signMultiplier * (float)$associated_products[$i]['unitPrice' . $i], $decimal_precision, $decimals_separator, $thousands_separator);

        $list_price[$i] = number_format((float)$associated_products[$i]['listPrice' . $i], $decimal_precision, $decimals_separator, $thousands_separator);
        // old code before TT2092 (not shure, if really ok now)
        // $list_price[$i] = number_format($signMultiplier * (float)$associated_products[$i]['listPrice' . $i], $decimal_precision, $decimals_separator, $thousands_separator);

        $list_pricet[$i] = $signMultiplier * (float)$associated_products[$i]['listPrice' . $i];                              // to calculate taxable total

        $discount_total[$i] = $signMultiplier * (float)$associated_products[$i]['discountTotal' . $i];
        $discount_totalformated[$i] = number_format((float)$discount_total[$i], $decimal_precision, $decimals_separator, $thousands_separator);

        //added by crm-now
        $usageunit[$i] = $associated_products[$i]['usageunit' . $i];
        //look whether the entry already exists, if the translated string is available then the translated string other wise original string will be returned
        $usageunit[$i] = getTranslatedString($usageunit[$i], 'Products');
        $taxable_total = $signMultiplier * (floatval($qty[$i]) * floatval($list_pricet[$i]) - floatval($discount_total[$i]));

        $thisItemTaxPercent = '0.00';
        foreach ($associated_products[$i]['taxes'] as $key => $value) {
            $thisItemTaxPercent += $value['percentage'];
        }
        // $allItemsTaxTotal += ($taxable_total * $thisItemTaxPercent) / 100;

        //get subproducts if exists
        if (!empty($associated_products[$i]['subProductArray' . $i])) {
            $subProductArray[$i] = $associated_products[$i]['subProductArray' . $i];
        } else {
            $subProductArray[$i] = '';
        }
        //create a subProduct string to be added to the main product
        $subProdString = [];
        if (is_array($subProductArray[$i]) && count($subProductArray[$i]) > 0) {
            for ($subprod_count = 0; $subprod_count < count($subProductArray[$i]); $subprod_count++) {
                if ($subProductArray[$i][$subprod_count] != '') {
                    $subProdString[$i] .= "- " . $subProductArray[$i][$subprod_count] . "\n";
                }
            }
        }

        $producttotal = $taxable_total;
        $total_taxes = '0.00';


        if ($focus->column_fields["hdnTaxType"] == "individual") {
            $total_tax_percent = '0.00';
            //This loop is to get all tax percentage and then calculate the total of all taxes
            for ($tax_count = 0; $tax_count < count($associated_products[$i]['taxes']); $tax_count++) {
                $tax_percent = $associated_products[$i]['taxes'][$tax_count]['percentage'];
                $total_tax_percent = $total_tax_percent + $tax_percent;
                $tax_amount = (($taxable_total * $tax_percent) / 100);
                //calculate the tax amount for any available tax percentage
                $detected_tax = substr(array_search($total_tax_percent, $taxtype_listings), -1);
                $taxtype_listings['value' . $detected_tax] = $taxtype_listings['value' . $detected_tax] + $tax_amount;
                $total_taxes = $total_taxes + $tax_amount;
            }
            $producttotal = $taxable_total + $total_taxes;
            $product_line[$j][$pdf_strings['Tax']] = " ($total_tax_percent %) " . number_format($total_taxes, $decimal_precision, $decimals_separator, $thousands_separator);
            // combine product name, description and comment to one field based on settings
            $totalTaxesPercArr[$total_tax_percent] += $total_taxes;

            $allItemsTaxTotal += $total_taxes;
            if (abs($total_taxes) != 0) {
                $allItemsBaseAmountTotalS += $taxable_total * $signMultiplier;
            } else {
                $allItemsBaseAmountTotalE += $taxable_total * $signMultiplier;
            }
        } else {
            $allItemsTaxTotal += ($taxable_total * $thisItemTaxPercent) / 100;
            $allItemsBaseAmountTotalS += $taxable_total;
        }

        // combine product name, description and comment to one field based on settings
        if ($focus->column_fields["hdnTaxType"] == "individual") {
            $product_selection = $iproddetails;
        } else {
            $product_selection = $gproddetails;
        }
        if (!isset($subProdString[$i])) {
            $subProdString[$i] = '';
        }
        switch ($product_selection) {
            case 1:
                $product_name_long[$i] = $product_name[$i];
                break;
            case 2:
                $product_name_long[$i] = $prod_description[$i] . "\n" . $subProdString[$i];
                break;
            case 3:
                $product_name_long[$i] = $product_name[$i] . "\n" . $prod_description[$i] . "\n" . $subProdString[$i];
                break;
            case 4:
                $product_name_long[$i] = $comment[$i];
                break;
            case 5:
                $product_name_long[$i] = $product_name[$i] . "\n" . $comment[$i];
                break;
            case 6:
                if ($prod_description[$i] != '') {
                    $product_name_long[$i] = $prod_description[$i] . "\n" . $subProdString[$i] . $comment[$i];
                } else {
                    $product_name_long[$i] = $comment[$i];
                }
                break;
            case 7:
                if ($prod_description[$i] != '') {
                    $product_name_long[$i] = $product_name[$i] . "\n" . $prod_description[$i] . "\n" . $subProdString[$i] . $comment[$i];
                } else {
                    $product_name_long[$i] = $product_name[$i] . "\n" . $subProdString[$i] . $comment[$i];
                }
                break;
            default:
                if ($prod_description[$i] != '') {
                    $product_name_long[$i] = $product_name[$i] . "\n" . $prod_description[$i] . "\n" . $subProdString[$i] . $comment[$i];
                } else {
                    $product_name_long[$i] = $product_name[$i] . "\n" . $subProdString[$i] . $comment[$i];
                }
                break;
        }

        $prod_total[$i] = number_format($producttotal, $decimal_precision, $decimals_separator, $thousands_separator);

        $product_line[$j][$pdf_strings['Position']] = $j + 1;
        $product_line[$j][$pdf_strings['OrderCode']] = $product_code[$i];
        $product_line[$j][$pdf_strings['Description']] = $product_name_long[$i];
        $product_line[$j][$pdf_strings['Qty']] = $qty_formated[$i];
        $product_line[$j][$pdf_strings['Unit']] = $usageunit[$i];
        $product_line[$j][$pdf_strings['UnitPrice']] = $list_price[$i];
        $product_line[$j][$pdf_strings['Discount']] = $discount_totalformated[$i];
        // custom demand connectware, hide discount if not used
        $product_line[$j][$pdf_strings['LineTotal']] = $prod_total[$i];

        $exemptionReason = '';
        if ($eInvoice) {
            $eQuantity = (float)$associated_products[$i]['qty' . $i];
            if ($invoiceTypeCode !== 381 && $eQuantity < 0) {
                throw new RuntimeException('E-invoice generation does not support negative lines in a normal invoice. Use a credit note or normal PDF.');
            }
            $unitDiscountBT147 = $eQuantity == 0 ? 0.0 : abs((float)$associated_products[$i]['discountTotal' . $i] / $eQuantity);
            $unitPriceNetBT146 = (float)$associated_products[$i]['listPrice' . $i] - $unitDiscountBT147;
            $eLineTotal = round(abs($eQuantity) * $unitPriceNetBT146, 2);

            $vatCatCode = 'S'; // standard rate
            if ($final_details['taxtype'] == 'group') {
                $thisItemTaxPercent = $group_total_tax_percent;
            }
            if ($isSelfBilledInvoice && ((float) $thisItemTaxPercent <= 0 || $eQuantity <= 0 || $unitPriceNetBT146 < 0)) {
                throw new RuntimeException(vtranslate('LBL_SELF_BILLING_LINE_DATA', 'Invoice'));
            }
            if ($thisItemTaxPercent == 0.00) {
                $vatCatCode = 'E'; // exempt
                $exemptionReason = 'VAT-exempt supply';
            }



            $rateKey = $vatCatCode . ':' . (string)(float)$thisItemTaxPercent;
            if (!isset($eVatBuckets[$rateKey])) $eVatBuckets[$rateKey] = ['category'=>$vatCatCode, 'rate'=>(float)$thisItemTaxPercent, 'basis'=>0.0];
            $eVatBuckets[$rateKey]['basis'] += $eLineTotal;

            // Add position/lineitem to e-invoice

            $eInvoiceDocument
                ->addNewPosition($i)
                ->setDocumentPositionNote($product_name_long[$i]) // Free text BT-127:
                ->setDocumentPositionProductDetails($product_name[$i], "", (string)$product_code[$i]) // BT-153?
                ->setDocumentPositionGrossPrice((float)$associated_products[$i]['listPrice' . $i])       // list price (gross) BT-148
                ->setDocumentPositionNetPrice($unitPriceNetBT146) // Unit price (net) BT-146
                ->addDocumentPositionGrossPriceAllowanceCharge($unitDiscountBT147, false)    // Discount (net) BT-147:
                // ->setDocumentPositionQuantity((float) $qty_formated[$i] * $signMultiplier, "H87") // Quantity BT-129
                ->setDocumentPositionQuantity(abs($eQuantity), "H87") // Quantity BT-129
                ->addDocumentPositionTax(
                    $vatCatCode,
                    'VAT',
                    (float)$thisItemTaxPercent
                )
                // ->setDocumentPositionLineSummation((float) $qty_formated[$i] * $unitPriceNetBT146);
                ->setDocumentPositionLineSummation($eLineTotal);
            // ->setDocumentPositionLineSummation((float) $producttotal);
            // ->setDocumentPositionLineSummation((float) $prod_total[$i]);
        }
    } // * end of line items loop

    if ($eInvoice) {
        //
        // * add document tax information and handle group or individual tax types
        //
        // Keep all electronic monetary amounts in document sign convention:
        // credit notes (381) use positive amounts for either legacy storage sign.
        $eLineSum = round(array_sum(array_column($eVatBuckets, 'basis')), 2);
        $eAllowance = abs((float)$final_details['discountTotal_final']);
        $eCharge = abs((float)$final_details['shipping_handling_charge']);
        $remainingAllowance = $eAllowance;
        $bucketKeys = array_keys($eVatBuckets);
        foreach ($bucketKeys as $index => $key) {
            $bucket = &$eVatBuckets[$key];
            $share = $index === count($bucketKeys)-1 ? $remainingAllowance :
                round($eLineSum == 0 ? 0 : $eAllowance * $bucket['basis'] / $eLineSum, 2);
            $remainingAllowance = round($remainingAllowance - $share, 2);
            if ($share != 0) $eInvoiceDocument->addDocumentAllowanceCharge($share, false, $bucket['category'], 'VAT', $bucket['rate'], null, null, null, null, null, null, 'Global discount');
            $bucket['basis'] = round($bucket['basis'] - $share, 2);
            unset($bucket);
        }
        if ($eCharge != 0) {
            $shippingRate = (float)$sh_tax_percent;
            if ($isSelfBilledInvoice && $shippingRate <= 0) {
                throw new RuntimeException(vtranslate('LBL_SELF_BILLING_LINE_DATA', 'Invoice'));
            }
            $shippingCategory = $shippingRate == 0 ? 'E' : 'S';
            $key = $shippingCategory . ':' . (string)$shippingRate;
            if (!isset($eVatBuckets[$key])) $eVatBuckets[$key] = ['category'=>$shippingCategory, 'rate'=>$shippingRate, 'basis'=>0.0];
            $eVatBuckets[$key]['basis'] += $eCharge;
            $eInvoiceDocument->addDocumentAllowanceCharge($eCharge, true, $shippingCategory, 'VAT', $shippingRate, null, null, null, null, null, null, 'Shipping and handling');
        }
        $totalTaxAmmount = 0.0;
        foreach ($eVatBuckets as $bucket) {
            $taxAmount = round($bucket['basis'] * $bucket['rate'] / 100, 2);
            $totalTaxAmmount += $taxAmount;
            $eInvoiceDocument->addDocumentTax($bucket['category'], 'VAT', round($bucket['basis'], 2), $taxAmount, $bucket['rate'], $bucket['category']==='E' ? 'VAT-exempt supply' : null);
        }
        $eTaxBasis = round($eLineSum - $eAllowance + $eCharge, 2);
        $eGrandTotal = round($eTaxBasis + $totalTaxAmmount, 2);
        $eStoredGrandTotal = round($isSelfBilledInvoice ? (float) $focus->column_fields['hdnGrandTotal'] : abs((float) $price_total), 2);
        if (!is_finite($eGrandTotal) || !is_finite($eStoredGrandTotal) || abs($eGrandTotal - $eStoredGrandTotal) > 0.005) {
            throw new RuntimeException('E-invoice totals do not reconcile with the stored invoice total. Unrepresented adjustments or mixed-sign lines require correction or normal PDF output.');
        }
        $ePrepaid = round(abs((float)$invoice_received), 2);
        $ePayable = round($eGrandTotal - $ePrepaid, 2);
        if ($isSelfBilledInvoice && ($invoice_received < 0 || $ePayable < 0)) {
            throw new RuntimeException(vtranslate('LBL_SELF_BILLING_PAYMENT_AMOUNT', 'Invoice'));
        }
        if ($isSelfBilledInvoice && $ePayable > 0 && $selfBillingDueDate === '' && trim($conditions) === '') {
            throw new RuntimeException(vtranslate('LBL_SELF_BILLING_PAYMENT_TERM', 'Invoice'));
        }
        $eInvoiceDocument->setDocumentSummation(
            $eGrandTotal,
            $ePayable,
            $eLineSum,
            $eCharge,
            $eAllowance,
            $eTaxBasis,
            round($totalTaxAmmount, 2),
            null,
            $ePrepaid
        );
    }



    if ($eInvoice) {
        // write xml
        $eInvoiceDocument
        ->writeFile($eInvoiceXmlFile);

        if ($format === 'xrechnung') {
            $filename = sanitizeUploadFileName($invoice_no . '.xml', []);
            $target = $path . $current_id . '_' . $filename;
            if (!copy($eInvoiceXmlFile, $target)) {
                throw new RuntimeException('Cannot store the XRechnung XML file.');
            }
            return $filename;
        }

        //e-invoice export requested?
        if ($purpose == 'ExportXML') {
            // get xml
            $xml_data = file_get_contents($eInvoiceXmlFile);

            // $xml_data = setTradePartyEmailURIUniversalCommunication($xml_data, $owner_mail, $account_email);

            $filename = $invoice_no . '.xml';
            // redirect (download) xml
            header('Content-Type: application/xml');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            unlink($eInvoiceXmlFile);
            echo $xml_data;
            exit;
        }

        // which type? xrechnung = only xml ; zugferd = bundle
        $export_type = $format === null ? $default_export_e_invoice : $format;

        if ($export_type == "xrechnung") {
            // get xml
            $xml_data = file_get_contents($eInvoiceXmlFile);
            // file_put_contents('logs/emu4812.log', $xml_data . PHP_EOL, FILE_APPEND);
            $filename = $invoice_no . '.xml';
            // redirect (download) xml
            header('Content-Type: application/xml');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            unlink($eInvoiceXmlFile);
            echo $xml_data;
            exit;
        }
    }





    if ($showPaymentQr) {
        //$bank_iban
        // 		//Function for generating a random IBAN
        // 		function generateUniqueIBAN() {
        // 			// Ländercode und Prüfziffer
        // 			$qriban = 'CH'; // Schweiz
        // 			$qriban .= sprintf('%02d', mt_rand(10, 99)); // Zufällige Prüfziffer

        // 			// Bankleitzahl
        // 			$qriban .= sprintf('%05d', mt_rand(30000, 31999));

        // 			// Kontonummer
        // 			$qriban .= sprintf('%010d', mt_rand(0, 9999999999));

        // 			// IBAN-Prüfziffer berechnen
        // 			$ibanWithoutChecksum = $qriban . '271500';
        // 			$checksum = 98 - bcmod($ibanWithoutChecksum, '97');
        // 			$qriban .= sprintf('%02d', $checksum);

        // 			return $qriban;
        // 		}

        // 		$pdfDataObj['qriban'] = generateUniqueIBAN();

        //available countrylist
        $countrylist = [
            'SCHWEIZ' => 'CH',
            'Schweiz' => 'CH',
            'DEUTSCHLAND' => 'DE',
            'Deutschland' => 'DE',
            'Germany' => 'DE',
        ];

        foreach ($countrylist as $country => $country_code) {
            if (strtoupper($org_country) == $country) {
                $bill_country_code = $country_code;
            }
            if (strtoupper($ship_country) == $country) {
                $ship_country_code = $country_code;
            }
        }
        if (empty($bill_country_code)) {
            $bill_country_code = 'DE';
        }
        if (empty($ship_country_code)) {
            $ship_country_code = 'DE';
        }

        // Check if the postal code contains letters
        if (preg_match('/[a-zA-Z]/', $org_code)) {
            $org_code = preg_replace('/[^0-9]/', '', $org_code);
        }

        //create QR-Code

        foreach (['org_name', 'org_address', 'org_code', 'org_city', 'bill_country_code', 'contact_firstname', 'contact_lastname', 'ship_street', 'ship_code', 'ship_city', 'ship_country_code', ] as $key => $value) {
            if (empty($$key)) {
                $$key = "$key not set";
            }
        }


        // if (empty($org_name) || empty($org_address) || empty($org_code) || empty($org_city) || empty($bill_country_code) || empty($contact_firstname) || empty($contact_lastname) || empty($ship_street) || empty($ship_code) || empty($ship_city) || empty($ship_country_code)) {
        //     // Output of the error message
        //     var_dump('Fehler: Bitte füllen Sie alle Adressfelder für Rechnung und Lieferung bei Organisationen und Personen aus. (Adresse, Ort, Bundesland, PLZ und Land)');
        //     die();
        // } else {
        $pdfDataObj['organisation']['name'] = $org_name;
        $pdfDataObj['organisation']['hnr+street'] = $org_address;
        $pdfDataObj['organisation']['zip+state'] = $org_code . ' ' . $org_city;
        $pdfDataObj['organisation']['country'] = $bill_country_code;

        $pdfDataObj['contact']['name'] = $contact_firstname . ' ' . $contact_lastname;
        $pdfDataObj['contact']['street'] = explode(' ', $ship_street)[0];
        $pdfDataObj['contact']['hnr'] = explode(' ', $ship_street)[1];
        $pdfDataObj['contact']['zip'] = $ship_code;
        $pdfDataObj['contact']['state'] = $ship_city;
        $pdfDataObj['contact']['country'] = $ship_country_code;
        $pdfDataObj['contact']['org'] = $account_name;

        $pdfDataObj['payment']['currency'] = $currency_code;
        $pdfDataObj['payment']['amount'] = number_format($price_total, $decimal_precision, $decimals_separator, $thousands_separator);

        $pdfDataObj['qriban'] = 'CH4431999123000889012';
        // $pdfDataObj['qriban'] = $bank_iban; // ! special QR-IBAN is needed here
        // see https://github.com/sprain/php-swiss-qr-bill?tab=readme-ov-file
        $pdfDataObj['invoice_number'] = strval($focus->column_fields['invoice_no']);
        $pdfDataObj['bill_number'] = strval($idnumber);
        $pdfDataObj['description'] = $invoiceDescription;
        // }
        if ($pdfDataObj['payment']['currency'] != " ") {
            $createpngpath = swissQrCreatepng($pdfDataObj);
        }
    }
    //************************BEGIN PDF FORMATING**************************
    // Extend the TCPDF class to create custom Header and Footer
    $page_num = '1';
    // create new PDF document
    //$pdf = new PDF( 'P', 'mm', 'A4' );
    $pdf = berli_invoicePdfObject($format !== null);
    $pdf->showCompanyBankDetails = $selfBillingIban === '';
    if ($purpose == 'printsn' or $purpose == 'savesn') {
        $doc_name = 'SALESNOTE';
    }
    InventoryPdfGenerator::initializeDocument($pdf, array(
        'font' => $default_font, 'font_size' => $font_size_body,
        'title' => $pdf_strings[$doc_name] . ': ' . $account_name,
        'author' => $owner_firstname . ' ' . $owner_lastname . ', ' . $org_name,
        'subject' => $account_name, 'keywords' => $product_name,
        'language' => $pdf_config_details['pdflang'],
        'legacy_letterhead' => $eInvoice ? $e_invoice_watermark_pdf : null,
    ));
    //in reference to body.php -> if a new page must be added if the space available for summary is too small
    $new_page_started = false;
    $pdf->AddPage();
    $pdf->setImageScale(1.5);
    //$pdf->SetY(PDF_MARGIN_HEADER);
    include("modules/Invoice/pdf_templates/header.php");
    $pdf->SetFont($default_font, " ", $font_size_body);
    include("modules/Invoice/pdf_templates/body.php");
    //formating company name for file name
    $export_org = strtolower($account_name);
    $export_org = sanitizeUploadFileName($export_org, $upload_badext);

    if ($showPaymentQr) {
        $pdf->AddPage();
        $imagewidth = 50;
        $imageheight = 50;

        //Right Side of QR-Code
        $pdf->MultiCell(70, 0, '<h2>Rechnung</h2>', 0, 'C', 0, 0, '', '', true, 0, true);
        $pdf->Ln(6);
        $pdf->MultiCell(65, 5, '', 0, 'L', 0, 0, '', '', true);
        $pdf->MultiCell(55, 5, '<b>Zahlen an</b><br>' . $pdfDataObj['qriban'], 0, 'L', 0, 1, '', '', true, 0, true);
        $pdf->MultiCell(65, 5, '', 0, 'L', 0, 0, '', '', true);
        $pdf->MultiCell(55, 5, $pdfDataObj['organisation']['name'] . "\n" . $pdfDataObj['organisation']['hnr+street'], 0, 'L', 0, 1, '', '', true);
        $pdf->MultiCell(65, 5, '', 0, 'L', 0, 0, '', '', true);
        $pdf->MultiCell(55, 5, $pdfDataObj['organisation']['zip+state'], 0, 'L', 0, 1, '', '', true);
        $pdf->Ln(2);
        $pdf->MultiCell(65, 5, '', 0, 'L', 0, 0, '', '', true);
        $pdf->MultiCell(55, 5, "<b>Referenz</b><br>" . $pdfDataObj['invoice_number'], 0, 'L', 0, 1, '', '', true, 0, true);
        $pdf->Ln(2);
        $pdf->MultiCell(65, 5, '', 0, 'L', 0, 0, '', '', true);
        $pdf->MultiCell(55, 5, "<b>Beschreibung</b><br>" . $pdfDataObj['description'], 0, 'L', 0, 1, '', '', true, 0, true);
        $pdf->Ln(2);
        $pdf->MultiCell(65, 5, '', 0, 'L', 0, 0, '', '', true);
        $pdf->MultiCell(70, 5, "<b>Zahlung von</b><br>" . $pdfDataObj['contact']['org'] . " " . $pdfDataObj['contact']['name'] . "<br>" . $pdfDataObj['contact']['street'] . ' ' . $pdfDataObj['contact']['hnr'] . "<br>" . $pdfDataObj['contact']['zip'] . ' ' . $pdfDataObj['contact']['state'], 0, 'L', 0, 1, '', '', true, 0, true);
        $pdf->Ln(5);
        $pdf->MultiCell(40, 0, '<b>Währung</b>', 0, 'C', 0, 0, '', '', true, 0, true);
        $pdf->MultiCell(15, 0, '<b>Betrag</b>', 0, 'C', 0, 1, '', '', true, 0, true);
        $pdf->MultiCell(40, 0, $pdfDataObj['payment']['currency'], 0, 'C', 0, 0, '', '', true, 0, true);
        $pdf->MultiCell(15, 0, $pdfDataObj['payment']['amount'], 0, 'C', 0, 1, '', '', true, 0, true);

        $imagepath = 'storage/temp/qr' . $pdfDataObj['bill_number'] . '.png';
        //$imageData = imagecreatefrompng($imagepath);
        //$tempimagepath = __DIR__ . '/' . $createpngpath;
        //imagejpeg($imageData, $tempimagepath, 100);
        //imagedestroy($imageData); // only needed in PHP < 8.0
        // $pdf->Image($tempimagepath, 30, 30, $imagewidth, $imageheight, 'JPEG');
        $pdf->Image($imagepath, 25, 35, $imagewidth, $imageheight, 'PNG');
        unlink($imagepath);
    }

    $createdOutputPdfName = '';
    $createdOutputPdfPath = '';
    $isDownload = $purpose === 'print' || $purpose === 'printsn';
    if ($purpose == 'save' || $purpose == 'savesn') {
        // save PDF file at Invoice
        if ($purpose == 'savesn') {
            $createdOutputPdfPath = $path . $current_id . "_" . $pdf_strings['SALESNOTE'] . '_' . $date_issued . '.pdf';
            $createdOutputPdfName = $pdf_strings['SALESNOTE'] . '_' . $date_issued . '.pdf';
        } else {
            $createdOutputPdfPath = $path . $current_id . "_" . $pdf_strings['FACTURE'] . '_' . $date_issued . '.pdf';
            $createdOutputPdfName = $pdf_strings['FACTURE'] . '_' . $date_issued . '.pdf';
        }
    }
    // issue pdf
    elseif ($isDownload) {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        $downloadType = $purpose === 'printsn' ? 'SALESNOTE' : 'FACTURE';
        $downloadLabel = $pdf_strings[$downloadType];
        if ($isSelfBilledInvoice && $purpose === 'print') {
            $downloadLabel = $pdf_strings['SELF_BILLED_FILE'] . ($eInvoice ? '_ZUGFeRD' : '');
        }
        $createdOutputPdfName = sanitizeUploadFileName(
            $invoice_no . '_' . $export_org . '_' . $downloadLabel . '_' . $date_issued . '.pdf',
            []
        );
        $createdOutputPdfPath = tempnam(sys_get_temp_dir(), 'berli-invoice-pdf-');
        if ($createdOutputPdfPath === false) {
            throw new RuntimeException('Cannot allocate an invoice PDF temporary file.');
        }
    } elseif ($purpose == 'send') {
        // option: send pdf with mail
        $createdOutputPdfName = vtranslate('SINGLE_Invoice', 'Invoice') . '_' . $invoice_no . '.pdf';
        $createdOutputPdfPath = dirname(__DIR__, 2) . '/storage/' . $createdOutputPdfName;
    } elseif ($purpose == 'customerportal') {
        // option: use for portal
        $createdOutputPdfName = $current_id . "_Invoice.pdf";
        $createdOutputPdfPath = $path . $createdOutputPdfName;
    }

    try {
        if ($isDownload) {
            // Write to the allocated file directly so TCPDF cannot change its basename.
            $pdfData = $pdf->Output('', 'S');
            if ($pdfData === '' || file_put_contents($createdOutputPdfPath, $pdfData) !== strlen($pdfData)) {
                throw new RuntimeException('Cannot write the invoice PDF temporary file.');
            }
            unset($pdfData);
        } else {
            $pdf->Output($createdOutputPdfPath, 'F');
        }

        if ($eInvoice) {
            $mergeToPdf = $eInvoiceXmlFile . '.pdf';
            if (!is_file($eInvoiceXmlFile) || !is_file($createdOutputPdfPath)) {
                throw new RuntimeException('XML and/or PDF does not exist');
            }
            (new horstoeko\zugferd\ZugferdDocumentPdfMerger($eInvoiceXmlFile, $createdOutputPdfPath))->generateDocument()->saveDocument($mergeToPdf);
            if (!rename($mergeToPdf, $createdOutputPdfPath)) {
                throw new RuntimeException('Cannot store the merged e-invoice PDF.');
            }
        }

        if ($isDownload) {
            header("Content-type:application/pdf");
            header("Content-Disposition:attachment;filename=\"" . basename($createdOutputPdfName) . "\"");
            readfile($createdOutputPdfPath);
        } elseif ($purpose === 'save' || $purpose === 'savesn') {
            return $createdOutputPdfName;
        }
    } finally {
        if ($isDownload) {
            unlink($createdOutputPdfPath);
        }
    }

    if ($isDownload) {
        if ($eInvoiceXmlFile !== null && is_file($eInvoiceXmlFile)) {
            unlink($eInvoiceXmlFile);
        }
        exit;
    }
}

/** Keep TCPDF's legacy UI error policy, but never terminate a stored API call. */
function berli_invoicePdfObject($stored)
{
    $arguments = [PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true];
    if (!$stored) {
        return new MYPDF(...$arguments);
    }
    return new class(...$arguments) extends MYPDF {
        public function Error($message)
        {
            throw new RuntimeException('TCPDF ERROR: ' . $message);
        }
    };
}

function getCountryISOCode(string $countryName): string
{
    $countryName = trim($countryName);

    if (strtoupper($countryName) == 'USA' || strtoupper($countryName) == 'U.S.A.') {
        return 'US';
    }

    // 1. Try match in German
    foreach (Countries::getNames('de') as $code => $nameDe) {
        if (stripos($countryName, $nameDe) !== false) {
            return $code;
        }
    }

    // 2. Try match in English
    foreach (Countries::getNames('en') as $code => $nameEn) {
        if (stripos($countryName, $nameEn) !== false) {
            return $code;
        }
    }

    // 3. Default fallback
    return 'DE';
}


function swissQrCreatepng($pdfDataObj)
{
    // This is an example how to create a typical qr bill:
    // - with reference number
    // - with known debtor
    // - with specified amount
    // - with human-readable additional information
    // - using your QR-IBAN
    //
    // Likely the most common use-case in the business world.

    // Create a new instance of QrBill, containing default headers with fixed values
    $qrBill = QrBill\QrBill::create();

    // Add creditor information
    // Who will receive the payment and to which bank account?
    $qrBill->setCreditor(
        QrBill\DataGroup\Element\CombinedAddress::create(
            $pdfDataObj['organisation']['name'],
            $pdfDataObj['organisation']['hnr+street'],
            $pdfDataObj['organisation']['zip+state'],
            $pdfDataObj['organisation']['country']
        )
    );

    $qrBill->setCreditorInformation(
        QrBill\DataGroup\Element\CreditorInformation::create(
            $pdfDataObj['qriban'] // This is a special QR-IBAN. Classic IBANs will not be valid here.
        )
    );

    // Add debtor information
    // Who has to pay the invoice? This part is optional.
    //
    // Notice how you can use two different styles of addresses: CombinedAddress or StructuredAddress.
    // They are interchangeable for creditor as well as debtor.
    $qrBill->setUltimateDebtor(
        QrBill\DataGroup\Element\StructuredAddress::createWithStreet(
            $pdfDataObj['contact']['name'],
            $pdfDataObj['contact']['street'],
            $pdfDataObj['contact']['hnr'],
            $pdfDataObj['contact']['zip'],
            $pdfDataObj['contact']['state'],
            $pdfDataObj['contact']['country']
            //$pdfDataObj['contact']['org'],
        )
    );

    // Add payment amount information
    // What amount is to be paid?
    $qrBill->setPaymentAmountInformation(
        QrBill\DataGroup\Element\PaymentAmountInformation::create(
            $pdfDataObj['payment']['currency'],
            floatval(str_replace(",", ".", $pdfDataObj['payment']['amount']))
        )
    );

    // Add payment reference
    // This is what you will need to identify incoming payments.

    $referenceNumber = QrBill\Reference\QrPaymentReferenceGenerator::generate(
        null,  // You receive this number from your bank (BESR-ID). Unless your bank is PostFinance, in that case use NULL.
        //'313947143000901' // A number to match the payment with your internal data, e.g. an invoice number
        $pdfDataObj['bill_number']
    );

    $qrBill->setPaymentReference(
        QrBill\DataGroup\Element\PaymentReference::create(
            QrBill\DataGroup\Element\PaymentReference::TYPE_QR,
            $referenceNumber
        )
    );

    // Optionally, add some human-readable information about what the bill is for.
    $qrBill->setAdditionalInformation(
        QrBill\DataGroup\Element\AdditionalInformation::create(
            $pdfDataObj['invoice_number'] . ' ' . $pdfDataObj['description']
        )
    );

    // Now get the QR code image and save it as a file.
    try {
        $filepath = 'storage/temp';
        if (!file_exists($filepath)) {
            if (!mkdir($filepath, 0777, true)) {
                var_dump('Fehler beim Erstellen des Dateipfads: ' . $filepath);
            }
        }
        $qrBill->getQrCode()->writeFile('storage/temp/qr' . $pdfDataObj['bill_number'] . '.png');
    } catch (Exception $e) {
        // $datei = fopen("test/testData.txt", "a+");
        // fwrite($datei, print_r($qrBill->getViolations(), TRUE));
        // fclose($datei);
    }
    return 'storage/temp/qr' . $pdfDataObj['bill_number'] . '.png';
}
