<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Settings_MenuEditor_Save_Action extends Settings_Vtiger_Index_Action {

	/**
	 * Validate and save the submitted module-ID order before redirecting.
	 * @param Vtiger_Request $request Current settings submission.
	 * @return void
	 */
	public function process(Vtiger_Request $request) {
		$moduleName = $request->getModule(false);
		$menuEditorModuleModel = Settings_Vtiger_Module_Model::getInstance($moduleName);
		$selectedModulesList = $request->get('selectedModulesList');

		$menuEditorModuleModel->set('selectedModulesList', $selectedModulesList);
		$menuEditorModuleModel->saveMenuStruncture();
		$loadUrl = $menuEditorModuleModel->getIndexViewUrl();
		header("Location: $loadUrl");
	}

        /**
         * Require write-access validation for menu changes.
         * @param Vtiger_Request $request Current settings submission.
         * @return bool Whether write-access validation succeeds.
         */
        public function validateRequest(Vtiger_Request $request):bool { 
            return $request->validateWriteAccess(); 
        }
}
