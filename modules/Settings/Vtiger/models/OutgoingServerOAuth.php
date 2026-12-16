<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License.
 * The Original Code is: vtiger CRM Open Source
 *************************************************************************************/

use League\OAuth2\Client\Provider\GenericProvider;
use PHPMailer\PHPMailer\OAuth;
use TheNetworg\OAuth2\Client\Provider\Azure;

require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';

class Settings_Vtiger_OutgoingServerOAuth_Model {
    private const SESSION_KEY = 'outgoing_server_oauth';
    private const STATE_PREFIX = 'smtp-';
    private const DRAFT_LIFETIME = 900;
    private const GOOGLE_SCOPE = 'https://mail.google.com/';
    private const MICROSOFT_SCOPES = ['offline_access', 'https://outlook.office.com/SMTP.Send'];

    public static function providers(): array {
        if (!class_exists(OAuth::class)) {
            return [];
        }
        $providers = [];
        if (class_exists(Azure::class)) {
            $providers['AZURE'] = 'LBL_SMTP_MICROSOFT_OAUTH';
        }
        if (class_exists(GenericProvider::class)) {
            $providers['GOOGLE'] = 'LBL_SMTP_GOOGLE_OAUTH';
        }
        return $providers;
    }

    public static function callbackUrl(): string {
        global $site_URL;
        return rtrim((string) $site_URL, '/') . '/OAuth2-Mail/callback.php';
    }

    public static function isSmtpState(string $state): bool {
        return str_starts_with($state, self::STATE_PREFIX);
    }

    private static function provider(array $credentials, ?string $redirectUri = null) {
        $base = [
            'clientId' => $credentials['client_id'],
            'clientSecret' => $credentials['client_secret'],
            'redirectUri' => $redirectUri,
        ];
        if ($credentials['provider'] === 'GOOGLE') {
            return new GenericProvider($base + [
                'urlAuthorize' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'urlAccessToken' => 'https://oauth2.googleapis.com/token',
                'urlResourceOwnerDetails' => 'https://openidconnect.googleapis.com/v1/userinfo',
                'scopes' => [self::GOOGLE_SCOPE],
                'pkceMethod' => GenericProvider::PKCE_METHOD_S256,
            ]);
        }
        return new Azure($base + [
            'tenant' => $credentials['tenant_id'],
            'defaultEndPointVersion' => Azure::ENDPOINT_VERSION_2_0,
            'scopes' => self::MICROSOFT_SCOPES,
        ]);
    }

    public static function hasCredentials(array $credentials): bool {
        $provider = $credentials['provider'] ?? '';
        return in_array($provider, ['AZURE', 'GOOGLE'], true)
            && !empty($credentials['client_id']) && !empty($credentials['client_secret'])
            && !empty($credentials['hidden_refresh_token'])
            && ($provider !== 'AZURE' || !empty($credentials['tenant_id']));
    }

    public static function configureMailer(Vtiger_Mailer $mailer, array $credentials): void {
        if (!isset(self::providers()[$credentials['provider']]) || !self::hasCredentials($credentials)
            || $mailer->Username === '') {
            throw new DomainException('LBL_SMTP_OAUTH_CONNECT_FIRST');
        }

        $mailer->Host = $credentials['provider'] === 'GOOGLE' ? 'smtp.gmail.com' : 'smtp.office365.com';
        $mailer->Port = 587;
        $mailer->SMTPSecure = $mailer::ENCRYPTION_STARTTLS;
        $mailer->SMTPAuth = true;
        $mailer->AuthType = 'XOAUTH2';
        $mailer->Password = '';
        $mailer->setOAuth(new OAuth([
            'provider' => self::provider($credentials),
            'clientId' => $credentials['client_id'],
            'clientSecret' => $credentials['client_secret'],
            'refreshToken' => $credentials['hidden_refresh_token'],
            'userName' => $mailer->Username,
        ]));
    }

    public static function draft(int $userId): array {
        $draft = Vtiger_Session::get(self::SESSION_KEY, []);
        return ($draft['user_id'] ?? null) === $userId && $draft['expires'] >= time() ? $draft : [];
    }

    public static function clearDraft(): void {
        Vtiger_Session::set(self::SESSION_KEY, []);
    }

    public static function begin(array $fields, array $saved, string $savedUsername, int $userId): string {
        $draft = self::draft($userId)['credentials'] ?? [];
        $credentials = self::credentials($fields, $draft, $draft['username'] ?? '', $saved, $savedUsername);
        $redirectUri = self::callbackUrl();
        if (!str_starts_with($redirectUri, 'https://')) {
            throw new DomainException('LBL_SMTP_OAUTH_HTTPS');
        }

        $provider = self::provider($credentials, $redirectUri);
        $state = self::STATE_PREFIX . bin2hex(random_bytes(32));
        $options = ['state' => $state];
        if ($credentials['provider'] === 'GOOGLE') {
            $options += [
                'access_type' => 'offline',
                'prompt' => 'consent',
                'approval_prompt' => null,
                'login_hint' => $credentials['username'],
            ];
        }
        $url = $provider->getAuthorizationUrl($options);
        Vtiger_Session::set(self::SESSION_KEY, [
            'user_id' => $userId,
            'expires' => time() + self::DRAFT_LIFETIME,
            'state' => $state,
            'pkce' => $credentials['provider'] === 'GOOGLE' ? $provider->getPkceCode() : null,
            'redirect_uri' => $redirectUri,
            'credentials' => $credentials,
            'from_email_field' => $fields['from_email_field'],
        ]);
        return $url;
    }

