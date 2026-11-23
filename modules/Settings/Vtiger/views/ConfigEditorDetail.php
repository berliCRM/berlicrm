<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
require_once 'modules/Settings/Vtiger/models/ConfigSignature.php';
require_once 'modules/Settings/Vtiger/models/ConfigTicketEmailAddress.php';
require_once 'modules/Settings/Vtiger/models/ConfigLoginProtection.php';

class Settings_Vtiger_ConfigEditorDetail_View extends Settings_Vtiger_Index_View {

	public function process(Vtiger_Request $request) {
		$qualifiedName = $request->getModule(false);
		$moduleModel = Settings_Vtiger_ConfigModule_Model::getInstance();

		$signatureModel = Settings_Vtiger_ConfigSignature::getInstance();
		$emailForTicketModel = Settings_Vtiger_ConfigTicketEmailAddress::getInstance();
		$loginProtectionModel = Settings_Vtiger_ConfigLoginProtection::getInstance();

		$viewer = $this->getViewer($request);
		$viewer->assign('SIGNATURE_DATA', $signatureModel->getData());
		$viewer->assign('TICKETEMAIL_DATA', $emailForTicketModel->getData());
		$viewer->assign('LOGIN_PROTECTION_DATA', array(
			'ip_whitelist' => (string)$loginProtectionModel->get('ip_whitelist'),
		));
		$viewer->assign('MODEL', $moduleModel);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedName);
		$viewer->assign('CURRENT_USER_MODEL', Users_Record_Model::getCurrentUserModel());
		$viewer->view('ConfigEditorDetail.tpl', $qualifiedName);
	}
	
	function getPageTitle(Vtiger_Request $request):string {
		$qualifiedModuleName = $request->getModule(false);
		return vtranslate('LBL_CONFIG_EDITOR',$qualifiedModuleName);
	}
    
	/**
	 * Function to get the list of Script models to be included
	 * @param Vtiger_Request $request
	 * @return <Array> - List of Vtiger_JsScript_Model instances
	 */
	function getHeaderScripts(Vtiger_Request $request):array {
		$headerScriptInstances = parent::getHeaderScripts($request);
		$moduleName = $request->getModule();

		$jsFileNames = array(
			"modules.Settings.$moduleName.resources.ConfigEditor"
		);

		$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
		$headerScriptInstances = array_merge($headerScriptInstances, $jsScriptInstances);
		return $headerScriptInstances;
	}
}
