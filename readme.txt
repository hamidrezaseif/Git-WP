=== WP GitHub Connect ===
Contributors: hamidrezaseif
Tags: github, git, deployment, developer-tools
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect a WordPress site to its owner's GitHub account. Browse accessible repositories and branches, edit text files, and deploy a selected repository as a plugin or theme with backup and rollback.

== Description ==

Each WordPress site owner configures their own GitHub OAuth App and authorizes their own GitHub account. The plugin is not locked to the developer's account or to a specific repository. It requests the repo and read:user OAuth scopes. Access to private and organization repositories depends on the connected account's permissions and organization policies.

Features:
* OAuth connection to the site owner's GitHub account.
* Browse accessible public and private repositories and branches.
* Paginated repository and branch listings (up to 2,000 results per list).
* Browse repository folders and read, create, edit, and delete text files with Git commits.
* Deploy a selected branch as a WordPress plugin or theme.
* Back up the existing destination before deployment and restore a previous backup.
* Authenticated WordPress REST API for remote site administration.

== Installation ==

1. Install and activate the plugin.
2. Create a GitHub OAuth App under GitHub Settings > Developer settings > OAuth Apps.
3. Set its Authorization callback URL to the exact URL displayed in WordPress > GitHub Connect.
4. Enter the OAuth Client ID and Client Secret in the plugin settings.
5. Click Authorize GitHub and approve access.
6. Select a repository and branch.

Each site owner supplies and controls their own OAuth App credentials. Never share a Client Secret. A shared one-click OAuth broker is not included in this release.

== Requirements ==

* WordPress 6.2+
* PHP 7.4+
* PHP ZipArchive
* HTTPS and writable plugin/theme directories

== Important ==

Deploy trusted code only. Test on staging and keep a full site backup. Deployment does not run database migrations or build pipelines. See the GitHub repository README for detailed setup, security notes, troubleshooting, and limitations.

== Changelog ==

= 1.3.1 =
* Add selected repository and branch to authenticated status response.
* Add a strict production deployment guard that blocks deployment unless the configured repository and branch exactly match the expected values.
* Expand documentation and deployment safety guidance.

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
