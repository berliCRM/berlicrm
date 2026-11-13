<?php
/**
 * Read-only administrator access to historical mail tracking and supplemental workflow audit data.
 *
 * @package berliCRM.MailTracker
 */
class Settings_MailTracker_Module_Model extends Settings_Vtiger_Module_Model {
    /** @var string Settings component name. */
    var $name = 'MailTracker';
    /** @var int Number of attempts shown per page. */
    const PAGE_SIZE = 50;
    /** @var int Maximum matching mails permitted in one PDF download. */
    const PDF_LIMIT = 100;
    /** @var array CRM user date formats mapped to PHP's strict date parser. */
    const DATE_FORMATS = array('dd-mm-yyyy'=>'d-m-Y','mm-dd-yyyy'=>'m-d-Y','yyyy-mm-dd'=>'Y-m-d');
    /** @var string Administrator list route. */
    const URL = 'index.php?module=MailTracker&parent=Settings&view=List';

    /**
     * Installs/upgrades supplemental tables and repairs the administrator menu idempotently.
     *
     * @return void
     */
    public static function install() {
        require_once 'modules/Emails/MailTracker.php';
        Emails_MailTracker_Service::install();
        $db = PearDatabase::getInstance();
        $existing = self::query('SELECT fieldid FROM vtiger_settings_field WHERE name=?', array('LBL_MAIL_TRACKER'));
        if ($db->num_rows($existing)) {
            self::query('UPDATE vtiger_settings_field SET linkto=?,active=0,iconpath=?,description=? WHERE name=?',
                array(self::URL,'Emails.png','LBL_MAIL_TRACKER_DESCRIPTION','LBL_MAIL_TRACKER'));
            return;
        }
        $block = self::query('SELECT blockid FROM vtiger_settings_blocks WHERE label=?',array('LBL_OTHER_SETTINGS'));
        if (!$db->num_rows($block)) $block = self::query('SELECT blockid FROM vtiger_settings_blocks ORDER BY blockid LIMIT 1',array());
        if (!$db->num_rows($block)) throw new RuntimeException('Settings menu block missing');
        $blockId = $db->query_result($block,0,'blockid');
        $max = self::query('SELECT MAX(fieldid) AS maxid FROM vtiger_settings_field',array());
        $id = max($db->getUniqueID('vtiger_settings_field'),(int)$db->query_result($max,0,'maxid')+1);
        self::query('UPDATE vtiger_settings_field_seq SET id=?',array($id));
        $seq = self::query('SELECT MAX(sequence) AS sequence FROM vtiger_settings_field WHERE blockid=?',array($blockId));
        self::query('INSERT INTO vtiger_settings_field (fieldid,blockid,name,iconpath,description,linkto,sequence,active,pinned) VALUES (?,?,?,?,?,?,?,0,0)',
            array($id,$blockId,'LBL_MAIL_TRACKER','Emails.png','LBL_MAIL_TRACKER_DESCRIPTION',self::URL,(int)$db->query_result($seq,0,'sequence')+1));
    }

    /**
     * Returns the settings menu entry point.
     *
     * @return string
     */
    public function getDefaultUrl() { return self::URL; }

