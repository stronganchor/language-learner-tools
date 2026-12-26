<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/wordset-level-gender.php';
require_once __DIR__ . '/wordset-level-gender-grammar.php';
require_once __DIR__ . '/wordset-level-daily-learn.php';
require_once __DIR__ . '/wordset-level-daily-mastery.php';

const LL_TOOLS_LEVEL_DAILY_PRACTICE_LIMIT = 50;

function ll_tools_wordset_level_daily_meta_key(): string {
    global $wpdb;
    return $wpdb->get_blog_prefix() . 'll_tools_level_daily_review';
}

function ll_tools_wordset_level_day_start(int $now, int $days = 0): DateTimeImmutable {
    return ll_tools_review_site_day_start((new DateTimeImmutable('@' . $now))->setTimezone(wp_timezone()), $days);
}

/** Separate introductions, scored answers, and completed Self Check rounds from general study activity. */
function ll_tools_wordset_level_daily_study(int $uid, int $wordset_id, DateTimeImmutable $midnight) {
    global $wpdb;
    $table = ll_tools_user_progress_table_names()['events'];
    // Client timestamps can arrive out of order. The event ID only breaks same-second ties.
    $study_order = "CONCAT(created_at, LPAD(id, 20, '0'))";
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT word_id, category_id, MAX(id) AS study_id,
                MAX(CASE WHEN event_type = 'word_outcome' AND mode = 'practice' AND is_correct = 1 THEN id END) AS outcome_id,
                MAX(CASE WHEN event_type = 'word_outcome' AND is_correct = 1
                    AND (mode = 'practice' OR (mode = 'self-check' AND had_wrong_before = 0)) THEN id END) AS review_outcome_id,
                MAX(CASE WHEN event_type = 'word_outcome' AND mode = 'self-check'
                    AND is_correct IS NOT NULL THEN id END) AS self_check_outcome_id,
                MAX(CASE WHEN mode = 'learning' AND (event_type = 'category_study'
                    OR (event_type = 'word_exposure' AND LOCATE('\"event_source\":\"learning_introduction\"', payload_json) > 0)
                    OR (event_type = 'word_outcome' AND is_correct = 1
                        AND COALESCE(LOCATE('\"event_source\":\"daily_learn_', payload_json), 0) = 0)) THEN id END) AS learn_id,
                SUM(CASE WHEN mode = 'learning' AND event_type = 'word_outcome' AND is_correct = 1 AND had_wrong_before = 0
                    AND LOCATE('\"event_source\":\"daily_learn_round\"', payload_json) > 0 THEN 1 ELSE 0 END) AS learn_correct,
                MIN(CASE WHEN mode = 'learning' THEN $study_order END) AS first_learning,
                MIN(CASE WHEN mode <> 'learning' THEN $study_order END) AS first_other,
                MAX(CASE WHEN mode = 'gender' THEN id END) AS gender_study_id,
                MAX(CASE WHEN event_type = 'word_outcome' AND mode = 'gender' AND is_correct = 1 THEN id END) AS gender_outcome_id
         FROM {$table}
         WHERE user_id = %d AND wordset_id = %d AND created_at >= %s AND created_at < %s
           AND word_id > 0 AND (event_type IN ('word_exposure', 'word_outcome')
             OR (event_type = 'category_study' AND mode IN ('listening', 'learning')))
         GROUP BY word_id, category_id",
        $uid, $wordset_id, gmdate('Y-m-d H:i:s', $midnight->getTimestamp()),
        gmdate('Y-m-d H:i:s', ll_tools_review_site_day_start($midnight, 1)->getTimestamp())
    ), ARRAY_A);
    if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    $columns = ['studied' => 'study_id', 'outcomes' => 'outcome_id', 'review_outcomes' => 'review_outcome_id',
        'gender_outcomes' => 'gender_outcome_id', 'self_check_outcomes' => 'self_check_outcome_id', 'learn' => 'learn_id'];
    $study = array_fill_keys(array_keys($columns), []) + ['gender_categories' => [], 'non_learn_first' => [], 'learn_correct' => []];
    $first_learning = $first_other = [];
    foreach ($rows as $row) {
        $id = (int) $row['word_id'];
        foreach ($columns as $key => $column) {
            if ($row[$column]) { $study[$key][$id] = max($study[$key][$id] ?? 0, (int) $row[$column]); }
        }
        // Short daily rounds can span several visits or move to a shared word's other lesson.
        if ($row['learn_correct']) {
            $study['learn_correct'][$id] = ($study['learn_correct'][$id] ?? 0) + (int) $row['learn_correct'];
            if ($study['learn_correct'][$id] >= 3) { $study['learn'][$id] = $study['studied'][$id]; }
        }
        if ($row['first_learning'] !== null) {
            $first_learning[$id] = min($first_learning[$id] ?? $row['first_learning'], $row['first_learning']);
        }
        if ($row['first_other'] !== null) {
            $first_other[$id] = min($first_other[$id] ?? $row['first_other'], $row['first_other']);
        }
        // A shared word is fresh only once course-wide; the activity happened in its actual lesson.
        $cid = (int) $row['category_id'];
        if ($cid && $row['gender_study_id']) { $study['gender_categories'][$cid] = true; }
    }
    foreach ($first_other as $id => $order) {
        if (!isset($first_learning[$id]) || strcmp($order, $first_learning[$id]) < 0) {
            $study['non_learn_first'][$id] = true;
        }
    }
    return $study;
}

