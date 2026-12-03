<?php
/**
 * Provides the Links component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/RichText.php';

/**
 * Validates and expands configurable read-only links to specialist applications.
 *
 * @package WFPotsdam
 */
final class WFLinks
{
    /**
     * Stores tokens for this component.
     *
     * @var array
     */
    public const TOKENS = ['recordid', 'address', 'wf_external_id', 'wf_street', 'wf_zip', 'wf_city', 'wf_state', 'wf_country', 'wf_district', 'wf_plot', 'wf_parcel', 'wf_archikart_id', 'wf_arcgis_id'];

    /**
     * Handles validate for the WFPotsdam extension.
     *
     * @param string $url Url used by this operation.
     * @return void No return value.
     */
    public static function validate(string $url): void
    {
        if ($url === '') {
            return;
        }
        if (strlen($url) > 4000 || preg_match('/[\x00-\x20]/', $url)) {
            throw new InvalidArgumentException('URL enthält Leer- oder Steuerzeichen.');
        }
        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || str_contains($parts['host'], '{') || str_contains($parts['host'], '}')) {
            throw new InvalidArgumentException('Vollständige HTTP(S)-URL ohne Zugangsdaten erwartet. Platzhalter nur in Pfad, Abfrage und Fragment verwenden.');
        }
        preg_match_all('/\{([^{}]+)\}/', $url, $matches);
        if (array_diff($matches[1], self::TOKENS) || preg_match('/[{}]/', preg_replace('/\{[^{}]+\}/', '', $url))) {
            throw new InvalidArgumentException('Unbekannter URL-Platzhalter.');
        }
    }

    /**
     * Expands known URL placeholders with encoded authorized values, rejecting missing values.
     *
     * @param string $template Template text or template-export flag.
     * @param array $data Field names mapped to their values.
     * @param int $id CRM record identifier.
     * @return ?string Result of the operation.
     */
    public static function expand(string $template, array $data, int $id): ?string
    {
        self::validate($template);
        if ($template === '') {
            return null;
        }
        $data['recordid'] = (string)$id;
        $data['address'] = trim(implode(' ', [$data['wf_street'] ?? '', $data['wf_zip'] ?? '', $data['wf_city'] ?? '', $data['wf_country'] ?? '']));
        $missing = false;
        $url = preg_replace_callback('/\{([^{}]+)\}/', static function ($match) use ($data, &$missing) {
            $value = trim((string)($data[$match[1]] ?? ''));
            if ($value === '') {
                $missing = true;
            }
            return rawurlencode($value);
        }, $template);
        return $missing ? null : $url;
    }

    /**
     * Reads the configured Archikart and ArcGIS link templates.
     *
     * @return array Result values keyed by their identifiers.
     */
    public static function settings(): array
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery('SELECT setting_key, setting_value FROM wf_settings', []);
        $settings = ['archikart_url' => '', 'arcgis_url' => ''];
        while ($row = $db->fetchByAssoc($result)) {
            if (array_key_exists($row['setting_key'], $settings)) {
                $settings[$row['setting_key']] = html_entity_decode($row['setting_value'], ENT_QUOTES, 'UTF-8');
            }
        }
        return $settings;
    }
}
