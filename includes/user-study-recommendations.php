<?php
if (!defined('WPINC')) { die; }

function ll_tools_recommendation_ordered_modes(array $enabled_modes = []): array {
    $preferred_order = ['learning', 'practice', 'listening', 'gender', 'self-check'];
    $enabled = array_values(array_unique(array_filter(array_map('ll_tools_normalize_progress_mode', $enabled_modes))));
    if (empty($enabled)) {
        $enabled = ll_tools_progress_modes();
    }
    $enabled_lookup = array_flip($enabled);
    $ordered = [];
    foreach ($preferred_order as $mode) {
        if (isset($enabled_lookup[$mode])) {
            $ordered[] = $mode;
        }
    }
    foreach ($enabled as $mode) {
        if (!in_array($mode, $ordered, true)) {
            $ordered[] = $mode;
        }
    }
    return $ordered;
}

function ll_tools_recommendation_activity_queue_id(array $activity): string {
    $mode = ll_tools_normalize_progress_mode((string) ($activity['mode'] ?? 'practice'));
    if ($mode === '') {
        $mode = 'practice';
    }
    $category_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($activity['category_ids'] ?? [])), function ($id) {
        return $id > 0;
    })));
    sort($category_ids, SORT_NUMERIC);
    $session_word_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($activity['session_word_ids'] ?? [])), function ($id) {
        return $id > 0;
    })));
    sort($session_word_ids, SORT_NUMERIC);

    return md5(wp_json_encode([
        'mode' => $mode,
        'category_ids' => $category_ids,
        'session_word_ids' => $session_word_ids,
    ]));
}

function ll_tools_recommendation_activity_category_ids(array $activity): array {
    $category_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($activity['category_ids'] ?? [])), function ($id) {
        return $id > 0;
    })));
    sort($category_ids, SORT_NUMERIC);
    return $category_ids;
}

/**
 * Consecutive conflict levels:
 * 0: no category overlap
 * 1: category overlap with different mode
 * 2: category overlap with same mode
 */
function ll_tools_recommendation_consecutive_conflict_level(array $previous, array $candidate): int {
    $previous_ids = ll_tools_recommendation_activity_category_ids($previous);
    $candidate_ids = ll_tools_recommendation_activity_category_ids($candidate);
    if (empty($previous_ids) || empty($candidate_ids)) {
        return 0;
    }

    $previous_lookup = array_fill_keys($previous_ids, true);
    $has_overlap = false;
    foreach ($candidate_ids as $category_id) {
        if (!empty($previous_lookup[$category_id])) {
            $has_overlap = true;
            break;
        }
    }
    if (!$has_overlap) {
        return 0;
    }

    $allow_overlap_repeat = false;
    if (isset($candidate['details']) && is_array($candidate['details']) && !empty($candidate['details']['allow_consecutive_same_category'])) {
        $allow_overlap_repeat = true;
    } elseif (isset($previous['details']) && is_array($previous['details']) && !empty($previous['details']['allow_consecutive_same_category'])) {
        $allow_overlap_repeat = true;
    }
    if ($allow_overlap_repeat) {
        return 0;
    }

    $previous_mode = ll_tools_normalize_progress_mode((string) ($previous['mode'] ?? 'practice'));
    if ($previous_mode === '') {
        $previous_mode = 'practice';
    }
    $candidate_mode = ll_tools_normalize_progress_mode((string) ($candidate['mode'] ?? 'practice'));
    if ($candidate_mode === '') {
        $candidate_mode = 'practice';
    }

    return ($previous_mode === $candidate_mode) ? 2 : 1;
}

function ll_tools_recommendation_queue_promote_non_overlapping_head(array $queue, array $previous_activity, string $preferred_mode = ''): array {
    $max_items = max(1, min(16, (int) count($queue)));
    $normalized = ll_tools_normalize_recommendation_queue($queue, $max_items);
    if (empty($normalized)) {
        return [];
    }

    $preferred_mode = strtolower(trim($preferred_mode));
    if ($preferred_mode === 'self_check') {
        $preferred_mode = 'self-check';
    }
    if (!in_array($preferred_mode, ll_tools_progress_modes(), true)) {
        $preferred_mode = '';
    }

    $current_candidate = ll_tools_recommendation_queue_pick_next($normalized, $preferred_mode);
    if (is_array($current_candidate) && ll_tools_recommendation_consecutive_conflict_level($previous_activity, $current_candidate) === 0) {
        return $normalized;
    }

    $candidate_index = null;
    $count = count($normalized);
    for ($idx = 0; $idx < $count; $idx++) {
        $candidate = $normalized[$idx];
        if (!is_array($candidate)) {
            continue;
        }
        $candidate_mode = ll_tools_normalize_progress_mode((string) ($candidate['mode'] ?? 'practice'));
        if ($preferred_mode !== '' && $candidate_mode !== $preferred_mode) {
            continue;
        }
        if (ll_tools_recommendation_consecutive_conflict_level($previous_activity, $candidate) === 0) {
            $candidate_index = $idx;
            break;
        }
    }
    if ($candidate_index === null) {
        return $normalized;
    }

    $candidate = $normalized[$candidate_index];
    array_splice($normalized, $candidate_index, 1);
    array_unshift($normalized, $candidate);
    return $normalized;
}

function ll_tools_normalize_recommendation_activity($raw): ?array {
    if (!is_array($raw)) {
        return null;
    }
    $mode = ll_tools_normalize_progress_mode((string) ($raw['mode'] ?? ''));
    if ($mode === '') {
        $mode = 'practice';
    }
    $category_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($raw['category_ids'] ?? [])), function ($id) {
        return $id > 0;
    })));
    $session_word_ids_raw = array_values(array_unique(array_filter(array_map('intval', (array) ($raw['session_word_ids'] ?? [])), function ($id) {
        return $id > 0;
    })));
    $session_word_ids = function_exists('ll_tools_recommendation_enforce_session_word_bounds')
        ? ll_tools_recommendation_enforce_session_word_bounds($session_word_ids_raw)
        : $session_word_ids_raw;
    if (empty($session_word_ids)) {
        return null;
    }
    $activity = [
        'type' => sanitize_key((string) ($raw['type'] ?? 'review_chunk')),
        'reason_code' => sanitize_key((string) ($raw['reason_code'] ?? 'recommended')),
        'mode' => $mode,
        'category_ids' => $category_ids,
        'session_word_ids' => $session_word_ids,
        'details' => isset($raw['details']) && is_array($raw['details']) ? $raw['details'] : [],
    ];
    $queue_id = sanitize_key((string) ($raw['queue_id'] ?? ''));
    if ($queue_id === '') {
        $queue_id = ll_tools_recommendation_activity_queue_id($activity);
    }
    $activity['queue_id'] = $queue_id;
    return $activity;
}

/**
 * Classify category references before an isolation repair.
 *
 * Recommendation activities are derived, regenerable scheduling hints. A
 * definitely deleted category makes the whole saved activity stale, but a
 * lookup error must remain fail-closed so migration never mistakes a storage
 * failure for safe cleanup.
 *
 * @return string One of valid, missing, or error.
 */
function ll_tools_recommendation_activity_category_reference_state_for_isolation($raw): string {
    if (!is_array($raw)) {
        return 'valid';
    }

    $raw_category_ids = (array) ($raw['category_ids'] ?? []);
    // One activity has at most thirty session words, so more category
    // references cannot be legitimate generated state. Reject before queries.
    if (count($raw_category_ids) > 30) {
        return 'error';
    }

    $category_ids = ll_tools_recommendation_activity_category_ids([
        'category_ids' => $raw_category_ids,
    ]);
    if (empty($category_ids)) {
        return 'valid';
    }

    global $wpdb;
    $placeholders = implode(', ', array_fill(0, count($category_ids), '%d'));
    $sql = $wpdb->prepare(
        "SELECT term_id
         FROM {$wpdb->term_taxonomy}
         WHERE taxonomy = %s
           AND term_id IN ({$placeholders})
         /* ll_tools_recommendation_category_reference_state */",
        array_merge(['word-category'], $category_ids)
    );
    if (!is_string($sql) || $sql === '') {
        return 'error';
    }

    $found_ids = $wpdb->get_col($sql);
    if ($wpdb->last_error !== '' || !is_array($found_ids)) {
        return 'error';
    }
    $found_ids = array_values(array_unique(array_filter(array_map('intval', $found_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));

    return count($found_ids) === count($category_ids) ? 'valid' : 'missing';
}

function ll_tools_repair_recommendation_activity_for_isolation($raw, int $wordset_id, ?string &$repair_status = null): ?array {
    $repair_status = 'ok';
    if (!is_array($raw)) {
        $repair_status = 'dropped';
        return null;
    }

    $category_reference_state = $wordset_id > 0
        ? ll_tools_recommendation_activity_category_reference_state_for_isolation($raw)
        : 'valid';
    if ($category_reference_state === 'missing') {
        $repair_status = 'dropped';
        return null;
    }

    if ($category_reference_state === 'error') {
        $repair_status = 'error';
    }

    if (
        $wordset_id > 0
        && $category_reference_state === 'valid'
        && !empty($raw['category_ids'])
    ) {
        if (!function_exists('ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete')) {
            $repair_status = 'error';
        } else {
            $repaired_category_ids = ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete(
                (array) $raw['category_ids'],
                $wordset_id,
                true
            );
            if (is_array($repaired_category_ids) && !empty($repaired_category_ids)) {
                $raw['category_ids'] = $repaired_category_ids;
            } else {
                $repair_status = 'error';
            }
        }
    }

    unset($raw['queue_id']);
    $normalized = ll_tools_normalize_recommendation_activity($raw);
    if ($normalized === null && $repair_status === 'ok') {
        $repair_status = 'dropped';
    }
    return $normalized;
}

function ll_tools_repair_recommendation_queue_for_isolation(
    array $raw_queue,
    int $wordset_id,
    int $limit = 8,
    ?string &$repair_status = null
): array {
    $repair_status = 'ok';
    // Persisted recommendation queues are generated with at most eight items,
    // and all queue helpers accept at most sixteen. Preserve an unexpected
    // oversized value so callers can fail closed without scanning it.
    if (count($raw_queue) > 16) {
        $repair_status = 'error';
        return $raw_queue;
    }

    $repaired = [];
    foreach ($raw_queue as $raw_activity) {
        $activity_status = null;
        $activity = ll_tools_repair_recommendation_activity_for_isolation($raw_activity, $wordset_id, $activity_status);
        if ($activity_status === 'error') {
            $repair_status = 'error';
        }
        if ($activity) {
            $repaired[] = $activity;
        }
    }

    return ll_tools_normalize_recommendation_queue($repaired, $limit);
}

function ll_tools_normalize_recommendation_queue(array $raw_queue, int $limit = 8): array {
    $out = [];
    $seen = [];
    $max_items = max(1, min(16, (int) $limit));
    foreach (array_slice($raw_queue, 0, 16) as $raw_activity) {
        $activity = ll_tools_normalize_recommendation_activity($raw_activity);
        if (!$activity) {
            continue;
        }
        $queue_id = (string) ($activity['queue_id'] ?? '');
        if ($queue_id === '' || !empty($seen[$queue_id])) {
            continue;
        }
        $seen[$queue_id] = true;
        $out[] = $activity;
        if (count($out) >= $max_items) {
            break;
        }
    }
    return $out;
}

function ll_tools_recommendation_queue_ensure_length(array $queue, int $limit = 8): array {
    $max_items = max(1, min(16, (int) $limit));
    $normalized = ll_tools_normalize_recommendation_queue($queue, $max_items);
    if (empty($normalized)) {
        return [];
    }
    if (count($normalized) >= $max_items) {
        return array_slice($normalized, 0, $max_items);
    }

    $base = array_values($normalized);
    $base_count = count($base);
    $seen_ids = [];
    foreach ($normalized as $item) {
        if (!is_array($item)) {
            continue;
        }
        $queue_id = sanitize_key((string) ($item['queue_id'] ?? ''));
        if ($queue_id !== '') {
            $seen_ids[$queue_id] = true;
        }
    }

    $seed_index = 0;
    $max_attempts = $max_items * 24;
    while (count($normalized) < $max_items && $seed_index < $max_attempts) {
        $last_item = null;
        $last_index = count($normalized) - 1;
        if ($last_index >= 0 && isset($normalized[$last_index]) && is_array($normalized[$last_index])) {
            $last_item = $normalized[$last_index];
        }

        $best_source = null;
        $best_source_index = null;
        $best_conflict = 3;
        for ($offset = 0; $offset < $base_count; $offset++) {
            $candidate_index = ($seed_index + $offset) % $base_count;
            $candidate_source = $base[$candidate_index];
            if (!is_array($candidate_source)) {
                continue;
            }
            $conflict_level = ($last_item && is_array($last_item))
                ? ll_tools_recommendation_consecutive_conflict_level($last_item, $candidate_source)
                : 0;
            if ($best_source === null || $conflict_level < $best_conflict) {
                $best_source = $candidate_source;
                $best_source_index = $candidate_index;
                $best_conflict = $conflict_level;
                if ($conflict_level === 0) {
                    break;
                }
            }
        }

        if (!is_array($best_source) || $best_source_index === null) {
            $seed_index++;
            continue;
        }

        $seed_index = ($best_source_index + 1) % $base_count;
        $source = $best_source;
        if (!is_array($source)) {
            continue;
        }

        $item = $source;
        $base_id = sanitize_key((string) ($item['queue_id'] ?? 'queue'));
        if ($base_id === '') {
            $base_id = 'queue';
        }

        $suffix = 1;
        $candidate = sanitize_key($base_id . '-dup-' . $suffix);
        while ($candidate === '' || !empty($seen_ids[$candidate])) {
            $suffix++;
            $candidate = sanitize_key($base_id . '-dup-' . $suffix);
            if ($suffix > 200) {
                break;
            }
        }
        if ($candidate === '' || !empty($seen_ids[$candidate])) {
            continue;
        }

        $item['queue_id'] = $candidate;
        $seen_ids[$candidate] = true;
        $normalized[] = $item;
    }

    return array_slice($normalized, 0, $max_items);
}

function ll_tools_normalize_recommendation_signature_list(array $raw, int $limit = 64): array {
    $max_items = max(1, min(128, (int) $limit));
    $out = [];
    $seen = [];
    foreach ($raw as $value) {
        $signature = sanitize_key((string) $value);
        if ($signature === '' || isset($seen[$signature])) {
            continue;
        }
        $seen[$signature] = true;
        $out[] = $signature;
        if (count($out) >= $max_items) {
            break;
        }
    }
    return $out;
}

function ll_tools_get_user_recommendation_dismissed_signatures($user_id = 0, $wordset_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0 || $wordset_id <= 0) {
        return [];
    }

    $raw = get_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_DISMISSED_META, true);
    if (!is_array($raw)) {
        return [];
    }
    $list = isset($raw[(string) $wordset_id]) && is_array($raw[(string) $wordset_id])
        ? $raw[(string) $wordset_id]
        : [];
    return ll_tools_normalize_recommendation_signature_list($list, 64);
}

function ll_tools_save_user_recommendation_dismissed_signatures(array $signatures, $user_id = 0, $wordset_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0 || $wordset_id <= 0) {
        return [];
    }

    $raw = get_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_DISMISSED_META, true);
    if (!is_array($raw)) {
        $raw = [];
    }

    $normalized = ll_tools_normalize_recommendation_signature_list($signatures, 64);
    if (empty($normalized)) {
        unset($raw[(string) $wordset_id]);
    } else {
        $raw[(string) $wordset_id] = $normalized;
    }

    if (empty($raw)) {
        delete_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_DISMISSED_META);
    } else {
        update_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_DISMISSED_META, $raw);
    }

    return $normalized;
}