function ll_tools_wordset_level_daily_reasons(bool $young_child = false, bool $middle_child = false): array {
    if ($young_child) { return ['learn', 'working', 'least_recent']; }
    if ($middle_child) { return ['learn', 'working', 'hard', 'least_recent']; }
    return ['gender', 'due', 'learn', 'working', 'hard', 'starred', 'least_recent', 'self_check'];
}

/** Gender answers also earn vocabulary credit. Keep the latest event for legacy cutoff checks. */
function ll_tools_wordset_level_daily_vocabulary_credit(array $outcomes, array $gender_outcomes): array {
    foreach ($gender_outcomes as $id => $event_id) {
        $outcomes[$id] = max($outcomes[$id] ?? 0, $event_id);
    }
    return $outcomes;
}

/** Only complete overviews may freeze a roster, once per learner, course, site and local day. */
function ll_tools_wordset_level_daily_has_board(int $uid, int $wordset_id, int $now): bool {
    $saved = get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true);
    $board = $saved['goals'][$wordset_id] ?? [];
    return ($saved['day'] ?? '') === ll_tools_wordset_level_day_start($now)->format('Y-m-d')
        && isset($board['items'])
        && ll_tools_is_young_child_profile($uid) === !empty($board['young_child'])
        && ll_tools_is_middle_child_profile($uid) === !empty($board['middle_child']);
}

function ll_tools_wordset_level_due_budget(array $eligible, array $progress): int {
    $daily = 0.0;
    foreach ($eligible as $id => $word) {
        if (ll_tools_user_progress_word_is_studied($progress[$id] ?? [])) { $daily += 1 / max(1, $word['days']); }
    }
    return max(12, (int) ceil(round($daily * 1.2, 8)));
}

