<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 * modified by crm-now
 *************************************************************************************/
/**
 * Vtiger Entity Record Model Class
 */
class Vtiger_Record_Model extends Vtiger_Base_Model {

	protected $module = false;

	/**
	 * Function to get the id of the record
	 * @return <Number> - Record Id
	 */
	public function getId() {
		return $this->get('id');
	}

	/**
	 * Function to set the id of the record
	 * @param <type> $value - id value
	 * @return <Object> - current instance
	 */
	public function setId($value) {
		return $this->set('id',$value);
	}

	/**
	 * Fuction to get the Name of the record
	 * @return <String> - Entity Name of the record
	 */
	public function getName() {
		$displayName = $this->get('label');
		if(empty($displayName)) {
			$displayName = $this->getDisplayName();
		}
		return Vtiger_Util_Helper::toSafeHTML(decode_html($displayName));
	}

	/**
	 * Function to get the Module to which the record belongs
	 * @return Vtiger_Module_Model
	 */
	public function getModule() {
		return $this->module;
	}

	/**
	 * Function to set the Module to which the record belongs
	 * @param <String> $moduleName
	 * @return Vtiger_Record_Model or Module Specific Record Model instance
	 */
	public function setModule($moduleName) {
		$this->module = Vtiger_Module_Model::getInstance($moduleName);
		return $this;
	}

	/**
	 * Function to set the Module to which the record belongs from the Module model instance
	 * @param <Vtiger_Module_Model> $module
	 * @return Vtiger_Record_Model or Module Specific Record Model instance
	 */
	public function setModuleFromInstance($module) {
		$this->module = $module;
		return $this;
	}

	/**
	 * Function to get the entity instance of the recrod
	 * @return CRMEntity object
	 */
	public function getEntity() {
		return $this->entity;
	}

	/**
	 * Function to set the entity instance of the record
	 * @param CRMEntity $entity
	 * @return Vtiger_Record_Model instance
	 */
	public function setEntity($entity) {
		$this->entity = $entity;
		return $this;
	}

	/**
	 * Function to get raw data
	 * @return <Array>
	 */
	public function getRawData() {
		return $this->rawData;
	}

	/**
	 * Function to set raw data
	 * @param <Array> $data
	 * @return Vtiger_Record_Model instance
	 */
	public function setRawData($data) {
		$this->rawData = $data;
		return $this;
	}

	/**
	 * Function to get the Detail View url for the record
	 * @return <String> - Record Detail View Url
	 */
	public function getDetailViewUrl() {
		$module = $this->getModule();
		return 'index.php?module='.$this->getModuleName().'&view='.$module->getDetailViewName().'&record='.$this->getId();
	}

	/**
	 * Function to get the complete Detail View url for the record
	 * @return <String> - Record Detail View Url
	 */
	public function getFullDetailViewUrl() {
		$module = $this->getModule();
		return 'index.php?module='.$this->getModuleName().'&view='.$module->getDetailViewName().'&record='.$this->getId().'&mode=showDetailViewByMode&requestMode=full';
	}

	/**
	 * Function to get the Edit View url for the record
	 * @return <String> - Record Edit View Url
	 */
	public function getEditViewUrl() {
		$module = $this->getModule();
		return 'index.php?module='.$this->getModuleName().'&view='.$module->getEditViewName().'&record='.$this->getId();
	}

	/**
	 * Function to get the Update View url for the record
	 * @return <String> - Record Upadte view Url
	 */
	public function getUpdatesUrl() {
		return $this->getDetailViewUrl()."&mode=showRecentActivities&page=1&tab_label=LBL_UPDATES";
	}

	/**
	 * Function to get the Delete Action url for the record
	 * @return <String> - Record Delete Action Url
	 */
	public function getDeleteUrl() {
		$module = $this->getModule();
		return 'index.php?module='.$this->getModuleName().'&action='.$module->getDeleteActionName().'&record='.$this->getId();
	}

	/**
	 * Function to get the name of the module to which the record belongs
	 * @return <String> - Record Module Name
	 */
	public function getModuleName() {
		return $this->getModule()->get('name');
	}

