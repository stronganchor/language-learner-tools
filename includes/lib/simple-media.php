<?php
defined('WPINC') || exit;

/**
 * Resolve a selected public picture at display time. No attachment lookup by arbitrary URL,
 * no global thumbnail filters and no replacement of masked, signed or external resources.
 */
function ll_tools_simple_picture_url(string $url, int $attachment_id, int $wordset_id, int $category_id = 0): string {
    static $remaining = 96;
    if ($attachment_id <= 0 || $wordset_id <= 0 || $category_id < 0 || !ll_tools_simple_view_requested()
        || !preg_match('/\.(?:webp|avif)$/iD', $url) || $remaining-- <= 0 || ll_tools_should_use_masked_image_proxy()) {
        return $url;
    }
    $uploads = wp_get_upload_dir();
    if (empty($uploads['baseurl']) || !str_starts_with($url, trailingslashit($uploads['baseurl']))
        || ll_tools_get_wordset_visibility($wordset_id, $complete) !== 'public' || !$complete
        || ($category_id > 0 && (ll_tools_get_category_visibility($category_id, $complete) !== 'public' || !$complete))) {
        return $url;
    }
    // A stale row or a wp-image-* class alone is not proof of which attachment is visible.
    $original = (string) wp_get_attachment_url($attachment_id);
    if (!$original || dirname($url) !== dirname($original)) {
        return $url;
    }
    $meta = wp_get_attachment_metadata($attachment_id);
    if ($url !== $original && !in_array(basename($url), array_column((array) ($meta['sizes'] ?? []), 'file'), true)) {
        return $url;
    }
    return ll_tools_simple_lesson_image_url($attachment_id) ?: $url;
}

/** Presentation only. Never write these rows into the shared flashcard or game caches. */
function ll_tools_simple_quiz_picture_rows(array $rows, array $wordset_ids, int $category_id = 0): array {
    if (!$rows || count($wordset_ids) !== 1 || !ll_tools_simple_view_requested() || ll_tools_should_use_masked_image_proxy()) {
        return $rows;
    }
    $wordset_id = (int) reset($wordset_ids);
    foreach (array_slice($rows, 0, 48, true) as $key => $row) {
        if (!is_array($row)) {
            continue;
        }
        $category = $category_id ?: (int) ($row['category_id'] ?? 0);
        if ($category <= 0) {
            continue;
        }
        foreach (['image', 'answer_image'] as $field) {
            $url = (string) ($row[$field] ?? '');
            $attachment = (int) ($row[$field . '_attachment_id'] ?? 0);
            if ($url === '' || !$attachment || !empty($row[$field . '_is_animated_webp'])) {
                continue;
            }
            $replacement = ll_tools_simple_picture_url($url, $attachment, $wordset_id, $category);
            $rows[$key][$field] = $replacement;
            if ($field === 'image' && ($row['unscramble_prompt_image'] ?? '') === $url) {
                $rows[$key]['unscramble_prompt_image'] = $replacement;
            }
        }
    }
    return $rows;
}

/** Convert just the selected course logos after shared shortcode HTML and navigation tokens are final. */
function ll_tools_simple_course_button_images(string $html): string {
    if ($html === '' || !ll_tools_simple_view_requested() || ll_tools_should_use_masked_image_proxy()
        || !class_exists('WP_HTML_Tag_Processor')) {
        return $html;
    }
    $tags = new WP_HTML_Tag_Processor($html);
    $wordset_id = 0;
    $remaining = 48;
    while ($remaining && $tags->next_tag()) {
        if ($tags->get_tag() === 'A') {
            $wordset_id = (int) $tags->get_attribute('data-ll-wordset-id');
        } elseif ($wordset_id > 0 && $tags->get_tag() === 'IMG' && $tags->has_class('ll-wordset-buttons-shortcode__image')) {
            $remaining--;
            $image = ll_tools_get_wordset_button_image_preview_data($wordset_id, 'large', true);
            $url = (string) $tags->get_attribute('src');
            if ($url !== '' && $url === $image['url']) {
                $replacement = ll_tools_simple_picture_url($url, (int) $image['attachment_id'], $wordset_id);
                if ($replacement !== $url) {
                    $tags->set_attribute('src', $replacement);
                }
            }
            $wordset_id = 0;
        }
    }
    return $tags->get_updated_html();
}

/** Only WordPress attachment images embedded in the current LL content lesson. */
function ll_tools_simple_content_lesson_picture(string $html, string $context, int $attachment_id): string {
    if ($context !== 'the_content' || $attachment_id <= 0 || !ll_tools_simple_view_requested()
        || !is_singular('ll_content_lesson') || !in_the_loop() || !class_exists('WP_HTML_Tag_Processor')) {
        return $html;
    }
    $post = get_post();
    if (!$post || $post->ID !== get_queried_object_id() || $post->post_type !== 'll_content_lesson'
        || $post->post_status !== 'publish' || $post->post_password !== '') {
        return $html;
    }
    $tags = new WP_HTML_Tag_Processor($html);
    if (!$tags->next_tag('IMG')) {
        return $html;
    }
    $url = (string) $tags->get_attribute('src');
    $replacement = ll_tools_simple_picture_url($url, $attachment_id, ll_tools_get_content_lesson_wordset_id($post->ID));
    if ($replacement === $url) {
        return $html;
    }
    $tags->set_attribute('src', $replacement);
    $tags->remove_attribute('srcset');
    $tags->remove_attribute('sizes');
    return $tags->get_updated_html();
}
add_filter('wp_content_img_tag', 'll_tools_simple_content_lesson_picture', 20, 3);