function ll_tools_add_user_recommendation_dismissed_signature(string $signature, $user_id = 0, $wordset_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    $signature = sanitize_key($signature);
    if ($uid <= 0 || $wordset_id <= 0 || $signature === '') {
        return ll_tools_get_user_recommendation_dismissed_signatures($uid, $wordset_id);
    }

    $current = ll_tools_get_user_recommendation_dismissed_signatures($uid, $wordset_id);
    array_unshift($current, $signature);
    return ll_tools_save_user_recommendation_dismissed_signatures($current, $uid, $wordset_id);
}

function ll_tools_recommendation_deferral_delay_seconds(int $dismiss_count): int {
    $dismiss_count = max(1, (int) $dismiss_count);
    $schedule = [
        DAY_IN_SECONDS,
        WEEK_IN_SECONDS,
        14 * DAY_IN_SECONDS,
        30 * DAY_IN_SECONDS,
        90 * DAY_IN_SECONDS,
    ];
    $idx = min(count($schedule) - 1, $dismiss_count - 1);
    return (int) ($schedule[$idx] ?? WEEK_IN_SECONDS);
}

function ll_tools_normalize_recommendation_deferral_entry(string $signature, $raw_entry, int $now_ts = 0): ?array {
    $signature = sanitize_key($signature);
    if ($signature === '') {
        return null;
    }

    $now_ts = ($now_ts > 0) ? $now_ts : time();
    $raw = is_array($raw_entry) ? $raw_entry : [];
    $count = max(1, (int) ($raw['count'] ?? 1));

    $available_after = '';
    if (!empty($raw['available_after']) && is_string($raw['available_after'])) {
        $available_after = (string) $raw['available_after'];
    } elseif (!empty($raw['available_at']) && is_string($raw['available_at'])) {
        $available_after = (string) $raw['available_at'];
    }
    $available_after_ts = $available_after !== '' ? strtotime($available_after . ' UTC') : false;
    if ($available_after_ts === false || $available_after_ts <= 0) {
        $available_after_ts = $now_ts + ll_tools_recommendation_deferral_delay_seconds($count);
    }

    $last_dismissed_at = '';
    if (!empty($raw['last_dismissed_at']) && is_string($raw['last_dismissed_at'])) {
        $last_dismissed_at = (string) $raw['last_dismissed_at'];
    } else {
        $last_dismissed_at = gmdate('Y-m-d H:i:s', max(0, $available_after_ts - ll_tools_recommendation_deferral_delay_seconds($count)));
    }

    $category_ids = [];
    if (isset($raw['category_ids']) && is_array($raw['category_ids'])) {
        $category_ids = array_values(array_unique(array_filter(array_map('intval', $raw['category_ids']), function ($id) {
            return $id > 0;
        })));
        sort($category_ids, SORT_NUMERIC);
    }

    $session_word_ids = array_values(array_unique(array_filter(array_map(
        'intval',
        (array) ($raw['session_word_ids'] ?? [])
    ), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (function_exists('ll_tools_recommendation_enforce_session_word_bounds')) {
        $session_word_ids = ll_tools_recommendation_enforce_session_word_bounds($session_word_ids);
    }

    $mode = ll_tools_normalize_progress_mode((string) ($raw['mode'] ?? 'practice'));
    $type = sanitize_key((string) ($raw['type'] ?? ''));

    return [
        'count' => $count,
        'available_after' => gmdate('Y-m-d H:i:s', (int) $available_after_ts),
        'last_dismissed_at' => $last_dismissed_at,
        'category_ids' => $category_ids,
        'session_word_ids' => $session_word_ids,
        'mode' => $mode,
        'type' => $type,
    ];
}

function ll_tools_normalize_recommendation_deferral_map($raw_map, int $limit = 256): array {
    $max_items = max(1, min(512, (int) $limit));
    if (!is_array($raw_map)) {
        return [];
    }

    $now_ts = time();
    $out = [];
    foreach ($raw_map as $raw_signature => $raw_entry) {
        $signature = sanitize_key((string) $raw_signature);
        if ($signature === '' || isset($out[$signature])) {
            continue;
        }
        $normalized = ll_tools_normalize_recommendation_deferral_entry($signature, $raw_entry, $now_ts);
        if (!$normalized) {
            continue;
        }
        $out[$signature] = $normalized;
        if (count($out) >= $max_items) {
            break;
        }
    }

    return $out;
}

function ll_tools_repair_recommendation_deferral_map_for_isolation(
    array $raw_map,
    int $wordset_id,
    int $limit = 256,
    ?callable $category_mapper = null,
    ?string &$repair_status = null
): array {
    $wordset_id = max(0, $wordset_id);
    $max_items = max(1, min(512, $limit));
    $repaired = [];
    $now_ts = time();
    $repair_status = 'ok';

    foreach ($raw_map as $raw_signature => $raw_entry) {
        $old_signature = sanitize_key((string) $raw_signature);
        $entry = ll_tools_normalize_recommendation_deferral_entry($old_signature, $raw_entry, $now_ts);
        if ($old_signature === '' || !$entry) {
            continue;
        }

        $source_category_ids = (array) ($entry['category_ids'] ?? []);
        $target_category_ids = $source_category_ids;
        if ($wordset_id > 0 && !empty($source_category_ids) && $category_mapper !== null) {
            $mapped = $category_mapper($source_category_ids, $wordset_id);
            if (!is_array($mapped)) {
                $repair_status = 'error';
                return [];
            }
            $target_category_ids = array_values(array_unique(array_filter(array_map('intval', $mapped), static function (int $id): bool {
                return $id > 0;
            })));
            if (empty($target_category_ids)) {
                // The caller's complete snapshot confirmed that every category
                // in this derived scheduling hint has been deleted.
                continue;
            }
        } elseif ($wordset_id > 0 && !empty($source_category_ids) && function_exists('ll_tools_wordset_isolation_remap_category_id_list_for_wordset')) {
            $mapped = ll_tools_wordset_isolation_remap_category_id_list_for_wordset(
                $source_category_ids,
                $wordset_id,
                true
            );
            if (!empty($mapped)) {
                $target_category_ids = $mapped;
            }
        }
        $entry['category_ids'] = $target_category_ids;

        $session_word_ids = (array) ($entry['session_word_ids'] ?? []);
        if (empty($session_word_ids) && $target_category_ids !== $source_category_ids) {
            // Legacy rows cannot be re-keyed exactly because their activity word IDs were not stored.
            continue;
        }

        $new_signature = $old_signature;
        if (!empty($session_word_ids)) {
            $new_signature = ll_tools_recommendation_activity_queue_id([
                'mode' => (string) ($entry['mode'] ?? 'practice'),
                'category_ids' => $target_category_ids,
                'session_word_ids' => $session_word_ids,
            ]);
        }
        if ($new_signature === '') {
            continue;
        }

        if (isset($repaired[$new_signature])) {
            $existing = $repaired[$new_signature];
            $entry['count'] = max((int) ($existing['count'] ?? 1), (int) ($entry['count'] ?? 1));
            $entry['available_after'] = max(
                (string) ($existing['available_after'] ?? ''),
                (string) ($entry['available_after'] ?? '')
            );
            $entry['last_dismissed_at'] = max(
                (string) ($existing['last_dismissed_at'] ?? ''),
                (string) ($entry['last_dismissed_at'] ?? '')
            );
        }
        $repaired[$new_signature] = $entry;
        if (count($repaired) >= $max_items) {
            break;
        }
    }

    return $repaired;
}

function ll_tools_get_user_recommendation_deferrals($user_id = 0, $wordset_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0 || $wordset_id <= 0) {
        return [];
    }

    $raw = get_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_DEFERRALS_META, true);
    if (!is_array($raw)) {
        return [];
    }

    $bucket = isset($raw[(string) $wordset_id]) ? $raw[(string) $wordset_id] : [];
    return ll_tools_normalize_recommendation_deferral_map($bucket);
}

function ll_tools_save_user_recommendation_deferrals(array $deferrals, $user_id = 0, $wordset_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0 || $wordset_id <= 0) {
        return [];
    }

    $raw = get_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_DEFERRALS_META, true);
    if (!is_array($raw)) {
        $raw = [];
    }

    $normalized = ll_tools_normalize_recommendation_deferral_map($deferrals);
    if (empty($normalized)) {
        unset($raw[(string) $wordset_id]);
    } else {
        $raw[(string) $wordset_id] = $normalized;
    }

    if (empty($raw)) {
        delete_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_DEFERRALS_META);
    } else {
        update_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_DEFERRALS_META, $raw);
    }

    return $normalized;
}

function ll_tools_get_user_active_recommendation_deferred_signatures($user_id = 0, $wordset_id = 0): array {
    $deferrals = ll_tools_get_user_recommendation_deferrals($user_id, $wordset_id);
    if (empty($deferrals)) {
        return [];
    }

    $now_mysql = gmdate('Y-m-d H:i:s');
    $active = [];
    foreach ($deferrals as $signature => $entry) {
        $available_after = (string) ($entry['available_after'] ?? '');
        if ($available_after === '' || strcmp($available_after, $now_mysql) > 0) {
            $active[] = sanitize_key((string) $signature);
        }
    }

    return ll_tools_normalize_recommendation_signature_list($active, 128);
}

function ll_tools_defer_user_recommendation_activity($activity, $user_id = 0, $wordset_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    $normalized_activity = ll_tools_normalize_recommendation_activity($activity);
    if ($uid <= 0 || $wordset_id <= 0 || !$normalized_activity) {
        return ll_tools_get_user_recommendation_deferrals($uid, $wordset_id);
    }

    $signature = ll_tools_recommendation_activity_queue_id($normalized_activity);
    if ($signature === '') {
        return ll_tools_get_user_recommendation_deferrals($uid, $wordset_id);
    }

    $deferrals = ll_tools_get_user_recommendation_deferrals($uid, $wordset_id);
    $current = isset($deferrals[$signature]) && is_array($deferrals[$signature]) ? $deferrals[$signature] : [];
    $next_count = max(0, (int) ($current['count'] ?? 0)) + 1;
    $now_ts = time();

    $deferrals[$signature] = [
        'count' => $next_count,
        'available_after' => gmdate('Y-m-d H:i:s', $now_ts + ll_tools_recommendation_deferral_delay_seconds($next_count)),
        'last_dismissed_at' => gmdate('Y-m-d H:i:s', $now_ts),
        'category_ids' => ll_tools_recommendation_activity_category_ids($normalized_activity),
        'session_word_ids' => array_values(array_map('intval', (array) ($normalized_activity['session_word_ids'] ?? []))),
        'mode' => ll_tools_normalize_progress_mode((string) ($normalized_activity['mode'] ?? 'practice')),
        'type' => sanitize_key((string) ($normalized_activity['type'] ?? '')),
    ];

    return ll_tools_save_user_recommendation_deferrals($deferrals, $uid, $wordset_id);
}

function ll_tools_get_user_recommendation_queue($user_id = 0, $wordset_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0 || $wordset_id <= 0) {
        return [];
    }
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $raw = get_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_QUEUE_META, true);
        if (!is_array($raw)) {
            return [];
        }
        $queue_raw = isset($raw[(string) $wordset_id]) && is_array($raw[(string) $wordset_id])
            ? $raw[(string) $wordset_id]
            : [];
        if (count($queue_raw) > 16) {
            // Do not serve a partial unverified view. Preserve the stored value
            // for migration diagnostics and let the caller regenerate a queue.
            return [];
        }
        $repair_status = null;
        $queue = ll_tools_repair_recommendation_queue_for_isolation($queue_raw, $wordset_id, 8, $repair_status);
        if ($repair_status === 'error') {
            return [];
        }
        if ($queue === $queue_raw) {
            return ll_tools_recommendation_queue_ensure_length($queue, 8);
        }

        $expected = $raw;
        $expected[(string) $wordset_id] = $queue;
        if (ll_tools_user_progress_compare_and_swap_user_meta(
            $uid,
            LL_TOOLS_USER_RECOMMENDATION_QUEUE_META,
            $raw,
            $expected
        )) {
            return ll_tools_recommendation_queue_ensure_length($queue, 8);
        }
    }

    // A second concurrent writer wins. Return a bounded repaired view of the
    // newest value without making a third write attempt.
    $latest = get_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_QUEUE_META, true);
    if (!is_array($latest)) {
        return [];
    }
    $latest_queue = isset($latest[(string) $wordset_id]) && is_array($latest[(string) $wordset_id])
        ? $latest[(string) $wordset_id]
        : [];
    if (count($latest_queue) > 16) {
        return [];
    }
    $repair_status = null;
    $repaired_queue = ll_tools_repair_recommendation_queue_for_isolation($latest_queue, $wordset_id, 8, $repair_status);
    return $repair_status === 'error'
        ? []
        : ll_tools_recommendation_queue_ensure_length($repaired_queue, 8);
}

function ll_tools_save_user_recommendation_queue(array $queue, $user_id = 0, $wordset_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0 || $wordset_id <= 0) {
        return [];
    }
    $raw = get_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_QUEUE_META, true);
    if (!is_array($raw)) {
        $raw = [];
    }
    $repair_status = null;
    $normalized = ll_tools_repair_recommendation_queue_for_isolation(
        ll_tools_normalize_recommendation_queue($queue, 16),
        $wordset_id,
        8,
        $repair_status
    );
    if ($repair_status === 'error') {
        return [];
    }
    $raw[(string) $wordset_id] = $normalized;
    update_user_meta($uid, LL_TOOLS_USER_RECOMMENDATION_QUEUE_META, $raw);
    return $normalized;
}

function ll_tools_get_user_last_recommendation_activity($user_id = 0, $wordset_id = 0): ?array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0 || $wordset_id <= 0) {
        return null;
    }

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $raw = get_user_meta($uid, LL_TOOLS_USER_LAST_RECOMMENDATION_META, true);
        if (!is_array($raw)) {
            return null;
        }

        $entry = isset($raw[(string) $wordset_id]) ? $raw[(string) $wordset_id] : null;
        $repair_status = null;
        $normalized = ll_tools_repair_recommendation_activity_for_isolation($entry, $wordset_id, $repair_status);
        if ($repair_status === 'error') {
            return null;
        }
        if ($normalized === $entry) {
            return $normalized ?: null;
        }

        $expected = $raw;
        if ($normalized) {
            $expected[(string) $wordset_id] = $normalized;
        } else {
            unset($expected[(string) $wordset_id]);
        }
        $delete_expected = empty($expected);
        if (ll_tools_user_progress_compare_and_swap_user_meta(
            $uid,
            LL_TOOLS_USER_LAST_RECOMMENDATION_META,
            $raw,
            $expected,
            $delete_expected
        )) {
            return $normalized ?: null;
        }
    }

    $latest = get_user_meta($uid, LL_TOOLS_USER_LAST_RECOMMENDATION_META, true);
    if (!is_array($latest)) {
        return null;
    }
    $latest_entry = isset($latest[(string) $wordset_id]) ? $latest[(string) $wordset_id] : null;
    $repair_status = null;
    $normalized = ll_tools_repair_recommendation_activity_for_isolation($latest_entry, $wordset_id, $repair_status);
    return $repair_status === 'error' ? null : $normalized;
}

function ll_tools_save_user_last_recommendation_activity($activity, $user_id = 0, $wordset_id = 0): ?array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0 || $wordset_id <= 0) {
        return null;
    }

    $raw = get_user_meta($uid, LL_TOOLS_USER_LAST_RECOMMENDATION_META, true);
    if (!is_array($raw)) {
        $raw = [];
    }

    $repair_status = null;
    $normalized = ll_tools_repair_recommendation_activity_for_isolation($activity, $wordset_id, $repair_status);
    if ($repair_status === 'error') {
        return null;
    }
    if ($normalized) {
        $raw[(string) $wordset_id] = $normalized;
    } else {
        unset($raw[(string) $wordset_id]);
    }

    if (empty($raw)) {
        delete_user_meta($uid, LL_TOOLS_USER_LAST_RECOMMENDATION_META);
    } else {
        update_user_meta($uid, LL_TOOLS_USER_LAST_RECOMMENDATION_META, $raw);
    }

    return $normalized ?: null;
}

