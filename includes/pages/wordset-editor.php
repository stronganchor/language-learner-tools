<?php
if (!defined('WPINC')) { die; }
require_once __DIR__ . '/../lib/word-copy.php';

if (!defined('LL_TOOLS_WORDSET_EDITOR_HISTORY_OPTION')) {
    define('LL_TOOLS_WORDSET_EDITOR_HISTORY_OPTION', 'll_tools_wordset_editor_action_history');
}

if (!defined('LL_TOOLS_WORDSET_EDITOR_SAVED_FILTERS_META')) {
    define('LL_TOOLS_WORDSET_EDITOR_SAVED_FILTERS_META', 'll_tools_wordset_editor_saved_filters');
}

if (!defined('LL_TOOLS_WORDSET_EDITOR_BULK_JOB_OPTION_PREFIX')) {
    define('LL_TOOLS_WORDSET_EDITOR_BULK_JOB_OPTION_PREFIX', 'll_tools_wordset_editor_bulk_job_');
}

function ll_tools_wordset_editor_history_limit(): int {
    return 300;
}

function ll_tools_wordset_editor_get_history(): array {
    $history = get_option(LL_TOOLS_WORDSET_EDITOR_HISTORY_OPTION, []);
    return is_array($history) ? array_values(array_filter($history, 'is_array')) : [];
}

function ll_tools_wordset_editor_save_history(array $history): void {
    $history = array_values(array_filter($history, 'is_array'));
    usort($history, static function (array $left, array $right): int {
        return strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? ''));
    });
    $history = array_slice($history, 0, ll_tools_wordset_editor_history_limit());
    update_option(LL_TOOLS_WORDSET_EDITOR_HISTORY_OPTION, $history, false);
}

function ll_tools_wordset_editor_log_action(int $wordset_id, string $type, string $summary, array $payload = [], bool $undoable = true): string {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return '';
    }

    $type = sanitize_key($type);
    if ($type === '') {
        return '';
    }

    $action_id = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('ll-we-', true);
    $entry = [
        'id'         => $action_id,
        'wordset_id' => $wordset_id,
        'type'       => $type,
        'summary'    => sanitize_text_field($summary),
        'payload'    => $payload,
        'user_id'    => get_current_user_id(),
        'created_at' => current_time('mysql'),
        'undoable'   => (bool) $undoable,
        'undone'     => false,
        'undone_at'  => '',
    ];

    $history = ll_tools_wordset_editor_get_history();
    array_unshift($history, $entry);
    ll_tools_wordset_editor_save_history($history);

    return $action_id;
}

function ll_tools_wordset_editor_get_recent_actions(int $wordset_id, int $limit = 8): array {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return [];
    }

    $rows = [];
    foreach (ll_tools_wordset_editor_get_history() as $entry) {
        if ((int) ($entry['wordset_id'] ?? 0) !== $wordset_id) {
            continue;
        }
        $rows[] = $entry;
        if (count($rows) >= $limit) {
            break;
        }
    }

    return $rows;
}

function ll_tools_wordset_editor_history_type_options(): array {
    return [
        'quick_update'              => __('Quick edits', 'll-tools-text-domain'),
        'word_trash'                => __('Word Trash', 'll-tools-text-domain'),
        'bulk_trash'                => __('Bulk Trash', 'll-tools-text-domain'),
        'recording_trash'           => __('Recording Trash', 'll-tools-text-domain'),
        'recording_move'            => __('Recording moves', 'll-tools-text-domain'),
        'bulk_status'               => __('Status changes', 'll-tools-text-domain'),
        'bulk_categories'           => __('Category changes', 'll-tools-text-domain'),
        'category_split'            => __('Category splits', 'll-tools-text-domain'),
        'bulk_missing_audio_review' => __('Audio review', 'll-tools-text-domain'),
        'bulk_missing_image_review' => __('Image review', 'll-tools-text-domain'),
    ];
}

function ll_tools_wordset_editor_history_type_label(string $type): string {
    $type = sanitize_key($type);
    $options = ll_tools_wordset_editor_history_type_options();
    return isset($options[$type]) ? $options[$type] : ucwords(str_replace('_', ' ', $type));
}

function ll_tools_wordset_editor_get_history_filters(): array {
    $type = isset($_GET['ll_editor_history_type'])
        ? sanitize_key(wp_unslash((string) $_GET['ll_editor_history_type']))
        : '';
    if ($type !== '' && !array_key_exists($type, ll_tools_wordset_editor_history_type_options())) {
        $type = '';
    }

    return [
        'type'  => $type,
        'paged' => isset($_GET['ll_editor_history_page'])
            ? max(1, absint(wp_unslash((string) $_GET['ll_editor_history_page'])))
            : 1,
    ];
}

function ll_tools_wordset_editor_get_filtered_history(int $wordset_id, array $filters): array {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return [];
    }

    $type_filter = sanitize_key((string) ($filters['type'] ?? ''));
    $rows = [];
    foreach (ll_tools_wordset_editor_get_history() as $entry) {
        if ((int) ($entry['wordset_id'] ?? 0) !== $wordset_id) {
            continue;
        }
        if ($type_filter !== '' && sanitize_key((string) ($entry['type'] ?? '')) !== $type_filter) {
            continue;
        }
        $rows[] = $entry;
    }

    return $rows;
}

function ll_tools_wordset_editor_history_user_label(array $entry): string {
    $user_id = (int) ($entry['user_id'] ?? 0);
    if ($user_id <= 0) {
        return __('Unknown user', 'll-tools-text-domain');
    }

    $user = get_userdata($user_id);
    if (!($user instanceof WP_User)) {
        return __('Unknown user', 'll-tools-text-domain');
    }

    $label = trim((string) $user->display_name);
    return $label !== '' ? $label : (string) $user->user_login;
}

function ll_tools_wordset_editor_history_detail_lines(array $entry): array {
    $payload = is_array($entry['payload'] ?? null) ? $entry['payload'] : [];
    $lines = [];

    if (isset($payload['words']) && is_array($payload['words'])) {
        $lines[] = sprintf(_n('%d word affected.', '%d words affected.', count($payload['words']), 'll-tools-text-domain'), count($payload['words']));
    } elseif (isset($payload['word_id'])) {
        $word_id = (int) $payload['word_id'];
        if ($word_id > 0) {
            $lines[] = sprintf(__('Word: %s', 'll-tools-text-domain'), get_the_title($word_id));
        }
    }

    if (isset($payload['source_word_id']) || isset($payload['target_word_id'])) {
        $source_id = (int) ($payload['source_word_id'] ?? 0);
        $target_id = (int) ($payload['target_word_id'] ?? 0);
        if ($source_id > 0) {
            $lines[] = sprintf(__('From: %s', 'll-tools-text-domain'), get_the_title($source_id));
        }
        if ($target_id > 0) {
            $lines[] = sprintf(__('To: %s', 'll-tools-text-domain'), get_the_title($target_id));
        }
    }

    if (isset($payload['recording_id'])) {
        $lines[] = sprintf(__('Recording ID: %d', 'll-tools-text-domain'), (int) $payload['recording_id']);
    }
    if (isset($payload['new_status'])) {
        $lines[] = sprintf(__('New status: %s', 'll-tools-text-domain'), ll_tools_wordset_editor_status_label((string) $payload['new_status']));
    }
    if (isset($payload['category_action'])) {
        $lines[] = sprintf(__('Category action: %s', 'll-tools-text-domain'), ucwords(str_replace('_', ' ', sanitize_key((string) $payload['category_action']))));
    }
    if (isset($payload['source_category_id']) || isset($payload['target_category_id'])) {
        $source_category_id = (int) ($payload['source_category_id'] ?? 0);
        $target_category_id = (int) ($payload['target_category_id'] ?? 0);
        if ($source_category_id > 0) {
            $source_category = get_term($source_category_id, 'word-category');
            if ($source_category instanceof WP_Term && !is_wp_error($source_category)) {
                $lines[] = sprintf(__('From category: %s', 'll-tools-text-domain'), (string) $source_category->name);
            }
        }
        if ($target_category_id > 0) {
            $target_category = get_term($target_category_id, 'word-category');
            if ($target_category instanceof WP_Term && !is_wp_error($target_category)) {
                $lines[] = sprintf(__('To category: %s', 'll-tools-text-domain'), (string) $target_category->name);
            }
        }
    }
    if (isset($payload['previous_title']) && isset($payload['new_title'])) {
        $lines[] = sprintf(__('Title: %1$s -> %2$s', 'll-tools-text-domain'), (string) $payload['previous_title'], (string) $payload['new_title']);
    }

    return $lines;
}

function ll_tools_wordset_editor_mark_action_undone(string $action_id): void {
    $history = ll_tools_wordset_editor_get_history();
    foreach ($history as &$entry) {
        if ((string) ($entry['id'] ?? '') !== $action_id) {
            continue;
        }
        $entry['undone'] = true;
        $entry['undone_at'] = current_time('mysql');
        break;
    }
    unset($entry);
    ll_tools_wordset_editor_save_history($history);
}

function ll_tools_wordset_editor_get_action(string $action_id, int $wordset_id): ?array {
    foreach (ll_tools_wordset_editor_get_history() as $entry) {
        if ((string) ($entry['id'] ?? '') === $action_id && (int) ($entry['wordset_id'] ?? 0) === (int) $wordset_id) {
            return $entry;
        }
    }

    return null;
}

function ll_tools_wordset_editor_normalize_word_ids($raw): array {
    $ids = array_map('absint', (array) $raw);
    $ids = array_values(array_unique(array_filter($ids)));
    return $ids;
}

function ll_tools_wordset_editor_uncategorized_filter_value(): string {
    return 'uncategorized';
}

function ll_tools_wordset_editor_get_available_category_ids(array $category_rows): array {
    $ids = [];
    foreach ($category_rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id > 0) {
            $ids[] = $id;
        }
    }

    return function_exists('ll_tools_word_grid_normalize_category_id_list')
        ? ll_tools_word_grid_normalize_category_id_list($ids)
        : array_values(array_unique($ids));
}

function ll_tools_wordset_editor_get_category_labels(array $category_rows): array {
    $labels = [];
    foreach ($category_rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $labels[$id] = ll_tools_wordset_editor_category_row_label($row);
    }

    return $labels;
}

function ll_tools_wordset_editor_user_can_manage_categories(int $wordset_id): bool {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return false;
    }

    if (function_exists('ll_tools_current_user_can_manage_wordset_categories')) {
        return (bool) ll_tools_current_user_can_manage_wordset_categories([$wordset_id]);
    }

    return current_user_can('manage_options') || current_user_can('manage_categories');
}

function ll_tools_wordset_editor_find_owned_category_by_name(string $name, int $wordset_id, int $parent_id = 0): int {
    $name = trim(sanitize_text_field($name));
    $wordset_id = (int) $wordset_id;
    $parent_id = max(0, (int) $parent_id);
    if ($name === '' || $wordset_id <= 0) {
        return 0;
    }

    $query_args = [
        'taxonomy'   => 'word-category',
        'hide_empty' => false,
        'name'       => $name,
        'parent'     => $parent_id,
    ];
    if (defined('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY')) {
        $query_args['meta_query'] = [
            [
                'key'   => LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY,
                'value' => $wordset_id,
            ],
        ];
    }

    $terms = get_terms($query_args);
    if (is_wp_error($terms) || empty($terms)) {
        return 0;
    }

    foreach ((array) $terms as $term) {
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }
        if (strcasecmp((string) $term->name, $name) === 0) {
            return (int) $term->term_id;
        }
    }

    return 0;
}

function ll_tools_wordset_editor_create_category_target(string $name, int $wordset_id, int $parent_id = 0) {
    $name = trim(sanitize_text_field($name));
    $wordset_id = (int) $wordset_id;
    $parent_id = max(0, (int) $parent_id);
    if ($name === '' || $wordset_id <= 0) {
        return new WP_Error('ll_wordset_editor_category_name', __('Enter a category name.', 'll-tools-text-domain'));
    }
    if (!ll_tools_wordset_editor_user_can_manage_categories($wordset_id)) {
        return new WP_Error('ll_wordset_editor_category_permission', __('You do not have permission to create categories for this word set.', 'll-tools-text-domain'));
    }
    if (!function_exists('ll_tools_create_new_wordset_category')) {
        return new WP_Error('ll_wordset_editor_category_create', __('Category creation is not available right now.', 'll-tools-text-domain'));
    }

    $category_id = ll_tools_create_new_wordset_category($name, $wordset_id, [
        'parent' => $parent_id,
    ]);
    if (is_wp_error($category_id)) {
        return $category_id;
    }

    $category_id = (int) $category_id;
    if ($category_id <= 0) {
        return new WP_Error('ll_wordset_editor_category_create', __('Unable to create that category right now.', 'll-tools-text-domain'));
    }

    return [
        'category_id' => $category_id,
        'created'     => true,
    ];
}

function ll_tools_wordset_editor_copy_category_settings(int $source_category_id, int $target_category_id) {
    $source_category_id = (int) $source_category_id;
    $target_category_id = (int) $target_category_id;
    if ($source_category_id <= 0 || $target_category_id <= 0 || $source_category_id === $target_category_id) {
        return new WP_Error(
            'll_wordset_editor_category_settings_invalid',
            __('Unable to copy category settings right now.', 'll-tools-text-domain')
        );
    }

    $meta_keys = [
        'll_quiz_question_limit',
        'll_quiz_prompt_type',
        'll_quiz_option_type',
        'll_lesson_grid_text_visibility_override',
        'use_word_titles_for_audio',
        'll_desired_recording_types',
    ];
    if (defined('LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY')) {
        $meta_keys[] = LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY;
    }

    if (
        !function_exists('ll_tools_run_vocab_lesson_category_settings_external_mutation')
        || !function_exists('ll_tools_write_verified_vocab_lesson_category_setting_meta')
    ) {
        return new WP_Error(
            'll_wordset_editor_category_settings_unavailable',
            __('Unable to copy category settings right now.', 'll-tools-text-domain')
        );
    }
    try {
        $copyResult = ll_tools_run_vocab_lesson_category_settings_external_mutation(
            $target_category_id,
            static function () use ($source_category_id, $target_category_id, $meta_keys) {
                global $wpdb;

                wp_cache_delete($source_category_id, 'term_meta');
                $wpdb->last_error = '';
                $sourceMeta = get_term_meta($source_category_id);
                if (!is_array($sourceMeta) || $wpdb->last_error !== '') {
                    return ll_tools_vocab_lesson_category_settings_error(
                        'settings_source',
                        __('Unable to read category settings right now.', 'll-tools-text-domain'),
                        503,
                        ['retryable' => true]
                    );
                }
                foreach ($meta_keys as $meta_key) {
                    $storedValues = isset($sourceMeta[$meta_key]) && is_array($sourceMeta[$meta_key])
                        ? $sourceMeta[$meta_key]
                        : [];
                    $hasValue = $storedValues !== [];
                    $value = $hasValue ? maybe_unserialize(reset($storedValues)) : '';
                    if (!ll_tools_write_verified_vocab_lesson_category_setting_meta(
                        $target_category_id,
                        $meta_key,
                        $value,
                        !$hasValue
                    )) {
                        return ll_tools_vocab_lesson_category_settings_error(
                            'settings_write',
                            __('Unable to save category settings right now.', 'll-tools-text-domain'),
                            503,
                            ['retryable' => true]
                        );
                    }
                }
                return ['changed' => true];
            }
        );
        if (is_wp_error($copyResult)) {
            return $copyResult;
        }

        if (function_exists('ll_tools_wordset_page_touch_category')) {
            ll_tools_wordset_page_touch_category($target_category_id);
        } else {
            clean_term_cache($target_category_id, 'word-category');
        }
    } catch (Throwable $throwable) {
        return new WP_Error(
            'll_wordset_editor_category_settings_failed',
            __('Unable to copy category settings right now.', 'll-tools-text-domain'),
            ['status' => 503, 'retryable' => true]
        );
    }

    return true;
}

/**
 * Copy settings into a proven-new category or remove that category before the
 * editor reports failure.
 */
function ll_tools_wordset_editor_copy_created_category_settings(int $source_category_id, int $target_category_id) {
    $result = ll_tools_wordset_editor_copy_category_settings($source_category_id, $target_category_id);
    if (!is_wp_error($result)) {
        return $result;
    }
    if (function_exists('ll_tools_rollback_created_wordset_category_after_error')) {
        return ll_tools_rollback_created_wordset_category_after_error($target_category_id, $result);
    }

    return new WP_Error(
        'll_tools_wordset_category_cleanup_failed',
        __('The category was created, but its settings were not saved. Reload the category list, open the category, and try again.', 'll-tools-text-domain'),
        [
            'status'            => 503,
            'retryable'         => false,
            'term_id'           => $target_category_id,
            'rollback_complete' => false,
            'cause_code'        => sanitize_key((string) $result->get_error_code()),
        ]
    );
}

function ll_tools_wordset_editor_sync_linked_word_image_categories(int $word_id, int $wordset_id, array $submitted_category_ids, array $available_category_ids) {
    $word_id = (int) $word_id;
    $wordset_id = (int) $wordset_id;
    if ($word_id <= 0 || $wordset_id <= 0 || empty($available_category_ids) || !function_exists('ll_tools_get_linked_word_image_post_id_for_word')) {
        return true;
    }

    $image_id = (int) ll_tools_get_linked_word_image_post_id_for_word($word_id);
    if ($image_id <= 0) {
        return true;
    }

    $image_post = get_post($image_id);
    if (!($image_post instanceof WP_Post) || $image_post->post_type !== 'word_images') {
        return true;
    }

    $available_category_ids = ll_tools_wordset_editor_normalize_word_ids($available_category_ids);
    $submitted_category_ids = ll_tools_wordset_editor_normalize_word_ids($submitted_category_ids);
    $available_lookup = array_fill_keys($available_category_ids, true);
    foreach ($submitted_category_ids as $category_id) {
        if (!isset($available_lookup[$category_id])) {
            return new WP_Error('ll_wordset_editor_image_category_scope', __('Select categories from this word set.', 'll-tools-text-domain'));
        }
    }

    $previous_ids_raw = wp_get_post_terms($image_id, 'word-category', ['fields' => 'ids']);
    $previous_ids = is_wp_error($previous_ids_raw)
        ? []
        : ll_tools_wordset_editor_normalize_word_ids($previous_ids_raw);

    $preserved_ids = [];
    foreach ($previous_ids as $category_id) {
        $effective_id = $category_id;
        if (function_exists('ll_tools_get_effective_category_id_for_wordset')) {
            $resolved_id = (int) ll_tools_get_effective_category_id_for_wordset($category_id, $wordset_id, false);
            if ($resolved_id > 0) {
                $effective_id = $resolved_id;
            }
        }
        if (isset($available_lookup[$category_id]) || isset($available_lookup[$effective_id])) {
            continue;
        }
        $preserved_ids[] = $category_id;
    }

    $new_ids = ll_tools_wordset_editor_normalize_word_ids(array_merge($preserved_ids, $submitted_category_ids));
    if ($previous_ids === $new_ids) {
        return true;
    }

    $result = wp_set_post_terms($image_id, $new_ids, 'word-category', false);
    if (is_wp_error($result)) {
        return $result;
    }
    clean_post_cache($image_id);

    return true;
}

function ll_tools_wordset_editor_to_lowercase(string $value): string {
    if (function_exists('ll_tools_lowercase_for_language')) {
        return ll_tools_lowercase_for_language($value, 'tr');
    }

    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function ll_tools_wordset_editor_fold_diacritics(string $value): string {
    if (function_exists('remove_accents')) {
        $value = remove_accents($value);
    }

    if (class_exists('Normalizer')) {
        $decomposed = Normalizer::normalize($value, Normalizer::FORM_D);
        if (is_string($decomposed)) {
            $value = $decomposed;
        }
    }

    $value = (string) preg_replace('/\p{Mn}+/u', '', $value);

    return strtr($value, [
        'ı' => 'i',
        'ł' => 'l',
        'đ' => 'd',
        'ð' => 'd',
        'þ' => 'th',
        'æ' => 'ae',
        'œ' => 'oe',
        'ß' => 'ss',
    ]);
}

function ll_tools_wordset_editor_normalize_search_text(string $value, bool $exact = false): string {
    $value = html_entity_decode($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $value = trim(wp_strip_all_tags($value));
    if ($value === '') {
        return '';
    }

    $value = ll_tools_wordset_editor_to_lowercase($value);
    if (!$exact) {
        $value = ll_tools_wordset_editor_fold_diacritics($value);
        $value = ll_tools_wordset_editor_to_lowercase($value);
    }

    return $value;
}

function ll_tools_wordset_editor_text_contains_search(array $parts, string $normalized_search, bool $exact = false): bool {
    if ($normalized_search === '') {
        return true;
    }

    $haystack = ll_tools_wordset_editor_normalize_search_text(
        implode(' ', array_map('strval', $parts)),
        $exact
    );

    return $haystack !== '' && strpos($haystack, $normalized_search) !== false;
}

function ll_tools_wordset_editor_get_vocab_lesson_urls(int $wordset_id): array {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0 || !defined('LL_TOOLS_VOCAB_LESSON_WORDSET_META') || !defined('LL_TOOLS_VOCAB_LESSON_CATEGORY_META')) {
        return [];
    }

    $lesson_ids = get_posts([
        'post_type'      => 'll_vocab_lesson',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'meta_query'     => [
            [
                'key'   => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
                'value' => (string) $wordset_id,
            ],
        ],
    ]);
    if (empty($lesson_ids)) {
        return [];
    }

    $urls = [];
    foreach ($lesson_ids as $lesson_id) {
        $lesson_id = (int) $lesson_id;
        if ($lesson_id <= 0 || (function_exists('ll_tools_vocab_lesson_is_preview_only') && ll_tools_vocab_lesson_is_preview_only($lesson_id))) {
            continue;
        }

        $stored_category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        if ($stored_category_id <= 0) {
            continue;
        }

        $category_ids = [$stored_category_id];
        if (function_exists('ll_tools_get_vocab_lesson_category_meta_candidates')) {
            $category_ids = ll_tools_get_vocab_lesson_category_meta_candidates($stored_category_id, $wordset_id);
        } elseif (function_exists('ll_tools_get_effective_category_id_for_wordset')) {
            $effective_category_id = (int) ll_tools_get_effective_category_id_for_wordset($stored_category_id, $wordset_id, false);
            if ($effective_category_id > 0) {
                $category_ids[] = $effective_category_id;
            }
        }

        $url = get_permalink($lesson_id);
        if (!is_string($url) || $url === '') {
            continue;
        }

        foreach (ll_tools_wordset_editor_normalize_word_ids($category_ids) as $category_id) {
            if (!isset($urls[$category_id])) {
                $urls[$category_id] = $url;
            }
        }
    }

    return $urls;
}

function ll_tools_wordset_editor_category_row_label(array $category_row): string {
    foreach (['label', 'display_name', 'name'] as $key) {
        $label = trim((string) ($category_row[$key] ?? ''));
        if ($label !== '') {
            return $label;
        }
    }

    return '';
}

function ll_tools_wordset_editor_word_belongs_to_wordset(int $word_id, int $wordset_id): bool {
    $post = get_post($word_id);
    return $post instanceof WP_Post
        && $post->post_type === 'words'
        && $post->post_status !== 'trash'
        && has_term($wordset_id, 'wordset', $word_id);
}

function ll_tools_wordset_editor_bulk_sync_limit(): int {
    return max(1, min(75, (int) apply_filters('ll_tools_wordset_editor_bulk_sync_limit', 75)));
}

function ll_tools_wordset_editor_bulk_job_batch_size(): int {
    return max(1, min(50, (int) apply_filters('ll_tools_wordset_editor_bulk_job_batch_size', 25)));
}

function ll_tools_wordset_editor_bulk_job_option_key(string $job_id): string {
    $job_id = sanitize_key($job_id);
    return $job_id !== '' ? LL_TOOLS_WORDSET_EDITOR_BULK_JOB_OPTION_PREFIX . $job_id : '';
}

function ll_tools_wordset_editor_get_bulk_job(string $job_id): ?array {
    $option_key = ll_tools_wordset_editor_bulk_job_option_key($job_id);
    if ($option_key === '') {
        return null;
    }

    $job = get_option($option_key, null);
    if (!is_array($job)) {
        return null;
    }
    $updated_at = max(0, (int) ($job['updated_at'] ?? 0));
    if ($updated_at > 0 && $updated_at < (time() - (7 * DAY_IN_SECONDS))) {
        delete_option($option_key);
        delete_option($option_key . '_lock');
        return null;
    }

    return $job;
}

function ll_tools_wordset_editor_save_bulk_job(array $job): bool {
    $job_id = sanitize_key((string) ($job['id'] ?? ''));
    $option_key = ll_tools_wordset_editor_bulk_job_option_key($job_id);
    if ($option_key === '') {
        return false;
    }

    $job['id'] = $job_id;
    $job['updated_at'] = time();
    return update_option($option_key, $job, false);
}

function ll_tools_wordset_editor_bulk_job_is_accessible(array $job, int $wordset_id): bool {
    return (int) ($job['wordset_id'] ?? 0) === $wordset_id
        && (int) ($job['user_id'] ?? 0) === get_current_user_id()
        && in_array(sanitize_key((string) ($job['status'] ?? '')), ['pending', 'running', 'complete'], true);
}

function ll_tools_wordset_editor_acquire_bulk_job_lock(string $job_id): bool {
    $option_key = ll_tools_wordset_editor_bulk_job_option_key($job_id);
    if ($option_key === '') {
        return false;
    }

    $lock_key = $option_key . '_lock';
    if (add_option($lock_key, time(), '', false)) {
        return true;
    }

    $locked_at = max(0, (int) get_option($lock_key, 0));
    if ($locked_at > 0 && $locked_at >= (time() - (2 * MINUTE_IN_SECONDS))) {
        return false;
    }

    delete_option($lock_key);
    return add_option($lock_key, time(), '', false);
}

function ll_tools_wordset_editor_release_bulk_job_lock(string $job_id): void {
    $option_key = ll_tools_wordset_editor_bulk_job_option_key($job_id);
    if ($option_key !== '') {
        delete_option($option_key . '_lock');
    }
}

function ll_tools_wordset_editor_create_bulk_job(int $wordset_id, string $action, array $filters, array $payload, int $total): array {
    $job_id = sanitize_key(function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('ll-we-job-', true));
    $now = time();
    $job = [
        'id'         => $job_id,
        'wordset_id' => $wordset_id,
        'user_id'    => get_current_user_id(),
        'action'     => sanitize_key($action),
        'filters'    => ll_tools_wordset_editor_get_filters_from_source(ll_tools_wordset_editor_filter_query_args_from_filters($filters)),
        'payload'    => $payload,
        'status'     => 'pending',
        'cursor'     => 0,
        'total'      => max(0, $total),
        'processed'  => 0,
        'changed'    => 0,
        'blocked'    => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ];
    ll_tools_wordset_editor_save_bulk_job($job);

    return $job;
}

function ll_tools_wordset_editor_query_bulk_job_batch(array $job, array $category_rows): array {
    global $wpdb;

    $wordset_id = (int) ($job['wordset_id'] ?? 0);
    $filters = is_array($job['filters'] ?? null) ? (array) $job['filters'] : [];
    $parts = ll_tools_wordset_editor_filtered_sql_parts($wordset_id, $category_rows, $filters);
    $base_sql = (string) ($parts['sql'] ?? '');
    $params = (array) ($parts['params'] ?? []);
    if ($base_sql === '') {
        return [
            'ids'      => [],
            'has_more' => false,
        ];
    }

    $cursor = max(0, (int) ($job['cursor'] ?? 0));
    $batch_size = ll_tools_wordset_editor_bulk_job_batch_size();
    $sql = "SELECT DISTINCT p.ID {$base_sql} AND p.ID > %d ORDER BY p.ID ASC LIMIT %d";
    $ids = ll_tools_wordset_editor_normalize_word_ids((array) $wpdb->get_col($wpdb->prepare(
        $sql,
        array_merge($params, [$cursor, $batch_size + 1])
    )));
    $has_more = count($ids) > $batch_size;

    return [
        'ids'      => array_slice($ids, 0, $batch_size),
        'has_more' => $has_more,
    ];
}

function ll_tools_wordset_editor_finish_bulk_job_batch(string $job_id, array $word_ids, int $changed, int $blocked, bool $has_more): void {
    if ($job_id === '') {
        return;
    }

    $job = ll_tools_wordset_editor_get_bulk_job($job_id);
    if (!$job) {
        return;
    }

    $word_ids = ll_tools_wordset_editor_normalize_word_ids($word_ids);
    if (!empty($word_ids)) {
        $job['cursor'] = max((int) ($job['cursor'] ?? 0), max($word_ids));
    }
    $job['processed'] = max(0, (int) ($job['processed'] ?? 0)) + count($word_ids);
    $job['changed'] = max(0, (int) ($job['changed'] ?? 0)) + max(0, $changed);
    $job['blocked'] = max(0, (int) ($job['blocked'] ?? 0)) + max(0, $blocked);
    $job['status'] = $has_more ? 'running' : 'complete';
    ll_tools_wordset_editor_save_bulk_job($job);
    ll_tools_wordset_editor_release_bulk_job_lock($job_id);
}

function ll_tools_wordset_editor_update_bulk_job_target(string $job_id, int $target_category_id): void {
    if ($job_id === '' || $target_category_id <= 0) {
        return;
    }

    $job = ll_tools_wordset_editor_get_bulk_job($job_id);
    if (!$job) {
        return;
    }

    $payload = is_array($job['payload'] ?? null) ? (array) $job['payload'] : [];
    $payload['target_category_id'] = $target_category_id;
    $payload['new_category_name'] = '';
    $payload['copy_category_settings'] = false;
    $job['payload'] = $payload;
    ll_tools_wordset_editor_save_bulk_job($job);
}

function ll_tools_wordset_editor_get_visible_bulk_job(int $wordset_id): ?array {
    $job_id = isset($_GET['ll_wordset_editor_bulk_job'])
        ? sanitize_key(wp_unslash((string) $_GET['ll_wordset_editor_bulk_job']))
        : '';
    $job = $job_id !== '' ? ll_tools_wordset_editor_get_bulk_job($job_id) : null;
    return $job && ll_tools_wordset_editor_bulk_job_is_accessible($job, $wordset_id) ? $job : null;
}

function ll_tools_wordset_editor_get_selected_word_ids_from_post(int $wordset_id, array $category_rows = []): array {
    if (!empty($_POST['ll_wordset_editor_all_filtered'])) {
        $filters = ll_tools_wordset_editor_get_filters_from_source($_POST);
        $filters['paged'] = 1;
        $query = ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, $filters, [
            'posts_per_page' => ll_tools_wordset_editor_bulk_sync_limit(),
            'paged'          => 1,
        ]);
        return ll_tools_wordset_editor_normalize_word_ids((array) ($query['ids'] ?? []));
    }

    $ids = ll_tools_wordset_editor_normalize_word_ids($_POST['ll_wordset_editor_word_ids'] ?? []);
    $ids = array_slice($ids, 0, ll_tools_wordset_editor_bulk_sync_limit());
    return array_values(array_filter($ids, static function (int $word_id) use ($wordset_id): bool {
        return ll_tools_wordset_editor_word_belongs_to_wordset($word_id, $wordset_id);
    }));
}

