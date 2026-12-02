<?php
if (!defined('ABSPATH')) { exit; }

/** Resolve playable direct nouns once for the visible levels, using the manual Gender quiz's eligibility checks. */
function ll_tools_wordset_level_gender_candidates(int $wordset_id, int $uid, array $levels, array $members, array $progress) {
    if (!$wordset_id || !$uid) { return []; }
    $by_category = [];
    foreach ($levels as $categories) {
        foreach ($categories as $cid => $category) {
            if (empty($category['gender_supported']) || isset($by_category[$cid])) { continue; }
            $tracked = array_intersect_key($members[$cid] ?? [], $progress);
            $ids = array_keys(array_filter($tracked, static fn($flags) => (int) $flags & LL_TOOLS_LEVEL_MEMBER_DIRECT));
            if ($ids) { $by_category[$cid] = $ids; }
        }
    }
    if (!$by_category) { return []; }
    $meta = ll_tools_user_progress_selection_category_payload_map(array_keys($by_category), $wordset_id, $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $matches = ll_tools_filter_user_study_gender_selection_matches(array_intersect_key($by_category, $meta), $wordset_id, $meta, $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    if (!$matches) { return []; }
    $rows = ll_tools_get_user_word_gender_planning_rows($uid, array_merge(...array_values($matches)), $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $result = [];
    foreach ($matches as $cid => $ids) {
        foreach ($ids as $id) {
            $state = ll_tools_get_progress_row_gender_progress($rows[$id] ?? []);
            $stage = ll_tools_user_progress_normalize_gender_level($state['level'] ?? 1);
            if (!ll_tools_user_progress_word_is_studied($progress[$id] ?? []) && empty($state['seen_total']) && $stage === 1) { continue; }
            $result[$cid][$id] = ['id' => $id, 'category_id' => $cid, 'gender_level' => $stage,
                'established' => $stage === 3 && !empty($state['level3_correct']),
                'date' => ($state['last_seen_at'] ?? '') ?: ($progress[$id]['last_seen_at'] ?? '')];
        }
    }
    return $result;
}

/** Shared nouns retain an owner inside the requested level or course. */
function ll_tools_wordset_level_gender_pool(array $by_category, array $category_ids): array {
    $pool = [];
    foreach ($category_ids as $cid) { $pool += $by_category[$cid] ?? []; }
    return $pool;
}

function ll_tools_wordset_level_gender_pools(array $by_category, array $levels): array {
    return array_map(static fn($categories) => ll_tools_wordset_level_gender_pool($by_category, array_keys($categories)), $levels);
}

function ll_tools_wordset_level_compare_gender_priority(array $a, array $b): int {
    return ($a['established'] <=> $b['established'])
        ?: strcmp($a['date'], $b['date']) ?: ($a['id'] <=> $b['id']);
}

/** Keep the strongest review candidate's curriculum level and fit the goal into one quiz batch. */
function ll_tools_wordset_level_daily_gender_activity(int $wordset_id, array $pools, int $max_words = 15): ?array {
    $best = null;
    $level = 0;
    foreach ($pools as $candidate_level => $pool) {
        foreach ($pool as $word) {
            if ($best === null || ll_tools_wordset_level_compare_gender_priority($word, $best) < 0) {
                $best = $word;
                $level = (int) $candidate_level;
            }
        }
    }
    if ($best === null) { return null; }
    $activity = ll_tools_wordset_level_gender_activity($wordset_id, $pools[$level], $max_words, true);
    return $activity ? $activity + ['curriculum_level' => $level] : null;
}

function ll_tools_wordset_level_gender_bounded_plan(array $activity, int $stage, int $chunk_limit): array {
    $plan = ll_tools_wordset_level_bounded_plan($activity, $chunk_limit);
    foreach ($plan['chunks'] as &$chunk) {
        $chunk['details'] = ['gender_level' => $stage, 'gender_auto_continue' => $stage > 1];
    }
    unset($chunk);
    return $plan;
}

/** Use one adaptive stage. Stage one teaches a single batch; higher stages support automatic continuation. */
function ll_tools_wordset_level_gender_activity(int $wordset_id, array $pool, int $max_words = 50, bool $single_batch = false): ?array {
    if (!$pool || $max_words <= 0) { return null; }
    uasort($pool, 'll_tools_wordset_level_compare_gender_priority');
    $stage = reset($pool)['gender_level'];
    $limits = ll_tools_user_study_selection_launch_limits($wordset_id);
    $chunk_limit = ll_tools_user_study_gender_launch_word_limits($wordset_id, $limits['max_words'])[$stage];
    $single_batch = $single_batch || $stage === 1;
    $limit = $single_batch ? min($chunk_limit, $max_words) : $max_words;
    $owners = $categories = [];
    foreach ($pool as $id => $word) {
        $cid = $word['category_id'];
        if ($word['gender_level'] !== $stage || ($single_batch && !isset($categories[$cid]) && count($categories) >= 8)) { continue; }
        $owners[$id] = $cid;
        $categories[$cid] = true;
        if (count($owners) >= $limit) { break; }
    }
    $activity = ll_tools_wordset_level_activity('gender', array_keys($categories), array_keys($owners));
    $activity['word_category_ids'] = $owners;
    $activity['bounded'] = ll_tools_wordset_level_gender_bounded_plan($activity, $stage, $chunk_limit);
    return $activity;
}
