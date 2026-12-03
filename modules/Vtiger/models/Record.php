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
	 * order in which the columns occur in the global-search settings. When those
	 * fields are absent or empty, use the module's readable entity-name fields.
	 * This also labels records whose cached vtiger_crmentity.label is empty.
	 *
	 * @param Vtiger_Record_Model $recordModel Search-result record.
	 * @param string[] $displayFields Configured field column names.
	 * @return string Result label, or an empty string if neither configured nor
	 *                entity-name fields contain readable values.
	 */
	protected static function getSearchResultDisplayLabel($recordModel, $displayFields) {
		$module = $recordModel->getModule();
		$moduleFields = $module->getFields();
		foreach (array($displayFields, $module->getNameFields()) as $fields) {
			$displayValues = array();
			foreach ($fields as $displayField) {
				$displayField = trim($displayField);
				$fieldModel = isset($moduleFields[$displayField]) ? $moduleFields[$displayField] : false;

				// Settings store database columns; CRM record values use field names.
				if (!$fieldModel) {
					foreach ($moduleFields as $candidateFieldModel) {
						if ($candidateFieldModel->get('column') == $displayField) {
							$fieldModel = $candidateFieldModel;
							break;
						}
					}
				}

				if ($fieldModel && $fieldModel->isViewable()) {
					$displayValue = $recordModel->getDisplayValue($fieldModel->get('name'));
					if (is_scalar($displayValue)) {
						// Reference UI types can return links; this label is inside a link itself.
						// Decode HTML5 entities (including &apos;) before getName() escapes
						// the label. Legacy decode_html() only understands HTML4 entities.
						$displayValue = trim(html_entity_decode(strip_tags((string)$displayValue), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
						if ($displayValue !== '') {
							$displayValues[] = $displayValue;
						}
					}
				}
			}
			if ($displayValues) {
				return implode(' | ', $displayValues);
			}
		}
		return '';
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
	 * Each eligible module contributes at most 101 candidate IDs. Candidates are
	 * loaded in rounds across modules, with at most 100 successful record loads in
	 * total. Early modules cannot consume the budget before later modules are searched.
	 * Explicit single-module server pages instead fetch eleven IDs at the requested
	 * offset and load ten records, allowing navigation beyond the global preview limit.
	 * Automatic field selection omits administrative user assignments; explicitly
	 * configured search fields remain searchable.
	 *
	 * @param string $searchKey Search term.
	 * @param string|false $moduleName Optional module restriction.
	 * @param bool $includeCounts Count all matches per displayed module using the same SQL.
	 * @param string $recordOrder Optional ASC/DESC order by CRM record ID before applying LIMIT.
	 * @param int|null $modulePage Optional server page for a single-module search (ten records per page).
	 * @param array $pagingOptions Optional first_page_size (1-10) and global_scope for overview continuation.
	 * @return array{records: array, skipped_modules: string[], limit: int, limit_reached: bool,
	 *     module_counts: array, module_previews: array, count_failed_modules: string[], server_paged: bool, page: int,
	 *     page_size: int, page_offset: int, first_page_size: int, has_next: bool} Results and module paging.
	 */
	public static function getSearchResultWithDiagnostics($searchKey, $moduleName = false, $includeCounts = false, $recordOrder = '', $modulePage = null, $pagingOptions = array()) {
		$adb = PearDatabase::getInstance();
		$currentUserModel = Users_Record_Model::getCurrentUserModel();
		$matchingRecords = array();
		$candidateModules = array();
		$countQueries = array();
		$moduleCounts = array();
		$modulePreviews = array();
		$boundedModules = array();
		$countFailedModules = array();
		$skippedModules = array();
		$serverPaged = !empty($moduleName) && $modulePage !== null;
		$pageNumber = 1;
		if ($serverPaged && (is_int($modulePage) || is_string($modulePage))) {
			$validatedPage = filter_var($modulePage, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
			if ($validatedPage !== false) {
				$pageNumber = min($validatedPage, intdiv(PHP_INT_MAX, 10));
			}
		}
		$firstPageSize = filter_var($pagingOptions['first_page_size'] ?? 10, FILTER_VALIDATE_INT,
			array('options'=>array('min_range'=>1,'max_range'=>10)));
		$firstPageSize = $firstPageSize === false ? 10 : $firstPageSize;
		$globalScope = $serverPaged && !empty($pagingOptions['global_scope']);
		$resultLimit = $serverPaged ? ($pageNumber === 1 ? $firstPageSize : 10) : 100;
		$pageOffset = $serverPaged && $pageNumber > 1 ? $firstPageSize + ($pageNumber - 2) * 10 : 0;
		$pageOffsetSql = $serverPaged ? ' OFFSET '.$pageOffset : '';
		$serverHasNext = false;
		$limitReached = false;
		$searchKey = is_scalar($searchKey) ? trim((string)$searchKey) : '';
		$recordOrder = is_string($recordOrder) ? strtoupper($recordOrder) : '';
		// The first projected column is the CRM ID. Its ordinal also works with
		// DISTINCT when a module projects its own base-table primary key instead of crmid.
		$candidateOrder = in_array($recordOrder, array('ASC', 'DESC'), true) ? ' ORDER BY 1 '.$recordOrder : '';
		if ($serverPaged && $candidateOrder === '') {
			// A stable unique order is required when requesting consecutive server pages.
			$candidateOrder = ' ORDER BY 1 ASC';
		}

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
				if ($globalScope) {
					$query = rtrim($query, ';').' AND berli_globalsearch_settings.turn_off = 1';
				}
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
					$queryLimit = $resultLimit + 1;
					$searchParams = array();

					// only search label fields if searchall isn't 1 and search isn't specified for certain module
					if (empty($searchAll) && (empty($moduleName) || $globalScope)) {
						try {
							// Apply record-sharing restrictions before LIMIT, also for label-only searches.
							// Otherwise private IDs could occupy every candidate place in a module.
							$queryGenerator = new QueryGenerator($iModuleName, $currentUserModel);
							$queryGenerator->setFields(array('id'));
							$searchQuery = preg_replace('/\ASELECT\s+/i', 'SELECT DISTINCT ', $queryGenerator->getQuery(), 1);
							$searchQuery .= ' AND (vtiger_crmentity.label LIKE ? OR vtiger_crmentity.crmid IN'
								.' (SELECT gscrmid FROM berli_globalsearch_data WHERE searchlabel LIKE ?))';
							$searchParams = array("%{$searchKey}%", "%{$searchKey}%");
							$searchRes = $adb->pquery($searchQuery.$candidateOrder.' LIMIT '.$queryLimit.$pageOffsetSql, $searchParams);
						} catch (Throwable $error) {
							error_log('Global search metadata failed for module '.$iModuleName.': '.$error->getMessage());
							$skippedModules[] = $iModuleName;
							continue;
						}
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
							$searchRes = $adb->pquery($searchQuery.$candidateOrder.' LIMIT '.$queryLimit.$pageOffsetSql, array());
						} catch (Throwable $error) {
							error_log('Global search metadata failed for module '.$iModuleName.': '.$error->getMessage());
							$skippedModules[] = $iModuleName;
							continue;
						}
					}
					if ($searchRes) {
						$candidateRows = 0;
						if ($includeCounts) {
							$countQueries[$iModuleName] = array('sql' => $searchQuery, 'params' => $searchParams);
						}
						while ($searchRow = $adb->getNextRow($searchRes, false)) {
							$candidateRows++;
							if ($serverPaged && $candidateRows > $resultLimit) {
								// The extra ID only detects another page; never hydrate it as a replacement.
								$serverHasNext = true;
								continue;
							}
							// we only got one field, id, so we don't have to lookup it's fieldname
							$crmId = $searchRow[0];
							// QueryGenerator joins can produce multiple rows for one CRM record.
							// Keep distinct records, not merely distinct display labels.
							if (isset($candidateModules[$iModuleName]['ids'][$crmId])
									|| !Users_Privileges_Model::isPermitted($iModuleName, 'DetailView', $crmId)) {
								continue;
							}
							$candidateModules[$iModuleName]['ids'][$crmId] = $crmId;
							$candidateModules[$iModuleName]['display_fields'] = $displayFields;
						}
						if ($includeCounts) {
							$countQueries[$iModuleName]['candidate_rows'] = $candidateRows;
						}
						$boundedModules[$iModuleName] = $candidateRows >= $queryLimit;
					}
				}
			}
		}
		$loaded = self::loadGlobalSearchCandidates($candidateModules, $resultLimit);
		$matchingRecords = $loaded['records'];
		$limitReached = $loaded['limit_reached'];
		if (!$serverPaged) {
			foreach ($matchingRecords as $matchedModule => $records) {
				$remaining = $loaded['remaining_counts'][$matchedModule];
				// Reuse bounded IDs only: no aggregate queries or extra record loads.
				// Failed loads were consumed by the loader and do not inflate the total.
				$modulePreviews[$matchedModule] = array(
					'total' => $boundedModules[$matchedModule] ? null : count($records) + $remaining,
					'has_more' => $remaining > 0,
					'may_have_more' => $boundedModules[$matchedModule]);
				if ($boundedModules[$matchedModule] && count($records) + $remaining > $resultLimit) {
					// Only claim 100+ after permission checks and known failed loads.
					$modulePreviews[$matchedModule]['more_than'] = $resultLimit;
				}
			}
		}
		if ($includeCounts) {
			$modulesToCount = $serverPaged ? array_fill_keys(array_keys($countQueries), array()) : $matchingRecords;
			foreach ($modulesToCount as $matchedModule => $records) {
				$records = $matchingRecords[$matchedModule] ?? array();
				$moduleCounts[$matchedModule] = null;
				try {
					$countQuery = $countQueries[$matchedModule];
					if ((!$serverPaged || $pageNumber === 1) && $countQuery['candidate_rows'] < $resultLimit + 1) {
						// All candidate IDs were returned; avoid a redundant aggregate query.
						$moduleCounts[$matchedModule] = count($candidateModules[$matchedModule]['ids'] ?? array());
						continue;
					}
					$countResult = $adb->pquery('SELECT COUNT(*) AS total FROM ('.$countQuery['sql']
						.') AS global_search_matches', $countQuery['params']);
					if (!$countResult) {
						throw new RuntimeException('Search count query failed');
					}
					$moduleCounts[$matchedModule] = max(count($records), (int)$adb->query_result($countResult, 0, 'total'));
				} catch (Throwable $error) {
					error_log('Global search count failed for module '.$matchedModule.': '.$error->getMessage());
					$countFailedModules[] = $matchedModule;
				}
			}
		}
		return array('records'=>$matchingRecords, 'skipped_modules'=>$skippedModules,
			'limit'=>$resultLimit, 'limit_reached'=>$serverPaged ? false : $limitReached, 'module_counts'=>$moduleCounts,
			'module_previews'=>$modulePreviews,
			'count_failed_modules'=>$countFailedModules, 'server_paged'=>$serverPaged, 'page'=>$pageNumber,
			'page_size'=>$serverPaged ? $resultLimit : 0, 'page_offset'=>$pageOffset,
			'first_page_size'=>$firstPageSize, 'has_next'=>$serverPaged && $serverHasNext);
	}

	/**
	 * Share the result budget across matching modules in configured order.
	 *
	 * One readable record is selected from each module per round. Modules with few
	 * matches release their remaining share to the others. Failed loads (for example,
	 * converted Leads) do not consume a result slot. The next candidate in that module
	 * is tried before moving on. Only selected records are loaded as full models.
	 *
	 * @param array $candidateModules Distinct permitted IDs and display fields by module.
	 * @param int $resultLimit Maximum total number of loaded results.
	 * @return array{records: array, limit_reached: bool, remaining_counts: array} Records and unconsumed IDs by module.
	 */
	protected static function loadGlobalSearchCandidates($candidateModules, $resultLimit) {
		$matchingRecords = array();
		$loadedCount = 0;
		$limitReached = false;
		do {
			$hasCandidates = false;
			foreach ($candidateModules as $moduleName => &$candidates) {
				if (empty($candidates['ids'])) {
					continue;
				}
				$hasCandidates = true;
				if ($loadedCount >= $resultLimit) {
					$limitReached = true;
					break 2;
				}
				while ($candidates['ids']) {
					$crmId = array_shift($candidates['ids']);
					try {
						$recordModel = Vtiger_Record_Model::getInstanceById($crmId, $moduleName);
					} catch (Exception $error) {
						continue;
					}
					$displayLabel = self::getSearchResultDisplayLabel($recordModel, $candidates['display_fields']);
					if ($displayLabel !== '') {
						$recordModel->set('label', $displayLabel);
					}
					$matchingRecords[$moduleName][$crmId] = $recordModel;
					$loadedCount++;
					break;
				}
			}
			unset($candidates);
		} while ($hasCandidates);
		unset($candidates);
		$remainingCounts = array();
		foreach ($candidateModules as $moduleName => $candidates) {
			$remainingCounts[$moduleName] = count($candidates['ids']);
		}
		return array('records' => $matchingRecords, 'limit_reached' => $limitReached,
			'remaining_counts' => $remainingCounts);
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
