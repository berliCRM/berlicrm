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
     * Expose only the native page-count and selection-count methods.
     *
     * @return void
     */
	function __construct() {
		parent::__construct();
		$this->exposeMethod('getPageCount');
		$this->exposeMethod('getRecordsCount');
	}

    /**
     * Omit the full page shell for an AJAX count request.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @param bool $display Native lifecycle argument; no shell is rendered.
     * @return void
     */
	public function preProcess(Vtiger_Request $request, bool $display = true): void {
		return;
	}

    /**
     * Omit footer rendering for an AJAX count request.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     */
	public function postProcess(Vtiger_Request $request): void {
		return;
	}

    /**
     * Dispatch an exposed count method with its own access and filter validation.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     * @throws RuntimeException If the filtered count query fails.
     */
	function process(Vtiger_Request $request) {
		$mode = $request->get('mode');
		if(!empty($mode)) {
			$this->invokeExposedMethod($mode, $request);
			return;
		}
	}
}