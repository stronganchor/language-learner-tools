<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_ll_game_learning_candidates', 'll_tools_game_learning_candidates_ajax');
add_action('wp_ajax_nopriv_ll_game_learning_candidates', 'll_tools_game_learning_candidates_ajax');

/** This read-only endpoint supplies introductions, never an assessment or a progress event. */
function ll_tools_game_learning_candidates_ajax(): void {
    $slug = $_POST['game_slug'] ?? '';
    $scope = ll_tools_wordset_games_requested_category($_POST);
    $positive = ['options' => ['min_range' => 1]];
    $resume = isset($_POST['resume_word_id']) ? filter_var($_POST['resume_word_id'], FILTER_VALIDATE_INT, $positive) : 0;
    $raw = $_POST['exclude_word_ids'] ?? '';
    if (!filter_var($_POST['wordset_id'] ?? 0, FILTER_VALIDATE_INT, $positive)
        || !in_array($slug, ['bubble-pop', 'space-shooter', 'word-rush'], true)
        || $scope === 0 || $resume === false || !is_string($raw) || strlen($raw) > 960
        || ($raw !== '' && !preg_match('/^[1-9][0-9]*(?:,[1-9][0-9]*){0,47}$/D', $raw))
        || array_intersect_key($_POST, array_flip(['ll_level_game', 'level_game', 'curriculum_level', 'assessment_id', 'test_id']))) {
        wp_send_json_error(['code' => 'invalid_scope'], 400);
    }
    if (!is_string($_POST['nonce'] ?? null) ||
        (is_user_logged_in() && !check_ajax_referer('ll_user_study', 'nonce', false))) {
        wp_send_json_error(['code' => 'forbidden'], 403);
    }
    [$ws, $term] = ll_tools_wordset_games_validate_catalog_request(true);
    $uid = get_current_user_id();
    if (ll_tools_is_wordset_private($term, $complete) || !$complete
        || ($slug === 'word-rush' && !ll_tools_course_picture_game_term($ws))) {
        wp_send_json_error(['code' => 'forbidden'], 403);
    }
    $excluded = $raw === '' ? [] : array_map('intval', explode(',', $raw));
    $words = ll_tools_game_learning_words($term, $slug, $uid, $scope, $resume, $excluded);
    if ($words === null) {
        wp_send_json_error(['code' => 'source_incomplete', 'retryable' => true], 503);
    }
    wp_send_json_success(['wordset_id' => $ws, 'game_slug' => $slug, 'progress_known' => $uid > 0, 'words' => $words]);
}

/**
 * Restrict the ID window before loading pictures, clips or quiz rows. Any personal
 * progress row, including a first encounter with no correct answers, counts as seen.
 * A resume hint affects order only. It cannot add a word to the course or lesson.
 * A reviewed deck may request its exact public IDs, including familiar practice
 * words (user ID zero). An empty allowlist must never become a lesson-wide query.
 */
function ll_tools_game_learning_ids(int $ws, int $cid, int $uid, int $resume, array $excluded, ?array $reviewed = null): ?array {
    global $wpdb;
    $where = '';
    $args = [$ws, $cid];
    if ($uid) {
        $progress = ll_tools_user_progress_table_names()['words'];
        $where = " AND NOT EXISTS (SELECT 1 FROM {$progress} seen WHERE seen.user_id = %d AND seen.word_id = w.ID)";
        $args[] = $uid;
    }
    if ($excluded) {
        $where .= ' AND w.ID NOT IN (' . implode(',', array_fill(0, count($excluded), '%d')) . ')';
        array_push($args, ...$excluded);
    }
    if ($reviewed !== null) {
        if (!$reviewed || count($reviewed) > 50) { return []; }
        $where .= ' AND w.ID IN (' . implode(',', array_fill(0, count($reviewed), '%d')) . ')';
        array_push($args, ...$reviewed);
    }
    // A password-protected take must never leak through the ordinary quiz audio list.
    $sql = "SELECT w.ID FROM {$wpdb->posts} w
            JOIN {$wpdb->term_relationships} course ON course.object_id=w.ID
            JOIN {$wpdb->term_taxonomy} ws ON ws.term_taxonomy_id=course.term_taxonomy_id
                AND ws.taxonomy='wordset' AND ws.term_id=%d
            JOIN {$wpdb->term_relationships} lesson ON lesson.object_id=w.ID
            JOIN {$wpdb->term_taxonomy} cat ON cat.term_taxonomy_id=lesson.term_taxonomy_id
                AND cat.taxonomy='word-category' AND cat.term_id=%d
            WHERE w.post_type='words' AND w.post_status='publish' AND w.post_password=''
                AND NOT EXISTS (SELECT 1 FROM {$wpdb->posts} clip WHERE clip.post_parent=w.ID
                    AND clip.post_type='word_audio' AND clip.post_status='publish' AND clip.post_password<>'')
                {$where}";
    // A point lookup keeps the resume hint out of the regular window's sort.
    $first = 0;
    if ($resume > 0 && !in_array($resume, $excluded, true)) {
        $first = (int) $wpdb->get_var($wpdb->prepare($sql . ' AND w.ID=%d', [...$args, $resume]));
        if ($wpdb->last_error !== '') { return null; }
    }
    $args[] = $reviewed === null ? 24 : count($reviewed);
    $ids = $wpdb->get_col($wpdb->prepare($sql . ' ORDER BY w.ID DESC LIMIT %d', $args));
    if ($wpdb->last_error !== '') { return null; }
    $ids = array_map('intval', $ids);
    return $first ? array_slice(array_unique([$first, ...$ids]), 0, 24) : $ids;
}

