<?php

require_once 'modules/Reports/models/DatevExporter.php';
require_once 'modules/Reports/models/DatevDocumentPackage.php';

class Reports_DatevExport_Action extends Vtiger_Action_Controller
{
    public function validateRequest(Vtiger_Request $request): bool
    {
        return $request->validateWriteAccess();
    }

    public function checkPermission(Vtiger_Request $request)
    {
        $report = Reports_Record_Model::getInstanceById((int) $request->get('record'));
        $privileges = Users_Privileges_Model::getCurrentUserPrivilegesModel();
        $reportsModule = Reports_Module_Model::getInstance('Reports');
        $invoiceModule = Vtiger_Module_Model::getInstance('Invoice');
        $accountsModule = Vtiger_Module_Model::getInstance('Accounts');
        if (!$report || $report->getPrimaryModule() !== 'Invoice'
            || (!$privileges->hasModulePermission($reportsModule->getId()) && !$report->isEditable())
            || !$privileges->hasModulePermission($invoiceModule->getId())
            || !$privileges->hasModulePermission($accountsModule->getId())) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
        }
    }

    public function process(Vtiger_Request $request)
    {
        if ((string) $request->get('accept_beta') !== '1') {
            throw new AppException(vtranslate('LBL_DATEV_BETA_CONFIRM_REQUIRED', 'Reports'));
        }
        if (!class_exists('ZipArchive')) {
            throw new AppException(vtranslate('LBL_DATEV_ZIP_REQUIRED', 'Reports'));
        }
        $reportId = (int) $request->get('record');
        $periodFrom = (string) $request->get('period_from');
        $periodTo = (string) $request->get('period_to');
        $allowReexport = $request->get('allow_reexport') === '1';
        $exporter = new Reports_DatevExporter_Model();
        $data = $exporter->export($reportId, $periodFrom, $periodTo, $allowReexport);
        $canonicalDocumentGuids = $exporter->getCanonicalDocumentGuids(array_keys($data['invoices']));
        $documents = Reports_DatevDocumentPackage_Model::documentsForInvoices(
            $data['invoices'], $canonicalDocumentGuids
        );
        $documentGuids = array();
        foreach ($documents as $invoiceId => $document) {
            $documentGuids[$invoiceId] = $document['guid'];
        }
        $data['csv'] = $exporter->renderCsvWithDocumentLinks(
            $data['rows'], $periodFrom, $periodTo, $documentGuids
        );
        $documentXml = Reports_DatevDocumentPackage_Model::documentXml($documents);

        $tempDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'berlicrm-datev-'.bin2hex(random_bytes(8));
        if (!mkdir($tempDirectory, 0700) && !is_dir($tempDirectory)) {
            throw new RuntimeException('Could not create DATEV export directory.');
        }
        $csvName = 'EXTF_Buchungsstapel_'.str_replace('-', '', $periodFrom).'_'.str_replace('-', '', $periodTo).'.csv';
        $debtorCsvName = 'EXTF_Debitoren_Kreditoren_'.str_replace('-', '', $periodFrom).'_'.str_replace('-', '', $periodTo).'.csv';
        $zipName = 'DATEV_Export_'.str_replace('-', '', $periodFrom).'_'.str_replace('-', '', $periodTo).'.zip';
        $zipPath = $tempDirectory.DIRECTORY_SEPARATOR.$zipName;
        try {
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('Could not create DATEV ZIP archive.');
            }
            if (!$zip->addFromString($csvName, $data['csv'])
                || !$zip->addFromString($debtorCsvName, $data['debtor_csv'])
                || !$zip->addFromString('document.xml', $documentXml)) {
                $zip->close();
                throw new RuntimeException('Could not add DATEV metadata to the ZIP archive.');
            }
            $packageBytes = strlen($data['csv']) + strlen($data['debtor_csv']) + strlen($documentXml);
            require_once 'modules/Invoice/pdfcreator.php';
            foreach ($data['invoices'] as $invoiceId => $invoice) {
                ob_start();
                try {
                    $pdfName = createpdffile($invoiceId, 'save', $tempDirectory.DIRECTORY_SEPARATOR, $invoiceId, 'pdf');
                } finally {
                    ob_end_clean();
                }
                $source = $tempDirectory.DIRECTORY_SEPARATOR.$invoiceId.'_'.$pdfName;
                if (!is_string($pdfName) || $pdfName === '' || !is_file($source) || filesize($source) === 0) {
                    $zip->close();
                    throw new RuntimeException('PDF generation failed for invoice '.$invoice['invoice_no'].'.');
                }
                $pdfBytes = filesize($source);
                if ($pdfBytes > Reports_DatevDocumentPackage_Model::MAX_PDF_BYTES) {
                    $zip->close();
                    throw new RuntimeException('Invoice PDF exceeds the DATEV limit of 20 MB: '.$invoice['invoice_no']);
                }
                $packageBytes += $pdfBytes;
                if ($packageBytes > Reports_DatevDocumentPackage_Model::MAX_PACKAGE_BYTES) {
                    $zip->close();
                    throw new RuntimeException('DATEV document package exceeds the limit of 465 MB.');
                }
                $target = $documents[$invoiceId]['filename'];
                if (!$zip->addFile($source, $target)) {
                    $zip->close();
                    throw new RuntimeException('Could not add invoice PDF to DATEV ZIP: '.$invoice['invoice_no']);
                }
            }
            if (!$zip->close() || !is_file($zipPath)) {
                throw new RuntimeException('Could not finalize DATEV ZIP archive.');
            }
            $user = Users_Record_Model::getCurrentUserModel();
            $exporter->recordExport(
                $reportId,
                $periodFrom,
                $periodTo,
                $zipName,
                $data['csv'],
                array_keys($data['invoices']),
                count($data['rows']),
                $user->getId(),
                $documentGuids
            );
            header('Content-Type: application/zip');
            header('Content-Length: '.filesize($zipPath));
            header('Content-Disposition: attachment; filename="'.$zipName.'"');
            header('Cache-Control: private, no-store, max-age=0');
            readfile($zipPath);
        } finally {
            if (is_dir($tempDirectory)) {
                foreach (scandir($tempDirectory) as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $path = $tempDirectory.DIRECTORY_SEPARATOR.$entry;
                    if (is_file($path) || is_link($path)) {
                        unlink($path);
                    }
                }
                rmdir($tempDirectory);
            }
        }
    }

}
