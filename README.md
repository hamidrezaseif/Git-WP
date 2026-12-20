# WP GitHub Connect

**Connect a WordPress site to its owner's GitHub account. Browse repositories and branches, edit files, and deploy a selected repository as a WordPress plugin or theme.**

WP GitHub Connect is a self-hosted WordPress plugin. Each WordPress administrator configures their own GitHub OAuth App and authorizes their own GitHub account. The plugin does not ship with the developer's GitHub token and is not locked to a particular GitHub repository.

- **Repository:** https://github.com/hamidrezaseif/Git-WP
- **License:** GPL-2.0-or-later
- **Latest release:** https://github.com/hamidrezaseif/Git-WP/releases
- **Multi-site:** Each WordPress site owner connects their own GitHub account and configures their own site-specific ChatGPT Action credentials.
- **Requirements:** WordPress 6.2+, PHP 7.4+, PHP ZipArchive, HTTPS, and writable plugin/theme directories.

> **Production warning:** This plugin can write code to your WordPress installation and commit changes to GitHub. Only connect repositories you trust. Take a site backup and test on staging before deploying.

## What it does

### GitHub account connection
- Uses GitHub OAuth authorization with a callback URL generated for the current WordPress site.
- Each site owner supplies their own OAuth Client ID and Client Secret.
- Stores the GitHub access token encrypted using WordPress authentication salts.
- Shows the connected GitHub username and avatar, and supports disconnecting the account.
- Requests the `repo` and `read:user` OAuth scopes. The `repo` scope can grant access to private repositories; the actual accessible repositories depend on the authorizing GitHub account and organization policies.

### Repository and branch browser
- Lists repositories available to the authorized GitHub account, including owned, collaborator, and organization-member repositories returned by GitHub.
- Uses pagination for repository and branch lists (up to 2,000 entries per list).
- Lets the administrator choose a repository and one of its branches.
- Browses repository folders and files.
- Reads, creates, edits, and deletes text files through GitHub's Contents API. Each change creates a Git commit on the selected branch.
- File operations reject traversal and hidden paths. Binary file editing is not supported.

### WordPress deployment
- Deploys the selected branch as a WordPress plugin or theme.
- Validates the package structure before installation.
- Creates a backup of the existing destination before replacing it.
- Keeps deployment history and offers rollback to a previous backup.
- Requires PHP ZipArchive and writable WordPress plugin/theme directories.

For a plugin package, the repository must contain a PHP plugin entry file with a valid `Plugin Name:` header. The deployer searches nested folders for the plugin entry point. For a theme, the package must contain a `style.css` with a `Theme Name:` header.

### Remote WordPress administration API
The plugin exposes an authenticated REST API for status, plugin/theme inventory and lifecycle operations, and constrained file operations. See [REMOTE-API.md](REMOTE-API.md).

## Installation

