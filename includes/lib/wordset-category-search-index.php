<?php
if (!defined('WPINC')) { die; }

if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_TABLE_VERSION')) {
    define('LL_TOOLS_WORDSET_CATEGORY_SEARCH_TABLE_VERSION', '3');
}
if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_VERSION_OPTION')) {
    define('LL_TOOLS_WORDSET_CATEGORY_SEARCH_VERSION_OPTION', 'll_tools_wordset_category_search_version');
}
if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_EXISTS_OPTION')) {
    define('LL_TOOLS_WORDSET_CATEGORY_SEARCH_EXISTS_OPTION', 'll_tools_wordset_category_search_table_exists');
}
if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK')) {
    define('LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK', 'll_tools_wordset_category_search_rebuild_batch');
}
if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK')) {
    define('LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK', 'll_tools_wordset_category_search_schedule_sweep_batch');
}
if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_GENERATION_OPTION')) {
    define('LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_GENERATION_OPTION', 'll_tools_wcs_sweep_generation');
}
if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK')) {
    define(
        'LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK',
        'll_tools_wordset_category_search_deleted_wordset_cleanup_batch'
    );
}
if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_SOURCE_EPOCH_OPTION_PREFIX')) {
    define('LL_TOOLS_WORDSET_CATEGORY_SEARCH_SOURCE_EPOCH_OPTION_PREFIX', 'll_tools_wcs_source_epoch_');
}
if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION')) {
    define('LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION', 'll_tools_wcs_source_unknown_epoch');
}
if (!defined('LL_TOOLS_WORDSET_CATEGORY_SEARCH_FAILSAFE_SOURCE_EPOCH_OPTION')) {
    define('LL_TOOLS_WORDSET_CATEGORY_SEARCH_FAILSAFE_SOURCE_EPOCH_OPTION', 'll_tools_wcs_source_failsafe_epoch');
}

/**
 * Return the durable word/category search-index table name.
 */
function ll_tools_wordset_category_search_table_name(): string {
    global $wpdb;

    return $wpdb->prefix . 'll_wordset_category_search';
}

/**
 * Determine whether the durable search-index table exists.
 */
function ll_tools_wordset_category_search_table_exists(bool $refresh = false): bool {
    static $cached = null;
    global $wpdb;

    if (!$refresh && is_bool($cached)) {
        return $cached;
    }

    if (!$refresh) {
        $stored = get_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_EXISTS_OPTION, '');
        if ($stored === '1') {
            $cached = true;
            return true;
        }
        if ($stored === '0') {
            $cached = false;
            return false;
        }
    }

    $table = ll_tools_wordset_category_search_table_name();
    $cached = ((string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) === $table;
    update_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_EXISTS_OPTION, $cached ? '1' : '0', false);

    return $cached;
}

/**
 * Install or upgrade the durable search-index schema.
 */
function ll_tools_install_wordset_category_search_schema(): bool {
    global $wpdb;

    $table = ll_tools_wordset_category_search_table_name();
    $charset_collate = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql = "CREATE TABLE {$table} (
        wordset_id bigint(20) unsigned NOT NULL,
        generation varchar(64) NOT NULL DEFAULT '',
        category_id bigint(20) unsigned NOT NULL,
        word_id bigint(20) unsigned NOT NULL,
        title_value text NOT NULL,
        translation_value text NOT NULL,
        title_normalized text NOT NULL,
        translation_normalized text NOT NULL,
        title_tokens text NOT NULL,
        translation_tokens text NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (wordset_id, generation, category_id, word_id),
        KEY idx_wordset_category (wordset_id, category_id),
        KEY idx_word (word_id)
    ) {$charset_collate};";

    $table_exists = ((string) $wpdb->get_var(
        $wpdb->prepare('SHOW TABLES LIKE %s', $table)
    )) === $table;
    if ($table_exists) {
        $generation_column = $wpdb->get_var(
            "SHOW COLUMNS FROM {$table} LIKE 'generation'"
        );
        if ((string) $generation_column !== 'generation') {
            $wpdb->query(
                "ALTER TABLE {$table}
                 ADD COLUMN generation varchar(64) NOT NULL DEFAULT '' AFTER wordset_id"
            );
        }

        $primary_rows = $wpdb->get_results(
            "SHOW INDEX FROM {$table} WHERE Key_name = 'PRIMARY'",
            ARRAY_A
        );
        $primary_columns = [];
        foreach ((array) $primary_rows as $primary_row) {
            $sequence = max(1, (int) ($primary_row['Seq_in_index'] ?? 1));
            $primary_columns[$sequence] = (string) ($primary_row['Column_name'] ?? '');
        }
        ksort($primary_columns);
        $primary_columns = array_values($primary_columns);
        if ($primary_columns !== ['wordset_id', 'generation', 'category_id', 'word_id']) {
            $primary_change = empty($primary_columns)
                ? 'ADD PRIMARY KEY (wordset_id, generation, category_id, word_id)'
                : 'DROP PRIMARY KEY, ADD PRIMARY KEY (wordset_id, generation, category_id, word_id)';
            $wpdb->query("ALTER TABLE {$table} {$primary_change}");
        }
    }

    dbDelta($sql);
    $exists = ll_tools_wordset_category_search_table_exists(true);
    $generation_column = $exists
        ? $wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'generation'")
        : '';
    $primary_rows = $exists
        ? $wpdb->get_results(
            "SHOW INDEX FROM {$table} WHERE Key_name = 'PRIMARY'",
            ARRAY_A
        )
        : [];
    $primary_columns = [];
    foreach ((array) $primary_rows as $primary_row) {
        $sequence = max(1, (int) ($primary_row['Seq_in_index'] ?? 1));
        $primary_columns[$sequence] = (string) ($primary_row['Column_name'] ?? '');
    }
    ksort($primary_columns);
    $exists = $exists
        && (string) $generation_column === 'generation'
        && array_values($primary_columns) === ['wordset_id', 'generation', 'category_id', 'word_id'];
    $exists = (bool) apply_filters(
        'll_tools_wordset_category_search_schema_exists_after_install',
        $exists
    );
    update_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_EXISTS_OPTION, $exists ? '1' : '0', false);
    if (!$exists) {
        delete_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_VERSION_OPTION);
        set_transient('ll_tools_wordset_category_search_schema_retry', 1, 5 * MINUTE_IN_SECONDS);
        return false;
    }

    update_option(
        LL_TOOLS_WORDSET_CATEGORY_SEARCH_VERSION_OPTION,
        LL_TOOLS_WORDSET_CATEGORY_SEARCH_TABLE_VERSION,
        false
    );
    delete_transient('ll_tools_wordset_category_search_schema_retry');

    return true;
}

/**
 * Ensure the durable table exists without starting an unbounded global backfill.
 */
function ll_tools_maybe_upgrade_wordset_category_search_schema(): bool {
    $is_current = static function (): bool {
        return (string) get_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_VERSION_OPTION, '')
                === LL_TOOLS_WORDSET_CATEGORY_SEARCH_TABLE_VERSION
            && (string) get_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_EXISTS_OPTION, '') === '1';
    };
    if ($is_current()) {
        return true;
    }

    if (get_transient('ll_tools_wordset_category_search_schema_retry')) {
        ll_tools_schedule_schema_maintenance('wordset_category_search', 5 * MINUTE_IN_SECONDS);
        return false;
    }

    return ll_tools_maybe_run_schema_maintenance(
        'wordset_category_search',
        $is_current,
        'll_tools_install_wordset_category_search_schema'
    );
}
add_action('init', 'll_tools_maybe_upgrade_wordset_category_search_schema', 13);

/**
 * Return the per-wordset rebuild-state option name.
 */
function ll_tools_wordset_category_search_state_option(int $wordset_id): string {
    return 'll_tools_wcs_state_' . max(0, $wordset_id);
}

/**
 * Return the per-wordset rebuild-lock option name.
 */
function ll_tools_wordset_category_search_lock_option(int $wordset_id): string {
    return 'll_tools_wcs_lock_' . max(0, $wordset_id);
}

/**
 * Return the option name for one wordset's search-source generation.
 */
function ll_tools_wordset_category_search_source_epoch_option(int $wordset_id): string {
    return LL_TOOLS_WORDSET_CATEGORY_SEARCH_SOURCE_EPOCH_OPTION_PREFIX . max(0, $wordset_id);
}

/**
 * Read an option epoch without trusting a persistent object-cache snapshot.
 */
function ll_tools_wordset_category_search_read_source_epoch_option(string $option_name): int {
    if (function_exists('ll_tools_read_option_epoch')) {
        return max(1, (int) ll_tools_read_option_epoch($option_name));
    }

    return max(1, (int) get_option($option_name, 1));
}

/**
 * Return the narrow source generation for a wordset materialization.
 *
 * The unknown-scope generation is a fail-safe for a mutation whose old and
 * new wordset scopes could not be resolved without an unbounded scan.
 */
function ll_tools_wordset_category_search_source_epoch_signature(int $wordset_id): string {
    $wordset_id = max(0, $wordset_id);
    $failsafe_epoch = ll_tools_wordset_category_search_read_source_epoch_option(
        LL_TOOLS_WORDSET_CATEGORY_SEARCH_FAILSAFE_SOURCE_EPOCH_OPTION
    );
    $unknown_epoch = ll_tools_wordset_category_search_read_source_epoch_option(
        LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION
    );
    $wordset_epoch = $wordset_id > 0
        ? ll_tools_wordset_category_search_read_source_epoch_option(
            ll_tools_wordset_category_search_source_epoch_option($wordset_id)
        )
        : 1;

    return 'wcs1:f' . $failsafe_epoch . ':u' . $unknown_epoch . ':w' . $wordset_epoch;
}

/**
 * Reset request-local epoch snapshots when source options change directly.
 */
function ll_tools_wordset_category_search_reset_source_epoch_cache(string $option_name): void {
    if (
        !in_array($option_name, [
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION,
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_FAILSAFE_SOURCE_EPOCH_OPTION,
        ], true)
        && strpos($option_name, LL_TOOLS_WORDSET_CATEGORY_SEARCH_SOURCE_EPOCH_OPTION_PREFIX) !== 0
    ) {
        return;
    }
    if (function_exists('ll_tools_epoch_request_cache_reset') && function_exists('ll_tools_epoch_request_cache_key')) {
        ll_tools_epoch_request_cache_reset(ll_tools_epoch_request_cache_key('option', 0, $option_name));
    }
}
add_action('added_option', 'll_tools_wordset_category_search_reset_source_epoch_cache', 6, 1);
add_action('updated_option', 'll_tools_wordset_category_search_reset_source_epoch_cache', 6, 1);
add_action('deleted_option', 'll_tools_wordset_category_search_reset_source_epoch_cache', 6, 1);

/**
 * Return the cache dependencies that make a wordset materialization current.
 */
function ll_tools_wordset_category_search_dependency_signature(int $wordset_id): string {
    $wordset_id = max(0, $wordset_id);

    return hash('sha256', wp_json_encode([
        'schema' => LL_TOOLS_WORDSET_CATEGORY_SEARCH_TABLE_VERSION,
        'wordset_id' => $wordset_id,
        'source_epoch' => ll_tools_wordset_category_search_source_epoch_signature($wordset_id),
    ]));
}

/**
 * Return a storage-safe materializer generation token.
 */
function ll_tools_wordset_category_search_sanitize_generation($generation): string {
    $generation = preg_replace('/[^a-f0-9]/', '', strtolower((string) $generation));

    return substr((string) $generation, 0, 64);
}

/**
 * Generate an unguessable durable build generation.
 */