function ll_tools_wordset_editor_get_translation(int $word_id): string {
    $translation = trim((string) get_post_meta($word_id, 'word_translation', true));
    if ($translation === '') {
        $translation = trim((string) get_post_meta($word_id, 'word_english_meaning', true));
    }

    return $translation;
}

function ll_tools_wordset_editor_get_display_text(int $word_id): array {
    if (function_exists('ll_tools_word_grid_resolve_display_text')) {
        $display = ll_tools_word_grid_resolve_display_text($word_id);
        return [
            'word_text'        => trim((string) ($display['word_text'] ?? '')),
            'translation_text' => trim((string) ($display['translation_text'] ?? '')),
            'store_in_title'   => !empty($display['store_in_title']),
        ];
    }

    return [
        'word_text'        => trim((string) get_the_title($word_id)),
        'translation_text' => ll_tools_wordset_editor_get_translation($word_id),
        'store_in_title'   => true,
    ];
}

function ll_tools_wordset_editor_add_text_field(array &$fields, string $key, string $label, string $value): void {
    $value = trim($value);
    if ($value === '') {
        return;
    }

    $fields[] = [
        'key'   => sanitize_key($key),
        'label' => $label,
        'value' => $value,
    ];
}

function ll_tools_wordset_editor_get_word_text_fields(int $word_id, array $display_text): array {
    $fields = [];

    ll_tools_wordset_editor_add_text_field(
        $fields,
        'word_text',
        __('Word text', 'll-tools-text-domain'),
        (string) ($display_text['word_text'] ?? '')
    );
    ll_tools_wordset_editor_add_text_field(
        $fields,
        'word_translation',
        __('Translation', 'll-tools-text-domain'),
        (string) ($display_text['translation_text'] ?? '')
    );

    $legacy_meaning = trim((string) get_post_meta($word_id, 'word_english_meaning', true));
    $display_translation = trim((string) ($display_text['translation_text'] ?? ''));
    if ($legacy_meaning !== '' && strcasecmp($legacy_meaning, $display_translation) !== 0) {
        ll_tools_wordset_editor_add_text_field($fields, 'word_english_meaning', __('Legacy meaning', 'll-tools-text-domain'), $legacy_meaning);
    }

    ll_tools_wordset_editor_add_text_field(
        $fields,
        'word_example_sentence',
        __('Example', 'll-tools-text-domain'),
        (string) get_post_meta($word_id, 'word_example_sentence', true)
    );
    ll_tools_wordset_editor_add_text_field(
        $fields,
        'word_example_sentence_translation',
        __('Example translation', 'll-tools-text-domain'),
        (string) get_post_meta($word_id, 'word_example_sentence_translation', true)
    );
    ll_tools_wordset_editor_add_text_field(
        $fields,
        'word_note',
        __('Note', 'll-tools-text-domain'),
        (string) get_post_meta($word_id, 'll_word_usage_note', true)
    );

    $content = trim(wp_strip_all_tags(strip_shortcodes((string) get_post_field('post_content', $word_id))));
    ll_tools_wordset_editor_add_text_field($fields, 'post_content', __('Content', 'll-tools-text-domain'), $content);

    if (function_exists('ll_tools_get_word_specific_wrong_answer_texts')) {
        $wrong_answer_texts = array_values(array_filter(array_map('trim', array_map('strval', (array) ll_tools_get_word_specific_wrong_answer_texts($word_id)))));
        if (!empty($wrong_answer_texts)) {
            ll_tools_wordset_editor_add_text_field($fields, 'specific_wrong_answer_texts', __('Specific wrong answers', 'll-tools-text-domain'), implode(', ', $wrong_answer_texts));
        }
    }

    if (function_exists('ll_tools_get_word_dictionary_entry_id')) {
        $dictionary_entry_id = (int) ll_tools_get_word_dictionary_entry_id($word_id);
        if ($dictionary_entry_id > 0) {
            ll_tools_wordset_editor_add_text_field($fields, 'dictionary_entry', __('Dictionary entry', 'll-tools-text-domain'), (string) get_the_title($dictionary_entry_id));
        }
    }

    if (function_exists('ll_tools_get_internal_review_note')) {
        ll_tools_wordset_editor_add_text_field($fields, 'internal_review_note', __('Review note', 'll-tools-text-domain'), (string) ll_tools_get_internal_review_note($word_id));
    }

    return $fields;
}

function ll_tools_wordset_editor_get_word_metadata_tags(int $word_id, int $wordset_id, array $pos_by_word = []): array {
    $tags = [];
    $pos_entry = isset($pos_by_word[$word_id]) && is_array($pos_by_word[$word_id]) ? $pos_by_word[$word_id] : [];

    if (empty($pos_entry) && function_exists('ll_tools_word_grid_collect_part_of_speech_terms')) {
        $pos_map = ll_tools_word_grid_collect_part_of_speech_terms([$word_id]);
        $pos_entry = isset($pos_map[$word_id]) && is_array($pos_map[$word_id]) ? $pos_map[$word_id] : [];
    }

    $pos_label = trim((string) ($pos_entry['label'] ?? ''));
    if ($pos_label !== '') {
        $tags[] = [
            'key'   => 'part_of_speech',
            'label' => __('POS', 'll-tools-text-domain'),
            'value' => $pos_label,
            'role'  => '',
            'style' => '',
            'html'  => '',
        ];
    }

    $gender_value = trim((string) get_post_meta($word_id, 'll_grammatical_gender', true));
    if ($gender_value !== '') {
        $gender_label = $gender_value;
        $gender_role = '';
        $gender_style = '';
        $gender_html = '';
        if (function_exists('ll_tools_wordset_get_gender_display_data')) {
            $gender_display = ll_tools_wordset_get_gender_display_data($wordset_id, $gender_value);
            $gender_label = (string) ($gender_display['label'] ?? $gender_label);
            $gender_role = (string) ($gender_display['role'] ?? '');
            $gender_style = (string) ($gender_display['style'] ?? '');
            $gender_html = (string) ($gender_display['html'] ?? '');
        } elseif (function_exists('ll_tools_wordset_get_gender_label')) {
            $gender_label = (string) ll_tools_wordset_get_gender_label($wordset_id, $gender_value);
        }
        if ($gender_label === '') {
            $gender_label = $gender_value;
        }

        $tags[] = [
            'key'   => 'grammatical_gender',
            'label' => __('Gender', 'll-tools-text-domain'),
            'value' => $gender_label,
            'role'  => $gender_role,
            'style' => $gender_style,
            'html'  => $gender_html,
        ];
    }

    $plurality_value = trim((string) get_post_meta($word_id, 'll_grammatical_plurality', true));
    if ($plurality_value !== '') {
        $plurality_label = function_exists('ll_tools_wordset_get_plurality_label')
            ? (string) ll_tools_wordset_get_plurality_label($wordset_id, $plurality_value)
            : $plurality_value;
        $tags[] = [
            'key'   => 'grammatical_plurality',
            'label' => __('Plurality', 'll-tools-text-domain'),
            'value' => $plurality_label !== '' ? $plurality_label : $plurality_value,
            'role'  => '',
            'style' => '',
            'html'  => '',
        ];
    }

    $verb_tense_value = trim((string) get_post_meta($word_id, 'll_verb_tense', true));
    if ($verb_tense_value !== '') {
        $verb_tense_label = function_exists('ll_tools_wordset_get_verb_tense_label')
            ? (string) ll_tools_wordset_get_verb_tense_label($wordset_id, $verb_tense_value)
            : $verb_tense_value;
        $tags[] = [
            'key'   => 'verb_tense',
            'label' => __('Tense', 'll-tools-text-domain'),
            'value' => $verb_tense_label !== '' ? $verb_tense_label : $verb_tense_value,
            'role'  => '',
            'style' => '',
            'html'  => '',
        ];
    }

    $verb_mood_value = trim((string) get_post_meta($word_id, 'll_verb_mood', true));
    if ($verb_mood_value !== '') {
        $verb_mood_label = function_exists('ll_tools_wordset_get_verb_mood_label')
            ? (string) ll_tools_wordset_get_verb_mood_label($wordset_id, $verb_mood_value)
            : $verb_mood_value;
        $tags[] = [
            'key'   => 'verb_mood',
            'label' => __('Mood', 'll-tools-text-domain'),
            'value' => $verb_mood_label !== '' ? $verb_mood_label : $verb_mood_value,
            'role'  => '',
            'style' => '',
            'html'  => '',
        ];
    }

    return $tags;
}

function ll_tools_wordset_editor_get_image_data(int $word_id): array {
    $fallback = [
        'url'           => '',
        'alt'           => '',
        'width'         => 0,
        'height'        => 0,
        'attachment_id' => 0,
        'word_image_id' => 0,
    ];

    if ($word_id <= 0) {
        return $fallback;
    }

    if (function_exists('ll_tools_get_effective_word_image_data_for_word')) {
        $image_data = ll_tools_get_effective_word_image_data_for_word($word_id, 'thumbnail', true);
        if (is_array($image_data)) {
            return array_merge($fallback, [
                'url'           => (string) ($image_data['url'] ?? ''),
                'alt'           => (string) ($image_data['alt'] ?? ''),
                'width'         => (int) ($image_data['width'] ?? 0),
                'height'        => (int) ($image_data['height'] ?? 0),
                'attachment_id' => (int) ($image_data['attachment_id'] ?? $image_data['id'] ?? 0),
                'word_image_id' => (int) ($image_data['word_image_id'] ?? 0),
            ]);
        }
    }

    $attachment_id = (int) get_post_thumbnail_id($word_id);
    if ($attachment_id <= 0) {
        return $fallback;
    }

    $size_data = wp_get_attachment_image_src($attachment_id, 'thumbnail');
    $url = (string) (wp_get_attachment_image_url($attachment_id, 'thumbnail') ?: '');
    $alt = trim((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true));
    if ($alt === '') {
        $alt = trim((string) get_the_title($word_id));
    }

    return [
        'url'           => $url,
        'alt'           => $alt,
        'width'         => is_array($size_data) ? (int) ($size_data[1] ?? 0) : 0,
        'height'        => is_array($size_data) ? (int) ($size_data[2] ?? 0) : 0,
        'attachment_id' => $attachment_id,
        'word_image_id' => 0,
    ];
}

function ll_tools_wordset_editor_word_has_image(int $word_id): bool {
    if ($word_id <= 0) {
        return false;
    }

    if (function_exists('ll_tools_word_has_effective_image')) {
        return (bool) ll_tools_word_has_effective_image($word_id, true);
    }

    return has_post_thumbnail($word_id);
}

function ll_tools_wordset_editor_hydrate_display_rows(array $rows, int $wordset_id): array {
    $word_ids = ll_tools_wordset_editor_normalize_word_ids(wp_list_pluck($rows, 'id'));
    $part_of_speech_by_word = function_exists('ll_tools_word_grid_collect_part_of_speech_terms')
        ? ll_tools_word_grid_collect_part_of_speech_terms($word_ids)
        : [];

    foreach ($rows as &$row) {
        $word_id = (int) ($row['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $display_text = ll_tools_wordset_editor_get_display_text($word_id);
        $title = (string) ($display_text['word_text'] ?? '');
        $translation = (string) ($display_text['translation_text'] ?? '');
        if ($title === '') {
            $title = get_the_title($word_id);
        }

        $image_data = ll_tools_wordset_editor_get_image_data($word_id);
        $has_image = !empty($row['has_image']);
        if (!$has_image && (string) ($image_data['url'] ?? '') !== '') {
            $has_image = true;
        }

        $row['title'] = $title;
        $row['translation'] = $translation;
        $row['text_fields'] = ll_tools_wordset_editor_get_word_text_fields($word_id, $display_text);
        $row['metadata_tags'] = ll_tools_wordset_editor_get_word_metadata_tags($word_id, $wordset_id, $part_of_speech_by_word);
        $row['has_image'] = $has_image;
        $row['image'] = $image_data;
        $row['edit_url'] = get_edit_post_link($word_id, '');
    }
    unset($row);

    return $rows;
}

function ll_tools_wordset_editor_audio_url_from_path(string $audio_path): string {
    $audio_path = trim($audio_path);
    if ($audio_path === '') {
        return '';
    }

    if (function_exists('ll_tools_word_grid_audio_url_from_path')) {
        return (string) ll_tools_word_grid_audio_url_from_path($audio_path);
    }

    if (function_exists('ll_tools_resolve_audio_file_url')) {
        return (string) ll_tools_resolve_audio_file_url($audio_path);
    }

    return (strpos($audio_path, 'http') === 0) ? $audio_path : site_url($audio_path);
}

function ll_tools_wordset_editor_get_audio_counts(array $word_ids): array {
    global $wpdb;

    $word_ids = ll_tools_wordset_editor_normalize_word_ids($word_ids);
    if (empty($word_ids)) {
        return [];
    }

    $counts = [];
    foreach ($word_ids as $word_id) {
        $counts[$word_id] = [
            'published' => 0,
            'total'     => 0,
        ];
    }

    $placeholders = implode(',', array_fill(0, count($word_ids), '%d'));
    $sql = "
        SELECT p.post_parent AS word_id, p.post_status, COUNT(*) AS total
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->postmeta} pm
            ON pm.post_id = p.ID
           AND pm.meta_key = %s
           AND pm.meta_value <> ''
        WHERE p.post_type = %s
          AND p.post_status <> %s
          AND p.post_parent IN ({$placeholders})
        GROUP BY p.post_parent, p.post_status
    ";
    $params = array_merge(['audio_file_path', 'word_audio', 'trash'], $word_ids);
    $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);

    foreach ((array) $rows as $row) {
        $word_id = (int) ($row['word_id'] ?? 0);
        if ($word_id <= 0 || !isset($counts[$word_id])) {
            continue;
        }
        $total = (int) ($row['total'] ?? 0);
        $counts[$word_id]['total'] += $total;
        if ((string) ($row['post_status'] ?? '') === 'publish') {
            $counts[$word_id]['published'] += $total;
        }
    }

    return $counts;
}

function ll_tools_wordset_editor_get_recording_transcription_mode(int $wordset_id): string {
    if ($wordset_id > 0 && function_exists('ll_tools_get_wordset_recording_transcription_mode')) {
        return (string) ll_tools_get_wordset_recording_transcription_mode([$wordset_id], true);
    }

    return 'ipa';
}

function ll_tools_wordset_editor_get_recording_transcription_label(int $wordset_id): string {
    if ($wordset_id > 0 && function_exists('ll_tools_get_wordset_recording_transcription_config')) {
        $config = ll_tools_get_wordset_recording_transcription_config([$wordset_id], true);
        $label = trim((string) ($config['label'] ?? ''));
        if ($label !== '') {
            return $label;
        }
    }

    return __('IPA', 'll-tools-text-domain');
}

function ll_tools_wordset_editor_recording_transcription_enabled(int $wordset_id): bool {
    $mode = ll_tools_wordset_editor_get_recording_transcription_mode($wordset_id);
    return function_exists('ll_tools_wordset_recording_transcription_mode_is_enabled')
        ? ll_tools_wordset_recording_transcription_mode_is_enabled($mode)
        : ($mode !== 'disabled');
}

function ll_tools_wordset_editor_expand_category_filter_ids_for_query(array $category_ids, int $wordset_id): array {
    $expanded = [];
    foreach (ll_tools_wordset_editor_normalize_word_ids($category_ids) as $category_id) {
        if (function_exists('ll_tools_get_vocab_lesson_category_meta_candidates')) {
            foreach ((array) ll_tools_get_vocab_lesson_category_meta_candidates($category_id, $wordset_id) as $candidate_id) {
                $candidate_id = (int) $candidate_id;
                if ($candidate_id > 0) {
                    $expanded[$candidate_id] = true;
                }
            }
            continue;
        }

        $expanded[$category_id] = true;

        if (function_exists('ll_tools_get_effective_category_id_for_wordset')) {
            $effective_category_id = (int) ll_tools_get_effective_category_id_for_wordset($category_id, $wordset_id, false);
            if ($effective_category_id > 0) {
                $expanded[$effective_category_id] = true;
            }
        }

        if (function_exists('ll_tools_get_category_isolation_source_id')) {
            $source_category_id = (int) ll_tools_get_category_isolation_source_id($category_id);
            if ($source_category_id > 0) {
                $expanded[$source_category_id] = true;
            }
        }
    }

    return array_map('intval', array_keys($expanded));
}

function ll_tools_wordset_editor_normalize_recording_ipa(string $recording_ipa, string $transcription_mode): string {
    $recording_ipa = trim($recording_ipa);
    if ($recording_ipa === '') {
        return '';
    }

    return function_exists('ll_tools_word_grid_normalize_ipa_output')
        ? ll_tools_word_grid_normalize_ipa_output($recording_ipa, $transcription_mode)
        : $recording_ipa;
}

function ll_tools_wordset_editor_get_recordings_for_word_ids(array $word_ids, int $wordset_id = 0): array {
    $word_ids = ll_tools_wordset_editor_normalize_word_ids($word_ids);
    if (empty($word_ids)) {
        return [];
    }

    $transcription_mode = ll_tools_wordset_editor_get_recording_transcription_mode($wordset_id);
    $transcription_enabled = ll_tools_wordset_editor_recording_transcription_enabled($wordset_id);

    $recordings = get_posts([
        'post_type'      => 'word_audio',
        'post_status'    => ['publish', 'draft', 'pending', 'private'],
        'post_parent__in' => $word_ids,
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'no_found_rows'  => true,
    ]);

    $by_word = [];
    foreach ($word_ids as $word_id) {
        $by_word[$word_id] = [];
    }

    foreach ($recordings as $recording) {
        if (!($recording instanceof WP_Post)) {
            continue;
        }
        $word_id = (int) $recording->post_parent;
        if ($word_id <= 0 || !isset($by_word[$word_id])) {
            continue;
        }

        $type_terms = wp_get_post_terms((int) $recording->ID, 'recording_type');
        $type_labels = [];
        $type_slugs = [];
        if (!is_wp_error($type_terms)) {
            foreach ((array) $type_terms as $type_term) {
                if ($type_term instanceof WP_Term) {
                    $type_labels[] = (string) $type_term->name;
                    $type_slugs[] = (string) $type_term->slug;
                }
            }
        }

        $file_path = (string) get_post_meta((int) $recording->ID, 'audio_file_path', true);
        $recording_ipa = $transcription_enabled
            ? ll_tools_wordset_editor_normalize_recording_ipa(
                (string) get_post_meta((int) $recording->ID, 'recording_ipa', true),
                $transcription_mode
            )
            : '';
        $by_word[$word_id][] = [
            'id'                    => (int) $recording->ID,
            'title'                 => (string) $recording->post_title,
            'status'                => (string) $recording->post_status,
            'word_id'               => $word_id,
            'type_labels'           => $type_labels,
            'type_slugs'            => $type_slugs,
            'file_path'             => $file_path,
            'audio_url'             => ll_tools_wordset_editor_audio_url_from_path($file_path),
            'recording_text'        => trim((string) get_post_meta((int) $recording->ID, 'recording_text', true)),
            'recording_translation' => trim((string) get_post_meta((int) $recording->ID, 'recording_translation', true)),
            'recording_ipa'         => $recording_ipa,
        ];
    }

    return $by_word;
}

function ll_tools_wordset_editor_word_requires_audio(int $word_id): bool {
    return function_exists('ll_word_requires_audio_to_publish') ? (bool) ll_word_requires_audio_to_publish($word_id) : true;
}

function ll_tools_wordset_editor_get_all_word_ids(int $wordset_id): array {
    return ll_tools_wordset_editor_get_word_ids($wordset_id);
}

