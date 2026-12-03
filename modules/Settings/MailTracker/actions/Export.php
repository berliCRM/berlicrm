<?php
/**
 * Administrator-only downloads of all mail attempts matching the applied list filters.
 *
 * @package berliCRM.MailTracker
 */
class Settings_MailTracker_Export_Action extends Vtiger_Action_Controller {
    /**
     * Authorizes access before any address or BCC data is read.
     *
     * @param Vtiger_Request $request Current request.
     * @return void
     */
    public function checkPermission(Vtiger_Request $request) {
        Settings_MailTracker_Module_Model::requireAdmin();
    }

    /**
     * Validates the read-only download request.
     *
     * @param Vtiger_Request $request Current request.
     * @return bool Validation result.
     */
    public function validateRequest(Vtiger_Request $request): bool {
        return $request->validateReadAccess();
    }

    /**
     * Completes the export in a private temporary file before sending download headers.
     * The session lock is released so lengthy exports do not block CRM navigation.
     *
     * @param Vtiger_Request $request Current request.
     * @return void
     * @throws AppException For unauthorized, invalid or unsuccessful exports.
     */
    public function process(Vtiger_Request $request) {
        $this->checkPermission($request);
        $format=$request->get('format');
        if (!in_array($format,array('csv','pdf'),true)) throw new AppException(vtranslate('LBL_MT_EXPORT_FAILED','Settings:MailTracker'));
        $input=array();
        foreach (array('status','source','from','to','recipient','subject','workflow','user','run') as $key) $input[$key]=$request->get($key);
        $filters=Settings_MailTracker_Module_Model::filters($input);
        if (Settings_MailTracker_Module_Model::invalidDateFilters($input,$filters)) {
            throw new AppException(sprintf(vtranslate('LBL_MT_INVALID_DATE','Settings:MailTracker'),'yyyy-mm-dd'));
        }
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        set_time_limit(0);
        $path=false; $stream=null;
        try {
            $entries=Settings_MailTracker_Module_Model::exportEntries($filters,$format==='pdf'?Settings_MailTracker_Module_Model::PDF_LIMIT:null);
            try {
                // Prime the generator so the server checks the complete selection before creating a PDF or temporary file.
                $entries->rewind();
            } catch (LengthException $tooMany) {
                header('Location: '.Settings_MailTracker_Module_Model::URL.'&'.http_build_query($filters).'&exportError=pdf-limit');
                return;
            }
            $path=tempnam(sys_get_temp_dir(),'berli-mail-export-');
            if ($path===false) throw new RuntimeException('Temporary export unavailable');
            /** Removes abandoned files even when PHP terminates before the download finishes. */
            register_shutdown_function(function () use ($path) { if (is_file($path)) unlink($path); });
            if ($format==='csv') {
                $stream=fopen($path,'wb');
                if ($stream===false) throw new RuntimeException('Temporary export unavailable');
                Settings_MailTracker_Export_Model::csv($stream,$entries);
                if (!fclose($stream)) throw new RuntimeException('Cannot finish mail export');
                $stream=null;
            } else Settings_MailTracker_Export_Model::pdf($path,$entries,$filters);
            if (!is_file($path) || filesize($path)===0) throw new RuntimeException('Empty export file');
        } catch (Throwable $exception) {
            if (is_resource($stream)) fclose($stream);
            if ($path && is_file($path)) unlink($path);
            error_log('MailTracker export failed ('.$format.'): '.$exception->getMessage());
            throw new AppException(vtranslate('LBL_MT_EXPORT_FAILED','Settings:MailTracker'));
        }
        try {
            ini_set('zlib.output_compression','0');
            while (ob_get_level()>0) {
                if (!ob_end_clean()) break;
            }
            header('Content-Type: '.($format==='csv'?'text/csv; charset=UTF-8':'application/pdf'));
            header('Content-Disposition: attachment; filename="mailtracker-'.date('Ymd-His').'.'.$format.'"');
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: '.filesize($path));
            readfile($path);
        } finally {
            if (is_file($path)) unlink($path);
        }
    }
}