	/**
	 * Function to get the Display Name for the record
	 * @return <String> - Entity Display Name for the record
	 */
	public function getDisplayName() {
		return Vtiger_Util_Helper::getLabel($this->getId());
	}

	/**
	 * Function to retieve display value for a field
	 * @param <String> $fieldName - field name for which values need to get
	 * @return <String>
	 */
	public function getDisplayValue($fieldName,$recordId = false) {
		if(empty($recordId)) {
			$recordId = $this->getId();
		}
		$fieldModel = $this->getModule()->getField($fieldName);
       
        // For showing the "Date Sent" and "Time Sent" in email related list in user time zone
        if($fieldName == "time_start" && $this->getModule()->getName() == "Emails"){
            $date = new DateTime();
            $dateTime = new DateTimeField($date->format('Y-m-d').' '.$this->get($fieldName));
            $value = $dateTime->getDisplayTime();
            $this->set($fieldName, $value);
            return $value;
        }else if($fieldName == "date_start" && $this->getModule()->getName() == "Emails"){
            $dateTime = new DateTimeField($this->get($fieldName).' '.$this->get('time_start'));
            $value = $dateTime->getDisplayDate();
            $this->set($fieldName, $value);
            return $value;
        }
        // End
        
		if($fieldModel) {
			return $fieldModel->getDisplayValue($this->get($fieldName), $recordId, $this);
		}
		return false;
	}

	/**
	 * Function returns the Vtiger_Field_Model
	 * @param <String> $fieldName - field name
	 * @return <Vtiger_Field_Model>
	 */
	public function getField($fieldName) {
		return $this->getModule()->getField($fieldName);
	}

	/**
	 * Function returns all the field values in user format
	 * @return <Array>
	 */
	public function getDisplayableValues() {
		$displayableValues = array();
		$data = $this->getData();
		foreach($data as $fieldName=>$value) {
			$fieldValue = $this->getDisplayValue($fieldName);
			$displayableValues[$fieldName] = ($fieldValue) ? $fieldValue : $value;
		}
		return $displayableValues;
	}

	/**
	 * Function to save the current Record Model
	 */
	public function save() {
		$this->getModule()->saveRecord($this);
	}

	/**
	 * Function to delete the current Record Model
	 */
	public function delete() {
		$this->getModule()->deleteRecord($this);
	}

	/**
	 * Static Function to get the instance of a clean Vtiger Record Model for the given module name
	 * @param <String> $moduleName
	 * @return Vtiger_Record_Model or Module Specific Record Model instance
	 */
	public static function getCleanInstance($moduleName) {
		//TODO: Handle permissions
		$focus = CRMEntity::getInstance($moduleName);
		$modelClassName = Vtiger_Loader::getComponentClassName('Model', 'Record', $moduleName);
		$instance = new $modelClassName();
		return $instance->setData($focus->column_fields)->setModule($moduleName)->setEntity($focus);
	}

	/**
	 * Static Function to get the instance of the Vtiger Record Model given the recordid and the module name
	 * @param <Number> $recordId
	 * @param <String> $moduleName
	 * @return Vtiger_Record_Model or Module Specific Record Model instance
	 */
	public static function getInstanceById($recordId, $module=null) {
		//TODO: Handle permissions
		if(is_object($module) && is_a($module, 'Vtiger_Module_Model')) {
			$moduleName = $module->get('name');
		} elseif (is_string($module)) {
			$module = Vtiger_Module_Model::getInstance($module);
			$moduleName = $module->get('name');
		} elseif(empty($module)) {
			$moduleName = getSalesEntityType($recordId);
			$module = Vtiger_Module_Model::getInstance($moduleName);
		}

		$focus = CRMEntity::getInstance($moduleName);
		$focus->id = $recordId;
		$focus->retrieve_entity_info($recordId, $moduleName);
		$modelClassName = Vtiger_Loader::getComponentClassName('Model', 'Record', $moduleName);
		$instance = new $modelClassName();
		return $instance->setData($focus->column_fields)->set('id',$recordId)->setModuleFromInstance($module)->setEntity($focus);
	}

