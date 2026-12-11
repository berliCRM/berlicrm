<?php
require_once __DIR__.'/GanttScheduler.php';
require_once __DIR__.'/GanttResources.php';
require_once __DIR__.'/../../../include/utils/RecordAudit.php';
/** Sharing-aware reads and metadata shared by the project planner's read/write paths. @package berliCRM.Project.Gantt */
abstract class Project_GanttRepository_Model {
    /** @var PearDatabase Current CRM connection. */
    protected $db;
    /** @var int|null Current project ID. */
    protected $projectId;
    /** @var array<string,Vtiger_Module_Model> Supported entity modules. */
    protected $modules=array();
    /** @var array<string,array<string,Vtiger_Field_Model>> Module fields. */
    protected $fields=array();
    /** @var array<string,bool> Audit availability cached only for this request. */
    private $trackingReady=array();
    /** @var array Permitted owner choices cached separately for each entity module. */
    private $ownerValues=array();
    /** @var bool|null Planning schema availability cached for this request. */
    private $schemaInstalled;

    /**
     * @param int|string|null $projectId Existing project, or null for the project picker.
     * @param PearDatabase|null $db Optional connection for isolated validation.
     * @throws AppException On denied module/project access.
     */
    public function __construct($projectId=null,$db=null) {
        $this->db=$db?:PearDatabase::getInstance();
        if(!Users_Privileges_Model::isPermitted('Project','DetailView')) { throw new AppException('LBL_PERMISSION_DENIED'); }
        foreach(array('Project','ProjectTask','ProjectMilestone') as $module) {
            if($module==='ProjectMilestone'&&!vtlib_isModuleActive($module)) { continue; }
            $model=Vtiger_Module_Model::getInstance($module);if(!$model||!$model->isActive()) { if($module==='ProjectMilestone') { continue; }throw new AppException('LBL_PERMISSION_DENIED'); }
            $this->modules[$module]=$model;$this->fields[$module]=$model->getFields();
        }
        if($projectId!==null&&$projectId!=='') { $this->projectId=self::id($projectId);$this->requireProject(); }
    }

    /**
     * @param mixed $value CRM integer identifier.
     * @return int Strict positive CRM ID.
     */
    public static function id($value) {
        if((!is_string($value)&&!is_int($value))||!preg_match('/\A[1-9][0-9]{0,9}\z/D',(string)$value)||(float)$value>2147483647) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
        return(int)$value;
    }

    /**
     * @param mixed $value Display value from a CRM record or translation.
     * @return string Plain display text; templates still escape it for their context.
     */
    public static function text($value) { return trim(html_entity_decode(strip_tags((string)$value),ENT_QUOTES|ENT_HTML5,'UTF-8')); }

    /**
     * @param string $sql Internal SQL with placeholders.
     * @param array $params Bound values.
     * @return array Database rows without automatic entity decoding.
     */
    protected function query($sql,$params=array()) {
        $result=$this->db->pquery($sql,$params);if(!$result) { throw new RuntimeException('Project planning database operation failed.'); }
        $rows=array();while($row=$this->db->fetchByAssoc($result,-1,false)) { $rows[]=$row; }return $rows;
    }

    /** @return bool Whether all required planning tables are installed. */
    public function isInstalled() {
        if($this->schemaInstalled!==null) { return $this->schemaInstalled; }
        $tables=$this->db->get_tables();foreach(array('plan','links','effort','assignments','capacity','availability','history') as $suffix) { if(!in_array('vtiger_project_gantt_'.$suffix,$tables,true)) { return $this->schemaInstalled=false; } }return $this->schemaInstalled=true;
    }

    /**
     * @param string $module Entity module.
     * @param string $field Field name.
     * @return bool Current field visibility.
     */
    protected function visible($module,$field) { return isset($this->fields[$module][$field])&&$this->fields[$module][$field]->isViewable(); }

