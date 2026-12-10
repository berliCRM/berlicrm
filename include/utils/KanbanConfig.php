<?php
/**
 * Repeatable schema installation; preserves all existing administrator choices.
 * @package berliCRM.Install
 */
class BerliCRM_Kanban_Config_Installer {
    /**
     * Create configuration tables and seed missing module defaults.
     * DDL runs before the per-module seed transactions. Re-running completes an
     * interrupted installation without replacing saved administrator choices.
     * @param PearDatabase $db Current CRM database connection.
     * @param callable|null $progress Optional observer receiving a plain-text progress message.
     * @return void
     * @throws RuntimeException On schema, seed or transaction failure.
     * @throws Throwable On a database failure; the current seed is rolled back.
     */
    public static function install($db, $progress = null) {
        require_once dirname(__DIR__, 2).'/modules/Vtiger/models/KanbanConfig.php';
        $definitions = array(
            'CREATE TABLE IF NOT EXISTS vtiger_kanban_config (module_name VARCHAR(100) NOT NULL, group_by VARCHAR(20) NOT NULL,
                scope VARCHAR(20) NOT NULL, sort_field VARCHAR(100) NOT NULL, sort_direction VARCHAR(4) NOT NULL,
                PRIMARY KEY (module_name)) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci',
            'CREATE TABLE IF NOT EXISTS vtiger_kanban_fields (module_name VARCHAR(100) NOT NULL, field_name VARCHAR(100) NOT NULL,
                sequence INT NOT NULL, PRIMARY KEY (module_name,field_name), UNIQUE KEY module_sequence (module_name,sequence))
                ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci'
        );
        foreach ($definitions as $index => $sql) {
            if (is_callable($progress)) { $progress('Checking table '.($index === 0 ? 'vtiger_kanban_config' : 'vtiger_kanban_fields')); }
            if (!$db->pquery($sql, array())) { throw new RuntimeException('Could not install Kanban configuration tables.'); }
        }
        if (is_callable($progress)) { $progress('Reading active CRM modules'); }
        $tabs = $db->pquery('SELECT name FROM vtiger_tab WHERE presence=0', array());
        if (!$tabs) { throw new RuntimeException('Could not read active Kanban modules.'); }
        $modules = array();
        while ($row = $db->fetchByAssoc($tabs, -1, false)) { $modules[] = $row['name']; }
        foreach ($modules as $module) {
            if (!Vtiger_KanbanConfig_Model::supports($module)) { continue; }
            if (is_callable($progress)) { $progress('Checking defaults for '.$module); }
            $db->startTransaction();
            try {
                if (!$db->pquery('SELECT tabid FROM vtiger_tab WHERE name=? FOR UPDATE', array($module))) { throw new RuntimeException('Kanban module lock failed.'); }
                $result = $db->pquery('SELECT module_name FROM vtiger_kanban_config WHERE module_name=?', array($module));
                if (!$result) { throw new RuntimeException('Could not read Kanban defaults.'); }
                $created = !$db->num_rows($result);
                if ($created) {
                    $config = Vtiger_KanbanConfig_Model::factory($module);
                    if (!$db->pquery('INSERT INTO vtiger_kanban_config (module_name,group_by,scope,sort_field,sort_direction) VALUES (?,?,?,?,?)',
                        array($module, $config['group'], $config['scope'], $config['sort_field'], $config['sort_direction']))) { throw new RuntimeException('Could not seed Kanban defaults.'); }
                    // Field names make deployments independent of tenant-specific numeric field IDs.
                    foreach ($config['fields'] as $index => $field) {
                        if (!$db->pquery('INSERT INTO vtiger_kanban_fields (module_name,field_name,sequence) VALUES (?,?,?)', array($module, $field, $index))) { throw new RuntimeException('Could not seed Kanban fields.'); }
                    }
                }
                if ($db->hasFailedTransaction()) { throw new RuntimeException('Kanban installation failed.'); }
                $db->completeTransaction();
                if (is_callable($progress)) { $progress($module.($created ? ': defaults created' : ': existing configuration preserved')); }
            } catch (Throwable $error) { $db->database->FailTrans(); $db->completeTransaction(); throw $error; }
        }
    }
}
