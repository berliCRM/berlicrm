<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Settings_Vtiger_ConfigModule_Model extends Settings_Vtiger_Module_Model {

	var $fileName = 'config.inc.php';
	var $completeData;
	var $data;

	/**
	 * Function to read config file
	 * @return <Array> The data of config file
	 */
	public function readFile() {
		if (!$this->completeData) {
			$this->completeData = file_get_contents($this->fileName);
		}
		return $this->completeData;
	}
	
	/**
	 * Function to get CompanyDetails Menu item
	 * @return menu item Model
	 */
	public function getMenuItem() {
		$menuItem = Settings_Vtiger_MenuItem_Model::getInstance('LBL_CONFIG_EDITOR');
		return $menuItem;
	}
    
	/**
	 * Function to get Edit view Url
	 * @return <String> Url
	 */
	public function getEditViewUrl() {
		$menuItem = $this->getMenuItem();
		return '?module=Vtiger&parent=Settings&view=ConfigEditorEdit&block='.$menuItem->get('blockid').'&fieldid='.$menuItem->get('fieldid');
	}

	/**
	 * Function to get Detail view Url
	 * @return <String> Url
	 */
	public function getDetailViewUrl() {
		$menuItem = $this->getMenuItem();
		return '?module=Vtiger&parent=Settings&view=ConfigEditorDetail&block='.$menuItem->get('blockid').'&fieldid='.$menuItem->get('fieldid');
	}

	/**
	 * Function to get Viewable data of config details
	 * @return <Array>
	 */
	public function getViewableData() {
		if (!$this->getData()) {
			$fileContent = $this->readFile();
			$pattern = '/\$([^=]+)=([^;]+);/';
			$matches = null;
			$matchesFound = preg_match_all($pattern, $fileContent, $matches);
			$configContents = array();
			if ($matchesFound) {
				$configContents = $matches[0];
			}

			$data = array();
			$editableFileds = $this->getEditableFields();
			foreach ($editableFileds as $fieldName => $fieldDetails) {
				if ($fieldName === 'instancename') {
					$data[$fieldName] = $GLOBALS['instancename'] ?? '';
					continue;
				}
				if ($fieldName === 'mail_envelope_from') {
					$data[$fieldName] = $GLOBALS['mail_envelope_from'] ?? '';
					continue;
				}
				if ($fieldName === 'custom_logo_link') {
					$data[$fieldName] = $GLOBALS['custom_logo_link'] ?? '';
					continue;
				}
				if ($fieldName === 'custom_logo_link_target') {
					$data[$fieldName] = Vtiger_CompanyDetails_Model::getLogoLinkTarget();
					continue;
				}
				if ($fieldName === 'global_search_result_link_target') {
					$data[$fieldName] = ($GLOBALS[$fieldName] ?? '_blank') === '_self' ? '_self' : '_blank';
					continue;
				}
				foreach ($configContents as $configContent) {
					if (strpos($configContent, $fieldName)) {
						$fieldValue = explode(' = ', $configContent);
						$fieldValue = $fieldValue[1];
						if ($fieldName === 'upload_maxsize') {
							$fieldValue = round(number_format($fieldValue / 1048576, 2));
						}

						$data[$fieldName] = str_replace(";", '', str_replace("'", '', $fieldValue));
						break;
					}
				}
			}
			$this->setData($data);
		}
		return $this->getData();
	}

	/**
	 * Function to get picklist values
	 * @param <String> $fieldName
	 * @return <Array> list of module names
	 */
	public function getPicklistValues($fieldName) {
		if ($fieldName === 'custom_logo_link_target') {
			return array('_self' => 'LBL_CUSTOM_LOGO_SAME_TAB', '_blank' => 'LBL_CUSTOM_LOGO_NEW_TAB');
		}
		if ($fieldName === 'global_search_result_link_target') {
			return array('_self' => 'LBL_GLOBAL_SEARCH_RESULT_SAME_TAB', '_blank' => 'LBL_GLOBAL_SEARCH_RESULT_NEW_TAB');
		}
		if ($fieldName === 'default_module') {
			$db = PearDatabase::getInstance();

			$presence = array(0);
			$restrictedModules = array('Webmails', 'Emails', 'Integration', 'Dashboard');
			$query = 'SELECT name, tablabel FROM vtiger_tab WHERE presence IN (' . generateQuestionMarks($presence) . ') AND isentitytype = ? AND name NOT IN (' . generateQuestionMarks($restrictedModules) . ')';

			$result = $db->pquery($query, array($presence, '1', $restrictedModules));
			$numOfRows = $db->num_rows($result);

			$moduleData = array('Home' => 'Home');
			for ($i = 0; $i < $numOfRows; $i++) {
				$row = $db->query_result_rowdata($result, $i);
				$moduleData[$db->query_result($result, $i, 'name')] = $db->query_result($result, $i, 'tablabel');
			}
			return $moduleData;
		}
        
             else if ($fieldName === 'default_layout') {
            $db = PearDatabase::getInstance();
            $query = 'SELECT name,label FROM vtiger_layout';

            $result = $db->pquery($query, array());
            $numOfRows = $db->num_rows($result);

            $folders =  array('vlayout' => 'Vlayout');
            
            for ($i = 0; $i < $numOfRows; $i++) {
                $row = $db->query_result_rowdata($result, $i);
                $folders[$db->query_result($result, $i, 'name')] = $db->query_result($result, $i, 'label');
           }
            return $folders;
        }
        
		return array('true', 'false');
	}

	/**
	 * Function to get editable fields
	 * @return <Array> list of field names
	 */
	public function getEditableFields() {
		return array(
			'instancename' => array('label' => 'LBL_INSTANCE_NAME', 'fieldType' => 'input'),
			'mail_envelope_from' => array('label' => 'LBL_MAIL_ENVELOPE_FROM', 'fieldType' => 'input'),
			'custom_logo_link' => array('label' => 'LBL_CUSTOM_LOGO_LINK', 'fieldType' => 'input'),
			'custom_logo_link_target' => array('label' => 'LBL_CUSTOM_LOGO_LINK_TARGET', 'fieldType' => 'picklist'),
			'global_search_result_link_target' => array('label' => 'LBL_GLOBAL_SEARCH_RESULT_LINK_TARGET', 'fieldType' => 'picklist'),
//			'CALENDAR_DISPLAY'				=> array('label' => 'LBL_MINI_CALENDAR_DISPLAY',			'fieldType' => 'checkbox'),
//			'WORLD_CLOCK_DISPLAY'			=> array('label' => 'LBL_WORLD_CLOCK_DISPLAY',				'fieldType' => 'checkbox'),
//			'CALCULATOR_DISPLAY'			=> array('label' => 'LBL_CALCULATOR_DISPLAY',				'fieldType' => 'checkbox'),
//			'USE_RTE'						=> array('label' => 'LBL_USE_RTE',							'fieldType' => 'checkbox'),
			'HELPDESK_SUPPORT_EMAIL_ID'		=> array('label' => 'LBL_HELPDESK_SUPPORT_EMAILID',			'fieldType' => 'input'),
			'HELPDESK_SUPPORT_NAME'			=> array('label' => 'LBL_HELPDESK_SUPPORT_NAME',			'fieldType' => 'input'),
			'upload_maxsize'				=> array('label' => 'LBL_MAX_UPLOAD_SIZE',					'fieldType' => 'input'),
//			'history_max_viewed'			=> array('label' => 'LBL_MAX_HISTORY_VIEWED',				'fieldType' => 'input'),
			'default_module'				=> array('label' => 'LBL_DEFAULT_MODULE',					'fieldType' => 'picklist'),
			'listview_max_textlength'		=> array('label' => 'LBL_MAX_TEXT_LENGTH_IN_LISTVIEW',		'fieldType' => 'input'),
			'list_max_entries_per_page'		=> array('label' => 'LBL_MAX_ENTRIES_PER_PAGE_IN_LISTVIEW',	'fieldType' => 'input'),
            'default_layout'                => array('label' => 'LBL_DEFAULT_LAYOUT',					'fieldType' => 'picklist')
		);
	}

	/**
	 * Function to save the data
	 */
	public function save() {
		$fileContent = $this->completeData;
		$updatedFields = $this->get('updatedFields');
		$validationInfo = $this->validateFieldValues($updatedFields);
		if ($validationInfo === true) {
			foreach ($updatedFields as $fieldName => $fieldValue) {
				if ($fieldName === 'custom_logo_link' || $fieldName === 'custom_logo_link_target'
					|| $fieldName === 'global_search_result_link_target' || $fieldName === 'mail_envelope_from'
					|| $fieldName === 'instancename') {
					$replacement = '$' . $fieldName . ' = ' . var_export(trim($fieldValue), true) . ';';
					// Match the entire PHP string, including escaped quotes and semicolons in URLs.
					$pattern = <<<'REGEX'
~^[\t ]*\$custom_logo_link\s*=\s*(?:'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*")\s*;~m
REGEX;
					$pattern = str_replace('custom_logo_link', $fieldName, $pattern);
					$fileContent = preg_replace_callback($pattern, function () use ($replacement) {
						return $replacement;
					}, $fileContent, -1, $count);
					if (!$count) {
						$fileContent = preg_replace_callback('/<\\?php/', function () use ($replacement) {
							return "<?php\n" . $replacement;
						}, $fileContent, 1);
					}
					continue;
				}
				$patternString = "\$%s = '%s';";
				if ($fieldName === 'upload_maxsize') {
					$fieldValue = $fieldValue * 1048576; //(1024 * 1024)
					$patternString = "\$%s = %s;";
				}
				$pattern = '/\$' . $fieldName . '[\s]+=([^;]+);/';
				$replacement = sprintf($patternString, $fieldName, ltrim($fieldValue, '0'));
				$fileContent = preg_replace($pattern, $replacement, $fileContent);
			}
			$filePointer = fopen($this->fileName, 'w');
			fwrite($filePointer, $fileContent);
			fclose($filePointer);
		}
		return $validationInfo;
	}

	/**
	 * Function to validate the field values
	 * @param <Array> $updatedFields
	 * @return <String> True/Error message
	 */
	public function validateFieldValues($updatedFields){
		if (array_key_exists('instancename', $updatedFields)
			&& (!is_string($updatedFields['instancename'])
				|| !preg_match('/^[a-zA-Z0-9_-]*$/D', trim($updatedFields['instancename']))
				|| preg_match('/[\r\n]/', $updatedFields['instancename']))) {
			return 'LBL_INVALID_INSTANCE_NAME';
		}
		if (array_key_exists('mail_envelope_from', $updatedFields)) {
			require_once 'vtlib/Vtiger/EnvelopeFrom.php';
			$value = $updatedFields['mail_envelope_from'];
			if (!Vtiger_EnvelopeFrom::isValidTemplate($value)) {
				return 'LBL_INVALID_MAIL_ENVELOPE_FROM';
			}
		}
		if (array_key_exists('custom_logo_link_target', $updatedFields)
			&& !in_array($updatedFields['custom_logo_link_target'], array('_self', '_blank'), true)) {
			return 'LBL_INVALID_CUSTOM_LOGO_LINK_TARGET';
		}
		if (array_key_exists('global_search_result_link_target', $updatedFields)
			&& !in_array($updatedFields['global_search_result_link_target'], array('_self', '_blank'), true)) {
			return 'LBL_INVALID_GLOBAL_SEARCH_RESULT_LINK_TARGET';
		}
		if (array_key_exists('custom_logo_link', $updatedFields)
			&& !Vtiger_CompanyDetails_Model::isValidLogoLink($updatedFields['custom_logo_link'])) {
			return 'LBL_INVALID_CUSTOM_LOGO_LINK';
		}
		if (!filter_var($updatedFields['HELPDESK_SUPPORT_EMAIL_ID'], FILTER_VALIDATE_EMAIL)) {
			return "LBL_INVALID_EMAILID";
		} else if(preg_match ('/[\'";?><]/', $updatedFields['HELPDESK_SUPPORT_NAME'])) {
			return "LBL_INVALID_SUPPORT_NAME";
		} else if(!preg_match ('/[a-zA-z0-9]/', $updatedFields['default_module'])) {
			return "LBL_INVALID_MODULE";
		} else if(filter_var($updatedFields['upload_maxsize'], FILTER_VALIDATE_INT, array(
					'options' => array('min_range' => 1, 'max_range' => 500)
				)) === false
				|| !filter_var(ltrim($updatedFields['list_max_entries_per_page'], '0'), FILTER_VALIDATE_INT)
				|| !filter_var(ltrim($updatedFields['listview_max_textlength'], '0'), FILTER_VALIDATE_INT)) {
			return "LBL_INVALID_NUMBER";
		}
		return true;
	}

	/**
	 * Function to get the instance of Config module model
	 * @return <Settings_Vtiger_ConfigModule_Model> $moduleModel
	 */
	public static function getInstance($name='') {
		$moduleModel = new self();
		$moduleModel->getViewableData();
		return $moduleModel;
	}
	
	/**
	 * Function to get Edit view Url for signature
	 * @return <String> Url
	 */
	public function getEditViewUrlSignature() {
		$menuItem = $this->getMenuItem();
		return '?module=Vtiger&parent=Settings&view=ConfigEditorEditSignature&block='.$menuItem->get('blockid').'&fieldid='.$menuItem->get('fieldid');
	}
	
	/**
	 * Function to get Edit view Url for emal addresses tickets
	 * @return <String> Url
	 */
	public function getEditViewUrlTicketMail() {
		$menuItem = $this->getMenuItem();
		return '?module=Vtiger&parent=Settings&view=ConfigEditorEditTicketEmailAddress&block='.$menuItem->get('blockid').'&fieldid='.$menuItem->get('fieldid');
	}

	public function getEditViewUrlLoginProtection() {
		$menuItem = $this->getMenuItem();
		return '?module=Vtiger&parent=Settings&view=ConfigEditorEditLoginProtection&block='.$menuItem->get('blockid').'&fieldid='.$menuItem->get('fieldid');
	}

}
