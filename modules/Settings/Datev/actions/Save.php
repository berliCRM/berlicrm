<?php

class Settings_Datev_Save_Action extends Settings_Vtiger_Index_Action
{
    public function checkPermission(Vtiger_Request $request)
    {
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
        }
    }

    public function validateRequest(Vtiger_Request $request): bool
    {
        return $request->validateWriteAccess();
    }

    public function process(Vtiger_Request $request)
    {
        $values = array();
        foreach (array('advisor_number', 'client_number', 'fiscal_year_start', 'ledger_length',
            'base_currency', 'chart', 'origin_code', 'collective_debtor', 'shipping_account',
            'adjustment_account', 'vat_id_field', 'derive_debtor_from_account_no') as $name) {
            $values[$name] = $request->get($name);
        }
        $mappings = $request->get('tax_mappings');
        if (!is_array($mappings)) {
            $mappings = array();
        }
        $user = Users_Record_Model::getCurrentUserModel();
        Settings_Datev_Module_Model::saveSettings($values, $mappings, $user->getId());
        header('Location: '.Settings_Datev_Module_Model::INDEX_URL.'&saved=1');
    }
}
