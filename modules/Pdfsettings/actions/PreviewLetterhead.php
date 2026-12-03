<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0.
 *************************************************************************************/
require_once 'modules/Pdfsettings/models/LetterheadPreview.php';

/** Administrator-only, read-only PDF preview of the two current (possibly unsaved) selections. */
class Pdfsettings_PreviewLetterhead_Action extends Vtiger_Action_Controller
{
    public function checkPermission(Vtiger_Request $request)
    {
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
        }
    }

    public function validateRequest(Vtiger_Request $request): bool
    {
        // POST and CSRF are required even though the preview never persists settings.
        return $request->validateWriteAccess();
    }

    public function process(Vtiger_Request $request)
    {
        $this->checkPermission($request);
        $documents = array();
        foreach (array('first_document_id', 'continuation_document_id') as $field) {
            $value = $request->get($field);
            if ($value === null || $value === '' || $value === 0 || $value === '0') { $id = 0; }
            elseif (!is_scalar($value) || !preg_match('/\A[1-9][0-9]*\z/', (string)$value)
                || (string)(int)$value !== (string)$value) {
                throw new AppException(vtranslate('LBL_LETTERHEAD_PREVIEW_INVALID_ID', 'Pdfsettings'));
            } else { $id = (int)$value; }
            if ($id > 0 && !Users_Privileges_Model::isPermitted('Documents', 'DetailView', $id)) {
                throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
            }
            $document = InventoryPdfLetterheadResolver::resolveDocument($id);
            if (!$document['valid']) { throw new AppException($document['message']); }
            $documents[$field] = $document;
        }
        if (!$documents['first_document_id']['id'] && !$documents['continuation_document_id']['id']) {
            throw new AppException(vtranslate('LBL_LETTERHEAD_PREVIEW_SELECT', 'Pdfsettings'));
        }
        $pdf = Pdfsettings_LetterheadPreview_Model::create(
            $documents['first_document_id'], $documents['continuation_document_id'],
            array('title' => vtranslate('LBL_LETTERHEAD_PREVIEW_TITLE', 'Pdfsettings'),
                'first_empty' => vtranslate('LBL_LETTERHEAD_PREVIEW_FIRST_EMPTY', 'Pdfsettings'),
                'continuation_empty' => vtranslate('LBL_LETTERHEAD_PREVIEW_CONTINUATION_EMPTY', 'Pdfsettings'))
        );
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="briefbogen-vorschau.pdf"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $pdf;
    }
}