    /**
     * @param string $module Entity module.
     * @param string[] $fields Requested writable fields.
     * @param int|null $record Existing record, or null for create.
     * @return bool Whether the normal CRM save can change these fields with tracking.
     */
    protected function writable($module,$fields,$record=null) {
        if(!isset($this->modules[$module])) { return false; }
        if(!array_key_exists($module,$this->trackingReady)) { $this->trackingReady[$module]=BerliCRM_Record_Audit::ready($this->modules[$module],$this->db); }
        if(!$this->trackingReady[$module]
            ||!Users_Privileges_Model::isPermitted($module,$record?'EditView':'CreateView',$record?:false)) { return false; }
        foreach($fields as $field) { if(!$this->visible($module,$field)||!$this->fieldEditable($this->fields[$module][$field],$record)) { return false; } }return true;
    }

    /**
     * Honor the core's create-only fields (displaytype 4) without weakening update permissions.
     * @param Vtiger_Field_Model $field Entity field.
     * @param int|null $record Existing ID, or null for creation.
     * @return bool Field write permission in this context.
     */
    protected function fieldEditable($field,$record) { return method_exists($field,'isEditableForRecord')?$field->isEditableForRecord($record):$field->isEditable(); }

    /**
     * Require the full CRM form when custom mandatory inputs cannot be represented here.
     * @param string $module Entity module.
     * @param string[] $supported Fields supported by the small Gantt record form.
     * @return bool Whether mini-form creation can satisfy all mandatory fields.
     */
    protected function simpleCreate($module,$supported) {
        if(!isset($this->fields[$module])) { return false; }
        foreach($this->fields[$module] as $name=>$field) { if(method_exists($field,'isMandatory')&&$field->isMandatory()&&(int)$field->get('uitype')!==4&&!in_array($name,$supported,true)) { return false; } }
        return true;
    }

