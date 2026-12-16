<?php

error_reporting(E_ALL);

require_once dirname(__DIR__, 2) . '/include/utils/ComposerUpdate.php';
require_once dirname(__DIR__, 2) . '/include/utils/UpdatePage.php';

function updateTestCheck($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function updateTestProject()
{
    $directory = sys_get_temp_dir() . '/berlicrm-update-test-' . bin2hex(random_bytes(6));
    mkdir($directory, 0700, true);
    mkdir($directory . '/vendor', 0700, true);
    file_put_contents($directory . '/composer.json', '{}');
    file_put_contents($directory . '/composer.lock', '{}');
    return $directory;
}

function updateTestRemove($directory)
{
    if (!is_dir($directory)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($directory);
}

function updateTestExpectFailure($callback, $messagePart)
{
    try {
        $callback();
    } catch (RuntimeException $exception) {
        updateTestCheck(strpos($exception->getMessage(), $messagePart) !== false, 'Unexpected failure: ' . $exception->getMessage());
        return;
    }
    throw new RuntimeException('Expected failure did not occur: ' . $messagePart);
}

function updateTestIsPhpProbe($arguments)
{
    return in_array('-r', $arguments, true)
        && in_array('echo PHP_SAPI . "|" . PHP_VERSION_ID . "|" . PHP_VERSION;', $arguments, true);
}

foreach (array(
    array(80200, '8.2.0'),
    array(80599, '8.5.99'),
) as $supportedPhp) {
    $runner = function ($arguments) use ($supportedPhp) {
        return updateTestIsPhpProbe($arguments)
            ? array('code' => 0, 'output' => array(
                'Xdebug: [Step Debug] Could not connect to debugging client.',
                'cli|' . $supportedPhp[0] . '|' . $supportedPhp[1],
            ))
            : array('code' => 127, 'output' => array('not found'));
    };
    $php = (new BerliCRM_Composer_Update($runner))->findPhpCli(__DIR__);
    updateTestCheck($php['version_id'] === $supportedPhp[0], 'Supported PHP version was rejected: ' . $supportedPhp[1]);
}

foreach (array(
    array(70433, '7.4.33'),
    array(80199, '8.1.99'),
    array(80600, '8.6.0'),
) as $unsupportedPhp) {
    $runner = function ($arguments) use ($unsupportedPhp) {
        return updateTestIsPhpProbe($arguments)
            ? array('code' => 0, 'output' => array('cli|' . $unsupportedPhp[0] . '|' . $unsupportedPhp[1]))
            : array('code' => 127, 'output' => array('not found'));
    };
    updateTestExpectFailure(function () use ($runner) {
        (new BerliCRM_Composer_Update($runner))->findPhpCli(__DIR__);
    }, 'requires PHP >= 8.2 and < 8.6');
}

$runner = function ($arguments) {
    if (!updateTestIsPhpProbe($arguments)) {
        return array('code' => 127, 'output' => array('not found'));
    }
    return $arguments[0] === 'php8.4'
        ? array('code' => 0, 'output' => array('cli|80427|8.4.27'))
        : array('code' => 0, 'output' => array('cli|70433|7.4.33'));
};
$php = (new BerliCRM_Composer_Update($runner))->findPhpCli(__DIR__);
updateTestCheck($php['display'] === 'php8.4', 'PHP 7.4 was not skipped in favor of PHP 8.4');

$project = updateTestProject();
try {
    $runner = function ($arguments) {
        if ($arguments[0] === 'composer') {
            return array(
                'code' => 0,
                'output' => array('Composer version 2.7.9 PHP version 7.4.33 (/usr/bin/php7.4)'),
            );
        }
        return array('code' => 127, 'output' => array('not found'));
    };
    $php = array(
        'argv' => array('php8.4'),
        'display' => 'php8.4',
        'version' => '8.4.27',
        'version_id' => 80427,
        'sapi' => 'cli',
    );
    updateTestCheck(
        (new BerliCRM_Composer_Update($runner))->findComposer($project, $php) === null,
        'Global Composer running under PHP 7.4 was accepted'
    );
} finally {
    updateTestRemove($project);
}

$previousRootVersion = getenv('COMPOSER_ROOT_VERSION');
putenv('COMPOSER_ROOT_VERSION=original-test-version');
$project = updateTestProject();
try {
    $commands = array();
    $workingDirectories = array();
    $rootVersions = array();
    $progressStates = array();
    $runner = function ($arguments, $workingDirectory) use (
        &$commands,
        &$workingDirectories,
        &$rootVersions,
        $project
    ) {
        $commands[] = $arguments;
        $workingDirectories[] = $workingDirectory;
        $rootVersions[] = getenv('COMPOSER_ROOT_VERSION');
        if (updateTestIsPhpProbe($arguments)) {
            return array('code' => 0, 'output' => array('cli|80200|8.2.0'));
        }
        if ($arguments[0] === 'composer' && in_array('--version', $arguments, true)) {
            if (realpath($workingDirectory) === realpath($project)) {
                return array('code' => 128, 'output' => array('fatal: detected dubious ownership in repository'));
            }
            return array('code' => 0, 'output' => array('Composer version 2.test PHP version 8.2.0 (/usr/bin/php8.2)'));
        }
        if (in_array('install', $arguments, true)) {
            file_put_contents($project . '/vendor/autoload.php', '<?php');
            return array('code' => 0, 'output' => array('Installed from lock file'));
        }
        return array('code' => 1, 'output' => array('unexpected command'));
    };
    $progressReporter = function ($state) use (&$progressStates) { $progressStates[] = $state; };
    $result = (new BerliCRM_Composer_Update($runner, null, $progressReporter))->installLockedDependencies($project);
    updateTestCheck($result['command'] === 'composer', 'Global Composer was not selected');
    updateTestCheck($result['php_version'] === '8.2.0', 'Global Composer PHP version was not reported');
    updateTestCheck($result['php_binary'] === '/usr/bin/php8.2', 'Global Composer PHP binary was not reported');
    updateTestCheck(
        count(array_unique($rootVersions)) === 1 && $rootVersions[0] === BerliCRM_Composer_Update::ROOT_PACKAGE_VERSION,
        'Composer commands ran without the explicit root package version'
    );
    updateTestCheck(
        getenv('COMPOSER_ROOT_VERSION') === 'original-test-version',
        'Previous Composer root package version was not restored'
    );
    foreach ($commands as $index => $command) {
        if (in_array('--version', $command, true)) {
            updateTestCheck(
                realpath($workingDirectories[$index]) !== realpath($project),
                'Composer version detection inspected the project Git repository'
            );
        }
        if (in_array('install', $command, true)) {
            updateTestCheck(
                realpath($workingDirectories[$index]) === realpath($project),
                'Composer install did not run against the project directory'
            );
        }
    }
    $flatCommands = implode(' ', array_map(function ($command) { return implode(' ', $command); }, $commands));
    updateTestCheck(strpos($flatCommands, ' install ') !== false, 'Composer install was not executed');
    updateTestCheck(strpos($flatCommands, ' update ') === false, 'Composer update must never be executed');
    updateTestCheck($progressStates === array(
        'checking_environment', 'locating_composer', 'installing_dependencies', 'complete',
    ), 'Unexpected progress states for global Composer');
} finally {
    updateTestRemove($project);
    if ($previousRootVersion === false) {
        putenv('COMPOSER_ROOT_VERSION');
    } else {
        putenv('COMPOSER_ROOT_VERSION=' . $previousRootVersion);
    }
}

$project = updateTestProject();
try {
    $runner = function ($arguments) {
        if (updateTestIsPhpProbe($arguments)) {
            return array('code' => 0, 'output' => array('cli|80200|8.2.0'));
        }
        if (in_array('--version', $arguments, true)) {
            return array('code' => 0, 'output' => array('Composer version 2.test PHP version 8.2.0 (/usr/bin/php8.2)'));
        }
        return array('code' => 0, 'output' => array('install reported success'));
    };
    updateTestExpectFailure(function () use ($project, $runner) {
        (new BerliCRM_Composer_Update($runner))->installLockedDependencies($project);
    }, 'without creating vendor/autoload.php');
} finally {
    updateTestRemove($project);
}

$project = updateTestProject();
try {
    $runner = function ($arguments) {
        if (updateTestIsPhpProbe($arguments)) {
            return array('code' => 0, 'output' => array('cli|80200|8.2.0'));
        }
        return array('code' => 127, 'output' => array('not found'));
    };
    $downloadFailure = function () { return false; };
    updateTestExpectFailure(function () use ($project, $runner, $downloadFailure) {
        (new BerliCRM_Composer_Update($runner, $downloadFailure))->installLockedDependencies($project);
    }, 'installer signature');
} finally {
    updateTestRemove($project);
}

if (!class_exists('Vtiger_Utils')) {
    class Vtiger_Utils
    {
        public static function CheckTable($table)
        {
            global $adb;
            return isset($adb->tables[$table]);
        }
    }
}

class UpdateTestPBXModule
{
    public $deleteArgument;

    public function delete($triggerPreUninstall = true)
    {
        $this->deleteArgument = $triggerPreUninstall;
        if ($triggerPreUninstall) {
            throw new RuntimeException('Call to a member function fatal() on null');
        }
    }
}

if (!class_exists('Vtiger_Module')) {
    class Vtiger_Module
    {
        public static $testInstance;

        public static function getInstance($name)
        {
            return $name === 'PBXManager' ? self::$testInstance : false;
        }
    }
}

class UpdateTestPBXDatabase
{
    public $tables;
    public $columns = array('vtiger_users' => array('id', 'phone_crm_extension'));
    public $queries = array();
    public $dieOnError = true;

    public function __construct()
    {
        $this->tables = array_fill_keys(array(
            'vtiger_crmentity', 'vtiger_eventhandler_module', 'vtiger_eventhandlers',
            'vtiger_settings_field', 'vtiger_links', 'vtiger_actionmapping',
            'vtiger_profile2utility', 'vtiger_field', 'vtiger_profile2field',
            'vtiger_def_org_field', 'vtiger_fieldmodulerel', 'vtiger_users',
            'vtiger_pbxmanager', 'vtiger_pbxmanagercf', 'vtiger_pbxmanager_gateway',
            'vtiger_pbxmanager_phonelookup',
        ), true);
    }

    public function pquery($sql, $parameters)
    {
        $this->queries[] = array($sql, $parameters);
        if (strpos($sql, 'SELECT actionid') === 0) {
            return array(array('actionid' => 91), array('actionid' => 92));
        }
        if (strpos($sql, 'SELECT fieldid') === 0) {
            return array(array('fieldid' => 501));
        }
        if (preg_match('/^DROP TABLE `([^`]+)`/', $sql, $matches)) {
            unset($this->tables[$matches[1]]);
        }
        if (strpos($sql, 'ALTER TABLE vtiger_users DROP COLUMN phone_crm_extension') === 0) {
            $this->columns['vtiger_users'] = array('id');
        }
        return true;
    }

    public function num_rows($result)
    {
        return is_array($result) ? count($result) : 0;
    }

    public function query_result($result, $row, $column)
    {
        return $result[$row][$column];
    }

    public function getColumnNames($table)
    {
        return isset($this->columns[$table]) ? $this->columns[$table] : array();
    }
}

require_once dirname(__DIR__, 2) . '/include/utils/PBXManagerCleanup.php';
$pbxRoot = sys_get_temp_dir() . '/berlicrm-pbx-test-' . bin2hex(random_bytes(6));
mkdir($pbxRoot . '/packages/vtiger/mandatory', 0700, true);
mkdir($pbxRoot . '/modules/PBXManager', 0700, true);
mkdir($pbxRoot . '/layouts/vlayout/modules/PBXManager', 0700, true);
file_put_contents($pbxRoot . '/packages/vtiger/mandatory/PBXManager.zip', 'obsolete');
file_put_contents($pbxRoot . '/modules/PBXManager/legacy.php', '<?php $log->fatal("Links Removed");');
file_put_contents($pbxRoot . '/layouts/vlayout/modules/PBXManager/legacy.tpl', 'obsolete');
$adb = new UpdateTestPBXDatabase();
$legacyModule = new UpdateTestPBXModule();
Vtiger_Module::$testInstance = $legacyModule;
(new BerliCRM_PBXManager_Cleanup($adb, $pbxRoot))->run();
updateTestCheck($legacyModule->deleteArgument === false, 'Legacy PBX uninstall handler was not bypassed');
updateTestCheck(!isset($adb->tables['vtiger_pbxmanager_phonelookup']), 'PBX lookup table was retained');
updateTestCheck(!in_array('phone_crm_extension', $adb->columns['vtiger_users'], true), 'Legacy user extension column was retained');
updateTestCheck(!is_dir($pbxRoot . '/modules/PBXManager'), 'Legacy PBX module files were retained');
Vtiger_Module::$testInstance = false;
(new BerliCRM_PBXManager_Cleanup($adb, $pbxRoot))->run();
updateTestRemove($pbxRoot);

$project = updateTestProject();
try {
    file_put_contents($project . '/composer.phar', 'phar');
    $runner = function ($arguments) use ($project) {
        if (updateTestIsPhpProbe($arguments)) {
            return $arguments[0] === 'php8.2'
                ? array('code' => 0, 'output' => array('cli|80200|8.2.0'))
                : array('code' => 127, 'output' => array('not usable'));
        }
        if ($arguments[0] === 'composer') {
            return array('code' => 127, 'output' => array('not found'));
        }
        if (in_array('--version', $arguments, true)) {
            return array('code' => 0, 'output' => array('Composer version 2.local'));
        }
        if (in_array('install', $arguments, true)) {
            file_put_contents($project . '/vendor/autoload.php', '<?php');
            return array('code' => 0, 'output' => array());
        }
        return array('code' => 1, 'output' => array());
    };
    $result = (new BerliCRM_Composer_Update($runner))->installLockedDependencies($project);
    updateTestCheck($result['command'] === 'php8.2 composer.phar', 'Local composer.phar was not selected');
    updateTestCheck($result['php_version'] === '8.2.0', 'Local Composer did not retain the validated PHP version');
} finally {
    updateTestRemove($project);
}

$project = updateTestProject();
try {
    $setupContents = '<?php // verified test installer';
    $downloader = function ($url, $destination) use ($setupContents) {
        $contents = strpos($url, 'installer.sig') !== false ? hash('sha384', $setupContents) : $setupContents;
        return file_put_contents($destination, $contents) !== false;
    };
    $commands = array();
    $composerHomeDuringInstaller = false;
    $progressStates = array();
    $runner = function ($arguments) use ($project, &$commands, &$composerHomeDuringInstaller) {
        $commands[] = $arguments;
        if (updateTestIsPhpProbe($arguments)) {
            return $arguments[0] === 'php8.2'
                ? array('code' => 0, 'output' => array('cli|80200|8.2.0'))
                : array('code' => 127, 'output' => array('not usable'));
        }
        if ($arguments[0] === 'composer') {
            return array('code' => 127, 'output' => array('not found'));
        }
        if (isset($arguments[1]) && strpos($arguments[1], 'berlicrm-composer-setup-') !== false) {
            $composerHomeDuringInstaller = getenv('COMPOSER_HOME');
            file_put_contents($project . '/composer.phar', 'phar');
            return array('code' => 0, 'output' => array());
        }
        if (in_array('--version', $arguments, true)) {
            return array('code' => 0, 'output' => array('Composer version 2.downloaded'));
        }
        if (in_array('install', $arguments, true)) {
            file_put_contents($project . '/vendor/autoload.php', '<?php');
            return array('code' => 0, 'output' => array());
        }
        return array('code' => 1, 'output' => array());
    };
    $progressReporter = function ($state) use (&$progressStates) { $progressStates[] = $state; };
    $result = (new BerliCRM_Composer_Update($runner, $downloader, $progressReporter))->installLockedDependencies($project);
    updateTestCheck($result['version'] === 'Composer version 2.downloaded', 'Verified Composer download was not used');
    $installerCommands = array_values(array_filter($commands, function ($arguments) {
        return isset($arguments[1]) && strpos($arguments[1], 'berlicrm-composer-setup-') !== false;
    }));
    updateTestCheck(count($installerCommands) === 1 && $installerCommands[0][0] === 'php8.2', 'Composer installer did not use validated PHP CLI');
    updateTestCheck(is_string($composerHomeDuringInstaller) && $composerHomeDuringInstaller !== '', 'Composer installer ran without COMPOSER_HOME');
    updateTestCheck($progressStates === array(
        'checking_environment', 'locating_composer', 'downloading_composer',
        'installing_composer', 'installing_dependencies', 'complete',
    ), 'Unexpected progress states for downloaded Composer');
} finally {
    updateTestRemove($project);
}

$project = updateTestProject();
try {
    $runner = function ($arguments) {
        if (updateTestIsPhpProbe($arguments)) {
            return array('code' => 0, 'output' => array('cli|80200|8.2.0'));
        }
        return array('code' => 127, 'output' => array('not found'));
    };
    $badSignature = function ($url, $destination) {
        return file_put_contents($destination, strpos($url, 'installer.sig') !== false ? str_repeat('0', 96) : 'installer') !== false;
    };
    updateTestExpectFailure(function () use ($project, $runner, $badSignature) {
        (new BerliCRM_Composer_Update($runner, $badSignature))->installLockedDependencies($project);
    }, 'signature verification failed');
    updateTestCheck(!is_file($project . '/composer.phar'), 'Invalid installer created composer.phar');
} finally {
    updateTestRemove($project);
}

$project = updateTestProject();
try {
    $runner = function ($arguments) {
        if (updateTestIsPhpProbe($arguments)) {
            return array('code' => 0, 'output' => array('apache2handler|80200|8.2.0'));
        }
        return array('code' => 127, 'output' => array('not found'));
    };
    updateTestExpectFailure(function () use ($project, $runner) {
        (new BerliCRM_Composer_Update($runner))->findPhpCli($project);
    }, 'No supported PHP CLI binary');
} finally {
    updateTestRemove($project);
}

$project = updateTestProject();
try {
    $runner = function ($arguments) {
        if (updateTestIsPhpProbe($arguments)) {
            return array('code' => 0, 'output' => array('cli|80200|8.2.0'));
        }
        if (in_array('--version', $arguments, true)) {
            return array('code' => 0, 'output' => array('Composer version 2.test PHP version 8.2.0 (/usr/bin/php8.2)'));
        }
        return array('code' => 7, 'output' => array('install failed'));
    };
    updateTestExpectFailure(function () use ($project, $runner) {
        (new BerliCRM_Composer_Update($runner))->installLockedDependencies($project);
    }, 'exit code 7');
} finally {
    updateTestRemove($project);
}

$project = updateTestProject();
try {
    $fontPackage = realpath($project) . '/vendor/tecnickcom/tc-lib-pdf-font';
    mkdir($fontPackage, 0700, true);
    $fontCommandCount = 0;
    $failFontBuild = true;
    $runner = function ($arguments) use ($project, $fontPackage, &$fontCommandCount, &$failFontBuild) {
        if (updateTestIsPhpProbe($arguments)) {
            return array('code' => 0, 'output' => array('cli|80200|8.2.0'));
        }
        if (in_array('--version', $arguments, true)) {
            return array('code' => 0, 'output' => array('Composer version 2.test PHP version 8.2.0 (/usr/bin/php8.2)'));
        }
        if (in_array('install', $arguments, true)) {
            file_put_contents($project . '/vendor/autoload.php', '<?php');
            return array('code' => 0, 'output' => array('Installed from lock file'));
        }
        if (in_array($fontPackage . '/util/build_fonts.php', $arguments, true)) {
            ++$fontCommandCount;
            if ($failFontBuild) {
                return array('code' => 8, 'output' => array('Font sources could not be downloaded'));
            }
            mkdir($fontPackage . '/target/fonts/core', 0700, true);
            mkdir($fontPackage . '/target/fonts/dejavu', 0700, true);
            foreach (array('core/helvetica.json', 'core/helveticab.json', 'dejavu/dejavusans.json') as $file) {
                file_put_contents($fontPackage . '/target/fonts/' . $file, '{}');
            }
            return array('code' => 0, 'output' => array('PDF fonts generated'));
        }
        return array('code' => 1, 'output' => array('Unexpected command'));
    };
    $composer = new BerliCRM_Composer_Update($runner);
    updateTestExpectFailure(function () use ($composer, $project) {
        $composer->installLockedDependencies($project);
    }, 'Font sources could not be downloaded');
    $failFontBuild = false;
    $result = $composer->installLockedDependencies($project);
    updateTestCheck(in_array('PDF fonts generated', $result['output'], true), 'TCPDF fonts were not generated');
    $composer->installLockedDependencies($project);
    updateTestCheck($fontCommandCount === 2, 'TCPDF font generation did not skip the completed build');
} finally {
    updateTestRemove($project);
}

$updater = file_get_contents(dirname(__DIR__, 2) . '/db_update.php');
$moduleBasic = file_get_contents(dirname(__DIR__, 2) . '/vtlib/Vtiger/ModuleBasic.php');
$pbxCleanup = file_get_contents(dirname(__DIR__, 2) . '/include/utils/PBXManagerCleanup.php');
$composerBootstrap = file_get_contents(dirname(__DIR__, 2) . '/installComposer.php');
$composerPosition = strpos($updater, 'installLockedDependencies(__DIR__)');
$firstDatabaseChange = strpos($updater, 'installWorkflowMailTracking()');
$pbxPosition = strpos($updater, 'new BerliCRM_PBXManager_Cleanup');
$currentReleaseCheck = strpos($updater, 'if ($installedtag == $current_release_tag)');
updateTestCheck($composerPosition !== false && $composerPosition < $firstDatabaseChange, 'Composer does not run before database changes');
updateTestCheck($pbxPosition !== false && $pbxPosition < $currentReleaseCheck, 'PBX cleanup does not run for current releases');
updateTestCheck(strpos($pbxCleanup, '$module->delete(false)') !== false, 'PBX cleanup can still run the legacy uninstall handler');
updateTestCheck(strpos($moduleBasic, 'if($triggerPreUninstall)') !== false, 'Module deletion cannot suppress legacy uninstall handlers');
updateTestCheck(strpos($composerBootstrap, 'throw $exception;') !== false, 'Composer bootstrap still suppresses dependency failures');
updateTestCheck(strpos($composerBootstrap, 'Preparing the installation') !== false, 'Composer bootstrap has no waiting page');
updateTestCheck(strpos($composerBootstrap, "endpoint('status')") !== false, 'Composer bootstrap does not poll status');
updateTestCheck(strpos($composerBootstrap, "endpoint('install')") !== false, 'Composer bootstrap has no background install request');
updateTestCheck(strpos($composerBootstrap, 'flock($lock, LOCK_EX)') !== false, 'Composer bootstrap has no concurrency lock');
updateTestCheck(strpos($composerBootstrap, 'Try again') !== false, 'Composer bootstrap has no retry action');
updateTestCheck(stripos($composerBootstrap, 'jquery') === false, 'Composer waiting page introduced a jQuery dependency');

$project = updateTestProject();
$bootstrapKey = substr(hash('sha256', realpath($project)), 0, 16);
$bootstrapRuntime = sys_get_temp_dir() . '/berlicrm-composer-' . $bootstrapKey . '-';
try {
    mkdir($project . '/logs');
    mkdir($project . '/include/utils', 0700, true);
    copy(dirname(__DIR__, 2) . '/include/utils/ComposerUpdate.php', $project . '/include/utils/ComposerUpdate.php');
    file_put_contents($project . '/installComposer.php', $composerBootstrap);
    file_put_contents($project . '/vendor/autoload.php', '<?php');
    file_put_contents($project . '/composer.phar', <<<'PHP'
<?php
if (in_array('--version', $argv, true)) {
    echo 'Composer version 2.test';
    exit;
}
file_put_contents(__DIR__ . '/install-count', "install\n", FILE_APPEND);
PHP
    );
    $fontPackage = $project . '/vendor/tecnickcom/tc-lib-pdf-font';
    mkdir($fontPackage . '/util', 0700, true);
    file_put_contents($fontPackage . '/util/build_fonts.php', <<<'PHP'
<?php
$fonts = dirname(__DIR__) . '/target/fonts';
mkdir($fonts . '/core', 0700, true);
mkdir($fonts . '/dejavu', 0700, true);
foreach (['core/helvetica.json', 'core/helveticab.json', 'dejavu/dejavusans.json'] as $font) {
    file_put_contents($fonts . '/' . $font, '{}');
}
PHP
    );
    file_put_contents($bootstrapRuntime . 'status.json', '{"state":"complete"}');

    $runBootstrap = function ($action) use ($project) {
        $code = '$_REQUEST["composer_bootstrap"] = $argv[1]; $_SERVER["REQUEST_METHOD"] = "POST"; require $argv[2];';
        $result = (new BerliCRM_Composer_Update())->runCommand(
            array(PHP_BINARY, '-r', $code, $action, $project . '/installComposer.php'),
            $project
        );
        updateTestCheck($result['code'] === 0, 'Installer bootstrap failed: ' . implode("\n", $result['output']));
        return json_decode(end($result['output']), true, 512, JSON_THROW_ON_ERROR);
    };

    updateTestCheck($runBootstrap('status')['state'] === 'checking_environment', 'Autoload alone marked the installer complete');
    updateTestCheck($runBootstrap('install')['success'] === true, 'Installer did not prepare the missing PDF fonts');
    updateTestCheck(is_file($fontPackage . '/target/fonts/core/helvetica.json'), 'Installer did not generate Helvetica');
    updateTestCheck($runBootstrap('status')['state'] === 'complete', 'Installer did not report completed font generation');
    updateTestCheck($runBootstrap('install')['success'] === true, 'A repeated installer request failed');
    updateTestCheck(file_get_contents($project . '/install-count') === "install\n", 'Installer reran Composer after the fonts were ready');
} finally {
    updateTestRemove($project);
    foreach (array('status.json', 'bootstrap.lock') as $file) {
        if (is_file($bootstrapRuntime . $file)) {
            unlink($bootstrapRuntime . $file);
        }
    }
}

ob_start();
BerliCRM_Update_Page::render(
    '<old>',
    'new',
    array(array('title' => 'Composer', 'state' => 'error', 'message' => '<unsafe>')),
    '<script>alert(1)</script>',
    'Failed safely',
    'error'
);
$page = ob_get_clean();
updateTestCheck(strpos($page, '&lt;old&gt;') !== false, 'UI did not escape the version');
updateTestCheck(strpos($page, '&lt;unsafe&gt;') !== false, 'UI did not escape a status message');
updateTestCheck(strpos($page, '<script>alert(1)</script>') === false, 'UI emitted unsafe technical output');
updateTestCheck(strpos($page, '<details class="log" open>') !== false, 'Error log is not expanded');

echo "Updater maintenance tests passed.\n";
