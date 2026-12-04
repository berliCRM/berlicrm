<?php
/**
 * Displays installed modules and the deployment-owned package installation status.
 * @package Settings.ModuleManager
 */
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

require_once 'modules/Settings/ModuleManager/models/PackagePolicy.php';

/** Displays native module settings and package installation availability. */
Class Settings_ModuleManager_List_View extends Settings_Vtiger_Index_View {

	/** @param Vtiger_Request $request Authenticated settings request. @return void */
	public function process(Vtiger_Request $request): void{
		$viewer = $this->getViewer($request);
		$moduleName = $request->getModule();
		$qualifiedModuleName = $request->getModule(false);

		$viewer->assign('ALL_MODULES', Settings_ModuleManager_Module_Model::getAll());
		$viewer->assign('RESTRICTED_MODULES_LIST', Settings_ModuleManager_Module_Model::getActionsRestrictedModulesList());
		$viewer->assign('MODULE_PACKAGE_INSTALLATION_ALLOWED', Settings_ModuleManager_PackagePolicy_Model::isInstallationAllowed());
		$viewer->assign('MODULE', $moduleName);
		$viewer->assign('USER_MODEL', Users_Record_Model::getCurrentUserModel());

		echo $viewer->view('ListContents.tpl', $qualifiedModuleName,true);
	}
}