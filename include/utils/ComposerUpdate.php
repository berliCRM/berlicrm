<?php

/**
 * Runs the Composer maintenance required by installers and release updates.
 *
 * Command execution and downloads can be replaced in tests. Production callers
 * use the secure defaults defined in this class.
 */
class BerliCRM_Composer_Update
{
    private $runner;
    private $downloader;
    private $progressReporter;

    public function __construct($runner = null, $downloader = null, $progressReporter = null)
    {
        $this->runner = $runner ?: array($this, 'runCommand');
        $this->downloader = $downloader ?: array($this, 'downloadFile');
        $this->progressReporter = $progressReporter;
    }

    /**
     * Installs the exact dependency versions recorded in composer.lock.
     *
     * @return array{command:string,version:string,output:array<int,string>}
     */
    public function installLockedDependencies($projectRoot)
    {
        $this->reportProgress('checking_environment');
        $projectRoot = $this->normalizeProjectRoot($projectRoot);
        $this->requireProjectFiles($projectRoot);

        $composerHome = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'berlicrm-composer';
        if (!is_dir($composerHome) && !mkdir($composerHome, 0700, true) && !is_dir($composerHome)) {
            throw new RuntimeException('Unable to create a temporary Composer home directory.');
        }

        $previousComposerHome = getenv('COMPOSER_HOME');
        putenv('COMPOSER_HOME=' . $composerHome);
        try {
            $this->reportProgress('locating_composer');
            $composer = $this->findComposer($projectRoot);
            if ($composer === null) {
                $composer = $this->installComposerPhar($projectRoot);
            }

            $this->reportProgress('installing_dependencies');
            $installCommand = array_merge($composer['argv'], array(
                'install',
                '--working-dir=' . $projectRoot,
                '--no-interaction',
                '--no-progress',
                '--prefer-dist',
            ));
            $result = call_user_func($this->runner, $installCommand, $projectRoot);
        } finally {
            if ($previousComposerHome === false) {
                putenv('COMPOSER_HOME');
            } else {
                putenv('COMPOSER_HOME=' . $previousComposerHome);
            }
        }

        if ($result['code'] !== 0) {
            throw new RuntimeException(
                'Composer install failed with exit code ' . $result['code'] . ': ' . implode(PHP_EOL, $result['output'])
            );
        }
        if (!is_file($projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php')) {
            throw new RuntimeException('Composer completed without creating vendor/autoload.php.');
        }
        $this->reportProgress('complete');

        return array(
            'command' => $composer['display'],
            'version' => $composer['version'],
            'output' => $result['output'],
        );
    }

    /**
     * Returns a working global or project-local Composer command.
     */
    public function findComposer($projectRoot)
    {
        $candidate = array('argv' => array('composer'), 'display' => 'composer');
        $result = call_user_func($this->runner, array('composer', '--version'), $projectRoot);
        if ($result['code'] === 0 && stripos(implode(' ', $result['output']), 'composer') !== false) {
            $candidate['version'] = trim(implode(' ', $result['output']));
            return $candidate;
        }

        $composerPhar = $projectRoot . DIRECTORY_SEPARATOR . 'composer.phar';
        if (!is_file($composerPhar)) {
            return null;
        }

        $php = $this->findPhpCli($projectRoot);
        $candidate = array(
            'argv' => array_merge($php['argv'], array($composerPhar)),
            'display' => 'php composer.phar',
        );
        $result = call_user_func($this->runner, array_merge($candidate['argv'], array('--version')), $projectRoot);
        if ($result['code'] === 0 && stripos(implode(' ', $result['output']), 'composer') !== false) {
            $candidate['version'] = trim(implode(' ', $result['output']));
            return $candidate;
        }

        return null;
    }

    /**
     * Finds a real PHP CLI command even when PHP_BINARY is empty under a web SAPI.
     *
     * @return array{argv:array<int,string>,display:string,version:string,sapi:string}
     */
    public function findPhpCli($projectRoot)
    {
        $candidates = array();
        if (defined('PHP_BINARY') && trim((string) PHP_BINARY) !== '') {
            $candidates[] = PHP_BINARY;
        }
        if (defined('PHP_BINDIR') && trim((string) PHP_BINDIR) !== '') {
            $candidates[] = rtrim(PHP_BINDIR, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
                . (DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php');
        }
        $candidates[] = 'php';

        foreach (array_values(array_unique($candidates)) as $candidate) {
            $result = call_user_func($this->runner, array(
                $candidate,
                '-r',
                'echo PHP_SAPI . "|" . PHP_VERSION;',
            ), $projectRoot);
            if ($result['code'] !== 0) {
                continue;
            }

            $identity = trim(implode('', $result['output']));
            $parts = explode('|', $identity, 2);
            if (count($parts) === 2 && strtolower($parts[0]) === 'cli' && $parts[1] !== '') {
                return array(
                    'argv' => array($candidate),
                    'display' => $candidate,
                    'version' => $parts[1],
                    'sapi' => $parts[0],
                );
            }
        }

        throw new RuntimeException(
            'No usable PHP CLI binary was found. Install PHP CLI or make the php command available to the web server.'
        );
    }

    /**
     * Downloads Composer 2 only after verifying the official SHA-384 signature.
     */
    public function installComposerPhar($projectRoot)
    {
        $php = $this->findPhpCli($projectRoot);
        $this->reportProgress('downloading_composer');
        $setupFile = tempnam(sys_get_temp_dir(), 'berlicrm-composer-setup-');
        $signatureFile = tempnam(sys_get_temp_dir(), 'berlicrm-composer-signature-');
        if ($setupFile === false || $signatureFile === false) {
            throw new RuntimeException('Unable to create temporary Composer installer files.');
        }

        try {
            if (!call_user_func($this->downloader, 'https://composer.github.io/installer.sig', $signatureFile)) {
                throw new RuntimeException('Unable to download the Composer installer signature.');
            }
            if (!call_user_func($this->downloader, 'https://getcomposer.org/installer', $setupFile)) {
                throw new RuntimeException('Unable to download the Composer installer.');
            }

            $expected = strtolower(trim((string) file_get_contents($signatureFile)));
            $actual = strtolower(hash_file('sha384', $setupFile));
            if (!preg_match('/^[a-f0-9]{96}$/', $expected) || !hash_equals($expected, $actual)) {
                throw new RuntimeException('Composer installer signature verification failed.');
            }

            $this->reportProgress('installing_composer');
            $result = call_user_func($this->runner, array_merge($php['argv'], array(
                $setupFile,
                '--install-dir=' . $projectRoot,
                '--filename=composer.phar',
                '--2',
                '--quiet',
            )), $projectRoot);
            if ($result['code'] !== 0) {
                throw new RuntimeException(
                    'Composer installer failed with exit code ' . $result['code'] . ': ' . implode(PHP_EOL, $result['output'])
                );
            }
        } finally {
            if (is_file($setupFile)) {
                unlink($setupFile);
            }
            if (is_file($signatureFile)) {
                unlink($signatureFile);
            }
        }

        $composer = $this->findComposer($projectRoot);
        if ($composer === null) {
            throw new RuntimeException('The downloaded composer.phar is not executable with the current PHP binary.');
        }
        return $composer;
    }

    private function reportProgress($state)
    {
        if (!is_callable($this->progressReporter)) {
            return;
        }
        try {
            call_user_func($this->progressReporter, $state);
        } catch (Throwable $exception) {
            // Progress reporting is informational and must never break Composer.
        }
    }

    private function normalizeProjectRoot($projectRoot)
    {
        $resolved = realpath($projectRoot);
        if ($resolved === false || !is_dir($resolved)) {
            throw new InvalidArgumentException('The Composer project directory does not exist.');
        }
        return $resolved;
    }

    private function requireProjectFiles($projectRoot)
    {
        foreach (array('composer.json', 'composer.lock') as $file) {
            if (!is_file($projectRoot . DIRECTORY_SEPARATOR . $file)) {
                throw new RuntimeException('Required Composer project file is missing: ' . $file);
            }
        }
    }

    public function runCommand($arguments, $workingDirectory)
    {
        if (!function_exists('exec')) {
            return array('code' => 127, 'output' => array('The PHP exec function is unavailable.'));
        }
        $command = implode(' ', array_map('escapeshellarg', $arguments)) . ' 2>&1';
        $output = array();
        $code = 0;
        exec($command, $output, $code);
        return array('code' => $code, 'output' => $output);
    }

    public function downloadFile($url, $destination)
    {
        $context = stream_context_create(array('ssl' => array(
            'verify_peer' => true,
            'verify_peer_name' => true,
        )));
        return @copy($url, $destination, $context);
    }
}