function ll_tools_game_learning_has_public_picture(array $row): bool {
    if (empty($row['image_attachment_id']) || trim((string) ($row['title'] ?? '')) === '' || !empty($row['is_specific_wrong_answer_only'])
        || !empty($row['is_prompt_card_support_only']) || !ll_tools_wordset_games_word_has_supported_image($row)) {
        return false;
    }
    $image = get_post((int) $row['image_attachment_id']);
    if (!$image || $image->post_type !== 'attachment' || $image->post_password !== ''
        || !in_array($image->post_status, ['inherit', 'publish'], true)) {
        return false;
    }
    $source = ll_tools_get_canonical_word_image_post_id_for_word((int) $row['id']);
    return !$source || (get_post_status($source) === 'publish' && get_post_field('post_password', $source, 'raw') === '');
}

/** Keep the native option-conflict rules without exposing all of the quiz row's metadata. */
function ll_tools_game_learning_picture_fields(array $row): array {
    return array_intersect_key($row, array_flip([
        'id', 'title', 'label', 'translation', 'category_name', 'image', 'image_attachment_id',
        'image_is_animated_webp', 'similar_word_id', 'option_groups', 'option_blocked_ids',
        'option_blocked_ids_by_recording_type', 'option_blocked_image_keys', 'option_image_keys',
        'option_image_hash', 'option_image_hash_threshold', 'option_image_source_word_id', 'option_similar_image_allowed_ids',
    ]));
}

/** Send only the two public recordings used by this turn. */
function ll_tools_game_learning_card(array $row, int $cid, int $ws, ?int $rush_clip, array $uploads): ?array {
    if (!ll_tools_game_learning_has_public_picture($row)
        || ($rush_clip && ll_tools_word_rush_has_inset((int) $row['image_attachment_id']))) {
        return null;
    }
    $rush_url = $rush_clip ? ll_tools_resolve_audio_file_url(get_post_meta($rush_clip, 'audio_file_path', true)) : '';
    $clips = ['isolation' => [], 'introduction' => []];
    foreach ($row['audio_files'] ?? [] as $file) {
        $type = $file['recording_type'] ?? '';
        if ($rush_clip && $type === 'isolation' && $file['url'] !== $rush_url) { continue; }
        if (!isset($clips[$type])) { continue; }
        $url = esc_url_raw($file['url'] ?? '', ['http', 'https']);
        if (!$url) { continue; }
        $file['url'] = $url;
        $clips[$type][(int) ($file['speaker_user_id'] ?? 0)] ??= $file;
    }
    if (!$clips['isolation'] || !$clips['introduction']) { return null; }
    // Prefer one voice for both clips. Speaker account IDs stay server-side.
    $shared = array_intersect_key($clips['isolation'], $clips['introduction']);
    $speaker = array_key_first($shared);
    $pair = [];
    foreach ($clips as $type => $takes) {
        $file = $takes[$speaker] ?? reset($takes);
        $file['url'] = ll_tools_game_demo_audio_url($file['url'], $uploads);
        unset($file['speaker_user_id'], $file['recording_text'], $file['recording_translation']);
        $pair[$type] = $file;
    }
    if ($pair['isolation']['url'] === $pair['introduction']['url']) { return null; }
    return [
        'category_id' => $cid, 'category_ids' => [$cid], 'wordset_ids' => [$ws],
        'audio' => $pair['isolation']['url'], 'audio_files' => [$pair['isolation'], $pair['introduction']],
        'practice_recording_types' => ['isolation', 'introduction'], 'game_prompt_recording_types' => ['isolation'],
    ] + ll_tools_game_learning_picture_fields($row);
}

