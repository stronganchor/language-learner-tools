<?php
if (!defined('WPINC')) { die; }

/**
 * Verify one SHOW COLUMNS row against a bounded schema contract.
 *
 * @param array<string,mixed>  $column
 * @param array<string,string> $contract
 */
function ll_tools_user_progress_column_matches_contract(array $column, array $contract): bool {
    $type_pattern = (string) ($contract['type'] ?? '');
    if ($type_pattern !== '' && preg_match($type_pattern, strtolower(trim((string) ($column['Type'] ?? '')))) !== 1) {
        return false;
    }

    $nullable = strtoupper(trim((string) ($column['Null'] ?? '')));
    if (isset($contract['null']) && $nullable !== strtoupper((string) $contract['null'])) {
        return false;
    }

    $required_extra = trim((string) ($contract['extra_contains'] ?? ''));
    if ($required_extra !== '' && stripos((string) ($column['Extra'] ?? ''), $required_extra) === false) {
        return false;
    }

    return true;
}

/**
 * Verify both progress tables and the columns/indexes required by schema 1.3.3.
 */
function ll_tools_user_progress_schema_is_ready(): bool {
    global $wpdb;

    $tables = ll_tools_user_progress_table_names();
    $contracts = [
        'words' => [
            'columns' => [
                'user_id',
                'word_id',
                'category_id',
                'wordset_id',
                'first_seen_at',
                'last_seen_at',
                'last_mode',
                'total_coverage',
                'coverage_learning',
                'coverage_practice',
                'coverage_listening',
                'coverage_gender',
                'coverage_self_check',
                'gender_level',
                'gender_seen_total',
                'gender_last_seen_at',
                'gender_state_json',
                'practice_required_recording_types',
                'practice_correct_recording_types',
                'correct_clean',
                'correct_after_retry',
                'current_correct_streak',
                'mastery_unlocked',
                'incorrect',
                'lapse_count',
                'stage',
                'due_at',
                'updated_at',
            ],
            'column_contracts' => [
                'user_id' => ['type' => '~^bigint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'word_id' => ['type' => '~^bigint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'category_id' => ['type' => '~^bigint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'wordset_id' => ['type' => '~^bigint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'first_seen_at' => ['type' => '~^datetime$~', 'null' => 'NO'],
                'last_seen_at' => ['type' => '~^datetime$~', 'null' => 'NO'],
                'last_mode' => ['type' => '~^varchar\(32\)$~', 'null' => 'NO'],
                'total_coverage' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'coverage_learning' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'coverage_practice' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'coverage_listening' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'coverage_gender' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'coverage_self_check' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'gender_level' => ['type' => '~^smallint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'gender_seen_total' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'gender_last_seen_at' => ['type' => '~^datetime$~', 'null' => 'YES'],
                'gender_state_json' => ['type' => '~^longtext$~', 'null' => 'YES'],
                'practice_required_recording_types' => ['type' => '~^longtext$~', 'null' => 'YES'],
                'practice_correct_recording_types' => ['type' => '~^longtext$~', 'null' => 'YES'],
                'correct_clean' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'correct_after_retry' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'current_correct_streak' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'mastery_unlocked' => ['type' => '~^tinyint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'incorrect' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'lapse_count' => ['type' => '~^int(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'stage' => ['type' => '~^smallint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'due_at' => ['type' => '~^datetime$~', 'null' => 'YES'],
                'updated_at' => ['type' => '~^datetime$~', 'null' => 'NO'],
            ],
            'indexes' => [
                'PRIMARY' => ['columns' => ['user_id', 'word_id'], 'non_unique' => 0],
                'idx_user_due' => ['columns' => ['user_id', 'due_at'], 'non_unique' => 1],
                'idx_user_category' => ['columns' => ['user_id', 'category_id'], 'non_unique' => 1],
                'idx_user_wordset' => ['columns' => ['user_id', 'wordset_id'], 'non_unique' => 1],
                'idx_wordset_user' => ['columns' => ['wordset_id', 'user_id'], 'non_unique' => 1],
                'idx_word' => ['columns' => ['word_id'], 'non_unique' => 1],
            ],
        ],
        'events' => [
            'columns' => [
                'id',
                'user_id',
                'event_uuid',
                'event_type',
                'mode',
                'word_id',
                'category_id',
                'wordset_id',
                'is_correct',
                'had_wrong_before',
                'payload_json',
                'created_at',
            ],
            'column_contracts' => [
                'id' => [
                    'type' => '~^bigint(?:\(\d+\))? unsigned$~',
                    'null' => 'NO',
                    'extra_contains' => 'auto_increment',
                ],
                'user_id' => ['type' => '~^bigint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'event_uuid' => ['type' => '~^varchar\(64\)$~', 'null' => 'NO'],
                'event_type' => ['type' => '~^varchar\(40\)$~', 'null' => 'NO'],
                'mode' => ['type' => '~^varchar\(32\)$~', 'null' => 'NO'],
                'word_id' => ['type' => '~^bigint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'category_id' => ['type' => '~^bigint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'wordset_id' => ['type' => '~^bigint(?:\(\d+\))? unsigned$~', 'null' => 'NO'],
                'is_correct' => ['type' => '~^tinyint(?:\(\d+\))?$~', 'null' => 'YES'],
                'had_wrong_before' => ['type' => '~^tinyint(?:\(\d+\))?$~', 'null' => 'NO'],
                'payload_json' => ['type' => '~^longtext$~', 'null' => 'YES'],
                'created_at' => ['type' => '~^datetime$~', 'null' => 'NO'],
            ],
            'indexes' => [
                'PRIMARY' => ['columns' => ['id'], 'non_unique' => 0],
                'uniq_event_uuid' => ['columns' => ['event_uuid'], 'non_unique' => 0],
                'idx_user_created' => ['columns' => ['user_id', 'created_at'], 'non_unique' => 1],
                'idx_user_word' => ['columns' => ['user_id', 'word_id'], 'non_unique' => 1],
                'idx_user_category' => ['columns' => ['user_id', 'category_id'], 'non_unique' => 1],
                'idx_user_wordset_created' => ['columns' => ['user_id', 'wordset_id', 'created_at'], 'non_unique' => 1],
                'idx_wordset_user' => ['columns' => ['wordset_id', 'user_id'], 'non_unique' => 1],
                'idx_user_category_created' => ['columns' => ['user_id', 'category_id', 'created_at'], 'non_unique' => 1],
            ],
        ],
    ];

    foreach ($contracts as $table_key => $contract) {
        $table = (string) ($tables[$table_key] ?? '');
        if ($table === '') {
            return false;
        }

        $wpdb->last_error = '';
        $found_table = (string) $wpdb->get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))
        );
        if ($found_table !== $table || (string) $wpdb->last_error !== '') {
            return false;
        }

        $wpdb->last_error = '';
        $table_status = $wpdb->get_row(
            $wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)),
            ARRAY_A
        );
        if (
            !is_array($table_status)
            || strcasecmp((string) ($table_status['Engine'] ?? ''), 'InnoDB') !== 0
            || (string) $wpdb->last_error !== ''
        ) {
            return false;
        }

        $wpdb->last_error = '';
        $column_rows = $wpdb->get_results("SHOW COLUMNS FROM {$table}", ARRAY_A);
        if (!is_array($column_rows) || (string) $wpdb->last_error !== '') {
            return false;
        }
        $columns = [];
        foreach ($column_rows as $column_row) {
            $column_name = (string) ($column_row['Field'] ?? '');
            if ($column_name !== '') {
                $columns[$column_name] = $column_row;
            }
        }
        foreach ($contract['columns'] as $column_name) {
            if (!isset($columns[$column_name])) {
                return false;
            }
        }
        foreach ((array) ($contract['column_contracts'] ?? []) as $column_name => $column_contract) {
            if (
                !isset($columns[$column_name])
                || !is_array($column_contract)
                || !ll_tools_user_progress_column_matches_contract($columns[$column_name], $column_contract)
            ) {
                return false;
            }
        }

        $wpdb->last_error = '';
        $index_rows = $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A);
        if (!is_array($index_rows) || (string) $wpdb->last_error !== '') {
            return false;
        }
        $indexes = [];
        $index_uniqueness = [];
        $index_sub_parts = [];
        foreach ($index_rows as $index_row) {
            $key_name = (string) ($index_row['Key_name'] ?? '');
            $column_name = (string) ($index_row['Column_name'] ?? '');
            if ($key_name === '' || $column_name === '') {
                continue;
            }
            $sequence = max(1, (int) ($index_row['Seq_in_index'] ?? 1));
            $indexes[$key_name][$sequence] = $column_name;
            $index_uniqueness[$key_name] = (int) ($index_row['Non_unique'] ?? 1);
            $index_sub_parts[$key_name][$sequence] = isset($index_row['Sub_part'])
                ? (int) $index_row['Sub_part']
                : null;
        }
        foreach ($indexes as &$index_columns) {
            ksort($index_columns, SORT_NUMERIC);
            $index_columns = array_values($index_columns);
        }
        unset($index_columns);
        foreach ($index_sub_parts as &$sub_parts) {
            ksort($sub_parts, SORT_NUMERIC);
            $sub_parts = array_values($sub_parts);
        }
        unset($sub_parts);

        foreach ($contract['indexes'] as $index_name => $index_contract) {
            $expected_sub_parts = array_key_exists('sub_parts', $index_contract)
                ? (array) $index_contract['sub_parts']
                : array_fill(0, count($index_contract['columns']), null);
            if (
                ($indexes[$index_name] ?? []) !== $index_contract['columns']
                || (int) ($index_uniqueness[$index_name] ?? -1) !== $index_contract['non_unique']
                || ($index_sub_parts[$index_name] ?? []) !== $expected_sub_parts
            ) {
                return false;
            }
        }
    }

    return true;
}

/**
 * Tie the durable core-table engine marker to the database and schema contract.
 */
function ll_tools_user_progress_core_engine_signature(): string {
    global $wpdb;
    $progress_tables = ll_tools_user_progress_table_names();

    return hash('sha256', implode('|', [
        LL_TOOLS_USER_PROGRESS_CORE_ENGINE_CHECK_VERSION,
        LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION,
        defined('DB_NAME') ? (string) DB_NAME : '',
        (string) $wpdb->users,
        (string) $wpdb->usermeta,
        (string) $progress_tables['words'],
        (string) $progress_tables['events'],
    ]));
}

/**
 * Verify that every table mutated by progress ingestion is transactional.
 *
 * A healthy result is cached briefly so normal sync requests only read one
 * non-autoloaded option while engine drift is discovered promptly. Failures
 * are retried sooner, but never trigger an automatic conversion of WordPress
 * core tables.
 *
 * @return array{signature:string,ready:bool,checked_at:int,engines:array<string,string>,failure_code:string,details:array<int,string>}
 */
function ll_tools_user_progress_core_engine_status(bool $force = false): array {
    global $wpdb;

    $signature = ll_tools_user_progress_core_engine_signature();
    $cached = get_option(LL_TOOLS_USER_PROGRESS_CORE_ENGINE_OPTION, null);
    if (!$force && is_array($cached) && hash_equals((string) ($cached['signature'] ?? ''), $signature)) {
        $cached_ready = !empty($cached['ready']);
        $default_ttl = $cached_ready ? 15 * MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS;
        $ttl = (int) apply_filters(
            'll_tools_user_progress_core_engine_cache_ttl',
            $default_ttl,
            $cached_ready,
            $cached
        );
        $checked_at = max(0, (int) ($cached['checked_at'] ?? 0));
        if ($checked_at > 0 && $checked_at + max(60, $ttl) > time()) {
            return $cached;
        }
    }

    $progress_tables = ll_tools_user_progress_table_names();
    $transaction_tables = [
        'users' => (string) $wpdb->users,
        'usermeta' => (string) $wpdb->usermeta,
        'progress_words' => (string) $progress_tables['words'],
        'progress_events' => (string) $progress_tables['events'],
    ];
    $engines = [];
    $details = [];
    foreach ($transaction_tables as $table_key => $table) {
        $wpdb->last_error = '';
        $table_status = $wpdb->get_row(
            $wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)),
            ARRAY_A
        );
        $query_error = (string) $wpdb->last_error;
        $engine = is_array($table_status) ? trim((string) ($table_status['Engine'] ?? '')) : '';
        $engine = trim((string) apply_filters(
            'll_tools_user_progress_core_table_engine',
            $engine,
            $table_key,
            $table,
            $table_status,
            $query_error
        ));
        $engines[$table_key] = $engine;

        if ($query_error !== '') {
            $details[] = $table . ': ' . $query_error;
        } elseif (!is_array($table_status) || $engine === '') {
            $details[] = $table . ': engine metadata unavailable';
        } elseif (strcasecmp($engine, 'InnoDB') !== 0) {
            $details[] = $table . ': ' . $engine;
        }
    }

    $status = [
        'signature' => $signature,
        'ready' => $details === [],
        'checked_at' => time(),
        'engines' => $engines,
        'failure_code' => $details === [] ? '' : 'progress_transactional_engine_unavailable',
        'details' => $details,
    ];
    update_option(LL_TOOLS_USER_PROGRESS_CORE_ENGINE_OPTION, $status, false);

    if (!$status['ready']) {
        $message = 'Language Learner Tools paused progress sync because the WordPress user/progress '
            . 'transactional-engine check failed. Core tables were not modified. Details: '
            . implode('; ', $details);
        do_action('ll_tools_user_progress_core_engine_diagnostic', $message, $status);
        if ((bool) apply_filters('ll_tools_user_progress_log_core_engine_diagnostic', true, $message, $status)) {
            error_log($message);
        }
    }

    return $status;
}

