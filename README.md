# WP GitHub Connect

WordPress plugin for editing repository files through GitHub, inspecting site diagnostics, and managing installed plugins and themes from the WordPress administrator.

## Current version
0.4.1

## Main files
- Plugin bootstrap: `wp-github-connect.php`
- Plugin readme: `readme.txt`
- GitHub updater: `includes/class-wpgc-github-updater.php`
- Local plugin/theme manager: `includes/class-wpgc-remote-manager.php`

## GitHub updater
The plugin checks the public release manifest at:

`https://raw.githubusercontent.com/hamidrezaseif/Git-WP/main/update.json`

When the manifest version is newer than the installed plugin version, the updater adds a normal WordPress plugin update entry. WordPress downloads the branch archive and runs its native Plugin Upgrader against the existing plugin basename.

To publish a future update:
1. Create a release branch containing the new plugin code.
2. Update the plugin header version.
3. Update `update.json` with the new version and matching branch archive URL.
4. Commit and push the branch.
5. Verify the manifest and package archive before announcing the update.

The updater checks metadata at most once every six hours per site. Use Dashboard > Updates > Check Again to clear the local metadata cache and check immediately.

For future versions, update the manifest on the default `main` branch with the new version and the package URL of the corresponding release branch. The updater code does not need to be changed for each release.

## Safety and limitations
- The updater is an update delivery mechanism, not continuous deployment.
- Updates are delivered only when a new version is committed and the manifest is updated.
- WordPress core handles package installation and replacement; keep a full backup before updating production.
- The plugin's remote diagnostics API remains read-only.
- No live production-site integration test is claimed by this repository change. Verify on staging before production rollout.

## Development
Run PHP lint on every PHP file before merging. Test update discovery and an actual in-place update on a staging WordPress site.