function ll_tools_wordset_category_search_generate_generation(int $wordset_id): string {
    $entropy = function_exists('wp_generate_uuid4')
        ? wp_generate_uuid4()
        : (string) wp_rand();

    return hash('sha256', max(0, $wordset_id) . '|' . $entropy . '|' . microtime(true));
}

/**
 * Return sanitized per-wordset rebuild state.
 *
 * @return array{
 *   status:string,
 *   signature:string,
 *   generation:string,
 *   published_generation:string,
 *   last_id:int,
 *   processed:int,
 *   started_at:string,
 *   completed_at:string,
 *   last_error:string,
 *   retry_count:int,
 *   next_retry_at:int,
 *   terminal:int
 * }
 */
function ll_tools_get_wordset_category_search_state(int $wordset_id): array {
    $raw = get_option(ll_tools_wordset_category_search_state_option($wordset_id), []);
    $raw = is_array($raw) ? $raw : [];
    $status = (string) ($raw['status'] ?? 'pending');
    if (!in_array($status, ['pending', 'running', 'completed'], true)) {
        $status = 'pending';
    }

    return [
        'status' => $status,
        'signature' => preg_replace('/[^a-f0-9]/', '', strtolower((string) ($raw['signature'] ?? ''))),
        'generation' => ll_tools_wordset_category_search_sanitize_generation($raw['generation'] ?? ''),
        'published_generation' => ll_tools_wordset_category_search_sanitize_generation(
            $raw['published_generation'] ?? ''
        ),
        'last_id' => max(0, (int) ($raw['last_id'] ?? 0)),
        'processed' => max(0, (int) ($raw['processed'] ?? 0)),
        'incremental_updates' => max(0, (int) ($raw['incremental_updates'] ?? 0)),
        'last_incremental_at' => trim((string) ($raw['last_incremental_at'] ?? '')),
        'started_at' => trim((string) ($raw['started_at'] ?? '')),
        'completed_at' => trim((string) ($raw['completed_at'] ?? '')),
        'last_error' => trim((string) ($raw['last_error'] ?? '')),
        'retry_count' => max(0, min(20, (int) ($raw['retry_count'] ?? 0))),
        'next_retry_at' => max(0, (int) ($raw['next_retry_at'] ?? 0)),
        'terminal' => !empty($raw['terminal']) ? 1 : 0,
    ];
}

/**
 * Persist sanitized per-wordset rebuild state without autoloading it.
 *
 * When an expected generation is supplied, the serialized option is changed
 * with compare-and-swap semantics. That prevents a worker which renewed its
 * lease before stalling from publishing over a replacement generation.
 */
function ll_tools_update_wordset_category_search_state(
    int $wordset_id,
    array $state,
    ?string $expected_generation = null,
    ?bool &$updated = null
): array {
    global $wpdb;

    $updated = false;
    $wordset_id = max(0, $wordset_id);
    $status = (string) ($state['status'] ?? 'pending');
    if (!in_array($status, ['pending', 'running', 'completed'], true)) {
        $status = 'pending';
    }
    $sanitized = [
        'status' => $status,
        'signature' => preg_replace('/[^a-f0-9]/', '', strtolower((string) ($state['signature'] ?? ''))),
        'generation' => ll_tools_wordset_category_search_sanitize_generation($state['generation'] ?? ''),
        'published_generation' => ll_tools_wordset_category_search_sanitize_generation(
            $state['published_generation'] ?? ''
        ),
        'last_id' => max(0, (int) ($state['last_id'] ?? 0)),
        'processed' => max(0, (int) ($state['processed'] ?? 0)),
        'incremental_updates' => max(0, (int) ($state['incremental_updates'] ?? 0)),
        'last_incremental_at' => trim((string) ($state['last_incremental_at'] ?? '')),
        'started_at' => trim((string) ($state['started_at'] ?? '')),
        'completed_at' => trim((string) ($state['completed_at'] ?? '')),
        'last_error' => trim((string) ($state['last_error'] ?? '')),
        'retry_count' => max(0, min(20, (int) ($state['retry_count'] ?? 0))),
        'next_retry_at' => max(0, (int) ($state['next_retry_at'] ?? 0)),
        'terminal' => !empty($state['terminal']) ? 1 : 0,
    ];

    $option_name = ll_tools_wordset_category_search_state_option($wordset_id);
    if ($expected_generation === null) {
        update_option($option_name, $sanitized, false);
        $updated = true;
        return $sanitized;
    }

    $expected_generation = ll_tools_wordset_category_search_sanitize_generation(
        $expected_generation
    );
    $stored_value = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value
         FROM {$wpdb->options}
         WHERE option_name = %s
         LIMIT 1",
        $option_name
    ));
    if ($stored_value === null) {
        return ll_tools_get_wordset_category_search_state($wordset_id);
    }
    $stored_state = maybe_unserialize((string) $stored_value);
    $stored_state = is_array($stored_state) ? $stored_state : [];
    $stored_generation = ll_tools_wordset_category_search_sanitize_generation(
        $stored_state['generation'] ?? ''
    );
    if (!hash_equals($expected_generation, $stored_generation)) {
        wp_cache_delete($option_name, 'options');
        return ll_tools_get_wordset_category_search_state($wordset_id);
    }

    $replacement = maybe_serialize($sanitized);
    if (hash_equals((string) $stored_value, $replacement)) {
        $updated = true;
        return $sanitized;
    }
    $result = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options}
         SET option_value = %s
         WHERE option_name = %s AND option_value = %s",
        $replacement,
        $option_name,
        (string) $stored_value
    ));
    wp_cache_delete($option_name, 'options');
    $updated = $result === 1;

    return $updated
        ? $sanitized
        : ll_tools_get_wordset_category_search_state($wordset_id);
}

/**
 * Acquire an owner-fenced, expiring rebuild lock for one wordset.
 *
 * @return array{acquired:bool,replaced:bool,option_name:string,value:string}
 */
function ll_tools_acquire_wordset_category_search_lock(int $wordset_id, int $ttl = 90): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $ttl = max(15, min(300, $ttl));
    $option_name = ll_tools_wordset_category_search_lock_option($wordset_id);
    $now = time();
    $token = function_exists('wp_generate_uuid4')
        ? wp_generate_uuid4()
        : hash('sha256', $wordset_id . '|' . microtime(true) . '|' . wp_rand());
    $value = ($now + $ttl) . '|' . $token;
    if (add_option($option_name, $value, '', false)) {
        return [
            'acquired' => true,
            'replaced' => false,
            'option_name' => $option_name,
            'value' => $value,
        ];
    }

    $current = (string) get_option($option_name, '');
    $separator = strpos($current, '|');
    $expires_at = $separator === false ? (int) $current : (int) substr($current, 0, $separator);
    if ($expires_at > $now) {
        return [
            'acquired' => false,
            'replaced' => false,
            'option_name' => $option_name,
            'value' => '',
        ];
    }

    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options}
         SET option_value = %s
         WHERE option_name = %s AND option_value = %s",
        $value,
        $option_name,
        $current
    ));
    wp_cache_delete($option_name, 'options');

    return [
        'acquired' => ($updated === 1),
        'replaced' => ($updated === 1),
        'option_name' => $option_name,
        'value' => ($updated === 1) ? $value : '',
    ];
}

/**
 * Release only the exact rebuild lock acquired by this worker.
 */
function ll_tools_release_wordset_category_search_lock(array $lock): void {
    global $wpdb;

    $option_name = (string) ($lock['option_name'] ?? '');
    $value = (string) ($lock['value'] ?? '');
    if ($option_name === '' || $value === '') {
        return;
    }

    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options}
         WHERE option_name = %s AND option_value = %s",
        $option_name,
        $value
    ));
    wp_cache_delete($option_name, 'options');
}

/**
 * Renew the exact lock value held by this worker.
 *
 * The compare-and-swap update is also the write fence: a worker whose lease
 * expired and was replaced must stop before changing rows or rebuild state.
 */
function ll_tools_renew_wordset_category_search_lock(array &$lock, int $ttl = 90): bool {
    global $wpdb;

    $option_name = (string) ($lock['option_name'] ?? '');
    $current_value = (string) ($lock['value'] ?? '');
    if ($option_name === '' || $current_value === '') {
        return false;
    }

    $separator = strpos($current_value, '|');
    $token = $separator === false ? '' : substr($current_value, $separator + 1);
    if ($token === '') {
        return false;
    }

    $ttl = max(15, min(300, $ttl));
    $current_expiry = (int) substr($current_value, 0, $separator);
    $replacement = max(time() + $ttl, $current_expiry + 1) . '|' . $token;
    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options}
         SET option_value = %s
         WHERE option_name = %s AND option_value = %s",
        $replacement,
        $option_name,
        $current_value
    ));
    wp_cache_delete($option_name, 'options');
    if ($updated !== 1) {
        return false;
    }

    $lock['value'] = $replacement;
    return true;
}

/**
 * Report whether any worker lock still exists for a wordset.
 *
 * Even an expired lease forces the next request through takeover/rotation:
 * the expired owner may still have a database write in flight.
 */
function ll_tools_wordset_category_search_lock_exists(int $wordset_id): bool {
    $value = get_option(ll_tools_wordset_category_search_lock_option($wordset_id), false);

    return $value !== false && (string) $value !== '';
}

/**
 * Start a fresh build generation with a compare-and-swap state rotation.
 *
 * @return array<string,mixed>
 */
function ll_tools_wordset_category_search_begin_generation(
    int $wordset_id,
    string $signature,
    array &$lock
): array {
    $wordset_id = max(0, $wordset_id);
    $option_name = ll_tools_wordset_category_search_state_option($wordset_id);

    for ($attempt = 0; $attempt < 4; $attempt++) {
        if (!ll_tools_renew_wordset_category_search_lock($lock)) {
            return ll_tools_get_wordset_category_search_state($wordset_id);
        }

        $current = ll_tools_get_wordset_category_search_state($wordset_id);
        $replacement = [
            'status' => 'running',
            'signature' => $signature,
            'generation' => ll_tools_wordset_category_search_generate_generation($wordset_id),
            'published_generation' => '',
            'last_id' => 0,
            'processed' => 0,
            'started_at' => current_time('mysql', true),
            'completed_at' => '',
            'last_error' => '',
            'retry_count' => 0,
            'next_retry_at' => 0,
            'terminal' => 0,
        ];

        if (get_option($option_name, null) === null) {
            if (add_option($option_name, $replacement, '', false)) {
                return ll_tools_get_wordset_category_search_state($wordset_id);
            }
            wp_cache_delete($option_name, 'options');
            continue;
        }

        $did_update = false;
        $result = ll_tools_update_wordset_category_search_state(
            $wordset_id,
            $replacement,
            (string) ($current['generation'] ?? ''),
            $did_update
        );
        if ($did_update) {
            return $result;
        }
    }

    return ll_tools_get_wordset_category_search_state($wordset_id);
}

/**
 * Persist progress only while both the lease and build generation are owned.
 *
 * @return array<string,mixed>
 */
function ll_tools_wordset_category_search_update_owned_state(
    int $wordset_id,
    array $state,
    string $generation,
    array &$lock,
    ?bool &$updated = null
): array {
    $updated = false;
    if (!ll_tools_renew_wordset_category_search_lock($lock)) {
        return ll_tools_get_wordset_category_search_state($wordset_id);
    }

    return ll_tools_update_wordset_category_search_state(
        $wordset_id,
        $state,
        $generation,
        $updated
    );
}

/**
 * Delete only one build generation.
 */
