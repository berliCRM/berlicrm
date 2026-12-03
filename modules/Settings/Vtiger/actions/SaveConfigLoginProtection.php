<?php

require_once 'modules/Settings/Vtiger/models/ConfigLoginProtection.php';
require_once 'modules/Settings/Vtiger/models/ConfigModule.php';

class Settings_Vtiger_SaveConfigLoginProtection_Action extends Settings_Vtiger_Index_Action
{
    public function process(Vtiger_Request $request)
    {
        $whitelist = (string)$request->getRaw('ip_whitelist');
        $model = Settings_Vtiger_ConfigLoginProtection::getInstance();

        try {
            $model->saveWhitelist($whitelist);
            $redirectUrl = $this->getConfigModule()->getDetailViewUrl();
        } catch (Vtiger_LoginProtection_InvalidEntryException $exception) {
            $_SESSION['login_protection_submitted_whitelist'] = $whitelist;
            $_SESSION['login_protection_error'] = sprintf(
                vtranslate('LBL_LOGIN_PROTECTION_INVALID_ENTRY', $request->getModule(false)),
                $exception->getEntryLine(),
                $exception->getEntryValue()
            );
            $redirectUrl = $this->getConfigModule()->getEditViewUrlLoginProtection();
        }

        header('Location: ' . $redirectUrl);
        exit;
    }

    private function getConfigModule()
    {
        return Settings_Vtiger_ConfigModule_Model::getInstance();
    }

    public function validateRequest(Vtiger_Request $request): bool
    {
        return $request->validateWriteAccess();
    }
}
