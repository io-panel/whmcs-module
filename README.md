# ioPanel WHMCS Provisioning Module (v1.0.0)

Official WHMCS Server / Provisioning Module for **ioPanel** (`v2.0+`).

## Requirements

- **ioPanel**: `v2.0+` (listening on port `2083` over HTTPS by default)
- **WHMCS**: `7.10+`, `8.x`, and `9.x` (Smarty 3 & Smarty 4 compatible)
- **PHP**: `7.4` to `8.3` with `curl` and `json` extensions enabled

## Installation

1. Download the `v1.0.0` release or clone this repository and copy the `modules/servers/iopanel` directory into your WHMCS installation's `modules/servers/` folder:

   ```text
   <WHMCS_ROOT>/modules/servers/iopanel/
   ├── hooks.php
   ├── iopanel.php
   ├── logo.svg
   ├── whmcs.json
   ├── lib/
   │   └── IoPanelApi.php
   └── templates/
       ├── error.tpl
       └── overview.tpl
   ```

2. Ensure your web server has read permissions on all files inside `<WHMCS_ROOT>/modules/servers/iopanel/`.

## Step 1: Create a Scoped Admin API Token in ioPanel (Recommended)

In ioPanel, navigate to **Admin Panel -> Development -> Manage API Tokens** (`/admin/development/api-tokens`) and create an Admin API token (prefixed `iop_adm_...`).

- **Recommended scopes for full functionality**:
  - `accounts:write` (includes `accounts:read`, account creation, suspend/unsuspend, terminate, password/package updates, usage statistics, and user SSO `login_token`)
  - `packages:read` (live package dropdown in WHMCS Product Setup)
  - `ssl:write` (Run AutoSSL from WHMCS Admin & Client Area)
  - `server:read` (live nameservers, IPv4/IPv6 addresses, and dedicated IP auto-assignment)
- Or select `*` (Full Access) for root automation.

> Using a scoped `iop_adm_*` API token works seamlessly even when **Two-Factor Authentication (2FA)** is enabled on the ioPanel root account.

## Step 2: Add Your Server in WHMCS

Navigate to **System Settings -> Servers -> Add New Server** (click **Go to Advanced Mode**):

| WHMCS Field | Value |
| --- | --- |
| **Module** | `ioPanel` |
| **Hostname** | Your ioPanel server FQDN (e.g., `panel.example.com`) |
| **IP Address** | Server primary IPv4 address |
| **Username** | `root` |
| **Password** | Leave blank when using an API Token (or enter root password for JWT login fallback without 2FA) |
| **Access Hash** | Paste your ioPanel Admin API Token (`iop_adm_...`) |
| **Secure** | Checked (`HTTPS`, port `2083`) |
| **Port Override** | Leave blank for default `2083`, or enter your custom port |

Click **Test Connection** to verify API connectivity and license status.

## Step 3: Configure Products / Services

Navigate to **System Settings -> Products/Services -> Edit Product -> Module Settings**:

1. Set **Module Name** to `ioPanel` and select your Server Group.
2. Choose the **Package Name** from the auto-loaded ioPanel package dropdown.
3. Configure product defaults:
   - **SSH Shell Access** (`Use Server Default`, `/bin/false`, or `/bin/bash`)
   - **Enable Backups** (`Yes` / `No`)
   - **Enable AutoSSL** (`Yes` / `No`)
   - **Dedicated IPv4** (`Shared Server IP` or `Auto-Assign Available Dedicated IPv4`)
   - **Verify SSL Certificate** (`Yes` recommended; disable only for self-signed dev servers)
   - **Client Area Quick Tools** (`Yes` / `No`)
   - **Username Prefix** (optional, up to 4 lowercase alphanumeric characters)

> Note: ioPanel accounts are domainless by design (no legacy primary domain is required during provisioning). Clients can add and remove domains anytime inside their ioPanel User Panel.

### Optional WHMCS Configurable Options

Override product defaults per order using WHMCS Configurable Options with these exact names (case-insensitive):

- `Package`: Overrides the ioPanel hosting package name
- `SSH Access` (or `SSH` / `Shell Access`): Yes/No or `/bin/bash` vs `/bin/false`
- `Backups`: Yes/No
- `AutoSSL`: Yes/No
- `Dedicated IP` (or `Dedicated IPv4`): Yes/No (auto-assigns an available dedicated IPv4 from ioPanel)

