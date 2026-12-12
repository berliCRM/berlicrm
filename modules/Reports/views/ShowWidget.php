<?php
/** Keep report-widget reads separate from the generic link-based creation path. */
require_once __DIR__.'/../dashboards/DashReports.php';
class Reports_ShowWidget_View extends Vtiger_ShowWidget_View {
    /** @param Vtiger_Request $request Dashboard request. @return void Rendered widget. */
    public function process(Vtiger_Request $request) {
        if ($request->get('name') === 'DashReports') {
            (new Reports_DashReports_Dashboard())->process($request);
            return;
        }
        parent::process($request);
    }
}
