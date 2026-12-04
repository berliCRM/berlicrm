<?php
/**
 * Shares native CRM list, field-permission and address-cache handling between berlimap actions.
 *
 * @package berlimap
 */
final class BerliMapRecords
{
    /** @var array Explicit core-module mappings; HTTP values never supply database identifiers. */
    public const MODULES = [
        'Accounts' => ['id' => 'accountid', 'name' => 'accountname', 'city' => 'bill_city', 'zip' => 'bill_code', 'street' => 'bill_street', 'state' => 'bill_state', 'country' => 'bill_country'],
        'Contacts' => ['id' => 'contactid', 'name' => 'lastname', 'first' => 'firstname', 'city' => 'mailingcity', 'zip' => 'mailingzip', 'street' => 'mailingstreet', 'state' => 'mailingstate', 'country' => 'mailingcountry'],
        'Leads' => ['id' => 'leadid', 'name' => 'lastname', 'first' => 'firstname', 'city' => 'city', 'zip' => 'code', 'street' => 'lane', 'state' => 'state', 'country' => 'country'],
    ];

    /**
     * Enforce native read access and active-module status.
     * @param string $module Validated module name.
     * @return void
     */
    public static function requireModule(string $module): void
    {
        $model = Vtiger_Module_Model::getInstance($module);
        $privileges = Users_Privileges_Model::getCurrentUserPrivilegesModel();
        if (!$model || !$model->isActive() || !$privileges->hasModulePermission($model->getId())
            || !Users_Privileges_Model::isPermitted($module, 'DetailView')) { throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger')); }
    }

    /**
     * Query a permitted list with native sharing rules and visible fields, optionally joining stored points.
     * @param mixed $module Requested core module.
     * @param mixed $viewId Requested custom-view identifier.
     * @param bool $withCache Whether to join the existing per-record geographic cache.
     * @return array Authorized SQL, field mapping and visible field metadata.
     */
    public static function context($module, $viewId, bool $withCache): array
    {
        self::requireModule('berlimap');
        if (!is_string($module) || !isset(self::MODULES[$module]) || !(is_int($viewId) || is_string($viewId)) || !ctype_digit((string)$viewId) || (int)$viewId < 1) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
        }
        self::requireModule($module);
        $views = array_map(static fn($view) => (int)$view->getId(), CustomView_Record_Model::getAll($module));
        $db = PearDatabase::getInstance();
        $view = $db->pquery('SELECT entitytype FROM vtiger_customview WHERE cvid=?', [(int)$viewId]);
        if (!in_array((int)$viewId, $views, true) || !$view || !$db->num_rows($view)
            || $db->query_result($view, 0, 'entitytype') !== $module) { throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger')); }
        $mapping = self::MODULES[$module];
        $fields = Vtiger_Module_Model::getInstance($module)->getFields();
        $visible = array_filter($fields, static fn($field) => $field->isViewable());
        foreach (['city', 'zip', 'street', 'state', 'country'] as $name) {
            if (!isset($visible[$mapping[$name]])) { throw new AppException(vtranslate('LBL_MAP_FIELD_ACCESS', 'berlimap')); }
        }
        $selected = array_values(array_intersect(array_values($mapping), array_keys($visible)));
        $selected = array_values(array_diff(array_unique(array_merge(['id'], $selected)), [$mapping['id']]));
        global $current_user;
        $generator = new QueryGenerator($module, $current_user);
        $generator->initForCustomViewById((int)$viewId);
        $generator->setFields($selected);
        $sql = $generator->getQuery();
        // Related-record filters may join several rows for one entity.
        if (!preg_match('/^SELECT\s+DISTINCT\b/i', $sql)) { $sql = preg_replace('/^SELECT\s+/i', 'SELECT DISTINCT ', $sql, 1); }
        if ($withCache) {
            $sql = 'SELECT spatial_source.*, spatial_geo.lat AS spatial_lat, spatial_geo.lng AS spatial_lng,'
                . ' spatial_geo.street AS spatial_street, spatial_geo.city AS spatial_city, spatial_geo.state AS spatial_state,'
                . ' spatial_geo.postalCode AS spatial_zip, spatial_geo.country AS spatial_country'
                . ' FROM (' . $sql . ') spatial_source LEFT JOIN berli_map spatial_geo ON spatial_geo.mapid=spatial_source.' . $mapping['id'];
        }
        return ['sql' => $sql, 'mapping' => $mapping, 'visible' => $visible];
    }

    /**
     * Execute the native query only for a bounded small-list geocoding operation.
     * @param mixed $module Requested core module.
     * @param mixed $viewId Accessible custom-view identifier.
     * @param bool $withCache Whether to join stored coordinates.
     * @return array Bounded result cursor and visible field metadata.
     */
    public static function query($module, $viewId, bool $withCache): array
    {
        $context = self::context($module, $viewId, $withCache);
        $db = PearDatabase::getInstance();
        $context['result'] = $db->pquery($context['sql'] . ' LIMIT 501', []);
        if (!$context['result']) { throw new RuntimeException(vtranslate('LBL_MAP_REQUEST_FAILED', 'berlimap')); }
        return $context;
    }

    /**
     * Build plain, authorized result labels and internal links for both search and native list display.
     * @param string $module Validated core module.
     * @param array $row Native query row.
     * @param array $context Validated field mapping and visible metadata.
     * @return array Safe result values, to be inserted into text nodes by the client.
     */
    public static function location(string $module, array $row, array $context): array
    {
        $mapping = $context['mapping'];
        $id = (int)$row[$mapping['id']];
        $location = ['id' => $id, 'targetModule' => $module,
            'targetURL' => 'index.php?module=' . $module . '&view=Detail&record=' . $id,
            'iconpath' => 'modules/berlimap/icons/blueIcon.png'];
        foreach (['name', 'street', 'zip', 'city'] as $label) {
            $name = $mapping[$label];
            $location[$label] = isset($context['visible'][$name]) ? html_entity_decode((string)($row[$name] ?? ''), ENT_QUOTES, 'UTF-8') : '';
        }
        if (isset($mapping['first'], $context['visible'][$mapping['first']])) {
            $location['name'] = trim(html_entity_decode((string)($row[$mapping['first']] ?? ''), ENT_QUOTES, 'UTF-8') . ' ' . $location['name']);
        }
        if ($location['name'] === '') { $location['name'] = '#' . $id; }
        $location['label'] = $location['name'];
        return $location;
    }

    /**
     * Reject stale address caches while retaining the existing approximate city-level fallback.
     * @param array $row Native address and cached-address query values.
     * @param array $mapping Validated core-module field mapping.
     * @return bool Whether the point belongs to the current address.
     */
    public static function cacheMatches(array $row, array $mapping): bool
    {
        foreach (['city', 'state', 'zip', 'country', 'street'] as $name) {
            $cached = html_entity_decode((string)($row['spatial_' . $name] ?? ''), ENT_QUOTES, 'UTF-8');
            if (($name === 'street' || $name === 'country') && $cached === '' && empty($row['spatial_street'])) { continue; }
            if (trim($cached) !== trim(html_entity_decode((string)($row[$mapping[$name]] ?? ''), ENT_QUOTES, 'UTF-8'))) { return false; }
        }
        return true;
    }
}