<?php
/**
 * Provides the Map component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Page.php';
require_once 'modules/WFProperties/lib/Geo.php';
require_once 'modules/WFProperties/lib/Links.php';

/**
 * Implements the CRM wfproperties map view component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties_Map_View extends Vtiger_Index_View
{
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request)
    {
        WFAccess::record($request->getModule(), $request->get('record'));
    }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $module = $request->getModule();
        $id = (int)$request->get('record');
        $record = WFAccess::record($module, $id);
        WFAccess::requireFields($module, WFGeo::REQUIRED_FIELDS);
        $data = WFAccess::data($record);
        WFPage::start('Karte und Fachverfahren: ' . html_entity_decode($data['wf_name'] ?? ('Datensatz #' . $id), ENT_QUOTES, 'UTF-8'));
        echo '<p>' . WFPage::e(implode(', ', array_filter([$data['wf_street'] ?? '', trim(($data['wf_zip'] ?? '') . ' ' . ($data['wf_city'] ?? '')), $data['wf_country'] ?? '']))) . '</p>';
        echo '<p>Die Koordinaten werden mit dem vorhandenen Google-Geocoder ermittelt und im gemeinsamen Kartenspeicher gespeichert. Nach der Ermittlung stehen sie auch im Block „Geodaten“ des Datensatzes.</p>';
        if (!empty($data['wf_geostatus'])) { echo '<p><strong>Letzter Status:</strong> ' . WFPage::e($data['wf_geostatus']) . (!empty($data['wf_geocoded_at']) ? ' · ' . WFPage::e($data['wf_geocoded_at']) . ' UTC' : '') . '</p>'; }
        $geo = WFGeo::resolve($module, $id, false);
        $message = $_SESSION['wf_geo_message'][$module . ':' . $id] ?? '';
        unset($_SESSION['wf_geo_message'][$module . ':' . $id]);
        if ($message) { echo '<p class="alert alert-info">' . WFPage::e($message) . '</p>'; }
        if (!isset($geo['error'])) {
            $lat = (float)$geo['latitude']; $lng = (float)$geo['longitude'];
            $osm = 'https://www.openstreetmap.org/?mlat=' . $lat . '&mlon=' . $lng . '#map=16/' . $lat . '/' . $lng;
            $google = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($lat . ',' . $lng);
            $embed = 'https://www.openstreetmap.org/export/embed.html?bbox=' . rawurlencode(implode(',', [max(-180, $lng-.01), max(-90, $lat-.006), min(180, $lng+.01), min(90, $lat+.006)])) . '&layer=mapnik&marker=' . rawurlencode($lat . ',' . $lng);
            echo '<p>Breite: ' . WFPage::e($lat) . ' · Länge: ' . WFPage::e($lng) . (!empty($geo['approx']) ? ' · Ungefähre Position' : '') . '</p>';
            echo '<iframe title="Objektkarte – OpenStreetMap" loading="lazy" referrerpolicy="no-referrer" style="width:100%;height:500px;border:1px solid #ccc" src="' . WFPage::e($embed) . '"></iframe>';
            echo '<p><a target="_blank" rel="noopener noreferrer" href="' . WFPage::e($osm) . '">OpenStreetMap</a> · <a target="_blank" rel="noopener noreferrer" href="' . WFPage::e($google) . '">Google Maps</a></p>';
        } else {
            echo '<p>' . WFPage::e($geo['error']) . '</p>';
        }
        echo '<style>.wf-map-actions{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:16px 0}.wf-map-actions form,.wf-map-actions .btn,.wf-map-systems p{margin:0}.wf-map-systems{display:flex;flex-direction:column;align-items:flex-start;gap:12px;margin:16px 0}</style>';
        echo '<div class="wf-map-actions">';
        $problem = WFGeo::geocodingProblem($record);
        if ($problem) {
            echo '<p class="alert alert-warning">Eine neue Google-Ermittlung ist derzeit nicht möglich: ' . WFPage::e($problem) . '</p>';
        } else {
            WFPage::form($module, 'Geocode', ['record' => $id]);
            echo '<button class="btn btn-success" type="submit">Geodaten ermitteln (Google)</button></form>';
        }
        echo '<a class="btn" href="index.php?module=berlimap&amp;view=List&amp;targetModule=' . $module . '">Kartenübersicht</a>';
        echo '<a class="btn" href="index.php?module=' . $module . '&amp;view=Detail&amp;record=' . $id . '">Zurück zum Datensatz</a></div>';
        echo '<div class="wf-map-systems">';
        foreach (WFLinks::settings() as $key => $template) {
            $url = WFLinks::expand($template, $data, $id);
            $label = $key === 'archikart_url' ? 'Archikart' : 'Geoportal / ArcGIS';
            echo $url ? '<p><a class="btn" target="_blank" rel="noopener noreferrer" href="' . WFPage::e($url) . '">' . $label . ' öffnen</a></p>' : '<p>' . $label . ': Link nicht konfiguriert oder benötigte Felder fehlen.</p>';
        }
        echo '</div>';
        WFPage::end();
    }
}