    public static function authorize(int $userId, string $state, string $code): void {
        $draft = self::draft($userId);
        if (empty($draft['state']) || !hash_equals($draft['state'], $state)) {
            throw new DomainException('LBL_SMTP_OAUTH_INVALID_STATE');
        }

        unset($draft['state']);
        $pkce = $draft['pkce'];
        unset($draft['pkce']);
        Vtiger_Session::set(self::SESSION_KEY, $draft);
        if ($code !== '') {
            try {
                $provider = self::provider($draft['credentials'], $draft['redirect_uri']);
                if ($pkce !== null) {
                    $provider->setPkceCode($pkce);
                }
                $token = $provider->getAccessToken('authorization_code', ['code' => $code]);
                if ($token->getRefreshToken()) {
                    $draft['credentials']['hidden_refresh_token'] = $token->getRefreshToken();
                    Vtiger_Session::set(self::SESSION_KEY, $draft);
                    return;
                }
                $draft['error'] = 'LBL_SMTP_OAUTH_NO_REFRESH_TOKEN';
            } catch (Throwable $error) {
                $draft['error'] = 'LBL_SMTP_OAUTH_FAILED';
            }
        } else {
            $draft['error'] = 'LBL_SMTP_OAUTH_CANCELLED';
        }
        Vtiger_Session::set(self::SESSION_KEY, $draft);
    }

    public static function forSave(array $fields, array $saved, string $savedUsername, int $userId): array {
        if (in_array($fields['provider'], ['', '-'], true)) {
            return [
                'provider' => '', 'tenant_id' => '', 'client_id' => '', 'client_secret' => '',
                'hidden_refresh_token' => '', 'hidden_refresh_token_expire' => '',
                'hidden_access_token' => '', 'hidden_access_token_expire' => '', 'hidden_csrf_state' => '',
            ];
        }

        $draft = self::draft($userId)['credentials'] ?? [];
        // The edit page never sends the stored secret back to the browser.
        $credentials = self::credentials($fields, $draft, $draft['username'] ?? '', $saved, $savedUsername);
        foreach ([$draft, $saved + ['username' => $savedUsername]] as $connection) {
            if (self::hasCredentials($connection) && !array_diff_assoc($credentials, $connection)) {
                return $credentials + [
                    'hidden_refresh_token' => $connection['hidden_refresh_token'],
                    'hidden_refresh_token_expire' => '', 'hidden_access_token' => '',
                    'hidden_access_token_expire' => '', 'hidden_csrf_state' => '',
                ];
            }
        }
        throw new DomainException('LBL_SMTP_OAUTH_CONNECT_FIRST');
    }

    private static function credentials(
        array $fields, array $saved, string $savedUsername, array $fallback = [], string $fallbackUsername = ''
    ): array {
        $provider = $fields['provider'];
        if (!isset(self::providers()[$provider])) {
            throw new DomainException('LBL_SMTP_OAUTH_PROVIDER_UNAVAILABLE');
        }

        $credentials = [
            'provider' => $provider,
            'username' => trim($fields['server_username']),
            'client_id' => trim($fields['client_id']),
            'tenant_id' => $provider === 'AZURE' ? trim($fields['tenant_id']) : '',
        ];
        $secret = $fields['client_secret'];
        if ($secret === '') {
            foreach ([[$saved, $savedUsername], [$fallback, $fallbackUsername]] as [$config, $username]) {
                $config['username'] = $username;
                $config['tenant_id'] = (string) ($config['tenant_id'] ?? '');
                if (!array_diff_assoc($credentials, $config) && !empty($config['client_secret'])) {
                    $secret = $config['client_secret'];
                    break;
                }
            }
        }
        if ($credentials['username'] === '' || $credentials['client_id'] === '' || $secret === ''
            || ($provider === 'GOOGLE' && !filter_var($credentials['username'], FILTER_VALIDATE_EMAIL))
            || ($provider === 'AZURE' && $credentials['tenant_id'] === '')) {
            throw new DomainException('LBL_SMTP_OAUTH_REQUIRED_FIELDS');
        }
        return $credentials + ['client_secret' => $secret];
    }

    public static function fields(Vtiger_Request $request): array {
        $fields = [];
        foreach (['provider', 'server_username', 'client_id', 'client_secret', 'tenant_id', 'from_email_field'] as $name) {
            $value = $request->getRaw($name);
            if (!is_string($value)) {
                throw new DomainException('LBL_SMTP_OAUTH_REQUIRED_FIELDS');
            }
            $fields[$name] = $value;
        }
        return $fields;
    }
}
