<?php
require_once __DIR__.'/../models/Gantt.php';
/** Authenticated JSON endpoints for the project planner. @package berliCRM.Project.Gantt */
class Project_Gantt_Action extends Vtiger_Action_Controller {
    /**
     * Require POST and CRM write/CSRF validation for every mutation.
     * @param Vtiger_Request $request Incoming request.
     * @return bool CRM validation result.
     */
    public function validateRequest(Vtiger_Request $request): bool {
        if(in_array($request->get('mode'),array('projects','load','capacity','preview'),true)) { return $request->validateReadAccess(); }
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST') { throw new AppException('LBL_PERMISSION_DENIED'); }return $request->validateWriteAccess();
    }

    /**
     * @param Vtiger_Request $request Current module request.
     * @return void
     */
    public function checkPermission(Vtiger_Request $request) {
        if($request->getModule()!=='Project'||!Users_Privileges_Model::isPermitted('Project','DetailView')) { throw new AppException('LBL_PERMISSION_DENIED'); }
    }

    /**
     * Dispatch the small explicit endpoint surface and translate errors without exposing SQL.
     * @param Vtiger_Request $request Validated request.
     * @return void
     */
    public function process(Vtiger_Request $request) {
        $response=new Vtiger_Response();
        try {
            $mode=$request->get('mode');
            if($mode==='projects') { $result=(new Project_Gantt_Model())->projects($request->get('q','')); }
            else {
                $model=new Project_Gantt_Model($request->get('project'));$from=$request->get('from')?:null;$to=$request->get('to')?:null;
                switch($mode) {
                    case 'load': $result=$model->load($from,$to);break;
                    case 'capacity': $result=$model->capacity($request->get('resource'));break;
                    case 'preview': $result=$model->preview();break;
                    default:
                        $result=$model->mutate($mode,$this->payload($request),$from,$to);
                }
            }
            $response->setResult($result);
        } catch(AppException|InvalidArgumentException $error) {
            $key=$error->getMessage();if(!preg_match('/\A(?:LBL_GANTT_[A-Z_]+|LBL_PERMISSION_DENIED)\z/D',$key)) { $key='LBL_GANTT_SAVE_ERROR'; }
            $response->setError($key,vtranslate($key,'Project'));
        } catch(Throwable $error) {
            error_log('Project Gantt: '.$error);$response->setError('LBL_GANTT_SAVE_ERROR',vtranslate('LBL_GANTT_SAVE_ERROR','Project'));
        }
        $response->emit();
    }

    /**
     * Decode the bounded original JSON once, preserving numbers and boolean settings.
     * Request::get() auto-decodes JSON and recursively purifies scalar types to strings.
     * Purify only decoded strings here; model validation still checks all fields and permissions.
     * @param Vtiger_Request $request Authenticated request containing the JSON form payload.
     * @return array Typed, string-sanitized planning operation.
     * @throws AppException On missing, malformed, oversized or nonobject JSON.
     */
    protected function payload(Vtiger_Request $request): array {
        $values=$request->getAll();$raw=$values['payload']??null;
        if(!is_string($raw)||strlen($raw)>100000) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
        try { $payload=json_decode($raw,true,32,JSON_THROW_ON_ERROR); }
        catch(JsonException $error) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
        if(!is_array($payload)||!isset($payload['version'])) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
        array_walk_recursive($payload,static function (&$value) { if(is_string($value)) { $value=vtlib_purify($value); } });
        return $payload;
    }
}
