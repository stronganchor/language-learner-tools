<?php
if (!defined('WPINC')) { die; }

require_once __DIR__ . '/mutation-job-state.php';
require_once __DIR__ . '/ipa-keyboard-analysis.php';

function ll_tools_ipa_keyboard_aggregate_schema_version(): int {
    return 1;
}

function ll_tools_ipa_keyboard_symbol_summary_meta_key(): string {
    return 'll_tools_ipa_symbol_summary';
}

function ll_tools_ipa_keyboard_get_transcription_mode_for_wordset(int $wordset_id): string {
    static $runtime_cache = [];

    $cache_key = get_current_blog_id() . ':' . $wordset_id;
    if (isset($runtime_cache[$cache_key])) {
        return $runtime_cache[$cache_key];
    }

    $mode = function_exists('ll_tools_get_wordset_recording_transcription_mode')
        ? sanitize_key((string) ll_tools_get_wordset_recording_transcription_mode($wordset_id > 0 ? [$wordset_id] : [], true))
        : 'ipa';
    $runtime_cache[$cache_key] = in_array($mode, ['disabled', 'ipa', 'transliteration', 'transcription'], true) ? $mode : 'ipa';
    return $runtime_cache[$cache_key];
}

function ll_tools_ipa_keyboard_get_cached_keyboard_inventory(
    int $wordset_id,
    string $transcription_mode = '',
    array $candidate_recordings = []
): array {
    $mode = in_array($transcription_mode, ['ipa', 'transliteration', 'transcription'], true)
        ? $transcription_mode
        : ll_tools_ipa_keyboard_get_transcription_mode_for_wordset($wordset_id);
    $illegal_symbols = function_exists('ll_tools_get_wordset_secondary_text_illegal_symbols')
        ? ll_tools_get_wordset_secondary_text_illegal_symbols($wordset_id, $mode)
        : [];
    // Search and save responses deliberately pass only a bounded recording
    // window here. Keep the keyboard complete by starting from the compact,
    // materialized wordset inventory and its last-known recording counts, then
    // merge any symbols that are new in the current window. Reading these term
    // meta values is bounded by the IPA symbol inventory, not by wordset size.
    $cached_symbols = function_exists('ll_tools_word_grid_get_wordset_ipa_special_chars')
        ? ll_tools_word_grid_get_wordset_ipa_special_chars($wordset_id)
        : array_values((array) get_term_meta($wordset_id, 'll_wordset_ipa_special_chars', true));
    $summary_raw = ll_tools_ipa_inventory_symbol_summary($wordset_id);
    $summary = is_array($summary_raw) ? $summary_raw : [];
    $summary_counts = (int) ($summary['version'] ?? 0) === ll_tools_ipa_keyboard_aggregate_schema_version()
        && is_array($summary['recording_counts'] ?? null)
        ? (array) $summary['recording_counts']
        : [];

    $recording_counts = [];
    foreach ($summary_counts as $symbol => $count) {
        $normalized = ll_tools_ipa_keyboard_normalize_ipa_token((string) $symbol, $mode);
        if ($normalized === '') {
            continue;
        }
        if (function_exists('ll_tools_secondary_text_token_has_illegal_symbol')
            && ll_tools_secondary_text_token_has_illegal_symbol($normalized, $illegal_symbols) !== '') {
            continue;
        }
        $recording_counts[$normalized] = max(0, (int) $count);
    }

    $candidate_recording_counts = [];
    foreach ($candidate_recordings as $recording) {
        if (!is_array($recording) || !empty($recording['review_fields']['recording_ipa'])) {
            continue;
        }
        $tokens = function_exists('ll_tools_word_grid_tokenize_ipa')
            ? ll_tools_word_grid_tokenize_ipa((string) ($recording['recording_ipa'] ?? ''), $mode)
            : preg_split('//u', (string) ($recording['recording_ipa'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $seen = [];
        foreach ((array) $tokens as $token) {
            $token = ll_tools_ipa_keyboard_normalize_ipa_token((string) $token, $mode);
            if ($token === '' || isset($seen[$token])) {
                continue;
            }
            if (function_exists('ll_tools_word_grid_is_special_ipa_token')
                && !ll_tools_word_grid_is_special_ipa_token($token, $mode)) {
                continue;
            }
            if (function_exists('ll_tools_secondary_text_token_has_illegal_symbol')
                && ll_tools_secondary_text_token_has_illegal_symbol($token, $illegal_symbols) !== '') {
                continue;
            }
            $seen[$token] = true;
            $candidate_recording_counts[$token] = (int) ($candidate_recording_counts[$token] ?? 0) + 1;
        }
    }
    foreach ($candidate_recording_counts as $symbol => $count) {
        $recording_counts[$symbol] = max((int) ($recording_counts[$symbol] ?? 0), (int) $count);
    }

    $symbols = [];
    foreach (array_merge((array) $cached_symbols, array_keys($recording_counts)) as $symbol) {
        $normalized = ll_tools_ipa_keyboard_normalize_ipa_token((string) $symbol, $mode);
        if ($normalized === '' || in_array($normalized, $symbols, true)) {
            continue;
        }
        if (function_exists('ll_tools_secondary_text_token_has_illegal_symbol')
            && ll_tools_secondary_text_token_has_illegal_symbol($normalized, $illegal_symbols) !== '') {
            continue;
        }
        $symbols[] = $normalized;
    }
    if (function_exists('ll_tools_sort_secondary_text_symbols')) {
        $symbols = ll_tools_sort_secondary_text_symbols($symbols, $mode);
    }

    return [
        'symbols' => array_values((array) $symbols),
        'recording_counts' => $recording_counts,
        'illegal_symbols' => array_values((array) $illegal_symbols),
        'mode' => $mode,
    ];
}

const LL_TOOLS_IPA_INVENTORY_HOOK = 'll_tools_ipa_inventory_rebuild';

function ll_tools_ipa_inventory_option(int $wordset_id): string {
    return 'll_tools_ipa_inventory_' . $wordset_id;
}

function ll_tools_ipa_inventory_settings(int $wordset_id): array {
    return [
        'mode' => ll_tools_get_wordset_recording_transcription_mode([$wordset_id], true),
        'language' => ll_tools_word_grid_get_wordset_ipa_language($wordset_id),
        'case_version' => LL_TOOLS_WORD_GRID_IPA_LETTER_MAP_CASE_VERSION,
    ];
}

/** Failed metadata reads can cache empty rows; discard them before retrying. */
function ll_tools_ipa_inventory_read_settings(int $wordset_id) {
    global $wpdb;
    $wpdb->last_error = '';
    update_meta_cache('term', [$wordset_id]);
    if ($wpdb->last_error !== '') {
        wp_cache_delete($wordset_id, 'term_meta');
        return ll_tools_ipa_inventory_error();
    }
    $settings = ll_tools_ipa_inventory_settings($wordset_id);
    if ($wpdb->last_error !== '') {
        wp_cache_delete($wordset_id, 'term_meta');
        wp_cache_delete('ll_target_language', 'options');
        wp_cache_delete('notoptions', 'options');
        wp_cache_delete('alloptions', 'options');
        return ll_tools_ipa_inventory_error();
    }
    return $settings;
}

function ll_tools_ipa_inventory_ttl(): int {
    return max(60, (int) apply_filters('ll_tools_ipa_inventory_refresh_interval', 6 * HOUR_IN_SECONDS));
}

/** Queue one scope, never scan recordings or fall back to a synchronous rebuild. */
function ll_tools_ipa_inventory_schedule(int $wordset_id, int $delay = 8): void {
    if ($wordset_id <= 0) {
        return;
    }
    $timestamp = time() + max(1, $delay);
    $scheduled = wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$wordset_id]);
    if ($scheduled && $scheduled <= $timestamp) {
        return;
    }
    if ($scheduled) {
        wp_unschedule_event($scheduled, LL_TOOLS_IPA_INVENTORY_HOOK, [$wordset_id]);
    }
    wp_schedule_single_event($timestamp, LL_TOOLS_IPA_INVENTORY_HOOK, [$wordset_id]);
}

/**
 * Source hooks coalesce before a worker starts. A later change in the same
 * request must still fence a batch that has already read its source data.
 */
function ll_tools_ipa_inventory_invalidate(int $wordset_id, int $delay = 8): void {
    if ($wordset_id <= 0) {
        return;
    }
    $option = ll_tools_ipa_inventory_option($wordset_id);
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $before = ll_tools_mutation_job_read_option($option);
        if (is_wp_error($before)) {
            break;
        }
        $state = is_array($before) ? $before : [];
        if (!empty($state['dirty']) && empty($state['job'])) {
            break;
        }
        $state['version'] = 1;
        $state['generation'] = wp_generate_uuid4();
        $state['dirty'] = true;
        $state['job'] = [];
        $saved = ll_tools_mutation_job_write_option($option, $state, [], $before ?? false);
        if (!is_wp_error($saved)) {
            break;
        }
    }
    // The callback always begins a refresh when no batch is pending. This also
    // repairs a failed invalidation write without treating failure as freshness.
    ll_tools_ipa_inventory_schedule($wordset_id, $delay);
}