function ll_tools_delete_user_recommendation_queue_item(string $queue_id, $user_id = 0, $wordset_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    $queue_id = sanitize_key($queue_id);
    if ($uid <= 0 || $wordset_id <= 0 || $queue_id === '') {
        return ll_tools_get_user_recommendation_queue($uid, $wordset_id);
    }
    $queue = ll_tools_get_user_recommendation_queue($uid, $wordset_id);
    $queue = array_values(array_filter($queue, function ($activity) use ($queue_id) {
        $current_id = is_array($activity) ? (string) ($activity['queue_id'] ?? '') : '';
        return $current_id !== $queue_id;
    }));
    return ll_tools_save_user_recommendation_queue($queue, $uid, $wordset_id);
}

function ll_tools_recommendation_queue_defer_activity_signature(array $queue, string $signature): array {
    $signature = sanitize_key($signature);
    $max_items = max(1, min(16, (int) count($queue)));
    $normalized = ll_tools_normalize_recommendation_queue($queue, $max_items);
    if ($signature === '' || empty($normalized)) {
        return $normalized;
    }

    $head = [];
    $tail = [];
    foreach ($normalized as $activity) {
        if (!is_array($activity)) {
            continue;
        }
        $activity_signature = ll_tools_recommendation_activity_queue_id($activity);
        if ($activity_signature === $signature) {
            $tail[] = $activity;
        } else {
            $head[] = $activity;
        }
    }

    return array_values(array_merge($head, $tail));
}

function ll_tools_user_study_priority_flags(array $goals): array {
    $focus_key = ll_tools_normalize_user_study_priority_focus($goals['priority_focus'] ?? '');
    if ($focus_key === '') {
        if (!empty($goals['prioritize_new_words'])) {
            $focus_key = 'new';
        } elseif (!empty($goals['prioritize_studied_words'])) {
            $focus_key = 'studied';
        } elseif (!empty($goals['prioritize_learned_words'])) {
            $focus_key = 'learned';
        } elseif (!empty($goals['prefer_starred_words'])) {
            $focus_key = 'starred';
        } elseif (!empty($goals['prefer_hard_words'])) {
            $focus_key = 'hard';
        }
    }
    $focus_new = ($focus_key === 'new');
    $focus_studied = ($focus_key === 'studied');
    $focus_learned = ($focus_key === 'learned');
    $focus_starred = ($focus_key === 'starred');
    $focus_hard = ($focus_key === 'hard');
    return [
        'focus' => $focus_key,
        'new' => $focus_new,
        'studied' => $focus_studied,
        'learned' => $focus_learned,
        'any_focus' => $focus_key !== '',
        'prefer_starred' => $focus_starred,
        'prefer_hard' => $focus_hard,
    ];
}

function ll_tools_user_study_word_matches_priority_focus(int $word_id, ?array $progress_row, string $focus, array $starred_lookup = []): bool {
    $focus = ll_tools_normalize_user_study_priority_focus($focus);
    if ($focus === '') {
        return false;
    }

    $row = is_array($progress_row) ? $progress_row : [];
    $status = !empty($row) ? ll_tools_user_progress_word_status($row) : 'new';

    if ($focus === 'new') {
        return $status === 'new';
    }
    if ($focus === 'studied') {
        return $status === 'studied';
    }
    if ($focus === 'learned') {
        return $status === 'mastered';
    }
    if ($focus === 'starred') {
        return !empty($starred_lookup[$word_id]);
    }
    if ($focus === 'hard') {
        if (empty($row) || $status === 'new') {
            return false;
        }
        return ll_tools_user_progress_word_is_hard($row);
    }
    return false;
}

function ll_tools_user_study_word_priority_score(int $word_id, ?array $progress_row, array $goals, array $starred_lookup = []): array {
    $word_id = (int) $word_id;
    $row = is_array($progress_row) ? $progress_row : [];
    $flags = ll_tools_user_study_priority_flags($goals);

    $status = 'new';
    if (!empty($row)) {
        $status = ll_tools_user_progress_word_status($row);
    }
    $is_new = ($status === 'new');
    $is_studied = ($status === 'studied');
    $is_mastered = ($status === 'mastered');

    $score = 0;
    if (empty($flags['any_focus'])) {
        $score += 8;
    } else {
        if ($is_new) {
            $score += !empty($flags['new']) ? 22 : 8;
        } elseif ($is_studied) {
            $score += !empty($flags['studied']) ? 20 : 8;
        } elseif ($is_mastered) {
            $score += !empty($flags['learned']) ? 17 : 7;
        }
    }

    $incorrect = max(0, (int) ($row['incorrect'] ?? 0));
    $lapses = max(0, (int) ($row['lapse_count'] ?? 0));
    $correct_clean = max(0, (int) ($row['correct_clean'] ?? 0));
    $stage = max(0, (int) ($row['stage'] ?? 0));
    $due_at_raw = isset($row['due_at']) ? (string) $row['due_at'] : '';
    $due_ts = $due_at_raw !== '' ? strtotime($due_at_raw . ' UTC') : false;
    $is_due = ($due_ts !== false) && ($due_ts <= time());
    $is_weak = !$is_new && ($is_due || $incorrect > $correct_clean || $stage <= 1);

    if ($is_due) {
        $score += 12;
    }
    if ($is_weak) {
        $score += 9;
    }
    if (!$is_new) {
        $score += max(0, 2 - $stage);
        $score += min(10, ($incorrect * 2) + $lapses);
    }

    if (!empty($flags['prefer_starred']) && !empty($starred_lookup[$word_id])) {
        $score += 10;
    }

    if (!empty($flags['prefer_hard']) && !$is_new && ll_tools_user_progress_word_is_hard($row)) {
        $difficulty = max(0, ll_tools_user_progress_word_difficulty_score($row));
        $score += min(10, $difficulty);
    }

    return [
        'score' => (int) $score,
        'status' => $status,
        'is_new' => $is_new,
        'is_due' => $is_due,
        'is_weak' => $is_weak,
    ];
}

function ll_tools_recommendation_rotate_category_ids(array $category_ids, int $user_id = 0, int $wordset_id = 0, array $args = []): array {
    $normalized = array_values(array_unique(array_filter(array_map('intval', $category_ids), function ($id) {
        return $id > 0;
    })));
    if (count($normalized) < 2) {
        return $normalized;
    }

    $ordering_mode = function_exists('ll_tools_wordset_get_category_ordering_mode')
        ? ll_tools_wordset_get_category_ordering_mode($wordset_id)
        : 'none';
    if ($ordering_mode !== 'none') {
        return $normalized;
    }

    $anchor_category_ids = [];
    if (isset($args['anchor_category_ids']) && is_array($args['anchor_category_ids'])) {
        $anchor_category_ids = array_values(array_unique(array_filter(array_map('intval', $args['anchor_category_ids']), function ($id) {
            return $id > 0;
        })));
    }
    if (empty($anchor_category_ids) && $user_id > 0 && $wordset_id > 0) {
        $last_activity = ll_tools_get_user_last_recommendation_activity($user_id, $wordset_id);
        if (is_array($last_activity)) {
            $anchor_category_ids = ll_tools_recommendation_activity_category_ids($last_activity);
        }
    }

    $rotation_start = null;
    if (!empty($anchor_category_ids)) {
        $index_lookup = array_flip($normalized);
        $anchor_index = null;
        foreach ($anchor_category_ids as $anchor_category_id) {
            if (!isset($index_lookup[$anchor_category_id])) {
                continue;
            }
            $candidate_index = (int) $index_lookup[$anchor_category_id];
            if ($anchor_index === null || $candidate_index > $anchor_index) {
                $anchor_index = $candidate_index;
            }
        }
        if ($anchor_index !== null) {
            $rotation_start = ($anchor_index + 1) % count($normalized);
        }
    }

    if ($rotation_start === null) {
        $rotation_seed = $user_id . ':' . $wordset_id . ':' . implode(',', $normalized);
        $rotation_start = (int) (sprintf('%u', crc32($rotation_seed)) % count($normalized));
    }

    if ($rotation_start <= 0) {
        return $normalized;
    }

    return array_merge(
        array_slice($normalized, $rotation_start),
        array_slice($normalized, 0, $rotation_start)
    );
}

function ll_tools_recommendation_remap_category_ids_for_wordset(
    array $category_ids,
    int $wordset_id,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $normalized = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));
    if (empty($normalized) || $wordset_id <= 0) {
        return $normalized;
    }
    if (!function_exists('ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete')) {
        $complete = false;
        return [];
    }

    $clear_term_caches = static function (array $category_ids): void {
        foreach ($category_ids as $category_id) {
            $category_id = (int) $category_id;
            if ($category_id <= 0) {
                continue;
            }
            wp_cache_delete($category_id, 'terms');
            wp_cache_delete($category_id, 'term_meta');
        }
    };

    $wpdb->last_error = '';
    $isolation_enabled = function_exists('ll_tools_is_wordset_isolation_enabled')
        && ll_tools_is_wordset_isolation_enabled();
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    if (!$isolation_enabled) {
        return $normalized;
    }
    if (
        !function_exists('ll_tools_get_category_wordset_owner_id')
        || !function_exists('ll_tools_get_category_isolation_source_id')
    ) {
        $complete = false;
        return [];
    }

    foreach ($normalized as $category_id) {
        $owner_complete = true;
        $wpdb->last_error = '';
        ll_tools_get_category_wordset_owner_id($category_id, $owner_complete);
        if (!$owner_complete || $wpdb->last_error !== '') {
            $complete = false;
            $clear_term_caches($normalized);
            return [];
        }

        $source_complete = true;
        $wpdb->last_error = '';
        $source_category_id = (int) ll_tools_get_category_isolation_source_id(
            $category_id,
            $source_complete
        );
        if (!$source_complete || $wpdb->last_error !== '' || $source_category_id <= 0) {
            $complete = false;
            $clear_term_caches($normalized);
            return [];
        }
    }

    $wpdb->last_error = '';
    $repaired = ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete(
        $normalized,
        $wordset_id,
        true
    );
    if ($repaired === null || $wpdb->last_error !== '') {
        $complete = false;
        $clear_term_caches($normalized);
        return [];
    }

    $repaired = array_values(array_unique(array_filter(array_map('intval', $repaired), static function (int $category_id): bool {
        return $category_id > 0;
    })));
    foreach ($repaired as $category_id) {
        $owner_complete = true;
        $wpdb->last_error = '';
        $owner_id = (int) ll_tools_get_category_wordset_owner_id($category_id, $owner_complete);
        if (!$owner_complete || $wpdb->last_error !== '' || $owner_id !== $wordset_id) {
            $complete = false;
            $clear_term_caches(array_merge($normalized, $repaired));
            return [];
        }

        $source_complete = true;
        $wpdb->last_error = '';
        $source_category_id = (int) ll_tools_get_category_isolation_source_id(
            $category_id,
            $source_complete
        );
        if (!$source_complete || $wpdb->last_error !== '' || $source_category_id <= 0) {
            $complete = false;
            $clear_term_caches(array_merge($normalized, $repaired));
            return [];
        }
    }

    return $repaired;
}

function ll_tools_recommendation_remap_categories_payload_for_wordset(
    array $categories_payload,
    int $wordset_id,
    ?bool &$complete = null
): array {
    $complete = true;
    if (empty($categories_payload) || $wordset_id <= 0) {
        return $categories_payload;
    }

    $repaired = [];
    $seen = [];
    foreach ($categories_payload as $category_row) {
        if (!is_array($category_row)) {
            continue;
        }

        $category_id = isset($category_row['id']) ? (int) $category_row['id'] : 0;
        if ($category_id > 0) {
            $category_complete = true;
            $mapped_ids = ll_tools_recommendation_remap_category_ids_for_wordset(
                [$category_id],
                $wordset_id,
                $category_complete
            );
            if (!$category_complete || empty($mapped_ids)) {
                $complete = false;
                return [];
            }
            $category_row['id'] = (int) $mapped_ids[0];
            $category_id = (int) $mapped_ids[0];
        }

        if ($category_id > 0) {
            if (isset($seen[$category_id])) {
                continue;
            }
            $seen[$category_id] = true;
        }

        $repaired[] = $category_row;
    }

    return $repaired;
}

function ll_tools_recommendation_category_rank_lookup(array $category_ids): array {
    $normalized = array_values(array_unique(array_filter(array_map('intval', $category_ids), function ($id) {
        return $id > 0;
    })));
    $out = [];
    foreach ($normalized as $index => $category_id) {
        $out[(int) $category_id] = (int) $index;
    }
    return $out;
}

function ll_tools_category_meta_supports_progress_mode(string $mode, array $category_meta): bool {
    $mode = ll_tools_normalize_progress_mode($mode);
    if ($mode === 'gender') {
        return !empty($category_meta['gender_supported']);
    }
    if ($mode === 'learning') {
        return !array_key_exists('learning_supported', $category_meta) || !empty($category_meta['learning_supported']);
    }
    if ($mode === 'self-check') {
        return !array_key_exists('self_check_supported', $category_meta) || !empty($category_meta['self_check_supported']);
    }
    return $mode !== '';
}

function ll_tools_pick_recommendation_mode(array $enabled_modes, array $category_ids, array $category_lookup): string {
    $ordered_modes = ll_tools_recommendation_ordered_modes($enabled_modes);
    foreach ($ordered_modes as $mode) {
        foreach ($category_ids as $cid) {
            $meta = $category_lookup[$cid] ?? [];
            if (ll_tools_category_meta_supports_progress_mode($mode, is_array($meta) ? $meta : [])) {
                return $mode;
            }
        }
    }
    return 'practice';
}

function ll_tools_category_pipeline_sequence(array $category_meta): array {
    $sequence = [];
    if (ll_tools_category_meta_supports_progress_mode('learning', $category_meta)) {
        $sequence[] = 'learning';
    }
    $sequence[] = 'listening';
    $sequence[] = 'practice';
    if (!empty($category_meta['gender_supported'])) {
        $sequence[] = 'gender';
    }
    if (ll_tools_category_meta_supports_progress_mode('self-check', $category_meta)) {
        $sequence[] = 'self-check';
    }
    return $sequence;
}

function ll_tools_recommendation_session_word_bounds(): array {
    $quiz_min = (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ);
    $default_min = max(5, $quiz_min);
    $min = (int) apply_filters('ll_tools_recommendation_min_words', $default_min);
    $max = (int) apply_filters('ll_tools_recommendation_max_words', 15);

    $min = max(5, min(30, $min));
    $max = max($min, min(30, $max));

    return [$min, $max];
}

function ll_tools_recommendation_enforce_session_word_bounds(array $session_word_ids, array $primary_pool_ids = [], array $fallback_pool_ids = []): array {
    [$min_words, $max_words] = ll_tools_recommendation_session_word_bounds();

    $normalized = [];
    $seen = [];
    $append_ids = static function (array $ids, int $limit) use (&$normalized, &$seen): void {
        foreach ($ids as $raw_id) {
            $id = (int) $raw_id;
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $normalized[] = $id;
            if (count($normalized) >= $limit) {
                break;
            }
        }
    };

    $append_ids($session_word_ids, $max_words);
    if (count($normalized) < $min_words) {
        $append_ids($primary_pool_ids, $min_words);
    }
    if (count($normalized) < $min_words) {
        $append_ids($fallback_pool_ids, $min_words);
    }
    if (count($normalized) < $min_words) {
        return [];
    }
    if (count($normalized) > $max_words) {
        $normalized = array_slice($normalized, 0, $max_words);
    }

    return $normalized;
}

