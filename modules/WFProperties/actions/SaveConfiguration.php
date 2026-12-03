<?php
/**
 * Provides the SaveConfiguration component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Links.php';
require_once 'modules/WFProperties/lib/Audit.php';

/**
 * Implements the CRM wfproperties save configuration action component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties_SaveConfiguration_Action extends Vtiger_Action_Controller
{
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request)
    {
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
    }
    /**
     * Applies the CRM request validation and CSRF protection for this operation.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return bool Whether the requested condition is satisfied.
     */
    public function validateRequest(Vtiger_Request $request): bool { return $request->validateWriteAccess(); }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $settings = [];
        foreach (['archikart_url', 'arcgis_url'] as $name) {
            $value = trim((string)$request->getRaw($name));
            WFLinks::validate($value);
            $settings[$name] = $value;
        }
        $db = PearDatabase::getInstance();
        foreach ($settings as $name => $value) {
            $db->pquery('INSERT INTO wf_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$name, $value]);
        }
        WFAudit::append('WFProperties', 0, 'configuration.changed');
        header('Location: index.php?module=WFProperties&view=Configuration');
    }
}
