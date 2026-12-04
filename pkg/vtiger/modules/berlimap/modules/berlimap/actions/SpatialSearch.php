<?php
/**
 * Searches authorized CRM lists by stored point coordinates and resolves optional search centres.
 *
 * @package berlimap
 */
require_once 'modules/berlimap/lib/Spatial.php';
require_once 'modules/berlimap/lib/Records.php';
require_once 'modules/berlimap/lib/MapData.php';

/** Provides bounded geographic searches without geocoding the candidate records. */
class berlimap_SpatialSearch_Action extends Vtiger_Action_Controller
{

    /**
     * Require an authenticated POST with the CRM's CSRF validation.
     * @param Vtiger_Request $request Current CRM request.
     * @return bool Result of native request validation.
     */
    public function validateRequest(Vtiger_Request $request): bool { return $request->validateWriteAccess(); }

    /**
     * Enforce module access before processing any list or Google request.
     * @param Vtiger_Request $request Current CRM request.
     * @return void
     */
    public function checkPermission(Vtiger_Request $request)
    {
        BerliMapRecords::requireModule('berlimap');
        if ($request->get('mode') === 'center') { return; }
        $module = $request->get('targetModule');
        if (!is_string($module) || !isset(BerliMapRecords::MODULES[$module])) { throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger')); }
        BerliMapRecords::requireModule($module);
    }

    /**
     * Dispatch centre resolution or an authorized stored-coordinate search.
     * @param Vtiger_Request $request Current CRM request.
     * @return void
     */
    public function process(Vtiger_Request $request)
    {
        $this->checkPermission($request);
        if ($request->get('mode') === 'center') { $result = $this->center($request); }
        elseif ($request->get('mode') === 'search') { $result = $this->search($request); }
        else { throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger')); }
        $response = new Vtiger_Response();
        $response->setResult($result);
        $response->emit();
    }

    /**
     * Resolve a transient search address through the existing Google adapter without a fake CRM ID.
     * @param Vtiger_Request $request Current CRM request.
     * @return array WGS84 centre and accuracy indicator.
     */
    private function center(Vtiger_Request $request): array
    {
        $address = $request->get('address');
        if (!is_string($address) || trim($address) === '' || strlen($address) > 500) {
            throw new AppException(vtranslate('LBL_MAP_ADDRESS_REQUIRED', 'berlimap'));
        }
        require_once 'modules/berlimap/lib/GeoCoder.inc.php';
        $coder = new GeoCoder();
        set_error_handler(static function ($severity) { throw new ErrorException('Geocoding failed', 0, $severity); }, E_WARNING | E_NOTICE);
        try { $geo = $coder->getGeoCode('', '', trim($address), ''); }
        catch (Throwable $error) { $geo = null; }
        finally { restore_error_handler(); }
        if (!is_object($geo) || !BerliMapSpatial::validPoint($geo->longitude ?? null, $geo->latitude ?? null)) {
            throw new AppException(vtranslate('LBL_MAP_CENTER_FAILED', 'berlimap'));
        }
        return ['longitude' => (float)$geo->longitude, 'latitude' => (float)$geo->latitude, 'approx' => (bool)$geo->approx];
    }

    /**
     * Apply list/sharing/field permissions and geographic filtering before limiting the returned hits.
     * @param Vtiger_Request $request Current CRM request.
     * @return array Locations, totals and missing-coordinate diagnostics.
     */
    private function search(Vtiger_Request $request): array
    {
        try { $area = BerliMapSpatial::parse($request->get('area')); }
        catch (InvalidArgumentException $error) { throw new AppException(vtranslate('LBL_MAP_INVALID_AREA', 'berlimap')); }
        return BerliMapData::load($request, $area);
    }

}
