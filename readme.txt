=== WP GitHub Connect ===
Contributors: hamidrezaseif
Tags: github, git, deployment, developer-tools
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect any WordPress site to a GitHub account, browse accessible repositories and branches, edit files, and deploy trusted plugin or theme code with backups.

== Changelog ==
= 1.3.0 =
* Paginate GitHub repository and branch listings instead of showing only the first 100 repositories.
* Select branches from the selected repository's actual branch list.
* Clarify that each site owner authorizes their own GitHub account and chooses their repositories.

= 1.2.2 =
* Fix remote API boot registration and deployment initialization.
* Initialize WordPress filesystem before archive extraction and staging.
* Detect plugin entry points in nested repository archives.
* Add safe authenticated bootstrap and OPcache invalidation to the deployment workflow.

= 1.2.1 =
* Standardize installable package folder and updater package URL to prevent duplicate plugin folders.
* Align plugin header, admin label, readme stable tag and update metadata at 1.2.1.

= 1.1.0 =
* Add authenticated REST API for remote site status, plugin/theme lifecycle actions, and constrained file read/write/delete.
* Use WordPress Application Password authentication and capability checks.
* Reject traversal, hidden paths, and symlinks in managed file operations.

= 1.0.1 =
* Animated GitHub connection status with account avatar and login.
* Refreshed responsive admin UI, forms, tables and buttons.
* Verify saved OAuth token against GitHub before showing connected status.

== Description ==
This is a general-purpose connector. Each WordPress site connects to the site owner's own GitHub account; the plugin is not locked to the developer's account or to a specific repository. It can list repositories the authorized account is allowed to access, including private repositories when the OAuth app has the required repo permission.

== Installation ==
1. Install and activate the plugin.
2. Create a GitHub OAuth App for your own use. Set its Authorization callback URL to the exact URL displayed in the plugin settings.
3. Enter that OAuth App's Client ID and Client Secret in WordPress > GitHub Connect.
4. Authorize your own GitHub account.
5. Choose any repository and branch available to that account.

Each site owner supplies and controls their own OAuth App credentials. Never use another person's Client Secret. A shared, one-click OAuth experience requires a centrally hosted GitHub App/OAuth broker and is not included in this standalone version.

== Requirements ==
* WordPress 6.2+
* PHP 7.4+
* PHP ZipArchive
* Writable plugin/theme directories

== Important ==
Deploy trusted code only. Test on staging before production. Database migrations and build pipelines are not included.