/**
 * Show the cached fail-closed reason to administrators without issuing SHOWs.
 */
function ll_tools_user_progress_core_engine_admin_notice(): void {
    if (!current_user_can('manage_options')) {
        return;
    }

    $status = get_option(LL_TOOLS_USER_PROGRESS_CORE_ENGINE_OPTION, null);
    if (
        !is_array($status)
        || !empty($status['ready'])
        || !hash_equals((string) ($status['signature'] ?? ''), ll_tools_user_progress_core_engine_signature())
    ) {
        return;
    }

    $details = array_filter(array_map('strval', (array) ($status['details'] ?? [])));
    $detail_text = $details === [] ? '' : ' ' . implode('; ', $details) . '.';
    echo '<div class="notice notice-error"><p>'
        . esc_html__(
            'Language Learner Tools has paused learner progress sync because the WordPress user tables and plugin progress tables could not all be verified as InnoDB. Ask the database administrator to inspect the listed table engines; the plugin will not convert the core users or usermeta tables automatically.',
            'll-tools-text-domain'
        )
        . esc_html($detail_text)
        . '</p></div>';
}
add_action('admin_notices', 'll_tools_user_progress_core_engine_admin_notice');

/**
 * Repair column attributes that dbDelta does not reliably restore in place.
 */
