<?php

/**
 * Utilities for the login-protection IP whitelist.
 */
class Vtiger_LoginProtection
{
    const CONFIG_KEY = 'login_protection';
    const PARAM_IP_WHITELIST = 'ip_whitelist';

    /**
     * Return the directly connected client address.
     *
     * Proxy headers are deliberately ignored. Reverse proxies must expose the
     * trusted client address as REMOTE_ADDR at the web-server level.
     *
     * @param array|null $server
     * @return string|null
     */
    public static function getClientIp($server = null)
    {
        $server = is_array($server) ? $server : $_SERVER;
        $address = isset($server['REMOTE_ADDR']) ? trim((string)$server['REMOTE_ADDR']) : '';

        return filter_var($address, FILTER_VALIDATE_IP) !== false ? $address : null;
    }

    /**
     * Validate, canonicalize and deduplicate a newline-separated whitelist.
     *
     * @param string $whitelist
     * @return string
     * @throws Vtiger_LoginProtection_InvalidEntryException
     */
    public static function normalizeWhitelist($whitelist)
    {
        $lines = preg_split('/\r\n|\r|\n/', (string)$whitelist);
        $normalized = array();

        foreach ($lines as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $entry = self::normalizeEntry($line);
            if ($entry === null) {
                throw new Vtiger_LoginProtection_InvalidEntryException($index + 1, $line);
            }
            $normalized[$entry] = true;
        }

        return implode("\n", array_keys($normalized));
    }

    /**
     * Check an IP against a newline-separated whitelist.
     *
     * Invalid stored entries are ignored so a damaged configuration never
     * disables login protection unexpectedly.
     *
     * @param string $address
     * @param string $whitelist
     * @return bool
     */
    public static function isAddressWhitelisted($address, $whitelist)
    {
        $packedAddress = @inet_pton((string)$address);
        if ($packedAddress === false) {
            return false;
        }

        foreach (preg_split('/\r\n|\r|\n/', (string)$whitelist) as $line) {
            $entry = self::normalizeEntry(trim($line));
            if ($entry !== null && self::matchesEntry($packedAddress, $entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Load the current whitelist. Database errors fail closed.
     *
     * @param PearDatabase $db
     * @return string
     */
    public static function loadWhitelist($db)
    {
        try {
            $result = $db->pquery(
                'SELECT setting_param.param_value '
                . 'FROM vtiger_settings_config setting_config '
                . 'INNER JOIN vtiger_settings_config_param setting_param '
                . 'ON setting_param.config_id = setting_config.id '
                . 'WHERE setting_config.config_key = ? AND setting_param.param_key = ? LIMIT 1',
                array(self::CONFIG_KEY, self::PARAM_IP_WHITELIST)
            );
            if ($result && $db->num_rows($result) > 0) {
                return (string)$db->query_result($result, 0, 'param_value');
            }
        } catch (Throwable $exception) {
            error_log('Unable to read login-protection IP whitelist: ' . $exception->getMessage());
        }

        return '';
    }

    /**
     * Determine whether the current request is exempt from failed-login counting.
     *
     * @param PearDatabase $db
     * @param array|null $server
     * @return bool
     */
    public static function isRequestWhitelisted($db, $server = null)
    {
        $address = self::getClientIp($server);
        if ($address === null) {
            return false;
        }

        return self::isAddressWhitelisted($address, self::loadWhitelist($db));
    }

    /**
     * @param string $entry
     * @return string|null
     */
    private static function normalizeEntry($entry)
    {
        if ($entry === '') {
            return null;
        }

        $parts = explode('/', $entry);
        if (count($parts) > 2) {
            return null;
        }

        $packed = @inet_pton($parts[0]);
        if ($packed === false) {
            return null;
        }

        if (count($parts) === 1) {
            return inet_ntop($packed);
        }

        if ($parts[1] === '' || !ctype_digit($parts[1])) {
            return null;
        }
        $prefix = (int)$parts[1];
        $maximum = strlen($packed) * 8;
        if ($prefix < 0 || $prefix > $maximum) {
            return null;
        }

        return inet_ntop(self::maskPackedAddress($packed, $prefix)) . '/' . $prefix;
    }

    /**
     * @param string $packedAddress
     * @param string $entry
     * @return bool
     */
    private static function matchesEntry($packedAddress, $entry)
    {
        $parts = explode('/', $entry, 2);
        $packedNetwork = @inet_pton($parts[0]);
        if ($packedNetwork === false || strlen($packedNetwork) !== strlen($packedAddress)) {
            return false;
        }

        if (count($parts) === 1) {
            return hash_equals($packedNetwork, $packedAddress);
        }

        $prefix = (int)$parts[1];
        return hash_equals($packedNetwork, self::maskPackedAddress($packedAddress, $prefix));
    }

    /**
     * @param string $packed
     * @param int $prefix
     * @return string
     */
    private static function maskPackedAddress($packed, $prefix)
    {
        $masked = '';
        $remaining = $prefix;
        $length = strlen($packed);

        for ($index = 0; $index < $length; ++$index) {
            if ($remaining >= 8) {
                $masked .= $packed[$index];
                $remaining -= 8;
            } elseif ($remaining > 0) {
                $mask = (0xFF << (8 - $remaining)) & 0xFF;
                $masked .= chr(ord($packed[$index]) & $mask);
                $remaining = 0;
            } else {
                $masked .= "\0";
            }
        }

        return $masked;
    }
}

class Vtiger_LoginProtection_InvalidEntryException extends InvalidArgumentException
{
    private $entryLine;
    private $entryValue;

    public function __construct($line, $entry)
    {
        $this->entryLine = (int)$line;
        $this->entryValue = (string)$entry;
        parent::__construct('Invalid login-protection whitelist entry on line ' . $this->entryLine);
    }

    public function getEntryLine()
    {
        return $this->entryLine;
    }

    public function getEntryValue()
    {
        return $this->entryValue;
    }
}
