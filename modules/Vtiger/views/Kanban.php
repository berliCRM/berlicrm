<?php
/** A separate view keeps existing list and module-specific list scripts intact. */
class Vtiger_Kanban_View extends Vtiger_Index_View {
    protected $moduleName;

    /** @return array Additional module-specific client capabilities. */
    protected function getExtraMetadata() { return array(); }

    /**
     * Require module read access before rendering the board.
     * @param Vtiger_Request $request Current page request.
     * @return bool True when access is allowed.
     * @throws AppException When module access is denied.
     */
    public function checkPermission(Vtiger_Request $request) {
        if (!$this->moduleName || !Users_Privileges_Model::isPermitted($this->moduleName, 'DetailView')) { throw new AppException('LBL_PERMISSION_DENIED'); }
        return true;
    }

    /**
     * Render an HTML-attribute-escaped configuration with localized labels and permissions.
     * @param Vtiger_Request $request Page request containing optional initial filters.
     * @return void
     * @throws AppException When metadata or initial filters cannot be accessed.
     * @throws JsonException When configuration cannot be JSON-encoded.
     */
    public function process(Vtiger_Request $request) {
        $class = $this->moduleName.'_Kanban_Model';
        $model = new $class();
        $viewer = $this->getViewer($request);
        $metadata = array_merge($model->getMetadata(), $this->getExtraMetadata());
        $metadata['module'] = $this->moduleName;
        $metadata['today'] = date('Y-m-d');
        $metadata['locale'] = str_replace('_', '-', Users_Record_Model::getCurrentUserModel()->get('language') ?: 'en_us');
        $labels = $metadata['labels'] ?? array();
        foreach (array('TITLE','SUBTITLE','SEARCH','FILTER','ALL','OPEN','WON','LOST','OWNER','GROUP','STAGE','PIPELINE_FIELD','PIPELINE','NO_PIPELINE',
            'AMOUNT','FROM','TO','MIN','MAX','SORT','SORT_CLOSING','SORT_AMOUNT','SORT_RECENT','RESET','REFRESH','LIST','ADD','COUNT','TOTAL','WEIGHTED','OVERDUE',
            'EMPTY','MORE','EDIT','DETAIL','ACTIONS','TASK','EVENT','MOVE','MOVE_PIPELINE','MOVE_HELP','OWNER_HELP','SAVED','LOADING','LOAD_ERROR','SAVE_ERROR','CONFIRM_WON','CONFIRM_LOST','RETRY',
            'DEALS','RECURRING','REVENUE_FROM','REVENUE_MONTHS','REVENUE_TOTAL','REVENUE_ORDERS','REVENUE_INVOICES','REVENUE_NOTE','REVENUE_PERIOD','REVENUE_EACH','REVENUE_DATES','REVENUE_ISSUES','REVENUE_NEXT','TRACKING_REQUIRED','CLOSED','CONFIRM_CLOSED','PRIORITY','CATEGORY','SORT_CREATED','ASSIGN','OWNER_SEARCH','OWNER_LIMIT') as $name) {
            $labels[strtolower($name)] = vtranslate('LBL_KANBAN_'.$name, $this->moduleName);
        }
        $metadata['labels'] = $labels;
        $metadata['labels']['cancel'] = vtranslate('LBL_CANCEL', 'Vtiger');
        $metadata['state'] = $model->getState($request);
        $metadata['defaults'] = $model->getState(new Vtiger_Request(array()));
        $metadata['canTask'] = ($metadata['calendarActions'] ?? true) && $metadata['trackingEnabled'] && Users_Privileges_Model::isPermitted('Calendar', 'CreateView')
            && Vtiger_Module_Model::getInstance('Calendar')->isTrackingEnabled();
        $metadata['canEvent'] = ($metadata['calendarActions'] ?? true) && $metadata['trackingEnabled'] && Users_Privileges_Model::isPermitted('Events', 'CreateView')
            && Vtiger_Module_Model::getInstance('Calendar')->isTrackingEnabled();
        $viewer->assign('KANBAN_CONFIG', htmlspecialchars(json_encode($metadata, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8'));
        $viewer->assign('KANBAN_MODULE', $this->moduleName);
        $viewer->view('Kanban.tpl', 'Vtiger');
    }

    /**
     * Load the standalone board client alongside standard CRM navigation scripts.
     * @param Vtiger_Request $request Current page request.
     * @return array<Vtiger_JsScript_Model> Header script models.
     */
    public function getHeaderScripts(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderScripts($request), $this->checkAndConvertJsScripts(array('modules.Vtiger.resources.Kanban')));
    }

    /**
     * Add styles scoped to the board without changing standard list styling.
     * @param Vtiger_Request $request Current page request.
     * @return array Header stylesheet models.
     */
    public function getHeaderCss(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderCss($request), $this->checkAndConvertCssStyles(array('~/layouts/vlayout/modules/Vtiger/resources/Kanban.css')));
    }
}
