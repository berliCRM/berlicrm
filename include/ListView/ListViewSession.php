<?php
/*********************************************************************************
** The contents of this file are subject to the vtiger CRM Public License Version 1.0
* ("License"); You may not use this file except in compliance with the License
* The Original Code is:  vtiger CRM Open Source
* The Initial Developer of the Original Code is vtiger.
* Portions created by vtiger are Copyright (C) vtiger.
* All Rights Reserved.
*
********************************************************************************/

require_once('include/logging.php');
require_once('modules/CustomView/CustomView.php');
require_once('vtlib/Vtiger/Utils.php');

/** Manage list-view session state and buffered previous/next record navigation. */
class ListViewSession {

	var $module = null;
	var $viewname = null;
	var $start = null;
	var $sorder = null;
	var $sortby = null;
	var $page_view = null;

	/** Initialize the list state for the active CRM module. */
	function __construct() {
		global $currentModule;

		$this->module = $currentModule;
		$this->sortby = 'ASC';
		$this->start =1;
	}

	/**
	 * Read a positive page number from the list-view session, defaulting invalid values to one.
	 * @param string $currentModule CRM module name.
	 * @param int|string $viewId Custom-view identifier.
	 * @return int Positive, validated page number.
	 */
	public static function getCurrentPage($currentModule,$viewId){
		$page = Vtiger_Utils::validateInteger($_SESSION['lvs'][$currentModule][$viewId]['start'] ?? 1, 1);
		return $page === false ? 1 : $page;
	}

	/**
	 * Read the legacy request's start page without accepting arbitrary SQL or fractional values.
	 * @return int Positive page number, or one when the request value is invalid or missing.
	 */
	public static function getRequestStartPage(){
		$start = Vtiger_Utils::validateInteger($_REQUEST['start'] ?? 1, 1);
		return $start === false ? 1 : $start;
	}

	/**
	 * Resolve a document sort key through registered CRM fields, including custom fields.
	 * @param mixed $orderBy Field name, column name, or matching table-qualified column.
	 * @param mixed $sortOrder ASC/DESC, defaulting an omitted direction to ASC.
	 * @return string Trusted, qualified SQL column followed by the normalized direction.
	 * @throws AppException When the field, table qualification or direction is invalid.
	 */
	private static function getDocumentNavigationOrder($orderBy, $sortOrder) {
		if (!is_string($orderBy) || Vtiger_Util_Helper::validateStringForSql($orderBy) === false) {
			throw new AppException('Invalid document navigation sort field.');
		}
		$parts = explode('.', $orderBy);
		if (count($parts) > 2) {
			throw new AppException('Invalid document navigation sort field.');
		}
		$column = end($parts);
		$moduleModel = Vtiger_Module_Model::getInstance('Documents');
		$columnFields = $moduleModel->getColumnFieldMapping();
		$field = $moduleModel->getField($columnFields[$column] ?? $column);
		if (!$field) {
			throw new AppException('Invalid document navigation sort field.');
		}
		$table = $field->get('table');
		$column = $field->get('column');
		if ((count($parts) === 2 && $parts[0] !== $table)
			|| !Vtiger_Util_Helper::validateStringForSql($table)
			|| !Vtiger_Util_Helper::validateStringForSql($column)) {
			throw new AppException('Invalid document navigation sort field.');
		}
		if ($sortOrder === false || $sortOrder === null || $sortOrder === '') {
			$sortOrder = 'ASC';
		} elseif (is_string($sortOrder)) {
			$sortOrder = strtoupper(trim($sortOrder));
		}
		if (!in_array($sortOrder, array('ASC', 'DESC'), true)) {
			throw new AppException('Invalid document navigation sort direction.');
		}
		return $table.'.'.$column.' '.$sortOrder;
	}

