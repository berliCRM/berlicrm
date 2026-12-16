<?php
chdir(dirname(__DIR__));
ini_set('display_errors', '0');
require_once('includes/main/WebUI.php');
require_once('include/utils/utils.php');

$includePath = 'vendor/autoload.php';
require_once($includePath);

use TheNetworg\OAuth2\Client\Provider\Azure;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$csrfState = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
$code = is_string($_GET['code'] ?? null) && !isset($_GET['error']) ? $_GET['code'] : '';

global $site_URL;

require_once 'modules/Settings/Vtiger/models/OutgoingServerOAuth.php';
if (Settings_Vtiger_OutgoingServerOAuth_Model::isSmtpState($csrfState)) {
    if (Vtiger_Session::init()) {
        $login = (new Vtiger_WebUI())->getLogin();
        if ($login) {
            vglobal('current_user', $login);
            $user = Users_Record_Model::getCurrentUserModel();
            if ($user->isAdminUser()) {
                try {
                    Settings_Vtiger_OutgoingServerOAuth_Model::authorize((int) $user->getId(), $csrfState, $code);
                    $server = Settings_Vtiger_Systems_Model::getInstanceFromServerType('email', 'OutgoingServer');
                    header('Location: ' . rtrim($site_URL, '/') . '/index.php' . $server->getEditViewUrl(), true, 303);
                    exit;
                } catch (DomainException $error) {
                    // Unknown and replayed states must not modify the pending authorization.
                }
            }
        }
    }
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    echo vtranslate('LBL_SMTP_OAUTH_INVALID_STATE', 'Settings:Vtiger');
    exit;
}

// Existing Microsoft callback for MailManager and previously issued states.
if (!empty($csrfState)) {
	if (!empty($code)) {
		try {
			require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';
			
			$settingsoAuth = Settings_Vtiger_oAuth::getInstance('callback', $csrfState);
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
			$token = $provider->getAccessToken('authorization_code', [
				'code' => $code
				]);
			$refreshToken = $token->getRefreshToken();
			$expires = $token->getExpires();
			$accessToken = $token->getToken();
			// save refresh token
			$request = new Vtiger_Request(array('hidden_refresh_token' => $refreshToken, 'hidden_refresh_token_expire' => $expires, 'hidden_access_token' => $accessToken, 'hidden_access_token_expire' => $expires));
			$settingsoAuth->save($request);
		} catch (Exception $e) {
			http_response_code(400);
			echo 'OAuth authorization failed';
			exit;
		}
		echo "Token successfully created";
	} else {
		echo "Expected Code not present";
	}
} else {
	echo "No CSRF State sent";
}