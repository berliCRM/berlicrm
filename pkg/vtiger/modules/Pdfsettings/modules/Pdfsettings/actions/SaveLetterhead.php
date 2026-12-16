<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0.
 *************************************************************************************/

require_once 'include/InventoryPdfGenerator.php';

/** Save the global first-page and continuation-page PDF letterheads. */
class Pdfsettings_SaveLetterhead_Action extends Vtiger_Action_Controller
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
        $user = Users_Record_Model::getCurrentUserModel();
        try {
            InventoryPdfLetterheadSettings::save(
                $request->get('first_document_id'),
                $request->get('continuation_document_id'),
                $user->getId(),
                $request->getRaw('first_footer_height_mm'),
                $request->getRaw('continuation_footer_height_mm'),
                $request->getRaw('first_top_margin_mm'),
                $request->getRaw('continuation_top_margin_mm')
            );
        } catch (InvalidArgumentException $error) {
            if (in_array($error->getMessage(), ['LBL_LETTERHEAD_FOOTER_HEIGHT_INVALID', 'LBL_LETTERHEAD_TOP_MARGIN_INVALID'], true)) {
                throw new AppException(vtranslate($error->getMessage(), 'Pdfsettings'));
            }
            throw $error;
        }
        InventoryPdfLetterheadResolver::resetCache();

        $response = new Vtiger_Response();
        $response->setResult(array('success' => true));
        $response->emit();
    }
}
