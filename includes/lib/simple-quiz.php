<?php
if (!defined('WPINC')) { die; }

/** Only ordinary learner requests may replace a quiz with a lesson link. */
function ll_tools_simple_quiz_requested(): bool {
    if (!function_exists('ll_tools_simple_view_requested') || !ll_tools_simple_view_requested()
        || is_admin() || wp_doing_ajax() || is_feed() || is_preview()
        || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        return false;
    }
    $allowed = ['ll_simple', 'll_locale', 'll_translation', 'll_text_view', 'mode', 'wordset',
        'lesson_id', 'embed_category', 'll_quiz_page', 'p', 'page_id', 'post_type', 'name', 'pagename',
        'lang', 'gclid', 'fbclid'];
    foreach ($_GET as $key => $value) {
        if (!is_string($value) || (!in_array($key, $allowed, true) && !preg_match('/^utm_[a-z_]+$/iD', (string) $key))) {
            return false;
        }
    }
    return true;
}

/** Use only an exact, existing lesson. Never synchronize posts while rendering a link. */
function ll_tools_simple_quiz_link(int $category_id, int $wordset_id, int $lesson_id = 0): string {
    if ($category_id && !ll_tools_user_can_view_category($category_id)) {
        return '';
    }
    if ($category_id && !$wordset_id) {
        $wordset_id = ll_tools_get_category_wordset_owner_id($category_id, $complete);
        if (!$complete) {
            return '';
        }
        if (!$wordset_id) {
            // A legacy unscoped category can appear in multiple courses. Never guess between them.
            $ids = get_posts([
                'post_type' => 'll_vocab_lesson', 'post_status' => 'publish', 'fields' => 'ids',
                'posts_per_page' => 2, 'no_found_rows' => true,
                'meta_key' => LL_TOOLS_VOCAB_LESSON_CATEGORY_META, 'meta_value' => (string) $category_id,
            ]);
            if (count($ids) === 1) {
                $wordset_id = (int) get_post_meta($ids[0], LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
            }
        }
    }
    $wordset = $wordset_id ? get_term($wordset_id, 'wordset') : null;
    if ($wordset_id && (!$wordset instanceof WP_Term || !ll_tools_user_can_view_wordset($wordset_id))) {
        return '';
    }
    $url = '';
    $label = '';
    if ($category_id && $wordset_id) {
        if (!$lesson_id) {
            $ids = ll_tools_find_published_vocab_lesson_ids($wordset_id, [$category_id], 2);
            $lesson_id = count($ids) === 1 ? (int) $ids[0] : 0;
        }
        $lesson = $lesson_id ? get_post($lesson_id) : null;
        if ($lesson instanceof WP_Post && $lesson->post_status === 'publish' && $lesson->post_password === ''
            && !ll_tools_vocab_lesson_is_preview_only($lesson_id)
            && ll_tools_vocab_lesson_activity_context_is_accessible($lesson_id, $category_id, $wordset_id)) {
            $url = ll_tools_wordset_page_normalize_same_origin_url((string) get_permalink($lesson));
            $title = trim(wp_strip_all_tags(get_the_title($lesson)));
            $label = __('Lesson', 'll-tools-text-domain') . ($title === '' ? '' : ' · ' . $title);
        }
    }
    if ($url === '' && $wordset instanceof WP_Term && ll_tools_content_route_wordset_enabled($wordset)) {
        $url = ll_tools_wordset_page_normalize_same_origin_url(ll_tools_get_wordset_page_view_url($wordset));
        $label = __('All lessons', 'll-tools-text-domain') . ' · ' . $wordset->name;
    }
    if ($url === '') {
        $url = home_url('/#ll-simple');
        $label = get_bloginfo('name') ?: __('Home', 'll-tools-text-domain');
    } else {
        $url = add_query_arg('ll_simple', '1', $url);
    }
    return '<div class="lls-quiz-fallback"><a href="' . esc_url($url) . '">'
        . '<span>' . esc_html(wp_strip_all_tags($label)) . '</span>'
        . '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">'
        . '<path d="M9 5l7 7-7 7"/></svg></a></div>';
}

/** The generated iframe is saved in post_content. Change only this public rendering. */
function ll_tools_simple_quiz_content(string $content): string {
    if (!str_contains($content, 'll-tools-quiz-wrapper')
        || !ll_tools_simple_quiz_requested() || !ll_qp_is_quiz_page_context()) {
        return $content;
    }
    $post = get_post();
    if (!$post instanceof WP_Post || (int) $post->ID !== (int) get_queried_object_id()
        || $post->post_status !== 'publish' || $post->post_password !== '') {
        return $content;
    }
    $category_id = (int) get_post_meta($post->ID, LL_TOOLS_QUIZ_PAGE_CATEGORY_META, true);
    if ($category_id <= 0 || !ll_tools_user_can_view_category($category_id)) {
        return $content;
    }
    // Match the stored embed's course without running the expensive default-course search again.
    $wordset_id = 0;
    if (preg_match('/\bdata-quiz-src="([^"]+)"/', $post->post_content, $match)) {
        $src = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
        parse_str((string) wp_parse_url($src, PHP_URL_QUERY), $args);
        if (isset($args['wordset'])) {
            $wordset = is_string($args['wordset']) ? get_term_by('slug', $args['wordset'], 'wordset') : null;
            if (!$wordset instanceof WP_Term || !ll_tools_user_can_view_wordset($wordset)) {
                return $content;
            }
            $wordset_id = (int) $wordset->term_id;
            $category_id = ll_tools_get_effective_category_id_for_wordset($category_id, $wordset_id, false);
        }
    }
    return ll_tools_simple_quiz_link($category_id, $wordset_id) ?: $content;
}
add_filter('the_content', 'll_tools_simple_quiz_content', 12);
