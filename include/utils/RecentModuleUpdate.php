<?php
/**
 * Applies Core package changes made after release 1.1.4, including missing RecycleBin installations.
 * @package berliCRM
 */

/** Updates trusted deployment packages independently of the installed CRM release tag. */
class BerliCRM_Recent_Module_Update
{
    /** @var object CRM database connection. */
    private $adb;

    /** @var string CRM deployment root containing the trusted module packages. */
    private $projectRoot;

    /** @param object $adb CRM database connection. @param string $projectRoot Deployment root. */
    public function __construct($adb, string $projectRoot)
    {
        $this->adb = $adb;
        $this->projectRoot = rtrim($projectRoot, '/\\');
    }

    /**
     * Install missing RecycleBin and update the other changed packages only when already installed.
     * Native vtlib deploys files, permissions, menus and lifecycle hooks; existing directories are retained.
     * @return array Changed flag and human-readable per-module results.
     * @throws RuntimeException When a required package or installation cannot be verified.
     */
    public function run(): array
    {
        global $_installOrUpdateVtlibModule;
        $previousDirectory = getcwd();
        if ($previousDirectory === false || !chdir($this->projectRoot)) {
            throw new RuntimeException('Cannot enter the CRM directory for packaged module updates.');
        }
        $report = ['changed' => false, 'messages' => []];
        try {
            foreach (['RecycleBin' => true, 'berlimap' => false, 'Verteiler' => false, 'berliCleverReach' => false] as $name => $installMissing) {
                $relativePath = 'packages/vtiger/optional/' . $name . '.zip';
                $result = $this->applyPackage($name, $relativePath, $installMissing);
                $report['changed'] = $report['changed'] || $result['changed'];
                $report['messages'][] = $result['message'];
                // The legacy updater runs later for older CRM releases. Avoid reusing its stale module cache.
                $_installOrUpdateVtlibModule[$name . $relativePath] = 'update';
            }
        } finally {
            chdir($previousDirectory);
        }
        return $report;
    }

    /**
     * Read persisted registration and version rather than the request's potentially stale vtlib cache.
     * @param string $name Module name.
     * @return array|null Current registration or null when absent.
     */
    private function registration(string $name): ?array
    {
        $result = $this->adb->pquery('SELECT tabid, version FROM vtiger_tab WHERE name = ?', [$name]);
        if ($result === false) { throw new RuntimeException('Cannot read module registration: ' . $name); }
        if ($this->adb->num_rows($result) === 0) { return null; }
        return [
            'tabid' => $this->adb->query_result($result, 0, 'tabid'),
            'version' => trim((string)$this->adb->query_result($result, 0, 'version')),
        ];
    }

    /**
     * Apply one explicitly selected package and verify its persisted version before reporting success.
     * @param string $name Expected module name.
     * @param string $relativePath Trusted deployment package path.
     * @param bool $installMissing Whether an absent module should be installed.
     * @return array Changed flag and progress message.
     */
    private function applyPackage(string $name, string $relativePath, bool $installMissing): array
    {
        $registration = $this->registration($name);
        if ($registration === null && !$installMissing) {
            return ['changed' => false, 'message' => $name . ': not installed; no installation requested.'];
        }
        $path = $this->projectRoot . '/' . $relativePath;
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Required module package is missing or unreadable: ' . $relativePath);
        }
        $package = new Vtiger_Package();
        if ($package->getModuleNameFromZip($path) !== $name || $package->isModuleBundle()
            || !in_array(strtolower((string)$package->type()), ['', 'module', 'extension'], true)) {
            throw new RuntimeException('Invalid deployment package for module: ' . $name);
        }
        $version = trim((string)$package->getVersion());
        if ($version === '') { throw new RuntimeException('Module package version is missing: ' . $name); }
        if ($registration !== null && version_compare($registration['version'], $version, '>=')) {
            return ['changed' => false, 'message' => $name . ': version ' . $registration['version'] . ' retained; no upgrade required.'];
        }
        $package->setImportExceptionPropagation(true);
        if ($registration === null) {
            $result = $package->import($path, true);
            $operation = 'installed';
        } else {
            $module = Vtiger_Module::getInstance($name);
            if (!$module) { throw new RuntimeException('Cannot load registered module: ' . $name); }
            $module->version = $registration['version'];
            $result = $package->update($module, $path, true);
            $operation = 'updated';
        }
        if ($result === false) { throw new RuntimeException('Module package operation failed: ' . $name); }
        $installed = $this->registration($name);
        if ($installed === null || version_compare($installed['version'], $version, '<')) {
            throw new RuntimeException('Module registration/version was not saved correctly: ' . $name);
        }
        return ['changed' => true, 'message' => $name . ': ' . $operation . ' version ' . $version . '.'];
    }
}
