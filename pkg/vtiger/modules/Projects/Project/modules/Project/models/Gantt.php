<?php
require_once __DIR__.'/GanttRepository.php';
require_once __DIR__.'/GanttAnalysis.php';
/** Editable project Gantt and own resource planning using normal CRM entity persistence. @package berliCRM.Project.Gantt */
class Project_Gantt_Model extends Project_GanttRepository_Model {
    /**
     * Load the visible plan, permissions, resource utilization and dependency warnings.
     * @param string|null $from Resource window start; defaults to today.
     * @param string|null $to Inclusive resource window end; defaults to 13 days later.
     * @return array Public planning snapshot.
     */
    public function load($from=null,$to=null) {
        $from=$from?:date('Y-m-d');$to=$to?:Project_GanttCalendar_Model::addDays($from,13);
        $state=$this->state();$owners=$this->owners();$assignments=array();$effort=array();$metadata=$this->metadata($state);
        foreach($state['effort'] as $row) { $effort[(int)$row['taskid']]=$row; }
        foreach($state['assignments'] as $row) { $assignments[(int)$row['taskid']][$row['resourceid']]=(float)$row['allocated_hours']; }
        $nodes=array();foreach($state['nodes'] as $key=>$node) {
            $module=$node['module'];$record=$node['record'];$node['permissions']=array();
            if(isset($node['owner'])) { foreach($this->owners($module) as $owner) { if($owner['ownerId']===$node['owner']) { $node['ownerLabel']=$owner['label'];break; } } }
            foreach(array_keys($metadata['fields'][$module]??array()) as $name) { $node['permissions'][$name]=$this->writable($module,array($name),$record); }
            $node['url']='index.php?module='.$module.'&view=Detail&record='.$record;
            $node['planned_hours']=(float)($effort[$record]['planned_hours']??0);$node['assignments']=array();$node['assignmentRestricted']=false;
            if($module==='ProjectTask'&&$this->visible($module,'assigned_user_id')) {
                foreach($assignments[$record]??array() as $resource=>$hours) { if(isset($owners[$resource])) { $node['assignments'][$resource]=$hours; }else { $node['assignmentRestricted']=true; } }
            }
            $node['canAssign']=$module==='ProjectTask'&&!$node['assignmentRestricted']&&$this->writable($module,array('assigned_user_id'),$record);
            // A hidden status must not be published indirectly as a closed-state flag.
            if(!$this->visible($module,'projecttaskstatus')) { unset($node['closed']); }
            $nodes[]=$node;
        }
        $valid=$this->allNodeIds();$restricted=count($valid)!==count($state['nodes']);
        $links=$this->validLinks($state['allLinks'],$valid);$visibleGraph=$state['links'];
        $warnings=(new Project_GanttScheduler_Model())->violations($state['nodes'],$visibleGraph,$this->calendar($state['settings']));
        $history=$this->query('SELECT userid,createdtime,operation FROM vtiger_project_gantt_history WHERE projectid=? ORDER BY createdtime DESC,entryid DESC LIMIT 20',array($this->projectId));
        foreach($history as &$entry) { $entry['user']=$owners['user:'.$entry['userid']]['label']??vtranslate('LBL_GANTT_USER','Project');unset($entry['userid']); }unset($entry);
        $project=array('id'=>$this->projectId,'text'=>self::text($state['project']['projectname']));
        foreach(array('startdate','targetenddate','actualenddate') as $field) { if(!empty($state['project'][$field])&&$state['project'][$field]!=='0000-00-00') { $project[$field]=$state['project'][$field]; } }
        $analysis=array('status'=>$restricted?'restricted':'orphans');
        if(!$restricted&&count($state['allLinks'])===count($links)) {
            try { $analysis=(new Project_GanttAnalysis_Model())->analyze($state['nodes'],$visibleGraph,$this->calendar($state['settings']),$project['startdate']??null,$project['targetenddate']??null); }
            catch(InvalidArgumentException $error) { $analysis=array('status'=>'range'); }
        }
        return array('project'=>$project,'nodes'=>$nodes,'links'=>$visibleGraph,'analysis'=>$analysis,
            'settings'=>$state['settings'],'version'=>$state['version'],'metadata'=>$metadata,'warnings'=>$warnings,'restricted'=>$restricted,
            'orphanedLinks'=>count($state['allLinks'])-count($links),'resources'=>$this->resourceLoad($state,$from,$to),'history'=>$history);
    }

