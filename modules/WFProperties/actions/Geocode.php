<?php
/**
 * Provides the Geocode component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Geo.php';
/**
 * Implements the CRM wfproperties geocode action component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFProperties_Geocode_Action extends Vtiger_Action_Controller
{
    /**
     * Applies the CRM request validation and CSRF protection for this operation.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return bool Whether the requested condition is satisfied.
     */
    public function validateRequest(Vtiger_Request $request): bool { return $request->validateWriteAccess(); }
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request)
    {
        WFAccess::record($request->getModule(), $request->get('record'));
        WFAccess::module('berlimap');
    }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $module = $request->getModule(); $id = (int)$request->get('record');
        $geo = WFGeo::resolve($module, $id);
        $_SESSION['wf_geo_message'][$module . ':' . $id] = $geo['error'] ?? ('Geodaten ermittelt.' . (!empty($geo['approx']) ? ' Die Position ist ungefähr.' : ''));
        header('Location: index.php?module=' . $module . '&view=Map&record=' . $id);
    }
}
