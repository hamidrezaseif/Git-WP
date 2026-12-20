=== WP GitHub Connect ===
Contributors: hamidrezaseif
Tags: github, developer-tools, plugin-management, diagnostics
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect a WordPress site to a GitHub repository, edit repository and local text files, inspect site diagnostics, and manage installed plugins and themes from the WordPress admin.

== Description ==

WP GitHub Connect 0.4.1 provides:
* GitHub repository text-file editor with commits to a selected branch.
* Local WordPress text-file editor with per-file backups.
* Installed plugin inventory.
* Administrator-only plugin and theme installation, activation, deactivation, update and deletion through WordPress core upgrader APIs.
* Authenticated, read-only remote diagnostics and inventory API.
* A bounded local audit log for plugin/theme management actions.
* WordPress-native update notifications and in-place updates delivered from the official GitHub repository.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New > Upload Plugin.
2. Activate WP GitHub Connect.
3. Open GitHub Connect in the WordPress admin.
4. Configure a fine-grained GitHub token with repository Contents read/write and Metadata read-only access.
5. Set the repository and branch.
6. Optionally configure a unique random Remote API key of at least 32 characters for read-only diagnostics.

== Remote API ==

Base path: /wp-json/wpgc/v1

All endpoints require the X-WPGC-Key header:
* GET /site
* GET /health
* GET /plugins
* GET /themes
* GET /cron
* GET /manage/plugins
* GET /manage/themes
* GET /manage/audit

The remote API in 0.4.0 is READ-ONLY. It does not install, delete, activate, deactivate or update plugins/themes, and it does not change WordPress settings. Those operations are available only to an authenticated WordPress administrator through the Remote Management admin page.

== Security ==

* Use HTTPS. Never share the GitHub token or Remote API key.
* The Remote API key is stored as a SHA-256 hash.
* Keep the GitHub token restricted to the required repository.
* Plugin/theme management requires a WordPress administrator session and a valid nonce.
* A local audit log stores the latest 100 management actions.
* The local file editor can break the site if used incorrectly. Take a complete files-and-database backup before editing PHP or other production files.
* The updater checks a version manifest hosted in the public GitHub repository and uses the WordPress Plugin Upgrader to replace the currently installed plugin directory.
* The updater does not deploy arbitrary repository changes automatically; a new version must be committed to the configured release branch and the update manifest must be updated.
* Automated rollback and production health guarantees are not provided.
* No live production integration test is claimed. Verify on a staging site before production use.

== Changelog ==

= 0.4.1 =
* Added a GitHub-based update checker integrated with the native WordPress plugin update workflow.
* Added version metadata and in-place package updates for the installed plugin basename.

= 0.4.0 =
* Fixed plugin bootstrap and removed malformed newline sequences that caused PHP syntax errors.
* Replaced incomplete management module with a complete administrator-only plugin/theme management page.
* Added plugin and theme installation from WordPress.org, activation, deactivation, updates and deletion with WordPress core APIs.
* Added confirmation prompts and a bounded audit log.
* Added authenticated read-only remote plugin, theme and audit inventory routes.
* Explicitly documented that remote write operations, automatic deployment and rollback are not included.

= 0.3.1 =
* Added authenticated read-only REST API for site diagnostics.
* Retained GitHub repository editor and local file manager.