function ll_tools_wordset_category_search_delete_generation_rows(
    int $wordset_id,
    string $generation
): bool {
    global $wpdb;

    $generation = ll_tools_wordset_category_search_sanitize_generation($generation);
    if ($wordset_id <= 0 || $generation === '') {
        return false;
    }

    $wpdb->last_error = '';
    $deleted = $wpdb->delete(
        ll_tools_wordset_category_search_table_name(),
        [
            'wordset_id' => $wordset_id,
            'generation' => $generation,
        ],
        ['%d', '%s']
    );

    return $deleted !== false && $wpdb->last_error === '';
}

/**
 * Remove a bounded chunk of unpublished generations.
 *
 * @return bool True when another cleanup pass may be useful.
 */
function ll_tools_wordset_category_search_cleanup_old_generations(
    int $wordset_id,
    string $published_generation
): bool {
    global $wpdb;

    $published_generation = ll_tools_wordset_category_search_sanitize_generation(
        $published_generation
    );
    if ($wordset_id <= 0 || $published_generation === '') {
        return false;
    }

    $limit = (int) apply_filters(
        'll_tools_wordset_category_search_cleanup_row_limit',
        500
    );
    $limit = max(50, min(2000, $limit));
    $wpdb->last_error = '';
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM " . ll_tools_wordset_category_search_table_name() . "
         WHERE wordset_id = %d
           AND generation <> %s
         LIMIT %d",
        $wordset_id,
        $published_generation,
        $limit
    ));

    return $deleted === $limit && $wpdb->last_error === '';
}

/**
 * Return a bounded keyset batch size for one materializer step.
 */
function ll_tools_wordset_category_search_rebuild_batch_size(): int {
    $batch_size = (int) apply_filters('ll_tools_wordset_category_search_rebuild_batch_size', 100);

    return max(10, min(250, $batch_size));
}

/**
 * Return the maximum category relationships one word may contribute.
 */
function ll_tools_wordset_category_search_categories_per_word_limit(): int {
    $limit = (int) apply_filters('ll_tools_wordset_category_search_categories_per_word_limit', 16);

    return max(4, min(64, $limit));
}

/**
 * Cap individual persisted values so malformed metadata cannot inflate a batch.
 */
function ll_tools_wordset_category_search_cap_value(string $value, int $limit = 1000): string {
    $value = trim($value);
    $limit = max(120, min(4000, $limit));
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $limit, 'UTF-8');
    }

    return substr($value, 0, $limit);
}

/**
 * Normalize a stored value for contains and token-boundary matching.
 */
function ll_tools_wordset_category_search_normalize_value(string $value): string {
    if (function_exists('ll_tools_wordset_page_normalize_category_search_match_text')) {
        return ll_tools_wordset_category_search_cap_value(
            ll_tools_wordset_page_normalize_category_search_match_text($value)
        );
    }

    $value = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
    $value = wp_strip_all_tags($value);
    $value = function_exists('mb_strtolower')
        ? mb_strtolower($value, 'UTF-8')
        : strtolower($value);

    return ll_tools_wordset_category_search_cap_value(
        trim((string) preg_replace('/\s+/u', ' ', $value))
    );
}

/**
 * Convert normalized punctuation boundaries into a space-padded token string.
 */
function ll_tools_wordset_category_search_token_value(string $normalized): string {
    $tokens = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized);
    if (!is_string($tokens)) {
        $tokens = preg_replace('/[^a-z0-9]+/i', ' ', $normalized);
    }
    $tokens = trim((string) preg_replace('/\s+/u', ' ', (string) $tokens));

    return $tokens === '' ? '' : ' ' . $tokens . ' ';
}

/**
 * Queue the next bounded materializer batch for one wordset.
 */
function ll_tools_schedule_wordset_category_search_rebuild(int $wordset_id, int $delay = 2): void {
    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0) {
        return;
    }

    $args = [$wordset_id];
    if (!wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, $args)) {
        wp_schedule_single_event(
            time() + max(1, min(HOUR_IN_SECONDS, $delay)),
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
            $args
        );
    }
}

/**
 * Return the current global scheduling-sweep generation.
 */
function ll_tools_wordset_category_search_sweep_generation(): int {
    if (function_exists('ll_tools_read_option_epoch')) {
        return ll_tools_read_option_epoch(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_GENERATION_OPTION);
    }

    return max(1, (int) get_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_GENERATION_OPTION, 1));
}

/**
 * Request a fresh bounded sweep across all wordsets.
 *
 * Passing the generation and keyset cursor as cron arguments makes an older
 * sweep self-cancel after a newer global invalidation. No request hydrates an
 * unbounded wordset ID list or stores an offset-based catalog cursor.
 */
function ll_tools_request_wordset_category_search_rebuild_sweep(int $delay = 2): int {
    if (function_exists('ll_tools_atomic_increment_option_epoch')) {
        $generation = ll_tools_atomic_increment_option_epoch(
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_GENERATION_OPTION
        );
    } else {
        $generation = ll_tools_wordset_category_search_sweep_generation() + 1;
        update_option(
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_GENERATION_OPTION,
            $generation,
            false
        );
    }
    $generation = max(1, (int) $generation);
    // Coalesce a burst of structural mutations behind one cursorless kick.
    // The cron callback snapshots the newest generation when that kick runs.
    $args = [];
    if (!wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, $args)) {
        wp_schedule_single_event(
            time() + max(1, min(HOUR_IN_SECONDS, $delay)),
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK,
            $args
        );
    }

    return $generation;
}

/**
 * Schedule rebuilds for a known complete wordset scope.
 *
 * @param array|int $wordset_ids
 */
function ll_tools_schedule_wordset_category_search_rebuild_scope($wordset_ids, int $delay = 2): void {
    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', (array) $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    sort($wordset_ids, SORT_NUMERIC);

    foreach ($wordset_ids as $offset => $wordset_id) {
        ll_tools_schedule_wordset_category_search_rebuild(
            $wordset_id,
            $delay + min(60, $offset * 2)
        );
    }
}

/**
 * Return one bounded keyset page of wordset IDs for the scheduling sweep.
 *
 * @return int[]
 */
function ll_tools_wordset_category_search_get_sweep_wordset_batch(
    int $after_wordset_id,
    int $limit,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $after_wordset_id = max(0, $after_wordset_id);
    $limit = max(1, min(50, $limit));
    $wpdb->last_error = '';
    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT terms.term_id
         FROM {$wpdb->terms} AS terms
         INNER JOIN {$wpdb->term_taxonomy} AS taxonomy
            ON taxonomy.term_id = terms.term_id
           AND taxonomy.taxonomy = 'wordset'
         WHERE terms.term_id > %d
         ORDER BY terms.term_id ASC
         LIMIT %d",
        $after_wordset_id,
        $limit
    ));
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }

    return array_values(array_filter(array_map('intval', (array) $rows), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    }));
}

/**
 * Queue one bounded page of per-wordset rebuild events.
 */
function ll_tools_wordset_category_search_run_scheduling_sweep($generation = 0, $after_wordset_id = 0): bool {
    $generation = (int) $generation;
    $after_wordset_id = max(0, (int) $after_wordset_id);
    if ($generation <= 0) {
        $generation = ll_tools_wordset_category_search_sweep_generation();
        $after_wordset_id = 0;
    }
    if ($generation !== ll_tools_wordset_category_search_sweep_generation()) {
        return true;
    }

    $batch_size = (int) apply_filters('ll_tools_wordset_category_search_sweep_batch_size', 10);
    $batch_size = max(1, min(50, $batch_size));
    $complete = true;
    $wordset_ids = ll_tools_wordset_category_search_get_sweep_wordset_batch(
        $after_wordset_id,
        $batch_size,
        $complete
    );
    if (!$complete) {
        $args = [$generation, $after_wordset_id];
        if (!wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, $args)) {
            wp_schedule_single_event(
                time() + MINUTE_IN_SECONDS,
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK,
                $args
            );
        }
        return false;
    }

    ll_tools_schedule_wordset_category_search_rebuild_scope($wordset_ids);
    if (count($wordset_ids) < $batch_size) {
        return true;
    }
    if ($generation !== ll_tools_wordset_category_search_sweep_generation()) {
        return true;
    }

    $next_cursor = (int) end($wordset_ids);
    $args = [$generation, $next_cursor];
    if (!wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, $args)) {
        wp_schedule_single_event(
            time() + max(3, min(2 * $batch_size + 2, MINUTE_IN_SECONDS)),
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK,
            $args
        );
    }
    return true;
}
add_action(
    LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK,
    'll_tools_wordset_category_search_run_scheduling_sweep',
    10,
    2
);

/**
 * Atomically advance one search-source option epoch.
 */
function ll_tools_wordset_category_search_increment_source_epoch_option(string $option_name): int {
    $before = ll_tools_wordset_category_search_read_source_epoch_option($option_name);
    if (function_exists('ll_tools_atomic_increment_option_epoch')) {
        return max($before, (int) ll_tools_atomic_increment_option_epoch($option_name));
    }

    update_option($option_name, $before + 1, false);
    ll_tools_wordset_category_search_reset_source_epoch_cache($option_name);

    return ll_tools_wordset_category_search_read_source_epoch_option($option_name);
}

/**
 * Advance the dedicated search-source generation for a known wordset scope.
 *
 * An incomplete scope advances a global unknown-scope generation and starts a
 * bounded scheduling sweep. A complete scope schedules only affected wordsets.
 *
 * @param array|int $wordset_ids
 * @return array{wordset_epochs:array<int,int>,unknown_epoch:int,failsafe_epoch:int,scope_complete:bool,generation_advanced:bool}
 */
