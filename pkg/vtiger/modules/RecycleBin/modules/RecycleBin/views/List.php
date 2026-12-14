<?php
/**
 * Renders the recycle-bin list with signatures compatible with the Core view hierarchy.
 * @package RecycleBin
 */
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

require_once __DIR__.'/../models/ListView.php';
/**
 * Render native recycle-bin pages and filtered count responses.
 *
 * @package RecycleBin
 */
class RecycleBin_List_View extends Vtiger_Index_View {

	/** @var array|false Cached list headers. */
	protected $listViewHeaders = false;
	/** @var array|false Cached deleted-record entries. */
	protected $listViewEntries = false;
	/** @var int|false Cached deleted-record count. */
	protected $listViewCount = false;

    /**
     * Require current-user access to the active RecycleBin module.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return bool True when authorized.
     * @throws AppException If the current user or selection is not permitted.
     */
    function checkPermission(Vtiger_Request $request) {
        RecycleBin_Search_Model::assertAccess(); return true;
    }

    /**
     * Prepare the native list shell and its initial filtered contents.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @param bool $display Whether to render the preprocessing template.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If list query construction or reading fails.
     */
	public function preProcess(Vtiger_Request $request, bool $display = true): void {
		parent::preProcess($request, false);
		$viewer = $this->getViewer ($request);
		$moduleName = $request->getModule();
		
		$moduleModel = RecycleBin_Module_Model::getInstance($moduleName);
		
		$linkParams = array('MODULE'=>$moduleName, 'ACTION'=>$request->get('view'));
		
		$quickLinkModels = $moduleModel->getSideBarLinks($linkParams);
		
		$viewer->assign('QUICK_LINKS', $quickLinkModels);
		$this->initializeListViewContents($request, $viewer);
		
		if($display) {
			$this->preProcessDisplay($request);
		}
	}

    /**
     * Select the native list shell template.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return string Native Smarty template name.
     */
	protected function preProcessTplName(Vtiger_Request $request): string {
		return 'ListViewPreProcess.tpl';
	}

    /**
     * Render the filtered recycle-bin list and search form.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If list query construction or reading fails.
     */
	function process (Vtiger_Request $request) {
		$viewer = $this->getViewer ($request);
		$moduleName = $request->getModule();
		$moduleModel = Vtiger_Module_Model::getInstance($moduleName);

		$this->initializeListViewContents($request, $viewer);
		
		$viewer->assign('MODULE_MODEL', $moduleModel);
		$viewer->assign('CURRENT_USER_MODEL', Users_Record_Model::getCurrentUserModel());
		
		$viewer->view('ListViewContents.tpl', $moduleName);
	}

    /**
     * Close the native list shell and run parent footer processing.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     */
    public function postProcess(Vtiger_Request $request): void {
        $viewer = $this->getViewer ($request);
		$moduleName = $request->getModule();

		$viewer->view('ListViewPostProcess.tpl', $moduleName);
		parent::postProcess($request);
    }

