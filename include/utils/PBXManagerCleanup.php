<?php

/**
 * Removes the retired PBXManager without executing its legacy uninstall code.
 */
class BerliCRM_PBXManager_Cleanup
{
    private $adb;
    private $projectRoot;

    public function __construct($adb, $projectRoot)
    {
        $this->adb = $adb;
        $this->projectRoot = rtrim($projectRoot, DIRECTORY_SEPARATOR);
    }

    /**
     * Performs a complete idempotent cleanup and returns human-readable steps.
     */
    public function run()
    {
        $messages = array();
        $this->removePackage($messages);
        $this->removePBXRecords();

        $module = Vtiger_Module::getInstance('PBXManager');
        if ($module) {
            // Do not execute module.preuninstall: old PBXManager releases call
            // methods on the removed global logger and abort the entire update.
            $module->delete(false);
            $messages[] = 'Removed the registered PBXManager module without running its legacy uninstall handler.';
        } else {
            $messages[] = 'PBXManager was not registered; orphan cleanup was still applied.';
        }

        $this->removeEventHandlers();
        $this->removeSettingsAndLinks();
        $this->removeActions();
        $this->removeUserExtensionField();
        $this->dropPBXTables();
        $this->removeDirectory($this->projectRoot . '/modules/PBXManager');
        $this->removeDirectory($this->projectRoot . '/layouts/vlayout/modules/PBXManager');
        $messages[] = 'Removed PBXManager data tables, handlers, actions, settings, files, and the legacy user extension field.';

        return $messages;
    }

    private function removePackage(&$messages)
    {
        $package = $this->projectRoot . '/packages/vtiger/mandatory/PBXManager.zip';
        if (is_file($package)) {
            if (!unlink($package)) {
                throw new RuntimeException('Unable to remove the obsolete PBXManager package.');
            }
            $messages[] = 'Removed the obsolete PBXManager package.';
        }
    }

    private function removePBXRecords()
    {
        if ($this->tableExists('vtiger_crmentity')) {
            $this->query('DELETE FROM vtiger_crmentity WHERE setype=?', array('PBXManager'));
        }
    }

    private function removeEventHandlers()
    {
        $classes = array('PBXManagerHandler', 'PBXManagerBatchHandler');
        if ($this->tableExists('vtiger_eventhandler_module')) {
            foreach ($classes as $className) {
                $this->query('DELETE FROM vtiger_eventhandler_module WHERE handler_class=?', array($className));
            }
        }
        if ($this->tableExists('vtiger_eventhandlers')) {
            foreach ($classes as $className) {
                $this->query('DELETE FROM vtiger_eventhandlers WHERE handler_class=?', array($className));
            }
            $this->query('DELETE FROM vtiger_eventhandlers WHERE handler_path LIKE ?', array('%/PBXManager/%'));
        }
    }

    private function removeSettingsAndLinks()
    {
        if ($this->tableExists('vtiger_settings_field')) {
            $this->query(
                'DELETE FROM vtiger_settings_field WHERE name=? OR linkto LIKE ?',
                array('LBL_PBXMANAGER', '%module=PBXManager%')
            );
        }
        if ($this->tableExists('vtiger_links')) {
            $this->query(
                'DELETE FROM vtiger_links WHERE linkurl LIKE ? OR handler_path LIKE ? OR handler_class=?',
                array('%PBXManager%', '%PBXManager%', 'PBXManager')
            );
        }
    }

    private function removeActions()
    {
        if (!$this->tableExists('vtiger_actionmapping')) {
            return;
        }
        $result = $this->query(
            'SELECT actionid FROM vtiger_actionmapping WHERE actionname IN (?,?)',
            array('ReceiveIncomingCalls', 'MakeOutgoingCalls')
        );
        if ($this->tableExists('vtiger_profile2utility')) {
            for ($index = 0; $index < $this->adb->num_rows($result); ++$index) {
                $actionId = $this->adb->query_result($result, $index, 'actionid');
                $this->query('DELETE FROM vtiger_profile2utility WHERE activityid=?', array($actionId));
            }
        }
        $this->query(
            'DELETE FROM vtiger_actionmapping WHERE actionname IN (?,?)',
            array('ReceiveIncomingCalls', 'MakeOutgoingCalls')
        );
    }

    private function removeUserExtensionField()
    {
        if ($this->tableExists('vtiger_field')) {
            $result = $this->query(
                'SELECT fieldid FROM vtiger_field WHERE fieldname=? OR columnname=?',
                array('phone_crm_extension', 'phone_crm_extension')
            );
            for ($index = 0; $index < $this->adb->num_rows($result); ++$index) {
                $fieldId = $this->adb->query_result($result, $index, 'fieldid');
                foreach (array('vtiger_profile2field', 'vtiger_def_org_field', 'vtiger_fieldmodulerel') as $table) {
                    if ($this->tableExists($table)) {
                        $this->query("DELETE FROM `$table` WHERE fieldid=?", array($fieldId));
                    }
                }
            }
            $this->query(
                'DELETE FROM vtiger_field WHERE fieldname=? OR columnname=?',
                array('phone_crm_extension', 'phone_crm_extension')
            );
        }

        if ($this->tableExists('vtiger_users')
                && in_array('phone_crm_extension', $this->adb->getColumnNames('vtiger_users'), true)) {
            $this->query('ALTER TABLE vtiger_users DROP COLUMN phone_crm_extension', array());
        }
    }

    private function dropPBXTables()
    {
        $tables = array(
            'vtiger_pbxmanagercf',
            'vtiger_pbxmanager_gateway',
            'vtiger_pbxmanager_phonelookup',
            'vtiger_pbxmanager',
        );
        foreach ($tables as $table) {
            if ($this->tableExists($table)) {
                $this->query("DROP TABLE `$table`", array());
            }
        }
    }

    private function tableExists($table)
    {
        return Vtiger_Utils::CheckTable($table);
    }

    private function query($sql, $parameters)
    {
        $result = $this->adb->pquery($sql, $parameters);
        if ($result === false) {
            throw new RuntimeException('PBXManager cleanup query failed.');
        }
        return $result;
    }

    private function removeDirectory($directory)
    {
        if (!is_dir($directory)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $removed = $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            if (!$removed) {
                throw new RuntimeException('Unable to remove a retired PBXManager file.');
            }
        }
        if (!rmdir($directory)) {
            throw new RuntimeException('Unable to remove a retired PBXManager directory.');
        }
    }
}
