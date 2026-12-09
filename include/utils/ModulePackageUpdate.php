<?php
/**
 * Installs and upgrades shipped CRM module packages independently of the CRM release tag.
 * @package berliCRM
 */
require_once __DIR__ . '/RelatedListRepair.php';

/** Reconciles module manifests in the deployment with persisted module versions. */
class BerliCRM_Module_Package_Update
{
    /** @var object CRM database connection. */
    private $adb;

    /** @var string CRM deployment root containing the trusted module packages. */
    private $projectRoot;

    /** @var array Temporary nested ZIPs created while inspecting module bundles. */
    private $temporaryFiles = [];

    /** @param object $adb CRM database connection. @param string $projectRoot Deployment root. */
    public function __construct($adb, string $projectRoot)
    {
        $this->adb = $adb;
        $this->projectRoot = rtrim($projectRoot, '/\\');
    }

    /**
     * Discover both package directories, install absent modules and apply strictly newer versions.
     * Native vtlib supplies file deployment, permissions, menus and lifecycle hooks.
     * @return array Changed flag and human-readable per-package results.
     */
    public function run(): array
    {
        $previousDirectory = getcwd();
        if ($previousDirectory === false || !chdir($this->projectRoot)) {
            throw new RuntimeException('Cannot enter the CRM directory for packaged module updates.');
        }
        $report = ['changed' => false, 'messages' => []];
        try {
            $modules = [];
            foreach (['mandatory', 'optional'] as $folder) {
                $directory = $this->projectRoot . '/packages/vtiger/' . $folder;
                $files = scandir($directory);
                if ($files === false) { throw new RuntimeException('Cannot read module package directory: ' . $directory); }
                natcasesort($files);
                foreach ($files as $file) {
                    if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'zip') { continue; }
                    $this->collectPackage($directory . '/' . $file, $modules, $report['messages']);
                }
            }
            // Validate every manifest before invoking any package hooks or database writes.
            foreach ($modules as $name => $package) {
                $result = $this->applyPackage($name, $package);
                $report['changed'] = $report['changed'] || $result['changed'];
                $report['messages'][] = $result['message'];
            }
            // Even current modules may have lost incoming lists in earlier updates.
            // Repair only after every package and lifecycle hook has completed.
            $packages = array_map(static function ($definition) { return $definition['package']; }, $modules);
            $repair = (new BerliCRM_Related_List_Repair($this->adb))->run($packages);
            $report['changed'] = $report['changed'] || $repair['changed'];
            $report['messages'] = array_merge($report['messages'], $repair['messages']);
        } finally {
            foreach ($this->temporaryFiles as $path) {
                if (is_file($path) && !unlink($path)) { error_log('Cannot remove temporary module bundle ZIP: ' . $path); }
            }
            $this->temporaryFiles = [];
            chdir($previousDirectory);
        }
        return $report;
    }

    /**
     * Index actual manifest names rather than ZIP filenames, retaining the highest available version.
     * @param string $path Trusted deployment ZIP or an extracted bundle member.
     * @param array $modules Planned module operations, keyed by manifest name.
     * @param array $messages Non-module package notices.
     * @param int $depth Current nesting depth.
     * @param string|null $expectedName Expected name declared by an enclosing bundle.
     * @return void
     */
    private function collectPackage(string $path, array &$modules, array &$messages, int $depth = 0, ?string $expectedName = null): void
    {
        if ($depth > 5 || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Module package is unreadable or nested too deeply: ' . $path);
        }
        $package = new Vtiger_Package();
        $name = $package->getModuleNameFromZip($path);
        if (!is_string($name) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $name)
            || ($expectedName !== null && $name !== $expectedName)) {
            throw new RuntimeException('Invalid module package manifest: ' . $path);
        }
        $type = strtolower((string)$package->type());
        if (in_array($type, ['language', 'layout'], true)) {
            // These have their own registries, without module versions in vtiger_tab.
            $messages[] = $name . ': ' . $type . ' package; handled separately from CRM module versions.';
            return;
        }
        if (!in_array($type, ['', 'module', 'extension'], true)) {
            throw new RuntimeException('Unsupported module package type: ' . $type);
        }
        if ($package->isModuleBundle()) {
            $this->collectBundle($path, $package, $modules, $messages, $depth);
            return;
        }
        $version = trim((string)$package->getVersion());
        if ($version === '') { throw new RuntimeException('Module package version is missing: ' . $name); }
        if (!isset($modules[$name]) || version_compare($version, $modules[$name]['version'], '>')) {
            $modules[$name] = ['path' => $path, 'package' => $package, 'version' => $version];
        }
    }

    /**
     * Expand nested modules in the bundle's installation order, without extracting arbitrary paths.
     * Each child is reconciled individually so missing children and newer customer versions are respected.
     * @param string $path Bundle ZIP.
     * @param Vtiger_Package $package Parsed bundle manifest.
     * @param array $modules Planned module operations.
     * @param array $messages Non-module package notices.
     * @param int $depth Current nesting depth.
     * @return void
     */
    private function collectBundle(string $path, Vtiger_Package $package, array &$modules, array &$messages, int $depth): void
    {
        $children = $package->xpath('modulelist/dependent_module');
        if (!$children) { throw new RuntimeException('Module bundle has no member manifests: ' . $path); }
        usort($children, static function ($left, $right) {
            return (int)$left->install_sequence <=> (int)$right->install_sequence;
        });
        $zip = new Vtiger_Unzip($path);
        try {
            $entries = $zip->getList();
            foreach ($children as $child) {
                $entry = (string)$child->filepath;
                if ($entry === '' || preg_match('~(^/|\\\\|:|\x00|(^|/)\.\.?(/|$))~', $entry)
                    || strtolower(pathinfo($entry, PATHINFO_EXTENSION)) !== 'zip' || !isset($entries[$entry])) {
                    throw new RuntimeException('Invalid or missing module bundle member: ' . $entry);
                }
                $temporaryFile = tempnam(sys_get_temp_dir(), 'berli-module-');
                if ($temporaryFile === false) { throw new RuntimeException('Cannot create temporary module bundle ZIP.'); }
                $this->temporaryFiles[] = $temporaryFile;
                if ($zip->unzip($entry, $temporaryFile) === false) {
                    throw new RuntimeException('Cannot extract module bundle member: ' . $entry);
                }
                $this->collectPackage($temporaryFile, $modules, $messages, $depth + 1, (string)$child->name);
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Read persisted registration rather than the request's potentially stale vtlib cache.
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
     * Apply a planned native module operation and verify the persisted version before reporting success.
     * @param string $name Manifest module name.
     * @param array $definition Archive, parsed package and target version.
     * @return array Changed flag and progress message.
     */
    private function applyPackage(string $name, array $definition): array
    {
        $registration = $this->registration($name);
        $package = $definition['package'];
        $version = $definition['version'];
        $path = $definition['path'];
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