    /**
     * Assign filtered rows, paging, readable filter controls and permitted actions.
     *
     * Page and sorting inputs are normalized. Actor choices use the native
     * accessible-user list; an unavailable retained actor name is represented by ID.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @param Vtiger_Viewer $viewer Viewer receiving the list and search variables.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If list query construction or reading fails.
     */
    public function initializeListViewContents(Vtiger_Request $request, Vtiger_Viewer $viewer) {
        $this->checkPermission($request);
        $moduleModel=RecycleBin_Module_Model::getInstance('RecycleBin');
        $modules=$moduleModel->getAllModuleList();
        $model=$modules ? $this->searchModel($request) : null;
        $source=$model ? $model->getModule()->getName() : '';
        $page=$request->get('page','1');
        if ((!is_string($page) && !is_int($page)) || !preg_match('/\A[1-9][0-9]{0,6}\z/D',(string)$page)) { $page=1; }
        $paging=new Vtiger_Paging_Model(); $paging->set('page',(int)$page);
        $order=$request->get('orderby',''); $sort=$request->get('sortorder')==='ASC'?'ASC':'DESC';
        if (!is_string($order) || !preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D',$order)) { $order=''; }
        if ($model) { $model->set('orderby',$order)->set('sortorder',$sort); }
        if ($this->listViewHeaders===false) { $this->listViewHeaders=$model ? $model->getListViewHeaders() : array(); }
        if ($this->listViewEntries===false) { $this->listViewEntries=$model ? $model->getListViewEntries($paging) : array(); }
        $filters=RecycleBin_Search_Model::filters($request); $actors=array();
        $dateAllowed=$model && RecycleBin_Search_Model::readable($model->getModule(),'modifiedtime');
        $actorAllowed=$model && RecycleBin_Search_Model::readable($model->getModule(),'modifiedby');
        $canRestore=$model && $model->getModule()->isPermitted('Delete');
        if ($actorAllowed) { $actors=Users_Record_Model::getCurrentUserModel()->getAccessibleUsersForModule($source); }
        if ($filters['rb_actor']!=='' && !isset($actors[$filters['rb_actor']])) { $actors[$filters['rb_actor']]='#'.$filters['rb_actor']; }
        $values=array(
            'MODULE'=>'RecycleBin','MODULE_NAME'=>'RecycleBin','MODULE_MODEL'=>$moduleModel,
            'CURRENT_USER_MODEL'=>Users_Record_Model::getCurrentUserModel(),
            'LISTVIEW_LINKS'=>$moduleModel->getListViewLinks(),
            'LISTVIEW_MASSACTIONS'=>$canRestore?$moduleModel->getListViewMassActions():array(),
            'PAGING_MODEL'=>$paging,'PAGE_NUMBER'=>(int)$page,'ORDER_BY'=>$order,'SORT_ORDER'=>$sort,
            'NEXT_SORT_ORDER'=>$sort==='ASC'?'DESC':'ASC','SORT_IMAGE'=>$sort==='ASC'?'icon-chevron-down':'icon-chevron-up',
            'COLUMN_NAME'=>$order,'LISTVIEW_ENTRIES_COUNT'=>count($this->listViewEntries),
            'LISTVIEW_HEADERS'=>$this->listViewHeaders,'LISTVIEW_ENTRIES'=>$this->listViewEntries,
            'MODULE_LIST'=>$modules,'SOURCE_MODULE'=>$source,
            'DELETED_RECORDS_TOTAL_COUNT'=>$moduleModel->hasDeletedRecords()?1:0,
            'IS_MODULE_DELETABLE'=>$canRestore,
            'LISTVIEW_COUNT'=>'','RB_FILTERS'=>$filters,
            'RB_FILTERS_JSON'=>json_encode($filters,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE),
            'RB_ACTORS'=>$actors,'RB_DATE_ALLOWED'=>$dateAllowed,'RB_ACTOR_ALLOWED'=>$actorAllowed
        );
        foreach ($values as $key=>$value) { $viewer->assign($key,$value); }
        if (PerformancePrefs::getBoolean('LISTVIEW_COMPUTE_PAGE_COUNT',false)) {
            if ($this->listViewCount===false) { $this->listViewCount=$model ? $model->getListViewCount() : 0; }
            $viewer->assign('LISTVIEW_COUNT',$this->listViewCount);
            $viewer->assign('PAGE_COUNT',max(1,ceil($this->listViewCount/max(1,$paging->getPageLimit()))));
        }
    }
    /**
     * Resolve an authorized source module and apply the request's validated filters.
     *
     * An omitted source selects the first available module; an explicit
     * unsupported or inaccessible source is rejected.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return RecycleBin_ListView_Model Configured source list model.
     * @throws AppException If the current user or selection is not permitted.
     */
    protected function searchModel(Vtiger_Request $request) {
        $source=$request->get('sourceModule','');
        if ($source==='') {
            $modules=(new RecycleBin_Module_Model())->getAllModuleList();
            if (!$modules) { RecycleBin_Search_Model::denied(); }
            $first=reset($modules); $source=$first->getName();
        }
        return RecycleBin_ListView_Model::getInstance('RecycleBin',$source)->withSearch($request);
    }
    /**
     * Include the scoped search-form stylesheet alongside inherited styles.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return Vtiger_CssScript_Model[] Styles keyed by their native resource names.
     */
    public function getHeaderCss(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderCss($request),$this->checkAndConvertCssStyles(array('~/layouts/vlayout/modules/RecycleBin/resources/List.css')));
    }

    /**
     * Include the native list controller and RecycleBin search/action script.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return Vtiger_JsScript_Model[] Scripts keyed by their native resource names.
     */
	function getHeaderScripts(Vtiger_Request $request): array {
		$headerScriptInstances = parent::getHeaderScripts($request);
		$moduleName = $request->getModule();

		$jsFileNames = array(
			'modules.Vtiger.resources.List',
			"modules.$moduleName.resources.List",
			'modules.CustomView.resources.CustomView',
			"modules.$moduleName.resources.CustomView",
			"modules.Emails.resources.MassEdit",
			"modules.Vtiger.resources.CkEditor"
		);

		$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
		$headerScriptInstances = array_merge($headerScriptInstances, $jsScriptInstances);
		return $headerScriptInstances;
	}
	
    /**
     * Emit the page count and record count for the current permitted search.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If the filtered count query fails.
     */
    function getPageCount(Vtiger_Request $request) {
        $this->checkPermission($request);
        $count=$this->searchModel($request)->getListViewCount(); $paging=new Vtiger_Paging_Model();
        $response=new Vtiger_Response();
        $response->setResult(array('page'=>max(1,ceil($count/max(1,$paging->getPageLimit()))),'numberOfRecords'=>$count)); $response->emit();
    }

    /**
     * Emit the filtered readable-record count used by all-page selection.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If the filtered count query fails.
     */
    function getRecordsCount(Vtiger_Request $request) {
        $this->checkPermission($request);
        $count=$this->searchModel($request)->getListViewCount();
        $response=new Vtiger_Response(); $response->setEmitType(Vtiger_Response::$EMIT_JSON);
        $response->setResult(array('module'=>'RecycleBin','count'=>$count)); $response->emit();
    }
}
