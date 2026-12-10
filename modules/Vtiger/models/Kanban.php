<?php
/** Shared permission checks, metadata, pagination and audited Kanban mutations. */
abstract class Vtiger_Kanban_Model {
    const PAGE_SIZE = 25;
    protected $moduleName;
    protected $titleField;
    protected $statusField;
    protected $table;
    protected $idColumn;
    protected $closedStages = array();
    protected $scopeStages = array();
    protected $cardFields = array();
    protected $ownerMovesEnabled = false;
    protected $ownerValues;
    protected $module, $fields, $views, $tracking;

    /** @return array Accessible user and group IDs mapped to assignment labels. */
    public function getOwners() {
        if (!$this->canView('assigned_user_id')) { return array(); }
        if ($this->ownerValues === null) {
            $user = Users_Record_Model::getCurrentUserModel();
            $this->ownerValues = array_map(array(__CLASS__, 'text'),
                (array)$user->getAccessibleUsersForModule($this->moduleName) + (array)$user->getAccessibleGroupForModule($this->moduleName));
        }
        return $this->ownerValues;
    }

    /** @return bool Whether this module allows audited owner changes for the current user. */
    public function canAssignOwner() {
        return $this->ownerMovesEnabled && $this->canView('assigned_user_id') && $this->fields['assigned_user_id']->isEditable()
            && $this->trackingEnabled() && Users_Privileges_Model::isPermitted($this->moduleName, 'EditView') && !empty($this->getOwners());
    }

    /** @param array $card Card. @param int|string $id Related record ID. @return array Card with permitted label. */
    protected function addRelatedName($card, $id) {
        $id = (int)$id;
        $module = getSalesEntityType($id);
        if (in_array($module, array('Accounts', 'Contacts'), true) && Users_Privileges_Model::isPermitted($module, 'DetailView', $id)) {
            $names = getEntityName($module, array($id));
            $card['related'] = self::text($names[$id] ?? '');
        }
        return $card;
    }

    /** @return array Additional move fields. */
    protected function getMoveFields() { return array(); }
    /** @return array SQL aggregate expressions keyed by metric. */
    protected function getAggregates() { return array(); }
    /** @param string $key Metric. @param mixed $value Value. @return mixed Public value. */
    protected function formatMetric($key, $value) { return $value; }
    /** @param array $row Database row. @param array $card Public card. @return array Decorated card. */
    protected function decorateCard($row, $card) { return $card; }
    /** @param array $state Filters. @return array Additional module-specific SQL select expressions. */
    protected function getExtraSelect($state) { return array(); }
    /** @param string $fieldName Move field. @return array Allowed destination values. */
    protected function getMoveValues($fieldName) {
        return $this->ownerMovesEnabled && $fieldName === 'assigned_user_id' ? $this->getOwners() : (array)$this->fields[$fieldName]->getPicklistValues();
    }
    /** @param Vtiger_Request $request Move request. @return array Module-specific validated context. */
    protected function getMoveContext(Vtiger_Request $request) { return array(); }
    /** @param string $fieldName Changed field. @param mixed $value Stored value. @return string Canonical comparison value. */
    protected function normalizeMoveValue($fieldName, $value) { return self::text($value); }
    /** @param string $fieldName Changed field. @param mixed $value Canonical value. @return mixed CRM input value. */
    protected function getMoveInput($fieldName, $value) { return $value; }
    /** @param Vtiger_Record_Model $record Locked record. @param string $fieldName Move field. @param string $target Destination. @param array $context Extra context. @return array Canonical changes. */
    protected function getMoveChanges($record, $fieldName, $target, $context) {
        return $this->normalizeMoveValue($fieldName, $record->get($fieldName)) === $target ? array() : array($fieldName => $target);
    }
    /** @param int $id Saved record ID. @param array $changes Canonical changes. @return void */
    protected function verifyMoveChanges($id, $changes) {}

