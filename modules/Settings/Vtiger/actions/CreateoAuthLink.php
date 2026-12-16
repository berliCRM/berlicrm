<?php

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
 
use TheNetworg\OAuth2\Client\Provider\Azure;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;

class Settings_Vtiger_CreateoAuthLink_Action extends Settings_Vtiger_Basic_Action {
    
    public function validateRequest(Vtiger_Request $request): bool {
        return $request->get('type') === 'mailmanager'
            ? parent::validateRequest($request) : $request->validateWriteAccess();
    }

    private function createSmtpLink(Vtiger_Request $request): void {
        require_once 'modules/Settings/Vtiger/models/OutgoingServerOAuth.php';
        $response = new Vtiger_Response();
        if ($request->getMode() === 'cancel') {
            Settings_Vtiger_OutgoingServerOAuth_Model::clearDraft();
            $response->setResult(true);
            $response->emit();
            return;
        }
        try {
            $fields = Settings_Vtiger_OutgoingServerOAuth_Model::fields($request);
            $userId = (int) Users_Record_Model::getCurrentUserModel()->getId();
            $server = Settings_Vtiger_Systems_Model::getInstanceFromServerType('email', 'OutgoingServer');
            $saved = Settings_Vtiger_oAuth::getInstance()->getData();
            $response->setResult(Settings_Vtiger_OutgoingServerOAuth_Model::begin(
                $fields, $saved, decode_html((string) $server->get('server_username')), $userId
            ));
        } catch (DomainException $error) {
            $response->setError(vtranslate($error->getMessage(), 'Settings:Vtiger'));
        } catch (Throwable $error) {
            $response->setError(vtranslate('LBL_SMTP_OAUTH_FAILED', 'Settings:Vtiger'));
        }
        $response->emit();
    }

    public function process(Vtiger_Request $request) {
        $type = $request->get('type');
        if ($type === '' || $type === 'smtp') {
            $this->createSmtpLink($request);
            return;
        }

		global $site_URL;
		$response = new Vtiger_Response();
		
		$includePath = 'vendor/autoload.php';
		if (file_exists($includePath)) {
			require_once($includePath);
			$provider = $request->get('provider');
			if (($type === 'mailmanager' && $provider === 'AZURE') || (strtolower($provider) === 'office 365')) {
				if (class_exists('TheNetworg\OAuth2\Client\Provider\Azure')) {
					try {
						require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';
						$settingsoAuth = Settings_Vtiger_oAuth::getInstance($type);
						$settingsoAuth->save($request);
						$oAuthDetails = $settingsoAuth->getData();
						$scopes = ['offline_access',
						   'https://outlook.office.com/SMTP.Send'
						];
						$provider = new Azure([
						'clientId'               => $oAuthDetails['client_id'],
						'clientSecret'           => $oAuthDetails['client_secret'],
						'tenant'                 => $oAuthDetails['tenant_id'],
						'redirectUri'            => $site_URL.'OAuth2-Mail/callback.php',
						'defaultEndPointVersion' => Azure::ENDPOINT_VERSION_2_0,
						'scopes'                 => $scopes
						]);
						$authUrl = $provider->getAuthorizationUrl([
							'scope' => $scopes
						]);
						$request->set('hidden_csrf_state', $provider->getState());
						$settingsoAuth->save($request);
						$response->setResult($authUrl);
					} catch (Exception $e) {
						$response->setError($e->getMessage());
					}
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