function ll_tools_wordset_editor_get_word_query_args(int $wordset_id, array $filters = [], array $options = []): array {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return [];
    }

    $post_status = ['publish', 'draft', 'pending', 'private', 'future'];
    $status_filter = sanitize_key((string) ($filters['status'] ?? ''));
    if ($status_filter !== '' && in_array($status_filter, ['publish', 'draft', 'pending', 'private'], true)) {
        $post_status = [$status_filter];
    }

    $tax_query = [
        [
            'taxonomy' => 'wordset',
            'field'    => 'term_id',
            'terms'    => [$wordset_id],
        ],
    ];

    $category_filter_ids = ll_tools_wordset_editor_get_filter_category_ids($filters);
    if (!empty($category_filter_ids)) {
        $category_query_ids = ll_tools_wordset_editor_expand_category_filter_ids_for_query($category_filter_ids, $wordset_id);
        if (empty($category_query_ids)) {
            return [];
        }
        $tax_query[] = [
            'taxonomy' => 'word-category',
            'field'    => 'term_id',
            'terms'    => $category_query_ids,
            'operator' => 'IN',
        ];
    }

    $per_page = isset($options['posts_per_page']) ? (int) $options['posts_per_page'] : -1;
    $paged = max(1, (int) ($options['paged'] ?? ($filters['paged'] ?? 1)));
    $sort = sanitize_key((string) ($filters['sort'] ?? 'word'));
    $dir = ((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';

    return [
        'post_type'      => 'words',
        'post_status'    => $post_status,
        'posts_per_page' => $per_page,
        'paged'          => $paged,
        'fields'         => 'ids',
        'orderby'        => $sort === 'word' ? 'title' : 'title',
        'order'          => $dir,
        'no_found_rows'  => array_key_exists('no_found_rows', $options) ? (bool) $options['no_found_rows'] : true,
        'tax_query'      => $tax_query,
    ];
}

function ll_tools_wordset_editor_query_word_ids(int $wordset_id, array $filters = [], array $options = []): array {
    $query_args = ll_tools_wordset_editor_get_word_query_args($wordset_id, $filters, $options);
    if (empty($query_args)) {
        return [
            'ids'   => [],
            'total' => 0,
        ];
    }

    $query = new WP_Query($query_args);
    $ids = ll_tools_wordset_editor_normalize_word_ids($query->posts);
    $total = empty($query_args['no_found_rows']) ? (int) $query->found_posts : count($ids);

    return [
        'ids'   => $ids,
        'total' => $total,
    ];
}

function ll_tools_wordset_editor_get_word_ids(int $wordset_id, array $filters = []): array {
    $result = ll_tools_wordset_editor_query_word_ids($wordset_id, $filters, [
        'posts_per_page' => -1,
        'no_found_rows'  => true,
    ]);

    return (array) ($result['ids'] ?? []);
}

function ll_tools_wordset_editor_collect_category_filter_ids($raw, array &$ids): void {
    if (is_array($raw)) {
        foreach ($raw as $value) {
            ll_tools_wordset_editor_collect_category_filter_ids($value, $ids);
        }
        return;
    }

    if (is_string($raw)) {
        $raw = wp_unslash($raw);
        $parts = preg_split('/[\s,]+/', $raw);
        if (is_array($parts) && count($parts) > 1) {
            foreach ($parts as $part) {
                ll_tools_wordset_editor_collect_category_filter_ids($part, $ids);
            }
            return;
        }
    }

    $id = absint($raw);
    if ($id > 0) {
        $ids[] = $id;
    }
}

function ll_tools_wordset_editor_normalize_category_filter_ids($raw): array {
    $ids = [];
    ll_tools_wordset_editor_collect_category_filter_ids($raw, $ids);

    return function_exists('ll_tools_word_grid_normalize_category_id_list')
        ? ll_tools_word_grid_normalize_category_id_list($ids)
        : array_values(array_unique(array_filter(array_map('absint', $ids))));
}

function ll_tools_wordset_editor_get_filter_category_ids(array $filters): array {
    if (array_key_exists('categories', $filters)) {
        $category_ids = ll_tools_wordset_editor_normalize_category_filter_ids($filters['categories']);
        if (!empty($category_ids)) {
            return $category_ids;
        }
    }
    if (array_key_exists('category_ids', $filters)) {
        $category_ids = ll_tools_wordset_editor_normalize_category_filter_ids($filters['category_ids']);
        if (!empty($category_ids)) {
            return $category_ids;
        }
    }

    return ll_tools_wordset_editor_normalize_category_filter_ids($filters['category'] ?? []);
}

function ll_tools_wordset_editor_get_filters_from_source(array $source): array {
    $filters = [
        'q'          => '',
        'exact'      => false,
        'category'   => 0,
        'categories' => [],
        'category_state' => '',
        'status'     => '',
        'image'      => '',
        'recording'  => '',
        'split'      => false,
        'sort'       => 'word',
        'dir'        => 'asc',
        'paged'      => 1,
    ];

    if (isset($source['ll_editor_q'])) {
        $filters['q'] = sanitize_text_field(wp_unslash((string) $source['ll_editor_q']));
    }
    if (isset($source['ll_editor_exact'])) {
        $exact = strtolower(sanitize_text_field(wp_unslash((string) $source['ll_editor_exact'])));
        $filters['exact'] = !in_array($exact, ['', '0', 'false', 'no', 'off'], true);
    }
    if (isset($source['ll_editor_category'])) {
        $category_ids = ll_tools_wordset_editor_normalize_category_filter_ids($source['ll_editor_category']);
        $filters['categories'] = $category_ids;
        $filters['category'] = (int) ($category_ids[0] ?? 0);
    }
    if (isset($source['ll_editor_category_state'])) {
        $category_state = sanitize_key(wp_unslash((string) $source['ll_editor_category_state']));
        if ($category_state === ll_tools_wordset_editor_uncategorized_filter_value()) {
            $filters['category_state'] = $category_state;
            $filters['categories'] = [];
            $filters['category'] = 0;
        }
    }
    if (isset($source['ll_editor_status'])) {
        $status = sanitize_key(wp_unslash((string) $source['ll_editor_status']));
        $filters['status'] = in_array($status, ['publish', 'draft', 'pending', 'private'], true) ? $status : '';
    }
    if (isset($source['ll_editor_image'])) {
        $image = sanitize_key(wp_unslash((string) $source['ll_editor_image']));
        $filters['image'] = in_array($image, ['has', 'missing'], true) ? $image : '';
    }
    if (isset($source['ll_editor_recording'])) {
        $recording = sanitize_key(wp_unslash((string) $source['ll_editor_recording']));
        if ($recording === 'none') {
            $recording = 'missing';
        }
        $filters['recording'] = in_array($recording, ['has', 'missing'], true) ? $recording : '';
    }
    if (isset($source['ll_editor_split_category'])) {
        $split = strtolower(sanitize_text_field(wp_unslash((string) $source['ll_editor_split_category'])));
        $filters['split'] = !in_array($split, ['', '0', 'false', 'no', 'off'], true);
    }
    if (isset($source['ll_editor_sort'])) {
        $sort = sanitize_key(wp_unslash((string) $source['ll_editor_sort']));
        $filters['sort'] = in_array($sort, ['word', 'translation', 'category', 'status', 'image', 'recording'], true) ? $sort : 'word';
    }
    if (isset($source['ll_editor_dir'])) {
        $dir = strtolower(sanitize_key(wp_unslash((string) $source['ll_editor_dir'])));
        $filters['dir'] = $dir === 'desc' ? 'desc' : 'asc';
    }
    if (isset($source['ll_editor_page'])) {
        $filters['paged'] = max(1, absint(wp_unslash((string) $source['ll_editor_page'])));
    }

    return $filters;
}

function ll_tools_wordset_editor_get_filters(): array {
    return ll_tools_wordset_editor_get_filters_from_source($_GET);
}

function ll_tools_wordset_editor_filter_query_args_from_filters(array $filters): array {
    $args = [];

    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        $args['ll_editor_q'] = $q;
    }

    if (!empty($filters['exact'])) {
        $args['ll_editor_exact'] = '1';
    }

    if (!empty($filters['split'])) {
        $args['ll_editor_split_category'] = '1';
    }

    $category_ids = ll_tools_wordset_editor_get_filter_category_ids($filters);
    $category_state = sanitize_key((string) ($filters['category_state'] ?? ''));
    if ($category_state === ll_tools_wordset_editor_uncategorized_filter_value()) {
        $args['ll_editor_category_state'] = $category_state;
    } else {
        if (count($category_ids) === 1) {
            $args['ll_editor_category'] = (int) $category_ids[0];
        } elseif (count($category_ids) > 1) {
            $args['ll_editor_category'] = $category_ids;
        }
    }

    foreach ([
        'status' => 'll_editor_status',
        'image' => 'll_editor_image',
        'recording' => 'll_editor_recording',
    ] as $filter_key => $query_key) {
        $value = sanitize_key((string) ($filters[$filter_key] ?? ''));
        if ($filter_key === 'recording' && $value === 'none') {
            $value = 'missing';
        }
        if ($value !== '') {
            $args[$query_key] = $value;
        }
    }

    $sort = sanitize_key((string) ($filters['sort'] ?? 'word'));
    if ($sort !== '' && $sort !== 'word') {
        $args['ll_editor_sort'] = $sort;
    }

    $dir = ((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
    if ($dir === 'desc') {
        $args['ll_editor_dir'] = $dir;
    }

    return $args;
}

function ll_tools_wordset_editor_filter_query_args_from_source(array $source): array {
    return ll_tools_wordset_editor_filter_query_args_from_filters(ll_tools_wordset_editor_get_filters_from_source($source));
}

function ll_tools_wordset_editor_filter_preset_from_filters(array $filters): array {
    $recording = sanitize_key((string) ($filters['recording'] ?? ''));
    if ($recording === 'none') {
        $recording = 'missing';
    }

    return [
        'q'         => (string) ($filters['q'] ?? ''),
        'exact'     => !empty($filters['exact']),
        'category'  => ll_tools_wordset_editor_get_filter_category_ids($filters),
        'category_state' => sanitize_key((string) ($filters['category_state'] ?? '')),
        'status'    => sanitize_key((string) ($filters['status'] ?? '')),
        'image'     => sanitize_key((string) ($filters['image'] ?? '')),
        'recording' => $recording,
        'sort'      => sanitize_key((string) ($filters['sort'] ?? 'word')),
        'dir'       => ((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc',
    ];
}

function ll_tools_wordset_editor_get_saved_filter_store(int $user_id = 0): array {
    $user_id = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    if ($user_id <= 0) {
        return [];
    }

    $store = get_user_meta($user_id, LL_TOOLS_WORDSET_EDITOR_SAVED_FILTERS_META, true);
    return is_array($store) ? $store : [];
}

function ll_tools_wordset_editor_save_filter_store(array $store, int $user_id = 0): void {
    $user_id = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    if ($user_id <= 0) {
        return;
    }

    update_user_meta($user_id, LL_TOOLS_WORDSET_EDITOR_SAVED_FILTERS_META, $store);
}

function ll_tools_wordset_editor_get_saved_filters(int $wordset_id, int $user_id = 0): array {
    $wordset_id = (int) $wordset_id;
    $store = ll_tools_wordset_editor_get_saved_filter_store($user_id);
    $rows = isset($store[$wordset_id]) && is_array($store[$wordset_id]) ? array_values($store[$wordset_id]) : [];
    usort($rows, static function (array $left, array $right): int {
        return strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? ''));
    });

    return $rows;
}

function ll_tools_wordset_editor_save_filter_preset(int $wordset_id, string $name, array $filters, int $user_id = 0): string {
    $wordset_id = (int) $wordset_id;
    $name = trim(sanitize_text_field($name));
    if ($wordset_id <= 0 || $name === '') {
        return '';
    }

    $store = ll_tools_wordset_editor_get_saved_filter_store($user_id);
    $rows = isset($store[$wordset_id]) && is_array($store[$wordset_id]) ? array_values($store[$wordset_id]) : [];
    $rows = array_values(array_filter($rows, static function (array $row) use ($name): bool {
        return strcasecmp((string) ($row['name'] ?? ''), $name) !== 0;
    }));

    $preset_id = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('ll-we-filter-', true);
    array_unshift($rows, [
        'id'         => $preset_id,
        'name'       => $name,
        'filters'    => ll_tools_wordset_editor_filter_preset_from_filters($filters),
        'created_at' => current_time('mysql'),
    ]);

    $store[$wordset_id] = array_slice($rows, 0, 12);
    ll_tools_wordset_editor_save_filter_store($store, $user_id);

    return $preset_id;
}

function ll_tools_wordset_editor_delete_filter_preset(int $wordset_id, string $preset_id, int $user_id = 0): bool {
    $wordset_id = (int) $wordset_id;
    $preset_id = sanitize_text_field($preset_id);
    if ($wordset_id <= 0 || $preset_id === '') {
        return false;
    }

    $store = ll_tools_wordset_editor_get_saved_filter_store($user_id);
    $rows = isset($store[$wordset_id]) && is_array($store[$wordset_id]) ? array_values($store[$wordset_id]) : [];
    $before = count($rows);
    $rows = array_values(array_filter($rows, static function (array $row) use ($preset_id): bool {
        return (string) ($row['id'] ?? '') !== $preset_id;
    }));

    $store[$wordset_id] = $rows;
    ll_tools_wordset_editor_save_filter_store($store, $user_id);

    return count($rows) !== $before;
}

function ll_tools_wordset_editor_filter_hidden_inputs(array $filters): string {
    $fields = [
        'll_editor_q'         => (string) ($filters['q'] ?? ''),
        'll_editor_category_state' => (string) ($filters['category_state'] ?? ''),
        'll_editor_status'    => (string) ($filters['status'] ?? ''),
        'll_editor_image'     => (string) ($filters['image'] ?? ''),
        'll_editor_recording' => (string) ($filters['recording'] ?? ''),
        'll_editor_sort'      => (string) ($filters['sort'] ?? 'word'),
        'll_editor_dir'       => (string) ($filters['dir'] ?? 'asc'),
    ];

    $html = '';
    foreach (ll_tools_wordset_editor_get_filter_category_ids($filters) as $category_id) {
        $html .= '<input type="hidden" name="ll_editor_category[]" value="' . esc_attr((string) $category_id) . '" />' . "\n";
    }
    if (!empty($filters['exact'])) {
        $html .= '<input type="hidden" name="ll_editor_exact" value="1" />' . "\n";
    }
    if (!empty($filters['split'])) {
        $html .= '<input type="hidden" name="ll_editor_split_category" value="1" />' . "\n";
    }
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" />' . "\n";
    }

    return $html;
}

function ll_tools_wordset_editor_nonce_input(int $wordset_id): string {
    return '<input type="hidden" name="ll_wordset_manager_editor_nonce" value="' . esc_attr(wp_create_nonce('ll_wordset_manager_editor_' . (int) $wordset_id)) . '" />';
}

function ll_tools_wordset_editor_compare_values($left, $right): int {
    if (is_bool($left) || is_bool($right) || is_numeric($left) || is_numeric($right)) {
        return ((int) $left) <=> ((int) $right);
    }

    $left = (string) $left;
    $right = (string) $right;
    if (function_exists('ll_tools_locale_compare_strings')) {
        return ll_tools_locale_compare_strings($left, $right);
    }

    return strnatcasecmp($left, $right);
}

function ll_tools_wordset_editor_sort_rows(array $rows, array $filters, bool $word_sort_uses_post_titles = true): array {
    $sort = sanitize_key((string) ($filters['sort'] ?? 'word'));
    $dir = ((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
    $value_for = static function (array $row) use ($sort, $word_sort_uses_post_titles) {
        if ($sort === 'translation') {
            return (string) ($row['translation'] ?? '');
        }
        if ($sort === 'category') {
            return implode(' ', (array) ($row['selected_category_labels'] ?? []));
        }
        if ($sort === 'status') {
            return (string) ($row['status'] ?? '');
        }
        if ($sort === 'image') {
            return !empty($row['has_image']) ? 1 : 0;
        }
        if ($sort === 'recording') {
            return (int) ($row['published_audio_count'] ?? 0);
        }
        if (!$word_sort_uses_post_titles) {
            $translation = trim((string) ($row['translation'] ?? ''));
            if ($translation !== '') {
                return $translation;
            }
        }

        return (string) ($row['title'] ?? '');
    };

    usort($rows, static function (array $left, array $right) use ($value_for, $dir): int {
        $comparison = ll_tools_wordset_editor_compare_values($value_for($left), $value_for($right));
        if ($comparison === 0) {
            $comparison = ll_tools_wordset_editor_compare_values((string) ($left['title'] ?? ''), (string) ($right['title'] ?? ''));
        }
        return $dir === 'desc' ? -$comparison : $comparison;
    });

    return $rows;
}

function ll_tools_wordset_editor_word_sort_uses_post_titles(int $wordset_id, array $category_rows): bool {
    if ($wordset_id <= 0) {
        return true;
    }

    if (
        function_exists('ll_tools_get_wordset_title_language_role')
        && ll_tools_get_wordset_title_language_role([$wordset_id], true) !== 'target'
    ) {
        return false;
    }

    if (empty($category_rows) && function_exists('ll_tools_word_grid_get_category_editor_rows')) {
        $category_rows = ll_tools_word_grid_get_category_editor_rows($wordset_id);
    }

    if (!function_exists('ll_tools_get_category_quiz_config')) {
        return true;
    }

    foreach ($category_rows as $category_row) {
        $category_id = (int) ($category_row['id'] ?? 0);
        if ($category_id <= 0) {
            continue;
        }

        $quiz_config = ll_tools_get_category_quiz_config($category_id);
        $option_type = sanitize_key((string) ($quiz_config['option_type'] ?? ''));
        if ((function_exists('ll_tools_quiz_option_type_uses_translation_label') && ll_tools_quiz_option_type_uses_translation_label($option_type))
            || in_array($option_type, ['image_text_translation', 'text_translation', 'text_audio'], true)
        ) {
            return false;
        }
    }

    return true;
}

function ll_tools_wordset_editor_can_use_paged_query(array $filters, int $wordset_id = 0, array $category_rows = []): bool {
    return $wordset_id > 0;
}

function ll_tools_wordset_editor_requires_filtered_sql(array $filters, int $wordset_id, array $category_rows): bool {
    $search = ll_tools_wordset_editor_normalize_search_text(
        (string) ($filters['q'] ?? ''),
        !empty($filters['exact'])
    );
    if ($search !== '' || !empty(ll_tools_wordset_editor_get_filter_category_ids($filters))) {
        return true;
    }

    foreach (['image', 'recording', 'category_state'] as $filter_key) {
        if (sanitize_key((string) ($filters[$filter_key] ?? '')) !== '') {
            return true;
        }
    }

    $sort = sanitize_key((string) ($filters['sort'] ?? 'word'));
    return ($sort !== '' && $sort !== 'word')
        || !ll_tools_wordset_editor_word_sort_uses_post_titles($wordset_id, $category_rows);
}

function ll_tools_wordset_editor_get_term_taxonomy_ids(string $taxonomy, array $term_ids): array {
    global $wpdb;

    $term_ids = ll_tools_wordset_editor_normalize_word_ids($term_ids);
    $taxonomy = sanitize_key($taxonomy);
    if ($taxonomy === '' || empty($term_ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($term_ids), '%d'));
    $sql = $wpdb->prepare(
        "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND term_id IN ({$placeholders})",
        array_merge([$taxonomy], $term_ids)
    );

    return ll_tools_wordset_editor_normalize_word_ids((array) $wpdb->get_col($sql));
}

function ll_tools_wordset_editor_base_count_sql(int $wordset_id, array $filters, array &$params): string {
    global $wpdb;

    $query_args = ll_tools_wordset_editor_get_word_query_args($wordset_id, $filters, [
        'posts_per_page' => 1,
        'no_found_rows'  => true,
    ]);
    if (empty($query_args)) {
        return '';
    }

    $post_statuses = array_values(array_filter((array) ($query_args['post_status'] ?? []), 'is_string'));
    if (empty($post_statuses)) {
        return '';
    }

    $wordset_tt_ids = ll_tools_wordset_editor_get_term_taxonomy_ids('wordset', [$wordset_id]);
    if (empty($wordset_tt_ids)) {
        return '';
    }

    $params = $wordset_tt_ids;
    $status_placeholders = implode(',', array_fill(0, count($post_statuses), '%s'));
    $wordset_placeholders = implode(',', array_fill(0, count($wordset_tt_ids), '%d'));

    $sql = "
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} tr_wordset
            ON tr_wordset.object_id = p.ID
           AND tr_wordset.term_taxonomy_id IN ({$wordset_placeholders})
    ";

    $category_filter_ids = ll_tools_wordset_editor_get_filter_category_ids($filters);
    if (!empty($category_filter_ids)) {
        $category_query_ids = ll_tools_wordset_editor_expand_category_filter_ids_for_query($category_filter_ids, $wordset_id);
        if (empty($category_query_ids)) {
            return '';
        }
        $category_tt_ids = ll_tools_wordset_editor_get_term_taxonomy_ids('word-category', $category_query_ids);
        if (empty($category_tt_ids)) {
            return '';
        }
        $category_placeholders = implode(',', array_fill(0, count($category_tt_ids), '%d'));
        $sql .= "
        INNER JOIN {$wpdb->term_relationships} tr_category
            ON tr_category.object_id = p.ID
           AND tr_category.term_taxonomy_id IN ({$category_placeholders})
        ";
        $params = array_merge($params, $category_tt_ids);
    }

    $sql .= "
        WHERE p.post_type = %s
          AND p.post_status IN ({$status_placeholders})
    ";

    $params = array_merge($params, ['words'], $post_statuses);

    return $sql;
}

function ll_tools_wordset_editor_get_image_aggregate_epoch(): string {
    $epoch = trim((string) get_option('ll_tools_wordset_editor_image_aggregate_epoch', '1'));
    return $epoch !== '' ? $epoch : '1';
}

function ll_tools_wordset_editor_new_image_aggregate_epoch(): string {
    $uuid = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('', true);
    return sprintf('%.6F-%s', microtime(true), $uuid);
}

function ll_tools_wordset_editor_get_image_aggregate_mutation_state(): array {
    $state = $GLOBALS['ll_tools_wordset_editor_image_aggregate_mutation_state'] ?? null;
    if (!is_array($state)) {
        $state = [
            'dirty'        => false,
            'revision'     => 0,
            'epoch_bumped' => false,
            'finalizer_registered' => false,
        ];
        $GLOBALS['ll_tools_wordset_editor_image_aggregate_mutation_state'] = $state;
    }

    return $state;
}

function ll_tools_wordset_editor_finalize_image_aggregate_epoch(): void {
    update_option(
        'll_tools_wordset_editor_image_aggregate_epoch',
        ll_tools_wordset_editor_new_image_aggregate_epoch(),
        false
    );
}

function ll_tools_wordset_editor_mark_image_aggregate_dirty(): void {
    $state = ll_tools_wordset_editor_get_image_aggregate_mutation_state();
    $state['dirty'] = true;
    $state['revision'] = max(0, (int) ($state['revision'] ?? 0)) + 1;
    if (empty($state['epoch_bumped'])) {
        update_option(
            'll_tools_wordset_editor_image_aggregate_epoch',
            ll_tools_wordset_editor_new_image_aggregate_epoch(),
            false
        );
        $state['epoch_bumped'] = true;
    }
    if (empty($state['finalizer_registered'])) {
        add_action('shutdown', 'll_tools_wordset_editor_finalize_image_aggregate_epoch', PHP_INT_MAX, 0);
        $state['finalizer_registered'] = true;
    }
    $GLOBALS['ll_tools_wordset_editor_image_aggregate_mutation_state'] = $state;
}

function ll_tools_wordset_editor_maybe_bump_image_aggregate_epoch($meta_id, int $object_id, string $meta_key): void {
    $word_meta_keys = [
        '_ll_autopicked_image_id',
        'll_word_target_text',
        'll_word_translations',
        'word_translation',
        'word_english_meaning',
        'word_example_sentence',
        'word_example_sentence_translation',
        'll_word_usage_note',
        '_ll_specific_wrong_answer_texts',
        '_ll_tools_internal_review_note',
        'll_grammatical_gender',
        'll_grammatical_plurality',
        'll_verb_tense',
        'll_verb_mood',
        'll_dictionary_entry_id',
    ];
    $owner_meta_key = defined('LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY')
        ? (string) LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY
        : 'll_wordset_owner_id';
    $source_meta_key = defined('LL_TOOLS_WORD_IMAGE_ISOLATION_SOURCE_META_KEY')
        ? (string) LL_TOOLS_WORD_IMAGE_ISOLATION_SOURCE_META_KEY
        : 'll_word_image_isolation_source_id';
    if (!in_array($meta_key, array_merge([
        '_thumbnail_id',
        'audio_file_path',
        $owner_meta_key,
        $source_meta_key,
    ], $word_meta_keys), true)) {
        return;
    }

    $post_type = (string) get_post_type($object_id);
    if ($meta_key === '_thumbnail_id' && !in_array($post_type, ['words', 'word_images'], true)) {
        return;
    }
    if (in_array($meta_key, $word_meta_keys, true) && $post_type !== 'words') {
        return;
    }
    if ($meta_key === 'audio_file_path' && $post_type !== 'word_audio') {
        return;
    }
    if (in_array($meta_key, [$owner_meta_key, $source_meta_key], true) && $post_type !== 'word_images') {
        return;
    }

    ll_tools_wordset_editor_mark_image_aggregate_dirty();
}
add_action('added_post_meta', 'll_tools_wordset_editor_maybe_bump_image_aggregate_epoch', 10, 3);
add_action('updated_post_meta', 'll_tools_wordset_editor_maybe_bump_image_aggregate_epoch', 10, 3);
add_action('deleted_post_meta', 'll_tools_wordset_editor_maybe_bump_image_aggregate_epoch', 10, 3);

function ll_tools_wordset_editor_maybe_bump_image_aggregate_for_post(int $post_id, $post = null): void {
    $post_type = $post instanceof WP_Post ? (string) $post->post_type : (string) get_post_type($post_id);
    if (in_array($post_type, ['words', 'word_audio', 'word_images', 'll_dictionary_entry'], true)) {
        ll_tools_wordset_editor_mark_image_aggregate_dirty();
    }
}
add_action('save_post', 'll_tools_wordset_editor_maybe_bump_image_aggregate_for_post', 20, 2);
add_action('before_delete_post', 'll_tools_wordset_editor_maybe_bump_image_aggregate_for_post', 20, 2);

function ll_tools_wordset_editor_maybe_bump_image_aggregate_for_terms(
    int $object_id,
    $terms,
    array $term_taxonomy_ids,
    string $taxonomy
): void {
    if (
        in_array($taxonomy, ['wordset', 'word-category', 'part_of_speech'], true)
        && get_post_type($object_id) === 'words'
    ) {
        ll_tools_wordset_editor_mark_image_aggregate_dirty();
    }
}
add_action('set_object_terms', 'll_tools_wordset_editor_maybe_bump_image_aggregate_for_terms', 20, 4);

function ll_tools_wordset_editor_bump_image_aggregate_for_term_meta($meta_id, int $term_id, string $meta_key): void {
    $term = get_term($term_id);
    if (
        $term instanceof WP_Term
        && in_array((string) $term->taxonomy, ['wordset', 'word-category', 'part_of_speech'], true)
    ) {
        ll_tools_wordset_editor_mark_image_aggregate_dirty();
    }
}
add_action('added_term_meta', 'll_tools_wordset_editor_bump_image_aggregate_for_term_meta', 20, 3);
add_action('updated_term_meta', 'll_tools_wordset_editor_bump_image_aggregate_for_term_meta', 20, 3);
add_action('deleted_term_meta', 'll_tools_wordset_editor_bump_image_aggregate_for_term_meta', 20, 3);
foreach (['wordset', 'word-category', 'part_of_speech'] as $ll_tools_wordset_editor_aggregate_taxonomy) {
    add_action('created_' . $ll_tools_wordset_editor_aggregate_taxonomy, 'll_tools_wordset_editor_mark_image_aggregate_dirty', 20, 0);
    add_action('edited_' . $ll_tools_wordset_editor_aggregate_taxonomy, 'll_tools_wordset_editor_mark_image_aggregate_dirty', 20, 0);
    add_action('delete_' . $ll_tools_wordset_editor_aggregate_taxonomy, 'll_tools_wordset_editor_mark_image_aggregate_dirty', 20, 0);
}

function ll_tools_wordset_editor_effective_image_batch_size(): int {
    return max(1, min(1000, (int) apply_filters('ll_tools_wordset_editor_effective_image_batch_size', 500)));
}

function ll_tools_wordset_editor_effective_image_cache_key(string $namespace, int $wordset_id, array $extra = []): string {
    $category_epoch = function_exists('ll_tools_get_category_cache_epoch')
        ? max(1, (int) ll_tools_get_category_cache_epoch())
        : 1;
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $mutation_state = ll_tools_wordset_editor_get_image_aggregate_mutation_state();
    $args = [
        'schema'          => 1,
        'wordset_id'      => max(0, $wordset_id),
        'category_epoch'  => $category_epoch,
        'wordset_epoch'   => $wordset_epoch,
        'image_epoch'     => ll_tools_wordset_editor_get_image_aggregate_epoch(),
        'isolation'       => function_exists('ll_tools_is_wordset_isolation_enabled') && ll_tools_is_wordset_isolation_enabled(),
        'request_revision'=> !empty($mutation_state['dirty']) ? max(0, (int) ($mutation_state['revision'] ?? 0)) : 0,
        'extra'           => $extra,
    ];

    return function_exists('ll_tools_wordset_page_build_cache_key')
        ? ll_tools_wordset_page_build_cache_key($namespace, $args)
        : 'll_wse_' . sanitize_key($namespace) . '_' . md5((string) wp_json_encode($args));
}

/**
 * Materialize the compact set of word IDs that satisfy the editor's effective
 * image rules. The cold rebuild is keyset-paged and all dependent metadata is
 * read in finite candidate batches; interactive filters and sorting reuse the
 * cached membership set instead of evaluating a correlated subquery per word.
 */
function ll_tools_wordset_editor_get_effective_image_word_ids(int $wordset_id): array {
    global $wpdb;

    static $request_cache = [];

    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0) {
        return [];
    }

    $cache_key = ll_tools_wordset_editor_effective_image_cache_key('editor_image_membership', $wordset_id);
    $mutation_state = ll_tools_wordset_editor_get_image_aggregate_mutation_state();
    $cached = array_key_exists($cache_key, $request_cache) ? $request_cache[$cache_key] : null;
    if ($cached === null && empty($mutation_state['dirty'])) {
        if (function_exists('ll_tools_wordset_page_get_cached_payload')) {
            $cached = ll_tools_wordset_page_get_cached_payload($cache_key, $request_cache);
        } else {
            $cached = wp_cache_get($cache_key, 'll_tools');
            if ($cached === false) {
                $cached = get_transient($cache_key);
            }
            if ($cached !== false) {
                $request_cache[$cache_key] = $cached;
            } else {
                $cached = null;
            }
        }
    }
    if (is_array($cached) && (int) ($cached['schema'] ?? 0) === 1 && isset($cached['word_ids']) && is_array($cached['word_ids'])) {
        return ll_tools_wordset_editor_normalize_word_ids($cached['word_ids']);
    }

    $base_params = [];
    $base_sql = ll_tools_wordset_editor_base_count_sql($wordset_id, [], $base_params);
    if ($base_sql === '') {
        return [];
    }

    $batch_size = ll_tools_wordset_editor_effective_image_batch_size();
    $allowed_statuses = ['publish', 'draft', 'pending', 'future', 'private'];
    $owner_meta_key = defined('LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY')
        ? (string) LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY
        : 'll_wordset_owner_id';
    $source_meta_key = defined('LL_TOOLS_WORD_IMAGE_ISOLATION_SOURCE_META_KEY')
        ? (string) LL_TOOLS_WORD_IMAGE_ISOLATION_SOURCE_META_KEY
        : 'll_word_image_isolation_source_id';
    $include_effective_copy = function_exists('ll_tools_is_wordset_isolation_enabled')
        && ll_tools_is_wordset_isolation_enabled();
    $matched_word_ids = [];
    $cursor = 0;

    do {
        $scope_sql = "
            SELECT DISTINCT p.ID
            /* ll_tools_editor_image_scope_batch */
            {$base_sql}
              AND p.ID > %d
            ORDER BY p.ID ASC
            LIMIT %d
        ";
        $word_ids = ll_tools_wordset_editor_normalize_word_ids((array) $wpdb->get_col($wpdb->prepare(
            $scope_sql,
            array_merge($base_params, [$cursor, $batch_size])
        )));
        if (empty($word_ids)) {
            break;
        }
        $cursor = max($word_ids);

        $word_placeholders = implode(',', array_fill(0, count($word_ids), '%d'));
        $word_meta_sql = "
            SELECT editor_word_image_meta.post_id,
                   editor_word_image_meta.meta_key,
                   CAST(editor_word_image_meta.meta_value AS UNSIGNED) AS value_id
            /* ll_tools_editor_image_meta_batch */
            FROM {$wpdb->postmeta} editor_word_image_meta
            WHERE editor_word_image_meta.post_id IN ({$word_placeholders})
              AND editor_word_image_meta.meta_key IN (%s, %s)
              AND editor_word_image_meta.meta_value <> ''
              AND CAST(editor_word_image_meta.meta_value AS UNSIGNED) > 0
        ";
        $word_meta_rows = (array) $wpdb->get_results($wpdb->prepare(
            $word_meta_sql,
            array_merge($word_ids, ['_thumbnail_id', '_ll_autopicked_image_id'])
        ), ARRAY_A);

        $linked_image_ids_by_word = [];
        $linked_image_ids = [];
        foreach ($word_meta_rows as $row) {
            $word_id = (int) ($row['post_id'] ?? 0);
            if ($word_id <= 0) {
                continue;
            }
            if ((string) ($row['meta_key'] ?? '') === '_thumbnail_id') {
                $matched_word_ids[$word_id] = true;
                continue;
            }
            $image_id = (int) ($row['value_id'] ?? 0);
            if ($image_id <= 0) {
                continue;
            }
            $linked_image_ids_by_word[$word_id][$image_id] = true;
            $linked_image_ids[$image_id] = true;
        }

        $allowed_image_ids = [];
        $image_has_thumb = [];
        $origin_ids_by_image = [];
        foreach (array_chunk(array_keys($linked_image_ids), $batch_size) as $image_id_chunk) {
            $image_placeholders = implode(',', array_fill(0, count($image_id_chunk), '%d'));
            $status_placeholders = implode(',', array_fill(0, count($allowed_statuses), '%s'));
            $image_sql = "
                SELECT editor_linked_images.ID AS image_id,
                       editor_linked_image_meta.meta_key,
                       CAST(editor_linked_image_meta.meta_value AS UNSIGNED) AS value_id
                /* ll_tools_editor_linked_image_batch */
                FROM {$wpdb->posts} editor_linked_images
                LEFT JOIN {$wpdb->postmeta} editor_linked_image_meta
                  ON editor_linked_image_meta.post_id = editor_linked_images.ID
                 AND editor_linked_image_meta.meta_key IN (%s, %s)
                 AND editor_linked_image_meta.meta_value <> ''
                 AND CAST(editor_linked_image_meta.meta_value AS UNSIGNED) > 0
                WHERE editor_linked_images.ID IN ({$image_placeholders})
                  AND editor_linked_images.post_type = %s
                  AND editor_linked_images.post_status IN ({$status_placeholders})
            ";
            $image_rows = (array) $wpdb->get_results($wpdb->prepare(
                $image_sql,
                array_merge(
                    ['_thumbnail_id', $source_meta_key],
                    $image_id_chunk,
                    ['word_images'],
                    $allowed_statuses
                )
            ), ARRAY_A);
            foreach ($image_rows as $row) {
                $image_id = (int) ($row['image_id'] ?? 0);
                if ($image_id <= 0) {
                    continue;
                }
                $allowed_image_ids[$image_id] = true;
                $meta_key = (string) ($row['meta_key'] ?? '');
                $value_id = (int) ($row['value_id'] ?? 0);
                if ($meta_key === '_thumbnail_id' && $value_id > 0) {
                    $image_has_thumb[$image_id] = true;
                } elseif ($meta_key === $source_meta_key && $value_id > 0) {
                    $origin_ids_by_image[$image_id][$value_id] = true;
                }
            }
        }

        $effective_copy_origins = [];
        if ($include_effective_copy && !empty($allowed_image_ids)) {
            $origin_ids = [];
            foreach (array_keys($allowed_image_ids) as $image_id) {
                if (!empty($origin_ids_by_image[$image_id])) {
                    foreach (array_keys($origin_ids_by_image[$image_id]) as $origin_id) {
                        $origin_ids[(int) $origin_id] = true;
                    }
                } else {
                    $origin_ids[(int) $image_id] = true;
                }
            }

            foreach (array_chunk(array_keys($origin_ids), $batch_size) as $origin_id_chunk) {
                $origin_placeholders = implode(',', array_fill(0, count($origin_id_chunk), '%d'));
                $status_placeholders = implode(',', array_fill(0, count($allowed_statuses), '%s'));
                $copy_sql = "
                    SELECT DISTINCT CAST(editor_effective_source.meta_value AS UNSIGNED) AS source_id
                    /* ll_tools_editor_image_copy_batch */
                    FROM {$wpdb->posts} editor_effective_images
                    INNER JOIN {$wpdb->postmeta} editor_effective_owner
                      ON editor_effective_owner.post_id = editor_effective_images.ID
                     AND editor_effective_owner.meta_key = %s
                     AND CAST(editor_effective_owner.meta_value AS UNSIGNED) = %d
                    INNER JOIN {$wpdb->postmeta} editor_effective_source
                      ON editor_effective_source.post_id = editor_effective_images.ID
                     AND editor_effective_source.meta_key = %s
                     AND editor_effective_source.meta_value <> ''
                     AND CAST(editor_effective_source.meta_value AS UNSIGNED) > 0
                     AND CAST(editor_effective_source.meta_value AS UNSIGNED) IN ({$origin_placeholders})
                    INNER JOIN {$wpdb->postmeta} editor_effective_thumb
                      ON editor_effective_thumb.post_id = editor_effective_images.ID
                     AND editor_effective_thumb.meta_key = %s
                     AND editor_effective_thumb.meta_value <> ''
                     AND CAST(editor_effective_thumb.meta_value AS UNSIGNED) > 0
                    WHERE editor_effective_images.post_type = %s
                      AND editor_effective_images.post_status IN ({$status_placeholders})
                ";
                $copy_source_ids = (array) $wpdb->get_col($wpdb->prepare(
                    $copy_sql,
                    array_merge(
                        [$owner_meta_key, $wordset_id, $source_meta_key],
                        $origin_id_chunk,
                        ['_thumbnail_id', 'word_images'],
                        $allowed_statuses
                    )
                ));
                foreach ($copy_source_ids as $source_id) {
                    $source_id = (int) $source_id;
                    if ($source_id > 0) {
                        $effective_copy_origins[$source_id] = true;
                    }
                }
            }
        }

        foreach ($linked_image_ids_by_word as $word_id => $image_ids) {
            if (isset($matched_word_ids[$word_id])) {
                continue;
            }
            foreach (array_keys($image_ids) as $image_id) {
                if (!isset($allowed_image_ids[$image_id])) {
                    continue;
                }
                if (isset($image_has_thumb[$image_id])) {
                    $matched_word_ids[$word_id] = true;
                    break;
                }
                $origins = !empty($origin_ids_by_image[$image_id])
                    ? array_keys($origin_ids_by_image[$image_id])
                    : [$image_id];
                foreach ($origins as $origin_id) {
                    if (isset($effective_copy_origins[(int) $origin_id])) {
                        $matched_word_ids[$word_id] = true;
                        break 2;
                    }
                }
            }
        }
    } while (count($word_ids) === $batch_size);

    $result = array_map('intval', array_keys($matched_word_ids));
    sort($result, SORT_NUMERIC);
    $payload = [
        'schema'   => 1,
        'word_ids' => $result,
    ];
    $ttl = function_exists('ll_tools_wordset_page_normalize_cache_ttl')
        ? ll_tools_wordset_page_normalize_cache_ttl('ll_tools_wordset_editor_effective_image_membership_cache_ttl', 5 * MINUTE_IN_SECONDS)
        : 5 * MINUTE_IN_SECONDS;
    $mutation_state = ll_tools_wordset_editor_get_image_aggregate_mutation_state();
    if (!empty($mutation_state['dirty'])) {
        $request_cache[$cache_key] = $payload;
    } elseif (function_exists('ll_tools_wordset_page_store_cached_payload')) {
        ll_tools_wordset_page_store_cached_payload($cache_key, $payload, $ttl, $request_cache);
    } else {
        $request_cache[$cache_key] = $payload;
        wp_cache_set($cache_key, $payload, 'll_tools', $ttl);
        set_transient($cache_key, $payload, $ttl);
    }

    return $result;
}

function ll_tools_wordset_editor_effective_image_membership_sql(int $wordset_id, string $word_id_sql = 'p.ID'): string {
    $word_id_sql = trim($word_id_sql);
    if ($word_id_sql === '') {
        return '0 = 1';
    }

    $word_ids = ll_tools_wordset_editor_get_effective_image_word_ids($wordset_id);
    if (empty($word_ids)) {
        return '0 = 1';
    }

    $clauses = [];
    foreach (array_chunk($word_ids, 1000) as $word_id_chunk) {
        $clauses[] = $word_id_sql . ' IN (' . implode(',', array_map('intval', $word_id_chunk)) . ')';
    }

    return '(' . implode(' OR ', $clauses) . ')';
}

function ll_tools_wordset_editor_image_aggregate_cache_context(array $filters): array {
    $category_ids = ll_tools_wordset_editor_get_filter_category_ids($filters);
    sort($category_ids, SORT_NUMERIC);
    $recording = sanitize_key((string) ($filters['recording'] ?? ''));
    if ($recording === 'none') {
        $recording = 'missing';
    }

    return [
        'q'              => (string) ($filters['q'] ?? ''),
        'exact'          => !empty($filters['exact']),
        'category_ids'   => $category_ids,
        'category_state' => sanitize_key((string) ($filters['category_state'] ?? '')),
        'status'         => sanitize_key((string) ($filters['status'] ?? '')),
        'image'          => sanitize_key((string) ($filters['image'] ?? '')),
        'recording'      => $recording,
    ];
}

function ll_tools_wordset_editor_count_words_with_effective_images_from_sql(
    int $wordset_id,
    string $base_sql,
    array $base_params,
    array $cache_context = []
): int {
    global $wpdb;

    static $request_cache = [];

    $wordset_id = max(0, $wordset_id);
    $base_sql = trim($base_sql);
    if ($wordset_id <= 0 || $base_sql === '') {
        return 0;
    }

    $cache_key = ll_tools_wordset_editor_effective_image_cache_key('editor_image_aggregate', $wordset_id, [
        'query_sig' => md5((string) wp_json_encode([$base_sql, array_values($base_params)])),
        'context'   => $cache_context,
    ]);
    $mutation_state = ll_tools_wordset_editor_get_image_aggregate_mutation_state();
    $cached = array_key_exists($cache_key, $request_cache) ? $request_cache[$cache_key] : null;
    if ($cached === null && empty($mutation_state['dirty'])) {
        if (function_exists('ll_tools_wordset_page_get_cached_payload')) {
            $cached = ll_tools_wordset_page_get_cached_payload($cache_key, $request_cache);
        } else {
            $cached = wp_cache_get($cache_key, 'll_tools');
            if ($cached === false) {
                $cached = get_transient($cache_key);
            }
            if ($cached !== false) {
                $request_cache[$cache_key] = $cached;
            } else {
                $cached = null;
            }
        }
    }
    if (is_array($cached) && (int) ($cached['schema'] ?? 0) === 1 && array_key_exists('count', $cached)) {
        return max(0, (int) $cached['count']);
    }

    $image_lookup = array_fill_keys(ll_tools_wordset_editor_get_effective_image_word_ids($wordset_id), true);
    $batch_size = ll_tools_wordset_editor_effective_image_batch_size();
    $count = 0;
    $cursor = 0;
    do {
        $scope_sql = "
            SELECT DISTINCT p.ID
            /* ll_tools_editor_image_aggregate_scope_batch */
            {$base_sql}
              AND p.ID > %d
            ORDER BY p.ID ASC
            LIMIT %d
        ";
        $word_ids = ll_tools_wordset_editor_normalize_word_ids((array) $wpdb->get_col($wpdb->prepare(
            $scope_sql,
            array_merge($base_params, [$cursor, $batch_size])
        )));
        if (empty($word_ids)) {
            break;
        }
        $cursor = max($word_ids);
        foreach ($word_ids as $word_id) {
            if (isset($image_lookup[$word_id])) {
                $count++;
            }
        }
    } while (count($word_ids) === $batch_size);

    $payload = [
        'schema' => 1,
        'count'  => $count,
    ];
    $ttl = function_exists('ll_tools_wordset_page_normalize_cache_ttl')
        ? ll_tools_wordset_page_normalize_cache_ttl('ll_tools_wordset_editor_effective_image_aggregate_cache_ttl', 5 * MINUTE_IN_SECONDS)
        : 5 * MINUTE_IN_SECONDS;
    $mutation_state = ll_tools_wordset_editor_get_image_aggregate_mutation_state();
    if (!empty($mutation_state['dirty'])) {
        $request_cache[$cache_key] = $payload;
    } elseif (function_exists('ll_tools_wordset_page_store_cached_payload')) {
        ll_tools_wordset_page_store_cached_payload($cache_key, $payload, $ttl, $request_cache);
    } else {
        $request_cache[$cache_key] = $payload;
        wp_cache_set($cache_key, $payload, 'll_tools', $ttl);
        set_transient($cache_key, $payload, $ttl);
    }

    return $count;
}

function ll_tools_wordset_editor_audio_presence_sql(string $word_id_sql, array &$params): string {
    global $wpdb;

    $params = array_merge($params, ['audio_file_path', 'word_audio', 'publish']);
    return "
        EXISTS (
            SELECT 1
            FROM {$wpdb->posts} editor_audio
            INNER JOIN {$wpdb->postmeta} editor_audio_file
                ON editor_audio_file.post_id = editor_audio.ID
               AND editor_audio_file.meta_key = %s
               AND editor_audio_file.meta_value <> ''
            WHERE editor_audio.post_parent = {$word_id_sql}
              AND editor_audio.post_type = %s
              AND editor_audio.post_status = %s
        )
    ";
}

function ll_tools_wordset_editor_sql_meta_value(string $meta_key): string {
    global $wpdb;

    $meta_key = esc_sql($meta_key);
    return "(
        SELECT editor_sort_meta.meta_value
        FROM {$wpdb->postmeta} editor_sort_meta
        WHERE editor_sort_meta.post_id = p.ID
          AND editor_sort_meta.meta_key = '{$meta_key}'
        ORDER BY editor_sort_meta.meta_id DESC
        LIMIT 1
    )";
}

