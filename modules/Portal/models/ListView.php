<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

/**
 * Portal ListView Model Class
 */
class Portal_ListView_Model extends Vtiger_ListView_Model {
    
	/**
	 * Return portal records using the supported list-header sort fields.
	 * @param Vtiger_Paging_Model $pagingModel Current list pagination.
	 * @return array<int,Portal_Record_Model> Records keyed by portal ID.
	 * @throws AppException When a supplied sort field or direction is invalid.
	 */
	public function getListViewEntries($pagingModel):array {
        $db = PearDatabase::getInstance();
        $moduleModel = Vtiger_Module_Model::getInstance('Portal');
        
		$listQuery = $this->getQuery();

		$startIndex = $pagingModel->getStartIndex();
		$pageLimit = $pagingModel->getPageLimit();
        
        $orderBy = $this->get('orderby');
        $sortOrder = $this->get('sortorder');

        if($orderBy !== false && $orderBy !== null && $orderBy !== '') {
            // SQL identifiers cannot be bound as values; use only fixed portal columns.
            $sortColumns = array(
                'portalname' => 'vtiger_portal.portalname',
                'portalurl' => 'vtiger_portal.portalurl',
                'createdtime' => 'vtiger_portal.createdtime',
                'vtiger_portal.portalname' => 'vtiger_portal.portalname',
                'vtiger_portal.portalurl' => 'vtiger_portal.portalurl',
                'vtiger_portal.createdtime' => 'vtiger_portal.createdtime',
            );
            if (!is_string($orderBy) || !isset($sortColumns[$orderBy])) {
                throw new AppException('Invalid portal sort field.');
            }
            if ($sortOrder === false || $sortOrder === null || $sortOrder === '') {
                $sortOrder = 'ASC';
            } elseif (is_string($sortOrder)) {
                $sortOrder = strtoupper(trim($sortOrder));
            }
            if (!in_array($sortOrder, array('ASC', 'DESC'), true)) {
                throw new AppException('Invalid portal sort direction.');
            }
            $listQuery .= ' ORDER BY '.$sortColumns[$orderBy].' '.$sortOrder;
        }
		$listQuery .= " LIMIT $startIndex,".($pageLimit);
        
		$listResult = $db->pquery($listQuery, array());

        if($db->num_rows($listResult) === 0) {
            $listViewRecordModels = array();
            return $listViewRecordModels;
        }

		$listViewEntries = array();
        for($i = 0; $i < $db->num_rows($listResult); $i++) {
            $row = $db->fetch_row($listResult, $i);
            $listViewEntries[$row['portalid']] = array();
            $listViewEntries[$row['portalid']]['portalname'] = $row['portalname'];
            $listViewEntries[$row['portalid']]['portalurl'] = $row['portalurl'];
            $listViewEntries[$row['portalid']]['createdtime'] = Vtiger_Date_UIType::getDisplayDateValue($row['createdtime']);
        }
        $index = 0;
		foreach($listViewEntries as $recordId => $record) {
			$rawData = $db->query_result_rowdata($listResult, $index++);
			$record['id'] = $recordId;
			$listViewRecordModels[$recordId] = $moduleModel->getRecordFromArray($record, $rawData);
		}
        
        return $listViewRecordModels;
    }
    
    public function getQuery() {
        $query = 'SELECT portalid, portalname, portalurl, createdtime FROM vtiger_portal';
        $searchValue = $this->getForSql('search_value');
        if(!empty($searchValue))
            $query .= " WHERE portalname LIKE '".$searchValue."%'";
        
        return $query;
    }

    public function calculatePageRange($record, $pagingModel) {
        $pageLimit = $pagingModel->getPageLimit();
        $page = $pagingModel->get('page');
        
        $startSequence = ($page - 1) * $pageLimit + 1;
        $endSequence = $startSequence + count($record) - 1;
        $recordCount = Portal_ListView_Model::getRecordCount();
        
        $pageCount = intval($recordCount / $pageLimit);
        if(($recordCount % $pageLimit) != 0)
            $pageCount++;
        if($pageCount == 0)
            $pageCount = 1;
        if($page < $pageCount)
            $nextPageExists = true;
        else
            $nextPageExists = false;
        
        $result = array(
            'startSequence' => $startSequence,
            'endSequence' => $endSequence,
            'recordCount' => $recordCount,
            'pageCount' => $pageCount,
            'nextPageExists' => $nextPageExists,
            'pageLimit' => $pageLimit
        );
        
        return $result;
    }
    
    public function getRecordCount() {
        $db = PearDatabase::getInstance();
        $listQuery = $this->getQuery();
        $queryParts = explode('FROM', $listQuery);
        $query = 'SELECT COUNT(*) AS count FROM '.$queryParts[1];
        $result = $db->pquery($query, array());
        
        return $db->query_result($result, 0, 'count');
    }
}
