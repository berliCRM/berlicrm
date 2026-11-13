<?php
/**
 * Administrator-only mail details fragment for browsing the current history list.
 *
 * @package berliCRM.MailTracker
 */
class Settings_MailTracker_DetailAjax_View extends Settings_Vtiger_IndexAjax_View {
    /**
     * Loads one existing log entry after enforcing administrator access.
     *
     * Returns escaped metadata without the settings page layout or sending actions.
     * Permission errors propagate before any log data is read.
     *
     * @param Vtiger_Request $request Request containing the log kind and ID.
     * @return void
     */
    public function process(Vtiger_Request $request) {
        $this->checkPermission($request);
        Settings_MailTracker_Module_Model::requireAdmin();
        $qualified = $request->getModule(false);
        $detail = null;
        $error = '';
        try {
            $id = $request->get('id');
            if (!is_scalar($id)) throw new InvalidArgumentException('Invalid mail history ID');
            $detail = Settings_MailTracker_Module_Model::detail($request->get('kind'), $id);
        } catch (Throwable $exception) {
            $error = vtranslate('LBL_MT_UNAVAILABLE', $qualified);
        }
        $viewer = $this->getViewer($request);
        $viewer->assign('QUALIFIED_MODULE', $qualified);
        $viewer->assign('MT_DETAIL', $detail);
        $viewer->assign('MT_ERROR', $error);
        $viewer->view('Detail.tpl', $qualified);
    }
}
