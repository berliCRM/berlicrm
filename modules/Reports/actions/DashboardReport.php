<?php
/** Authenticated, CSRF-protected creation, selection and refresh of Home report widgets. */
require_once __DIR__.'/../models/DashboardReport.php';
class Reports_DashboardReport_Action extends Vtiger_Action_Controller {
    /** @param Vtiger_Request $request Current widget operation. @return bool Module access granted. */
    public function checkPermission(Vtiger_Request $request) {
        new Reports_DashboardReport_Model();
        return true;
    }
    /** @param Vtiger_Request $request Write request. @return bool Native CSRF validation result. */
    public function validateRequest(Vtiger_Request $request): bool {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { throw new AppException('LBL_PERMISSION_DENIED'); }
        return $request->validateWriteAccess();
    }
    /** @param Vtiger_Request $request Current widget operation. @return void JSON response. */
    public function process(Vtiger_Request $request) {
        $response = new Vtiger_Response();
        try {
            $model = new Reports_DashboardReport_Model();
            switch ($request->get('mode')) {
                case 'create': $result = $model->create($request->get('linkid')); break;
                case 'load': $result = $model->getState($request->get('widgetid')); break;
                case 'select': $result = $model->getState($request->get('widgetid'), $request->get('reportid')); break;
                default: throw new AppException('LBL_REPORT_WIDGET_INVALID');
            }
            $response->setResult($result);
        } catch (AppException $error) {
            $response->setError($error->getMessage(), vtranslate($error->getMessage(), 'Vtiger'));
        } catch (Throwable $error) {
            error_log('Home report widget: '.$error->getMessage());
            $response->setError('LBL_REPORT_WIDGET_ERROR', vtranslate('LBL_REPORT_WIDGET_ERROR', 'Vtiger'));
        }
        $response->emit();
    }
}