    /**
     * Enforces administrator access before any historical addresses, including BCC, are read.
     *
     * @return void
     * @throws AppException For non-administrators.
     */
    public static function requireAdmin() {
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) throw new AppException(vtranslate('LBL_PERMISSION_DENIED','Vtiger'));
    }

    /**
     * Executes a bound database query without returning SQL details to the browser.
     *
     * @param string $sql SQL statement.
     * @param array $params Bound values.
     * @return mixed Database result.
     */
    private static function query($sql, $params) {
        $r = PearDatabase::getInstance()->pquery($sql,$params);
        if (!$r) throw new RuntimeException('Mail history unavailable');
        return $r;
    }

    /**
     * Validates and bounds list filters; SQL identifiers and sort order are never supplied by users.
     *
     * @param array $input Request filter values.
     * @param string|null $dateFormat CRM user format for form input; null for canonical URLs.
     * @return array Normalized filters.
     */
    public static function filters($input,$dateFormat=null) {
        $result = array('status'=>'','source'=>'','from'=>'','to'=>'','recipient'=>'','subject'=>'','workflow'=>'','user'=>'','run'=>'');
        foreach ($result as $key=>$unused) {
            $value = $input[$key] ?? '';
            $result[$key] = is_scalar($value) ? trim((string)$value) : '';
        }
        if (!in_array($result['status'],array('waiting','preparing','sending','accepted','failed','partial','unknown'),true)) $result['status']='';
        if (!in_array($result['source'],array('workflow','existing'),true)) $result['source']='';
        $format=self::DATE_FORMATS[$dateFormat] ?? 'Y-m-d';
        foreach (array('from','to') as $key) {
            try { $date = DateTime::createFromFormat('!'.$format,$result[$key]); }
            catch (ValueError $invalidDate) { $date=false; }
            $result[$key]=$date && $date->format($format)===$result[$key]?$date->format('Y-m-d'):'';
        }
        foreach (array('recipient','subject','workflow') as $key) $result[$key] = substr($result[$key],0,255);
        if (!ctype_digit($result['user'])) $result['user']='';
        if (!preg_match('/^[a-f0-9]{32}$/',$result['run'])) $result['run']='';
        return $result;
    }

    /**
     * Reads the current user's configured CRM date format for the shared CRM calendar.
     *
     * @return string Supported CRM date format, with the CRM's default as fallback.
     */
    public static function userDateFormat() {
        $format=Users_Record_Model::getCurrentUserModel()->get('date_format');
        return isset(self::DATE_FORMATS[$format])?$format:'dd-mm-yyyy';
    }

    /**
     * Converts canonical filter dates for display without changing navigation/export values.
     *
     * @param array $filters Normalized filter values.
     * @param string $dateFormat Current user's CRM date format.
     * @return array Display values for the two date inputs.
     */
    public static function displayDates($filters,$dateFormat) {
        $values=array(); $format=self::DATE_FORMATS[$dateFormat] ?? 'd-m-Y';
        foreach (array('from','to') as $key) {
            $date=$filters[$key]!==''?DateTime::createFromFormat('!Y-m-d',$filters[$key]):false;
            $values[$key]=$date?$date->format($format):'';
        }
        return $values;
    }

    /**
     * Identifies nonempty date input rejected during normalization, so filters cannot widen silently.
     *
     * @param array $input Original request filters.
     * @param array $filters Normalized filters.
     * @return array Invalid date field names mapped to true.
     */
    public static function invalidDateFilters($input,$filters) {
        $errors=array();
        foreach (array('from','to') as $key) {
            $value=$input[$key] ?? '';
            if ($value===null || (is_scalar($value) && trim((string)$value)==='')) continue;
            if ($filters[$key]==='') $errors[$key]=true;
        }
        return $errors;
    }

    /**
     * Builds a union with exactly one displayed row per attempt or unlinked historical tracker row.
     *
     * @return string SQL derived table, without request values.
     */
    private static function sourceSql() {
        $db=PearDatabase::getInstance();
        $table=self::query('SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',array('berlicrm_mailtracker'));
        $legacy=$db->num_rows($table)>0;
        $cutoff=date('Y-m-d H:i:s',time()-1800); // Same PHP/CRM timezone used when storing attempts.
        $sql="SELECT c.id AS context_id,c.tracker_id,c.created_at AS sent_at,c.subject COLLATE utf8mb4_unicode_ci AS subject,c.workflow_name,c.task_name,
            c.workflow_id,c.task_id,c.record_id,c.module_name,c.email_id,c.group_id,c.user_id,
            CASE WHEN c.state IN ('sending','preparing') AND COALESCE(c.started_at,c.created_at)<'$cutoff'
                THEN 'unknown' ELSE c.state END AS state,
            CASE WHEN c.workflow_id IS NOT NULL AND c.workflow_id>0 THEN 'workflow' ELSE 'existing' END AS source,".($legacy?'t.receiver':'NULL AS receiver')."
            FROM berlicrm_mailtracker_context c ".($legacy?'LEFT JOIN berlicrm_mailtracker t ON t.id=c.tracker_id':'');
        if (!$legacy) return $sql;
        return $sql." UNION ALL
            SELECT NULL,t.id,t.send_date,CONVERT(t.subject USING utf8mb4) COLLATE utf8mb4_unicode_ci,'','',NULL,NULL,t.crmid,'',NULL,'',t.send_user,
                CASE WHEN TRIM(t.smtp_answer)='1' THEN 'accepted' WHEN TRIM(t.smtp_answer)='' THEN 'unknown' ELSE 'failed' END,
                'existing',t.receiver FROM berlicrm_mailtracker t
            WHERE NOT EXISTS (SELECT 1 FROM berlicrm_mailtracker_context c WHERE c.tracker_id=t.id)";
    }

    /**
     * Escapes LIKE metacharacters using an explicit escape character independent of SQL modes.
     *
     * @param string $value Search string.
     * @return string Bound substring pattern.
     */
    private static function like($value) { return '%'.str_replace(array('!','%','_'),array('!!','!%','!_'),$value).'%'; }

    /**
     * Creates parameterized predicates for counts and list rows.
     *
     * @param array $filters Validated filters.
     * @return array SQL predicate and bound values.
     */
    public static function where($filters) {
        $clauses=array('1=1'); $params=array();
        foreach (array('status'=>'state','source'=>'source','user'=>'user_id','run'=>'group_id') as $key=>$column) {
            if ($filters[$key] !== '') { $clauses[]='m.'.$column.'=?'; $params[]=$filters[$key]; }
        }
        if ($filters['from'] !== '') { $clauses[]='m.sent_at>=?'; $params[]=$filters['from'].' 00:00:00'; }
        if ($filters['to'] !== '') { $clauses[]='m.sent_at<=?'; $params[]=$filters['to'].' 23:59:59'; }
        foreach (array('subject'=>'subject','workflow'=>'workflow_name') as $key=>$column) {
            if ($filters[$key] !== '') { $clauses[]="m.$column LIKE ? ESCAPE '!'"; $params[]=self::like($filters[$key]); }
        }
        if ($filters['recipient'] !== '') {
            $clauses[]="((m.context_id IS NOT NULL AND EXISTS (SELECT 1 FROM berlicrm_mailtracker_recipient r WHERE r.context_id=m.context_id AND r.address LIKE ? ESCAPE '!')) OR (m.context_id IS NULL AND m.receiver LIKE ? ESCAPE '!'))";
            $params[]=self::like($filters['recipient']); $params[]=self::like($filters['recipient']);
        }
        return array(implode(' AND ',$clauses),$params);
    }

    /**
     * Fetches a bounded page with a matching total and recipient roles in one additional query.
     *
     * @param array $filters Normalized filters.
     * @param int $page Requested page.
     * @return array Rows, total and navigation state.
     */
    public static function page($filters, $page) {
        self::requireAdmin();
        $db=PearDatabase::getInstance(); list($where,$params)=self::where($filters);
        $base=' FROM ('.self::sourceSql().') m WHERE '.$where;
        $count=self::query('SELECT COUNT(*) AS total'.$base,$params);
        $total=(int)$db->query_result($count,0,'total');
        $pages=max(1,(int)ceil($total/self::PAGE_SIZE)); $page=max(1,min($pages,(int)$page));
        $offset=($page-1)*self::PAGE_SIZE;
        $r=self::query('SELECT m.*'.$base.' ORDER BY m.sent_at DESC,m.context_id DESC,m.tracker_id DESC LIMIT '.self::PAGE_SIZE.' OFFSET '.$offset,$params);
        $rows=array(); $ids=array();
        while ($row=$db->fetchByAssoc($r,-1,false)) {
            $row['recipients']=array('TO'=>array(),'CC'=>array(),'BCC'=>array());
            $row['legacy_receivers']=self::legacyReceivers($row['receiver']);
            $row['detail_url']=self::URL.'&mode=detail&kind='.($row['context_id']?'context':'existing').'&id='.($row['context_id'] ?: $row['tracker_id']);
            if ($row['context_id']) $ids[]=$row['context_id'];
            $rows[]=$row;
        }
        if ($ids) {
            $r=self::query('SELECT context_id,role,address FROM berlicrm_mailtracker_recipient WHERE context_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY id',$ids);
            $recipients=array();
            while ($row=$db->fetchByAssoc($r,-1,false)) $recipients[$row['context_id']][$row['role']][]=$row['address'];
            foreach ($rows as &$row) if ($row['context_id']) $row['recipients']=array_merge($row['recipients'],$recipients[$row['context_id']] ?? array());
            unset($row);
        }
        return array('rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages,'first'=>$total?$offset+1:0,'last'=>min($total,$offset+self::PAGE_SIZE));
    }

    /**
     * Selects every matching mail in list order, independent of the current page.
     * The identifiers are buffered before details are read in batches to avoid offset drift
     * and per-mail database round trips on large exports.
     *
     * @param array $filters Request filters, normalized again at this boundary.
     * @param int|null $maximum Optional entry limit, checked before detail data is loaded.
     * @return Generator Complete detail records with export identifiers.
     * @throws LengthException When the selected set exceeds the requested limit.
     */
    public static function exportEntries($filters,$maximum=null) {
        self::requireAdmin();
        $db=PearDatabase::getInstance();
        list($where,$params)=self::where(self::filters($filters));
        $result=self::query('SELECT m.context_id,m.tracker_id,m.user_id,m.source,m.state FROM ('.self::sourceSql().') m WHERE '.$where.
            ' ORDER BY m.sent_at DESC,m.context_id DESC,m.tracker_id DESC'.($maximum!==null?' LIMIT '.((int)$maximum+1):''),$params);
        if ($maximum!==null && $db->num_rows($result)>$maximum) throw new LengthException('Too many mail entries for PDF export');
        do {
            $batch=array(); $contextIds=array(); $legacyIds=array();
            while (count($batch)<100 && ($reference=$db->fetchByAssoc($result,-1,false))) {
                $batch[]=$reference;
                if ($reference['context_id']) $contextIds[]=$reference['context_id'];
                else $legacyIds[]=$reference['tracker_id'];
            }
            if (!$batch) break;
            $details=self::details($contextIds,$legacyIds);
            foreach ($batch as $reference) {
                $key=$reference['context_id']?'context:'.$reference['context_id']:'existing:'.$reference['tracker_id'];
                if (!isset($details[$key])) throw new RuntimeException('Mail history entry disappeared during export');
                $detail=$details[$key];
                foreach (array('context_id','tracker_id','user_id','source','state') as $field) $detail[$field]=$reference[$field];
                yield $detail;
            }
        } while (count($batch)===100);
    }

    /**
     * Converts historical recipient JSON without inventing missing An/CC/BCC assignments.
     *
     * @param string|null $value Historical receiver field.
     * @return string Human-readable list.
     */
    public static function legacyReceivers($value) {
        $data=json_decode((string)$value,true);
        if (!is_array($data)) return (string)$value;
        $values=array_is_list($data)?$data:array_keys($data);
        return implode(', ',array_map(function ($value) {
            return is_scalar($value)?(string)$value:json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        },$values));
    }

    /**
     * Reads one attempt and resolves the linked CRM module and local, fixed-route links.
     *
     * @param string $kind Either context or existing.
     * @param int $id Positive row identifier.
     * @return array Detail data, including the linked record module for its display label.
     */
    public static function detail($kind, $id) {
        self::requireAdmin();
        if (!in_array($kind,array('context','existing'),true) || !ctype_digit((string)$id) || $id<1) throw new InvalidArgumentException('Invalid mail history ID');
        $id=(int)$id;
        $rows=self::details($kind==='context'?array($id):array(),$kind==='existing'?array($id):array());
        if (!isset($rows[$kind.':'.$id])) throw new RuntimeException('Mail history entry not found');
        return $rows[$kind.':'.$id];
    }

    /**
     * Reads bounded detail batches and resolves recipient and CRM module data in bulk.
     * Called only after administrator authorization, using validated or database-sourced IDs.
     *
     * @param array $contextIds Supplemental attempt identifiers.
     * @param array $legacyIds Historical tracker identifiers.
     * @return array Complete details keyed by kind and identifier.
     */
    private static function details($contextIds,$legacyIds) {
        $db=PearDatabase::getInstance();
        $rows=array(); $recordIds=array(); $modules=array();
        if ($contextIds) {
            $placeholders=implode(',',array_fill(0,count($contextIds),'?'));
            $r=self::query('SELECT * FROM berlicrm_mailtracker_context WHERE id IN ('.$placeholders.')',$contextIds);
            while ($row=$db->fetchByAssoc($r,-1,false)) {
                $row['recipients']=array();
                $rows['context:'.$row['id']]=$row;
            }
            $r=self::query('SELECT * FROM berlicrm_mailtracker_recipient WHERE context_id IN ('.$placeholders.') ORDER BY id',$contextIds);
            while ($recipient=$db->fetchByAssoc($r,-1,false)) {
                $key='context:'.$recipient['context_id'];
                if (isset($rows[$key])) $rows[$key]['recipients'][]=$recipient;
            }
        }
        if ($legacyIds) {
            $r=self::query('SELECT * FROM berlicrm_mailtracker WHERE id IN ('.implode(',',array_fill(0,count($legacyIds),'?')).')',$legacyIds);
            while ($old=$db->fetchByAssoc($r,-1,false)) {
                $rows['existing:'.$old['id']]=array('created_at'=>$old['send_date'],'started_at'=>null,'finished_at'=>null,'subject'=>$old['subject'],'workflow_id'=>null,'task_id'=>null,
                    'workflow_name'=>'','task_name'=>'','record_id'=>$old['crmid'],'email_id'=>null,'group_id'=>'',
                    'sender'=>'','reply_to'=>'','envelope_from'=>'','smtp_reply'=>'','phase'=>'','transaction_id'=>'',
                    'message_id'=>$old['messageid'],'error_text'=>trim($old['smtp_answer'])==='1'?'':$old['smtp_answer'],
                    'state'=>trim($old['smtp_answer'])==='1'?'accepted':(trim($old['smtp_answer'])===''?'unknown':'failed'),
                    'recipients'=>array(),'legacy_receivers'=>self::legacyReceivers($old['receiver']));
            }
        }
        foreach ($rows as $row) {
            foreach (array('record_id','email_id') as $field) if (!empty($row[$field])) $recordIds[(int)$row[$field]]=(int)$row[$field];
        }
        if ($recordIds) {
            $r=self::query('SELECT crmid,setype FROM vtiger_crmentity WHERE crmid IN ('.implode(',',array_fill(0,count($recordIds),'?')).') AND deleted=0',array_values($recordIds));
            while ($record=$db->fetchByAssoc($r,-1,false)) $modules[$record['crmid']]=$record['setype'];
        }
        foreach ($rows as $key=>$row) $rows[$key]=self::decorateDetail($row,$modules);
        return $rows;
    }

    /**
     * Applies display state, phase explanations and fixed local routes to shared detail data.
     *
     * @param array $row Stored or normalized detail data.
     * @param array $modules CRM module names keyed by live record identifier.
     * @return array Detail record used by the GUI and both exports.
     */
    private static function decorateDetail($row,$modules) {
        if (in_array($row['state'],array('sending','preparing'),true) && strtotime($row['started_at'] ?: $row['created_at'])<time()-1800) $row['state']='unknown';
        $row['workflow_url']=$row['workflow_id']?'index.php?module=Workflows&parent=Settings&view=Edit&record='.(int)$row['workflow_id']:'';
        $row['run_url']=$row['group_id'] ? self::URL.'&run='.rawurlencode($row['group_id']) : '';
        $row['task_url']=$row['task_id']?'index.php?module=Workflows&parent=Settings&view=EditTask&type=VTEmailTask&task_id='.(int)$row['task_id'].'&for_workflow='.(int)$row['workflow_id']:'';
        $row['record_url']=''; $row['email_url']='';
        $row['record_module']=$row['module_name'] ?? '';
        foreach (array('record_id'=>'record_url','email_id'=>'email_url') as $key=>$url) {
            if (empty($row[$key])) continue;
            if (isset($modules[$row[$key]])) {
                $module=$modules[$row[$key]];
                if ($key==='record_id') $row['record_module']=$module;
                // Email previews are handled by the existing CRM component, not by rendering stored HTML here.
                $row[$url]='index.php?module='.rawurlencode($module).'&view=Detail&record='.(int)$row[$key];
            }
        }
        $row['notice_key']='LBL_MT_FAILED_NOTICE';
        if ($row['phase']==='preparation') $row['notice_key']='LBL_MT_PREPARATION_FAILED';
        elseif ($row['phase']==='sender') $row['notice_key']='LBL_MT_SENDER_FAILED';
        elseif ($row['phase']==='recipient') $row['notice_key']='LBL_MT_RECIPIENT_FAILED';
        elseif ($row['phase']==='data') $row['notice_key']='LBL_MT_DATA_FAILED';
        return $row;
    }
}
