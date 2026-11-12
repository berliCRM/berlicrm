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
        $filters=Settings_MailTracker_Module_Model::filters($input);
        try {
            if ($request->get('mode')==='detail') $detail=Settings_MailTracker_Module_Model::detail($request->get('kind'),$request->get('id'));
            else $data=Settings_MailTracker_Module_Model::page($filters,(int)$request->get('page'));
        } catch (Throwable $exception) {
            $error=vtranslate('LBL_MT_UNAVAILABLE',$qualified);
        }
        $viewer->assign('MT_FILTERS',$filters);
        $viewer->assign('MT_DATA',$data);
        $viewer->assign('MT_DETAIL',$detail);
        $viewer->assign('MT_ERROR',$error);
        $base=Settings_MailTracker_Module_Model::URL.'&'.http_build_query($filters);
        $viewer->assign('MT_PREVIOUS',$base.'&page='.max(1,$data['page']-1));
        $viewer->assign('MT_NEXT',$base.'&page='.($data['page']+1));
        $viewer->assign('MT_BACK',Settings_MailTracker_Module_Model::URL);
        $viewer->view('List.tpl',$qualified);
    }

    /**
     * Loads only the handler for the existing CRM email preview.
     *
     * @param Vtiger_Request $request Current request.
     * @return array Script models.
     */
    public function getHeaderScripts(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderScripts($request),$this->checkAndConvertJsScripts(array('modules.Settings.MailTracker.resources.List')));
    }
}
