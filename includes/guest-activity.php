<?php
if (!defined('WPINC')) { die; }

define('LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION', 'll_guest_activity_enabled');
define('LL_TOOLS_GUEST_ACTIVITY_SCHEMA_OPTION', 'll_tools_guest_activity_schema');
define('LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK', 'll_tools_guest_activity_cleanup');
define('LL_TOOLS_GUEST_ACTIVITY_RETENTION_DAYS', 30);
define('LL_TOOLS_GUEST_ACTIVITY_ACTION', 'll_tools_record_guest_activity');

function ll_tools_guest_activity_enabled(): bool {
    return (bool) apply_filters(
        'll_tools_guest_activity_enabled',
        (bool) get_option(LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION, true)
    );
}

function ll_tools_guest_activity_table(): string {
    global $wpdb;

    return $wpdb->prefix . 'll_tools_guest_activity';
}

function ll_tools_guest_activity_schema_ready(): bool {
    return (string) get_option(LL_TOOLS_GUEST_ACTIVITY_SCHEMA_OPTION, '') === '1';
}

function ll_tools_install_guest_activity_schema(): bool {
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = ll_tools_guest_activity_table();
    dbDelta("CREATE TABLE {$table} (
        activity_date date NOT NULL,
        address_hash binary(32) NOT NULL,
        PRIMARY KEY  (activity_date,address_hash)
    ) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';');

    $columns = array_column((array) $wpdb->get_results("SHOW COLUMNS FROM {$table}", ARRAY_A), 'Type', 'Field');
    $primary_key = (array) $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'PRIMARY'", ARRAY_A);
    $key_columns = array_column($primary_key, 'Column_name', 'Seq_in_index');
    if ($columns !== ['activity_date' => 'date', 'address_hash' => 'binary(32)']
        || $key_columns !== [1 => 'activity_date', 2 => 'address_hash']) {
        return false;
    }

    update_option(LL_TOOLS_GUEST_ACTIVITY_SCHEMA_OPTION, '1', true);
    ll_tools_schedule_guest_activity_cleanup();
    return ll_tools_guest_activity_schema_ready();
}

function ll_tools_maybe_upgrade_guest_activity_schema(): bool {
    return ll_tools_guest_activity_schema_ready() || (ll_tools_guest_activity_enabled()
        && ll_tools_maybe_run_schema_maintenance(
            'guest_activity',
            'll_tools_guest_activity_schema_ready',
            'll_tools_install_guest_activity_schema'
        ));
}

function ll_tools_schedule_guest_activity_cleanup(): void {
    if (ll_tools_guest_activity_schema_ready() && !wp_next_scheduled(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK)) {
        wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK);
    }
}
add_action('init', 'll_tools_schedule_guest_activity_cleanup', 10, 0);

function ll_tools_cleanup_guest_activity(): void {
    global $wpdb;

    if (!ll_tools_guest_activity_schema_ready()) {
        return;
    }

    $cutoff = gmdate('Y-m-d', time() - (LL_TOOLS_GUEST_ACTIVITY_RETENTION_DAYS - 1) * DAY_IN_SECONDS);
    $table = ll_tools_guest_activity_table();
    $batch_size = 5000;
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM {$table} WHERE activity_date < %s ORDER BY activity_date, address_hash LIMIT %d",
        $cutoff,
        $batch_size
    ));
    $continuation = ['continuation'];
    if ($deleted === $batch_size && !wp_next_scheduled(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, $continuation)) {
        wp_schedule_single_event(time() + MINUTE_IN_SECONDS, LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, $continuation);
    }
}
add_action(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, 'll_tools_cleanup_guest_activity', 10, 0);

/** Use the web server's normalized peer address and ignore client forwarding headers. */
function ll_tools_guest_activity_address_hash(): string {
    $address = $_SERVER['REMOTE_ADDR'] ?? '';
    $address = is_string($address) ? trim(wp_unslash($address)) : '';
    if (!filter_var($address, FILTER_VALIDATE_IP)) {
        return '';
    }

    $packed = inet_pton($address);
    if ($packed === false) {
        return '';
    }
    $mapped_ipv4_prefix = str_repeat("\0", 10) . "\xff\xff";
    if (strlen($packed) === 16 && substr($packed, 0, 12) === $mapped_ipv4_prefix) {
        $packed = substr($packed, 12);
    }

    return hash_hmac('sha256', 'll-tools-guest-activity:' . get_current_blog_id() . ':' . bin2hex($packed), wp_salt('auth'));
}

function ll_tools_guest_activity_nonce(): string {
    if (is_user_logged_in() || !ll_tools_guest_activity_enabled()) {
        return '';
    }

    ll_tools_maybe_upgrade_guest_activity_schema();
    return wp_create_nonce(LL_TOOLS_GUEST_ACTIVITY_ACTION);
}