function ll_tools_recommendation_chunk_size_for_pool(int $pool_size, int $preferred = 12): int {
    [$min_words, $max_words] = ll_tools_recommendation_session_word_bounds();

    $pool = max(0, (int) $pool_size);
    if ($pool <= 0) {
        return 0;
    }

    if ($pool <= $max_words) {
        return $pool;
    }

    $target = max($min_words, min($max_words, (int) $preferred));
    if ($pool >= 60) {
        $target = $max_words;
    } elseif ($pool >= 40) {
        $target = min($max_words, max($min_words, 13));
    } elseif ($pool >= 24) {
        $target = min($max_words, max($min_words, 12));
    } else {
        $target = min($max_words, max($min_words, 10));
    }

    return max($min_words, min($max_words, min($pool, $target)));
}

/**
 * Pick a review chunk using progress + user priority settings.
 *
 * @return array{
 *   rows:array<int,array<string,mixed>>,
 *   word_ids:array<int>,
 *   counts:array{weak:int,new:int,due:int,score_total:int,priority_match:int}
 * }
 */
function ll_tools_select_review_chunk_rows(array $all_word_ids, array $progress_rows, array $goals, int $chunk_size = 12, array $starred_lookup = [], array $context = []): array {
    [, $max_words] = ll_tools_recommendation_session_word_bounds();

    $all_word_ids = array_values(array_unique(array_filter(array_map('intval', $all_word_ids), function ($id) {
        return $id > 0;
    })));

    $size = max(1, min($max_words, (int) $chunk_size));
    if (empty($all_word_ids)) {
        return [
            'rows' => [],
            'word_ids' => [],
            'counts' => ['weak' => 0, 'new' => 0, 'due' => 0, 'score_total' => 0, 'priority_match' => 0],
        ];
    }

    $priority_flags = ll_tools_user_study_priority_flags($goals);
    $priority_focus = (string) ($priority_flags['focus'] ?? '');
    $word_category_lookup = isset($context['word_category_lookup']) && is_array($context['word_category_lookup'])
        ? $context['word_category_lookup']
        : [];
    $category_rank_lookup = isset($context['category_rank_lookup']) && is_array($context['category_rank_lookup'])
        ? $context['category_rank_lookup']
        : [];
    $category_rank_lookup = array_combine(
        array_map('intval', array_keys($category_rank_lookup)),
        array_map('intval', array_values($category_rank_lookup))
    );
    if (!is_array($category_rank_lookup)) {
        $category_rank_lookup = [];
    }
    if (empty($category_rank_lookup) && !empty($word_category_lookup)) {
        $derived_category_ids = [];
        foreach ($all_word_ids as $word_id_for_rank) {
            $derived_category_id = isset($word_category_lookup[$word_id_for_rank]) ? (int) $word_category_lookup[$word_id_for_rank] : 0;
            if ($derived_category_id <= 0 || isset($derived_category_ids[$derived_category_id])) {
                continue;
            }
            $derived_category_ids[$derived_category_id] = true;
        }
        $category_rank_lookup = ll_tools_recommendation_category_rank_lookup(array_keys($derived_category_ids));
    }
    $category_group_count = max(1, count($category_rank_lookup));
    $category_sequence_lookup = [];
    $entries = [];
    foreach ($all_word_ids as $wid) {
        $progress = isset($progress_rows[$wid]) && is_array($progress_rows[$wid]) ? $progress_rows[$wid] : null;
        $priority = ll_tools_user_study_word_priority_score($wid, $progress, $goals, $starred_lookup);
        $total_coverage = max(0, (int) ($progress['total_coverage'] ?? 0));
        $is_priority_match = ll_tools_user_study_word_matches_priority_focus($wid, $progress, $priority_focus, $starred_lookup);
        $weight = $is_priority_match ? 2 : 1;
        $normalized_coverage = $weight > 0 ? ($total_coverage / $weight) : (float) $total_coverage;
        $category_id = isset($word_category_lookup[$wid]) ? (int) $word_category_lookup[$wid] : 0;
        $category_rank = ($category_id > 0 && isset($category_rank_lookup[$category_id]))
            ? (int) $category_rank_lookup[$category_id]
            : $category_group_count;
        $category_position = 0;
        if ($category_id > 0) {
            $category_position = (int) ($category_sequence_lookup[$category_id] ?? 0);
            $category_sequence_lookup[$category_id] = $category_position + 1;
        }
        $entry = [
            'word_id' => $wid,
            'score' => (int) ($priority['score'] ?? 0),
            'status' => (string) ($priority['status'] ?? 'new'),
            'is_due' => !empty($priority['is_due']),
            'is_weak' => !empty($priority['is_weak']),
            'is_new' => !empty($priority['is_new']),
            'is_priority_match' => $is_priority_match,
            'total_coverage' => $total_coverage,
            'normalized_coverage' => $normalized_coverage,
            'category_id' => $category_id,
            'category_rotation_slot' => ($category_id > 0)
                ? (($category_position * $category_group_count) + $category_rank)
                : PHP_INT_MAX,
        ];
        $entries[] = $entry;
    }

    $score_sort = static function ($a, $b): int {
        $score_compare = ((int) ($b['score'] ?? 0)) <=> ((int) ($a['score'] ?? 0));
        if ($score_compare !== 0) {
            return $score_compare;
        }
        if (!empty($a['is_due']) !== !empty($b['is_due'])) {
            return !empty($a['is_due']) ? -1 : 1;
        }
        if (!empty($a['is_weak']) !== !empty($b['is_weak'])) {
            return !empty($a['is_weak']) ? -1 : 1;
        }
        $coverage_compare = ((int) ($a['total_coverage'] ?? 0)) <=> ((int) ($b['total_coverage'] ?? 0));
        if ($coverage_compare !== 0) {
            return $coverage_compare;
        }
        $rotation_compare = ((int) ($a['category_rotation_slot'] ?? PHP_INT_MAX)) <=> ((int) ($b['category_rotation_slot'] ?? PHP_INT_MAX));
        if ($rotation_compare !== 0) {
            return $rotation_compare;
        }
        return ((int) ($a['word_id'] ?? 0)) <=> ((int) ($b['word_id'] ?? 0));
    };

    $coverage_sort = static function ($a, $b) use ($score_sort): int {
        $left = (float) ($a['normalized_coverage'] ?? 0.0);
        $right = (float) ($b['normalized_coverage'] ?? 0.0);
        if ($left < $right) {
            return -1;
        }
        if ($left > $right) {
            return 1;
        }
        return $score_sort($a, $b);
    };

    $selected_rows = [];
    if ($priority_focus !== '') {
        $matched = [];
        $others = [];
        foreach ($entries as $entry) {
            if (!empty($entry['is_priority_match'])) {
                $matched[] = $entry;
            } else {
                $others[] = $entry;
            }
        }

        usort($matched, $coverage_sort);
        usort($others, $coverage_sort);

        $match_target = 0;
        if (!empty($matched)) {
            if (!empty($others)) {
                $match_count = count($matched);
                $other_count = count($others);
                $weighted_total = ($match_count * 2) + $other_count;
                if ($weighted_total > 0) {
                    $match_share = ($match_count * 2) / $weighted_total;
                    $match_target = (int) round($size * $match_share);
                }
                if ($match_target <= 0) {
                    $match_target = 1;
                }
            } else {
                $match_target = $size;
            }
            $match_target = min($match_target, count($matched), $size);
        }
        $other_target = min($size - $match_target, count($others));

        if ($match_target > 0) {
            $selected_rows = array_merge($selected_rows, array_slice($matched, 0, $match_target));
        }
        if ($other_target > 0) {
            $selected_rows = array_merge($selected_rows, array_slice($others, 0, $other_target));
        }

        if (count($selected_rows) < $size) {
            $remainder = array_merge(array_slice($matched, $match_target), array_slice($others, $other_target));
            usort($remainder, $coverage_sort);
            if (!empty($remainder)) {
                $selected_rows = array_merge($selected_rows, array_slice($remainder, 0, $size - count($selected_rows)));
            }
        }

        usort($selected_rows, $score_sort);
    } else {
        usort($entries, $score_sort);
        $selected_rows = array_slice($entries, 0, $size);
    }

    $word_ids = array_values(array_map(function ($row) {
        return (int) $row['word_id'];
    }, $selected_rows));

    $counts = ['weak' => 0, 'new' => 0, 'due' => 0, 'score_total' => 0, 'priority_match' => 0];
    foreach ($selected_rows as $row) {
        if (!empty($row['is_weak'])) {
            $counts['weak']++;
        }
        if (!empty($row['is_new'])) {
            $counts['new']++;
        }
        if (!empty($row['is_due'])) {
            $counts['due']++;
        }
        if (!empty($row['is_priority_match'])) {
            $counts['priority_match']++;
        }
        $counts['score_total'] += max(0, (int) ($row['score'] ?? 0));
    }

    return [
        'rows' => $selected_rows,
        'word_ids' => $word_ids,
        'counts' => $counts,
    ];
}

function ll_tools_get_user_word_study_metric_rows(int $user_id, array $word_ids, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    if ($user_id <= 0 || empty($word_ids)) {
        return [];
    }

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $tables = function_exists('ll_tools_user_progress_table_names') ? ll_tools_user_progress_table_names() : [];
    $table = isset($tables['words']) ? (string) $tables['words'] : '';
    if ($table === '') {
        $complete = false;
        return [];
    }

    $out = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
        $sql = "
            SELECT
                word_id,
                total_coverage,
                correct_clean,
                correct_after_retry,
                incorrect
            FROM {$table}
            WHERE user_id = %d
              AND word_id IN ({$placeholders})
        ";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge([$user_id], $chunk)), ARRAY_A);
        if (!is_array($rows) || $wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        foreach ((array) $rows as $row) {
            $word_id = isset($row['word_id']) ? (int) $row['word_id'] : 0;
            if ($word_id > 0) {
                $out[$word_id] = $row;
            }
        }
    }

    return $out;
}

function ll_tools_recommendation_category_completion_map(
    int $user_id,
    int $wordset_id,
    array $category_ids,
    ?bool &$complete = null
): array {
    $complete = true;
    static $cache = [];

    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), function ($id) {
        return $id > 0;
    })));
    if ($user_id <= 0 || $wordset_id <= 0 || empty($category_ids) || !function_exists('ll_tools_user_study_renderable_word_ids_by_category')) {
        return [];
    }

    $cache_key = $user_id . ':' . $wordset_id . ':' . md5((string) wp_json_encode($category_ids));
    if (isset($cache[$cache_key]) && is_array($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    $renderable_complete = true;
    $word_ids_by_category = ll_tools_user_study_renderable_word_ids_by_category(
        $category_ids,
        $wordset_id,
        $renderable_complete
    );
    if (!$renderable_complete) {
        $complete = false;
        return [];
    }
    $all_word_ids = [];
    foreach ($word_ids_by_category as $word_ids) {
        foreach ((array) $word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id > 0) {
                $all_word_ids[$word_id] = true;
            }
        }
    }
    $progress_rows = ll_tools_get_user_word_study_metric_rows($user_id, array_keys($all_word_ids), $complete);
    if (!$complete) {
        return [];
    }

    $out = [];
    foreach ($category_ids as $cid) {
        $word_ids = isset($word_ids_by_category[$cid]) && is_array($word_ids_by_category[$cid]) ? $word_ids_by_category[$cid] : [];
        $total_words = 0;
        $studied_words = 0;
        foreach ($word_ids as $wid) {
            $wid = (int) $wid;
            if ($wid <= 0) {
                continue;
            }
            $total_words++;
            $progress_row = isset($progress_rows[$wid]) && is_array($progress_rows[$wid])
                ? $progress_rows[$wid]
                : [];
            if (ll_tools_user_progress_word_is_studied($progress_row)) {
                $studied_words++;
            }
        }

        $out[$cid] = [
            'total_words' => $total_words,
            'studied_words' => $studied_words,
            'unstudied_words' => max(0, $total_words - $studied_words),
            'is_fully_studied' => ($total_words > 0 && $studied_words >= $total_words),
            'has_any_studied' => ($studied_words > 0),
        ];
    }

    $cache[$cache_key] = $out;
    return $out;
}

