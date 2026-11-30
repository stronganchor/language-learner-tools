<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/wordset-level-gender.php';

function ll_tools_wordset_level_daily_meta_key(): string {
    global $wpdb;
    return $wpdb->get_blog_prefix() . 'll_tools_level_daily_review';
}

function ll_tools_wordset_level_day_start(int $now): DateTimeImmutable {
    return (new DateTimeImmutable('@' . $now))->setTimezone(wp_timezone())->setTime(0, 0);
}

/** Actual targets studied today across modes, with separate credit for correct Practice and Gender answers. */
function ll_tools_wordset_level_daily_study(int $uid, int $wordset_id, DateTimeImmutable $midnight) {
    global $wpdb;
    $table = ll_tools_user_progress_table_names()['events'];
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT word_id, category_id, MAX(id) AS study_id,
                MAX(CASE WHEN event_type = 'word_outcome' AND mode = 'practice' AND is_correct = 1 THEN id END) AS outcome_id,
                MAX(CASE WHEN mode = 'gender' THEN id END) AS gender_study_id,
                MAX(CASE WHEN event_type = 'word_outcome' AND mode = 'practice' AND is_correct IN (0, 1)
                    AND LOCATE('\"game_slug\":', payload_json) > 0 THEN id END) AS game_id,
                MAX(CASE WHEN event_type = 'word_outcome' AND mode = 'gender' AND is_correct = 1 THEN id END) AS gender_outcome_id
         FROM {$table}
         WHERE user_id = %d AND wordset_id = %d AND created_at >= %s AND created_at < %s
           AND word_id > 0 AND (event_type IN ('word_exposure', 'word_outcome')
             OR (event_type = 'category_study' AND mode IN ('listening', 'learning')))
         GROUP BY word_id, category_id",
        $uid, $wordset_id, gmdate('Y-m-d H:i:s', $midnight->getTimestamp()),
        gmdate('Y-m-d H:i:s', $midnight->modify('+1 day')->getTimestamp())
    ), ARRAY_A);
    if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    $columns = ['studied' => 'study_id', 'outcomes' => 'outcome_id', 'gender_outcomes' => 'gender_outcome_id'];
    $study = array_fill_keys(array_keys($columns), []) + ['gender_categories' => [], 'game_categories' => []];
    foreach ($rows as $row) {
        $id = (int) $row['word_id'];
        foreach ($columns as $key => $column) {
            if ($row[$column]) { $study[$key][$id] = max($study[$key][$id] ?? 0, (int) $row[$column]); }
        }
        // A shared word is fresh only once course-wide; the activity happened in its actual lesson.
        $cid = (int) $row['category_id'];
        if ($cid && $row['gender_study_id']) { $study['gender_categories'][$cid] = true; }
        if ($cid && $row['game_id']) { $study['game_categories'][$cid] = true; }
    }
    return $study;
}

/** Only the daily CTA launch saves a batch. Its caller holds the learner's personal-data mutation lock. */
function ll_tools_wordset_level_daily_plan(int $uid, int $wordset_id, array $eligible, array $progress, array $starred,
    array $intervals, int $now, bool $start = false, ?array $outcomes = null, ?array $studied = null,
    ?callable $has_fresh_level_activity = null, array $gender = [], array $gender_outcomes = []) {
    global $wpdb;
    if ((!$eligible && !$gender) || $uid <= 0 || $wordset_id <= 0) { return ll_tools_wordset_level_global_plan($eligible, $progress, $starred); }
    $midnight = ll_tools_wordset_level_day_start($now);
    if ($outcomes === null || $studied === null) {
        $events = ll_tools_wordset_level_daily_study($uid, $wordset_id, $midnight);
        if (is_wp_error($events)) { return $events; }
        $outcomes = $outcomes ?? $events['outcomes'];
        $studied = $studied ?? $events['studied'];
        $gender_outcomes = $events['gender_outcomes'];
    }
    $wpdb->last_error = '';
    $meta_key = ll_tools_wordset_level_daily_meta_key();
    $saved = get_user_meta($uid, $meta_key, true);
    if ($wpdb->last_error !== '' || ($saved !== '' && !is_array($saved))) { return ll_tools_wordset_level_progress_error(); }
    $day = $midnight->format('Y-m-d');
    $today = ($saved['day'] ?? '') === $day ? ($saved['goals'] ?? []) : [];
    if (!is_array($today)) { return ll_tools_wordset_level_progress_error(); }
    ksort($intervals, SORT_NUMERIC);
    $policy = hash('sha256', wp_json_encode($intervals));
    $goal = $today[$wordset_id] ?? [];
    if (($goal['policy'] ?? '') !== $policy) { $goal = []; }
    if ($goal && (!isset($goal['after_id'], $goal['reason']) || !is_array($goal['word_ids'] ?? null))) {
        return ll_tools_wordset_level_progress_error();
    }
    $plan = ll_tools_wordset_level_global_plan($eligible, $progress, $starred, $goal, $outcomes, $resuming, $studied,
        $gender, $gender_outcomes, $wordset_id);
    // A Learn lesson can have fresh words outside all daily Practice cohorts.
    // Only a repeat-only plan needs this additional check on direct launch.
    if ($has_fresh_level_activity && $plan['activity']
        && !array_diff_key($plan['activity']['word_category_ids'], $studied + $outcomes)) {
        $fresh = $has_fresh_level_activity();
        if (is_wp_error($fresh)) { return $fresh; }
        if ($fresh) {
            unset($plan['focus']);
            return array_merge($plan, ['reason' => '', 'count' => 0, 'activity' => null]);
        }
    }
    // Keep the original IDs and watermark when resuming, so finishing credits the whole goal.
    if ($start && $plan['activity'] && !$resuming) {
        // The watermark allows another pass over the same word after all cohorts have been visited.
        $credit = $plan['reason'] === 'gender' ? $gender_outcomes : $outcomes;
        $batch = ['reason' => $plan['reason'], 'word_ids' => $plan['activity']['session_word_ids'],
            'after_id' => $credit ? (int) max($credit) : 0, 'policy' => $policy];
        if (isset($plan['focus'])) { $batch['focus'] = $plan['focus']; }
        if (isset($plan['completed'])) { $batch['completed'] = $plan['completed']; }
        if ($goal !== $batch) {
            $today[$wordset_id] = $batch;
            if (!ll_tools_user_progress_update_meta_verified($uid, $meta_key, ['day' => $day, 'goals' => $today])) {
                return ll_tools_wordset_level_progress_error();
            }
        }
    }
    return $plan;
}