function ll_tools_bump_wordset_category_search_source_epoch($wordset_ids, bool $scope_complete = true): array {
    $raw_ids = array_map('intval', (array) $wordset_ids);
    $normalized_ids = array_values(array_unique(array_filter($raw_ids, static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    sort($normalized_ids, SORT_NUMERIC);
    if (count($normalized_ids) !== count(array_unique($raw_ids))) {
        $scope_complete = false;
    }

    $wordset_epochs = [];
    foreach ($normalized_ids as $wordset_id) {
        $option_name = ll_tools_wordset_category_search_source_epoch_option($wordset_id);
        $before = ll_tools_wordset_category_search_read_source_epoch_option($option_name);
        $after = ll_tools_wordset_category_search_increment_source_epoch_option($option_name);
        if ($after <= $before) {
            $scope_complete = false;
            continue;
        }
        $wordset_epochs[$wordset_id] = $after;
    }

    $unknown_epoch = ll_tools_wordset_category_search_read_source_epoch_option(
        LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION
    );
    $unknown_advanced = false;
    $failsafe_epoch = ll_tools_wordset_category_search_read_source_epoch_option(
        LL_TOOLS_WORDSET_CATEGORY_SEARCH_FAILSAFE_SOURCE_EPOCH_OPTION
    );
    $failsafe_advanced = false;
    if (!$scope_complete) {
        $unknown_before = $unknown_epoch;
        $unknown_epoch = ll_tools_wordset_category_search_increment_source_epoch_option(
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION
        );
        $unknown_advanced = $unknown_epoch > $unknown_before;
        if (!$unknown_advanced) {
            $failsafe_before = $failsafe_epoch;
            $failsafe_epoch = ll_tools_wordset_category_search_increment_source_epoch_option(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_FAILSAFE_SOURCE_EPOCH_OPTION
            );
            $failsafe_advanced = $failsafe_epoch > $failsafe_before;
        }
        ll_tools_request_wordset_category_search_rebuild_sweep();
    } elseif (!empty($wordset_epochs)) {
        ll_tools_schedule_wordset_category_search_rebuild_scope(array_keys($wordset_epochs));
    }

    return [
        'wordset_epochs' => $wordset_epochs,
        'unknown_epoch' => $unknown_epoch,
        'failsafe_epoch' => $failsafe_epoch,
        'scope_complete' => $scope_complete,
        'generation_advanced' => !empty($wordset_epochs) || $unknown_advanced || $failsafe_advanced,
    ];
}

/**
 * Resolve a word's direct wordset memberships without scanning a wordset.
 *
 * @return array{wordset_ids:int[],complete:bool}
 */
function ll_tools_wordset_category_search_wordset_scope_for_word(int $word_id): array {
    global $wpdb;

    $word_id = max(0, $word_id);
    if ($word_id <= 0) {
        return ['wordset_ids' => [], 'complete' => true];
    }
    $limit = max(1, min(500, (int) apply_filters(
        'll_tools_wordset_category_search_word_wordset_limit',
        100
    )));
    $wpdb->last_error = '';
    $wordset_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT taxonomy.term_id
         FROM {$wpdb->term_relationships} AS relationships
         INNER JOIN {$wpdb->term_taxonomy} AS taxonomy
            ON taxonomy.term_taxonomy_id = relationships.term_taxonomy_id
           AND taxonomy.taxonomy = 'wordset'
         WHERE relationships.object_id = %d
         ORDER BY taxonomy.term_id ASC
         LIMIT %d",
        $word_id,
        $limit + 1
    ));
    if ($wpdb->last_error !== '') {
        return ['wordset_ids' => [], 'complete' => false];
    }

    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', (array) $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    sort($wordset_ids, SORT_NUMERIC);
    $complete = count($wordset_ids) <= $limit;
    if (!$complete) {
        // Do not emit one option write and cron lookup per partial membership.
        // The unknown epoch plus bounded sweep owns malformed fanout safely.
        $wordset_ids = [];
    }

    return ['wordset_ids' => $wordset_ids, 'complete' => $complete];
}

/**
 * Resolve a bounded set of term-taxonomy IDs to term IDs.
 *
 * @return array{term_ids:int[],complete:bool}
 */
function ll_tools_wordset_category_search_term_taxonomy_scope(array $term_taxonomy_ids, string $taxonomy): array {
    global $wpdb;

    $term_taxonomy_ids = array_values(array_unique(array_filter(array_map('intval', $term_taxonomy_ids), static function (int $term_taxonomy_id): bool {
        return $term_taxonomy_id > 0;
    })));
    if (empty($term_taxonomy_ids)) {
        return ['term_ids' => [], 'complete' => true];
    }
    if (count($term_taxonomy_ids) > 100) {
        return ['term_ids' => [], 'complete' => false];
    }

    $placeholders = implode(',', array_fill(0, count($term_taxonomy_ids), '%d'));
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT term_taxonomy_id, term_id
         FROM {$wpdb->term_taxonomy}
         WHERE taxonomy = %s
           AND term_taxonomy_id IN ({$placeholders})",
        array_merge([$taxonomy], $term_taxonomy_ids)
    ), ARRAY_A);
    $resolved_tt_ids = [];
    $term_ids = [];
    foreach ((array) $rows as $row) {
        $resolved_tt_ids[] = (int) ($row['term_taxonomy_id'] ?? 0);
        $term_ids[] = (int) ($row['term_id'] ?? 0);
    }
    $resolved_tt_ids = array_values(array_unique(array_filter($resolved_tt_ids)));
    $term_ids = array_values(array_unique(array_filter($term_ids)));
    sort($term_ids, SORT_NUMERIC);

    return [
        'term_ids' => $term_ids,
        'complete' => $wpdb->last_error === '' && count($resolved_tt_ids) === count($term_taxonomy_ids),
    ];
}

/**
 * Invalidate a resolved scope, escalating only genuinely incomplete lookups.
 *
 * @param array{wordset_ids?:int[],complete?:bool} $scope
 */
function ll_tools_wordset_category_search_invalidate_scope(array $scope): void {
    $wordset_ids = array_values(array_unique(array_filter(array_map(
        'intval',
        (array) ($scope['wordset_ids'] ?? [])
    ))));
    if (!empty($wordset_ids) || empty($scope['complete'])) {
        ll_tools_bump_wordset_category_search_source_epoch($wordset_ids, !empty($scope['complete']));
    }
}

/**
 * Published word titles are durable category-search source text.
 */
function ll_tools_wordset_category_search_on_word_updated(int $post_id, WP_Post $post_after, WP_Post $post_before): void {
    if (
        $post_after->post_type !== 'words'
        || $post_before->post_type !== 'words'
        || $post_after->post_status !== 'publish'
        || $post_before->post_status !== 'publish'
        || $post_after->post_title === $post_before->post_title
    ) {
        return;
    }

    ll_tools_wordset_category_search_record_word_change($post_id,
        ll_tools_wordset_category_search_wordset_scope_for_word($post_id)
    );
}
add_action('post_updated', 'll_tools_wordset_category_search_on_word_updated', 30, 3);

/**
 * Preserve the old published-word scope before core writes status or type.
 *
 * wp_insert_post() updates the posts row before applying tax_input, so term
 * callbacks for a publish-to-draft update see the new non-published status.
 * Capturing only a change that leaves the indexed published-word set lets the
 * later callback invalidate old and new scopes once without weakening the
 * normal published-only term hooks.
 */
function ll_tools_wordset_category_search_capture_scope_before_published_word_exit(int $post_id, array $data): void {
    $post = get_post($post_id);
    $next_status = (string) ($data['post_status'] ?? $post->post_status ?? '');
    $next_type = (string) ($data['post_type'] ?? $post->post_type ?? '');
    if (
        !($post instanceof WP_Post)
        || $post->post_type !== 'words'
        || $post->post_status !== 'publish'
        || ($next_status === 'publish' && $next_type === 'words')
    ) {
        return;
    }

    $GLOBALS['ll_tools_wcs_scope_before_published_word_exit'][$post_id]
        = ll_tools_wordset_category_search_wordset_scope_for_word($post_id);
}
add_action(
    'pre_post_update',
    'll_tools_wordset_category_search_capture_scope_before_published_word_exit',
    30,
    2
);

/**
 * Whether a combined update is leaving the indexed published-word set.
 *
 * Core can apply tax_input/meta_input before it clears the old post object
 * cache, so get_post_status() may still report publish inside those callbacks.
 * The final status/type callback owns this mutation's one source invalidation.
 */
function ll_tools_wordset_category_search_published_word_exit_in_progress(int $post_id): bool {
    return isset($GLOBALS['ll_tools_wcs_scope_before_published_word_exit'][$post_id])
        && is_array($GLOBALS['ll_tools_wcs_scope_before_published_word_exit'][$post_id]);
}

/**
 * Entering or leaving publish status adds or removes a word from the index.
 */
function ll_tools_wordset_category_search_on_word_status_change(string $new_status, string $old_status, WP_Post $post): void {
    $post_id = (int) $post->ID;
    $captured_scopes = (array) ($GLOBALS['ll_tools_wcs_scope_before_published_word_exit'] ?? []);
    $old_scope = isset($captured_scopes[$post_id]) && is_array($captured_scopes[$post_id])
        ? $captured_scopes[$post_id]
        : null;
    if ($new_status === $old_status || ($new_status !== 'publish' && $old_status !== 'publish')) {
        return;
    }

    if ($old_status === 'publish' && is_array($old_scope)) {
        unset($GLOBALS['ll_tools_wcs_scope_before_published_word_exit'][$post_id]);
        $current_scope = $post->post_type === 'words'
            ? ll_tools_wordset_category_search_wordset_scope_for_word($post_id)
            : ['wordset_ids' => [], 'complete' => true];
        ll_tools_wordset_category_search_record_word_change($post_id, [
            'wordset_ids' => array_merge(
                (array) ($old_scope['wordset_ids'] ?? []),
                (array) ($current_scope['wordset_ids'] ?? [])
            ),
            'complete' => !empty($old_scope['complete']) && !empty($current_scope['complete']),
        ]);
        return;
    }

    unset($GLOBALS['ll_tools_wcs_scope_before_published_word_exit'][$post_id]);
    if ($new_status === 'publish' && $post->post_type === 'words') {
        ll_tools_wordset_category_search_record_word_change($post_id,
            ll_tools_wordset_category_search_wordset_scope_for_word($post_id)
        );
    }
}
add_action('transition_post_status', 'll_tools_wordset_category_search_on_word_status_change', 30, 3);

/**
 * Entering or leaving the published `words` post type changes index membership
 * even when post status and direct term relationships are unchanged.
 */
function ll_tools_wordset_category_search_on_word_type_change(
    int $post_id,
    WP_Post $post_after,
    WP_Post $post_before
): void {
    if (
        $post_after->post_status !== 'publish'
        || $post_before->post_status !== 'publish'
        || $post_after->post_type === $post_before->post_type
        || ($post_after->post_type !== 'words' && $post_before->post_type !== 'words')
    ) {
        return;
    }

    $captured_scopes = (array) ($GLOBALS['ll_tools_wcs_scope_before_published_word_exit'] ?? []);
    $old_scope = isset($captured_scopes[$post_id]) && is_array($captured_scopes[$post_id])
        ? $captured_scopes[$post_id]
        : null;
    unset($GLOBALS['ll_tools_wcs_scope_before_published_word_exit'][$post_id]);

    $current_scope = ll_tools_wordset_category_search_wordset_scope_for_word($post_id);
    if ($post_before->post_type === 'words' && is_array($old_scope)) {
        ll_tools_wordset_category_search_record_word_change($post_id, [
            'wordset_ids' => array_merge(
                (array) ($old_scope['wordset_ids'] ?? []),
                (array) ($current_scope['wordset_ids'] ?? [])
            ),
            'complete' => !empty($old_scope['complete']) && !empty($current_scope['complete']),
        ]);
        return;
    }

    ll_tools_wordset_category_search_record_word_change($post_id, $current_scope);
}
add_action('post_updated', 'll_tools_wordset_category_search_on_word_type_change', 25, 3);

/**
 * Current and legacy translations are the only indexed word metadata.
 */
function ll_tools_wordset_category_search_on_word_translation_change($meta_id, int $post_id, string $meta_key): void {
    unset($meta_id);
    if (
        !in_array($meta_key, ['word_translation', 'word_english_meaning'], true)
        || !empty($GLOBALS['ll_tools_wcs_word_deletion'][$post_id])
        || ll_tools_wordset_category_search_published_word_exit_in_progress($post_id)
        || get_post_type($post_id) !== 'words'
        || get_post_status($post_id) !== 'publish'
    ) {
        return;
    }

    ll_tools_wordset_category_search_record_word_change($post_id,
        ll_tools_wordset_category_search_wordset_scope_for_word($post_id)
    );
}
add_action('added_post_meta', 'll_tools_wordset_category_search_on_word_translation_change', 30, 3);
add_action('updated_post_meta', 'll_tools_wordset_category_search_on_word_translation_change', 30, 3);
add_action('deleted_post_meta', 'll_tools_wordset_category_search_on_word_translation_change', 30, 3);

/**
 * Mark core term deletion so its relationship teardown does not schedule one
 * source bump per attached word; the successful term-delete hooks below own
 * the global category invalidation or wordset cleanup.
 */
function ll_tools_wordset_category_search_mark_term_deletion(int $term_id, string $taxonomy): void {
    unset($term_id);
    if (in_array($taxonomy, ['wordset', 'word-category'], true)) {
        $GLOBALS['ll_tools_wcs_term_deletion'][$taxonomy] = true;
    }
}
add_action('pre_delete_term', 'll_tools_wordset_category_search_mark_term_deletion', 30, 2);

function ll_tools_wordset_category_search_clear_term_deletion(int $term_id, int $term_taxonomy_id, string $taxonomy): void {
    unset($term_id, $term_taxonomy_id);
    if (isset($GLOBALS['ll_tools_wcs_term_deletion'][$taxonomy])) {
        unset($GLOBALS['ll_tools_wcs_term_deletion'][$taxonomy]);
    }
}
add_action('delete_term', 'll_tools_wordset_category_search_clear_term_deletion', 1, 3);

