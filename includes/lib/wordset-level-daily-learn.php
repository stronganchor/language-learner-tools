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

    $allowed = [];
    // Placement and lesson mode constrain recommendations, not credit already earned by studying.
    foreach ($scope['members'] ?? [] as $members) {
        $allowed += array_intersect_key($credit, $members);
    }
    $unassigned = array_diff_key($credit, $allowed);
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

/** Read only the existing authorized membership and progress projections. Prefer mastered peers. */
function ll_tools_wordset_level_daily_learning_peers(array $categories, array $members, array $progress,
    array $credited, array $excluded, int $limit): array {
    $known = $studied = [];
    foreach ($categories as $cid) {
        foreach ($members[$cid] ?? [] as $id => $_) {
            if (isset($excluded[$id]) || isset($known[$id]) || isset($studied[$id])) { continue; }
            $row = $progress[$id] ?? [];
            if (ll_tools_user_progress_word_is_mastered($row)) {
                $known[$id] = $cid;
                if (count($known) === $limit) { return $known; }
            } elseif (count($studied) < $limit && (isset($credited[$id]) || ll_tools_user_progress_word_is_studied($row))) {
                $studied[$id] = $cid;
            }
        }
    }
    return array_slice($known + $studied, 0, $limit, true);
}

/** The goal owns only new targets. A small presentation-compatible batch can also carry review questions. */
function ll_tools_wordset_level_daily_learning_activity(int $ws, array $owners, array $learning, array $scope, array $credited) {
    $meta = $learning['meta'] ?? [];
    $members = $scope['members'] ?? [];
    $progress = $learning['progress'] ?? [];
    $by_category = [];
    foreach ($owners as $id => $cid) { $by_category[$cid][] = $id; }
    // Most summaries need no presentation reads. Check compatibility only if a lone
    // target could be stranded without a second choice in its own lesson.
    if (!$meta) {
        $reserved = $owners;
        foreach ($by_category as $cid => $ids) {
            if (count($ids) !== 1) { continue; }
            $peer = ll_tools_wordset_level_daily_learning_peers([$cid], $members, $progress, $credited, $reserved, 1);
            if (!$peer) {
                if (count($owners) === 1) { return null; }
                $meta = ll_tools_user_progress_selection_category_payload_map(array_keys($by_category), $ws, $complete);
                if (!$complete || array_diff_key($by_category, $meta)) { return ll_tools_wordset_level_progress_error(); }
                break;
            }
            $reserved += $peer;
        }
        if (!$meta) {
            return ll_tools_wordset_level_activity('learning', array_values($owners), array_keys($owners)) + ['word_category_ids' => $owners];
        }
    }
    $limit = LL_TOOLS_LEVEL_DAILY_LEARN_LIMIT;
    $chunks = ll_tools_build_user_study_learning_selection_launch_chunks($by_category, $by_category, $meta, $limit, 8, $limit, [], 1);
    if (is_wp_error($chunks) || !$chunks) { return ll_tools_wordset_level_progress_error(); }
    // Reserve one alternate for singletons before spending shared peers on extra choices.
    $alternates = [];
    foreach ($chunks as $index => $chunk) {
        if (count($chunk['target_word_ids']) !== 1) { continue; }
        $alternates[$index] = ll_tools_wordset_level_daily_learning_peers($chunk['category_ids'],
            $members, $progress, $credited, $owners, count($chunks));
    }
    $peers = [];
    $slots = array_keys($alternates);
    $assigned = ll_tools_match_learning_filler_slots($slots, $alternates);
    foreach ($slots as $slot => $index) {
        $alternate = $assigned[$slot] ?? 0;
        if (!$alternate) {
            unset($owners[$chunks[$index]['target_word_ids'][0]], $chunks[$index]);
            continue;
        }
        $chunks[$index]['word_ids'][] = $alternate;
        $peers[$alternate] = $alternates[$index][$alternate];
    }
    if (!$chunks) { return null; }
    $chunks = array_values($chunks);
    foreach ($chunks as $index => $chunk) {
        $space = 4 - count($chunk['word_ids']);
        if ($space <= 0) { continue; }
        $extra = ll_tools_wordset_level_daily_learning_peers($chunk['category_ids'], $members,
            $progress, $credited, $owners + $peers, $space);
        $chunks[$index]['word_ids'] = array_merge($chunk['word_ids'], array_keys($extra));
        $peers += $extra;
    }
    $activity = ll_tools_wordset_level_activity('learning', array_values($owners), array_keys($owners + $peers));
    $activity['word_category_ids'] = $owners + $peers;
    $partial = array_intersect_key($learning['correct'] ?? [], $owners);
    if ($partial) { $activity['details']['daily_learn_correct'] = $partial; }
    $count = count($owners);
    $activity['bounded'] = $chunks[0] + ['mode' => 'learning', 'chunks' => $chunks, 'chunk_count' => count($chunks),
        'matched_count' => $count, 'planned_count' => $count + count($peers), 'expanded_count' => count($peers), 'minimum_words' => 2,
        'maximum_words' => $limit, 'preferred_maximum_words' => $limit, 'criteria' => '', 'truncated' => false];
    return $activity;
}
