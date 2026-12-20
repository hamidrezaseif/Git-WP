# WP GitHub Connect 0.4.0

WordPress administration and development plugin with GitHub repository editing, local text-file editing with per-file backups, remote diagnostics, plugin/theme management, a restricted settings API, and an audit log.

## Requirements
- WordPress 6.2+
- PHP 7.4+
- HTTPS strongly required
- Administrator access for local management

## GitHub connection
Configure a fine-grained GitHub token with Contents: Read and write and Metadata: Read-only, restricted to this repository. Select the repository and branch in **WordPress Admin → GitHub Connect**. The repository editor commits edits directly to the selected branch.

## Remote API authentication
Configure a unique random secret of at least 32 characters in **GitHub Connect → Remote API key**. Only its SHA-256 hash is stored. Send the original secret in the `X-WPGC-Key` HTTP header. Never share the secret in chat or commit it to Git.

Base path: `/wp-json/wpgc/v1`

### Read-only diagnostics
- `GET /site` — sanitized site/runtime information.
- `GET /health` — database, plugin/theme update counts, autoload size, cron count and diagnostic flags.
- `GET /plugins` — installed plugin inventory.
- `GET /themes` — installed theme inventory.
- `GET /cron` — up to 300 scheduled hook summaries.

### Management endpoints
- `GET /manage/plugins` — plugin inventory.
- `GET /manage/themes` — theme inventory.
- `POST /manage/plugins/action` — plugin install, activate, deactivate, update or delete.
- `POST /manage/themes/action` — theme install, activate, update or delete.
- `GET /manage/settings` — read a limited set of public site settings.
- `POST /manage/settings` — update only blogname, blogdescription, timezone_string, date_format, time_format and permalink_structure.
- `GET /manage/audit` — last 100 management events.

All remote requests require `X-WPGC-Key`. Management POST requests require JSON fields `operation`, `slug`, and `confirm`. The confirmation value must be exactly `PLUGIN INSTALL`, `PLUGIN ACTIVATE`, `PLUGIN DEACTIVATE`, `PLUGIN UPDATE`, `PLUGIN DELETE` or the equivalent `THEME ...` value. Plugin slugs for installation must exist on WordPress.org. Existing plugin actions use the plugin's relative main-file path (for example `akismet/akismet.php`); theme actions use the theme stylesheet slug.

### Admin UI
Open **WordPress Admin → GitHub Connect → Remote Management** to install WordPress.org plugins/themes, update, activate, deactivate or delete installed items, and review the audit log. Deleting the active theme or an active plugin is blocked by the UI/core constraints.

## Security notes — read before enabling remote writes
- The remote key is a high-privilege shared secret. Anyone who obtains it can install, update, activate, deactivate or delete plugins/themes and modify the listed site settings. Use HTTPS, keep the key private, and restrict access to the REST API at the WAF/hosting layer to trusted IPs where possible.
- A basic per-IP rate limit is applied to remote API requests. This is not a substitute for a WAF, signed requests, key rotation, or a full authorization system.
- The API exposes only a small allowlist of site settings; arbitrary WordPress options and user data are not exposed.
- Destructive or modifying management operations require an explicit confirmation phrase and are recorded in a 100-entry audit log.
- The local file editor can change PHP files and may break the site. It creates per-file backups but not a full-site backup.
- **Automatic GitHub-to-site deployment, automated test execution, and one-click rollback are not implemented in 0.4.0.** GitHub commits do not automatically deploy to the live site.
- No live production integration test has been performed by the maintainer of this release. Test on staging and create a full database + files backup before use.

## Changelog
### 0.4.0
- Added local plugin/theme installation and management UI using WordPress core upgrader APIs.
- Added authenticated remote plugin/theme inventory and management endpoints.
- Added allowlisted site settings read/update endpoints.
- Added per-IP request throttling, explicit operation confirmation, and a bounded audit log.
- Added a dedicated Remote Management admin page.
### 0.3.1
- Added authenticated read-only REST API for site diagnostics.
- Added site, health, plugin, theme and cron endpoints.
- Retained GitHub repository editor and local file manager.
