# WP GitHub Connect

WordPress plugin for GitHub-backed code editing, site diagnostics, plugin/theme management, and authenticated remote operations.

## Version 0.5.0

### New Remote Agent

- `GET /wp-json/wpgc/v1/remote/status`: runtime and filesystem capability information.
- `POST /wp-json/wpgc/v1/remote/execute`: allowlisted plugin/theme install, update, activate, deactivate, and delete operations.
- `POST /wp-json/wpgc/v1/remote/file`: backup-first writes limited to `wp-content/plugins/` and `wp-content/themes/`.

All Remote Agent calls require HTTPS, `X-WPGC-Key`, a Unix timestamp in `X-WPGC-Timestamp`, and a unique one-time `X-WPGC-Nonce`. Requests expire after five minutes and are limited to 30 per minute per key.

Remote plugin/theme installation is limited to WordPress.org slugs. File writes are limited to 1 MB and are protected by a backup plus optional SHA-256 optimistic concurrency check. The agent deliberately exposes no shell execution, PHP eval, arbitrary URL fetch, or WordPress core/config file writes.

### Existing features
- GitHub repository text editor
- Local WordPress text editor with backups
- Read-only diagnostics and inventory
- Native WordPress update checker
- Local plugin/theme manager and audit log

## Important limitations
This is a first remote-control layer, not a complete CI/CD platform. It does not yet provide automatic deployment from arbitrary GitHub repositories, database migrations, full-site snapshots, or guaranteed automatic rollback. Live production integration testing has not been performed. Test on staging with independent backups before production use.

## Release process
1. Create a release branch.
2. Update the plugin header and documentation.
3. Run PHP lint and staging integration tests.
4. Update the default-branch `update.json` manifest to point at the tested release package.
5. Publish the release.
