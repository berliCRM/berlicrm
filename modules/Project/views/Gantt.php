<?php
require_once __DIR__.'/../models/Gantt.php';
/** Separate project planning view preserving the ordinary list/detail flows. @package berliCRM.Project.Gantt */
class Project_Gantt_View extends Vtiger_Index_View {
    /**
     * @param Vtiger_Request $request Current view request.
     * @return bool Whether access is allowed.
     */
    public function checkPermission(Vtiger_Request $request) {
        if($request->getModule()!=='Project'||!Users_Privileges_Model::isPermitted('Project','DetailView')) { throw new AppException('LBL_PERMISSION_DENIED'); }return true;
    }

    /**
     * Render escaped, localized configuration; data is loaded through authenticated endpoints.
     * @param Vtiger_Request $request View request with an optional project record.
     * @return void
     */
    public function process(Vtiger_Request $request) {
        $model=new Project_Gantt_Model();$record=$request->get('record');$labels=array();
        if($record!==null&&$record!=='') { $record=Project_Gantt_Model::id($record);new Project_Gantt_Model($record); }else { $record=null; }
        foreach(array('TITLE','SUBTITLE','PROJECT','PROJECT_SEARCH','NO_PROJECTS','REFRESH','TASK','MILESTONE','ADD_TASK','ADD_MILESTONE','EDIT','DETAIL','SAVE','CANCEL','LOADING','SAVE_ERROR','SAVED','LIBRARY_MISSING','SCHEMA_REQUIRED',
            'NAME','START','END','STATUS','PROGRESS','OWNER','PLANNED_HOURS','ASSIGNMENTS','RESOURCE','HOURS','ADD_RESOURCE','REMOVE','EFFORT_HINT','SCHEDULE','PREVIEW','APPLY','NO_CHANGES','AUTO_SCHEDULE','PROJECT_CALENDAR','WEEKDAYS','HOLIDAYS','HOLIDAYS_HINT',
            'DEPENDENCIES','SOURCE','TARGET','LINK_TYPE','LAG','LAG_HINT','ADD_LINK','DELETE_LINK','DELETE_LINK_CONFIRM','LINK_EDIT','UNSCHEDULED','UNSCHEDULED_HINT','RECORDS_SUMMARY','DRAG_MOVE','DRAG_RESIZE','DRAG_PROGRESS','DRAG_PLAN_HOURS','DRAG_NO_EFFORT','DRAG_WORKDAYS','NETWORK','NETWORK_HINT','NETWORK_NO_LINKS','NETWORK_ERROR','NETWORK_ZOOM_IN','NETWORK_ZOOM_OUT','NETWORK_FIT','RESOURCES','FROM','TO','RESOURCE_SCOPE','PROJECT_HOURS','OTHER_HOURS','CAPACITY','LOAD','OVERLOAD','NO_RESOURCES',
            'CAPACITY_EDIT','DAILY_HOURS','EXCEPTIONS','EXCEPTIONS_HINT','GROUP_CAPACITY_HINT','READONLY','RESTRICTED','WARNINGS','HISTORY','USER','DAY','WEEK','MONTH','ZOOM','FIT','SCROLL_TIMELINE','SCROLL_BACK','SCROLL_FORWARD','CALENDAR_SHOW','CALENDAR_PROJECT_FREE','CALENDAR_PROJECT_HOLIDAY','CALENDAR_RESOURCE_UNAVAILABLE','CALENDAR_RESOURCE_OVERLOADED','CALENDAR_HINT','CALENDAR_RESOURCE_PERIOD','CALENDAR_RESOURCE_HINT','CALENDAR_DETAILS_DAYS','ANALYSIS_TITLE','ANALYSIS_HIGHLIGHT','ANALYSIS_MINIMUM','ANALYSIS_DURATION','ANALYSIS_TARGET_RESERVE','ANALYSIS_EARLY_START','ANALYSIS_EARLY_END','ANALYSIS_LATE_START','ANALYSIS_LATE_END','ANALYSIS_FREE','ANALYSIS_TOTAL','ANALYSIS_CRITICAL','ANALYSIS_INCOMPLETE','ANALYSIS_RESTRICTED','ANALYSIS_NO_WORK','ANALYSIS_RANGE','ANALYSIS_UNAVAILABLE','ANALYSIS_HINT','DATE','OP_SAVE_TASK','OP_SAVE_MILESTONE','OP_SAVE_LINK','OP_DELETE_LINK','OP_SAVE_SETTINGS','OP_SAVE_CAPACITY','OP_RESCHEDULE','JAVASCRIPT','EMPTY','HELP','LICENSE','PARTIAL_ASSIGNMENT','NO_DATE_CHANGES','UNALLOCATED','ORPHANED_LINKS','TARGET_END','AFTER_TARGET','UNPLANNED_LOAD') as $key) {
            $labels[strtolower($key)]=vtranslate('LBL_GANTT_'.$key,'Project');
        }
        foreach(array('PRINT_GANTT','PRINT_NETWORK','PRINT_RESOURCES','PRINT_RESOURCE_TOTALS','RESOURCE_SCROLL','PRINT_PAGE','PRINT_ROW','PRINT_COLUMN','PRINT_ERROR') as $key) {
            $labels[strtolower($key)]=vtranslate('LBL_GANTT_'.$key,'Project');
        }
        $user=Users_Record_Model::getCurrentUserModel();$dateFormat=$user->get('date_format')?:'dd-mm-yyyy';
        $config=array('record'=>$record,'projects'=>$model->projects(),'installed'=>$model->isInstalled(),'locale'=>$user->get('language')?:'en_us','dateFormat'=>$dateFormat,'labels'=>$labels);
        $viewer=$this->getViewer($request);$viewer->assign('GANTT_CONFIG',htmlspecialchars(json_encode($config,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR),ENT_QUOTES,'UTF-8'));
        $viewer->view('Gantt.tpl','Project');
    }

    /**
     * @param Vtiger_Request $request Current request.
     * Content versions refresh local scripts after file updates within the same CRM release.
     * @return array Script models for the local MIT library and CRM adapter.
     */
    public function getHeaderScripts(Vtiger_Request $request): array {
        $scripts=$this->checkAndConvertJsScripts(array('~/libraries/dhtmlx-gantt/dhtmlxgantt.js','modules.Vtiger.resources.DependencyGraph','modules.Project.resources.Gantt'));
        foreach($scripts as $script) {
            $file=dirname(__DIR__,3).'/'.$script->getSrc();
            if(is_file($file)&&is_readable($file)) { $script->set('version',substr(hash_file('sha256',$file),0,16)); }
        }
        return array_merge(parent::getHeaderScripts($request),$scripts);
    }

    /**
     * @param Vtiger_Request $request Current request.
     * @return array Scoped styles plus the local library stylesheet.
     */
    public function getHeaderCss(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderCss($request),$this->checkAndConvertCssStyles(array('~/libraries/dhtmlx-gantt/dhtmlxgantt.css','~/layouts/vlayout/modules/Vtiger/resources/DependencyGraph.css','~/layouts/vlayout/modules/Project/resources/Gantt.css')));
    }
}
