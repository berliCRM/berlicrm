<?php
/**
 * Targeted CLI schema installation using the existing CRM and shipped local Gantt assets.
 * Standalone console entry; the regular db_update.php workflow remains unchanged.
 * Usage: php8.2 include/utils/ProjectGanttCli.php --gantt-only | --gantt-check | --gantt-help
 * @package berliCRM.Project.Gantt
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Run this operation from the CRM server's console.\n"); }
$ganttArguments=array_slice($argv,1);
if ($ganttArguments===array('--gantt-help')) {
    fwrite(STDOUT,"Usage: php8.2 include/utils/ProjectGanttCli.php --gantt-only | --gantt-check\n"
        ."--gantt-only: install missing Gantt tables and preserve existing planning data.\n"
        ."--gantt-check: check local Gantt assets and existing tables without database writes.\n"
        ."Uses existing CRM dependencies. No Composer, downloads or other module updates.\n");
    exit(0);
}
if ($ganttArguments!==array('--gantt-only') && $ganttArguments!==array('--gantt-check')) {
    fwrite(STDERR,"Unknown or combined arguments. Use php8.2 include/utils/ProjectGanttCli.php --gantt-help\n");exit(2);
}
$ganttCheckOnly=$ganttArguments===array('--gantt-check');$ganttCompleted=false;
/**
 * Report unexpected fatal shutdowns without declaring a partial installation successful.
 * @return void
 */
register_shutdown_function(function () use (&$ganttCompleted) {
    $error=error_get_last();
    if (!$ganttCompleted && $error && in_array($error['type'],array(E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR),true)) {
        fwrite(STDERR,"Gantt operation stopped unexpectedly; review the PHP error log.\n");
    }
});
/**
 * Print and flush progress even when PHP output buffering is configured globally.
 * @param string $message Current stage.
 * @return void
 */
$ganttProgress=function ($message) { fwrite(STDOUT,'['.date('H:i:s').'] '.$message.PHP_EOL);fflush(STDOUT); };
$ganttProgress($ganttCheckOnly?'Checking Gantt installation without Composer':'Starting Gantt-only database update without Composer');
try {
    if (PHP_VERSION_ID<80200 || PHP_VERSION_ID>=80600) { throw new RuntimeException('Run using PHP >= 8.2 and < 8.6; this process uses PHP '.PHP_VERSION.'.'); }
    $ganttRoot=dirname(__DIR__,2);
    if (!chdir($ganttRoot)) { throw new RuntimeException('Cannot access the CRM root directory.'); }
    foreach(array('config.php','config.inc.php','vendor/autoload.php','includes/Loader.php','includes/runtime/BaseModel.php','include/utils/utils.php','include/utils/ProjectGantt.php',
        'libraries/dhtmlx-gantt/dhtmlxgantt.js','libraries/dhtmlx-gantt/dhtmlxgantt.css','libraries/dhtmlx-gantt/LICENSE.md','libraries/dhtmlx-gantt/version.json') as $file) {
        if (!is_readable($file) || filesize($file)===0) { throw new RuntimeException('Missing required CRM/Gantt file: '.$file.'. Copy the complete runtime files first.'); }
    }
    $ganttLibrary=json_decode(file_get_contents('libraries/dhtmlx-gantt/version.json'),true,32,JSON_THROW_ON_ERROR);
    if (($ganttLibrary['license']??'')!=='MIT' || ($ganttLibrary['package']??'')!=='npm-asset/dhtmlx-gantt'
        || !preg_match('/\A10\.\d+\.\d+\z/D',$ganttLibrary['version']??'') || version_compare($ganttLibrary['version'],'10.1.0','<')
        || strpos(file_get_contents('libraries/dhtmlx-gantt/LICENSE.md'),'The MIT License')===false) {
        throw new RuntimeException('The local MIT Community Gantt assets are incomplete or unsupported. Copy the complete runtime files first.');
    }
    $ganttProgress('Local DHTMLX Gantt Community '.$ganttLibrary['version'].' (MIT) verified');
    $ganttProgress('Loading existing CRM configuration and database connection');
    // Keep configuration variables in the global scope expected by PearDatabase and CRM utilities.
    require_once 'config.php';
    require_once 'includes/Loader.php';
    require_once 'includes/runtime/BaseModel.php';
    require_once 'include/utils/utils.php';
    require_once 'include/utils/ProjectGantt.php';
    $adb=PearDatabase::getInstance();
    if (!$ganttCheckOnly) {
        if ($adb->isMySQL()) {
            foreach(array('SET SESSION innodb_lock_wait_timeout=30','SET SESSION lock_wait_timeout=30') as $sql) {
                if (!$adb->pquery($sql,array())) { throw new RuntimeException('Cannot set the session database lock timeout.'); }
            }
        }
        BerliCRM_Project_Gantt_Installer::install($adb,$ganttProgress);
    }
    $ganttProgress('Verifying Gantt tables');$ganttTables=$adb->get_tables();
    foreach(array('plan','links','effort','assignments','capacity','availability','history') as $suffix) {
        $table='vtiger_project_gantt_'.$suffix;
        if (!in_array($table,$ganttTables,true)) { throw new RuntimeException('Missing table '.$table.'. Run php8.2 include/utils/ProjectGanttCli.php --gantt-only'); }
    }
    $ganttCompleted=true;
    $ganttProgress($ganttCheckOnly?'OK: Local Gantt assets and all seven tables are present.':'OK: Gantt database update completed. Reload Project planning.');
    exit(0);
} catch (Throwable $error) {
    $ganttCompleted=true;fwrite(STDERR,'Gantt operation failed: '.$error->getMessage().PHP_EOL);exit(1);
}