function ll_tools_wordset_editor_search_match_sql(string $expression, bool $exact): string {
    if ($exact) {
        return "LOWER(CAST({$expression} AS CHAR)) LIKE BINARY %s";
    }

    return "{$expression} LIKE %s";
}

function ll_tools_wordset_editor_filtered_sql_parts(int $wordset_id, array $category_rows, array $filters): array {
    global $wpdb;

    $params = [];
    $sql = ll_tools_wordset_editor_base_count_sql($wordset_id, $filters, $params);
    if ($sql === '') {
        return [
            'sql'    => '',
            'params' => [],
        ];
    }

    $category_state = sanitize_key((string) ($filters['category_state'] ?? ''));
    if ($category_state === ll_tools_wordset_editor_uncategorized_filter_value()) {
        $category_ids = [];
        foreach (ll_tools_wordset_editor_get_available_category_ids($category_rows) as $category_id) {
            $category_ids = array_merge(
                $category_ids,
                ll_tools_wordset_editor_expand_category_filter_ids_for_query([$category_id], $wordset_id)
            );
        }
        $category_tt_ids = ll_tools_wordset_editor_get_term_taxonomy_ids(
            'word-category',
            ll_tools_wordset_editor_normalize_word_ids($category_ids)
        );
        if (!empty($category_tt_ids)) {
            $placeholders = implode(',', array_fill(0, count($category_tt_ids), '%d'));
            $sql .= "
              AND NOT EXISTS (
                  SELECT 1
                  FROM {$wpdb->term_relationships} editor_category_state
                  WHERE editor_category_state.object_id = p.ID
                    AND editor_category_state.term_taxonomy_id IN ({$placeholders})
              )
            ";
            $params = array_merge($params, $category_tt_ids);
        }
    }

    $image_filter = sanitize_key((string) ($filters['image'] ?? ''));
    if (in_array($image_filter, ['has', 'missing'], true)) {
        $image_sql = ll_tools_wordset_editor_effective_image_membership_sql($wordset_id, 'p.ID');
        $sql .= $image_filter === 'missing' ? " AND NOT ({$image_sql})" : " AND ({$image_sql})";
    }

    $recording_filter = sanitize_key((string) ($filters['recording'] ?? ''));
    if ($recording_filter === 'none') {
        $recording_filter = 'missing';
    }
    if (in_array($recording_filter, ['has', 'missing'], true)) {
        $audio_params = [];
        $audio_sql = ll_tools_wordset_editor_audio_presence_sql('p.ID', $audio_params);
        $sql .= $recording_filter === 'missing' ? " AND NOT ({$audio_sql})" : " AND ({$audio_sql})";
        $params = array_merge($params, $audio_params);
    }

    $search_exact = !empty($filters['exact']);
    $search = ll_tools_wordset_editor_normalize_search_text((string) ($filters['q'] ?? ''), $search_exact);
    if ($search !== '') {
        $pattern = '%' . $wpdb->esc_like($search) . '%';
        $search_meta_keys = [
            'll_word_target_text',
            'll_word_translations',
            'word_translation',
            'word_english_meaning',
            'word_example_sentence',
            'word_example_sentence_translation',
            'll_word_usage_note',
            '_ll_specific_wrong_answer_texts',
            '_ll_tools_internal_review_note',
            'll_grammatical_gender',
            'll_grammatical_plurality',
            'll_verb_tense',
            'll_verb_mood',
        ];
        $meta_placeholders = implode(',', array_fill(0, count($search_meta_keys), '%s'));
        $post_title_match = ll_tools_wordset_editor_search_match_sql('p.post_title', $search_exact);
        $post_content_match = ll_tools_wordset_editor_search_match_sql('p.post_content', $search_exact);
        $meta_match = ll_tools_wordset_editor_search_match_sql('editor_search_meta.meta_value', $search_exact);
        $term_match = ll_tools_wordset_editor_search_match_sql('editor_search_terms.name', $search_exact);
        $term_meta_match = ll_tools_wordset_editor_search_match_sql('editor_search_term_meta.meta_value', $search_exact);
        $dictionary_match = ll_tools_wordset_editor_search_match_sql('editor_dictionary.post_title', $search_exact);
        $sql .= "
          AND (
              {$post_title_match}
              OR {$post_content_match}
              OR EXISTS (
                  SELECT 1
                  FROM {$wpdb->postmeta} editor_search_meta
                  WHERE editor_search_meta.post_id = p.ID
                    AND editor_search_meta.meta_key IN ({$meta_placeholders})
                    AND {$meta_match}
              )
              OR EXISTS (
                  SELECT 1
                  FROM {$wpdb->term_relationships} editor_search_relationships
                  INNER JOIN {$wpdb->term_taxonomy} editor_search_taxonomy
                      ON editor_search_taxonomy.term_taxonomy_id = editor_search_relationships.term_taxonomy_id
                     AND editor_search_taxonomy.taxonomy IN ('word-category', 'part_of_speech')
                  INNER JOIN {$wpdb->terms} editor_search_terms
                      ON editor_search_terms.term_id = editor_search_taxonomy.term_id
                  LEFT JOIN {$wpdb->termmeta} editor_search_term_meta
                      ON editor_search_term_meta.term_id = editor_search_terms.term_id
                  WHERE editor_search_relationships.object_id = p.ID
                    AND ({$term_match} OR {$term_meta_match})
              )
              OR EXISTS (
                  SELECT 1
                  FROM {$wpdb->postmeta} editor_dictionary_link
                  INNER JOIN {$wpdb->posts} editor_dictionary
                      ON editor_dictionary.ID = CAST(editor_dictionary_link.meta_value AS UNSIGNED)
                     AND editor_dictionary.post_type = 'll_dictionary_entry'
                  WHERE editor_dictionary_link.post_id = p.ID
                    AND editor_dictionary_link.meta_key = 'll_dictionary_entry_id'
                    AND {$dictionary_match}
              )
          )
        ";
        $params[] = $pattern;
        $params[] = $pattern;
        $params = array_merge($params, $search_meta_keys);
        $params[] = $pattern;
        $params[] = $pattern;
        $params[] = $pattern;
        $params[] = $pattern;
    }

    return [
        'sql'    => $sql,
        'params' => $params,
    ];
}

function ll_tools_wordset_editor_filtered_order_sql(int $wordset_id, array $category_rows, array $filters, array &$params): string {
    global $wpdb;

    $sort = sanitize_key((string) ($filters['sort'] ?? 'word'));
    $dir = ((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
    $translation = 'COALESCE(NULLIF(' . ll_tools_wordset_editor_sql_meta_value('word_translation') . ", ''), NULLIF(" . ll_tools_wordset_editor_sql_meta_value('word_english_meaning') . ", ''), '')";
    $target = 'COALESCE(NULLIF(' . ll_tools_wordset_editor_sql_meta_value('ll_word_target_text') . ", ''), p.post_title)";

    switch ($sort) {
        case 'translation':
            $order_value = $translation;
            break;
        case 'category':
            $order_value = "COALESCE((
                SELECT GROUP_CONCAT(editor_sort_terms.name ORDER BY editor_sort_terms.name SEPARATOR ' ')
                FROM {$wpdb->term_relationships} editor_sort_relationships
                INNER JOIN {$wpdb->term_taxonomy} editor_sort_taxonomy
                    ON editor_sort_taxonomy.term_taxonomy_id = editor_sort_relationships.term_taxonomy_id
                   AND editor_sort_taxonomy.taxonomy = 'word-category'
                INNER JOIN {$wpdb->terms} editor_sort_terms
                    ON editor_sort_terms.term_id = editor_sort_taxonomy.term_id
                WHERE editor_sort_relationships.object_id = p.ID
            ), '')";
            break;
        case 'status':
            $order_value = 'p.post_status';
            break;
        case 'image':
            $order_value = '(' . ll_tools_wordset_editor_effective_image_membership_sql($wordset_id, 'p.ID') . ')';
            break;
        case 'recording':
            $params = array_merge($params, ['audio_file_path', 'word_audio', 'publish']);
            $order_value = "(
                SELECT COUNT(*)
                FROM {$wpdb->posts} editor_sort_audio
                INNER JOIN {$wpdb->postmeta} editor_sort_audio_file
                    ON editor_sort_audio_file.post_id = editor_sort_audio.ID
                   AND editor_sort_audio_file.meta_key = %s
                   AND editor_sort_audio_file.meta_value <> ''
                WHERE editor_sort_audio.post_parent = p.ID
                  AND editor_sort_audio.post_type = %s
                  AND editor_sort_audio.post_status = %s
            )";
            break;
        case 'word':
        default:
            $order_value = ll_tools_wordset_editor_word_sort_uses_post_titles($wordset_id, $category_rows)
                ? $target
                : "COALESCE(NULLIF({$translation}, ''), {$target})";
            break;
    }

    return "{$order_value} {$dir}, p.post_title {$dir}, p.ID {$dir}";
}

function ll_tools_wordset_editor_query_filtered_word_ids(int $wordset_id, array $category_rows, array $filters, array $options = []): array {
    global $wpdb;

    $parts = ll_tools_wordset_editor_filtered_sql_parts($wordset_id, $category_rows, $filters);
    $base_sql = (string) ($parts['sql'] ?? '');
    $base_params = (array) ($parts['params'] ?? []);
    if ($base_sql === '') {
        return [
            'ids'   => [],
            'total' => 0,
        ];
    }

    $count_sql = "SELECT COUNT(DISTINCT p.ID) {$base_sql}";
    $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $base_params));
    if ($total <= 0) {
        return [
            'ids'   => [],
            'total' => 0,
        ];
    }

    $per_page = max(1, (int) ($options['posts_per_page'] ?? 75));
    $paged = max(1, (int) ($options['paged'] ?? ($filters['paged'] ?? 1)));
    $order_params = [];
    $order_sql = ll_tools_wordset_editor_filtered_order_sql($wordset_id, $category_rows, $filters, $order_params);
    $query_sql = "SELECT DISTINCT p.ID {$base_sql} ORDER BY {$order_sql} LIMIT %d OFFSET %d";
    $query_params = array_merge($base_params, $order_params, [$per_page, ($paged - 1) * $per_page]);
    $ids = ll_tools_wordset_editor_normalize_word_ids((array) $wpdb->get_col($wpdb->prepare($query_sql, $query_params)));

    return [
        'ids'   => $ids,
        'total' => $total,
    ];
}

function ll_tools_wordset_editor_get_filtered_aggregate_summary(int $wordset_id, array $category_rows, array $filters, int $total): array {
    global $wpdb;

    $summary = [
        'total'         => max(0, $total),
        'missing_audio' => 0,
        'missing_image' => 0,
        'no_audio'      => 0,
    ];
    if ($summary['total'] <= 0) {
        return $summary;
    }

    $parts = ll_tools_wordset_editor_filtered_sql_parts($wordset_id, $category_rows, $filters);
    $base_sql = (string) ($parts['sql'] ?? '');
    $base_params = (array) ($parts['params'] ?? []);
    if ($base_sql === '') {
        return $summary;
    }

    $audio_params = [];
    $audio_presence = ll_tools_wordset_editor_audio_presence_sql('p.ID', $audio_params);
    $has_audio = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT p.ID) {$base_sql} AND ({$audio_presence})",
        array_merge($base_params, $audio_params)
    ));

    $has_image = ll_tools_wordset_editor_count_words_with_effective_images_from_sql(
        $wordset_id,
        $base_sql,
        $base_params,
        array_merge(['scope' => 'filtered'], ll_tools_wordset_editor_image_aggregate_cache_context($filters))
    );

    $summary['missing_audio'] = max(0, $summary['total'] - max(0, $has_audio));
    $summary['no_audio'] = $summary['missing_audio'];
    $summary['missing_image'] = max(0, $summary['total'] - max(0, $has_image));

    return $summary;
}

function ll_tools_wordset_editor_get_filtered_category_ids(int $wordset_id, array $category_rows, array $filters): array {
    global $wpdb;

    $category_filters = $filters;
    $category_filters['category'] = 0;
    $category_filters['categories'] = [];
    $category_filters['category_ids'] = [];
    $parts = ll_tools_wordset_editor_filtered_sql_parts($wordset_id, $category_rows, $category_filters);
    $base_sql = (string) ($parts['sql'] ?? '');
    $params = (array) ($parts['params'] ?? []);
    if ($base_sql === '') {
        return [];
    }

    $sql = "
        SELECT DISTINCT editor_filter_taxonomy.term_id
        FROM {$wpdb->term_relationships} editor_filter_relationships
        INNER JOIN {$wpdb->term_taxonomy} editor_filter_taxonomy
            ON editor_filter_taxonomy.term_taxonomy_id = editor_filter_relationships.term_taxonomy_id
           AND editor_filter_taxonomy.taxonomy = 'word-category'
        WHERE editor_filter_relationships.object_id IN (
            SELECT DISTINCT p.ID {$base_sql}
        )
    ";
    $matched_term_ids = array_fill_keys(
        ll_tools_wordset_editor_normalize_word_ids((array) $wpdb->get_col($wpdb->prepare($sql, $params))),
        true
    );
    if (empty($matched_term_ids)) {
        return [];
    }

    $filtered_ids = [];
    foreach (ll_tools_wordset_editor_get_available_category_ids($category_rows) as $category_id) {
        $candidate_ids = ll_tools_wordset_editor_expand_category_filter_ids_for_query([$category_id], $wordset_id);
        foreach ($candidate_ids as $candidate_id) {
            if (isset($matched_term_ids[(int) $candidate_id])) {
                $filtered_ids[] = (int) $category_id;
                break;
            }
        }
    }

    return $filtered_ids;
}

function ll_tools_wordset_editor_get_aggregate_summary(int $wordset_id, array $filters, int $total): array {
    global $wpdb;

    $total = max(0, (int) $total);
    $summary = [
        'total'         => $total,
        'missing_audio' => 0,
        'missing_image' => 0,
        'no_audio'      => 0,
    ];
    if ($wordset_id <= 0 || $total <= 0) {
        return $summary;
    }

    $base_params = [];
    $base_sql = ll_tools_wordset_editor_base_count_sql($wordset_id, $filters, $base_params);
    if ($base_sql === '' || empty($base_params)) {
        return $summary;
    }

    $audio_sql = "
        SELECT COUNT(DISTINCT p.ID)
        {$base_sql}
          AND EXISTS (
              SELECT 1
              FROM {$wpdb->posts} audio_posts
              INNER JOIN {$wpdb->postmeta} audio_file
                  ON audio_file.post_id = audio_posts.ID
                 AND audio_file.meta_key = %s
                 AND audio_file.meta_value <> ''
              WHERE audio_posts.post_parent = p.ID
                AND audio_posts.post_type = %s
                AND audio_posts.post_status = %s
          )
    ";
    $has_audio = (int) $wpdb->get_var($wpdb->prepare(
        $audio_sql,
        array_merge($base_params, ['audio_file_path', 'word_audio', 'publish'])
    ));

    $has_image = ll_tools_wordset_editor_count_words_with_effective_images_from_sql(
        $wordset_id,
        $base_sql,
        $base_params,
        array_merge(['scope' => 'unfiltered'], ll_tools_wordset_editor_image_aggregate_cache_context($filters))
    );

    $summary['missing_audio'] = max(0, $total - max(0, $has_audio));
    $summary['no_audio'] = $summary['missing_audio'];
    $summary['missing_image'] = max(0, $total - max(0, $has_image));

    return $summary;
}

function ll_tools_wordset_editor_build_rows(int $wordset_id, array $category_rows, array $filters = [], array $options = []): array {
    $filters = array_merge(ll_tools_wordset_editor_get_filters(), $filters);
    $hydrate_details = array_key_exists('hydrate_details', $options) ? !empty($options['hydrate_details']) : true;
    $hydrate_images = array_key_exists('hydrate_images', $options) ? !empty($options['hydrate_images']) : true;
    $sort_rows = array_key_exists('sort_rows', $options) ? !empty($options['sort_rows']) : true;
    $word_sort_uses_post_titles = ll_tools_wordset_editor_word_sort_uses_post_titles($wordset_id, $category_rows);
    $word_ids = array_key_exists('word_ids', $options)
        ? ll_tools_wordset_editor_normalize_word_ids((array) $options['word_ids'])
        : ll_tools_wordset_editor_get_word_ids($wordset_id, $filters);
    if (!empty($word_ids)) {
        update_meta_cache('post', $word_ids);
    }
    $search_exact = !empty($filters['exact']);
    $search = ll_tools_wordset_editor_normalize_search_text((string) ($filters['q'] ?? ''), $search_exact);
    $needs_search_details = $search !== '';
    $needs_detail_data = $hydrate_details || $needs_search_details;
    $part_of_speech_by_word = function_exists('ll_tools_word_grid_collect_part_of_speech_terms')
        ? ($needs_detail_data ? ll_tools_word_grid_collect_part_of_speech_terms($word_ids) : [])
        : [];
    $audio_counts = ll_tools_wordset_editor_get_audio_counts($word_ids);
    $available_category_ids = ll_tools_wordset_editor_get_available_category_ids($category_rows);
    $category_labels = ll_tools_wordset_editor_get_category_labels($category_rows);
    $category_lesson_urls = ll_tools_wordset_editor_get_vocab_lesson_urls($wordset_id);
    $filter_category_ids = ll_tools_wordset_editor_get_filter_category_ids($filters);
    $recording_filter = sanitize_key((string) ($filters['recording'] ?? ''));
    $category_state_filter = sanitize_key((string) ($filters['category_state'] ?? ''));
    if ($recording_filter === 'none') {
        $recording_filter = 'missing';
    }
    $filtered_rows = [];
    $category_filter_lookup = [];
    $summary = [
        'total'         => count($word_ids),
        'missing_audio' => 0,
        'missing_image' => 0,
        'no_audio'      => 0,
    ];

    foreach ($word_ids as $word_id) {
        $post = get_post($word_id);
        if (!($post instanceof WP_Post)) {
            continue;
        }

        $display_text = ll_tools_wordset_editor_get_display_text($word_id);
        $title = (string) ($display_text['word_text'] ?? '');
        $translation = (string) ($display_text['translation_text'] ?? '');
        if ($title === '') {
            $title = get_the_title($word_id);
        }
        $text_fields = $needs_detail_data ? ll_tools_wordset_editor_get_word_text_fields($word_id, $display_text) : [];
        $metadata_tags = $needs_detail_data ? ll_tools_wordset_editor_get_word_metadata_tags($word_id, $wordset_id, $part_of_speech_by_word) : [];
        $selected_category_ids = function_exists('ll_tools_word_grid_get_selected_category_ids_for_editor')
            ? ll_tools_word_grid_get_selected_category_ids_for_editor($word_id, $wordset_id, $available_category_ids)
            : [];
        if ($category_state_filter === ll_tools_wordset_editor_uncategorized_filter_value() && !empty($selected_category_ids)) {
            continue;
        }
        $selected_category_labels = [];
        $selected_categories = [];
        foreach ($selected_category_ids as $category_id) {
            if (isset($category_labels[$category_id])) {
                $label = $category_labels[$category_id];
                $selected_category_labels[] = $label;
                $selected_categories[] = [
                    'id'    => $category_id,
                    'label' => $label,
                    'url'   => (string) ($category_lesson_urls[$category_id] ?? ''),
                ];
            }
        }

        $has_image = ll_tools_wordset_editor_word_has_image($word_id);
        $image_data = [];
        if ($hydrate_images) {
            $image_data = ll_tools_wordset_editor_get_image_data($word_id);
            if (!$has_image && (string) ($image_data['url'] ?? '') !== '') {
                $has_image = true;
            }
        }
        $published_audio_count = (int) ($audio_counts[$word_id]['published'] ?? 0);
        $total_audio_count = (int) ($audio_counts[$word_id]['total'] ?? 0);
        $requires_audio = ll_tools_wordset_editor_word_requires_audio($word_id);
        $missing_audio = $published_audio_count <= 0;

        if ($missing_audio) {
            $summary['missing_audio']++;
        }
        if ($published_audio_count <= 0) {
            $summary['no_audio']++;
        }
        if (!$has_image) {
            $summary['missing_image']++;
        }

        $matches_other_filters = true;
        if ($search !== '') {
            $search_parts = array_merge([$title, $translation, implode(' ', $selected_category_labels)], wp_list_pluck($text_fields, 'value'), wp_list_pluck($metadata_tags, 'value'));
            if (!ll_tools_wordset_editor_text_contains_search($search_parts, $search, $search_exact)) {
                $matches_other_filters = false;
            }
        }
        if ($matches_other_filters && (string) ($filters['status'] ?? '') !== '' && $post->post_status !== (string) $filters['status']) {
            $matches_other_filters = false;
        }
        if ($matches_other_filters && (string) ($filters['image'] ?? '') === 'has' && !$has_image) {
            $matches_other_filters = false;
        }
        if ($matches_other_filters && (string) ($filters['image'] ?? '') === 'missing' && $has_image) {
            $matches_other_filters = false;
        }
        if ($matches_other_filters && $recording_filter === 'has' && $published_audio_count <= 0) {
            $matches_other_filters = false;
        }
        if ($matches_other_filters && $recording_filter === 'missing' && !$missing_audio) {
            $matches_other_filters = false;
        }

        if ($matches_other_filters) {
            foreach ($selected_category_ids as $selected_category_id) {
                $category_filter_lookup[(int) $selected_category_id] = true;
            }
        } else {
            continue;
        }

        if (!empty($filter_category_ids) && empty(array_intersect($filter_category_ids, $selected_category_ids))) {
            continue;
        }

        $filtered_rows[] = [
            'id'                       => $word_id,
            'title'                    => $title,
            'translation'              => $translation,
            'text_fields'              => $hydrate_details ? $text_fields : [],
            'metadata_tags'            => $hydrate_details ? $metadata_tags : [],
            'status'                   => (string) $post->post_status,
            'selected_category_ids'    => $selected_category_ids,
            'selected_category_labels' => $selected_category_labels,
            'selected_categories'      => $selected_categories,
            'has_image'                => $has_image,
            'image'                    => $image_data,
            'published_audio_count'    => $published_audio_count,
            'total_audio_count'        => $total_audio_count,
            'requires_audio'           => $requires_audio,
            'missing_audio'            => $missing_audio,
            'edit_url'                 => $hydrate_details ? get_edit_post_link($word_id, '') : '',
        ];
    }

    $category_filter_ids = [];
    foreach ($available_category_ids as $category_id) {
        if (isset($category_filter_lookup[(int) $category_id])) {
            $category_filter_ids[] = (int) $category_id;
        }
    }

    return [
        'rows'                => $sort_rows
            ? ll_tools_wordset_editor_sort_rows($filtered_rows, $filters, $word_sort_uses_post_titles)
            : $filtered_rows,
        'summary'             => $summary,
        'category_filter_ids' => $category_filter_ids,
    ];
}

