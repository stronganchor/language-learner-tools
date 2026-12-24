<?php
if (!defined('WPINC')) { die; }
require_once __DIR__ . '/../lib/mutation-job-state.php';

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION', 'll_tools_dictionary_import_active_job');
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_JOB_OPTION_PREFIX')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_JOB_OPTION_PREFIX', 'll_tools_dictionary_import_job_');
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_LOCK_OPTION_PREFIX')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_LOCK_OPTION_PREFIX', 'll_tools_dictionary_import_lock_');
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_LAST_JOB_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_LAST_JOB_META_KEY', 'll_tools_dictionary_import_last_job_id');
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_LOCK_TTL')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_LOCK_TTL', 5 * MINUTE_IN_SECONDS);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS', 200);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS', 25);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_BYTES')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_BYTES', 128 * MB_IN_BYTES);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_ROWS')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_ROWS', 250000);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_ROW_BYTES')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_ROW_BYTES', 512 * KB_IN_BYTES);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_PREPARED_ROW_BYTES')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_PREPARED_ROW_BYTES', MB_IN_BYTES);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_SPOOL_BUCKET_COUNT')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_SPOOL_BUCKET_COUNT', 64);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_BUCKET_BYTES')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_BUCKET_BYTES', 16 * MB_IN_BYTES);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_SPOOL_BYTES')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_SPOOL_BYTES', 512 * MB_IN_BYTES);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_GROUP_ROWS')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_GROUP_ROWS', 10000);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_GROUP_BYTES')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_GROUP_BYTES', 4 * MB_IN_BYTES);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_CHUNK_BYTES')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_CHUNK_BYTES', 4 * MB_IN_BYTES);
}

if (!defined('LL_TOOLS_DICTIONARY_IMPORT_MAX_SOURCE_UPDATES')) {
    define('LL_TOOLS_DICTIONARY_IMPORT_MAX_SOURCE_UPDATES', 1000);
}

/**
 * Capability required for dictionary import tools.
 */
function ll_tools_get_dictionary_import_capability(): string {
    return (string) apply_filters('ll_tools_dictionary_import_capability', 'manage_options');
}

function ll_tools_current_user_can_dictionary_import(): bool {
    return current_user_can(ll_tools_get_dictionary_import_capability());
}

/**
 * Register the dictionary manager admin page.
 */
function ll_tools_register_dictionary_import_page(): void {
    add_management_page(
        __('LL Dictionary Manager', 'll-tools-text-domain'),
        __('LL Dictionary Manager', 'll-tools-text-domain'),
        ll_tools_get_dictionary_import_capability(),
        'll-dictionary-import',
        'll_tools_render_dictionary_import_page'
    );
}
add_action('admin_menu', 'll_tools_register_dictionary_import_page');
add_action('admin_post_ll_tools_dictionary_export_snapshot', 'll_tools_dictionary_handle_export_snapshot');

/**
 * Return all word sets for importer dropdowns.
 *
 * @return WP_Term[]
 */
function ll_tools_dictionary_import_get_wordsets(): array {
    $terms = get_terms([
        'taxonomy' => 'wordset',
        'hide_empty' => false,
        'orderby' => 'name',
        'order' => 'ASC',
    ]);

    return is_wp_error($terms) ? [] : $terms;
}

/**
 * Resolve bounded resource limits for TSV job preparation.
 *
 * Filters may lower limits for constrained environments, but cannot raise the
 * hard production ceilings.
 *
 * @param array<string,mixed> $options
 * @return array<string,int>
 */
function ll_tools_dictionary_import_get_resource_limits(array $options = []): array {
    $hard_limits = [
        'max_file_bytes' => LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_BYTES,
        'max_rows' => LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_ROWS,
        'max_row_bytes' => LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_ROW_BYTES,
        'max_prepared_row_bytes' => LL_TOOLS_DICTIONARY_IMPORT_MAX_PREPARED_ROW_BYTES,
        'bucket_count' => LL_TOOLS_DICTIONARY_IMPORT_SPOOL_BUCKET_COUNT,
        'max_bucket_bytes' => LL_TOOLS_DICTIONARY_IMPORT_MAX_BUCKET_BYTES,
        'max_spool_bytes' => LL_TOOLS_DICTIONARY_IMPORT_MAX_SPOOL_BYTES,
        'max_group_rows' => LL_TOOLS_DICTIONARY_IMPORT_MAX_GROUP_ROWS,
        'max_group_bytes' => LL_TOOLS_DICTIONARY_IMPORT_MAX_GROUP_BYTES,
        'max_chunk_bytes' => LL_TOOLS_DICTIONARY_IMPORT_MAX_CHUNK_BYTES,
        'max_source_updates' => LL_TOOLS_DICTIONARY_IMPORT_MAX_SOURCE_UPDATES,
    ];
    $requested = apply_filters('ll_tools_dictionary_import_resource_limits', $hard_limits, $options);
    $requested = is_array($requested) ? $requested : [];
    $limits = [];

    foreach ($hard_limits as $key => $hard_limit) {
        $limits[$key] = max(1, min($hard_limit, (int) ($requested[$key] ?? $hard_limit)));
    }

    return $limits;
}

/**
 * Stream parsed TSV rows to a callback without retaining the complete upload.
 *
 * @param callable(array<string,string>,int):mixed $consume_row
 * @param array<string,mixed>                      $options
 * @return array{rows_total:int,file_bytes:int}|WP_Error
 */
function ll_tools_dictionary_import_stream_tsv_file(string $file_path, callable $consume_row, array $options = []) {
    $file_path = trim($file_path);
    if ($file_path === '' || !is_readable($file_path)) {
        return new WP_Error('ll_tools_dictionary_file_unreadable', __('Could not read the uploaded TSV file.', 'll-tools-text-domain'));
    }

    $limits = ll_tools_dictionary_import_get_resource_limits($options);
    clearstatcache(true, $file_path);
    $file_size = filesize($file_path);
    if ($file_size !== false && $file_size > $limits['max_file_bytes']) {
        return new WP_Error('ll_tools_dictionary_file_too_large', __('The uploaded TSV file exceeds the allowed size.', 'll-tools-text-domain'));
    }

    $handle = fopen($file_path, 'rb');
    if ($handle === false) {
        return new WP_Error('ll_tools_dictionary_file_open_failed', __('Could not open the uploaded TSV file.', 'll-tools-text-domain'));
    }

    $line_number = 0;
    $rows_total = 0;
    $bytes_read = 0;
    $header = [];

    // Consume an optional UTF-8 BOM before CSV interprets a quoted first field.
    if (fread($handle, 3) !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    while (true) {
        $record_start = ftell($handle);
        $data = fgetcsv($handle, $limits['max_row_bytes'] + 1, "\t", '"', '\\');
        if ($data === false) {
            break;
        }

        $record_end = ftell($handle);
        if ($record_end !== false) {
            $bytes_read = max($bytes_read, $record_end);
            if ($bytes_read > $limits['max_file_bytes']) {
                fclose($handle);
                return new WP_Error('ll_tools_dictionary_file_too_large', __('The uploaded TSV file exceeds the allowed size.', 'll-tools-text-domain'));
            }
            if ($record_start !== false && ($record_end - $record_start) > $limits['max_row_bytes']) {
                fclose($handle);
                return new WP_Error('ll_tools_dictionary_row_too_large', __('A TSV row exceeds the allowed size.', 'll-tools-text-domain'));
            }
        }

        $line_number++;
        if (!is_array($data)) {
            continue;
        }

        $data = array_map(static function ($value): string {
            return trim((string) $value);
        }, $data);

        if ($line_number === 1) {
            $possible_header = array_map(static function (string $value): string {
                $value = strtolower(trim($value));
                $value = preg_replace('/\s+/', '_', $value) ?? $value;
                return trim($value, '_');
            }, $data);
            $looks_like_header = in_array('entry', $possible_header, true)
                || in_array('headword', $possible_header, true)
                || in_array('headword_zza', $possible_header, true)
                || in_array('sense_guid', $possible_header, true)
                || in_array('entry_guid', $possible_header, true)
                || in_array('definition', $possible_header, true)
                || in_array('gender_number', $possible_header, true)
                || in_array('entry_type', $possible_header, true)
                || in_array('page_number', $possible_header, true)
                || count(array_filter($possible_header, static function (string $column): bool {
                    return strpos($column, 'definition_full_') === 0
                        || strpos($column, 'definition_') === 0
                        || strpos($column, 'gloss_') === 0
                        || strpos($column, 'translation_') === 0
                        || strpos($column, 'reversal_') === 0;
                })) > 0;
            if ($looks_like_header) {
                $header = $possible_header;
                continue;
            }
        }

        if (count($data) < 1) {
            continue;
        }

        if (!empty($header)) {
            $row = [];
            foreach ($header as $index => $column_name) {
                if ($column_name === '') {
                    continue;
                }
                $row[$column_name] = (string) ($data[$index] ?? '');
            }
        } else {
            $row = [
                'entry' => (string) ($data[0] ?? ''),
                'definition' => (string) ($data[1] ?? ''),
                'gender_number' => (string) ($data[2] ?? ''),
                'entry_type' => (string) ($data[3] ?? ''),
                'parent' => (string) ($data[4] ?? ''),
                'needs_review' => (string) ($data[5] ?? ''),
                'page_number' => (string) ($data[6] ?? ''),
            ];
        }

        $rows_total++;
        if ($rows_total > $limits['max_rows']) {
            fclose($handle);
            return new WP_Error('ll_tools_dictionary_too_many_rows', __('The uploaded TSV file contains too many rows.', 'll-tools-text-domain'));
        }

        $consume_result = $consume_row($row, $rows_total);
        if (is_wp_error($consume_result)) {
            fclose($handle);
            return $consume_result;
        }
    }

    fclose($handle);

    return [
        'rows_total' => $rows_total,
        'file_bytes' => $file_size !== false ? (int) $file_size : $bytes_read,
    ];
}

/**
 * Parse a TSV file into import rows for compatibility with direct callers.
 *
 * Resumable upload jobs use ll_tools_dictionary_import_stream_tsv_file()
 * directly so large files are never accumulated in one PHP array.
 *
 * @return array<int,array<string,string>>|WP_Error
 */
function ll_tools_dictionary_parse_tsv_file(string $file_path): array|WP_Error {
    $rows = [];
    $stream_result = ll_tools_dictionary_import_stream_tsv_file(
        $file_path,
        static function (array $row) use (&$rows): void {
            $rows[] = $row;
        }
    );
    if (is_wp_error($stream_result)) {
        return $stream_result;
    }

    return $rows;
}

/**
 * Return a clean default import summary structure.
 *
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_default_summary(int $rows_total = 0): array {
    return [
        'rows_total' => max(0, $rows_total),
        'rows_grouped' => 0,
        'rows_skipped_empty' => 0,
        'entries_created' => 0,
        'entries_updated' => 0,
        'entries_deleted' => 0,
        'sources_updated' => 0,
        'sources_replaced' => 0,
        'entry_ids' => [],
        'errors' => [],
        'error_count' => 0,
    ];
}

/**
 * Count how many dictionary entries were touched for one import summary.
 */
function ll_tools_dictionary_import_get_summary_touched_count(array $summary): int {
    return max(0, (int) ($summary['entries_created'] ?? 0))
        + max(0, (int) ($summary['entries_updated'] ?? 0));
}

/**
 * Keep long-running job summaries compact so AJAX payloads stay stable.
 *
 * @param array<string,mixed> $summary
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_normalize_summary(array $summary): array {
    $entry_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($summary['entry_ids'] ?? [])))));
    if (count($entry_ids) > LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS) {
        $entry_ids = array_slice($entry_ids, -LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS);
    }
    $summary['entry_ids'] = $entry_ids;

    $errors = array_values(array_unique(array_filter(array_map('strval', (array) ($summary['errors'] ?? [])))));
    $existing_error_count = max(
        0,
        (int) ($summary['error_count'] ?? 0),
        count($errors)
    );
    if (count($errors) > LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS) {
        $errors = array_slice($errors, -LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS);
    }
    $summary['errors'] = $errors;
    $summary['error_count'] = $existing_error_count;

    return $summary;
}

/**
 * Merge one batch summary into an aggregate summary.
 *
 * @param array<string,mixed> $summary
 * @param array<string,mixed> $batch_summary
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_merge_summary(array $summary, array $batch_summary): array {
    $summary = ll_tools_dictionary_import_normalize_summary($summary);
    $batch_summary = ll_tools_dictionary_import_normalize_summary($batch_summary);

    foreach (['rows_grouped', 'rows_skipped_empty', 'entries_created', 'entries_updated', 'entries_deleted', 'sources_updated', 'sources_replaced'] as $key) {
        $summary[$key] = (int) ($summary[$key] ?? 0) + (int) ($batch_summary[$key] ?? 0);
    }

    $merged_entry_ids = array_values(array_unique(array_filter(array_merge(
        array_map('intval', (array) ($summary['entry_ids'] ?? [])),
        array_map('intval', (array) ($batch_summary['entry_ids'] ?? []))
    ))));
    if (count($merged_entry_ids) > LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS) {
        $merged_entry_ids = array_slice($merged_entry_ids, -LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS);
    }
    $summary['entry_ids'] = $merged_entry_ids;

    $existing_error_count = max(
        0,
        (int) ($summary['error_count'] ?? 0),
        count((array) ($summary['errors'] ?? []))
    );
    $batch_error_count = max(
        0,
        (int) ($batch_summary['error_count'] ?? 0),
        count((array) ($batch_summary['errors'] ?? []))
    );
    $merged_errors = array_values(array_filter(array_unique(array_merge(
        array_map('strval', (array) ($summary['errors'] ?? [])),
        array_map('strval', (array) ($batch_summary['errors'] ?? []))
    ))));
    if (count($merged_errors) > LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS) {
        $merged_errors = array_slice($merged_errors, -LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS);
    }
    $summary['errors'] = $merged_errors;
    $summary['error_count'] = $existing_error_count + $batch_error_count;

    return $summary;
}

/**
 * Render one import summary notice.
 *
 * @param array<string,mixed> $summary
 */
function ll_tools_get_dictionary_import_summary_html(array $summary, string $heading): string {
    $summary = ll_tools_dictionary_import_normalize_summary($summary);
    $entries_created = (int) ($summary['entries_created'] ?? 0);
    $entries_updated = (int) ($summary['entries_updated'] ?? 0);
    $rows_total = (int) ($summary['rows_total'] ?? 0);
    $rows_grouped = (int) ($summary['rows_grouped'] ?? 0);
    $rows_skipped_empty = (int) ($summary['rows_skipped_empty'] ?? 0);
    $touched_entries = ll_tools_dictionary_import_get_summary_touched_count($summary);
    $errors = array_values(array_filter(array_map('strval', (array) ($summary['errors'] ?? []))));
    $error_count = max((int) ($summary['error_count'] ?? 0), count($errors));

    ob_start();
    $notice_class = empty($errors) ? 'notice-success' : 'notice-warning';
    echo '<div class="notice ' . esc_attr($notice_class) . '"><p><strong>' . esc_html($heading) . '</strong></p>';
    echo '<p>' . esc_html(sprintf(
        /* translators: 1: total processed rows, 2: grouped entry count, 3: created entries, 4: updated entries */
        __('Processed %1$d rows into %2$d dictionary headwords. Created: %3$d. Updated: %4$d.', 'll-tools-text-domain'),
        $rows_total,
        $rows_grouped,
        $entries_created,
        $entries_updated
    )) . '</p>';

    if ($rows_skipped_empty > 0) {
        echo '<p>' . esc_html(sprintf(
            /* translators: %d: skipped empty rows */
            __('Skipped empty rows: %d.', 'll-tools-text-domain'),
            $rows_skipped_empty
        )) . '</p>';
    }

    if ($touched_entries > 0) {
        echo '<p>' . esc_html(sprintf(
            /* translators: %d: count of touched dictionary entries */
            _n('%d dictionary entry was touched.', '%d dictionary entries were touched.', $touched_entries, 'll-tools-text-domain'),
            $touched_entries
        )) . '</p>';
    }

    if (!empty($errors)) {
        echo '<p>' . esc_html__('Some rows could not be imported:', 'll-tools-text-domain') . '</p><ul style="list-style:disc;padding-left:20px;">';
        foreach (array_slice($errors, 0, 8) as $error) {
            echo '<li>' . esc_html($error) . '</li>';
        }
        if ($error_count > 8) {
            echo '<li>' . esc_html(sprintf(
                /* translators: %d: number of additional hidden errors */
                __('%d more errors not shown.', 'll-tools-text-domain'),
                $error_count - 8
            )) . '</li>';
        }
        echo '</ul>';
    }

    echo '</div>';

    return (string) ob_get_clean();
}

/**
 * Render one import summary notice.
 *
 * @param array<string,mixed> $summary
 */
function ll_tools_render_dictionary_import_summary(array $summary, string $heading): void {
    echo ll_tools_get_dictionary_import_summary_html($summary, $heading);
}

function ll_tools_dictionary_handle_export_snapshot(): void {
    if (!ll_tools_current_user_can_dictionary_import()) {
        wp_die(__('You do not have permission to export the dictionary snapshot.', 'll-tools-text-domain'));
    }

    check_admin_referer('ll_tools_dictionary_export_snapshot', 'll_dictionary_export_snapshot_nonce');

    $snapshot = ll_tools_dictionary_build_snapshot();
    $json = ll_tools_dictionary_encode_snapshot($snapshot);
    if (is_wp_error($json)) {
        wp_die(esc_html($json->get_error_message()));
    }

    $filename = sprintf(
        'll-tools-dictionary-%s.json',
        gmdate('Ymd-His')
    );

    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
    header('Content-Length: ' . strlen($json));

    echo $json;
    exit;
}

function ll_tools_dictionary_import_generate_job_id(): string {
    return wp_generate_password(12, false, false) . '-' . time();
}

function ll_tools_dictionary_import_get_active_job_id(): string {
    return sanitize_text_field((string) get_option(LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION, ''));
}

function ll_tools_dictionary_import_set_active_job_id(string $job_id): void {
    update_option(LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION, sanitize_text_field($job_id), false);
}

function ll_tools_dictionary_import_clear_active_job_id(string $job_id = ''): void {
    if ($job_id === '') {
        delete_option(LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION);
        return;
    }
    global $wpdb;
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = %s",
        LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION,
        $job_id
    ));
    wp_cache_delete(LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION, 'options');
    if ($deleted === 1) {
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
        do_action('delete_option_' . LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION, LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION);
        do_action('deleted_option', LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION);
    }
}

