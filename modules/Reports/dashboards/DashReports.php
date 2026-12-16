<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0.
 * The Original Code is vtiger CRM Open Source. The Initial Developer is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger. All Rights Reserved.
 *************************************************************************************/
/** Home widget for saved graphical reports, adapted from the Latus extension. */
require_once __DIR__.'/../models/DashboardReport.php';
class Reports_DashReports_Dashboard extends Vtiger_IndexAjax_View {
    /** @param Vtiger_Request $request Existing user-owned widget. @param Vtiger_Widget_Model|null $widget Unused legacy dispatcher argument. @return void */
    public function process(Vtiger_Request $request, $widget = null) {
        $model = new Reports_DashboardReport_Model();
        $state = $model->getState($request->get('widgetid'));
        $viewer = $this->getViewer($request);
        $viewer->assign('WIDGET', Vtiger_Widget_Model::getInstanceWithWidgetId($state['widgetid'], Users_Record_Model::getCurrentUserModel()->getId()));
        $viewer->assign('MODULE_NAME', 'Reports');
        $viewer->assign('REPORTS', $state['reports']);
        $viewer->assign('REPORT_WIDGET_STATE', htmlspecialchars(json_encode($state, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8'));
        $viewer->view('dashboards/GraphReports.tpl', 'Reports');
    }
}
