<?php
require_once __DIR__.'/../models/ActivityHistory.php';
class Home_ActivityHistory_View extends Vtiger_Index_View {
    public function checkPermission(Vtiger_Request $request) { new Home_ActivityHistory_Model(); return true; }
    public function preProcess(Vtiger_Request $request, bool $display=true): void {
        $this->checkPermission($request); parent::preProcess($request,$display);
    }
    public function process(Vtiger_Request $request) {
        $model=new Home_ActivityHistory_Model(); $viewer=$this->getViewer($request);
        $filters=$request->get('scope')!=='' ? $model->filters(array('scope'=>$request->get('scope'))) : $model->savedFilters();
        $viewer->assign('HISTORY_MODULES',$model->modules());
        $viewer->assign('HISTORY_USER_ID',Users_Record_Model::getCurrentUserModel()->getId());
        $viewer->assign('HISTORY_STATE',$model->json(array('filters'=>$filters)));
        $viewer->assign('HISTORY_LABELS',$model->json(self::labels()));
        $viewer->view('ActivityHistory.tpl','Home');
    }
    public static function labels() {
        $keys=array('title','update','create','restore','comment','relation','all','actor','owner','empty','partial','error','setup','cursor','loading','previous','next','more','page','items','open','old','new','field','details','refresh','recent','scopeNote','dates','searchHint','truncated','changed','today','yesterday');
        $out=array(); foreach ($keys as $key) { $out[$key]=vtranslate('LBL_HISTORY_'.strtoupper($key),'Home'); } return $out;
    }
    public function getHeaderScripts(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderScripts($request),$this->checkAndConvertJsScripts(array('modules.Home.resources.ActivityHistory')));
    }
    public function getHeaderCss(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderCss($request),$this->checkAndConvertCssStyles(array('~/layouts/vlayout/modules/Home/resources/ActivityHistory.css')));
    }
}