    // converts record fields to user format (excluding uitype 70, i.e. modifiedtime and createdtime)
    public function convertToUserFormat() {
		$typesToConvert = array('currency', 'double', 'date');
        $fieldModelList = $this->getModule()->getFields();
        foreach ($fieldModelList as $fieldName => $fieldModel) {
			$dataType = $fieldModel->getFieldDataType();
            if($fieldModel->get('uitype') != 70 && in_array($dataType, $typesToConvert)) {
                $uiTypeModel = $fieldModel->getUITypeModel();
                $this->set($fieldName, $uiTypeModel->getUserRequestValue($this->get($fieldName)));
            }
        }
    }

	/**
	 * Function to get the listquery for a full search
	 * @param  string $tabid  -- tabid of the module to search
	 * @param  string $searchKey -- search term
	 */
	
	public static function dofullmodulesearch($tabid, $searchKey){
		require_once 'include/utils/utils.php';
		$db = PearDatabase::getInstance();
		$moduleName = vtlib_getModuleNameById($tabid);
		$moduleModel = Vtiger_Module_Model::getInstance($moduleName);
		
		if (!empty($moduleModel) && $moduleModel->isActive() && $moduleName!='PBXManager') {
			$fieldModels = $moduleModel->getFields();
			$listquery = getListQuery($moduleName);
			$serachcol_arr = Vtiger_Record_Model::getDisplayLabelsArray($tabid);
			foreach ($serachcol_arr as $fieldname) {
				//there could be the case that a custom field was deleted and is still in berli_globalsearch_settings 
				if ($fieldname=='accountid'){
					$newfiled = 'account_id';
				}
				else {
					$newfiled = $fieldname;
				}

				if (!empty($fieldModels[$newfiled])) {
						$fieldtable[] = $fieldModels[$newfiled]->table.'.'.$fieldname;
				}
                else {
                    // workaround to find fields where columnname and fieldname differs (globalsearch stores the later, fieldModel expects the first)
                    $q = "SELECT * from vtiger_field WHERE tabid = ? AND columnname = ?";
                    $res = $db->pquery($q,array($tabid, $newfiled));
                    if ($row = $db->fetchByAssoc($res,-1,false)) {
                        $fieldtable[] = $fieldModels[$row['fieldname']]->table.'.'.$fieldModels[$row['fieldname']]->column;
                    }
                }
			}
			if (!empty($fieldtable) and is_array($fieldtable)){
				//fields to display are defined in berli_globalsearch_settings
				$query_select = implode(",", $fieldtable);
				$listviewquery = substr($listquery, strpos($listquery, 'FROM'), strlen($listquery));
				$listquery = "select vtiger_crmentity.crmid, vtiger_crmentity.createdtime, vtiger_crmentity.smownerid, " . $query_select . "  " . $listviewquery;
			}
			else {
				//cover all other cases
				$listviewquery = substr($listquery, strpos($listquery, 'FROM'), strlen($listquery));
				$metainfo = Vtiger_Functions::getEntityModuleInfo($moduleName);
				$listquery = "select vtiger_crmentity.crmid, vtiger_crmentity.createdtime, vtiger_crmentity.smownerid, " . $metainfo['tablename'].".".$metainfo['fieldname'] . "  " . $listviewquery;
			}
			$where = Vtiger_Record_Model::getUnifiedWhere($listquery,$moduleName,$searchKey);
			if($where != ''){
				$listquery .= ' and ('.$where.')';
			}
		}
		return $listquery;
	}
	/**
	 * Function to get the where condition for a module based on the field table entries
	 * @param  string $listquery  -- ListView query for the module
	 * @param  string $module     -- module name
	 * @param  string $search_val -- entered search string value
	 * @return string $where      -- where condition for the module based on field table entries
	 */
	static function getUnifiedWhere($listquery,$module,$search_val){
		global $current_user;
		$db = PearDatabase::getInstance();
		require('user_privileges/user_privileges_'.$current_user->id.'.php');

		$search_val = $db->sql_escape_string($search_val);
		if($is_admin == true || $profileGlobalPermission[1] == 0 || $profileGlobalPermission[2] ==0){
			$query = "SELECT columnname, tablename FROM vtiger_field WHERE tabid = ? and vtiger_field.presence in (0,2)";
			$qparams = array(getTabid($module));
		}else{
			$profileList = getCurrentUserProfileList();
			$query = "SELECT columnname, tablename FROM vtiger_field INNER JOIN vtiger_profile2field ON vtiger_profile2field.fieldid = vtiger_field.fieldid INNER JOIN vtiger_def_org_field ON vtiger_def_org_field.fieldid = vtiger_field.fieldid WHERE vtiger_field.tabid = ? AND vtiger_profile2field.visible = 0 AND vtiger_profile2field.profileid IN (". generateQuestionMarks($profileList) . ") AND vtiger_def_org_field.visible = 0 and vtiger_field.presence in (0,2) GROUP BY vtiger_field.fieldid";
			$qparams = array(getTabid($module), $profileList);
		}
		$result = $db->pquery($query, $qparams);
		$noofrows = $db->num_rows($result);

		$where = '';
		for($i=0;$i<$noofrows;$i++){
			$columnname = $db->query_result($result,$i,'columnname');
			$tablename = $db->query_result($result,$i,'tablename');

			// Search / Lookup customization
			if($module == 'Contacts' && $columnname == 'accountid') {
				$columnname = "accountname";
				$tablename = "vtiger_account";
			}
			// END

			//Before form the where condition, check whether the table for the field has been added in the listview query
			if(strstr($listquery,$tablename)){
				if($where != ''){
					$where .= " OR ";
				}
				$where .= $tablename.".".$columnname." LIKE '". formatForSqlLike($search_val) ."'";
			}
		}
		return $where;
	}

