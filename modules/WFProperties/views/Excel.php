<?php
/**
 * Provides the Excel component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Page.php';
require_once 'modules/WFProperties/lib/Spreadsheet.php';
/**
 * Implements the CRM wfproperties excel view component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties_Excel_View extends Vtiger_Index_View
{
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request) { WFAccess::module($this->target($request)); }
    /**
     * Validates the requested target module against the WFPotsdam module allowlist.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return string Resulting text or file location.
     */
    private function target($request): string { $module = $request->get('target', 'WFProperties'); WFSchema::table($module); return $module; }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $module = $this->target($request);
        WFPage::start('Excel-Austausch: ' . WFSchema::modules()[$module]['label']);
        echo '<p>XLSX mit einer Kopfzeile aus technischen Feldnamen. Datumswerte: JJJJ-MM-TT, Zahlen mit Dezimalpunkt ohne Tausendertrennzeichen. Referenzen: CRM-ID. Benutzerfelder werden berücksichtigt.</p>';
        echo '<p>Der Import legt neue Datensätze an. Dubletten werden übersprungen; bestehende Datensätze werden nicht aktualisiert. Zuständig ist der importierende Benutzer.</p>';
        WFPage::form($module, 'ExcelExport', ['target' => $module]);
        echo '<button class="btn" name="template" value="1">Leere Importvorlage</button> <button class="btn" name="template" value="0">Daten exportieren</button></form>';
        WFPage::form($module, 'ExcelImport', ['target' => $module, 'step' => 'preview']);
        echo '<label>XLSX-Datei (maximal 10 MB / 2000 Zeilen)</label><input name="spreadsheet" type="file" accept=".xlsx" required> <button class="btn btn-success">Import prüfen</button></form>';
        $token = (string)$request->get('batch');
        $batch = $_SESSION['wf_imports'][$token] ?? null;
        if ($batch && $batch['module'] === $module && $batch['expires'] >= time()) {
            echo '<h3>Importprüfung</h3><table class="table table-bordered"><tr><th>Excel-Zeile</th><th>Bezeichnung</th><th>Status</th><th>Hinweis</th></tr>';
            foreach ($batch['rows'] as $row) {
                echo '<tr><td>' . WFPage::e($row['line']) . '</td><td>' . WFPage::e($row['data']['wf_name'] ?? '') . '</td><td>' . WFPage::e($row['status']) . '</td><td>' . WFPage::e($row['error']) . '</td></tr>';
            }
            echo '</table>';
            if (empty($batch['committed'])) {
                WFPage::form($module, 'ExcelImport', ['target' => $module, 'step' => 'commit', 'batch' => $token]);
                echo '<button class="btn btn-success">Geprüfte neue Datensätze importieren</button></form>';
            }
        }
        WFPage::end();
    }
}
