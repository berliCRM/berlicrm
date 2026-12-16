<?php

require_once __DIR__ . '/include/utils/ComposerUpdate.php';

/**
 * Ensures that the application's locked Composer dependencies and PDF fonts are available.
 *
 * The application bootstrap and release updater both use this lockfile-based
 * helper before loading code that depends on vendor/autoload.php.
 */
function installComposer($progressReporter = null)
{
    $logFile = __DIR__ . '/logs/installLog.txt';
    $composer = new BerliCRM_Composer_Update(null, null, $progressReporter);
    $result = $composer->installLockedDependencies(__DIR__);
    file_put_contents(
        $logFile,
        '[' . date('Y-m-d H:i:s') . '] Composer dependencies installed via ' . $result['command']
        . ' using PHP ' . $result['php_version'] . ' (' . $result['php_binary'] . ')' . PHP_EOL,
        FILE_APPEND
    );
    return 'Composer dependencies installed via: ' . $result['command']
        . ' using PHP ' . $result['php_version'] . ' (' . $result['php_binary'] . ')';
}

function composerBootstrapRuntimePath($type)
{
    $instanceKey = substr(hash('sha256', realpath(__DIR__) ?: __DIR__), 0, 16);
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'berlicrm-composer-' . $instanceKey . '-' . $type;
}

function composerBootstrapIsReady(): bool
{
    return is_file(__DIR__ . '/vendor/autoload.php')
        && BerliCRM_Composer_Update::hasRequiredPdfFonts(__DIR__);
}

function writeComposerBootstrapStatus($state)
{
    $allowedStates = array(
        'checking_environment', 'locating_composer', 'downloading_composer',
        'installing_composer', 'installing_dependencies', 'complete', 'failed',
    );
    if (!in_array($state, $allowedStates, true)) {
        return;
    }
    file_put_contents(
        composerBootstrapRuntimePath('status.json'),
        json_encode(array('state' => $state, 'updated_at' => time())),
        LOCK_EX
    );
}

function readComposerBootstrapStatus()
{
    if (composerBootstrapIsReady()) {
        return 'complete';
    }
    $contents = @file_get_contents(composerBootstrapRuntimePath('status.json'));
    $status = is_string($contents) ? json_decode($contents, true) : null;
    $state = is_array($status) ? ($status['state'] ?? null) : null;
    return $state !== null && $state !== 'complete' ? $state : 'checking_environment';
}

/**
 * Makes missing dependencies a controlled bootstrap failure instead of letting
 * the application continue without its required dependencies and generated PDF fonts.
 */
