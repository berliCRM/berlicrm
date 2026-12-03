<?php
/**
 * Bridges the module manager's single-module extractor to the build installation directory.
 *
 * @package WFPotsdam
 */
final class WFBootstrap
{
    /**
     * Deploy the verified staged companions and run the additive vtlib installer.
     *
     * @return void
     * @throws RuntimeException When prerequisites, file permissions or installation fail.
     */
    public static function install(): void
    {
        global $current_user;
        if (!$current_user || !is_admin($current_user)) { throw new RuntimeException('Administrator erforderlich.'); }
        $root = dirname(__DIR__, 3);
        $stage = $root . '/modules/WFProperties/install';
        $manifestPath = $stage . '/payload-manifest.json';
        if (!is_file($manifestPath)) { throw new RuntimeException('Installationsdateien fehlen. Das ZIP über den Modulmanager installieren.'); }
        $manifest = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $allowed = '~^(build/wfpotsdam/[a-zA-Z0-9_./-]+|modules/(WFEstates|WFTemplates|WFExposes)/[a-zA-Z0-9_./-]+|modules/berlimap/actions/WFGeoData\.php)$~D';
        foreach ($manifest as $relative => $sha256) {
            if (!preg_match($allowed, $relative) || str_contains($relative, '..') || !is_file($stage . '/' . $relative)
                || !hash_equals($sha256, hash_file('sha256', $stage . '/' . $relative))) {
                throw new RuntimeException('Installationsdatei fehlt oder Prüfsumme stimmt nicht: ' . $relative);
            }
        }
        foreach (['build/wfpotsdam/Deployment.php', 'build/wfpotsdam/Installer.php'] as $required) {
            if (!isset($manifest[$required])) { throw new RuntimeException('Installationspaket unvollständig.'); }
        }
        require_once $stage . '/build/wfpotsdam/Deployment.php';
        require_once $stage . '/build/wfpotsdam/Installer.php';
        $backup = null;
        try {
            WFInstaller::check();
            $plan = [];
            foreach ($manifest as $relative => $sha256) { $plan[$relative] = file_get_contents($stage . '/' . $relative); }
            foreach (['modules/berlimap/views/List.php', 'modules/berlimap/actions/ListAjax.php', 'modules/berlimap/lib/GeoCoder.inc.php', 'layouts/vlayout/modules/berlimap/resources/List.js'] as $relative) {
                if (!is_file($root . '/' . $relative)) { throw new RuntimeException('berlimap zuerst installieren.'); }
                $plan[$relative] = WFDeployment::integrate($relative, file_get_contents($root . '/' . $relative));
            }
            foreach (['de_de', 'en_us'] as $locale) {
                $relative = 'languages/' . $locale . '/Vtiger.php';
                if (!is_file($root . '/' . $relative)) { throw new RuntimeException('CRM-Sprachdatei fehlt: ' . $relative); }
                $plan[$relative] = WFDeployment::translations(file_get_contents($root . '/' . $relative), $locale);
            }
            $backup = WFDeployment::apply($plan, $root);
            WFInstaller::install();
        } catch (Throwable $error) {
            throw new RuntimeException('WFPotsdam: ' . $error->getMessage() . ' Details: vtigermodule.log.' . ($backup ? ' Dateisicherung: ' . $backup : ''), 0, $error);
        }
    }
}
