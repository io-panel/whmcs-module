<?php

declare(strict_types=1);

/**
 * ioPanel Provisioning (Server) Module for WHMCS (for ioPanel v2.0+).
 *
 * Place this directory at: <WHMCS_ROOT>/modules/servers/iopanel/
 *
 * @version 1.0.0
 * @see https://iopanel.io
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/IoPanelApi.php';

use WHMCS\Database\Capsule;
use WHMCS\Module\Server\IoPanel\IoPanelApi;

/**
 * Module metadata for WHMCS.
 *
 * @return array<string, mixed>
 */
function iopanel_MetaData(): array
{
    return [
        'DisplayName' => 'ioPanel',
        'APIVersion' => '1.1',
        'RequiresServer' => true,
        'DefaultNonSSLPort' => '2083',
        'DefaultSSLPort' => '2083',
        'ServiceSingleSignOnLabel' => 'Log in to ioPanel',
        'AdminSingleSignOnLabel' => 'Log in to ioPanel Admin',
        'ListAccountsUniqueIdentifierDisplayName' => 'Username',
        'ListAccountsUniqueIdentifierField' => 'username',
        'ListAccountsProductField' => 'configoption1',
    ];
}

/**
 * Product / Service Module Settings configuration options.
 *
 * @return array<string, array<string, mixed>>
 */
function iopanel_ConfigOptions(): array
{
    return [
        'Package Name' => [
            'Type' => 'text',
            'Size' => '32',
            'Default' => 'default',
            'Loader' => 'iopanel_GetPackages',
            'SimpleMode' => true,
            'Description' => 'Hosting package defined in ioPanel (auto-loaded from the assigned server).',
        ],
        'SSH Shell Access' => [
            'Type' => 'dropdown',
            'Options' => [
                'default' => 'Use Server Default',
                '/bin/false' => 'Disabled (/bin/false)',
                '/bin/bash' => 'Enabled (/bin/bash)',
            ],
            'Default' => 'default',
            'SimpleMode' => true,
            'Description' => 'Default login shell assigned to provisioned accounts.',
        ],
        'Enable Backups' => [
            'Type' => 'yesno',
            'Default' => 'yes',
            'SimpleMode' => true,
            'Description' => 'Include this account in ioPanel automated server backups.',
        ],
        'Enable AutoSSL' => [
            'Type' => 'yesno',
            'Default' => 'yes',
            'SimpleMode' => true,
            'Description' => 'Automatically provision and renew Let\'s Encrypt SSL certificates.',
        ],
        'Dedicated IPv4' => [
            'Type' => 'dropdown',
            'Options' => [
                'shared' => 'Shared Server IP (Default)',
                'auto' => 'Auto-Assign Available Dedicated IPv4',
            ],
            'Default' => 'shared',
            'Description' => 'Assign an unused dedicated IPv4 address from ioPanel during provisioning.',
        ],
        'Verify SSL Certificate' => [
            'Type' => 'yesno',
            'Default' => 'yes',
            'Description' => 'Verify the ioPanel server TLS certificate (disable only for self-signed dev servers).',
        ],
        'Client Area Quick Tools' => [
            'Type' => 'yesno',
            'Default' => 'yes',
            'Description' => 'Enable Email Quick-Create, Backup Trigger, AutoSSL, and Panel Shortcuts in Client Area.',
        ],
        'Username Prefix' => [
            'Type' => 'text',
            'Size' => '8',
            'Default' => '',
            'Description' => 'Optional lowercase alphanumeric prefix (max 4 chars) for generated usernames (total max 12 chars).',
        ],
    ];
}

/**
 * Dynamic package loader for WHMCS Product Module Settings.
 *
 * @param array<string, mixed> $params
 * @return array<string, string>
 */
function iopanel_GetPackages(array $params): array
{
    $api = new IoPanelApi($params);
    $packages = $api->listPackages();

    $options = [];
    foreach ($packages as $pkg) {
        $name = (string) ($pkg['name'] ?? '');
        if ($name === '') {
            continue;
        }
        $disk = isset($pkg['max_disk_limit'])
            ? ($pkg['max_disk_limit'] === 'unlimited' ? 'Unlimited Disk' : iopanel_formatBytes((float) $pkg['max_disk_limit']) . ' Disk')
            : '';
        $bw = isset($pkg['max_bandwidth_limit'])
            ? ($pkg['max_bandwidth_limit'] === 'unlimited' ? 'Unlimited BW' : iopanel_formatBytes((float) $pkg['max_bandwidth_limit']) . ' BW')
            : '';
        $meta = trim(implode(' / ', array_filter([$disk, $bw])));
        $options[$name] = $meta !== '' ? sprintf('%s (%s)', $name, $meta) : $name;
    }

    if (empty($options)) {
        $options['default'] = 'default';
    }

    return $options;
}

/**
 * Test connection to the ioPanel v2.0.0 server.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function iopanel_TestConnection(array $params): array
{
    try {
        $api = new IoPanelApi($params);
        $response = $api->getProfile();
        $profile = is_array($response['profile'] ?? null) ? $response['profile'] : [];

        if (empty($profile['username'])) {
            return [
                'success' => false,
                'error' => 'Connected to server, but response did not contain a valid ioPanel admin profile.',
            ];
        }

        return [
            'success' => true,
            'error' => '',
        ];
    } catch (\Throwable $e) {
        return [
            'success' => false,
            'error' => $e->getMessage(),
        ];
    }
}

/**
 * Provision a new hosting account in ioPanel.
 *
 * @param array<string, mixed> $params
 */
