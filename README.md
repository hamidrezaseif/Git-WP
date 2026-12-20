# WP GitHub Connect

Development repository for the WordPress plugin **WP GitHub Connect**.

## Current version
0.3.0 — authenticated read-only diagnostics API added; 0.2 admin tools retained.

## Source
- Plugin bootstrap: `wp-github-connect/wp-github-connect.php`
- Plugin readme: `wp-github-connect/readme.txt`

## Release workflow
Changes are developed on feature branches and should be reviewed before merging to main. Run PHP lint and test against a staging WordPress site before production deployment. Never commit API keys, GitHub tokens, production configuration, or database dumps.
