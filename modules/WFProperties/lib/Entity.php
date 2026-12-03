<?php
/**
 * Provides the Entity component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/Validation.php';

/**
 * Adds validation, serialized duplicate checks and cache invalidation to CRM entities.
 *
 * @package WFPotsdam
 */
#[AllowDynamicProperties]
abstract class WFEntity extends CRMEntity
{
    /**
     * Stores db for this component.
     *
     * @var mixed
     */
    public $db;
    /**
     * Stores is custom module for this component.
     *
     * @var mixed
     */
    public $IsCustomModule = true;
    /**
     * Stores column fields for this component.
     *
     * @var array
     */
    public $column_fields = [];
    /**
     * Stores sortby fields for this component.
     *
     * @var array
     */
    public $sortby_fields = [];
    /**
     * Stores default order by for this component.
     *
     * @var mixed
     */
    public $default_order_by = 'wf_name';
    /**
     * Stores default sort order for this component.
     *
     * @var mixed
     */
    public $default_sort_order = 'ASC';
    /**
     * Stores list link field for this component.
     *
     * @var mixed
     */
    public $list_link_field = 'wf_name';
    /**
     * Stores def basicsearch col for this component.
     *
     * @var mixed
     */
    public $def_basicsearch_col = 'wf_name';
    /**
     * Stores required fields for this component.
     *
     * @var array
     */
    public $required_fields = ['wf_name' => 1];
    /**
     * Stores mandatory fields for this component.
     *
     * @var array
     */
    public $mandatory_fields = ['wf_name', 'assigned_user_id'];
    public $special_functions = ['set_import_assigned_user'];
    /**
     * Stores wf hashes for this component.
     *
     * @var array
     */
    private $wfHashes = [];

    /** @var bool Whether this save changes the address previously stored on the entity. */
    private $wfAddressChanged = false;

    /**
     * Initializes the component and its CRM metadata.
     */
    public function __construct()
    {
        $module = get_class($this);
        $this->table_name = WFSchema::table($module);
        $this->table_index = strtolower($module) . 'id';
        $this->customFieldTable = [$this->table_name . 'cf', $this->table_index];
        $this->tab_name = ['vtiger_crmentity', $this->table_name, $this->customFieldTable[0]];
        $this->tab_name_index = ['vtiger_crmentity' => 'crmid', $this->table_name => $this->table_index, $this->customFieldTable[0] => $this->table_index];
        $this->list_fields = $this->search_fields = ['Bezeichnung' => [substr($this->table_name, 7) => 'wf_name']];
        $this->list_fields_name = $this->search_fields_name = ['Bezeichnung' => 'wf_name'];
        $this->popup_fields = ['wf_name', 'wf_number'];
        $this->db = PearDatabase::getInstance();
        $this->column_fields = getColumnFields($module);
    }

    /**
     * Finds active duplicate records while excluding the record being edited.
     *
     * @param string $module Validated CRM module name.
     * @param array $data Field names mapped to their values.
     * @param int $exclude Current record ID excluded from the duplicate lookup.
     * @return array Result values keyed by their identifiers.
     */
    public static function duplicates(string $module, array $data, int $exclude = 0): array
    {
        $hashes = WFValidation::fingerprints($data);
        if (!$hashes) {
            return [];
        }
        $table = WFSchema::table($module);
        $id = strtolower($module) . 'id';
        $where = array_map(fn($kind) => "$table.wf_{$kind}_hash=?", array_keys($hashes));
        $db = PearDatabase::getInstance();
        $res = $db->pquery("SELECT $id FROM $table INNER JOIN vtiger_crmentity ON crmid=$id WHERE deleted=0 AND $id<>? AND (" . implode(' OR ', $where) . ')', array_merge([$exclude], array_values($hashes)));
        if (!$res) {
            throw new RuntimeException('Dublettenprüfung fehlgeschlagen.');
        }
        $ids = [];
        while ($row = $db->fetchByAssoc($res)) {
            $ids[] = (int)$row[$id];
        }
        return $ids;
    }

