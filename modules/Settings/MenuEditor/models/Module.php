<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Settings_MenuEditor_Module_Model extends Settings_Vtiger_Module_Model {
	
	var $name = 'MenuEditor';

	/**
	 * Save a complete, validated menu selection using bound module IDs.
	 *
	 * Only modules available in this editor are updated. Hidden, disabled and
	 * otherwise excluded modules retain their existing configuration.
	 *
	 * @return void
	 * @throws AppException If the selection is empty/invalid or the update fails.
	 */
	public function saveMenuStruncture() {
		$db = PearDatabase::getInstance();
		$selectedModulesList = $this->get('selectedModulesList');
		if (!is_array($selectedModulesList) || !$selectedModulesList) {
			throw new AppException(vtranslate('LBL_INVALID_MENU_SELECTION', 'Settings:Vtiger'));
		}
		$eligibleIds = array();
		foreach (Vtiger_Menu_Model::getAll(true) as $module) {
			$eligibleIds[(int)$module->getId()] = true;
		}
		$selectedIds = array();
		foreach ($selectedModulesList as $tabId) {
			if ((!is_int($tabId) && !(is_string($tabId) && ctype_digit($tabId)))
				|| (int)$tabId <= 0 || !isset($eligibleIds[(int)$tabId]) || isset($selectedIds[(int)$tabId])) {
				throw new AppException(vtranslate('LBL_INVALID_MENU_SELECTION', 'Settings:Vtiger'));
			}
			$selectedIds[(int)$tabId] = true;
		}
		$conditions = array();
		$params = array();
		foreach (array_keys($selectedIds) as $position => $tabId) {
			$conditions[] = 'WHEN ? THEN ?';
			$params[] = $tabId;
			$params[] = $position + 1;
		}
		$editableIds = array_keys($eligibleIds);
		$updateQuery = 'UPDATE vtiger_tab SET tabsequence = CASE tabid '.implode(' ', $conditions)
			.' ELSE -1 END WHERE tabid IN ('.implode(',', array_fill(0, count($editableIds), '?')).')';
		if (!$db->pquery($updateQuery, array_merge($params, $editableIds))) {
			throw new AppException(vtranslate('LBL_MENU_SAVE_FAILED', 'Settings:Vtiger'));
		}
	}
}