function ll_tools_wordset_editor_get_summary(int $wordset_id): array {
    $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
        ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
        : [];
    $result = ll_tools_wordset_editor_build_rows($wordset_id, $category_rows, [
        'q'         => '',
        'exact'     => false,
        'category'  => 0,
        'status'    => '',
        'image'     => '',
        'recording' => '',
    ], [
        'hydrate_details' => false,
        'hydrate_images'  => false,
    ]);
    $summary = is_array($result['summary'] ?? null) ? $result['summary'] : [];
    $summary['recent_actions'] = count(ll_tools_wordset_editor_get_recent_actions($wordset_id, 20));

    return $summary;
}

function ll_tools_wordset_editor_restore_statuses(array $records): int {
    $restored = 0;
    foreach ($records as $record) {
        $word_id = (int) ($record['word_id'] ?? 0);
        $status = sanitize_key((string) ($record['previous_status'] ?? ''));
        if ($word_id <= 0 || $status === '') {
            continue;
        }
        $updated = wp_update_post([
            'ID'          => $word_id,
            'post_status' => $status,
        ], true);
        if (!is_wp_error($updated) && (int) $updated > 0) {
            $restored++;
        }
    }

    return $restored;
}

/** Restore only the default translation locale touched by this quick edit. */
function ll_tools_wordset_editor_restore_quick_update(int $word_id, array $history): bool {
    $target = array_key_exists('previous_target_meta', $history)
        ? $history['previous_target_meta']
        : ($history['previous_title'] ?? '');
    $post_title = (string) ($history['previous_post_title'] ?? $history['previous_title'] ?? '');
    $locale = (string) ($history['translation_locale'] ?? ll_tools_get_default_translation_locale_for_word($word_id));
    $prior_locale_text = (string) ($history['previous_locale_text'] ?? $history['previous_translation'] ?? '');
    $previous_guard = ll_tools_default_translation_legacy_mirror_guard(true);
    try {
        $meta = [
            LL_TOOLS_WORD_TARGET_TEXT_META_KEY => $target,
            'word_translation' => (string) ($history['previous_translation'] ?? ''),
            'word_english_meaning' => (string) ($history['previous_english_meaning'] ?? ''),
        ];
        foreach ($meta as $key => $value) {
            if ($value === null || $value === '') {
                delete_post_meta($word_id, $key);
                if (metadata_exists('post', $word_id, $key)) {
                    return false;
                }
            } else {
                update_post_meta($word_id, $key, wp_slash($value));
                if (get_post_meta($word_id, $key, true) !== $value) {
                    return false;
                }
            }
        }
        if ($locale !== '') {
            ll_tools_update_word_translation_for_locale($word_id, $locale, $prior_locale_text, false, $saved);
            if (!$saved) {
                return false;
            }
        }
        $result = wp_update_post(['ID' => $word_id, 'post_title' => wp_slash($post_title)], true);
        return !is_wp_error($result) && get_post_field('post_title', $word_id, 'raw') === $post_title;
    } finally {
        ll_tools_default_translation_legacy_mirror_guard($previous_guard);
    }
}

function ll_tools_wordset_editor_undo_action(string $action_id, int $wordset_id) {
    $entry = ll_tools_wordset_editor_get_action($action_id, $wordset_id);
    if (!$entry) {
        return new WP_Error('ll_wordset_editor_undo_missing', __('Recent action was not found.', 'll-tools-text-domain'));
    }
    if (empty($entry['undoable'])) {
        return new WP_Error('ll_wordset_editor_undo_not_allowed', __('This action cannot be undone here.', 'll-tools-text-domain'));
    }
    if (!empty($entry['undone'])) {
        return new WP_Error('ll_wordset_editor_undo_already_done', __('This action has already been undone.', 'll-tools-text-domain'));
    }

    $type = sanitize_key((string) ($entry['type'] ?? ''));
    $payload = is_array($entry['payload'] ?? null) ? $entry['payload'] : [];
    $restored = 0;

    if (in_array($type, ['word_trash', 'bulk_trash'], true)) {
        $records = isset($payload['words']) && is_array($payload['words']) ? $payload['words'] : [];
        if (empty($records) && isset($payload['word_id'])) {
            $records = [$payload];
        }
        foreach ($records as $record) {
            $word_id = (int) ($record['word_id'] ?? 0);
            if ($word_id <= 0 || get_post_status($word_id) !== 'trash') {
                continue;
            }
            $untrashed = wp_untrash_post($word_id);
            if ($untrashed) {
                $restored++;
            }
        }
    } elseif ($type === 'recording_trash') {
        $recording_id = (int) ($payload['recording_id'] ?? 0);
        $word_id = (int) ($payload['word_id'] ?? 0);
        if ($recording_id > 0 && get_post_status($recording_id) === 'trash' && wp_untrash_post($recording_id)) {
            $previous_status = sanitize_key((string) ($payload['previous_status'] ?? ''));
            if ($previous_status !== '' && get_post_status($recording_id) !== $previous_status) {
                wp_update_post([
                    'ID'          => $recording_id,
                    'post_status' => $previous_status,
                ]);
            }
            $restored++;
        }
        if ($word_id > 0 && function_exists('ll_tools_sync_parent_word_status_by_children')) {
            ll_tools_sync_parent_word_status_by_children($word_id);
        }
    } elseif ($type === 'recording_move') {
        $recording_id = (int) ($payload['recording_id'] ?? 0);
        $source_word_id = (int) ($payload['source_word_id'] ?? 0);
        $target_word_id = (int) ($payload['target_word_id'] ?? 0);
        if ($recording_id > 0 && $source_word_id > 0 && get_post_status($recording_id) !== 'trash') {
            $updated = wp_update_post([
                'ID'          => $recording_id,
                'post_parent' => $source_word_id,
            ], true);
            if (!is_wp_error($updated) && (int) $updated > 0) {
                $restored++;
                if (function_exists('ll_tools_sync_parent_word_status_by_children')) {
                    ll_tools_sync_parent_word_status_by_children($source_word_id);
                    if ($target_word_id > 0) {
                        ll_tools_sync_parent_word_status_by_children($target_word_id);
                    }
                }
            }
        }
    } elseif ($type === 'quick_update') {
        $word_id = (int) ($payload['word_id'] ?? 0);
        if ($word_id > 0 && ll_tools_wordset_editor_word_belongs_to_wordset($word_id, $wordset_id)
            && ll_tools_wordset_editor_restore_quick_update($word_id, $payload)) {
            $restored++;
        }
    } elseif ($type === 'bulk_status') {
        $restored = ll_tools_wordset_editor_restore_statuses((array) ($payload['words'] ?? []));
    } elseif (in_array($type, ['bulk_categories', 'category_split'], true)) {
        $available_category_ids = array_map('intval', (array) ($payload['available_category_ids'] ?? []));
        foreach ((array) ($payload['words'] ?? []) as $record) {
            $word_id = (int) ($record['word_id'] ?? 0);
            $previous_ids = array_map('intval', (array) ($record['previous_selected_category_ids'] ?? []));
            if ($word_id <= 0 || empty($available_category_ids) || !function_exists('ll_tools_word_grid_update_word_categories_for_wordset')) {
                continue;
            }
            $result = ll_tools_word_grid_update_word_categories_for_wordset($word_id, $wordset_id, $previous_ids, $available_category_ids);
            if (!is_wp_error($result)) {
                ll_tools_wordset_editor_sync_linked_word_image_categories($word_id, $wordset_id, $previous_ids, $available_category_ids);
                $restored++;
            }
        }
    } elseif (in_array($type, ['bulk_missing_audio_review', 'bulk_missing_image_review'], true)) {
        foreach ((array) ($payload['words'] ?? []) as $record) {
            $word_id = (int) ($record['word_id'] ?? 0);
            if ($word_id <= 0) {
                continue;
            }
            $previous_note = (string) ($record['previous_note'] ?? '');
            ll_tools_set_internal_review_note($word_id, $previous_note, $saved);
            if (!$saved) {
                return new WP_Error('ll_tools_editor_review_note_write_failed', __('Unable to save the review note.', 'll-tools-text-domain'));
            }
            $status = sanitize_key((string) ($record['previous_status'] ?? ''));
            if ($status !== '') {
                wp_update_post([
                    'ID'          => $word_id,
                    'post_status' => $status,
                ]);
            }
            $restored++;
        }
    }

    if ($restored <= 0) {
        return new WP_Error('ll_wordset_editor_undo_empty', __('Nothing could be restored from that action.', 'll-tools-text-domain'));
    }

    ll_tools_wordset_editor_mark_action_undone($action_id);
    if (function_exists('ll_tools_invalidate_wordset_page_lesson_cache')) {
        ll_tools_invalidate_wordset_page_lesson_cache();
    }
    wp_cache_delete('ll_vocab_lesson_deep_counts_' . (int) $wordset_id, 'll_tools');

    return $restored;
}

function ll_tools_wordset_editor_redirect_with_notice(WP_Term $wordset_term, string $back_url, string $status, string $result, int $count = 0, int $blocked = 0, int $target_category_id = 0): void {
    $url = ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor', $back_url);
    $filter_args = [];
    if (!empty($_POST)) {
        $filter_args = ll_tools_wordset_editor_filter_query_args_from_source($_POST);
    } elseif (!empty($_GET)) {
        $filter_args = ll_tools_wordset_editor_filter_query_args_from_source($_GET);
    }

    $notice_args = [
        'll_wordset_manager_editor'         => $status,
        'll_wordset_manager_editor_result'  => sanitize_key($result),
        'll_wordset_manager_editor_count'   => max(0, $count),
        'll_wordset_manager_editor_blocked' => max(0, $blocked),
    ];
    if ($status === 'ok' && $result === 'split_category' && $count > 0 && $target_category_id > 0) {
        foreach (['ll_editor_q', 'll_editor_exact', 'll_editor_split_category', 'll_editor_category_state', 'll_editor_status', 'll_editor_image', 'll_editor_recording', 'll_editor_page'] as $filter_key) {
            unset($filter_args[$filter_key]);
        }
        $filter_args['ll_editor_category'] = $target_category_id;
        $notice_args['ll_wordset_manager_editor_target_category'] = $target_category_id;
    }
    $bulk_job_id = isset($_POST['ll_wordset_editor_bulk_job_id'])
        ? sanitize_key(wp_unslash((string) $_POST['ll_wordset_editor_bulk_job_id']))
        : '';
    if ($bulk_job_id !== '') {
        $notice_args['ll_wordset_editor_bulk_job'] = $bulk_job_id;
    }

    wp_safe_redirect(add_query_arg(array_merge($filter_args, $notice_args), $url));
    exit;
}

function ll_tools_wordset_editor_invalidate_wordset(int $wordset_id): void {
    if (function_exists('ll_tools_invalidate_wordset_page_lesson_cache')) {
        ll_tools_invalidate_wordset_page_lesson_cache();
    }
    wp_cache_delete('ll_vocab_lesson_deep_counts_' . (int) $wordset_id, 'll_tools');
}

function ll_tools_wordset_page_handle_manager_editor_action(): void {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        return;
    }
    if (!function_exists('ll_tools_is_wordset_page_context') || !ll_tools_is_wordset_page_context()) {
        return;
    }

    $action = isset($_POST['ll_wordset_manager_editor_action'])
        ? sanitize_key(wp_unslash((string) $_POST['ll_wordset_manager_editor_action']))
        : '';
    if (!in_array($action, ['publish', 'draft', 'add_category', 'remove_category', 'move_category', 'split_category', 'missing_audio_review', 'missing_image_review', 'trash', 'undo', 'delete_recording', 'move_recording', 'quick_update', 'save_filter', 'delete_filter', 'process_bulk_job'], true)) {
        return;
    }

    $wordset_term = ll_tools_get_wordset_page_term();
    if (!$wordset_term || is_wp_error($wordset_term)) {
        return;
    }

    $wordset_id = (int) $wordset_term->term_id;
    $submitted_wordset_id = isset($_POST['ll_wordset_manager_editor_wordset_id'])
        ? absint(wp_unslash((string) $_POST['ll_wordset_manager_editor_wordset_id']))
        : 0;
    $back_url = function_exists('ll_tools_wordset_page_resolve_back_url')
        ? ll_tools_wordset_page_resolve_back_url($wordset_term)
        : '';
    $nonce = isset($_POST['ll_wordset_manager_editor_nonce'])
        ? wp_unslash((string) $_POST['ll_wordset_manager_editor_nonce'])
        : '';
    $bulk_job_id = '';

    $redirect_error = static function (string $error, int $retained_category_id = 0) use ($wordset_term, $back_url, &$bulk_job_id): void {
        ll_tools_wordset_editor_release_bulk_job_lock($bulk_job_id);
        ll_tools_wordset_editor_redirect_with_notice(
            $wordset_term,
            $back_url,
            'error',
            $error,
            max(0, $retained_category_id)
        );
    };

    if ($submitted_wordset_id !== $wordset_id) {
        $redirect_error('wordset');
    }
    if (!function_exists('ll_tools_current_user_can_manage_wordset_content') || !ll_tools_current_user_can_manage_wordset_content($wordset_id)) {
        $redirect_error('permission');
    }
    if (!wp_verify_nonce($nonce, 'll_wordset_manager_editor_' . $wordset_id)) {
        $redirect_error('nonce');
    }

    if ($action === 'undo') {
        $action_id = isset($_POST['ll_wordset_editor_action_id'])
            ? sanitize_text_field(wp_unslash((string) $_POST['ll_wordset_editor_action_id']))
            : '';
        $result = $action_id !== '' ? ll_tools_wordset_editor_undo_action($action_id, $wordset_id) : new WP_Error('missing_action_id', __('Choose an action to undo.', 'll-tools-text-domain'));
        if (is_wp_error($result)) {
            $redirect_error('undo');
        }
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'undo', (int) $result);
    }

    if ($action === 'save_filter') {
        $name = isset($_POST['ll_wordset_editor_filter_name'])
            ? sanitize_text_field(wp_unslash((string) $_POST['ll_wordset_editor_filter_name']))
            : '';
        $saved_id = ll_tools_wordset_editor_save_filter_preset($wordset_id, $name, ll_tools_wordset_editor_get_filters_from_source($_POST));
        if ($saved_id === '') {
            $redirect_error('filter');
        }
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'save_filter', 1);
    }

    if ($action === 'delete_filter') {
        $preset_id = isset($_POST['ll_wordset_editor_filter_id'])
            ? sanitize_text_field(wp_unslash((string) $_POST['ll_wordset_editor_filter_id']))
            : '';
        if (!ll_tools_wordset_editor_delete_filter_preset($wordset_id, $preset_id)) {
            $redirect_error('filter');
        }
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'delete_filter', 1);
    }

    $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
        ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
        : [];
    $available_category_ids = ll_tools_wordset_editor_get_available_category_ids($category_rows);
    $bulk_actions = ['publish', 'draft', 'add_category', 'remove_category', 'move_category', 'split_category', 'missing_audio_review', 'missing_image_review', 'trash'];
    $bulk_job_has_more = false;

    if ($action === 'process_bulk_job') {
        $bulk_job_id = isset($_POST['ll_wordset_editor_bulk_job_id'])
            ? sanitize_key(wp_unslash((string) $_POST['ll_wordset_editor_bulk_job_id']))
            : '';
        $bulk_job = $bulk_job_id !== '' ? ll_tools_wordset_editor_get_bulk_job($bulk_job_id) : null;
        if (!$bulk_job || !ll_tools_wordset_editor_bulk_job_is_accessible($bulk_job, $wordset_id)) {
            $redirect_error('bulk_job');
        }
        if (!ll_tools_wordset_editor_acquire_bulk_job_lock($bulk_job_id)) {
            $redirect_error('bulk_job_busy');
        }

        $batch = ll_tools_wordset_editor_query_bulk_job_batch($bulk_job, $category_rows);
        $batch_ids = ll_tools_wordset_editor_normalize_word_ids((array) ($batch['ids'] ?? []));
        if (empty($batch_ids)) {
            $bulk_job['status'] = 'complete';
            ll_tools_wordset_editor_save_bulk_job($bulk_job);
            ll_tools_wordset_editor_release_bulk_job_lock($bulk_job_id);
            ll_tools_wordset_editor_redirect_with_notice(
                $wordset_term,
                $back_url,
                'ok',
                'bulk_complete',
                (int) ($bulk_job['changed'] ?? 0),
                (int) ($bulk_job['blocked'] ?? 0)
            );
        }

        $action = sanitize_key((string) ($bulk_job['action'] ?? ''));
        if (!in_array($action, $bulk_actions, true)) {
            $redirect_error('bulk_job');
        }
        $bulk_job_has_more = !empty($batch['has_more']);
        $bulk_job['status'] = 'running';
        ll_tools_wordset_editor_save_bulk_job($bulk_job);

        foreach (array_keys($_POST) as $post_key) {
            if (strpos((string) $post_key, 'll_editor_') === 0) {
                unset($_POST[$post_key]);
            }
        }
        foreach (ll_tools_wordset_editor_filter_query_args_from_filters((array) ($bulk_job['filters'] ?? [])) as $filter_key => $filter_value) {
            $_POST[$filter_key] = $filter_value;
        }
        $payload = is_array($bulk_job['payload'] ?? null) ? (array) $bulk_job['payload'] : [];
        $_POST['ll_wordset_manager_editor_action'] = $action;
        $_POST['ll_wordset_editor_word_ids'] = $batch_ids;
        $_POST['ll_wordset_editor_target_category'] = (string) max(0, (int) ($payload['target_category_id'] ?? 0));
        $_POST['ll_wordset_editor_new_category_name'] = (string) ($payload['new_category_name'] ?? '');
        $_POST['ll_wordset_back'] = (string) ($payload['back_url'] ?? '');
        if (!empty($payload['copy_category_settings'])) {
            $_POST['ll_wordset_editor_copy_category_settings'] = '1';
        } else {
            unset($_POST['ll_wordset_editor_copy_category_settings']);
        }
        unset($_POST['ll_wordset_editor_all_filtered']);
    } elseif (!empty($_POST['ll_wordset_editor_all_filtered']) && in_array($action, $bulk_actions, true)) {
        $filters = ll_tools_wordset_editor_get_filters_from_source($_POST);
        $count_query = ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, $filters, [
            'posts_per_page' => 1,
            'paged'          => 1,
        ]);
        $total = max(0, (int) ($count_query['total'] ?? 0));
        if ($total > ll_tools_wordset_editor_bulk_sync_limit()) {
            $job = ll_tools_wordset_editor_create_bulk_job($wordset_id, $action, $filters, [
                'target_category_id'     => isset($_POST['ll_wordset_editor_target_category']) ? absint(wp_unslash((string) $_POST['ll_wordset_editor_target_category'])) : 0,
                'new_category_name'      => isset($_POST['ll_wordset_editor_new_category_name']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_wordset_editor_new_category_name']))) : '',
                'copy_category_settings' => !empty($_POST['ll_wordset_editor_copy_category_settings']),
                'back_url'               => $back_url,
            ], $total);
            $_POST['ll_wordset_editor_bulk_job_id'] = (string) ($job['id'] ?? '');
            ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'bulk_queued', $total);
        }
    }

    if ($action === 'quick_update') {
        $word_id = isset($_POST['ll_wordset_editor_word_id'])
            ? absint(wp_unslash((string) $_POST['ll_wordset_editor_word_id']))
            : 0;
        if (!ll_tools_wordset_editor_word_belongs_to_wordset($word_id, $wordset_id)) {
            $redirect_error('word');
        }

        $title = isset($_POST['ll_wordset_editor_word_title'])
            ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_wordset_editor_word_title'])))
            : '';
        if ($title === '') {
            $redirect_error('title');
        }

        $translation = isset($_POST['ll_wordset_editor_word_translation'])
            ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_wordset_editor_word_translation'])))
            : '';
        $display = ll_tools_wordset_editor_get_display_text($word_id);
        $previous_title = $display['word_text'];
        $previous_translation = (string) get_post_meta($word_id, 'word_translation', true);
        $previous_english_meaning = (string) get_post_meta($word_id, 'word_english_meaning', true);
        $locale = ll_tools_get_default_translation_locale_for_word($word_id);
        $history = [
            'word_id' => $word_id,
            'previous_title' => $previous_title,
            'previous_post_title' => (string) get_post_field('post_title', $word_id, 'raw'),
            'previous_target_meta' => metadata_exists('post', $word_id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY)
                ? get_post_meta($word_id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, true) : null,
            'previous_translation' => $previous_translation,
            'previous_english_meaning' => $previous_english_meaning,
            'translation_locale' => $locale,
            'previous_locale_text' => (string) (ll_tools_get_word_translation_map($word_id)[$locale] ?? ''),
            'new_title' => $title,
            'new_translation' => $translation,
        ];
        $title_changed = $title !== $previous_title;
        $convert_legacy = !$display['store_in_title'] && ($title_changed || $translation !== $display['translation_text']);
        $translation_changed = $display['store_in_title']
            ? ($translation !== $previous_translation || $translation !== $previous_english_meaning)
            : $convert_legacy;
        $changed = (int) ($title_changed || $translation_changed);
        if ($title_changed || $convert_legacy) {
            if (is_wp_error(ll_tools_update_word_target_text($word_id, $title))) {
                ll_tools_wordset_editor_restore_quick_update($word_id, $history);
                $redirect_error('word');
            }
        }
        if ($translation_changed && !ll_tools_save_word_editor_translation($word_id, $translation)) {
            ll_tools_wordset_editor_restore_quick_update($word_id, $history);
            $redirect_error('word');
        }

        if ($changed > 0) {
            ll_tools_wordset_editor_log_action(
                $wordset_id,
                'quick_update',
                sprintf(__('Quick edited "%s".', 'll-tools-text-domain'), $title),
                $history
            );
            ll_tools_wordset_editor_invalidate_wordset($wordset_id);
        }

        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'quick_update', $changed);
    }

    if (in_array($action, ['delete_recording', 'move_recording'], true)) {
        $recording_id = isset($_POST['ll_wordset_editor_recording_id'])
            ? absint(wp_unslash((string) $_POST['ll_wordset_editor_recording_id']))
            : 0;
        $recording = $recording_id > 0 ? get_post($recording_id) : null;
        if (!$recording instanceof WP_Post || $recording->post_type !== 'word_audio' || $recording->post_status === 'trash') {
            $redirect_error('recording');
        }

        $source_word_id = (int) $recording->post_parent;
        if (!ll_tools_wordset_editor_word_belongs_to_wordset($source_word_id, $wordset_id)) {
            $redirect_error('recording');
        }

        if ($action === 'delete_recording') {
            $deleted = wp_trash_post($recording_id);
            if (!$deleted) {
                $redirect_error('recording');
            }
            if (function_exists('ll_tools_sync_parent_word_status_by_children')) {
                ll_tools_sync_parent_word_status_by_children($source_word_id);
            }
            ll_tools_wordset_editor_log_action(
                $wordset_id,
                'recording_trash',
                sprintf(__('Moved a recording from "%s" to Trash.', 'll-tools-text-domain'), get_the_title($source_word_id)),
                [
                    'recording_id'    => $recording_id,
                    'word_id'         => $source_word_id,
                    'previous_status' => (string) $recording->post_status,
                    'recording_title' => (string) $recording->post_title,
                ]
            );
            ll_tools_wordset_editor_invalidate_wordset($wordset_id);
            ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'delete_recording', 1);
        }

        $target_word_id = isset($_POST['ll_wordset_editor_target_word_id'])
            ? absint(wp_unslash((string) $_POST['ll_wordset_editor_target_word_id']))
            : 0;
        if ($target_word_id <= 0 || $target_word_id === $source_word_id || !ll_tools_wordset_editor_word_belongs_to_wordset($target_word_id, $wordset_id)) {
            $redirect_error('target');
        }

        $updated = wp_update_post([
            'ID'          => $recording_id,
            'post_parent' => $target_word_id,
        ], true);
        if (is_wp_error($updated) || (int) $updated <= 0) {
            $redirect_error('recording');
        }
        if (function_exists('ll_tools_sync_parent_word_status_by_children')) {
            ll_tools_sync_parent_word_status_by_children($source_word_id);
            ll_tools_sync_parent_word_status_by_children($target_word_id);
        }
        ll_tools_wordset_editor_log_action(
            $wordset_id,
            'recording_move',
            sprintf(__('Moved a recording from "%1$s" to "%2$s".', 'll-tools-text-domain'), get_the_title($source_word_id), get_the_title($target_word_id)),
            [
                'recording_id'   => $recording_id,
                'source_word_id' => $source_word_id,
                'target_word_id' => $target_word_id,
            ]
        );
        ll_tools_wordset_editor_invalidate_wordset($wordset_id);
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'move_recording', 1);
    }

    if (empty($_POST['ll_wordset_editor_all_filtered'])) {
        $submitted_ids = ll_tools_wordset_editor_normalize_word_ids($_POST['ll_wordset_editor_word_ids'] ?? []);
        if (count($submitted_ids) > ll_tools_wordset_editor_bulk_sync_limit()) {
            $redirect_error('selection');
        }
    }
    $selected_word_ids = ll_tools_wordset_editor_get_selected_word_ids_from_post($wordset_id, $category_rows);
    if (empty($selected_word_ids)) {
        $redirect_error($action === 'split_category' ? 'split_selection' : 'selection');
    }

    $target_category_id = isset($_POST['ll_wordset_editor_target_category'])
        ? absint(wp_unslash((string) $_POST['ll_wordset_editor_target_category']))
        : 0;
    $new_category_name = isset($_POST['ll_wordset_editor_new_category_name'])
        ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_wordset_editor_new_category_name'])))
        : '';

    $changed = 0;
    $blocked = 0;
    $history_words = [];

    if (in_array($action, ['publish', 'draft'], true)) {
        $new_status = $action === 'publish' ? 'publish' : 'draft';
        foreach ($selected_word_ids as $word_id) {
            $previous_status = (string) get_post_status($word_id);
            if ($previous_status === '') {
                continue;
            }
            $updated = wp_update_post([
                'ID'          => $word_id,
                'post_status' => $new_status,
            ], true);
            if (is_wp_error($updated) || (int) $updated <= 0) {
                $blocked++;
                continue;
            }
            $current_status = (string) get_post_status($word_id);
            if ($current_status !== $new_status) {
                $blocked++;
                continue;
            }
            if ($previous_status !== $current_status) {
                $changed++;
                $history_words[] = [
                    'word_id'         => $word_id,
                    'previous_status' => $previous_status,
                ];
            }
        }
        if (!empty($history_words)) {
            ll_tools_wordset_editor_log_action(
                $wordset_id,
                'bulk_status',
                sprintf(
                    $new_status === 'publish'
                        ? _n('Published %d word.', 'Published %d words.', $changed, 'll-tools-text-domain')
                        : _n('Moved %d word to draft.', 'Moved %d words to draft.', $changed, 'll-tools-text-domain'),
                    $changed
                ),
                ['words' => $history_words, 'new_status' => $new_status]
            );
        }
        ll_tools_wordset_editor_finish_bulk_job_batch($bulk_job_id, $selected_word_ids, $changed, $blocked, $bulk_job_has_more);
        ll_tools_wordset_editor_invalidate_wordset($wordset_id);
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', $action, $changed, $blocked);
    }

    if (in_array($action, ['add_category', 'remove_category', 'move_category'], true)) {
        $created_target_category = false;
        if ($new_category_name !== '' && in_array($action, ['add_category', 'move_category'], true)) {
            $created = ll_tools_wordset_editor_create_category_target($new_category_name, $wordset_id, 0);
            if (is_wp_error($created)) {
                $error_data = $created->get_error_data();
                $cleanup_failed = $created->get_error_code() === 'll_tools_wordset_category_cleanup_failed';
                $redirect_error(
                    $cleanup_failed ? 'category_cleanup_failed' : 'category',
                    $cleanup_failed && is_array($error_data) ? (int) ($error_data['term_id'] ?? 0) : 0
                );
            }
            $target_category_id = (int) ($created['category_id'] ?? 0);
            $created_target_category = !empty($created['created']);
            if ($target_category_id > 0 && !in_array($target_category_id, $available_category_ids, true)) {
                $available_category_ids[] = $target_category_id;
            }
            ll_tools_wordset_editor_update_bulk_job_target($bulk_job_id, $target_category_id);
        }

        if ($target_category_id <= 0 || !in_array($target_category_id, $available_category_ids, true) || !function_exists('ll_tools_word_grid_get_selected_category_ids_for_editor') || !function_exists('ll_tools_word_grid_update_word_categories_for_wordset')) {
            $redirect_error('category');
        }
        foreach ($selected_word_ids as $word_id) {
            $previous_ids = ll_tools_word_grid_get_selected_category_ids_for_editor($word_id, $wordset_id, $available_category_ids);
            $next_ids = $previous_ids;
            if ($action === 'add_category' && !in_array($target_category_id, $next_ids, true)) {
                $next_ids[] = $target_category_id;
            } elseif ($action === 'remove_category') {
                $next_ids = array_values(array_diff($next_ids, [$target_category_id]));
            } elseif ($action === 'move_category') {
                $next_ids = [$target_category_id];
            }
            $result = ll_tools_word_grid_update_word_categories_for_wordset($word_id, $wordset_id, $next_ids, $available_category_ids);
            if (is_wp_error($result)) {
                $blocked++;
                continue;
            }
            if (!empty($result['changed'])) {
                ll_tools_wordset_editor_sync_linked_word_image_categories($word_id, $wordset_id, $next_ids, $available_category_ids);
                $changed++;
                $history_words[] = [
                    'word_id'                        => $word_id,
                    'previous_selected_category_ids' => $previous_ids,
                ];
            }
        }
        if (!empty($history_words)) {
            ll_tools_wordset_editor_log_action(
                $wordset_id,
                'bulk_categories',
                sprintf(_n('Updated categories for %d word.', 'Updated categories for %d words.', $changed, 'll-tools-text-domain'), $changed),
                [
                    'words'                  => $history_words,
                    'available_category_ids' => $available_category_ids,
                    'target_category_id'     => $target_category_id,
                    'category_action'         => $action,
                    'created_target_category' => $created_target_category,
                ]
            );
        }
        ll_tools_wordset_editor_finish_bulk_job_batch($bulk_job_id, $selected_word_ids, $changed, $blocked, $bulk_job_has_more);
        ll_tools_wordset_editor_invalidate_wordset($wordset_id);
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', $action, $changed, $blocked);
    }

    if ($action === 'split_category') {
        if (!ll_tools_wordset_editor_user_can_manage_categories($wordset_id) || !function_exists('ll_tools_word_grid_get_selected_category_ids_for_editor') || !function_exists('ll_tools_word_grid_update_word_categories_for_wordset')) {
            $redirect_error('permission');
        }

        $source_category_ids = ll_tools_wordset_editor_get_filter_category_ids(ll_tools_wordset_editor_get_filters_from_source($_POST));
        $source_category_id = count($source_category_ids) === 1 ? (int) $source_category_ids[0] : 0;
        if ($source_category_id <= 0 || !in_array($source_category_id, $available_category_ids, true)) {
            $redirect_error('split_source');
        }

        // A split has one destination. Reject conflicting or unavailable targets
        // before creating a category or changing any word memberships.
        if ($new_category_name !== '' && $target_category_id > 0) {
            $redirect_error('split_target_ambiguous');
        }
        if ($new_category_name === '') {
            if ($target_category_id === $source_category_id) {
                $redirect_error('split_target_same');
            }
            if ($target_category_id <= 0 || !in_array($target_category_id, $available_category_ids, true)) {
                $redirect_error('split_target');
            }
        }

        $source_memberships = [];
        foreach ($selected_word_ids as $word_id) {
            $previous_ids = ll_tools_word_grid_get_selected_category_ids_for_editor($word_id, $wordset_id, $available_category_ids);
            if (in_array($source_category_id, $previous_ids, true)) {
                $source_memberships[$word_id] = $previous_ids;
            }
        }
        if (empty($source_memberships)) {
            $redirect_error('split_selection');
        }

        $source_category = get_term($source_category_id, 'word-category');
        $source_parent_id = ($source_category instanceof WP_Term && !is_wp_error($source_category)) ? (int) $source_category->parent : 0;
        $created_target_category = false;
        if ($new_category_name !== '') {
            $created = ll_tools_wordset_editor_create_category_target($new_category_name, $wordset_id, $source_parent_id);
            if (is_wp_error($created)) {
                $error_data = $created->get_error_data();
                $cleanup_failed = $created->get_error_code() === 'll_tools_wordset_category_cleanup_failed';
                $redirect_error(
                    $cleanup_failed ? 'category_cleanup_failed' : 'category',
                    $cleanup_failed && is_array($error_data) ? (int) ($error_data['term_id'] ?? 0) : 0
                );
            }
            $target_category_id = (int) ($created['category_id'] ?? 0);
            $created_target_category = !empty($created['created']);
            if ($target_category_id > 0 && !in_array($target_category_id, $available_category_ids, true)) {
                $available_category_ids[] = $target_category_id;
            }
            if ($created_target_category && !empty($_POST['ll_wordset_editor_copy_category_settings'])) {
                $copyResult = ll_tools_wordset_editor_copy_created_category_settings(
                    $source_category_id,
                    $target_category_id
                );
                if (is_wp_error($copyResult)) {
                    $error_data = $copyResult->get_error_data();
                    $cleanup_failed = $copyResult->get_error_code() === 'll_tools_wordset_category_cleanup_failed';
                    $redirect_error(
                        $cleanup_failed ? 'category_cleanup_failed' : 'category',
                        $cleanup_failed && is_array($error_data) ? (int) ($error_data['term_id'] ?? 0) : 0
                    );
                }
            }
            ll_tools_wordset_editor_update_bulk_job_target($bulk_job_id, $target_category_id);
        }

        if ($target_category_id <= 0 || !in_array($target_category_id, $available_category_ids, true) || $target_category_id === $source_category_id) {
            $redirect_error('category');
        }

        foreach ($selected_word_ids as $word_id) {
            if (!isset($source_memberships[$word_id])) {
                $blocked++;
                continue;
            }
            $previous_ids = $source_memberships[$word_id];

            $next_ids = array_values(array_diff($previous_ids, [$source_category_id]));
            if (!in_array($target_category_id, $next_ids, true)) {
                $next_ids[] = $target_category_id;
            }
            $result = ll_tools_word_grid_update_word_categories_for_wordset($word_id, $wordset_id, $next_ids, $available_category_ids);
            if (is_wp_error($result)) {
                $blocked++;
                continue;
            }
            if (!empty($result['changed'])) {
                ll_tools_wordset_editor_sync_linked_word_image_categories($word_id, $wordset_id, $next_ids, $available_category_ids);
                $changed++;
                $history_words[] = [
                    'word_id'                        => $word_id,
                    'previous_selected_category_ids' => $previous_ids,
                ];
            }
        }

        if (!empty($history_words)) {
            ll_tools_wordset_editor_log_action(
                $wordset_id,
                'category_split',
                sprintf(_n('Split %d word into another category.', 'Split %d words into another category.', $changed, 'll-tools-text-domain'), $changed),
                [
                    'words'                   => $history_words,
                    'available_category_ids'  => $available_category_ids,
                    'source_category_id'      => $source_category_id,
                    'target_category_id'      => $target_category_id,
                    'category_action'         => $action,
                    'created_target_category' => $created_target_category,
                ]
            );
        }
        ll_tools_wordset_editor_finish_bulk_job_batch($bulk_job_id, $selected_word_ids, $changed, $blocked, $bulk_job_has_more);
        ll_tools_wordset_editor_invalidate_wordset($wordset_id);
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'split_category', $changed, $blocked, $changed > 0 ? $target_category_id : 0);
    }

    if ($action === 'missing_audio_review') {
        $review_note = __('Missing audio review: this word needs a published recording before it is learner-ready.', 'll-tools-text-domain');
        foreach ($selected_word_ids as $word_id) {
            $published_audio = function_exists('ll_tools_word_has_published_audio') ? ll_tools_word_has_published_audio($word_id) : false;
            if (!ll_tools_wordset_editor_word_requires_audio($word_id) || $published_audio) {
                $blocked++;
                continue;
            }
            $previous_note = function_exists('ll_tools_get_internal_review_note') ? ll_tools_get_internal_review_note($word_id) : '';
            $previous_status = (string) get_post_status($word_id);
            $next_note = $previous_note;
            if (strpos($previous_note, $review_note) === false) {
                $next_note = trim($previous_note . "\n\n" . $review_note);
            }
            ll_tools_set_internal_review_note($word_id, $next_note, $saved);
            if (!$saved) {
                $blocked++;
                continue;
            }
            if ($previous_status !== 'draft') {
                wp_update_post([
                    'ID'          => $word_id,
                    'post_status' => 'draft',
                ]);
            }
            $changed++;
            $history_words[] = [
                'word_id'         => $word_id,
                'previous_note'   => $previous_note,
                'previous_status' => $previous_status,
            ];
        }
        if (!empty($history_words)) {
            ll_tools_wordset_editor_log_action(
                $wordset_id,
                'bulk_missing_audio_review',
                sprintf(_n('Flagged %d word for missing audio.', 'Flagged %d words for missing audio.', $changed, 'll-tools-text-domain'), $changed),
                ['words' => $history_words]
            );
        }
        ll_tools_wordset_editor_finish_bulk_job_batch($bulk_job_id, $selected_word_ids, $changed, $blocked, $bulk_job_has_more);
        ll_tools_wordset_editor_invalidate_wordset($wordset_id);
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'missing_audio_review', $changed, $blocked);
    }

    if ($action === 'missing_image_review') {
        $review_note = __('Missing image review: this word needs an image before it is learner-ready.', 'll-tools-text-domain');
        foreach ($selected_word_ids as $word_id) {
            $has_image = function_exists('ll_tools_word_has_effective_image')
                ? ll_tools_word_has_effective_image($word_id, true)
                : has_post_thumbnail($word_id);
            if ($has_image) {
                $blocked++;
                continue;
            }
            $previous_note = function_exists('ll_tools_get_internal_review_note') ? ll_tools_get_internal_review_note($word_id) : '';
            $previous_status = (string) get_post_status($word_id);
            $next_note = $previous_note;
            if (strpos($previous_note, $review_note) === false) {
                $next_note = trim($previous_note . "\n\n" . $review_note);
            }
            ll_tools_set_internal_review_note($word_id, $next_note, $saved);
            if (!$saved) {
                $blocked++;
                continue;
            }
            if ($previous_status !== 'draft') {
                wp_update_post([
                    'ID'          => $word_id,
                    'post_status' => 'draft',
                ]);
            }
            $changed++;
            $history_words[] = [
                'word_id'         => $word_id,
                'previous_note'   => $previous_note,
                'previous_status' => $previous_status,
            ];
        }
        if (!empty($history_words)) {
            ll_tools_wordset_editor_log_action(
                $wordset_id,
                'bulk_missing_image_review',
                sprintf(_n('Flagged %d word for missing images.', 'Flagged %d words for missing images.', $changed, 'll-tools-text-domain'), $changed),
                ['words' => $history_words]
            );
        }
        ll_tools_wordset_editor_finish_bulk_job_batch($bulk_job_id, $selected_word_ids, $changed, $blocked, $bulk_job_has_more);
        ll_tools_wordset_editor_invalidate_wordset($wordset_id);
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'missing_image_review', $changed, $blocked);
    }

    if ($action === 'trash') {
        foreach ($selected_word_ids as $word_id) {
            $previous_status = (string) get_post_status($word_id);
            $trashed = wp_trash_post($word_id);
            if (!$trashed) {
                $blocked++;
                continue;
            }
            $changed++;
            $history_words[] = [
                'word_id'         => $word_id,
                'previous_status' => $previous_status,
            ];
        }
        if (!empty($history_words)) {
            ll_tools_wordset_editor_log_action(
                $wordset_id,
                'bulk_trash',
                sprintf(_n('Moved %d word to Trash.', 'Moved %d words to Trash.', $changed, 'll-tools-text-domain'), $changed),
                ['words' => $history_words]
            );
        }
        ll_tools_wordset_editor_finish_bulk_job_batch($bulk_job_id, $selected_word_ids, $changed, $blocked, $bulk_job_has_more);
        ll_tools_wordset_editor_invalidate_wordset($wordset_id);
        ll_tools_wordset_editor_redirect_with_notice($wordset_term, $back_url, 'ok', 'trash', $changed, $blocked);
    }
}
add_action('template_redirect', 'll_tools_wordset_page_handle_manager_editor_action', 6);

