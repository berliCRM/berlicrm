<?php
require_once __DIR__.'/Kanban.php';
/**
 * Shared status/owner board behavior for calendar tasks and project tasks.
 * @package berliCRM.Kanban
 */
abstract class Vtiger_TaskKanban_Model extends Vtiger_Kanban_Model {
    protected $ownerMovesEnabled = true;
    protected $deadlineField;
    protected $priorityField;
    protected $numberField;
    protected $scopeStageAliases = array();

    /** @return array Additional mandatory SQL restriction and bound parameters. */
    protected function getTaskRestriction() { return array('', array()); }

    /** @return array Visible priority filter metadata for the common client. */
    protected function getTaskFilters() {
        if (!$this->priorityField || !$this->canView($this->priorityField)) { return array(); }
        return array($this->priorityField => array('label' => self::text(vtranslate($this->fields[$this->priorityField]->get('label'), $this->moduleName)),
            'values' => array_map(array(__CLASS__, 'text'), (array)$this->fields[$this->priorityField]->getPicklistValues())));
    }

    /** @return array Common controls, completion target, rights and module-specific field names. */
    public function getMetadata() {
        $options = $this->getSettingsOptions();
        $sorts = array('recent' => vtranslate('LBL_KANBAN_SORT_RECENT', $this->moduleName));
        if ($this->canView($this->deadlineField)) { $sorts = array('due' => vtranslate('LBL_KANBAN_SORT_DUE', $this->moduleName)) + $sorts; }
        if ($this->canView('createdtime')) {
            $sorts['created'] = vtranslate('LBL_KANBAN_SORT_CREATED', $this->moduleName);
            $sorts['created_desc'] = vtranslate('LBL_KANBAN_SORT_CREATED_DESC', $this->moduleName);
        }
        $stages = $this->getStages();
        return array('views' => $this->getViews(), 'stages' => $stages, 'owners' => $this->getOwners(),
            'statusField' => $this->statusField, 'pipelineFields' => array(), 'picklistFilters' => $this->getTaskFilters(),
            'scopes' => $options['scopes'], 'sorts' => $sorts, 'sortInMainFilters' => true,
            'amountVisible' => false, 'dateVisible' => false, 'ownerVisible' => $this->canView('assigned_user_id'),
            'ownerMovesEnabled' => true, 'canAssignOwner' => $this->canAssignOwner(),
            'closeTargets' => isset($stages['Completed']) ? array('Completed' => 'completed') : array(),
            'confirmStages' => array('Completed' => 'confirm_completed'),
            'trackingEnabled' => $this->trackingEnabled(),
            'canCreate' => $this->trackingEnabled() && Users_Privileges_Model::isPermitted($this->moduleName, 'CreateView'),
            'canMove' => $this->trackingEnabled() && $this->fields[$this->statusField]->isEditable() && Users_Privileges_Model::isPermitted($this->moduleName, 'EditView'));
    }

    /**
     * Parse validated task-board filters and intersect administrative defaults with user rights.
     * @param Vtiger_Request $request Board or pagination request.
     * @return array Normalized, validated board state.
     * @throws AppException On invalid values or hidden-field filtering.
     */
    public function getState(Vtiger_Request $request) {
        $defaults = array('viewname' => '0', 'owner' => '', 'scope' => 'open', 'group' => 'stage', 'q' => '',
            'sort' => $this->canView($this->deadlineField) ? 'due' : 'recent');
        if ($this->priorityField) { $defaults[$this->priorityField] = ''; }
        $state = array();
        foreach ($this->applyConfiguredDefaults($defaults) as $key => $value) { $state[$key] = $this->scalar($request, $key, $value); }
        if (!ctype_digit($state['viewname']) || ((int)$state['viewname'] !== 0 && !isset($this->getViews()[(int)$state['viewname']]))) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        $options = $this->getSettingsOptions();
        foreach (array('scope' => $options['scopes'], 'group' => $options['groups']) as $key => $allowed) {
            if (!isset($allowed[$state[$key]])) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        }
        $sorts = array('recent');
        if ($this->canView($this->deadlineField)) { $sorts[] = 'due'; }
        if ($this->canView('createdtime')) { $sorts[] = 'created'; $sorts[] = 'created_desc'; }
        if (!in_array($state['sort'], $sorts, true) && !$this->isConfiguredSort($state['sort'])) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        if ($state['owner'] !== '' && (!$this->canView('assigned_user_id') || !preg_match('/^[1-9][0-9]{0,9}$/D', $state['owner']))) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        if (strlen($state['q']) > 200) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        if ($this->priorityField && $state[$this->priorityField] !== '') {
            $filters = $this->getTaskFilters();
            if (!isset($filters[$this->priorityField]['values'][$state[$this->priorityField]])) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        }
        return $state;
    }

