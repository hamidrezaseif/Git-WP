<?php
/**
 * Plugin Name: WP GitHub Connect
 * Description: GitHub-backed code editing, WordPress diagnostics, and authenticated remote site management.
 * Version: 0.5.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Hamidreza Seif
 * License: GPL-2.0-or-later
 * Text Domain: wp-github-connect
 */
if (!defined('ABSPATH')) { exit; }

final class WP_GitHub_Connect_V031 {
    const OPTION = 'wpgc_settings';
    const NONCE = 'wpgc_v030';
    const MAX_BYTES = 1048576;

    public function __construct() {
        add_action('admin_menu', [$this, 'menu']);
        add_action('rest_api_init', [$this, 'register_api']);
        add_action('admin_post_wpgc_save_settings', [$this, 'save_settings']);
        add_action('admin_post_wpgc_local_save', [$this, 'save_local']);
        add_action('admin_post_wpgc_github_save', [$this, 'save_github']);
        add_action('admin_post_wpgc_disconnect', [$this, 'disconnect']);
    }

    private function settings() {
        return wp_parse_args(get_option(self::OPTION, []), ['token'=>'', 'repo'=>'', 'branch'=>'main', 'remote_key_hash'=>'']);
    }

    public function menu() {
        add_menu_page('WP GitHub Connect', 'GitHub Connect', 'manage_options', 'wp-github-connect', [$this, 'github_page'], 'dashicons-github', 58);
        add_submenu_page('wp-github-connect', 'Site Files', 'Site Files', 'manage_options', 'wpgc-site-files', [$this, 'files_page']);
        add_submenu_page('wp-github-connect', 'Installed Plugins', 'Installed Plugins', 'manage_options', 'wpgc-site-plugins', [$this, 'plugins_page']);
    }

    private function notice($message, $type='success') {
        echo '<div class="notice notice-' . esc_attr($type) . '"><p>' . esc_html($message) . '</p></div>';
    }

