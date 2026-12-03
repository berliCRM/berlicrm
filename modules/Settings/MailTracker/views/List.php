<?php
/**
 * Administrator-only mail history list and detail view; contains no sending or retry actions.
 *
 * @package berliCRM.MailTracker
 */
class Settings_MailTracker_List_View extends Settings_Vtiger_Index_View {
    /**
     * Returns the localized page title.
     *
     * @param Vtiger_Request $request Current request.
     * @return string
     */
    public function getPageTitle(Vtiger_Request $request): string {
        return vtranslate('LBL_MAIL_TRACKER',$request->getModule(false));
    }

    /**
     * Renders escaped metadata after enforcing admin access, including direct detail requests.
     * Parses submitted dates in the user's format while retaining ISO dates in list/export URLs.
     * Rejected dates remain visible for correction and prevent loading an unfiltered result set.
     *
     * @param Vtiger_Request $request Current request.
     * @return void
     */
    public function process(Vtiger_Request $request) {
        $this->checkPermission($request);
        Settings_MailTracker_Module_Model::requireAdmin();
        $viewer=$this->getViewer($request);
        $qualified=$request->getModule(false);
        $viewer->assign('QUALIFIED_MODULE',$qualified);
        $error=''; $detail=null; $data=array('rows'=>array(),'total'=>0,'page'=>1,'pages'=>1,'first'=>0,'last'=>0);
        $input=array();
        foreach (array('status','source','from','to','recipient','subject','workflow','user','run') as $key) $input[$key]=$request->get($key);
        $dateFormat=Settings_MailTracker_Module_Model::userDateFormat();
        $filters=Settings_MailTracker_Module_Model::filters($input,$request->get('dates')==='user'?$dateFormat:null);
        $dateErrors=Settings_MailTracker_Module_Model::invalidDateFilters($input,$filters);
        $dateValues=Settings_MailTracker_Module_Model::displayDates($filters,$dateFormat);
        $dateMessage=sprintf(vtranslate('LBL_MT_INVALID_DATE',$qualified),$dateFormat);
        if ($dateErrors) {
            $error=$dateMessage;
            foreach ($dateErrors as $key=>$unused) $dateValues[$key]=is_scalar($input[$key])?substr(trim((string)$input[$key]),0,80):'';
        }
        try {
            if (!$error) {
                if ($request->get('mode')==='detail') $detail=Settings_MailTracker_Module_Model::detail($request->get('kind'),$request->get('id'));
                else $data=Settings_MailTracker_Module_Model::page($filters,(int)$request->get('page'));
            }
        } catch (Throwable $exception) {
            $error=vtranslate('LBL_MT_UNAVAILABLE',$qualified);
        }
        $viewer->assign('MT_FILTERS',$filters);
        $viewer->assign('MT_DATE_FORMAT',$dateFormat);
        $viewer->assign('MT_DATE_VALUES',$dateValues);
        $viewer->assign('MT_DATE_ERRORS',$dateErrors);
        $viewer->assign('MT_DATE_ERROR_MESSAGE',$dateMessage);
        $viewer->assign('MT_DATA',$data);
        $viewer->assign('MT_DETAIL',$detail);
        $viewer->assign('MT_ERROR',$error);
        $viewer->assign('MT_PDF_LIMIT',Settings_MailTracker_Module_Model::PDF_LIMIT);
        $viewer->assign('MT_PDF_LIMIT_WARNING',$request->get('exportError')==='pdf-limit');
        $base=Settings_MailTracker_Module_Model::URL.'&'.http_build_query($filters);
        $viewer->assign('MT_PREVIOUS',$base.'&page='.max(1,$data['page']-1));
        $viewer->assign('MT_NEXT',$base.'&page='.($data['page']+1));
        $viewer->assign('MT_BACK',Settings_MailTracker_Module_Model::URL);
        $export='index.php?module=MailTracker&parent=Settings&action=Export&'.http_build_query($filters);
        $viewer->assign('MT_EXPORT_CSV',$export.'&format=csv');
        $viewer->assign('MT_EXPORT_PDF',$export.'&format=pdf');
        $viewer->view('List.tpl',$qualified);
    }

    /**
     * Loads modal history browsing and the permission-checked CRM email preview.
     *
     * @param Vtiger_Request $request Current request.
     * @return array Script models.
     */
    public function getHeaderScripts(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderScripts($request),$this->checkAndConvertJsScripts(array('modules.Settings.MailTracker.resources.List')));
    }

    /**
     * Loads styles scoped to the mail detail modal and shared detail fragment.
     *
     * @param Vtiger_Request $request Current request.
     * @return array Stylesheet models for the page header.
     */
    public function getHeaderCss(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderCss($request), $this->checkAndConvertCssStyles(array('~/layouts/vlayout/modules/Settings/MailTracker/resources/Detail.css')));
    }
}