    /** @param Vtiger_Request $request Validated request. @return array Saved assignment. */
    public function moveRequest(Vtiger_Request $request) {
        $target = $request->get('target'); $expected = $request->get('expected');
        return $this->move($request->get('record'), $request->get('field'),
            is_scalar($target) && !is_bool($target) ? (string)$target : $target,
            is_scalar($expected) && !is_bool($expected) ? (string)$expected : $expected, $this->getMoveContext($request));
    }
    /** @param array $state Filters. @return string Stable SQL sort. */
    abstract protected function getSort($state);
    /** @param array $state Filters. @return array SQL scope and parameters. */
    abstract protected function getScope($state);
    /** @param Vtiger_Request $request Request. @return array Validated state. */
    abstract public function getState(Vtiger_Request $request);
    /** @return array Client configuration. */
    abstract public function getMetadata();

    /**
     * Intersect board queries with sharing and saved-view rules, deduplicating joins.
     * @param array $state Validated filters.
     * @return string SQL joins with accessible IDs.
     */
    protected function getBaseScope($state) {
        global $current_user;
        $generator = new QueryGenerator($this->moduleName, $current_user);
        if ((int)$state['viewname']) { $generator->initForCustomViewById((int)$state['viewname']); }
        $generator->setFields(array('id'));
        $idsQuery = $generator->getQuery();
        return ' FROM '.$this->table.' p INNER JOIN vtiger_crmentity e ON e.crmid=p.'.$this->idColumn
            .' INNER JOIN (SELECT DISTINCT visible.'.$this->idColumn.' FROM ('.$idsQuery.') visible) allowed ON allowed.'.$this->idColumn.'=p.'.$this->idColumn;
    }

    /**
     * Aggregate all matches and load one page per configured or legacy lane.
     * @param array $state Validated filters.
     * @return array Columns, unpaged totals and applied filters.
     */
    public function getBoard($state) {
        list($sql, $params) = $this->getScope($state);
        $groupColumn = $state['group'] === 'owner' ? 'e.smownerid' : 'COALESCE(p.'.$this->fields[$this->statusField]->get('column').", '')";
        $aggregates = $this->getAggregates();
        $select = array($groupColumn.' AS lane', 'COUNT(*) AS total');
        $summary = array('count' => 0);
        foreach ($aggregates as $key => $expression) {
            $select[] = $expression.' AS '.$key;
            $summary[$key] = $expression === 'NULL' ? null : 0;
        }
        $rows = $this->query('SELECT '.implode(',', $select).$sql.' GROUP BY '.$groupColumn, $params);
        $lanes = array();
        if ($state['group'] === 'stage') {
            foreach ($this->getStages() as $value => $label) {
                if ($state['scope'] === 'open' && in_array($value, $this->closedStages, true)) { continue; }
                if (isset($this->scopeStages[$state['scope']]) && $value !== $this->scopeStages[$state['scope']]) { continue; }
                $lanes[(string)$value] = array('key' => (string)$value, 'label' => $label, 'count' => 0);
            }
        }
        foreach ($rows as $row) {
            $key = (string)$row['lane'];
            if (!isset($lanes[$key])) {
                $label = $state['group'] === 'owner' ? getOwnerName((int)$key)
                    : vtranslate($key === '' ? 'LBL_KANBAN_UNASSIGNED' : $key, $this->moduleName);
                $lanes[$key] = array('key' => $key, 'label' => self::text($label));
            }
            $lanes[$key]['count'] = (int)$row['total'];
            $summary['count'] += (int)$row['total'];
            foreach ($aggregates as $metric => $expression) {
                $lanes[$key][$metric] = $this->formatMetric($metric, $row[$metric] === null ? null : (float)$row[$metric]);
                if ($summary[$metric] !== null) { $summary[$metric] += (float)$row[$metric]; }
            }
        }
        foreach ($lanes as &$lane) {
            $lane['color'] = $state['group'] === 'stage' ? $this->getStageColor($lane['key']) : null;
            foreach ($aggregates as $metric => $expression) {
                if (!array_key_exists($metric, $lane)) { $lane[$metric] = $this->formatMetric($metric, $expression === 'NULL' ? null : 0); }
            }
            $lane['cards'] = $this->getCards($state, $lane['key'], 0);
        }
        unset($lane);
        foreach ($aggregates as $metric => $expression) { $summary[$metric] = $this->formatMetric($metric, $summary[$metric]); }
        return array('lanes' => array_values($lanes), 'summary' => $summary, 'state' => $state);
    }