function ll_tools_wordset_page_manager_editor_notice(): ?array {
    if (!isset($_GET['ll_wordset_manager_editor'])) {
        return null;
    }

    $status = sanitize_key(wp_unslash((string) $_GET['ll_wordset_manager_editor']));
    $result = isset($_GET['ll_wordset_manager_editor_result'])
        ? sanitize_key(wp_unslash((string) $_GET['ll_wordset_manager_editor_result']))
        : '';
    $count = isset($_GET['ll_wordset_manager_editor_count'])
        ? absint(wp_unslash((string) $_GET['ll_wordset_manager_editor_count']))
        : 0;
    $blocked = isset($_GET['ll_wordset_manager_editor_blocked'])
        ? absint(wp_unslash((string) $_GET['ll_wordset_manager_editor_blocked']))
        : 0;

    if ($status !== 'ok') {
        $split_errors = [
            'split_selection' => __('Select at least one word from the category you are splitting.', 'll-tools-text-domain'),
            'split_source' => __('Choose one source category and open Split Category again.', 'll-tools-text-domain'),
            'split_target' => __('Enter a new category name or choose a destination from this word set.', 'll-tools-text-domain'),
            'split_target_same' => __('Choose a destination different from the source category.', 'll-tools-text-domain'),
            'split_target_ambiguous' => __('Choose either a new category or an existing destination.', 'll-tools-text-domain'),
        ];
        return [
            'type'    => 'error',
            'message' => $result === 'category_cleanup_failed'
                ? __('The category was created, but its settings were not saved. Reload the category list, open the category, and try again.', 'll-tools-text-domain')
                : ($split_errors[$result] ?? __('The editor action could not be completed. Check the selection and try again.', 'll-tools-text-domain')),
        ];
    }

    $message = __('Editor action completed.', 'll-tools-text-domain');
    if ($result === 'publish') {
        $message = sprintf(_n('Published %d word.', 'Published %d words.', $count, 'll-tools-text-domain'), $count);
    } elseif ($result === 'draft') {
        $message = sprintf(_n('Moved %d word to draft.', 'Moved %d words to draft.', $count, 'll-tools-text-domain'), $count);
    } elseif (in_array($result, ['add_category', 'remove_category', 'move_category'], true)) {
        $message = sprintf(_n('Updated categories for %d word.', 'Updated categories for %d words.', $count, 'll-tools-text-domain'), $count);
    } elseif ($result === 'split_category') {
        $target_category_id = isset($_GET['ll_wordset_manager_editor_target_category'])
            ? absint(wp_unslash((string) $_GET['ll_wordset_manager_editor_target_category']))
            : 0;
        $target_wordset_id = $target_category_id > 0 && function_exists('ll_tools_get_category_wordset_owner_id')
            ? (int) ll_tools_get_category_wordset_owner_id($target_category_id)
            : 0;
        $can_name_target = current_user_can('manage_options')
            || ($target_wordset_id > 0 && ll_tools_wordset_editor_user_can_manage_categories($target_wordset_id));
        $target_category = $target_category_id > 0 && $can_name_target ? get_term($target_category_id, 'word-category') : null;
        $message = $target_category instanceof WP_Term
            ? sprintf(_n('Moved %1$d word to "%2$s".', 'Moved %1$d words to "%2$s".', $count, 'll-tools-text-domain'), $count, $target_category->name)
            : sprintf(_n('Split %d word into another category.', 'Split %d words into another category.', $count, 'll-tools-text-domain'), $count);
    } elseif ($result === 'missing_audio_review') {
        $message = sprintf(_n('Flagged %d word for missing audio review.', 'Flagged %d words for missing audio review.', $count, 'll-tools-text-domain'), $count);
    } elseif ($result === 'missing_image_review') {
        $message = sprintf(_n('Flagged %d word for missing image review.', 'Flagged %d words for missing image review.', $count, 'll-tools-text-domain'), $count);
    } elseif ($result === 'trash') {
        $message = sprintf(_n('Moved %d word to Trash.', 'Moved %d words to Trash.', $count, 'll-tools-text-domain'), $count);
    } elseif ($result === 'undo') {
        $message = sprintf(_n('Undid %d item.', 'Undid %d items.', $count, 'll-tools-text-domain'), $count);
    } elseif ($result === 'delete_recording') {
        $message = __('Recording moved to Trash.', 'll-tools-text-domain');
    } elseif ($result === 'move_recording') {
        $message = __('Recording moved.', 'll-tools-text-domain');
    } elseif ($result === 'quick_update') {
        $message = $count > 0 ? __('Word updated.', 'll-tools-text-domain') : __('No word changes were needed.', 'll-tools-text-domain');
    } elseif ($result === 'save_filter') {
        $message = __('Saved editor view.', 'll-tools-text-domain');
    } elseif ($result === 'delete_filter') {
        $message = __('Deleted editor view.', 'll-tools-text-domain');
    } elseif ($result === 'bulk_queued') {
        $message = sprintf(_n('Prepared a batch job for %d word.', 'Prepared a batch job for %d words.', $count, 'll-tools-text-domain'), $count);
    } elseif ($result === 'bulk_complete') {
        $message = sprintf(_n('Completed the batch job with %d change.', 'Completed the batch job with %d changes.', $count, 'll-tools-text-domain'), $count);
    }

    if ($blocked > 0) {
        $message .= ' ' . sprintf(_n('%d item was skipped.', '%d items were skipped.', $blocked, 'll-tools-text-domain'), $blocked);
    }

    return [
        'type'    => 'success',
        'message' => $message,
    ];
}

function ll_tools_wordset_editor_status_label(string $status): string {
    if ($status === 'publish') {
        return __('Published', 'll-tools-text-domain');
    }
    if ($status === 'draft') {
        return __('Draft', 'll-tools-text-domain');
    }
    if ($status === 'pending') {
        return __('Pending', 'll-tools-text-domain');
    }
    if ($status === 'private') {
        return __('Private', 'll-tools-text-domain');
    }

    return ucfirst($status);
}