    /**
     * Read active IDs for graph integrity only; labels/dates of hidden records are never returned.
     * @return array Node IDs mapped to minimal graph nodes.
     */
    private function allNodeIds() {
        $nodes=array();foreach(array('task'=>array('vtiger_projecttask','projecttaskid'),'milestone'=>array('vtiger_projectmilestone','projectmilestoneid')) as $kind=>$source) {
            if($kind==='milestone'&&!isset($this->modules['ProjectMilestone'])) { continue; }
            foreach($this->query('SELECT p.'.$source[1].' AS id FROM '.$source[0].' p INNER JOIN vtiger_crmentity e ON e.crmid=p.'.$source[1].' WHERE p.projectid=? AND e.deleted=0 ORDER BY p.'.$source[1],array($this->projectId)) as $row) { $nodes[$kind.':'.$row['id']]=array(); }
        }return $nodes;
    }

    /**
     * @param array $links Stored dependencies.
     * @param array $nodes Existing project node IDs.
     * @return array Links whose endpoints remain active in this project.
     */
    private function validLinks($links,$nodes) { return array_values(array_filter($links,static function($link)use($nodes){return isset($nodes[$link['source']],$nodes[$link['target']]);})); }

    /**
     * Add other readable projects' allocations for resources used in this project.
     * @param array $state Current visible plan.
     * @param string $from Inclusive resource window start.
     * @param string $to Inclusive resource window end.
     * @return array Own HTML resource-load data, not a commercial library resource view.
     */
    private function resourceLoad($state,$from,$to) {
        $owners=$this->owners();$tasks=array();$used=array();$assignments=array();
        foreach($state['assignments'] as $row) {
            if(isset($owners[$row['resourceid']],$state['nodes']['task:'.$row['taskid']])) { $assignments[(int)$row['taskid']][$row['resourceid']]=(float)$row['allocated_hours'];$used[$row['resourceid']]=true; }
        }
        foreach($state['nodes'] as $node) { if($node['kind']==='task') { $tasks[]=array('start'=>$node['start'],'end'=>$node['end'],'closed'=>$node['closed'],'calendar'=>$this->calendar($state['settings']),'inProject'=>true,'assignments'=>$assignments[$node['record']]??array()); } }
        $profiles=array();foreach(array_keys($used) as $key) { $profiles[$key]=$this->resourceCapacity($key); }
        if($used) {
            $sql='SELECT p.projecttaskid,p.projectid,p.startdate,p.enddate,p.projecttaskstatus,a.resourceid,a.allocated_hours FROM vtiger_projecttask p'
                .' INNER JOIN vtiger_crmentity e ON e.crmid=p.projecttaskid INNER JOIN vtiger_project_gantt_assignments a ON a.taskid=p.projecttaskid AND a.projectid=p.projectid'
                .' WHERE e.deleted=0 AND p.projectid<>? AND p.startdate<=? AND p.enddate>=?'
                ." AND p.startdate<>'0000-00-00' AND p.startdate<>'' AND p.enddate>=p.startdate AND a.resourceid IN (".implode(',',array_fill(0,count($used),'?')).')'
                .' AND p.projecttaskid IN ('.$this->allowedIds('ProjectTask','projecttaskid').') ORDER BY p.projectid,p.projecttaskid,a.resourceid LIMIT 10001';
            $rows=$this->query($sql,array_merge(array($this->projectId,$to,$from),array_keys($used)));
            if(count($rows)>10000) { throw new AppException('LBL_GANTT_PLAN_TOO_LARGE'); }
            $other=array();$calendars=array();$projectRights=array();
            foreach($rows as $row) {
                $project=(int)$row['projectid'];$id=(int)$row['projecttaskid'];
                if(!isset($projectRights[$project])) { $projectRights[$project]=Users_Privileges_Model::isPermitted('Project','DetailView',$project); }
                if(!$projectRights[$project]||!Users_Privileges_Model::isPermitted('ProjectTask','DetailView',$id)) { continue; }
                if(!isset($calendars[$project])) { $calendars[$project]=$this->calendar($this->settings($project)); }
                if(!isset($other[$id])) { $other[$id]=array('start'=>$row['startdate'],'end'=>$row['enddate'],'closed'=>in_array($row['projecttaskstatus'],array('Completed','Cancelled','Canceled'),true),'calendar'=>$calendars[$project],'inProject'=>false,'assignments'=>array()); }
                $other[$id]['assignments'][$row['resourceid']]=(float)$row['allocated_hours'];
            }
            $tasks=array_merge($tasks,array_values($other));
        }
        return (new Project_GanttResources_Model())->summarize($tasks,$profiles,$from,$to)+array('from'=>$from,'to'=>$to,'scope'=>'visible_projects');
    }

