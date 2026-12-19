<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Verteiler_deleteDuplicates_Action extends Vtiger_Action_Controller {
    public function checkPermission(Vtiger_Request $request) {
        $user = Users_Privileges_Model::getCurrentUserPrivilegesModel();
        if (!$user->isPermitted('Verteiler', 'Delete', $request->get('record'))) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
        }
    }

    public function validateRequest(Vtiger_Request $request): bool {
        return $request->validateWriteAccess();
    }

    public function process(Vtiger_Request $request) {
        $recordId = (int) $request->get('record');
        $automatic = (string) $request->get('autodelete') === '1';
        $selected = $request->get('del');
        $response = new Vtiger_Response();
        try {
            $list = Vtiger_Record_Model::getInstanceById($recordId, 'Verteiler');
            $deleted = $list->removeDuplicates($automatic, is_array($selected) ? $selected : []);
            if (!$request->isAjax()) {
                header('Location: index.php?module=Verteiler&relatedModule=Contacts&view=Detail&record='
                    . $recordId . '&mode=showRelatedList&tab_label=Contacts');
                return;
            }
            $response->setResult(['removed' => $deleted]);
        } catch (AppException $error) {
            $response->setError($error->getMessage());
        }
        $response->emit();
    }
}
