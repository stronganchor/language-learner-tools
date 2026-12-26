<?php
if (!defined('WPINC')) { die; }

const LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION = 'll_tools_child_profile_hidden_content';

function ll_tools_child_profile_allows_ipa(?int $user_id = null): bool {
    return ll_tools_child_profile_age_range($user_id) === '';
}

function ll_tools_child_profile_allows_stars(?int $user_id = null): bool {
    return !ll_tools_is_restricted_child_profile($user_id);
}

function ll_tools_child_profile_allows_due_review(?int $user_id = null): bool {
    return !ll_tools_is_restricted_child_profile($user_id);
}

function ll_tools_child_profile_allows_advanced_quizzes(?int $user_id = null): bool {
    return !ll_tools_is_restricted_child_profile($user_id);
}

/** Curated site-local IDs are independent of category names and interface language. */
function ll_tools_child_profile_hidden_content_ids(string $type, ?int $user_id = null): array {
    if (ll_tools_child_profile_age_range($user_id) === '') {
        return [];
    }
    $settings = get_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, []);
    return wp_parse_id_list((array) ($settings[$type] ?? []));
}

function ll_tools_child_profile_hidden_category_ids(?int $user_id = null): array {
    return ll_tools_child_profile_hidden_content_ids('categories', $user_id);
}

/** Apply audience restrictions after reading shared data, without changing the shared cache. */
function ll_tools_child_profile_filter_word_ids(array $word_ids, ?int $user_id = null, ?bool &$complete = null): array {
    $complete = true;
    $hidden_words = ll_tools_child_profile_hidden_content_ids('words', $user_id);
    $hidden_categories = ll_tools_child_profile_hidden_category_ids($user_id);
    $allowed = array_values(array_diff($word_ids, $hidden_words));
    if (!$allowed || !$hidden_categories) {
        return $allowed;
    }

    $categories = ll_tools_get_object_term_ids_map($allowed, 'word-category', $complete, true);
    if (!$complete) {
        return [];
    }
    return array_values(array_filter($allowed, static function ($word_id) use ($categories, $hidden_categories): bool {
        return !array_intersect($categories[$word_id] ?? [], $hidden_categories);
    }));
}

/** A prompt row can display a different word's picture or answer. */
function ll_tools_child_profile_filter_quiz_rows(array $rows, ?int $user_id = null): array {
    if (ll_tools_child_profile_age_range($user_id) === '') {
        return $rows;
    }
    $prompt_ids = wp_parse_id_list(array_column($rows, 'prompt_card_id'));
    if ($prompt_ids) {
        update_meta_cache('post', $prompt_ids);
    }
    $word_fields = array_fill_keys(['id', 'answer_word_id', 'progress_word_id', 'option_image_source_word_id', 'prompt_image_word_id'], true);
    $ids_by_row = [];
    $word_ids = [];
    foreach ($rows as $index => $row) {
        if (!is_array($row)) {
            continue;
        }
        $ids = wp_parse_id_list(array_intersect_key($row, $word_fields));
        $prompt_id = (int) ($row['prompt_card_id'] ?? 0);
        if ($prompt_id > 0) {
            $ids[] = (int) get_post_meta($prompt_id, LL_TOOLS_PROMPT_CARD_PROMPT_IMAGE_WORD_ID_META_KEY, true);
        }
        $ids = array_values(array_filter($ids));
        $ids_by_row[$index] = $ids;
        foreach ($ids as $id) {
            $word_ids[$id] = $id;
        }
    }
    $allowed = array_fill_keys(ll_tools_child_profile_filter_word_ids(array_values($word_ids), $user_id), true);
    return array_values(array_filter($rows, static function ($index) use ($ids_by_row, $allowed): bool {
        foreach ($ids_by_row[$index] ?? [] as $id) {
            if (!isset($allowed[$id])) {
                return false;
            }
        }
        return true;
    }, ARRAY_FILTER_USE_KEY));
}

/** Prevent personalized catalog and cursor keys from surviving age or content changes. */
function ll_tools_child_profile_content_signature(?int $user_id = null): string {
    $age_range = ll_tools_child_profile_age_range($user_id);
    return $age_range === '' ? '' : hash('sha256', $age_range . ':' . wp_json_encode(
        get_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, [])
    ));
}

/** Learn and Practice must be playable with sound or pictures alone. */
function ll_tools_young_child_picture_quiz_config(array $config, string $mode = 'practice'): bool {
    $prompt = $config['prompt_type'] ?? 'audio';
    $option = $config['option_type'] ?? $config['mode'] ?? 'image';
    if ($mode === 'learning') {
        $sign = !empty($config['sign_language_mode']);
        $prompt = ($config['learning_prompt_type'] ?? '') ?: ($sign ? 'image' : $prompt);
        $option = ($config['learning_option_type'] ?? '') ?: ($sign ? 'image' : $option);
    }
    return in_array($prompt, ['audio', 'audio_text_translation', 'audio_text_title', 'image_audio', 'image', 'image_text_translation', 'image_text_title'], true)
        && in_array($option, ['image', 'image_text_translation', 'audio', 'text_audio'], true);
}

