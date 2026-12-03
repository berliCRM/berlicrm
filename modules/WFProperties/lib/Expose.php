<?php
/**
 * Provides the Expose component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/Access.php';
require_once __DIR__ . '/RichText.php';
require_once __DIR__ . '/Schema.php';

/**
 * Renders exposés from authorized templates, property fields and exposé data.
 *
 * @package WFPotsdam
 */
final class WFExpose
{
    /**
     * Replaces exposé placeholders with escaped values and sanitized formatted descriptions.
     *
     * @param string $template Template text or template-export flag.
     * @param array $object Authorized property field values.
     * @param array $expose Authorized exposé field values.
     * @return string Resulting text or file location.
     */
    public static function render(string $template, array $object, array $expose): string
    {
        $safe = WFRichText::clean($template);
        $html = preg_replace_callback('/\{\{\s*(object|expose)\.([a-zA-Z0-9_]+)\s*\}\}/', static function ($m) use ($object, $expose) {
            $data = $m[1] === 'object' ? $object : $expose;
            $value = (string)($data[$m[2]] ?? '');
            return $m[2] === 'wf_body' ? WFRichText::clean($value) : nl2br(WFRichText::escape($value));
        }, $safe);
        if (preg_match('/\{\{[^{}]*\}\}/', $html)) {
            throw new InvalidArgumentException('Unbekannter Vorlagenplatzhalter. object.Feldname oder expose.Feldname verwenden.');
        }
        return WFRichText::clean($html);
    }

    /**
     * Loads authorized data for an exposé or placement report.
     *
     * @param int $id CRM record identifier.
     * @return array Result values keyed by their identifiers.
     */
    public static function load(int $id): array
    {
        $expose = WFAccess::record('WFExposes', $id);
        WFAccess::requireFields('WFExposes', ['wf_property', 'wf_template']);
        $object = WFAccess::record('WFProperties', $expose->get('wf_property'));
        $template = WFAccess::record('WFTemplates', $expose->get('wf_template'));
        WFAccess::requireFields('WFTemplates', ['wf_body', 'wf_template_active']);
        if (!$template->get('wf_template_active')) {
            throw new AppException('Die Exposé-Vorlage ist deaktiviert.');
        }
        $values = [];
        foreach (['object' => $object, 'expose' => $expose] as $kind => $record) {
            $allowed = WFAccess::fields($record->getModuleName());
            $values[$kind] = [];
            foreach ($allowed as $name => $field) {
                $value = $record->get($name);
                // Never expose labels of reference records without their own permission check.
                if ($field->isReferenceField() && $value) {
                    $value = '';
                } elseif ($name !== 'wf_body') {
                    $value = html_entity_decode(strip_tags((string)$field->getDisplayValue($value, $record->getId(), $record)), ENT_QUOTES, 'UTF-8');
                }
                $values[$kind][$name] = $value;
            }
        }
        $html = self::render((string)$template->get('wf_body'), $values['object'], $values['expose']);
        return ['html' => $html, 'record' => $expose, 'object_id' => $object->getId(), 'template_id' => $template->getId()];
    }
}
