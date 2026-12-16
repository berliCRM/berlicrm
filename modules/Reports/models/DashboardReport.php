<?php
/** Graphical reports on Home, using existing report sharing and chart generation. */
require_once __DIR__.'/../../../include/utils/DashboardReport.php';
class Reports_DashboardReport_Model {
    private $db, $user, $privileges;

    /** @param PearDatabase|null $db Optional database for isolated checks. */
    public function __construct($db = null) {
        $this->db = $db ?: PearDatabase::getInstance();
        $this->user = Users_Record_Model::getCurrentUserModel();
        $this->privileges = Users_Privileges_Model::getCurrentUserPrivilegesModel();
        foreach (array('Home', 'Dashboard', 'Reports') as $name) {
            $module = Vtiger_Module_Model::getInstance($name);
            if (!$module || !$this->privileges->hasModulePermission($module->getId())) { throw new AppException('LBL_PERMISSION_DENIED'); }
        }
    }

    /** @param mixed $value Untrusted ID. @param bool $allowZero Allow clearing a report. @return int Valid ID. */
    public static function id($value, $allowZero = false) {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/D', (string)$value)
            || (!$allowZero && (int)$value === 0)) { throw new AppException('LBL_REPORT_WIDGET_INVALID'); }
        return (int)$value;
    }

    /** @param string $sql Prepared query. @param array $params Values. @return array Result rows. */
    private function rows($sql, $params) {
        $result = $this->db->pquery($sql, $params);
        if (!$result) { throw new AppException('LBL_REPORT_WIDGET_ERROR'); }
        $rows = array();
        while ($row = $this->db->fetchByAssoc($result, -1, false)) { $rows[] = $row; }
        return $rows;
    }

    /** @return array SQL and parameters matching report ownership, shares and role hierarchy. */
    private function reportScope() {
        $sql = ' FROM vtiger_report r INNER JOIN vtiger_reportmodules m ON m.reportmodulesid=r.reportid'
            .' INNER JOIN vtiger_reportfolder f ON f.folderid=r.folderid WHERE r.reporttype=?';
        $params = array('chart');
        if (!$this->user->isAdminUser()) {
            $id = (int)$this->user->getId();
            $sql .= " AND (r.sharingtype='Public' OR r.owner=? OR EXISTS (SELECT 1 FROM vtiger_reportsharing s WHERE s.reportid=r.reportid AND s.setype='users' AND s.shareid=?)";
            $params[] = $id; $params[] = $id;
            $groups = array_values(array_filter(array_map('intval', (array)$this->privileges->get('groups')), function ($group) { return $group > 0; }));
            if ($groups) {
                $sql .= " OR EXISTS (SELECT 1 FROM vtiger_reportsharing s WHERE s.reportid=r.reportid AND s.setype='groups' AND s.shareid IN (".implode(',', array_fill(0, count($groups), '?')).'))';
                $params = array_merge($params, $groups);
            }
            $role = $this->privileges->get('parent_role_seq');
            if (is_string($role) && $role !== '') {
                $sql .= ' OR r.owner IN (SELECT ur.userid FROM vtiger_user2role ur INNER JOIN vtiger_role rr ON rr.roleid=ur.roleid WHERE rr.parentrole LIKE ?)';
                $params[] = $role.'::%';
            }
            $sql .= ')';
        }
        return array($sql, $params);
    }

    /** @param array $report Stored module names. @return array Permitted modules, or an empty array. */
    private function permittedModules($report) {
        $names = array_merge(array($report['primarymodule']), explode(':', (string)$report['secondarymodules']));
        $result = array();
        foreach (array_filter(array_unique($names)) as $name) {
            if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/D', $name)) { return array(); }
            $module = Vtiger_Module_Model::getInstance($name);
            if (!$module || !$this->privileges->hasModulePermission($module->getId())) { return array(); }
            $result[$name] = $module;
        }
        return $result;
    }

    /** @return array<int,string> Only accessible graphical-report IDs and plain-text names. */
    public function getReports() {
        list($sql, $params) = $this->reportScope();
        $reports = array();
        foreach ($this->rows('SELECT r.reportid,r.reportname,m.primarymodule,m.secondarymodules'.$sql.' ORDER BY r.reportname,r.reportid', $params) as $row) {
            if ($this->permittedModules($row)) { $reports[(int)$row['reportid']] = decode_html($row['reportname']); }
        }
        return $reports;
    }

    /** @param int $id Report ID. @return array|null Accessible chart report metadata. */
    private function report($id) {
        list($sql, $params) = $this->reportScope(); $params[] = $id;
        $rows = $this->rows('SELECT r.reportid,r.reportname,m.primarymodule,m.secondarymodules'.$sql.' AND r.reportid=?', $params);
        return $rows && $this->permittedModules($rows[0]) ? $rows[0] : null;
    }

    /** @param mixed $id Widget ID. @return array User-owned widget of the registered Home type. */
    private function widget($id) {
        $id = self::id($id);
        $rows = $this->rows('SELECT w.*,l.linkurl,l.linklabel FROM vtiger_module_dashboard_widgets w'
            .' INNER JOIN vtiger_links l ON l.linkid=w.linkid INNER JOIN vtiger_tab t ON t.tabid=l.tabid'
            .' WHERE w.id=? AND w.userid=? AND l.linktype=? AND l.linkurl=? AND t.name=?',
            array($id, $this->user->getId(), 'DASHBOARDWIDGET', BerliCRM_Dashboard_Report_Installer::URL, 'Home'));
        if (!$rows) { throw new AppException('LBL_PERMISSION_DENIED'); }
        return $rows[0];
    }

    /** @param mixed $linkId Registered Home link. @return array New widget ID and read URL. */
    public function create($linkId) {
        $linkId = self::id($linkId);
        $links = $this->rows('SELECT l.linkid FROM vtiger_links l INNER JOIN vtiger_tab t ON t.tabid=l.tabid'
            .' WHERE l.linkid=? AND l.linktype=? AND l.linkurl=? AND t.name=?',
            array($linkId, 'DASHBOARDWIDGET', BerliCRM_Dashboard_Report_Installer::URL, 'Home'));
        if (!$links) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $result = $this->db->pquery('INSERT INTO vtiger_module_dashboard_widgets(linkid,userid,filterid,title,data) VALUES(?,?,?,?,?)',
            array($linkId, $this->user->getId(), 0, '', '{}'));
        if (!$result) { throw new AppException('LBL_REPORT_WIDGET_ERROR'); }
        $id = (int)$this->db->getLastInsertID();
        return array('widgetid' => $id, 'url' => BerliCRM_Dashboard_Report_Installer::URL.'&widgetid='.$id);
    }

    /** @param array $report Accessible report. @return array Validated native chart data. */
    private function chart($report) {
        $record = Reports_Record_Model::getInstanceById((int)$report['reportid']);
        $chart = Reports_Chart_Model::getInstanceById($record);
        $type = $chart->getChartType();
        if (!in_array($type, array('pieChart','verticalbarChart','horizontalbarChart','lineChart'), true)) { throw new AppException('LBL_REPORT_WIDGET_INVALID'); }
        $modules = $this->permittedModules($report);
        foreach (array_merge((array)$chart->getGroupByField(), (array)$chart->getDataFields()) as $column) {
            if ($column === 'count(*)') { continue; }
            if (!is_string($column)) { throw new AppException('LBL_REPORT_WIDGET_INVALID'); }
            $parts = explode(':', $column); $field = false;
            foreach ($modules as $name => $module) {
                if (isset($parts[2], $parts[3]) && strpos($parts[2], $name.'_') === 0) { $field = $module->getField($parts[3]); break; }
            }
            if (!$field || !$field->isViewable()) { throw new AppException('LBL_PERMISSION_DENIED'); }
        }
        // The native chart generator retains saved filters and record-sharing rules.
        $data = $chart->getData();
        if (!is_array($data)) { throw new AppException('LBL_REPORT_WIDGET_INVALID'); }
        // Native report labels can be byte-truncated. Keep the widget JSON valid.
        $data = json_decode(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        return array('type' => $type, 'data' => $data);
    }

    /** @param mixed $widgetId Owned widget. @param mixed|null $reportId New report, or null for reading. @return array Public widget state. */
    public function getState($widgetId, $reportId = null) {
        $widget = $this->widget($widgetId); $changing = $reportId !== null;
        $selected = $changing ? self::id($reportId, true) : (int)$widget['filterid'];
        $state = array('widgetid' => (int)$widget['id'], 'reportid' => $selected, 'reports' => $this->getReports(), 'chart' => null, 'status' => 'empty', 'url' => '');
        if ($selected) {
            $report = $this->report($selected);
            if (!$report) {
                if ($changing) { throw new AppException('LBL_PERMISSION_DENIED'); }
                $state['reportid'] = 0; $state['status'] = 'unavailable';
            } else {
                try { $state['chart'] = $this->chart($report); }
                catch (AppException $error) {
                    if ($changing) { throw $error; }
                    $state['reportid'] = 0; $state['status'] = 'unavailable';
                    return $state;
                } catch (Throwable $error) {
                    if ($changing) { throw $error; }
                    error_log('Home report widget: '.$error->getMessage());
                    $state['status'] = 'error';
                    return $state;
                }
                $state['status'] = 'ready';
                $state['url'] = 'index.php?module=Reports&view=ChartDetail&record='.$selected;
            }
        }
        if ($changing) {
            $result = $this->db->pquery('UPDATE vtiger_module_dashboard_widgets SET filterid=? WHERE id=? AND userid=?', array($selected, $widget['id'], $this->user->getId()));
            if (!$result) { throw new AppException('LBL_REPORT_WIDGET_ERROR'); }
        }
        return $state;
    }
}
