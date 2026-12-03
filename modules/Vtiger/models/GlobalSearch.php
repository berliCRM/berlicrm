<?php
/** Build the optional table view from the same search results as the search popup. */
class Vtiger_GlobalSearch_Model {
    /**
     * Build a local link that preserves the term and selected module.
     * @param string $value Search term.
     * @param string|false $module Optional module restriction.
     * @param string $recordOrder Optional ASC/DESC order to retain during navigation.
     * @param int $page Single-module page number; navigation defaults to the first page.
     * @param int|null $overviewSize Initial overview slice size; null selects normal module search.
     * @return string Relative CRM URL.
     */
    public static function getUrl($value, $module = false, $recordOrder = '', $page = 1, $overviewSize = null) {
        $params = array('module' => 'Vtiger', 'view' => 'GlobalSearch',
            'value' => is_scalar($value) ? (string)$value : '',
            'searchModule' => is_string($module) ? $module : '');
        $recordOrder = self::normalizeRecordOrder($recordOrder);
        if ($recordOrder !== '') {
            $params['recordOrder'] = $recordOrder;
        }
        $page = self::normalizePage($page);
        if (is_string($module) && $module !== '' && $page > 1) {
            $params['page'] = $page;
        }
        if ($overviewSize !== null && is_string($module) && $module !== '') {
            $params['overviewPaging'] = 1;
            $params['firstPageSize'] = self::normalizeFirstPageSize($overviewSize);
        }
        return 'index.php?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Validate the initial overview slice, which can contain fewer than ten records.
     * @param mixed $value Requested first-page size.
     * @return int Size from one to ten, defaulting to ten.
     */
    public static function normalizeFirstPageSize($value) {
        $size = filter_var($value, FILTER_VALIDATE_INT, array('options'=>array('min_range'=>1,'max_range'=>10)));
        return $size === false ? 10 : $size;
    }

    /**
     * Normalize a requested page and prevent arithmetic overflow in SQL offsets.
     * @param mixed $value Requested positive page number.
     * @return int Valid page number, defaulting to one.
     */
    public static function normalizePage($value) {
        if (!is_int($value) && !is_string($value)) {
            return 1;
        }
        $page = filter_var($value, FILTER_VALIDATE_INT, array('options'=>array('min_range'=>1)));
        return $page === false ? 1 : min($page, intdiv(PHP_INT_MAX, 10));
    }

    /**
     * Add server paging to every table, retaining smaller initial overview slices.
     * @param array $groups Formatted groups for the current page.
     * @param array $result Search diagnostics including server paging and exact totals.
     * @param string $searchKey Search text to retain in paging links.
     * @param string $recordOrder Selected ID order to retain.
     * @param int|null $overviewSize Initial overview slice size when continuing a group.
     * @return array Groups with server controls and at most ten visible rows each.
     */
    public static function addServerPaging($groups, $result, $searchKey, $recordOrder, $overviewSize = null) {
        foreach ($groups as &$group) {
            $serverPaged = $result['server_paged'];
            $loadedCount = count($group['rows']);
            $page = $serverPaged ? $result['page'] : 1;
            $initialSize = $serverPaged ? $overviewSize : min(10,$loadedCount);
            if (!$serverPaged) { $group['rows'] = array_slice($group['rows'],0,10); }
            $from = $serverPaged ? $result['page_offset'] + 1 : 1;
            $to = $from + count($group['rows']) - 1;
            $group['server_paged'] = true;
            $group['has_previous'] = $page > 1;
            $group['has_next'] = $serverPaged ? $result['has_next']
                : ($group['total'] !== null ? $group['total'] > $to : ($loadedCount > $to || $result['limit_reached']));
            $group['previous_url'] = self::getUrl($searchKey, $group['module'], $recordOrder, max(1,$page-1),$initialSize);
            $group['next_url'] = self::getUrl($searchKey, $group['module'], $recordOrder, $page+1,$initialSize);
            $key = $group['total'] === null ? 'LBL_GLOBAL_SEARCH_PAGE_RANGE_UNKNOWN' : 'LBL_GLOBAL_SEARCH_PAGE_RANGE';
            $group['page_range'] = strtr(vtranslate($key,'Search'), array('{from}'=>(string)$from,
                '{to}'=>(string)$to,'{total}'=>(string)$group['total']));
        }
        unset($group);
        return $groups;
    }

    /**
     * Accept only supported record-ID orders from requests and navigation links.
     * @param mixed $value Requested order.
     * @return string ASC, DESC, or an empty string for the original unsorted search.
     */
    public static function normalizeRecordOrder($value) {
        $value = is_string($value) ? strtoupper($value) : '';
        return in_array($value, array('ASC', 'DESC'), true) ? $value : '';
    }

    /**
     * Resolve configured columns in their saved order, respecting field visibility.
     * @param Vtiger_Module_Model $module Module owning the records.
     * @return Vtiger_Field_Model[] Readable configured columns and standard metadata.
     */
    public static function getColumns($module) {
        $fields = $module->getFields();
        $columns = array();
        $configured = Vtiger_Record_Model::getDisplayLabelsArray($module->getId());
        // Add useful record metadata without changing the configured display-field order.
        foreach (array_merge($configured, array('assigned_user_id', 'modifiedtime')) as $name) {
            $name = trim($name);
            $field = $fields[$name] ?? null;
            if (!$field) {
                foreach ($fields as $candidate) {
                    if ($candidate->get('column') === $name) {
                        $field = $candidate;
                        break;
                    }
                }
            }
            if ($field && $field->isViewable()) {
                $columns[$field->get('name')] = $field;
            }
        }
        return $columns;
    }

    /**
     * Convert CRM display HTML to text that the template can safely escape once.
     * @param mixed $value Formatted CRM value.
     * @return string Plain display text.
     */
    public static function toText($value) {
        return is_scalar($value)
            ? trim(html_entity_decode(strip_tags((string)$value), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    }

    /**
     * Build tables without executing another record search or exposing unreadable fields.
     * @param array $matchingRecords Search results grouped by module.
     * @param string $searchKey Original search term.
     * @param array $moduleCounts Exact totals by module; null means counting failed.
     * @param string $recordOrder Optional order to retain in module-search links.
     * @return array Tables in the configured search-module order.
     */
    public static function getGroups($matchingRecords, $searchKey, $moduleCounts = array(), $recordOrder = '') {
        $groups = array();
        foreach ($matchingRecords as $moduleName => $records) {
            $rows = array();
            $columns = null;
            foreach ($records as $record) {
                if (!Users_Privileges_Model::isPermitted($moduleName, 'DetailView', $record->getId())) {
                    continue;
                }
                if ($columns === null) {
                    $columns = self::getColumns($record->getModule());
                }
                $cells = array();
                foreach ($columns as $name => $field) {
                    $cells[] = self::toText($record->getDisplayValue($name));
                }
                $url = $record->getDetailViewUrl();
                $onclick = stripos($url, 'javascript:') === 0 ? substr($url, strlen('javascript:')) : '';
                $rows[] = array('id' => (int)$record->getId(), 'cells' => $cells,
                    'url' => $onclick !== '' ? '#' : $url, 'onclick' => $onclick);
            }
            if ($rows) {
                $headers = array();
                foreach ($columns as $field) {
                    $headers[] = vtranslate($field->get('label'), $moduleName);
                }
                $groups[] = array('module' => $moduleName, 'headers' => $headers, 'rows' => $rows,
                    'total' => array_key_exists($moduleName, $moduleCounts) ? $moduleCounts[$moduleName] : count($rows),
                    'url' => self::getUrl($searchKey, $moduleName, $recordOrder));
            }
        }
        return $groups;
    }
}
