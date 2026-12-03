<?php
/**
 * Provides the ExcelExport component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Spreadsheet.php';
require_once 'modules/WFProperties/lib/Page.php';
/**
 * Implements the CRM wfproperties excel export action component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties_ExcelExport_Action extends Vtiger_Action_Controller
{
    /**
     * Applies the CRM request validation and CSRF protection for this operation.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return bool Whether the requested condition is satisfied.
     */
    public function validateRequest(Vtiger_Request $request): bool { return $request->validateWriteAccess(); }
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request)
    {
        $module = $request->get('target'); WFSchema::table($module);
        WFAccess::module($module, (string)$request->get('template') === '1' ? 'Import' : 'Export');
    }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $module = $request->get('target'); $template = (string)$request->get('template') === '1';
        $path = tempnam(sys_get_temp_dir(), 'wf-xlsx-');
        if (!$path) { throw new RuntimeException('Temporäre Datei konnte nicht erstellt werden.'); }
        try {
            WFSpreadsheet::write($module, $path, $template);
            WFPage::download($path, $module . ($template ? '-Importvorlage' : '-Export') . '.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        } finally { unlink($path); }
    }
}