/** Read only compact published data; candidate/page IDs never narrow its scope. */
function ll_tools_ipa_inventory_get(int $wordset_id): array {
    if ($wordset_id <= 0) {
        return [];
    }
    $state = get_option(ll_tools_ipa_inventory_option($wordset_id), []);
    $state = is_array($state) ? $state : [];
    $settings = ll_tools_ipa_inventory_read_settings($wordset_id);
    if (is_wp_error($settings)) {
        ll_tools_ipa_inventory_schedule($wordset_id);
        return [];
    }
    $snapshot = is_array($state['snapshot'] ?? null) ? $state['snapshot'] : [];
    $compatible = ($snapshot['settings'] ?? []) === $settings;
    if (!empty($state['dirty']) || !$compatible || (int) ($snapshot['built_at'] ?? 0) + ll_tools_ipa_inventory_ttl() <= time()) {
        ll_tools_ipa_inventory_schedule($wordset_id);
    }
    if ($compatible) {
        return $snapshot;
    }
    if (!empty($snapshot)) {
        // Never interpret an IPA snapshot as another transcription mode, or
        // reuse mappings produced under a different language/casing policy.
        return [];
    }
    // Upgrade without discarding the previous compact inventory. The queued
    // worker replaces all derived fields together, including genuinely empty
    // inventories. Manual symbols/maps remain separate and are read live.
    $summary = get_term_meta($wordset_id, 'll_tools_ipa_symbol_summary', true);
    $summary = is_array($summary) ? $summary : [];
    $map = get_term_meta($wordset_id, 'll_wordset_ipa_letter_map', true);
    $case_version = (int) get_term_meta($wordset_id, 'll_wordset_ipa_letter_map_case_version', true);
    return [
        'symbols' => ll_tools_word_grid_parse_ipa_symbol_meta(get_term_meta($wordset_id, 'll_wordset_ipa_special_chars', true), $settings['mode']),
        'recording_counts' => (array) ($summary['recording_counts'] ?? []),
        'occurrence_counts' => (array) ($summary['occurrence_counts'] ?? []),
        'sample_recording_ids' => (array) ($summary['sample_recording_ids'] ?? []),
        'letter_map' => is_array($map) && $case_version >= $settings['case_version']
            ? ll_tools_word_grid_clean_ipa_letter_map($map, $settings['language'], $settings['mode']) : [],
        'letter_sample_recording_ids' => (array) get_term_meta($wordset_id, 'll_tools_ipa_letter_map_samples', true),
    ];
}

