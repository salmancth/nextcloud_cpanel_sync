<div align="center">

<img src="img/email.svg" width="80" alt="cPanel Mail Sync logo" />

# cPanel Mail Sync

### A Nextcloud app that bridges your Nextcloud users with cPanel email accounts

[![License: AGPL v3](https://img.shields.io/badge/License-AGPL%20v3-blue.svg)](https://www.gnu.org/licenses/agpl-3.0)
[![Nextcloud](https://img.shields.io/badge/Nextcloud-25--29-0082C9?logo=nextcloud&logoColor=white)](https://nextcloud.com)
[![PHP](https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white)](https://php.net)
[![cPanel](https://img.shields.io/badge/cPanel-UAPI-FF6C2C?logo=cpanel&logoColor=white)](https://cpanel.net)
[![PRs Welcome](https://img.shields.io/badge/PRs-welcome-brightgreen.svg)](CONTRIBUTING.md)

---

**Auto-create · Auto-delete · Sync · Password Reset · Welcome Emails**

[Features](#-features) · [Installation](#-installation) · [Configuration](#%EF%B8%8F-configuration) · [How It Works](#-how-it-works) · [Security](#-security) · [Troubleshooting](#-troubleshooting) · [Contributing](#-contributing)

</div>

---

## 📖 Overview

**cPanel Mail Sync** is a production-ready Nextcloud application that keeps your Nextcloud users and cPanel email accounts in sync — automatically.

When an administrator creates a new Nextcloud user, a matching cPanel email account is created instantly. When a user is removed, the admin is prompted whether to also remove their email. A built-in sync panel gives a live view of all email accounts, their quotas, and their Nextcloud user links — all without leaving Nextcloud.

Built for organisations running **shared hosting on cPanel** who want to manage everything from a single place.

---

## ✨ Features

| Feature | Description |
|---|---|
| 🟢 **Auto-create email** | Creates a cPanel mailbox the moment an admin adds a Nextcloud user |
| 🔴 **Delete prompt** | When deleting a Nextcloud user, asks whether to also remove their cPanel email |
| ⚡ **Auto-delete mode** | Optional silent deletion — no prompt, just removes the email automatically |
| 🔄 **Sync panel** | Live table of all cPanel mailboxes with quota bars, status badges, and linked NC users |
| 🔍 **Orphan detection** | Flags mappings where the email no longer exists in cPanel |
| ✉️ **Welcome emails** | After creating an account, send a branded HTML welcome email with login credentials |
| 🔑 **Password reset & notify** | Reset a cPanel password and email the new credentials to the user in one click |
| 🛠️ **Manual management** | Create, delete, and manage any cPanel email directly from Nextcloud |
| 🔒 **Secure token storage** | Your cPanel API token is stored server-side only and never exposed to the browser |
| 📦 **DB mapping table** | Persistently tracks Nextcloud ↔ cPanel email relationships |

---

## 📋 Requirements

| Requirement | Details |
|---|---|
| Nextcloud | Version 25, 26, 27, 28, or 29 |
| PHP | 8.0 or higher |
| PHP extension | `curl` must be enabled |
| Hosting | cPanel / WHM shared hosting with UAPI access |
| Authentication | cPanel API Token (not a password — see setup below) |
| Email notifications | Nextcloud outgoing mail configured *(for welcome/reset emails only)* |

---

## 🚀 Installation

### Step 1 — Download the app

```bash
# Clone the repository
git clone https://github.com/yourorg/cpanelmail.git

# Copy into your Nextcloud apps directory
cp -r cpanelmail /var/www/nextcloud/apps/
```

### Step 2 — Set file permissions

```bash
chown -R www-data:www-data /var/www/nextcloud/apps/cpanelmail
chmod -R 755 /var/www/nextcloud/apps/cpanelmail
```

> ℹ️ Replace `www-data` with your web server user (`nginx`, `apache`, or `http` depending on your OS and setup).

### Step 3 — Enable the app

```bash
# Via command line (recommended)
sudo -u www-data php /var/www/nextcloud/occ app:enable cpanelmail
```

Or navigate to **Nextcloud Admin Panel → Apps → search "cPanel"** and click **Enable**.

### Step 4 — Run the database migration

The migration runs automatically when the app is enabled. If needed, run it manually:

```bash
sudo -u www-data php /var/www/nextcloud/occ migrations:execute cpanelmail 1000Date20240101000000
```

This creates the `cpanelmail_mappings` table used to track Nextcloud ↔ cPanel email relationships.

---

## ⚙️ Configuration

After enabling, go to **Admin Settings → cPanel Mail Sync** in your Nextcloud sidebar.

### cPanel Connection Settings

| Field | Description | Example |
|---|---|---|
| **Hostname / IP** | Your cPanel server hostname or IP address | `server123.hostingprovider.com` |
| **Port** | cPanel access port | `2083` *(HTTPS, recommended)* or `2082` *(HTTP)* |
| **Username** | Your cPanel account login name | `myaccount` |
| **API Token** | Token generated inside cPanel *(see below)* | `A1B2C3D4EFGH...` |
| **Email Domain** | Domain to create email accounts under | `yourcompany.com` |
| **Default Quota (MB)** | Default mailbox storage limit | `500` &nbsp;*(use `0` for unlimited)* |
| **Email Prefix** *(optional)* | Prefix added before the NC username | `nc_` → creates `nc_john@domain.com` |

### How to Generate a cPanel API Token

> API tokens are the **secure, recommended** way to authenticate. They can be named, scoped, and revoked independently from your main cPanel password.

1. Log in to **cPanel**
2. Navigate to **Security → Manage API Tokens**
3. Click **Create Token**
4. Name it something descriptive: e.g. `nextcloud-sync`
5. Set the expiry to **Never** for unattended automation
6. **Copy the full token** — it is only shown once
7. Paste it into the Nextcloud **cPanel Mail Sync → Settings** panel
8. Click **Test Connection** to confirm everything is working

### Automation Toggles

| Toggle | Default | Behaviour when enabled |
|---|---|---|
| **Auto-create email on user creation** | ✅ On | A cPanel email is automatically created whenever an admin adds a new Nextcloud user |
| **Auto-delete email on user deletion** | ❌ Off | Email is silently deleted when the NC user is removed. When **off** (recommended), the admin is prompted first |

> 💡 Leaving **auto-delete off** is strongly recommended. It gives you a safety net before any email data is permanently deleted.

---

## 🔁 How It Works

### User Creation Flow

```
Admin creates a new Nextcloud user
            │
            ▼
   UserCreatedEvent fires
            │
            ▼
  UserCreatedListener checks:
    ├─ auto_create disabled?  ──► Stop
    └─ cPanel not configured? ──► Log warning, stop
            │
            ▼
  CpanelService::createEmailAccount()
    - Sanitises username (strips invalid chars)
    - Applies email prefix (if configured)
    - Calls cPanel UAPI: Email::add_pop
    - Generates a secure random password
            │
            ▼
  Mapping saved: NC user ID ↔ cPanel email address
            │
            ▼
  Admin can send a Welcome Email with
  credentials from the Sync panel or Create tab
```

### User Deletion — Prompt Mode *(default, recommended)*

```
Admin clicks Delete on a Nextcloud user
            │
            ▼
  JavaScript intercepts the delete action
            │
            ▼
  Mapping table checked for linked email
    └─ No mapping? ──► Continue normal NC deletion
            │
            ▼
  Confirmation dialog:
  "Also delete [email]@domain.com from cPanel?"
            │
       ┌────┴────┐
      Yes        No
       │          │
       ▼          ▼
  cPanel email   NC user deleted,
  deleted +      cPanel email kept
  mapping removed
```

### User Deletion — Auto-delete Mode

```
Admin confirms Nextcloud user deletion
            │
            ▼
  BeforeUserDeletedEvent fires
            │
            ▼
  UserDeletedListener:
    - Looks up mapped cPanel email
    - Calls CpanelService::deleteEmailAccount()
    - Removes mapping from the database
    - Logs the action to Nextcloud log
```

### Password Reset & Email Flow

```
Admin clicks "Reset & Email" on an account in the Sync panel
            │
            ▼
  Modal opens: enter recipient address (+ optional name)
            │
            ▼
  New password generated automatically
  (or admin enters a specific password)
            │
            ▼
  CpanelService::updateEmailPassword()
  Password updated on cPanel first
            │
            ▼
  MailerService::sendPasswordResetEmail()
  Branded HTML email sent via Nextcloud's mail system
            │
            ▼
  New password displayed on-screen for admin reference
```

---

## 📡 cPanel UAPI Reference

All communication with cPanel uses the **UAPI** over HTTPS on port `2083`, authenticated with an `Authorization: cpanel username:TOKEN` header.

| Operation | UAPI Module | Function |
|---|---|---|
| List all email accounts | `Email` | `list_pops` |
| Create an email account | `Email` | `add_pop` |
| Delete an email account | `Email` | `delete_pop` |
| Change account password | `Email` | `passwd_pop` |
| Get quota information | `Email` | `get_pop_quota` |

**Example raw request:**
```http
POST https://your-server:2083/execute/Email/add_pop
Authorization: cpanel myuser:MY_API_TOKEN
Content-Type: application/x-www-form-urlencoded

email=john&password=Secur3Pass!&domain=yourcompany.com&quota=500
```

---

## 🔒 Security

This app was built with security as a core requirement:

- **API token never reaches the browser.** The settings endpoint returns only `api_token_set: true/false`. The raw token is never included in any response.
- **Server-side admin verification.** Every API endpoint calls `$groupManager->isAdmin($userId)` regardless of route-level annotations — no client-side bypass is possible.
- **CSRF protection.** All state-changing requests include Nextcloud's `requesttoken` header, enforced by the framework.
- **Input sanitisation.** Email usernames are sanitised to `[a-z0-9._-]` before being sent to cPanel to prevent injection attacks.
- **Passwords never stored.** Auto-generated or reset passwords are used once, returned in the API response, and never written to the database.
- **SSL verification.** SSL peer verification is disabled by default for compatibility with self-signed cPanel certificates common on shared hosting. For environments with valid certificates, enable it in `lib/Service/CpanelService.php`:

```php
CURLOPT_SSL_VERIFYPEER => true,
CURLOPT_SSL_VERIFYHOST => 2,
```

---

## 🗂️ Project Structure

```
cpanelmail/
│
├── appinfo/
│   ├── info.xml                               # App manifest (ID, version, NC compatibility)
│   └── routes.php                             # REST API route definitions
│
├── lib/
│   ├── AppInfo/
│   │   └── Application.php                   # Bootstrap: registers event listeners on load
│   │
│   ├── Controller/
│   │   └── AdminController.php               # All REST API endpoints (admin-only)
│   │
│   ├── Service/
│   │   ├── CpanelService.php                 # cPanel UAPI HTTP integration layer
│   │   ├── UserMappingService.php            # Database: NC user ↔ cPanel email tracking
│   │   └── MailerService.php                 # HTML email templates + dispatch
│   │
│   ├── EventListener/
│   │   ├── UserCreatedListener.php           # Handles UserCreatedEvent
│   │   └── UserDeletedListener.php           # Handles BeforeUserDeletedEvent
│   │
│   ├── Settings/
│   │   ├── Admin.php                         # Registers settings form + loads JS/CSS
│   │   └── AdminSection.php                  # Registers sidebar section + icon
│   │
│   └── Migration/
│       └── Version1000Date20240101000000.php  # Creates cpanelmail_mappings DB table
│
├── templates/
│   └── admin/
│       └── settings.php                      # Minimal HTML shell — JS renders the full UI
│
├── js/
│   └── admin.js                              # Full admin UI: tabs, sync table, modals
│
├── css/
│   └── admin.css                             # Styles using Nextcloud CSS custom properties
│
├── img/
│   └── email.svg                             # App icon for sidebar and app store
│
├── composer.json                             # PSR-4 autoloading config
└── README.md                                 # This file
```

---

## 🐛 Troubleshooting

| Symptom | Likely Cause | Fix |
|---|---|---|
| Settings page stuck on "Loading…" | JS or CSS not loaded | Hard-refresh with `Ctrl+Shift+R`; check `Admin.php` has `Util::addScript` |
| "Connection failed: SSL error" | Self-signed cert on cPanel server | Expected on shared hosting — SSL verify is off by default. Check hostname is correct |
| "Authentication failed" | Invalid or expired API token | Regenerate the token in cPanel → Manage API Tokens and re-save settings |
| Emails not auto-created on user add | Auto-create off or cPanel not configured | Check the Settings tab toggle and use Test Connection to verify |
| "Invalid email username" error | NC username contains unsupported characters | cPanel only allows `a-z 0-9 . _ -`. Use the Email Prefix field to work around this |
| Welcome/reset email not sending | Nextcloud outgoing mail not set up | Configure SMTP in **Admin → Basic Settings → Email server** |
| Database migration failed | Permissions or DB conflict | Run manually: `occ migrations:execute cpanelmail 1000Date20240101000000` |
| Orphaned mappings in sync panel | Email was deleted directly in cPanel | Use the Delete button in the sync panel to clean up the stale mapping |

### Enable debug logging

```bash
# Set log level to debug
sudo -u www-data php /var/www/nextcloud/occ log:manage --level debug

# Watch cPanel Mail Sync log entries live
tail -f /var/www/nextcloud/data/nextcloud.log | grep cpanelmail
```

---

## 🤝 Contributing

Contributions of all kinds are welcome — bug reports, feature ideas, documentation fixes, and pull requests.

### Submitting a pull request

1. **Fork** the repository and create a new branch:
   ```bash
   git checkout -b feature/your-feature-name
   ```
2. Make your changes, following the code style of the existing files (PSR-12, typed properties, declare strict_types).
3. Test on a local Nextcloud instance — Docker Compose works great for this.
4. Open a **Pull Request** with a clear description of what changed and why.

### Local development setup

```bash
# Clone directly into your Nextcloud apps folder
git clone https://github.com/yourorg/cpanelmail.git /var/www/nextcloud/apps/cpanelmail

# Enable the app
sudo -u www-data php occ app:enable cpanelmail

# Watch logs while you test
tail -f /var/www/nextcloud/data/nextcloud.log
```

### Reporting a bug

[Open an issue](https://github.com/yourorg/cpanelmail/issues) and include:
- Nextcloud version (`occ status`)
- PHP version (`php -v`)
- The exact error message or unexpected behaviour
- Steps to reproduce the issue

### Requesting a feature

[Open an issue](https://github.com/yourorg/cpanelmail/issues) with the label **`enhancement`** and describe your use case.

---

## 🗺️ Roadmap

- [ ] Submission to the Nextcloud App Store
- [ ] Support for multiple cPanel domains or accounts
- [ ] Per-user quota override from the sync panel
- [ ] Bulk operations (create or delete multiple accounts at once)
- [ ] Email forwarder management
- [ ] Autoresponder management
- [ ] Audit log tab (full history of all app actions)
- [ ] WHM / reseller-level API support

---

## 📜 Changelog

### v1.0.0 *(Initial Release)*

- Auto-create cPanel email account on Nextcloud user creation
- Admin confirmation prompt before deleting cPanel email on user deletion
- Auto-delete mode for silent, unattended cleanup
- Sync panel with live quota bars, status badges, and Nextcloud user link indicators
- Orphan mapping detection for accounts deleted directly in cPanel
- Manual email account creation with optional Nextcloud user link
- Manual email deletion with mapping cleanup
- Password change modal for any cPanel email account
- Welcome email with branded HTML template sent via Nextcloud mailer
- Password reset with email notification in one action
- Secure cPanel API token storage (server-side only, never sent to browser)
- Full cPanel UAPI integration over HTTPS on port 2083
- Database migration for persistent NC ↔ cPanel email mapping

---

## 📄 License

This project is licensed under the **GNU Affero General Public License v3.0**.

You are free to use, modify, and distribute this software. Any modifications must also be released under the AGPL-3.0. This is consistent with the Nextcloud app ecosystem licensing requirements.

See the [LICENSE](LICENSE) file for the full text, or read a plain-English summary at [choosealicense.com/licenses/agpl-3.0](https://choosealicense.com/licenses/agpl-3.0/).

---

<div align="center">

Made with ❤️ for the Nextcloud community

[⬆ Back to top](#cpanel-mail-sync)

</div>