function ll_tools_user_progress_repair_critical_event_columns(string $events_table): bool {
    global $wpdb;

    $wpdb->last_error = '';
    $column_rows = $wpdb->get_results("SHOW COLUMNS FROM {$events_table}", ARRAY_A);
    if (!is_array($column_rows) || (string) $wpdb->last_error !== '') {
        return false;
    }

    $columns = [];
    foreach ($column_rows as $column_row) {
        $column_name = (string) ($column_row['Field'] ?? '');
        if ($column_name !== '') {
            $columns[$column_name] = $column_row;
        }
    }

    $repairs = [];
    if (
        !isset($columns['id'])
        || !ll_tools_user_progress_column_matches_contract($columns['id'], [
            'type' => '~^bigint(?:\(\d+\))? unsigned$~',
            'null' => 'NO',
            'extra_contains' => 'auto_increment',
        ])
    ) {
        $repairs[] = 'MODIFY id bigint(20) unsigned NOT NULL AUTO_INCREMENT';
    }
    if (
        !isset($columns['event_uuid'])
        || !ll_tools_user_progress_column_matches_contract($columns['event_uuid'], [
            'type' => '~^varchar\(64\)$~',
            'null' => 'NO',
        ])
    ) {
        $repairs[] = 'MODIFY event_uuid varchar(64) NOT NULL';
    }

    if ($repairs === []) {
        return true;
    }

    $wpdb->last_error = '';
    $repaired = $wpdb->query("ALTER TABLE {$events_table} " . implode(', ', $repairs));
    return $repaired !== false && (string) $wpdb->last_error === '';
}