    /**
     * @param mixed $value Nonnegative decimal input with at most two fractional digits.
     * @param float $maximum Upper bound.
     * @return float Normalized hours.
     */
    private function hours($value,$maximum=1000000) {
        if((!is_string($value)&&!is_int($value)&&!is_float($value))||!is_numeric($value)||!is_finite((float)$value)||(float)$value<0||(float)$value>$maximum||abs(round((float)$value,2)-(float)$value)>0.0000001) { throw new AppException('LBL_GANTT_INVALID_DATA'); }return round((float)$value,2);
    }

    /**
     * Obtain entity locks in stable order so regular CRM saves cannot race planning writes.
     * @return void
     */
    private function lockChildren() {
        foreach(array('ProjectTask'=>array('vtiger_projecttask','projecttaskid'),'ProjectMilestone'=>array('vtiger_projectmilestone','projectmilestoneid')) as $module=>$source) {
            if(!isset($this->modules[$module])) { continue; }
            $this->query('SELECT e.crmid FROM vtiger_crmentity e INNER JOIN '.$source[0].' p ON p.'.$source[1].'=e.crmid WHERE p.projectid=? AND e.deleted=0 ORDER BY e.crmid FOR UPDATE',array($this->projectId));
        }
    }

    /**
     * Dispatch one validated planning operation under a project lock and snapshot check.
     * @param string $operation Explicitly supported write operation.
     * @param array $payload User input including current version token.
     * @param string|null $from Resource window start after saving.
     * @param string|null $to Resource window end after saving.
     * @return array Fresh public planning snapshot.
     * @throws Throwable On invalid data, access denial, concurrent modification or any failed save.
     */
    public function mutate($operation,$payload,$from=null,$to=null) {
        if(!is_array($payload)||!is_string($payload['version']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$payload['version'])
            ||!in_array($operation,array('saveTask','saveMilestone','saveLink','deleteLink','saveSettings','saveCapacity','reschedule'),true)) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
        if(!Users_Privileges_Model::isPermitted('Project','EditView',$this->projectId)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $this->db->startTransaction();
        try {
            $this->requireProject(true);$this->lockChildren();$state=$this->state();
            if(!hash_equals($state['version'],$payload['version'])) { throw new AppException('LBL_GANTT_CONFLICT'); }
            $this->ensureSettings();$details=array();$schedule=false;
            switch($operation) {
                case 'saveTask':case 'saveMilestone': $details=$this->saveEntity($operation==='saveTask'?'ProjectTask':'ProjectMilestone',$payload,$state);$schedule=$details['dates_changed'];break;
                case 'saveLink': $details=$this->saveLink($payload,$state);$schedule=true;break;
                case 'deleteLink': $details=$this->deleteLink($payload,$state);break;
                case 'saveSettings': $details=$this->saveSettings($payload);$schedule=true;break;
                case 'saveCapacity': $details=$this->saveCapacity($payload);break;
                case 'reschedule': $details=$this->applySchedule($state);break;
            }
            if($schedule) { $next=$this->state();if($next['settings']['auto_schedule']) { $details['scheduled']=$this->applySchedule($next); } }
            $this->query('UPDATE vtiger_project_gantt_plan SET revision=revision+1,modifiedby=?,modifiedtime=? WHERE projectid=?',array(Users_Record_Model::getCurrentUserModel()->getId(),date('Y-m-d H:i:s'),$this->projectId));
            $this->query('INSERT INTO vtiger_project_gantt_history(entryid,projectid,userid,createdtime,operation,details) VALUES(?,?,?,?,?,?)',array(bin2hex(random_bytes(16)),$this->projectId,Users_Record_Model::getCurrentUserModel()->getId(),date('Y-m-d H:i:s'),$operation,json_encode($details,JSON_THROW_ON_ERROR)));
            // Validate and build the response before committing; invalid windows cannot turn a failed response into a successful write.
            $result=$this->load($from,$to);
            if($this->db->hasFailedTransaction()) { throw new AppException('LBL_GANTT_SAVE_ERROR'); }
            $this->db->completeTransaction();return $result;
        } catch(Throwable $error) { $this->db->database->FailTrans();$this->db->completeTransaction();throw $error; }
    }

    /** @return void Create settings only while the project entity is locked in a write transaction. */
    private function ensureSettings() {
        if(!$this->query('SELECT projectid FROM vtiger_project_gantt_plan WHERE projectid=?',array($this->projectId))) {
            $this->query('INSERT INTO vtiger_project_gantt_plan(projectid,revision,weekdays,holidays,auto_schedule) VALUES(?,?,?,?,?)',array($this->projectId,0,'1,2,3,4,5','[]',0));
        }
    }

    /**
     * Save existing/create task or milestone through its standard record model.
     * @param string $module Entity module.
     * @param array $payload Record, field values and optional effort/assignment inputs.
     * @param array $state Current locked plan.
     * @return array Saved record identity and changed field names.
     */
    private function saveEntity($module,$payload,$state) {
        $task=$module==='ProjectTask';$id=isset($payload['record'])?self::id($payload['record']):null;
        $node=$id?($state['nodes'][($task?'task:':'milestone:').$id]??null):null;
        if($id&&!$node) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $allowed=$task?array('projecttaskname','startdate','enddate','projecttaskstatus','projecttaskprogress','assigned_user_id'):array('projectmilestonename','projectmilestonedate','assigned_user_id');
        $values=$payload['fields']??null;if(!is_array($values)||!$values||array_diff(array_keys($values),$allowed)) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
        if(!$id) {
            if(!$this->simpleCreate($module,array_merge($allowed,array('projectid')))) { throw new AppException('LBL_GANTT_FULL_FORM_REQUIRED'); }
            $values['projectid']=$this->projectId;foreach(array($task?'projecttaskname':'projectmilestonename','assigned_user_id') as $required) { if(!isset($values[$required])) { throw new AppException('LBL_GANTT_INVALID_DATA'); } }
            foreach($this->fields[$module] as $name=>$field) { if(in_array($name,$allowed,true)&&method_exists($field,'isMandatory')&&$field->isMandatory()&&(!isset($values[$name])||$values[$name]==='')) { throw new AppException('LBL_GANTT_INVALID_DATA'); } }
        }
        if(!$this->writable($module,array_keys($values),$id)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        if(isset($values['assigned_user_id'])) {
            $owner=self::id($values['assigned_user_id']);$found=false;foreach($this->owners($module) as $entry) { if($entry['ownerId']===$owner) { $found=true;break; } }
            if(!$found) { throw new AppException('LBL_PERMISSION_DENIED'); }$values['assigned_user_id']=$owner;
        }
        $dates=$task?array('startdate','enddate'):array('projectmilestonedate');
        foreach($values as $name=>$value) {
            if($name==='assigned_user_id'||$name==='projectid') { continue; }
            if(!is_string($value)||strlen($value)>1000) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
            if($value===''&&method_exists($this->fields[$module][$name],'isMandatory')&&$this->fields[$module][$name]->isMandatory()) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
            if(in_array($name,$dates,true)) { if($value!=='') { Project_GanttCalendar_Model::date($value); } }
            elseif(in_array($name,array('projecttaskstatus','projecttaskprogress'),true)) { if(!array_key_exists($value,(array)$this->fields[$module][$name]->getPicklistValues())) { throw new AppException('LBL_GANTT_INVALID_DATA'); } }
            elseif(!trim($value)||strlen($value)>255) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
        }
        if($task) {
            $start=$values['startdate']??($node['start']??'');$end=$values['enddate']??($node['end']??'');
            if(($start==='')!==($end==='')||($start!==''&&$end<$start)) { throw new AppException('LBL_GANTT_INVALID_RANGE'); }
            if($start!==''&&Project_GanttCalendar_Model::date($start)->diff(Project_GanttCalendar_Model::date($end))->days>3660) { throw new AppException('LBL_GANTT_INVALID_RANGE'); }
        }
        if($id) { $record=Vtiger_Record_Model::getInstanceById($id,$module); }
        else { $record=Vtiger_Record_Model::getCleanInstance($module); }
        $changes=array();foreach($values as $name=>$value) { $before=$id?$record->get($name):'';if((string)$before!==(string)$value) { $changes[$name]=array('before'=>$before,'after'=>$value); } }
        foreach(array_intersect(array_keys($changes),array('projecttaskstatus','projecttaskprogress')) as $name) {
            if($this->query('SELECT sourcefield,targetfield FROM vtiger_picklist_dependency WHERE tabid=? AND (sourcefield=? OR targetfield=?)',array($this->modules[$module]->getId(),$name,$name))) { throw new AppException('LBL_GANTT_FULL_FORM_REQUIRED'); }
        }
        $checkpoint=BerliCRM_Record_Audit::checkpoint($this->db,$module,$id?:0);
        if($id) { $record->convertToUserFormat();$record->set('mode','edit'); }
        foreach($values as $name=>$value) {
            $record->set($name,in_array($name,$dates,true)&&$value!==''?$this->fields[$module][$name]->getUITypeModel()->getUserRequestValue($value):$value);
        }
        $datesChanged=$node && ($task
            ? (($values['startdate']??$node['start'])!==$node['start']||($values['enddate']??$node['end'])!==$node['end'])
            : (($values['projectmilestonedate']??$node['start'])!==$node['start']));
        if($datesChanged&&!empty($node['fixed'])) { throw new AppException('LBL_GANTT_FIXED_CONFLICT'); }
        $record->save();$id=self::id($record->getId());
        if(!BerliCRM_Record_Audit::captured($this->db,$module,$id,$checkpoint,$changes,Users_Record_Model::getCurrentUserModel()->getId())) { throw new AppException('LBL_GANTT_TRACKING_REQUIRED'); }
        if($task&&(array_key_exists('planned_hours',$payload)||array_key_exists('assignments',$payload))) { $this->saveEffort($id,$payload,$state); }
        return array('module'=>$module,'record'=>$id,'fields'=>array_keys($values),'dates_changed'=>(bool)$datesChanged);
    }

    /**
     * @param int $taskId Current project's saved task.
     * @param array $payload Planned hours and optional complete resource assignment map.
     * @param array $state Locked plan before saving.
     * @return void
     */
    private function saveEffort($taskId,$payload,$state) {
        if(!$this->writable('ProjectTask',array('assigned_user_id'),$taskId)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $old=array();foreach($state['assignments'] as $row) { if((int)$row['taskid']===$taskId) { $old[$row['resourceid']]=(float)$row['allocated_hours']; } }
        $owners=$this->owners();$assignments=$payload['assignments']??$old;
        if(!is_array($assignments)||count($assignments)>200) { throw new AppException('LBL_GANTT_INVALID_ASSIGNMENT'); }
        foreach($old as $key=>$hours) { if(!isset($owners[$key])) { throw new AppException('LBL_PERMISSION_DENIED'); } }
        foreach($assignments as $key=>&$hours) { if(!isset($owners[$key])) { throw new AppException('LBL_PERMISSION_DENIED'); }$hours=$this->hours($hours); }unset($hours);
        $existing=$this->query('SELECT planned_hours,projectid FROM vtiger_project_gantt_effort WHERE taskid=?',array($taskId));
        $sameProject=$existing&&(int)$existing[0]['projectid']===$this->projectId;
        $hours=array_key_exists('planned_hours',$payload)?$this->hours($payload['planned_hours']):max($sameProject?(float)$existing[0]['planned_hours']:0,array_sum($assignments));
        if(array_sum($assignments)>$hours+0.001) { throw new AppException('LBL_GANTT_EFFORT_EXCEEDED'); }
        if($existing) { $this->query('UPDATE vtiger_project_gantt_effort SET planned_hours=?,projectid=? WHERE taskid=?',array($hours,$this->projectId,$taskId)); }
        else { $this->query('INSERT INTO vtiger_project_gantt_effort(taskid,projectid,planned_hours,sortorder) VALUES(?,?,?,?)',array($taskId,$this->projectId,$hours,$taskId)); }
        // A task can be reassigned to another project through the ordinary CRM edit form.
        $this->query('DELETE FROM vtiger_project_gantt_assignments WHERE taskid=? AND projectid<>?',array($taskId,$this->projectId));
        if(array_key_exists('assignments',$payload)) {
            $this->query('DELETE FROM vtiger_project_gantt_assignments WHERE taskid=? AND projectid=?',array($taskId,$this->projectId));
            foreach($assignments as $key=>$allocated) { if($allocated>0) { $this->query('INSERT INTO vtiger_project_gantt_assignments(taskid,projectid,resourceid,allocated_hours) VALUES(?,?,?,?)',array($taskId,$this->projectId,$key,$allocated)); } }
        }
    }

    /**
     * @param array $payload Validated link input.
     * @param array $state Locked visible plan.
     * @return array Stored link details.
     */
    private function saveLink($payload,$state) {
        $link=array('id'=>$payload['id']??bin2hex(random_bytes(16)),'source'=>$payload['source']??null,'target'=>$payload['target']??null,'type'=>$payload['type']??null,'lag'=>$payload['lag']??0);
        if(!is_string($link['id'])||!preg_match('/\A[a-f0-9]{32}\z/D',$link['id'])||!is_string($link['source'])||!is_string($link['target'])
            ||!isset($state['nodes'][$link['source']],$state['nodes'][$link['target']])) { throw new AppException('LBL_GANTT_INVALID_LINK'); }
        if(!$state['nodes'][$link['target']]['dateEditable']) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $allNodes=$this->allNodeIds();$links=$this->validLinks($state['allLinks'],$allNodes);$existing=false;
        foreach($links as $index=>$old) { if($old['id']===$link['id']) { if(!isset($state['nodes'][$old['source']],$state['nodes'][$old['target']])||!$state['nodes'][$old['target']]['dateEditable']) { throw new AppException('LBL_PERMISSION_DENIED'); }unset($links[$index]);$existing=true; } }
        if(isset($payload['id'])&&!$existing) { throw new AppException('LBL_GANTT_INVALID_LINK'); }$links[]=$link;
        (new Project_GanttScheduler_Model())->validate($allNodes,$links);
        if($existing) { $this->query('UPDATE vtiger_project_gantt_links SET sourceid=?,targetid=?,linktype=?,lag_days=? WHERE linkid=? AND projectid=?',array($link['source'],$link['target'],$link['type'],$link['lag'],$link['id'],$this->projectId)); }
        else { $this->query('INSERT INTO vtiger_project_gantt_links(linkid,projectid,sourceid,targetid,linktype,lag_days) VALUES(?,?,?,?,?,?)',array($link['id'],$this->projectId,$link['source'],$link['target'],$link['type'],$link['lag'])); }
        return $link;
    }

    /**
     * @param array $payload Link ID.
     * @param array $state Locked visible plan.
     * @return array Removed link identity.
     */
    private function deleteLink($payload,$state) {
        foreach($state['links'] as $link) { if(($payload['id']??null)===$link['id']) {
            if(!$state['nodes'][$link['target']]['dateEditable']) { throw new AppException('LBL_PERMISSION_DENIED'); }
            $this->query('DELETE FROM vtiger_project_gantt_links WHERE linkid=? AND projectid=?',array($link['id'],$this->projectId));return $link;
        } }throw new AppException('LBL_GANTT_INVALID_LINK');
    }

    /**
     * @param array $payload Project weekdays, holidays and automatic scheduling flag.
     * @return array Saved project working calendar.
     */
    private function saveSettings($payload) {
        $weekdays=$payload['weekdays']??null;$holidays=$payload['holidays']??null;$auto=$payload['auto_schedule']??null;
        if(!is_bool($auto)) { throw new AppException('LBL_GANTT_INVALID_DATA'); }new Project_GanttCalendar_Model($weekdays,$holidays);
        $this->query('UPDATE vtiger_project_gantt_plan SET weekdays=?,holidays=?,auto_schedule=? WHERE projectid=?',array(implode(',',$weekdays),json_encode(array_values(array_unique($holidays)),JSON_THROW_ON_ERROR),$auto?1:0,$this->projectId));
        return array('weekdays'=>$weekdays,'holidays'=>$holidays,'auto_schedule'=>$auto);
    }

    /**
     * Update a shared resource calendar only as administrator, with a resource-specific lock/token.
     * @param array $payload Resource ID, capacity version, daily hours, weekdays and exceptions.
     * @return array Saved resource identity and hours.
     */
    private function saveCapacity($payload) {
        if(!Users_Record_Model::getCurrentUserModel()->isAdminUser()) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $key=$payload['resource']??null;$owners=$this->owners();if(!is_string($key)||!isset($owners[$key])) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $owner=$owners[$key];$source=$owner['type']==='user'?array('vtiger_users','id'):array('vtiger_groups','groupid');
        if(!$this->query('SELECT '.$source[1].' FROM '.$source[0].' WHERE '.$source[1].'=? FOR UPDATE',array($owner['ownerId']))) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $before=$this->capacity($key);
        if(!is_string($payload['capacity_version']??null)||!hash_equals($before['version'],$payload['capacity_version'])) { throw new AppException('LBL_GANTT_CONFLICT'); }
        $hours=$this->hours($payload['daily_hours']??null,$owner['type']==='user'?24:10000);$weekdays=$payload['weekdays']??null;new Project_GanttCalendar_Model($weekdays);
        $exceptions=$payload['exceptions']??null;if(!is_array($exceptions)||count($exceptions)>1000) { throw new AppException('LBL_GANTT_INVALID_CAPACITY'); }
        foreach($exceptions as $date=>&$value) { Project_GanttCalendar_Model::date($date);$value=$this->hours($value,$owner['type']==='user'?24:10000); }unset($value);
        $existing=$this->query('SELECT resourceid FROM vtiger_project_gantt_capacity WHERE resourceid=?',array($key));
        $values=array($hours,implode(',',$weekdays),Users_Record_Model::getCurrentUserModel()->getId(),date('Y-m-d H:i:s'),$key);
        if($existing) { $this->query('UPDATE vtiger_project_gantt_capacity SET daily_hours=?,weekdays=?,modifiedby=?,modifiedtime=? WHERE resourceid=?',$values); }
        else { $this->query('INSERT INTO vtiger_project_gantt_capacity(daily_hours,weekdays,modifiedby,modifiedtime,resourceid) VALUES(?,?,?,?,?)',$values); }
        $this->query('DELETE FROM vtiger_project_gantt_availability WHERE resourceid=?',array($key));
        foreach($exceptions as $date=>$value) { $this->query('INSERT INTO vtiger_project_gantt_availability(resourceid,workdate,available_hours) VALUES(?,?,?)',array($key,$date,$value)); }
        return array('resource'=>$key,'daily_hours'=>$hours,'weekdays'=>$weekdays,'exceptions'=>$exceptions);
    }

    /**
     * @param array $state Current locked visible plan.
     * @return array Proposed changes keyed by node ID.
     */
    private function scheduleChanges($state) {
        $all=$this->allNodeIds();if(count($all)!==count($state['nodes'])) { throw new AppException('LBL_GANTT_RESTRICTED_PLAN'); }
        $next=(new Project_GanttScheduler_Model())->schedule($state['nodes'],$state['links'],$this->calendar($state['settings']));$changes=array();
        foreach($next as $id=>$node) { if($node['start']!==$state['nodes'][$id]['start']||$node['end']!==$state['nodes'][$id]['end']) { $changes[$id]=array('id'=>$id,'text'=>$node['text'],'start'=>$node['start'],'end'=>$node['end'],'before_start'=>$state['nodes'][$id]['start'],'before_end'=>$state['nodes'][$id]['end']); } }return $changes;
    }

    /** @return array Explicit rescheduling preview without any database writes. */
    public function preview() { $state=$this->state();return array('version'=>$state['version'],'changes'=>array_values($this->scheduleChanges($state))); }

    /**
     * Apply the complete dependency schedule through normal CRM saves after validating every result.
     * @param array $state Current locked plan.
     * @return array Applied date changes.
     */
    private function applySchedule($state) {
        $changes=$this->scheduleChanges($state);
        foreach($changes as $id=>$change) {
            $node=$state['nodes'][$id];$fields=$node['kind']==='task'?array('startdate'=>$change['start'],'enddate'=>$change['end']):array('projectmilestonedate'=>$change['start']);
            $this->saveEntity($node['module'],array('record'=>$node['record'],'fields'=>$fields),$state);
        }return array_values($changes);
    }
}
