<?php

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
 
class Settings_Vtiger_RefreshoAuthToken_Action extends Settings_Vtiger_Basic_Action {
    
    public function process(Vtiger_Request $request) {
		global $site_URL;
		$response = new Vtiger_Response();
		
		$includePath = 'vendor/autoload.php';
		if (file_exists($includePath)) {
			require_once($includePath);
			$provider = $request->get('provider');
			$type = $request->get('type');
			if ($provider == 'AZURE') {
				if (class_exists('TheNetworg\OAuth2\Client\Provider\Azure')) {
					require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';
					$settingsoAuth = Settings_Vtiger_oAuth::getInstance($type);
					$response->setResult($settingsoAuth->refreshMicrosoftImapToken());
				}
			} else {
				$response->setError("Unknown provider '$provider'");
			}
		} else {
			$response->setError("Missing Composer");
		}
		
		$response->emit();
	}
}
