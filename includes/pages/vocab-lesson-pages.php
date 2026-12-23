<?php
// /includes/pages/vocab-lesson-pages.php
if (!defined('WPINC')) { die; }
require_once LL_TOOLS_BASE_PATH . '/includes/lib/vocab-lesson-activities.php';
require_once LL_TOOLS_BASE_PATH . '/includes/lib/vocab-lesson-word-links.php';

/**
 * Auto-generated vocab lesson pages:
 * - One lesson per wordset + category pair
 * - Uses [word_grid] shortcode scoped to wordset + category
 * - URL pattern: /{wordset-slug}/{category-slug}
 */

if (!defined('LL_TOOLS_VOCAB_LESSON_CATEGORY_META')) {
    define('LL_TOOLS_VOCAB_LESSON_CATEGORY_META', '_ll_tools_vocab_category_id');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_WORDSET_META')) {
    define('LL_TOOLS_VOCAB_LESSON_WORDSET_META', '_ll_tools_vocab_wordset_id');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_WORD_ORDER_META')) {
    define('LL_TOOLS_VOCAB_LESSON_WORD_ORDER_META', '_ll_tools_vocab_word_order');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META')) {
    define('LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META', '_ll_tools_vocab_preview_only');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_SEPARATOR')) {
    define('LL_TOOLS_VOCAB_LESSON_SEPARATOR', '-');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_RECENT_UPDATE_TRANSIENT')) {
    define('LL_TOOLS_VOCAB_LESSON_RECENT_UPDATE_TRANSIENT', 'll_tools_vocab_lesson_recent_update');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_TRASH_NOTICE_OPTION')) {
    define('LL_TOOLS_VOCAB_LESSON_TRASH_NOTICE_OPTION', 'll_tools_vocab_lesson_trash_notice');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_SYNC_EVENT')) {
    define('LL_TOOLS_VOCAB_LESSON_SYNC_EVENT', 'll_tools_vocab_lesson_sync_event');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_SYNC_STATE_OPTION')) {
    define('LL_TOOLS_VOCAB_LESSON_SYNC_STATE_OPTION', 'll_tools_vocab_lesson_sync_state');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_SYNC_LOCK')) {
    define('LL_TOOLS_VOCAB_LESSON_SYNC_LOCK', 'll_tools_vocab_lesson_sync_lock');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_FULL_SYNC_EVENT')) {
    define('LL_TOOLS_VOCAB_LESSON_FULL_SYNC_EVENT', 'll_tools_vocab_lesson_full_sync_event');
}
if (!defined('LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION')) {
    define('LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION', 'll_tools_vocab_lesson_full_sync_request');
}

function ll_tools_finalize_wordset_page_lesson_cache_invalidation(): void {
    $state = isset($GLOBALS['ll_tools_wordset_page_lesson_cache_invalidation_state'])
        && is_array($GLOBALS['ll_tools_wordset_page_lesson_cache_invalidation_state'])
        ? $GLOBALS['ll_tools_wordset_page_lesson_cache_invalidation_state']
        : [];
    if (empty($state['dirty'])) {
        return;
    }

    $GLOBALS['ll_tools_wordset_page_lesson_cache_invalidation_state'] = [
        'dirty' => false,
        'epoch_bumped' => false,
        'finalizer_registered' => false,
    ];
    remove_action('shutdown', 'll_tools_finalize_wordset_page_lesson_cache_invalidation', PHP_INT_MAX);

    // An early mutation bump can purge while a bounded lesson sync is still
    // running. Permit the final generation to purge both local static files
    // and the edge again after the last write closes that race window.
    if (function_exists('ll_tools_public_static_cache_reset_purge_once_state')) {
        ll_tools_public_static_cache_reset_purge_once_state();
    }
    if (function_exists('ll_tools_cloudflare_static_cache_reset_purge_once_state')) {
        ll_tools_cloudflare_static_cache_reset_purge_once_state();
    }

    if (function_exists('ll_tools_bump_wordset_cache_epoch')) {
        ll_tools_bump_wordset_cache_epoch();
    }
}

function ll_tools_invalidate_wordset_page_lesson_cache(): void {
    $state = isset($GLOBALS['ll_tools_wordset_page_lesson_cache_invalidation_state'])
        && is_array($GLOBALS['ll_tools_wordset_page_lesson_cache_invalidation_state'])
        ? $GLOBALS['ll_tools_wordset_page_lesson_cache_invalidation_state']
        : [
            'dirty' => false,
            'epoch_bumped' => false,
            'finalizer_registered' => false,
        ];

    $state['dirty'] = true;
    if (empty($state['epoch_bumped']) && function_exists('ll_tools_bump_wordset_cache_epoch')) {
        ll_tools_bump_wordset_cache_epoch();
        $state['epoch_bumped'] = true;
    }
    if (empty($state['finalizer_registered'])) {
        add_action('shutdown', 'll_tools_finalize_wordset_page_lesson_cache_invalidation', PHP_INT_MAX, 0);
        $state['finalizer_registered'] = true;
    }

    $GLOBALS['ll_tools_wordset_page_lesson_cache_invalidation_state'] = $state;
}

function ll_tools_maybe_invalidate_wordset_page_lesson_cache_for_post(int $post_id, $post = null): void {
    $post = $post instanceof WP_Post ? $post : get_post($post_id);
    if ($post instanceof WP_Post && $post->post_type === 'll_vocab_lesson') {
        ll_tools_invalidate_wordset_page_lesson_cache();
    }
}
add_action('save_post_ll_vocab_lesson', 'll_tools_maybe_invalidate_wordset_page_lesson_cache_for_post', 30, 3);
add_action('untrashed_post', 'll_tools_maybe_invalidate_wordset_page_lesson_cache_for_post', 30, 1);
add_action('before_delete_post', 'll_tools_maybe_invalidate_wordset_page_lesson_cache_for_post', 30, 2);

function ll_tools_maybe_invalidate_wordset_page_lesson_cache_for_meta(
    $meta_id,
    int $post_id,
    string $meta_key
): void {
    unset($meta_id);
    if (!in_array($meta_key, [
        LL_TOOLS_VOCAB_LESSON_WORDSET_META,
        LL_TOOLS_VOCAB_LESSON_CATEGORY_META,
        LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META,
        LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META,
    ], true)) {
        return;
    }
    if ((string) get_post_type($post_id) === 'll_vocab_lesson') {
        ll_tools_invalidate_wordset_page_lesson_cache();
    }
}
add_action('added_post_meta', 'll_tools_maybe_invalidate_wordset_page_lesson_cache_for_meta', 30, 3);
add_action('updated_post_meta', 'll_tools_maybe_invalidate_wordset_page_lesson_cache_for_meta', 30, 3);
add_action('deleted_post_meta', 'll_tools_maybe_invalidate_wordset_page_lesson_cache_for_meta', 30, 3);

function ll_tools_mark_vocab_lesson_recent_update(): void {
    $ttl = (int) apply_filters('ll_tools_vocab_lesson_recent_update_ttl', 30 * MINUTE_IN_SECONDS);
    if ($ttl < MINUTE_IN_SECONDS) {
        $ttl = MINUTE_IN_SECONDS;
    }

    set_transient(LL_TOOLS_VOCAB_LESSON_RECENT_UPDATE_TRANSIENT, time(), $ttl);
}

function ll_tools_vocab_lesson_recent_update_guard_active(): bool {
    return (bool) get_transient(LL_TOOLS_VOCAB_LESSON_RECENT_UPDATE_TRANSIENT);
}

function ll_tools_vocab_lesson_cleanup_invalid_pages_allowed(array $args): bool {
    if (!array_key_exists('cleanup_invalid', $args)) {
        return false;
    }

    return (bool) $args['cleanup_invalid'];
}

function ll_tools_vocab_lesson_cleanup_unavailable_categories_allowed(array $args): bool {
    if (!array_key_exists('cleanup_unavailable_categories', $args)) {
        return false;
    }

    return (bool) $args['cleanup_unavailable_categories'];
}

function ll_tools_normalize_vocab_lesson_word_order_ids($value, array $allowed_word_ids = []): array {
    $allowed_word_ids = array_values(array_unique(array_filter(array_map('intval', $allowed_word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));

    if (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '') {
            $value = [];
        } elseif ($trimmed[0] === '[' || $trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            $value = is_array($decoded) ? $decoded : preg_split('/[\s,]+/', $trimmed);
        } else {
            $value = preg_split('/[\s,]+/', $trimmed);
        }
    }

    if (!is_array($value)) {
        $value = [];
    }

    $allowed_lookup = !empty($allowed_word_ids) ? array_fill_keys($allowed_word_ids, true) : [];
    $seen = [];
    $ordered_ids = [];

    foreach ($value as $raw_word_id) {
        $word_id = (int) $raw_word_id;
        if ($word_id <= 0 || isset($seen[$word_id])) {
            continue;
        }
        if (!empty($allowed_lookup) && !isset($allowed_lookup[$word_id])) {
            continue;
        }

        $seen[$word_id] = true;
        $ordered_ids[] = $word_id;
    }

    return $ordered_ids;
}

function ll_tools_get_vocab_lesson_manual_word_order(int $lesson_id, array $allowed_word_ids = []): array {
    $lesson_id = (int) $lesson_id;
    if ($lesson_id <= 0) {
        return [];
    }

    return ll_tools_normalize_vocab_lesson_word_order_ids(
        get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORD_ORDER_META, true),
        $allowed_word_ids
    );
}

function ll_tools_reorder_posts_by_word_id_order(array $posts, array $ordered_word_ids): array {
    if (count($posts) < 2 || empty($ordered_word_ids)) {
        return $posts;
    }

    $post_map = [];
    foreach ($posts as $post_obj) {
        $post_id = isset($post_obj->ID) ? (int) $post_obj->ID : 0;
        if ($post_id > 0) {
            $post_map[$post_id] = $post_obj;
        }
    }
    if (count($post_map) < 2) {
        return $posts;
    }

    $ordered = [];
    $used = [];
    foreach ($ordered_word_ids as $word_id) {
        $word_id = (int) $word_id;
        if ($word_id <= 0 || !isset($post_map[$word_id]) || isset($used[$word_id])) {
            continue;
        }

        $ordered[] = $post_map[$word_id];
        $used[$word_id] = true;
    }

    foreach ($posts as $post_obj) {
        $post_id = isset($post_obj->ID) ? (int) $post_obj->ID : 0;
        if ($post_id > 0 && isset($used[$post_id])) {
            continue;
        }

        $ordered[] = $post_obj;
    }

    return $ordered;
}

/**
 * Keep launch button order consistent across vocab lessons and wordset cards.
 *
 * @return string[]
 */
function ll_tools_get_study_launch_mode_order(bool $include_gender = false, ?int $user_id = null): array {
    $modes = ['learning', 'practice', 'listening'];
    if (!ll_tools_child_profile_allows_advanced_quizzes($user_id)) {
        return $modes;
    }

    if ($include_gender) {
        $modes[] = 'gender';
    }

    $modes[] = 'self-check';

    return $modes;
}

function ll_tools_vocab_lesson_category_supports_gender_mode(int $wordset_id, $category): bool {
    global $wpdb;

    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return false;
    }
    if (!function_exists('ll_tools_wordset_has_grammatical_gender') || !ll_tools_wordset_has_grammatical_gender($wordset_id)) {
        return false;
    }

    $category_lookup_complete = true;
    if (!($category instanceof WP_Term)) {
        $wpdb->last_error = '';
        $category = get_term($category, 'word-category');
        $category_lookup_complete = $wpdb->last_error === '' && !is_wp_error($category);
    }
    if (!$category_lookup_complete || !($category instanceof WP_Term) || is_wp_error($category)) {
        return false;
    }

    $category_id = (int) $category->term_id;
    if ($category_id <= 0) {
        return false;
    }

    $min_word_count = (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ);
    $base_config_complete = true;
    if (function_exists('ll_tools_get_category_quiz_config')) {
        ll_tools_get_category_quiz_config($category, $base_config_complete);
    } else {
        $base_config_complete = false;
    }
    $effective_config_complete = true;
    $quiz_config = function_exists('ll_tools_resolve_effective_category_quiz_config')
        ? ll_tools_resolve_effective_category_quiz_config(
            $category,
            $min_word_count,
            [$wordset_id],
            $effective_config_complete
        )
        : (
            function_exists('ll_tools_get_category_quiz_config')
                ? ll_tools_get_category_quiz_config($category, $effective_config_complete)
                : ['prompt_type' => 'audio', 'option_type' => 'image']
        );
    if (!$base_config_complete || !$effective_config_complete) {
        return false;
    }

    $prompt_type = isset($quiz_config['prompt_type']) ? (string) $quiz_config['prompt_type'] : 'audio';
    $option_type = isset($quiz_config['option_type']) ? (string) $quiz_config['option_type'] : 'image';
    $requires_audio = function_exists('ll_tools_quiz_requires_audio')
        ? ll_tools_quiz_requires_audio(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type)
        : ($prompt_type === 'audio' || in_array($option_type, ['audio', 'text_audio'], true));
    $requires_image = function_exists('ll_tools_quiz_requires_image')
        ? ll_tools_quiz_requires_image(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type)
        : (($prompt_type === 'image') || ($option_type === 'image'));

    $category_epoch = function_exists('ll_tools_get_category_cache_epoch')
        ? max(1, (int) ll_tools_get_category_cache_epoch())
        : 1;
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $quiz_content_epoch = function_exists('ll_tools_get_quiz_content_cache_epoch')
        ? ll_tools_get_quiz_content_cache_epoch([$wordset_id])
        : (string) $category_epoch;
    $cache_key = 'll_tools_vocab_lesson_gender_' . md5(wp_json_encode([
        'schema' => 4,
        'wordset_id' => $wordset_id,
        'category_id' => $category_id,
        'prompt_type' => $prompt_type,
        'option_type' => $option_type,
        'category_epoch' => $category_epoch,
        'wordset_epoch' => $wordset_epoch,
        'quiz_content_epoch' => $quiz_content_epoch,
        'min_word_count' => $min_word_count,
    ]));
    $cache_group = 'll_tools_vocab_lesson';
    $cache_ttl = (int) apply_filters('ll_tools_vocab_lesson_gender_support_cache_ttl', 30 * MINUTE_IN_SECONDS);
    if ($cache_ttl < MINUTE_IN_SECONDS) {
        $cache_ttl = MINUTE_IN_SECONDS;
    }

    static $request_cache = [];
    if (array_key_exists($cache_key, $request_cache)) {
        return (bool) $request_cache[$cache_key];
    }

    $cached = wp_cache_get($cache_key, $cache_group);
    if ($cached === false) {
        $cached = get_transient($cache_key);
    }
    if (is_array($cached) && array_key_exists('supported', $cached)) {
        $request_cache[$cache_key] = !empty($cached['supported']);
        return $request_cache[$cache_key];
    }

    $supported = false;
    $word_ids = function_exists('ll_tools_get_lesson_word_ids_for_transcription')
        ? ll_tools_get_lesson_word_ids_for_transcription($wordset_id, $category_id)
        : [];
    if (count($word_ids) >= $min_word_count) {
        $gender_options = function_exists('ll_tools_wordset_get_gender_options')
            ? ll_tools_wordset_get_gender_options($wordset_id)
            : [];
        $gender_lookup = [];
        foreach ($gender_options as $option) {
            $key = strtolower(trim((string) $option));
            if (function_exists('ll_tools_wordset_strip_variation_selectors')) {
                $key = ll_tools_wordset_strip_variation_selectors($key);
            }
            if ($key !== '') {
                $gender_lookup[$key] = true;
            }
        }

        if (!empty($gender_lookup) && function_exists('ll_tools_word_grid_collect_part_of_speech_terms')) {
            $pos_map = ll_tools_word_grid_collect_part_of_speech_terms($word_ids);
            $noun_ids = [];
            foreach ($word_ids as $word_id) {
                $pos_slug = isset($pos_map[$word_id]['slug']) ? strtolower(trim((string) $pos_map[$word_id]['slug'])) : '';
                if ($pos_slug === 'noun') {
                    $noun_ids[] = (int) $word_id;
                }
            }

            if (count($noun_ids) >= $min_word_count) {
                update_meta_cache('post', $noun_ids);
                $audio_by_word = $requires_audio && function_exists('ll_tools_word_grid_collect_audio_files')
                    ? ll_tools_word_grid_collect_audio_files($noun_ids)
                    : [];

                $supported_count = 0;
                foreach ($noun_ids as $word_id) {
                    $gender_raw = (string) get_post_meta($word_id, 'll_grammatical_gender', true);
                    $gender_label = function_exists('ll_tools_wordset_normalize_gender_value_for_options')
                        ? ll_tools_wordset_normalize_gender_value_for_options($gender_raw, $gender_options)
                        : trim($gender_raw);
                    $gender_key = strtolower(trim($gender_label));
                    if ($gender_key === '' || !isset($gender_lookup[$gender_key])) {
                        continue;
                    }
                    if (
                        $requires_image
                        && !(
                            function_exists('ll_tools_word_has_effective_image')
                                ? ll_tools_word_has_effective_image($word_id, true)
                                : (bool) get_post_thumbnail_id($word_id)
                        )
                    ) {
                        continue;
                    }
                    if ($requires_audio && empty($audio_by_word[$word_id])) {
                        continue;
                    }

                    $supported_count++;
                    if ($supported_count >= $min_word_count) {
                        $supported = true;
                        break;
                    }
                }
            }
        }
    }

    $payload = ['supported' => $supported ? 1 : 0];
    $request_cache[$cache_key] = $supported;
    wp_cache_set($cache_key, $payload, $cache_group, $cache_ttl);
    set_transient($cache_key, $payload, $cache_ttl);

    return $supported;
}

function ll_tools_get_vocab_lesson_trash_notice_state(): array {
    $raw = get_option(LL_TOOLS_VOCAB_LESSON_TRASH_NOTICE_OPTION, []);
    if (!is_array($raw)) {
        $raw = [];
    }

    $post_ids = isset($raw['post_ids']) && is_array($raw['post_ids']) ? $raw['post_ids'] : [];
    $post_ids = array_values(array_unique(array_filter(array_map('intval', $post_ids), static function (int $post_id): bool {
        return $post_id > 0;
    })));

    return [
        'post_ids' => $post_ids,
        'updated_at' => isset($raw['updated_at']) ? (int) $raw['updated_at'] : 0,
    ];
}

function ll_tools_save_vocab_lesson_trash_notice_state(array $state): void {
    $post_ids = isset($state['post_ids']) && is_array($state['post_ids']) ? $state['post_ids'] : [];
    $post_ids = array_values(array_unique(array_filter(array_map('intval', $post_ids), static function (int $post_id): bool {
        return $post_id > 0;
    })));

    if (empty($post_ids)) {
        delete_option(LL_TOOLS_VOCAB_LESSON_TRASH_NOTICE_OPTION);
        return;
    }

    update_option(LL_TOOLS_VOCAB_LESSON_TRASH_NOTICE_OPTION, [
        'post_ids' => $post_ids,
        'updated_at' => isset($state['updated_at']) ? (int) $state['updated_at'] : time(),
    ], false);
}

function ll_tools_record_vocab_lesson_trash_notice(array $post_ids): void {
    $post_ids = array_values(array_unique(array_filter(array_map('intval', $post_ids), static function (int $post_id): bool {
        return $post_id > 0;
    })));
    if (empty($post_ids)) {
        return;
    }

    $state = ll_tools_get_vocab_lesson_trash_notice_state();
    $state['post_ids'] = array_values(array_unique(array_merge($state['post_ids'], $post_ids)));
    $state['updated_at'] = time();

    ll_tools_save_vocab_lesson_trash_notice_state($state);
}

function ll_tools_get_trashed_vocab_lesson_notice_post_ids(): array {
    $state = ll_tools_get_vocab_lesson_trash_notice_state();
    if (empty($state['post_ids'])) {
        return [];
    }

    $post_ids = get_posts([
        'post_type' => 'll_vocab_lesson',
        'post_status' => 'trash',
        'posts_per_page' => -1,
        'post__in' => $state['post_ids'],
        'orderby' => 'post__in',
        'fields' => 'ids',
        'no_found_rows' => true,
    ]);

    $post_ids = array_values(array_unique(array_filter(array_map('intval', (array) $post_ids), static function (int $post_id): bool {
        return $post_id > 0;
    })));

    if ($post_ids !== $state['post_ids']) {
        $state['post_ids'] = $post_ids;
        ll_tools_save_vocab_lesson_trash_notice_state($state);
    }

    return $post_ids;
}

function ll_tools_get_vocab_lesson_trash_notice_title(int $post_id): string {
    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'll_vocab_lesson') {
        return sprintf(
            /* translators: %d: vocab lesson post ID. */
            __('Vocab lesson #%d', 'll-tools-text-domain'),
            $post_id
        );
    }

    $title = trim(wp_strip_all_tags((string) get_the_title($post)));
    if ($title === '') {
        return sprintf(
            /* translators: %d: vocab lesson post ID. */
            __('Vocab lesson #%d', 'll-tools-text-domain'),
            $post_id
        );
    }

    return $title;
}

function ll_tools_format_vocab_lesson_trash_notice_message(array $post_ids): string {
    $post_ids = array_values(array_unique(array_filter(array_map('intval', $post_ids), static function (int $post_id): bool {
        return $post_id > 0;
    })));
    if (empty($post_ids)) {
        return '';
    }

    $titles = array_map('ll_tools_get_vocab_lesson_trash_notice_title', $post_ids);
    $count = count($titles);

    if ($count === 1) {
        return sprintf(
            /* translators: %s: vocab lesson title. */
            __('"%s" was moved to the Trash. Use Undo to restore it if this was unintentional.', 'll-tools-text-domain'),
            $titles[0]
        );
    }

    if ($count === 2) {
        return sprintf(
            /* translators: 1: first vocab lesson title, 2: second vocab lesson title. */
            __('"%1$s" and "%2$s" were moved to the Trash. Use Undo to restore them if this was unintentional.', 'll-tools-text-domain'),
            $titles[0],
            $titles[1]
        );
    }

    $additional_count = $count - 2;
    return sprintf(
        /* translators: 1: first vocab lesson title, 2: second vocab lesson title, 3: number of additional vocab lessons. */
        _n(
            '"%1$s", "%2$s", and %3$d additional vocab lesson were moved to the Trash. Use Undo to restore them if this was unintentional.',
            '"%1$s", "%2$s", and %3$d additional vocab lessons were moved to the Trash. Use Undo to restore them if this was unintentional.',
            $additional_count,
            'll-tools-text-domain'
        ),
        $titles[0],
        $titles[1],
        $additional_count
    );
}

function ll_tools_get_vocab_lesson_trash_notice_redirect_url(): string {
    $fallback_url = admin_url('edit.php?post_type=ll_vocab_lesson');
    $request_uri = isset($_SERVER['REQUEST_URI'])
        ? trim((string) wp_unslash((string) $_SERVER['REQUEST_URI']))
        : '';
    if ($request_uri === '') {
        return $fallback_url;
    }

    $url = preg_match('#^https?://#i', $request_uri)
        ? $request_uri
        : home_url($request_uri);
    $url = remove_query_arg([
        'll_vocab_lesson_restore',
        'll_vocab_lesson_restored',
        'll_vocab_lesson_restore_failed',
    ], $url);
    $validated = wp_validate_redirect($url, '');

    return is_string($validated) && $validated !== '' ? $validated : $fallback_url;
}

function ll_tools_enqueue_vocab_lesson_trash_notice_admin_styles(): void {
    if (!is_admin() || !current_user_can('view_ll_tools')) {
        return;
    }
    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
        return;
    }
    if (empty(ll_tools_get_trashed_vocab_lesson_notice_post_ids())) {
        return;
    }

    ll_enqueue_asset_by_timestamp('/css/vocab-lesson-admin.css', 'll-vocab-lesson-admin-css', [], false);
}
add_action('admin_enqueue_scripts', 'll_tools_enqueue_vocab_lesson_trash_notice_admin_styles');

function ll_tools_trash_vocab_lesson_post(int $post_id, array $context = []): bool {
    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'll_vocab_lesson') {
        return false;
    }

    if (!isset($GLOBALS['ll_tools_vocab_lesson_trash_context']) || !is_array($GLOBALS['ll_tools_vocab_lesson_trash_context'])) {
        $GLOBALS['ll_tools_vocab_lesson_trash_context'] = [];
    }

    $GLOBALS['ll_tools_vocab_lesson_trash_context'][$post_id] = [
        'notify' => array_key_exists('notify', $context) ? (bool) $context['notify'] : true,
    ];

    $trashed = wp_trash_post($post_id);
    if (!($trashed instanceof WP_Post)) {
        unset($GLOBALS['ll_tools_vocab_lesson_trash_context'][$post_id]);
        return false;
    }

    return true;
}

function ll_tools_handle_trashed_vocab_lesson_post($post_id): void {
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return;
    }

    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'll_vocab_lesson') {
        return;
    }

    ll_tools_invalidate_wordset_page_lesson_cache();

    $context = [];
    if (!empty($GLOBALS['ll_tools_vocab_lesson_trash_context'][$post_id]) && is_array($GLOBALS['ll_tools_vocab_lesson_trash_context'][$post_id])) {
        $context = $GLOBALS['ll_tools_vocab_lesson_trash_context'][$post_id];
        unset($GLOBALS['ll_tools_vocab_lesson_trash_context'][$post_id]);
    }

    if (array_key_exists('notify', $context) && !$context['notify']) {
        return;
    }

    ll_tools_record_vocab_lesson_trash_notice([$post_id]);
}
add_action('trashed_post', 'll_tools_handle_trashed_vocab_lesson_post');

function ll_tools_get_active_vocab_lesson_page_count(array $wordset_ids = []): int {
    $query_args = [
        'post_type' => 'll_vocab_lesson',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
    ];

    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    if (!empty($wordset_ids)) {
        $query_args['meta_query'] = [
            [
                'key' => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
                'value' => array_map('strval', $wordset_ids),
                'compare' => 'IN',
            ],
        ];
    }

    $post_ids = get_posts($query_args);
    return count((array) $post_ids);
}

function ll_tools_get_active_vocab_lesson_counts_by_wordset(array $wordset_ids): array {
    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    if (empty($wordset_ids)) {
        return [];
    }

    $counts = array_fill_keys($wordset_ids, 0);
    $post_ids = get_posts([
        'post_type' => 'll_vocab_lesson',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'meta_query' => [
            [
                'key' => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
                'value' => array_map('strval', $wordset_ids),
                'compare' => 'IN',
            ],
        ],
    ]);

    foreach ((array) $post_ids as $post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            continue;
        }

        $wordset_id = (int) get_post_meta($post_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
        if ($wordset_id > 0 && array_key_exists($wordset_id, $counts)) {
            $counts[$wordset_id]++;
        }
    }

    return $counts;
}

function ll_tools_vocab_lessons_enabled(): bool {
    $wordset_ids = ll_tools_get_vocab_lesson_wordset_ids();
    $enabled = !empty($wordset_ids);
    return (bool) apply_filters('ll_tools_vocab_lessons_enabled', $enabled, $wordset_ids);
}

function ll_tools_normalize_vocab_lesson_wordset_ids($raw): array {
    if (is_string($raw)) {
        $raw = array_filter(array_map('trim', explode(',', $raw)));
    }
    if (!is_array($raw)) {
        $raw = [];
    }
    $ids = array_map('intval', $raw);
    $ids = array_values(array_unique(array_filter($ids, function ($id) { return $id > 0; })));
    return $ids;
}

function ll_tools_get_vocab_lesson_wordset_ids(): array {
    global $wpdb;

    $ids = ll_tools_normalize_vocab_lesson_wordset_ids(get_option('ll_vocab_lesson_wordsets', []));
    if ($ids === []) {
        return [];
    }

    $wpdb->last_error = '';
    $existing_ids = get_terms([
        'taxonomy' => 'wordset',
        'hide_empty' => false,
        'fields' => 'ids',
        'include' => $ids,
        'orderby' => 'include',
    ]);
    if (is_wp_error($existing_ids) || !is_array($existing_ids) || $wpdb->last_error !== '') {
        return $ids;
    }

    $existing_lookup = array_fill_keys(array_map('intval', $existing_ids), true);
    return array_values(array_filter($ids, static function (int $wordset_id) use ($existing_lookup): bool {
        return isset($existing_lookup[$wordset_id]);
    }));
}

function ll_tools_ensure_vocab_lessons_enabled_for_wordset(int $wordset_id, bool $sync = false): bool {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0 || !term_exists($wordset_id, 'wordset')) {
        return false;
    }

    $enabled_wordset_ids = ll_tools_get_vocab_lesson_wordset_ids();
    $did_change = false;
    if (!in_array($wordset_id, $enabled_wordset_ids, true)) {
        $enabled_wordset_ids[] = $wordset_id;
        sort($enabled_wordset_ids, SORT_NUMERIC);

        $previous_skip_auto_sync = !empty($GLOBALS['ll_tools_vocab_lesson_skip_auto_sync']);
        $GLOBALS['ll_tools_vocab_lesson_skip_auto_sync'] = true;
        update_option('ll_vocab_lesson_wordsets', array_values($enabled_wordset_ids), false);
        if ($previous_skip_auto_sync) {
            $GLOBALS['ll_tools_vocab_lesson_skip_auto_sync'] = true;
        } else {
            unset($GLOBALS['ll_tools_vocab_lesson_skip_auto_sync']);
        }

        set_transient('ll_tools_vocab_lesson_flush_rewrite', 1, 5 * MINUTE_IN_SECONDS);
        ll_tools_invalidate_wordset_page_lesson_cache();
        $did_change = true;
    }

    if ($sync) {
        ll_tools_queue_vocab_lesson_reconciliation($enabled_wordset_ids, [
            'manual' => true,
        ], true);
        ll_tools_schedule_vocab_lesson_sync_event(1);
        if ($did_change) {
            ll_tools_invalidate_wordset_page_lesson_cache();
        }
    }

    return true;
}

function ll_tools_enable_vocab_lessons_for_new_wordset($term_id): void {
    $term_id = (int) $term_id;
    ll_tools_ensure_vocab_lessons_enabled_for_wordset($term_id, false);
}
add_action('created_wordset', 'll_tools_enable_vocab_lessons_for_new_wordset', 20, 1);

function ll_tools_vocab_lesson_build_slug(string $wordset_slug, string $category_slug): string {
    $wordset_slug  = sanitize_title($wordset_slug);
    $category_slug = sanitize_title($category_slug);
    return sanitize_title($wordset_slug . LL_TOOLS_VOCAB_LESSON_SEPARATOR . $category_slug);
}

function ll_tools_get_vocab_lesson_title(WP_Term $category, WP_Term $wordset, bool $localized = false): string {
    $display_name = function_exists('ll_tools_get_category_display_name')
        ? ll_tools_get_category_display_name($category, ['wordset_ids' => [(int) $wordset->term_id], 'use_entity_translation' => $localized])
        : $category->name;
    $title = sprintf(
        __('Vocab: %1$s (%2$s)', 'll-tools-text-domain'),
        $display_name,
        $localized ? ll_tools_get_wordset_display_name($wordset) : $wordset->name
    );

    /**
     * Filter the generated vocab lesson title.
     *
     * @param string  $title
     * @param string  $display_name
     * @param WP_Term $category
     * @param WP_Term $wordset
     */
    return (string) apply_filters('ll_tools_vocab_lesson_title', $title, $display_name, $category, $wordset);
}

function ll_tools_build_vocab_lesson_content(WP_Term $category, WP_Term $wordset): string {
    $category_slug = sanitize_title($category->slug);
    $wordset_slug  = sanitize_title($wordset->slug);
    $content = sprintf('[word_grid category="%s" wordset="%s" deepest_only="1"]', $category_slug, $wordset_slug);

    /**
     * Filter the generated vocab lesson content.
     *
     * @param string  $content
     * @param WP_Term $category
     * @param WP_Term $wordset
     */
    return (string) apply_filters('ll_tools_vocab_lesson_content', $content, $category, $wordset);
}

function ll_tools_get_vocab_lesson_quiz_min_word_count(): int {
    $default_quiz_min = defined('LL_TOOLS_MIN_WORDS_PER_QUIZ') ? (int) LL_TOOLS_MIN_WORDS_PER_QUIZ : 5;
    $quiz_min = (int) apply_filters('ll_tools_quiz_min_words', $default_quiz_min);
    if ($quiz_min < 1) {
        $quiz_min = 1;
    }
    return $quiz_min;
}

function ll_tools_get_vocab_lesson_min_word_count($category = null, int $wordset_id = 0): int {
    $lesson_min = (int) apply_filters('ll_tools_vocab_lesson_min_words', 1, $category, $wordset_id);
    if ($lesson_min < 1) {
        $lesson_min = 1;
    }
    $quiz_min = ll_tools_get_vocab_lesson_quiz_min_word_count();
    return max($lesson_min, $quiz_min);
}

function ll_tools_resolve_vocab_lesson_category_for_wordset(
    $category,
    int $wordset_id,
    bool $create_missing = false,
    ?bool &$complete = null
): ?WP_Term {
    $complete = true;
    if (!($category instanceof WP_Term)) {
        global $wpdb;
        $wpdb->last_error = '';
        $category = get_term($category, 'word-category');
        $complete = $wpdb->last_error === '' && !is_wp_error($category);
    }
    if (!($category instanceof WP_Term) || is_wp_error($category)) {
        return null;
    }

    $wordset_id = (int) $wordset_id;
    if ($wordset_id > 0 && function_exists('ll_tools_get_effective_category_id_for_wordset')) {
        global $wpdb;
        $wpdb->last_error = '';
        $effective_category_id = (int) ll_tools_get_effective_category_id_for_wordset((int) $category->term_id, $wordset_id, $create_missing);
        $complete = $complete && $wpdb->last_error === '';
        if ($effective_category_id > 0 && $effective_category_id !== (int) $category->term_id) {
            $wpdb->last_error = '';
            $effective_category = get_term($effective_category_id, 'word-category');
            $complete = $complete && $wpdb->last_error === '' && !is_wp_error($effective_category);
            if ($effective_category instanceof WP_Term && !is_wp_error($effective_category)) {
                return $effective_category;
            }
        }
    }

    return $category;
}

function ll_tools_get_vocab_lesson_category_meta_candidates(
    int $category_id,
    int $wordset_id,
    ?bool &$complete = null
): array {
    $complete = true;
    $require_complete = func_num_args() >= 3;
    $category_ids = array_values(array_unique(array_filter([
        $category_id,
    ], static function (int $id): bool {
        return $id > 0;
    })));

    if ($category_id <= 0 || $wordset_id <= 0) {
        return $category_ids;
    }

    if ($require_complete && function_exists('ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete')) {
        $effective_category_ids = ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete(
            [$category_id],
            $wordset_id,
            false
        );
        if ($effective_category_ids === null) {
            $complete = false;
        }
        $effective_category_id = (int) (($effective_category_ids ?? [])[0] ?? 0);
        if ($effective_category_id > 0) {
            $category_ids[] = $effective_category_id;
        }
    } elseif (function_exists('ll_tools_get_effective_category_id_for_wordset')) {
        if ($require_complete) {
            global $wpdb;
            $wpdb->last_error = '';
        }
        $effective_category_id = (int) ll_tools_get_effective_category_id_for_wordset($category_id, $wordset_id, false);
        if ($require_complete) {
            $complete = $wpdb->last_error === '';
        }
        if ($effective_category_id > 0) {
            $category_ids[] = $effective_category_id;
        }
    }

    if (function_exists('ll_tools_get_category_isolation_source_id')) {
        if ($require_complete) {
            $source_complete = true;
            $source_category_id = (int) ll_tools_get_category_isolation_source_id($category_id, $source_complete);
            $complete = $complete && $source_complete;
        } else {
            $source_category_id = (int) ll_tools_get_category_isolation_source_id($category_id);
        }
        if ($source_category_id > 0) {
            $category_ids[] = $source_category_id;
        }
    }

    return array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    })));
}

function ll_tools_vocab_lesson_category_requires_images(
    $category,
    int $wordset_id = 0,
    ?bool &$complete = null
): bool {
    $complete = true;
    if (!function_exists('ll_tools_get_category_quiz_config')) {
        $complete = false;
        return true;
    }
    $config_complete = true;
    $config = ll_tools_get_category_quiz_config($category, $config_complete);
    $complete = $config_complete;
    if ($wordset_id > 0 && function_exists('ll_tools_apply_wordset_quiz_presentation_overrides')) {
        $presentation_complete = true;
        $config = ll_tools_apply_wordset_quiz_presentation_overrides(
            (array) $config,
            [$wordset_id],
            $presentation_complete
        );
        $complete = $complete && $presentation_complete;
    }
    $prompt_type = (string) ($config['prompt_type'] ?? 'audio');
    $option_type = (string) ($config['option_type'] ?? '');
    return function_exists('ll_tools_quiz_requires_image')
        ? ll_tools_quiz_requires_image(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type)
        : (($prompt_type === 'image') || ($option_type === 'image'));
}

function ll_tools_get_vocab_lesson_prompt_card_category_context(int $wordset_id, $category): array {
    if ($wordset_id <= 0) {
        return [];
    }

    $original_category_id = 0;
    if ($category instanceof WP_Term) {
        $original_category_id = (int) $category->term_id;
    } elseif (is_numeric($category)) {
        $original_category_id = (int) $category;
    }

    $resolved_category = ll_tools_resolve_vocab_lesson_category_for_wordset($category, $wordset_id);
    if (!($resolved_category instanceof WP_Term) || is_wp_error($resolved_category)) {
        return [];
    }

    if (function_exists('ll_tools_user_can_view_category') && !ll_tools_user_can_view_category($resolved_category)) {
        return [];
    }

    $category_ids = ll_tools_get_vocab_lesson_category_meta_candidates((int) $resolved_category->term_id, $wordset_id);
    if ($original_category_id > 0 && $original_category_id !== (int) $resolved_category->term_id) {
        $category_ids = array_merge($category_ids, ll_tools_get_vocab_lesson_category_meta_candidates($original_category_id, $wordset_id));
    }
    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    })));
    if (empty($category_ids)) {
        return [];
    }

    $category_context = [
        'term' => $resolved_category,
        'term_id' => (int) $resolved_category->term_id,
        'slug' => (string) $resolved_category->slug,
        'label' => (string) $resolved_category->name,
        'query_field' => 'term_id',
        'query_terms' => $category_ids,
    ];

    return $category_context;
}

function ll_tools_get_vocab_lesson_prompt_card_summary(int $wordset_id, $category, int $shell_limit = 3): array {
    $summary = [
        'has_cards' => false,
        'shell_count' => 0,
    ];
    if (!function_exists('ll_tools_get_prompt_card_ids_for_category_context')) {
        return $summary;
    }

    $category_context = ll_tools_get_vocab_lesson_prompt_card_category_context($wordset_id, $category);
    if (empty($category_context)) {
        return $summary;
    }

    $shell_limit = max(1, min(3, $shell_limit));
    $ids = ll_tools_get_prompt_card_ids_for_category_context($category_context, [$wordset_id], $shell_limit);

    return [
        'has_cards' => !empty($ids),
        'shell_count' => count($ids),
    ];
}

function ll_tools_get_vocab_lesson_prompt_card_posts(int $wordset_id, $category, bool $deepest_only = true): array {
    if (
        !function_exists('ll_tools_get_prompt_card_posts_for_category_context')
        || !function_exists('ll_tools_get_prompt_card_data')
    ) {
        return [];
    }

    $category_context = ll_tools_get_vocab_lesson_prompt_card_category_context($wordset_id, $category);
    if (empty($category_context)) {
        return [];
    }

    $posts = ll_tools_get_prompt_card_posts_for_category_context($category_context, [$wordset_id]);
    if (!$deepest_only || empty($posts) || !function_exists('ll_get_deepest_categories')) {
        return $posts;
    }

    $category_lookup = array_fill_keys((array) ($category_context['query_terms'] ?? []), true);
    return array_values(array_filter($posts, static function ($post) use ($category_lookup): bool {
        if (!($post instanceof WP_Post) || empty($post->ID)) {
            return false;
        }

        $deepest_terms = ll_get_deepest_categories((int) $post->ID);
        foreach ((array) $deepest_terms as $term) {
            $term_id = isset($term->term_id) ? (int) $term->term_id : 0;
            if ($term_id > 0 && isset($category_lookup[$term_id])) {
                return true;
            }
        }

        return false;
    }));
}

/**
 * @return int[]
 */
function ll_tools_get_vocab_lesson_prompt_card_preview_ids(int $wordset_id, $category, int $limit = 2, int $offset = 0, ?bool &$complete = null): array {
    $complete = true;
    $wordset_id = (int) $wordset_id;
    $limit = max(1, min(100, (int) $limit));
    $offset = max(0, (int) $offset);
    if ($wordset_id <= 0 || !function_exists('ll_tools_get_prompt_card_data_for_ids')) {
        return [];
    }

    $original_category_id = 0;
    if ($category instanceof WP_Term) {
        $original_category_id = (int) $category->term_id;
    } elseif (is_numeric($category)) {
        $original_category_id = (int) $category;
    }

    $category_resolution_complete = true;
    $resolved_category = ll_tools_resolve_vocab_lesson_category_for_wordset(
        $category,
        $wordset_id,
        false,
        $category_resolution_complete
    );
    $complete = $category_resolution_complete;
    if (!$category_resolution_complete || !($resolved_category instanceof WP_Term) || is_wp_error($resolved_category)) {
        return [];
    }

    if (function_exists('ll_tools_user_can_view_category') && !ll_tools_user_can_view_category($resolved_category)) {
        return [];
    }

    $category_ids = ll_tools_get_vocab_lesson_category_meta_candidates((int) $resolved_category->term_id, $wordset_id);
    if ($original_category_id > 0 && $original_category_id !== (int) $resolved_category->term_id) {
        $category_ids = array_merge($category_ids, ll_tools_get_vocab_lesson_category_meta_candidates($original_category_id, $wordset_id));
    }
    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    })));
    if (empty($category_ids)) {
        return [];
    }

    $wordset_tt_complete = true;
    $wordset_tt_id = function_exists('ll_tools_vocab_lesson_get_wordset_term_taxonomy_id')
        ? ll_tools_vocab_lesson_get_wordset_term_taxonomy_id($wordset_id, $wordset_tt_complete)
        : 0;
    if (!function_exists('ll_tools_vocab_lesson_get_wordset_term_taxonomy_id')) {
        $wordset_tt_complete = false;
    }
    $depth_rows_complete = true;
    $depth_rows = function_exists('ll_tools_vocab_lesson_get_word_category_depth_rows')
        ? ll_tools_vocab_lesson_get_word_category_depth_rows($depth_rows_complete)
        : [];
    if (!function_exists('ll_tools_vocab_lesson_get_word_category_depth_rows')) {
        $depth_rows_complete = false;
    }
    $depth_table_sql = function_exists('ll_tools_vocab_lesson_build_depth_table_sql')
        ? ll_tools_vocab_lesson_build_depth_table_sql($depth_rows)
        : '';
    $complete = $complete && $wordset_tt_complete && $depth_rows_complete;
    if ($wordset_tt_id <= 0 || $depth_table_sql === '') {
        return [];
    }

    global $wpdb;

    $prompt_card_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') ? LL_TOOLS_PROMPT_CARD_POST_TYPE : 'll_prompt_card';
    $category_placeholders = implode(',', array_fill(0, count($category_ids), '%d'));
    $sql = "
        SELECT DISTINCT posts.ID
        FROM {$wpdb->posts} AS posts
        INNER JOIN {$wpdb->term_relationships} AS wordset_relationships
            ON wordset_relationships.object_id = posts.ID
            AND wordset_relationships.term_taxonomy_id = %d
        INNER JOIN {$wpdb->term_relationships} AS category_relationships
            ON category_relationships.object_id = posts.ID
        INNER JOIN {$depth_table_sql} AS category_depths
            ON category_depths.term_taxonomy_id = category_relationships.term_taxonomy_id
        LEFT JOIN {$wpdb->term_relationships} AS deeper_relationships
            ON deeper_relationships.object_id = posts.ID
        LEFT JOIN {$depth_table_sql} AS deeper_depths
            ON deeper_depths.term_taxonomy_id = deeper_relationships.term_taxonomy_id
            AND deeper_depths.depth > category_depths.depth
        WHERE category_depths.term_id IN ({$category_placeholders})
            AND posts.post_type = %s
            AND posts.post_status = %s
            AND deeper_depths.term_taxonomy_id IS NULL
        ORDER BY posts.menu_order ASC, posts.post_title ASC, posts.ID ASC
        LIMIT %d
        OFFSET %d
    ";
    $params = array_merge([$wordset_tt_id], $category_ids, [$prompt_card_post_type, 'publish', $limit, $offset]);

    $wpdb->last_error = '';
    $rows = $wpdb->get_col($wpdb->prepare($sql, $params));
    $complete = $complete && $wpdb->last_error === '';
    return array_values(array_filter(array_map('intval', (array) $rows), static function (int $post_id): bool {
        return $post_id > 0;
    }));
}

/**
 * @return array<int,array<string,mixed>>
 */
function ll_tools_get_vocab_lesson_prompt_card_preview_data(
    int $wordset_id,
    $category,
    int $limit = 2,
    int $offset = 0,
    ?bool &$complete = null,
    ?int &$fetched_source_count = null
): array {
    $complete = true;
    $fetched_source_count = 0;
    $query_limit = min(100, max(1, (int) $limit));
    $ids_complete = true;
    $prompt_card_ids = ll_tools_get_vocab_lesson_prompt_card_preview_ids($wordset_id, $category, $query_limit, $offset, $ids_complete);
    $fetched_source_count = count($prompt_card_ids);
    $complete = $ids_complete;
    if (empty($prompt_card_ids) || !function_exists('ll_tools_get_prompt_card_reference_data_for_ids')) {
        if (!function_exists('ll_tools_get_prompt_card_reference_data_for_ids')) {
            $complete = false;
        }
        return [];
    }

    $data_complete = true;
    $data = ll_tools_get_prompt_card_reference_data_for_ids($prompt_card_ids, false, $data_complete);
    $complete = $complete && $data_complete;
    return $data;
}

function ll_tools_get_vocab_lesson_prompt_card_preview_image_word_ids(int $wordset_id, $category, int $limit = 2, ?bool &$complete = null): array {
    $complete = true;
    $limit = max(1, (int) $limit);
    $word_ids = [];
    $seen = [];
    $query_limit = min(100, max($limit * 5, $limit, 10));
    $scan_limit = max($query_limit, min(1000, (int) apply_filters(
        'll_tools_vocab_lesson_prompt_preview_scan_limit',
        300,
        $wordset_id,
        $category,
        $limit
    )));
    $offset = 0;
    $scanned = 0;

    do {
        if ($scanned >= $scan_limit) {
            $complete = false;
            break;
        }
        $page_limit = min($query_limit, $scan_limit - $scanned);
        $page_complete = true;
        $fetched_source_count = 0;
        $cards = ll_tools_get_vocab_lesson_prompt_card_preview_data(
            $wordset_id,
            $category,
            $page_limit,
            $offset,
            $page_complete,
            $fetched_source_count
        );
        $complete = $complete && $page_complete;
        if ($fetched_source_count <= 0) {
            break;
        }

        foreach ($cards as $card) {
            if (!is_array($card)) {
                continue;
            }

            $image_word_id = (int) ($card['prompt_image_word_id'] ?? 0);
            if ($image_word_id <= 0) {
                $image_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
            }
            if ($image_word_id <= 0 || isset($seen[$image_word_id])) {
                continue;
            }

            $seen[$image_word_id] = true;
            $word_ids[] = $image_word_id;
            if (count($word_ids) >= $limit) {
                break 2;
            }
        }

        $scanned += $fetched_source_count;
        $offset += $fetched_source_count;
    } while ($fetched_source_count >= $page_limit);

    return $word_ids;
}

function ll_tools_get_vocab_lesson_prompt_card_preview_pairs(int $wordset_id, $category, int $limit = 2, ?bool &$complete = null): array {
    $complete = true;
    $limit = max(1, (int) $limit);
    $pairs = [];
    $seen = [];
    $query_limit = min(100, max($limit * 5, $limit, 10));
    $scan_limit = max($query_limit, min(1000, (int) apply_filters(
        'll_tools_vocab_lesson_prompt_preview_scan_limit',
        300,
        $wordset_id,
        $category,
        $limit
    )));
    $offset = 0;
    $scanned = 0;

    do {
        if ($scanned >= $scan_limit) {
            $complete = false;
            break;
        }
        $page_limit = min($query_limit, $scan_limit - $scanned);
        $page_complete = true;
        $fetched_source_count = 0;
        $cards = ll_tools_get_vocab_lesson_prompt_card_preview_data(
            $wordset_id,
            $category,
            $page_limit,
            $offset,
            $page_complete,
            $fetched_source_count
        );
        $complete = $complete && $page_complete;
        if ($fetched_source_count <= 0) {
            break;
        }

        foreach ($cards as $card) {
            if (!is_array($card)) {
                continue;
            }

            $answer_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
            $prompt_image_word_id = (int) ($card['prompt_image_word_id'] ?? 0);
            if ($prompt_image_word_id <= 0) {
                $prompt_image_word_id = $answer_word_id;
            }
            if ($prompt_image_word_id <= 0 || $answer_word_id <= 0) {
                continue;
            }

            $key = $prompt_image_word_id . ':' . $answer_word_id;
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $pairs[] = [
                'prompt_card_id' => (int) ($card['id'] ?? 0),
                'prompt_image_word_id' => $prompt_image_word_id,
                'correct_answer_word_id' => $answer_word_id,
            ];
            if (count($pairs) >= $limit) {
                break 2;
            }
        }

        $scanned += $fetched_source_count;
        $offset += $fetched_source_count;
    } while ($fetched_source_count >= $page_limit);

    return $pairs;
}

function ll_tools_vocab_lesson_get_effective_quiz_config(
    int $wordset_id,
    $category,
    ?bool &$complete = null
): array {
    $complete = true;
    if (function_exists('ll_tools_get_category_quiz_config')) {
        $config_complete = true;
        $quiz_config = ll_tools_get_category_quiz_config($category, $config_complete);
        $complete = $config_complete;
    } else {
        $complete = false;
        $quiz_config = [
            'prompt_type' => 'audio',
            'option_type' => 'image',
        ];
    }

    if ($wordset_id > 0 && function_exists('ll_tools_apply_wordset_quiz_presentation_overrides')) {
        $presentation_complete = true;
        $quiz_config = ll_tools_apply_wordset_quiz_presentation_overrides(
            (array) $quiz_config,
            [$wordset_id],
            $presentation_complete
        );
        $complete = $complete && $presentation_complete;
    }

    return is_array($quiz_config) ? $quiz_config : [];
}

function ll_tools_vocab_lesson_prompt_cards_use_image_choice_grid(int $wordset_id, $category): bool {
    $quiz_config = ll_tools_vocab_lesson_get_effective_quiz_config($wordset_id, $category);
    $prompt_type = (string) ($quiz_config['prompt_type'] ?? 'audio');
    $option_type = (string) ($quiz_config['option_type'] ?? 'image');

    $prompt_has_image = function_exists('ll_tools_quiz_prompt_type_has_image')
        ? ll_tools_quiz_prompt_type_has_image($prompt_type)
        : in_array($prompt_type, ['image', 'image_audio', 'image_text_translation', 'image_text_title'], true);
    $option_has_image = function_exists('ll_tools_quiz_option_type_has_image')
        ? ll_tools_quiz_option_type_has_image($option_type)
        : in_array($option_type, ['image', 'image_text_translation'], true);

    return $prompt_has_image && $option_has_image;
}

function ll_tools_vocab_lesson_prompt_cards_use_standard_word_grid(int $wordset_id, $category): bool {
    $quiz_config = ll_tools_vocab_lesson_get_effective_quiz_config($wordset_id, $category);
    $prompt_type = (string) ($quiz_config['prompt_type'] ?? 'audio');
    $option_type = (string) ($quiz_config['option_type'] ?? 'image');

    $prompt_has_image = function_exists('ll_tools_quiz_prompt_type_has_image')
        ? ll_tools_quiz_prompt_type_has_image($prompt_type)
        : in_array($prompt_type, ['image', 'image_audio', 'image_text_translation', 'image_text_title'], true);
    $option_has_image = function_exists('ll_tools_quiz_option_type_has_image')
        ? ll_tools_quiz_option_type_has_image($option_type)
        : in_array($option_type, ['image', 'image_text_translation'], true);
    $option_is_text_only = in_array($option_type, ['text_translation', 'text_title'], true);

    return $prompt_has_image && $option_is_text_only && !$option_has_image;
}

function ll_tools_vocab_lesson_image_data_is_animated_webp(array $image_data): bool {
    $attachment_id = (int) ($image_data['attachment_id'] ?? 0);
    return $attachment_id > 0
        && function_exists('ll_tools_is_attachment_animated_webp')
        && ll_tools_is_attachment_animated_webp($attachment_id);
}

function ll_tools_vocab_lesson_render_animated_webp_attrs(array $image_data): string {
    if (!ll_tools_vocab_lesson_image_data_is_animated_webp($image_data)) {
        return '';
    }

    return ' data-ll-animated-webp="1"';
}

function ll_tools_vocab_lesson_get_prompt_card_optional_meta(int $prompt_card_id, array $meta_keys): string {
    foreach ($meta_keys as $meta_key) {
        $meta_key = trim((string) $meta_key);
        if ($meta_key === '') {
            continue;
        }

        $value = trim((string) get_post_meta($prompt_card_id, $meta_key, true));
        if ($value !== '') {
            return $value;
        }
    }

    return '';
}

function ll_tools_vocab_lesson_get_word_display_parts(int $word_id, array $audio_entry = [], string $transcription_mode = 'ipa'): array {
    if ($word_id <= 0) {
        return [
            'text' => '',
            'translation' => '',
            'transcription' => '',
        ];
    }

    $display_values = function_exists('ll_tools_word_grid_resolve_display_text')
        ? ll_tools_word_grid_resolve_display_text($word_id)
        : [];

    $text = trim((string) ($display_values['word_text'] ?? ''));
    $translation = trim((string) ($display_values['translation_text'] ?? ''));
    if ($text === '') {
        $text = trim((string) ($audio_entry['recording_text'] ?? ''));
    }
    if ($translation === '') {
        $translation = trim((string) ($audio_entry['recording_translation'] ?? ''));
    }
    if ($text === '') {
        $text = trim((string) get_the_title($word_id));
    }

    $transcription = $transcription_mode === 'disabled'
        ? ''
        : trim((string) ($audio_entry['recording_ipa'] ?? ''));
    if ($transcription !== '' && function_exists('ll_tools_word_grid_normalize_ipa_output')) {
        $transcription = ll_tools_word_grid_normalize_ipa_output($transcription, $transcription_mode);
    }

    return [
        'text' => $text,
        'translation' => $translation,
        'transcription' => $transcription,
    ];
}

function ll_tools_vocab_lesson_select_prompt_card_audio_entry(array $audio_files, array $preferred_types = []): array {
    if (empty($audio_files)) {
        return [];
    }

    $main_recording_types = function_exists('ll_tools_get_main_recording_types')
        ? ll_tools_get_main_recording_types()
        : ['isolation', 'question', 'introduction'];
    $preferred_speaker = function_exists('ll_tools_word_grid_get_preferred_speaker')
        ? ll_tools_word_grid_get_preferred_speaker($audio_files, $main_recording_types)
        : 0;

    $preferred_types = array_values(array_filter(array_map('sanitize_key', $preferred_types), static function (string $type): bool {
        return $type !== '';
    }));
    if (empty($preferred_types)) {
        $preferred_types = ['isolation', 'question', 'introduction'];
    }

    if (function_exists('ll_tools_word_grid_select_audio_entry')) {
        foreach ($preferred_types as $type) {
            $entry = ll_tools_word_grid_select_audio_entry($audio_files, $type, $preferred_speaker);
            if (!empty($entry['url'])) {
                return $entry;
            }
        }
    }

    foreach ($audio_files as $entry) {
        if (is_array($entry) && !empty($entry['url'])) {
            return $entry;
        }
    }

    return [];
}

function ll_tools_vocab_lesson_render_prompt_card_audio_button(string $audio_url, string $label, string $button_type = 'answer', int $recording_id = 0): string {
    $audio_url = trim($audio_url);
    if ($audio_url === '') {
        return '';
    }

    $button_type = sanitize_html_class($button_type !== '' ? $button_type : 'answer');
    $recording_id_attr = $recording_id > 0 ? ' data-recording-id="' . esc_attr((string) $recording_id) . '"' : '';

    $html  = '<button type="button" class="ll-study-recording-btn ll-word-grid-recording-btn ll-vocab-prompt-card-audio-btn ll-study-recording-btn--' . esc_attr($button_type) . '" data-audio-url="' . esc_url($audio_url) . '" data-recording-type="' . esc_attr($button_type) . '"' . $recording_id_attr . ' aria-label="' . esc_attr($label) . '" title="' . esc_attr($label) . '">';
    $html .= '<span class="ll-study-recording-icon ll-vocab-prompt-card-audio-btn__icon" aria-hidden="true">';
    $html .= '<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true"><path d="M8 5v14l11-7z" fill="currentColor"/></svg>';
    $html .= '</span>';
    $html .= '<span class="ll-study-recording-visualizer" aria-hidden="true">';
    for ($i = 0; $i < 4; $i++) {
        $html .= '<span class="bar"></span>';
    }
    $html .= '</span>';
    $html .= '</button>';

    return $html;
}

/** Only project a translated target, or the already-visible text of an isolation. */
function ll_tools_vocab_lesson_is_zza_label(int $wordset_id, array $parts, string $label, array $audio = []): bool {
    if (!function_exists('ll_tools_zza_enabled') || !ll_tools_zza_enabled() || $label === '' || $label !== ($parts['text'] ?? '')) {
        return false;
    }
    $translation = trim((string) ($parts['translation'] ?? ''));
    return ($translation !== '' && $translation !== $label && ll_tools_zza_target_wordset($wordset_id))
        || (($audio['recording_type'] ?? '') === 'isolation' && trim((string) ($audio['recording_text'] ?? '')) === $label);
}

function ll_tools_vocab_lesson_render_prompt_card_text_stack(array $parts, string $class_name, bool $is_zza = false): string {
    $text = trim((string) ($parts['text'] ?? ''));
    $translation = trim((string) ($parts['translation'] ?? ''));
    $transcription = trim((string) ($parts['transcription'] ?? ''));

    if ($text === '' && $translation === '' && $transcription === '') {
        return '';
    }

    $html = '<span class="' . esc_attr($class_name) . '">';
    if ($text !== '') {
        $html .= '<span class="' . esc_attr($class_name . '-main') . '" dir="auto"' . ($is_zza ? ' data-ll-zza' : '') . '>' . ll_tools_esc_html_display($text) . '</span>';
    }
    if ($translation !== '') {
        $html .= '<span class="' . esc_attr($class_name . '-translation') . '" dir="auto">' . ll_tools_esc_html_display($translation) . '</span>';
    }
    if ($transcription !== '') {
        $html .= '<span class="' . esc_attr($class_name . '-transcription') . '">' . ll_tools_esc_html_display($transcription) . '</span>';
    }
    $html .= '</span>';

    return $html;
}

function ll_tools_vocab_lesson_resolve_answer_label(array $parts, string $option_type, int $word_id = 0): string {
    $option_type = sanitize_key($option_type);
    $text = trim((string) ($parts['text'] ?? ''));
    $translation = trim((string) ($parts['translation'] ?? ''));

    $uses_translation_label = function_exists('ll_tools_quiz_option_type_uses_translation_label')
        ? ll_tools_quiz_option_type_uses_translation_label($option_type)
        : in_array($option_type, ['image_text_translation', 'text_translation', 'text_audio'], true);

    if ($uses_translation_label) {
        $label = $translation !== '' ? $translation : $text;
    } else {
        $label = $text !== '' ? $text : $translation;
    }

    if ($label === '' && $word_id > 0) {
        $label = trim((string) get_the_title($word_id));
    }

    return $label;
}

function ll_tools_vocab_lesson_render_state_icon(bool $is_correct): string {
    if ($is_correct) {
        return '<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true"><path d="M5 12.5l4.2 4.2L19 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }

    return '<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true"><path d="M7 7l10 10M17 7L7 17" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>';
}

function ll_tools_vocab_lesson_enqueue_word_grid_assets(int $wordset_id, $category, int $lesson_id = 0): void {
    if (!function_exists('ll_tools_word_grid_enqueue_frontend_assets_for_context')) {
        return;
    }

    $category_term = ($category instanceof WP_Term && !is_wp_error($category)) ? $category : null;
    $category_ids = $category_term ? [(int) $category_term->term_id] : [];
    $can_manage_internal_notes = function_exists('ll_tools_current_user_can_manage_internal_review_notes')
        && ll_tools_current_user_can_manage_internal_review_notes($wordset_id);

    ll_tools_word_grid_enqueue_frontend_assets_for_context([
        'wordset_id' => $wordset_id,
        'category_term' => $category_term,
        'lesson_id' => $lesson_id,
        'can_edit_words' => false,
        'can_manage_internal_notes' => $can_manage_internal_notes,
        'user_study_state' => [
            'wordset_id' => $wordset_id,
            'category_ids' => $category_ids,
            'starred_word_ids' => ll_tools_get_user_study_starred_word_ids(),
            'star_mode' => 'normal',
            'fast_transitions' => is_user_logged_in()
                && filter_var(get_user_meta(get_current_user_id(), LL_TOOLS_USER_FAST_TRANSITIONS_META, true), FILTER_VALIDATE_BOOLEAN),
        ],
    ]);
}

function ll_tools_render_vocab_lesson_prompt_cards_grid(
    int $wordset_id,
    $category,
    int $lesson_id = 0,
    ?bool &$complete = null
): string {
    $complete = true;
    $config_complete = true;
    $effective_quiz_config = ll_tools_vocab_lesson_get_effective_quiz_config(
        $wordset_id,
        $category,
        $config_complete
    );
    $complete = $complete && $config_complete;

    $posts = ll_tools_get_vocab_lesson_prompt_card_posts($wordset_id, $category, true);
    if (empty($posts)) {
        return '';
    }

    $effective_prompt_type = (string) ($effective_quiz_config['prompt_type'] ?? 'audio');
    $effective_option_type = (string) ($effective_quiz_config['option_type'] ?? 'image');
    $use_standard_word_grid = ll_tools_vocab_lesson_prompt_cards_use_standard_word_grid($wordset_id, $category);
    $use_image_choice_grid = ll_tools_vocab_lesson_prompt_cards_use_image_choice_grid($wordset_id, $category);
    $prompt_has_image = function_exists('ll_tools_quiz_prompt_type_has_image')
        ? ll_tools_quiz_prompt_type_has_image($effective_prompt_type)
        : in_array($effective_prompt_type, ['image', 'image_audio', 'image_text_translation', 'image_text_title'], true);
    $option_has_image = function_exists('ll_tools_quiz_option_type_has_image')
        ? ll_tools_quiz_option_type_has_image($effective_option_type)
        : in_array($effective_option_type, ['image', 'image_text_translation'], true);
    $option_has_text = in_array($effective_option_type, ['image_text_translation', 'text_translation', 'text_title', 'text_audio'], true);
    $use_referent_only_lesson_grid = $prompt_has_image && ($option_has_image || $option_has_text);
    $suppress_referent_prompt_text = $use_referent_only_lesson_grid;
    $word_ids = [];
    $cards = [];
    foreach ($posts as $post) {
        $card = ll_tools_get_prompt_card_data((int) $post->ID);
        if (empty($card) || empty($card['correct_answer_word_id'])) {
            continue;
        }

        $prompt_image_word_id = (int) ($card['prompt_image_word_id'] ?? 0);
        if ($prompt_image_word_id <= 0) {
            $prompt_image_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
        }
        $correct_answer_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
        $answer_ids = $use_referent_only_lesson_grid
            ? [$correct_answer_word_id]
            : array_unique(array_merge(
                [$correct_answer_word_id],
                array_map('intval', (array) ($card['wrong_answer_word_ids'] ?? []))
            ));
        $answer_ids = array_values(array_filter($answer_ids, static function (int $word_id): bool {
            return $word_id > 0;
        }));
        if (empty($answer_ids)) {
            continue;
        }

        $card['prompt_image_word_id'] = $prompt_image_word_id;
        $card['answer_word_ids'] = $answer_ids;
        $cards[] = $card;
        if ($prompt_image_word_id > 0) {
            $word_ids[] = $prompt_image_word_id;
        }
        $word_ids = array_merge($word_ids, $answer_ids);
    }

    if (empty($cards)) {
        return '';
    }

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (!empty($word_ids)) {
        update_meta_cache('post', $word_ids);
    }

    $audio_by_word = (!$use_image_choice_grid && function_exists('ll_tools_word_grid_collect_audio_files'))
        ? ll_tools_word_grid_collect_audio_files($word_ids, true)
        : [];
    $transcription_config = function_exists('ll_tools_get_wordset_recording_transcription_config')
        ? ll_tools_get_wordset_recording_transcription_config([$wordset_id], true)
        : [
            'mode' => 'ipa',
            'display_format' => 'brackets',
            'uses_ipa_font' => true,
        ];
    $transcription_mode = (string) ($transcription_config['mode'] ?? 'ipa');
    if ($transcription_mode === 'ipa' && !ll_tools_child_profile_allows_ipa()) {
        $transcription_mode = 'disabled';
    }
    $transcription_enabled = function_exists('ll_tools_wordset_recording_transcription_mode_is_enabled')
        ? ll_tools_wordset_recording_transcription_mode_is_enabled($transcription_mode)
        : ($transcription_mode !== 'disabled');
    $transcription_format = (string) ($transcription_config['display_format'] ?? 'plain');
    $transcription_uses_ipa_font = $transcription_enabled && !empty($transcription_config['uses_ipa_font']);
    $can_manage_internal_notes = function_exists('ll_tools_current_user_can_manage_internal_review_notes')
        && function_exists('ll_tools_render_internal_review_note_field')
        && ll_tools_current_user_can_manage_internal_review_notes($wordset_id);
    ll_tools_vocab_lesson_enqueue_word_grid_assets($wordset_id, $category, $lesson_id);

    $grid_attrs = [
        'id' => 'word-grid',
        'class' => 'word-grid ll-word-grid',
        'data-ll-word-grid' => '',
        'data-ll-secondary-text-mode' => $transcription_mode,
        'data-ll-secondary-text-enabled' => $transcription_enabled ? '1' : '0',
        'data-ll-secondary-text-format' => $transcription_format,
        'data-ll-secondary-text-uses-ipa-font' => $transcription_uses_ipa_font ? '1' : '0',
    ];
    if ($use_image_choice_grid) {
        $grid_attrs['class'] .= ' ll-vocab-image-choice-grid';
        $grid_attrs['data-ll-image-choice-lesson-grid'] = '1';
    } elseif (!$use_standard_word_grid) {
        $grid_attrs['class'] .= ' ll-vocab-prompt-card-grid';
        $grid_attrs['data-ll-prompt-card-lesson-grid'] = '1';
    }
    if ($lesson_id > 0) {
        $grid_attrs['data-ll-lesson-id'] = (string) $lesson_id;
    }
    if ($wordset_id > 0) {
        $grid_attrs['data-ll-wordset-id'] = (string) $wordset_id;
    }
    if ($category instanceof WP_Term && !is_wp_error($category)) {
        $grid_attrs['data-ll-category-id'] = (string) ((int) $category->term_id);
    }

    $render_attrs = static function (array $attrs): string {
        $parts = [];
        foreach ($attrs as $name => $value) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            if ($value === '') {
                $parts[] = esc_attr($name);
            } else {
                $parts[] = esc_attr($name) . '="' . esc_attr((string) $value) . '"';
            }
        }
        return implode(' ', $parts);
    };

    ob_start();
    ?>
    <div <?php echo $render_attrs($grid_attrs); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
        <?php foreach ($cards as $card) : ?>
            <?php
            $prompt_card_id = (int) ($card['id'] ?? 0);
            $prompt_image_word_id = (int) ($card['prompt_image_word_id'] ?? 0);
            $correct_answer_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
            $wrong_answer_word_ids = $use_referent_only_lesson_grid
                ? []
                : array_values(array_filter(array_map('intval', (array) ($card['wrong_answer_word_ids'] ?? [])), static function (int $word_id) use ($correct_answer_word_id): bool {
                    return $word_id > 0 && $word_id !== $correct_answer_word_id;
                }));
            $prompt_text = trim((string) ($card['prompt_text'] ?? ''));
            if ($suppress_referent_prompt_text) {
                $prompt_text = '';
            } elseif ($prompt_text === '') {
                $prompt_text = trim((string) ($card['title'] ?? ''));
            }
            $prompt_parts = [
                'text' => $prompt_text,
                'translation' => ll_tools_vocab_lesson_get_prompt_card_optional_meta($prompt_card_id, [
                    '_ll_prompt_card_prompt_translation',
                    '_ll_prompt_card_prompt_text_translation',
                    'prompt_translation',
                ]),
                'transcription' => $transcription_enabled
                    ? ll_tools_vocab_lesson_get_prompt_card_optional_meta($prompt_card_id, [
                        '_ll_prompt_card_prompt_transcription',
                        '_ll_prompt_card_prompt_ipa',
                        'prompt_transcription',
                        'recording_ipa',
                    ])
                    : '',
            ];
            if ($prompt_parts['transcription'] !== '' && function_exists('ll_tools_word_grid_normalize_ipa_output')) {
                $prompt_parts['transcription'] = ll_tools_word_grid_normalize_ipa_output((string) $prompt_parts['transcription'], $transcription_mode);
            }

            $prompt_audio_url = trim((string) ($card['prompt_audio_url'] ?? ''));
            $prompt_has_body_content = $prompt_audio_url !== ''
                || trim((string) ($prompt_parts['text'] ?? '')) !== ''
                || trim((string) ($prompt_parts['translation'] ?? '')) !== ''
                || trim((string) ($prompt_parts['transcription'] ?? '')) !== '';
            $prompt_image_data = ($prompt_image_word_id > 0 && function_exists('ll_tools_get_effective_word_image_data_for_word'))
                ? ll_tools_get_effective_word_image_data_for_word($prompt_image_word_id, 'medium_large', true)
                : [];
            $prompt_image_url = (string) ($prompt_image_data['url'] ?? '');
            $prompt_image_alt = trim((string) ($prompt_image_data['alt'] ?? ''));
            if ($prompt_image_alt === '' && $prompt_image_word_id > 0) {
                $prompt_image_alt = trim((string) get_the_title($prompt_image_word_id));
            }
            $prompt_image_animated_attrs = ll_tools_vocab_lesson_render_animated_webp_attrs((array) $prompt_image_data);
            $answer_rows = array_merge(
                [['word_id' => $correct_answer_word_id, 'is_correct' => true]],
                array_map(static function (int $word_id): array {
                    return [
                        'word_id' => $word_id,
                        'is_correct' => false,
                    ];
                }, $wrong_answer_word_ids)
            );
            ?>
            <?php if ($use_standard_word_grid) : ?>
                <?php
                $answer_parts = ll_tools_vocab_lesson_get_word_display_parts($correct_answer_word_id, [], $transcription_mode);
                $word_text = trim((string) ($answer_parts['text'] ?? ''));
                $translation_text = trim((string) ($answer_parts['translation'] ?? ''));
                if ($word_text === '') {
                    $word_text = trim((string) get_the_title($correct_answer_word_id));
                }
                ?>
                <article class="word-item ll-vocab-prompt-card-word-item" data-word-id="<?php echo esc_attr((string) $correct_answer_word_id); ?>" data-prompt-card-id="<?php echo esc_attr((string) $prompt_card_id); ?>" data-ll-word-status="publish">
                    <?php if ($prompt_image_url !== '') : ?>
                        <div class="word-image-container<?php echo $prompt_image_animated_attrs !== '' ? ' ll-word-image-container--animated-webp' : ''; ?>">
                            <img class="word-image" src="<?php echo esc_url($prompt_image_url); ?>" alt="<?php echo esc_attr($prompt_image_alt); ?>" loading="lazy" decoding="async" fetchpriority="low"<?php echo $prompt_image_animated_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
                        </div>
                    <?php endif; ?>
                    <div class="ll-word-title-row">
                        <h3 class="word-title">
                            <span class="ll-word-text" data-ll-word-text dir="auto"<?php if (ll_tools_vocab_lesson_is_zza_label($wordset_id, $answer_parts, $word_text)) echo ' data-ll-zza'; ?>><?php echo function_exists('ll_tools_esc_html_display') ? ll_tools_esc_html_display($word_text) : esc_html($word_text); ?></span>
                            <?php if ($translation_text !== '' && $translation_text !== $word_text) : ?>
                                <span class="ll-word-translation" data-ll-word-translation dir="auto"><?php echo function_exists('ll_tools_esc_html_display') ? ll_tools_esc_html_display($translation_text) : esc_html($translation_text); ?></span>
                            <?php endif; ?>
                        </h3>
                    </div>
                    <?php if ($can_manage_internal_notes) : ?>
                        <?php echo ll_tools_render_internal_review_note_field($prompt_card_id, 'prompt_card', $wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
                </article>
                <?php continue; ?>
            <?php endif; ?>
            <?php if ($use_image_choice_grid) : ?>
                <article class="ll-vocab-image-choice-card<?php echo $use_referent_only_lesson_grid ? ' ll-vocab-image-choice-card--referent' : ''; ?>" data-prompt-card-id="<?php echo esc_attr((string) $prompt_card_id); ?>">
                    <div class="ll-vocab-image-choice-card__prompt">
                        <?php if ($prompt_image_url !== '') : ?>
                            <img src="<?php echo esc_url($prompt_image_url); ?>" alt="<?php echo esc_attr($prompt_image_alt); ?>" loading="lazy" decoding="async" fetchpriority="low"<?php echo $prompt_image_animated_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
                        <?php else : ?>
                            <span class="ll-vocab-image-choice-card__empty-media" aria-hidden="true"></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($use_referent_only_lesson_grid) : ?>
                        <?php foreach ($answer_rows as $answer_row) : ?>
                            <?php
                            $answer_word_id = (int) ($answer_row['word_id'] ?? 0);
                            if ($answer_word_id <= 0) {
                                continue;
                            }
                            $answer_parts = ll_tools_vocab_lesson_get_word_display_parts($answer_word_id, [], $transcription_mode);
                            $answer_label = ll_tools_vocab_lesson_resolve_answer_label($answer_parts, $effective_option_type, $answer_word_id);
                            $answer_image_data = function_exists('ll_tools_get_effective_word_image_data_for_word')
                                ? ll_tools_get_effective_word_image_data_for_word($answer_word_id, 'medium_large', true)
                                : [];
                            $answer_image_url = trim((string) ($answer_image_data['url'] ?? ''));
                            $answer_image_alt = trim((string) ($answer_image_data['alt'] ?? ''));
                            if ($answer_image_alt === '') {
                                $answer_image_alt = $answer_label;
                            }
                            $answer_image_animated_attrs = ll_tools_vocab_lesson_render_animated_webp_attrs((array) $answer_image_data);
                            ?>
                            <div class="ll-vocab-image-choice-card__referent" aria-label="<?php echo esc_attr__('Referenced item', 'll-tools-text-domain'); ?>">
                                <figure class="ll-vocab-image-choice-referent">
                                    <span class="ll-vocab-image-choice-referent__media">
                                        <?php if ($answer_image_url !== '') : ?>
                                            <img src="<?php echo esc_url($answer_image_url); ?>" alt="<?php echo esc_attr($answer_image_alt); ?>" loading="lazy" decoding="async" fetchpriority="low"<?php echo $answer_image_animated_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
                                        <?php else : ?>
                                            <span class="ll-vocab-image-choice-referent__missing-media" aria-hidden="true"></span>
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($answer_label !== '') : ?>
                                        <figcaption class="ll-vocab-image-choice-referent__label" dir="auto"<?php if (ll_tools_vocab_lesson_is_zza_label($wordset_id, $answer_parts, $answer_label)) echo ' data-ll-zza'; ?>><?php echo function_exists('ll_tools_esc_html_display') ? ll_tools_esc_html_display($answer_label) : esc_html($answer_label); ?></figcaption>
                                    <?php endif; ?>
                                </figure>
                            </div>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <div class="ll-vocab-image-choice-card__options" aria-label="<?php echo esc_attr__('Answer options', 'll-tools-text-domain'); ?>">
                            <?php foreach ($answer_rows as $answer_row) : ?>
                                <?php
                                $answer_word_id = (int) ($answer_row['word_id'] ?? 0);
                                if ($answer_word_id <= 0) {
                                    continue;
                                }
                                $is_correct = !empty($answer_row['is_correct']);
                                $answer_parts = ll_tools_vocab_lesson_get_word_display_parts($answer_word_id, [], $transcription_mode);
                                $answer_label = ll_tools_vocab_lesson_resolve_answer_label($answer_parts, $effective_option_type, $answer_word_id);
                                $answer_image_data = function_exists('ll_tools_get_effective_word_image_data_for_word')
                                    ? ll_tools_get_effective_word_image_data_for_word($answer_word_id, 'medium_large', true)
                                    : [];
                                $answer_image_url = trim((string) ($answer_image_data['url'] ?? ''));
                                $answer_image_alt = trim((string) ($answer_image_data['alt'] ?? ''));
                                if ($answer_image_alt === '') {
                                    $answer_image_alt = $answer_label;
                                }
                                $answer_image_animated_attrs = ll_tools_vocab_lesson_render_animated_webp_attrs((array) $answer_image_data);
                                $answer_classes = 'll-vocab-image-choice-option';
                                $answer_classes .= $is_correct ? ' is-correct' : ' is-wrong';
                                $state_label = $is_correct
                                    ? __('Correct', 'll-tools-text-domain')
                                    : __('Wrong', 'll-tools-text-domain');
                                ?>
                                <figure class="<?php echo esc_attr($answer_classes); ?>">
                                    <span class="ll-vocab-image-choice-option__state" aria-label="<?php echo esc_attr($state_label); ?>" title="<?php echo esc_attr($state_label); ?>">
                                        <?php echo ll_tools_vocab_lesson_render_state_icon($is_correct); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </span>
                                    <span class="ll-vocab-image-choice-option__media">
                                        <?php if ($answer_image_url !== '') : ?>
                                            <img src="<?php echo esc_url($answer_image_url); ?>" alt="<?php echo esc_attr($answer_image_alt); ?>" loading="lazy" decoding="async" fetchpriority="low"<?php echo $answer_image_animated_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
                                        <?php else : ?>
                                            <span class="ll-vocab-image-choice-option__missing-media" aria-hidden="true"></span>
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($answer_label !== '') : ?>
                                        <figcaption class="ll-vocab-image-choice-option__label" dir="auto"<?php if (ll_tools_vocab_lesson_is_zza_label($wordset_id, $answer_parts, $answer_label)) echo ' data-ll-zza'; ?>><?php echo function_exists('ll_tools_esc_html_display') ? ll_tools_esc_html_display($answer_label) : esc_html($answer_label); ?></figcaption>
                                    <?php endif; ?>
                                </figure>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($can_manage_internal_notes) : ?>
                        <?php echo ll_tools_render_internal_review_note_field($prompt_card_id, 'prompt_card', $wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
                </article>
                <?php continue; ?>
            <?php endif; ?>
            <article class="ll-vocab-prompt-card" data-prompt-card-id="<?php echo esc_attr((string) $prompt_card_id); ?>">
                <?php if ($prompt_image_url !== '') : ?>
                    <div class="ll-vocab-prompt-card__image">
                        <img src="<?php echo esc_url($prompt_image_url); ?>" alt="<?php echo esc_attr($prompt_image_alt); ?>" loading="lazy" decoding="async" fetchpriority="low"<?php echo $prompt_image_animated_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
                    </div>
                <?php endif; ?>
                <div class="ll-vocab-prompt-card__body">
                    <?php if ($prompt_has_body_content) : ?>
                        <div class="ll-vocab-prompt-card__prompt">
                            <span class="ll-vocab-prompt-card__question-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true"><path d="M9.5 8.3a3.2 3.2 0 0 1 5.2-2.5 3 3 0 0 1 .6 4.4c-.5.6-1.1 1-1.8 1.4-.8.5-1.2 1.1-1.2 2.1" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M12.3 17.8h.01" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                            </span>
                            <div class="ll-vocab-prompt-card__prompt-content">
                                <?php echo ll_tools_vocab_lesson_render_prompt_card_text_stack($prompt_parts, 'll-vocab-prompt-card__prompt-text'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <?php
                                echo ll_tools_vocab_lesson_render_prompt_card_audio_button(
                                    $prompt_audio_url,
                                    __('Play audio', 'll-tools-text-domain'),
                                    'prompt'
                                ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="ll-vocab-prompt-card__answers" aria-label="<?php echo esc_attr($use_referent_only_lesson_grid ? __('Referenced item', 'll-tools-text-domain') : __('Answer options', 'll-tools-text-domain')); ?>">
                        <?php foreach ($answer_rows as $answer_row) : ?>
                            <?php
                            $answer_word_id = (int) ($answer_row['word_id'] ?? 0);
                            if ($answer_word_id <= 0) {
                                continue;
                            }
                            $is_correct = !empty($answer_row['is_correct']);
                            $answer_audio_files = isset($audio_by_word[$answer_word_id]) && is_array($audio_by_word[$answer_word_id])
                                ? $audio_by_word[$answer_word_id]
                                : [];
                            $answer_audio = ll_tools_vocab_lesson_select_prompt_card_audio_entry($answer_audio_files, ['isolation', 'question', 'introduction']);
                            $answer_parts = ll_tools_vocab_lesson_get_word_display_parts($answer_word_id, $answer_audio, $transcription_mode);
                            $answer_label = __('Play audio', 'll-tools-text-domain');
                            $answer_classes = 'll-vocab-prompt-card-answer';
                            if ($use_referent_only_lesson_grid) {
                                $answer_classes .= ' ll-vocab-prompt-card-answer--referent';
                            } else {
                                $answer_classes .= $is_correct ? ' is-correct' : ' is-wrong';
                            }
                            $state_label = $is_correct
                                ? __('Correct', 'll-tools-text-domain')
                                : __('Wrong', 'll-tools-text-domain');
                            ?>
                            <div class="<?php echo esc_attr($answer_classes); ?>">
                                <?php if (!$use_referent_only_lesson_grid) : ?>
                                    <span class="ll-vocab-prompt-card-answer__state" aria-label="<?php echo esc_attr($state_label); ?>" title="<?php echo esc_attr($state_label); ?>">
                                        <?php echo ll_tools_vocab_lesson_render_state_icon($is_correct); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </span>
                                <?php endif; ?>
                                <?php
                                echo ll_tools_vocab_lesson_render_prompt_card_audio_button(
                                    (string) ($answer_audio['url'] ?? ''),
                                    $answer_label,
                                    'answer',
                                    (int) ($answer_audio['id'] ?? 0)
                                ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                ?>
                                <?php echo ll_tools_vocab_lesson_render_prompt_card_text_stack(
                                    $answer_parts,
                                    'll-vocab-prompt-card-answer__text',
                                    ll_tools_vocab_lesson_is_zza_label($wordset_id, $answer_parts, $answer_parts['text'], $answer_audio)
                                ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($can_manage_internal_notes) : ?>
                        <?php echo ll_tools_render_internal_review_note_field($prompt_card_id, 'prompt_card', $wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php

    return trim((string) ob_get_clean());
}

/** Reset only request-local taxonomy identities between simulated requests. */
function ll_tools_vocab_lesson_reset_term_taxonomy_request_cache(): void {
    $GLOBALS['ll_tools_vocab_lesson_term_taxonomy_request_cache'] = [];
}

function ll_tools_vocab_lesson_get_wordset_term_taxonomy_id(int $wordset_id, ?bool &$complete = null): int {
    if (!isset($GLOBALS['ll_tools_vocab_lesson_term_taxonomy_request_cache'])) {
        ll_tools_vocab_lesson_reset_term_taxonomy_request_cache();
    }
    $request_cache = &$GLOBALS['ll_tools_vocab_lesson_term_taxonomy_request_cache'];

    $complete = true;
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return 0;
    }
    if (array_key_exists($wordset_id, $request_cache)) {
        $cached_term_taxonomy_id = (int) ($request_cache[$wordset_id]['term_taxonomy_id'] ?? 0);
        if ($cached_term_taxonomy_id > 0) {
            $complete = !empty($request_cache[$wordset_id]['complete']);
            return $cached_term_taxonomy_id;
        }

        // A missing term can become valid later in the same PHP process (for
        // example during an import or a long-running test/CLI loop). Never let
        // a negative lookup mask that newly-created taxonomy row.
        unset($request_cache[$wordset_id]);
    }

    global $wpdb;

    $wpdb->last_error = '';
    $term_taxonomy_id = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s LIMIT 1",
        $wordset_id,
        'wordset'
    ));
    $complete = $wpdb->last_error === '';

    if ($complete && $term_taxonomy_id > 0) {
        $request_cache[$wordset_id] = [
            'term_taxonomy_id' => $term_taxonomy_id,
            'complete' => true,
        ];
    }
    return $term_taxonomy_id;
}

/**
 * @return array<int,array{term_taxonomy_id:int,term_id:int,depth:int}>
 */
function ll_tools_vocab_lesson_get_word_category_depth_rows(?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",
        'word-category'
    ), ARRAY_A);
    $complete = $wpdb->last_error === '';
    if (empty($rows)) {
        return [];
    }

    $depth_rows = [];
    foreach ((array) $rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $term_id = isset($row['term_id']) ? (int) $row['term_id'] : 0;
        $term_taxonomy_id = isset($row['term_taxonomy_id']) ? (int) $row['term_taxonomy_id'] : 0;
        if ($term_id <= 0 || $term_taxonomy_id <= 0) {
            continue;
        }
        $depth_rows[] = [
            'term_taxonomy_id' => (int) $term_taxonomy_id,
            'term_id' => (int) $term_id,
            'depth' => 0,
        ];
    }

    return $depth_rows;
}

function ll_tools_vocab_lesson_build_depth_table_sql(array $depth_rows): string {
    if (empty($depth_rows)) {
        return '';
    }

    global $wpdb;

    $term_taxonomy_ids = [];
    $term_id_cases = [];
    $depth_cases = [];
    foreach ($depth_rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $term_taxonomy_id = isset($row['term_taxonomy_id']) ? (int) $row['term_taxonomy_id'] : 0;
        $term_id = isset($row['term_id']) ? (int) $row['term_id'] : 0;
        $depth = isset($row['depth']) ? max(0, (int) $row['depth']) : 0;
        if ($term_taxonomy_id <= 0 || $term_id <= 0) {
            continue;
        }
        $term_taxonomy_ids[] = $term_taxonomy_id;
        $term_id_cases[] = $wpdb->prepare('WHEN %d THEN %d', $term_taxonomy_id, $term_id);
        $depth_cases[] = $wpdb->prepare('WHEN %d THEN %d', $term_taxonomy_id, $depth);
    }

    $term_taxonomy_ids = array_values(array_unique($term_taxonomy_ids));
    if (empty($term_taxonomy_ids) || empty($term_id_cases) || empty($depth_cases)) {
        return '';
    }

    $where = $wpdb->prepare(
        'WHERE term_taxonomy_id IN (' . implode(',', array_fill(0, count($term_taxonomy_ids), '%d')) . ') AND taxonomy = %s',
        array_merge($term_taxonomy_ids, ['word-category'])
    );

    return sprintf(
        '(SELECT term_taxonomy_id, CASE term_taxonomy_id %s ELSE 0 END AS term_id, CASE term_taxonomy_id %s ELSE 0 END AS depth FROM %s %s)',
        implode(' ', $term_id_cases),
        implode(' ', $depth_cases),
        $wpdb->term_taxonomy,
        $where
    );
}

/**
 * @param array<int,array{term_taxonomy_id:int,term_id:int,depth:int}> $depth_rows
 * @return array<int,int>
 */
function ll_tools_vocab_lesson_depth_by_term_taxonomy_id(array $depth_rows): array {
    $depth_by_term_taxonomy_id = [];
    foreach ($depth_rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $term_taxonomy_id = isset($row['term_taxonomy_id']) ? (int) $row['term_taxonomy_id'] : 0;
        $term_id = isset($row['term_id']) ? (int) $row['term_id'] : 0;
        if ($term_taxonomy_id <= 0 || $term_id <= 0) {
            continue;
        }
        $depth_by_term_taxonomy_id[$term_taxonomy_id] = isset($row['depth']) ? max(0, (int) $row['depth']) : 0;
    }

    ksort($depth_by_term_taxonomy_id, SORT_NUMERIC);
    return $depth_by_term_taxonomy_id;
}

/**
 * Return the published word candidates for one wordset and, when supplied,
 * one bounded category batch.
 *
 * @param int[] $category_ids
 * @return int[]
 */
function ll_tools_vocab_lesson_get_wrong_answer_candidate_word_ids(int $wordset_id, array $category_ids = [], ?bool &$complete = null): array {
    $complete = true;
    if (function_exists('ll_tools_specific_wrong_answer_owner_map_initialize_empty_if_unused')) {
        ll_tools_specific_wrong_answer_owner_map_initialize_empty_if_unused();
    }
    unset($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete']);
    $wrong_answer_candidate_ids = function_exists('ll_tools_get_specific_wrong_answer_owner_candidate_word_ids')
        ? ll_tools_get_specific_wrong_answer_owner_candidate_word_ids()
        : [];
    if (function_exists('ll_tools_get_specific_wrong_answer_owner_candidate_word_ids')) {
        $complete = isset($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete'])
            && !empty($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete']);
    }
    if ($wrong_answer_candidate_ids === []) {
        return [];
    }

    $term_taxonomy_complete = true;
    $wordset_tt_id = ll_tools_vocab_lesson_get_wordset_term_taxonomy_id($wordset_id, $term_taxonomy_complete);
    $complete = $complete && $term_taxonomy_complete;
    if ($wordset_tt_id <= 0) {
        return [];
    }

    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));

    global $wpdb;

    $category_joins = '';
    $category_where = '';
    $params = [$wordset_tt_id];
    if ($category_ids !== []) {
        $category_joins = "
            INNER JOIN {$wpdb->term_relationships} AS wrong_answer_category_relationships
                ON wrong_answer_category_relationships.object_id = posts.ID
            INNER JOIN {$wpdb->term_taxonomy} AS wrong_answer_category_taxonomy
                ON wrong_answer_category_taxonomy.term_taxonomy_id = wrong_answer_category_relationships.term_taxonomy_id
                AND wrong_answer_category_taxonomy.taxonomy = %s
        ";
        $category_where = 'AND wrong_answer_category_taxonomy.term_id IN (' . implode(',', array_fill(0, count($category_ids), '%d')) . ')';
        $params[] = 'word-category';
    }
    $wrong_answer_placeholders = implode(',', array_fill(0, count($wrong_answer_candidate_ids), '%d'));
    $params[] = 'words';
    $params[] = 'publish';
    $params = array_merge($params, $wrong_answer_candidate_ids);
    $params = array_merge($params, $category_ids);

    $wpdb->last_error = '';
    $candidate_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT posts.ID
         FROM {$wpdb->posts} AS posts
         INNER JOIN {$wpdb->term_relationships} AS wrong_answer_wordset_relationships
            ON wrong_answer_wordset_relationships.object_id = posts.ID
           AND wrong_answer_wordset_relationships.term_taxonomy_id = %d
         {$category_joins}
         WHERE posts.post_type = %s
           AND posts.post_status = %s
           AND posts.ID IN ({$wrong_answer_placeholders})
           {$category_where}
         ORDER BY posts.ID ASC",
        $params
    ));
    $complete = $complete && $wpdb->last_error === '';

    return array_values(array_filter(array_map('intval', (array) $candidate_ids), static function (int $word_id): bool {
        return $word_id > 0;
    }));
}

/**
 * @param int[] $category_ids
 * @return int[]
 */
function ll_tools_vocab_lesson_get_specific_wrong_answer_only_word_ids(int $wordset_id, array $category_ids = [], ?bool &$complete = null): array {
    $complete = true;
    if (!function_exists('ll_tools_get_specific_wrong_answer_only_word_lookup')) {
        return [];
    }

    $candidate_complete = true;
    $candidate_word_ids = ll_tools_vocab_lesson_get_wrong_answer_candidate_word_ids($wordset_id, $category_ids, $candidate_complete);
    $complete = $complete && $candidate_complete;
    if ($candidate_word_ids === []) {
        return [];
    }

    $lookup_complete = true;
    $lookup = ll_tools_get_specific_wrong_answer_only_word_lookup($candidate_word_ids, $lookup_complete);
    $complete = $complete && $lookup_complete;
    if (empty($lookup) || !is_array($lookup)) {
        return [];
    }

    $word_ids = array_values(array_filter(array_map('intval', array_keys($lookup)), static function (int $word_id): bool {
        return $word_id > 0;
    }));
    sort($word_ids, SORT_NUMERIC);
    return $word_ids;
}

/**
 * @return array<int,int>
 */
function ll_tools_vocab_lesson_normalize_count_rows($rows): array {
    $counts = [];
    foreach ((array) $rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $category_id = isset($row['category_id']) ? (int) $row['category_id'] : 0;
        $total = isset($row['total']) ? (int) $row['total'] : 0;
        if ($category_id <= 0 || $total <= 0) {
            continue;
        }
        $counts[$category_id] = ($counts[$category_id] ?? 0) + $total;
    }

    ksort($counts, SORT_NUMERIC);
    return $counts;
}

/**
 * @param array<int,int> ...$maps
 * @return array<int,int>
 */
function ll_tools_vocab_lesson_merge_count_maps(array ...$maps): array {
    $merged = [];
    foreach ($maps as $map) {
        foreach ($map as $category_id_raw => $total_raw) {
            $category_id = (int) $category_id_raw;
            $total = (int) $total_raw;
            if ($category_id <= 0 || $total <= 0) {
                continue;
            }
            $merged[$category_id] = ($merged[$category_id] ?? 0) + $total;
        }
    }
    ksort($merged, SORT_NUMERIC);
    return $merged;
}

/**
 * @param array<int,array<string,mixed>> $rows
 * @param array<int,int> $depth_by_term_taxonomy_id
 * @return array<int,int>
 */
function ll_tools_vocab_lesson_count_deepest_category_rows(array $rows, array $depth_by_term_taxonomy_id): array {
    if (empty($rows) || empty($depth_by_term_taxonomy_id)) {
        return [];
    }

    $deepest_by_post = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $post_id = isset($row['post_id']) ? (int) $row['post_id'] : 0;
        $category_id = isset($row['category_id']) ? (int) $row['category_id'] : 0;
        $term_taxonomy_id = isset($row['term_taxonomy_id']) ? (int) $row['term_taxonomy_id'] : 0;
        if ($post_id <= 0 || $category_id <= 0 || $term_taxonomy_id <= 0 || !array_key_exists($term_taxonomy_id, $depth_by_term_taxonomy_id)) {
            continue;
        }

        $depth = (int) $depth_by_term_taxonomy_id[$term_taxonomy_id];
        if (!isset($deepest_by_post[$post_id]) || $depth > (int) ($deepest_by_post[$post_id]['depth'] ?? -1)) {
            $deepest_by_post[$post_id] = [
                'depth' => $depth,
                'category_ids' => [$category_id => true],
            ];
            continue;
        }

        if ($depth === (int) ($deepest_by_post[$post_id]['depth'] ?? -1)) {
            $deepest_by_post[$post_id]['category_ids'][$category_id] = true;
        }
    }

    $counts = [];
    foreach ($deepest_by_post as $post_row) {
        foreach (array_keys((array) ($post_row['category_ids'] ?? [])) as $category_id_raw) {
            $category_id = (int) $category_id_raw;
            if ($category_id <= 0) {
                continue;
            }
            $counts[$category_id] = ($counts[$category_id] ?? 0) + 1;
        }
    }

    ksort($counts, SORT_NUMERIC);
    return $counts;
}

/**
 * @param int[] $excluded_word_ids
 * @param array<int,int> $depth_by_term_taxonomy_id
 * @return array<int,int>
 */
function ll_tools_vocab_lesson_count_word_deepest_categories(
    int $wordset_id,
    int $wordset_tt_id,
    array $depth_by_term_taxonomy_id,
    bool $only_with_images,
    array $excluded_word_ids = [],
    array $category_ids = [],
    ?bool &$complete = null
): array {
    $complete = true;
    if ($wordset_tt_id <= 0) {
        return [];
    }

    global $wpdb;

    $excluded_word_ids = array_values(array_unique(array_filter(array_map('intval', $excluded_word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    $exclusion_where = '';
    if (!empty($excluded_word_ids)) {
        $exclusion_where = 'AND posts.ID NOT IN (' . implode(',', array_fill(0, count($excluded_word_ids), '%d')) . ')';
    }

    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));
    $category_where = $category_ids === []
        ? ''
        : 'AND category_taxonomy.term_id IN (' . implode(',', array_fill(0, count($category_ids), '%d')) . ')';

    $image_where = '';
    $image_where_params = [];
    if ($only_with_images) {
        if (!function_exists('ll_tools_effective_word_image_presence_sql')) {
            $complete = false;
            return [];
        }
        $image_presence_sql = ll_tools_effective_word_image_presence_sql('posts.ID', $wordset_id, $image_where_params);
        $image_where = "AND {$image_presence_sql}";
    }

    $sql = "
        SELECT
            category_taxonomy.term_id AS category_id,
            COUNT(DISTINCT posts.ID) AS total
        FROM {$wpdb->posts} AS posts
        INNER JOIN {$wpdb->term_relationships} AS wordset_relationships
            ON wordset_relationships.object_id = posts.ID
            AND wordset_relationships.term_taxonomy_id = %d
        INNER JOIN {$wpdb->term_relationships} AS category_relationships
            ON category_relationships.object_id = posts.ID
        INNER JOIN {$wpdb->term_taxonomy} AS category_taxonomy
            ON category_taxonomy.term_taxonomy_id = category_relationships.term_taxonomy_id
            AND category_taxonomy.taxonomy = %s
        WHERE posts.post_type = %s
            AND posts.post_status = %s
            {$exclusion_where}
            {$category_where}
            {$image_where}
        GROUP BY category_taxonomy.term_id
    ";

    $params = [$wordset_tt_id, 'word-category', 'words', 'publish'];
    if (!empty($excluded_word_ids)) {
        $params = array_merge($params, $excluded_word_ids);
    }
    $params = array_merge($params, $category_ids, $image_where_params);

    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    $complete = $wpdb->last_error === '';
    return ll_tools_vocab_lesson_normalize_count_rows($rows);
}

/**
 * @param array<int,int> $depth_by_term_taxonomy_id
 * @return array<int,int>
 */
function ll_tools_vocab_lesson_count_prompt_card_deepest_categories(
    int $wordset_id,
    int $wordset_tt_id,
    array $depth_by_term_taxonomy_id,
    string $prompt_card_post_type,
    bool $only_with_images,
    array $category_ids = [],
    ?bool &$complete = null
): array {
    $complete = true;
    $prompt_card_post_type = sanitize_key($prompt_card_post_type);
    if ($wordset_tt_id <= 0 || empty($depth_by_term_taxonomy_id) || $prompt_card_post_type === '') {
        return [];
    }

    global $wpdb;

    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));
    $category_where = $category_ids === []
        ? ''
        : 'AND category_taxonomy.term_id IN (' . implode(',', array_fill(0, count($category_ids), '%d')) . ')';

    $image_joins = '';
    $image_where = '';
    $image_join_params = [];
    $image_where_params = [];
    if ($only_with_images) {
        $prompt_image_meta_key = defined('LL_TOOLS_PROMPT_CARD_PROMPT_IMAGE_WORD_ID_META_KEY')
            ? LL_TOOLS_PROMPT_CARD_PROMPT_IMAGE_WORD_ID_META_KEY
            : '_ll_prompt_card_prompt_image_word_id';
        $correct_answer_meta_key = defined('LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY')
            ? LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY
            : '_ll_prompt_card_correct_answer_word_id';

        $image_joins = "
            LEFT JOIN {$wpdb->postmeta} AS correct_answer_meta
                ON correct_answer_meta.post_id = posts.ID
                AND correct_answer_meta.meta_key = %s
                AND correct_answer_meta.meta_value <> ''
                AND CAST(correct_answer_meta.meta_value AS UNSIGNED) > 0
            LEFT JOIN {$wpdb->posts} AS correct_answer_words
                ON correct_answer_words.ID = CAST(correct_answer_meta.meta_value AS UNSIGNED)
                AND correct_answer_words.post_type = %s
                AND correct_answer_words.post_status = %s
            LEFT JOIN {$wpdb->postmeta} AS prompt_image_meta
                ON prompt_image_meta.post_id = posts.ID
                AND prompt_image_meta.meta_key = %s
                AND prompt_image_meta.meta_value <> ''
                AND CAST(prompt_image_meta.meta_value AS UNSIGNED) > 0
            LEFT JOIN {$wpdb->posts} AS prompt_image_words
                ON prompt_image_words.ID = CAST(prompt_image_meta.meta_value AS UNSIGNED)
                AND prompt_image_words.post_type = %s
                AND prompt_image_words.post_status = %s
        ";
        $image_join_params = [
            $correct_answer_meta_key,
            'words',
            'publish',
            $prompt_image_meta_key,
            'words',
            'publish'
        ];
        if (!function_exists('ll_tools_effective_word_image_presence_sql')) {
            $complete = false;
            return [];
        }
        $image_presence_sql = ll_tools_effective_word_image_presence_sql('COALESCE(prompt_image_words.ID, correct_answer_words.ID)', $wordset_id, $image_where_params);
        $image_where = "AND correct_answer_words.ID IS NOT NULL AND {$image_presence_sql}";
    }

    $sql = "
        SELECT
            category_taxonomy.term_id AS category_id,
            COUNT(DISTINCT posts.ID) AS total
        FROM {$wpdb->posts} AS posts
        INNER JOIN {$wpdb->term_relationships} AS wordset_relationships
            ON wordset_relationships.object_id = posts.ID
            AND wordset_relationships.term_taxonomy_id = %d
        INNER JOIN {$wpdb->term_relationships} AS category_relationships
            ON category_relationships.object_id = posts.ID
        INNER JOIN {$wpdb->term_taxonomy} AS category_taxonomy
            ON category_taxonomy.term_taxonomy_id = category_relationships.term_taxonomy_id
            AND category_taxonomy.taxonomy = %s
        {$image_joins}
        WHERE posts.post_type = %s
            AND posts.post_status = %s
            {$category_where}
            {$image_where}
        GROUP BY category_taxonomy.term_id
    ";

    $params = array_merge(
        [$wordset_tt_id, 'word-category'],
        $image_join_params,
        [$prompt_card_post_type, 'publish'],
        $category_ids,
        $image_where_params
    );

    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    $complete = $wpdb->last_error === '';
    return ll_tools_vocab_lesson_normalize_count_rows($rows);
}

function ll_tools_get_vocab_lesson_deepest_counts_for_wordset(int $wordset_id, bool $force_refresh = false): array {
    static $request_cache = [];

    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return ['all' => [], 'with_images' => [], 'complete' => true];
    }

    $category_epoch = function_exists('ll_tools_get_category_cache_epoch')
        ? max(1, (int) ll_tools_get_category_cache_epoch())
        : 1;
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $quiz_content_epoch = function_exists('ll_tools_get_quiz_content_cache_epoch')
        ? ll_tools_get_quiz_content_cache_epoch([$wordset_id])
        : (string) $category_epoch;
    $cache_key = 'll_vocab_lesson_deep_counts_' . md5((string) wp_json_encode([
        'schema' => 6,
        'wordset_id' => $wordset_id,
        'category_epoch' => $category_epoch,
        'wordset_epoch' => $wordset_epoch,
        'quiz_content_epoch' => $quiz_content_epoch,
    ]));
    $cache_ttl = (int) apply_filters('ll_tools_vocab_lesson_deepest_counts_cache_ttl', HOUR_IN_SECONDS, $wordset_id);
    if ($cache_ttl < MINUTE_IN_SECONDS) {
        $cache_ttl = MINUTE_IN_SECONDS;
    }
    if ($force_refresh) {
        unset($request_cache[$cache_key]);
        wp_cache_delete($cache_key, 'll_tools');
        delete_transient($cache_key);
    } elseif (array_key_exists($cache_key, $request_cache)) {
        return $request_cache[$cache_key];
    } else {
        $cached = wp_cache_get($cache_key, 'll_tools');
        if ($cached === false) {
            $cached = get_transient($cache_key);
        }
        if (is_array($cached) && !empty($cached['complete'])) {
            $request_cache[$cache_key] = $cached;
            return $cached;
        }
    }

    $complete = true;
    $term_taxonomy_complete = true;
    $wordset_tt_id = ll_tools_vocab_lesson_get_wordset_term_taxonomy_id($wordset_id, $term_taxonomy_complete);
    $complete = $complete && $term_taxonomy_complete;
    $depth_rows_complete = true;
    $depth_rows = ll_tools_vocab_lesson_get_word_category_depth_rows($depth_rows_complete);
    $depth_by_term_taxonomy_id = ll_tools_vocab_lesson_depth_by_term_taxonomy_id($depth_rows);
    $complete = $complete && $depth_rows_complete;
    if ($wordset_tt_id <= 0 || empty($depth_by_term_taxonomy_id)) {
        $result = ['all' => [], 'with_images' => [], 'complete' => $complete];
        if ($complete) {
            $request_cache[$cache_key] = $result;
            wp_cache_set($cache_key, $result, 'll_tools', $cache_ttl);
            set_transient($cache_key, $result, $cache_ttl);
        }
        return $result;
    }

    $prompt_card_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') ? LL_TOOLS_PROMPT_CARD_POST_TYPE : 'll_prompt_card';
    $wrong_answer_complete = true;
    $excluded_word_ids = ll_tools_vocab_lesson_get_specific_wrong_answer_only_word_ids($wordset_id, [], $wrong_answer_complete);
    $complete = $complete && $wrong_answer_complete;

    $word_all_complete = true;
    $word_all_counts = ll_tools_vocab_lesson_count_word_deepest_categories($wordset_id, $wordset_tt_id, $depth_by_term_taxonomy_id, false, $excluded_word_ids, [], $word_all_complete);
    $complete = $complete && $word_all_complete;
    $word_image_complete = true;
    $word_image_counts = ll_tools_vocab_lesson_count_word_deepest_categories($wordset_id, $wordset_tt_id, $depth_by_term_taxonomy_id, true, $excluded_word_ids, [], $word_image_complete);
    $complete = $complete && $word_image_complete;
    $prompt_all_complete = true;
    $prompt_card_all_counts = ll_tools_vocab_lesson_count_prompt_card_deepest_categories($wordset_id, $wordset_tt_id, $depth_by_term_taxonomy_id, $prompt_card_post_type, false, [], $prompt_all_complete);
    $complete = $complete && $prompt_all_complete;
    $prompt_image_complete = true;
    $prompt_card_image_counts = ll_tools_vocab_lesson_count_prompt_card_deepest_categories($wordset_id, $wordset_tt_id, $depth_by_term_taxonomy_id, $prompt_card_post_type, true, [], $prompt_image_complete);
    $complete = $complete && $prompt_image_complete;

    $result = [
        'all' => ll_tools_vocab_lesson_merge_count_maps($word_all_counts, $prompt_card_all_counts),
        'with_images' => ll_tools_vocab_lesson_merge_count_maps($word_image_counts, $prompt_card_image_counts),
        'complete' => $complete,
    ];
    if ($complete) {
        $request_cache[$cache_key] = $result;
        wp_cache_set($cache_key, $result, 'll_tools', $cache_ttl);
        set_transient($cache_key, $result, $cache_ttl);
    }
    return $result;
}

function ll_tools_get_vocab_lesson_category_word_count($category, int $wordset_id, ?array $counts = null, ?bool &$complete = null): int {
    $complete = true;
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return 0;
    }
    $category_resolution_complete = true;
    $category = ll_tools_resolve_vocab_lesson_category_for_wordset(
        $category,
        $wordset_id,
        false,
        $category_resolution_complete
    );
    $complete = $category_resolution_complete;
    if (!$category_resolution_complete || !($category instanceof WP_Term)) {
        return 0;
    }

    if ($counts === null) {
        $counts = ll_tools_get_vocab_lesson_deepest_counts_for_wordset($wordset_id);
    }
    if (array_key_exists('complete', $counts)) {
        $complete = $complete && !empty($counts['complete']);
    }

    $cat_id = (int) $category->term_id;
    $config_complete = true;
    $requires_images = ll_tools_vocab_lesson_category_requires_images($category, $wordset_id, $config_complete);
    $complete = $complete && $config_complete;
    if ($requires_images) {
        return (int) ($counts['with_images'][$cat_id] ?? 0);
    }
    return (int) ($counts['all'][$cat_id] ?? 0);
}

function ll_tools_get_vocab_lesson_category_word_count_targeted_for_requirement(
    $category,
    int $wordset_id,
    bool $requires_images,
    ?bool &$complete = null
): int {
    static $request_cache = [];

    $complete = true;
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return 0;
    }
    $category_resolution_complete = true;
    $category = ll_tools_resolve_vocab_lesson_category_for_wordset(
        $category,
        $wordset_id,
        false,
        $category_resolution_complete
    );
    $complete = $category_resolution_complete;
    if (!$category_resolution_complete || !($category instanceof WP_Term)) {
        return 0;
    }

    $category_id = (int) $category->term_id;
    $category_epoch = function_exists('ll_tools_get_category_cache_version')
        ? max(1, (int) ll_tools_get_category_cache_version($category_id))
        : 1;
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $content_fallback_epoch = function_exists('ll_tools_get_quiz_content_fallback_epoch')
        ? ll_tools_get_quiz_content_fallback_epoch()
        : 'qcf-unavailable';
    if (!$complete) {
        return 0;
    }
    $cache_key = 'll_vocab_lesson_category_count_' . md5((string) wp_json_encode([
        'schema' => 4,
        'wordset_id' => $wordset_id,
        'category_id' => $category_id,
        'category_epoch' => $category_epoch,
        'wordset_epoch' => $wordset_epoch,
        'content_fallback_epoch' => $content_fallback_epoch,
        'requires_images' => $requires_images,
    ]));
    if (array_key_exists($cache_key, $request_cache)) {
        return (int) $request_cache[$cache_key];
    }
    $cached = wp_cache_get($cache_key, 'll_tools');
    if ($cached === false) {
        $cached = get_transient($cache_key);
    }
    if ($cached !== false && is_numeric($cached)) {
        $request_cache[$cache_key] = max(0, (int) $cached);
        return $request_cache[$cache_key];
    }

    $term_taxonomy_complete = true;
    $wordset_tt_id = ll_tools_vocab_lesson_get_wordset_term_taxonomy_id($wordset_id, $term_taxonomy_complete);
    $complete = $term_taxonomy_complete && $wordset_tt_id > 0;
    $wrong_answer_complete = true;
    $excluded_word_ids = ll_tools_vocab_lesson_get_specific_wrong_answer_only_word_ids($wordset_id, [$category_id], $wrong_answer_complete);
    $complete = $complete && $wrong_answer_complete;
    $count_complete = true;
    $counts = ll_tools_vocab_lesson_count_word_deepest_categories(
        $wordset_id,
        $wordset_tt_id,
        [],
        $requires_images,
        $excluded_word_ids,
        [$category_id],
        $count_complete
    );
    $complete = $complete && $count_complete;
    $count = max(0, (int) ($counts[$category_id] ?? 0));
    $cache_ttl = max(MINUTE_IN_SECONDS, (int) apply_filters(
        'll_tools_vocab_lesson_category_count_cache_ttl',
        HOUR_IN_SECONDS,
        $wordset_id,
        $category_id
    ));
    if ($complete) {
        $request_cache[$cache_key] = $count;
        wp_cache_set($cache_key, $count, 'll_tools', $cache_ttl);
        set_transient($cache_key, $count, $cache_ttl);
    }
    return $count;
}

function ll_tools_get_vocab_lesson_category_word_count_targeted($category, int $wordset_id, ?bool &$complete = null): int {
    $complete = true;
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return 0;
    }

    $config_complete = true;
    $requires_images = ll_tools_vocab_lesson_category_requires_images($category, $wordset_id, $config_complete);
    if (!$config_complete) {
        $complete = false;
        return 0;
    }

    $count_complete = true;
    $count = ll_tools_get_vocab_lesson_category_word_count_targeted_for_requirement(
        $category,
        $wordset_id,
        $requires_images,
        $count_complete
    );
    $complete = $config_complete && $count_complete;

    return $count;
}

function ll_tools_can_generate_vocab_lesson($category, int $wordset_id, ?array $counts = null, ?bool &$complete = null): bool {
    $complete = true;
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return false;
    }

    $category_resolution_complete = true;
    $category = ll_tools_resolve_vocab_lesson_category_for_wordset($category, $wordset_id, false, $category_resolution_complete);
    $complete = $category_resolution_complete;
    if (!$category_resolution_complete || !($category instanceof WP_Term)) {
        return false;
    }

    if (isset($category->slug) && $category->slug === 'uncategorized') {
        return false;
    }

    $min_words = ll_tools_get_vocab_lesson_min_word_count($category, $wordset_id);
    $word_count_complete = true;
    $word_count = ll_tools_get_vocab_lesson_category_word_count($category, $wordset_id, $counts, $word_count_complete);
    if (!$word_count_complete) {
        $complete = false;
        return false;
    }
    if ($word_count < $min_words) {
        return false;
    }

    if (function_exists('ll_can_category_generate_quiz')) {
        $quiz_min_words = ll_tools_get_vocab_lesson_quiz_min_word_count();
        $quiz_complete = true;
        $can_generate_quiz = ll_can_category_generate_quiz($category, $quiz_min_words, [$wordset_id], $quiz_complete);
        $complete = $complete && $quiz_complete;
        if (!$quiz_complete || !$can_generate_quiz) {
            return false;
        }
    }

    return true;
}

function ll_tools_get_vocab_lesson_category_ids_for_wordset(int $wordset_id, bool $force_refresh = false, ?bool &$complete = null): array {
    $complete = true;
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return [];
    }

    $min_words = ll_tools_get_vocab_lesson_min_word_count(null, $wordset_id);
    $category_epoch = function_exists('ll_tools_get_category_cache_epoch')
        ? max(1, (int) ll_tools_get_category_cache_epoch())
        : 1;
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $quiz_content_epoch = function_exists('ll_tools_get_quiz_content_cache_epoch')
        ? ll_tools_get_quiz_content_cache_epoch([$wordset_id])
        : (string) $category_epoch;
    $access_signature = function_exists('ll_tools_wordset_page_payload_access_signature')
        ? (string) ll_tools_wordset_page_payload_access_signature($wordset_id, (int) get_current_user_id())
        : '';
    $cache_key = 'll_vocab_lesson_cats_' . md5((string) wp_json_encode([
        'schema' => 5,
        'wordset_id' => $wordset_id,
        'user_id' => (int) get_current_user_id(),
        'access_signature' => $access_signature,
        'min_words' => $min_words,
        'category_epoch' => $category_epoch,
        'wordset_epoch' => $wordset_epoch,
        'quiz_content_epoch' => $quiz_content_epoch,
    ]));
    if (!$force_refresh) {
        $cached = wp_cache_get($cache_key, 'll_tools');
        if ($cached !== false) {
            return $cached;
        }
    } else {
        wp_cache_delete($cache_key, 'll_tools');
    }

    $counts = ll_tools_get_vocab_lesson_deepest_counts_for_wordset($wordset_id, $force_refresh);
    $category_ids = array_unique(array_merge(array_keys($counts['all']), array_keys($counts['with_images'])));
    $category_ids = array_values(array_filter(array_map('intval', $category_ids), function ($id) { return $id > 0; }));

    $ids = [];
    $eligibility_complete = !empty($counts['complete']);
    foreach ($category_ids as $category_id) {
        $category_complete = true;
        if (ll_tools_can_generate_vocab_lesson($category_id, $wordset_id, $counts, $category_complete)) {
            $ids[] = (int) $category_id;
        }
        $eligibility_complete = $eligibility_complete && $category_complete;
    }

    if ($eligibility_complete) {
        wp_cache_set($cache_key, $ids, 'll_tools', HOUR_IN_SECONDS);
    }
    $complete = $eligibility_complete;
    return $ids;
}

function ll_tools_get_or_create_vocab_lesson_page(int $category_id, int $wordset_id) {
    $category = function_exists('ll_tools_resolve_vocab_lesson_category_for_wordset')
        ? ll_tools_resolve_vocab_lesson_category_for_wordset($category_id, $wordset_id, true)
        : get_term($category_id, 'word-category');
    $wordset  = get_term($wordset_id, 'wordset');

    if (!($category instanceof WP_Term) || is_wp_error($category)) {
        return new WP_Error('invalid_category', __('Invalid category.', 'll-tools-text-domain'));
    }
    if (!($wordset instanceof WP_Term) || is_wp_error($wordset)) {
        return new WP_Error('invalid_wordset', __('Invalid word set.', 'll-tools-text-domain'));
    }

    $slug    = ll_tools_vocab_lesson_build_slug($wordset->slug, $category->slug);
    $title   = ll_tools_get_vocab_lesson_title($category, $wordset);
    $content = ll_tools_build_vocab_lesson_content($category, $wordset);
    $category_meta_candidates = array_map('strval', ll_tools_get_vocab_lesson_category_meta_candidates((int) $category->term_id, (int) $wordset->term_id));

    $meta_query = [
        'relation' => 'AND',
        [
            'key'   => LL_TOOLS_VOCAB_LESSON_CATEGORY_META,
            'value' => $category_meta_candidates,
            'compare' => 'IN',
        ],
        [
            'key'   => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
            'value' => (string) $wordset->term_id,
        ],
    ];

    $active_posts = get_posts([
        'post_type'   => 'll_vocab_lesson',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'meta_query'  => $meta_query,
        'numberposts' => -1,
        'fields'      => 'ids',
    ]);

    $trashed_posts = get_posts([
        'post_type'   => 'll_vocab_lesson',
        'post_status' => 'trash',
        'meta_query'  => $meta_query,
        'numberposts' => -1,
        'fields'      => 'ids',
    ]);

    $post_id = 0;
    $status  = 'created';
    $lesson_mutated = false;

    if (!empty($active_posts)) {
        $post_id = (int) $active_posts[0];
        $existing = get_post($post_id);
        if ($existing) {
            $update = ['ID' => $post_id];
            if ((string) $existing->post_title !== $title) {
                $update['post_title'] = $title;
            }
            if ((string) $existing->post_content !== $content) {
                $update['post_content'] = $content;
            }
            if ((string) $existing->post_status !== 'publish') {
                $update['post_status'] = 'publish';
            }
            if ($existing->post_name !== $slug) {
                $canonical_slug = wp_unique_post_slug(
                    $slug,
                    $post_id,
                    $existing->post_status,
                    'll_vocab_lesson',
                    0
                );
                if ((string) $existing->post_name !== $canonical_slug) {
                    $update['post_name'] = $canonical_slug;
                }
            }
            if (count($update) > 1) {
                wp_update_post($update);
                $lesson_mutated = true;
            }
        }

        foreach (array_slice($active_posts, 1) as $dup_id) {
            if (ll_tools_trash_vocab_lesson_post((int) $dup_id, ['notify' => false])) {
                $lesson_mutated = true;
            }
        }
        foreach ($trashed_posts as $trash_id) {
            if (wp_delete_post((int) $trash_id, true)) {
                $lesson_mutated = true;
            }
        }
        $status = 'updated';
    } elseif (!empty($trashed_posts)) {
        $post_id = (int) $trashed_posts[0];
        wp_untrash_post($post_id);
        $restored_slug = wp_unique_post_slug($slug, $post_id, 'publish', 'll_vocab_lesson', 0);
        wp_update_post([
            'ID'           => $post_id,
            'post_title'   => $title,
            'post_name'    => $restored_slug,
            'post_content' => $content,
            'post_status'  => 'publish',
        ]);
        $lesson_mutated = true;
        foreach (array_slice($trashed_posts, 1) as $trash_id) {
            if (wp_delete_post((int) $trash_id, true)) {
                $lesson_mutated = true;
            }
        }
        $status = 'restored';
    } else {
        $unique_slug = wp_unique_post_slug($slug, 0, 'publish', 'll_vocab_lesson', 0);
        $post_id = wp_insert_post([
            'post_title'   => $title,
            'post_name'    => $unique_slug,
            'post_content' => $content,
            'post_status'  => 'publish',
            'post_type'    => 'll_vocab_lesson',
            'post_parent'  => 0,
        ], true);
        if (is_wp_error($post_id)) {
            return $post_id;
        }
        $lesson_mutated = true;
        $status = 'created';
    }

    if ($post_id && !is_wp_error($post_id)) {
        $canonical_category_id = (string) $category->term_id;
        $canonical_wordset_id = (string) $wordset->term_id;
        $identity_meta_is_canonical = static function (array $stored_values, string $canonical_id): bool {
            if ($stored_values === []) {
                return false;
            }
            foreach ($stored_values as $stored_value) {
                if (!is_scalar($stored_value) || (string) $stored_value !== $canonical_id) {
                    return false;
                }
            }
            return true;
        };
        $stored_category_ids = (array) get_post_meta(
            $post_id,
            LL_TOOLS_VOCAB_LESSON_CATEGORY_META,
            false
        );
        if (!$identity_meta_is_canonical($stored_category_ids, $canonical_category_id)) {
            update_post_meta($post_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $canonical_category_id);
            $lesson_mutated = true;
        }
        $stored_wordset_ids = (array) get_post_meta(
            $post_id,
            LL_TOOLS_VOCAB_LESSON_WORDSET_META,
            false
        );
        if (!$identity_meta_is_canonical($stored_wordset_ids, $canonical_wordset_id)) {
            update_post_meta($post_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $canonical_wordset_id);
            $lesson_mutated = true;
        }
        if (metadata_exists('post', $post_id, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META)) {
            if (delete_post_meta($post_id, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META)) {
                $lesson_mutated = true;
            }
        }
        if ($lesson_mutated) {
            ll_tools_invalidate_wordset_page_lesson_cache();
        }
    }

    return [
        'post_id' => (int) $post_id,
        'status'  => $status,
    ];
}

function ll_tools_vocab_lesson_is_preview_only(int $lesson_id): bool {
    $lesson_id = (int) $lesson_id;
    if ($lesson_id <= 0) {
        return false;
    }

    return get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, true) === '1';
}

function ll_tools_current_user_can_view_vocab_lesson_preview(int $lesson_id): bool {
    $lesson_id = (int) $lesson_id;
    if ($lesson_id <= 0 || !is_user_logged_in()) {
        return false;
    }

    $wordset_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    if ($wordset_id <= 0) {
        return current_user_can('manage_options');
    }

    if (current_user_can('manage_options')) {
        return true;
    }

    return function_exists('ll_tools_current_user_can_manage_wordset_content')
        && ll_tools_current_user_can_manage_wordset_content($wordset_id);
}

function ll_tools_get_or_create_vocab_lesson_preview_page(int $category_id, int $wordset_id) {
    $category = function_exists('ll_tools_resolve_vocab_lesson_category_for_wordset')
        ? ll_tools_resolve_vocab_lesson_category_for_wordset($category_id, $wordset_id, true)
        : get_term($category_id, 'word-category');
    $wordset = get_term($wordset_id, 'wordset');

    if (!($category instanceof WP_Term) || is_wp_error($category)) {
        return new WP_Error('invalid_category', __('Invalid category.', 'll-tools-text-domain'));
    }
    if (!($wordset instanceof WP_Term) || is_wp_error($wordset)) {
        return new WP_Error('invalid_wordset', __('Invalid word set.', 'll-tools-text-domain'));
    }

    $slug = ll_tools_vocab_lesson_build_slug($wordset->slug, $category->slug);
    $title = ll_tools_get_vocab_lesson_title($category, $wordset);
    $content = ll_tools_build_vocab_lesson_content($category, $wordset);
    $category_meta_candidates = array_map('strval', ll_tools_get_vocab_lesson_category_meta_candidates((int) $category->term_id, (int) $wordset->term_id));
    $meta_query = [
        'relation' => 'AND',
        [
            'key' => LL_TOOLS_VOCAB_LESSON_CATEGORY_META,
            'value' => $category_meta_candidates,
            'compare' => 'IN',
        ],
        [
            'key' => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
            'value' => (string) $wordset->term_id,
        ],
    ];

    $active_posts = get_posts([
        'post_type' => 'll_vocab_lesson',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'meta_query' => $meta_query,
        'numberposts' => -1,
        'fields' => 'ids',
    ]);

    $post_id = 0;
    $status = 'created';
    foreach ((array) $active_posts as $active_post_id) {
        $active_post_id = (int) $active_post_id;
        if ($active_post_id <= 0) {
            continue;
        }
        $active_post = get_post($active_post_id);
        if (!($active_post instanceof WP_Post)) {
            continue;
        }
        $post_id = $active_post_id;
        $status = ll_tools_vocab_lesson_is_preview_only($active_post_id) ? 'updated' : 'existing';
        break;
    }

    $is_existing_public_lesson = false;
    if ($post_id > 0) {
        $existing = get_post($post_id);
        $is_existing_public_lesson = $existing instanceof WP_Post
            && $existing->post_status === 'publish'
            && !ll_tools_vocab_lesson_is_preview_only($post_id);
        $update = [
            'ID' => $post_id,
            'post_title' => $title,
            'post_content' => $content,
            'post_status' => 'publish',
        ];
        if ($existing instanceof WP_Post && $existing->post_name !== $slug) {
            $update['post_name'] = wp_unique_post_slug(
                $slug,
                $post_id,
                'publish',
                'll_vocab_lesson',
                0
            );
        }
        wp_update_post($update);
    } else {
        $post_id = wp_insert_post([
            'post_title' => $title,
            'post_name' => wp_unique_post_slug($slug, 0, 'publish', 'll_vocab_lesson', 0),
            'post_content' => $content,
            'post_status' => 'publish',
            'post_type' => 'll_vocab_lesson',
            'post_parent' => 0,
        ], true);
        if (is_wp_error($post_id)) {
            return $post_id;
        }
        $post_id = (int) $post_id;
    }

    update_post_meta($post_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, (string) $category->term_id);
    update_post_meta($post_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, (string) $wordset->term_id);
    if (!$is_existing_public_lesson) {
        update_post_meta($post_id, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, '1');
    }
    ll_tools_invalidate_wordset_page_lesson_cache();

    return [
        'post_id' => (int) $post_id,
        'status' => $status,
    ];
}

function ll_tools_trash_vocab_lesson_page(
    int $category_id,
    int $wordset_id,
    ?bool &$complete = null
): int {
    global $wpdb;

    $complete = true;
    $category_meta_candidates = array_map('strval', ll_tools_get_vocab_lesson_category_meta_candidates($category_id, $wordset_id));
    $meta_query = [
        'relation' => 'AND',
        [
            'key'   => LL_TOOLS_VOCAB_LESSON_CATEGORY_META,
            'value' => $category_meta_candidates,
            'compare' => 'IN',
        ],
        [
            'key'   => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
            'value' => (string) $wordset_id,
        ],
    ];

    $wpdb->last_error = '';
    $posts = get_posts([
        'post_type'   => 'll_vocab_lesson',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'meta_query'  => $meta_query,
        'numberposts' => -1,
        'fields'      => 'ids',
        'cache_results' => false,
    ]);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return 0;
    }

    $removed = 0;
    foreach ($posts as $pid) {
        if (ll_tools_trash_vocab_lesson_post((int) $pid)) {
            $removed++;
        } else {
            $complete = false;
            break;
        }
    }
    return $removed;
}

function ll_tools_trash_vocab_lesson_pages_for_wordset(int $wordset_id): int {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return 0;
    }

    $posts = get_posts([
        'post_type'   => 'll_vocab_lesson',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'meta_query'  => [
            [
                'key'   => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
                'value' => (string) $wordset_id,
            ],
        ],
        'numberposts' => -1,
        'fields'      => 'ids',
    ]);

    $removed = 0;
    foreach ($posts as $pid) {
        if (ll_tools_trash_vocab_lesson_post((int) $pid)) {
            $removed++;
        }
    }

    return $removed;
}

function ll_tools_cleanup_invalid_vocab_lesson_pages(
    array $enabled_wordset_ids,
    array $args = [],
    ?bool &$complete = null
): int {
    global $wpdb;

    $complete = true;
    $removed = 0;
    $enabled_wordset_ids = array_values(array_filter(array_map('intval', $enabled_wordset_ids), function ($id) { return $id > 0; }));
    $cleanup_unavailable_categories = ll_tools_vocab_lesson_cleanup_unavailable_categories_allowed($args);
    $skip_wordset_ids = isset($args['skip_wordset_ids']) && is_array($args['skip_wordset_ids'])
        ? array_values(array_unique(array_filter(array_map('intval', $args['skip_wordset_ids']), static function (int $wordset_id): bool {
            return $wordset_id > 0;
        })))
        : [];

    $wpdb->last_error = '';
    $posts = get_posts([
        'post_type'   => 'll_vocab_lesson',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'numberposts' => -1,
        'fields'      => 'all',
        'cache_results' => false,
    ]);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return 0;
    }

    foreach ($posts as $post) {
        $wpdb->last_error = '';
        $wordset_id = (int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
        $wordset_meta_complete = $wpdb->last_error === '';
        $wpdb->last_error = '';
        $category_id = (int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        $category_meta_complete = $wpdb->last_error === '';
        if (!$wordset_meta_complete || !$category_meta_complete) {
            $complete = false;
            break;
        }

        if ($wordset_id <= 0 || $category_id <= 0) {
            continue;
        }

        if (in_array($wordset_id, $skip_wordset_ids, true)) {
            continue;
        }

        if (!in_array($wordset_id, $enabled_wordset_ids, true)) {
            if (ll_tools_trash_vocab_lesson_post((int) $post->ID)) {
                $removed++;
            } else {
                $complete = false;
                break;
            }
            continue;
        }

        $wpdb->last_error = '';
        $wordset = get_term($wordset_id, 'wordset');
        $wordset_lookup_complete = $wpdb->last_error === '' && !is_wp_error($wordset);
        $wpdb->last_error = '';
        $category = get_term($category_id, 'word-category');
        $category_lookup_complete = $wpdb->last_error === '' && !is_wp_error($category);
        if (!$wordset_lookup_complete || !$category_lookup_complete) {
            $complete = false;
            break;
        }
        if (!$wordset || !$category) {
            if (ll_tools_trash_vocab_lesson_post((int) $post->ID)) {
                $removed++;
            } else {
                $complete = false;
                break;
            }
            continue;
        }

        $eligibility_complete = true;
        $can_generate = ll_tools_can_generate_vocab_lesson($category, $wordset_id, null, $eligibility_complete);
        if (!$eligibility_complete) {
            $complete = false;
            break;
        }
        if (!$can_generate) {
            if ($cleanup_unavailable_categories && ll_tools_trash_vocab_lesson_post((int) $post->ID)) {
                $removed++;
            } elseif ($cleanup_unavailable_categories) {
                $complete = false;
                break;
            }
        }
    }

    return $removed;
}

/**
 * Run the legacy synchronous reconciliation.
 *
 * Interactive and scheduled entry points must queue the durable reconciliation
 * below. This helper remains for focused maintenance and compatibility tests.
 */
function ll_tools_sync_vocab_lesson_pages($wordset_ids = null, array $args = []): array {
    $result = [
        'created' => 0,
        'updated' => 0,
        'removed' => 0,
        'guarded_wordsets' => 0,
        'incomplete_wordsets' => 0,
    ];
    $args = wp_parse_args($args, [
        'manual' => false,
        'cleanup_invalid' => false,
        'cleanup_unavailable_categories' => false,
    ]);

    if ($wordset_ids === null) {
        $wordset_ids = ll_tools_get_vocab_lesson_wordset_ids();
    }
    $wordset_ids = array_values(array_filter(array_map('intval', (array) $wordset_ids), function ($id) { return $id > 0; }));
    $cleanup_invalid_pages = ll_tools_vocab_lesson_cleanup_invalid_pages_allowed($args);
    $guard_recent_update = $cleanup_invalid_pages && ll_tools_vocab_lesson_recent_update_guard_active() && empty($args['manual']);

    if (empty($wordset_ids)) {
        if ($cleanup_invalid_pages && (!$guard_recent_update || ll_tools_get_active_vocab_lesson_page_count() <= 0)) {
            $cleanup_complete = true;
            $result['removed'] = ll_tools_cleanup_invalid_vocab_lesson_pages($wordset_ids, $args, $cleanup_complete);
            if (!$cleanup_complete) {
                ll_tools_queue_vocab_lesson_reconciliation_retry([], $args);
                return $result;
            }
        }
        update_option('ll_tools_vocab_lesson_sync_last', time(), false);
        return $result;
    }

    $sync_plan = [];
    $sync_plan_complete = [];
    foreach ($wordset_ids as $wordset_id) {
        $wordset_plan_complete = true;
        $sync_plan[$wordset_id] = ll_tools_get_vocab_lesson_category_ids_for_wordset(
            $wordset_id,
            true,
            $wordset_plan_complete
        );
        $sync_plan_complete[$wordset_id] = $wordset_plan_complete;
    }
    $incomplete_wordset_ids = array_values(array_map('intval', array_keys(array_filter(
        $sync_plan_complete,
        static function (bool $wordset_complete): bool {
            return !$wordset_complete;
        }
    ))));
    $result['incomplete_wordsets'] = count($incomplete_wordset_ids);

    if ($cleanup_invalid_pages) {
        $skip_cleanup_wordset_ids = $incomplete_wordset_ids;
        if ($guard_recent_update) {
            $active_counts = ll_tools_get_active_vocab_lesson_counts_by_wordset($wordset_ids);
            foreach ($wordset_ids as $wordset_id) {
                if (($active_counts[$wordset_id] ?? 0) > 0 && empty($sync_plan[$wordset_id])) {
                    $skip_cleanup_wordset_ids[] = (int) $wordset_id;
                }
            }
            $result['guarded_wordsets'] = count($skip_cleanup_wordset_ids);
        }

        $cleanup_complete = true;
        $result['removed'] = ll_tools_cleanup_invalid_vocab_lesson_pages($wordset_ids, array_merge($args, [
            'skip_wordset_ids' => $skip_cleanup_wordset_ids,
        ]), $cleanup_complete);
        if (!$cleanup_complete) {
            $incomplete_wordset_ids = $wordset_ids;
            $result['incomplete_wordsets'] = count($incomplete_wordset_ids);
        }
    }

    foreach ($wordset_ids as $wordset_id) {
        if (empty($sync_plan_complete[$wordset_id])) {
            continue;
        }
        $category_ids = isset($sync_plan[$wordset_id]) && is_array($sync_plan[$wordset_id])
            ? $sync_plan[$wordset_id]
            : [];
        foreach ($category_ids as $category_id) {
            $created = ll_tools_get_or_create_vocab_lesson_page((int) $category_id, (int) $wordset_id);
            if (is_wp_error($created)) {
                $incomplete_wordset_ids[] = (int) $wordset_id;
                break;
            }
            if (($created['status'] ?? '') === 'created') {
                $result['created']++;
            } else {
                $result['updated']++;
            }
        }
    }

    $incomplete_wordset_ids = array_values(array_unique(array_filter(array_map('intval', $incomplete_wordset_ids))));
    $result['incomplete_wordsets'] = count($incomplete_wordset_ids);
    if ($incomplete_wordset_ids !== []) {
        ll_tools_queue_vocab_lesson_reconciliation_retry($incomplete_wordset_ids, $args);
        return $result;
    }

    update_option('ll_tools_vocab_lesson_sync_last', time(), false);
    return $result;
}

function ll_tools_get_vocab_lesson_reconciliation_state(): array {
    $state = get_option(LL_TOOLS_VOCAB_LESSON_SYNC_STATE_OPTION, []);
    return is_array($state) ? $state : [];
}

function ll_tools_vocab_lesson_reconciliation_is_active(array $state): bool {
    return in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true);
}

function ll_tools_vocab_lesson_reconciliation_batch_size(): int {
    return max(1, min(50, (int) apply_filters('ll_tools_vocab_lesson_reconciliation_batch_size', 10)));
}

function ll_tools_queue_vocab_lesson_reconciliation($wordset_ids = null, array $args = [], bool $restart = true): array {
    $existing = ll_tools_get_vocab_lesson_reconciliation_state();
    if (!$restart && ll_tools_vocab_lesson_reconciliation_is_active($existing)) {
        return $existing;
    }

    if ($wordset_ids === null) {
        $wordset_ids = ll_tools_get_vocab_lesson_wordset_ids();
    }
    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', (array) $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    sort($wordset_ids, SORT_NUMERIC);

    $args = wp_parse_args($args, [
        'manual' => false,
        'cleanup_invalid' => false,
        'cleanup_unavailable_categories' => false,
    ]);
    $cleanup_invalid = !empty($args['cleanup_invalid']);
    $state = [
        'status' => 'queued',
        'phase' => $cleanup_invalid ? 'cleanup' : 'sync',
        'wordset_ids' => $wordset_ids,
        'wordset_index' => 0,
        'category_cursor' => 0,
        'cleanup_cursor' => 0,
        'cleanup_invalid' => $cleanup_invalid,
        'cleanup_unavailable_categories' => !empty($args['cleanup_unavailable_categories']),
        'manual' => !empty($args['manual']),
        'cleanup_processed' => 0,
        'categories_processed' => 0,
        'wordsets_processed' => 0,
        'guarded_wordsets' => 0,
        'guarded_wordset_ids' => [],
        'created' => 0,
        'updated' => 0,
        'removed' => 0,
        'current_wordset_id' => 0,
        'queued_at' => time(),
        'started_at' => 0,
        'completed_at' => 0,
        'message' => '',
    ];
    update_option(LL_TOOLS_VOCAB_LESSON_SYNC_STATE_OPTION, $state, false);
    return $state;
}

function ll_tools_queue_vocab_lesson_reconciliation_retry($wordset_ids = null, array $args = []): array {
    $state = ll_tools_queue_vocab_lesson_reconciliation($wordset_ids, $args, false);
    if (!wp_next_scheduled(LL_TOOLS_VOCAB_LESSON_SYNC_EVENT)) {
        wp_schedule_single_event(time() + 1, LL_TOOLS_VOCAB_LESSON_SYNC_EVENT);
    }
    return $state;
}

function ll_tools_process_vocab_lesson_reconciliation_cleanup_batch(array $state, int $batch_size): array {
    global $wpdb;

    $wpdb->last_error = '';
    $page_ids = array_values(array_filter(array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
        "SELECT ID
         FROM {$wpdb->posts}
         WHERE post_type = %s
           AND post_status IN ('publish', 'draft', 'pending', 'private')
           AND ID > %d
         ORDER BY ID ASC
         LIMIT %d",
        'll_vocab_lesson',
        (int) ($state['cleanup_cursor'] ?? 0),
         $batch_size + 1
    )))));
    if ($wpdb->last_error !== '') {
        $state['status'] = 'queued';
        $state['message'] = __('Vocab lesson cleanup will retry after a temporary database error.', 'll-tools-text-domain');
        return $state;
    }
    $has_more = count($page_ids) > $batch_size;
    $batch_ids = array_slice($page_ids, 0, $batch_size);
    $enabled_lookup = array_fill_keys(array_map('intval', (array) ($state['wordset_ids'] ?? [])), true);
    $guard_recent_update = empty($state['manual']) && ll_tools_vocab_lesson_recent_update_guard_active();
    $guarded_wordset_ids = array_fill_keys(array_map('intval', (array) ($state['guarded_wordset_ids'] ?? [])), true);
    $processed_in_batch = 0;
    $batch_incomplete = false;

    foreach ($batch_ids as $page_id) {
        $wpdb->last_error = '';
        $wordset_id = (int) get_post_meta($page_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
        $wordset_meta_complete = $wpdb->last_error === '';
        $wpdb->last_error = '';
        $category_id = (int) get_post_meta($page_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        $category_meta_complete = $wpdb->last_error === '';
        if (!$wordset_meta_complete || !$category_meta_complete) {
            $batch_incomplete = true;
            break;
        }
        if ($wordset_id <= 0 || $category_id <= 0) {
            $state['cleanup_cursor'] = $page_id;
            $processed_in_batch++;
            continue;
        }

        $is_enabled = isset($enabled_lookup[$wordset_id]);
        if ($is_enabled && $guard_recent_update) {
            $guarded_wordset_ids[$wordset_id] = true;
            $state['cleanup_cursor'] = $page_id;
            $processed_in_batch++;
            continue;
        }

        $remove = !$is_enabled;
        if (!$remove) {
            $wpdb->last_error = '';
            $wordset = get_term($wordset_id, 'wordset');
            $wordset_lookup_complete = $wpdb->last_error === '' && !is_wp_error($wordset);
            $wpdb->last_error = '';
            $category = get_term($category_id, 'word-category');
            $category_lookup_complete = $wpdb->last_error === '' && !is_wp_error($category);
            if (!$wordset_lookup_complete || !$category_lookup_complete) {
                $batch_incomplete = true;
                break;
            }
            $remove = !($wordset instanceof WP_Term) || !($category instanceof WP_Term);
            if (!$remove && !empty($state['cleanup_unavailable_categories'])) {
                $eligibility_complete = true;
                $remove = !ll_tools_can_generate_vocab_lesson($category, $wordset_id, null, $eligibility_complete);
                if (!$eligibility_complete) {
                    $batch_incomplete = true;
                    break;
                }
            }
        }

        if ($remove) {
            if (!ll_tools_trash_vocab_lesson_post($page_id)) {
                $batch_incomplete = true;
                break;
            }
            $state['removed'] = (int) ($state['removed'] ?? 0) + 1;
        }
        $state['cleanup_cursor'] = $page_id;
        $processed_in_batch++;
    }

    $state['cleanup_processed'] = (int) ($state['cleanup_processed'] ?? 0) + $processed_in_batch;
    $state['guarded_wordset_ids'] = array_values(array_map('intval', array_keys($guarded_wordset_ids)));
    $state['guarded_wordsets'] = count($state['guarded_wordset_ids']);
    $state['status'] = 'queued';
    if ($batch_incomplete) {
        $state['message'] = __('Vocab lesson cleanup paused because category eligibility or source data was incomplete.', 'll-tools-text-domain');
        return $state;
    }
    if (!$has_more) {
        $state['phase'] = 'sync';
        $state['category_cursor'] = 0;
        $state['current_wordset_id'] = 0;
    }

    return $state;
}

/** @return int[] */
function ll_tools_get_vocab_lesson_reconciliation_candidate_ids(
    int $wordset_id,
    int $after_category_id,
    int $limit,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $wordset_tt_complete = true;
    $wordset_tt_id = ll_tools_vocab_lesson_get_wordset_term_taxonomy_id($wordset_id, $wordset_tt_complete);
    $complete = $wordset_tt_complete;
    if ($wordset_tt_id <= 0) {
        return [];
    }
    $prompt_card_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') ? LL_TOOLS_PROMPT_CARD_POST_TYPE : 'll_prompt_card';
    $wpdb->last_error = '';
    $category_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT category_taxonomy.term_id
         FROM {$wpdb->posts} AS posts
         INNER JOIN {$wpdb->term_relationships} AS wordset_relationships
            ON wordset_relationships.object_id = posts.ID
           AND wordset_relationships.term_taxonomy_id = %d
         INNER JOIN {$wpdb->term_relationships} AS category_relationships
            ON category_relationships.object_id = posts.ID
         INNER JOIN {$wpdb->term_taxonomy} AS category_taxonomy
            ON category_taxonomy.term_taxonomy_id = category_relationships.term_taxonomy_id
           AND category_taxonomy.taxonomy = %s
         WHERE posts.post_type IN (%s, %s)
           AND posts.post_status = %s
           AND category_taxonomy.term_id > %d
         ORDER BY category_taxonomy.term_id ASC
         LIMIT %d",
        $wordset_tt_id,
        'word-category',
        'words',
        sanitize_key($prompt_card_post_type),
        'publish',
        max(0, $after_category_id),
        max(1, $limit)
    ));
    $complete = $complete && $wpdb->last_error === '';

    return array_values(array_filter(array_map('intval', (array) $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    }));
}

/** @return array{all:array<int,int>,with_images:array<int,int>,complete:bool} */
function ll_tools_get_vocab_lesson_reconciliation_counts(
    int $wordset_id,
    array $category_ids,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));
    $wordset_tt_complete = true;
    $wordset_tt_id = ll_tools_vocab_lesson_get_wordset_term_taxonomy_id($wordset_id, $wordset_tt_complete);
    $complete = $wordset_tt_complete;
    if ($wordset_tt_id <= 0 || $category_ids === []) {
        return ['all' => [], 'with_images' => [], 'complete' => $complete];
    }

    $wpdb->last_error = '';
    $depth_rows = $wpdb->get_results($wpdb->prepare(
        'SELECT term_taxonomy_id, term_id, 0 AS depth'
        . " FROM {$wpdb->term_taxonomy}"
        . ' WHERE taxonomy = %s AND term_id IN (' . implode(',', array_fill(0, count($category_ids), '%d')) . ')',
        array_merge(['word-category'], $category_ids)
    ), ARRAY_A);
    $complete = $complete && $wpdb->last_error === '';
    $depth_by_term_taxonomy_id = ll_tools_vocab_lesson_depth_by_term_taxonomy_id((array) $depth_rows);
    if ($depth_by_term_taxonomy_id === []) {
        return ['all' => [], 'with_images' => [], 'complete' => $complete];
    }

    $wrong_answer_complete = true;
    $excluded_word_ids = ll_tools_vocab_lesson_get_specific_wrong_answer_only_word_ids(
        $wordset_id,
        $category_ids,
        $wrong_answer_complete
    );
    $complete = $complete && $wrong_answer_complete;
    $prompt_card_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') ? LL_TOOLS_PROMPT_CARD_POST_TYPE : 'll_prompt_card';
    $word_all_complete = true;
    $word_all_counts = ll_tools_vocab_lesson_count_word_deepest_categories(
        $wordset_id,
        $wordset_tt_id,
        $depth_by_term_taxonomy_id,
        false,
        $excluded_word_ids,
        $category_ids,
        $word_all_complete
    );
    $complete = $complete && $word_all_complete;
    $word_image_complete = true;
    $word_image_counts = ll_tools_vocab_lesson_count_word_deepest_categories(
        $wordset_id,
        $wordset_tt_id,
        $depth_by_term_taxonomy_id,
        true,
        $excluded_word_ids,
        $category_ids,
        $word_image_complete
    );
    $complete = $complete && $word_image_complete;
    $prompt_all_complete = true;
    $prompt_all_counts = ll_tools_vocab_lesson_count_prompt_card_deepest_categories(
        $wordset_id,
        $wordset_tt_id,
        $depth_by_term_taxonomy_id,
        $prompt_card_post_type,
        false,
        $category_ids,
        $prompt_all_complete
    );
    $complete = $complete && $prompt_all_complete;
    $prompt_image_complete = true;
    $prompt_image_counts = ll_tools_vocab_lesson_count_prompt_card_deepest_categories(
        $wordset_id,
        $wordset_tt_id,
        $depth_by_term_taxonomy_id,
        $prompt_card_post_type,
        true,
        $category_ids,
        $prompt_image_complete
    );
    $complete = $complete && $prompt_image_complete;

    return [
        'all' => ll_tools_vocab_lesson_merge_count_maps($word_all_counts, $prompt_all_counts),
        'with_images' => ll_tools_vocab_lesson_merge_count_maps($word_image_counts, $prompt_image_counts),
        'complete' => $complete,
    ];
}

/**
 * @return array{ids:int[],has_more:bool,counts:array<string,mixed>,complete:bool}
 */
function ll_tools_get_vocab_lesson_reconciliation_category_batch(
    int $wordset_id,
    int $after_category_id,
    int $batch_size
): array {
    $candidate_complete = true;
    $candidate_ids = ll_tools_get_vocab_lesson_reconciliation_candidate_ids(
        $wordset_id,
        $after_category_id,
        $batch_size + 1,
        $candidate_complete
    );
    $batch_ids = array_slice($candidate_ids, 0, $batch_size);
    $counts_complete = $candidate_complete;
    $counts = $candidate_complete
        ? ll_tools_get_vocab_lesson_reconciliation_counts($wordset_id, $batch_ids, $counts_complete)
        : ['all' => [], 'with_images' => [], 'complete' => false];

    return [
        'ids' => $batch_ids,
        'has_more' => count($candidate_ids) > $batch_size,
        'counts' => $counts,
        'complete' => $candidate_complete && $counts_complete && !empty($counts['complete']),
    ];
}

function ll_tools_process_vocab_lesson_reconciliation_sync_batch(array $state, int $batch_size): array {
    global $wpdb;

    $wordset_ids = array_values(array_map('intval', (array) ($state['wordset_ids'] ?? [])));
    $wordset_index = max(0, (int) ($state['wordset_index'] ?? 0));
    if ($wordset_index >= count($wordset_ids)) {
        $state['status'] = 'completed';
        $state['phase'] = 'complete';
        return $state;
    }

    $wordset_id = (int) $wordset_ids[$wordset_index];
    $state['current_wordset_id'] = $wordset_id;
    $wpdb->last_error = '';
    $wordset = $wordset_id > 0 ? get_term($wordset_id, 'wordset') : null;
    if ($wpdb->last_error !== '' || is_wp_error($wordset)) {
        $state['status'] = 'queued';
        $state['message'] = __('Vocab lesson synchronization will retry after a temporary wordset lookup error.', 'll-tools-text-domain');
        return $state;
    }
    if (!($wordset instanceof WP_Term)) {
        $state['wordset_index'] = $wordset_index + 1;
        $state['wordsets_processed'] = (int) ($state['wordsets_processed'] ?? 0) + 1;
        $state['category_cursor'] = 0;
        $state['current_wordset_id'] = 0;
        $state['status'] = $state['wordset_index'] >= count($wordset_ids) ? 'completed' : 'queued';
        $state['phase'] = $state['status'] === 'completed' ? 'complete' : 'sync';
        return $state;
    }

    $category_batch = ll_tools_get_vocab_lesson_reconciliation_category_batch(
        $wordset_id,
        max(0, (int) ($state['category_cursor'] ?? 0)),
        $batch_size
    );
    if (empty($category_batch['complete'])) {
        $state['status'] = 'queued';
        $state['message'] = __('Vocab lesson synchronization paused because category candidates or counts were incomplete.', 'll-tools-text-domain');
        return $state;
    }
    $category_ids = (array) ($category_batch['ids'] ?? []);
    $counts = is_array($category_batch['counts'] ?? null)
        ? $category_batch['counts']
        : ['all' => [], 'with_images' => [], 'complete' => false];

    $processed_in_batch = 0;
    $batch_incomplete = false;
    foreach ($category_ids as $category_id) {
        $category_id = (int) $category_id;
        if ($category_id <= 0) {
            continue;
        }
        $eligibility_complete = true;
        $can_generate = ll_tools_can_generate_vocab_lesson(
            $category_id,
            $wordset_id,
            $counts,
            $eligibility_complete
        );
        if (!$eligibility_complete) {
            $batch_incomplete = true;
            break;
        }
        if ($can_generate) {
            $created = ll_tools_get_or_create_vocab_lesson_page($category_id, $wordset_id);
            if (is_wp_error($created)) {
                $batch_incomplete = true;
                break;
            }
            if (($created['status'] ?? '') === 'created') {
                $state['created'] = (int) ($state['created'] ?? 0) + 1;
            } else {
                $state['updated'] = (int) ($state['updated'] ?? 0) + 1;
            }
        }
        $state['category_cursor'] = $category_id;
        $processed_in_batch++;
    }

    $state['categories_processed'] = (int) ($state['categories_processed'] ?? 0) + $processed_in_batch;
    if ($batch_incomplete) {
        $state['status'] = 'queued';
        $state['message'] = __('Vocab lesson synchronization paused because category eligibility or a page write was incomplete.', 'll-tools-text-domain');
        return $state;
    }
    if (!empty($category_batch['has_more'])) {
        $state['status'] = 'queued';
        return $state;
    }

    $state['wordset_index'] = $wordset_index + 1;
    $state['wordsets_processed'] = (int) ($state['wordsets_processed'] ?? 0) + 1;
    $state['category_cursor'] = 0;
    $state['current_wordset_id'] = 0;
    if ($state['wordset_index'] >= count($wordset_ids)) {
        $state['status'] = 'completed';
        $state['phase'] = 'complete';
    } else {
        $state['status'] = 'queued';
    }

    return $state;
}

function ll_tools_run_vocab_lesson_reconciliation_batch(): array {
    $state = ll_tools_get_vocab_lesson_reconciliation_state();
    if (!ll_tools_vocab_lesson_reconciliation_is_active($state)) {
        return $state;
    }
    if (get_transient(LL_TOOLS_VOCAB_LESSON_SYNC_LOCK)) {
        return $state;
    }

    set_transient(LL_TOOLS_VOCAB_LESSON_SYNC_LOCK, 1, 5 * MINUTE_IN_SECONDS);
    $state['status'] = 'running';
    $state['started_at'] = (int) ($state['started_at'] ?? 0) > 0
        ? (int) $state['started_at']
        : time();
    $state['message'] = '';

    try {
        $batch_size = ll_tools_vocab_lesson_reconciliation_batch_size();
        if ((string) ($state['phase'] ?? '') === 'cleanup') {
            $state = ll_tools_process_vocab_lesson_reconciliation_cleanup_batch($state, $batch_size);
        } else {
            $state = ll_tools_process_vocab_lesson_reconciliation_sync_batch($state, $batch_size);
        }
    } catch (Throwable $error) {
        $state['status'] = 'failed';
        $state['message'] = sanitize_text_field($error->getMessage());
        $state['completed_at'] = time();
    } finally {
        delete_transient(LL_TOOLS_VOCAB_LESSON_SYNC_LOCK);
    }

    if ((string) ($state['status'] ?? '') === 'completed') {
        $state['completed_at'] = time();
        $state['current_wordset_id'] = 0;
        update_option('ll_tools_vocab_lesson_sync_last', time(), false);
        set_transient('ll_tools_vocab_lesson_sync_notice', $state, 5 * MINUTE_IN_SECONDS);
        wp_clear_scheduled_hook(LL_TOOLS_VOCAB_LESSON_SYNC_EVENT);
    }
    update_option(LL_TOOLS_VOCAB_LESSON_SYNC_STATE_OPTION, $state, false);

    if ((string) ($state['status'] ?? '') === 'queued' && !wp_next_scheduled(LL_TOOLS_VOCAB_LESSON_SYNC_EVENT)) {
        wp_schedule_single_event(time() + 1, LL_TOOLS_VOCAB_LESSON_SYNC_EVENT);
    }

    return $state;
}

function ll_tools_sync_vocab_lessons_for_category(int $category_id) {
    if ($category_id <= 0) {
        return;
    }

    if (function_exists('ll_tools_category_maintenance_is_deferred') && ll_tools_category_maintenance_is_deferred()) {
        if (function_exists('ll_tools_queue_deferred_category_maintenance')) {
            ll_tools_queue_deferred_category_maintenance([$category_id]);
        }
        return;
    }

    ll_tools_sync_vocab_lessons_for_category_immediate($category_id);
}

function ll_tools_sync_vocab_lessons_for_category_immediate(int $category_id, bool $force = false, bool $allow_cleanup = false) {
    $category_id = (int) $category_id;
    if ($category_id <= 0) {
        return;
    }

    if (function_exists('ll_tools_get_category_maintenance_runtime')) {
        $state = &ll_tools_get_category_maintenance_runtime();
        if (!$force && isset($state['synced_vocab_category_ids'][$category_id])) {
            return;
        }
        $state['synced_vocab_category_ids'][$category_id] = true;
    }

    $wordset_ids = ll_tools_get_vocab_lesson_wordset_ids();
    if (empty($wordset_ids)) {
        return;
    }

    $retry_wordset_ids = [];
    foreach ($wordset_ids as $wordset_id) {
        $wordset_id = (int) $wordset_id;
        $counts = ll_tools_get_vocab_lesson_deepest_counts_for_wordset($wordset_id, true);
        $eligibility_complete = !empty($counts['complete']);
        $can_generate = $eligibility_complete
            ? ll_tools_can_generate_vocab_lesson($category_id, $wordset_id, $counts, $eligibility_complete)
            : false;
        if (!$eligibility_complete) {
            $retry_wordset_ids[] = $wordset_id;
            continue;
        }
        if ($can_generate) {
            $created = ll_tools_get_or_create_vocab_lesson_page($category_id, $wordset_id);
            if (is_wp_error($created)) {
                $retry_wordset_ids[] = $wordset_id;
            }
        } elseif ($allow_cleanup) {
            $cleanup_complete = true;
            ll_tools_trash_vocab_lesson_page($category_id, $wordset_id, $cleanup_complete);
            if (!$cleanup_complete) {
                $retry_wordset_ids[] = $wordset_id;
            }
        }
    }

    if ($retry_wordset_ids !== []) {
        if (isset($state) && is_array($state)) {
            unset($state['synced_vocab_category_ids'][$category_id]);
        }
        ll_tools_queue_vocab_lesson_reconciliation_retry($retry_wordset_ids);
    }
}

function ll_tools_sync_vocab_lessons_for_word_post($post_id, $post, $update) {
    if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
        return;
    }
    if (!$post || $post->post_type !== 'words' || $post->post_status !== 'publish') {
        return;
    }

    if (function_exists('ll_get_deepest_categories')) {
        $category_ids = wp_list_pluck((array) ll_get_deepest_categories($post_id), 'term_id');
    } else {
        $category_ids = wp_get_post_terms($post_id, 'word-category', ['fields' => 'ids']);
    }
    $wordset_ids  = wp_get_post_terms($post_id, 'wordset', ['fields' => 'ids']);
    if (is_wp_error($category_ids) || is_wp_error($wordset_ids)) {
        return;
    }

    $enabled_wordsets = ll_tools_get_vocab_lesson_wordset_ids();
    $wordset_ids = array_values(array_intersect($enabled_wordsets, array_map('intval', $wordset_ids)));
    $category_ids = array_values(array_map('intval', (array) $category_ids));
    if (function_exists('ll_tools_normalize_category_maintenance_ids')) {
        $category_ids = ll_tools_normalize_category_maintenance_ids($category_ids);
    }

    if (function_exists('ll_tools_category_maintenance_is_deferred') && ll_tools_category_maintenance_is_deferred()) {
        if (function_exists('ll_tools_queue_deferred_category_maintenance')) {
            ll_tools_queue_deferred_category_maintenance($category_ids);
        }
        return;
    }

    $retry_wordset_ids = [];
    foreach ($wordset_ids as $wordset_id) {
        $wordset_id = (int) $wordset_id;
        $counts = ll_tools_get_vocab_lesson_deepest_counts_for_wordset($wordset_id, true);
        foreach ($category_ids as $category_id) {
            $eligibility_complete = !empty($counts['complete']);
            $can_generate = $eligibility_complete
                ? ll_tools_can_generate_vocab_lesson($category_id, $wordset_id, $counts, $eligibility_complete)
                : false;
            if (!$eligibility_complete) {
                $retry_wordset_ids[] = $wordset_id;
                break;
            }
            if ($can_generate) {
                $created = ll_tools_get_or_create_vocab_lesson_page($category_id, $wordset_id);
                if (is_wp_error($created)) {
                    $retry_wordset_ids[] = $wordset_id;
                    break;
                }
            }
        }
    }
    if ($retry_wordset_ids !== []) {
        ll_tools_queue_vocab_lesson_reconciliation_retry($retry_wordset_ids);
    }
}
add_action('save_post_words', 'll_tools_sync_vocab_lessons_for_word_post', 10, 3);

function ll_tools_sync_vocab_lessons_on_term_set($object_id, $terms, $tt_ids, $taxonomy) {
    $post = get_post($object_id);
    if (!$post || $post->post_type !== 'words') {
        return;
    }
    if (!in_array($taxonomy, ['word-category', 'wordset'], true)) {
        return;
    }

    if (function_exists('ll_get_deepest_categories')) {
        $category_ids = wp_list_pluck((array) ll_get_deepest_categories($object_id), 'term_id');
    } else {
        $category_ids = wp_get_post_terms($object_id, 'word-category', ['fields' => 'ids']);
    }
    $wordset_ids  = wp_get_post_terms($object_id, 'wordset', ['fields' => 'ids']);
    if (is_wp_error($category_ids) || is_wp_error($wordset_ids)) {
        return;
    }

    $enabled_wordsets = ll_tools_get_vocab_lesson_wordset_ids();
    $wordset_ids = array_values(array_intersect($enabled_wordsets, array_map('intval', $wordset_ids)));
    $category_ids = array_values(array_map('intval', (array) $category_ids));
    if (function_exists('ll_tools_normalize_category_maintenance_ids')) {
        $category_ids = ll_tools_normalize_category_maintenance_ids($category_ids);
    }

    if (function_exists('ll_tools_category_maintenance_is_deferred') && ll_tools_category_maintenance_is_deferred()) {
        if (function_exists('ll_tools_queue_deferred_category_maintenance')) {
            ll_tools_queue_deferred_category_maintenance($category_ids);
        }
        return;
    }

    $retry_wordset_ids = [];
    foreach ($wordset_ids as $wordset_id) {
        $wordset_id = (int) $wordset_id;
        $counts = ll_tools_get_vocab_lesson_deepest_counts_for_wordset($wordset_id, true);
        foreach ($category_ids as $category_id) {
            $eligibility_complete = !empty($counts['complete']);
            $can_generate = $eligibility_complete
                ? ll_tools_can_generate_vocab_lesson($category_id, $wordset_id, $counts, $eligibility_complete)
                : false;
            if (!$eligibility_complete) {
                $retry_wordset_ids[] = $wordset_id;
                break;
            }
            if ($can_generate) {
                $created = ll_tools_get_or_create_vocab_lesson_page($category_id, $wordset_id);
                if (is_wp_error($created)) {
                    $retry_wordset_ids[] = $wordset_id;
                    break;
                }
            }
        }
    }
    if ($retry_wordset_ids !== []) {
        ll_tools_queue_vocab_lesson_reconciliation_retry($retry_wordset_ids);
    }
}
add_action('set_object_terms', 'll_tools_sync_vocab_lessons_on_term_set', 10, 4);

function ll_tools_sync_vocab_lessons_before_delete($post_id) {
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'words') {
        return;
    }

    if (function_exists('ll_get_deepest_categories')) {
        $category_ids = wp_list_pluck((array) ll_get_deepest_categories($post_id), 'term_id');
    } else {
        $category_ids = wp_get_post_terms($post_id, 'word-category', ['fields' => 'ids']);
    }
    $wordset_ids  = wp_get_post_terms($post_id, 'wordset', ['fields' => 'ids']);
    if (is_wp_error($category_ids) || is_wp_error($wordset_ids)) {
        return;
    }

    $enabled_wordsets = ll_tools_get_vocab_lesson_wordset_ids();
    $wordset_ids = array_values(array_intersect($enabled_wordsets, array_map('intval', $wordset_ids)));
    $category_ids = array_values(array_map('intval', (array) $category_ids));
    if (function_exists('ll_tools_normalize_category_maintenance_ids')) {
        $category_ids = ll_tools_normalize_category_maintenance_ids($category_ids);
    }

    if (function_exists('ll_tools_category_maintenance_is_deferred') && ll_tools_category_maintenance_is_deferred()) {
        if (function_exists('ll_tools_queue_deferred_category_maintenance')) {
            ll_tools_queue_deferred_category_maintenance($category_ids);
        }
        return;
    }

    ll_tools_invalidate_wordset_page_lesson_cache();
}
add_action('before_delete_post', 'll_tools_sync_vocab_lessons_before_delete');

function ll_tools_handle_vocab_lesson_category_sync($term_id) {
    ll_tools_sync_vocab_lessons_for_category((int) $term_id);
}
add_action('created_word-category', 'll_tools_handle_vocab_lesson_category_sync', 15, 1);
add_action('edited_word-category', 'll_tools_handle_vocab_lesson_category_sync', 15, 1);

function ll_tools_handle_vocab_lesson_category_delete($term_id) {
    $scoped_wordset_id = function_exists('ll_tools_wordset_page_get_category_delete_wordset_context')
        ? ll_tools_wordset_page_get_category_delete_wordset_context()
        : 0;
    if ($scoped_wordset_id > 0) {
        ll_tools_trash_vocab_lesson_page((int) $term_id, $scoped_wordset_id);
        return;
    }

    $wordset_ids = ll_tools_get_vocab_lesson_wordset_ids();
    foreach ($wordset_ids as $wordset_id) {
        ll_tools_trash_vocab_lesson_page((int) $term_id, (int) $wordset_id);
    }
}
add_action('delete_word-category', 'll_tools_handle_vocab_lesson_category_delete', 10, 1);

function ll_tools_handle_vocab_lesson_wordset_sync($term_id) {
    $enabled_wordsets = ll_tools_get_vocab_lesson_wordset_ids();
    if (!in_array((int) $term_id, $enabled_wordsets, true)) {
        return;
    }
    ll_tools_queue_vocab_lesson_reconciliation($enabled_wordsets, [
        'manual' => true,
    ], true);
    ll_tools_schedule_vocab_lesson_sync_event(1);
    set_transient('ll_tools_vocab_lesson_flush_rewrite', 1, 5 * MINUTE_IN_SECONDS);
}
add_action('edited_wordset', 'll_tools_handle_vocab_lesson_wordset_sync', 10, 1);

function ll_tools_handle_vocab_lesson_wordset_delete($term_id) {
    $term_id = (int) $term_id;
    if ($term_id > 0) {
        $stored_wordset_ids = ll_tools_normalize_vocab_lesson_wordset_ids(
            get_option('ll_vocab_lesson_wordsets', [])
        );
        $remaining_wordset_ids = array_values(array_diff(
            ll_tools_get_vocab_lesson_wordset_ids(),
            [$term_id]
        ));

        if ($remaining_wordset_ids !== $stored_wordset_ids) {
            $previous_skip_auto_sync = !empty($GLOBALS['ll_tools_vocab_lesson_skip_auto_sync']);
            $GLOBALS['ll_tools_vocab_lesson_skip_auto_sync'] = true;
            try {
                update_option('ll_vocab_lesson_wordsets', $remaining_wordset_ids, false);
            } finally {
                if ($previous_skip_auto_sync) {
                    $GLOBALS['ll_tools_vocab_lesson_skip_auto_sync'] = true;
                } else {
                    unset($GLOBALS['ll_tools_vocab_lesson_skip_auto_sync']);
                }
            }
        }
    }

    ll_tools_trash_vocab_lesson_pages_for_wordset($term_id);
}
add_action('delete_wordset', 'll_tools_handle_vocab_lesson_wordset_delete', 10, 1);

function ll_tools_vocab_lesson_full_sync_update_request_exact(array $before, array $after): bool {
    global $wpdb;

    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options}
         SET option_value = %s
         WHERE option_name = %s
           AND option_value = %s",
        maybe_serialize($after),
        LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION,
        maybe_serialize($before)
    ));
    wp_cache_delete(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, 'options');
    return $updated === 1 && get_option(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, false) === $after;
}

function ll_tools_vocab_lesson_full_sync_delete_request_exact($before): bool {
    global $wpdb;

    if ($before === false) {
        return true;
    }
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options}
         WHERE option_name = %s
           AND option_value = %s",
        LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION,
        maybe_serialize($before)
    ));
    wp_cache_delete(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, 'options');
    return $deleted === 1 || get_option(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, false) === false;
}

function ll_tools_request_vocab_lesson_full_sync(): array {
    $request = [
        'schema' => 1,
        'token' => strtolower(wp_generate_password(24, false, false)),
        'requested_at' => time(),
    ];

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $existing = get_option(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, false);
        if ($existing === false) {
            $saved = add_option(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, $request, '', false);
        } elseif (is_array($existing)) {
            $saved = ll_tools_vocab_lesson_full_sync_update_request_exact($existing, $request);
        } else {
            $saved = ll_tools_vocab_lesson_full_sync_delete_request_exact($existing)
                && add_option(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, $request, '', false);
        }
        wp_cache_delete(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, 'options');
        if (!$saved) {
            continue;
        }

        $stored = get_option(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, false);
        if (is_array($stored) && hash_equals($request['token'], (string) ($stored['token'] ?? ''))) {
            return $stored;
        }
    }

    return [];
}

function ll_tools_schedule_vocab_lesson_sync_event(int $delay = 1): bool {
    if (!wp_next_scheduled(LL_TOOLS_VOCAB_LESSON_SYNC_EVENT)) {
        wp_schedule_single_event(time() + max(0, $delay), LL_TOOLS_VOCAB_LESSON_SYNC_EVENT);
    }
    return wp_next_scheduled(LL_TOOLS_VOCAB_LESSON_SYNC_EVENT) !== false;
}

function ll_tools_schedule_vocab_lesson_full_sync_follow_up(int $delay = MINUTE_IN_SECONDS): bool {
    if (!wp_next_scheduled(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_EVENT)) {
        wp_schedule_single_event(time() + max(1, $delay), LL_TOOLS_VOCAB_LESSON_FULL_SYNC_EVENT);
    }
    return wp_next_scheduled(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_EVENT) !== false;
}

function ll_tools_vocab_lesson_state_matches_full_sync_request(array $state, array $request): bool {
    $actual_wordset_ids = ll_tools_normalize_vocab_lesson_wordset_ids($state['wordset_ids'] ?? []);
    $expected_wordset_ids = ll_tools_normalize_vocab_lesson_wordset_ids(ll_tools_get_vocab_lesson_wordset_ids());
    sort($actual_wordset_ids, SORT_NUMERIC);
    sort($expected_wordset_ids, SORT_NUMERIC);

    return (string) ($state['status'] ?? '') === 'queued'
        && (string) ($state['phase'] ?? '') === 'sync'
        && (int) ($state['wordset_index'] ?? -1) === 0
        && (int) ($state['category_cursor'] ?? -1) === 0
        && (int) ($state['queued_at'] ?? 0) >= max(1, (int) ($request['requested_at'] ?? 0))
        && $actual_wordset_ids === $expected_wordset_ids;
}

function ll_tools_run_vocab_lesson_full_sync_follow_up(): void {
    $request = get_option(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, false);
    if (!is_array($request) || (string) ($request['token'] ?? '') === '') {
        if ($request !== false) {
            ll_tools_vocab_lesson_full_sync_delete_request_exact($request);
        }
        return;
    }

    // WP-Cron consumes the current event before this callback. Re-arm first so
    // the durable request survives a busy worker, a write failure, or a crash.
    ll_tools_schedule_vocab_lesson_full_sync_follow_up(MINUTE_IN_SECONDS);

    $state = ll_tools_get_vocab_lesson_reconciliation_state();
    if (ll_tools_vocab_lesson_reconciliation_is_active($state)) {
        ll_tools_schedule_vocab_lesson_sync_event(1);
        return;
    }

    ll_tools_queue_vocab_lesson_reconciliation(null, [], false);
    $state = ll_tools_get_vocab_lesson_reconciliation_state();
    $worker_scheduled = ll_tools_vocab_lesson_reconciliation_is_active($state)
        && ll_tools_schedule_vocab_lesson_sync_event(1);
    if ($worker_scheduled && ll_tools_vocab_lesson_state_matches_full_sync_request($state, $request)) {
        ll_tools_vocab_lesson_full_sync_delete_request_exact($request);
    }
}
add_action(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_EVENT, 'll_tools_run_vocab_lesson_full_sync_follow_up');

function ll_tools_maybe_schedule_vocab_lesson_full_sync_follow_up(): void {
    $request = get_option(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, false);
    if (is_array($request) && (string) ($request['token'] ?? '') !== '') {
        ll_tools_schedule_vocab_lesson_full_sync_follow_up(1);
    }
    $state = ll_tools_get_vocab_lesson_reconciliation_state();
    if (ll_tools_vocab_lesson_reconciliation_is_active($state)) {
        ll_tools_schedule_vocab_lesson_sync_event(1);
    }
}
add_action('admin_init', 'll_tools_maybe_schedule_vocab_lesson_full_sync_follow_up', 6);

function ll_tools_schedule_vocab_lesson_full_sync(int $delay = 30): void {
    $delay = max(0, $delay);
    $request = ll_tools_request_vocab_lesson_full_sync();
    $state = ll_tools_get_vocab_lesson_reconciliation_state();

    if (ll_tools_vocab_lesson_reconciliation_is_active($state)) {
        // Preserve the current scope and cursor. The distinct request event
        // will launch a fresh all-enabled-wordset pass after it finishes.
        ll_tools_schedule_vocab_lesson_sync_event($delay);
        if (!empty($request)) {
            ll_tools_schedule_vocab_lesson_full_sync_follow_up(max(1, $delay));
        }
        return;
    }

    ll_tools_queue_vocab_lesson_reconciliation(null, [], false);
    $state = ll_tools_get_vocab_lesson_reconciliation_state();
    $worker_scheduled = ll_tools_vocab_lesson_reconciliation_is_active($state)
        && ll_tools_schedule_vocab_lesson_sync_event($delay);
    $consumed = $worker_scheduled
        && !empty($request)
        && ll_tools_vocab_lesson_state_matches_full_sync_request($state, $request)
        && ll_tools_vocab_lesson_full_sync_delete_request_exact($request);
    if (!$consumed && !empty($request)) {
        ll_tools_schedule_vocab_lesson_full_sync_follow_up(max(1, $delay));
    }
}

function ll_tools_vocab_lesson_state_covers_daily_full_sync(array $state): bool {
    if (!ll_tools_vocab_lesson_reconciliation_is_active($state)) {
        return false;
    }

    $actual_wordset_ids = ll_tools_normalize_vocab_lesson_wordset_ids($state['wordset_ids'] ?? []);
    $expected_wordset_ids = ll_tools_normalize_vocab_lesson_wordset_ids(ll_tools_get_vocab_lesson_wordset_ids());
    sort($actual_wordset_ids, SORT_NUMERIC);
    sort($expected_wordset_ids, SORT_NUMERIC);
    return $actual_wordset_ids === $expected_wordset_ids;
}

/** Ensure the daily safety net without chaining another pass behind this one. */
function ll_tools_ensure_daily_vocab_lesson_full_sync(int $delay = 30): void {
    $request = get_option(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_REQUEST_OPTION, false);
    if (is_array($request) && (string) ($request['token'] ?? '') !== '') {
        ll_tools_schedule_vocab_lesson_full_sync_follow_up(1);
        return;
    }

    $state = ll_tools_get_vocab_lesson_reconciliation_state();
    if (ll_tools_vocab_lesson_state_covers_daily_full_sync($state)) {
        ll_tools_schedule_vocab_lesson_sync_event($delay);
        return;
    }

    ll_tools_schedule_vocab_lesson_full_sync($delay);
}

add_action('admin_init', function () {
    if (!ll_tools_vocab_lessons_enabled()) {
        return;
    }
    $last = (int) get_option('ll_tools_vocab_lesson_sync_last', 0);
    if ($last < (time() - DAY_IN_SECONDS)) {
        ll_tools_ensure_daily_vocab_lesson_full_sync();
    }
});

add_action(LL_TOOLS_VOCAB_LESSON_SYNC_EVENT, 'll_tools_run_vocab_lesson_reconciliation_batch');

function ll_tools_register_vocab_lesson_query_vars($vars) {
    $vars[] = 'll_vocab_lesson_wordset';
    $vars[] = 'll_vocab_lesson_category';
    return $vars;
}
add_filter('query_vars', 'll_tools_register_vocab_lesson_query_vars');

function ll_tools_register_vocab_lesson_rewrite_rules() {
    $should_flush = (bool) get_transient('ll_tools_vocab_lesson_flush_rewrite');

    $wordset_ids = ll_tools_get_vocab_lesson_wordset_ids();
    if (empty($wordset_ids)) {
        if ($should_flush) {
            flush_rewrite_rules(false);
            delete_transient('ll_tools_vocab_lesson_flush_rewrite');
        }
        return;
    }

    foreach ($wordset_ids as $wordset_id) {
        $term = get_term((int) $wordset_id, 'wordset');
        if (!$term || is_wp_error($term)) {
            continue;
        }
        $slug = sanitize_title($term->slug);
        if ($slug === '') {
            continue;
        }
        $pattern = '^' . preg_quote($slug, '/') . '/([^/]+)/?$';
        $target  = 'index.php?ll_vocab_lesson_wordset=' . $slug . '&ll_vocab_lesson_category=$matches[1]';
        add_rewrite_rule($pattern, $target, 'top');
    }

    if ($should_flush) {
        flush_rewrite_rules(false);
        delete_transient('ll_tools_vocab_lesson_flush_rewrite');
    }
}
add_action('init', 'll_tools_register_vocab_lesson_rewrite_rules', 20);

/**
 * Word-category slugs are shared site-wide and may carry repeated wordset suffixes.
 * The lesson URL already has the wordset in its first segment.
 */
function ll_tools_vocab_lesson_short_category_slug(string $wordset_slug, string $category_slug): string {
    $suffix = '-' . $wordset_slug;
    while (strlen($category_slug) > strlen($suffix) && str_ends_with($category_slug, $suffix)) {
        $category_slug = substr($category_slug, 0, -strlen($suffix));
    }
    return $category_slug;
}

function ll_tools_find_published_vocab_lesson_ids(int $wordset_id, array $category_ids, int $limit): array {
    if ($category_ids === []) {
        return [];
    }

    return get_posts([
        'post_type'      => 'll_vocab_lesson',
        'post_status'    => 'publish',
        'posts_per_page' => $limit,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'meta_query'     => [
            [
                'key'     => LL_TOOLS_VOCAB_LESSON_CATEGORY_META,
                'value'   => $category_ids,
                'compare' => 'IN',
            ],
            [
                'key'   => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
                'value' => (string) $wordset_id,
            ],
        ],
    ]);
}

function ll_tools_find_vocab_lesson_post_id(string $wordset_slug, string $category_slug, ?bool &$ambiguous = null): int {
    $ambiguous = false;
    $wordset_slug = sanitize_title($wordset_slug);
    $category_slug = sanitize_title($category_slug);
    if ($wordset_slug === '' || $category_slug === '') {
        return 0;
    }

    $wordset = get_term_by('slug', $wordset_slug, 'wordset');
    if (!$wordset instanceof WP_Term) {
        return 0;
    }
    $wordset_id = (int) $wordset->term_id;

    // Preserve exact category routes and existing source-to-copy resolution.
    $category = function_exists('ll_tools_resolve_word_category_term_for_wordsets')
        ? ll_tools_resolve_word_category_term_for_wordsets($category_slug, [$wordset_id])
        : get_term_by('slug', $category_slug, 'word-category');
    if ($category instanceof WP_Term) {
        $posts = ll_tools_find_published_vocab_lesson_ids($wordset_id, [(int) $category->term_id], 1);
        if ($posts !== []) {
            return (int) $posts[0];
        }
    }

    $short_slug = ll_tools_vocab_lesson_short_category_slug($wordset_slug, $category_slug);
    if (ll_tools_vocab_lesson_reserved_wordset_view($wordset_slug, $short_slug) !== '') {
        return 0;
    }

    // Use exact indexed term slugs and cap candidates at the wp_terms.slug width.
    $candidate_slugs = [];
    $suffix = '-' . $wordset_slug;
    for ($slug = $short_slug . $suffix; strlen($slug) <= 200; $slug .= $suffix) {
        $candidate_slugs[] = $slug;
    }
    if ($candidate_slugs === []) {
        return 0;
    }
    $candidate_ids = get_terms([
        'taxonomy'   => 'word-category',
        'slug'       => $candidate_slugs,
        'fields'     => 'ids',
        'hide_empty' => false,
        'number'     => count($candidate_slugs),
    ]);
    if (is_wp_error($candidate_ids)) {
        return 0;
    }

    // Ask for two rows so an ambiguous alias never takes over a lesson URL.
    $posts = ll_tools_find_published_vocab_lesson_ids($wordset_id, $candidate_ids, 2);
    $ambiguous = count($posts) > 1;
    return count($posts) === 1 ? (int) $posts[0] : 0;
}

function ll_tools_vocab_lesson_reserved_wordset_view(string $wordset_slug, string $category_slug): string {
    $wordset_slug = sanitize_title($wordset_slug);
    $category_slug = sanitize_title($category_slug);
    if ($wordset_slug === '' || $category_slug === '') {
        return '';
    }

    $allowed_views = function_exists('ll_tools_get_wordset_page_allowed_views')
        ? ll_tools_get_wordset_page_allowed_views()
        : ['progress', 'hidden-categories', 'settings', 'games', 'classes'];
    $allowed_views = array_values(array_filter(array_map('sanitize_title', (array) $allowed_views)));
    if (!in_array($category_slug, $allowed_views, true)) {
        return '';
    }

    $wordset = get_term_by('slug', $wordset_slug, 'wordset');
    if (!($wordset instanceof WP_Term) || is_wp_error($wordset)) {
        return '';
    }

    return $category_slug;
}

function ll_tools_route_vocab_lesson_request($query_vars) {
    if (is_admin()) {
        return $query_vars;
    }

    $wordset_slug = $query_vars['ll_vocab_lesson_wordset'] ?? '';
    $category_slug = $query_vars['ll_vocab_lesson_category'] ?? '';
    if ($wordset_slug === '' || $category_slug === '') {
        $legacy_slug = $query_vars['ll_vocab_lesson'] ?? '';
        if ($legacy_slug !== '') {
            $GLOBALS['ll_tools_vocab_lesson_request'] = true;
            $legacy_slug = sanitize_title($legacy_slug);
            $legacy_post = get_page_by_path($legacy_slug, OBJECT, 'll_vocab_lesson');
            if ($legacy_post instanceof WP_Post) {
                return [
                    'p' => (int) $legacy_post->ID,
                    'post_type' => 'll_vocab_lesson',
                ];
            }
            $query_vars['post_type'] = 'll_vocab_lesson';
            $query_vars['error'] = '404';
            return $query_vars;
        }
        return $query_vars;
    }

    $reserved_wordset_view = ll_tools_vocab_lesson_reserved_wordset_view((string) $wordset_slug, (string) $category_slug);
    if ($reserved_wordset_view !== '') {
        unset(
            $query_vars['ll_vocab_lesson_wordset'],
            $query_vars['ll_vocab_lesson_category'],
            $query_vars['post_type'],
            $query_vars['error']
        );
        $query_vars['ll_wordset_page'] = sanitize_title((string) $wordset_slug);
        $query_vars['ll_wordset_view'] = $reserved_wordset_view;
        return $query_vars;
    }

    $GLOBALS['ll_tools_vocab_lesson_request'] = true;
    $post_id = ll_tools_find_vocab_lesson_post_id($wordset_slug, $category_slug, $ambiguous);
    if ($post_id > 0) {
        $query_vars = [
            'p' => $post_id,
            'post_type' => 'll_vocab_lesson',
        ];
        return $query_vars;
    }

    // Keep the normal 404 unless a unique, visible word can be resolved at template_redirect.
    $query_vars['_ll_try_lesson_word'] = !$ambiguous;
    $query_vars['post_type'] = 'll_vocab_lesson';
    $query_vars['error'] = '404';
    return $query_vars;
}
add_filter('request', 'll_tools_route_vocab_lesson_request');

add_filter('redirect_canonical', function ($redirect_url) {
    if (!empty($GLOBALS['ll_tools_vocab_lesson_request'])) {
        return false;
    }
    return $redirect_url;
});

function ll_tools_vocab_lesson_template_include($template) {
    if (!is_singular('ll_vocab_lesson')) {
        return $template;
    }
    if (!function_exists('ll_tools_locate_template')) {
        require_once LL_TOOLS_BASE_PATH . 'includes/template-loader.php';
    }
    $located = ll_tools_locate_template('vocab-lesson-template.php');
    if ($located !== '') {
        return $located;
    }
    return $template;
}
add_filter('template_include', 'll_tools_vocab_lesson_template_include', 20);

function ll_tools_vocab_lesson_enforce_frontend_access(): void {
    if (!is_singular('ll_vocab_lesson')) {
        return;
    }

    $lesson_id = (int) get_queried_object_id();
    if ($lesson_id <= 0) {
        return;
    }

    $wordset_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    if ($wordset_id <= 0 || $category_id <= 0) {
        return;
    }

    if (ll_tools_vocab_lesson_is_preview_only($lesson_id) && !ll_tools_current_user_can_view_vocab_lesson_preview($lesson_id)) {
        global $wp_query;
        if ($wp_query instanceof WP_Query) {
            $wp_query->set_404();
        }
        status_header(404);
        nocache_headers();
        return;
    }

    $can_view_wordset = !function_exists('ll_tools_user_can_view_wordset') || ll_tools_user_can_view_wordset($wordset_id);
    $can_view_category = !function_exists('ll_tools_user_can_view_category') || ll_tools_user_can_view_category($category_id);
    if ($can_view_wordset && $can_view_category) {
        return;
    }

    global $wp_query;
    if ($wp_query instanceof WP_Query) {
        $wp_query->set_404();
    }
    status_header(404);
    nocache_headers();
}
add_action('template_redirect', 'll_tools_vocab_lesson_enforce_frontend_access', 1);


function ll_tools_vocab_lesson_get_legacy_redirect_url(): string {
    if (empty($GLOBALS['ll_tools_vocab_lesson_request']) || !is_singular('ll_vocab_lesson')
        || is_preview() || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
        return '';
    }

    $lesson = get_queried_object();
    if (!$lesson instanceof WP_Post || $lesson->post_status !== 'publish' || $lesson->post_password !== ''
        || ll_tools_vocab_lesson_is_preview_only((int) $lesson->ID)) {
        return '';
    }

    $wordset_id = (int) get_post_meta($lesson->ID, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $category_id = (int) get_post_meta($lesson->ID, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    $wordset = get_term($wordset_id, 'wordset');
    $category = get_term($category_id, 'word-category');
    if (!$wordset instanceof WP_Term || !$category instanceof WP_Term) {
        return '';
    }

    $wordset_path = (string) wp_parse_url(trailingslashit(home_url($wordset->slug)), PHP_URL_PATH);
    $request_path = (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if ($wordset_path === '' || !str_starts_with($request_path, $wordset_path)) {
        return '';
    }
    $requested_slug = untrailingslashit(substr($request_path, strlen($wordset_path)));
    $short_slug = ll_tools_vocab_lesson_short_category_slug($wordset->slug, $requested_slug);
    if ($short_slug === $requested_slug || strpos($requested_slug, '/') !== false
        || $short_slug !== ll_tools_vocab_lesson_short_category_slug($wordset->slug, $category->slug)) {
        return '';
    }

    // The redirect precedes the static cache, so check access here as well.
    if ((function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_id))
        || (function_exists('ll_tools_user_can_view_category') && !ll_tools_user_can_view_category($category_id))) {
        return '';
    }

    $url = (string) get_permalink($lesson);
    $canonical_path = (string) wp_parse_url($url, PHP_URL_PATH);
    if (untrailingslashit($canonical_path) !== $wordset_path . $short_slug) {
        // A collision, a reserved section, or a custom permalink kept another URL.
        return '';
    }

    $args = wp_unslash($_GET);
    unset($args['ll_vocab_lesson'], $args['ll_vocab_lesson_wordset'], $args['ll_vocab_lesson_category'], $args['p'], $args['post_type']);
    return wp_validate_redirect(add_query_arg($args, $url), '');
}

function ll_tools_vocab_lesson_redirect_legacy_url(): void {
    $url = ll_tools_vocab_lesson_get_legacy_redirect_url();
    if ($url !== '') {
        nocache_headers();
        if (wp_safe_redirect($url, 301, 'LL Tools Vocabulary Lesson')) {
            exit;
        }
    }
}
add_action('template_redirect', 'll_tools_vocab_lesson_redirect_legacy_url', 0);

function ll_tools_enqueue_vocab_lesson_word_options_modal_assets(): void {
    if (!is_singular('ll_vocab_lesson') || !is_user_logged_in()) {
        return;
    }

    $lesson_id = (int) get_queried_object_id();
    if ($lesson_id <= 0) {
        return;
    }

    $wordset_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    if ($wordset_id <= 0 || $category_id <= 0 || !current_user_can('view_ll_tools')) {
        return;
    }

    if (!function_exists('ll_tools_user_can_edit_vocab_words') || !ll_tools_user_can_edit_vocab_words($wordset_id)) {
        return;
    }

    $iframe_url = function_exists('ll_tools_word_option_rules_build_iframe_url')
        ? ll_tools_word_option_rules_build_iframe_url($lesson_id)
        : '';
    if ($iframe_url === '') {
        return;
    }

    $wordset = get_term($wordset_id, 'wordset');
    $category = get_term($category_id, 'word-category');
    $wordset_name = ($wordset instanceof WP_Term && !is_wp_error($wordset)) ? $wordset->name : '';
    $category_name = '';
    if ($category instanceof WP_Term && !is_wp_error($category)) {
        $category_name = function_exists('ll_tools_get_category_display_name')
            ? ll_tools_get_category_display_name($category, ['wordset_ids' => [$wordset_id]])
            : $category->name;
    }

    ll_enqueue_asset_by_timestamp(
        '/css/vocab-lesson-word-options-modal.css',
        'll-tools-vocab-lesson-word-options-modal',
        ['ll-tools-style']
    );
    ll_enqueue_asset_by_timestamp(
        '/js/vocab-lesson-word-options-modal.js',
        'll-tools-vocab-lesson-word-options-modal',
        [],
        true
    );

    wp_localize_script('ll-tools-vocab-lesson-word-options-modal', 'llToolsVocabLessonWordOptions', [
        'iframeUrl' => $iframe_url,
        'categoryName' => $category_name,
        'wordsetName' => $wordset_name,
        'loadTimeoutMs' => 15000,
        'i18n' => [
            'buttonLabel' => __('Options', 'll-tools-text-domain'),
            'buttonTitle' => __('Edit word option rules for this lesson', 'll-tools-text-domain'),
            'dialogTitle' => __('Word options', 'll-tools-text-domain'),
            'closeLabel' => __('Close', 'll-tools-text-domain'),
            'loading' => __('Opening word options...', 'll-tools-text-domain'),
            'iframeTitle' => __('Lesson word option rules', 'll-tools-text-domain'),
            'loadError' => __('Word options could not be opened.', 'll-tools-text-domain'),
            'loadTimeout' => __('Word options are taking too long to open.', 'll-tools-text-domain'),
            'retryLabel' => __('Retry', 'll-tools-text-domain'),
            'directOpenLabel' => __('Open in a new tab', 'll-tools-text-domain'),
        ],
    ]);
}
add_action('wp_enqueue_scripts', 'll_tools_enqueue_vocab_lesson_word_options_modal_assets', 130);

function ll_tools_enqueue_vocab_lesson_deferred_word_editor_assets(): void {
    if (
        !is_singular('ll_vocab_lesson')
        || !is_user_logged_in()
        || !function_exists('ll_tools_word_edit_modal_enqueue_assets')
    ) {
        return;
    }

    $lesson_id = (int) get_queried_object_id();
    $wordset_id = $lesson_id > 0
        ? (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true)
        : 0;
    if (
        $wordset_id <= 0
        || !current_user_can('view_ll_tools')
        || !function_exists('ll_tools_user_can_edit_vocab_words')
        || !ll_tools_user_can_edit_vocab_words($wordset_id)
    ) {
        return;
    }

    // The lesson already enqueues the word-grid runtime with lesson-specific
    // configuration. Only add the detached editor shell and loader here.
    ll_tools_word_edit_modal_enqueue_assets($wordset_id, [], false);
}
add_action('wp_enqueue_scripts', 'll_tools_enqueue_vocab_lesson_deferred_word_editor_assets', 131);

function ll_tools_print_vocab_lesson_deferred_word_editor_host(): void {
    static $printed = false;
    if (
        $printed
        || !is_singular('ll_vocab_lesson')
        || !is_user_logged_in()
        || !function_exists('ll_tools_word_edit_modal_host_html')
    ) {
        return;
    }

    $lesson_id = (int) get_queried_object_id();
    $wordset_id = $lesson_id > 0
        ? (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true)
        : 0;
    if (
        $wordset_id <= 0
        || !current_user_can('view_ll_tools')
        || !function_exists('ll_tools_user_can_edit_vocab_words')
        || !ll_tools_user_can_edit_vocab_words($wordset_id)
    ) {
        return;
    }

    $printed = true;
    echo ll_tools_word_edit_modal_host_html($wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action('wp_footer', 'll_tools_print_vocab_lesson_deferred_word_editor_host', 4);

function ll_tools_vocab_lesson_bootstrap_flashcards() {
    static $bootstrapped = false;
    if (!is_singular('ll_vocab_lesson')) {
        return;
    }

    if (!function_exists('ll_flashcards_enqueue_and_localize') || !function_exists('ll_qpg_print_flashcard_shell_once')) {
        return;
    }

    if ($bootstrapped) {
        if (false === has_action('wp_footer', 'll_qpg_print_flashcard_shell_once')) {
            add_action('wp_footer', 'll_qpg_print_flashcard_shell_once', 5);
        }
        return;
    }

    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        return;
    }

    $wordset_id = (int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $wordset_slug = '';
    if ($wordset_id > 0) {
        $wordset = get_term($wordset_id, 'wordset');
        if ($wordset && !is_wp_error($wordset)) {
            $wordset_slug = $wordset->slug;
        }
    }

    $wordset_spec = $wordset_slug;
    $wordset_ids = function_exists('ll_flashcards_resolve_wordset_ids')
        ? ll_flashcards_resolve_wordset_ids($wordset_spec, false)
        : [];

    $use_translations = function_exists('ll_flashcards_should_use_translations')
        ? ll_flashcards_should_use_translations($wordset_ids)
        : false;

    if (!function_exists('ll_flashcards_build_categories') || !function_exists('ll_flashcards_pick_initial_batch')) {
        return;
    }

    $lesson_category_id = (int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    $lesson_category = get_term($lesson_category_id, 'word-category');
    if (!$lesson_category instanceof WP_Term || is_wp_error($lesson_category)
        || !ll_tools_vocab_lesson_activity_context_is_accessible((int) $post->ID, $lesson_category_id, $wordset_id)) { return; }
    [$categories, $preselected] = ll_flashcards_build_categories((string) $lesson_category->slug, $use_translations, $wordset_ids);
    [$selected_category_data, $firstCategoryName, $words_data] = ll_flashcards_pick_initial_batch(
        $categories,
        $wordset_ids,
        $wordset_spec !== ''
    );

    $atts = [
        'mode'                 => 'random',
        'wordset'              => $wordset_spec,
        'wordset_fallback'     => false,
        'quiz_mode'            => 'practice',
        'lesson_id'            => (int) $post->ID,
        'wordset_ids_for_popup' => $wordset_ids,
    ];

    ll_flashcards_enqueue_and_localize($atts, $categories, $preselected, $words_data, $firstCategoryName);

    add_action('wp_footer', 'll_qpg_print_flashcard_shell_once', 5);
    $bootstrapped = true;
}

function ll_tools_vocab_lesson_should_preload_flashcards(): bool {
    // Lesson pages ship quiz launch buttons in the header, so the shared
    // flashcard launcher must be ready before users click them.
    $lesson_id = (int) get_queried_object_id();
    if ($lesson_id > 0 && ll_tools_get_vocab_lesson_embedded_mode($lesson_id) !== '') { return false; }
    return (bool) apply_filters('ll_tools_vocab_lesson_preload_flashcards', true);
}

function ll_tools_user_can_edit_vocab_lesson_title(int $category_id = 0): bool {
    if (!is_user_logged_in()) {
        return false;
    }

    if ($category_id <= 0 && is_singular('ll_vocab_lesson')) {
        $lesson_id = (int) get_queried_object_id();
        if ($lesson_id > 0) {
            $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        }
    }

    if ($category_id <= 0) {
        return false;
    }

    if (current_user_can('manage_options')) {
        return true;
    }

    if (current_user_can('edit_term', $category_id)) {
        return true;
    }

    $owner_wordset_id = function_exists('ll_tools_get_category_wordset_owner_id')
        ? (int) ll_tools_get_category_wordset_owner_id($category_id)
        : 0;
    if ($owner_wordset_id > 0 && function_exists('ll_tools_current_user_can_manage_wordset_categories')) {
        return ll_tools_current_user_can_manage_wordset_categories([$owner_wordset_id]);
    }

    return current_user_can('manage_categories');
}

function ll_tools_get_vocab_lesson_category_title_edit_target($category, int $wordset_id = 0): array {
    if (!($category instanceof WP_Term)) {
        $category = get_term($category, 'word-category');
    }

    if (!($category instanceof WP_Term) || is_wp_error($category)) {
        return [
            'field' => 'name',
            'value' => '',
            'display_name' => '',
        ];
    }

    $wordset_ids = $wordset_id > 0 ? [$wordset_id] : [];
    $translation_enabled = function_exists('ll_tools_is_category_translation_enabled')
        ? ll_tools_is_category_translation_enabled($wordset_ids)
        : (bool) get_option('ll_enable_category_translation', 0);
    $target_language = function_exists('ll_tools_get_wordset_translation_language')
        ? strtolower((string) ll_tools_get_wordset_translation_language($wordset_ids))
        : strtolower((string) get_option('ll_translation_language', 'en'));
    $site_language = strtolower((string) get_locale());
    $use_translation = $translation_enabled
        && $target_language !== ''
        && strpos($site_language, $target_language) === 0;

    $display_name = function_exists('ll_tools_get_category_display_name')
        ? (string) ll_tools_get_category_display_name($category, ['wordset_ids' => $wordset_ids])
        : (string) $category->name;
    if (function_exists('ll_tools_decode_display_entities')) {
        $display_name = ll_tools_decode_display_entities($display_name);
    }
    $field = $use_translation ? 'term_translation' : 'name';
    $value = $use_translation
        ? trim((string) get_term_meta((int) $category->term_id, 'term_translation', true))
        : trim((string) $category->name);

    if ($value === '') {
        $value = $display_name !== '' ? $display_name : (string) $category->name;
    }
    if (function_exists('ll_tools_decode_display_entities')) {
        $value = ll_tools_decode_display_entities($value);
    }

    return [
        'field' => $field,
        'value' => $value,
        'display_name' => $display_name,
    ];
}

function ll_tools_user_can_manage_vocab_lesson_category_settings(int $category_id = 0, int $wordset_id = 0): bool {
    if (!is_user_logged_in()) {
        return false;
    }

    if (($category_id <= 0 || $wordset_id <= 0) && is_singular('ll_vocab_lesson')) {
        $lesson_id = (int) get_queried_object_id();
        if ($lesson_id > 0) {
            if ($category_id <= 0) {
                $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
            }
            if ($wordset_id <= 0) {
                $wordset_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
            }
        }
    }

    if ($category_id <= 0) {
        return false;
    }

    if (current_user_can('manage_options') || current_user_can('edit_term', $category_id) || current_user_can('manage_categories')) {
        return true;
    }

    $owner_wordset_id = function_exists('ll_tools_get_category_wordset_owner_id')
        ? (int) ll_tools_get_category_wordset_owner_id($category_id)
        : 0;
    if ($owner_wordset_id <= 0) {
        $owner_wordset_id = $wordset_id;
    }

    if ($owner_wordset_id > 0 && function_exists('ll_tools_current_user_can_manage_wordset_categories')) {
        return ll_tools_current_user_can_manage_wordset_categories([$owner_wordset_id]);
    }

    return false;
}

function ll_tools_get_vocab_lesson_split_category_url(int $wordset_id, int $category_id, int $lesson_id = 0): string {
    $wordset_id = (int) $wordset_id;
    $category_id = (int) $category_id;
    $lesson_id = (int) $lesson_id;
    if ($wordset_id <= 0 || $category_id <= 0 || !function_exists('ll_tools_get_wordset_settings_tool_url')) {
        return '';
    }

    $wordset = get_term($wordset_id, 'wordset');
    if (!($wordset instanceof WP_Term) || is_wp_error($wordset)) {
        return '';
    }

    $back_url = $lesson_id > 0 ? get_permalink($lesson_id) : '';
    $back_url = is_string($back_url) ? $back_url : '';

    $url = ll_tools_get_wordset_settings_tool_url($wordset, 'editor', $back_url);
    $url = add_query_arg([
        'll_editor_category'       => $category_id,
        'll_editor_split_category' => '1',
    ], $url);

    return $url . '#ll-wordset-editor-split';
}

function ll_tools_get_vocab_lesson_category_settings_panel_data($category, int $wordset_id = 0): array {
    global $wpdb;

    $complete = true;
    if (!($category instanceof WP_Term)) {
        $wpdb->last_error = '';
        $category = get_term($category, 'word-category');
        if (is_wp_error($category) || $wpdb->last_error !== '') {
            $complete = false;
        }
    }

    if (!($category instanceof WP_Term) || is_wp_error($category)) {
        return [
            'complete' => false,
            'quiz_config' => [
                'prompt_type' => 'audio',
                'option_type' => 'image',
            ],
            'lesson_grid_text_visibility' => 'inherit',
            'can_manage_privacy' => false,
            'category_visibility' => 'public',
            'category_visibility_inherited_private' => false,
            'enabled_games' => [],
            'game_definitions' => [],
            'recording_types' => [],
            'recording_disabled' => false,
            'recording_type_terms' => [],
            'lineup' => [
                'direction' => 'auto',
                'word_ids' => [],
            ],
            'lineup_items' => [],
        ];
    }

    $quiz_config_complete = true;
    $quiz_config = function_exists('ll_tools_get_category_quiz_config')
        ? ll_tools_get_category_quiz_config($category, $quiz_config_complete)
        : [
            'prompt_type' => 'audio',
            'option_type' => 'image',
        ];
    $complete = $complete && $quiz_config_complete;
    $visibility_complete = true;
    $lesson_grid_text_visibility = function_exists('ll_tools_get_category_lesson_grid_text_visibility_override')
        ? ll_tools_get_category_lesson_grid_text_visibility_override($category, $visibility_complete)
        : 'inherit';
    $complete = $complete && $visibility_complete;
    $can_manage_privacy = function_exists('ll_tools_current_user_can_manage_category_privacy')
        && ll_tools_current_user_can_manage_category_privacy();
    $category_visibility = 'public';
    $category_visibility_inherited_private = false;
    if ($can_manage_privacy) {
        $privacy_complete = true;
        $category_visibility = ll_tools_get_category_visibility($category, $privacy_complete);
        $complete = $complete && $privacy_complete;
        $source_complete = true;
        $source_id = (int) ll_tools_get_category_isolation_source_id($category, $source_complete);
        $complete = $complete && $source_complete;
        if ($source_id > 0 && $source_id !== (int) $category->term_id) {
            $source_privacy_complete = true;
            $category_visibility_inherited_private = ll_tools_is_category_private($source_id, $source_privacy_complete);
            $complete = $complete && $source_privacy_complete;
        }
    }
    $enabled_games_complete = true;
    $enabled_games = function_exists('ll_tools_get_category_enabled_games')
        ? ll_tools_get_category_enabled_games($category, $enabled_games_complete)
        : [];
    $complete = $complete && $enabled_games_complete;
    $game_definitions = function_exists('ll_tools_get_category_game_definitions')
        ? ll_tools_get_category_game_definitions()
        : [];
    $recording_disabled_complete = true;
    $recording_disabled = function_exists('ll_tools_is_category_recording_disabled')
        ? ll_tools_is_category_recording_disabled((int) $category->term_id, $recording_disabled_complete)
        : false;
    $complete = $complete && $recording_disabled_complete;
    $recording_types_complete = true;
    $recording_types = function_exists('ll_tools_get_desired_recording_types_for_category')
        ? ll_tools_get_desired_recording_types_for_category((int) $category->term_id, $recording_types_complete)
        : [];
    $complete = $complete && $recording_types_complete;
    $wpdb->last_error = '';
    $recording_type_terms = get_terms([
        'taxonomy' => 'recording_type',
        'hide_empty' => false,
        'orderby' => 'name',
        'order' => 'ASC',
    ]);
    if (is_wp_error($recording_type_terms) || $wpdb->last_error !== '') {
        $complete = false;
        $recording_type_terms = [];
    }

    $lineup_complete = true;
    $lineup = function_exists('ll_tools_get_category_lineup_stored_config')
        ? ll_tools_get_category_lineup_stored_config($category, $lineup_complete)
        : [
            'direction' => 'auto',
            'word_ids' => [],
        ];
    $complete = $complete && $lineup_complete;

    return [
        'complete' => $complete,
        'quiz_config' => is_array($quiz_config) ? $quiz_config : [],
        'lesson_grid_text_visibility' => (string) $lesson_grid_text_visibility,
        'can_manage_privacy' => $can_manage_privacy,
        'category_visibility' => $category_visibility,
        'category_visibility_inherited_private' => $category_visibility_inherited_private,
        'enabled_games' => is_array($enabled_games) ? array_values($enabled_games) : [],
        'game_definitions' => is_array($game_definitions) ? $game_definitions : [],
        'recording_types' => is_array($recording_types) ? array_values($recording_types) : [],
        'recording_disabled' => (bool) $recording_disabled,
        'recording_type_terms' => is_array($recording_type_terms) ? $recording_type_terms : [],
        'lineup' => is_array($lineup) ? $lineup : ['direction' => 'auto', 'word_ids' => []],
        'lineup_items' => [],
        'wordset_id' => $wordset_id,
    ];
}

function ll_tools_get_vocab_lesson_category_settings_notice(): ?array {
    $rawStatus = $_GET['ll_vocab_lesson_category_settings'] ?? '';
    if (!is_string($rawStatus) || strlen($rawStatus) > 32) {
        return null;
    }
    $status = sanitize_key(wp_unslash($rawStatus));
    if ($status === '') {
        return null;
    }

    $rawMessage = $_GET['ll_vocab_lesson_category_settings_message'] ?? '';
    $message = is_string($rawMessage) && strlen($rawMessage) <= 500
        ? sanitize_text_field(wp_unslash($rawMessage))
        : '';
    if ($status === 'ok') {
        return [
            'type' => 'success',
            'message' => $message !== '' ? $message : __('Category settings saved.', 'll-tools-text-domain'),
        ];
    }

    if ($message !== '') {
        return [
            'type' => 'error',
            'message' => $message,
        ];
    }

    $rawError = $_GET['ll_vocab_lesson_category_settings_error'] ?? '';
    $error = is_string($rawError) && strlen($rawError) <= 64
        ? sanitize_key(wp_unslash($rawError))
        : '';

    switch ($error) {
        case 'permission':
            $message = __('You do not have permission to update this category.', 'll-tools-text-domain');
            break;
        case 'nonce':
            $message = __('Your session expired. Please try again.', 'll-tools-text-domain');
            break;
        case 'wordset':
            $message = __('This lesson no longer matches that word set category.', 'll-tools-text-domain');
            break;
        case 'category':
            $message = __('Category not found.', 'll-tools-text-domain');
            break;
        case 'lesson':
            $message = __('Lesson not found.', 'll-tools-text-domain');
            break;
        case 'delete_blocked':
        case 'category_delete':
        case 'delete':
            $message = __('Unable to delete this category right now.', 'll-tools-text-domain');
            break;
        case 'category_delete_state':
            $message = __('Category deletion progress could not be saved. Please try again.', 'll-tools-text-domain');
            break;
        case 'category_delete_busy':
            $message = __('Another category deletion batch is already running for this word set. Please try again shortly.', 'll-tools-text-domain');
            break;
        default:
            $message = __('Unable to save this category right now.', 'll-tools-text-domain');
            break;
    }

    return [
        'type' => 'error',
        'message' => $message,
    ];
}

function ll_tools_get_vocab_lesson_category_settings_success_redirect_url(int $wordset_id, int $category_id, string $fallback_url = ''): string
{
    $wordset_id = (int) $wordset_id;
    $category_id = (int) $category_id;
    $fallback_url = is_string($fallback_url) ? $fallback_url : '';
    $fallback_url = remove_query_arg([
        'll_vocab_lesson_category_settings',
        'll_vocab_lesson_category_settings_error',
        'll_vocab_lesson_category_settings_message',
    ], $fallback_url);

    $category_meta_candidates = function_exists('ll_tools_get_vocab_lesson_category_meta_candidates')
        ? array_map('strval', ll_tools_get_vocab_lesson_category_meta_candidates($category_id, $wordset_id))
        : [(string) $category_id];
    if (empty($category_meta_candidates)) {
        $category_meta_candidates = [(string) $category_id];
    }

    $active_lesson_ids = get_posts([
        'post_type' => 'll_vocab_lesson',
        'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'cache_results' => false,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'meta_query' => [
            [
                'key' => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
                'value' => (string) $wordset_id,
            ],
            [
                'key' => LL_TOOLS_VOCAB_LESSON_CATEGORY_META,
                'value' => $category_meta_candidates,
                'compare' => 'IN',
            ],
        ],
    ]);

    if (!empty($active_lesson_ids)) {
        $active_lesson_permalink = get_permalink((int) $active_lesson_ids[0]);
        if (is_string($active_lesson_permalink) && $active_lesson_permalink !== '') {
            return add_query_arg([
                'll_vocab_lesson_category_settings' => 'ok',
            ], remove_query_arg([
                'll_vocab_lesson_category_settings',
                'll_vocab_lesson_category_settings_error',
                'll_vocab_lesson_category_settings_message',
            ], $active_lesson_permalink));
        }
    }

    $wordset_term = get_term($wordset_id, 'wordset');
    $wordset_redirect = ($fallback_url !== '') ? $fallback_url : home_url('/');
    if ($wordset_term instanceof WP_Term && !is_wp_error($wordset_term)) {
        if (function_exists('ll_tools_get_wordset_settings_tool_url')) {
            $wordset_redirect = ll_tools_get_wordset_settings_tool_url($wordset_term, 'categories');
        } else {
            $wordset_redirect = add_query_arg([
                'll_wordset_page' => (string) $wordset_term->slug,
                'll_wordset_view' => 'settings',
                'll_wordset_tool' => 'categories',
            ], home_url('/'));
        }
    }

    return add_query_arg([
        'll_wordset_manager_settings' => 'ok',
        'll_wordset_manager_settings_message' => __('Category settings were saved. This category no longer has a vocab lesson page for the current setup.', 'll-tools-text-domain'),
    ], $wordset_redirect);
}

function ll_tools_get_vocab_lesson_category_delete_redirect_url(int $wordset_id, string $fallback_url = '', string $result = 'deleted'): string {
    $wordset_id = (int) $wordset_id;
    $result = sanitize_key($result);
    if (!in_array($result, ['deleted', 'deleting'], true)) {
        $result = 'deleted';
    }
    $fallback_url = is_string($fallback_url) && $fallback_url !== '' ? $fallback_url : home_url('/');
    $redirect_url = $fallback_url;

    $wordset_term = $wordset_id > 0 ? get_term($wordset_id, 'wordset') : null;
    if ($wordset_term instanceof WP_Term && !is_wp_error($wordset_term)) {
        if (function_exists('ll_tools_get_wordset_page_view_url')) {
            $redirect_url = ll_tools_get_wordset_page_view_url($wordset_term);
        } else {
            $redirect_url = home_url('/' . (string) $wordset_term->slug . '/');
        }
    }

    return add_query_arg([
        'll_wordset_inactive_category' => 'ok',
        'll_wordset_inactive_category_result' => $result,
    ], $redirect_url);
}

function ll_tools_get_vocab_lesson_category_delete_error_redirect_url(int $wordset_id, string $fallback_url, string $error, string $message): string {
    $redirect_url = ll_tools_get_vocab_lesson_category_delete_redirect_url($wordset_id, $fallback_url, 'deleting');
    $redirect_url = remove_query_arg([
        'll_wordset_inactive_category',
        'll_wordset_inactive_category_result',
    ], $redirect_url);

    return add_query_arg([
        'll_wordset_inactive_category' => 'error',
        'll_wordset_inactive_category_error' => sanitize_key($error),
        'll_wordset_inactive_category_message' => sanitize_text_field($message),
    ], $redirect_url);
}

function ll_tools_vocab_lesson_enqueue_assets() {
    if (!is_singular('ll_vocab_lesson')) {
        return;
    }
    if (function_exists('ll_qp_enqueue_popup_assets')) {
        ll_qp_enqueue_popup_assets();
    }
    ll_enqueue_asset_by_timestamp('/css/flashcard/base.css', 'll-tools-flashcard-style');
    if (ll_tools_vocab_lesson_should_preload_flashcards()) {
        if (function_exists('ll_tools_enqueue_confetti_asset')) {
            ll_tools_enqueue_confetti_asset();
        }
        ll_tools_vocab_lesson_bootstrap_flashcards();
    }
    $lesson_id = (int) get_queried_object_id();
    $wordset_id = $lesson_id > 0 ? (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true) : 0;
    $category_id = $lesson_id > 0 ? (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true) : 0;
    if (
        $wordset_id > 0
        && $category_id > 0
        && ll_tools_user_can_manage_vocab_lesson_category_settings($category_id, $wordset_id)
        && function_exists('ll_tools_enqueue_category_lineup_manager_assets')
    ) {
        ll_tools_enqueue_category_lineup_manager_assets();
    }
    if ($wordset_id > 0 && $category_id > 0) {
        $category = get_term($category_id, 'word-category');
        if ($category instanceof WP_Term && !is_wp_error($category) && !empty(ll_tools_get_vocab_lesson_prompt_card_preview_ids($wordset_id, $category, 1))) {
            ll_tools_vocab_lesson_enqueue_word_grid_assets($wordset_id, $category, $lesson_id);
        }
    }
    ll_enqueue_asset_by_timestamp('/css/vocab-lesson-pages.css', 'll-vocab-lesson-pages-css', ['ll-tools-flashcard-style']);
    if (ll_tools_is_vocab_lesson_print_request()) {
        ll_enqueue_asset_by_timestamp('/js/vocab-lesson-print-page.js', 'll-tools-vocab-lesson-print-page', [], true);
        wp_localize_script('ll-tools-vocab-lesson-print-page', 'llToolsVocabLessonPrintData', [
            'i18n' => [
                'moveEarlier' => __('Move earlier', 'll-tools-text-domain'),
                'moveLater' => __('Move later', 'll-tools-text-domain'),
                'removeWord' => __('Remove from print', 'll-tools-text-domain'),
                'restoreWord' => __('Add back to print', 'll-tools-text-domain'),
                'restoreAll' => __('Restore all', 'll-tools-text-domain'),
                'removedWords' => __('Removed', 'll-tools-text-domain'),
                'allRemovedTitle' => __('All words removed.', 'll-tools-text-domain'),
                'allRemovedMessage' => __('Restore one or more words to print this lesson.', 'll-tools-text-domain'),
            ],
        ]);
    }
}
add_action('wp_enqueue_scripts', 'll_tools_vocab_lesson_enqueue_assets');

add_action('wp_ajax_ll_tools_update_vocab_lesson_category_title', 'll_tools_update_vocab_lesson_category_title_handler');
function ll_tools_update_vocab_lesson_category_title_handler() {
    $lesson_id = isset($_POST['lesson_id'])
        ? (int) wp_unslash((string) $_POST['lesson_id'])
        : 0;
    $nonce = isset($_POST['nonce'])
        ? wp_unslash((string) $_POST['nonce'])
        : '';
    $submitted_title = isset($_POST['title'])
        ? wp_unslash((string) $_POST['title'])
        : '';

    if ($lesson_id <= 0) {
        wp_send_json_error([
            'message' => __('Missing lesson.', 'll-tools-text-domain'),
        ], 400);
    }

    if ($nonce === '' || !wp_verify_nonce($nonce, 'll_vocab_lesson_title_' . $lesson_id)) {
        wp_send_json_error([
            'message' => __('Invalid request.', 'll-tools-text-domain'),
        ], 403);
    }

    $lesson = get_post($lesson_id);
    if (!$lesson instanceof WP_Post || $lesson->post_type !== 'll_vocab_lesson') {
        wp_send_json_error([
            'message' => __('Lesson not found.', 'll-tools-text-domain'),
        ], 404);
    }

    $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    if ($category_id <= 0) {
        wp_send_json_error([
            'message' => __('Lesson category is missing.', 'll-tools-text-domain'),
        ], 400);
    }

    if (!ll_tools_user_can_edit_vocab_lesson_title($category_id)) {
        wp_send_json_error([
            'message' => __('You do not have permission to edit this category title.', 'll-tools-text-domain'),
        ], 403);
    }

    $category = get_term($category_id, 'word-category');
    if (!($category instanceof WP_Term) || is_wp_error($category)) {
        wp_send_json_error([
            'message' => __('Category not found.', 'll-tools-text-domain'),
        ], 404);
    }

    $title = sanitize_text_field($submitted_title);
    $title = trim(preg_replace('/\s+/u', ' ', $title));
    if ($title === '') {
        wp_send_json_error([
            'message' => __('Enter a category title.', 'll-tools-text-domain'),
        ], 400);
    }

    $wordset_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $edit_target = ll_tools_get_vocab_lesson_category_title_edit_target($category, $wordset_id);
    $field = (string) ($edit_target['field'] ?? 'name');

    if ($field === 'term_translation') {
        update_term_meta($category_id, 'term_translation', $title);
        clean_term_cache($category_id, 'word-category');
        if (function_exists('ll_tools_bump_single_category_cache_version')) {
            ll_tools_bump_single_category_cache_version($category_id);
        }
        if (function_exists('ll_tools_handle_category_sync')) {
            ll_tools_handle_category_sync($category_id);
        }
        if (function_exists('ll_tools_sync_vocab_lessons_for_category')) {
            ll_tools_sync_vocab_lessons_for_category($category_id);
        }
    } else {
        $updated = wp_update_term($category_id, 'word-category', [
            'name' => $title,
            'slug' => (string) $category->slug,
        ]);
        if (is_wp_error($updated)) {
            wp_send_json_error([
                'message' => __('Unable to save this category title right now.', 'll-tools-text-domain'),
            ], 500);
        }
    }

    $updated_category = get_term($category_id, 'word-category');
    if (!($updated_category instanceof WP_Term) || is_wp_error($updated_category)) {
        wp_send_json_error([
            'message' => __('Category not found.', 'll-tools-text-domain'),
        ], 404);
    }

    $updated_target = ll_tools_get_vocab_lesson_category_title_edit_target($updated_category, $wordset_id);
    $display_name = function_exists('ll_tools_get_category_display_name')
        ? (string) ll_tools_get_category_display_name($updated_category, ['wordset_ids' => $wordset_id > 0 ? [$wordset_id] : []])
        : (string) $updated_category->name;
    $category_name = (string) $updated_category->name;
    if (function_exists('ll_tools_decode_display_entities')) {
        $display_name = ll_tools_decode_display_entities($display_name);
        $category_name = ll_tools_decode_display_entities($category_name);
    }

    wp_send_json_success([
        'message' => __('Category title saved.', 'll-tools-text-domain'),
        'field' => (string) ($updated_target['field'] ?? $field),
        'edit_value' => (string) ($updated_target['value'] ?? $display_name),
        'display_name' => $display_name,
        'category_name' => $category_name,
        'category_id' => (int) $updated_category->term_id,
    ]);
}

function ll_tools_vocab_lesson_category_settings_error(string $error_code, string $message, int $status = 400, array $details = []): WP_Error {
    return new WP_Error(
        'll_vocab_lesson_category_settings_' . sanitize_key($error_code),
        $message,
        array_merge([
            'll_vocab_lesson_category_settings_error' => sanitize_key($error_code),
            'status' => $status,
        ], $details)
    );
}

function ll_tools_get_vocab_lesson_category_settings_error_code(WP_Error $error): string {
    $data = $error->get_error_data();
    if (is_array($data) && !empty($data['ll_vocab_lesson_category_settings_error'])) {
        return sanitize_key((string) $data['ll_vocab_lesson_category_settings_error']);
    }

    $code = sanitize_key((string) $error->get_error_code());
    $prefix = 'll_vocab_lesson_category_settings_';
    if (strpos($code, $prefix) === 0) {
        $code = substr($code, strlen($prefix));
    }

    return $code !== '' ? $code : 'save';
}

function ll_tools_vocab_lesson_category_settings_revision_meta_key(): string {
    return '_ll_vocab_lesson_category_settings_revision';
}

function ll_tools_normalize_vocab_lesson_category_settings_client_id($value): string {
    $client_id = strtolower(trim((string) $value));
    return preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $client_id)
        ? $client_id
        : '';
}

function ll_tools_normalize_vocab_lesson_category_settings_revision_state($raw_state): array {
    $raw_state = maybe_unserialize($raw_state);
    if (!is_array($raw_state)) {
        return [
            'revision' => max(0, (int) $raw_state),
            'client_id' => '',
            'sequence' => 0,
        ];
    }

    return [
        'revision' => max(0, (int) ($raw_state['revision'] ?? 0)),
        'client_id' => ll_tools_normalize_vocab_lesson_category_settings_client_id($raw_state['client_id'] ?? ''),
        'sequence' => max(0, (int) ($raw_state['sequence'] ?? 0)),
    ];
}

function ll_tools_get_vocab_lesson_category_settings_revision_state(int $category_id): array {
    if ($category_id <= 0) {
        return ll_tools_normalize_vocab_lesson_category_settings_revision_state(0);
    }

    return ll_tools_normalize_vocab_lesson_category_settings_revision_state(get_term_meta(
        $category_id,
        ll_tools_vocab_lesson_category_settings_revision_meta_key(),
        true
    ));
}

function ll_tools_get_vocab_lesson_category_settings_revision(int $category_id): int {
    $state = ll_tools_get_vocab_lesson_category_settings_revision_state($category_id);
    return (int) $state['revision'];
}

/**
 * Read the revision directly while the caller owns the category settings lock.
 *
 * Bypassing the metadata cache here ensures a request that waited for an older
 * writer observes the revision that writer committed before releasing the lock.
 *
 * @return array<string,int|string>|WP_Error
 */
function ll_tools_read_vocab_lesson_category_settings_revision_state(int $category_id) {
    global $wpdb;

    if ($category_id <= 0) {
        return ll_tools_normalize_vocab_lesson_category_settings_revision_state(0);
    }

    $wpdb->last_error = '';
    $raw_revision = $wpdb->get_var($wpdb->prepare(
        "SELECT meta_value
         FROM {$wpdb->termmeta}
         WHERE term_id = %d AND meta_key = %s
         ORDER BY meta_id DESC
         LIMIT 1",
        $category_id,
        ll_tools_vocab_lesson_category_settings_revision_meta_key()
    ));
    if ($wpdb->last_error !== '') {
        return ll_tools_vocab_lesson_category_settings_error(
            'revision_read',
            __('Unable to save category settings right now.', 'll-tools-text-domain'),
            503
        );
    }

    return ll_tools_normalize_vocab_lesson_category_settings_revision_state($raw_revision);
}

/**
 * @return int|WP_Error
 */
function ll_tools_read_vocab_lesson_category_settings_revision(int $category_id) {
    $state = ll_tools_read_vocab_lesson_category_settings_revision_state($category_id);
    return is_wp_error($state) ? $state : (int) $state['revision'];
}

function ll_tools_write_vocab_lesson_category_settings_revision_state(
    int $category_id,
    int $revision,
    string $client_id,
    int $sequence
): bool {
    if ($category_id <= 0 || $revision <= 0) {
        return false;
    }

    $state = [
        'revision' => $revision,
        'client_id' => ll_tools_normalize_vocab_lesson_category_settings_client_id($client_id),
        'sequence' => max(0, $sequence),
    ];

    $updated = update_term_meta(
        $category_id,
        ll_tools_vocab_lesson_category_settings_revision_meta_key(),
        $state
    );
    if (is_wp_error($updated) || $updated === false) {
        return false;
    }

    $confirmed = ll_tools_read_vocab_lesson_category_settings_revision_state($category_id);
    return !is_wp_error($confirmed) && $confirmed === $state;
}

/**
 * Persist one category-settings meta value and confirm the database row(s)
 * reflect it. A false update result can mean either failure or no change, so
 * the direct readback is authoritative.
 *
 * @param mixed $value
 */
function ll_tools_write_verified_vocab_lesson_category_setting_meta(
    int $category_id,
    string $meta_key,
    $value,
    bool $delete = false
): bool {
    global $wpdb;

    if ($category_id <= 0 || $meta_key === '') {
        return false;
    }

    $wpdb->last_error = '';
    $write_result = $delete
        ? delete_term_meta($category_id, $meta_key)
        : update_term_meta($category_id, $meta_key, $value);
    if (is_wp_error($write_result) || $wpdb->last_error !== '') {
        return false;
    }

    $wpdb->last_error = '';
    $raw_values = $wpdb->get_col($wpdb->prepare(
        "SELECT meta_value
         FROM {$wpdb->termmeta}
         WHERE term_id = %d AND meta_key = %s
         ORDER BY meta_id ASC",
        $category_id,
        $meta_key
    ));
    if ($wpdb->last_error !== '') {
        return false;
    }
    if ($delete) {
        return $raw_values === [];
    }
    if ($raw_values === []) {
        return false;
    }

    foreach ($raw_values as $raw_value) {
        if (maybe_unserialize($raw_value) !== $value) {
            return false;
        }
    }
    return true;
}

function ll_tools_vocab_lesson_category_settings_termmeta_is_transactional(): bool {
    global $wpdb;

    static $detected_by_table = [];
    $table_name = (string) $wpdb->termmeta;
    if (!array_key_exists($table_name, $detected_by_table)) {
        try {
            $wpdb->last_error = '';
            $table_status = $wpdb->get_row($wpdb->prepare(
                'SHOW TABLE STATUS LIKE %s',
                $wpdb->esc_like($table_name)
            ), ARRAY_A);
            $detected_by_table[$table_name] = $wpdb->last_error === ''
                && is_array($table_status)
                && strtolower((string) ($table_status['Engine'] ?? '')) === 'innodb';
        } catch (Throwable $throwable) {
            $detected_by_table[$table_name] = false;
        }
    }

    try {
        return (bool) apply_filters(
            'll_tools_vocab_lesson_category_settings_termmeta_is_transactional',
            $detected_by_table[$table_name],
            $table_name
        );
    } catch (Throwable $throwable) {
        return false;
    }
}

function ll_tools_vocab_lesson_category_settings_lock_name(int $category_id): string {
    global $wpdb;

    $database_name = defined('DB_NAME') ? (string) DB_NAME : '';
    return 'll_vocab_cat_settings_' . substr(hash(
        'sha256',
        $database_name
            . '|' . (string) $wpdb->termmeta
            . '|' . get_current_blog_id()
            . '|' . max(0, $category_id)
    ), 0, 32);
}

function ll_tools_vocab_lesson_category_settings_connection_id(): string {
    global $wpdb;

    try {
        if ($wpdb->dbh instanceof mysqli) {
            return 'mysqli:' . spl_object_id($wpdb->dbh) . ':' . mysqli_thread_id($wpdb->dbh);
        }
        if (is_object($wpdb->dbh)) {
            return get_class($wpdb->dbh) . ':' . spl_object_id($wpdb->dbh);
        }
    } catch (Throwable $throwable) {
        // A closed handle cannot still own a named lock.
    }
    return '';
}

/** @return string|WP_Error */
function ll_tools_acquire_vocab_lesson_category_settings_lock(int $category_id) {
    global $wpdb;

    if ($category_id <= 0) {
        return ll_tools_vocab_lesson_category_settings_error(
            'category',
            __('Category not found.', 'll-tools-text-domain'),
            404
        );
    }

    $lock_name = ll_tools_vocab_lesson_category_settings_lock_name($category_id);
    $connection_id = ll_tools_vocab_lesson_category_settings_connection_id();
    $held_locks = isset($GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'])
        && is_array($GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'])
        ? $GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks']
        : [];
    if (
        isset($held_locks[$lock_name])
        && is_array($held_locks[$lock_name])
        && $connection_id !== ''
        && hash_equals((string) ($held_locks[$lock_name]['connection_id'] ?? ''), $connection_id)
    ) {
        $held_locks[$lock_name]['depth'] = max(1, (int) ($held_locks[$lock_name]['depth'] ?? 1)) + 1;
        $GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'] = $held_locks;
        return $lock_name;
    }
    if (isset($held_locks[$lock_name])) {
        unset($held_locks[$lock_name]);
        $GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'] = $held_locks;
    }

    try {
        $wait_seconds = max(0, min(10, (int) apply_filters(
            'll_tools_vocab_lesson_category_settings_lock_wait_seconds',
            3,
            $category_id
        )));
    } catch (Throwable $throwable) {
        return ll_tools_vocab_lesson_category_settings_error(
            'lock_storage',
            __('Category settings cannot be saved because database locking is unavailable.', 'll-tools-text-domain'),
            503,
            ['retryable' => false]
        );
    }
    try {
        $wpdb->last_error = '';
        $acquired = $wpdb->get_var($wpdb->prepare(
            'SELECT GET_LOCK(%s, %d)',
            $lock_name,
            $wait_seconds
        ));
    } catch (Throwable $throwable) {
        return ll_tools_vocab_lesson_category_settings_error(
            'lock_storage',
            __('Category settings cannot be saved because database locking is unavailable.', 'll-tools-text-domain'),
            503,
            ['retryable' => false]
        );
    }

    if ($wpdb->last_error !== '' || $acquired === null || !in_array((string) $acquired, ['0', '1'], true)) {
        return ll_tools_vocab_lesson_category_settings_error(
            'lock_storage',
            __('Category settings cannot be saved because database locking is unavailable.', 'll-tools-text-domain'),
            503,
            ['retryable' => false]
        );
    }

    if ((string) $acquired !== '1') {
        return '';
    }
    $held_locks[$lock_name] = [
        'connection_id' => ll_tools_vocab_lesson_category_settings_connection_id(),
        'depth' => 1,
    ];
    $GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'] = $held_locks;
    return $lock_name;
}

function ll_tools_release_vocab_lesson_category_settings_lock(string $lock_name): void {
    global $wpdb;

    if ($lock_name === '') {
        return;
    }

    $held_locks = isset($GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'])
        && is_array($GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'])
        ? $GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks']
        : [];
    if (isset($held_locks[$lock_name]) && is_array($held_locks[$lock_name])) {
        $current_connection_id = ll_tools_vocab_lesson_category_settings_connection_id();
        $held_connection_id = (string) ($held_locks[$lock_name]['connection_id'] ?? '');
        if ($current_connection_id === '' || !hash_equals($held_connection_id, $current_connection_id)) {
            unset($held_locks[$lock_name]);
            $GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'] = $held_locks;
            return;
        }
        $depth = max(1, (int) ($held_locks[$lock_name]['depth'] ?? 1));
        if ($depth > 1) {
            $held_locks[$lock_name]['depth'] = $depth - 1;
            $GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'] = $held_locks;
            return;
        }
        unset($held_locks[$lock_name]);
        $GLOBALS['ll_tools_vocab_lesson_category_settings_held_locks'] = $held_locks;
    }

    try {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
    } catch (Throwable $throwable) {
        // Named locks are connection-scoped and are released at request end.
    }
}

/** @return true|WP_Error */
function ll_tools_require_vocab_lesson_category_exists_after_lock(int $category_id) {
    global $wpdb;

    $wpdb->last_error = '';
    $term_taxonomy_id = $wpdb->get_var($wpdb->prepare(
        "SELECT term_taxonomy_id
         FROM {$wpdb->term_taxonomy}
         WHERE term_id = %d AND taxonomy = %s
         LIMIT 1",
        $category_id,
        'word-category'
    ));
    if ($wpdb->last_error !== '') {
        return ll_tools_vocab_lesson_category_settings_error(
            'category_source',
            __('Unable to save category settings right now.', 'll-tools-text-domain'),
            503,
            ['retryable' => true]
        );
    }
    if ($term_taxonomy_id === null) {
        return ll_tools_vocab_lesson_category_settings_error(
            'category',
            __('Category not found.', 'll-tools-text-domain'),
            404
        );
    }

    return true;
}

/**
 * Serialize an external category-settings mutation with lesson autosaves and
 * commit one conservative revision bump in the same transaction.
 *
 * @param callable():mixed $mutation
 * @return mixed|WP_Error
 */
function ll_tools_run_vocab_lesson_category_settings_external_mutation(
    int $category_id,
    callable $mutation,
    ?int $expected_revision = null
) {
    global $wpdb;

    if ($category_id <= 0) {
        return ll_tools_vocab_lesson_category_settings_error(
            'category',
            __('Category not found.', 'll-tools-text-domain'),
            404
        );
    }

    $lock_name = ll_tools_acquire_vocab_lesson_category_settings_lock($category_id);
    if (is_wp_error($lock_name)) {
        return $lock_name;
    }
    if ($lock_name === '') {
        return ll_tools_vocab_lesson_category_settings_error(
            'busy',
            __('Unable to save category settings right now.', 'll-tools-text-domain'),
            409,
            ['retryable' => true]
        );
    }

    $transaction_active = false;
    $settings_transaction = null;
    try {
        // A caller may have primed term meta before waiting for this lock. Drop
        // that snapshot so every read made while holding the lock observes the
        // writer that committed immediately before us.
        try {
            wp_cache_delete($category_id, 'term_meta');
        } catch (Throwable $throwable) {
            // Direct database reads below remain authoritative.
        }

        $category_exists = ll_tools_require_vocab_lesson_category_exists_after_lock($category_id);
        if (is_wp_error($category_exists)) {
            return $category_exists;
        }

        $revision_state = ll_tools_read_vocab_lesson_category_settings_revision_state($category_id);
        if (is_wp_error($revision_state)) {
            return $revision_state;
        }
        $current_revision = (int) $revision_state['revision'];
        if ($expected_revision !== null && $expected_revision !== $current_revision) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_conflict',
                __('Category settings changed elsewhere. Reload the page and try again.', 'll-tools-text-domain'),
                409,
                [
                    'current_revision' => $current_revision,
                    'same_client_predecessor' => 0,
                ]
            );
        }
        if ($current_revision >= 2147483646) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_write',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        if (!ll_tools_vocab_lesson_category_settings_termmeta_is_transactional()) {
            return ll_tools_vocab_lesson_category_settings_error(
                'transaction_storage',
                __('Category settings cannot be saved until the term metadata table supports transactions.', 'll-tools-text-domain'),
                503,
                ['retryable' => false]
            );
        }

        $settings_transaction = function_exists('ll_tools_strict_term_insert_begin_transaction')
            ? ll_tools_strict_term_insert_begin_transaction()
            : null;
        if (!is_array($settings_transaction)) {
            return ll_tools_vocab_lesson_category_settings_error(
                'transaction_start',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        $transaction_active = true;

        $result = $mutation();
        if (is_wp_error($result)) {
            return $result;
        }

        $next_revision = $current_revision + 1;
        if (!ll_tools_write_vocab_lesson_category_settings_revision_state(
            $category_id,
            $next_revision,
            '',
            0
        )) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_write',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }

        if (!ll_tools_strict_term_insert_commit_transaction($settings_transaction)) {
            return ll_tools_vocab_lesson_category_settings_error(
                'transaction_commit',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        $transaction_active = false;
        try {
            wp_cache_delete($category_id, 'term_meta');
        } catch (Throwable $throwable) {
            // The transaction is already committed; do not report it failed.
        }

        if (is_array($result) && !empty($result['privacy_updated'])) {
            ll_tools_invalidate_wordset_page_lesson_cache();
        }
        if (is_array($result)) {
            $result['revision'] = $next_revision;
        }
        return $result;
    } finally {
        if ($transaction_active) {
            try {
                if (is_array($settings_transaction) && function_exists('ll_tools_strict_term_insert_rollback_transaction')) {
                    ll_tools_strict_term_insert_rollback_transaction($settings_transaction);
                } else {
                    $wpdb->query('ROLLBACK');
                }
            } catch (Throwable $throwable) {
                // The named lock remains held until the connection closes.
            }
            try {
                wp_cache_delete($category_id, 'term_meta');
            } catch (Throwable $throwable) {
                // The SQL rollback result is independent of cache eviction.
            }
        }
        ll_tools_release_vocab_lesson_category_settings_lock($lock_name);
    }
}

/**
 * @param array<string,mixed> $request
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_vocab_lesson_category_settings_bounded_scalar($value, int $max_bytes, bool &$valid): string {
    $valid = is_string($value) || is_int($value);
    if (!$valid) {
        return '';
    }

    $value = wp_unslash((string) $value);
    if (strlen($value) > max(1, $max_bytes)) {
        $valid = false;
        return '';
    }
    return $value;
}

function ll_tools_vocab_lesson_category_settings_positive_id($value, bool &$valid): int {
    $valid = (is_int($value) && $value > 0)
        || (
            is_string($value)
            && strlen($value) <= 20
            && preg_match('/^[1-9]\d*$/D', $value) === 1
            && (string) (int) $value === $value
        );
    return $valid ? (int) $value : 0;
}

/**
 * @return string[]
 */
function ll_tools_vocab_lesson_category_settings_bounded_string_list(
    $value,
    int $max_values,
    int $max_value_bytes,
    int $max_total_bytes,
    bool &$valid
): array {
    $valid = is_array($value) && count($value) <= max(1, $max_values);
    if (!$valid) {
        return [];
    }

    $values = [];
    $total_bytes = 0;
    foreach ($value as $key => $item) {
        if (!is_string($item)) {
            $valid = false;
            return [];
        }
        $item = wp_unslash($item);
        $total_bytes += strlen((string) $key) + strlen($item);
        if (strlen($item) > max(1, $max_value_bytes) || $total_bytes > max(1, $max_total_bytes)) {
            $valid = false;
            return [];
        }
        $values[] = $item;
    }
    return $values;
}

/** @return array<string,mixed>|WP_Error */
function ll_tools_validate_vocab_lesson_category_settings_request_shape(array $request) {
    $valid = true;
    $activity_settings = ll_tools_vocab_lesson_activity_settings_from_request($request);
    if (is_wp_error($activity_settings)) { return $activity_settings; }
    $question_limit = ll_tools_quiz_question_limit_from_request($request, 'll_vocab_lesson_');
    if (is_wp_error($question_limit)) { return $question_limit; }
    $category_visibility_present = array_key_exists('ll_vocab_lesson_category_visibility', $request);
    $category_visibility = $category_visibility_present
        ? ll_tools_vocab_lesson_category_settings_bounded_scalar(
            $request['ll_vocab_lesson_category_visibility'],
            7,
            $valid
        )
        : '';
    if (!$valid || ($category_visibility_present && !in_array($category_visibility, ['public', 'private'], true))) {
        return ll_tools_vocab_lesson_category_settings_error(
            'settings_request',
            __('Invalid request.', 'll-tools-text-domain'),
            400
        );
    }
    $prompt_present = array_key_exists('ll_vocab_lesson_quiz_prompt_type', $request);
    $prompt_type = $prompt_present
        ? ll_tools_vocab_lesson_category_settings_bounded_scalar(
            $request['ll_vocab_lesson_quiz_prompt_type'],
            64,
            $valid
        )
        : '';
    if (!$valid) {
        return ll_tools_vocab_lesson_category_settings_error(
            'settings_request',
            __('Invalid request.', 'll-tools-text-domain'),
            400
        );
    }

    $option_present = array_key_exists('ll_vocab_lesson_quiz_option_type', $request);
    $option_type = $option_present
        ? ll_tools_vocab_lesson_category_settings_bounded_scalar(
            $request['ll_vocab_lesson_quiz_option_type'],
            64,
            $valid
        )
        : '';
    if (!$valid) {
        return ll_tools_vocab_lesson_category_settings_error(
            'settings_request',
            __('Invalid request.', 'll-tools-text-domain'),
            400
        );
    }

    $grid_visibility = array_key_exists('ll_vocab_lesson_grid_text_visibility', $request)
        ? sanitize_key(ll_tools_vocab_lesson_category_settings_bounded_scalar(
            $request['ll_vocab_lesson_grid_text_visibility'],
            16,
            $valid
        ))
        : 'inherit';
    if (!$valid || !in_array($grid_visibility, ['inherit', 'show', 'hide'], true)) {
        return ll_tools_vocab_lesson_category_settings_error(
            'settings_request',
            __('Invalid request.', 'll-tools-text-domain'),
            400
        );
    }

    $enabled_games = ll_tools_vocab_lesson_category_settings_bounded_string_list(
        $request['ll_vocab_lesson_category_enabled_games'] ?? [],
        32,
        64,
        2048,
        $valid
    );
    if (!$valid) {
        return ll_tools_vocab_lesson_category_settings_error(
            'settings_request',
            __('Invalid request.', 'll-tools-text-domain'),
            400
        );
    }

    $recording_types = ll_tools_vocab_lesson_category_settings_bounded_string_list(
        $request['ll_vocab_lesson_desired_recording_types'] ?? [],
        100,
        200,
        20000,
        $valid
    );
    if (!$valid) {
        return ll_tools_vocab_lesson_category_settings_error(
            'settings_request',
            __('Invalid request.', 'll-tools-text-domain'),
            400
        );
    }

    $lineup_submitted = array_key_exists('ll_vocab_lesson_category_lineup_submitted', $request);
    $lineup_direction = 'auto';
    $lineup_replace = false;
    $lineup_word_ids = '';
    if ($lineup_submitted) {
        $submitted_marker = ll_tools_vocab_lesson_category_settings_bounded_scalar(
            $request['ll_vocab_lesson_category_lineup_submitted'],
            1,
            $valid
        );
        $lineup_direction = sanitize_key(ll_tools_vocab_lesson_category_settings_bounded_scalar(
            $request['ll_vocab_lesson_category_lineup_direction'] ?? 'auto',
            8,
            $valid
        ));
        $replace_marker = ll_tools_vocab_lesson_category_settings_bounded_scalar(
            $request['ll_vocab_lesson_category_lineup_replace'] ?? '0',
            1,
            $valid
        );
        if (
            !$valid
            || $submitted_marker !== '1'
            || !in_array($lineup_direction, ['auto', 'ltr', 'rtl'], true)
            || !in_array($replace_marker, ['0', '1'], true)
        ) {
            return ll_tools_vocab_lesson_category_settings_error(
                'settings_request',
                __('Invalid request.', 'll-tools-text-domain'),
                400
            );
        }
        $lineup_replace = $replace_marker === '1';
        if ($lineup_replace) {
            $lineup_word_ids = ll_tools_vocab_lesson_category_settings_bounded_scalar(
                $request['ll_vocab_lesson_category_lineup_word_ids'] ?? '',
                10000,
                $valid
            );
            if (!$valid) {
                return ll_tools_vocab_lesson_category_settings_error(
                    'lineup',
                    __('Unable to validate the Line-Up sequence.', 'll-tools-text-domain'),
                    400
                );
            }
        }
    }

    return [
        'category_visibility_present' => $category_visibility_present,
        'category_visibility' => $category_visibility,
        'prompt_present' => $prompt_present,
        'question_limit' => $question_limit,
        'activity_settings' => $activity_settings,
        'prompt_type' => $prompt_type,
        'option_present' => $option_present,
        'option_type' => $option_type,
        'grid_visibility' => $grid_visibility,
        'enabled_games' => $enabled_games,
        'recording_types' => $recording_types,
        'lineup_submitted' => $lineup_submitted,
        'lineup_direction' => $lineup_direction,
        'lineup_replace' => $lineup_replace,
        'lineup_word_ids' => $lineup_word_ids,
    ];
}

function ll_tools_save_vocab_lesson_category_settings_from_request(array $request) {
    global $wpdb;

    $action_valid = true;
    $action = sanitize_key(ll_tools_vocab_lesson_category_settings_bounded_scalar(
        $request['ll_vocab_lesson_category_settings_action'] ?? '',
        16,
        $action_valid
    ));
    if (!$action_valid || !in_array($action, ['save', 'delete'], true)) {
        return ll_tools_vocab_lesson_category_settings_error(
            'action',
            __('Invalid request.', 'll-tools-text-domain'),
            400
        );
    }

    $revision_required = !empty($request['_ll_vocab_lesson_category_settings_require_revision']);
    $revision_present = array_key_exists('ll_vocab_lesson_category_settings_revision', $request);
    $client_id_present = array_key_exists('ll_vocab_lesson_category_settings_client_id', $request);
    $sequence_present = array_key_exists('ll_vocab_lesson_category_settings_sequence', $request);
    $submitted_revision = 0;
    $submitted_client_id = '';
    $submitted_sequence = 0;
    if ($revision_present) {
        $revision_value = $request['ll_vocab_lesson_category_settings_revision'];
        if (is_array($revision_value) || is_object($revision_value)) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_request',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409
            );
        }
        $raw_revision = trim((string) $revision_value);
        if ($raw_revision === '' || !preg_match('/^\d+$/D', $raw_revision) || strlen($raw_revision) > 10) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_request',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409
            );
        }
        $submitted_revision = (int) $raw_revision;
        if ($submitted_revision > 2147483646) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_request',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409
            );
        }
    }
    if ($client_id_present) {
        $client_id_value = $request['ll_vocab_lesson_category_settings_client_id'];
        if (is_array($client_id_value) || is_object($client_id_value) || strlen((string) $client_id_value) > 36) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_request',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409
            );
        }
        $submitted_client_id = ll_tools_normalize_vocab_lesson_category_settings_client_id(
            wp_unslash((string) $client_id_value)
        );
        if ($submitted_client_id === '') {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_request',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409
            );
        }
    }
    if ($sequence_present) {
        $sequence_value = $request['ll_vocab_lesson_category_settings_sequence'];
        if (is_array($sequence_value) || is_object($sequence_value)) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_request',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409
            );
        }
        $raw_sequence = trim((string) $sequence_value);
        if ($raw_sequence === '' || !preg_match('/^\d+$/D', $raw_sequence) || strlen($raw_sequence) > 10) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_request',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409
            );
        }
        $submitted_sequence = (int) $raw_sequence;
        if ($submitted_sequence <= 0 || $submitted_sequence > 2147483646) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_request',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409
            );
        }
    }

    $fence_present = $revision_present || $client_id_present || $sequence_present;
    if (
        $action === 'save'
        && (($revision_required || $fence_present) && (!$revision_present || !$client_id_present || !$sequence_present))
    ) {
        return ll_tools_vocab_lesson_category_settings_error(
            'revision_request',
            __('Unable to save category settings right now.', 'll-tools-text-domain'),
            409
        );
    }

    $lesson_id_valid = true;
    $lesson_id = ll_tools_vocab_lesson_category_settings_positive_id(
        $request['ll_vocab_lesson_category_settings_lesson_id'] ?? '',
        $lesson_id_valid
    );
    $wordset_id_valid = true;
    $submitted_wordset_id = ll_tools_vocab_lesson_category_settings_positive_id(
        $request['ll_vocab_lesson_category_settings_wordset_id'] ?? '',
        $wordset_id_valid
    );
    $category_id_valid = true;
    $submitted_category_id = ll_tools_vocab_lesson_category_settings_positive_id(
        $request['ll_vocab_lesson_category_settings_category_id'] ?? '',
        $category_id_valid
    );
    if (!$lesson_id_valid || !$wordset_id_valid || !$category_id_valid) {
        return ll_tools_vocab_lesson_category_settings_error(
            'request',
            __('Invalid request.', 'll-tools-text-domain'),
            400
        );
    }
    $nonce_valid = true;
    $nonce = ll_tools_vocab_lesson_category_settings_bounded_scalar(
        $request['ll_vocab_lesson_category_settings_nonce'] ?? '',
        128,
        $nonce_valid
    );
    if (!$nonce_valid) {
        return ll_tools_vocab_lesson_category_settings_error(
            'nonce',
            __('Your session expired. Please try again.', 'll-tools-text-domain'),
            403
        );
    }

    $lesson = get_post($lesson_id);
    if (!$lesson instanceof WP_Post || $lesson->post_type !== 'll_vocab_lesson') {
        return ll_tools_vocab_lesson_category_settings_error(
            'lesson',
            __('Lesson not found.', 'll-tools-text-domain'),
            404
        );
    }

    $wordset_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    if ($submitted_wordset_id !== $wordset_id || $submitted_category_id !== $category_id || $wordset_id <= 0 || $category_id <= 0) {
        return ll_tools_vocab_lesson_category_settings_error(
            'wordset',
            __('This lesson no longer matches that word set category.', 'll-tools-text-domain'),
            400
        );
    }

    if ($nonce === '' || !wp_verify_nonce($nonce, 'll_vocab_lesson_category_settings_' . $lesson_id)) {
        return ll_tools_vocab_lesson_category_settings_error(
            'nonce',
            __('Your session expired. Please try again.', 'll-tools-text-domain'),
            403
        );
    }

    if (!ll_tools_user_can_manage_vocab_lesson_category_settings($category_id, $wordset_id)) {
        return ll_tools_vocab_lesson_category_settings_error(
            'permission',
            __('You do not have permission to update this category.', 'll-tools-text-domain'),
            403
        );
    }

    $category = get_term($category_id, 'word-category');
    if (!($category instanceof WP_Term) || is_wp_error($category)) {
        return ll_tools_vocab_lesson_category_settings_error(
            'category',
            __('Category not found.', 'll-tools-text-domain'),
            404
        );
    }

    $owner_source_complete = true;
    $owner_wordset_id = function_exists('ll_tools_get_category_wordset_owner_id')
        ? (int) ll_tools_get_category_wordset_owner_id($category, $owner_source_complete)
        : 0;
    if (!$owner_source_complete) {
        return ll_tools_vocab_lesson_category_settings_error(
            'owner_source',
            __('Unable to save category settings right now.', 'll-tools-text-domain'),
            503,
            ['retryable' => true]
        );
    }
    if ($owner_wordset_id > 0 && $owner_wordset_id !== $wordset_id) {
        return ll_tools_vocab_lesson_category_settings_error(
            'wordset',
            __('This lesson no longer matches that word set category.', 'll-tools-text-domain'),
            400
        );
    }

    if ($action === 'delete') {
        if (!function_exists('ll_tools_wordset_page_run_category_delete_batch')) {
            return ll_tools_vocab_lesson_category_settings_error(
                'delete',
                __('Unable to delete this category right now.', 'll-tools-text-domain'),
                500
            );
        }

        $delete_result = ll_tools_wordset_page_run_category_delete_batch($category_id, $wordset_id, 'delete_blocked');
        if (is_wp_error($delete_result)) {
            if (
                $delete_result->get_error_code() === 'category_delete_busy'
                && function_exists('ll_tools_wordset_page_build_category_delete_action_result')
            ) {
                $delete_job = ll_tools_wordset_page_get_category_delete_job($category_id, $wordset_id);
                if (empty($delete_job)) {
                    return ll_tools_vocab_lesson_category_settings_error(
                        'category_delete_busy',
                        $delete_result->get_error_message(),
                        409
                    );
                }
                $action_result = ll_tools_wordset_page_build_category_delete_action_result(
                    $category_id,
                    $wordset_id,
                    $delete_job,
                    $delete_result->get_error_message()
                );
                $action_result['lesson_id'] = $lesson_id;
                return $action_result;
            }
            return ll_tools_vocab_lesson_category_settings_error(
                ll_tools_get_vocab_lesson_category_settings_error_code($delete_result),
                $delete_result->get_error_message(),
                in_array($delete_result->get_error_code(), ['delete_blocked', 'category_delete_busy'], true) ? 409 : 400
            );
        }

        $action_result = ll_tools_wordset_page_build_category_delete_action_result($category_id, $wordset_id, $delete_result);
        $action_result['lesson_id'] = $lesson_id;
        return $action_result;
    }

    $validated_settings_request = ll_tools_validate_vocab_lesson_category_settings_request_shape($request);
    if (is_wp_error($validated_settings_request)) {
        return $validated_settings_request;
    }
    if (
        !empty($validated_settings_request['category_visibility_present'])
        && (!function_exists('ll_tools_current_user_can_manage_category_privacy')
            || !ll_tools_current_user_can_manage_category_privacy())
    ) {
        return ll_tools_vocab_lesson_category_settings_error(
            'permission',
            __('You do not have permission to update this category.', 'll-tools-text-domain'),
            403
        );
    }

    $lineup_update = null;
    if (!empty($validated_settings_request['lineup_submitted'])) {
        $lineup_update = [
            'direction' => (string) $validated_settings_request['lineup_direction'],
            'replace' => !empty($validated_settings_request['lineup_replace']),
            'word_ids' => null,
        ];

        if ($lineup_update['replace']) {
            $raw_lineup_sequence = (string) $validated_settings_request['lineup_word_ids'];
            $validated_word_ids = function_exists('ll_tools_validate_category_lineup_candidate_ids')
                ? ll_tools_validate_category_lineup_candidate_ids(
                    $category,
                    $raw_lineup_sequence,
                    ll_tools_category_lineup_replace_limit()
                )
                : new WP_Error('lineup_validation', __('Unable to validate the Line-Up sequence.', 'll-tools-text-domain'));
            if (is_wp_error($validated_word_ids)) {
                return ll_tools_vocab_lesson_category_settings_error(
                    'lineup',
                    $validated_word_ids->get_error_message(),
                    400
                );
            }
            $lineup_update['word_ids'] = array_values(array_map('intval', $validated_word_ids));
        }
    }

    $settings_lock = ll_tools_acquire_vocab_lesson_category_settings_lock($category_id);
    if (is_wp_error($settings_lock)) {
        return $settings_lock;
    }
    if ($settings_lock === '') {
        return ll_tools_vocab_lesson_category_settings_error(
            'busy',
            __('Unable to save category settings right now.', 'll-tools-text-domain'),
            409
        );
    }

    $settings_transaction_active = false;
    $settings_transaction = null;
    try {
        wp_cache_delete($category_id, 'term_meta');
        wp_cache_delete($lesson_id, 'post_meta');

        $wpdb->last_error = '';
        $locked_lesson_wordset_id = (int) get_post_meta(
            $lesson_id,
            LL_TOOLS_VOCAB_LESSON_WORDSET_META,
            true
        );
        $locked_lesson_wordset_complete = $wpdb->last_error === '';
        $wpdb->last_error = '';
        $locked_lesson_category_id = (int) get_post_meta(
            $lesson_id,
            LL_TOOLS_VOCAB_LESSON_CATEGORY_META,
            true
        );
        $locked_lesson_category_complete = $wpdb->last_error === '';
        if (!$locked_lesson_wordset_complete || !$locked_lesson_category_complete) {
            return ll_tools_vocab_lesson_category_settings_error(
                'lesson_source',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        if (
            $locked_lesson_wordset_id !== $wordset_id
            || $locked_lesson_category_id !== $category_id
        ) {
            return ll_tools_vocab_lesson_category_settings_error(
                'wordset',
                __('This lesson no longer matches that word set category.', 'll-tools-text-domain'),
                409
            );
        }

        $category_exists = ll_tools_require_vocab_lesson_category_exists_after_lock($category_id);
        if (is_wp_error($category_exists)) {
            return $category_exists;
        }

        $locked_owner_source_complete = true;
        $locked_owner_wordset_id = function_exists('ll_tools_get_category_wordset_owner_id')
            ? (int) ll_tools_get_category_wordset_owner_id($category_id, $locked_owner_source_complete)
            : 0;
        if (!$locked_owner_source_complete) {
            return ll_tools_vocab_lesson_category_settings_error(
                'owner_source',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        if ($locked_owner_wordset_id > 0 && $locked_owner_wordset_id !== $wordset_id) {
            return ll_tools_vocab_lesson_category_settings_error(
                'wordset',
                __('This lesson no longer matches that word set category.', 'll-tools-text-domain'),
                409
            );
        }

        $privacy_update = null;
        if (!empty($validated_settings_request['category_visibility_present'])) {
            $privacy_update = ll_tools_prepare_category_visibility_update(
                $category_id,
                (string) $validated_settings_request['category_visibility']
            );
            if (is_wp_error($privacy_update)) {
                return $privacy_update;
            }
        }

        $current_revision_state = ll_tools_read_vocab_lesson_category_settings_revision_state($category_id);
        if (is_wp_error($current_revision_state)) {
            return $current_revision_state;
        }
        $current_revision = (int) $current_revision_state['revision'];
        $same_client = $submitted_client_id !== ''
            && hash_equals((string) $current_revision_state['client_id'], $submitted_client_id);
        if ($revision_present && $submitted_revision !== $current_revision) {
            $same_client_predecessor = $same_client
                && (int) $current_revision_state['sequence'] > 0
                && (int) $current_revision_state['sequence'] < $submitted_sequence;
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_conflict',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409,
                [
                    'current_revision' => $current_revision,
                    'same_client_predecessor' => $same_client_predecessor ? 1 : 0,
                ]
            );
        }
        if (
            $revision_present
            && $same_client
            && (int) $current_revision_state['sequence'] > 0
            && $submitted_sequence <= (int) $current_revision_state['sequence']
        ) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_conflict',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                409,
                [
                    'current_revision' => $current_revision,
                    'same_client_predecessor' => 0,
                ]
            );
        }

        $quiz_config_complete = true;
        $existing_quiz_config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($category, $quiz_config_complete)
            : [
                'prompt_type' => 'audio',
                'option_type' => 'image',
                'use_titles' => false,
            ];
        if (!$quiz_config_complete) {
            return ll_tools_vocab_lesson_category_settings_error(
                'quiz_config_source',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }

        $wpdb->last_error = '';
        $available_recording_type_terms = get_terms([
            'taxonomy' => 'recording_type',
            'hide_empty' => false,
        ]);
        if (is_wp_error($available_recording_type_terms) || $wpdb->last_error !== '') {
            return ll_tools_vocab_lesson_category_settings_error(
                'recording_types_source',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }

        $allowed_recording_types = [];
        foreach ($available_recording_type_terms as $recording_type_term) {
            if (!($recording_type_term instanceof WP_Term)) {
                continue;
            }
            $allowed_recording_types[sanitize_key((string) $recording_type_term->slug)] = true;
        }

        $use_titles = !empty($existing_quiz_config['use_titles']);
        $prompt_type = !empty($validated_settings_request['prompt_present'])
            ? ll_tools_normalize_quiz_prompt_type((string) $validated_settings_request['prompt_type'], $use_titles)
            : (string) ($existing_quiz_config['prompt_type'] ?? 'audio');
        $option_type = !empty($validated_settings_request['option_present'])
            ? ll_tools_normalize_quiz_option_type(
                (string) $validated_settings_request['option_type'],
                $use_titles,
                $prompt_type
            )
            : (string) ($existing_quiz_config['option_type'] ?? 'image');
        $keep_word_titles = function_exists('ll_tools_should_keep_word_titles_for_audio_meta')
            ? ll_tools_should_keep_word_titles_for_audio_meta($prompt_type, $option_type, $use_titles)
            : $option_type === 'text_title';
        $lesson_grid_text_visibility = (string) $validated_settings_request['grid_visibility'];
        $enabled_games = ll_tools_normalize_category_enabled_games(
            (array) $validated_settings_request['enabled_games']
        );
        $selected_recording_types = [];
        foreach ((array) $validated_settings_request['recording_types'] as $raw_recording_type) {
            $recording_type = sanitize_key((string) $raw_recording_type);
            if ($recording_type === '' || empty($allowed_recording_types[$recording_type])) {
                continue;
            }
            $selected_recording_types[$recording_type] = $recording_type;
        }
        $desired_recording_types = empty($selected_recording_types)
            ? [LL_TOOLS_DESIRED_RECORDING_TYPES_DISABLED]
            : array_values($selected_recording_types);

        if ($current_revision >= 2147483646) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_write',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        if (!ll_tools_vocab_lesson_category_settings_termmeta_is_transactional()) {
            return ll_tools_vocab_lesson_category_settings_error(
                'transaction_storage',
                __('Category settings cannot be saved until the term metadata table supports transactions.', 'll-tools-text-domain'),
                503,
                ['retryable' => false]
            );
        }

        $activity_settings_changed = false;
        if (is_array($validated_settings_request['activity_settings'])) {
            $current_activity_settings = ll_tools_read_vocab_lesson_activity_settings($lesson_id);
            if (is_wp_error($current_activity_settings)) {
                return $current_activity_settings;
            }
            // The editor submits every activity control with category-only edits.
            // An unchanged effective value needs no postmeta write or transaction.
            $activity_settings_changed = $validated_settings_request['activity_settings'] !== $current_activity_settings;
        }
        if ($activity_settings_changed && !ll_tools_vocab_lesson_activity_settings_storage_is_transactional()) {
            return ll_tools_vocab_lesson_category_settings_error('transaction_storage', __('Lesson activities cannot be saved until the post metadata table supports transactions.', 'll-tools-text-domain'), 503, ['retryable' => false]);
        }

        $settings_transaction = function_exists('ll_tools_strict_term_insert_begin_transaction')
            ? ll_tools_strict_term_insert_begin_transaction()
            : null;
        if (!is_array($settings_transaction)) {
            return ll_tools_vocab_lesson_category_settings_error(
                'transaction_start',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        $settings_transaction_active = true;

        $settings_write_failed = !ll_tools_write_verified_vocab_lesson_category_setting_meta(
            $category_id,
            'll_quiz_prompt_type',
            $prompt_type
        ) || !ll_tools_write_verified_vocab_lesson_category_setting_meta(
            $category_id,
            'll_quiz_option_type',
            $option_type
        ) || !ll_tools_write_verified_vocab_lesson_category_setting_meta(
            $category_id,
            'use_word_titles_for_audio',
            '1',
            !$keep_word_titles
        ) || !ll_tools_write_verified_vocab_lesson_category_setting_meta(
            $category_id,
            'll_lesson_grid_text_visibility_override',
            $lesson_grid_text_visibility,
            !in_array($lesson_grid_text_visibility, ['show', 'hide'], true)
        ) || !ll_tools_write_verified_vocab_lesson_category_setting_meta(
            $category_id,
            LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY,
            $enabled_games
        ) || !ll_tools_write_verified_vocab_lesson_category_setting_meta(
            $category_id,
            'll_desired_recording_types',
            $desired_recording_types
        );

        if (!$settings_write_failed && $validated_settings_request['question_limit'] !== null) {
            $settings_write_failed = !ll_tools_write_verified_vocab_lesson_category_setting_meta(
                $category_id, 'll_quiz_question_limit', (string) $validated_settings_request['question_limit']
            );
        }

        if (!$settings_write_failed && $activity_settings_changed) {
            $settings_write_failed = !ll_tools_write_verified_vocab_lesson_activity_settings($lesson_id, $validated_settings_request['activity_settings']);
        }

        if (!$settings_write_failed && is_array($privacy_update)) {
            $settings_write_failed = !ll_tools_write_verified_vocab_lesson_category_setting_meta(
                $category_id,
                (string) $privacy_update['key'],
                (string) $privacy_update['value'],
                !empty($privacy_update['delete'])
            );
        }

        if (!$settings_write_failed && is_array($lineup_update)) {
            $settings_write_failed = !ll_tools_write_verified_vocab_lesson_category_setting_meta(
                $category_id,
                LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY,
                (string) ($lineup_update['direction'] ?? 'auto')
            );
            if (!$settings_write_failed && !empty($lineup_update['replace'])) {
                $lineup_word_ids = array_values(array_map('intval', (array) ($lineup_update['word_ids'] ?? [])));
                $settings_write_failed = !ll_tools_write_verified_vocab_lesson_category_setting_meta(
                    $category_id,
                    LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY,
                    $lineup_word_ids,
                    empty($lineup_word_ids)
                );
            }
        }
        if ($settings_write_failed) {
            return ll_tools_vocab_lesson_category_settings_error(
                'settings_write',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }

        $next_revision = $current_revision + 1;
        if (!ll_tools_write_vocab_lesson_category_settings_revision_state(
            $category_id,
            $next_revision,
            $submitted_client_id,
            $submitted_sequence
        )) {
            return ll_tools_vocab_lesson_category_settings_error(
                'revision_write',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }

        if (!ll_tools_strict_term_insert_commit_transaction($settings_transaction)) {
            return ll_tools_vocab_lesson_category_settings_error(
                'transaction_commit',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        $settings_transaction_active = false;
        try {
            wp_cache_delete($category_id, 'term_meta');
            wp_cache_delete($lesson_id, 'post_meta');
        } catch (Throwable $throwable) {
            // The transaction is already committed; cache work is best effort.
        }

        if (is_array($privacy_update)) {
            // Privacy metadata hooks may have purged before the transaction
            // committed. The finalizer purges local and edge caches again.
            ll_tools_invalidate_wordset_page_lesson_cache();
        }

    try {
        if (function_exists('ll_tools_wordset_page_touch_category')) {
            ll_tools_wordset_page_touch_category($category_id);
        } else {
            clean_term_cache($category_id, 'word-category');
            if (function_exists('ll_tools_bump_single_category_cache_version')) {
                ll_tools_bump_single_category_cache_version($category_id);
            }
            if (function_exists('ll_tools_handle_category_sync')) {
                ll_tools_handle_category_sync($category_id);
            }
            if (function_exists('ll_tools_sync_vocab_lessons_for_category')) {
                ll_tools_sync_vocab_lessons_for_category($category_id);
            }
        }
    } catch (Throwable $throwable) {
        // The durable settings write succeeded; later requests can refresh caches.
    }

    return [
        'lesson_id' => $lesson_id,
        'wordset_id' => $wordset_id,
        'category_id' => $category_id,
        'revision' => $next_revision,
        'question_limit' => ll_tools_get_quiz_question_limit($category_id),
        'activity_settings' => ll_tools_get_vocab_lesson_activity_settings($lesson_id),
        'available_modes' => ll_tools_get_vocab_lesson_available_modes($lesson_id),
        'embedded_mode' => ll_tools_get_vocab_lesson_embedded_mode($lesson_id),
        'embedded_url' => ll_tools_get_vocab_lesson_activity_embed_url($lesson_id, ll_tools_get_vocab_lesson_embedded_mode($lesson_id)),
        'message' => __('Changes saved.', 'll-tools-text-domain'),
    ];
    } finally {
        if ($settings_transaction_active) {
            try {
                if (is_array($settings_transaction) && function_exists('ll_tools_strict_term_insert_rollback_transaction')) {
                    ll_tools_strict_term_insert_rollback_transaction($settings_transaction);
                } else {
                    $wpdb->query('ROLLBACK');
                }
            } catch (Throwable $throwable) {
                // Closing the database connection is handled by the helper.
            }
            try {
                wp_cache_delete($category_id, 'term_meta');
                wp_cache_delete($lesson_id, 'post_meta');
            } catch (Throwable $throwable) {
                // SQL rollback is independent of cache eviction.
            }
        }
        ll_tools_release_vocab_lesson_category_settings_lock($settings_lock);
    }
}

function ll_tools_handle_vocab_lesson_category_settings_submit(): void {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        return;
    }

    if (!is_singular('ll_vocab_lesson')) {
        return;
    }

    $action_valid = true;
    $action = sanitize_key(ll_tools_vocab_lesson_category_settings_bounded_scalar(
        $_POST['ll_vocab_lesson_category_settings_action'] ?? '',
        16,
        $action_valid
    ));
    if (!$action_valid) {
        return;
    }
    if (!in_array($action, ['save', 'delete'], true)) {
        return;
    }

    $lesson_id_valid = true;
    $lesson_id = ll_tools_vocab_lesson_category_settings_positive_id(
        $_POST['ll_vocab_lesson_category_settings_lesson_id'] ?? '',
        $lesson_id_valid
    );
    if (!$lesson_id_valid) {
        $lesson_id = 0;
    }
    $base_redirect = $lesson_id > 0 ? get_permalink($lesson_id) : '';
    if (!is_string($base_redirect) || $base_redirect === '') {
        $base_redirect = home_url('/');
    }
    $base_redirect = remove_query_arg([
        'll_vocab_lesson_category_settings',
        'll_vocab_lesson_category_settings_error',
        'll_vocab_lesson_category_settings_message',
    ], $base_redirect);

    $redirect = static function (array $args) use ($base_redirect): void {
        wp_safe_redirect(add_query_arg($args, $base_redirect));
        exit;
    };

    $request = $_POST;
    if ($action === 'save') {
        $request['_ll_vocab_lesson_category_settings_require_revision'] = '1';
    }
    $result = ll_tools_save_vocab_lesson_category_settings_from_request($request);
    if (is_wp_error($result)) {
        if ($action === 'delete' && $lesson_id > 0 && get_post($lesson_id) === null) {
            $wordset_id_valid = true;
            $wordset_id = ll_tools_vocab_lesson_category_settings_positive_id(
                $_POST['ll_vocab_lesson_category_settings_wordset_id'] ?? '',
                $wordset_id_valid
            );
            if (!$wordset_id_valid) {
                $wordset_id = 0;
            }
            wp_safe_redirect(ll_tools_get_vocab_lesson_category_delete_error_redirect_url(
                $wordset_id,
                $base_redirect,
                ll_tools_get_vocab_lesson_category_settings_error_code($result),
                $result->get_error_message()
            ));
            exit;
        }
        $redirect([
            'll_vocab_lesson_category_settings' => 'error',
            'll_vocab_lesson_category_settings_error' => ll_tools_get_vocab_lesson_category_settings_error_code($result),
        ]);
    }

    if (in_array((string) ($result['result'] ?? ''), ['deleted', 'deleting'], true)) {
        wp_safe_redirect(ll_tools_get_vocab_lesson_category_delete_redirect_url(
            (int) ($result['wordset_id'] ?? 0),
            $base_redirect,
            (string) ($result['result'] ?? 'deleted')
        ));
        exit;
    }

    wp_safe_redirect(ll_tools_get_vocab_lesson_category_settings_success_redirect_url(
        (int) ($result['wordset_id'] ?? 0),
        (int) ($result['category_id'] ?? 0),
        $base_redirect
    ));
    exit;
}
add_action('template_redirect', 'll_tools_handle_vocab_lesson_category_settings_submit', 6);

function ll_tools_save_vocab_lesson_category_settings_ajax_handler(): void {
    $request = $_POST;
    $request['_ll_vocab_lesson_category_settings_require_revision'] = '1';
    $result = ll_tools_save_vocab_lesson_category_settings_from_request($request);
    if (is_wp_error($result)) {
        $data = $result->get_error_data();
        $status = is_array($data) ? (int) ($data['status'] ?? 400) : 400;
        $response = [
            'message' => $result->get_error_message(),
            'error' => ll_tools_get_vocab_lesson_category_settings_error_code($result),
        ];
        if (is_array($data) && isset($data['current_revision'])) {
            $response['current_revision'] = max(0, (int) $data['current_revision']);
        }
        if (is_array($data) && isset($data['same_client_predecessor'])) {
            $response['same_client_predecessor'] = !empty($data['same_client_predecessor']);
        }
        if (is_array($data) && array_key_exists('retryable', $data)) {
            $response['retryable'] = !empty($data['retryable']);
        }
        $action_valid = true;
        $action = sanitize_key(ll_tools_vocab_lesson_category_settings_bounded_scalar(
            $_POST['ll_vocab_lesson_category_settings_action'] ?? '',
            16,
            $action_valid
        ));
        if (!$action_valid) {
            $action = '';
        }
        $lesson_id_valid = true;
        $lesson_id = ll_tools_vocab_lesson_category_settings_positive_id(
            $_POST['ll_vocab_lesson_category_settings_lesson_id'] ?? '',
            $lesson_id_valid
        );
        if (!$lesson_id_valid) {
            $lesson_id = 0;
        }
        if ($action === 'delete' && $lesson_id > 0 && get_post($lesson_id) === null) {
            $wordset_id_valid = true;
            $wordset_id = ll_tools_vocab_lesson_category_settings_positive_id(
                $_POST['ll_vocab_lesson_category_settings_wordset_id'] ?? '',
                $wordset_id_valid
            );
            if (!$wordset_id_valid) {
                $wordset_id = 0;
            }
            $response['redirect_url'] = ll_tools_get_vocab_lesson_category_delete_error_redirect_url(
                $wordset_id,
                home_url('/'),
                (string) $response['error'],
                (string) $response['message']
            );
        }
        wp_send_json_error($response, $status > 0 ? $status : 400);
    }

    $wordset_id = (int) ($result['wordset_id'] ?? 0);
    $category_id = (int) ($result['category_id'] ?? 0);
    $lesson_id = (int) ($result['lesson_id'] ?? 0);
    $fallback_url = $lesson_id > 0 ? get_permalink($lesson_id) : '';
    if (!is_string($fallback_url)) {
        $fallback_url = '';
    }
    $delete_result_status = (string) ($result['result'] ?? '');
    $redirect_url = in_array($delete_result_status, ['deleted', 'deleting'], true)
        ? ll_tools_get_vocab_lesson_category_delete_redirect_url($wordset_id, $fallback_url, $delete_result_status)
        : ll_tools_get_vocab_lesson_category_settings_success_redirect_url($wordset_id, $category_id, $fallback_url);

    wp_send_json_success([
        'message' => (string) ($result['message'] ?? __('Changes saved.', 'll-tools-text-domain')),
        'lesson_id' => $lesson_id,
        'wordset_id' => $wordset_id,
        'category_id' => $category_id,
        'revision' => max(0, (int) ($result['revision'] ?? 0)),
        'result' => (string) ($result['result'] ?? 'saved'),
        'games_url' => in_array($delete_result_status, ['deleted', 'deleting'], true)
            ? '' : ll_tools_get_vocab_lesson_games_url($lesson_id),
        'redirect_url' => $redirect_url,
    ]);
}
add_action('wp_ajax_ll_tools_save_vocab_lesson_category_settings', 'll_tools_save_vocab_lesson_category_settings_ajax_handler');

function ll_tools_is_vocab_lesson_image_print_request(): bool {
    $flag = isset($_GET['ll_print_images'])
        ? wp_unslash((string) $_GET['ll_print_images'])
        : '';

    return ($flag === '1');
}

function ll_tools_is_vocab_lesson_print_request(): bool {
    $flag = isset($_GET['ll_print'])
        ? wp_unslash((string) $_GET['ll_print'])
        : '';

    return ($flag === '1') || ll_tools_is_vocab_lesson_image_print_request();
}

function ll_tools_get_vocab_lesson_print_default_settings(): array {
    return [
        'show_text' => false,
        'show_translations' => false,
        'auto_print' => false,
    ];
}

function ll_tools_get_vocab_lesson_print_request_settings(): array {
    $settings = ll_tools_get_vocab_lesson_print_default_settings();
    $settings['show_text'] = isset($_GET['ll_print_text'])
        && wp_unslash((string) $_GET['ll_print_text']) === '1';
    $settings['show_translations'] = isset($_GET['ll_print_translations'])
        && wp_unslash((string) $_GET['ll_print_translations']) === '1';
    $settings['auto_print'] = isset($_GET['ll_auto_print'])
        && wp_unslash((string) $_GET['ll_auto_print']) === '1';

    if (ll_tools_is_vocab_lesson_image_print_request() && !isset($_GET['ll_auto_print'])) {
        $settings['auto_print'] = true;
    }

    return $settings;
}

function ll_tools_get_vocab_lesson_print_url(int $lesson_id, array $args = []): string {
    $lesson_id = (int) $lesson_id;
    if ($lesson_id <= 0) {
        return '';
    }

    $lesson = get_post($lesson_id);
    if (!$lesson instanceof WP_Post || $lesson->post_type !== 'll_vocab_lesson') {
        return '';
    }

    $url = get_permalink($lesson_id);
    if (!is_string($url) || $url === '') {
        return '';
    }

    $settings = array_merge(ll_tools_get_vocab_lesson_print_default_settings(), $args);
    $query_args = [
        'll_print' => '1',
    ];

    if (!empty($settings['show_text'])) {
        $query_args['ll_print_text'] = '1';
    }
    if (!empty($settings['show_translations'])) {
        $query_args['ll_print_translations'] = '1';
    }
    if (!empty($settings['auto_print'])) {
        $query_args['ll_auto_print'] = '1';
    }

    return add_query_arg($query_args, $url);
}

function ll_tools_get_vocab_lesson_image_print_url(int $lesson_id): string {
    $url = ll_tools_get_vocab_lesson_print_url($lesson_id, [
        'auto_print' => true,
    ]);
    if ($url === '') {
        return '';
    }

    return add_query_arg('ll_print_images', '1', $url);
}

function ll_tools_vocab_lesson_synchronous_print_word_limit(int $wordset_id = 0, int $category_id = 0): int {
    $limit = (int) apply_filters(
        'll_tools_vocab_lesson_synchronous_print_word_limit',
        200,
        max(0, $wordset_id),
        max(0, $category_id)
    );

    return max(1, min(500, $limit));
}

function ll_tools_vocab_lesson_print_category_id($category): int {
    if ($category instanceof WP_Term) {
        return (int) $category->term_id;
    }

    return is_scalar($category) ? max(0, (int) $category) : 0;
}

function ll_tools_vocab_lesson_print_candidate_count_capped(int $wordset_id, int $category_id, int $limit): int {
    static $request_cache = [];

    $wordset_id = max(0, $wordset_id);
    $category_id = max(0, $category_id);
    $limit = max(1, min(500, $limit));
    if ($wordset_id <= 0 || $category_id <= 0) {
        return 0;
    }

    $cache_key = $wordset_id . ':' . $category_id . ':' . $limit;
    if (isset($request_cache[$cache_key])) {
        return (int) $request_cache[$cache_key];
    }

    $query = new WP_Query([
        'post_type' => 'words',
        'post_status' => 'publish',
        'posts_per_page' => $limit + 1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'orderby' => 'ID',
        'order' => 'ASC',
        'cache_results' => false,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'tax_query' => [
            'relation' => 'AND',
            [
                'taxonomy' => 'word-category',
                'field' => 'term_id',
                'terms' => [$category_id],
                'include_children' => false,
            ],
            [
                'taxonomy' => 'wordset',
                'field' => 'term_id',
                'terms' => [$wordset_id],
            ],
        ],
    ]);

    $request_cache[$cache_key] = min($limit + 1, count((array) $query->posts));

    return (int) $request_cache[$cache_key];
}

function ll_tools_vocab_lesson_print_view_limit_exceeded(int $wordset_id, $category): bool {
    $category_id = ll_tools_vocab_lesson_print_category_id($category);
    if ($wordset_id <= 0 || $category_id <= 0) {
        return false;
    }

    if (function_exists('ll_tools_resolve_vocab_lesson_category_for_wordset')) {
        $resolved_category = ll_tools_resolve_vocab_lesson_category_for_wordset($category_id, $wordset_id);
        if ($resolved_category instanceof WP_Term && !is_wp_error($resolved_category)) {
            $category_id = (int) $resolved_category->term_id;
        }
    }

    $limit = ll_tools_vocab_lesson_synchronous_print_word_limit($wordset_id, $category_id);

    return ll_tools_vocab_lesson_print_candidate_count_capped($wordset_id, $category_id, $limit) > $limit;
}

function ll_tools_vocab_lesson_print_view_is_available(int $wordset_id, $category = null): bool {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return false;
    }

    if (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_id)) {
        return false;
    }

    if ($category !== null && function_exists('ll_tools_user_can_view_category')) {
        if (!ll_tools_user_can_view_category($category)) {
            return false;
        }
    }

    if ($category !== null && ll_tools_vocab_lesson_print_view_limit_exceeded($wordset_id, $category)) {
        return false;
    }

    return true;
}

function ll_tools_current_user_can_access_vocab_lesson_image_prints(): bool {
    if (!is_user_logged_in()) {
        return false;
    }

    if (current_user_can('manage_options') || current_user_can('edit_others_posts')) {
        return true;
    }

    $user = wp_get_current_user();
    if (!($user instanceof WP_User) || !$user->exists()) {
        return false;
    }

    return in_array('ll_tools_editor', (array) $user->roles, true);
}

function ll_tools_user_can_print_vocab_lesson_images(): bool {
    $allowed = ll_tools_current_user_can_access_vocab_lesson_image_prints();

    if (is_singular('ll_vocab_lesson')) {
        $lesson_id = (int) get_queried_object_id();
        if ($lesson_id > 0) {
            $wordset_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
            $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
            $allowed = $allowed && ll_tools_vocab_lesson_print_view_is_available($wordset_id, $category_id);
        }
    }

    return (bool) apply_filters('ll_tools_user_can_print_vocab_lesson_images', $allowed);
}

function ll_tools_verify_vocab_lesson_image_print_request(int $lesson_id): bool {
    $lesson_id = (int) $lesson_id;
    if ($lesson_id <= 0 || !ll_tools_is_vocab_lesson_print_request()) {
        return false;
    }

    $wordset_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);

    return ll_tools_vocab_lesson_print_view_is_available($wordset_id, $category_id);
}

function ll_tools_get_vocab_lesson_print_posts(int $wordset_id, int $category_id): array {
    $wordset_id = (int) $wordset_id;
    $category_id = (int) $category_id;
    if ($wordset_id <= 0 || $category_id <= 0) {
        return [];
    }

    $category = ll_tools_resolve_vocab_lesson_category_for_wordset($category_id, $wordset_id);
    $wordset = get_term($wordset_id, 'wordset');
    if (!($category instanceof WP_Term) || is_wp_error($category) || !($wordset instanceof WP_Term) || is_wp_error($wordset)) {
        return [];
    }
    $category_id = (int) $category->term_id;
    if (!ll_tools_vocab_lesson_print_view_is_available($wordset_id, $category)) {
        return [];
    }
    $print_word_limit = ll_tools_vocab_lesson_synchronous_print_word_limit($wordset_id, $category_id);

    $query = new WP_Query([
        'post_type'      => 'words',
        'post_status'    => 'publish',
        'posts_per_page' => $print_word_limit,
        'no_found_rows'  => true,
        'orderby'        => 'date',
        'order'          => 'ASC',
        'tax_query'      => [
            'relation' => 'AND',
            [
                'taxonomy' => 'word-category',
                'field'    => 'term_id',
                'terms'    => [$category_id],
                'include_children' => false,
            ],
            [
                'taxonomy' => 'wordset',
                'field'    => 'term_id',
                'terms'    => [$wordset_id],
            ],
        ],
    ]);

    $posts = (array) $query->posts;
    if (function_exists('ll_tools_word_grid_filter_posts_to_deepest_category')) {
        $posts = ll_tools_word_grid_filter_posts_to_deepest_category($posts, $category_id);
    }

    if (!empty($posts) && function_exists('ll_tools_filter_specific_wrong_answer_only_word_ids')) {
        $visible_word_ids = ll_tools_filter_specific_wrong_answer_only_word_ids(array_map(static function ($post_obj): int {
            return isset($post_obj->ID) ? (int) $post_obj->ID : 0;
        }, $posts));
        $visible_lookup = array_fill_keys($visible_word_ids, true);
        if (count($visible_lookup) !== count($posts)) {
            $posts = array_values(array_filter($posts, static function ($post_obj) use ($visible_lookup): bool {
                $post_id = isset($post_obj->ID) ? (int) $post_obj->ID : 0;
                return $post_id > 0 && isset($visible_lookup[$post_id]);
            }));
        }
    }
    if (!empty($posts) && function_exists('ll_tools_filter_word_ids_with_effective_images')) {
        $visible_word_ids = ll_tools_filter_word_ids_with_effective_images(array_map(static function ($post_obj): int {
            return isset($post_obj->ID) ? (int) $post_obj->ID : 0;
        }, $posts), true);
        $visible_lookup = array_fill_keys($visible_word_ids, true);
        if (count($visible_lookup) !== count($posts)) {
            $posts = array_values(array_filter($posts, static function ($post_obj) use ($visible_lookup): bool {
                $post_id = isset($post_obj->ID) ? (int) $post_obj->ID : 0;
                return $post_id > 0 && isset($visible_lookup[$post_id]);
            }));
        }
    }

    $lesson_id = is_singular('ll_vocab_lesson') ? (int) get_queried_object_id() : 0;
    $allowed_word_ids = array_values(array_filter(array_map(static function ($post_obj): int {
        return isset($post_obj->ID) ? (int) $post_obj->ID : 0;
    }, $posts), static function (int $word_id): bool {
        return $word_id > 0;
    }));
    $manual_word_order = $lesson_id > 0
        ? ll_tools_get_vocab_lesson_manual_word_order($lesson_id, $allowed_word_ids)
        : [];
    $manual_order_applied = !empty($manual_word_order);
    if ($manual_order_applied) {
        $posts = ll_tools_reorder_posts_by_word_id_order($posts, $manual_word_order);
    }

    if (
        !$manual_order_applied
        && function_exists('ll_tools_get_word_option_maps')
        && function_exists('ll_tools_word_grid_reorder_by_option_groups')
    ) {
        $maps = ll_tools_get_word_option_maps($wordset_id, $category_id);
        $groups = isset($maps['groups']) && is_array($maps['groups']) ? $maps['groups'] : [];
        if (!empty($groups)) {
            $posts = ll_tools_word_grid_reorder_by_option_groups($posts, $groups);
        }
    }

    $word_ids = array_values(array_filter(array_map(static function ($post_obj): int {
        return isset($post_obj->ID) ? (int) $post_obj->ID : 0;
    }, $posts), static function ($word_id): bool {
        return $word_id > 0;
    }));
    if (!empty($word_ids)) {
        update_meta_cache('post', $word_ids);
    }

    $display_values_cache = [];
    if (!$manual_order_applied && function_exists('ll_tools_word_grid_group_same_name_or_image')) {
        $posts = ll_tools_word_grid_group_same_name_or_image($posts, $display_values_cache);
    }

    $sort_visible_titles = true;
    if (function_exists('ll_tools_should_hide_lesson_grid_text')) {
        $sort_visible_titles = !ll_tools_should_hide_lesson_grid_text($category, $wordset_id);
    }
    if (
        !$manual_order_applied
        && $sort_visible_titles
        && function_exists('ll_tools_word_grid_sort_posts_by_display_title')
    ) {
        $posts = ll_tools_word_grid_sort_posts_by_display_title($posts, $display_values_cache);
    }

    return array_values(array_filter($posts, static function ($post_obj): bool {
        return $post_obj instanceof WP_Post && !empty($post_obj->ID);
    }));
}

function ll_tools_get_vocab_lesson_print_items(int $wordset_id, int $category_id): array {
    $posts = ll_tools_get_vocab_lesson_print_posts($wordset_id, $category_id);
    if (empty($posts)) {
        return [];
    }

    $items = [];
    $display_values_cache = [];
    foreach ($posts as $post_obj) {
        $word_id = isset($post_obj->ID) ? (int) $post_obj->ID : 0;
        if ($word_id <= 0) {
            continue;
        }

        $image_data = function_exists('ll_tools_get_effective_word_image_data_for_word')
            ? ll_tools_get_effective_word_image_data_for_word($word_id, 'large', true)
            : [
                'attachment_id' => (int) get_post_thumbnail_id($word_id),
                'alt' => '',
            ];
        $attachment_id = (int) ($image_data['attachment_id'] ?? 0);
        if ($attachment_id <= 0) {
            continue;
        }

        if (!isset($display_values_cache[$word_id]) && function_exists('ll_tools_word_grid_resolve_display_text')) {
            $display_values_cache[$word_id] = ll_tools_word_grid_resolve_display_text($word_id);
        }

        $display_values = isset($display_values_cache[$word_id]) && is_array($display_values_cache[$word_id])
            ? $display_values_cache[$word_id]
            : [];
        $word_text = trim((string) ($display_values['word_text'] ?? ''));
        $translation_text = trim((string) ($display_values['translation_text'] ?? ''));

        $label = $word_text;
        if ($label === '') {
            $label = $translation_text;
        }
        if ($label === '') {
            $label = trim((string) get_the_title($word_id));
        }
        if ($label === '') {
            continue;
        }

        $alt = trim((string) ($image_data['alt'] ?? ''));
        if ($alt === '') {
            $alt = $label;
        }

        $items[] = [
            'word_id'          => $word_id,
            'attachment_id'    => $attachment_id,
            'label'            => $label,
            'alt'              => $alt,
            'word_text'        => ($word_text !== '') ? $word_text : $label,
            'translation_text' => $translation_text,
        ];
    }

    return array_values($items);
}

function ll_tools_vocab_lesson_grid_public_cache_ttl(): int {
    $default_ttl = function_exists('ll_tools_public_static_cache_ttl')
        ? ll_tools_public_static_cache_ttl()
        : HOUR_IN_SECONDS;
    $ttl = (int) apply_filters('ll_tools_vocab_lesson_grid_public_cache_ttl', $default_ttl);

    return max(MINUTE_IN_SECONDS, $ttl);
}

function ll_tools_vocab_lesson_grid_public_cache_enabled(): bool {
    if (is_user_logged_in()) {
        return false;
    }
    if (is_admin() && !(function_exists('wp_doing_ajax') && wp_doing_ajax())) {
        return false;
    }

    return (bool) apply_filters('ll_tools_vocab_lesson_grid_public_cache_enabled', true);
}

function ll_tools_vocab_lesson_grid_public_cache_key(int $lesson_id, int $wordset_id, int $category_id): string {
    $category_epoch = function_exists('ll_tools_get_category_cache_epoch')
        ? max(1, (int) ll_tools_get_category_cache_epoch())
        : 1;
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $quiz_content_epoch = function_exists('ll_tools_get_quiz_content_cache_epoch')
        ? ll_tools_get_quiz_content_cache_epoch($wordset_id > 0 ? [$wordset_id] : [])
        : (string) $category_epoch;
    $manual_order_hash = '';
    if ($lesson_id > 0 && function_exists('ll_tools_get_vocab_lesson_manual_word_order')) {
        $manual_order_hash = md5((string) wp_json_encode(ll_tools_get_vocab_lesson_manual_word_order($lesson_id)));
    }

    $payload = [
        'schema' => 6,
        'plugin_version' => defined('LL_TOOLS_VERSION') ? (string) LL_TOOLS_VERSION : '',
        'locale' => function_exists('determine_locale') ? (string) determine_locale() : (function_exists('get_locale') ? (string) get_locale() : ''),
        'lesson_id' => max(0, $lesson_id),
        'wordset_id' => max(0, $wordset_id),
        'category_id' => max(0, $category_id),
        'manual_order_hash' => $manual_order_hash,
        'category_epoch' => $category_epoch,
        'wordset_epoch' => $wordset_epoch,
        'quiz_content_epoch' => $quiz_content_epoch,
    ];

    return 'll_vl_grid_' . md5((string) wp_json_encode($payload));
}

function ll_tools_vocab_lesson_grid_public_cache_get(int $lesson_id, int $wordset_id, int $category_id) {
    if (!ll_tools_vocab_lesson_grid_public_cache_enabled()) {
        return null;
    }

    return ll_tools_vocab_lesson_grid_public_cache_get_by_key(
        ll_tools_vocab_lesson_grid_public_cache_key($lesson_id, $wordset_id, $category_id)
    );
}

function ll_tools_vocab_lesson_grid_public_cache_get_by_key(string $key) {
    $cached = wp_cache_get($key, 'll_tools_vocab_lesson');
    if ($cached === false) {
        $cached = get_transient($key);
    }

    return is_string($cached) ? $cached : null;
}

function ll_tools_vocab_lesson_grid_public_cache_set(int $lesson_id, int $wordset_id, int $category_id, string $html): void {
    if (!ll_tools_vocab_lesson_grid_public_cache_enabled()) {
        return;
    }

    ll_tools_vocab_lesson_grid_public_cache_set_by_key(
        ll_tools_vocab_lesson_grid_public_cache_key($lesson_id, $wordset_id, $category_id),
        $html
    );
}

function ll_tools_vocab_lesson_grid_public_cache_set_by_key(string $key, string $html): void {
    $ttl = ll_tools_vocab_lesson_grid_public_cache_ttl();
    wp_cache_set($key, $html, 'll_tools_vocab_lesson', $ttl);
    set_transient($key, $html, $ttl);
}

function ll_tools_vocab_lesson_grid_public_cache_lock_option(string $cache_key): string {
    $names = ll_tools_public_ajax_client_lease_option_names('ll_tools_vocab_grid_lock_', $cache_key, 1);
    return $names['value'];
}

function ll_tools_vocab_lesson_grid_public_cache_build_lock_ttl(): int {
    $ttl = (int) apply_filters('ll_tools_vocab_lesson_grid_public_cache_build_lock_ttl', 20);
    return max(5, min(120, $ttl));
}

function ll_tools_vocab_lesson_grid_public_cache_acquire_build_lock(string $cache_key): bool {
    $lease = ll_tools_public_ajax_acquire_client_lease(
        'll_tools_vocab_grid_lock_',
        $cache_key,
        1,
        ll_tools_vocab_lesson_grid_public_cache_build_lock_ttl()
    );
    if (!empty($lease['acquired']) && !empty($lease['option_name'])) {
        $GLOBALS['ll_tools_vocab_lesson_grid_public_cache_leases'][$cache_key] = $lease;
    }

    return !empty($lease['acquired']);
}

function ll_tools_vocab_lesson_grid_public_cache_release_build_lock(string $cache_key): void {
    $lease = $GLOBALS['ll_tools_vocab_lesson_grid_public_cache_leases'][$cache_key] ?? null;
    unset($GLOBALS['ll_tools_vocab_lesson_grid_public_cache_leases'][$cache_key]);
    if (is_array($lease)) {
        ll_tools_public_ajax_release_client_lease($lease);
    }
}

function ll_tools_vocab_lesson_grid_public_cache_wait_for_key(string $cache_key, int $wait_ms = 1000) {
    $cached = ll_tools_vocab_lesson_grid_public_cache_get_by_key($cache_key);
    if (is_string($cached)) {
        return $cached;
    }
    if ($wait_ms <= 0) {
        return null;
    }

    $deadline = microtime(true) + (max(0, $wait_ms) / 1000);

    while (microtime(true) < $deadline) {
        usleep(100000);
        $cached = ll_tools_vocab_lesson_grid_public_cache_get_by_key($cache_key);
        if (is_string($cached)) {
            return $cached;
        }
    }

    return null;
}

function ll_tools_vocab_lesson_grid_public_cache_miss_throttle_config(): array {
    $config = [
        'window' => apply_filters('ll_tools_vocab_lesson_grid_public_cache_miss_window', 5 * MINUTE_IN_SECONDS),
        'lesson_limit' => apply_filters('ll_tools_vocab_lesson_grid_public_cache_miss_lesson_limit', 60),
        'ip_limit' => apply_filters('ll_tools_vocab_lesson_grid_public_cache_miss_ip_limit', 180),
    ];

    return [
        'window' => max(MINUTE_IN_SECONDS, (int) ($config['window'] ?? (5 * MINUTE_IN_SECONDS))),
        'lesson_limit' => max(0, (int) ($config['lesson_limit'] ?? 60)),
        // Keep one shared cross-lesson budget in consistent work units. A full
        // small-grid render costs ten units; a bounded scan/page costs one.
        // Explicit limits retain their historical one-request/one-unit policy.
        'ip_limit' => max(0, (int) ($config['ip_limit'] ?? 180)) * (has_filter('ll_tools_vocab_lesson_grid_public_cache_miss_ip_limit') ? 1 : 10),
        'ip_cost' => has_filter('ll_tools_vocab_lesson_grid_public_cache_miss_ip_limit') ? 1 : 10,
    ];
}

function ll_tools_vocab_lesson_grid_public_cache_miss_counter_prefix(string $scope): string {
    return 'll_tools_vocab_grid_miss_' . sanitize_key($scope) . '_';
}

function ll_tools_vocab_lesson_grid_public_cache_miss_throttle_key(string $scope, string $identifier): string {
    $config = ll_tools_vocab_lesson_grid_public_cache_miss_throttle_config();
    $names = ll_tools_public_ajax_counter_option_names(
        ll_tools_vocab_lesson_grid_public_cache_miss_counter_prefix($scope),
        $identifier,
        (int) ($config['window'] ?? (5 * MINUTE_IN_SECONDS))
    );
    return substr($names['value'], strlen('_transient_'));
}

function ll_tools_vocab_lesson_grid_client_ip(): string {
    if (function_exists('ll_tools_wordset_page_get_client_ip')) {
        return ll_tools_wordset_page_get_client_ip();
    }

    $ip = isset($_SERVER['REMOTE_ADDR']) ? trim((string) wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function ll_tools_vocab_lesson_grid_public_cache_miss_limited(int $lesson_id): bool {
    if (!ll_tools_vocab_lesson_grid_public_cache_enabled()) {
        return false;
    }

    $config = ll_tools_vocab_lesson_grid_public_cache_miss_throttle_config();
    $checks = [
        [
            'scope' => 'lesson',
            'identifier' => (string) max(0, $lesson_id),
            'limit' => (int) ($config['lesson_limit'] ?? 0),
        ],
        [
            'scope' => 'ip',
            'identifier' => ll_tools_vocab_lesson_grid_client_ip(),
            'limit' => (int) ($config['ip_limit'] ?? 0),
            'cost' => (int) ($config['ip_cost'] ?? 1),
        ],
    ];

    foreach ($checks as $check) {
        $identifier = (string) ($check['identifier'] ?? '');
        $limit = (int) ($check['limit'] ?? 0);
        if ($identifier === '' || $identifier === '0' || $limit <= 0) {
            continue;
        }

        $status = ll_tools_public_ajax_counter_status(
            ll_tools_vocab_lesson_grid_public_cache_miss_counter_prefix((string) $check['scope']),
            $identifier,
            $limit,
            (int) ($config['window'] ?? (5 * MINUTE_IN_SECONDS)),
            (int) ($check['cost'] ?? 1)
        );
        if (empty($status['allowed'])) {
            return true;
        }
    }

    return false;
}

function ll_tools_vocab_lesson_grid_public_cache_reserve_miss(int $lesson_id, ?array $config = null): array {
    if (!ll_tools_vocab_lesson_grid_public_cache_enabled()) {
        return ['allowed' => true, 'retry_after' => 0];
    }

    $config = $config ?? ll_tools_vocab_lesson_grid_public_cache_miss_throttle_config();
    $window = (int) ($config['window'] ?? (5 * MINUTE_IN_SECONDS));
    $targets = [
        [
            'scope' => 'lesson',
            'identifier' => (string) max(0, $lesson_id),
            'limit' => (int) ($config['lesson_limit'] ?? 0),
        ],
        [
            'scope' => 'ip',
            'identifier' => ll_tools_vocab_lesson_grid_client_ip(),
            'limit' => (int) ($config['ip_limit'] ?? 0),
            'cost' => (int) ($config['ip_cost'] ?? 1),
        ],
    ];
    $reservations = [];
    foreach ($targets as $target) {
        $identifier = (string) ($target['identifier'] ?? '');
        $limit = (int) ($target['limit'] ?? 0);
        if ($identifier === '' || $identifier === '0' || $limit <= 0) {
            continue;
        }

        $reservation = ll_tools_public_ajax_reserve_counter(
            ll_tools_vocab_lesson_grid_public_cache_miss_counter_prefix((string) $target['scope']),
            $identifier,
            $limit,
            $window,
            (int) ($target['cost'] ?? 1)
        );
        if (empty($reservation['allowed'])) {
            foreach ($reservations as $previous_reservation) {
                ll_tools_public_ajax_refund_counter($previous_reservation);
            }
            return [
                'allowed' => false,
                'scope' => (string) $target['scope'],
                'retry_after' => max(1, (int) ($reservation['retry_after'] ?? $window)),
            ];
        }
        if (!empty($reservation['reserved'])) {
            $reservations[] = $reservation;
        }
    }

    return ['allowed' => true, 'retry_after' => 0];
}

function ll_tools_vocab_lesson_grid_public_cache_record_miss(int $lesson_id): void {
    if (!ll_tools_vocab_lesson_grid_public_cache_enabled()) {
        return;
    }

    ll_tools_vocab_lesson_grid_public_cache_reserve_miss($lesson_id);
}

function ll_tools_vocab_lesson_grid_public_cache_send_header(string $status): void {
    if (!headers_sent()) {
        header('X-LL-Vocab-Lesson-Grid-Cache: ' . strtoupper($status));
    }
}

/**
 * Return an existing grid or build a small standard lesson in the first response.
 * A zero expected count allows only a cache hit, e.g. for prompt card lessons.
 * Cold guest builds share the AJAX miss budget and lease, without waiting on a busy owner.
 */
function ll_tools_vocab_lesson_grid_initial_html(
    int $lesson_id,
    int $wordset_id,
    int $category_id,
    array $context,
    int $expected_count
): string {
    if (!empty($context['access_denied']) || ll_tools_is_young_child_profile()
        || !ll_tools_vocab_lesson_activity_context_is_accessible($lesson_id, $category_id, $wordset_id)) {
        return '';
    }

    $public = ll_tools_vocab_lesson_grid_public_cache_enabled();
    $cache_key = $public ? ll_tools_vocab_lesson_grid_public_cache_key($lesson_id, $wordset_id, $category_id) : '';
    if ($public) {
        $cached = ll_tools_vocab_lesson_grid_public_cache_get_by_key($cache_key);
        if (is_string($cached) && trim($cached) !== '') {
            return $cached;
        }
    }

    $limit = max(0, min(20, (int) apply_filters(
        'll_tools_vocab_lesson_inline_grid_limit', 20, $lesson_id, $wordset_id, $category_id
    )));
    $lesson = get_post($lesson_id);
    if ($expected_count <= 0 || $expected_count > $limit || (!$public && !is_user_logged_in())
        || !$lesson instanceof WP_Post || $lesson->post_status !== 'publish' || $lesson->post_password !== ''
        || (int) ($context['wordset_id'] ?? 0) !== $wordset_id
        || (int) ($context['category_term']->term_id ?? 0) !== $category_id) {
        return '';
    }

    if ($public && !ll_tools_vocab_lesson_grid_public_cache_acquire_build_lock($cache_key)) {
        return '';
    }
    try {
        if ($public && empty(ll_tools_vocab_lesson_grid_public_cache_reserve_miss($lesson_id)['allowed'])) {
            return '';
        }
        $context['defer_edit_panels'] = !empty($context['can_edit_words']);
        $html = ll_tools_word_grid_render_for_context($context, $visibility_complete, $limit);
        if (!$visibility_complete || !str_contains($html, 'data-ll-word-grid')) {
            return '';
        }
        if ($public) {
            ll_tools_vocab_lesson_grid_public_cache_set_by_key($cache_key, $html);
        }
        return $html;
    } finally {
        if ($public) {
            ll_tools_vocab_lesson_grid_public_cache_release_build_lock($cache_key);
        }
    }
}

function ll_tools_vocab_lesson_grid_paged_threshold(
    int $lesson_id = 0,
    int $wordset_id = 0,
    int $category_id = 0
): int {
    $threshold = (int) apply_filters(
        'll_tools_vocab_lesson_grid_paged_threshold',
        48,
        max(0, $lesson_id),
        max(0, $wordset_id),
        max(0, $category_id)
    );

    return max(12, min(500, $threshold));
}

function ll_tools_vocab_lesson_grid_page_size(
    int $lesson_id = 0,
    int $wordset_id = 0,
    int $category_id = 0
): int {
    $page_size = (int) apply_filters(
        'll_tools_vocab_lesson_grid_page_size',
        24,
        max(0, $lesson_id),
        max(0, $wordset_id),
        max(0, $category_id)
    );

    return max(6, min(48, $page_size));
}

function ll_tools_vocab_lesson_grid_scan_batch_size(
    int $lesson_id = 0,
    int $wordset_id = 0,
    int $category_id = 0
): int {
    $batch_size = (int) apply_filters(
        'll_tools_vocab_lesson_grid_scan_batch_size',
        128,
        max(0, $lesson_id),
        max(0, $wordset_id),
        max(0, $category_id)
    );

    return max(24, min(256, $batch_size));
}

function ll_tools_vocab_lesson_grid_materialized_word_limit(
    int $lesson_id = 0,
    int $wordset_id = 0,
    int $category_id = 0
): int {
    $limit = (int) apply_filters(
        'll_tools_vocab_lesson_grid_materialized_word_limit',
        5000,
        max(0, $lesson_id),
        max(0, $wordset_id),
        max(0, $category_id)
    );

    return max(500, min(20000, $limit));
}

function ll_tools_vocab_lesson_grid_should_use_paged_loading(
    int $lesson_id,
    int $wordset_id,
    $category,
    int $expected_count = 0,
    ?bool $has_prompt_cards = null
): bool {
    $lesson_id = max(0, $lesson_id);
    $wordset_id = max(0, $wordset_id);
    $category_id = ($category instanceof WP_Term && !is_wp_error($category))
        ? (int) $category->term_id
        : max(0, (int) $category);
    if ($lesson_id <= 0 || $wordset_id <= 0 || $category_id <= 0) {
        return false;
    }

    if ($has_prompt_cards === null && function_exists('ll_tools_get_vocab_lesson_prompt_card_summary')) {
        $summary = ll_tools_get_vocab_lesson_prompt_card_summary($wordset_id, $category, 1);
        $has_prompt_cards = !empty($summary['has_cards']);
    }
    if ($has_prompt_cards) {
        return false;
    }

    if ($expected_count <= 0 && function_exists('ll_tools_get_vocab_lesson_category_word_count_targeted')) {
        $count_complete = true;
        $expected_count = ll_tools_get_vocab_lesson_category_word_count_targeted(
            $category,
            $wordset_id,
            $count_complete
        );
        if (!$count_complete) {
            return false;
        }
    }

    $should_page = $expected_count > ll_tools_vocab_lesson_grid_paged_threshold(
        $lesson_id,
        $wordset_id,
        $category_id
    );

    return (bool) apply_filters(
        'll_tools_vocab_lesson_grid_should_use_paged_loading',
        $should_page,
        $lesson_id,
        $wordset_id,
        $category_id,
        max(0, $expected_count)
    );
}

function ll_tools_vocab_lesson_grid_order_cache_key(
    int $lesson_id,
    int $wordset_id,
    int $category_id,
    string $viewer_scope = 'public'
): string {
    $viewer_scope = trim($viewer_scope);
    if ($viewer_scope === '') {
        $viewer_scope = 'public';
    }

    return 'll_vl_grid_order_' . md5(
        'schema-3|' . $viewer_scope . '|' . ll_tools_vocab_lesson_grid_public_cache_key($lesson_id, $wordset_id, $category_id)
    );
}

function ll_tools_vocab_lesson_grid_order_state_get(string $cache_key): ?array {
    $state = wp_cache_get($cache_key, 'll_tools_vocab_lesson');
    if ($state === false) {
        $state = get_transient($cache_key);
    }

    return is_array($state) ? $state : null;
}

function ll_tools_vocab_lesson_grid_order_state_set(string $cache_key, array $state): bool {
    $ttl = ll_tools_vocab_lesson_grid_public_cache_ttl();
    // The transient is the cross-request checkpoint; a request-local/object
    // cache success cannot disguise a failed durable write.
    $stored = set_transient($cache_key, $state, $ttl);
    if (!$stored && get_transient($cache_key) !== $state) {
        wp_cache_delete($cache_key, 'll_tools_vocab_lesson');
        return false;
    }
    wp_cache_set($cache_key, $state, 'll_tools_vocab_lesson', $ttl);
    return true;
}

function ll_tools_vocab_lesson_grid_order_lock_option(string $cache_key): string {
    $names = ll_tools_public_ajax_client_lease_option_names('ll_tools_vocab_order_lock_', $cache_key, 1);
    return $names['value'];
}

function ll_tools_vocab_lesson_grid_acquire_order_lock(string $cache_key) {
    $ttl = max(5, min(120, (int) apply_filters('ll_tools_vocab_lesson_grid_order_lock_ttl', 60)));
    $lease = ll_tools_public_ajax_acquire_client_lease(
        'll_tools_vocab_order_lock_',
        $cache_key,
        1,
        $ttl
    );
    if (empty($lease['acquired']) || empty($lease['lease_value'])) {
        return false;
    }

    $token = (string) $lease['lease_value'];
    $GLOBALS['ll_tools_vocab_lesson_grid_order_leases'][$cache_key][$token] = $lease;
    return $token;
}

function ll_tools_vocab_lesson_grid_release_order_lock(string $cache_key, string $token): void {
    if ($token === '') {
        return;
    }

    $lease = $GLOBALS['ll_tools_vocab_lesson_grid_order_leases'][$cache_key][$token] ?? null;
    unset($GLOBALS['ll_tools_vocab_lesson_grid_order_leases'][$cache_key][$token]);
    if (empty($GLOBALS['ll_tools_vocab_lesson_grid_order_leases'][$cache_key])) {
        unset($GLOBALS['ll_tools_vocab_lesson_grid_order_leases'][$cache_key]);
    }
    if (is_array($lease)) {
        ll_tools_public_ajax_release_client_lease($lease);
    }
}

function ll_tools_vocab_lesson_grid_candidate_rows(
    int $wordset_id,
    int $category_id,
    int $after_word_id,
    int $limit,
    bool $include_drafts = false
) {
    global $wpdb;

    $wpdb->last_error = '';
    $wordset = get_term($wordset_id, 'wordset');
    if ($wpdb->last_error !== '') {
        return new WP_Error('taxonomy_source_failed', __('Unable to load this lesson right now.', 'll-tools-text-domain'));
    }

    $wpdb->last_error = '';
    $category = get_term($category_id, 'word-category');
    if ($wpdb->last_error !== '') {
        return new WP_Error('taxonomy_source_failed', __('Unable to load this lesson right now.', 'll-tools-text-domain'));
    }
    if (
        !($wordset instanceof WP_Term)
        || is_wp_error($wordset)
        || !($category instanceof WP_Term)
        || is_wp_error($category)
    ) {
        return new WP_Error('missing_terms', __('Lesson terms are missing.', 'll-tools-text-domain'));
    }

    $category_ids = [$category_id];
    $hierarchy_source_failed = false;
    $capture_hierarchy_source_failure = static function ($terms, $taxonomies, $args) use (&$hierarchy_source_failed, $wpdb) {
        $requested_taxonomies = array_values(array_map('strval', (array) $taxonomies));
        if (
            in_array('word-category', $requested_taxonomies, true)
            && (string) ($args['fields'] ?? '') === 'id=>parent'
            && $wpdb->last_error !== ''
        ) {
            // _get_term_hierarchy() writes its derived option after get_terms()
            // returns. That successful write clears wpdb::last_error, so retain
            // the source failure before Core can make it indistinguishable from
            // a genuinely empty hierarchy.
            $hierarchy_source_failed = true;
        }
        return $terms;
    };
    $wpdb->last_error = '';
    add_filter('get_terms', $capture_hierarchy_source_failure, PHP_INT_MIN, 3);
    try {
        $child_ids = get_term_children($category_id, 'word-category');
    } finally {
        remove_filter('get_terms', $capture_hierarchy_source_failure, PHP_INT_MIN);
    }
    if (is_wp_error($child_ids) || $hierarchy_source_failed || $wpdb->last_error !== '') {
        // Core may cache an empty hierarchy after a failed source query. Drop
        // that value so the retry performs a fresh taxonomy read.
        if ($hierarchy_source_failed || $wpdb->last_error !== '') {
            // WP_Term_Query can also cache the failed empty ID result. Advance
            // the canonical term-query generation before removing the derived
            // hierarchy option so the next request cannot reuse either layer.
            if (function_exists('wp_cache_set_terms_last_changed')) {
                wp_cache_set_terms_last_changed();
            }
            delete_option('word-category_children');
        }
        return new WP_Error('taxonomy_source_failed', __('Unable to load this lesson right now.', 'll-tools-text-domain'));
    }
    $category_ids = array_merge($category_ids, array_map('intval', (array) $child_ids));

    $category_tt_ids = [];
    foreach (array_values(array_unique($category_ids)) as $candidate_category_id) {
        $wpdb->last_error = '';
        $term = get_term((int) $candidate_category_id, 'word-category');
        if (
            $wpdb->last_error !== ''
            || !($term instanceof WP_Term)
            || is_wp_error($term)
            || (int) $term->term_taxonomy_id <= 0
        ) {
            return new WP_Error('taxonomy_source_failed', __('Unable to load this lesson right now.', 'll-tools-text-domain'));
        }
        $category_tt_ids[] = (int) $term->term_taxonomy_id;
    }
    $category_tt_ids = array_values(array_unique($category_tt_ids));
    $wordset_tt_id = (int) $wordset->term_taxonomy_id;
    if (empty($category_tt_ids) || $wordset_tt_id <= 0) {
        return new WP_Error('taxonomy_source_failed', __('Unable to load this lesson right now.', 'll-tools-text-domain'));
    }

    $category_placeholders = implode(',', array_fill(0, count($category_tt_ids), '%d'));
    $status_placeholders = $include_drafts ? '%s, %s' : '%s';
    $sql = "
        SELECT DISTINCT p.ID, p.post_title, p.post_date
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} category_rel
            ON category_rel.object_id = p.ID
           AND category_rel.term_taxonomy_id IN ({$category_placeholders})
        INNER JOIN {$wpdb->term_relationships} wordset_rel
            ON wordset_rel.object_id = p.ID
           AND wordset_rel.term_taxonomy_id = %d
        WHERE p.post_type = %s
          AND p.post_status IN ({$status_placeholders})
          AND p.ID > %d
        ORDER BY p.ID ASC
        LIMIT %d
    ";
    $params = array_merge($category_tt_ids, [$wordset_tt_id, 'words', 'publish']);
    if ($include_drafts) {
        $params[] = 'draft';
    }
    $params[] = max(0, $after_word_id);
    $params[] = max(1, $limit);

    $wpdb->last_error = '';
    $prepared_sql = $wpdb->prepare($sql, $params);
    $rows = $wpdb->get_results($prepared_sql, ARRAY_A);
    if ($wpdb->last_error !== '') {
        return new WP_Error('candidate_query_failed', __('Unable to load this lesson right now.', 'll-tools-text-domain'));
    }

    return array_values(array_filter((array) $rows, static function (array $row): bool {
        return (int) ($row['ID'] ?? 0) > 0;
    }));
}

function ll_tools_vocab_lesson_grid_context(
    int $lesson_id,
    WP_Term $wordset,
    WP_Term $category
): array {
    $GLOBALS['ll_tools_word_grid_force_lesson_context'] = true;
    try {
        return ll_tools_word_grid_resolve_context([
            'category' => (string) $category->slug,
            'wordset' => (string) $wordset->slug,
            'deepest_only' => true,
            'lesson_id' => $lesson_id,
        ]);
    } finally {
        unset($GLOBALS['ll_tools_word_grid_force_lesson_context']);
    }
}

function ll_tools_vocab_lesson_grid_filter_candidate_ids(
    array $candidate_ids,
    int $category_id,
    array $context,
    bool $show_staff_hidden_words = false,
    ?array &$presentation_hidden_reasons = null
) {
    $presentation_hidden_reasons = [];
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    if (function_exists('ll_tools_word_grid_filter_word_ids_to_deepest_category')) {
        $word_ids = ll_tools_word_grid_filter_word_ids_to_deepest_category($word_ids, $category_id);
    }
    if (!empty($word_ids) && function_exists('ll_tools_filter_specific_wrong_answer_only_word_ids')) {
        $word_ids = ll_tools_filter_specific_wrong_answer_only_word_ids($word_ids);
    }

    if (!empty($word_ids) && empty($context['is_text_based'])) {
        if (function_exists('ll_tools_get_word_effective_image_presence_map')) {
            $image_complete = true;
            $image_map = ll_tools_get_word_effective_image_presence_map($word_ids, $image_complete);
            if (!$image_complete) {
                return new WP_Error('image_filter_failed', __('Unable to load this lesson right now.', 'll-tools-text-domain'));
            }
            if ($show_staff_hidden_words) {
                foreach ($word_ids as $word_id) {
                    if (empty($image_map[$word_id]) && get_post_status($word_id) === 'publish') {
                        $presentation_hidden_reasons[$word_id] = 'missing_image';
                    }
                }
            } else {
                $word_ids = array_values(array_filter($word_ids, static function (int $word_id) use ($image_map): bool {
                    return !empty($image_map[$word_id]);
                }));
            }
        } elseif (function_exists('ll_tools_filter_word_ids_with_effective_images')) {
            $visible_word_ids = ll_tools_filter_word_ids_with_effective_images($word_ids, true);
            if ($show_staff_hidden_words) {
                $visible_lookup = array_fill_keys($visible_word_ids, true);
                foreach ($word_ids as $word_id) {
                    if (!isset($visible_lookup[$word_id]) && get_post_status($word_id) === 'publish') {
                        $presentation_hidden_reasons[$word_id] = 'missing_image';
                    }
                }
            } else {
                $word_ids = $visible_word_ids;
            }
        }
    }

    if (!empty($word_ids) && !empty($context['category_quiz_requires_audio'])) {
        if (function_exists('ll_tools_get_word_audio_presence_map')) {
            $audio_complete = true;
            $audio_map = ll_tools_get_word_audio_presence_map($word_ids, $audio_complete);
            if (!$audio_complete) {
                return new WP_Error('audio_filter_failed', __('Unable to load this lesson right now.', 'll-tools-text-domain'));
            }
            if ($show_staff_hidden_words) {
                foreach ($word_ids as $word_id) {
                    if (empty($audio_map[$word_id]) && get_post_status($word_id) === 'publish') {
                        $presentation_hidden_reasons[$word_id] = 'missing_audio';
                    }
                }
            } else {
                $word_ids = array_values(array_filter($word_ids, static function (int $word_id) use ($audio_map): bool {
                    return !empty($audio_map[$word_id]);
                }));
            }
        } elseif (function_exists('ll_tools_word_has_published_audio')) {
            if ($show_staff_hidden_words) {
                foreach ($word_ids as $word_id) {
                    if (!ll_tools_word_has_published_audio($word_id) && get_post_status($word_id) === 'publish') {
                        $presentation_hidden_reasons[$word_id] = 'missing_audio';
                    }
                }
            } else {
                $word_ids = array_values(array_filter($word_ids, static function (int $word_id): bool {
                    return ll_tools_word_has_published_audio($word_id);
                }));
            }
        }
    }

    return array_values($word_ids);
}

function ll_tools_vocab_lesson_grid_finalize_order_state(
    array $state,
    int $lesson_id,
    int $wordset_id,
    int $category_id,
    array $context
): array {
    $rows = isset($state['rows']) && is_array($state['rows']) ? array_values($state['rows']) : [];
    usort($rows, static function (array $left, array $right): int {
        $date_comparison = strcmp((string) ($left['d'] ?? ''), (string) ($right['d'] ?? ''));
        if ($date_comparison !== 0) {
            return $date_comparison;
        }

        return ((int) ($left['id'] ?? 0)) <=> ((int) ($right['id'] ?? 0));
    });

    $posts = [];
    $display_values_cache = [];
    $image_id_cache = [];
    foreach ($rows as $row) {
        $word_id = (int) ($row['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }
        $posts[] = new WP_Post((object) [
            'ID' => $word_id,
            'post_title' => (string) ($row['t'] ?? ''),
            'post_date' => (string) ($row['d'] ?? ''),
        ]);
        $display_values_cache[$word_id] = [
            'word_text' => (string) ($row['w'] ?? ''),
            'translation_text' => (string) ($row['x'] ?? ''),
            'store_in_title' => !empty($row['s']),
        ];
        $image_id_cache[$word_id] = (int) ($row['i'] ?? 0);
    }

    $allowed_word_ids = array_values(array_filter(array_map(static function ($post_obj): int {
        return isset($post_obj->ID) ? (int) $post_obj->ID : 0;
    }, $posts)));
    $manual_word_order = function_exists('ll_tools_get_vocab_lesson_manual_word_order')
        ? ll_tools_get_vocab_lesson_manual_word_order($lesson_id, $allowed_word_ids)
        : [];
    $manual_order_applied = !empty($manual_word_order);
    if ($manual_order_applied && function_exists('ll_tools_reorder_posts_by_word_id_order')) {
        $posts = ll_tools_reorder_posts_by_word_id_order($posts, $manual_word_order);
    }

    if (
        !$manual_order_applied
        && function_exists('ll_tools_get_word_option_maps')
        && function_exists('ll_tools_word_grid_reorder_by_option_groups')
    ) {
        $maps = ll_tools_get_word_option_maps($wordset_id, $category_id);
        $groups = isset($maps['groups']) && is_array($maps['groups']) ? $maps['groups'] : [];
        if (!empty($groups)) {
            $posts = ll_tools_word_grid_reorder_by_option_groups($posts, $groups);
        }
    }
    if (!$manual_order_applied && function_exists('ll_tools_word_grid_group_same_name_or_image')) {
        $posts = ll_tools_word_grid_group_same_name_or_image($posts, $display_values_cache, $image_id_cache);
    }
    if (
        !$manual_order_applied
        && function_exists('ll_tools_word_grid_should_sort_visible_titles')
        && ll_tools_word_grid_should_sort_visible_titles($context)
        && function_exists('ll_tools_word_grid_sort_posts_by_display_title')
    ) {
        $posts = ll_tools_word_grid_sort_posts_by_display_title($posts, $display_values_cache);
    }
    $presentation_hidden_lookup = [];
    foreach ($rows as $row) {
        $word_id = (int) ($row['id'] ?? 0);
        if ($word_id > 0 && !empty($row['h'])) {
            $presentation_hidden_lookup[$word_id] = true;
        }
    }
    if (!empty($presentation_hidden_lookup) && function_exists('ll_tools_word_grid_move_lookup_posts_to_end')) {
        $posts = ll_tools_word_grid_move_lookup_posts_to_end($posts, $presentation_hidden_lookup);
    }

    $ordered_word_ids = array_values(array_filter(array_map(static function ($post_obj): int {
        return isset($post_obj->ID) ? (int) $post_obj->ID : 0;
    }, $posts), static function (int $word_id): bool {
        return $word_id > 0;
    }));

    $state['complete'] = true;
    $state['rows'] = [];
    $state['ordered_ids'] = $ordered_word_ids;
    $state['total'] = count($ordered_word_ids);
    $state['completed_at'] = time();

    return $state;
}

function ll_tools_vocab_lesson_grid_advance_order_state(
    string $cache_key,
    int $lesson_id,
    WP_Term $wordset,
    WP_Term $category
) {
    $state = ll_tools_vocab_lesson_grid_order_state_get($cache_key);
    if (is_array($state) && !empty($state['complete'])) {
        return $state;
    }

    $lock_token = ll_tools_vocab_lesson_grid_acquire_order_lock($cache_key);
    if (!is_string($lock_token) || $lock_token === '') {
        return [
            'preparing' => true,
            'state' => is_array($state) ? $state : [],
        ];
    }

    try {
        $state = ll_tools_vocab_lesson_grid_order_state_get($cache_key);
        if (!is_array($state)) {
            $state = [
                'schema' => 2,
                'cursor_id' => 0,
                'scanned' => 0,
                'rows' => [],
                'ordered_ids' => [],
                'complete' => false,
                'started_at' => time(),
            ];
        }
        if (!empty($state['complete'])) {
            return $state;
        }

        $context = ll_tools_vocab_lesson_grid_context(
            $lesson_id,
            $wordset,
            $category
        );
        if (!empty($context['access_denied'])) {
            return new WP_Error('access_denied', __('Lesson not found.', 'll-tools-text-domain'));
        }
        $show_staff_hidden_words = function_exists('ll_tools_word_grid_should_show_staff_hidden_words')
            && ll_tools_word_grid_should_show_staff_hidden_words($context);

        $batch_size = ll_tools_vocab_lesson_grid_scan_batch_size(
            $lesson_id,
            (int) $wordset->term_id,
            (int) $category->term_id
        );
        $candidate_rows = ll_tools_vocab_lesson_grid_candidate_rows(
            (int) $wordset->term_id,
            (int) $category->term_id,
            max(0, (int) ($state['cursor_id'] ?? 0)),
            $batch_size,
            $show_staff_hidden_words
        );
        if (is_wp_error($candidate_rows)) {
            return $candidate_rows;
        }

        $candidate_ids = array_values(array_filter(array_map(static function (array $row): int {
            return (int) ($row['ID'] ?? 0);
        }, $candidate_rows)));
        $presentation_hidden_reasons = [];
        $visible_word_ids = ll_tools_vocab_lesson_grid_filter_candidate_ids(
            $candidate_ids,
            (int) $category->term_id,
            $context,
            $show_staff_hidden_words,
            $presentation_hidden_reasons
        );
        if (is_wp_error($visible_word_ids)) {
            return $visible_word_ids;
        }

        $row_by_id = [];
        foreach ($candidate_rows as $candidate_row) {
            $candidate_id = (int) ($candidate_row['ID'] ?? 0);
            if ($candidate_id > 0) {
                $row_by_id[$candidate_id] = $candidate_row;
            }
        }
        if (!empty($visible_word_ids)) {
            update_meta_cache('post', $visible_word_ids);
        }
        $display_values = function_exists('ll_tools_word_grid_get_category_display_text_map')
            ? ll_tools_word_grid_get_category_display_text_map($visible_word_ids, $context)
            : [];
        $needs_image_identity = !function_exists('ll_tools_word_grid_should_sort_visible_titles')
            || !ll_tools_word_grid_should_sort_visible_titles($context);
        foreach ($visible_word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0 || !isset($row_by_id[$word_id])) {
                continue;
            }
            if (!isset($display_values[$word_id]) || !is_array($display_values[$word_id])) {
                $display_values[$word_id] = function_exists('ll_tools_word_grid_resolve_display_text')
                    ? ll_tools_word_grid_resolve_display_text($word_id)
                    : [
                        'word_text' => (string) ($row_by_id[$word_id]['post_title'] ?? ''),
                        'translation_text' => '',
                        'store_in_title' => true,
                    ];
            }
            $display = $display_values[$word_id];
            $image_id = 0;
            if ($needs_image_identity) {
                $image_id = function_exists('ll_tools_get_effective_word_image_attachment_id_for_word')
                    ? (int) ll_tools_get_effective_word_image_attachment_id_for_word($word_id, true)
                    : (int) get_post_thumbnail_id($word_id);
            }
            $state['rows'][] = [
                'id' => $word_id,
                't' => (string) ($row_by_id[$word_id]['post_title'] ?? ''),
                'd' => (string) ($row_by_id[$word_id]['post_date'] ?? ''),
                'w' => (string) ($display['word_text'] ?? ''),
                'x' => (string) ($display['translation_text'] ?? ''),
                's' => !empty($display['store_in_title']),
                'i' => $image_id,
                'h' => isset($presentation_hidden_reasons[$word_id])
                    ? (string) $presentation_hidden_reasons[$word_id]
                    : '',
            ];
        }

        $state['scanned'] = max(0, (int) ($state['scanned'] ?? 0)) + count($candidate_rows);
        if (!empty($candidate_ids)) {
            $state['cursor_id'] = max($candidate_ids);
        }

        $materialized_limit = ll_tools_vocab_lesson_grid_materialized_word_limit(
            $lesson_id,
            (int) $wordset->term_id,
            (int) $category->term_id
        );
        if (count((array) ($state['rows'] ?? [])) > $materialized_limit) {
            return new WP_Error(
                'lesson_grid_limit_exceeded',
                __('Unable to load this lesson right now.', 'll-tools-text-domain')
            );
        }

        if (count($candidate_rows) < $batch_size) {
            $state = ll_tools_vocab_lesson_grid_finalize_order_state(
                $state,
                $lesson_id,
                (int) $wordset->term_id,
                (int) $category->term_id,
                $context
            );
        }
        if (!ll_tools_vocab_lesson_grid_order_state_set($cache_key, $state)) {
            return new WP_Error('checkpoint_failed', __('Unable to load this lesson right now.', 'll-tools-text-domain'), ['retry_after' => 5]);
        }

        return $state;
    } finally {
        ll_tools_vocab_lesson_grid_release_order_lock($cache_key, $lock_token);
    }
}

function ll_tools_vocab_lesson_grid_cursor(
    int $lesson_id,
    string $order_cache_key,
    int $offset
): string {
    $offset = max(0, $offset);
    $message = $lesson_id . '|' . $order_cache_key . '|' . $offset;
    $signature = hash_hmac('sha256', $message, wp_salt('nonce'));

    return $offset . '.' . $signature;
}

function ll_tools_vocab_lesson_grid_cursor_offset(
    string $cursor,
    int $lesson_id,
    string $order_cache_key
) {
    if ($cursor === '') {
        return 0;
    }
    if (strlen($cursor) > 96 || strpos($cursor, '.') === false) {
        return new WP_Error('invalid_cursor', __('Invalid request.', 'll-tools-text-domain'));
    }

    [$offset_raw, $signature] = array_pad(explode('.', $cursor, 2), 2, '');
    if (!ctype_digit($offset_raw) || strlen($signature) !== 64 || !ctype_xdigit($signature)) {
        return new WP_Error('invalid_cursor', __('Invalid request.', 'll-tools-text-domain'));
    }
    $offset = (int) $offset_raw;
    $expected = ll_tools_vocab_lesson_grid_cursor($lesson_id, $order_cache_key, $offset);
    [, $expected_signature] = explode('.', $expected, 2);
    if (!hash_equals($expected_signature, strtolower($signature))) {
        return new WP_Error('invalid_cursor', __('Invalid request.', 'll-tools-text-domain'));
    }

    return $offset;
}

function ll_tools_vocab_lesson_grid_page_cache_key(
    string $order_cache_key,
    int $offset,
    int $page_size
): string {
    return 'll_vl_grid_page_' . md5($order_cache_key . '|' . max(0, $offset) . '|' . max(1, $page_size));
}

function ll_tools_vocab_lesson_grid_page_cache_get(string $cache_key): ?array {
    $response = wp_cache_get($cache_key, 'll_tools_vocab_lesson');
    if ($response === false) {
        $response = get_transient($cache_key);
    }

    return is_array($response) ? $response : null;
}

function ll_tools_vocab_lesson_grid_page_cache_set(string $cache_key, array $response): void {
    $ttl = ll_tools_vocab_lesson_grid_public_cache_ttl();
    wp_cache_set($cache_key, $response, 'll_tools_vocab_lesson', $ttl);
    set_transient($cache_key, $response, $ttl);
}

function ll_tools_vocab_lesson_grid_paged_response(
    int $lesson_id,
    WP_Term $wordset,
    WP_Term $category,
    int $expected_count,
    string $cursor
) {
    $can_edit_words = function_exists('ll_tools_user_can_edit_vocab_words')
        && ll_tools_user_can_edit_vocab_words((int) $wordset->term_id);
    $viewer_scope = $can_edit_words
        ? 'staff:' . max(0, get_current_user_id())
        : 'public';
    $order_cache_key = ll_tools_vocab_lesson_grid_order_cache_key(
        $lesson_id,
        (int) $wordset->term_id,
        (int) $category->term_id,
        $viewer_scope
    );
    $offset = ll_tools_vocab_lesson_grid_cursor_offset($cursor, $lesson_id, $order_cache_key);
    if (is_wp_error($offset)) {
        return $offset;
    }

    $page_size = ll_tools_vocab_lesson_grid_page_size($lesson_id, (int) $wordset->term_id, (int) $category->term_id);
    $page_cache_key = ll_tools_vocab_lesson_grid_page_cache_key($order_cache_key, (int) $offset, $page_size);
    if (ll_tools_vocab_lesson_grid_public_cache_enabled()) {
        $cached_response = ll_tools_vocab_lesson_grid_page_cache_get($page_cache_key);
        if (is_array($cached_response)) {
            ll_tools_vocab_lesson_grid_public_cache_send_header('PAGE_HIT');
            return $cached_response;
        }
        // A normal large lesson must be able to finish its bounded scan/pages.
        // Scale only default budgets; an explicitly filtered limit stays exact.
        $config = ll_tools_vocab_lesson_grid_public_cache_miss_throttle_config();
        $bounded_count = min(max(0, $expected_count), ll_tools_vocab_lesson_grid_materialized_word_limit($lesson_id, (int) $wordset->term_id, (int) $category->term_id));
        $scan_size = ll_tools_vocab_lesson_grid_scan_batch_size($lesson_id, (int) $wordset->term_id, (int) $category->term_id);
        $units = (int) ceil($bounded_count / max(1, $scan_size)) + (int) ceil($bounded_count / max(1, $page_size)) + 2;
        if (!has_filter('ll_tools_vocab_lesson_grid_public_cache_miss_lesson_limit')) {
            $config['lesson_limit'] = max($config['lesson_limit'], 2 * $units);
        }
        $config['ip_cost'] = 1;
        $reservation = ll_tools_vocab_lesson_grid_public_cache_reserve_miss($lesson_id, $config);
        if (empty($reservation['allowed'])) {
            return new WP_Error('rate_limited', __('Too many lesson grid requests. Please wait a few minutes and try again.', 'll-tools-text-domain'), ['retry_after' => max(1, (int) ($reservation['retry_after'] ?? MINUTE_IN_SECONDS))]);
        }
    }

    $state = ll_tools_vocab_lesson_grid_order_state_get($order_cache_key);
    if (!is_array($state) || empty($state['complete'])) {
        $state_result = ll_tools_vocab_lesson_grid_advance_order_state(
            $order_cache_key,
            $lesson_id,
            $wordset,
            $category
        );
        if (is_wp_error($state_result)) {
            return $state_result;
        }
        if (!empty($state_result['preparing'])) {
            $state = isset($state_result['state']) && is_array($state_result['state'])
                ? $state_result['state']
                : [];
        } else {
            $state = $state_result;
        }
    }

    if (empty($state['complete'])) {
        ll_tools_vocab_lesson_grid_public_cache_send_header('PREPARING');
        return [
            'paged' => true,
            'preparing' => true,
            'html' => '',
            'has_more' => true,
            'next_cursor' => $cursor,
            'loaded' => max(0, (int) $offset),
            'total' => max(0, $expected_count),
            'scanned' => max(0, (int) ($state['scanned'] ?? 0)),
            'retry_after_ms' => 120,
        ];
    }

    $ordered_word_ids = isset($state['ordered_ids']) && is_array($state['ordered_ids'])
        ? array_values(array_filter(array_map('intval', $state['ordered_ids'])))
        : [];
    $total = count($ordered_word_ids);
    $offset = max(0, (int) $offset);
    if ($offset > $total) {
        return new WP_Error('invalid_cursor', __('Invalid request.', 'll-tools-text-domain'));
    }

    $page_word_ids = array_slice($ordered_word_ids, $offset, $page_size);
    if (empty($page_word_ids)) {
        $html = sprintf(
            '<div class="word-grid ll-word-grid ll-vocab-lesson-grid-empty" data-ll-word-grid data-ll-wordset-id="%d" data-ll-category-id="%d"></div>',
            (int) $wordset->term_id,
            (int) $category->term_id
        );
    } else {
        $GLOBALS['ll_tools_word_grid_force_lesson_context'] = true;
        $visibility_complete = true;
        try {
            $html = ll_tools_word_grid_shortcode([
                'category' => (string) $category->slug,
                'wordset' => (string) $wordset->slug,
                'deepest_only' => true,
                'lesson_id' => $lesson_id,
                'word_ids' => implode(',', $page_word_ids),
                'defer_edit_panels' => $can_edit_words ? '1' : '',
            ], null, '', $visibility_complete);
        } finally {
            unset($GLOBALS['ll_tools_word_grid_force_lesson_context']);
        }
        if (!$visibility_complete) {
            return new WP_Error('visibility_unavailable', __('Unable to load this lesson right now.', 'll-tools-text-domain'), ['retry_after' => 5]);
        }
    }

    $loaded = min($total, $offset + count($page_word_ids));
    $has_more = $loaded < $total;
    $response = [
        'paged' => true,
        'preparing' => false,
        'html' => is_string($html) ? $html : '',
        'has_more' => $has_more,
        'next_cursor' => $has_more
            ? ll_tools_vocab_lesson_grid_cursor($lesson_id, $order_cache_key, $loaded)
            : '',
        'loaded' => $loaded,
        'total' => $total,
        'scanned' => max(0, (int) ($state['scanned'] ?? 0)),
    ];
    if (ll_tools_vocab_lesson_grid_public_cache_enabled()) {
        ll_tools_vocab_lesson_grid_page_cache_set($page_cache_key, $response);
    }
    ll_tools_vocab_lesson_grid_public_cache_send_header('PAGE_MISS');

    return $response;
}

add_action('wp_ajax_ll_tools_get_vocab_lesson_grid', 'll_tools_get_vocab_lesson_grid_handler');
add_action('wp_ajax_nopriv_ll_tools_get_vocab_lesson_grid', 'll_tools_get_vocab_lesson_grid_handler');
function ll_tools_get_vocab_lesson_grid_handler() {
    if (ll_tools_is_young_child_profile()) {
        wp_send_json_error(['message' => __('Lesson not found.', 'll-tools-text-domain')], 404);
    }
    $lesson_id = isset($_POST['lesson_id'])
        ? (int) wp_unslash((string) $_POST['lesson_id'])
        : 0;
    $nonce = isset($_POST['nonce'])
        ? wp_unslash((string) $_POST['nonce'])
        : '';

    if ($lesson_id <= 0) {
        wp_send_json_error(['message' => __('Missing lesson.', 'll-tools-text-domain')], 400);
    }
    if ($nonce === '' || !wp_verify_nonce($nonce, 'll_vocab_lesson_grid_' . $lesson_id)) {
        wp_send_json_error(['message' => __('Invalid request.', 'll-tools-text-domain')], 403);
    }

    $lesson = get_post($lesson_id);
    if (!$lesson instanceof WP_Post || $lesson->post_type !== 'll_vocab_lesson' || $lesson->post_status !== 'publish') {
        wp_send_json_error(['message' => __('Lesson not found.', 'll-tools-text-domain')], 404);
    }
    if (post_password_required($lesson)) {
        // Guest nonces remain valid without the post-password cookie. Check
        // access before any shared-cache hit or paged payload can be returned.
        wp_send_json_error(['message' => __('Lesson not found.', 'll-tools-text-domain')], 404);
    }

    $wordset_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    if ($wordset_id <= 0 || $category_id <= 0) {
        wp_send_json_error(['message' => __('Lesson metadata is missing.', 'll-tools-text-domain')], 400);
    }
    if (ll_tools_vocab_lesson_is_preview_only($lesson_id) && !ll_tools_current_user_can_view_vocab_lesson_preview($lesson_id)) {
        wp_send_json_error(['message' => __('Lesson not found.', 'll-tools-text-domain')], 404);
    }
    if (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_id)) {
        wp_send_json_error(['message' => __('Lesson not found.', 'll-tools-text-domain')], 404);
    }
    if (function_exists('ll_tools_user_can_view_category') && !ll_tools_user_can_view_category($category_id)) {
        wp_send_json_error(['message' => __('Lesson not found.', 'll-tools-text-domain')], 404);
    }

    $wordset = get_term($wordset_id, 'wordset');
    $category = get_term($category_id, 'word-category');
    if (!($wordset instanceof WP_Term) || is_wp_error($wordset) || !($category instanceof WP_Term) || is_wp_error($category)) {
        wp_send_json_error(['message' => __('Lesson terms are missing.', 'll-tools-text-domain')], 400);
    }

    $prompt_card_summary = function_exists('ll_tools_get_vocab_lesson_prompt_card_summary')
        ? ll_tools_get_vocab_lesson_prompt_card_summary($wordset_id, $category, 1)
        : ['has_cards' => false];
    $count_complete = true;
    $expected_count = function_exists('ll_tools_get_vocab_lesson_category_word_count_targeted')
        ? ll_tools_get_vocab_lesson_category_word_count_targeted($category, $wordset_id, $count_complete)
        : 0;
    if (!$count_complete) {
        $retry_after = max(1, min(60, (int) apply_filters(
            'll_tools_vocab_lesson_grid_source_incomplete_retry_after',
            5,
            $lesson_id,
            $wordset_id,
            $category_id
        )));
        if (!headers_sent()) {
            header('Retry-After: ' . $retry_after);
        }
        wp_send_json_error([
            'code' => 'source_incomplete',
            'message' => __('Unable to load this lesson right now.', 'll-tools-text-domain'),
            'retryable' => true,
            'retry_after' => $retry_after,
        ], 503);
    }
    if (
        function_exists('ll_tools_user_can_edit_vocab_words')
        && ll_tools_user_can_edit_vocab_words($wordset_id)
        && function_exists('ll_tools_wordset_page_get_category_content_summary')
    ) {
        $category_content_summary = ll_tools_wordset_page_get_category_content_summary($category_id, $wordset_id);
        $expected_count = max($expected_count, max(0, (int) ($category_content_summary['total'] ?? 0)));
    }
    $uses_paged_loading = $count_complete && ll_tools_vocab_lesson_grid_should_use_paged_loading(
        $lesson_id,
        $wordset_id,
        $category,
        $expected_count,
        !empty($prompt_card_summary['has_cards'])
    );
    if ($uses_paged_loading) {
        $cursor = isset($_POST['cursor'])
            ? sanitize_text_field(wp_unslash((string) $_POST['cursor']))
            : '';
        $paged_response = ll_tools_vocab_lesson_grid_paged_response(
            $lesson_id,
            $wordset,
            $category,
            $expected_count,
            $cursor
        );
        if (is_wp_error($paged_response)) {
            $error_code = (string) $paged_response->get_error_code();
            $status = $error_code === 'invalid_cursor' ? 400 : ($error_code === 'rate_limited' ? 429 : (in_array($error_code, ['checkpoint_failed', 'visibility_unavailable'], true) ? 503 : 500));
            $error_data = $paged_response->get_error_data();
            $retry_after = is_array($error_data) ? max(0, (int) ($error_data['retry_after'] ?? 0)) : 0;
            if ($retry_after > 0 && !headers_sent()) {
                header('Retry-After: ' . $retry_after);
            }
            $response = [
                'code' => $error_code,
                'message' => $paged_response->get_error_message(),
            ];
            if ($retry_after > 0) {
                $response['retry_after'] = $retry_after;
            }
            wp_send_json_error($response, $status);
        }
        wp_send_json_success($paged_response);
    }

    $public_cache_enabled = ll_tools_vocab_lesson_grid_public_cache_enabled();
    $public_cache_key = $public_cache_enabled
        ? ll_tools_vocab_lesson_grid_public_cache_key($lesson_id, $wordset_id, $category_id)
        : '';

    $cached_html = $public_cache_enabled
        ? ll_tools_vocab_lesson_grid_public_cache_get_by_key($public_cache_key)
        : null;
    if (is_string($cached_html)) {
        ll_tools_vocab_lesson_grid_public_cache_send_header('HIT');
        wp_send_json_success([
            'html' => $cached_html,
        ]);
    }

    $cache_miss_reservation = $public_cache_enabled
        ? ll_tools_vocab_lesson_grid_public_cache_reserve_miss($lesson_id)
        : ['allowed' => true, 'retry_after' => 0];
    if (empty($cache_miss_reservation['allowed'])) {
        $retry_after = max(1, (int) ($cache_miss_reservation['retry_after'] ?? MINUTE_IN_SECONDS));
        if (!headers_sent()) {
            header('Retry-After: ' . $retry_after);
        }
        wp_send_json_error([
            'code' => 'rate_limited',
            'message' => __('Too many lesson grid requests. Please wait a few minutes and try again.', 'll-tools-text-domain'),
        ], 429);
    }

    $public_cache_lock_acquired = false;
    if ($public_cache_enabled) {
        $public_cache_lock_acquired = ll_tools_vocab_lesson_grid_public_cache_acquire_build_lock($public_cache_key);
        if (!$public_cache_lock_acquired) {
            $wait_ms = max(0, (int) apply_filters('ll_tools_vocab_lesson_grid_public_cache_build_wait_ms', 1000));
            $cached_after_wait = ll_tools_vocab_lesson_grid_public_cache_wait_for_key($public_cache_key, $wait_ms);
            if (is_string($cached_after_wait)) {
                ll_tools_vocab_lesson_grid_public_cache_send_header('WAIT_HIT');
                wp_send_json_success([
                    'html' => $cached_after_wait,
                ]);
            }

            ll_tools_vocab_lesson_grid_public_cache_send_header('LOCKED');
            wp_send_json_error([
                'code' => 'cache_warming',
                'message' => __('Lesson words are still being prepared. Please try again in a moment.', 'll-tools-text-domain'),
                'retry_after' => max(1, min(10, ll_tools_vocab_lesson_grid_public_cache_build_lock_ttl())),
            ], 409);
        }
    }

    $visibility_complete = true;
    try {
        $render_complete = true;
        $html = ll_tools_render_vocab_lesson_prompt_cards_grid(
            $wordset_id,
            $category,
            $lesson_id,
            $render_complete
        );
        if ($html === '') {
            $GLOBALS['ll_tools_word_grid_force_lesson_context'] = true;
            try {
                $html = ll_tools_word_grid_shortcode([
                    'category' => (string) $category->slug,
                    'wordset' => (string) $wordset->slug,
                    'deepest_only' => true,
                    'lesson_id' => $lesson_id,
                    'defer_edit_panels' => (
                        function_exists('ll_tools_user_can_edit_vocab_words')
                        && ll_tools_user_can_edit_vocab_words($wordset_id)
                    ) ? '1' : '',
                ], null, '', $visibility_complete);
            } finally {
                unset($GLOBALS['ll_tools_word_grid_force_lesson_context']);
            }
            $render_complete = $render_complete && $visibility_complete;
        }

        if ($public_cache_enabled && $render_complete) {
            ll_tools_vocab_lesson_grid_public_cache_set_by_key($public_cache_key, is_string($html) ? $html : '');
        }
    } finally {
        if ($public_cache_lock_acquired && $public_cache_key !== '') {
            ll_tools_vocab_lesson_grid_public_cache_release_build_lock($public_cache_key);
        }
    }

    if (!$visibility_complete) {
        if (!headers_sent()) {
            header('Retry-After: 5');
        }
        ll_tools_vocab_lesson_grid_public_cache_send_header('BYPASS');
        wp_send_json_error([
            'code' => 'visibility_unavailable',
            'message' => __('Unable to load this lesson right now.', 'll-tools-text-domain'),
            'retry_after' => 5,
        ], 503);
    }
    ll_tools_vocab_lesson_grid_public_cache_send_header(
        ($public_cache_enabled && $render_complete) ? 'MISS' : 'BYPASS'
    );
    wp_send_json_success([
        'html' => is_string($html) ? $html : '',
    ]);
}

function ll_tools_vocab_lesson_post_link($post_link, $post) {
    if (!$post || $post->post_type !== 'll_vocab_lesson') {
        return $post_link;
    }
    if (!ll_tools_vocab_lessons_enabled()) {
        return $post_link;
    }

    $wordset_id = (int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $category_id = (int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    if ($wordset_id <= 0 || $category_id <= 0) {
        return $post_link;
    }

    $wordset = get_term($wordset_id, 'wordset');
    $category = get_term($category_id, 'word-category');
    if (!$wordset || is_wp_error($wordset) || !$category || is_wp_error($category)) {
        return $post_link;
    }

    $category_slug = (string) $category->slug;
    $short_slug = ll_tools_vocab_lesson_short_category_slug($wordset->slug, $category_slug);
    if ($post->post_status === 'publish' && $short_slug !== $category_slug
        && ll_tools_vocab_lesson_reserved_wordset_view($wordset->slug, $short_slug) === ''
        && ll_tools_find_vocab_lesson_post_id($wordset->slug, $short_slug) === (int) $post->ID) {
        $category_slug = $short_slug;
    }

    $url = trailingslashit(home_url($wordset->slug . '/' . $category_slug));
    return (string) apply_filters('ll_tools_vocab_lesson_permalink', $url, $post, $wordset, $category);
}
add_filter('post_type_link', 'll_tools_vocab_lesson_post_link', 10, 2);

function ll_tools_render_vocab_lesson_trash_notice(): void {
    if (!is_admin() || !current_user_can('view_ll_tools')) {
        return;
    }
    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
        return;
    }

    $restore_status = isset($_GET['ll_vocab_lesson_restore'])
        ? sanitize_key(wp_unslash((string) $_GET['ll_vocab_lesson_restore']))
        : '';
    $restored_count = isset($_GET['ll_vocab_lesson_restored'])
        ? max(0, (int) wp_unslash((string) $_GET['ll_vocab_lesson_restored']))
        : 0;
    $failed_count = isset($_GET['ll_vocab_lesson_restore_failed'])
        ? max(0, (int) wp_unslash((string) $_GET['ll_vocab_lesson_restore_failed']))
        : 0;

    if ($restore_status !== '') {
        $notice_class = 'notice notice-success is-dismissible';
        if ($restore_status === 'partial' || $restore_status === 'error') {
            $notice_class = 'notice notice-warning is-dismissible';
        } elseif ($restore_status === 'none') {
            $notice_class = 'notice notice-info is-dismissible';
        }

        if ($restore_status === 'ok') {
            $message = sprintf(
                _n(
                    '%d vocab lesson page was restored.',
                    '%d vocab lesson pages were restored.',
                    $restored_count,
                    'll-tools-text-domain'
                ),
                $restored_count
            );
        } elseif ($restore_status === 'partial') {
            $message = sprintf(
                /* translators: 1: restored lesson page count, 2: failed lesson page count */
                __('Restored %1$d vocab lesson pages. %2$d could not be restored.', 'll-tools-text-domain'),
                $restored_count,
                $failed_count
            );
        } elseif ($restore_status === 'none') {
            $message = __('No trashed vocab lesson pages were waiting to be restored.', 'll-tools-text-domain');
        } else {
            $message = __('Vocab lesson pages could not be restored right now.', 'll-tools-text-domain');
        }

        printf(
            '<div class="%1$s"><p>%2$s</p></div>',
            esc_attr($notice_class),
            esc_html($message)
        );
    }

    $trashed_post_ids = ll_tools_get_trashed_vocab_lesson_notice_post_ids();
    if (empty($trashed_post_ids)) {
        return;
    }

    $message = ll_tools_format_vocab_lesson_trash_notice_message($trashed_post_ids);
    if ($message === '') {
        return;
    }
    $trash_url = admin_url('edit.php?post_status=trash&post_type=ll_vocab_lesson');
    $redirect_url = ll_tools_get_vocab_lesson_trash_notice_redirect_url();
    ?>
    <div class="notice notice-warning ll-tools-vocab-lesson-trash-notice">
        <p><?php echo esc_html($message); ?></p>
        <div class="ll-tools-vocab-lesson-trash-notice__actions">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ll-tools-vocab-lesson-trash-notice__form">
                <input type="hidden" name="action" value="ll_tools_restore_vocab_lessons" />
                <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect_url); ?>" />
                <?php wp_nonce_field('ll_tools_restore_vocab_lessons'); ?>
                <button type="submit" class="button button-secondary ll-tools-vocab-lesson-trash-notice__button"><?php esc_html_e('Undo', 'll-tools-text-domain'); ?></button>
            </form>
            <a class="button button-link ll-tools-vocab-lesson-trash-notice__trash-link" href="<?php echo esc_url($trash_url); ?>"><?php esc_html_e('View Trash', 'll-tools-text-domain'); ?></a>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ll-tools-vocab-lesson-trash-notice__form">
                <input type="hidden" name="action" value="ll_tools_dismiss_vocab_lesson_trash_notice" />
                <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect_url); ?>" />
                <?php wp_nonce_field('ll_tools_dismiss_vocab_lesson_trash_notice'); ?>
                <button type="submit" class="button button-secondary ll-tools-vocab-lesson-trash-notice__button"><?php esc_html_e('Dismiss', 'll-tools-text-domain'); ?></button>
            </form>
        </div>
    </div>
    <?php
}
add_action('admin_notices', 'll_tools_render_vocab_lesson_trash_notice', 5);

function ll_tools_handle_restore_vocab_lessons_request(): void {
    if (!current_user_can('view_ll_tools')) {
        wp_die(esc_html__('You do not have permission to restore vocab lesson pages.', 'll-tools-text-domain'), 403);
    }

    check_admin_referer('ll_tools_restore_vocab_lessons');

    $redirect_to = isset($_POST['redirect_to'])
        ? wp_unslash((string) $_POST['redirect_to'])
        : '';
    $redirect_to = wp_validate_redirect($redirect_to, admin_url('edit.php?post_type=ll_vocab_lesson'));

    $trashed_post_ids = ll_tools_get_trashed_vocab_lesson_notice_post_ids();
    if (empty($trashed_post_ids)) {
        wp_safe_redirect(add_query_arg([
            'll_vocab_lesson_restore' => 'none',
        ], $redirect_to));
        exit;
    }

    $restored_count = 0;
    $failed_count = 0;

    foreach ($trashed_post_ids as $post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            continue;
        }

        $category_id = (int) get_post_meta($post_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        $wordset_id = (int) get_post_meta($post_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);

        $restored = false;
        if ($category_id > 0 && $wordset_id > 0) {
            $result = ll_tools_get_or_create_vocab_lesson_page($category_id, $wordset_id);
            $restored = !is_wp_error($result) && !empty($result['post_id']);
        }

        if (!$restored) {
            $restored = (bool) wp_untrash_post($post_id);
        }

        if ($restored) {
            $restored_count++;
        } else {
            $failed_count++;
        }
    }

    ll_tools_get_trashed_vocab_lesson_notice_post_ids();

    $status = 'ok';
    if ($failed_count > 0 && $restored_count > 0) {
        $status = 'partial';
    } elseif ($failed_count > 0) {
        $status = 'error';
    }

    wp_safe_redirect(add_query_arg([
        'll_vocab_lesson_restore' => $status,
        'll_vocab_lesson_restored' => $restored_count,
        'll_vocab_lesson_restore_failed' => $failed_count,
    ], $redirect_to));
    exit;
}
add_action('admin_post_ll_tools_restore_vocab_lessons', 'll_tools_handle_restore_vocab_lessons_request');

function ll_tools_handle_dismiss_vocab_lesson_trash_notice_request(): void {
    if (!current_user_can('view_ll_tools')) {
        wp_die(esc_html__('You do not have permission to dismiss vocab lesson page notices.', 'll-tools-text-domain'), 403);
    }

    check_admin_referer('ll_tools_dismiss_vocab_lesson_trash_notice');

    $redirect_to = isset($_POST['redirect_to'])
        ? wp_unslash((string) $_POST['redirect_to'])
        : '';
    $redirect_to = wp_validate_redirect($redirect_to, admin_url('edit.php?post_type=ll_vocab_lesson'));

    delete_option(LL_TOOLS_VOCAB_LESSON_TRASH_NOTICE_OPTION);

    wp_safe_redirect($redirect_to);
    exit;
}
add_action('admin_post_ll_tools_dismiss_vocab_lesson_trash_notice', 'll_tools_handle_dismiss_vocab_lesson_trash_notice_request');

function ll_tools_handle_enable_vocab_lessons_for_wordset_request() {
    $wordset_id = isset($_POST['ll_tools_enable_vocab_lesson_wordset_id'])
        ? (int) wp_unslash((string) $_POST['ll_tools_enable_vocab_lesson_wordset_id'])
        : 0;
    $nonce = isset($_POST['ll_tools_enable_vocab_lessons_nonce'])
        ? wp_unslash((string) $_POST['ll_tools_enable_vocab_lessons_nonce'])
        : '';
    $redirect_to = isset($_POST['redirect_to'])
        ? wp_unslash((string) $_POST['redirect_to'])
        : '';

    $wordset = $wordset_id > 0 ? get_term($wordset_id, 'wordset') : null;
    $default_redirect = admin_url('edit.php?post_type=ll_vocab_lesson');
    if ($wordset instanceof WP_Term && !is_wp_error($wordset) && function_exists('ll_tools_get_wordset_page_view_url')) {
        $default_redirect = ll_tools_get_wordset_page_view_url($wordset);
    }

    $redirect_to = wp_validate_redirect($redirect_to, '');
    if (!is_string($redirect_to) || $redirect_to === '') {
        $redirect_to = $default_redirect;
    }

    $redirect_with_status = static function (string $status, string $error = '') use ($redirect_to): void {
        $args = ['ll_wordset_lesson_enable' => $status];
        if ($error !== '') {
            $args['ll_wordset_lesson_enable_error'] = $error;
        }
        wp_safe_redirect(add_query_arg($args, $redirect_to));
        exit;
    };

    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        $redirect_with_status('error', 'request');
    }

    $can_manage_wordset = function_exists('ll_tools_current_user_can_manage_wordset_content')
        ? ll_tools_current_user_can_manage_wordset_content($wordset_id)
        : current_user_can('view_ll_tools');
    if (!$can_manage_wordset) {
        $redirect_with_status('error', 'permission');
    }

    if ($wordset_id <= 0 || !($wordset instanceof WP_Term) || is_wp_error($wordset)) {
        $redirect_with_status('error', 'wordset');
    }

    if (!wp_verify_nonce($nonce, 'll_tools_enable_vocab_lessons_for_wordset_' . $wordset_id)) {
        $redirect_with_status('error', 'nonce');
    }

    ll_tools_ensure_vocab_lessons_enabled_for_wordset($wordset_id, true);

    $redirect_with_status('ok');
}
add_action('admin_post_ll_tools_enable_vocab_lessons_for_wordset', 'll_tools_handle_enable_vocab_lessons_for_wordset_request');

function ll_tools_current_user_can_manage_vocab_lesson_settings(): bool {
    return current_user_can('manage_options');
}

function ll_tools_handle_vocab_lesson_settings_submit() {
    if (!is_admin()) {
        return;
    }

    global $pagenow;
    if ($pagenow !== 'edit.php' || (($_GET['post_type'] ?? '') !== 'll_vocab_lesson')) {
        return;
    }

    if (!isset($_POST['ll_vocab_lesson_settings_nonce'])) {
        return;
    }

    if (!ll_tools_current_user_can_manage_vocab_lesson_settings()) {
        wp_die(esc_html__('You do not have permission to update vocab lesson settings.', 'll-tools-text-domain'));
    }

    if (!wp_verify_nonce($_POST['ll_vocab_lesson_settings_nonce'], 'll_vocab_lesson_settings')) {
        wp_die(esc_html__('Invalid vocab lesson settings request.', 'll-tools-text-domain'));
    }

    if (isset($_POST['ll_vocab_lesson_save'])) {
        $raw_ids = isset($_POST['ll_vocab_lesson_wordsets']) ? (array) $_POST['ll_vocab_lesson_wordsets'] : [];
        $selected = array_map('intval', $raw_ids);
        $selected = array_values(array_unique(array_filter($selected, function ($id) { return $id > 0; })));

        $GLOBALS['ll_tools_vocab_lesson_skip_auto_sync'] = true;
        update_option('ll_vocab_lesson_wordsets', $selected, false);
        $GLOBALS['ll_tools_vocab_lesson_skip_auto_sync'] = false;

        set_transient('ll_tools_vocab_lesson_flush_rewrite', 1, 5 * MINUTE_IN_SECONDS);

        ll_tools_queue_vocab_lesson_reconciliation($selected, [
            'manual' => true,
            'cleanup_invalid' => true,
        ], true);
        ll_tools_schedule_vocab_lesson_sync_event(1);
    } elseif (isset($_POST['ll_vocab_lesson_sync'])) {
        ll_tools_queue_vocab_lesson_reconciliation(null, [
            'manual' => true,
        ], true);
        ll_tools_schedule_vocab_lesson_sync_event(1);
    }

    wp_safe_redirect(wp_get_referer() ?: admin_url('edit.php?post_type=ll_vocab_lesson'));
    exit;
}
add_action('admin_init', 'll_tools_handle_vocab_lesson_settings_submit');

function ll_tools_render_vocab_lesson_admin_panel() {
    $screen = get_current_screen();
    if (!$screen || $screen->id !== 'edit-ll_vocab_lesson') {
        return;
    }
    if (!ll_tools_current_user_can_manage_vocab_lesson_settings()) {
        return;
    }

    $notice = get_transient('ll_tools_vocab_lesson_sync_notice');
    if (is_array($notice) && (!isset($notice['status']) || ($notice['status'] ?? '') === 'completed')) {
        delete_transient('ll_tools_vocab_lesson_sync_notice');
        printf(
            '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
            esc_html(sprintf(
                __('Vocab lesson sync completed. %d created, %d updated, %d removed.', 'll-tools-text-domain'),
                (int) ($notice['created'] ?? 0),
                (int) ($notice['updated'] ?? 0),
                (int) ($notice['removed'] ?? 0)
            ))
        );
    }

    $sync_state = ll_tools_get_vocab_lesson_reconciliation_state();
    $sync_status = (string) ($sync_state['status'] ?? '');
    if (ll_tools_vocab_lesson_reconciliation_is_active($sync_state)) {
        $phase_label = (string) ($sync_state['phase'] ?? '') === 'cleanup'
            ? __('checking existing pages', 'll-tools-text-domain')
            : __('creating and refreshing lesson pages', 'll-tools-text-domain');
        $checked = (int) ($sync_state['cleanup_processed'] ?? 0)
            + (int) ($sync_state['categories_processed'] ?? 0);
        printf(
            '<div class="notice notice-info inline"><p>%s</p></div>',
            esc_html(sprintf(
                __('Vocab lesson sync is running in bounded background batches. Phase: %1$s. %2$d items checked, %3$d created, %4$d updated, %5$d removed. Reload this screen to refresh progress.', 'll-tools-text-domain'),
                $phase_label,
                $checked,
                (int) ($sync_state['created'] ?? 0),
                (int) ($sync_state['updated'] ?? 0),
                (int) ($sync_state['removed'] ?? 0)
            ))
        );
    } elseif ($sync_status === 'failed') {
        $failure_message = trim((string) ($sync_state['message'] ?? ''));
        if ($failure_message === '') {
            $failure_message = __('Unknown error.', 'll-tools-text-domain');
        }
        printf(
            '<div class="notice notice-error inline"><p>%s</p></div>',
            esc_html(sprintf(
                __('Vocab lesson sync failed: %s', 'll-tools-text-domain'),
                $failure_message
            ))
        );
    }

    $wordset_terms = get_terms([
        'taxonomy' => 'wordset',
        'hide_empty' => false,
    ]);
    $selected_wordsets = ll_tools_get_vocab_lesson_wordset_ids();

    echo '<div class="wrap" style="margin: 20px 0; padding: 15px; background: #fff; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">';
    echo '<h2>' . esc_html__('Vocab Lesson Settings', 'll-tools-text-domain') . '</h2>';
    echo '<p>' . esc_html__('Choose which word sets should get vocab lesson pages at /{wordset}/{category} (and a wordset landing page at /{wordset}). Saving will sync pages automatically.', 'll-tools-text-domain') . '</p>';
    echo '<form method="post">';
    wp_nonce_field('ll_vocab_lesson_settings', 'll_vocab_lesson_settings_nonce');

    if (!is_wp_error($wordset_terms) && !empty($wordset_terms)) {
        echo '<fieldset>';
        foreach ($wordset_terms as $term) {
            $checked = in_array((int) $term->term_id, $selected_wordsets, true);
            echo '<label style="display:block; margin: 6px 0;">';
            echo '<input type="checkbox" name="ll_vocab_lesson_wordsets[]" value="' . esc_attr($term->term_id) . '" ' . checked($checked, true, false) . ' /> ';
            echo esc_html($term->name);
            echo '</label>';
        }
        echo '</fieldset>';
    } else {
        echo '<p>' . esc_html__('No word sets found yet.', 'll-tools-text-domain') . '</p>';
    }

    if (empty($selected_wordsets)) {
        echo '<p style="margin-top: 10px;"><em>' . esc_html__('No word sets are enabled yet, so no vocab lesson pages will be generated.', 'll-tools-text-domain') . '</em></p>';
    }

    echo '<p style="margin-top: 12px;">';
    echo '<button type="submit" name="ll_vocab_lesson_save" class="button button-primary">' . esc_html__('Save Settings & Sync', 'll-tools-text-domain') . '</button> ';
    $sync_button_label = $sync_status === 'failed'
        ? __('Retry Sync', 'll-tools-text-domain')
        : __('Sync Now', 'll-tools-text-domain');
    echo '<button type="submit" name="ll_vocab_lesson_sync" class="button button-secondary">' . esc_html($sync_button_label) . '</button>';
    echo '</p>';
    echo '</form></div>';
}
add_action('admin_notices', 'll_tools_render_vocab_lesson_admin_panel');

add_action('update_option_ll_vocab_lesson_wordsets', function ($old_value, $value) {
    if (!empty($GLOBALS['ll_tools_vocab_lesson_skip_auto_sync'])) {
        return;
    }
    ll_tools_queue_vocab_lesson_reconciliation($value, [
        'manual' => true,
        'cleanup_invalid' => true,
    ], true);
    ll_tools_schedule_vocab_lesson_sync_event(1);
    set_transient('ll_tools_vocab_lesson_flush_rewrite', 1, 5 * MINUTE_IN_SECONDS);
}, 10, 2);

// Render the translated title for the current reader without rewriting the generated post.
function ll_tools_vocab_lesson_document_title_parts(array $parts): array {
    if (is_admin() || is_404() || !is_singular('ll_vocab_lesson')) {
        return $parts;
    }
    $lesson = get_queried_object();
    if (!$lesson instanceof WP_Post || $lesson->post_status !== 'publish' || post_password_required($lesson)
        || ($parts['title'] ?? '') !== get_the_title($lesson)) {
        return $parts;
    }

    $category_id = (int) get_post_meta($lesson->ID, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    $wordset_id = (int) get_post_meta($lesson->ID, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    if (!$category_id || !$wordset_id || ll_tools_get_entity_translation('term', $category_id, 'name') === ''
        || !ll_tools_user_can_view_wordset($wordset_id) || !ll_tools_user_can_view_category($category_id)) {
        return $parts;
    }

    $category = get_term($category_id, 'word-category');
    $wordset = get_term($wordset_id, 'wordset');
    if ($category instanceof WP_Term && $wordset instanceof WP_Term
        && str_contains($lesson->post_title, $category->name)) {
        $parts['title'] = ll_tools_get_vocab_lesson_title($category, $wordset, true);
    }
    return $parts;
}
add_filter('document_title_parts', 'll_tools_vocab_lesson_document_title_parts', 20);

// Yoast builds the tab and sharing titles independently of document_title_parts.
function ll_tools_vocab_lesson_seo_title($title) {
    if (!is_string($title) || !is_singular('ll_vocab_lesson')) {
        return $title;
    }
    $original = get_the_title(get_queried_object_id());
    if ($original === '' || !str_contains($title, $original)) {
        return $title;
    }
    $parts = ll_tools_vocab_lesson_document_title_parts(['title' => $original]);
    return str_replace($original, $parts['title'], $title);
}
add_filter('wpseo_title', 'll_tools_vocab_lesson_seo_title');
add_filter('wpseo_opengraph_title', 'll_tools_vocab_lesson_seo_title');
add_filter('wpseo_twitter_title', 'll_tools_vocab_lesson_seo_title');
