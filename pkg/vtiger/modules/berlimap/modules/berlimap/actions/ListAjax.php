<?php
/**
 * Loads permitted core CRM list locations through the existing Google adapter and provides distances.
 *
 * @package berlimap
 */
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/
require_once 'modules/berlimap/lib/Spatial.php';
require_once 'modules/berlimap/lib/Records.php';
require_once 'modules/berlimap/lib/MapData.php';
require_once 'modules/berlimap/lib/GeoCoder.inc.php';

/** Serves the map workspace using native module, list, sharing and field permissions. */
class berlimap_ListAjax_Action extends Vtiger_BasicAjax_Action
{
    /** Register the existing public map operations. */
    public function __construct()
    {
        parent::__construct();
        $this->exposeMethod('getGeoData');
        $this->exposeMethod('getGeoDistance');
    }

    /**
     * Validate authenticated POST requests with the CRM's CSRF protection.
     * @param Vtiger_Request $request Current CRM request.
     * @return bool Native validation result.
     */
    public function validateRequest(Vtiger_Request $request): bool { return $request->validateWriteAccess(); }

    /**
     * Dispatch the existing exposed map operations.
     * @param Vtiger_Request $request Current CRM request.
     * @return void
     */
    public function process(Vtiger_Request $request): void
    {
        BerliMapRecords::requireModule('berlimap');
        $mode = $request->get('mode');
        if (!in_array($mode, ['getGeoData', 'getGeoDistance'], true)) { throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger')); }
        $this->invokeExposedMethod($mode, $request);
    }

    /**
     * Group large cached lists in SQL; resolve addresses only for lists with at most 500 records.
     * @param Vtiger_Request $request Current CRM request.
     * @return void
     */
    public function getGeoData(Vtiger_Request $request): void
    {
        $module = $request->get('targetModule');
        $stored = BerliMapData::load($request);
        if ($stored['total'] > BerliMapData::LIMIT || $stored['viewport']) {
            $response = new Vtiger_Response();
            $response->setResult($stored);
            $response->emit();
            return;
        }
        $context = BerliMapRecords::query($module, $request->get('vid'), false);
        $db = PearDatabase::getInstance();
        // A concurrent list change must not turn a bounded request into mass geocoding.
        if ($db->num_rows($context['result']) > BerliMapData::LIMIT) {
            $response = new Vtiger_Response(); $response->setResult(BerliMapData::load($request)); $response->emit(); return;
        }
        $mapping = $context['mapping'];
        $coder = new GeoCoder();
        $locations = []; $total = 0; $missing = 0; $limit = 0;
        while ($row = $db->fetchByAssoc($context['result'])) {
            $id = (int)$row[$mapping['id']];
            if (!Users_Privileges_Model::isPermitted($module, 'DetailView', $id)) { continue; }
            ++$total;
            set_error_handler(static function ($severity) { throw new ErrorException('Geocoding failed', 0, $severity); }, E_WARNING | E_NOTICE);
            try {
                $geo = $coder->getGeoCode((string)$id, (string)($row[$mapping['state']] ?? ''), (string)($row[$mapping['city']] ?? ''),
                    (string)($row[$mapping['zip']] ?? ''), (string)($row[$mapping['street']] ?? ''), (string)($row[$mapping['country']] ?? ''));
            } catch (Throwable $error) { $geo = null; }
            finally { restore_error_handler(); }
            if ($geo === 'JS_OVER_24H_LIMIT') { ++$limit; ++$missing; continue; }
            if (!is_object($geo) || !BerliMapSpatial::validPoint($geo->longitude ?? null, $geo->latitude ?? null)) { ++$missing; continue; }
            $saved = $db->pquery('INSERT INTO berli_map (mapid,state,city,postalCode,country,street,lat,lng) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE state=VALUES(state),city=VALUES(city),postalCode=VALUES(postalCode),country=VALUES(country),street=VALUES(street),lat=VALUES(lat),lng=VALUES(lng)',
                [$id, decode_html((string)($row[$mapping['state']] ?? '')), decode_html((string)($row[$mapping['city']] ?? '')), $row[$mapping['zip']] ?? '',
                    decode_html((string)($row[$mapping['country']] ?? '')), $geo->approx ? '' : decode_html((string)($row[$mapping['street']] ?? '')), $geo->latitude, $geo->longitude]);
            if (!$saved) { throw new RuntimeException(vtranslate('LBL_MAP_REQUEST_FAILED', 'berlimap')); }
            $locations[$id] = BerliMapRecords::location($module, $row, $context) + [
                'latitude' => (float)$geo->latitude, 'longitude' => (float)$geo->longitude, 'approx' => (bool)$geo->approx];
        }
        $response = new Vtiger_Response();
        $response->setResult(['locations' => (object)$locations, 'total' => $total, 'missing' => $missing, 'limitwarning' => $limit]);
        $response->emit();
    }

    /**
     * Preserve the public distance endpoint using a stable spherical calculation, including identical points.
     * @param Vtiger_Request $request Current CRM request.
     * @return void
     */
    public function getGeoDistance(Vtiger_Request $request): void
    {
        BerliMapRecords::requireModule('berlimap');
        $lon1 = $request->get('currentloclong'); $lat1 = $request->get('currentloclatt');
        $lon2 = $request->get('targetloclong'); $lat2 = $request->get('targetloclatt');
        if (!BerliMapSpatial::validPoint($lon1, $lat1) || !BerliMapSpatial::validPoint($lon2, $lat2)) {
            throw new AppException(vtranslate('LBL_MAP_INVALID_COORDINATES', 'berlimap'));
        }
        $km = BerliMapSpatial::distance((float)$lon1, (float)$lat1, (float)$lon2, (float)$lat2);
        $unit = strtoupper((string)$request->get('unit'));
        $distance = $unit === 'K' ? $km : ($unit === 'N' ? $km / 1.852 : $km / 1.609344);
        $response = new Vtiger_Response();
        $response->setEmitType(Vtiger_Response::$EMIT_JSON);
        $response->setResult(round($distance, 2));
        $response->emit();
    }
}