function ll_tools_dictionary_import_get_last_job_id(int $user_id = 0): string {
    $user_id = $user_id > 0 ? $user_id : get_current_user_id();
    if ($user_id <= 0) {
        return '';
    }

    return sanitize_text_field((string) get_user_meta($user_id, LL_TOOLS_DICTIONARY_IMPORT_LAST_JOB_META_KEY, true));
}

function ll_tools_dictionary_import_set_last_job_id(string $job_id, int $user_id = 0): void {
    $user_id = $user_id > 0 ? $user_id : get_current_user_id();
    if ($user_id <= 0) {
        return;
    }

    update_user_meta($user_id, LL_TOOLS_DICTIONARY_IMPORT_LAST_JOB_META_KEY, sanitize_text_field($job_id));
}

function ll_tools_dictionary_import_get_job_option_key(string $job_id): string {
    return LL_TOOLS_DICTIONARY_IMPORT_JOB_OPTION_PREFIX . sanitize_key(str_replace('-', '_', $job_id));
}

/**
 * @return array<string,mixed>|null
 */
function ll_tools_dictionary_import_get_job(string $job_id): ?array {
    $job_id = trim(sanitize_text_field($job_id));
    if ($job_id === '') {
        return null;
    }

    $job = get_option(ll_tools_dictionary_import_get_job_option_key($job_id), null);
    return is_array($job) ? $job : null;
}

/**
 * @param array<string,mixed> $job
 */
function ll_tools_dictionary_import_save_job(string $job_id, array $job): array {
    $job['id'] = $job_id;
    if (isset($job['summary']) && is_array($job['summary'])) {
        $job['summary'] = ll_tools_dictionary_import_normalize_summary($job['summary']);
    }
    $job['updated_at'] = time();
    update_option(ll_tools_dictionary_import_get_job_option_key($job_id), $job, false);

    return $job;
}

function ll_tools_dictionary_import_get_lock_option_key(string $job_id): string {
    return LL_TOOLS_DICTIONARY_IMPORT_LOCK_OPTION_PREFIX . sanitize_key(str_replace('-', '_', $job_id));
}

function ll_tools_dictionary_import_claim_job_lock(string $job_id) {
    $job_id = trim(sanitize_text_field($job_id));
    if ($job_id === '') {
        return new WP_Error('ll_tools_dictionary_import_job_missing', __('The requested import job could not be found.', 'll-tools-text-domain'), ['status' => 404]);
    }

    $option_key = ll_tools_dictionary_import_get_lock_option_key($job_id);
    $lease = ll_tools_mutation_job_acquire('dictionary-import', $option_key);
    if (is_wp_error($lease)) {
        return $lease;
    }
    $existing = ll_tools_mutation_job_read_option($option_key);
    // Respect a worker that started before this upgrade. New workers hold
    // connection ownership even if one batch outlasts the old option TTL.
    if (is_wp_error($existing) || (is_array($existing) && empty($existing['owner'])
        && (int) ($existing['acquired_at'] ?? 0) + LL_TOOLS_DICTIONARY_IMPORT_LOCK_TTL > time())) {
        ll_tools_mutation_job_release($lease);
        return is_wp_error($existing) ? $existing : new WP_Error('ll_tools_mutation_job_locked', __('This job is already processing. Wait and retry.', 'll-tools-text-domain'), ['status' => 429]);
    }
    $lock = [
        'job_id' => $job_id,
        'acquired_at' => time(),
        'owner' => $lease['token'],
    ];
    $saved = ll_tools_mutation_job_write_option($option_key, $lock, $lease, $existing ?? false);
    if (is_wp_error($saved)) {
        ll_tools_mutation_job_release($lease);
        return $saved;
    }
    $GLOBALS['ll_tools_dictionary_import_locks'][$option_key] = ['lease' => $lease, 'lock' => $lock];
    return $lease;
}

function ll_tools_dictionary_import_acquire_job_lock(string $job_id): bool {
    return !is_wp_error(ll_tools_dictionary_import_claim_job_lock($job_id));
}

function ll_tools_dictionary_import_release_job_lock(string $job_id, ?array $lease = null): void {
    $option_key = ll_tools_dictionary_import_get_lock_option_key($job_id);
    $owned = $GLOBALS['ll_tools_dictionary_import_locks'][$option_key] ?? null;
    if (!is_array($owned) || ($lease !== null && $owned['lease'] !== $lease)) {
        return;
    }
    unset($GLOBALS['ll_tools_dictionary_import_locks'][$option_key]);
    try {
        ll_tools_mutation_job_delete_option($option_key, $owned['lock'], $owned['lease']);
    } finally {
        ll_tools_mutation_job_release($owned['lease']);
    }
}

/**
 * Recover the most recently-updated running job when the active pointer was lost.
 *
 * @return array<string,mixed>|null
 */
function ll_tools_dictionary_import_find_orphaned_running_job(?WP_Error &$read_error = null): ?array {
    global $wpdb;

    $like = $wpdb->esc_like(LL_TOOLS_DICTIONARY_IMPORT_JOB_OPTION_PREFIX) . '%';
    $checkpoints = $wpdb->get_col($wpdb->prepare(
        "SELECT option_value
         FROM {$wpdb->options}
         WHERE option_name LIKE %s AND option_value LIKE %s
         ORDER BY option_id DESC",
        $like,
        '%' . $wpdb->esc_like(serialize('status') . serialize('running')) . '%'
    ));
    if ($wpdb->last_error !== '') {
        $read_error = new WP_Error('ll_tools_mutation_job_storage_failed', __('The job state could not be read from storage.', 'll-tools-text-domain'), ['status' => 503]);
        return null;
    }

    $candidate = null;
    $candidate_updated_at = -1;

    foreach ((array) $checkpoints as $checkpoint) {
        $job = maybe_unserialize($checkpoint);
        if (!is_array($job) || sanitize_key((string) ($job['status'] ?? '')) !== 'running') {
            continue;
        }

        $updated_at = max(
            0,
            (int) ($job['updated_at'] ?? 0),
            (int) ($job['created_at'] ?? 0)
        );
        if ($candidate !== null && $updated_at < $candidate_updated_at) {
            continue;
        }

        $candidate = $job;
        $candidate_updated_at = $updated_at;
    }

    if (!is_array($candidate)) {
        return null;
    }

    $job_id = sanitize_text_field((string) ($candidate['id'] ?? ''));
    if ($job_id !== '') {
        ll_tools_dictionary_import_set_active_job_id($job_id);
        ll_tools_dictionary_import_set_last_job_id($job_id);
    }

    return $candidate;
}

/**
 * Return the current running job, recovering orphaned jobs when possible.
 *
 * @return array<string,mixed>|null
 */
function ll_tools_dictionary_import_get_running_job(?WP_Error &$read_error = null): ?array {
    $active_job_id = ll_tools_mutation_job_read_option(LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION);
    if (is_wp_error($active_job_id)) {
        $read_error = $active_job_id;
        return null;
    }
    if (is_string($active_job_id) && $active_job_id !== '') {
        $active_job = ll_tools_mutation_job_read_option(ll_tools_dictionary_import_get_job_option_key($active_job_id));
        if (is_wp_error($active_job)) {
            $read_error = $active_job;
            return null;
        }
        if (is_array($active_job) && sanitize_key((string) ($active_job['status'] ?? '')) === 'running') {
            return $active_job;
        }

        ll_tools_dictionary_import_clear_active_job_id($active_job_id);
    }

    $last_job_id = ll_tools_dictionary_import_get_last_job_id();
    if ($last_job_id !== '') {
        $last_job = ll_tools_mutation_job_read_option(ll_tools_dictionary_import_get_job_option_key($last_job_id));
        if (is_wp_error($last_job)) {
            $read_error = $last_job;
            return null;
        }
        if (is_array($last_job) && sanitize_key((string) ($last_job['status'] ?? '')) === 'running') {
            ll_tools_dictionary_import_set_active_job_id($last_job_id);
            return $last_job;
        }
    }

    return ll_tools_dictionary_import_find_orphaned_running_job($read_error);
}

function ll_tools_dictionary_import_get_base_dir(): string {
    $upload_dir = wp_get_upload_dir();
    $base_dir = trailingslashit((string) ($upload_dir['basedir'] ?? '')) . 'll-tools-dictionary-imports';
    if (!is_dir($base_dir)) {
        wp_mkdir_p($base_dir);
    }

    return $base_dir;
}

function ll_tools_dictionary_import_get_job_dir(string $job_id): string {
    return trailingslashit(ll_tools_dictionary_import_get_base_dir()) . sanitize_file_name($job_id);
}

function ll_tools_dictionary_import_delete_path(string $path): void {
    $path = trim($path);
    if ($path === '' || !file_exists($path)) {
        return;
    }

    if (is_file($path)) {
        @unlink($path);
        return;
    }

    $items = @scandir($path);
    if (is_array($items)) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            ll_tools_dictionary_import_delete_path(trailingslashit($path) . $item);
        }
    }

    @rmdir($path);
}

/**
 * @param array<int,mixed> $items
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_write_chunks(array $items, string $job_id, int $chunk_size = 25, string $filename_prefix = 'chunk') {
    $chunk_size = max(1, min(200, $chunk_size));
    $job_dir = ll_tools_dictionary_import_get_job_dir($job_id);
    if (!is_dir($job_dir) && !wp_mkdir_p($job_dir)) {
        return new WP_Error('ll_tools_dictionary_import_job_dir_failed', __('Could not create the temporary import directory.', 'll-tools-text-domain'));
    }

    $chunk_files = [];
    $item_count = 0;
    $chunk_index = 0;
    foreach (array_chunk($items, $chunk_size) as $chunk_items) {
        $chunk_index++;
        $item_count += count($chunk_items);

        $filename = sprintf('%s-%05d.json', sanitize_file_name($filename_prefix), $chunk_index);
        $path = trailingslashit($job_dir) . $filename;
        $payload = wp_json_encode($chunk_items, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($payload) || $payload === '') {
            return new WP_Error('ll_tools_dictionary_import_chunk_encode_failed', __('Could not prepare the import chunks.', 'll-tools-text-domain'));
        }
        if (file_put_contents($path, $payload) === false) {
            return new WP_Error('ll_tools_dictionary_import_chunk_write_failed', __('Could not write the import chunk file.', 'll-tools-text-domain'));
        }
        $chunk_files[] = $filename;
    }

    return [
        'job_dir' => $job_dir,
        'chunk_files' => $chunk_files,
        'item_count' => $item_count,
    ];
}

/**
 * Write one bounded prepared-group chunk.
 *
 * @param array<int,array<int,array<string,mixed>>> $chunk_groups
 * @return string|WP_Error
 */
function ll_tools_dictionary_import_write_group_chunk_file(array $chunk_groups, string $job_dir, int $chunk_index, int $max_chunk_bytes) {
    $filename = sprintf('chunk-%05d.json', $chunk_index);
    $path = trailingslashit($job_dir) . $filename;
    $payload = wp_json_encode($chunk_groups, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($payload) || $payload === '') {
        return new WP_Error('ll_tools_dictionary_import_chunk_encode_failed', __('Could not prepare the import chunks.', 'll-tools-text-domain'));
    }
    if (strlen($payload) > $max_chunk_bytes) {
        return new WP_Error('ll_tools_dictionary_import_chunk_too_large', __('A prepared import chunk exceeds the allowed size.', 'll-tools-text-domain'));
    }

    $written = file_put_contents($path, $payload, LOCK_EX);
    if ($written === false || $written !== strlen($payload)) {
        @unlink($path);
        return new WP_Error('ll_tools_dictionary_import_chunk_write_failed', __('Could not write the import chunk file.', 'll-tools-text-domain'));
    }

    return $filename;
}

/**
 * @param array<int,array<int,array<string,mixed>>> $grouped_rows
 * @param array<string,mixed>                       $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_write_group_chunks(array $grouped_rows, string $job_id, int $chunk_size = 25, array $options = []) {
    $chunk_size = max(1, min(200, $chunk_size));
    $limits = ll_tools_dictionary_import_get_resource_limits($options);
    $job_dir = ll_tools_dictionary_import_get_job_dir($job_id);
    if (!is_dir($job_dir) && !wp_mkdir_p($job_dir)) {
        return new WP_Error('ll_tools_dictionary_import_job_dir_failed', __('Could not create the temporary import directory.', 'll-tools-text-domain'));
    }

    $chunk_files = [];
    $chunk_groups = [];
    $chunk_payload_bytes = 2;
    $total_rows = 0;
    $chunk_index = 0;

    foreach ($grouped_rows as $group_rows) {
        if (!is_array($group_rows) || empty($group_rows)) {
            continue;
        }
        if (count($group_rows) > $limits['max_group_rows']) {
            ll_tools_dictionary_import_delete_path($job_dir);
            return new WP_Error('ll_tools_dictionary_import_group_too_many_rows', __('One dictionary headword contains too many TSV rows.', 'll-tools-text-domain'));
        }

        $group_payload = wp_json_encode($group_rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($group_payload) || $group_payload === '') {
            ll_tools_dictionary_import_delete_path($job_dir);
            return new WP_Error('ll_tools_dictionary_import_chunk_encode_failed', __('Could not prepare the import chunks.', 'll-tools-text-domain'));
        }
        $group_payload_bytes = strlen($group_payload);
        if ($group_payload_bytes > $limits['max_group_bytes'] || ($group_payload_bytes + 2) > $limits['max_chunk_bytes']) {
            ll_tools_dictionary_import_delete_path($job_dir);
            return new WP_Error('ll_tools_dictionary_import_group_too_large', __('One dictionary headword exceeds the allowed prepared size.', 'll-tools-text-domain'));
        }

        $separator_bytes = empty($chunk_groups) ? 0 : 1;
        if (
            !empty($chunk_groups)
            && (
                count($chunk_groups) >= $chunk_size
                || ($chunk_payload_bytes + $separator_bytes + $group_payload_bytes) > $limits['max_chunk_bytes']
            )
        ) {
            $chunk_index++;
            $filename = ll_tools_dictionary_import_write_group_chunk_file($chunk_groups, $job_dir, $chunk_index, $limits['max_chunk_bytes']);
            if (is_wp_error($filename)) {
                ll_tools_dictionary_import_delete_path($job_dir);
                return $filename;
            }
            $chunk_files[] = $filename;
            $chunk_groups = [];
            $chunk_payload_bytes = 2;
            $separator_bytes = 0;
        }

        $chunk_groups[] = $group_rows;
        $chunk_payload_bytes += $separator_bytes + $group_payload_bytes;
        $total_rows += count($group_rows);
    }

    if (!empty($chunk_groups)) {
        $chunk_index++;
        $filename = ll_tools_dictionary_import_write_group_chunk_file($chunk_groups, $job_dir, $chunk_index, $limits['max_chunk_bytes']);
        if (is_wp_error($filename)) {
            ll_tools_dictionary_import_delete_path($job_dir);
            return $filename;
        }
        $chunk_files[] = $filename;
    }

    return [
        'job_dir' => $job_dir,
        'chunk_files' => $chunk_files,
        'processable_rows' => $total_rows,
    ];
}

/**
 * Return the stable grouping key used by both in-memory and streamed imports.
 *
 * @param array<string,mixed> $prepared
 * @param array<string,mixed> $options
 */
