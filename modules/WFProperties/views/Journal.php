<?php
/**
 * Provides the Journal component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Page.php';
/**
 * Implements the CRM wfproperties journal view component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties_Journal_View extends Vtiger_Index_View
{
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request) { WFAccess::record($request->getModule(), $request->get('record')); }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $module = $request->getModule(); $id = (int)$request->get('record');
        WFPage::start('Zusatzprotokoll');
        echo '<p>Feldänderungen, Löschungen und Verknüpfungen stehen in der CRM-Historie des Datensatzes. Hier erscheinen ergänzend Importe und Exposé-Ausgaben.</p><table class="table table-bordered"><tr><th>Zeit (UTC)</th><th>Benutzer-ID</th><th>Ereignis</th><th>Details</th></tr>';
        $db = PearDatabase::getInstance();
        $res = $db->pquery('SELECT event_time,user_id,event_name,details FROM wf_audit WHERE module_name=? AND record_id=? ORDER BY event_time ASC,audit_id ASC', [$module, $id]);
        while ($row = $db->fetchByAssoc($res)) {
            // Raw related IDs and hashes only; no related record labels or protected field content.
            echo '<tr><td>' . WFPage::e($row['event_time']) . '</td><td>' . WFPage::e($row['user_id']) . '</td><td>' . WFPage::e($row['event_name']) . '</td><td><code>' . WFPage::e($row['details']) . '</code></td></tr>';
        }
        echo '</table>'; WFPage::end();
    }
}
