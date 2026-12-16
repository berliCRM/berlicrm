<?php
/**
 * Shared, module-wide Kanban configuration. Reading never changes the schema.
 * @package berliCRM.Kanban
 */
class Vtiger_KanbanConfig_Model {
    const MAX_FIELDS = 7;
    /** @var PearDatabase Configuration database connection. */
    private $db;
    /** @var bool|null Cached schema availability for this model instance. */
    private $available;

    /** @param PearDatabase|null $db Connection, or the current CRM connection. */
    public function __construct($db = null) { $this->db = $db ?: PearDatabase::getInstance(); }

    /** @return bool Whether both required tables exist; does not create tables. */
    public function isInstalled() {
        if ($this->available === null) {
            $tables = $this->db->get_tables();
            $this->available = in_array('vtiger_kanban_config', $tables, true) && in_array('vtiger_kanban_fields', $tables, true);
        }
        return $this->available;
    }

    /**
     * Discover only deployed, explicitly supported board adapters.
     * @param mixed $module Untrusted module name.
     * @return bool Whether a concrete shared Kanban adapter is deployed.
     */
    public static function supports($module) {
        if (!is_string($module) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/D', $module)) { return false; }
        $file = dirname(__DIR__, 2).'/'.$module.'/models/Kanban.php';
        if (!is_file($file)) { return false; }
        require_once __DIR__.'/Kanban.php';
        require_once $file;
        return is_subclass_of($module.'_Kanban_Model', 'Vtiger_Kanban_Model') && (new ReflectionClass($module.'_Kanban_Model'))->isInstantiable();
    }

    /**
     * Read original adapter defaults without constructing a user-specific board.
     * @param string $module Supported module name.
     * @return array{group:string,scope:string,sort_field:string,sort_direction:string,fields:array} Factory configuration.
     * @throws AppException When the module has no shared Kanban adapter.
     */
    public static function factory($module) {
        if (!self::supports($module)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $properties = (new ReflectionClass($module.'_Kanban_Model'))->getDefaultProperties();
        $fields = array_values(array_unique(array_merge(array($properties['titleField'], 'assigned_user_id'), $properties['cardFields'])));
        return array('group' => 'stage', 'scope' => 'open', 'sort_field' => '@module', 'sort_direction' => 'ASC',
            'fields' => array_slice($fields, 0, self::MAX_FIELDS));
    }

    /**
     * Load the module's persisted configuration in display order.
     * @param string $module CRM module name.
     * @return array|null Configuration, or null before installation/initial setup.
     * @throws AppException When a configuration query fails.
     */
    public function load($module) {
        if (!$this->isInstalled()) { return null; }
        $result = $this->run('SELECT group_by,scope,sort_field,sort_direction FROM vtiger_kanban_config WHERE module_name=?', array($module));
        if (!$this->db->num_rows($result)) { return null; }
        $config = array('group' => $this->db->query_result($result, 0, 'group_by'),
            'scope' => $this->db->query_result($result, 0, 'scope'), 'sort_field' => $this->db->query_result($result, 0, 'sort_field'),
            'sort_direction' => $this->db->query_result($result, 0, 'sort_direction'), 'fields' => array());
        $result = $this->run('SELECT field_name FROM vtiger_kanban_fields WHERE module_name=? ORDER BY sequence', array($module));
        while ($row = $this->db->fetchByAssoc($result, -1, false)) { $config['fields'][] = $row['field_name']; }
        return $config;
    }

    /**
     * Validate all fields/options and atomically replace a module's configuration.
     * The caller must enforce administrator access, POST and CSRF validation.
     * @param string $module Module belonging to the supplied board.
     * @param mixed $config Submitted settings with ordered field names.
     * @param Vtiger_Kanban_Model $board Board providing eligible fields and options.
     * @return void
     * @throws AppException On missing schema, invalid settings or failed queries.
     * @throws Throwable On a database failure; the transaction is rolled back.
     */
    public function save($module, $config, Vtiger_Kanban_Model $board) {
        if (!$this->isInstalled()) { throw new AppException('LBL_KANBAN_SCHEMA_REQUIRED'); }
        $options = $board->getSettingsOptions();
        if (!is_array($config) || !isset($config['fields']) || !is_array($config['fields'])
            || count($config['fields']) > self::MAX_FIELDS || count($config['fields']) < 2) { throw new AppException('LBL_KANBAN_INVALID_CONFIG'); }
        foreach (array('group' => $options['groups'], 'scope' => $options['scopes'], 'sort_field' => $options['sortFields'],
            'sort_direction' => array('ASC' => 'ASC', 'DESC' => 'DESC')) as $key => $allowed) {
            if (!isset($config[$key]) || !is_string($config[$key]) || !array_key_exists($config[$key], $allowed)) { throw new AppException('LBL_KANBAN_INVALID_CONFIG'); }
        }
        $seen = array();
        foreach ($config['fields'] as $name) {
            if (!is_string($name) || !isset($options['fields'][$name]) || isset($seen[$name])) { throw new AppException('LBL_KANBAN_INVALID_CONFIG'); }
            $seen[$name] = true;
        }
        foreach ($options['required'] as $name) {
            if (!isset($seen[$name])) { throw new AppException('LBL_KANBAN_INVALID_CONFIG'); }
        }
        $this->db->startTransaction();
        try {
            // Serialize administrators saving the same module. All supported modules have this row.
            $lock = $this->run('SELECT tabid FROM vtiger_tab WHERE name=? FOR UPDATE', array($module));
            if (!$this->db->num_rows($lock)) { throw new AppException('LBL_PERMISSION_DENIED'); }
            $this->run('DELETE FROM vtiger_kanban_fields WHERE module_name=?', array($module));
            $this->run('DELETE FROM vtiger_kanban_config WHERE module_name=?', array($module));
            $this->run('INSERT INTO vtiger_kanban_config (module_name,group_by,scope,sort_field,sort_direction) VALUES (?,?,?,?,?)',
                array($module, $config['group'], $config['scope'], $config['sort_field'], $config['sort_direction']));
            foreach (array_values($config['fields']) as $index => $name) {
                $this->run('INSERT INTO vtiger_kanban_fields (module_name,field_name,sequence) VALUES (?,?,?)', array($module, $name, $index));
            }
            if ($this->db->hasFailedTransaction()) { throw new AppException('LBL_KANBAN_SAVE_ERROR'); }
            $this->db->completeTransaction();
        } catch (Throwable $error) {
            $this->db->database->FailTrans(); $this->db->completeTransaction(); throw $error;
        }
    }

    /**
     * Execute a bound configuration query, rejecting silent database failures.
     * @param string $sql Prepared query text.
     * @param array $params Positional parameter values.
     * @return mixed CRM database result handle.
     * @throws AppException When the database returns no result handle.
     */
    private function run($sql, $params) {
        $result = $this->db->pquery($sql, $params);
        if (!$result) { throw new AppException('LBL_KANBAN_SAVE_ERROR'); }
        return $result;
    }
}
