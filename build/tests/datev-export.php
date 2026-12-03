<?php

require_once dirname(__DIR__, 2).'/modules/Reports/models/DatevExporter.php';

if (!class_exists('Users_Privileges_Model')) {
    class Users_Privileges_Model
    {
        public static function isPermitted($module, $action, $record = false)
        {
            return true;
        }
    }
}

function datevAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message.PHP_EOL);
        exit(1);
    }
}

require_once dirname(__DIR__, 2).'/includes/runtime/BaseModel.php';
require_once dirname(__DIR__, 2).'/modules/Settings/Datev/models/Module.php';
require_once dirname(__DIR__, 2).'/modules/Reports/models/DatevDocumentPackage.php';

$presets = Settings_Datev_Module_Model::getPresets();
datevAssert(array_keys($presets) === array('SKR03', 'SKR04'), 'DATEV must provide SKR03 and SKR04 presets.');
foreach ($presets as $chart => $preset) {
    datevAssert($preset['chart'] === $chart, $chart.' preset must select its matching chart.');
    datevAssert(count($preset['mappings']) === 6, $chart.' preset must contain all six tax mappings.');
    foreach ($preset['mappings'] as $mapping) {
        datevAssert($mapping['bu_key'] === '', $chart.' automatic accounts must not set a BU key.');
    }
}

function datevPresetAccount(array $presets, $chart, $jurisdiction, $rate)
{
    foreach ($presets[$chart]['mappings'] as $mapping) {
        if ($mapping['jurisdiction'] === $jurisdiction && (float) $mapping['tax_rate'] === (float) $rate) {
            return $mapping['revenue_account'];
        }
    }
    return null;
}

datevAssert(datevPresetAccount($presets, 'SKR03', 'domestic', 7) === '8300', 'SKR03 domestic 7% account is invalid.');
datevAssert(datevPresetAccount($presets, 'SKR03', 'domestic', 19) === '8400', 'SKR03 domestic 19% account is invalid.');
datevAssert(datevPresetAccount($presets, 'SKR03', 'eu', 0) === '8125', 'SKR03 EU goods account is invalid.');
datevAssert(datevPresetAccount($presets, 'SKR04', 'domestic', 7) === '4300', 'SKR04 domestic 7% account is invalid.');
datevAssert(datevPresetAccount($presets, 'SKR04', 'domestic', 19) === '4400', 'SKR04 domestic 19% account is invalid.');
datevAssert(datevPresetAccount($presets, 'SKR04', 'eu', 0) === '4125', 'SKR04 EU goods account is invalid.');
foreach (array('SKR03', 'SKR04') as $chart) {
    datevAssert(datevPresetAccount($presets, $chart, 'domestic', 0) === '', $chart.' domestic 0% must remain unassigned.');
    datevAssert(datevPresetAccount($presets, $chart, 'eu', 7) === '', $chart.' EU 7% must remain unassigned.');
    datevAssert(datevPresetAccount($presets, $chart, 'eu', 19) === '', $chart.' EU 19% must remain unassigned.');
}

$packageDocuments = Reports_DatevDocumentPackage_Model::documentsForInvoices(array(
    42 => array('invoice_no' => 'RE-42'),
    43 => array('invoice_no' => 'RE-43'),
));
datevAssert(count($packageDocuments) === 2, 'DATEV document package must contain every invoice.');
datevAssert($packageDocuments[42]['guid'] !== $packageDocuments[43]['guid'], 'DATEV document GUIDs must be unique.');
datevAssert(preg_match('/\A[0-9A-F-]{36}\z/', $packageDocuments[42]['guid']) === 1,
    'DATEV document GUID format is invalid.');
$canonicalGuid = '12345678-1234-4123-8123-123456789ABC';
$reexportDocuments = Reports_DatevDocumentPackage_Model::documentsForInvoices(array(
    42 => array('invoice_no' => 'RE-42'),
    44 => array('invoice_no' => 'RE-44'),
), array(42 => $canonicalGuid));
datevAssert($reexportDocuments[42]['guid'] === $canonicalGuid,
    'DATEV re-exports must retain the canonical document GUID.');
datevAssert($reexportDocuments[44]['guid'] !== $canonicalGuid,
    'DATEV invoices without export history must receive a new document GUID.');