function ll_tools_ipa_inventory_error(): WP_Error {
    return new WP_Error('ll_tools_ipa_inventory_unavailable', __('The keyboard inventory could not be refreshed. Please retry.', 'll-tools-text-domain'), ['status' => 503]);
}

function ll_tools_ipa_inventory_symbol_summary(int $wordset_id): array {
    $snapshot = ll_tools_ipa_inventory_get($wordset_id);
    return [
        'version' => 1,
        'recording_counts' => (array) ($snapshot['recording_counts'] ?? []),
        'occurrence_counts' => (array) ($snapshot['occurrence_counts'] ?? []),
        'sample_recording_ids' => (array) ($snapshot['sample_recording_ids'] ?? []),
    ];
}

function ll_tools_ipa_inventory_batch_size(): int {
    return max(1, min(250, (int) apply_filters('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', 100)));
}

/** Bypass request term caches when deciding whether deleted-scope state is safe to remove. */
function ll_tools_ipa_inventory_scope_exists(int $wordset_id): ?bool {
    global $wpdb;
    $wpdb->last_error = '';
    $id = $wpdb->get_var($wpdb->prepare("SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = 'wordset' LIMIT 1", $wordset_id));
    return $wpdb->last_error !== '' ? null : $id !== null;
}

function ll_tools_ipa_inventory_remove(int $wordset_id): void {
    delete_option(ll_tools_ipa_inventory_option($wordset_id));
    wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$wordset_id]);
}

