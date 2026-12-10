<?php
/** Authenticated JSON endpoints shared by module Kanban boards. */
class Vtiger_Kanban_Action extends Vtiger_Action_Controller {
    protected $moduleName;

    /**
     * Require POST and CRM write/CSRF validation for moves; use read validation otherwise.
     * @param Vtiger_Request $request JSON endpoint request.
     * @return bool Validation result.
     * @throws AppException When a mutation is attempted with another HTTP method.
     */
    public function validateRequest(Vtiger_Request $request): bool {
        if ($request->get('mode') === 'move') {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { throw new AppException('LBL_PERMISSION_DENIED'); }
            return $request->validateWriteAccess();
        }
        return $request->validateReadAccess();
    }

    /**
     * Enforce module access before executing any board endpoint.
     * @param Vtiger_Request $request Current request.
     * @return void
     * @throws AppException When access is denied.
     */
    public function checkPermission(Vtiger_Request $request) {
        if (!$this->moduleName || $request->getModule() !== $this->moduleName || !Users_Privileges_Model::isPermitted($this->moduleName, 'DetailView')) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
    }

    /**
     * Dispatch the explicitly supported read and move modes and emit CRM JSON responses.
     * Modules can explicitly expose additional read modes through processExtra().
     * @param Vtiger_Request $request Validated JSON request.
     * @return void
     */
    public function process(Vtiger_Request $request) {
        $response = new Vtiger_Response();
        try {
            $class = $this->moduleName.'_Kanban_Model';
            $model = new $class();
            switch ($request->get('mode')) {
                case 'board': $result = $model->getBoard($model->getState($request)); break;
                case 'cards':
                    $result = $model->getCards($model->getState($request), $request->get('lane'), $request->get('offset'));
                    break;
                case 'move':
                    $target = $request->get('target');
                    $expected = $request->get('expected');
                    $result = $model->move($request->get('record'), $request->get('field'),
                        is_scalar($target) && !is_bool($target) ? (string)$target : $target,
                        is_scalar($expected) && !is_bool($expected) ? (string)$expected : $expected);
                    break;
                default: $result = $this->processExtra($request);
            }
            $response->setResult($result);
        } catch (AppException $error) {
            $key = $error->getMessage();
            $response->setError($key, vtranslate($key, $this->moduleName));
        }
        $response->emit();
    }
    /** @param Vtiger_Request $request Request. @return mixed Module-specific result. */
    protected function processExtra(Vtiger_Request $request) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
}