/**
 * Restore the full-width idempotency key when dbDelta sees a same-name prefix index.
 */
function ll_tools_user_progress_repair_critical_event_indexes(string $events_table): bool {
    global $wpdb;

    $wpdb->last_error = '';
    $index_rows = $wpdb->get_results("SHOW INDEX FROM {$events_table}", ARRAY_A);
    if (!is_array($index_rows) || (string) $wpdb->last_error !== '') {
        return false;
    }

    $event_uuid_rows = [];
    foreach ($index_rows as $index_row) {
        if ((string) ($index_row['Key_name'] ?? '') === 'uniq_event_uuid') {
            $event_uuid_rows[] = $index_row;
        }
    }
    usort($event_uuid_rows, static function (array $left, array $right): int {
        return (int) ($left['Seq_in_index'] ?? 0) <=> (int) ($right['Seq_in_index'] ?? 0);
    });

    $ready = count($event_uuid_rows) === 1
        && (string) ($event_uuid_rows[0]['Column_name'] ?? '') === 'event_uuid'
        && (int) ($event_uuid_rows[0]['Non_unique'] ?? 1) === 0
        && !isset($event_uuid_rows[0]['Sub_part']);
    if ($ready) {
        return true;
    }

    $clauses = [];
    if ($event_uuid_rows !== []) {
        $clauses[] = 'DROP INDEX uniq_event_uuid';
    }
    $clauses[] = 'ADD UNIQUE KEY uniq_event_uuid (event_uuid)';

    $wpdb->last_error = '';
    $repaired = $wpdb->query("ALTER TABLE {$events_table} " . implode(', ', $clauses));
    return $repaired !== false && (string) $wpdb->last_error === '';
}

