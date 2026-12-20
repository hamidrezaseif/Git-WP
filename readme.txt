=== WP GitHub Connect ===
Contributors: hamidrezaseif
Tags: github, git, deployment, developer-tools
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress to GitHub, edit repository files, and deploy plugin/theme branches with backup and rollback.

== Changelog ==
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