/** Rotate fresh, exact daily activities and size overdue Practice using each word's shortest review interval. */
function ll_tools_wordset_level_global_plan(array $eligible, array $progress, array $starred, array $goal = [],
    array $outcomes = [], ?bool &$resuming = null, array $studied = [], array $gender = [], array $gender_outcomes = [], int $wordset_id = 0): array {
    $cohorts = array_fill_keys(['due', 'working', 'hard', 'starred', 'gender', 'least_recent'], []);
    $cohorts['gender'] = $gender;
    $interval_counts = [];
    foreach ($eligible as $wid => $word) {
        $row = $progress[$wid] ?? [];
        if (ll_tools_user_progress_word_is_studied($row)) {
            $days = $word['days'];
            $interval_counts[$days] = ($interval_counts[$days] ?? 0) + 1;
            $cohorts['least_recent'][$wid] = $word;
            if (!ll_tools_user_progress_word_is_mastered($row)) {
                $reason = ll_tools_user_progress_word_is_hard($row) ? 'hard' : 'working';
                $cohorts[$reason][$wid] = $word;
            }
        }
        if ($word['due']) { $cohorts['due'][$wid] = $word; }
        if (isset($starred[$wid])) { $cohorts['starred'][$wid] = $word; }
    }
    ll_tools_wordset_level_sort_candidates($cohorts['due']);
    $studied += $outcomes + $gender_outcomes;
    $fresh_cohorts = array_filter(array_map(static fn($pool) => array_diff_key($pool, $studied), $cohorts));
    $due = array_keys($cohorts['due']);
    $result = ['due' => count($due), 'due_word_ids' => $due, 'reason' => '', 'count' => 0, 'activity' => null];
    $reason = $goal['reason'] ?? '';
    $credit = $reason === 'gender' ? $gender_outcomes : $outcomes;
    $current_eligible = $reason === 'gender' ? $gender : $eligible;
    $selected = [];
    $goal_ids = $goal['word_ids'] ?? [];
    $answered = 0;
    foreach ($goal_ids as $wid) {
        if (($credit[$wid] ?? 0) > $goal['after_id']) {
            ++$answered;
            continue;
        }
        // An exposure or a wrong answer updates last_seen_at and may remove the word from the live due list.
        // Keep its place in this batch until the learner actually finishes the practice question.
        if (isset($current_eligible[$wid])
            && ($reason !== 'starred' || isset($starred[$wid]))
            && ($reason !== 'due' || empty($eligible[$wid]['review_in_context']))) {
            $selected[$wid] = $current_eligible[$wid];
        }
    }
    if ($selected) {
        $untouched = array_diff_key($selected, $studied);
        // Return to other unfinished slots when the learner has exhausted the fresh suggestions.
        if ($untouched || $fresh_cohorts) { $selected = $untouched; }
    }
    $resuming = (bool) $selected;
    if ($answered && $answered === count($goal_ids)) {
        $result['completed'] = ['reason' => $reason, 'count' => $answered];
        // The receipt describes the original round, even if the learner's answers changed mastery.
        if ($reason === 'least_recent' && ($goal['focus'] ?? '') === 'mastered') {
            $result['completed']['focus'] = 'mastered';
        }
    } elseif (isset($goal['completed'])) {
        $result['completed'] = $goal['completed'];
    }
    if (!$resuming) {
        $daily = 0.0;
        foreach ($interval_counts as $days => $count) { $daily += $count / $days; }
        $budget = max(12, (int) ceil(round($daily * 1.2, 8)));
        $order = array_keys($cohorts);
        $previous = array_search($reason, $order, true);
        if ($previous !== false) {
            $order = array_merge(array_slice($order, $previous + 1), array_slice($order, 0, $previous + 1));
        }
        $available = $fresh_cohorts ?: $cohorts;
        foreach ($order as $reason) {
            $pool = $available[$reason] ?? [];
            if (!$pool) { continue; }
            if ($reason === 'gender') { $selected = $pool; break; }
            if ($reason !== 'due') { ll_tools_wordset_level_sort_candidates($pool); }
            $selected = array_slice($pool, 0, $reason === 'due' ? $budget : 50, true);
            break;
        }
    }
    if ($selected) {
        $result['reason'] = $reason;
        $result['activity'] = $reason === 'gender' ? ll_tools_wordset_level_gender_activity($wordset_id, $selected)
            : ll_tools_wordset_level_exact_practice($selected);
        $result['count'] = count($result['activity']['session_word_ids']);
        if ($reason === 'least_recent') {
            // A rotating or resumed least-recent round can still include words in progress.
            $all_mastered = true;
            foreach ($selected as $wid => $_) {
                if (!ll_tools_user_progress_word_is_mastered($progress[$wid] ?? [])) { $all_mastered = false; break; }
            }
            if ($all_mastered) { $result['focus'] = 'mastered'; }
        }
    }
    return $result;
}
