<style>
.iopanel-whmcs {
    --iop-accent: #0a0a0a;
    --iop-accent-hover: #262626;
    --iop-slate: #171717;
    --iop-muted: #525252;
    --iop-border: #e5e5e5;
    --iop-bg: #ffffff;
    --iop-surface: #fafafa;
    --iop-success: #16a34a;
    --iop-warning: #d97706;
    --iop-danger: #dc2626;
    font-family: inherit;
    color: var(--iop-slate);
    margin-top: 18px;
}
.iopanel-whmcs .iop-card {
    background: var(--iop-bg);
    border: 1px solid var(--iop-border);
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 18px;
    box-shadow: 0 1px 2px rgba(10, 10, 10, 0.04);
}
.iopanel-whmcs .iop-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--iop-border);
    margin-bottom: 18px;
}
.iopanel-whmcs .iop-title-group {
    display: flex;
    align-items: center;
    gap: 12px;
}
.iopanel-whmcs .iop-domain {
    font-size: 1.2rem;
    font-weight: 700;
    margin: 0;
    line-height: 1.25;
}
.iopanel-whmcs .iop-domain a {
    color: var(--iop-slate);
    text-decoration: none;
}
.iopanel-whmcs .iop-domain a:hover {
    text-decoration: underline;
}
.iopanel-whmcs .iop-subtitle {
    font-size: 0.875rem;
    color: var(--iop-muted);
    margin-top: 3px;
}
.iopanel-whmcs .iop-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 0.78rem;
    font-weight: 600;
}
.iopanel-whmcs .iop-badge-active {
    background: #dcfce7;
    color: #166534;
}
.iopanel-whmcs .iop-badge-suspended {
    background: #fee2e2;
    color: #991b1b;
}
.iopanel-whmcs .iop-badge-neutral {
    background: #f5f5f5;
    color: #404040;
}
.iopanel-whmcs .iop-sso-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
.iopanel-whmcs .iop-sso-form {
    display: inline-block;
    margin: 0;
}
.iopanel-whmcs .iop-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 16px;
    border-radius: 8px;
    font-size: 0.875rem;
    font-weight: 600;
    border: 1px solid transparent;
    cursor: pointer;
    text-decoration: none;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.iopanel-whmcs .iop-btn-primary {
    background: var(--iop-accent);
    color: #ffffff;
}
.iopanel-whmcs .iop-btn-primary:hover {
    background: var(--iop-accent-hover);
    color: #ffffff;
}
.iopanel-whmcs .iop-btn-secondary {
    background: var(--iop-surface);
    color: var(--iop-slate);
    border-color: var(--iop-border);
}
.iopanel-whmcs .iop-btn-secondary:hover {
    background: #e5e5e5;
    color: var(--iop-slate);
}
.iopanel-whmcs .iop-btn-sm {
    padding: 5px 10px;
    font-size: 0.8rem;
}
.iopanel-whmcs .iop-grid-2 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 16px;
}
.iopanel-whmcs .iop-grid-4 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 12px;
}
.iopanel-whmcs .iop-stat-box {
    background: var(--iop-surface);
    border: 1px solid var(--iop-border);
    border-radius: 8px;
    padding: 14px;
}
.iopanel-whmcs .iop-stat-head {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 8px;
    margin-bottom: 8px;
    font-size: 0.875rem;
}
.iopanel-whmcs .iop-stat-label {
    font-weight: 600;
    color: var(--iop-slate);
}
.iopanel-whmcs .iop-stat-value {
    font-size: 0.82rem;
    color: var(--iop-muted);
}
.iopanel-whmcs .iop-progress {
    height: 8px;
    background: #e5e5e5;
    border-radius: 999px;
    overflow: hidden;
}
.iopanel-whmcs .iop-progress-bar {
    height: 100%;
    border-radius: 999px;
    background: var(--iop-accent);
    transition: width 0.3s ease;
}
.iopanel-whmcs .iop-progress-bar.is-warn {
    background: var(--iop-warning);
}
.iopanel-whmcs .iop-progress-bar.is-danger {
    background: var(--iop-danger);
}
.iopanel-whmcs .iop-quota-item {
    background: var(--iop-surface);
    border: 1px solid var(--iop-border);
    border-radius: 8px;
    padding: 11px 13px;
}
.iopanel-whmcs .iop-quota-name {
    font-size: 0.78rem;
    color: var(--iop-muted);
    margin-bottom: 4px;
}
.iopanel-whmcs .iop-quota-val {
    font-size: 1rem;
    font-weight: 700;
    color: var(--iop-slate);
}
.iopanel-whmcs .iop-quota-limit {
    font-size: 0.78rem;
    font-weight: 500;
    color: var(--iop-muted);
}
.iopanel-whmcs .iop-section-title {
    font-size: 1rem;
    font-weight: 700;
    margin: 0 0 14px 0;
    color: var(--iop-slate);
}
.iopanel-whmcs .iop-kv-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 10px 18px;
}
.iopanel-whmcs .iop-kv {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 8px 0;
    border-bottom: 1px dashed var(--iop-border);
}
.iopanel-whmcs .iop-kv-label {
    font-size: 0.76rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: var(--iop-muted);
}
.iopanel-whmcs .iop-kv-val {
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--iop-slate);
    word-break: break-all;
}
.iopanel-whmcs .iop-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
}
.iopanel-whmcs .iop-table th,
.iopanel-whmcs .iop-table td {
    padding: 9px 10px;
    border-bottom: 1px solid var(--iop-border);
    text-align: left;
    vertical-align: middle;
}
.iopanel-whmcs .iop-table th {
    font-size: 0.76rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: var(--iop-muted);
    background: var(--iop-surface);
}
.iopanel-whmcs .iop-form-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 10px;
    align-items: end;
}
.iopanel-whmcs .iop-field label {
    display: block;
    font-size: 0.8rem;
    font-weight: 600;
    margin-bottom: 4px;
    color: var(--iop-slate);
}
.iopanel-whmcs .iop-field input,
.iopanel-whmcs .iop-field select {
    width: 100%;
    padding: 7px 10px;
    border: 1px solid #d4d4d4;
    border-radius: 6px;
    font-size: 0.875rem;
    background: #ffffff;
    color: var(--iop-slate);
    box-sizing: border-box;
}
.iopanel-whmcs .iop-actions-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 10px;
}
</style>

