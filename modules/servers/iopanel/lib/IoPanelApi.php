<?php

declare(strict_types=1);

namespace WHMCS\Module\Server\IoPanel;

use RuntimeException;

/**
 * HTTP API client for ioPanel (v2.0+).
 *
 * Supports both scoped opaque Admin API tokens (`iop_adm_*`) configured in
 * WHMCS Server Access Hash (recommended, works with 2FA enabled) as well as
 * username/password JWT login fallback.
 */
class IoPanelApi
{
    /** @var string */
    private $baseUrl;

    /** @var string */
    private $host;

    /** @var int */
    private $port;

    /** @var string */
    private $scheme;

    /** @var string */
    private $username;

    /** @var string */
    private $password;

    /** @var string */
    private $apiToken;

    /** @var bool */
    private $verifySsl;

    /** @var int */
    private $connectTimeout;

    /** @var int */
    private $requestTimeout;

    /** @var string|null Cached admin JWT when using username/password auth */
    private $cachedAdminJwt = null;

    /** @var array<string, string> Per-request cache of user login JWTs */
    private $userTokenCache = [];

    /**
     * @param array<string, mixed> $params WHMCS module parameters
     */
    public function __construct(array $params)
    {
        $hostname = trim((string) ($params['serverhostname'] ?? ''));
        $ip = trim((string) ($params['serverip'] ?? ''));
        $this->host = $hostname !== '' ? $hostname : $ip;

        if ($this->host === '') {
            throw new RuntimeException('ioPanel server hostname or IP address is not configured.');
        }

        // Strip accidental protocol or trailing slashes in hostname field
        $cleanHost = (string) preg_replace('#^https?://#i', '', $this->host);
        $this->host = rtrim($cleanHost, '/');

        // Extract embedded port if user entered host:port in hostname
        $port = (int) ($params['serverport'] ?? 0);
        if (preg_match('/^([^:\[\]]+):(\d+)$/', $this->host, $matches)) {
            $this->host = $matches[1];
            if ($port <= 0) {
                $port = (int) $matches[2];
            }
        }

        $this->port = $port > 0 ? $port : 2083;

        // ioPanel nginx listens on HTTPS (port 2083 ssl); default to https unless explicitly unchecked
        $secure = $params['serversecure'] ?? true;
        $this->scheme = ($secure === false || $secure === '' || $secure === '0' || $secure === 0) ? 'http' : 'https';

        // Format IPv6 literals for URLs
        $urlHost = (strpos($this->host, ':') !== false && strpos($this->host, '[') === false)
            ? '[' . $this->host . ']'
            : $this->host;

        $this->baseUrl = sprintf('%s://%s:%d', $this->scheme, $urlHost, $this->port);

        $this->username = trim((string) ($params['serverusername'] ?? ''));
        $this->password = (string) ($params['serverpassword'] ?? '');

        $accessHash = trim((string) ($params['serveraccesshash'] ?? ''));
        if ($accessHash !== '') {
            // Strip any accidental whitespace/newlines pasted into Access Hash textarea
            $this->apiToken = (string) preg_replace('/\s+/', '', $accessHash);
        } elseif (strpos($this->password, 'iop_adm_') === 0) {
            $this->apiToken = trim($this->password);
        } else {
            $this->apiToken = '';
        }

        // SSL verification: enabled by default unless product configoption6 explicitly disables it
        // or IOPANEL_VERIFY_SSL=false is set. Note: TestConnection has no configoption6.
        $verifySsl = true;
        if (array_key_exists('configoption6', $params) && $params['configoption6'] !== null) {
            $opt = strtolower(trim((string) $params['configoption6']));
            if (in_array($opt, ['0', 'off', 'no', 'false', ''], true)) {
                $verifySsl = false;
            }
        }
        $envVerify = getenv('IOPANEL_VERIFY_SSL');
        if ($envVerify !== false && in_array(strtolower($envVerify), ['0', 'false', 'no', 'off'], true)) {
            $verifySsl = false;
        }
        $this->verifySsl = $verifySsl;

        $this->connectTimeout = 15;
        $this->requestTimeout = 90;
    }

