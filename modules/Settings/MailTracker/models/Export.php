<?php
/**
 * Lossless, localized administrator mail-history downloads.
 *
 * @package berliCRM.MailTracker
 */
class Settings_MailTracker_Export_Model {
    /**
     * Translates an export label in the current administrator language.
     *
     * @param string $key Language key.
     * @return string Localized label.
     */
    private static function label($key) {
        return vtranslate($key,'Settings:MailTracker');
    }

    /**
     * Translates known enumeration values while preserving future server values.
     *
     * @param string $prefix Translation prefix.
     * @param string|null $value Stored value.
     * @return string Label or original value.
     */
    private static function enumeration($prefix,$value) {
        if ($value===null || $value==='') return '';
        $key=$prefix.$value; $label=self::label($key);
        return $label===$key?(string)$value:$label;
    }

    /**
     * Defines shared CSV/PDF fields, retaining identifiers alongside display values.
     *
     * @param array $mail Complete detail record.
     * @return array Language keys mapped to full, untruncated values.
     */
    public static function fields($mail) {
        $fields=array(
            'LBL_MT_CONTEXT_ID'=>$mail['context_id'] ?? '',
            'LBL_MT_TRACKER_ID'=>$mail['tracker_id'] ?? '',
            'LBL_MT_SUBJECT'=>$mail['subject'] ?? '',
            'LBL_MT_STATUS'=>self::enumeration('LBL_MT_STATE_',$mail['state'] ?? ''),
            'LBL_MT_STATUS_CODE'=>$mail['state'] ?? '',
            'LBL_MT_STATUS_MEANING'=>self::enumeration('LBL_MT_STATE_HELP_',$mail['state'] ?? ''),
            'LBL_MT_RESULT_NOTICE'=>($mail['state'] ?? '')==='failed'?self::label($mail['notice_key'] ?? 'LBL_MT_FAILED_NOTICE'):'',
            'LBL_MT_SOURCE'=>self::label(($mail['source'] ?? '')==='existing'?'LBL_MT_EXISTING':'LBL_MT_WORKFLOW'),
            'LBL_MT_FROM'=>$mail['sender'] ?? '',
            'LBL_MT_REPLY_TO'=>$mail['reply_to'] ?? '',
            'LBL_MT_DATE'=>$mail['created_at'] ?? '',
            'LBL_MT_STARTED'=>$mail['started_at'] ?? '',
            'LBL_MT_FINISHED'=>$mail['finished_at'] ?? '',
            'LBL_MT_USER'=>$mail['user_id'] ?? '',
            'LBL_MT_RECORD'=>$mail['record_id'] ?? '',
            'LBL_MT_RECORD_MODULE'=>empty($mail['record_module'])?'':vtranslate($mail['record_module'],$mail['record_module']),
            'LBL_MT_EMAIL'=>$mail['email_id'] ?? '',
            'LBL_MT_WORKFLOW'=>$mail['workflow_name'] ?? '',
            'LBL_MT_WORKFLOW_ID'=>$mail['workflow_id'] ?? '',
            'LBL_MT_TASK'=>$mail['task_name'] ?? '',
            'LBL_MT_TASK_ID'=>$mail['task_id'] ?? '',
            'LBL_MT_RUN'=>$mail['group_id'] ?? '',
            'LBL_MT_QUEUE_ID'=>$mail['queue_id'] ?? '',
            'LBL_MT_PHASE'=>self::enumeration('LBL_MT_PHASE_',$mail['phase'] ?? ''),
            'LBL_MT_PHASE_CODE'=>$mail['phase'] ?? '',
            'LBL_MT_ENVELOPE_FROM'=>$mail['envelope_from'] ?? '',
            'LBL_MT_MESSAGE_ID'=>$mail['message_id'] ?? '',
            'LBL_MT_TRANSACTION'=>$mail['transaction_id'] ?? '',
            'LBL_MT_ERROR_TEXT'=>$mail['error_text'] ?? '',
            'LBL_MT_SMTP_REPLY'=>$mail['smtp_reply'] ?? ''
        );
        return $fields;
    }

