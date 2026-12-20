<?php
/**
 * GitHub update integration for WP GitHub Connect.
 * @package WP_GitHub_Connect
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WPGC_GitHub_Updater_041')) {
    final class WPGC_GitHub_Updater_041 {
        const METADATA_URL = 'https://raw.githubusercontent.com/hamidrezaseif/Git-WP/fix/1.2.1-single-install-main/update.json';
        const CACHE_KEY = 'wpgc_github_update_metadata_041';

        private $plugin_file;

        public function __construct($plugin_file) {
            $this->plugin_file = plugin_basename($plugin_file);
            add_filter('pre_set_site_transient_update_plugins', [$this, 'inject_update']);
            add_filter('plugins_api', [$this, 'plugin_information'], 20, 3);
            add_action('admin_init', [$this, 'clear_cache_on_manual_check']);
        }

        public function clear_cache_on_manual_check() {
            if (is_admin() && isset($_GET['force-check']) && current_user_can('update_plugins')) {
                delete_transient(self::CACHE_KEY);
            }
        }

        private function metadata() {
            $cached = get_transient(self::CACHE_KEY);
            if (is_array($cached) && !empty($cached['version']) && !empty($cached['package'])) {
                return $cached;
            }

            $response = wp_remote_get(self::METADATA_URL, [
                'timeout' => 12,
                'redirection' => 2,
                'headers' => [
                    'Accept' => 'application/json',
                    'User-Agent' => 'WP-GitHub-Connect-Update-Checker',
                ],
            ]);

            if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
                return false;
            }

            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (!is_array($data) || empty($data['version']) || empty($data['package'])) {
                return false;
            }

            if (!preg_match('/^\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?$/', (string) $data['version'])) {
                return false;
            }

            $expected_prefix = 'https://github.com/hamidrezaseif/Git-WP/releases/download/';
            if (strpos((string) $data['package'], $expected_prefix) !== 0) {
                return false;
            }

            $clean = [
                'version' => sanitize_text_field($data['version']),
                'package' => esc_url_raw($data['package']),
                'url' => !empty($data['url']) ? esc_url_raw($data['url']) : 'https://github.com/hamidrezaseif/Git-WP',
                'requires' => !empty($data['requires']) ? sanitize_text_field($data['requires']) : '6.2',
                'requires_php' => !empty($data['requires_php']) ? sanitize_text_field($data['requires_php']) : '7.4',
                'tested' => !empty($data['tested']) ? sanitize_text_field($data['tested']) : '',
                'name' => 'WP GitHub Connect',
                'sections' => [
                    'description' => 'Updates for WP GitHub Connect are delivered from its official GitHub repository.',
                    'changelog' => !empty($data['changelog']) ? wp_kses_post($data['changelog']) : '',
                ],
            ];

            set_transient(self::CACHE_KEY, $clean, 6 * HOUR_IN_SECONDS);
            return $clean;
        }

        public function inject_update($transient) {
            if (!is_object($transient)) {
                $transient = new stdClass();
            }
            if (empty($transient->checked) || !is_array($transient->checked) || !isset($transient->checked[$this->plugin_file])) {
                return $transient;
            }

            $metadata = $this->metadata();
            if (!$metadata) {
                return $transient;
            }

            $current = (string) $transient->checked[$this->plugin_file];
            if (version_compare($metadata['version'], $current, '>')) {
                $update = (object) [
                    'id' => 'https://github.com/hamidrezaseif/Git-WP',
                    'slug' => 'wp-github-connect',
                    'plugin' => $this->plugin_file,
                    'new_version' => $metadata['version'],
                    'url' => $metadata['url'],
                    'package' => $metadata['package'],
                    'requires' => $metadata['requires'],
                    'requires_php' => $metadata['requires_php'],
                ];
                if ($metadata['tested'] !== '') {
                    $update->tested = $metadata['tested'];
                }
                $transient->response[$this->plugin_file] = $update;
                unset($transient->no_update[$this->plugin_file]);
            } else {
                if (!isset($transient->no_update) || !is_array($transient->no_update)) {
                    $transient->no_update = [];
                }
                $transient->no_update[$this->plugin_file] = (object) [
                    'id' => 'https://github.com/hamidrezaseif/Git-WP',
                    'slug' => 'wp-github-connect',
                    'plugin' => $this->plugin_file,
                    'new_version' => $metadata['version'],
                    'url' => $metadata['url'],
                    'package' => '',
                    'requires' => $metadata['requires'],
                    'requires_php' => $metadata['requires_php'],
                ];
                unset($transient->response[$this->plugin_file]);
            }

            return $transient;
        }

        public function plugin_information($result, $action, $args) {
            if ('plugin_information' !== $action || empty($args->slug) || 'wp-github-connect' !== $args->slug) {
                return $result;
            }
            $metadata = $this->metadata();
            if (!$metadata) {
                return $result;
            }

            return (object) [
                'name' => $metadata['name'],
                'slug' => 'wp-github-connect',
                'version' => $metadata['version'],
                'author' => '<a href="https://github.com/hamidrezaseif">Hamidreza Seif</a>',
                'homepage' => $metadata['url'],
                'requires' => $metadata['requires'],
                'requires_php' => $metadata['requires_php'],
                'tested' => $metadata['tested'],
                'download_link' => $metadata['package'],
                'sections' => $metadata['sections'],
            ];
        }
    }
}
