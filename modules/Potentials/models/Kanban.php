<?php
/** Opportunity-specific filters, monetary summaries and card fields. */
class Potentials_Kanban_Model extends Vtiger_Kanban_Model {
    protected $moduleName = 'Potentials';
    protected $titleField = 'potentialname';
    protected $statusField = 'sales_stage';
    protected $table = 'vtiger_potential';
    protected $idColumn = 'potentialid';
    protected $closedStages = array('Closed Won', 'Closed Lost');
    protected $scopeStages = array('won' => 'Closed Won', 'lost' => 'Closed Lost');
    protected $cardFields = array('amount', 'closingdate', 'probability', 'related_to', 'assigned_user_id');

    /** @return array Additional picklists supporting pipeline moves. */
    protected function getMoveFields() { return $this->getPipelineFields(); }

    /** @param array $state Filters. @return array Selected pipeline field expression. */
    protected function getExtraSelect($state) {
        return $state['pipelineField'] !== '' ? array($this->pipelineColumn($state['pipelineField']).' AS pipeline_value') : array();
    }

    /** @return array Opportunity amounts, weighted forecast and overdue counts. */
    protected function getAggregates() {
        return array('amount' => $this->canView('amount') ? 'SUM(COALESCE(p.amount,0))' : 'NULL',
            'weighted' => $this->canView('amount') && $this->canView('probability')
                ? "SUM(CASE WHEN p.sales_stage NOT IN ('Closed Won','Closed Lost') THEN COALESCE(p.amount,0)*(CASE WHEN p.probability<0 THEN 0 WHEN p.probability>100 THEN 100 ELSE COALESCE(p.probability,0) END)/100.0 ELSE 0 END)" : 'NULL',
            'overdue' => $this->canView('closingdate')
                ? "SUM(CASE WHEN p.closingdate<'".date('Y-m-d')."' AND p.closingdate>'0000-00-00' AND p.sales_stage NOT IN ('Closed Won','Closed Lost') THEN 1 ELSE 0 END)" : 'NULL');
    }

    /** @param string $key Metric. @param mixed $value Value. @return mixed Formatted metric. */
    protected function formatMetric($key, $value) {
        return in_array($key, array('amount', 'weighted'), true) ? $this->money($value) : $value;
    }

    /** @param array $state Filters. @return string Stable opportunity sort. */
    protected function getSort($state) {
        $sorts = array('closing' => ($this->canView('closingdate') ? "CASE WHEN p.closingdate IS NULL OR p.closingdate='0000-00-00' THEN 1 ELSE 0 END,p.closingdate ASC," : '').'p.potentialid DESC',
            'amount' => 'p.amount DESC,p.potentialid DESC', 'recent' => 'e.modifiedtime DESC,p.potentialid DESC');
        return $sorts[$state['sort']];
    }

    /** @param array $row Database row. @param array $card Shared card. @return array Opportunity card. */
    protected function decorateCard($row, $card) {
        if (isset($row['amount'])) { $card['amount'] = $this->money($row['amount']); }
        if (!empty($row['closingdate']) && $row['closingdate'] !== '0000-00-00') {
            $card['closingdate'] = self::text($this->fields['closingdate']->getDisplayValue($row['closingdate']));
            $card['overdue'] = $row['closingdate'] < date('Y-m-d') && !in_array($row['stage'], $this->closedStages, true);
        }
        if (isset($row['probability'])) { $card['probability'] = max(0, min(100, (float)$row['probability'])); }
        if (!empty($row['related_to'])) { $card = $this->addRelatedName($card, $row['related_to']); }
        if (array_key_exists('pipeline_value', $row)) { $card['pipeline'] = self::text($row['pipeline_value']); }
        return $card;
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
     * Validate board filters against accessible views, field permissions and known options.
     * Number inputs use HTML's decimal-dot representation; dates use ISO calendar dates.
     * @param Vtiger_Request $request Board or pagination request.
     * @return array<string,string> Validated filter and ordering state.
     * @throws AppException On invalid values or attempts to filter hidden fields.
     */
    public function getState(Vtiger_Request $request) {
        $state = array();
        foreach ($this->applyConfiguredDefaults(array('viewname' => '0', 'owner' => '', 'scope' => 'open', 'group' => 'stage', 'q' => '',
            'from' => '', 'to' => '', 'min' => '', 'max' => '', 'pipelineField' => '', 'pipeline' => '', 'sort' => 'closing')) as $key => $default) {
            $state[$key] = $this->scalar($request, $key, $default);
        }
        if (!ctype_digit($state['viewname']) || ((int)$state['viewname'] !== 0 && !isset($this->getViews()[(int)$state['viewname']]))) {
            throw new AppException('LBL_KANBAN_INVALID_FILTER');
        }
        foreach (array('scope' => array('open', 'all', 'won', 'lost'), 'group' => array('stage', 'owner'),
            'sort' => array('closing', 'amount', 'recent')) as $key => $values) {
            if (!in_array($state[$key], $values, true) && !($key === 'sort' && $this->isConfiguredSort($state[$key]))) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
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
        $sql = $this->getBaseScope($state);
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
     * Format a base-currency amount using the current user's currency preferences.
     * @param float|int|null $value Base-currency amount, or null for a hidden field.
     * @return string|null Formatted amount without currency symbol, or null.
     */
    protected function money($value) {
        return $value === null ? null : (string)CurrencyField::convertToUserFormat((float)$value);
    }
}