    public function save_settings() {
        if (!current_user_can('manage_options')) wp_die('Forbidden');
        check_admin_referer(self::NONCE);
        $old = $this->settings();
        $token = isset($_POST['token']) ? trim(sanitize_text_field(wp_unslash($_POST['token']))) : '';
        if ($token === '') $token = $old['token'];
        $repo = isset($_POST['repo']) ? sanitize_text_field(wp_unslash($_POST['repo'])) : '';
        $branch = isset($_POST['branch']) ? sanitize_text_field(wp_unslash($_POST['branch'])) : 'main';
        $remote_key = isset($_POST['remote_key']) ? trim((string) wp_unslash($_POST['remote_key'])) : '';
        $remote_key_hash = $old['remote_key_hash'];
        if ($remote_key !== '') {
            if (strlen($remote_key) < 32 || strlen($remote_key) > 200) wp_die('Remote API key must be 32-200 characters.');
            $remote_key_hash = hash('sha256', $remote_key);
        }
        if ($repo !== '' && !preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repo)) {
            wp_die('Repository must be owner/name.');
        }
        update_option(self::OPTION, ['token'=>$token, 'repo'=>$repo, 'branch'=>$branch, 'remote_key_hash'=>$remote_key_hash], false);
        wp_safe_redirect(admin_url('admin.php?page=wp-github-connect&saved=1')); exit;
    }

    public function disconnect() {
        if (!current_user_can('manage_options')) wp_die('Forbidden');
        check_admin_referer(self::NONCE);
        delete_option(self::OPTION);
        wp_safe_redirect(admin_url('admin.php?page=wp-github-connect&disconnected=1')); exit;
    }

    private function github_request($method, $path, $body=null) {
        $s = $this->settings();
        if (!$s['token']) return new WP_Error('wpgc_no_token', 'GitHub token is not configured.');
        $args = [
            'method'=>$method, 'timeout'=>25,
            'headers'=>[
                'Accept'=>'application/vnd.github+json',
                'Authorization'=>'Bearer ' . $s['token'],
                'X-GitHub-Api-Version'=>'2022-11-28',
                'User-Agent'=>'WP-GitHub-Connect'
            ]
        ];
        if ($body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }
        $response = wp_remote_request('https://api.github.com' . $path, $args);
        if (is_wp_error($response)) return $response;
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300) {
            $message = is_array($data) && isset($data['message']) ? sanitize_text_field($data['message']) : 'GitHub API request failed.';
            return new WP_Error('wpgc_github_' . $code, 'GitHub API (' . $code . '): ' . $message);
        }
        return $data;
    }

    public function github_page() {
        if (!current_user_can('manage_options')) return;
        $s = $this->settings();
        echo '<div class="wrap"><h1>WP GitHub Connect 0.4.1</h1>';
        if (isset($_GET['saved'])) $this->notice('Settings saved.');
        if (isset($_GET['disconnected'])) $this->notice('GitHub connection settings removed.');
        echo '<p>Configure a GitHub repository and edit existing text files in that repository. Commits are written directly to the selected branch.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="wpgc_save_settings">';
        wp_nonce_field(self::NONCE);
        echo '<table class="form-table"><tr><th>Fine-grained GitHub token</th><td><input class="regular-text" type="password" name="token" autocomplete="new-password" placeholder="' . ($s['token'] ? 'Token saved; enter only to replace' : 'github_pat_...') . '"><p class="description">Grant Contents: Read and write and Metadata: Read-only, restricted to this repository.</p></td></tr>';
        echo '<tr><th>Repository</th><td><input class="regular-text" name="repo" value="' . esc_attr($s['repo']) . '" placeholder="owner/repository"></td></tr>';
        echo '<tr><th>Branch</th><td><input class="regular-text" name="branch" value="' . esc_attr($s['branch']) . '"></td></tr>';
        echo '<tr><th>Remote API key</th><td><input class="regular-text" type="password" name="remote_key" autocomplete="new-password" placeholder="' . ($s['remote_key_hash'] ? 'Key saved; enter only to replace' : 'Generate a random key of 32+ characters') . '"><p class="description">Enables authenticated, read-only remote diagnostics. The key is stored as a SHA-256 hash and cannot be retrieved.</p></td></tr></table>';
        submit_button('Save GitHub settings'); echo '</form>';
        if ($s['token']) {
            $user = $this->github_request('GET', '/user');
            if (is_wp_error($user)) $this->notice($user->get_error_message(), 'error');
            else echo '<p>Connected to GitHub as <strong>@' . esc_html($user['login']) . '</strong>.</p>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="wpgc_disconnect">';
            wp_nonce_field(self::NONCE); submit_button('Disconnect GitHub', 'delete', 'submit', false); echo '</form>';
        }
        if ($s['token'] && $s['repo']) {
            echo '<hr><h2>Repository file editor</h2>';
            $path = isset($_GET['path']) ? sanitize_text_field(wp_unslash($_GET['path'])) : '';
            if ($path !== '') {
                $api = '/repos/' . $s['repo'] . '/contents/' . implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/')))) . '?ref=' . rawurlencode($s['branch']);
                $file = $this->github_request('GET', $api);
                if (is_wp_error($file)) $this->notice($file->get_error_message(), 'error');
                elseif (isset($file['content'], $file['sha'])) {
                    $content = base64_decode(preg_replace('/\s+/', '', $file['content']), true);
                    if ($content === false || strlen($content) > self::MAX_BYTES) $this->notice('Unsupported or larger-than-1MB file.', 'error');
                    else {
                        echo '<p>Editing <code>' . esc_html($path) . '</code></p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="wpgc_github_save">';
                        wp_nonce_field(self::NONCE);
                        echo '<input type="hidden" name="path" value="' . esc_attr($path) . '"><input type="hidden" name="sha" value="' . esc_attr($file['sha']) . '"><textarea name="content" spellcheck="false" style="width:100%;min-height:420px;font:13px/1.5 monospace">' . esc_textarea($content) . '</textarea>';
                        submit_button('Commit changes to GitHub'); echo '</form>';
                    }
                }
            } else {
                echo '<form method="get"><input type="hidden" name="page" value="wp-github-connect"><input class="regular-text" name="path" placeholder="Repository file path, e.g. README.md" required>';
                submit_button('Open repository file', 'secondary', '', false); echo '</form>';
            }
        }
        echo '</div>';
    }

    public function save_github() {
        if (!current_user_can('manage_options')) wp_die('Forbidden');
        check_admin_referer(self::NONCE);
        $s = $this->settings();
        $path = isset($_POST['path']) ? ltrim(sanitize_text_field(wp_unslash($_POST['path'])), '/') : '';
        $sha = isset($_POST['sha']) ? sanitize_text_field(wp_unslash($_POST['sha'])) : '';
        $content = isset($_POST['content']) ? wp_unslash($_POST['content']) : '';
        if (!$path || strpos($path, '..') !== false || !$sha || strlen($content) > self::MAX_BYTES) wp_die('Invalid file or content.');
        $payload = ['message'=>'Update ' . $path . ' via WP GitHub Connect', 'content'=>base64_encode($content), 'sha'=>$sha, 'branch'=>$s['branch']];
        $url = '/repos/' . $s['repo'] . '/contents/' . implode('/', array_map('rawurlencode', explode('/', $path)));
        $result = $this->github_request('PUT', $url, $payload);
        if (is_wp_error($result)) {
            set_transient('wpgc_admin_error_' . get_current_user_id(), $result->get_error_message(), 60);
            wp_safe_redirect(admin_url('admin.php?page=wp-github-connect')); exit;
        }
        wp_safe_redirect(admin_url('admin.php?page=wp-github-connect&committed=1')); exit;
    }

    private function local_file($relative) {
        $relative = str_replace('\\', '/', (string)$relative);
        if ($relative === '' || strpos($relative, '..') !== false || strpos($relative, "\0") !== false || $relative[0] === '/') return new WP_Error('bad_path', 'Invalid file path.');
        $parts = explode('/', $relative);
        foreach ($parts as $part) {
            if ($part === '' || $part[0] === '.') return new WP_Error('blocked_path', 'Hidden and sensitive paths are blocked.');
        }
        $blocked = ['wp-config.php','wp-config-sample.php','.env','.user.ini','php.ini','authorized_keys','.htaccess'];
        if (in_array(strtolower(basename($relative)), $blocked, true)) return new WP_Error('blocked_file', 'This sensitive file is blocked.');
        $root = realpath(ABSPATH);
        $candidate = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $real = realpath($candidate);
        if (!$real || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($real) || is_link($candidate)) return new WP_Error('not_found', 'File not found or outside the WordPress directory.');
        return $real;
    }

    private function editable($file) {
        $allowed = ['php','phtml','inc','css','scss','js','mjs','json','html','htm','txt','md','xml','yml','yaml','svg','po','pot','sql','conf','ini'];
        return in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), $allowed, true);
    }

    private function files_url($args=[]) {
        return add_query_arg(array_merge(['page'=>'wpgc-site-files'], $args), admin_url('admin.php'));
    }

    public function files_page() {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>WordPress Site Files</h1><p>Browse files under the WordPress installation directory. Text files up to 1MB can be edited. A backup is created before each save.</p>';
        $err = get_transient('wpgc_admin_error_' . get_current_user_id());
        if ($err) { delete_transient('wpgc_admin_error_' . get_current_user_id()); $this->notice($err, 'error'); }
        $rel = isset($_GET['file']) ? sanitize_text_field(wp_unslash($_GET['file'])) : '';
        if ($rel !== '') {
            $file = $this->local_file($rel);
            if (is_wp_error($file)) $this->notice($file->get_error_message(), 'error');
            elseif (!$this->editable($file) || filesize($file) > self::MAX_BYTES) $this->notice('Unsupported file type or file exceeds 1MB.', 'error');
            else {
                echo '<p><code>' . esc_html($rel) . '</code></p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="wpgc_local_save"><input type="hidden" name="file_path" value="' . esc_attr($rel) . '">';
                wp_nonce_field(self::NONCE);
                echo '<textarea name="content" spellcheck="false" style="width:100%;min-height:500px;font:13px/1.5 monospace">' . esc_textarea(file_get_contents($file)) . '</textarea>';
                submit_button('Save file with backup'); echo '</form>';
            }
        } else {
            $dir = isset($_GET['dir']) ? sanitize_text_field(wp_unslash($_GET['dir'])) : '';
            $root = realpath(ABSPATH); $current = $root;
            if ($dir !== '') {
                $candidate = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dir));
                if ($candidate && strpos($candidate, $root . DIRECTORY_SEPARATOR) === 0 && is_dir($candidate)) $current = $candidate;
                else $this->notice('Invalid directory.', 'error');
            }
            $relative_dir = ltrim(str_replace(wp_normalize_path($root), '', wp_normalize_path($current)), '/');
            echo '<p>Current path: <code>/' . esc_html($relative_dir) . '</code></p>';
            if ($relative_dir !== '') {
                $parent = dirname($relative_dir); if ($parent === '.') $parent = '';
                echo '<p><a href="' . esc_url($this->files_url(['dir'=>$parent])) . '">Parent directory</a></p>';
            }
            $items = @scandir($current);
            if ($items) {
                echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Type</th><th>Size</th><th>Action</th></tr></thead><tbody>';
                foreach ($items as $item) {
                    if ($item === '.' || $item === '..' || $item[0] === '.' || in_array(strtolower($item), ['wp-config.php','wp-config-sample.php'], true)) continue;
                    $full = $current . DIRECTORY_SEPARATOR . $item;
                    if (is_link($full)) continue;
                    $path = ltrim(($relative_dir ? $relative_dir . '/' : '') . $item, '/');
                    if (is_dir($full)) echo '<tr><td>📁 ' . esc_html($item) . '</td><td>Directory</td><td>—</td><td><a href="' . esc_url($this->files_url(['dir'=>$path])) . '">Open</a></td></tr>';
                    elseif (is_file($full)) {
                        $can = $this->editable($full) && filesize($full) <= self::MAX_BYTES && !in_array(strtolower($item), ['.htaccess','.user.ini'], true);
                        echo '<tr><td>' . esc_html($item) . '</td><td>' . ($can ? 'Text' : 'Read-only / unsupported') . '</td><td>' . esc_html(size_format(filesize($full))) . '</td><td>' . ($can ? '<a href="' . esc_url($this->files_url(['file'=>$path])) . '">Edit</a>' : '—') . '</td></tr>';
                    }
                }
                echo '</tbody></table>';
            }
        }
        echo '</div>';
    }

    public function save_local() {
        if (!current_user_can('manage_options')) wp_die('Forbidden');
        check_admin_referer(self::NONCE);
        $rel = isset($_POST['file_path']) ? sanitize_text_field(wp_unslash($_POST['file_path'])) : '';
        $body = isset($_POST['content']) ? wp_unslash($_POST['content']) : '';
        $file = $this->local_file($rel);
        if (is_wp_error($file)) wp_die(esc_html($file->get_error_message()));
        if (!$this->editable($file) || filesize($file) > self::MAX_BYTES || strlen($body) > self::MAX_BYTES) wp_die('Unsupported file or content exceeds 1MB.');
        if (!is_writable($file)) wp_die('File is not writable.');
        $backup_dir = WP_CONTENT_DIR . '/.wpgc-backups';
        if (!is_dir($backup_dir) && !wp_mkdir_p($backup_dir)) wp_die('Could not create backup directory.');
        if (!file_exists($backup_dir . '/index.php')) file_put_contents($backup_dir . '/index.php', "<?php // Silence is golden.\n");
        if (!file_exists($backup_dir . '/.htaccess')) file_put_contents($backup_dir . '/.htaccess', "Deny from all\n");
        $backup = $backup_dir . '/' . gmdate('Ymd-His') . '-' . substr(sha1($rel), 0, 12) . '.bak';
        if (!copy($file, $backup)) wp_die('Backup failed; file was not changed.');
        if (file_put_contents($file, $body, LOCK_EX) === false) wp_die('Save failed. A backup exists.');
        wp_safe_redirect($this->files_url(['file'=>$rel, 'saved'=>1])); exit;
    }

    public function plugins_page() {
        if (!current_user_can('manage_options')) return;
        if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $plugins = get_plugins();
        echo '<div class="wrap"><h1>Installed Plugins</h1><table class="widefat striped"><thead><tr><th>Plugin</th><th>Version</th><th>Status</th><th>Main file</th></tr></thead><tbody>';
        foreach ($plugins as $plugin_file=>$data) {
            $active = is_plugin_active($plugin_file);
            $rel = 'wp-content/plugins/' . $plugin_file;
            echo '<tr><td><strong>' . esc_html($data['Name']) . '</strong><br><small>' . esc_html($data['Description']) . '</small></td><td>' . esc_html($data['Version']) . '</td><td>' . ($active ? 'Active' : 'Inactive') . '</td><td><a href="' . esc_url($this->files_url(['file'=>$rel])) . '">' . esc_html($plugin_file) . '</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    /**
     * Authenticated read-only REST API.
     * All endpoints require X-WPGC-Key. The raw key is never stored.
     */
    public function register_api() {
        $routes = [
            '/site' => 'api_site',
            '/health' => 'api_health',
            '/plugins' => 'api_plugins',
            '/themes' => 'api_themes',
            '/cron' => 'api_cron',
        ];
        foreach ($routes as $route => $callback) {
            register_rest_route('wpgc/v1', $route, [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, $callback],
                'permission_callback' => [$this, 'api_permission'],
            ]);
        }
    }

    public function api_permission($request) {
        $s = $this->settings();
        $provided = (string) $request->get_header('x-wpgc-key');
        if (!$provided || empty($s['remote_key_hash'])) {
            return new WP_Error('wpgc_unauthorized', 'Remote API authentication required.', ['status' => 401]);
        }
        if (!hash_equals($s['remote_key_hash'], hash('sha256', $provided))) {
            return new WP_Error('wpgc_unauthorized', 'Invalid remote API key.', ['status' => 401]);
        }
        return true;
    }

    private function api_response($data) {
        return rest_ensure_response(['ok' => true, 'generated_at' => gmdate('c'), 'data' => $data]);
    }

    public function api_site($request) {
        global $wpdb;
        return $this->api_response([
            'name' => get_bloginfo('name'),
            'url' => get_site_url(),
            'home' => get_home_url(),
            'wordpress' => get_bloginfo('version'),
            'php' => PHP_VERSION,
            'multisite' => is_multisite(),
            'language' => get_locale(),
            'timezone' => wp_timezone_string(),
            'active_theme' => wp_get_theme()->get('Name'),
            'active_theme_version' => wp_get_theme()->get('Version'),
            'db_server' => method_exists($wpdb, 'db_server_info') ? $wpdb->db_server_info() : null,
            'memory_limit' => ini_get('memory_limit'),
            'debug_mode' => (defined('WP_DEBUG') && WP_DEBUG),
            'https' => is_ssl(),
        ]);
    }

    public function api_health($request) {
        global $wpdb;
        $db_ok = $wpdb->get_var('SELECT 1') == 1;
        $updates = get_site_transient('update_core');
        $plugin_updates = get_site_transient('update_plugins');
        $theme_updates = get_site_transient('update_themes');
        $active = (array) get_option('active_plugins', []);
        $all = function_exists('get_plugins') ? get_plugins() : [];
        $autoload = $wpdb->get_var("SELECT COALESCE(SUM(LENGTH(option_value)),0) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')");
        $issues = [];
        if (!$db_ok) $issues[] = 'database_connection_failed';
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) $issues[] = 'debug_logging_enabled';
        if (count($active) > 50) $issues[] = 'high_active_plugin_count';
        return $this->api_response([
            'database' => ['connected' => (bool) $db_ok, 'server_version' => $wpdb->db_version()],
            'plugins' => ['installed' => count($all), 'active' => count($active), 'inactive' => max(0, count($all)-count($active)), 'updates_available' => isset($plugin_updates->response) ? count((array)$plugin_updates->response) : 0],
            'themes' => ['updates_available' => isset($theme_updates->response) ? count((array)$theme_updates->response) : 0],
            'wordpress_updates_available' => !empty($updates->updates) ? count((array)$updates->updates) : 0,
            'autoloaded_options_bytes' => (int) $autoload,
            'cron_event_count' => count(_get_cron_array() ?: []),
            'issues' => $issues,
        ]);
    }

    public function api_plugins($request) {
        if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $update_plugins = get_site_transient('update_plugins');
        $update_response = (is_object($update_plugins) && isset($update_plugins->response) && is_array($update_plugins->response)) ? $update_plugins->response : [];
        $items = [];
        foreach (get_plugins() as $file => $plugin) {
            $items[] = [
                'file' => $file,
                'name' => sanitize_text_field($plugin['Name'] ?? ''),
                'version' => sanitize_text_field($plugin['Version'] ?? ''),
                'active' => is_plugin_active($file),
                'update_available' => isset($update_response[$file]),
            ];
        }
        return $this->api_response($items);
    }

    public function api_themes($request) {
        $items = [];
        foreach (wp_get_themes() as $stylesheet => $theme) {
            $items[] = [
                'stylesheet' => $stylesheet,
                'name' => sanitize_text_field($theme->get('Name')),
                'version' => sanitize_text_field($theme->get('Version')),
                'active' => $stylesheet === get_stylesheet(),
            ];
        }
        return $this->api_response($items);
    }

    public function api_cron($request) {
        $events = [];
        foreach (_get_cron_array() ?: [] as $timestamp => $hooks) {
            foreach ($hooks as $hook => $instances) {
                $events[] = ['hook' => sanitize_key($hook), 'next_run_gmt' => gmdate('c', (int)$timestamp), 'instances' => count($instances)];
                if (count($events) >= 300) break 2;
            }
        }
        return $this->api_response(['count' => count($events), 'events' => $events]);
    }

}
require_once __DIR__ . '/includes/class-wpgc-remote-manager.php';
require_once __DIR__ . '/includes/class-wpgc-github-updater.php';
require_once __DIR__ . '/includes/class-wpgc-remote-agent.php';
new WP_GitHub_Connect_V031();
new WPGC_Remote_Manager();
new WPGC_GitHub_Updater_041(__FILE__);
new WPGC_Remote_Agent_050();
