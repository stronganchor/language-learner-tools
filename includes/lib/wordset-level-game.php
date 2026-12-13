<?php
if (!defined('ABSPATH')) { exit; }

/** These native games can validate their complete target set before opening the player. */
function ll_tools_wordset_level_game_slugs(?int $user_id = null): array {
    return ll_tools_is_young_child_profile($user_id) ? ['bubble-pop'] : ['bubble-pop', 'space-shooter', 'unscramble', 'line-up', 'speaking-stack'];
}

/** Legacy single-game recommendation. The level cards use the learner's saved rotation instead. */
function ll_tools_wordset_level_game_suggestion(int $wordset_id, int $uid, int $level, int $now, array $categories,
    array $members, array $studied, int &$cold_batches) {
    if ($wordset_id <= 0 || $uid <= 0) { return null; }
    $slugs = ll_tools_wordset_level_game_slugs($uid);
    // Keep a reload stable, and vary the game on successive study days.
    $offset = ((int) wp_date('z', $now) + $level) % count($slugs);
    $slugs = array_merge(array_slice($slugs, $offset), array_slice($slugs, 0, $offset));
    foreach ($slugs as $slug) {
        $activity = ll_tools_wordset_level_game_for_slug($wordset_id, $uid, $slug, $categories, $members, $studied, $cold_batches);
        if ($activity !== null) { return $activity; }
    }
    return null;
}

/** Match the Games page's provider and audience, including wordsets using the on-device ZIPA catalog. */
function ll_tools_wordset_level_speaking_config(int $wordset_id, int $uid): ?array {
    $zipa = ll_tools_zipa_get_settings($wordset_id);
    if ($uid === get_current_user_id() && ll_tools_zipa_can_play($wordset_id, $zipa)) {
        return ['provider' => 'embedded_model', 'provider_label' => __('On-device ZIPA', 'll-tools-text-domain'),
            'target_field' => 'recording_ipa', 'target_label' => ll_tools_get_wordset_speaking_game_target_label('recording_ipa', [$wordset_id]),
            'zipa_settings' => $zipa];
    }
    if (!ll_tools_user_can_access_wordset_speaking_games($wordset_id, $uid)) { return null; }
    $config = ll_tools_get_wordset_speaking_game_config([$wordset_id], true);
    if (empty($config['enabled']) || empty($config['service_enabled'])) { return null; }
    return ['provider' => $config['provider'], 'provider_label' => $config['provider_label'],
        'target_field' => $config['target'], 'target_label' => $config['target_label'],
        'local_endpoint' => ll_tools_wordset_games_public_local_endpoint($config['provider'], $config['local_endpoint'] ?? '')];
}

/** Hydrate only compact, level-authorized IDs, with the native game's media and prompt requirements. */
function ll_tools_wordset_level_game_words(int $ws, int $uid, string $slug, array $owners, array $categories, ?array $speaking, array $progress = []): array {
    if (isset($speaking['zipa_settings'])) {
        return array_values(ll_tools_zipa_collect_cards($ws, $speaking['zipa_settings'], $slug, $owners)[$slug]);
    }
    $rows = [];
    foreach ($owners as $wid => $cid) {
        $rows[] = ['id' => $wid, 'category_id' => $cid, 'category_ids' => [$cid],
            'progress_status' => ll_tools_user_progress_word_status($progress[$wid] ?? [])];
    }
    if ($slug === 'unscramble') { return ll_tools_wordset_games_prepare_unscramble_candidates($ws, $uid, $rows, $categories); }
    if (!$speaking) { return ll_tools_wordset_games_collect_visible_words_for_candidate_pool($ws, $uid, $slug, $rows, $categories)['words']; }
    return ll_tools_wordset_games_prepare_speaking_candidates(
        $ws, $uid, $slug, $rows, $speaking['target_field'], $speaking['target_label'], $slug === 'speaking-stack', $categories
    );
}

/** Order the compact level membership before spending the per-request media hydration budget. */
function ll_tools_wordset_level_game_groups(int $ws, int $uid, string $slug, array $categories, array $members,
    ?array $progress, array $scope) {
    $groups = [];
    foreach ($categories as $cid => $category) {
        if (!$scope['has_progress'] && $cid !== $scope['starter_category_id']) { continue; }
        $direct = $members[$cid] ?? [];
        if ($slug === 'line-up' || !$scope['has_progress']) {
            $groups[0][] = [$cid, $direct];
            continue;
        }
        $rows = $progress;
        if ($rows === null) {
            $rows = ll_tools_get_user_word_progress_summary_rows($uid, array_keys($direct), $complete);
            if (!$complete) { return ll_tools_wordset_level_read_error(); }
        }
        $ranks = ll_tools_wordset_games_rank_batch($scope['priorities'], $rows, array_fill_keys(array_keys($direct), [$cid]));
        $tiers = [];
        foreach ($direct as $wid => $flags) {
            $status = ll_tools_user_progress_word_status($rows[$wid] ?? []);
            if ($status !== 'new') { $tiers[$ranks[$wid] ?? 0][$wid] = $flags; }
        }
        foreach ($tiers as $rank => $tier) { $groups[$rank][] = [$cid, $tier]; }
    }
    krsort($groups, SORT_NUMERIC);
    return array_merge(...array_values($groups));
}

