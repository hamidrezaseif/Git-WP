# Remote WordPress Management API

WP GitHub Connect 1.4.0 provides an authenticated REST API and a stateless MCP bridge for remote WordPress administration.

## Authentication

The API uses WordPress's native REST authentication. Use HTTPS and a dedicated WordPress administrator account with an Application Password. Create it from **Users → Profile → Application Passwords**. Store the generated password in a secrets manager; do not put it in source control, GitHub files, URLs, or chat messages. Revoke it from the same profile when no longer needed.

Base URL:

```
https://YOUR-SITE.example/wp-json/wpgc/v1
```

All endpoints require an authenticated user with `manage_options`. Individual actions also check the corresponding WordPress capability. The API does not expose database queries, arbitrary PHP execution, or access to uploads. WordPress core updates are available only through the guarded `/core/update` endpoint described below.

## MCP server for ChatGPT-compatible clients

WP GitHub Connect 1.4.0 exposes a stateless Streamable HTTP MCP endpoint directly from WordPress:

```
https://YOUR-SITE.example/wp-json/wpgc/v1/mcp
```

This is not a second WordPress plugin or an external relay. The MCP endpoint delegates to the same authenticated remote API and the existing GitHub deployment service. It exposes tools for site status, core status, plugin/theme inventory and management, GitHub package deployment, and managed text-file operations.

- Transport: HTTPS POST, JSON-RPC, Streamable HTTP (MCP protocol `2026-07-28`); legacy `2025-11-25`, `2025-06-18`, and `2025-03-26` initialization clients are also supported.
- Authentication: WordPress Application Password over HTTPS using HTTP Basic authentication.
- Authorization: WordPress `manage_options` plus the capability checks of each operation.
- Write safety: every MCP write tool requires `confirm: true`; deletion and deployment tools are marked destructive. Core updates additionally require an exact version from `GET /core` and a verified off-site files-and-database backup.
- Scope: no arbitrary PHP execution, SQL execution, uploads access, arbitrary repository URL, or anonymous endpoint.
- Stateless: no MCP session store or session identifier is required.

For generic MCP clients that support HTTP Basic authentication, use a dedicated WordPress administrator account and an Application Password. Never put the Application Password in this repository or in a chat message.

**ChatGPT compatibility limitation:** this release implements the MCP transport and tools, but its authentication is WordPress Application Password / HTTP Basic. OpenAI's current authenticated custom-MCP integration expects OAuth 2.1; this plugin does not yet implement that OAuth flow. Therefore, do not assume this endpoint can be connected directly to ChatGPT's custom MCP app until an OAuth 2.1 adapter is added and tested. In addition, custom MCP connections on ChatGPT web are currently available to Business and Enterprise/Edu workspaces, not every personal account. The endpoint remains usable by MCP clients that support HTTP Basic.

Before enabling write tools on production, deploy this plugin version to a staging site, test `server/discover`, `tools/list`, and read-only tools, then test writes against disposable plugins/themes. This repository change does not itself install or activate the plugin on any live site.

## ChatGPT Action / Executor (legacy integration)

This OpenAPI contract remains available for accounts that still support Custom GPT Actions. GPT Builder availability is controlled by the ChatGPT account/workspace and is not changed by installing this plugin. For compatible MCP clients, prefer the direct MCP endpoint documented above.

The repository includes a reusable OpenAPI 3.1 contract at `openapi/chatgpt-action.yaml`. Before importing it into a Custom GPT Action, replace `YOUR-SITE.example` with the target site's HTTPS hostname. Select HTTP Basic authentication and use a dedicated WordPress administrator username and Application Password. Each site must have its own Action configuration and credentials. Never paste credentials into chat or commit them to GitHub. Start with `GET /status`, `GET /core`, `GET /plugins`, and `GET /themes` before permitting writes.

`POST /deploy` deploys the repository and branch already selected in WP GitHub Connect settings. It validates the plugin/theme package and uses the existing backup-before-deploy path. It does not accept arbitrary repository URLs.

## WordPress core updates

- `GET /core` — returns the installed WordPress/PHP versions and core updates currently offered by WordPress. This is read-only and does not create a backup.
- `POST /core/update` — updates only to an exact version returned by `GET /core`; requires `target_version` and `confirm: true`, plus the `update_core` capability. It rejects multisite and `DISALLOW_FILE_MODS` installations.
- **Backup requirement:** Git-WP does not create or verify a full WordPress core + database backup. Before calling the update endpoint, create and verify a complete off-site files-and-database backup. The endpoint does not promise automatic rollback. After updating, verify the site and complete any database upgrade prompt in wp-admin.

## Read endpoints

- `POST /deploy` — `{\"type\":\"plugin\",\"slug\":\"my-plugin\"}`; deploys the currently selected GitHub repository and branch, with a backup.
- `GET /status` — WordPress/PHP version, site URLs, user ID, capability summary.
- `GET /plugins` — installed plugins and activation state.
- `GET /themes` — installed themes and activation state.
- `GET /files?area=plugins&path=plugin-folder/file.php` — read a text file.
- `GET /files?area=themes&path=theme-folder/style.css` — read a theme file.

## Plugin actions (POST JSON)

- `POST /plugins/install` — `{"slug":"classic-editor"}`; installs from WordPress.org only.
- `POST /plugins/activate` — `{"plugin":"classic-editor/classic-editor.php"}`.
- `POST /plugins/deactivate` — same body.
- `POST /plugins/update` — same body.
- `POST /plugins/delete` — same body; active plugins cannot be deleted.

## Theme actions (POST JSON)

- `POST /themes/install` — `{"slug":"twentytwentyfive"}`; installs from WordPress.org only.
- `POST /themes/activate` — `{"stylesheet":"twentytwentyfive"}`.
- `POST /themes/update` — same body.
- `POST /themes/delete` — same body; active theme and its parent cannot be deleted.

## File actions

File operations are restricted to paths under `wp-content/plugins` and the active theme root. Hidden paths, traversal, and symlinks are rejected. File size is limited to 2 MB.

- `GET /files?area=plugins&path=folder/file.php`
- `PUT /files` with `{"area":"plugins","path":"folder/file.php","content":"..."}`
- `DELETE /files?area=plugins&path=folder/file.php`

The API only deletes regular files, not directories. Deployments made through the existing GitHub Deploy screen retain its backup/rollback flow; individual REST file writes do not currently create a per-file backup.

## Important operational limits

- This API is not enabled for anonymous requests; WordPress Application Password authentication over HTTPS is required.
- WordPress.org install/update operations require outbound network access and writable plugin/theme directories.
- Custom GitHub repository deployment continues to use the existing Deploy screen.
- The API implementation must be tested on a staging site before production use. This repository does not imply that any customer site has been connected, deployed to, or tested.
