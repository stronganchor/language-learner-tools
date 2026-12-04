<?php
if (!defined('WPINC')) { die; }

define('LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION', 'll_guest_activity_enabled');
define('LL_TOOLS_GUEST_ACTIVITY_SCHEMA_OPTION', 'll_tools_guest_activity_schema');
define('LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK', 'll_tools_guest_activity_cleanup');
define('LL_TOOLS_GUEST_ACTIVITY_RETENTION_DAYS', 30);
define('LL_TOOLS_GUEST_ACTIVITY_ACTION', 'll_tools_record_guest_activity');
define('LL_TOOLS_GUEST_ACTIVITY_DAILY_LIMIT', 20000);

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

function ll_tools_cleanup_guest_activity(string $mode = '', int $retry = 0): void {
    global $wpdb;

    if (!ll_tools_guest_activity_schema_ready()) {
        return;
    }

    $cutoff = gmdate('Y-m-d', time() - (LL_TOOLS_GUEST_ACTIVITY_RETENTION_DAYS - 1) * DAY_IN_SECONDS);
    $table = ll_tools_guest_activity_table();
    $batch_size = 5000;
    $previous_suppression = $wpdb->suppress_errors(true);
    try {
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE activity_date < %s ORDER BY activity_date, address_hash LIMIT %d",
            $cutoff,
            $batch_size
        ));
        $failed = $deleted === false || $wpdb->last_error !== '';
    } finally {
        $wpdb->suppress_errors($previous_suppression);
    }

    if ($failed) {
        $attempt = $mode === 'retry' ? $retry : 0;
        $retry_minutes = [5, 15, 30];
        if (isset($retry_minutes[$attempt])) {
            ll_tools_schedule_guest_activity_cleanup_batch($retry_minutes[$attempt], ['retry', $attempt + 1]);
        }
    } elseif ($deleted === $batch_size) {
        ll_tools_schedule_guest_activity_cleanup_batch(1, ['continuation']);
    }
}
add_action(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, 'll_tools_cleanup_guest_activity', 10, 2);

function ll_tools_schedule_guest_activity_cleanup_batch(int $delay_minutes, array $args): void {
    if (!wp_next_scheduled(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, $args)) {
        wp_schedule_single_event(time() + $delay_minutes * MINUTE_IN_SECONDS, LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, $args);
    }
}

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

