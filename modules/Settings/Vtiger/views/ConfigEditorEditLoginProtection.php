<?php

require_once 'modules/Settings/Vtiger/models/ConfigLoginProtection.php';

class Settings_Vtiger_ConfigEditorEditLoginProtection_View extends Settings_Vtiger_Index_View
{
    public function process(Vtiger_Request $request)
    {
        $qualifiedName = $request->getModule(false);
        $moduleModel = Settings_Vtiger_ConfigModule_Model::getInstance();
        $loginProtectionModel = Settings_Vtiger_ConfigLoginProtection::getInstance();

        $submittedWhitelist = isset($_SESSION['login_protection_submitted_whitelist'])
            ? (string)$_SESSION['login_protection_submitted_whitelist']
            : null;
        $error = isset($_SESSION['login_protection_error'])
            ? (string)$_SESSION['login_protection_error']
            : '';
        unset($_SESSION['login_protection_submitted_whitelist'], $_SESSION['login_protection_error']);

        $viewer = $this->getViewer($request);
        $viewer->assign('MODEL', $moduleModel);
        $viewer->assign('LOGIN_PROTECTION_DATA', array(
            'ip_whitelist' => $submittedWhitelist !== null
                ? $submittedWhitelist
                : (string)$loginProtectionModel->get('ip_whitelist'),
        ));
        $viewer->assign('LOGIN_PROTECTION_ERROR', $error);
        $viewer->assign('QUALIFIED_MODULE', $qualifiedName);
        $viewer->assign('CURRENT_USER_MODEL', Users_Record_Model::getCurrentUserModel());
        $viewer->view('ConfigEditorEditLoginProtection.tpl', $qualifiedName);
    }

    public function getPageTitle(Vtiger_Request $request): string
    {
        return vtranslate('LBL_LOGIN_PROTECTION_CONFIG', $request->getModule(false));
    }

    public function getHeaderScripts(Vtiger_Request $request): array
    {
        $scripts = parent::getHeaderScripts($request);
        return array_merge($scripts, $this->checkAndConvertJsScripts(array(
            'modules.Settings.' . $request->getModule() . '.resources.ConfigEditor',
        )));
    }
}
