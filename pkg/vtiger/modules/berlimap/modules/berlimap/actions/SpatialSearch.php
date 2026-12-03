<?php
/**
 * Searches authorized CRM lists by stored point coordinates and resolves optional search centres.
 *
 * @package berlimap
 */
require_once 'modules/berlimap/lib/Spatial.php';
require_once 'modules/berlimap/lib/Records.php';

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
        if (!is_string($module) || !isset(BerliMapRecords::MODULES[$module])) { throw new AppException('LBL_PERMISSION_DENIED'); }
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
        else { throw new AppException('LBL_PERMISSION_DENIED'); }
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
        $module = $request->get('targetModule');
        $context = BerliMapRecords::query($module, $request->get('vid'), true);
        $mapping = $context['mapping'];
        $query = $context['result'];
        $db = PearDatabase::getInstance();
        $locations = []; $total = 0; $missing = 0; $matches = 0;
        while ($row = $db->fetchByAssoc($query)) {
            $id = (int)$row[$mapping['id']];
            if (!Users_Privileges_Model::isPermitted($module, 'DetailView', $id)) { continue; }
            ++$total;
            $longitude = $row['spatial_lng'] ?? null;
            $latitude = $row['spatial_lat'] ?? null;
            if (!BerliMapSpatial::validPoint($longitude, $latitude) || !BerliMapRecords::cacheMatches($row, $mapping)) { ++$missing; continue; }
            if (!BerliMapSpatial::contains($area, (float)$longitude, (float)$latitude)) { continue; }
            ++$matches;
            $location = BerliMapRecords::location($module, $row, $context) + [
                'longitude' => (float)$longitude, 'latitude' => (float)$latitude, 'approx' => empty($row['spatial_street'])];
            if ($area['type'] === 'radius') {
                $location['distance'] = BerliMapSpatial::distance($area['longitude'], $area['latitude'], (float)$longitude, (float)$latitude);
            }
            $locations[] = $location;
            // Retain the nearest 500 for a radius search; count every match, including later candidates.
            if (count($locations) > 500) {
                if ($area['type'] === 'radius') { usort($locations, static fn($a, $b) => ($a['distance'] <=> $b['distance']) ?: ($a['id'] <=> $b['id'])); }
                array_pop($locations);
            }
        }
        if ($area['type'] === 'radius') { usort($locations, static fn($a, $b) => ($a['distance'] <=> $b['distance']) ?: ($a['id'] <=> $b['id'])); }
        $byId = [];
        foreach ($locations as $location) { $byId[$location['id']] = $location; }
        return ['locations' => (object)$byId, 'total' => $total, 'matched' => $matches, 'missing' => $missing,
            'truncated' => $matches > 500, 'spatial' => true, 'area' => $area, 'limitwarning' => 0];
    }

}
