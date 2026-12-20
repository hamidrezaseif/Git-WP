# WP GitHub Connect

**A self-hosted WordPress plugin for connecting a WordPress site to its owner's GitHub account and managing deployments from the WordPress dashboard.**

Each site administrator configures their own GitHub OAuth App and authorizes their own GitHub account. The plugin does not require an external relay server or GitHub Actions deployment workflow. It optionally exposes a native, authenticated MCP endpoint so compatible AI clients can invoke the same WordPress management API.

- **Repository:** https://github.com/hamidrezaseif/Git-WP
- **License:** GPL-2.0-or-later
- **Requirements:** WordPress 6.2+, PHP 7.4+, PHP ZipArchive, HTTPS, and writable plugin/theme directories.
- **MCP endpoint:** `https://YOUR-SITE.example/wp-json/wpgc/v1/mcp` (HTTP Basic with a WordPress Application Password).

> **Production warning:** This plugin can modify WordPress code and files. Connect only repositories you trust. Keep a complete site backup and test on staging before deployment.

## Remote AI / MCP access

Version 1.4.0 exposes a stateless Streamable HTTP MCP endpoint directly from WordPress. Compatible MCP clients can discover tools and call site status, plugin/theme management, GitHub deployment, and managed-file operations without a separate relay service. All write tools require explicit `confirm: true`; WordPress capabilities are checked server-side. Core updates require a verified off-site backup. See [REMOTE-API.md](REMOTE-API.md) for setup, supported protocol versions, limitations, and security notes. ChatGPT account/workspace eligibility for custom MCP connections is separate from the plugin and cannot be changed by this repository.

## Architecture

```text
GitHub account / repository
          ↕ GitHub OAuth + GitHub API
WP GitHub Connect (inside WordPress)
          ↕ WordPress core APIs + local filesystem
WordPress site
          ↕ Authenticated WordPress REST API / MCP endpoint
ChatGPT or another compatible MCP client (optional)
```

All WordPress-side operations execute on the WordPress installation itself. GitHub is used as the remote source and version-control service. An optional AI client communicates directly with the site's authenticated MCP endpoint; no third-party deployment relay is required.

## Current features

### GitHub connection and repository workspace
- Site-specific GitHub OAuth configuration and callback.
- Encrypted storage of the OAuth access token using WordPress authentication salts.
- Browse repositories and branches available to the connected GitHub account.
- Browse repository folders and files.
- Read, create, edit, and delete text files through GitHub's Contents API; edits create commits on the selected branch.
- Repository and branch pagination, with a 2,000-entry cap per list.

### Deploy from WordPress
- Select a repository and branch in the WordPress dashboard.
- Deploy a repository as a WordPress plugin or theme.
- Validate package structure before installation.
- Back up an existing destination before replacement.
- Keep deployment history and roll back to an earlier backup.

A plugin package must contain a PHP entry file with a valid `Plugin Name:` header. A theme package must contain a `style.css` file with a valid `Theme Name:` header.

### WordPress management
- Manage installed plugins and themes from the plugin's Remote Management screen.
- Install plugins and themes from WordPress.org.
- Activate, deactivate, update, and delete supported plugins and themes, subject to WordPress capability checks and active-theme/plugin safety checks.
- View a bounded audit log of management operations.
- Expose authenticated REST endpoints for supported status, plugin/theme, and constrained file operations. See [REMOTE-API.md](REMOTE-API.md).

## Installation and setup

1. Download the ZIP from [GitHub Releases](https://github.com/hamidrezaseif/Git-WP/releases).
2. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**, install the ZIP, and activate it.
3. Open **GitHub Connect** in the WordPress admin menu.
4. Create a GitHub OAuth App under **Settings → Developer settings → OAuth Apps**.
5. Copy the exact callback URL displayed by the plugin into the OAuth App's Authorization callback URL.
6. Enter the OAuth Client ID and Client Secret in the plugin settings.
7. Click **Authorize GitHub**, approve access, then select a repository and branch.

Each site owner controls their own OAuth App and GitHub authorization. The plugin does not include a shared developer token or centrally hosted OAuth broker. The OAuth flow requests `repo` and `read:user`; private and organization repository access is governed by GitHub account permissions and organization policies.

## Security and operational boundaries

- Administrative screens require appropriate WordPress capabilities.
- OAuth state is validated and tokens are encrypted at rest using WordPress authentication salts.
- The remote REST API requires authenticated HTTPS requests and capability checks. See [REMOTE-API.md](REMOTE-API.md) for the supported routes and authentication details.
- Managed file operations reject traversal, hidden paths, symlinks, and oversized text files.
- The plugin does not provide arbitrary PHP execution, shell/SSH access, WordPress core editing, database administration, or hosting-panel control.
- Deployment replaces files; it does not run database migrations, Composer/npm builds, asset compilation, or arbitrary release scripts.
- A filesystem backup is not a substitute for a full database and site backup. Incompatible code can still cause downtime or PHP errors.

## Known limitations

This release does not provide:
- Automatic deployment triggered by every Git push or webhooks.
- A central dashboard for managing multiple WordPress sites.
- GitHub App installation flow or organization-wide installation management.
- Visual merge conflict resolution or pull-request review.
- Database migrations, build pipelines, zero-downtime releases, or deployment health checks.
- Management of WordPress core, media library, uploads, server packages, or hosting control panels.

## Troubleshooting

**OAuth callback mismatch:** Copy the callback URL exactly from the plugin settings and verify HTTPS and the full path.

**Repository or branch missing:** Verify the connected GitHub account's access and any organization OAuth restrictions.

**ZipArchive unavailable:** Enable PHP's ZipArchive extension on the hosting environment.

**Deployment cannot write files:** Check filesystem ownership and permissions for the WordPress plugin/theme directories. Do not make directories world-writable.

**Saved token no longer works:** Reconnect GitHub. Changing WordPress authentication salts or revoking the token can invalidate the saved authorization.

## Development

Before release:
- Run PHP syntax checks on every PHP file.
- Test OAuth connect/disconnect and repository/branch pagination.
- Test plugin/theme deployment, backup, and rollback on a disposable staging site.
- Test management operations with least-privilege accounts and verify capability enforcement.
- Never commit OAuth secrets, access tokens, Application Passwords, or production credentials.

The repository retains CI checks and release packaging workflows. Deployment itself is initiated from the WordPress plugin dashboard, not from a GitHub Actions workflow.

## License

GNU General Public License v2.0 or later.