function ll_tools_dictionary_import_get_group_key(array $prepared, array $options): string {
    return max(0, (int) ($options['wordset_id'] ?? 0))
        . '|'
        . ll_tools_dictionary_entry_normalize_lookup_value((string) ($prepared['entry'] ?? ''));
}

/**
 * Write all bytes to an open spool handle.
 *
 * @param resource $handle
 */
function ll_tools_dictionary_import_write_all($handle, string $payload): bool {
    $offset = 0;
    $length = strlen($payload);
    while ($offset < $length) {
        $written = fwrite($handle, substr($payload, $offset));
        if ($written === false || $written === 0) {
            return false;
        }
        $offset += $written;
    }

    return true;
}

/**
 * Stream, prepare, and group a TSV into bounded on-disk job chunks.
 *
 * @param array<string,mixed> $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_stream_tsv_to_group_chunks(string $file_path, string $job_id, array $options) {
    if (
        !function_exists('ll_tools_dictionary_prepare_import_row')
        || !function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
    ) {
        return new WP_Error('ll_tools_dictionary_import_grouping_unavailable', __('Dictionary TSV grouping is unavailable.', 'll-tools-text-domain'));
    }

    $limits = ll_tools_dictionary_import_get_resource_limits($options);
    $job_dir = ll_tools_dictionary_import_get_job_dir($job_id);
    $spool_dir = trailingslashit($job_dir) . 'spool';
    if ((!is_dir($job_dir) && !wp_mkdir_p($job_dir)) || (!is_dir($spool_dir) && !wp_mkdir_p($spool_dir))) {
        ll_tools_dictionary_import_delete_path($job_dir);
        return new WP_Error('ll_tools_dictionary_import_job_dir_failed', __('Could not create the temporary import directory.', 'll-tools-text-domain'));
    }

    $defaults = [
        'entry_lang' => trim(sanitize_text_field((string) ($options['entry_lang'] ?? ''))),
        'def_lang' => trim(sanitize_text_field((string) ($options['def_lang'] ?? ''))),
    ];
    $summary = ll_tools_dictionary_import_default_summary();
    $source_registry_updates = [];
    $bucket_handles = [];
    $bucket_bytes = array_fill(0, $limits['bucket_count'], 0);
    $spool_bytes = 0;
    $processable_rows = 0;

    try {
        $stream_result = ll_tools_dictionary_import_stream_tsv_file(
            $file_path,
            static function (array $row) use (
                &$summary,
                &$source_registry_updates,
                &$bucket_handles,
                &$bucket_bytes,
                &$spool_bytes,
                &$processable_rows,
                $defaults,
                $options,
                $limits,
                $spool_dir
            ) {
                $prepared = ll_tools_dictionary_prepare_import_row($row, $defaults);
                if (trim((string) ($prepared['entry'] ?? '')) === '') {
                    $summary['rows_skipped_empty']++;
                    return null;
                }

                if (function_exists('ll_tools_dictionary_collect_import_source_registry_update')) {
                    $source_update = ll_tools_dictionary_collect_import_source_registry_update($row, $prepared);
                    if (is_array($source_update)) {
                        $source_id = function_exists('ll_tools_dictionary_normalize_source_id')
                            ? ll_tools_dictionary_normalize_source_id((string) ($source_update['id'] ?? ''))
                            : sanitize_key((string) ($source_update['id'] ?? ''));
                        if (
                            $source_id !== ''
                            && !isset($source_registry_updates[$source_id])
                            && count($source_registry_updates) >= $limits['max_source_updates']
                        ) {
                            return new WP_Error('ll_tools_dictionary_import_too_many_sources', __('The uploaded TSV file contains too many dictionary source definitions.', 'll-tools-text-domain'));
                        }
                        ll_tools_dictionary_merge_import_source_registry_update($source_registry_updates, $source_update);
                    }
                }

                $prepared_payload = wp_json_encode($prepared, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if (!is_string($prepared_payload) || $prepared_payload === '') {
                    return new WP_Error('ll_tools_dictionary_import_spool_encode_failed', __('Could not prepare a TSV row for the resumable import.', 'll-tools-text-domain'));
                }
                if (strlen($prepared_payload) > $limits['max_prepared_row_bytes']) {
                    return new WP_Error('ll_tools_dictionary_import_prepared_row_too_large', __('A prepared TSV row exceeds the allowed size.', 'll-tools-text-domain'));
                }

                $group_key = ll_tools_dictionary_import_get_group_key($prepared, $options);
                $hash_prefix = unpack('nvalue', substr(hash('sha256', $group_key, true), 0, 2));
                $bucket_index = ((int) ($hash_prefix['value'] ?? 0)) % $limits['bucket_count'];
                $spool_line = $prepared_payload . "\n";
                $line_bytes = strlen($spool_line);
                if (($bucket_bytes[$bucket_index] + $line_bytes) > $limits['max_bucket_bytes']) {
                    return new WP_Error('ll_tools_dictionary_import_bucket_too_large', __('A TSV grouping bucket exceeds the allowed size.', 'll-tools-text-domain'));
                }
                if (($spool_bytes + $line_bytes) > $limits['max_spool_bytes']) {
                    return new WP_Error('ll_tools_dictionary_import_spool_too_large', __('The prepared TSV import exceeds the allowed temporary storage size.', 'll-tools-text-domain'));
                }

                if (!isset($bucket_handles[$bucket_index])) {
                    $bucket_path = trailingslashit($spool_dir) . sprintf('bucket-%03d.jsonl', $bucket_index);
                    $bucket_handles[$bucket_index] = fopen($bucket_path, 'ab');
                    if ($bucket_handles[$bucket_index] === false) {
                        unset($bucket_handles[$bucket_index]);
                        return new WP_Error('ll_tools_dictionary_import_spool_open_failed', __('Could not open a temporary TSV grouping file.', 'll-tools-text-domain'));
                    }
                }
                if (!ll_tools_dictionary_import_write_all($bucket_handles[$bucket_index], $spool_line)) {
                    return new WP_Error('ll_tools_dictionary_import_spool_write_failed', __('Could not write a temporary TSV grouping file.', 'll-tools-text-domain'));
                }

                $bucket_bytes[$bucket_index] += $line_bytes;
                $spool_bytes += $line_bytes;
                $processable_rows++;

                return null;
            },
            $options
        );
    } finally {
        foreach ($bucket_handles as $bucket_handle) {
            if (is_resource($bucket_handle)) {
                fclose($bucket_handle);
            }
        }
    }

    if (is_wp_error($stream_result)) {
        ll_tools_dictionary_import_delete_path($job_dir);
        return $stream_result;
    }

    $summary['rows_total'] = (int) ($stream_result['rows_total'] ?? 0);
    $chunk_size = ll_tools_dictionary_import_get_chunk_size('tsv', $options);
    $chunk_files = [];
    $chunk_groups = [];
    $chunk_payload_bytes = 2;
    $chunk_index = 0;
    $group_count = 0;

    for ($bucket_index = 0; $bucket_index < $limits['bucket_count']; $bucket_index++) {
        $bucket_path = trailingslashit($spool_dir) . sprintf('bucket-%03d.jsonl', $bucket_index);
        if (!is_file($bucket_path)) {
            continue;
        }

        clearstatcache(true, $bucket_path);
        $current_bucket_size = filesize($bucket_path);
        if ($current_bucket_size === false || $current_bucket_size > $limits['max_bucket_bytes']) {
            ll_tools_dictionary_import_delete_path($job_dir);
            return new WP_Error('ll_tools_dictionary_import_bucket_too_large', __('A TSV grouping bucket exceeds the allowed size.', 'll-tools-text-domain'));
        }

        $bucket_handle = fopen($bucket_path, 'rb');
        if ($bucket_handle === false) {
            ll_tools_dictionary_import_delete_path($job_dir);
            return new WP_Error('ll_tools_dictionary_import_spool_read_failed', __('Could not read a temporary TSV grouping file.', 'll-tools-text-domain'));
        }

        $grouped_rows = [];
        $grouped_bytes = [];
        while (($line = fgets($bucket_handle, $limits['max_prepared_row_bytes'] + 2)) !== false) {
            if (strlen($line) > ($limits['max_prepared_row_bytes'] + 1)) {
                fclose($bucket_handle);
                ll_tools_dictionary_import_delete_path($job_dir);
                return new WP_Error('ll_tools_dictionary_import_prepared_row_too_large', __('A prepared TSV row exceeds the allowed size.', 'll-tools-text-domain'));
            }

            $prepared = json_decode(trim($line), true);
            if (!is_array($prepared)) {
                fclose($bucket_handle);
                ll_tools_dictionary_import_delete_path($job_dir);
                return new WP_Error('ll_tools_dictionary_import_spool_decode_failed', __('A temporary TSV grouping file is invalid.', 'll-tools-text-domain'));
            }

            $group_key = ll_tools_dictionary_import_get_group_key($prepared, $options);
            if (!isset($grouped_rows[$group_key])) {
                $grouped_rows[$group_key] = [];
                $grouped_bytes[$group_key] = 0;
            }
            if (count($grouped_rows[$group_key]) >= $limits['max_group_rows']) {
                fclose($bucket_handle);
                ll_tools_dictionary_import_delete_path($job_dir);
                return new WP_Error('ll_tools_dictionary_import_group_too_many_rows', __('One dictionary headword contains too many TSV rows.', 'll-tools-text-domain'));
            }

            $grouped_bytes[$group_key] += strlen($line);
            if ($grouped_bytes[$group_key] > $limits['max_group_bytes']) {
                fclose($bucket_handle);
                ll_tools_dictionary_import_delete_path($job_dir);
                return new WP_Error('ll_tools_dictionary_import_group_too_large', __('One dictionary headword exceeds the allowed prepared size.', 'll-tools-text-domain'));
            }
            $grouped_rows[$group_key][] = $prepared;
        }
        fclose($bucket_handle);
        @unlink($bucket_path);

        foreach ($grouped_rows as $group_rows) {
            $group_payload = wp_json_encode($group_rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (!is_string($group_payload) || $group_payload === '') {
                ll_tools_dictionary_import_delete_path($job_dir);
                return new WP_Error('ll_tools_dictionary_import_chunk_encode_failed', __('Could not prepare the import chunks.', 'll-tools-text-domain'));
            }
            $group_payload_bytes = strlen($group_payload);
            if ($group_payload_bytes > $limits['max_group_bytes'] || ($group_payload_bytes + 2) > $limits['max_chunk_bytes']) {
                ll_tools_dictionary_import_delete_path($job_dir);
                return new WP_Error('ll_tools_dictionary_import_group_too_large', __('One dictionary headword exceeds the allowed prepared size.', 'll-tools-text-domain'));
            }

            $separator_bytes = empty($chunk_groups) ? 0 : 1;
            if (
                !empty($chunk_groups)
                && (
                    count($chunk_groups) >= $chunk_size
                    || ($chunk_payload_bytes + $separator_bytes + $group_payload_bytes) > $limits['max_chunk_bytes']
                )
            ) {
                $chunk_index++;
                $filename = ll_tools_dictionary_import_write_group_chunk_file($chunk_groups, $job_dir, $chunk_index, $limits['max_chunk_bytes']);
                if (is_wp_error($filename)) {
                    ll_tools_dictionary_import_delete_path($job_dir);
                    return $filename;
                }
                $chunk_files[] = $filename;
                $chunk_groups = [];
                $chunk_payload_bytes = 2;
                $separator_bytes = 0;
            }

            $chunk_groups[] = $group_rows;
            $chunk_payload_bytes += $separator_bytes + $group_payload_bytes;
            $group_count++;
        }
    }

    if (!empty($chunk_groups)) {
        $chunk_index++;
        $filename = ll_tools_dictionary_import_write_group_chunk_file($chunk_groups, $job_dir, $chunk_index, $limits['max_chunk_bytes']);
        if (is_wp_error($filename)) {
            ll_tools_dictionary_import_delete_path($job_dir);
            return $filename;
        }
        $chunk_files[] = $filename;
    }

    ll_tools_dictionary_import_delete_path($spool_dir);
    $summary['rows_grouped'] = $group_count;
    if (function_exists('ll_tools_dictionary_apply_import_source_registry_updates')) {
        $summary = array_merge(
            $summary,
            ll_tools_dictionary_apply_import_source_registry_updates($source_registry_updates)
        );
    }

    return [
        'job_dir' => $job_dir,
        'chunk_files' => $chunk_files,
        'processable_rows' => $processable_rows,
        'summary' => $summary,
        'spool_bytes' => $spool_bytes,
    ];
}

/**
 * Resolve the chunk size used for resumable dictionary jobs.
 */
function ll_tools_dictionary_import_get_chunk_size(string $type, array $options = []): int {
    $type = sanitize_key($type);
    $defaults = [
        'snapshot' => 25,
        'backup' => 100,
        'cleanup' => 100,
        'tsv' => 15,
    ];
    $filter_names = [
        'snapshot' => 'll_tools_dictionary_import_snapshot_chunk_size',
        'backup' => 'll_tools_dictionary_import_backup_chunk_size',
        'cleanup' => 'll_tools_dictionary_import_cleanup_chunk_size',
        'tsv' => 'll_tools_dictionary_import_group_chunk_size',
    ];
    $option_keys = [
        'snapshot' => 'chunk_size',
        'backup' => 'backup_chunk_size',
        'cleanup' => 'cleanup_chunk_size',
        'tsv' => 'chunk_size',
    ];
    if (!isset($defaults[$type])) {
        $type = 'tsv';
    }

    $default = $defaults[$type];
    $filter_name = $filter_names[$type];
    $option_key = $option_keys[$type];
    $requested = isset($options[$option_key]) ? (int) $options[$option_key] : $default;
    $chunk_size = (int) apply_filters($filter_name, $requested, $options);

    return max(5, min(500, $chunk_size));
}

/**
 * Relax runtime limits for one resumable dictionary batch request.
 */
function ll_tools_dictionary_import_prepare_runtime(): void {
    if (function_exists('ignore_user_abort')) {
        @ignore_user_abort(true);
    }
    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }
}

/**
 * @param array<string,mixed> $job
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_attach_backup_snapshot(array $job): array {
    $options = is_array($job['options'] ?? null) ? (array) $job['options'] : [];
    $job['backup_snapshot_path'] = '';
    $job['backup_snapshot_manifest_path'] = '';
    $job['backup_snapshot_dir'] = '';
    $job['backup_entry_count'] = 0;
    $job['backup_processed_entries'] = 0;
    $job['backup_total_entries'] = 0;
    $job['backup_cursor'] = 0;
    $job['backup_chunk_count'] = 0;
    $job['backup_snapshot_error'] = '';
    $job['phase'] = 'import';
    $job['status'] = 'running';

    if (!empty($options['skip_backup_snapshot']) || (array_key_exists('create_backup_snapshot', $options) && $options['create_backup_snapshot'] === false)) {
        $job['backup_snapshot_error'] = __('Backup snapshot skipped for this import job.', 'll-tools-text-domain');

        return $job;
    }

    $job_id = sanitize_file_name((string) ($job['id'] ?? ''));
    $snapshot_dir = ll_tools_dictionary_snapshot_get_dir();
    $backup_dir = trailingslashit($snapshot_dir) . sprintf(
        'dictionary-backup-%s-%s',
        $job_id !== '' ? $job_id : wp_generate_uuid4(),
        gmdate('Ymd-His')
    );
    if (!is_dir($backup_dir) && !wp_mkdir_p($backup_dir)) {
        $job['backup_snapshot_error'] = __('Could not create the dictionary snapshot backup directory.', 'll-tools-text-domain');
        return $job;
    }

    $sources = array_values(ll_tools_get_dictionary_source_registry());
    $manifest = [
        'format' => LL_TOOLS_DICTIONARY_SNAPSHOT_MANIFEST_FORMAT,
        'version' => 1,
        'generated_at' => gmdate('c'),
        'site_url' => home_url('/'),
        'source_count' => count($sources),
        'entry_count' => 0,
        'sources' => $sources,
        'complete' => false,
        'cursor' => 0,
        'chunk_count' => 0,
        'chunk_filename_prefix' => 'snapshot',
        'entry_key_index' => [
            'type' => 'sha256-prefix',
            'prefix_length' => 2,
            'filename_prefix' => 'snapshot-keys-',
            'key_count' => 0,
        ],
    ];
    $manifest_result = ll_tools_dictionary_import_write_snapshot_manifest($backup_dir, $manifest);
    if (is_wp_error($manifest_result)) {
        ll_tools_dictionary_import_delete_path($backup_dir);
        $job['backup_snapshot_error'] = $manifest_result->get_error_message();
        return $job;
    }

    $job['phase'] = 'backup';
    $job['backup_snapshot_manifest_path'] = (string) $manifest_result;
    $job['backup_snapshot_dir'] = $backup_dir;

    return $job;
}

/** Publish the prepared job before exposing its ID to a polling worker. */
function ll_tools_dictionary_import_publish_new_job(array $job) {
    $job_id = (string) $job['id'];
    $lease = $job['options']['start_lease'] ?? [];
    unset($job['options']['start_lease']);
    $job = ll_tools_dictionary_import_attach_backup_snapshot($job);
    $saved = ll_tools_mutation_job_write_option(ll_tools_dictionary_import_get_job_option_key($job_id), $job, $lease, false);
    if (is_wp_error($saved)) {
        // A failed acknowledgement can follow a committed row. Only discard
        // new preparation files after proving there is no job to resume.
        if (ll_tools_mutation_job_read_option(ll_tools_dictionary_import_get_job_option_key($job_id)) === null) {
            if (empty($job['preserve_job_files']) && ($job['job_dir'] ?? '') === ll_tools_dictionary_import_get_job_dir($job_id)) {
                ll_tools_dictionary_import_delete_path($job['job_dir']);
            }
            if (!empty($job['backup_snapshot_dir'])) {
                ll_tools_dictionary_import_delete_path($job['backup_snapshot_dir']);
            }
        }
        return $saved;
    }
    ll_tools_dictionary_import_set_active_job_id($job_id);
    if (ll_tools_mutation_job_read_option(LL_TOOLS_DICTIONARY_IMPORT_ACTIVE_JOB_OPTION) !== $job_id) {
        // Keep this checkpoint and its chunks available to orphan recovery.
        return new WP_Error('ll_tools_mutation_job_storage_failed', __('The job checkpoint could not be saved. Read back the job before continuing.', 'll-tools-text-domain'), ['status' => 503]);
    }
    ll_tools_dictionary_import_set_last_job_id($job_id, (int) ($job['user_id'] ?? 0));
    return $saved;
}