## Features Included

### Core Provisioning Lifecycle
- **Create Account** (`POST /api/admin/accounts`) with automatic username normalization (3-12 lowercase alphanumeric chars starting with a letter) and password compliance (8-128 chars, no `:` or control chars), syncing any normalized values and assigned IP back to WHMCS.
- **Suspend / Unsuspend Account** (`POST /api/admin/accounts/:username/suspend` and `/unsuspend`) with WHMCS suspension reason passthrough.
- **Terminate Account** (`DELETE /api/admin/accounts/:username`).
- **Change Password** (`PUT /api/admin/accounts/:username`).
- **Change Package (Upgrade / Downgrade)** (`PUT /api/admin/accounts/:username`) including shell, backup, and AutoSSL updates.
- **Dedicated IPv4 Auto-Assignment** via `GET /api/admin/server/ip_usage` and `POST /api/admin/accounts/:username/change_ip`.

### Authentication, Operations & Sync
- **Scoped API Token (`iop_adm_*`)** with password JWT fallback.
- **Test Connection** (`GET /api/admin/auth/profile`) with inactive license detection.
- **Dynamic Package Loader** (`GET /api/admin/packages`) in WHMCS Product Module Settings.
- **Automated Usage & Bandwidth Sync** (`UsageUpdate` cron via `GET /api/admin/accounts` updating Disk & Bandwidth in MB for active/suspended services).
- **WHMCS Server Sync / Account Import** (`ListAccounts` via `GET /api/admin/accounts`).
- **Sanitized WHMCS Module Debug Logging** with automatic redaction of API tokens, JWTs, and passwords.

### Single Sign-On (SSO)
- **Native Service SSO**: One-click **Log in to ioPanel** via `GET /api/admin/accounts/:username/login_token` -> `https://<host>:2083/?userToken=<jwt>`.
- **One-Click Roundcube Webmail SSO**: Mailbox-scoped temporary session via `POST /api/email/accounts/:email/webmail_session` -> `https://<host>:2083/roundcube/?token=<token>`.
- **One-Click phpMyAdmin SSO**: Temporary scoped database session via `POST /api/database/phpmyadmin` -> `https://<host>:2083/phpmyadmin/iopanel.php?token=<token>`.
- **Client Area Sidebar Hook** (`hooks.php`): Enhances the WHMCS Service Details Actions sidebar SSO links with icons and new-tab opening without duplicating buttons.

### Admin Area Tools
- **Live Account Overview & Inline Controls** (`AdminServicesTabFields` and `AdminServicesTabFieldsSave`): Live status, suspension reason, package, owner, home directory, disk/bandwidth/resource usage, inline Shell/Backup/AutoSSL toggles, and IPv4/IPv6 switcher.
- **Custom Admin Buttons**: Run AutoSSL, Sync Usage Stats, Toggle SSH Shell, Toggle Backups, Toggle AutoSSL.

### Client Area Dashboard
- **Live Resource Usage Dashboard** (rendered via `tabOverviewModuleOutputTemplate` alongside standard WHMCS billing details): Disk & Monthly Bandwidth progress bars plus live quotas for Domains, Subdomains, Alias Domains, Email Accounts, MySQL Databases, MySQL Users, FTP Accounts, and Node.js Apps.
- **Hosting & Connection Details**: Panel URL, hostname, IPv4/IPv6, home directory, feature badges (AutoSSL/Backups/SSH), and live nameservers.
- **Self-Service Quick Tools**:
  - Create new email accounts directly from WHMCS (`POST /api/email/accounts`)
  - View mailboxes with live Dovecot storage usage + per-mailbox one-click Webmail SSO
  - Trigger on-demand AutoSSL check (`POST /api/admin/ssl/auto_ssl/run/:username`)
  - Trigger on-demand Full Account Backup (`POST /api/backup/full`) with live running job / archive indicator

## Documentation & Support

- Documentation: [https://iopanel.io/docs/integrations/whmcs-module](https://iopanel.io/docs/integrations/whmcs-module)
- Website: [https://iopanel.io](https://iopanel.io)
- Support: [support@iopanel.io](mailto:support@iopanel.io)
