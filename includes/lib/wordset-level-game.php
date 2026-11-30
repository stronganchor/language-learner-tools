<?php
if (!defined('ABSPATH')) { exit; }

/** These native games can validate their complete target set before opening the player. */
function ll_tools_wordset_level_game_slugs(): array {
    return ['bubble-pop', 'space-shooter', 'unscramble', 'line-up'];
}

/** The category allowlist and every real word here come from the signed, learner-visible level. */
function ll_tools_wordset_level_game_suggestion(int $wordset_id, int $uid, int $level, int $now, array $categories,
    array $members, array $studied, int &$cold_batches) {
    if ($wordset_id <= 0 || $uid <= 0) { return null; }
    $slugs = ll_tools_wordset_level_game_slugs();
    // Keep a reload stable, and vary the game on successive study days.
    $offset = ((int) wp_date('z', $now) + $level) % count($slugs);
    $slugs = array_merge(array_slice($slugs, $offset), array_slice($slugs, 0, $offset));
    $minimum = ll_tools_wordset_games_min_word_count();
    $image_choice_count = ll_tools_wordset_get_image_game_card_count($wordset_id);
    foreach ($slugs as $slug) {
        if ($slug === 'unscramble' && ll_tools_wordset_hide_lesson_text_for_non_text_quiz($wordset_id)) { continue; }
        $owners = [];
        $images = [];
        $duplicates = [];
        foreach ($categories as $cid => $category) {
            $enabled = ll_tools_is_category_enabled_for_game($cid, $slug, $complete);
            if (!$complete) { return ll_tools_wordset_level_read_error(); }
            if (!$enabled) { continue; }
            if ($slug === 'line-up') {
                $sequence = ll_tools_wordset_games_get_category_lineup_runtime_config($cid, ll_tools_wordset_games_lineup_launch_word_cap());
                if (empty($sequence['source_complete'])) { return ll_tools_wordset_level_read_error(); }
                $ids = $sequence['word_ids'] ?? [];
                $lookup = array_flip($ids);
                if (count($ids) >= ll_tools_wordset_games_lineup_min_sequence_length() && !array_diff_key($lookup, $members[$cid]) && !array_intersect_key($lookup, $studied)) {
                    $term = get_term($cid, 'word-category');
                    $sequence = $term instanceof WP_Term ? ll_tools_wordset_games_build_lineup_sequence($wordset_id, $term, 0, $complete) : null;
                    if (!$complete) { return ll_tools_wordset_level_read_error(); }
                    if (!$sequence || !array_column($sequence['words'], 'id')) { continue; }
                    $ids = array_column($sequence['words'], 'id');
                    $activity = ll_tools_wordset_level_activity('game', [$cid], $ids);
                    $activity['word_category_ids'] = array_fill_keys($ids, $cid);
                    return $activity + ['game_slug' => $slug];
                }
                continue;
            }
            $direct = array_filter($members[$cid], static fn($flags) => ((int) $flags & LL_TOOLS_LEVEL_MEMBER_DIRECT)
                && ($slug === 'unscramble' || ((int) $flags & LL_TOOLS_LEVEL_MEMBER_RECORDED)));
            if (!$direct) { continue; }
            $kind = $slug === 'unscramble' ? $slug : 'picture';
            $version = ll_tools_wordset_level_member_key($wordset_id, $cid);
            foreach (array_chunk($direct, 24, true) as $batch) {
                $fresh = array_diff_key($batch, $studied, $owners);
                if (!$fresh) { continue; }
                // Cache a small, stable page of media eligibility, independent of today's study.
                $key = 'll_lvl_game_v2_' . md5(wp_json_encode([$kind, $version, array_keys($batch), $uid]));
                $ids = get_transient($key);
                if (!is_array($ids)) {
                    if ($cold_batches <= 0) {
                        if (count($owners) >= $minimum || (count($images) >= $image_choice_count && count($owners + $duplicates) >= $minimum)) { break 2; }
                        return ll_tools_wordset_level_preparing();
                    }
                    --$cold_batches;
                    $rows = [];
                    foreach ($batch as $wid => $_) {
                        $rows[] = ['id' => $wid, 'category_id' => $cid, 'category_ids' => [$cid], 'progress_status' => 'mastered'];
                    }
                    $visible = [$category + ['id' => $cid]];
                    $words = $kind === 'unscramble' ? ll_tools_wordset_games_prepare_unscramble_candidates($wordset_id, $uid, $rows, $visible)
                        : ll_tools_wordset_games_collect_visible_words_for_candidate_pool($wordset_id, $uid, $slug, $rows, $visible)['words'];
                    $ids = [];
                    foreach ($words as $word) {
                        $ids[$word['id']] = $kind === 'picture' ? md5((string) $word['image']) : '';
                    }
                    set_transient($key, $ids, HOUR_IN_SECONDS);
                }
                foreach ($ids as $wid => $image) {
                    if (!isset($fresh[$wid])) { continue; }
                    if ($image !== '' && isset($images[$image])) {
                        if (count($duplicates) < $minimum) { $duplicates[$wid] = $cid; }
                        continue;
                    }
                    $images[$image] = true;
                    $owners[$wid] = $cid;
                    if (count($owners) >= max($minimum, 12)) { break 3; }
                }
            }
        }
        // Prefer distinct pictures even when the wordset uses the smaller three-choice layouts.
        if ($slug !== 'unscramble' && count($images) >= $image_choice_count && count($owners) < $minimum) {
            $owners += array_slice($duplicates, 0, $minimum - count($owners), true);
        }
        if (count($owners) < $minimum) { continue; }
        $activity = ll_tools_wordset_level_activity('game', array_values($owners), array_keys($owners));
        return $activity + ['game_slug' => $slug, 'word_category_ids' => $owners];
    }
    return null;
}

