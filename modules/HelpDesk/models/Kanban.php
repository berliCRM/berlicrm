<?php
/** Ticket fields and filters; rendering, pagination and saves use the shared board. */
class HelpDesk_Kanban_Model extends Vtiger_Kanban_Model {
    protected $moduleName = 'HelpDesk';
    protected $titleField = 'ticket_title';
    protected $statusField = 'ticketstatus';
    protected $table = 'vtiger_troubletickets';
    protected $idColumn = 'ticketid';
    protected $closedStages = array('Closed');
    protected $scopeStages = array('closed' => 'Closed');
    protected $ownerMovesEnabled = true;
    protected $cardFields = array('ticket_no', 'ticketpriorities', 'ticketcategories', 'parent_id', 'assigned_user_id', 'createdtime');

    /** @return array Visible ticket picklist filters. */
    protected function getFilters() {
        $filters = array();
        foreach (array('ticketpriorities' => 'PRIORITY', 'ticketcategories' => 'CATEGORY') as $field => $label) {
            if ($this->canView($field)) {
                $filters[$field] = array('label' => vtranslate('LBL_KANBAN_'.$label, 'HelpDesk'),
                    'values' => array_map(array(__CLASS__, 'text'), (array)$this->fields[$field]->getPicklistValues()));
            }
        }
        return $filters;
    }

    /** @return array Ticket controls and permissions for the shared client. */
    public function getMetadata() {
        $owners = $this->getOwners();
        $sorts = array('recent' => vtranslate('LBL_KANBAN_SORT_RECENT', 'HelpDesk'));
        if ($this->canView('createdtime')) {
            $sorts['created'] = vtranslate('LBL_KANBAN_SORT_CREATED', 'HelpDesk');
            $sorts['created_desc'] = vtranslate('LBL_KANBAN_SORT_CREATED_DESC', 'HelpDesk');
        }
        return array('views' => $this->getViews(), 'stages' => $this->getStages(), 'owners' => $owners,
            'statusField' => $this->statusField, 'pipelineFields' => array(), 'picklistFilters' => $this->getFilters(),
            'scopes' => array('open' => vtranslate('LBL_KANBAN_OPEN', 'HelpDesk'), 'all' => vtranslate('LBL_KANBAN_ALL', 'HelpDesk'), 'closed' => vtranslate('LBL_KANBAN_CLOSED', 'HelpDesk')),
            'sortInMainFilters' => true,
            'ownerMovesEnabled' => true, 'canAssignOwner' => $this->canAssignOwner(),
            'sorts' => $sorts, 'closeTargets' => array('Closed' => 'closed'), 'confirmStages' => array('Closed' => 'confirm_closed'),
            'amountVisible' => false, 'dateVisible' => false, 'ownerVisible' => $this->canView('assigned_user_id'),
            'canCreate' => $this->trackingEnabled() && Users_Privileges_Model::isPermitted('HelpDesk', 'CreateView'),
            'trackingEnabled' => $this->trackingEnabled(),
            'canMove' => $this->trackingEnabled() && $this->fields[$this->statusField]->isEditable() && Users_Privileges_Model::isPermitted('HelpDesk', 'EditView'));
    }

    /** @param Vtiger_Request $request Board request. @return array Validated ticket filters. */
    public function getState(Vtiger_Request $request) {
        $state = array();
        foreach ($this->applyConfiguredDefaults(array('viewname' => '0', 'owner' => '', 'scope' => 'open', 'group' => 'stage', 'q' => '',
            'ticketpriorities' => '', 'ticketcategories' => '', 'sort' => 'recent')) as $key => $default) {
            $state[$key] = $this->scalar($request, $key, $default);
        }
        if (!ctype_digit($state['viewname']) || ((int)$state['viewname'] !== 0 && !isset($this->getViews()[(int)$state['viewname']]))) {
            throw new AppException('LBL_KANBAN_INVALID_FILTER');
        }
        foreach (array('scope' => array('open', 'all', 'closed'),
            'group' => array('stage', 'owner'), 'sort' => array('recent', 'created', 'created_desc')) as $key => $values) {
            if (!in_array($state[$key], $values, true) && !($key === 'sort' && $this->isConfiguredSort($state[$key]))) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        }
        if (($state['owner'] !== '' || $state['group'] === 'owner') && !$this->canView('assigned_user_id')) { throw new AppException('LBL_PERMISSION_DENIED'); }
        if ($state['owner'] !== '' && !preg_match('/^[1-9][0-9]{0,9}$/D', $state['owner'])) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        if (in_array($state['sort'], array('created', 'created_desc'), true) && !$this->canView('createdtime')) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $filters = $this->getFilters();
        foreach (array('ticketpriorities', 'ticketcategories') as $field) {
            if ($state[$field] !== '' && (!isset($filters[$field]) || !array_key_exists($state[$field], $filters[$field]['values']))) {
                throw new AppException('LBL_KANBAN_INVALID_FILTER');
            }
        }
        if (strlen($state['q']) > 200) { throw new AppException('LBL_KANBAN_INVALID_FILTER'); }
        return $state;
    }

    /** @param array $state Validated filters. @return array Sharing-filtered SQL and bound values. */
    protected function getScope($state) {
        $sql = $this->getBaseScope($state).' WHERE e.deleted=0';
        $params = array();
        if ($state['scope'] === 'open') { $sql .= " AND COALESCE(p.status,'')<>?"; $params[] = 'Closed'; }
        elseif ($state['scope'] === 'closed') { $sql .= ' AND p.status=?'; $params[] = 'Closed'; }
        if ($state['owner'] !== '') { $sql .= ' AND e.smownerid=?'; $params[] = (int)$state['owner']; }
        foreach (array('ticketpriorities', 'ticketcategories') as $field) {
            if ($state[$field] !== '') { $sql .= ' AND p.'.$this->fields[$field]->get('column').'=?'; $params[] = $state[$field]; }
        }
        if ($state['q'] !== '') {
            $pattern = '%'.strtr($state['q'], array('!' => '!!', '%' => '!%', '_' => '!_')).'%';
            $sql .= " AND (p.title LIKE ? ESCAPE '!'";
            $params[] = $pattern;
            if ($this->canView('ticket_no')) { $sql .= " OR p.ticket_no LIKE ? ESCAPE '!'"; $params[] = $pattern; }
            $sql .= ')';
        }
        return array($sql, $params);
    }

    /** @param array $state Filters. @return string Stable ticket order. */
    protected function getSort($state) {
        $sorts = array('recent' => 'e.modifiedtime DESC,p.ticketid DESC',
            'created' => 'e.createdtime ASC,p.ticketid ASC', 'created_desc' => 'e.createdtime DESC,p.ticketid DESC');
        return $sorts[$state['sort']];
    }

    /** @param array $row Database row. @param array $card Shared card. @return array Ticket card. */
    protected function decorateCard($row, $card) {
        $card['attributes'] = array();
        foreach (array('ticket_no', 'ticketpriorities', 'ticketcategories', 'createdtime') as $field) {
            if (!empty($row[$field])) {
                $card['attributes'][] = array('label' => self::text(vtranslate($this->fields[$field]->get('label'), 'HelpDesk')),
                    'value' => self::text($this->fields[$field]->getDisplayValue($row[$field])));
            }
        }
        if (!empty($row['parent_id'])) { $card = $this->addRelatedName($card, $row['parent_id']); }
        return $card;
    }
}