function ll_tools_wordset_category_search_term_deletion_in_progress(string $taxonomy): bool {
    return !empty($GLOBALS['ll_tools_wcs_term_deletion'][$taxonomy]);
}

/**
 * Direct wordset/category relationship changes alter indexed membership.
 */
function ll_tools_wordset_category_search_on_word_terms_change(
    int $object_id,
    $terms,
    array $tt_ids,
    string $taxonomy,
    bool $append,
    array $old_tt_ids
): void {
    unset($terms);
    if (
        !in_array($taxonomy, ['wordset', 'word-category'], true)
        || ll_tools_wordset_category_search_term_deletion_in_progress($taxonomy)
        || ll_tools_wordset_category_search_published_word_exit_in_progress($object_id)
        || get_post_type($object_id) !== 'words'
        || get_post_status($object_id) !== 'publish'
    ) {
        return;
    }

    $new_ids = array_values(array_unique(array_map('intval', $tt_ids)));
    $old_ids = array_values(array_unique(array_map('intval', $old_tt_ids)));
    sort($new_ids, SORT_NUMERIC);
    sort($old_ids, SORT_NUMERIC);
    if ($new_ids === $old_ids) {
        return;
    }
    if (!$append && !empty(array_diff($old_ids, $new_ids))) {
        // Core has already fired deleted_term_relationships after inserting
        // additions and removing the old relationships. That handler resolves
        // removed plus current wordsets and owns this mutation's one bump.
        return;
    }

    if ($taxonomy === 'wordset') {
        $term_scope = ll_tools_wordset_category_search_term_taxonomy_scope(
            array_merge($new_ids, $old_ids),
            'wordset'
        );
        ll_tools_wordset_category_search_record_word_change($object_id, [
            'wordset_ids' => (array) ($term_scope['term_ids'] ?? []),
            'complete' => !empty($term_scope['complete']),
        ]);
        return;
    }

    ll_tools_wordset_category_search_record_word_change($object_id,
        ll_tools_wordset_category_search_wordset_scope_for_word($object_id)
    );
}
add_action('set_object_terms', 'll_tools_wordset_category_search_on_word_terms_change', 30, 6);

/**
 * Cover direct wp_remove_object_terms() calls, which do not fire set_object_terms.
 */
function ll_tools_wordset_category_search_on_word_terms_removed(
    int $object_id,
    array $tt_ids,
    string $taxonomy
): void {
    if (
        !in_array($taxonomy, ['wordset', 'word-category'], true)
        || ll_tools_wordset_category_search_term_deletion_in_progress($taxonomy)
        || !empty($GLOBALS['ll_tools_wcs_word_deletion'][$object_id])
        || ll_tools_wordset_category_search_published_word_exit_in_progress($object_id)
        || get_post_type($object_id) !== 'words'
        || get_post_status($object_id) !== 'publish'
    ) {
        return;
    }

    if ($taxonomy === 'word-category') {
        ll_tools_wordset_category_search_record_word_change($object_id,
            ll_tools_wordset_category_search_wordset_scope_for_word($object_id)
        );
        return;
    }

    $removed_scope = ll_tools_wordset_category_search_term_taxonomy_scope($tt_ids, 'wordset');
    $current_scope = ll_tools_wordset_category_search_wordset_scope_for_word($object_id);
    ll_tools_wordset_category_search_record_word_change($object_id, [
        'wordset_ids' => array_merge(
            (array) ($removed_scope['term_ids'] ?? []),
            (array) ($current_scope['wordset_ids'] ?? [])
        ),
        'complete' => !empty($removed_scope['complete']) && !empty($current_scope['complete']),
    ]);
}
add_action('deleted_term_relationships', 'll_tools_wordset_category_search_on_word_terms_removed', 30, 3);

/**
 * Hard deletion runs while direct wordset relationships are still available.
 */
function ll_tools_wordset_category_search_before_word_delete(int $post_id, WP_Post $post): void {
    if ($post->post_type !== 'words' || $post->post_status !== 'publish') {
        return;
    }

    $GLOBALS['ll_tools_wcs_word_deletion_plans'][$post_id] = ll_tools_wordset_category_search_record_word_change(
        $post_id, ll_tools_wordset_category_search_wordset_scope_for_word($post_id), true
    );
    $GLOBALS['ll_tools_wcs_word_deletion'][$post_id] = true;
}
add_action('before_delete_post', 'll_tools_wordset_category_search_before_word_delete', 5, 2);

function ll_tools_wordset_category_search_clear_word_deletion(int $post_id, WP_Post $post): void {
    if ($post->post_type === 'words' && isset($GLOBALS['ll_tools_wcs_word_deletion'][$post_id])) {
        foreach ((array) ($GLOBALS['ll_tools_wcs_word_deletion_plans'][$post_id] ?? []) as $wordset_id => $plan) {
            ll_tools_wordset_category_search_refresh_word((int) $wordset_id, $post_id, $plan);
        }
        unset($GLOBALS['ll_tools_wcs_word_deletion'][$post_id], $GLOBALS['ll_tools_wcs_word_deletion_plans'][$post_id]);
    }
}
add_action('deleted_post', 'll_tools_wordset_category_search_clear_word_deletion', 1, 2);

/**
 * Resolve the wordsets whose indexed rows were affected by category deletion.
 *
 * Core supplies every previously attached object ID after removing the term.
 * Keep that request work bounded; an oversized or failed lookup escalates to
 * the existing keyset scheduling sweep instead of hydrating all objects.
 *
 * @return array{wordset_ids:int[],complete:bool}
 */
function ll_tools_wordset_category_search_category_delete_scope(array $object_ids): array {
    global $wpdb;

    $object_ids = array_values(array_unique(array_filter(array_map('intval', $object_ids), static function (int $object_id): bool {
        return $object_id > 0;
    })));
    if (empty($object_ids)) {
        return ['wordset_ids' => [], 'complete' => true];
    }

    $object_limit = max(1, min(500, (int) apply_filters(
        'll_tools_wordset_category_search_category_delete_object_limit',
        100
    )));
    if (count($object_ids) > $object_limit) {
        return ['wordset_ids' => [], 'complete' => false];
    }

    $relationship_limit = max($object_limit, min(2000, (int) apply_filters(
        'll_tools_wordset_category_search_category_delete_relationship_limit',
        $object_limit * 4
    )));
    $placeholders = implode(',', array_fill(0, count($object_ids), '%d'));
    $wpdb->last_error = '';
    $wordset_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT wordset_taxonomy.term_id
         FROM {$wpdb->posts} AS posts
         INNER JOIN {$wpdb->term_relationships} AS wordset_relationships
            ON wordset_relationships.object_id = posts.ID
         INNER JOIN {$wpdb->term_taxonomy} AS wordset_taxonomy
            ON wordset_taxonomy.term_taxonomy_id = wordset_relationships.term_taxonomy_id
           AND wordset_taxonomy.taxonomy = 'wordset'
         WHERE posts.ID IN ({$placeholders})
           AND posts.post_type = 'words'
           AND posts.post_status = 'publish'
         ORDER BY wordset_taxonomy.term_id ASC
         LIMIT %d",
        array_merge($object_ids, [$relationship_limit + 1])
    ));
    if ($wpdb->last_error !== '' || count((array) $wordset_ids) > $relationship_limit) {
        return ['wordset_ids' => [], 'complete' => false];
    }

    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', (array) $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    sort($wordset_ids, SORT_NUMERIC);

    return ['wordset_ids' => $wordset_ids, 'complete' => true];
}

/**
 * Invalidate only wordsets that actually lost indexed category relationships.
 */
function ll_tools_wordset_category_search_on_category_delete(
    int $term_id,
    int $term_taxonomy_id,
    WP_Term $deleted_term,
    array $object_ids
): void {
    unset($term_id, $term_taxonomy_id, $deleted_term);
    ll_tools_wordset_category_search_invalidate_scope(
        ll_tools_wordset_category_search_category_delete_scope($object_ids)
    );
}
add_action('delete_word-category', 'll_tools_wordset_category_search_on_category_delete', 30, 4);

/**
 * Return one bounded keyset batch of published words and their search strings.
 *
 * @return array<int,array{word_id:int,title_value:string,translation_value:string}>
 */
function ll_tools_wordset_category_search_get_word_batch(
    int $wordset_id,
    int $last_id,
    int $batch_size,
    ?bool &$complete = null,
    int $only_word_id = 0
): array {
    global $wpdb;

    $complete = true;
    $limit = max(1, $batch_size) + 1;
    $exact_word_clause = $only_word_id > 0 ? $wpdb->prepare("AND posts.ID = %d", $only_word_id) : "";
    $sql = "
        SELECT
            posts.ID AS word_id,
            LEFT(posts.post_title, 1000) AS title_value,
            COALESCE(
                NULLIF((
                    SELECT LEFT(translation_meta.meta_value, 1000)
                    FROM {$wpdb->postmeta} AS translation_meta
                    WHERE translation_meta.post_id = posts.ID
                      AND translation_meta.meta_key = 'word_translation'
                    ORDER BY translation_meta.meta_id DESC
                    LIMIT 1
                ), ''),
                (
                    SELECT LEFT(legacy_translation_meta.meta_value, 1000)
                    FROM {$wpdb->postmeta} AS legacy_translation_meta
                    WHERE legacy_translation_meta.post_id = posts.ID
                      AND legacy_translation_meta.meta_key = 'word_english_meaning'
                    ORDER BY legacy_translation_meta.meta_id DESC
                    LIMIT 1
                ),
                ''
            ) AS translation_value
        FROM {$wpdb->posts} AS posts
        INNER JOIN {$wpdb->term_relationships} AS wordset_relationships
            ON wordset_relationships.object_id = posts.ID
        INNER JOIN {$wpdb->term_taxonomy} AS wordset_taxonomy
            ON wordset_taxonomy.term_taxonomy_id = wordset_relationships.term_taxonomy_id
           AND wordset_taxonomy.taxonomy = 'wordset'
           AND wordset_taxonomy.term_id = %d
        WHERE posts.post_type = 'words'
          AND posts.post_status = 'publish'
          AND posts.ID > %d
          {$exact_word_clause}
        ORDER BY posts.ID ASC
        LIMIT %d
    ";

    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        $sql,
        $wordset_id,
        max(0, $last_id),
        $limit
    ), ARRAY_A);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }

    return array_values(array_filter(array_map(static function ($row): array {
        $row = is_array($row) ? $row : [];
        return [
            'word_id' => max(0, (int) ($row['word_id'] ?? 0)),
            'title_value' => (string) ($row['title_value'] ?? ''),
            'translation_value' => (string) ($row['translation_value'] ?? ''),
        ];
    }, (array) $rows), static function (array $row): bool {
        return $row['word_id'] > 0;
    }));
}

/**
 * Load category relationships for one already-bounded word batch.
 *
 * @return array<int,int[]>
 */
