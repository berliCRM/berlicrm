<?php
/**
 * Provides the Geo component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/Access.php';
require_once __DIR__ . '/RichText.php';
require_once __DIR__ . '/Audit.php';

/** Use the existing berlimap Google adapter and its shared berli_map cache. */
final class WFGeo
{
    /**
     * Stores address fields for this component.
     *
     * @var array
     */
    public const ADDRESS_FIELDS = ['wf_name', 'wf_street', 'wf_zip', 'wf_city', 'wf_state', 'wf_country'];

    /** @var string[] Fields required to display an existing position, independent of address permissions. */
    public const REQUIRED_FIELDS = ['wf_latitude', 'wf_longitude'];

    /**
     * Resolves an authorized address with the existing Google adapter and shared coordinate cache.
     *
     * @param string $module Validated CRM module name.
     * @param int $id CRM record identifier.
     * @param bool $online Whether the existing Google adapter may be called.
     * @param GeoCoder|null $coder Existing geocoder instance, optionally injected for batch reuse.
     * @return array Result values keyed by their identifiers.
     */
    public static function resolve(string $module, int $id, bool $online = true, $coder = null): array
    {
        if (!in_array($module, ['WFProperties', 'WFEstates'], true)) {
            throw new AppException('Ungültiges Kartenmodul.');
        }
        WFAccess::requireFields($module, self::REQUIRED_FIELDS);
        $record = WFAccess::record($module, $id);
        // Raw address values are used internally to validate the cache. They are never
        // displayed or sent to Google without the separate source-field permission check.
        $data = $record->getData();
        $db = PearDatabase::getInstance();
        $complete = static function (array $result) use ($module, $id, $online): array {
            if ($online) { self::snapshot($module, $id, $result); }
            return $result;
        };
        $params = [$id, $data['wf_state'] ?? '', $data['wf_city'] ?? '', $data['wf_zip'] ?? '', $data['wf_country'] ?? '', $data['wf_street'] ?? ''];
        $cached = $db->pquery('SELECT lat,lng,street FROM berli_map WHERE mapid=? AND state=? AND city=? AND postalCode=? AND (country=? OR (country=\'\' AND street=\'\')) AND (street=? OR street=\'\')', $params);
        if ($cached && $db->num_rows($cached)) {
            $row = $db->fetchByAssoc($cached);
            $source = ($data['wf_geostatus'] ?? '') === 'Beispielkoordinaten (fiktiv)' ? 'example' : 'Google/berlimap';
            return $complete(['latitude' => $row['lat'], 'longitude' => $row['lng'], 'approx' => empty($row['street']), 'source' => $source]);
        }
        if (!$online) {
            return $complete(['error' => empty($data['wf_city']) ? 'Ort fehlt. Bitte zuerst die Objektadresse ergänzen.' : 'Keine gespeicherten Geodaten. „Geodaten ermitteln“ ausführen.']);
        }
        self::requireGeocodingAddress($record);
        if (empty($data['wf_city'])) { return $complete(['error' => 'Ort fehlt. Bitte zuerst die Objektadresse ergänzen.']); }
        // The adapter uses mapid as primary key; discard only a stale cache entry for this ID.
        $db->pquery('DELETE FROM berli_map WHERE mapid=?', [$id]);
        if (!$coder) {
            $settingsKey = class_exists('Settings_Google_Module_Model') ? (string)Settings_Google_Module_Model::getGoogleGeoApikey() : '';
            if (trim($settingsKey) === '' && trim((string)getenv('GOOGLE_GEO_API_KEY')) === '') {
                return $complete(['error' => 'Kein Google-Geokodierungsschlüssel konfiguriert. Unter Einstellungen > Google hinterlegen.']);
            }
            require_once 'modules/berlimap/lib/GeoCoder.inc.php';
            $coder = new GeoCoder();
        }
        // Legacy simplexml warnings include request URLs. Keep them out of JSON and HTML responses.
        set_error_handler(static function ($severity) {
            throw new ErrorException('Google-Geokodierung fehlgeschlagen.', 0, $severity);
        }, E_WARNING | E_NOTICE);
        try {
            $geo = $coder->getGeoCode((string)$id, (string)($data['wf_state'] ?? ''), (string)$data['wf_city'],
                (string)($data['wf_zip'] ?? ''), (string)($data['wf_street'] ?? ''), (string)($data['wf_country'] ?? ''));
        } catch (Throwable $error) {
            return $complete(['error' => 'Die vorhandene Google-Geokodierung konnte die Adresse nicht ermitteln. Google-Konfiguration und Abfragelimit prüfen.']);
        } finally { restore_error_handler(); }
        if ($geo === 'JS_OVER_24H_LIMIT') {
            return $complete(['error' => 'Google-Geokodierung: Abfragelimit erreicht.', 'limit' => true]);
        }
        if (!is_object($geo) || !is_numeric($geo->latitude ?? null) || !is_numeric($geo->longitude ?? null)
            || abs((float)$geo->latitude) > 90 || abs((float)$geo->longitude) > 180) {
            return $complete(['error' => 'Keine Geodaten gefunden. Google-Konfiguration und Adresse prüfen.']);
        }
        // The shared geocoder may reuse another record's cache entry. Retain the result for this record too.
        $saved = $db->pquery('INSERT INTO berli_map (mapid,state,city,postalCode,country,street,lat,lng) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE state=VALUES(state),city=VALUES(city),postalCode=VALUES(postalCode),country=VALUES(country),street=VALUES(street),lat=VALUES(lat),lng=VALUES(lng)',
            [$id, $data['wf_state'] ?? '', $data['wf_city'], $data['wf_zip'] ?? '', $data['wf_country'] ?? '', $geo->approx ? '' : ($data['wf_street'] ?? ''), $geo->latitude, $geo->longitude]);
        if (!$saved) { throw new RuntimeException('Geodaten konnten nicht zwischengespeichert werden.'); }
        $result = $complete(['latitude' => $geo->latitude, 'longitude' => $geo->longitude, 'approx' => (bool)$geo->approx]);
        WFAudit::append($module, $id, 'geodata.resolved', ['source' => 'Google/berlimap', 'approx' => (bool)$geo->approx]);
        return $result;
    }

