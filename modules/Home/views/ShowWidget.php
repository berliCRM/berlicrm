<?php
require_once __DIR__.'/../models/ActivityHistory.php';
/** Guard Home history before the generic ShowWidget creation path runs. */
class Home_ShowWidget_View extends Vtiger_ShowWidget_View {
    public function process(Vtiger_Request $request) {
        if ($request->get('name')==='History') {
            $model=new Home_ActivityHistory_Model();
            if ($request->get('widgetid')!=='') { $model->checkWidget($request->get('widgetid')); }
            if ($request->get('linkid')!=='') { $model->checkLink($request->get('linkid')); }
        }
        parent::process($request);
    }
}