function ll_tools_wordset_category_search_get_category_map(
    array $word_ids,
    ?bool &$complete = null,
    ?string &$error_code = null
): array {
    global $wpdb;

    $complete = true;
    $error_code = '';
    $word_ids = array_values(array_filter(array_unique(array_map('intval', $word_ids)), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($word_ids)) {
        return [];
    }

    $per_word_limit = ll_tools_wordset_category_search_categories_per_word_limit();
    $row_limit = (count($word_ids) * $per_word_limit) + 1;
    $placeholders = implode(', ', array_fill(0, count($word_ids), '%d'));
    $sql = "
        SELECT relationships.object_id AS word_id, taxonomy.term_id AS category_id
        FROM {$wpdb->term_relationships} AS relationships
        INNER JOIN {$wpdb->term_taxonomy} AS taxonomy
            ON taxonomy.term_taxonomy_id = relationships.term_taxonomy_id
           AND taxonomy.taxonomy = 'word-category'
        WHERE relationships.object_id IN ({$placeholders})
        ORDER BY relationships.object_id ASC, taxonomy.term_id ASC
        LIMIT %d
    ";

    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        $sql,
        array_merge($word_ids, [$row_limit])
    ), ARRAY_A);
    if ($wpdb->last_error !== '') {
        $complete = false;
        $error_code = 'category_relationship_query_failed';
        return [];
    }
    if (count((array) $rows) >= $row_limit) {
        $complete = false;
        $error_code = 'category_relationship_limit';
        return [];
    }

    $map = [];
    foreach ((array) $rows as $row) {
        $word_id = (int) ($row['word_id'] ?? 0);
        $category_id = (int) ($row['category_id'] ?? 0);
        if ($word_id <= 0 || $category_id <= 0) {
            continue;
        }
        if (!isset($map[$word_id])) {
            $map[$word_id] = [];
        }
        $map[$word_id][] = $category_id;
        if (count($map[$word_id]) > $per_word_limit) {
            $complete = false;
            $error_code = 'category_relationship_limit';
            return [];
        }
    }

    return $map;
}

/**
 * Keep only deepest assigned categories, preserving ties at the same depth.
 *
 * @return int[]
 */
function ll_tools_wordset_category_search_get_deepest_categories(
    array $category_ids,
    ?bool &$complete = null
): array {
    $complete = true;
    $category_ids = array_values(array_filter(array_unique(array_map('intval', $category_ids)), static function (int $id): bool {
        return $id > 0;
    }));
    $deepest = [];
    $max_depth = -1;

    foreach ($category_ids as $category_id) {
        if (function_exists('ll_tools_wordset_page_get_category_depth_cached')) {
            $depth_complete = true;
            $depth = ll_tools_wordset_page_get_category_depth_cached($category_id, $depth_complete);
            if (!$depth_complete) {
                $complete = false;
                return [];
            }
        } else {
            $ancestors = get_ancestors($category_id, 'word-category', 'taxonomy');
            if (!is_array($ancestors)) {
                $complete = false;
                return [];
            }
            $depth = count($ancestors);
        }

        if ($depth > $max_depth) {
            $max_depth = $depth;
            $deepest = [$category_id];
        } elseif ($depth === $max_depth) {
            $deepest[] = $category_id;
        }
    }

    return $deepest;
}

/**
 * Estimate an escaped SQL contribution for one durable row.
 */
function ll_tools_wordset_category_search_estimate_row_bytes(array $row): int {
    $bytes = 256;
    foreach ([
        'generation',
        'title_value',
        'translation_value',
        'title_normalized',
        'translation_normalized',
        'title_tokens',
        'translation_tokens',
        'updated_at',
    ] as $key) {
        // Doubling is a conservative allowance for SQL string escaping.
        $bytes += strlen((string) ($row[$key] ?? '')) * 2;
    }

    return $bytes;
}

/**
 * Insert one already-bounded row chunk.
 */
function ll_tools_wordset_category_search_insert_row_chunk(array $rows): bool {
    global $wpdb;

    if (empty($rows)) {
        return true;
    }

    $table = ll_tools_wordset_category_search_table_name();
    $placeholders = [];
    $params = [];
    foreach ($rows as $row) {
        $placeholders[] = '(%d, %s, %d, %d, %s, %s, %s, %s, %s, %s, %s)';
        $params[] = (int) ($row['wordset_id'] ?? 0);
        $params[] = ll_tools_wordset_category_search_sanitize_generation(
            $row['generation'] ?? ''
        );
        $params[] = (int) ($row['category_id'] ?? 0);
        $params[] = (int) ($row['word_id'] ?? 0);
        $params[] = (string) ($row['title_value'] ?? '');
        $params[] = (string) ($row['translation_value'] ?? '');
        $params[] = (string) ($row['title_normalized'] ?? '');
        $params[] = (string) ($row['translation_normalized'] ?? '');
        $params[] = (string) ($row['title_tokens'] ?? '');
        $params[] = (string) ($row['translation_tokens'] ?? '');
        $params[] = (string) ($row['updated_at'] ?? current_time('mysql', true));
    }

    $sql = "INSERT INTO {$table}
        (wordset_id, generation, category_id, word_id, title_value, translation_value,
         title_normalized, translation_normalized, title_tokens, translation_tokens, updated_at)
        VALUES " . implode(', ', $placeholders) . "
        ON DUPLICATE KEY UPDATE
            title_value = VALUES(title_value),
            translation_value = VALUES(translation_value),
            title_normalized = VALUES(title_normalized),
            translation_normalized = VALUES(translation_normalized),
            title_tokens = VALUES(title_tokens),
            translation_tokens = VALUES(translation_tokens),
            updated_at = VALUES(updated_at)";

    $wpdb->last_error = '';
    $result = $wpdb->query($wpdb->prepare($sql, $params));

    return $result !== false && $wpdb->last_error === '';
}

/**
 * Insert a materializer batch using both row-count and byte-size ceilings.
 */
function ll_tools_wordset_category_search_insert_rows(array $rows, ?array &$lock = null): bool {
    if (empty($rows)) {
        return true;
    }

    $max_rows = (int) apply_filters('ll_tools_wordset_category_search_insert_chunk_rows', 50);
    $max_rows = max(5, min(200, $max_rows));
    $max_bytes = (int) apply_filters('ll_tools_wordset_category_search_insert_chunk_bytes', 512 * 1024);
    $max_bytes = max(64 * 1024, min(2 * 1024 * 1024, $max_bytes));
    $chunk = [];
    $chunk_bytes = 0;

    $flush = static function () use (&$chunk, &$chunk_bytes, &$lock): bool {
        if (empty($chunk)) {
            return true;
        }
        if (is_array($lock) && !ll_tools_renew_wordset_category_search_lock($lock)) {
            return false;
        }
        if (!ll_tools_wordset_category_search_insert_row_chunk($chunk)) {
            return false;
        }
        $chunk = [];
        $chunk_bytes = 0;
        return true;
    };

    foreach ($rows as $row) {
        $row = is_array($row) ? $row : [];
        $row_bytes = ll_tools_wordset_category_search_estimate_row_bytes($row);
        if (
            !empty($chunk)
            && (count($chunk) >= $max_rows || ($chunk_bytes + $row_bytes) > $max_bytes)
        ) {
            if (!$flush()) {
                return false;
            }
        }
        $chunk[] = $row;
        $chunk_bytes += $row_bytes;
    }

    return $flush();
}

/**
 * Return an exponential retry delay for a transient materializer failure.
 */
function ll_tools_wordset_category_search_retry_delay(int $retry_count): int {
    $retry_count = max(1, min(20, $retry_count));
    $delay = min(HOUR_IN_SECONDS, 5 * (2 ** min(9, $retry_count - 1)));

    return max(5, (int) apply_filters(
        'll_tools_wordset_category_search_retry_delay',
        $delay,
        $retry_count
    ));
}

/**
 * Persist a fenced failure state and schedule only transient retries.
 *
 * @return array<string,mixed>
 */
function ll_tools_wordset_category_search_record_failure(
    int $wordset_id,
    array $state,
    string $signature,
    string $error_code,
    bool $terminal,
    ?array &$lock = null
): array {
    $retry_count = max(0, (int) ($state['retry_count'] ?? 0)) + 1;
    $delay = $terminal ? 0 : ll_tools_wordset_category_search_retry_delay($retry_count);
    $state['status'] = 'pending';
    $state['signature'] = $signature;
    $state['last_error'] = $error_code;
    $state['retry_count'] = $retry_count;
    $state['next_retry_at'] = $terminal ? 0 : time() + $delay;
    $state['terminal'] = $terminal ? 1 : 0;
    $state['completed_at'] = '';
    if (is_array($lock)) {
        $did_update = false;
        $state = ll_tools_wordset_category_search_update_owned_state(
            $wordset_id,
            $state,
            (string) ($state['generation'] ?? ''),
            $lock,
            $did_update
        );
        if (!$did_update) {
            return $state;
        }
    } else {
        $state = ll_tools_update_wordset_category_search_state($wordset_id, $state);
    }
    if (!$terminal) {
        ll_tools_schedule_wordset_category_search_rebuild($wordset_id, $delay);
    }

    return $state;
}

/**
 * Process exactly one bounded, keyset-paginated materializer batch.
 *
 * @return array<string,mixed>
 */
