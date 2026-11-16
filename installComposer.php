<?php

require_once __DIR__ . '/include/utils/ComposerUpdate.php';

/**
 * Ensures that the application's locked Composer dependencies are available.
 *
 * The application bootstrap and release updater both use this lockfile-based
 * helper before loading code that depends on vendor/autoload.php.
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

/**
 * Makes missing dependencies a controlled bootstrap failure instead of letting
 * the application continue without its required Composer autoloader.
 */
function bootstrapComposerDependencies()
{
    if (is_file(__DIR__ . '/vendor/autoload.php')) {
        return;
    }

    try {
        installComposer();
    } catch (Throwable $exception) {
        file_put_contents(
            __DIR__ . '/logs/installLog.txt',
            '[' . date('Y-m-d H:i:s') . '] Composer bootstrap failed: ' . $exception->getMessage() . PHP_EOL,
            FILE_APPEND
        );
        error_log('berliCRM Composer bootstrap failed: ' . $exception->getMessage());
        throw $exception;
    }
}

try {
    bootstrapComposerDependencies();
} catch (Throwable $exception) {
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<title>berliCRM dependency installation failed</title></head><body>'
        . '<h1>Required PHP dependencies could not be installed.</h1>'
        . '<p>Please check <code>logs/installLog.txt</code>. If automatic installation is unavailable, '
        . 'run <code>composer install</code> in the berliCRM directory and reload this page.</p>'
        . '</body></html>';
    exit;
}
