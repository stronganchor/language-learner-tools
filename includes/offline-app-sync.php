<?php
if (!defined('WPINC')) { die; }

if (!defined('LL_TOOLS_OFFLINE_APP_SESSION_META')) {
    define('LL_TOOLS_OFFLINE_APP_SESSION_META', 'll_tools_offline_app_sessions');
}

if (!defined('LL_TOOLS_OFFLINE_APP_MAX_SESSIONS')) {
    define('LL_TOOLS_OFFLINE_APP_MAX_SESSIONS', 8);
}
if (!defined('LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION')) {
    define('LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION', '1.0.0');
}
if (!defined('LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION_OPTION')) {
    define('LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION_OPTION', 'll_tools_offline_app_session_schema_version');
}
if (!defined('LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_RETRY_TRANSIENT')) {
    define('LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_RETRY_TRANSIENT', 'll_tools_offline_app_session_schema_retry');
}
if (!defined('LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK')) {
    define('LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK', 'll_tools_offline_app_session_cleanup');
}

if (!function_exists('ll_tools_offline_app_public_ajax_actions')) {
    function ll_tools_offline_app_public_ajax_actions(): array {
        return [
            'll_tools_offline_app_login',
            'll_tools_offline_app_logout',
            'll_tools_offline_app_sync',
            'll_tools_offline_app_word_progress_v1',
        ];
    }
}

if (!function_exists('ll_tools_offline_app_allowed_origins')) {
    function ll_tools_offline_app_allowed_origins(): array {
        $origins = [
            'capacitor://localhost',
            'http://localhost',
            'https://localhost',
            'http://127.0.0.1',
            'https://127.0.0.1',
            'ionic://localhost',
        ];

        foreach ([home_url('/'), site_url('/'), admin_url()] as $url) {
            $parts = wp_parse_url((string) $url);
            if (!is_array($parts)) {
                continue;
            }
            $scheme = isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
            $host = isset($parts['host']) ? strtolower((string) $parts['host']) : '';
            if ($scheme === '' || $host === '') {
                continue;
            }
            $origin = $scheme . '://' . $host;
            if (!empty($parts['port'])) {
                $origin .= ':' . (int) $parts['port'];
            }
            $origins[] = $origin;
        }

        $origins = apply_filters('ll_tools_offline_app_allowed_origins', $origins);
        if (!is_array($origins)) {
            return [];
        }

        $clean = [];
        foreach ($origins as $origin) {
            $origin = trim((string) $origin);
            if ($origin === '') {
                continue;
            }
            $clean[$origin] = $origin;
        }

        return array_values($clean);
    }
}

if (!function_exists('ll_tools_offline_app_is_allowed_origin')) {
    function ll_tools_offline_app_is_allowed_origin(string $origin): bool {
        $origin = trim($origin);
        if ($origin === '') {
            return false;
        }

        return in_array($origin, ll_tools_offline_app_allowed_origins(), true);
    }
}

if (!function_exists('ll_tools_offline_app_send_cors_headers')) {
    function ll_tools_offline_app_send_cors_headers(): void {
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string) wp_unslash($_SERVER['HTTP_ORIGIN'])) : '';
        if ($origin === '' || !ll_tools_offline_app_is_allowed_origin($origin)) {
            return;
        }

        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin', false);
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 600');
    }
}

if (!function_exists('ll_tools_offline_app_maybe_handle_preflight')) {
    function ll_tools_offline_app_maybe_handle_preflight(): void {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'OPTIONS') {
            return;
        }

        $action = isset($_REQUEST['action']) ? sanitize_key((string) wp_unslash($_REQUEST['action'])) : '';
        if (!in_array($action, ll_tools_offline_app_public_ajax_actions(), true)) {
            return;
        }

        ll_tools_offline_app_send_cors_headers();
        status_header(204);
        exit;
    }
}
add_action('init', 'll_tools_offline_app_maybe_handle_preflight', 0);

if (!function_exists('ll_tools_offline_app_prepare_json_response')) {
    function ll_tools_offline_app_prepare_json_response(): void {
        ll_tools_offline_app_send_cors_headers();
        nocache_headers();
    }
}

if (!function_exists('ll_tools_offline_app_session_ttl')) {
    function ll_tools_offline_app_session_ttl(): int {
        $ttl = (int) apply_filters('ll_tools_offline_app_session_ttl', 90 * DAY_IN_SECONDS);
        return max(DAY_IN_SECONDS, $ttl);
    }
}

if (!function_exists('ll_tools_offline_app_sanitize_instance_id')) {
    function ll_tools_offline_app_sanitize_instance_id($raw): string {
        $value = strtolower(trim((string) $raw));
        if ($value === '') {
            return '';
        }

        return substr(preg_replace('/[^a-z0-9._:-]/', '', $value), 0, 80);
    }
}

if (!function_exists('ll_tools_offline_app_request_string')) {
    function ll_tools_offline_app_request_string(string $key): string {
        return isset($_POST[$key]) ? trim((string) wp_unslash($_POST[$key])) : '';
    }
}

if (!function_exists('ll_tools_offline_app_auth_token_max_bytes')) {
    function ll_tools_offline_app_auth_token_max_bytes(): int {
        $max_bytes = (int) apply_filters('ll_tools_offline_app_auth_token_max_bytes', 256);
        return max(128, min(1024, $max_bytes));
    }
}

if (!function_exists('ll_tools_offline_app_normalize_auth_token')) {
    function ll_tools_offline_app_normalize_auth_token($raw): string {
        if (!is_scalar($raw)) {
            return '';
        }

        $raw = (string) wp_unslash((string) $raw);
        if (strlen($raw) > ll_tools_offline_app_auth_token_max_bytes()) {
            return '';
        }

        return trim($raw);
    }
}

