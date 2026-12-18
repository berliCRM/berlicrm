<?php
/* +**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 * ********************************************************************************** */

class Settings_MailConverter_SaveFolders_Action extends Settings_Vtiger_Index_Action {

    public function process(Vtiger_Request $request) {
        $recordId = $request->get('record');
        $qualifiedModuleName = $request->getModule(false);
        $checkedFolders = $request->get('folders');
        $response = new Vtiger_Response();
        $folders = is_array($checkedFolders) ? $checkedFolders : explode(',', (string)$checkedFolders);
        try {
            Settings_MailConverter_Module_Model::updateFolders($recordId, $folders);
            $response->setResult([
                'message' => vtranslate('LBL_SAVED_SUCCESSFULLY', $qualifiedModuleName),
                'id' => $recordId,
            ]);
        } catch (Throwable $exception) {
            $response->setError(vtranslate('LBL_SCAN_FOLDERS_SAVE_FAILED', $qualifiedModuleName));
        }

        $response->emit();
        }

}

?>