{assign var="iopBaseUrl" value="clientarea.php?action=productdetails&id=`$serviceId`"}
{if isset($WEB_ROOT) && $WEB_ROOT}
    {assign var="iopBaseUrl" value="`$WEB_ROOT`/clientarea.php?action=productdetails&id=`$serviceId`"}
{/if}
{assign var="iopCsrf" value=$csrfToken}
{if isset($token) && $token}
    {assign var="iopCsrf" value=$token}
{/if}

<div class="iopanel-whmcs">

    {if $successMessage}
        <div class="alert alert-success" role="alert">
            <i class="fas fa-check-circle"></i> {$successMessage|escape}
        </div>
    {/if}

    {if $errorMessage}
        <div class="alert alert-danger" role="alert">
            <i class="fas fa-exclamation-triangle"></i> {$errorMessage|escape}
        </div>
    {/if}

    {if !$isActive && $suspensionReason}
        <div class="alert alert-warning" role="alert">
            <strong>Account Suspended:</strong> {$suspensionReason|escape}
        </div>
    {/if}

    {* Header & Primary One-Click SSO Actions *}
    <div class="iop-card">
        <div class="iop-header">
            <div class="iop-title-group">
                <div>
                    <h3 class="iop-domain">
                        {if $hasDomains}
                            <a href="https://{$primaryDomain|escape}" target="_blank" rel="noopener noreferrer">
                                {$primaryDomain|escape}
                            </a>
                        {else}
                            {$username|escape}
                        {/if}
                    </h3>
                    <div class="iop-subtitle">
                        Package: <strong>{$accountPackage|escape}</strong> &middot;
                        Username: <code>{$username|escape}</code>
                    </div>
                </div>
                {if $isActive}
                    <span class="iop-badge iop-badge-active">Active</span>
                {else}
                    <span class="iop-badge iop-badge-suspended">{$accountStatus|escape}</span>
                {/if}
            </div>

            {if $isActive}
                <div class="iop-sso-bar">
                    <a href="{$iopBaseUrl|escape}&amp;dosinglesignon=1" target="_blank" rel="noopener noreferrer" class="iop-btn iop-btn-primary">
                        <i class="fas fa-sign-in-alt"></i> Log in to ioPanel
                    </a>

                    <a href="{$iopBaseUrl|escape}&amp;modop=custom&amp;a=sso_webmail" target="_blank" rel="noopener noreferrer" class="iop-btn iop-btn-secondary">
                        <i class="fas fa-envelope"></i> Webmail
                    </a>

                    <a href="{$iopBaseUrl|escape}&amp;modop=custom&amp;a=sso_phpmyadmin" target="_blank" rel="noopener noreferrer" class="iop-btn iop-btn-secondary">
                        <i class="fas fa-database"></i> phpMyAdmin
                    </a>
                </div>
            {/if}
        </div>

        {* Disk & Bandwidth Gauges *}
        {if $hasStats}
            <div class="iop-grid-2" style="margin-bottom: 16px;">
                <div class="iop-stat-box">
                    <div class="iop-stat-head">
                        <span class="iop-stat-label"><i class="fas fa-hdd"></i> Disk Usage</span>
                        <span class="iop-stat-value">{$diskUsagePretty|escape} / {$diskLimitPretty|escape} ({$diskPercentage}%)</span>
                    </div>
                    <div class="iop-progress">
                        <div class="iop-progress-bar {if $diskPercentage >= 90}is-danger{elseif $diskPercentage >= 75}is-warn{/if}" style="width: {$diskPercentage}%;"></div>
                    </div>
                </div>

                <div class="iop-stat-box">
                    <div class="iop-stat-head">
                        <span class="iop-stat-label"><i class="fas fa-tachometer-alt"></i> Monthly Bandwidth</span>
                        <span class="iop-stat-value">{$bwUsagePretty|escape} / {$bwLimitPretty|escape} ({$bwPercentage}%)</span>
                    </div>
                    <div class="iop-progress">
                        <div class="iop-progress-bar {if $bwPercentage >= 90}is-danger{elseif $bwPercentage >= 75}is-warn{/if}" style="width: {$bwPercentage}%;"></div>
                    </div>
                </div>
            </div>

            {* Resource Quotas Grid *}
            <div class="iop-grid-4">
                {foreach from=$resourceQuotas item=quota}
                    <div class="iop-quota-item">
                        <div class="iop-quota-name">{$quota.label|escape}</div>
                        <div class="iop-quota-val">
                            {$quota.used|escape}
                            <span class="iop-quota-limit">/ {$quota.limit|escape}</span>
                        </div>
                    </div>
                {/foreach}
            </div>
        {/if}
    </div>

    {* Hosting & Server Connection Details *}
    <div class="iop-card">
        <h4 class="iop-section-title"><i class="fas fa-server"></i> Hosting Information</h4>
        <div class="iop-kv-list">
            <div class="iop-kv">
                <span class="iop-kv-label">Control Panel URL</span>
                <span class="iop-kv-val">
                    <a href="{$panelUrl|escape}" target="_blank" rel="noopener noreferrer">{$panelUrl|escape}</a>
                </span>
            </div>
            <div class="iop-kv">
                <span class="iop-kv-label">Server Hostname</span>
                <span class="iop-kv-val">{$serverHostname|escape}</span>
            </div>
            <div class="iop-kv">
                <span class="iop-kv-label">IPv4 Address</span>
                <span class="iop-kv-val">{if $accountIpv4}{$accountIpv4|escape}{else}N/A{/if}</span>
            </div>
            {if $accountIpv6}
                <div class="iop-kv">
                    <span class="iop-kv-label">IPv6 Address</span>
                    <span class="iop-kv-val">{$accountIpv6|escape}</span>
                </div>
            {/if}
            <div class="iop-kv">
                <span class="iop-kv-label">Home Directory</span>
                <span class="iop-kv-val"><code>{$accountHomeDir|escape}</code></span>
            </div>
            <div class="iop-kv">
                <span class="iop-kv-label">Features</span>
                <span class="iop-kv-val">
                    <span class="iop-badge {if $accountAutoSsl}iop-badge-active{else}iop-badge-neutral{/if}">AutoSSL: {if $accountAutoSsl}On{else}Off{/if}</span>
                    <span class="iop-badge {if $accountBackup}iop-badge-active{else}iop-badge-neutral{/if}">Backups: {if $accountBackup}On{else}Off{/if}</span>
                    <span class="iop-badge {if $accountSshEnabled}iop-badge-active{else}iop-badge-neutral{/if}">SSH: {if $accountSshEnabled}On{else}Off{/if}</span>
                </span>
            </div>
            {if $hasNameservers}
                <div class="iop-kv">
                    <span class="iop-kv-label">Nameservers</span>
                    <span class="iop-kv-val">{$nameserversCsv|escape}</span>
                </div>
            {/if}
        </div>
    </div>

    {* Self-Service Quick Tools *}
    {if $showQuickTools && $isActive}
        <div class="iop-card">
            <h4 class="iop-section-title"><i class="fas fa-bolt"></i> Quick Self-Service Tools</h4>
            <div class="iop-actions-row">
                <form method="post" action="{$iopBaseUrl|escape}" class="iop-sso-form">
                    {if $iopCsrf}<input type="hidden" name="token" value="{$iopCsrf|escape}">{/if}
                    <input type="hidden" name="iopanel_action" value="run_autossl">
                    <button type="submit" class="iop-btn iop-btn-secondary">
                        <i class="fas fa-lock"></i> Run AutoSSL Check
                    </button>
                </form>

                <form method="post" action="{$iopBaseUrl|escape}" class="iop-sso-form">
                    {if $iopCsrf}<input type="hidden" name="token" value="{$iopCsrf|escape}">{/if}
                    <input type="hidden" name="iopanel_action" value="create_backup">
                    <button type="submit" class="iop-btn iop-btn-secondary">
                        <i class="fas fa-archive"></i> Generate Full Backup
                    </button>
                </form>
            </div>

            {if $backupRunning}
                <div class="alert alert-info" style="margin-top: 12px; margin-bottom: 0;">
                    <i class="fas fa-spinner fa-spin"></i> A backup generation task ({$backupRunningDescription|escape}) is currently running in the background.
                </div>
            {elseif $backupsCount > 0}
                <p style="margin: 12px 0 0 0; color: #525252; font-size: 0.84rem;">
                    <i class="fas fa-check-circle" style="color:#16a34a;"></i>
                    {$backupsCount|escape} backup archive(s) ready in your ioPanel account{if $latestBackupFilename} (latest: <code>{$latestBackupFilename|escape}</code>{if $latestBackupSize}, {$latestBackupSize|escape}{/if}){/if}.
                </p>
            {/if}
        </div>

        {* Quick Email Manager *}
        <div class="iop-card">
            <h4 class="iop-section-title"><i class="fas fa-envelope-open-text"></i> Email Accounts</h4>

            {if $hasMailDomains}
                <form method="post" action="{$iopBaseUrl|escape}" style="margin-bottom: 18px;">
                    {if $iopCsrf}<input type="hidden" name="token" value="{$iopCsrf|escape}">{/if}
                    <input type="hidden" name="iopanel_action" value="create_email">
                    <div class="iop-form-row">
                        <div class="iop-field">
                            <label for="iop-email-user">Mailbox Username</label>
                            <input type="text" id="iop-email-user" name="email_user" placeholder="info" required autocomplete="off">
                        </div>
                        <div class="iop-field">
                            <label for="iop-email-domain">Domain</label>
                            <select id="iop-email-domain" name="email_domain">
                                {foreach from=$mailDomains item=md}
                                    <option value="{$md|escape}">@{$md|escape}</option>
                                {/foreach}
                            </select>
                        </div>
                        <div class="iop-field">
                            <label for="iop-email-pass">Password (8+ chars)</label>
                            <input type="password" id="iop-email-pass" name="email_password" minlength="8" maxlength="128" placeholder="Strong password" required autocomplete="new-password">
                        </div>
                        <div class="iop-field">
                            <label for="iop-email-quota">Quota (MB, 0 = Unlimited)</label>
                            <input type="number" id="iop-email-quota" name="email_quota" min="0" value="500">
                        </div>
                        <div>
                            <button type="submit" class="iop-btn iop-btn-primary" style="width:100%; justify-content:center;">
                                <i class="fas fa-plus"></i> Create Email
                            </button>
                        </div>
                    </div>
                </form>
            {/if}

            {if $hasEmailAccounts}
                <div class="table-responsive">
                    <table class="iop-table">
                        <thead>
                            <tr>
                                <th>Email Address</th>
                                <th>Storage Used</th>
                                <th style="text-align:right;">Webmail</th>
                            </tr>
                        </thead>
                        <tbody>
                            {foreach from=$emailAccounts item=mail}
                                <tr>
                                    <td><strong>{$mail.email|escape}</strong></td>
                                    <td>
                                        {$mail.quota_used_pretty|escape} / {$mail.quota_limit_pretty|escape}
                                    </td>
                                    <td style="text-align:right;">
                                        <form method="post" action="{$iopBaseUrl|escape}&amp;modop=custom&amp;a=sso_webmail" target="_blank" class="iop-sso-form">
                                            {if $iopCsrf}<input type="hidden" name="token" value="{$iopCsrf|escape}">{/if}
                                            <input type="hidden" name="mailbox" value="{$mail.email|escape}">
                                            <button type="submit" class="iop-btn iop-btn-secondary iop-btn-sm">
                                                <i class="fas fa-external-link-alt"></i> Open Webmail
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            {/foreach}
                        </tbody>
                    </table>
                </div>
            {else}
                <p style="margin:0; color:#525252; font-size:0.875rem;">No email accounts found yet.</p>
            {/if}
        </div>
    {/if}

</div>
