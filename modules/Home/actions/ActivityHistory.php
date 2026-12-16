<?php
require_once __DIR__.'/../models/ActivityHistory.php';
class Home_ActivityHistory_Action extends Vtiger_Action_Controller {
    public function checkPermission(Vtiger_Request $request) { new Home_ActivityHistory_Model(); return true; }
    public function validateRequest(Vtiger_Request $request): bool {
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') { throw new AppException('LBL_PERMISSION_DENIED'); }
        return $request->validateWriteAccess();
    }
    public function process(Vtiger_Request $request) {
        $response=new Vtiger_Response();
        try {
            $model=new Home_ActivityHistory_Model(); $context='page';
            if ($request->get('widgetid')!=='') { $context='widget-'.$model->checkWidget($request->get('widgetid')); }
            if ($request->get('mode')==='detail') { $result=$model->detail($request->get('key')); }
            elseif ($request->get('mode')==='' || $request->get('mode')==='page') { $result=$model->page($request->get('filters'),$request->get('cursor') ?: '',$context); }
            else { throw new AppException('LBL_HISTORY_INVALID'); }
            $response->setResult($result);
        } catch (AppException $error) { $response->setError($error->getMessage(),vtranslate($error->getMessage(),'Home')); }
        catch (Throwable $error) { error_log('Home history: '.$error->getMessage()); $response->setError('LBL_HISTORY_ERROR',vtranslate('LBL_HISTORY_ERROR','Home')); }
        $response->emit();
    }
}
