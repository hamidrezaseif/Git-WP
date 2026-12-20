=== WP GitHub Connect ===
Contributors: hamidrezaseif
Tags: github, git, deployment, developer-tools
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress to GitHub, edit repository files, deploy plugin/theme branches, and expose an authenticated remote administration REST API.

== Changelog ==
= 1.2.2 =
* Fix remote API boot registration and deployment initialization.
* Initialize WordPress filesystem before archive extraction and staging.
* Detect plugin entry points in nested repository archives.
* Add safe authenticated bootstrap and OPcache invalidation to the deployment workflow.

= 1.2.1 =
* Standardize installable package folder and updater package URL to prevent duplicate plugin folders.
* Align plugin header, admin label, readme stable tag and update metadata at 1.2.1.

= 1.1.0 =
* Add authenticated REST API for remote WordPress status, plugin/theme lifecycle actions, and constrained file read/write/delete.
* Use WordPress Application Password authentication and capability checks.
* Reject traversal, hidden paths, and symlinks in managed file operations.

= 1.0.1 =
* Animated GitHub connection status with account avatar and login.
* Refreshed responsive admin UI, forms, tables and buttons.
* Verify saved OAuth token against GitHub before showing connected status.

== Description ==
GitHub OAuth, private/public repository browser, file read/write/delete with commits, plugin/theme deployment, ZIP backups and rollback.

== Installation ==
1. Upload and activate the plugin.
2. Create a GitHub OAuth App. Use the Redirect URI shown in GitHub Connect settings.
3. Save the OAuth Client ID and Client Secret.
4. Click Connect to GitHub and authorize access.
5. Select a repository and branch.

== Requirements ==
* WordPress 6.2+
* PHP 7.4+
* PHP ZipArchive
* Writable plugin/theme directories

== Important ==
Deploy trusted code only. Test on staging before production. Database migrations and build pipelines are not included.
