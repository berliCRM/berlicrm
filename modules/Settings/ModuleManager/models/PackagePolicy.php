<?php
/**
 * Enforces deployment-owned web package restrictions using the configured CRM URL.
 * @package Settings.ModuleManager
 */

/** Keeps request URLs, headers and package metadata outside the installation decision. */
final class Settings_ModuleManager_PackagePolicy_Model
{
    /**
     * Read the deployment policy independently of the current HTTP request.
     * @return bool Whether Module Manager may upload/install/update packages.
     */
    public static function isInstallationAllowed(): bool
    {
        $file = dirname(__DIR__, 4) . '/config.modulemanager.php';
        if (!is_file($file) || !is_readable($file)) { return false; }
        try {
            // Isolate configuration locals from the caller and load no request data.
            $configuration = (static function (string $path) { return require $path; })($file);
            return self::allowsConfiguration($configuration, $GLOBALS['site_URL'] ?? null);
        } catch (Throwable $error) {
            error_log('ModuleManager: unable to load the web package installation policy.');
            return false;
        }
    }

    /**
     * Reject before processing an uploaded archive or invoking any package code.
     * @return void
     * @throws AppException When the deployment policy denies package operations.
     */
    public static function assertInstallationAllowed(): void
    {
        if (!self::isInstallationAllowed()) {
            throw new AppException(vtranslate('LBL_MODULE_PACKAGE_INSTALLATION_BLOCKED', 'Settings:ModuleManager'));
        }
    }

    /**
     * Evaluate a deployment policy against its fixed, trusted CRM base URL.
     * This pure validator accepts no request objects, HTTP headers or URL overrides.
     * @param mixed $configuration Deployment-owned policy array.
     * @param mixed $siteUrl Fixed site_URL from the CRM configuration.
     * @return bool False for disabled, blocked, missing or malformed settings.
     */
    public static function allowsConfiguration($configuration, $siteUrl): bool
    {
        if (!is_array($configuration) || ($configuration['allow_web_package_installation'] ?? null) !== true
            || !isset($configuration['blocked_hosts']) || !is_array($configuration['blocked_hosts'])
            || !is_string($siteUrl) || $siteUrl === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $siteUrl)) {
            return false;
        }
        $url = parse_url($siteUrl);
        if ($url === false || !isset($url['scheme'], $url['host'])
            || !in_array(strtolower($url['scheme']), ['http', 'https'], true)
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])) {
            return false;
        }
        $host = self::normalizeHost($url['host']);
        if ($host === null) { return false; }
        foreach ($configuration['blocked_hosts'] as $rule) {
            if (!is_string($rule)) { return false; }
            $rule = trim($rule);
            $wildcard = strpos($rule, '*.') === 0;
            $domain = self::normalizeHost($wildcard ? substr($rule, 2) : $rule);
            if ($domain === null || ($wildcard && filter_var($domain, FILTER_VALIDATE_IP) !== false)) { return false; }
            if (!$wildcard && $host === $domain) { return false; }
            $suffix = '.' . $domain;
            if ($wildcard && strlen($host) > strlen($suffix) && substr($host, -strlen($suffix)) === $suffix) { return false; }
        }
        return true;
    }

    /**
     * Normalize DNS names and IP literals without resolving or trusting client input.
     * @param string $host Configuration URL host or domain rule.
     * @return string|null Valid lowercase host, or null for malformed input.
     */
    private static function normalizeHost(string $host): ?string
    {
        $host = strtolower($host);
        if (substr($host, -1) === '.') { $host = substr($host, 0, -1); }
        if ($host === '' || substr($host, -1) === '.') { return null; }
        $address = $host[0] === '[' && substr($host, -1) === ']' ? substr($host, 1, -1) : $host;
        if (filter_var($address, FILTER_VALIDATE_IP) !== false) { return $address; }
        if (strlen($host) > 253 || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) { return null; }
        return $host;
    }
}
