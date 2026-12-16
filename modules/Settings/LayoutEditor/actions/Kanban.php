<?php
/**
 * Module-wide Kanban changes use the layout editor's administrator boundary.
 * @package berliCRM.Settings.LayoutEditor
 */
class Settings_LayoutEditor_Kanban_Action extends Settings_Vtiger_Index_Action {
    /**
     * Require POST and the CRM's write/CSRF validation before changing defaults.
     * @param Vtiger_Request $request Current settings request.
     * @return bool Write validation result.
     * @throws AppException When called using another HTTP method.
     */
    public function validateRequest(Vtiger_Request $request): bool {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { throw new AppException('LBL_PERMISSION_DENIED'); }
        return $request->validateWriteAccess();
    }

    /**
     * Save submitted settings or restore the original module configuration.
     * @param Vtiger_Request $request Supported module, operation and settings.
     * @return void Emits a CRM JSON success or translated validation error.
     * @throws AppException If the caller is not an administrator.
     * @throws Throwable On an unexpected database error after rollback.
     */
    public function process(Vtiger_Request $request) {
        // Also enforce here so direct invocation cannot bypass the Settings controller boundary.
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $response = new Vtiger_Response();
        try {
            require_once 'modules/Vtiger/models/KanbanConfig.php';
            $module = $request->get('sourceModule');
            if (!Vtiger_KanbanConfig_Model::supports($module)) { throw new AppException('LBL_PERMISSION_DENIED'); }
            $class = $module.'_Kanban_Model'; $board = new $class();
            $config = $request->get('config');
            if ($request->get('mode') === 'reset') {
                $config = Vtiger_KanbanConfig_Model::factory($module);
                $fields = $board->getSettingsOptions()['fields'];
                $config['fields'] = array_values(array_filter($config['fields'], function ($name) use ($fields) { return isset($fields[$name]); }));
            } elseif ($request->get('mode') !== 'save') { throw new AppException('LBL_KANBAN_INVALID_CONFIG'); }
            (new Vtiger_KanbanConfig_Model())->save($module, $config, $board);
            // Return the freshly persisted values rather than the old board object's cached config.
            $fresh = new $class();
            $response->setResult(array('config' => $fresh->getSettingsConfiguration()));
        } catch (AppException $error) { $response->setError($error->getMessage(), vtranslate($error->getMessage(), 'Vtiger')); }
        $response->emit();
    }
}