function ll_tools_guest_activity_nonce(bool $prepare_schema = true): string {
    if (is_user_logged_in() || !ll_tools_guest_activity_enabled()) {
        return '';
    }

    if ($prepare_schema) {
        ll_tools_maybe_upgrade_guest_activity_schema();
    }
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

/** An indexed point read distinguishes an existing address-day from an unavailable table. */
function ll_tools_guest_activity_address_recorded(string $date, string $address_hash): ?bool {
    global $wpdb;

    $table = ll_tools_guest_activity_table();
    $recorded = $wpdb->get_var($wpdb->prepare(
        "SELECT 1 FROM {$table} WHERE activity_date = %s AND address_hash = UNHEX(%s)",
        $date,
        $address_hash
    ));
    return $wpdb->last_error === '' ? $recorded !== null : null;
}

function ll_tools_guest_activity_budget_status(int $now): array {
    return ll_tools_public_ajax_counter_status(
        'll_guest_activity_site_', 'guest-activity', LL_TOOLS_GUEST_ACTIVITY_DAILY_LIMIT, DAY_IN_SECONDS, 1, $now
    );
}

/** @return array{status:int,retry_after?:int} */
function ll_tools_guest_activity_record_address(string $address_hash, int $now): array {
    global $wpdb;

    $date = gmdate('Y-m-d', $now);
    $table = ll_tools_guest_activity_table();
    $previous_suppression = $wpdb->suppress_errors(true);
    try {
        $recorded = ll_tools_guest_activity_address_recorded($date, $address_hash);
        if ($recorded !== false) {
            return ['status' => $recorded ? 200 : 503];
        }

        // Once the site is capped, an advisory read keeps later misses away
        // from the shared write counter. The atomic reservation below still
        // owns admission when this read is absent or stale.
        $budget = ll_tools_guest_activity_budget_status($now);
        if (!$budget['allowed']) {
            return ['status' => 429, 'retry_after' => $budget['retry_after']];
        }

        // Serialize only requests for the same unseen address-day. The lock
        // does not create a database row per request and never waits.
        $lock = 'll_guest_' . substr(hash('sha256', DB_NAME . '|' . $table . '|' . $date . '|' . $address_hash), 0, 48);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== '1') {
            return ['status' => 503];
        }

        try {
            $recorded = ll_tools_guest_activity_address_recorded($date, $address_hash);
            if ($recorded !== false) {
                return ['status' => $recorded ? 200 : 503];
            }

            $admission = ll_tools_public_ajax_reserve_counter(
                'll_guest_activity_site_',
                'guest-activity',
                LL_TOOLS_GUEST_ACTIVITY_DAILY_LIMIT,
                DAY_IN_SECONDS,
                1,
                $now
            );
            if (!$admission['allowed']) {
                return $admission['count'] >= $admission['limit']
                    ? ['status' => 429, 'retry_after' => $admission['retry_after']]
                    : ['status' => 503];
            }

            $inserted = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$table} (activity_date, address_hash)
                 SELECT %s, UNHEX(%s) FROM DUAL WHERE IS_USED_LOCK(%s) = CONNECTION_ID()",
                $date,
                $address_hash,
                $lock
            ));
            if ($inserted === 1 && $wpdb->last_error === '') {
                return ['status' => 200];
            }

            // A dropped connection can replay a write without its lock.
            // Refund only when the write was skipped or the address-day is
            // confirmed absent. An uncertain write keeps its reservation.
            $recorded = ll_tools_guest_activity_address_recorded($date, $address_hash);
            if ($inserted === 0 || $recorded === false) {
                ll_tools_public_ajax_refund_counter($admission);
            }
            return ['status' => $recorded ? 200 : 503];
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    } finally {
        $wpdb->suppress_errors($previous_suppression);
    }
}

function ll_tools_record_guest_activity_ajax(): void {
    if (is_user_logged_in() || !ll_tools_guest_activity_request_is_same_origin()) {
        wp_send_json_error(null, 403);
    }
    if (!ll_tools_guest_activity_enabled()) {
        wp_send_json_error(['code' => 'guest_activity_disabled'], 403);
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

    $result = ll_tools_guest_activity_record_address($address_hash, time());
    if ($result['status'] === 200) {
        wp_send_json_success();
    }
    if ($result['status'] === 429) {
        if (!headers_sent()) {
            header('Retry-After: ' . $result['retry_after']);
        }
        wp_send_json_error(['code' => 'guest_activity_rate_limited'], 429);
    }
    wp_send_json_error(null, 503);
}
add_action('wp_ajax_nopriv_' . LL_TOOLS_GUEST_ACTIVITY_ACTION, 'll_tools_record_guest_activity_ajax');

/** @return array{enabled:bool,unique_addresses:int,daily:array,limited:bool}|WP_Error */
function ll_tools_get_guest_activity_report(int $days) {
    global $wpdb;

    $report = [
        'enabled' => ll_tools_guest_activity_enabled(),
        'unique_addresses' => 0,
        'daily' => [],
        'limited' => false,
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
            if ((int) $row['addresses'] >= LL_TOOLS_GUEST_ACTIVITY_DAILY_LIMIT) {
                $report['limited'] = true;
            }
        }
    }
    if (!$report['limited']) {
        $budget = ll_tools_guest_activity_budget_status($now);
        $report['limited'] = !$budget['allowed'];
    }
    for ($offset = 0; $offset < $days; $offset++) {
        $date = gmdate('Y-m-d', $now - $offset * DAY_IN_SECONDS);
        $report['daily'][] = ['date' => $date, 'addresses' => $daily_counts[$date] ?? 0];
    }

    return $report;
}