function ll_tools_ipa_keyboard_append_sample_id(array &$samples, array $keys, int $recording_id): void {
    $target =& $samples;
    foreach ($keys as $key) {
        $key = (string) $key;
        if (!isset($target[$key]) || !is_array($target[$key])) {
            $target[$key] = [];
        }
        $target =& $target[$key];
    }
    if (!in_array($recording_id, $target, true) && count($target) < 3) {
        $target[] = $recording_id;
    }
}

/** Start or continue exactly one bounded batch under an exact checkpoint fence. */
function ll_tools_ipa_inventory_step(int $wordset_id, bool $restart = false, bool $start_only = false, bool $schedule_next = true) {
    global $wpdb;

    $term = get_term($wordset_id, 'wordset');
    if (!($term instanceof WP_Term)) {
        if (ll_tools_ipa_inventory_scope_exists($wordset_id) === false) {
            ll_tools_ipa_inventory_remove($wordset_id);
        }
        return ll_tools_ipa_inventory_error();
    }
    $lease = ll_tools_mutation_job_acquire('ipa_inventory', (string) $wordset_id);
    if (is_wp_error($lease)) {
        ll_tools_ipa_inventory_schedule($wordset_id);
        return $lease;
    }
    $checkpoint_saved = false;
    try {
        $option = ll_tools_ipa_inventory_option($wordset_id);
        $before = ll_tools_mutation_job_read_option($option);
        if (is_wp_error($before)) {
            return $before;
        }
        $state = is_array($before) ? $before : [];
        $settings = ll_tools_ipa_inventory_read_settings($wordset_id);
        if (is_wp_error($settings)) {
            return $settings;
        }
        $job = is_array($state['job'] ?? null) ? $state['job'] : [];
        if ($restart || ($job['state'] ?? '') !== 'running' || !empty($job['initializing']) || ($job['settings'] ?? []) !== $settings) {
            // Persist a running marker before reading any source. Otherwise a
            // first-batch source edit could coalesce into the earlier dirty
            // marker and escape the final compare-and-swap fence.
            $state['version'] = 1;
            $state['generation'] = wp_generate_uuid4();
            $state['dirty'] = true;
            $state['job'] = ['state' => 'running', 'initializing' => true, 'settings' => $settings, 'processed' => 0, 'total' => 0];
            $saved = ll_tools_mutation_job_write_option($option, $state, $lease, $before ?? false);
            if (is_wp_error($saved)) {
                return $saved;
            }
            $before = $saved;
            $wpdb->last_error = '';
            $scope = ll_tools_ipa_keyboard_get_scoped_recording_snapshot($wordset_id);
            if ($wpdb->last_error !== '') {
                return ll_tools_ipa_inventory_error();
            }
            $job = [
                'state' => 'running', 'settings' => $settings,
                'cursor' => 0, 'max_id' => $scope['max_id'], 'total' => $scope['total'], 'processed' => 0,
                'recording_counts' => [], 'occurrence_counts' => [], 'sample_recording_ids' => [],
                'letter_map' => [], 'letter_sample_recording_ids' => [],
            ];
        }
        if (!$start_only) {
            $wpdb->last_error = '';
            $batch = $job['max_id'] > 0
                ? ll_tools_ipa_keyboard_get_scoped_recording_batch($wordset_id, $job['cursor'], ll_tools_ipa_inventory_batch_size(), $job['max_id']) : [];
            if ($wpdb->last_error !== '') {
                return ll_tools_ipa_inventory_error();
            }
            $recording_ids = array_map('intval', array_column($batch, 'ID'));
            if (!empty($recording_ids)) {
                update_meta_cache('post', $recording_ids);
                if ($wpdb->last_error !== '') {
                    foreach ($recording_ids as $recording_id) {
                        wp_cache_delete($recording_id, 'post_meta');
                    }
                    return ll_tools_ipa_inventory_error();
                }
            }
            foreach ($batch as $row) {
                $recording_id = (int) $row['ID'];
                $text = (string) get_post_meta($recording_id, 'recording_text', true);
                $ipa = (string) get_post_meta($recording_id, 'recording_ipa', true);
                if (ll_tools_word_grid_recording_ipa_is_reviewed($recording_id)) {
                    $counts = [];
                    foreach (ll_tools_ipa_keyboard_count_special_symbols($ipa, $settings['mode']) as $symbol => $count) {
                        $symbol = ll_tools_ipa_keyboard_normalize_ipa_token((string) $symbol, $settings['mode']);
                        if ($symbol !== '' && ll_tools_word_grid_is_special_ipa_token($symbol, $settings['mode'])) {
                            $counts[$symbol] = (int) ($counts[$symbol] ?? 0) + $count;
                        }
                    }
                    foreach ($counts as $symbol => $count) {
                        $job['occurrence_counts'][$symbol] = (int) ($job['occurrence_counts'][$symbol] ?? 0) + $count;
                        $job['recording_counts'][$symbol] = (int) ($job['recording_counts'][$symbol] ?? 0) + 1;
                        ll_tools_ipa_keyboard_append_sample_id($job['sample_recording_ids'], [$symbol], $recording_id);
                    }
                }
                // Letter aids retain their existing alignment semantics; IPA
                // review flags restrict the symbol inventory, not these pairs.
                $matches = ll_tools_ipa_keyboard_build_recording_letter_map_matches($text, $ipa, $settings['language'], $settings['mode']);
                foreach ($matches as $letter => $counts) {
                    foreach ($counts as $symbol => $count) {
                        $job['letter_map'][$letter][$symbol] = (int) ($job['letter_map'][$letter][$symbol] ?? 0) + $count;
                        ll_tools_ipa_keyboard_append_sample_id($job['letter_sample_recording_ids'], [$letter, $symbol], $recording_id);
                    }
                }
                $job['cursor'] = $recording_id;
            }
            if ($wpdb->last_error !== '' || ll_tools_ipa_inventory_read_settings($wordset_id) !== $settings) {
                return ll_tools_ipa_inventory_error();
            }
            $job['processed'] += count($batch);
            if (empty($batch) || $job['cursor'] >= $job['max_id']) {
                $state['snapshot'] = [
                    'settings' => $settings, 'built_at' => time(),
                    'symbols' => ll_tools_sort_secondary_text_symbols(array_keys($job['recording_counts']), $settings['mode']),
                    'recording_counts' => $job['recording_counts'], 'occurrence_counts' => $job['occurrence_counts'],
                    'sample_recording_ids' => $job['sample_recording_ids'],
                    'letter_map' => ll_tools_word_grid_clean_ipa_letter_map($job['letter_map'], $settings['language'], $settings['mode']),
                    'letter_sample_recording_ids' => $job['letter_sample_recording_ids'],
                ];
                $state['dirty'] = false;
                $job = ['state' => 'complete', 'processed' => $job['processed'], 'total' => $job['total']];
            }
        }
        $state['job'] = $job;
        $saved = ll_tools_mutation_job_write_option($option, $state, $lease, $before ?? false);
        if (is_wp_error($saved)) {
            return $saved;
        }
        if (ll_tools_ipa_inventory_scope_exists($wordset_id) !== true) {
            return ll_tools_ipa_inventory_error();
        }
        $checkpoint_saved = true;
        return $job;
    } finally {
        // Both failed work and interrupted jobs retain their last checkpoint.
        // Fresh scopes are checked periodically without touching page latency.
        try {
            if (ll_tools_ipa_inventory_scope_exists($wordset_id) === false) {
                ll_tools_ipa_inventory_remove($wordset_id);
            } elseif ($schedule_next) {
                $latest = get_option(ll_tools_ipa_inventory_option($wordset_id), []);
                $delay = !$checkpoint_saved || !empty($latest['dirty']) || empty($latest['snapshot']) ? 8 : ll_tools_ipa_inventory_ttl();
                ll_tools_ipa_inventory_schedule($wordset_id, $delay);
            }
        } finally {
            ll_tools_mutation_job_release($lease);
        }
    }
}