/** Freeze compact word IDs, including the wider pool that can earn credit beyond the launch quota. */
function ll_tools_wordset_level_build_daily_board(int $ws, array $eligible, array $progress, array $starred, array $gender,
    array $legacy = [], array $learning_words = [], int $learned_today = 0, bool $young_child = false, bool $middle_child = false): array {
    $cohorts = array_fill_keys(ll_tools_wordset_level_daily_reasons($young_child, $middle_child), []);
    $cohorts['learn'] = $learning_words;
    $gender_activity = isset($cohorts['gender']) ? ll_tools_wordset_level_gender_activity($ws, $gender, single_batch: true) : null;
    if ($gender_activity) {
        $cohorts['gender'] = array_fill_keys($gender_activity['session_word_ids'], true);
    }
    foreach ($eligible as $id => $word) {
        $row = $progress[$id] ?? [];
        $status = ll_tools_user_progress_word_status($row);
        if ($status === 'mastered') {
            $cohorts['least_recent'][$id] = $word;
        } elseif ($status === 'studied') {
            $cohorts['working'][$id] = $word;
        }
        if (isset($cohorts['hard']) && ll_tools_user_progress_word_is_hard($row)) { $cohorts['hard'][$id] = $word; }
        if (isset($cohorts['due']) && $word['due']) { $cohorts['due'][$id] = $word; }
        if (isset($cohorts['starred'], $starred[$id])) { $cohorts['starred'][$id] = $word; }
    }
    $due_words = $cohorts['due'] ?? [];
    if (($legacy['reason'] ?? '') === 'due') { $due_words += array_fill_keys($legacy['word_ids'], true); }
    $learned_budget = ll_tools_wordset_level_daily_learned_budget(count($due_words));
    $cohorts['least_recent'] = array_diff_key($cohorts['least_recent'], $due_words);
    $due_budget = empty($cohorts['due']) ? 0 : ll_tools_wordset_level_due_budget($eligible, $progress);
    $items = [];
    foreach ($cohorts as $reason => $pool) {
        if ($reason === 'least_recent' && !$learned_budget) { continue; }
        $old = ($legacy['reason'] ?? '') === $reason ? $legacy : [];
        $receipt = (($legacy['completed']['reason'] ?? '') === $reason) ? $legacy['completed'] : [];
        if (!in_array($reason, ['learn', 'gender', 'least_recent'], true)) { ll_tools_wordset_level_sort_candidates($pool); }
        if ($old) {
            // The old rotating button promised these exact words even if an attempt changed their status.
            // Old answered IDs still earn credit. A launch always intersects their IDs with the live scope.
            $pool = array_fill_keys($old['word_ids'], true) + $pool;
        }
        if (!$pool && !$receipt && ($reason !== 'learn' || !$learned_today)) { continue; }
        if ($old) {
            $target = count($old['word_ids']);
        } elseif ($reason === 'learn') {
            $target = min(LL_TOOLS_LEVEL_DAILY_LEARN_LIMIT, count($pool) + $learned_today);
        } elseif ($reason === 'gender') {
            $target = count($pool);
        } elseif ($reason === 'least_recent') {
            $target = min(count($pool), $learned_budget);
        } else {
            $target = min(count($pool), $reason === 'due' ? $due_budget : LL_TOOLS_LEVEL_DAILY_PRACTICE_LIMIT);
        }
        $item = ['target' => $target, 'ids' => array_keys($pool)];
        if ($reason === 'gender' && !$old && $gender_activity) {
            $item['stage'] = $gender_activity['bounded']['chunks'][0]['details']['gender_level'];
        }
        if ($reason === 'least_recent' && (!$old || ($old['focus'] ?? '') === 'mastered')) { $item['focus'] = 'mastered'; }
        if ($old) { $item['legacy_batch_size'] = count(array_unique($old['word_ids'])); }
        if ($old && !empty($old['after_id'])) { $item['after_id'] = (int) $old['after_id']; }
        if ($receipt) {
            // Legacy receipts have a total but no word IDs. Never add their total to overlapping answers.
            $item['carried_done'] = (int) $receipt['count'];
            $item['target'] = $item['carried_done'];
            if (isset($receipt['focus'])) { $item['focus'] = $receipt['focus']; }
        }
        if ($item['target'] > 0) { $items[$reason] = $item; }
    }
    return ['items' => $items] + ($young_child ? ['young_child' => true] : ($middle_child ? ['middle_child' => true]
        : ['learned_due_count' => count($due_words)]));
}

/** Use the current level intervals on each launch, including when resuming an older saved board. */
function ll_tools_wordset_level_rank_learned(array &$unanswered, array $visible): void {
    $deadlines = [];
    $timezone = wp_timezone();
    foreach ($unanswered as $id => $_) {
        $word = $visible[$id];
        $deadline = empty($word['review_in_context']) ? ll_tools_context_review_deadline($word['date'], $word['days'], $timezone) : null;
        $deadlines[$id] = $deadline ?? PHP_INT_MAX;
    }
    uksort($unanswered, static fn($a, $b) => ($deadlines[$a] <=> $deadlines[$b])
        ?: strcmp($visible[$a]['date'], $visible[$b]['date']) ?: ($a <=> $b));
}