	/**
	 * Reuse or rebuild buffered navigation from the server-generated cached list query.
	 * Document navigation is restricted to the current document's folder. Existing list
	 * filters are retained; sort overrides and paging values are checked before SQL execution.
	 * @param int|string $currentRecordId Record currently displayed in the detail view.
	 * @return array<int,array<int,int|string>> Page numbers mapped to record IDs; may be empty.
	 * @throws AppException When folder, sorting or pagination values are invalid or overflow.
	 */
	public static function getListViewNavigation($currentRecordId){
		global $currentModule,$current_user,$adb,$list_max_entries_per_page;
		$reUseData = false;
		$recordNavigationInfo = array();
		$displayBufferRecordCount = 10;
		$bufferRecordCount = 15;
		if($currentModule == 'Documents'){
			$sql = "select folderid from vtiger_notes where notesid=?";
			$params = array($currentRecordId);
			$result = $adb->pquery($sql,$params);
			$folderId = Vtiger_Utils::validateInteger($adb->query_result($result,0,'folderid'), 0);
			if ($folderId === false) {
				throw new AppException('Invalid document navigation folder.');
			}
		}
		$cv = new CustomView();
		$viewId = $cv->getViewId($currentModule);
		if(!empty($_SESSION[$currentModule.'_DetailView_Navigation'.$viewId])){
			$recordNavigationInfo = json_decode($_SESSION[$currentModule.'_DetailView_Navigation'.$viewId], true);
			$pageNumber =0;
			if(count($recordNavigationInfo) == 1){
				foreach ($recordNavigationInfo as $recordIdList) {
					if(in_array($currentRecordId,$recordIdList)){
						$reUseData = true;
					}
				}
			}else{
				$recordList = array();
				$recordPageMapping = array();
				foreach ($recordNavigationInfo as $start=>$recordIdList){
					foreach ($recordIdList as $index=>$recordId) {
						$recordList[] = $recordId;
						$recordPageMapping[$recordId] = $start;
						if($recordId == $currentRecordId){
							$searchKey = count($recordList)-1;
							$_REQUEST['start'] = $start;
						}
					}
				}
				if($searchKey > $displayBufferRecordCount -1 && $searchKey < count($recordList)-$displayBufferRecordCount){
					$reUseData= true;
				}
			}
		}

		$list_query = $_SESSION[$currentModule.'_listquery'];

		if($reUseData === false && !empty($list_query)){
			$recordNavigationInfo = array();
			$pageSize = Vtiger_Utils::validateInteger($list_max_entries_per_page, 1, PHP_INT_MAX - $bufferRecordCount);
			if ($pageSize === false) {
				throw new AppException('Invalid list navigation page size.');
			}
			if(!empty($_REQUEST['start'])){
				$start = ListViewSession::getRequestStartPage();
			}else{
				$start = ListViewSession::getCurrentPage($currentModule,$viewId);
			}
			$start = Vtiger_Utils::validateInteger($start, 1, intdiv(PHP_INT_MAX - $bufferRecordCount, $pageSize));
			if ($start === false) {
				throw new AppException('Invalid list navigation page.');
			}
			$startRecord = (($start - 1) * $pageSize) - $bufferRecordCount;
			if($startRecord < 0){
				$startRecord = 0;
			}

			$instance = CRMEntity::getInstance($currentModule);
			$instance->getNonAdminAccessControlQuery($currentModule, $current_user);
			vtlib_setup_modulevars($currentModule, $instance);
			$queryParams = array();
            // carry folderid into document detail view (for prev/next navigation), inserting folderid into where conditions
			if($currentModule=='Documents' && !empty($folderId)){
                $orderpos = stripos($list_query," order by ");
                $default_orderby = substr($list_query,$orderpos+10); // strlen(" order by ") = 10
                $wherepos = stripos($list_query," where "); ; // strlen(" where ") = 7
                $list_query = substr($list_query,0,$wherepos+7)." vtiger_notes.folderid=? AND ".substr($list_query,$wherepos+7,$orderpos-$wherepos-7);
				$queryParams[] = $folderId;
				$order_by = $instance->getOrderByForFolder($folderId);
				$sorder = $instance->getSortOrderForFolder($folderId);
				if(!empty($order_by)) {
				    $list_query .= ' ORDER BY '.self::getDocumentNavigationOrder($order_by, $sorder);
				}
                else {
                    $list_query .= ' ORDER BY '.$default_orderby.'';
                }
			}
			if($start !=1){
				$recordCount = ($pageSize * $start + $bufferRecordCount);
			}else{
				$recordCount = ($pageSize+ $bufferRecordCount);
			}
			if( $adb->dbType == "pgsql"){
				$list_query .= " OFFSET $startRecord LIMIT $recordCount";
			}else{
				$list_query .= " LIMIT $startRecord, $recordCount";
			}

			$resultAllCRMIDlist_query=$adb->pquery($list_query,$queryParams);
			$navigationRecordList = array();
			while($forAllCRMID = $adb->fetch_array($resultAllCRMIDlist_query)) {
				$navigationRecordList[] = $forAllCRMID[$instance->table_index];
			}

			$pageCount = 0;
			$current = $start;
			if($start ==1){
				$firstPageRecordCount = $pageSize;
			}else{
				$firstPageRecordCount = $bufferRecordCount;
				$current -=1;
			}

			$searchKey = array_search($currentRecordId,$navigationRecordList);
			$recordNavigationInfo = array();
			if($searchKey !== false){
				foreach ($navigationRecordList as $index => $recordId) {
					if(!is_array($recordNavigationInfo[$current])){
						$recordNavigationInfo[$current] = array();
					}
					if($index == $firstPageRecordCount  || $index == ($firstPageRecordCount+$pageCount * $pageSize)){
						$current++;
						$pageCount++;
					}
					$recordNavigationInfo[$current][] = $recordId;
				}
			}
			$_SESSION[$currentModule.'_DetailView_Navigation'.$viewId] =
				json_encode($recordNavigationInfo,true);
		}
		return $recordNavigationInfo;
	}

