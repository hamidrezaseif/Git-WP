<?php
/**
 * Remote management module for WP GitHub Connect.
 * Version: 0.4.0
 */
if (!defined('ABSPATH')) { exit; }

final class WPGC_Remote_Manager {
    const VERSION = '0.4.0';
    const AUDIT_OPTION = 'wpgc_audit_log';
    const RATE_PREFIX = 'wpgc_rate_';

    public function __construct() {
        add_action('admin_menu', [$this, 'menu'], 99);
        add_action('rest_api_init', [$this, 'routes']);
        add_action('admin_post_wpgc_manage_item', [$this, 'admin_action']);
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
        echo '<div class="wrap"><h1>WP GitHub Connect — Remote Management 0.4.0</h1>';
        echo '<p>These controls run locally on this WordPress site. Destructive actions require a confirmation phrase and are recorded in the audit log. Take a full backup before changes.</p>';
        echo '<h2>Plugins</h2><table class="widefat striped"><thead><tr><th>Plugin</th><th>Version</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($plugins as $file => $p) {
            $active = is_plugin_active($file);
            echo '<tr><td>' . esc_html($p['Name']) . '<br><code>' . esc_html($file) . '</code></td><td>' . esc_html($p['Version']) . '</td><td>' . ($active ? 'Active' : 'Inactive') . '</td><td>';
            foreach (['update' => 'Update', ($active ? 'deactivate' : 'activate') => ($active ? 'Deactivate' : 'Activate'), 'delete' => 'Delete'] as $op => $label) {
                if ($op === 'delete' && $active) continue;
                $this->action_form($op, 'plugin', $file, $label);
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<h2>Install plugin from WordPress.org</h2>';
        $this->install_form('plugin');
        echo '<h2>Themes</h2><table class="widefat striped"><thead><tr><th>Theme</th><th>Version</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($themes as $slug => $theme) {
            $active = $slug === get_stylesheet();
            echo '<tr><td>' . esc_html($theme->get('Name')) . '<br><code>' . esc_html($slug) . '</code></td><td>' . esc_html($theme->get('Version')) . '</td><td>' . ($active ? 'Active' : 'Inactive') . '</td><td>';
            foreach (['update' => 'Update', 'activate' => 'Activate', 'delete' => 'Delete'] as $op => $label) {
                if ($op === 'delete' && $active) continue;
                $this->action_form($op, 'theme', $slug, $label);
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<h2>Install theme from WordPress.org</h2>';
        $this->install_form('theme');
        echo '<h2>Recent management activity</h2><table class="widefat striped"><thead><tr><th>Time (UTC)</th><th>User ID</th><th>Action</th><th>Target</th><th>Result</th></tr></thead><tbody>';
        foreach ((array)get_option(self::AUDIT_OPTION, []) as $entry) {
            echo '<tr><td>' . esc_html($entry['time'] ?? '') . '</td><td>' . esc_html((string)($entry['user'] ?? '')) . '</td><td>' . esc_html($entry['action'] ?? '') . '</td><td><code>' . esc_html($entry['target'] ?? '') . '</code></td><td>' . esc_html($entry['result'] ?? '') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function action_form($op, $type, $slug, $label) {
        echo '<form style="display:inline-block;margin:2px" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="wpgc_manage_item"><input type="hidden" name="operation" value="' . esc_attr($op) . '"><input type="hidden" name="type" value="' . esc_attr($type) . '"><input type="hidden" name="slug" value="' . esc_attr($slug) . '">';
        wp_nonce_field('wpgc_manage_item');
        if (in_array($op, ['delete'], true)) echo '<input type="hidden" name="confirm" value="' . esc_attr(strtoupper($type) . ' DELETE') . '">';
        submit_button($label, $op === 'delete' ? 'delete' : 'secondary', 'submit', false, ['style'=>'padding:2px 8px;height:auto']);
        echo '</form>';
    }

    private function install_form($type) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="wpgc_manage_item"><input type="hidden" name="operation" value="install"><input type="hidden" name="type" value="' . esc_attr($type) . '">';
        wp_nonce_field('wpgc_manage_item');
        echo '<input name="slug" required pattern="[a-z0-9][a-z0-9-]*" placeholder="wordpress.org slug"> ';
        submit_button('Install ' . esc_html($type), 'primary', 'submit', false);
        echo '</form>';
    }

    public function admin_action() {
        if (!$this->allowed()) wp_die('Forbidden', 403);
        check_admin_referer('wpgc_manage_item');
        $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : '';
        $op = isset($_POST['operation']) ? sanitize_key(wp_unslash($_POST['operation'])) : '';
        $slug = isset($_POST['slug']) ? sanitize_text_field(wp_unslash($_POST['slug'])) : '';
        $confirm = isset($_POST['confirm']) ? sanitize_text_field(wp_unslash($_POST['confirm'])) : '';
        $result = $this->operate($type, $op, $slug, $confirm);
        $url = admin_url('admin.php?page=wpgc-remote-manager');
        if (is_wp_error($result)) {
            set_transient('wpgc_manage_notice_' . get_current_user_id(), $result->get_error_message(), 60);
            wp_safe_redirect(add_query_arg('wpgc_error', '1', $url)); exit;
        }
        set_transient('wpgc_manage_notice_' . get_current_user_id(), 'Operation completed.', 60);
        wp_safe_redirect(add_query_arg('wpgc_done', '1', $url)); exit;
    }

    private function operate($type, $op, $slug, $confirm = '') {
        if (!in_array($type, ['plugin', 'theme'], true) || !in_array($op, ['install','activate','deactivate','update','delete'], true)) return new WP_Error('wpgc_invalid_action', 'Invalid operation.');
        if (!$slug || strlen($slug) > 200 || strpos($slug, '..') !== false) return new WP_Error('wpgc_invalid_target', 'Invalid target.');
        if ($op === 'delete' && $confirm !== strtoupper($type) . ' DELETE') return new WP_Error('wpgc_confirmation_required', 'Delete confirmation missing.');
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/theme.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        require_once ABSPATH . 'wp-admin/includes/update.php';
        $skin = new Automatic_Upgrader_Skin();
        if ($type === 'plugin') {
            if ($op === 'install') {
                if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) return new WP_Error('wpgc_bad_slug', 'Use a WordPress.org plugin slug.');
                $api = plugins_api('plugin_information', ['slug'=>$slug, 'fields'=>['sections'=>false]]);
                if (is_wp_error($api)) return $api;
                $upgrader = new Plugin_Upgrader($skin);
                $ok = $upgrader->install($api->download_link);
            } else {
                if (!isset(get_plugins()[$slug])) return new WP_Error('wpgc_not_found', 'Plugin file not found.');
                if ($op === 'activate') $ok = activate_plugin($slug);
                elseif ($op === 'deactivate') { deactivate_plugins($slug); $ok = true; }
                elseif ($op === 'delete') $ok = delete_plugins([$slug]);
                else {
                    wp_update_plugins();
                    $upgrader = new Plugin_Upgrader($skin);
                    $ok = $upgrader->upgrade($slug);
                }
            }
        } else {
            if ($op === 'install') {
                if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) return new WP_Error('wpgc_bad_slug', 'Use a WordPress.org theme slug.');
                $api = themes_api('theme_information', ['slug'=>$slug, 'fields'=>['sections'=>false]]);
                if (is_wp_error($api)) return $api;
                $upgrader = new Theme_Upgrader($skin);
                $ok = $upgrader->install($api->download_link);
            } else {
                $theme = wp_get_theme($slug);
                if (!$theme->exists()) return new WP_Error('wpgc_not_found', 'Theme not found.');
                if ($op === 'activate') { switch_theme($slug); $ok = true; }
                elseif ($op === 'delete') $ok = delete_theme($slug);
                else {
                    wp_update_themes();
                    $upgrader = new Theme_Upgrader($skin);
                    $ok = $upgrader->upgrade($slug);
                }
            }
        }
        if (is_wp_error($ok)) { $this->audit($type . '_' . $op, $slug, 'error'); return $ok; }
        if (!$ok) { $this->audit($type . '_' . $op, $slug, 'failed'); return new WP_Error('wpgc_operation_failed', 'WordPress upgrader did not complete the operation.'); }
        $this->audit($type . '_' . $op, $slug, 'success');
        return true;
    }

    public function routes() {
        $defs = [
            '/manage/plugins' => ['GET', 'rest_plugins'],
            '/manage/themes' => ['GET', 'rest_themes'],
            '/manage/plugins/action' => ['POST', 'rest_plugin_action'],
            '/manage/themes/action' => ['POST', 'rest_theme_action'],
            '/manage/settings' => ['GET', 'rest_settings_get'],
            '/manage/settings' => ['POST', 'rest_settings_update'],
            '/manage/audit' => ['GET', 'rest_audit'],
        ];
        foreach ($defs as $path => $def) {
            register_rest_route('wpgc/v1', $path, [
                'methods' => $def[0],
                'callback' => [$this, $def[1]],
                'permission_callback' => [$this, 'remote_permission'],
            ]);
        }
    }

    public function remote_permission($request) {
        $settings = get_option('wpgc_settings', []);
        $expected = is_array($settings) ? ($settings['remote_key_hash'] ?? '') : '';
        $provided = (string)$request->get_header('x-wpgc-key');
        if (!$expected || !$provided || !hash_equals($expected, hash('sha256', $provided))) {
            return new WP_Error('wpgc_unauthorized', 'Remote API authentication required.', ['status'=>401]);
        }
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
        $key = self::RATE_PREFIX . hash('sha256', $ip);
        $count = (int)get_transient($key);
        if ($count >= 60) return new WP_Error('wpgc_rate_limited', 'Rate limit exceeded.', ['status'=>429]);
        set_transient($key, $count + 1, MINUTE_IN_SECONDS);
        return true;
    }

    private function response($data) {
        return rest_ensure_response(['ok'=>true, 'generated_at'=>gmdate('c'), 'data'=>$data]);
    }

    public function rest_plugins() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $items = [];
        foreach (get_plugins() as $file=>$p) $items[] = ['file'=>$file, 'name'=>$p['Name'] ?? '', 'version'=>$p['Version'] ?? '', 'active'=>is_plugin_active($file)];
        return $this->response($items);
    }