	/**
	 * Return the columns configured for a module's global-search result label.
	 *
	 * The configured display fields take precedence over the entity identifier
	 * fields. Entity identifier fields are used as the fallback.
	 *
	 * @param int $tabid Module tab ID.
	 * @return string[] Configured field column names in display order.
	 */
	public static function getDisplayLabelsArray ($tabid) {
		$db = PearDatabase::getInstance();
		$displayfield_query = $db->pquery("select displayfield from berli_globalsearch_settings where gstabid =?", array($tabid));
		$displayfield = $db->query_result($displayfield_query,0,'displayfield');
		$serachcol_array = array ();
		if (trim($displayfield) !='') {
			$serachcol_array = explode(",",$displayfield);
		}
		else {
			//there is no special settings = get the standard table
			$entityname_query = $db->pquery("select fieldname from vtiger_entityname where tabid =?", array($tabid));
			$entitynamecolumn = $db->query_result($entityname_query,0,'fieldname');
			$serachcol_array = explode(",",$entitynamecolumn);
		}
		return $serachcol_array;
	}

	/**
	 * Build the configured global-search label from field column names.
	 *
	 * Values are formatted through their field UI type and joined in the same
	 * order in which the columns occur in the global-search settings.
	 *
	 * @param Vtiger_Record_Model $recordModel Search-result record.
	 * @param string[] $displayFields Configured field column names.
	 * @return string Plain-text result label, or an empty string if no configured
	 *                value can be resolved.
	 */
	protected static function getSearchResultDisplayLabel($recordModel, $displayFields) {
		if (empty($displayFields)) {
			return '';
		}

		$moduleFields = $recordModel->getModule()->getFields();
		$displayValues = array();

		foreach ($displayFields as $displayField) {
			$displayField = trim($displayField);
			$fieldModel = isset($moduleFields[$displayField]) ? $moduleFields[$displayField] : false;

			// Global-search settings store database column names, whereas record data
			// and module field maps are keyed by field name.
			if (!$fieldModel) {
				foreach ($moduleFields as $candidateFieldModel) {
					if ($candidateFieldModel->get('column') == $displayField) {
						$fieldModel = $candidateFieldModel;
						break;
					}
				}
			}

			if ($fieldModel) {
				$displayValue = $recordModel->getDisplayValue($fieldModel->get('name'));
				if (is_scalar($displayValue)) {
					// UI types for related fields may return an anchor element. The result
					// label is rendered inside another link and must therefore remain plain text.
					$displayValue = trim(strip_tags((string)$displayValue));
					if ($displayValue !== '') {
						$displayValues[] = $displayValue;
					}
				}
			}
		}

		return implode(' | ', $displayValues);
	}