	/**
	 * Resolve a requested/session page, including the legacy "last" page option.
	 * @param string $currentModule CRM module name.
	 * @param string $query Trusted list query used to count records for the last page.
	 * @param int|string $viewid Custom-view identifier.
	 * @param bool $queryMode Skip updating the list-view session when true.
	 * @return int Positive, validated page number.
	 * @throws AppException When the page size required for a last-page calculation is invalid.
	 */
	function getRequestCurrentPage($currentModule, $query, $viewid, $queryMode = false) {
		global $list_max_entries_per_page, $adb;
		$start = 1;
		if(isset($_REQUEST['query']) && $_REQUEST['query'] == 'true'&& ($_REQUEST['start'] ?? '')!="last"){
			return ListViewSession::getRequestStartPage();
		}
		if(!empty($_REQUEST['start'])){
			$start = $_REQUEST['start'];
			if($start == 'last'){
				$pageSize = Vtiger_Utils::validateInteger($list_max_entries_per_page, 1);
				if ($pageSize === false) {
					throw new AppException('Invalid list navigation page size.');
				}
				$count_result = $adb->query(Vtiger_Functions::mkCountQuery( $query));
				$noofrows = Vtiger_Utils::validateInteger($adb->query_result($count_result,0,"count"), 0);
				if($noofrows > 0){
					$start = intdiv($noofrows - 1, $pageSize) + 1;
				}
			}
			$start = Vtiger_Utils::validateInteger($start, 1);
			if ($start === false) {
				$start = 1;
			}
		}else if(!empty($_SESSION['lvs'][$currentModule][$viewid]['start'])){
			$start = self::getCurrentPage($currentModule, $viewid);
		}
		if(!$queryMode) {
			$_SESSION['lvs'][$currentModule][$viewid]['start'] = intval($start);
		}
		return $start;
	}

	/**
	 * Store the trusted list query and invalidate navigation when that query changes.
	 * @param string $currentModule CRM module name.
	 * @param string $query Server-generated list SQL.
	 * @param int|string $viewid Custom-view identifier.
	 * @return void
	 */
	public static function setSessionQuery($currentModule,$query,$viewid){
		if(isset($_SESSION[$currentModule.'_listquery'])){
			if($_SESSION[$currentModule.'_listquery'] != $query){
				unset($_SESSION[$currentModule.'_DetailView_Navigation'.$viewid]);
			}
		}
		$_SESSION[$currentModule.'_listquery'] = $query;
	}

	/**
	 * Compare the requested view with the module's current session view.
	 * @param string $currentModule CRM module name.
	 * @return bool Whether a different view is requested or no session view exists.
	 */
	function hasViewChanged($currentModule) {
		if(empty($_SESSION['lvs'][$currentModule]['viewname'])) return true;
		if(empty($_REQUEST['viewname'])) return false;
		if($_REQUEST['viewname'] != $_SESSION['lvs'][$currentModule]['viewname']) return true;
		return false;
	}

	/**
	 * Function that sets the module filter in session
	 * @param string $module CRM module name.
	 * @param int|string $viewId Custom-view identifier.
	 * @return void
	 */
	public static function setCurrentView($module, $viewId) {
		$_SESSION['lvs'][$module]['viewname'] = $viewId;
	}

	/**
	 * Function that reads current module filter
	 * @param string $module CRM module name.
	 * @return int|string|null Custom-view identifier, or null when no view is stored.
	 */
	public static function getCurrentView($module) {
		if(!empty($_SESSION['lvs'][$module]['viewname'])) {
			return $_SESSION['lvs'][$module]['viewname'];
		}
	}
}
?>
