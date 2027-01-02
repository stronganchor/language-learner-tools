<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_ll_tools_word_rush_deck', 'll_tools_word_rush_deck_ajax');
add_action('wp_ajax_nopriv_ll_tools_word_rush_deck', 'll_tools_word_rush_deck_ajax');
add_action('wp_ajax_ll_tools_word_rush_score', 'll_tools_word_rush_score_ajax');

function ll_tools_word_rush_request_term(bool $allow_guest = false): WP_Term {
    $ws = filter_var($_POST['wordset_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$ws || !check_ajax_referer('ll_tools_word_rush_deck', 'nonce', false)
        || (is_user_logged_in() ? !ll_tools_user_study_can_access() : !$allow_guest)) {
        wp_send_json_error(['code' => 'forbidden'], 403);
    }
    $term = ll_tools_course_picture_game_term($ws);
    if (!$term || (!ll_tools_is_bingol_game_wordset($term) && ll_tools_is_young_child_profile(get_current_user_id()))) {
        wp_send_json_error(['code' => 'forbidden'], 403);
    }
    return $term;
}

function ll_tools_word_rush_score_ajax(): void {
    $term = ll_tools_word_rush_request_term();
    $raw = $_POST['score'] ?? null;
    $score = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    if ($score === false || ($raw !== $score && $raw !== (string) $score)) {
        wp_send_json_error(['code' => 'invalid_score'], 400);
    }

    $result = ll_tools_word_rush_personal_best((int) $term->term_id, $score);
    if ($result === null) {
        wp_send_json_error(['code' => 'score_unavailable'], 503);
    }
    wp_send_json_success($result);
}

/** Keep private game points separate from Practice. A zero score only reads the record. */
function ll_tools_word_rush_personal_best(int $wordset_id, int $score): ?array {
    global $wpdb;

    $uid = get_current_user_id();
    $key = '_ll_tools_word_rush_best_' . get_current_blog_id() . '_' . $wordset_id;
    // Serialize the first insert as well as subsequent improvements across tabs and devices.
    $lock = 'llwr-' . md5(DB_NAME . ':' . $wpdb->usermeta . ':' . $uid . ':' . $key);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) {
        return null;
    }
    try {
        // Login may have primed user metadata before another request raised the record.
        $read = $wpdb->prepare("SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s LIMIT 1", $uid, $key);
        $previous = (int) $wpdb->get_var($read);
        if ($wpdb->last_error !== '') { return null; }
        $record = $score > $previous;
        if ($record && (!update_user_meta($uid, $key, $score, $previous) || (int) $wpdb->get_var($read) !== $score)) {
            return null;
        }
        return ['best' => max($score, $previous), 'previous' => $previous, 'record' => $record];
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function ll_tools_word_rush_deck_ajax(): void {
    $term = ll_tools_word_rush_request_term(allow_guest: true);
    $starter = !is_user_logged_in() || ($_POST['starter'] ?? '') === '1';
    $cursor = wp_unslash($_POST['cursor'] ?? '');
    if (!is_string($cursor) || ($cursor !== '' && ($starter || !preg_match('/^[1-9]\d{0,17}:\d{1,18}(?::[a-f0-9]{24}:\d{1,10})?$/D', $cursor)))) {
        wp_send_json_error(['code' => 'invalid_cursor'], 400);
    }
    $page = $starter ? ll_tools_word_rush_starter_page($term) : ll_tools_word_rush_page($term, $cursor);
    if ($page === null) {
        wp_send_json_error(['code' => 'deck_unavailable'], 503);
    }
    $page['words'] = ll_tools_simple_quiz_picture_rows($page['words'], [(int) $term->term_id]);
    wp_send_json_success($page);
}

/** Guests and learners without a playable studied board get one public starter page.
 * Never read another player's progress, use a client-supplied lesson or follow a cursor.
 */
function ll_tools_word_rush_starter_page(WP_Term $term): ?array {
    if (!ll_tools_is_bingol_game_wordset($term)) {
        $words = ll_tools_word_rush_course_starter($term, wp_get_upload_dir());
        if ($words === null) { return null; }
        shuffle($words);
        return ['words' => $words, 'cursor' => '', 'more' => false];
    }
    $ws = (int) $term->term_id;
    $uid = get_current_user_id();
    $window = ll_tools_wordset_games_bingol_first_level_window($ws, $uid);
    if ($window === null) { return null; }
    if (!$window) {
        $starter = ll_tools_wordset_games_starter_category_id($ws, $complete);
        if (!$complete) { return null; }
        $visible = ll_tools_wordset_games_visible_categories($ws, $uid, 'bubble-pop', $complete);
        if (!$complete) { return null; }
        if (!$starter || !in_array($starter, array_column($visible, 'id'), true)) {
            return ['words' => [], 'cursor' => '', 'more' => false];
        }
        $ids = ll_tools_wordset_games_query_word_ids_for_category_batch($ws, $starter, 192, 0, $complete);
        if (!$complete) { return null; }
        $window = ['ids' => $ids, 'category_ids' => [$starter]];
    }
    $ids = $window['ids'];
    shuffle($ids);
    $candidates = ll_tools_word_rush_candidates($term, array_slice($ids, 0, 192), $window['category_ids']);
    if ($candidates === null) { return null; }
    $words = [];
    $uploads = wp_get_upload_dir();
    foreach (array_chunk($candidates, 48, true) as $chunk) {
        $cards = ll_tools_word_rush_cards($term, $chunk, $uploads);
        if ($cards === null) { return null; }
        array_push($words, ...array_values($cards));
        if (count($words) >= 48) { break; }
    }
    shuffle($words);
    return ['words' => array_slice($words, 0, 48), 'cursor' => '', 'more' => false];
}

/** Only the asynchronous catalog needs this check. Avoid creating audio copies during discovery. */
function ll_tools_word_rush_has_starter(WP_Term $term): bool {
    if ($term->taxonomy !== 'wordset' || !ll_tools_course_picture_game_term((int) $term->term_id)) { return false; }
    if (ll_tools_is_bingol_game_wordset($term)) { return true; }
    return !ll_tools_is_young_child_profile(get_current_user_id()) && (bool) ll_tools_word_rush_course_starter($term, []);
}

/**
 * Fill the two opening rows from the course starter. Smaller lessons may need
 * neighbors. Keep discovery and launch on the same bounded, deterministic read.
 */
function ll_tools_word_rush_course_starter(WP_Term $term, array $uploads): ?array {
    $ws = (int) $term->term_id;
    $visible = ll_tools_wordset_games_visible_categories($ws, get_current_user_id(), ll_tools_course_picture_game_lesson_scope($term), $complete);
    if (!$complete) { return null; }
    if (!$visible) { return []; }
    $ids = array_column($visible, 'id');
    $starter = ll_tools_wordset_games_picture_starter($ws);
    $lessons = array_unique(array_merge(array_intersect([$starter], $ids), $ids));
    $board = [];
    foreach (array_slice($lessons, 0, 4) as $cid) {
        $batch = ll_tools_wordset_games_query_word_ids_for_category_batch($ws, $cid, 24, 0, $complete, true);
        if (!$complete) { return null; }
        $candidates = ll_tools_word_rush_candidates($term, $batch, [$cid]);
        if ($candidates === null) { return null; }
        $cards = ll_tools_word_rush_cards($term, $candidates, $uploads);
        if ($cards === null) { return null; }
        foreach ($cards as $card) {
            foreach ($board as $other) {
                if (ll_tools_word_rush_cards_clash($card, $other)) { continue 2; }
            }
            $board[] = $card;
            if (!$uploads && count($board) >= 6) { return $board; }
        }
        if (count($board) >= 6) { return $board; }
    }
    return [];
}

/** Match Word Rush's opening deal even when the browser finishes decoding cards out of order. */
function ll_tools_word_rush_cards_clash(array $a, array $b): bool {
    if ((int) $a['id'] === (int) $b['id'] || $a['image'] === $b['image'] || $a['audio'] === $b['audio']
        || (int) $a['image_attachment_id'] === (int) $b['image_attachment_id']) { return true; }
    foreach (['title', 'translation'] as $key) {
        $text = ll_tools_flashcards_public_ajax_normalize_option_text($a[$key] ?? '');
        if ($text !== '' && $text === ll_tools_flashcards_public_ajax_normalize_option_text($b[$key] ?? '')) { return true; }
    }
    $text = ll_tools_flashcards_public_ajax_normalize_option_text($a['audio_files'][0]['recording_text'] ?? '');
    if ($text !== '' && $text === ll_tools_flashcards_public_ajax_normalize_option_text($b['audio_files'][0]['recording_text'] ?? '')) {
        return true;
    }
    $allow_similar = false;
    foreach ([[$a, $b], [$b, $a]] as [$source, $other]) {
        $clip = $source['audio_files'][0];
        $blocks = $source['option_blocked_image_keys'] ?? [];
        if ((int) ($source['similar_word_id'] ?? 0) === (int) $other['id']
            || in_array($other['id'], $source['option_blocked_ids'] ?? [])
            || in_array($other['id'], $source['option_blocked_ids_by_recording_type']['isolation'] ?? [])
            || in_array($other['id'], $clip['option_blocked_ids'] ?? [])
            || array_intersect($other['option_image_keys'] ?? [], array_merge(
                $blocks[''] ?? [], $blocks['isolation'] ?? [], $clip['option_blocked_image_keys'] ?? []
            ))) { return true; }
        $other_id = ($other['option_image_source_word_id'] ?? 0) ?: $other['id'];
        if (in_array($other_id, $source['option_similar_image_allowed_ids'] ?? [])) { $allow_similar = true; }
    }
    return !$allow_similar && ll_tools_image_hash_is_similar(
        $a['option_image_hash'] ?? '', $b['option_image_hash'] ?? '',
        max((int) ($a['option_image_hash_threshold'] ?? 0), (int) ($b['option_image_hash_threshold'] ?? 0))
    );
}

/**
 * Keep the goal order fixed for a single traversal. Successful answers can
 * change today's roster while the next page is loading. The private snapshot
 * holds only IDs, never cards, and grants no access to a word.
 */
function ll_tools_word_rush_page(WP_Term $term, string $cursor): ?array {
    global $wpdb;
    $uid = get_current_user_id();
    $ws = (int) $term->term_id;
    $table = ll_tools_word_rush_progress_source($term);
    $empty = ['words' => [], 'cursor' => '', 'more' => false];
    $limit = 48;
    $budget = 4 * $limit;
    $key = "llwr_{$uid}_{$ws}_";
    $token = '';
    $offset = 0;
    $order = [];
    $allowed = null;
    if (!ll_tools_is_bingol_game_wordset($term)) {
        $visible = ll_tools_wordset_games_visible_categories($ws, $uid, ll_tools_course_picture_game_lesson_scope($term), $complete);
        if (!$complete) { return null; }
        if (!$visible) { return $empty; }
        $allowed = array_column($visible, 'id');
    }
    $priorities = ll_tools_wordset_games_priorities($ws, $uid, $allowed, include_hard: true);

    if ($cursor === '') {
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE user_id = %d", $uid));
        if ($wpdb->last_error !== '') { return null; }
        if (!$count) { return $empty; }
        $pivot = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT word_id FROM $table WHERE user_id = %d ORDER BY word_id LIMIT 1 OFFSET %d",
            $uid, wp_rand(0, $count - 1)
        ));
        if (!$pivot || $wpdb->last_error !== '') { return null; }
        $after = 0;
        // Look up the whole compact goal list independently of the random
        // progress window, including fresh stars outside the frozen board.
        $goals = $priorities['goals'];
        $order = array_keys($goals + $priorities['stars']);
        shuffle($order);
        usort($order, static fn($a, $b) => ($goals[$b] ?? 0) <=> ($goals[$a] ?? 0));
    } else {
        $parts = explode(':', $cursor);
        $pivot = (int) $parts[0];
        $after = (int) $parts[1];
        if (isset($parts[2])) {
            $token = $parts[2];
            $offset = (int) $parts[3];
            $saved = get_transient($key . $token);
            // Cache eviction must not strand an endless game. Continue the
            // normal studied-word rotation, which includes all these words.
            if (is_array($saved)) { $order = $saved; }
            else { $token = ''; $offset = 0; }
        }
    }

    // Fill the tail of a short goal page with ordinary studied words. The
    // progress index wraps once, including words last seen in another course.
    $preferred = array_slice($order, $offset, $budget);
    $remaining = $budget - count($preferred);
    $ordinary = ll_tools_word_rush_progress_window($term, $uid, $pivot, $after, $remaining);
    if ($ordinary === null) { return null; }
    $more = count($ordinary) > $remaining || $offset + count($preferred) < count($order);
    if (count($ordinary) > $remaining) { array_pop($ordinary); }
    $ids = array_merge($preferred, array_diff($ordinary, $order));
    $rows = ll_tools_get_user_word_progress_summary_rows($uid, $ids, $complete);
    if (!$complete) { return null; }
    $studied = array_filter($ids, static fn($id) => ll_tools_user_progress_word_is_studied($rows[$id] ?? []));
    $candidates = ll_tools_word_rush_candidates($term, $studied, $allowed);
    if ($candidates === null) { return null; }
    $memberships = array_map(static fn($candidate) => $candidate['categories'], $candidates);
    $ranks = ll_tools_wordset_games_rank_batch($priorities, $rows, $memberships);
    // If the whole goal list fitted, include live priorities from the first
    // progress window before the 48-card cap. This also covers direct visits
    // before today's board exists. Keep ordinary rows in their index order.
    if ($cursor === '' && $ordinary && $ranks) {
        $order = array_keys($ranks);
        shuffle($order);
        usort($order, static fn($a, $b) => $ranks[$b] <=> $ranks[$a]);
        $preferred = $order;
        $candidates = array_replace(array_fill_keys($order, null), $candidates);
    }

    $words = [];
    $uploads = wp_get_upload_dir();
    $next_offset = $offset + count($preferred);
    $next_after = $ordinary ? (int) end($ordinary) : $after;
    foreach (array_chunk($candidates, $limit, true) as $chunk) {
        $cards = ll_tools_word_rush_cards($term, $chunk, $uploads);
        if ($cards === null) { return null; }
        foreach ($chunk as $word_id => $_) {
            if (!isset($cards[$word_id])) { continue; }
            $words[] = ['game_priority' => $ranks[$word_id] ?? 0] + $cards[$word_id];
            if (count($words) === $limit) {
                if ($word_id !== array_key_last($candidates)) {
                    $more = true;
                    $at = array_search($word_id, $preferred, true);
                    if ($at !== false) {
                        $next_offset = $offset + $at + 1;
                        $next_after = $after;
                    } else {
                        $next_after = $word_id;
                    }
                }
                break 2;
            }
        }
    }
    // Sort the emitted cards, never the keyset position used for backfill.
    shuffle($words);
    usort($words, static fn($a, $b) => $b['game_priority'] <=> $a['game_priority']);
    $next = '';
    if ($more) {
        if ($order && !$token) {
            $token = bin2hex(random_bytes(12));
            if (!set_transient($key . $token, $order, 6 * HOUR_IN_SECONDS)) { return null; }
        }
        $next = "$pivot:$next_after" . ($token ? ":$token:$next_offset" : '');
    }
    return ['words' => $words, 'cursor' => $next, 'more' => $more];
}

