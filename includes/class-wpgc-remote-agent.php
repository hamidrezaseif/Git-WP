<?php
/**
 * Authenticated remote operations for WP GitHub Connect.
 *
 * @package WP_GitHub_Connect
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WPGC_Remote_Agent_050')) {
    final class WPGC_Remote_Agent_050 {
        const AUDIT_OPTION = 'wpgc_remote_agent_audit_050';
        const MAX_BODY_BYTES = 1048576;
        const MAX_REQUESTS_PER_MINUTE = 30;

        public function __construct() {
            add_action('rest_api_init', [$this, 'register_routes']);
            add_action('admin_menu', [$this, 'admin_menu']);
        }


        public function admin_menu() {
            add_submenu_page('wp-github-connect', 'Remote Agent', 'Remote Agent', 'manage_options', 'wpgc-remote-agent', [$this, 'admin_page']);
        }

        public function admin_page() {
            if (!current_user_can('manage_options')) return;
            $base = rest_url('wpgc/v1/remote');
            echo '<div class="wrap"><h1>WP GitHub Connect — Remote Agent 0.5.0</h1>';
            echo '<p>This agent exposes narrowly scoped, authenticated operations. It does not expose PHP eval, shell execution, arbitrary HTTP fetches, or WordPress core file writes.</p>';
            echo '<h2>Endpoints</h2><ul>';
            echo '<li><code>GET ' . esc_html($base . '/status') . '</code> — runtime and filesystem capability check.</li>';
            echo '<li><code>POST ' . esc_html($base . '/execute') . '</code> — allowlisted plugin/theme install, update, activate, deactivate and delete operations.</li>';
            echo '<li><code>POST ' . esc_html($base . '/file') . '</code> — write a text file under <code>wp-content/plugins/</code> or <code>wp-content/themes/</code>, with backup and optional SHA-256 conflict detection.</li>';
            echo '</ul><h2>Request authentication</h2><p>Every request must use HTTPS and include <code>X-WPGC-Key</code>, <code>X-WPGC-Timestamp</code> (Unix time), and a unique <code>X-WPGC-Nonce</code> (20–100 URL-safe characters). Timestamps expire after five minutes; nonces are single-use; the API is rate-limited to 30 requests per minute.</p>';
            echo '<h2>Operation examples</h2><p>POST <code>/execute</code> JSON: <code>{"action":"plugin_install","slug":"woocommerce"}</code></p>';
            echo '<p>Allowed actions: <code>plugin_install</code>, <code>plugin_activate</code>, <code>plugin_deactivate</code>, <code>plugin_update</code>, <code>plugin_delete</code>, <code>theme_install</code>, <code>theme_activate</code>, <code>theme_update</code>, <code>theme_delete</code>.</p>';
            echo '<p>POST <code>/file</code> JSON: <code>{"path":"wp-content/plugins/my-addon/my-addon.php","content":"...","expected_sha256":"..."}</code>. Omit <code>expected_sha256</code> only when creating a new file.</p>';
            echo '<div class="notice notice-warning inline"><p><strong>Important:</strong> Remote file writes can execute PHP when a plugin is activated. Use a staging site first and retain an independent host-level backup. Never share the remote key in chat or source control.</p></div>';
            echo '</div>';
        }

        public function register_routes() {
            register_rest_route('wpgc/v1', '/remote/status', [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'status'],
                'permission_callback' => [$this, 'authorize'],
            ]);
            register_rest_route('wpgc/v1', '/remote/execute', [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'execute'],
                'permission_callback' => [$this, 'authorize'],
                'args' => [
                    'action' => ['required' => true, 'type' => 'string'],
                    'type' => ['required' => false, 'type' => 'string'],
                    'slug' => ['required' => false, 'type' => 'string'],
                ],
            ]);
            register_rest_route('wpgc/v1', '/remote/file', [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'write_file'],
                'permission_callback' => [$this, 'authorize'],
            ]);
        }

        public function authorize($request) {
            if (strtolower((string) wp_parse_url(home_url(), PHP_URL_SCHEME)) !== 'https') {
                return new WP_Error('wpgc_https_required', 'Remote write operations require an HTTPS site URL.', ['status' => 403]);
            }

            $settings = get_option('wpgc_settings', []);
            $expected = is_array($settings) && isset($settings['remote_key_hash']) ? (string) $settings['remote_key_hash'] : '';
            $provided = (string) $request->get_header('x-wpgc-key');
            if ($expected === '' || $provided === '' || !hash_equals($expected, hash('sha256', $provided))) {
                return new WP_Error('wpgc_unauthorized', 'Remote API authentication failed.', ['status' => 401]);
            }

            $timestamp = (string) $request->get_header('x-wpgc-timestamp');
            $nonce = (string) $request->get_header('x-wpgc-nonce');
            if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300 || !preg_match('/^[A-Za-z0-9_-]{20,100}$/', $nonce)) {
                return new WP_Error('wpgc_invalid_request', 'A valid timestamp and unique nonce are required.', ['status' => 401]);
            }

            $nonce_key = 'wpgc_nonce_' . hash('sha256', $nonce);
            if (get_transient($nonce_key)) {
                return new WP_Error('wpgc_replay_blocked', 'This request nonce has already been used.', ['status' => 409]);
            }
            set_transient($nonce_key, 1, 10 * MINUTE_IN_SECONDS);

            $rate_key = 'wpgc_rate_' . hash('sha256', $provided . '|' . gmdate('YmdHi'));
            $count = (int) get_transient($rate_key);
            if ($count >= self::MAX_REQUESTS_PER_MINUTE) {
                return new WP_Error('wpgc_rate_limited', 'Remote request rate limit exceeded.', ['status' => 429]);
            }
            set_transient($rate_key, $count + 1, 2 * MINUTE_IN_SECONDS);

            return true;
        }

        public function status($request) {
            global $wp_version;
            require_once ABSPATH . 'wp-admin/includes/file.php';
            if (!function_exists('get_plugins')) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            return rest_ensure_response([
                'ok' => true,
                'agent' => '0.5.0',
                'wordpress' => $wp_version,
                'php' => PHP_VERSION,
                'site_url' => home_url('/'),
                'writable_plugins' => is_writable(WP_PLUGIN_DIR),
                'writable_themes' => is_writable(get_theme_root()),
                'filesystem_method' => get_filesystem_method(),
                'active_plugins' => array_values((array) get_option('active_plugins', [])),
                'timestamp' => gmdate('c'),
            ]);
        }

        public function execute($request) {
            $action = sanitize_key((string) $request->get_param('action'));
            $type = sanitize_key((string) $request->get_param('type'));
            $slug = sanitize_text_field((string) $request->get_param('slug'));

            $allowed = [
                'plugin_install', 'plugin_activate', 'plugin_deactivate', 'plugin_update', 'plugin_delete',
                'theme_install', 'theme_activate', 'theme_update', 'theme_delete',
            ];
            if (!in_array($action, $allowed, true)) {
                return new WP_Error('wpgc_action_not_allowed', 'Action is not in the remote allowlist.', ['status' => 400]);
            }

            $result = $this->run_operation($action, $slug);
            if (is_wp_error($result)) {
                $this->audit($action, $slug, 'error', $result->get_error_message());
                return $result;
            }
            $this->audit($action, $slug, 'success', 'Operation completed.');
            return rest_ensure_response(['ok' => true, 'action' => $action, 'target' => $slug, 'result' => 'completed']);
        }

        private function run_operation($action, $slug) {
            if ($slug === '' || strlen($slug) > 200 || strpos($slug, '..') !== false || strpos($slug, "\\0") !== false) {
                return new WP_Error('wpgc_invalid_target', 'Invalid operation target.', ['status' => 400]);
            }

            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            require_once ABSPATH . 'wp-admin/includes/theme.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
            require_once ABSPATH . 'wp-admin/includes/update.php';

            $skin = new Automatic_Upgrader_Skin();
            $result = false;

            if (strpos($action, 'plugin_') === 0) {
                $plugins = get_plugins();
                if ($action === 'plugin_install') {
                    if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) {
                        return new WP_Error('wpgc_bad_slug', 'Plugin installation accepts a WordPress.org plugin slug only.', ['status' => 400]);
                    }
                    $api = plugins_api('plugin_information', ['slug' => $slug, 'fields' => ['sections' => false]]);
                    if (is_wp_error($api)) return $api;
                    $upgrader = new Plugin_Upgrader($skin);
                    $result = $upgrader->install($api->download_link);
                } else {
                    if (!isset($plugins[$slug])) return new WP_Error('wpgc_plugin_not_found', 'Plugin file not found.', ['status' => 404]);
                    if ($action === 'plugin_activate') $result = activate_plugin($slug);
                    elseif ($action === 'plugin_deactivate') { deactivate_plugins($slug); $result = true; }
                    elseif ($action === 'plugin_delete') {
                        if (is_plugin_active($slug)) return new WP_Error('wpgc_active_plugin', 'Deactivate the plugin before deleting it.', ['status' => 409]);
                        $result = delete_plugins([$slug]);
                    } elseif ($action === 'plugin_update') {
                        wp_update_plugins();
                        $upgrader = new Plugin_Upgrader($skin);
                        $result = $upgrader->upgrade($slug);
                    }
                }
            } else {
                if ($action === 'theme_install') {
                    if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) {
                        return new WP_Error('wpgc_bad_slug', 'Theme installation accepts a WordPress.org theme slug only.', ['status' => 400]);
                    }
                    $api = themes_api('theme_information', ['slug' => $slug, 'fields' => ['sections' => false]]);
                    if (is_wp_error($api)) return $api;
                    $upgrader = new Theme_Upgrader($skin);
                    $result = $upgrader->install($api->download_link);
                } else {
                    $theme = wp_get_theme($slug);
                    if (!$theme->exists()) return new WP_Error('wpgc_theme_not_found', 'Theme not found.', ['status' => 404]);
                    if ($action === 'theme_activate') { switch_theme($slug); $result = true; }
                    elseif ($action === 'theme_delete') {
                        if ($slug === get_stylesheet() || $slug === get_template()) return new WP_Error('wpgc_active_theme', 'The active theme cannot be deleted.', ['status' => 409]);
                        $result = delete_theme($slug);
                    } elseif ($action === 'theme_update') {
                        wp_update_themes();
                        $upgrader = new Theme_Upgrader($skin);
                        $result = $upgrader->upgrade($slug);
                    }
                }
            }

            if (is_wp_error($result)) return $result;
            if (!$result) return new WP_Error('wpgc_operation_failed', 'WordPress did not complete the operation. Check filesystem permissions and upgrader logs.', ['status' => 500]);
            return true;
        }

        public function write_file($request) {
            $path = isset($request['path']) ? str_replace('\\', '/', (string) $request['path']) : '';
            $content = isset($request['content']) ? (string) $request['content'] : '';
            $expected_hash = isset($request['expected_sha256']) ? strtolower((string) $request['expected_sha256']) : '';

            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $allowed_extensions = ['php', 'phtml', 'inc', 'css', 'scss', 'js', 'mjs', 'json', 'html', 'htm', 'txt', 'md', 'xml', 'yml', 'yaml', 'svg', 'po', 'pot', 'sql', 'conf', 'ini'];
            if ($path === '' || strlen($content) > self::MAX_BODY_BYTES || strpos($path, "\\0") !== false || strpos($path, '..') !== false || $path[0] === '/' || !in_array($extension, $allowed_extensions, true)) {
                return new WP_Error('wpgc_invalid_file', 'Invalid file path or content size.', ['status' => 400]);
            }
            if (!preg_match('~^wp-content/(plugins|themes)/[A-Za-z0-9._/-]+$~', $path)) {
                return new WP_Error('wpgc_path_not_allowed', 'Remote file writes are restricted to wp-content/plugins and wp-content/themes.', ['status' => 403]);
            }

            $relative = substr($path, strlen('wp-content/'));
            $base = realpath(WP_CONTENT_DIR . '/' . strtok($relative, '/'));
            $root = realpath(WP_CONTENT_DIR);
            if (!$base || !$root || strpos($base, $root . DIRECTORY_SEPARATOR) !== 0) {
                return new WP_Error('wpgc_invalid_base', 'Target directory is unavailable.', ['status' => 400]);
            }
            $segments = explode('/', $relative);
            foreach ($segments as $segment) {
                if ($segment === '' || $segment[0] === '.' || $segment === '.' || $segment === '..') {
                    return new WP_Error('wpgc_hidden_path', 'Hidden paths are not writable.', ['status' => 403]);
                }
            }

            $target = WP_CONTENT_DIR . '/' . $relative;
            $parent = dirname($target);
            if (!is_dir($parent) && !wp_mkdir_p($parent)) {
                return new WP_Error('wpgc_mkdir_failed', 'Could not create target directory.', ['status' => 500]);
            }
            $real_parent = realpath($parent);
            if (!$real_parent || strpos($real_parent, $base . DIRECTORY_SEPARATOR) !== 0 && $real_parent !== $base) {
                return new WP_Error('wpgc_path_escape', 'Resolved target escapes the permitted directory.', ['status' => 403]);
            }
            if (is_link($target) || (file_exists($target) && !is_file($target))) {
                return new WP_Error('wpgc_unsafe_target', 'Symbolic links and non-file targets are blocked.', ['status' => 403]);
            }
            if (file_exists($target) && $expected_hash !== '' && !hash_equals($expected_hash, hash_file('sha256', $target))) {
                return new WP_Error('wpgc_file_conflict', 'Target file changed since it was read; refusing to overwrite.', ['status' => 409]);
            }

            $backup = $this->backup_file($target, $path);
            if (is_wp_error($backup)) return $backup;

            $temp = $target . '.wpgc-' . wp_generate_password(12, false, false) . '.tmp';
            if (file_put_contents($temp, $content, LOCK_EX) === false) {
                @unlink($temp);
                return new WP_Error('wpgc_write_failed', 'Could not write temporary file.', ['status' => 500]);
            }
            @chmod($temp, 0644);
            if (!@rename($temp, $target)) {
                @unlink($temp);
                return new WP_Error('wpgc_replace_failed', 'Could not atomically replace target file.', ['status' => 500]);
            }

            $this->audit('file_write', $path, 'success', 'Backup: ' . $backup);
            return rest_ensure_response([
                'ok' => true,
                'path' => $path,
                'sha256' => hash_file('sha256', $target),
                'backup' => $backup,
                'bytes' => filesize($target),
            ]);
        }

        private function backup_file($target, $relative) {
            if (!file_exists($target)) return 'none (new file)';
            // Keep backups outside the public WordPress document root.
            $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'wpgc-private-' . substr(hash('sha256', ABSPATH), 0, 16);
            if (is_link($dir)) return new WP_Error('wpgc_backup_dir', 'Unsafe backup directory.', ['status' => 500]);
            if (!is_dir($dir) && !@mkdir($dir, 0700, true)) return new WP_Error('wpgc_backup_dir', 'Could not create private backup directory.', ['status' => 500]);
            @chmod($dir, 0700);
            $name = gmdate('Ymd-His') . '-' . wp_generate_password(8, false, false) . '-' . substr(hash('sha256', $relative), 0, 12) . '.bak';
            $path = $dir . DIRECTORY_SEPARATOR . $name;
            if (!copy($target, $path)) return new WP_Error('wpgc_backup_failed', 'Backup failed; target was not changed.', ['status' => 500]);
            @chmod($path, 0600);
            return $name;
        }

        private function audit($action, $target, $status, $message) {
            $items = (array) get_option(self::AUDIT_OPTION, []);
            array_unshift($items, [
                'time' => gmdate('c'),
                'action' => sanitize_text_field($action),
                'target' => sanitize_text_field($target),
                'status' => sanitize_text_field($status),
                'message' => sanitize_text_field($message),
            ]);
            update_option(self::AUDIT_OPTION, array_slice($items, 0, 100), false);
        }
    }
}
