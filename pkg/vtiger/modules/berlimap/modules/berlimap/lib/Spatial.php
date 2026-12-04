<?php
/**
 * Validates geographic search areas and tests WGS84 point locations without external services.
 *
 * @package berlimap
 */
final class BerliMapSpatial
{
    /** @var float Mean Earth radius in kilometres used for great-circle distances. */
    public const EARTH_RADIUS = 6371.0088;

    /**
     * Validate an already decoded CRM search area or bounded JSON, including every coordinate and radius.
     *
     * @param array|string $json Native CRM array or serialized rectangle/radius search.
     * @return array Normalized search area.
     * @throws InvalidArgumentException When the shape or its values are invalid.
     */
    public static function parse($json): array
    {
        // Vtiger_Request::get() already decodes JSON and purifies its scalar values.
        // Accept that native array as well as serialized input from other callers.
        $area = $json;
        if (is_string($json)) {
            if (strlen($json) > 2048) { throw new InvalidArgumentException('LBL_MAP_INVALID_AREA'); }
            try { $area = json_decode($json, true, 8, JSON_THROW_ON_ERROR); }
            catch (JsonException $error) { throw new InvalidArgumentException('LBL_MAP_INVALID_AREA'); }
        }
        if (!is_array($area) || count($area) > 5) { throw new InvalidArgumentException('LBL_MAP_INVALID_AREA'); }
        $type = $area['type'] ?? '';
        $names = $type === 'bbox' ? ['west', 'south', 'east', 'north'] : ($type === 'radius' ? ['longitude', 'latitude', 'radius'] : []);
        if (!$names || array_diff(array_keys($area), array_merge(['type'], $names))) { throw new InvalidArgumentException('LBL_MAP_INVALID_AREA'); }
        $result = ['type' => $type];
        foreach ($names as $name) {
            if (!isset($area[$name]) || is_bool($area[$name]) || !is_numeric($area[$name]) || !is_finite((float)$area[$name])) {
                throw new InvalidArgumentException('LBL_MAP_INVALID_AREA');
            }
            $result[$name] = (float)$area[$name];
        }
        if ($type === 'bbox') {
            if (!self::validPoint($result['west'], $result['south']) || !self::validPoint($result['east'], $result['north'])
                || $result['south'] >= $result['north'] || $result['west'] === $result['east']) {
                throw new InvalidArgumentException('LBL_MAP_INVALID_AREA');
            }
        } elseif (!self::validPoint($result['longitude'], $result['latitude']) || $result['radius'] < 0.1 || $result['radius'] > 1000) {
            throw new InvalidArgumentException('LBL_MAP_INVALID_AREA');
        }
        return $result;
    }

    /**
     * Check a numeric WGS84 point, including positions on the equator and prime meridian.
     *
     * @param mixed $longitude Longitude in degrees.
     * @param mixed $latitude Latitude in degrees.
     * @return bool Whether both coordinates are finite and in range.
     */
    public static function validPoint($longitude, $latitude): bool
    {
        return !is_bool($longitude) && !is_bool($latitude) && is_numeric($longitude) && is_numeric($latitude)
            && is_finite((float)$longitude) && is_finite((float)$latitude)
            && abs((float)$longitude) <= 180 && abs((float)$latitude) <= 90;
    }

    /**
     * Compute the rectangle enclosing a spherical search circle, including pole/date-line cases.
     *
     * @param array $area Validated search area.
     * @return array Bounds with west, south, east and north in WGS84 degrees.
     */
    public static function bounds(array $area): array
    {
        if ($area['type'] === 'bbox') { return $area; }
        $angle = $area['radius'] / self::EARTH_RADIUS;
        $latitude = deg2rad($area['latitude']);
        $south = max(-M_PI_2, $latitude - $angle);
        $north = min(M_PI_2, $latitude + $angle);
        $west = -180.0; $east = 180.0;
        if ($south > -M_PI_2 && $north < M_PI_2) {
            $delta = rad2deg(asin(min(1.0, sin($angle) / cos($latitude))));
            $west = fmod($area['longitude'] - $delta + 540, 360) - 180;
            $east = fmod($area['longitude'] + $delta + 540, 360) - 180;
        }
        return ['west' => $west, 'south' => rad2deg($south), 'east' => $east, 'north' => rad2deg($north)];
    }

    /**
     * Compute a stable great-circle distance in kilometres from two WGS84 positions.
     *
     * @param float $lon1 First longitude.
     * @param float $lat1 First latitude.
     * @param float $lon2 Second longitude.
     * @param float $lat2 Second latitude.
     * @return float Distance in kilometres.
     */
    public static function distance(float $lon1, float $lat1, float $lon2, float $lat2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lon2 - $lon1) / 2) ** 2;
        return 2 * self::EARTH_RADIUS * asin(sqrt(max(0, min(1, $a))));
    }

    /**
     * Apply the bounding rectangle first, then the exact spherical radius where requested.
     *
     * @param array $area Validated search area.
     * @param float $longitude Point longitude.
     * @param float $latitude Point latitude.
     * @return bool Whether the point lies inside or on the search boundary.
     */
    public static function contains(array $area, float $longitude, float $latitude): bool
    {
        $bounds = self::bounds($area);
        $insideLongitude = $bounds['west'] <= $bounds['east']
            ? $longitude >= $bounds['west'] && $longitude <= $bounds['east']
            : $longitude >= $bounds['west'] || $longitude <= $bounds['east'];
        if (!$insideLongitude || $latitude < $bounds['south'] || $latitude > $bounds['north']) { return false; }
        return $area['type'] === 'bbox'
            || self::distance($area['longitude'], $area['latitude'], $longitude, $latitude) <= $area['radius'] + 0.0000001;
    }
}