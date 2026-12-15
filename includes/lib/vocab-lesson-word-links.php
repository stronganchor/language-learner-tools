<?php
if (!defined('WPINC')) { die; }

/**
 * Match a whole title or translation in the current wordset search projection.
 * Never fall back to scanning posts or postmeta when the index is rebuilding.
 */
function ll_tools_vocab_lesson_find_word_alias(int $wordset_id, string $slug): array {
    global $wpdb;

    $needle = ll_tools_wordset_category_search_normalize_value($slug);
    if ($needle === '' || !ll_tools_wordset_category_search_table_exists()) {
        return [];
    }
    $signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);
    $state = ll_tools_get_wordset_category_search_state($wordset_id);
    if (!ll_tools_wordset_category_search_state_is_ready($wordset_id, $signature, $state)) {
        return [];
    }

    // A hyphen can be part of the word or a space in a multi-word expression.
    // Two rows mean two cards or two lessons, so keep the explicit lesson links.
    $phrase = str_replace('-', ' ', $needle);
    $table = ll_tools_wordset_category_search_table_name();
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT word_id, category_id FROM {$table}
         WHERE wordset_id = %d AND generation = %s
           AND (title_normalized IN (%s, %s) OR translation_normalized IN (%s, %s))
         LIMIT 2",
        $wordset_id, $state['published_generation'], $needle, $phrase, $needle, $phrase
    ), ARRAY_A);
    if ($wpdb->last_error !== '' || !is_array($rows) || count($rows) !== 1) {
        return [];
    }
    $final = ll_tools_get_wordset_category_search_state($wordset_id);
    if ($final['published_generation'] !== $state['published_generation']
        || !ll_tools_wordset_category_search_state_is_ready($wordset_id, $signature, $final)) {
        return [];
    }
    return $rows[0];
}

/** Resolve only unmatched /wordset/slug paths, after category and reserved-view routing. */
function ll_tools_vocab_lesson_get_word_redirect_url(): string {
    if (!is_404() || !get_query_var('_ll_try_lesson_word')
        || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
        || ll_tools_is_young_child_profile()) {
        return '';
    }
    $wordset = get_term_by('slug', get_query_var('ll_vocab_lesson_wordset'), 'wordset');
    if (!$wordset instanceof WP_Term) {
        return '';
    }
    $wordset_id = (int) $wordset->term_id;
    $slug = rawurldecode((string) get_query_var('ll_vocab_lesson_category'));
    $path = (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $base = (string) wp_parse_url(trailingslashit(home_url($wordset->slug)), PHP_URL_PATH);
    if (strlen($slug) > 200 || !preg_match('/^[\p{L}\p{M}\p{N}]+(?:-[\p{L}\p{M}\p{N}]+)*$/uD', $slug)
        || rawurldecode(untrailingslashit($path)) !== rawurldecode($base) . $slug
        || !in_array($wordset_id, ll_tools_get_vocab_lesson_wordset_ids(), true)
        || !ll_tools_user_can_view_wordset($wordset_id)) {
        return '';
    }

    $match = ll_tools_vocab_lesson_find_word_alias($wordset_id, $slug);
    if (!$match) {
        return '';
    }
    $word_id = (int) $match['word_id'];
    $category_id = (int) $match['category_id'];
    $word = get_post($word_id);
    $category = get_term($category_id, 'word-category');
    if (!$category instanceof WP_Term || !$word instanceof WP_Post || $word->post_type !== 'words'
        || $word->post_status !== 'publish' || $word->post_password !== '' || !ll_tools_user_can_view_vocab_post($word)
        || !has_term($wordset_id, 'wordset', $word) || !has_term($category_id, 'word-category', $word)) {
        return '';
    }

    $lessons = ll_tools_find_published_vocab_lesson_ids($wordset_id, [$category_id], 2);
    if (count($lessons) !== 1) {
        return '';
    }
    $lesson_id = (int) $lessons[0];
    if (!ll_tools_vocab_lesson_activity_context_is_accessible($lesson_id, $category_id, $wordset_id)
        || get_post_field('post_password', $lesson_id, 'raw') !== ''
        || ll_tools_vocab_lesson_is_preview_only($lesson_id)
        || ll_tools_get_vocab_lesson_activity_settings($lesson_id)['embedded_mode'] !== ''
        || ll_tools_get_vocab_lesson_prompt_card_summary($wordset_id, $category, 1)['has_cards']) {
        return '';
    }

    // Apply the same deepest-category, distractor, image and audio rules as the learner grid.
    $context = ll_tools_vocab_lesson_grid_context($lesson_id, $wordset, $category);
    if (!empty($context['access_denied']) || (int) $context['wordset_id'] !== $wordset_id
        || (int) ($context['category_term']->term_id ?? 0) !== $category_id
        || ll_tools_vocab_lesson_grid_filter_candidate_ids([$word_id], $category_id, $context) !== [$word_id]) {
        return '';
    }
    $url = (string) get_permalink($lesson_id);
    if ($url === '' || untrailingslashit((string) wp_parse_url($url, PHP_URL_PATH)) === untrailingslashit($path)) {
        return '';
    }
    $args = wp_unslash($_GET);
    unset($args['ll_vocab_lesson'], $args['ll_vocab_lesson_wordset'], $args['ll_vocab_lesson_category'], $args['p'], $args['post_type']);
    return wp_validate_redirect(add_query_arg(urlencode_deep($args), $url) . '#word-' . $word_id, '');
}

function ll_tools_vocab_lesson_redirect_word_alias(): void {
    $url = ll_tools_vocab_lesson_get_word_redirect_url();
    if ($url !== '') {
        // A future word edit, duplicate or new category can change the destination.
        nocache_headers();
        if (wp_safe_redirect($url, 302, 'LL Tools Lesson Word')) {
            exit;
        }
    }
}
add_action('template_redirect', 'll_tools_vocab_lesson_redirect_word_alias', 0);