    /**
     * Load visible fields with stable per-column pagination.
     * @param array $state Validated filters.
     * @param string|int $lane Status or owner ID.
     * @param string|int $offset Zero-based offset.
     * @return array Public cards, omitting hidden fields.
     */
    public function getCards($state, $lane, $offset) {
        if ((!is_string($lane) && !is_int($lane)) || (!is_string($offset) && !is_int($offset))
            || !preg_match('/^[0-9]{1,8}$/D', (string)$offset) || (int)$offset > 10000000) {
            throw new AppException('LBL_KANBAN_INVALID_FILTER');
        }
        list($sql, $params) = $this->getScope($state);
        $statusColumn = 'p.'.$this->fields[$this->statusField]->get('column');
        $sql .= ' AND '.($state['group'] === 'owner' ? 'e.smownerid' : 'COALESCE('.$statusColumn.", '')").'=?';
        $params[] = (string)$lane;
        $select = array('p.'.$this->idColumn.' AS id', 'p.'.$this->fields[$this->titleField]->get('column').' AS title', $statusColumn.' AS stage');
        foreach ($this->cardFields as $name) {
            if ($this->canView($name)) {
                $field = $this->fields[$name];
                $select[] = ($field->get('table') === 'vtiger_crmentity' ? 'e.' : 'p.').$field->get('column').' AS '.$name;
            }
        }
        $select = array_merge($select, $this->getExtraSelect($state));
        $rows = $this->query('SELECT '.implode(',', $select).$sql.' ORDER BY '.$this->getSort($state).' LIMIT '.self::PAGE_SIZE.' OFFSET '.(int)$offset, $params);
        $cards = array();
        $owners = array();
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            $card = array('id' => $id, 'title' => self::text($row['title']), 'stage' => self::text($row['stage']),
                'stageLabel' => self::text(vtranslate($row['stage'] ?? '', $this->moduleName)),
                'url' => 'index.php?module='.$this->moduleName.'&view=Detail&record='.$id,
                'canEdit' => Users_Privileges_Model::isPermitted($this->moduleName, 'EditView', $id));
            $card['editable'] = $this->trackingEnabled() && $this->fields[$this->statusField]->isEditable() && $card['canEdit'];
            $card['assignable'] = $this->canAssignOwner() && $card['canEdit'];
            if (isset($row['assigned_user_id'])) {
                $owner = (int)$row['assigned_user_id'];
                if (!isset($owners[$owner])) { $owners[$owner] = self::text(getOwnerName($owner)); }
                $card['owner'] = $owners[$owner];
                $card['ownerId'] = (string)$owner;
            }
            $cards[] = $this->decorateCard($row, $card);
        }
        return $cards;
    }

    /**
     * Load metadata and require access to the board's identifying fields.
     * @throws AppException When the record title or status is hidden.
     */
    public function __construct() {
        $this->module = Vtiger_Module_Model::getInstance($this->moduleName);
        $this->fields = $this->module->getFields();
        foreach (array($this->titleField, $this->statusField) as $name) {
            if (!$this->canView($name)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        }
    }

    /**
     * Test field visibility, including profiles and field presence.
     * @param string $name CRM field name.
     * @return bool Whether the field can be used or returned.
     */
    protected function canView($name) {
        return isset($this->fields[$name]) && $this->fields[$name]->isViewable();
    }

    /**
     * Convert CRM display markup to plain text for safe DOM text-node rendering.
     * @param mixed $value Stored or translated display value.
     * @return string Plain, entity-decoded text.
     */
    public static function text($value) {
        return html_entity_decode(strip_tags((string)$value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Return only saved views accessible to the current user for this module.
     * @return array<int,string> Custom-view IDs mapped to labels.
     */
    public function getViews() {
        if ($this->views === null) {
            $this->views = array();
            foreach (CustomView_Record_Model::getAll($this->moduleName) as $view) {
                $this->views[(int)$view->getId()] = self::text(vtranslate($view->get('viewname'), $this->moduleName));
            }
        }
        return $this->views;
    }

    /**
     * Return stages in configured picklist order and with role-based restrictions.
     * @return array<string,string> Stored stage values mapped to translated labels.
     */
    public function getStages() {
        return array_map(array(__CLASS__, 'text'), (array)$this->fields[$this->statusField]->getPicklistValues());
    }

    /**
     * Reuse the longstanding ListViewColors lookup for the actual module status field.
     * getListViewColor() is also available on cores without getListViewColorByFieldId().
     * Only configured hexadecimal colors may enter the board's CSS properties.
     * @param string $value Stored status value, including legacy values.
     * @return string|null Configured color, or null for automatic coloring.
     */
    protected function getStageColor($value) {
        $color = Vtiger_Functions::getListViewColor($this->statusField, $value, $this->moduleName, $this->fields);
        return is_string($color) && preg_match('/\A#[0-9a-f]{6}\z/i', $color) ? $color : null;
    }

    /**
     * Require enabled module tracking and an active final-save audit handler.
     * No tracking settings are changed automatically.
     * @return bool Whether board mutations can be audited through the regular CRM save.
     */
    public function trackingEnabled() {
        if ($this->tracking === null) {
            $this->tracking = false;
            if ((class_exists('ModTracker', false) || is_file('modules/ModTracker/ModTracker.php'))
                && vtlib_isModuleActive('ModTracker') && $this->module->isTrackingEnabled()) {
                $rows = $this->query('SELECT eventhandler_id FROM vtiger_eventhandlers WHERE handler_class=? AND event_name=? AND is_active=?',
                    array('ModTrackerHandler', 'vtiger.entity.aftersave.final', 1));
                $this->tracking = !empty($rows);
            }
        }
        return $this->tracking;
    }

    /**
     * Normalize scalar request values, rejecting arrays and booleans before SQL construction.
     * @param Vtiger_Request $request Current CRM request.
     * @param string $key Parameter name.
     * @param string $default Default value.
     * @return string Normalized value.
     * @throws AppException On non-scalar input.
     */
    protected function scalar($request, $key, $default = '') {
        $value = $request->get($key, $default);
        if (!is_string($value) && !is_int($value) && !is_float($value)) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        return (string)$value;
    }

    /**
     * Execute a bound read query and retain undecoded database values.
     * @param string $sql Prepared SQL text.
     * @param array $params Positional parameter values.
     * @return array<int,array<string,mixed>> Result rows.
     * @throws AppException When the database cannot return a result.
     */
    protected function query($sql, $params) {
        $db = PearDatabase::getInstance();
        $result = $db->pquery($sql, $params);
        if (!$result) { throw new AppException('LBL_KANBAN_LOAD_ERROR'); }
        $rows = array();
        while ($row = $db->fetchByAssoc($result, -1, false)) { $rows[] = $row; }
        return $rows;
    }

    /**
     * Change one permitted status, picklist or owner through the standard CRM record save path.
     * A record lock and expected source value prevent overwriting concurrent moves.
     * Dependent picklists require the full edit form; failures roll the transaction back.
     * @param int|string $id Existing record ID.
     * @param string $fieldName Status, permitted picklist or enabled assignment field.
     * @param string $target Allowed destination picklist value or accessible owner ID.
     * @param string $expected Source value shown when the card was loaded.
     * @param array $context Module-specific snapshot and additional field inputs.
     * @return array{id:int,field:string,value:string} Saved assignment.
     * @throws AppException On denied, stale, dependent or failed changes.
     * @throws Throwable On a CRM save failure after rollback.
     */
    public function move($id, $fieldName, $target, $expected, $context = array()) {
        if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$id) || !is_string($fieldName)
            || !is_string($target) || !is_string($expected)) { throw new AppException('LBL_KANBAN_INVALID_MOVE'); }
        $isOwner = $this->ownerMovesEnabled && $fieldName === 'assigned_user_id';
        $allowed = $isOwner || $fieldName === $this->statusField || isset($this->getMoveFields()[$fieldName]);
        if (!$allowed || !$this->fields[$fieldName]->isEditable() || !Users_Privileges_Model::isPermitted($this->moduleName, 'EditView', (int)$id)) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
        if ($isOwner && !preg_match('/^[1-9][0-9]{0,9}$/D', $target)) { throw new AppException('LBL_KANBAN_INVALID_MOVE'); }
        $values = $this->getMoveValues($fieldName);
        if (!array_key_exists($target, $values)) { throw new AppException('LBL_KANBAN_INVALID_MOVE'); }
        if (!$this->trackingEnabled()) { throw new AppException('LBL_KANBAN_TRACKING_REQUIRED'); }
        $db = PearDatabase::getInstance();
        $db->startTransaction();
        try {
            $lock = $db->pquery('SELECT crmid FROM vtiger_crmentity WHERE crmid=? AND setype=? AND deleted=0 FOR UPDATE', array((int)$id, $this->moduleName));
            if (!$lock || !$db->num_rows($lock)) { throw new AppException('LBL_PERMISSION_DENIED'); }
            $record = Vtiger_Record_Model::getInstanceById((int)$id, $this->moduleName);
            if ($this->normalizeMoveValue($fieldName, $record->get($fieldName)) !== $expected) { throw new AppException('LBL_KANBAN_CONFLICT'); }
            $changes = $this->getMoveChanges($record, $fieldName, $target, $context);
            $before = array();
            foreach ($changes as $name => $value) {
                if (!$this->canView($name) || !$this->fields[$name]->isEditable()) { throw new AppException('LBL_PERMISSION_DENIED'); }
                $dependency = $db->pquery('SELECT sourcefield,targetfield FROM vtiger_picklist_dependency WHERE tabid=? AND (sourcefield=? OR targetfield=?)', array($this->module->getId(), $name, $name));
                if (!$dependency || $db->num_rows($dependency)) { throw new AppException('LBL_KANBAN_DEPENDENCY'); }
                $before[$name] = $this->normalizeMoveValue($name, $record->get($name));
            }
            if ($changes) {
                $checkpoint = $this->query('SELECT COALESCE(MAX(id),0) AS last_id FROM vtiger_modtracker_basic WHERE crmid=? AND module=?', array((int)$id, $this->moduleName));
                $record->convertToUserFormat();
                $record->set('mode', 'edit');
                foreach ($changes as $name => $value) { $record->set($name, $this->getMoveInput($name, $value)); }
                $record->save();
                if ($db->hasFailedTransaction()) { throw new AppException('LBL_KANBAN_SAVE_ERROR'); }
                $this->verifyMoveChanges((int)$id, $changes);
                foreach ($changes as $name => $value) {
                    $audit = $this->query('SELECT d.prevalue,d.postvalue FROM vtiger_modtracker_basic b INNER JOIN vtiger_modtracker_detail d ON d.id=b.id'
                        .' WHERE b.crmid=? AND b.module=? AND b.id>? AND b.whodid=? AND d.fieldname=?',
                        array((int)$id, $this->moduleName, (int)$checkpoint[0]['last_id'], Users_Record_Model::getCurrentUserModel()->getId(), $name));
                    $captured = false;
                    foreach ($audit as $change) {
                        if ($this->normalizeMoveValue($name, $change['prevalue']) === $before[$name]
                            && $this->normalizeMoveValue($name, $change['postvalue']) === $this->normalizeMoveValue($name, $value)) { $captured = true; break; }
                    }
                    if (!$captured) { throw new AppException('LBL_KANBAN_TRACKING_REQUIRED'); }
                }
            }
            $db->completeTransaction();
        } catch (Throwable $error) {
            $db->database->FailTrans();
            $db->completeTransaction();
            throw $error;
        }
        return array('id' => (int)$id, 'field' => $fieldName, 'value' => $target);
    }
}
