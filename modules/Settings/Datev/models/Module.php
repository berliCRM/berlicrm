<?php

require_once 'modules/Settings/Vtiger/models/Module.php';

class Settings_Datev_Module_Model extends Settings_Vtiger_Module_Model
{
    var $name = 'Datev';

    const INDEX_URL = 'index.php?module=Datev&parent=Settings&view=Index';

    /**
     * Return conservative DATEV account presets based on standard automatic tax accounts.
     * Tax-free domestic revenue and taxable EU cases deliberately remain unassigned because
     * they require a more specific tax classification than the current mapping provides.
     */
    public static function getPresets()
    {
        return array(
            'SKR03' => array(
                'chart' => 'SKR03',
                'mappings' => self::presetMappings(array(
                    'domestic:7' => '8300',
                    'domestic:19' => '8400',
                    'eu:0' => '8125',
                )),
            ),
            'SKR04' => array(
                'chart' => 'SKR04',
                'mappings' => self::presetMappings(array(
                    'domestic:7' => '4300',
                    'domestic:19' => '4400',
                    'eu:0' => '4125',
                )),
            ),
        );
    }

    private static function presetMappings(array $accounts)
    {
        $mappings = array();
        foreach (array('domestic', 'eu') as $jurisdiction) {
            foreach (array(0, 7, 19) as $rate) {
                $key = $jurisdiction.':'.$rate;
                $mappings[] = array(
                    'jurisdiction' => $jurisdiction,
                    'tax_rate' => $rate,
                    'revenue_account' => isset($accounts[$key]) ? $accounts[$key] : '',
                    'bu_key' => '',
                );
            }
        }
        return $mappings;
    }

    public function getDefaultUrl()
    {
        return self::INDEX_URL;
    }