    /**
     * Authorize only address values actually sent to the existing Google adapter.
     *
     * City is required. Hidden optional fields are harmless when empty, but a
     * populated hidden street, postcode, state or country must never leave the CRM.
     *
     * @param Vtiger_Record_Model $record Authorized property or estate record.
     * @return void
     */
    public static function requireGeocodingAddress($record): void
    {
        $names = ['wf_city'];
        foreach (WFSchema::ADDRESS_FIELDS as $name) {
            if (trim((string)$record->get($name)) !== '') { $names[] = $name; }
        }
        WFAccess::requireFields($record->getModuleName(), $names);
    }

    /**
     * Explain why a new lookup is unavailable while allowing an authorized cached map to open.
     *
     * @param Vtiger_Record_Model $record Authorized property or estate record.
     * @return string|null Public access diagnostic, or null when lookup is allowed.
     */
    public static function geocodingProblem($record): ?string
    {
        try { self::requireGeocodingAddress($record); }
        catch (AppException $error) { return $error->getMessage(); }
        return null;
    }

    /**
     * Expose derived cache coordinates and the last attempt in the record's read-only geodata block.
     *
     * @param string $module Authorized property or estate module.
     * @param int $id Authorized record ID.
     * @param array $result Cached/resolved coordinates or a public diagnostic message.
     * @return void
     */
    private static function snapshot(string $module, int $id, array $result): void
    {
        $table = WFSchema::table($module); $index = strtolower($module) . 'id';
        $status = $result['error'] ?? (($result['source'] ?? '') === 'example' ? 'Beispielkoordinaten (fiktiv)' : (!empty($result['approx']) ? 'Ungefähre Position (Google/berlimap)' : 'Ermittelt (Google/berlimap)'));
        $saved = PearDatabase::getInstance()->pquery("UPDATE $table SET wf_latitude=?,wf_longitude=?,wf_geostatus=?,wf_geocoded_at=? WHERE $index=?",
            [$result['latitude'] ?? '', $result['longitude'] ?? '', mb_substr($status, 0, 200, 'UTF-8'), gmdate('Y-m-d H:i:s'), $id]);
        if (!$saved) { throw new RuntimeException('Geodatenstatus konnte nicht gespeichert werden. Modulinstallation prüfen.'); }
    }
}
