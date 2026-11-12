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
     * @return array Normalized filters.
     */
    public static function filters($input) {
        $result = array('status'=>'','source'=>'','from'=>'','to'=>'','recipient'=>'','subject'=>'','workflow'=>'','user'=>'','run'=>'');
        foreach ($result as $key=>$unused) {
            $value = $input[$key] ?? '';
            $result[$key] = is_scalar($value) ? trim((string)$value) : '';
        }
        if (!in_array($result['status'],array('waiting','preparing','sending','accepted','failed','partial','unknown'),true)) $result['status']='';
        if (!in_array($result['source'],array('workflow','existing'),true)) $result['source']='';
        foreach (array('from','to') as $key) {
            try { $date = DateTime::createFromFormat('!Y-m-d',$result[$key]); }
            catch (ValueError $invalidDate) { $date=false; }
            if (!$date || $date->format('Y-m-d') !== $result[$key]) $result[$key]='';
        }
        foreach (array('recipient','subject','workflow') as $key) $result[$key] = substr($result[$key],0,255);
        if (!ctype_digit($result['user'])) $result['user']='';
        if (!preg_match('/^[a-f0-9]{32}$/',$result['run'])) $result['run']='';
        return $result;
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
                THEN 'unknown' ELSE c.state END AS state,'workflow' AS source,".($legacy?'t.receiver':'NULL AS receiver')."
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
     * Reads one attempt and builds only local, fixed-route CRM links.
     *
     * @param string $kind Either context or existing.
     * @param int $id Positive row identifier.
     * @return array Detail data.
     */
    public static function detail($kind, $id) {
        self::requireAdmin();
        if (!in_array($kind,array('context','existing'),true) || !ctype_digit((string)$id) || $id<1) throw new InvalidArgumentException('Invalid mail history ID');
        $db=PearDatabase::getInstance();
        if ($kind==='context') {
            $r=self::query('SELECT * FROM berlicrm_mailtracker_context WHERE id=?',array($id));
            $row=$db->fetchByAssoc($r,-1,false);
            if (!$row) throw new RuntimeException('Mail history entry not found');
            $r=self::query('SELECT * FROM berlicrm_mailtracker_recipient WHERE context_id=? ORDER BY id',array($id));
            $row['recipients']=array();
            while ($recipient=$db->fetchByAssoc($r,-1,false)) $row['recipients'][]=$recipient;
            if (in_array($row['state'],array('sending','preparing'),true) && strtotime($row['started_at'] ?: $row['created_at'])<time()-1800) $row['state']='unknown';
        } else {
            $r=self::query('SELECT * FROM berlicrm_mailtracker WHERE id=?',array($id));
            $old=$db->fetchByAssoc($r,-1,false);
            if (!$old) throw new RuntimeException('Mail history entry not found');
            $row=array('created_at'=>$old['send_date'],'started_at'=>null,'finished_at'=>null,'subject'=>$old['subject'],'workflow_id'=>null,'task_id'=>null,
                'workflow_name'=>'','task_name'=>'','record_id'=>$old['crmid'],'email_id'=>null,'group_id'=>'',
                'sender'=>'','reply_to'=>'','envelope_from'=>'','smtp_reply'=>'','phase'=>'','transaction_id'=>'',
                'message_id'=>$old['messageid'],'error_text'=>trim($old['smtp_answer'])==='1'?'':$old['smtp_answer'],
                'state'=>trim($old['smtp_answer'])==='1'?'accepted':(trim($old['smtp_answer'])===''?'unknown':'failed'),
                'recipients'=>array(),'legacy_receivers'=>self::legacyReceivers($old['receiver']));
        }
        $row['workflow_url']=$row['workflow_id']?'index.php?module=Workflows&parent=Settings&view=Edit&record='.(int)$row['workflow_id']:'';
        $row['run_url']=$row['group_id'] ? self::URL.'&run='.rawurlencode($row['group_id']) : '';
        $row['task_url']=$row['task_id']?'index.php?module=Workflows&parent=Settings&view=EditTask&type=VTEmailTask&task_id='.(int)$row['task_id'].'&for_workflow='.(int)$row['workflow_id']:'';
        $row['record_url']=''; $row['email_url']='';
        foreach (array('record_id'=>'record_url','email_id'=>'email_url') as $key=>$url) {
            if (empty($row[$key])) continue;
            $r=self::query('SELECT setype FROM vtiger_crmentity WHERE crmid=? AND deleted=0',array($row[$key]));
            if ($db->num_rows($r)) {
                $module=$db->query_result($r,0,'setype');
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