function ll_tools_guest_activity_request_is_same_origin(): bool {
    // The custom header keeps ordinary cross-origin forms from submitting a ping.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
        return false;
    }

    // This browser-controlled header includes origin port checks. WordPress's
    // default allowed-origin calculation drops non-default ports.
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])) {
        return $_SERVER['HTTP_SEC_FETCH_SITE'] === 'same-origin';
    }

    $origin = get_http_origin();
    return !$origin || is_allowed_http_origin($origin);
}

function ll_tools_record_guest_activity_ajax(): void {
    global $wpdb;

    if (is_user_logged_in() || !ll_tools_guest_activity_enabled() || !ll_tools_guest_activity_request_is_same_origin()) {
        wp_send_json_error(null, 403);
    }

    $nonce = $_POST['nonce'] ?? '';
    if (!is_string($nonce) || strlen($nonce) > 32 || !wp_verify_nonce(wp_unslash($nonce), LL_TOOLS_GUEST_ACTIVITY_ACTION)) {
        // Cached public pages may outlive the nonce. The client may retry once
        // with a fresh public nonce from this same-origin response.
        wp_send_json_error(['nonce' => wp_create_nonce(LL_TOOLS_GUEST_ACTIVITY_ACTION)], 403);
    }

    $address_hash = ll_tools_guest_activity_address_hash();
    if ($address_hash === '') {
        wp_send_json_success();
    }
    if (!ll_tools_maybe_upgrade_guest_activity_schema()) {
        wp_send_json_error(null, 503);
    }

    $now = time();
    $table = ll_tools_guest_activity_table();
    // Cap address-day submissions per site. Repeated submissions still
    // collapse to one row under the primary key.
    $admission = ll_tools_public_ajax_reserve_counter('ll_guest_activity_site_', 'guest-activity', 20000, DAY_IN_SECONDS, 1, $now);
    if (!$admission['allowed']) {
        if ($admission['count'] < $admission['limit']) {
            wp_send_json_error(null, 503);
        }
        if (!headers_sent()) {
            header('Retry-After: ' . $admission['retry_after']);
        }
        wp_send_json_error(null, 429);
    }

    $previous_suppression = $wpdb->suppress_errors(true);
    try {
        $recorded = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (activity_date, address_hash) VALUES (%s, UNHEX(%s))
             ON DUPLICATE KEY UPDATE activity_date = activity_date",
            gmdate('Y-m-d', $now),
            $address_hash
        ));
    } finally {
        $wpdb->suppress_errors($previous_suppression);
    }
    if ($recorded === false) {
        wp_send_json_error(null, 503);
    }

    wp_send_json_success();
}
add_action('wp_ajax_nopriv_' . LL_TOOLS_GUEST_ACTIVITY_ACTION, 'll_tools_record_guest_activity_ajax');

/** @return array{enabled:bool,unique_addresses:int,daily:array}|WP_Error */
function ll_tools_get_guest_activity_report(int $days) {
    global $wpdb;

    $report = [
        'enabled' => ll_tools_guest_activity_enabled(),
        'unique_addresses' => 0,
        'daily' => [],
    ];
    if (!$report['enabled']) {
        return $report;
    }
    if (!ll_tools_maybe_upgrade_guest_activity_schema()) {
        return new WP_Error('ll_tools_guest_activity_unavailable');
    }

    $days = max(1, min(LL_TOOLS_GUEST_ACTIVITY_RETENTION_DAYS, $days));
    $now = time();
    $start = gmdate('Y-m-d', $now - ($days - 1) * DAY_IN_SECONDS);
    $today = gmdate('Y-m-d', $now);
    $table = ll_tools_guest_activity_table();
    $previous_suppression = $wpdb->suppress_errors(true);
    try {
        // Rollup computes daily and cross-day distinct counts in one snapshot.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT activity_date, COUNT(DISTINCT address_hash) AS addresses
             FROM {$table}
             WHERE activity_date BETWEEN %s AND %s
             GROUP BY activity_date WITH ROLLUP",
            $start,
            $today
        ), ARRAY_A);
    } finally {
        $wpdb->suppress_errors($previous_suppression);
    }
    if (!is_array($rows) || $wpdb->last_error !== '') {
        return new WP_Error('ll_tools_guest_activity_unavailable');
    }

    $daily_counts = [];
    foreach ($rows as $row) {
        if ($row['activity_date'] === null) {
            $report['unique_addresses'] = (int) $row['addresses'];
        } else {
            $daily_counts[$row['activity_date']] = (int) $row['addresses'];
        }
    }
    for ($offset = 0; $offset < $days; $offset++) {
        $date = gmdate('Y-m-d', $now - $offset * DAY_IN_SECONDS);
        $report['daily'][] = ['date' => $date, 'addresses' => $daily_counts[$date] ?? 0];
    }

    return $report;
}