if (!function_exists('ll_tools_offline_app_parse_auth_token')) {
    /**
     * Parse the bounded bearer-token envelope without authenticating its secret.
     *
     * @return array{token:string,user_id:int,session_key:string,secret:string}|array{}
     */
    function ll_tools_offline_app_parse_auth_token($raw): array {
        $token = ll_tools_offline_app_normalize_auth_token($raw);
        if (
            $token === ''
            || !preg_match('/^llapp\.(\d+)\.([a-z0-9]+)\.([A-Za-z0-9]+)$/', $token, $matches)
        ) {
            return [];
        }

        $user_id = (int) $matches[1];
        $session_key = sanitize_key((string) $matches[2]);
        $secret = (string) $matches[3];
        if ($user_id <= 0 || $session_key === '' || $secret === '') {
            return [];
        }

        return [
            'token' => $token,
            'user_id' => $user_id,
            'session_key' => $session_key,
            'secret' => $secret,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_request_auth_token')) {
    function ll_tools_offline_app_request_auth_token(): string {
        return ll_tools_offline_app_normalize_auth_token($_POST['auth_token'] ?? '');
    }
}

if (!function_exists('ll_tools_offline_app_normalize_ip')) {
    function ll_tools_offline_app_normalize_ip($candidate): string {
        $candidate = trim((string) $candidate);
        if ($candidate === '') {
            return '';
        }

        if (strpos($candidate, ',') !== false) {
            $parts = explode(',', $candidate);
            foreach ($parts as $part) {
                $normalized = ll_tools_offline_app_normalize_ip($part);
                if ($normalized !== '') {
                    return $normalized;
                }
            }

            return '';
        }

        $candidate = trim($candidate, "[] \t\n\r\0\x0B");
        if (substr_count($candidate, ':') === 1 && strpos($candidate, '.') !== false) {
            $segments = explode(':', $candidate, 2);
            if (count($segments) === 2 && filter_var($segments[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $candidate = $segments[0];
            }
        }

        return filter_var($candidate, FILTER_VALIDATE_IP) ? $candidate : '';
    }
}

if (!function_exists('ll_tools_offline_app_get_client_ip')) {
    function ll_tools_offline_app_get_client_ip(): string {
        $candidates = apply_filters('ll_tools_offline_app_login_ip_candidates', [
            isset($_SERVER['REMOTE_ADDR']) ? wp_unslash((string) $_SERVER['REMOTE_ADDR']) : '',
        ]);

        foreach ((array) $candidates as $candidate) {
            $normalized = ll_tools_offline_app_normalize_ip($candidate);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return '';
    }
}

if (!function_exists('ll_tools_offline_app_login_attempt_limit_config')) {
    function ll_tools_offline_app_login_attempt_limit_config(): array {
        return [
            'limit' => max(0, (int) apply_filters('ll_tools_offline_app_login_ip_attempt_limit', 10)),
            'window' => max(MINUTE_IN_SECONDS, (int) apply_filters('ll_tools_offline_app_login_ip_attempt_window', 15 * MINUTE_IN_SECONDS)),
        ];
    }
}

if (!function_exists('ll_tools_offline_app_login_attempt_key')) {
    function ll_tools_offline_app_login_attempt_key(string $ip): string {
        return 'll_tools_offline_login_' . substr(md5($ip), 0, 24);
    }
}

if (!function_exists('ll_tools_offline_app_login_counter_prefix')) {
    function ll_tools_offline_app_login_counter_prefix(): string {
        return 'll_tools_offline_login_';
    }
}

if (!function_exists('ll_tools_offline_app_get_login_rate_limit_status')) {
    function ll_tools_offline_app_get_login_rate_limit_status(string $ip = ''): array {
        if ($ip === '') {
            $ip = ll_tools_offline_app_get_client_ip();
        }

        $config = ll_tools_offline_app_login_attempt_limit_config();
        if ($ip === '' || $config['limit'] <= 0) {
            return [
                'limited' => false,
                'attempts' => 0,
                'limit' => $config['limit'],
                'window' => $config['window'],
                'ip' => $ip,
            ];
        }

        $counter = ll_tools_public_ajax_counter_status(
            ll_tools_offline_app_login_counter_prefix(),
            $ip,
            (int) $config['limit'],
            (int) $config['window']
        );
        $attempts = (int) ($counter['count'] ?? 0);

        return [
            'limited' => ($attempts >= $config['limit']),
            'attempts' => $attempts,
            'limit' => $config['limit'],
            'window' => $config['window'],
            'ip' => $ip,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_record_login_attempt')) {
    function ll_tools_offline_app_record_login_attempt(string $ip = ''): void {
        if ($ip === '') {
            $ip = ll_tools_offline_app_get_client_ip();
        }

        ll_tools_offline_app_reserve_login_attempt($ip);
    }
}

if (!function_exists('ll_tools_offline_app_reset_login_attempts')) {
    function ll_tools_offline_app_reset_login_attempts(string $ip = ''): void {
        if ($ip === '') {
            $ip = ll_tools_offline_app_get_client_ip();
        }

        if ($ip === '') {
            return;
        }

        ll_tools_public_ajax_reset_counter(ll_tools_offline_app_login_counter_prefix(), $ip);
        delete_transient(ll_tools_offline_app_login_attempt_key($ip));
    }
}

if (!function_exists('ll_tools_offline_app_login_rate_limit_message')) {
    function ll_tools_offline_app_login_rate_limit_message(): string {
        return __('Too many login attempts. Please try again in a few minutes.', 'll-tools-text-domain');
    }
}

if (!function_exists('ll_tools_offline_app_sync_throttle_config')) {
    function ll_tools_offline_app_sync_throttle_config(): array {
        $defaults = [
            'window' => 5 * MINUTE_IN_SECONDS,
            'request_limit' => 30,
            'resource_unit_limit' => 120,
            'ip_request_limit' => 120,
            'ip_resource_unit_limit' => 360,
            'word_ids_per_unit' => 250,
            'events_per_unit' => 50,
        ];

        $config = [
            'window' => apply_filters('ll_tools_offline_app_sync_throttle_window', $defaults['window']),
            'request_limit' => apply_filters('ll_tools_offline_app_sync_throttle_request_limit', $defaults['request_limit']),
            'resource_unit_limit' => apply_filters('ll_tools_offline_app_sync_throttle_resource_unit_limit', $defaults['resource_unit_limit']),
            'ip_request_limit' => apply_filters('ll_tools_offline_app_sync_throttle_ip_request_limit', $defaults['ip_request_limit']),
            'ip_resource_unit_limit' => apply_filters('ll_tools_offline_app_sync_throttle_ip_resource_unit_limit', $defaults['ip_resource_unit_limit']),
            'word_ids_per_unit' => apply_filters('ll_tools_offline_app_sync_throttle_word_ids_per_unit', $defaults['word_ids_per_unit']),
            'events_per_unit' => apply_filters('ll_tools_offline_app_sync_throttle_events_per_unit', $defaults['events_per_unit']),
        ];
        $config = (array) apply_filters('ll_tools_offline_app_sync_throttle_config', $config);

        return [
            'window' => max(MINUTE_IN_SECONDS, (int) ($config['window'] ?? $defaults['window'])),
            'request_limit' => max(0, (int) ($config['request_limit'] ?? $defaults['request_limit'])),
            'resource_unit_limit' => max(0, (int) ($config['resource_unit_limit'] ?? $defaults['resource_unit_limit'])),
            'ip_request_limit' => max(0, (int) ($config['ip_request_limit'] ?? $defaults['ip_request_limit'])),
            'ip_resource_unit_limit' => max(0, (int) ($config['ip_resource_unit_limit'] ?? $defaults['ip_resource_unit_limit'])),
            'word_ids_per_unit' => max(1, (int) ($config['word_ids_per_unit'] ?? $defaults['word_ids_per_unit'])),
            'events_per_unit' => max(1, (int) ($config['events_per_unit'] ?? $defaults['events_per_unit'])),
        ];
    }
}

if (!function_exists('ll_tools_offline_app_sync_resource_units')) {
    function ll_tools_offline_app_sync_resource_units(array $events, array $word_ids): int {
        $config = ll_tools_offline_app_sync_throttle_config();
        $units = 1
            + (int) ceil(count($events) / max(1, (int) ($config['events_per_unit'] ?? 50)))
            + (int) ceil(count($word_ids) / max(1, (int) ($config['word_ids_per_unit'] ?? 250)));

        $units = (int) apply_filters('ll_tools_offline_app_sync_resource_units', $units, $events, $word_ids, $config);
        return max(1, $units);
    }
}

if (!function_exists('ll_tools_offline_app_sync_throttle_key')) {
    function ll_tools_offline_app_sync_throttle_key(string $scope, string $identifier): string {
        return 'll_tools_offline_sync_' . sanitize_key($scope) . '_' . substr(md5($identifier), 0, 24);
    }
}

if (!function_exists('ll_tools_offline_app_sync_counter_prefix')) {
    function ll_tools_offline_app_sync_counter_prefix(string $scope, string $metric): string {
        return 'll_tools_off_sync_' . sanitize_key($scope) . '_' . sanitize_key($metric) . '_';
    }
}

if (!function_exists('ll_tools_offline_app_sync_token_identifier')) {
    function ll_tools_offline_app_sync_token_identifier(string $token): string {
        $parsed_token = ll_tools_offline_app_parse_auth_token($token);
        if ($parsed_token === []) {
            return '';
        }

        return substr(hash(
            'sha256',
            (int) $parsed_token['user_id'] . '|' . (string) $parsed_token['session_key']
        ), 0, 32);
    }
}

if (!function_exists('ll_tools_offline_app_refund_counter_reservation')) {
    function ll_tools_offline_app_refund_counter_reservation(array $reservation): bool {
        global $wpdb;

        if (!ll_tools_public_ajax_refund_counter($reservation)) {
            return false;
        }

        $option_name = (string) ($reservation['option_name'] ?? '');
        if (strpos($option_name, '_transient_') !== 0) {
            return true;
        }
        $timeout_option_name = '_transient_timeout_' . substr($option_name, strlen('_transient_'));

        // Remove a fully refunded bucket and its timeout in one atomic query.
        // A concurrent increment wins the row lock and prevents this delete.
        $wpdb->query($wpdb->prepare(
            "DELETE counter_value, counter_timeout
             FROM {$wpdb->options} AS counter_value
             LEFT JOIN {$wpdb->options} AS counter_timeout
                ON counter_timeout.option_name = %s
             WHERE counter_value.option_name = %s
               AND CAST(counter_value.option_value AS UNSIGNED) = 0",
            $timeout_option_name,
            $option_name
        ));
        wp_cache_delete($option_name, 'options');
        wp_cache_delete($timeout_option_name, 'options');

        return true;
    }
}

if (!function_exists('ll_tools_offline_app_sync_throttle_bucket')) {
    function ll_tools_offline_app_sync_throttle_bucket(string $scope, string $identifier): array {
        if ($identifier === '') {
            return [
                'requests' => 0,
                'resource_units' => 0,
                'expires_at' => 0,
            ];
        }

        $config = ll_tools_offline_app_sync_throttle_config();
        $window = (int) ($config['window'] ?? MINUTE_IN_SECONDS);
        $request_status = ll_tools_public_ajax_counter_status(
            ll_tools_offline_app_sync_counter_prefix($scope, 'requests'),
            $identifier,
            2147483647,
            $window
        );
        $resource_status = ll_tools_public_ajax_counter_status(
            ll_tools_offline_app_sync_counter_prefix($scope, 'resource'),
            $identifier,
            2147483647,
            $window
        );
        $requests = max(0, (int) ($request_status['count'] ?? 0));
        $resource_units = max(0, (int) ($resource_status['count'] ?? 0));
        $names = ll_tools_public_ajax_counter_option_names(
            ll_tools_offline_app_sync_counter_prefix($scope, 'requests'),
            $identifier,
            $window
        );

        return [
            'requests' => $requests,
            'resource_units' => $resource_units,
            'expires_at' => ($requests > 0 || $resource_units > 0) ? (int) $names['expires_at'] : 0,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_sync_bucket_status')) {
    function ll_tools_offline_app_sync_bucket_status(
        string $scope,
        string $identifier,
        int $request_limit,
        int $resource_unit_limit,
        int $window,
        int $resource_units
    ): array {
        $bucket = ll_tools_offline_app_sync_throttle_bucket($scope, $identifier);
        $retry_after = (!empty($bucket['expires_at']) && (int) $bucket['expires_at'] > time())
            ? max(1, (int) $bucket['expires_at'] - time())
            : 0;
        $limit_type = '';
        if ($identifier !== '' && $request_limit > 0 && (int) $bucket['requests'] >= $request_limit) {
            $limit_type = 'requests';
        } elseif (
            $identifier !== ''
            && $resource_unit_limit > 0
            && ((int) $bucket['resource_units'] + max(1, $resource_units)) > $resource_unit_limit
        ) {
            $limit_type = 'resource_units';
        }
        if ($limit_type !== '' && $retry_after <= 0) {
            $retry_after = max(MINUTE_IN_SECONDS, $window);
        }

        return [
            'scope' => $scope,
            'identifier' => $identifier,
            'limited' => ($limit_type !== ''),
            'limit_type' => $limit_type,
            'requests' => (int) $bucket['requests'],
            'request_limit' => $request_limit,
            'resource_units' => (int) $bucket['resource_units'],
            'resource_unit_limit' => $resource_unit_limit,
            'request_resource_units' => max(1, $resource_units),
            'window' => max(MINUTE_IN_SECONDS, $window),
            'retry_after' => $retry_after,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_sync_record_bucket_attempt')) {
    function ll_tools_offline_app_sync_record_bucket_attempt(string $scope, string $identifier, int $window, int $resource_units): array {
        if ($identifier === '') {
            return [
                'requests' => 0,
                'resource_units' => 0,
                'expires_at' => 0,
            ];
        }

        ll_tools_public_ajax_reserve_counter(
            ll_tools_offline_app_sync_counter_prefix($scope, 'requests'),
            $identifier,
            2147483647,
            $window
        );
        ll_tools_public_ajax_reserve_counter(
            ll_tools_offline_app_sync_counter_prefix($scope, 'resource'),
            $identifier,
            2147483647,
            $window,
            max(1, $resource_units)
        );

        return ll_tools_offline_app_sync_throttle_bucket($scope, $identifier);
    }
}

if (!function_exists('ll_tools_offline_app_sync_rate_limit_message')) {
    function ll_tools_offline_app_sync_rate_limit_message(string $scope = '', string $limit_type = ''): string {
        if ($scope === 'ip') {
            return __('Too many offline sync attempts from this connection. Please wait a few minutes and try again.', 'll-tools-text-domain');
        }

        if ($limit_type === 'resource_units') {
            return __('Offline sync is temporarily limited for this device because it requested too much data. Please wait a few minutes and try again.', 'll-tools-text-domain');
        }

        return __('Too many offline sync requests from this device. Please wait a few minutes and try again.', 'll-tools-text-domain');
    }
}

if (!function_exists('ll_tools_offline_app_get_sync_throttle_status')) {
    function ll_tools_offline_app_get_sync_throttle_status(string $token = '', int $resource_units = 1, string $ip = ''): array {
        $config = ll_tools_offline_app_sync_throttle_config();
        $token_identifier = ll_tools_offline_app_sync_token_identifier($token);
        $normalized_ip = ($ip !== '') ? ll_tools_offline_app_normalize_ip($ip) : ll_tools_offline_app_get_client_ip();

        $token_status = ll_tools_offline_app_sync_bucket_status(
            'token',
            $token_identifier,
            (int) ($config['request_limit'] ?? 0),
            (int) ($config['resource_unit_limit'] ?? 0),
            (int) ($config['window'] ?? MINUTE_IN_SECONDS),
            $resource_units
        );
        $ip_status = ll_tools_offline_app_sync_bucket_status(
            'ip',
            $normalized_ip,
            (int) ($config['ip_request_limit'] ?? 0),
            (int) ($config['ip_resource_unit_limit'] ?? 0),
            (int) ($config['window'] ?? MINUTE_IN_SECONDS),
            $resource_units
        );

        $limited_status = [];
        if (!empty($ip_status['limited'])) {
            $limited_status = $ip_status;
        } elseif (!empty($token_status['limited'])) {
            $limited_status = $token_status;
        }

        return [
            'limited' => !empty($limited_status),
            'scope' => (string) ($limited_status['scope'] ?? ''),
            'limit_type' => (string) ($limited_status['limit_type'] ?? ''),
            'retry_after' => max(0, (int) ($limited_status['retry_after'] ?? 0)),
            'message' => ll_tools_offline_app_sync_rate_limit_message(
                (string) ($limited_status['scope'] ?? ''),
                (string) ($limited_status['limit_type'] ?? '')
            ),
            'token' => $token_status,
            'ip' => $ip_status,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_reserve_sync_throttle')) {
    function ll_tools_offline_app_reserve_sync_throttle(string $token = '', int $resource_units = 1, string $ip = ''): array {
        $config = ll_tools_offline_app_sync_throttle_config();
        $window = (int) ($config['window'] ?? MINUTE_IN_SECONDS);
        $token_identifier = ll_tools_offline_app_sync_token_identifier($token);
        $normalized_ip = ($ip !== '') ? ll_tools_offline_app_normalize_ip($ip) : ll_tools_offline_app_get_client_ip();
        $ip_status = ll_tools_offline_app_sync_reserve_bucket(
            'ip',
            $normalized_ip,
            (int) ($config['ip_request_limit'] ?? 0),
            (int) ($config['ip_resource_unit_limit'] ?? 0),
            $window,
            $resource_units
        );
        if (!empty($ip_status['limited'])) {
            $token_status = ll_tools_offline_app_sync_bucket_status(
                'token',
                $token_identifier,
                (int) ($config['request_limit'] ?? 0),
                (int) ($config['resource_unit_limit'] ?? 0),
                $window,
                $resource_units
            );
            $limited_status = $ip_status;
        } else {
            $token_status = ll_tools_offline_app_sync_reserve_bucket(
                'token',
                $token_identifier,
                (int) ($config['request_limit'] ?? 0),
                (int) ($config['resource_unit_limit'] ?? 0),
                $window,
                $resource_units
            );
            if (!empty($token_status['limited'])) {
                ll_tools_offline_app_sync_refund_reservations($ip_status);
                $ip_status = ll_tools_offline_app_sync_bucket_status(
                    'ip',
                    $normalized_ip,
                    (int) ($config['ip_request_limit'] ?? 0),
                    (int) ($config['ip_resource_unit_limit'] ?? 0),
                    $window,
                    $resource_units
                );
                $limited_status = $token_status;
            } else {
                $limited_status = [];
            }
        }

        return [
            'limited' => !empty($limited_status),
            'scope' => (string) ($limited_status['scope'] ?? ''),
            'limit_type' => (string) ($limited_status['limit_type'] ?? ''),
            'retry_after' => max(0, (int) ($limited_status['retry_after'] ?? 0)),
            'message' => ll_tools_offline_app_sync_rate_limit_message(
                (string) ($limited_status['scope'] ?? ''),
                (string) ($limited_status['limit_type'] ?? '')
            ),
            'token' => $token_status,
            'ip' => $ip_status,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_logout_throttle_config')) {
    function ll_tools_offline_app_logout_throttle_config(): array {
        $defaults = [
            'window' => 5 * MINUTE_IN_SECONDS,
            'token_limit' => 10,
            'ip_limit' => 60,
        ];
        $config = (array) apply_filters('ll_tools_offline_app_logout_throttle_config', $defaults);

        return [
            'window' => max(MINUTE_IN_SECONDS, (int) ($config['window'] ?? $defaults['window'])),
            'token_limit' => max(0, min(1000, (int) ($config['token_limit'] ?? $defaults['token_limit']))),
            'ip_limit' => max(0, min(5000, (int) ($config['ip_limit'] ?? $defaults['ip_limit']))),
        ];
    }
}

if (!function_exists('ll_tools_offline_app_logout_counter_prefix')) {
    function ll_tools_offline_app_logout_counter_prefix(string $scope): string {
        return 'll_tools_off_logout_' . sanitize_key($scope) . '_';
    }
}

if (!function_exists('ll_tools_offline_app_refund_logout_throttle')) {
    function ll_tools_offline_app_refund_logout_throttle(array $status): void {
        foreach ((array) ($status['reservations'] ?? []) as $reservation) {
            if (is_array($reservation)) {
                ll_tools_offline_app_refund_counter_reservation($reservation);
            }
        }
    }
}

if (!function_exists('ll_tools_offline_app_reserve_logout_throttle')) {
    function ll_tools_offline_app_reserve_logout_throttle(string $token = '', string $ip = ''): array {
        $config = ll_tools_offline_app_logout_throttle_config();
        $window = (int) $config['window'];
        $token_identifier = ll_tools_offline_app_sync_token_identifier($token);
        $normalized_ip = ($ip !== '') ? ll_tools_offline_app_normalize_ip($ip) : ll_tools_offline_app_get_client_ip();
        $reservations = [];

        $targets = [
            [
                'scope' => 'ip',
                'identifier' => $normalized_ip,
                'limit' => (int) $config['ip_limit'],
            ],
            [
                'scope' => 'token',
                'identifier' => $token_identifier,
                'limit' => (int) $config['token_limit'],
            ],
        ];

        foreach ($targets as $target) {
            $reservation = ll_tools_public_ajax_reserve_counter(
                ll_tools_offline_app_logout_counter_prefix((string) $target['scope']),
                (string) $target['identifier'],
                (int) $target['limit'],
                $window
            );
            if (empty($reservation['allowed'])) {
                foreach ($reservations as $held_reservation) {
                    ll_tools_offline_app_refund_counter_reservation($held_reservation);
                }

                return [
                    'limited' => true,
                    'retry_after' => max(1, (int) ($reservation['retry_after'] ?? $window)),
                    'reservations' => [],
                ];
            }
            if (!empty($reservation['reserved'])) {
                $reservations[] = $reservation;
            }
        }

        return [
            'limited' => false,
            'retry_after' => 0,
            'reservations' => $reservations,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_reset_logout_throttle')) {
    function ll_tools_offline_app_reset_logout_throttle(string $token = '', string $ip = ''): void {
        $token_identifier = ll_tools_offline_app_sync_token_identifier($token);
        if ($token_identifier !== '') {
            ll_tools_public_ajax_reset_counter(
                ll_tools_offline_app_logout_counter_prefix('token'),
                $token_identifier
            );
        }

        $normalized_ip = ($ip !== '') ? ll_tools_offline_app_normalize_ip($ip) : '';
        if ($normalized_ip !== '') {
            ll_tools_public_ajax_reset_counter(
                ll_tools_offline_app_logout_counter_prefix('ip'),
                $normalized_ip
            );
        }
    }
}

if (!function_exists('ll_tools_offline_app_record_sync_throttle_attempt')) {
    function ll_tools_offline_app_record_sync_throttle_attempt(string $token = '', int $resource_units = 1, string $ip = ''): void {
        ll_tools_offline_app_reserve_sync_throttle($token, $resource_units, $ip);
    }
}

if (!function_exists('ll_tools_offline_app_check_sync_throttle')) {
    function ll_tools_offline_app_check_sync_throttle(string $token = '', int $resource_units = 1, bool $record = true, string $ip = ''): array {
        return $record
            ? ll_tools_offline_app_reserve_sync_throttle($token, $resource_units, $ip)
            : ll_tools_offline_app_get_sync_throttle_status($token, $resource_units, $ip);
    }
}

if (!function_exists('ll_tools_offline_app_reset_sync_throttle')) {
    function ll_tools_offline_app_reset_sync_throttle(string $token = '', string $ip = ''): void {
        $token_identifier = ll_tools_offline_app_sync_token_identifier($token);
        if ($token_identifier !== '') {
            ll_tools_public_ajax_reset_counter(ll_tools_offline_app_sync_counter_prefix('token', 'requests'), $token_identifier);
            ll_tools_public_ajax_reset_counter(ll_tools_offline_app_sync_counter_prefix('token', 'resource'), $token_identifier);
            delete_transient(ll_tools_offline_app_sync_throttle_key('token', $token_identifier));
        }

        $normalized_ip = ($ip !== '') ? ll_tools_offline_app_normalize_ip($ip) : '';
        if ($normalized_ip !== '') {
            ll_tools_public_ajax_reset_counter(ll_tools_offline_app_sync_counter_prefix('ip', 'requests'), $normalized_ip);
            ll_tools_public_ajax_reset_counter(ll_tools_offline_app_sync_counter_prefix('ip', 'resource'), $normalized_ip);
            delete_transient(ll_tools_offline_app_sync_throttle_key('ip', $normalized_ip));
        }
    }
}

if (!function_exists('ll_tools_offline_app_decode_json_payload')) {
    function ll_tools_offline_app_decode_json_payload($raw): array {
        if (is_array($raw)) {
            return $raw;
        }

        $decoded = json_decode((string) wp_unslash($raw), true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('ll_tools_offline_app_sync_payload_max_bytes')) {
    function ll_tools_offline_app_sync_payload_max_bytes(): int {
        return max(0, (int) apply_filters('ll_tools_offline_app_sync_payload_max_bytes', 512 * 1024));
    }
}

if (!function_exists('ll_tools_offline_app_payload_size')) {
    function ll_tools_offline_app_payload_size($value): int {
        if (is_array($value)) {
            $total = 0;
            foreach ($value as $key => $item) {
                $total += strlen((string) $key) + ll_tools_offline_app_payload_size($item);
            }
            return $total;
        }

        return strlen((string) wp_unslash($value));
    }
}

if (!function_exists('ll_tools_offline_app_sync_payload_exceeds_limit')) {
    function ll_tools_offline_app_sync_payload_exceeds_limit(array $keys = ['events', 'word_ids', 'state', 'goals', 'preference_edits']): bool {
        $max_bytes = ll_tools_offline_app_sync_payload_max_bytes();
        if ($max_bytes <= 0) {
            return false;
        }

        $total = 0;
        foreach ($keys as $key) {
            if (!array_key_exists($key, $_POST)) {
                continue;
            }

            $total += ll_tools_offline_app_payload_size($_POST[$key]);
            if ($total > $max_bytes) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('ll_tools_offline_app_sync_word_ids_limit')) {
    function ll_tools_offline_app_sync_word_ids_limit(): int {
        return max(0, (int) apply_filters('ll_tools_offline_app_sync_word_ids_limit', 5000));
    }
}

if (!function_exists('ll_tools_offline_app_sanitize_word_ids')) {
    function ll_tools_offline_app_sanitize_word_ids($raw): array {
        $values = is_array($raw) ? $raw : ll_tools_offline_app_decode_json_payload($raw);
        $clean = [];
        foreach ((array) $values as $value) {
            $id = (int) $value;
            if ($id <= 0) {
                continue;
            }
            $clean[$id] = $id;
        }

        $clean = array_values($clean);
        $limit = ll_tools_offline_app_sync_word_ids_limit();
        if ($limit <= 0) {
            return [];
        }

        return array_slice($clean, 0, $limit);
    }
}

if (!function_exists('ll_tools_offline_app_sanitize_state_id_array')) {
    function ll_tools_offline_app_sanitize_state_id_array($values, string $array_key): array {
        if (function_exists('ll_tools_user_study_sanitize_state_id_array')) {
            return ll_tools_user_study_sanitize_state_id_array($values, $array_key);
        }

        $clean = [];
        foreach ((array) $values as $value) {
            $id = (int) $value;
            if ($id <= 0) {
                continue;
            }
            $clean[$id] = $id;
        }

        $clean = array_values($clean);
        $default = ($array_key === 'starred_word_ids') ? 5000 : 1000;
        $limit = max(0, (int) apply_filters("ll_tools_user_study_{$array_key}_limit", $default, $array_key));
        if ($limit <= 0) {
            return [];
        }

        return array_slice($clean, 0, $limit);
    }
}

if (!function_exists('ll_tools_offline_app_session_table')) {
    function ll_tools_offline_app_session_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'll_tools_offline_sessions';
    }
}

if (!function_exists('ll_tools_install_offline_app_session_schema')) {
    function ll_tools_install_offline_app_session_schema(): bool {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = ll_tools_offline_app_session_table();
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            session_key varchar(32) NOT NULL,
            secret_hash varchar(255) NOT NULL,
            created_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            last_used_at datetime NOT NULL,
            device_id varchar(191) NOT NULL DEFAULT '',
            profile_id varchar(191) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY user_session (user_id,session_key),
            KEY user_expiry (user_id,expires_at),
            KEY user_activity (user_id,last_used_at),
            KEY expires_at (expires_at)
        ) ENGINE=InnoDB {$charset_collate};";
        dbDelta($sql);

        $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)));
        if (
            is_object($table_status)
            && strtoupper((string) ($table_status->Engine ?? '')) !== 'INNODB'
        ) {
            $wpdb->query("ALTER TABLE {$table} ENGINE=InnoDB");
        }

        $ready = ll_tools_offline_app_session_schema_ready(true);
        if ($ready) {
            update_option(
                LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION_OPTION,
                LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION,
                false
            );
            delete_transient(LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_RETRY_TRANSIENT);
        } else {
            delete_option(LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION_OPTION);
            set_transient(
                LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_RETRY_TRANSIENT,
                1,
                5 * MINUTE_IN_SECONDS
            );
        }
        return $ready;
    }
}

if (!function_exists('ll_tools_offline_app_session_schema_ready')) {
    function ll_tools_offline_app_session_schema_ready(bool $refresh = false): bool {
        global $wpdb;

        static $ready = null;
        if (!$refresh && is_bool($ready)) {
            return $ready;
        }

        $table = ll_tools_offline_app_session_table();
        if ((string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            $ready = false;
            return false;
        }

        $table_status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)));
        if (
            !is_object($table_status)
            || strtoupper((string) ($table_status->Engine ?? '')) !== 'INNODB'
        ) {
            $ready = false;
            return false;
        }

        $column_rows = $wpdb->get_results("SHOW COLUMNS FROM {$table}");
        if (!is_array($column_rows) || $wpdb->last_error !== '') {
            $ready = false;
            return false;
        }
        $columns = [];
        foreach ($column_rows as $row) {
            if (is_object($row) && !empty($row->Field)) {
                $columns[(string) $row->Field] = $row;
            }
        }
        $column_types = [
            'id' => '/^bigint(?:\(\d+\))? unsigned$/',
            'user_id' => '/^bigint(?:\(\d+\))? unsigned$/',
            'session_key' => '/^varchar\(32\)$/',
            'secret_hash' => '/^varchar\(255\)$/',
            'created_at' => '/^datetime(?:\(0\))?$/',
            'expires_at' => '/^datetime(?:\(0\))?$/',
            'last_used_at' => '/^datetime(?:\(0\))?$/',
            'device_id' => '/^varchar\(191\)$/',
            'profile_id' => '/^varchar\(191\)$/',
        ];
        foreach ($column_types as $column_name => $type_pattern) {
            $row = $columns[$column_name] ?? null;
            $type = is_object($row)
                ? strtolower(trim((string) ($row->Type ?? '')))
                : '';
            if (!is_object($row) || preg_match($type_pattern, $type) !== 1 || strtoupper((string) ($row->Null ?? '')) !== 'NO') {
                $ready = false;
                return false;
            }
        }
        if (stripos((string) ($columns['id']->Extra ?? ''), 'auto_increment') === false) {
            $ready = false;
            return false;
        }
        foreach (['device_id', 'profile_id'] as $column_name) {
            if (($columns[$column_name]->Default ?? null) !== '') {
                $ready = false;
                return false;
            }
        }

        $index_rows = $wpdb->get_results("SHOW INDEX FROM {$table}");
        if (!is_array($index_rows) || $wpdb->last_error !== '') {
            $ready = false;
            return false;
        }
        $index_columns = [];
        $index_uniqueness = [];
        $index_prefix_lengths = [];
        foreach ($index_rows as $row) {
            if (!is_object($row)) {
                continue;
            }
            $key_name = (string) ($row->Key_name ?? '');
            $column_name = (string) ($row->Column_name ?? '');
            $sequence = max(1, (int) ($row->Seq_in_index ?? 1));
            if ($key_name !== '' && $column_name !== '') {
                $index_columns[$key_name][$sequence] = $column_name;
                $index_uniqueness[$key_name] = (int) ($row->Non_unique ?? 1);
                $index_prefix_lengths[$key_name][$sequence] = isset($row->Sub_part) && $row->Sub_part !== null
                    ? (int) $row->Sub_part
                    : 0;
            }
        }
        foreach ($index_columns as &$columns_for_index) {
            ksort($columns_for_index, SORT_NUMERIC);
            $columns_for_index = array_values($columns_for_index);
        }
        unset($columns_for_index);
        foreach ($index_prefix_lengths as &$prefixes_for_index) {
            ksort($prefixes_for_index, SORT_NUMERIC);
            $prefixes_for_index = array_values($prefixes_for_index);
        }
        unset($prefixes_for_index);

        $required_indexes = [
            'PRIMARY' => ['id'],
            'user_session' => ['user_id', 'session_key'],
            'user_expiry' => ['user_id', 'expires_at'],
            'user_activity' => ['user_id', 'last_used_at'],
            'expires_at' => ['expires_at'],
        ];
        foreach ($required_indexes as $key_name => $expected_columns) {
            if (($index_columns[$key_name] ?? []) !== $expected_columns) {
                $ready = false;
                return false;
            }
            if (array_filter((array) ($index_prefix_lengths[$key_name] ?? []))) {
                $ready = false;
                return false;
            }
        }
        $required_uniqueness = [
            'PRIMARY' => 0,
            'user_session' => 0,
            'user_expiry' => 1,
            'user_activity' => 1,
            'expires_at' => 1,
        ];
        foreach ($required_uniqueness as $key_name => $expected_non_unique) {
            if (($index_uniqueness[$key_name] ?? null) !== $expected_non_unique) {
                $ready = false;
                return false;
            }
        }

        $ready = true;
        return true;
    }
}

if (!function_exists('ll_tools_maybe_install_offline_app_session_schema')) {
    function ll_tools_maybe_install_offline_app_session_schema(): bool {
        $is_current = static function (): bool {
            return (string) get_option(LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION_OPTION, '')
                === LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION;
        };
        if ($is_current()) {
            return true;
        }
        if (get_transient(LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_RETRY_TRANSIENT)) {
            ll_tools_schedule_schema_maintenance('offline_app_sessions', 5 * MINUTE_IN_SECONDS);
            return false;
        }

        return ll_tools_maybe_run_schema_maintenance(
            'offline_app_sessions',
            $is_current,
            'll_tools_install_offline_app_session_schema'
        );
    }
}

if (!function_exists('ll_tools_offline_app_sync_reserve_bucket')) {
    function ll_tools_offline_app_sync_reserve_bucket(
        string $scope,
        string $identifier,
        int $request_limit,
        int $resource_unit_limit,
        int $window,
        int $resource_units
    ): array {
        $resource_units = max(1, $resource_units);
        $reservations = [];
        if ($identifier === '') {
            $status = ll_tools_offline_app_sync_bucket_status(
                $scope,
                $identifier,
                $request_limit,
                $resource_unit_limit,
                $window,
                $resource_units
            );
            $status['reservations'] = [];
            return $status;
        }

        if ($request_limit > 0) {
            $request_reservation = ll_tools_public_ajax_reserve_counter(
                ll_tools_offline_app_sync_counter_prefix($scope, 'requests'),
                $identifier,
                $request_limit,
                $window
            );
            if (empty($request_reservation['allowed'])) {
                $status = ll_tools_offline_app_sync_bucket_status(
                    $scope,
                    $identifier,
                    $request_limit,
                    $resource_unit_limit,
                    $window,
                    $resource_units
                );
                $status['limited'] = true;
                $status['limit_type'] = 'requests';
                $status['retry_after'] = max(1, (int) ($request_reservation['retry_after'] ?? $window));
                $status['reservations'] = [];
                return $status;
            }
            if (!empty($request_reservation['reserved'])) {
                $reservations[] = $request_reservation;
            }
        }

        if ($resource_unit_limit > 0) {
            $resource_reservation = ll_tools_public_ajax_reserve_counter(
                ll_tools_offline_app_sync_counter_prefix($scope, 'resource'),
                $identifier,
                $resource_unit_limit,
                $window,
                $resource_units
            );
            if (empty($resource_reservation['allowed'])) {
                foreach ($reservations as $reservation) {
                    ll_tools_offline_app_refund_counter_reservation($reservation);
                }
                $status = ll_tools_offline_app_sync_bucket_status(
                    $scope,
                    $identifier,
                    $request_limit,
                    $resource_unit_limit,
                    $window,
                    $resource_units
                );
                $status['limited'] = true;
                $status['limit_type'] = 'resource_units';
                $status['retry_after'] = max(1, (int) ($resource_reservation['retry_after'] ?? $window));
                $status['reservations'] = [];
                return $status;
            }
            if (!empty($resource_reservation['reserved'])) {
                $reservations[] = $resource_reservation;
            }
        }

        $status = ll_tools_offline_app_sync_bucket_status(
            $scope,
            $identifier,
            $request_limit,
            $resource_unit_limit,
            $window,
            $resource_units
        );
        $status['limited'] = false;
        $status['limit_type'] = '';
        $status['reservations'] = $reservations;
        return $status;
    }
}

if (!function_exists('ll_tools_offline_app_sync_refund_reservations')) {
    function ll_tools_offline_app_sync_refund_reservations(array $status): void {
        foreach ((array) ($status['reservations'] ?? []) as $reservation) {
            if (is_array($reservation)) {
                ll_tools_offline_app_refund_counter_reservation($reservation);
            }
        }
    }
}

if (!function_exists('ll_tools_offline_app_reserve_login_attempt')) {
    function ll_tools_offline_app_reserve_login_attempt(string $ip = ''): array {
        if ($ip === '') {
            $ip = ll_tools_offline_app_get_client_ip();
        }

        $config = ll_tools_offline_app_login_attempt_limit_config();
        return ll_tools_public_ajax_reserve_counter(
            ll_tools_offline_app_login_counter_prefix(),
            $ip,
            (int) $config['limit'],
            (int) $config['window']
        );
    }
}
add_action('init', 'll_tools_maybe_install_offline_app_session_schema', 4);

if (!function_exists('ll_tools_offline_app_schedule_session_cleanup')) {
    function ll_tools_offline_app_schedule_session_cleanup(): void {
        if (!wp_next_scheduled(LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK);
        }
    }
}
add_action('init', 'll_tools_offline_app_schedule_session_cleanup', 20);

if (!function_exists('ll_tools_offline_app_cleanup_expired_sessions')) {
    function ll_tools_offline_app_cleanup_expired_sessions($continuation = null): int {
        global $wpdb;

        if (!ll_tools_offline_app_session_schema_ready()) {
            return 0;
        }
        $limit = min(1000, max(1, (int) apply_filters('ll_tools_offline_app_session_cleanup_batch_size', 500)));
        $table = ll_tools_offline_app_session_table();
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table}
             WHERE expires_at < %s
             ORDER BY expires_at ASC
             LIMIT %d",
            gmdate('Y-m-d H:i:s'),
            $limit
        ));
        $deleted = $deleted === false ? 0 : (int) $deleted;
        if ($deleted >= $limit && !wp_next_scheduled(LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK, ['continuation'])) {
            wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK, ['continuation']);
        }
        return $deleted;
    }
}
add_action(LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK, 'll_tools_offline_app_cleanup_expired_sessions');

if (!function_exists('ll_tools_offline_app_delete_user_sessions')) {
    function ll_tools_offline_app_delete_user_sessions(int $user_id): void {
        global $wpdb;
        if ($user_id > 0 && ll_tools_offline_app_session_schema_ready()) {
            $wpdb->delete(ll_tools_offline_app_session_table(), ['user_id' => $user_id], ['%d']);
        }
        delete_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META);
    }
}
add_action('delete_user', 'll_tools_offline_app_delete_user_sessions');

if (!function_exists('ll_tools_offline_app_sanitize_legacy_sessions')) {
    function ll_tools_offline_app_sanitize_legacy_sessions(int $user_id, $raw_snapshot = null): array {
        $raw = is_array($raw_snapshot)
            ? $raw_snapshot
            : ($user_id > 0 ? get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true) : []);
        if (!is_array($raw)) {
            return [];
        }

        $now = time();
        $clean = [];
        foreach ($raw as $session_key => $session) {
            $session_key = sanitize_key((string) $session_key);
            if ($session_key === '' || !is_array($session)) {
                continue;
            }
            $hash = trim((string) ($session['secret_hash'] ?? ''));
            $expires_at = trim((string) ($session['expires_at'] ?? ''));
            $expires_ts = $expires_at !== '' ? strtotime($expires_at . ' UTC') : 0;
            if ($hash === '' || $expires_ts <= $now) {
                continue;
            }
            $created_at = trim((string) ($session['created_at'] ?? ''));
            $last_used_at = trim((string) ($session['last_used_at'] ?? ''));
            $clean[$session_key] = [
                'secret_hash' => $hash,
                'created_at' => $created_at !== '' ? $created_at : gmdate('Y-m-d H:i:s'),
                'expires_at' => $expires_at,
                'last_used_at' => $last_used_at !== '' ? $last_used_at : ($created_at !== '' ? $created_at : gmdate('Y-m-d H:i:s')),
                'device_id' => ll_tools_offline_app_sanitize_instance_id($session['device_id'] ?? ''),
                'profile_id' => ll_tools_offline_app_sanitize_instance_id($session['profile_id'] ?? ''),
            ];
        }

        uasort($clean, static function (array $left, array $right): int {
            return strcmp((string) ($right['last_used_at'] ?? ''), (string) ($left['last_used_at'] ?? ''));
        });
        return array_slice($clean, 0, LL_TOOLS_OFFLINE_APP_MAX_SESSIONS, true);
    }
}

if (!function_exists('ll_tools_offline_app_acquire_user_session_lock')) {
    function ll_tools_offline_app_acquire_user_session_lock(int $user_id): string {
        global $wpdb;
        if ($user_id <= 0) {
            return '';
        }
        $lock_name = 'll_tools_offline_' . substr(hash('sha256', (string) $user_id), 0, 32);
        $acquired = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock_name, 5));
        if ($acquired !== 1) {
            return '';
        }

        // This request may have populated user meta before waiting for the
        // advisory lock. Another PHP process cannot invalidate that local
        // cache, so every lock owner must start from the committed snapshot.
        if (function_exists('ll_tools_user_progress_clear_user_cache')) {
            ll_tools_user_progress_clear_user_cache($user_id);
        } else {
            wp_cache_delete($user_id, 'user_meta');
            if (function_exists('clean_user_cache')) {
                clean_user_cache($user_id);
            }
        }

        return $lock_name;
    }
}

if (!function_exists('ll_tools_offline_app_release_user_session_lock')) {
    function ll_tools_offline_app_release_user_session_lock(string $lock_name): void {
        global $wpdb;
        if ($lock_name !== '') {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }
}

if (!function_exists('ll_tools_offline_app_user_data_write_is_fenced')) {
    function ll_tools_offline_app_user_data_write_is_fenced(int $user_id): bool {
        return $user_id <= 0
            || (
                function_exists('ll_tools_privacy_user_lms_deletion_is_pending')
                && ll_tools_privacy_user_lms_deletion_is_pending($user_id)
            );
    }
}

if (!function_exists('ll_tools_offline_app_user_data_write_error')) {
    function ll_tools_offline_app_user_data_write_error(string $code): WP_Error {
        $code = in_array($code, [
            'user_data_mutation_lock_unavailable',
            'user_data_privacy_erasure_in_progress',
        ], true) ? $code : 'user_data_mutation_lock_unavailable';

        return new WP_Error(
            $code,
            __('Something went wrong. Please try again.', 'll-tools-text-domain'),
            [
                'status' => 503,
                'retryable' => true,
                'retry_after' => $code === 'user_data_mutation_lock_unavailable' ? 1 : 60,
            ]
        );
    }
}

if (!function_exists('ll_tools_offline_app_run_user_data_write_locked')) {
    /**
     * Serialize one complete personal-data mutation against privacy erasure.
     *
     * Callers must keep every personal-data read and write used to build the
     * mutation inside the callback. The callback must return normally rather
     * than sending JSON or exiting so the advisory lock is always released.
     *
     * @return mixed|WP_Error
     */
    function ll_tools_offline_app_run_user_data_write_locked(int $user_id, callable $callback) {
        if ($user_id <= 0) {
            return ll_tools_offline_app_user_data_write_error('user_data_mutation_lock_unavailable');
        }

        $lock_name = ll_tools_offline_app_acquire_user_session_lock($user_id);
        if ($lock_name === '') {
            return ll_tools_offline_app_user_data_write_error('user_data_mutation_lock_unavailable');
        }

        try {
            if (ll_tools_offline_app_user_data_write_is_fenced($user_id)) {
                return ll_tools_offline_app_user_data_write_error('user_data_privacy_erasure_in_progress');
            }
            return $callback();
        } finally {
            ll_tools_offline_app_release_user_session_lock($lock_name);
        }
    }
}

if (!function_exists('ll_tools_offline_app_send_user_data_write_error')) {
    function ll_tools_offline_app_send_user_data_write_error(WP_Error $error): void {
        $data = $error->get_error_data();
        $retry_after = is_array($data)
            ? max(1, min(HOUR_IN_SECONDS, (int) ($data['retry_after'] ?? 60)))
            : 60;
        if (!headers_sent()) {
            header('Retry-After: ' . $retry_after);
        }

        wp_send_json_error([
            'code' => $error->get_error_code(),
            'message' => $error->get_error_message(),
            'retryable' => true,
            'retry_after' => $retry_after,
        ], 503);
    }
}

if (!function_exists('ll_tools_offline_app_count_user_sessions')) {
    function ll_tools_offline_app_count_user_sessions(int $user_id): ?int {
        global $wpdb;

        $count = $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d',
            $user_id
        ));
        return is_numeric($count) && $wpdb->last_error === '' ? max(0, (int) $count) : null;
    }
}

if (!function_exists('ll_tools_offline_app_privacy_erase_user_sessions_locked')) {
    /**
     * Delete and verify every current and legacy offline session for one user.
     *
     * The caller must hold the per-user offline session lock. Privacy erasure
     * also calls this inside the user-row transaction so session credentials
     * and the progress/meta state they authorize share one rollback boundary.
     *
     * @return array{removed:int}|WP_Error
     */
    function ll_tools_offline_app_privacy_erase_user_sessions_locked(int $user_id) {
        global $wpdb;

        if ($user_id <= 0) {
            return new WP_Error('offline_session_privacy_invalid_user');
        }
        if (!ll_tools_offline_app_session_schema_ready()) {
            return new WP_Error(
                'offline_session_privacy_schema_unavailable',
                __('LL Tools personal data could not be erased safely.', 'll-tools-text-domain')
            );
        }

        $table = ll_tools_offline_app_session_table();
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $wpdb->last_error = '';
            $before_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE user_id = %d",
                $user_id
            ));
            if (!is_numeric($before_count) || (string) $wpdb->last_error !== '') {
                return new WP_Error(
                    'offline_session_privacy_read_failed',
                    __('LL Tools personal data could not be erased safely.', 'll-tools-text-domain')
                );
            }
            $before_count = max(0, (int) $before_count);
            $legacy_existed = metadata_exists('user', $user_id, LL_TOOLS_OFFLINE_APP_SESSION_META);

            $wpdb->last_error = '';
            $deleted = $wpdb->delete($table, ['user_id' => $user_id], ['%d']);
            if ($deleted === false || (string) $wpdb->last_error !== '') {
                return new WP_Error(
                    'offline_session_privacy_delete_failed',
                    __('LL Tools personal data could not be erased safely.', 'll-tools-text-domain')
                );
            }

            if ($legacy_existed) {
                delete_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META);
                wp_cache_delete($user_id, 'user_meta');
            }

            $wpdb->last_error = '';
            $remaining_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE user_id = %d",
                $user_id
            ));
            wp_cache_delete($user_id, 'user_meta');
            $legacy_remains = metadata_exists('user', $user_id, LL_TOOLS_OFFLINE_APP_SESSION_META);
            if (
                !is_numeric($remaining_count)
                || (string) $wpdb->last_error !== ''
                || (int) $remaining_count !== 0
                || $legacy_remains
            ) {
                return new WP_Error(
                    'offline_session_privacy_retained',
                    __('LL Tools personal data could not be erased safely.', 'll-tools-text-domain')
                );
            }

            return [
                'removed' => $before_count + ($legacy_existed ? 1 : 0),
            ];
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
        }
    }
}

