<?php
/**
 * Provides the ExcelImport component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Spreadsheet.php';
require_once 'modules/WFProperties/lib/Audit.php';
/**
 * Implements the CRM wfproperties excel import action component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties_ExcelImport_Action extends Vtiger_Action_Controller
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
        WFAccess::module($module, 'Import'); WFAccess::module($module, 'CreateView');
    }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $module = $request->get('target');
        foreach ($_SESSION['wf_imports'] ?? [] as $key => $batch) {
            if ($batch['expires'] < time()) { unset($_SESSION['wf_imports'][$key]); }
        }
        if ($request->get('step') === 'preview') {
            $file = $_FILES['spreadsheet'] ?? null;
            if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
                || filesize($file['tmp_name']) > 10 * 1024 * 1024 || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
                throw new AppException('Gültige XLSX-Datei bis 10 MB hochladen.');
            }
            $rows = WFSpreadsheet::read($file['tmp_name'], $module);
            $token = bin2hex(random_bytes(24));
            // Keep at most five previews in the user's own authenticated session.
            if (count($_SESSION['wf_imports'] ?? []) >= 5) { array_shift($_SESSION['wf_imports']); }
            $_SESSION['wf_imports'][$token] = ['module' => $module, 'expires' => time() + 1800, 'rows' => $rows, 'committed' => false];
        } elseif ($request->get('step') === 'commit') {
            $token = (string)$request->get('batch');
            $batch = $_SESSION['wf_imports'][$token] ?? null;
            if (!$batch || $batch['module'] !== $module || $batch['expires'] < time() || $batch['committed']) { throw new AppException('Importprüfung ist abgelaufen oder wurde bereits ausgeführt.'); }
            // Consume before writing: a retry cannot re-run the batch after a partial failure.
            $_SESSION['wf_imports'][$token]['committed'] = true;
            foreach ($batch['rows'] as $index => $row) {
                if ($row['status'] !== 'Neu') { continue; }
                try {
                    $record = WFSpreadsheet::createRecord($module, $row['data']);
                    $_SESSION['wf_imports'][$token]['rows'][$index]['status'] = 'Importiert';
                    WFAudit::append($module, (int)$record->getId(), 'excel.imported', ['line' => $row['line']]);
                } catch (Exception $e) {
                    $_SESSION['wf_imports'][$token]['rows'][$index]['status'] = 'Fehler';
                    $_SESSION['wf_imports'][$token]['rows'][$index]['error'] = $e->getMessage();
                }
            }
        } else { throw new AppException('Ungültiger Importschritt.'); }
        header('Location: index.php?module=' . $module . '&view=Excel&target=' . $module . '&batch=' . $token);
    }
}
