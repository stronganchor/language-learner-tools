<?php
if (!defined('ABSPATH')) { exit; }

const LL_TOOLS_LEVEL_DAILY_LEARN_LIMIT = 12;

/** Introductions and listening passages can have a real target without creating a word progress row. */
function ll_tools_wordset_level_previously_introduced(int $uid, int $ws, array $ids) {
    global $wpdb;
    $table = ll_tools_user_progress_table_names()['events'];
    $slots = implode(',', array_fill(0, count($ids), '%d'));
    $seen = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT word_id FROM {$table}
        WHERE user_id = %d AND wordset_id = %d AND word_id IN ($slots)
          AND event_type = 'category_study' AND mode IN ('learning','listening')", $uid, $ws, ...$ids));
    return $wpdb->last_error === '' ? array_fill_keys($seen, true) : ll_tools_wordset_level_progress_error();
}

/** Learn credit can come from any authorized lesson, including unlevelled lessons on Progress. */
function ll_tools_wordset_level_daily_learning_credit(int $uid, int $ws, DateTimeImmutable $midnight, array $events, array $scope) {
    global $wpdb;
    $credit = array_diff_key($events['learn'] ?? [], $events['non_learn_first'] ?? []);
    if (!$credit) { return []; }

    $tables = ll_tools_user_progress_table_names();
    $start = gmdate('Y-m-d H:i:s', $midnight->getTimestamp());
    foreach (array_chunk(array_keys($credit), 64) as $ids) {
        $slots = implode(',', array_fill(0, count($ids), '%d'));
        $wpdb->last_error = '';
        // A durable progress row still identifies older study after its event has expired.
        $prior = $wpdb->get_col($wpdb->prepare(
            "SELECT word_id FROM {$tables['words']}
             WHERE user_id = %d AND first_seen_at < %s AND word_id IN ($slots)
               AND (total_coverage > 0 OR correct_clean > 0 OR correct_after_retry > 0 OR incorrect > 0)
             UNION
             SELECT word_id FROM {$tables['events']}
             WHERE user_id = %d AND wordset_id = %d AND created_at < %s AND word_id IN ($slots)
               AND (event_type IN ('word_exposure', 'word_outcome')
                 OR (event_type = 'category_study' AND mode IN ('learning', 'listening')))",
            $uid, $start, ...$ids, ...[$uid, $ws, $start], ...$ids
        ));
        if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
        $credit = array_diff_key($credit, array_fill_keys($prior, true));
    }
    if (!$credit) { return []; }

    $assigned = $allowed = [];
    foreach ($scope['levels'] ?? [] as $categories) {
        foreach ($categories as $cid => $category) {
            $matches = array_intersect_key($credit, $scope['members'][$cid] ?? []);
            $assigned += $matches;
            if (!isset($scope['placement'][$cid]) && ll_tools_wordset_level_category_supports_quiz($category, 'learning')) {
                $allowed += $matches;
            }
        }
    }
    $unassigned = array_diff_key($credit, $assigned);
    foreach (array_chunk(array_keys($unassigned), 64) as $ids) {
        $wpdb->last_error = '';
        $posts = get_posts([
            'post_type' => 'words', 'post_status' => 'publish', 'has_password' => false,
            'post__in' => $ids, 'posts_per_page' => count($ids), 'no_found_rows' => true,
            'tax_query' => [
                ['taxonomy' => 'wordset', 'field' => 'term_id', 'terms' => [$ws], 'include_children' => false],
                ['taxonomy' => 'word-category', 'operator' => 'EXISTS'],
            ],
        ]);
        if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
        foreach (ll_tools_filter_viewable_vocab_posts($posts, $uid, $complete) as $post) {
            $allowed[$post->ID] = $unassigned[$post->ID];
        }
        if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    }
    return $allowed;
}

/** Select course-ordered new targets, or reauthorize the saved unfinished IDs when a roster is supplied. */
function ll_tools_wordset_level_daily_learning_pool(int $uid, int $ws, array $scope, array $progress, array $studied, ?array $frozen,
    int $limit = LL_TOOLS_LEVEL_DAILY_LEARN_LIMIT) {
    $pool = ['words' => [], 'meta' => []];
    if (!$scope || $frozen === [] || $limit <= 0) { return $pool; }
    $levels = $scope['levels'];
    ksort($levels, SORT_NUMERIC);
    if ($frozen !== null) { $limit = min($limit, count($frozen)); }
    foreach ($levels as $categories) {
        foreach ($categories as $cid => $category) {
            if (isset($scope['placement'][$cid]) || !ll_tools_wordset_level_category_supports_quiz($category, 'learning')) { continue; }
            $members = $scope['members'][$cid] ?? [];
            // Intersect the small roster first on subsequent reads, including when a shared word changes owner.
            $candidates = $frozen === null
                ? array_filter(array_diff_key($members, $studied), static fn($id) => !ll_tools_user_progress_word_is_studied($progress[$id] ?? []), ARRAY_FILTER_USE_KEY)
                : array_intersect_key($frozen, $members);
            $candidates = array_diff_key($candidates, $pool['words']);
            if (!$candidates) { continue; }
            if (!empty($scope['launch'])) {
                // Summary needs only the signed mode flags. Only an actual launch needs presentation metadata.
                $meta = ll_tools_user_progress_selection_category_payload_map([$cid], $ws, $complete);
                if (!$complete) { return ll_tools_wordset_level_progress_error(); }
                if (!isset($meta[$cid]) || !ll_tools_category_meta_supports_progress_mode('learning', $meta[$cid])) { continue; }
                $pool['meta'][$cid] = $meta[$cid];
            }
            foreach (array_chunk($candidates, 64, true) as $batch) {
                // Only newly selected targets need this history read. Frozen IDs were checked when selected.
                $introduced = $frozen === null ? ll_tools_wordset_level_previously_introduced($uid, $ws, array_keys($batch)) : [];
                if (is_wp_error($introduced)) { return $introduced; }
                $needed = $limit - count($pool['words']);
                $ids = array_keys(array_slice(array_diff_key($batch, $introduced), 0, $needed, true));
                $pool['words'] += array_fill_keys($ids, (int) $cid);
                if (count($pool['words']) === $limit) { return $pool; }
            }
        }
    }
    return $pool;
}

/** Summaries reuse the catalog projection. Actual launches also get exact, compatible chunks. */
function ll_tools_wordset_level_daily_learning_activity(array $owners, array $meta) {
    $activity = ll_tools_wordset_level_activity('learning', array_values($owners), array_keys($owners));
    $activity['word_category_ids'] = $owners;
    if (!$meta) { return $activity; }
    $by_category = [];
    foreach ($owners as $id => $cid) { $by_category[$cid][] = $id; }
    $limit = LL_TOOLS_LEVEL_DAILY_LEARN_LIMIT;
    $chunks = ll_tools_build_user_study_learning_selection_launch_chunks($by_category, $by_category, $meta, $limit, 8, $limit, [], 1);
    if (is_wp_error($chunks) || !$chunks) { return ll_tools_wordset_level_progress_error(); }
    $count = count($owners);
    $activity['bounded'] = $chunks[0] + ['mode' => 'learning', 'chunks' => $chunks, 'chunk_count' => count($chunks),
        'matched_count' => $count, 'planned_count' => $count, 'expanded_count' => 0, 'minimum_words' => 1,
        'maximum_words' => $limit, 'preferred_maximum_words' => $limit, 'criteria' => '', 'truncated' => false];
    return $activity;
}
