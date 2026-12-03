<?php
/**
 * Provides the Access component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/Schema.php';

/**
 * Enforces module, record and field permissions for custom operations.
 *
 * @package WFPotsdam
 */
final class WFAccess
{
    /**
     * Checks that the module is active and the requested action is permitted.
     *
     * @param string $module Validated CRM module name.
     * @param string $action Action used by this operation.
     * @return void No return value.
     */
    public static function module(string $module, string $action = 'DetailView'): void
    {
        $model = Vtiger_Module_Model::getInstance($module);
        $privileges = Users_Privileges_Model::getCurrentUserPrivilegesModel();
        if (!$model || !$model->isActive() || !$privileges->hasModulePermission($model->getId())
            || (in_array($action, ['Import', 'Export'], true)
                ? !$privileges->hasModuleActionPermission($model->getId(), $action)
                : !Users_Privileges_Model::isPermitted($module, $action))) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
    }

    /**
     * Checks record identity, deletion state and permission before loading its model.
     *
     * @param string $module Validated CRM module name.
     * @param int|string $id CRM record identifier.
     * @param string $action Action used by this operation.
     * @return Vtiger_Record_Model Result of the operation.
     */
    public static function record(string $module, $id, string $action = 'DetailView')
    {
        self::module($module);
        if (!ctype_digit((string)$id) || (int)$id <= 0) {
            throw new AppException('Ungültiger Datensatz.');
        }
        $db = PearDatabase::getInstance();
        $res = $db->pquery('SELECT setype FROM vtiger_crmentity WHERE crmid=? AND deleted=0', [(int)$id]);
        if (!$res || !$db->num_rows($res) || $db->query_result($res, 0, 'setype') !== $module
            || !Users_Privileges_Model::isPermitted($module, $action, (int)$id)) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
        return Vtiger_Record_Model::getInstanceById((int)$id, $module);
    }

    /**
     * Returns module field definitions or the fields accessible to the current user.
     *
     * @param string $module Validated CRM module name.
     * @param bool $editable Editable used by this operation.
     * @return array Result values keyed by their identifiers.
     */
    public static function fields(string $module, bool $editable = false): array
    {
        $result = [];
        foreach (Vtiger_Module_Model::getInstance($module)->getFields() as $name => $field) {
            if ($editable ? $field->isEditable() : $field->isViewable()) {
                $result[$name] = $field;
            }
        }
        return $result;
    }

    /**
     * Filters record data to fields visible to the current user.
     *
     * @param Vtiger_Record_Model $record Record used by this operation.
     * @return array Result values keyed by their identifiers.
     */
    public static function data($record): array
    {
        return array_intersect_key($record->getData(), self::fields($record->getModuleName()));
    }

    /**
     * Rejects an operation if any required field is hidden from the current user.
     *
     * @param string $module Validated CRM module name.
     * @param array $names Names used by this operation.
     * @return void No return value.
     */
    public static function requireFields(string $module, array $names): void
    {
        $issues = self::fieldIssues($module, $names);
        if ($issues['missing']) {
            throw new AppException('Modulinstallation unvollständig: ' . implode(', ', $issues['missing']) . '. Das Paket über den Modulmanager aktualisieren.');
        }
        if ($issues['denied']) {
            throw new AppException('Für diese Ansicht sind folgende Felder nicht freigegeben: ' . implode(', ', $issues['denied']) . '. Die Leserechte bzw. Feldsichtbarkeit im CRM prüfen.');
        }
    }

    /**
     * Distinguish absent module metadata from fields deliberately hidden by CRM access settings.
     *
     * @param string $module Authorized CRM module name.
     * @param string[] $names Technical field names required by the operation.
     * @return array Missing and denied field labels, without any protected field values.
     */
    public static function fieldIssues(string $module, array $names): array
    {
        $fields = Vtiger_Module_Model::getInstance($module)->getFields();
        $definitions = WFSchema::fields($module);
        $issues = ['missing' => [], 'denied' => []];
        foreach (array_unique($names) as $name) {
            $label = ($definitions[$name][0] ?? $name) . ' (' . $name . ')';
            if (!isset($fields[$name])) { $issues['missing'][] = $label; }
            elseif (!$fields[$name]->isViewable()) { $issues['denied'][] = $label; }
        }
        return $issues;
    }

    /**
     * Collects record IDs using the CRM query generator and sharing rules.
     *
     * @param string $module Validated CRM module name.
     * @return array Result values keyed by their identifiers.
     */
    public static function ids(string $module): array
    {
        global $current_user;
        self::module($module);
        $generator = new QueryGenerator($module, $current_user);
        $generator->setFields(['id']);
        $db = PearDatabase::getInstance();
        $result = $db->pquery($generator->getQuery(), []);
        $ids = [];
        while ($row = $db->fetchByAssoc($result)) {
            $id = $row[strtolower($module) . 'id'];
            if (Users_Privileges_Model::isPermitted($module, 'DetailView', $id)) {
                $ids[] = (int)$id;
            }
        }
        return $ids;
    }
}
