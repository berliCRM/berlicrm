<?php
/** Authenticated JSON endpoints for the pipeline board. */
class Potentials_Kanban_Action extends Vtiger_Action_Controller {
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
        if ($request->getModule() !== 'Potentials' || !Users_Privileges_Model::isPermitted('Potentials', 'DetailView')) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
    }

    /**
     * Dispatch the explicitly supported read and move modes and emit CRM JSON responses.
     * Recurring revenue also checks SalesOrder module and field permissions in its model.
     * @param Vtiger_Request $request Validated JSON request.
     * @return void
     */
    public function process(Vtiger_Request $request) {
        $response = new Vtiger_Response();
        try {
            $model = new Potentials_Kanban_Model();
            switch ($request->get('mode')) {
                case 'board': $result = $model->getBoard($model->getState($request)); break;
                case 'cards':
                    $result = $model->getCards($model->getState($request), $request->get('lane'), $request->get('offset'));
                    break;
                case 'recurring':
                    $result = (new SalesOrder_RecurringRevenue_Model())->getForecast($request);
                    break;
                case 'move':
                    $target = $request->get('target');
                    $expected = $request->get('expected');
                    $result = $model->move($request->get('record'), $request->get('field'),
                        is_scalar($target) && !is_bool($target) ? (string)$target : $target,
                        is_scalar($expected) && !is_bool($expected) ? (string)$expected : $expected);
                    break;
                default: throw new AppException('LBL_KANBAN_INVALID_FILTER');
            }
            $response->setResult($result);
        } catch (AppException $error) {
            $key = $error->getMessage();
            $response->setError($key, vtranslate($key, 'Potentials'));
        }
        $response->emit();
    }
}