/** An unfinished small Practice goal can include words introduced since the first overview of the day. */
function ll_tools_wordset_level_extend_working_goal(array &$item, array $eligible, array $progress, array $outcomes): void {
    if ($item['target'] >= LL_TOOLS_LEVEL_DAILY_PRACTICE_LIMIT || !empty($item['legacy_batch_size'])
        || !empty($item['carried_done'])) { return; }
    $roster = array_fill_keys($item['ids'], true);
    $answered = array_intersect_key($roster, $outcomes);
    if (count($answered) >= $item['target']) { return; }

    $additional = array_filter(array_diff_key($eligible, $roster), static fn($id) =>
        ll_tools_user_progress_word_status($progress[$id] ?? []) === 'studied', ARRAY_FILTER_USE_KEY);
    if (!$additional) { return; }
    ll_tools_wordset_level_sort_candidates($additional);
    $roster += $additional;
    $item['ids'] = array_keys($roster);
    $reachable = count($answered + array_intersect_key($roster, $eligible));
    $item['target'] = max($item['target'], min(LL_TOOLS_LEVEL_DAILY_PRACTICE_LIMIT, $reachable));
}

/** Project the saved goals against actual distinct answers and reauthorize every proposed launch word. */
function ll_tools_wordset_level_daily_result(int $ws, string $day, array &$board, array $eligible, array $gender, array $starred,
    array $outcomes, array $gender_outcomes, array $studied, string $requested = '', array $learning = [], array $learn_credit = [],
    ?array $review_outcomes = null, array $self_check_outcomes = [], array $scope = [], ?array $orthography = null,
    ?array $grammar_owners = null) {
    $allowed = ll_tools_wordset_level_daily_reasons(!empty($board['young_child']), !empty($board['middle_child']));
    $board['items'] = array_intersect_key($board['items'], array_fill_keys($allowed, true));
    $practice_credit = ll_tools_wordset_level_daily_vocabulary_credit($outcomes, $gender_outcomes);
    $review_credit = $review_outcomes === null ? $practice_credit
        : ll_tools_wordset_level_daily_vocabulary_credit($review_outcomes, $gender_outcomes);
    $due = in_array('due', $allowed, true) ? array_filter($eligible, static fn($word) => $word['due']) : [];
    ll_tools_wordset_level_sort_candidates($due);
    $result = ['day' => $day, 'goals' => $orthography ? [$orthography] : [], 'due' => count($due), 'due_word_ids' => array_keys($due),
        'reason' => '', 'count' => 0, 'activity' => null];
    // Historical rotating boards could contain both promises without a combined budget.
    if (!isset($board['learned_due_count']) && isset($board['items']['due'])) { unset($board['items']['least_recent']); }
    // Earlier saved boards still use the current priority without rewriting their rosters.
    foreach ($allowed as $reason) {
        if (!isset($board['items'][$reason])) { continue; }
        $item = $board['items'][$reason];
        $is_gender = $reason === 'gender';
        $is_self_check = $reason === 'self_check';
        // Even Self Check work done elsewhere stays hidden until the rest of today's board is complete.
        if ($is_self_check && array_sum(array_column($result['goals'], 'count')) > 0) { continue; }
        $mode = ['gender' => 'gender', 'learn' => 'learning', 'self_check' => 'self-check'][$reason] ?? 'practice';
        $credit = match ($reason) {
            'gender' => $gender_outcomes,
            'learn' => $learn_credit,
            'self_check' => $self_check_outcomes,
            'starred', 'least_recent' => $review_credit,
            default => $practice_credit,
        };
        if (isset($item['after_id'])) {
            $credit = array_filter($credit, static fn($event_id) => $event_id > $item['after_id']);
        }
        $ids = array_fill_keys($item['ids'], true);
        $answered = array_intersect_key($ids, $credit);
        $credited = $reason === 'learn' ? min($item['target'], count($credit)) : count($answered);
        $done = max($credited, (int) ($item['carried_done'] ?? 0));
        // Keep frozen membership when an answer removes Due, Working or Hard status. Honor explicit exclusions.
        $visible = ['gender' => $gender, 'learn' => $learning['words'] ?? []][$reason] ?? $eligible;
        $target = $item['target'];
        $gender_activity = null;
        if ($is_gender && $done < $target && $grammar_owners !== null) {
            $visible = array_intersect_key($grammar_owners, $ids);
            $remaining = array_slice(array_diff_key($visible, $answered), 0, $target - $done, true);
            $gender_activity = ll_tools_wordset_level_gender_grammar_activity($remaining);
        } elseif ($is_gender && $done < $target) {
            // Upgrade boards that temporarily restricted Gender to one curriculum level.
            $remaining = isset($item['level']) ? array_diff_key($gender, $credit)
                : array_intersect_key($gender, array_diff_key($ids, $answered));
            if (isset($item['stage'])) {
                $remaining = array_filter($remaining, static fn($word) => $word['gender_level'] === $item['stage']);
            }
            $gender_activity = ll_tools_wordset_level_gender_activity($ws, $remaining, $target - $done, true);
            $batch_ids = array_fill_keys($gender_activity['session_word_ids'] ?? [], true);
            // Keep earned answers and retire any remainder that cannot fit today's single-stage batch.
            if ($batch_ids && (!isset($item['stage']) || count($batch_ids) < $target - $done)) {
                unset($item['level']);
                $item['stage'] = $gender_activity['bounded']['chunks'][0]['details']['gender_level'];
                $ids = $answered + $batch_ids;
                $item['ids'] = array_keys($ids);
                $item['target'] = $target = $done + count($batch_ids);
                $board['items'][$reason] = $item;
            }
            $visible = $batch_ids;
        }
        if ($reason === 'starred') { $visible = array_intersect_key($visible, $starred); }
        if ($reason === 'due') { $visible = array_filter($visible, static fn($word) => empty($word['review_in_context'])); }
        if ($reason === 'least_recent' || $is_self_check) {
            $visible = ll_tools_wordset_level_daily_learned_budget(count($due)) ? array_diff_key($eligible, $due) : [];
        }
        if ($is_self_check && $done < $target) {
            $candidates = array_intersect_key($visible, array_diff_key($ids, $answered));
            $visible = ll_tools_wordset_level_daily_self_check_owners($candidates, $scope, $target - $done);
            if (is_wp_error($visible)) { return $visible; }
            if ($done + count($visible) < $target) {
                if (!$done) {
                    unset($board['items'][$reason]);
                    continue;
                }
                $board['items'][$reason]['target'] = $target = $done + count($visible);
            }
        }
        $unanswered = array_diff_key(array_intersect_key($ids, $visible), $answered);
        if ($reason === 'learn' && $done < $target && $unanswered) {
            $owners = array_intersect_key($visible, array_slice($unanswered, 0, $target - $done, true));
            $learn_activity = ll_tools_wordset_level_daily_learning_activity($ws, $owners, $learning, $scope, $learn_credit);
            if (is_wp_error($learn_activity)) { return $learn_activity; }
            // Retire an isolated target without awarding credit for it. Keep playable batches.
            $playable = $learn_activity['bounded']['matched_count'] ?? count($learn_activity['session_word_ids'] ?? []);
            if (!$playable) {
                $unanswered = [];
            } elseif ($playable < count($owners)) {
                $board['items'][$reason]['target'] = $target = $done + $playable;
                $board['items'][$reason]['ids'] = array_keys($answered + array_intersect_key($owners, $learn_activity['word_category_ids']));
            }
        }
        // Upgrade an open goal saved with the former cap, keeping earned credit and finished goals intact.
        if ($reason === 'least_recent' && !isset($board['learned_due_count']) && $target === 50
            && $done < $target && empty($item['legacy_batch_size'])) {
            $target = max($target, min(LL_TOOLS_LEVEL_DAILY_LEARNED_LIMIT, count($answered) + count($unanswered)));
            $board['items'][$reason]['target'] = $target;
        }
        if (!$unanswered && $done < $target) {
            // Permanently retire an unreachable remainder without manufacturing answers. Do not re-open it
            // if a learner later restores an excluded lesson or star. The caller commits under the learner lock.
            if (!$done) {
                unset($board['items'][$reason]);
                continue;
            }
            $board['items'][$reason]['target'] = $target = $done;
        }
        $left = max(0, $target - $done);
        $focus = array_intersect_key($item, ['focus' => true]);
        $result['goals'][] = ['reason' => $reason, 'mode' => $mode, 'target' => $target, 'done' => $done, 'count' => $left] + $focus;
        if (!$left) {
            $result['completed'] = ['reason' => $reason, 'count' => $done] + $focus;
            continue;
        }
        if ($result['activity'] || ($requested !== '' && $requested !== $reason)) { continue; }
        if ($reason === 'least_recent') { ll_tools_wordset_level_rank_learned($unanswered, $visible); }
        $fresh = array_diff_key($unanswered, $studied);
        $preferred = [];
        if (!empty($item['legacy_batch_size'])) {
            $legacy_batch = array_slice($ids, 0, $item['legacy_batch_size'], true);
            $preferred = array_intersect_key($fresh, $legacy_batch) + array_intersect_key($unanswered, $legacy_batch);
        }
        if ($reason === 'learn') {
            $activity = $learn_activity;
        } elseif ($is_gender) {
            $activity = $gender_activity;
        } elseif ($is_self_check) {
            $selection = [];
            foreach (array_slice($fresh + $unanswered, 0, $left, true) as $id => $_) { $selection[$id] = $visible[$id]; }
            $activity = ll_tools_wordset_level_activity('self-check', array_values($selection), array_keys($selection))
                + ['word_category_ids' => $selection];
        } else {
            $selection = [];
            foreach (array_slice($preferred + $fresh + $unanswered, 0, $left, true) as $id => $_) {
                $selection[$id] = $visible[$id];
            }
            $activity = ll_tools_wordset_level_exact_practice($selection);
        }
        $result['activity'] = $activity;
        $result['reason'] = $reason;
        $result['count'] = $left;
        $result += $focus;
    }
    return $result;
}

