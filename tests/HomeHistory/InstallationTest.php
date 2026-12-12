<?php
/** Execute fresh-install table definitions against an isolated SQLite database. */
chdir(dirname(__DIR__, 2));
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
require 'include/utils/HomeHistory.php';
$checks = 0;
function installationCheck($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}
function installationTables($path) {
    $xml = simplexml_load_file($path);
    $tables = array();
    foreach ($xml->tables->table as $table) { $tables[(string)$table->name] = (string)$table->sql; }
    return $tables;
}
class InstallationDatabase {
    public $pdo, $alters = 0, $allowDdl = false, $failDdl = false, $lockSettings = array();
    public function __construct() { $this->pdo = new PDO('sqlite::memory:', null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)); }
    public function pquery($sql, $params) {
        if (strpos($sql, 'SET SESSION ') === 0) { $this->lockSettings[] = $sql; return true; }
        if (strpos($sql, 'ALTER TABLE') === 0) {
            if (!$this->allowDdl) { throw new RuntimeException('Fresh installation must already contain all history indexes.'); }
            if ($this->failDdl) { return false; }
            if (!preg_match('/\AALTER TABLE `([a-z_]+)` (.*), ALGORITHM=INPLACE, LOCK=NONE\z/', $sql, $match)) { throw new RuntimeException('Blocking or malformed DDL: '.$sql); }
            preg_match_all('/ADD INDEX `([a-z_]+)` \(([^)]+)\)/', $match[2], $indexes, PREG_SET_ORDER);
            foreach ($indexes as $index) { $this->pdo->exec('CREATE INDEX `'.$index[1].'` ON `'.$match[1].'` ('.$index[2].')'); }
            $this->alters++;
            return true;
        }
        if (!preg_match('/\ASHOW INDEX FROM `([a-z_]+)`\z/', $sql, $match)) { throw new RuntimeException('Unexpected query: '.$sql); }
        $rows = array();
        foreach ($this->pdo->query('PRAGMA index_list('.$match[1].')')->fetchAll(PDO::FETCH_ASSOC) as $index) {
            foreach ($this->pdo->query('PRAGMA index_info('.$index['name'].')')->fetchAll(PDO::FETCH_ASSOC) as $column) {
                $rows[] = array('key_name'=>$index['name'], 'seq_in_index'=>$column['seqno']+1, 'column_name'=>$column['name']);
            }
        }
        return (object)array('rows'=>$rows, 'offset'=>0);
    }
    public function fetchByAssoc($result, $index=-1, $decode=false) { return $result->rows[$result->offset++] ?? false; }
}
function installationCreate($db, $sql, $table) {
    // Keep columns, defaults and keys; translate only MySQL syntax unsupported by SQLite.
    $indexes = array();
    $sql = preg_replace_callback('/^\s*KEY `([^`]+)` \(([^\n]+)\),?\s*$/m', function ($match) use (&$indexes) { $indexes[$match[1]] = $match[2]; return ''; }, trim($sql));
    $sql = preg_replace('/\s+ENGINE=.*\z/s', '', $sql);
    $sql = preg_replace('/\s+COLLATE\s+utf8\w*/i', '', $sql);
    $sql = preg_replace('/,\s*\)\s*\z/', ')', $sql);
    $db->pdo->exec($sql);
    foreach ($indexes as $name=>$columns) { $db->pdo->exec('CREATE INDEX `'.$name.'` ON `'.$table.'` ('.$columns.')'); }
}
$manifest = installationTables('pkg/vtiger/modules/ModTracker/manifest.xml');
$schema = installationTables('pkg/vtiger/modules/ModTracker/modules/ModTracker/schema.xml');
installationCheck($manifest === $schema, 'Module manifest and schema define identical tracking tables.');
$module = simplexml_load_file('pkg/vtiger/modules/ModTracker/manifest.xml');
installationCheck((string)$module->version === '1.7', 'Module version is 1.7.');
$base = file_get_contents('schema/DatabaseSchema.sql');
installationCheck((bool)preg_match('/CREATE TABLE IF NOT EXISTS `vtiger_crmentity` \(.*?\) ENGINE=[^;]+;/s', $base, $match), 'Base entity schema found.');
$entitySql = $match[0];
foreach (array('manifest'=>$manifest, 'schema'=>$schema) as $source=>$tables) {
    $db = new InstallationDatabase();
    installationCreate($db, $entitySql, 'vtiger_crmentity');
    foreach ($tables as $table=>$sql) { installationCreate($db, $sql, $table); }
    $found = BerliCRM_HomeHistory_Installer::inspect($db);
    foreach (BerliCRM_HomeHistory_Installer::definitions() as $role=>$definition) {
        installationCheck(isset($found[$role]), $source.': required index role ready: '.$role);
    }
    BerliCRM_HomeHistory_Installer::install($db);
    installationCheck($db->alters === 0, $source.': fresh installation requires no index rebuild.');
    installationCheck($found['details'] === 'modtracker_detail_id_idx', $source.': existing detail index reused.');
}
$archive = new PharData('packages/vtiger/mandatory/ModTracker.zip');
installationCheck((string)simplexml_load_string($archive['manifest.xml']->getContent())->version === '1.7', 'Shipped installer package is version 1.7.');
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('pkg/vtiger/modules/ModTracker', FilesystemIterator::SKIP_DOTS));
$sourceCount = 0;
foreach ($files as $file) {
    $name = str_replace('\\', '/', substr($file->getPathname(), strlen('pkg/vtiger/modules/ModTracker') + 1));
    installationCheck(isset($archive[$name]) && $archive[$name]->getContent() === file_get_contents($file->getPathname()), 'Shipped package matches source: '.$name);
    $sourceCount++;
}
installationCheck(iterator_count(new RecursiveIteratorIterator($archive)) === $sourceCount, 'No stale or extra files in shipped module package.');
// Execute the actual updater function without Composer, application bootstrap or production data.
class BerliCRM_Module_Package_Update {
    public static $runs = 0;
    public function __construct($db, $root) {}
    public function run() { self::$runs++; return array('changed'=>false, 'messages'=>array('Packages ready.')); }
}
$updater = file_get_contents('db_update.php');
$start = strpos($updater, 'function berli_updateModulePackages(');
$end = strpos($updater, "\n/**", $start);
$function = str_replace('__DIR__', var_export(getcwd(), true), substr($updater, $start, $end-$start));
eval($function);
global $adb;
$adb = $db;
$states = array('modules'=>array(), 'crm'=>array()); $rendered = array();
$render = function ($title, $outcome) use (&$rendered) { $rendered[] = array($title, $outcome); };
ob_start();
$report = berli_updateModulePackages($states, $render);
installationCheck($report !== null && $states['modules']['state'] === 'success' && !$rendered, 'Ready indexes succeed through the actual updater function.');
installationCheck(in_array('Home history indexes ready.', $report['messages'], true), 'Updater result reports successful history preparation.');
$db->allowDdl = true;
foreach (array('time','module','actor') as $role) { $db->pdo->exec('DROP INDEX `'.BerliCRM_HomeHistory_Installer::definitions()[$role][1].'`'); }
$report = berli_updateModulePackages($states, $render);
installationCheck($report !== null && count(BerliCRM_HomeHistory_Installer::inspect($db)) === 6 && $db->alters === 1, 'Existing installation receives three missing tracker indexes in one online ALTER.');
installationCheck($db->lockSettings === array('SET SESSION lock_wait_timeout=30','SET SESSION innodb_lock_wait_timeout=30'), 'Shared updater bounds metadata and InnoDB lock waits.');
berli_updateModulePackages($states, $render);
installationCheck($db->alters === 1, 'Repeated current-release updates do not rebuild indexes.');
$db->pdo->exec('DROP INDEX home_history_comments_idx'); $db->failDdl = true;
$report = berli_updateModulePackages($states, $render);
installationCheck($report === null && $states['modules']['state'] === 'error' && $states['crm']['state'] === 'error', 'Failed history index build stops the updater before release advancement.');
installationCheck(count($rendered) === 1 && $rendered[0][1] === 'error', 'Existing updater error page is used for index failures.');
installationCheck(strpos($states['modules']['message'], 'No blocking fallback') !== false, 'Index failure explains that no blocking fallback was used.');
$db->failDdl = false;
installationCheck(berli_updateModulePackages($states, $render) !== null && count(BerliCRM_HomeHistory_Installer::inspect($db)) === 6, 'Retry repairs the missing index after a failed attempt.');
ob_end_clean();
installationCheck(BerliCRM_Module_Package_Update::$runs === 5, 'Native module reconciliation remains part of every invocation.');
echo $checks." Home history installation checks passed on PHP ".PHP_VERSION.".\n";