$documentXml = Reports_DatevDocumentPackage_Model::documentXml($packageDocuments, '2026-11-17T12:00:00');
$documentDom = new DOMDocument();
datevAssert($documentDom->loadXML($documentXml), 'DATEV document.xml must be well-formed.');
$documentXpath = new DOMXPath($documentDom);
$documentXpath->registerNamespace('d', Reports_DatevDocumentPackage_Model::XML_NAMESPACE);
datevAssert($documentXpath->query('/d:archive/d:content/d:document')->length === 2,
    'DATEV document.xml must list every invoice PDF.');
datevAssert($documentXpath->evaluate('string(/d:archive/d:content/d:document[1]/@type)') === '2',
    'DATEV documents must be marked as outgoing invoices.');
datevAssert($documentXpath->query('/d:archive/d:content/d:document/@processID')->length === 0,
    'DATEV document package must not force a processing strategy.');
$packagePath = tempnam(sys_get_temp_dir(), 'datev-package-test-');
$packageZip = new ZipArchive();
datevAssert($packageZip->open($packagePath, ZipArchive::OVERWRITE) === true,
    'DATEV test package could not be created.');
$packageZip->addFromString('document.xml', $documentXml);
$packageZip->addFromString('EXTF_Buchungsstapel.csv', 'test');
foreach ($packageDocuments as $document) {
    $packageZip->addFromString($document['filename'], '%PDF-test');
}
$packageZip->close();
datevAssert($packageZip->open($packagePath) === true, 'DATEV test package could not be reopened.');
for ($entryIndex = 0; $entryIndex < $packageZip->numFiles; ++$entryIndex) {
    datevAssert(strpos($packageZip->getNameIndex($entryIndex), '/') === false,
        'DATEV document package entries must not be nested.');
}
$packageZip->close();
unlink($packagePath);

$columns = Reports_DatevExporter_Model::bookingColumns();
datevAssert(count($columns) === 125, 'DATEV booking header must contain 125 columns.');
datevAssert(count(array_unique($columns)) === 125, 'DATEV booking header contains duplicate columns.');
$debtorColumns = Reports_DatevExporter_Model::debtorColumns();
datevAssert(count($debtorColumns) === 254, 'DATEV debtor master data header must contain 254 columns.');
datevAssert($debtorColumns[0] === 'Konto', 'DATEV debtor account must be field 1.');
datevAssert($debtorColumns[1] === 'Name (Adressattyp Unternehmen)', 'DATEV company name must be field 2.');
datevAssert($debtorColumns[6] === 'Adressattyp', 'DATEV addressee type must be field 7.');
datevAssert($debtorColumns[25] === 'Kennz. Korrespondenzadresse',
    'DATEV correspondence address marker must be field 26.');
datevAssert($debtorColumns[253] === 'Letzte Frist', 'DATEV debtor master data field 254 is invalid.');