if (!function_exists('ll_tools_offline_app_import_legacy_sessions_for_user')) {
    function ll_tools_offline_app_import_legacy_sessions_for_user(int $user_id, bool $session_lock_held = false): bool {
        global $wpdb;

        if ($user_id <= 0 || !ll_tools_offline_app_session_schema_ready()) {
            return false;
        }
        $raw = get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true);
        if (!is_array($raw) || empty($raw)) {
            return true;
        }

        $lock_name = '';
        if (!$session_lock_held) {
            $lock_name = ll_tools_offline_app_acquire_user_session_lock($user_id);
            if ($lock_name === '') {
                return false;
            }
        }
        try {
            if (ll_tools_offline_app_user_data_write_is_fenced($user_id)) {
                return false;
            }
            $raw = get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true);
            if (!is_array($raw) || empty($raw)) {
                return true;
            }
            $sessions = ll_tools_offline_app_sanitize_legacy_sessions($user_id, $raw);
            $table = ll_tools_offline_app_session_table();
            if ($wpdb->query('START TRANSACTION') === false) {
                return false;
            }
            foreach ($sessions as $session_key => $session) {
                $inserted = $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$table}
                        (user_id, session_key, secret_hash, created_at, expires_at, last_used_at, device_id, profile_id)
                     VALUES (%d, %s, %s, %s, %s, %s, %s, %s)",
                    $user_id,
                    $session_key,
                    (string) $session['secret_hash'],
                    (string) $session['created_at'],
                    (string) $session['expires_at'],
                    (string) $session['last_used_at'],
                    (string) $session['device_id'],
                    (string) $session['profile_id']
                ));
                if ($inserted === false) {
                    $wpdb->query('ROLLBACK');
                    return false;
                }
            }

            $expected_keys = array_keys($sessions);
            if (!empty($expected_keys)) {
                $placeholders = implode(', ', array_fill(0, count($expected_keys), '%s'));
                $params = array_merge([$user_id], $expected_keys);
                $imported_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT session_key, secret_hash FROM {$table} WHERE user_id = %d AND session_key IN ({$placeholders})",
                    $params
                ), ARRAY_A);
                $imported_hashes = [];
                foreach ((array) $imported_rows as $imported_row) {
                    $imported_hashes[(string) ($imported_row['session_key'] ?? '')] = (string) ($imported_row['secret_hash'] ?? '');
                }
                foreach ($sessions as $expected_key => $expected_session) {
                    if (
                        !isset($imported_hashes[$expected_key])
                        || !hash_equals((string) $expected_session['secret_hash'], $imported_hashes[$expected_key])
                    ) {
                        $wpdb->query('ROLLBACK');
                        return false;
                    }
                }
                if (count($imported_hashes) !== count($expected_keys)) {
                    $wpdb->query('ROLLBACK');
                    return false;
                }
            }

            $now = gmdate('Y-m-d H:i:s');
            if ($wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE user_id = %d AND expires_at < %s",
                $user_id,
                $now
            )) === false) {
                $wpdb->query('ROLLBACK');
                return false;
            }
            $active_count = ll_tools_offline_app_count_user_sessions($user_id);
            if ($active_count === null) {
                $wpdb->query('ROLLBACK');
                return false;
            }
            $delete_count = max(0, $active_count - LL_TOOLS_OFFLINE_APP_MAX_SESSIONS);
            if ($delete_count > 0 && $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table}
                 WHERE user_id = %d
                 ORDER BY last_used_at ASC, created_at ASC, id ASC
                 LIMIT %d",
                $user_id,
                $delete_count
            )) === false) {
                $wpdb->query('ROLLBACK');
                return false;
            }

            if ($wpdb->query('COMMIT') === false) {
                $wpdb->query('ROLLBACK');
                return false;
            }
            delete_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $raw);
            return get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true) !== $raw;
        } finally {
            if (!$session_lock_held) {
                ll_tools_offline_app_release_user_session_lock($lock_name);
            }
        }
    }
}

