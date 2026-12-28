<?php

use TheNetworg\OAuth2\Client\Provider\Azure;

/**
 * Class Settings_Vtiger_oAuth
 *
 * Stores global HTML email signature in:
 *  - vtiger_settings_config (config_key = 'signature')
 *  - vtiger_settings_config_param (param_key = 'enabled', 'signature_html')
 *
 * Tracks last editor in vtiger_settings_config.updated_by_user_id (global).
 *
 * Backward compatible output keys:
 *  - signature_preview (alias of signature_html)
 */
class Settings_Vtiger_oAuth extends Vtiger_Base_Model {
	/** @var string */
	const CONFIG_KEY = 'oauth';

	/** @var string */
	const PARAM_ENABLED = 'enabled';

	/** @var string */
	// const PARAM_USER_NAME = 'user_name';
	const PARAM_PROVIDER = 'provider';
	const PARAM_TENANT_ID = 'tenant_id';
	const PARAM_CLIENT_ID  = 'client_id';
	const PARAM_CLIENT_SECRET = 'client_secret';
	const PARAM_REFRESH = 'hidden_refresh_token';
	const PARAM_REFRESH_EXPIRE = 'hidden_refresh_token_expire';
	const PARAM_ACCESS_TOKEN = 'hidden_access_token';
	const PARAM_ACCESS_TOKEN_EXPIRE = 'hidden_access_token_expire';
	const PARAM_CSRF_STATE = 'hidden_csrf_state';
	
	var $type = 'smtp';
	var $csrfState = '';

	/**
	 * Get singleton-like instance of the signature configuration model.
	 *
	 * @return self
	 */
	public static function getInstance($type = 'smtp', $csrfState = '') {
		$instance = new self();
		$instance->type = $type;
		$instance->csrfState = $csrfState;
		$instance->load();
		return $instance;
	}

	public static function findMailScanner($scannerId): ?self {
		if ((int)$scannerId <= 0) {
			return null;
		}
		$instance = new self();
		$instance->type = 'mailscanner_'.(int)$scannerId;
		$db = PearDatabase::getInstance();
		$configId = $instance->findMailScannerConfigId($db);
		if (!$configId) {
			return null;
		}
		$instance->readConfiguration($db, $configId);
		return $instance;
	}

	public static function findMailScannerDraft(string $draft): ?self {
		if (!preg_match('/^draft_[a-f0-9]{32}$/D', $draft)) {
			return null;
		}
		$instance = new self();
		$instance->type = 'mailscanner_'.$draft;
		$userId = $instance->getCurrentUserId();
		if (!$userId) {
			return null;
		}
		$db = PearDatabase::getInstance();
		$key = self::CONFIG_KEY.'_'.$instance->type.'_'.$userId;
		$result = $db->pquery('SELECT id FROM vtiger_settings_config WHERE config_key = ?', [$key]);
		if ($result === false) {
			throw new RuntimeException('Unable to read mail scanner OAuth draft');
		}
		if (!$db->num_rows($result)) {
			return null;
		}
		$instance->readConfiguration($db, (int)$db->fetchByAssoc($result, 0)['id']);
		return $instance;
	}

	public function attachMailScannerDraft(int $scannerId): void {
		$db = PearDatabase::getInstance();
		$key = self::CONFIG_KEY.'_mailscanner_'.$scannerId;
		$result = $db->pquery(
			'UPDATE vtiger_settings_config SET config_key = ? WHERE id = ? AND config_key = ?',
			[$key, $this->get('config_id'), $this->get('config_key')]
		);
		if (!$result || (int)$db->getAffectedRowCount($result) !== 1) {
			throw new RuntimeException('Unable to attach mail scanner OAuth draft');
		}
		$this->set('config_key', $key);
	}

	private function findMailScannerConfigId(PearDatabase $db): int {
		$key = self::CONFIG_KEY.'_'.$this->type;
		$result = $db->pquery(
			"SELECT id FROM vtiger_settings_config
			 WHERE config_key = ? OR config_key REGEXP ?
			 ORDER BY (config_key = ?) DESC, updated_at DESC, id DESC LIMIT 1",
			[$key, '^'.$key.'_[0-9]+$', $key]
		);
		if ($result === false) {
			throw new RuntimeException('Unable to read mail scanner OAuth settings');
		}
		return $db->num_rows($result) ? (int)$db->fetchByAssoc($result, 0)['id'] : 0;
	}

