<?php
/**
 * Provides the Statistics component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Page.php';
require_once 'modules/WFProperties/lib/Statistics.php';
/**
 * Implements the CRM wfproperties statistics view component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties_Statistics_View extends Vtiger_Index_View
{
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request) { WFAccess::module('WFProperties'); }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $year = (int)$request->get('year', 0); $dimension = $request->get('dimension', 'wf_category');
        $groups = WFStatistics::load($year, $dimension);
        WFPage::start('Vermittlungsstatistik');
        echo '<p>Gezählt werden sichtbare Immobilienobjekte mit Status „Vermittelt“. Die Fläche stammt aus „Vermittelte Fläche“, das Jahr aus „Vermittelt am“. Ein Objekt entspricht einer Vermittlung.</p>';
        echo '<form method="get"><input type="hidden" name="module" value="WFProperties"><input type="hidden" name="view" value="Statistics"><label for="wf-statistics-year">Jahr (0 = alle)</label><input id="wf-statistics-year" type="number" min="0" max="9999" name="year" value="' . $year . '"><label for="wf-statistics-dimension">Gruppierung</label><div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin-bottom:16px"><select id="wf-statistics-dimension" name="dimension" style="margin:0">';
        foreach (['wf_category' => 'Kategorie', 'wf_estate' => 'Gewerbegebiet', 'wf_city' => 'Standort / Ort'] as $key => $label) {
            echo '<option value="' . $key . '"' . ($key === $dimension ? ' selected' : '') . '>' . $label . '</option>';
        }
        echo '</select><button class="btn" type="submit" style="margin:0">Auswerten</button></div></form><table class="table table-bordered"><tr><th>Jahr</th><th>Gruppe</th><th>Vermittlungen</th><th>Vermittelte Fläche (m²)</th></tr>';
        $count = 0; $area = 0;
        foreach ($groups as $group) {
            $count += $group['count']; $area += $group['area'];
            echo '<tr><td>' . WFPage::e($group['year']) . '</td><td>' . WFPage::e($group['group'] ?: 'Ohne Zuordnung') . '</td><td>' . $group['count'] . '</td><td>' . number_format($group['area'], 2, ',', '.') . '</td></tr>';
        }
        echo '<tr><th colspan="2">Gesamt</th><th>' . $count . '</th><th>' . number_format($area, 2, ',', '.') . '</th></tr></table><p>Weitere Objekt- und Exposéfelder stehen im CRM-Berichtsmodul zur Verfügung.</p>';
        WFPage::end();
    }
}
