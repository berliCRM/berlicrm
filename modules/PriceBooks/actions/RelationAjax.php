<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class PriceBooks_RelationAjax_Action extends Vtiger_RelationAjax_Action {

    /**
     * Require edit access to the source book and read access to each linked item.
     * @param Vtiger_Request $request Relation mutation request.
     * @return void
     * @throws AppException On denied records, unexpected modes or invalid item lists.
     */
    public function checkPermission(Vtiger_Request $request) {
        $mode = $request->get('mode');
        $allowedModes = array('addListPrice', 'addRelation', 'deleteRelation', 'getRelatedListPageCount');
        $id = $request->get($mode === 'getRelatedListPageCount' ? 'record' : 'src_record');
        if (!in_array($mode, $allowedModes, true) || (!is_string($id) && !is_int($id))
            || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$id)
            || getSalesEntityType((int)$id) !== 'PriceBooks'
            || !Users_Privileges_Model::isPermitted('PriceBooks', $mode === 'getRelatedListPageCount' ? 'DetailView' : 'EditView', (int)$id)) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
        if ($mode === 'getRelatedListPageCount') {
            $related = $request->get('relatedModule');
            if (!in_array($related, array('Products', 'Services'), true)
                || !Users_Privileges_Model::isPermitted($related, 'DetailView')) { throw new AppException('LBL_PERMISSION_DENIED'); }
            return;
        }
        $related = $request->get('related_module');
        if (!in_array($related, array('Products', 'Services'), true)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $items = $mode === 'addListPrice' ? $request->get('relinfo') : $request->get('related_record_list');
        if (!is_array($items)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        foreach ($items as $item) {
            $itemId = $mode === 'addListPrice' ? (is_array($item) ? ($item['id'] ?? null) : null) : $item;
            if ((!is_string($itemId) && !is_int($itemId)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$itemId)
                || getSalesEntityType((int)$itemId) !== $related
                || !Users_Privileges_Model::isPermitted($related, 'DetailView', (int)$itemId)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        }
    }

    /**
     * @param Vtiger_Request $request Authorized relation request.
     * @return void
     */
	function process(Vtiger_Request $request) {
		$this->checkPermission($request);
		$mode = $request->get('mode');
		if(in_array($mode, array('addListPrice','addRelation','deleteRelation','getRelatedListPageCount'), true)) {
			$this->$mode($request);
			return;
		}
	}

	/**
	 * Function adds PriceBooks-Products Relation
	 * @param type $request
	 */
	function addListPrice($request) {
		$sourceModule = $request->getModule();
		$sourceRecordId = $request->get('src_record');
		$relatedModule =  $request->get('related_module');
		$relInfos = $request->get('relinfo');
		$relatedModule = $request->get('related_module');

		$sourceModuleModel = Vtiger_Module_Model::getInstance($sourceModule);
		$relatedModuleModel = Vtiger_Module_Model::getInstance($relatedModule);
		$relationModel = Vtiger_Relation_Model::getInstance($sourceModuleModel, $relatedModuleModel);
		foreach($relInfos as $relInfo) {
			$price = CurrencyField::convertToDBFormat($relInfo['price'], null, true);
			$relationModel->addListPrice($sourceRecordId, $relInfo['id'], $price);
		}
        $response = new Vtiger_Response();
        $response->setResult(true);
        $response->emit();
	}
	/*
	 * Function to add relation for specified source record id and related record id list
	 * @param <array> $request
	 */
	function addRelation($request) {
		$sourceModule = $request->getModule();
		$sourceRecordId = $request->get('src_record');

		$relatedModule = $request->get('related_module');
		$relatedRecordIdList = $request->get('related_record_list');

		$sourceModuleModel = Vtiger_Module_Model::getInstance($sourceModule);
		$relatedModuleModel = Vtiger_Module_Model::getInstance($relatedModule);
		$relationModel = Vtiger_Relation_Model::getInstance($sourceModuleModel, $relatedModuleModel);
		foreach($relatedRecordIdList as $relatedRecordId) {
			$relationModel->addRelation($sourceRecordId,$relatedRecordId,$listPrice);
		}
        $response = new Vtiger_Response();
        $response->setResult(true);
        $response->emit();
	}

	/**
	 * Function to delete the relation for specified source record id and related record id list
	 * @param <array> $request
	 */
	function deleteRelation($request) {
		$sourceModule = $request->getModule();
		$sourceRecordId = $request->get('src_record');

		$relatedModule = $request->get('related_module');
		$relatedRecordIdList = $request->get('related_record_list');

		$sourceModuleModel = Vtiger_Module_Model::getInstance($sourceModule);
		$relatedModuleModel = Vtiger_Module_Model::getInstance($relatedModule);
		$relationModel = PriceBooks_Relation_Model::getInstance($sourceModuleModel, $relatedModuleModel);
		foreach($relatedRecordIdList as $relatedRecordId) {
			$relationModel->deleteRelation($sourceRecordId,$relatedRecordId);
		}
        $response = new Vtiger_Response();
        $response->setResult(true);
        $response->emit();
	}
}
