<?php

require_once __DIR__ . '/include/utils/ComposerUpdate.php';

/**
 * Ensures that the application's locked Composer dependencies are available.
 *
 * The application bootstrap keeps this best-effort behavior for compatibility.
 * The release updater calls the same helper in fail-fast mode before changing
 * the database.
 */
function installComposer()
{
    $logFile = __DIR__ . '/logs/installLog.txt';
    $composer = new BerliCRM_Composer_Update();
    $result = $composer->installLockedDependencies(__DIR__);
    file_put_contents(
        $logFile,
        '[' . date('Y-m-d H:i:s') . '] Composer dependencies installed via ' . $result['command'] . PHP_EOL,
        FILE_APPEND
    );
    return 'Composer dependencies installed via: ' . $result['command'];
}

if (!is_file(__DIR__ . '/vendor/autoload.php')) {
    try {
        installComposer();
    } catch (Throwable $exception) {
        file_put_contents(
            __DIR__ . '/logs/installLog.txt',
            '[' . date('Y-m-d H:i:s') . '] Composer bootstrap failed: ' . $exception->getMessage() . PHP_EOL,
            FILE_APPEND
        );
        error_log('berliCRM Composer bootstrap failed: ' . $exception->getMessage());
    }
}