function bootstrapComposerDependencies()
{
    if (composerBootstrapIsReady()) {
        writeComposerBootstrapStatus('complete');
        return;
    }

    $lock = fopen(composerBootstrapRuntimePath('bootstrap.lock'), 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        throw new RuntimeException('Unable to acquire the Composer bootstrap lock.');
    }

    try {
        if (composerBootstrapIsReady()) {
            writeComposerBootstrapStatus('complete');
            return;
        }
        writeComposerBootstrapStatus('checking_environment');
        installComposer('writeComposerBootstrapStatus');
    } catch (Throwable $exception) {
        writeComposerBootstrapStatus('failed');
        file_put_contents(
            __DIR__ . '/logs/installLog.txt',
            '[' . date('Y-m-d H:i:s') . '] Composer bootstrap failed: ' . $exception->getMessage() . PHP_EOL,
            FILE_APPEND
        );
        error_log('berliCRM Composer bootstrap failed: ' . $exception->getMessage());
        throw $exception;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function emitComposerBootstrapJson($payload, $statusCode = 200)
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($payload);
    exit;
}

function renderComposerBootstrapPage()
{
    if (!headers_sent()) {
        http_response_code(200);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
    }
    echo <<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Preparing berliCRM</title>
    <style>
        :root { color-scheme: light; font-family: Arial, Helvetica, sans-serif; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f3f6f8; color: #25313c; }
        .card { width: min(560px, calc(100% - 32px)); padding: 36px; background: #fff; border: 1px solid #dfe6eb; border-radius: 10px; box-shadow: 0 10px 30px rgba(31, 50, 64, .10); }
        .brand { margin: 0 0 8px; color: #2f6f9f; font-size: 14px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        h1 { margin: 0 0 12px; font-size: 26px; }
        .intro { margin: 0 0 26px; color: #5d6b76; line-height: 1.55; }
        .current { display: flex; align-items: center; gap: 14px; padding: 16px; background: #edf5fa; border-radius: 7px; }
        .spinner { width: 24px; height: 24px; flex: 0 0 24px; border: 3px solid #b9d2e3; border-top-color: #2f7eae; border-radius: 50%; animation: spin .8s linear infinite; }
        .spinner.stopped { animation: none; border-color: #c9d2d8; }
        #statusText { margin: 0; font-weight: 700; }
        .phases { margin: 24px 0 0; padding: 0; list-style: none; }
        .phases li { position: relative; margin: 9px 0; padding-left: 26px; color: #8a969f; }
        .phases li::before { content: ''; position: absolute; left: 2px; top: 5px; width: 10px; height: 10px; border: 2px solid #c6d0d7; border-radius: 50%; }
        .phases li.current-phase { color: #25313c; font-weight: 700; }
        .phases li.current-phase::before { border-color: #2f7eae; background: #2f7eae; }
        .phases li.done { color: #4e7b5a; }
        .phases li.done::before { border-color: #5b9869; background: #5b9869; }
        .error { display: none; margin-top: 22px; padding: 14px; color: #7a2020; background: #fff0f0; border: 1px solid #e7bcbc; border-radius: 6px; line-height: 1.5; }
        .actions { display: none; margin-top: 18px; }
        button { padding: 10px 18px; border: 0; border-radius: 5px; color: #fff; background: #2f7eae; font: inherit; font-weight: 700; cursor: pointer; }
        code { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; }
        noscript p { margin-top: 22px; padding: 14px; background: #fff7df; border-radius: 6px; }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (max-width: 520px) { .card { padding: 26px 22px; } h1 { font-size: 22px; } }
    </style>
</head>
<body>
<main class="card" data-testid="composer-bootstrap">
    <p class="brand">berliCRM</p>
    <h1>Preparing the installation</h1>
    <p class="intro">Required PHP dependencies are being prepared. This can take a few minutes. Please keep this page open.</p>
    <div class="current" role="status" aria-live="polite">
        <span class="spinner" id="spinner" aria-hidden="true"></span>
        <p id="statusText">Checking the server environment…</p>
    </div>
    <ol class="phases" id="phases">
        <li data-state="checking_environment">Check server environment</li>
        <li data-state="locating_composer">Find Composer</li>
        <li data-state="downloading_composer">Download Composer if required</li>
        <li data-state="installing_composer">Prepare Composer</li>
        <li data-state="installing_dependencies">Install PHP dependencies</li>
    </ol>
    <div class="error" id="errorMessage">The dependencies could not be installed. Check <code>logs/installLog.txt</code>, or run <code>composer install</code> manually.</div>
    <div class="actions" id="actions"><button type="button" id="retryButton">Try again</button></div>
    <noscript><p>JavaScript is required for automatic setup. Run <code>composer install</code> in the berliCRM directory, then reload this page.</p></noscript>
</main>
<script>
(function () {
    'use strict';
    var messages = {
        checking_environment: 'Checking the server environment…',
        locating_composer: 'Looking for a usable Composer installation…',
        downloading_composer: 'Downloading and verifying Composer…',
        installing_composer: 'Preparing Composer…',
        installing_dependencies: 'Installing PHP dependencies. This may take a few minutes…',
        complete: 'Dependencies installed. Opening the installer…',
        failed: 'Dependency installation failed.'
    };
    var order = ['checking_environment', 'locating_composer', 'downloading_composer', 'installing_composer', 'installing_dependencies'];
    var statusText = document.getElementById('statusText');
    var spinner = document.getElementById('spinner');
    var errorMessage = document.getElementById('errorMessage');
    var actions = document.getElementById('actions');
    var retryButton = document.getElementById('retryButton');
    var pollTimer = null;

    function endpoint(action) {
        var url = new URL(window.location.href);
        url.searchParams.set('composer_bootstrap', action);
        return url.toString();
    }

    function applyState(state) {
        var currentIndex = order.indexOf(state);
        statusText.textContent = messages[state] || messages.checking_environment;
        document.querySelectorAll('#phases li').forEach(function (item, index) {
            item.classList.toggle('done', state === 'complete' || (currentIndex >= 0 && index < currentIndex));
            item.classList.toggle('current-phase', currentIndex === index);
        });
        spinner.classList.toggle('stopped', state === 'complete' || state === 'failed');
    }

    async function pollStatus() {
        try {
            var response = await fetch(endpoint('status'), {cache: 'no-store', credentials: 'same-origin'});
            if (response.ok) {
                var status = await response.json();
                applyState(status.state);
            }
        } catch (ignore) {
            // The installation request remains authoritative if polling is interrupted.
        }
    }

    async function startInstallation() {
        if (pollTimer !== null) {
            window.clearInterval(pollTimer);
        }
        errorMessage.style.display = 'none';
        actions.style.display = 'none';
        applyState('checking_environment');
        pollTimer = window.setInterval(pollStatus, 700);
        pollStatus();
        try {
            var response = await fetch(endpoint('install'), {
                method: 'POST',
                cache: 'no-store',
                credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            });
            var result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error('installation failed');
            }
            window.clearInterval(pollTimer);
            pollTimer = null;
            applyState('complete');
            window.setTimeout(function () { window.location.reload(); }, 700);
        } catch (error) {
            window.clearInterval(pollTimer);
            pollTimer = null;
            applyState('failed');
            errorMessage.style.display = 'block';
            actions.style.display = 'block';
        }
    }

    retryButton.addEventListener('click', startInstallation);
    startInstallation();
}());
</script>
</body>
</html>
HTML;
    exit;
}

$composerBootstrapAction = isset($_REQUEST['composer_bootstrap'])
    ? (string) $_REQUEST['composer_bootstrap'] : '';

if ($composerBootstrapAction === 'status') {
    emitComposerBootstrapJson(array('state' => readComposerBootstrapStatus()));
}
if ($composerBootstrapAction === 'install') {
    if (strtoupper(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET') !== 'POST') {
        emitComposerBootstrapJson(array('success' => false, 'message' => 'POST required.'), 405);
    }
    try {
        bootstrapComposerDependencies();
        emitComposerBootstrapJson(array('success' => true));
    } catch (Throwable $exception) {
        emitComposerBootstrapJson(array(
            'success' => false,
            'message' => 'Dependency installation failed. See logs/installLog.txt.',
        ), 500);
    }
}

if (!composerBootstrapIsReady()) {
    if (PHP_SAPI === 'cli') {
        bootstrapComposerDependencies();
    } else {
        renderComposerBootstrapPage();
    }
}