    /**
     * Build the panel's public base URL (e.g. https://panel.example.com:2083).
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Build the official v2.0.0 user Single Sign-On URL.
     */
    public function buildUserSsoUrl(string $loginToken): string
    {
        return $this->baseUrl . '/?userToken=' . rawurlencode($loginToken);
    }

    /**
     * Build the official v2.0.0 phpMyAdmin Single Sign-On URL.
     */
    public function buildPhpMyAdminSsoUrl(string $pmaToken): string
    {
        return $this->baseUrl . '/phpmyadmin/iopanel.php?token=' . rawurlencode($pmaToken);
    }

    /**
     * Build the official v2.0.0 Roundcube Webmail URL (with optional mailbox SSO token).
     */
    public function buildWebmailSsoUrl(?string $webmailToken = null): string
    {
        if ($webmailToken !== null && $webmailToken !== '') {
            return $this->baseUrl . '/roundcube/?token=' . rawurlencode($webmailToken);
        }

        return $this->baseUrl . '/roundcube/';
    }

    // -------------------------------------------------------------------------
    // Admin API Endpoints (ioPanel v2.0.0)
    // -------------------------------------------------------------------------

    /**
     * GET /api/admin/auth/profile
     *
     * @return array<string, mixed>
     */
    public function getProfile(): array
    {
        return $this->request('GET', '/api/admin/auth/profile');
    }

    /**
     * GET /api/admin/packages
     *
     * @return array<int, array<string, mixed>>
     */
    public function listPackages(): array
    {
        $response = $this->request('GET', '/api/admin/packages');

        return is_array($response['packages'] ?? null) ? $response['packages'] : [];
    }

    /**
     * GET /api/admin/packages/:name
     *
     * @return array<string, mixed>
     */
    public function getPackage(string $name): array
    {
        $response = $this->request('GET', '/api/admin/packages/' . rawurlencode($name));

        return is_array($response['package'] ?? null) ? $response['package'] : [];
    }

    /**
     * GET /api/admin/accounts
     *
     * @return array<int, array<string, mixed>>
     */
    public function listAccounts(?string $status = null): array
    {
        $query = [];
        if ($status !== null && $status !== '') {
            $query['status'] = strtolower($status);
        }

        $response = $this->request('GET', '/api/admin/accounts', null, $query);

        return is_array($response['accounts'] ?? null) ? $response['accounts'] : [];
    }

    /**
     * GET /api/admin/accounts/:username
     *
     * @return array<string, mixed>
     */
    public function getAccount(string $username): array
    {
        $response = $this->request('GET', '/api/admin/accounts/' . rawurlencode($username));

        return is_array($response['account'] ?? null) ? $response['account'] : [];
    }

    /**
     * GET /api/admin/accounts/:username/statistics
     *
     * @return array<string, mixed>
     */
    public function getAccountStatistics(string $username): array
    {
        $response = $this->request('GET', '/api/admin/accounts/' . rawurlencode($username) . '/statistics');

        return is_array($response['statistics'] ?? null) ? $response['statistics'] : [];
    }

    /**
     * POST /api/admin/accounts
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createAccount(array $payload): array
    {
        return $this->request('POST', '/api/admin/accounts', $payload);
    }

    /**
     * PUT /api/admin/accounts/:username
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateAccount(string $username, array $payload): array
    {
        return $this->request('PUT', '/api/admin/accounts/' . rawurlencode($username), $payload);
    }

    /**
     * POST /api/admin/accounts/:username/suspend
     *
     * @return array<string, mixed>
     */
    public function suspendAccount(string $username, string $reason = ''): array
    {
        $payload = [];
        if ($reason !== '') {
            $payload['reason'] = $reason;
        }

        return $this->request('POST', '/api/admin/accounts/' . rawurlencode($username) . '/suspend', $payload);
    }

    /**
     * POST /api/admin/accounts/:username/unsuspend
     *
     * @return array<string, mixed>
     */
    public function unsuspendAccount(string $username): array
    {
        return $this->request('POST', '/api/admin/accounts/' . rawurlencode($username) . '/unsuspend', []);
    }

