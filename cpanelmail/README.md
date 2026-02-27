# cPanel Mail Sync — Nextcloud App

A production-ready Nextcloud application that synchronizes Nextcloud user accounts with **cPanel email accounts** via the cPanel UAPI.

---

## Features

| Feature | Description |
|---------|-------------|
| **Auto-create** | Creates a cPanel email account whenever an admin creates a Nextcloud user |
| **Delete prompt** | When a Nextcloud user is deleted, asks the admin whether to also delete the cPanel email |
| **Auto-delete mode** | Optional: silently delete the email without prompting |
| **Sync panel** | Lists all cPanel email accounts with Nextcloud user links, quota bars, and status |
| **Manual management** | Create, delete, or change passwords of cPanel email accounts from within Nextcloud |
| **Orphan detection** | Highlights mappings where the email no longer exists in cPanel |
| **Secure token storage** | cPanel API token stored server-side only, never exposed to the browser |

---

## Requirements

- Nextcloud **25, 26, 27, 28, or 29**
- PHP **8.0+** with the `curl` extension enabled
- cPanel/WHM shared hosting with **UAPI access**
- A **cPanel API Token** (not username/password)

---

## Installation

### 1. Copy the app
```bash
cp -r cpanelmail /var/www/nextcloud/apps/
```

### 2. Set permissions
```bash
chown -R www-data:www-data /var/www/nextcloud/apps/cpanelmail
chmod -R 755 /var/www/nextcloud/apps/cpanelmail
```

### 3. Enable the app
```bash
# Via CLI (recommended)
sudo -u www-data php /var/www/nextcloud/occ app:enable cpanelmail

# Or via Admin Panel → Apps → search "cpanel"
```

### 4. Run database migration
The migration runs automatically when the app is enabled. To run manually:
```bash
sudo -u www-data php /var/www/nextcloud/occ migrations:execute cpanelmail 1000Date20240101000000
```

---

## Configuration

Go to **Admin Settings → cPanel Mail Sync** and fill in:

| Field | Value |
|-------|-------|
| **Hostname** | Your cPanel server IP or hostname (e.g. `server123.hostingprovider.com`) |
| **Port** | `2083` (HTTPS, recommended) or `2082` (HTTP) |
| **cPanel Username** | The cPanel account username |
| **API Token** | Generated from cPanel → Manage API Tokens |
| **Email Domain** | The domain for email accounts (e.g. `yourcompany.com`) |
| **Default Quota (MB)** | Default mailbox size. `0` = unlimited |
| **Email Prefix** | Optional. E.g. `nc_` → creates `nc_john@domain.com` |

### Generating a cPanel API Token

1. Log in to cPanel
2. Navigate to **Security → Manage API Tokens**
3. Click **Create**
4. Name it (e.g. `nextcloud-sync`)
5. Set no expiry for unattended use
6. Copy the token and paste it into the Nextcloud admin settings

---

## How It Works

### User Creation Flow
```
Admin creates NC user
       ↓
UserCreatedEvent fires
       ↓
UserCreatedListener checks auto_create setting
       ↓
CpanelService::createEmailAccount() called via cPanel UAPI
       ↓
Mapping stored in cpanelmail_mappings table
```

### User Deletion Flow (Prompt Mode)
```
Admin clicks Delete on NC user
       ↓
JavaScript hook detects the action
       ↓
Checks mapping table for associated email
       ↓
Confirmation dialog: "Also delete email from cPanel?"
       ↓
Admin confirms → DELETE /admin/email/{address} called
                → Email deleted from cPanel + mapping removed
```

### User Deletion Flow (Auto-delete Mode)
```
Admin confirms NC user deletion
       ↓
BeforeUserDeletedEvent fires
       ↓
UserDeletedListener deletes cPanel email silently
```

---

## cPanel UAPI Endpoints Used

| Operation | UAPI Module | Function |
|-----------|-------------|----------|
| List emails | `Email` | `list_pops` |
| Create email | `Email` | `add_pop` |
| Delete email | `Email` | `delete_pop` |
| Change password | `Email` | `passwd_pop` |
| Get quota | `Email` | `get_pop_quota` |

---

## Security Notes

- The cPanel API token is **never sent to the browser**. The `getSettings()` controller endpoint returns only `api_token_set: true/false`
- All admin endpoints require Nextcloud admin group membership (double-checked server-side)
- CSRF protection via Nextcloud's `requesttoken` on all state-changing requests
- SSL peer verification is disabled by default for compatibility with self-signed certs — set `CURLOPT_SSL_VERIFYPEER => true` in `CpanelService.php` for production environments using trusted certificates

---

## Troubleshooting

| Issue | Solution |
|-------|----------|
| "Connection failed: SSL" | Your server cert may be self-signed. SSL verify is off by default |
| "Authentication failed" | Regenerate the cPanel API token. Tokens sometimes expire |
| Emails not auto-created | Check **Admin Settings → Auto-create** is ON and cPanel is configured |
| "Invalid email username" | Check your NC usernames — cPanel only allows `a-z 0-9 . _ -` |
| Migration fails | Run `occ migrations:execute cpanelmail 1000Date20240101000000` manually |

---

## File Structure

```
cpanelmail/
├── appinfo/
│   ├── info.xml                    # App manifest
│   └── routes.php                  # API route definitions
├── lib/
│   ├── AppInfo/Application.php     # Bootstrap + event listener registration
│   ├── Controller/AdminController.php   # REST API endpoints
│   ├── Service/CpanelService.php   # cPanel UAPI integration
│   ├── Service/UserMappingService.php   # DB mapping management
│   ├── EventListener/
│   │   ├── UserCreatedListener.php # Fires on new NC user
│   │   └── UserDeletedListener.php # Fires before NC user deleted
│   ├── Settings/
│   │   ├── Admin.php               # Settings panel registration
│   │   └── AdminSection.php        # Sidebar section registration
│   └── Migration/
│       └── Version1000Date20240101000000.php  # DB schema
├── templates/admin/settings.php    # Settings page template
├── js/admin.js                     # Full admin UI (tabs, sync, modals)
├── css/admin.css                   # Styles
└── img/email.svg                   # App icon
```

---

## License

AGPL-3.0
