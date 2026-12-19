<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Verteiler_findDuplicatesMenuAjax_View extends Vtiger_IndexAjax_View {
    public function checkPermission(Vtiger_Request $request) {
        $user = Users_Privileges_Model::getCurrentUserPrivilegesModel();
        if (!$user->isPermitted('Verteiler', 'DetailView', $request->get('record'))) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
        }
    }

    public function process(Vtiger_Request $request) {
        $recordId = (int) $request->get('record');
        $viewer = $this->getViewer($request);
        $viewer->assign('RECORD', $recordId);
        $viewer->assign('MODULE', 'Verteiler');
        $viewer->assign('CAN_REMOVE_DUPLICATES', Users_Privileges_Model::getCurrentUserPrivilegesModel()
            ->isPermitted('Verteiler', 'Delete', $recordId));

        try {
            $list = Vtiger_Record_Model::getInstanceById($recordId, 'Verteiler');
            $groups = [];
            foreach ($list->getDuplicateGroups() as $members) {
                $groups[] = [
                    'members' => $members,
                    'sameContact' => count(array_unique(array_column($members, 'crmid'))) === 1,
                ];
            }
            $viewer->assign('DUPLICATE_GROUPS', $groups);
        } catch (AppException $error) {
            $viewer->assign('DUPLICATE_ERROR', $error->getMessage());
        }

        echo $viewer->view('findDuplicatesMenu.tpl', 'Verteiler', true);
    }
}