	/**
	 * Determine whether a module represents searchable CRM records.
	 *
	 * Extension screens can have stale entity flags in older installations. They
	 * lack a CRM base table and primary key, even when they manage utility tables.
	 * Real record modules supplied by extensions remain eligible. Module-specific
	 * quick-search opt-outs are respected as well.
	 *
	 * @param string $moduleName Internal module name.
	 * @return bool Whether the module supports record searches.
	 * @throws Throwable If its module model or entity class cannot be loaded.
	 */
	protected static function isGlobalSearchModule($moduleName) {
		$moduleModel = Vtiger_Module_Model::getInstance($moduleName);
		if (!$moduleModel || !$moduleModel->isEntityModule() || !$moduleModel->isQuickSearchEnabled()) {
			return false;
		}
		$entity = CRMEntity::getInstance($moduleName);
		$baseTable = $entity->table_name ?? null;
		$primaryKey = $entity->table_index ?? null;
		return is_string($baseTable) && $baseTable !== ''
			&& is_string($primaryKey) && $primaryKey !== '';
	}

	/**
	 * Return records matching a global or module-specific search term.
	 *
	 * Search behavior and result labels are controlled by
	 * berli_globalsearch_settings. Results are keyed by module and CRM record ID.
	 * Inactive/non-entity modules are excluded. Metadata failures are reported
	 * separately so one broken module cannot discard the remaining search results.
	 *
	 * @param string $searchKey Search term.
	 * @param string|false $moduleName Optional module restriction.
	 * @return Vtiger_Record_Model[][] Matching records grouped by module and CRM ID.
	 */
	public static function getSearchResult($searchKey, $moduleName = false) {
		$result = self::getSearchResultWithDiagnostics($searchKey, $moduleName);
		return $result['records'];
	}

