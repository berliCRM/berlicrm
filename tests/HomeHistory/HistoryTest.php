<?php
/** Isolated SQL, current-user permissions, cursor boundaries and real Smarty rendering. */
chdir(dirname(__DIR__,2)); error_reporting(E_ALL);
set_error_handler(function ($severity,$message,$file,$line) { throw new ErrorException($message,0,$severity,$file,$line); });
require 'includes/runtime/BaseModel.php'; require 'includes/runtime/Controller.php';
// Execute the unchanged date class while isolating its application bootstrap include.
$dateSource=file_get_contents('include/fields/DateTimeField.php'); eval(substr($dateSource,strpos($dateSource,'class DateTimeField')));
class AppException extends RuntimeException {}
class Vtiger_Request {
    private $data; public $writes=0, $allow=true;
    public function __construct($data=array()) { $this->data=$data; }
    public function get($name,$default='') { return $this->data[$name] ?? $default; }
    public function has($name) { return array_key_exists($name,$this->data); }
    public function getModule() { return 'Home'; }
    public function validateWriteAccess() { if (!$this->allow) { throw new AppException('csrf'); } $this->writes++; return true; }
}
class Vtiger_Response {
    public static $last;
    public function setResult($value) { self::$last=array('success'=>true,'result'=>$value); }
    public function setError($code,$message) { self::$last=array('success'=>false,'error'=>array('code'=>$code,'message'=>$message)); }
    public function emit() {}
}
class HistoryDatabase {
    public $pdo,$queries=array(),$failDdl=false;
    public function __construct($file=':memory:') { $this->pdo=new PDO('sqlite:'.$file); $this->pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); }
    public function pquery($sql,$params) {
        $this->queries[]=array($sql,$params);
        if (in_array($sql,array('SET SESSION lock_wait_timeout=30','SET SESSION innodb_lock_wait_timeout=30'),true)) { return true; }
        if (preg_match('/\ASHOW INDEX FROM `([a-z_]+)`\z/',$sql,$match)) {
            $rows=array();
            foreach ($this->pdo->query('PRAGMA index_list('.$match[1].')')->fetchAll(PDO::FETCH_ASSOC) as $index) {
                foreach ($this->pdo->query('PRAGMA index_info('.$index['name'].')')->fetchAll(PDO::FETCH_ASSOC) as $column) { $rows[]=array('key_name'=>$index['name'],'seq_in_index'=>$column['seqno']+1,'column_name'=>$column['name']); }
            }
            return (object)array('rows'=>$rows,'index'=>0);
        }
        if (strpos($sql,'ALTER TABLE')===0) {
            if ($this->failDdl) { return false; }
            if (!preg_match('/\AALTER TABLE `([a-z_]+)` (.*), ALGORITHM=INPLACE, LOCK=NONE\z/',$sql,$match)) { throw new RuntimeException('Unexpected DDL'); }
            preg_match_all('/ADD INDEX `([a-z_]+)` \(([^)]+)\)/',$match[2],$indexes,PREG_SET_ORDER);
            if (!$indexes) { throw new RuntimeException('No index operations'); }
            foreach ($indexes as $index) { $this->pdo->exec('CREATE INDEX '.$index[1].' ON '.$match[1].' ('.$index[2].')'); }
            return (object)array('rows'=>array(),'index'=>0);
        }
        $sql=str_replace('SELECT STRAIGHT_JOIN ','SELECT ',$sql);
        $sql=preg_replace('/FORCE INDEX \(`([A-Za-z0-9_]+)`\)/','INDEXED BY $1',$sql);
        $statement=$this->pdo->prepare($sql); $statement->execute($params);
        return (object)array('rows'=>$statement->fetchAll(PDO::FETCH_ASSOC),'index'=>0);
    }
    public function fetchByAssoc($result,$index=-1,$decode=false) { return $result->rows[$result->index++] ?? false; }
    public function num_rows($result) { return count($result->rows); }
    public function query_result($result,$index,$key) { return $result->rows[$index][$key]; }
    public function query_result_rowdata($result,$index) { return $result->rows[$index]; }
}
class PearDatabase { public static $instance; public static function getInstance() { return self::$instance; } }
class Users_Record_Model extends Vtiger_Base_Model {
    public static $id=1;
    public static function getCurrentUserModel() { return new self(array('id'=>self::$id,'time_zone'=>'Europe/Berlin','date_format'=>'dd-mm-yyyy')); }
    public function getId() { return $this->get('id'); }
}
class Users_Privileges_Model {
    public static $deniedModules=array(),$deniedRecords=array(12,13,22),$checks=0;
    public static function getCurrentUserPrivilegesModel() { return new self(); }
    public static function getCurrentUserModel() { return Users_Record_Model::getCurrentUserModel(); }
    public function hasModulePermission($id) { return !in_array($id,self::$deniedModules,true); }
    public function hasModuleActionPermission($id,$action) { return $this->hasModulePermission($id); }
    public static function isPermitted($module,$action,$id=false) { self::$checks++; return !in_array((int)$id,self::$deniedRecords,true); }
}
class HistoryField extends Vtiger_Base_Model {
    public static $hidden=array('secret'), $referenceCalls=0;
    private $name;
    public function __construct($name) { $this->name=$name; parent::__construct(array('label'=>$name)); }
    public function isViewableInDetailView() { return !in_array($this->name,self::$hidden,true); }
    public function getFieldDataType() { return $this->name==='password'?'password':'string'; }
    public function isReferenceField() { return $this->name==='related'; }
    public function getDisplayValue($value) { if ($this->isReferenceField()) { self::$referenceCalls++; throw new RuntimeException('Unscoped native reference renderer must not run'); } return $value; }
}
class Vtiger_Module_Model extends Vtiger_Base_Model {
    private static $ids=array('Home'=>1,'Dashboard'=>2,'Accounts'=>3,'Contacts'=>4,'ModComments'=>5);
    public static function getInstance($name) { return isset(self::$ids[$name])?new self(array('name'=>$name,'id'=>self::$ids[$name])):null; }
    public static function getEntityModules() { return array(self::getInstance('Accounts'),self::getInstance('Contacts'),self::getInstance('ModComments')); }
    public function getName() { return $this->get('name'); } public function getId() { return $this->get('id'); } public function isActive() { return true; }
    public function getNameFields() { return array('name'); }
    public function getField($name) { return in_array($name,array('name','phone','status','secret','password','related','commentcontent'),true)?new HistoryField($name):null; }
}
class Vtiger_Viewer {
    public $smarty,$values=array();
    public function __construct() {
        $this->smarty=new Smarty\Smarty();$this->smarty->setCompileDir($GLOBALS['historyFixture']);
        $this->smarty->registerPlugin('modifier','vtranslate','vtranslate');
        $this->smarty->registerPlugin('modifier','vtemplate_path',function ($file,$module='') { return getcwd().'/layouts/vlayout/modules/Vtiger/'.$file; });
    }
    public function assign($key,$value) { $this->values[$key]=$value;$this->smarty->assign($key,$value); }
    public function view($file,$module) { $this->values['html']=$this->smarty->fetch(getcwd().'/layouts/vlayout/modules/'.$module.'/'.$file); }
}
class Vtiger_Index_View extends Vtiger_View_Controller {
    public function process(Vtiger_Request $request) {}
    public function getViewer(Vtiger_Request $request): Vtiger_Viewer { if (!$this->viewer) { $this->viewer=new Vtiger_Viewer(); } return $this->viewer; }
}
class Vtiger_IndexAjax_View extends Vtiger_Index_View {}
function decode_html($value) { return html_entity_decode((string)$value,ENT_QUOTES|ENT_HTML5,'UTF-8'); }
function vtranslate($key,$module='') { return $GLOBALS['languageStrings'][$key] ?? $key; }
function getTabid($name) { return Vtiger_Module_Model::getInstance($name)->getId(); }
require 'modules/Home/models/ActivityHistory.php';require 'modules/Home/actions/ActivityHistory.php';require 'modules/Home/views/ActivityHistory.php';
require 'modules/Vtiger/models/Widget.php';require 'modules/Vtiger/views/ShowWidget.php';require 'modules/Home/views/ShowWidget.php';require 'modules/Home/dashboards/History.php';
$checks=0;
function historyCheck($ok,$message) { global $checks;if (!$ok) { throw new RuntimeException($message); }$checks++; }
function historyReject($callback,$message) { try { $callback();throw new LogicException('Unexpectedly accepted: '.$message); }catch(AppException $expected){historyCheck(true,$message);} }
foreach (array('cli','phpdbg') as $sapi) { historyCheck(BerliCRM_HomeHistory_Installer::isConsoleEnvironment($sapi,false,array()),'Native console runtime is accepted'); }
historyCheck(BerliCRM_HomeHistory_Installer::isConsoleEnvironment('cgi-fcgi',false,array()),'Direct php-cgi without STDIN is accepted');
foreach (array('REQUEST_METHOD','GATEWAY_INTERFACE','FCGI_ROLE','REMOTE_ADDR') as $key) {
    foreach (array('GET','') as $value) { historyCheck(!BerliCRM_HomeHistory_Installer::isConsoleEnvironment('cgi-fcgi',false,array($key=>$value)),'A CGI request environment is rejected, including empty HTTP markers'); }
}
historyCheck(!BerliCRM_HomeHistory_Installer::isConsoleEnvironment('apache2handler',false,array()),'An Apache handler is not a console');
historyCheck(!BerliCRM_HomeHistory_Installer::isConsoleEnvironment('fpm-fcgi',false,array()),'FPM without console stdin is not a console');
$_SESSION=array();$default_timezone='UTC';$current_user=(object)array('id'=>1,'date_format'=>'dd-mm-yyyy','time_zone'=>'Europe/Berlin','hour_format'=>'24');
$db=PearDatabase::$instance=new HistoryDatabase();
$db->pdo->exec("CREATE TABLE vtiger_modtracker_basic(id INTEGER PRIMARY KEY,crmid INTEGER,module TEXT,whodid INTEGER,changedon TEXT,status INTEGER);
CREATE TABLE vtiger_modtracker_detail(id INTEGER,fieldname TEXT,prevalue TEXT,postvalue TEXT); CREATE INDEX detail_id ON vtiger_modtracker_detail(id);
CREATE TABLE vtiger_modtracker_relations(id INTEGER PRIMARY KEY,targetmodule TEXT,targetid INTEGER);
CREATE TABLE vtiger_crmentity(crmid INTEGER PRIMARY KEY,setype TEXT,smownerid INTEGER,label TEXT,deleted INTEGER,createdtime TEXT);
CREATE TABLE vtiger_modcomments(modcommentsid INTEGER PRIMARY KEY,commentcontent TEXT,related_to INTEGER,customer TEXT);
CREATE TABLE vtiger_users(id INTEGER PRIMARY KEY,first_name TEXT,last_name TEXT,user_name TEXT);
INSERT INTO vtiger_users VALUES(1,'Anna','Example','anna'),(2,'Frank','Example','frank');
CREATE TABLE vtiger_tab(tabid INTEGER PRIMARY KEY,name TEXT);INSERT INTO vtiger_tab VALUES(1,'Home');
CREATE TABLE vtiger_links(linkid INTEGER PRIMARY KEY,tabid INTEGER,linktype TEXT,linkurl TEXT,linklabel TEXT);
INSERT INTO vtiger_links VALUES(7,1,'DASHBOARDWIDGET','index.php?module=Home&view=ShowWidget&name=History','History'),(8,1,'DASHBOARDWIDGET','index.php?module=Home&view=ShowWidget&name=Notebook','Notebook');
CREATE TABLE vtiger_module_dashboard_widgets(id INTEGER PRIMARY KEY,linkid INTEGER,userid INTEGER,filterid INTEGER,title TEXT,data TEXT);
INSERT INTO vtiger_module_dashboard_widgets VALUES(9,7,1,0,'','{}'),(10,7,2,0,'','{}');");
$model=new Home_ActivityHistory_Model();
historyReject(function () use ($model) { $model->page(array()); },'Missing required indexes fail before an expensive history query');
$db->failDdl=true;try { BerliCRM_HomeHistory_Installer::install($db);throw new LogicException('Index build unexpectedly succeeded'); } catch (RuntimeException $error) { historyCheck(strpos($error->getMessage(),'No blocking fallback')!==false,'No blocking fallback after online index failure'); }
$db->failDdl=false;BerliCRM_HomeHistory_Installer::install($db);$ddl=count(array_filter($db->queries,function ($q) { return strpos($q[0],'ALTER TABLE')===0; }));BerliCRM_HomeHistory_Installer::install($db);
historyCheck(count(BerliCRM_HomeHistory_Installer::inspect($db))===6,'Chronological, actor, module and detail indexes are ready');
historyCheck(count(array_filter($db->queries,function ($q) { return strpos($q[0],'ALTER TABLE')===0; }))===$ddl,'Index setup is repeatable');
function historyEntity($id,$module,$owner,$label,$deleted=0) { global $db;$db->pdo->prepare('INSERT INTO vtiger_crmentity VALUES(?,?,?,?,?,?)')->execute(array($id,$module,$owner,$label,$deleted,'2026-12-12 10:00:00')); }
foreach (array(array(10,'Accounts',1,'Allowed <img src=x onerror=alert(1)>'),array(11,'Accounts',2,'Shared account'),array(12,'Accounts',2,'DENIED RECORD'),array(13,'Contacts',2,'DENIED REFERENCE'),array(14,'Accounts',1,'Deleted record',1),array(20,'ModComments',1,'Comment'),array(21,'ModComments',2,'Comment'),array(22,'ModComments',2,'DENIED COMMENT')) as $entity) { historyEntity(...$entity); }
$time=(new DateTimeImmutable('now',new DateTimeZone(DateTimeField::getDBTimeZone())))->modify('-1 hour')->format('Y-m-d H:i:s');
function historyTrack($id,$record,$actor,$status=0,$module='Accounts',$at=null) { global $db,$time;$db->pdo->prepare('INSERT INTO vtiger_modtracker_basic VALUES(?,?,?,?,?,?)')->execute(array($id,$record,$module,$actor,$at ?: $time,$status)); }
function historyDetail($id,$field,$old,$new) { global $db;$db->pdo->prepare('INSERT INTO vtiger_modtracker_detail VALUES(?,?,?,?)')->execute(array($id,$field,$old,$new)); }
historyTrack(101,10,1);historyDetail(101,'phone','111','222');historyDetail(101,'status','Old','New');historyDetail(101,'secret','HIDDEN OLD','HIDDEN NEW');historyDetail(101,'password','PASS OLD','PASS NEW');
historyTrack(102,12,2);historyDetail(102,'phone','DENIED OLD','DENIED NEW');
historyTrack(103,10,2);historyDetail(103,'secret','HIDDEN ONLY','HIDDEN ONLY NEW');
historyTrack(104,11,1);historyDetail(104,'related','10','13');
historyTrack(105,10,2,4);$db->pdo->exec("INSERT INTO vtiger_modtracker_relations VALUES(105,'Contacts',13)");
historyTrack(106,14,1);historyDetail(106,'phone','deleted','deleted');
historyTrack(107,10,2,2);historyTrack(108,11,2,3);
$db->pdo->prepare('UPDATE vtiger_crmentity SET createdtime=? WHERE setype=?')->execute(array($time,'ModComments'));
$db->pdo->exec("INSERT INTO vtiger_modcomments VALUES(20,'Visible comment <script>bad</script>',10,''),(21,'Shared note',11,''),(22,'DENIED COMMENT CONTENT',10,'')");
historyTrack(109,20,1,2,'ModComments');
$state=$model->page(array());$serialized=json_encode($state);$byKey=array_column($state['events'],null,'key');
historyCheck(count($byKey)===6,'Readable updates, creations, restorations and comments are merged without duplicates');
historyCheck(count($byKey['1-101']['changes'])===2,'Visible fields of one save are grouped');
foreach (array('HIDDEN','PASS OLD','PASS NEW','DENIED','deleted') as $secret) { historyCheck(strpos($serialized,$secret)===false,'Hidden values and inaccessible records are excluded: '.$secret); }
historyCheck(!isset($byKey['1-101']['changes'][0]['old']),'Summary pages do not load or transmit old and new field values');
historyCheck($model->detail('1-104')['changes'][0]['value']==='LBL_HISTORY_UNAVAILABLE'&&HistoryField::$referenceCalls===0,'Reference values are checked before name resolution');
historyReject(function () use ($model) { $model->detail('1-102'); },'Expanded details reject inaccessible records');
historyReject(function () use ($model) { $model->detail('0-22'); },'Expanded details reject inaccessible comments');
historyCheck(count($model->detail('1-101')['changes'])===2,'Expanded details include only readable fields');
$db->pdo->beginTransaction();historyDetail(101,'phone','short',str_repeat('x',25000));
$long=$model->detail('1-101');historyCheck($long['truncated']&&mb_strlen($long['changes'][2]['value'],'UTF-8')===20000,'Very long values have a bounded excerpt and an explicit truncation flag');$db->pdo->rollBack();
$db->pdo->beginTransaction();historyDetail(101,'phone','1|#KAY#|13','2|#KAY#|13');$lineItem=$model->detail('1-101');historyCheck($lineItem['changes'][2]['old']==='1'&&$lineItem['changes'][2]['value']==='2','Line-item metadata cannot expose appended product references');$db->pdo->rollBack();
Users_Privileges_Model::$deniedRecords[]=10;historyReject(function(){(new Home_ActivityHistory_Model())->detail('1-101');},'Expanding rechecks access after permission changes');array_pop(Users_Privileges_Model::$deniedRecords);
historyCheck($byKey['0-20']['kind']==='comment'&&!isset($byKey['1-109']),'Comments have one independent source even when tracker rows exist');
historyCheck($model->page(array('search'=>'HIDDEN'))['events']===array(),'Search does not match invisible field values');
$actor=$model->page(array('scope'=>'actor'));$owner=$model->page(array('scope'=>'owner'));
historyCheck(array_column($actor['events'],'key')!==array_column($owner['events'],'key'),'Actor and record assignment are different filters');
historyCheck(array_reduce($actor['events'],function ($ok,$e) { return $ok&&$e['actorid']===1; },true),'Changed by me checks the actor');
historyCheck(array_reduce($owner['events'],function ($ok,$e) { return $ok&&$e['owner']===1; },true),'Assigned to me checks current record ownership');
historyCheck(count($model->page(array('kind'=>'comment'))['events'])===2,'Comment filter works');
HistoryField::$hidden[]='commentcontent';historyCheck(!(new Home_ActivityHistory_Model())->page(array('kind'=>'comment'))['events'],'Hidden comment field hides comments completely');array_pop(HistoryField::$hidden);
HistoryField::$hidden[]='name';$hiddenNames=(new Home_ActivityHistory_Model())->page(array());historyCheck(strpos(json_encode($hiddenNames),'Shared account')===false,'Hidden entity-name fields do not leak record labels');array_pop(HistoryField::$hidden);
foreach (array(array('search'=>array('bad')),array('range'=>'custom','from'=>'2026-01-01','to'=>'2027-01-03'),array('range'=>'custom','from'=>'2026-02-30','to'=>'2026-03-01'),array('range'=>'custom','from'=>'2026-12-12','to'=>'2026-01-01'),array('actor'=>'1 OR 1=1'),array('module'=>'Accounts UNION SELECT'),array('kind'=>'delete'),array('search'=>str_repeat('x',101)),array('extra'=>'bad')) as $invalid) { historyReject(function () use ($model,$invalid) { $model->page($invalid); },'Malformed and excessive filters are rejected'); }
historyCheck($model->filters(array('range'=>'custom','from'=>'2026-03-29','to'=>'2026-03-29'))['from']==='2026-03-29','ISO date input is independent of the user display format');
historyReject(function () use ($model) { $model->checkWidget(10); },'Another user cannot read widget state');
historyReject(function () use ($model) { $model->checkLink(8); },'An arbitrary Home link is not a History link');
historyCheck($model->checkWidget(9)===9,'Existing own History widget is accepted');
foreach (array(1,2) as $module) { Users_Privileges_Model::$deniedModules=array($module);historyReject(function () { new Home_ActivityHistory_Model(); },'Home and Dashboard permission are required'); }Users_Privileges_Model::$deniedModules=array();
Users_Privileges_Model::$deniedModules=array(4);historyCheck(!array_key_exists('Contacts',(new Home_ActivityHistory_Model())->modules()),'Module choices honor permissions');Users_Privileges_Model::$deniedModules=array();
$action=new Home_ActivityHistory_Action();$_SERVER['REQUEST_METHOD']='GET';historyReject(function () use ($action) { $action->validateRequest(new Vtiger_Request()); },'Action rejects GET');
$_SERVER['REQUEST_METHOD']='POST';$request=new Vtiger_Request();historyCheck($action->validateRequest($request)&&$request->writes===1,'Action calls native write/CSRF validation');$request->allow=false;historyReject(function () use ($action,$request) { $action->validateRequest($request); },'Failed CSRF is rejected');
$action->checkPermission(new Vtiger_Request());$action->preProcess(new Vtiger_Request());$action->process(new Vtiger_Request(array('filters'=>array())));$action->postProcess(new Vtiger_Request());historyCheck(Vtiger_Response::$last['success'],'Real action controller lifecycle returns JSON');
historyReject(function () { (new Home_ShowWidget_View())->process(new Vtiger_Request(array('name'=>'History','linkid'=>8))); },'ShowWidget rejects a forged link before generic creation');
// Equal timestamps, two sources and denied runs must not drop or duplicate entries.
$db->pdo->beginTransaction();for($i=200;$i<245;$i++){historyTrack($i,10,1);historyDetail($i,'phone','a','b');}
$seen=array();$cursor='';$pages=0;do{$page=(new Home_ActivityHistory_Model())->page(array(),$cursor);foreach($page['events'] as $event){historyCheck(!isset($seen[$event['key']]),'No duplicate across chronological pages');$seen[$event['key']]=true;}$cursor=$page['next'];$pages++;}while($cursor&&$pages<10);
historyCheck(count($seen)===51&&$pages===3,'Keyset pagination retains all equal-time tracker and comment events');
$firstPage=(new Home_ActivityHistory_Model())->page(array());$token=$firstPage['next'];historyCheck((bool)preg_match('/\A[a-f0-9]{48}\z/D',$token),'Client cursor is opaque random state');
$snapshotKeys=array_column($firstPage['events'],'key');historyTrack(3000,10,1,2);
$samePage=(new Home_ActivityHistory_Model())->page(array(),$firstPage['cursor']);
historyCheck(array_column($samePage['events'],'key')===$snapshotKeys,'Returning to a page retains its snapshot despite new same-time events');
$db->pdo->exec('DELETE FROM vtiger_modtracker_basic WHERE id=3000');
historyReject(function () use ($token) { (new Home_ActivityHistory_Model())->page(array('kind'=>'create'),$token); },'Cursor cannot be reused with changed filters');
historyReject(function () use ($token) { (new Home_ActivityHistory_Model())->page(array(),$token,'widget-9'); },'Cursor cannot cross contexts');
Users_Record_Model::$id=2;historyReject(function () use ($token) { (new Home_ActivityHistory_Model())->page(array(),$token); },'Cursor cannot cross users');Users_Record_Model::$id=1;
$_SESSION['home_history_cursors'][$token]['expires']=time()-1;historyReject(function () use ($token) { (new Home_ActivityHistory_Model())->page(array(),$token); },'Expired cursors are rejected');
$db->pdo->rollBack();
$db->pdo->beginTransaction();$later=(new DateTimeImmutable($time))->modify('+1 minute')->format('Y-m-d H:i:s');for($i=1000;$i<1600;$i++){historyTrack($i,12,2,0,'Accounts',$later);}
$db->queries=array();$partial=(new Home_ActivityHistory_Model())->page(array());historyCheck(!$partial['events']&&$partial['partial']&&$partial['hasMore'],'Dense denied runs yield a bounded continuation without a false global no-results claim');
$candidateQueries=array_filter($db->queries,function ($q) { return strpos($q[0],'FORCE INDEX')!==false; });historyCheck(count($candidateQueries)<=10,'At most ten bounded candidate queries per page');
foreach($candidateQueries as $query){historyCheck(strpos($query[0],'LIMIT 100')!==false&&stripos($query[0],'OFFSET')===false,'Each candidate seek is bounded and has no offset');}
$resumed=(new Home_ActivityHistory_Model())->page(array(),$partial['next']);historyCheck(count($resumed['events'])===6,'Continuation resumes after inaccessible entries without losing visible entries');$db->pdo->rollBack();
// Real Smarty templates and labels in both languages; fixtures feed the browser test.
$historyFixture=sys_get_temp_dir().'/berlicrm-home-history-'.bin2hex(random_bytes(5));mkdir($historyFixture);
$smartyRoot=getenv('SMARTY_TEST_ROOT') ?: 'vendor/smarty/smarty';$composer=json_decode(file_get_contents($smartyRoot.'/composer.json'),true);foreach($composer['autoload']['files']??array() as $file){require_once $smartyRoot.'/'.$file;}
spl_autoload_register(function($class)use($smartyRoot){if(strpos($class,'Smarty\\')===0){$file=$smartyRoot.'/src/'.str_replace('\\','/',substr($class,7)).'.php';if(is_file($file)){require $file;}}});
foreach(array('de_de','en_us') as $locale){require 'languages/'.$locale.'/Vtiger.php';require 'languages/'.$locale.'/Home.php';
    $view=new Home_ActivityHistory_View();$view->process(new Vtiger_Request());$viewer=$view->getViewer(new Vtiger_Request());$html=$viewer->values['html'];historyCheck(strpos($html,'data-labels=')!==false&&strpos($html,'name="search"')!==false,'Actual full-view template renders');file_put_contents($historyFixture.'/'.$locale.'-page.html',$html);
    $dashboard=new Home_History_Dashboard();$dashboard->process(new Vtiger_Request(array('widgetid'=>9)));$widgetHtml=$dashboard->getViewer(new Vtiger_Request())->values['html'];historyCheck(strpos($widgetHtml,'view=ActivityHistory')!==false,'Actual widget links to full view');file_put_contents($historyFixture.'/'.$locale.'-widget.html',$widgetHtml);
}
$db->pdo->beginTransaction();for($i=300;$i<335;$i++){historyTrack($i,10,($i%2)+1);historyDetail($i,'phone','old','new');}
historyDetail(334,'status','Open','Working');
$pageFixture=(new Home_ActivityHistory_Model())->page(array());
file_put_contents($historyFixture.'/page-state.json',json_encode($pageFixture,JSON_THROW_ON_ERROR));
file_put_contents($historyFixture.'/detail-state.json',json_encode((new Home_ActivityHistory_Model())->detail($pageFixture['events'][0]['key']),JSON_THROW_ON_ERROR));
file_put_contents($historyFixture.'/widget-state.json',json_encode((new Home_ActivityHistory_Model())->page(array(),'','widget-9'),JSON_THROW_ON_ERROR));$db->pdo->rollBack();
echo $checks.' Home history checks passed on PHP '.PHP_VERSION.".\nFixtures: ".$historyFixture."\n";
