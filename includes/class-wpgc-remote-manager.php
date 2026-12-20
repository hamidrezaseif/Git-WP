<?php
/**
 * Local WordPress plugin and theme management for WP GitHub Connect.
 * Version: 0.5.0
 */
if (!defined('ABSPATH')) { exit; }

final class WPGC_Remote_Manager {
    const AUDIT_OPTION = 'wpgc_audit_log';

    public function __construct() {
        add_action('admin_menu', [$this, 'menu'], 99);
        add_action('admin_post_wpgc_manage_item', [$this, 'admin_action']);
        add_action('rest_api_init', [$this, 'routes']);
    }

    private function allowed() {
        return current_user_can('manage_options');
    }

    private function audit($action, $target, $result) {
        $log = get_option(self::AUDIT_OPTION, []);
        if (!is_array($log)) $log = [];
        array_unshift($log, [
            'time' => gmdate('c'),
            'user' => get_current_user_id(),
            'action' => sanitize_key($action),
            'target' => sanitize_text_field($target),
            'result' => sanitize_key($result),
        ]);
        update_option(self::AUDIT_OPTION, array_slice($log, 0, 100), false);
    }

    public function menu() {
        add_submenu_page('wp-github-connect', 'Remote Management', 'Remote Management', 'manage_options', 'wpgc-remote-manager', [$this, 'page']);
    }

