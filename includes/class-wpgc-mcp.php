<?php
/**
 * Stateless Streamable HTTP MCP bridge for WP GitHub Connect.
 *
 * Uses WordPress REST authentication (Application Passwords over HTTPS).
 * No session state, arbitrary PHP execution, database query, or anonymous access.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class WPGC_MCP {
    const PROTOCOL_VERSION = '2025-06-18';

    public static function boot() {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes() {
        register_rest_route(WPGC_Remote_API::NS, '/mcp', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'handle'],
            'permission_callback' => [WPGC_Remote_API::class, 'permission'],
        ]);
    }

    private static function response($id, $result) {
        return new WP_REST_Response([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ], 200, ['Content-Type' => 'application/json']);
    }

    private static function rpc_error($id, $code, $message, $status = 200) {
        return new WP_REST_Response([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => (int) $code,
                'message' => (string) $message,
            ],
        ], $status, ['Content-Type' => 'application/json']);
    }

    private static function schema($properties = [], $required = []) {
        return [
            'type' => 'object',
            'properties' => (object) $properties,
            'required' => $required,
            'additionalProperties' => false,
        ];
    }

    private static function confirm_property() {
        return [
            'type' => 'boolean',
            'const' => true,
            'description' => 'Must be true to explicitly authorize this site-changing operation.',
        ];
    }

    private static function tool($name, $description, $properties, $required, $read_only, $destructive = false, $open_world = false) {
        return [
            'name' => $name,
            'description' => $description,
            'inputSchema' => self::schema($properties, $required),
            'annotations' => [
                'readOnlyHint' => (bool) $read_only,
                'destructiveHint' => (bool) $destructive,
                'idempotentHint' => (bool) $read_only,
                'openWorldHint' => (bool) $open_world,
            ],
        ];
    }

    private static function tools() {
        $confirm = self::confirm_property();
        return [
            self::tool('get_site_status', 'Read WordPress version, site URLs, GitHub repository and branch connection status, and current user capabilities.', [], [], true),
            self::tool('get_core_status', 'Read installed WordPress/PHP versions and available WordPress core updates. Does not create a backup or change the site.', [], [], true),
            self::tool('list_plugins', 'List installed WordPress plugins, versions, and activation state.', [], [], true),
            self::tool('install_plugin', 'Install a plugin from the official WordPress.org directory. Requires explicit confirmation.', ['slug' => ['type' => 'string'], 'confirm' => $confirm], ['slug', 'confirm'], false, true, true),
            self::tool('activate_plugin', 'Activate an installed plugin by its plugin file path, for example folder/main.php. Requires explicit confirmation.', ['plugin' => ['type' => 'string'], 'confirm' => $confirm], ['plugin', 'confirm'], false, false),
            self::tool('deactivate_plugin', 'Deactivate an installed plugin by its plugin file path. Requires explicit confirmation.', ['plugin' => ['type' => 'string'], 'confirm' => $confirm], ['plugin', 'confirm'], false, false),
            self::tool('update_plugin', 'Update an installed plugin from its configured update source. Requires explicit confirmation.', ['plugin' => ['type' => 'string'], 'confirm' => $confirm], ['plugin', 'confirm'], false, true, true),
            self::tool('delete_plugin', 'Permanently delete an inactive installed plugin. Requires explicit confirmation.', ['plugin' => ['type' => 'string'], 'confirm' => $confirm], ['plugin', 'confirm'], false, true),
            self::tool('list_themes', 'List installed WordPress themes and identify the active theme.', [], [], true),
            self::tool('install_theme', 'Install a theme from the official WordPress.org directory. Requires explicit confirmation.', ['slug' => ['type' => 'string'], 'confirm' => $confirm], ['slug', 'confirm'], false, true, true),
            self::tool('activate_theme', 'Switch the active WordPress theme. This can change the public appearance of the site. Requires explicit confirmation.', ['stylesheet' => ['type' => 'string'], 'confirm' => $confirm], ['stylesheet', 'confirm'], false, true),
            self::tool('update_theme', 'Update an installed theme from its configured update source. Requires explicit confirmation.', ['stylesheet' => ['type' => 'string'], 'confirm' => $confirm], ['stylesheet', 'confirm'], false, true, true),
            self::tool('delete_theme', 'Permanently delete an inactive theme. Requires explicit confirmation.', ['stylesheet' => ['type' => 'string'], 'confirm' => $confirm], ['stylesheet', 'confirm'], false, true),
            self::tool('deploy_github_package', 'Deploy the repository and branch already selected in WP GitHub Connect settings to a plugin or theme folder. The existing deployment routine backs up the destination first. Requires explicit confirmation.', ['type' => ['type' => 'string', 'enum' => ['plugin', 'theme']], 'slug' => ['type' => 'string'], 'confirm' => $confirm], ['type', 'slug', 'confirm'], false, true, true),
            self::tool('read_managed_file', 'Read a text file inside wp-content/plugins or the WordPress themes directory. Files are limited to 2 MB.', ['area' => ['type' => 'string', 'enum' => ['plugins', 'themes']], 'path' => ['type' => 'string']], ['area', 'path'], true),
            self::tool('write_managed_file', 'Create or replace a text file inside wp-content/plugins or the WordPress themes directory. This operation does not create an individual file backup. Requires explicit confirmation.', ['area' => ['type' => 'string', 'enum' => ['plugins', 'themes']], 'path' => ['type' => 'string'], 'content' => ['type' => 'string'], 'confirm' => $confirm], ['area', 'path', 'content', 'confirm'], false, true),
            self::tool('delete_managed_file', 'Permanently delete a regular file inside wp-content/plugins or the WordPress themes directory. Directories cannot be deleted. Requires explicit confirmation.', ['area' => ['type' => 'string', 'enum' => ['plugins', 'themes']], 'path' => ['type' => 'string'], 'confirm' => $confirm], ['area', 'path', 'confirm'], false, true),
            self::tool('update_wordpress_core', 'Update WordPress core only to an exact version currently offered by WordPress. A complete off-site files-and-database backup must already exist and be verified. This endpoint does not create or verify backups. Requires explicit confirmation.', ['target_version' => ['type' => 'string'], 'confirm' => $confirm], ['target_version', 'confirm'], false, true, true),
        ];
    }

    private static function dispatch_tool($name, $input) {
        $map = [
            'get_site_status' => ['status', 'GET', []],
            'get_core_status' => ['core_status', 'GET', []],
            'list_plugins' => ['plugins', 'GET', []],
            'install_plugin' => ['plugin_install', 'POST', ['slug']],
            'activate_plugin' => ['plugin_activate', 'POST', ['plugin']],
            'deactivate_plugin' => ['plugin_deactivate', 'POST', ['plugin']],
            'update_plugin' => ['plugin_update', 'POST', ['plugin']],
            'delete_plugin' => ['plugin_delete', 'POST', ['plugin']],
            'list_themes' => ['themes', 'GET', []],
            'install_theme' => ['theme_install', 'POST', ['slug']],
            'activate_theme' => ['theme_activate', 'POST', ['stylesheet']],
            'update_theme' => ['theme_update', 'POST', ['stylesheet']],
            'delete_theme' => ['theme_delete', 'POST', ['stylesheet']],
            'deploy_github_package' => ['deploy', 'POST', ['type', 'slug']],
            'read_managed_file' => ['file_read', 'GET', ['area', 'path']],
            'write_managed_file' => ['file_write', 'PUT', ['area', 'path', 'content']],
            'delete_managed_file' => ['file_delete', 'DELETE', ['area', 'path']],
            'update_wordpress_core' => ['core_update', 'POST', ['target_version', 'confirm']],
        ];

        if (!isset($map[$name])) {
            return new WP_Error('unknown_tool', 'Unknown tool: ' . sanitize_text_field($name));
        }

        $mutating = !in_array($name, ['get_site_status', 'get_core_status', 'list_plugins', 'list_themes', 'read_managed_file'], true);
        if ($mutating && (!isset($input['confirm']) || $input['confirm'] !== true)) {
            return new WP_Error('confirmation_required', 'This operation requires confirm=true.');
        }

        $definition = $map[$name];
        $method = $definition[0];
        $verb = $definition[1];
        $params = $definition[2];

        if ($params) {
            $request = new WP_REST_Request($verb);
            foreach ($params as $key) {
                if (array_key_exists($key, $input)) {
                    $request->set_param($key, $input[$key]);
                }
            }
            return call_user_func(['WPGC_Remote_API', $method], $request);
        }

        return call_user_func(['WPGC_Remote_API', $method]);
    }

    private static function tool_result($id, $result) {
        $is_error = false;
        if (is_wp_error($result)) {
            $is_error = true;
            $payload = [
                'success' => false,
                'code' => $result->get_error_code(),
                'message' => $result->get_error_message(),
                'data' => $result->get_error_data(),
            ];
        } elseif ($result instanceof WP_REST_Response) {
            $payload = $result->get_data();
            $is_error = $result->get_status() >= 400;
        } else {
            $payload = $result;
        }

        $json = wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            $json = '{"success":false,"message":"Could not encode tool result."}';
            $is_error = true;
        }

        return self::response($id, [
            'content' => [
                ['type' => 'text', 'text' => $json],
            ],
            'isError' => $is_error,
        ]);
    }

    public static function handle($request) {
        $body = $request->get_json_params();
        if (!is_array($body)) {
            return self::rpc_error(null, -32700, 'Invalid or missing JSON-RPC request.');
        }

        $id = array_key_exists('id', $body) ? $body['id'] : null;
        $method = isset($body['method']) && is_string($body['method']) ? $body['method'] : '';

        if (isset($body['jsonrpc']) && $body['jsonrpc'] !== '2.0') {
            return self::rpc_error($id, -32600, 'jsonrpc must be 2.0.');
        }

        if ($method === 'notifications/initialized' || $method === 'notifications/cancelled') {
            return new WP_REST_Response(null, 202);
        }

        if ($method === 'initialize') {
            $params = isset($body['params']) && is_array($body['params']) ? $body['params'] : [];
            $version = !empty($params['protocolVersion']) && is_string($params['protocolVersion'])
                ? sanitize_text_field($params['protocolVersion'])
                : self::PROTOCOL_VERSION;

            return self::response($id, [
                'protocolVersion' => $version,
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => [
                    'name' => 'wp-github-connect',
                    'version' => '1.4.0',
                ],
                'instructions' => 'Authenticated WordPress administration through WP GitHub Connect. Read status before acting. All write operations require confirm=true. Core updates require a verified off-site files-and-database backup first. Deploy uses only the repository and branch selected in WordPress settings.',
            ]);
        }

        if ($method === 'ping') {
            return self::response($id, (object) []);
        }

        if ($method === 'tools/list') {
            return self::response($id, ['tools' => self::tools()]);
        }

        if ($method === 'tools/call') {
            $params = isset($body['params']) && is_array($body['params']) ? $body['params'] : [];
            $name = isset($params['name']) && is_string($params['name']) ? $params['name'] : '';
            $arguments = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : [];
            if ($name === '') {
                return self::rpc_error($id, -32602, 'A tool name is required.');
            }
            $result = self::dispatch_tool($name, $arguments);
            return self::tool_result($id, $result);
        }

        return self::rpc_error($id, -32601, 'Method not found: ' . sanitize_text_field($method));
    }
}

WPGC_MCP::boot();
