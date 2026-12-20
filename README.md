# WP GitHub Connect

A general-purpose WordPress plugin that lets each site owner connect their own GitHub account, browse accessible repositories and branches, edit repository files, and deploy trusted plugin/theme code with backups.

## General-purpose connection

- No repository or GitHub account is hard-coded into the plugin.
- Each WordPress site owner authorizes their own GitHub account.
- Lists repositories available to that account, including private repositories when the OAuth app grants the `repo` scope.
- Repository and branch selection are independent for each WordPress installation.
- Repository and branch listings are paginated; branches are selected from the chosen repository.

## Setup

1. Install and activate the plugin.
2. Create a GitHub OAuth App for your own use.
3. Copy the exact Authorization callback URL shown in WordPress > GitHub Connect into the OAuth App.
4. Enter that OAuth App's Client ID and Client Secret in the plugin.
5. Authorize your own GitHub account.
6. Select a repository and branch.

Each site owner supplies and controls their own OAuth App credentials. Never share a Client Secret. A shared one-click connection flow would require a centrally hosted GitHub App/OAuth broker and is not part of this standalone release.

## Features

- Browse accessible public and private repositories.
- Browse repository folders and read, create, edit, and delete text files with Git commits.
- Deploy a selected branch as a WordPress plugin or theme.
- Back up the existing destination before deployment and restore a backup with Rollback.
- Authenticated WordPress REST API for remote site administration.

## Deployment requirements

PHP ZipArchive must be enabled and WordPress must be able to write to its plugin/theme directories. A plugin repository must contain a PHP file with a `Plugin Name:` header. A theme repository must contain a root `style.css` with `Theme Name:`. The deployment destination folder is chosen in WordPress.

Deploy trusted code only and test on staging first. Database migrations, build pipelines, zero-downtime deployment, and automatic webhook deployment are not included.

Tokens are encrypted using WordPress authentication salts. If salts change, reconnect GitHub.

## Remote WordPress management API

See [REMOTE-API.md](REMOTE-API.md) for authentication setup, endpoints, permissions, and operational limits. The API is available at `/wp-json/wpgc/v1` after the plugin is installed. It requires a dedicated WordPress administrator Application Password over HTTPS. Do not commit credentials to GitHub or share them in chat.
