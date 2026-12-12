<?php
require_once __DIR__.'/../models/ActivityHistory.php';
require_once __DIR__.'/../views/ActivityHistory.php';
/** Existing Home History instances keep their IDs and saved positions. */
class Home_History_Dashboard extends Vtiger_IndexAjax_View {
    public function process(Vtiger_Request $request, $widget=null) {
        $model=new Home_ActivityHistory_Model(); $user=Users_Record_Model::getCurrentUserModel();
        $id=$request->get('widgetid') ?: ($widget ? $widget->get('id') : '');
        $id=$model->checkWidget($id);
        $viewer=$this->getViewer($request);
        $viewer->assign('WIDGET',Vtiger_Widget_Model::getInstanceWithWidgetId($id,$user->getId()));
        $viewer->assign('MODULE_NAME','Home');
        $viewer->assign('HISTORY_STATE',$model->json(array('filters'=>$model->savedFilters('widget-'.$id),'widgetid'=>$id)));
        $viewer->assign('HISTORY_LABELS',$model->json(Home_ActivityHistory_View::labels()));
        $viewer->view('dashboards/RecentChanges.tpl','Home');
    }
}