    public function rest_themes() {
        $items = [];
        foreach (wp_get_themes() as $slug=>$theme) $items[] = ['slug'=>$slug, 'name'=>$theme->get('Name'), 'version'=>$theme->get('Version'), 'active'=>$slug===get_stylesheet()];
        return $this->response($items);
    }

    public function rest_plugin_action($request) { return $this->rest_action($request, 'plugin'); }
    public function rest_theme_action($request) { return $this->rest_action($request, 'theme'); }

    private function rest_action($request, $type) {
        $p = $request->get_json_params();
        $op = sanitize_key($p['operation'] ?? '');
        $slug = sanitize_text_field($p['slug'] ?? '');
        $confirm = sanitize_text_field($p['confirm'] ?? '');
        $result = $this->operate($type, $op, $slug, $confirm);
        if (is_wp_error($result)) return $result;
        return $this->response(['operation'=>$op, 'type'=>$type, 'target'=>$slug, 'completed'=>true]);
    }

    public function rest_settings_get() {
        $keys = ['blogname','blogdescription','timezone_string','date_format','time_format','permalink_structure'];
        $out = [];
        foreach ($keys as $key) $out[$key] = get_option($key);
        return $this->response($out);
    }

    public function rest_settings_update($request) {
        $p = $request->get_json_params();
        $allowed = ['blogname','blogdescription','timezone_string','date_format','time_format','permalink_structure'];
        $changed = [];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, (array)$p)) continue;
            $value = is_scalar($p[$key]) ? sanitize_text_field((string)$p[$key]) : '';
            if ($key === 'timezone_string' && $value && !in_array($value, timezone_identifiers_list(), true)) return new WP_Error('wpgc_invalid_timezone', 'Invalid timezone.', ['status'=>400]);
            update_option($key, $value);
            $changed[] = $key;
        }
        if (in_array('permalink_structure', $changed, true)) flush_rewrite_rules(false);
        $this->audit('settings_update', implode(',', $changed), 'success');
        return $this->response(['updated'=>$changed]);
    }

    public function rest_audit() {
        return $this->response(array_slice((array)get_option(self::AUDIT_OPTION, []), 0, 100));
    }
}

new WPGC_Remote_Manager();