    public function page() {
        if (!$this->allowed()) return;
        if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $plugins = get_plugins();
        $themes = wp_get_themes();
        echo '<div class="wrap"><h1>WP GitHub Connect — Management 0.5.0</h1>';
        $notice = get_transient('wpgc_manage_notice_' . get_current_user_id());
        if ($notice) {
            delete_transient('wpgc_manage_notice_' . get_current_user_id());
            $class = isset($_GET['wpgc_error']) ? 'error' : 'success';
            echo '<div class="notice notice-' . esc_attr($class) . '"><p>' . esc_html($notice) . '</p></div>';
        }
        echo '<p>Operations run inside WordPress and require an administrator session. Take a full backup before updating, deleting, or switching themes.</p>';
        echo '<h2>Plugins</h2><table class="widefat striped"><thead><tr><th>Plugin</th><th>Version</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($plugins as $file => $plugin) {
            $active = is_plugin_active($file);
            echo '<tr><td><strong>' . esc_html($plugin['Name']) . '</strong><br><code>' . esc_html($file) . '</code></td>';
            echo '<td>' . esc_html($plugin['Version']) . '</td><td>' . ($active ? 'Active' : 'Inactive') . '</td><td>';
            if ($active) $this->action_form('deactivate', 'plugin', $file, 'Deactivate');
            else $this->action_form('activate', 'plugin', $file, 'Activate');
            $this->action_form('update', 'plugin', $file, 'Update');
            if (!$active) $this->action_form('delete', 'plugin', $file, 'Delete');
            echo '</td></tr>';
        }
        echo '</tbody></table><h2>Install plugin from WordPress.org</h2>';
        $this->install_form('plugin');
        echo '<h2>Themes</h2><table class="widefat striped"><thead><tr><th>Theme</th><th>Version</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($themes as $slug => $theme) {
            $active = $slug === get_stylesheet();
            echo '<tr><td><strong>' . esc_html($theme->get('Name')) . '</strong><br><code>' . esc_html($slug) . '</code></td>';
            echo '<td>' . esc_html($theme->get('Version')) . '</td><td>' . ($active ? 'Active' : 'Inactive') . '</td><td>';
            if (!$active) {
                $this->action_form('activate', 'theme', $slug, 'Activate');
                $this->action_form('delete', 'theme', $slug, 'Delete');
            }
            $this->action_form('update', 'theme', $slug, 'Update');
            echo '</td></tr>';
        }
        echo '</tbody></table><h2>Install theme from WordPress.org</h2>';
        $this->install_form('theme');
        echo '<h2>Recent management activity</h2><table class="widefat striped"><thead><tr><th>Time (UTC)</th><th>User ID</th><th>Action</th><th>Target</th><th>Result</th></tr></thead><tbody>';
        foreach ((array) get_option(self::AUDIT_OPTION, []) as $entry) {
            echo '<tr><td>' . esc_html($entry['time'] ?? '') . '</td><td>' . esc_html((string) ($entry['user'] ?? '')) . '</td><td>' . esc_html($entry['action'] ?? '') . '</td><td><code>' . esc_html($entry['target'] ?? '') . '</code></td><td>' . esc_html($entry['result'] ?? '') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function action_form($operation, $type, $slug, $label) {
        $confirm = in_array($operation, ['delete', 'update', 'activate', 'deactivate'], true);
        echo '<form style="display:inline-block;margin:2px" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(' . esc_attr(wp_json_encode('Confirm ' . strtolower($label) . ' for ' . $slug . '?')) . ');">';
        echo '<input type="hidden" name="action" value="wpgc_manage_item">';
        echo '<input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
        echo '<input type="hidden" name="type" value="' . esc_attr($type) . '">';
        echo '<input type="hidden" name="slug" value="' . esc_attr($slug) . '">';
        wp_nonce_field('wpgc_manage_item');
        submit_button($label, $operation === 'delete' ? 'delete' : 'secondary', 'submit', false, ['style' => 'padding:2px 8px;height:auto']);
        echo '</form>';
    }

    private function install_form($type) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(' . esc_attr(wp_json_encode('Install this ' . $type . ' from WordPress.org?')) . ');">';
        echo '<input type="hidden" name="action" value="wpgc_manage_item"><input type="hidden" name="operation" value="install">';
        echo '<input type="hidden" name="type" value="' . esc_attr($type) . '">';
        wp_nonce_field('wpgc_manage_item');
        echo '<input name="slug" required pattern="[a-z0-9][a-z0-9-]*" placeholder="WordPress.org slug"> ';
        submit_button('Install ' . esc_html($type), 'primary', 'submit', false);
        echo '</form>';
    }

    public function admin_action() {
        if (!$this->allowed()) wp_die('Forbidden', 403);
        check_admin_referer('wpgc_manage_item');
        $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : '';
        $operation = isset($_POST['operation']) ? sanitize_key(wp_unslash($_POST['operation'])) : '';
        $slug = isset($_POST['slug']) ? sanitize_text_field(wp_unslash($_POST['slug'])) : '';
        $result = $this->operate($type, $operation, $slug);
        $url = admin_url('admin.php?page=wpgc-remote-manager');
        if (is_wp_error($result)) {
            set_transient('wpgc_manage_notice_' . get_current_user_id(), $result->get_error_message(), 90);
            wp_safe_redirect(add_query_arg('wpgc_error', '1', $url));
            exit;
        }
        set_transient('wpgc_manage_notice_' . get_current_user_id(), 'Operation completed successfully.', 90);
        wp_safe_redirect(add_query_arg('wpgc_done', '1', $url));
        exit;
    }

    private function operate($type, $operation, $slug) {
        if (!in_array($type, ['plugin', 'theme'], true) || !in_array($operation, ['install', 'activate', 'deactivate', 'update', 'delete'], true)) {
            return new WP_Error('wpgc_invalid_action', 'Invalid operation.');
        }
        if (!$slug || strlen($slug) > 200 || strpos($slug, '..') !== false || strpos($slug, '/') === 0) {
            return new WP_Error('wpgc_invalid_target', 'Invalid target.');
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/theme.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        require_once ABSPATH . 'wp-admin/includes/update.php';

        $skin = new Automatic_Upgrader_Skin();
        $result = false;

        if ($type === 'plugin') {
            if ($operation === 'install') {
                if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) return new WP_Error('wpgc_bad_slug', 'Enter a valid WordPress.org plugin slug.');
                $api = plugins_api('plugin_information', ['slug' => $slug, 'fields' => ['sections' => false]]);
                if (is_wp_error($api)) return $api;
                $upgrader = new Plugin_Upgrader($skin);
                $result = $upgrader->install($api->download_link);
            } else {
                $installed = get_plugins();
                if (!isset($installed[$slug])) return new WP_Error('wpgc_not_found', 'Plugin file not found.');
                if ($operation === 'activate') $result = activate_plugin($slug);
                elseif ($operation === 'deactivate') { deactivate_plugins($slug); $result = true; }
                elseif ($operation === 'delete') {
                    if (is_plugin_active($slug)) return new WP_Error('wpgc_active_plugin', 'Deactivate the plugin before deleting it.');
                    $result = delete_plugins([$slug]);
                } else {
                    wp_update_plugins();
                    $upgrader = new Plugin_Upgrader($skin);
                    $result = $upgrader->upgrade($slug);
                }
            }
        } else {
            if ($operation === 'install') {
                if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) return new WP_Error('wpgc_bad_slug', 'Enter a valid WordPress.org theme slug.');
                $api = themes_api('theme_information', ['slug' => $slug, 'fields' => ['sections' => false]]);
                if (is_wp_error($api)) return $api;
                $upgrader = new Theme_Upgrader($skin);
                $result = $upgrader->install($api->download_link);
            } else {
                $theme = wp_get_theme($slug);
                if (!$theme->exists()) return new WP_Error('wpgc_not_found', 'Theme not found.');
                if ($operation === 'activate') { switch_theme($slug); $result = true; }
                elseif ($operation === 'delete') {
                    if ($slug === get_stylesheet() || $slug === get_template()) return new WP_Error('wpgc_active_theme', 'The active theme cannot be deleted.');
                    $result = delete_theme($slug);
                } else {
                    wp_update_themes();
                    $upgrader = new Theme_Upgrader($skin);
                    $result = $upgrader->upgrade($slug);
                }
            }
        }

        if (is_wp_error($result)) {
            $this->audit($type . '_' . $operation, $slug, 'error');
            return $result;
        }
        if (!$result) {
            $this->audit($type . '_' . $operation, $slug, 'failed');
            return new WP_Error('wpgc_operation_failed', 'WordPress did not complete the operation. Check filesystem permissions and update logs.');
        }
        $this->audit($type . '_' . $operation, $slug, 'success');
        return true;
    }

    public function routes() {
        $routes = [
            '/manage/plugins' => 'rest_plugins',
            '/manage/themes' => 'rest_themes',
            '/manage/audit' => 'rest_audit',
        ];
        foreach ($routes as $route => $callback) {
            register_rest_route('wpgc/v1', $route, [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, $callback],
                'permission_callback' => [$this, 'remote_permission'],
            ]);
        }
    }

    public function remote_permission($request) {
        $settings = get_option('wpgc_settings', []);
        $expected = is_array($settings) && isset($settings['remote_key_hash']) ? (string) $settings['remote_key_hash'] : '';
        $provided = (string) $request->get_header('x-wpgc-key');
        if ($expected === '' || $provided === '' || !hash_equals($expected, hash('sha256', $provided))) {
            return new WP_Error('wpgc_unauthorized', 'Remote API authentication required.', ['status' => 401]);
        }
        return true;
    }

    public function rest_plugins($request) {
        if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $items = [];
        foreach (get_plugins() as $file => $plugin) {
            $items[] = [
                'file' => $file,
                'name' => sanitize_text_field($plugin['Name'] ?? ''),
                'version' => sanitize_text_field($plugin['Version'] ?? ''),
                'active' => is_plugin_active($file),
            ];
        }
        return rest_ensure_response(['ok' => true, 'data' => $items]);
    }

    public function rest_themes($request) {
        $items = [];
        foreach (wp_get_themes() as $slug => $theme) {
            $items[] = [
                'stylesheet' => $slug,
                'name' => sanitize_text_field($theme->get('Name')),
                'version' => sanitize_text_field($theme->get('Version')),
                'active' => $slug === get_stylesheet(),
            ];
        }
        return rest_ensure_response(['ok' => true, 'data' => $items]);
    }

    public function rest_audit($request) {
        return rest_ensure_response(['ok' => true, 'data' => array_slice((array) get_option(self::AUDIT_OPTION, []), 0, 100)]);
    }
}
