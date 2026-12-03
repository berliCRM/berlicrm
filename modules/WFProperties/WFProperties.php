<?php
/**
 * Provides the WFProperties component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/lib/Entity.php';
/**
 * Implements the CRM wfproperties component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties extends WFEntity
{
    /**
     * Install or update all four entities through the manual CRM module manager.
     *
     * @param string $moduleName Module name supplied by vtlib.
     * @param string $eventType Module lifecycle event supplied by vtlib.
     * @return void
     */
    public function vtlib_handler($moduleName, $eventType)
    {
        if (in_array($eventType, ['module.postinstall', 'module.postupdate'], true)) {
            require_once __DIR__ . '/lib/Bootstrap.php';
            WFBootstrap::install();
        }
    }
}
