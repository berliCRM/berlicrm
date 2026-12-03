<?php
/**
 * Provides the Schema component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

/** Metadata shared by installation, validation and spreadsheet exchange. */
final class WFSchema
{
    /** @var string Shared vtiger_tab.parent value for the four property modules. */
    public const PARENT = 'WFPotsdam';
    /**
     * Stores version for this component.
     *
     * @var mixed
     */
    public const VERSION = '1.0.12';

    /** @var string[] Derived Google/berlimap fields; maintained by the geocoder, never imported. */
    public const GEO_FIELDS = ['wf_latitude', 'wf_longitude', 'wf_geostatus', 'wf_geocoded_at'];

    /** @var string[] Address values whose changes invalidate even an approximate cached position. */
    public const ADDRESS_FIELDS = ['wf_street', 'wf_zip', 'wf_city', 'wf_state', 'wf_country'];

    /**
     * Returns the four CRM entity module definitions.
     *
     * @return array Result values keyed by their identifiers.
     */
    public static function modules(): array
    {
        return [
            'WFProperties' => ['label' => 'Immobilienobjekte', 'single' => 'Immobilienobjekt', 'prefix' => 'OBJ', 'list' => ['wf_name', 'wf_kind', 'wf_category', 'wf_city', 'wf_area', 'wf_availability']],
            'WFEstates' => ['label' => 'Gewerbegebiete', 'single' => 'Gewerbegebiet', 'prefix' => 'GEB', 'list' => ['wf_name', 'wf_city', 'wf_area', 'wf_available_area']],
            'WFTemplates' => ['label' => 'Exposé-Vorlagen', 'single' => 'Exposé-Vorlage', 'prefix' => 'VOR', 'list' => ['wf_name', 'wf_template_active']],
            'WFExposes' => ['label' => 'Exposés', 'single' => 'Exposé', 'prefix' => 'EXP', 'list' => ['wf_name', 'wf_property', 'wf_template', 'wf_expose_status', 'modifiedtime']],
        ];
    }

    /**
     * Validates a module name and returns its fixed entity table.
     *
     * @param string $module Validated CRM module name.
     * @return string Resulting text or file location.
     */
    public static function table(string $module): string
    {
        if (!isset(self::modules()[$module])) {
            throw new InvalidArgumentException('Unbekanntes WF-Modul.');
        }
        return 'vtiger_' . strtolower($module);
    }

