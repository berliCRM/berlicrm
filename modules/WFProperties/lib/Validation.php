<?php
/**
 * Provides the Validation component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/RichText.php';

/**
 * Validates entity data and derives normalized duplicate fingerprints.
 *
 * @package WFPotsdam
 */
final class WFValidation
{
    /**
     * Normalizes spelling, case and whitespace for duplicate comparison.
     *
     * @param mixed $value Value used by this operation.
     * @return string Resulting text or file location.
     */
    public static function normalize($value): string
    {
        $value = mb_strtolower(trim((string)$value), 'UTF-8');
        $value = strtr($value, ['ß' => 'ss', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue']);
        return preg_replace('/\s+/u', ' ', $value);
    }

    /**
     * Derives independent external-ID, cadastral and full-address duplicate keys.
     *
     * @param array $data Field names mapped to their values.
     * @return array Result values keyed by their identifiers.
     */
    public static function fingerprints(array $data): array
    {
        $keys = [];
        $groups = [
            'external' => ['wf_external_id'],
            'parcel' => ['wf_district', 'wf_plot', 'wf_parcel'],
            'address' => ['wf_name', 'wf_street', 'wf_zip', 'wf_city'],
        ];
        foreach ($groups as $kind => $fields) {
            $values = array_map(fn($field) => self::normalize($data[$field] ?? ''), $fields);
            if (!in_array('', $values, true)) {
                $keys[$kind] = hash('sha256', json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            }
        }
        return $keys;
    }

    /**
     * Handles validate for the WFPotsdam extension.
     *
     * @param string $module Validated CRM module name.
     * @param array $data Field names mapped to their values.
     * @param bool $databaseDates Whether dates and numbers already use canonical import/database formats.
     * @return array Result values keyed by their identifiers.
     */
    public static function validate(string $module, array $data, bool $databaseDates = false): array
    {
        foreach (WFSchema::fields($module) as $name => $spec) {
            if ($name === 'wf_number' || in_array($name, ['createdtime', 'modifiedtime', 'description'], true) || !empty($spec[4]['readonly'])) {
                continue;
            }
            $value = $data[$name] ?? '';
            if (is_array($value) || is_object($value)) {
                throw new InvalidArgumentException($spec[0] . ': ungültiger Wert.');
            }
            if (str_contains($spec[3], '~M') && trim((string)$value) === '') {
                throw new InvalidArgumentException($spec[0] . ' ist erforderlich.');
            }
            if ($spec[1] === 7 && $value !== '' && $value !== null) {
                // Native editors use the user's decimal separator; spreadsheets are canonical.
                $number = $databaseDates ? $value : CurrencyField::convertToDBFormat($value, null, true);
                if (!is_numeric($number) || !is_finite((float)$number) || (float)$number < 0 || (float)$number >= 1e16) {
                    throw new InvalidArgumentException($spec[0] . ': positive Zahl oder 0 erwartet.');
                }
            }
            if ($spec[1] === 10 && $value !== '' && $value !== null && $value !== 0 && $value !== '0') {
                if (!ctype_digit((string)$value) || (int)$value <= 0) {
                    throw new InvalidArgumentException($spec[0] . ': CRM-Datensatz-ID erwartet.');
                }
            }
            if (preg_match('/VARCHAR\((\d+)\)/', (string)$spec[2], $m) && mb_strlen((string)$value, 'UTF-8') > (int)$m[1]) {
                throw new InvalidArgumentException($spec[0] . ': maximal ' . $m[1] . ' Zeichen.');
            }
            if (!empty($spec[4]['rich'])) {
                $data[$name] = WFRichText::clean((string)$value);
            }
            if ($spec[1] === 5 && $value !== '' && $value !== null) {
                $date = $databaseDates ? (string)$value : DateTimeField::convertToDBFormat((string)$value);
                if (!self::validDate($date)) {
                    throw new InvalidArgumentException($spec[0] . ': ungültiges Datum.');
                }
            }
        }
        if ($module === 'WFProperties' && ($data['wf_availability'] ?? '') === 'Vermittelt') {
            if (empty($data['wf_placed_on']) || !isset($data['wf_placed_area']) || $data['wf_placed_area'] === '') {
                throw new InvalidArgumentException('Bei vermittelten Objekten sind Vermittlungsdatum und vermittelte Fläche erforderlich.');
            }
        }
        return $data;
    }

    /**
     * Checks a strict ISO date including calendar validity.
     *
     * @param string $value Value used by this operation.
     * @return bool Whether the requested condition is satisfied.
     */
    public static function validDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }
}
