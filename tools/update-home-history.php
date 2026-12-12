<?php
/** Run once from the CRM root before enabling the new Home history reader. */
require_once __DIR__.'/../include/utils/HomeHistory.php';
if (!BerliCRM_HomeHistory_Installer::isConsoleRuntime()) { http_response_code(403); exit('Console only'); }
chdir(dirname(__DIR__));
$historyOutput=defined('STDOUT')?STDOUT:fopen('php://stdout','wb');
$historyErrors=defined('STDERR')?STDERR:fopen('php://stderr','wb');
try {
    $historyArguments=$_SERVER['argv'] ?? ($argv ?? array('tools/update-home-history.php'));
    if (array_diff(array_slice($historyArguments,1),array('--check'))) { throw new RuntimeException('Usage: php tools/update-home-history.php [--check]'); }
    $historyCheckOnly=in_array('--check',$historyArguments,true);
    // Direct php-cgi may have neither argv nor STDOUT; match the cron invocation style.
    $historyQuery=getenv('QUERY_STRING');
    if ($historyQuery!==false && $historyQuery!=='') {
        parse_str($historyQuery,$historyOptions);
        if (array_keys($historyOptions)!==array('check') || !is_string($historyOptions['check']) || $historyOptions['check']!=='1') { throw new RuntimeException('Only QUERY_STRING=check=1 is supported.'); }
        $historyCheckOnly=true;
    }
    require_once 'config.php';
    require_once 'vendor/autoload.php';
    require_once 'include/database/PearDatabase.php';
    require_once 'include/utils/HomeHistory.php';
    $db=PearDatabase::getInstance();
    if ($historyCheckOnly) {
        $found=BerliCRM_HomeHistory_Installer::inspect($db);
        foreach (BerliCRM_HomeHistory_Installer::definitions() as $key=>$definition) { echo $key.': '.($found[$key] ?? 'MISSING').PHP_EOL; }
        exit(count($found)===count(BerliCRM_HomeHistory_Installer::definitions())?0:1);
    }
    BerliCRM_HomeHistory_Installer::install($db,function ($message) use ($historyOutput) { fwrite($historyOutput,$message.PHP_EOL); fflush($historyOutput); });
    echo "Home history indexes ready. No history entries were changed.\n";
} catch (Throwable $error) { fwrite($historyErrors,$error->getMessage().PHP_EOL); exit(1); }
