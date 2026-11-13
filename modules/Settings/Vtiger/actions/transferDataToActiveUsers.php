<?php
/**
 * Administrator-only reassignment of selected inactive-user records.
 *
 * @package berliCRM.Settings
 */
class Settings_Vtiger_transferDataToActiveUsers_Action extends Settings_Vtiger_Basic_Action {
    /**
     * Validate the target and selected records, save them and report partial failures.
     *
     * @param Vtiger_Request $request Current POST request.
     * @return void
     */
    public function process(Vtiger_Request $request) {
        $this->checkPermission($request);
        Settings_Vtiger_inactiveUserData_Model::requireAdmin();
        $response = new Vtiger_Response();
        try {
            $response->setResult(Settings_Vtiger_inactiveUserData_Model::transfer($request->get('record_ids'), $request->get('target_user')));
        } catch (InvalidArgumentException $error) {
            $response->setError('INVALID_SELECTION', vtranslate($error->getMessage(), 'Settings:Vtiger'));
        } catch (Throwable $error) {
            error_log('Inactive-user data transfer failed: '.$error->getMessage());
            $response->setError('TRANSFER_FAILED', vtranslate('LBL_IU_TRANSFER_ERROR', 'Settings:Vtiger'));
        }
        $response->emit();
    }

    /**
     * Require POST and the CRM's write-access and CSRF checks.
     *
     * @param Vtiger_Request $request Current request.
     * @return bool Whether write access is valid.
     */
    public function validateRequest(Vtiger_Request $request): bool {
        return $request->validateWriteAccess();
    }
}