    /**
     * DELETE /api/admin/accounts/:username
     *
     * @return array<string, mixed>
     */
    public function deleteAccount(string $username): array
    {
        return $this->request('DELETE', '/api/admin/accounts/' . rawurlencode($username));
    }

    /**
     * GET /api/admin/accounts/:username/login_token
     */
    public function getLoginToken(string $username, bool $forceRefresh = false): string
    {
        if (!$forceRefresh && isset($this->userTokenCache[$username])) {
            return $this->userTokenCache[$username];
        }

        $response = $this->request('GET', '/api/admin/accounts/' . rawurlencode($username) . '/login_token');
        $token = (string) ($response['token'] ?? '');

        if ($token === '') {
            throw new RuntimeException('ioPanel did not return a login token for account "' . $username . '".');
        }

        $this->userTokenCache[$username] = $token;

        return $token;
    }

    /**
     * POST /api/admin/accounts/:username/change_ip
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function changeAccountIp(string $username, array $payload): array
    {
        return $this->request('POST', '/api/admin/accounts/' . rawurlencode($username) . '/change_ip', $payload);
    }

    /**
     * GET /api/admin/accounts/bandwidth_usage
     *
     * @return array<string, mixed>
     */
    public function getBandwidthUsage(?string $month = null): array
    {
        $query = $month ? ['month' => $month] : [];

        return $this->request('GET', '/api/admin/accounts/bandwidth_usage', null, $query);
    }

    /**
     * POST /api/admin/ssl/auto_ssl/run/:username
     *
     * @return array<string, mixed>
     */
    public function runAutoSslForAccount(string $username): array
    {
        return $this->request('POST', '/api/admin/ssl/auto_ssl/run/' . rawurlencode($username), []);
    }

    /**
     * GET /api/admin/server/nameservers
     *
     * @return array<int, string>
     */
    public function getNameservers(): array
    {
        $response = $this->request('GET', '/api/admin/server/nameservers');

        return is_array($response['nameservers'] ?? null) ? $response['nameservers'] : [];
    }

    /**
     * GET /api/admin/server/ip_addresses (root only)
     *
     * @return array<int, array<string, mixed>>
     */
    public function listIpAddresses(): array
    {
        $response = $this->request('GET', '/api/admin/server/ip_addresses');

        return is_array($response['addresses'] ?? null) ? $response['addresses'] : [];
    }

    /**
     * GET /api/admin/server/ip_usage (root only)
     *
     * @return array<int, array<string, mixed>>
     */
    public function getIpUsage(): array
    {
        $response = $this->request('GET', '/api/admin/server/ip_usage');

        return is_array($response['usages'] ?? null) ? $response['usages'] : [];
    }

    // -------------------------------------------------------------------------
    // User-Scoped API Endpoints (via Owner-Issued User Login JWT)
    // -------------------------------------------------------------------------

    /**
     * POST /api/database/phpmyadmin (as user)
     */
    public function createPhpMyAdminToken(string $username): string
    {
        $userJwt = $this->getLoginToken($username);
        $response = $this->request('POST', '/api/database/phpmyadmin', [], [], $userJwt);
        $token = (string) ($response['token'] ?? '');

        if ($token === '') {
            throw new RuntimeException('ioPanel did not return a phpMyAdmin SSO token.');
        }

        return $token;
    }

    /**
     * GET /api/email/accounts (as user)
     *
     * @return array<int, array<string, mixed>>
     */
    public function listEmailAccounts(string $username): array
    {
        $userJwt = $this->getLoginToken($username);
        $response = $this->request('GET', '/api/email/accounts', null, [], $userJwt);

        return is_array($response['mails'] ?? null) ? $response['mails'] : [];
    }

    /**
     * POST /api/email/accounts (as user)
     *
     * @return array<string, mixed>
     */
    public function createEmailAccount(string $username, string $email, string $password, int $quotaMb = 0): array
    {
        $userJwt = $this->getLoginToken($username);

        return $this->request('POST', '/api/email/accounts', [
            'email' => strtolower(trim($email)),
            'password' => $password,
            'quota' => max(0, $quotaMb),
        ], [], $userJwt);
    }

