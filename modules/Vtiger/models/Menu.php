<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

/**
 * Vtiger Menu Model Class
 */
class Vtiger_Menu_Model extends Vtiger_Module_Model {

    /**
     * Return accessible menu modules without losing equal sequence positions.
     *
     * @param bool $sequenced Retained for existing menu callers.
     * @param array $restrictedModulesList Additional internal module names to exclude.
     * @return array Menu models keyed by module name, configured items first.
     */
    public static function getAll($sequenced = false, $restrictedModulesList = array()) {
        $userPrivModel = Users_Privileges_Model::getCurrentUserPrivilegesModel();
        $restrictedModulesList = array_merge($restrictedModulesList,
            array('Emails', 'ProjectMilestone', 'ProjectTask', 'ModComments', 'ExtensionStore', 'ExtensionStorePro',
                'Integration', 'Dashboard', 'Home', 'vtmessages', 'vttwitter'));

		
        $allModules = parent::getAll(array('0','2'));
		$menuModels = array();
        $moduleSeqs = Array();
        $moduleNonSeqs = Array();
        foreach($allModules as $module){
            if($module->get('tabsequence') != -1){
                $moduleSeqs[] = $module;
            }else {
                $moduleNonSeqs[] = $module;
            }
        }
        usort($moduleSeqs, static function ($left, $right) {
            $sequence = (int)$left->get('tabsequence') <=> (int)$right->get('tabsequence');
            return $sequence !== 0 ? $sequence : ((int)$left->getId() <=> (int)$right->getId());
        });
        $modules = array_merge($moduleSeqs, $moduleNonSeqs);

		foreach($modules as $module) {
            if (($userPrivModel->isAdminUser() ||
                    $userPrivModel->hasGlobalReadPermission() ||
                    $userPrivModel->hasModulePermission($module->getId())) && !in_array($module->getName(), $restrictedModulesList, true) && $module->get('parent') != '') {
                    $menuModels[$module->getName()] = $module;

            }
        }

        return $menuModels;
    }

}