/** Skip unrelated progress before pagination. A shared word still counts wherever it was learned. */
function ll_tools_word_rush_progress_source(WP_Term $term): string {
    global $wpdb;
    $table = ll_tools_user_progress_table_names()['words'];
    if (ll_tools_is_bingol_game_wordset($term)) { return $table; }
    return $wpdb->prepare(
        "$table JOIN {$wpdb->term_relationships} course ON course.object_id = word_id AND course.term_taxonomy_id = %d",
        $term->term_taxonomy_id
    );
}

/** Return at most the remaining budget plus a single lookahead. Zero starts at the pivot. */
function ll_tools_word_rush_progress_window(WP_Term $term, int $uid, int $pivot, int $after, int $limit): ?array {
    global $wpdb;
    $table = ll_tools_word_rush_progress_source($term);
    $wrapped = $after > 0 && $after < $pivot;
    if (!$after) { $after = $pivot - 1; }
    $ids = [];
    do {
        $end = $wrapped ? $wpdb->prepare(' AND word_id < %d', $pivot) : '';
        $batch = $wpdb->get_col($wpdb->prepare(
            "SELECT word_id FROM $table WHERE user_id = %d AND word_id > %d $end ORDER BY word_id LIMIT %d",
            $uid, $after, $limit + 1 - count($ids)
        ));
        if ($wpdb->last_error !== '') { return null; }
        array_push($ids, ...$batch);
        if ($wrapped || count($ids) > $limit) { break; }
        $wrapped = true;
        $after = 0;
    } while ($pivot > 1);
    return array_map('intval', $ids);
}

