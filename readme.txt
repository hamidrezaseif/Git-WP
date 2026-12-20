=== WP GitHub Connect ===
Contributors: hamidrezaseif
Tags: github, git, deployment, developer-tools
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect a WordPress site to its owner's GitHub account. Browse repositories and branches, edit text files, deploy plugins/themes, and manage supported WordPress extensions from the dashboard.

== Description ==

Each WordPress site owner configures their own GitHub OAuth App and authorizes their own GitHub account. WordPress-side deployment and management run on the site itself. This plugin does not require ChatGPT, Custom GPT Actions, OpenAPI, a deployment relay server, or a GitHub Actions deployment workflow.

Features:
* Site-specific GitHub OAuth connection.
* Browse accessible repositories and branches.
* Read, create, edit, and delete text files with Git commits.
* Deploy a selected branch as a WordPress plugin or theme.
* Back up existing deployment targets and roll back to a previous backup.
* Install, activate, deactivate, update, and delete supported plugins and themes.
* Authenticated REST API and stateless MCP endpoint for remote management operations.

== Installation ==

1. Upload and activate the plugin ZIP.
2. Create a GitHub OAuth App under GitHub Settings > Developer settings > OAuth Apps.
3. Set its Authorization callback URL to the exact URL displayed in WordPress > GitHub Connect.
4. Enter the OAuth Client ID and Client Secret in the plugin settings.
5. Click Authorize GitHub and approve access.
6. Select a repository and branch.

Each site owner supplies and controls their own OAuth App credentials. Never share a Client Secret.

== Requirements ==

* WordPress 6.2+
* PHP 7.4+
* PHP ZipArchive
* HTTPS and writable plugin/theme directories

== Important ==

Deploy trusted code only. Test on staging and keep a full site backup. Deployment does not run database migrations or build pipelines. See the repository README and REMOTE-API.md for setup, security notes, supported endpoints, and limitations.

== Changelog ==

= 1.4.0 =
* Add a native authenticated Streamable HTTP MCP endpoint for compatible AI clients.
* Expose tools for site/core status, plugin/theme management, GitHub package deployment, and managed file operations.
* Require explicit confirmation for all MCP write operations and document backup requirements.
* Add legacy MCP protocol compatibility and ensure maintenance mode is cleared after core update errors.


= 1.3.2 =
* Align the documented architecture with plugin-native deployment and WordPress-side management.
* Remove obsolete AI/Custom GPT Action and GitHub Actions deployment setup from the project documentation and release workflow.

= 1.3.1 =
* Add selected repository and branch to authenticated status response.
* Add a strict production deployment guard that blocks deployment unless the configured repository and branch exactly match the expected values.
* Expand documentation and deployment safety guidance.

= 1.3.0 =
* Paginate GitHub repository and branch listings instead of showing only the first 100 repositories.
* Select branches from the selected repository's actual branch list.
* Clarify that each site owner authorizes their own GitHub account and chooses their repositories.

== License ==

GNU General Public License v2.0 or later.
