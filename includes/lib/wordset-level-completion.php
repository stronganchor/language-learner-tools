<?php
if (!defined('ABSPATH')) { exit; }

/** Verified mastery snapshots are separate from the browser's celebration receipts. */
function ll_tools_wordset_level_completion_cache_key(): string {
    global $wpdb;
    return $wpdb->get_blog_prefix() . 'll_tools_level_completion_cache';
}

function ll_tools_wordset_level_completion_cache(int $user_id): ?array {
    global $wpdb;
    if ($user_id <= 0) { return null; }
    $wpdb->last_error = '';
    $cache = get_user_meta($user_id, ll_tools_wordset_level_completion_cache_key(), true);
    if ($wpdb->last_error !== '') { return null; }
    return $cache === '' ? [] : (is_array($cache) ? $cache : null);
}

/** A deliberate progress reset can delete words shared by multiple courses. */
function ll_tools_wordset_level_reset_completion_cache(int $user_id): void {
    delete_user_meta($user_id, ll_tools_wordset_level_completion_cache_key());
}

/** Fingerprint the revisions of exactly the categories used for each level. */
function ll_tools_wordset_level_completion_revisions(int $user_id, array $scope, array $category_keys): array {
    $profile = ll_tools_child_profile_content_signature($user_id);
    $revisions = [];
    foreach ($scope as $level => $rows) {
        $keys = [];
        foreach ($rows as $row) {
            if (isset($row['is_public']) && !$row['is_public']) { continue; }
            $id = (int) ($row['id'] ?? 0);
            if (!isset($category_keys[$id])) { continue 2; }
            $keys[$id] = $category_keys[$id];
        }
        if (!$keys) { continue; }
        ksort($keys, SORT_NUMERIC);
        $revisions[$level] = hash('sha256', serialize([$profile, $keys]));
    }
    return $revisions;
}

function ll_tools_wordset_level_completion_members_hash(array $available): string {
    $ids = array_keys($available);
    sort($ids, SORT_NUMERIC);
    return hash('sha256', implode(',', $ids));
}

/** Paint known completions without rebuilding vocabulary or loading learner progress. */
function ll_tools_wordset_level_saved_completions(int $user_id, int $wordset_id, array $scope): array {
    $cache = ll_tools_wordset_level_completion_cache($user_id);
    $saved = $cache[$wordset_id] ?? [];
    if (!is_array($saved) || !$saved) { return []; }
    $scope = ll_tools_wordset_level_visible_study_scope(array_intersect_key($scope, $saved), $user_id, $complete);
    if (!$complete) { return []; }
    $scope = array_map(static fn(array $rows): array => array_filter($rows, static function (array $row): bool {
        return (int) ($row['id'] ?? 0) > 0 && ($row['is_public'] ?? true);
    }), $scope);

    $category_ids = [];
    foreach ($scope as $rows) {
        foreach ($rows as $row) { $category_ids[(int) $row['id']] = (int) $row['id']; }
    }
    $category_keys = [];
    foreach (array_chunk($category_ids, 100) as $chunk) {
        $keys = ll_tools_wordset_level_prime_member_keys($wordset_id, $chunk);
        if (is_wp_error($keys)) { return []; }
        $category_keys += $keys;
    }
    $completed = [];
    $verify = [];
    $verify_keys = [];
    foreach (ll_tools_wordset_level_completion_revisions($user_id, $scope, $category_keys) as $level => $revision) {
        if (($saved[$level]['revision'] ?? '') === $revision) {
            $completed[$level] = true;
        } elseif (!empty($saved[$level]['members'])) {
            $keys = array_intersect_key($category_keys, array_flip(array_column($scope[$level], 'id')));
            if (count($verify_keys + $keys) > 100) { continue; }
            $verify_keys += $keys;
            $verify[$level] = $keys;
        }
    }
    if (!$verify_keys || (!wp_using_ext_object_cache() && !function_exists('wp_prime_option_caches'))) {
        return $completed;
    }
    $object_cache = ll_tools_wordset_level_prime_member_transients($verify_keys);
    if (is_wp_error($object_cache)) { return $completed; }
    $cold_budget = 0;
    $members = [];
    foreach ($verify_keys as $id => $key) {
        $items = ll_tools_wordset_level_members($wordset_id, $id, $cold_budget, $key, $object_cache);
        if (is_array($items)) { $members[$id] = $items; }
    }
    $child_profile = ll_tools_child_profile_age_range($user_id) !== '';
    foreach ($verify as $level => $keys) {
        if (array_diff_key($keys, $members)) { continue; }
        $available = [];
        foreach ($keys as $id => $_) { $available += $members[$id]; }
        if ($child_profile) {
            $allowed = ll_tools_child_profile_filter_word_ids(array_keys($available), $user_id, $complete);
            if (!$complete) { continue; }
            $available = array_intersect_key($available, array_fill_keys($allowed, true));
        }
        if ($available && ll_tools_wordset_level_completion_members_hash($available) === $saved[$level]['members']) {
            $completed[$level] = true;
        }
    }
    return $completed;
}

/** Merge updates from a summary whose progress was read under the learner's write lock. */
function ll_tools_wordset_level_save_completions(int $user_id, int $wordset_id, array $cache, array $updates): void {
    $saved = (array) ($cache[$wordset_id] ?? []);
    foreach ($updates as $level => $record) {
        if ($record === null) {
            unset($saved[$level]);
        } else {
            $saved[$level] = $record;
        }
    }
    if ($saved) {
        $cache[$wordset_id] = $saved;
    } else {
        unset($cache[$wordset_id]);
    }
    update_user_meta($user_id, ll_tools_wordset_level_completion_cache_key(), $cache);
}