/**
 * Insets are too small to read on moving tiles. Check the resolved attachment
 * across all aliases, never the lesson, translated title or masked thumbnail URL.
 */
function ll_tools_word_rush_has_inset(int $attachment_id): bool {
    // Reviewed Bingöl Merkez pictures whose original filenames lack an inset marker.
    static $reviewed = [
        // Olsaydı
        79402, 79404, 79406, 79408, 79410, 79412, 79414, 83573,
        // Yapsın(lar)
        82353, 82355, 82357, 82359, 82361, 82363, 82365, 82367, 82369, 82371,
        82373, 82375, 82377, 82379, 82381, 82383, 82385, 82387, 82389,
        // Yapmasın(lar)
        105188, 105190, 105192, 105194, 105196, 105198, 105200, 105202, 105204, 105206, 105208, 105210,
        105212, 105214, 105216, 105218, 105220, 105222, 105224, 105226, 105228, 105231, 105233, 105235,
        // Family portraits
        75491, 76006, 76080, 76132, 76133, 76134, 76135, 76258, 76260, 76264, 76267,
        // Maps and place names
        84009, 84011, 84013, 84015, 84017, 105136, 105182, 108888,
        // Memories, thoughts and dialogue
        79590, 82945, 83578, 84565, 105160, 105162, 105164, 105245, 105247, 105249,
        105251, 105253, 108182, 108185, 108286, 108295, 108904,
    ];
    if ((in_array($attachment_id, $reviewed, true) && wp_parse_url(home_url('/'), PHP_URL_HOST) === 'zazacaogren.com')
        || get_post_meta($attachment_id, '_ll_tools_picture_in_picture', true) === '1') {
        return true;
    }
    $file = wp_basename((string) get_post_meta($attachment_id, '_wp_attached_file', true));
    return (bool) preg_match('/(?:^|[-_. ])(?:pip|inset|picture[-_ ]in[-_ ]picture)(?:$|[-_. ])/i', $file);
}

