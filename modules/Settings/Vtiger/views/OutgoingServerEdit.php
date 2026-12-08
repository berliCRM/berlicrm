<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
 
class Settings_Vtiger_OutgoingServerEdit_View extends Settings_Vtiger_Index_View {
	
    public function process(Vtiger_Request $request) {
        $systemDetailsModel = Settings_Vtiger_Systems_Model::getInstanceFromServerType('email', 'OutgoingServer');
        $viewer = $this->getViewer($request);
        $qualifiedName = $request->getModule(false);
		
        require_once 'modules/Settings/Vtiger/models/OutgoingServerOAuth.php';
        $saved = Settings_Vtiger_oAuth::getInstance()->getData();
        $user = Users_Record_Model::getCurrentUserModel();
        $draft = Settings_Vtiger_OutgoingServerOAuth_Model::draft((int) $user->getId());
        $providers = Settings_Vtiger_OutgoingServerOAuth_Model::providers();
        $requestedProvider = $request->get('oauthProvider');
        $hasRequestedProvider = is_string($requestedProvider) && isset($providers[$requestedProvider]);
        if ($hasRequestedProvider && ($draft['credentials']['provider'] ?? '') !== $requestedProvider) {
            $draft = [];
        }

        $credentials = $draft['credentials'] ?? $saved;
        $switching = $hasRequestedProvider && ($credentials['provider'] ?? '') !== $requestedProvider;
        if ($switching) {
            $credentials = ['provider' => $requestedProvider, 'username' => '', 'tenant_id' => '', 'client_id' => ''];
        }
        $viewer->assign('OAUTH_PROVIDERS', $providers);
        $viewer->assign('OAUTH_DETAILS', array_intersect_key($credentials, array_flip(['provider', 'tenant_id', 'client_id'])));
        $viewer->assign('OAUTH_AUTHORIZED', Settings_Vtiger_OutgoingServerOAuth_Model::hasCredentials($credentials));
        $viewer->assign('OAUTH_DRAFT', isset($draft['credentials']));
        $viewer->assign('OAUTH_ERROR', $draft['error'] ?? '');
        $viewer->assign('OAUTH_USERNAME', $credentials['username'] ?? decode_html((string) $systemDetailsModel->get('server_username')));
        $viewer->assign('OAUTH_FROM', $switching ? '' : ($draft['from_email_field'] ?? decode_html((string) $systemDetailsModel->get('from_email_field'))));
        $viewer->assign('OAUTH_CALLBACK_URL', Settings_Vtiger_OutgoingServerOAuth_Model::callbackUrl());

        $viewer->assign('MODEL',$systemDetailsModel);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedName);
		$viewer->assign('CURRENT_USER_MODEL', Users_Record_Model::getCurrentUserModel());
        $viewer->view('OutgoingServerEdit.tpl',$qualifiedName);
    }
		
	function getPageTitle(Vtiger_Request $request):string {
		$qualifiedModuleName = $request->getModule(false);
		return vtranslate('LBL_OUTGOING_SERVER',$qualifiedModuleName);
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
			"modules.Settings.$moduleName.resources.OutgoingServer"
		);

		$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
		foreach ($jsScriptInstances as $script) {
			$script->set('version', filemtime($script->getSrc()));
		}
		$headerScriptInstances = array_merge($headerScriptInstances, $jsScriptInstances);
		return $headerScriptInstances;
	}
}