/** Hydrate a bounded set of IDs only. An empty candidate filter would load a whole lesson. */
function ll_tools_game_learning_rows(int $ws, int $cid, int $uid, array $word_ids): ?array {
    if (!$word_ids || count($word_ids) > 50) { return []; }
    $category = get_term($cid, 'word-category');
    if (!$category instanceof WP_Term) { return null; }
    $rows = ll_get_words_by_category($category, 'image', [$ws], [
        'prompt_type' => 'audio', 'option_type' => 'image', '__candidate_word_ids' => $word_ids,
        '__skip_quiz_config_merge' => true, '__prompt_card_reference_rows' => [],
    ], $complete);
    if (!$complete) { return null; }
    return array_column(ll_tools_child_profile_filter_quiz_rows($rows, $uid), null, 'id');
}

/**
 * Try at most four visible lessons and hydrate only one small ID batch per lesson.
 * Guests have no durable history. Keep their introductions in one published lesson.
 * Only the original Bingöl Word Rush deck spans lessons regardless of game switches.
 */
function ll_tools_game_learning_words(WP_Term $term, string $slug, int $uid, ?int $only, int $resume, array $excluded): ?array {
    $ws = (int) $term->term_id;
    $rush = $slug === 'word-rush';
    $lesson_game = $rush ? (ll_tools_is_bingol_game_wordset($term) ? '' : ll_tools_course_picture_game_lesson_scope($term)) : $slug;
    $categories = ll_tools_wordset_games_visible_categories($ws, $uid, $lesson_game, $complete);
    if (!$complete) { return null; }
    if (!$categories || (ll_tools_is_young_child_profile($uid) && $slug !== 'bubble-pop')) { return []; }
    $by_id = array_column($categories, null, 'id');
    $lessons = ll_tools_wordset_page_get_published_vocab_lesson_category_map($ws);
    if (empty($lessons['complete']) || !empty($lessons['stale'])) { return null; }
    $allowed = array_intersect_key($by_id, $lessons['map']);
    if ($only !== null) { $allowed = array_intersect_key($allowed, [$only => true]); }
    if ($uid) {
        $known = ll_tools_get_user_study_goals($uid)['placement_known_category_ids'] ?? [];
        $allowed = array_diff_key($allowed, array_flip($known));
    }
    if (ll_tools_is_young_child_profile($uid)) {
        $unlocked = ll_tools_child_profile_unlocked_quiz_category_ids($ws, $uid, $complete, 'learning');
        if (!$complete) { return null; }
        $allowed = array_intersect_key($allowed, array_flip($unlocked));
    }
    $ids = array_keys($allowed);
    shuffle($ids);
    if ($resume && !in_array($resume, $excluded, true)) {
        $members = ll_tools_get_object_term_ids_map([$resume], 'word-category', $complete);
        if (!$complete) { return null; }
        $ids = array_unique(array_merge(array_intersect($ids, $members[$resume] ?? []), $ids));
    }
    $out = $images = [];
    $uploads = wp_get_upload_dir();
    foreach (array_slice($ids, 0, 4) as $cid) {
        $lesson = get_post((int) $lessons['map'][$cid]);
        if (!$lesson || $lesson->post_status !== 'publish' || $lesson->post_password !== ''
            || ll_tools_is_category_private($cid, $complete) || !$complete) { continue; }
        $owner = ll_tools_get_category_wordset_owner_id($cid, $complete);
        if (!$complete) { return null; }
        if ($owner && $owner !== $ws) { continue; }
        $word_ids = ll_tools_game_learning_ids($ws, $cid, $uid, $resume, $excluded);
        if ($word_ids === null) { return null; }
        if (!$word_ids) { continue; }
        if ($rush) {
            $candidates = ll_tools_word_rush_candidates($term, $word_ids, [$cid]);
            if ($candidates === null) { return null; }
            $word_ids = array_keys($candidates);
        } elseif ($slug === 'bubble-pop') {
            $captioned = ll_tools_wordset_games_bubble_captioned_words($word_ids, $ws, $complete);
            if (!$complete) { return null; }
            $word_ids = array_diff($word_ids, array_keys($captioned));
        }
        if (!$word_ids) { continue; }
        $by_word = ll_tools_game_learning_rows($ws, $cid, $uid, $word_ids);
        if ($by_word === null) { return null; }
        foreach ($word_ids as $id) {
            $row = $by_word[$id] ?? null;
            if (!$row || isset($out[$id]) || isset($images[$row['image']])) { continue; }
            $card = ll_tools_game_learning_card($row, $cid, $ws, $rush ? $candidates[$id]['clip'] : null, $uploads);
            if (!$card) { continue; }
            $out[$id] = $card;
            $images[$card['image']] = true;
            if (count($out) === 8) { break 2; }
        }
        if (!$uid && $out) { break; }
    }
    return array_values($out);
}