$reflection = new ReflectionClass('Reports_DatevExporter_Model');
$exporter = $reflection->newInstanceWithoutConstructor();
$settings = $reflection->getProperty('settings');
if (PHP_VERSION_ID < 80100) {
    $settings->setAccessible(true);
}
$settings->setValue($exporter, array(
    'advisor_number' => '12345',
    'client_number' => '67890',
    'fiscal_year_start' => '0101',
    'ledger_length' => 4,
    'base_currency' => 'EUR',
    'chart' => 'SKR03',
    'origin_code' => 'RE',
    'derive_debtor_from_account_no' => 0,
    'collective_debtor' => '99999',
));
$debtorAccount = $reflection->getMethod('debtorAccount');
if (PHP_VERSION_ID < 80100) {
    $debtorAccount->setAccessible(true);
}
datevAssert($debtorAccount->invoke($exporter, array(
    'account_no' => 'ACC-123',
    'datev_debtor_account' => '17777',
), 'RE-1') === '17777', 'Stored DATEV debtor account must be used while automatic generation is disabled.');
$exporterSettings = $settings->getValue($exporter);
$exporterSettings['derive_debtor_from_account_no'] = 1;
$settings->setValue($exporter, $exporterSettings);
datevAssert($debtorAccount->invoke($exporter, array(
    'account_no' => 'ACC-123',
    'datev_debtor_account' => '17777',
), 'RE-2') === '10123', 'DATEV debtor account must be generated from the numeric account number.');
datevAssert($debtorAccount->invoke($exporter, array(
    'account_no' => 'ACC-69999',
    'datev_debtor_account' => '17777',
), 'RE-3') === '79999', 'DATEV debtor generation must accept numeric account numbers below 70000.');
datevAssert($debtorAccount->invoke($exporter, array(
    'account_no' => 'ACC-70000',
    'datev_debtor_account' => '17777',
), 'RE-4') === '17777', 'DATEV debtor generation must fall back at the 70000 boundary.');
datevAssert($debtorAccount->invoke($exporter, array(
    'account_no' => 'no-number',
    'datev_debtor_account' => '',
), 'RE-5') === '99999', 'DATEV debtor generation must retain the collective debtor fallback.');
$buildDebtorRows = $reflection->getMethod('buildDebtorRows');
if (PHP_VERSION_ID < 80100) {
    $buildDebtorRows->setAccessible(true);
}
$errors = $reflection->getProperty('errors');
$warnings = $reflection->getProperty('warnings');
if (PHP_VERSION_ID < 80100) {
    $errors->setAccessible(true);
    $warnings->setAccessible(true);
}
$accountInvoice = array(
    'invoice_no' => 'RE-10',
    'accountid' => 10,
    'accountname' => 'Example GmbH',
    'account_no' => 'ACC-10',
    'datev_debtor_account' => '10010',
    'datev_vat_id' => 'DE123456789',
    'account_bill_street' => 'Musterstraße 1',
    'account_bill_pobox' => '',
    'account_bill_code' => '10115',
    'account_bill_city' => 'Berlin',
    'account_bill_country' => 'Deutschland',
    'account_phone' => '+49 30 123456',
    'account_email' => 'rechnung@example.test',
    'account_website' => 'https://example.test',
    'account_fax' => '',
);
$exporterSettings['derive_debtor_from_account_no'] = 0;
$settings->setValue($exporter, $exporterSettings);
$errors->setValue($exporter, array());
$warnings->setValue($exporter, array());
$masterRows = $buildDebtorRows->invoke($exporter, array($accountInvoice, $accountInvoice));
datevAssert(count($masterRows) === 1, 'DATEV debtor master data must deduplicate repeated accounts.');

$conflictingInvoice = $accountInvoice;
$conflictingInvoice['invoice_no'] = 'RE-11';
$conflictingInvoice['accountid'] = 11;
$conflictingInvoice['accountname'] = 'Other GmbH';
$conflictingInvoice['account_no'] = 'ACC-11';
$errors->setValue($exporter, array());
$warnings->setValue($exporter, array());
$masterRows = $buildDebtorRows->invoke($exporter, array($accountInvoice, $conflictingInvoice));
datevAssert(count($masterRows) === 1, 'Conflicting DATEV debtor accounts must not create duplicate master rows.');
datevAssert(count($errors->getValue($exporter)) === 1,
    'Conflicting DATEV debtor accounts must block the export.');

$collectiveInvoice = $accountInvoice;
$collectiveInvoice['datev_debtor_account'] = '';
$errors->setValue($exporter, array());
$warnings->setValue($exporter, array());
$masterRows = $buildDebtorRows->invoke($exporter, array($collectiveInvoice));
datevAssert(count($masterRows) === 0, 'Collective debtors must not be exported as debtor master records.');
datevAssert(count($warnings->getValue($exporter)) === 1,
    'Collective debtors must produce a debtor master data warning.');
$longContactInvoice = $accountInvoice;
$longContactInvoice['account_email'] = 'kontakt@alpenblick-systemtechnik-gmbh-co-kg-1.example.invalid';
$longContactInvoice['account_website'] = 'https://nordlicht-telekommunikation-gmbh-co-kg-4.example.invalid';
$errors->setValue($exporter, array());
$warnings->setValue($exporter, array());
$masterRows = $buildDebtorRows->invoke($exporter, array($longContactInvoice));
datevAssert($masterRows[0]['email'] === '' && $masterRows[0]['website'] === '',
    'Overlong optional DATEV contact fields must be left empty.');
$contactWarnings = implode("\n", $warnings->getValue($exporter));
datevAssert(strpos($contactWarnings, 'Example GmbH') !== false
    && strpos($contactWarnings, 'E-Mail') !== false && strpos($contactWarnings, 'Internet') !== false,
    'Overlong DATEV contact warnings must identify the account and affected fields.');
