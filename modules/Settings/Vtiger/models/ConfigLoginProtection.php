<?php

require_once 'vtlib/Vtiger/LoginProtection.php';

/**
 * Database-backed configuration for the login-protection IP whitelist.
 */
class Settings_Vtiger_ConfigLoginProtection extends Vtiger_Base_Model
{
    public static function getInstance()
    {
        $instance = new self();
        $instance->load();
        return $instance;
    }

    protected function getCurrentUserId()
    {
        $currentUser = Users_Record_Model::getCurrentUserModel();
        if (!$currentUser) {
            return null;
        }

        $userId = (int)$currentUser->getId();
        return $userId > 0 ? $userId : null;
    }

    protected function ensureConfigId($db)
    {
        $result = $db->pquery(
            'SELECT id FROM vtiger_settings_config WHERE config_key = ? LIMIT 1',
            array(Vtiger_LoginProtection::CONFIG_KEY)
        );
        if ($result && $db->num_rows($result) > 0) {
            return (int)$db->query_result($result, 0, 'id');
        }

        $now = gmdate('Y-m-d H:i:s');
        $db->pquery(
            'INSERT INTO vtiger_settings_config '
            . '(config_key, label, description, is_active, updated_at, updated_by_user_id) '
            . 'VALUES (?, ?, ?, 1, ?, ?)',
            array(
                Vtiger_LoginProtection::CONFIG_KEY,
                'login protection',
                'IP whitelist excluded from failed-login counting',
                $now,
                $this->getCurrentUserId(),
            )
        );

        return (int)$db->getLastInsertID();
    }

    protected function ensureWhitelistParam($db, $configId)
    {
        $result = $db->pquery(
            'SELECT id FROM vtiger_settings_config_param WHERE config_id = ? AND param_key = ? LIMIT 1',
            array($configId, Vtiger_LoginProtection::PARAM_IP_WHITELIST)
        );
        if ($result && $db->num_rows($result) > 0) {
            return;
        }

        $db->pquery(
            'INSERT INTO vtiger_settings_config_param '
            . '(config_id, param_key, param_value, value_type, sort_order, updated_at) '
            . 'VALUES (?, ?, ?, ?, 0, ?)',
            array(
                $configId,
                Vtiger_LoginProtection::PARAM_IP_WHITELIST,
                '',
                'text',
                gmdate('Y-m-d H:i:s'),
            )
        );
    }

    public function load()
    {
        $db = PearDatabase::getInstance();
        $configId = $this->ensureConfigId($db);
        $this->ensureWhitelistParam($db, $configId);

        $result = $db->pquery(
            'SELECT param_value FROM vtiger_settings_config_param '
            . 'WHERE config_id = ? AND param_key = ? LIMIT 1',
            array($configId, Vtiger_LoginProtection::PARAM_IP_WHITELIST)
        );
        $whitelist = '';
        if ($result && $db->num_rows($result) > 0) {
            $whitelist = (string)$db->query_result($result, 0, 'param_value');
        }

        $this->set('config_id', $configId);
        $this->set('ip_whitelist', $whitelist);
        return $this;
    }

    /**
     * @param string $whitelist
     * @return self
     * @throws Vtiger_LoginProtection_InvalidEntryException
     */
    public function saveWhitelist($whitelist)
    {
        $normalized = Vtiger_LoginProtection::normalizeWhitelist($whitelist);
        $db = PearDatabase::getInstance();
        $configId = (int)$this->get('config_id');
        if (!$configId) {
            $configId = $this->ensureConfigId($db);
        }

        $now = gmdate('Y-m-d H:i:s');
        $db->pquery(
            'INSERT INTO vtiger_settings_config_param '
            . '(config_id, param_key, param_value, value_type, sort_order, updated_at) '
            . 'VALUES (?, ?, ?, ?, 0, ?) '
            . 'ON DUPLICATE KEY UPDATE param_value = VALUES(param_value), updated_at = VALUES(updated_at)',
            array(
                $configId,
                Vtiger_LoginProtection::PARAM_IP_WHITELIST,
                $normalized,
                'text',
                $now,
            )
        );
        $db->pquery(
            'UPDATE vtiger_settings_config SET updated_at = ?, updated_by_user_id = ? WHERE id = ?',
            array($now, $this->getCurrentUserId(), $configId)
        );

        $this->set('config_id', $configId);
        $this->set('ip_whitelist', $normalized);
        return $this;
    }
}
