<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

class Settings_MailConverter_ScanNow_Action extends Settings_Vtiger_Index_Action {

	public function checkPermission(Vtiger_Request $request) {
		parent::checkPermission($request);
		$recordId = $request->get('record');

		if (!$recordId) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED', $request->getModule(false)));
		}
	}

	public function process(Vtiger_Request $request) {
		$recordId = $request->get('record');
		$qualifiedModuleName = $request->getModule(false);

		$response = new Vtiger_Response();
		ob_start();
		try {
			$recordModel = Settings_MailConverter_Record_Model::getInstanceById($recordId);
			$status = $recordModel ? $recordModel->scanNow() : 'LBL_SCAN_FAILED';
		} catch (Throwable $exception) {
			error_log(sprintf('Mail scanner %d: %s in %s:%d', (int)$recordId, get_class($exception),
				basename($exception->getFile()), $exception->getLine()));
			$status = 'LBL_SCAN_FAILED';
		} finally {
			ob_end_clean();
		}
		if (is_bool($status) && $status) {
			$result = array('message'=> vtranslate('LBL_SCANNED_SUCCESSFULLY', $qualifiedModuleName));
            $result['id'] = $recordModel->getId();
			$response->setResult($result);
		} elseif (is_string($status)) {
			$response->setError(vtranslate($status, $qualifiedModuleName));
		} else {
			$response->setError(vtranslate($request->getModule(), $qualifiedModuleName). ' ' .vtranslate('LBL_IS_IN_RUNNING_STATE', $qualifiedModuleName));
		}
		$response->emit();
	}
}
