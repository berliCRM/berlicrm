<?php
/**
 * Provides the Statistics component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/Access.php';
require_once __DIR__ . '/Validation.php';

/**
 * Groups authorized successful placements by year and selected dimension.
 *
 * @package WFPotsdam
 */
final class WFStatistics
{
    /**
     * Aggregates successful placements by calendar year and selected grouping dimension.
     *
     * @param array $records Authorized placement records.
     * @param int $year Calendar year, or zero to include all years.
     * @param string $dimension Allowed grouping field.
     * @return array Result values keyed by their identifiers.
     */
    public static function aggregate(array $records, int $year, string $dimension): array
    {
        $groups = [];
        foreach ($records as $record) {
            if (($record['wf_availability'] ?? '') !== 'Vermittelt' || !WFValidation::validDate((string)($record['wf_placed_on'] ?? ''))
                || ($year && (int)substr($record['wf_placed_on'], 0, 4) !== $year)) { continue; }
            $key = substr($record['wf_placed_on'], 0, 4) . "\x1f" . ($record[$dimension] ?? '');
            if (!isset($groups[$key])) { $groups[$key] = ['year' => substr($record['wf_placed_on'], 0, 4), 'group' => $record[$dimension] ?? '', 'count' => 0, 'area' => 0.0]; }
            ++$groups[$key]['count'];
            $groups[$key]['area'] += (float)($record['wf_placed_area'] ?? 0);
        }
        ksort($groups);
        return array_values($groups);
    }

    /**
     * Loads authorized data for an exposé or placement report.
     *
     * @param int $year Calendar year, or zero to include all years.
     * @param string $dimension Allowed grouping field.
     * @return array Result values keyed by their identifiers.
     */
    public static function load(int $year, string $dimension): array
    {
        if (!in_array($dimension, ['wf_category', 'wf_estate', 'wf_city'], true) || $year < 0 || $year > 9999) { throw new AppException('Ungültiger Statistikfilter.'); }
        WFAccess::module('WFProperties');
        WFAccess::requireFields('WFProperties', ['wf_availability', 'wf_placed_on', 'wf_placed_area', $dimension]);
        $records = [];
        foreach (WFAccess::ids('WFProperties') as $id) {
            $record = WFAccess::record('WFProperties', $id);
            $data = WFAccess::data($record);
            if ($dimension === 'wf_estate' && !empty($data['wf_estate'])) {
                try {
                    WFAccess::requireFields('WFEstates', ['wf_name']);
                    $estate = WFAccess::record('WFEstates', $data['wf_estate']);
                    $data['wf_estate'] = html_entity_decode($estate->get('wf_name'), ENT_QUOTES, 'UTF-8') . ' (#' . $estate->getId() . ')';
                } catch (Exception $e) { $data['wf_estate'] = 'Nicht zugängliches Gewerbegebiet'; }
            }
            $records[] = $data;
        }
        return self::aggregate($records, $year, $dimension);
    }
}
