<?php

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

class Settings_Vtiger_OutgoingServerSaveAjax_Action extends Settings_Vtiger_Basic_Action {
    
    public function process(Vtiger_Request $request) {
        require_once 'modules/Settings/Vtiger/models/OutgoingServerOAuth.php';
        $response = new Vtiger_Response();
        try {
            $model = Settings_Vtiger_Systems_Model::getInstanceFromServerType('email', 'OutgoingServer');
            $oldUsername = decode_html((string) $model->get('server_username'));
            $saved = Settings_Vtiger_oAuth::getInstance()->getData();
            $userId = (int) Users_Record_Model::getCurrentUserModel()->getId();
            $fields = Settings_Vtiger_OutgoingServerOAuth_Model::fields($request);

            if ($request->get('default') === 'true') {
                $model->loadDefaultValues();
                $fields['provider'] = '';
            } else {
                $this->applyForm($request, $model, $fields);
            }

            $oauth = Settings_Vtiger_OutgoingServerOAuth_Model::forSave($fields, $saved, $oldUsername, $userId);
            unset($oauth['username']);
            $model->save($oauth);
            Settings_Vtiger_OutgoingServerOAuth_Model::clearDraft();
            $response->setResult(true);
        } catch (DomainException $error) {
            $response->setError(vtranslate($error->getMessage(), 'Settings:Vtiger'));
        } catch (Throwable $error) {
            $response->setError(vtranslate('LBL_SMTP_TEST_FAILED', 'Settings:Vtiger'));
        }
        $response->emit();
    }

    private function applyForm(
        Vtiger_Request $request, Settings_Vtiger_OutgoingServer_Model $model, array $fields
    ): void {
        $username = trim($fields['server_username']);
        $from = trim($fields['from_email_field']);
        $smtpAuth = in_array($request->getRaw('smtp_auth'), ['on', '1', 'true'], true);
        $server = $request->getRaw('server');
        $password = $request->getRaw('server_password');
        if (!is_string($server) || !is_string($password) || ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL))) {
            throw new DomainException('LBL_SMTP_TEST_CONFIGURATION');
        }
        $server = trim($server);

        if ($fields['provider'] === 'GOOGLE') {
            $server = 'tls://smtp.gmail.com:587';
            $from = $from !== '' ? $from : $username;
        }
        if ($fields['provider'] === 'AZURE') {
            $server = 'tls://smtp.office365.com:587';
        }
        if (in_array($fields['provider'], ['AZURE', 'GOOGLE'], true)) {
            $smtpAuth = true;
            $password = '';
        } elseif ($smtpAuth && $password === '' && $server === $model->get('server')
            && $username === decode_html((string) $model->get('server_username'))) {
            $password = decode_html((string) $model->get('server_password'));
        }

        $model->set('server', $server);
        $model->set('server_port', in_array($fields['provider'], ['AZURE', 'GOOGLE'], true) ? 587 : 0);
        $model->set('server_type', 'email');
        $model->set('server_username', to_html($username));
        $model->set('server_password', to_html($password));
        $model->set('smtp_auth', $smtpAuth);
        $model->set('from_email_field', to_html($from));
    }

    public function validateRequest(Vtiger_Request $request):bool { 
        return $request->validateWriteAccess(); 
    }
}
