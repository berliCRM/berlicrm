<?php
/**
 * Builds the permitted deleted-record list and its paging data.
 * @package RecycleBin
 */
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

require_once __DIR__.'/Search.php';
/**
 * Native list permissions, parameterized filters and matching bulk selections.
 *
 * @package RecycleBin
 */
class RecycleBin_ListView_Model extends Vtiger_ListView_Model {
    /** @var array<string,array{0:string,1:array<int,int|string>}> Request-local SQL projections. */
    private $searchQueries=array();
    /**
     * Create a native All-view list model for an authorized recycle-bin source module.
     *
     * Readable deletion metadata is included in the projection. No query or
     * permission state is shared between requests.
     *
     * @param string $moduleName RecycleBin entry point retained for native API compatibility.
     * @param string $sourceModule Required entity module whose deleted records are listed.
     * @return self Configured list model.
     * @throws AppException If the current user or selection is not permitted.
     */
    public static function getInstance($moduleName,$sourceModule='') {
        $source=RecycleBin_Search_Model::assertAccess($sourceModule);
        if ($sourceModule==='') { RecycleBin_Search_Model::denied(); }
        $db=PearDatabase::getInstance(); $currentUser=vglobal('current_user');
        $instance=new self();
        $generator=new QueryGenerator($sourceModule,$currentUser);
        $view=CustomView_Record_Model::getAllFilterByModule($sourceModule);
        if (!$view) { RecycleBin_Search_Model::denied(); }
        $generator->initForCustomViewById($view->getId());
        $fields=$generator->getFields();
        foreach (array('modifiedtime','modifiedby') as $field) {
            if (RecycleBin_Search_Model::readable($source,$field)) { $fields[]=$field; }
        }
        $generator->setFields(array_values(array_unique($fields)));
        return $instance->set('module',$source)->set('query_generator',$generator)
            ->set('listview_controller',new ListViewController($db,$currentUser,$generator));
    }
    /**
     * Apply validated request filters and discard cached SQL projections.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return $this
     * @throws AppException If a filter or selection has an invalid value.
     */
    public function withSearch(Vtiger_Request $request) {
        $this->set('rb_filters',RecycleBin_Search_Model::filters($request)); $this->searchQueries=array(); return $this;
    }
    /**
     * Return applied filters, or unrestricted defaults before configuration.
     *
     * @return array{rb_query:string,rb_from:string,rb_to:string,rb_actor:string} Normalized filters.
     */
    public function getSearchFilters() {
        return $this->get('rb_filters') ?: array('rb_query'=>'','rb_from'=>'','rb_to'=>'','rb_actor'=>'');
    }
    /**
     * Cache either the record or ID projection for this model instance.
     *
     * @param bool $idsOnly Whether to select distinct CRM IDs.
     * @return array{0:string,1:array<int,int|string>} SQL and its ordered bound parameters.
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If the native query cannot be transformed safely.
     */
    private function queryData($idsOnly=false) {
        $key=$idsOnly?'ids':'records';
        if (!isset($this->searchQueries[$key])) {
            $generator=clone $this->get('query_generator');
            $this->searchQueries[$key]=RecycleBin_Search_Model::query($generator,$this->getModule(),$this->getSearchFilters(),$idsOnly);
        }
        return $this->searchQueries[$key];
    }
    /**
     * Return the filtered native list query without ordering or pagination.
     *
     * @return string SQL containing placeholders; queryData() owns the corresponding parameters.
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If a safe query cannot be built.
     */
    public function getQuery() { return $this->queryData()[0]; }
    /**
     * Load one bounded, ordered page through the native list-row formatter.
     *
     * An extra row detects continuation. Sorting is limited to displayed fields;
     * otherwise deletion time, or CRM ID for a hidden timestamp, is used.
     *
     * @param Vtiger_Paging_Model $pagingModel Native page settings updated with the result range.
     * @return array<int,Vtiger_Record_Model> Readable deleted-record models keyed by CRM ID.
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If query generation or the database read fails.
     */
    public function getListViewEntries($pagingModel) {
        $db=PearDatabase::getInstance(); $module=$this->getModule(); $name=$module->getName();
        $generator=$this->get('query_generator');
        $order=RecycleBin_Search_Model::readable($module,'modifiedtime')?'vtiger_crmentity.modifiedtime':'vtiger_crmentity.crmid'; $sort='DESC';
        $column=$this->get('orderby'); $headers=$this->getListViewHeaders();
        foreach ($headers as $fieldName=>$field) {
            if ($column!=='' && $column===$field->get('column')) {
                $candidate=$generator->getSQLColumn($fieldName);
                if (preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\.[A-Za-z_][A-Za-z0-9_]*\z/D',$candidate)) {
                    $order=$candidate; $sort=$this->get('sortorder')==='ASC'?'ASC':'DESC';
                }
                break;
            }
        }
        list($query,$params)=$this->queryData();
        $limit=max(1,min(1000,(int)$pagingModel->getPageLimit()));
        $offset=max(0,(int)$pagingModel->getStartIndex());
        $query.=' ORDER BY '.$order.' '.$sort.', vtiger_crmentity.crmid '.$sort.' LIMIT '.$offset.','.($limit+1);
        $result=$db->pquery($query,$params);
        if (!$result) { throw new RuntimeException('Cannot search deleted records.'); }
        $entries=$this->get('listview_controller')->getListViewRecords(CRMEntity::getInstance($name),$name,$result);
        $more=$db->num_rows($result)>$limit;
        if ($more) { array_pop($entries); }
        $pagingModel->calculatePageRange($entries); $pagingModel->set('nextPageExists',$more);
        $models=array(); $index=0;
        foreach ($entries as $id=>$record) {
            $raw=$db->query_result_rowdata($result,$index++); $record['id']=$id;
            $models[$id]=$module->getRecordFromArray($record,$raw);
        }
        return $models;
    }
    /**
     * Return native list headers with deletion-specific labels on cloned field models.
     *
     * @return array<string,Vtiger_Field_Model> Headers keyed by technical field name.
     */
    public function getListViewHeaders() {
        $headers=parent::getListViewHeaders();
        foreach (array('modifiedby'=>'LBL_DELETEDBY','modifiedtime'=>'LBL_RB_DELETED_AT') as $name=>$label) {
            if (isset($headers[$name])) { $headers[$name]=clone $headers[$name]; $headers[$name]->set('label',vtranslate($label,'RecycleBin')); }
        }
        return $headers;
    }
    /**
     * Count distinct IDs using the same filtered permission query as the list.
     *
     * @return int Number of matching readable deleted records.
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If query generation or the count query fails.
     */
    public function getListViewCount() {
        list($query,$params)=$this->queryData(true);
        $db=PearDatabase::getInstance();
        $result=$db->pquery('SELECT COUNT(*) AS count FROM ('.$query.') recyclebin_matches',$params);
        if (!$result) { throw new RuntimeException('Cannot count deleted records.'); }
        return (int)$db->query_result($result,0,'count');
    }
    /**
     * Resolve explicit IDs or all matching pages against the applied filters and permissions.
     *
     * Explicit IDs outside the permitted deleted-record result are rejected.
     * Exclusions apply to both selection forms. The all-records path can return
     * more than one page; the action processes those IDs in batches.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return int[] Authorized matching IDs after exclusions.
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If selection validation cannot query the database.
     */
    public function selectedIds(Vtiger_Request $request) {
        $selected=$request->get('selected_ids'); $all=$selected==='all';
        $ids=$all ? array() : RecycleBin_Search_Model::ids($selected);
        if (!$all && !$ids) { return array(); }
        $excluded=RecycleBin_Search_Model::ids($request->get('excluded_ids',array()));
        list($query,$params)=$this->queryData(true);
        if (!$all) { $query.=' AND vtiger_crmentity.crmid IN ('.implode(',',array_fill(0,count($ids),'?')).')'; $params=array_merge($params,$ids); }
        $db=PearDatabase::getInstance(); $result=$db->pquery($query,$params);
        if (!$result) { throw new RuntimeException('Cannot validate recycle-bin selection.'); }
        $found=array();
        while ($row=$db->fetchByAssoc($result,-1,false)) { $found[(int)$row['crmid']]=(int)$row['crmid']; }
        if (!$all && count($found)!==count($ids)) { RecycleBin_Search_Model::denied(); }
        return array_values(array_diff($found,$excluded));
    }
}