function ll_tools_wordset_editor_icon(string $icon, string $class = 'll-wordset-editor-icon'): string {
    $icon = sanitize_key($icon);
    $base = '<svg class="' . esc_attr($class) . '" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">';
    if ($icon === 'search') {
        return $base . '<circle cx="10.5" cy="10.5" r="5.75" stroke="currentColor" stroke-width="1.9"/><path d="m15 15 4 4" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>';
    }
    if ($icon === 'table') {
        return $base . '<rect x="4" y="5" width="16" height="14" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M4 10h16M9 5v14M15 5v14" stroke="currentColor" stroke-width="1.8"/></svg>';
    }
    if ($icon === 'image') {
        return $base . '<rect x="4" y="5" width="16" height="14" rx="2" stroke="currentColor" stroke-width="1.8"/><circle cx="9" cy="10" r="1.4" fill="currentColor"/><path d="m6.5 17 3.25-3.25L12 16l2.5-3 3 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
    if ($icon === 'audio') {
        return $base . '<path d="M6 9.5v5M9 7.5v9M12 5.5v13M15 7.5v9M18 9.5v5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>';
    }
    if ($icon === 'category') {
        return $base . '<rect x="4.5" y="5" width="6.5" height="6" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="13" y="5" width="6.5" height="6" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="4.5" y="13" width="6.5" height="6" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="13" y="13" width="6.5" height="6" rx="1.5" stroke="currentColor" stroke-width="1.7"/></svg>';
    }
    if ($icon === 'check') {
        return $base . '<path d="M5.5 12.5 10 17l8.5-10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
    if ($icon === 'edit') {
        return $base . '<path d="m5 16.8-.6 2.8 2.8-.6L17.5 8.7 15.3 6.5 5 16.8Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m14 7.8 2.2 2.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
    }
    if ($icon === 'bookmark') {
        return $base . '<path d="M7 5.5h10v14l-5-3.2-5 3.2v-14Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>';
    }
    if ($icon === 'filter') {
        return $base . '<path d="M5 6h14l-5.5 6.2v4.3l-3 1.5v-5.8L5 6Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>';
    }
    if ($icon === 'draft') {
        return $base . '<path d="M6 5.5h8l4 4v9H6v-13Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M14 5.5v4h4M8.5 14h7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
    }
    if ($icon === 'review') {
        return $base . '<path d="M5 6.5h14v10H8l-3 3v-13Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M8.5 10h7M8.5 13h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
    }
    if ($icon === 'trash') {
        return $base . '<path d="M7 8h10M10 8V6h4v2M9 10.5v6M12 10.5v6M15 10.5v6M8 8l.7 11h6.6L16 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
    if ($icon === 'undo') {
        return $base . '<path d="M9 8H5V4" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/><path d="M5.5 8A7 7 0 1 1 6.8 17" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>';
    }

    return $base . '<circle cx="12" cy="12" r="7" stroke="currentColor" stroke-width="1.8"/></svg>';
}

function ll_tools_wordset_editor_recording_play_button(array $recording_row, string $recording_label): string {
    $audio_url = trim((string) ($recording_row['audio_url'] ?? ''));
    if ($audio_url === '') {
        return '';
    }

    $type_slugs = (array) ($recording_row['type_slugs'] ?? []);
    $recording_type = sanitize_key((string) ($type_slugs[0] ?? ''));
    if ($recording_type === '') {
        $recording_type = 'isolation';
    }

    $recording_id = (int) ($recording_row['id'] ?? 0);
    $play_label = sprintf(__('Play %s recording', 'll-tools-text-domain'), $recording_label);
    $recording_id_attr = $recording_id > 0 ? ' data-recording-id="' . esc_attr((string) $recording_id) . '"' : '';

    $button = '<button type="button" class="ll-wordset-editor-recording-play ll-study-recording-btn ll-study-recording-btn--' . esc_attr($recording_type) . '" data-ll-wordset-editor-audio data-audio-url="' . esc_url($audio_url) . '" data-recording-type="' . esc_attr($recording_type) . '"' . $recording_id_attr . ' aria-label="' . esc_attr($play_label) . '" title="' . esc_attr($play_label) . '">';
    $button .= '<span class="ll-study-recording-icon" aria-hidden="true"></span>';
    $button .= '<span class="ll-study-recording-visualizer" aria-hidden="true">';
    for ($i = 0; $i < 4; $i++) {
        $button .= '<span class="bar"></span>';
    }
    $button .= '</span>';
    $button .= '</button>';

    return $button;
}

function ll_tools_wordset_editor_render_word_text_field(array $field, bool $zazaki_title = false): string {
    $key = sanitize_key((string) ($field['key'] ?? ''));
    $label = trim((string) ($field['label'] ?? ''));
    $value = trim((string) ($field['value'] ?? ''));
    if ($key === '' || $label === '' || $value === '') {
        return '';
    }

    return '<div class="ll-wordset-editor-word-field" data-ll-wordset-editor-field="' . esc_attr($key) . '">'
        . '<dt>' . esc_html($label) . '</dt>'
        . '<dd data-ll-wordset-editor-field-value="' . esc_attr($key) . '"'
        . ($zazaki_title && $key === 'word_text' ? ' data-ll-zza' : '') . '>' . esc_html($value) . '</dd>'
        . '</div>';
}

function ll_tools_wordset_editor_render_metadata_tag(array $tag): string {
    $key = sanitize_key((string) ($tag['key'] ?? ''));
    $label = trim((string) ($tag['label'] ?? ''));
    $value = trim((string) ($tag['value'] ?? ''));
    if ($key === '' || $label === '' || $value === '') {
        return '';
    }

    $classes = 'll-wordset-editor-meta-tag ll-wordset-editor-meta-tag--' . sanitize_html_class($key);
    $role = sanitize_key((string) ($tag['role'] ?? ''));
    if ($role !== '') {
        $classes .= ' ll-wordset-editor-meta-tag--' . sanitize_html_class($role);
    }
    $style = trim((string) ($tag['style'] ?? ''));
    $html = trim((string) ($tag['html'] ?? ''));
    $value_html = $html !== '' ? $html : esc_html($value);

    return '<span class="' . esc_attr($classes) . '" data-ll-wordset-editor-meta="' . esc_attr($key) . '"' . ($style !== '' ? ' style="' . esc_attr($style) . '"' : '') . ' title="' . esc_attr($label . ': ' . $value) . '">'
        . '<span class="ll-wordset-editor-meta-tag__label">' . esc_html($label) . '</span>'
        . '<span class="ll-wordset-editor-meta-tag__value">' . $value_html . '</span>'
        . '</span>';
}

function ll_tools_wordset_editor_render_recording_text_field(string $key, string $label, string $value): string {
    $key = sanitize_key($key);
    $label = trim($label);
    $value = trim($value);
    if ($key === '' || $label === '' || $value === '') {
        return '';
    }

    return '<div class="ll-wordset-editor-recording-text-field" data-ll-wordset-editor-recording-field="' . esc_attr($key) . '">'
        . '<dt>' . esc_html($label) . '</dt>'
        . '<dd data-ll-wordset-editor-recording-field-value="' . esc_attr($key) . '"'
        . ($key === 'recording_text' ? ' data-ll-zza' : '') . '>' . esc_html($value) . '</dd>'
        . '</div>';
}

function ll_tools_wordset_editor_category_filter_summary_label(array $selected_labels): string {
    $count = count($selected_labels);
    if ($count <= 0) {
        return __('All', 'll-tools-text-domain');
    }
    if ($count === 1) {
        return (string) $selected_labels[0];
    }

    return sprintf(_n('%d category', '%d categories', $count, 'll-tools-text-domain'), $count);
}

function ll_tools_wordset_editor_render_category_filter_dropdown(array $category_rows, array $filters, array $category_filter_ids): string {
    $selected_ids = ll_tools_wordset_editor_get_filter_category_ids($filters);
    $selected_lookup = array_fill_keys($selected_ids, true);
    $available_lookup = array_fill_keys(ll_tools_wordset_editor_normalize_category_filter_ids($category_filter_ids), true);
    $options = [];
    $selected_labels = [];

    foreach ($category_rows as $category_row) {
        $category_id = (int) ($category_row['id'] ?? 0);
        if ($category_id <= 0 || !isset($available_lookup[$category_id])) {
            continue;
        }

        $label = ll_tools_wordset_editor_category_row_label($category_row);
        $selected = isset($selected_lookup[$category_id]);
        if ($selected) {
            $selected_labels[] = $label;
        }
        $options[] = [
            'id'       => $category_id,
            'label'    => $label,
            'selected' => $selected,
        ];
    }

    $category_state = sanitize_key((string) ($filters['category_state'] ?? ''));
    if ($category_state === ll_tools_wordset_editor_uncategorized_filter_value()) {
        $selected_labels[] = __('No category', 'll-tools-text-domain');
    }
    $summary = ll_tools_wordset_editor_category_filter_summary_label($selected_labels);

    ob_start();
    ?>
    <details class="ll-wordset-editor-multiselect" data-ll-wordset-editor-category-filter data-ll-wordset-editor-category-all-label="<?php echo esc_attr__('All', 'll-tools-text-domain'); ?>" data-ll-wordset-editor-category-count-label="<?php echo esc_attr__('%d categories', 'll-tools-text-domain'); ?>">
        <summary class="ll-wordset-editor-multiselect__summary">
            <span data-ll-wordset-editor-category-filter-summary><?php echo esc_html($summary); ?></span>
        </summary>
        <div class="ll-wordset-editor-multiselect__panel">
            <?php if (empty($options)) : ?>
                <p class="ll-wordset-editor-multiselect__empty"><?php echo esc_html__('No matching categories', 'll-tools-text-domain'); ?></p>
            <?php else : ?>
                <?php foreach ($options as $option) : ?>
                    <label class="ll-wordset-editor-multiselect__option" data-ll-wordset-editor-category-filter-option data-ll-wordset-editor-category-filter-option-id="<?php echo esc_attr((string) ((int) $option['id'])); ?>">
                        <input type="checkbox" name="ll_editor_category[]" value="<?php echo esc_attr((string) ((int) $option['id'])); ?>" data-ll-wordset-editor-category-filter-input <?php checked(!empty($option['selected'])); ?> />
                        <span data-ll-wordset-editor-category-filter-label><?php echo esc_html((string) $option['label']); ?></span>
                    </label>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </details>
    <?php
    return trim((string) ob_get_clean());
}

function ll_tools_wordset_editor_sort_link(WP_Term $wordset_term, string $key, string $label, array $filters, string $back_url = ''): string {
    $key = sanitize_key($key);
    $current_sort = sanitize_key((string) ($filters['sort'] ?? 'word'));
    $current_dir = ((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
    $next_dir = ($current_sort === $key && $current_dir === 'asc') ? 'desc' : 'asc';
    $query = ll_tools_wordset_editor_filter_query_args_from_filters($filters);
    unset($query['ll_editor_sort'], $query['ll_editor_dir']);
    $query = array_merge([
        'll_wordset_tool' => 'editor',
        'll_editor_sort' => $key,
        'll_editor_dir' => $next_dir,
    ], $query);
    if ($back_url !== '') {
        $query['ll_wordset_back'] = $back_url;
    }

    $url = add_query_arg($query, ll_tools_get_wordset_page_view_url($wordset_term, 'settings'));
    $classes = 'll-wordset-editor-sort-link';
    if ($current_sort === $key) {
        $classes .= ' is-active is-' . $current_dir;
    }
    $indicator = $current_sort === $key
        ? ($current_dir === 'asc' ? '^' : 'v')
        : '<>';

    return '<a class="' . esc_attr($classes) . '" href="' . esc_url($url) . '"><span>' . esc_html($label) . '</span><span class="ll-wordset-editor-sort-link__icon" aria-hidden="true">' . esc_html($indicator) . '</span></a>';
}

function ll_tools_wordset_editor_render_split_panel(
    int $wordset_id,
    array $filters,
    array $category_rows,
    array $available_category_ids,
    string $action_url,
    string $back_url,
    int $total_filtered,
    string $selection_form_id = ''
): string {
    if (empty($filters['split']) || !ll_tools_wordset_editor_user_can_manage_categories($wordset_id)) {
        return '';
    }

    $source_category_ids = ll_tools_wordset_editor_get_filter_category_ids($filters);
    if (count($source_category_ids) !== 1) {
        return '';
    }

    $source_category_id = (int) $source_category_ids[0];
    if ($source_category_id <= 0 || !in_array($source_category_id, $available_category_ids, true)) {
        return '';
    }

    $source_label = '';
    foreach ($category_rows as $category_row) {
        if ((int) ($category_row['id'] ?? 0) === $source_category_id) {
            $source_label = ll_tools_wordset_editor_category_row_label($category_row);
            break;
        }
    }
    if ($source_label === '') {
        $source_category = get_term($source_category_id, 'word-category');
        $source_label = ($source_category instanceof WP_Term && !is_wp_error($source_category)) ? (string) $source_category->name : '';
    }
    if ($source_label === '') {
        return '';
    }

    if ($selection_form_id === '') {
        $selection_form_id = 'll-wordset-editor-split-' . $wordset_id;
    }
    ob_start();
    ?>
    <section id="ll-wordset-editor-split-destination" class="ll-wordset-settings-card ll-wordset-editor-split" aria-label="<?php echo esc_attr__('Split category', 'll-tools-text-domain'); ?>">
        <div class="ll-wordset-editor-panel-head">
            <div>
                <h2 class="ll-wordset-settings-card__title"><?php echo esc_html__('2. Choose destination', 'll-tools-text-domain'); ?></h2>
                <p class="ll-wordset-editor-split__summary">
                    <?php
                    echo esc_html__('Published words stay published; draft words stay drafts.', 'll-tools-text-domain');
                    ?>
                </p>
            </div>
        </div>
        <form id="<?php echo esc_attr($selection_form_id); ?>" class="ll-wordset-editor-split-form" method="post" action="<?php echo esc_url($action_url); ?>" data-ll-wordset-editor-split-form data-ll-wordset-editor-empty-selection="<?php echo esc_attr__('Select at least one word above.', 'll-tools-text-domain'); ?>" data-ll-wordset-editor-category-required="<?php echo esc_attr__('Enter a new category name or choose an existing category.', 'll-tools-text-domain'); ?>">
            <input type="hidden" name="ll_wordset_manager_editor_wordset_id" value="<?php echo esc_attr((string) $wordset_id); ?>" />
            <input type="hidden" name="ll_wordset_manager_editor_action" value="split_category" />
            <input type="hidden" name="ll_wordset_tool" value="editor" />
            <input type="hidden" name="ll_wordset_back" value="<?php echo esc_attr($back_url); ?>" />
            <?php echo ll_tools_wordset_editor_filter_hidden_inputs($filters); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo ll_tools_wordset_editor_nonce_input($wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <div class="ll-wordset-editor-split-form__grid">
                <label class="ll-wordset-editor-field">
                    <span class="ll-wordset-editor-field__label"><?php echo esc_html__('Destination', 'll-tools-text-domain'); ?></span>
                    <select data-ll-wordset-editor-split-target-mode>
                        <option value="new"><?php echo esc_html__('New category', 'll-tools-text-domain'); ?></option>
                        <option value="existing"><?php echo esc_html__('Existing category', 'll-tools-text-domain'); ?></option>
                    </select>
                </label>
                <label class="ll-wordset-editor-field" data-ll-wordset-editor-split-new>
                    <span class="ll-wordset-editor-field__label"><?php echo esc_html__('New category name', 'll-tools-text-domain'); ?></span>
                    <input type="text" name="ll_wordset_editor_new_category_name" required />
                </label>
                <label class="ll-wordset-editor-field" data-ll-wordset-editor-split-existing hidden>
                    <span class="ll-wordset-editor-field__label"><?php echo esc_html__('Existing target', 'll-tools-text-domain'); ?></span>
                    <select name="ll_wordset_editor_target_category" disabled>
                        <option value=""><?php echo esc_html__('Choose category', 'll-tools-text-domain'); ?></option>
                        <?php foreach ($category_rows as $category_row) : ?>
                            <?php $category_id = (int) ($category_row['id'] ?? 0); ?>
                            <?php if ($category_id <= 0 || $category_id === $source_category_id || !in_array($category_id, $available_category_ids, true)) { continue; } ?>
                            <option value="<?php echo esc_attr((string) $category_id); ?>"><?php echo esc_html(ll_tools_wordset_editor_category_row_label($category_row)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <details class="ll-wordset-editor-split__advanced" data-ll-wordset-editor-split-new>
                <summary><?php echo esc_html__('Category settings', 'll-tools-text-domain'); ?></summary>
                <label class="ll-wordset-editor-toggle ll-wordset-editor-toggle--split-copy">
                    <input type="checkbox" name="ll_wordset_editor_copy_category_settings" value="1" checked />
                    <span><?php echo esc_html__('Copy quiz, game, and recording settings', 'll-tools-text-domain'); ?></span>
                </label>
            </details>
            <p class="ll-wordset-editor-split__error" data-ll-wordset-editor-split-error role="alert" hidden></p>
            <div class="ll-wordset-editor-split__footer">
                <span class="ll-wordset-editor-selected-count" data-ll-wordset-editor-selected-count aria-live="polite"><?php echo esc_html__('0 selected', 'll-tools-text-domain'); ?></span>
                <button type="submit" class="ll-wordset-settings-action ll-wordset-settings-action--primary" data-ll-wordset-editor-split-submit disabled>
                    <?php echo ll_tools_wordset_editor_icon('category'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span><?php echo esc_html__('Move selected words', 'll-tools-text-domain'); ?></span>
                </button>
            </div>
        </form>
    </section>
    <?php

    return (string) ob_get_clean();
}

function ll_tools_wordset_editor_render_bulk_job_panel(array $job, int $wordset_id, string $action_url, string $back_url): string {
    if (!ll_tools_wordset_editor_bulk_job_is_accessible($job, $wordset_id)) {
        return '';
    }

    $status = sanitize_key((string) ($job['status'] ?? 'pending'));
    $total = max(0, (int) ($job['total'] ?? 0));
    $processed = min($total, max(0, (int) ($job['processed'] ?? 0)));
    $changed = max(0, (int) ($job['changed'] ?? 0));
    $blocked = max(0, (int) ($job['blocked'] ?? 0));
    $progress_max = max(1, $total);

    ob_start();
    ?>
    <section class="ll-wordset-settings-card ll-wordset-editor-bulk-job" aria-label="<?php echo esc_attr__('Bulk action progress', 'll-tools-text-domain'); ?>">
        <div class="ll-wordset-editor-panel-head">
            <h2 id="ll-wordset-editor-bulk-job-title" class="ll-wordset-settings-card__title"><?php echo esc_html__('Bulk action progress', 'll-tools-text-domain'); ?></h2>
            <span class="ll-wordset-editor-history__hint">
                <?php echo esc_html(sprintf(__('Processed %1$d of %2$d. %3$d changed, %4$d skipped.', 'll-tools-text-domain'), $processed, $total, $changed, $blocked)); ?>
            </span>
        </div>
        <progress aria-labelledby="ll-wordset-editor-bulk-job-title" value="<?php echo esc_attr((string) $processed); ?>" max="<?php echo esc_attr((string) $progress_max); ?>">
            <?php echo esc_html(sprintf(__('%1$d of %2$d', 'll-tools-text-domain'), $processed, $total)); ?>
        </progress>
        <?php if ($status !== 'complete') : ?>
            <form method="post" action="<?php echo esc_url($action_url); ?>">
                <input type="hidden" name="ll_wordset_manager_editor_wordset_id" value="<?php echo esc_attr((string) $wordset_id); ?>" />
                <input type="hidden" name="ll_wordset_manager_editor_action" value="process_bulk_job" />
                <input type="hidden" name="ll_wordset_editor_bulk_job_id" value="<?php echo esc_attr((string) ($job['id'] ?? '')); ?>" />
                <input type="hidden" name="ll_wordset_tool" value="editor" />
                <input type="hidden" name="ll_wordset_back" value="<?php echo esc_attr($back_url); ?>" />
                <?php echo ll_tools_wordset_editor_nonce_input($wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <button type="submit" class="ll-wordset-settings-action ll-wordset-settings-action--primary">
                    <?php echo ll_tools_wordset_editor_icon('check'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span><?php echo esc_html__('Continue batch', 'll-tools-text-domain'); ?></span>
                </button>
            </form>
        <?php else : ?>
            <p class="ll-wordset-settings-empty"><?php echo esc_html__('Batch complete.', 'll-tools-text-domain'); ?></p>
        <?php endif; ?>
    </section>
    <?php

    return (string) ob_get_clean();
}

function ll_tools_wordset_page_render_settings_editor_tool(WP_Term $wordset_term, int $wordset_id, string $back_url, array $category_rows): string {
    $action_url = ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor', $back_url);
    $filters = ll_tools_wordset_editor_get_filters();
    $per_page = 75;
    $paged = max(1, (int) ($filters['paged'] ?? 1));
    $available_category_ids = ll_tools_wordset_editor_get_available_category_ids($category_rows);
    $use_paged_word_query = ll_tools_wordset_editor_can_use_paged_query($filters, $wordset_id, $category_rows);
    $use_filtered_sql = ll_tools_wordset_editor_requires_filtered_sql($filters, $wordset_id, $category_rows);

    if ($use_paged_word_query) {
        $query_options = [
            'posts_per_page' => $per_page,
            'paged'          => $paged,
            'no_found_rows'  => false,
        ];
        $query_result = $use_filtered_sql
            ? ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, $filters, $query_options)
            : ll_tools_wordset_editor_query_word_ids($wordset_id, $filters, $query_options);
        $total_filtered = max(0, (int) ($query_result['total'] ?? 0));
        $total_pages = max(1, (int) ceil($total_filtered / $per_page));
        if ($paged > $total_pages) {
            $paged = $total_pages;
            $query_options['paged'] = $paged;
            $query_result = $use_filtered_sql
                ? ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, $filters, $query_options)
                : ll_tools_wordset_editor_query_word_ids($wordset_id, $filters, $query_options);
        }
        $page_word_ids = ll_tools_wordset_editor_normalize_word_ids((array) ($query_result['ids'] ?? []));
        $row_filters = $use_filtered_sql ? [
            'q'              => '',
            'exact'          => false,
            'category'       => 0,
            'categories'     => [],
            'category_state' => '',
            'status'         => '',
            'image'          => '',
            'recording'      => '',
            'sort'           => 'word',
            'dir'            => 'asc',
        ] : $filters;
        $data = ll_tools_wordset_editor_build_rows($wordset_id, $category_rows, $row_filters, [
            'hydrate_details' => false,
            'hydrate_images'  => false,
            'word_ids'        => $page_word_ids,
            'sort_rows'       => !$use_filtered_sql,
        ]);
        $page_rows = ll_tools_wordset_editor_hydrate_display_rows((array) ($data['rows'] ?? []), $wordset_id);
        $summary = $use_filtered_sql
            ? ll_tools_wordset_editor_get_filtered_aggregate_summary($wordset_id, $category_rows, $filters, $total_filtered)
            : ll_tools_wordset_editor_get_aggregate_summary($wordset_id, $filters, $total_filtered);
        $category_filter_ids = $use_filtered_sql
            ? ll_tools_wordset_editor_get_filtered_category_ids($wordset_id, $category_rows, $filters)
            : $available_category_ids;
    } else {
        $data = ll_tools_wordset_editor_build_rows($wordset_id, $category_rows, $filters, [
            'hydrate_details' => false,
            'hydrate_images'  => false,
        ]);
        $rows = (array) ($data['rows'] ?? []);
        $summary = (array) ($data['summary'] ?? []);
        $category_filter_ids = (array) ($data['category_filter_ids'] ?? []);
        $total_filtered = count($rows);
        $total_pages = max(1, (int) ceil($total_filtered / $per_page));
        if ($paged > $total_pages) {
            $paged = $total_pages;
        }
        $page_rows = ll_tools_wordset_editor_hydrate_display_rows(
            array_slice($rows, ($paged - 1) * $per_page, $per_page),
            $wordset_id
        );
    }
    $can_manage_wordset_categories = ll_tools_wordset_editor_user_can_manage_categories($wordset_id);
    $split_source_ids = ll_tools_wordset_editor_get_filter_category_ids($filters);
    $is_split = !empty($filters['split']) && $can_manage_wordset_categories
        && count($split_source_ids) === 1 && in_array((int) $split_source_ids[0], $available_category_ids, true);
    if (!$is_split) {
        ll_tools_word_copy_enqueue_assets($wordset_id);
    }
    $recent_actions = ll_tools_wordset_editor_get_recent_actions($wordset_id, 8);
    $reset_url = $action_url;
    $bulk_form_id = 'll-wordset-editor-bulk-' . (int) $wordset_id;
    if ($is_split) {
        $bulk_form_id = 'll-wordset-editor-split-' . (int) $wordset_id;
        $reset_url = add_query_arg([
            'll_editor_split_category' => '1',
            'll_editor_category' => (int) $split_source_ids[0],
        ], $action_url);
    }
    $page_word_ids = ll_tools_wordset_editor_normalize_word_ids(wp_list_pluck($page_rows, 'id'));
    if (!$is_split && !empty($page_word_ids) && function_exists('ll_tools_word_edit_modal_enqueue_assets')) {
        ll_tools_word_edit_modal_enqueue_assets($wordset_id, $page_word_ids);
    }
    $recordings_by_word_id = $is_split ? [] : ll_tools_wordset_editor_get_recordings_for_word_ids($page_word_ids, $wordset_id);
    $recording_transcription_label = ll_tools_wordset_editor_get_recording_transcription_label($wordset_id);
    $recording_transcription_enabled = ll_tools_wordset_editor_recording_transcription_enabled($wordset_id);
    $saved_filters = ll_tools_wordset_editor_get_saved_filters($wordset_id);
    $history_filters = ll_tools_wordset_editor_get_history_filters();
    $history_rows = ll_tools_wordset_editor_get_filtered_history($wordset_id, $history_filters);
    $bulk_job = ll_tools_wordset_editor_get_visible_bulk_job($wordset_id);
    $history_per_page = 20;
    $history_paged = max(1, (int) ($history_filters['paged'] ?? 1));
    $history_total_pages = max(1, (int) ceil(count($history_rows) / $history_per_page));
    if ($history_paged > $history_total_pages) {
        $history_paged = $history_total_pages;
    }
    $history_page_rows = array_slice($history_rows, ($history_paged - 1) * $history_per_page, $history_per_page);
    $editor_base_url = add_query_arg([
        'll_wordset_tool' => 'editor',
    ], ll_tools_get_wordset_page_view_url($wordset_term, 'settings'));
    if ($back_url !== '') {
        $editor_base_url = add_query_arg('ll_wordset_back', $back_url, $editor_base_url);
    }
    $all_words_url = $editor_base_url;
    $missing_audio_url = add_query_arg([
        'll_wordset_tool' => 'editor',
        'll_editor_recording' => 'missing',
    ], $editor_base_url);
    $missing_image_url = add_query_arg([
        'll_wordset_tool' => 'editor',
        'll_editor_image' => 'missing',
    ], $editor_base_url);
    $recent_actions_url = $editor_base_url . '#ll-wordset-editor-history';
    $selected_filter_category_ids = ll_tools_wordset_editor_get_filter_category_ids($filters);
    $modal_category_id = count($selected_filter_category_ids) === 1
        ? (int) $selected_filter_category_ids[0]
        : 0;

    ob_start();
    ?>
    <section class="ll-wordset-settings-page ll-wordset-editor" data-ll-wordset-editor data-ll-wordset-id="<?php echo esc_attr((string) $wordset_id); ?>" data-ll-wordset-editor-category-id="<?php echo esc_attr((string) $modal_category_id); ?>" data-ll-wordset-editor-review-note-label="<?php echo esc_attr__('Review note', 'll-tools-text-domain'); ?>" data-ll-wordset-editor-word-details-label="<?php echo esc_attr__('Word details', 'll-tools-text-domain'); ?>" data-ll-wordset-editor-selected-singular="<?php echo esc_attr__('1 selected', 'll-tools-text-domain'); ?>" data-ll-wordset-editor-selected-plural="<?php echo esc_attr__('%d selected', 'll-tools-text-domain'); ?>" data-ll-wordset-editor-all-filtered="<?php echo esc_attr(sprintf(_n('All %d filtered word selected', 'All %d filtered words selected', $total_filtered, 'll-tools-text-domain'), $total_filtered)); ?>">
        <?php if ($is_split) : ?>
            <div id="ll-wordset-editor-split" class="ll-wordset-editor-split-intro">
                <h2 class="ll-wordset-settings-card__title"><?php echo esc_html__('Split Category', 'll-tools-text-domain'); ?></h2>
                <p><?php
                    $source_term = get_term((int) $split_source_ids[0], 'word-category');
                    echo esc_html(sprintf(__('Select the words to move out of %s, then choose their destination below.', 'll-tools-text-domain'), $source_term instanceof WP_Term ? $source_term->name : ''));
                ?></p>
            </div>
            <details class="ll-wordset-editor-split-filters" <?php echo (!empty($filters['q']) || !empty($filters['status']) || !empty($filters['image']) || !empty($filters['recording'])) ? 'open' : ''; ?>>
                <summary><?php echo esc_html__('Find words (optional)', 'll-tools-text-domain'); ?></summary>
        <?php else : ?>
        <div class="ll-wordset-editor-stats" aria-label="<?php echo esc_attr__('Wordset editor summary', 'll-tools-text-domain'); ?>">
            <a class="ll-wordset-editor-stat" href="<?php echo esc_url($all_words_url); ?>" aria-label="<?php echo esc_attr__('Show all words', 'll-tools-text-domain'); ?>">
                <?php echo ll_tools_wordset_editor_icon('table'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span class="ll-wordset-editor-stat__value"><?php echo esc_html((string) ((int) ($summary['total'] ?? 0))); ?></span>
                <span class="ll-wordset-editor-stat__label"><?php echo esc_html__('Words', 'll-tools-text-domain'); ?></span>
            </a>
            <a class="ll-wordset-editor-stat" href="<?php echo esc_url($missing_audio_url); ?>" aria-label="<?php echo esc_attr__('Show words missing published audio', 'll-tools-text-domain'); ?>">
                <?php echo ll_tools_wordset_editor_icon('audio'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span class="ll-wordset-editor-stat__value"><?php echo esc_html((string) ((int) ($summary['missing_audio'] ?? 0))); ?></span>
                <span class="ll-wordset-editor-stat__label"><?php echo esc_html__('Missing audio', 'll-tools-text-domain'); ?></span>
            </a>
            <a class="ll-wordset-editor-stat" href="<?php echo esc_url($missing_image_url); ?>" aria-label="<?php echo esc_attr__('Show words missing images', 'll-tools-text-domain'); ?>">
                <?php echo ll_tools_wordset_editor_icon('image'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span class="ll-wordset-editor-stat__value"><?php echo esc_html((string) ((int) ($summary['missing_image'] ?? 0))); ?></span>
                <span class="ll-wordset-editor-stat__label"><?php echo esc_html__('Missing images', 'll-tools-text-domain'); ?></span>
            </a>
            <a class="ll-wordset-editor-stat" href="<?php echo esc_url($recent_actions_url); ?>" aria-label="<?php echo esc_attr__('Jump to recent actions', 'll-tools-text-domain'); ?>">
                <?php echo ll_tools_wordset_editor_icon('undo'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span class="ll-wordset-editor-stat__value"><?php echo esc_html((string) count($recent_actions)); ?></span>
                <span class="ll-wordset-editor-stat__label"><?php echo esc_html__('Recent actions', 'll-tools-text-domain'); ?></span>
            </a>
        </div>
        <?php endif; ?>

        <form class="ll-wordset-settings-card ll-wordset-editor-filters" method="get" action="<?php echo esc_url(ll_tools_get_wordset_page_view_url($wordset_term, 'settings')); ?>">
            <input type="hidden" name="ll_wordset_tool" value="editor" />
            <input type="hidden" name="ll_editor_sort" value="<?php echo esc_attr((string) ($filters['sort'] ?? 'word')); ?>" />
            <input type="hidden" name="ll_editor_dir" value="<?php echo esc_attr((string) ($filters['dir'] ?? 'asc')); ?>" />
            <?php if (!empty($filters['split'])) : ?>
                <input type="hidden" name="ll_editor_split_category" value="1" />
            <?php endif; ?>
            <?php if ((string) ($filters['category_state'] ?? '') !== '') : ?>
                <input type="hidden" name="ll_editor_category_state" value="<?php echo esc_attr((string) $filters['category_state']); ?>" />
            <?php endif; ?>
            <?php if ($back_url !== '') : ?>
                <input type="hidden" name="ll_wordset_back" value="<?php echo esc_attr($back_url); ?>" />
            <?php endif; ?>
            <div class="ll-wordset-editor-filters__grid">
                <div class="ll-wordset-editor-field ll-wordset-editor-field--search">
                    <label class="ll-wordset-editor-field__label" for="ll-wordset-editor-search-<?php echo esc_attr((string) $wordset_id); ?>">
                        <?php echo ll_tools_wordset_editor_icon('search'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__('Word or translation', 'll-tools-text-domain'); ?>
                    </label>
                    <input id="ll-wordset-editor-search-<?php echo esc_attr((string) $wordset_id); ?>" type="search" name="ll_editor_q" value="<?php echo esc_attr((string) ($filters['q'] ?? '')); ?>" />
                    <label class="ll-wordset-editor-toggle ll-wordset-editor-toggle--exact">
                        <input type="checkbox" name="ll_editor_exact" value="1" <?php checked(!empty($filters['exact'])); ?> />
                        <span><?php echo esc_html__('Exact letters + diacritics', 'll-tools-text-domain'); ?></span>
                    </label>
                </div>
                <?php if ($is_split) : ?>
                    <input type="hidden" name="ll_editor_category" value="<?php echo esc_attr((string) $split_source_ids[0]); ?>" />
                <?php else : ?>
                <label class="ll-wordset-editor-field">
                    <span class="ll-wordset-editor-field__label"><?php echo ll_tools_wordset_editor_icon('category'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__('Category', 'll-tools-text-domain'); ?></span>
                    <?php echo ll_tools_wordset_editor_render_category_filter_dropdown($category_rows, $filters, $category_filter_ids); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </label>
                <?php endif; ?>
                <label class="ll-wordset-editor-field">
                    <span class="ll-wordset-editor-field__label"><?php echo ll_tools_wordset_editor_icon('draft'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__('Status', 'll-tools-text-domain'); ?></span>
                    <select name="ll_editor_status">
                        <option value=""><?php echo esc_html__('All', 'll-tools-text-domain'); ?></option>
                        <option value="publish" <?php selected((string) ($filters['status'] ?? ''), 'publish'); ?>><?php echo esc_html__('Published', 'll-tools-text-domain'); ?></option>
                        <option value="draft" <?php selected((string) ($filters['status'] ?? ''), 'draft'); ?>><?php echo esc_html__('Draft', 'll-tools-text-domain'); ?></option>
                        <option value="pending" <?php selected((string) ($filters['status'] ?? ''), 'pending'); ?>><?php echo esc_html__('Pending', 'll-tools-text-domain'); ?></option>
                        <option value="private" <?php selected((string) ($filters['status'] ?? ''), 'private'); ?>><?php echo esc_html__('Private', 'll-tools-text-domain'); ?></option>
                    </select>
                </label>
                <label class="ll-wordset-editor-field">
                    <span class="ll-wordset-editor-field__label"><?php echo ll_tools_wordset_editor_icon('image'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__('Image', 'll-tools-text-domain'); ?></span>
                    <select name="ll_editor_image">
                        <option value=""><?php echo esc_html__('All', 'll-tools-text-domain'); ?></option>
                        <option value="has" <?php selected((string) ($filters['image'] ?? ''), 'has'); ?>><?php echo esc_html__('Has image', 'll-tools-text-domain'); ?></option>
                        <option value="missing" <?php selected((string) ($filters['image'] ?? ''), 'missing'); ?>><?php echo esc_html__('Missing image', 'll-tools-text-domain'); ?></option>
                    </select>
                </label>
                <label class="ll-wordset-editor-field">
                    <span class="ll-wordset-editor-field__label"><?php echo ll_tools_wordset_editor_icon('audio'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__('Recording', 'll-tools-text-domain'); ?></span>
                    <select name="ll_editor_recording">
                        <option value=""><?php echo esc_html__('All', 'll-tools-text-domain'); ?></option>
                        <option value="has" <?php selected((string) ($filters['recording'] ?? ''), 'has'); ?>><?php echo esc_html__('Has published audio', 'll-tools-text-domain'); ?></option>
                        <option value="missing" <?php selected((string) ($filters['recording'] ?? ''), 'missing'); ?>><?php echo esc_html__('Missing audio', 'll-tools-text-domain'); ?></option>
                    </select>
                </label>
            </div>
            <div class="ll-wordset-editor-filters__actions">
                <button type="submit" class="ll-wordset-settings-action ll-wordset-settings-action--primary">
                    <?php echo ll_tools_wordset_editor_icon('search'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span><?php echo esc_html__('Filter', 'll-tools-text-domain'); ?></span>
                </button>
                <a class="ll-wordset-settings-action ll-wordset-settings-action--secondary" href="<?php echo esc_url($reset_url); ?>">
                    <span><?php echo esc_html__('Reset', 'll-tools-text-domain'); ?></span>
                </a>
            </div>
        </form>

        <?php if ($is_split) : ?>
            </details>
        <?php else : ?>
        <section class="ll-wordset-settings-card ll-wordset-editor-saved-views" aria-label="<?php echo esc_attr__('Saved editor views', 'll-tools-text-domain'); ?>">
            <div class="ll-wordset-editor-panel-head">
                <h2 class="ll-wordset-settings-card__title"><?php echo esc_html__('Saved views', 'll-tools-text-domain'); ?></h2>
                <form method="post" action="<?php echo esc_url($action_url); ?>" class="ll-wordset-editor-saved-view-form">
                    <input type="hidden" name="ll_wordset_manager_editor_wordset_id" value="<?php echo esc_attr((string) $wordset_id); ?>" />
                    <input type="hidden" name="ll_wordset_manager_editor_action" value="save_filter" />
                    <input type="hidden" name="ll_wordset_tool" value="editor" />
                    <input type="hidden" name="ll_wordset_back" value="<?php echo esc_attr($back_url); ?>" />
                    <?php echo ll_tools_wordset_editor_filter_hidden_inputs($filters); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php echo ll_tools_wordset_editor_nonce_input($wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <label class="screen-reader-text" for="ll-wordset-editor-filter-name"><?php echo esc_html__('Saved view name', 'll-tools-text-domain'); ?></label>
                    <input id="ll-wordset-editor-filter-name" type="text" name="ll_wordset_editor_filter_name" placeholder="<?php echo esc_attr__('View name', 'll-tools-text-domain'); ?>" required />
                    <button type="submit" class="ll-wordset-editor-icon-button" aria-label="<?php echo esc_attr__('Save current view', 'll-tools-text-domain'); ?>" title="<?php echo esc_attr__('Save current view', 'll-tools-text-domain'); ?>">
                        <?php echo ll_tools_wordset_editor_icon('bookmark'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </button>
                </form>
            </div>
            <?php if (empty($saved_filters)) : ?>
                <p class="ll-wordset-settings-empty"><?php echo esc_html__('No saved views yet.', 'll-tools-text-domain'); ?></p>
            <?php else : ?>
                <div class="ll-wordset-editor-saved-view-list">
                    <?php foreach ($saved_filters as $saved_filter) : ?>
                        <?php
                        $saved_filter_args = ll_tools_wordset_editor_filter_query_args_from_filters((array) ($saved_filter['filters'] ?? []));
                        $saved_filter_args['ll_wordset_tool'] = 'editor';
                        if ($back_url !== '') {
                            $saved_filter_args['ll_wordset_back'] = $back_url;
                        }
                        $saved_filter_url = add_query_arg($saved_filter_args, ll_tools_get_wordset_page_view_url($wordset_term, 'settings'));
                        ?>
                        <div class="ll-wordset-editor-saved-view">
                            <a href="<?php echo esc_url($saved_filter_url); ?>">
                                <?php echo ll_tools_wordset_editor_icon('filter'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <span><?php echo esc_html((string) ($saved_filter['name'] ?? '')); ?></span>
                            </a>
                            <form method="post" action="<?php echo esc_url($action_url); ?>" data-ll-wordset-editor-confirm="<?php echo esc_attr__('Delete this saved view?', 'll-tools-text-domain'); ?>">
                                <input type="hidden" name="ll_wordset_manager_editor_wordset_id" value="<?php echo esc_attr((string) $wordset_id); ?>" />
                                <input type="hidden" name="ll_wordset_manager_editor_action" value="delete_filter" />
                                <input type="hidden" name="ll_wordset_editor_filter_id" value="<?php echo esc_attr((string) ($saved_filter['id'] ?? '')); ?>" />
                                <input type="hidden" name="ll_wordset_tool" value="editor" />
                                <input type="hidden" name="ll_wordset_back" value="<?php echo esc_attr($back_url); ?>" />
                                <?php echo ll_tools_wordset_editor_filter_hidden_inputs($filters); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <?php echo ll_tools_wordset_editor_nonce_input($wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <button type="submit" class="ll-wordset-editor-icon-button ll-wordset-editor-icon-button--danger" aria-label="<?php echo esc_attr__('Delete saved view', 'll-tools-text-domain'); ?>" title="<?php echo esc_attr__('Delete saved view', 'll-tools-text-domain'); ?>">
                                    <?php echo ll_tools_wordset_editor_icon('trash'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ($bulk_job) : ?>
            <?php echo ll_tools_wordset_editor_render_bulk_job_panel($bulk_job, $wordset_id, $action_url, $back_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <?php endif; ?>

        <?php if (!$is_split) : ?>
        <form id="<?php echo esc_attr($bulk_form_id); ?>" class="ll-wordset-settings-card ll-wordset-editor-bulk" method="post" action="<?php echo esc_url($action_url); ?>" data-ll-wordset-editor-bulk-form data-ll-wordset-editor-empty-selection="<?php echo esc_attr__('Select at least one visible word first.', 'll-tools-text-domain'); ?>" data-ll-wordset-editor-category-required="<?php echo esc_attr__('Choose a category target for this action.', 'll-tools-text-domain'); ?>" data-ll-wordset-editor-trash-confirm="<?php echo esc_attr__('Move the selected words to Trash?', 'll-tools-text-domain'); ?>">
            <input type="hidden" name="ll_wordset_manager_editor_wordset_id" value="<?php echo esc_attr((string) $wordset_id); ?>" />
            <input type="hidden" name="ll_wordset_tool" value="editor" />
            <input type="hidden" name="ll_wordset_back" value="<?php echo esc_attr($back_url); ?>" />
            <?php echo ll_tools_wordset_editor_filter_hidden_inputs($filters); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo ll_tools_wordset_editor_nonce_input($wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <div class="ll-wordset-editor-bulk__bar">
                <span class="ll-wordset-editor-selected-count" data-ll-wordset-editor-selected-count>
                    <?php echo esc_html__('0 selected', 'll-tools-text-domain'); ?>
                </span>
                <label class="ll-wordset-editor-all-filtered">
                    <input type="checkbox" name="ll_wordset_editor_all_filtered" value="1" data-ll-wordset-editor-all-filtered />
                    <span><?php echo esc_html(sprintf(_n('All %d filtered word', 'All %d filtered words', $total_filtered, 'll-tools-text-domain'), $total_filtered)); ?></span>
                </label>
                <label class="ll-wordset-editor-field">
                    <span class="ll-wordset-editor-field__label"><?php echo esc_html__('Action', 'll-tools-text-domain'); ?></span>
                    <select name="ll_wordset_manager_editor_action" data-ll-wordset-editor-bulk-action>
                        <option value="draft"><?php echo esc_html__('Move to draft', 'll-tools-text-domain'); ?></option>
                        <option value="publish"><?php echo esc_html__('Publish', 'll-tools-text-domain'); ?></option>
                        <option value="add_category"><?php echo esc_html__('Add category', 'll-tools-text-domain'); ?></option>
                        <option value="remove_category"><?php echo esc_html__('Remove category', 'll-tools-text-domain'); ?></option>
                        <option value="move_category"><?php echo esc_html__('Move to category', 'll-tools-text-domain'); ?></option>
                        <option value="missing_audio_review"><?php echo esc_html__('Missing-audio review', 'll-tools-text-domain'); ?></option>
                        <option value="missing_image_review"><?php echo esc_html__('Missing-image review', 'll-tools-text-domain'); ?></option>
                        <option value="trash"><?php echo esc_html__('Move to Trash', 'll-tools-text-domain'); ?></option>
                    </select>
                </label>
                <label class="ll-wordset-editor-field" data-ll-wordset-editor-category-target-field hidden>
                    <span class="ll-wordset-editor-field__label"><?php echo esc_html__('Category target', 'll-tools-text-domain'); ?></span>
                    <select name="ll_wordset_editor_target_category">
                        <option value="0"><?php echo esc_html__('Choose category', 'll-tools-text-domain'); ?></option>
                        <?php foreach ($category_rows as $category_row) : ?>
                            <?php $category_id = (int) ($category_row['id'] ?? 0); ?>
                            <?php if ($category_id <= 0 || !in_array($category_id, $available_category_ids, true)) { continue; } ?>
                            <option value="<?php echo esc_attr((string) $category_id); ?>"><?php echo esc_html(ll_tools_wordset_editor_category_row_label($category_row)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php if ($can_manage_wordset_categories) : ?>
                    <label class="ll-wordset-editor-field" data-ll-wordset-editor-new-category-target-field hidden>
                        <span class="ll-wordset-editor-field__label"><?php echo esc_html__('New category', 'll-tools-text-domain'); ?></span>
                        <input type="text" name="ll_wordset_editor_new_category_name" placeholder="<?php echo esc_attr__('New category name', 'll-tools-text-domain'); ?>" />
                    </label>
                <?php endif; ?>
                <button type="submit" class="ll-wordset-settings-action ll-wordset-settings-action--primary" data-ll-wordset-editor-apply>
                    <?php echo ll_tools_wordset_editor_icon('check'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span><?php echo esc_html__('Apply', 'll-tools-text-domain'); ?></span>
                </button>
            </div>
        </form>
        <?php endif; ?>

        <?php if ($is_split) : ?><div class="ll-wordset-editor-split-workspace"><?php endif; ?>
        <div class="ll-wordset-settings-card ll-wordset-editor-table-card<?php echo $is_split ? ' ll-wordset-editor-table-card--split' : ''; ?>">
            <?php if ($is_split) : ?>
                <h2 class="ll-wordset-settings-card__title"><?php echo esc_html__('1. Select words', 'll-tools-text-domain'); ?></h2>
                <div class="ll-wordset-editor-split__selection">
                    <label class="ll-wordset-editor-toggle"><input type="checkbox" data-ll-wordset-editor-select-all /><span><?php echo esc_html__('Select this page', 'll-tools-text-domain'); ?></span></label>
                    <label class="ll-wordset-editor-toggle"><input type="checkbox" name="ll_wordset_editor_all_filtered" value="1" form="<?php echo esc_attr($bulk_form_id); ?>" data-ll-wordset-editor-all-filtered /><span><?php echo esc_html(sprintf(_n('Select all %d matching word', 'Select all %d matching words', $total_filtered, 'll-tools-text-domain'), $total_filtered)); ?></span></label>
                    <span class="ll-wordset-editor-selected-count" data-ll-wordset-editor-selected-count aria-live="polite"><?php echo esc_html__('0 selected', 'll-tools-text-domain'); ?></span>
                </div>
            <?php endif; ?>
            <div class="ll-wordset-editor-table" role="table" aria-label="<?php echo esc_attr__('Words in this word set', 'll-tools-text-domain'); ?>">
                <div class="ll-wordset-editor-row ll-wordset-editor-row--head" role="row">
                    <span class="ll-wordset-editor-cell ll-wordset-editor-cell--check" role="columnheader">
                        <input type="checkbox" data-ll-wordset-editor-select-all aria-label="<?php echo esc_attr__('Select all visible words', 'll-tools-text-domain'); ?>" />
                    </span>
                    <span class="ll-wordset-editor-cell ll-wordset-editor-cell--word" role="columnheader">
                        <span class="ll-wordset-editor-sort-group">
                            <?php echo ll_tools_wordset_editor_sort_link($wordset_term, 'word', __('Word', 'll-tools-text-domain'), $filters, $back_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php echo ll_tools_wordset_editor_sort_link($wordset_term, 'translation', __('Translation', 'll-tools-text-domain'), $filters, $back_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </span>
                    </span>
                    <span class="ll-wordset-editor-cell" role="columnheader"><?php echo ll_tools_wordset_editor_sort_link($wordset_term, 'category', __('Categories', 'll-tools-text-domain'), $filters, $back_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <span class="ll-wordset-editor-cell" role="columnheader"><?php echo ll_tools_wordset_editor_sort_link($wordset_term, 'status', __('State', 'll-tools-text-domain'), $filters, $back_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <span class="ll-wordset-editor-cell" role="columnheader"><?php echo ll_tools_wordset_editor_sort_link($wordset_term, 'recording', __('Media', 'll-tools-text-domain'), $filters, $back_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                </div>
                <?php if (empty($page_rows)) : ?>
                    <div class="ll-wordset-settings-empty"><?php echo esc_html__('No words match these filters.', 'll-tools-text-domain'); ?></div>
                <?php else : ?>
                    <?php foreach ($page_rows as $row) : ?>
                        <?php
                        $word_id = (int) ($row['id'] ?? 0);
                        $status = (string) ($row['status'] ?? '');
                        $image_data = (array) ($row['image'] ?? []);
                        $image_url = (string) ($image_data['url'] ?? '');
                        $image_alt = (string) ($image_data['alt'] ?? '');
                        if ($image_alt === '') {
                            $image_alt = (string) ($row['title'] ?? '');
                        }
                        $selected_categories = (array) ($row['selected_categories'] ?? []);
                        if (empty($selected_categories)) {
                            foreach ((array) ($row['selected_category_labels'] ?? []) as $category_label) {
                                $selected_categories[] = [
                                    'id' => 0,
                                    'label' => (string) $category_label,
                                    'url' => '',
                                ];
                            }
                        }
                        $zazaki_title = function_exists('ll_tools_zza_target_pair')
                            && ll_tools_zza_target_pair($wordset_id, (string) ($row['title'] ?? ''), (string) ($row['translation'] ?? ''));
                        $text_fields = (array) ($row['text_fields'] ?? []);
                        $metadata_tags = (array) ($row['metadata_tags'] ?? []);
                        ?>
                        <div class="ll-wordset-editor-row" id="ll-wordset-editor-word-<?php echo esc_attr((string) $word_id); ?>" role="row" data-ll-wordset-editor-row data-word-id="<?php echo esc_attr((string) $word_id); ?>">
                            <label class="ll-wordset-editor-cell ll-wordset-editor-cell--check" role="cell">
                                <input type="checkbox" name="ll_wordset_editor_word_ids[]" value="<?php echo esc_attr((string) $word_id); ?>" form="<?php echo esc_attr($bulk_form_id); ?>" data-ll-wordset-editor-word />
                                <span class="screen-reader-text"><?php echo esc_html(sprintf(__('Select %s', 'll-tools-text-domain'), (string) ($row['title'] ?? ''))); ?></span>
                            </label>
                            <div class="ll-wordset-editor-cell ll-wordset-editor-cell--word" role="cell" data-label="<?php echo esc_attr__('Word', 'll-tools-text-domain'); ?>">
                                <div class="ll-wordset-editor-word-layout">
                                    <?php if ($image_url !== '') : ?>
                                        <span class="ll-wordset-editor-thumb" data-ll-wordset-editor-thumb>
                                            <img src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($image_alt); ?>" loading="lazy" decoding="async" />
                                        </span>
                                    <?php endif; ?>
                                    <span class="ll-wordset-editor-word-main">
                                        <strong class="ll-wordset-editor-word-title"<?php if ($zazaki_title) : ?> data-ll-zza<?php endif; ?>><?php echo esc_html((string) ($row['title'] ?? '')); ?></strong>
                                        <?php if ((string) ($row['translation'] ?? '') !== '') : ?>
                                            <span class="ll-wordset-editor-word-translation"><?php echo esc_html((string) ($row['translation'] ?? '')); ?></span>
                                        <?php endif; ?>
                                        <?php if (!$is_split) : ?>
                                        <button type="button" class="ll-wordset-editor-edit-trigger" data-ll-wordset-editor-open-word-edit data-word-id="<?php echo esc_attr((string) $word_id); ?>" data-ll-wordset-editor-edit-url="<?php echo esc_url((string) ($row['edit_url'] ?? '')); ?>" aria-label="<?php echo esc_attr__('Edit word', 'll-tools-text-domain'); ?>" title="<?php echo esc_attr__('Edit word', 'll-tools-text-domain'); ?>">
                                            <?php echo ll_tools_wordset_editor_icon('edit'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <span><?php echo esc_html__('Edit', 'll-tools-text-domain'); ?></span>
                                        </button>
                                        <button type="button" class="ll-word-copy-trigger" data-ll-word-copy data-word-id="<?php echo esc_attr((string) $word_id); ?>" data-wordset-id="<?php echo esc_attr((string) $wordset_id); ?>" data-word-copy-nonce="<?php echo esc_attr(wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id)); ?>" aria-label="<?php echo esc_attr__('Copy or split word', 'll-tools-text-domain'); ?>">
                                            <span aria-hidden="true">⧉</span><span><?php echo esc_html__('Copy / Split', 'll-tools-text-domain'); ?></span>
                                        </button>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </div>
                            <div class="ll-wordset-editor-cell ll-wordset-editor-cell--categories" role="cell" data-label="<?php echo esc_attr__('Categories', 'll-tools-text-domain'); ?>">
                                <div class="ll-wordset-editor-pill-list">
                                    <?php if (empty($selected_categories)) : ?>
                                        <span class="ll-wordset-editor-pill ll-wordset-editor-pill--muted"><?php echo esc_html__('No category', 'll-tools-text-domain'); ?></span>
                                    <?php else : ?>
                                        <?php foreach ($selected_categories as $selected_category) : ?>
                                            <?php
                                            $category_label = (string) ($selected_category['label'] ?? '');
                                            $category_url = (string) ($selected_category['url'] ?? '');
                                            if ($category_label === '') {
                                                continue;
                                            }
                                            ?>
                                            <?php if ($category_url !== '') : ?>
                                                <a class="ll-wordset-editor-pill ll-wordset-editor-pill--link" href="<?php echo esc_url($category_url); ?>"><?php echo esc_html($category_label); ?></a>
                                            <?php else : ?>
                                                <span class="ll-wordset-editor-pill"><?php echo esc_html($category_label); ?></span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="ll-wordset-editor-cell ll-wordset-editor-cell--state" role="cell" data-label="<?php echo esc_attr__('State', 'll-tools-text-domain'); ?>">
                                <span class="ll-wordset-editor-state ll-wordset-editor-state--<?php echo esc_attr(sanitize_html_class($status)); ?>">
                                    <?php echo esc_html(ll_tools_wordset_editor_status_label($status)); ?>
                                </span>
                            </div>
                            <div class="ll-wordset-editor-cell ll-wordset-editor-cell--media" role="cell" data-label="<?php echo esc_attr__('Media', 'll-tools-text-domain'); ?>">
                                <div class="ll-wordset-editor-media">
                                    <span class="ll-wordset-editor-media__item <?php echo !empty($row['has_image']) ? 'is-ready' : 'is-missing'; ?>" data-ll-wordset-editor-image-status data-ready-title="<?php echo esc_attr__('Has image', 'll-tools-text-domain'); ?>" data-missing-title="<?php echo esc_attr__('Missing image', 'll-tools-text-domain'); ?>" title="<?php echo esc_attr(!empty($row['has_image']) ? __('Has image', 'll-tools-text-domain') : __('Missing image', 'll-tools-text-domain')); ?>">
                                        <?php echo ll_tools_wordset_editor_icon('image'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </span>
                                    <span class="ll-wordset-editor-media__item <?php echo ((int) ($row['published_audio_count'] ?? 0) > 0) ? 'is-ready' : (!empty($row['missing_audio']) ? 'is-missing' : 'is-muted'); ?>" title="<?php echo esc_attr(!empty($row['missing_audio']) ? __('Missing audio', 'll-tools-text-domain') : sprintf(_n('%d published recording', '%d published recordings', (int) ($row['published_audio_count'] ?? 0), 'll-tools-text-domain'), (int) ($row['published_audio_count'] ?? 0))); ?>">
                                        <?php echo ll_tools_wordset_editor_icon('audio'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <span data-ll-word-copy-audio-count><?php echo esc_html((string) ((int) ($row['published_audio_count'] ?? 0))); ?></span>
                                    </span>
                                </div>
                            </div>
                            <?php if (!$is_split && (!empty($text_fields) || !empty($metadata_tags))) : ?>
                                <div class="ll-wordset-editor-row__details ll-wordset-editor-row__details--word" role="cell" aria-colspan="4" data-label="<?php echo esc_attr__('Word details', 'll-tools-text-domain'); ?>">
                                    <div class="ll-wordset-editor-word-details">
                                        <?php if (!empty($metadata_tags)) : ?>
                                            <div class="ll-wordset-editor-meta-tags" aria-label="<?php echo esc_attr__('Word metadata', 'll-tools-text-domain'); ?>">
                                                <?php foreach ($metadata_tags as $metadata_tag) : ?>
                                                    <?php echo ll_tools_wordset_editor_render_metadata_tag((array) $metadata_tag); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($text_fields)) : ?>
                                            <dl class="ll-wordset-editor-word-fields">
                                                <?php foreach ($text_fields as $text_field) : ?>
                                                    <?php echo ll_tools_wordset_editor_render_word_text_field((array) $text_field, $zazaki_title); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                <?php endforeach; ?>
                                            </dl>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php $recording_rows = (array) ($recordings_by_word_id[$word_id] ?? []); ?>
                            <?php if (!empty($recording_rows)) : ?>
                                <div class="ll-wordset-editor-row__details" role="cell" aria-colspan="4" data-label="<?php echo esc_attr__('Recordings', 'll-tools-text-domain'); ?>">
                                    <div class="ll-wordset-editor-recordings">
                                        <?php foreach ($recording_rows as $recording_row) : ?>
                                            <?php
                                            $recording_id = (int) ($recording_row['id'] ?? 0);
                                            $recording_label = implode(', ', (array) ($recording_row['type_labels'] ?? []));
                                            if ($recording_label === '') {
                                                $recording_label = (string) ($recording_row['title'] ?? '');
                                            }
                                            if ($recording_label === '') {
                                                $recording_label = sprintf(__('Recording %d', 'll-tools-text-domain'), $recording_id);
                                            }
                                            ?>
                                            <div class="ll-wordset-editor-recording" data-ll-wordset-editor-recording data-recording-id="<?php echo esc_attr((string) $recording_id); ?>">
                                                <div class="ll-wordset-editor-recording__main">
                                                    <?php
                                                    $play_button = ll_tools_wordset_editor_recording_play_button($recording_row, $recording_label);
                                                    if ($play_button !== '') {
                                                        echo $play_button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                                    } else {
                                                        echo ll_tools_wordset_editor_icon('audio'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                                    }
                                                    ?>
                                                    <span class="ll-wordset-editor-recording__label"><?php echo esc_html($recording_label); ?></span>
                                                    <span class="ll-wordset-editor-state ll-wordset-editor-state--<?php echo esc_attr(sanitize_html_class((string) ($recording_row['status'] ?? ''))); ?>"><?php echo esc_html(ll_tools_wordset_editor_status_label((string) ($recording_row['status'] ?? ''))); ?></span>
                                                </div>
                                                <?php
                                                $recording_texts_html = '';
                                                $recording_texts_html .= ll_tools_wordset_editor_render_recording_text_field('recording_text', __('Text', 'll-tools-text-domain'), (string) ($recording_row['recording_text'] ?? ''));
                                                $recording_texts_html .= ll_tools_wordset_editor_render_recording_text_field('recording_translation', __('Translation', 'll-tools-text-domain'), (string) ($recording_row['recording_translation'] ?? ''));
                                                if ($recording_transcription_enabled) {
                                                    $recording_texts_html .= ll_tools_wordset_editor_render_recording_text_field('recording_ipa', $recording_transcription_label, (string) ($recording_row['recording_ipa'] ?? ''));
                                                }
                                                ?>
                                                <?php if ($recording_texts_html !== '') : ?>
                                                    <dl class="ll-wordset-editor-recording-texts">
                                                        <?php echo $recording_texts_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                    </dl>
                                                <?php endif; ?>
                                                <div class="ll-wordset-editor-recording__actions">
                                                    <form method="post" action="<?php echo esc_url($action_url); ?>" class="ll-wordset-editor-mini-form" data-ll-wordset-editor-confirm="<?php echo esc_attr__('Move this recording to Trash?', 'll-tools-text-domain'); ?>">
                                                        <input type="hidden" name="ll_wordset_manager_editor_wordset_id" value="<?php echo esc_attr((string) $wordset_id); ?>" />
                                                        <input type="hidden" name="ll_wordset_manager_editor_action" value="delete_recording" />
                                                        <input type="hidden" name="ll_wordset_editor_recording_id" value="<?php echo esc_attr((string) $recording_id); ?>" />
                                                        <input type="hidden" name="ll_wordset_tool" value="editor" />
                                                        <input type="hidden" name="ll_wordset_back" value="<?php echo esc_attr($back_url); ?>" />
                                                        <?php echo ll_tools_wordset_editor_filter_hidden_inputs($filters); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                        <?php echo ll_tools_wordset_editor_nonce_input($wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                        <button type="submit" class="ll-wordset-editor-icon-button ll-wordset-editor-icon-button--danger" aria-label="<?php echo esc_attr__('Move recording to Trash', 'll-tools-text-domain'); ?>" title="<?php echo esc_attr__('Trash recording', 'll-tools-text-domain'); ?>">
                                                            <?php echo ll_tools_wordset_editor_icon('trash'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if (!$is_split && !empty($page_word_ids) && function_exists('ll_tools_word_edit_modal_host_html')) : ?>
                <?php echo ll_tools_word_edit_modal_host_html($wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php endif; ?>

            <?php if ($total_pages > 1) : ?>
                <nav class="ll-wordset-editor-pagination" aria-label="<?php echo esc_attr__('Word editor pages', 'll-tools-text-domain'); ?>">
                    <?php
                    $base_query = $_GET;
                    $base_query['ll_wordset_tool'] = 'editor';
                    for ($page = 1; $page <= $total_pages; $page++) :
                        $base_query['ll_editor_page'] = $page;
                        $page_url = add_query_arg($base_query, ll_tools_get_wordset_page_view_url($wordset_term, 'settings'));
                        ?>
                        <a class="ll-wordset-editor-pagination__item <?php echo $page === $paged ? 'is-current' : ''; ?>" href="<?php echo esc_url($page_url); ?>" <?php echo $page === $paged ? 'aria-current="page"' : ''; ?>>
                            <?php echo esc_html((string) $page); ?>
                        </a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        </div>

        <?php if ($is_split) : ?>
            <?php echo ll_tools_wordset_editor_render_split_panel($wordset_id, $filters, $category_rows, $available_category_ids, $action_url, $back_url, $total_filtered, $bulk_form_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        <?php else : ?>
        <section id="ll-wordset-editor-history" class="ll-wordset-settings-card ll-wordset-editor-history" aria-label="<?php echo esc_attr__('Editor action history', 'll-tools-text-domain'); ?>">
            <div class="ll-wordset-editor-history__head">
                <h2 class="ll-wordset-settings-card__title"><?php echo esc_html__('Action history', 'll-tools-text-domain'); ?></h2>
                <span class="ll-wordset-editor-history__hint"><?php echo esc_html__('Undo is available for recent quick edits, Trash, recording moves, status, category, and review actions.', 'll-tools-text-domain'); ?></span>
            </div>
            <form class="ll-wordset-editor-history-filter" method="get" action="<?php echo esc_url(ll_tools_get_wordset_page_view_url($wordset_term, 'settings')); ?>">
                <input type="hidden" name="ll_wordset_tool" value="editor" />
                <?php echo ll_tools_wordset_editor_filter_hidden_inputs($filters); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if ($back_url !== '') : ?>
                    <input type="hidden" name="ll_wordset_back" value="<?php echo esc_attr($back_url); ?>" />
                <?php endif; ?>
                <label class="ll-wordset-editor-field">
                    <span class="ll-wordset-editor-field__label"><?php echo ll_tools_wordset_editor_icon('filter'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html__('History type', 'll-tools-text-domain'); ?></span>
                    <select name="ll_editor_history_type">
                        <option value=""><?php echo esc_html__('All actions', 'll-tools-text-domain'); ?></option>
                        <?php foreach (ll_tools_wordset_editor_history_type_options() as $type_key => $type_label) : ?>
                            <option value="<?php echo esc_attr($type_key); ?>" <?php selected((string) ($history_filters['type'] ?? ''), $type_key); ?>><?php echo esc_html($type_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="ll-wordset-settings-action ll-wordset-settings-action--secondary">
                    <?php echo ll_tools_wordset_editor_icon('filter'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span><?php echo esc_html__('Show', 'll-tools-text-domain'); ?></span>
                </button>
            </form>
            <?php if (empty($history_page_rows)) : ?>
                <p class="ll-wordset-settings-empty"><?php echo esc_html__('No editor actions match this view.', 'll-tools-text-domain'); ?></p>
            <?php else : ?>
                <div class="ll-wordset-editor-history__list">
                    <?php foreach ($history_page_rows as $action_row) : ?>
                        <?php
                        $created_at = (string) ($action_row['created_at'] ?? '');
                        $created_label = $created_at !== '' ? mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $created_at) : '';
                        $is_undoable = !empty($action_row['undoable']) && empty($action_row['undone']);
                        $type = sanitize_key((string) ($action_row['type'] ?? ''));
                        $detail_lines = ll_tools_wordset_editor_history_detail_lines($action_row);
                        ?>
                        <div class="ll-wordset-editor-history__row">
                            <div class="ll-wordset-editor-history__main">
                                <div class="ll-wordset-editor-history__meta">
                                    <span class="ll-wordset-editor-pill"><?php echo esc_html(ll_tools_wordset_editor_history_type_label($type)); ?></span>
                                    <?php if ($created_label !== '') : ?>
                                        <span class="ll-wordset-editor-history__time"><?php echo esc_html($created_label); ?></span>
                                    <?php endif; ?>
                                    <span class="ll-wordset-editor-history__time"><?php echo esc_html(ll_tools_wordset_editor_history_user_label($action_row)); ?></span>
                                    <?php if (!empty($action_row['undone'])) : ?>
                                        <span class="ll-wordset-editor-pill ll-wordset-editor-pill--muted"><?php echo esc_html__('Undone', 'll-tools-text-domain'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <span class="ll-wordset-editor-history__summary"><?php echo esc_html((string) ($action_row['summary'] ?? '')); ?></span>
                                <?php if (!empty($detail_lines)) : ?>
                                    <details class="ll-wordset-editor-history__details">
                                        <summary><?php echo esc_html__('Details', 'll-tools-text-domain'); ?></summary>
                                        <ul>
                                            <?php foreach ($detail_lines as $detail_line) : ?>
                                                <li><?php echo esc_html($detail_line); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endif; ?>
                            </div>
                            <?php if ($is_undoable) : ?>
                                <form method="post" action="<?php echo esc_url($action_url); ?>" class="ll-wordset-editor-history__undo">
                                    <input type="hidden" name="ll_wordset_manager_editor_wordset_id" value="<?php echo esc_attr((string) $wordset_id); ?>" />
                                    <input type="hidden" name="ll_wordset_manager_editor_action" value="undo" />
                                    <input type="hidden" name="ll_wordset_editor_action_id" value="<?php echo esc_attr((string) ($action_row['id'] ?? '')); ?>" />
                                    <input type="hidden" name="ll_wordset_tool" value="editor" />
                                    <input type="hidden" name="ll_wordset_back" value="<?php echo esc_attr($back_url); ?>" />
                                    <?php echo ll_tools_wordset_editor_filter_hidden_inputs($filters); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <?php echo ll_tools_wordset_editor_nonce_input($wordset_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <button type="submit" class="ll-wordset-settings-action ll-wordset-settings-action--secondary">
                                        <?php echo ll_tools_wordset_editor_icon('undo'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <span><?php echo esc_html__('Undo', 'll-tools-text-domain'); ?></span>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($history_total_pages > 1) : ?>
                    <nav class="ll-wordset-editor-pagination" aria-label="<?php echo esc_attr__('Editor history pages', 'll-tools-text-domain'); ?>">
                        <?php
                        $history_base_query = $_GET;
                        $history_base_query['ll_wordset_tool'] = 'editor';
                        for ($history_page = 1; $history_page <= $history_total_pages; $history_page++) :
                            $history_base_query['ll_editor_history_page'] = $history_page;
                            $history_page_url = add_query_arg($history_base_query, ll_tools_get_wordset_page_view_url($wordset_term, 'settings'));
                            ?>
                            <a class="ll-wordset-editor-pagination__item <?php echo $history_page === $history_paged ? 'is-current' : ''; ?>" href="<?php echo esc_url($history_page_url); ?>" <?php echo $history_page === $history_paged ? 'aria-current="page"' : ''; ?>>
                                <?php echo esc_html((string) $history_page); ?>
                            </a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    </section>
    <?php

    return (string) ob_get_clean();
}