    /**
     * Build the sharing-filtered scope with mandatory module restrictions.
     * @param array $state Validated filters.
     * @return array SQL FROM/WHERE fragment and positional parameters.
     */
    protected function getScope($state) {
        $sql = $this->getBaseScope($state).' WHERE e.deleted=0'; $params = array();
        list($restriction, $restrictionParams) = $this->getTaskRestriction();
        if ($restriction !== '') { $sql .= ' AND '.$restriction; $params = array_merge($params, $restrictionParams); }
        $status = 'p.'.$this->fields[$this->statusField]->get('column');
        if ($state['scope'] === 'open' && $this->closedStages) {
            $sql .= ' AND COALESCE('.$status.", '') NOT IN (".implode(',', array_fill(0, count($this->closedStages), '?')).')';
            $params = array_merge($params, $this->closedStages);
        } elseif (isset($this->scopeStages[$state['scope']])) {
            $values = array_merge(array($this->scopeStages[$state['scope']]), $this->scopeStageAliases[$state['scope']] ?? array());
            $sql .= ' AND '.$status.' IN ('.implode(',', array_fill(0, count($values), '?')).')';
            $params = array_merge($params, $values);
        }
        if ($state['owner'] !== '') { $sql .= ' AND e.smownerid=?'; $params[] = (int)$state['owner']; }
        if ($this->priorityField && $state[$this->priorityField] !== '') { $sql .= ' AND p.'.$this->fields[$this->priorityField]->get('column').'=?'; $params[] = $state[$this->priorityField]; }
        if ($state['q'] !== '') {
            $pattern = '%'.strtr($state['q'], array('!' => '!!', '%' => '!%', '_' => '!_')).'%';
            $sql .= ' AND (p.'.$this->fields[$this->titleField]->get('column')." LIKE ? ESCAPE '!'"; $params[] = $pattern;
            if ($this->numberField && $this->canView($this->numberField)) { $sql .= ' OR p.'.$this->fields[$this->numberField]->get('column')." LIKE ? ESCAPE '!'"; $params[] = $pattern; }
            $sql .= ')';
        }
        return array($sql, $params);
    }

    /**
     * Resolve built-in sorting; the common model resolves whitelisted configurable sorts.
     * @param array $state Validated filters.
     * @return string Stable SQL sort with record-ID tie breaker.
     */
    protected function getSort($state) {
        if ($state['sort'] === 'due') {
            $column = 'p.'.$this->fields[$this->deadlineField]->get('column');
            return "CASE WHEN $column IS NULL OR $column='' OR $column='0000-00-00' THEN 1 ELSE 0 END,$column ASC,p.".$this->idColumn.' ASC';
        }
        if ($state['sort'] === 'created') { return 'e.createdtime ASC,p.'.$this->idColumn.' ASC'; }
        if ($state['sort'] === 'created_desc') { return 'e.createdtime DESC,p.'.$this->idColumn.' DESC'; }
        return 'e.modifiedtime DESC,p.'.$this->idColumn.' DESC';
    }

    /**
     * Reuse the common field formatter before a configuration row has been installed.
     * @param array $row Permitted database row.
     * @param array $card Common card properties.
     * @return array Card with visible, formatted attributes.
     */
    protected function decorateCard($row, $card) {
        $card['attributes'] = $this->formatCardAttributes($row, $this->cardFields);
        return $card;
    }
}
