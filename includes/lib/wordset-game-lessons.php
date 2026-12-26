<?php
if (!defined('ABSPATH')) { exit; }

/** Null means normal play. A bad link must never open the course-wide deck. */
function ll_tools_wordset_games_requested_category(array $request): ?int {
    if (!array_key_exists('ll_game_category', $request)) { return null; }
    $raw = $request['ll_game_category'];
    if ((!is_string($raw) && !is_int($raw)) || !preg_match('/^[1-9][0-9]*$/D', (string) $raw)) { return 0; }
    return (int) filter_var($raw, FILTER_VALIDATE_INT);
}

/** Only games whose entire deck can be built from one vocabulary lesson. */
function ll_tools_wordset_games_lesson_cards(int $wordset_id, int $uid, int $id, ?array $base = null): array {
    if ($id <= 0 || $wordset_id <= 0 || ll_tools_is_young_child_profile($uid)) { return []; }
    $term = ll_tools_resolve_word_category_term($id, $complete);
    if (!$complete || !$term instanceof WP_Term || $term->slug === 'uncategorized') { return []; }
    $owner = ll_tools_get_category_wordset_owner_id($term, $complete);
    if (!$complete || ($owner && $owner !== $wordset_id)) { return []; }
    $settings = ll_tools_get_category_meta_with_source_fallback(
        $term, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, false, $complete
    );
    if (!$complete) { return []; }
    $enabled = ll_tools_normalize_category_enabled_games($settings);
    $bubble = in_array('bubble-pop', $enabled, true);
    $starter = ll_tools_wordset_games_picture_starter($wordset_id);
    $picture = ($bubble || ($starter && $settings === ''))
        && !ll_tools_wordset_games_category_has_caption($term, $wordset_id, $complete) && $complete;
    $allowed = array_filter([
        'frog-pond' => $picture,
        // Bingöl's dragon activity requires its separately reviewed recordings.
        'dragon-hatchery' => $picture && $starter && !ll_tools_bingol_picture_game_term($wordset_id),
        'bubble-pop' => $bubble && $picture,
        'space-shooter' => in_array('space-shooter', $enabled, true),
    ]);
    return array_intersect_key($base ?? ll_tools_wordset_games_base_catalog($uid, $wordset_id), $allowed);
}

/** Use the same visibility and hidden-lesson rules for the picker and AJAX. */
function ll_tools_wordset_games_lesson_options(int $wordset_id, int $uid, ?int $only = null): array {
    if ($wordset_id <= 0 || $only === 0 || ll_tools_is_young_child_profile($uid)
        || !ll_tools_user_can_view_wordset($wordset_id)) { return []; }
    $rows = ll_tools_wordset_games_visible_categories(
        $wordset_id, $uid, '', $complete, min_picture_words: $only === null ? ll_tools_wordset_games_min_word_count() : 0
    );
    if (!$complete || !$rows) { return []; }
    $base = ll_tools_wordset_games_base_catalog($uid, $wordset_id);
    $lessons = ll_tools_wordset_page_get_published_vocab_lesson_category_map($wordset_id);
    if (empty($lessons['complete']) || !empty($lessons['stale'])) { return []; }
    // Batch the password checks for the picker. Launch requests read only the selected lesson.
    if ($only === null) {
        $posts = array_intersect_key($lessons['map'], array_column($rows, 'id', 'id'));
        foreach (array_chunk(array_unique($posts), 200) as $batch) { _prime_post_caches($batch, false, false); }
    }
    $options = [];
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        if ($only !== null && $id !== $only) { continue; }
        $lesson = (int) ($lessons['map'][$id] ?? 0);
        if (!$lesson || post_password_required($lesson)) { continue; }
        $cards = ll_tools_wordset_games_lesson_cards($wordset_id, $uid, $id, $base);
        if (!$cards) { continue; }
        $options[$id] = [
            'category' => $row,
            'cards' => $cards,
            'label' => ll_tools_get_category_display_name($id, ['wordset_ids' => [$wordset_id]]) ?: $row['name'],
        ];
    }
    return $options;
}

