<?php
if (!defined('ABSPATH')) { exit; }

/** These native games can validate their complete target set before opening the player. */
function ll_tools_wordset_level_game_slugs(): array {
    return ['bubble-pop', 'space-shooter', 'unscramble', 'line-up', 'speaking-practice', 'speaking-stack'];
}

/** Legacy single-game recommendation. The level cards use the learner's saved rotation instead. */
function ll_tools_wordset_level_game_suggestion(int $wordset_id, int $uid, int $level, int $now, array $categories,
    array $members, array $studied, int &$cold_batches) {
    if ($wordset_id <= 0 || $uid <= 0) { return null; }
    $slugs = ll_tools_wordset_level_game_slugs();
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
function ll_tools_wordset_level_game_words(int $ws, int $uid, string $slug, array $owners, array $categories, ?array $speaking): array {
    if (isset($speaking['zipa_settings'])) {
        return array_values(ll_tools_zipa_collect_cards($ws, $speaking['zipa_settings'], $slug, $owners)[$slug]);
    }
    $rows = [];
    foreach ($owners as $wid => $cid) {
        $rows[] = ['id' => $wid, 'category_id' => $cid, 'category_ids' => [$cid], 'progress_status' => 'mastered'];
    }
    if ($slug === 'unscramble') { return ll_tools_wordset_games_prepare_unscramble_candidates($ws, $uid, $rows, $categories); }
    if (!$speaking) { return ll_tools_wordset_games_collect_visible_words_for_candidate_pool($ws, $uid, $slug, $rows, $categories)['words']; }
    return ll_tools_wordset_games_prepare_speaking_candidates(
        $ws, $uid, $slug, $rows, $speaking['target_field'], $speaking['target_label'], $slug === 'speaking-stack', $categories
    );
}

/** Return null only once this specific game is known to have too few eligible words. */
function ll_tools_wordset_level_game_for_slug(int $wordset_id, int $uid, string $slug, array $categories, array $members,
    array $studied, int &$cold_batches, ?array $progress = null) {
    if ($wordset_id <= 0 || $uid <= 0 || !in_array($slug, ll_tools_wordset_level_game_slugs(), true)) { return null; }
    if ($slug === 'unscramble' && ll_tools_wordset_hide_lesson_text_for_non_text_quiz($wordset_id)) { return null; }
    $speaking = null;
    if (in_array($slug, ['speaking-practice', 'speaking-stack'], true)) {
        $speaking = ll_tools_wordset_level_speaking_config($wordset_id, $uid);
        if (!$speaking) { return null; }
    }
    $minimum = ll_tools_wordset_games_min_word_count();
    $picture_game = in_array($slug, ['space-shooter', 'bubble-pop'], true);
    $image_choice_count = $picture_game ? ll_tools_wordset_get_image_game_card_count($wordset_id) : 0;
    $kind = $picture_game ? 'picture' : $slug;
    if ($speaking) { $kind .= ':' . md5(wp_json_encode($speaking['zipa_settings'] ?? $speaking['target_field'])); }
    $curated = array_fill_keys($speaking['zipa_settings']['cardIds'] ?? [], true);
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
            && (!$picture_game || ((int) $flags & LL_TOOLS_LEVEL_MEMBER_RECORDED)));
        if ($curated) { $direct = array_intersect_key($direct, $curated); }
        if (!$direct) { continue; }
        $version = ll_tools_wordset_level_member_key($wordset_id, $cid);
        foreach (array_chunk($direct, 24, true) as $batch) {
            $fresh = array_diff_key($batch, $studied, $owners);
            if ($fresh && $speaking && !isset($speaking['zipa_settings'])) {
                $rows = $progress;
                if ($rows === null) {
                    $rows = ll_tools_get_user_word_progress_summary_rows($uid, array_keys($fresh), $complete);
                    if (!$complete) { return ll_tools_wordset_level_read_error(); }
                }
                $fresh = array_filter($fresh, static fn($id) => ll_tools_user_progress_word_status($rows[$id] ?? []) === 'mastered', ARRAY_FILTER_USE_KEY);
            }
            if (!$fresh) { continue; }
            // Cache a small, stable page of media eligibility, independent of today's study.
            $key = 'll_lvl_game_v2_' . md5(wp_json_encode([$kind, $version, array_keys($batch), $uid]));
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
    if ($picture_game && count($images) >= $image_choice_count && count($owners) < $minimum) {
        $owners += array_slice($duplicates, 0, $minimum - count($owners), true);
    }
    if (count($owners) < $minimum) { return null; }
    $activity = ll_tools_wordset_level_activity('game', array_values($owners), array_keys($owners));
    return $activity + ['game_slug' => $slug, 'word_category_ids' => $owners];
}

/** Hydrate only this freshly revalidated recommendation. Never substitute the wordset-wide game pool. */
function ll_tools_wordset_level_game_entry(int $wordset_id, int $uid, array $activity): ?array {
    $slug = $activity['game_slug'];
    if ($uid <= 0 || !in_array($slug, ll_tools_wordset_level_game_slugs(), true)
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
        $sequence = ll_tools_wordset_games_build_lineup_sequence($wordset_id, $term);
        if (!$sequence || array_column($sequence['words'], 'id') !== array_keys($targets)) { return null; }
        return $entry + ['sequences' => [$sequence], 'minimum_word_count' => 1, 'available_word_count' => 1,
            'available_sequence_count' => 1, 'launch_sequence_count' => 1, 'launch_sequence_cap' => 1,
            'minimum_sequence_length' => ll_tools_wordset_games_lineup_min_sequence_length()];
    }
    $speaking = null;
    if (in_array($slug, ['speaking-practice', 'speaking-stack'], true)) {
        $speaking = ll_tools_wordset_level_speaking_config($wordset_id, $uid);
        if (!$speaking) { return null; }
        if (empty($speaking['zipa_settings'])) {
            $rows = ll_tools_get_user_word_progress_summary_rows($uid, array_keys($targets), $complete);
            if (!$complete) { return null; }
            $targets = array_filter($targets, static fn($id) => ll_tools_user_progress_word_status($rows[$id] ?? []) === 'mastered', ARRAY_FILTER_USE_KEY);
        }
    }
    $words = ll_tools_wordset_level_game_words($wordset_id, $uid, $slug, $targets, $categories, $speaking);
    $count = count($words);
    if ($count < ll_tools_wordset_games_min_word_count()) { return null; }
    if (in_array($slug, ['space-shooter', 'bubble-pop'], true)
        && count(array_unique(array_column($words, 'image'))) < ll_tools_wordset_get_image_game_card_count($wordset_id)) { return null; }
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