function ll_tools_wordset_category_search_process_rebuild_batch(int $wordset_id): array {
    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0) {
        return ll_tools_get_wordset_category_search_state($wordset_id);
    }
    if (!ll_tools_wordset_category_search_table_exists()) {
        delete_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_VERSION_OPTION);
        update_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_EXISTS_OPTION, '0', false);
        if (!ll_tools_maybe_upgrade_wordset_category_search_schema()) {
            $signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);
            return ll_tools_wordset_category_search_record_failure(
                $wordset_id,
                ll_tools_get_wordset_category_search_state($wordset_id),
                $signature,
                'schema_install_failed',
                false
            );
        }
    }

    $lock = ll_tools_acquire_wordset_category_search_lock($wordset_id);
    if (empty($lock['acquired'])) {
        return ll_tools_get_wordset_category_search_state($wordset_id);
    }

    try {
        $signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);
        $state = ll_tools_get_wordset_category_search_state($wordset_id);
        if (empty($lock['replaced']) && $state['signature'] === $signature) {
            if (!empty($state['terminal'])) {
                return $state;
            }
            if ((int) $state['next_retry_at'] > time()) {
                return $state;
            }
        }
        $must_reset = !empty($lock['replaced'])
            || (string) ($state['generation'] ?? '') === ''
            || $state['signature'] !== $signature
            || (
                $state['status'] === 'completed'
                && (string) ($state['published_generation'] ?? '') !== (string) ($state['generation'] ?? '')
            )
            || ($state['status'] === 'pending' && $state['last_id'] === 0);
        if ($must_reset) {
            $previous_generation = (string) ($state['generation'] ?? '');
            $state = ll_tools_wordset_category_search_begin_generation(
                $wordset_id,
                $signature,
                $lock
            );
            if (
                (string) ($state['generation'] ?? '') === ''
                || (string) ($state['signature'] ?? '') !== $signature
                || hash_equals(
                    ll_tools_wordset_category_search_sanitize_generation($previous_generation),
                    (string) ($state['generation'] ?? '')
                )
            ) {
                return $state;
            }
        }
        $generation = (string) ($state['generation'] ?? '');
        if (
            $state['status'] === 'completed'
            && $state['signature'] === $signature
            && $generation !== ''
            && hash_equals($generation, (string) ($state['published_generation'] ?? ''))
        ) {
            if (ll_tools_wordset_category_search_cleanup_old_generations(
                $wordset_id,
                $generation
            )) {
                ll_tools_schedule_wordset_category_search_rebuild($wordset_id);
            }
            return $state;
        }
        $state['status'] = 'running';
        $state['next_retry_at'] = 0;
        $state['terminal'] = 0;

        $batch_size = ll_tools_wordset_category_search_rebuild_batch_size();
        $batch_complete = true;
        $word_rows = ll_tools_wordset_category_search_get_word_batch(
            $wordset_id,
            (int) $state['last_id'],
            $batch_size,
            $batch_complete
        );
        if (!$batch_complete) {
            return ll_tools_wordset_category_search_record_failure(
                $wordset_id,
                $state,
                $signature,
                'word_batch_failed',
                false,
                $lock
            );
        }

        $has_more = count($word_rows) > $batch_size;
        if ($has_more) {
            $word_rows = array_slice($word_rows, 0, $batch_size);
        }
        if (empty($word_rows)) {
            $current_signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);
            if ($current_signature !== $signature) {
                $state = ll_tools_wordset_category_search_begin_generation(
                    $wordset_id,
                    $current_signature,
                    $lock
                );
                ll_tools_schedule_wordset_category_search_rebuild($wordset_id);
                return $state;
            }
            $state['status'] = 'completed';
            $state['published_generation'] = $generation;
            $state['completed_at'] = current_time('mysql', true);
            $state['last_error'] = '';
            $state['retry_count'] = 0;
            $state['next_retry_at'] = 0;
            $state['terminal'] = 0;
            $did_publish = false;
            $state = ll_tools_wordset_category_search_update_owned_state(
                $wordset_id,
                $state,
                $generation,
                $lock,
                $did_publish
            );
            if (
                $did_publish
                && ll_tools_wordset_category_search_cleanup_old_generations(
                    $wordset_id,
                    $generation
                )
            ) {
                ll_tools_schedule_wordset_category_search_rebuild($wordset_id);
            }
            return $state;
        }

        $word_ids = array_values(array_map(static function (array $row): int {
            return (int) $row['word_id'];
        }, $word_rows));
        $category_map_complete = true;
        $category_map_error = '';
        $category_map = ll_tools_wordset_category_search_get_category_map(
            $word_ids,
            $category_map_complete,
            $category_map_error
        );
        if (!$category_map_complete) {
            ll_tools_wordset_category_search_delete_generation_rows(
                $wordset_id,
                $generation
            );
            $state['last_id'] = 0;
            $state['processed'] = 0;
            return ll_tools_wordset_category_search_record_failure(
                $wordset_id,
                $state,
                $signature,
                $category_map_error !== '' ? $category_map_error : 'category_relationship_query_failed',
                $category_map_error === 'category_relationship_limit',
                $lock
            );
        }

        $insert_rows = [];
        foreach ($word_rows as $word_row) {
            $word_id = (int) $word_row['word_id'];
            $deepest_complete = true;
            $word_insert_rows = ll_tools_wordset_category_search_build_word_rows(
                $wordset_id, $generation, $word_row,
                (array) ($category_map[$word_id] ?? []),
                $deepest_complete
            );
            if (!$deepest_complete) {
                ll_tools_wordset_category_search_delete_generation_rows(
                    $wordset_id,
                    $generation
                );
                $state['last_id'] = 0;
                $state['processed'] = 0;
                return ll_tools_wordset_category_search_record_failure(
                    $wordset_id,
                    $state,
                    $signature,
                    'category_depth_failed',
                    false,
                    $lock
                );
            }

            array_push($insert_rows, ...$word_insert_rows);
        }

        if (!ll_tools_wordset_category_search_insert_rows($insert_rows, $lock)) {
            ll_tools_wordset_category_search_delete_generation_rows(
                $wordset_id,
                $generation
            );
            $state['last_id'] = 0;
            $state['processed'] = 0;
            return ll_tools_wordset_category_search_record_failure(
                $wordset_id,
                $state,
                $signature,
                'insert_failed',
                false,
                $lock
            );
        }

        $state['last_id'] = (int) end($word_ids);
        $state['processed'] += count($word_ids);
        $state['last_error'] = '';
        $state['retry_count'] = 0;
        $state['next_retry_at'] = 0;
        $state['terminal'] = 0;
        $current_signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);
        if ($current_signature !== $signature) {
            $state = ll_tools_wordset_category_search_begin_generation(
                $wordset_id,
                $current_signature,
                $lock
            );
            ll_tools_schedule_wordset_category_search_rebuild($wordset_id);
            return $state;
        }

        if ($has_more) {
            $state['status'] = 'running';
            $did_update = false;
            $state = ll_tools_wordset_category_search_update_owned_state(
                $wordset_id,
                $state,
                $generation,
                $lock,
                $did_update
            );
            if (!$did_update) {
                return $state;
            }
            ll_tools_schedule_wordset_category_search_rebuild($wordset_id);
            return $state;
        } else {
            $state['status'] = 'completed';
            $state['published_generation'] = $generation;
            $state['completed_at'] = current_time('mysql', true);
        }

        $did_publish = false;
        $state = ll_tools_wordset_category_search_update_owned_state(
            $wordset_id,
            $state,
            $generation,
            $lock,
            $did_publish
        );
        if (
            $did_publish
            && ll_tools_wordset_category_search_cleanup_old_generations(
                $wordset_id,
                $generation
            )
        ) {
            ll_tools_schedule_wordset_category_search_rebuild($wordset_id);
        }
        return $state;
    } finally {
        ll_tools_release_wordset_category_search_lock($lock);
    }
}

/**
 * Cron callback for one wordset materializer batch.
 */
function ll_tools_wordset_category_search_run_scheduled_rebuild($wordset_id): void {
    $state = ll_tools_wordset_category_search_process_rebuild_batch((int) $wordset_id);
    if (($state['status'] ?? '') === 'completed' || !empty($state['terminal'])) {
        return;
    }
    $delay = max(1, (int) ($state['next_retry_at'] ?? 0) - time());
    ll_tools_schedule_wordset_category_search_rebuild((int) $wordset_id, $delay);
}
add_action(
    LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
    'll_tools_wordset_category_search_run_scheduled_rebuild',
    10,
    1
);

/**
 * Verify that one completed generation is safe to expose to readers.
 */
function ll_tools_wordset_category_search_state_is_ready(
    int $wordset_id,
    string $signature,
    array $state
): bool {
    $generation = (string) ($state['generation'] ?? '');
    $published_generation = (string) ($state['published_generation'] ?? '');

    return ($state['status'] ?? '') === 'completed'
        && $generation !== ''
        && hash_equals($generation, $published_generation)
        && hash_equals($signature, (string) ($state['signature'] ?? ''))
        && hash_equals($signature, ll_tools_wordset_category_search_fresh_signature($wordset_id))
        && !ll_tools_wordset_category_search_lock_exists($wordset_id);
}

/**
 * Advance one bounded batch and report whether the wordset is query-ready.
 */
function ll_tools_wordset_category_search_ensure_ready(int $wordset_id): bool {
    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0 || !ll_tools_wordset_category_search_table_exists()) {
        return false;
    }

    $signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);
    $state = ll_tools_get_wordset_category_search_state($wordset_id);
    if (ll_tools_wordset_category_search_state_is_ready($wordset_id, $signature, $state)) {
        return true;
    }
    if (ll_tools_wordset_category_search_background_only()) {
        return false;
    }
    if (
        hash_equals($signature, (string) $state['signature'])
        && (!empty($state['terminal']) || (int) $state['next_retry_at'] > time())
    ) {
        return false;
    }

    $state = ll_tools_wordset_category_search_process_rebuild_batch($wordset_id);

    return ll_tools_wordset_category_search_state_is_ready(
        $wordset_id,
        $signature,
        $state
    );
}

/**
 * Report a deterministic build failure for the current source generation.
 */
function ll_tools_wordset_category_search_failure_is_terminal(int $wordset_id): bool {
    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0) {
        return false;
    }

    $state = ll_tools_get_wordset_category_search_state($wordset_id);
    $signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);

    return !empty($state['terminal'])
        && hash_equals($signature, (string) $state['signature']);
}

/**
 * Query a bounded number of durable rows for compatibility/index diagnostics.
 *
 * @return array<int,array<string,mixed>>
 */
function ll_tools_wordset_category_search_get_index_rows(
    int $wordset_id,
    array $allowed_category_ids,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $allowed_category_ids = array_values(array_filter(array_unique(array_map('intval', $allowed_category_ids)), static function (int $id): bool {
        return $id > 0;
    }));
    if ($wordset_id <= 0 || empty($allowed_category_ids)) {
        return [];
    }
    if (!ll_tools_wordset_category_search_ensure_ready($wordset_id)) {
        $complete = false;
        return [];
    }
    $source_signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);
    $read_state = ll_tools_get_wordset_category_search_state($wordset_id);
    $published_generation = (string) ($read_state['published_generation'] ?? '');
    if (!ll_tools_wordset_category_search_state_is_ready(
        $wordset_id,
        $source_signature,
        $read_state
    )) {
        $complete = false;
        return [];
    }

    $row_limit = (int) apply_filters('ll_tools_wordset_category_search_compatibility_row_limit', 5000);
    $row_limit = max(100, min(20000, $row_limit));
    $table = ll_tools_wordset_category_search_table_name();
    $rows = [];
    foreach (array_chunk($allowed_category_ids, 250) as $category_chunk) {
        $remaining = $row_limit - count($rows);
        if ($remaining < 0) {
            $complete = false;
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($category_chunk), '%d'));
        $sql = "
            SELECT category_id, word_id, title_value, translation_value
            FROM {$table}
            WHERE wordset_id = %d
              AND generation = %s
              AND category_id IN ({$placeholders})
            ORDER BY category_id ASC, word_id ASC
            LIMIT %d
        ";
        $wpdb->last_error = '';
        $chunk_rows = $wpdb->get_results($wpdb->prepare(
            $sql,
            array_merge(
                [$wordset_id, $published_generation],
                $category_chunk,
                [$remaining + 1]
            )
        ), ARRAY_A);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        $rows = array_merge($rows, (array) $chunk_rows);
        if (count($rows) > $row_limit) {
            $complete = false;
            return [];
        }
    }
    $final_state = ll_tools_get_wordset_category_search_state($wordset_id);
    if (
        !hash_equals(
            $source_signature,
            ll_tools_wordset_category_search_dependency_signature($wordset_id)
        )
        || !ll_tools_wordset_category_search_state_is_ready(
            $wordset_id,
            $source_signature,
            $final_state
        )
        || !hash_equals(
            $published_generation,
            (string) ($final_state['published_generation'] ?? '')
        )
    ) {
        $complete = false;
        return [];
    }

    return $rows;
}

/** Search stores the raw WP title and legacy translation, not the resolved quiz labels. */
function ll_tools_wordset_category_search_zza_field(int $wordset_id): string {
    if (!function_exists('ll_tools_zza_target_wordset') || !ll_tools_zza_target_wordset($wordset_id)) {
        return '';
    }
    return ll_tools_get_wordset_title_language_role([$wordset_id]) === 'translation' ? 'translation' : 'title';
}

/**
 * Query materialized category matches without hydrating the whole wordset.
 *
 * @return array<int,array<int,array<string,mixed>>>
 */
