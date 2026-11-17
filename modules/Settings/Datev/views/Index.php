<?php

class Settings_Datev_Index_View extends Settings_Vtiger_Index_View
{
    public function process(Vtiger_Request $request)
    {
        $qualifiedModule = $request->getModule(false);
        Settings_Datev_Module_Model::ensureSchema();
        $viewer = $this->getViewer($request);
        $viewer->assign('QUALIFIED_MODULE', $qualifiedModule);
        $viewer->assign('SETTINGS', Settings_Datev_Module_Model::getSettings());
        $viewer->assign('TAX_MAPPINGS', Settings_Datev_Module_Model::getTaxMappings());
        $viewer->assign('DATEV_PRESETS', Settings_Datev_Module_Model::getPresets());
        $viewer->assign('SAVED', $request->get('saved') === '1');
        $viewer->view('Index.tpl', $qualifiedModule);
    }

    public function getHeaderScripts(Vtiger_Request $request): array
    {
        return array_merge(
            parent::getHeaderScripts($request),
            $this->checkAndConvertJsScripts(array('modules.Settings.Datev.resources.Index'))
        );
    }
}