function ll_tools_recommendation_build_logical_order_plan(
    int $user_id,
    int $wordset_id,
    array $selected_category_ids,
    array $categories_payload = [],
    array $context = [],
    ?bool &$complete = null
): array {
    $complete = true;
    $selected_category_ids = array_values(array_unique(array_filter(array_map('intval', $selected_category_ids), function ($id) {
        return $id > 0;
    })));

    $ordering_mode = function_exists('ll_tools_wordset_get_category_ordering_mode')
        ? ll_tools_wordset_get_category_ordering_mode($wordset_id)
        : 'none';
    if (!in_array($ordering_mode, ['manual', 'prerequisite'], true) || count($selected_category_ids) < 1) {
        return [
            'enabled' => false,
            'mode' => 'none',
            'attempts' => [],
        ];
    }

    $ordered_category_ids = $selected_category_ids;
    if (count($ordered_category_ids) > 1 && function_exists('ll_tools_wordset_sort_category_ids')) {
        $ordered_category_ids = ll_tools_wordset_sort_category_ids($ordered_category_ids, $wordset_id, [
            'categories_payload' => $categories_payload,
        ]);
    }

    $completion_map_complete = true;
    $completion_map = ll_tools_recommendation_category_completion_map(
        $user_id,
        $wordset_id,
        $ordered_category_ids,
        $completion_map_complete
    );
    if (!$completion_map_complete) {
        $complete = false;
        return [
            'enabled' => false,
            'mode' => $ordering_mode,
            'attempts' => [],
        ];
    }
    if (empty($completion_map)) {
        return [
            'enabled' => false,
            'mode' => $ordering_mode,
            'attempts' => [],
        ];
    }

    $selected_lookup = array_fill_keys($ordered_category_ids, true);
    $fully_studied_lookup = [];
    $review_categories = [];
    $unstudied_categories = [];
    foreach ($ordered_category_ids as $cid) {
        $status = isset($completion_map[$cid]) && is_array($completion_map[$cid]) ? $completion_map[$cid] : [];
        $is_fully_studied = !empty($status['is_fully_studied']);
        if ($is_fully_studied) {
            $fully_studied_lookup[$cid] = true;
            $review_categories[] = $cid;
        } else {
            $unstudied_categories[] = $cid;
        }
    }

    if (empty($review_categories) && empty($unstudied_categories)) {
        return [
            'enabled' => false,
            'mode' => $ordering_mode,
            'attempts' => [],
        ];
    }

    $frontier_new_categories = [];
    $frontier_lookup = [];

    if ($ordering_mode === 'prerequisite') {
        $prereq_map = function_exists('ll_tools_wordset_get_category_prereq_map')
            ? ll_tools_wordset_get_category_prereq_map($wordset_id, $ordered_category_ids)
            : [];

        foreach ($ordered_category_ids as $cid) {
            if (empty($selected_lookup[$cid]) || empty($completion_map[$cid]) || !empty($completion_map[$cid]['is_fully_studied'])) {
                continue;
            }
            $deps = isset($prereq_map[$cid]) && is_array($prereq_map[$cid]) ? $prereq_map[$cid] : [];
            $deps_satisfied = true;
            foreach ($deps as $dep_id) {
                $dep_id = (int) $dep_id;
                if ($dep_id <= 0 || empty($selected_lookup[$dep_id])) {
                    continue;
                }
                if (empty($fully_studied_lookup[$dep_id])) {
                    $deps_satisfied = false;
                    break;
                }
            }
            if ($deps_satisfied) {
                $frontier_new_categories[] = $cid;
                $frontier_lookup[$cid] = true;
            }
        }

        if (empty($frontier_new_categories) && !empty($unstudied_categories)) {
            $level_lookup = [];
            foreach ((array) $categories_payload as $cat) {
                if (!is_array($cat)) {
                    continue;
                }
                $cid = isset($cat['id']) ? (int) $cat['id'] : 0;
                if ($cid > 0 && array_key_exists('logical_order_level', $cat)) {
                    $level_lookup[$cid] = max(0, (int) $cat['logical_order_level']);
                }
            }
            $min_level = null;
            foreach ($unstudied_categories as $cid) {
                $level = (int) ($level_lookup[$cid] ?? 0);
                if ($min_level === null || $level < $min_level) {
                    $min_level = $level;
                }
            }
            foreach ($unstudied_categories as $cid) {
                $level = (int) ($level_lookup[$cid] ?? 0);
                if ($min_level === null || $level === $min_level) {
                    $frontier_new_categories[] = $cid;
                    $frontier_lookup[$cid] = true;
                }
            }
        }
    } else {
        $first_unstudied_added = false;
        foreach ($ordered_category_ids as $idx => $cid) {
            if (!empty($completion_map[$cid]['is_fully_studied'])) {
                continue;
            }
            if (!$first_unstudied_added) {
                $frontier_new_categories[] = $cid;
                $frontier_lookup[$cid] = true;
                $first_unstudied_added = true;
            }
            $prev_cid = ($idx > 0 && isset($ordered_category_ids[$idx - 1])) ? (int) $ordered_category_ids[$idx - 1] : 0;
            if ($prev_cid > 0 && !empty($fully_studied_lookup[$prev_cid]) && empty($frontier_lookup[$cid])) {
                $frontier_new_categories[] = $cid;
                $frontier_lookup[$cid] = true;
            }
        }
    }

    $remaining_new_categories = [];
    foreach ($unstudied_categories as $cid) {
        if (empty($frontier_lookup[$cid])) {
            $remaining_new_categories[] = $cid;
        }
    }

    $last_lane = sanitize_key((string) ($context['previous_lane'] ?? ''));
    if ($last_lane === '') {
        $last_recommendation = ll_tools_get_user_last_recommendation_activity($user_id, $wordset_id);
        if (is_array($last_recommendation) && isset($last_recommendation['details']) && is_array($last_recommendation['details'])) {
            $last_lane = sanitize_key((string) ($last_recommendation['details']['logical_lane'] ?? ''));
        }
    }
    if ($last_lane === 'newexpanded') {
        $last_lane = 'new';
    } elseif ($last_lane === 'new-expanded') {
        $last_lane = 'new';
    }
    if (!in_array($last_lane, ['new', 'review'], true)) {
        $last_lane = '';
    }

    $has_new = !empty($frontier_new_categories) || !empty($remaining_new_categories);
    $has_review = !empty($review_categories);
    $preferred_lane = '';
    if ($has_new && $has_review) {
        $preferred_lane = ($last_lane === 'new') ? 'review' : 'new';
    } elseif ($has_new) {
        $preferred_lane = 'new';
    } elseif ($has_review) {
        $preferred_lane = 'review';
    }

    $attempts = [];
    $seen_attempts = [];
    $append_attempt = static function (array $ids, string $lane, bool $allow_consecutive = false) use (&$attempts, &$seen_attempts): void {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        })));
        if (empty($ids)) {
            return;
        }
        $key = $lane . ':' . implode(',', $ids) . ':' . ($allow_consecutive ? '1' : '0');
        if (isset($seen_attempts[$key])) {
            return;
        }
        $seen_attempts[$key] = true;
        $attempts[] = [
            'category_ids' => $ids,
            'lane' => $lane,
            'allow_consecutive_same_category' => $allow_consecutive,
        ];
    };

    $new_primary = $frontier_new_categories;
    $new_secondary = $remaining_new_categories;
    $review_primary = $review_categories;

    $no_review_yet = empty($review_categories);
    $single_first_frontier = ($no_review_yet && count($frontier_new_categories) === 1);
    $allow_single_frontier_repeat = $single_first_frontier;
    $strict_frontier_only = $single_first_frontier;

    if ($strict_frontier_only) {
        $append_attempt($new_primary, 'new', $allow_single_frontier_repeat);
    } else {
        if ($preferred_lane === 'new') {
            $append_attempt($new_primary, 'new', $allow_single_frontier_repeat);
            $append_attempt($review_primary, 'review');
            $append_attempt($new_secondary, 'new');
        } elseif ($preferred_lane === 'review') {
            $append_attempt($review_primary, 'review');
            $append_attempt($new_primary, 'new', $allow_single_frontier_repeat);
            $append_attempt($new_secondary, 'new');
        } else {
            $append_attempt($new_primary, 'new', $allow_single_frontier_repeat);
            $append_attempt($review_primary, 'review');
            $append_attempt($new_secondary, 'new');
        }

        // If primary logical "next" recommendations are skipped/blocked, expand upward.
        $append_attempt(array_merge($frontier_new_categories, $remaining_new_categories), 'new-expanded');
        $append_attempt($ordered_category_ids, 'all');
    }

    return [
        'enabled' => true,
        'mode' => $ordering_mode,
        'ordered_category_ids' => $ordered_category_ids,
        'completion_map' => $completion_map,
        'frontier_new_category_ids' => $frontier_new_categories,
        'review_category_ids' => $review_categories,
        'strict_frontier_only' => $strict_frontier_only,
        'attempts' => $attempts,
    ];
}

function ll_tools_build_next_activity_recommendation(
    $user_id = 0,
    $wordset_id = 0,
    $category_ids = [],
    $categories_payload = [],
    array $options = [],
    ?bool &$complete = null
): ?array {
    global $wpdb;

    $complete = true;
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0) {
        return null;
    }

    $category_remap_complete = true;
    $category_ids = ll_tools_recommendation_remap_category_ids_for_wordset(
        (array) $category_ids,
        $wordset_id,
        $category_remap_complete
    );
    $payload_remap_complete = true;
    $categories_payload = ll_tools_recommendation_remap_categories_payload_for_wordset(
        (array) $categories_payload,
        $wordset_id,
        $payload_remap_complete
    );
    if (!$category_remap_complete || !$payload_remap_complete) {
        $complete = false;
        return null;
    }

    $existing_excluded_signatures = [];
    if (isset($options['exclude_signatures']) && is_array($options['exclude_signatures'])) {
        $existing_excluded_signatures = $options['exclude_signatures'];
    } elseif (isset($options['exclude_queue_ids']) && is_array($options['exclude_queue_ids'])) {
        $existing_excluded_signatures = $options['exclude_queue_ids'];
    }
    $wpdb->last_error = '';
    $active_deferred_signatures = function_exists('ll_tools_get_user_active_recommendation_deferred_signatures')
        ? ll_tools_get_user_active_recommendation_deferred_signatures($uid, $wordset_id)
        : [];
    if ($wpdb->last_error !== '') {
        $complete = false;
        return null;
    }
    if (!empty($active_deferred_signatures)) {
        $options['exclude_signatures'] = array_values(array_unique(array_merge(
            ll_tools_normalize_recommendation_signature_list($existing_excluded_signatures, 128),
            ll_tools_normalize_recommendation_signature_list($active_deferred_signatures, 128)
        )));
    }

    $wpdb->last_error = '';
    $goals = ll_tools_get_user_study_goals($uid);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return null;
    }
    $ignored_lookup = [];
    foreach ((array) ($goals['ignored_category_ids'] ?? []) as $ignored_id) {
        $ignored_lookup[(int) $ignored_id] = true;
    }

    $excluded_category_lookup = [];
    if (isset($options['exclude_category_ids']) && is_array($options['exclude_category_ids'])) {
        foreach ((array) $options['exclude_category_ids'] as $excluded_category_id) {
            $cid = (int) $excluded_category_id;
            if ($cid > 0) {
                $excluded_category_lookup[$cid] = true;
            }
        }
    }

    $selected = array_values(array_filter(array_map('intval', (array) $category_ids), function ($id) use ($ignored_lookup, $excluded_category_lookup) {
        return $id > 0 && empty($ignored_lookup[$id]) && empty($excluded_category_lookup[$id]);
    }));
    if (empty($selected) && !empty($categories_payload) && is_array($categories_payload)) {
        foreach ((array) $categories_payload as $cat) {
            $cid = isset($cat['id']) ? (int) $cat['id'] : 0;
            if ($cid > 0 && empty($ignored_lookup[$cid]) && empty($excluded_category_lookup[$cid])) {
                $selected[] = $cid;
            }
        }
    }
    $selected = array_values(array_unique(array_filter(array_map('intval', $selected), function ($id) {
        return $id > 0;
    })));

    $logical_plan_complete = true;
    $logical_plan = ll_tools_recommendation_build_logical_order_plan($uid, $wordset_id, $selected, (array) $categories_payload, [
        'previous_lane' => (string) ($options['logical_previous_lane'] ?? ''),
    ], $logical_plan_complete);
    if (!$logical_plan_complete) {
        $complete = false;
        return null;
    }
    if (!empty($logical_plan['enabled']) && !empty($logical_plan['attempts']) && function_exists('ll_tools_build_next_activity_recommendation_core')) {
        foreach ((array) $logical_plan['attempts'] as $attempt) {
            if (!is_array($attempt)) {
                continue;
            }
            $attempt_category_ids = isset($attempt['category_ids']) && is_array($attempt['category_ids'])
                ? $attempt['category_ids']
                : [];
            if (empty($attempt_category_ids)) {
                continue;
            }

            $core_complete = true;
            $activity = ll_tools_build_next_activity_recommendation_core(
                $uid,
                $wordset_id,
                $attempt_category_ids,
                $categories_payload,
                $options,
                $core_complete
            );
            if (!$core_complete) {
                $complete = false;
                return null;
            }
            if (!is_array($activity)) {
                continue;
            }

            if (!isset($activity['details']) || !is_array($activity['details'])) {
                $activity['details'] = [];
            }
            $activity['details']['logical_ordering_mode'] = (string) ($logical_plan['mode'] ?? 'none');
            $activity['details']['logical_lane'] = sanitize_key((string) ($attempt['lane'] ?? 'all'));
            $activity['details']['logical_frontier_size'] = count((array) ($logical_plan['frontier_new_category_ids'] ?? []));
            if (!empty($attempt['allow_consecutive_same_category'])) {
                $activity['details']['allow_consecutive_same_category'] = true;
            }

            $normalized = ll_tools_normalize_recommendation_activity($activity);
            if ($normalized) {
                return $normalized;
            }
            return $activity;
        }
    }

    if (!empty($logical_plan['enabled']) && !empty($logical_plan['strict_frontier_only'])) {
        return null;
    }

    $core_complete = true;
    $activity = ll_tools_build_next_activity_recommendation_core(
        $uid,
        $wordset_id,
        $category_ids,
        $categories_payload,
        $options,
        $core_complete
    );
    if (!$core_complete) {
        $complete = false;
        return null;
    }
    return $activity;
}

