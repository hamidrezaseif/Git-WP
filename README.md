# WP GitHub Connect

Development repository for the WordPress plugin **WP GitHub Connect**.

## Current version
0.2.0 — initial source snapshot.

## Source
- Plugin bootstrap: `wp-github-connect/wp-github-connect.php`
- Plugin readme: `wp-github-connect/readme.txt`

## Development notes
The plugin provides a GitHub text-file editor, a limited WordPress local file browser/editor with pre-save backups, and an installed-plugin inventory.

Before deploying changes to a live WordPress site:
1. Review the diff and run PHP syntax checks.
2. Test on a staging WordPress installation.
3. Back up the database and files.
4. Use a least-privilege GitHub fine-grained token scoped to the intended repository only.

This repository is the source of truth for future development. Do not commit access tokens, passwords, production configuration, or database dumps.
