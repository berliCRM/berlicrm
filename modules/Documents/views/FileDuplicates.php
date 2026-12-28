<?php

class Documents_FileDuplicates_View extends Vtiger_Index_View
{
    public function checkPermission(Vtiger_Request $request)
    {
        if (!Users_Privileges_Model::isPermitted('Documents', 'DetailView')) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
        return true;
    }

    public function process(Vtiger_Request $request)
    {
        $db = PearDatabase::getInstance();
        $module = Vtiger_Module_Model::getInstance('Documents');
        $accessJoin = CRMEntity::getInstance('Documents')
            ->getNonAdminAccessControlQuery('Documents', vglobal('current_user'));
        $visibleFiles = "FROM vtiger_notes
            INNER JOIN vtiger_crmentity ON vtiger_crmentity.crmid = vtiger_notes.notesid
            INNER JOIN vtiger_seattachmentsrel ON vtiger_seattachmentsrel.crmid = vtiger_notes.notesid
            INNER JOIN vtiger_attachments ON vtiger_attachments.attachmentsid = vtiger_seattachmentsrel.attachmentsid
            $accessJoin
            WHERE vtiger_crmentity.deleted = 0 AND vtiger_notes.filelocationtype = 'I'
                AND vtiger_notes.filestatus = 1 AND vtiger_attachments.sha256 IS NOT NULL";

        $page = max(1, (int) $request->get('page'));
        $pageSize = 20;
        $page = min($page, intdiv(PHP_INT_MAX, $pageSize));
        $offset = ($page - 1) * $pageSize;
        $limit = $pageSize + 1;
        $result = $db->pquery(
            "SELECT vtiger_attachments.sha256 $visibleFiles
             GROUP BY vtiger_attachments.sha256 HAVING COUNT(DISTINCT vtiger_notes.notesid) > 1
             ORDER BY vtiger_attachments.sha256 LIMIT $limit OFFSET $offset",
            []
        );
        if (!$result) {
            throw new AppException('LBL_FILE_DUPLICATES_UNAVAILABLE');
        }
        $hashes = [];
        while ($row = $db->fetchByAssoc($result, -1, false)) {
            $hashes[] = $row['sha256'];
        }
        $hasNextPage = count($hashes) > $pageSize;
        if ($hasNextPage) {
            array_pop($hashes);
        }

        $groups = [];
        $title = $module->getField('notes_title');
        $filename = $module->getField('filename');
        $showTitle = $title && $title->isViewableInDetailView();
        $showFilename = $filename && $filename->isViewableInDetailView();
        if ($hashes) {
            $titleColumn = $showTitle ? 'vtiger_notes.title' : 'NULL';
            $filenameColumn = $showFilename ? 'vtiger_notes.filename' : 'NULL';
            $placeholders = generateQuestionMarks($hashes);
            $result = $db->pquery(
                "SELECT DISTINCT vtiger_attachments.sha256, vtiger_notes.notesid,
                    $titleColumn AS title, $filenameColumn AS filename
                 $visibleFiles AND vtiger_attachments.sha256 IN ($placeholders)
                 ORDER BY vtiger_attachments.sha256, vtiger_notes.notesid",
                $hashes
            );
            if (!$result) {
                throw new AppException('LBL_FILE_DUPLICATES_UNAVAILABLE');
            }
            while ($row = $db->fetchByAssoc($result, -1, false)) {
                $groups[$row['sha256']][] = $row;
            }
        }

        $viewer = $this->getViewer($request);
        $viewer->assign('DUPLICATE_GROUPS', array_filter($groups, static function ($documents) {
            return count($documents) > 1;
        }));
        $viewer->assign('PREVIOUS_PAGE', $page > 1 ? $page - 1 : null);
        $viewer->assign('NEXT_PAGE', $hasNextPage ? $page + 1 : null);
        $viewer->view('FileDuplicates.tpl', 'Documents');
    }
}
