<?php
/**
 * Read and update the opportunities board while retaining CRM sharing and field permissions.
 * Monetary values are stored in the base currency and formatted in the current user's currency.
 */
class Potentials_Kanban_Model {
    const PAGE_SIZE = 25;
    /** @var Vtiger_Module_Model Opportunity module metadata. */
    protected $module;
    /** @var array<string,Vtiger_Field_Model> Cached opportunity fields. */
    protected $fields;
    /** @var array<int,string>|null Accessible saved-view labels. */
    protected $views;
    /** @var bool|null Cached module/handler audit availability for this request. */
    protected $tracking;

    /**
     * Load metadata and require access to the board's identifying fields.
     * @throws AppException When the opportunity title or stage is hidden.
     */
    public function __construct() {
        $this->module = Vtiger_Module_Model::getInstance('Potentials');
        $this->fields = $this->module->getFields();
        foreach (array('potentialname', 'sales_stage') as $name) {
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
            foreach (CustomView_Record_Model::getAll('Potentials') as $view) {
                $this->views[(int)$view->getId()] = self::text(vtranslate($view->get('viewname'), 'Potentials'));
            }
        }
        return $this->views;
    }

    /**
     * Return stages in configured picklist order and with role-based restrictions.
     * @return array<string,string> Stored stage values mapped to translated labels.
     */
    public function getStages() {
        return array_map(array(__CLASS__, 'text'), (array)$this->fields['sales_stage']->getPicklistValues());
    }

    /**
     * Find existing visible simple picklists suitable for separating pipelines.
     * Only the opportunity and its custom-field table are accepted as SQL sources.
     * @return array<string,array{label:string,values:array,editable:bool}> Picklist metadata.
     */
    public function getPipelineFields() {
        $result = array();
        foreach ($this->fields as $name => $field) {
            if ($name !== 'sales_stage' && $field->isViewable() && $field->getFieldDataType() === 'picklist'
                && in_array($field->get('table'), array('vtiger_potential', 'vtiger_potentialscf'), true)
                && preg_match('/^[a-zA-Z0-9_]+$/D', $field->get('column'))) {
                $result[$name] = array('label' => self::text(vtranslate($field->get('label'), 'Potentials')),
                    'values' => array_map(array(__CLASS__, 'text'), (array)$field->getPicklistValues()), 'editable' => $field->isEditable());
            }
        }
        return $result;
    }

    /**
     * Build board controls without exposing hidden fields or disallowed assignments.
     * @return array<string,mixed> Filters, field visibility, currency and action permissions.
     */
    public function getMetadata() {
        $user = Users_Record_Model::getCurrentUserModel();
        $owners = array();
        if ($this->canView('assigned_user_id')) {
            $owners = (array)$user->getAccessibleUsersForModule('Potentials') + (array)$user->getAccessibleGroupForModule('Potentials');
        }
        $currency = getCurrencySymbolandCRate($user->get('currency_id'));
        return array('views' => $this->getViews(), 'stages' => $this->getStages(), 'owners' => $owners,
            'pipelineFields' => $this->getPipelineFields(), 'currency' => self::text($currency['symbol']),
            'amountVisible' => $this->canView('amount'), 'dateVisible' => $this->canView('closingdate'),
            'ownerVisible' => $this->canView('assigned_user_id'),
            'canCreate' => $this->trackingEnabled() && Users_Privileges_Model::isPermitted('Potentials', 'CreateView'),
            'trackingEnabled' => $this->trackingEnabled(),
            'canMove' => $this->trackingEnabled() && $this->fields['sales_stage']->isEditable() && Users_Privileges_Model::isPermitted('Potentials', 'EditView'));
    }

