<?php
/**
 * Publish the Composer-managed MIT Community Gantt assets for local browser use.
 * @package berliCRM.Project.Gantt
 */
class BerliCRM_Gantt_Assets {
    /**
     * Verify the selected library before publishing its runtime assets and license.
     * No network access, package modification or database bootstrap is needed.
     * @param string $root CRM root directory.
     * @param string|null $packageRoot Optional package directory for isolated builds.
     * @return string Installed Community version.
     * @throws RuntimeException For missing, unsupported or non-MIT packages or failed writes.
     */
    public static function install($root, $packageRoot = null) {
        $root = realpath($root);
        if (!$root) { throw new RuntimeException('CRM root directory was not found.'); }
        $packageRoot = realpath($packageRoot ?: $root.'/vendor/npm-asset/dhtmlx-gantt');
        if (!$packageRoot || stripos(str_replace('\\','/',$packageRoot),str_replace('\\','/',$root).'/') !== 0) {
            throw new RuntimeException('Composer Gantt package is missing. Run composer install first.');
        }
        foreach (array('package.json','LICENSE.md') as $required) {
            if (!is_file($packageRoot.'/'.$required) || !is_readable($packageRoot.'/'.$required)) { throw new RuntimeException('Missing Gantt package metadata: '.$required); }
        }
        $package = json_decode((string)file_get_contents($packageRoot.'/package.json'), true, 512, JSON_THROW_ON_ERROR);
        $license = (string)file_get_contents($packageRoot.'/LICENSE.md');
        if (($package['name'] ?? '') !== 'dhtmlx-gantt' || ($package['license'] ?? '') !== 'MIT'
            || !preg_match('/\A10\.\d+\.\d+\z/D', $package['version'] ?? '')
            || version_compare($package['version'], '10.1.0', '<') || strpos($license, 'The MIT License') === false) {
            throw new RuntimeException('Only the MIT-licensed DHTMLX Gantt Community 10.1+ package is supported.');
        }
        $files = array('codebase/dhtmlxgantt.js'=>'dhtmlxgantt.js', 'codebase/dhtmlxgantt.css'=>'dhtmlxgantt.css', 'LICENSE.md'=>'LICENSE.md');
        foreach ($files as $source => $target) {
            if (!is_file($packageRoot.'/'.$source) || !is_readable($packageRoot.'/'.$source)) { throw new RuntimeException('Missing Gantt package file: '.$source); }
        }
        $destination = $root.'/libraries/dhtmlx-gantt';
        if (!is_dir($destination) && !mkdir($destination, 0755, true) && !is_dir($destination)) { throw new RuntimeException('Cannot create the Gantt asset directory.'); }
        $resolved = realpath($destination);
        if (!$resolved || stripos(str_replace('\\','/',$resolved), str_replace('\\','/',$root).'/') !== 0) { throw new RuntimeException('Gantt asset directory must remain inside the CRM root.'); }
        foreach ($files as $source => $target) {
            $content = file_get_contents($packageRoot.'/'.$source);
            if ($target === 'dhtmlxgantt.css' && $content !== false) {
                // Remove remote text fonts, preserving the SDK's locally embedded icon font.
                $content = preg_replace_callback('/@font-face\s*\{[^}]*\}/i', static function ($match) {
                    return preg_match('~url\s*\(\s*["\x27]?(?:https?:)?//~i', $match[0]) ? '' : $match[0];
                }, $content);
                if ($content === null || preg_match('~url\s*\(\s*["\x27]?(?:https?:)?//|@import\b~i', $content)) {
                    throw new RuntimeException('Gantt CSS contains unsupported external assets.');
                }
                $content = '/* berliCRM: remote text fonts removed; local embedded icon fonts preserved. */'.PHP_EOL.$content;
            }
            $temporary = tempnam($resolved, 'gantt-');
            if ($content === false || $temporary === false) { throw new RuntimeException('Cannot prepare Gantt asset: '.$target); }
            try {
                if (file_put_contents($temporary, $content) !== strlen($content) || !chmod($temporary, 0644)
                    || !rename($temporary, $resolved.'/'.$target)) { throw new RuntimeException('Cannot publish Gantt asset: '.$target); }
            } finally { if (is_file($temporary)) { unlink($temporary); } }
        }
        $manifest = json_encode(array('version'=>$package['version'], 'license'=>'MIT', 'package'=>'npm-asset/dhtmlx-gantt'), JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
        if (file_put_contents($resolved.'/version.json', $manifest) !== strlen($manifest)) { throw new RuntimeException('Cannot publish the Gantt version manifest.'); }
        return $package['version'];
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
    try { echo 'DHTMLX Gantt Community '.BerliCRM_Gantt_Assets::install(dirname(__DIR__, 2), $argv[1] ?? null).' assets installed locally (MIT).'.PHP_EOL; }
    catch (Throwable $error) { fwrite(STDERR, 'Gantt assets: '.$error->getMessage().PHP_EOL); exit(1); }
}
