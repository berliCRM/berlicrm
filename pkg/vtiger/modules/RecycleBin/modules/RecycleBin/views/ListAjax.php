<?php
/**
 * Dispatches recycle-bin pagination requests with compatible view lifecycle signatures.
 * @package RecycleBin
 */
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

/** Dispatches recycle-bin pagination requests with compatible view lifecycle signatures. */
class RecycleBin_ListAjax_View extends RecycleBin_List_View {

	/**
	 * Initialize the native controller and exposed methods.
	 * @return void
	 */
	function __construct() {
		parent::__construct();
		$this->exposeMethod('getPageCount');
		$this->exposeMethod('getRecordsCount');
	}

	/**
	 * Prepare the view or action using the Core lifecycle contract.
	 * @param Vtiger_Request $request Authenticated CRM request.
	 * @param bool $display Whether preprocessing output is displayed.
	 * @return void
	 */
	public function preProcess(Vtiger_Request $request, bool $display = true): void {
		return;
	}

	/**
	 * Complete the view or action using the Core lifecycle contract.
	 * @param Vtiger_Request $request Authenticated CRM request.
	 * @return void
	 */
	public function postProcess(Vtiger_Request $request): void {
		return;
	}

	/**
	 * Dispatch the authenticated recycle-bin request.
	 * @param Vtiger_Request $request Authenticated CRM request.
	 * @return void
	 */
	function process(Vtiger_Request $request) {
		$mode = $request->get('mode');
		if(!empty($mode)) {
			$this->invokeExposedMethod($mode, $request);
			return;
		}
	}
}