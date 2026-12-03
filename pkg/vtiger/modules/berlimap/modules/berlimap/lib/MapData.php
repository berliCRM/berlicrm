<?php
/**
 * Filters and groups authorized core lists in SQL using current per-record cached coordinates.
 * No Google lookup, per-record model load or coordinate write is performed.
 * @package berlimap
 */
require_once 'modules/berlimap/lib/Records.php';
require_once 'modules/berlimap/lib/Spatial.php';

/** Bounded map queries for large Accounts, Contacts and Leads lists. */
final class BerliMapData
{
    /** @var int Maximum detail rows or map groups returned per response. */
    public const LIMIT = 500;

    /**
     * Load authorized stored coordinates with database-side bounds, distances, grouping and totals.
     * @param Vtiger_Request $request Authenticated CRM request.
     * @param array|null $area Validated user-selected rectangle or radius, or no spatial filter.
     * @return array Bounded marker groups, detail rows and exact aggregate totals.
     */
    public static function load(Vtiger_Request $request, $area = null): array
    {
        $module = $request->get('targetModule');
        $context = BerliMapRecords::context($module, $request->get('vid'), true);
        $context['module'] = $module;
        $id = $context['mapping']['id'];
        // Native entity rows are already distinct; the cache has one primary-key row per record.
        $source = '(' . $context['sql'] . ') map_source';
        $lat = "CAST(TRIM(spatial_lat) AS DECIMAL(22,15))";
        $lon = "CAST(TRIM(spatial_lng) AS DECIMAL(22,15))";
        $decimal = "'^[+-]?[0-9]+([.][0-9]+)?$'";
        $valid = "TRIM(spatial_lat) REGEXP $decimal AND TRIM(spatial_lng) REGEXP $decimal AND $lat BETWEEN -90 AND 90 AND $lon BETWEEN -180 AND 180";
        // Compare original database address values; fetchByAssoc escapes both only after SQL runs.
        // Binary equality prevents case/accent-insensitive collations from accepting a changed address.
        foreach (['city', 'state', 'zip', 'street', 'country'] as $name) {
            $cached = "TRIM(COALESCE(spatial_" . $name . ",''))";
            $current = "TRIM(COALESCE(" . $context['mapping'][$name] . ",''))";
            $match = 'CAST(' . $cached . ' AS BINARY)=CAST(' . $current . ' AS BINARY)';
            if ($name === 'street') { $match = "(" . $cached . "='' OR " . $match . ')'; }
            if ($name === 'country') { $match = "((COALESCE(spatial_street,'')='' AND " . $cached . "='') OR " . $match . ')'; }
            $valid .= ' AND ' . $match;
        }
        $totals = self::row('SELECT COUNT(*) AS total,COALESCE(SUM(CASE WHEN ' . $valid . ' THEN 1 ELSE 0 END),0) AS valid FROM ' . $source);
        $where = $valid . ($area ? ' AND ' . self::filter($area, $lat, $lon) : '');
        $global = self::statistics($source, $where, $lat, $lon);
        $viewport = $request->get('viewport');
        if ($viewport !== '' && $viewport !== null) {
            try { $viewport = BerliMapSpatial::parse($viewport); }
            catch (InvalidArgumentException $error) { throw new AppException(vtranslate('LBL_MAP_INVALID_AREA', 'berlimap')); }
            if ($viewport['type'] !== 'bbox') { throw new AppException(vtranslate('LBL_MAP_INVALID_AREA', 'berlimap')); }
            $where .= ' AND ' . self::filter($viewport, $lat, $lon);
        } else { $viewport = null; }
        $stats = $viewport ? self::statistics($source, $where, $lat, $lon) : $global;
        $matched = (int)$stats['matched'];
        $distance = $area && $area['type'] === 'radius' ? self::distance($area, $lat, $lon) : null;
        $order = $distance ? 'distance,' . $id : $id;
        $rows = self::rows('SELECT map_source.*,' . $lat . ' AS map_lat,' . $lon . ' AS map_lon' . ($distance ? ',' . $distance . ' AS distance' : '')
            . ' FROM ' . $source . ' WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT ' . self::LIMIT);
        $records = [];
        foreach ($rows as $row) { $records[] = self::location($row, $context); }
        $markers = [];
        if ($matched <= self::LIMIT) {
            foreach ($records as $record) { $markers[$record['id']] = $record; }
        } else {
            $span = max((float)$stats['east'] - (float)$stats['west'], (float)$stats['north'] - (float)$stats['south']);
            $cell = max(0.00001, $span / 18);
            for ($attempt = 0; $attempt < 4; ++$attempt) {
                $size = self::number($cell);
                $groups = self::rows('SELECT FLOOR(' . $lon . '/' . $size . ') AS gx,FLOOR(' . $lat . '/' . $size . ') AS gy,'
                    . 'COUNT(*) AS amount,AVG(' . $lat . ') AS map_lat,AVG(' . $lon . ') AS map_lon,MIN(' . $id . ') AS record_id,'
                    . 'MIN(' . $lon . ') AS west,MAX(' . $lon . ') AS east,MIN(' . $lat . ') AS south,MAX(' . $lat . ') AS north'
                    . ' FROM ' . $source . ' WHERE ' . $where . ' GROUP BY gx,gy LIMIT ' . (self::LIMIT + 1));
                if (count($groups) <= self::LIMIT) { break; }
                $cell *= 2;
            }
            $singleIds = [];
            foreach ($groups as $group) {
                if ((int)$group['amount'] === 1) { $singleIds[] = (int)$group['record_id']; continue; }
                $key = 'group_' . (int)$group['gx'] . '_' . (int)$group['gy'];
                $markers[$key] = ['id' => $key, 'cluster' => true, 'count' => (int)$group['amount'], 'name' => (string)$group['amount'],
                    'targetModule' => $module, 'latitude' => (float)$group['map_lat'], 'longitude' => (float)$group['map_lon'],
                    'bounds' => [(float)$group['west'], (float)$group['south'], (float)$group['east'], (float)$group['north']]];
            }
            if ($singleIds) {
                // IDs come from this same authorized query, never directly from request data.
                $singles = self::rows('SELECT map_source.*,' . $lat . ' AS map_lat,' . $lon . ' AS map_lon FROM ' . $source
                    . ' WHERE ' . $where . ' AND ' . $id . ' IN (' . implode(',', $singleIds) . ')');
                foreach ($singles as $row) { $record = self::location($row, $context); $markers[$record['id']] = $record; }
            }
        }
        return ['locations' => (object)$markers, 'records' => $records, 'mapData' => true, 'grouped' => $matched > self::LIMIT,
            'total' => (int)$totals['total'], 'missing' => (int)$totals['total'] - (int)$totals['valid'],
            'matched' => $matched, 'globalMatched' => (int)$global['matched'], 'viewport' => $viewport !== null,
            'truncated' => $matched > self::LIMIT, 'limitwarning' => 0, 'spatial' => $area !== null,
            'bounds' => (int)$global['matched'] ? [(float)$global['west'], (float)$global['south'], (float)$global['east'], (float)$global['north']] : null];
    }

