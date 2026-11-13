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

    public function __construct($runner = null, $downloader = null)
    {
        $this->runner = $runner ?: array($this, 'runCommand');
        $this->downloader = $downloader ?: array($this, 'downloadFile');
    }

    /**
     * Installs the exact dependency versions recorded in composer.lock.
     *
     * @return array{command:string,version:string,output:array<int,string>}
     */
    public function installLockedDependencies($projectRoot)
    {
        $projectRoot = $this->normalizeProjectRoot($projectRoot);
        $this->requireProjectFiles($projectRoot);

        $composer = $this->findComposer($projectRoot);
        if ($composer === null) {
            $composer = $this->installComposerPhar($projectRoot);
        }

        $composerHome = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'berlicrm-composer';
        if (!is_dir($composerHome) && !mkdir($composerHome, 0700, true) && !is_dir($composerHome)) {
            throw new RuntimeException('Unable to create a temporary Composer home directory.');
        }

        $previousComposerHome = getenv('COMPOSER_HOME');
        putenv('COMPOSER_HOME=' . $composerHome);
        try {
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
        $candidates = array(
            array('argv' => array('composer'), 'display' => 'composer'),
            array(
                'argv' => array(PHP_BINARY, $projectRoot . DIRECTORY_SEPARATOR . 'composer.phar'),
                'display' => 'php composer.phar',
            ),
        );

        foreach ($candidates as $candidate) {
            if (count($candidate['argv']) > 1 && !is_file($candidate['argv'][1])) {
                continue;
            }
            $result = call_user_func($this->runner, array_merge($candidate['argv'], array('--version')), $projectRoot);
            if ($result['code'] === 0 && stripos(implode(' ', $result['output']), 'composer') !== false) {
                $candidate['version'] = trim(implode(' ', $result['output']));
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Downloads Composer 2 only after verifying the official SHA-384 signature.
     */
    public function installComposerPhar($projectRoot)
    {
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

            $result = call_user_func($this->runner, array(
                PHP_BINARY,
                $setupFile,
                '--install-dir=' . $projectRoot,
                '--filename=composer.phar',
                '--2',
                '--quiet',
            ), $projectRoot);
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