function ll_tools_dictionary_import_get_snapshot_manifest_path(string $job_dir): string {
    return trailingslashit($job_dir) . 'snapshot-manifest.json';
}

/**
 * @param array<string,mixed> $manifest
 * @return string|WP_Error
 */
function ll_tools_dictionary_import_write_snapshot_manifest(string $job_dir, array $manifest) {
    if (!is_dir($job_dir) && !wp_mkdir_p($job_dir)) {
        return new WP_Error('ll_tools_dictionary_snapshot_manifest_dir_failed', __('Could not create the dictionary snapshot manifest directory.', 'll-tools-text-domain'));
    }

    $path = ll_tools_dictionary_import_get_snapshot_manifest_path($job_dir);
    $payload = wp_json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($payload) || $payload === '') {
        return new WP_Error('ll_tools_dictionary_snapshot_manifest_encode_failed', __('Could not encode the dictionary snapshot manifest.', 'll-tools-text-domain'));
    }

    if (file_put_contents($path, $payload) === false) {
        return new WP_Error('ll_tools_dictionary_snapshot_manifest_write_failed', __('Could not write the dictionary snapshot manifest.', 'll-tools-text-domain'));
    }

    return $path;
}

/**
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_read_snapshot_manifest(array $job) {
    $job_dir = trim((string) ($job['job_dir'] ?? ''));
    $path = trim((string) ($job['snapshot_manifest_path'] ?? ''));
    if ($path === '') {
        $path = ll_tools_dictionary_import_get_snapshot_manifest_path($job_dir);
    }
    if (!is_readable($path)) {
        return new WP_Error('ll_tools_dictionary_snapshot_manifest_missing', __('The dictionary snapshot manifest could not be found.', 'll-tools-text-domain'));
    }

    $payload = file_get_contents($path);
    if (!is_string($payload) || $payload === '') {
        return new WP_Error('ll_tools_dictionary_snapshot_manifest_read_failed', __('The dictionary snapshot manifest could not be read.', 'll-tools-text-domain'));
    }

    $manifest = json_decode($payload, true);
    if (!is_array($manifest)) {
        return new WP_Error('ll_tools_dictionary_snapshot_manifest_invalid', __('The dictionary snapshot manifest is invalid.', 'll-tools-text-domain'));
    }

    return $manifest;
}

function ll_tools_dictionary_import_snapshot_key_bucket(string $import_key, int $prefix_length = 2): string {
    $prefix_length = max(1, min(4, $prefix_length));
    return substr(hash('sha256', $import_key), 0, $prefix_length);
}

/**
 * @param array<int,array<string,mixed>> $entries
 * @param array<string,mixed>            $index
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_append_snapshot_key_index(string $directory, array $entries, array $index = []) {
    $prefix_length = max(1, min(4, (int) ($index['prefix_length'] ?? 2)));
    $filename_prefix = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($index['filename_prefix'] ?? 'snapshot-keys-')) ?? '';
    if ($filename_prefix === '') {
        $filename_prefix = 'snapshot-keys-';
    }

    $known_buckets = [];
    foreach ((array) ($index['buckets'] ?? []) as $bucket) {
        $bucket = sanitize_key((string) $bucket);
        if ($bucket !== '') {
            $known_buckets[$bucket] = true;
        }
    }

    $grouped_keys = [];
    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $import_key = ll_tools_dictionary_snapshot_sanitize_import_key((string) ($entry['import_key'] ?? ''));
        if ($import_key === '') {
            continue;
        }
        $bucket = ll_tools_dictionary_import_snapshot_key_bucket($import_key, $prefix_length);
        $grouped_keys[$bucket][$import_key] = true;
    }

    foreach ($grouped_keys as $bucket => $keys) {
        $path = trailingslashit($directory) . $filename_prefix . $bucket . '.json';
        $stored = [];
        if (is_readable($path)) {
            $payload = file_get_contents($path);
            $decoded = is_string($payload) ? json_decode($payload, true) : null;
            if (!is_array($decoded)) {
                return new WP_Error('ll_tools_dictionary_snapshot_key_index_invalid', __('A dictionary snapshot key index chunk is invalid.', 'll-tools-text-domain'));
            }
            foreach ($decoded as $stored_key) {
                $stored_key = ll_tools_dictionary_snapshot_sanitize_import_key((string) $stored_key);
                if ($stored_key !== '') {
                    $stored[$stored_key] = true;
                }
            }
        }

        $stored = array_merge($stored, $keys);
        $payload = wp_json_encode(array_keys($stored), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($payload) || $payload === '' || file_put_contents($path, $payload) === false) {
            return new WP_Error('ll_tools_dictionary_snapshot_key_index_write_failed', __('Could not write a dictionary snapshot key index chunk.', 'll-tools-text-domain'));
        }
        $known_buckets[$bucket] = true;
    }

    $index['type'] = 'sha256-prefix';
    $index['prefix_length'] = $prefix_length;
    $index['filename_prefix'] = $filename_prefix;
    $index['buckets'] = array_values(array_keys($known_buckets));
    sort($index['buckets'], SORT_STRING);

    return $index;
}

/**
 * @param array<int,array<string,mixed>> $entries
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_write_snapshot_key_index(string $directory, array $entries) {
    $index = ll_tools_dictionary_import_append_snapshot_key_index($directory, $entries, [
        'type' => 'sha256-prefix',
        'prefix_length' => 2,
        'filename_prefix' => 'snapshot-keys-',
        'key_count' => 0,
        'buckets' => [],
    ]);
    if (is_wp_error($index)) {
        return $index;
    }

    $index['key_count'] = count(ll_tools_dictionary_snapshot_collect_entry_keys($entries));
    return $index;
}

/**
 * Return the candidate import keys that the complete incoming snapshot protects.
 *
 * @param string[] $candidate_keys
 * @return array<string,bool>|WP_Error
 */
function ll_tools_dictionary_import_lookup_snapshot_protected_keys(array $manifest, string $manifest_path, array $candidate_keys) {
    $candidate_keys = ll_tools_dictionary_snapshot_collect_entry_keys(array_map(
        static function (string $import_key): array {
            return ['import_key' => $import_key];
        },
        array_values(array_map('strval', $candidate_keys))
    ));
    if (empty($candidate_keys)) {
        return [];
    }

    if (isset($manifest['entry_keys']) && is_array($manifest['entry_keys'])) {
        $allowed = array_fill_keys(ll_tools_dictionary_snapshot_collect_entry_keys(array_map(
            static function ($import_key): array {
                return ['import_key' => (string) $import_key];
            },
            $manifest['entry_keys']
        )), true);
        return array_intersect_key($allowed, array_fill_keys($candidate_keys, true));
    }

    $index = is_array($manifest['entry_key_index'] ?? null) ? $manifest['entry_key_index'] : [];
    if (($index['type'] ?? '') !== 'sha256-prefix') {
        return new WP_Error('ll_tools_dictionary_snapshot_key_index_missing', __('The dictionary snapshot key index is missing.', 'll-tools-text-domain'));
    }

    $prefix_length = max(1, min(4, (int) ($index['prefix_length'] ?? 2)));
    $filename_prefix = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($index['filename_prefix'] ?? 'snapshot-keys-')) ?? '';
    $known_buckets = array_fill_keys(array_map('strval', (array) ($index['buckets'] ?? [])), true);
    $keys_by_bucket = [];
    foreach ($candidate_keys as $candidate_key) {
        $bucket = ll_tools_dictionary_import_snapshot_key_bucket($candidate_key, $prefix_length);
        $keys_by_bucket[$bucket][$candidate_key] = true;
    }

    $protected = [];
    $directory = dirname($manifest_path);
    foreach ($keys_by_bucket as $bucket => $keys) {
        if (!isset($known_buckets[$bucket])) {
            continue;
        }

        $path = trailingslashit($directory) . $filename_prefix . $bucket . '.json';
        if (!is_readable($path)) {
            return new WP_Error('ll_tools_dictionary_snapshot_key_index_missing', __('A dictionary snapshot key index chunk is missing.', 'll-tools-text-domain'));
        }
        $payload = file_get_contents($path);
        $decoded = is_string($payload) ? json_decode($payload, true) : null;
        if (!is_array($decoded)) {
            return new WP_Error('ll_tools_dictionary_snapshot_key_index_invalid', __('A dictionary snapshot key index chunk is invalid.', 'll-tools-text-domain'));
        }
        foreach ($decoded as $stored_key) {
            $stored_key = ll_tools_dictionary_snapshot_sanitize_import_key((string) $stored_key);
            if ($stored_key !== '' && isset($keys[$stored_key])) {
                $protected[$stored_key] = true;
            }
        }
    }

    return $protected;
}

/**
 * @param array<int,mixed> $entries
 * @return array<int,array<string,mixed>>
 */
function ll_tools_dictionary_import_normalize_snapshot_entries(array $entries): array {
    $normalized = [];
    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $entry = ll_tools_dictionary_snapshot_sanitize_entry($entry);
        if ((string) ($entry['import_key'] ?? '') === '') {
            $entry['import_key'] = ll_tools_dictionary_generate_import_key();
        }
        $normalized[] = $entry;
    }

    return $normalized;
}