/** One public isolation recording per current course word within the allowed lessons. */
function ll_tools_word_rush_candidates(WP_Term $term, array $ids, ?array $allowed_categories = null): ?array {
    global $wpdb;
    // Bingöl Merkez “Hin” needs sentence context. Keep its recordings in lessons,
    // but omit this word from both targets and distractors in isolation-only play.
    if (ll_tools_is_bingol_game_wordset($term)) { $ids = array_diff($ids, [78646]); }
    if (!$ids) { return []; }
    $uid = get_current_user_id();
    $ids = ll_tools_child_profile_filter_word_ids($ids, $uid, $complete);
    if (!$complete) { return null; }
    if (!$ids) { return []; }
    $in = implode(',', array_fill(0, count($ids), '%d'));
    $clips = $wpdb->get_results($wpdb->prepare(
        "SELECT w.ID AS word_id, MAX(a.ID) AS audio_id
         FROM {$wpdb->posts} w
         JOIN {$wpdb->term_relationships} ws ON ws.object_id = w.ID AND ws.term_taxonomy_id = %d
         JOIN {$wpdb->posts} a ON a.post_parent = w.ID
         JOIN {$wpdb->postmeta} path ON path.post_id = a.ID AND path.meta_key = 'audio_file_path'
         LEFT JOIN {$wpdb->postmeta} kind ON kind.post_id = a.ID AND kind.meta_key = 'recording_type'
         WHERE w.ID IN ($in) AND w.post_type = 'words' AND w.post_status = 'publish' AND w.post_password = ''
           AND a.post_type = 'word_audio' AND a.post_status = 'publish' AND a.post_password = ''
           AND TRIM(path.meta_value) <> ''
           AND (kind.meta_value = 'isolation' OR (COALESCE(kind.meta_value, '') = '' AND EXISTS (
               SELECT 1 FROM {$wpdb->term_relationships} r
               JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id
               JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
               WHERE r.object_id = a.ID AND tt.taxonomy = 'recording_type' AND t.slug = 'isolation'
           )))
         GROUP BY w.ID",
        array_merge([(int) $term->term_taxonomy_id], $ids)
    ), ARRAY_A);
    if ($wpdb->last_error !== '') { return null; }
    if (!$clips) { return []; }
    $by_id = array_column($clips, 'audio_id', 'word_id');
    $memberships = ll_tools_get_object_term_ids_map(array_keys($by_id), 'word-category', $complete);
    if (!$complete) { return null; }
    // Both targets and distractors must make sense without the quiz caption.
    $captioned = ll_tools_wordset_games_captioned_words_from_memberships($memberships, (int) $term->term_id, $complete);
    if (!$complete) { return null; }
    $memberships = array_diff_key($memberships, $captioned);
    if (!$memberships) { return []; }
    $categories = array_unique(array_merge(...array_values($memberships)));
    if (!$categories) { return []; }
    $terms = get_terms(['taxonomy' => 'word-category', 'include' => $categories, 'hide_empty' => false]);
    if (is_wp_error($terms) || $wpdb->last_error !== '') { return null; }
    $visible = ll_tools_filter_category_terms_for_user($terms, $uid, $complete);
    if (!$complete) { return null; }
    $ignored = ll_tools_get_user_study_goals($uid)['ignored_category_ids'] ?? [];
    $allowed = array_diff_key(array_column($visible, null, 'term_id'), array_flip($ignored));
    if ($allowed_categories !== null) {
        $allowed = array_intersect_key($allowed, array_flip($allowed_categories));
    }
    // A shared word can have another course's lesson alongside a hidden one here.
    foreach ($allowed as $cid => $lesson) {
        $owner = ll_tools_get_category_wordset_owner_id($lesson, $complete);
        if (!$complete) { return null; }
        if ($lesson->slug === 'uncategorized' || ($owner && $owner !== (int) $term->term_id)) {
            unset($allowed[$cid]);
        }
    }
    $out = [];
    foreach ($ids as $id) {
        $categories = array_values(array_filter($memberships[$id] ?? [], static fn($cid) => isset($allowed[$cid])));
        if (!$categories) { continue; }
        $out[$id] = ['term' => $allowed[$categories[0]], 'clip' => (int) $by_id[$id], 'categories' => $categories];
    }
    return $out;
}

