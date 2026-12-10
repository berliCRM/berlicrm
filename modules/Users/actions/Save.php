<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Users_Save_Action extends Vtiger_Save_Action {
	
	public function checkPermission(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		$currentUserModel = Users_Record_Model::getCurrentUserModel();

		$recordRaw = $request->get('record');

		// Strictly decide: create vs edit
		$isEdit = (is_string($recordRaw) || is_int($recordRaw))
			&& preg_match('/^\d+$/', (string)$recordRaw)
			&& ((int)$recordRaw > 0);

		if (!$isEdit) {
			// CREATE user
			if (!$currentUserModel->isAdminUser()) {
				throw new AppException('LBL_PERMISSION_DENIED');
			}

			// Optional: also require explicit Create permission if your vtiger uses it
			if (!Users_Privileges_Model::isPermitted($moduleName, 'CreateView')) {
				throw new AppException('LBL_PERMISSION_DENIED');
			}
			return;
		}

		// EDIT user
		$recordId = (int)$recordRaw;

		// Require Save permission on that record
		if (!Users_Privileges_Model::isPermitted($moduleName, 'Save', $recordId)) {
			throw new AppException('LBL_PERMISSION_DENIED');
		}

		// Non-admins may only edit themselves
		if (!$currentUserModel->isAdminUser() && ((int)$currentUserModel->get('id') !== $recordId)) {
			throw new AppException('LBL_PERMISSION_DENIED');
		}

		// Only now load the record to avoid weirdness on invalid ids
		$recordModel = Vtiger_Record_Model::getInstanceById($recordId, $moduleName);
		if (!$recordModel || !$recordModel->getId()) {
			throw new AppException('LBL_PERMISSION_DENIED');
		}
	}

	/**
	 * Function to get the record model based on the request parameters
	 * @param Vtiger_Request $request
	 * @return Vtiger_Record_Model or Module specific Record Model instance
	 */
	protected function getRecordModelFromRequest(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		$recordId = $request->get('record');
        $currentUserModel = Users_Record_Model::getCurrentUserModel();
		
		// none admin users are not allowed to create users for the case checkPermission{} was bypassed
		$isEdit = preg_match('/^\d+$/', (string)$recordId) && (int)$recordId > 0;

		if (!$isEdit && !$currentUserModel->isAdminUser()) {
			throw new AppException('LBL_PERMISSION_DENIED');
		}

		if (preg_match('/^\d+$/', (string)$recordId) && (int)$recordId > 0) {
			$recordId = (int)$recordId;
			$recordModel = Vtiger_Record_Model::getInstanceById($recordId, $moduleName);
			$modelData = $recordModel->getData();
			$recordModel->set('id', $recordId);
			$sharedType = $request->get('sharedtype');
			if(!empty($sharedType))
				$recordModel->set('calendarsharedtype', $request->get('sharedtype'));
			$recordModel->set('mode', 'edit');
		} 
		else {
			$recordId = null;
			$recordModel = Vtiger_Record_Model::getCleanInstance($moduleName);
			$modelData = $recordModel->getData();
			$recordModel->set('mode', '');
		}

		$fieldModelList = $recordModel->getModule()->getFields();
		foreach ($modelData as $fieldName => $value) {
			if (!empty($recordId) && isset($fieldModelList[$fieldName]) && (int)$fieldModelList[$fieldName]->getDisplayType() === 4) {
				continue;
			}
			$requestFieldExists = $request->has($fieldName);
			if(!$requestFieldExists){
				continue;
			}
			$fieldValue = $request->get($fieldName, null);

			if ($fieldName === 'is_admin') {
				if (!$currentUserModel->isAdminUser() && (!$fieldValue)) {
					$fieldValue = 'off';
				} else if ($currentUserModel->isAdminUser() && ($fieldValue || $fieldValue === 'on')) {
					$fieldValue = 'on';
					$recordModel->set('is_owner', 1);
				} else {
					$fieldValue = 'off';
					$recordModel->set('is_owner', 0);
				}
			// prevent non-admin users from changing crucial values by themselves
			} elseif (!$currentUserModel->isAdminUser() && ($fieldName === 'roleid' || $fieldName === 'user_name' || $fieldName === 'status')) {
				$fieldValue = $recordModel->get($fieldName);
			}
			if($fieldValue !== null) {
				if(!is_array($fieldValue)) {
					$fieldValue = trim($fieldValue);
				}
				$recordModel->set($fieldName, $fieldValue);
			}
		}
		$homePageComponents = $recordModel->getHomePageComponents();
		$selectedHomePageComponents = $request->get('homepage_components', array());
		foreach ($homePageComponents as $key => $value) {
			if(in_array($key, $selectedHomePageComponents)) {
				$request->setGlobal($key, $key);
			} else {
				$request->setGlobal($key, '');
			}
		}

		// Tag cloud save
		$tagCloud = $request->get('tagcloudview');
		if($tagCloud == "on") {
			$recordModel->set('tagcloud', 0);
		} else {
			$recordModel->set('tagcloud', 1);
		}
		return $recordModel;
	}

	/**
	 * Processes the save request for a Users record, including secure validation
	 * of an uploaded profile image.
	 *
	 * This method:
	 * - Normalizes the PHP upload structure using Vtiger_Util_Helper::transformUploadedFiles()
	 * - Validates the (optional) uploaded profile image using Vtiger_Functions::validateImage()
	 * - Persists the Users record via saveRecord()
	 * - Redirects to the appropriate view
	 *
	 * SECURITY (Audit Notes):
	 * - transformUploadedFiles() only normalizes the upload array; it does not perform security validation.
	 * - The uploaded image is validated BEFORE saveRecord() to prevent persistence of malicious payloads.
	 * - validateImage() is expected to perform:
	 *   - upload integrity checks (UPLOAD_ERR_OK, is_uploaded_file)
	 *   - allowlist validation (extensions/MIME)
	 *   - image structure validation (getimagesize)
	 *   - in-place re-encoding (GD) to mitigate polyglot/embedded payload tricks
	 *
	 * @param Vtiger_Request $request Incoming request with user fields and optional file upload.
	 * @return void
	 * @throws AppException If the uploaded image is invalid.
	 */
	public function process(Vtiger_Request $request) {
		// Existing vtiger normalization (does NOT validate security)
		$result = Vtiger_Util_Helper::transformUploadedFiles($_FILES, true);

		// Keep original vtiger behavior for downstream save logic
		$_FILES = $result['imagename'];

		/*
		 * SECURITY: Validate uploaded user image explicitly.
		 * We must validate the actual file array, regardless of how vtiger shaped it.
		 */
		$imageFile = null;

		// Common shapes:
		// 1) $_FILES['imagename'] is already the file array
		if (is_array($_FILES) && isset($_FILES['tmp_name']) && isset($_FILES['name'])) {
			$imageFile = $_FILES;
		}
		// 2) $_FILES['imagename'] exists inside the flattened array
		else if (is_array($_FILES) && isset($_FILES['imagename']) && is_array($_FILES['imagename'])) {
			$imageFile = $_FILES['imagename'];
		}
		// 3) Multi-file style: [0 => fileArray]
		else if (is_array($_FILES) && isset($_FILES[0]) && is_array($_FILES[0])) {
			$imageFile = $_FILES[0];
		}

		if (!empty($imageFile) && !empty($imageFile['name']) && !empty($imageFile['tmp_name'])) {
			$isValid = Vtiger_Functions::validateImage($imageFile);
			if (is_string($isValid)) {
				$isValid = ($isValid === 'true');
			}
			if (!$isValid) {
				throw new AppException('LBL_INVALID_IMAGE');
			}
		}

		$recordModel = $this->saveRecord($request);

		if ($request->get('relationOperation')) {
			$parentRecordModel = Vtiger_Record_Model::getInstanceById(
				$request->get('sourceRecord'),
				$request->get('sourceModule')
			);
			$loadUrl = $parentRecordModel->getDetailViewUrl();
		} 
		else if ($request->get('isPreference')) {
			$loadUrl = $recordModel->getPreferenceDetailViewUrl();
		} 
		else {
			$loadUrl = $recordModel->getDetailViewUrl();
		}

		header("Location: $loadUrl");
	}
}
