<?php
if (!defined('ABSPATH')) { exit; }

const LL_TOOLS_LEVEL_DAILY_LEARNED_LIMIT = 100;
const LL_TOOLS_LEVEL_DAILY_LEARNED_DUE_THRESHOLD = 20;
const LL_TOOLS_LEVEL_DAILY_SELF_CHECK_TARGET = 20;

function ll_tools_wordset_level_daily_learned_budget(int $due_count): int {
    if ($due_count >= LL_TOOLS_LEVEL_DAILY_LEARNED_DUE_THRESHOLD) { return 0; }
    return (int) round((LL_TOOLS_LEVEL_DAILY_LEARNED_LIMIT - $due_count) / 10) * 10;
}

/** Restore the fallback on a same-day board created before small Due and Learned goals could coexist. */
function ll_tools_wordset_level_daily_apply_small_due_policy(array &$board, array $eligible, array $progress): bool {
    $due = $board['items']['due'] ?? null;
    if (!$due || isset($board['learned_due_count']) || isset($board['items']['least_recent'])) { return false; }
    $due_ids = array_fill_keys($due['ids'], true);
    $budget = ll_tools_wordset_level_daily_learned_budget(count($due_ids));
    if (!$budget) { return false; }

    $pool = array_filter(array_diff_key($eligible, $due_ids), static fn(array $word): bool =>
        empty($word['due']) && ll_tools_user_progress_word_status($progress[$word['id']] ?? []) === 'mastered');
    if (!$pool) { return false; }
    $board['learned_due_count'] = count($due_ids);
    $board['items']['least_recent'] = ['target' => min(count($pool), $budget), 'ids' => array_keys($pool), 'focus' => 'mastered'];
    return true;
}

/** Preserve any earned credit; only partition uncredited targets from this day's Practice roster. */
function ll_tools_wordset_level_daily_reserve_self_check(array &$board, array $eligible, array $scope, array $credit) {
    $practice = $board['items']['least_recent'] ?? [];
    if (!$practice || !empty($practice['legacy_batch_size']) || !empty($practice['carried_done'])) { return true; }
    $roster = array_fill_keys($practice['ids'], true);
    $remaining = $practice['target'] - count(array_intersect_key($roster, $credit));
    if ($remaining < LL_TOOLS_LEVEL_DAILY_SELF_CHECK_TARGET) { return true; }

    $fresh = array_diff_key(array_intersect_key($eligible, $roster), $credit);
    ll_tools_wordset_level_rank_learned($fresh, $eligible);
    // Leave the words due sooner to Practice whenever enough later words support Self Check.
    $priority = array_slice($fresh, $remaining - LL_TOOLS_LEVEL_DAILY_SELF_CHECK_TARGET, null, true) + $fresh;
    $owners = ll_tools_wordset_level_daily_self_check_owners($priority, $scope, LL_TOOLS_LEVEL_DAILY_SELF_CHECK_TARGET);
    if (is_wp_error($owners)) { return $owners; }
    if (count($owners) < LL_TOOLS_LEVEL_DAILY_SELF_CHECK_TARGET) { return true; }

    $practice['target'] -= LL_TOOLS_LEVEL_DAILY_SELF_CHECK_TARGET;
    $practice['ids'] = array_keys(array_diff_key($roster, $owners));
    if ($practice['target']) {
        $board['items']['least_recent'] = $practice;
    } else {
        unset($board['items']['least_recent']);
    }
    $board['items']['self_check'] = ['target' => LL_TOOLS_LEVEL_DAILY_SELF_CHECK_TARGET, 'ids' => array_keys($owners)];
    return true;
}

/** Resolve a playable lesson for each compact candidate, then check current reviewed isolation audio in batches. */
function ll_tools_wordset_level_daily_self_check_owners(array $candidates, array $scope, int $limit) {
    if (!$candidates || $limit <= 0) { return []; }
    $owners = [];
    $required = LL_TOOLS_LEVEL_MEMBER_DIRECT | LL_TOOLS_LEVEL_MEMBER_RECORDED;
    foreach ($scope['levels'] ?? [] as $categories) {
        foreach ($categories as $category_id => $category) {
            if (!ll_tools_wordset_level_category_supports_quiz($category, 'self-check')) { continue; }
            $members = $scope['members'][$category_id] ?? [];
            foreach (array_intersect_key($members, $candidates) as $word_id => $flags) {
                if (is_int($flags) && ($flags & $required) === $required) { $owners[$word_id] ??= (int) $category_id; }
            }
        }
    }

    $selected = [];
    $ordered = array_keys(array_intersect_key($candidates, $owners));
    foreach (array_chunk($ordered, 100) as $batch) {
        $references = array_fill_keys(ll_tools_get_self_check_reference_word_ids($batch, $complete), true);
        if (!$complete) { return ll_tools_wordset_level_progress_error(); }
        foreach ($batch as $word_id) {
            if (!isset($references[$word_id])) { continue; }
            $selected[$word_id] = $owners[$word_id];
            if (count($selected) >= $limit) { return $selected; }
        }
    }
    return $selected;
}