function ll_tools_build_next_activity_recommendation_core(
    $user_id = 0,
    $wordset_id = 0,
    $category_ids = [],
    $categories_payload = [],
    array $options = [],
    ?bool &$complete = null
): ?array {
    global $wpdb;

    $complete = true;
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($uid <= 0) {
        return null;
    }

    $wordset_id = (int) $wordset_id;
    $category_remap_complete = true;
    $category_ids = ll_tools_recommendation_remap_category_ids_for_wordset(
        (array) $category_ids,
        $wordset_id,
        $category_remap_complete
    );
    $payload_remap_complete = true;
    $categories_payload = ll_tools_recommendation_remap_categories_payload_for_wordset(
        (array) $categories_payload,
        $wordset_id,
        $payload_remap_complete
    );
    if (!$category_remap_complete || !$payload_remap_complete) {
        $complete = false;
        return null;
    }

    $wpdb->last_error = '';
    $goals = ll_tools_get_user_study_goals($uid);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return null;
    }
    $enabled_modes = (array) ($goals['enabled_modes'] ?? ll_tools_progress_modes());
    if (empty($enabled_modes)) {
        $enabled_modes = ll_tools_progress_modes();
    }
    $enabled_modes = ll_tools_recommendation_ordered_modes($enabled_modes);
    $enabled_lookup = array_flip($enabled_modes);

    $preferred_mode_raw = strtolower(trim((string) ($options['preferred_mode'] ?? '')));
    if ($preferred_mode_raw === 'self_check') {
        $preferred_mode_raw = 'self-check';
    }
    $preferred_mode = in_array($preferred_mode_raw, ll_tools_progress_modes(), true) ? $preferred_mode_raw : '';
    if ($preferred_mode !== '' && !isset($enabled_lookup[$preferred_mode])) {
        $preferred_mode = '';
    }

    $excluded_queue_lookup = [];
    $excluded_raw = [];
    if (isset($options['exclude_queue_ids']) && is_array($options['exclude_queue_ids'])) {
        $excluded_raw = $options['exclude_queue_ids'];
    } elseif (isset($options['exclude_signatures']) && is_array($options['exclude_signatures'])) {
        $excluded_raw = $options['exclude_signatures'];
    }
    foreach ($excluded_raw as $queue_id) {
        $key = sanitize_key((string) $queue_id);
        if ($key !== '') {
            $excluded_queue_lookup[$key] = true;
        }
    }

    $excluded_category_lookup = [];
    if (isset($options['exclude_category_ids']) && is_array($options['exclude_category_ids'])) {
        foreach ((array) $options['exclude_category_ids'] as $excluded_category_id) {
            $cid = (int) $excluded_category_id;
            if ($cid > 0) {
                $excluded_category_lookup[$cid] = true;
            }
        }
    }

    $selected = [];
    $all_word_ids = [];
    $word_category_lookup = [];
    $category_word_ids_lookup = [];
    $scope_words_loaded = false;

    $activity_has_category_scope_changed = static function (array $before, array $after): bool {
        $left = array_values(array_unique(array_filter(array_map('intval', $before), function ($id) {
            return $id > 0;
        })));
        $right = array_values(array_unique(array_filter(array_map('intval', $after), function ($id) {
            return $id > 0;
        })));
        sort($left, SORT_NUMERIC);
        sort($right, SORT_NUMERIC);
        if (count($left) !== count($right)) {
            return true;
        }
        foreach ($left as $idx => $id) {
            if (!isset($right[$idx]) || (int) $right[$idx] !== (int) $id) {
                return true;
            }
        }
        return false;
    };

    $enforce_single_aspect_bucket = static function (array $activity) use ($categories_payload, $activity_has_category_scope_changed): array {
        $category_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($activity['category_ids'] ?? [])), function ($id) {
            return $id > 0;
        })));
        if (count($category_ids) < 2) {
            $activity['category_ids'] = $category_ids;
            return $activity;
        }

        $preferred_category_id = (int) ($category_ids[0] ?? 0);
        $filtered_ids = function_exists('ll_tools_filter_category_ids_by_aspect_bucket')
            ? ll_tools_filter_category_ids_by_aspect_bucket($category_ids, [
                'categories_payload' => (array) $categories_payload,
                'prefer_category_id' => $preferred_category_id,
            ])
            : $category_ids;

        $filtered_ids = array_values(array_unique(array_filter(array_map('intval', (array) $filtered_ids), function ($id) {
            return $id > 0;
        })));
        if (empty($filtered_ids)) {
            $filtered_ids = [(int) $category_ids[0]];
        }

        $activity['category_ids'] = $filtered_ids;

        if ($activity_has_category_scope_changed($category_ids, $filtered_ids)) {
            $activity['session_word_ids'] = [];
            if (!isset($activity['details']) || !is_array($activity['details'])) {
                $activity['details'] = [];
            }
            $activity['details']['aspect_bucket_filtered'] = true;
            $activity['details']['aspect_categories_before'] = count($category_ids);
            $activity['details']['aspect_categories_after'] = count($filtered_ids);
        }

        return $activity;
    };

    $load_scope_words = static function () use (&$scope_words_loaded, &$all_word_ids, &$word_category_lookup, &$category_word_ids_lookup, &$selected, &$complete, $wordset_id): void {
        if ($scope_words_loaded) {
            return;
        }
        $scope_words_loaded = true;

        $all_word_ids = [];
        $word_category_lookup = [];
        $category_word_ids_lookup = [];

        if (empty($selected) || !function_exists('ll_tools_user_study_renderable_word_ids_by_category')) {
            return;
        }

        $renderable_complete = true;
        $word_ids_by_category = ll_tools_user_study_renderable_word_ids_by_category(
            $selected,
            (int) $wordset_id,
            $renderable_complete
        );
        if (!$renderable_complete) {
            $complete = false;
            return;
        }
        foreach ($selected as $cid_raw) {
            $cid = (int) $cid_raw;
            if ($cid <= 0) {
                continue;
            }

            $category_word_ids_lookup[$cid] = [];
            $word_ids = isset($word_ids_by_category[$cid]) && is_array($word_ids_by_category[$cid]) ? $word_ids_by_category[$cid] : [];
            foreach ($word_ids as $wid) {
                $wid = (int) $wid;
                if ($wid <= 0) {
                    continue;
                }
                $category_word_ids_lookup[$cid][] = $wid;
                if (!isset($word_category_lookup[$wid])) {
                    $word_category_lookup[$wid] = $cid;
                }
            }

            if (!empty($category_word_ids_lookup[$cid])) {
                $category_word_ids_lookup[$cid] = array_values(array_unique(array_filter(array_map('intval', $category_word_ids_lookup[$cid]), static function ($id): bool {
                    return $id > 0;
                })));
                $all_word_ids = array_merge($all_word_ids, $category_word_ids_lookup[$cid]);
            }
        }

        $all_word_ids = array_values(array_unique(array_filter(array_map('intval', $all_word_ids), static function ($id): bool {
            return $id > 0;
        })));
    };

    $finalize = static function (array $activity) use ($excluded_queue_lookup, $enforce_single_aspect_bucket, $load_scope_words, $preferred_mode, $enabled_modes, &$category_lookup, &$all_word_ids, &$category_word_ids_lookup, &$complete): ?array {
        $activity = $enforce_single_aspect_bucket($activity);

        $raw_session_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($activity['session_word_ids'] ?? [])), static function ($id): bool {
            return $id > 0;
        })));

        $load_scope_words();
        if (!$complete) {
            return null;
        }
        $activity_category_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($activity['category_ids'] ?? [])), static function ($id): bool {
            return $id > 0;
        })));
        $primary_pool_ids = [];
        foreach ($activity_category_ids as $activity_cid) {
            $category_ids = isset($category_word_ids_lookup[$activity_cid]) && is_array($category_word_ids_lookup[$activity_cid])
                ? $category_word_ids_lookup[$activity_cid]
                : [];
            if (!empty($category_ids)) {
                $primary_pool_ids = array_merge($primary_pool_ids, $category_ids);
            }
        }

        $normalized_session_ids = [];
        if (($activity['mode'] ?? '') === 'self-check') {
            [$min_words, $max_words] = ll_tools_recommendation_session_word_bounds();
            $reference_candidates = [];
            foreach ($activity_category_ids as $category_id) {
                if (ll_tools_category_meta_supports_progress_mode('self-check', $category_lookup[$category_id] ?? [])) {
                    $reference_candidates = array_merge($reference_candidates, $category_word_ids_lookup[$category_id] ?? []);
                }
            }
            $ranked_ids = array_values(array_intersect($raw_session_ids, $reference_candidates));
            $reference_complete = true;
            $eligible = ll_tools_get_self_check_reference_word_ids($ranked_ids, $reference_complete);
            $reference_words = array_values(array_intersect($ranked_ids, $eligible));
            if ($reference_complete && count($reference_words) < $min_words && ($activity['type'] ?? '') !== 'priority_focus') {
                // Unreviewed words may leave a short session. Stay within the same lesson scope when refilling it.
                $remaining = array_values(array_unique(array_diff($reference_candidates, $ranked_ids)));
                foreach (array_chunk($remaining, 200) as $batch) {
                    $needed = $min_words - count($reference_words);
                    $eligible = ll_tools_get_self_check_reference_word_ids($batch, $reference_complete);
                    $reference_words = array_merge($reference_words, array_slice(array_values(array_intersect($batch, $eligible)), 0, $needed));
                    if (!$reference_complete || count($reference_words) >= $min_words) {
                        break;
                    }
                }
            }
            if (!$reference_complete) {
                $complete = false;
                return null;
            }
            if (count($reference_words) >= $min_words) {
                $normalized_session_ids = array_slice($reference_words, 0, $max_words);
            } else {
                $other_modes = array_diff($enabled_modes, ['self-check']);
                if ($preferred_mode !== '' || ($activity['type'] ?? '') === 'pipeline' || empty($other_modes)) {
                    return null;
                }
                $activity['mode'] = in_array('practice', $other_modes, true)
                    ? 'practice'
                    : ll_tools_pick_recommendation_mode($other_modes, $activity_category_ids, $category_lookup);
            }
        }
        if ($activity['mode'] !== 'self-check') {
            $normalized_session_ids = ll_tools_recommendation_enforce_session_word_bounds(
                $raw_session_ids,
                $primary_pool_ids,
                $all_word_ids
            );
        }
        if (empty($normalized_session_ids)) {
            return null;
        }
        $activity['session_word_ids'] = $normalized_session_ids;
        if ($normalized_session_ids !== $raw_session_ids) {
            if (!isset($activity['details']) || !is_array($activity['details'])) {
                $activity['details'] = [];
            }
            $activity['details']['session_word_ids_enforced'] = true;
            $activity['details']['chunk_size'] = count($normalized_session_ids);
            if ($activity['mode'] === 'self-check' && isset($activity['details']['priority_match_count'])) {
                $activity['details']['priority_match_count'] = count($normalized_session_ids);
            }
        }

        $normalized = ll_tools_normalize_recommendation_activity($activity);
        if (!$normalized) {
            return null;
        }
        $queue_id = (string) ($normalized['queue_id'] ?? '');
        if ($queue_id !== '' && !empty($excluded_queue_lookup[$queue_id])) {
            return null;
        }
        return $normalized;
    };

    $ignored_lookup = [];
    foreach ((array) ($goals['ignored_category_ids'] ?? []) as $ignored_id) {
        $ignored_lookup[(int) $ignored_id] = true;
    }

    $placement_lookup = [];
    foreach ((array) ($goals['placement_known_category_ids'] ?? []) as $known_id) {
        $placement_lookup[(int) $known_id] = true;
    }

    $selected = array_values(array_filter(array_map('intval', (array) $category_ids), function ($id) use ($ignored_lookup, $excluded_category_lookup) {
        return $id > 0 && empty($ignored_lookup[$id]) && empty($excluded_category_lookup[$id]);
    }));

    if (empty($selected) && !empty($categories_payload) && is_array($categories_payload)) {
        foreach ($categories_payload as $cat) {
            $cid = isset($cat['id']) ? (int) $cat['id'] : 0;
            if ($cid > 0 && empty($ignored_lookup[$cid]) && empty($excluded_category_lookup[$cid])) {
                $selected[] = $cid;
            }
        }
    }

    if (count($selected) > 1 && function_exists('ll_tools_wordset_sort_category_ids')) {
        $selected = ll_tools_wordset_sort_category_ids($selected, (int) $wordset_id, [
            'categories_payload' => (array) $categories_payload,
        ]);
    }

    if (count($selected) > 1 && function_exists('ll_tools_filter_category_ids_by_aspect_bucket')) {
        $selected = ll_tools_filter_category_ids_by_aspect_bucket($selected, [
            'categories_payload' => (array) $categories_payload,
            'prefer_category_id' => (int) ($selected[0] ?? 0),
        ]);
    }

    if (empty($selected)) {
        return null;
    }

    $selected = ll_tools_recommendation_rotate_category_ids($selected, $uid, (int) $wordset_id);
    $category_rank_lookup = ll_tools_recommendation_category_rank_lookup($selected);

    $category_lookup = [];
    foreach ((array) $categories_payload as $cat) {
        $cid = isset($cat['id']) ? (int) $cat['id'] : 0;
        if ($cid > 0) {
            $category_lookup[$cid] = $cat;
        }
    }

    $wpdb->last_error = '';
    $study_state = function_exists('ll_tools_get_user_study_state') ? ll_tools_get_user_study_state($uid) : [];
    if ($wpdb->last_error !== '') {
        $complete = false;
        return null;
    }
    $starred_lookup = [];
    foreach ((array) ($study_state['starred_word_ids'] ?? []) as $wid) {
        $word_id = (int) $wid;
        if ($word_id > 0) {
            $starred_lookup[$word_id] = true;
        }
    }

    $wpdb->last_error = '';
    $category_progress = ll_tools_get_user_category_progress($uid);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return null;
    }
    $priority_focus = ll_tools_normalize_user_study_priority_focus($goals['priority_focus'] ?? '');

    // 1) Pipeline recommendation for categories with no exposure in one or more enabled modes.
    if ($priority_focus === '') {
        foreach ($selected as $cid) {
            if (!empty($placement_lookup[$cid])) {
                continue;
            }

            $meta = $category_lookup[$cid] ?? [];
            $pipeline = ($preferred_mode !== '')
                ? [$preferred_mode]
                : ll_tools_category_pipeline_sequence($meta);
            $progress_for_cat = $category_progress[$cid]['exposure_by_mode'] ?? [];

            foreach ($pipeline as $mode) {
                if (!isset($enabled_lookup[$mode])) {
                    continue;
                }
                if ($mode === 'gender' && empty($meta['gender_supported'])) {
                    continue;
                }
                if ($mode === 'learning' && array_key_exists('learning_supported', $meta) && !$meta['learning_supported']) {
                    continue;
                }

                $seen = max(0, (int) ($progress_for_cat[$mode] ?? 0));
                if ($seen !== 0) {
                    continue;
                }

                $pipeline_chunk_word_ids = [];
                $load_scope_words();
                if (!$complete) {
                    return null;
                }
                $pipeline_word_ids = isset($category_word_ids_lookup[$cid]) && is_array($category_word_ids_lookup[$cid])
                    ? array_values(array_unique(array_filter(array_map('intval', $category_word_ids_lookup[$cid]), static function ($id): bool {
                        return $id > 0;
                    })))
                    : [];
                if (!empty($pipeline_word_ids)) {
                    $wpdb->last_error = '';
                    $pipeline_progress_rows = ll_tools_get_user_word_progress_rows($uid, $pipeline_word_ids);
                    if ($wpdb->last_error !== '') {
                        $complete = false;
                        return null;
                    }
                    $pipeline_chunk_size = ll_tools_recommendation_chunk_size_for_pool(count($pipeline_word_ids));
                    $pipeline_chunk = ll_tools_select_review_chunk_rows($pipeline_word_ids, $pipeline_progress_rows, $goals, $pipeline_chunk_size, $starred_lookup, [
                        'word_category_lookup' => array_fill_keys($pipeline_word_ids, $cid),
                        'category_rank_lookup' => [$cid => 0],
                    ]);
                    $pipeline_chunk_word_ids = $pipeline_chunk['word_ids'];
                    if (empty($pipeline_chunk_word_ids)) {
                        $pipeline_chunk_word_ids = array_slice($pipeline_word_ids, 0, $pipeline_chunk_size);
                    }
                }
                $pipeline_activity = $finalize([
                    'type'             => 'pipeline',
                    'reason_code'      => 'pipeline_unseen_mode',
                    'mode'             => $mode,
                    'category_ids'     => [$cid],
                    'session_word_ids' => $pipeline_chunk_word_ids,
                    'details'          => [
                        'pipeline' => $pipeline,
                        'seen_mode_count' => 0,
                        'chunk_size' => count($pipeline_chunk_word_ids),
                    ],
                ]);
                if ($pipeline_activity) {
                    return $pipeline_activity;
                }
            }
        }
    }

    // 2) Review chunk recommendation (typically 8-15 words) shaped by user priorities.
    if (!function_exists('ll_tools_user_study_renderable_word_ids_by_category')) {
        return null;
    }

    $load_scope_words();
    if (!$complete) {
        return null;
    }
    if (empty($all_word_ids)) {
        return null;
    }

    $total_pool_count = count($all_word_ids);

    if ($priority_focus !== '') {
        $wpdb->last_error = '';
        $priority_progress_rows = ll_tools_get_user_word_progress_rows($uid, $all_word_ids);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return null;
        }
        $focus_word_lookup = [];
        $pure_focus_categories = [];
        foreach ($selected as $cid) {
            $category_word_ids = isset($category_word_ids_lookup[$cid]) && is_array($category_word_ids_lookup[$cid])
                ? array_values(array_unique(array_filter(array_map('intval', $category_word_ids_lookup[$cid]), function ($id) {
                    return $id > 0;
                })))
                : [];
            if (empty($category_word_ids)) {
                continue;
            }

            $all_match = true;
            foreach ($category_word_ids as $wid) {
                $row = isset($priority_progress_rows[$wid]) && is_array($priority_progress_rows[$wid])
                    ? $priority_progress_rows[$wid]
                    : null;
                $matches_focus = ll_tools_user_study_word_matches_priority_focus($wid, $row, $priority_focus, $starred_lookup);
                if ($matches_focus) {
                    $focus_word_lookup[$wid] = true;
                } else {
                    $all_match = false;
                }
            }

            if ($all_match) {
                $pure_focus_categories[$cid] = $category_word_ids;
            }
        }

        $resolve_mode_for_categories = static function (array $category_ids_for_mode) use ($preferred_mode, $enabled_modes, $enabled_lookup, $category_lookup): string {
            $candidate_category_ids = array_values(array_filter(array_map('intval', $category_ids_for_mode), function ($id) {
                return $id > 0;
            }));
            $mode = ($preferred_mode !== '') ? $preferred_mode : ll_tools_pick_recommendation_mode($enabled_modes, $candidate_category_ids, $category_lookup);
            if ($mode === 'gender') {
                $supports_gender = false;
                foreach ($candidate_category_ids as $cid) {
                    if (!empty($category_lookup[$cid]['gender_supported'])) {
                        $supports_gender = true;
                        break;
                    }
                }
                if (!$supports_gender) {
                    $mode = isset($enabled_lookup['practice']) ? 'practice' : ll_tools_pick_recommendation_mode($enabled_modes, $candidate_category_ids, $category_lookup);
                }
            }
            if ($mode === 'learning') {
                $supports_learning = false;
                foreach ($candidate_category_ids as $cid) {
                    $meta = $category_lookup[$cid] ?? [];
                    if (ll_tools_category_meta_supports_progress_mode('learning', is_array($meta) ? $meta : [])) {
                        $supports_learning = true;
                        break;
                    }
                }
                if (!$supports_learning) {
                    $mode = isset($enabled_lookup['practice']) ? 'practice' : ll_tools_pick_recommendation_mode($enabled_modes, $candidate_category_ids, $category_lookup);
                }
            }
            if ($mode === 'self-check') {
                $supports_self_check = false;
                foreach ($candidate_category_ids as $cid) {
                    $meta = $category_lookup[$cid] ?? [];
                    if (ll_tools_category_meta_supports_progress_mode('self-check', is_array($meta) ? $meta : [])) {
                        $supports_self_check = true;
                        break;
                    }
                }
                if (!$supports_self_check) {
                    $mode = isset($enabled_lookup['practice']) ? 'practice' : ll_tools_pick_recommendation_mode($enabled_modes, $candidate_category_ids, $category_lookup);
                }
            }
            return $mode;
        };

        // Prefer a full single category when every word in that category matches the focus.
        $pure_category_candidates = [];
        foreach ($pure_focus_categories as $cid => $ids) {
            $count = count($ids);
            if ($count >= 8) {
                $pure_category_candidates[(int) $cid] = $ids;
            }
        }
        if (!empty($pure_category_candidates)) {
            $best_cid = 0;
            $best_score = null;
            foreach ($pure_category_candidates as $cid => $ids) {
                $meta = $category_lookup[$cid] ?? [];
                if ($preferred_mode === 'gender' && empty($meta['gender_supported'])) {
                    continue;
                }
                if ($preferred_mode === 'learning' && array_key_exists('learning_supported', $meta) && !$meta['learning_supported']) {
                    continue;
                }
                if ($preferred_mode === 'self-check' && !ll_tools_category_meta_supports_progress_mode('self-check', is_array($meta) ? $meta : [])) {
                    continue;
                }
                $progress_for_cat = isset($category_progress[$cid]['exposure_by_mode']) && is_array($category_progress[$cid]['exposure_by_mode'])
                    ? $category_progress[$cid]['exposure_by_mode']
                    : [];
                $exposure_total = max(0, (int) ($category_progress[$cid]['exposure_total'] ?? 0));
                $missing_modes = 0;
                foreach ($enabled_modes as $mode_raw) {
                    $mode = ll_tools_normalize_progress_mode($mode_raw);
                    if ($mode === 'gender' && empty($meta['gender_supported'])) {
                        continue;
                    }
                    if ($mode === 'learning' && array_key_exists('learning_supported', $meta) && !$meta['learning_supported']) {
                        continue;
                    }
                    if ($mode === 'self-check' && !ll_tools_category_meta_supports_progress_mode('self-check', is_array($meta) ? $meta : [])) {
                        continue;
                    }
                    $seen = max(0, (int) ($progress_for_cat[$mode] ?? 0));
                    if ($seen === 0) {
                        $missing_modes++;
                    }
                }

                $score = ($missing_modes * 1000) - $exposure_total + count($ids);
                if ($preferred_mode !== '') {
                    $preferred_seen = max(0, (int) ($progress_for_cat[$preferred_mode] ?? 0));
                    $score += 500 - ($preferred_seen * 220);
                }
                if ($best_score === null || $score > $best_score) {
                    $best_score = $score;
                    $best_cid = (int) $cid;
                }
            }

            if ($best_cid > 0 && !empty($pure_category_candidates[$best_cid])) {
                $category_word_ids = array_values(array_unique(array_filter(array_map('intval', (array) $pure_category_candidates[$best_cid]), function ($id) {
                    return $id > 0;
                })));
                $category_chunk_size = ll_tools_recommendation_chunk_size_for_pool(count($category_word_ids));
                $category_chunk_selection = ll_tools_select_review_chunk_rows($category_word_ids, $priority_progress_rows, $goals, $category_chunk_size, $starred_lookup, [
                    'word_category_lookup' => array_fill_keys($category_word_ids, $best_cid),
                    'category_rank_lookup' => [$best_cid => 0],
                ]);
                $category_session_word_ids = array_values(array_filter(array_map('intval', (array) ($category_chunk_selection['word_ids'] ?? [])), function ($id) {
                    return $id > 0;
                }));
                if (empty($category_session_word_ids)) {
                    $category_session_word_ids = array_slice($category_word_ids, 0, $category_chunk_size);
                }

                $category_focus_activity = $finalize([
                    'type'             => 'review_chunk',
                    'reason_code'      => 'priority_focus_category',
                    'mode'             => $resolve_mode_for_categories([$best_cid]),
                    'category_ids'     => [$best_cid],
                    'session_word_ids' => $category_session_word_ids,
                    'details'          => [
                        'chunk_size' => count($category_session_word_ids),
                        'total_pool' => $total_pool_count,
                    ],
                ]);
                if ($category_focus_activity) {
                    return $category_focus_activity;
                }
            }
        }

        // Otherwise combine only focus-matching words across categories.
        $focus_word_ids = array_values(array_filter(array_map('intval', array_keys($focus_word_lookup)), function ($id) {
            return $id > 0;
        }));
        sort($focus_word_ids, SORT_NUMERIC);
        if (!empty($focus_word_ids)) {
            $priority_chunk_size = ll_tools_recommendation_chunk_size_for_pool(count($focus_word_ids));
            $priority_selection = ll_tools_select_review_chunk_rows($focus_word_ids, $priority_progress_rows, $goals, $priority_chunk_size, $starred_lookup, [
                'word_category_lookup' => $word_category_lookup,
                'category_rank_lookup' => $category_rank_lookup,
            ]);
            $priority_session_word_ids = array_values(array_filter(array_map('intval', (array) ($priority_selection['word_ids'] ?? [])), function ($id) {
                return $id > 0;
            }));
            if (empty($priority_session_word_ids)) {
                $priority_session_word_ids = array_slice($focus_word_ids, 0, $priority_chunk_size);
            }

            if (!empty($priority_session_word_ids)) {
                $priority_session_categories = [];
                foreach ($priority_session_word_ids as $wid) {
                    if (isset($word_category_lookup[$wid])) {
                        $priority_session_categories[$word_category_lookup[$wid]] = true;
                    }
                }
                $priority_category_ids = array_values(array_keys($priority_session_categories));
                if (empty($priority_category_ids)) {
                    $priority_category_ids = array_slice($selected, 0, 3);
                }

                $priority_activity = $finalize([
                    'type'             => 'priority_focus',
                    'reason_code'      => 'priority_focus',
                    'mode'             => $resolve_mode_for_categories($priority_category_ids),
                    'category_ids'     => $priority_category_ids,
                    'session_word_ids' => $priority_session_word_ids,
                    'details'          => [
                        'priority_focus' => $priority_focus,
                        'priority_match_count' => count($priority_session_word_ids),
                        'chunk_size' => count($priority_session_word_ids),
                        'total_pool' => $total_pool_count,
                    ],
                ]);
                if ($priority_activity) {
                    return $priority_activity;
                }
            }
        }
    }

    // Prefer a full single-category chunk when that category naturally fits the target range.
    $single_category_candidates = [];
    foreach ($selected as $cid) {
        $ids = isset($category_word_ids_lookup[$cid]) && is_array($category_word_ids_lookup[$cid])
            ? $category_word_ids_lookup[$cid]
            : [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        })));
        $count = count($ids);
        if ($count >= 8 && $count <= 15) {
            $single_category_candidates[$cid] = $ids;
        }
    }
    if (!empty($single_category_candidates)) {
        $best_cid = 0;
        $best_score = null;
        foreach ($single_category_candidates as $cid => $ids) {
            $meta = $category_lookup[$cid] ?? [];
            if ($preferred_mode === 'gender' && empty($meta['gender_supported'])) {
                continue;
            }
            if ($preferred_mode === 'learning' && array_key_exists('learning_supported', $meta) && !$meta['learning_supported']) {
                continue;
            }
            if ($preferred_mode === 'self-check' && !ll_tools_category_meta_supports_progress_mode('self-check', is_array($meta) ? $meta : [])) {
                continue;
            }
            $progress_for_cat = isset($category_progress[$cid]['exposure_by_mode']) && is_array($category_progress[$cid]['exposure_by_mode'])
                ? $category_progress[$cid]['exposure_by_mode']
                : [];
            $exposure_total = max(0, (int) ($category_progress[$cid]['exposure_total'] ?? 0));
            $missing_modes = 0;
            foreach ($enabled_modes as $mode_raw) {
                $mode = ll_tools_normalize_progress_mode($mode_raw);
                if ($mode === 'gender' && empty($meta['gender_supported'])) {
                    continue;
                }
                if ($mode === 'learning' && array_key_exists('learning_supported', $meta) && !$meta['learning_supported']) {
                    continue;
                }
                if ($mode === 'self-check' && !ll_tools_category_meta_supports_progress_mode('self-check', is_array($meta) ? $meta : [])) {
                    continue;
                }
                $seen = max(0, (int) ($progress_for_cat[$mode] ?? 0));
                if ($seen === 0) {
                    $missing_modes++;
                }
            }

            $score = ($missing_modes * 1000) - $exposure_total + count($ids);
            if ($preferred_mode !== '') {
                $preferred_seen = max(0, (int) ($progress_for_cat[$preferred_mode] ?? 0));
                // When a specific mode is requested, prioritize rotating to categories
                // with lower exposure in that mode before repeating the same category.
                $score += 500 - ($preferred_seen * 220);
            }
            if ($best_score === null || $score > $best_score) {
                $best_score = $score;
                $best_cid = (int) $cid;
            }
        }

        if ($best_cid > 0 && !empty($single_category_candidates[$best_cid])) {
            $all_word_ids = $single_category_candidates[$best_cid];
            $word_category_lookup = [];
            foreach ($all_word_ids as $wid) {
                $word_category_lookup[(int) $wid] = $best_cid;
            }
        }
    }

    $wpdb->last_error = '';
    $progress_rows = ll_tools_get_user_word_progress_rows($uid, $all_word_ids);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return null;
    }
    $chunk_size = ll_tools_recommendation_chunk_size_for_pool(count($all_word_ids));
    $chunk_selection = ll_tools_select_review_chunk_rows($all_word_ids, $progress_rows, $goals, $chunk_size, $starred_lookup, [
        'word_category_lookup' => $word_category_lookup,
        'category_rank_lookup' => $category_rank_lookup,
    ]);
    $selected_rows = $chunk_selection['rows'];
    $session_word_ids = $chunk_selection['word_ids'];
    $weak_selected = (int) ($chunk_selection['counts']['weak'] ?? 0);
    $new_selected = (int) ($chunk_selection['counts']['new'] ?? 0);
    $due_selected = (int) ($chunk_selection['counts']['due'] ?? 0);
    $score_total = (int) ($chunk_selection['counts']['score_total'] ?? 0);

    if (empty($session_word_ids)) {
        $session_word_ids = array_slice($all_word_ids, 0, $chunk_size);
    }

    $session_categories = [];
    foreach ($selected_rows as $row) {
        $wid = (int) ($row['word_id'] ?? 0);
        if ($wid > 0 && isset($word_category_lookup[$wid])) {
            $session_categories[$word_category_lookup[$wid]] = true;
        }
    }

    $session_category_ids = array_values(array_keys($session_categories));
    if (empty($session_category_ids)) {
        $session_category_ids = array_slice($selected, 0, 3);
    }

    $all_session_categories_placement_known = !empty($session_category_ids);
    foreach ($session_category_ids as $cid) {
        if (empty($placement_lookup[(int) $cid])) {
            $all_session_categories_placement_known = false;
            break;
        }
    }

    $mode = ($preferred_mode !== '') ? $preferred_mode : ll_tools_pick_recommendation_mode($enabled_modes, $session_category_ids, $category_lookup);
    if ($preferred_mode === '' && $all_session_categories_placement_known && isset($enabled_lookup['self-check'])) {
        // When categories are marked known via placement, bias first recommendation to recall checks.
        $self_check_allowed = false;
        foreach ($session_category_ids as $cid) {
            $meta = $category_lookup[$cid] ?? [];
            if (ll_tools_category_meta_supports_progress_mode('self-check', is_array($meta) ? $meta : [])) {
                $self_check_allowed = true;
                break;
            }
        }
        if ($self_check_allowed) {
            $mode = 'self-check';
        }
    }
    if ($mode === 'gender') {
        $supports_gender = false;
        foreach ($session_category_ids as $cid) {
            if (!empty($category_lookup[$cid]['gender_supported'])) {
                $supports_gender = true;
                break;
            }
        }
        if (!$supports_gender) {
            $mode = isset($enabled_lookup['practice']) ? 'practice' : ll_tools_pick_recommendation_mode($enabled_modes, $session_category_ids, $category_lookup);
        }
    }
    if ($mode === 'learning') {
        $supports_learning = false;
        foreach ($session_category_ids as $cid) {
            $meta = $category_lookup[$cid] ?? [];
            if (ll_tools_category_meta_supports_progress_mode('learning', is_array($meta) ? $meta : [])) {
                $supports_learning = true;
                break;
            }
        }
        if (!$supports_learning) {
            $mode = isset($enabled_lookup['practice']) ? 'practice' : ll_tools_pick_recommendation_mode($enabled_modes, $session_category_ids, $category_lookup);
        }
    }
    if ($mode === 'self-check') {
        $supports_self_check = false;
        foreach ($session_category_ids as $cid) {
            $meta = $category_lookup[$cid] ?? [];
            if (ll_tools_category_meta_supports_progress_mode('self-check', is_array($meta) ? $meta : [])) {
                $supports_self_check = true;
                break;
            }
        }
        if (!$supports_self_check) {
            $mode = isset($enabled_lookup['practice']) ? 'practice' : ll_tools_pick_recommendation_mode($enabled_modes, $session_category_ids, $category_lookup);
        }
    }

    return $finalize([
        'type'             => 'review_chunk',
        'reason_code'      => 'review_chunk_balanced',
        'mode'             => $mode,
        'category_ids'     => $session_category_ids,
        'session_word_ids' => $session_word_ids,
        'details'          => [
            'chunk_size'   => count($session_word_ids),
            'weak_count'   => $weak_selected,
            'new_count'    => $new_selected,
            'due_count'    => $due_selected,
            'score_total'  => $score_total,
            'total_pool'   => $total_pool_count,
        ],
    ]);
}

