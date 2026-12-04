<?php
/**
 * Handles package upload pages while enforcing the deployment installation policy.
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

/** Provides policy-guarded module upload and verification views. */
class Settings_ModuleManager_ModuleImport_View extends Settings_Vtiger_Index_View {

	/** Register the native import view modes. */
	public function __construct() {
		parent::__construct();
		$this->exposeMethod('importUserModuleStep1');
		$this->exposeMethod('importUserModuleStep2');
		$this->exposeMethod('importUserModuleStep3');
		$this->exposeMethod('updateUserModuleStep3');
	}

	/** @param Vtiger_Request $request Authenticated settings request. @return void */
	public function process(Vtiger_Request $request): void{
		Settings_ModuleManager_PackagePolicy_Model::assertInstallationAllowed();
		$mode = $request->getMode();
		if(!empty($mode)) {
			$this->invokeExposedMethod($mode, $request);
			return;
		}
		
		$EXTENSIONS = Settings_ModuleManager_Extension_Model::getAll();
		$qualifiedModuleName = $request->getModule(false);
		$viewer = $this->getViewer($request);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedModuleName);
		$viewer->assign('EXTENSIONS', $EXTENSIONS);
		$viewer->assign('EXTENSIONS_AVAILABLE', (count($EXTENSIONS) > 0)? true :false);
		$viewer->view('Step1.tpl', $qualifiedModuleName);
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
			"modules.Settings.$moduleName.resources.ModuleImport"
		);

		$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
		$headerScriptInstances = array_merge($headerScriptInstances, $jsScriptInstances);
		return $headerScriptInstances;
	}
	
	/** @param Vtiger_Request $request Import form request. @return void */
	function importUserModuleStep1(Vtiger_Request $request){
		Settings_ModuleManager_PackagePolicy_Model::assertInstallationAllowed();
		$viewer = $this->getViewer($request);
		$qualifiedModuleName = $request->getModule(false);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedModuleName);
		$viewer->view('ImportUserModuleStep1.tpl', $qualifiedModuleName);
	}
	
    /**
     * Verify uploads and describe existing files without leaving an empty import dialog.
     * @param Vtiger_Request $request Uploaded package request.
     * @return void
     */
    public function importUserModuleStep2(Vtiger_Request $request) {
        Settings_ModuleManager_PackagePolicy_Model::assertInstallationAllowed();
        $viewer = $this->getViewer($request);
        $qualifiedModuleName = $request->getModule(false);
        $viewer->assign('QUALIFIED_MODULE', $qualifiedModuleName);
        $viewer->assign('MODULE', $request->getModule());
        $viewer->assign('MODULEIMPORT_FAILED', false);
        $viewer->assign('MODULEIMPORT_ERROR', '');
        $viewer->assign('MODULEIMPORT_EXISTS', 'false');
        $viewer->assign('MODULEIMPORT_DIR_EXISTS', 'false');
        $viewer->assign('MODULEIMPORT_REPAIR_REQUIRED', false);
        $bufferLevel = ob_get_level();
        ob_start();
        try {
            $uploadDir = Settings_ModuleManager_Extension_Model::getUploadDirectory();
            $uploadFile = 'usermodule_' . bin2hex(random_bytes(12)) . '.zip';
            $uploadFileName = $uploadDir . '/' . $uploadFile;
            checkFileAccess($uploadDir);
            if (!isset($_FILES['moduleZip']['tmp_name'])
                || !move_uploaded_file($_FILES['moduleZip']['tmp_name'], $uploadFileName)) {
                throw new RuntimeException(vtranslate('LBL_MODULE_UPLOAD_FAILED', $qualifiedModuleName));
            }
            $package = new Vtiger_Package();
            $importModuleName = $package->getModuleNameFromZip($uploadFileName);
            if (!$importModuleName) {
                throw new RuntimeException(vtranslate('LBL_MODULE_PACKAGE_INVALID', $qualifiedModuleName));
            }
            $viewer->assign('MODULEIMPORT_FILE', $uploadFile);
            $viewer->assign('MODULEIMPORT_TYPE', $package->type());
            $viewer->assign('MODULEIMPORT_NAME', $importModuleName);
            $viewer->assign('MODULEIMPORT_DEP_VTVERSION', $package->getDependentVtigerVersion());
            $viewer->assign('MODULEIMPORT_LICENSE', vtlib_purify($package->getLicense()));
            if (!$package->isLanguageType() && $package->type() !== 'layout' && !$package->isModuleBundle()) {
                if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $importModuleName)) {
                    throw new RuntimeException(vtranslate('LBL_MODULE_PACKAGE_INVALID', $qualifiedModuleName));
                }
                $moduleInstance = Vtiger_Module::getInstance($importModuleName);
                $directory = 'modules/' . $importModuleName;
                $directoryExists = is_dir($directory);
                $viewer->assign('MODULEIMPORT_EXISTS', $moduleInstance ? 'true' : 'false');
                $viewer->assign('MODULEIMPORT_DIR', $directory);
                $viewer->assign('MODULEIMPORT_DIR_EXISTS', $directoryExists ? 'true' : 'false');
                $viewer->assign('MODULEIMPORT_REPAIR_REQUIRED', !$moduleInstance && $directoryExists);
            }
        } catch (Throwable $error) {
            error_log('ModuleManager package verification: ' . $error);
            $viewer->assign('MODULEIMPORT_FAILED', true);
            $viewer->assign('MODULEIMPORT_ERROR', $error->getMessage());
            if (isset($uploadFileName) && is_file($uploadFileName)) {
                try {
                    checkFileAccessForDeletion($uploadFileName);
                    if (!unlink($uploadFileName)) { throw new RuntimeException('Cannot remove rejected package.'); }
                } catch (Throwable $cleanupError) {
                    error_log('ModuleManager rejected package cleanup: ' . $cleanupError);
                }
            }
        } finally {
            while (ob_get_level() > $bufferLevel) { ob_end_clean(); }
        }
        $viewer->view('ImportUserModuleStep2.tpl', $qualifiedModuleName);
    }

	/** @param Vtiger_Request $request Import request. @return bool Native read/POST-CSRF validation result. */
	public function validateRequest(Vtiger_Request $request):bool {
		if ($request->getMode() === 'importUserModuleStep2') { return $request->validateWriteAccess(); }
		return $request->validateReadAccess();
	}
}