/**
 * Stop using a partial backup, but preserve the import's existing warning-and-continue behavior.
 *
 * @param array<string,mixed> $job
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_abandon_backup(array $job, string $message): array {
    ll_tools_dictionary_import_delete_path((string) ($job['backup_snapshot_dir'] ?? ''));
    $job['backup_snapshot_path'] = '';
    $job['backup_snapshot_manifest_path'] = '';
    $job['backup_snapshot_dir'] = '';
    $job['backup_snapshot_error'] = trim($message);
    $job['backup_entry_count'] = 0;
    $job['phase'] = 'import';

    return $job;
}

/**
 * @param array<string,mixed> $job
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_process_backup_phase(array $job): array {
    ll_tools_dictionary_import_prepare_runtime();

    $backup_dir = trim((string) ($job['backup_snapshot_dir'] ?? ''));
    $manifest_path = trim((string) ($job['backup_snapshot_manifest_path'] ?? ''));
    if ($backup_dir === '' || $manifest_path === '') {
        return ll_tools_dictionary_import_abandon_backup($job, __('The dictionary backup state is incomplete.', 'll-tools-text-domain'));
    }

    $manifest = ll_tools_dictionary_read_chunked_snapshot_manifest_file($manifest_path, false);
    if (is_wp_error($manifest)) {
        return ll_tools_dictionary_import_abandon_backup($job, $manifest->get_error_message());
    }

    if ((int) ($job['backup_total_entries'] ?? 0) <= 0) {
        $job['backup_total_entries'] = ll_tools_dictionary_count_exportable_entries();
    }

    $batch_size = ll_tools_dictionary_import_get_chunk_size('backup', (array) ($job['options'] ?? []));
    $batch = ll_tools_dictionary_get_exportable_entry_id_batch(
        max(0, (int) ($job['backup_cursor'] ?? 0)),
        $batch_size
    );
    $entries = [];
    foreach ((array) ($batch['entry_ids'] ?? []) as $entry_id) {
        $entries[] = ll_tools_dictionary_build_entry_snapshot((int) $entry_id);
    }

    $chunk_count = max(0, (int) ($job['backup_chunk_count'] ?? 0));
    if (!empty($entries)) {
        $chunk_count++;
        $chunk_path = trailingslashit($backup_dir) . sprintf('snapshot-%05d.json', $chunk_count);
        $payload = wp_json_encode($entries, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($payload) || $payload === '' || file_put_contents($chunk_path, $payload) === false) {
            return ll_tools_dictionary_import_abandon_backup($job, __('Could not write a dictionary backup chunk.', 'll-tools-text-domain'));
        }

        $index = ll_tools_dictionary_import_append_snapshot_key_index(
            $backup_dir,
            $entries,
            is_array($manifest['entry_key_index'] ?? null) ? $manifest['entry_key_index'] : []
        );
        if (is_wp_error($index)) {
            return ll_tools_dictionary_import_abandon_backup($job, $index->get_error_message());
        }
        $manifest['entry_key_index'] = $index;
    }

    $processed_entries = max(0, (int) ($job['backup_processed_entries'] ?? 0)) + count($entries);
    if (is_array($manifest['entry_key_index'] ?? null)) {
        $manifest['entry_key_index']['key_count'] = $processed_entries;
    }
    $manifest['entry_count'] = $processed_entries;
    $manifest['cursor'] = max(0, (int) ($batch['cursor'] ?? ($job['backup_cursor'] ?? 0)));
    $manifest['chunk_count'] = $chunk_count;
    $manifest['complete'] = empty($batch['has_more']);

    $manifest_result = ll_tools_dictionary_import_write_snapshot_manifest($backup_dir, $manifest);
    if (is_wp_error($manifest_result)) {
        return ll_tools_dictionary_import_abandon_backup($job, $manifest_result->get_error_message());
    }

    $job['backup_cursor'] = (int) $manifest['cursor'];
    $job['backup_processed_entries'] = $processed_entries;
    $job['backup_chunk_count'] = $chunk_count;
    if (!empty($manifest['complete'])) {
        $job['backup_snapshot_path'] = (string) $manifest_result;
        $job['backup_entry_count'] = $processed_entries;
        $job['phase'] = 'import';
    }

    return $job;
}

/**
 * @param array<string,mixed> $snapshot
 * @param array<string,mixed> $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_create_snapshot_job_from_snapshot(array $snapshot, array $options, string $original_filename = '') {
    $entries = ll_tools_dictionary_import_normalize_snapshot_entries((array) ($snapshot['entries'] ?? []));
    $sources = array_values(ll_tools_dictionary_sanitize_source_registry($snapshot['sources'] ?? []));
    $snapshot_mode = isset($options['snapshot_mode']) && sanitize_key((string) $options['snapshot_mode']) === 'override'
        ? 'override'
        : 'merge';

    $job_id = ll_tools_dictionary_import_generate_job_id();
    $chunk_result = ll_tools_dictionary_import_write_chunks(
        $entries,
        $job_id,
        ll_tools_dictionary_import_get_chunk_size('snapshot', $options),
        'snapshot'
    );
    if (is_wp_error($chunk_result)) {
        return $chunk_result;
    }

    $key_index = ll_tools_dictionary_import_write_snapshot_key_index(
        (string) ($chunk_result['job_dir'] ?? ''),
        $entries
    );
    if (is_wp_error($key_index)) {
        ll_tools_dictionary_import_delete_path((string) ($chunk_result['job_dir'] ?? ''));
        return $key_index;
    }

    $manifest_result = ll_tools_dictionary_import_write_snapshot_manifest(
        (string) ($chunk_result['job_dir'] ?? ''),
        [
            'format' => LL_TOOLS_DICTIONARY_SNAPSHOT_MANIFEST_FORMAT,
            'version' => 1,
            'generated_at' => gmdate('c'),
            'site_url' => home_url('/'),
            'source_count' => count($sources),
            'entry_count' => count($entries),
            'sources' => $sources,
            'complete' => true,
            'chunk_count' => count((array) ($chunk_result['chunk_files'] ?? [])),
            'chunk_filename_prefix' => 'snapshot',
            'entry_key_index' => $key_index,
        ]
    );
    if (is_wp_error($manifest_result)) {
        ll_tools_dictionary_import_delete_path((string) ($chunk_result['job_dir'] ?? ''));
        return $manifest_result;
    }

    $user_id = get_current_user_id();
    $user = $user_id > 0 ? get_userdata($user_id) : null;
    $job = [
        'id' => $job_id,
        'type' => 'snapshot',
        'status' => 'running',
        'phase' => 'import',
        'created_at' => time(),
        'updated_at' => time(),
        'user_id' => $user_id,
        'user_label' => $user instanceof WP_User ? (string) $user->display_name : '',
        'original_filename' => trim(sanitize_text_field($original_filename)),
        'options' => $options,
        'snapshot_mode' => $snapshot_mode,
        'summary' => ll_tools_dictionary_import_default_summary(count($entries)),
        'job_dir' => (string) ($chunk_result['job_dir'] ?? ''),
        'chunk_files' => array_values(array_map('strval', (array) ($chunk_result['chunk_files'] ?? []))),
        'current_index' => 0,
        'total_chunks' => count((array) ($chunk_result['chunk_files'] ?? [])),
        'total_entries' => count($entries),
        'processed_entries' => 0,
        'snapshot_source_count' => count($sources),
        'error_message' => '',
    ];

    return ll_tools_dictionary_import_publish_new_job($job);
}

/**
 * @param array<string,mixed> $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_create_snapshot_job_from_manifest_file(string $file_path, array $options, string $original_filename = '') {
    $manifest = ll_tools_dictionary_read_chunked_snapshot_manifest_file($file_path, true);
    if (is_wp_error($manifest)) {
        return $manifest;
    }

    $snapshot_mode = isset($options['snapshot_mode']) && sanitize_key((string) $options['snapshot_mode']) === 'override'
        ? 'override'
        : 'merge';
    $job_id = ll_tools_dictionary_import_generate_job_id();
    $user_id = get_current_user_id();
    $user = $user_id > 0 ? get_userdata($user_id) : null;
    $chunk_count = max(0, (int) ($manifest['chunk_count'] ?? 0));
    $entry_count = max(0, (int) ($manifest['entry_count'] ?? 0));
    $job = [
        'id' => $job_id,
        'type' => 'snapshot',
        'status' => 'running',
        'phase' => 'import',
        'created_at' => time(),
        'updated_at' => time(),
        'user_id' => $user_id,
        'user_label' => $user instanceof WP_User ? (string) $user->display_name : '',
        'original_filename' => trim(sanitize_text_field($original_filename)),
        'options' => $options,
        'snapshot_mode' => $snapshot_mode,
        'summary' => ll_tools_dictionary_import_default_summary($entry_count),
        'job_dir' => dirname($file_path),
        'snapshot_manifest_path' => $file_path,
        'chunk_dir' => dirname($file_path),
        'chunk_files' => [],
        'chunk_filename_prefix' => (string) ($manifest['chunk_filename_prefix'] ?? 'snapshot'),
        'preserve_job_files' => true,
        'preserve_snapshot_chunks' => true,
        'current_index' => 0,
        'total_chunks' => $chunk_count,
        'total_entries' => $entry_count,
        'processed_entries' => 0,
        'snapshot_source_count' => max(0, (int) ($manifest['source_count'] ?? 0)),
        'error_message' => '',
    ];

    return ll_tools_dictionary_import_publish_new_job($job);
}

/**
 * @param array<string,mixed> $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_create_snapshot_job_from_file(string $file_path, array $options, string $original_filename = '') {
    if (ll_tools_dictionary_snapshot_file_is_chunk_manifest($file_path)) {
        return ll_tools_dictionary_import_create_snapshot_job_from_manifest_file($file_path, $options, $original_filename);
    }

    $snapshot = ll_tools_dictionary_parse_snapshot_file($file_path);
    if (is_wp_error($snapshot)) {
        return $snapshot;
    }

    return ll_tools_dictionary_import_create_snapshot_job_from_snapshot($snapshot, $options, $original_filename);
}

/**
 * @param array<string,mixed> $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_create_snapshot_job_from_upload(array $options) {
    $tmp_name = isset($_FILES['ll_dictionary_snapshot']['tmp_name']) ? (string) $_FILES['ll_dictionary_snapshot']['tmp_name'] : '';
    $filename = isset($_FILES['ll_dictionary_snapshot']['name']) ? sanitize_file_name(wp_unslash((string) $_FILES['ll_dictionary_snapshot']['name'])) : '';

    return ll_tools_dictionary_import_create_snapshot_job_from_file($tmp_name, $options, $filename);
}

/**
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_create_undo_job(string $history_id, array $start_lease = []) {
    $history_entries = ll_tools_dictionary_import_read_history();
    $history_entry = null;
    $history_index = -1;
    foreach ($history_entries as $index => $entry) {
        if (!is_array($entry) || (string) ($entry['id'] ?? '') !== sanitize_text_field($history_id)) {
            continue;
        }
        $history_entry = $entry;
        $history_index = (int) $index;
        break;
    }

    if (!is_array($history_entry)) {
        return new WP_Error('ll_tools_dictionary_undo_missing_history', __('The requested dictionary import history entry could not be found.', 'll-tools-text-domain'));
    }
    if (!ll_tools_dictionary_import_can_undo_history_entry($history_entry, $history_index)) {
        return new WP_Error('ll_tools_dictionary_undo_unavailable', __('Only the latest completed dictionary import can be undone from this screen.', 'll-tools-text-domain'));
    }

    $backup_snapshot_path = trim((string) ($history_entry['backup_snapshot_path'] ?? ''));
    if ($backup_snapshot_path === '' || !is_readable($backup_snapshot_path)) {
        return new WP_Error('ll_tools_dictionary_undo_missing_backup', __('This dictionary import can no longer be undone because its backup snapshot is unavailable.', 'll-tools-text-domain'));
    }

    return ll_tools_dictionary_import_create_snapshot_job_from_file($backup_snapshot_path, [
        'snapshot_mode' => 'override',
        'history_mode' => 'undo',
        'undo_history_id' => sanitize_text_field($history_id),
        'start_lease' => $start_lease,
    ], basename($backup_snapshot_path));
}

/**
 * Persist one resumable TSV job after its prepared chunks are on disk.
 *
 * @param array<string,mixed> $chunk_result
 * @param array<string,mixed> $summary
 * @param array<string,mixed> $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_create_tsv_job_from_chunks(
    string $job_id,
    array $chunk_result,
    array $summary,
    array $options,
    string $original_filename = ''
) {
    $chunk_files = array_values(array_map('strval', (array) ($chunk_result['chunk_files'] ?? [])));
    $summary = ll_tools_dictionary_import_normalize_summary($summary);
    $user_id = get_current_user_id();
    $user = $user_id > 0 ? get_userdata($user_id) : null;
    $job = [
        'id' => $job_id,
        'type' => 'tsv',
        'status' => 'running',
        'phase' => 'import',
        'created_at' => time(),
        'updated_at' => time(),
        'user_id' => $user_id,
        'user_label' => $user instanceof WP_User ? (string) $user->display_name : '',
        'original_filename' => trim(sanitize_text_field($original_filename)),
        'options' => $options,
        'summary' => $summary,
        'job_dir' => (string) ($chunk_result['job_dir'] ?? ''),
        'chunk_files' => $chunk_files,
        'current_index' => 0,
        'total_chunks' => count($chunk_files),
        'total_groups' => (int) ($summary['rows_grouped'] ?? 0),
        'processed_groups' => 0,
        'processable_rows' => (int) ($chunk_result['processable_rows'] ?? 0),
        'processed_rows' => 0,
        'error_message' => '',
    ];

    return ll_tools_dictionary_import_publish_new_job($job);
}

/**
 * @param array<string,mixed> $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_create_tsv_job_from_rows(array $rows, array $options, string $original_filename = '') {
    $grouping = function_exists('ll_tools_dictionary_group_import_rows')
        ? ll_tools_dictionary_group_import_rows($rows, $options)
        : ['grouped_rows' => [], 'summary' => ll_tools_dictionary_import_default_summary(count($rows))];

    $grouped_rows = isset($grouping['grouped_rows']) && is_array($grouping['grouped_rows']) ? $grouping['grouped_rows'] : [];
    $summary = isset($grouping['summary']) && is_array($grouping['summary']) ? $grouping['summary'] : ll_tools_dictionary_import_default_summary(count($rows));

    $job_id = ll_tools_dictionary_import_generate_job_id();
    $chunk_result = ll_tools_dictionary_import_write_group_chunks(
        $grouped_rows,
        $job_id,
        ll_tools_dictionary_import_get_chunk_size('tsv', $options),
        $options
    );
    if (is_wp_error($chunk_result)) {
        return $chunk_result;
    }

    return ll_tools_dictionary_import_create_tsv_job_from_chunks(
        $job_id,
        $chunk_result,
        $summary,
        $options,
        $original_filename
    );
}

/**
 * Create a resumable TSV job without hydrating the complete file.
 *
 * @param array<string,mixed> $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_create_tsv_job_from_file(string $file_path, array $options, string $original_filename = '') {
    $job_id = ll_tools_dictionary_import_generate_job_id();
    $chunk_result = ll_tools_dictionary_import_stream_tsv_to_group_chunks($file_path, $job_id, $options);
    if (is_wp_error($chunk_result)) {
        return $chunk_result;
    }

    $summary = isset($chunk_result['summary']) && is_array($chunk_result['summary'])
        ? $chunk_result['summary']
        : ll_tools_dictionary_import_default_summary();

    return ll_tools_dictionary_import_create_tsv_job_from_chunks(
        $job_id,
        $chunk_result,
        $summary,
        $options,
        $original_filename
    );
}

/**
 * @param array<string,mixed> $options
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_create_tsv_job_from_upload(array $options) {
    $upload = isset($_FILES['ll_dictionary_tsv']) && is_array($_FILES['ll_dictionary_tsv'])
        ? $_FILES['ll_dictionary_tsv']
        : [];
    $upload_error = isset($upload['error']) ? (int) $upload['error'] : UPLOAD_ERR_OK;
    if ($upload_error !== UPLOAD_ERR_OK) {
        return new WP_Error('ll_tools_dictionary_upload_failed', __('The dictionary TSV upload did not complete successfully.', 'll-tools-text-domain'));
    }

    $tmp_name = isset($upload['tmp_name']) ? (string) $upload['tmp_name'] : '';
    $filename = isset($upload['name']) ? sanitize_file_name(wp_unslash((string) $upload['name'])) : '';

    return ll_tools_dictionary_import_create_tsv_job_from_file($tmp_name, $options, $filename);
}

/**
 * @param array<string,mixed> $job
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_cleanup_completed_job(array $job): void {
    ll_tools_dictionary_import_clear_active_job_id((string) $job['id']);
    if (empty($job['preserve_job_files'])) {
        ll_tools_dictionary_import_delete_path((string) ($job['job_dir'] ?? ''));
    }
}

function ll_tools_dictionary_import_complete_job(array $job): array {
    $job['status'] = 'completed';
    $job['phase'] = 'complete';
    if (empty($job['pending_step'])) {
        ll_tools_dictionary_import_cleanup_completed_job($job);
    }
    return $job;
}

function ll_tools_dictionary_import_get_snapshot_chunk_path(array $job, int $chunk_index): string {
    $chunk_files = array_values(array_map('strval', (array) ($job['chunk_files'] ?? [])));
    if (isset($chunk_files[$chunk_index])) {
        $filename = $chunk_files[$chunk_index];
    } else {
        $prefix = sanitize_file_name((string) ($job['chunk_filename_prefix'] ?? 'snapshot'));
        if ($prefix === '') {
            $prefix = 'snapshot';
        }
        $filename = sprintf('%s-%05d.json', $prefix, $chunk_index + 1);
    }

    $directory = trim((string) ($job['chunk_dir'] ?? $job['job_dir'] ?? ''));
    return trailingslashit($directory) . $filename;
}

/**
 * @param array<string,mixed> $job
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_finish_snapshot_import(array $job) {
    $manifest = ll_tools_dictionary_import_read_snapshot_manifest($job);
    if (is_wp_error($manifest)) {
        return $manifest;
    }

    if (empty($job['snapshot_sources_applied'])) {
        $source_summary = ll_tools_dictionary_apply_snapshot_sources(
            (array) ($manifest['sources'] ?? []),
            sanitize_key((string) ($job['snapshot_mode'] ?? 'merge')) === 'override' ? 'override' : 'merge'
        );
        $job['summary'] = ll_tools_dictionary_import_merge_summary(
            is_array($job['summary'] ?? null) ? $job['summary'] : ll_tools_dictionary_import_default_summary(),
            $source_summary
        );
        $job['snapshot_sources_applied'] = true;
    }

    if (sanitize_key((string) ($job['snapshot_mode'] ?? 'merge')) === 'override') {
        $job['phase'] = 'cleanup';
        $job['cleanup_cursor'] = max(0, (int) ($job['cleanup_cursor'] ?? 0));
        $job['cleanup_processed_entries'] = max(0, (int) ($job['cleanup_processed_entries'] ?? 0));
        $job['cleanup_total_entries'] = max(0, (int) ($job['cleanup_total_entries'] ?? 0));
        $job['cleanup_initialized'] = !empty($job['cleanup_initialized']);
        return $job;
    }

    return ll_tools_dictionary_import_complete_job($job);
}

/**
 * @param array<string,mixed> $job
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_process_snapshot_cleanup(array $job) {
    ll_tools_dictionary_import_prepare_runtime();

    if (max(0, (int) ($job['current_index'] ?? 0)) < max(0, (int) ($job['total_chunks'] ?? 0))) {
        return new WP_Error(
            'll_tools_dictionary_cleanup_before_import_complete',
            __('Dictionary override cleanup cannot start before every incoming snapshot chunk has been processed.', 'll-tools-text-domain')
        );
    }

    $manifest = ll_tools_dictionary_import_read_snapshot_manifest($job);
    if (is_wp_error($manifest)) {
        return $manifest;
    }
    $manifest_path = trim((string) ($job['snapshot_manifest_path'] ?? ''));
    if ($manifest_path === '') {
        $manifest_path = ll_tools_dictionary_import_get_snapshot_manifest_path((string) ($job['job_dir'] ?? ''));
    }

    if (empty($job['cleanup_initialized'])) {
        $job['cleanup_total_entries'] = ll_tools_dictionary_count_exportable_entries();
        $job['cleanup_initialized'] = true;
    }

    $batch = ll_tools_dictionary_get_exportable_entry_id_batch(
        max(0, (int) ($job['cleanup_cursor'] ?? 0)),
        ll_tools_dictionary_import_get_chunk_size('cleanup', (array) ($job['options'] ?? []))
    );
    $entry_keys = [];
    foreach ((array) ($batch['entry_ids'] ?? []) as $entry_id) {
        $entry_keys[(int) $entry_id] = ll_tools_get_dictionary_entry_import_key((int) $entry_id, true);
    }

    $protected = ll_tools_dictionary_import_lookup_snapshot_protected_keys(
        $manifest,
        $manifest_path,
        array_values($entry_keys)
    );
    if (is_wp_error($protected)) {
        return $protected;
    }

    $deleted = 0;
    $delete_errors = [];
    foreach ($entry_keys as $entry_id => $import_key) {
        if ($import_key !== '' && isset($protected[$import_key])) {
            continue;
        }

        if (wp_delete_post((int) $entry_id, true)) {
            $deleted++;
        } else {
            $delete_errors[] = sprintf(
                /* translators: %d: dictionary entry post ID */
                __('Dictionary entry %d could not be removed during override cleanup.', 'll-tools-text-domain'),
                (int) $entry_id
            );
        }
    }

    $job['summary'] = ll_tools_dictionary_import_merge_summary(
        is_array($job['summary'] ?? null) ? $job['summary'] : ll_tools_dictionary_import_default_summary(),
        [
            'entries_deleted' => $deleted,
            'errors' => $delete_errors,
            'error_count' => count($delete_errors),
        ]
    );
    $job['cleanup_cursor'] = max(0, (int) ($batch['cursor'] ?? ($job['cleanup_cursor'] ?? 0)));
    $job['cleanup_processed_entries'] = max(0, (int) ($job['cleanup_processed_entries'] ?? 0)) + count($entry_keys);

    if (empty($batch['has_more'])) {
        return ll_tools_dictionary_import_complete_job($job);
    }

    return $job;
}

