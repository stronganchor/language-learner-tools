<?php
if (!defined('ABSPATH')) { exit; }

/** A learner's status belongs to a word, including words shared by several wordsets. */
function ll_tools_wordset_games_progress_scope(int $wordset_id, int $user_id, ?bool &$complete = null, string $game_slug = ''): array {
    global $wpdb;

    $complete = true;
    $scope = ['has_progress' => false, 'starter_category_id' => 0];
    if ($wordset_id <= 0) { return $scope; }
    if ($user_id > 0) {
        $tables = ll_tools_user_progress_table_names();
        // Match ll_tools_user_progress_word_is_studied(). An empty or star-only row is not study.
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$tables['words']} progress
             JOIN {$wpdb->posts} word ON word.ID = progress.word_id
             JOIN {$wpdb->term_relationships} rel ON rel.object_id = word.ID
             JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = rel.term_taxonomy_id
             WHERE progress.user_id = %d AND tt.taxonomy = 'wordset' AND tt.term_id = %d
               AND word.post_type = 'words' AND word.post_status = 'publish'
               AND (progress.total_coverage > 0 OR progress.correct_clean > 0
                    OR progress.correct_after_retry > 0 OR progress.incorrect > 0)
             LIMIT 1",
            $user_id, $wordset_id
        ));
        $complete = $wpdb->last_error === '';
        // A failed progress read must not switch a returning learner into the beginner pool.
        if ($found !== null || !$complete) {
            $scope['has_progress'] = true;
            return $scope;
        }
    }

    $scope['starter_category_id'] = ll_tools_wordset_games_starter_category_id($wordset_id, $complete, $game_slug, $user_id);
    return $scope;
}

/** Resolve the lesson within the wordset, including isolated copies with wordset-specific slugs. */
function ll_tools_wordset_games_starter_category_id(int $wordset_id, ?bool &$complete = null, string $game_slug = '', int $uid = 0): int {
    $complete = true;
    if ($wordset_id <= 0) { return 0; }
    // A course may choose a specific owned lesson without matching translated names.
    // The game pools still enforce visibility, exclusions and each game's media rules.
    global $wpdb;
    $wpdb->last_error = '';
    $configured = get_term_meta($wordset_id, 'll_tools_games_starter_category_id', true);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return 0;
    }
    if ($configured !== '') {
        $id = filter_var($configured, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id || ll_tools_get_category_wordset_owner_id($id, $complete) !== $wordset_id || !$complete) {
            return 0;
        }
        $members = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, $id, 1, 0, $complete);
        return $complete && $members ? $id : 0;
    }

    if (in_array($game_slug, ['bubble-pop', 'space-shooter'], true)) {
        $automatic = ll_tools_wordset_games_auto_starter($wordset_id, $uid, $game_slug, $complete);
        if (!$complete || $automatic || ll_tools_wordset_auto_picture_games($wordset_id)) { return $automatic; }
    }

    $name = (string) apply_filters('ll_tools_wordset_games_starter_lesson_name', 'Hayvanlar 1', $wordset_id);
    if ($name === '') { return 0; }
    $candidates = get_terms(['taxonomy' => 'word-category', 'name' => $name, 'hide_empty' => false, 'fields' => 'ids']);
    if (is_wp_error($candidates)) {
        $complete = false;
        return 0;
    }
    foreach ($candidates as $id) {
        $word_ids = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, (int) $id, 1, 0, $category_complete);
        $complete = $complete && $category_complete;
        if ($word_ids) {
            return (int) $id;
        }
    }
    return 0;
}

/**
 * Read the learner's current targets without generating or updating a daily board.
 * Never use these IDs to grant access. Every game intersects them with its own
 * eligible candidates before capping media hydration. Pass null for a paged
 * deck that discovers eligible lessons only after looking up the goal IDs.
 */