	/**
	 * Search records and return metadata failures without changing the legacy search API.
	 *
	 * The separate entry point preserves two-argument overrides in Leads, Products
	 * and extensions while allowing the global-search view to report partial results.
	 *
	 * At most 100 matching IDs are loaded as full records. Each query fetches only
	 * the remaining budget plus one ID to detect additional matches.
	 * Automatic field selection omits administrative user assignments; explicitly
	 * configured search fields remain searchable.
	 *
	 * @param string $searchKey Search term.
	 * @param string|false $moduleName Optional module restriction.
	 * @return array{records: array, skipped_modules: string[], limit: int, limit_reached: bool}
	 *     Results, failed modules and the global result limit.
	 */
	public static function getSearchResultWithDiagnostics($searchKey, $moduleName = false) {
		$adb = PearDatabase::getInstance();
		$currentUserModel = Users_Record_Model::getCurrentUserModel();
		$matchingRecords = array();
		$skippedModules = array();
		$resultLimit = 100;
		$candidateCount = 0;
		$limitReached = false;
		$searchKey = is_scalar($searchKey) ? trim((string)$searchKey) : '';
		
		// do nothing for empty search value
		if ($searchKey !== '') {
			//decide search mode
			if (empty($moduleName)) {
				// global search through every module that isn't turned off
				$query = "SELECT * FROM berli_globalsearch_settings
						  INNER JOIN vtiger_tab ON vtiger_tab.tabid = berli_globalsearch_settings.gstabid
						  WHERE berli_globalsearch_settings.turn_off = ?
						    AND vtiger_tab.isentitytype = 1 AND vtiger_tab.presence IN (0,2)
						  ORDER BY berli_globalsearch_settings.sequence ASC;";
				$res = $adb->pquery($query, array(1));
			}
			else {
				// individual module search
				// if module is selected still search it even if turn_off flag is set
				$query = "SELECT * FROM berli_globalsearch_settings
						  INNER JOIN vtiger_tab ON vtiger_tab.tabid = berli_globalsearch_settings.gstabid
						  WHERE vtiger_tab.name = ?
						    AND vtiger_tab.isentitytype = 1 AND vtiger_tab.presence IN (0,2);";
				$res = $adb->pquery($query, array($moduleName));
			}
			if ($res) {
				while ($row = $adb->getNextRow($res, false)) {
					// each loop represents a module
					$searchColumns = $row['searchcolumn'];
					$iModuleName = $row['name'];
					$searchAll = $row['searchall'];
					$displayFields = array_filter(array_map('trim', explode(',', (string)$row['displayfield'])));
					if (!Users_Privileges_Model::isPermitted($iModuleName, 'DetailView')) {
						continue;
					}
					try {
						if (!self::isGlobalSearchModule($iModuleName)) {
							continue;
						}
					} catch (Throwable $error) {
						error_log('Global search metadata failed for module '.$iModuleName.': '.$error->getMessage());
						$skippedModules[] = $iModuleName;
						continue;
					}
					$queryLimit = $resultLimit - $candidateCount + 1;

					// only search label fields if searchall isn't 1 and search isn't specified for certain module
					if (empty($searchAll) && empty($moduleName)) {
						// The search-data join can otherwise return a CRM record more than once.
						$searchQuery = "SELECT DISTINCT vtiger_crmentity.crmid FROM vtiger_crmentity
										LEFT JOIN berli_globalsearch_data ON berli_globalsearch_data.gscrmid = vtiger_crmentity.crmid
										WHERE vtiger_crmentity.deleted = 0 AND vtiger_crmentity.setype = ? AND (vtiger_crmentity.label LIKE ? OR berli_globalsearch_data.searchlabel LIKE ?)";
						$searchRes = $adb->pquery($searchQuery.' LIMIT '.$queryLimit, array($iModuleName, "%{$searchKey}%", "%{$searchKey}%"));
					} else {
						try {
							$queryGenerator = new QueryGenerator($iModuleName, $currentUserModel);
							$queryGenerator->setFields(array('id'));
							$fieldObjects = $queryGenerator->getModuleFields();
							$queryGenerator->startGroup('');
							// empty means search through every field
							if (empty($searchColumns)) {
								$fieldList = array_keys($fieldObjects);
							} else {
								$fieldList = explode(',', $searchColumns);
							}
							foreach ($fieldList AS $fieldName) {
								$fieldName = trim($fieldName);
								// Settings store database column names, which may differ from field names.
								if (!isset($fieldObjects[$fieldName])) {
									foreach ($fieldObjects as $candidateName => $fieldObject) {
										if ($fieldObject->getColumnName() === $fieldName) {
											$fieldName = $candidateName;
											break;
										}
									}
								}
								if (!isset($fieldObjects[$fieldName])) {
									continue;
								}
								// check for valid date values as it would create faulty conditions otherwise, e.g. createdtime LIKE '%%'
								$fieldDataType = $fieldObjects[$fieldName]->getFieldDataType();
								if (empty($searchColumns) && ($fieldDataType === 'owner'
										|| ($fieldObjects[$fieldName]->getTableName() === 'vtiger_crmentity'
											&& in_array($fieldObjects[$fieldName]->getColumnName(), array('smownerid', 'smcreatorid', 'modifiedby'), true)))) {
									continue;
								}
								if ($fieldDataType == 'date' || $fieldDataType == 'datetime') {
									// Do not pass arbitrary text or wildcard patterns to the date converter.
									if (!preg_match('/^\d{1,4}[-\/.]\d{1,2}[-\/.]\d{1,4}(?: \d{1,2}:\d{2}(?::\d{2})?)?$/D', $searchKey)) {
										continue;
									}
									$tmpVal = getValidDBInsertDateTimeValue($searchKey);
									if (empty($tmpVal)) {
										continue;
									}
								// search values on numeric fields won't get '' around their value and thus be broken for string values
								} elseif (($fieldDataType == 'double' || $fieldDataType == 'integer' || $fieldDataType == 'currency') && !is_numeric($searchKey)) {
									continue;
								} elseif ($fieldDataType == 'boolean') {
									continue;
								}
								// operator 'c' will search for LIKE %VALUE%
								$queryGenerator->addCondition($fieldName, $searchKey, 'c', 'OR', false, NULL, true);
							}
							// addCondition can reject reference fields without accessible target modules.
							if ($queryGenerator->conditionInstanceCount === 0) {
								continue;
							}
							$queryGenerator->endGroup();
							$searchQuery = preg_replace('/\ASELECT\s+/i', 'SELECT DISTINCT ', $queryGenerator->getQuery(), 1);
							$searchRes = $adb->pquery($searchQuery.' LIMIT '.$queryLimit, array());
						} catch (Throwable $error) {
							error_log('Global search metadata failed for module '.$iModuleName.': '.$error->getMessage());
							$skippedModules[] = $iModuleName;
							continue;
						}
					}
					if ($searchRes) {
						while ($searchRow = $adb->getNextRow($searchRes, false)) {
							// we only got one field, id, so we don't have to lookup it's fieldname
							$crmId = $searchRow[0];
							// QueryGenerator joins can produce multiple rows for one CRM record.
							// Keep distinct records, not merely distinct display labels.
							if (isset($matchingRecords[$iModuleName][$crmId])) {
								continue;
							}
							if ($candidateCount >= $resultLimit) {
								$limitReached = true;
								break 2;
							}
							$candidateCount++;
							// catch converted Leads this way
							try {
								$recordModel = Vtiger_Record_Model::getInstanceById($crmId, $iModuleName);
							} catch (Exception $e) {
								continue;
							}
							$displayLabel = self::getSearchResultDisplayLabel($recordModel, $displayFields);
							// Preserve the standard entity label when no configured value is available.
							if ($displayLabel !== '') {
								$recordModel->set('label', $displayLabel);
							}
							$matchingRecords[$iModuleName][$crmId] = $recordModel;
						}
					}
				}
			}
		}
		return array('records'=>$matchingRecords, 'skipped_modules'=>$skippedModules,
			'limit'=>$resultLimit, 'limit_reached'=>$limitReached);
	}
	
