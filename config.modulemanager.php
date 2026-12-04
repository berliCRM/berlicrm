<?php
/**
 * Deployment-owned policy for package uploads and installation through Module Manager.
 *
 * Set allow_web_package_installation to false to disable web package installation
 * everywhere. With true, blocked_hosts still takes precedence. Rules are exact
 * hosts or *.example.org for subdomains; the apex must be listed separately.
 * Matching uses the fixed site_URL from the CRM configuration, never request URLs
 * or HTTP/proxy headers. Missing/invalid configuration or site_URL denies access.
 * Keep this file and the fixed site_URL configuration writable only by deployment
 * administrators. Do not derive site_URL from client input. Existing module use,
 * activation/deactivation, exports and direct vtlib/CLI deployments are unaffected.
 *
 * @package Settings.ModuleManager
 */
return [
    'allow_web_package_installation' => true,
    'blocked_hosts' => ['crm-now.de', '*.crm-now.de'],
];