function ll_tools_ipa_inventory_run(int $wordset_id): void {
    $deadline = microtime(true) + 2.0;
    $job = null;
    try {
        for ($step = 0; $step < 20; ++$step) {
            $job = ll_tools_ipa_inventory_step($wordset_id, false, false, false);
            if (is_wp_error($job) || ($job['state'] ?? '') !== 'running'
                || microtime(true) >= $deadline) {
                return;
            }
        }
    } finally {
        // Defer only automatic per-step continuations. Source-edit scheduling
        // stays active and its earlier events are never canceled by completion.
        $exists = ll_tools_ipa_inventory_scope_exists($wordset_id);
        if ($exists === false) { ll_tools_ipa_inventory_remove($wordset_id); }
        else {
            $complete = $exists === true && is_array($job) && ($job['state'] ?? '') === 'complete';
            ll_tools_ipa_inventory_schedule($wordset_id, $complete ? ll_tools_ipa_inventory_ttl() : 8);
        }
    }
}
add_action(LL_TOOLS_IPA_INVENTORY_HOOK, 'll_tools_ipa_inventory_run');

function ll_tools_ipa_inventory_wordsets_for_post($post): array {
    if (!$post) {
        return [];
    }
    $post = $post instanceof WP_Post ? $post : get_post((int) $post);
    if (!($post instanceof WP_Post) || !in_array($post->post_type, ['words', 'word_audio'], true)) {
        return [];
    }
    $word_id = $post->post_type === 'word_audio' ? (int) $post->post_parent : (int) $post->ID;
    $ids = wp_get_post_terms($word_id, 'wordset', ['fields' => 'ids']);
    return is_wp_error($ids) ? [] : array_values(array_unique(array_map('intval', $ids)));
}