    /**
     * Generate a spherical distance expression exclusively from previously validated numeric values.
     * @param array $area Validated radius search.
     * @param string $lat Fixed latitude SQL expression.
     * @param string $lon Fixed longitude SQL expression.
     * @return string Distance in kilometres.
     */
    private static function distance(array $area, string $lat, string $lon): string
    {
        $latitude = self::number($area['latitude']); $longitude = self::number($area['longitude']);
        return '6371.0088*ACOS(LEAST(1,GREATEST(-1,SIN(RADIANS(' . $latitude . '))*SIN(RADIANS(' . $lat . '))+'
            . 'COS(RADIANS(' . $latitude . '))*COS(RADIANS(' . $lat . '))*COS(RADIANS((' . $lon . ')-(' . $longitude . '))))))';
    }

    /**
     * Build bounded coordinate predicates and an exact radius check without per-record PHP work.
     * @param array $area Validated search geometry.
     * @param string $lat Fixed latitude expression.
     * @param string $lon Fixed longitude expression.
     * @return string Numeric-only SQL predicate.
     */
    private static function filter(array $area, string $lat, string $lon): string
    {
        $bounds = BerliMapSpatial::bounds($area);
        $latitude = $lat . ' BETWEEN ' . self::number($bounds['south']) . ' AND ' . self::number($bounds['north']);
        $west = self::number($bounds['west']); $east = self::number($bounds['east']);
        $longitude = $bounds['west'] <= $bounds['east'] ? $lon . ' BETWEEN ' . $west . ' AND ' . $east : '(' . $lon . '>=' . $west . ' OR ' . $lon . '<=' . $east . ')';
        return '(' . $latitude . ' AND ' . $longitude . ($area['type'] === 'radius' ? ' AND ' . self::distance($area, $lat, $lon) . '<=' . self::number($area['radius']) : '') . ')';
    }

    /** @param float $value Validated finite number. @return string Locale-independent SQL numeric literal. */
    private static function number(float $value): string { return number_format($value, 15, '.', ''); }

    /**
     * Aggregate exact counts and geographic bounds entirely in the database.
     * @param string $source Authorized list subquery.
     * @param string $where Validated coordinate and spatial predicates.
     * @param string $lat Fixed latitude expression.
     * @param string $lon Fixed longitude expression.
     * @return array Counts and bounds.
     */
    private static function statistics(string $source, string $where, string $lat, string $lon): array
    {
        return self::row('SELECT COUNT(*) AS matched,MIN(' . $lon . ') AS west,MAX(' . $lon . ') AS east,MIN(' . $lat . ') AS south,MAX(' . $lat . ') AS north FROM ' . $source . ' WHERE ' . $where);
    }

    /** @param string $sql Internal authorized SQL. @return array First aggregate result row. */
    private static function row(string $sql): array { $rows = self::rows($sql); return $rows[0]; }

    /** @param string $sql Internal authorized SQL. @return array Bounded detail/groups or one aggregate row. */
    private static function rows(string $sql): array
    {
        $db = PearDatabase::getInstance(); $result = $db->pquery($sql, []);
        if (!$result) { throw new RuntimeException(vtranslate('LBL_MAP_REQUEST_FAILED', 'berlimap')); }
        $rows = [];
        while ($row = $db->fetchByAssoc($result)) { $rows[] = $row; }
        return $rows;
    }

    /**
     * Convert read-only query values to JSON numbers without changing the original coordinate fields.
     * @param array $row Authorized query row with numeric coordinate aliases.
     * @param array $context Visible field metadata.
     * @return array Marker and detail values.
     */
    private static function location(array $row, array $context): array
    {
        $location = BerliMapRecords::location($context['module'], $row, $context) + ['latitude' => (float)$row['map_lat'], 'longitude' => (float)$row['map_lon'], 'approx' => empty($row['spatial_street'])];
        if (isset($row['distance'])) { $location['distance'] = (float)$row['distance']; }
        return $location;
    }
}