/** Return null only once this specific game is known to have too few eligible words. */
function ll_tools_wordset_level_game_for_slug(int $wordset_id, int $uid, string $slug, array $categories, array $members,
    array $studied, int &$cold_batches, ?array $progress = null) {
    if ($wordset_id <= 0 || $uid <= 0 || !in_array($slug, ll_tools_wordset_level_game_slugs($uid), true)) { return null; }
    if ($slug === 'unscramble' && ll_tools_wordset_hide_lesson_text_for_non_text_quiz($wordset_id)) { return null; }
    $speaking = null;
    if ($slug === 'speaking-stack') {
        $speaking = ll_tools_wordset_level_speaking_config($wordset_id, $uid);
        if (!$speaking) { return null; }
    }
    $minimum = ll_tools_wordset_games_min_word_count();
    $bubble_pop = $slug === 'bubble-pop';
    $picture_game = $bubble_pop || $slug === 'space-shooter';
    $image_choice_count = $bubble_pop ? LL_TOOLS_BUBBLE_POP_CARD_COUNT
        : ($picture_game ? ll_tools_wordset_get_image_game_card_count($wordset_id) : 0);
    $owner_limit = max($minimum, 12);
    $kind = $picture_game ? 'picture' : $slug;
    if ($speaking) { $kind .= ':' . md5(wp_json_encode($speaking['zipa_settings'] ?? $speaking['target_field'])); }
    $curated = array_fill_keys($speaking['zipa_settings']['cardIds'] ?? [], true);
    $owners = [];
    $images = [];
    $duplicates = [];
    $bubble_category_counts = [];
    $bubble_pending = [];
    $bubble_pair_count = 0;
    $lineup_activity = null;
    $lineup_score = -1;
    $scope = ll_tools_wordset_games_progress_scope($wordset_id, $uid);
    // The level planner already excludes today's study, including exposures.
    $scope['priorities'] = ll_tools_wordset_games_priorities($wordset_id, $uid, array_keys($categories), false);
    $groups = ll_tools_wordset_level_game_groups($wordset_id, $uid, $slug, $categories, $members, $progress, $scope);
    if (is_wp_error($groups)) { return $groups; }
    foreach ($groups as [$cid, $group_members]) {
        if ($bubble_pop && count($owners) >= $owner_limit && ($bubble_category_counts[$cid] ?? 0) >= 2) {
            continue;
        }
        $category = $categories[$cid];
        $enabled = ll_tools_is_category_enabled_for_game($cid, $slug, $complete);
        if (!$complete) { return ll_tools_wordset_level_read_error(); }
        if (!$enabled) { continue; }
        if ($slug === 'bubble-pop') {
            if (ll_tools_wordset_games_category_has_caption($cid, $wordset_id, $complete)) { continue; }
            if (!$complete) { return ll_tools_wordset_level_read_error(); }
        }
        if ($slug === 'line-up') {
            $member_ids = array_keys(array_diff_key($members[$cid] ?? [], $studied));
            $config = ll_tools_wordset_games_learner_lineup_config($wordset_id, $uid, $cid, ll_tools_wordset_games_lineup_launch_word_cap(), $scope, $member_ids, $progress);
            if (empty($config['source_complete'])) { return ll_tools_wordset_level_read_error(); }
            $score = $config['priority_score'] ?? 0;
            if ($score > $lineup_score && count($config['word_ids']) >= ll_tools_wordset_games_lineup_min_sequence_length()) {
                $term = get_term($cid, 'word-category');
                $sequence = $term instanceof WP_Term ? ll_tools_wordset_games_build_lineup_sequence($wordset_id, $term, 0, $complete, $source, $config) : null;
                if (!$complete) { return ll_tools_wordset_level_read_error(); }
                if (!$sequence || !array_column($sequence['words'], 'id')) { continue; }
                $ids = array_column($sequence['words'], 'id');
                $activity = ll_tools_wordset_level_activity('game', [$cid], $ids);
                $activity['word_category_ids'] = array_fill_keys($ids, $cid);
                $lineup_activity = $activity + ['game_slug' => $slug];
                $lineup_score = $score;
            }
            continue;
        }
        $direct = array_filter($group_members, static fn($flags) => ((int) $flags & LL_TOOLS_LEVEL_MEMBER_DIRECT)
            && (!$picture_game || ((int) $flags & LL_TOOLS_LEVEL_MEMBER_RECORDED)));
        if ($curated) { $direct = array_intersect_key($direct, $curated); }
        if (!$direct) { continue; }
        $version = ll_tools_wordset_level_member_key($wordset_id, $cid);
        foreach (array_chunk($direct, 24, true) as $batch) {
            $fresh = array_diff_key($batch, $studied, $owners);
            if (!$fresh) { continue; }
            // Cache a small, stable page of media eligibility, independent of today's study.
            $key = 'll_lvl_game_v3_' . md5(wp_json_encode([$kind, $version, array_keys($batch), $uid]));
            $ids = get_transient($key);
            if (!is_array($ids)) {
                if ($cold_batches <= 0) {
                    if (count($owners) >= $minimum || ($picture_game && count($images) >= $image_choice_count && count($owners + $duplicates) >= $minimum)) { break 2; }
                    return ll_tools_wordset_level_preparing();
                }
                --$cold_batches;
                $words = ll_tools_wordset_level_game_words($wordset_id, $uid, $slug, array_fill_keys(array_keys($batch), $cid),
                    [$category + ['id' => $cid]], $speaking);
                $ids = [];
                foreach ($words as $word) {
                    $ids[$word['id']] = $picture_game ? md5((string) $word['image']) : '';
                }
                set_transient($key, $ids, HOUR_IN_SECONDS);
            }
            $ids = array_intersect_key($ids, $fresh);
            if ($slug === 'bubble-pop' && $ids) {
                // The media cache is shared with Space Shooter. Apply the current
                // presentation rules even when the image eligibility is warm.
                $captioned = ll_tools_wordset_games_bubble_captioned_words(array_keys($ids), $wordset_id, $complete);
                if (!$complete) { return ll_tools_wordset_level_read_error(); }
                $ids = array_diff_key($ids, $captioned);
            }
            foreach ($ids as $wid => $image) {
                if ($image !== '' && isset($images[$image])) {
                    if (count($duplicates) < $minimum) { $duplicates[$wid] = $cid; }
                    continue;
                }
                $selected_in_category = $bubble_category_counts[$cid] ?? 0;
                if ($bubble_pop && count($owners) >= $owner_limit && $selected_in_category === 0) {
                    // The first lesson can fill the normal limit. Look for a full pair
                    // in another lesson before spending any of its places on that lesson.
                    [$pending_id, $pending_image] = $bubble_pending[$cid] ?? [0, ''];
                    if (!$pending_id || isset($owners[$pending_id]) || isset($images[$pending_image])) {
                        $bubble_pending[$cid] = [$wid, $image];
                        continue;
                    }
                    if ($wid === $pending_id || $image === $pending_image) { continue; }
                    $owners[$pending_id] = $cid;
                    $images[$pending_image] = true;
                    unset($bubble_pending[$cid]);
                    $selected_in_category = 1;
                }
                $images[$image] = true;
                $owners[$wid] = $cid;
                if ($bubble_pop && ($bubble_category_counts[$cid] = $selected_in_category + 1) === 2) {
                    ++$bubble_pair_count;
                }
                if (count($owners) >= $owner_limit) {
                    if (!$bubble_pop || $bubble_pair_count >= 2) { break 3; }
                    if ($bubble_category_counts[$cid] >= 2) { continue 3; }
                }
            }
        }
    }
    if ($slug === 'line-up') { return $lineup_activity; }
    // Prefer distinct pictures even when the wordset uses the smaller three-choice layouts.
    if ($picture_game && count($images) >= $image_choice_count && count($owners) < $minimum) {
        $owners += array_slice($duplicates, 0, $minimum - count($owners), true);
    }
    if (count($owners) < $minimum) { return null; }
    if ($bubble_pop && count($owners) > $owner_limit) {
        $rows = [];
        foreach ($owners as $wid => $cid) {
            $rows[] = ['id' => $wid, 'category_id' => $cid];
        }
        $selected = ll_tools_wordset_games_limit_bubble_launch_words($rows, $owner_limit);
        $owners = array_intersect_key($owners, array_fill_keys(array_column($selected, 'id'), true));
    }
    $activity = ll_tools_wordset_level_activity('game', array_values($owners), array_keys($owners));
    return $activity + ['game_slug' => $slug, 'word_category_ids' => $owners];
}