    public static function ensureSchema()
    {
        $db = PearDatabase::getInstance();
        $db->pquery("CREATE TABLE IF NOT EXISTS `berli_datev_settings` (
            `id` tinyint(1) NOT NULL DEFAULT 1,
            `advisor_number` varchar(7) DEFAULT NULL,
            `client_number` varchar(10) DEFAULT NULL,
            `fiscal_year_start` char(4) NOT NULL DEFAULT '0101',
            `ledger_length` tinyint(1) NOT NULL DEFAULT 4,
            `base_currency` char(3) NOT NULL DEFAULT 'EUR',
            `chart` varchar(10) NOT NULL DEFAULT 'SKR03',
            `origin_code` varchar(2) NOT NULL DEFAULT 'RE',
            `derive_debtor_from_account_no` tinyint(1) NOT NULL DEFAULT 0,
            `collective_debtor` varchar(9) DEFAULT NULL,
            `shipping_account` varchar(9) DEFAULT NULL,
            `adjustment_account` varchar(9) DEFAULT NULL,
            `vat_id_field` varchar(64) NOT NULL DEFAULT 'siccode',
            `updated_by` int(19) DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci", array());
        $db->pquery("INSERT IGNORE INTO berli_datev_settings (id) VALUES (1)", array());
        $deriveDebtorColumn = $db->pquery(
            "SHOW COLUMNS FROM `berli_datev_settings` LIKE 'derive_debtor_from_account_no'",
            array()
        );
        if (!$db->num_rows($deriveDebtorColumn)) {
            $db->pquery(
                'ALTER TABLE `berli_datev_settings` '
                .'ADD `derive_debtor_from_account_no` tinyint(1) NOT NULL DEFAULT 0 AFTER `origin_code`',
                array()
            );
        }

        $db->pquery("CREATE TABLE IF NOT EXISTS `berli_datev_tax_mapping` (
            `jurisdiction` varchar(20) NOT NULL,
            `tax_rate` decimal(7,3) NOT NULL,
            `revenue_account` varchar(9) DEFAULT NULL,
            `bu_key` varchar(4) DEFAULT NULL,
            PRIMARY KEY (`jurisdiction`, `tax_rate`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci", array());

        $mappingCountResult = $db->pquery('SELECT COUNT(*) AS mapping_count FROM berli_datev_tax_mapping', array());
        $mappingCount = (int) $db->query_result($mappingCountResult, 0, 'mapping_count');
        $seedMappings = null;
        if ($mappingCount === 0) {
            $settingsResult = $db->pquery('SELECT chart FROM berli_datev_settings WHERE id = 1', array());
            $chart = $db->query_result($settingsResult, 0, 'chart');
            $presets = self::getPresets();
            $seedMappings = $presets[isset($presets[$chart]) ? $chart : 'SKR03']['mappings'];
        }

        $emptyMappings = self::presetMappings(array());
        foreach ($seedMappings === null ? $emptyMappings : $seedMappings as $mapping) {
            $db->pquery(
                'INSERT IGNORE INTO berli_datev_tax_mapping '
                .'(jurisdiction, tax_rate, revenue_account, bu_key) VALUES (?, ?, ?, ?)',
                array(
                    $mapping['jurisdiction'],
                    $mapping['tax_rate'],
                    $mapping['revenue_account'],
                    $mapping['bu_key'],
                )
            );
        }

        $db->pquery("CREATE TABLE IF NOT EXISTS `berli_datev_export` (
            `export_id` int(19) NOT NULL AUTO_INCREMENT,
            `report_id` int(19) NOT NULL,
            `user_id` int(19) NOT NULL,
            `period_from` date NOT NULL,
            `period_to` date NOT NULL,
            `filename` varchar(255) NOT NULL,
            `invoice_count` int(11) NOT NULL DEFAULT 0,
            `booking_count` int(11) NOT NULL DEFAULT 0,
            `sha256` char(64) NOT NULL,
            `created_at` datetime NOT NULL,
            PRIMARY KEY (`export_id`),
            KEY `datev_export_report_idx` (`report_id`),
            KEY `datev_export_created_idx` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci", array());

        $db->pquery("CREATE TABLE IF NOT EXISTS `berli_datev_export_invoice` (
            `export_id` int(19) NOT NULL,
            `invoice_id` int(19) NOT NULL,
            `document_guid` char(36) DEFAULT NULL,
            PRIMARY KEY (`export_id`, `invoice_id`),
            KEY `datev_export_invoice_idx` (`invoice_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci", array());
        $guidColumn = $db->pquery("SHOW COLUMNS FROM `berli_datev_export_invoice` LIKE 'document_guid'", array());
        if (!$db->num_rows($guidColumn)) {
            $db->pquery('ALTER TABLE `berli_datev_export_invoice` ADD `document_guid` char(36) DEFAULT NULL AFTER `invoice_id`', array());
        }
    }

    public static function getSettings()
    {
        self::ensureSchema();
        $db = PearDatabase::getInstance();
        $result = $db->pquery('SELECT * FROM berli_datev_settings WHERE id = 1', array());
        return $db->query_result_rowdata($result, 0);
    }

    public static function getTaxMappings()
    {
        self::ensureSchema();
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            'SELECT jurisdiction, tax_rate, revenue_account, bu_key '
            .'FROM berli_datev_tax_mapping ORDER BY jurisdiction, tax_rate',
            array()
        );
        $mappings = array();
        while ($row = $db->fetchByAssoc($result)) {
            $mappings[] = $row;
        }
        return $mappings;
    }

    public static function saveSettings(array $values, array $mappings, $userId)
    {
        self::ensureSchema();
        $db = PearDatabase::getInstance();
        $db->pquery(
            'UPDATE berli_datev_settings SET advisor_number=?, client_number=?, fiscal_year_start=?, '
            .'ledger_length=?, base_currency=?, chart=?, origin_code=?, derive_debtor_from_account_no=?, collective_debtor=?, '
            .'shipping_account=?, adjustment_account=?, vat_id_field=?, updated_by=?, updated_at=? WHERE id=1',
            array(
                self::digits($values['advisor_number'], 7),
                self::digits($values['client_number'], 10),
                self::fiscalStart($values['fiscal_year_start']),
                max(4, min(8, (int) $values['ledger_length'])),
                strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) $values['base_currency']), 0, 3)),
                in_array($values['chart'], array('SKR03', 'SKR04'), true) ? $values['chart'] : 'SKR03',
                strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) $values['origin_code']), 0, 2)),
                empty($values['derive_debtor_from_account_no']) ? 0 : 1,
                self::digits($values['collective_debtor'], 9),
                self::digits($values['shipping_account'], 9),
                self::digits($values['adjustment_account'], 9),
                preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', (string) $values['vat_id_field'])
                    ? $values['vat_id_field'] : 'siccode',
                (int) $userId,
                date('Y-m-d H:i:s'),
            )
        );

        foreach ($mappings as $mapping) {
            $jurisdiction = isset($mapping['jurisdiction']) ? $mapping['jurisdiction'] : '';
            if (!in_array($jurisdiction, array('domestic', 'eu'), true)) {
                continue;
            }
            $rate = round((float) $mapping['tax_rate'], 3);
            $db->pquery(
                'INSERT INTO berli_datev_tax_mapping (jurisdiction, tax_rate, revenue_account, bu_key) '
                .'VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE revenue_account=VALUES(revenue_account), bu_key=VALUES(bu_key)',
                array(
                    $jurisdiction,
                    $rate,
                    self::digits($mapping['revenue_account'], 9),
                    self::digits($mapping['bu_key'], 4),
                )
            );
        }
    }

    public static function registerAll()
    {
        self::ensureSchema();
        self::registerSettingsMenu();
        self::registerFields();
        self::registerReportTemplate();
    }

    public static function registerSettingsMenu()
    {
        $db = PearDatabase::getInstance();
        $existing = $db->pquery('SELECT fieldid FROM vtiger_settings_field WHERE name=?', array('LBL_DATEV_EXPORT'));
        if ($db->num_rows($existing)) {
            $db->pquery(
                'UPDATE vtiger_settings_field SET linkto=?, description=?, active=0 WHERE name=?',
                array(self::INDEX_URL, 'LBL_DATEV_EXPORT_DESCRIPTION', 'LBL_DATEV_EXPORT')
            );
            return;
        }
        $block = $db->pquery('SELECT blockid FROM vtiger_settings_blocks WHERE label=?', array('LBL_OTHER_SETTINGS'));
        if (!$db->num_rows($block)) {
            return;
        }
        $blockId = (int) $db->query_result($block, 0, 'blockid');
        $max = $db->pquery('SELECT MAX(fieldid) AS maxid FROM vtiger_settings_field', array());
        $fieldId = max($db->getUniqueID('vtiger_settings_field'), (int) $db->query_result($max, 0, 'maxid') + 1);
        $sequence = $db->pquery('SELECT MAX(sequence) AS maxseq FROM vtiger_settings_field WHERE blockid=?', array($blockId));
        $db->pquery('UPDATE vtiger_settings_field_seq SET id=?', array($fieldId));
        $db->pquery(
            'INSERT INTO vtiger_settings_field '
            .'(fieldid,blockid,name,iconpath,description,linkto,sequence,active,pinned) VALUES (?,?,?,?,?,?,?,0,0)',
            array($fieldId, $blockId, 'LBL_DATEV_EXPORT', 'taxConfiguration.gif',
                'LBL_DATEV_EXPORT_DESCRIPTION', self::INDEX_URL,
                (int) $db->query_result($sequence, 0, 'maxseq') + 1)
        );
    }

    public static function registerFields()
    {
        self::registerField('Accounts', 'LBL_CUSTOM_INFORMATION', 'DATEV Debitorenkonto',
            'datev_debtor_account', 'V~O', 1, 'VARCHAR(9)');
        self::registerField('Products', 'LBL_CUSTOM_INFORMATION', 'DATEV Erlöskonto',
            'datev_revenue_account', 'V~O', 1, 'VARCHAR(9)');
        self::registerField('Services', 'LBL_CUSTOM_INFORMATION', 'DATEV Erlöskonto',
            'datev_revenue_account', 'V~O', 1, 'VARCHAR(9)');
        self::registerField('Invoice', 'LBL_CUSTOM_INFORMATION', 'DATEV §13b / Reverse Charge',
            'datev_reverse_charge', 'C~O', 56, 'VARCHAR(3)');
    }

    private static function registerField($moduleName, $blockLabel, $label, $name, $type, $uiType, $columnType)
    {
        $module = Vtiger_Module::getInstance($moduleName);
        if (!$module || Vtiger_Field::getInstance($name, $module)) {
            return;
        }
        $block = Vtiger_Block::getInstance($blockLabel, $module);
        if (!$block) {
            return;
        }
        $field = new Vtiger_Field();
        $field->name = $name;
        $field->label = $label;
        $field->table = $module->basetable;
        $field->column = $name;
        $field->columntype = $columnType;
        $field->uitype = $uiType;
        $field->typeofdata = $type;
        $field->displaytype = 1;
        $field->generatedtype = 2;
        $field->info_type = 'BAS';
        $block->addField($field);
    }

    public static function registerReportTemplate()
    {
        $db = PearDatabase::getInstance();
        $existing = $db->pquery('SELECT reportid FROM vtiger_report WHERE reportname=?', array('DATEV - Ausgangsrechnungen'));
        if ($db->num_rows($existing)) {
            return;
        }
        $folder = $db->pquery('SELECT folderid FROM vtiger_reportfolder WHERE foldername=?', array('Invoice Reports'));
        if (!$db->num_rows($folder)) {
            return;
        }
        $reportId = $db->getUniqueID('vtiger_selectquery');
        $db->pquery('INSERT INTO vtiger_selectquery (queryid,startindex,numofobjects) VALUES (?,0,0)', array($reportId));
        $db->pquery(
            'INSERT INTO vtiger_report '
            .'(reportid,folderid,reportname,description,reporttype,queryid,state,customizable,category,owner,sharingtype) '
            .'VALUES (?,?,?,?,?,?,?,1,1,1,?)',
            array($reportId, $db->query_result($folder, 0, 'folderid'), 'DATEV - Ausgangsrechnungen',
                'Anpassbare Auswahl und Vorschau fuer den DATEV-Export', 'tabular', $reportId, 'CUSTOM', 'Public')
        );
        $db->pquery(
            'INSERT INTO vtiger_reportmodules (reportmodulesid,primarymodule,secondarymodules) VALUES (?,?,?)',
            array($reportId, 'Invoice', '')
        );
        $columns = array(
            'vtiger_invoice:invoice_no:Invoice_Invoice_No:invoice_no:V',
            'vtiger_invoice:invoicedate:Invoice_Invoice_Date:invoicedate:D',
            'vtiger_invoice:duedate:Invoice_Due_Date:duedate:D',
            'vtiger_accountInvoice:accountname:Invoice_Account_Name:account_id:I',
            'vtiger_invoice:invoicestatus:Invoice_Status:invoicestatus:V',
            'vtiger_invoice:subtotal:Invoice_Sub_Total:hdnSubTotal:N',
            'vtiger_invoice:total:Invoice_Total:hdnGrandTotal:N',
            'vtiger_currency_infoInvoice:currency_code:Invoice_Currency:currency_id:V',
            'vtiger_inventoryproductrel:quantity:Invoice_Quantity:quantity:N',
            'vtiger_inventoryproductrel:listprice:Invoice_List_Price:listprice:N',
            'vtiger_inventoryproductrel:tax1:Invoice_Tax1:tax1:V',
        );
        foreach ($columns as $index => $column) {
            $db->pquery(
                'INSERT INTO vtiger_selectcolumn (queryid,columnindex,columnname) VALUES (?,?,?)',
                array($reportId, $index, $column)
            );
        }
        $db->pquery('INSERT IGNORE INTO vtiger_reporttype (reportid,data) VALUES (?,?)', array($reportId, 'tabular'));
    }

    private static function digits($value, $maxLength)
    {
        $value = preg_replace('/\D/', '', (string) $value);
        return $value === '' ? null : substr($value, 0, $maxLength);
    }

    private static function fiscalStart($value)
    {
        $value = preg_replace('/\D/', '', (string) $value);
        if (strlen($value) !== 4) {
            return '0101';
        }
        $month = (int) substr($value, 0, 2);
        $day = (int) substr($value, 2, 2);
        return checkdate($month, $day, 2024) ? $value : '0101';
    }
}