function ll_tools_wordset_category_search_query_matches(
    int $wordset_id,
    array $allowed_category_ids,
    string $query,
    int $per_category_limit = 1,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $allowed_category_ids = array_values(array_filter(array_unique(array_map('intval', $allowed_category_ids)), static function (int $id): bool {
        return $id > 0;
    }));
    if ($wordset_id <= 0 || empty($allowed_category_ids) || $query === '') {
        return [];
    }
    if (!ll_tools_wordset_category_search_ensure_ready($wordset_id)) {
        $complete = false;
        return [];
    }
    $source_signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);
    $read_state = ll_tools_get_wordset_category_search_state($wordset_id);
    $published_generation = (string) ($read_state['published_generation'] ?? '');
    if (!ll_tools_wordset_category_search_state_is_ready(
        $wordset_id,
        $source_signature,
        $read_state
    )) {
        $complete = false;
        return [];
    }

    $category_limit = (int) apply_filters('ll_tools_wordset_category_search_request_category_limit', 5000);
    $category_limit = max(100, min(10000, $category_limit));
    if (count($allowed_category_ids) > $category_limit) {
        $complete = false;
        return [];
    }

    $per_category_limit = max(0, min(25, $per_category_limit));
    $candidate_limit = $per_category_limit > 0
        ? max(4, min(100, $per_category_limit * 4))
        : 1;
    $table = ll_tools_wordset_category_search_table_name();
    $contains_like = '%' . $wpdb->esc_like($query) . '%';
    $exact_like = '% ' . $wpdb->esc_like($query) . ' %';
    $prefix_like = '% ' . $wpdb->esc_like($query) . '%';
    $whole_condition = $wpdb->prepare(
        '(title_normalized = %s OR translation_normalized = %s)',
        $query,
        $query
    );
    $exact_condition = $wpdb->prepare(
        '(title_tokens LIKE %s OR translation_tokens LIKE %s)',
        $exact_like,
        $exact_like
    );
    $prefix_condition = $wpdb->prepare(
        '(title_tokens LIKE %s OR translation_tokens LIKE %s)',
        $prefix_like,
        $prefix_like
    );
    // Both i spellings already fold in the index. An x also matches a literal ğ in
    // the Zazaki source, never an ordinary g or the Turkish side of the card.
    $zza_field = strpos($query, 'x') !== false ? ll_tools_wordset_category_search_zza_field($wordset_id) : '';
    $alias_condition = '';
    if ($zza_field !== '') {
        $column = $zza_field === 'title' ? 'title_value' : 'translation_value';
        $alias = "LOWER(REPLACE(REPLACE(REPLACE({$column}, 'ğ', 'x'), 'Ğ', 'X'), 'ı', 'i'))";
        $eligible = "title_value <> '' AND translation_value <> '' AND title_value <> translation_value
            AND (INSTR(BINARY {$column}, 'ğ') OR INSTR(BINARY {$column}, 'Ğ'))";
        $alias_condition = $wpdb->prepare(" OR ({$eligible} AND {$alias} LIKE %s)", $contains_like);
        $whole_condition .= $wpdb->prepare(" OR ({$eligible} AND {$alias} = %s)", $query);
    }
    $rank_expression = "CASE
        WHEN {$whole_condition} THEN 400
        WHEN {$exact_condition} THEN 300
        WHEN {$prefix_condition} THEN 200
        ELSE 100
    END";
    $grouped_rows = [];
    foreach (array_chunk($allowed_category_ids, 250) as $category_chunk) {
        $category_placeholders = implode(', ', array_fill(0, count($category_chunk), '%d'));
        $sql = "
            SELECT
                category_id,
                SUBSTRING_INDEX(
                    GROUP_CONCAT(word_id ORDER BY {$rank_expression} DESC, word_id ASC SEPARATOR ','),
                    ',',
                    %d
                ) AS candidate_word_ids
            FROM {$table}
            WHERE wordset_id = %d
              AND generation = %s
              AND category_id IN ({$category_placeholders})
              AND (title_normalized LIKE %s OR translation_normalized LIKE %s{$alias_condition})
            GROUP BY category_id
            ORDER BY category_id ASC
        ";

        $wpdb->last_error = '';
        $chunk_rows = $wpdb->get_results($wpdb->prepare(
            $sql,
            array_merge(
                [$candidate_limit, $wordset_id],
                [$published_generation],
                $category_chunk,
                [$contains_like, $contains_like]
            )
        ), ARRAY_A);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        $grouped_rows = array_merge($grouped_rows, (array) $chunk_rows);
    }

    $candidate_map = [];
    foreach ((array) $grouped_rows as $row) {
        $category_id = (int) ($row['category_id'] ?? 0);
        $ids = wp_parse_id_list((string) ($row['candidate_word_ids'] ?? ''));
        if ($category_id <= 0 || empty($ids)) {
            continue;
        }
        $candidate_map[$category_id] = array_fill_keys($ids, true);
    }
    if (empty($candidate_map)) {
        $final_state = ll_tools_get_wordset_category_search_state($wordset_id);
        if (
            !hash_equals(
                $source_signature,
                ll_tools_wordset_category_search_dependency_signature($wordset_id)
            )
            || !ll_tools_wordset_category_search_state_is_ready(
                $wordset_id,
                $source_signature,
                $final_state
            )
            || !hash_equals(
                $published_generation,
                (string) ($final_state['published_generation'] ?? '')
            )
        ) {
            $complete = false;
        }
        return [];
    }
    if ($per_category_limit === 0) {
        $final_state = ll_tools_get_wordset_category_search_state($wordset_id);
        if (
            !hash_equals(
                $source_signature,
                ll_tools_wordset_category_search_dependency_signature($wordset_id)
            )
            || !ll_tools_wordset_category_search_state_is_ready(
                $wordset_id,
                $source_signature,
                $final_state
            )
            || !hash_equals(
                $published_generation,
                (string) ($final_state['published_generation'] ?? '')
            )
        ) {
            $complete = false;
            return [];
        }
        return array_fill_keys(array_keys($candidate_map), []);
    }

    $detail_rows = [];
    foreach (array_chunk($candidate_map, 100, true) as $candidate_chunk) {
        $pair_clauses = [];
        $params = [$wordset_id, $published_generation];
        foreach ($candidate_chunk as $category_id => $word_lookup) {
            $word_ids = array_values(array_filter(array_map('intval', array_keys((array) $word_lookup))));
            if (empty($word_ids)) {
                continue;
            }
            $word_placeholders = implode(', ', array_fill(0, count($word_ids), '%d'));
            $pair_clauses[] = "(category_id = %d AND word_id IN ({$word_placeholders}))";
            $params[] = (int) $category_id;
            array_push($params, ...$word_ids);
        }
        if (empty($pair_clauses)) {
            continue;
        }
        $sql = "
            SELECT category_id, word_id, title_value, translation_value
            FROM {$table}
            WHERE wordset_id = %d
              AND generation = %s
              AND (" . implode(' OR ', $pair_clauses) . ")
            ORDER BY category_id ASC, word_id ASC
        ";
        $wpdb->last_error = '';
        $chunk_rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        $detail_rows = array_merge($detail_rows, (array) $chunk_rows);
    }

    $matches = [];
    foreach ((array) $detail_rows as $row) {
        $category_id = (int) ($row['category_id'] ?? 0);
        $word_id = (int) ($row['word_id'] ?? 0);
        if ($category_id <= 0 || $word_id <= 0 || empty($candidate_map[$category_id][$word_id])) {
            continue;
        }

        $title = function_exists('ll_tools_wordset_page_normalize_search_text')
            ? ll_tools_wordset_page_normalize_search_text((string) ($row['title_value'] ?? ''))
            : trim((string) ($row['title_value'] ?? ''));
        $translation = function_exists('ll_tools_wordset_page_normalize_search_text')
            ? ll_tools_wordset_page_normalize_search_text((string) ($row['translation_value'] ?? ''))
            : trim((string) ($row['translation_value'] ?? ''));
        $title_rank = function_exists('ll_tools_wordset_page_category_search_text_match_rank')
            ? ll_tools_wordset_page_category_search_text_match_rank($title, $query)
            : 100;
        $translation_rank = function_exists('ll_tools_wordset_page_category_search_text_match_rank')
            ? ll_tools_wordset_page_category_search_text_match_rank($translation, $query)
            : 100;
        if ($zza_field !== '' && $title !== '' && $translation !== '' && $title !== $translation) {
            $target = $zza_field === 'title' ? $title : $translation;
            $alias_rank = ll_tools_wordset_page_category_search_text_match_rank(ll_tools_zza_bedirxan($target), $query);
            if ($zza_field === 'title') {
                $title_rank = max($title_rank, $alias_rank);
            } else {
                $translation_rank = max($translation_rank, $alias_rank);
            }
        }
        $rank = max($title_rank, $translation_rank);
        if ($rank <= 0) {
            continue;
        }
        $matches[$category_id][] = [
            'id' => $word_id,
            'title' => $title,
            'translation' => $translation,
            'match_rank' => $rank,
            'match_field' => $title_rank >= $translation_rank ? 'title' : 'translation',
            'image' => '',
        ];
    }

    foreach ($matches as $category_id => $word_matches) {
        usort($word_matches, static function (array $left, array $right): int {
            $rank_compare = ((int) ($right['match_rank'] ?? 0)) <=> ((int) ($left['match_rank'] ?? 0));
            if ($rank_compare !== 0) {
                return $rank_compare;
            }
            return ((int) ($left['id'] ?? 0)) <=> ((int) ($right['id'] ?? 0));
        });
        $matches[$category_id] = array_slice($word_matches, 0, $per_category_limit);
    }

    $final_state = ll_tools_get_wordset_category_search_state($wordset_id);
    if (
        !hash_equals(
            $source_signature,
            ll_tools_wordset_category_search_dependency_signature($wordset_id)
        )
        || !ll_tools_wordset_category_search_state_is_ready(
            $wordset_id,
            $source_signature,
            $final_state
        )
        || !hash_equals(
            $published_generation,
            (string) ($final_state['published_generation'] ?? '')
        )
    ) {
        $complete = false;
        return [];
    }

    return $matches;
}

/**
 * Remove at most one ordinary cleanup-sized batch for a deleted wordset.
 *
 * @return array{success:bool,deleted:int,complete:bool}
 */
function ll_tools_wordset_category_search_delete_deleted_wordset_row_batch(int $wordset_id): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0 || !ll_tools_wordset_category_search_table_exists()) {
        return ['success' => true, 'deleted' => 0, 'complete' => true];
    }

    $limit = max(50, min(2000, (int) apply_filters(
        'll_tools_wordset_category_search_cleanup_row_limit',
        500
    )));
    $wpdb->last_error = '';
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM " . ll_tools_wordset_category_search_table_name() . "
         WHERE wordset_id = %d
         LIMIT %d",
        $wordset_id,
        $limit
    ));
    if ($deleted === false || $wpdb->last_error !== '') {
        return ['success' => false, 'deleted' => 0, 'complete' => false];
    }

    $deleted = max(0, (int) $deleted);
    return [
        'success' => true,
        'deleted' => $deleted,
        'complete' => $deleted < $limit,
    ];
}

/**
 * Continue bounded row cleanup after a wordset and its coordinator are gone.
 */
function ll_tools_wordset_category_search_run_deleted_wordset_cleanup(int $wordset_id): void {
    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0) {
        return;
    }

    $args = [$wordset_id];
    wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK, $args);
    delete_option(ll_tools_wordset_category_search_state_option($wordset_id));
    delete_option(ll_tools_wordset_category_search_lock_option($wordset_id));
    delete_option(ll_tools_wordset_category_search_source_epoch_option($wordset_id));
    wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);

    $result = ll_tools_wordset_category_search_delete_deleted_wordset_row_batch($wordset_id);
    if (!empty($result['complete'])) {
        return;
    }
    if (!wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK, $args)) {
        wp_schedule_single_event(
            time() + MINUTE_IN_SECONDS,
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK,
            $args
        );
    }
}
add_action(
    LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK,
    'll_tools_wordset_category_search_run_deleted_wordset_cleanup',
    10,
    1
);

/**
 * Remove coordinator state immediately, then start bounded durable-row cleanup.
 */
function ll_tools_wordset_category_search_cleanup_deleted_wordset(
    $term_id,
    $term_taxonomy_id,
    $taxonomy
): void {
    unset($term_taxonomy_id);
    if ((string) $taxonomy !== 'wordset') {
        return;
    }

    ll_tools_wordset_category_search_run_deleted_wordset_cleanup(max(0, (int) $term_id));
}
add_action(
    'delete_term',
    'll_tools_wordset_category_search_cleanup_deleted_wordset',
    10,
    3
);
