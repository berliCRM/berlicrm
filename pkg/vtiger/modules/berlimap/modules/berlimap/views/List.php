<?php
/**
 * Provides the List component of the berlimap module.
 *
 * @package berlimap
 */

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License.
 * The Original Code is:  vtiger CRM Open Source.
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

/**
 * Implements the CRM berlimap list view component using the native CRM services.
 *
 * @package berlimap
 */
class berlimap_List_View extends Vtiger_Index_View {
	/**
	 * Stores list view entries for this component.
	 *
	 * @var mixed
	 */
	protected $listViewEntries = false;
	/**
	 * Stores list view count for this component.
	 *
	 * @var mixed
	 */
	protected $listViewCount = false;
	/**
	 * Stores list view links for this component.
	 *
	 * @var mixed
	 */
	protected $listViewLinks = false;
	/**
	 * Stores list view headers for this component.
	 *
	 * @var mixed
	 */
	protected $listViewHeaders = false;
	/**
	 * Stores google check for this component.
	 *
	 * @var mixed
	 */
	protected $googleCheck = true;

	/**
	 * Initializes the component and its CRM metadata.
	 */
	public function __construct() {
		parent::__construct();
	}

	/**
	 * Executes the authorized CRM operation and produces its response.
	 *
	 * @param Vtiger_Request $request Current authenticated CRM request.
	 * @return void No return value.
	 */
	public function process(Vtiger_Request $request) {
		$viewer = $this->getViewer($request);
		$moduleName = $request->getModule();
		$googleGeoApiKey = Settings_Google_Module_Model::getGoogleGeoApikey();

		// Check Google API Key
		if (!empty(trim($googleGeoApiKey))) {
			$this->googleCheck = Settings_Google_Module_Model::checkGoogleGeoApikey();
		}

		if (vtlib_isModuleActive('Google') && $this->googleCheck) {
			$this->handleActiveGoogleModule($request, $viewer, $googleGeoApiKey);
		} 
		else {
			$this->handleInactiveGoogleModule($viewer, $moduleName);
		}
	}

	/**
	 * Handles handle active google module for the berlimap module.
	 *
	 * @param Vtiger_Request $request Current authenticated CRM request.
	 * @param Vtiger_Viewer $viewer Viewer used by this operation.
	 * @param string $googleGeoApiKey Google geo api key used by this operation.
	 * @return mixed Result of the operation.
	 */
	private function handleActiveGoogleModule(Vtiger_Request $request, Vtiger_Viewer $viewer, string $googleGeoApiKey) {
		$moduleName = $request->getModule();
		$moduleModel = Vtiger_Module_Model::getInstance($moduleName);

		$modules = ['Accounts', 'Contacts', 'Leads'];
		$customViews = [];
        foreach ($modules as $module) {
            $candidate = Vtiger_Module_Model::getInstance($module);
            if (!$candidate || !$candidate->isActive() || !Users_Privileges_Model::getCurrentUserPrivilegesModel()->hasModulePermission($candidate->getId())
                || !Users_Privileges_Model::isPermitted($module, 'DetailView')) { continue; }
            $customViews[$module] = CustomView_Record_Model::getAll($module);
		}

		$viewer->assign('GEOAPIKEY', trim($googleGeoApiKey));
		$viewer->assign('CUSTOMVIEWSBYMODULE', $customViews);
        $target = $request->get('targetModule');
        $selectedModule = is_string($target) && isset($customViews[$target]) ? $target : array_key_first($customViews);
        $viewer->assign('VIEWID', '');
        if ($selectedModule !== null && !empty($customViews[$selectedModule])) {
            $views = array_values($customViews[$selectedModule]);
            $viewer->assign('VIEWID', $views[0]->getId());
        }
		$viewer->assign('VIEW', $request->get('view'));
		$viewer->assign('MODULE_MODEL', $moduleModel);
		$viewer->assign('CURRENT_USER_MODEL', Users_Record_Model::getCurrentUserModel());
		$viewer->view('index.tpl', $moduleName);
	}

	/**
	 * Handles handle inactive google module for the berlimap module.
	 *
	 * @param Vtiger_Viewer $viewer Viewer used by this operation.
	 * @param string $moduleName Module name used by this operation.
	 * @return mixed Result of the operation.
	 */
	private function handleInactiveGoogleModule(Vtiger_Viewer $viewer, string $moduleName) {
		if (!$this->googleCheck) {
			$viewer->assign('GOOGLEKEY_ERROR', true);
		}
		$viewer->assign('MODULE_NAME', $moduleName);
		$viewer->view('inactiveError.tpl', $moduleName);
	}

	/**
	 * Function to get the list of Script models to be included
	 * @param Vtiger_Request $request
	 * @return array - List of Vtiger_JsScript_Model instances
	 */
	public function getHeaderScripts(Vtiger_Request $request): array {
		$headerScriptInstances = parent::getHeaderScripts($request);
		if ($this->googleCheck) {
			$moduleName = $request->getModule();
			$mapScriptPath = "~/layouts/vlayout/modules/$moduleName/resources/MapWorkspace.js";
			$jsFileNames = [
				'modules.Vtiger.resources.List',
				$mapScriptPath,
				"~/layouts/vlayout/modules/$moduleName/resources/ol.js",
			];

			$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
			$mapScript = $jsScriptInstances[$mapScriptPath] ?? null;
			if ($mapScript) {
				$mapScript->set('version', substr(hash_file('sha256', $mapScript->getSrc()), 0, 12));
			}
			$headerScriptInstances = array_merge($headerScriptInstances, $jsScriptInstances);
		}
		return $headerScriptInstances;
	}

	/**
	 * Handles get header css for the berlimap module.
	 *
	 * @param Vtiger_Request $request Current authenticated CRM request.
	 * @return array Result values keyed by their identifiers.
	 */
	public function getHeaderCss(Vtiger_Request $request): array {
		$headerCssInstances = parent::getHeaderCss($request);
		$moduleName = $request->getModule();

		$cssFileNames = [
			"~/layouts/vlayout/modules/$moduleName/resources/css/ol.css",
            "~/layouts/vlayout/modules/$moduleName/resources/css/Map.css",
            "~/layouts/vlayout/modules/$moduleName/resources/css/Zoom.css",
            "~/layouts/vlayout/modules/$moduleName/resources/css/MapResults.css",
		];

		$cssInstances = $this->checkAndConvertCssStyles($cssFileNames);
		$headerCssInstances = array_merge($headerCssInstances, $cssInstances);

		return $headerCssInstances;
	}
}