if (!function_exists('ll_tools_offline_app_sessions_for_user')) {
    function ll_tools_offline_app_sessions_for_user(int $user_id): array {
        if ($user_id <= 0 || ll_tools_offline_app_user_data_write_is_fenced($user_id)) {
            return [];
        }
        if (!ll_tools_offline_app_session_schema_ready()) {
            return ll_tools_offline_app_sanitize_legacy_sessions($user_id);
        }

        if (!ll_tools_offline_app_import_legacy_sessions_for_user($user_id)) {
            return [];
        }
        global $wpdb;
        $table = ll_tools_offline_app_session_table();
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE user_id = %d AND expires_at < %s",
            $user_id,
            $now
        ));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT session_key, secret_hash, created_at, expires_at, last_used_at, device_id, profile_id
             FROM {$table}
             WHERE user_id = %d AND expires_at >= %s
             ORDER BY last_used_at DESC, created_at DESC, id DESC
             LIMIT %d",
            $user_id,
            $now,
            LL_TOOLS_OFFLINE_APP_MAX_SESSIONS
        ), ARRAY_A);
        if (!is_array($rows)) {
            return ll_tools_offline_app_sanitize_legacy_sessions($user_id);
        }

        $sessions = [];
        foreach ($rows as $row) {
            $session_key = sanitize_key((string) ($row['session_key'] ?? ''));
            if ($session_key === '') {
                continue;
            }
            $sessions[$session_key] = [
                'secret_hash' => (string) ($row['secret_hash'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'expires_at' => (string) ($row['expires_at'] ?? ''),
                'last_used_at' => (string) ($row['last_used_at'] ?? ''),
                'device_id' => ll_tools_offline_app_sanitize_instance_id($row['device_id'] ?? ''),
                'profile_id' => ll_tools_offline_app_sanitize_instance_id($row['profile_id'] ?? ''),
            ];
        }
        foreach (ll_tools_offline_app_sanitize_legacy_sessions($user_id) as $session_key => $session) {
            if (!isset($sessions[$session_key]) && count($sessions) < LL_TOOLS_OFFLINE_APP_MAX_SESSIONS) {
                $sessions[$session_key] = $session;
            }
        }
        return $sessions;
    }
}