function iopanel_CreateAccount(array $params): string
{
    try {
        $api = new IoPanelApi($params);

        $email = strtolower(trim((string) ($params['clientsdetails']['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'A valid client email address is required to create an ioPanel account.';
        }

        // Normalize username to ioPanel v2.0.0 rules: lowercase alphanumeric, 3-12 chars
        $originalUsername = (string) ($params['username'] ?? '');
        $prefix = (string) ($params['configoption8'] ?? '');
        $username = iopanel_normalizeUsername($originalUsername, $email, $prefix);

        // Ensure password complies with ioPanel v2.0.0 rules: 8-128 chars, no \n \r \0 :
        $originalPassword = (string) ($params['password'] ?? '');
        $password = iopanel_ensureValidPassword($originalPassword);

        $package = iopanel_resolvePackage($params);
        $shell = iopanel_resolveShell($params);
        $backup = iopanel_resolveBoolOption($params, 'configoption3', 'Backups', true);
        $autoSsl = iopanel_resolveBoolOption($params, 'configoption4', 'AutoSSL', true);

        $payload = [
            'username' => $username,
            'password' => $password,
            'package' => $package,
            'email' => $email,
            'backup' => $backup,
            'auto_ssl' => $autoSsl,
        ];

        if ($shell !== null) {
            $payload['shell'] = $shell;
        }

        $api->createAccount($payload);

        // Optional dedicated IPv4 auto-assignment
        $assignedIp = '';
        $dedicatedIpMode = iopanel_resolveDedicatedIpMode($params);
        if ($dedicatedIpMode === 'auto') {
            $dedicatedIp = iopanel_findAvailableIpv4($api);
            if ($dedicatedIp !== null) {
                try {
                    $api->changeAccountIp($username, ['ip' => $dedicatedIp]);
                    $assignedIp = $dedicatedIp;
                } catch (\Throwable $ipErr) {
                    // Log non-fatal IP assignment issue; account itself is provisioned
                    if (function_exists('logModuleCall')) {
                        logModuleCall('iopanel', 'CreateAccount:DedicatedIP', ['username' => $username, 'ip' => $dedicatedIp], $ipErr->getMessage(), [], []);
                    }
                }
            }
        }

        // Fetch account details to capture assigned IPv4 if not already recorded
        if ($assignedIp === '') {
            try {
                $account = $api->getAccount($username);
                $assignedIp = (string) ($account['ipv4'] ?? '');
            } catch (\Throwable $ignored) {
                // Non-fatal
            }
        }

        // Persist any adjusted username, password, or assigned IP back to WHMCS
        $updates = [];
        if ($username !== $originalUsername) {
            $updates['username'] = $username;
        }
        if ($password !== $originalPassword) {
            $updates['password'] = $password;
        }
        if ($assignedIp !== '') {
            $updates['dedicatedip'] = $assignedIp;
        }
        if (!empty($updates)) {
            iopanel_saveServiceProperties($params, $updates);
        }

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Suspend an existing ioPanel account.
 *
 * @param array<string, mixed> $params
 */
function iopanel_SuspendAccount(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $reason = trim((string) ($params['suspendreason'] ?? ''));
        if ($reason === '') {
            $reason = 'Suspended via WHMCS';
        }

        $api = new IoPanelApi($params);
        $api->suspendAccount($username, $reason);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Unsuspend a suspended ioPanel account.
 *
 * @param array<string, mixed> $params
 */
function iopanel_UnsuspendAccount(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);

        $api = new IoPanelApi($params);
        $api->unsuspendAccount($username);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Permanently terminate an ioPanel account.
 *
 * @param array<string, mixed> $params
 */
function iopanel_TerminateAccount(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);

        $api = new IoPanelApi($params);
        $api->deleteAccount($username);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Change the password of an existing ioPanel account.
 *
 * @param array<string, mixed> $params
 */
function iopanel_ChangePassword(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $password = (string) ($params['password'] ?? '');

        $validationError = iopanel_validatePassword($password);
        if ($validationError !== null) {
            return $validationError;
        }

        $api = new IoPanelApi($params);
        $api->updateAccount($username, [
            'password' => $password,
        ]);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Upgrade or downgrade an ioPanel account's hosting package and options.
 *
 * @param array<string, mixed> $params
 */
function iopanel_ChangePackage(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $package = iopanel_resolvePackage($params);
        $shell = iopanel_resolveShell($params);
        $backup = iopanel_resolveBoolOption($params, 'configoption3', 'Backups', true);
        $autoSsl = iopanel_resolveBoolOption($params, 'configoption4', 'AutoSSL', true);

        $payload = [
            'package' => $package,
            'backup' => $backup,
            'auto_ssl' => $autoSsl,
        ];

        if ($shell !== null) {
            $payload['shell'] = $shell;
        }

        $api = new IoPanelApi($params);
        $api->updateAccount($username, $payload);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Service Single Sign-On (Client & Admin Service Details -> "Log in to ioPanel").
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function iopanel_ServiceSingleSignOn(array $params): array
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);
        $token = $api->getLoginToken($username, true);

        return [
            'success' => true,
            'redirectTo' => $api->buildUserSsoUrl($token),
        ];
    } catch (\Throwable $e) {
        return [
            'success' => false,
            'errorMsg' => $e->getMessage(),
        ];
    }
}

/**
 * Admin Single Sign-On (Setup -> Servers -> "Log in to ioPanel Admin").
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function iopanel_AdminSingleSignOn(array $params): array
{
    try {
        $api = new IoPanelApi($params);
        // Verify server connectivity before redirecting
        $api->getProfile();

        return [
            'success' => true,
            'redirectTo' => $api->getBaseUrl() . '/',
        ];
    } catch (\Throwable $e) {
        return [
            'success' => false,
            'errorMsg' => $e->getMessage(),
        ];
    }
}

/**
 * Direct button on WHMCS Setup -> Products/Services -> Servers page.
 *
 * @param array<string, mixed> $params
 */
function iopanel_AdminLink(array $params): string
{
    try {
        $api = new IoPanelApi($params);
        $url = htmlspecialchars($api->getBaseUrl() . '/', ENT_QUOTES, 'UTF-8');

        return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" class="btn btn-default btn-sm">'
            . '<i class="fas fa-external-link-alt"></i> Open ioPanel'
            . '</a>';
    } catch (\Throwable $e) {
        return '';
    }
}

/**
 * Synchronize Disk & Bandwidth usage for all accounts on this server (WHMCS Cron).
 *
 * @param array<string, mixed> $params
 */
function iopanel_UsageUpdate(array $params): void
{
    $serverId = (int) ($params['serverid'] ?? 0);
    if ($serverId <= 0 || !class_exists(Capsule::class)) {
        return;
    }

    try {
        $api = new IoPanelApi($params);
        $accounts = $api->listAccounts();

        foreach ($accounts as $account) {
            $username = (string) ($account['username'] ?? '');
            if ($username === '') {
                continue;
            }

            $diskUsedMb = iopanel_bytesToMb($account['disk_usage'] ?? 0);
            $diskLimitMb = iopanel_limitToMb($account['disk_usage_limit'] ?? 'unlimited');
            $bwUsedMb = iopanel_bytesToMb($account['bandwidth_usage'] ?? 0);
            $bwLimitMb = iopanel_limitToMb($account['bandwidth_usage_limit'] ?? 'unlimited');

            Capsule::table('tblhosting')
                ->where('server', $serverId)
                ->where('username', $username)
                ->whereIn('domainstatus', ['Active', 'Suspended'])
                ->update([
                    'diskusage' => $diskUsedMb,
                    'disklimit' => $diskLimitMb,
                    'bwusage' => $bwUsedMb,
                    'bwlimit' => $bwLimitMb,
                    'lastupdate' => Capsule::raw('now()'),
                ]);
        }
    } catch (\Throwable $e) {
        if (function_exists('logModuleCall')) {
            logModuleCall('iopanel', 'UsageUpdate', ['serverid' => $serverId], $e->getMessage(), [], []);
        }
    }
}

/**
 * List all accounts on the ioPanel server for WHMCS Server Sync / Account Import.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function iopanel_ListAccounts(array $params): array
{
    try {
        $api = new IoPanelApi($params);
        $accounts = $api->listAccounts();
        $list = [];

        foreach ($accounts as $account) {
            $username = (string) ($account['username'] ?? '');
            if ($username === '') {
                continue;
            }

            $statusRaw = strtolower((string) ($account['status'] ?? 'active'));
            $createdRaw = (string) ($account['created_at'] ?? '');
            $created = $createdRaw !== '' && strtotime($createdRaw) !== false
                ? date('Y-m-d H:i:s', strtotime($createdRaw))
                : date('Y-m-d H:i:s');

            $accountDomains = is_array($account['domains'] ?? null) ? $account['domains'] : [];
            $list[] = [
                'name' => $username,
                'email' => (string) ($account['email'] ?? ''),
                'username' => $username,
                'domain' => (string) ($accountDomains[0] ?? ''),
                'uniqueIdentifier' => $username,
                'product' => (string) ($account['package'] ?? 'default'),
                'primaryip' => (string) ($account['ipv4'] ?? ($params['serverip'] ?? '')),
                'created' => $created,
                'status' => $statusRaw === 'suspended' ? 'Suspended' : 'Active',
            ];
        }

        return [
            'success' => true,
            'accounts' => $list,
        ];
    } catch (\Throwable $e) {
        return [
            'success' => false,
            'error' => $e->getMessage(),
        ];
    }
}

// =============================================================================
// Admin Area Custom Actions & Live Service Tab Fields
// =============================================================================

/**
 * Custom buttons displayed on the WHMCS Admin Service Details page.
 *
 * @return array<string, string>
 */
function iopanel_AdminCustomButtonArray(): array
{
    return [
        'Run AutoSSL' => 'AdminRunAutoSSL',
        'Sync Usage Stats' => 'AdminSyncUsage',
        'Toggle SSH Shell' => 'AdminToggleShell',
        'Toggle Backups' => 'AdminToggleBackup',
        'Toggle AutoSSL' => 'AdminToggleAutoSSL',
    ];
}

/**
 * Admin Action: Trigger AutoSSL for this account.
 *
 * @param array<string, mixed> $params
 */
function iopanel_AdminRunAutoSSL(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);
        $api->runAutoSslForAccount($username);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Admin Action: Immediately synchronize Disk & Bandwidth metrics for this service.
 *
 * @param array<string, mixed> $params
 */
function iopanel_AdminSyncUsage(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $serviceId = (int) ($params['serviceid'] ?? 0);

        $api = new IoPanelApi($params);
        $stats = $api->getAccountStatistics($username);

        if ($serviceId > 0 && class_exists(Capsule::class)) {
            Capsule::table('tblhosting')
                ->where('id', $serviceId)
                ->update([
                    'diskusage' => iopanel_bytesToMb($stats['disk_usage'] ?? 0),
                    'disklimit' => iopanel_limitToMb($stats['disk_usage_limit'] ?? 'unlimited'),
                    'bwusage' => iopanel_bytesToMb($stats['bandwidth_usage'] ?? 0),
                    'bwlimit' => iopanel_limitToMb($stats['bandwidth_usage_limit'] ?? 'unlimited'),
                    'lastupdate' => Capsule::raw('now()'),
                ]);
        }

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Admin Action: Toggle SSH Shell between /bin/bash and /bin/false.
 *
 * @param array<string, mixed> $params
 */
function iopanel_AdminToggleShell(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);
        $account = $api->getAccount($username);
        $newShell = (($account['shell'] ?? '/bin/false') === '/bin/bash') ? '/bin/false' : '/bin/bash';
        $api->updateAccount($username, ['shell' => $newShell]);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Admin Action: Toggle automated backups on/off.
 *
 * @param array<string, mixed> $params
 */
function iopanel_AdminToggleBackup(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);
        $account = $api->getAccount($username);
        $newBackup = !((bool) ($account['backup'] ?? false));
        $api->updateAccount($username, ['backup' => $newBackup]);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Admin Action: Toggle AutoSSL on/off.
 *
 * @param array<string, mixed> $params
 */
function iopanel_AdminToggleAutoSSL(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);
        $account = $api->getAccount($username);
        $newAutoSsl = !((bool) ($account['auto_ssl'] ?? false));
        $api->updateAccount($username, ['auto_ssl' => $newAutoSsl]);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Live Account Overview & Inline Controls on the WHMCS Admin Service Details page.
 *
 * @param array<string, mixed> $params
 * @return array<string, string>
 */
function iopanel_AdminServicesTabFields(array $params): array
{
    $username = trim((string) ($params['username'] ?? ''));
    if ($username === '') {
        return [
            'ioPanel Account' => '<span class="text-muted">Not provisioned yet.</span>',
        ];
    }

    try {
        $api = new IoPanelApi($params);
        $account = $api->getAccount($username);
        $stats = [];
        try {
            $stats = $api->getAccountStatistics($username);
        } catch (\Throwable $ignored) {
            // Statistics may fail if token lacks optional scopes
        }

        $status = htmlspecialchars((string) ($account['status'] ?? 'Unknown'), ENT_QUOTES, 'UTF-8');
        $badgeClass = strtolower($status) === 'active' ? 'label-success' : 'label-danger';
        $statusHtml = '<span class="label ' . $badgeClass . '">' . $status . '</span>';

        if (!empty($account['suspension']['reason'])) {
            $reason = htmlspecialchars((string) $account['suspension']['reason'], ENT_QUOTES, 'UTF-8');
            $statusHtml .= ' <small class="text-danger">(' . $reason . ')</small>';
        }

        $ipv4 = (string) ($account['ipv4'] ?? '');
        $ipv6 = (string) ($account['ipv6'] ?? '');
        $shell = (string) ($account['shell'] ?? '/bin/false');
        $backup = !empty($account['backup']);
        $autoSsl = !empty($account['auto_ssl']);
        $accountDomains = is_array($account['domains'] ?? null) ? $account['domains'] : [];
        $domainsDisplay = !empty($accountDomains)
            ? htmlspecialchars(implode(', ', $accountDomains), ENT_QUOTES, 'UTF-8')
            : 'None';
        $homeDir = htmlspecialchars((string) ($account['home_dir'] ?? ''), ENT_QUOTES, 'UTF-8');
        $owner = htmlspecialchars((string) ($account['owner'] ?? 'root'), ENT_QUOTES, 'UTF-8');
        $pkg = htmlspecialchars((string) ($account['package'] ?? ''), ENT_QUOTES, 'UTF-8');

        // Build compact resource usage summary HTML
        $usageParts = [];
        if (!empty($stats)) {
            $usageParts[] = '<strong>Disk:</strong> ' . htmlspecialchars((string) ($stats['disk_usage_pretty'] ?? '0 B'), ENT_QUOTES, 'UTF-8')
                . ' / ' . htmlspecialchars((string) ($stats['disk_usage_limit_pretty'] ?? 'Unlimited'), ENT_QUOTES, 'UTF-8')
                . ' (' . (float) ($stats['disk_usage_percentage'] ?? 0) . '%)';
            $usageParts[] = '<strong>Bandwidth:</strong> ' . htmlspecialchars((string) ($stats['bandwidth_usage_pretty'] ?? '0 B'), ENT_QUOTES, 'UTF-8')
                . ' / ' . htmlspecialchars((string) ($stats['bandwidth_usage_limit_pretty'] ?? 'Unlimited'), ENT_QUOTES, 'UTF-8')
                . ' (' . (float) ($stats['bandwidth_usage_percentage'] ?? 0) . '%)';
            $usageParts[] = '<strong>Domains (Domains/Sub/Alias):</strong> '
                . (int) ($stats['domains_count'] ?? 0) . '/' . htmlspecialchars((string) ($stats['domains_limit'] ?? 'unlimited'), ENT_QUOTES, 'UTF-8') . ', '
                . (int) ($stats['subdomains_count'] ?? 0) . '/' . htmlspecialchars((string) ($stats['subdomains_limit'] ?? 'unlimited'), ENT_QUOTES, 'UTF-8') . ', '
                . (int) ($stats['alias_domains_count'] ?? 0) . '/' . htmlspecialchars((string) ($stats['alias_domains_limit'] ?? 'unlimited'), ENT_QUOTES, 'UTF-8');
            $usageParts[] = '<strong>Email:</strong> ' . (int) ($stats['email_accounts_count'] ?? 0) . '/' . htmlspecialchars((string) ($stats['email_accounts_limit'] ?? 'unlimited'), ENT_QUOTES, 'UTF-8')
                . ' | <strong>MySQL DBs:</strong> ' . (int) ($stats['mysql_databases_count'] ?? 0) . '/' . htmlspecialchars((string) ($stats['mysql_databases_limit'] ?? 'unlimited'), ENT_QUOTES, 'UTF-8')
                . ' | <strong>FTP:</strong> ' . (int) ($stats['ftp_accounts_count'] ?? 0) . '/' . htmlspecialchars((string) ($stats['ftp_accounts_limit'] ?? 'unlimited'), ENT_QUOTES, 'UTF-8')
                . ' | <strong>Node.js:</strong> ' . (int) ($stats['nodejs_apps_count'] ?? 0) . '/' . htmlspecialchars((string) ($stats['nodejs_apps_limit'] ?? 'unlimited'), ENT_QUOTES, 'UTF-8');
        }

        $fields = [
            'ioPanel Status' => $statusHtml . ' &nbsp;|&nbsp; <strong>Package:</strong> ' . $pkg
                . ' &nbsp;|&nbsp; <strong>Owner:</strong> ' . $owner
                . ' &nbsp;|&nbsp; <strong>Home:</strong> <code>' . $homeDir . '</code>',
            'ioPanel Domains' => '<code>' . $domainsDisplay . '</code>',
            'ioPanel Resource Usage' => !empty($usageParts)
                ? implode('<br>', $usageParts)
                : '<span class="text-muted">Statistics unavailable for current API token scope.</span>',
            'ioPanel Shell Access' => '<select name="iopanel_shell" class="form-control select-inline">'
                . '<option value="/bin/false"' . ($shell === '/bin/false' ? ' selected' : '') . '>Disabled (/bin/false)</option>'
                . '<option value="/bin/bash"' . ($shell === '/bin/bash' ? ' selected' : '') . '>Enabled (/bin/bash)</option>'
                . '</select>',
            'ioPanel Features' => '<label class="checkbox-inline" style="margin-right:15px;">'
                . '<input type="hidden" name="iopanel_fields_present" value="1">'
                . '<input type="checkbox" name="iopanel_backup" value="1"' . ($backup ? ' checked' : '') . '> Automated Backups'
                . '</label>'
                . '<label class="checkbox-inline">'
                . '<input type="checkbox" name="iopanel_auto_ssl" value="1"' . ($autoSsl ? ' checked' : '') . '> AutoSSL'
                . '</label>',
        ];

        // Optional IPv4 / IPv6 switcher (available to root admins with server:read)
        $ipDisplay = '<strong>IPv4:</strong> <code>' . htmlspecialchars($ipv4 !== '' ? $ipv4 : 'None', ENT_QUOTES, 'UTF-8') . '</code>'
            . ' &nbsp;|&nbsp; <strong>IPv6:</strong> <code>' . htmlspecialchars($ipv6 !== '' ? $ipv6 : 'None', ENT_QUOTES, 'UTF-8') . '</code>';

        try {
            $ips = $api->listIpAddresses();
            $ipv4Options = [];
            $ipv6Options = [];
            foreach ($ips as $ipRow) {
                $addr = (string) ($ipRow['public_address'] ?? ($ipRow['address'] ?? ''));
                $family = strtoupper((string) ($ipRow['family'] ?? ''));
                if ($addr === '') {
                    continue;
                }
                if ($family === 'IPV4') {
                    $ipv4Options[] = $addr;
                } elseif ($family === 'IPV6') {
                    $ipv6Options[] = $addr;
                }
            }

            if (count($ipv4Options) > 1 || !empty($ipv6Options)) {
                $selectors = '';
                if (!empty($ipv4Options)) {
                    $selectors .= '<label style="font-weight:normal;margin-right:10px;">IPv4: '
                        . '<select name="iopanel_ipv4" class="form-control select-inline">';
                    foreach (array_unique($ipv4Options) as $optIp) {
                        $sel = $optIp === $ipv4 ? ' selected' : '';
                        $esc = htmlspecialchars($optIp, ENT_QUOTES, 'UTF-8');
                        $selectors .= '<option value="' . $esc . '"' . $sel . '>' . $esc . '</option>';
                    }
                    $selectors .= '</select></label>';
                }
                if (!empty($ipv6Options)) {
                    $selectors .= '<label style="font-weight:normal;">IPv6: '
                        . '<select name="iopanel_ipv6" class="form-control select-inline">'
                        . '<option value="__unassign__"' . ($ipv6 === '' ? ' selected' : '') . '>None (Unassigned)</option>';
                    foreach (array_unique($ipv6Options) as $optIp6) {
                        $sel = $optIp6 === $ipv6 ? ' selected' : '';
                        $esc = htmlspecialchars($optIp6, ENT_QUOTES, 'UTF-8');
                        $selectors .= '<option value="' . $esc . '"' . $sel . '>' . $esc . '</option>';
                    }
                    $selectors .= '</select></label>';
                }
                $fields['ioPanel IP Assignment'] = $selectors;
            } else {
                $fields['ioPanel IP Assignment'] = $ipDisplay;
            }
        } catch (\Throwable $ignored) {
            $fields['ioPanel IP Assignment'] = $ipDisplay;
        }

        return $fields;
    } catch (\Throwable $e) {
        return [
            'ioPanel Account' => '<span class="text-danger">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</span>',
        ];
    }
}

/**
 * Save changes made in AdminServicesTabFields back to ioPanel.
 *
 * @param array<string, mixed> $params
 */
function iopanel_AdminServicesTabFieldsSave(array $params): void
{
    if (empty($_POST['iopanel_fields_present'])) {
        return;
    }

    $username = trim((string) ($params['username'] ?? ''));
    if ($username === '') {
        return;
    }

    try {
        $api = new IoPanelApi($params);
        $account = $api->getAccount($username);

        $updatePayload = [];

        $newShell = trim((string) ($_POST['iopanel_shell'] ?? ''));
        if (in_array($newShell, ['/bin/bash', '/bin/false'], true) && $newShell !== ($account['shell'] ?? '')) {
            $updatePayload['shell'] = $newShell;
        }

        $newBackup = !empty($_POST['iopanel_backup']);
        if ($newBackup !== ((bool) ($account['backup'] ?? false))) {
            $updatePayload['backup'] = $newBackup;
        }

        $newAutoSsl = !empty($_POST['iopanel_auto_ssl']);
        if ($newAutoSsl !== ((bool) ($account['auto_ssl'] ?? false))) {
            $updatePayload['auto_ssl'] = $newAutoSsl;
        }

        if (!empty($updatePayload)) {
            $api->updateAccount($username, $updatePayload);
        }

        // Handle IPv4 change if selector was submitted
        if (isset($_POST['iopanel_ipv4'])) {
            $newIpv4 = trim((string) $_POST['iopanel_ipv4']);
            if ($newIpv4 !== '' && filter_var($newIpv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $newIpv4 !== ($account['ipv4'] ?? '')) {
                $api->changeAccountIp($username, ['ip' => $newIpv4]);
                iopanel_saveServiceProperties($params, ['dedicatedip' => $newIpv4]);
            }
        }

        // Handle IPv6 assign/unassign if selector was submitted
        if (isset($_POST['iopanel_ipv6'])) {
            $newIpv6 = trim((string) $_POST['iopanel_ipv6']);
            $currentIpv6 = (string) ($account['ipv6'] ?? '');
            if ($newIpv6 === '__unassign__' && $currentIpv6 !== '') {
                $api->changeAccountIp($username, ['unassign_ipv6' => true]);
            } elseif ($newIpv6 !== '__unassign__' && filter_var($newIpv6, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && $newIpv6 !== $currentIpv6) {
                $api->changeAccountIp($username, ['ip' => $newIpv6]);
            }
        }
    } catch (\Throwable $e) {
        if (function_exists('logModuleCall')) {
            logModuleCall('iopanel', 'AdminServicesTabFieldsSave', ['username' => $username], $e->getMessage(), [], []);
        }
    }
}

// =============================================================================
// Client Area Actions & Dashboard
// =============================================================================

/**
 * Client Area sidebar / action buttons exposed via WHMCS.
 *
 * Note: "Log in to ioPanel" is provided natively by WHMCS via
 * `iopanel_ServiceSingleSignOn()` and `ServiceSingleSignOnLabel`, so only the
 * additional Webmail and phpMyAdmin SSO shortcuts are declared here to avoid
 * duplicate sidebar entries.
 *
 * @return array<string, string>
 */
function iopanel_ClientAreaCustomButtonArray(): array
{
    return [
        'Log in to Webmail' => 'sso_webmail',
        'Log in to phpMyAdmin' => 'sso_phpmyadmin',
    ];
}

/**
 * Additional Client Area module functions allowed to be invoked by the client.
 *
 * @return array<string, string>
 */
function iopanel_ClientAreaAllowedFunctions(): array
{
    return [
        'Log in to ioPanel' => 'sso_panel',
        'Log in to Webmail' => 'sso_webmail',
        'Log in to phpMyAdmin' => 'sso_phpmyadmin',
        'Run AutoSSL' => 'run_autossl',
        'Create Full Backup' => 'create_backup',
    ];
}

/**
 * Client Area SSO: Log in to ioPanel User Dashboard.
 *
 * @param array<string, mixed> $params
 */
function iopanel_sso_panel(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);
        $token = $api->getLoginToken($username, true);
        iopanel_redirectExternal($api->buildUserSsoUrl($token));

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Client Area SSO: Log in to Roundcube Webmail (mailbox-scoped temporary session).
 *
 * @param array<string, mixed> $params
 */
function iopanel_sso_webmail(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);

        $requestedEmail = strtolower(trim((string) ($_REQUEST['mailbox'] ?? '')));

        if ($requestedEmail !== '' && filter_var($requestedEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                $webmailToken = $api->createWebmailSession($username, $requestedEmail);
                iopanel_redirectExternal($api->buildWebmailSsoUrl($webmailToken));

                return 'success';
            } catch (\Throwable $ignored) {
                // Fall back to Roundcube login page if mailbox SSO session could not be created
            }
        }

        iopanel_redirectExternal($api->buildWebmailSsoUrl(null));

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Client Area SSO: Log in to phpMyAdmin directly.
 *
 * @param array<string, mixed> $params
 */
function iopanel_sso_phpmyadmin(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);
        $pmaToken = $api->createPhpMyAdminToken($username);
        iopanel_redirectExternal($api->buildPhpMyAdminSsoUrl($pmaToken));

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Client Area Action: Trigger AutoSSL for the client's account.
 *
 * @param array<string, mixed> $params
 */
function iopanel_run_autossl(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);
        $api->runAutoSslForAccount($username);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Client Area Action: Start an on-demand Full Account Backup in the background.
 *
 * @param array<string, mixed> $params
 */
function iopanel_create_backup(array $params): string
{
    try {
        $username = iopanel_requireUsername($params);
        $api = new IoPanelApi($params);
        $api->createUserFullBackup($username);

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Render the Client Area product overview page.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function iopanel_ClientArea(array $params): array
{
    $serviceId = (int) ($params['serviceid'] ?? 0);
    $username = trim((string) ($params['username'] ?? ''));
    $showQuickTools = iopanel_isOptionEnabled($params['configoption7'] ?? 'on', true);

    if ($username === '') {
        return [
            'tabOverviewModuleOutputTemplate' => 'templates/error.tpl',
            'templateVariables' => [
                'errorMessage' => 'Your hosting account has not been provisioned yet. Please contact support if this persists.',
                'serviceId' => $serviceId,
            ],
        ];
    }

    $successMessage = '';
    $errorMessage = '';

    try {
        $api = new IoPanelApi($params);

        // Handle inline Client Area POST actions (with CSRF validation)
        $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($requestMethod === 'POST' && !empty($_POST['iopanel_action'])) {
            if (function_exists('check_token')) {
                check_token('WHMCS.default');
            }

            $action = (string) $_POST['iopanel_action'];

            if ($action === 'sso_panel') {
                $token = $api->getLoginToken($username, true);
                iopanel_redirectExternal($api->buildUserSsoUrl($token));
            } elseif ($action === 'sso_phpmyadmin') {
                $pmaToken = $api->createPhpMyAdminToken($username);
                iopanel_redirectExternal($api->buildPhpMyAdminSsoUrl($pmaToken));
            } elseif ($action === 'sso_webmail') {
                $mailbox = strtolower(trim((string) ($_POST['mailbox'] ?? '')));
                try {
                    $wmToken = ($mailbox !== '' && filter_var($mailbox, FILTER_VALIDATE_EMAIL))
                        ? $api->createWebmailSession($username, $mailbox)
                        : null;
                    iopanel_redirectExternal($api->buildWebmailSsoUrl($wmToken));
                } catch (\Throwable $ignored) {
                    iopanel_redirectExternal($api->buildWebmailSsoUrl(null));
                }
            } elseif ($action === 'create_email' && $showQuickTools) {
                $localPart = strtolower(trim((string) ($_POST['email_user'] ?? '')));
                $emailDomain = strtolower(trim((string) ($_POST['email_domain'] ?? '')));
                $emailPassword = (string) ($_POST['email_password'] ?? '');
                $emailQuota = max(0, (int) ($_POST['email_quota'] ?? 0));

                if ($localPart === '' || !preg_match('/^[a-z0-9._+-]+$/', $localPart)) {
                    $errorMessage = 'Please enter a valid email username (letters, numbers, dots, hyphens, underscores).';
                } elseif ($emailDomain === '') {
                    $errorMessage = 'Please select a valid domain for the email account.';
                } elseif (strlen($emailPassword) < 8 || strlen($emailPassword) > 128) {
                    $errorMessage = 'Email password must be between 8 and 128 characters.';
                } else {
                    try {
                        $fullEmail = $localPart . '@' . $emailDomain;
                        $api->createEmailAccount($username, $fullEmail, $emailPassword, $emailQuota);
                        $successMessage = 'Email account ' . $fullEmail . ' has been created successfully.';
                    } catch (\Throwable $e) {
                        $errorMessage = $e->getMessage();
                    }
                }
            } elseif ($action === 'run_autossl' && $showQuickTools) {
                try {
                    $res = $api->runAutoSslForAccount($username);
                    $successMessage = (string) ($res['message'] ?? 'AutoSSL check has been started in the background for your account.');
                } catch (\Throwable $e) {
                    $errorMessage = $e->getMessage();
                }
            } elseif ($action === 'create_backup' && $showQuickTools) {
                try {
                    $res = $api->createUserFullBackup($username);
                    $successMessage = (string) ($res['message'] ?? 'Full account backup generation has been started in the background.');
                } catch (\Throwable $e) {
                    $errorMessage = $e->getMessage();
                }
            }
        }

        // Load account overview & live usage statistics
        $account = $api->getAccount($username);
        $stats = [];
        try {
            $stats = $api->getAccountStatistics($username);
        } catch (\Throwable $ignored) {
            // Optional if API token scope is restricted
        }

        // Nameservers: prefer live ioPanel nameservers, fall back to WHMCS server config
        $nameservers = [];
        try {
            $nameservers = $api->getNameservers();
        } catch (\Throwable $ignored) {
            // Fallback below
        }
        if (empty($nameservers)) {
            for ($i = 1; $i <= 5; $i++) {
                $ns = trim((string) ($params['servernameserver' . $i] ?? ''));
                if ($ns !== '') {
                    $nameservers[] = $ns;
                }
            }
        }

        // Optional quick-tool datasets (only when account is Active & quick tools enabled)
        $mailDomains = [];
        $rawEmailAccounts = [];
        $backupInfo = null;
        $accountStatus = (string) ($account['status'] ?? 'Active');
        $isActive = strtolower($accountStatus) === 'active';

        if ($showQuickTools && $isActive) {
            try {
                $domains = $api->listUserDomains($username);
                foreach ($domains as $d) {
                    if (($d['type'] ?? '') !== 'alias' && !empty($d['domain'])) {
                        $mailDomains[] = (string) $d['domain'];
                    }
                }
            } catch (\Throwable $ignored) {
                // Fallback to account domains
            }
            if (empty($mailDomains) && !empty($account['domains']) && is_array($account['domains'])) {
                $mailDomains = array_values(array_map('strval', $account['domains']));
            }

            try {
                $rawEmailAccounts = $api->listEmailAccounts($username);
            } catch (\Throwable $ignored) {
                $rawEmailAccounts = [];
            }

            try {
                $backupInfo = $api->getUserBackups($username);
            } catch (\Throwable $ignored) {
                $backupInfo = null;
            }
        }

        // Normalize email rows so Smarty 4/5 templates need zero PHP-function modifiers
        $emailAccounts = [];
        foreach ($rawEmailAccounts as $mail) {
            if (!is_array($mail) || empty($mail['email'])) {
                continue;
            }
            $quotaVal = isset($mail['quota']) && is_numeric($mail['quota']) ? (int) $mail['quota'] : 0;
            $emailAccounts[] = [
                'email' => (string) $mail['email'],
                'quota_used_pretty' => (string) (!empty($mail['quota_used_pretty']) ? $mail['quota_used_pretty'] : '0 B'),
                'quota_limit_pretty' => $quotaVal > 0 ? ($quotaVal . ' MB') : 'Unlimited',
            ];
        }

        // Normalize backup state cleanly for Smarty 4/5 templates
        $backupJob = is_array($backupInfo['job'] ?? null) ? $backupInfo['job'] : [];
        $backupRunning = strtolower((string) ($backupJob['status'] ?? '')) === 'running';
        $backupRunningDescription = (string) ($backupJob['description'] ?? 'Full account backup');
        $backupsList = is_array($backupInfo['backups'] ?? null) ? array_values($backupInfo['backups']) : [];
        $backupsCount = count($backupsList);
        $latestBackup = ($backupsCount > 0 && is_array($backupsList[0])) ? $backupsList[0] : [];
        $latestBackupFilename = (string) ($latestBackup['filename'] ?? '');
        $latestBackupSize = (string) ($latestBackup['size_pretty'] ?? '');

        // Normalize statistics for template rendering
        $diskPct = min(100, max(0, round((float) ($stats['disk_usage_percentage'] ?? 0), 1)));
        $bwPct = min(100, max(0, round((float) ($stats['bandwidth_usage_percentage'] ?? 0), 1)));

        $resourceQuotas = [
            [
                'label' => 'Domains',
                'used' => (int) ($stats['domains_count'] ?? 0),
                'limit' => iopanel_formatLimitLabel($stats['domains_limit'] ?? 'unlimited'),
            ],
            [
                'label' => 'Subdomains',
                'used' => (int) ($stats['subdomains_count'] ?? 0),
                'limit' => iopanel_formatLimitLabel($stats['subdomains_limit'] ?? 'unlimited'),
            ],
            [
                'label' => 'Alias Domains',
                'used' => (int) ($stats['alias_domains_count'] ?? 0),
                'limit' => iopanel_formatLimitLabel($stats['alias_domains_limit'] ?? 'unlimited'),
            ],
            [
                'label' => 'Email Accounts',
                'used' => (int) ($stats['email_accounts_count'] ?? 0),
                'limit' => iopanel_formatLimitLabel($stats['email_accounts_limit'] ?? 'unlimited'),
            ],
            [
                'label' => 'MySQL Databases',
                'used' => (int) ($stats['mysql_databases_count'] ?? 0),
                'limit' => iopanel_formatLimitLabel($stats['mysql_databases_limit'] ?? 'unlimited'),
            ],
            [
                'label' => 'MySQL Users',
                'used' => (int) ($stats['mysql_users_count'] ?? 0),
                'limit' => iopanel_formatLimitLabel($stats['mysql_users_limit'] ?? 'unlimited'),
            ],
            [
                'label' => 'FTP Accounts',
                'used' => (int) ($stats['ftp_accounts_count'] ?? 0),
                'limit' => iopanel_formatLimitLabel($stats['ftp_accounts_limit'] ?? 'unlimited'),
            ],
            [
                'label' => 'Node.js Apps',
                'used' => (int) ($stats['nodejs_apps_count'] ?? 0),
                'limit' => iopanel_formatLimitLabel($stats['nodejs_apps_limit'] ?? 'unlimited'),
            ],
        ];

        $panelUrl = $api->getBaseUrl();
        $accountDomains = is_array($account['domains'] ?? null)
            ? array_values(array_filter(array_map('strval', $account['domains'])))
            : [];
        $suspensionData = is_array($account['suspension'] ?? null) ? $account['suspension'] : [];
        $suspensionReason = trim((string) ($suspensionData['reason'] ?? ''));

        return [
            'tabOverviewModuleOutputTemplate' => 'templates/overview.tpl',
            'templateVariables' => [
                'serviceId' => $serviceId,
                'panelUrl' => $panelUrl,
                'account' => $account,
                'accountPackage' => (string) ($account['package'] ?? 'default'),
                'accountStatus' => $accountStatus,
                'suspensionReason' => $suspensionReason,
                'accountIpv4' => (string) ($account['ipv4'] ?? ''),
                'accountIpv6' => (string) ($account['ipv6'] ?? ''),
                'accountHomeDir' => (string) ($account['home_dir'] ?? ''),
                'accountAutoSsl' => !empty($account['auto_ssl']),
                'accountBackup' => !empty($account['backup']),
                'accountSshEnabled' => ((string) ($account['shell'] ?? '/bin/false')) === '/bin/bash',
                'isActive' => $isActive,
                'domains' => $accountDomains,
                'hasDomains' => count($accountDomains) > 0,
                'primaryDomain' => $accountDomains[0] ?? '',
                'username' => $username,
                'serverHostname' => (string) (!empty($params['serverhostname']) ? $params['serverhostname'] : ($params['serverip'] ?? '')),
                'nameservers' => $nameservers,
                'hasNameservers' => count($nameservers) > 0,
                'nameserversCsv' => implode(', ', $nameservers),
                'stats' => $stats,
                'hasStats' => !empty($stats),
                'diskUsagePretty' => (string) ($stats['disk_usage_pretty'] ?? '0 B'),
                'diskLimitPretty' => iopanel_formatLimitLabel($stats['disk_usage_limit_pretty'] ?? 'Unlimited'),
                'diskPercentage' => $diskPct,
                'bwUsagePretty' => (string) ($stats['bandwidth_usage_pretty'] ?? '0 B'),
                'bwLimitPretty' => iopanel_formatLimitLabel($stats['bandwidth_usage_limit_pretty'] ?? 'Unlimited'),
                'bwPercentage' => $bwPct,
                'resourceQuotas' => $resourceQuotas,
                'showQuickTools' => $showQuickTools,
                'mailDomains' => $mailDomains,
                'hasMailDomains' => count($mailDomains) > 0,
                'emailAccounts' => $emailAccounts,
                'hasEmailAccounts' => count($emailAccounts) > 0,
                'backupRunning' => $backupRunning,
                'backupRunningDescription' => $backupRunningDescription,
                'backupsCount' => $backupsCount,
                'latestBackupFilename' => $latestBackupFilename,
                'latestBackupSize' => $latestBackupSize,
                'successMessage' => $successMessage,
                'errorMessage' => $errorMessage,
                'csrfToken' => function_exists('generate_token') ? (string) generate_token('plain') : '',
            ],
        ];
    } catch (\Throwable $e) {
        return [
            'tabOverviewModuleOutputTemplate' => 'templates/error.tpl',
            'templateVariables' => [
                'errorMessage' => $e->getMessage(),
                'serviceId' => $serviceId,
            ],
        ];
    }
}

// =============================================================================
// Internal Helpers
// =============================================================================

/**
 * Require and return a clean lowercase username from WHMCS params.
 *
 * @param array<string, mixed> $params
 */
function iopanel_requireUsername(array $params): string
{
    $username = strtolower(trim((string) ($params['username'] ?? '')));
    if ($username === '') {
        throw new \RuntimeException('Service username is missing.');
    }

    return $username;
}

/**
 * Normalize a username to strictly match ioPanel v2.0.0 rules:
 * lowercase alphanumeric, 3-12 characters, starting with a letter.
 */
function iopanel_normalizeUsername(string $rawUsername, string $email, string $prefix = ''): string
{
    $cleanPrefix = substr((string) preg_replace('/[^a-z0-9]/', '', strtolower($prefix)), 0, 4);
    $cleanUser = (string) preg_replace('/[^a-z0-9]/', '', strtolower($rawUsername));

    if ($cleanUser === '') {
        $emailLocal = explode('@', strtolower($email))[0] ?? 'user';
        $cleanUser = (string) preg_replace('/[^a-z0-9]/', '', $emailLocal);
    }

    if ($cleanPrefix !== '' && strpos($cleanUser, $cleanPrefix) !== 0) {
        $cleanUser = $cleanPrefix . $cleanUser;
    }

    // Linux useradd safety: ensure username starts with a lowercase ASCII letter
    if ($cleanUser === '' || !ctype_alpha($cleanUser[0])) {
        $cleanUser = 'u' . $cleanUser;
    }

    $cleanUser = substr($cleanUser, 0, 12);

    while (strlen($cleanUser) < 3) {
        $cleanUser .= (string) random_int(0, 9);
    }

    return $cleanUser;
}

/**
 * Validate a password against ioPanel v2.0.0 constraints (8-128 chars, no \n \r \0 :).
 */
function iopanel_validatePassword(string $password): ?string
{
    $len = strlen($password);
    if ($len < 8 || $len > 128) {
        return 'Password must be between 8 and 128 characters.';
    }
    if (preg_match('/[\n\r\0:]/', $password)) {
        return 'Password cannot contain colons (:) or control characters.';
    }

    return null;
}

/**
 * Ensure a provisioning password meets ioPanel v2.0.0 rules, generating or
 * sanitizing if WHMCS supplied an empty or non-compliant password.
 */
function iopanel_ensureValidPassword(string $password): string
{
    if (iopanel_validatePassword($password) === null) {
        return $password;
    }

    // Remove disallowed chars if present
    $sanitized = (string) preg_replace('/[\n\r\0:]/', '', $password);
    if (strlen($sanitized) >= 8 && strlen($sanitized) <= 128) {
        return $sanitized;
    }

    // Generate a strong 16-character compliant password
    $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*_-';
    $maxIdx = strlen($alphabet) - 1;
    $generated = '';
    for ($i = 0; $i < 16; $i++) {
        $generated .= $alphabet[random_int(0, $maxIdx)];
    }

    return $generated;
}

/**
 * Resolve hosting package name (Configurable Option "Package" overrides configoption1).
 *
 * @param array<string, mixed> $params
 */
function iopanel_resolvePackage(array $params): string
{
    $configOptions = is_array($params['configoptions'] ?? null) ? $params['configoptions'] : [];
    foreach ($configOptions as $key => $val) {
        if (strcasecmp((string) $key, 'Package') === 0 && trim((string) $val) !== '') {
            return trim((string) $val);
        }
    }

    $pkg = trim((string) ($params['configoption1'] ?? ''));

    return $pkg !== '' ? $pkg : 'default';
}

/**
 * Resolve SSH shell setting (returns '/bin/bash', '/bin/false', or null for server default).
 *
 * @param array<string, mixed> $params
 */
function iopanel_resolveShell(array $params): ?string
{
    $configOptions = is_array($params['configoptions'] ?? null) ? $params['configoptions'] : [];
    foreach ($configOptions as $key => $val) {
        if (in_array(strtolower((string) $key), ['ssh', 'ssh access', 'shell', 'shell access'], true)) {
            $v = strtolower(trim((string) $val));
            if (in_array($v, ['1', 'yes', 'on', 'true', 'enabled', '/bin/bash'], true)) {
                return '/bin/bash';
            }
            if (in_array($v, ['0', 'no', 'off', 'false', 'disabled', '/bin/false'], true)) {
                return '/bin/false';
            }
        }
    }

    $opt = trim((string) ($params['configoption2'] ?? 'default'));
    if (in_array($opt, ['/bin/bash', '/bin/false'], true)) {
        return $opt;
    }

    return null;
}

/**
 * Resolve a boolean product option with optional WHMCS Configurable Option override.
 *
 * @param array<string, mixed> $params
 */
function iopanel_resolveBoolOption(array $params, string $configKey, string $configurableName, bool $default): bool
{
    $configOptions = is_array($params['configoptions'] ?? null) ? $params['configoptions'] : [];
    foreach ($configOptions as $key => $val) {
        if (strcasecmp((string) $key, $configurableName) === 0) {
            return iopanel_isOptionEnabled($val, $default);
        }
    }

    if (!array_key_exists($configKey, $params)) {
        return $default;
    }

    return iopanel_isOptionEnabled($params[$configKey], $default);
}

/**
 * Resolve dedicated IPv4 assignment mode ('shared' or 'auto').
 *
 * @param array<string, mixed> $params
 */
function iopanel_resolveDedicatedIpMode(array $params): string
{
    $configOptions = is_array($params['configoptions'] ?? null) ? $params['configoptions'] : [];
    foreach ($configOptions as $key => $val) {
        if (in_array(strtolower((string) $key), ['dedicated ip', 'dedicated ipv4'], true)) {
            if (iopanel_isOptionEnabled($val, false)) {
                return 'auto';
            }
        }
    }

    return ((string) ($params['configoption5'] ?? 'shared') === 'auto') ? 'auto' : 'shared';
}

/**
 * Find the first unassigned (available) IPv4 address bound to the ioPanel server.
 */
function iopanel_findAvailableIpv4(IoPanelApi $api): ?string
{
    try {
        $usages = $api->getIpUsage();
        foreach ($usages as $ip) {
            if (
                strtoupper((string) ($ip['family'] ?? '')) === 'IPV4'
                && strtolower((string) ($ip['ip_type'] ?? '')) === 'available'
                && empty($ip['is_shared'])
            ) {
                $addr = (string) ($ip['public_address'] ?? ($ip['address'] ?? ''));
                if ($addr !== '' && filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    return $addr;
                }
            }
        }
    } catch (\Throwable $ignored) {
        // Unavailable endpoint
    }

    return null;
}

/**
 * Persist updated properties (username, password, dedicatedip) back to WHMCS service.
 *
 * @param array<string, mixed> $params
 * @param array<string, string> $properties
 */
function iopanel_saveServiceProperties(array $params, array $properties): void
{
    if (
        isset($params['model'])
        && is_object($params['model'])
        && isset($params['model']->serviceProperties)
        && is_object($params['model']->serviceProperties)
        && method_exists($params['model']->serviceProperties, 'save')
    ) {
        $params['model']->serviceProperties->save($properties);

        return;
    }

    $serviceId = (int) ($params['serviceid'] ?? 0);
    if ($serviceId <= 0 || !class_exists(Capsule::class)) {
        return;
    }

    $dbUpdate = [];
    if (isset($properties['username'])) {
        $dbUpdate['username'] = $properties['username'];
    }
    if (isset($properties['dedicatedip'])) {
        $dbUpdate['dedicatedip'] = $properties['dedicatedip'];
    }
    if (isset($properties['password']) && function_exists('encrypt')) {
        $dbUpdate['password'] = encrypt($properties['password']);
    }

    if (!empty($dbUpdate)) {
        Capsule::table('tblhosting')->where('id', $serviceId)->update($dbUpdate);
    }
}

/**
 * Interpret WHMCS yes/no checkbox or configurable option values as boolean.
 *
 * @param mixed $value
 */
function iopanel_isOptionEnabled($value, bool $default = false): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if ($value === null) {
        return $default;
    }
    $normalized = strtolower(trim((string) $value));
    if (in_array($normalized, ['1', 'on', 'yes', 'true', 'enabled'], true)) {
        return true;
    }
    if (in_array($normalized, ['0', 'off', 'no', 'false', 'disabled', ''], true)) {
        return false;
    }

    return $default;
}

/**
 * Convert bytes to MB (rounded to 2 decimals) for WHMCS usage tables.
 *
 * @param mixed $bytes
 */
function iopanel_bytesToMb($bytes): float
{
    $num = is_numeric($bytes) ? (float) $bytes : 0.0;

    return round(max(0.0, $num) / 1048576, 2);
}

/**
 * Convert an ioPanel byte limit (or 'unlimited') to WHMCS MB limit (0 = unlimited).
 *
 * @param mixed $limit
 */
function iopanel_limitToMb($limit): float
{
    if ($limit === 'unlimited' || $limit === null || $limit === '' || !is_numeric($limit)) {
        return 0.0;
    }

    return round(max(0.0, (float) $limit) / 1048576, 2);
}

/**
 * Format bytes to a human-readable string for package dropdown labels.
 */
function iopanel_formatBytes(float $bytes): string
{
    if ($bytes <= 0) {
        return '0 MB';
    }
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $pow = (int) floor(log($bytes, 1024));
    $pow = min($pow, count($units) - 1);
    $val = $bytes / (1024 ** $pow);

    return round($val, $val >= 10 ? 0 : 1) . ' ' . $units[$pow];
}

/**
 * Format a resource limit label nicely (capitalizing 'Unlimited').
 *
 * @param mixed $limit
 */
function iopanel_formatLimitLabel($limit): string
{
    $str = trim((string) $limit);
    if ($str === '' || strcasecmp($str, 'unlimited') === 0) {
        return 'Unlimited';
    }

    return $str;
}

/**
 * Issue a safe external redirect and terminate execution.
 *
 * Uses an HTTP 302 Location redirect when headers have not yet been sent, or
 * falls back cleanly to an HTML meta-refresh / JS redirect if output buffering
 * or theme headers have already flushed.
 */
function iopanel_redirectExternal(string $url): void
{
    if (!preg_match('#^https?://#i', $url)) {
        throw new \RuntimeException('Invalid redirect URL.');
    }

    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Location: ' . $url, true, 302);
        exit;
    }

    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $jsUrl = json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
        . '<meta http-equiv="refresh" content="0;url=' . $safeUrl . '">'
        . '<title>Redirecting to ioPanel...</title></head><body>'
        . '<p>Redirecting to <a href="' . $safeUrl . '">ioPanel</a>...</p>'
        . '<script>window.location.replace(' . $jsUrl . ');</script>'
        . '</body></html>';
    exit;
}