/**
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_process_tsv_job(array $job) {
    ll_tools_dictionary_import_prepare_runtime();

    $job_id = (string) ($job['id'] ?? '');
    $chunk_files = array_values(array_map('strval', (array) ($job['chunk_files'] ?? [])));
    $current_index = max(0, (int) ($job['current_index'] ?? 0));
    if ($job_id === '' || empty($chunk_files) || $current_index >= count($chunk_files)) {
        return ll_tools_dictionary_import_complete_job($job);
    }

    $chunk_filename = $chunk_files[$current_index];
    $chunk_path = trailingslashit((string) ($job['job_dir'] ?? '')) . $chunk_filename;
    if (!is_readable($chunk_path)) {
        return new WP_Error('ll_tools_dictionary_import_chunk_missing', __('The next import chunk could not be found.', 'll-tools-text-domain'));
    }

    $payload = file_get_contents($chunk_path);
    if (!is_string($payload) || $payload === '') {
        return new WP_Error('ll_tools_dictionary_import_chunk_read_failed', __('The next import chunk could not be read.', 'll-tools-text-domain'));
    }

    $chunk_groups = json_decode($payload, true);
    if (!is_array($chunk_groups)) {
        return new WP_Error('ll_tools_dictionary_import_chunk_decode_failed', __('The next import chunk is invalid JSON.', 'll-tools-text-domain'));
    }

    $batch_options = array_merge((array) ($job['options'] ?? []), [
        'defer_cache_invalidation' => true,
    ]);
    $batch_summary = function_exists('ll_tools_dictionary_apply_grouped_import_rows')
        ? ll_tools_dictionary_apply_grouped_import_rows($chunk_groups, $batch_options)
        : ll_tools_dictionary_import_default_summary();
    $job['summary'] = ll_tools_dictionary_import_merge_summary(
        is_array($job['summary'] ?? null) ? $job['summary'] : ll_tools_dictionary_import_default_summary(),
        is_array($batch_summary) ? $batch_summary : []
    );

    $batch_group_count = count($chunk_groups);
    $batch_row_count = 0;
    foreach ($chunk_groups as $group_rows) {
        $batch_row_count += is_array($group_rows) ? count($group_rows) : 0;
    }

    $job['processed_groups'] = max(0, (int) ($job['processed_groups'] ?? 0)) + $batch_group_count;
    $job['processed_rows'] = max(0, (int) ($job['processed_rows'] ?? 0)) + $batch_row_count;
    $job['current_index'] = $current_index + 1;

    if (empty($job['pending_step'])) {
        @unlink($chunk_path);
    }

    if ((int) $job['current_index'] >= max(0, (int) ($job['total_chunks'] ?? 0))) {
        if (!empty($job['options']['defer_lookup_sync']) && function_exists('ll_tools_schedule_dictionary_lookup_rebuild')) {
            ll_tools_schedule_dictionary_lookup_rebuild(true);
        }
        $job = ll_tools_dictionary_import_complete_job($job);
    }

    return $job;
}

/**
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_process_snapshot_job(array $job) {
    ll_tools_dictionary_import_prepare_runtime();

    $job_id = (string) ($job['id'] ?? '');
    $current_index = max(0, (int) ($job['current_index'] ?? 0));
    $total_chunks = max(0, (int) ($job['total_chunks'] ?? count((array) ($job['chunk_files'] ?? []))));
    if ($job_id === '' || $current_index >= $total_chunks) {
        return ll_tools_dictionary_import_finish_snapshot_import($job);
    }

    $chunk_path = ll_tools_dictionary_import_get_snapshot_chunk_path($job, $current_index);
    if (!is_readable($chunk_path)) {
        return new WP_Error('ll_tools_dictionary_snapshot_chunk_missing', __('The next dictionary snapshot chunk could not be found.', 'll-tools-text-domain'));
    }

    $payload = file_get_contents($chunk_path);
    if (!is_string($payload) || $payload === '') {
        return new WP_Error('ll_tools_dictionary_snapshot_chunk_read_failed', __('The next dictionary snapshot chunk could not be read.', 'll-tools-text-domain'));
    }

    $chunk_entries = json_decode($payload, true);
    if (!is_array($chunk_entries)) {
        return new WP_Error('ll_tools_dictionary_snapshot_chunk_invalid', __('The next dictionary snapshot chunk is invalid JSON.', 'll-tools-text-domain'));
    }

    $batch_summary = ll_tools_dictionary_import_snapshot_entries($chunk_entries, (array) ($job['options'] ?? []));
    $job['summary'] = ll_tools_dictionary_import_merge_summary(
        is_array($job['summary'] ?? null) ? $job['summary'] : ll_tools_dictionary_import_default_summary(),
        is_array($batch_summary) ? $batch_summary : []
    );

    $job['processed_entries'] = max(0, (int) ($job['processed_entries'] ?? 0)) + count($chunk_entries);
    $job['current_index'] = $current_index + 1;

    if (empty($job['preserve_snapshot_chunks']) && empty($job['pending_step'])) {
        @unlink($chunk_path);
    }

    if ((int) $job['current_index'] >= $total_chunks) {
        return ll_tools_dictionary_import_finish_snapshot_import($job);
    }

    return $job;
}

/**
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_import_process_job(array $job) {
    $phase = sanitize_key((string) ($job['phase'] ?? ''));
    if ($phase === '') {
        $phase = 'import';
        $job['phase'] = $phase;
    }

    if ($phase === 'backup') {
        $processed_job = ll_tools_dictionary_import_process_backup_phase($job);
    } elseif ($phase === 'cleanup') {
        if (sanitize_key((string) ($job['type'] ?? '')) !== 'snapshot') {
            return new WP_Error('ll_tools_dictionary_import_invalid_cleanup_job', __('Only dictionary snapshot overrides can run cleanup batches.', 'll-tools-text-domain'));
        }
        $processed_job = ll_tools_dictionary_import_process_snapshot_cleanup($job);
    } elseif ($phase === 'complete') {
        $processed_job = $job;
    } else {
        $type = sanitize_key((string) ($job['type'] ?? ''));
        if ($type === 'snapshot') {
            $processed_job = ll_tools_dictionary_import_process_snapshot_job($job);
        } elseif ($type === '' || $type === 'tsv') {
            $processed_job = ll_tools_dictionary_import_process_tsv_job($job);
        } else {
            return new WP_Error('ll_tools_dictionary_import_unsupported_job_type', __('This dictionary import job type is no longer supported.', 'll-tools-text-domain'));
        }
    }

    if (is_wp_error($processed_job)) {
        return $processed_job;
    }

    return ll_tools_dictionary_import_finalize_job_history($processed_job);
}

function ll_tools_dictionary_import_get_job_heading(array $job): string {
    $type = sanitize_key((string) ($job['type'] ?? 'tsv'));
    $history_mode = sanitize_key((string) ($job['options']['history_mode'] ?? ''));
    if ($history_mode === 'undo') {
        return __('Dictionary undo restore completed.', 'll-tools-text-domain');
    }
    if ($type === 'legacy') {
        return __('Legacy dictionary migration completed.', 'll-tools-text-domain');
    }
    if ($type === 'snapshot') {
        return sanitize_key((string) ($job['snapshot_mode'] ?? 'merge')) === 'override'
            ? __('Dictionary snapshot override completed.', 'll-tools-text-domain')
            : __('Dictionary snapshot import completed.', 'll-tools-text-domain');
    }

    return __('Dictionary TSV import completed.', 'll-tools-text-domain');
}

function ll_tools_dictionary_import_get_job_summary_html(array $job): string {
    $summary = is_array($job['summary'] ?? null) ? $job['summary'] : ll_tools_dictionary_import_default_summary();
    $summary = ll_tools_dictionary_import_normalize_summary($summary);
    $heading = ll_tools_dictionary_import_get_job_heading($job);
    $type = sanitize_key((string) ($job['type'] ?? 'tsv'));

    if ($type === 'snapshot') {
        $entries_total = max(0, (int) ($job['total_entries'] ?? ($summary['rows_total'] ?? 0)));
        $entries_created = (int) ($summary['entries_created'] ?? 0);
        $entries_updated = (int) ($summary['entries_updated'] ?? 0);
        $entries_deleted = (int) ($summary['entries_deleted'] ?? 0);
        $sources_updated = (int) ($summary['sources_updated'] ?? 0);
        $sources_replaced = (int) ($summary['sources_replaced'] ?? 0);
        $errors = array_values(array_filter(array_map('strval', (array) ($summary['errors'] ?? []))));
        $error_count = max((int) ($summary['error_count'] ?? 0), count($errors));

        ob_start();
        $notice_class = empty($errors) ? 'notice-success' : 'notice-warning';
        echo '<div class="notice ' . esc_attr($notice_class) . '"><p><strong>' . esc_html($heading) . '</strong></p>';
        echo '<p>' . esc_html(sprintf(
            /* translators: 1: processed entries, 2: created entries, 3: updated entries, 4: deleted entries */
            __('Processed %1$d dictionary entries. Created: %2$d. Updated: %3$d. Deleted: %4$d.', 'll-tools-text-domain'),
            $entries_total,
            $entries_created,
            $entries_updated,
            $entries_deleted
        )) . '</p>';

        if ($sources_updated > 0 || $sources_replaced > 0) {
            echo '<p>' . esc_html(sprintf(
                /* translators: 1: updated sources count, 2: replaced sources count */
                __('Dictionary sources updated: %1$d. Source registry replaced entries: %2$d.', 'll-tools-text-domain'),
                $sources_updated,
                $sources_replaced
            )) . '</p>';
        }

        if (!empty($errors)) {
            echo '<p>' . esc_html__('Some snapshot entries could not be imported:', 'll-tools-text-domain') . '</p><ul style="list-style:disc;padding-left:20px;">';
            foreach (array_slice($errors, 0, 8) as $error) {
                echo '<li>' . esc_html($error) . '</li>';
            }
            if ($error_count > 8) {
                echo '<li>' . esc_html(sprintf(
                    /* translators: %d: number of additional hidden errors */
                    __('%d more errors not shown.', 'll-tools-text-domain'),
                    $error_count - 8
                )) . '</li>';
            }
            echo '</ul>';
        }

        echo '</div>';
        return (string) ob_get_clean();
    }

    return ll_tools_get_dictionary_import_summary_html($summary, $heading);
}

/**
 * @param array<string,mixed> $job
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_build_history_entry(array $job): array {
    $summary = is_array($job['summary'] ?? null) ? $job['summary'] : ll_tools_dictionary_import_default_summary();
    $summary = ll_tools_dictionary_import_normalize_summary($summary);
    $type = sanitize_key((string) ($job['type'] ?? 'tsv'));
    $history_mode = sanitize_key((string) ($job['options']['history_mode'] ?? ''));
    $source_label = trim((string) ($job['original_filename'] ?? ''));
    if ($source_label === '') {
        if ($history_mode === 'undo') {
            $source_label = __('Undo restore', 'll-tools-text-domain');
        } elseif ($type === 'legacy') {
            $source_label = __('Legacy dictionary table', 'll-tools-text-domain');
        } elseif ($type === 'snapshot') {
            $source_label = __('Dictionary snapshot', 'll-tools-text-domain');
        } else {
            $source_label = __('Dictionary TSV', 'll-tools-text-domain');
        }
    }

    return [
        'id' => sanitize_text_field((string) ($job['history_entry_id'] ?? wp_generate_uuid4())),
        'job_id' => (string) ($job['id'] ?? ''),
        'type' => $type,
        'history_mode' => $history_mode,
        'source_label' => $source_label,
        'ok' => sanitize_key((string) ($job['status'] ?? '')) === 'completed',
        'finished_at' => time(),
        'summary' => $summary,
        'backup_snapshot_path' => trim((string) ($job['backup_snapshot_path'] ?? '')),
        'backup_snapshot_error' => trim((string) ($job['backup_snapshot_error'] ?? '')),
        'undone_at' => 0,
    ];
}

/**
 * @param array<string,mixed> $job
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_finalize_job_history(array $job): array {
    if (sanitize_key((string) ($job['status'] ?? '')) === 'running' || !empty($job['history_recorded_at'])) {
        return $job;
    }

    $history_entry = ll_tools_dictionary_import_build_history_entry($job);
    $history_id = ll_tools_dictionary_import_append_history_entry($history_entry);
    $job['history_entry_id'] = $history_id;
    $job['history_recorded_at'] = time();

    $source_history_id = sanitize_text_field((string) ($job['options']['undo_history_id'] ?? ''));
    if ($source_history_id !== '' && sanitize_key((string) ($job['options']['history_mode'] ?? '')) === 'undo' && sanitize_key((string) ($job['status'] ?? '')) === 'completed') {
        ll_tools_dictionary_import_update_history_entry($source_history_id, [
            'undone_at' => time(),
            'undo_job_id' => (string) ($job['id'] ?? ''),
        ]);
    }

    return $job;
}

function ll_tools_dictionary_import_history_summary_text(array $summary): string {
    return sprintf(
        /* translators: 1: created entries, 2: updated entries, 3: deleted entries */
        __('Created: %1$d | Updated: %2$d | Deleted: %3$d', 'll-tools-text-domain'),
        (int) ($summary['entries_created'] ?? 0),
        (int) ($summary['entries_updated'] ?? 0),
        (int) ($summary['entries_deleted'] ?? 0)
    );
}

function ll_tools_dictionary_import_can_undo_history_entry(array $entry, int $index = -1): bool {
    $backup_path = trim((string) ($entry['backup_snapshot_path'] ?? ''));
    if ($backup_path === '' || !is_readable($backup_path)) {
        return false;
    }

    if (!empty($entry['undone_at'])) {
        return false;
    }

    if ($index !== 0) {
        return false;
    }

    return true;
}

