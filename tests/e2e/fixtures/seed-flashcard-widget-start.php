<?php
/** Disposable standalone-widget fixture; cleanup requires this run's ownership marker. */
if (!defined('ABSPATH')) { exit(1); }

$action = (string) ($args[0] ?? '');
$run_id = (string) ($args[1] ?? '');
if (!in_array($action, ['seed', 'cleanup'], true) || !preg_match('/^[a-f0-9-]{36}$/D', $run_id)) {
    WP_CLI::error('Expected seed|cleanup and a UUID fixture run ID.');
}
$marker = str_replace('-', '', $run_id);
$meta_key = '_ll_tools_e2e_widget_start';
$state_key = 'll_tools_e2e_widget_start_' . $marker;
$state = get_option($state_key, []);
if (!is_array($state) || ($state && ($state['runId'] ?? '') !== $run_id)) {
    WP_CLI::error('Fixture ownership state is invalid.');
}

if ($action === 'cleanup') {
    foreach (array_reverse((array) ($state['posts'] ?? [])) as $id) {
        if (!get_post($id)) { continue; }
        if (get_post_meta($id, $meta_key, true) !== $marker) { WP_CLI::error('Refusing to delete an unowned fixture post.'); }
        if (!wp_delete_post($id, true)) { WP_CLI::error('Fixture post cleanup failed.'); }
    }
    foreach (array_reverse((array) ($state['terms'] ?? [])) as $term) {
        if (!term_exists($term['id'], $term['taxonomy'])) { continue; }
        if (get_term_meta($term['id'], $meta_key, true) !== $marker) { WP_CLI::error('Refusing to delete an unowned fixture term.'); }
        $deleted = wp_delete_term($term['id'], $term['taxonomy']);
        if (!$deleted || is_wp_error($deleted)) { WP_CLI::error('Fixture term cleanup failed.'); }
    }
    delete_option($state_key);
    echo wp_json_encode(['ok' => true]) . "\n";
    return;
}

if ($state) { WP_CLI::error('Fixture run already exists.'); }
$state = ['runId' => $run_id, 'posts' => [], 'terms' => []];
$save = static function () use (&$state, $state_key): void {
    update_option($state_key, $state, false);
    if (get_option($state_key) !== $state) { WP_CLI::error('Fixture checkpoint failed.'); }
};
$save();
$make_term = static function (string $taxonomy, string $label) use (&$state, $save, $marker, $meta_key): int {
    $created = wp_insert_term($label . ' ' . $marker, $taxonomy, ['slug' => 'll-widget-' . $taxonomy . '-' . $marker]);
    if (is_wp_error($created)) { WP_CLI::error($created->get_error_message()); }
    $id = (int) $created['term_id'];
    update_term_meta($id, $meta_key, $marker);
    $state['terms'][] = ['id' => $id, 'taxonomy' => $taxonomy];
    $save();
    return $id;
};
$make_post = static function (array $post) use (&$state, $save, $marker, $meta_key): int {
    $post['meta_input'][$meta_key] = $marker;
    $id = wp_insert_post($post, true);
    if (is_wp_error($id) || !$id) { WP_CLI::error(is_wp_error($id) ? $id->get_error_message() : 'Fixture post creation failed.'); }
    $state['posts'][] = (int) $id;
    $save();
    return (int) $id;
};

wp_set_current_user(0);
$wordset_id = $make_term('wordset', 'Standalone widget');
$category_id = $make_term('word-category', 'Widget words');
update_term_meta($wordset_id, 'll_language', 'English');
update_term_meta($wordset_id, 'll_wordset_word_title_language_role', 'target');
update_term_meta($category_id, 'll_quiz_prompt_type', 'text_translation');
update_term_meta($category_id, 'll_quiz_option_type', 'text_title');
update_term_meta($category_id, 'll_category_visibility', 'public');
ll_tools_set_category_wordset_owner($category_id, $wordset_id, $category_id);

$word_ids = [];
foreach (['sun', 'moon', 'cloud', 'rain', 'snow'] as $index => $title) {
    $id = $make_post([
        'post_type' => 'words', 'post_status' => 'draft', 'post_title' => $title,
        'meta_input' => ['word_translation' => 'Meaning ' . ($index + 1)],
    ]);
    foreach (['wordset' => $wordset_id, 'word-category' => $category_id] as $taxonomy => $term_id) {
        $result = wp_set_object_terms($id, [$term_id], $taxonomy);
        if (is_wp_error($result)) { WP_CLI::error($result->get_error_message()); }
    }
    wp_update_post(['ID' => $id, 'post_status' => 'publish']);
    if (get_post_status($id) !== 'publish') { WP_CLI::error('Fixture word did not publish.'); }
    $word_ids[] = $id;
}
$wordset = get_term($wordset_id, 'wordset');
$page_id = $make_post([
    'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Standalone widget ' . $marker,
    'post_name' => 'll-widget-start-' . $marker,
    'post_content' => sprintf('[flashcard_widget embed="false" wordset="%s" wordset_fallback="false" quiz_mode="practice"]', esc_attr($wordset->slug)),
]);
$quiz_page_id = ll_tools_get_or_create_quiz_page_for_category($category_id);
if (is_wp_error($quiz_page_id) || !$quiz_page_id) {
    WP_CLI::error(is_wp_error($quiz_page_id) ? $quiz_page_id->get_error_message() : 'Fixture quiz page creation failed.');
}
$quiz_page_id = (int) $quiz_page_id;
if ($quiz_page_id > 0) {
    update_post_meta($quiz_page_id, $meta_key, $marker);
    $state['posts'][] = $quiz_page_id;
    $save();
}
ll_tools_bump_category_cache_version([$category_id]);
echo wp_json_encode([
    'ok' => true, 'pagePath' => wp_make_link_relative(get_permalink($page_id)),
    'wordsetId' => $wordset_id, 'categoryId' => $category_id, 'wordIds' => $word_ids,
], JSON_UNESCAPED_SLASHES) . "\n";