/** Hydrate only this freshly revalidated recommendation. Never substitute the wordset-wide game pool. */
function ll_tools_wordset_level_game_entry(int $wordset_id, int $uid, array $activity): ?array {
    $slug = $activity['game_slug'];
    $categories = [];
    foreach ($activity['category_ids'] as $cid) {
        if (!ll_tools_is_category_enabled_for_game($cid, $slug)) { return null; }
        $categories[$cid] = ['id' => $cid];
    }
    $targets = $activity['word_category_ids'];
    $definition = ll_tools_get_category_game_definitions()[$slug];
    $entry = ['slug' => $slug, 'title' => $definition['label'], 'category_ids' => array_keys($categories), 'launchable' => true];
    if ($slug === 'line-up') {
        $term = get_term($activity['category_ids'][0], 'word-category');
        if (!$term instanceof WP_Term) { return null; }
        $sequence = ll_tools_wordset_games_build_lineup_sequence($wordset_id, $term);
        if (!$sequence || array_diff_key(array_flip(array_column($sequence['words'], 'id')), $targets)) { return null; }
        return $entry + ['sequences' => [$sequence], 'minimum_word_count' => 1, 'available_word_count' => 1,
            'available_sequence_count' => 1, 'launch_sequence_count' => 1, 'launch_sequence_cap' => 1,
            'minimum_sequence_length' => ll_tools_wordset_games_lineup_min_sequence_length()];
    }
    $candidates = [];
    foreach ($targets as $wid => $cid) {
        $candidates[] = ['id' => $wid, 'category_id' => $cid, 'category_ids' => [$cid], 'progress_status' => 'mastered'];
    }
    $words = $slug === 'unscramble' ? ll_tools_wordset_games_prepare_unscramble_candidates($wordset_id, $uid, $candidates, $categories)
        : ll_tools_wordset_games_collect_visible_words_for_candidate_pool($wordset_id, $uid, $slug, $candidates, $categories)['words'];
    $count = count($words);
    if ($count < ll_tools_wordset_games_min_word_count()) { return null; }
    return $entry + ['words' => $words, 'minimum_word_count' => ll_tools_wordset_games_min_word_count(),
        'available_word_count' => $count, 'launch_word_count' => $count, 'launch_word_cap' => $count];
}