/** Hydrate only this freshly revalidated recommendation. Never substitute the wordset-wide game pool. */
function ll_tools_wordset_level_game_entry(int $wordset_id, int $uid, array $activity): ?array {
    $slug = $activity['game_slug'];
    if ($uid <= 0 || !in_array($slug, ll_tools_wordset_level_game_slugs($uid), true)
        || !ll_tools_user_can_view_wordset($wordset_id, $uid)) { return null; }
    $categories = [];
    foreach ($activity['category_ids'] as $cid) {
        if (!ll_tools_user_can_view_category($cid, $uid) || !ll_tools_is_category_enabled_for_game($cid, $slug)) { return null; }
        $categories[$cid] = ['id' => $cid];
    }
    $targets = $activity['word_category_ids'];
    $definition = ll_tools_get_category_game_definitions()[$slug];
    $entry = ['slug' => $slug, 'title' => $definition['label'], 'category_ids' => array_keys($categories), 'launchable' => true];
    if ($slug === 'line-up') {
        $term = get_term($activity['category_ids'][0], 'word-category');
        if (!$term instanceof WP_Term) { return null; }
        $scope = ll_tools_wordset_games_progress_scope($wordset_id, $uid);
        $config = ll_tools_wordset_games_learner_lineup_config($wordset_id, $uid, (int) $term->term_id, ll_tools_wordset_games_lineup_launch_word_cap(), $scope, array_keys($targets));
        $sequence = ll_tools_wordset_games_build_lineup_sequence($wordset_id, $term, 0, $complete, $source, $config);
        if (!$sequence || array_column($sequence['words'], 'id') !== array_keys($targets)) { return null; }
        return $entry + ['sequences' => [$sequence], 'minimum_word_count' => 1, 'available_word_count' => 1,
            'available_sequence_count' => 1, 'launch_sequence_count' => 1, 'launch_sequence_cap' => 1,
            'minimum_sequence_length' => ll_tools_wordset_games_lineup_min_sequence_length()];
    }
    $speaking = null;
    if ($slug === 'speaking-stack') {
        $speaking = ll_tools_wordset_level_speaking_config($wordset_id, $uid);
        if (!$speaking) { return null; }
    }
    $scope = ll_tools_wordset_games_progress_scope($wordset_id, $uid);
    $rows = ll_tools_get_user_word_progress_summary_rows($uid, array_keys($targets), $complete);
    if (!$complete) { return null; }
    foreach ($targets as $wid => $cid) {
        $status = ll_tools_user_progress_word_status($rows[$wid] ?? []);
        if ($scope['has_progress'] ? $status === 'new' : $cid !== $scope['starter_category_id']) {
            unset($targets[$wid]);
        }
    }
    if ($slug === 'bubble-pop' && $targets) {
        $captioned = ll_tools_wordset_games_bubble_captioned_words(array_keys($targets), $wordset_id, $complete);
        if (!$complete) { return null; }
        $targets = array_diff_key($targets, $captioned);
    }
    $words = ll_tools_wordset_level_game_words($wordset_id, $uid, $slug, $targets, $categories, $speaking, $rows);
    $priorities = ll_tools_wordset_games_priorities($wordset_id, $uid, array_keys($categories));
    $ranks = ll_tools_wordset_games_rank_batch($priorities, $rows, array_map(static fn($cid) => [$cid], $targets));
    foreach ($words as $i => $word) { $words[$i]['game_priority'] = $ranks[$word['id']] ?? 0; }
    $count = count($words);
    if ($count < ll_tools_wordset_games_min_word_count()) { return null; }
    $image_choice_count = match ($slug) {
        'bubble-pop' => LL_TOOLS_BUBBLE_POP_CARD_COUNT,
        'space-shooter' => ll_tools_wordset_get_image_game_card_count($wordset_id),
        default => 0,
    };
    if ($image_choice_count && count(array_unique(array_column($words, 'image'))) < $image_choice_count) { return null; }
    if ($speaking) {
        if (isset($speaking['zipa_settings'])) {
            $entry['zipa'] = array_intersect_key($speaking['zipa_settings'], array_flip(['matcher', 'browserModelManifestUrl', 'stackCapture']));
            $entry['round_word_cap'] = LL_TOOLS_ZIPA_ROUND_WORD_LIMIT;
            unset($speaking['zipa_settings']);
        }
        $entry += $speaking;
    }
    return $entry + ['words' => $words, 'minimum_word_count' => ll_tools_wordset_games_min_word_count(),
        'available_word_count' => $count, 'launch_word_count' => $count, 'launch_word_cap' => $count];
}