function ll_tools_install_user_progress_schema(): bool {
    global $wpdb;
    $tables = ll_tools_user_progress_table_names();
    $words_table = $tables['words'];
    $events_table = $tables['events'];
    $previous_schema_version = (string) get_option(LL_TOOLS_USER_PROGRESS_VERSION_OPTION, '');

    // Invalidate the runtime contract before any repair starts. Concurrent
    // event writers must wait until the complete schema has been read back and
    // the verified marker is published again below.
    delete_option(LL_TOOLS_USER_PROGRESS_VERIFIED_VERSION_OPTION);

    $charset_collate = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql_words = "CREATE TABLE {$words_table} (
        user_id bigint(20) unsigned NOT NULL,
        word_id bigint(20) unsigned NOT NULL,
        category_id bigint(20) unsigned NOT NULL DEFAULT 0,
        wordset_id bigint(20) unsigned NOT NULL DEFAULT 0,
        first_seen_at datetime NOT NULL,
        last_seen_at datetime NOT NULL,
        last_mode varchar(32) NOT NULL DEFAULT '',
        total_coverage int(10) unsigned NOT NULL DEFAULT 0,
        coverage_learning int(10) unsigned NOT NULL DEFAULT 0,
        coverage_practice int(10) unsigned NOT NULL DEFAULT 0,
        coverage_listening int(10) unsigned NOT NULL DEFAULT 0,
        coverage_gender int(10) unsigned NOT NULL DEFAULT 0,
        coverage_self_check int(10) unsigned NOT NULL DEFAULT 0,
        gender_level smallint(5) unsigned NOT NULL DEFAULT 0,
        gender_seen_total int(10) unsigned NOT NULL DEFAULT 0,
        gender_last_seen_at datetime NULL DEFAULT NULL,
        gender_state_json longtext NULL,
        practice_required_recording_types longtext NULL,
        practice_correct_recording_types longtext NULL,
        correct_clean int(10) unsigned NOT NULL DEFAULT 0,
        correct_after_retry int(10) unsigned NOT NULL DEFAULT 0,
        current_correct_streak int(10) unsigned NOT NULL DEFAULT 0,
        mastery_unlocked tinyint(1) unsigned NOT NULL DEFAULT 0,
        incorrect int(10) unsigned NOT NULL DEFAULT 0,
        lapse_count int(10) unsigned NOT NULL DEFAULT 0,
        stage smallint(5) unsigned NOT NULL DEFAULT 0,
        due_at datetime NULL DEFAULT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (user_id, word_id),
        KEY idx_user_due (user_id, due_at),
        KEY idx_user_category (user_id, category_id),
        KEY idx_user_wordset (user_id, wordset_id),
        KEY idx_wordset_user (wordset_id, user_id),
        KEY idx_word (word_id)
    ) ENGINE=InnoDB {$charset_collate};";

    $sql_events = "CREATE TABLE {$events_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        event_uuid varchar(64) NOT NULL,
        event_type varchar(40) NOT NULL,
        mode varchar(32) NOT NULL DEFAULT '',
        word_id bigint(20) unsigned NOT NULL DEFAULT 0,
        category_id bigint(20) unsigned NOT NULL DEFAULT 0,
        wordset_id bigint(20) unsigned NOT NULL DEFAULT 0,
        is_correct tinyint(1) NULL DEFAULT NULL,
        had_wrong_before tinyint(1) NOT NULL DEFAULT 0,
        payload_json longtext NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY uniq_event_uuid (event_uuid),
        KEY idx_user_created (user_id, created_at),
        KEY idx_user_word (user_id, word_id),
        KEY idx_user_category (user_id, category_id),
        KEY idx_user_wordset_created (user_id, wordset_id, created_at),
        KEY idx_wordset_user (wordset_id, user_id),
        KEY idx_user_category_created (user_id, category_id, created_at)
    ) ENGINE=InnoDB {$charset_collate};";

    dbDelta($sql_words);
    dbDelta($sql_events);
    ll_tools_user_progress_repair_critical_event_columns($events_table);
    ll_tools_user_progress_repair_critical_event_indexes($events_table);
    foreach ([$words_table, $events_table] as $table) {
        $wpdb->last_error = '';
        $table_status = $wpdb->get_row(
            $wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)),
            ARRAY_A
        );
        if (
            is_array($table_status)
            && strcasecmp((string) ($table_status['Engine'] ?? ''), 'InnoDB') !== 0
        ) {
            $wpdb->query("ALTER TABLE {$table} ENGINE=InnoDB");
        }
    }
    $ready = ll_tools_user_progress_schema_is_ready();
    $ready = (bool) apply_filters('ll_tools_user_progress_schema_exists_after_install', $ready, $tables);
    if (!$ready) {
        delete_option(LL_TOOLS_USER_PROGRESS_VERSION_OPTION);
        delete_option(LL_TOOLS_USER_PROGRESS_VERIFIED_VERSION_OPTION);
        set_transient(LL_TOOLS_USER_PROGRESS_SCHEMA_RETRY_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS);
        return false;
    }

    update_option(LL_TOOLS_USER_PROGRESS_VERSION_OPTION, LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION, false);
    update_option(LL_TOOLS_USER_PROGRESS_VERIFIED_VERSION_OPTION, LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION, false);
    if ($previous_schema_version !== LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION) {
        delete_option(LL_TOOLS_USER_PROGRESS_CORE_ENGINE_OPTION);
    }
    delete_transient(LL_TOOLS_USER_PROGRESS_SCHEMA_RETRY_TRANSIENT);

    return true;
}

