<?php
/**
 * Provides the Preview component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Page.php';
require_once 'modules/WFProperties/lib/Expose.php';
/**
 * Implements the CRM wfexposes preview view component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFExposes_Preview_View extends Vtiger_Index_View
{
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request) { WFAccess::record('WFExposes', $request->get('record')); }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $id = (int)$request->get('record');
        $result = WFExpose::load($id);
        WFPage::start('Exposé-Vorschau');
        echo '<p>Die Vorschau verwendet das verknüpfte Immobilienobjekt und die ausgewählte Exposé-Vorlage. Wählen Sie ein Dateiformat zum Herunterladen.</p>';
        echo '<style>.wf-expose-actions{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:16px 0}.wf-expose-actions form,.wf-expose-actions .btn{margin:0}.wf-expose-actions form{display:flex;flex-wrap:wrap;gap:12px}</style>';
        echo '<div class="wf-expose-actions">';
        WFPage::form('WFExposes', 'Generate', ['record' => $id]);
        echo '<button class="btn btn-success" type="submit" name="format" value="docx">Word herunterladen (.docx)</button>';
        echo '<button class="btn" type="submit" name="format" value="pdf">PDF herunterladen</button></form>';
        echo '<a class="btn" href="index.php?module=WFExposes&amp;view=Detail&amp;record=' . $id . '">Zurück zum Exposé</a></div>';
        echo '<article style="background:white;border:1px solid #ddd;padding:30px;max-width:850px">' . $result['html'] . '</article>';
        WFPage::end();
    }
}