function ll_tools_render_dictionary_import_history_section(array $entries): void {
    ?>
    <div class="ll-dictionary-import-admin__history">
        <h2><?php esc_html_e('Recent Dictionary Imports', 'll-tools-text-domain'); ?></h2>
        <p class="description"><?php esc_html_e('Undo is available for the latest completed dictionary import while its backup snapshot still exists. Undo restores the whole dictionary using the same resumable batch importer.', 'll-tools-text-domain'); ?></p>

        <?php if (empty($entries)) : ?>
            <p class="description"><?php esc_html_e('No dictionary import history found yet.', 'll-tools-text-domain'); ?></p>
        <?php else : ?>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Time', 'll-tools-text-domain'); ?></th>
                        <th><?php esc_html_e('Type', 'll-tools-text-domain'); ?></th>
                        <th><?php esc_html_e('Source', 'll-tools-text-domain'); ?></th>
                        <th><?php esc_html_e('Changes', 'll-tools-text-domain'); ?></th>
                        <th><?php esc_html_e('Action', 'll-tools-text-domain'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($entries as $index => $entry) : ?>
                        <?php
                        if (!is_array($entry)) {
                            continue;
                        }

                        $finished_at = (int) ($entry['finished_at'] ?? 0);
                        $type = sanitize_key((string) ($entry['type'] ?? 'tsv'));
                        $history_mode = sanitize_key((string) ($entry['history_mode'] ?? ''));
                        $source_label = trim((string) ($entry['source_label'] ?? ''));
                        $summary = is_array($entry['summary'] ?? null) ? $entry['summary'] : [];
                        $can_undo = ll_tools_dictionary_import_can_undo_history_entry($entry, (int) $index);
                        $time_text = $finished_at > 0
                            ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $finished_at)
                            : __('Unknown', 'll-tools-text-domain');
                        $type_label = $history_mode === 'undo'
                            ? __('Undo restore', 'll-tools-text-domain')
                            : ($type === 'legacy'
                                ? __('Legacy migration', 'll-tools-text-domain')
                                : ($type === 'snapshot' ? __('Snapshot import', 'll-tools-text-domain') : __('TSV import', 'll-tools-text-domain')));
                        $status_text = !empty($entry['undone_at'])
                            ? __('Undone', 'll-tools-text-domain')
                            : (!empty($entry['ok']) ? __('Completed', 'll-tools-text-domain') : __('Failed', 'll-tools-text-domain'));
                        $backup_error = trim((string) ($entry['backup_snapshot_error'] ?? ''));
                        ?>
                        <tr>
                            <td><?php echo esc_html($time_text); ?></td>
                            <td><?php echo esc_html($type_label . ' | ' . $status_text); ?></td>
                            <td><?php echo esc_html($source_label !== '' ? $source_label : __('(no source label)', 'll-tools-text-domain')); ?></td>
                            <td>
                                <?php echo esc_html(ll_tools_dictionary_import_history_summary_text($summary)); ?>
                                <?php if ($backup_error !== '') : ?>
                                    <div class="description"><?php echo esc_html(sprintf(__('Undo unavailable: %s', 'll-tools-text-domain'), $backup_error)); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_undo) : ?>
                                    <form method="post" class="ll-dictionary-import-admin__undo-form" data-ll-dictionary-job-form>
                                        <?php wp_nonce_field('ll_tools_dictionary_import', 'll_dictionary_import_nonce'); ?>
                                        <input type="hidden" name="ll_dictionary_action" value="undo_import">
                                        <input type="hidden" name="ll_dictionary_history_id" value="<?php echo esc_attr((string) ($entry['id'] ?? '')); ?>">
                                        <?php submit_button(__('Undo Import', 'll-tools-text-domain'), 'secondary small', 'submit', false); ?>
                                    </form>
                                <?php else : ?>
                                    <span class="description"><?php esc_html_e('Not available', 'll-tools-text-domain'); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_get_job_snapshot(array $job): array {
    $type = sanitize_key((string) ($job['type'] ?? 'tsv'));
    $status = sanitize_key((string) ($job['status'] ?? 'running'));
    $phase = sanitize_key((string) ($job['phase'] ?? ($status === 'completed' ? 'complete' : 'import')));
    $summary = is_array($job['summary'] ?? null) ? $job['summary'] : ll_tools_dictionary_import_default_summary();
    $summary = ll_tools_dictionary_import_normalize_summary($summary);
    $history_mode = sanitize_key((string) ($job['options']['history_mode'] ?? ''));

    if ($phase === 'backup') {
        $processed_units = max(0, (int) ($job['backup_processed_entries'] ?? 0));
        $total_units = max(0, (int) ($job['backup_total_entries'] ?? 0));
    } elseif ($phase === 'cleanup') {
        $processed_units = max(0, (int) ($job['cleanup_processed_entries'] ?? 0));
        $total_units = max(0, (int) ($job['cleanup_total_entries'] ?? 0));
    } elseif ($type === 'legacy') {
        $processed_units = max(0, (int) ($job['processed_rows'] ?? 0));
        $total_units = max(0, (int) ($job['total_rows'] ?? 0));
    } elseif ($type === 'snapshot') {
        $processed_units = max(0, (int) ($job['processed_entries'] ?? 0));
        $total_units = max(0, (int) ($job['total_entries'] ?? 0));
    } else {
        $processed_units = max(0, (int) ($job['processed_groups'] ?? 0));
        $total_units = max(0, (int) ($job['total_groups'] ?? 0));
    }

    $progress_percent = $total_units > 0 ? (int) floor(min(100, ($processed_units / $total_units) * 100)) : 0;
    if ($status === 'completed') {
        $progress_percent = 100;
    }

    if ($phase === 'backup') {
        $progress_text = $total_units > 0
            ? sprintf(
                /* translators: 1: backed-up dictionary entries, 2: total dictionary entries */
                __('Backed up %1$d of %2$d dictionary entries.', 'll-tools-text-domain'),
                $processed_units,
                $total_units
            )
            : __('Preparing the rollback backup.', 'll-tools-text-domain');
        $detail_text = __('The import has not started yet. The current dictionary is being saved in bounded backup chunks.', 'll-tools-text-domain');
    } elseif ($phase === 'cleanup') {
        $progress_text = $total_units > 0
            ? sprintf(
                /* translators: 1: checked dictionary entries, 2: total dictionary entries */
                __('Checked %1$d of %2$d existing entries for override cleanup.', 'll-tools-text-domain'),
                $processed_units,
                $total_units
            )
            : __('Preparing bounded override cleanup.', 'll-tools-text-domain');
        $detail_text = sprintf(
            /* translators: 1: created entries, 2: updated entries, 3: deleted entries */
            __('Imported entries are protected. Created %1$d, updated %2$d, and deleted %3$d missing entries so far.', 'll-tools-text-domain'),
            max(0, (int) ($summary['entries_created'] ?? 0)),
            max(0, (int) ($summary['entries_updated'] ?? 0)),
            max(0, (int) ($summary['entries_deleted'] ?? 0))
        );
    } elseif ($type === 'legacy') {
        $progress_text = sprintf(
            /* translators: 1: processed row count, 2: total row count */
            __('Processed %1$d of %2$d source rows.', 'll-tools-text-domain'),
            max(0, (int) ($job['processed_rows'] ?? 0)),
            max(0, (int) ($job['total_rows'] ?? 0))
        );
        $detail_text = sprintf(
            /* translators: 1: created entry count, 2: updated entry count, 3: skipped row count */
            __('Created %1$d, updated %2$d, skipped %3$d rows so far.', 'll-tools-text-domain'),
            max(0, (int) ($summary['entries_created'] ?? 0)),
            max(0, (int) ($summary['entries_updated'] ?? 0)),
            max(0, (int) ($summary['rows_skipped_empty'] ?? 0)) + max(0, (int) ($summary['rows_skipped_review'] ?? 0))
        );
    } elseif ($type === 'snapshot') {
        $progress_text = sprintf(
            /* translators: 1: processed dictionary entries, 2: total dictionary entries */
            __('Processed %1$d of %2$d dictionary entries.', 'll-tools-text-domain'),
            max(0, (int) ($job['processed_entries'] ?? 0)),
            max(0, (int) ($job['total_entries'] ?? 0))
        );
        $detail_text = sprintf(
            /* translators: 1: created entries, 2: updated entries, 3: deleted entries, 4: updated sources */
            __('Created %1$d, updated %2$d, deleted %3$d, sources updated %4$d so far.', 'll-tools-text-domain'),
            max(0, (int) ($summary['entries_created'] ?? 0)),
            max(0, (int) ($summary['entries_updated'] ?? 0)),
            max(0, (int) ($summary['entries_deleted'] ?? 0)),
            max(0, (int) ($summary['sources_updated'] ?? 0))
        );
    } else {
        $progress_text = sprintf(
            /* translators: 1: processed headword count, 2: total headword count */
            __('Imported %1$d of %2$d dictionary headwords.', 'll-tools-text-domain'),
            max(0, (int) ($job['processed_groups'] ?? 0)),
            max(0, (int) ($job['total_groups'] ?? 0))
        );
        $detail_text = sprintf(
            /* translators: 1: created entry count, 2: updated entry count, 3: skipped empty row count */
            __('Created %1$d, updated %2$d, skipped %3$d empty rows so far.', 'll-tools-text-domain'),
            max(0, (int) ($summary['entries_created'] ?? 0)),
            max(0, (int) ($summary['entries_updated'] ?? 0)),
            max(0, (int) ($summary['rows_skipped_empty'] ?? 0))
        );
    }

    $backup_warning = trim((string) ($job['backup_snapshot_error'] ?? ''));
    if ($backup_warning !== '') {
        $detail_text .= ' ' . sprintf(
            /* translators: %s: backup warning */
            __('Undo backup was not created: %s', 'll-tools-text-domain'),
            $backup_warning
        );
    }

    $advice_title = __('Keep This Tab Open', 'll-tools-text-domain');
    $advice_text = __('Keep this tab open while the import runs. Temporary connection drops will retry automatically. If you close the tab, reopen this screen to continue from the last saved batch.', 'll-tools-text-domain');
    if ($status === 'completed') {
        $advice_title = __('Safe To Close', 'll-tools-text-domain');
        $advice_text = __('The import finished successfully. You can close this window.', 'll-tools-text-domain');
    } elseif ($status === 'failed') {
        $advice_title = __('Import Paused', 'll-tools-text-domain');
        $advice_text = __('The import stopped because of an error. Fix the problem and reopen this screen to try again.', 'll-tools-text-domain');
    }

    return [
        'id' => (string) ($job['id'] ?? ''),
        'type' => $type,
        'phase' => $phase,
        'status' => $status,
        'status_label' => $status === 'completed'
            ? __('Completed', 'll-tools-text-domain')
            : ($status === 'failed'
                ? __('Failed', 'll-tools-text-domain')
                : ($phase === 'backup'
                    ? __('Backing Up', 'll-tools-text-domain')
                    : ($phase === 'cleanup' ? __('Cleaning Up', 'll-tools-text-domain') : __('Importing', 'll-tools-text-domain')))),
        'title' => $history_mode === 'undo'
            ? __('Dictionary Undo Restore', 'll-tools-text-domain')
            : ($type === 'legacy'
                ? __('Legacy Dictionary Migration', 'll-tools-text-domain')
                : ($type === 'snapshot'
                    ? (sanitize_key((string) ($job['snapshot_mode'] ?? 'merge')) === 'override'
                        ? __('Dictionary Snapshot Override', 'll-tools-text-domain')
                        : __('Dictionary Snapshot Import', 'll-tools-text-domain'))
                    : __('Dictionary TSV Import', 'll-tools-text-domain'))),
        'original_filename' => (string) ($job['original_filename'] ?? ''),
        'progress_percent' => $progress_percent,
        'progress_text' => $progress_text,
        'detail_text' => $detail_text,
        'advice_title' => $advice_title,
        'advice_text' => $advice_text,
        'summary' => $summary,
        'summary_html' => ($status === 'completed' || $status === 'failed')
            ? ll_tools_dictionary_import_get_job_summary_html($job)
            : '',
        'error_message' => trim((string) ($job['error_message'] ?? '')),
        'has_more' => $status === 'running',
        'updated_at' => max(0, (int) ($job['updated_at'] ?? 0)),
    ];
}

function ll_tools_dictionary_import_get_relevant_job(string $job_id = ''): ?array {
    $job_id = trim(sanitize_text_field($job_id));
    if ($job_id !== '') {
        return ll_tools_dictionary_import_get_job($job_id);
    }

    $running_job = ll_tools_dictionary_import_get_running_job();
    if (is_array($running_job)) {
        return $running_job;
    }

    $last_job_id = ll_tools_dictionary_import_get_last_job_id();
    if ($last_job_id === '') {
        return null;
    }

    return ll_tools_dictionary_import_get_job($last_job_id);
}

function ll_tools_dictionary_import_enqueue_admin_assets(string $hook_suffix): void {
    if ($hook_suffix !== 'tools_page_ll-dictionary-import') {
        return;
    }
    if (!ll_tools_current_user_can_dictionary_import()) {
        return;
    }

    ll_enqueue_asset_by_timestamp('/css/dictionary-import-admin.css', 'll-tools-dictionary-import-admin');
    ll_enqueue_asset_by_timestamp('/js/dictionary-import-admin.js', 'll-tools-dictionary-import-admin', ['jquery'], true);
    wp_localize_script('ll-tools-dictionary-import-admin', 'llDictionaryImportAdmin', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('ll_tools_dictionary_import_ajax'),
        'statusAction' => 'll_tools_dictionary_import_status',
        'startAction' => 'll_tools_dictionary_import_start_job',
        'processAction' => 'll_tools_dictionary_import_process_job',
        'strings' => [
            'starting' => __('Preparing the dictionary job…', 'll-tools-text-domain'),
            'running' => __('Dictionary job in progress…', 'll-tools-text-domain'),
            'failed' => __('The dictionary job request failed. Reopen this page to resume.', 'll-tools-text-domain'),
            'retrying' => __('The dictionary job connection dropped. Checking whether it can resume…', 'll-tools-text-domain'),
            'alreadyRunning' => __('Another dictionary job is already running. Finish or resume that one first.', 'll-tools-text-domain'),
        ],
    ]);
}
add_action('admin_enqueue_scripts', 'll_tools_dictionary_import_enqueue_admin_assets');

function ll_tools_dictionary_import_start_job(string $action, array $options, string $history_id = '') {
    $lease = ll_tools_mutation_job_acquire('dictionary-import', 'start');
    if (is_wp_error($lease)) {
        return $lease;
    }
    try {
        $read_error = null;
        $running = ll_tools_dictionary_import_get_running_job($read_error);
        if ($read_error) {
            return $read_error;
        }
        if ($running !== null) {
            return new WP_Error('ll_tools_dictionary_import_running', __('Another dictionary import is already running. Resume or finish it before starting a new one.', 'll-tools-text-domain'), ['status' => 409, 'running' => $running]);
        }
        $options['start_lease'] = $lease;
        if ($action === 'import_snapshot') {
            return ll_tools_dictionary_import_create_snapshot_job_from_upload($options);
        }
        if ($action === 'undo_import') {
            return ll_tools_dictionary_import_create_undo_job($history_id, $lease);
        }
        return ll_tools_dictionary_import_create_tsv_job_from_upload($options);
    } finally {
        ll_tools_mutation_job_release($lease);
    }
}

