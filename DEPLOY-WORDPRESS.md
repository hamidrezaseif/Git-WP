# GitHub Actions → WordPress deployment

This repository can deploy WP GitHub Connect to **karajkilid.ir** after a push to `main`, or manually from **Actions → Deploy WP GitHub Connect to WordPress → Run workflow**.

## One-time WordPress setup

1. Install and activate a build of WP GitHub Connect that includes the authenticated `/wp-json/wpgc/v1/deploy` endpoint.
2. In **Settings → WP GitHub Connect**, connect GitHub through the plugin's OAuth flow.
3. Select repository `hamidrezaseif/Git-WP` and branch `main`, then save.
4. Create a dedicated WordPress administrator account for deployments (recommended) and an Application Password. Use HTTPS only.

The endpoint deploys the repository and branch selected in plugin settings. It validates the package, creates a backup, stages the files, and swaps the destination folder. This workflow targets `wp-content/plugins/wp-github-connect`.

## GitHub repository secrets

Open **Settings → Secrets and variables → Actions → New repository secret** and add:

- `WPGC_WP_USERNAME`: dedicated WordPress deployment username.
- `WPGC_WP_APP_PASSWORD`: its WordPress Application Password.

Never put credentials in source code, workflow YAML, issues, or commit messages.

## Automatic deployment

After the secrets and one-time WordPress setup are complete, every push to `main` triggers deployment. A manual run is also available in the Actions tab.

The workflow fails if credentials are missing, the deploy endpoint does not return `success: true`, or the authenticated status check fails.

## First-install limitation

GitHub Actions cannot call a plugin endpoint before the plugin is installed and activated. The first installation/API-enabling update is therefore a one-time manual WordPress installation. After that, GitHub Actions can deploy subsequent versions automatically.

This workflow deploys only this repository as the `wp-github-connect` plugin. It does not install arbitrary plugins, modify themes, or run database migrations.