    /**
     * Require enabled module tracking and an active final-save audit handler.
     * No tracking settings are changed automatically.
     * @return bool Whether board mutations can be audited through the regular CRM save.
     */
    public function trackingEnabled() {
        if ($this->tracking === null) {
            $this->tracking = false;
            if (vtlib_isModuleActive('ModTracker') && $this->module->isTrackingEnabled()) {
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
     * Validate board filters against accessible views, field permissions and known options.
     * Number inputs use HTML's decimal-dot representation; dates use ISO calendar dates.
     * @param Vtiger_Request $request Board or pagination request.
     * @return array<string,string> Validated filter and ordering state.
     * @throws AppException On invalid values or attempts to filter hidden fields.
     */
    public function getState(Vtiger_Request $request) {
        $state = array();
        foreach (array('viewname' => '0', 'owner' => '', 'scope' => 'open', 'group' => 'stage', 'q' => '',
            'from' => '', 'to' => '', 'min' => '', 'max' => '', 'pipelineField' => '', 'pipeline' => '', 'sort' => 'closing') as $key => $default) {
            $state[$key] = $this->scalar($request, $key, $default);
        }
        if (!ctype_digit($state['viewname']) || ((int)$state['viewname'] !== 0 && !isset($this->getViews()[(int)$state['viewname']]))) {
            throw new AppException('LBL_KANBAN_INVALID_FILTER');
        }
        foreach (array('scope' => array('open', 'all', 'won', 'lost'), 'group' => array('stage', 'owner'),
            'sort' => array('closing', 'amount', 'recent')) as $key => $values) {
            if (!in_array($state[$key], $values, true)) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        }
        if (($state['owner'] !== '' || $state['group'] === 'owner') && !$this->canView('assigned_user_id')) { throw new AppException('LBL_PERMISSION_DENIED'); }
        if ($state['owner'] !== '' && !preg_match('/^[1-9][0-9]{0,9}$/D', $state['owner'])) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        foreach (array('from', 'to') as $key) {
            if ($state[$key] !== '') {
                if (!$this->canView('closingdate')) { throw new AppException('LBL_PERMISSION_DENIED'); }
                $date = DateTime::createFromFormat('!Y-m-d', $state[$key]);
                if (!$date || $date->format('Y-m-d') !== $state[$key]) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
            }
        }
        if ($state['from'] !== '' && $state['to'] !== '' && $state['from'] > $state['to']) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        foreach (array('min', 'max') as $key) {
            if ($state[$key] !== '') {
                if (!$this->canView('amount')) { throw new AppException('LBL_PERMISSION_DENIED'); }
                if (!preg_match('/^\d{1,12}(?:\.\d{1,5})?$/D', $state[$key])) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
            }
        }
        if ($state['min'] !== '' && $state['max'] !== '' && (float)$state['min'] > (float)$state['max']) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        if ($state['sort'] === 'amount' && !$this->canView('amount')) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $pipelines = $this->getPipelineFields();
        if ($state['pipelineField'] !== '' && !isset($pipelines[$state['pipelineField']])) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        if ($state['pipeline'] !== '' && ($state['pipelineField'] === '' || !array_key_exists($state['pipeline'], $pipelines[$state['pipelineField']]['values']))) {
            throw new AppException('LBL_KANBAN_INVALID_FILTER');
        }
        if (strlen($state['q']) > 200) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        return $state;
    }

    /**
     * Resolve a previously validated pipeline picklist to its fixed SQL alias.
     * @param string $fieldName Key from getPipelineFields().
     * @return string Qualified database column.
     */
    protected function pipelineColumn($fieldName) {
        $field = $this->fields[$fieldName];
        return ($field->get('table') === 'vtiger_potentialscf' ? 'cf.' : 'p.').$field->get('column');
    }

    /**
     * Build the sharing-filtered scope with additional bound board parameters.
     * Nesting the custom-view query preserves OR groups and deduplicates relation joins.
     * @param array<string,string> $state Validated board state.
     * @return array{0:string,1:array} SQL FROM/WHERE fragment and positional parameters.
     */
    protected function getScope($state) {
        global $current_user;
        $generator = new QueryGenerator('Potentials', $current_user);
        if ((int)$state['viewname']) { $generator->initForCustomViewById((int)$state['viewname']); }
        $generator->setFields(array('id'));
        $idsQuery = $generator->getQuery();
        $sql = ' FROM vtiger_potential p INNER JOIN vtiger_crmentity e ON e.crmid=p.potentialid'
            .' INNER JOIN (SELECT DISTINCT visible.potentialid FROM ('.$idsQuery.') visible) allowed ON allowed.potentialid=p.potentialid';
        if ($state['pipelineField'] !== '' && $this->fields[$state['pipelineField']]->get('table') === 'vtiger_potentialscf') {
            $sql .= ' LEFT JOIN vtiger_potentialscf cf ON cf.potentialid=p.potentialid';
        }
        $sql .= ' WHERE e.deleted=0';
        $params = array();
        if ($state['scope'] === 'open') { $sql .= " AND p.sales_stage NOT IN ('Closed Won','Closed Lost')"; }
        elseif ($state['scope'] !== 'all') { $sql .= ' AND p.sales_stage=?'; $params[] = $state['scope'] === 'won' ? 'Closed Won' : 'Closed Lost'; }
        if ($state['owner'] !== '') { $sql .= ' AND e.smownerid=?'; $params[] = (int)$state['owner']; }
        if ($state['q'] !== '') {
            $sql .= " AND p.potentialname LIKE ? ESCAPE '!'";
            $params[] = '%'.strtr($state['q'], array('!' => '!!', '%' => '!%', '_' => '!_')).'%';
        }
        foreach (array('from' => '>=', 'to' => '<=') as $key => $operator) {
            if ($state[$key] !== '') { $sql .= ' AND p.closingdate'.$operator.'?'; $params[] = $state[$key]; }
        }
        $currency = getCurrencySymbolandCRate(Users_Record_Model::getCurrentUserModel()->get('currency_id'));
        foreach (array('min' => '>=', 'max' => '<=') as $key => $operator) {
            if ($state[$key] !== '') { $sql .= ' AND p.amount'.$operator.'?'; $params[] = CurrencyField::convertToDollar((float)$state[$key], $currency['rate']); }
        }
        if ($state['pipeline'] !== '') { $sql .= ' AND '.$this->pipelineColumn($state['pipelineField']).'=?'; $params[] = $state['pipeline']; }
        return array($sql, $params);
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
     * Format a base-currency amount using the current user's currency preferences.
     * @param float|int|null $value Base-currency amount, or null for a hidden field.
     * @return string|null Formatted amount without currency symbol, or null.
     */
    protected function money($value) {
        return $value === null ? null : (string)CurrencyField::convertToUserFormat((float)$value);
    }

    /**
     * Aggregate all matching records and fetch the first page independently per lane.
     * Weighted revenue includes open opportunities only; hidden fields yield null metrics.
     * @param array<string,string> $state Validated board state.
     * @return array{lanes:array,summary:array,state:array} Columns, totals and applied filters.
     * @throws AppException When records cannot be read.
     */
    public function getBoard($state) {
        list($sql, $params) = $this->getScope($state);
        $amount = $this->canView('amount') ? 'SUM(COALESCE(p.amount,0))' : 'NULL';
        $weighted = $this->canView('amount') && $this->canView('probability')
            ? "SUM(CASE WHEN p.sales_stage NOT IN ('Closed Won','Closed Lost') THEN COALESCE(p.amount,0)*(CASE WHEN p.probability<0 THEN 0 WHEN p.probability>100 THEN 100 ELSE COALESCE(p.probability,0) END)/100.0 ELSE 0 END)" : 'NULL';
        $overdue = $this->canView('closingdate')
            ? "SUM(CASE WHEN p.closingdate<'".date('Y-m-d')."' AND p.closingdate>'0000-00-00' AND p.sales_stage NOT IN ('Closed Won','Closed Lost') THEN 1 ELSE 0 END)" : 'NULL';
        $groupColumn = $state['group'] === 'owner' ? 'e.smownerid' : 'p.sales_stage';
        $rows = $this->query('SELECT '.$groupColumn.' AS lane,COUNT(*) AS total,'.$amount.' AS amount,'.$weighted.' AS weighted,'.$overdue.' AS overdue'.$sql.' GROUP BY '.$groupColumn, $params);
        $lanes = array();
        if ($state['group'] === 'stage') {
            foreach ($this->getStages() as $value => $label) {
                if ($state['scope'] === 'open' && in_array($value, array('Closed Won', 'Closed Lost'), true)) { continue; }
                if ($state['scope'] === 'won' && $value !== 'Closed Won') { continue; }
                if ($state['scope'] === 'lost' && $value !== 'Closed Lost') { continue; }
                $lanes[(string)$value] = array('key' => (string)$value, 'label' => self::text($label), 'count' => 0, 'amount' => 0);
            }
        }
        $summary = array('count' => 0, 'amount' => $this->canView('amount') ? 0 : null,
            'weighted' => $weighted === 'NULL' ? null : 0, 'overdue' => $overdue === 'NULL' ? null : 0);
        foreach ($rows as $row) {
            $key = (string)$row['lane'];
            if (!isset($lanes[$key])) {
                $label = $state['group'] === 'owner' ? getOwnerName((int)$key) : ($key === '' ? vtranslate('LBL_KANBAN_UNASSIGNED', 'Potentials') : vtranslate($key, 'Potentials'));
                $lanes[$key] = array('key' => $key, 'label' => self::text($label));
            }
            $lanes[$key]['count'] = (int)$row['total'];
            $lanes[$key]['amount'] = $row['amount'] === null ? null : (float)$row['amount'];
            $summary['count'] += (int)$row['total'];
            foreach (array('amount', 'weighted', 'overdue') as $metric) {
                if ($summary[$metric] !== null) { $summary[$metric] += (float)$row[$metric]; }
            }
        }
        foreach ($lanes as &$lane) {
            $lane['amount'] = $this->canView('amount') ? $this->money($lane['amount']) : null;
            $lane['cards'] = $this->getCards($state, $lane['key'], 0);
        }
        unset($lane);
        $summary['amount'] = $this->money($summary['amount']);
        $summary['weighted'] = $this->money($summary['weighted']);
        return array('lanes' => array_values($lanes), 'summary' => $summary, 'state' => $state);
    }

    /**
     * Fetch one page of accessible cards in deterministic sort order.
     * Related record names are resolved only when the related record is accessible.
     * @param array<string,string> $state Validated board state.
     * @param string|int $lane Stored stage value or owner ID.
     * @param int|string $offset Zero-based record offset within this lane.
     * @return array<int,array<string,mixed>> Cards containing visible fields only.
     * @throws AppException On invalid pagination or read failure.
     */
    public function getCards($state, $lane, $offset) {
        if (!is_scalar($lane) || !is_numeric($offset) || (int)$offset < 0 || (int)$offset > 10000000) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        list($sql, $params) = $this->getScope($state);
        $sql .= ' AND '.($state['group'] === 'owner' ? 'e.smownerid' : 'p.sales_stage').'=?';
        $params[] = (string)$lane;
        $select = array('p.potentialid AS id', 'p.potentialname AS title', 'p.sales_stage AS stage');
        foreach (array('amount', 'closingdate', 'probability', 'related_to', 'assigned_user_id') as $name) {
            if ($this->canView($name)) {
                $field = $this->fields[$name];
                $select[] = ($name === 'assigned_user_id' ? 'e.' : 'p.').$field->get('column').' AS '.$name;
            }
        }
        if ($state['pipelineField'] !== '') { $select[] = $this->pipelineColumn($state['pipelineField']).' AS pipeline_value'; }
        $sorts = array('closing' => ($this->canView('closingdate') ? "CASE WHEN p.closingdate IS NULL OR p.closingdate='0000-00-00' THEN 1 ELSE 0 END,p.closingdate ASC," : '').'p.potentialid DESC',
            'amount' => 'p.amount DESC,p.potentialid DESC', 'recent' => 'e.modifiedtime DESC,p.potentialid DESC');
        $sql = 'SELECT '.implode(',', $select).$sql.' ORDER BY '.$sorts[$state['sort']].' LIMIT '.self::PAGE_SIZE.' OFFSET '.(int)$offset;
        $cards = array();
        $owners = array();
        foreach ($this->query($sql, $params) as $row) {
            $id = (int)$row['id'];
            $card = array('id' => $id, 'title' => self::text($row['title']), 'stage' => self::text($row['stage']),
                'stageLabel' => self::text(vtranslate($row['stage'], 'Potentials')),
                'url' => 'index.php?module=Potentials&view=Detail&record='.$id,
                'canEdit' => Users_Privileges_Model::isPermitted('Potentials', 'EditView', $id));
            $card['editable'] = $this->trackingEnabled() && $this->fields['sales_stage']->isEditable() && $card['canEdit'];
            if (isset($row['amount'])) { $card['amount'] = $this->money($row['amount']); }
            if (isset($row['closingdate']) && $row['closingdate'] && $row['closingdate'] !== '0000-00-00') {
                $card['closingdate'] = self::text($this->fields['closingdate']->getDisplayValue($row['closingdate']));
                $card['overdue'] = $row['closingdate'] < date('Y-m-d') && !in_array($row['stage'], array('Closed Won', 'Closed Lost'), true);
            }
            if (isset($row['probability'])) { $card['probability'] = max(0, min(100, (float)$row['probability'])); }
            if (isset($row['assigned_user_id'])) {
                $owner = (int)$row['assigned_user_id'];
                if (!isset($owners[$owner])) { $owners[$owner] = self::text(getOwnerName($owner)); }
                $card['owner'] = $owners[$owner];
            }
            if (!empty($row['related_to'])) {
                $relatedId = (int)$row['related_to'];
                $relatedModule = getSalesEntityType($relatedId);
                if (in_array($relatedModule, array('Accounts', 'Contacts'), true) && Users_Privileges_Model::isPermitted($relatedModule, 'DetailView', $relatedId)) {
                    $names = getEntityName($relatedModule, array($relatedId));
                    $card['related'] = self::text($names[$relatedId] ?? '');
                }
            }
            if ($state['pipelineField'] !== '') { $card['pipeline'] = self::text($row['pipeline_value'] ?? ''); }
            $cards[] = $card;
        }
        return $cards;
    }

    /**
     * Change one permitted picklist through the standard CRM record save path.
     * A record lock and expected source value prevent overwriting concurrent moves.
     * Dependent picklists require the full edit form; failures roll the transaction back.
     * @param int|string $id Existing opportunity ID.
     * @param string $fieldName Stage or permitted pipeline picklist field.
     * @param string $target Allowed destination picklist value.
     * @param string $expected Source value shown when the card was loaded.
     * @return array{id:int,field:string,value:string} Saved assignment.
     * @throws AppException On denied, stale, dependent or failed changes.
     * @throws Throwable On a CRM save failure after rollback.
     */
    public function move($id, $fieldName, $target, $expected) {
        if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$id) || !is_string($fieldName)
            || !is_string($target) || !is_string($expected)) { throw new AppException('LBL_KANBAN_INVALID_MOVE'); }
        $allowed = $fieldName === 'sales_stage' || isset($this->getPipelineFields()[$fieldName]);
        if (!$allowed || !$this->fields[$fieldName]->isEditable() || !Users_Privileges_Model::isPermitted('Potentials', 'EditView', (int)$id)) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
        $values = (array)$this->fields[$fieldName]->getPicklistValues();
        if (!array_key_exists($target, $values)) { throw new AppException('LBL_KANBAN_INVALID_MOVE'); }
        if (!$this->trackingEnabled()) { throw new AppException('LBL_KANBAN_TRACKING_REQUIRED'); }
        $db = PearDatabase::getInstance();
        $db->startTransaction();
        try {
            $lock = $db->pquery('SELECT crmid FROM vtiger_crmentity WHERE crmid=? AND setype=? AND deleted=0 FOR UPDATE', array((int)$id, 'Potentials'));
            if (!$lock || !$db->num_rows($lock)) { throw new AppException('LBL_PERMISSION_DENIED'); }
            $record = Vtiger_Record_Model::getInstanceById((int)$id, 'Potentials');
            if (self::text($record->get($fieldName)) !== $expected) { throw new AppException('LBL_KANBAN_CONFLICT'); }
            if ($target !== $expected) {
                // Dependent picklists require the full edit form to keep related fields consistent.
                $dependency = $db->pquery('SELECT sourcefield,targetfield FROM vtiger_picklist_dependency WHERE tabid=? AND (sourcefield=? OR targetfield=?)', array($this->module->getId(), $fieldName, $fieldName));
                if (!$dependency || $db->num_rows($dependency)) { throw new AppException('LBL_KANBAN_DEPENDENCY'); }
                $checkpoint = $this->query('SELECT COALESCE(MAX(id),0) AS last_id FROM vtiger_modtracker_basic WHERE crmid=? AND module=?', array((int)$id, 'Potentials'));
                $record->convertToUserFormat();
                $record->set('mode', 'edit');
                $record->set($fieldName, $target);
                $record->save();
                if ($db->hasFailedTransaction()) { throw new AppException('LBL_KANBAN_SAVE_ERROR'); }
                $audit = $this->query('SELECT d.prevalue,d.postvalue FROM vtiger_modtracker_basic b INNER JOIN vtiger_modtracker_detail d ON d.id=b.id'
                    .' WHERE b.crmid=? AND b.module=? AND b.id>? AND b.whodid=? AND d.fieldname=?',
                    array((int)$id, 'Potentials', (int)$checkpoint[0]['last_id'], Users_Record_Model::getCurrentUserModel()->getId(), $fieldName));
                $captured = false;
                foreach ($audit as $change) {
                    if (self::text($change['prevalue']) === $expected && self::text($change['postvalue']) === $target) { $captured = true; break; }
                }
                if (!$captured) { throw new AppException('LBL_KANBAN_TRACKING_REQUIRED'); }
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