	public function getMailScannerAuthType(): string {
		$enabled = $this->get(self::PARAM_ENABLED);
		if ((string)$enabled === '0') {
			return '';
		}
		if ((string)$enabled === '1' || (strcasecmp((string)$this->get(self::PARAM_PROVIDER), 'Office 365') === 0
			&& ($this->get(self::PARAM_ACCESS_TOKEN) || $this->get(self::PARAM_REFRESH)))) {
			return 'Office 365';
		}
		return '';
	}

	public function getMicrosoftMailScopes(): array {
		$key = (string)($this->get('config_key') ?: self::CONFIG_KEY.'_'.$this->type);
		$scope = preg_match('/^oauth_(?:mailmanager|mailscanner_(?:[0-9]+|draft_[a-f0-9]{32}))(?:_[0-9]+)?$/D', $key)
			? 'IMAP.AccessAsUser.All' : 'SMTP.Send';
		return ['offline_access', 'https://outlook.office.com/'.$scope];
	}

	public function refreshMicrosoftImapToken(): string {
		$scopes = ['offline_access', 'https://outlook.office.com/IMAP.AccessAsUser.All'];
		$provider = new Azure([
			'clientId'               => $this->get(self::PARAM_CLIENT_ID),
			'clientSecret'           => $this->get(self::PARAM_CLIENT_SECRET),
			'tenant'                 => $this->get(self::PARAM_TENANT_ID),
			'defaultEndPointVersion' => Azure::ENDPOINT_VERSION_2_0,
			'scopes'                 => $scopes,
		]);
		$token = $provider->getAccessToken('refresh_token', [
			'refresh_token' => $this->get(self::PARAM_REFRESH),
			'scope'         => implode(' ', $scopes),
		]);
		$accessToken = $token->getToken();
		$values = [
			self::PARAM_ACCESS_TOKEN => $accessToken,
			self::PARAM_ACCESS_TOKEN_EXPIRE => $token->getExpires(),
		];
		if ($token->getRefreshToken()) {
			$values[self::PARAM_REFRESH] = $token->getRefreshToken();
		}
		$this->saveValues($values);
		return $accessToken;
	}

	/**
	 * Get current vtiger user id via Users_Record_Model.
	 *
	 * @return int|null
	 */
	protected function getCurrentUserId() {
		$currentUserModel = Users_Record_Model::getCurrentUserModel();
		if ($currentUserModel) {
			$userId = (int)$currentUserModel->getId();
			return $userId > 0 ? $userId : null;
		}
		return null;
	}

	/**
	 * Ensure config row exists in vtiger_settings_config and return its id.
	 *
	 * @param PearDatabase $db
	 * @return int
	 */
	protected function ensureConfigId(PearDatabase $db) {
		if (!empty($this->csrfState)) {
			$result = $db->pquery(
				"SELECT vtiger_settings_config.id FROM vtiger_settings_config
				 INNER JOIN vtiger_settings_config_param ON vtiger_settings_config_param.config_id = vtiger_settings_config.id
				 WHERE param_key = ? AND param_value = ? LIMIT 1;",
				[self::PARAM_CSRF_STATE, $this->csrfState]
			);
		} elseif (preg_match('/^mailscanner_[0-9]+$/D', $this->type)) {
			$configId = $this->findMailScannerConfigId($db);
			if ($configId) {
				return $configId;
			}
			$cKey = self::CONFIG_KEY.'_'.$this->type;
			$result = false;
		} else {
			$currentUser = Users_Record_Model::getCurrentUserModel();
			$cKey = self::CONFIG_KEY.'_'.$this->type;
			if($this->type != 'smtp' && $currentUser->getId() !== false) {
				$cKey .= '_'.$currentUser->getId();
			}
			
			$result = $db->pquery(
				"SELECT id FROM vtiger_settings_config WHERE config_key = ? LIMIT 1",
				[$cKey]
			);
		}

		if ($result && $db->num_rows($result)) {
			$row = $db->fetchByAssoc($result, 0);
			return (int)$row['id'];
		} elseif (!empty($this->csrfState)) {
			throw new Exception('No match found for: '.$this->csrfState);
		}

		$now = gmdate('Y-m-d H:i:s');
		$userId = $this->getCurrentUserId(); // may be null

		$db->pquery(
			"INSERT INTO vtiger_settings_config
			 (config_key, label, description, is_active, updated_at, updated_by_user_id)
			 VALUES (?, ?, ?, ?, ?, ?)",
			[
				$cKey,
				'oAuth',
				'oAuth Parameter',
				1,
				$now,
				$userId
			]
		);

		return (int)$db->getLastInsertID();
	}