function ll_tools_ipa_inventory_post_changed($post_id, $post = null, $update = false, $post_before = null): void {
    if ($post instanceof WP_Post && $post_before instanceof WP_Post
        && $post->post_type === $post_before->post_type
        && $post->post_status === $post_before->post_status
        && ($post->post_type !== 'word_audio' || (int) $post->post_parent === (int) $post_before->post_parent)) {
        return;
    }
    $ids = array_merge(ll_tools_ipa_inventory_wordsets_for_post($post ?? $post_id), ll_tools_ipa_inventory_wordsets_for_post($post_before));
    foreach (array_unique($ids) as $id) {
        ll_tools_ipa_inventory_invalidate((int) $id);
    }
}
add_action('wp_after_insert_post', 'll_tools_ipa_inventory_post_changed', 20, 4);
add_action('before_delete_post', static function ($post_id, $post): void {
    $ids = ll_tools_ipa_inventory_wordsets_for_post($post);
    $GLOBALS['ll_tools_ipa_inventory_deleting'][(int) $post_id] = $ids;
    foreach ($ids as $id) {
        ll_tools_ipa_inventory_invalidate($id);
    }
}, 20, 2);
add_action('deleted_post', static function ($post_id): void {
    $ids = $GLOBALS['ll_tools_ipa_inventory_deleting'][(int) $post_id] ?? [];
    unset($GLOBALS['ll_tools_ipa_inventory_deleting'][(int) $post_id]);
    // Fence a worker that raced the deletion after before_delete_post fired.
    foreach ($ids as $id) {
        ll_tools_ipa_inventory_invalidate($id);
    }
}, 20);

