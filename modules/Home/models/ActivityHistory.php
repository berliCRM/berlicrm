<?php
/** Permission-filtered, bounded, chronological reader for large Home histories. */
require_once __DIR__.'/../../../include/utils/HomeHistory.php';
require_once __DIR__.'/../../../include/utils/RecordAudit.php';
class Home_ActivityHistory_Model {
    const BATCH=100;
    const SCAN_LIMIT=500;
    const WORK_BUDGET=0.35;
    private $db, $user, $privileges, $modules=array(), $entities=array(), $fields=array(), $names=array(), $actors=array(), $permissions=array(), $indexes;
    public function __construct($db=null) {
        $this->db=$db ?: PearDatabase::getInstance();
        $this->user=Users_Record_Model::getCurrentUserModel();
        $this->privileges=Users_Privileges_Model::getCurrentUserPrivilegesModel();
        foreach (array('Home','Dashboard') as $name) {
            if (!$this->module($name)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        }
    }
    private function rows($sql,$params=array()) {
        $result=$this->db->pquery($sql,$params);
        if (!$result) { unset($_SESSION['home_history_indexes']); throw new RuntimeException('Home history query failed.'); }
        $rows=array(); while ($row=$this->db->fetchByAssoc($result,-1,false)) { $rows[]=$row; } return $rows;
    }
    private function module($name) {
        if (!is_string($name) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/D',$name)) { return null; }
        if (!array_key_exists($name,$this->modules)) {
            $module=Vtiger_Module_Model::getInstance($name);
            $this->modules[$name]=$module && $module->isActive() && $this->privileges->hasModulePermission($module->getId()) ? $module : null;
        }
        return $this->modules[$name];
    }
    private function field($module,$name) {
        $key=$module.':'.$name;
        if (!array_key_exists($key,$this->fields)) {
            $model=$this->module($module); $field=$model ? $model->getField($name) : null;
            $this->fields[$key] = null;
            if ($field && $field->getFieldDataType() !== 'password'
                && ($field->isViewableInDetailView()
                    || ($field->get('table') === 'vtiger_inventoryproductrel'
                        && (int) $field->getDisplayType() === 5 && $field->isViewable()))) {
                $this->fields[$key] = $field;
            }
        }
        return $this->fields[$key];
    }
    private static function stringValue($value,$max=100) {
        if (!is_string($value) && !is_int($value)) { throw new AppException('LBL_HISTORY_INVALID'); }
        $value=trim((string)$value);
        if (mb_strlen($value,'UTF-8')>$max) { throw new AppException('LBL_HISTORY_INVALID'); }
        return $value;
    }
    public function filters($input=array()) {
        if (!is_array($input)) { throw new AppException('LBL_HISTORY_INVALID'); }
        $defaults=array('range'=>'7','from'=>'','to'=>'','module'=>'all','actor'=>'all','kind'=>'all','scope'=>'all','search'=>''); $out=$defaults;
        foreach ($input as $key=>$value) {
            if (!array_key_exists($key,$defaults)) { throw new AppException('LBL_HISTORY_INVALID'); }
            $out[$key]=self::stringValue($value);
        }
        foreach (array('range'=>array('1','7','30','90','custom'),'kind'=>array('all','update','create','restore','comment','relation'),'scope'=>array('all','actor','owner')) as $key=>$allowed) {
            if (!in_array($out[$key],$allowed,true)) { throw new AppException('LBL_HISTORY_INVALID'); }
        }
        if ($out['module']!=='all' && !$this->module($out['module'])) { throw new AppException('LBL_PERMISSION_DENIED'); }
        if ($out['actor']!=='all' && !preg_match('/\A[1-9][0-9]{0,9}\z/D',$out['actor'])) { throw new AppException('LBL_HISTORY_INVALID'); }
        foreach (array('from','to') as $key) {
            if ($out[$key]!=='') {
                $date=DateTimeImmutable::createFromFormat('!Y-m-d',$out[$key]);
                if (!$date || $date->format('Y-m-d')!==$out[$key]) { throw new AppException('LBL_HISTORY_INVALID'); }
            }
        }
        if ($out['range']==='custom' && (!$out['from'] || !$out['to'] || $out['from']>$out['to'] || (new DateTimeImmutable($out['from']))->diff(new DateTimeImmutable($out['to']))->days>=366)) { throw new AppException('LBL_HISTORY_DATES'); }
        return $out;
    }
    private function zone() {
        global $default_timezone;
        return new DateTimeZone($this->user->get('time_zone') ?: ($default_timezone ?: 'UTC'));
    }
    private function bounds($filters) {
        $dbZone=new DateTimeZone(DateTimeField::getDBTimeZone());
        if ($filters['range']==='custom') {
            $from=new DateTimeImmutable($filters['from'].' 00:00:00',$this->zone());
            $to=(new DateTimeImmutable($filters['to'].' 00:00:00',$this->zone()))->modify('+1 day');
        } else {
            $to=(new DateTimeImmutable('now',$dbZone))->modify('+1 second');
            $from=$to->modify('-'.(int)$filters['range'].' days');
        }
        return array($from->setTimezone($dbZone)->format('Y-m-d H:i:s'),$to->setTimezone($dbZone)->format('Y-m-d H:i:s'));
    }
    private function prepareIndexes() {
        $definitions=BerliCRM_HomeHistory_Installer::definitions();
        $version=hash('sha256',json_encode($definitions,JSON_THROW_ON_ERROR));
        $cached=$_SESSION['home_history_indexes'] ?? array();
        if (($cached['version'] ?? '')===$version && ($cached['expires'] ?? 0)>time()) {
            $this->indexes=$cached['indexes']; return;
        }
        $this->indexes=BerliCRM_HomeHistory_Installer::inspect($this->db);
        if (count($this->indexes)!==count($definitions)) { throw new AppException('LBL_HISTORY_SETUP'); }
        // Metadata only; permissions and event contents are always checked afresh.
        $_SESSION['home_history_indexes']=array('version'=>$version,'expires'=>time()+900,'indexes'=>$this->indexes);
    }
    public function savedFilters($context='page') {
        $saved=$_SESSION['home_history_preferences'][$this->user->getId()][$context] ?? array();
        try { return $this->filters($saved); } catch (AppException $error) { return $this->filters(); }
    }
    public function checkWidget($widgetId) {
        $widgetId=self::stringValue($widgetId,10);
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/D',$widgetId)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $rows=$this->rows('SELECT l.linkurl FROM vtiger_module_dashboard_widgets w INNER JOIN vtiger_links l ON l.linkid=w.linkid INNER JOIN vtiger_tab t ON t.tabid=l.tabid WHERE w.id=? AND w.userid=? AND t.name=? AND l.linktype=?',array($widgetId,$this->user->getId(),'Home','DASHBOARDWIDGET'));
        if (!$rows) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $this->checkUrl($rows[0]['linkurl']); return (int)$widgetId;
    }
    private function checkUrl($url) {
        parse_str((string)parse_url(decode_html($url),PHP_URL_QUERY),$query);
        if (($query['module'] ?? '')!=='Home' || ($query['name'] ?? '')!=='History' || ($query['view'] ?? '')!=='ShowWidget') { throw new AppException('LBL_PERMISSION_DENIED'); }
    }
    public function checkLink($linkId) {
        $id=self::stringValue($linkId,10);
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/D',$id)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $rows=$this->rows('SELECT l.linkurl FROM vtiger_links l INNER JOIN vtiger_tab t ON t.tabid=l.tabid WHERE l.linkid=? AND t.name=? AND l.linktype=?',array($id,'Home','DASHBOARDWIDGET'));
        if (!$rows) { throw new AppException('LBL_PERMISSION_DENIED'); } $this->checkUrl($rows[0]['linkurl']);
    }
    public function modules() {
        $out=array();
        foreach (Vtiger_Module_Model::getEntityModules() as $candidate) {
            $name=$candidate->getName(); if ($name!=='ModComments' && $this->module($name) && $this->privileges->hasModuleActionPermission($candidate->getId(),'DetailView')) { $out[$name]=vtranslate($name,$name); }
        }
        asort($out,SORT_NATURAL | SORT_FLAG_CASE); return $out;
    }
    /** Two index seeks, then merge at most 200 candidates. No COUNT, OFFSET or full text scan. */
    private function candidates($filters,$bounds,$after,$ceiling) {
        $actor=$filters['scope']==='actor' ? (string)$this->user->getId() : $filters['actor'];
        $parts=array();
        foreach (array(1,0) as $source) {
            if (!$source && (!$this->module('ModComments') || !$this->field('ModComments','commentcontent') || !in_array($filters['kind'],array('all','comment'),true))) { continue; }
            if ($source && $filters['kind']==='comment') { continue; }
            $time=$source ? 'b.changedon' : 'ce.createdtime'; $id=$source ? 'b.id' : 'ce.crmid';
            $key=$source ? ($actor!=='all'?'actor':($filters['module']!=='all'?'module':'time')) : ($actor!=='all'?'commentactor':'comments');
            $index=$this->indexes[$key];
            $where=array($time.' >= ?',$time.' < ?'); $params=$bounds;
            $where[]=$id.' <= ?'; $params[]=$ceiling[$source];
            if ($source) {
                $select="SELECT b.id,b.changedon,b.whodid AS actor,b.crmid,b.module,b.status,1 AS source FROM vtiger_modtracker_basic b FORCE INDEX (`$index`)";
                if ($key==='module') { $where[]='b.module=?'; $params[]=$filters['module']; }
            } else {
                $select="SELECT STRAIGHT_JOIN ce.crmid AS id,ce.createdtime AS changedon,ce.smownerid AS actor,c.related_to AS crmid,p.setype AS module,0 AS status,0 AS source FROM vtiger_crmentity ce FORCE INDEX (`$index`) LEFT JOIN vtiger_modcomments c ON c.modcommentsid=ce.crmid LEFT JOIN vtiger_crmentity p ON p.crmid=c.related_to";
                $where[]='ce.setype=?'; $params[]='ModComments';
            }
            if ($actor!=='all') { $where[]=($source?'b.whodid':'ce.smownerid').'=?'; $params[]=(int)$actor; }
            if ($after) {
                // Explicit upper bound permits an index seek directly to each continuation.
                $where[]=$time.($source>$after['source']?' < ?':' <= ?'); $params[]=$after['time'];
                if ($source===$after['source']) { $where[]='('.$time.' < ? OR '.$id.' < ?)'; array_push($params,$after['time'],$after['id']); }
            }
            $parts=array_merge($parts,$this->rows($select.' WHERE '.implode(' AND ',$where).' ORDER BY '.$time.' DESC,'.$id.' DESC LIMIT '.self::BATCH,$params));
        }
        usort($parts,function ($a,$b) { return strcmp($b['changedon'],$a['changedon']) ?: ((int)$b['source']<=> (int)$a['source']) ?: ((int)$b['id']<=> (int)$a['id']); });
        return array_slice($parts,0,self::BATCH);
    }
    private function preload($rows,$full=false) {
        $ids=array_values(array_unique(array_map('intval',array_column($rows,'crmid'))));
        $commentIds=array();
        foreach ($rows as $row) { if (!(int)$row['source']) { $ids[]=(int)$row['id']; $commentIds[]=(int)$row['id']; } }
        if ($ids) {
            foreach ($ids as $id) { if (!array_key_exists($id,$this->entities)) { $this->entities[$id]=null; } }
            foreach ($this->rows('SELECT crmid,setype,smownerid,smcreatorid,createdtime,label,deleted FROM vtiger_crmentity WHERE crmid IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids) as $row) { $this->entities[(int)$row['crmid']]=$row; }
        }
        $ids=array(); foreach ($rows as $row) { if ((int)$row['source']===1) { $ids[]=(int)$row['id']; } }
        $details=array(); $relations=array();
        if ($ids) {
            $where=' WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
            $values = $full
                ? 'SUBSTRING(prevalue,1,20000) AS prevalue,SUBSTRING(postvalue,1,20000) AS postvalue'
                : "CASE WHEN fieldname = 'createdtime' THEN SUBSTRING(prevalue,1,1) END AS prevalue,
                    CASE WHEN fieldname = 'createdtime' THEN SUBSTRING(postvalue,1,20) END AS postvalue";
            foreach ($this->rows('SELECT id,fieldname,'.$values.' FROM vtiger_modtracker_detail'.$where,$ids) as $row) { $details[(int)$row['id']][]=$row; }
            foreach ($this->rows('SELECT id,targetid,targetmodule FROM vtiger_modtracker_relations'.$where,$ids) as $row) { $relations[(int)$row['id']]=$row; }
        }
        $comments=array();
        if ($commentIds) {
            foreach ($this->rows('SELECT modcommentsid,SUBSTRING(commentcontent,1,'.($full?20000:400).') AS commentcontent,customer FROM vtiger_modcomments WHERE modcommentsid IN ('.implode(',',array_fill(0,count($commentIds),'?')).')',$commentIds) as $row) { $comments[(int)$row['modcommentsid']]=$row; }
        }
        return array($details,$relations,$comments);
    }
    private function entity($id,$expected=null) {
        $id=(int)$id;
        if (!array_key_exists($id,$this->entities)) { $rows=$this->rows('SELECT crmid,setype,smownerid,smcreatorid,createdtime,label,deleted FROM vtiger_crmentity WHERE crmid=?',array($id)); $this->entities[$id]=$rows[0] ?? null; }
        $row=$this->entities[$id];
        if (!$row || $row['deleted'] || ($expected!==null && $expected!==$row['setype']) || !$this->module($row['setype'])) { return null; }
        if (!array_key_exists($id,$this->permissions)) { $this->permissions[$id]=Users_Privileges_Model::isPermitted($row['setype'],'DetailView',$id); }
        if (!$this->permissions[$id]) { return null; }
        return $row;
    }
    private function label($entity) {
        $key=(int)$entity['crmid'];
        if (!isset($this->names[$key])) {
            $module=$this->module($entity['setype']); $fields=$module->getNameFields(); $readable=(bool)$fields;
            foreach ($fields as $field) { if (!$this->field($entity['setype'],trim($field))) { $readable=false; } }
            $this->names[$key]=$readable && (string)$entity['label']!=='' ? $this->text($entity['label'],500) : vtranslate('LBL_HISTORY_RECORD','Home').' #'.$key;
        }
        return $this->names[$key];
    }
    private function text($value,$max=20000) {
        $text=decode_html(strip_tags((string)$value));
        return mb_strlen($text,'UTF-8')>=$max ? mb_substr($text,0,$max-1,'UTF-8').'…' : $text;
    }
    private function value($field,$value) {
        // Native line-item tracking appends product metadata; it is not the field value.
        if (is_string($value) && strpos($value,'|#KAY#|')!==false) { $value=explode('|#KAY#|',$value,2)[0]; }
        if ($value === null || $value === '') { return ''; }
        if ($field->isReferenceField()) {
            if (!$value) { return ''; }
            if (!ctype_digit((string)$value)) { return vtranslate('LBL_HISTORY_UNAVAILABLE','Home'); }
            $entity=$this->entity((int)$value);
            return $entity ? $this->label($entity) : vtranslate('LBL_HISTORY_UNAVAILABLE','Home');
        }
        try { return $this->text($field->getDisplayValue($value)); } catch (Throwable $error) { return vtranslate('LBL_HISTORY_UNAVAILABLE','Home'); }
    }
    private function actor($id) {
        $id=(int)$id;
        if (!isset($this->actors[$id])) {
            $rows=$this->rows('SELECT first_name,last_name,user_name FROM vtiger_users WHERE id=?',array($id));
            $name=$rows ? trim($rows[0]['first_name'].' '.$rows[0]['last_name']) : '';
            $this->actors[$id]=$name!=='' ? $this->text($name,150) : ($rows ? $this->text($rows[0]['user_name'],150) : vtranslate('LBL_HISTORY_SYSTEM','Home'));
        }
        return $this->actors[$id];
    }
    private function event($row,$details,$relations,$comments,$full=false) {
        if ((int)$row['source']===1 && $row['module']==='ModComments') { return null; }
        $entity=$this->entity($row['crmid'],$row['module']); if (!$entity) { return null; }
        $module=$entity['setype']; $changes=array(); $comment=''; $actor=(int)$row['actor']; $truncated=false;
        if (!(int)$row['source']) {
            if (!$this->entity($row['id'],'ModComments')) { return null; }
            $commentRow=$comments[(int)$row['id']] ?? null;
            if (!$commentRow) { return null; }
            $comment=$this->text($commentRow['commentcontent'],$full?20000:400);
            $truncated=$full && mb_strlen((string)$commentRow['commentcontent'],'UTF-8')>=20000;
            $actorName=!empty($commentRow['customer']) ? vtranslate('LBL_HISTORY_EXTERNAL','Home') : $this->actor($actor);
            if (!empty($commentRow['customer'])) { $actor=0; }
            $kind='comment';
        } else {
            $kind=array(0=>'update',2=>'create',3=>'restore',4=>'relation',5=>'relation')[(int)$row['status']] ?? null;
            if (!$kind) { return null; }
            $recordDetails = $details[(int) $row['id']] ?? array();
            if ($kind === 'update' && BerliCRM_Record_Audit::isLegacyCreation(
                $entity['createdtime'], $entity['smcreatorid'], $actor, $recordDetails
            )) {
                $kind = 'create';
            }
            foreach ($recordDetails as $detail) {
                $field=$this->field($module,$detail['fieldname']); if (!$field) { continue; }
                $change=array('field'=>vtranslate($field->get('label'),$module));
                if ($full) {
                    $change['old']=$this->value($field,$detail['prevalue']); $change['value']=$this->value($field,$detail['postvalue']);
                    if (mb_strlen((string)$detail['prevalue'],'UTF-8')>=20000 || mb_strlen((string)$detail['postvalue'],'UTF-8')>=20000) { $truncated=true; }
                }
                $changes[]=$change;
            }
            if ($kind==='update' && !$changes) { return null; }
            if ($kind==='relation') {
                $relation=$relations[(int)$row['id']] ?? null;
                $target=$relation ? $this->entity($relation['targetid'],$relation['targetmodule']) : null;
                if (!$target) { return null; }
                $linked=(int)$row['status']===4;
                $changes=array(array('field'=>vtranslate('LBL_HISTORY_LINK','Home'),'old'=>$linked?'':$this->label($target),'value'=>$linked?$this->label($target):''));
            }
            $actorName=$this->actor($actor);
        }
        $date=new DateTimeImmutable($row['changedon'],new DateTimeZone(DateTimeField::getDBTimeZone())); $date=$date->setTimezone($this->zone());
        $format=strtr($this->user->get('date_format') ?: 'dd-mm-yyyy',array('yyyy'=>'Y','mm'=>'m','dd'=>'d'));
        $dayDisplay=$date->format($format);
        $format.=$this->user->get('hour_format')==='12'?' h:i A':' H:i';
        return array('key'=>$row['source'].'-'.$row['id'],'recordid'=>(int)$entity['crmid'],'title'=>$this->label($entity),'module'=>$module,'moduleLabel'=>vtranslate($module,$module),'url'=>'index.php?module='.rawurlencode($module).'&view=Detail&record='.(int)$entity['crmid'],'owner'=>(int)$entity['smownerid'],'actorid'=>$actor,'actor'=>$actorName,'kind'=>$kind,'changes'=>$changes,'comment'=>$comment,'time'=>$date->format('H:i'),'day'=>$date->format('Y-m-d'),'dayDisplay'=>$dayDisplay,'date'=>$date->format($format),'iso'=>$date->format(DATE_ATOM),'detailsLoaded'=>$full,'truncated'=>$truncated);
    }
    private function matches($event,$filters) {
        if ($filters['module']!=='all' && $filters['module']!==$event['module']) { return false; }
        if ($filters['actor']!=='all' && (int)$filters['actor']!==$event['actorid']) { return false; }
        if ($filters['scope']==='actor' && $event['actorid']!==(int)$this->user->getId()) { return false; }
        if ($filters['scope']==='owner' && $event['owner']!==(int)$this->user->getId()) { return false; }
        if ($filters['kind']!=='all' && $filters['kind']!==$event['kind']) { return false; }
        if ($filters['search']==='') { return true; }
        $text=$event['title'].' '.$event['moduleLabel'].' '.$event['actor'].' '.$event['comment'];
        foreach ($event['changes'] as $change) { $text.=' '.$change['field'].' '.$change['old'].' '.$change['value']; }
        return mb_stripos($text,$filters['search'],0,'UTF-8')!==false;
    }
    /** Server-side cursor state does not expose IDs/times of filtered-out events. */
    public function page($input,$token='',$context='page') {
        $filters=$this->filters($input); $limit=$context==='page'?20:8;
        if ($context!=='page') { $filters=$this->filters(array('scope'=>$filters['scope'])); }
        $this->prepareIndexes();
        $hash=hash('sha256',json_encode(array($this->user->getId(),$context,$filters),JSON_THROW_ON_ERROR));
        $states=&$_SESSION['home_history_cursors']; if (!is_array($states)) { $states=array(); }
        foreach ($states as $key=>$state) { if ($state['expires']<time()) { unset($states[$key]); } }
        $token=self::stringValue($token,64); $bounds=$this->bounds($filters); $after=null;
        if ($token!=='') {
            if (!preg_match('/\A[a-f0-9]{48}\z/D',$token) || !isset($states[$token]) || $states[$token]['hash']!==$hash) { throw new AppException('LBL_HISTORY_CURSOR'); }
            $bounds=$states[$token]['bounds']; $after=$states[$token]['after']; $ceiling=$states[$token]['ceiling'];
            $currentState=$states[$token]; unset($states[$token]); $states[$token]=$currentState;
        } else {
            $tracker=$this->rows('SELECT id FROM vtiger_modtracker_basic ORDER BY id DESC LIMIT 1');
            $entities=$this->rows('SELECT crmid FROM vtiger_crmentity ORDER BY crmid DESC LIMIT 1');
            $ceiling=array(1=>(int)($tracker[0]['id'] ?? 0),0=>(int)($entities[0]['crmid'] ?? 0));
            $token=bin2hex(random_bytes(24)); $states[$token]=array('hash'=>$hash,'bounds'=>$bounds,'after'=>null,'ceiling'=>$ceiling,'expires'=>time()+3600);
        }
        while (count($states)>100) { array_shift($states); }
        $events=array(); $hasMore=false; $scanned=0; $actors=array(); $started=microtime(true);
        while ($scanned<self::SCAN_LIMIT && count($events)<$limit && microtime(true)-$started<self::WORK_BUDGET) {
            $rows=$this->candidates($filters,$bounds,$after,$ceiling); if (!$rows) { $hasMore=false; break; }
            $full=$filters['search']!=='';
            list($details,$relations,$comments)=$this->preload($rows,$full);
            foreach ($rows as $index=>$row) {
                $scanned++; $after=array('time'=>$row['changedon'],'source'=>(int)$row['source'],'id'=>(int)$row['id']);
                $event=$this->event($row,$details,$relations,$comments,$full);
                if ($event && $this->matches($event,$filters)) { $events[]=$event; if ($event['actorid']) { $actors[$event['actorid']]=$event['actor']; } }
                $hasMore=$index<count($rows)-1 || count($rows)===self::BATCH;
                if (count($events)>=$limit || $scanned>=self::SCAN_LIMIT || microtime(true)-$started>=self::WORK_BUDGET) { break; }
            }
            if (!$hasMore) { break; }
        }
        $next='';
        if ($hasMore) {
            $next=bin2hex(random_bytes(24)); $states[$next]=array('hash'=>$hash,'bounds'=>$bounds,'after'=>$after,'ceiling'=>$ceiling,'expires'=>time()+3600);
        }
        while (count($states)>100) { array_shift($states); }
        $_SESSION['home_history_preferences'][$this->user->getId()][$context]=$filters;
        $today=new DateTimeImmutable('now',$this->zone());
        return array('events'=>$events,'filters'=>$filters,'cursor'=>$token,'next'=>$next,'hasMore'=>$hasMore,'actors'=>$actors,'limit'=>$limit,'partial'=>$hasMore && count($events)<$limit,'today'=>$today->format('Y-m-d'),'yesterday'=>$today->modify('-1 day')->format('Y-m-d'));
    }
    /** Fetch a single expanded event, rechecking all current module/record/field access. */
    public function detail($key) {
        $key=self::stringValue($key,24);
        if (!preg_match('/\A([01])-([1-9][0-9]{0,9})\z/D',$key,$match)) { throw new AppException('LBL_HISTORY_INVALID'); }
        if ($match[1]==='1') {
            $rows=$this->rows('SELECT id,changedon,whodid AS actor,crmid,module,status,1 AS source FROM vtiger_modtracker_basic WHERE id=?',array((int)$match[2]));
        } else {
            if (!$this->module('ModComments') || !$this->field('ModComments','commentcontent')) { throw new AppException('LBL_PERMISSION_DENIED'); }
            $rows=$this->rows('SELECT ce.crmid AS id,ce.createdtime AS changedon,ce.smownerid AS actor,c.related_to AS crmid,p.setype AS module,0 AS status,0 AS source FROM vtiger_crmentity ce INNER JOIN vtiger_modcomments c ON c.modcommentsid=ce.crmid INNER JOIN vtiger_crmentity p ON p.crmid=c.related_to WHERE ce.crmid=? AND ce.deleted=0 AND ce.setype=?',array((int)$match[2],'ModComments'));
        }
        if (!$rows || !$this->entity($rows[0]['crmid'],$rows[0]['module'])) { throw new AppException('LBL_PERMISSION_DENIED'); }
        list($details,$relations,$comments)=$this->preload($rows,true);
        $event=$this->event($rows[0],$details,$relations,$comments,true);
        if (!$event) { throw new AppException('LBL_PERMISSION_DENIED'); }
        return $event;
    }
    public function json($value) { return htmlspecialchars(json_encode($value,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR),ENT_QUOTES,'UTF-8'); }
}
