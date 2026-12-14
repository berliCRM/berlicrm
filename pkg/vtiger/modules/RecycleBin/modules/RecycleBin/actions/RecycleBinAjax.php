<?php
/**
 * Provides the native recycle-bin restore and permanent deletion actions.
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

require_once __DIR__.'/../models/Search.php';
require_once __DIR__.'/../models/ListView.php';
/**
 * Authenticated restore/permanent-delete endpoint using validated filtered selections.
 *
 * @package RecycleBin
 */
class RecycleBin_RecycleBinAjax_Action extends Vtiger_Mass_Action {
    /**
     * Register only restore, selected permanent deletion and global emptying.
     *
     * @return void
     */
    public function __construct() {
        parent::__construct();
        foreach (array('restoreRecords','emptyRecycleBin','deleteRecords') as $method) { $this->exposeMethod($method); }
    }
    /**
     * Authorize the requested mode and its source-module operation.
     *
     * Permanent deletion and emptying require administrator access. Restoration
     * retains the native source-module Delete permission requirement.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return bool True when authorized.
     * @throws AppException If the current user or selection is not permitted.
     */
    public function checkPermission(Vtiger_Request $request) {
        $mode=$request->get('mode');
        if (!in_array($mode,array('restoreRecords','emptyRecycleBin','deleteRecords'),true)) { RecycleBin_Search_Model::denied(); }
        if ($mode==='emptyRecycleBin' || $mode==='deleteRecords') { RecycleBin_Search_Model::assertAdmin(); }
        if ($mode!=='emptyRecycleBin') {
            $source=RecycleBin_Search_Model::assertAccess($request->get('sourceModule'));
            if (!Users_Privileges_Model::getCurrentUserPrivilegesModel()->hasModuleActionPermission($source->getId(),'Delete')) { RecycleBin_Search_Model::denied(); }
        }
        return true;
    }
    /**
     * Keep native mass-action preprocessing empty for this JSON endpoint.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     */
    public function preProcess(Vtiger_Request $request): void {}
    /**
     * Keep native mass-action postprocessing empty for this JSON endpoint.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     */
    public function postProcess(Vtiger_Request $request): void {}
    /**
     * Check permissions and native write/CSRF access before dispatching an exposed operation.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     */
    public function process(Vtiger_Request $request) {
        $this->checkPermission($request);
        if (!$request->validateWriteAccess()) { RecycleBin_Search_Model::denied(); }
        $this->invokeExposedMethod($request->get('mode'),$request);
    }
    /**
     * Resolve selection IDs through the source module's filtered permission query.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return int[] Validated selected IDs after exclusions.
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If query generation or selection validation fails.
     */
    private function selected(Vtiger_Request $request) {
        return RecycleBin_ListView_Model::getInstance('RecycleBin',$request->get('sourceModule'))->withSearch($request)->selectedIds($request);
    }
    /**
     * Restore validated matching records in batches of at most 500 IDs.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If selection validation fails.
     */
    public function restoreRecords(Vtiger_Request $request) {
        $this->checkPermission($request);
        $ids=$this->selected($request); $model=new RecycleBin_Module_Model();
        foreach (array_chunk($ids,500) as $chunk) { $model->restore($request->get('sourceModule'),$chunk); }
        $this->success();
    }
    /**
     * Empty the entire recycle bin as an administrator, regardless of search filters.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     */
    public function emptyRecycleBin(Vtiger_Request $request) {
        RecycleBin_Search_Model::assertAdmin();
        (new RecycleBin_Module_Model())->emptyRecycleBin(); $this->success();
    }
    /**
     * Permanently remove validated matching records in batches of at most 500 IDs.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If selection validation fails.
     */
    public function deleteRecords(Vtiger_Request $request) {
        $this->checkPermission($request);
        $ids=$this->selected($request); $model=new RecycleBin_Module_Model();
        foreach (array_chunk($ids,500) as $chunk) { $model->deleteRecords($chunk); }
        $this->success();
    }
    /**
     * Emit the legacy JSON success payload after an operation completes.
     *
     * @return void
     */
    private function success() { $response=new Vtiger_Response(); $response->setResult(array(true)); $response->emit(); }
}