/** The caller holds the personal-data lock for roster creation and permanent closure of an unreachable remainder. */
function ll_tools_wordset_level_daily_plan(int $uid, int $wordset_id, array $eligible, array $progress, array $starred,
    int $now, array $gender = [], ?array $events = null, string $reason = '', bool $allow_board_creation = true, array $learning_scope = []) {
    global $wpdb;
    $midnight = ll_tools_wordset_level_day_start($now);
    $day = $midnight->format('Y-m-d');
    if ($uid <= 0 || $wordset_id <= 0) {
        $board = ll_tools_wordset_level_build_daily_board($wordset_id, $eligible, $progress, $starred, []);
        return ll_tools_wordset_level_daily_result($wordset_id, $day, $board, $eligible, [], $starred, [], [], [], $reason);
    }
    if ($events === null) {
        $events = ll_tools_wordset_level_daily_study($uid, $wordset_id, $midnight);
        if (is_wp_error($events)) { return $events; }
    }
    $wpdb->last_error = '';
    $key = ll_tools_wordset_level_daily_meta_key();
    $saved = get_user_meta($uid, $key, true);
    if ($wpdb->last_error !== '' || ($saved !== '' && !is_array($saved))) { return ll_tools_wordset_level_progress_error(); }
    $courses = ($saved['day'] ?? '') === $day ? ($saved['goals'] ?? []) : [];
    if (!is_array($courses)) { return ll_tools_wordset_level_progress_error(); }
    $previous = $courses[$wordset_id] ?? [];
    $young_child = ll_tools_is_young_child_profile($uid);
    $middle_child = ll_tools_is_middle_child_profile($uid);
    $advanced = !$young_child && !$middle_child;
    $board = $previous;
    if (isset($board['items']) && !is_array($board['items'])) { return ll_tools_wordset_level_progress_error(); }
    // Restage today's goals once after a change of age range or the first load of the simplified view.
    $changed_policy = $young_child !== !empty($board['young_child']) || $middle_child !== !empty($board['middle_child']);
    if ($changed_policy) { $board = []; }
    $is_new = !isset($board['items']);
    $use_grammar = ll_tools_wordset_level_uses_gender_grammar($uid, $wordset_id);
    $learn_item = $board['items']['learn'] ?? [];
    $new_roster = $is_new && !$board;
    $learn_credit = ($new_roster || $learn_item)
        ? ll_tools_wordset_level_daily_learning_credit($uid, $wordset_id, $midnight, $events, $learning_scope)
        : [];
    if (is_wp_error($learn_credit)) { return $learn_credit; }
    $roster = array_fill_keys($learn_item['ids'] ?? [], true);
    $blocked = ($events['non_learn_first'] ?? []) + array_diff_key($events['learn'] ?? [], $learn_credit);
    $frozen = $new_roster ? null : array_diff_key($roster, $learn_credit, $blocked);
    $learning = ll_tools_wordset_level_daily_learning_pool($uid, $wordset_id, $learning_scope, $progress, $events['studied'], $frozen);
    if (is_wp_error($learning)) { return $learning; }
    if ($learn_item && array_intersect_key($roster, $blocked)) {
        // Words first studied elsewhere cannot earn Learn credit. Keep the other roster words in order
        // and only replenish slots needed to reach today's original finish line.
        $roster = array_diff_key($roster, $blocked);
        $left = $learn_item['target'] - max(count($learn_credit), (int) ($learn_item['carried_done'] ?? 0));
        $needed = $left - count($learning['words']);
        if ($needed > 0) {
            $replacement = ll_tools_wordset_level_daily_learning_pool($uid, $wordset_id, $learning_scope, $progress,
                $events['studied'] + $roster, null, $needed);
            if (is_wp_error($replacement)) { return $replacement; }
            $learning['words'] += $replacement['words'];
            $learning['meta'] += $replacement['meta'];
            $roster += $replacement['words'];
        }
        $board['items']['learn']['ids'] = array_keys($roster);
    }
    if ($is_new) {
        if ($board && (!is_array($board['word_ids'] ?? null) || !in_array($board['reason'] ?? '', ll_tools_wordset_level_daily_reasons(), true))) {
            return ll_tools_wordset_level_progress_error();
        }
        $board = ll_tools_wordset_level_build_daily_board($wordset_id, $eligible, $progress, $starred, $gender,
            $board, $learning['words'], count($learn_credit), $young_child, $middle_child);
    } elseif (isset($board['items']['working'])) {
        $practice_credit = ll_tools_wordset_level_daily_vocabulary_credit($events['outcomes'], $events['gender_outcomes']);
        ll_tools_wordset_level_extend_working_goal($board['items']['working'], $eligible, $progress, $practice_credit);
    }
    $grammar_owners = null;
    if ($use_grammar) {
        $grammar_item = $board['items']['gender'] ?? [];
        $initialize_grammar = empty($board['gender_grammar']);
        $grammar_progress = $initialize_grammar ? $progress
            : array_intersect_key($progress, array_fill_keys($grammar_item['ids'] ?? [], true));
        $grammar_owners = ll_tools_wordset_level_gender_grammar_pool($wordset_id, $learning_scope, $grammar_progress);
        if (is_wp_error($grammar_owners)) { return $grammar_owners; }
        if ($initialize_grammar) {
            ll_tools_wordset_level_switch_gender_cohort($wordset_id, $board, $grammar_owners, $events['gender_outcomes'], true, $new_roster);
            $board['gender_grammar'] = true;
        }
    } elseif (!empty($board['gender_grammar'])) {
        ll_tools_wordset_level_switch_gender_cohort($wordset_id, $board, $gender, $events['gender_outcomes'], false);
        unset($board['gender_grammar']);
    }
    if ($is_new && $board['items'] && !$allow_board_creation) { return ll_tools_wordset_level_preparing(); }
    $review_outcomes = $events['review_outcomes'] ?? $events['outcomes'];
    if ($advanced && ($new_roster || ll_tools_wordset_level_daily_apply_small_due_policy($board, $eligible, $progress))) {
        $review_credit = ll_tools_wordset_level_daily_vocabulary_credit($review_outcomes, $events['gender_outcomes']);
        $reserved = ll_tools_wordset_level_daily_reserve_self_check($board, $eligible, $learning_scope, $review_credit);
        if (is_wp_error($reserved)) { return $reserved; }
    }
    $orthography = $advanced && function_exists('ll_tools_daily_transcription_goal')
        ? ll_tools_daily_transcription_goal($uid, $wordset_id, $day, $allow_board_creation) : null;
    if (is_wp_error($orthography)) { return $orthography; }
    $learning['progress'] = $progress;
    $learning['correct'] = $events['learn_correct'] ?? [];
    $result = ll_tools_wordset_level_daily_result($wordset_id, $day, $board, $eligible, $gender, $starred,
        $events['outcomes'], $events['gender_outcomes'], $events['studied'], $reason, $learning, $learn_credit,
        $review_outcomes, $events['self_check_outcomes'] ?? [], $learning_scope, $orthography, $grammar_owners);
    if (is_wp_error($result)) { return $result; }
    if ($board !== $previous && (!$is_new || $board['items'] || ($changed_policy && $previous))) {
        if (!$allow_board_creation) { return new WP_Error('ll_level_daily_board_recheck'); }
        $courses[$wordset_id] = $board;
        if (!ll_tools_user_progress_update_meta_verified($uid, $key, ['day' => $day, 'goals' => $courses])) {
            return ll_tools_wordset_level_progress_error();
        }
    }
    return $result;
}
