<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_ll_tools_word_rush_deck', 'll_tools_word_rush_deck_ajax');
add_action('wp_ajax_ll_tools_word_rush_score', 'll_tools_word_rush_score_ajax');

function ll_tools_word_rush_request_term(): WP_Term {
    $ws = filter_var($_POST['wordset_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $term = $ws ? get_term($ws, 'wordset') : null;
    if (!current_user_can('view_ll_tools') || !$term instanceof WP_Term || !ll_tools_game_demos_allowed($term)
        || !check_ajax_referer('ll_tools_word_rush_deck', 'nonce', false)) {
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
    $term = ll_tools_word_rush_request_term();
    $cursor = wp_unslash($_POST['cursor'] ?? '');
    if (!is_string($cursor) || ($cursor !== '' && !preg_match('/^[1-9]\d{0,17}:[1-9]\d{0,17}$/D', $cursor))) {
        wp_send_json_error(['code' => 'invalid_cursor'], 400);
    }
    $page = ll_tools_word_rush_page($term, $cursor);
    if ($page === null) {
        wp_send_json_error(['code' => 'deck_unavailable'], 503);
    }
    wp_send_json_success($page);
}

/**
 * Pick a random position, not a random post ID. Only the initial seek counts
 * entries in the learner's (user_id, word_id) index. Shared words keep their
 * study history even when the most recent event was in a different course.
 * The cursor is a position only. Every page rechecks access and membership.
 */
function ll_tools_word_rush_page(WP_Term $term, string $cursor): ?array {
    global $wpdb;
    $uid = get_current_user_id();
    $table = ll_tools_user_progress_table_names()['words'];
    $empty = ['words' => [], 'cursor' => '', 'more' => false];
    if ($cursor === '') {
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE user_id = %d", $uid));
        if ($wpdb->last_error !== '') { return null; }
        if (!$count) { return $empty; }
        $pivot = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT word_id FROM $table WHERE user_id = %d ORDER BY word_id LIMIT 1 OFFSET %d",
            $uid, wp_rand(0, $count - 1)
        ));
        if (!$pivot || $wpdb->last_error !== '') { return null; }
        $after = $pivot - 1;
        $wrapped = false;
    } else {
        [$pivot, $after] = array_map('intval', explode(':', $cursor));
        $wrapped = $after < $pivot;
    }

    // Read up to four candidate windows, with one lookahead. Wrap exactly
    // once and stop before the starting word, including on a sparse page.
    $limit = 48;
    $budget = 4 * $limit;
    $rows = [];
    do {
        $end = $wrapped ? $wpdb->prepare(' AND word_id < %d', $pivot) : '';
        $batch = $wpdb->get_results($wpdb->prepare(
            "SELECT word_id, total_coverage, correct_clean, correct_after_retry, incorrect
             FROM $table WHERE user_id = %d AND word_id > %d $end ORDER BY word_id LIMIT %d",
            $uid, $after, $budget + 1 - count($rows)
        ), ARRAY_A);
        if ($wpdb->last_error !== '') { return null; }
        array_push($rows, ...$batch);
        if ($wrapped || count($rows) > $budget) { break; }
        $wrapped = true;
        $after = 0;
    } while ($pivot > 1);
    if (!$rows) { return $empty; }

    $more = count($rows) > $budget;
    if ($more) { array_pop($rows); }
    $last = (int) end($rows)['word_id'];
    $studied = array_column(array_filter($rows, 'll_tools_user_progress_word_is_studied'), 'word_id');
    $candidates = ll_tools_word_rush_candidates($term, $studied);
    if ($candidates === null) { return null; }

    $words = [];
    $uploads = wp_get_upload_dir();
    foreach (array_chunk($candidates, $limit, true) as $chunk) {
        $cards = ll_tools_word_rush_cards($term, $chunk, $uploads);
        if ($cards === null) { return null; }
        foreach ($chunk as $word_id => $_) {
            if (!isset($cards[$word_id])) { continue; }
            $words[] = $cards[$word_id];
            if (count($words) === $limit) {
                if ($word_id !== array_key_last($candidates)) {
                    $more = true;
                    $last = $word_id;
                }
                break 2;
            }
        }
    }
    shuffle($words);
    return ['words' => $words, 'cursor' => $more ? "$pivot:$last" : '', 'more' => $more];
}

/** One public isolation recording per current course word, irrespective of lesson game settings. */
function ll_tools_word_rush_candidates(WP_Term $term, array $ids): ?array {
    global $wpdb;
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
    $out = [];
    foreach ($ids as $id) {
        foreach ($memberships[$id] ?? [] as $cid) {
            if (isset($allowed[$cid]) && $allowed[$cid]->slug !== 'uncategorized') {
                $out[$id] = ['term' => $allowed[$cid], 'clip' => (int) $by_id[$id]];
                break;
            }
        }
    }
    return $out;
}

/** Use the quiz's effective images and recording-specific option rules, without loading prompt cards. */
function ll_tools_word_rush_cards(WP_Term $term, array $candidates, array $uploads): ?array {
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
            if (!isset($candidates[$id]) || empty($row['image']) || !empty($row['is_specific_wrong_answer_only'])
                || !empty($row['is_prompt_card_support_only'])) { continue; }
            $attachment = get_post((int) $row['image_attachment_id']);
            if (!$attachment || $attachment->post_password !== '' || !in_array($attachment->post_status, ['inherit', 'publish'], true)) {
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