datevAssert($longContactInvoice['account_email'] === 'kontakt@alpenblick-systemtechnik-gmbh-co-kg-1.example.invalid',
    'DATEV contact validation must not alter the CRM source value.');
$debtorCsv = $exporter->renderDebtorCsv(array(array(
    'account' => '10123',
    'name' => 'Müller & Söhne GmbH',
    'short_name' => 'Müller & Söhne',
    'eu_country' => 'DE',
    'eu_vat_id' => '123456789',
    'address_type' => 'STR',
    'street' => 'Musterstraße 1',
    'post_office_box' => '',
    'postal_code' => '10115',
    'city' => 'Berlin',
    'country' => 'DE',
    'phone' => '+49 30 123456',
    'email' => 'rechnung@example.test',
    'website' => 'https://example.test',
    'fax' => '+49 30 654321',
    'customer_number' => 'ACC-123',
)), '2026-11-01');
datevAssert(substr($debtorCsv, -2) === "\r\n", 'DATEV debtor master data CSV must end with CR/LF.');
datevAssert(!preg_match('/(?<!\r)\n/', $debtorCsv), 'DATEV debtor master data CSV contains a bare LF.');
$debtorLines = explode("\r\n", rtrim($debtorCsv, "\r\n"));
datevAssert(count($debtorLines) === 3, 'DATEV debtor CSV must contain header, columns and one master row.');
$debtorHeader = str_getcsv($debtorLines[0], ';', '"', '');
datevAssert(count($debtorHeader) === 31, 'DATEV debtor EXTF header width is invalid.');
datevAssert($debtorHeader[2] === '16' && $debtorHeader[3] === 'Debitoren/Kreditoren'
    && $debtorHeader[4] === '5', 'DATEV debtor EXTF category or format version is invalid.');
$debtorColumnNames = str_getcsv(iconv('Windows-1252', 'UTF-8', $debtorLines[1]), ';', '"', '');
$debtorFields = str_getcsv(iconv('Windows-1252', 'UTF-8', $debtorLines[2]), ';', '"', '');
datevAssert(count($debtorColumnNames) === 254 && count($debtorFields) === 254,
    'DATEV debtor master data row width is invalid.');
datevAssert($debtorFields[0] === '10123', 'DATEV debtor master account is invalid.');
datevAssert($debtorFields[1] === 'Müller & Söhne GmbH' && $debtorFields[6] === '2',
    'DATEV debtor company identity is invalid.');
datevAssert($debtorFields[8] === 'DE' && $debtorFields[9] === '123456789',
    'DATEV debtor VAT ID must be split into EU country and ID.');
datevAssert($debtorFields[14] === 'STR' && $debtorFields[15] === 'Musterstraße 1'
    && $debtorFields[25] === '1', 'DATEV debtor correspondence address is invalid.');
datevAssert($debtorFields[98] === 'ACC-123', 'DATEV customer number is invalid.');
$bookingText = $reflection->getMethod('bookingText');
if (PHP_VERSION_ID < 80100) {
    $bookingText->setAccessible(true);
}
datevAssert($bookingText->invoke($exporter, 'Müller &amp; Söhne', 'RE-1001') === 'Müller & Söhne RE-1001',
    'DATEV booking text must decode stored HTML entities.');
$row = array(
    'invoice_id' => 42,
    'amount' => 119.00,
    'side' => 'S',
    'currency' => '',
    'rate' => '',
    'base_amount' => '',
    'base_currency' => '',
    'account' => '10001',
    'counter_account' => '8400',
    'bu_key' => '3',
    'document_date' => '1511',
    'document_number' => 'RE-1001',
    'due_date' => '151226',
    'text' => 'Müller & Söhne RE-1001',
    'eu_vat_id' => '',
    'eu_rate' => '',
    'tax_rate' => 19,
);
$foreignCurrencyRow = $row;
$foreignCurrencyRow['amount'] = 119.00;
$foreignCurrencyRow['currency'] = 'USD';
$foreignCurrencyRow['rate'] = 1.2;
$foreignCurrencyRow['base_amount'] = 99.17;
$foreignCurrencyRow['base_currency'] = 'EUR';
$foreignCurrencyRow['document_number'] = 'RE-1002';
$documentGuid = '12345678-1234-4123-8123-123456789ABC';
$csv = $exporter->renderCsvWithDocumentLinks(
    array($row, $foreignCurrencyRow), '2026-11-01', '2026-11-30', array(42 => $documentGuid)
);