function ll_tools_maybe_upgrade_user_progress_schema(): bool {
    $is_current = static function (): bool {
        $installed = (string) get_option(LL_TOOLS_USER_PROGRESS_VERSION_OPTION, '');
        $verified = (string) get_option(LL_TOOLS_USER_PROGRESS_VERIFIED_VERSION_OPTION, '');
        return $installed === LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION
            && $verified === LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION;
    };
    if ($is_current()) {
        return true;
    }
    if (get_transient(LL_TOOLS_USER_PROGRESS_SCHEMA_RETRY_TRANSIENT)) {
        ll_tools_schedule_schema_maintenance('user_progress', 5 * MINUTE_IN_SECONDS);
        return false;
    }

    return ll_tools_maybe_run_schema_maintenance(
        'user_progress',
        $is_current,
        'll_tools_install_user_progress_schema'
    );
}
add_action('init', 'll_tools_maybe_upgrade_user_progress_schema', 12);

/**
 * Read the durable runtime schema contract without issuing SHOW queries.
 *
 * Full column/index verification belongs to installation and repair. Event
 * ingestion only trusts the current installed and verified markers so its
 * healthy hot path remains a pair of cacheable option reads.
 *
 * @return array{ready:bool,failure_code:string,installed_version:string,verified_version:string}
 */
function ll_tools_user_progress_runtime_schema_status(): array {
    $installed = (string) get_option(LL_TOOLS_USER_PROGRESS_VERSION_OPTION, '');
    $verified = (string) get_option(LL_TOOLS_USER_PROGRESS_VERIFIED_VERSION_OPTION, '');
    $ready = $installed === LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION
        && $verified === LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION;

    return [
        'ready' => $ready,
        'failure_code' => $ready ? '' : 'progress_schema_unavailable',
        'installed_version' => $installed,
        'verified_version' => $verified,
    ];
}
