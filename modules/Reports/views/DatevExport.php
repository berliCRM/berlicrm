<?php

require_once 'modules/Reports/models/DatevExporter.php';

class Reports_DatevExport_View extends Vtiger_Index_View
{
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
        $reportId = (int) $request->get('record');
        $periodFrom = $request->get('period_from');
        $periodTo = $request->get('period_to');
        if (!$periodFrom || !$periodTo) {
            $periodFrom = date('Y-m-01');
            $periodTo = date('Y-m-t');
        }
        $exporter = new Reports_DatevExporter_Model();
        $preview = $exporter->preview($reportId, $periodFrom, $periodTo);
        $viewer = $this->getViewer($request);
        $viewer->assign('MODULE', 'Reports');
        $viewer->assign('RECORD_ID', $reportId);
        $viewer->assign('REPORT_MODEL', Reports_Record_Model::getInstanceById($reportId));
        $viewer->assign('PERIOD_FROM', $periodFrom);
        $viewer->assign('PERIOD_TO', $periodTo);
        $viewer->assign('PREVIEW', $preview);
        $viewer->assign('DATEV_SETTINGS_URL', Settings_Datev_Module_Model::INDEX_URL);
        $viewer->view('DatevExport.tpl', 'Reports');
    }
}
