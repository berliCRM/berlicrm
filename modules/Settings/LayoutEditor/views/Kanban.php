<?php
/**
 * Administrator-only, lazily loaded tab in the existing module layout editor.
 * @package berliCRM.Settings.LayoutEditor
 */
class Settings_LayoutEditor_Kanban_View extends Settings_Vtiger_IndexAjax_View {
    /**
     * Render escaped editor configuration for one supported module.
     * @param Vtiger_Request $request Request carrying the sourceModule name.
     * @return void
     * @throws AppException For non-administrators or unsupported modules.
     * @throws JsonException When editor metadata cannot be JSON-encoded.
     */
    public function process(Vtiger_Request $request) {
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $module = $request->get('sourceModule');
        require_once 'modules/Vtiger/models/KanbanConfig.php';
        if (!Vtiger_KanbanConfig_Model::supports($module)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $class = $module.'_Kanban_Model'; $board = new $class();
        $storage = new Vtiger_KanbanConfig_Model();
        $data = array('module' => $module, 'installed' => $storage->isInstalled(), 'options' => $board->getSettingsOptions(),
            'config' => $board->getSettingsConfiguration(), 'labels' => array());
        foreach (array('FIELDS','AVAILABLE_FIELDS','ADD_FIELD','REMOVE_FIELD','MOVE_UP','MOVE_DOWN','PREVIEW','EXAMPLE',
            'DEFAULT_GROUP','DEFAULT_SORT','DEFAULT_DIRECTION','DEFAULT_SCOPE','ASC','DESC','RESET_DEFAULTS','REQUIRED_FIELDS','FIELD_LIMIT',
            'SAVED_CONFIG','SAVE_ERROR','LOAD_ERROR','SCHEMA_REQUIRED','CONFIG_HELP','INVALID_CONFIG') as $key) {
            $data['labels'][strtolower($key)] = vtranslate('LBL_KANBAN_'.$key, 'Vtiger');
        }
        $data['labels']['title'] = vtranslate('LBL_KANBAN_CONFIG_TITLE', 'Vtiger');
        $data['labels']['save'] = vtranslate('LBL_SAVE', 'Vtiger');
        $viewer = $this->getViewer($request);
        $viewer->assign('KANBAN_SETTINGS_JSON', htmlspecialchars(json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8'));
        $viewer->view('Kanban.tpl', 'Settings:LayoutEditor');
    }
}
