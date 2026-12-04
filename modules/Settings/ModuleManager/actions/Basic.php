<?php
/**
 * Reports authenticated Module Manager operations without mixing package output into JSON.
 * @package Settings.ModuleManager
 */
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License.
 * The Original Code is: vtiger CRM Open Source.
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
require_once 'vtlib/Vtiger/Layout.php';
require_once 'modules/Settings/ModuleManager/models/PackagePolicy.php';

/** Provides module status changes and reliable ZIP installation results. */
class Settings_ModuleManager_Basic_Action extends Settings_Vtiger_IndexAjax_View
{
    /** Register the native Module Manager operations. */
    public function __construct()
    {
        parent::__construct();
        $this->exposeMethod('updateModuleStatus');
        $this->exposeMethod('importUserModuleStep3');
        $this->exposeMethod('updateUserModuleStep3');
    }

    /** @param Vtiger_Request $request Authenticated settings request. @return void */
    public function process(Vtiger_Request $request)
    {
        $mode = $request->getMode();
        if (!empty($mode)) { $this->invokeExposedMethod($mode, $request); }
    }

    /** @param Vtiger_Request $request Requested module status. @return void */
    public function updateModuleStatus(Vtiger_Request $request)
    {
        $model = new Settings_ModuleManager_Module_Model();
        $status = $request->get('updateStatus');
        if ($status === true || $status == 'true') { $model->enableModule($request->get('forModule')); }
        else { $model->disableModule($request->get('forModule')); }
        $response = new Vtiger_Response();
        $response->emit();
    }

    /** @param Vtiger_Request $request Uploaded package metadata. @return void */
    public function importUserModuleStep3(Vtiger_Request $request)
    {
        $this->installPackage($request, false);
    }

    /** @param Vtiger_Request $request Uploaded package metadata. @return void */
    public function updateUserModuleStep3(Vtiger_Request $request)
    {
        $this->installPackage($request, true);
    }

    /**
     * Preserve native package APIs while exposing rejected updates and installation exceptions.
     * Package hooks and PHP diagnostics must not corrupt the final JSON response.
     * @param Vtiger_Request $request Uploaded package metadata from the verification step.
     * @param bool $update Whether an existing module is being updated.
     * @return void
     */
    private function installPackage(Vtiger_Request $request, bool $update): void
    {
        $response = new Vtiger_Response();
        $bufferLevel = ob_get_level();
        ob_start();
        try {
            Settings_ModuleManager_PackagePolicy_Model::assertInstallationAllowed();
            $name = $request->get('module_import_name');
            $file = $request->get('module_import_file');
            $type = $request->get('module_import_type');
            if (!is_string($name) || trim($name) === '' || !is_string($file) || $file === ''
                || basename($file) !== $file || strpos($file, '\\') !== false || strpos($file, "\0") !== false
                || !is_string($type)) {
                throw new RuntimeException(vtranslate('LBL_MODULE_PACKAGE_INVALID', 'Settings:ModuleManager'));
            }
            $path = Settings_ModuleManager_Extension_Model::getUploadDirectory() . '/' . $file;
            if (!is_file($path) || !is_readable($path)) {
                throw new RuntimeException(vtranslate('LBL_MODULE_PACKAGE_INVALID', 'Settings:ModuleManager'));
            }
            checkFileAccess($path);
            $type = strtolower($type);
            $package = $type === 'language' ? new Vtiger_Language() : ($type === 'layout' ? new Vtiger_Layout() : new Vtiger_Package());
            if ($package->getModuleNameFromZip($path) !== $name || strtolower((string)$package->type()) !== $type) {
                throw new RuntimeException(vtranslate('LBL_MODULE_PACKAGE_INVALID', 'Settings:ModuleManager'));
            }
            // Legacy vtlib callers keep their existing exception handling by default.
            $package->setImportExceptionPropagation(true);
            $module = false;
            $repair = false;
            if (!in_array($type, ['language', 'layout'], true) && !$package->isModuleBundle()) {
                if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $name)) {
                    throw new RuntimeException(vtranslate('LBL_MODULE_PACKAGE_INVALID', 'Settings:ModuleManager'));
                }
                $module = Vtiger_Module::getInstance($name);
                if (!$update && $module) {
                    throw new RuntimeException(vtranslate('LBL_MODULE_ALREADY_REGISTERED', 'Settings:ModuleManager'));
                }
                if ($update && !$module) {
                    throw new RuntimeException(vtranslate('LBL_MODULE_NOT_REGISTERED', 'Settings:ModuleManager'));
                }
                if (!$update && is_dir('modules/' . $name)) {
                    if ($request->get('module_import_repair') !== 'true') {
                        throw new RuntimeException(vtranslate('LBL_MODULE_REPAIR_CONFIRM_REQUIRED', 'Settings:ModuleManager'));
                    }
                    $repair = true;
                }
            }
            $result = $update && !in_array($type, ['language', 'layout'], true)
                ? $package->update($module ?: Vtiger_Module::getInstance($name), $path)
                : ($repair ? $package->import($path, true) : $package->import($path));
            // Native importers also return null on success; false explicitly rejects an operation.
            if ($result === false) {
                throw new RuntimeException(vtranslate('LBL_MODULE_PACKAGE_OPERATION_FAILED', 'Settings:ModuleManager'));
            }
            $result = ['success' => true, 'importModuleName' => $name];
            try {
                checkFileAccessForDeletion($path);
                if (!unlink($path)) { throw new RuntimeException('Cannot remove uploaded package.'); }
            } catch (Throwable $cleanupError) {
                error_log('ModuleManager package cleanup: ' . $cleanupError);
                $result['warning'] = vtranslate('LBL_MODULE_PACKAGE_CLEANUP_FAILED', 'Settings:ModuleManager');
            }
            $response->setResult($result);
        } catch (Throwable $error) {
            error_log('ModuleManager package operation: ' . $error);
            $response->setError($update ? 'MODULE_UPDATE_FAILED' : 'MODULE_IMPORT_FAILED', $error->getMessage());
        } finally {
            while (ob_get_level() > $bufferLevel) { ob_end_clean(); }
        }
        $response->emit();
    }

    /** @param Vtiger_Request $request Authenticated POST request. @return bool Native CSRF validation result. */
    public function validateRequest(Vtiger_Request $request): bool
    {
        return $request->validateWriteAccess();
    }
}