if (!function_exists('ll_tools_offline_app_create_session')) {
    function ll_tools_offline_app_create_session(int $user_id, array $context = []): array {
        global $wpdb;
        if ($user_id <= 0 || ll_tools_offline_app_user_data_write_is_fenced($user_id)) {
            return [];
        }
        if (!ll_tools_offline_app_session_schema_ready()) {
            delete_option(LL_TOOLS_OFFLINE_APP_SESSION_SCHEMA_VERSION_OPTION);
            if (!ll_tools_maybe_install_offline_app_session_schema()) {
                return [];
            }
            if (!ll_tools_offline_app_session_schema_ready(true)) {
                return [];
            }
        }
        if (!ll_tools_offline_app_import_legacy_sessions_for_user($user_id)) {
            return [];
        }

        $session_key = sanitize_key(str_replace('-', '', wp_generate_uuid4()));
        $session_key = substr($session_key, 0, 24);
        if ($session_key === '') {
            $session_key = strtolower(wp_generate_password(20, false, false));
        }
        $secret = wp_generate_password(40, false, false);
        $now = gmdate('Y-m-d H:i:s');
        $expires_at = gmdate('Y-m-d H:i:s', time() + ll_tools_offline_app_session_ttl());
        $lock_name = ll_tools_offline_app_acquire_user_session_lock($user_id);
        if ($lock_name === '') {
            return [];
        }
        try {
            // The privacy fence is established before erasure waits on this
            // same lock. Rechecking here closes the check/wait race.
            if (ll_tools_offline_app_user_data_write_is_fenced($user_id)) {
                return [];
            }
            $table = ll_tools_offline_app_session_table();
            if ($wpdb->query('START TRANSACTION') === false) {
                return [];
            }
            if ($wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE user_id = %d AND expires_at < %s",
                $user_id,
                $now
            )) === false) {
                $wpdb->query('ROLLBACK');
                return [];
            }
            $current_count = ll_tools_offline_app_count_user_sessions($user_id);
            if ($current_count === null) {
                $wpdb->query('ROLLBACK');
                return [];
            }
            $delete_count = max(0, $current_count - LL_TOOLS_OFFLINE_APP_MAX_SESSIONS + 1);
            if ($delete_count > 0 && $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table}
                 WHERE user_id = %d
                 ORDER BY last_used_at ASC, created_at ASC, id ASC
                 LIMIT %d",
                $user_id,
                $delete_count
            )) === false) {
                $wpdb->query('ROLLBACK');
                return [];
            }

            $inserted = $wpdb->insert($table, [
                'user_id' => $user_id,
                'session_key' => $session_key,
                'secret_hash' => wp_hash_password($secret),
                'created_at' => $now,
                'expires_at' => $expires_at,
                'last_used_at' => $now,
                'device_id' => ll_tools_offline_app_sanitize_instance_id($context['device_id'] ?? ''),
                'profile_id' => ll_tools_offline_app_sanitize_instance_id($context['profile_id'] ?? ''),
            ], ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);
            if ($inserted !== 1) {
                $wpdb->query('ROLLBACK');
                return [];
            }
            if ($wpdb->query('COMMIT') === false) {
                $wpdb->query('ROLLBACK');
                return [];
            }
        } finally {
            ll_tools_offline_app_release_user_session_lock($lock_name);
        }

        return [
            'token' => sprintf('llapp.%d.%s.%s', $user_id, $session_key, $secret),
            'expires_at' => $expires_at,
            'session_key' => $session_key,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_authenticate_token')) {
    function ll_tools_offline_app_authenticate_token(
        string $token,
        bool $touch = true,
        bool $session_lock_held = false
    ): ?array {
        $parsed_token = ll_tools_offline_app_parse_auth_token($token);
        if ($parsed_token === []) {
            return null;
        }

        $user_id = (int) $parsed_token['user_id'];
        $session_key = (string) $parsed_token['session_key'];
        $secret = (string) $parsed_token['secret'];

        global $wpdb;
        $session = null;
        $table_session = false;
        $legacy_import_succeeded = true;
        if (ll_tools_offline_app_session_schema_ready()) {
            $legacy_import_succeeded = ll_tools_offline_app_import_legacy_sessions_for_user(
                $user_id,
                $session_lock_held
            );
            $table = ll_tools_offline_app_session_table();
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, secret_hash, created_at, expires_at, last_used_at, device_id, profile_id
                 FROM {$table}
                 WHERE user_id = %d AND session_key = %s
                 LIMIT 1",
                $user_id,
                $session_key
            ), ARRAY_A);
            if (is_array($row)) {
                $session = [
                    'secret_hash' => (string) ($row['secret_hash'] ?? ''),
                    'created_at' => (string) ($row['created_at'] ?? ''),
                    'expires_at' => (string) ($row['expires_at'] ?? ''),
                    'last_used_at' => (string) ($row['last_used_at'] ?? ''),
                    'device_id' => ll_tools_offline_app_sanitize_instance_id($row['device_id'] ?? ''),
                    'profile_id' => ll_tools_offline_app_sanitize_instance_id($row['profile_id'] ?? ''),
                ];
                $table_session = true;
            }
        }
        if (!is_array($session)) {
            if (!$legacy_import_succeeded) {
                return null;
            }
            $legacy_sessions = ll_tools_offline_app_sanitize_legacy_sessions($user_id);
            $session = isset($legacy_sessions[$session_key]) && is_array($legacy_sessions[$session_key])
                ? $legacy_sessions[$session_key]
                : null;
        }
        if (!is_array($session)) {
            return null;
        }
        $expires_ts = strtotime((string) ($session['expires_at'] ?? '') . ' UTC');
        if ($expires_ts <= time()) {
            if ($table_session) {
                $wpdb->query($wpdb->prepare(
                    'DELETE FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d AND session_key = %s AND secret_hash = %s',
                    $user_id,
                    $session_key,
                    (string) $session['secret_hash']
                ));
            }
            return null;
        }
        if (!wp_check_password($secret, (string) ($session['secret_hash'] ?? ''))) {
            return null;
        }

        if ($touch && $table_session) {
            $now = gmdate('Y-m-d H:i:s');
            $session['last_used_at'] = $now;
            $session['expires_at'] = gmdate('Y-m-d H:i:s', time() + ll_tools_offline_app_session_ttl());
            $updated = $wpdb->update(ll_tools_offline_app_session_table(), [
                'last_used_at' => $session['last_used_at'],
                'expires_at' => $session['expires_at'],
            ], [
                'user_id' => $user_id,
                'session_key' => $session_key,
                'secret_hash' => (string) $session['secret_hash'],
            ], ['%s', '%s'], ['%d', '%s', '%s']);
            if ($updated === false) {
                return null;
            }
            if ($updated === 0) {
                $persisted_hash = $wpdb->get_var($wpdb->prepare(
                    'SELECT secret_hash FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d AND session_key = %s LIMIT 1',
                    $user_id,
                    $session_key
                ));
                if (
                    !is_string($persisted_hash)
                    || $wpdb->last_error !== ''
                    || !hash_equals((string) $session['secret_hash'], $persisted_hash)
                ) {
                    return null;
                }
            }
        }

        return [
            'user_id' => $user_id,
            'session_key' => $session_key,
            'session' => $session,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_revoke_session')) {
    function ll_tools_offline_app_remove_legacy_session_key(int $user_id, string $session_key, string $secret_hash = ''): bool {
        $secret_hash = trim($secret_hash);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $legacy_sessions = get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true);
            if (!is_array($legacy_sessions) || !array_key_exists($session_key, $legacy_sessions)) {
                return true;
            }
            $legacy_hash = is_array($legacy_sessions[$session_key] ?? null)
                ? trim((string) ($legacy_sessions[$session_key]['secret_hash'] ?? ''))
                : '';
            if ($secret_hash !== '' && ($legacy_hash === '' || !hash_equals($secret_hash, $legacy_hash))) {
                return true;
            }

            $next_sessions = $legacy_sessions;
            unset($next_sessions[$session_key]);
            $changed = empty($next_sessions)
                ? delete_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $legacy_sessions)
                : update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $next_sessions, $legacy_sessions);
            $persisted = get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true);
            if (!is_array($persisted) || !array_key_exists($session_key, $persisted)) {
                return true;
            }
            $persisted_hash = is_array($persisted[$session_key] ?? null)
                ? trim((string) ($persisted[$session_key]['secret_hash'] ?? ''))
                : '';
            if ($secret_hash !== '' && ($persisted_hash === '' || !hash_equals($secret_hash, $persisted_hash))) {
                return true;
            }
            if (!$changed && $persisted === $legacy_sessions) {
                return false;
            }
        }

        return false;
    }

    function ll_tools_offline_app_revoke_session(int $user_id, string $session_key, string $secret_hash = ''): bool {
        global $wpdb;
        $session_key = sanitize_key($session_key);
        if ($user_id <= 0 || $session_key === '') {
            return false;
        }
        if (ll_tools_offline_app_session_schema_ready()) {
            $lock_name = ll_tools_offline_app_acquire_user_session_lock($user_id);
            if ($lock_name === '') {
                return false;
            }
            try {
                $secret_hash = trim($secret_hash);
                if (!ll_tools_offline_app_remove_legacy_session_key($user_id, $session_key, $secret_hash)) {
                    return false;
                }
                if ($secret_hash === '') {
                    $current_hash = $wpdb->get_var($wpdb->prepare(
                        'SELECT secret_hash FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d AND session_key = %s LIMIT 1',
                        $user_id,
                        $session_key
                    ));
                    if ($wpdb->last_error !== '') {
                        return false;
                    }
                    $secret_hash = is_string($current_hash) ? $current_hash : '';
                }
                $deleted = $secret_hash === ''
                    ? 0
                    : $wpdb->query($wpdb->prepare(
                        'DELETE FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d AND session_key = %s AND secret_hash = %s',
                        $user_id,
                        $session_key,
                        $secret_hash
                    ));
                if ($deleted === false) {
                    return false;
                }
                $remaining = $secret_hash === ''
                    ? 0
                    : $wpdb->get_var($wpdb->prepare(
                        'SELECT COUNT(*) FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d AND session_key = %s AND secret_hash = %s',
                        $user_id,
                        $session_key,
                        $secret_hash
                    ));
                return is_numeric($remaining) && $wpdb->last_error === '' && (int) $remaining === 0;
            } finally {
                ll_tools_offline_app_release_user_session_lock($lock_name);
            }
        }

        return ll_tools_offline_app_remove_legacy_session_key($user_id, $session_key, $secret_hash);
    }
}