datevAssert(substr($csv, -2) === "\r\n", 'DATEV CSV must end with CR/LF.');
datevAssert(!preg_match('/(?<!\r)\n/', $csv), 'DATEV CSV contains a bare LF.');
$lines = explode("\r\n", rtrim($csv, "\r\n"));
datevAssert(count($lines) === 4, 'DATEV CSV must contain header, columns and two booking rows.');
datevAssert(strpos($lines[0], '"EXTF";700;21;"Buchungsstapel"') === 0, 'DATEV EXTF header is invalid.');
datevAssert(count(str_getcsv($lines[0], ';', '"', '')) === 31, 'DATEV EXTF header width is invalid.');
$headerFields = str_getcsv($lines[0], ';', '"', '');
datevAssert($headerFields[26] === '03', 'DATEV header must contain the numeric SKR code.');
datevAssert(count(str_getcsv($lines[1], ';', '"', '')) === 125, 'DATEV column header width is invalid.');
datevAssert(count(str_getcsv($lines[2], ';', '"', '')) === 125, 'DATEV booking row width is invalid.');
datevAssert(count(str_getcsv($lines[3], ';', '"', '')) === 125, 'DATEV foreign-currency row width is invalid.');
$columnNames = str_getcsv($lines[1], ';', '"', '');
$bookingFields = str_getcsv($lines[2], ';', '"', '');
datevAssert($bookingFields[array_search('Konto', $columnNames, true)] === '10001', 'Customer debtor account is invalid.');
datevAssert(iconv('Windows-1252', 'UTF-8', $bookingFields[array_search('Buchungstext', $columnNames, true)]) === 'Müller & Söhne RE-1001',
    'DATEV booking text must contain decoded HTML entities.');
datevAssert($bookingFields[array_search('Festschreibung', $columnNames, true)] === '0',
    'DATEV booking rows must explicitly disable finalization.');
datevAssert($bookingFields[array_search('Steuersatz', $columnNames, true)] === '',
    'DATEV tax rate selection must remain empty for automatic tax accounts.');
datevAssert($bookingFields[array_search('Beleglink', $columnNames, true)] === 'BEDI "'.$documentGuid.'"',
    'DATEV booking row must contain the matching BEDI document link.');
datevAssert(strpos($lines[2], '119,00;"S";') === 0, 'DATEV amount or debit/credit marker is invalid.');
datevAssert(strpos($lines[3], '119,00;"S";"USD";1,200000;99,17;"EUR";') === 0,
    'DATEV foreign-currency fields are invalid.');
datevAssert(strpos($csv, chr(252)) !== false, 'DATEV CSV must be encoded as Windows-1252.');

class Vtiger_Request
{
    private $values;

    public function __construct(array $values = array())
    {
        $this->values = $values;
    }

    public function get($name)
    {
        return isset($this->values[$name]) ? $this->values[$name] : null;
    }

    public function validateWriteAccess()
    {
        return true;
    }
}

class Vtiger_Action_Controller
{
    public function validateRequest(Vtiger_Request $request): bool
    {
        return true;
    }
}

class Settings_Vtiger_Index_Action extends Vtiger_Action_Controller
{
}

class AppException extends Exception
{
}

function vtranslate($label, $module = '')
{
    return $label;
}

require_once dirname(__DIR__, 2).'/modules/Settings/Datev/actions/Save.php';
require_once dirname(__DIR__, 2).'/modules/Reports/actions/DatevExport.php';
foreach (array('Settings_Datev_Save_Action', 'Reports_DatevExport_Action') as $actionClass) {
    $returnType = (new ReflectionMethod($actionClass, 'validateRequest'))->getReturnType();
    datevAssert($returnType && (string) $returnType === 'bool',
        $actionClass.' must keep the controller-compatible bool return type.');
}
$betaRejected = false;
try {
    (new Reports_DatevExport_Action())->process(new Vtiger_Request());
} catch (AppException $exception) {
    $betaRejected = $exception->getMessage() === 'LBL_DATEV_BETA_CONFIRM_REQUIRED';
}
datevAssert($betaRejected, 'DATEV export must reject downloads without beta disclaimer acceptance.');

echo "DATEV export tests passed.\n";
