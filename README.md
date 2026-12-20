# WP GitHub Connect

WordPress plugin for GitHub-backed code editing, site diagnostics, plugin/theme management, and authenticated remote operations.

## Version 0.5.0

### WordPress Remote Agent
- Authenticated remote status, diagnostics, plugin/theme inventory and audit log.
- Remote installation, activation, deactivation, update and deletion of WordPress.org plugins.
- Remote installation, activation, update and deletion of WordPress.org themes.
- Backup-first text-file writes restricted to `wp-content/plugins/` and `wp-content/themes/`.
- SHA-256 optimistic concurrency check for existing files.
- HTTPS enforcement, five-minute timestamp validation, one-time nonce replay protection and a 30 requests/minute rate limit.

### Cloudflare MCP Bridge
The `bridge/worker.js` directory contains a stateless Streamable HTTP MCP bridge deployed at `https://wpgc-mcp-bridge.hamidrezaseif.workers.dev/mcp`. It exposes tools for site status/diagnostics, inventory, plugin/theme actions and guarded file writes.

The deployed Worker currently has no secrets configured and therefore rejects MCP calls. Before using a client that supports static Bearer authentication, add these Worker secrets in Cloudflare:
- `MCP_BEARER_TOKEN`: a long random token required by the MCP client.
- `WPGC_REMOTE_KEY`: must exactly match the Remote API key configured in WP GitHub Connect settings.

Important compatibility note: ChatGPT's custom MCP app connection currently expects OAuth (or no authentication); it does not accept a fixed API key/Bearer token. Do not expose write tools without authentication. A proper OAuth authorization flow is still required before connecting this bridge to ChatGPT's custom MCP interface.

The bridge connects only to `https://karajkilid.ir/wp-json/wpgc/v1/remote`. Do not deploy it for another WordPress site without changing the source and reviewing the security model.

## Remote Agent API

Base path: `/wp-json/wpgc/v1`

- `GET /remote/status`
- `POST /remote/execute`
- `POST /remote/file`

Every WordPress API call requires HTTPS and headers `X-WPGC-Key`, `X-WPGC-Timestamp` (Unix time), and a unique `X-WPGC-Nonce` (20–100 URL-safe characters). Timestamps expire after five minutes; nonces are single-use; requests are limited to 30 per minute per key.

Remote plugin/theme installation is limited to WordPress.org slugs. Remote file writes accept paths only under `wp-content/plugins/` or `wp-content/themes/`, up to 1 MB. Existing files are backed up outside the public web root. Supplying `expected_sha256` prevents overwriting a file that changed since it was read.

## Security and limitations

- Never commit or share the GitHub token, WordPress Remote API key, or MCP bearer token.
- The MCP bridge must be protected by `MCP_BEARER_TOKEN`; it must not be deployed without authentication.
- No shell execution, PHP eval, arbitrary URL fetching, WordPress core writes, `wp-config.php` writes, or arbitrary filesystem path writes are exposed.
- Remote file writes can introduce executable PHP. Use staging and independent backups before production deployment.
- This is not yet a complete CI/CD system: no full-site snapshot, database migration runner, zero-downtime deployment or guaranteed automatic full-site rollback.
- PHP lint success does not replace live WordPress integration tests. Test on staging before production rollout.

## Installation
1. Take a complete files-and-database backup.
2. Upload or update the plugin ZIP and activate WP GitHub Connect.
3. Configure GitHub token, repository and branch.
4. Configure a unique Remote API key (at least 32 characters). The raw key is not recoverable after saving.
5. For the Cloudflare MCP bridge, deploy `bridge/worker.js` and add the two secrets above in Cloudflare Workers settings.

## Changelog

= 0.5.0 =
* Added authenticated Remote Agent endpoints for status, plugin/theme actions and backup-first file writes.
* Added timestamp and nonce checks, HTTPS enforcement and rate limiting.
* Added Cloudflare Streamable HTTP MCP bridge source.
