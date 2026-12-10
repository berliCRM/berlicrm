<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class CustomView_DeleteAjax_Action extends Vtiger_Action_Controller {

    /**
     * @param Vtiger_Request $request Delete request.
     * @return void
     * @throws AppException On denied ownership.
     */
    public function checkPermission(Vtiger_Request $request) {
        CustomView_Permission_Model::getWritableView($request);
    }

	function preProcess(Vtiger_Request $request): void {
		return;
	}

	function postProcess(Vtiger_Request $request): void {
		return;
	}

    /**
     * @param Vtiger_Request $request Filter mutation request, reauthorized before writes.
     * @return void
     */
	public function process(Vtiger_Request $request) {
		$customViewModel = CustomView_Permission_Model::getWritableView($request);

		$customViewModel->delete();
	}

    public function validateRequest(Vtiger_Request $request):bool {
        return $request->validateWriteAccess();
    }
}
?>