if (!function_exists('ll_tools_offline_app_require_authenticated_user')) {
    function ll_tools_offline_app_require_authenticated_user(bool $touch = true): array {
        $token = ll_tools_offline_app_request_auth_token();
        $auth = ll_tools_offline_app_authenticate_token($token, $touch);
        if (!$auth) {
            wp_send_json_error(['message' => __('Sign in required.', 'll-tools-text-domain')], 401);
        }

        $user_id = (int) ($auth['user_id'] ?? 0);
        if ($user_id <= 0 || !ll_tools_user_study_can_access($user_id)) {
            wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
        }

        wp_set_current_user($user_id);

        return $auth;
    }
}

if (!function_exists('ll_tools_offline_app_build_user_summary')) {
    function ll_tools_offline_app_build_user_summary(int $user_id): array {
        $user = get_userdata($user_id);
        if (!($user instanceof WP_User)) {
            return [];
        }

        return [
            'id' => (int) $user->ID,
            'login' => (string) $user->user_login,
            'display_name' => (string) $user->display_name,
        ];
    }
}

if (!function_exists('ll_tools_offline_app_normalize_state_payload')) {
    function ll_tools_offline_app_normalize_state_payload(array $raw, int $user_id): array {
        $current = ll_tools_get_user_study_state($user_id);
        $wordset_id = isset($raw['wordset_id']) ? (int) $raw['wordset_id'] : (int) ($current['wordset_id'] ?? 0);
        $category_ids = isset($raw['category_ids']) ? (array) $raw['category_ids'] : (array) ($current['category_ids'] ?? []);
        $starred_ids = isset($raw['starred_word_ids']) ? (array) $raw['starred_word_ids'] : (array) ($current['starred_word_ids'] ?? []);
        $fast_transitions = filter_var($raw['fast_transitions'] ?? ($current['fast_transitions'] ?? false), FILTER_VALIDATE_BOOLEAN);

        $goals = function_exists('ll_tools_get_user_study_goals')
            ? ll_tools_get_user_study_goals($user_id)
            : [];
        $ignored_lookup = [];
        foreach ((array) ($goals['ignored_category_ids'] ?? []) as $ignored_id) {
            $ignored_lookup[(int) $ignored_id] = true;
        }

        $category_ids = ll_tools_offline_app_sanitize_state_id_array($category_ids, 'category_ids');
        $category_ids = array_values(array_filter($category_ids, static function (int $id) use ($ignored_lookup): bool {
            return $id > 0 && empty($ignored_lookup[$id]);
        }));
        if (function_exists('ll_tools_user_study_filter_quizzable_category_ids')) {
            $category_ids = ll_tools_user_study_filter_quizzable_category_ids($category_ids, $wordset_id);
        }

        $starred_ids = ll_tools_offline_app_sanitize_state_id_array($starred_ids, 'starred_word_ids');

        return [
            'wordset_id' => $wordset_id,
            'category_ids' => $category_ids,
            'starred_word_ids' => $starred_ids,
            'star_mode' => 'normal',
            'fast_transitions' => $fast_transitions,
        ];
    }
}

