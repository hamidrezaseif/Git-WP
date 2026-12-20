# WP GitHub Connect 1.2.0

A WordPress admin plugin to connect to GitHub, read and write repository files, and deploy a selected branch to a WordPress plugin or theme directory.

## What's new in 1.2.0
- Adds a ChatGPT Actions-compatible OpenAPI contract using WordPress Application Password authentication.
- Exposes the selected GitHub repository/branch deployment through the authenticated REST API, retaining backup-before-deploy.
- Documents remote executor setup for karajkilid.ir.

## What's new in 1.1.0
- Adds an authenticated WordPress REST API for remote site status, plugin/theme management, and constrained plugin/theme file operations.
- Uses WordPress Application Password authentication over HTTPS and capability checks.
- Rejects hidden paths, traversal, and symlinks for file operations.

## What's new in 1.0.1
- Clear animated connection status card with GitHub avatar and account login.
- Refreshed admin interface with responsive cards, improved forms, tables, buttons and editor styling.
- Connection status is verified against the GitHub API; stale/invalid tokens are shown as needing attention.

## Features
- GitHub OAuth login.
- Browse repositories accessible to the authorized GitHub account, including private repositories.
- Browse folders; read, create, edit, and delete text files; commit changes directly to GitHub.
- Deploy a selected branch as a WordPress plugin or theme.
- Back up the existing destination before deployment and restore a backup with Rollback.

## Setup
1. Create a GitHub OAuth App in GitHub Developer Settings.
2. Copy the exact Redirect URI shown on the WordPress plugin settings page into the OAuth App.
3. Save the OAuth Client ID and Client Secret in WordPress > GitHub Connect.
4. Click Connect to GitHub and authorize repository access.
5. Select the repository and branch.

## Deployment requirements
PHP ZipArchive must be enabled and WordPress must be able to write to its plugin/theme directories. A plugin repository must have a PHP file with a Plugin Name header at its root. A theme repository must have a root style.css containing Theme Name. The deployment target folder is chosen in WordPress.

The plugin creates a ZIP backup of an existing destination before replacing it. Backups are stored outside the public web root where the hosting layout permits, and rollback is available in the admin screen. Deploy only trusted code. Test on staging first. Database migrations, build pipelines, zero-downtime deployment, and automatic webhook deployment are not included.

Tokens are encrypted using WordPress authentication salts. If salts change, reconnect GitHub.


## Remote WordPress management API
See [REMOTE-API.md](REMOTE-API.md) for authentication setup, endpoints, permissions, and operational limits. The API is available at `/wp-json/wpgc/v1` after the updated plugin is installed. It requires a dedicated WordPress administrator Application Password over HTTPS. Do not commit credentials to GitHub or share them in chat.

 
## ChatGPT remote executor
Import `openapi/chatgpt-action.yaml` into a Custom GPT Action. Configure HTTP Basic authentication using a dedicated WordPress administrator username and an Application Password created in WordPress. Store credentials only in the Action authentication settings. The Action is scoped to `https://karajkilid.ir/wp-json/wpgc/v1` and uses HTTPS. Before write operations, verify `GET /status` and `GET /plugins`. The `/deploy` operation deploys the repository and branch already selected in plugin settings; it does not accept arbitrary repository URLs.
