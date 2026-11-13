<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
class Settings_Vtiger_Basic_Action extends Settings_Vtiger_IndexAjax_View {
    
    function __construct() {
		parent::__construct();
		$this->exposeMethod('updateFieldPinnedStatus');
	}
    
    function process(Vtiger_Request $request) {
		$mode = $request->getMode();
		if(!empty($mode)) {
			echo $this->invokeExposedMethod($mode, $request);
			return;
		}
	}
    
    /**
     * Persist a settings shortcut after checking the administrator and request values.
     *
     * @param Vtiger_Request $request Request containing fieldid and a boolean pin value.
     * @return void
     * @throws AppException If the request is invalid or the menu item does not exist.
     */
    public function updateFieldPinnedStatus(Vtiger_Request $request) {
        $this->checkPermission($request);
        $fieldId = $request->get('fieldid');
        $pinValue = $request->get('pin');
        if ((!is_string($fieldId) && !is_int($fieldId)) || !ctype_digit((string) $fieldId) || (int) $fieldId < 1
            || !in_array($pinValue, array(true, false, 1, 0, 'true', 'false', '1', '0'), true)) {
            throw new AppException('Invalid shortcut request');
        }
        $menuItemModel = Settings_Vtiger_MenuItem_Model::getInstanceById($fieldId);
        if (!$menuItemModel) {
            throw new AppException(vtranslate('LBL_RECORD_NOT_FOUND', 'Vtiger'));
        }

        $pin = in_array($pinValue, array(true, 1, 'true', '1'), true);
        if ($pin) {
            $menuItemModel->markPinned();
        }else{
            $menuItemModel->unMarkPinned();
        }
        
	$response = new Vtiger_Response();
	$response->setResult(array('SUCCESS'=>'OK'));
	$response->emit();
    }
    
    /**
     * Require the framework's write-access and CSRF validation for shortcut changes.
     *
     * @param Vtiger_Request $request Incoming request.
     * @return bool Whether write access is valid.
     */
    public function validateRequest(Vtiger_Request $request):bool { 
        return $request->validateWriteAccess(); 
    } 
}
