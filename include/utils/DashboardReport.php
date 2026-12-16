<?php
/** Repeatable registration of the Home graphical-report widget. */
class BerliCRM_Dashboard_Report_Installer {
    const LABEL = 'LBL_REPORT_GRAPH';
    const URL = 'index.php?module=Reports&view=ShowWidget&name=DashReports';

    /** @param PearDatabase $db CRM database. @return int Registered link ID, or zero without Home. */
    public static function install($db) {
        $db->startTransaction();
        try {
            $home = $db->pquery('SELECT tabid FROM vtiger_tab WHERE name=? FOR UPDATE', array('Home'));
            if (!$home) { throw new RuntimeException('Cannot read Home module.'); }
            $id = 0;
            if ($db->num_rows($home)) {
                $tab = (int)$db->query_result($home, 0, 'tabid');
                $links = $db->pquery('SELECT linkid FROM vtiger_links WHERE tabid=? AND linktype=? AND linkurl=?', array($tab, 'DASHBOARDWIDGET', self::URL));
                if (!$links) { throw new RuntimeException('Cannot read graphical-report widget registration.'); }
                if ($db->num_rows($links)) {
                    $id = (int)$db->query_result($links, 0, 'linkid');
                    $result = $db->pquery('UPDATE vtiger_links SET linklabel=? WHERE linkid=?', array(self::LABEL, $id));
                } else {
                    $id = (int)$db->getUniqueID('vtiger_links');
                    $result = $db->pquery('INSERT INTO vtiger_links(linkid,tabid,linktype,linklabel,linkurl,linkicon,sequence) VALUES(?,?,?,?,?,?,?)',
                        array($id, $tab, 'DASHBOARDWIDGET', self::LABEL, self::URL, '', 0));
                }
                if (!$result) { throw new RuntimeException('Cannot register graphical-report widget.'); }
            }
            if ($db->hasFailedTransaction()) { throw new RuntimeException('Graphical-report widget registration failed.'); }
            $db->completeTransaction();
            return $id;
        } catch (Throwable $error) { $db->database->FailTrans(); $db->completeTransaction(); throw $error; }
    }
}
