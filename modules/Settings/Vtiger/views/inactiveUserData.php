<?php
/**
 * Paged administrator view of records owned by inactive users.
 *
 * @package berliCRM.Settings
 */
class Settings_Vtiger_inactiveUserData_View extends Settings_Vtiger_Index_View {
    /**
     * Return the localized settings page title.
     *
     * @param Vtiger_Request $request Current request.
     * @return string Page title.
     */
    public function getPageTitle(Vtiger_Request $request): string {
        return vtranslate('LBL_INACTIVE_USER_DATA', 'Settings:Vtiger');
    }

    /**
     * Render filtered, escaped ownership data after enforcing administrator access.
     *
     * @param Vtiger_Request $request Current request.
     * @return void
     */
    public function process(Vtiger_Request $request) {
        $this->checkPermission($request);
        Settings_Vtiger_inactiveUserData_Model::requireAdmin();
        $owner = $request->get('owner');
        $owner = is_scalar($owner) && ctype_digit((string) $owner) ? (int) $owner : 0;
        $module = $request->get('source_module');
        $module = is_string($module) && preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $module) ? $module : '';
        $page = $request->get('page');
        $page = is_scalar($page) && ctype_digit((string) $page) ? (int) $page : 1;
        $data = Settings_Vtiger_inactiveUserData_Model::getPage($owner, $module, $page);
        $groups = array();
        foreach ($data['rows'] as $row) {
            $row['detail_url'] = $row['setype'] === 'Emails' ? '' : 'index.php?'.http_build_query(array('module'=>$row['setype'], 'view'=>'Detail', 'record'=>$row['crmid']));
            $row['modified_display'] = Vtiger_Datetime_UIType::getDisplayDateTimeValue($row['modifiedtime']);
            $groups[$row['setype']][] = $row;
        }
        $base = Settings_Vtiger_inactiveUserData_Model::URL.'&'.http_build_query(array('owner'=>$owner, 'source_module'=>$module));
        $viewer = $this->getViewer($request);
        $viewer->assign('QUALIFIED_MODULE', 'Settings:Vtiger');
        $viewer->assign('IU_DATA', $data);
        $viewer->assign('IU_GROUPS', $groups);
        $viewer->assign('IU_OWNER', $owner);
        $viewer->assign('IU_MODULE', $module);
        $viewer->assign('IU_INACTIVE_USERS', Settings_Vtiger_inactiveUserData_Model::getUsers(false));
        $viewer->assign('IU_ACTIVE_USERS', Settings_Vtiger_inactiveUserData_Model::getUsers(true));
        $viewer->assign('IU_PREVIOUS', $base.'&page='.max(1, $data['page'] - 1));
        $viewer->assign('IU_NEXT', $base.'&page='.($data['page'] + 1));
        $viewer->view('ListDataOfInactiveUsers.tpl', 'Settings:Vtiger');
    }

    /**
     * Load ownership selection and transfer controls in addition to shared settings scripts.
     *
     * @param Vtiger_Request $request Current request.
     * @return array Script model instances.
     */
    public function getHeaderScripts(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderScripts($request), $this->checkAndConvertJsScripts(array('modules.Settings.Vtiger.resources.inactiveUserData')));
    }
}