/** Read the exported wordset without changing the website's current selection. Caller holds the learner lock. */
function ll_tools_offline_app_scoped_state(int $user_id, int $wordset_id, &$edit_error) {
    if ($wordset_id <= 0 || !in_array($wordset_id, ll_tools_filter_viewable_wordset_ids([$wordset_id], $user_id), true)) {
        return new WP_Error('wordset_unavailable', __('You do not have permission.', 'll-tools-text-domain'), ['status' => 403]);
    }
    if (isset($_POST['preference_edits'])) {
        $edits = ll_tools_offline_app_decode_json_payload($_POST['preference_edits']);
        $adds = ll_tools_user_study_parse_request_id_collection($edits['add_star_ids'] ?? [], 'word_ids');
        $removes = ll_tools_user_study_parse_request_id_collection($edits['remove_star_ids'] ?? [], 'word_ids');
        if (!$edits || is_wp_error($adds) || is_wp_error($removes) || (isset($edits['fast_transitions']) && !is_bool($edits['fast_transitions']))) {
            return new WP_Error('invalid_preference_edits', __('Invalid request.', 'll-tools-text-domain'), ['status' => 400]);
        }
        if ($adds || $removes) {
            $result = ll_tools_user_study_apply_star_edits_locked($user_id, $adds, $removes);
            if (is_wp_error($result)) $edit_error = $result;
        }
        if (!$edit_error && isset($edits['fast_transitions']) && !ll_tools_user_progress_update_meta_verified(
            $user_id, LL_TOOLS_USER_FAST_TRANSITIONS_META, $edits['fast_transitions'] ? 1 : 0
        )) {
            $edit_error = new WP_Error('preference_save_failed', __('Unable to save changes.', 'll-tools-text-domain'), ['status' => 503]);
        }
    }
    $state = ll_tools_get_user_study_state($user_id);
    if ((int) $state['wordset_id'] !== $wordset_id) {
        $state['wordset_id'] = $wordset_id;
        $state['category_ids'] = [];
    }
    return $state;
}

if (!function_exists('ll_tools_offline_app_parse_state_request')) {
    function ll_tools_offline_app_parse_state_request(int $user_id): array {
        $state_raw = $_POST['state'] ?? null;
        if ($state_raw === null) {
            return ll_tools_get_user_study_state($user_id);
        }

        $state = ll_tools_offline_app_decode_json_payload($state_raw);
        return ll_tools_save_user_study_state(ll_tools_offline_app_normalize_state_payload($state, $user_id), $user_id);
    }
}

if (!function_exists('ll_tools_offline_app_parse_goals_request')) {
    function ll_tools_offline_app_parse_goals_request(int $user_id): array {
        if (!function_exists('ll_tools_get_user_study_goals')) {
            return [];
        }

        $goals_raw = $_POST['goals'] ?? null;
        if ($goals_raw === null) {
            return ll_tools_get_user_study_goals($user_id);
        }

        $goals = ll_tools_offline_app_decode_json_payload($goals_raw);
        if (function_exists('ll_tools_save_user_study_goals')) {
            return ll_tools_save_user_study_goals($goals, $user_id);
        }

        return ll_tools_get_user_study_goals($user_id);
    }
}

if (!function_exists('ll_tools_offline_app_parse_word_ids')) {
    function ll_tools_offline_app_parse_word_ids(): array {
        $raw = $_POST['word_ids'] ?? [];
        return ll_tools_offline_app_sanitize_word_ids($raw);
    }
}

if (!function_exists('ll_tools_offline_app_build_category_progress_snapshots')) {
    function ll_tools_offline_app_build_category_progress_snapshots(int $user_id, array $state): array {
        if (!function_exists('ll_tools_get_user_category_progress')) {
            return [];
        }

        $wordset_id = (int) ($state['wordset_id'] ?? 0);
        $category_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($state['category_ids'] ?? [])), static function (int $id): bool {
            return $id > 0;
        })));
        $category_lookup = array_fill_keys($category_ids, true);
        $raw = ll_tools_get_user_category_progress($user_id);
        if (empty($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $category_id => $entry) {
            $cid = (int) $category_id;
            if ($cid <= 0 || !is_array($entry)) {
                continue;
            }
            if (!empty($category_lookup) && empty($category_lookup[$cid])) {
                continue;
            }
            if ($wordset_id > 0 && !empty($entry['wordset_id']) && (int) $entry['wordset_id'] !== $wordset_id) {
                continue;
            }
            $out[$cid] = $entry;
        }

        return $out;
    }
}