function ll_tools_ipa_inventory_recording_meta_changed($meta_id, $object_id, $key, $value = null): void {
    if (!in_array($key, ['recording_ipa', 'recording_text', 'll_auto_transcription_review_fields', 'll_auto_transcription_needs_review'], true)
        || get_post_type((int) $object_id) !== 'word_audio') {
        return;
    }
    foreach (ll_tools_ipa_inventory_wordsets_for_post((int) $object_id) as $id) {
        ll_tools_ipa_inventory_invalidate($id);
    }
}
add_action('added_post_meta', 'll_tools_ipa_inventory_recording_meta_changed', 20, 4);
add_action('updated_post_meta', 'll_tools_ipa_inventory_recording_meta_changed', 20, 4);
add_action('deleted_post_meta', 'll_tools_ipa_inventory_recording_meta_changed', 20, 4);

function ll_tools_ipa_inventory_terms_changed($object_id, $tt_ids, $taxonomy): void {
    if ($taxonomy !== 'wordset' || get_post_type((int) $object_id) !== 'words') {
        return;
    }
    foreach ((array) $tt_ids as $tt_id) {
        $term = get_term_by('term_taxonomy_id', (int) $tt_id, 'wordset');
        if ($term instanceof WP_Term) {
            ll_tools_ipa_inventory_invalidate((int) $term->term_id);
        }
    }
}
add_action('added_term_relationship', static function ($object_id, $tt_id, $taxonomy): void {
    ll_tools_ipa_inventory_terms_changed($object_id, [$tt_id], $taxonomy);
}, 20, 3);
add_action('deleted_term_relationships', 'll_tools_ipa_inventory_terms_changed', 20, 3);

function ll_tools_ipa_inventory_settings_changed($meta_id, $term_id, $key, $value = null): void {
    if (in_array($key, ['ll_language', 'll_wordset_recording_transcription_mode'], true)) {
        $term = get_term((int) $term_id, 'wordset');
        if ($term instanceof WP_Term) {
            ll_tools_ipa_inventory_invalidate((int) $term_id);
        }
    }
}
add_action('added_term_meta', 'll_tools_ipa_inventory_settings_changed', 20, 4);
add_action('updated_term_meta', 'll_tools_ipa_inventory_settings_changed', 20, 4);
add_action('deleted_term_meta', 'll_tools_ipa_inventory_settings_changed', 20, 4);

add_action('delete_wordset', static function ($term_id): void {
    ll_tools_ipa_inventory_remove((int) $term_id);
});
