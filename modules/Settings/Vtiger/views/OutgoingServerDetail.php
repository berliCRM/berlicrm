<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
 
class Settings_Vtiger_OutgoingServerDetail_View extends Settings_Vtiger_Index_View {
    
    public function process(Vtiger_Request $request) {
        $systemDetailsModel = Settings_Vtiger_Systems_Model::getInstanceFromServerType('email', 'OutgoingServer');
        $viewer = $this->getViewer($request);
        $qualifiedName = $request->getModule(false);
		
        require_once 'modules/Settings/Vtiger/models/OutgoingServerOAuth.php';
        $saved = Settings_Vtiger_oAuth::getInstance()->getData();
        $providers = Settings_Vtiger_OutgoingServerOAuth_Model::providers();
        $provider = (string) ($saved['provider'] ?? '');
        $oauthActive = in_array($provider, ['AZURE', 'GOOGLE'], true);
        $viewer->assign('OAUTH_PROVIDER_LABEL', $providers[$provider]
            ?? ($oauthActive ? 'LBL_SMTP_OAUTH_PROVIDER_UNAVAILABLE' : 'LBL_SMTP_STANDARD'));
        $viewer->assign('OAUTH_ACTIVE', $oauthActive);
        $viewer->assign('OAUTH_GOOGLE_AVAILABLE', isset($providers['GOOGLE']));
        $viewer->assign('OAUTH_AUTHORIZED', Settings_Vtiger_OutgoingServerOAuth_Model::hasCredentials($saved));

        $viewer->assign('MODEL',$systemDetailsModel);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedName);
		$viewer->assign('CURRENT_USER_MODEL', Users_Record_Model::getCurrentUserModel());
        $viewer->view('OutgoingServerDetail.tpl',$qualifiedName);
    }
	
	function getPageTitle(Vtiger_Request $request):string {
		$qualifiedModuleName = $request->getModule(false);
		return vtranslate('LBL_OUTGOING_SERVER',$qualifiedModuleName);
	}
	
}
