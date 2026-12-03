<?php
/**
 * Provides the Configuration component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Page.php';
require_once 'modules/WFProperties/lib/Links.php';

/**
 * Implements the CRM wfproperties configuration view component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties_Configuration_View extends Vtiger_Index_View
{
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request)
    {
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
    }

    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        WFPage::start('Fachverfahren: Verknüpfungen');
        echo '<p>HTTP(S)-Links werden ausschließlich im Browser geöffnet. Jeder Platzhalter wird URL-kodiert. Fehlende Werte verhindern die Verlinkung.</p>';
        WFPage::form('WFProperties', 'SaveConfiguration');
        foreach (WFLinks::settings() as $name => $value) {
            echo '<label>' . WFPage::e($name === 'archikart_url' ? 'Archikart' : 'Geoportal / ArcGIS') . '</label><input class="span10" type="url" name="' . $name . '" maxlength="4000" value="' . WFPage::e($value) . '"><br>';
        }
        echo '<p>Platzhalter: <code>' . WFPage::e(implode('}, {', WFLinks::TOKENS)) . '</code> (jeweils in geschweiften Klammern).</p>';
        echo '<p>Beispiel: <code>https://geoportal.example/view?object={wf_arcgis_id}</code></p><button class="btn btn-success" type="submit">Speichern</button></form>';
        WFPage::end();
    }
}