function ll_tools_wordset_games_priorities(int $ws, int $uid, ?array $categories, bool $check_answers = true, bool $include_hard = false): array {
    if ($uid <= 0 || $ws <= 0 || $categories === []) { return []; }
    $now = time();
    $board = ll_tools_wordset_level_daily_has_board($uid, $ws, $now)
        ? get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true)['goals'][$ws]['items'] : null;
    $study = $check_answers ? ll_tools_wordset_level_daily_study($uid, $ws, ll_tools_wordset_level_day_start($now)) : [];
    if (is_wp_error($study)) { $study = []; }
    $answers = ll_tools_wordset_level_daily_vocabulary_credit($study['outcomes'] ?? [], $study['gender_outcomes'] ?? []);
    $review = ll_tools_wordset_level_daily_vocabulary_credit($study['review_outcomes'] ?? [], $study['gender_outcomes'] ?? []);
    $goals = [];
    $stars = array_fill_keys(ll_tools_get_user_study_starred_word_ids($uid), true);
    $reasons = ll_tools_wordset_level_daily_reasons(ll_tools_is_young_child_profile($uid), ll_tools_is_middle_child_profile($uid));
    $hard = $include_hard && in_array('hard', $reasons, true);
    $targets = ['starred', 'due', 'working'];
    if ($hard) { $targets[] = 'hard'; }
    foreach (array_intersect($reasons, $targets) as $reason) {
        $item = $board[$reason] ?? [];
        $credit = $reason === 'starred' ? $review : $answers;
        $remaining = [];
        $done = 0;
        foreach (($item['ids'] ?? []) as $id) {
            if (($credit[$id] ?? 0) > ($item['after_id'] ?? 0)) {
                ++$done;
            } elseif ($reason !== 'starred' || isset($stars[$id])) {
                $remaining[] = $id;
            }
        }
        // Give unfinished goals first choice, then words that still earn extra credit.
        $open = max($done, $item['carried_done'] ?? 0) < ($item['target'] ?? 0);
        foreach ($remaining as $id) {
            $goals[$id] = ($goals[$id] ?? 0) + ($open ? 4 : 0) + ($reason === 'working' ? 1 : 2);
        }
    }
    $stars = array_diff_key($stars, $review);
    $live_due = $board === null && ll_tools_child_profile_allows_due_review($uid);
    $days = $categories === null ? null : [];
    if ($live_due && $categories) { $days = ll_tools_wordset_games_priority_days($ws, $uid, $categories); }
    return compact('ws', 'uid', 'now', 'goals', 'stars', 'answers', 'live_due', 'hard', 'days');
}

function ll_tools_wordset_games_priority_days(int $ws, int $uid, array $categories): array {
    // Direct visits can precede today's overview. Use the learner's review
    // intervals on the compact batches we already read, without loading a course.
    $days = [];
    if ($categories && get_user_meta($uid, LL_TOOLS_LEVEL_REVIEW_INTERVALS_META, true)) {
        $groups = ll_tools_wordset_curriculum_groups($ws, $categories);
        if (!is_wp_error($groups)) {
            $intervals = ll_tools_wordset_level_intervals($uid, $ws, array_keys($groups['levels']));
            if (!is_wp_error($intervals)) {
                foreach ($groups['levels'] as $level => $ids) {
                    $days += array_fill_keys($ids, $intervals[$level]);
                }
            }
        }
    }
    return $days;
}

/** Higher ranks win before each cap. Only an integer travels with an authorized card. */
function ll_tools_wordset_games_rank_batch(array $priorities, array $rows, array $categories_by_word): array {
    if (!$priorities) { return []; }
    $due = [];
    if ($priorities['live_due'] && $rows) {
        $days = $priorities['days'] ?? ll_tools_wordset_games_priority_days(
            $priorities['ws'], $priorities['uid'], array_unique(array_merge(...array_values($categories_by_word)))
        );
        $intervals = [];
        foreach ($categories_by_word as $id => $categories) {
            foreach ($categories as $cid) {
                $intervals[$id] = min($intervals[$id] ?? 365, $days[$cid] ?? 30);
            }
        }
        $rows = array_intersect_key($rows, $categories_by_word);
        ll_tools_context_review_mark_rows($priorities['uid'], $priorities['ws'], $rows, array_keys($rows),
            30, $priorities['now'], $complete, $intervals);
        $zone = wp_timezone();
        foreach ($rows as $id => $row) {
            if ($complete && ll_tools_user_progress_word_is_studied($row)
                && ll_tools_context_review_word_due($row, $intervals[$id] ?? 30, $priorities['now'], $zone)) {
                $due[$id] = true;
            }
        }
    }
    $ranks = [];
    foreach ($categories_by_word as $id => $_) {
        $goals = $priorities['goals'][$id] ?? 0;
        if ($goals) {
            $ranks[$id] = 2 + $goals;
        } elseif (!isset($priorities['answers'][$id])) {
            if (isset($priorities['stars'][$id]) || isset($due[$id])
                || (!empty($priorities['hard']) && ll_tools_user_progress_word_is_hard($rows[$id] ?? []))) {
                $ranks[$id] = 2;
            } elseif (ll_tools_user_progress_word_status($rows[$id] ?? []) === 'studied') {
                $ranks[$id] = 1;
            }
        }
    }
    return $ranks;
}