    /**
     * Read and optionally lock the project before any planning operation.
     * @param bool $lock Whether to obtain the standard entity row lock.
     * @return array Project identity and modification timestamp.
     */
    protected function requireProject($lock=false) {
        if(!$this->projectId||!$this->visible('Project','projectname')||!Users_Privileges_Model::isPermitted('Project','DetailView',$this->projectId)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $columns='p.projectid,p.projectname,e.modifiedtime';foreach(array('startdate','targetenddate','actualenddate') as $field) { if($this->visible('Project',$field)) { $columns.=',p.'.$field; } }
        $rows=$this->query('SELECT '.$columns.' FROM vtiger_project p INNER JOIN vtiger_crmentity e ON e.crmid=p.projectid WHERE p.projectid=? AND e.deleted=0 AND e.setype=?'.($lock?' FOR UPDATE':''),array($this->projectId,'Project'));
        if(!$rows) { throw new AppException('LBL_PERMISSION_DENIED'); }return $rows[0];
    }

    /**
     * @param string $module Entity module.
     * @param string $idColumn Known primary key column.
     * @return string Sharing-filtered, deduplicated IDs for a trusted module.
     */
    protected function allowedIds($module,$idColumn) {
        $generator=new QueryGenerator($module,Users_Record_Model::getCurrentUserModel());$generator->setFields(array('id'));
        return 'SELECT DISTINCT visible.'.$idColumn.' FROM ('.$generator->getQuery().') visible';
    }

    /**
     * @param string $search Optional literal project-name search.
     * @return array Up to 100 readable projects for the picker.
     */
    public function projects($search='') {
        if(!is_string($search)||strlen($search)>200||!$this->visible('Project','projectname')) { throw new AppException('LBL_GANTT_INVALID_DATA'); }
        $sql='SELECT p.projectid,p.projectname FROM vtiger_project p INNER JOIN vtiger_crmentity e ON e.crmid=p.projectid WHERE e.deleted=0 AND p.projectid IN ('.$this->allowedIds('Project','projectid').')';$params=array();
        if($search!=='') { $sql.=" AND p.projectname LIKE ? ESCAPE '!'";$params[]='%'.strtr($search,array('!'=>'!!','%'=>'!%','_'=>'!_')).'%'; }
        $rows=$this->query($sql.' ORDER BY p.projectname,p.projectid LIMIT 100',$params);$result=array();
        foreach($rows as $row) { if(Users_Privileges_Model::isPermitted('Project','DetailView',(int)$row['projectid'])) { $result[]=array('id'=>(int)$row['projectid'],'label'=>self::text($row['projectname'])); } }return $result;
    }

    /**
     * @param int|null $projectId Project ID, defaulting to current project.
     * @return array Stored or factory working-calendar settings.
     */
    protected function settings($projectId=null) {
        $rows=$this->query('SELECT revision,weekdays,holidays,auto_schedule FROM vtiger_project_gantt_plan WHERE projectid=?',array($projectId?:$this->projectId));
        $row=$rows[0]??array('revision'=>0,'weekdays'=>'1,2,3,4,5','holidays'=>'[]','auto_schedule'=>0);
        $settings=array('revision'=>(int)$row['revision'],'weekdays'=>array_map('intval',explode(',',$row['weekdays'])),'holidays'=>json_decode($row['holidays']?:'[]',true,32,JSON_THROW_ON_ERROR),'auto_schedule'=>(bool)$row['auto_schedule']);
        new Project_GanttCalendar_Model($settings['weekdays'],$settings['holidays']);return $settings;
    }

    /**
     * @param array $settings Valid project settings.
     * @return Project_GanttCalendar_Model Working calendar for scheduling and effort distribution.
     */
    protected function calendar($settings) { return new Project_GanttCalendar_Model($settings['weekdays'],$settings['holidays']); }

    /**
     * Respect the separate sharing/assignment rules of tasks and milestones.
     * @param string $module Entity whose owner is being selected; resources use ProjectTask.
     * @return array Permitted users/groups keyed by type-qualified resource ID.
     */
    public function owners($module='ProjectTask') {
        if(!in_array($module,array('ProjectTask','ProjectMilestone'),true)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        if(isset($this->ownerValues[$module])) { return $this->ownerValues[$module]; }
        if(!$this->visible($module,'assigned_user_id')||!Users_Privileges_Model::isPermitted($module,'DetailView')) { return $this->ownerValues[$module]=array(); }$user=Users_Record_Model::getCurrentUserModel();$result=array();
        foreach(array('user'=>(array)$user->getAccessibleUsersForModule($module),'group'=>(array)$user->getAccessibleGroupForModule($module)) as $type=>$owners) {
            foreach($owners as $id=>$label) { if(ctype_digit((string)$id)&&(int)$id>0) { $result[$type.':'.$id]=array('id'=>$type.':'.$id,'ownerId'=>(int)$id,'type'=>$type,'label'=>self::text($label)); } }
        }return $this->ownerValues[$module]=$result;
    }

    /**
     * @param string $module Task or milestone module.
     * @return array Sharing-filtered entity rows with stable ordering.
     */
    protected function entityRows($module) {
        $task=$module==='ProjectTask';$table=$task?'vtiger_projecttask':'vtiger_projectmilestone';$key=$task?'projecttaskid':'projectmilestoneid';
        $required=$task?array('projecttaskname','startdate','enddate'):array('projectmilestonename','projectmilestonedate');
        if(!isset($this->modules[$module])||!Users_Privileges_Model::isPermitted($module,'DetailView')) { return array(); }
        foreach($required as $field) { if(!$this->visible($module,$field)) { return array(); } }
        $rows=$this->query('SELECT p.*,e.smownerid,e.modifiedtime FROM '.$table.' p INNER JOIN vtiger_crmentity e ON e.crmid=p.'.$key.' WHERE p.projectid=? AND e.deleted=0 AND e.setype=? AND p.'.$key.' IN ('.$this->allowedIds($module,$key).') ORDER BY p.'.$key.' LIMIT 5001',array($this->projectId,$module));
        if(count($rows)>5000) { throw new AppException('LBL_GANTT_PLAN_TOO_LARGE'); }
        return array_values(array_filter($rows,static function($row)use($module,$key){return Users_Privileges_Model::isPermitted($module,'DetailView',(int)$row[$key]);}));
    }

    /**
     * Load a consistent plan snapshot; opaque version detects changes from both Gantt and normal CRM forms.
     * @param bool $lock Lock current project during an enclosing write transaction.
     * @return array Internal project, visible nodes, links, settings, effort, assignments and version.
     */
    protected function state($lock=false) {
        if(!$this->isInstalled()) { throw new AppException('LBL_GANTT_SCHEMA_REQUIRED'); }$project=$this->requireProject($lock);$settings=$this->settings();
        $tasks=$this->entityRows('ProjectTask');$milestones=$this->entityRows('ProjectMilestone');$nodes=array();
        foreach(array('ProjectTask'=>$tasks,'ProjectMilestone'=>$milestones) as $module=>$rows) {
            $task=$module==='ProjectTask';foreach($rows as $row) {
                $id=(int)$row[$task?'projecttaskid':'projectmilestoneid'];$nodeId=($task?'task:':'milestone:').$id;
                $start=$row[$task?'startdate':'projectmilestonedate']??'';$end=$task?($row['enddate']??''):$start;
                foreach(array('start','end') as $field) { $value=$$field;if(!$value||$value==='0000-00-00') { $$field=''; }else { Project_GanttCalendar_Model::date($value); } }
                $closed=$task&&in_array($row['projecttaskstatus']??'',array('Completed','Cancelled','Canceled'),true);
                $dateFields=$task?array('startdate','enddate'):array('projectmilestonedate');
                $nodes[$nodeId]=array('id'=>$nodeId,'record'=>$id,'module'=>$module,'kind'=>$task?'task':'milestone','text'=>self::text($row[$task?'projecttaskname':'projectmilestonename']),
                    'start'=>$start,'end'=>$end,'fixed'=>$closed||!$this->writable($module,$dateFields,$id),'closed'=>$closed,'modified'=>$row['modifiedtime'],
                    'editable'=>Users_Privileges_Model::isPermitted($module,'EditView',$id),'dateEditable'=>!$closed&&$this->writable($module,$dateFields,$id));
                if($this->visible($module,'assigned_user_id')) { $nodes[$nodeId]['owner']=(int)$row['smownerid']; }
                if($task&&$this->visible($module,'projecttaskprogress')) { $nodes[$nodeId]['progress']=$row['projecttaskprogress']; }
                if($task&&$this->visible($module,'projecttaskstatus')) { $nodes[$nodeId]['status']=$row['projecttaskstatus']; }
            }
        }
        $effort=$this->query('SELECT taskid,planned_hours,sortorder FROM vtiger_project_gantt_effort WHERE projectid=? ORDER BY taskid',array($this->projectId));
        $assignments=$this->query('SELECT taskid,resourceid,allocated_hours FROM vtiger_project_gantt_assignments WHERE projectid=? ORDER BY taskid,resourceid',array($this->projectId));
        $links=$this->query('SELECT linkid AS id,sourceid AS source,targetid AS target,linktype AS type,lag_days AS lag FROM vtiger_project_gantt_links WHERE projectid=? ORDER BY linkid',array($this->projectId));
        foreach($links as &$link) { $link['lag']=(int)$link['lag'];$link['type']=(string)$link['type']; }unset($link);
        $visibleLinks=array_values(array_filter($links,static function($link)use($nodes){return isset($nodes[$link['source']],$nodes[$link['target']]);}));
        $version=hash('sha256',json_encode(array($project,$tasks,$milestones,$settings,$effort,$assignments,$links),JSON_THROW_ON_ERROR));
        return array('project'=>$project,'nodes'=>$nodes,'links'=>$visibleLinks,'allLinks'=>$links,'settings'=>$settings,'effort'=>$effort,'assignments'=>$assignments,'version'=>$version);
    }

    /**
     * @param string $resourceId Permitted type-qualified resource ID.
     * @return array Global capacity calendar with its own optimistic-lock token.
     */
    public function capacity($resourceId) {
        $this->requireProject();
        if(!Users_Record_Model::getCurrentUserModel()->isAdminUser()) { throw new AppException('LBL_PERMISSION_DENIED'); }
        return $this->resourceCapacity($resourceId);
    }

    /**
     * Read a permitted profile internally for the current plan's resource aggregates.
     * Public full-calendar access is restricted to administrators by capacity().
     * @param string $resourceId Resource used by a readable task.
     * @return array Resource capacity profile.
     */
    protected function resourceCapacity($resourceId) {
        $owners=$this->owners();if(!is_string($resourceId)||!isset($owners[$resourceId])) { throw new AppException('LBL_PERMISSION_DENIED'); }
        if(!$this->isInstalled()) { throw new AppException('LBL_GANTT_SCHEMA_REQUIRED'); }
        $rows=$this->query('SELECT daily_hours,weekdays,modifiedtime FROM vtiger_project_gantt_capacity WHERE resourceid=?',array($resourceId));
        $row=$rows[0]??array('daily_hours'=>8,'weekdays'=>'1,2,3,4,5','modifiedtime'=>'');
        $exceptions=$this->query('SELECT workdate,available_hours FROM vtiger_project_gantt_availability WHERE resourceid=? ORDER BY workdate',array($resourceId));$days=array();
        foreach($exceptions as $day) { $days[$day['workdate']]=(float)$day['available_hours']; }
        return array('id'=>$resourceId,'label'=>$owners[$resourceId]['label'],'daily_hours'=>(float)$row['daily_hours'],'weekdays'=>array_map('intval',explode(',',$row['weekdays'])),
            'exceptions'=>$days,'version'=>hash('sha256',json_encode(array($row,$exceptions),JSON_THROW_ON_ERROR)));
    }

    /**
     * @param array $state Current visible plan.
     * @return array Field choices and permissions without exposing hidden field values.
     */
    protected function metadata($state) {
        $fields=array();foreach(array('ProjectTask'=>array('projecttaskname','startdate','enddate','projecttaskstatus','projecttaskprogress','assigned_user_id'),
            'ProjectMilestone'=>array('projectmilestonename','projectmilestonedate','assigned_user_id')) as $module=>$names) {
            if(!isset($this->modules[$module])) { continue; }
            foreach($names as $name) { if(!$this->visible($module,$name)) { continue; }$field=$this->fields[$module][$name];
                $fields[$module][$name]=array('label'=>self::text(vtranslate($field->get('label'),$module)),'editable'=>$this->fieldEditable($field,null),'mandatory'=>method_exists($field,'isMandatory')&&$field->isMandatory(),
                    'values'=>in_array($field->getFieldDataType(),array('picklist','multipicklist'),true)?(array)$field->getPicklistValues():array());
            }
        }
        $canEdit=Users_Privileges_Model::isPermitted('Project','EditView',$this->projectId);
        $taskCreate=$canEdit&&$this->writable('ProjectTask',array('projecttaskname','projectid','assigned_user_id'));
        $mileCreate=$canEdit&&$this->writable('ProjectMilestone',array('projectmilestonename','projectid','assigned_user_id'));
        return array('fields'=>$fields,'owners'=>array_values($this->owners()),'ownersByModule'=>array('ProjectTask'=>array_values($this->owners()),'ProjectMilestone'=>array_values($this->owners('ProjectMilestone'))),'canEdit'=>$canEdit,'canManageCapacity'=>Users_Record_Model::getCurrentUserModel()->isAdminUser(),
            'canCreateTask'=>$taskCreate&&$this->simpleCreate('ProjectTask',array_merge(array_keys($fields['ProjectTask']??array()),array('projectid'))),
            'canCreateMilestone'=>$mileCreate&&$this->simpleCreate('ProjectMilestone',array_merge(array_keys($fields['ProjectMilestone']??array()),array('projectid'))),
            'createTaskUrl'=>$taskCreate?'index.php?module=ProjectTask&view=Edit&projectid='.$this->projectId:null,
            'createMilestoneUrl'=>$mileCreate?'index.php?module=ProjectMilestone&view=Edit&projectid='.$this->projectId:null);
    }
}