	public static function getEntitySearchResult($searchKey, $module=false) {
		$db = PearDatabase::getInstance();

		$query = 'SELECT label, crmid, setype, createdtime FROM vtiger_crmentity WHERE label LIKE ? AND vtiger_crmentity.deleted = 0';
		$params = array("%$searchKey%");

		if($module !== false) {
			$query .= ' AND setype = ?';
			$params[] = $module;
		}
		//Remove the ordering for now to improve the speed
		//$query .= ' ORDER BY createdtime DESC';

		$result = $db->pquery($query, $params);
		$noOfRows = $db->num_rows($result);

		$moduleModels = $matchingRecords = $leadIdsList = array();
		for($i=0; $i<$noOfRows; ++$i) {
			$row = $db->query_result_rowdata($result, $i);
			if ($row['setype'] === 'Leads') {
				$leadIdsList[] = $row['crmid'];
			}
		}
		$convertedInfo = Leads_Module_Model::getConvertedInfo($leadIdsList);

		for($i=0, $recordsCount = 0; $i<$noOfRows && $recordsCount<100; ++$i) {
			$row = $db->query_result_rowdata($result, $i);
			if ($row['setype'] === 'Leads' && $convertedInfo[$row['crmid']]) {
				continue;
			}
			if(Users_Privileges_Model::isPermitted($row['setype'], 'DetailView', $row['crmid'])) {
				$row['id'] = $row['crmid'];
				$moduleName = $row['setype'];
				if(!array_key_exists($moduleName, $moduleModels)) {
					$moduleModels[$moduleName] = Vtiger_Module_Model::getInstance($moduleName);
				}
				$moduleModel = $moduleModels[$moduleName];
				$modelClassName = Vtiger_Loader::getComponentClassName('Model', 'Record', $moduleName);
				$recordInstance = new $modelClassName();
				$matchingRecords[$moduleName][$row['id']] = $recordInstance->setData($row)->setModuleFromInstance($moduleModel);
				$recordsCount++;
			}
		}
		return $matchingRecords;
	}

	/**
	 * Function to get details for user have the permissions to do actions
	 * @return <Boolean> - true/false
	 */
	public function isEditable() {
		return Users_Privileges_Model::isPermitted($this->getModuleName(), 'EditView', $this->getId());
	}

	/**
	 * Function to get details for user have the permissions to do actions
	 * @return <Boolean> - true/false
	 */
	public function isDeletable() {
		return Users_Privileges_Model::isPermitted($this->getModuleName(), 'Delete', $this->getId());
	}