1. Download the latest `wp-github-connect.zip` from [GitHub Releases](https://github.com/hamidrezaseif/Git-WP/releases).
2. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**.
3. Upload the ZIP, install it, and activate **WP GitHub Connect**.
4. Open **GitHub Connect** from the WordPress administration menu.
5. Create a GitHub OAuth App (instructions below).
6. Save the OAuth Client ID and Client Secret in the plugin settings.
7. Click **Authorize GitHub** and approve the requested permissions.
8. Select a repository and branch, browse files, or deploy the repository as a plugin/theme.

## Create your GitHub OAuth App

This release uses a per-site OAuth App configuration. There is no shared OAuth broker in this release.

1. Sign in to the GitHub account that should be connected.
2. Open GitHub **Settings → Developer settings → OAuth Apps → New OAuth App**.
3. Enter an application name, homepage URL, and application description.
4. In **Authorization callback URL**, paste the exact callback URL displayed in the WP GitHub Connect settings page. It is unique to your WordPress site.
5. Register the OAuth App.
6. Copy its **Client ID** and generate a **Client Secret**.
7. Enter both values in WordPress → GitHub Connect and save.
8. Click **Authorize GitHub** and complete GitHub's authorization screen.

Keep the Client Secret private. Do not put it in a public repository, screenshots, support tickets, or chat messages. Never reuse someone else's OAuth credentials. If the Client Secret is regenerated, update it in WordPress and reconnect.

### Public and private repositories

The OAuth flow requests `repo` and `read:user`. GitHub only returns repositories that the connected account is allowed to access. Organization repositories may also be subject to organization OAuth restrictions or approval policies. If a repository is missing, verify the connected GitHub account, its membership/permissions, and the organization's OAuth access policy.

## Using the repository workspace

1. Choose a repository from the repository dropdown.
2. Choose a branch from that repository's branch dropdown.
3. Optionally enter a folder path and open it.
4. Select a text file to read or edit.
5. Commit edits directly to the selected branch, or create/delete a text file.
6. To deploy, choose **Plugin** or **Theme**, enter the destination folder slug, and use **Backup and Deploy**.
7. Review the site after deployment. If needed, use the backup history and **Rollback**.

**Important:** File edits are commits to GitHub. They are not merely local WordPress edits. Deploying a branch changes the live WordPress code at the chosen destination.

## Security model and operational limits

- All plugin administration screens require a WordPress administrator.
- GitHub authorization uses OAuth state validation and a site-specific callback.
- The GitHub access token is encrypted using WordPress authentication salts. Changing those salts can make the saved token unreadable; reconnect GitHub if this happens.
- The remote WordPress REST API requires authenticated WordPress requests over HTTPS and checks administrator/capability permissions.
- Managed file operations are limited to supported plugin/theme paths; traversal, hidden paths, symlinks, and oversized text files are rejected.
- The plugin does not provide arbitrary PHP execution, database administration, WordPress core editing, uploads/media management, or server/SSH access.
- Deployment is a filesystem operation. It does not run database migrations, Composer/npm builds, asset compilation, or arbitrary release scripts.
- A backup is created before replacement, but this is not a substitute for a full database and files backup.
- A deployment can still cause downtime or a PHP error if the selected code is incompatible. Test on staging first.

## Troubleshooting

**GitHub authorization reports a callback mismatch**
- Copy the callback URL again from the plugin settings.
- Ensure it exactly matches the OAuth App's Authorization callback URL, including HTTPS, path, and trailing characters.

**A private repository is missing**
- Confirm the expected GitHub account is connected.
- Confirm that account has access to the repository.
- Check organization OAuth restrictions and approval requirements.

**The repository list or branch list is incomplete**
- Refresh the admin page and verify the GitHub token is still valid.
- Very large accounts are capped at 2,000 results per list in this version.

**Deployment says ZipArchive is unavailable**
- Enable PHP's ZipArchive extension with your hosting provider.

**Deployment cannot write files**
- Check ownership and write permissions for the WordPress plugin/theme directories. Avoid making directories world-writable.

**The saved token no longer works**
- Reconnect GitHub. This can happen after WordPress authentication salts are changed or the token is revoked.

## Connect ChatGPT to any WordPress site

The OpenAPI contract in `openapi/chatgpt-action.yaml` is a reusable template, not tied to a developer-owned site.

1. Install and activate WP GitHub Connect on the target WordPress site.
2. Connect that site's owner's GitHub account and select the repository and branch to deploy.
3. Create a dedicated WordPress administrator account for automation, then generate an Application Password for it.
4. Copy `openapi/chatgpt-action.yaml` into a Custom GPT Action and replace `YOUR-SITE.example` with that site's exact HTTPS hostname.
5. Configure HTTP Basic authentication in the Action using the dedicated WordPress username and Application Password. Do not paste credentials into chat or store them in Git.
6. Test read-only operations first: `getSiteStatus`, `listPlugins`, and `listThemes`. Only then enable write operations.

Each site needs its own Action configuration and credentials. Do not reuse one site's Application Password on another site. Revoke the password when access is no longer needed.

The generic GitHub Actions workflow can also be used for manual deployments. Configure repository variable `WPGC_WP_API_BASE` (for example, `https://your-site.example/wp-json/wpgc/v1`) and repository secrets `WPGC_WP_USERNAME` and `WPGC_WP_APP_PASSWORD`. The workflow checks the exact repository and branch before it deploys, and requires WordPress to confirm success. The plugin creates a backup when replacing an existing target. It contains no fixed customer domain or customer credential.

## Roadmap / not included yet

The following are not provided by the current standalone release:
- A centrally hosted one-click OAuth experience (each site owner currently configures their own OAuth App).
- GitHub App installation flow and organization-level installation management.
- Automatic webhook-based deployment on every push.
- Multi-site fleet management from one central dashboard.
- Visual merge conflict resolution, pull request review, or branch protection management.
- Database migrations, build pipelines, deployment health checks, and zero-downtime releases.
- Management of WordPress core, media library, uploads, server packages, or hosting control panels.

## Development

Contributions and bug reports are welcome through [GitHub Issues](https://github.com/hamidrezaseif/Git-WP/issues) and pull requests.

Before submitting changes:
- Run PHP syntax checks on changed PHP files.
- Test OAuth connect/disconnect and repository/branch pagination.
- Test plugin and theme deployment on a disposable staging site.
- Verify backup and rollback behavior.
- Never commit OAuth secrets, access tokens, WordPress Application Passwords, or production credentials.

## License

WP GitHub Connect is distributed under the GNU General Public License v2.0 or later. See [LICENSE](LICENSE).
