<?php
/**
 * Provides the Spreadsheet component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/Access.php';
require_once __DIR__ . '/Validation.php';
require_once __DIR__ . '/Entity.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Reads bounded XLSX imports and writes permission-aware Excel workbooks.
 *
 * @package WFPotsdam
 */
final class WFSpreadsheet
{
    /**
     * Stores max rows for this component.
     *
     * @var mixed
     */
    public const MAX_ROWS = 2000;
    /**
     * Stores max columns for this component.
     *
     * @var mixed
     */
    public const MAX_COLUMNS = 150;

    /**
     * Selects editable import fields while excluding system-managed values and ownership.
     *
     * @param string $module Validated CRM module name.
     * @return array Result values keyed by their identifiers.
     */
    public static function importFields(string $module): array
    {
        $fields = WFAccess::fields($module, true);
        foreach (array_merge(['id', 'wf_number', 'createdtime', 'modifiedtime', 'modifiedby', 'assigned_user_id'], WFSchema::GEO_FIELDS) as $name) {
            unset($fields[$name]);
        }
        return $fields;
    }

    /**
     * Parses a bounded XLSX workbook and produces validated preview rows without saving records.
     *
     * @param string $path Destination or source file path.
     * @param string $module Validated CRM module name.
     * @return array Result values keyed by their identifiers.
     */
    public static function read(string $path, string $module): array
    {
        WFSchema::table($module);
        // XLSX only: bounded decompression and no formulas, macros or external-link evaluation.
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) { throw new InvalidArgumentException('Gültige XLSX-Datei erwartet.'); }
        $expanded = 0;
        try {
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $entry = $zip->statIndex($i);
                $expanded += $entry['size'];
                if ($expanded > 50 * 1024 * 1024 || $zip->numFiles > 1000) {
                    throw new InvalidArgumentException('XLSX-Datei ist zu groß.');
                }
                if (preg_match('~(^|/)(externalLinks|vbaProject)~i', $entry['name'])) {
                    throw new InvalidArgumentException('Externe Verknüpfungen und Makros sind nicht zulässig.');
                }
            }
        } finally { $zip->close(); }
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(false);
        $info = $reader->listWorksheetInfo($path);
        if (count($info) !== 1 || $info[0]['totalRows'] > self::MAX_ROWS + 1 || $info[0]['totalColumns'] > self::MAX_COLUMNS) {
            throw new InvalidArgumentException('Genau ein Tabellenblatt mit höchstens 2000 Datenzeilen und 150 Spalten verwenden.');
        }
        $book = $reader->load($path);
        try {
            $sheet = $book->getActiveSheet();
            $headers = [];
            $allowed = self::importFields($module);
            for ($col = 1; $col <= $info[0]['totalColumns']; ++$col) {
                $header = trim((string)$sheet->getCell([$col, 1])->getValue());
                if ($header === '' || in_array($header, $headers, true)) { throw new InvalidArgumentException('Leere oder doppelte Spaltenüberschrift.'); }
                if (!isset($allowed[$header]) && !in_array($header, array_merge(['id', 'wf_number', 'createdtime', 'modifiedtime', 'assigned_user_id', 'modifiedby'], WFSchema::GEO_FIELDS), true)) {
                    throw new InvalidArgumentException('Unbekannte oder nicht bearbeitbare Spalte: ' . $header);
                }
                $headers[$col] = $header;
            }
            if (!in_array('wf_name', $headers, true)) { throw new InvalidArgumentException('Spalte wf_name fehlt.'); }
            $rows = [];
            for ($row = 2; $row <= $info[0]['totalRows']; ++$row) {
                $data = []; $error = ''; $hasValue = false;
                foreach ($headers as $col => $name) {
                    $cell = $sheet->getCell([$col, $row]);
                    if ($cell->getDataType() === DataType::TYPE_FORMULA || $cell->getDataType() === DataType::TYPE_ERROR) {
                        $error = 'Formel oder Excel-Fehlerwert in Zeile ' . $row . '.';
                    }
                    $value = $cell->getValue();
                    if ($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) { $value = $value->getPlainText(); }
                    $value = $value ?? '';
                    $hasValue = $hasValue || $value !== '';
                    if (!isset($allowed[$name])) { continue; }
                    if ($allowed[$name]->getFieldDataType() === 'date' && is_numeric($value) && \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                        $value = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)->format('Y-m-d');
                    }
                    $data[$name] = $value;
                }
                if (!$hasValue) { continue; }
                $rows[] = ['line' => $row, 'data' => $data, 'status' => '', 'error' => $error];
            }
            return self::preview($module, $rows);
        } finally { $book->disconnectWorksheets(); }
    }

    /**
     * Validates import values, active picklist choices, mandatory fields and reference permissions.
     *
     * @param string $module Validated CRM module name.
     * @param array $data Field names mapped to their values.
     * @return array Result values keyed by their identifiers.
     */
    public static function validateRow(string $module, array $data): array
    {
        $fields = self::importFields($module);
        // Ownership is set again on every validation, including a stored preview's commit.
        unset($data['assigned_user_id']);
        if (array_diff(array_keys($data), array_keys($fields))) {
            throw new InvalidArgumentException('Feldberechtigungen wurden geändert.');
        }
        global $current_user;
        $data['assigned_user_id'] = $current_user->id;
        foreach ($fields as $name => $field) {
            if (!array_key_exists($name, $data) && $field->get('defaultvalue') !== '') { $data[$name] = $field->get('defaultvalue'); }
            if ($field->isMandatory() && (!isset($data[$name]) || trim((string)$data[$name]) === '')) {
                throw new InvalidArgumentException($field->get('label') . ' ist erforderlich.');
            }
            if (isset($data[$name]) && $data[$name] !== '' && in_array($field->getFieldDataType(), ['picklist', 'multipicklist'], true)) {
                $values = $field->getFieldDataType() === 'multipicklist' ? explode(' |##| ', $data[$name]) : [$data[$name]];
                if (array_diff($values, array_keys($field->getPicklistValues() ?: []))) {
                    throw new InvalidArgumentException($field->get('label') . ': nicht zugelassener Auswahllistenwert.');
                }
            }
            if ($field->isReferenceField() && !empty($data[$name])) {
                $db = PearDatabase::getInstance();
                $res = $db->pquery('SELECT setype FROM vtiger_crmentity WHERE crmid=? AND deleted=0', [(int)$data[$name]]);
                $type = $res ? $db->query_result($res, 0, 'setype') : '';
                $refModules = $field->getReferenceList();
                if (!in_array($type, $refModules, true)) { throw new InvalidArgumentException('Ungültige Referenz: ' . $name); }
                WFAccess::record($type, $data[$name]);
            }
            if (isset($data[$name]) && $field->get('uitype') == 56 && !in_array((string)$data[$name], ['', '0', '1'], true)) {
                throw new InvalidArgumentException($name . ': 0 oder 1 erwartet.');
            }
        }
        return WFValidation::validate($module, $data, true);
    }

    /**
     * Classifies import rows and checks duplicates within the workbook and the CRM.
     *
     * @param string $module Validated CRM module name.
     * @param array $rows Parsed workbook rows with status and validation messages.
     * @return array Result values keyed by their identifiers.
     */
    public static function preview(string $module, array $rows): array
    {
        $seen = [];
        foreach ($rows as &$row) {
            if ($row['error']) { $row['status'] = 'Fehler'; continue; }
            try {
                $row['data'] = self::validateRow($module, $row['data']);
                $keys = in_array($module, ['WFProperties', 'WFEstates'], true) ? WFValidation::fingerprints($row['data']) : [];
                if (array_intersect_key($seen, array_flip(array_values($keys)))) {
                    $row['status'] = 'Dublette in Datei';
                } elseif ($keys && WFEntity::duplicates($module, $row['data'])) {
                    // Reveal no IDs or labels of potentially inaccessible duplicate records.
                    $row['status'] = 'Dublette im CRM';
                } else { $row['status'] = 'Neu'; }
                foreach ($keys as $hash) { $seen[$hash] = true; }
            } catch (Exception $e) { $row['status'] = 'Fehler'; $row['error'] = $e->getMessage(); }
        }
        unset($row);
        return $rows;
    }

    /**
     * Revalidates and saves a new imported record through the normal CRM save pipeline.
     *
     * @param string $module Validated CRM module name.
     * @param array $data Field names mapped to their values.
     * @return Vtiger_Record_Model Result of the operation.
     */
    public static function createRecord(string $module, array $data)
    {
        $data = self::validateRow($module, $data);
        $record = Vtiger_Record_Model::getCleanInstance($module);
        $fields = WFAccess::fields($module, true);
        foreach ($data as $name => $value) {
            if ($name !== 'assigned_user_id' && !isset($fields[$name])) { continue; }
            if (isset($fields[$name]) && $value !== '' && $value !== null) {
                $type = $fields[$name]->getFieldDataType();
                if ($type === 'date') { $value = DateTimeField::convertToUserFormat($value); }
                elseif ($type === 'currency') { $value = CurrencyField::convertToUserFormat($value); }
                elseif (in_array($type, ['double', 'integer'], true)) { $value = NumberField::convertToUserFormat($value); }
            }
            $record->set($name, $value);
        }
        $record->save();
        return $record;
    }

    /**
     * Writes the requested permission-aware output document to a temporary file.
     *
     * @param string $module Validated CRM module name.
     * @param string $path Destination or source file path.
     * @param bool $template Template text or template-export flag.
     * @return void No return value.
     */
    public static function write(string $module, string $path, bool $template = false): void
    {
        $fields = $template ? self::importFields($module) : WFAccess::fields($module);
        if (count($fields) > self::MAX_COLUMNS - 1) { throw new AppException('Zu viele Felder für den Excel-Austausch.'); }
        $book = new Spreadsheet();
        try {
            $sheet = $book->getActiveSheet(); $sheet->setTitle('Objektdaten');
            $headers = $template ? array_keys($fields) : array_merge(['id'], array_keys($fields));
            foreach ($headers as $i => $name) { $sheet->setCellValueExplicit([$i + 1, 1], $name, DataType::TYPE_STRING); }
            $row = 2;
            $ids = $template ? [] : WFAccess::ids($module);
            if (count($ids) > self::MAX_ROWS) { throw new AppException('Der Excel-Austausch ist auf 2000 Datensätze begrenzt. Für größere Datenbestände den Standardexport verwenden.'); }
            foreach ($ids as $id) {
                $record = WFAccess::record($module, $id);
                foreach ($headers as $i => $name) {
                    $value = $name === 'id' ? $id : $record->get($name);
                    // Explicit strings preserve identifiers, leading zeroes, rich HTML, and neutralize formulas.
                    $sheet->setCellValueExplicit([$i + 1, $row], (string)($value ?? ''), DataType::TYPE_STRING);
                }
                ++$row;
            }
            $sheet->freezePane('A2');
            $sheet->getStyle('1:1')->getFont()->setBold(true);
            (new Xlsx($book))->save($path);
        } finally { $book->disconnectWorksheets(); }
    }
}