	/**
	 * Funtion to get Duplicate Record Url
	 * @return <String>
	 */
	public function getDuplicateRecordUrl() {
		$module = $this->getModule();
		return 'index.php?module='.$this->getModuleName().'&view='.$module->getEditViewName().'&record='.$this->getId().'&isDuplicate=true';

	}

	/**
	 * Function to get Display value for RelatedList
	 * @param <String> $value
	 * @return <String>
	 */
	public function getRelatedListDisplayValue($fieldName) {
		$fieldModel = $this->getModule()->getField($fieldName);
		return $fieldModel->getRelatedListDisplayValue($this->get($fieldName));
	}

	/**
	 * Function to delete corresponding image
	 * @param <type> $imageId
	 */
	public function deleteImage($imageId) {
		$db = PearDatabase::getInstance();

		$checkResult = $db->pquery('SELECT crmid FROM vtiger_seattachmentsrel WHERE attachmentsid = ?', array($imageId));
		$crmId = $db->query_result($checkResult, 0, 'crmid');

		if (!empty($imageId) && $this->getId() == $crmId) {
			$db->pquery('DELETE FROM vtiger_attachments WHERE attachmentsid = ?', array($imageId));
			$db->pquery('DELETE FROM vtiger_seattachmentsrel WHERE attachmentsid = ?', array($imageId));
			return true;
		}
		return false;
	}

	/**
	 * Function to get Descrption value for this record
	 * @return <String> Descrption
	 */
	public function getDescriptionValue() {
		$description = $this->get('description');
		if(empty($description)) {
			$db = PearDatabase::getInstance();
			$result = $db->pquery("SELECT description FROM vtiger_crmentity WHERE crmid = ?", array($this->getId()));
			$description =  $db->query_result($result, 0, "description");
		}
		return $description;
	}

	/**
	 * Function to transfer related records of parent records to this record
	 * @param <Array> $recordIds
	 * @return <Boolean> true/false
	 */
	public function transferRelationInfoOfRecords($recordIds = array()) {
		if ($recordIds) {
			$moduleName = $this->getModuleName();
			$focus = CRMEntity::getInstance($moduleName);
			if (method_exists($focus, 'transferRelatedRecords')) {
				$focus->transferRelatedRecords($moduleName, $recordIds, $this->getId());
			}
		}
		return true;
	}
	
	/**
	 * Function to get the color code for List View
	 * @return <String> Color of the list field row
	 */
	public function getListViewColor() {
		$style = array();
		if (is_array($this->get('fieldcolor'))) {
			$colors = array_values(array_filter($this->get('fieldcolor')));
			$noOfColors = count($colors);
			$range = 100;
			if ($noOfColors > 0) {
				$range = $range / $noOfColors;
			}
			$style = array();
			for ($i = 1; $i <= $noOfColors; $i++) {
				$range1 = ($range*$i)-$range;
				$style[] = $colors[$i-1].' '.$range1.'%, '.$colors[$i-1].' '.$range*$i.'%';
			}
			$style = '135deg, '.implode(',', $style);

			// $style2 = array();
			// foreach ($colors AS $color) {
				// $style2[] = $color;
			// }
			// $style2 = implode(',', $style2);
		}
		return $style;
	}
	
	// function to set module fields default values, this can be useful e.g. after getCleanInstance() is used
	public function setDefaultFieldValues() {
		$fieldModelList = $this->getModule()->getFields();
		foreach ($fieldModelList AS $fieldName => $fieldModel) {
			if($fieldModel->getDefaultFieldValue() != '') {
				$this->set($fieldName, $fieldModel->getDefaultFieldValue());
			}
		}
	}
	
	/**
	 * Function to get sequence number value for this record
	 * @return <String> sequence_no
	 */
	public function getSequenceNumberValue() {
		$seqNo = '';
		$fieldModel = $this->getModule()->getSequenceNumberField();
		if ($fieldModel) {
			$fieldName = $fieldModel->getName();
			$seqNo = $this->get($fieldName);
		}
		return $seqNo;
	}

}