/** Use the quiz's effective images and recording-specific option rules, without loading prompt cards. */
function ll_tools_word_rush_cards(WP_Term $term, array $candidates, array $uploads): ?array {
    $bingol = ll_tools_is_bingol_game_wordset($term);
    $lessons = [];
    foreach ($candidates as $id => $candidate) {
        $lessons[$candidate['term']->term_id][] = $id;
    }
    $cards = [];
    foreach ($lessons as $cid => $ids) {
        $lesson = $candidates[$ids[0]]['term'];
        // These small tiles move continuously. Request the medium derivative
        // through the existing image resolver, preserving masking and fallbacks.
        $size = static fn(): string => 'medium';
        add_filter('ll_tools_quiz_image_size', $size);
        try {
            $rows = ll_get_words_by_category($lesson, 'image', [(int) $term->term_id], [
                'prompt_type' => 'audio', 'option_type' => 'image', '__candidate_word_ids' => $ids,
                '__skip_quiz_config_merge' => true, '__prompt_card_reference_rows' => [],
                '__skip_image_similarity_pairs' => true,
            ], $complete);
        } finally {
            remove_filter('ll_tools_quiz_image_size', $size);
        }
        if (!$complete) { return null; }
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if (!isset($candidates[$id]) || empty($row['image']) || empty($row['image_attachment_id'])
                || (!$bingol && !ll_tools_wordset_games_word_has_supported_image($row))
                || !empty($row['is_specific_wrong_answer_only'])
                || !empty($row['is_prompt_card_support_only'])) { continue; }
            $attachment = get_post((int) $row['image_attachment_id']);
            if (!$attachment || $attachment->post_password !== '' || !in_array($attachment->post_status, ['inherit', 'publish'], true)
                || ll_tools_word_rush_has_inset((int) $attachment->ID)) {
                continue;
            }
            $source = ll_tools_get_canonical_word_image_post_id_for_word($id);
            if ($source && (get_post_status($source) !== 'publish' || get_post_field('post_password', $source, 'raw') !== '')) {
                continue;
            }
            $path = get_post_meta($candidates[$id]['clip'], 'audio_file_path', true);
            $url = ll_tools_resolve_audio_file_url($path);
            foreach ($row['audio_files'] as $file) {
                if ($file['url'] !== $url || !in_array($file['recording_type'], ['isolation', 'unknown'], true)) {
                    continue;
                }
                $file['recording_type'] = 'isolation';
                $file['url'] = ll_tools_game_demo_audio_url(esc_url_raw($url, ['http', 'https']), $uploads);
                if (!$file['url']) { continue; }
                $cards[$id] = [
                    'audio' => $file['url'], 'audio_files' => [$file],
                    'category_id' => $cid, 'category_name' => $lesson->name,
                    'practice_recording_types' => ll_tools_sort_practice_recording_types(
                        array_merge(['isolation'], $row['practice_recording_types'])
                    ),
                ] + array_intersect_key($row, array_flip([
                    'id', 'title', 'translation', 'image', 'image_attachment_id', 'similar_word_id',
                    'option_groups', 'option_blocked_ids', 'option_blocked_ids_by_recording_type',
                    'option_blocked_image_keys', 'option_image_keys', 'option_image_hash',
                    'option_image_hash_threshold', 'option_image_source_word_id', 'option_similar_image_allowed_ids',
                ]));
                break;
            }
        }
    }
    return $cards;
}