    /**
     * Returns module field definitions or the fields accessible to the current user.
     *
     * @param string $module Validated CRM module name.
     * @return array Result values keyed by their identifiers.
     */
    public static function fields(string $module): array
    {
        self::table($module);
        // [label, UI type, SQL type, validation, optional options]
        $fields = [
            'wf_name' => ['Bezeichnung', 2, 'VARCHAR(200)', 'V~M'],
            'wf_number' => ['Nummer', 4, 'VARCHAR(100)', 'V~O'],
            'assigned_user_id' => ['Assigned To', 53, null, 'V~M'],
            'createdtime' => ['Created Time', 70, null, 'DT~O'],
            'modifiedtime' => ['Modified Time', 70, null, 'DT~O'],
            'description' => ['Description', 19, null, 'V~O'],
        ];
        if (in_array($module, ['WFProperties', 'WFEstates'], true)) {
            $fields += [
                'wf_external_id' => ['Externe Objektkennung', 1, 'VARCHAR(200)', 'V~O'],
                'wf_street' => ['Straße und Hausnummer', 1, 'VARCHAR(200)', 'V~O'],
                'wf_zip' => ['Postleitzahl', 1, 'VARCHAR(20)', 'V~O'],
                'wf_city' => ['Ort', 1, 'VARCHAR(200)', 'V~O'],
                'wf_state' => ['Bundesland', 1, 'VARCHAR(200)', 'V~O'],
                'wf_country' => ['Land', 1, 'VARCHAR(200)', 'V~O', ['default' => 'Deutschland']],
                'wf_district' => ['Gemarkung', 1, 'VARCHAR(200)', 'V~O'],
                'wf_plot' => ['Flur', 1, 'VARCHAR(100)', 'V~O'],
                'wf_parcel' => ['Flurstück', 1, 'VARCHAR(200)', 'V~O'],
                'wf_area' => ['Fläche (m²)', 7, 'DECIMAL(18,2)', 'N~O'],
                'wf_transport' => ['Verkehrsanbindung', 19, 'TEXT', 'V~O'],
                'wf_archikart_id' => ['Archikart-Kennung', 1, 'VARCHAR(200)', 'V~O', ['block' => 'LBL_WF_SPECIALIST_SYSTEMS']],
                'wf_arcgis_id' => ['ArcGIS-Kennung', 1, 'VARCHAR(200)', 'V~O', ['block' => 'LBL_WF_SPECIALIST_SYSTEMS']],
                'wf_body' => ['Formatierte Beschreibung', 19, 'MEDIUMTEXT', 'V~O', ['rich' => true]],
                'wf_latitude' => ['Breitengrad', 1, 'VARCHAR(32)', 'V~O', ['readonly' => true, 'block' => 'LBL_WF_GEODATA']],
                'wf_longitude' => ['Längengrad', 1, 'VARCHAR(32)', 'V~O', ['readonly' => true, 'block' => 'LBL_WF_GEODATA']],
                'wf_geostatus' => ['Geodatenstatus', 1, 'VARCHAR(200)', 'V~O', ['readonly' => true, 'block' => 'LBL_WF_GEODATA']],
                'wf_geocoded_at' => ['Geodaten geprüft (UTC)', 1, 'VARCHAR(32)', 'V~O', ['readonly' => true, 'block' => 'LBL_WF_GEODATA']],
            ];
        }
        if ($module === 'WFProperties') {
            $fields += [
                'wf_kind' => ['Objektart', 15, 'VARCHAR(200)', 'V~M', ['values' => ['Gewerbefläche', 'Objektangebot']]],
                'wf_category' => ['Kategorie', 15, 'VARCHAR(200)', 'V~O', ['values' => ['Grundstück', 'Büro', 'Halle', 'Einzelhandel', 'Sonstiges']]],
                'wf_estate' => ['Gewerbegebiet', 10, 'INT', 'V~O', ['modules' => ['WFEstates']]],
                'wf_owner' => ['Eigentümer', 10, 'INT', 'V~O', ['modules' => ['Accounts', 'Contacts']]],
                'wf_availability' => ['Verfügbarkeit', 15, 'VARCHAR(200)', 'V~M', ['values' => ['Verfügbar', 'Reserviert', 'Vermittelt', 'Inaktiv']]],
                'wf_available_from' => ['Verfügbar ab', 5, 'DATE', 'D~O'],
                'wf_fnp' => ['Nutzung laut FNP', 15, 'VARCHAR(200)', 'V~O', ['values' => ['GE', 'GI', 'M', 'SO', 'Sonstige']]],
                'wf_bplan' => ['Nutzung laut B-Plan', 15, 'VARCHAR(200)', 'V~O', ['values' => ['GE', 'GI', 'M', 'SO', 'Sonstige']]],
                'wf_plan_name' => ['B-Plan / Planbezeichnung', 1, 'VARCHAR(200)', 'V~O'],
                'wf_price' => ['Angebotspreis (EUR)', 7, 'DECIMAL(18,2)', 'N~O'],
                'wf_marketing' => ['Vermarktungsart', 15, 'VARCHAR(200)', 'V~O', ['values' => ['Kauf', 'Miete', 'Pacht', 'Erbbaurecht']]],
                'wf_placed_on' => ['Vermittelt am', 5, 'DATE', 'D~O'],
                'wf_placed_area' => ['Vermittelte Fläche (m²)', 7, 'DECIMAL(18,2)', 'N~O'],
            ];
        } elseif ($module === 'WFEstates') {
            $fields += ['wf_available_area' => ['Verfügbare Fläche (m²)', 7, 'DECIMAL(18,2)', 'N~O']];
        } elseif ($module === 'WFTemplates') {
            $fields += [
                'wf_template_active' => ['Vorlage aktiv', 56, 'INT(1)', 'C~O', ['default' => '1']],
                'wf_body' => ['Vorlagentext', 19, 'MEDIUMTEXT', 'V~M', ['rich' => true]],
            ];
        } elseif ($module === 'WFExposes') {
            $fields += [
                'wf_property' => ['Immobilienobjekt', 10, 'INT', 'V~M', ['modules' => ['WFProperties']]],
                'wf_template' => ['Exposé-Vorlage', 10, 'INT', 'V~M', ['modules' => ['WFTemplates']]],
                'wf_recipient' => ['Empfänger', 10, 'INT', 'V~O', ['modules' => ['Accounts', 'Contacts']]],
                'wf_expose_status' => ['Exposé-Status', 15, 'VARCHAR(200)', 'V~M', ['values' => ['Entwurf', 'Freigegeben', 'Versendet', 'Archiviert']]],
                'wf_body' => ['Exposé-Zusatztext', 19, 'MEDIUMTEXT', 'V~O', ['rich' => true]],
            ];
        }
        return $fields;
    }

    /**
     * Builds the initial editable exposé template with safe field placeholders.
     *
     * @return string Resulting text or file location.
     */
    public static function defaultTemplate(): string
    {
        return '<h1>{{object.wf_name}}</h1><p>Objekt: {{object.wf_number}}</p>'
            . '<p>{{object.wf_street}}<br>{{object.wf_zip}} {{object.wf_city}}</p>'
            . '<p>Kategorie: {{object.wf_category}} · Fläche: {{object.wf_area}} m²</p>'
            . '<p>Verfügbarkeit: {{object.wf_availability}}</p>'
            . '<p>FNP: {{object.wf_fnp}} · B-Plan: {{object.wf_bplan}}</p>'
            . '<h2>Beschreibung</h2>{{object.wf_body}}'
            . '<h2>Verkehrsanbindung</h2><p>{{object.wf_transport}}</p>{{expose.wf_body}}';
    }
}