function ll_tools_build_activity_recommendation_queue(
    $user_id = 0,
    $wordset_id = 0,
    $category_ids = [],
    $categories_payload = [],
    int $limit = 8,
    array $options = [],
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0) {
        return [];
    }

    $category_remap_complete = true;
    $category_ids = ll_tools_recommendation_remap_category_ids_for_wordset(
        (array) $category_ids,
        $wordset_id,
        $category_remap_complete
    );
    $payload_remap_complete = true;
    $categories_payload = ll_tools_recommendation_remap_categories_payload_for_wordset(
        (array) $categories_payload,
        $wordset_id,
        $payload_remap_complete
    );
    if (!$category_remap_complete || !$payload_remap_complete) {
        $complete = false;
        return [];
    }

    $max_items = max(1, min(12, (int) $limit));
    $wpdb->last_error = '';
    $goals = ll_tools_get_user_study_goals($uid);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $enabled_modes = ll_tools_recommendation_ordered_modes((array) ($goals['enabled_modes'] ?? ll_tools_progress_modes()));
    $preferred_mode_raw = strtolower(trim((string) ($options['preferred_mode'] ?? '')));
    if ($preferred_mode_raw === 'self_check') {
        $preferred_mode_raw = 'self-check';
    }
    $preferred_mode = in_array($preferred_mode_raw, ll_tools_progress_modes(), true) ? $preferred_mode_raw : '';
    if ($preferred_mode !== '') {
        $enabled_modes = array_values(array_unique(array_merge([$preferred_mode], $enabled_modes)));
    }
    $persistent_excluded_signatures = [];
    if (isset($options['exclude_signatures']) && is_array($options['exclude_signatures'])) {
        $persistent_excluded_signatures = $options['exclude_signatures'];
    } elseif (isset($options['exclude_queue_ids']) && is_array($options['exclude_queue_ids'])) {
        $persistent_excluded_signatures = $options['exclude_queue_ids'];
    }
    $persistent_excluded_signatures = ll_tools_normalize_recommendation_signature_list($persistent_excluded_signatures, 64);
    $scoped_category_ids = ll_tools_user_progress_category_ids_in_scope((array) $categories_payload, (array) $category_ids, $goals);
    $scoped_category_ids = array_values(array_filter(array_map('intval', $scoped_category_ids), function ($id) {
        return $id > 0;
    }));
    if (count($scoped_category_ids) > 1 && function_exists('ll_tools_wordset_sort_category_ids')) {
        $scoped_category_ids = ll_tools_wordset_sort_category_ids($scoped_category_ids, $wordset_id, [
            'categories_payload' => (array) $categories_payload,
        ]);
    }
    $scoped_category_lookup = array_fill_keys($scoped_category_ids, true);

    $queue = [];
    $seen_queue_ids = [];
    $seen_scope_category_ids = [];
    $deferred_by_conflict = [1 => [], 2 => []];
    $add_activity = static function ($activity, int $max_conflict_level = 0) use (&$queue, &$seen_queue_ids, &$seen_scope_category_ids, &$deferred_by_conflict, $scoped_category_lookup): bool {
        if (!is_array($activity)) {
            return false;
        }
        $queue_id = (string) ($activity['queue_id'] ?? '');
        if ($queue_id === '' || !empty($seen_queue_ids[$queue_id])) {
            return false;
        }
        $max_conflict_level = max(0, min(2, (int) $max_conflict_level));

        if (!empty($queue)) {
            $previous = $queue[count($queue) - 1];
            if (is_array($previous)) {
                $conflict_level = ll_tools_recommendation_consecutive_conflict_level($previous, $activity);
                if ($conflict_level > $max_conflict_level) {
                    if ($conflict_level >= 1 && $conflict_level <= 2) {
                        $deferred_by_conflict[$conflict_level][$queue_id] = $activity;
                    }
                    return false;
                }
            }
        }

        foreach ((array) ($activity['category_ids'] ?? []) as $cid_raw) {
            $cid = (int) $cid_raw;
            if ($cid > 0 && !empty($scoped_category_lookup[$cid])) {
                $seen_scope_category_ids[$cid] = true;
            }
        }
        unset($deferred_by_conflict[1][$queue_id], $deferred_by_conflict[2][$queue_id]);
        $seen_queue_ids[$queue_id] = true;
        $queue[] = $activity;
        return true;
    };

    $build_options = static function (string $mode = '') use (&$seen_queue_ids, &$seen_scope_category_ids, &$queue, $scoped_category_ids, $persistent_excluded_signatures): array {
        $exclude_queue_ids = array_values(array_unique(array_merge($persistent_excluded_signatures, array_keys($seen_queue_ids))));
        $opts = [
            'exclude_queue_ids' => $exclude_queue_ids,
        ];
        if ($mode !== '') {
            $opts['preferred_mode'] = $mode;
        }
        $allow_same_category_focus_repeat = false;
        $preserve_single_logical_frontier_focus = false;
        if (!empty($queue)) {
            $last_activity = $queue[count($queue) - 1];
            if (is_array($last_activity) && isset($last_activity['details']) && is_array($last_activity['details'])) {
                $last_lane = sanitize_key((string) ($last_activity['details']['logical_lane'] ?? ''));
                if ($last_lane === 'newexpanded') {
                    $last_lane = 'new';
                }
                if (in_array($last_lane, ['new', 'review'], true)) {
                    $opts['logical_previous_lane'] = $last_lane;
                }
                $allow_same_category_focus_repeat = !empty($last_activity['details']['allow_consecutive_same_category']);
                $logical_mode = sanitize_key((string) ($last_activity['details']['logical_ordering_mode'] ?? ''));
                $logical_frontier_size = isset($last_activity['details']['logical_frontier_size'])
                    ? max(0, (int) $last_activity['details']['logical_frontier_size'])
                    : 0;
                $preserve_single_logical_frontier_focus = ($logical_mode !== '' && $logical_frontier_size === 1);
            }
        }
        $scope_total = count($scoped_category_ids);
        $seen_total = count($seen_scope_category_ids);
        if (!$allow_same_category_focus_repeat && !$preserve_single_logical_frontier_focus && $scope_total > 1 && $seen_total > 0 && $seen_total < $scope_total) {
            $opts['exclude_category_ids'] = array_keys($seen_scope_category_ids);
        }
        return $opts;
    };

    $seed_options = [];
    if ($preferred_mode !== '') {
        $seed_options['preferred_mode'] = $preferred_mode;
    }
    if (!empty($persistent_excluded_signatures)) {
        $seed_options['exclude_queue_ids'] = $persistent_excluded_signatures;
    }
    $wpdb->last_error = '';
    $last_saved_recommendation = ll_tools_get_user_last_recommendation_activity($uid, $wordset_id);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    if (is_array($last_saved_recommendation) && isset($last_saved_recommendation['details']) && is_array($last_saved_recommendation['details'])) {
        $seed_last_lane = sanitize_key((string) ($last_saved_recommendation['details']['logical_lane'] ?? ''));
        if ($seed_last_lane === 'newexpanded') {
            $seed_last_lane = 'new';
        }
        if (in_array($seed_last_lane, ['new', 'review'], true)) {
            $seed_options['logical_previous_lane'] = $seed_last_lane;
        }
    }
    $build_complete = true;
    $seed = ll_tools_build_next_activity_recommendation(
        $uid,
        $wordset_id,
        $category_ids,
        $categories_payload,
        $seed_options,
        $build_complete
    );
    $complete = $complete && $build_complete;
    $add_activity($seed);

    $max_passes = 3;
    for ($pass = 0; $pass < $max_passes && $complete && count($queue) < $max_items; $pass++) {
        foreach ($enabled_modes as $mode) {
            if (!$complete || count($queue) >= $max_items) {
                break;
            }
            $build_complete = true;
            $activity = ll_tools_build_next_activity_recommendation(
                $uid,
                $wordset_id,
                $category_ids,
                $categories_payload,
                $build_options($mode),
                $build_complete
            );
            $complete = $complete && $build_complete;
            $add_activity($activity);
        }
    }

    if ($complete && count($queue) < $max_items && count($scoped_category_ids) > 1) {
        foreach ($enabled_modes as $mode) {
            if (!$complete || count($queue) >= $max_items) {
                break;
            }
            foreach ($scoped_category_ids as $cid) {
                if (!$complete || count($queue) >= $max_items) {
                    break;
                }
                $activity_options = [
                    'preferred_mode' => $mode,
                    'exclude_queue_ids' => array_values(array_unique(array_merge($persistent_excluded_signatures, array_keys($seen_queue_ids)))),
                    'logical_previous_lane' => (function () use (&$queue) {
                        if (empty($queue)) {
                            return '';
                        }
                        $last = $queue[count($queue) - 1];
                        if (!is_array($last) || !isset($last['details']) || !is_array($last['details'])) {
                            return '';
                        }
                        $lane = sanitize_key((string) ($last['details']['logical_lane'] ?? ''));
                        return ($lane === 'newexpanded') ? 'new' : $lane;
                    })(),
                ];
                $build_complete = true;
                $activity = ll_tools_build_next_activity_recommendation(
                    $uid,
                    $wordset_id,
                    [$cid],
                    $categories_payload,
                    $activity_options,
                    $build_complete
                );
                $complete = $complete && $build_complete;
                $add_activity($activity);
            }
        }
    }

    if ($complete && count($queue) < $max_items) {
        $build_complete = true;
        $fallback = ll_tools_build_next_activity_recommendation(
            $uid,
            $wordset_id,
            $category_ids,
            $categories_payload,
            $build_options(),
            $build_complete
        );
        $complete = $complete && $build_complete;
        $add_activity($fallback);
    }

    if ($complete && count($queue) < $max_items && !empty($deferred_by_conflict[1])) {
        foreach (array_values((array) $deferred_by_conflict[1]) as $activity) {
            if (count($queue) >= $max_items) {
                break;
            }
            $add_activity($activity, 1);
        }
    }

    if ($complete && count($queue) < $max_items && !empty($deferred_by_conflict[2])) {
        foreach (array_values((array) $deferred_by_conflict[2]) as $activity) {
            if (count($queue) >= $max_items) {
                break;
            }
            $add_activity($activity, 2);
        }
    }

    if ($complete && count($queue) < $max_items) {
        $build_complete = true;
        $fallback_relaxed = ll_tools_build_next_activity_recommendation($uid, $wordset_id, $category_ids, $categories_payload, [
            'exclude_queue_ids' => array_values(array_unique(array_merge($persistent_excluded_signatures, array_keys($seen_queue_ids)))),
        ], $build_complete);
        $complete = $complete && $build_complete;
        $add_activity($fallback_relaxed, 2);
    }

    if (!$complete) {
        return [];
    }

    return ll_tools_normalize_recommendation_queue($queue, $max_items);
}

