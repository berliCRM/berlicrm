<?php

/**
 * Runs the Composer maintenance required by installers and release updates.
 *
 * Command execution and downloads can be replaced in tests. Production callers
 * use the secure defaults defined in this class.
 */
class BerliCRM_Composer_Update
{
    const MINIMUM_PHP_VERSION_ID = 80200;
    const MAXIMUM_PHP_VERSION_ID = 80600;
    const ROOT_PACKAGE_VERSION = 'dev-master';
    private const TCPDF_FONT_BUILD_LOCK = '/vendor/.berlicrm-tcpdf-fonts.lock';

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
     * @return array{command:string,version:string,php_binary:string,php_version:string,output:array<int,string>}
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
        $previousRootVersion = getenv('COMPOSER_ROOT_VERSION');
        putenv('COMPOSER_HOME=' . $composerHome);
        // Prevent Composer from inspecting the deployment's Git repository to
        // guess the root package version. The updater only needs locked packages.
        putenv('COMPOSER_ROOT_VERSION=' . self::ROOT_PACKAGE_VERSION);
        try {
            $this->reportProgress('locating_composer');
            $php = $this->findPhpCli($projectRoot);
            $composer = $this->findComposer($projectRoot, $php);
            if ($composer === null) {
                $composer = $this->installComposerPhar($projectRoot, $php);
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
            if ($result['code'] === 0) {
                $result['output'] = array_merge($result['output'], $this->prepareTcpdfFonts($projectRoot, $php, $composer));
            }
        } finally {
            if ($previousComposerHome === false) {
                putenv('COMPOSER_HOME');
            } else {
                putenv('COMPOSER_HOME=' . $previousComposerHome);
            }
            if ($previousRootVersion === false) {
                putenv('COMPOSER_ROOT_VERSION');
            } else {
                putenv('COMPOSER_ROOT_VERSION=' . $previousRootVersion);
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
            'php_binary' => $composer['php_binary'],
            'php_version' => $composer['php_version'],
            'output' => $result['output'],
        );
    }

    /**
     * The TCPDF 7 dependency is ready once its generated font assets are available.
     */
    public static function hasRequiredPdfFonts(string $projectRoot): bool
    {
        $fontPackage = $projectRoot . '/vendor/tecnickcom/tc-lib-pdf-font';
        if (!is_dir($fontPackage)) {
            return true;
        }

        $lockPath = $projectRoot . self::TCPDF_FONT_BUILD_LOCK;
        $lock = is_file($lockPath) ? @fopen($lockPath, 'r') : false;
        if ($lock === false) {
            return self::tcpdfFontsAreReady($fontPackage);
        }
        try {
            return flock($lock, LOCK_SH | LOCK_NB) && self::tcpdfFontsAreReady($fontPackage);
        } finally {
            fclose($lock);
        }
    }

    private function prepareTcpdfFonts($projectRoot, array $php, array $composer): array
    {
        $fontPackage = $projectRoot . '/vendor/tecnickcom/tc-lib-pdf-font';
        if (self::hasRequiredPdfFonts($projectRoot)) {
            return array();
        }

        $lock = fopen($projectRoot . self::TCPDF_FONT_BUILD_LOCK, 'c');
        if ($lock === false) {
            throw new RuntimeException('Unable to open the TCPDF font generation lock.');
        }

        $previousComposerBinary = getenv('COMPOSER_BINARY');
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Unable to lock TCPDF font generation.');
            }
            if (self::tcpdfFontsAreReady($fontPackage)) {
                return array('TCPDF fonts are already available.');
            }

            if (count($composer['argv']) > 1) {
                putenv('COMPOSER_BINARY=' . end($composer['argv']));
            }
            $command = array_merge($php['argv'], array($fontPackage . '/util/build_fonts.php'));
            $result = call_user_func($this->runner, $command, $projectRoot);
            if ($result['code'] !== 0 || !self::tcpdfFontsAreReady($fontPackage)) {
                throw new RuntimeException(
                    'TCPDF font generation failed with exit code ' . $result['code'] . ': ' . implode(PHP_EOL, $result['output'])
                );
            }
            return $result['output'];
        } finally {
            if ($previousComposerBinary === false) {
                putenv('COMPOSER_BINARY');
            } else {
                putenv('COMPOSER_BINARY=' . $previousComposerBinary);
            }
            fclose($lock);
        }
    }

    private static function tcpdfFontsAreReady(string $fontPackage): bool
    {
        foreach (array('core/helvetica.json', 'core/helveticab.json', 'dejavu/dejavusans.json') as $font) {
            $path = $fontPackage . '/target/fonts/' . $font;
            clearstatcache(true, $path);
            if (!is_readable($path) || filesize($path) === 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * Returns a working global or project-local Composer command.
     */
    public function findComposer($projectRoot, $php = null)
    {
        $php = $php ?: $this->findPhpCli($projectRoot);

        $composerPhar = $projectRoot . DIRECTORY_SEPARATOR . 'composer.phar';
        if (is_file($composerPhar)) {
            $candidate = $this->localComposerCandidate($composerPhar, $php);
            $result = call_user_func(
                $this->runner,
                array_merge($candidate['argv'], array('--version')),
                $this->composerProbeDirectory()
            );
            if ($result['code'] === 0 && stripos(implode(' ', $result['output']), 'composer') !== false) {
                $candidate['version'] = trim(implode(' ', $result['output']));
                return $candidate;
            }
        }

        $result = call_user_func(
            $this->runner,
            array('composer', '--version', '--no-ansi'),
            $this->composerProbeDirectory()
        );
        $versionOutput = trim(implode(' ', $result['output']));
        $globalPhp = $this->parseComposerPhpRuntime($versionOutput);
        if ($result['code'] === 0
            && stripos($versionOutput, 'composer') !== false
            && $globalPhp !== null
            && $this->isSupportedPhpVersion($globalPhp['version_id'])
        ) {
            return array(
                'argv' => array('composer'),
                'display' => 'composer',
                'version' => $versionOutput,
                'php_binary' => $globalPhp['binary'],
                'php_version' => $globalPhp['version'],
            );
        }

        return null;
    }

    /**
     * Finds a real PHP CLI command even when PHP_BINARY is empty under a web SAPI.
     *
     * @return array{argv:array<int,string>,display:string,version:string,version_id:int,sapi:string}
     */
    public function findPhpCli($projectRoot)
    {
        $candidates = array();
        if (defined('PHP_BINARY') && trim((string) PHP_BINARY) !== '') {
            $candidates[] = PHP_BINARY;
        }
        if (defined('PHP_BINDIR') && trim((string) PHP_BINDIR) !== '') {
            $phpBindir = rtrim(PHP_BINDIR, DIRECTORY_SEPARATOR);
            if (DIRECTORY_SEPARATOR !== '\\') {
                $candidates[] = $phpBindir . DIRECTORY_SEPARATOR . 'php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
            }
        }
        if (DIRECTORY_SEPARATOR !== '\\') {
            $candidates[] = 'php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
            foreach (array('8.5', '8.4', '8.3', '8.2') as $version) {
                if (isset($phpBindir)) {
                    $candidates[] = $phpBindir . DIRECTORY_SEPARATOR . 'php' . $version;
                }
                $candidates[] = 'php' . $version;
            }
        }
        if (defined('PHP_BINDIR') && trim((string) PHP_BINDIR) !== '') {
            $candidates[] = rtrim(PHP_BINDIR, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
                . (DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php');
        }
        $candidates[] = DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php';

        $rejections = array();

        foreach (array_values(array_unique($candidates)) as $candidate) {
            $result = call_user_func($this->runner, array(
                $candidate,
                '-r',
                'echo PHP_SAPI . "|" . PHP_VERSION_ID . "|" . PHP_VERSION;',
            ), $projectRoot);
            if ($result['code'] !== 0) {
                $rejections[] = $candidate . ': unavailable';
                continue;
            }

            // CLI startup diagnostics (for example Xdebug) may precede the identity line.
            if (!preg_match('/^cli\|([0-9]+)\|([0-9]+\.[0-9]+\.[0-9]+[^\s|]*)\r?$/mi', implode("\n", $result['output']), $identity)) {
                $rejections[] = $candidate . ': not a PHP CLI binary';
                continue;
            }

            $versionId = (int) $identity[1];
            if ($this->isSupportedPhpVersion($versionId)) {
                return array(
                    'argv' => array($candidate),
                    'display' => $candidate,
                    'version' => $identity[2],
                    'version_id' => $versionId,
                    'sapi' => 'cli',
                );
            }
            $rejections[] = $candidate . ': unsupported PHP ' . $identity[2];
        }

        throw new RuntimeException(
            'No supported PHP CLI binary was found. berliCRM requires PHP >= 8.2 and < 8.6. Checked: '
            . implode('; ', $rejections)
        );
    }

    /**
     * Downloads Composer 2 only after verifying the official SHA-384 signature.
     */
    public function installComposerPhar($projectRoot, $php = null)
    {
        $php = $php ?: $this->findPhpCli($projectRoot);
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

        $composerPhar = $projectRoot . DIRECTORY_SEPARATOR . 'composer.phar';
        $composer = $this->localComposerCandidate($composerPhar, $php);
        $result = call_user_func(
            $this->runner,
            array_merge($composer['argv'], array('--version')),
            $this->composerProbeDirectory()
        );
        if ($result['code'] !== 0 || stripos(implode(' ', $result['output']), 'composer') === false) {
            throw new RuntimeException('The downloaded composer.phar is not executable with the current PHP binary.');
        }
        $composer['version'] = trim(implode(' ', $result['output']));
        return $composer;
    }

    private function localComposerCandidate($composerPhar, $php)
    {
        return array(
            'argv' => array_merge($php['argv'], array($composerPhar)),
            'display' => $php['display'] . ' composer.phar',
            'php_binary' => $php['display'],
            'php_version' => $php['version'],
        );
    }

    private function parseComposerPhpRuntime($output)
    {
        if (!preg_match('/PHP version\s+(\d+)\.(\d+)\.(\d+)(?:\s+\(([^)]+)\))?/i', $output, $matches)) {
            return null;
        }
        return array(
            'version' => $matches[1] . '.' . $matches[2] . '.' . $matches[3],
            'version_id' => ((int) $matches[1] * 10000) + ((int) $matches[2] * 100) + (int) $matches[3],
            'binary' => isset($matches[4]) && $matches[4] !== '' ? $matches[4] : 'composer-managed PHP',
        );
    }

    private function isSupportedPhpVersion($versionId)
    {
        return $versionId >= self::MINIMUM_PHP_VERSION_ID
            && $versionId < self::MAXIMUM_PHP_VERSION_ID;
    }

    private function composerProbeDirectory()
    {
        $directory = sys_get_temp_dir();
        return is_dir($directory) ? $directory : DIRECTORY_SEPARATOR;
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