if (!function_exists('ll_tools_offline_app_build_word_progress_snapshots')) {
    function ll_tools_offline_app_build_word_progress_snapshots(int $user_id, array $word_ids): array {
        $rows = ll_tools_get_user_word_progress_rows($user_id, $word_ids);
        if (empty($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $word_id => $row) {
            if (!is_array($row)) {
                continue;
            }

            $out[(int) $word_id] = [
                'total_coverage' => max(0, (int) ($row['total_coverage'] ?? 0)),
                'coverage_learning' => max(0, (int) ($row['coverage_learning'] ?? 0)),
                'coverage_practice' => max(0, (int) ($row['coverage_practice'] ?? 0)),
                'coverage_listening' => max(0, (int) ($row['coverage_listening'] ?? 0)),
                'coverage_gender' => max(0, (int) ($row['coverage_gender'] ?? 0)),
                'coverage_self_check' => max(0, (int) ($row['coverage_self_check'] ?? 0)),
                'correct_clean' => max(0, (int) ($row['correct_clean'] ?? 0)),
                'correct_after_retry' => max(0, (int) ($row['correct_after_retry'] ?? 0)),
                'current_correct_streak' => max(0, (int) ($row['current_correct_streak'] ?? 0)),
                'mastery_unlocked' => !empty($row['mastery_unlocked']),
                'incorrect' => max(0, (int) ($row['incorrect'] ?? 0)),
                'lapse_count' => max(0, (int) ($row['lapse_count'] ?? 0)),
                'stage' => max(0, (int) ($row['stage'] ?? 0)),
                'last_mode' => isset($row['last_mode']) ? (string) $row['last_mode'] : '',
                'last_seen_at' => isset($row['last_seen_at']) ? (string) $row['last_seen_at'] : '',
                'updated_at' => isset($row['updated_at']) ? (string) $row['updated_at'] : '',
                'progress_status' => ll_tools_user_progress_word_status($row),
                'difficulty_score' => ll_tools_user_progress_word_difficulty_score($row),
                'practice_required_recording_types' => ll_tools_get_progress_row_practice_required_recording_types($row),
                'practice_correct_recording_types' => ll_tools_get_progress_row_practice_correct_recording_types($row),
                'gender_progress' => ll_tools_get_progress_row_gender_progress($row),
            ];
        }

        return $out;
    }
}

if (!function_exists('ll_tools_offline_app_build_sync_response')) {
    function ll_tools_offline_app_build_sync_response(int $user_id, array $state, array $stats, array $word_ids, bool $paged_words = false): array {
        $goals = ll_tools_offline_app_parse_goals_request($user_id);
        $categories = function_exists('ll_tools_user_study_categories_for_wordset')
            ? ll_tools_user_study_categories_for_wordset((int) ($state['wordset_id'] ?? 0))
            : [];
        $queue = function_exists('ll_tools_refresh_user_recommendation_queue')
            ? ll_tools_refresh_user_recommendation_queue($user_id, (int) ($state['wordset_id'] ?? 0), (array) ($state['category_ids'] ?? []), $categories, 8)
            : [];
        $recommendation = function_exists('ll_tools_recommendation_queue_pick_next')
            ? ll_tools_recommendation_queue_pick_next($queue)
            : null;
        if (!$recommendation && function_exists('ll_tools_build_next_activity_recommendation')) {
            $recommendation = ll_tools_build_next_activity_recommendation(
                $user_id,
                (int) ($state['wordset_id'] ?? 0),
                (array) ($state['category_ids'] ?? []),
                $categories
            );
        }
        if ($recommendation && function_exists('ll_tools_save_user_last_recommendation_activity')) {
            ll_tools_save_user_last_recommendation_activity($recommendation, $user_id, (int) ($state['wordset_id'] ?? 0));
        }

        $word_rows = $paged_words
            ? ll_tools_with_complete_source_reads(
                static fn() => ll_tools_offline_app_build_word_progress_snapshots($user_id, $word_ids),
                static fn() => null
            )
            : ll_tools_offline_app_build_word_progress_snapshots($user_id, $word_ids);
        return [
            'auth' => [
                'user' => ll_tools_offline_app_build_user_summary($user_id),
            ],
            'stats' => $stats,
            'state' => $state,
            'goals' => $goals,
            'scope_word_ids' => is_array($word_rows) ? array_values(array_map('intval', $word_ids)) : [],
            'progress_words' => $word_rows ?? [],
            'category_progress' => ll_tools_offline_app_build_category_progress_snapshots($user_id, $state),
            'next_activity' => $recommendation,
            'recommendation_queue' => $queue,
            'server_time' => gmdate('c'),
        ];
    }
}

if (!function_exists('ll_tools_offline_app_login_ajax')) {
    function ll_tools_offline_app_login_ajax(): void {
        ll_tools_offline_app_prepare_json_response();

        $request_ip = ll_tools_offline_app_get_client_ip();
        $login_reservation = ll_tools_offline_app_reserve_login_attempt($request_ip);
        if (empty($login_reservation['allowed'])) {
            wp_send_json_error(['message' => ll_tools_offline_app_login_rate_limit_message()], 429);
        }

        $identifier = ll_tools_offline_app_request_string('identifier');
        $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';
        if ($identifier === '' || $password === '') {
            wp_send_json_error(['message' => __('Enter your username or email and password.', 'll-tools-text-domain')], 400);
        }
        if (!ll_tools_login_window_auth_input_within_byte_bounds($identifier, $password)) {
            wp_send_json_error(['message' => __('Invalid login.', 'll-tools-text-domain')], 401);
        }

        $user = wp_authenticate($identifier, $password);
        if (is_wp_error($user) || !($user instanceof WP_User)) {
            wp_send_json_error(['message' => __('Invalid login.', 'll-tools-text-domain')], 401);
        }
        if (!ll_tools_user_study_can_access((int) $user->ID)) {
            wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
        }

        $session = ll_tools_offline_app_create_session((int) $user->ID, [
            'device_id' => ll_tools_offline_app_request_string('device_id'),
            'profile_id' => ll_tools_offline_app_request_string('profile_id'),
        ]);
        if (empty($session['token'])) {
            ll_tools_public_ajax_refund_counter($login_reservation);
            wp_send_json_error(['message' => __('Could not start an offline session right now.', 'll-tools-text-domain')], 503);
        }

        ll_tools_public_ajax_refund_counter($login_reservation);

        wp_send_json_success([
            'auth_token' => (string) ($session['token'] ?? ''),
            'expires_at' => (string) ($session['expires_at'] ?? ''),
            'user' => ll_tools_offline_app_build_user_summary((int) $user->ID),
        ]);
    }
}
add_action('wp_ajax_nopriv_ll_tools_offline_app_login', 'll_tools_offline_app_login_ajax');
add_action('wp_ajax_ll_tools_offline_app_login', 'll_tools_offline_app_login_ajax');

if (!function_exists('ll_tools_offline_app_logout_ajax')) {
    function ll_tools_offline_app_logout_ajax(): void {
        ll_tools_offline_app_prepare_json_response();
        $token = ll_tools_offline_app_request_auth_token();
        $throttle_status = ll_tools_offline_app_reserve_logout_throttle($token);
        if (!empty($throttle_status['limited'])) {
            $retry_after = max(1, (int) ($throttle_status['retry_after'] ?? MINUTE_IN_SECONDS));
            if (!headers_sent()) {
                header('Retry-After: ' . $retry_after);
            }
            wp_send_json_error([
                'message' => __('Sign in required.', 'll-tools-text-domain'),
                'retry_after' => $retry_after,
            ], 429);
        }

        $auth = ll_tools_offline_app_require_authenticated_user(false);
        if (!ll_tools_offline_app_revoke_session(
            (int) ($auth['user_id'] ?? 0),
            (string) ($auth['session_key'] ?? ''),
            (string) (($auth['session'] ?? [])['secret_hash'] ?? '')
        )) {
            wp_send_json_error(['message' => __('Could not end this offline session right now.', 'll-tools-text-domain')], 503);
        }
        ll_tools_offline_app_refund_logout_throttle($throttle_status);
        wp_send_json_success(['logged_out' => true]);
    }
}
add_action('wp_ajax_nopriv_ll_tools_offline_app_logout', 'll_tools_offline_app_logout_ajax');
add_action('wp_ajax_ll_tools_offline_app_logout', 'll_tools_offline_app_logout_ajax');

if (!function_exists('ll_tools_offline_app_sync_ajax')) {
    function ll_tools_offline_app_sync_ajax(bool $word_page = false): void {
        ll_tools_offline_app_prepare_json_response();

        $token = ll_tools_offline_app_request_auth_token();
        if (ll_tools_offline_app_sync_payload_exceeds_limit()) {
            wp_send_json_error([
                'code' => 'payload_too_large',
                'message' => ll_tools_offline_app_sync_rate_limit_message('', 'resource_units'),
            ], 413);
        }

        // Continuations share token, privacy and throttle checks with normal sync.
        // They never process events or update study state and recommendations.
        $events_raw = $word_page ? '[]' : ($_POST['events'] ?? '[]');
        $events = ll_tools_offline_app_decode_json_payload($events_raw);
        if (count($events) > 200) {
            wp_send_json_error([
                'code' => 'payload_too_large',
                'message' => ll_tools_offline_app_sync_rate_limit_message('', 'resource_units'),
            ], 413);
        }

        $requested_word_ids = ll_tools_offline_app_parse_word_ids();
        $page_size = min(1000, ll_tools_offline_app_sync_word_ids_limit());
        if ($word_page) {
            $requested_word_ids = array_slice($requested_word_ids, 0, $page_size);
        } elseif (empty($requested_word_ids)) {
            $requested_word_ids = ll_tools_offline_app_sanitize_word_ids(array_map(static function ($event): int {
                return is_array($event) ? (int) ($event['word_id'] ?? 0) : 0;
            }, $events));
        }

        $throttle_status = ll_tools_offline_app_check_sync_throttle(
            $token,
            ll_tools_offline_app_sync_resource_units($events, $requested_word_ids)
        );
        if (!empty($throttle_status['limited'])) {
            $retry_after = max(0, (int) ($throttle_status['retry_after'] ?? 0));
            if ($retry_after > 0 && !headers_sent()) {
                header('Retry-After: ' . $retry_after);
            }

            wp_send_json_error([
                'code' => 'rate_limited',
                'message' => (string) ($throttle_status['message'] ?? ll_tools_offline_app_sync_rate_limit_message()),
                'scope' => (string) ($throttle_status['scope'] ?? ''),
                'limit_type' => (string) ($throttle_status['limit_type'] ?? ''),
                'retry_after' => $retry_after,
            ], 429);
        }

        $parsed_token = ll_tools_offline_app_parse_auth_token($token);
        if ($parsed_token === []) {
            wp_send_json_error(['message' => __('Sign in required.', 'll-tools-text-domain')], 401);
        }

        $user_id = (int) $parsed_token['user_id'];
        $mutation_lock = ll_tools_offline_app_acquire_user_session_lock($user_id);
        if ($mutation_lock === '') {
            ll_tools_user_progress_send_retryable_failure(
                ll_tools_user_progress_core_engine_failure_stats($events, [
                    'failure_code' => 'progress_mutation_lock_unavailable',
                ])
            );
        }

        $auth_failed = false;
        $access_denied = false;
        $retryable_failure = null;
        $response = null;
        try {
            // Privacy establishes its fence before waiting on this same lock.
            // A request already holding the lock finishes first and is erased;
            // a waiter observes the fence before any token touch or state write.
            if (ll_tools_offline_app_user_data_write_is_fenced($user_id)) {
                $retryable_failure = ll_tools_user_progress_core_engine_failure_stats($events, [
                    'failure_code' => 'progress_privacy_erasure_in_progress',
                ]);
            } else {
                $auth = ll_tools_offline_app_authenticate_token($token, !$word_page, true);
                if (!$auth) {
                    $auth_failed = true;
                } elseif (!ll_tools_user_study_can_access($user_id)) {
                    $access_denied = true;
                } elseif ($word_page) {
                    wp_set_current_user($user_id);
                    $rows = ll_tools_with_complete_source_reads(
                        static fn() => ll_tools_offline_app_build_word_progress_snapshots($user_id, $requested_word_ids),
                        static fn() => null
                    );
                    if (is_array($rows)) {
                        $response = [
                            'word_progress_version' => 1,
                            'scope_word_ids' => $requested_word_ids,
                            'progress_words' => $rows,
                        ];
                    } else {
                        $retryable_failure = ll_tools_user_progress_core_engine_failure_stats([], [
                            'failure_code' => 'progress_readback_unavailable',
                        ]);
                    }
                } else {
                    wp_set_current_user($user_id);

                    // Fail before parse_state_request() can persist user meta.
                    if (!empty($events)) {
                        $schema_status = ll_tools_user_progress_runtime_schema_status();
                        if (empty($schema_status['ready'])) {
                            $retryable_failure = ll_tools_user_progress_core_engine_failure_stats($events, $schema_status);
                        } else {
                            $core_engine_status = ll_tools_user_progress_core_engine_status();
                            if (empty($core_engine_status['ready'])) {
                                $retryable_failure = ll_tools_user_progress_core_engine_failure_stats(
                                    $events,
                                    $core_engine_status
                                );
                            }
                        }
                    }

                    if (!is_array($retryable_failure)) {
                        $scoped = isset($_POST['scope_wordset_id']);
                        $edit_error = null;
                        $state = $scoped
                            ? ll_tools_offline_app_scoped_state($user_id, (int) $_POST['scope_wordset_id'], $edit_error)
                            : ll_tools_offline_app_parse_state_request($user_id);
                        if (is_wp_error($state)) {
                            $response = $state;
                        } else {
                            $stats = ll_tools_process_progress_events_batch_locked($user_id, $events);
                            $paged_words = $page_size > 0 && ($_POST['word_progress_version'] ?? '') === '1';
                            $response = ll_tools_offline_app_build_sync_response(
                                $user_id,
                                $state,
                                $stats,
                                $requested_word_ids,
                                $paged_words
                            );
                            if ($paged_words) {
                                $response['word_progress_page_size'] = $page_size;
                            }
                            if ($scoped && isset($_POST['preference_edits'])) {
                                $response['preference_edits_applied'] = !is_wp_error($edit_error);
                                if (is_wp_error($edit_error)) $response['preference_error'] = $edit_error->get_error_message();
                            }
                        }
                    }
                }
            }
        } finally {
            ll_tools_offline_app_release_user_session_lock($mutation_lock);
        }

        if ($auth_failed) {
            wp_send_json_error(['message' => __('Sign in required.', 'll-tools-text-domain')], 401);
        }
        if ($access_denied) {
            wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
        }
        if (is_array($retryable_failure)) {
            ll_tools_user_progress_send_retryable_failure($retryable_failure);
        }
        if (is_wp_error($response)) {
            wp_send_json_error(['code' => $response->get_error_code(), 'message' => $response->get_error_message()], $response->get_error_data()['status']);
        }
        if (!is_array($response)) {
            wp_send_json_error([
                'message' => __('Sync failed. Your local progress is still saved.', 'll-tools-text-domain'),
            ], 503);
        }

        wp_send_json_success($response);
    }
}
add_action('wp_ajax_nopriv_ll_tools_offline_app_sync', 'll_tools_offline_app_sync_ajax');
add_action('wp_ajax_ll_tools_offline_app_sync', 'll_tools_offline_app_sync_ajax');

function ll_tools_offline_app_word_progress_page_ajax(): void {
    ll_tools_offline_app_sync_ajax(true);
}
add_action('wp_ajax_nopriv_ll_tools_offline_app_word_progress_v1', 'll_tools_offline_app_word_progress_page_ajax');
add_action('wp_ajax_ll_tools_offline_app_word_progress_v1', 'll_tools_offline_app_word_progress_page_ajax');