function ll_tools_refresh_user_recommendation_queue(
    $user_id = 0,
    $wordset_id = 0,
    $category_ids = [],
    $categories_payload = [],
    int $limit = 8,
    array $options = [],
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $uid = (int) ($user_id ?: get_current_user_id());
    $wordset_id = (int) $wordset_id;
    if ($uid <= 0 || $wordset_id <= 0) {
        return [];
    }
    $wpdb->last_error = '';
    $dismissed_signatures = ll_tools_get_user_recommendation_dismissed_signatures($uid, $wordset_id);
    $deferred_signatures = function_exists('ll_tools_get_user_active_recommendation_deferred_signatures')
        ? ll_tools_get_user_active_recommendation_deferred_signatures($uid, $wordset_id)
        : [];
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $queue_options = $options;
    if (!empty($dismissed_signatures) || !empty($deferred_signatures)) {
        $existing_excluded = [];
        if (isset($queue_options['exclude_signatures']) && is_array($queue_options['exclude_signatures'])) {
            $existing_excluded = $queue_options['exclude_signatures'];
        } elseif (isset($queue_options['exclude_queue_ids']) && is_array($queue_options['exclude_queue_ids'])) {
            $existing_excluded = $queue_options['exclude_queue_ids'];
        }
        $queue_options['exclude_signatures'] = array_values(array_unique(array_merge(
            ll_tools_normalize_recommendation_signature_list($existing_excluded, 64),
            $dismissed_signatures,
            ll_tools_normalize_recommendation_signature_list($deferred_signatures, 128)
        )));
    }

    $build_complete = true;
    $queue = ll_tools_build_activity_recommendation_queue(
        $uid,
        $wordset_id,
        $category_ids,
        $categories_payload,
        $limit,
        $queue_options,
        $build_complete
    );
    if (!$build_complete) {
        $complete = false;
        return ll_tools_get_user_recommendation_queue($uid, $wordset_id);
    }
    $clear_dismissed_signatures = false;
    if (empty($queue) && !empty($dismissed_signatures)) {
        $queue_options = $options;
        if (!empty($deferred_signatures)) {
            $existing_excluded = [];
            if (isset($queue_options['exclude_signatures']) && is_array($queue_options['exclude_signatures'])) {
                $existing_excluded = $queue_options['exclude_signatures'];
            } elseif (isset($queue_options['exclude_queue_ids']) && is_array($queue_options['exclude_queue_ids'])) {
                $existing_excluded = $queue_options['exclude_queue_ids'];
            }
            $queue_options['exclude_signatures'] = array_values(array_unique(array_merge(
                ll_tools_normalize_recommendation_signature_list($existing_excluded, 64),
                ll_tools_normalize_recommendation_signature_list($deferred_signatures, 128)
            )));
        }
        $build_complete = true;
        $queue = ll_tools_build_activity_recommendation_queue(
            $uid,
            $wordset_id,
            $category_ids,
            $categories_payload,
            $limit,
            $queue_options,
            $build_complete
        );
        if (!$build_complete) {
            $complete = false;
            return ll_tools_get_user_recommendation_queue($uid, $wordset_id);
        }
        $clear_dismissed_signatures = true;
    }
    $wpdb->last_error = '';
    $last_recommendation = ll_tools_get_user_last_recommendation_activity($uid, $wordset_id);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $preferred_mode = strtolower(trim((string) ($options['preferred_mode'] ?? '')));
    if ($preferred_mode === 'self_check') {
        $preferred_mode = 'self-check';
    }
    if (!in_array($preferred_mode, ll_tools_progress_modes(), true)) {
        $preferred_mode = '';
    }
    if ($last_recommendation && !empty($queue)) {
        $queue = ll_tools_recommendation_queue_promote_non_overlapping_head($queue, $last_recommendation, $preferred_mode);
        $head = ll_tools_recommendation_queue_pick_next($queue, $preferred_mode);
        $head_conflict = (is_array($head))
            ? ll_tools_recommendation_consecutive_conflict_level($last_recommendation, $head)
            : 0;
        if ($head_conflict > 0) {
            $exclude_category_ids = ll_tools_recommendation_activity_category_ids($last_recommendation);
            if (!empty($exclude_category_ids)) {
                $exclude_queue_ids = [];
                foreach ((array) $queue as $activity) {
                    if (!is_array($activity)) {
                        continue;
                    }
                    $queue_id = sanitize_key((string) ($activity['queue_id'] ?? ''));
                    if ($queue_id !== '') {
                        $exclude_queue_ids[] = $queue_id;
                    }
                }
                $extra_options = $queue_options;
                $extra_excluded = [];
                if (isset($extra_options['exclude_signatures']) && is_array($extra_options['exclude_signatures'])) {
                    $extra_excluded = ll_tools_normalize_recommendation_signature_list($extra_options['exclude_signatures'], 64);
                } elseif (isset($extra_options['exclude_queue_ids']) && is_array($extra_options['exclude_queue_ids'])) {
                    $extra_excluded = ll_tools_normalize_recommendation_signature_list($extra_options['exclude_queue_ids'], 64);
                }
                $extra_options['exclude_queue_ids'] = array_values(array_unique(array_merge($exclude_queue_ids, $extra_excluded)));
                $extra_options['exclude_category_ids'] = $exclude_category_ids;
                $alternative_complete = true;
                $alternative = ll_tools_build_next_activity_recommendation(
                    $uid,
                    $wordset_id,
                    $category_ids,
                    $categories_payload,
                    $extra_options,
                    $alternative_complete
                );
                if (!$alternative_complete) {
                    $complete = false;
                    return ll_tools_get_user_recommendation_queue($uid, $wordset_id);
                }
                if (is_array($alternative) && ll_tools_recommendation_consecutive_conflict_level($last_recommendation, $alternative) === 0) {
                    array_unshift($queue, $alternative);
                    $queue = ll_tools_normalize_recommendation_queue($queue, $limit);
                }
            }
        }
    }
    $queue = ll_tools_recommendation_queue_ensure_length($queue, $limit);
    if ($clear_dismissed_signatures) {
        ll_tools_save_user_recommendation_dismissed_signatures([], $uid, $wordset_id);
    }
    return ll_tools_save_user_recommendation_queue($queue, $uid, $wordset_id);
}

function ll_tools_recommendation_queue_pick_next(array $queue, string $preferred_mode = ''): ?array {
    $preferred_mode = strtolower(trim($preferred_mode));
    if ($preferred_mode === 'self_check') {
        $preferred_mode = 'self-check';
    }
    if (!in_array($preferred_mode, ll_tools_progress_modes(), true)) {
        $preferred_mode = '';
    }
    if ($preferred_mode !== '') {
        foreach ($queue as $activity) {
            if (!is_array($activity)) {
                continue;
            }
            if ((string) ($activity['mode'] ?? '') === $preferred_mode) {
                return $activity;
            }
        }
    }
    foreach ($queue as $activity) {
        if (is_array($activity)) {
            return $activity;
        }
    }
    return null;
}