/** Use the same unlocked lessons for rendered cards and their direct quiz requests. */
function ll_tools_child_profile_unlocked_quiz_category_ids(int $wordset_id, int $user_id, ?bool &$complete = null, string $mode = ''): array {
    $categories = ll_tools_get_wordset_page_categories($wordset_id, 2, ['defer_previews' => true], $complete);
    if (!$complete) {
        return [];
    }
    $available = ll_tools_wordset_young_child_lessons($wordset_id, $user_id, $categories);
    if (in_array($mode, ['practice', 'learning'], true)) {
        $available = array_filter($available, static fn(array $category): bool => $category[$mode . '_supported']);
    }
    return array_map('intval', array_column($available, 'id'));
}

function ll_tools_child_profile_can_load_quiz_category(int $category_id, array $wordset_ids): bool {
    if (!ll_tools_is_young_child_profile()) {
        return true;
    }
    $user_id = get_current_user_id();
    $wordset_ids = ll_tools_filter_viewable_wordset_ids($wordset_ids, $user_id);
    foreach ($wordset_ids as $wordset_id) {
        if (!in_array($category_id, ll_tools_child_profile_unlocked_quiz_category_ids($wordset_id, $user_id), true)) {
            return false;
        }
    }
    return $wordset_ids !== [];
}

/** The younger profile enters lessons and games directly from the wordset. */
function ll_tools_child_profile_blocked_page_destination(): string {
    if (!ll_tools_is_young_child_profile()) {
        return '';
    }
    if (is_singular('ll_vocab_lesson')) {
        $wordset = get_term((int) get_post_meta(get_queried_object_id(), LL_TOOLS_VOCAB_LESSON_WORDSET_META, true), 'wordset');
    } elseif (is_singular('ll_content_lesson')) {
        $wordset = get_term(ll_tools_get_content_lesson_wordset_id(get_queried_object_id()), 'wordset');
    } elseif (in_array(ll_tools_get_requested_wordset_page_view_raw(), ['progress', 'level', 'games', 'settings', 'hidden-categories', 'classes'], true)) {
        $wordset = ll_tools_get_wordset_page_term();
        if (!$wordset instanceof WP_Term) {
            return '';
        }
    } else {
        return '';
    }
    return $wordset instanceof WP_Term && ll_tools_user_can_view_wordset($wordset)
        ? ll_tools_wordset_page_get_pretty_view_url($wordset) : home_url('/');
}

function ll_tools_child_profile_redirect_unavailable_page(): void {
    $destination = ll_tools_child_profile_blocked_page_destination();
    if ($destination !== '') {
        nocache_headers();
        wp_safe_redirect($destination);
        exit;
    }
}
add_action('template_redirect', 'll_tools_child_profile_redirect_unavailable_page', -1);

add_filter('body_class', static function (array $classes): array {
    if (ll_tools_is_restricted_child_profile()) { $classes[] = 'll-tools-child-learning'; }
    if (ll_tools_is_young_child_profile()) { $classes[] = 'll-tools-young-profile'; }
    return $classes;
});

/** Apply the youngest profile's presentation on ordinary pages as well as LL Tools pages. */
function ll_tools_child_profile_render_young_styles(): void {
    if (!ll_tools_is_young_child_profile()) {
        return;
    }
    ?>
    <style id="ll-tools-young-profile-ui-css">
        html:has(> body.ll-tools-young-profile),
        body.ll-tools-young-profile {
            overscroll-behavior: none;
            touch-action: pan-x pan-y;
        }
        body.ll-tools-young-profile :is(a[href], img, canvas) {
            -webkit-touch-callout: none;
        }
        body.ll-tools-young-profile :is(#colophon, .site-footer, .elementor-location-footer, [role="contentinfo"], footer.wp-block-template-part) {
            display: none !important;
        }
    </style>
    <?php
}
add_action('wp_head', 'll_tools_child_profile_render_young_styles');

/** Keep the normal site search aligned with the learner's visible vocabulary. */
function ll_tools_child_profile_filter_search(WP_Query $query): void {
    if (is_admin() || !$query->is_main_query() || !$query->is_search() || ll_tools_child_profile_age_range() === '') {
        return;
    }
    $excluded = array_merge(ll_tools_child_profile_hidden_content_ids('words'), ll_tools_child_profile_hidden_content_ids('lessons'));
    if ($excluded) {
        $query->set('post__not_in', wp_parse_id_list(array_merge((array) $query->get('post__not_in'), $excluded)));
    }
    $categories = ll_tools_child_profile_hidden_category_ids();
    if ($categories) {
        $query->set('tax_query', ['relation' => 'AND', (array) $query->get('tax_query'), [
            'taxonomy' => 'word-category', 'terms' => $categories, 'operator' => 'NOT IN',
        ]]);
    }
}
add_action('pre_get_posts', 'll_tools_child_profile_filter_search');