    /**
     * Validates final field values and serializes duplicate checks before saving through CRMEntity.
     *
     * @param mixed $module Validated CRM module name.
     * @param mixed $fileid Fileid used by this operation.
     * @return void No return value.
     */
    public function saveentity($module, $fileid = '')
    {
        // This runs AFTER all beforesave handlers, also for native imports and web services.
        $this->column_fields = WFValidation::validate($module, $this->column_fields);
        require_once __DIR__ . '/Access.php';
        foreach (WFSchema::fields($module) as $name => $spec) {
            $value = $this->column_fields[$name] ?? '';
            if ($spec[1] === 10 && $value) {
                $result = $this->db->pquery('SELECT setype FROM vtiger_crmentity WHERE crmid=? AND deleted=0', [(int)$value]);
                $type = $result ? $this->db->query_result($result, 0, 'setype') : '';
                if (!in_array($type, $spec[4]['modules'], true)) {
                    throw new InvalidArgumentException($spec[0] . ': falscher oder gelöschter Datensatz.');
                }
                WFAccess::record($type, $value);
            }
        }
        $lockName = 'wfpotsdam:' . $module;
        $lock = $this->db->pquery('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);
        if (!$lock || (int)$this->db->query_result($lock, 0, 'acquired') !== 1) {
            throw new RuntimeException('Speichern derzeit belegt. Bitte erneut versuchen.');
        }
        try {
            if (in_array($module, ['WFProperties', 'WFEstates'], true)) {
                $this->wfAddressChanged = false;
                if ($this->id) {
                    $previous = $this->db->pquery('SELECT ' . implode(',', WFSchema::ADDRESS_FIELDS) . " FROM {$this->table_name} WHERE {$this->table_index}=?", [$this->id]);
                    if (!$previous) { throw new RuntimeException('Bisherige Objektadresse konnte nicht gelesen werden.'); }
                    if ($this->db->num_rows($previous)) {
                        $this->wfAddressChanged = self::addressChanged($this->db->fetchByAssoc($previous, -1, false), $this->column_fields);
                    }
                }
                if (self::duplicates($module, $this->column_fields, (int)$this->id)) {
                    throw new InvalidArgumentException('Dublettenverdacht: Objektkennung, Gemarkung/Flur/Flurstück oder Bezeichnung mit vollständiger Adresse bereits vorhanden.');
                }
                $this->wfHashes = WFValidation::fingerprints($this->column_fields);
            }
            parent::saveentity($module, $fileid);
        } finally {
            $this->db->pquery('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    /**
     * Updates duplicate indexes and invalidates obsolete address coordinates within the entity save.
     *
     * @param mixed $module Validated CRM module name.
     * @return void No return value.
     */
    public function save_module($module)
    {
        if (in_array($module, ['WFProperties', 'WFEstates'], true)) {
            $this->db->pquery("UPDATE {$this->table_name} SET wf_external_hash=?,wf_parcel_hash=?,wf_address_hash=? WHERE {$this->table_index}=?",
                [$this->wfHashes['external'] ?? null, $this->wfHashes['parcel'] ?? null, $this->wfHashes['address'] ?? null, $this->id]);
            // Compare the old entity address, since approximate cache entries do not retain the street.
            if ($this->wfAddressChanged) {
                $this->db->pquery("UPDATE {$this->table_name} SET wf_latitude='',wf_longitude='',wf_geostatus='Adresse geändert – neu ermitteln',wf_geocoded_at='' WHERE {$this->table_index}=?", [$this->id]);
                $this->db->pquery('DELETE FROM berli_map WHERE mapid=?', [$this->id]);
            }
        }
    }

    /**
     * Detect an address change independently of the cache's precision or stored street.
     *
     * @param array $previous Previously persisted entity values.
     * @param array $current Final address values being saved.
     * @return bool Whether cached coordinates must be discarded.
     */
    public static function addressChanged(array $previous, array $current): bool
    {
        foreach (WFSchema::ADDRESS_FIELDS as $field) {
            if ((string)($previous[$field] ?? '') !== (string)($current[$field] ?? '')) { return true; }
        }
        return false;
    }
}
