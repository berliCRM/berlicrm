<?php

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

class Settings_LayoutEditor_Index_View extends Settings_Vtiger_Index_View {

	function __construct() {
		$this->exposeMethod('showFieldLayout');
		$this->exposeMethod('showRelatedListLayout');
	}

	public function process(Vtiger_Request $request): void{
		$mode = $request->getMode();
		if($this->isMethodExposed($mode)) {
			$this->invokeExposedMethod($mode, $request);
		}else {
			//by default show field layout
			$this->showFieldLayout($request);
		}
	}

	public function showFieldLayout(Vtiger_Request $request): void{
		global $adb;
		$sourceModule = $request->get('sourceModule');
		$supportedModulesList = Settings_LayoutEditor_Module_Model::getSupportedModules();

		if(empty($sourceModule)) {
			//To get the first element
			$sourceModule = reset($supportedModulesList);
		}
		$moduleModel = Settings_LayoutEditor_Module_Model::getInstanceByName($sourceModule);
		$fieldModels = $moduleModel->getFields();
		$blockModels = $moduleModel->getBlocks();
		$sqltypes=array();

		$blockIdFieldMap = array();
		$inactiveFields = array();
		foreach($fieldModels as $fieldModel) {
			$blockIdFieldMap[$fieldModel->getBlockId()][$fieldModel->getName()] = $fieldModel;
			if(!$fieldModel->isActiveField()) {
				$inactiveFields[$fieldModel->getBlockId()][$fieldModel->getId()] = vtranslate($fieldModel->get('label'), $sourceModule);
			}
			
			if ($fieldModel->column!="") {
				$q = "SHOW fields FROM {$fieldModel->table} WHERE field = '{$fieldModel->column}'";
				$res = $adb->query($q);
				$row = $adb->fetchByAssoc($res,-1,false);
				$sqltypes[$fieldModel->getName()] = $row["type"];
			}
		}

		foreach($blockModels as $blockLabel => $blockModel) {
			$fieldModelList = $blockIdFieldMap[$blockModel->get('id')];
			$blockModel->setFields($fieldModelList);
		}

		$qualifiedModule = $request->getModule(false);

		$viewer = $this->getViewer($request);
		$viewer->assign('SQLTYPES', $sqltypes);
		$viewer->assign('SELECTED_MODULE_NAME', $sourceModule);
		require_once 'modules/Vtiger/models/KanbanConfig.php';
		$viewer->assign('KANBAN_SUPPORTED', Vtiger_KanbanConfig_Model::supports($sourceModule));
		$viewer->assign('SUPPORTED_MODULES',$supportedModulesList);
		$viewer->assign('SELECTED_MODULE_MODEL', $moduleModel);
		$viewer->assign('BLOCKS',$blockModels);
		$viewer->assign('ADD_SUPPORTED_FIELD_TYPES', $moduleModel->getAddSupportedFieldTypes());
		$viewer->assign('USER_MODEL', Users_Record_Model::getCurrentUserModel());
		$viewer->assign('QUALIFIED_MODULE', $qualifiedModule);
		$viewer->assign('IN_ACTIVE_FIELDS', $inactiveFields);
		$viewer->view('Index.tpl',$qualifiedModule);
	}

    /**
     * Add the shared Kanban settings editor alongside the existing layout editor.
     * @param Vtiger_Request $request Current settings page request.
     * @return array<Vtiger_JsScript_Model> Header script models.
     */
    public function getHeaderScripts(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderScripts($request), $this->checkAndConvertJsScripts(array('modules.Settings.LayoutEditor.resources.KanbanSettings')));
    }

    /**
     * Load styles scoped to the Kanban configuration tab.
     * @param Vtiger_Request $request Current settings page request.
     * @return array Header stylesheet models.
     */
    public function getHeaderCss(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderCss($request), $this->checkAndConvertCssStyles(array('~/layouts/vlayout/modules/Settings/LayoutEditor/resources/KanbanSettings.css')));
    }

	public function showRelatedListLayout(Vtiger_Request $request): void{
		$sourceModule = $request->get('sourceModule');
		$supportedModulesList = Settings_LayoutEditor_Module_Model::getSupportedModules();

		if(empty($sourceModule)) {
			//To get the first element
			$moduleInstance = reset($supportedModulesList);
			$sourceModule = $moduleInstance->getName();
		}
		$moduleModel = Settings_LayoutEditor_Module_Model::getInstanceByName($sourceModule);
		$relatedModuleModels = $moduleModel->getRelations();

		$qualifiedModule = $request->getModule(false);
		$viewer = $this->getViewer($request);

		$viewer->assign('SELECTED_MODULE_NAME', $sourceModule);
		$viewer->assign('RELATED_MODULES',$relatedModuleModels);
		$viewer->assign('MODULE_MODEL', $moduleModel);
		$viewer->assign('QUALIFIED_MODULE', $qualifiedModule);
		$viewer->view('RelatedList.tpl',$qualifiedModule);
	}

}
