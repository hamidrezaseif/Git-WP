=== WP GitHub Connect ===
Contributors: hamidrezaseif
Tags: github, developer-tools, plugin-management, remote-management, deployment
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 0.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress to GitHub, edit repository and site files, inspect diagnostics, and execute narrowly scoped authenticated remote operations.

== Description ==

WP GitHub Connect 0.5.0 adds a Remote Agent API:
* Authenticated remote status endpoint.
* Remote installation, activation, deactivation, update and deletion of WordPress.org plugins.
* Remote installation, activation, update and deletion of WordPress.org themes.
* Remote text-file writes restricted to wp-content/plugins and wp-content/themes.
* Automatic per-file backups before overwriting existing files.
* Optional SHA-256 optimistic concurrency check.
* Timestamp validation, single-use nonce replay protection, HTTPS requirement and request rate limiting.
* Audit log for remote file writes and plugin/theme operations.
* Existing GitHub repository editor and native WordPress updater remain available.

== Installation ==

1. Take a complete files-and-database backup.
2. Upload the plugin ZIP through Plugins > Add New > Upload Plugin, or update the existing installation.
3. Activate WP GitHub Connect.
4. Configure the GitHub token, repository and branch.
5. Set a unique random Remote API key of at least 32 characters. The raw key is not recoverable after saving; rotate it by entering a new value.
6. Open GitHub Connect > Remote Agent to review endpoints and request requirements.

== Remote API ==

Base path: /wp-json/wpgc/v1

Read-only endpoints:
* GET /site
* GET /health
* GET /plugins
* GET /themes
* GET /cron
* GET /manage/plugins
* GET /manage/themes
* GET /manage/audit

Remote Agent endpoints:
* GET /remote/status
* POST /remote/execute
* POST /remote/file

Every Remote Agent request requires HTTPS and headers:
* X-WPGC-Key: the configured Remote API key
* X-WPGC-Timestamp: current Unix timestamp (maximum clock skew: 5 minutes)
* X-WPGC-Nonce: unique URL-safe random value, 20–100 characters, single use

Remote execution actions are allowlisted:
* plugin_install, plugin_activate, plugin_deactivate, plugin_update, plugin_delete
* theme_install, theme_activate, theme_update, theme_delete

Plugin/theme install actions accept WordPress.org slugs. Remote file writes accept paths only under wp-content/plugins/ or wp-content/themes/. Files are limited to 1 MB per request. Existing files are backed up before replacement. Supplying expected_sha256 prevents overwriting a file that changed since it was read.

== Security ==

* HTTPS is mandatory for remote write operations.
* Never share the GitHub token or Remote API key.
* Remote API key is stored as a SHA-256 hash.
* Requests require a timestamp and unique nonce; replayed requests are rejected.
* Remote API is rate-limited to 30 requests per minute per key.
* No PHP eval, shell execution, arbitrary URL fetching, WordPress core writes, wp-config.php writes, or arbitrary filesystem path writes are exposed.
* Remote file writes can introduce executable PHP. Use staging and independent backups before production deployment.
* A remote API key is a high-privilege credential. Rotate it immediately if exposed.
* This version does not provide automatic full-site rollback, database migrations, or guaranteed zero-downtime deployments.
* PHP lint and static checks do not replace live WordPress integration tests. Verify on staging before production rollout.

== Changelog ==

= 0.5.0 =
* Added authenticated Remote Agent status, operation and file-write endpoints.
* Added timestamp and one-time nonce checks, HTTPS enforcement and rate limiting.
* Added restricted plugin/theme operations and backup-first file writes.

= 0.4.1 =
* Added a GitHub-based update checker integrated with the native WordPress plugin update workflow.
* Added version metadata and in-place package updates for the installed plugin basename.

= 0.4.0 =
* Added administrator-only plugin/theme management and read-only remote inventory routes.

= 0.3.1 =
* Added authenticated read-only REST API for site diagnostics.
* Retained GitHub repository editor and local file manager.