	/**
	 * Ensure a param row exists (no overwrite) for a given config_id/param_key.
	 *
	 * @param PearDatabase $db
	 * @param int $configId
	 * @param string $paramKey
	 * @param string $valueType
	 * @return void
	 */
	protected function ensureParamExists(PearDatabase $db, $configId, $paramKey, $valueType = 'string') {
		$result = $db->pquery(
			"SELECT id FROM vtiger_settings_config_param WHERE config_id = ? AND param_key = ? LIMIT 1",
			[$configId, $paramKey]
		);

		if ($result && $db->num_rows($result)) {
			return;
		}

		$now = gmdate('Y-m-d H:i:s');
		$db->pquery(
			"INSERT INTO vtiger_settings_config_param
			 (config_id, param_key, param_value, value_type, sort_order, updated_at)
			 VALUES (?, ?, NULL, ?, 0, ?)",
			[$configId, $paramKey, $valueType, $now]
		);
	}

	/**
	 * Load signature configuration from database.
	 *
	 * @return self
	 */
	public function load() {
		$db = PearDatabase::getInstance();
		$configId = $this->ensureConfigId($db);
		foreach ($this->getData() as $key => $unused) {
			$this->ensureParamExists($db, $configId, $key, $key === self::PARAM_ENABLED ? 'bool' : 'string');
		}
		$this->readConfiguration($db, $configId);
		return $this;
	}

	private function readConfiguration(PearDatabase $db, int $configId): void {
		$this->setData(['config_id' => $configId]);
		$configRes = $db->pquery(
			"SELECT config_key
			 FROM vtiger_settings_config
			 WHERE id = ? LIMIT 1",
			[$configId]
		);

		if ($configRes && $db->num_rows($configRes)) {
			$row = $db->fetchByAssoc($configRes, 0);
			$this->set('config_key', $row['config_key']);
		}

		$paramsResult = $db->pquery(
			"SELECT *
			 FROM vtiger_settings_config_param
			 WHERE config_id = ?;",
			[$configId]
		);
		if ($paramsResult === false) {
			throw new RuntimeException('Unable to read OAuth parameters');
		}

		if ($paramsResult && $db->num_rows($paramsResult) > 0) {
			while ($row = $db->getNextRow($paramsResult, false)) {
				$key = $row['param_key'];
				$value = $row['param_value'];
				$this->set($key, $value);
			}
		}

	}

	/**
	 * Return signature configuration as array for templates.
	 *
	 * @return array{
	 * }
	 */
	public function getData() {
		$retArr = [];
		$constants = $this->getClassConstants();
		if (isset($constants['CONFIG_KEY'])) {
			unset($constants['CONFIG_KEY']);
		}
		foreach ($constants AS $name => $value) {
			$retArr[$value] = $this->get($value);
		}

		return $retArr;
	}

	public function save($request) {
		$values = [];
		foreach ($this->getData() as $key => $unused) {
			if ($request->has($key)) {
				$values[$key] = $request->get($key);
			}
		}
		return $this->saveValues($values);
	}

	public function saveValues(array $values) {
		$db = PearDatabase::getInstance();

		$configId = (int)$this->get('config_id');
		if (!$configId) {
			$configId = $this->ensureConfigId($db);
			$this->set('config_id', $configId);
		}

		$now = gmdate('Y-m-d H:i:s');
		
		$constants = $this->getClassConstants();
		if (isset($constants['CONFIG_KEY'])) {
			unset($constants['CONFIG_KEY']);
		}
		$sort = 0;
		foreach ($constants AS $name => $value) {
			// only set values that are provided in request
			if (!array_key_exists($value, $values)) {
				continue;
			}
			$requestValue = $values[$value];
			$query = "INSERT INTO vtiger_settings_config_param
					 (config_id, param_key, param_value, sort_order, updated_at)
					 VALUES (?, ?, ?, ?, ?)
					 ON DUPLICATE KEY UPDATE
						param_value = ?,
						sort_order = ?,
						updated_at = ?;";
			$params = [$configId, $value, $requestValue, $sort, $now, $requestValue, $sort, $now];
			$tmp = $db->pquery($query, $params);
			$sort += 1;
			if (!$tmp) {
				throw new RuntimeException('Unable to save OAuth settings');
			}
			$this->set($value, $requestValue);
		}

		// Touch parent config updated_at + updated_by_user_id
		$userId = $this->getCurrentUserId(); // may be null
		$db->pquery(
			"UPDATE vtiger_settings_config
			 SET updated_at = ?, updated_by_user_id = ?
			 WHERE id = ?",
			[$now, $userId, $configId]
		);

		return $this;
	}
	
	public function getClassConstants() {
		$reflect = new ReflectionClass(get_class($this));
		return $reflect->getConstants();
	}
}