function ll_tools_dictionary_import_ajax_start_job(): void {
    if (!ll_tools_current_user_can_dictionary_import()) {
        wp_send_json_error(['message' => __('You do not have permission to run dictionary imports.', 'll-tools-text-domain')], 403);
    }

    check_ajax_referer('ll_tools_dictionary_import_ajax', 'nonce');

    $selected_wordset_id = isset($_POST['ll_dictionary_wordset_id']) ? max(0, (int) wp_unslash((string) $_POST['ll_dictionary_wordset_id'])) : 0;
    $entry_lang = isset($_POST['ll_dictionary_entry_lang']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_entry_lang']))) : '';
    $def_lang = isset($_POST['ll_dictionary_def_lang']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_def_lang']))) : '';
    $replace_existing_senses = isset($_POST['ll_dictionary_replace_existing_senses']) && wp_unslash((string) $_POST['ll_dictionary_replace_existing_senses']) === '1';
    $action = isset($_POST['ll_dictionary_action']) ? sanitize_key((string) wp_unslash((string) $_POST['ll_dictionary_action'])) : 'import_tsv';
    $snapshot_mode = isset($_POST['ll_dictionary_snapshot_mode']) && sanitize_key((string) wp_unslash((string) $_POST['ll_dictionary_snapshot_mode'])) === 'override'
        ? 'override'
        : 'merge';
    $history_id = isset($_POST['ll_dictionary_history_id']) ? sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_history_id'])) : '';

    if ($selected_wordset_id > 0) {
        if ($entry_lang === '' && function_exists('ll_tools_get_wordset_target_language')) {
            $entry_lang = (string) ll_tools_get_wordset_target_language([$selected_wordset_id]);
        }
        if ($def_lang === '' && function_exists('ll_tools_get_wordset_translation_language')) {
            $def_lang = (string) ll_tools_get_wordset_translation_language([$selected_wordset_id]);
        }
    }

    $import_options = [
        'wordset_id' => $selected_wordset_id,
        'entry_lang' => $entry_lang,
        'def_lang' => $def_lang,
        'replace_existing_senses' => $replace_existing_senses,
        'snapshot_mode' => $snapshot_mode,
    ];

    $job = ll_tools_dictionary_import_start_job($action, $import_options, $history_id);
    if (is_wp_error($job)) {
        $data = (array) $job->get_error_data();
        $payload = ['message' => $job->get_error_message()];
        if (isset($data['running'])) {
            $payload['job'] = ll_tools_dictionary_import_get_job_snapshot($data['running']);
        }
        wp_send_json_error($payload, (int) ($data['status'] ?? 400));
    }

    if (sanitize_key((string) ($job['status'] ?? '')) !== 'running') {
        $job = ll_tools_dictionary_import_finalize_job_history($job);
        $job = ll_tools_dictionary_import_save_job((string) ($job['id'] ?? ''), $job);
    }

    wp_send_json_success([
        'job' => ll_tools_dictionary_import_get_job_snapshot($job),
    ]);
}
add_action('wp_ajax_ll_tools_dictionary_import_start_job', 'll_tools_dictionary_import_ajax_start_job');

function ll_tools_dictionary_import_ajax_status(): void {
    if (!ll_tools_current_user_can_dictionary_import()) {
        wp_send_json_error(['message' => __('You do not have permission to view dictionary imports.', 'll-tools-text-domain')], 403);
    }

    check_ajax_referer('ll_tools_dictionary_import_ajax', 'nonce');

    $job_id = isset($_POST['job_id']) ? sanitize_text_field(wp_unslash((string) $_POST['job_id'])) : '';
    $job = ll_tools_dictionary_import_get_relevant_job($job_id);
    if (!is_array($job)) {
        wp_send_json_success(['job' => null]);
    }

    wp_send_json_success([
        'job' => ll_tools_dictionary_import_get_job_snapshot($job),
    ]);
}
add_action('wp_ajax_ll_tools_dictionary_import_status', 'll_tools_dictionary_import_ajax_status');

/** Serialize one dictionary batch and its checkpoint across browser and CLI workers. */
function ll_tools_dictionary_import_advance_job(string $job_id) {
    $lease = ll_tools_dictionary_import_claim_job_lock($job_id);
    if (is_wp_error($lease)) {
        return $lease;
    }

    try {
        $option = ll_tools_dictionary_import_get_job_option_key($job_id);
        $job = ll_tools_mutation_job_read_option($option);
        if (is_wp_error($job)) {
            return $job;
        }
        if (!is_array($job) || ($job['id'] ?? null) !== $job_id) {
            return new WP_Error('ll_tools_dictionary_import_job_missing', __('The requested import job could not be found.', 'll-tools-text-domain'), ['status' => 404]);
        }
        if (($job['status'] ?? '') !== 'running') {
            return $job;
        }

        $interrupted = !empty($job['pending_step']);
        if ($interrupted) {
            $processed = ll_tools_mutation_job_recovery_error();
        } else {
            $marked = $job;
            $marked['pending_step'] = $lease['token'];
            $job = ll_tools_mutation_job_write_option($option, $marked, $lease, $job);
            if (is_wp_error($job)) {
                return $job;
            }
            $processed = ll_tools_dictionary_import_process_job($job);
        }

        $failure = is_wp_error($processed) ? $processed : null;
        if ($failure) {
            $processed = $job;
            $processed['status'] = 'failed';
            $processed['error_message'] = $failure->get_error_message();
            $processed['summary'] = ll_tools_dictionary_import_merge_summary(
                (array) ($job['summary'] ?? []),
                ['errors' => [$failure->get_error_message()], 'error_count' => 1]
            );
            // An interrupted step may have already appended its history record.
            if (!$interrupted) {
                $processed = ll_tools_dictionary_import_finalize_job_history($processed);
            }
        }

        unset($processed['pending_step']);
        $processed['summary'] = ll_tools_dictionary_import_normalize_summary((array) ($processed['summary'] ?? []));
        $processed['updated_at'] = time();
        $saved = ll_tools_mutation_job_write_option($option, $processed, $lease, $job);
        if (is_wp_error($saved)) {
            return $saved;
        }
        if ($failure) {
            ll_tools_dictionary_import_clear_active_job_id($job_id);
            $failure->add_data(['status' => $interrupted ? 409 : 500, 'job' => ll_tools_dictionary_import_get_job_snapshot($saved)]);
            return $failure;
        }
        // Keep the input available for inspection if a write or its
        // acknowledgement fails. Only a persisted cursor can retire a chunk.
        $cursor = (int) ($job['current_index'] ?? 0);
        if ((int) ($saved['current_index'] ?? 0) === $cursor + 1 && empty($job['preserve_snapshot_chunks'])) {
            $chunk_path = ll_tools_dictionary_import_get_snapshot_chunk_path($job, $cursor);
            if (is_file($chunk_path)) {
                @unlink($chunk_path);
            }
        }
        if (($saved['status'] ?? '') === 'completed') {
            ll_tools_dictionary_import_cleanup_completed_job($saved);
        }
        return $saved;
    } finally {
        ll_tools_dictionary_import_release_job_lock($job_id, $lease);
    }
}

function ll_tools_dictionary_import_ajax_process_job(): void {
    if (!ll_tools_current_user_can_dictionary_import()) {
        wp_send_json_error(['message' => __('You do not have permission to process dictionary imports.', 'll-tools-text-domain')], 403);
    }

    check_ajax_referer('ll_tools_dictionary_import_ajax', 'nonce');

    $job_id = isset($_POST['job_id']) ? sanitize_text_field(wp_unslash((string) $_POST['job_id'])) : '';
    $result = ll_tools_dictionary_import_advance_job($job_id);
    if (is_wp_error($result)) {
        if ($result->get_error_code() === 'll_tools_mutation_job_locked') {
            $fresh = ll_tools_mutation_job_read_option(ll_tools_dictionary_import_get_job_option_key($job_id));
            if (is_array($fresh)) {
                wp_send_json_success(['job' => ll_tools_dictionary_import_get_job_snapshot($fresh), 'locked' => true]);
            }
        }
        $data = (array) $result->get_error_data();
        $payload = ['message' => $result->get_error_message()];
        if (isset($data['job'])) {
            $payload['job'] = $data['job'];
        }
        wp_send_json_error($payload, (int) ($data['status'] ?? 500));
    }
    wp_send_json_success(['job' => ll_tools_dictionary_import_get_job_snapshot($result)]);
}
add_action('wp_ajax_ll_tools_dictionary_import_process_job', 'll_tools_dictionary_import_ajax_process_job');

/**
 * Render the dictionary import screen.
 */
function ll_tools_render_dictionary_import_page(): void {
    if (!ll_tools_current_user_can_dictionary_import()) {
        return;
    }

    $selected_wordset_id = isset($_POST['ll_dictionary_wordset_id']) ? max(0, (int) wp_unslash((string) $_POST['ll_dictionary_wordset_id'])) : 0;
    $entry_lang = isset($_POST['ll_dictionary_entry_lang']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_entry_lang']))) : '';
    $def_lang = isset($_POST['ll_dictionary_def_lang']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_def_lang']))) : '';
    $replace_existing_senses = isset($_POST['ll_dictionary_replace_existing_senses']) && wp_unslash((string) $_POST['ll_dictionary_replace_existing_senses']) === '1';
    $snapshot_mode = isset($_POST['ll_dictionary_snapshot_mode']) && sanitize_key((string) wp_unslash((string) $_POST['ll_dictionary_snapshot_mode'])) === 'override'
        ? 'override'
        : 'merge';
    $summary = null;
    $summary_heading = '';
    $errors = [];
    $fallback_job = null;

    if ($selected_wordset_id > 0) {
        if ($entry_lang === '' && function_exists('ll_tools_get_wordset_target_language')) {
            $entry_lang = (string) ll_tools_get_wordset_target_language([$selected_wordset_id]);
        }
        if ($def_lang === '' && function_exists('ll_tools_get_wordset_translation_language')) {
            $def_lang = (string) ll_tools_get_wordset_translation_language([$selected_wordset_id]);
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ll_dictionary_import_nonce'])) {
        check_admin_referer('ll_tools_dictionary_import', 'll_dictionary_import_nonce');

        $action = isset($_POST['ll_dictionary_action']) ? sanitize_key((string) wp_unslash($_POST['ll_dictionary_action'])) : '';
        $import_options = [
            'wordset_id' => $selected_wordset_id,
            'entry_lang' => $entry_lang,
            'def_lang' => $def_lang,
            'replace_existing_senses' => $replace_existing_senses,
        ];

        if ($action === 'import_tsv') {
            $fallback_job = ll_tools_dictionary_import_start_job($action, $import_options);
            if (is_wp_error($fallback_job)) {
                $errors[] = $fallback_job->get_error_message();
                $data = (array) $fallback_job->get_error_data();
                $fallback_job = $data['running'] ?? null;
            } elseif (sanitize_key((string) ($fallback_job['status'] ?? '')) !== 'running') {
                $fallback_job = ll_tools_dictionary_import_finalize_job_history($fallback_job);
                $fallback_job = ll_tools_dictionary_import_save_job((string) ($fallback_job['id'] ?? ''), $fallback_job);
                $summary = is_array($fallback_job['summary'] ?? null) ? $fallback_job['summary'] : null;
                $summary_heading = ll_tools_dictionary_import_get_job_heading($fallback_job);
            }
        }
    }

    $wordsets = ll_tools_dictionary_import_get_wordsets();
    $recent_imports = ll_tools_dictionary_import_get_recent_history_entries();
    $sources_url = function_exists('ll_tools_get_tools_page_url')
        ? ll_tools_get_tools_page_url('ll-dictionary-sources')
        : admin_url('tools.php?page=ll-dictionary-sources');
    ?>
    <div class="wrap ll-dictionary-import-admin">
        <h1><?php esc_html_e('LL Dictionary Manager', 'll-tools-text-domain'); ?></h1>
        <p>
            <?php esc_html_e('Manage dictionary TSV imports, whole-site snapshot imports, and exports in one place. TSV rows are grouped by headword so search, browse, bulk translations, and word-linking all use the same data.', 'll-tools-text-domain'); ?>
        </p>
        <div class="ll-dictionary-import-admin__nav-card">
            <div>
                <h2 class="ll-dictionary-import-admin__nav-title"><?php esc_html_e('Dictionary Sources', 'll-tools-text-domain'); ?></h2>
                <p class="ll-dictionary-import-admin__nav-copy">
                    <?php
                    echo wp_kses_post(sprintf(
                        /* translators: %s: URL to the dictionary sources screen */
                        __('Use the <a href="%s">Dictionary Sources</a> screen to define per-dictionary attribution text, source detail URLs, and default dialect tags before importing rows from a new source.', 'll-tools-text-domain'),
                        esc_url($sources_url)
                    ));
                    ?>
                </p>
            </div>
            <div class="ll-dictionary-import-admin__nav-actions">
                <a class="button button-primary" href="<?php echo esc_url($sources_url); ?>"><?php esc_html_e('Manage Dictionary Sources', 'll-tools-text-domain'); ?></a>
            </div>
        </div>
        <p>
            <?php esc_html_e('Whole-site dictionary snapshots preserve stable import keys so you can export the site dictionary, edit it locally, then reimport it in override mode without breaking linked learning words that already point at those dictionary entries.', 'll-tools-text-domain'); ?>
        </p>

        <div class="card" style="max-width:920px;margin-top:20px;">
            <h2><?php esc_html_e('Export Whole Dictionary Snapshot', 'll-tools-text-domain'); ?></h2>
            <p><?php esc_html_e('Exports every LL Tools dictionary entry on this site, plus the dictionary source registry, as a JSON snapshot. Keep each entry\'s import_key intact when editing so override imports update the existing entry instead of creating a new one.', 'll-tools-text-domain'); ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ll_tools_dictionary_export_snapshot">
                <?php wp_nonce_field('ll_tools_dictionary_export_snapshot', 'll_dictionary_export_snapshot_nonce'); ?>
                <?php submit_button(__('Export Dictionary Snapshot', 'll-tools-text-domain'), 'secondary', 'submit', false); ?>
            </form>
        </div>

        <div id="ll-dictionary-import-runtime" class="ll-dictionary-import-admin__runtime" hidden>
            <div class="ll-dictionary-import-admin__status-card">
                <div class="ll-dictionary-import-admin__status-head">
                    <div>
                        <h2 class="ll-dictionary-import-admin__status-title"></h2>
                        <p class="ll-dictionary-import-admin__status-subtitle"></p>
                    </div>
                    <span class="ll-dictionary-import-admin__status-pill"></span>
                </div>
                <div class="ll-dictionary-import-admin__progress" aria-hidden="true">
                    <span class="ll-dictionary-import-admin__progress-bar"></span>
                </div>
                <p class="ll-dictionary-import-admin__progress-text"></p>
                <p class="ll-dictionary-import-admin__detail-text"></p>
                <div class="ll-dictionary-import-admin__advice">
                    <strong class="ll-dictionary-import-admin__advice-title"></strong>
                    <p class="ll-dictionary-import-admin__advice-text"></p>
                </div>
                <div class="ll-dictionary-import-admin__error notice notice-error inline" hidden>
                    <p class="ll-dictionary-import-admin__error-text"></p>
                </div>
            </div>
        </div>

        <div id="ll-dictionary-import-summary-area">
            <?php foreach ($errors as $error) : ?>
                <div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div>
            <?php endforeach; ?>

            <?php if (is_array($summary)) : ?>
                <?php ll_tools_render_dictionary_import_summary($summary, $summary_heading); ?>
            <?php endif; ?>

            <?php if (is_array($fallback_job) && sanitize_key((string) ($fallback_job['status'] ?? '')) === 'running') : ?>
                <noscript>
                    <div class="notice notice-info">
                        <p><?php esc_html_e('A resumable dictionary import job is ready. JavaScript is required to advance its saved batches.', 'll-tools-text-domain'); ?></p>
                    </div>
                </noscript>
            <?php endif; ?>
        </div>

        <form method="post" enctype="multipart/form-data" style="margin-top:20px;" id="ll-dictionary-import-form" data-ll-dictionary-job-form>
            <?php wp_nonce_field('ll_tools_dictionary_import', 'll_dictionary_import_nonce'); ?>
            <input type="hidden" name="ll_dictionary_action" value="import_tsv">

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="ll-dictionary-tsv"><?php esc_html_e('TSV File', 'll-tools-text-domain'); ?></label></th>
                    <td>
                        <input type="file" name="ll_dictionary_tsv" id="ll-dictionary-tsv" accept=".tsv,text/tab-separated-values" required>
                        <p class="description">
                            <?php esc_html_e('Expected columns: entry, definition, gender_number, entry_type, parent, needs_review, page_number. Header-based TSVs can also include translation_is_ai, part_of_speech_slug, pos_slug, source_id, source_dictionary, source_attribution_text, source_attribution_url, source_default_dialects, source_row_idx, raw_headword, title_keys, dialect, dialects, FLEx columns like headword_zza, all_forms_zza, sense_guid, part_of_speech_abbr_tr, part_of_speech_tr, examples_zza, example_translations_tr, semantic_domains, source_entry, and multilingual gloss columns like definition_full_tr, definition_tr, gloss_tr, reversal_tr, translation_en, and definition_full_de.', 'll-tools-text-domain'); ?>
                        </p>
                        <p class="description">
                            <?php esc_html_e('Large imports now run in short batches with a live progress bar. Keep this window open while the import is running; if you close it, reopening this screen will let you resume the same job.', 'll-tools-text-domain'); ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ll-dictionary-wordset"><?php esc_html_e('Word Set', 'll-tools-text-domain'); ?></label></th>
                    <td>
                        <select name="ll_dictionary_wordset_id" id="ll-dictionary-wordset">
                            <option value="0"><?php esc_html_e('No word set scope', 'll-tools-text-domain'); ?></option>
                            <?php foreach ($wordsets as $wordset) : ?>
                                <option value="<?php echo esc_attr((string) $wordset->term_id); ?>" <?php selected($selected_wordset_id, (int) $wordset->term_id); ?>>
                                    <?php echo esc_html((string) $wordset->name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">
                            <?php esc_html_e('Use a word set when this dictionary belongs to one language/course only. Leave it unscoped for combined or pan-dialect dictionaries. Existing headwords are matched within the same import scope.', 'll-tools-text-domain'); ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ll-dictionary-entry-lang"><?php esc_html_e('Entry Language', 'll-tools-text-domain'); ?></label></th>
                    <td><input type="text" class="regular-text" name="ll_dictionary_entry_lang" id="ll-dictionary-entry-lang" value="<?php echo esc_attr($entry_lang); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ll-dictionary-def-lang"><?php esc_html_e('Definition Language', 'll-tools-text-domain'); ?></label></th>
                    <td><input type="text" class="regular-text" name="ll_dictionary_def_lang" id="ll-dictionary-def-lang" value="<?php echo esc_attr($def_lang); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Import Options', 'll-tools-text-domain'); ?></th>
                    <td>
                        <label style="display:block;">
                            <input type="checkbox" name="ll_dictionary_replace_existing_senses" value="1" <?php checked($replace_existing_senses); ?>>
                            <?php esc_html_e('Replace existing structured senses for matching headwords instead of merging.', 'll-tools-text-domain'); ?>
                        </label>
                    </td>
                </tr>
            </table>

            <?php submit_button(__('Import Dictionary TSV', 'll-tools-text-domain')); ?>
        </form>

        <hr style="margin:28px 0;">

        <h2><?php esc_html_e('Import Whole Dictionary Snapshot', 'll-tools-text-domain'); ?></h2>
        <p><?php esc_html_e('Upload a JSON snapshot previously exported from LL Tools. Merge mode adds and updates entries from the file. Override mode makes the site dictionary match the file exactly, deleting dictionary entries and source-registry items that are not present in the uploaded snapshot.', 'll-tools-text-domain'); ?></p>
        <form method="post" enctype="multipart/form-data" id="ll-dictionary-snapshot-form" data-ll-dictionary-job-form>
            <?php wp_nonce_field('ll_tools_dictionary_import', 'll_dictionary_import_nonce'); ?>
            <input type="hidden" name="ll_dictionary_action" value="import_snapshot">

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="ll-dictionary-snapshot"><?php esc_html_e('Snapshot File', 'll-tools-text-domain'); ?></label></th>
                    <td>
                        <input type="file" name="ll_dictionary_snapshot" id="ll-dictionary-snapshot" accept=".json,application/json" required>
                        <p class="description"><?php esc_html_e('Use the whole-site JSON snapshot exported from this screen. Large snapshot imports run in the same resumable browser batches as TSV imports.', 'll-tools-text-domain'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ll-dictionary-snapshot-mode"><?php esc_html_e('Import Mode', 'll-tools-text-domain'); ?></label></th>
                    <td>
                        <select name="ll_dictionary_snapshot_mode" id="ll-dictionary-snapshot-mode">
                            <option value="merge" <?php selected($snapshot_mode, 'merge'); ?>><?php esc_html_e('Merge into existing dictionary', 'll-tools-text-domain'); ?></option>
                            <option value="override" <?php selected($snapshot_mode, 'override'); ?>><?php esc_html_e('Override site dictionary from snapshot', 'll-tools-text-domain'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Override mode updates matching entries by import_key, keeps linked learning words attached to those entries, and deletes dictionary entries that are missing from the snapshot.', 'll-tools-text-domain'); ?></p>
                    </td>
                </tr>
            </table>

            <?php submit_button(__('Import Dictionary Snapshot', 'll-tools-text-domain'), 'primary', 'submit', false); ?>
        </form>

        <hr style="margin:28px 0;">
        <?php ll_tools_render_dictionary_import_history_section($recent_imports); ?>
    </div>
    <?php
}