/** Check a bounded batch on a single lesson page. Avoid loading a game's full deck here. */
function ll_tools_wordset_games_can_offer_lesson(int $wordset_id, int $category_id, int $user_id = 0): bool {
    $uid = $user_id ?: get_current_user_id();
    $cards = ll_tools_wordset_games_lesson_cards($wordset_id, $uid, $category_id);
    if (!$cards || !ll_tools_user_can_view_wordset($wordset_id) || !ll_tools_user_can_view_category($category_id)) {
        return false;
    }
    $goals = $uid ? ll_tools_get_user_study_goals($uid) : [];
    if (!ll_tools_user_progress_category_ids_in_scope([['id' => $category_id]], [], $goals)) { return false; }
    $ids = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, $category_id, 101, 0, $complete);
    if (!$complete || count($ids) < ll_tools_wordset_games_min_word_count()) { return false; }
    if (count($ids) > 100) { return true; }
    $rows = ll_tools_wordset_games_collect_practice_candidate_rows_for_word_ids($ids, $uid, [$category_id], $complete);
    if (!$complete) { return false; }
    $ids = array_column($rows, 'id');
    if (!isset($cards['space-shooter'])) {
        $captions = ll_tools_wordset_games_bubble_captioned_words($ids, $wordset_id, $complete);
        $ids = array_diff($ids, array_keys($captions));
    }
    return $complete && count($ids) >= ll_tools_wordset_games_min_word_count();
}

/** Revalidate the lesson for every count and launch. No starter, progress or first-level fallback. */
function ll_tools_wordset_games_lesson_catalog(
    int $wordset_id, int $user_id, int $category_id, string $launch_slug = '',
    array $recent_word_ids = [], ?array $cycle_word_ids = null
): array {
    $uid = $user_id ?: get_current_user_id();
    if ($category_id <= 0) { return []; }
    $lesson = ll_tools_wordset_games_lesson_options($wordset_id, $uid, $category_id)[$category_id] ?? null;
    if (!$lesson) { return []; }
    $cards = $lesson['cards'];
    $launch = $launch_slug !== '';
    $catalog = $pools = [];
    foreach ($cards as $slug => $card) {
        if ($launch && $slug !== $launch_slug) { continue; }
        $shooter = $slug === 'space-shooter';
        $type = $shooter ? 'space-shooter' : 'bubble-pop';
        // Frog, Dragon and Bubble share the same caption-free picture count.
        if (!isset($pools[$type])) {
            $cap = $shooter ? ll_tools_wordset_games_space_shooter_launch_word_cap() : ll_tools_wordset_games_bubble_pop_launch_word_cap();
            $plan = ll_tools_wordset_games_build_practice_deferred_count_pool(
                $wordset_id, $uid, $type, $launch ? $cap : 0,
                recent_word_ids: $recent_word_ids, cycle_word_ids: $cycle_word_ids,
                picture_starter_id: in_array($slug, ['frog-pond', 'dragon-hatchery'], true)
                    ? ll_tools_wordset_games_picture_starter($wordset_id) : 0,
                game_lesson: $lesson['category']
            );
            if (!$plan['source_complete'] || $plan['category_ids'] !== [$category_id]) { return []; }
            $pools[$type] = $launch
                ? ll_tools_wordset_games_hydrate_practice_plan($wordset_id, $uid, $type, $cap, $plan)
                : ll_tools_wordset_games_finalize_deferred_count_pool($plan, $type, $cap);
        }
        $pool = $pools[$type];
        $catalog[$slug] = ll_tools_wordset_games_bubble_catalog_entry($card, $pool, $launch)
            + array_intersect_key($pool, ['bubble_cycle' => true]);
    }
    return $catalog;
}
