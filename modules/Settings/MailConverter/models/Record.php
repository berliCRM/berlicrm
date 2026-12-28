<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Settings_MailConverter_Record_Model extends Settings_Vtiger_Record_Model {

	/**
	 * Function to get Id of this record instance
	 * @return <Integer> Id
	 */
	public function getId() {
		return $this->get('scannerid');
	}

	/**
	 * Function to get Name of this record instance
	 * @return <String> Name
	 */
	public function getName() {
		return $this->get('scannername');
	}

	/**
	 * Function to set module
	 * @param <Settings_MailConverter_Model> $moduleModel
	 * @return <Settings_MailConverter_Record_Model>
	 */
	public function setModule($moduleModel) {
		$this->module = $moduleModel;
		return $this;
	}

	/**
	 * Function to get module of this record
	 * @return <Settings_MailConverter_Model>
	 */
	public function getModule() {
		return $this->module;
	}

	/**
	 * Function to check whether rules exist or not for this record
	 * @return <Boolean> true/false
	 */
	public function hasRules() {
		$db = PearDatabase::getInstance();
		$result = $db->pquery('SELECT 1 FROM vtiger_mailscanner_rules WHERE scannerid = ?', array($this->getId()));
		if ($db->num_rows($result)) {
			return true;
		}
		return false;
	}

	/**
	 * Function to get Default url
	 * @return <String> Url
	 */
	public function getDefaultUrl() {
		$moduleModel = $this->getModule();
		return 'index.php?module=' . $moduleModel->getName() . '&parent=' . $moduleModel->getParentName() . '&record=' . $this->getId();
	}

	public function getListUrl() {
		$moduleModel = $this->getModule();
		return 'index.php?module=' . $moduleModel->getName() . '&parent=' . $moduleModel->getParentName() . '&view=List';
	}

	/**
	 * Function to get Scan url
	 * @return <String> Url
	 */
	public function getScanUrl() {
		$url = $this->getDefaultUrl(). '&action=ScanNow';
		return 'javascript:Settings_MailConverter_List_Js.triggerScan("'.$url.'")';
	}

	/**
	 * Function to get Rules list url
	 * @return <String> Url
	 */
	public function getRulesListUrl() {
		$url = $this->getDefaultUrl(). '&view=RulesList';
		return $url;
	}

	/**
	 * Function to get Editview url
	 * @return <String> Url
	 */
	public function getEditViewUrl() {
		return $this->getDefaultUrl() . '&create=existing&view=Edit';
	}

	public function  getCreateRuleRecordUrl() {
		$moduleModel = $this->getModule();
		$url = 'index.php?module='. $moduleModel->getName() .'&parent=Settings&scannerId='.$this->getId().'&view=EditRule';
		return 'javascript:Settings_MailConverter_Index_Js.triggerRuleEdit("'.$url.'")';
	}

	/**
	 * Function to get Delete url
	 * @return <String> Url
	 *
	 */
	public function getDeleteUrl() {
		return $this->getDefaultUrl(). '&action=DeleteMailBox';
	}

	/**
	 * Function to get record links
	 * @return <Array> List of link models <Vtiger_Link_Model>
	 */
	public function getRecordLinks() {
		$qualifiedModuleName = $this->getModule()->getName(true);
		$recordLinks = array(
			array(
				'linktype' => 'LISTVIEW',
				'linklabel' => vtranslate('LBL_EDIT', $qualifiedModuleName) . ' ' . vtranslate('MAILBOX', $qualifiedModuleName),
				'linkurl' => "javascript:window.location.href = '" . $this->getEditViewUrl() . "&mode=step1'",
				'linkicon' => 'icon-pencil'
			),
			array(
				'linktype' => 'LISTVIEW',
				'linklabel' => vtranslate('LBL_SELECT_FOLDERS', $qualifiedModuleName),
				'linkurl' => "javascript:window.location.href = '" . $this->getEditViewUrl() . "&mode=step2'",
				'linkicon' => 'icon-pencil'
			),
			array(
				'linktype' => 'LISTVIEW',
				'linklabel' => vtranslate('LBL_DELETE', $qualifiedModuleName) . ' ' . vtranslate('MAILBOX', $qualifiedModuleName),
				'linkurl' => 'javascript:Settings_MailConverter_List_Js.triggerDelete("' . $this->getDeleteUrl() . '")',
				'linkicon' => 'icon-trash'
			)
		);

		$links = array();
		if ($this->hasRules()) {
			$links[] = Vtiger_Link_Model::getInstanceFromValues(array(
					'linktype' => 'LISTVIEW',
					'linklabel' => vtranslate('LBL_SCAN_NOW', $qualifiedModuleName),
					'linkurl' => $this->getScanUrl(),
					'linkicon' => ''
			));
		}

		foreach($recordLinks as $recordLink) {
			$links[] = Vtiger_Link_Model::getInstanceFromValues($recordLink);
		}

		return $links;
	}

    /**
	 * Encrypt/Decrypt input.
	 * @access private
	 */
	function __crypt($password, $encrypt=true) {
		vimport('~~include/utils/encryption.php');
		$cryptobj = new Encryption();
		if($encrypt) return $cryptobj->encrypt(trim($password));
		else return $cryptobj->decrypt(trim($password));
	}

	/**
	 * Functon to delete this record
	 */
	public function delete() {
        vimport('~~modules/Settings/MailConverter/handlers/MailScannerInfo.php');
        $scanner = Vtiger_MailScannerInfo::getInstanceById($this->getId());
		$scanner->delete();
	}

	/**
	 * Function to save this record
	 * @return <Boolean> true/false (Saved/Not Saved)
	 */
	public function save() {
        vimport('~~modules/Settings/MailConverter/handlers/MailScannerInfo.php');
		$scannerLatestInfo = new Vtiger_MailScannerInfo(false, false);
		$fieldsList = $this->getModule()->getFields();
		foreach ($fieldsList as $fieldName => $fieldModel) {
			if (property_exists($scannerLatestInfo, $fieldName)) {
				$scannerLatestInfo->$fieldName = html_entity_decode($this->get($fieldName));
			}
		}
		$scannerId = $this->getId();
		if (!empty($scannerId)) {
			$scannerLatestInfo->scannerid = $this->getId();
		} else {
			$scannerLatestInfo->oauthDraft = (string)$this->get('oauthDraft');
		}
		//Checking Scanner Name
		$scannerName = $this->getName();
		if($scannerName && !validateAlphanumericInput($scannerName)) {
			return "scannerNameNotValide";
		}

		//Checking Server
		$server = $this->get('server');
		if($server && !validateServerName($server)) {
			return "serverNameNotValide";
		}

		
		$isConnected = true;
		$scannerOldInfo = $scannerId
			? Vtiger_MailScannerInfo::getInstanceById($scannerId)
			: new Vtiger_MailScannerInfo(false, false);

		if(!$scannerOldInfo->compare($scannerLatestInfo)) {
            vimport('~~modules/Settings/MailConverter/handlers/MailBox.php');
			$mailBox = new Vtiger_MailBox($scannerLatestInfo);
			try {
				$isConnected = $mailBox->connect();
			} catch (Exception $exception) {
				return "notMailBoxConnect";
			}

			if(!$isConnected){
				return "notMailBoxConnect";
			}

			$scannerLatestInfo->connecturl = $mailBox->_imapurl;
		} else {
			$scannerLatestInfo->connecturl = $scannerOldInfo->connecturl;
		}
		if($isConnected) {
			//$scannerLatestInfo->isvalid = $scannerOldInfo->isvalid = $isConnected;
            if(!empty($scannerId)){
                $scannerOldInfo->scannerid = $scannerId;
            }
			require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';
			$enabled = strcasecmp($scannerLatestInfo->oauth_type, 'Office 365') === 0;
			$oauth = $scannerId ? Settings_Vtiger_oAuth::findMailScanner($scannerId)
				: ($enabled ? Settings_Vtiger_oAuth::findMailScannerDraft($scannerLatestInfo->oauthDraft) : null);
			if ($enabled && !$oauth) {
				return "notMailBoxConnect";
			}
			$db = PearDatabase::getInstance();
			$db->startTransaction();
			try {
				$scannerOldInfo->update($scannerLatestInfo);
				if ($oauth) {
					if (!$scannerId) {
						$oauth->attachMailScannerDraft((int)$scannerOldInfo->scannerid);
					}
					$oauth->saveValues([Settings_Vtiger_oAuth::PARAM_ENABLED => $enabled ? '1' : '0']);
				}
				if ($db->hasFailedTransaction()) {
					throw new RuntimeException('Unable to save the mail scanner settings');
				}
			} catch (Throwable $exception) {
				$db->database->FailTrans();
				throw $exception;
			} finally {
				$db->completeTransaction();
			}
            if(empty($scannerId)) {
                $this->set('scannerid', $scannerOldInfo->scannerid);
            }

			$rescanFolder = false;
			if (strtoupper((string) $this->get('searchfor')) === 'ALL') {
				$rescanFolder = true;
			}
			$scannerOldInfo->updateAllFolderRescan($rescanFolder);
			return "connectedToMailBoxOK";
		}

		return "thisReturnValueShouldNotAppearHere";
	}

	/**
	 * Function to scan this record
	 * @return bool|string Scan result or a translated error key
	 */
	public function scanNow() {
		$isValid = $this->get('isvalid');
		if ($isValid) {
			vimport('~~modules/Settings/MailConverter/handlers/MailScannerInfo.php');
			vimport('~~modules/Settings/MailConverter/handlers/MailScanner.php');
			$scannerInfo = Vtiger_MailScannerInfo::getInstanceById($this->getId());
			/** Start the scanning. */
			$scanner = new Vtiger_MailScanner($scannerInfo);
			$status = $scanner->performScanNow();
			return $status;
		}
		return 'LBL_SCAN_DISABLED';
	}

	/**
	 * Function to get Folders list of this record
	 * @return <Array> Folders list
	 */
	public function getFoldersList() {
        vimport('~~modules/Settings/MailConverter/handlers/MailBox.php');
		$scannerInfo = Vtiger_MailScannerInfo::getInstanceById($this->getId());
		return $scannerInfo->getFolderInfo();
	}

	/**
	 * Function to get Updated folders list
	 * @return <Array> Folders List
	 */
	public function getUpdatedFoldersList() {
        vimport('~~modules/Settings/MailConverter/handlers/MailBox.php');
		$scannerInfo = Vtiger_MailScannerInfo::getInstanceById($this->getId());
		$mailBox = new Vtiger_MailBox($scannerInfo);

		if($mailBox->connect()) {
			$folders = $mailBox->getFolders();
			$scannerInfo->updateFolderInfo($folders);
		}

		return $scannerInfo->getFolderInfo();
	}

	/**
	 * Function to Save the folders for this record
	 */
	public function saveFolders() {
		$recordId = $this->getId();
		$db = PearDatabase::getInstance();
		$foldersData = $this->get('foldersData');

		$updateQuery = "UPDATE vtiger_mailscanner_folders SET enabled = CASE folderid ";
		foreach ($foldersData as $folderId => $enabled) {
			$updateQuery .= " WHEN $folderId THEN $enabled ";
		}
		$updateQuery .= "ELSE 0 END WHERE scannerid = ?";

		$db->pquery($updateQuery, array($this->getId()));
	}

	/**
	 * Function to update sequence of several rules
	 * @param <Array> $sequencesList
	 */
	public function updateSequence($sequencesList) {
		$db = PearDatabase::getInstance();

		$updateQuery = "UPDATE vtiger_mailscanner_rules SET sequence = CASE";
		foreach ($sequencesList as $sequence => $ruleId) {
			$updateQuery .= " WHEN ruleid = $ruleId THEN $sequence ";
		}
		$updateQuery .= " END";

		$db->pquery($updateQuery, array());
	}

	//Static functions started

	/**
	 * Function to get Clean instance of this record
	 * @return <Settings_MailConverter_Record_Model>
	 */
	public static function getCleanInstance() {
		$recordModel = new self();
		return $recordModel->setModule(Settings_Vtiger_Module_Model::getInstance('Settings:MailConverter'));
	}

	/**
	 * Function to get instance of this record using by recordId
	 * @param <Integer> $recordId
	 * @return <Settings_MailConverter_Record_Model>
	 */
	public static function getInstanceById($recordId) {
		$db = PearDatabase::getInstance();
		$result = $db->pquery('SELECT * FROM vtiger_mailscanner WHERE scannerid = ?', array($recordId));
		if ($db->num_rows($result)) {
			$recordModel = self::getCleanInstance();
			$recordModel->setData($db->query_result_rowdata($result));
			self::initializeOAuth($recordId, $recordModel);
            return $recordModel->set('password', $recordModel->__crypt($recordModel->get('password'),false));
		}
		return false;
	}

	/**
	 * Function to get List of mail scanner records
	 * @return <Array> List of record models <Settings_MailConverter_Record_Model>
	 */
	public static function getAll() {
		$db = PearDatabase::getInstance();
		$moduleModel = Settings_Vtiger_Module_Model::getInstance('Settings:MailConverter');

		$result = $db->pquery('SELECT * FROM vtiger_mailscanner', array());
		$numOfRows = $db->num_rows($result);

		$recordModelsList = array();
		for ($i=0; $i<$numOfRows; $i++) {
			$rowData = $db->query_result_rowdata($result, $i);
			$recordModel = new self();
			$recordModelsList[$rowData['scannerid']] = $recordModel->setData($rowData)->setModule($moduleModel);
		}
		return $recordModelsList;
	}

	public static function getCount() {
		$db = PearDatabase::getInstance();
		$moduleModel = Settings_Vtiger_Module_Model::getInstance('Settings:MailConverter');

		$result = $db->pquery('SELECT 1 FROM vtiger_mailscanner', array());
		$numOfRows = $db->num_rows($result);
		return $numOfRows;
	}

	public function getDetailViewFields() {
        $detailViewIgnoredFields = array('scannername');
        $module = $this->getModule();
        $fields = $module->getFields();
        foreach($detailViewIgnoredFields as $ignoreFieldName) {
            unset($fields[$ignoreFieldName]);
        }
        return $fields;
        return array_diff($fields,$detailViewIgnoredFields);

    }

	public function isFieldEditable($fieldModel) {
		return $fieldModel->isEditable();
	}

	public function getDisplayValue($fieldName) {
        $value = $this->get($fieldName);
        if($fieldName == 'isvalid') {
            if($value == 1){
                return 'Enabled';
            }
            return 'Disabled';
        }
        else if($fieldName == 'time_zone') {
            return Settings_MailConverter_Field_Model::$timeZonePickListValues[$value];
        }
        return $value;
    }
	
	private static function initializeOAuth($recordId, $recordModel) {
		require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';
		
		$oauth = Settings_Vtiger_oAuth::findMailScanner($recordId);
		if ($oauth) {
			$recordModel->set('oauth_type', $oauth->getMailScannerAuthType());
			foreach (['tenant_id', 'client_id', 'client_secret'] as $key) {
				$recordModel->set($key, $oauth->get($key));
			}
		}
	}
}