    /**
     * Prevents spreadsheet formulas from executing when a CSV cell is opened.
     *
     * @param mixed $value Cell value.
     * @return string Spreadsheet-safe text.
     */
    private static function csvCell($value) {
        $value=(string)$value;
        return preg_match('/^[\s\x00-\x20]*[=+@-]|^[\t\r\n]/u',$value)?"'".$value:$value;
    }

    /**
     * Writes Excel-compatible UTF-8 CSV with one row per mail, including recipient replies.
     * Recipient detail lines are JSON objects so embedded newlines/quotes remain unambiguous.
     *
     * @param resource $stream Writable output stream.
     * @param iterable $entries Complete detail records in list order.
     * @return int Number of exported mails.
     */
    public static function csv($stream,$entries) {
        $columns=array_keys(self::fields(array()));
        $extra=array('LBL_MT_ROLE_TO','LBL_MT_ROLE_CC','LBL_MT_ROLE_BCC','LBL_MT_UNASSIGNED_RECIPIENTS','LBL_MT_RECIPIENT_DETAILS');
        if (fwrite($stream,"\xEF\xBB\xBF")!==3 || fputcsv($stream,array_map(array(self::class,'label'),array_merge($columns,$extra)),';','"','')===false) {
            throw new RuntimeException('Cannot write mail export');
        }
        $count=0;
        foreach ($entries as $mail) {
            $roles=array('TO'=>array(),'CC'=>array(),'BCC'=>array()); $details=array();
            foreach ($mail['recipients'] as $recipient) {
                if (isset($roles[$recipient['role']])) $roles[$recipient['role']][]=$recipient['address'];
                $details[]=json_encode(array(
                    'role'=>$recipient['role'],'address'=>$recipient['address'],
                    'submitted'=>(bool)$recipient['submitted'],'result'=>$recipient['result'],
                    'result_label'=>self::enumeration('LBL_MT_RECIPIENT_',$recipient['result']),
                    'smtp_reply'=>$recipient['smtp_reply']
                ),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            }
            $values=array_values(self::fields($mail));
            foreach ($roles as $addresses) $values[]=implode("\n",$addresses);
            $values[]=$mail['legacy_receivers'] ?? '';
            $values[]=implode("\n",$details);
            if (fputcsv($stream,array_map(array(self::class,'csvCell'),$values),';','"','')===false) throw new RuntimeException('Cannot write mail export');
            $count++;
        }
        return $count;
    }

    /**
     * Formats the applied filters for the PDF, using the same normalized values as the list.
     *
     * @param array $filters Applied filters.
     * @return string Readable filter summary.
     */
    public static function filterSummary($filters) {
        $keys=array('status'=>'LBL_MT_STATUS','source'=>'LBL_MT_SOURCE','from'=>'LBL_MT_DATE_FROM','to'=>'LBL_MT_DATE_TO',
            'recipient'=>'LBL_MT_RECIPIENT_SEARCH','subject'=>'LBL_MT_SUBJECT','workflow'=>'LBL_MT_WORKFLOW','user'=>'LBL_MT_USER','run'=>'LBL_MT_RUN');
        $values=array();
        foreach ($keys as $key=>$label) {
            if ($filters[$key]==='') continue;
            $value=$filters[$key];
            if ($key==='status') $value=self::enumeration('LBL_MT_STATE_',$value);
            if ($key==='source') $value=self::label($value==='existing'?'LBL_MT_EXISTING':'LBL_MT_WORKFLOW');
            $values[]=self::label($label).': '.$value;
        }
        return $values?implode("\n",$values):self::label('LBL_MT_ALL');
    }

    /**
     * Adds a plain-text section heading; stored content is never interpreted as HTML.
     *
     * @param TCPDF $pdf PDF document.
     * @param string $label Heading text.
     * @return void
     */
    private static function heading($pdf,$label) {
        if ($pdf->GetY()>245) $pdf->AddPage();
        $pdf->Ln(3); $pdf->SetFont('dejavusans','B',10);
        $pdf->SetTextColor(35,67,95); $pdf->SetFillColor(235,242,247);
        $pdf->MultiCell(0,8,$label,0,'L',true,1);
        $pdf->SetTextColor(35,42,50); $pdf->SetFont('dejavusans','',9);
    }

    /**
     * Prints a labeled value with automatic wrapping and continuation pages.
     *
     * @param TCPDF $pdf PDF document.
     * @param string $label Field label.
     * @param mixed $value Untrusted plain text.
     * @return void
     */
    private static function value($pdf,$label,$value) {
        $value=(string)$value!==''?(string)$value:'—';
        $pdf->SetFont('dejavusans','',9);
        $height=$pdf->getStringHeight(126,$value);
        $pdf->SetFont('dejavusans','B',8);
        $height=max($height,$pdf->getStringHeight(50,$label),5);
        if ($height<210) {
            if ($pdf->GetY()+$height>276) $pdf->AddPage();
            $y=$pdf->GetY(); $pdf->SetTextColor(92,105,118);
            $pdf->MultiCell(50,$height,$label,0,'L',false,0,16,$y);
            $pdf->SetFont('dejavusans','',9); $pdf->SetTextColor(35,42,50);
            $pdf->MultiCell(126,$height,$value,0,'L',false,1,68,$y);
            $pdf->Ln(1.5);
            return;
        }
        if ($pdf->GetY()>257) $pdf->AddPage();
        $pdf->SetFont('dejavusans','B',8); $pdf->SetTextColor(92,105,118);
        $pdf->MultiCell(0,4,$label,0,'L',false,1);
        $pdf->SetFont('dejavusans','',9); $pdf->SetTextColor(35,42,50);
        $pdf->MultiCell(0,5,$value,0,'L',false,1);
        $pdf->Ln(2);
    }

    /**
     * Generates a Unicode PDF; every mail starts on its own page and can span further pages.
     * Uses the CRM's existing Composer TCPDF dependency, without rendering stored HTML.
     *
     * @param string $path Destination file.
     * @param iterable $entries Complete detail records in list order.
     * @param array $filters Normalized applied filters.
     * @return int Number of exported mails.
     */
    public static function pdf($path,$entries,$filters) {
        if (!class_exists('TCPDF')) require_once 'vendor/autoload.php';
        $pdf=new class('P','mm','A4',true,'UTF-8',false) extends TCPDF {
            /**
             * Converts TCPDF termination into a failure handled by the download controller.
             *
             * @param string $message Library diagnostic.
             * @return never
             */
            public function Error($message) {
                throw new RuntimeException('Cannot render mail PDF: '.$message);
            }
        };
        $pdf->SetCreator('berliCRM'); $pdf->SetTitle(self::label('LBL_MAIL_TRACKER'));
        $pdf->setPrintHeader(false); $pdf->setPrintFooter(false);
        $pdf->SetMargins(16,16,16); $pdf->SetAutoPageBreak(true,19);
        $pdf->SetFont('dejavusans','',9);
        $count=0; $pageMails=array(); $generated=date('Y-m-d H:i:s T');
        foreach ($entries as $mail) {
            if ($count>=Settings_MailTracker_Module_Model::PDF_LIMIT) throw new LengthException('Too many mail entries for PDF export');
            $count++; $pdf->AddPage(); $first=$pdf->getPage();
            $pdf->SetFont('dejavusans','B',15); $pdf->SetTextColor(35,67,95);
            $pdf->MultiCell(0,9,self::label('LBL_MAIL_TRACKER'),0,'L',false,1);
            self::value($pdf,self::label('LBL_MT_EXPORT_MAIL').' '.$count,$mail['subject']);
            if ($count===1) {
                self::value($pdf,self::label('LBL_MT_EXPORTED_AT'),$generated);
                self::value($pdf,self::label('LBL_MT_APPLIED_FILTERS'),self::filterSummary($filters));
                $pdf->MultiCell(0,5,self::label('LBL_MT_NOTICE'),0,'L',false,1);
            }
            self::heading($pdf,self::label('LBL_MT_DELIVERY_DETAILS'));
            $fields=self::fields($mail);
            foreach ($fields as $key=>$value) {
                if ($key==='LBL_MT_SUBJECT') continue;
                if ($key==='LBL_MT_RECORD') self::heading($pdf,self::label('LBL_MT_RECORD_DETAILS'));
                if ($key==='LBL_MT_PHASE') self::heading($pdf,self::label('LBL_MT_TECHNICAL'));
                if (empty($mail['workflow_id']) && in_array($key,array('LBL_MT_WORKFLOW','LBL_MT_WORKFLOW_ID','LBL_MT_TASK','LBL_MT_TASK_ID','LBL_MT_RUN'),true)) continue;
                if ((string)$value==='') continue;
                self::value($pdf,self::label($key),$value);
            }
            self::heading($pdf,self::label('LBL_MT_RECIPIENTS'));
            if (isset($mail['legacy_receivers'])) {
                self::value($pdf,self::label('LBL_MT_LEGACY_NOTICE'),$mail['legacy_receivers']);
            } else {
                self::value($pdf,self::label('LBL_MT_ENVELOPE'),self::label('LBL_MT_RECIPIENT_NOTICE'));
                foreach ($mail['recipients'] as $index=>$recipient) {
                    self::heading($pdf,($index+1).'. '.self::enumeration('LBL_MT_ROLE_',$recipient['role']));
                    self::value($pdf,self::label('LBL_MT_ADDRESS'),$recipient['address']);
                    self::value($pdf,self::label('LBL_MT_TO_MAILER'),self::label($recipient['submitted']?'LBL_MT_YES':'LBL_MT_NO'));
                    self::value($pdf,self::label('LBL_MT_ENVELOPE'),self::enumeration('LBL_MT_RECIPIENT_',$recipient['result']));
                    if ($recipient['smtp_reply']!=='') self::value($pdf,self::label('LBL_MT_SMTP_REPLY'),$recipient['smtp_reply']);
                }
                if (!$mail['recipients']) self::value($pdf,self::label('LBL_MT_RECIPIENTS'),self::label('LBL_MT_NOT_RECORDED'));
            }
            for ($page=$first;$page<=$pdf->getNumPages();$page++) $pageMails[$page]=$count;
        }
        if (!$count) {
            $pdf->AddPage(); self::heading($pdf,self::label('LBL_MAIL_TRACKER'));
            self::value($pdf,self::label('LBL_MT_EXPORTED_AT'),$generated);
            self::value($pdf,self::label('LBL_MT_APPLIED_FILTERS'),self::filterSummary($filters));
            self::value($pdf,self::label('LBL_MT_RESULTS'),self::label('LBL_MT_EMPTY'));
        }
        $pages=$pdf->getNumPages();
        for ($page=1;$page<=$pages;$page++) {
            $pdf->setPage($page); $pdf->SetAutoPageBreak(false,0);
            $pdf->SetXY(16,282); $pdf->SetFont('dejavusans','',8); $pdf->SetTextColor(92,105,118);
            $text=self::label('LBL_MT_RESULTS').': '.$count;
            if (isset($pageMails[$page])) $text.=' · '.self::label('LBL_MT_EXPORT_MAIL').' '.$pageMails[$page];
            $pdf->Cell(110,5,$text);
            $pdf->Cell(68,5,self::label('LBL_MT_PAGE').' '.$page.' / '.$pages,0,0,'R');
        }
        $pdf->Output($path,'F');
        return $count;
    }
}
