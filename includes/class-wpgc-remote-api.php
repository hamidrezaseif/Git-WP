<?php
/**
 * Remote administration REST API for WP GitHub Connect.
 * Authentication is delegated to WordPress REST authentication (Application Passwords over HTTPS).
 */
if (!defined('ABSPATH')) {
    exit;
}

final class WPGC_Remote_API {
    const NS = 'wpgc/v1';
    const MAX_FILE_BYTES = 2097152;

    public static function boot() {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes() {
        register_rest_route(self::NS, '/status', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'status'],
            'permission_callback' => [__CLASS__, 'permission'],
        ]);
        register_rest_route(self::NS, '/deploy', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'deploy'],
            'permission_callback' => [__CLASS__, 'permission'],
            'args' => [
                'type' => ['required' => true, 'type' => 'string', 'enum' => ['plugin', 'theme']],
                'slug' => ['required' => true, 'type' => 'string'],
            ],
        ]);
        register_rest_route(self::NS, '/core', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'core_status'],
            'permission_callback' => [__CLASS__, 'permission'],
        ]);
        register_rest_route(self::NS, '/core/update', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'core_update'],
            'permission_callback' => [__CLASS__, 'permission'],
            'args' => [
                'target_version' => ['required' => true, 'type' => 'string'],
                'confirm' => ['required' => true, 'type' => 'boolean'],
            ],
        ]);
        register_rest_route(self::NS, '/plugins', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'plugins'],
            'permission_callback' => [__CLASS__, 'permission'],
        ]);
        foreach (['install', 'activate', 'deactivate', 'update', 'delete'] as $action) {
            register_rest_route(self::NS, '/plugins/' . $action, [
                'methods' => 'POST',
                'callback' => [__CLASS__, 'plugin_' . $action],
                'permission_callback' => [__CLASS__, 'permission'],
                'args' => ['slug' => ['required' => $action === 'install', 'type' => 'string']],
            ]);
        }
        register_rest_route(self::NS, '/themes', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'themes'],
            'permission_callback' => [__CLASS__, 'permission'],
        ]);
        foreach (['install', 'activate', 'update', 'delete'] as $action) {
            register_rest_route(self::NS, '/themes/' . $action, [
                'methods' => 'POST',
                'callback' => [__CLASS__, 'theme_' . $action],
                'permission_callback' => [__CLASS__, 'permission'],
            ]);
        }
        register_rest_route(self::NS, '/files', [
            [
                'methods' => 'GET',
                'callback' => [__CLASS__, 'file_read'],
                'permission_callback' => [__CLASS__, 'permission'],
            ],
            [
                'methods' => 'PUT',
                'callback' => [__CLASS__, 'file_write'],
                'permission_callback' => [__CLASS__, 'permission'],
            ],
            [
                'methods' => 'DELETE',
                'callback' => [__CLASS__, 'file_delete'],
                'permission_callback' => [__CLASS__, 'permission'],
            ],
        ]);
    }

    public static function permission() {
        return current_user_can('manage_options');
    }

    private static function error($code, $message, $status = 400) {
        return new WP_Error($code, $message, ['status' => $status]);
    }

    private static function arg($request, $key) {
        return sanitize_text_field((string) $request->get_param($key));
    }

    private static function load_admin_apis() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/theme.php';
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        require_once ABSPATH . 'wp-admin/includes/theme-install.php';
        require_once ABSPATH . 'wp-admin/includes/update.php';
    }

    private static function upgrader_skin() {
        return new Automatic_Upgrader_Skin();
    }

    public static function status() {
        $settings = get_option('wpgc_v1_settings', []);
        if (!is_array($settings)) {
            $settings = [];
        }

        return rest_ensure_response([
            'connected' => !empty($settings['token']) && !empty($settings['repo']),
            'github_connected' => !empty($settings['token']) && !empty($settings['repo']),
            'repository' => sanitize_text_field((string) ($settings['repo'] ?? '')),
            'branch' => sanitize_text_field((string) ($settings['branch'] ?? 'main')),
            'site_url' => site_url(),
            'home_url' => home_url(),
            'wordpress' => get_bloginfo('version'),
            'php' => PHP_VERSION,
            'multisite' => is_multisite(),
            'user' => get_current_user_id(),
            'capabilities' => [
                'manage_options' => current_user_can('manage_options'),
                'install_plugins' => current_user_can('install_plugins'),
                'install_themes' => current_user_can('install_themes'),
                'edit_plugins' => current_user_can('edit_plugins'),
            ],
            'api_version' => '1.4.0',
        ]);
    }

    /**
     * Deploy the repository and branch already selected in GitHub Connect settings.
     * The existing deployment routine validates the package and creates a rollback backup.
     */
    public static function deploy($request) {
        if (!current_user_can('manage_options')) return self::error('forbidden', 'Administrator capability required.', 403);
        $type = sanitize_key(self::arg($request, 'type'));
        $slug = sanitize_text_field(self::arg($request, 'slug'));
        if (!in_array($type, ['plugin', 'theme'], true) || !preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/i', $slug)) {
            return self::error('invalid_target', 'A valid deployment type and destination folder are required.');
        }
        if (empty($GLOBALS['wpgc_v1_instance']) || !($GLOBALS['wpgc_v1_instance'] instanceof WPGC_V1)) {
            return self::error('deployment_unavailable', 'GitHub deployment service is unavailable.', 503);
        }
        $result = $GLOBALS['wpgc_v1_instance']->remote_deploy($type, $slug);
        if (is_wp_error($result)) return $result;
        if (!$result) return self::error('deploy_failed', 'Deployment did not complete.', 500);
        $settings = get_option('wpgc_v1_settings', []);
        if (!is_array($settings)) $settings = [];
        $history = (array) get_option('wpgc_history', []);
        $latest = $history ? $history[0] : [];
        return rest_ensure_response([
            'success' => true,
            'type' => $type,
            'slug' => $slug,
            'backup_created' => !empty($latest['backup']),
            'repository' => sanitize_text_field((string) ($settings['repo'] ?? '')),
            'branch' => sanitize_text_field((string) ($settings['branch'] ?? 'main')),
        ]);
    }

    public static function core_status() {
        self::load_admin_apis();
        wp_version_check([], true);
        $updates = get_core_updates(['dismissed' => false, 'available' => true]);
        $available = [];
        if (is_array($updates)) {
            foreach ($updates as $update) {
                if (is_object($update) && !empty($update->version) && !empty($update->response) && $update->response !== 'latest') {
                    $available[] = [
                        'version' => sanitize_text_field((string) $update->version),
                        'response' => sanitize_key((string) $update->response),
                        'locale' => sanitize_text_field((string) ($update->locale ?? get_locale())),
                    ];
                }
            }
        }
        return rest_ensure_response([
            'current_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'locale' => get_locale(),
            'multisite' => is_multisite(),
            'updates' => $available,
            'automatic_backup' => false,
            'backup_warning' => 'This endpoint does not back up WordPress files or the database. Create and verify a complete off-site backup before updating.',
        ]);
    }

    public static function core_update($request) {
        if (!current_user_can('update_core')) return self::error('forbidden', 'Missing update_core capability.', 403);
        if (!$request->get_param('confirm')) return self::error('confirmation_required', 'Set confirm=true only after creating and verifying a complete files-and-database backup.', 400);
        if (is_multisite()) return self::error('multisite_not_supported', 'Multisite core updates are not supported by this endpoint.', 409);
        if (defined('DISALLOW_FILE_MODS') && DISALLOW_FILE_MODS) return self::error('file_modifications_disabled', 'WordPress file modifications are disabled.', 409);
        self::load_admin_apis();
        $target = sanitize_text_field((string) $request->get_param('target_version'));
        if (!$target || !preg_match('/^\d+\.\d+(?:\.\d+)?(?:-[a-z0-9.-]+)?$/i', $target)) return self::error('invalid_version', 'A valid target_version is required.');
        wp_version_check([], true);
        $updates = get_core_updates(['dismissed' => false, 'available' => true]);
        $selected = null;
        if (is_array($updates)) foreach ($updates as $update) {
            if (is_object($update) && !empty($update->version) && hash_equals($target, (string) $update->version) && !empty($update->response) && $update->response !== 'latest') {
                $selected = $update;
                break;
            }
        }
        if (!$selected) return self::error('update_not_available', 'That version is not currently offered by WordPress. Run GET /core again.', 409);
        if (!class_exists('Core_Upgrader')) return self::error('upgrader_unavailable', 'WordPress Core_Upgrader is unavailable.', 503);
        $previous = get_bloginfo('version');
        if (function_exists('maintenance_mode')) maintenance_mode(true);
        $upgrader = new Core_Upgrader(new Automatic_Upgrader_Skin());
        try {
            $result = $upgrader->upgrade($selected);
        } catch (Throwable $exception) {
            $result = new WP_Error('core_update_exception', 'Core update failed: ' . $exception->getMessage(), ['status' => 500]);
        } finally {
            if (function_exists('maintenance_mode')) maintenance_mode(false);
        }
        if (is_wp_error($result)) return $result;
        if (!$result) return self::error('core_update_failed', 'Core update failed. Inspect WordPress update logs and site health.', 500);
        return rest_ensure_response([
            'success' => true,
            'previous_version' => $previous,
            'target_version' => $target,
            'backup_created' => false,
            'notice' => 'Core files updated. Verify the site and complete any database upgrade prompt in wp-admin.',
        ]);
    }

    public static function plugins() {
        self::load_admin_apis();
        $all = get_plugins();
        $active = (array) get_option('active_plugins', []);
        $items = [];
        foreach ($all as $file => $data) {
            $items[] = [
                'file' => $file,
                'name' => $data['Name'],
                'version' => $data['Version'],
                'active' => in_array($file, $active, true) || is_plugin_active_for_network($file),
                'network' => is_plugin_active_for_network($file),
                'plugin_uri' => $data['PluginURI'],
            ];
        }
        return rest_ensure_response($items);
    }

    private static function plugin_file($request) {
        $file = sanitize_text_field((string) $request->get_param('plugin'));
        if (!$file || strpos($file, '..') !== false || strpos($file, '\\') !== false || strpos($file, '/') === 0) {
            return self::error('invalid_plugin', 'A valid plugin file path is required.');
        }
        $all = get_plugins();
        if (!isset($all[$file])) {
            return self::error('plugin_not_found', 'The requested plugin is not installed.', 404);
        }
        return $file;
    }

    public static function plugin_install($request) {
        if (!current_user_can('install_plugins')) return self::error('forbidden', 'Missing install_plugins capability.', 403);
        self::load_admin_apis();
        $slug = sanitize_title(self::arg($request, 'slug'));
        if (!$slug || !preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) return self::error('invalid_slug', 'Invalid WordPress.org plugin slug.');
        $api = plugins_api('plugin_information', ['slug' => $slug, 'fields' => ['sections' => false, 'versions' => false]]);
        if (is_wp_error($api)) return $api;
        if (empty($api->download_link) || strpos($api->download_link, 'downloads.wordpress.org/plugin/') !== 0 && strpos($api->download_link, 'https://downloads.wordpress.org/plugin/') !== 0) {
            return self::error('untrusted_download', 'WordPress.org did not return a trusted plugin package.');
        }
        $upgrader = new Plugin_Upgrader(self::upgrader_skin());
        $result = $upgrader->install($api->download_link);
        if (is_wp_error($result)) return $result;
        if (!$result) return self::error('install_failed', 'Plugin installation failed. Check filesystem permissions.');
        return rest_ensure_response(['success' => true, 'slug' => $slug, 'result' => $result]);
    }

    public static function plugin_activate($request) {
        if (!current_user_can('activate_plugins')) return self::error('forbidden', 'Missing activate_plugins capability.', 403);
        self::load_admin_apis();
        $file = self::plugin_file($request); if (is_wp_error($file)) return $file;
        $result = activate_plugin($file);
        if (is_wp_error($result)) return $result;
        return rest_ensure_response(['success' => true, 'plugin' => $file, 'active' => true]);
    }

    public static function plugin_deactivate($request) {
        if (!current_user_can('activate_plugins')) return self::error('forbidden', 'Missing activate_plugins capability.', 403);
        self::load_admin_apis();
        $file = self::plugin_file($request); if (is_wp_error($file)) return $file;
        deactivate_plugins($file);
        return rest_ensure_response(['success' => true, 'plugin' => $file, 'active' => false]);
    }

    public static function plugin_update($request) {
        if (!current_user_can('update_plugins')) return self::error('forbidden', 'Missing update_plugins capability.', 403);
        self::load_admin_apis();
        $file = self::plugin_file($request); if (is_wp_error($file)) return $file;
        wp_update_plugins();
        $upgrader = new Plugin_Upgrader(self::upgrader_skin());
        $result = $upgrader->upgrade($file);
        if (is_wp_error($result)) return $result;
        if (!$result) return self::error('update_failed', 'Plugin update failed.');
        return rest_ensure_response(['success' => true, 'plugin' => $file, 'result' => $result]);
    }

    public static function plugin_delete($request) {
        if (!current_user_can('delete_plugins')) return self::error('forbidden', 'Missing delete_plugins capability.', 403);
        self::load_admin_apis();
        $file = self::plugin_file($request); if (is_wp_error($file)) return $file;
        if (is_plugin_active($file) || is_plugin_active_for_network($file)) return self::error('plugin_active', 'Deactivate the plugin before deleting it.', 409);
        $result = delete_plugins([$file]);
        if (is_wp_error($result)) return $result;
        if (!$result) return self::error('delete_failed', 'Plugin deletion failed.');
        return rest_ensure_response(['success' => true, 'plugin' => $file, 'deleted' => true]);
    }

    public static function themes() {
        self::load_admin_apis();
        $items = [];
        foreach (wp_get_themes() as $slug => $theme) {
            $items[] = [
                'stylesheet' => $slug,
                'name' => $theme->get('Name'),
                'version' => $theme->get('Version'),
                'active' => $slug === get_stylesheet(),
                'template' => $theme->get_template(),
            ];
        }
        return rest_ensure_response($items);
    }

    public static function theme_install($request) {
        if (!current_user_can('install_themes')) return self::error('forbidden', 'Missing install_themes capability.', 403);
        self::load_admin_apis();
        $slug = sanitize_title(self::arg($request, 'slug'));
        if (!$slug || !preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) return self::error('invalid_slug', 'Invalid WordPress.org theme slug.');
        $api = themes_api('theme_information', ['slug' => $slug, 'fields' => ['sections' => false, 'versions' => false]]);
        if (is_wp_error($api)) return $api;
        if (empty($api->download_link) || strpos($api->download_link, 'https://downloads.wordpress.org/theme/') !== 0) return self::error('untrusted_download', 'WordPress.org did not return a trusted theme package.');
        $upgrader = new Theme_Upgrader(self::upgrader_skin());
        $result = $upgrader->install($api->download_link);
        if (is_wp_error($result)) return $result;
        if (!$result) return self::error('install_failed', 'Theme installation failed.');
        return rest_ensure_response(['success' => true, 'slug' => $slug, 'result' => $result]);
    }

    public static function theme_activate($request) {
        if (!current_user_can('switch_themes')) return self::error('forbidden', 'Missing switch_themes capability.', 403);
        self::load_admin_apis();
        $slug = sanitize_text_field(self::arg($request, 'stylesheet'));
        $theme = wp_get_theme($slug);
        if (!$slug || !$theme->exists()) return self::error('theme_not_found', 'Theme not found.', 404);
        switch_theme($slug);
        return rest_ensure_response(['success' => true, 'stylesheet' => $slug, 'active' => true]);
    }

    public static function theme_update($request) {
        if (!current_user_can('update_themes')) return self::error('forbidden', 'Missing update_themes capability.', 403);
        self::load_admin_apis();
        $slug = sanitize_text_field(self::arg($request, 'stylesheet'));
        $theme = wp_get_theme($slug);
        if (!$slug || !$theme->exists()) return self::error('theme_not_found', 'Theme not found.', 404);
        wp_update_themes();
        $upgrader = new Theme_Upgrader(self::upgrader_skin());
        $result = $upgrader->upgrade($slug);
        if (is_wp_error($result)) return $result;
        if (!$result) return self::error('update_failed', 'Theme update failed.');
        return rest_ensure_response(['success' => true, 'stylesheet' => $slug, 'result' => $result]);
    }

    public static function theme_delete($request) {
        if (!current_user_can('delete_themes')) return self::error('forbidden', 'Missing delete_themes capability.', 403);
        self::load_admin_apis();
        $slug = sanitize_text_field(self::arg($request, 'stylesheet'));
        $theme = wp_get_theme($slug);
        if (!$slug || !$theme->exists()) return self::error('theme_not_found', 'Theme not found.', 404);
        if ($slug === get_stylesheet() || $slug === get_template()) return self::error('theme_active', 'Cannot delete the active theme or its parent.', 409);
        $result = delete_theme($slug);
        if (is_wp_error($result)) return $result;
        if (!$result) return self::error('delete_failed', 'Theme deletion failed.');
        return rest_ensure_response(['success' => true, 'stylesheet' => $slug, 'deleted' => true]);
    }

    private static function file_target($request) {
        $area = sanitize_key(self::arg($request, 'area'));
        if (!in_array($area, ['plugins', 'themes'], true)) return self::error('invalid_area', 'File area must be plugins or themes.');
        $relative = (string) $request->get_param('path');
        $relative = str_replace('\\', '/', $relative);
        if ($relative === '' || strlen($relative) > 500 || $relative[0] === '/' || strpos($relative, "\0") !== false) return self::error('invalid_path', 'Invalid relative path.');
        $parts = explode('/', $relative);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..' || $part[0] === '.') return self::error('invalid_path', 'Traversal and hidden paths are not allowed.');
        }
        $root = $area === 'plugins' ? WP_PLUGIN_DIR : get_theme_root();
        $root_real = realpath($root);
        if (!$root_real || is_link($root)) return self::error('filesystem', 'Managed directory is unavailable.', 500);
        $target = trailingslashit($root_real) . implode(DIRECTORY_SEPARATOR, $parts);
        // Reject symlinks in every existing path component, including intermediate directories.
        $cursor = $root_real;
        foreach ($parts as $index => $part) {
            $cursor = trailingslashit($cursor) . $part;
            if (is_link($cursor)) return self::error('invalid_path', 'Symlinks are blocked.');
            if (file_exists($cursor)) {
                $resolved = realpath($cursor);
                if (!$resolved || ($resolved !== $root_real && strpos($resolved, trailingslashit($root_real)) !== 0)) {
                    return self::error('invalid_path', 'Path escapes managed directory.');
                }
                if ($index < count($parts) - 1 && !is_dir($cursor)) {
                    return self::error('invalid_path', 'A parent path component is not a directory.');
                }
            }
        }
        return [$root_real, $target, $relative];
    }

    public static function file_read($request) {
        if (!current_user_can('edit_plugins')) return self::error('forbidden', 'Missing edit_plugins capability.', 403);
        $t = self::file_target($request); if (is_wp_error($t)) return $t;
        [$root, $target, $relative] = $t;
        if (!is_file($target) || !is_readable($target)) return self::error('file_not_found', 'File not found or unreadable.', 404);
        if (filesize($target) > self::MAX_FILE_BYTES) return self::error('file_too_large', 'File exceeds the 2 MB API limit.', 413);
        $content = file_get_contents($target);
        return rest_ensure_response(['area' => self::arg($request, 'area'), 'path' => $relative, 'content' => $content, 'bytes' => strlen($content)]);
    }

    public static function file_write($request) {
        if (!current_user_can('edit_plugins')) return self::error('forbidden', 'Missing edit_plugins capability.', 403);
        $t = self::file_target($request); if (is_wp_error($t)) return $t;
        [$root, $target, $relative] = $t;
        $content = $request->get_param('content');
        if (!is_string($content) || strlen($content) > self::MAX_FILE_BYTES) return self::error('file_too_large', 'Content must be text no larger than 2 MB.', 413);
        $parent = dirname($target);
        if (!is_dir($parent) && !wp_mkdir_p($parent)) return self::error('mkdir_failed', 'Could not create parent directory.', 500);
        $parent_real = realpath($parent);
        if (!$parent_real || ($parent_real !== $root && strpos($parent_real, trailingslashit($root)) !== 0)) return self::error('invalid_path', 'Resolved path escapes managed directory.');
        if (file_exists($target) && !is_file($target)) return self::error('invalid_target', 'Target must be a regular file.');
        $created = !file_exists($target);
        $tmp = $target . '.wpgc-' . wp_generate_password(8, false, false) . '.tmp';
        $written = file_put_contents($tmp, $content, LOCK_EX);
        if ($written === false || !@rename($tmp, $target)) {
            @unlink($tmp);
            return self::error('write_failed', 'Could not write file. Check filesystem permissions.', 500);
        }
        return rest_ensure_response(['success' => true, 'path' => $relative, 'bytes' => $written, 'created' => $created]);
    }

    public static function file_delete($request) {
        if (!current_user_can('edit_plugins')) return self::error('forbidden', 'Missing edit_plugins capability.', 403);
        $t = self::file_target($request); if (is_wp_error($t)) return $t;
        [$root, $target, $relative] = $t;
        if (!is_file($target) || is_link($target)) return self::error('file_not_found', 'Regular file not found.', 404);
        if (!@unlink($target)) return self::error('delete_failed', 'Could not delete file.', 500);
        return rest_ensure_response(['success' => true, 'path' => $relative, 'deleted' => true]);
    }
}
