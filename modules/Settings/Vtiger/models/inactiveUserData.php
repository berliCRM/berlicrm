<?php
/**
 * Administrator tools for reassigning records owned by inactive CRM users.
 *
 * @package berliCRM.Settings
 */
class Settings_Vtiger_inactiveUserData_Model extends Vtiger_Base_Model {
    /** @var string Settings route compatible with the existing customer extension. */
    const URL = 'index.php?parent=Settings&module=Vtiger&view=inactiveUserData';
    /** @var int Maximum records displayed and reassigned in one request. */
    const PAGE_SIZE = 100;

    /**
     * Require administrator access before reading or changing ownership.
     *
     * @return void
     * @throws AppException For users without administrator privileges.
     */
    public static function requireAdmin() {
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
        }
    }

    /**
     * Execute a parameterized query and reject database failures.
     *
     * @param string $sql SQL statement.
     * @param array $params Bound values.
     * @return mixed Database result.
     * @throws RuntimeException If the query fails.
     */
    private static function query($sql, $params = array()) {
        $result = PearDatabase::getInstance()->pquery($sql, $params);
        if (!$result) throw new RuntimeException('Inactive-user data query failed');
        return $result;
    }

    /**
     * Register the settings entry without changing an existing pin or field ID.
     *
     * @return void
     * @throws RuntimeException If the user-management block or database is unavailable.
     */
    public static function registerSettingsMenu() {
        $db = PearDatabase::getInstance();
        $block = self::query('SELECT blockid FROM vtiger_settings_blocks WHERE label=?', array('LBL_USER_MANAGEMENT'));
        if (!$db->num_rows($block)) throw new RuntimeException('User-management settings block missing');
        $blockId = $db->query_result($block, 0, 'blockid');
        $existing = self::query('SELECT fieldid FROM vtiger_settings_field WHERE name=?', array('LBL_INACTIVE_USER_DATA'));
        if ($db->num_rows($existing)) {
            self::query('UPDATE vtiger_settings_field SET blockid=?,linkto=?,description=?,active=0 WHERE name=?',
                array($blockId, self::URL, 'LBL_INACTIVE_USER_DESCRIPTION', 'LBL_INACTIVE_USER_DATA'));
            return;
        }
        $max = self::query('SELECT MAX(fieldid) AS maxid FROM vtiger_settings_field');
        $id = max($db->getUniqueID('vtiger_settings_field'), (int) $db->query_result($max, 0, 'maxid') + 1);
        self::query('UPDATE vtiger_settings_field_seq SET id=?', array($id));
        $seq = self::query('SELECT MAX(sequence) AS sequence FROM vtiger_settings_field WHERE blockid=?', array($blockId));
        self::query('INSERT INTO vtiger_settings_field (fieldid,blockid,name,iconpath,description,linkto,sequence,active,pinned) VALUES (?,?,?,?,?,?,?,0,0)',
            array($id, $blockId, 'LBL_INACTIVE_USER_DATA', '', 'LBL_INACTIVE_USER_DESCRIPTION', self::URL,
                (int) $db->query_result($seq, 0, 'sequence') + 1));
    }

    /**
     * Return user names without loading full user records or credentials.
     * Read unescaped database text; the template performs the HTML escaping.
     *
     * @param bool $active Whether to select active rather than inactive users.
     * @return array<int,string> User IDs mapped to readable names.
     */
    public static function getUsers($active) {
        self::requireAdmin();
        $db = PearDatabase::getInstance();
        $operator = $active ? '=' : '<>';
        $result = self::query('SELECT id,first_name,last_name,user_name FROM vtiger_users WHERE LOWER(status) '.$operator.' ? ORDER BY last_name,first_name,user_name', array('active'));
        $users = array();
        for ($i = 0; $i < $db->num_rows($result); $i++) {
            $row = $db->raw_query_result_rowdata($result, $i);
            $users[(int) $row['id']] = self::userLabel($row);
        }
        return $users;
    }

    /**
     * Format a display name with the login name as a fallback.
     *
     * @param array $row User name columns.
     * @return string Plain-text user name.
     */
    private static function userLabel($row) {
        $name = trim((string) $row['first_name'].' '.(string) $row['last_name']);
        return $name !== '' ? $name.' ('.$row['user_name'].')' : (string) $row['user_name'];
    }

    /**
     * Define eligible, undeleted records belonging to existing inactive users.
     *
     * Documents and attachment pseudo-modules retain the legacy exclusion.
     *
     * @return string Fixed SQL joins and conditions shared by listing and transfer.
     */
    private static function scope() {
        return ' FROM vtiger_crmentity e INNER JOIN vtiger_users u ON u.id=e.smownerid'
            .' INNER JOIN vtiger_tab t ON t.name=e.setype'
            .' WHERE e.deleted=0 AND LOWER(u.status)<>\'active\' AND t.presence=0 AND t.isentitytype=1'
            .' AND e.setype NOT IN (\'Documents\',\'Users\')';
    }

    /**
     * Load one bounded page and module choices, honoring owner and module filters.
     * Keep names as unescaped text for safe, single escaping in the template.
     *
     * @param int $owner Optional inactive owner ID, or zero for all.
     * @param string $module Optional CRM module name.
     * @param int $page Requested page, starting at one.
     * @return array Page metadata, rows and module choices.
     */
    public static function getPage($owner = 0, $module = '', $page = 1) {
        self::requireAdmin();
        $db = PearDatabase::getInstance();
        $base = self::scope();
        $result = self::query('SELECT DISTINCT e.setype'.$base.' ORDER BY e.setype');
        $modules = array();
        for ($i = 0; $i < $db->num_rows($result); $i++) $modules[] = $db->query_result($result, $i, 'setype');
        $params = array();
        if ($owner > 0) { $base .= ' AND e.smownerid=?'; $params[] = $owner; }
        if ($module !== '') { $base .= ' AND e.setype=?'; $params[] = $module; }
        $count = self::query('SELECT COUNT(*) AS total'.$base, $params);
        $total = (int) $db->query_result($count, 0, 'total');
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = max(1, min((int) $page, $pages));
        $offset = ($page - 1) * self::PAGE_SIZE;
        $result = self::query('SELECT e.crmid,e.setype,e.label,e.smownerid,e.modifiedtime,u.first_name,u.last_name,u.user_name'
            .$base.' ORDER BY e.setype,u.last_name,u.first_name,e.crmid LIMIT '.self::PAGE_SIZE.' OFFSET '.$offset, $params);
        $rows = array();
        for ($i = 0; $i < $db->num_rows($result); $i++) {
            $row = $db->raw_query_result_rowdata($result, $i);
            $row['owner_name'] = self::userLabel($row);
            $rows[] = $row;
        }
        return array('rows'=>$rows, 'modules'=>$modules, 'page'=>$page, 'pages'=>$pages, 'total'=>$total,
            'first'=>$total ? $offset + 1 : 0, 'last'=>$offset + count($rows));
    }

    /**
     * Validate numeric record IDs before any record can be saved.
     *
     * @param mixed $values Submitted record IDs.
     * @return int[] Unique positive IDs, limited to one visible page.
     * @throws InvalidArgumentException For malformed, empty or oversized selections.
     */
    private static function recordIds($values) {
        if (!is_array($values) || !$values || count($values) > self::PAGE_SIZE) {
            throw new InvalidArgumentException('LBL_IU_INVALID_SELECTION');
        }
        $ids = array();
        foreach ($values as $value) {
            if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value) || (int) $value < 1) {
                throw new InvalidArgumentException('LBL_IU_INVALID_SELECTION');
            }
            $ids[(int) $value] = (int) $value;
        }
        return array_values($ids);
    }

    /**
     * Transfer selected records through normal CRM saving, including its event handlers.
     *
     * Rejects invalid or no-longer-eligible selections before the first write. Each
     * record is checked again immediately before saving. Individual save failures
     * are reported alongside completed IDs so partial work is never shown as success.
     *
     * @param mixed $values Selected CRM record IDs.
     * @param mixed $target Active target user ID.
     * @return array Completed and failed record IDs.
     * @throws InvalidArgumentException For invalid users or selections.
     */
    public static function transfer($values, $target) {
        self::requireAdmin();
        $ids = self::recordIds($values);
        if ((!is_int($target) && !is_string($target)) || !ctype_digit((string) $target) || (int) $target < 1) {
            throw new InvalidArgumentException('LBL_IU_INVALID_TARGET');
        }
        $target = (int) $target;
        $db = PearDatabase::getInstance();
        $users = self::query('SELECT id FROM vtiger_users WHERE id=? AND LOWER(status)=?', array($target, 'active'));
        if (!$db->num_rows($users)) throw new InvalidArgumentException('LBL_IU_INVALID_TARGET');
        $where = self::scope().' AND e.crmid IN ('.implode(',', array_fill(0, count($ids), '?')).')';
        $eligible = self::query('SELECT e.crmid'.$where, $ids);
        if ($db->num_rows($eligible) !== count($ids)) throw new InvalidArgumentException('LBL_IU_SELECTION_CHANGED');
        $result = array('completed'=>array(), 'failed'=>array());
        foreach ($ids as $id) {
            try {
                $row = self::query('SELECT e.crmid,e.setype,e.smownerid'.self::scope()
                    .' AND e.crmid=? AND EXISTS (SELECT 1 FROM vtiger_users target WHERE target.id=? AND LOWER(target.status)=?)', array($id, $target, 'active'));
                if (!$db->num_rows($row)) throw new RuntimeException('Record no longer eligible');
                $module = $db->query_result($row, 0, 'setype');
                $owner = $db->query_result($row, 0, 'smownerid');
                $record = Vtiger_Record_Model::getInstanceById($id, $module);
                if ((int) $record->get('assigned_user_id') !== (int) $owner) throw new RuntimeException('Owner changed');
                $record->set('mode', 'edit');
                $record->set('assigned_user_id', $target);
                $record->save();
                $saved = self::query('SELECT smownerid FROM vtiger_crmentity WHERE crmid=?', array($id));
                if ((int) $db->query_result($saved, 0, 'smownerid') !== $target) throw new RuntimeException('Owner was not saved');
                $result['completed'][] = $id;
            } catch (Throwable $error) {
                error_log('Inactive-user data transfer failed for record '.$id.': '.$error->getMessage());
                $result['failed'][] = $id;
            }
        }
        return $result;
    }
}