    /**
     * POST /api/email/accounts/:email/webmail_session (as user)
     */
    public function createWebmailSession(string $username, string $email): string
    {
        $userJwt = $this->getLoginToken($username);
        $response = $this->request(
            'POST',
            '/api/email/accounts/' . rawurlencode(strtolower(trim($email))) . '/webmail_session',
            [],
            [],
            $userJwt
        );

        $token = (string) ($response['token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('ioPanel did not return a webmail session token.');
        }

        return $token;
    }

    /**
     * GET /api/domains (as user)
     *
     * @return array<int, array<string, mixed>>
     */
    public function listUserDomains(string $username): array
    {
        $userJwt = $this->getLoginToken($username);
        $response = $this->request('GET', '/api/domains', null, [], $userJwt);

        return is_array($response['domains'] ?? null) ? $response['domains'] : [];
    }

    /**
     * GET /api/backup (as user)
     *
     * @return array<string, mixed>
     */
    public function getUserBackups(string $username): array
    {
        $userJwt = $this->getLoginToken($username);

        return $this->request('GET', '/api/backup', null, [], $userJwt);
    }

    /**
     * POST /api/backup/full (as user)
     *
     * @return array<string, mixed>
     */
    public function createUserFullBackup(string $username): array
    {
        $userJwt = $this->getLoginToken($username);

        return $this->request('POST', '/api/backup/full', [], [], $userJwt);
    }

    // -------------------------------------------------------------------------
    // Core Transport & Authentication
    // -------------------------------------------------------------------------

    /**
     * Resolve Bearer token (scoped API token preferred, password login fallback).
     */
    private function getAdminBearerToken(): string
    {
        if ($this->apiToken !== '') {
            return $this->apiToken;
        }

        if ($this->cachedAdminJwt !== null) {
            return $this->cachedAdminJwt;
        }

        if ($this->username === '' || $this->password === '') {
            throw new RuntimeException(
                'ioPanel authentication is not configured. Add a scoped Admin API Token (iop_adm_...) in the Server Access Hash field, or provide a valid username and password.'
            );
        }

        $response = $this->executeRawRequest('POST', '/api/admin/auth/login', [
            'username' => strtolower($this->username),
            'password' => $this->password,
        ], [], null);

        $token = (string) ($response['token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('ioPanel admin login failed: no authentication token returned.');
        }

        $this->cachedAdminJwt = $token;

        return $this->cachedAdminJwt;
    }

    /**
     * Execute an authenticated API request against ioPanel.
     *
     * @param array<string, mixed>|null $body
     * @param array<string, string> $query
     * @return array<string, mixed>
     */
    private function request(
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
        ?string $overrideBearer = null
    ): array {
        $bearer = $overrideBearer !== null ? $overrideBearer : $this->getAdminBearerToken();

        return $this->executeRawRequest($method, $path, $body, $query, $bearer);
    }

    /**
     * Perform the underlying cURL HTTP request and log via WHMCS logModuleCall.
     *
     * @param array<string, mixed>|null $body
     * @param array<string, string> $query
     * @return array<string, mixed>
     */
    private function executeRawRequest(
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
        ?string $bearer = null
    ): array {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is required for the ioPanel WHMCS module.');
        }

        $url = $this->baseUrl . $path;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Accept: application/json',
            'User-Agent: ioPanel-WHMCS-Module/1.0.0',
        ];

        if ($bearer !== null && $bearer !== '') {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }

        $jsonBody = null;
        if ($body !== null) {
            $jsonBody = empty($body) ? '{}' : json_encode($body, JSON_UNESCAPED_SLASHES);
            if ($jsonBody === false) {
                throw new RuntimeException('Failed to encode request JSON: ' . json_last_error_msg());
            }
            $headers[] = 'Content-Type: application/json';
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->requestTimeout,
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        if ($jsonBody !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
        }

        $rawResponse = curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = is_string($rawResponse) ? json_decode($rawResponse, true) : null;

        // Log safely to WHMCS Module Log with full redaction of sensitive values
        $this->logCall(
            strtoupper($method) . ' ' . $path,
            [
                'url' => $url,
                'body' => $body !== null ? $this->redactRecursive($body) : null,
            ],
            $curlErrno ? 'cURL Error (' . $curlErrno . '): ' . $curlError : (string) $rawResponse,
            is_array($decoded) ? $this->redactRecursive($decoded) : ['http_code' => $httpCode],
            $this->collectSecrets($body, $bearer, $decoded)
        );

        if ($curlErrno !== 0) {
            if (in_array($curlErrno, [51, 58, 60, 77, 83], true)) {
                throw new RuntimeException(
                    'SSL certificate verification failed connecting to ' . $this->baseUrl . ' (' . $curlError . '). '
                    . 'Ensure a valid hostname SSL certificate is installed on the ioPanel server, or disable "Verify SSL Certificate" in Product Module Settings.'
                );
            }
            throw new RuntimeException('Unable to connect to ioPanel (' . $this->baseUrl . '): ' . $curlError);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException(
                'Unexpected non-JSON response from ioPanel (HTTP ' . $httpCode . '). Verify the server hostname, port (default 2083), and SSL settings.'
            );
        }

        $result = $decoded['result'] ?? null;
        if ($httpCode >= 400 || $result === 'error') {
            $message = (string) ($decoded['message'] ?? ('ioPanel API error (HTTP ' . $httpCode . ')'));
            $code = (string) ($decoded['code'] ?? '');

            if ($httpCode === 402 || $code === 'LICENSE_INACTIVE') {
                throw new RuntimeException('ioPanel license is inactive on this server: ' . $message);
            }

            if ($httpCode === 401 && stripos($message, 'Two-Factor') !== false) {
                throw new RuntimeException(
                    'Two-Factor Authentication is enabled on this ioPanel account. Create a scoped Admin API Token (iop_adm_...) in ioPanel and paste it into the WHMCS Server Access Hash field.'
                );
            }

            throw new RuntimeException($message);
        }

        return $decoded;
    }

    /**
     * Write sanitized call details to WHMCS Module Debug Log.
     *
     * @param mixed $request
     * @param mixed $processed
     * @param array<int, string> $replaceVars
     */
    private function logCall(string $action, $request, string $rawResponse, $processed, array $replaceVars): void
    {
        if (!function_exists('logModuleCall')) {
            return;
        }

        $filteredReplace = array_values(array_filter(array_unique($replaceVars), static function ($v): bool {
            return is_string($v) && strlen($v) >= 4;
        }));

        logModuleCall('iopanel', $action, $request, $rawResponse, $processed, $filteredReplace);
    }

    /**
     * Recursively redact sensitive keys for safe module logging.
     *
     * @param mixed $data
     * @return mixed
     */
    private function redactRecursive($data)
    {
        if (!is_array($data)) {
            return $data;
        }

        $sanitized = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/password|secret|token|key|passphrase|hash/i', $key)) {
                $sanitized[$key] = '[REDACTED]';
            } else {
                $sanitized[$key] = $this->redactRecursive($value);
            }
        }

        return $sanitized;
    }

    /**
     * Collect secret strings so WHMCS masks them from raw responses too.
     *
     * @param array<string, mixed>|null $body
     * @param mixed $decoded
     * @return array<int, string>
     */
    private function collectSecrets(?array $body, ?string $bearer, $decoded): array
    {
        $secrets = [];
        if ($bearer !== null && $bearer !== '') {
            $secrets[] = $bearer;
        }
        if ($this->password !== '') {
            $secrets[] = $this->password;
        }
        if ($this->apiToken !== '') {
            $secrets[] = $this->apiToken;
        }
        if (is_array($body) && isset($body['password']) && is_string($body['password'])) {
            $secrets[] = $body['password'];
        }
        if (is_array($decoded) && isset($decoded['token']) && is_string($decoded['token'])) {
            $secrets[] = $decoded['token'];
        }

        return $secrets;
    }
}
