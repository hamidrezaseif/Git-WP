# WP GitHub Connect 0.3.1

WordPress admin plugin with the original 0.2 repository editor and local file editor, plus an authenticated, read-only REST API for remote site diagnostics.

## Remote API

Configure a random secret (at least 32 characters) in **WordPress Admin → GitHub Connect → Remote API key**. The plugin stores only its SHA-256 hash. Send the secret in the `X-WPGC-Key` HTTP header.

Base path: `/wp-json/wpgc/v1`

- `GET /site` — sanitized site/runtime configuration.
- `GET /health` — database, plugin/theme update counts, autoload size, cron count and diagnostic flags.
- `GET /plugins` — installed plugin names, versions and active state.
- `GET /themes` — installed themes and active state.
- `GET /cron` — up to 300 scheduled hook summaries.

All endpoints are read-only and require the API key. No credentials, database rows, wp-config contents, file contents, user lists, or raw PHP error logs are exposed.

## Installation and requirements
- WordPress 6.2+
- PHP 7.4+
- Upload the dedicated release ZIP. The archive contains a single plugin entry file at the plugin folder root.

## Security and limitations
- Use a unique random API key (32+ characters); never paste it into chat or commit it to Git.
- Rotate the key by entering a new one in the plugin settings. Clear the field to retain the current key.
- Remote API is diagnostic/read-only in 0.3.1. It does not activate, deactivate, install, delete, update plugins/themes, edit remote files, or restore backups.
- Existing local file editor creates per-file backups, not full-site backups.
- API access is protected by a shared secret over HTTPS. Restrict access at the hosting/WAF layer where possible.
- PHP syntax and production integration testing have not yet been performed. Test on staging and back up the site before installation.

## Changelog
### 0.3.1
- Added authenticated read-only REST API.
- Added site, health, plugin, theme and cron diagnostic endpoints.
- API key stored as SHA-256 hash; endpoints require X-WPGC-Key.
- Retained 0.2 GitHub editor and local file manager.
