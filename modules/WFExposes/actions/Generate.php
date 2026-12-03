<?php
/**
 * Provides the Generate component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Expose.php';
require_once 'modules/WFProperties/lib/Docx.php';
require_once 'modules/WFProperties/lib/Page.php';
require_once 'modules/WFProperties/lib/Audit.php';

/**
 * Implements the CRM wfexposes generate action component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFExposes_Generate_Action extends Vtiger_Action_Controller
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
        WFAccess::record('WFExposes', $request->get('record'));
        WFAccess::module('WFExposes', 'Export');
        WFAccess::module('WFProperties', 'Export');
    }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $format = $request->get('format');
        if (!in_array($format, ['docx', 'pdf'], true)) { throw new AppException('Unbekanntes Ausgabeformat.'); }
        $id = (int)$request->get('record');
        $result = WFExpose::load($id);
        $path = tempnam(sys_get_temp_dir(), 'wf-expose-');
        if (!$path) { throw new RuntimeException('Temporäre Datei konnte nicht erstellt werden.'); }
        try {
            if ($format === 'docx') {
                WFDocx::write($result['html'], $path);
                $type = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            } else {
                if (!class_exists('TCPDF')) { throw new RuntimeException('Die im berliCRM enthaltene TCPDF-Bibliothek ist nicht verfügbar.'); }
                $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
                $pdf->setPrintHeader(false); $pdf->setPrintFooter(false);
                $pdf->SetMargins(20, 20, 20); $pdf->SetAutoPageBreak(true, 20);
                $pdf->SetFont('dejavusans', '', 10); $pdf->AddPage();
                $pdf->writeHTML($result['html']);
                $pdf->Output($path, 'F');
                $type = 'application/pdf';
            }
            $details = ['format' => $format, 'sha256' => hash_file('sha256', $path), 'object_id' => $result['object_id'], 'template_id' => $result['template_id']];
            WFAudit::append('WFExposes', $id, 'expose.generated', $details);
            WFAudit::append('WFProperties', (int)$result['object_id'], 'expose.generated', ['expose_id' => $id] + $details);
            WFPage::download($path, 'Expose-' . $id . '.' . $format, $type);
        } finally { unlink($path); }
    }
}
