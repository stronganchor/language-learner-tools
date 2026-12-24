<?php
if (!defined('WPINC')) { die; }
require_once __DIR__ . '/lib/database-transactions.php';

if (!defined('LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION')) {
    define('LL_TOOLS_USER_PROGRESS_SCHEMA_VERSION', '1.3.3');
}
if (!defined('LL_TOOLS_USER_PROGRESS_VERSION_OPTION')) {
    define('LL_TOOLS_USER_PROGRESS_VERSION_OPTION', 'll_tools_user_progress_schema_version');
}
if (!defined('LL_TOOLS_USER_PROGRESS_VERIFIED_VERSION_OPTION')) {
    define('LL_TOOLS_USER_PROGRESS_VERIFIED_VERSION_OPTION', 'll_tools_user_progress_schema_verified_version');
}
if (!defined('LL_TOOLS_USER_PROGRESS_SCHEMA_RETRY_TRANSIENT')) {
    define('LL_TOOLS_USER_PROGRESS_SCHEMA_RETRY_TRANSIENT', 'll_tools_user_progress_schema_retry');
}
if (!defined('LL_TOOLS_USER_PROGRESS_CORE_ENGINE_OPTION')) {
    define('LL_TOOLS_USER_PROGRESS_CORE_ENGINE_OPTION', 'll_tools_user_progress_core_engine_status');
}
if (!defined('LL_TOOLS_USER_PROGRESS_CORE_ENGINE_CHECK_VERSION')) {
    define('LL_TOOLS_USER_PROGRESS_CORE_ENGINE_CHECK_VERSION', '2');
}
if (!defined('LL_TOOLS_USER_GOALS_META')) {
    define('LL_TOOLS_USER_GOALS_META', 'll_user_study_goals');
}
if (!defined('LL_TOOLS_USER_CATEGORY_PROGRESS_META')) {
    define('LL_TOOLS_USER_CATEGORY_PROGRESS_META', 'll_user_study_category_progress');
}
if (!defined('LL_TOOLS_USER_RECOMMENDATION_QUEUE_META')) {
    define('LL_TOOLS_USER_RECOMMENDATION_QUEUE_META', 'll_user_study_recommendation_queue');
}
if (!defined('LL_TOOLS_USER_LAST_RECOMMENDATION_META')) {
    define('LL_TOOLS_USER_LAST_RECOMMENDATION_META', 'll_user_study_last_recommendation');
}
if (!defined('LL_TOOLS_USER_RECOMMENDATION_DISMISSED_META')) {
    define('LL_TOOLS_USER_RECOMMENDATION_DISMISSED_META', 'll_user_study_recommendation_dismissed');
}
if (!defined('LL_TOOLS_USER_RECOMMENDATION_DEFERRALS_META')) {
    define('LL_TOOLS_USER_RECOMMENDATION_DEFERRALS_META', 'll_user_study_recommendation_deferrals');
}
if (!defined('LL_TOOLS_USER_PROMPT_CARD_PROGRESS_META')) {
    define('LL_TOOLS_USER_PROMPT_CARD_PROGRESS_META', 'll_user_study_prompt_card_progress');
}

/**
 * Minimal access helper shared by dashboard AJAX endpoints.
 */
if (!function_exists('ll_tools_user_study_can_access')) {
    function ll_tools_user_study_can_access($user_id = 0): bool {
        $uid = (int) ($user_id ?: get_current_user_id());
        if ($uid <= 0) {
            return false;
        }

        if (user_can($uid, 'manage_options') || user_can($uid, 'view_ll_tools')) {
            return true;
        }

        // Keep learner-facing study tools available to normal logged-in users unless overridden.
        return (bool) apply_filters('ll_tools_allow_basic_user_study_access', user_can($uid, 'read'), $uid);
    }
}

/**
 * Return a stable, non-sensitive browser-storage namespace for one user.
 *
 * This value is only a pseudonymous local-storage partition key. It must never
 * be treated as authentication or authorization.
 */
function ll_tools_user_progress_storage_scope($user_id = 0): string {
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($uid <= 0) {
        return '';
    }

    $message = 'll-tools-progress-storage-v1|' . get_current_blog_id() . '|' . $uid;
    return substr(hash_hmac('sha256', $message, wp_salt('auth')), 0, 32);
}

function ll_tools_user_progress_table_names(): array {
    global $wpdb;
    return [
        'words'  => $wpdb->prefix . 'll_tools_user_word_progress',
        'events' => $wpdb->prefix . 'll_tools_user_progress_events',
    ];
}

function ll_tools_progress_modes(): array {
    return ['learning', 'practice', 'listening', 'gender', 'self-check'];
}

function ll_tools_normalize_progress_mode($mode): string {
    $raw = is_string($mode) ? strtolower(trim($mode)) : '';
    if ($raw === 'self_check') {
        $raw = 'self-check';
    }
    return in_array($raw, ll_tools_progress_modes(), true) ? $raw : 'practice';
}

function ll_tools_progress_mode_column(string $mode): string {
    $map = [
        'learning'   => 'coverage_learning',
        'practice'   => 'coverage_practice',
        'listening'  => 'coverage_listening',
        'gender'     => 'coverage_gender',
        'self-check' => 'coverage_self_check',
    ];
    return $map[$mode] ?? 'coverage_practice';
}

function ll_tools_practice_recording_type_order(): array {
    $order = apply_filters('ll_tools_practice_recording_type_order', [
        'question',
        'isolation',
        'introduction',
        'sentence',
        'in-sentence',
    ]);

    if (!is_array($order) || empty($order)) {
        $order = ['question', 'isolation', 'introduction', 'sentence', 'in-sentence'];
    }

    $normalized = [];
    foreach ($order as $type) {
        $slug = ll_tools_normalize_practice_recording_type_slug($type);
        if ($slug === '') {
            continue;
        }
        $normalized[$slug] = $slug;
    }

    return array_values($normalized);
}

function ll_tools_sort_practice_recording_types(array $types): array {
    $normalized = [];
    foreach ($types as $type) {
        $slug = ll_tools_normalize_practice_recording_type_slug($type);
        if ($slug === '') {
            continue;
        }
        $normalized[$slug] = $slug;
    }

    if (empty($normalized)) {
        return [];
    }

    $ordered = ll_tools_practice_recording_type_order();
    $priority = array_flip($ordered);
    $values = array_values($normalized);

    usort($values, static function (string $left, string $right) use ($priority): int {
        $left_priority = array_key_exists($left, $priority) ? (int) $priority[$left] : PHP_INT_MAX;
        $right_priority = array_key_exists($right, $priority) ? (int) $priority[$right] : PHP_INT_MAX;
        if ($left_priority === $right_priority) {
            return strnatcasecmp($left, $right);
        }
        return $left_priority <=> $right_priority;
    });

    return $values;
}

function ll_tools_normalize_practice_recording_type_slug($type): string {
    $raw = strtolower(trim((string) $type));
    if ($raw === '') {
        return '';
    }

    $raw = preg_replace('/[\s_]+/', '-', $raw);
    return sanitize_key((string) $raw);
}

function ll_tools_decode_practice_recording_types($raw): array {
    if (is_array($raw)) {
        return ll_tools_sort_practice_recording_types($raw);
    }

    if (!is_string($raw)) {
        return [];
    }

    $trimmed = trim($raw);
    if ($trimmed === '') {
        return [];
    }

    $decoded = json_decode($trimmed, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        return ll_tools_sort_practice_recording_types($decoded);
    }

    return ll_tools_sort_practice_recording_types(array_map('trim', explode(',', $trimmed)));
}

function ll_tools_encode_practice_recording_types(array $types): string {
    $normalized = ll_tools_sort_practice_recording_types($types);
    if (empty($normalized)) {
        return '';
    }

    $encoded = wp_json_encode(array_values($normalized));
    return is_string($encoded) ? $encoded : '';
}

function ll_tools_user_progress_normalize_gender_level($raw, int $fallback = 1): int {
    $level = (int) $raw;
    if ($level >= 1 && $level <= 3) {
        return $level;
    }

    return ($fallback >= 1 && $fallback <= 3) ? $fallback : 1;
}

function ll_tools_user_progress_gender_default_state(): array {
    return [
        'level' => 1,
        'confidence' => 0,
        'intro_seen' => false,
        'quick_correct_streak' => 0,
        'level1_passes' => 0,
        'level1_failures' => 0,
        'level2_correct' => 0,
        'level2_wrong' => 0,
        'level3_correct' => 0,
        'level3_wrong' => 0,
        'dont_know_count' => 0,
        'seen_total' => 0,
        'category_name' => '',
        'last_seen_at' => '',
        'updated_at' => 0,
    ];
}

function ll_tools_user_progress_datetime_to_millis($raw): int {
    if (is_numeric($raw)) {
        $value = (int) round((float) $raw);
        if ($value <= 0) {
            return 0;
        }
        return ($value > 100000000000) ? $value : ($value * 1000);
    }

    if (!is_string($raw)) {
        return 0;
    }

    $value = trim($raw);
    if ($value === '') {
        return 0;
    }

    $timestamp = strtotime($value . ' UTC');
    if ($timestamp === false || $timestamp <= 0) {
        return 0;
    }

    return $timestamp * 1000;
}

function ll_tools_user_progress_normalize_gender_state($raw, array $fallback = []): array {
    $defaults = ll_tools_user_progress_gender_default_state();
    $base = array_merge($defaults, $fallback);
    $src = is_array($raw) ? $raw : [];

    $last_seen_at = isset($src['last_seen_at']) ? sanitize_text_field((string) $src['last_seen_at']) : sanitize_text_field((string) ($base['last_seen_at'] ?? ''));
    $updated_at = ll_tools_user_progress_datetime_to_millis(
        $src['updated_at'] ?? ($src['updated_at_ms'] ?? ($base['updated_at'] ?? 0))
    );
    if ($updated_at <= 0 && $last_seen_at !== '') {
        $updated_at = ll_tools_user_progress_datetime_to_millis($last_seen_at);
    }

    return [
        'level' => ll_tools_user_progress_normalize_gender_level(
            $src['level'] ?? ($base['level'] ?? 1),
            (int) ($base['level'] ?? 1)
        ),
        'confidence' => max(-8, min(12, (int) ($src['confidence'] ?? ($base['confidence'] ?? 0)))),
        'intro_seen' => !empty($src['intro_seen'] ?? ($base['intro_seen'] ?? false)),
        'quick_correct_streak' => max(0, (int) ($src['quick_correct_streak'] ?? ($base['quick_correct_streak'] ?? 0))),
        'level1_passes' => max(0, (int) ($src['level1_passes'] ?? ($base['level1_passes'] ?? 0))),
        'level1_failures' => max(0, (int) ($src['level1_failures'] ?? ($base['level1_failures'] ?? 0))),
        'level2_correct' => max(0, (int) ($src['level2_correct'] ?? ($base['level2_correct'] ?? 0))),
        'level2_wrong' => max(0, (int) ($src['level2_wrong'] ?? ($base['level2_wrong'] ?? 0))),
        'level3_correct' => max(0, (int) ($src['level3_correct'] ?? ($base['level3_correct'] ?? 0))),
        'level3_wrong' => max(0, (int) ($src['level3_wrong'] ?? ($base['level3_wrong'] ?? 0))),
        'dont_know_count' => max(0, (int) ($src['dont_know_count'] ?? ($base['dont_know_count'] ?? 0))),
        'seen_total' => max(0, (int) ($src['seen_total'] ?? ($base['seen_total'] ?? 0))),
        'category_name' => sanitize_text_field((string) ($src['category_name'] ?? ($base['category_name'] ?? ''))),
        'last_seen_at' => $last_seen_at,
        'updated_at' => $updated_at,
    ];
}

function ll_tools_encode_gender_progress_state(array $state): string {
    $normalized = ll_tools_user_progress_normalize_gender_state($state);
    $encoded = wp_json_encode($normalized);
    return is_string($encoded) ? $encoded : '';
}

function ll_tools_decode_gender_progress_state($raw, array $fallback = []): array {
    if (is_array($raw)) {
        return ll_tools_user_progress_normalize_gender_state($raw, $fallback);
    }

    if (!is_string($raw)) {
        return [];
    }

    $trimmed = trim($raw);
    if ($trimmed === '') {
        return [];
    }

    $decoded = json_decode($trimmed, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return [];
    }

    return ll_tools_user_progress_normalize_gender_state($decoded, $fallback);
}

function ll_tools_progress_row_has_gender_tracking(array $row): bool {
    $level = max(0, (int) ($row['gender_level'] ?? 0));
    $seen_total = max(0, (int) ($row['gender_seen_total'] ?? 0));
    $last_seen_at = trim((string) ($row['gender_last_seen_at'] ?? ''));
    $state_json = trim((string) ($row['gender_state_json'] ?? ''));

    return ($level > 0) || ($seen_total > 0) || ($last_seen_at !== '') || ($state_json !== '');
}

function ll_tools_get_progress_row_gender_progress(array $row): array {
    if (isset($row['gender_progress']) && is_array($row['gender_progress'])) {
        return ll_tools_user_progress_normalize_gender_state((array) $row['gender_progress']);
    }

    if (!ll_tools_progress_row_has_gender_tracking($row)) {
        return [];
    }

    $fallback_level = ll_tools_user_progress_normalize_gender_level($row['gender_level'] ?? 1);
    $fallback = [
        'level' => $fallback_level,
        'seen_total' => max(0, (int) ($row['gender_seen_total'] ?? 0)),
        'category_name' => sanitize_text_field((string) ($row['category_name'] ?? '')),
        'last_seen_at' => sanitize_text_field((string) ($row['gender_last_seen_at'] ?? '')),
        'updated_at' => ll_tools_user_progress_datetime_to_millis($row['gender_last_seen_at'] ?? ($row['updated_at'] ?? 0)),
    ];

    $state = ll_tools_decode_gender_progress_state($row['gender_state_json'] ?? '', $fallback);
    if (empty($state)) {
        $state = ll_tools_user_progress_normalize_gender_state($fallback, $fallback);
    }

    if ($state['last_seen_at'] === '' && !empty($fallback['last_seen_at'])) {
        $state['last_seen_at'] = (string) $fallback['last_seen_at'];
    }
    if ($state['updated_at'] <= 0) {
        $state['updated_at'] = (int) ($fallback['updated_at'] ?? 0);
    }

    return $state;
}

function ll_tools_get_part_of_speech_abbreviation(string $slug, string $label = ''): string {
    $key = sanitize_key($slug);
    $map = [
        'noun' => 'n',
        'verb' => 'v',
        'adjective' => 'adj',
        'adverb' => 'adv',
        'pronoun' => 'pron',
        'preposition' => 'prep',
        'conjunction' => 'conj',
        'interjection' => 'interj',
        'article' => 'art',
        'numeral' => 'num',
        'particle' => 'ptcl',
        'classifier' => 'clf',
        'determiner' => 'det',
        'affix' => 'aff',
        'idiom' => 'idm',
        'phrase' => 'phr',
        'other' => 'oth',
    ];

    if ($key !== '' && isset($map[$key])) {
        return $map[$key];
    }

    $fallback = trim($label);
    if ($fallback === '') {
        $fallback = trim(str_replace(['-', '_'], ' ', $key));
    }
    if ($fallback === '') {
        return '';
    }

    $abbreviation = function_exists('mb_substr')
        ? mb_substr($fallback, 0, 4)
        : substr($fallback, 0, 4);

    return strtolower(trim($abbreviation));
}

function ll_tools_get_word_part_of_speech_map(array $word_ids): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));

    if (empty($word_ids)) {
        return [];
    }

    static $cache = [];
    $missing = [];
    foreach ($word_ids as $word_id) {
        if (!array_key_exists($word_id, $cache)) {
            $missing[] = $word_id;
        }
    }

    if (!empty($missing)) {
        foreach ($missing as $word_id) {
            $cache[$word_id] = [];
        }

        $terms = wp_get_object_terms($missing, 'part_of_speech', [
            'fields' => 'all_with_object_id',
            'orderby' => 'name',
            'order' => 'ASC',
        ]);

        if (!is_wp_error($terms) && !empty($terms)) {
            foreach ($terms as $term) {
                if (!($term instanceof WP_Term)) {
                    continue;
                }

                $word_id = isset($term->object_id) ? (int) $term->object_id : 0;
                if ($word_id <= 0 || !empty($cache[$word_id])) {
                    continue;
                }

                $slug = sanitize_key((string) $term->slug);
                $label = sanitize_text_field((string) $term->name);
                $cache[$word_id] = [
                    'term_id' => (int) $term->term_id,
                    'slug' => $slug,
                    'label' => $label,
                    'abbreviation' => ll_tools_get_part_of_speech_abbreviation($slug, $label),
                ];
            }
        }
    }

    $out = [];
    foreach ($word_ids as $word_id) {
        if (!empty($cache[$word_id]) && is_array($cache[$word_id])) {
            $out[$word_id] = $cache[$word_id];
        }
    }

    return $out;
}

function ll_tools_word_is_blocked_from_prompt_rounds(array $word): bool {
    if (array_key_exists('is_specific_wrong_answer_only', $word) && !empty($word['is_specific_wrong_answer_only'])) {
        return true;
    }
    if (array_key_exists('is_prompt_card_support_only', $word) && !empty($word['is_prompt_card_support_only'])) {
        return true;
    }

    $owner_ids = array_values(array_filter(array_map('intval', (array) ($word['specific_wrong_answer_owner_ids'] ?? [])), static function (int $owner_id): bool {
        return $owner_id > 0;
    }));
    if (empty($owner_ids)) {
        return false;
    }

    $specific_ids = array_values(array_filter(array_map('intval', (array) ($word['specific_wrong_answer_ids'] ?? [])), static function (int $word_id): bool {
        return $word_id > 0;
    }));
    $specific_texts = array_values(array_filter(array_map(static function ($value): string {
        return trim((string) $value);
    }, (array) ($word['specific_wrong_answer_texts'] ?? [])), static function (string $value): bool {
        return $value !== '';
    }));

    return empty($specific_ids) && empty($specific_texts);
}

function ll_tools_get_word_gender_support_snapshot(array $word, int $wordset_id, array $context = []): array {
    $defaults = [
        'normalized_gender' => '',
        'gender_marked' => false,
        'gender_progress_tracked' => false,
        'gender_eligible' => false,
        'requires_audio' => false,
        'requires_image' => false,
    ];

    if ($wordset_id <= 0
        || !function_exists('ll_tools_wordset_has_grammatical_gender')
        || !ll_tools_wordset_has_grammatical_gender($wordset_id)
        || !function_exists('ll_tools_wordset_get_gender_options')
        || !function_exists('ll_tools_wordset_normalize_gender_value_for_options')
    ) {
        return $defaults;
    }

    $options = ll_tools_wordset_get_gender_options($wordset_id);
    if (empty($options)) {
        return $defaults;
    }

    $gender_lookup = [];
    foreach ($options as $option) {
        $option_key = strtolower(trim((string) $option));
        if ($option_key !== '') {
            $gender_lookup[$option_key] = true;
        }
    }

    $raw_gender = trim((string) ($word['grammatical_gender'] ?? ''));
    $normalized_gender = ll_tools_wordset_normalize_gender_value_for_options($raw_gender, $options);
    $gender_key = strtolower(trim((string) $normalized_gender));
    $gender_marked = ($gender_key !== '') && !empty($gender_lookup[$gender_key]);

    $pos_values = (array) ($word['part_of_speech'] ?? []);
    $is_noun = in_array('noun', array_values(array_filter(array_map('sanitize_key', array_map('strval', $pos_values)))), true);
    $blocked_prompt = ll_tools_word_is_blocked_from_prompt_rounds($word);
    $tracked = $gender_marked && $is_noun && !$blocked_prompt;

    $quiz_config = (isset($context['quiz_config']) && is_array($context['quiz_config'])) ? $context['quiz_config'] : [];
    if (empty($quiz_config)) {
        $category_ref = 0;
        if (!empty($context['category_id'])) {
            $category_ref = (int) $context['category_id'];
        } elseif (!empty($context['category_name'])) {
            $context_wordset_id = max(0, (int) ($context['wordset_id'] ?? 0));
            $term = function_exists('ll_tools_resolve_word_category_term_for_wordsets')
                ? ll_tools_resolve_word_category_term_for_wordsets(
                    sanitize_text_field((string) $context['category_name']),
                    $context_wordset_id > 0 ? [$context_wordset_id] : []
                )
                : get_term_by('name', sanitize_text_field((string) $context['category_name']), 'word-category');
            if ($term instanceof WP_Term && !is_wp_error($term)) {
                $category_ref = (int) $term->term_id;
                if ($context_wordset_id > 0 && function_exists('ll_tools_get_effective_category_id_for_wordset')) {
                    $effective_category_id = (int) ll_tools_get_effective_category_id_for_wordset($category_ref, $context_wordset_id, true);
                    if ($effective_category_id > 0) {
                        $category_ref = $effective_category_id;
                    }
                }
            }
        }
        if ($category_ref > 0 && function_exists('ll_tools_get_category_quiz_config')) {
            $quiz_config = (array) ll_tools_get_category_quiz_config($category_ref);
        }
    }

    $prompt_type = sanitize_key((string) ($quiz_config['prompt_type'] ?? 'audio'));
    $option_type = sanitize_key((string) ($quiz_config['option_type'] ?? 'image'));
    $requires_audio = function_exists('ll_tools_quiz_requires_audio')
        ? ll_tools_quiz_requires_audio(
            [
                'prompt_type' => $prompt_type,
                'option_type' => $option_type,
            ],
            $option_type
        )
        : ($prompt_type === 'audio' || in_array($option_type, ['audio', 'text_audio'], true));
    $requires_image = function_exists('ll_tools_quiz_requires_image')
        ? ll_tools_quiz_requires_image(
            [
                'prompt_type' => $prompt_type,
                'option_type' => $option_type,
            ],
            $option_type
        )
        : (($prompt_type === 'image') || ($option_type === 'image'));

    $has_audio = !empty($word['has_audio']) || !empty($word['audio']);
    $has_image = !empty($word['has_image']) || !empty($word['image']);
    $eligible = $tracked
        && (!$requires_audio || $has_audio)
        && (!$requires_image || $has_image);

    return [
        'normalized_gender' => $gender_marked ? $normalized_gender : '',
        'gender_marked' => $gender_marked,
        'gender_progress_tracked' => $tracked,
        'gender_eligible' => $eligible,
        'requires_audio' => (bool) $requires_audio,
        'requires_image' => (bool) $requires_image,
    ];
}

/** Reset memoized recording types when a long-lived caller starts a new request. */
function ll_tools_reset_word_practice_recording_types_request_cache(): void {
    unset($GLOBALS['ll_tools_word_practice_recording_types_request_cache']);
}

function ll_tools_get_word_practice_recording_types_map(array $word_ids, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    if (!isset($wpdb) || !($wpdb instanceof wpdb)) {
        $complete = false;
        return [];
    }

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));

    if (empty($word_ids)) {
        return [];
    }

    if (!isset($GLOBALS['ll_tools_word_practice_recording_types_request_cache'])) {
        $GLOBALS['ll_tools_word_practice_recording_types_request_cache'] = [];
    }
    $cache =& $GLOBALS['ll_tools_word_practice_recording_types_request_cache'];
    $missing = [];
    foreach ($word_ids as $word_id) {
        if (!array_key_exists($word_id, $cache)) {
            $missing[] = $word_id;
        }
    }

    if (!empty($missing)) {
        $types_by_word = [];
        foreach (array_chunk($missing, 500) as $chunk) {
            $chunk = array_values(array_filter(array_map('intval', $chunk), static function (int $word_id): bool {
                return $word_id > 0;
            }));
            if (empty($chunk)) {
                continue;
            }

            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
            $sql = $wpdb->prepare(
                "
                SELECT p.post_parent AS word_id, t.slug AS recording_type
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm
                    ON pm.post_id = p.ID
                   AND pm.meta_key = %s
                   AND pm.meta_value <> ''
                INNER JOIN {$wpdb->term_relationships} tr
                    ON tr.object_id = p.ID
                INNER JOIN {$wpdb->term_taxonomy} tt
                    ON tt.term_taxonomy_id = tr.term_taxonomy_id
                   AND tt.taxonomy = %s
                INNER JOIN {$wpdb->terms} t
                    ON t.term_id = tt.term_id
                WHERE p.post_type = %s
                  AND p.post_status = %s
                  AND p.post_parent IN ({$placeholders})
                ",
                array_merge(['audio_file_path', 'recording_type', 'word_audio', 'publish'], $chunk)
            );

            $wpdb->last_error = '';
            $rows = $wpdb->get_results($sql, ARRAY_A);
            if ($wpdb->last_error !== '') {
                $complete = false;
                return [];
            }

            foreach ((array) $rows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $word_id = isset($row['word_id']) ? (int) $row['word_id'] : 0;
                if ($word_id <= 0) {
                    continue;
                }

                $slug = ll_tools_normalize_practice_recording_type_slug((string) ($row['recording_type'] ?? ''));
                if ($slug === '') {
                    continue;
                }

                if (!isset($types_by_word[$word_id])) {
                    $types_by_word[$word_id] = [];
                }
                $types_by_word[$word_id][$slug] = $slug;
            }
        }

        foreach ($missing as $word_id) {
            $cache[$word_id] = ll_tools_sort_practice_recording_types(array_values($types_by_word[$word_id] ?? []));
        }
    }

    $out = [];
    foreach ($word_ids as $word_id) {
        $out[$word_id] = isset($cache[$word_id]) && is_array($cache[$word_id])
            ? $cache[$word_id]
            : [];
    }

    return $out;
}

function ll_tools_get_word_practice_recording_types(int $word_id): array {
    $map = ll_tools_get_word_practice_recording_types_map([$word_id]);
    return $map[$word_id] ?? [];
}

function ll_tools_get_progress_row_practice_correct_recording_types(array $row): array {
    if (isset($row['practice_correct_recording_types']) && is_array($row['practice_correct_recording_types'])) {
        return ll_tools_sort_practice_recording_types((array) $row['practice_correct_recording_types']);
    }
    return ll_tools_decode_practice_recording_types($row['practice_correct_recording_types'] ?? '');
}

function ll_tools_progress_row_has_practice_recording_tracking(array $row): bool {
    $stored_required = ll_tools_decode_practice_recording_types(
        $row['practice_required_recording_types_json'] ?? ($row['practice_required_recording_types'] ?? '')
    );
    $stored_correct = ll_tools_decode_practice_recording_types(
        $row['practice_correct_recording_types_json'] ?? ($row['practice_correct_recording_types'] ?? '')
    );

    return !empty($stored_required) || !empty($stored_correct);
}

function ll_tools_get_progress_row_practice_required_recording_types(array $row): array {
    $resolved = $row['practice_required_recording_types_resolved'] ?? null;
    if (is_array($resolved) && $resolved) {
        return ll_tools_sort_practice_recording_types($resolved);
    }

    if (isset($row['practice_required_recording_types']) && is_array($row['practice_required_recording_types'])) {
        $stored = ll_tools_sort_practice_recording_types((array) $row['practice_required_recording_types']);
    } else {
        $stored = ll_tools_decode_practice_recording_types($row['practice_required_recording_types'] ?? '');
    }

    if ($stored || is_array($resolved)) {
        return $stored;
    }

    $word_id = isset($row['word_id']) ? (int) $row['word_id'] : 0;
    if ($word_id <= 0) {
        return [];
    }

    return ll_tools_get_word_practice_recording_types($word_id);
}

function ll_tools_attach_user_practice_progress_to_words(array $words, $user_id = 0, array $context = []): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    if (empty($words)) {
        return $words;
    }

    $context_wordset_id = max(0, (int) ($context['wordset_id'] ?? 0));
    $context_category_id = max(0, (int) ($context['category_id'] ?? 0));
    $context_category_name = sanitize_text_field((string) ($context['category_name'] ?? ''));
    $context_quiz_config = (isset($context['quiz_config']) && is_array($context['quiz_config'])) ? $context['quiz_config'] : [];

    $word_ids = array_values(array_unique(array_filter(array_map(static function ($word): int {
        return (is_array($word) && !empty($word['id'])) ? (int) $word['id'] : 0;
    }, $words), static function (int $word_id): bool {
        return $word_id > 0;
    })));

    $progress_rows = ($uid > 0)
        ? ll_tools_get_user_word_progress_rows($uid, $word_ids)
        : [];

    foreach ($words as $idx => $word) {
        if (!is_array($word)) {
            continue;
        }

        $word_id = isset($word['id']) ? (int) $word['id'] : 0;
        $row = ($word_id > 0 && isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id]))
            ? $progress_rows[$word_id]
            : [];

        $resolved_wordset_id = $context_wordset_id;
        if ($resolved_wordset_id <= 0) {
            $wordset_ids = array_values(array_filter(array_map('intval', (array) ($word['wordset_ids'] ?? [])), static function (int $wordset_id): bool {
                return $wordset_id > 0;
            }));
            $resolved_wordset_id = !empty($wordset_ids) ? (int) $wordset_ids[0] : 0;
        }

        $resolved_category_id = $context_category_id;
        if ($resolved_category_id <= 0) {
            $resolved_category_id = max(0, (int) ($word['category_id'] ?? 0));
        }

        $support = ll_tools_get_word_gender_support_snapshot($word, $resolved_wordset_id, [
            'category_id' => $resolved_category_id,
            'category_name' => $context_category_name,
            'quiz_config' => $context_quiz_config,
        ]);
        $progress_status = ll_tools_user_progress_word_status($row);
        $progress_total_coverage = max(0, (int) ($row['total_coverage'] ?? 0));

        $words[$idx]['practice_correct_recording_types'] = ll_tools_get_progress_row_practice_correct_recording_types($row);
        $words[$idx]['practice_exposure_count'] = max(0, (int) ($row['coverage_practice'] ?? 0));
        $words[$idx]['progress_status'] = $progress_status;
        $words[$idx]['status'] = $progress_status;
        $words[$idx]['difficulty_score'] = function_exists('ll_tools_user_progress_word_difficulty_score')
            ? max(0, (int) ll_tools_user_progress_word_difficulty_score($row))
            : 0;
        $words[$idx]['progress_total_coverage'] = $progress_total_coverage;
        $words[$idx]['progress_stage'] = max(0, (int) ($row['stage'] ?? 0));
        $words[$idx]['progress_last_mode'] = isset($row['last_mode'])
            ? (string) $row['last_mode']
            : '';
        $words[$idx]['progress_last_seen_at'] = isset($row['last_seen_at'])
            ? (string) $row['last_seen_at']
            : '';
        $words[$idx]['normalized_grammatical_gender'] = (string) ($support['normalized_gender'] ?? '');
        $words[$idx]['gender_marked'] = !empty($support['gender_marked']);
        $words[$idx]['gender_progress_tracked'] = !empty($support['gender_progress_tracked']);
        $words[$idx]['gender_eligible'] = !empty($support['gender_eligible']);
        $words[$idx]['gender_progress'] = ll_tools_get_progress_row_gender_progress($row);
        if ($context_category_name !== '') {
            $words[$idx]['__categoryName'] = $context_category_name;
        }
        if ($words[$idx]['normalized_grammatical_gender'] !== '') {
            $words[$idx]['__gender_label'] = $words[$idx]['normalized_grammatical_gender'];
        }
    }

    return $words;
}

/**
 * Reset the event-local source-read failure before resolving one raw event.
 */
function ll_tools_user_progress_clear_source_error(): void {
    unset($GLOBALS['ll_tools_user_progress_source_error']);
}

/**
 * Preserve the first source-read failure so a later successful query cannot mask it.
 */
function ll_tools_user_progress_mark_source_error(string $operation, string $detail = ''): WP_Error {
    $existing = $GLOBALS['ll_tools_user_progress_source_error'] ?? null;
    if ($existing instanceof WP_Error) {
        return $existing;
    }

    $error = new WP_Error(
        'progress_source_incomplete',
        __('Flashcard data is temporarily unavailable.', 'll-tools-text-domain'),
        [
            'retryable' => true,
            'operation' => sanitize_key($operation),
            'detail' => $detail,
        ]
    );
    $GLOBALS['ll_tools_user_progress_source_error'] = $error;
    do_action('ll_tools_user_progress_source_error', $error, $operation, $detail);

    return $error;
}

function ll_tools_user_progress_get_source_error(): ?WP_Error {
    $error = $GLOBALS['ll_tools_user_progress_source_error'] ?? null;
    return $error instanceof WP_Error ? $error : null;
}

/**
 * Clear stale wpdb state immediately before one source read.
 */
function ll_tools_user_progress_prepare_source_read(): void {
    global $wpdb;
    $wpdb->last_error = '';
}

/**
 * Capture a source read immediately, including typed WordPress API failures.
 *
 * @param mixed $result Optional WordPress API result that may be a WP_Error.
 */
function ll_tools_user_progress_capture_source_error(string $operation, $result = null): ?WP_Error {
    global $wpdb;

    $detail = (string) $wpdb->last_error;
    if (is_wp_error($result)) {
        $result_detail = trim((string) $result->get_error_message());
        if ($result_detail !== '') {
            $detail = $detail !== '' ? $detail . '; ' . $result_detail : $result_detail;
        }
    }
    $wpdb->last_error = '';

    if ($detail !== '' || is_wp_error($result)) {
        return ll_tools_user_progress_mark_source_error($operation, $detail);
    }

    return ll_tools_user_progress_get_source_error();
}

/**
 * Resolve an isolated category only when the full source/target relationship is verified.
 *
 * Historical repair may preserve a category ID only after a separate lookup
 * confirms that its term was deleted; query failures remain retryable errors.
 */
function ll_tools_user_progress_resolve_effective_category_id(
    int $category_id,
    int $wordset_id,
    bool $create_missing = true,
    bool $preserve_confirmed_missing = false
): int {
    $category_id = max(0, $category_id);
    $wordset_id = max(0, $wordset_id);
    if ($category_id <= 0 || $wordset_id <= 0) {
        return $category_id;
    }

    if (function_exists('ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete')) {
        ll_tools_user_progress_prepare_source_read();
        $resolved = ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete(
            [$category_id],
            $wordset_id,
            $create_missing
        );
        $source_error = ll_tools_user_progress_capture_source_error('category_isolation', $resolved);
        if ($resolved === null && !($source_error instanceof WP_Error)) {
            if ($preserve_confirmed_missing) {
                ll_tools_user_progress_prepare_source_read();
                $source_term = get_term($category_id, 'word-category');
                $source_error = ll_tools_user_progress_capture_source_error(
                    'category_isolation_source',
                    $source_term
                );
                if (!($source_error instanceof WP_Error) && !($source_term instanceof WP_Term)) {
                    return $category_id;
                }
            }
            if (!($source_error instanceof WP_Error)) {
                $source_error = ll_tools_user_progress_mark_source_error(
                    'category_isolation',
                    'The isolated category relationship could not be verified.'
                );
            }
        }
        if ($source_error instanceof WP_Error || !is_array($resolved) || empty($resolved[0])) {
            return 0;
        }

        return max(0, (int) $resolved[0]);
    }

    if (function_exists('ll_tools_get_effective_category_id_for_wordset')) {
        ll_tools_user_progress_prepare_source_read();
        $resolved = (int) ll_tools_get_effective_category_id_for_wordset($category_id, $wordset_id, $create_missing);
        if (ll_tools_user_progress_capture_source_error('category_isolation') instanceof WP_Error) {
            return 0;
        }
        return $resolved > 0 ? $resolved : $category_id;
    }

    return $category_id;
}

require_once __DIR__ . '/user-progress-schema.php';

function ll_tools_default_user_study_goals(): array {
    return [
        'enabled_modes' => ll_tools_progress_modes(),
        'ignored_category_ids' => [],
        'preferred_wordset_ids' => [],
        'placement_known_category_ids' => [],
        'daily_new_word_target' => 2,
        'priority_focus' => '',
        'prioritize_new_words' => false,
        'prioritize_studied_words' => false,
        'prioritize_learned_words' => false,
        'prefer_starred_words' => false,
        'prefer_hard_words' => false,
    ];
}

function ll_tools_user_study_goal_array_limit(string $array_key): int {
    $defaults = [
        'ignored_category_ids' => 1000,
        'preferred_wordset_ids' => 250,
        'placement_known_category_ids' => 1000,
    ];
    $default = $defaults[$array_key] ?? 1000;
    $limit = (int) apply_filters('ll_tools_user_study_goal_array_limit', $default, $array_key);

    return max(0, (int) apply_filters("ll_tools_user_study_goal_{$array_key}_limit", $limit, $array_key));
}

function ll_tools_sanitize_user_study_goal_id_array($values, string $array_key): array {
    $clean = [];
    foreach ((array) $values as $value) {
        $id = (int) $value;
        if ($id <= 0) {
            continue;
        }
        $clean[$id] = $id;
    }

    $clean = array_values($clean);
    $limit = ll_tools_user_study_goal_array_limit($array_key);
    if ($limit <= 0) {
        return [];
    }

    return array_slice($clean, 0, $limit);
}

function ll_tools_user_progress_sync_word_ids_limit(): int {
    return max(0, (int) apply_filters('ll_tools_user_progress_sync_word_ids_limit', 5000));
}

/**
 * Return the bounded request budget for one user-study AJAX field.
 */
function ll_tools_user_study_request_field_limit(string $field): int {
    $defaults = [
        'events' => 200,
        'category_ids' => 1000,
        'word_ids' => ll_tools_user_progress_sync_word_ids_limit(),
        'goals' => 32,
        'word_filter' => 32,
    ];
    $hard_limits = [
        'events' => 500,
        'category_ids' => 2000,
        'word_ids' => 5000,
        'goals' => 64,
        'word_filter' => 64,
    ];
    $default = $defaults[$field] ?? 100;
    $hard_limit = $hard_limits[$field] ?? 1000;
    $limit = (int) apply_filters('ll_tools_user_study_request_field_limit', $default, $field);
    $limit = (int) apply_filters("ll_tools_user_study_request_{$field}_limit", $limit, $field);

    return max(0, min($hard_limit, $limit));
}

function ll_tools_user_study_request_field_byte_limit(string $field): int {
    $defaults = [
        'events' => 512 * 1024,
        'category_ids' => 32 * 1024,
        'word_ids' => 128 * 1024,
        'goals' => 256 * 1024,
        'word_filter' => 64 * 1024,
    ];
    $default = $defaults[$field] ?? (64 * 1024);
    $limit = (int) apply_filters('ll_tools_user_study_request_field_byte_limit', $default, $field);
    $limit = (int) apply_filters("ll_tools_user_study_request_{$field}_byte_limit", $limit, $field);

    return max(1024, min(MB_IN_BYTES, $limit));
}

/**
 * Check a PHP-parsed request value without creating another serialized copy.
 */
function ll_tools_user_study_request_value_fits_budget($value, int $byte_limit, int $node_limit): bool {
    $remaining_bytes = max(0, $byte_limit);
    $remaining_nodes = max(1, $node_limit);
    $stack = [[$value, 0]];

    while ($stack !== []) {
        [$current, $depth] = array_pop($stack);
        $remaining_nodes--;
        if ($remaining_nodes < 0 || $depth > 6) {
            return false;
        }

        if (is_array($current)) {
            foreach ($current as $key => $child) {
                $remaining_bytes -= strlen((string) $key) + 4;
                if ($remaining_bytes < 0) {
                    return false;
                }
                $stack[] = [$child, $depth + 1];
            }
            continue;
        }
        if (!is_scalar($current) && $current !== null) {
            return false;
        }

        $remaining_bytes -= strlen((string) $current) + 4;
        if ($remaining_bytes < 0) {
            return false;
        }
    }

    return true;
}

/**
 * Decode an AJAX collection only after cheap byte/count admission checks.
 *
 * @return array|WP_Error
 */
function ll_tools_user_study_parse_request_collection(
    $raw,
    string $field,
    bool $require_list = true
) {
    $item_limit = ll_tools_user_study_request_field_limit($field);
    $byte_limit = ll_tools_user_study_request_field_byte_limit($field);
    $node_limit = max(64, min(10000, max(1, $item_limit) * 32));
    if (is_array($raw)) {
        if (count($raw) > $item_limit) {
            return new WP_Error('request_payload_too_large');
        }
        if (!ll_tools_user_study_request_value_fits_budget($raw, $byte_limit, $node_limit)) {
            return new WP_Error('request_payload_too_large');
        }
        $decoded = wp_unslash($raw);
    } elseif (is_scalar($raw)) {
        $encoded = wp_unslash((string) $raw);
        if (strlen($encoded) > $byte_limit) {
            return new WP_Error('request_payload_too_large');
        }
        $decoded = json_decode($encoded, true);
        if (!is_array($decoded)) {
            return new WP_Error('invalid_request_payload');
        }
        if (count($decoded) > $item_limit) {
            return new WP_Error('request_payload_too_large');
        }
        if (!ll_tools_user_study_request_value_fits_budget($decoded, $byte_limit, $node_limit)) {
            return new WP_Error('request_payload_too_large');
        }
    } else {
        return new WP_Error('invalid_request_payload');
    }

    $is_list = $decoded === [] || array_keys($decoded) === range(0, count($decoded) - 1);
    if ($require_list && !$is_list) {
        return new WP_Error('invalid_request_payload');
    }

    return $decoded;
}

/**
 * Parse a bounded positive-ID list without mapping an oversized collection.
 *
 * @return int[]|WP_Error
 */
function ll_tools_user_study_parse_request_id_collection($raw, string $field = 'category_ids') {
    $values = ll_tools_user_study_parse_request_collection($raw, $field, true);
    if (is_wp_error($values)) {
        return $values;
    }

    $ids = [];
    foreach ($values as $value) {
        if (!is_scalar($value)) {
            return new WP_Error('invalid_request_payload');
        }
        $id = (int) $value;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

function ll_tools_user_study_send_request_collection_error(WP_Error $error): void {
    $status = $error->get_error_code() === 'request_payload_too_large' ? 413 : 400;
    wp_send_json_error(['message' => __('Invalid request.', 'll-tools-text-domain')], $status);
}

function ll_tools_sanitize_user_progress_sync_word_ids($values): array {
    $clean = [];
    foreach ((array) $values as $value) {
        $id = (int) $value;
        if ($id <= 0) {
            continue;
        }
        $clean[$id] = $id;
    }

    $clean = array_values($clean);
    $limit = ll_tools_user_progress_sync_word_ids_limit();
    if ($limit <= 0) {
        return [];
    }

    return array_slice($clean, 0, $limit);
}

function ll_tools_user_study_priority_focus_options(): array {
    return ['new', 'studied', 'learned', 'starred', 'hard'];
}

function ll_tools_normalize_user_study_priority_focus($focus): string {
    $key = sanitize_key((string) $focus);
    return in_array($key, ll_tools_user_study_priority_focus_options(), true) ? $key : '';
}

function ll_tools_sanitize_user_study_goals(array $raw): array {
    $defaults = ll_tools_default_user_study_goals();

    $enabled = isset($raw['enabled_modes']) ? (array) $raw['enabled_modes'] : $defaults['enabled_modes'];
    $enabled = array_values(array_unique(array_filter(array_map('ll_tools_normalize_progress_mode', $enabled))));
    if (empty($enabled)) {
        $enabled = $defaults['enabled_modes'];
    }

    $ignored = isset($raw['ignored_category_ids']) ? (array) $raw['ignored_category_ids'] : [];
    $ignored = ll_tools_sanitize_user_study_goal_id_array($ignored, 'ignored_category_ids');
    if (!empty($ignored) && function_exists('ll_tools_wordset_isolation_expand_category_id_list_across_wordsets')) {
        $expanded_ignored = ll_tools_wordset_isolation_expand_category_id_list_across_wordsets($ignored);
        if (!empty($expanded_ignored)) {
            $ignored = ll_tools_sanitize_user_study_goal_id_array($expanded_ignored, 'ignored_category_ids');
        }
    }

    $preferred_wordsets = isset($raw['preferred_wordset_ids']) ? (array) $raw['preferred_wordset_ids'] : [];
    $preferred_wordsets = ll_tools_sanitize_user_study_goal_id_array($preferred_wordsets, 'preferred_wordset_ids');

    $placement = isset($raw['placement_known_category_ids']) ? (array) $raw['placement_known_category_ids'] : [];
    $placement = ll_tools_sanitize_user_study_goal_id_array($placement, 'placement_known_category_ids');
    if (!empty($placement) && function_exists('ll_tools_wordset_isolation_expand_category_id_list_across_wordsets')) {
        $expanded_placement = ll_tools_wordset_isolation_expand_category_id_list_across_wordsets($placement);
        if (!empty($expanded_placement)) {
            $placement = ll_tools_sanitize_user_study_goal_id_array($expanded_placement, 'placement_known_category_ids');
        }
    }

    $daily = isset($raw['daily_new_word_target']) ? (int) $raw['daily_new_word_target'] : (int) $defaults['daily_new_word_target'];
    $daily = max(0, min(12, $daily));

    $priority_focus = ll_tools_normalize_user_study_priority_focus($raw['priority_focus'] ?? '');
    if ($priority_focus === '') {
        $legacy_focus_order = [
            'new' => !empty($raw['prioritize_new_words']),
            'studied' => !empty($raw['prioritize_studied_words']),
            'learned' => !empty($raw['prioritize_learned_words']),
            'starred' => !empty($raw['prefer_starred_words']),
            'hard' => !empty($raw['prefer_hard_words']),
        ];
        foreach ($legacy_focus_order as $legacy_key => $is_enabled) {
            if ($is_enabled) {
                $priority_focus = $legacy_key;
                break;
            }
        }
    }

    $prioritize_new_words = ($priority_focus === 'new');
    $prioritize_studied_words = ($priority_focus === 'studied');
    $prioritize_learned_words = ($priority_focus === 'learned');
    $prefer_starred_words = ($priority_focus === 'starred');
    $prefer_hard_words = ($priority_focus === 'hard');

    return [
        'enabled_modes' => $enabled,
        'ignored_category_ids' => $ignored,
        'preferred_wordset_ids' => $preferred_wordsets,
        'placement_known_category_ids' => $placement,
        'daily_new_word_target' => $daily,
        'priority_focus' => $priority_focus,
        'prioritize_new_words' => $prioritize_new_words,
        'prioritize_studied_words' => $prioritize_studied_words,
        'prioritize_learned_words' => $prioritize_learned_words,
        'prefer_starred_words' => $prefer_starred_words,
        'prefer_hard_words' => $prefer_hard_words,
    ];
}

/** Read goals without repairing stored IDs when source data is incomplete. */
function ll_tools_read_user_study_goals(int $user_id) {
    return ll_tools_with_complete_source_reads(
        static fn() => ll_tools_sanitize_user_study_goals((array) get_user_meta($user_id, LL_TOOLS_USER_GOALS_META, true)),
        static fn() => new WP_Error('study_goals_unavailable', __('Something went wrong. Please try again.', 'll-tools-text-domain'))
    );
}

function ll_tools_get_user_study_goals($user_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($uid <= 0) {
        return ll_tools_default_user_study_goals();
    }
    $raw = get_user_meta($uid, LL_TOOLS_USER_GOALS_META, true);
    if (!is_array($raw)) {
        $raw = [];
    }
    $normalized = ll_tools_sanitize_user_study_goals($raw);

    $raw_ignored = array_values(array_unique(array_filter(array_map('intval', (array) ($raw['ignored_category_ids'] ?? [])), static function (int $id): bool {
        return $id > 0;
    })));
    $raw_placement = array_values(array_unique(array_filter(array_map('intval', (array) ($raw['placement_known_category_ids'] ?? [])), static function (int $id): bool {
        return $id > 0;
    })));
    if ($normalized['ignored_category_ids'] !== $raw_ignored || $normalized['placement_known_category_ids'] !== $raw_placement) {
        $repaired = $raw;
        $repaired['ignored_category_ids'] = $normalized['ignored_category_ids'];
        $repaired['placement_known_category_ids'] = $normalized['placement_known_category_ids'];
        ll_tools_user_progress_compare_and_swap_user_meta(
            $uid,
            LL_TOOLS_USER_GOALS_META,
            $raw,
            $repaired
        );
    }

    return ll_tools_user_study_goals_for_profile($normalized, $uid);
}

/** Hide age-restricted preferences while leaving a learner's stored goals intact. */
function ll_tools_user_study_goals_for_profile(array $goals, int $user_id): array {
    if (!ll_tools_child_profile_allows_advanced_quizzes($user_id)) {
        $goals['enabled_modes'] = array_values(array_intersect($goals['enabled_modes'], ll_tools_get_study_launch_mode_order(true, $user_id))) ?: ['practice'];
    }
    if ($goals['priority_focus'] === 'starred' && !ll_tools_child_profile_allows_stars($user_id)) {
        $goals['priority_focus'] = '';
        $goals['prefer_starred_words'] = false;
    }
    if ($goals['priority_focus'] === 'hard' && ll_tools_is_young_child_profile($user_id)) {
        $goals['priority_focus'] = '';
        $goals['prefer_hard_words'] = false;
    }
    return $goals;
}

function ll_tools_save_user_study_goals(array $goals, $user_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($uid <= 0) {
        return ll_tools_default_user_study_goals();
    }
    $normalized = ll_tools_sanitize_user_study_goals($goals);
    update_user_meta($uid, LL_TOOLS_USER_GOALS_META, $normalized);
    return ll_tools_user_study_goals_for_profile($normalized, $uid);
}

function ll_tools_repair_user_category_progress_store_for_isolation(array $raw_progress): array {
    if (empty($raw_progress)) {
        return [];
    }

    $modes = ll_tools_progress_modes();
    $repaired = [];
    foreach ($raw_progress as $raw_category_id => $entry) {
        $category_id = (int) $raw_category_id;
        if ($category_id <= 0 || !is_array($entry)) {
            continue;
        }

        $wordset_id = max(0, (int) ($entry['wordset_id'] ?? 0));
        $target_category_id = $category_id;
        if ($wordset_id > 0) {
            $effective_category_id = ll_tools_user_progress_resolve_effective_category_id(
                $category_id,
                $wordset_id,
                true,
                true
            );
            if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
                return [];
            }
            if ($effective_category_id > 0) {
                $target_category_id = $effective_category_id;
            }
        }

        $by_mode_raw = isset($entry['exposure_by_mode']) && is_array($entry['exposure_by_mode']) ? $entry['exposure_by_mode'] : [];
        if (!isset($repaired[$target_category_id])) {
            $repaired[$target_category_id] = [
                'category_id'      => $target_category_id,
                'wordset_id'       => $wordset_id,
                'exposure_total'   => 0,
                'exposure_by_mode' => array_fill_keys($modes, 0),
                'last_mode'        => 'practice',
                'last_seen_at'     => '',
            ];
        }

        $target_entry = $repaired[$target_category_id];
        $target_entry['wordset_id'] = max(0, (int) ($target_entry['wordset_id'] ?? 0)) ?: $wordset_id;
        $target_entry['exposure_total'] += max(0, (int) ($entry['exposure_total'] ?? 0));
        foreach ($modes as $mode) {
            $target_entry['exposure_by_mode'][$mode] = max(0, (int) ($target_entry['exposure_by_mode'][$mode] ?? 0))
                + max(0, (int) ($by_mode_raw[$mode] ?? 0));
        }

        $candidate_last_seen_at = isset($entry['last_seen_at']) ? (string) $entry['last_seen_at'] : '';
        if (
            $target_entry['last_seen_at'] === ''
            || ($candidate_last_seen_at !== '' && strcmp($candidate_last_seen_at, (string) $target_entry['last_seen_at']) > 0)
        ) {
            $target_entry['last_seen_at'] = $candidate_last_seen_at;
            $target_entry['last_mode'] = ll_tools_normalize_progress_mode((string) ($entry['last_mode'] ?? 'practice'));
        }

        $repaired[$target_category_id] = $target_entry;
    }

    return $repaired;
}

function ll_tools_get_user_category_progress($user_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($uid <= 0) {
        return [];
    }
    if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
        return [];
    }

    ll_tools_user_progress_prepare_source_read();
    $raw = get_user_meta($uid, LL_TOOLS_USER_CATEGORY_PROGRESS_META, true);
    if (ll_tools_user_progress_capture_source_error('category_progress_meta') instanceof WP_Error) {
        return [];
    }
    if (!is_array($raw)) {
        return [];
    }
    $repaired_raw = ll_tools_repair_user_category_progress_store_for_isolation($raw);
    if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
        return [];
    }
    if ($repaired_raw !== $raw) {
        ll_tools_user_progress_prepare_source_read();
        ll_tools_user_progress_compare_and_swap_user_meta(
            $uid,
            LL_TOOLS_USER_CATEGORY_PROGRESS_META,
            $raw,
            $repaired_raw
        );
        if (ll_tools_user_progress_capture_source_error('category_progress_repair') instanceof WP_Error) {
            return [];
        }
        $raw = $repaired_raw;
    }

    $modes = ll_tools_progress_modes();
    $out = [];
    foreach ($raw as $cid => $entry) {
        $category_id = (int) $cid;
        if ($category_id <= 0 || !is_array($entry)) {
            continue;
        }
        $by_mode_raw = isset($entry['exposure_by_mode']) && is_array($entry['exposure_by_mode']) ? $entry['exposure_by_mode'] : [];
        $by_mode = [];
        foreach ($modes as $mode) {
            $by_mode[$mode] = max(0, (int) ($by_mode_raw[$mode] ?? 0));
        }
        $out[$category_id] = [
            'category_id'      => $category_id,
            'wordset_id'       => max(0, (int) ($entry['wordset_id'] ?? 0)),
            'exposure_total'   => max(0, (int) ($entry['exposure_total'] ?? 0)),
            'exposure_by_mode' => $by_mode,
            'last_mode'        => ll_tools_normalize_progress_mode((string) ($entry['last_mode'] ?? 'practice')),
            'last_seen_at'     => isset($entry['last_seen_at']) ? (string) $entry['last_seen_at'] : '',
        ];
    }

    return $out;
}

/**
 * Update progress metadata and distinguish an unchanged value from a failed write.
 *
 * WordPress returns false for both cases. The readback keeps progress ingestion
 * fail-closed without turning a harmless no-op into a retry loop.
 */
function ll_tools_user_progress_update_meta_verified(int $user_id, string $meta_key, $value, bool $preserve_slashes = false): bool {
    global $wpdb;

    if ($user_id <= 0 || $meta_key === '') {
        return false;
    }

    $write_allowed = (bool) apply_filters(
        'll_tools_user_progress_meta_write_allowed',
        true,
        $user_id,
        $meta_key,
        $value
    );
    if (!$write_allowed) {
        return false;
    }

    $wpdb->last_error = '';
    $updated = update_user_meta($user_id, $meta_key, $preserve_slashes ? wp_slash($value) : $value);
    if ((string) $wpdb->last_error !== '') {
        return false;
    }
    if ($updated !== false) {
        return true;
    }

    $wpdb->last_error = '';
    $stored = get_user_meta($user_id, $meta_key, true);
    return (string) $wpdb->last_error === '' && $stored === $value;
}

function ll_tools_record_category_exposure($user_id, int $category_id, string $mode, int $wordset_id = 0, int $delta = 1): bool {
    $uid = (int) $user_id;
    $category_id = (int) $category_id;
    $wordset_id = (int) $wordset_id;
    $delta = max(1, (int) $delta);
    if ($uid <= 0 || $category_id <= 0) {
        return false;
    }
    if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
        return false;
    }
    if ($wordset_id > 0) {
        $effective_category_id = ll_tools_user_progress_resolve_effective_category_id($category_id, $wordset_id, true);
        if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
            return false;
        }
        if ($effective_category_id > 0) {
            $category_id = $effective_category_id;
        }
    }

    $mode = ll_tools_normalize_progress_mode($mode);
    $progress = ll_tools_get_user_category_progress($uid);
    if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
        return false;
    }
    if (!isset($progress[$category_id])) {
        $progress[$category_id] = [
            'category_id'      => $category_id,
            'wordset_id'       => max(0, $wordset_id),
            'exposure_total'   => 0,
            'exposure_by_mode' => array_fill_keys(ll_tools_progress_modes(), 0),
            'last_mode'        => $mode,
            'last_seen_at'     => '',
        ];
    }

    $entry = $progress[$category_id];
    $entry['exposure_total'] = max(0, (int) $entry['exposure_total']) + $delta;
    $entry['exposure_by_mode'][$mode] = max(0, (int) ($entry['exposure_by_mode'][$mode] ?? 0)) + $delta;
    $entry['last_mode'] = $mode;
    $entry['last_seen_at'] = gmdate('Y-m-d H:i:s');
    if ($wordset_id > 0) {
        $entry['wordset_id'] = $wordset_id;
    }

    $progress[$category_id] = $entry;
    return ll_tools_user_progress_update_meta_verified($uid, LL_TOOLS_USER_CATEGORY_PROGRESS_META, $progress);
}

/**
 * Bound the category list accepted from one completed client session.
 */
function ll_tools_user_progress_session_category_limit(): int {
    $limit = (int) apply_filters('ll_tools_user_progress_session_category_limit', 1000);
    return max(1, min(1000, $limit));
}

/**
 * Bound one client-reported practice result while allowing large wordsets to
 * complete as a single logical session across transport chunks.
 */
function ll_tools_user_progress_practice_result_score_limit(): int {
    $limit = (int) apply_filters('ll_tools_user_progress_practice_result_score_limit', 100000);
    return max(1, min(1000000, $limit));
}

/**
 * Bound one category-study event so a corrupt client cannot create huge jumps.
 */
function ll_tools_user_progress_category_study_units_limit(): int {
    $limit = (int) apply_filters('ll_tools_user_progress_category_study_units_limit', 1000);
    return max(1, min(1000, $limit));
}

/**
 * Apply a sanitized session category list with one read and one verified write.
 *
 * The caller resolves wordset-isolated category IDs before opening the event
 * transaction. Keeping this helper purely in-memory avoids one full user-meta
 * rewrite per category while preserving the transaction's all-or-nothing edge.
 *
 * @param array<int,mixed> $category_ids
 */
function ll_tools_record_category_exposures_batch(
    int $user_id,
    array $category_ids,
    string $mode,
    int $wordset_id = 0,
    int $delta = 1
): bool {
    $user_id = max(0, $user_id);
    $wordset_id = max(0, $wordset_id);
    $delta = max(1, min(ll_tools_user_progress_category_study_units_limit(), $delta));
    $category_ids = array_slice(
        array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
            return $category_id > 0;
        }))),
        0,
        ll_tools_user_progress_session_category_limit()
    );
    if ($user_id <= 0) {
        return false;
    }
    if ($category_ids === []) {
        return true;
    }
    if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
        return false;
    }

    $mode = ll_tools_normalize_progress_mode($mode);
    $progress = ll_tools_get_user_category_progress($user_id);
    if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
        return false;
    }

    $seen_at = gmdate('Y-m-d H:i:s');
    foreach ($category_ids as $category_id) {
        if (!isset($progress[$category_id])) {
            $progress[$category_id] = [
                'category_id' => $category_id,
                'wordset_id' => $wordset_id,
                'exposure_total' => 0,
                'exposure_by_mode' => array_fill_keys(ll_tools_progress_modes(), 0),
                'last_mode' => $mode,
                'last_seen_at' => '',
            ];
        }

        $entry = $progress[$category_id];
        $entry['exposure_total'] = max(0, (int) ($entry['exposure_total'] ?? 0)) + $delta;
        $entry['exposure_by_mode'] = isset($entry['exposure_by_mode']) && is_array($entry['exposure_by_mode'])
            ? $entry['exposure_by_mode']
            : array_fill_keys(ll_tools_progress_modes(), 0);
        $entry['exposure_by_mode'][$mode] = max(0, (int) ($entry['exposure_by_mode'][$mode] ?? 0)) + $delta;
        $entry['last_mode'] = $mode;
        $entry['last_seen_at'] = $seen_at;
        if ($wordset_id > 0) {
            $entry['wordset_id'] = $wordset_id;
        }
        $progress[$category_id] = $entry;
    }

    return ll_tools_user_progress_update_meta_verified(
        $user_id,
        LL_TOOLS_USER_CATEGORY_PROGRESS_META,
        $progress
    );
}

function ll_tools_prompt_card_progress_mastery_clean_threshold(): int {
    $threshold = (int) apply_filters('ll_tools_prompt_card_progress_mastery_clean_threshold', 3);
    return max(1, $threshold);
}

function ll_tools_get_user_prompt_card_progress($user_id = 0): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($uid <= 0) {
        return [];
    }

    if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
        return [];
    }

    ll_tools_user_progress_prepare_source_read();
    $raw = get_user_meta($uid, LL_TOOLS_USER_PROMPT_CARD_PROGRESS_META, true);
    if (ll_tools_user_progress_capture_source_error('prompt_card_progress_meta') instanceof WP_Error) {
        return [];
    }
    if (!is_array($raw)) {
        return [];
    }

    $out = [];
    foreach ($raw as $prompt_card_id => $entry) {
        $card_id = (int) $prompt_card_id;
        if ($card_id <= 0 || !is_array($entry)) {
            continue;
        }

        $out[$card_id] = [
            'prompt_card_id' => $card_id,
            'category_id' => max(0, (int) ($entry['category_id'] ?? 0)),
            'wordset_id' => max(0, (int) ($entry['wordset_id'] ?? 0)),
            'first_seen_at' => isset($entry['first_seen_at']) ? (string) $entry['first_seen_at'] : '',
            'last_seen_at' => isset($entry['last_seen_at']) ? (string) $entry['last_seen_at'] : '',
            'last_mode' => ll_tools_normalize_progress_mode((string) ($entry['last_mode'] ?? 'practice')),
            'exposure_total' => max(0, (int) ($entry['exposure_total'] ?? 0)),
            'correct_clean' => max(0, (int) ($entry['correct_clean'] ?? 0)),
            'correct_after_retry' => max(0, (int) ($entry['correct_after_retry'] ?? 0)),
            'incorrect' => max(0, (int) ($entry['incorrect'] ?? 0)),
            'current_correct_streak' => max(0, (int) ($entry['current_correct_streak'] ?? 0)),
            'mastery_unlocked' => !empty($entry['mastery_unlocked']),
            'updated_at' => isset($entry['updated_at']) ? (string) $entry['updated_at'] : '',
        ];
    }

    return $out;
}

function ll_tools_user_prompt_card_progress_status(array $row): string {
    $exposure_total = max(0, (int) ($row['exposure_total'] ?? 0));
    $clean = max(0, (int) ($row['correct_clean'] ?? 0));
    $retry = max(0, (int) ($row['correct_after_retry'] ?? 0));
    $incorrect = max(0, (int) ($row['incorrect'] ?? 0));

    if (!empty($row['mastery_unlocked']) || $clean >= ll_tools_prompt_card_progress_mastery_clean_threshold()) {
        return 'mastered';
    }

    if ($exposure_total > 0 || $clean > 0 || $retry > 0 || $incorrect > 0) {
        return 'studied';
    }

    return 'new';
}

function ll_tools_apply_prompt_card_progress_event(int $user_id, array $event, string $now_mysql): bool {
    if (!defined('LL_TOOLS_PROMPT_CARD_POST_TYPE')) {
        return false;
    }

    $payload = isset($event['payload']) && is_array($event['payload']) ? $event['payload'] : [];
    $prompt_card_id = isset($payload['prompt_card_id']) ? (int) $payload['prompt_card_id'] : 0;
    if ($prompt_card_id <= 0) {
        return false;
    }

    ll_tools_user_progress_prepare_source_read();
    $card = get_post($prompt_card_id);
    if (
        ll_tools_user_progress_capture_source_error('prompt_card_post', $card) instanceof WP_Error
        || !($card instanceof WP_Post)
        || $card->post_type !== LL_TOOLS_PROMPT_CARD_POST_TYPE
    ) {
        return false;
    }

    $progress = ll_tools_get_user_prompt_card_progress($user_id);
    if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
        return false;
    }
    $row = isset($progress[$prompt_card_id]) && is_array($progress[$prompt_card_id])
        ? $progress[$prompt_card_id]
        : [
            'prompt_card_id' => $prompt_card_id,
            'category_id' => 0,
            'wordset_id' => 0,
            'first_seen_at' => $now_mysql,
            'last_seen_at' => $now_mysql,
            'last_mode' => ll_tools_normalize_progress_mode((string) ($event['mode'] ?? 'practice')),
            'exposure_total' => 0,
            'correct_clean' => 0,
            'correct_after_retry' => 0,
            'incorrect' => 0,
            'current_correct_streak' => 0,
            'mastery_unlocked' => false,
            'updated_at' => $now_mysql,
        ];

    $category_id = max(0, (int) ($event['category_id'] ?? 0));
    if ($category_id <= 0) {
        $category_terms_complete = true;
        ll_tools_user_progress_prepare_source_read();
        $card_categories = function_exists('ll_tools_get_object_term_ids_map')
            ? ll_tools_get_object_term_ids_map([$prompt_card_id], 'word-category', $category_terms_complete)
            : [];
        $category_source_error = ll_tools_user_progress_capture_source_error('prompt_card_categories', $card_categories);
        if (!$category_terms_complete && !($category_source_error instanceof WP_Error)) {
            $category_source_error = ll_tools_user_progress_mark_source_error(
                'prompt_card_categories',
                'The prompt-card category relationship read was incomplete.'
            );
        }
        if ($category_source_error instanceof WP_Error) {
            return false;
        }
        $card_category_ids = isset($card_categories[$prompt_card_id]) && is_array($card_categories[$prompt_card_id])
            ? array_values(array_filter(array_map('intval', $card_categories[$prompt_card_id]), static function (int $id): bool {
                return $id > 0;
            }))
            : [];
        $category_id = !empty($card_category_ids) ? (int) $card_category_ids[0] : 0;
    }

    $wordset_id = max(0, (int) ($event['wordset_id'] ?? 0));
    if ($wordset_id <= 0) {
        $wordset_terms_complete = true;
        ll_tools_user_progress_prepare_source_read();
        $card_wordsets = function_exists('ll_tools_get_object_term_ids_map')
            ? ll_tools_get_object_term_ids_map([$prompt_card_id], 'wordset', $wordset_terms_complete)
            : [];
        $wordset_source_error = ll_tools_user_progress_capture_source_error('prompt_card_wordsets', $card_wordsets);
        if (!$wordset_terms_complete && !($wordset_source_error instanceof WP_Error)) {
            $wordset_source_error = ll_tools_user_progress_mark_source_error(
                'prompt_card_wordsets',
                'The prompt-card wordset relationship read was incomplete.'
            );
        }
        if ($wordset_source_error instanceof WP_Error) {
            return false;
        }
        $card_wordset_ids = isset($card_wordsets[$prompt_card_id]) && is_array($card_wordsets[$prompt_card_id])
            ? array_values(array_filter(array_map('intval', $card_wordsets[$prompt_card_id]), static function (int $id): bool {
                return $id > 0;
            }))
            : [];
        $wordset_id = !empty($card_wordset_ids) ? (int) $card_wordset_ids[0] : 0;
    }
    $row['last_seen_at'] = $now_mysql;
    $row['updated_at'] = $now_mysql;
    $row['last_mode'] = ll_tools_normalize_progress_mode((string) ($event['mode'] ?? 'practice'));
    if ($category_id > 0) {
        $row['category_id'] = $category_id;
    }
    if ($wordset_id > 0) {
        $row['wordset_id'] = $wordset_id;
    }

    $event_type = (string) ($event['event_type'] ?? 'word_exposure');
    if ($event_type === 'word_exposure') {
        $row['exposure_total'] = max(0, (int) $row['exposure_total']) + 1;
        if ((int) ($event['word_id'] ?? 0) <= 0 && $category_id > 0) {
            if (!ll_tools_record_category_exposure($user_id, $category_id, $row['last_mode'], $wordset_id, 1)) {
                return false;
            }
        }
    } elseif ($event_type === 'word_outcome') {
        $is_correct = $event['is_correct'] ?? null;
        $had_wrong_before = !empty($event['had_wrong_before']);
        if ($is_correct === true) {
            if ($had_wrong_before) {
                $row['correct_after_retry'] = max(0, (int) $row['correct_after_retry']) + 1;
            } else {
                $row['correct_clean'] = max(0, (int) $row['correct_clean']) + 1;
            }
            $row['current_correct_streak'] = max(0, (int) $row['current_correct_streak']) + 1;
        } elseif ($is_correct === false) {
            $row['incorrect'] = max(0, (int) $row['incorrect']) + 1;
            $row['current_correct_streak'] = 0;
        }

        if (max(0, (int) $row['correct_clean']) >= ll_tools_prompt_card_progress_mastery_clean_threshold()) {
            $row['mastery_unlocked'] = true;
        }
    }

    $progress[$prompt_card_id] = $row;
    return ll_tools_user_progress_update_meta_verified($user_id, LL_TOOLS_USER_PROMPT_CARD_PROGRESS_META, $progress);
}

function ll_tools_get_prompt_card_progress_summary_by_category($user_id = 0, int $wordset_id = 0, array $category_ids = []): array {
    if (!function_exists('ll_tools_get_prompt_card_ids_for_category_context')) {
        return [];
    }

    $uid = (int) ($user_id ?: get_current_user_id());
    if ($uid <= 0) {
        return [];
    }

    $category_ids = array_values(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    }));
    if (empty($category_ids)) {
        return [];
    }

    $progress = ll_tools_get_user_prompt_card_progress($uid);
    $summary = [];
    foreach ($category_ids as $category_id) {
        $summary[$category_id] = [
            'total' => 0,
            'mastered' => 0,
            'studied' => 0,
            'new' => 0,
            'last_seen_at' => '',
        ];
    }

    $tax_query = [
        [
            'taxonomy' => 'word-category',
            'field' => 'term_id',
            'terms' => $category_ids,
        ],
    ];
    if ($wordset_id > 0) {
        $tax_query[] = [
            'taxonomy' => 'wordset',
            'field' => 'term_id',
            'terms' => [$wordset_id],
        ];
        $tax_query['relation'] = 'AND';
    }

    $prompt_card_ids = get_posts([
        'post_type' => defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') ? LL_TOOLS_PROMPT_CARD_POST_TYPE : 'll_prompt_card',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'suppress_filters' => true,
        'tax_query' => $tax_query,
        'no_found_rows' => true,
    ]);
    $prompt_card_ids = array_values(array_filter(array_map('intval', (array) $prompt_card_ids), static function (int $card_id): bool {
        return $card_id > 0;
    }));
    if (empty($prompt_card_ids)) {
        return $summary;
    }

    $card_categories = function_exists('ll_tools_get_object_term_ids_map')
        ? ll_tools_get_object_term_ids_map($prompt_card_ids, 'word-category')
        : [];

    foreach ($prompt_card_ids as $prompt_card_id) {
        $row = isset($progress[$prompt_card_id]) && is_array($progress[$prompt_card_id]) ? $progress[$prompt_card_id] : [];
        $status = ll_tools_user_prompt_card_progress_status($row);
        $card_category_ids = isset($card_categories[$prompt_card_id]) && is_array($card_categories[$prompt_card_id])
            ? array_values(array_filter(array_map('intval', $card_categories[$prompt_card_id]), static function (int $category_id): bool {
                return $category_id > 0;
            }))
            : [];

        foreach ($card_category_ids as $category_id) {
            if (!isset($summary[$category_id])) {
                continue;
            }

            $summary[$category_id]['total']++;
            if ($status === 'mastered') {
                $summary[$category_id]['mastered']++;
            } elseif ($status === 'studied') {
                $summary[$category_id]['studied']++;
            } else {
                $summary[$category_id]['new']++;
            }

            $last_seen_at = isset($row['last_seen_at']) ? (string) $row['last_seen_at'] : '';
            if ($last_seen_at !== '' && strcmp($last_seen_at, (string) ($summary[$category_id]['last_seen_at'] ?? '')) > 0) {
                $summary[$category_id]['last_seen_at'] = $last_seen_at;
            }
        }
    }

    return $summary;
}

function ll_tools_progress_due_intervals_days(): array {
    return [
        0 => 0,
        1 => 1,
        2 => 2,
        3 => 4,
        4 => 7,
        5 => 14,
        6 => 30,
    ];
}

function ll_tools_progress_due_at_for_stage(int $stage, int $base_ts): string {
    $intervals = ll_tools_progress_due_intervals_days();
    $clamped_stage = max(0, min(6, $stage));
    $days = (int) ($intervals[$clamped_stage] ?? 0);
    if ($days <= 0) {
        return gmdate('Y-m-d H:i:s', $base_ts + 12 * HOUR_IN_SECONDS);
    }
    return gmdate('Y-m-d H:i:s', $base_ts + ($days * DAY_IN_SECONDS));
}

/**
 * Apply stronger self-check-specific outcome weighting when payload provides a bucket.
 * Returns true when a self-check bucket was recognized and applied.
 */
function ll_tools_apply_self_check_outcome_signal(array &$data, array $event, int $base_ts): bool {
    $mode = ll_tools_normalize_progress_mode((string) ($event['mode'] ?? 'practice'));
    if ($mode !== 'self-check') {
        return false;
    }
    $payload = isset($event['payload']) && is_array($event['payload']) ? $event['payload'] : [];
    $bucket = isset($payload['self_check_bucket']) ? strtolower(trim((string) $payload['self_check_bucket'])) : '';
    if (!in_array($bucket, ['idk', 'wrong', 'close', 'right'], true)) {
        return false;
    }

    $stage = max(0, min(6, (int) ($data['stage'] ?? 0)));

    if ($bucket === 'idk') {
        $data['incorrect'] = max(0, (int) $data['incorrect']) + 2;
        $data['lapse_count'] = max(0, (int) $data['lapse_count']) + 2;
        $data['stage'] = 0;
        $data['due_at'] = gmdate('Y-m-d H:i:s', $base_ts + (4 * HOUR_IN_SECONDS));
        return true;
    }

    if ($bucket === 'wrong') {
        $data['incorrect'] = max(0, (int) $data['incorrect']) + 1;
        $data['lapse_count'] = max(0, (int) $data['lapse_count']) + 1;
        $data['stage'] = max(0, $stage - 1);
        $data['due_at'] = gmdate('Y-m-d H:i:s', $base_ts + (8 * HOUR_IN_SECONDS));
        return true;
    }

    if ($bucket === 'close') {
        $data['correct_after_retry'] = max(0, (int) $data['correct_after_retry']) + 1;
        $data['stage'] = max(1, $stage);
        $data['due_at'] = ll_tools_progress_due_at_for_stage((int) $data['stage'], $base_ts);
        return true;
    }

    $data['correct_clean'] = max(0, (int) $data['correct_clean']) + 1;
    $data['stage'] = max(0, min(6, max($stage + 2, 3)));
    $data['due_at'] = ll_tools_progress_due_at_for_stage((int) $data['stage'], $base_ts);
    return true;
}

function ll_tools_apply_speaking_game_outcome_signal(array &$data, array $event, int $base_ts): bool {
    $mode = ll_tools_normalize_progress_mode((string) ($event['mode'] ?? 'practice'));
    if ($mode !== 'practice') {
        return false;
    }

    $payload = isset($event['payload']) && is_array($event['payload']) ? $event['payload'] : [];
    if (sanitize_key((string) ($payload['game_slug'] ?? '')) !== 'speaking-practice') {
        return false;
    }

    $bucket = strtolower(trim((string) ($payload['speaking_game_bucket'] ?? '')));
    if (!in_array($bucket, ['right', 'close', 'wrong'], true)) {
        return false;
    }

    $stage = max(0, min(6, (int) ($data['stage'] ?? 0)));

    if ($bucket === 'wrong') {
        $data['incorrect'] = max(0, (int) $data['incorrect']) + 1;
        $data['due_at'] = gmdate('Y-m-d H:i:s', $base_ts + (8 * HOUR_IN_SECONDS));
        return true;
    }

    if ($bucket === 'close') {
        $data['correct_after_retry'] = max(0, (int) $data['correct_after_retry']) + 1;
        $data['stage'] = max(1, min(6, max($stage, 1)));
        $data['due_at'] = ll_tools_progress_due_at_for_stage((int) $data['stage'], $base_ts);
        return true;
    }

    $data['correct_clean'] = max(0, (int) $data['correct_clean']) + 1;
    $data['stage'] = max(0, min(6, max($stage + 2, 3)));
    $data['due_at'] = ll_tools_progress_due_at_for_stage((int) $data['stage'], $base_ts);
    return true;
}

function ll_tools_resolve_wordset_id_for_word(int $word_id): int {
    if ($word_id <= 0) {
        return 0;
    }
    ll_tools_user_progress_prepare_source_read();
    $terms = wp_get_post_terms($word_id, 'wordset', ['fields' => 'ids']);
    if (ll_tools_user_progress_capture_source_error('word_wordsets', $terms) instanceof WP_Error || empty($terms)) {
        return 0;
    }
    return max(0, (int) $terms[0]);
}

function ll_tools_resolve_category_id_for_word(int $word_id): int {
    if ($word_id <= 0) {
        return 0;
    }
    ll_tools_user_progress_prepare_source_read();
    $terms = wp_get_post_terms($word_id, 'word-category', ['fields' => 'ids']);
    if (ll_tools_user_progress_capture_source_error('word_categories', $terms) instanceof WP_Error || empty($terms)) {
        return 0;
    }
    return max(0, (int) $terms[0]);
}

function ll_tools_resolve_category_id_from_event(array $event): int {
    $wordset_id = max(0, (int) ($event['wordset_id'] ?? 0));
    if ($wordset_id <= 0 && !empty($event['word_id'])) {
        $wordset_id = ll_tools_resolve_wordset_id_for_word((int) $event['word_id']);
        if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
            return 0;
        }
    }

    $resolve_effective_category_id = static function (int $category_id) use ($wordset_id): int {
        if ($category_id <= 0) {
            return 0;
        }
        if ($wordset_id > 0) {
            $effective_category_id = ll_tools_user_progress_resolve_effective_category_id($category_id, $wordset_id, true);
            if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
                return 0;
            }
            if ($effective_category_id > 0) {
                return $effective_category_id;
            }
        }
        return $category_id;
    };

    if (!empty($event['category_id'])) {
        return $resolve_effective_category_id((int) $event['category_id']);
    }
    $name = isset($event['category_name']) ? trim((string) $event['category_name']) : '';
    if (($event['event_type'] ?? '') === 'listening_activity' && $wordset_id > 0 && ll_tools_is_wordset_isolation_enabled()) {
        // Older Listen journals carry only a display name. A global lookup can try to copy
        // another course's lesson. The one-per-launch credit needs no category if uncertain.
        if ($name === '') {
            return 0;
        }
        ll_tools_user_progress_prepare_source_read();
        $ids = get_terms([
            'taxonomy' => 'word-category',
            'hide_empty' => false,
            'name' => $name,
            'meta_key' => LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY,
            'meta_value' => $wordset_id,
            'fields' => 'ids',
            'number' => 2,
        ]);
        if (ll_tools_user_progress_capture_source_error('listening_activity_category', $ids) instanceof WP_Error
            || count($ids) !== 1) {
            return 0;
        }
        return ll_tools_user_progress_resolve_effective_category_id((int) $ids[0], $wordset_id, false);
    }
    if ($name !== '') {
        ll_tools_user_progress_prepare_source_read();
        $term = get_term_by('slug', sanitize_title($name), 'word-category');
        if (ll_tools_user_progress_capture_source_error('event_category_slug', $term) instanceof WP_Error) {
            return 0;
        }
        if (!$term) {
            ll_tools_user_progress_prepare_source_read();
            $term = get_term_by('name', $name, 'word-category');
            if (ll_tools_user_progress_capture_source_error('event_category_name', $term) instanceof WP_Error) {
                return 0;
            }
        }
        if ($term && !is_wp_error($term)) {
            return $resolve_effective_category_id((int) $term->term_id);
        }
    }
    if (!empty($event['word_id'])) {
        $category_id = ll_tools_resolve_category_id_for_word((int) $event['word_id']);
        if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
            return 0;
        }
        return $resolve_effective_category_id($category_id);
    }
    return 0;
}

function ll_tools_user_progress_event_payload_byte_limit(): int {
    $limit = (int) apply_filters('ll_tools_user_progress_event_payload_byte_limit', 64 * 1024);
    return max(1024, min(256 * 1024, $limit));
}

function ll_tools_user_progress_event_payload_node_limit(): int {
    $default = max(512, ll_tools_user_progress_session_category_limit() + 128);
    $limit = (int) apply_filters('ll_tools_user_progress_event_payload_node_limit', $default);
    return max(32, min(2000, $limit));
}

/**
 * Bound both the parsed payload structure and the exact JSON stored in the
 * event log. The second check accounts for JSON escape expansion and must be
 * repeated after server-side normalization/enrichment.
 */
function ll_tools_user_progress_event_payload_fits_budget(array $payload): bool {
    $byte_limit = ll_tools_user_progress_event_payload_byte_limit();
    if (!ll_tools_user_study_request_value_fits_budget(
        $payload,
        $byte_limit,
        ll_tools_user_progress_event_payload_node_limit()
    )) {
        return false;
    }

    $encoded = wp_json_encode($payload);
    return is_string($encoded) && strlen($encoded) <= $byte_limit;
}

/**
 * Rebuild one event payload from the first-party contract for its event type.
 *
 * Unknown and cross-event fields are intentionally ignored instead of making
 * the complete event invalid. This keeps stale offline journals drainable while
 * preventing arbitrary client data from entering the progress ledger.
 */
function ll_tools_build_progress_event_payload(string $event_type, string $mode, array $raw_payload): array {
    $event_type = strtolower(trim($event_type));
    $mode = ll_tools_normalize_progress_mode($mode);
    $payload = [];

    $parse_integer = static function ($value): ?int {
        if (is_int($value)) {
            return $value;
        }
        if (
            is_float($value)
            && is_finite($value)
            && floor($value) === $value
            && $value >= PHP_INT_MIN
            && $value <= PHP_INT_MAX
        ) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/^-?(?:0|[1-9][0-9]*)$/D', trim($value))) {
            $parsed = filter_var(trim($value), FILTER_VALIDATE_INT);
            return $parsed === false ? null : (int) $parsed;
        }
        return null;
    };
    $bounded_integer = static function ($value, int $minimum, int $maximum) use ($parse_integer): ?int {
        $parsed = $parse_integer($value);
        if ($parsed === null) {
            return null;
        }
        return max($minimum, min($maximum, $parsed));
    };
    $bounded_number = static function ($value, float $minimum, float $maximum): ?float {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric(trim($value)))) {
            return null;
        }
        $parsed = (float) $value;
        if (!is_finite($parsed)) {
            return null;
        }
        return max($minimum, min($maximum, $parsed));
    };
    $bounded_text = static function ($value, int $maximum_length = 191): ?string {
        if (!is_scalar($value) || is_bool($value)) {
            return null;
        }
        $text = sanitize_text_field((string) $value);
        return function_exists('mb_substr')
            ? mb_substr($text, 0, max(1, $maximum_length), 'UTF-8')
            : substr($text, 0, max(1, $maximum_length));
    };
    $bounded_key = static function ($value, int $maximum_length = 64): ?string {
        if (!is_scalar($value) || is_bool($value)) {
            return null;
        }
        return substr(sanitize_key((string) $value), 0, max(1, $maximum_length));
    };
    $canonical_boolean = static function ($value): ?bool {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            if ((float) $value === 1.0) {
                return true;
            }
            if ((float) $value === 0.0) {
                return false;
            }
            return null;
        }
        if (!is_string($value)) {
            return null;
        }
        $normalized = strtolower(trim($value));
        if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return null;
    };
    $copy_key = static function (string $key, int $maximum_length = 64) use (&$payload, $raw_payload, $bounded_key): void {
        if (!array_key_exists($key, $raw_payload)) {
            return;
        }
        $value = $bounded_key($raw_payload[$key], $maximum_length);
        if ($value !== null) {
            $payload[$key] = $value;
        }
    };
    $copy_text = static function (string $key, int $maximum_length = 191) use (&$payload, $raw_payload, $bounded_text): void {
        if (!array_key_exists($key, $raw_payload)) {
            return;
        }
        $value = $bounded_text($raw_payload[$key], $maximum_length);
        if ($value !== null) {
            $payload[$key] = $value;
        }
    };
    $copy_boolean = static function (string $key) use (&$payload, $raw_payload, $canonical_boolean): void {
        if (!array_key_exists($key, $raw_payload)) {
            return;
        }
        $value = $canonical_boolean($raw_payload[$key]);
        if ($value !== null) {
            $payload[$key] = $value;
        }
    };
    $copy_integer = static function (
        string $key,
        int $minimum = 0,
        int $maximum = 1000000
    ) use (&$payload, $raw_payload, $bounded_integer): void {
        if (!array_key_exists($key, $raw_payload)) {
            return;
        }
        $value = $bounded_integer($raw_payload[$key], $minimum, $maximum);
        if ($value !== null) {
            $payload[$key] = $value;
        }
    };

    if ($mode === 'practice' && in_array($event_type, ['mode_session_complete', 'word_outcome'], true)) {
        $copy_text('level_rotation_turn', 128);
    }
    if ($event_type === 'category_study') {
        $units = $bounded_integer(
            $raw_payload['units'] ?? 1,
            1,
            ll_tools_user_progress_category_study_units_limit()
        );
        $payload['units'] = $units ?? 1;
        return $payload;
    }

    if ($event_type === 'mode_session_complete') {
        $category_ids = [];
        $category_limit = ll_tools_user_progress_session_category_limit();
        $category_scan_limit = max(32, min(4000, $category_limit * 4));
        $raw_category_ids = isset($raw_payload['category_ids']) && is_array($raw_payload['category_ids'])
            ? array_slice($raw_payload['category_ids'], 0, $category_scan_limit)
            : [];
        foreach ($raw_category_ids as $raw_category_id) {
            $category_id = $parse_integer($raw_category_id);
            if ($category_id !== null && $category_id > 0) {
                $category_ids[$category_id] = $category_id;
                if (count($category_ids) >= $category_limit) {
                    break;
                }
            }
        }
        $payload['category_ids'] = array_values($category_ids);

        $raw_result = isset($raw_payload['result']) && is_array($raw_payload['result'])
            ? $raw_payload['result']
            : [];
        if ($mode === 'practice' && $raw_result !== []) {
            $schema = $parse_integer($raw_result['schema'] ?? null);
            $score_given = $parse_integer($raw_result['score_given'] ?? null);
            $score_maximum = $parse_integer($raw_result['score_maximum'] ?? null);
            $kind = isset($raw_result['kind']) && is_scalar($raw_result['kind'])
                ? (string) $raw_result['kind']
                : '';
            $score_basis = isset($raw_result['score_basis']) && is_scalar($raw_result['score_basis'])
                ? (string) $raw_result['score_basis']
                : '';
            $score_limit = ll_tools_user_progress_practice_result_score_limit();
            if (
                $schema === 1
                && $kind === 'practice_first_try'
                && $score_basis === 'first_try_distinct_words'
                && $score_given !== null
                && $score_maximum !== null
                && $score_given >= 0
                && $score_maximum > 0
                && $score_given <= $score_maximum
                && $score_maximum <= $score_limit
            ) {
                $payload['result'] = [
                    'schema' => 1,
                    'kind' => 'practice_first_try',
                    'score_given' => $score_given,
                    'score_maximum' => $score_maximum,
                    'score_basis' => 'first_try_distinct_words',
                ];
            }
        }
        return $payload;
    }

    if ($event_type === 'stt_api_call') {
        $copy_key('source');
        $copy_key('provider');
        $copy_key('target_field');
        return $payload;
    }

    if (!in_array($event_type, ['word_exposure', 'word_outcome'], true)) {
        return [];
    }

    $raw_prompt_card_id = $raw_payload['prompt_card_id'] ?? ($raw_payload['promptCardId'] ?? null);
    $prompt_card_id = $parse_integer($raw_prompt_card_id);
    if ($prompt_card_id !== null && $prompt_card_id > 0) {
        $payload['prompt_card_id'] = $prompt_card_id;
    }

    if (array_key_exists('recording_type', $raw_payload) && is_scalar($raw_payload['recording_type'])) {
        $recording_type = ll_tools_normalize_practice_recording_type_slug($raw_payload['recording_type']);
        if ($recording_type !== '') {
            $payload['recording_type'] = substr($recording_type, 0, 64);
        }
    }
    if (isset($raw_payload['available_recording_types']) && is_array($raw_payload['available_recording_types'])) {
        $recording_types = [];
        foreach (array_slice($raw_payload['available_recording_types'], 0, 32) as $raw_recording_type) {
            if (!is_scalar($raw_recording_type)) {
                continue;
            }
            $recording_type = substr(ll_tools_normalize_practice_recording_type_slug($raw_recording_type), 0, 64);
            if ($recording_type !== '') {
                $recording_types[] = $recording_type;
            }
        }
        $payload['available_recording_types'] = ll_tools_sort_practice_recording_types($recording_types);
    }

    foreach (['game_slug', 'event_source', 'speaking_target_field', 'sequence_direction', 'prompt_type'] as $key) {
        $copy_key($key);
    }
    foreach (['sequence_length', 'tile_count'] as $key) {
        $copy_integer($key);
    }

    if ($event_type === 'word_exposure') {
        return $payload;
    }

    if (array_key_exists('audio_progress_ratio', $raw_payload)) {
        $ratio = $bounded_number($raw_payload['audio_progress_ratio'], 0.0, 1.0);
        if ($ratio !== null) {
            $payload['audio_progress_ratio'] = $ratio;
        }
    }
    foreach (['answered_before_audio_end', 'gender_dont_know', 'wrong_hit', 'timeout', 'needed_retry'] as $key) {
        $copy_boolean($key);
    }
    foreach (['gender_answer_timing', 'self_check_confidence', 'self_check_result', 'self_check_bucket'] as $key) {
        $copy_key($key);
    }
    $copy_text('self_check_group_key');
    $copy_key('forced_prompt');
    $copy_key('stack_end_reason');
    $copy_text('sequence_category_name');
    $copy_key('speaking_game_bucket');
    $copy_key('stt_provider');
    foreach (['self_check_group_size', 'sequence_category_id', 'sequence_attempts', 'moves'] as $key) {
        $copy_integer($key);
    }
    if (array_key_exists('speaking_score', $raw_payload)) {
        $speaking_score = $bounded_number($raw_payload['speaking_score'], 0.0, 100.0);
        if ($speaking_score !== null) {
            $payload['speaking_score'] = $speaking_score;
        }
    }

    $raw_gender = isset($raw_payload['gender']) && is_array($raw_payload['gender'])
        ? $raw_payload['gender']
        : [];
    $gender_keys = [
        'level' => true,
        'confidence' => true,
        'intro_seen' => true,
        'quick_correct_streak' => true,
        'level1_passes' => true,
        'level1_failures' => true,
        'level2_correct' => true,
        'level2_wrong' => true,
        'level3_correct' => true,
        'level3_wrong' => true,
        'dont_know_count' => true,
        'seen_total' => true,
        'category_name' => true,
        'last_seen_at' => true,
        'updated_at' => true,
        'updated_at_ms' => true,
    ];
    $recognized_gender = [];
    foreach (array_keys($gender_keys) as $gender_key) {
        if (array_key_exists($gender_key, $raw_gender)) {
            $recognized_gender[$gender_key] = $raw_gender[$gender_key];
        }
    }
    $gender_input = [];
    if ($recognized_gender !== []) {
        $level = $bounded_integer($recognized_gender['level'] ?? null, 1, 3);
        if ($level !== null) {
            $gender_input['level'] = $level;
        }
        $confidence = $bounded_integer($recognized_gender['confidence'] ?? null, -8, 12);
        if ($confidence !== null) {
            $gender_input['confidence'] = $confidence;
        }
        if (array_key_exists('intro_seen', $recognized_gender)) {
            $intro_seen = $canonical_boolean($recognized_gender['intro_seen']);
            if ($intro_seen !== null) {
                $gender_input['intro_seen'] = $intro_seen;
            }
        }
        foreach ([
            'quick_correct_streak',
            'level1_passes',
            'level1_failures',
            'level2_correct',
            'level2_wrong',
            'level3_correct',
            'level3_wrong',
            'dont_know_count',
            'seen_total',
        ] as $counter_key) {
            $counter = $bounded_integer($recognized_gender[$counter_key] ?? null, 0, 1000000);
            if ($counter !== null) {
                $gender_input[$counter_key] = $counter;
            }
        }

        $category_name = $bounded_text($recognized_gender['category_name'] ?? null, 191);
        if ($category_name !== null) {
            $gender_input['category_name'] = $category_name;
        }
        $last_seen_at = $bounded_text($recognized_gender['last_seen_at'] ?? null, 32);
        if ($last_seen_at !== null) {
            $gender_input['last_seen_at'] = $last_seen_at;
        }
        $raw_updated_at = $recognized_gender['updated_at'] ?? ($recognized_gender['updated_at_ms'] ?? null);
        if (is_scalar($raw_updated_at) && !is_bool($raw_updated_at)) {
            $updated_at = ll_tools_user_progress_datetime_to_millis($raw_updated_at);
            if ($updated_at > 0) {
                $gender_input['updated_at'] = min(4102444800000, $updated_at);
            }
        }
    }
    if ($gender_input !== []) {
        // Preserve only the fields that were actually supplied and validated.
        // Older first-party journals contain partial snapshots; the apply path
        // merges these into the complete stored state instead of defaulting and
        // overwriting absent counters.
        $payload['gender'] = $gender_input;
    }

    return $payload;
}

function ll_tools_user_progress_accepts_client_event(string $type, string $mode): bool {
    if ($type === 'listening_activity') {
        return $mode === 'listening';
    }
    return in_array($type, ['word_outcome', 'word_exposure', 'category_study', 'mode_session_complete'], true);
}

function ll_tools_sanitize_progress_event(array $raw): ?array {
    $type = isset($raw['event_type']) ? (string) $raw['event_type'] : (string) ($raw['type'] ?? '');
    $type = strtolower(trim($type));
    $mode = ll_tools_normalize_progress_mode((string) ($raw['mode'] ?? 'practice'));
    if (!ll_tools_user_progress_accepts_client_event($type, $mode)) {
        return null;
    }

    $uuid = isset($raw['event_uuid']) ? (string) $raw['event_uuid'] : (string) ($raw['uuid'] ?? '');
    $uuid = sanitize_text_field(substr($uuid, 0, 64));
    if ($uuid === '') {
        // Client progress is an idempotent journal. Generating an identifier at
        // ingestion makes a retry of the same legacy event look new and can
        // apply it twice after a retryable failure. Current first-party clients
        // always persist an identifier before enqueueing; fail closed for
        // legacy/malformed callers that omitted it.
        return null;
    }

    $word_id = isset($raw['word_id']) ? (int) $raw['word_id'] : 0;
    $category_id = isset($raw['category_id']) ? (int) $raw['category_id'] : 0;
    $wordset_id = isset($raw['wordset_id']) ? (int) $raw['wordset_id'] : 0;

    $is_correct = null;
    if (array_key_exists('is_correct', $raw)) {
        $is_correct = filter_var($raw['is_correct'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
    $had_wrong_before = filter_var(($raw['had_wrong_before'] ?? false), FILTER_VALIDATE_BOOLEAN);

    $raw_payload = isset($raw['payload']) && is_array($raw['payload']) ? $raw['payload'] : [];
    if (!ll_tools_user_progress_event_payload_fits_budget($raw_payload)) {
        return null;
    }
    $payload = ll_tools_build_progress_event_payload($type, $mode, $raw_payload);
    $category_name = '';
    if (isset($raw['category_name']) && is_scalar($raw['category_name'])) {
        $category_name = sanitize_text_field((string) $raw['category_name']);
        $category_name = function_exists('mb_substr')
            ? mb_substr($category_name, 0, 191, 'UTF-8')
            : substr($category_name, 0, 191);
    }
    $device_id = isset($raw['device_id']) && is_scalar($raw['device_id'])
        ? strtolower(trim((string) $raw['device_id']))
        : '';
    $device_id = substr(preg_replace('/[^a-z0-9._:-]/', '', $device_id), 0, 80);
    $profile_id = isset($raw['profile_id']) && is_scalar($raw['profile_id'])
        ? strtolower(trim((string) $raw['profile_id']))
        : '';
    $profile_id = substr(preg_replace('/[^a-z0-9._:-]/', '', $profile_id), 0, 80);
    $client_created_at = '';
    if (!empty($raw['client_created_at']) && is_scalar($raw['client_created_at'])) {
        $timestamp = strtotime((string) $raw['client_created_at']);
        if ($timestamp && $timestamp > 946684800 && $timestamp < (time() + DAY_IN_SECONDS)) {
            $client_created_at = gmdate('Y-m-d H:i:s', $timestamp);
        }
    }

    $store_client_identity = function_exists('ll_tools_user_progress_event_identity_storage_enabled')
        ? ll_tools_user_progress_event_identity_storage_enabled()
        : false;

    if ($store_client_identity && $device_id !== '') {
        $payload['device_id'] = $device_id;
    }
    if ($store_client_identity && $profile_id !== '') {
        $payload['profile_id'] = $profile_id;
    }

    if (!$store_client_identity) {
        $device_id = '';
        $profile_id = '';
    }

    $prompt_card_id = isset($payload['prompt_card_id']) ? max(0, (int) $payload['prompt_card_id']) : 0;

    if ($wordset_id <= 0 && $word_id > 0) {
        $wordset_id = ll_tools_resolve_wordset_id_for_word($word_id);
    }
    if ($wordset_id <= 0 && $prompt_card_id > 0) {
        ll_tools_user_progress_prepare_source_read();
        $prompt_card_wordsets = wp_get_post_terms($prompt_card_id, 'wordset', ['fields' => 'ids']);
        ll_tools_user_progress_capture_source_error('prompt_card_wordsets', $prompt_card_wordsets);
        if (!is_wp_error($prompt_card_wordsets) && !empty($prompt_card_wordsets)) {
            $wordset_id = max(0, (int) $prompt_card_wordsets[0]);
        }
    }
    if ($wordset_id > 0 && $category_id > 0 && !(ll_tools_user_progress_get_source_error() instanceof WP_Error)) {
        $effective_category_id = ll_tools_user_progress_resolve_effective_category_id($category_id, $wordset_id, true);
        if ($effective_category_id > 0) {
            $category_id = $effective_category_id;
        }
    }
    if (
        $wordset_id > 0
        && !empty($payload['category_ids'])
        && is_array($payload['category_ids'])
        && !(ll_tools_user_progress_get_source_error() instanceof WP_Error)
        && function_exists('ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete')
    ) {
        ll_tools_user_progress_prepare_source_read();
        $repaired_payload_category_ids = ll_tools_wordset_isolation_remap_category_id_list_for_wordset_complete(
            (array) $payload['category_ids'],
            $wordset_id,
            true
        );
        $payload_source_error = ll_tools_user_progress_capture_source_error(
            'event_payload_categories',
            $repaired_payload_category_ids
        );
        if ($repaired_payload_category_ids === null && !($payload_source_error instanceof WP_Error)) {
            ll_tools_user_progress_mark_source_error(
                'event_payload_categories',
                'The event category relationship list could not be verified.'
            );
        }
        if (is_array($repaired_payload_category_ids)) {
            $payload['category_ids'] = array_slice(
                array_values(array_unique(array_filter(
                    array_map('intval', $repaired_payload_category_ids),
                    static function (int $payload_category_id): bool {
                        return $payload_category_id > 0;
                    }
                ))),
                0,
                ll_tools_user_progress_session_category_limit()
            );
        }
    }

    if (($type === 'word_outcome' || $type === 'word_exposure') && $word_id <= 0 && $prompt_card_id <= 0) {
        return null;
    }

    if (!ll_tools_user_progress_event_payload_fits_budget($payload)) {
        return null;
    }

    return [
        'event_uuid'       => $uuid,
        'event_type'       => $type,
        'mode'             => $mode,
        'word_id'          => max(0, $word_id),
        'category_id'      => max(0, $category_id),
        'wordset_id'       => max(0, $wordset_id),
        'is_correct'       => $is_correct,
        'had_wrong_before' => !empty($had_wrong_before),
        'payload'          => $payload,
        'category_name'    => $category_name,
        'device_id'        => $device_id,
        'profile_id'       => $profile_id,
        'client_created_at' => $client_created_at,
    ];
}

function ll_tools_is_soft_space_shooter_incorrect_event(array $event): bool {
    if (($event['is_correct'] ?? null) !== false) {
        return false;
    }

    $mode = ll_tools_normalize_progress_mode((string) ($event['mode'] ?? 'practice'));
    if ($mode !== 'practice') {
        return false;
    }

    $payload = isset($event['payload']) && is_array($event['payload']) ? $event['payload'] : [];
    return strtolower(trim((string) ($payload['event_source'] ?? ''))) === 'space_shooter';
}

function ll_tools_user_progress_get_practice_audio_timing(array $payload): array {
    $ratio = null;
    if (isset($payload['audio_progress_ratio']) && is_numeric($payload['audio_progress_ratio'])) {
        $ratio = (float) $payload['audio_progress_ratio'];
        if (!is_finite($ratio)) {
            $ratio = null;
        }
    }

    if ($ratio !== null) {
        $ratio = max(0.0, min(1.0, $ratio));
    }

    $answered_before_end = filter_var(
        $payload['answered_before_audio_end'] ?? false,
        FILTER_VALIDATE_BOOLEAN
    );

    if ($ratio === null && !$answered_before_end) {
        return [
            'ratio' => null,
            'early' => false,
            'very_fast' => false,
        ];
    }

    return [
        'ratio' => $ratio,
        'early' => $answered_before_end || ($ratio !== null && $ratio < 0.98),
        'very_fast' => $ratio !== null && $ratio <= 0.45,
    ];
}

function ll_tools_apply_word_progress_event(int $user_id, array $event, string $now_mysql): bool {
    global $wpdb;
    $tables = ll_tools_user_progress_table_names();
    $table = $tables['words'];

    $word_id = (int) ($event['word_id'] ?? 0);
    if ($word_id <= 0) {
        return false;
    }

    $wpdb->last_error = '';
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$table} WHERE user_id = %d AND word_id = %d FOR UPDATE", $user_id, $word_id),
        ARRAY_A
    );
    if ((string) $wpdb->last_error !== '') {
        return false;
    }

    $base_ts = time();
    $mode = ll_tools_normalize_progress_mode((string) ($event['mode'] ?? 'practice'));
    $category_id = max(0, (int) ($event['category_id'] ?? 0));
    $wordset_id = max(0, (int) ($event['wordset_id'] ?? 0));

    if ($category_id <= 0) {
        $category_id = ll_tools_resolve_category_id_for_word($word_id);
        if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
            return false;
        }
    }
    if ($wordset_id <= 0) {
        $wordset_id = ll_tools_resolve_wordset_id_for_word($word_id);
        if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
            return false;
        }
    }
    if ($wordset_id > 0 && $category_id > 0) {
        $effective_category_id = ll_tools_user_progress_resolve_effective_category_id($category_id, $wordset_id, true);
        if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
            return false;
        }
        if ($effective_category_id > 0) {
            $category_id = $effective_category_id;
        }
    }

    $data = [
        'user_id'              => $user_id,
        'word_id'              => $word_id,
        'category_id'          => $category_id,
        'wordset_id'           => $wordset_id,
        'first_seen_at'        => $now_mysql,
        'last_seen_at'         => $now_mysql,
        'last_mode'            => $mode,
        'total_coverage'       => 0,
        'coverage_learning'    => 0,
        'coverage_practice'    => 0,
        'coverage_listening'   => 0,
        'coverage_gender'      => 0,
        'coverage_self_check'  => 0,
        'gender_level'         => 0,
        'gender_seen_total'    => 0,
        'gender_last_seen_at'  => null,
        'gender_state_json'    => '',
        'practice_required_recording_types' => '',
        'practice_correct_recording_types' => '',
        'correct_clean'        => 0,
        'correct_after_retry'  => 0,
        'current_correct_streak' => 0,
        'mastery_unlocked'     => 0,
        'incorrect'            => 0,
        'lapse_count'          => 0,
        'stage'                => 0,
        'due_at'               => null,
        'updated_at'           => $now_mysql,
    ];

    if (is_array($row)) {
        foreach ($data as $key => $default_val) {
            if (!array_key_exists($key, $row)) {
                continue;
            }
            if (is_numeric($default_val)) {
                $data[$key] = (int) $row[$key];
            } elseif ($key === 'due_at' || $key === 'gender_last_seen_at') {
                $data[$key] = !empty($row[$key]) ? (string) $row[$key] : null;
            } else {
                $data[$key] = (string) $row[$key];
            }
        }
    }

    $data['last_seen_at'] = $now_mysql;
    $data['updated_at'] = $now_mysql;
    $data['last_mode'] = $mode;
    if ($category_id > 0) {
        $data['category_id'] = $category_id;
    }
    if ($wordset_id > 0) {
        $data['wordset_id'] = $wordset_id;
    }

    $event_type = (string) ($event['event_type'] ?? 'word_exposure');

    if ($event_type === 'word_exposure') {
        $data['total_coverage'] = max(0, (int) $data['total_coverage']) + 1;
        $mode_column = ll_tools_progress_mode_column($mode);
        $data[$mode_column] = max(0, (int) $data[$mode_column]) + 1;
    }

    if ($event_type === 'word_outcome') {
        // Preserve mastery shown for older rows before an outcome changes their stage.
        if (!$data['mastery_unlocked']) {
            $data['mastery_unlocked'] = (int) ll_tools_user_progress_word_mastery_for_save($data, $mastery_complete);
            if (!$mastery_complete) {
                return false;
            }
        }
        $payload = isset($event['payload']) && is_array($event['payload']) ? $event['payload'] : [];
        $practice_timing = ($mode === 'practice')
            ? ll_tools_user_progress_get_practice_audio_timing($payload)
            : ['ratio' => null, 'early' => false, 'very_fast' => false];
        if ($mode === 'gender' && !empty($payload['gender']) && is_array($payload['gender'])) {
            $gender_fallback = ll_tools_get_progress_row_gender_progress($data);
            $gender_fallback['level'] = ll_tools_user_progress_normalize_gender_level(
                $data['gender_level'] ?? ($gender_fallback['level'] ?? 1)
            );
            $gender_fallback['seen_total'] = max(
                0,
                (int) ($data['gender_seen_total'] ?? ($gender_fallback['seen_total'] ?? 0))
            );
            if (empty($gender_fallback['category_name'])) {
                $gender_fallback['category_name'] = sanitize_text_field((string) ($event['category_name'] ?? ''));
            }
            if (empty($gender_fallback['last_seen_at'])) {
                $gender_fallback['last_seen_at'] = $now_mysql;
            }
            if (empty($gender_fallback['updated_at'])) {
                $gender_fallback['updated_at'] = ll_tools_user_progress_datetime_to_millis($now_mysql);
            }
            $gender_state = ll_tools_user_progress_normalize_gender_state($payload['gender'], $gender_fallback);
            $gender_state['last_seen_at'] = $now_mysql;
            if ($gender_state['category_name'] === '' && !empty($event['category_name'])) {
                $gender_state['category_name'] = sanitize_text_field((string) $event['category_name']);
            }
            if ($gender_state['updated_at'] <= 0) {
                $gender_state['updated_at'] = ll_tools_user_progress_datetime_to_millis($now_mysql);
            }

            $data['gender_level'] = ll_tools_user_progress_normalize_gender_level($gender_state['level'] ?? 1);
            $data['gender_seen_total'] = max(0, (int) ($gender_state['seen_total'] ?? 0));
            $data['gender_last_seen_at'] = $now_mysql;
            $data['gender_state_json'] = ll_tools_encode_gender_progress_state($gender_state);
        }
        if ($mode === 'practice') {
            $required_types = ll_tools_decode_practice_recording_types($payload['available_recording_types'] ?? []);
            if (empty($required_types)) {
                $required_types = ll_tools_get_progress_row_practice_required_recording_types($data);
            }

            $recording_type = ll_tools_normalize_practice_recording_type_slug($payload['recording_type'] ?? '');
            if ($recording_type !== '') {
                $required_types[] = $recording_type;
            }

            $required_types = ll_tools_sort_practice_recording_types($required_types);
            $correct_types = ll_tools_get_progress_row_practice_correct_recording_types($data);
            if (($event['is_correct'] ?? null) === true && $recording_type !== '') {
                $correct_types[] = $recording_type;
            }

            $correct_types = ll_tools_sort_practice_recording_types($correct_types);
            if (!empty($required_types)) {
                $correct_types = array_values(array_intersect($correct_types, $required_types));
            }

            $data['practice_required_recording_types'] = ll_tools_encode_practice_recording_types($required_types);
            $data['practice_correct_recording_types'] = ll_tools_encode_practice_recording_types($correct_types);
        }

        $handled_self_check = ll_tools_apply_self_check_outcome_signal($data, $event, $base_ts);
        $handled_speaking_game = !$handled_self_check
            ? ll_tools_apply_speaking_game_outcome_signal($data, $event, $base_ts)
            : false;
        if (!$handled_self_check && !$handled_speaking_game) {
            $is_correct = $event['is_correct'];
            $had_wrong_before = !empty($event['had_wrong_before']);
            if ($is_correct === true) {
                $stage_bonus = ($mode === 'practice' && !empty($practice_timing['very_fast'])) ? 1 : 0;
                if ($had_wrong_before) {
                    $data['correct_after_retry'] = max(0, (int) $data['correct_after_retry']) + 1;
                    $data['stage'] = max(1, min(6, (int) $data['stage'] + $stage_bonus));
                } else {
                    $data['correct_clean'] = max(0, (int) $data['correct_clean']) + 1;
                    $data['stage'] = max(0, min(6, (int) $data['stage'] + 1 + $stage_bonus));
                }
                $data['due_at'] = ll_tools_progress_due_at_for_stage((int) $data['stage'], $base_ts);
            } elseif ($is_correct === false) {
                $data['incorrect'] = max(0, (int) $data['incorrect']) + 1;
                if (!ll_tools_is_soft_space_shooter_incorrect_event($event)) {
                    $apply_lapse = true;
                    $apply_stage_drop = true;
                    if ($mode === 'practice') {
                        if (!empty($practice_timing['very_fast'])) {
                            $apply_lapse = false;
                            $apply_stage_drop = false;
                        } elseif (!empty($practice_timing['early'])) {
                            $apply_stage_drop = false;
                        }
                    }

                    if ($apply_lapse) {
                        $data['lapse_count'] = max(0, (int) $data['lapse_count']) + 1;
                    }
                    if ($apply_stage_drop) {
                        $data['stage'] = max(0, min(6, (int) $data['stage'] - 1));
                    }
                    $data['due_at'] = gmdate('Y-m-d H:i:s', $base_ts + (12 * HOUR_IN_SECONDS));
                }
            }
        }

        $is_correct = $event['is_correct'];
        if ($is_correct === true) {
            $streak_increment = 1;
            $retrying_learned_word = $data['mastery_unlocked'] && !empty($event['had_wrong_before']);
            if ($mode === 'practice' && !empty($practice_timing['early']) && !$retrying_learned_word) {
                $streak_increment++;
            }
            $data['current_correct_streak'] = max(0, (int) $data['current_correct_streak']) + $streak_increment;
        } elseif ($is_correct === false) {
            $data['current_correct_streak'] = 0;
        }

        if (!$data['mastery_unlocked']) {
            $data['mastery_unlocked'] = (int) ll_tools_user_progress_word_mastery_for_save($data, $mastery_complete);
            if (!$mastery_complete) {
                return false;
            }
        }
    }

    $formats = [
        '%d', // user_id
        '%d', // word_id
        '%d', // category_id
        '%d', // wordset_id
        '%s', // first_seen_at
        '%s', // last_seen_at
        '%s', // last_mode
        '%d', // total_coverage
        '%d', // coverage_learning
        '%d', // coverage_practice
        '%d', // coverage_listening
        '%d', // coverage_gender
        '%d', // coverage_self_check
        '%d', // gender_level
        '%d', // gender_seen_total
        '%s', // gender_last_seen_at
        '%s', // gender_state_json
        '%s', // practice_required_recording_types
        '%s', // practice_correct_recording_types
        '%d', // correct_clean
        '%d', // correct_after_retry
        '%d', // current_correct_streak
        '%d', // mastery_unlocked
        '%d', // incorrect
        '%d', // lapse_count
        '%d', // stage
        '%s', // due_at
        '%s', // updated_at
    ];

    $wpdb->last_error = '';
    if (is_array($row)) {
        $update_data = $data;
        unset($update_data['user_id'], $update_data['word_id']);
        $saved = $wpdb->update(
            $table,
            $update_data,
            ['user_id' => $user_id, 'word_id' => $word_id],
            array_slice($formats, 2),
            ['%d', '%d']
        );
    } else {
        $saved = $wpdb->insert($table, $data, $formats);
    }
    if ($saved === false || (string) $wpdb->last_error !== '') {
        return false;
    }

    if ($category_id > 0 && $event_type === 'word_exposure') {
        if (!ll_tools_record_category_exposure($user_id, $category_id, $mode, $wordset_id, 1)) {
            return false;
        }
    }

    return true;
}

/**
 * Begin an event-local transaction without committing a transaction owned by
 * the caller (the WordPress test framework is one such owner).
 *
 * @return array{type:string,name:string}|null
 */
function ll_tools_user_progress_begin_event_transaction(): ?array {
    static $sequence = 0;
    $sequence++;
    $entropy = substr(hash(
        'sha256',
        $sequence . '|' . microtime(true) . '|' . wp_rand()
    ), 0, 12);
    $savepoint_name = 'll_progress_event_' . $sequence . '_' . $entropy;
    return ll_tools_database_begin_scope($savepoint_name);
}

/**
 * Serialize all progress mutations for one user, including serialized meta.
 */
function ll_tools_user_progress_lock_user_for_event(int $user_id): bool {
    global $wpdb;

    if ($user_id <= 0) {
        return false;
    }

    $wpdb->last_error = '';
    $locked_user_id = $wpdb->get_var(
        $wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $user_id)
    );
    $locked = (int) $locked_user_id === $user_id && (string) $wpdb->last_error === '';
    if ($locked) {
        // This request may have populated user_meta before waiting on another
        // transaction's user-row lock. Force every derived read after the lock
        // to observe the newly committed database snapshot.
        ll_tools_user_progress_clear_user_cache($user_id);
    }

    return $locked;
}

/**
 * Publish an event-local transaction or release its caller-owned savepoint.
 *
 * @param array{type:string,name:string} $transaction
 */
function ll_tools_user_progress_commit_event_transaction(array $transaction): bool {
    return ll_tools_database_commit_scope($transaction);
}

function ll_tools_user_progress_clear_user_cache(int $user_id): void {
    if ($user_id <= 0) {
        return;
    }

    wp_cache_delete($user_id, 'user_meta');
    if (function_exists('clean_user_cache')) {
        clean_user_cache($user_id);
    }
}

/**
 * Roll back a failed event and evict metadata snapshots populated before it.
 *
 * @param array{type:string,name:string} $transaction
 */
function ll_tools_user_progress_rollback_event_transaction(array $transaction, int $user_id): void {
    ll_tools_database_rollback_scope($transaction);
    ll_tools_user_progress_clear_user_cache($user_id);
}

/**
 * Build a fail-closed result without resolving source posts or writing state.
 *
 * @param array<int,mixed> $events
 * @param array<string,mixed> $engine_status
 */
function ll_tools_user_progress_core_engine_failure_stats(array $events, array $engine_status): array {
    $failed_event_uuids = [];
    $failed = 0;
    $invalid = 0;
    foreach ($events as $raw) {
        if (!is_array($raw)) {
            $invalid++;
            continue;
        }

        $event_type = strtolower(trim((string) ($raw['event_type'] ?? ($raw['type'] ?? ''))));
        $prompt_card_id = isset($raw['payload']['prompt_card_id'])
            ? max(0, (int) $raw['payload']['prompt_card_id'])
            : 0;
        if (
            !ll_tools_user_progress_accepts_client_event($event_type, ll_tools_normalize_progress_mode((string) ($raw['mode'] ?? 'practice')))
            || (
                in_array($event_type, ['word_outcome', 'word_exposure'], true)
                && (int) ($raw['word_id'] ?? 0) <= 0
                && $prompt_card_id <= 0
            )
        ) {
            $invalid++;
            continue;
        }

        $event_uuid = sanitize_text_field(substr((string) ($raw['event_uuid'] ?? ($raw['uuid'] ?? '')), 0, 64));
        if ($event_uuid === '') {
            // A retryable response can identify only events that arrived with
            // a stable journal identifier. Missing identifiers are invalid,
            // not retryable under a newly generated UUID.
            $invalid++;
            continue;
        }
        $failed_event_uuids[$event_uuid] = true;
        $failed++;
    }

    return [
        'received' => count($events),
        'processed' => 0,
        'duplicates' => 0,
        'invalid' => $invalid,
        'failed' => $failed,
        'failed_event_uuids' => array_keys($failed_event_uuids),
        'retryable' => true,
        'failure_code' => (string) ($engine_status['failure_code'] ?? 'progress_transactional_engine_unavailable'),
        'failure_message' => __('Lesson progress could not be saved.', 'll-tools-text-domain'),
    ];
}

function ll_tools_user_progress_stats_are_retryable_failure(array $stats): bool {
    return !empty($stats['retryable'])
        && in_array((string) ($stats['failure_code'] ?? ''), [
            'progress_schema_unavailable',
            'progress_transactional_engine_unavailable',
            'progress_mutation_lock_unavailable',
            'progress_privacy_erasure_in_progress',
        ], true);
}

/**
 * Send the common retryable progress-sync response used by web and offline clients.
 */
function ll_tools_user_progress_send_retryable_failure(array $stats): void {
    $retry_after = max(60, min(
        HOUR_IN_SECONDS,
        (int) apply_filters('ll_tools_user_progress_core_engine_retry_after', 5 * MINUTE_IN_SECONDS, $stats)
    ));
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'code' => (string) ($stats['failure_code'] ?? 'progress_transactional_engine_unavailable'),
        'message' => (string) ($stats['failure_message'] ?? __('Lesson progress could not be saved.', 'll-tools-text-domain')),
        'retryable' => true,
        'retry_after' => $retry_after,
        'stats' => $stats,
    ], 503);
}

/**
 * Serialize a direct progress batch against offline sync and privacy erasure.
 */
function ll_tools_process_progress_events_batch(int $user_id, array $events): array {
    if ($events === []) {
        return ll_tools_process_progress_events_batch_locked($user_id, $events);
    }
    if (
        !function_exists('ll_tools_offline_app_acquire_user_session_lock')
        || !function_exists('ll_tools_offline_app_release_user_session_lock')
    ) {
        return ll_tools_user_progress_core_engine_failure_stats($events, [
            'failure_code' => 'progress_mutation_lock_unavailable',
        ]);
    }

    $mutation_lock = ll_tools_offline_app_acquire_user_session_lock($user_id);
    if ($mutation_lock === '') {
        return ll_tools_user_progress_core_engine_failure_stats($events, [
            'failure_code' => 'progress_mutation_lock_unavailable',
        ]);
    }

    try {
        if (
            function_exists('ll_tools_offline_app_user_data_write_is_fenced')
            && ll_tools_offline_app_user_data_write_is_fenced($user_id)
        ) {
            return ll_tools_user_progress_core_engine_failure_stats($events, [
                'failure_code' => 'progress_privacy_erasure_in_progress',
            ]);
        }

        return ll_tools_process_progress_events_batch_locked($user_id, $events);
    } finally {
        ll_tools_offline_app_release_user_session_lock($mutation_lock);
    }
}

/**
 * Process a batch while the caller holds the per-user mutation/session lock.
 */
function ll_tools_process_progress_events_batch_locked(int $user_id, array $events): array {
    global $wpdb;

    ll_tools_user_progress_clear_source_error();
    if ($events === []) {
        return [
            'received' => 0,
            'processed' => 0,
            'duplicates' => 0,
            'invalid' => 0,
            'failed' => 0,
            'failed_event_uuids' => [],
        ];
    }

    $schema_status = ll_tools_user_progress_runtime_schema_status();
    if (empty($schema_status['ready'])) {
        return ll_tools_user_progress_core_engine_failure_stats($events, $schema_status);
    }

    $core_engine_status = ll_tools_user_progress_core_engine_status();
    if (empty($core_engine_status['ready'])) {
        return ll_tools_user_progress_core_engine_failure_stats($events, $core_engine_status);
    }

    $tables = ll_tools_user_progress_table_names();
    $events_table = $tables['events'];

    $stats = [
        'received' => count($events),
        'processed' => 0,
        'duplicates' => 0,
        'invalid' => 0,
        'failed' => 0,
        'failed_event_uuids' => [],
    ];
    $failed_event_uuids = [];
    $source_failure = false;

    $now = gmdate('Y-m-d H:i:s');

    foreach ($events as $raw) {
        if (!is_array($raw)) {
            $stats['invalid']++;
            continue;
        }

        ll_tools_user_progress_clear_source_error();
        $wpdb->last_error = '';
        $event = ll_tools_sanitize_progress_event($raw);
        if (!$event) {
            $stats['invalid']++;
            continue;
        }
        if (
            ll_tools_user_progress_get_source_error() instanceof WP_Error
            || (string) $wpdb->last_error !== ''
        ) {
            $source_failure = true;
            $stats['failed']++;
            $failed_event_uuids[$event['event_uuid']] = true;
            continue;
        }

        $wpdb->last_error = '';
        $event['category_id'] = ll_tools_resolve_category_id_from_event($event);
        if (
            !(ll_tools_user_progress_get_source_error() instanceof WP_Error)
            && $event['wordset_id'] <= 0
            && !empty($event['word_id'])
        ) {
            $event['wordset_id'] = ll_tools_resolve_wordset_id_for_word((int) $event['word_id']);
        }
        if (
            ll_tools_user_progress_get_source_error() instanceof WP_Error
            || (string) $wpdb->last_error !== ''
        ) {
            $source_failure = true;
            $stats['failed']++;
            $failed_event_uuids[$event['event_uuid']] = true;
            continue;
        }
        if ($event['event_type'] === 'category_study' && (int) $event['category_id'] <= 0) {
            // A retry cannot repair an event that identifies no category. Do
            // not journal/acknowledge it as processed without derived state.
            $stats['invalid']++;
            continue;
        }

        $event_created_at = !empty($event['client_created_at']) ? (string) $event['client_created_at'] : $now;

        $transaction = ll_tools_user_progress_begin_event_transaction();
        if (!$transaction) {
            $stats['failed']++;
            $failed_event_uuids[$event['event_uuid']] = true;
            continue;
        }
        if (!ll_tools_user_progress_lock_user_for_event($user_id)) {
            ll_tools_user_progress_rollback_event_transaction($transaction, $user_id);
            $stats['failed']++;
            $failed_event_uuids[$event['event_uuid']] = true;
            continue;
        }

        $previous_suppress_errors = $wpdb->suppress_errors(true);
        $wpdb->last_error = '';
        $inserted = $wpdb->insert(
            $events_table,
            [
                'user_id' => $user_id,
                'event_uuid' => $event['event_uuid'],
                'event_type' => $event['event_type'],
                'mode' => $event['mode'],
                'word_id' => (int) $event['word_id'],
                'category_id' => (int) $event['category_id'],
                'wordset_id' => (int) $event['wordset_id'],
                'is_correct' => is_null($event['is_correct']) ? null : ($event['is_correct'] ? 1 : 0),
                'had_wrong_before' => !empty($event['had_wrong_before']) ? 1 : 0,
                'payload_json' => !empty($event['payload']) ? wp_json_encode($event['payload']) : null,
                'created_at' => $event_created_at,
            ],
            ['%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s']
        );
        $insert_error = (string) $wpdb->last_error;
        $wpdb->suppress_errors($previous_suppress_errors);

        if ($inserted === false) {
            ll_tools_user_progress_rollback_event_transaction($transaction, $user_id);
            if (stripos($insert_error, 'duplicate') !== false) {
                $stats['duplicates']++;
                unset($failed_event_uuids[$event['event_uuid']]);
            } else {
                $stats['failed']++;
                $failed_event_uuids[$event['event_uuid']] = true;
            }
            continue;
        }

        $ok = true;
        if ($event['event_type'] === 'word_outcome' || $event['event_type'] === 'word_exposure') {
            $expects_word_progress = !empty($event['word_id']);
            $expects_prompt_card_progress = !empty($event['payload']['prompt_card_id']);

            if ($expects_word_progress) {
                $ok = ll_tools_apply_word_progress_event($user_id, $event, $event_created_at);
            } else {
                $ok = false;
            }

            if ($expects_prompt_card_progress) {
                $prompt_card_ok = ll_tools_apply_prompt_card_progress_event($user_id, $event, $event_created_at);
                $ok = $expects_word_progress ? ($ok && $prompt_card_ok) : $prompt_card_ok;
            }
        } elseif ($event['event_type'] === 'category_study') {
            if (!empty($event['category_id'])) {
                $delta = isset($event['payload']['units'])
                    ? max(1, min(ll_tools_user_progress_category_study_units_limit(), (int) $event['payload']['units']))
                    : 1;
                $ok = ll_tools_record_category_exposure($user_id, (int) $event['category_id'], $event['mode'], (int) $event['wordset_id'], $delta);
            }
        } elseif ($event['event_type'] === 'mode_session_complete') {
            $payload_categories = isset($event['payload']['category_ids']) ? (array) $event['payload']['category_ids'] : [];
            $ok = ll_tools_record_category_exposures_batch(
                $user_id,
                $payload_categories,
                $event['mode'],
                (int) $event['wordset_id'],
                1
            );
        }

        if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
            $source_failure = true;
            $ok = false;
        }

        if ($ok && !empty($event['payload']['level_rotation_turn'])) {
            $ok = ll_tools_wordset_level_credit_rotation($user_id, $event);
        }
        if ($ok && ll_tools_user_progress_commit_event_transaction($transaction)) {
            // update_user_meta() invalidates before the SQL boundary completes,
            // and metadata hooks can repopulate the cache in between. Clear
            // after both COMMIT and savepoint release. An enclosing transaction
            // still owns its final commit/rollback and final cache boundary.
            ll_tools_user_progress_clear_user_cache($user_id);
            $stats['processed']++;
            unset($failed_event_uuids[$event['event_uuid']]);
        } else {
            ll_tools_user_progress_rollback_event_transaction($transaction, $user_id);
            $stats['failed']++;
            $failed_event_uuids[$event['event_uuid']] = true;
        }
    }

    $stats['failed_event_uuids'] = array_keys($failed_event_uuids);
    if ($source_failure) {
        $stats['retryable'] = true;
        $stats['failure_code'] = 'progress_source_incomplete';
        $stats['failure_message'] = __('Lesson progress could not be saved.', 'll-tools-text-domain');
    }
    ll_tools_user_progress_clear_source_error();
    return $stats;
}

function ll_tools_record_server_progress_event(int $user_id, array $event): bool {
    global $wpdb;

    $uid = max(0, $user_id);
    if ($uid <= 0 || !function_exists('ll_tools_user_progress_table_names')) {
        return false;
    }

    $event_type = strtolower(trim((string) ($event['event_type'] ?? '')));
    $allowed_types = ['stt_api_call'];
    if (!in_array($event_type, $allowed_types, true)) {
        return false;
    }

    ll_tools_user_progress_clear_source_error();
    if (empty(ll_tools_user_progress_runtime_schema_status()['ready'])) {
        return false;
    }

    if (
        !function_exists('ll_tools_offline_app_acquire_user_session_lock')
        || !function_exists('ll_tools_offline_app_release_user_session_lock')
        || !function_exists('ll_tools_offline_app_user_data_write_is_fenced')
    ) {
        return false;
    }
    $mutation_lock = ll_tools_offline_app_acquire_user_session_lock($uid);
    if ($mutation_lock === '') {
        return false;
    }

    try {
        if (ll_tools_offline_app_user_data_write_is_fenced($uid)) {
            return false;
        }

        $word_id = max(0, (int) ($event['word_id'] ?? 0));
        $wordset_id = max(0, (int) ($event['wordset_id'] ?? 0));
        if ($wordset_id <= 0 && $word_id > 0) {
            $wordset_id = ll_tools_resolve_wordset_id_for_word($word_id);
            if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
                return false;
            }
        }

        $category_id = max(0, (int) ($event['category_id'] ?? 0));
        if ($category_id <= 0 && $word_id > 0) {
            $category_id = ll_tools_resolve_category_id_for_word($word_id);
            if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
                return false;
            }
        }
        if ($wordset_id > 0 && $category_id > 0) {
            $effective_category_id = ll_tools_user_progress_resolve_effective_category_id($category_id, $wordset_id, true);
            if (ll_tools_user_progress_get_source_error() instanceof WP_Error) {
                return false;
            }
            if ($effective_category_id > 0) {
                $category_id = $effective_category_id;
            }
        }

        $mode = ll_tools_normalize_progress_mode((string) ($event['mode'] ?? 'practice'));
        $raw_payload = isset($event['payload']) && is_array($event['payload']) ? $event['payload'] : [];
        if (!ll_tools_user_progress_event_payload_fits_budget($raw_payload)) {
            return false;
        }
        $payload = ll_tools_build_progress_event_payload($event_type, $mode, $raw_payload);
        if (!ll_tools_user_progress_event_payload_fits_budget($payload)) {
            return false;
        }
        $payload_json = !empty($payload) ? wp_json_encode($payload) : null;
        $event_uuid = sanitize_text_field(substr((string) ($event['event_uuid'] ?? ''), 0, 64));
        if ($event_uuid === '') {
            $event_uuid = wp_generate_uuid4();
        }

        $tables = ll_tools_user_progress_table_names();
        $events_table = $tables['events'];

        $previous_suppress_errors = $wpdb->suppress_errors(true);
        $inserted = $wpdb->insert(
            $events_table,
            [
                'user_id' => $uid,
                'event_uuid' => $event_uuid,
                'event_type' => $event_type,
                'mode' => $mode,
                'word_id' => $word_id,
                'category_id' => $category_id,
                'wordset_id' => $wordset_id,
                'is_correct' => null,
                'had_wrong_before' => 0,
                'payload_json' => $payload_json,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ],
            ['%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s']
        );
        $wpdb->suppress_errors($previous_suppress_errors);

        if ($inserted === false) {
            $last_error = (string) $wpdb->last_error;
            if (stripos($last_error, 'duplicate') !== false) {
                return true;
            }
            return false;
        }

        return true;
    } finally {
        ll_tools_user_progress_clear_source_error();
        ll_tools_offline_app_release_user_session_lock($mutation_lock);
    }
}

function ll_tools_get_user_word_progress_rows(int $user_id, array $word_ids, ?bool &$complete = null): array {
    global $wpdb;
    $complete = true;
    if ($user_id <= 0 || empty($word_ids)) {
        return [];
    }

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), function ($id) {
        return $id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $table = ll_tools_user_progress_table_names()['words'];
    $out = [];
    $chunks = array_chunk($word_ids, 200);
    foreach ($chunks as $chunk) {
        $placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
        $sql = "SELECT * FROM {$table} WHERE user_id = %d AND word_id IN ({$placeholders})";
        $params = array_merge([$user_id], $chunk);
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        if ($wpdb->last_error !== '') { $complete = false; return []; }
        foreach ((array) $rows as $row) {
            $wid = isset($row['word_id']) ? (int) $row['word_id'] : 0;
            if ($wid > 0) {
                $out[$wid] = $row;
            }
        }
    }

    if (!empty($out)) {
        $required_types_map = ll_tools_get_word_practice_recording_types_map(array_keys($out), $complete);
        if (!$complete) { return []; }
        foreach ($out as $wid => $row) {
            $out[$wid]['practice_required_recording_types_json'] = (string) ($row['practice_required_recording_types'] ?? '');
            $out[$wid]['practice_correct_recording_types_json'] = (string) ($row['practice_correct_recording_types'] ?? '');
            $out[$wid]['practice_required_recording_types'] = ll_tools_decode_practice_recording_types($row['practice_required_recording_types'] ?? '');
            $out[$wid]['practice_correct_recording_types'] = ll_tools_decode_practice_recording_types($row['practice_correct_recording_types'] ?? '');
            $out[$wid]['practice_required_recording_types_resolved'] = $required_types_map[(int) $wid] ?? [];
            $out[$wid]['gender_state_json_raw'] = (string) ($row['gender_state_json'] ?? '');
            $out[$wid]['gender_progress'] = ll_tools_get_progress_row_gender_progress($row);
        }
    }

    return $out;
}

function ll_tools_prepare_user_word_progress_rows_for_client(array $rows): array {
    $prepared = [];
    foreach ($rows as $word_id => $row) {
        if (!is_array($row)) {
            continue;
        }
        $wid = (int) $word_id;
        if ($wid <= 0) {
            $wid = isset($row['word_id']) ? (int) $row['word_id'] : 0;
        }
        if ($wid <= 0) {
            continue;
        }

        $entry = $row;
        $entry['word_id'] = $wid;
        $entry['practice_required_recording_types'] = ll_tools_decode_practice_recording_types($row['practice_required_recording_types'] ?? '');
        $entry['practice_correct_recording_types'] = ll_tools_decode_practice_recording_types($row['practice_correct_recording_types'] ?? '');
        $entry['gender_progress'] = ll_tools_get_progress_row_gender_progress($row);
        $entry['progress_status'] = ll_tools_user_progress_word_status($row);
        $entry['status'] = $entry['progress_status'];
        $entry['difficulty_score'] = max(0, ll_tools_user_progress_word_difficulty_score($row));
        $entry['progress_total_coverage'] = max(0, (int) ($row['total_coverage'] ?? 0));
        $entry['progress_stage'] = max(0, (int) ($row['stage'] ?? 0));
        $entry['progress_last_mode'] = isset($row['last_mode']) ? ll_tools_normalize_progress_mode((string) $row['last_mode']) : 'practice';
        $entry['progress_last_seen_at'] = isset($row['last_seen_at']) ? (string) $row['last_seen_at'] : '';
        $prepared[$wid] = $entry;
    }

    return $prepared;
}

function ll_tools_build_user_progress_sync_snapshot(int $user_id, int $wordset_id, array $word_ids): array {
    $state = function_exists('ll_tools_get_user_study_state')
        ? ll_tools_get_user_study_state($user_id)
        : [
            'wordset_id' => 0,
            'category_ids' => [],
            'starred_word_ids' => [],
            'star_mode' => 'normal',
            'fast_transitions' => false,
        ];

    $word_ids = ll_tools_sanitize_user_progress_sync_word_ids($word_ids);

    $rows = !empty($word_ids)
        ? ll_tools_get_user_word_progress_rows($user_id, $word_ids)
        : [];

    if ($wordset_id > 0 && !empty($rows)) {
        $rows = array_filter($rows, static function ($row) use ($wordset_id): bool {
            return is_array($row) && ((int) ($row['wordset_id'] ?? 0) === $wordset_id);
        });
    }

    return [
        'state' => [
            'wordset_id' => isset($state['wordset_id']) ? (int) $state['wordset_id'] : 0,
            'category_ids' => array_values(array_map('intval', (array) ($state['category_ids'] ?? []))),
            'starred_word_ids' => array_values(array_map('intval', (array) ($state['starred_word_ids'] ?? []))),
            'star_mode' => function_exists('ll_tools_normalize_star_mode')
                ? ll_tools_normalize_star_mode((string) ($state['star_mode'] ?? 'normal'))
                : (string) ($state['star_mode'] ?? 'normal'),
            'fast_transitions' => !empty($state['fast_transitions']),
        ],
        'progress_rows' => ll_tools_prepare_user_word_progress_rows_for_client($rows),
    ];
}

function ll_tools_user_progress_mastered_stage_threshold(): int {
    return max(1, min(6, (int) apply_filters('ll_tools_user_progress_mastered_stage_threshold', 5)));
}

function ll_tools_user_progress_mastered_clean_threshold(): int {
    return max(1, (int) apply_filters('ll_tools_user_progress_mastered_clean_threshold', 3));
}

function ll_tools_user_progress_hard_difficulty_threshold(): int {
    return max(1, (int) apply_filters('ll_tools_user_progress_hard_difficulty_threshold', 4));
}

function ll_tools_user_progress_streak_difficulty_relief(int $streak): int {
    $streak = max(0, $streak);
    if ($streak <= 0) {
        return 0;
    }

    $relief = intdiv($streak * ($streak + 1), 2);
    return max(0, (int) apply_filters('ll_tools_user_progress_streak_difficulty_relief', $relief, $streak));
}

function ll_tools_user_progress_row_meets_mastery_requirements(array $row): bool {
    if (!ll_tools_user_progress_word_is_studied($row)) {
        return false;
    }

    $stage_threshold = ll_tools_user_progress_mastered_stage_threshold();
    $stage = max(0, (int) ($row['stage'] ?? 0));
    if ($stage < $stage_threshold) {
        return false;
    }

    if (ll_tools_progress_row_has_practice_recording_tracking($row)) {
        $required_types = ll_tools_get_progress_row_practice_required_recording_types($row);
        $correct_types = ll_tools_get_progress_row_practice_correct_recording_types($row);
        if (!empty($required_types) && !empty(array_diff($required_types, $correct_types))) {
            return false;
        }
    }

    $clean_threshold = ll_tools_user_progress_mastered_clean_threshold();
    $clean = max(0, (int) ($row['correct_clean'] ?? 0));
    return $clean >= $clean_threshold;
}

function ll_tools_user_progress_row_has_mastery_unlock(array $row): bool {
    if (!empty($row['mastery_unlocked'])) {
        return true;
    }

    return ll_tools_user_progress_row_meets_mastery_requirements($row);
}

/** Legacy rows may have recorded answers without a stored list of required types. */
function ll_tools_user_progress_mastery_needs_recording_types(array $row): bool {
    return empty($row['mastery_unlocked'])
        && (int) ($row['stage'] ?? 0) >= ll_tools_user_progress_mastered_stage_threshold()
        && (int) ($row['correct_clean'] ?? 0) >= ll_tools_user_progress_mastered_clean_threshold()
        && !is_array($row['practice_required_recording_types_resolved'] ?? null)
        && ll_tools_decode_practice_recording_types($row['practice_required_recording_types'] ?? '') === []
        && ll_tools_get_progress_row_practice_correct_recording_types($row) !== [];
}

/** Resolve ambiguous legacy mastery before permanently unlocking it. */
function ll_tools_user_progress_word_mastery_for_save(array $row, ?bool &$complete = null): bool {
    $complete = true;
    if (ll_tools_user_progress_mastery_needs_recording_types($row)) {
        $word_id = (int) $row['word_id'];
        $recording_types = ll_tools_get_word_practice_recording_types_map([$word_id], $complete);
        if (!$complete) {
            return false;
        }
        $row['practice_required_recording_types_resolved'] = $recording_types[$word_id] ?? [];
    }
    return ll_tools_user_progress_row_meets_mastery_requirements($row);
}

function ll_tools_user_progress_word_is_studied(array $row): bool {
    $coverage = max(0, (int) ($row['total_coverage'] ?? 0));
    $correct_clean = max(0, (int) ($row['correct_clean'] ?? 0));
    $correct_retry = max(0, (int) ($row['correct_after_retry'] ?? 0));
    $incorrect = max(0, (int) ($row['incorrect'] ?? 0));
    return ($coverage > 0) || ($correct_clean > 0) || ($correct_retry > 0) || ($incorrect > 0);
}

function ll_tools_user_progress_word_difficulty_score(array $row): int {
    if (!ll_tools_user_progress_word_is_studied($row)) {
        return -1000;
    }

    $incorrect = max(0, (int) ($row['incorrect'] ?? 0));
    $lapses = max(0, (int) ($row['lapse_count'] ?? 0));
    $clean = max(0, (int) ($row['correct_clean'] ?? 0));
    $retry = max(0, (int) ($row['correct_after_retry'] ?? 0));
    $stage = max(0, (int) ($row['stage'] ?? 0));
    $streak = max(0, (int) ($row['current_correct_streak'] ?? 0));

    $difficulty = ($incorrect * 3)
        + ($lapses * 2)
        + max(0, 2 - $stage)
        - min(4, $clean)
        - min(2, $retry)
        - ll_tools_user_progress_streak_difficulty_relief($streak);

    // A missed learned word needs review even if its earlier answers were strong.
    if (!empty($row['mastery_unlocked']) && $incorrect > 0 && $streak < 2) {
        return max($difficulty, ll_tools_user_progress_hard_difficulty_threshold());
    }
    return $difficulty;
}

function ll_tools_user_progress_word_is_hard(array $row): bool {
    if (!ll_tools_user_progress_word_is_studied($row)) {
        return false;
    }

    return ll_tools_user_progress_word_difficulty_score($row) >= ll_tools_user_progress_hard_difficulty_threshold();
}

function ll_tools_user_progress_word_is_mastered(array $row): bool {
    if (!ll_tools_user_progress_word_is_studied($row)) {
        return false;
    }

    return ll_tools_user_progress_row_has_mastery_unlock($row);
}

function ll_tools_user_progress_word_status(array $row): string {
    if (ll_tools_user_progress_word_is_mastered($row)) {
        return 'mastered';
    }
    if (ll_tools_user_progress_word_is_studied($row)) {
        return 'studied';
    }
    return 'new';
}

function ll_tools_user_progress_category_ids_in_scope(array $categories_payload, array $requested_category_ids, array $goals, bool $include_ignored = false): array {
    $category_lookup = [];
    foreach ((array) $categories_payload as $cat) {
        if (!is_array($cat)) {
            continue;
        }
        $cid = isset($cat['id']) ? (int) $cat['id'] : 0;
        if ($cid > 0) {
            $category_lookup[$cid] = true;
        }
    }

    $ignored_lookup = [];
    foreach ((array) ($goals['ignored_category_ids'] ?? []) as $ignored_id) {
        $iid = (int) $ignored_id;
        if ($iid > 0) {
            $ignored_lookup[$iid] = true;
        }
    }

    $requested = array_values(array_filter(array_map('intval', (array) $requested_category_ids), function ($id) use ($category_lookup, $ignored_lookup, $include_ignored) {
        if ($id <= 0 || !isset($category_lookup[$id])) {
            return false;
        }
        if (!$include_ignored && !empty($ignored_lookup[$id])) {
            return false;
        }
        return true;
    }));

    if (!empty($requested)) {
        return $requested;
    }

    $all_available = array_values(array_filter(array_map('intval', array_keys($category_lookup)), function ($id) use ($ignored_lookup, $include_ignored) {
        if ($id <= 0) {
            return false;
        }
        if (!$include_ignored && !empty($ignored_lookup[$id])) {
            return false;
        }
        return true;
    }));
    return $all_available;
}

/**
 * The daily graph counts answered quiz rounds via `word_exposure` events.
 * `events` / `max_events` are retained as backward-compatible aliases.
 *
 * @return array{
 *   days:array<int,array{date:string,rounds:int,events:int,unique_words:int,outcomes:int}>,
 *   max_rounds:int,
 *   max_events:int,
 *   window_days:int
 * }
 */
function ll_tools_user_study_daily_activity_series(int $user_id, int $wordset_id, array $category_ids, int $days = 14): array {
    global $wpdb;

    if ($user_id <= 0) {
        return [
            'days' => [],
            'max_rounds' => 0,
            'max_events' => 0,
            'window_days' => 0,
        ];
    }

    $window_days = max(7, min(60, (int) $days));
    $start_ts = strtotime(gmdate('Y-m-d 00:00:00')) - (($window_days - 1) * DAY_IN_SECONDS);
    $start_mysql = gmdate('Y-m-d H:i:s', $start_ts);

    $tables = ll_tools_user_progress_table_names();
    $table = $tables['events'];

    $where_parts = [
        'user_id = %d',
        'created_at >= %s',
    ];
    $params = [$user_id, $start_mysql];

    if ($wordset_id > 0) {
        $where_parts[] = 'wordset_id = %d';
        $params[] = $wordset_id;
    }

    $scoped_categories = array_values(array_filter(array_map('intval', $category_ids), function ($id) {
        return $id > 0;
    }));
    if (!empty($scoped_categories) && function_exists('ll_tools_wordset_isolation_get_category_query_scope_for_wordset')) {
        $expanded_scope = ll_tools_wordset_isolation_get_category_query_scope_for_wordset($scoped_categories, $wordset_id);
        if (!empty($expanded_scope)) {
            $scoped_categories = $expanded_scope;
        }
    }
    if (!empty($scoped_categories)) {
        $placeholders = implode(', ', array_fill(0, count($scoped_categories), '%d'));
        $where_parts[] = "category_id IN ({$placeholders})";
        $params = array_merge($params, $scoped_categories);
    }

    $where_sql = implode(' AND ', $where_parts);
    $sql = "
        SELECT
            DATE(created_at) AS activity_date,
            SUM(CASE WHEN event_type = 'word_exposure' THEN 1 ELSE 0 END) AS rounds_count,
            COUNT(DISTINCT CASE WHEN event_type = 'word_exposure' AND word_id > 0 THEN word_id END) AS unique_words_count,
            SUM(CASE WHEN event_type = 'word_outcome' THEN 1 ELSE 0 END) AS outcomes_count
        FROM {$table}
        WHERE {$where_sql}
        GROUP BY DATE(created_at)
        ORDER BY activity_date ASC
    ";

    $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    $by_date = [];
    foreach ((array) $rows as $row) {
        $date = isset($row['activity_date']) ? (string) $row['activity_date'] : '';
        if ($date === '') {
            continue;
        }
        $rounds = max(0, (int) ($row['rounds_count'] ?? 0));
        $by_date[$date] = [
            'rounds' => $rounds,
            'events' => $rounds,
            'unique_words' => max(0, (int) ($row['unique_words_count'] ?? 0)),
            'outcomes' => max(0, (int) ($row['outcomes_count'] ?? 0)),
        ];
    }

    $series = [];
    $max_rounds = 0;
    for ($offset = 0; $offset < $window_days; $offset++) {
        $day_ts = $start_ts + ($offset * DAY_IN_SECONDS);
        $date = gmdate('Y-m-d', $day_ts);
        $entry = $by_date[$date] ?? ['rounds' => 0, 'events' => 0, 'unique_words' => 0, 'outcomes' => 0];
        $rounds = max(0, (int) ($entry['rounds'] ?? ($entry['events'] ?? 0)));
        $max_rounds = max($max_rounds, $rounds);
        $series[] = [
            'date' => $date,
            'rounds' => $rounds,
            'events' => $rounds,
            'unique_words' => max(0, (int) ($entry['unique_words'] ?? 0)),
            'outcomes' => max(0, (int) ($entry['outcomes'] ?? 0)),
        ];
    }

    return [
        'days' => $series,
        'max_rounds' => $max_rounds,
        'max_events' => $max_rounds,
        'window_days' => $window_days,
    ];
}

/**
 * Aggregate category activity as completed mode sessions (category rounds), not word exposures.
 *
 * @return array<int,array{
 *   by_mode:array<string,int>,
 *   last_seen_at:string,
 *   last_mode:string
 * }>
 */
function ll_tools_user_study_category_mode_session_counts(int $user_id, int $wordset_id, array $category_ids = []): array {
    global $wpdb;

    if ($user_id <= 0) {
        return [];
    }

    $scope_lookup = [];
    foreach ((array) $category_ids as $cid) {
        $id = (int) $cid;
        if ($id > 0) {
            $scope_lookup[$id] = true;
        }
    }

    $tables = ll_tools_user_progress_table_names();
    $table = $tables['events'];

    $where_parts = [
        'user_id = %d',
        'event_type = %s',
    ];
    $params = [$user_id, 'mode_session_complete'];
    if ($wordset_id > 0) {
        $where_parts[] = 'wordset_id = %d';
        $params[] = $wordset_id;
    }

    $sql = "
        SELECT mode, category_id, payload_json, created_at
        FROM {$table}
        WHERE " . implode(' AND ', $where_parts) . '
        ORDER BY created_at ASC
    ';
    $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);

    $modes = ll_tools_progress_modes();
    $out = [];
    foreach ((array) $rows as $row) {
        $mode = ll_tools_normalize_progress_mode((string) ($row['mode'] ?? 'practice'));
        if ($mode === '') {
            $mode = 'practice';
        }

        $payload = [];
        $payload_json = isset($row['payload_json']) ? (string) $row['payload_json'] : '';
        if ($payload_json !== '') {
            $decoded = json_decode($payload_json, true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $payload_categories = [];
        if (isset($payload['category_ids']) && is_array($payload['category_ids'])) {
            foreach ($payload['category_ids'] as $raw_cid) {
                $cid = (int) $raw_cid;
                if ($cid > 0) {
                    $payload_categories[] = $cid;
                }
            }
        }
        if (empty($payload_categories)) {
            $row_category_id = isset($row['category_id']) ? (int) $row['category_id'] : 0;
            if ($row_category_id > 0) {
                $payload_categories[] = $row_category_id;
            }
        }
        if (empty($payload_categories)) {
            continue;
        }
        if ($wordset_id > 0 && function_exists('ll_tools_wordset_isolation_remap_category_id_list_for_wordset')) {
            $repaired_payload_categories = ll_tools_wordset_isolation_remap_category_id_list_for_wordset($payload_categories, $wordset_id, true);
            if (!empty($repaired_payload_categories)) {
                $payload_categories = $repaired_payload_categories;
            }
        }

        $created_at = isset($row['created_at']) ? (string) $row['created_at'] : '';
        foreach ($payload_categories as $cid) {
            if (!empty($scope_lookup) && empty($scope_lookup[$cid])) {
                continue;
            }
            if (!isset($out[$cid]) || !is_array($out[$cid])) {
                $out[$cid] = [
                    'by_mode' => array_fill_keys($modes, 0),
                    'last_seen_at' => '',
                    'last_mode' => 'practice',
                ];
            }
            if (!isset($out[$cid]['by_mode']) || !is_array($out[$cid]['by_mode'])) {
                $out[$cid]['by_mode'] = array_fill_keys($modes, 0);
            }
            $out[$cid]['by_mode'][$mode] = max(0, (int) ($out[$cid]['by_mode'][$mode] ?? 0)) + 1;

            if ($created_at !== '' && (string) ($out[$cid]['last_seen_at'] ?? '') !== '' && strcmp($created_at, (string) $out[$cid]['last_seen_at']) <= 0) {
                continue;
            }
            if ($created_at !== '') {
                $out[$cid]['last_seen_at'] = $created_at;
            }
            $out[$cid]['last_mode'] = $mode;
        }
    }

    return $out;
}

/**
 * Pick the preferred audio entry for a progress row.
 *
 * @return array{url?:string,recording_type?:string}
 */
function ll_tools_user_progress_get_word_audio_entry(array $audio_files, int $preferred_speaker = 0, int $word_id = 0): array {
    $preferred_speaker = max(0, $preferred_speaker);
    if ($preferred_speaker <= 0 && function_exists('ll_tools_word_grid_get_preferred_speaker')) {
        $preferred_speaker = (int) ll_tools_word_grid_get_preferred_speaker($audio_files, ['isolation', 'question', 'introduction']);
    }

    $priority = ['isolation', 'question', 'introduction', 'sentence', 'in sentence'];
    if (function_exists('ll_tools_word_grid_select_audio_entry')) {
        foreach ($priority as $type) {
            $entry = (array) ll_tools_word_grid_select_audio_entry($audio_files, $type, $preferred_speaker);
            if (!empty($entry['url'])) {
                if (empty($entry['recording_type'])) {
                    $entry['recording_type'] = $type;
                }
                return $entry;
            }
        }
    }

    foreach ($audio_files as $file) {
        $file = (array) $file;
        if (!empty($file['url'])) {
            $recording_type = sanitize_key((string) ($file['recording_type'] ?? ''));
            if ($recording_type === '' || $recording_type === 'unknown') {
                $file['recording_type'] = 'isolation';
            } else {
                $file['recording_type'] = $recording_type;
            }
            return $file;
        }
    }

    if ($word_id > 0 && function_exists('ll_get_word_audio_url')) {
        $audio_url = (string) ll_get_word_audio_url($word_id);
        if ($audio_url !== '') {
            return [
                'url' => $audio_url,
                'recording_type' => 'isolation',
            ];
        }
    }

    return [];
}

function ll_tools_user_progress_get_post_type_map(array $post_ids, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    if (!isset($wpdb) || !($wpdb instanceof wpdb)) {
        $complete = false;
        return [];
    }

    $post_ids = array_values(array_unique(array_filter(array_map('intval', $post_ids), static function (int $post_id): bool {
        return $post_id > 0;
    })));
    if (empty($post_ids)) {
        return [];
    }

    $map = [];
    foreach (array_chunk($post_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_type FROM {$wpdb->posts} WHERE ID IN ({$placeholders})",
                $chunk
            ),
            ARRAY_A
        );
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        foreach ((array) $rows as $row) {
            $post_id = isset($row['ID']) ? (int) $row['ID'] : 0;
            if ($post_id > 0) {
                $map[$post_id] = (string) ($row['post_type'] ?? '');
            }
        }
    }

    return $map;
}

function ll_tools_user_progress_prompt_card_answer_word_id_map(array $prompt_card_ids, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;

    $prompt_card_ids = array_values(array_unique(array_filter(array_map('intval', $prompt_card_ids), static function (int $prompt_card_id): bool {
        return $prompt_card_id > 0;
    })));
    if (empty($prompt_card_ids)) {
        return [];
    }
    if (!isset($wpdb) || !($wpdb instanceof wpdb)) {
        $complete = false;
        return [];
    }

    $prompt_card_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') ? LL_TOOLS_PROMPT_CARD_POST_TYPE : 'll_prompt_card';
    $answer_meta_key = defined('LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY')
        ? LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY
        : '_ll_prompt_card_correct_answer_word_id';
    $track_meta_key = defined('LL_TOOLS_PROMPT_CARD_TRACK_ANSWER_WORD_PROGRESS_META_KEY')
        ? LL_TOOLS_PROMPT_CARD_TRACK_ANSWER_WORD_PROGRESS_META_KEY
        : '_ll_prompt_card_track_answer_word_progress';

    $map = [];
    foreach (array_chunk($prompt_card_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $sql = "
            SELECT
                prompt.ID AS prompt_card_id,
                CAST(meta.meta_value AS UNSIGNED) AS answer_word_id,
                track.meta_value AS track_answer_word_progress
            FROM {$wpdb->posts} prompt
            INNER JOIN {$wpdb->postmeta} meta
                ON meta.post_id = prompt.ID
               AND meta.meta_key = %s
            LEFT JOIN {$wpdb->postmeta} track
                ON track.post_id = prompt.ID
               AND track.meta_key = %s
            INNER JOIN {$wpdb->posts} answer
                ON answer.ID = CAST(meta.meta_value AS UNSIGNED)
               AND answer.post_type = %s
            WHERE prompt.ID IN ({$placeholders})
              AND prompt.post_type = %s
        ";
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                $sql,
                array_merge([$answer_meta_key, $track_meta_key, 'words'], $chunk, [$prompt_card_post_type])
            ),
            ARRAY_A
        );
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        foreach ((array) $rows as $row) {
            $prompt_card_id = isset($row['prompt_card_id']) ? (int) $row['prompt_card_id'] : 0;
            $answer_word_id = isset($row['answer_word_id']) ? (int) $row['answer_word_id'] : 0;
            $track_answer_word_progress = !array_key_exists('track_answer_word_progress', $row)
                || $row['track_answer_word_progress'] === null
                || !in_array(strtolower(trim((string) $row['track_answer_word_progress'])), ['0', 'false', 'no', 'off'], true);
            if ($prompt_card_id > 0 && $answer_word_id > 0 && $track_answer_word_progress) {
                $map[$prompt_card_id] = $answer_word_id;
            }
        }
    }

    return $map;
}

function ll_tools_user_progress_normalize_positive_ids(array $ids): array {
    $normalized = [];
    $seen = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id <= 0 || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        $normalized[] = $id;
    }

    return $normalized;
}

function ll_tools_user_progress_analytics_word_ids_cache_key(array $category_ids, int $wordset_id): string {
    $category_ids = ll_tools_user_progress_normalize_positive_ids($category_ids);
    if (empty($category_ids)) {
        return '';
    }

    $key_category_ids = $category_ids;
    sort($key_category_ids, SORT_NUMERIC);

    $category_versions = function_exists('ll_tools_get_category_cache_versions')
        ? ll_tools_get_category_cache_versions($key_category_ids)
        : array_fill_keys($key_category_ids, 1);

    $category_epoch = function_exists('ll_tools_get_category_dependency_epoch')
        ? max(1, (int) ll_tools_get_category_dependency_epoch())
        : 1;
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $quiz_content_epoch = function_exists('ll_tools_get_category_versioned_content_epoch')
        ? (string) ll_tools_get_category_versioned_content_epoch($wordset_id > 0 ? [$wordset_id] : [], $key_category_ids)
        : 'qce-unavailable';
    $min_word_count = defined('LL_TOOLS_MIN_WORDS_PER_QUIZ')
        ? (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ)
        : 0;

    $payload = [
        'schema' => 5,
        'capabilities' => wp_get_current_user()->allcaps,
        'wordset_id' => max(0, $wordset_id),
        'category_ids' => $key_category_ids,
        'category_versions' => $category_versions,
        'category_epoch' => $category_epoch,
        'wordset_epoch' => $wordset_epoch,
        'quiz_content_epoch' => $quiz_content_epoch,
        'min_word_count' => max(0, $min_word_count),
        'user_id' => function_exists('get_current_user_id') ? max(0, (int) get_current_user_id()) : 0,
    ];

    return 'll_up_an_words_' . md5(wp_json_encode($payload));
}

function ll_tools_user_progress_normalize_cached_analytics_word_ids(
    $cached,
    ?array &$direct_word_ids_by_category = null
): ?array {
    $direct_word_ids_by_category = [];
    if (
        !is_array($cached)
        || !isset($cached['__ll_user_progress_analytics_word_ids_cache_format'])
        || (int) $cached['__ll_user_progress_analytics_word_ids_cache_format'] !== 2
        || !isset($cached['word_ids_by_category'])
        || !is_array($cached['word_ids_by_category'])
        || !isset($cached['direct_word_ids_by_category'])
        || !is_array($cached['direct_word_ids_by_category'])
    ) {
        return null;
    }

    $word_ids_by_category = [];
    foreach ($cached['word_ids_by_category'] as $category_id => $word_ids) {
        $category_id = (int) $category_id;
        if ($category_id <= 0 || !is_array($word_ids)) {
            continue;
        }
        $word_ids_by_category[$category_id] = ll_tools_user_progress_normalize_positive_ids($word_ids);
    }

    foreach ($cached['direct_word_ids_by_category'] as $category_id => $word_ids) {
        $category_id = (int) $category_id;
        if ($category_id <= 0 || !is_array($word_ids)) {
            continue;
        }
        $direct_word_ids_by_category[$category_id] = ll_tools_user_progress_normalize_positive_ids($word_ids);
    }

    return $word_ids_by_category;
}

function ll_tools_user_progress_order_word_ids_by_category(array $word_ids_by_category, array $category_ids): array {
    $ordered = [];
    $seen = [];
    foreach (ll_tools_user_progress_normalize_positive_ids($category_ids) as $category_id) {
        $seen[$category_id] = true;
        if (isset($word_ids_by_category[$category_id]) && is_array($word_ids_by_category[$category_id])) {
            $ordered[$category_id] = ll_tools_user_progress_normalize_positive_ids($word_ids_by_category[$category_id]);
        }
    }

    foreach ($word_ids_by_category as $category_id => $word_ids) {
        $category_id = (int) $category_id;
        if ($category_id <= 0 || isset($seen[$category_id]) || !is_array($word_ids)) {
            continue;
        }
        $ordered[$category_id] = ll_tools_user_progress_normalize_positive_ids($word_ids);
    }

    return $ordered;
}

function ll_tools_user_progress_analytics_word_ids_by_category(
    array $category_ids,
    int $wordset_id,
    ?bool &$complete = null,
    ?array &$direct_word_ids_by_category = null
): array {
    global $wpdb;

    $complete = true;
    $direct_word_ids_by_category = [];
    if (empty($category_ids)) {
        return [];
    }
    if (!function_exists('ll_tools_user_study_renderable_word_ids_by_category')) {
        $complete = false;
        return [];
    }

    $category_ids = ll_tools_user_progress_normalize_positive_ids($category_ids);
    if (empty($category_ids)) {
        return [];
    }

    $wpdb->last_error = '';
    $cache_key = ll_tools_user_progress_analytics_word_ids_cache_key($category_ids, $wordset_id);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $cache_group = 'll_tools_user_progress';
    $cache_ttl = WEEK_IN_SECONDS;

    static $request_cache = [];
    if ($cache_key !== '' && array_key_exists($cache_key, $request_cache)) {
        $request_entry = is_array($request_cache[$cache_key]) ? $request_cache[$cache_key] : [];
        $cached_word_ids_by_category = isset($request_entry['word_ids_by_category'])
            && is_array($request_entry['word_ids_by_category'])
            ? $request_entry['word_ids_by_category']
            : [];
        $cached_direct_word_ids_by_category = isset($request_entry['direct_word_ids_by_category'])
            && is_array($request_entry['direct_word_ids_by_category'])
            ? $request_entry['direct_word_ids_by_category']
            : [];
        $direct_word_ids_by_category = ll_tools_user_progress_order_word_ids_by_category(
            $cached_direct_word_ids_by_category,
            $category_ids
        );
        do_action('ll_tools_user_progress_analytics_word_ids_cache_status', 'request_hit', $cache_key, $category_ids, $wordset_id);
        return ll_tools_user_progress_order_word_ids_by_category($cached_word_ids_by_category, $category_ids);
    }

    if ($cache_key !== '') {
        $wpdb->last_error = '';
        $cached = wp_cache_get($cache_key, $cache_group);
        if ($cached === false) {
            $cached = get_transient($cache_key);
        }
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        $cached_direct_word_ids_by_category = [];
        $cached_word_ids_by_category = ll_tools_user_progress_normalize_cached_analytics_word_ids(
            $cached,
            $cached_direct_word_ids_by_category
        );
        if (is_array($cached_word_ids_by_category)) {
            $request_cache[$cache_key] = [
                'word_ids_by_category' => $cached_word_ids_by_category,
                'direct_word_ids_by_category' => $cached_direct_word_ids_by_category,
            ];
            $direct_word_ids_by_category = ll_tools_user_progress_order_word_ids_by_category(
                $cached_direct_word_ids_by_category,
                $category_ids
            );
            do_action('ll_tools_user_progress_analytics_word_ids_cache_status', 'persistent_hit', $cache_key, $category_ids, $wordset_id);
            return ll_tools_user_progress_order_word_ids_by_category($cached_word_ids_by_category, $category_ids);
        }
    }

    if ($cache_key !== '') {
        do_action('ll_tools_user_progress_analytics_word_ids_cache_status', 'miss', $cache_key, $category_ids, $wordset_id);
    }

    if ($wordset_id > 0 && count($category_ids) > 16) {
        $batches = [];
        foreach ($category_ids as $id) {
            $batches[intdiv($id, 16)][] = $id;
        }
        $word_ids_by_category = [];
        foreach ($batches as $batch) {
            $rows = ll_tools_user_progress_analytics_word_ids_by_category($batch, $wordset_id, $batch_complete, $direct);
            if (!$batch_complete) {
                $complete = false;
                $direct_word_ids_by_category = [];
                return [];
            }
            $word_ids_by_category += $rows;
            $direct_word_ids_by_category += $direct;
        }
        $direct_word_ids_by_category = ll_tools_user_progress_order_word_ids_by_category($direct_word_ids_by_category, $category_ids);
        return ll_tools_user_progress_order_word_ids_by_category($word_ids_by_category, $category_ids);
    }

    $renderable_complete = true;
    $wpdb->last_error = '';
    $renderable_ids_by_category = ll_tools_user_study_renderable_word_ids_by_category(
        $category_ids,
        $wordset_id,
        $renderable_complete
    );
    if (!$renderable_complete || $wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    if (empty($renderable_ids_by_category)) {
        if ($cache_key !== '') {
            $request_cache[$cache_key] = [
                'word_ids_by_category' => [],
                'direct_word_ids_by_category' => [],
            ];
        }
        return [];
    }

    $item_ids = [];
    foreach ($renderable_ids_by_category as $item_ids_for_category) {
        foreach ((array) $item_ids_for_category as $item_id) {
            $item_id = (int) $item_id;
            if ($item_id > 0) {
                $item_ids[$item_id] = true;
            }
        }
    }

    $post_types_complete = true;
    $post_types = ll_tools_user_progress_get_post_type_map(array_keys($item_ids), $post_types_complete);
    if (!$post_types_complete) {
        $complete = false;
        return [];
    }
    $prompt_card_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') ? LL_TOOLS_PROMPT_CARD_POST_TYPE : 'll_prompt_card';
    $prompt_card_ids = [];
    $direct_word_ids = [];
    foreach ($post_types as $item_id => $post_type) {
        if ((string) $post_type === $prompt_card_post_type) {
            $prompt_card_ids[] = (int) $item_id;
        } elseif ((string) $post_type === 'words') {
            $direct_word_ids[] = (int) $item_id;
        }
    }

    $specific_wrong_only_lookup = [];
    if (!empty($direct_word_ids)) {
        if (!function_exists('ll_tools_get_specific_wrong_answer_only_word_lookup')) {
            $complete = false;
            return [];
        }
        $specific_wrong_only_complete = true;
        $wpdb->last_error = '';
        $specific_wrong_only_lookup = ll_tools_get_specific_wrong_answer_only_word_lookup(
            $direct_word_ids,
            $specific_wrong_only_complete
        );
        if (!$specific_wrong_only_complete || $wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
    }

    $prompt_answers_complete = true;
    $prompt_card_answer_ids = ll_tools_user_progress_prompt_card_answer_word_id_map(
        $prompt_card_ids,
        $prompt_answers_complete
    );
    if (!$prompt_answers_complete) {
        $complete = false;
        return [];
    }

    $word_ids_by_category = [];
    $direct_word_ids_by_category = [];
    foreach ($renderable_ids_by_category as $category_id => $item_ids_for_category) {
        $category_id = (int) $category_id;
        if ($category_id <= 0) {
            continue;
        }

        $word_lookup = [];
        $direct_word_lookup = [];
        foreach ((array) $item_ids_for_category as $item_id) {
            $item_id = (int) $item_id;
            if ($item_id <= 0) {
                continue;
            }

            $post_type = (string) ($post_types[$item_id] ?? '');
            $word_id = 0;
            if ($post_type === 'words' && !isset($specific_wrong_only_lookup[$item_id])) {
                $word_id = $item_id;
                $direct_word_lookup[$word_id] = true;
            } elseif ($post_type === $prompt_card_post_type) {
                $word_id = (int) ($prompt_card_answer_ids[$item_id] ?? 0);
            }

            if ($word_id > 0) {
                $word_lookup[$word_id] = true;
            }
        }

        $word_ids_by_category[$category_id] = array_values(array_map('intval', array_keys($word_lookup)));
        $direct_word_ids_by_category[$category_id] = array_values(array_map('intval', array_keys($direct_word_lookup)));
    }

    if ($cache_key !== '') {
        $payload = [
            '__ll_user_progress_analytics_word_ids_cache_format' => 2,
            'word_ids_by_category' => $word_ids_by_category,
            'direct_word_ids_by_category' => $direct_word_ids_by_category,
        ];
        $request_cache[$cache_key] = [
            'word_ids_by_category' => $word_ids_by_category,
            'direct_word_ids_by_category' => $direct_word_ids_by_category,
        ];
        wp_cache_set($cache_key, $payload, $cache_group, $cache_ttl);
        set_transient($cache_key, $payload, $cache_ttl);
        do_action('ll_tools_user_progress_analytics_word_ids_cache_status', 'store', $cache_key, $category_ids, $wordset_id);
    }

    return $word_ids_by_category;
}

function ll_tools_user_progress_category_quiz_config_map(array $category_ids, int $wordset_id, array $category_rows = []): array {
    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));
    if (empty($category_ids)) {
        return [];
    }

    // The analytics catalog already resolved effective presentation, including
    // wordset overrides and low-count fallbacks. Reuse those exact types instead
    // of recounting and hydrating every category again for gender statistics.
    $configs = [];
    $requested_categories = array_fill_keys($category_ids, true);
    foreach ($category_rows as $row) {
        $category_id = is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        if (isset($requested_categories[$category_id])
            && !empty($row['prompt_type']) && !empty($row['option_type'])) {
            $configs[$category_id] = $row;
        }
    }
    $missing_category_ids = array_values(array_diff($category_ids, array_keys($configs)));
    if (empty($missing_category_ids)) {
        return $configs;
    }

    $terms = get_terms([
        'taxonomy' => 'word-category',
        'hide_empty' => false,
        'include' => $missing_category_ids,
    ]);
    if (is_wp_error($terms) || empty($terms)) {
        return $configs;
    }

    $wordset_ids = $wordset_id > 0 ? [$wordset_id] : [];
    $min_word_count = (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ);
    foreach ($terms as $term) {
        if (!($term instanceof WP_Term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? (array) ll_tools_get_category_quiz_config($term)
            : ['prompt_type' => 'audio', 'option_type' => 'image'];
        if (function_exists('ll_tools_resolve_effective_category_quiz_config')) {
            $config = (array) ll_tools_resolve_effective_category_quiz_config($term, $min_word_count, $wordset_ids);
        }
        $configs[(int) $term->term_id] = $config;
    }

    return $configs;
}

/**
 * Cache key for the lightweight presentation map used by selection launches.
 *
 * The Progress page already builds the authoritative effective category
 * catalog. Persisting only the planner fields here lets a later Learning click
 * reuse that work with one cache read instead of repeating count/aspect work
 * for every category in a large wordset.
 */
function ll_tools_user_progress_selection_category_payload_cache_key(int $wordset_id): string {
    $wordset_id = max(0, $wordset_id);
    $category_epoch = function_exists('ll_tools_get_category_cache_epoch')
        ? max(1, (int) ll_tools_get_category_cache_epoch())
        : 1;
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $quiz_content_epoch = function_exists('ll_tools_get_quiz_content_cache_epoch')
        ? (string) ll_tools_get_quiz_content_cache_epoch($wordset_id > 0 ? [$wordset_id] : [])
        : 'qce-unavailable';
    $min_word_count = defined('LL_TOOLS_MIN_WORDS_PER_QUIZ')
        ? (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ)
        : 0;

    return 'll_up_sel_cat_' . md5(wp_json_encode([
        // Bump this schema deliberately when the stored planner row contract
        // changes. Routine releases must keep this user-invariant aggregate warm.
        'schema' => 4,
        'wordset_id' => $wordset_id,
        'category_epoch' => $category_epoch,
        'wordset_epoch' => $wordset_epoch,
        'quiz_content_epoch' => $quiz_content_epoch,
        'min_word_count' => max(0, $min_word_count),
    ]));
}

/**
 * Keep only fields consumed by the bounded Learning compatibility planner.
 *
 * @param array<int,array<string,mixed>> $category_rows
 * @return array<int,array<string,mixed>>
 */
function ll_tools_user_progress_normalize_selection_category_payload_rows(array $category_rows): array {
    $payload = [];
    foreach ($category_rows as $category_key => $category_row) {
        if (!is_array($category_row)) {
            continue;
        }
        $category_id = (int) ($category_row['id'] ?? $category_key);
        if ($category_id <= 0) {
            continue;
        }
        $aspect_bucket = trim((string) ($category_row['aspect_bucket'] ?? ''));
        $payload[$category_id] = [
            'id' => $category_id,
            'mode' => (string) ($category_row['mode'] ?? ($category_row['option_type'] ?? 'image')),
            'prompt_type' => (string) ($category_row['prompt_type'] ?? 'audio'),
            'option_type' => (string) ($category_row['option_type'] ?? ($category_row['mode'] ?? 'image')),
            'learning_prompt_type' => (string) ($category_row['learning_prompt_type'] ?? ''),
            'learning_option_type' => (string) ($category_row['learning_option_type'] ?? ''),
            'learning_supported' => !array_key_exists('learning_supported', $category_row)
                || !empty($category_row['learning_supported']),
            'self_check_supported' => !array_key_exists('self_check_supported', $category_row)
                || !empty($category_row['self_check_supported']),
            'gender_supported' => !empty($category_row['gender_supported']),
            'sign_language_mode' => !empty($category_row['sign_language_mode']),
            'aspect_bucket' => $aspect_bucket !== '' ? $aspect_bucket : 'no-image',
        ];
    }

    return $payload;
}

/**
 * Read the aggregate presentation cache without triggering per-category work.
 *
 * @return array{payload:array<int,array<string,mixed>>,category_versions:array<int,int>,aspect_versions:array<int,int>}|null
 */
function ll_tools_user_progress_get_cached_selection_category_payload(int $wordset_id): ?array {
    $cache_key = ll_tools_user_progress_selection_category_payload_cache_key($wordset_id);
    $cache_group = 'll_tools_user_progress';
    $cached = wp_cache_get($cache_key, $cache_group);
    if ($cached === false) {
        $cached = get_transient($cache_key);
    }
    if (
        !is_array($cached)
        || (int) ($cached['__ll_selection_category_payload_cache_format'] ?? 0) !== 2
        || !isset($cached['payload'])
        || !is_array($cached['payload'])
        || !isset($cached['category_versions'])
        || !is_array($cached['category_versions'])
        || !isset($cached['aspect_versions'])
        || !is_array($cached['aspect_versions'])
    ) {
        return null;
    }

    $payload = ll_tools_user_progress_normalize_selection_category_payload_rows($cached['payload']);
    $category_versions = [];
    foreach ($cached['category_versions'] as $category_id => $version) {
        $category_id = (int) $category_id;
        if ($category_id > 0) {
            $category_versions[$category_id] = max(1, (int) $version);
        }
    }
    $aspect_versions = [];
    foreach ($cached['aspect_versions'] as $category_id => $version) {
        $category_id = (int) $category_id;
        if ($category_id > 0) {
            $aspect_versions[$category_id] = max(1, (int) $version);
        }
    }

    return [
        'payload' => $payload,
        'category_versions' => $category_versions,
        'aspect_versions' => $aspect_versions,
    ];
}

/**
 * Merge authoritative effective category rows into the aggregate planner cache.
 *
 * @param array<int,array<string,mixed>> $category_rows
 */
function ll_tools_user_progress_prime_selection_category_payload_cache(int $wordset_id, array $category_rows): void {
    global $wpdb;

    $normalized = ll_tools_user_progress_normalize_selection_category_payload_rows($category_rows);
    if ($wordset_id <= 0 || empty($normalized)) {
        return;
    }

    $wpdb->last_error = '';
    $cached = ll_tools_user_progress_get_cached_selection_category_payload($wordset_id);
    if ($wpdb->last_error !== '') {
        return;
    }
    $cached_payload = is_array($cached) ? (array) ($cached['payload'] ?? []) : [];
    $category_versions = is_array($cached) ? (array) ($cached['category_versions'] ?? []) : [];
    $aspect_versions = is_array($cached) ? (array) ($cached['aspect_versions'] ?? []) : [];
    $normalized_category_ids = array_values(array_map('intval', array_keys($normalized)));
    $wpdb->last_error = '';
    $normalized_category_versions = function_exists('ll_tools_get_category_cache_versions')
        ? ll_tools_get_category_cache_versions($normalized_category_ids)
        : array_fill_keys($normalized_category_ids, 1);
    if ($wpdb->last_error !== '') {
        return;
    }
    $wpdb->last_error = '';
    $normalized_aspect_versions = function_exists('ll_tools_get_category_aspect_cache_versions')
        ? ll_tools_get_category_aspect_cache_versions($normalized_category_ids)
        : array_fill_keys($normalized_category_ids, 1);
    if ($wpdb->last_error !== '') {
        return;
    }

    $payload = array_replace($cached_payload, $normalized);
    foreach ($normalized_category_ids as $category_id) {
        $category_versions[$category_id] = max(1, (int) ($normalized_category_versions[$category_id] ?? 1));
        $aspect_versions[$category_id] = max(1, (int) ($normalized_aspect_versions[$category_id] ?? 1));
    }
    $cache_key = ll_tools_user_progress_selection_category_payload_cache_key($wordset_id);
    $cache_group = 'll_tools_user_progress';
    $cache_ttl = HOUR_IN_SECONDS;
    $cache_value = [
        '__ll_selection_category_payload_cache_format' => 2,
        'payload' => $payload,
        'category_versions' => $category_versions,
        'aspect_versions' => $aspect_versions,
    ];
    // Persistence is an optimization for the next launch. A write failure must
    // not poison the authoritative rows already resolved for this request.
    $wpdb->last_error = '';
    wp_cache_set($cache_key, $cache_value, $cache_group, $cache_ttl);
    set_transient($cache_key, $cache_value, $cache_ttl);
    $cache_write_failed = ($wpdb->last_error !== '');
    $wpdb->last_error = '';
    do_action(
        'll_tools_user_progress_selection_category_payload_cache_status',
        $cache_write_failed ? 'store_failed' : 'store',
        $cache_key,
        $wordset_id,
        count($normalized)
    );
}

/**
 * Build only the presentation metadata needed by the bounded launch planner.
 * Unlike the learner category catalog, this does not hydrate previews, media,
 * labels, URLs, or per-category content counts.
 *
 * @param int[] $category_ids
 * @return array<int,array<string,mixed>>
 */
function ll_tools_user_progress_selection_category_payload_map(
    array $category_ids,
    int $wordset_id,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $category_ids = ll_tools_user_progress_normalize_positive_ids($category_ids);
    if (empty($category_ids)) {
        return [];
    }

    $wpdb->last_error = '';
    $cached = ll_tools_user_progress_get_cached_selection_category_payload($wordset_id);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $cached_payload = is_array($cached) ? (array) ($cached['payload'] ?? []) : [];
    $cached_versions = is_array($cached) ? (array) ($cached['category_versions'] ?? []) : [];
    $cached_aspect_versions = is_array($cached) ? (array) ($cached['aspect_versions'] ?? []) : [];
    $wpdb->last_error = '';
    $current_versions = function_exists('ll_tools_get_category_cache_versions')
        ? ll_tools_get_category_cache_versions($category_ids)
        : array_fill_keys($category_ids, 1);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $wpdb->last_error = '';
    $current_aspect_versions = function_exists('ll_tools_get_category_aspect_cache_versions')
        ? ll_tools_get_category_aspect_cache_versions($category_ids)
        : array_fill_keys($category_ids, 1);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $payload = [];
    $missing_category_ids = [];
    foreach ($category_ids as $category_id) {
        $current_version = max(1, (int) ($current_versions[$category_id] ?? 1));
        $cached_version = max(0, (int) ($cached_versions[$category_id] ?? 0));
        $current_aspect_version = max(1, (int) ($current_aspect_versions[$category_id] ?? 1));
        $cached_aspect_version = max(0, (int) ($cached_aspect_versions[$category_id] ?? 0));
        if (
            isset($cached_payload[$category_id])
            && $cached_version === $current_version
            && $cached_aspect_version === $current_aspect_version
        ) {
            $payload[$category_id] = $cached_payload[$category_id];
        } else {
            $missing_category_ids[] = $category_id;
        }
    }

    $cache_key = ll_tools_user_progress_selection_category_payload_cache_key($wordset_id);
    if (empty($missing_category_ids)) {
        do_action(
            'll_tools_user_progress_selection_category_payload_cache_status',
            'hit',
            $cache_key,
            $wordset_id,
            count($category_ids)
        );
        return $payload;
    }
    do_action(
        'll_tools_user_progress_selection_category_payload_cache_status',
        empty($payload) ? 'miss' : 'partial_hit',
        $cache_key,
        $wordset_id,
        count($missing_category_ids)
    );

    $wpdb->last_error = '';
    $terms = get_terms([
        'taxonomy' => 'word-category',
        'hide_empty' => false,
        'include' => $missing_category_ids,
    ]);
    if (is_wp_error($terms) || $wpdb->last_error !== '') {
        $complete = false;
        return [];
    }

    $terms_by_id = [];
    foreach ((array) $terms as $term) {
        if ($term instanceof WP_Term && (int) $term->term_id > 0) {
            $terms_by_id[(int) $term->term_id] = $term;
        }
    }

    $wordset_ids = $wordset_id > 0 ? [$wordset_id] : [];
    $min_word_count = (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ);
    $resolved_payload = [];
    foreach ($missing_category_ids as $category_id) {
        if (!isset($terms_by_id[$category_id])) {
            continue;
        }
        do_action('ll_tools_user_progress_selection_category_payload_resolve', $category_id, $wordset_id);
        $term = $terms_by_id[$category_id];
        $config_complete = true;
        $wpdb->last_error = '';
        if (function_exists('ll_tools_resolve_effective_category_quiz_config')) {
            $config = (array) ll_tools_resolve_effective_category_quiz_config(
                $term,
                $min_word_count,
                $wordset_ids,
                $config_complete
            );
        } elseif (function_exists('ll_tools_get_category_quiz_config')) {
            $config = (array) ll_tools_get_category_quiz_config($term, $config_complete);
        } else {
            $config = [
                'prompt_type' => 'audio',
                'option_type' => 'image',
                'learning_supported' => true,
                'self_check_supported' => true,
            ];
        }
        if (
            !function_exists('ll_tools_resolve_effective_category_quiz_config')
            && $config_complete
            && function_exists('ll_tools_apply_wordset_quiz_presentation_overrides')
        ) {
            $presentation_complete = true;
            $config = (array) ll_tools_apply_wordset_quiz_presentation_overrides(
                $config,
                $wordset_ids,
                $presentation_complete
            );
            $config_complete = $config_complete && $presentation_complete;
        }
        if (!$config_complete || $wpdb->last_error !== '') {
            $complete = false;
            return [];
        }

        $aspect_bucket = function_exists('ll_tools_get_category_aspect_bucket_key')
            ? (string) ll_tools_get_category_aspect_bucket_key($category_id)
            : 'no-image';
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if ($aspect_bucket === '') {
            $aspect_bucket = 'no-image';
        }

        $resolved_payload[$category_id] = [
            'id' => $category_id,
            'mode' => (string) ($config['option_type'] ?? 'image'),
            'prompt_type' => (string) ($config['prompt_type'] ?? 'audio'),
            'option_type' => (string) ($config['option_type'] ?? 'image'),
            'learning_prompt_type' => (string) ($config['learning_prompt_type'] ?? ''),
            'learning_option_type' => (string) ($config['learning_option_type'] ?? ''),
            'learning_supported' => !array_key_exists('learning_supported', $config) || !empty($config['learning_supported']),
            'self_check_supported' => !array_key_exists('self_check_supported', $config) || !empty($config['self_check_supported']),
            'gender_supported' => !empty($config['gender_supported']),
            'sign_language_mode' => !empty($config['sign_language_mode']),
            'aspect_bucket' => $aspect_bucket,
        ];
    }

    if (!empty($resolved_payload)) {
        ll_tools_user_progress_prime_selection_category_payload_cache($wordset_id, $resolved_payload);
        $payload = array_replace($payload, $resolved_payload);
    }

    $ordered_payload = [];
    foreach ($category_ids as $category_id) {
        if (isset($payload[$category_id]) && is_array($payload[$category_id])) {
            $ordered_payload[$category_id] = $payload[$category_id];
        }
    }

    return $ordered_payload;
}

function ll_tools_user_progress_get_word_gender_meta_map(
    array $word_ids,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $map = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT gender_meta.post_id, gender_meta.meta_value
                FROM {$wpdb->postmeta} AS gender_meta
                WHERE gender_meta.meta_key = %s
                  AND gender_meta.post_id IN ({$placeholders})
                  AND gender_meta.meta_id = (
                      SELECT MIN(first_gender.meta_id)
                      FROM {$wpdb->postmeta} AS first_gender
                      WHERE first_gender.post_id = gender_meta.post_id
                        AND first_gender.meta_key = 'll_grammatical_gender'
                  )
                ",
                array_merge(['ll_grammatical_gender'], $chunk)
            ),
            ARRAY_A
        );
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        foreach ((array) $rows as $row) {
            $word_id = isset($row['post_id']) ? (int) $row['post_id'] : 0;
            if ($word_id > 0) {
                $map[$word_id] = trim((string) ($row['meta_value'] ?? ''));
            }
        }
    }

    return $map;
}

function ll_tools_user_progress_get_word_image_url_map(array $word_ids, string $size = 'thumbnail'): array {
    global $wpdb;

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $attachment_ids_by_word = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $linked_rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT linked.post_id AS word_id, image_thumb.meta_value AS attachment_id
                FROM {$wpdb->postmeta} linked
                INNER JOIN {$wpdb->posts} image_posts
                    ON image_posts.ID = CAST(linked.meta_value AS UNSIGNED)
                   AND image_posts.post_type = %s
                   AND image_posts.post_status IN ('publish', 'draft', 'pending', 'future', 'private')
                INNER JOIN {$wpdb->postmeta} image_thumb
                    ON image_thumb.post_id = image_posts.ID
                   AND image_thumb.meta_key = %s
                   AND image_thumb.meta_value <> ''
                   AND CAST(image_thumb.meta_value AS UNSIGNED) > 0
                WHERE linked.meta_key = %s
                  AND linked.meta_value <> ''
                  AND CAST(linked.meta_value AS UNSIGNED) > 0
                  AND linked.post_id IN ({$placeholders})
                ",
                array_merge(['word_images', '_thumbnail_id', '_ll_autopicked_image_id'], $chunk)
            ),
            ARRAY_A
        );
        foreach ((array) $linked_rows as $row) {
            $word_id = isset($row['word_id']) ? (int) $row['word_id'] : 0;
            $attachment_id = isset($row['attachment_id']) ? (int) $row['attachment_id'] : 0;
            if ($word_id > 0 && $attachment_id > 0 && empty($attachment_ids_by_word[$word_id])) {
                $attachment_ids_by_word[$word_id] = $attachment_id;
            }
        }

        $word_thumb_rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT post_id AS word_id, meta_value AS attachment_id
                FROM {$wpdb->postmeta}
                WHERE meta_key = %s
                  AND meta_value <> ''
                  AND CAST(meta_value AS UNSIGNED) > 0
                  AND post_id IN ({$placeholders})
                ",
                array_merge(['_thumbnail_id'], $chunk)
            ),
            ARRAY_A
        );
        foreach ((array) $word_thumb_rows as $row) {
            $word_id = isset($row['word_id']) ? (int) $row['word_id'] : 0;
            $attachment_id = isset($row['attachment_id']) ? (int) $row['attachment_id'] : 0;
            if ($word_id > 0 && $attachment_id > 0 && empty($attachment_ids_by_word[$word_id])) {
                $attachment_ids_by_word[$word_id] = $attachment_id;
            }
        }
    }

    $size = sanitize_key($size);
    if ($size === '') {
        $size = 'thumbnail';
    }

    $url_by_attachment = [];
    foreach (array_values(array_unique(array_filter(array_map('intval', $attachment_ids_by_word)))) as $attachment_id) {
        $url = function_exists('ll_tools_get_masked_image_url')
            ? (string) ll_tools_get_masked_image_url($attachment_id, $size)
            : '';
        if ($url === '') {
            $url = (string) (wp_get_attachment_image_url($attachment_id, $size) ?: '');
        }
        if ($url !== '') {
            $url_by_attachment[$attachment_id] = $url;
        }
    }

    $map = [];
    foreach ($attachment_ids_by_word as $word_id => $attachment_id) {
        $attachment_id = (int) $attachment_id;
        if ($attachment_id > 0 && !empty($url_by_attachment[$attachment_id])) {
            $map[(int) $word_id] = (string) $url_by_attachment[$attachment_id];
        }
    }

    return $map;
}

function ll_tools_user_progress_get_word_audio_summary_map(array $word_ids): array {
    global $wpdb;

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $audio_files_by_word = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT
                    p.ID AS audio_id,
                    p.post_parent AS word_id,
                    p.post_author AS post_author,
                    path_meta.meta_value AS audio_path,
                    speaker_meta.meta_value AS speaker_user_id,
                    terms.slug AS recording_type
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} path_meta
                    ON path_meta.post_id = p.ID
                   AND path_meta.meta_key = %s
                   AND path_meta.meta_value <> ''
                LEFT JOIN {$wpdb->postmeta} speaker_meta
                    ON speaker_meta.post_id = p.ID
                   AND speaker_meta.meta_key = %s
                LEFT JOIN (
                    {$wpdb->term_relationships} rel
                    INNER JOIN {$wpdb->term_taxonomy} tax
                        ON tax.term_taxonomy_id = rel.term_taxonomy_id
                       AND tax.taxonomy = %s
                    INNER JOIN {$wpdb->terms} terms
                        ON terms.term_id = tax.term_id
                ) ON rel.object_id = p.ID
                WHERE p.post_type = %s
                  AND p.post_status = %s
                  AND p.post_parent IN ({$placeholders})
                ORDER BY p.post_parent ASC, p.post_date DESC, p.ID DESC
                ",
                array_merge(['audio_file_path', 'speaker_user_id', 'recording_type', 'word_audio', 'publish'], $chunk)
            ),
            ARRAY_A
        );

        foreach ((array) $rows as $row) {
            $word_id = isset($row['word_id']) ? (int) $row['word_id'] : 0;
            $audio_path = trim((string) ($row['audio_path'] ?? ''));
            if ($word_id <= 0 || $audio_path === '') {
                continue;
            }

            $recording_type = sanitize_key((string) ($row['recording_type'] ?? ''));
            if ($recording_type === '') {
                $recording_type = 'unknown';
            }
            $speaker_user_id = isset($row['speaker_user_id']) ? (int) $row['speaker_user_id'] : 0;
            if ($speaker_user_id <= 0) {
                $speaker_user_id = isset($row['post_author']) ? (int) $row['post_author'] : 0;
            }

            if (!isset($audio_files_by_word[$word_id])) {
                $audio_files_by_word[$word_id] = [];
            }
            $audio_files_by_word[$word_id][] = [
                'id' => isset($row['audio_id']) ? (int) $row['audio_id'] : 0,
                'url' => function_exists('ll_tools_resolve_audio_file_url')
                    ? (string) ll_tools_resolve_audio_file_url($audio_path)
                    : ((strpos($audio_path, 'http') === 0) ? $audio_path : site_url($audio_path)),
                'recording_type' => $recording_type,
                'speaker_user_id' => $speaker_user_id,
            ];
        }
    }

    $summary = [];
    foreach ($audio_files_by_word as $word_id => $audio_files) {
        $audio_files = array_values(array_filter((array) $audio_files, static function ($entry): bool {
            return is_array($entry) && !empty($entry['url']);
        }));
        if (empty($audio_files)) {
            continue;
        }

        $audio_entry = ll_tools_user_progress_get_word_audio_entry($audio_files, 0, 0);
        $summary[(int) $word_id] = [
            'audio_url' => (string) ($audio_entry['url'] ?? ''),
            'audio_recording_type' => (string) ($audio_entry['recording_type'] ?? ''),
            'audio_files_count' => count($audio_files),
        ];
    }

    return $summary;
}

function ll_tools_user_progress_empty_gender_analytics(bool $enabled = false): array {
    return [
        'enabled' => $enabled,
        'tracked_word_total' => 0,
        'not_started_words' => 0,
        'level_1_words' => 0,
        'level_2_words' => 0,
        'level_3_words' => 0,
        'categories' => [],
    ];
}

function ll_tools_user_progress_get_vocab_lesson_url_map(int $wordset_id): array {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return [];
    }
    if (
        !defined('LL_TOOLS_VOCAB_LESSON_WORDSET_META')
        || !defined('LL_TOOLS_VOCAB_LESSON_CATEGORY_META')
    ) {
        return [];
    }

    $lesson_ids = get_posts([
        'post_type' => 'll_vocab_lesson',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'meta_query' => [
            [
                'key' => LL_TOOLS_VOCAB_LESSON_WORDSET_META,
                'value' => (string) $wordset_id,
            ],
        ],
    ]);

    // Permalinks and category metadata used to issue three reads per published lesson.
    _prime_post_caches($lesson_ids, false, true);
    $stored_ids = [];
    foreach ($lesson_ids as $lesson_id) {
        $stored_ids[$lesson_id] = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    }
    $effective = ll_tools_wordset_isolation_get_category_id_map_for_wordset($wordset_id, array_values($stored_ids));
    $map = [];
    foreach ((array) $lesson_ids as $lesson_id) {
        $lesson_id = (int) $lesson_id;
        if ($lesson_id <= 0) {
            continue;
        }

        $stored_category_id = $stored_ids[$lesson_id];
        if ($stored_category_id <= 0) {
            continue;
        }

        $category_ids = [$stored_category_id, $effective[$stored_category_id] ?? 0, ll_tools_get_category_isolation_source_id($stored_category_id)];

        $url = (string) get_permalink($lesson_id);
        if ($url === '') {
            continue;
        }

        foreach (array_values(array_unique(array_filter(array_map('intval', (array) $category_ids)))) as $category_id) {
            if ($category_id > 0 && empty($map[$category_id])) {
                $map[$category_id] = $url;
            }
        }
    }

    return $map;
}

function ll_tools_get_user_word_progress_summary_rows(
    int $user_id,
    array $word_ids,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    if (!isset($wpdb) || !($wpdb instanceof wpdb)) {
        $complete = false;
        return [];
    }
    if ($user_id <= 0 || empty($word_ids)) {
        return [];
    }

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $id): bool {
        return $id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $table = ll_tools_user_progress_table_names()['words'];
    $out = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
        $sql = "
            SELECT
                word_id,
                last_seen_at,
                last_mode,
                total_coverage,
                coverage_learning,
                coverage_practice,
                coverage_listening,
                coverage_gender,
                coverage_self_check,
                correct_clean,
                correct_after_retry,
                current_correct_streak,
                mastery_unlocked,
                incorrect,
                lapse_count,
                stage,
                practice_required_recording_types,
                practice_correct_recording_types
            FROM {$table}
            WHERE user_id = %d
              AND word_id IN ({$placeholders})
        ";
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge([$user_id], $chunk)), ARRAY_A);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        foreach ((array) $rows as $row) {
            $wid = isset($row['word_id']) ? (int) $row['word_id'] : 0;
            if ($wid > 0) {
                $out[$wid] = $row;
            }
        }
    }

    if (empty($out)) {
        return [];
    }

    $needs_required_type_resolution = [];
    foreach ($out as $wid => $row) {
        $required_json = (string) ($row['practice_required_recording_types'] ?? '');
        $correct_json = (string) ($row['practice_correct_recording_types'] ?? '');
        $required_types = ll_tools_decode_practice_recording_types($required_json);
        $correct_types = ll_tools_decode_practice_recording_types($correct_json);

        $out[$wid]['practice_required_recording_types_json'] = $required_json;
        $out[$wid]['practice_correct_recording_types_json'] = $correct_json;
        $out[$wid]['practice_required_recording_types'] = $required_types;
        $out[$wid]['practice_correct_recording_types'] = $correct_types;

        if (ll_tools_user_progress_mastery_needs_recording_types($out[$wid])) {
            $needs_required_type_resolution[] = (int) $wid;
        }
    }

    if (!empty($needs_required_type_resolution)) {
        $required_types_complete = true;
        $required_types_map = ll_tools_get_word_practice_recording_types_map(
            $needs_required_type_resolution,
            $required_types_complete
        );
        if (!$required_types_complete) {
            $complete = false;
            return [];
        }
        foreach ($needs_required_type_resolution as $wid) {
            $out[$wid]['practice_required_recording_types_resolved'] = $required_types_map[$wid] ?? [];
        }
    }

    return $out;
}

/**
 * Build the summary-only analytics shape without hydrating per-word display rows.
 *
 * This fast path intentionally handles non-gender wordsets only. Gender
 * aggregates need per-word gender/POS eligibility checks, so the full aggregate
 * loop remains the source of truth for those wordsets.
 *
 * @param int[]               $scope_category_ids
 * @param array<int,array>    $category_lookup
 * @param array<int,int[]>    $category_word_ids
 * @param int[]               $all_word_ids
 * @return array<string,mixed>
 */
function ll_tools_build_user_study_analytics_summary_only_payload(
    int $uid,
    int $scope_wordset_id,
    array $scope_category_ids,
    string $scope_mode,
    array $category_lookup,
    array $category_word_ids,
    array $all_word_ids,
    int $days,
    bool $card_metrics_only = false,
    ?array $curriculum_due = null,
    ?bool &$complete = null
): array {
    $progress_rows = ll_tools_get_user_word_progress_summary_rows($uid, $all_word_ids, $complete);
    if ($curriculum_due !== null && !$complete) { return []; }
    $young_child = ll_tools_is_young_child_profile($uid);
    if (!ll_tools_child_profile_allows_due_review($uid)) {
        $curriculum_due = [];
    } elseif ($curriculum_due === null) {
        $curriculum_due = ll_tools_context_review_daily_flags($uid, $scope_wordset_id, 'progress', $progress_rows, 30, time(), [], $all_word_ids);
    }
    $category_progress = ll_tools_get_user_category_progress($uid);
    $category_url_map = $card_metrics_only ? [] : ll_tools_user_progress_get_vocab_lesson_url_map($scope_wordset_id);
    $progress_modes = ll_tools_progress_modes();
    $all_word_lookup = array_fill_keys($all_word_ids, true);

    $summary_total = count($all_word_ids);
    $summary_mastered = 0;
    $summary_studied = 0;
    $summary_hard = 0;
    $summary_older = 0;
    foreach ($progress_rows as $wid => $progress) {
        $wid = (int) $wid;
        if ($wid <= 0 || empty($all_word_lookup[$wid]) || !is_array($progress)) {
            continue;
        }
        $status = ll_tools_user_progress_word_status($progress);
        if ($status !== 'new') {
            $summary_studied++;
        }
        if ($status === 'mastered') {
            $summary_mastered++;
        }
        if (!$young_child && ll_tools_user_progress_word_is_hard($progress)) {
            $summary_hard++;
        }
        if (isset($curriculum_due[$wid])) {
            $summary_older++;
        }
    }

    $summary_starred = 0;
    $starred_word_ids = function_exists('ll_tools_get_user_study_starred_word_ids')
        ? ll_tools_get_user_study_starred_word_ids($uid)
        : (array) ((function_exists('ll_tools_get_user_study_state') ? ll_tools_get_user_study_state($uid) : [])['starred_word_ids'] ?? []);
    foreach ((array) $starred_word_ids as $starred_id) {
        $sid = (int) $starred_id;
        if ($sid > 0 && !empty($all_word_lookup[$sid])) {
            $summary_starred++;
        }
    }

    $category_stats = [];
    foreach ($scope_category_ids as $cid) {
        $cid = (int) $cid;
        if ($cid <= 0) {
            continue;
        }
        $category_stats[$cid] = [
            'word_count' => isset($category_word_ids[$cid]) && is_array($category_word_ids[$cid]) ? count($category_word_ids[$cid]) : 0,
            'studied_words' => 0,
            'mastered_words' => 0,
            'progress_rows' => 0,
            'last_word_seen' => '',
            'last_word_mode' => '',
            'last_word_mode_seen' => '',
            'mode_floor' => array_fill_keys($progress_modes, null),
        ];
    }

    foreach ($category_word_ids as $cid => $word_ids) {
        $cid = (int) $cid;
        if ($cid <= 0 || !isset($category_stats[$cid])) {
            continue;
        }
        foreach ((array) $word_ids as $wid) {
            $wid = (int) $wid;
            if ($wid <= 0 || !isset($progress_rows[$wid]) || !is_array($progress_rows[$wid])) {
                continue;
            }

            $progress = $progress_rows[$wid];
            $category_stats[$cid]['progress_rows']++;
            $status = ll_tools_user_progress_word_status($progress);
            if ($status !== 'new') {
                $category_stats[$cid]['studied_words']++;
            }
            if ($status === 'mastered') {
                $category_stats[$cid]['mastered_words']++;
            }

            $last_seen_at = isset($progress['last_seen_at']) ? (string) $progress['last_seen_at'] : '';
            if ($last_seen_at !== '') {
                if (
                    (string) $category_stats[$cid]['last_word_seen'] === ''
                    || strcmp($last_seen_at, (string) $category_stats[$cid]['last_word_seen']) > 0
                ) {
                    $category_stats[$cid]['last_word_seen'] = $last_seen_at;
                }
                if (
                    (string) $category_stats[$cid]['last_word_mode_seen'] === ''
                    || strcmp($last_seen_at, (string) $category_stats[$cid]['last_word_mode_seen']) > 0
                ) {
                    $category_stats[$cid]['last_word_mode_seen'] = $last_seen_at;
                    $category_stats[$cid]['last_word_mode'] = isset($progress['last_mode'])
                        ? ll_tools_normalize_progress_mode((string) $progress['last_mode'])
                        : '';
                }
            }

            foreach ($progress_modes as $mode_key) {
                $mode_column = ll_tools_progress_mode_column($mode_key);
                $word_count_for_mode = max(0, (int) ($progress[$mode_column] ?? 0));
                $existing_floor = $category_stats[$cid]['mode_floor'][$mode_key];
                if ($existing_floor === null || $word_count_for_mode < (int) $existing_floor) {
                    $category_stats[$cid]['mode_floor'][$mode_key] = $word_count_for_mode;
                }
            }
        }
    }

    $category_rows = [];
    foreach ($scope_category_ids as $cid) {
        $cid = (int) $cid;
        $cat_meta = isset($category_lookup[$cid]) && is_array($category_lookup[$cid]) ? $category_lookup[$cid] : [];
        $cat_label = isset($cat_meta['translation']) && (string) $cat_meta['translation'] !== ''
            ? (string) $cat_meta['translation']
            : (string) ($cat_meta['name'] ?? '');
        if ($cat_label === '') {
            $cat_label = (string) ll_tools_get_category_display_name($cid);
        }

        $stats = isset($category_stats[$cid]) && is_array($category_stats[$cid])
            ? $category_stats[$cid]
            : [
                'word_count' => 0,
                'studied_words' => 0,
                'mastered_words' => 0,
                'progress_rows' => 0,
                'last_word_seen' => '',
                'last_word_mode' => '',
                'mode_floor' => array_fill_keys($progress_modes, null),
            ];
        $cat_word_total = max(0, (int) ($stats['word_count'] ?? 0));
        $mode_floor_raw = isset($stats['mode_floor']) && is_array($stats['mode_floor'])
            ? $stats['mode_floor']
            : [];
        $has_missing_progress_rows = max(0, (int) ($stats['progress_rows'] ?? 0)) < $cat_word_total;
        $exposure_by_mode = [];
        foreach ($progress_modes as $mode) {
            $exposure_by_mode[$mode] = $has_missing_progress_rows
                ? 0
                : max(0, (int) ($mode_floor_raw[$mode] ?? 0));
        }
        $last_seen_at = isset($category_progress[$cid]) && is_array($category_progress[$cid])
            ? (string) ($category_progress[$cid]['last_seen_at'] ?? '')
            : '';
        if (!empty($stats['last_word_seen']) && ($last_seen_at === '' || strcmp((string) $stats['last_word_seen'], $last_seen_at) > 0)) {
            $last_seen_at = (string) $stats['last_word_seen'];
        }

        $last_mode = !empty($stats['last_word_mode']) ? ll_tools_normalize_progress_mode((string) $stats['last_word_mode']) : '';
        if ($last_mode === '' && isset($category_progress[$cid]) && is_array($category_progress[$cid])) {
            $last_mode = ll_tools_normalize_progress_mode((string) ($category_progress[$cid]['last_mode'] ?? ''));
        }
        if ($last_mode === '') {
            $last_mode = 'practice';
        }

        $cat_studied = max(0, (int) ($stats['studied_words'] ?? 0));
        $category_rows[] = [
            'id' => $cid,
            'label' => $cat_label,
            'url' => (string) ($category_url_map[$cid] ?? ''),
            'word_count' => $cat_word_total,
            'studied_words' => $cat_studied,
            'mastered_words' => max(0, (int) ($stats['mastered_words'] ?? 0)),
            'new_words' => max(0, $cat_word_total - $cat_studied),
            'exposure_total' => array_sum($exposure_by_mode),
            'exposure_by_mode' => $exposure_by_mode,
            'last_mode' => $last_mode,
            'last_seen_at' => $last_seen_at,
            'gender_progress' => [
                'tracked_word_total' => 0,
                'not_started_words' => 0,
                'level_1_words' => 0,
                'level_2_words' => 0,
                'level_3_words' => 0,
                'last_seen_at' => '',
            ],
        ];
    }

    usort($category_rows, function ($left, $right) {
        if (function_exists('ll_tools_locale_compare_strings')) {
            return ll_tools_locale_compare_strings((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
        }
        return strcasecmp((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
    });

    return [
        'scope' => [
            'wordset_id' => $scope_wordset_id,
            'category_ids' => $scope_category_ids,
            'category_count' => count($scope_category_ids),
            'mode' => $scope_mode,
        ],
        'summary' => [
            'total_words' => $summary_total,
            'mastered_words' => $summary_mastered,
            'studied_words' => $summary_studied,
            'new_words' => max(0, $summary_total - $summary_studied),
            'hard_words' => $summary_hard,
            'older_words' => $summary_older,
            'starred_words' => $summary_starred,
        ],
        'daily_activity' => $card_metrics_only ? [] : ll_tools_user_study_daily_activity_series($uid, $scope_wordset_id, $scope_category_ids, $days),
        'gender_progress' => ll_tools_user_progress_empty_gender_analytics(false),
        'categories' => $category_rows,
        'words' => [],
        'words_omitted' => true,
        'words_pagination' => [
            'enabled' => false,
            'total' => $summary_total,
            'offset' => 0,
            'limit' => 0,
            'loaded' => 0,
            'next_offset' => null,
            'has_more' => false,
        ],
        'generated_at' => gmdate('c'),
    ];
}

function ll_tools_user_progress_normalize_analytics_filter_list($values, array $allowed = []): array {
    $raw_values = is_array($values) ? $values : [$values];
    $out = [];
    foreach ($raw_values as $raw_value) {
        if (is_array($raw_value)) {
            foreach (ll_tools_user_progress_normalize_analytics_filter_list($raw_value, $allowed) as $nested_value) {
                $out[$nested_value] = $nested_value;
            }
            continue;
        }

        $value = sanitize_key((string) $raw_value);
        if ($value === '') {
            continue;
        }
        if (!empty($allowed) && !in_array($value, $allowed, true)) {
            continue;
        }
        $out[$value] = $value;
    }

    return array_values($out);
}

function ll_tools_user_progress_normalize_analytics_range_filter_list($values, array $allowed_literals = []): array {
    $raw_values = is_array($values) ? $values : [$values];
    $out = [];
    foreach ($raw_values as $raw_value) {
        if (is_array($raw_value)) {
            foreach (ll_tools_user_progress_normalize_analytics_range_filter_list($raw_value, $allowed_literals) as $nested_value) {
                $out[$nested_value] = $nested_value;
            }
            continue;
        }

        $value = trim((string) $raw_value);
        if ($value === '') {
            continue;
        }
        $literal = sanitize_key($value);
        if ($literal !== '' && in_array($literal, $allowed_literals, true)) {
            $out[$literal] = $literal;
            continue;
        }
        if (preg_match('/^\d+:\d+$/', $value) === 1) {
            $out[$value] = $value;
        }
    }

    return array_values($out);
}

function ll_tools_user_progress_normalize_analytics_word_filter(array $options): array {
    $raw_filter = [];
    if (isset($options['word_filter']) && is_array($options['word_filter'])) {
        $raw_filter = $options['word_filter'];
    }

    $summary = sanitize_key((string) ($raw_filter['summary'] ?? ''));
    if (!in_array($summary, ['mastered', 'studied', 'new', 'starred', 'hard', 'older'], true)) {
        $summary = '';
    }

    $column_filters = (isset($raw_filter['column_filters']) && is_array($raw_filter['column_filters']))
        ? $raw_filter['column_filters']
        : [];

    $filter = [
        'summary' => $summary,
        'search' => trim(sanitize_text_field((string) ($raw_filter['search'] ?? ''))),
        'category_ids' => array_values(array_filter(array_map('intval', (array) ($raw_filter['category_ids'] ?? [])), static function (int $id): bool {
            return $id > 0;
        })),
        'column_filters' => [
            'star' => ll_tools_user_progress_normalize_analytics_filter_list($column_filters['star'] ?? [], ['starred', 'unstarred']),
            'status' => ll_tools_user_progress_normalize_analytics_filter_list($column_filters['status'] ?? [], ['mastered', 'studied', 'new']),
            'part_of_speech' => ll_tools_user_progress_normalize_analytics_filter_list($column_filters['part_of_speech'] ?? []),
            'last' => ll_tools_user_progress_normalize_analytics_filter_list($column_filters['last'] ?? [], ['24h', '7d', '30d', 'older', 'never']),
            'difficulty' => ll_tools_user_progress_normalize_analytics_range_filter_list($column_filters['difficulty'] ?? [], ['hard']),
            'seen' => ll_tools_user_progress_normalize_analytics_range_filter_list($column_filters['seen'] ?? []),
            'wrong' => ll_tools_user_progress_normalize_analytics_range_filter_list($column_filters['wrong'] ?? []),
        ],
    ];

    $filter['category_ids'] = array_values(array_unique($filter['category_ids']));

    return $filter;
}

function ll_tools_user_progress_analytics_word_filter_is_active(array $filter): bool {
    if ((string) ($filter['summary'] ?? '') !== '' || (string) ($filter['search'] ?? '') !== '') {
        return true;
    }
    if (!empty($filter['category_ids'])) {
        return true;
    }

    foreach ((array) ($filter['column_filters'] ?? []) as $values) {
        if (!empty($values)) {
            return true;
        }
    }

    return false;
}

function ll_tools_user_progress_parse_analytics_range_filter(string $value): ?array {
    if (preg_match('/^(\d+):(\d+)$/', trim($value), $matches) !== 1) {
        return null;
    }

    $left = max(0, (int) $matches[1]);
    $right = max(0, (int) $matches[2]);

    return [
        'min' => min($left, $right),
        'max' => max($left, $right),
    ];
}

function ll_tools_user_progress_value_matches_analytics_ranges(int $value, array $ranges): bool {
    if (empty($ranges)) {
        return true;
    }

    $normalized_value = max(0, $value);
    foreach ($ranges as $range_value) {
        $range = ll_tools_user_progress_parse_analytics_range_filter((string) $range_value);
        if (!$range) {
            continue;
        }
        if ($normalized_value >= $range['min'] && $normalized_value <= $range['max']) {
            return true;
        }
    }

    return false;
}

function ll_tools_user_progress_last_seen_matches_analytics_filter(string $last_seen_at, string $filter): bool {
    $key = sanitize_key($filter);
    $last_seen_at = trim($last_seen_at);
    $timestamp = $last_seen_at !== '' ? strtotime($last_seen_at . ' UTC') : false;
    if ($key === 'never') {
        return !$timestamp;
    }
    if (!$timestamp) {
        return false;
    }

    $age_seconds = max(0, time() - (int) $timestamp);
    if ($key === '24h') {
        return $age_seconds <= DAY_IN_SECONDS;
    }
    if ($key === '7d') {
        return $age_seconds <= 7 * DAY_IN_SECONDS;
    }
    if ($key === '30d') {
        return $age_seconds <= 30 * DAY_IN_SECONDS;
    }
    if ($key === 'older') {
        return $age_seconds > 30 * DAY_IN_SECONDS;
    }

    return true;
}

function ll_tools_user_progress_filter_analytics_word_ids_by_search(array $word_ids, string $search): array {
    global $wpdb;

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $id): bool {
        return $id > 0;
    })));
    $search = trim($search);
    if (empty($word_ids) || $search === '') {
        return $word_ids;
    }

    $matched = [];
    $like = '%' . $wpdb->esc_like($search) . '%';
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $sql = "
            SELECT DISTINCT p.ID
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm_translation
                ON pm_translation.post_id = p.ID
                AND pm_translation.meta_key = 'word_translation'
            LEFT JOIN {$wpdb->postmeta} pm_meaning
                ON pm_meaning.post_id = p.ID
                AND pm_meaning.meta_key = 'word_english_meaning'
            WHERE p.ID IN ({$placeholders})
                AND (
                    p.post_title LIKE %s
                    OR pm_translation.meta_value LIKE %s
                    OR pm_meaning.meta_value LIKE %s
                )
        ";
        $prepared = $wpdb->prepare($sql, array_merge($chunk, [$like, $like, $like]));
        foreach ((array) $wpdb->get_col($prepared) as $matched_id) {
            $matched[(int) $matched_id] = true;
        }

        if (function_exists('ll_tools_any_text_matches_search')) {
            $unmatched_ids = array_values(array_filter($chunk, static function (int $word_id) use ($matched): bool {
                return empty($matched[$word_id]);
            }));
            if (!empty($unmatched_ids)) {
                $fallback_placeholders = implode(',', array_fill(0, count($unmatched_ids), '%d'));
                $fallback_sql = "
                    SELECT
                        p.ID,
                        p.post_title,
                        pm_translation.meta_value AS translation_value,
                        pm_meaning.meta_value AS meaning_value
                    FROM {$wpdb->posts} p
                    LEFT JOIN {$wpdb->postmeta} pm_translation
                        ON pm_translation.post_id = p.ID
                        AND pm_translation.meta_key = 'word_translation'
                    LEFT JOIN {$wpdb->postmeta} pm_meaning
                        ON pm_meaning.post_id = p.ID
                        AND pm_meaning.meta_key = 'word_english_meaning'
                    WHERE p.ID IN ({$fallback_placeholders})
                ";
                $fallback_prepared = $wpdb->prepare($fallback_sql, $unmatched_ids);
                foreach ((array) $wpdb->get_results($fallback_prepared, ARRAY_A) as $row) {
                    $word_id = (int) ($row['ID'] ?? 0);
                    if ($word_id <= 0) {
                        continue;
                    }
                    if (ll_tools_any_text_matches_search([
                        (string) ($row['post_title'] ?? ''),
                        (string) ($row['translation_value'] ?? ''),
                        (string) ($row['meaning_value'] ?? ''),
                    ], $search)) {
                        $matched[$word_id] = true;
                    }
                }
            }
        }
    }

    return array_values(array_filter($word_ids, static function (int $word_id) use ($matched): bool {
        return !empty($matched[$word_id]);
    }));
}

function ll_tools_user_progress_analytics_word_matches_filter(
    int $word_id,
    array $progress,
    array $word_category_ids,
    array $filter,
    array $starred_lookup,
    array $part_of_speech_by_word,
    array $search_matched_lookup
): bool {
    $summary = sanitize_key((string) ($filter['summary'] ?? ''));
    $column_filters = (isset($filter['column_filters']) && is_array($filter['column_filters']))
        ? $filter['column_filters']
        : [];
    $status = ll_tools_user_progress_word_status($progress);
    $is_starred = !empty($starred_lookup[$word_id]);
    $is_hard = ll_tools_user_progress_word_is_hard($progress);

    if ($summary === 'mastered' && $status !== 'mastered') {
        return false;
    }
    if ($summary === 'studied' && $status !== 'studied') {
        return false;
    }
    if ($summary === 'new' && $status !== 'new') {
        return false;
    }
    if ($summary === 'starred' && !$is_starred) {
        return false;
    }
    if ($summary === 'hard' && !$is_hard) {
        return false;
    }
    if ($summary === 'older' && !($progress['review_due'] ?? ll_tools_context_review_word_due($progress))) {
        return false;
    }

    $category_filter_ids = array_values(array_filter(array_map('intval', (array) ($filter['category_ids'] ?? [])), static function (int $id): bool {
        return $id > 0;
    }));
    if (!empty($category_filter_ids) && empty(array_intersect($category_filter_ids, $word_category_ids))) {
        return false;
    }

    $star_filters = (array) ($column_filters['star'] ?? []);
    if (!empty($star_filters)) {
        $matches_star_filter = (in_array('starred', $star_filters, true) && $is_starred)
            || (in_array('unstarred', $star_filters, true) && !$is_starred);
        if (!$matches_star_filter) {
            return false;
        }
    }

    $status_filters = (array) ($column_filters['status'] ?? []);
    if (!empty($status_filters) && !in_array($status, $status_filters, true)) {
        return false;
    }

    $part_of_speech_filters = (array) ($column_filters['part_of_speech'] ?? []);
    if (!empty($part_of_speech_filters)) {
        $part_of_speech = isset($part_of_speech_by_word[$word_id]) && is_array($part_of_speech_by_word[$word_id])
            ? $part_of_speech_by_word[$word_id]
            : [];
        $part_of_speech_slug = sanitize_key((string) ($part_of_speech['slug'] ?? ''));
        if ($part_of_speech_slug === '' || !in_array($part_of_speech_slug, $part_of_speech_filters, true)) {
            return false;
        }
    }

    $difficulty_filters = (array) ($column_filters['difficulty'] ?? []);
    if (!empty($difficulty_filters)) {
        $hard_selected = in_array('hard', $difficulty_filters, true);
        $range_filters = array_values(array_filter($difficulty_filters, static function ($value): bool {
            return (string) $value !== 'hard';
        }));
        $difficulty = ll_tools_user_progress_word_difficulty_score($progress);
        $matches_difficulty = ($hard_selected && $is_hard)
            || (!empty($range_filters) && ll_tools_user_progress_value_matches_analytics_ranges($difficulty, $range_filters));
        if (!$matches_difficulty) {
            return false;
        }
    }

    $seen_filters = (array) ($column_filters['seen'] ?? []);
    if (!empty($seen_filters) && !ll_tools_user_progress_value_matches_analytics_ranges(max(0, (int) ($progress['total_coverage'] ?? 0)), $seen_filters)) {
        return false;
    }

    $wrong_filters = (array) ($column_filters['wrong'] ?? []);
    if (!empty($wrong_filters) && !ll_tools_user_progress_value_matches_analytics_ranges(max(0, (int) ($progress['incorrect'] ?? 0)), $wrong_filters)) {
        return false;
    }

    $last_filters = (array) ($column_filters['last'] ?? []);
    if (!empty($last_filters)) {
        $last_seen_at = ll_tools_context_review_last_studied_at($progress);
        $matches_last = false;
        foreach ($last_filters as $last_filter) {
            if (ll_tools_user_progress_last_seen_matches_analytics_filter($last_seen_at, (string) $last_filter)) {
                $matches_last = true;
                break;
            }
        }
        if (!$matches_last) {
            return false;
        }
    }

    $search = trim((string) ($filter['search'] ?? ''));
    if ($search !== '' && empty($search_matched_lookup[$word_id])) {
        return false;
    }

    return true;
}

function ll_tools_user_progress_empty_analytics_word_filter_counts(): array {
    return [
        'category' => [],
        'star' => [
            'starred' => 0,
            'unstarred' => 0,
        ],
        'status' => [
            'mastered' => 0,
            'studied' => 0,
            'new' => 0,
        ],
        'part_of_speech' => [],
        'last' => [
            '24h' => 0,
            '7d' => 0,
            '30d' => 0,
            'older' => 0,
            'never' => 0,
        ],
        'difficulty' => [
            'hard' => 0,
            'frequencies' => [],
        ],
        'seen' => [
            'frequencies' => [],
        ],
        'wrong' => [
            'frequencies' => [],
        ],
    ];
}

function ll_tools_user_progress_analytics_filter_without_key(array $filter, string $exclude_key): array {
    $exclude_key = sanitize_key($exclude_key);
    $next = $filter;

    if ($exclude_key === 'summary') {
        $next['summary'] = '';
    } elseif ($exclude_key === 'category') {
        $next['category_ids'] = [];
    } elseif ($exclude_key !== '') {
        if (!isset($next['column_filters']) || !is_array($next['column_filters'])) {
            $next['column_filters'] = [];
        }
        $next['column_filters'][$exclude_key] = [];
    }

    return $next;
}

function ll_tools_user_progress_add_analytics_frequency(array &$frequencies, int $value): void {
    $key = (string) max(0, $value);
    if (!isset($frequencies[$key])) {
        $frequencies[$key] = [
            'value' => max(0, $value),
            'count' => 0,
        ];
    }
    $frequencies[$key]['count']++;
}

function ll_tools_user_progress_analytics_word_matches_filter_context(
    int $word_id,
    string $exclude_key,
    array $context_filters,
    array $progress_rows,
    array $word_category_ids_lookup,
    array $starred_lookup,
    array $part_of_speech_by_word,
    array $search_matched_lookup
): bool {
    $progress = isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id])
        ? $progress_rows[$word_id]
        : [];
    $word_category_ids = isset($word_category_ids_lookup[$word_id]) && is_array($word_category_ids_lookup[$word_id])
        ? array_values(array_map('intval', $word_category_ids_lookup[$word_id]))
        : [];
    $filter = isset($context_filters[$exclude_key]) && is_array($context_filters[$exclude_key])
        ? $context_filters[$exclude_key]
        : [];

    return ll_tools_user_progress_analytics_word_matches_filter(
        $word_id,
        $progress,
        $word_category_ids,
        $filter,
        $starred_lookup,
        $part_of_speech_by_word,
        $search_matched_lookup
    );
}

function ll_tools_build_user_progress_analytics_word_filter_counts(
    array $word_ids,
    array $progress_rows,
    array $word_category_ids_lookup,
    array $word_filter,
    array $starred_lookup,
    array $part_of_speech_by_word,
    array $search_matched_lookup
): array {
    $counts = ll_tools_user_progress_empty_analytics_word_filter_counts();
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));

    if (empty($word_ids)) {
        return $counts;
    }

    $context_keys = ['category', 'star', 'status', 'part_of_speech', 'last', 'difficulty', 'seen', 'wrong'];
    $context_filters = [];
    foreach ($context_keys as $context_key) {
        $context_filters[$context_key] = ll_tools_user_progress_analytics_filter_without_key($word_filter, $context_key);
    }

    $last_filter_keys = ['24h', '7d', '30d', 'older', 'never'];
    $part_of_speech_counts = [];

    foreach ($word_ids as $word_id) {
        $progress = isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id])
            ? $progress_rows[$word_id]
            : [];
        $word_category_ids = isset($word_category_ids_lookup[$word_id]) && is_array($word_category_ids_lookup[$word_id])
            ? array_values(array_unique(array_filter(array_map('intval', $word_category_ids_lookup[$word_id]), static function (int $category_id): bool {
                return $category_id > 0;
            })))
            : [];
        $status = ll_tools_user_progress_word_status($progress);
        $is_starred = !empty($starred_lookup[$word_id]);
        $is_hard = ll_tools_user_progress_word_is_hard($progress);

        if (ll_tools_user_progress_analytics_word_matches_filter_context($word_id, 'category', $context_filters, $progress_rows, $word_category_ids_lookup, $starred_lookup, $part_of_speech_by_word, $search_matched_lookup)) {
            foreach ($word_category_ids as $category_id) {
                $category_key = (string) $category_id;
                $counts['category'][$category_key] = max(0, (int) ($counts['category'][$category_key] ?? 0)) + 1;
            }
        }

        if (ll_tools_user_progress_analytics_word_matches_filter_context($word_id, 'star', $context_filters, $progress_rows, $word_category_ids_lookup, $starred_lookup, $part_of_speech_by_word, $search_matched_lookup)) {
            $counts['star'][$is_starred ? 'starred' : 'unstarred']++;
        }

        if (ll_tools_user_progress_analytics_word_matches_filter_context($word_id, 'status', $context_filters, $progress_rows, $word_category_ids_lookup, $starred_lookup, $part_of_speech_by_word, $search_matched_lookup)) {
            if (isset($counts['status'][$status])) {
                $counts['status'][$status]++;
            }
        }

        if (ll_tools_user_progress_analytics_word_matches_filter_context($word_id, 'part_of_speech', $context_filters, $progress_rows, $word_category_ids_lookup, $starred_lookup, $part_of_speech_by_word, $search_matched_lookup)) {
            $part_of_speech = isset($part_of_speech_by_word[$word_id]) && is_array($part_of_speech_by_word[$word_id])
                ? $part_of_speech_by_word[$word_id]
                : [];
            $part_of_speech_slug = sanitize_key((string) ($part_of_speech['slug'] ?? ''));
            if ($part_of_speech_slug !== '') {
                if (!isset($part_of_speech_counts[$part_of_speech_slug])) {
                    $label = sanitize_text_field((string) ($part_of_speech['label'] ?? ''));
                    if ($label === '') {
                        $label = ucwords(str_replace(['-', '_'], ' ', $part_of_speech_slug));
                    }
                    $part_of_speech_counts[$part_of_speech_slug] = [
                        'value' => $part_of_speech_slug,
                        'label' => $label,
                        'count' => 0,
                    ];
                }
                $part_of_speech_counts[$part_of_speech_slug]['count']++;
            }
        }

        if (ll_tools_user_progress_analytics_word_matches_filter_context($word_id, 'last', $context_filters, $progress_rows, $word_category_ids_lookup, $starred_lookup, $part_of_speech_by_word, $search_matched_lookup)) {
            $last_seen_at = ll_tools_context_review_last_studied_at($progress);
            foreach ($last_filter_keys as $last_filter_key) {
                if (ll_tools_user_progress_last_seen_matches_analytics_filter($last_seen_at, $last_filter_key)) {
                    $counts['last'][$last_filter_key]++;
                }
            }
        }

        if (ll_tools_user_progress_analytics_word_matches_filter_context($word_id, 'difficulty', $context_filters, $progress_rows, $word_category_ids_lookup, $starred_lookup, $part_of_speech_by_word, $search_matched_lookup)) {
            if ($is_hard) {
                $counts['difficulty']['hard']++;
            } else {
                ll_tools_user_progress_add_analytics_frequency($counts['difficulty']['frequencies'], max(0, ll_tools_user_progress_word_difficulty_score($progress)));
            }
        }

        if (ll_tools_user_progress_analytics_word_matches_filter_context($word_id, 'seen', $context_filters, $progress_rows, $word_category_ids_lookup, $starred_lookup, $part_of_speech_by_word, $search_matched_lookup)) {
            ll_tools_user_progress_add_analytics_frequency($counts['seen']['frequencies'], max(0, (int) ($progress['total_coverage'] ?? 0)));
        }

        if (ll_tools_user_progress_analytics_word_matches_filter_context($word_id, 'wrong', $context_filters, $progress_rows, $word_category_ids_lookup, $starred_lookup, $part_of_speech_by_word, $search_matched_lookup)) {
            ll_tools_user_progress_add_analytics_frequency($counts['wrong']['frequencies'], max(0, (int) ($progress['incorrect'] ?? 0)));
        }
    }

    usort($part_of_speech_counts, static function (array $left, array $right): int {
        if (function_exists('ll_tools_locale_compare_strings')) {
            return ll_tools_locale_compare_strings((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
        }
        return strcasecmp((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
    });
    $counts['part_of_speech'] = array_values($part_of_speech_counts);

    foreach (['difficulty', 'seen', 'wrong'] as $numeric_key) {
        $frequencies = isset($counts[$numeric_key]['frequencies']) && is_array($counts[$numeric_key]['frequencies'])
            ? array_values($counts[$numeric_key]['frequencies'])
            : [];
        usort($frequencies, static function (array $left, array $right): int {
            return ((int) ($left['value'] ?? 0)) <=> ((int) ($right['value'] ?? 0));
        });
        $counts[$numeric_key]['frequencies'] = $frequencies;
    }

    return $counts;
}

/**
 * Build analytics used by learner-facing study surfaces.
 *
 * @return array<string,mixed>
 */
function ll_tools_build_user_study_analytics_payload(
    $user_id = 0,
    $wordset_id = 0,
    $category_ids = [],
    $days = 14,
    bool $include_ignored = false,
    array $options = [],
    ?bool &$complete = null
): array {
    $complete = true;
    $uid = (int) ($user_id ?: get_current_user_id());
    $young_child = ll_tools_is_young_child_profile($uid);
    $allow_due_review = ll_tools_child_profile_allows_due_review($uid);
    $scope_wordset_id = max(0, (int) $wordset_id);
    $gender_enabled = false;
    $summary_only = false;
    if (array_key_exists('summary_only', $options)) {
        $parsed_summary_only = filter_var($options['summary_only'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $summary_only = ($parsed_summary_only === null) ? !empty($options['summary_only']) : (bool) $parsed_summary_only;
    }
    $include_words = true;
    if (array_key_exists('include_words', $options)) {
        $parsed_include_words = filter_var($options['include_words'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $include_words = ($parsed_include_words === null) ? !empty($options['include_words']) : (bool) $parsed_include_words;
    }
    if ($summary_only || $young_child) {
        $include_words = false;
    }
    $include_word_ids = false;
    if (array_key_exists('include_word_ids', $options)) {
        $parsed_include_word_ids = filter_var($options['include_word_ids'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $include_word_ids = ($parsed_include_word_ids === null) ? !empty($options['include_word_ids']) : (bool) $parsed_include_word_ids;
    }
    if ($young_child) { $include_word_ids = false; }
    $selection_ids_only = false;
    if (array_key_exists('selection_ids_only', $options)) {
        $parsed_selection_ids_only = filter_var($options['selection_ids_only'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $selection_ids_only = ($parsed_selection_ids_only === null)
            ? !empty($options['selection_ids_only'])
            : (bool) $parsed_selection_ids_only;
    }
    $selection_ids_only = $selection_ids_only && $include_word_ids && !$include_words;
    $card_metrics_only = $summary_only && empty($include_word_ids) && !empty($options['card_metrics_only']);
    if (!$selection_ids_only && !$card_metrics_only && ll_tools_child_profile_allows_advanced_quizzes($uid)
        && $scope_wordset_id > 0 && function_exists('ll_tools_wordset_has_grammatical_gender')) {
        $gender_enabled = ll_tools_wordset_has_grammatical_gender($scope_wordset_id);
    }
    $include_filter_counts = $include_words;
    $max_word_limit = max(1, (int) apply_filters('ll_tools_user_progress_analytics_word_page_max', 250, $scope_wordset_id));
    $word_limit = array_key_exists('word_limit', $options)
        ? max(0, (int) $options['word_limit'])
        : $max_word_limit;
    if ($include_words) {
        // A missing or zero limit used to hydrate every word in the scope. Treat
        // both as a request for the bounded server default instead.
        $word_limit = ($word_limit > 0)
            ? min($word_limit, $max_word_limit)
            : $max_word_limit;
    } else {
        $word_limit = 0;
    }
    $word_offset = array_key_exists('word_offset', $options)
        ? max(0, (int) $options['word_offset'])
        : 0;
    $word_paging_enabled = $include_words && $word_limit > 0;
    $word_filter = ll_tools_user_progress_normalize_analytics_word_filter($options);
    $word_filter_active = ($include_words || $include_word_ids) && ll_tools_user_progress_analytics_word_filter_is_active($word_filter);
    if ($uid <= 0) {
        return [
            'scope' => [
                'wordset_id' => $scope_wordset_id,
                'category_ids' => [],
                'category_count' => 0,
                'mode' => 'all',
            ],
            'summary' => [
                'total_words' => 0,
                'mastered_words' => 0,
                'studied_words' => 0,
                'new_words' => 0,
                'hard_words' => 0,
                'older_words' => 0,
                'starred_words' => 0,
            ],
            'daily_activity' => [
                'days' => [],
                'max_rounds' => 0,
                'max_events' => 0,
                'window_days' => 0,
            ],
            'gender_progress' => ll_tools_user_progress_empty_gender_analytics($gender_enabled),
            'categories' => [],
            'words' => [],
            'word_ids' => [],
            'word_filter_counts' => ll_tools_user_progress_empty_analytics_word_filter_counts(),
            'words_omitted' => !$include_words,
            'words_pagination' => [
                'enabled' => $word_paging_enabled,
                'total' => 0,
                'unfiltered_total' => 0,
                'filtered' => false,
                'offset' => $word_offset,
                'limit' => $word_limit,
                'loaded' => 0,
                'next_offset' => null,
                'has_more' => false,
            ],
            'generated_at' => gmdate('c'),
        ];
    }

    $goals = ll_tools_get_user_study_goals($uid);
    $word_ids_only_requested_category_ids = $selection_ids_only
        ? ll_tools_user_progress_normalize_positive_ids((array) $category_ids)
        : [];
    $word_ids_only_explicit_scope = $selection_ids_only && !empty($word_ids_only_requested_category_ids);
    if ($word_ids_only_explicit_scope) {
        if (!$include_ignored) {
            $ignored_lookup = array_fill_keys(
                ll_tools_user_progress_normalize_positive_ids((array) ($goals['ignored_category_ids'] ?? [])),
                true
            );
            if (!empty($ignored_lookup)) {
                $word_ids_only_requested_category_ids = array_values(array_filter(
                    $word_ids_only_requested_category_ids,
                    static function (int $category_id) use ($ignored_lookup): bool {
                        return !isset($ignored_lookup[$category_id]);
                    }
                ));
            }
        }
        $categories_payload = array_map(static function (int $category_id): array {
            return ['id' => $category_id];
        }, $word_ids_only_requested_category_ids);
    } else {
        $categories_payload = function_exists('ll_tools_user_study_categories_for_wordset')
            ? ll_tools_user_study_categories_for_wordset($scope_wordset_id)
            : [];
        if (
            !empty($categories_payload)
            && function_exists('ll_tools_user_progress_prime_selection_category_payload_cache')
        ) {
            ll_tools_user_progress_prime_selection_category_payload_cache(
                $scope_wordset_id,
                (array) $categories_payload
            );
        }
    }

    $category_lookup = [];
    foreach ((array) $categories_payload as $cat) {
        if (!is_array($cat)) {
            continue;
        }
        $cid = isset($cat['id']) ? (int) $cat['id'] : 0;
        if ($cid <= 0) {
            continue;
        }
        $category_lookup[$cid] = $cat;
    }

    $requested_scope_category_ids = array_values(array_filter(array_map('intval', (array) $category_ids), function ($id) use ($category_lookup) {
        return $id > 0 && isset($category_lookup[$id]);
    }));

    $scope_category_ids = $word_ids_only_explicit_scope
        ? $word_ids_only_requested_category_ids
        : ll_tools_user_progress_category_ids_in_scope($categories_payload, (array) $category_ids, $goals, $include_ignored);
    $scope_category_ids = array_values(array_diff($scope_category_ids, ll_tools_child_profile_hidden_category_ids($uid)));
    $requested_scope_included = $word_ids_only_explicit_scope
        ? !empty($scope_category_ids)
        : !empty(array_intersect($requested_scope_category_ids, $scope_category_ids));
    $scope_mode = $requested_scope_included ? 'selected' : 'all';

    $membership_complete = true;
    $category_word_ids = ll_tools_user_progress_analytics_word_ids_by_category(
        $scope_category_ids,
        $scope_wordset_id,
        $membership_complete
    );
    if (($selection_ids_only || isset($options['curriculum_due'])) && !$membership_complete) {
        $complete = false;
        return [];
    }
    if ($word_ids_only_explicit_scope) {
        $validated_category_lookup = array_fill_keys(
            ll_tools_user_progress_normalize_positive_ids(array_keys($category_word_ids)),
            true
        );
        $scope_category_ids = array_values(array_filter(
            $scope_category_ids,
            static function (int $category_id) use ($validated_category_lookup): bool {
                return isset($validated_category_lookup[$category_id]);
            }
        ));
        $category_word_ids = ll_tools_user_progress_order_word_ids_by_category($category_word_ids, $scope_category_ids);
        $category_lookup = array_intersect_key($category_lookup, array_fill_keys($scope_category_ids, true));
    } else {
        foreach ($scope_category_ids as $cid) {
            $cid = (int) $cid;
            if ($cid > 0 && !isset($category_word_ids[$cid])) {
                $category_word_ids[$cid] = [];
            }
        }
    }

    $word_lookup = [];
    foreach ($category_word_ids as $word_ids) {
        foreach ((array) $word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id > 0) {
                $word_lookup[$word_id] = true;
            }
        }
    }
    $all_word_ids = array_values(array_filter(array_map('intval', array_keys($word_lookup)), function ($id) {
        return $id > 0;
    }));
    if (ll_tools_child_profile_age_range($uid) !== '') {
        $all_word_ids = ll_tools_child_profile_filter_word_ids($all_word_ids, $uid, $complete);
        if (!$complete) { return []; }
        foreach ($category_word_ids as &$word_ids) {
            $word_ids = array_values(array_intersect($word_ids, $all_word_ids));
        }
        unset($word_ids);
    }
    sort($all_word_ids, SORT_NUMERIC);
    $word_category_ids_lookup = [];
    foreach ($category_word_ids as $cid => $word_ids) {
        $cid = (int) $cid;
        if ($cid <= 0) {
            continue;
        }
        foreach ((array) $word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0) {
                continue;
            }
            if (!isset($word_category_ids_lookup[$word_id]) || !is_array($word_category_ids_lookup[$word_id])) {
                $word_category_ids_lookup[$word_id] = [];
            }
            $word_category_ids_lookup[$word_id][$cid] = $cid;
        }
    }

    if (!$include_words && !$include_word_ids && !$gender_enabled) {
        $summary_payload = ll_tools_build_user_study_analytics_summary_only_payload(
            $uid,
            $scope_wordset_id,
            $scope_category_ids,
            $scope_mode,
            $category_lookup,
            $category_word_ids,
            $all_word_ids,
            (int) $days,
            $card_metrics_only,
            $options['curriculum_due'] ?? null,
            $complete
        );
        if (isset($options['curriculum_due']) && !$complete) { return []; }
        $summary_payload['word_filter_counts'] = ll_tools_user_progress_empty_analytics_word_filter_counts();
        return $summary_payload;
    }

    if ($selection_ids_only) {
        if (!function_exists('ll_tools_get_user_word_progress_summary_rows')) {
            $complete = false;
            return [];
        }
        $progress_rows_complete = true;
        $progress_rows = ll_tools_get_user_word_progress_summary_rows(
            $uid,
            $all_word_ids,
            $progress_rows_complete
        );
        if (!$progress_rows_complete) {
            $complete = false;
            return [];
        }
    } else {
        $progress_rows = ll_tools_get_user_word_progress_rows($uid, $all_word_ids, $progress_rows_complete);
        if (isset($options['curriculum_due']) && !$progress_rows_complete) { $complete = false; return []; }
    }
    // The last-studied column keeps its calendar windows. The review action
    // follows the learner's course intervals and exact practice eligibility.
    $due_lookup = [];
    if ($allow_due_review) {
        $flat_due = ll_tools_context_review_daily_flags($uid, $scope_wordset_id, 'progress', $progress_rows, 30, time(), [], $all_word_ids, $context_complete);
        if (isset($options['curriculum_due']) && !$context_complete) { $complete = false; return []; }
        $due_lookup = $options['curriculum_due'] ?? $flat_due;
    }
    foreach ($progress_rows as $wid => &$row) {
        $row['review_due'] = isset($due_lookup[$wid]);
    }
    unset($row);
    $starred_word_ids = function_exists('ll_tools_get_user_study_starred_word_ids')
        ? ll_tools_get_user_study_starred_word_ids($uid)
        : (array) ((function_exists('ll_tools_get_user_study_state') ? ll_tools_get_user_study_state($uid) : [])['starred_word_ids'] ?? []);
    $starred_lookup = [];
    foreach ((array) $starred_word_ids as $starred_id) {
        $sid = (int) $starred_id;
        if ($sid > 0) {
            $starred_lookup[$sid] = true;
        }
    }

    $ordered_word_ids = $all_word_ids;
    if ($word_paging_enabled && !empty($ordered_word_ids)) {
        usort($ordered_word_ids, static function ($left_id, $right_id) use ($progress_rows): int {
            $left_id = (int) $left_id;
            $right_id = (int) $right_id;
            $left_progress = isset($progress_rows[$left_id]) && is_array($progress_rows[$left_id]) ? $progress_rows[$left_id] : [];
            $right_progress = isset($progress_rows[$right_id]) && is_array($progress_rows[$right_id]) ? $progress_rows[$right_id] : [];
            $left_status = ll_tools_user_progress_word_status($left_progress);
            $right_status = ll_tools_user_progress_word_status($right_progress);
            $left_status_rank = ($left_status === 'new') ? 1 : 0;
            $right_status_rank = ($right_status === 'new') ? 1 : 0;
            if ($left_status_rank !== $right_status_rank) {
                return $left_status_rank <=> $right_status_rank;
            }

            $left_score = ll_tools_user_progress_word_difficulty_score($left_progress);
            $right_score = ll_tools_user_progress_word_difficulty_score($right_progress);
            if ($left_score !== $right_score) {
                return $right_score <=> $left_score;
            }

            $left_incorrect = max(0, (int) ($left_progress['incorrect'] ?? 0));
            $right_incorrect = max(0, (int) ($right_progress['incorrect'] ?? 0));
            if ($left_incorrect !== $right_incorrect) {
                return $right_incorrect <=> $left_incorrect;
            }

            return $left_id <=> $right_id;
        });
    }

    $filter_part_of_speech_by_word = [];
    $search_matched_lookup = [];
    if ($word_filter_active && !empty($ordered_word_ids)) {
        $part_of_speech_filters = (array) ($word_filter['column_filters']['part_of_speech'] ?? []);
        if (!empty($part_of_speech_filters)) {
            $filter_part_of_speech_by_word = ll_tools_get_word_part_of_speech_map($ordered_word_ids);
        }
        $filter_search = trim((string) ($word_filter['search'] ?? ''));
        if ($filter_search !== '') {
            $search_matched_ids = ll_tools_user_progress_filter_analytics_word_ids_by_search($ordered_word_ids, $filter_search);
            $search_matched_lookup = array_fill_keys($search_matched_ids, true);
        }

        $ordered_word_ids = array_values(array_filter($ordered_word_ids, static function ($word_id) use ($progress_rows, $word_category_ids_lookup, $word_filter, $starred_lookup, $filter_part_of_speech_by_word, $search_matched_lookup): bool {
            $word_id = (int) $word_id;
            if ($word_id <= 0) {
                return false;
            }
            $progress = isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id]) ? $progress_rows[$word_id] : [];
            $word_category_ids = isset($word_category_ids_lookup[$word_id]) && is_array($word_category_ids_lookup[$word_id])
                ? array_values(array_map('intval', $word_category_ids_lookup[$word_id]))
                : [];

            return ll_tools_user_progress_analytics_word_matches_filter(
                $word_id,
                $progress,
                $word_category_ids,
                $word_filter,
                $starred_lookup,
                $filter_part_of_speech_by_word,
                $search_matched_lookup
            );
        }));
    }
    $filtered_word_total = count($ordered_word_ids);

    if ($selection_ids_only) {
        $summary_mastered = 0;
        $summary_studied = 0;
        $summary_hard = 0;
        $summary_older = 0;
        $summary_starred = 0;
        foreach ($all_word_ids as $word_id) {
            $word_id = (int) $word_id;
            $progress = isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id])
                ? $progress_rows[$word_id]
                : [];
            if (ll_tools_user_progress_word_is_mastered($progress)) {
                $summary_mastered++;
            }
            if (ll_tools_user_progress_word_is_studied($progress)) {
                $summary_studied++;
            }
            if (ll_tools_user_progress_word_is_hard($progress)) {
                $summary_hard++;
            }
            if ($progress['review_due'] ?? ll_tools_context_review_word_due($progress)) {
                $summary_older++;
            }
            if (isset($starred_lookup[$word_id])) {
                $summary_starred++;
            }
        }
        $unfiltered_word_total = count($all_word_ids);

        return [
            'scope' => [
                'wordset_id' => $scope_wordset_id,
                'category_ids' => $scope_category_ids,
                'category_count' => count($scope_category_ids),
                'mode' => $scope_mode,
            ],
            'summary' => [
                'total_words' => $unfiltered_word_total,
                'mastered_words' => $summary_mastered,
                'studied_words' => $summary_studied,
                'new_words' => max(0, $unfiltered_word_total - $summary_studied),
                'hard_words' => $summary_hard,
                'older_words' => $summary_older,
                'starred_words' => $summary_starred,
            ],
            'daily_activity' => [
                'days' => [],
                'max_rounds' => 0,
                'max_events' => 0,
                'window_days' => 0,
            ],
            'gender_progress' => ll_tools_user_progress_empty_gender_analytics(false),
            'categories' => [],
            'words' => [],
            'word_ids' => array_values(array_map('intval', $ordered_word_ids)),
            'word_filter_counts' => ll_tools_user_progress_empty_analytics_word_filter_counts(),
            'words_omitted' => true,
            'words_pagination' => [
                'enabled' => false,
                'total' => $word_filter_active ? $filtered_word_total : $unfiltered_word_total,
                'unfiltered_total' => $unfiltered_word_total,
                'filtered' => $word_filter_active,
                'offset' => 0,
                'limit' => 0,
                'loaded' => 0,
                'next_offset' => null,
                'has_more' => false,
            ],
            'generated_at' => gmdate('c'),
        ];
    }

    $paged_word_ids = $word_paging_enabled
        ? array_slice($ordered_word_ids, $word_offset, $word_limit)
        : ($word_filter_active ? $ordered_word_ids : $all_word_ids);
    $paged_word_lookup = ($word_paging_enabled || $word_filter_active) ? array_fill_keys($paged_word_ids, true) : [];
    $display_word_ids = $paged_word_ids;

    if ($include_words && !empty($display_word_ids)) {
        update_meta_cache('post', $display_word_ids);
    }

    $needs_gender_maps = (bool) $gender_enabled;
    $display_text_by_word = ($include_words && !empty($display_word_ids) && function_exists('ll_tools_get_word_display_text_map'))
        ? ll_tools_get_word_display_text_map($display_word_ids)
        : [];
    $part_of_speech_ids = ($needs_gender_maps || $include_filter_counts) ? $all_word_ids : $display_word_ids;
    $part_of_speech_by_word = (($include_words || $needs_gender_maps) && !empty($part_of_speech_ids)) ? ll_tools_get_word_part_of_speech_map($part_of_speech_ids) : [];
    if (!empty($filter_part_of_speech_by_word)) {
        $part_of_speech_by_word = array_replace($filter_part_of_speech_by_word, $part_of_speech_by_word);
    }
    $word_filter_counts = $include_filter_counts
        ? ll_tools_build_user_progress_analytics_word_filter_counts(
            $all_word_ids,
            $progress_rows,
            $word_category_ids_lookup,
            $word_filter,
            $starred_lookup,
            $part_of_speech_by_word,
            $search_matched_lookup
        )
        : ll_tools_user_progress_empty_analytics_word_filter_counts();
    $audio_summary_by_word = ($include_words && !empty($display_word_ids)) ? ll_tools_user_progress_get_word_audio_summary_map($display_word_ids) : [];
    $analytics_image_size = $include_words
        ? (string) apply_filters('ll_tools_user_progress_analytics_word_image_size', 'thumbnail')
        : 'thumbnail';
    $image_url_by_word = ($include_words && !empty($display_word_ids)) ? ll_tools_user_progress_get_word_image_url_map($display_word_ids, $analytics_image_size) : [];
    $gender_meta_by_word = $needs_gender_maps ? ll_tools_user_progress_get_word_gender_meta_map($all_word_ids) : [];
    $category_quiz_configs = $needs_gender_maps
        ? ll_tools_user_progress_category_quiz_config_map($scope_category_ids, $scope_wordset_id, $category_lookup)
        : [];
    $needs_audio_presence_map = false;
    $needs_image_presence_map = false;
    if (!$include_words && $needs_gender_maps) {
        foreach ($scope_category_ids as $cid) {
            $quiz_config = isset($category_quiz_configs[$cid]) && is_array($category_quiz_configs[$cid])
                ? $category_quiz_configs[$cid]
                : [];
            $prompt_type = sanitize_key((string) ($quiz_config['prompt_type'] ?? 'audio'));
            $option_type = sanitize_key((string) ($quiz_config['option_type'] ?? 'image'));
            $requires_audio = function_exists('ll_tools_quiz_requires_audio')
                ? ll_tools_quiz_requires_audio(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type)
                : ($prompt_type === 'audio' || in_array($option_type, ['audio', 'text_audio'], true));
            $requires_image = function_exists('ll_tools_quiz_requires_image')
                ? ll_tools_quiz_requires_image(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type)
                : (($prompt_type === 'image') || ($option_type === 'image'));
            $needs_audio_presence_map = $needs_audio_presence_map || (bool) $requires_audio;
            $needs_image_presence_map = $needs_image_presence_map || (bool) $requires_image;
            if ($needs_audio_presence_map && $needs_image_presence_map) {
                break;
            }
        }
    }
    $audio_presence_by_word = ($needs_audio_presence_map && function_exists('ll_tools_get_word_audio_presence_map'))
        ? ll_tools_get_word_audio_presence_map($all_word_ids)
        : [];
    $image_presence_by_word = ($needs_image_presence_map && function_exists('ll_tools_get_word_effective_image_presence_map'))
        ? ll_tools_get_word_effective_image_presence_map($all_word_ids)
        : [];

    $word_map = [];
    foreach ($category_word_ids as $cid => $word_ids) {
        $cid = (int) $cid;
        if ($cid <= 0) {
            continue;
        }

        $quiz_config = isset($category_quiz_configs[$cid]) && is_array($category_quiz_configs[$cid])
            ? $category_quiz_configs[$cid]
            : [];
        foreach ((array) $word_ids as $wid) {
            $wid = (int) $wid;
            if ($wid <= 0) {
                continue;
            }
            $hydrate_word_row = $include_words && ((!$word_paging_enabled && !$word_filter_active) || isset($paged_word_lookup[$wid]));

            if (!isset($word_map[$wid])) {
                $display = ($hydrate_word_row && isset($display_text_by_word[$wid]) && is_array($display_text_by_word[$wid]))
                    ? $display_text_by_word[$wid]
                    : [];
                $title = trim((string) ($display['word_text'] ?? ''));
                if ($hydrate_word_row && $title === '') {
                    $title = trim((string) ($display['raw_title'] ?? get_the_title($wid)));
                }
                $translation = trim((string) ($display['translation_text'] ?? ''));
                $audio_summary = ($hydrate_word_row && isset($audio_summary_by_word[$wid]) && is_array($audio_summary_by_word[$wid]))
                    ? $audio_summary_by_word[$wid]
                    : [];
                $part_of_speech = isset($part_of_speech_by_word[$wid]) && is_array($part_of_speech_by_word[$wid])
                    ? $part_of_speech_by_word[$wid]
                    : [];
                $part_of_speech_slug = sanitize_key((string) ($part_of_speech['slug'] ?? ''));
                $image_url = $hydrate_word_row ? (string) ($image_url_by_word[$wid] ?? '') : '';
                $has_audio = $hydrate_word_row
                    ? (!empty($audio_summary['audio_url']) || !empty($audio_summary['audio_files_count']))
                    : !empty($audio_presence_by_word[$wid]);
                $has_image = $hydrate_word_row
                    ? ($image_url !== '')
                    : !empty($image_presence_by_word[$wid]);

                $word_map[$wid] = [
                    'id' => $wid,
                    'title' => $title,
                    'translation' => $translation,
                    'label' => $title,
                    'image' => $image_url,
                    'audio_url' => (string) ($audio_summary['audio_url'] ?? ''),
                    'audio_recording_type' => (string) ($audio_summary['audio_recording_type'] ?? ''),
                    'audio_files_count' => max(0, (int) ($audio_summary['audio_files_count'] ?? 0)),
                    'preferred_speaker_user_id' => 0,
                    'grammatical_gender' => (string) ($gender_meta_by_word[$wid] ?? ''),
                    'part_of_speech' => $part_of_speech_slug !== '' ? [$part_of_speech_slug] : [],
                    'has_audio' => $has_audio,
                    'has_image' => $has_image,
                    'normalized_grammatical_gender' => '',
                    'gender_marked' => false,
                    'gender_progress_tracked' => false,
                    'gender_eligible' => false,
                    'prompt_blocked' => false,
                    'category_ids' => [],
                ];
            }
            $word_map[$wid]['category_ids'][$cid] = true;

            if ($gender_enabled) {
                $gender_support = ll_tools_get_word_gender_support_snapshot(
                    $word_map[$wid],
                    $scope_wordset_id,
                    [
                        'category_id' => $cid,
                        'wordset_id' => $scope_wordset_id,
                        'quiz_config' => $quiz_config,
                    ]
                );
                if ((string) ($word_map[$wid]['normalized_grammatical_gender'] ?? '') === '' && !empty($gender_support['normalized_gender'])) {
                    $word_map[$wid]['normalized_grammatical_gender'] = (string) $gender_support['normalized_gender'];
                }
                $word_map[$wid]['gender_marked'] = !empty($word_map[$wid]['gender_marked']) || !empty($gender_support['gender_marked']);
                $word_map[$wid]['gender_progress_tracked'] = !empty($word_map[$wid]['gender_progress_tracked']) || !empty($gender_support['gender_progress_tracked']);
                $word_map[$wid]['gender_eligible'] = !empty($word_map[$wid]['gender_eligible']) || !empty($gender_support['gender_eligible']);
            }
        }
    }
    $category_progress = ll_tools_get_user_category_progress($uid);
    $category_url_map = ll_tools_user_progress_get_vocab_lesson_url_map($scope_wordset_id);

    $word_rows = [];
    $summary_total = 0;
    $summary_mastered = 0;
    $summary_studied = 0;
    $summary_hard = 0;
    $summary_starred = 0;
    $summary_older = 0;
    $category_studied_lookup = [];
    $category_mastered_lookup = [];
    $category_last_word_seen = [];
    $category_last_word_mode = [];
    $category_last_word_mode_seen = [];
    $category_mode_floor = [];
    $progress_modes = ll_tools_progress_modes();
    $gender_progress = ll_tools_user_progress_empty_gender_analytics($gender_enabled);
    $gender_category_totals = [];
    $gender_category_last_seen = [];

    foreach ($word_map as $wid => $word) {
        $progress = isset($progress_rows[$wid]) && is_array($progress_rows[$wid]) ? $progress_rows[$wid] : [];
        $part_of_speech = ($include_words && isset($part_of_speech_by_word[$wid]) && is_array($part_of_speech_by_word[$wid]))
            ? $part_of_speech_by_word[$wid]
            : [];
        $gender_state = ll_tools_get_progress_row_gender_progress($progress);
        $status = ll_tools_user_progress_word_status($progress);
        $difficulty = ll_tools_user_progress_word_difficulty_score($progress);
        $coverage = max(0, (int) ($progress['total_coverage'] ?? 0));
        $stage = max(0, (int) ($progress['stage'] ?? 0));
        $correct_clean = max(0, (int) ($progress['correct_clean'] ?? 0));
        $correct_retry = max(0, (int) ($progress['correct_after_retry'] ?? 0));
        $incorrect = max(0, (int) ($progress['incorrect'] ?? 0));
        $lapses = max(0, (int) ($progress['lapse_count'] ?? 0));
        $total_outcomes = $correct_clean + $correct_retry + $incorrect;
        $accuracy = ($total_outcomes > 0)
            ? round((($correct_clean + $correct_retry) / $total_outcomes) * 100, 1)
            : null;
        $last_seen_at = isset($progress['last_seen_at']) ? (string) $progress['last_seen_at'] : '';
        $last_mode = isset($progress['last_mode']) ? ll_tools_normalize_progress_mode((string) $progress['last_mode']) : '';
        $due_at = $allow_due_review ? (string) ($progress['due_at'] ?? '') : '';
        $word_mode_coverage = [];
        foreach ($progress_modes as $mode_key) {
            $mode_column = ll_tools_progress_mode_column($mode_key);
            $word_mode_coverage[$mode_key] = max(0, (int) ($progress[$mode_column] ?? 0));
        }

        $tracks_gender_progress = !empty($word['gender_progress_tracked']);
        $gender_level = 0;
        if ($tracks_gender_progress) {
            $gender_progress['tracked_word_total']++;
            if (empty($gender_state)) {
                $gender_progress['not_started_words']++;
            } else {
                $gender_level = ll_tools_user_progress_normalize_gender_level($gender_state['level'] ?? 1);
                if ($gender_level === 1) {
                    $gender_progress['level_1_words']++;
                } elseif ($gender_level === 2) {
                    $gender_progress['level_2_words']++;
                } else {
                    $gender_progress['level_3_words']++;
                }
            }
        }

        $word_category_ids = array_values(array_filter(array_map('intval', array_keys((array) ($word['category_ids'] ?? []))), function ($id) {
            return $id > 0;
        }));
        sort($word_category_ids, SORT_NUMERIC);
        $part_of_speech_slug = '';
        $part_of_speech_label = '';
        $part_of_speech_abbreviation = '';
        $audio_entry = [
            'url' => '',
            'recording_type' => '',
        ];
        if ($include_words) {
            $part_of_speech_slug = sanitize_key((string) ($part_of_speech['slug'] ?? ''));
            if ($part_of_speech_slug === '') {
                $part_of_speech_values = array_values(array_filter(array_map('sanitize_key', array_map('strval', (array) ($word['part_of_speech'] ?? [])))));
                if (!empty($part_of_speech_values)) {
                    $part_of_speech_slug = (string) $part_of_speech_values[0];
                }
            }
            $part_of_speech_label = sanitize_text_field((string) ($part_of_speech['label'] ?? ''));
            if ($part_of_speech_label === '' && $part_of_speech_slug !== '') {
                $part_of_speech_label = ucwords(str_replace(['-', '_'], ' ', $part_of_speech_slug));
            }
            $part_of_speech_abbreviation = sanitize_text_field((string) ($part_of_speech['abbreviation'] ?? ''));
            if ($part_of_speech_abbreviation === '' && $part_of_speech_slug !== '') {
                $part_of_speech_abbreviation = ll_tools_get_part_of_speech_abbreviation($part_of_speech_slug, $part_of_speech_label);
            }
            $audio_entry = [
                'url' => (string) ($word['audio_url'] ?? ''),
                'recording_type' => (string) ($word['audio_recording_type'] ?? ''),
            ];
            if ($audio_entry['url'] === '' && !empty($word['audio_files']) && is_array($word['audio_files'])) {
                $audio_entry = ll_tools_user_progress_get_word_audio_entry(
                    $word['audio_files'],
                    (int) ($word['preferred_speaker_user_id'] ?? 0),
                    0
                );
            }
        }

        $word_category_labels = [];
        $word_category_urls = [];
        foreach ($word_category_ids as $cid) {
            if ($include_words && ((!$word_paging_enabled && !$word_filter_active) || isset($paged_word_lookup[$wid]))) {
                $meta = $category_lookup[$cid] ?? [];
                $label = '';
                if (is_array($meta)) {
                    $label = isset($meta['translation']) && (string) $meta['translation'] !== ''
                        ? (string) $meta['translation']
                        : (string) ($meta['name'] ?? '');
                }
                if ($label === '') {
                    $label = (string) ll_tools_get_category_display_name($cid);
                }
                $word_category_labels[] = $label;
                $word_category_urls[] = (string) ($category_url_map[$cid] ?? '');
            }

            if ($status !== 'new') {
                if (!isset($category_studied_lookup[$cid])) {
                    $category_studied_lookup[$cid] = [];
                }
                $category_studied_lookup[$cid][$wid] = true;
            }
            if ($status === 'mastered') {
                if (!isset($category_mastered_lookup[$cid])) {
                    $category_mastered_lookup[$cid] = [];
                }
                $category_mastered_lookup[$cid][$wid] = true;
            }
            if ($last_seen_at !== '') {
                if (!isset($category_last_word_seen[$cid]) || strcmp($last_seen_at, (string) $category_last_word_seen[$cid]) > 0) {
                    $category_last_word_seen[$cid] = $last_seen_at;
                }
                if (!isset($category_last_word_mode_seen[$cid]) || strcmp($last_seen_at, (string) $category_last_word_mode_seen[$cid]) > 0) {
                    $category_last_word_mode_seen[$cid] = $last_seen_at;
                    $category_last_word_mode[$cid] = $last_mode !== '' ? $last_mode : 'practice';
                }
            }
            if (!isset($category_mode_floor[$cid]) || !is_array($category_mode_floor[$cid])) {
                $category_mode_floor[$cid] = array_fill_keys($progress_modes, null);
            }
            foreach ($progress_modes as $mode_key) {
                $word_count_for_mode = max(0, (int) ($word_mode_coverage[$mode_key] ?? 0));
                $existing_floor = $category_mode_floor[$cid][$mode_key];
                if ($existing_floor === null || $word_count_for_mode < (int) $existing_floor) {
                    $category_mode_floor[$cid][$mode_key] = $word_count_for_mode;
                }
            }

            if ($tracks_gender_progress) {
                if (!isset($gender_category_totals[$cid]) || !is_array($gender_category_totals[$cid])) {
                    $gender_category_totals[$cid] = [
                        'tracked_word_total' => 0,
                        'not_started_words' => 0,
                        'level_1_words' => 0,
                        'level_2_words' => 0,
                        'level_3_words' => 0,
                    ];
                }

                $gender_category_totals[$cid]['tracked_word_total']++;
                if (empty($gender_state)) {
                    $gender_category_totals[$cid]['not_started_words']++;
                } elseif ($gender_level === 1) {
                    $gender_category_totals[$cid]['level_1_words']++;
                } elseif ($gender_level === 2) {
                    $gender_category_totals[$cid]['level_2_words']++;
                } else {
                    $gender_category_totals[$cid]['level_3_words']++;
                }

                $gender_last_seen_at = !empty($gender_state['last_seen_at']) ? (string) $gender_state['last_seen_at'] : '';
                if ($gender_last_seen_at !== '' && (!isset($gender_category_last_seen[$cid]) || strcmp($gender_last_seen_at, (string) $gender_category_last_seen[$cid]) > 0)) {
                    $gender_category_last_seen[$cid] = $gender_last_seen_at;
                }
            }
        }

        if ($include_words && ((!$word_paging_enabled && !$word_filter_active) || isset($paged_word_lookup[$wid]))) {
            $word_rows[] = [
                'id' => (int) $wid,
                'title' => (string) ($word['title'] ?? ''),
                'translation' => (string) ($word['translation'] ?? ''),
                'label' => (string) ($word['label'] ?? ''),
                'image' => (string) ($word['image'] ?? ''),
                'audio_url' => (string) ($audio_entry['url'] ?? ''),
                'audio_recording_type' => (string) ($audio_entry['recording_type'] ?? ''),
                'audio_files_count' => max(0, (int) ($word['audio_files_count'] ?? 0)),
                'category_ids' => $word_category_ids,
                'category_labels' => $word_category_labels,
                'category_urls' => $word_category_urls,
                'category_id' => !empty($word_category_ids) ? (int) $word_category_ids[0] : 0,
                'category_label' => !empty($word_category_labels) ? (string) $word_category_labels[0] : '',
                'category_url' => !empty($word_category_urls) ? (string) $word_category_urls[0] : '',
                'part_of_speech_slug' => $part_of_speech_slug,
                'part_of_speech_label' => $part_of_speech_label,
                'part_of_speech_abbreviation' => $part_of_speech_abbreviation,
                'status' => $status,
                'difficulty_score' => $difficulty,
                'total_coverage' => $coverage,
                'stage' => $stage,
                'correct_clean' => $correct_clean,
                'correct_after_retry' => $correct_retry,
                'incorrect' => $incorrect,
                'lapse_count' => $lapses,
                'accuracy_percent' => $accuracy,
                'last_mode' => $last_mode,
                'last_seen_at' => $last_seen_at,
                'last_reviewed_at' => ll_tools_context_review_last_studied_at($progress),
                'review_in_context' => $allow_due_review && !empty($progress['review_in_context']),
                'review_due' => $progress['review_due'] ?? ll_tools_context_review_word_due($progress),
                'due_at' => $due_at,
                'is_starred' => !empty($starred_lookup[$wid]),
                'prompt_blocked' => !empty($word['prompt_blocked']),
                'normalized_grammatical_gender' => (string) ($word['normalized_grammatical_gender'] ?? ''),
                'gender_marked' => !empty($word['gender_marked']),
                'gender_progress_tracked' => !empty($word['gender_progress_tracked']),
                'gender_eligible' => !empty($word['gender_eligible']),
                'gender_level' => $tracks_gender_progress ? $gender_level : 0,
                'gender_seen_total' => !empty($gender_state) ? max(0, (int) ($gender_state['seen_total'] ?? 0)) : 0,
                'gender_last_seen_at' => !empty($gender_state['last_seen_at']) ? (string) $gender_state['last_seen_at'] : '',
                'gender_progress' => $tracks_gender_progress ? $gender_state : [],
            ];
        }

        $summary_total++;
        if ($status !== 'new') {
            $summary_studied++;
        }
        if ($status === 'mastered') {
            $summary_mastered++;
        }
        if (ll_tools_user_progress_word_is_hard($progress)) {
            $summary_hard++;
        }
        if ($progress['review_due'] ?? ll_tools_context_review_word_due($progress)) {
            $summary_older++;
        }
        if (!empty($starred_lookup[$wid])) {
            $summary_starred++;
        }
    }

    if ($include_words && !empty($word_rows)) {
        usort($word_rows, function ($left, $right) {
            $left_status = isset($left['status']) ? (string) $left['status'] : 'new';
            $right_status = isset($right['status']) ? (string) $right['status'] : 'new';
            if ($left_status !== $right_status) {
                if ($left_status === 'new') {
                    return 1;
                }
                if ($right_status === 'new') {
                    return -1;
                }
            }

            $left_score = (int) ($left['difficulty_score'] ?? 0);
            $right_score = (int) ($right['difficulty_score'] ?? 0);
            if ($left_score !== $right_score) {
                return $right_score <=> $left_score;
            }

            $left_incorrect = (int) ($left['incorrect'] ?? 0);
            $right_incorrect = (int) ($right['incorrect'] ?? 0);
            if ($left_incorrect !== $right_incorrect) {
                return $right_incorrect <=> $left_incorrect;
            }

            if (function_exists('ll_tools_locale_compare_strings')) {
                return ll_tools_locale_compare_strings((string) ($left['title'] ?? ''), (string) ($right['title'] ?? ''));
            }
            return strcasecmp((string) ($left['title'] ?? ''), (string) ($right['title'] ?? ''));
        });
    }

    $category_rows = [];
    foreach ($scope_category_ids as $cid) {
        $cat_meta = isset($category_lookup[$cid]) && is_array($category_lookup[$cid]) ? $category_lookup[$cid] : [];
        $cat_label = isset($cat_meta['translation']) && (string) $cat_meta['translation'] !== ''
            ? (string) $cat_meta['translation']
            : (string) ($cat_meta['name'] ?? '');
        if ($cat_label === '') {
            $cat_label = (string) ll_tools_get_category_display_name($cid);
        }

        $cat_word_total = isset($category_word_ids[$cid]) && is_array($category_word_ids[$cid]) ? count($category_word_ids[$cid]) : 0;
        $cat_studied = isset($category_studied_lookup[$cid]) && is_array($category_studied_lookup[$cid]) ? count($category_studied_lookup[$cid]) : 0;
        $cat_mastered = isset($category_mastered_lookup[$cid]) && is_array($category_mastered_lookup[$cid]) ? count($category_mastered_lookup[$cid]) : 0;
        $cat_progress = isset($category_progress[$cid]) && is_array($category_progress[$cid]) ? $category_progress[$cid] : [];
        $exposure_by_mode_raw = isset($category_mode_floor[$cid]) && is_array($category_mode_floor[$cid])
            ? $category_mode_floor[$cid]
            : [];
        $exposure_by_mode = [];
        foreach ($progress_modes as $mode) {
            $exposure_by_mode[$mode] = max(0, (int) ($exposure_by_mode_raw[$mode] ?? 0));
        }
        $last_seen_at = isset($cat_progress['last_seen_at']) ? (string) $cat_progress['last_seen_at'] : '';
        if (!empty($category_last_word_seen[$cid]) && ($last_seen_at === '' || strcmp((string) $category_last_word_seen[$cid], $last_seen_at) > 0)) {
            $last_seen_at = (string) $category_last_word_seen[$cid];
        }

        $exposure_total = array_sum($exposure_by_mode);
        $last_mode = isset($category_last_word_mode[$cid]) ? ll_tools_normalize_progress_mode((string) $category_last_word_mode[$cid]) : '';
        if ($last_mode === '') {
            $last_mode = isset($cat_progress['last_mode']) ? ll_tools_normalize_progress_mode((string) $cat_progress['last_mode']) : '';
        }
        if ($last_mode === '') {
            $last_mode = 'practice';
        }

        $category_rows[] = [
            'id' => $cid,
            'label' => $cat_label,
            'url' => (string) ($category_url_map[$cid] ?? ''),
            'word_count' => $cat_word_total,
            'studied_words' => $cat_studied,
            'mastered_words' => $cat_mastered,
            'new_words' => max(0, $cat_word_total - $cat_studied),
            'exposure_total' => $exposure_total,
            'exposure_by_mode' => $exposure_by_mode,
            'last_mode' => $last_mode,
            'last_seen_at' => $last_seen_at,
            'gender_progress' => [
                'tracked_word_total' => max(0, (int) ($gender_category_totals[$cid]['tracked_word_total'] ?? 0)),
                'not_started_words' => max(0, (int) ($gender_category_totals[$cid]['not_started_words'] ?? 0)),
                'level_1_words' => max(0, (int) ($gender_category_totals[$cid]['level_1_words'] ?? 0)),
                'level_2_words' => max(0, (int) ($gender_category_totals[$cid]['level_2_words'] ?? 0)),
                'level_3_words' => max(0, (int) ($gender_category_totals[$cid]['level_3_words'] ?? 0)),
                'last_seen_at' => isset($gender_category_last_seen[$cid]) ? (string) $gender_category_last_seen[$cid] : '',
            ],
        ];
    }

    usort($category_rows, function ($left, $right) {
        if (function_exists('ll_tools_locale_compare_strings')) {
            return ll_tools_locale_compare_strings((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
        }
        return strcasecmp((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
    });

    foreach ($scope_category_ids as $cid) {
        $counts = isset($gender_category_totals[$cid]) && is_array($gender_category_totals[$cid])
            ? $gender_category_totals[$cid]
            : [];
        $tracked_total = max(0, (int) ($counts['tracked_word_total'] ?? 0));
        if ($tracked_total <= 0) {
            continue;
        }

        $cat_meta = isset($category_lookup[$cid]) && is_array($category_lookup[$cid]) ? $category_lookup[$cid] : [];
        $cat_label = isset($cat_meta['translation']) && (string) $cat_meta['translation'] !== ''
            ? (string) $cat_meta['translation']
            : (string) ($cat_meta['name'] ?? '');
        if ($cat_label === '') {
            $cat_label = (string) ll_tools_get_category_display_name($cid);
        }

        $gender_progress['categories'][] = [
            'id' => $cid,
            'label' => $cat_label,
            'url' => (string) ($category_url_map[$cid] ?? ''),
            'tracked_word_total' => $tracked_total,
            'not_started_words' => max(0, (int) ($counts['not_started_words'] ?? 0)),
            'level_1_words' => max(0, (int) ($counts['level_1_words'] ?? 0)),
            'level_2_words' => max(0, (int) ($counts['level_2_words'] ?? 0)),
            'level_3_words' => max(0, (int) ($counts['level_3_words'] ?? 0)),
            'last_gender_seen_at' => isset($gender_category_last_seen[$cid]) ? (string) $gender_category_last_seen[$cid] : '',
        ];
    }

    if (!empty($gender_progress['categories'])) {
        usort($gender_progress['categories'], static function ($left, $right): int {
            if (function_exists('ll_tools_locale_compare_strings')) {
                return ll_tools_locale_compare_strings((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
            }
            return strcasecmp((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
        });
    }

    $daily_activity = ll_tools_user_study_daily_activity_series($uid, $scope_wordset_id, $scope_category_ids, (int) $days);
    $words_loaded = $include_words ? count($word_rows) : 0;
    $unfiltered_word_total = count($all_word_ids);
    $word_total = $word_filter_active ? $filtered_word_total : $unfiltered_word_total;
    $next_word_offset = ($word_paging_enabled && ($word_offset + $words_loaded) < $word_total)
        ? $word_offset + $words_loaded
        : null;

    return [
        'scope' => [
            'wordset_id' => $scope_wordset_id,
            'category_ids' => $scope_category_ids,
            'category_count' => count($scope_category_ids),
            'mode' => $scope_mode,
        ],
        'summary' => [
            'total_words' => $summary_total,
            'mastered_words' => $summary_mastered,
            'studied_words' => $summary_studied,
            'new_words' => max(0, $summary_total - $summary_studied),
            'hard_words' => $summary_hard,
            'older_words' => $summary_older,
            'starred_words' => $summary_starred,
        ],
        'daily_activity' => $daily_activity,
        'gender_progress' => $gender_progress,
        'categories' => $category_rows,
        'words' => $include_words ? $word_rows : [],
        'word_ids' => $include_word_ids ? array_values(array_map('intval', $ordered_word_ids)) : [],
        'word_filter_counts' => $word_filter_counts,
        'words_omitted' => !$include_words,
        'words_pagination' => [
            'enabled' => $word_paging_enabled,
            'total' => $word_total,
            'unfiltered_total' => $unfiltered_word_total,
            'filtered' => $word_filter_active,
            'offset' => $word_offset,
            'limit' => $word_limit,
            'loaded' => $word_paging_enabled ? min($word_total, $word_offset + $words_loaded) : $words_loaded,
            'next_offset' => $next_word_offset,
            'has_more' => $next_word_offset !== null,
        ],
        'generated_at' => gmdate('c'),
    ];
}

require_once __DIR__ . '/user-study-recommendations.php';

/**
 * Replace one user-meta value only when the exact value read by the caller is
 * still current. This keeps read-time recommendation repair from overwriting a
 * queue regenerated by another request between the read and write.
 */
function ll_tools_user_progress_compare_and_swap_user_meta(
    int $user_id,
    string $meta_key,
    $before,
    $expected,
    bool $delete_expected = false
): bool {
    global $wpdb;

    if ($user_id <= 0 || $meta_key === '') {
        return false;
    }
    if (!$delete_expected && $before === $expected) {
        return true;
    }

    $before_stored = (string) maybe_serialize($before);
    $expected_stored = (string) maybe_serialize($expected);
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT umeta_id, meta_value
         FROM {$wpdb->usermeta}
         WHERE user_id = %d
           AND meta_key = %s
         ORDER BY umeta_id ASC
         LIMIT 2",
        $user_id,
        $meta_key
    ), ARRAY_A);
    // The SELECT intentionally bypasses WordPress metadata APIs. Another
    // request may have replaced or deleted this row while this request still
    // owns a stale user-meta cache snapshot, so every caller retry/readback
    // must start from the database result we just observed.
    wp_cache_delete($user_id, 'user_meta');
    if (!is_array($rows) || (string) $wpdb->last_error !== '') {
        return false;
    }
    if ($rows === []) {
        // A concurrent erasure already removed the baseline. Never recreate it.
        return false;
    }
    if (count($rows) !== 1 || (string) ($rows[0]['meta_value'] ?? '') !== $before_stored) {
        return false;
    }
    $meta_id = (int) ($rows[0]['umeta_id'] ?? 0);
    if ($meta_id <= 0) {
        return false;
    }

    $wpdb->last_error = '';
    if ($delete_expected) {
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->usermeta}
             WHERE umeta_id = %d
               AND user_id = %d
               AND meta_key = %s
               AND meta_value = %s",
            $meta_id,
            $user_id,
            $meta_key,
            $before_stored
        ));
        wp_cache_delete($user_id, 'user_meta');
        return $deleted !== false
            && $deleted > 0
            && (string) $wpdb->last_error === ''
            && !metadata_exists('user', $user_id, $meta_key);
    }

    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->usermeta}
         SET meta_value = %s
         WHERE umeta_id = %d
           AND user_id = %d
           AND meta_key = %s
           AND meta_value = %s",
        $expected_stored,
        $meta_id,
        $user_id,
        $meta_key,
        $before_stored
    ));
    wp_cache_delete($user_id, 'user_meta');
    if ($updated === false || $updated <= 0 || (string) $wpdb->last_error !== '') {
        return false;
    }

    $wpdb->last_error = '';
    $stored = $wpdb->get_var($wpdb->prepare(
        "SELECT meta_value
         FROM {$wpdb->usermeta}
         WHERE umeta_id = %d
           AND user_id = %d
           AND meta_key = %s",
        $meta_id,
        $user_id,
        $meta_key
    ));
    wp_cache_delete($user_id, 'user_meta');
    return $stored !== null
        && (string) $wpdb->last_error === ''
        && (string) $stored === $expected_stored;
}

function ll_tools_user_progress_batch_ajax() {
    if (!is_user_logged_in() || !ll_tools_user_study_can_access()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    check_ajax_referer('ll_user_study', 'nonce');

    $events = ll_tools_user_study_parse_request_collection($_POST['events'] ?? '[]', 'events', true);
    if (is_wp_error($events)) {
        ll_tools_user_study_send_request_collection_error($events);
    }
    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    $category_ids = ll_tools_user_study_parse_request_id_collection($_POST['category_ids'] ?? [], 'category_ids');
    if (is_wp_error($category_ids)) {
        ll_tools_user_study_send_request_collection_error($category_ids);
    }

    $user_id = get_current_user_id();
    $result = null;
    $mutation_lock = function_exists('ll_tools_offline_app_acquire_user_session_lock')
        ? ll_tools_offline_app_acquire_user_session_lock($user_id)
        : '';
    if ($mutation_lock === '') {
        $result = [
            'stats' => ll_tools_user_progress_core_engine_failure_stats($events, [
                'failure_code' => 'progress_mutation_lock_unavailable',
            ]),
        ];
    } else {
        try {
            if (
                !function_exists('ll_tools_offline_app_user_data_write_is_fenced')
                || ll_tools_offline_app_user_data_write_is_fenced($user_id)
            ) {
                $result = [
                    'stats' => ll_tools_user_progress_core_engine_failure_stats($events, [
                        'failure_code' => 'progress_privacy_erasure_in_progress',
                    ]),
                ];
            } else {
                $stats = ll_tools_process_progress_events_batch_locked($user_id, $events);
                if (ll_tools_user_progress_stats_are_retryable_failure($stats)) {
                    $result = ['stats' => $stats];
                } else {
                    $result = array_merge(
                        ['stats' => $stats],
                        ll_tools_user_study_recommendation_payload($user_id, $wordset_id, $category_ids)
                    );
                }
            }
        } finally {
            ll_tools_offline_app_release_user_session_lock($mutation_lock);
        }
    }
    $stats = (array) ($result['stats'] ?? []);
    if (ll_tools_user_progress_stats_are_retryable_failure($stats)) {
        ll_tools_user_progress_send_retryable_failure($stats);
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_ll_user_study_progress_batch', 'll_tools_user_progress_batch_ajax');

function ll_tools_user_progress_sync_snapshot_ajax() {
    if (!is_user_logged_in() || !ll_tools_user_study_can_access()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    check_ajax_referer('ll_user_study', 'nonce');

    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    $word_ids = ll_tools_user_study_parse_request_id_collection($_POST['word_ids'] ?? [], 'word_ids');
    if (is_wp_error($word_ids)) {
        ll_tools_user_study_send_request_collection_error($word_ids);
    }

    wp_send_json_success(
        ll_tools_build_user_progress_sync_snapshot(get_current_user_id(), $wordset_id, $word_ids)
    );
}
add_action('wp_ajax_ll_user_study_sync_snapshot', 'll_tools_user_progress_sync_snapshot_ajax');

/** @return array<string,mixed>|WP_Error */
function ll_tools_user_study_save_goals_request(
    int $user_id,
    array $goals_raw,
    int $wordset_id,
    array $category_ids,
    bool $keep_hidden_categories = false
) {
    if (!function_exists('ll_tools_offline_app_run_user_data_write_locked')) {
        return new WP_Error(
            'user_data_mutation_lock_unavailable',
            __('Something went wrong. Please try again.', 'll-tools-text-domain'),
            ['status' => 503, 'retryable' => true]
        );
    }

    return ll_tools_offline_app_run_user_data_write_locked(
        $user_id,
        static function () use ($user_id, $goals_raw, $wordset_id, $category_ids, $keep_hidden_categories) {
            if ($keep_hidden_categories) {
                $current_goals = ll_tools_read_user_study_goals($user_id);
                if (is_wp_error($current_goals)) {
                    return $current_goals;
                }
                $goals_raw['ignored_category_ids'] = $current_goals['ignored_category_ids'];
            }
            $goals = ll_tools_save_user_study_goals($goals_raw, $user_id);
            return array_merge(
                ['goals' => $goals],
                ll_tools_user_study_recommendation_payload($user_id, $wordset_id, $category_ids)
            );
        }
    );
}

function ll_tools_user_study_save_goals_ajax() {
    if (!is_user_logged_in() || !ll_tools_user_study_can_access()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    check_ajax_referer('ll_user_study', 'nonce');

    $goals_raw = ll_tools_user_study_parse_request_collection($_POST['goals'] ?? [], 'goals', false);
    if (is_wp_error($goals_raw)) {
        ll_tools_user_study_send_request_collection_error($goals_raw);
    }

    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    $category_ids = ll_tools_user_study_parse_request_id_collection($_POST['category_ids'] ?? [], 'category_ids');
    if (is_wp_error($category_ids)) {
        ll_tools_user_study_send_request_collection_error($category_ids);
    }
    $result = ll_tools_user_study_save_goals_request(
        get_current_user_id(),
        $goals_raw,
        $wordset_id,
        $category_ids,
        ($_POST['keep_hidden_categories'] ?? '') === '1'
    );
    if (is_wp_error($result)) {
        ll_tools_offline_app_send_user_data_write_error($result);
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_ll_user_study_save_goals', 'll_tools_user_study_save_goals_ajax');

/** @return array{hidden:bool, ignored_category_ids:int[]}|WP_Error */
function ll_tools_user_study_set_category_hidden_request(int $user_id, int $wordset_id, int $category_id, bool $hidden) {
    $invalid = new WP_Error('invalid_category_scope', __('Invalid request.', 'll-tools-text-domain'), ['status' => 400]);
    if (!ll_tools_user_study_can_access($user_id) || $user_id <= 0 || $wordset_id <= 0 || $category_id <= 0) {
        return $invalid;
    }

    $unavailable = new WP_Error('category_hide_unavailable', __('Something went wrong. Please try again.', 'll-tools-text-domain'), ['status' => 503]);
    $scope = ll_tools_with_complete_source_reads(
        static function () use ($user_id, $wordset_id, $category_id, $unavailable) {
            $can_view_wordset = ll_tools_user_can_view_wordset($wordset_id, $user_id, $wordset_complete);
            $can_view_category = ll_tools_user_can_view_category($category_id, $user_id, $category_complete);
            if (!$wordset_complete || !$category_complete) {
                return $unavailable;
            }
            if (!$can_view_wordset || !$can_view_category) {
                return false;
            }
            $owner_id = ll_tools_get_category_wordset_owner_id($category_id, $owner_complete);
            if (!$owner_complete) {
                return $unavailable;
            }
            if ($owner_id > 0) {
                return $owner_id === $wordset_id;
            }
            // Older shared categories can belong to a wordset through its content.
            $wordset = get_term($wordset_id, 'wordset');
            $category = get_term($category_id, 'word-category');
            if ($wordset instanceof WP_Term && $category instanceof WP_Term
                && ll_tools_find_vocab_lesson_post_id($wordset->slug, $category->slug) > 0) {
                return true;
            }
            $scoped_ids = ll_tools_get_word_category_ids_for_wordset_scope($wordset_id, [
                'include_owned' => false,
                'remap_effective' => false,
                'category_id' => $category_id,
            ]);
            return in_array($category_id, $scoped_ids, true);
        },
        static fn() => $unavailable
    );
    if (is_wp_error($scope)) {
        return $scope;
    }
    if (!$scope) {
        return $invalid;
    }

    return ll_tools_offline_app_run_user_data_write_locked(
        $user_id,
        static function () use ($user_id, $category_id, $hidden, $unavailable) {
            $change = ll_tools_with_complete_source_reads(
                static function () use ($user_id, $category_id, $hidden): array {
                    $raw = get_user_meta($user_id, LL_TOOLS_USER_GOALS_META, true);
                    $raw = is_array($raw) ? $raw : [];
                    $goals = ll_tools_sanitize_user_study_goals($raw);
                    $ignored = $goals['ignored_category_ids'];
                    if (in_array($category_id, $ignored, true) === $hidden) {
                        return ['before' => $raw, 'after' => $raw, 'ignored' => $ignored];
                    }
                    $next = $hidden ? array_merge($ignored, [$category_id]) : array_diff($ignored, [$category_id]);
                    $goals['ignored_category_ids'] = $next;
                    $next = ll_tools_sanitize_user_study_goals($goals)['ignored_category_ids'];
                    $updated = $raw;
                    $updated['ignored_category_ids'] = $next;
                    return ['before' => $raw, 'after' => $updated, 'ignored' => $next];
                },
                static fn() => $unavailable
            );
            if (is_wp_error($change)) {
                return $change;
            }
            if (in_array($category_id, $change['ignored'], true) !== $hidden) {
                return $unavailable;
            }
            if ($change['before'] !== $change['after']) {
                update_user_meta($user_id, LL_TOOLS_USER_GOALS_META, wp_slash($change['after']), $change['before']);
                wp_cache_delete($user_id, 'user_meta');
                $stored = ll_tools_with_complete_source_reads(
                    static fn() => get_user_meta($user_id, LL_TOOLS_USER_GOALS_META, true),
                    static fn() => $unavailable
                );
                if ($stored !== $change['after']) {
                    return $unavailable;
                }
            }

            return ['hidden' => $hidden, 'ignored_category_ids' => $change['ignored']];
        }
    );
}

function ll_tools_user_study_set_category_hidden_ajax(): void {
    if (!is_user_logged_in() || !ll_tools_user_study_can_access()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    check_ajax_referer('ll_user_study', 'nonce');

    $wordset_id = $_POST['wordset_id'] ?? '';
    $category_id = $_POST['category_id'] ?? '';
    $hidden = $_POST['hidden'] ?? '';
    if (!is_string($wordset_id) || !ctype_digit($wordset_id) || !is_string($category_id) || !ctype_digit($category_id)
        || !in_array($hidden, ['0', '1'], true)) {
        wp_send_json_error(['message' => __('Invalid request.', 'll-tools-text-domain')], 400);
    }

    $result = ll_tools_user_study_set_category_hidden_request(get_current_user_id(), (int) $wordset_id, (int) $category_id, $hidden === '1');
    if (is_wp_error($result)) {
        $code = $result->get_error_code();
        if (in_array($code, ['user_data_mutation_lock_unavailable', 'user_data_privacy_erasure_in_progress'], true)) {
            ll_tools_offline_app_send_user_data_write_error($result);
        }
        wp_send_json_error(['code' => $code, 'message' => $result->get_error_message()], (int) ($result->get_error_data()['status'] ?? 503));
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_ll_user_study_set_category_hidden', 'll_tools_user_study_set_category_hidden_ajax');

function ll_tools_user_study_recommendation_payload(
    int $user_id,
    int $wordset_id,
    array $category_ids,
    string $preferred_mode = '',
    bool $force_refresh = true
): array {
    global $wpdb;

    $category_ids = array_values(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    }));
    $preferred_mode = strtolower(trim($preferred_mode));
    if ($preferred_mode === 'self_check') {
        $preferred_mode = 'self-check';
    }
    $preferred_mode = in_array($preferred_mode, ll_tools_progress_modes(), true) ? $preferred_mode : '';
    $options = $preferred_mode !== '' ? ['preferred_mode' => $preferred_mode] : [];
    $queue = [];
    $recommendation = null;
    $categories = [];
    $recommendation_category_ids = $category_ids;
    $sources_complete = true;

    // The normal page bootstrap asks only for a usable persisted queue. Do
    // that cheap lookup before hydrating every category in a large wordset.
    if (!$force_refresh) {
        $wpdb->last_error = '';
        $queue = ll_tools_get_user_recommendation_queue($user_id, $wordset_id);
        if ($wpdb->last_error !== '') {
            $sources_complete = false;
        } else {
            $recommendation = ll_tools_recommendation_queue_pick_next($queue, $preferred_mode);
        }
    }

    if ($sources_complete && ($force_refresh || !$recommendation)) {
        $catalog_complete = true;
        // Saves and progress batches hold the learner's privacy/write lock.
        // Forced refreshes must use the same bounded window as a cold page.
        if (function_exists('ll_tools_user_study_recommendation_categories_for_wordset')) {
            $categories = ll_tools_user_study_recommendation_categories_for_wordset(
                $wordset_id,
                $category_ids,
                $user_id,
                $catalog_complete
            );
            $recommendation_category_ids = array_values(array_unique(array_filter(array_map('intval', wp_list_pluck($categories, 'id')), static function (int $category_id): bool {
                return $category_id > 0;
            })));
        } else {
            $catalog_complete = false;
        }
        if (!$catalog_complete) {
            $sources_complete = false;
        }
        if ($force_refresh || empty($queue)) {
            if ($sources_complete) {
                $refresh_complete = true;
                $queue = ll_tools_refresh_user_recommendation_queue(
                    $user_id,
                    $wordset_id,
                    $recommendation_category_ids,
                    $categories,
                    8,
                    $options,
                    $refresh_complete
                );
                $sources_complete = $sources_complete && $refresh_complete;
                if ($sources_complete) {
                    $recommendation = ll_tools_recommendation_queue_pick_next($queue, $preferred_mode);
                }
            }
        }
        if ($sources_complete && !$recommendation) {
            $recommendation_complete = true;
            $recommendation = ll_tools_build_next_activity_recommendation(
                $user_id,
                $wordset_id,
                $recommendation_category_ids,
                $categories,
                $options,
                $recommendation_complete
            );
            $sources_complete = $sources_complete && $recommendation_complete;
        }
    }

    if ($sources_complete && $recommendation) {
        ll_tools_save_user_last_recommendation_activity($recommendation, $user_id, $wordset_id);
    }

    return [
        'next_activity' => $recommendation,
        'recommendation_queue' => $queue,
    ];
}

/** @return array<string,mixed>|WP_Error */
function ll_tools_user_study_recommendation_request(
    int $user_id,
    int $wordset_id,
    array $category_ids,
    string $preferred_mode = '',
    bool $force_refresh = true
) {
    if (!function_exists('ll_tools_offline_app_run_user_data_write_locked')) {
        return new WP_Error(
            'user_data_mutation_lock_unavailable',
            __('Something went wrong. Please try again.', 'll-tools-text-domain'),
            ['status' => 503, 'retryable' => true]
        );
    }

    return ll_tools_offline_app_run_user_data_write_locked(
        $user_id,
        static fn (): array => ll_tools_user_study_recommendation_payload(
            $user_id,
            $wordset_id,
            $category_ids,
            $preferred_mode,
            $force_refresh
        )
    );
}

function ll_tools_user_study_recommendation_ajax() {
    if (!is_user_logged_in() || !ll_tools_user_study_can_access()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    check_ajax_referer('ll_user_study', 'nonce');

    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    $category_ids = ll_tools_user_study_parse_request_id_collection($_POST['category_ids'] ?? [], 'category_ids');
    if (is_wp_error($category_ids)) {
        ll_tools_user_study_send_request_collection_error($category_ids);
    }
    $preferred_mode = sanitize_key((string) ($_POST['preferred_mode'] ?? ''));
    $force_refresh = !isset($_POST['refresh']) || !empty($_POST['refresh']);
    $result = ll_tools_user_study_recommendation_request(
        get_current_user_id(),
        $wordset_id,
        $category_ids,
        $preferred_mode,
        $force_refresh
    );
    if (is_wp_error($result)) {
        ll_tools_offline_app_send_user_data_write_error($result);
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_ll_user_study_recommendation', 'll_tools_user_study_recommendation_ajax');

/** @return array<string,mixed>|WP_Error */
function ll_tools_user_study_queue_remove_request(int $user_id, int $wordset_id, string $queue_id) {
    if (!function_exists('ll_tools_offline_app_run_user_data_write_locked')) {
        return new WP_Error(
            'user_data_mutation_lock_unavailable',
            __('Something went wrong. Please try again.', 'll-tools-text-domain'),
            ['status' => 503, 'retryable' => true]
        );
    }

    return ll_tools_offline_app_run_user_data_write_locked(
        $user_id,
        static function () use ($user_id, $wordset_id, $queue_id): array {
            $removed_signature = '';
            $removed_activity = null;
            if ($wordset_id > 0 && $queue_id !== '') {
                $current_queue = ll_tools_get_user_recommendation_queue($user_id, $wordset_id);
                foreach ((array) $current_queue as $activity) {
                    if (!is_array($activity)) {
                        continue;
                    }
                    $current_id = sanitize_key((string) ($activity['queue_id'] ?? ''));
                    if ($current_id === '' || $current_id !== $queue_id) {
                        continue;
                    }
                    $removed_signature = ll_tools_recommendation_activity_queue_id($activity);
                    $removed_activity = $activity;
                    break;
                }
            }

            if (is_array($removed_activity) && function_exists('ll_tools_defer_user_recommendation_activity')) {
                ll_tools_defer_user_recommendation_activity($removed_activity, $user_id, $wordset_id);
            } elseif ($removed_signature !== '') {
                ll_tools_add_user_recommendation_dismissed_signature($removed_signature, $user_id, $wordset_id);
            }
            return ll_tools_user_study_recommendation_payload($user_id, $wordset_id, []);
        }
    );
}

function ll_tools_user_study_queue_remove_ajax() {
    if (!is_user_logged_in() || !ll_tools_user_study_can_access()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    check_ajax_referer('ll_user_study', 'nonce');

    $uid = get_current_user_id();
    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    $queue_id = isset($_POST['queue_id']) ? sanitize_key((string) $_POST['queue_id']) : '';
    $result = ll_tools_user_study_queue_remove_request($uid, $wordset_id, $queue_id);
    if (is_wp_error($result)) {
        ll_tools_offline_app_send_user_data_write_error($result);
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_ll_user_study_queue_remove', 'll_tools_user_study_queue_remove_ajax');

function ll_tools_user_study_selection_launch_limits(int $wordset_id = 0): array {
    $hard_max_categories = 8;
    [, $recommendation_max_words] = ll_tools_recommendation_session_word_bounds();
    $max_words = (int) apply_filters(
        'll_tools_user_study_selection_launch_max_words',
        $recommendation_max_words,
        max(0, $wordset_id)
    );
    $preferred_categories = (int) apply_filters(
        'll_tools_user_study_selection_launch_preferred_categories',
        3,
        max(0, $wordset_id)
    );
    $max_categories = (int) apply_filters(
        'll_tools_user_study_selection_launch_max_categories',
        5,
        max(0, $wordset_id)
    );

    $max_words = max(5, min(30, $max_words));
    $preferred_categories = max(1, min(5, $preferred_categories));
    $max_categories = max($preferred_categories, min($hard_max_categories, $max_categories));

    return [
        'max_words' => $max_words,
        'preferred_categories' => $preferred_categories,
        'max_categories' => $max_categories,
        'hard_max_categories' => $hard_max_categories,
    ];
}

/**
 * Read only study recency for Learning selections that need no progress filter.
 *
 * Unlike summary rows, this never resolves legacy recording-type metadata.
 *
 * @param int[] $word_ids
 * @return array<int,array{word_id:string,last_seen_at:string}>
 */
function ll_tools_get_user_word_recency_planning_rows(
    int $user_id,
    array $word_ids,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    if (!isset($wpdb) || !($wpdb instanceof wpdb)) {
        $complete = false;
        return [];
    }
    $word_ids = ll_tools_user_progress_normalize_positive_ids($word_ids);
    if ($user_id <= 0 || empty($word_ids)) {
        return [];
    }

    $table = ll_tools_user_progress_table_names()['words'];
    $rows_by_word_id = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT word_id, last_seen_at FROM {$table} WHERE user_id = %d AND word_id IN ({$placeholders})",
                array_merge([$user_id], $chunk)
            ),
            ARRAY_A
        );
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        foreach ((array) $rows as $row) {
            $word_id = (int) ($row['word_id'] ?? 0);
            if ($word_id > 0) {
                $rows_by_word_id[$word_id] = $row;
            }
        }
    }
    return $rows_by_word_id;
}

/**
 * Put words studied least recently first, preserving source order for ties.
 *
 * The lookup is user-specific and contains UTC database datetime strings.
 * Missing progress sorts before any recorded study; ISO datetime strings keep
 * their chronological order without parsing every word into a timestamp.
 *
 * @param int[]             $word_ids
 * @param array<int,string> $word_recency_lookup
 * @return int[]
 */
function ll_tools_user_study_order_word_ids_by_recency(array $word_ids, array $word_recency_lookup): array {
    if (empty($word_recency_lookup) || count($word_ids) < 2) {
        return $word_ids;
    }
    $source_order = array_flip($word_ids);
    usort($word_ids, static function (int $left, int $right) use ($word_recency_lookup, $source_order): int {
        $comparison = strcmp((string) ($word_recency_lookup[$left] ?? ''), (string) ($word_recency_lookup[$right] ?? ''));
        return $comparison !== 0 ? $comparison : (($source_order[$left] ?? 0) <=> ($source_order[$right] ?? 0));
    });
    return $word_ids;
}

/**
 * Keep any just-studied Learning set behind sets of older or untouched words.
 *
 * The newest member is the set's priority so a recently studied word never
 * gets promoted merely by sharing a set with several untouched words. Keep
 * the existing category/request-count optimization when recency is equal.
 *
 * @param array<int,array<string,mixed>> $chunks
 * @param array<int,string>             $word_recency_lookup
 * @return array<int,array<string,mixed>>
 */
function ll_tools_user_study_order_launch_chunks_by_recency(array $chunks, array $word_recency_lookup): array {
    if (empty($word_recency_lookup) || count($chunks) < 2) {
        return $chunks;
    }
    $priorities = [];
    foreach ($chunks as $index => $chunk) {
        $newest = '';
        foreach ((array) ($chunk['target_word_ids'] ?? $chunk['word_ids'] ?? []) as $word_id) {
            $seen_at = (string) ($word_recency_lookup[(int) $word_id] ?? '');
            if (strcmp($seen_at, $newest) > 0) {
                $newest = $seen_at;
            }
        }
        $priorities[$index] = $newest;
    }
    $indices = array_keys($chunks);
    usort($indices, static function (int $left, int $right) use ($priorities): int {
        $comparison = strcmp($priorities[$left], $priorities[$right]);
        return $comparison !== 0 ? $comparison : ($left <=> $right);
    });
    return array_values(array_map(static function (int $index) use ($chunks): array {
        return $chunks[$index];
    }, $indices));
}

/**
 * Split a complete category-aware selection into bounded launch chunks.
 *
 * Every matching word is assigned to its first matching category so a word
 * shared by multiple categories appears in exactly one chunk. Categories are
 * then distributed across the minimum number of category batches, weighted by
 * their owned word counts, before each batch is split into evenly sized word
 * chunks. Even sizing prevents the common 15/15/1 tail while preserving the
 * configured per-chunk word and category limits.
 *
 * @param array<int,int[]>  $matched_by_category
 * @param array<int,string> $word_recency_lookup Optional study order.
 * @return array<int,array{category_ids:int[],word_ids:int[]}>
 */
function ll_tools_build_user_study_selection_launch_chunks(
    array $matched_by_category,
    int $max_words,
    int $max_categories,
    int $minimum_words,
    array $word_recency_lookup = []
): array {
    $max_words = max(1, $max_words);
    $max_categories = max(1, $max_categories);
    $minimum_words = max(1, min($max_words, $minimum_words));

    $seen_word_ids = [];
    $word_category_lookup = [];
    $category_rows = [];
    $category_order = 0;
    foreach ($matched_by_category as $category_id => $word_ids) {
        $category_id = (int) $category_id;
        if ($category_id <= 0 || !is_array($word_ids)) {
            continue;
        }

        $owned_word_ids = [];
        foreach ($word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0 || isset($seen_word_ids[$word_id])) {
                continue;
            }
            $seen_word_ids[$word_id] = true;
            $word_category_lookup[$word_id] = $category_id;
            $owned_word_ids[] = $word_id;
        }
        if (empty($owned_word_ids)) {
            $category_order++;
            continue;
        }

        $category_rows[] = [
            'category_id' => $category_id,
            'word_ids' => $owned_word_ids,
            'word_count' => count($owned_word_ids),
            'order' => $category_order,
        ];
        $category_order++;
    }
    if (empty($category_rows)) {
        return [];
    }

    $batch_count = max(1, (int) ceil(count($category_rows) / $max_categories));
    $batches = array_fill(0, $batch_count, [
        'categories' => [],
        'word_count' => 0,
    ]);

    usort($category_rows, static function (array $left, array $right): int {
        $count_comparison = ((int) ($right['word_count'] ?? 0)) <=> ((int) ($left['word_count'] ?? 0));
        if ($count_comparison !== 0) {
            return $count_comparison;
        }
        return ((int) ($left['order'] ?? PHP_INT_MAX)) <=> ((int) ($right['order'] ?? PHP_INT_MAX));
    });

    foreach ($category_rows as $category_row) {
        $best_batch_index = null;
        foreach ($batches as $batch_index => $batch) {
            if (count((array) ($batch['categories'] ?? [])) >= $max_categories) {
                continue;
            }
            if ($best_batch_index === null) {
                $best_batch_index = (int) $batch_index;
                continue;
            }

            $candidate_word_count = (int) ($batch['word_count'] ?? 0);
            $best_word_count = (int) ($batches[$best_batch_index]['word_count'] ?? 0);
            if (
                $candidate_word_count < $best_word_count
                || ($candidate_word_count === $best_word_count && (int) $batch_index < $best_batch_index)
            ) {
                $best_batch_index = (int) $batch_index;
            }
        }

        if ($best_batch_index === null) {
            $best_batch_index = count($batches);
            $batches[] = [
                'categories' => [],
                'word_count' => 0,
            ];
        }
        $batches[$best_batch_index]['categories'][] = $category_row;
        $batches[$best_batch_index]['word_count'] += (int) ($category_row['word_count'] ?? 0);
    }

    foreach ($batches as $batch_index => &$batch) {
        $batch['order'] = (int) $batch_index;
    }
    unset($batch);
    usort($batches, static function (array $left, array $right): int {
        $category_count_comparison = count((array) ($right['categories'] ?? [])) <=> count((array) ($left['categories'] ?? []));
        if ($category_count_comparison !== 0) {
            return $category_count_comparison;
        }
        $word_count_comparison = ((int) ($left['word_count'] ?? 0)) <=> ((int) ($right['word_count'] ?? 0));
        if ($word_count_comparison !== 0) {
            return $word_count_comparison;
        }
        return ((int) ($left['order'] ?? PHP_INT_MAX)) <=> ((int) ($right['order'] ?? PHP_INT_MAX));
    });

    $chunks = [];
    foreach ($batches as $batch) {
        $batch_categories = isset($batch['categories']) && is_array($batch['categories'])
            ? $batch['categories']
            : [];
        if (empty($batch_categories)) {
            continue;
        }
        // Keep each category queue contiguous and put the largest queues first.
        // The opening chunk can then usually hydrate from one category instead
        // of serially waiting on several category payloads before the first card.
        usort($batch_categories, static function (array $left, array $right): int {
            $count_comparison = ((int) ($right['word_count'] ?? 0)) <=> ((int) ($left['word_count'] ?? 0));
            if ($count_comparison !== 0) {
                return $count_comparison;
            }
            return ((int) ($left['order'] ?? PHP_INT_MAX)) <=> ((int) ($right['order'] ?? PHP_INT_MAX));
        });

        $batch_word_ids = [];
        foreach ($batch_categories as $category_row) {
            foreach ((array) ($category_row['word_ids'] ?? []) as $word_id) {
                $word_id = (int) $word_id;
                if ($word_id > 0) {
                    $batch_word_ids[] = $word_id;
                }
            }
        }
        $batch_word_ids = ll_tools_user_study_order_word_ids_by_recency($batch_word_ids, $word_recency_lookup);
        $batch_word_count = count($batch_word_ids);
        if ($batch_word_count === 0) {
            continue;
        }

        $batch_chunk_count = max(1, (int) ceil($batch_word_count / $max_words));
        $base_chunk_size = (int) floor($batch_word_count / $batch_chunk_count);
        $larger_chunk_count = $batch_word_count % $batch_chunk_count;
        $cursor = 0;
        for ($chunk_index = 0; $chunk_index < $batch_chunk_count; $chunk_index++) {
            $chunk_size = $base_chunk_size + ($chunk_index < $larger_chunk_count ? 1 : 0);
            if ($chunk_size <= 0) {
                continue;
            }
            $chunk_word_ids = array_values(array_slice($batch_word_ids, $cursor, $chunk_size));
            $cursor += $chunk_size;

            $chunk_category_ids = [];
            $chunk_category_lookup = [];
            foreach ($chunk_word_ids as $word_id) {
                $category_id = (int) ($word_category_lookup[(int) $word_id] ?? 0);
                if ($category_id <= 0 || isset($chunk_category_lookup[$category_id])) {
                    continue;
                }
                $chunk_category_lookup[$category_id] = true;
                $chunk_category_ids[] = $category_id;
            }
            if (!empty($chunk_word_ids) && !empty($chunk_category_ids)) {
                $chunks[] = [
                    'category_ids' => $chunk_category_ids,
                    'word_ids' => $chunk_word_ids,
                ];
            }
        }
    }

    $category_ids_for_words = static function (array $word_ids) use ($word_category_lookup): array {
        $category_ids = [];
        $seen_category_ids = [];
        foreach ($word_ids as $word_id) {
            $category_id = (int) ($word_category_lookup[(int) $word_id] ?? 0);
            if ($category_id <= 0 || isset($seen_category_ids[$category_id])) {
                continue;
            }
            $seen_category_ids[$category_id] = true;
            $category_ids[] = $category_id;
        }
        return $category_ids;
    };

    // Coalesce an undersized chunk when both bounds permit it.
    for ($chunk_index = count($chunks) - 1; $chunk_index >= 0; $chunk_index--) {
        if (count((array) ($chunks[$chunk_index]['word_ids'] ?? [])) >= $minimum_words) {
            continue;
        }
        for ($target_index = $chunk_index - 1; $target_index >= 0; $target_index--) {
            $merged_word_ids = array_values(array_merge(
                (array) ($chunks[$target_index]['word_ids'] ?? []),
                (array) ($chunks[$chunk_index]['word_ids'] ?? [])
            ));
            $merged_category_ids = $category_ids_for_words($merged_word_ids);
            if (count($merged_word_ids) > $max_words || count($merged_category_ids) > $max_categories) {
                continue;
            }
            $chunks[$target_index] = [
                'category_ids' => $merged_category_ids,
                'word_ids' => $merged_word_ids,
            ];
            array_splice($chunks, $chunk_index, 1);
            break;
        }
    }

    // If a merge is not possible, borrow words from larger chunks without
    // pushing either side outside the configured word/category bounds.
    foreach ($chunks as $chunk_index => $chunk) {
        while (count((array) ($chunks[$chunk_index]['word_ids'] ?? [])) < $minimum_words) {
            $moved = false;
            $target_word_ids = array_values((array) ($chunks[$chunk_index]['word_ids'] ?? []));
            foreach ($chunks as $donor_index => $donor_chunk) {
                if ($donor_index === $chunk_index) {
                    continue;
                }
                $donor_word_ids = array_values((array) ($donor_chunk['word_ids'] ?? []));
                if (count($donor_word_ids) <= $minimum_words) {
                    continue;
                }
                for ($word_index = count($donor_word_ids) - 1; $word_index >= 0; $word_index--) {
                    $candidate_word_id = (int) $donor_word_ids[$word_index];
                    $candidate_target_word_ids = array_merge($target_word_ids, [$candidate_word_id]);
                    if (
                        count($candidate_target_word_ids) > $max_words
                        || count($category_ids_for_words($candidate_target_word_ids)) > $max_categories
                    ) {
                        continue;
                    }

                    array_splice($donor_word_ids, $word_index, 1);
                    $chunks[$donor_index] = [
                        'category_ids' => $category_ids_for_words($donor_word_ids),
                        'word_ids' => $donor_word_ids,
                    ];
                    $target_word_ids = array_values($candidate_target_word_ids);
                    $chunks[$chunk_index] = [
                        'category_ids' => $category_ids_for_words($target_word_ids),
                        'word_ids' => $target_word_ids,
                    ];
                    $moved = true;
                    break 2;
                }
            }
            if (!$moved) {
                break;
            }
        }
    }

    $chunks = array_values(array_filter($chunks, static function (array $chunk): bool {
        return !empty($chunk['category_ids']) && !empty($chunk['word_ids']);
    }));

    // Payload hydration costs one request per represented category. Keep the
    // complete queue, but start with the narrowest, fullest runnable chunk so
    // users see the first card before multi-category continuations are needed.
    foreach ($chunks as $chunk_index => &$chunk) {
        $chunk['__ll_original_index'] = (int) $chunk_index;
    }
    unset($chunk);
    usort($chunks, static function (array $left, array $right): int {
        $category_count_comparison = count((array) ($left['category_ids'] ?? []))
            <=> count((array) ($right['category_ids'] ?? []));
        if ($category_count_comparison !== 0) {
            return $category_count_comparison;
        }
        $word_count_comparison = count((array) ($right['word_ids'] ?? []))
            <=> count((array) ($left['word_ids'] ?? []));
        if ($word_count_comparison !== 0) {
            return $word_count_comparison;
        }
        return ((int) ($left['__ll_original_index'] ?? PHP_INT_MAX))
            <=> ((int) ($right['__ll_original_index'] ?? PHP_INT_MAX));
    });
    foreach ($chunks as &$chunk) {
        unset($chunk['__ll_original_index']);
    }
    unset($chunk);

    return ll_tools_user_study_order_launch_chunks_by_recency($chunks, $word_recency_lookup);
}

/**
 * Validate that launch chunks are complete, unique, bounded, and runnable.
 *
 * @param array<int,array{category_ids:int[],word_ids:int[]}> $chunks
 * @param array<int,int[]> $matched_by_category
 */
function ll_tools_validate_user_study_selection_launch_chunks(
    array $chunks,
    array $matched_by_category,
    int $max_words,
    int $max_categories,
    int $minimum_words
): bool {
    $max_words = max(1, $max_words);
    $max_categories = max(1, $max_categories);
    $minimum_words = max(1, min($max_words, $minimum_words));

    $expected_word_lookup = [];
    $word_category_lookup = [];
    foreach ($matched_by_category as $category_id => $word_ids) {
        $category_id = (int) $category_id;
        if ($category_id <= 0 || !is_array($word_ids)) {
            continue;
        }
        foreach ($word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0 || isset($expected_word_lookup[$word_id])) {
                continue;
            }
            $expected_word_lookup[$word_id] = true;
            $word_category_lookup[$word_id] = $category_id;
        }
    }

    $expected_word_count = count($expected_word_lookup);
    if ($expected_word_count === 0) {
        return empty($chunks);
    }
    if (empty($chunks)) {
        return false;
    }

    $planned_word_lookup = [];
    foreach ($chunks as $chunk) {
        if (!is_array($chunk)) {
            return false;
        }

        $raw_category_ids = isset($chunk['category_ids']) && is_array($chunk['category_ids'])
            ? array_values($chunk['category_ids'])
            : [];
        $raw_word_ids = isset($chunk['word_ids']) && is_array($chunk['word_ids'])
            ? array_values($chunk['word_ids'])
            : [];
        $category_ids = array_values(array_unique(array_filter(array_map('intval', $raw_category_ids), static function (int $category_id): bool {
            return $category_id > 0;
        })));
        $word_ids = array_values(array_unique(array_filter(array_map('intval', $raw_word_ids), static function (int $word_id): bool {
            return $word_id > 0;
        })));

        if (
            empty($category_ids)
            || empty($word_ids)
            || count($category_ids) !== count($raw_category_ids)
            || count($word_ids) !== count($raw_word_ids)
            || count($category_ids) > $max_categories
            || count($word_ids) > $max_words
            || ($expected_word_count >= $minimum_words && count($word_ids) < $minimum_words)
        ) {
            return false;
        }

        $expected_chunk_category_lookup = [];
        foreach ($word_ids as $word_id) {
            if (!isset($expected_word_lookup[$word_id]) || isset($planned_word_lookup[$word_id])) {
                return false;
            }
            $category_id = (int) ($word_category_lookup[$word_id] ?? 0);
            if ($category_id <= 0) {
                return false;
            }
            $expected_chunk_category_lookup[$category_id] = true;
            $planned_word_lookup[$word_id] = true;
        }

        $chunk_category_lookup = array_fill_keys($category_ids, true);
        if (
            count($chunk_category_lookup) !== count($expected_chunk_category_lookup)
            || !empty(array_diff_key($chunk_category_lookup, $expected_chunk_category_lookup))
            || !empty(array_diff_key($expected_chunk_category_lookup, $chunk_category_lookup))
        ) {
            return false;
        }
    }

    return count($planned_word_lookup) === $expected_word_count
        && empty(array_diff_key($expected_word_lookup, $planned_word_lookup));
}

/**
 * Build a launchable complete plan using the narrowest valid category cap.
 *
 * The optional preferred category count is a soft resource cap. Callers that
 * omit it retain the original five-argument behavior and begin at the
 * configured maximum before widening to the absolute cap.
 *
 * @param array<int,int[]> $matched_by_category
 * @param array<int,string> $word_recency_lookup Optional study order.
 * @return array<int,array{category_ids:int[],word_ids:int[]}>|WP_Error
 */
function ll_tools_build_launchable_user_study_selection_chunks(
    array $matched_by_category,
    int $max_words,
    int $max_categories,
    int $hard_max_categories,
    int $minimum_words,
    ?int $preferred_categories = null,
    array $word_recency_lookup = []
) {
    $max_words = max(1, $max_words);
    $hard_max_categories = max(1, min(8, $hard_max_categories));
    $max_categories = max(1, min($hard_max_categories, $max_categories));
    $minimum_words = max(1, min($max_words, $minimum_words));
    $preferred_categories = $preferred_categories === null
        ? $max_categories
        : max(1, min($max_categories, $preferred_categories));
    $category_caps = array_values(array_unique([
        $preferred_categories,
        $max_categories,
        $hard_max_categories,
    ]));

    foreach ($category_caps as $category_cap) {
        $chunks = ll_tools_build_user_study_selection_launch_chunks(
            $matched_by_category,
            $max_words,
            (int) $category_cap,
            $minimum_words,
            $word_recency_lookup
        );
        if (ll_tools_validate_user_study_selection_launch_chunks(
            $chunks,
            $matched_by_category,
            $max_words,
            (int) $category_cap,
            $minimum_words
        )) {
            return $chunks;
        }
    }

    return new WP_Error(
        'selection_plan_unlaunchable',
        __('No quiz words are available for this selection.', 'll-tools-text-domain')
    );
}

/** Put recently checked words behind fresh starred words, while keeping both in scope. */
function ll_tools_build_starred_self_check_selection_chunks(
    int $user_id,
    int $wordset_id,
    array $matched_by_category,
    array $limits,
    array $pending_outcome_word_ids
) {
    global $wpdb;

    $now = time();
    $events_table = ll_tools_user_progress_table_names()['events'];
    $recent_rows = $wpdb->get_results($wpdb->prepare(
        "SELECT word_id, MAX(created_at) AS last_checked_at FROM {$events_table}
         WHERE user_id = %d AND wordset_id = %d AND created_at >= %s
           AND mode = 'self-check' AND event_type = 'word_outcome' AND word_id > 0
         GROUP BY word_id",
        $user_id,
        $wordset_id,
        gmdate('Y-m-d H:i:s', $now - DAY_IN_SECONDS)
    ), ARRAY_A);
    if ($wpdb->last_error !== '') {
        return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
    }

    $checked_at = array_column($recent_rows, 'last_checked_at', 'word_id');
    $pending_check_time = gmdate('Y-m-d H:i:s', $now);
    foreach ($pending_outcome_word_ids as $word_id) {
        $checked_at[$word_id] = $pending_check_time;
    }

    $fresh_by_category = [];
    $recent_by_category = [];
    foreach ($matched_by_category as $category_id => $word_ids) {
        foreach ($word_ids as $word_id) {
            if (isset($checked_at[$word_id])) {
                $recent_by_category[$category_id][] = $word_id;
            } else {
                $fresh_by_category[$category_id][] = $word_id;
            }
        }
    }

    $chunks = [];
    foreach ([$fresh_by_category, $recent_by_category] as $pool) {
        if ($pool === []) {
            continue;
        }
        $pool_chunks = ll_tools_build_launchable_user_study_selection_chunks(
            $pool,
            (int) $limits['max_words'],
            (int) $limits['max_categories'],
            (int) $limits['hard_max_categories'],
            1,
            (int) $limits['preferred_categories'],
            $checked_at
        );
        if (is_wp_error($pool_chunks)) {
            return $pool_chunks;
        }
        $chunks = array_merge($chunks, $pool_chunks);
    }
    return $chunks;
}

/**
 * Read only the persisted Gender fields needed to plan a large launch.
 *
 * @param int[] $word_ids
 * @return array<int,array<string,mixed>>
 */
function ll_tools_get_user_word_gender_planning_rows(
    int $user_id,
    array $word_ids,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    if (!isset($wpdb) || !($wpdb instanceof wpdb)) {
        $complete = false;
        return [];
    }

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if ($user_id <= 0 || empty($word_ids)) {
        return [];
    }

    $table = ll_tools_user_progress_table_names()['words'];
    $rows_by_word_id = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "
                SELECT
                    word_id,
                    category_id,
                    gender_level,
                    gender_seen_total,
                    gender_last_seen_at,
                    gender_state_json,
                    updated_at
                FROM {$table}
                WHERE user_id = %d
                  AND word_id IN ({$placeholders})
                ",
                array_merge([$user_id], $chunk)
            ),
            ARRAY_A
        );
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        foreach ((array) $rows as $row) {
            $word_id = isset($row['word_id']) ? (int) $row['word_id'] : 0;
            if ($word_id > 0) {
                $rows_by_word_id[$word_id] = $row;
            }
        }
    }

    return $rows_by_word_id;
}

/**
 * Keep only nouns that can actually render a Gender round for their category.
 *
 * @param array<int,int[]>                $matched_by_category
 * @param array<int,array<string,mixed>> $category_payload_lookup
 * @return array<int,int[]>
 */
function ll_tools_filter_user_study_gender_selection_matches(
    array $matched_by_category,
    int $wordset_id,
    array $category_payload_lookup,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $all_word_ids = [];
    foreach ($matched_by_category as $word_ids) {
        foreach ((array) $word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id > 0) {
                $all_word_ids[$word_id] = $word_id;
            }
        }
    }
    $all_word_ids = array_values($all_word_ids);
    if ($wordset_id <= 0 || empty($all_word_ids)) {
        return [];
    }

    if (
        !function_exists('ll_tools_wordset_has_grammatical_gender')
        || !function_exists('ll_tools_wordset_get_gender_options')
        || !function_exists('ll_tools_wordset_normalize_gender_value_for_options')
        || !function_exists('ll_tools_get_object_term_slugs_map')
    ) {
        $complete = false;
        return [];
    }

    $gender_enabled_complete = true;
    $gender_enabled = ll_tools_wordset_has_grammatical_gender($wordset_id, $gender_enabled_complete);
    if (!$gender_enabled_complete || !$gender_enabled) {
        $complete = $gender_enabled_complete;
        return [];
    }

    $gender_options_complete = true;
    $gender_options = ll_tools_wordset_get_gender_options($wordset_id, $gender_options_complete);
    if (!$gender_options_complete || empty($gender_options)) {
        $complete = $gender_options_complete;
        return [];
    }
    $available_genders = array_fill_keys($gender_options, true);

    $gender_meta_complete = true;
    $gender_by_word = ll_tools_user_progress_get_word_gender_meta_map($all_word_ids, $gender_meta_complete);
    if (!$gender_meta_complete) {
        $complete = false;
        return [];
    }
    // Resolve part of speech and media presence only for words with a selectable answer.
    $playable_genders = array_filter($gender_by_word, static function ($value) use ($available_genders, $gender_options) {
        return isset($available_genders[ll_tools_wordset_normalize_gender_value_for_options($value, $gender_options)]);
    });
    if (!$playable_genders) { return []; }

    $part_of_speech_complete = true;
    $part_of_speech_by_word = ll_tools_get_object_term_slugs_map(
        array_keys($playable_genders),
        'part_of_speech',
        $part_of_speech_complete
    );
    if (!$part_of_speech_complete) {
        $complete = false;
        return [];
    }
    $nouns = array_filter($part_of_speech_by_word, static fn($slugs) => in_array('noun', $slugs, true));
    if (!$nouns) { return []; }

    $requires_audio_by_category = [];
    $requires_image_by_category = [];
    $needs_audio = false;
    $needs_image = false;
    foreach ($matched_by_category as $category_id => $_word_ids) {
        $category_id = (int) $category_id;
        $category_meta = isset($category_payload_lookup[$category_id]) && is_array($category_payload_lookup[$category_id])
            ? $category_payload_lookup[$category_id]
            : [];
        $prompt_type = sanitize_key((string) ($category_meta['prompt_type'] ?? 'audio'));
        $option_type = sanitize_key((string) ($category_meta['option_type'] ?? ($category_meta['mode'] ?? 'image')));
        $requires_audio = function_exists('ll_tools_quiz_requires_audio')
            ? ll_tools_quiz_requires_audio(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type)
            : ($prompt_type === 'audio' || in_array($option_type, ['audio', 'text_audio'], true));
        $requires_image = function_exists('ll_tools_quiz_requires_image')
            ? ll_tools_quiz_requires_image(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type)
            : ($prompt_type === 'image' || $option_type === 'image');
        $requires_audio_by_category[$category_id] = (bool) $requires_audio;
        $requires_image_by_category[$category_id] = (bool) $requires_image;
        $needs_audio = $needs_audio || (bool) $requires_audio;
        $needs_image = $needs_image || (bool) $requires_image;
    }

    $audio_presence_by_word = [];
    if ($needs_audio) {
        if (!function_exists('ll_tools_get_word_audio_presence_map')) {
            $complete = false;
            return [];
        }
        $audio_complete = true;
        $audio_presence_by_word = ll_tools_get_word_audio_presence_map(array_keys($nouns), $audio_complete);
        if (!$audio_complete) {
            $complete = false;
            return [];
        }
    }

    $image_presence_by_word = [];
    if ($needs_image) {
        if (!function_exists('ll_tools_get_word_effective_image_presence_map')) {
            $complete = false;
            return [];
        }
        $image_complete = true;
        $image_presence_by_word = ll_tools_get_word_effective_image_presence_map(array_keys($nouns), $image_complete);
        if (!$image_complete) {
            $complete = false;
            return [];
        }
    }

    $filtered = [];
    foreach ($matched_by_category as $category_id => $word_ids) {
        $category_id = (int) $category_id;
        if ($category_id <= 0) {
            continue;
        }
        foreach ((array) $word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0) {
                continue;
            }
            if (
                !isset($nouns[$word_id])
                || (!empty($requires_audio_by_category[$category_id]) && empty($audio_presence_by_word[$word_id]))
                || (!empty($requires_image_by_category[$category_id]) && empty($image_presence_by_word[$word_id]))
            ) {
                continue;
            }
            if (!isset($filtered[$category_id])) {
                $filtered[$category_id] = [];
            }
            $filtered[$category_id][] = $word_id;
        }
    }

    return $filtered;
}

function ll_tools_user_study_gender_launch_word_limits(int $wordset_id, int $selection_max_words): array {
    $first_cap = min(10, max(1, $selection_max_words));
    $review_cap = min(15, max(1, $selection_max_words));
    $first = max(1, min($first_cap, (int) apply_filters('ll_tools_user_study_gender_level_one_launch_max_words', $first_cap, $wordset_id)));
    $review = max(1, min($review_cap, (int) apply_filters('ll_tools_user_study_gender_review_launch_max_words', $review_cap, $wordset_id)));
    return [1 => $first, 2 => $review, 3 => $review];
}

/**
 * Build exact, starting-level-homogeneous Gender chunks.
 *
 * Level 1 is learn-like and intentionally smaller. Levels 2 and 3 are linear
 * practice flows and can use the normal 15-word transport cap. The output is
 * round-robin by level so a large slow Level 1 queue cannot starve review.
 *
 * @param array<int,int[]>                $matched_by_category
 * @param array<int,array<string,mixed>> $gender_progress_rows
 * @return array<int,array{category_ids:int[],word_ids:int[],details:array<string,int|bool>}>
 */
function ll_tools_build_user_study_gender_selection_launch_chunks(
    array $matched_by_category,
    array $gender_progress_rows,
    int $level_one_max_words = 10,
    int $review_max_words = 15,
    int $max_categories = 8,
    bool $randomize = false
): array {
    $level_one_max_words = max(1, min(10, $level_one_max_words));
    $review_max_words = max(1, min(15, $review_max_words));
    $max_categories = max(1, min(8, $max_categories));

    $seen_word_ids = [];
    $matched_by_level = [1 => [], 2 => [], 3 => []];
    foreach ($matched_by_category as $category_id => $word_ids) {
        $category_id = (int) $category_id;
        if ($category_id <= 0) {
            continue;
        }
        foreach ((array) $word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0 || isset($seen_word_ids[$word_id])) {
                continue;
            }
            $seen_word_ids[$word_id] = true;
            $progress_row = isset($gender_progress_rows[$word_id]) && is_array($gender_progress_rows[$word_id])
                ? $gender_progress_rows[$word_id]
                : [];
            $gender_progress = ll_tools_get_progress_row_gender_progress($progress_row);
            $level = empty($gender_progress)
                ? 1
                : ll_tools_user_progress_normalize_gender_level($gender_progress['level'] ?? 1);
            if (!isset($matched_by_level[$level][$category_id])) {
                $matched_by_level[$level][$category_id] = [];
            }
            $matched_by_level[$level][$category_id][] = $word_id;
        }
    }

    $chunks_by_level = [1 => [], 2 => [], 3 => []];
    foreach ([1, 2, 3] as $level) {
        if (empty($matched_by_level[$level])) {
            continue;
        }
        $max_words = ($level === 1) ? $level_one_max_words : $review_max_words;
        $level_chunks = ll_tools_build_user_study_selection_launch_chunks(
            $matched_by_level[$level],
            $max_words,
            $max_categories,
            1
        );
        if (!ll_tools_validate_user_study_selection_launch_chunks(
            $level_chunks,
            $matched_by_level[$level],
            $max_words,
            $max_categories,
            1
        )) {
            return [];
        }
        if ($randomize) {
            shuffle($level_chunks);
        }
        foreach ($level_chunks as $chunk) {
            $chunk['details'] = [
                'gender_level' => $level,
                'gender_auto_continue' => $level > 1,
            ];
            $chunks_by_level[$level][] = $chunk;
        }
    }

    $chunks = [];
    do {
        $added = false;
        foreach ([1, 2, 3] as $level) {
            if (empty($chunks_by_level[$level])) {
                continue;
            }
            $chunks[] = array_shift($chunks_by_level[$level]);
            $added = true;
        }
    } while ($added);

    return $chunks;
}

/**
 * Normalize a learning prompt type for category compatibility comparisons.
 */
function ll_tools_user_study_learning_prompt_compatibility_type($value): string {
    $key = strtolower(trim((string) $value));
    if (in_array($key, ['text_title', 'text_translation'], true)) {
        return 'text';
    }
    if (in_array($key, ['audio_text_title', 'audio_text_translation'], true)) {
        return 'audio_text';
    }
    if (in_array($key, ['image_text_title', 'image_text_translation'], true)) {
        return 'image_text';
    }
    return $key !== '' ? $key : 'audio';
}

/**
 * Normalize a learning option type for category compatibility comparisons.
 */
function ll_tools_user_study_learning_option_compatibility_type($value): string {
    $key = strtolower(trim((string) $value));
    if (in_array($key, ['text_title', 'text_translation'], true)) {
        return 'text';
    }
    return $key !== '' ? $key : 'image';
}

/**
 * Build the canonical category compatibility key used by Learning launches.
 *
 * Keep this in sync with getCategoryCompatibilityKey() in js/wordset-pages.js.
 *
 * @param array<string,mixed> $category_meta
 */
function ll_tools_user_study_learning_compatibility_key(array $category_meta): string {
    $aspect_bucket = trim((string) ($category_meta['aspect_bucket'] ?? ''));
    if ($aspect_bucket === '') {
        $aspect_bucket = 'no-image';
    }

    $sign_language_mode = !empty($category_meta['sign_language_mode']);
    $learning_prompt_type = trim((string) ($category_meta['learning_prompt_type'] ?? ''));
    $learning_option_type = trim((string) ($category_meta['learning_option_type'] ?? ''));
    $prompt_type = $learning_prompt_type !== ''
        ? $learning_prompt_type
        : ($sign_language_mode ? 'image' : (string) ($category_meta['prompt_type'] ?? 'audio'));
    $option_type = $learning_option_type !== ''
        ? $learning_option_type
        : ($sign_language_mode
            ? 'image'
            : (string) ($category_meta['option_type'] ?? ($category_meta['mode'] ?? 'image')));

    return $aspect_bucket
        . '|'
        . ll_tools_user_study_learning_prompt_compatibility_type($prompt_type)
        . '->'
        . ll_tools_user_study_learning_option_compatibility_type($option_type);
}

/**
 * Match distinct review words to as many required choices as possible.
 * A flexible group can give its first pick to one with no other choice.
 * Callers decide whether to reject the plan or omit an unmatched batch.
 *
 * @return array<int,int> Slot index to word ID.
 */
function ll_tools_match_learning_filler_slots(array $slot_group_keys, array $filler_category_lookups_by_group): array {
    $word_slot_lookup = [];
    $slot_word_lookup = [];
    $try_assign_slot = null;
    $try_assign_slot = static function (int $slot_index, array &$visited_word_lookup) use (
        &$try_assign_slot,
        &$word_slot_lookup,
        &$slot_word_lookup,
        $slot_group_keys,
        $filler_category_lookups_by_group
    ): bool {
        $compatibility_key = (string) ($slot_group_keys[$slot_index] ?? '');
        foreach (array_keys((array) ($filler_category_lookups_by_group[$compatibility_key] ?? [])) as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0 || isset($visited_word_lookup[$word_id])) {
                continue;
            }
            $visited_word_lookup[$word_id] = true;
            $assigned_slot_index = $word_slot_lookup[$word_id] ?? null;
            if (
                $assigned_slot_index === null
                || $try_assign_slot((int) $assigned_slot_index, $visited_word_lookup)
            ) {
                $word_slot_lookup[$word_id] = $slot_index;
                $slot_word_lookup[$slot_index] = $word_id;
                return true;
            }
        }
        return false;
    };

    foreach (array_keys($slot_group_keys) as $slot_index) {
        $visited_word_lookup = [];
        $try_assign_slot((int) $slot_index, $visited_word_lookup);
    }

    return $slot_word_lookup;
}

/**
 * Build bounded, presentation-compatible Learning chunks.
 *
 * Target IDs are assigned to their first eligible category exactly once. A
 * short chunk may then use non-target words from the same compatibility group
 * as filler, but target and filler identities remain distinct in the contract.
 * A shorter minimum is allowed for a complete single category or a new-words-only selection.
 *
 * @param array<int,int[]>              $matched_by_category
 * @param array<int,int[]>              $word_ids_by_category
 * @param array<int,array<string,mixed>> $category_payload_lookup
 * @param array<int,string>             $word_recency_lookup
 * @return array<int,array{category_ids:int[],word_ids:int[],target_word_ids:int[],compatibility_key:string}>|WP_Error
 */
function ll_tools_build_user_study_learning_selection_launch_chunks(
    array $matched_by_category,
    array $word_ids_by_category,
    array $category_payload_lookup,
    int $max_words = 15,
    int $max_categories = 8,
    int $preferred_max_words = 12,
    array $word_recency_lookup = [],
    int $minimum_words = 8,
    bool $randomize = false
) {
    $max_words = max(8, min(15, $max_words));
    $preferred_max_words = max($minimum_words, min($max_words, $preferred_max_words));
    $max_categories = max(1, min(8, $max_categories));
    $unlaunchable = static function (): WP_Error {
        return new WP_Error(
            'learning_selection_unlaunchable',
            __('No quiz words are available for this selection.', 'll-tools-text-domain')
        );
    };

    $category_group_lookup = [];
    $group_category_ids = [];
    foreach ($word_ids_by_category as $category_id => $word_ids) {
        $category_id = (int) $category_id;
        $category_meta = $category_payload_lookup[$category_id] ?? null;
        if (
            $category_id <= 0
            || !is_array($word_ids)
            || !is_array($category_meta)
            || !ll_tools_category_meta_supports_progress_mode('learning', $category_meta)
        ) {
            continue;
        }
        $compatibility_key = ll_tools_user_study_learning_compatibility_key($category_meta);
        $category_group_lookup[$category_id] = $compatibility_key;
        if (!isset($group_category_ids[$compatibility_key])) {
            $group_category_ids[$compatibility_key] = [];
        }
        $group_category_ids[$compatibility_key][] = $category_id;
    }

    $target_owner_lookup = [];
    $targets_by_group = [];
    foreach ($matched_by_category as $category_id => $word_ids) {
        $category_id = (int) $category_id;
        $compatibility_key = $category_group_lookup[$category_id] ?? '';
        if ($category_id <= 0 || $compatibility_key === '' || !is_array($word_ids)) {
            continue;
        }
        foreach ($word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0 || isset($target_owner_lookup[$word_id])) {
                continue;
            }
            $target_owner_lookup[$word_id] = $category_id;
            if (!isset($targets_by_group[$compatibility_key])) {
                $targets_by_group[$compatibility_key] = [];
            }
            if (!isset($targets_by_group[$compatibility_key][$category_id])) {
                $targets_by_group[$compatibility_key][$category_id] = [];
            }
            $targets_by_group[$compatibility_key][$category_id][] = $word_id;
        }
    }
    if (empty($target_owner_lookup)) {
        return [];
    }

    $target_lookup = array_fill_keys(array_keys($target_owner_lookup), true);
    $draft_chunks = [];
    $filler_need_by_group = [];
    $filler_category_lookups_by_group = [];
    foreach ($targets_by_group as $compatibility_key => $group_targets_by_category) {
        $group_target_lookup = [];
        foreach ($group_targets_by_category as $group_target_word_ids) {
            foreach ((array) $group_target_word_ids as $group_target_word_id) {
                $group_target_word_id = (int) $group_target_word_id;
                if ($group_target_word_id > 0) {
                    $group_target_lookup[$group_target_word_id] = true;
                }
            }
        }
        $group_target_count = count($group_target_lookup);
        // Totals from 13 through 15 cannot be split into two complete
        // eight-word Learning sets without repeating targets. Keep that one
        // unavoidable set under the hard cap; all other groups use the gentler
        // preferred cap so large selections do not become a chain of 15-word
        // quadratic rounds.
        $target_chunk_max_words = (
            $group_target_count > $preferred_max_words
            && $group_target_count <= $max_words
        ) ? $max_words : $preferred_max_words;
        $target_chunks = ll_tools_build_user_study_selection_launch_chunks(
            $group_targets_by_category,
            $target_chunk_max_words,
            $max_categories,
            1,
            $word_recency_lookup
        );
        if (empty($target_chunks)) {
            return $unlaunchable();
        }

        $compatible_category_ids = array_values(array_map(
            'intval',
            (array) ($group_category_ids[$compatibility_key] ?? [])
        ));
        $filler_category_lookups_by_group[$compatibility_key] = [];
        foreach ($compatible_category_ids as $filler_category_id) {
            $filler_category_id = (int) $filler_category_id;
            if (
                $filler_category_id <= 0
                || ($category_group_lookup[$filler_category_id] ?? '') !== $compatibility_key
            ) {
                continue;
            }
            foreach ((array) ($word_ids_by_category[$filler_category_id] ?? []) as $filler_word_id) {
                $filler_word_id = (int) $filler_word_id;
                if ($filler_word_id <= 0 || isset($target_lookup[$filler_word_id])) {
                    continue;
                }
                if (!isset($filler_category_lookups_by_group[$compatibility_key][$filler_word_id])) {
                    $filler_category_lookups_by_group[$compatibility_key][$filler_word_id] = [];
                }
                $filler_category_lookups_by_group[$compatibility_key][$filler_word_id][$filler_category_id] = true;
            }
        }

        foreach ($target_chunks as $target_chunk) {
            $target_word_ids = array_values(array_unique(array_filter(array_map(
                'intval',
                (array) ($target_chunk['word_ids'] ?? [])
            ), static function (int $word_id): bool {
                return $word_id > 0;
            })));
            $chunk_category_ids = array_values(array_unique(array_filter(array_map(
                'intval',
                (array) ($target_chunk['category_ids'] ?? [])
            ), static function (int $category_id): bool {
                return $category_id > 0;
            })));
            if (
                empty($target_word_ids)
                || empty($chunk_category_ids)
                || count($target_word_ids) > $max_words
                || count($chunk_category_ids) > $max_categories
            ) {
                return $unlaunchable();
            }

            $filler_need = max(0, $minimum_words - count($target_word_ids));
            $filler_need_by_group[$compatibility_key] = (int) ($filler_need_by_group[$compatibility_key] ?? 0)
                + $filler_need;
            $draft_chunks[] = [
                'category_ids' => $chunk_category_ids,
                'target_word_ids' => $target_word_ids,
                'compatibility_key' => (string) $compatibility_key,
                'filler_need' => $filler_need,
            ];
        }
    }

    /*
     * Allocate fillers across all compatibility groups before building any
     * chunk. A word can belong to categories with different presentation
     * contracts, so sequential greedy allocation can strand a constrained
     * later group. This capacity matching rehomes earlier assignments when a
     * shared filler is the only option for another group.
     */
    $filler_group_keys = array_keys(array_filter(
        $filler_need_by_group,
        static function (int $needed): bool {
            return $needed > 0;
        }
    ));
    usort($filler_group_keys, static function (string $left, string $right) use (
        $filler_need_by_group,
        $filler_category_lookups_by_group
    ): int {
        $left_candidates = count((array) ($filler_category_lookups_by_group[$left] ?? []));
        $right_candidates = count((array) ($filler_category_lookups_by_group[$right] ?? []));
        $left_slack = $left_candidates - (int) ($filler_need_by_group[$left] ?? 0);
        $right_slack = $right_candidates - (int) ($filler_need_by_group[$right] ?? 0);
        if ($left_slack !== $right_slack) {
            return $left_slack <=> $right_slack;
        }
        if ($left_candidates !== $right_candidates) {
            return $left_candidates <=> $right_candidates;
        }
        return strcmp($left, $right);
    });

    $slot_group_keys = [];
    foreach ($filler_group_keys as $compatibility_key) {
        $filler_need = (int) ($filler_need_by_group[$compatibility_key] ?? 0);
        if (count((array) ($filler_category_lookups_by_group[$compatibility_key] ?? [])) < $filler_need) {
            return $unlaunchable();
        }
        for ($slot_index = 0; $slot_index < $filler_need; $slot_index++) {
            $slot_group_keys[] = $compatibility_key;
        }
    }

    $slot_word_lookup = ll_tools_match_learning_filler_slots($slot_group_keys, $filler_category_lookups_by_group);
    if (count($slot_word_lookup) !== count($slot_group_keys)) { return $unlaunchable(); }

    $assigned_fillers_by_group = [];
    foreach ($slot_word_lookup as $slot_index => $word_id) {
        $compatibility_key = (string) ($slot_group_keys[(int) $slot_index] ?? '');
        if ($compatibility_key === '') {
            return $unlaunchable();
        }
        if (!isset($assigned_fillers_by_group[$compatibility_key])) {
            $assigned_fillers_by_group[$compatibility_key] = [];
        }
        $assigned_fillers_by_group[$compatibility_key][] = (int) $word_id;
    }

    $planned_word_lookup = [];
    $planned_target_lookup = [];
    $planned_word_owner_lookup = $target_owner_lookup;
    $assigned_filler_offsets = [];
    $chunks = [];
    foreach ($draft_chunks as $draft_chunk) {
        $compatibility_key = (string) ($draft_chunk['compatibility_key'] ?? '');
        $target_word_ids = array_values(array_map('intval', (array) ($draft_chunk['target_word_ids'] ?? [])));
        $launch_word_ids = $target_word_ids;
        $chunk_word_lookup = array_fill_keys($launch_word_ids, true);
        $chunk_category_ids = array_values(array_map('intval', (array) ($draft_chunk['category_ids'] ?? [])));
        $chunk_category_lookup = array_fill_keys($chunk_category_ids, true);
        $filler_need = (int) ($draft_chunk['filler_need'] ?? 0);
        $filler_offset = (int) ($assigned_filler_offsets[$compatibility_key] ?? 0);

        for ($filler_index = 0; $filler_index < $filler_need; $filler_index++) {
            $filler_word_id = (int) ($assigned_fillers_by_group[$compatibility_key][$filler_offset] ?? 0);
            $filler_offset++;
            $filler_category_lookup = (array) (
                $filler_category_lookups_by_group[$compatibility_key][$filler_word_id] ?? []
            );
            $filler_category_id = 0;
            foreach (array_keys($filler_category_lookup) as $candidate_category_id) {
                $candidate_category_id = (int) $candidate_category_id;
                if (isset($chunk_category_lookup[$candidate_category_id])) {
                    $filler_category_id = $candidate_category_id;
                    break;
                }
            }
            if ($filler_category_id <= 0) {
                $filler_category_id = (int) (array_key_first($filler_category_lookup) ?? 0);
            }
            if (
                $filler_word_id <= 0
                || $filler_category_id <= 0
                || isset($target_lookup[$filler_word_id])
                || isset($planned_word_lookup[$filler_word_id])
                || isset($chunk_word_lookup[$filler_word_id])
                || ($category_group_lookup[$filler_category_id] ?? '') !== $compatibility_key
                || (!isset($chunk_category_lookup[$filler_category_id]) && count($chunk_category_ids) >= $max_categories)
            ) {
                return $unlaunchable();
            }
            $launch_word_ids[] = $filler_word_id;
            $chunk_word_lookup[$filler_word_id] = true;
            $planned_word_owner_lookup[$filler_word_id] = $filler_category_id;
            if (!isset($chunk_category_lookup[$filler_category_id])) {
                $chunk_category_lookup[$filler_category_id] = true;
                $chunk_category_ids[] = $filler_category_id;
            }
        }
        $assigned_filler_offsets[$compatibility_key] = $filler_offset;

        if (
            count($launch_word_ids) < $minimum_words
            || count($launch_word_ids) > $max_words
            || count($chunk_category_ids) > $max_categories
        ) {
            return $unlaunchable();
        }

        $expected_category_lookup = [];
        foreach ($launch_word_ids as $word_id) {
            $word_id = (int) $word_id;
            $owner_category_id = (int) ($planned_word_owner_lookup[$word_id] ?? 0);
            if (
                $word_id <= 0
                || $owner_category_id <= 0
                || isset($planned_word_lookup[$word_id])
                || ($category_group_lookup[$owner_category_id] ?? '') !== $compatibility_key
            ) {
                return $unlaunchable();
            }
            $expected_category_lookup[$owner_category_id] = true;
            $planned_word_lookup[$word_id] = true;
        }
        foreach ($target_word_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0 || isset($planned_target_lookup[$word_id])) {
                return $unlaunchable();
            }
            $planned_target_lookup[$word_id] = true;
        }
        $chunk_category_lookup = array_fill_keys($chunk_category_ids, true);
        if (
            count($chunk_category_lookup) !== count($expected_category_lookup)
            || !empty(array_diff_key($chunk_category_lookup, $expected_category_lookup))
            || !empty(array_diff_key($expected_category_lookup, $chunk_category_lookup))
        ) {
            return $unlaunchable();
        }

        $chunks[] = [
            'category_ids' => $chunk_category_ids,
            'word_ids' => $launch_word_ids,
            'target_word_ids' => $target_word_ids,
            'compatibility_key' => $compatibility_key,
        ];
    }

    if (
        count($planned_target_lookup) !== count($target_lookup)
        || !empty(array_diff_key($target_lookup, $planned_target_lookup))
        || !empty(array_diff_key($planned_target_lookup, $target_lookup))
    ) {
        return $unlaunchable();
    }

    if ($randomize) {
        shuffle($chunks);
    }
    return ll_tools_user_study_order_launch_chunks_by_recency($chunks, $word_recency_lookup);
}

/**
 * Build a complete bounded chunk plan for a learner's multi-category launch.
 *
 * This deliberately resolves only IDs and progress state. Quiz media is fetched
 * afterward for one bounded chunk at a time, avoiding a full payload drain for
 * every selected category while preserving the complete matching word set.
 *
 * @param int[] $candidate_word_ids Optional exact canonical target IDs.
 * @param int[] $pending_outcome_word_ids Recent Self Check outcomes awaiting sync.
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_build_user_study_selection_launch_plan(
    int $user_id,
    int $wordset_id,
    array $requested_category_ids,
    string $criteria = '',
    string $mode = 'practice',
    array $candidate_word_ids = [],
    bool $randomize = false,
    array $pending_outcome_word_ids = []
) {
    global $wpdb;

    $user_id = max(0, $user_id);
    $wordset_id = max(0, $wordset_id);
    if ($user_id <= 0 || $wordset_id <= 0) {
        return new WP_Error('invalid_scope', __('Invalid request.', 'll-tools-text-domain'));
    }

    $criteria = ll_tools_normalize_user_study_priority_focus($criteria);
    $mode = ll_tools_normalize_progress_mode($mode);
    if ($mode === '') {
        $mode = 'practice';
    }
    $young_child = ll_tools_is_young_child_profile($user_id);
    if ((!ll_tools_child_profile_allows_advanced_quizzes($user_id) && !in_array($mode, ll_tools_get_study_launch_mode_order(true, $user_id), true))
        || ($criteria === 'starred' && !ll_tools_child_profile_allows_stars($user_id))
        || ($criteria === 'hard' && $young_child)) {
        return new WP_Error('invalid_scope', __('Invalid request.', 'll-tools-text-domain'));
    }
    $candidate_word_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    $has_exact_candidate_scope = !empty($candidate_word_ids);
    // The selection bar can target the last new word without adding studied words to Learn.
    $new_only = $criteria === 'new' && !$has_exact_candidate_scope;
    $learning_min_words = $new_only ? 1 : 8;
    $candidate_word_lookup = $has_exact_candidate_scope
        ? array_fill_keys($candidate_word_ids, true)
        : [];

    $requested_category_ids = array_values(array_unique(array_filter(array_map('intval', $requested_category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));
    if (empty($requested_category_ids)) {
        return new WP_Error('empty_scope', __('Select at least one category.', 'll-tools-text-domain'));
    }
    if ($young_child) {
        $unlocked = ll_tools_child_profile_unlocked_quiz_category_ids($wordset_id, $user_id, $complete, $mode);
        if (!$complete) {
            return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
        }
        $requested_category_ids = array_intersect($requested_category_ids, $unlocked);
    }

    $goals = ll_tools_get_user_study_goals($user_id);
    $ignored_lookup = array_fill_keys(
        ll_tools_user_progress_normalize_positive_ids((array) ($goals['ignored_category_ids'] ?? [])),
        true
    );
    $category_ids = array_values(array_filter(
        $requested_category_ids,
        static function (int $category_id) use ($ignored_lookup): bool {
            return !isset($ignored_lookup[$category_id]);
        }
    ));
    if (empty($category_ids)) {
        return new WP_Error('empty_scope', __('No quiz words are available for this selection.', 'll-tools-text-domain'));
    }

    // Membership resolution already remaps wordset-isolated categories and
    // applies visibility/quizzability checks. Reusing its persistent ID map is
    // substantially cheaper than rebuilding every category card and preview.
    $membership_complete = true;
    $direct_word_ids_by_category = [];
    $wpdb->last_error = '';
    $word_ids_by_category = ll_tools_user_progress_analytics_word_ids_by_category(
        $category_ids,
        $wordset_id,
        $membership_complete,
        $direct_word_ids_by_category
    );
    if (!$membership_complete || $wpdb->last_error !== '') {
        return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
    }
    $validated_category_lookup = array_fill_keys(
        ll_tools_user_progress_normalize_positive_ids(array_keys($word_ids_by_category)),
        true
    );
    $category_ids = array_values(array_filter(
        $category_ids,
        static function (int $category_id) use ($validated_category_lookup): bool {
            return isset($validated_category_lookup[$category_id]);
        }
    ));
    if (empty($category_ids)) {
        return new WP_Error('empty_scope', __('No quiz words are available for this selection.', 'll-tools-text-domain'));
    }
    $word_ids_by_category = ll_tools_user_progress_order_word_ids_by_category($word_ids_by_category, $category_ids);

    $category_payload_lookup = [];
    if (in_array($mode, ['learning', 'self-check', 'gender'], true)) {
        $category_payload_complete = true;
        $category_payload_lookup = ll_tools_user_progress_selection_category_payload_map(
            $category_ids,
            $wordset_id,
            $category_payload_complete
        );
        if (!$category_payload_complete || $wpdb->last_error !== '') {
            return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
        }
        $category_ids = array_values(array_filter(
            $category_ids,
            static function (int $category_id) use ($mode, $category_payload_lookup): bool {
                if (!isset($category_payload_lookup[$category_id])) {
                    return false;
                }
                // Gender eligibility is resolved against the exact word/media
                // projection below. Older warm category aggregates did not carry
                // gender_supported, so it must not be the authoritative gate here.
                return $mode === 'gender'
                    || ll_tools_category_meta_supports_progress_mode($mode, $category_payload_lookup[$category_id]);
            }
        ));
        if (empty($category_ids)) {
            return new WP_Error('empty_scope', __('No quiz words are available for this selection.', 'll-tools-text-domain'));
        }
    } else {
        foreach ($category_ids as $category_id) {
            $category_payload_lookup[$category_id] = ['id' => $category_id];
        }
    }

    $limits = ll_tools_user_study_selection_launch_limits($wordset_id);

    $all_word_ids = [];
    foreach ($category_ids as $category_id) {
        foreach ((array) ($word_ids_by_category[$category_id] ?? []) as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id > 0) {
                $all_word_ids[$word_id] = $word_id;
            }
        }
    }
    $all_word_ids = array_values($all_word_ids);
    if (ll_tools_child_profile_age_range($user_id) !== '') {
        $all_word_ids = ll_tools_child_profile_filter_word_ids($all_word_ids, $user_id, $visible_complete);
        if (!$visible_complete) {
            return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
        }
        $visible = array_fill_keys($all_word_ids, true);
        foreach ($word_ids_by_category as &$member_ids) {
            // The Learn planner can also draw filler from this map.
            $member_ids = array_values(array_filter($member_ids, static fn($id): bool => isset($visible[$id])));
        }
        unset($member_ids);
    }
    if (empty($all_word_ids)) {
        $empty_plan = [
            'category_ids' => [],
            'word_ids' => [],
            'chunks' => [],
            'criteria' => $criteria,
            'mode' => $mode,
            'matched_count' => 0,
            'planned_count' => 0,
            'chunk_count' => 0,
            'truncated' => false,
        ];
        if ($mode === 'learning') {
            $learning_max_words = max(8, min(15, (int) ($limits['max_words'] ?? 15)));
            $learning_preferred_max_words = max(8, min($learning_max_words, (int) apply_filters(
                'll_tools_user_study_learning_selection_launch_preferred_max_words',
                min(12, $learning_max_words),
                $wordset_id
            )));
            $empty_plan['target_word_ids'] = [];
            $empty_plan['compatibility_key'] = '';
            $empty_plan['expanded_count'] = 0;
            $empty_plan['minimum_words'] = $learning_min_words;
            $empty_plan['maximum_words'] = $learning_max_words;
            $empty_plan['preferred_maximum_words'] = $learning_preferred_max_words;
        }
        return $empty_plan;
    }

    $progress_rows = [];
    $needs_progress_filter = !$has_exact_candidate_scope && in_array($criteria, ['new', 'studied', 'learned', 'hard'], true);
    if ($mode === 'learning' || $needs_progress_filter) {
        $progress_complete = true;
        $wpdb->last_error = '';
        // Exact selections are already filtered. Read only their in-scope IDs
        // for rotation instead of reading progress for the entire wordset.
        $progress_word_ids = ($mode === 'learning' && $has_exact_candidate_scope)
            ? array_values(array_intersect($all_word_ids, $candidate_word_ids))
            : $all_word_ids;
        if (!$needs_progress_filter) {
            $progress_rows = ll_tools_get_user_word_recency_planning_rows($user_id, $progress_word_ids, $progress_complete);
        } else {
            $progress_rows = function_exists('ll_tools_get_user_word_progress_summary_rows')
                ? ll_tools_get_user_word_progress_summary_rows($user_id, $progress_word_ids, $progress_complete)
                : ll_tools_get_user_word_progress_rows($user_id, $progress_word_ids);
        }
        if (!$progress_complete || $wpdb->last_error !== '') {
            return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
        }
    }

    $starred_lookup = [];
    if (!$has_exact_candidate_scope && $criteria === 'starred') {
        $starred_word_ids = function_exists('ll_tools_get_user_study_starred_word_ids')
            ? ll_tools_get_user_study_starred_word_ids($user_id)
            : (array) ((ll_tools_get_user_study_state($user_id))['starred_word_ids'] ?? []);
        foreach ($starred_word_ids as $starred_word_id) {
            $starred_word_id = (int) $starred_word_id;
            if ($starred_word_id > 0) {
                $starred_lookup[$starred_word_id] = true;
            }
        }
    }

    $matched_by_category = [];
    $matched_word_lookup = [];
    foreach ($category_ids as $category_id) {
        $category_matches = [];
        foreach ((array) ($word_ids_by_category[$category_id] ?? []) as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0) {
                continue;
            }
            $progress_row = isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id])
                ? $progress_rows[$word_id]
                : null;
            if ($has_exact_candidate_scope) {
                if (!isset($candidate_word_lookup[$word_id])) {
                    continue;
                }
            } elseif (
                $criteria !== ''
                && !ll_tools_user_study_word_matches_priority_focus($word_id, $progress_row, $criteria, $starred_lookup)
            ) {
                continue;
            }
            $category_matches[$word_id] = $word_id;
            $matched_word_lookup[$word_id] = true;
        }
        if (!empty($category_matches)) {
            $matched_by_category[$category_id] = array_values($category_matches);
        }
    }

    if ($mode === 'self-check' && !empty($matched_word_lookup)) {
        $reference_complete = true;
        $eligible_lookup = array_fill_keys(
            ll_tools_get_self_check_reference_word_ids(array_keys($matched_word_lookup), $reference_complete),
            true
        );
        if (!$reference_complete) {
            return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
        }
        $matched_word_lookup = array_intersect_key($matched_word_lookup, $eligible_lookup);
        foreach ($matched_by_category as $category_id => $word_ids) {
            $category_matches = array_values(array_filter($word_ids, static fn(int $word_id): bool => isset($eligible_lookup[$word_id])));
            if (empty($category_matches)) {
                unset($matched_by_category[$category_id]);
            } else {
                $matched_by_category[$category_id] = $category_matches;
            }
        }
    }

    if ($mode === 'gender' && !empty($matched_by_category)) {
        foreach ($matched_by_category as $category_id => $word_ids) {
            $direct_lookup = array_fill_keys(
                ll_tools_user_progress_normalize_positive_ids(
                    (array) ($direct_word_ids_by_category[(int) $category_id] ?? [])
                ),
                true
            );
            $direct_matches = array_values(array_filter(
                ll_tools_user_progress_normalize_positive_ids((array) $word_ids),
                static function (int $word_id) use ($direct_lookup): bool {
                    return isset($direct_lookup[$word_id]);
                }
            ));
            if (empty($direct_matches)) {
                unset($matched_by_category[$category_id]);
                continue;
            }
            $matched_by_category[$category_id] = $direct_matches;
        }

        $gender_matches_complete = true;
        $matched_by_category = ll_tools_filter_user_study_gender_selection_matches(
            $matched_by_category,
            $wordset_id,
            $category_payload_lookup,
            $gender_matches_complete
        );
        if (!$gender_matches_complete || $wpdb->last_error !== '') {
            return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
        }
        $matched_word_lookup = [];
        foreach ($matched_by_category as $word_ids) {
            foreach ((array) $word_ids as $word_id) {
                $word_id = (int) $word_id;
                if ($word_id > 0) {
                    $matched_word_lookup[$word_id] = true;
                }
            }
        }
    }

    $matched_count = count($matched_word_lookup);
    if ($matched_count === 0) {
        $empty_plan = [
            'category_ids' => [],
            'word_ids' => [],
            'chunks' => [],
            'criteria' => $criteria,
            'mode' => $mode,
            'matched_count' => 0,
            'planned_count' => 0,
            'chunk_count' => 0,
            'truncated' => false,
        ];
        if ($mode === 'learning') {
            $learning_max_words = max(8, min(15, (int) ($limits['max_words'] ?? 15)));
            $learning_preferred_max_words = max(8, min($learning_max_words, (int) apply_filters(
                'll_tools_user_study_learning_selection_launch_preferred_max_words',
                min(12, $learning_max_words),
                $wordset_id
            )));
            $empty_plan['target_word_ids'] = [];
            $empty_plan['compatibility_key'] = '';
            $empty_plan['expanded_count'] = 0;
            $empty_plan['minimum_words'] = $learning_min_words;
            $empty_plan['maximum_words'] = $learning_max_words;
            $empty_plan['preferred_maximum_words'] = $learning_preferred_max_words;
        }
        return $empty_plan;
    }

    if ($randomize) {
        // Shuffle eligible IDs before the first chunk is chosen. Category
        // ownership, Learn recency and Gender levels still govern grouping.
        foreach ($matched_by_category as &$word_ids) {
            shuffle($word_ids);
        }
        unset($word_ids);
    }

    if ($mode === 'gender') {
        $gender_limits = ll_tools_user_study_gender_launch_word_limits($wordset_id, (int) ($limits['max_words'] ?? 15));
        $level_one_max_words = $gender_limits[1];
        $review_max_words = $gender_limits[2];
        $gender_word_ids = array_values(array_map('intval', array_keys($matched_word_lookup)));
        $gender_progress_complete = true;
        $gender_progress_rows = ll_tools_get_user_word_gender_planning_rows(
            $user_id,
            $gender_word_ids,
            $gender_progress_complete
        );
        if (!$gender_progress_complete || $wpdb->last_error !== '') {
            return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
        }

        $gender_chunks = ll_tools_build_user_study_gender_selection_launch_chunks(
            $matched_by_category,
            $gender_progress_rows,
            $level_one_max_words,
            $review_max_words,
            (int) ($limits['hard_max_categories'] ?? 8),
            $randomize
        );
        if (empty($gender_chunks)) {
            return new WP_Error('selection_plan_unlaunchable', __('No quiz words are available for this selection.', 'll-tools-text-domain'));
        }

        $planned_gender_word_lookup = [];
        foreach ($gender_chunks as $gender_chunk) {
            foreach ((array) ($gender_chunk['word_ids'] ?? []) as $word_id) {
                $word_id = (int) $word_id;
                if ($word_id > 0) {
                    $planned_gender_word_lookup[$word_id] = true;
                }
            }
        }
        if (count($planned_gender_word_lookup) !== $matched_count) {
            return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
        }

        $first_gender_chunk = isset($gender_chunks[0]) && is_array($gender_chunks[0])
            ? $gender_chunks[0]
            : ['category_ids' => [], 'word_ids' => [], 'details' => []];

        return [
            'category_ids' => array_values(array_map('intval', (array) ($first_gender_chunk['category_ids'] ?? []))),
            'word_ids' => array_values(array_map('intval', (array) ($first_gender_chunk['word_ids'] ?? []))),
            'chunks' => $gender_chunks,
            'criteria' => $criteria,
            'mode' => $mode,
            'matched_count' => $matched_count,
            'planned_count' => count($planned_gender_word_lookup),
            'chunk_count' => count($gender_chunks),
            'level_one_maximum_words' => $level_one_max_words,
            'review_maximum_words' => $review_max_words,
            'truncated' => false,
        ];
    }
    if ($mode === 'learning') {
        $word_recency_lookup = [];
        foreach ($progress_rows as $word_id => $progress_row) {
            $word_recency_lookup[(int) $word_id] = (string) ($progress_row['last_seen_at'] ?? '');
        }
        $learning_max_words = max(8, min(15, (int) ($limits['max_words'] ?? 15)));
        $learning_preferred_max_words = max(8, min($learning_max_words, (int) apply_filters(
            'll_tools_user_study_learning_selection_launch_preferred_max_words',
            min(12, $learning_max_words),
            $wordset_id
        )));
        $quiz_min_words = max(LL_TOOLS_MIN_WORDS_PER_QUIZ, (int) apply_filters(
            'll_tools_quiz_min_words',
            LL_TOOLS_MIN_WORDS_PER_QUIZ
        ));
        if (
            count($requested_category_ids) === 1
            && $criteria === ''
            && !$has_exact_candidate_scope
            && $matched_count >= $quiz_min_words
            && $matched_count < $learning_min_words
        ) {
            $learning_min_words = LL_TOOLS_MIN_WORDS_PER_QUIZ;
        }
        $learning_chunks = ll_tools_build_user_study_learning_selection_launch_chunks(
            $matched_by_category,
            $new_only ? $matched_by_category : $word_ids_by_category,
            $category_payload_lookup,
            $learning_max_words,
            (int) ($limits['hard_max_categories'] ?? 8),
            $learning_preferred_max_words,
            $word_recency_lookup,
            $learning_min_words,
            $randomize
        );
        if (is_wp_error($learning_chunks)) {
            return $learning_chunks;
        }

        $first_learning_chunk = isset($learning_chunks[0]) && is_array($learning_chunks[0])
            ? $learning_chunks[0]
            : [
                'category_ids' => [],
                'word_ids' => [],
                'target_word_ids' => [],
                'compatibility_key' => '',
            ];
        $planned_learning_word_lookup = [];
        $planned_learning_target_lookup = [];
        foreach ($learning_chunks as $learning_chunk) {
            foreach ((array) ($learning_chunk['word_ids'] ?? []) as $word_id) {
                $word_id = (int) $word_id;
                if ($word_id > 0) {
                    $planned_learning_word_lookup[$word_id] = true;
                }
            }
            foreach ((array) ($learning_chunk['target_word_ids'] ?? []) as $word_id) {
                $word_id = (int) $word_id;
                if ($word_id > 0) {
                    $planned_learning_target_lookup[$word_id] = true;
                }
            }
        }
        $planned_count = count($planned_learning_word_lookup);
        if (count($planned_learning_target_lookup) !== $matched_count || $planned_count < $matched_count) {
            return new WP_Error(
                'learning_selection_unlaunchable',
                __('No quiz words are available for this selection.', 'll-tools-text-domain')
            );
        }

        return [
            'category_ids' => array_values(array_map('intval', (array) ($first_learning_chunk['category_ids'] ?? []))),
            'word_ids' => array_values(array_map('intval', (array) ($first_learning_chunk['word_ids'] ?? []))),
            'target_word_ids' => array_values(array_map('intval', (array) ($first_learning_chunk['target_word_ids'] ?? []))),
            'compatibility_key' => (string) ($first_learning_chunk['compatibility_key'] ?? ''),
            'chunks' => $learning_chunks,
            'criteria' => $criteria,
            'mode' => $mode,
            'matched_count' => $matched_count,
            'planned_count' => $planned_count,
            'expanded_count' => max(0, $planned_count - $matched_count),
            'chunk_count' => count($learning_chunks),
            'minimum_words' => $learning_min_words,
            'maximum_words' => $learning_max_words,
            'preferred_maximum_words' => $learning_preferred_max_words,
            'truncated' => false,
        ];
    }
    [$minimum_words] = ll_tools_recommendation_session_word_bounds();
    $chunk_minimum_words = ($mode === 'self-check' || $new_only) ? 1 : $minimum_words;
    $rotate_starred_self_check = $criteria === 'starred' && $mode === 'self-check';
    if ($rotate_starred_self_check) {
        $chunks = ll_tools_build_starred_self_check_selection_chunks(
            $user_id,
            $wordset_id,
            $matched_by_category,
            $limits,
            $pending_outcome_word_ids
        );
    } else {
        $chunks = ll_tools_build_launchable_user_study_selection_chunks(
            $matched_by_category,
            (int) $limits['max_words'],
            (int) $limits['max_categories'],
            (int) $limits['hard_max_categories'],
            $chunk_minimum_words,
            (int) $limits['preferred_categories']
        );
    }
    if (is_wp_error($chunks)) {
        return $chunks;
    }
    if ($randomize && !$rotate_starred_self_check) {
        shuffle($chunks);
    }
    $first_chunk = isset($chunks[0]) && is_array($chunks[0])
        ? $chunks[0]
        : ['category_ids' => [], 'word_ids' => []];
    $planned_word_lookup = [];
    foreach ($chunks as $chunk) {
        foreach ((array) ($chunk['word_ids'] ?? []) as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id > 0) {
                $planned_word_lookup[$word_id] = true;
            }
        }
    }
    $planned_count = count($planned_word_lookup);
    if ($planned_count !== $matched_count) {
        return new WP_Error('selection_query_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'));
    }

    return [
        'category_ids' => array_values(array_map('intval', (array) ($first_chunk['category_ids'] ?? []))),
        'word_ids' => array_values(array_map('intval', (array) ($first_chunk['word_ids'] ?? []))),
        'chunks' => $chunks,
        'criteria' => $criteria,
        'mode' => $mode,
        'matched_count' => $matched_count,
        'planned_count' => $planned_count,
        'chunk_count' => count($chunks),
        'truncated' => false,
    ];
}

function ll_tools_user_study_selection_launch_plan_ajax() {
    if (!is_user_logged_in() || !ll_tools_user_study_can_access()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    check_ajax_referer('ll_user_study', 'nonce');

    $wordset_id = isset($_POST['wordset_id']) ? (int) wp_unslash((string) $_POST['wordset_id']) : 0;
    if (
        $wordset_id <= 0
        || (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_id))
    ) {
        wp_send_json_error(['message' => __('Invalid request.', 'll-tools-text-domain')], 400);
    }

    $category_ids = isset($_POST['category_ids']) ? (array) wp_unslash($_POST['category_ids']) : [];
    $max_input_categories = max(1, min(500, (int) apply_filters(
        'll_tools_user_study_selection_launch_input_category_limit',
        400,
        $wordset_id
    )));
    if (count($category_ids) > $max_input_categories) {
        wp_send_json_error(['message' => __('Invalid request.', 'll-tools-text-domain')], 400);
    }
    $candidate_word_ids = [];
    if (array_key_exists('candidate_word_ids', $_POST)) {
        $candidate_word_limit = max(1, min(5000, (int) apply_filters(
            'll_tools_user_study_selection_launch_candidate_word_id_limit',
            5000,
            $wordset_id
        )));
        $candidate_word_ids_raw = wp_unslash($_POST['candidate_word_ids']);
        $candidate_input_is_too_large = false;
        if (is_array($candidate_word_ids_raw)) {
            $candidate_input_is_too_large = count($candidate_word_ids_raw) > $candidate_word_limit;
        } elseif (is_scalar($candidate_word_ids_raw)) {
            $candidate_input_is_too_large = strlen((string) $candidate_word_ids_raw) > max(
                4096,
                min(131072, $candidate_word_limit * 24)
            );
        } else {
            $candidate_input_is_too_large = true;
        }
        if ($candidate_input_is_too_large) {
            wp_send_json_error(['message' => __('Invalid request.', 'll-tools-text-domain')], 400);
        }

        $candidate_word_ids = function_exists('ll_tools_parse_request_id_list')
            ? ll_tools_parse_request_id_list($candidate_word_ids_raw, $candidate_word_limit + 1)
            : array_values(array_unique(array_filter(array_map('intval', (array) $candidate_word_ids_raw), static function (int $word_id): bool {
                return $word_id > 0;
            })));
        if (count($candidate_word_ids) > $candidate_word_limit) {
            wp_send_json_error(['message' => __('Invalid request.', 'll-tools-text-domain')], 400);
        }
        if (empty($candidate_word_ids)) {
            wp_send_json_error(['message' => __('Invalid request.', 'll-tools-text-domain')], 400);
        }
    }
    $criteria = isset($_POST['criteria'])
        ? sanitize_key(wp_unslash((string) $_POST['criteria']))
        : '';
    $mode = isset($_POST['mode'])
        ? sanitize_key(wp_unslash((string) $_POST['mode']))
        : 'practice';
    $pending_outcome_word_ids = [];
    if ($criteria === 'starred' && $mode === 'self-check' && isset($_POST['pending_outcome_word_ids'])) {
        $pending_outcome_word_ids = ll_tools_user_study_parse_request_id_collection($_POST['pending_outcome_word_ids'], 'word_ids');
        if (is_wp_error($pending_outcome_word_ids)) {
            ll_tools_user_study_send_request_collection_error($pending_outcome_word_ids);
        }
    }

    $plan = ll_tools_build_user_study_selection_launch_plan(
        get_current_user_id(),
        $wordset_id,
        $category_ids,
        $criteria,
        $mode,
        $candidate_word_ids,
        ($_POST['randomize'] ?? '') === '1',
        $pending_outcome_word_ids
    );
    if (is_wp_error($plan)) {
        $error_code = (string) $plan->get_error_code();
        $status = in_array($error_code, ['invalid_scope', 'empty_scope'], true) ? 400 : 500;
        wp_send_json_error([
            'code' => $error_code,
            'message' => $plan->get_error_message(),
        ], $status);
    }

    wp_send_json_success(['plan' => $plan]);
}
add_action('wp_ajax_ll_user_study_selection_launch_plan', 'll_tools_user_study_selection_launch_plan_ajax');

function ll_tools_user_study_analytics_ajax() {
    if (!is_user_logged_in() || !ll_tools_user_study_can_access()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    check_ajax_referer('ll_user_study', 'nonce');

    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    $category_ids = ll_tools_user_study_parse_request_id_collection($_POST['category_ids'] ?? [], 'category_ids');
    if (is_wp_error($category_ids)) {
        ll_tools_user_study_send_request_collection_error($category_ids);
    }
    $days = isset($_POST['days']) ? (int) $_POST['days'] : 14;
    $include_ignored = !empty($_POST['include_ignored']);
    $include_words = true;
    if (isset($_POST['include_words'])) {
        $include_words_raw = wp_unslash($_POST['include_words']);
        $parsed_include_words = filter_var(is_array($include_words_raw) ? reset($include_words_raw) : $include_words_raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $include_words = ($parsed_include_words === null) ? !empty($_POST['include_words']) : (bool) $parsed_include_words;
    }
    $summary_only = false;
    if (isset($_POST['summary_only'])) {
        $summary_only_raw = wp_unslash($_POST['summary_only']);
        $parsed_summary_only = filter_var(is_array($summary_only_raw) ? reset($summary_only_raw) : $summary_only_raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $summary_only = ($parsed_summary_only === null) ? !empty($_POST['summary_only']) : (bool) $parsed_summary_only;
    }
    if ($summary_only || ll_tools_is_young_child_profile()) {
        $include_words = false;
    }
    $include_word_ids = false;
    if (isset($_POST['include_word_ids'])) {
        $include_word_ids_raw = wp_unslash($_POST['include_word_ids']);
        $parsed_include_word_ids = filter_var(is_array($include_word_ids_raw) ? reset($include_word_ids_raw) : $include_word_ids_raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $include_word_ids = ($parsed_include_word_ids === null) ? !empty($_POST['include_word_ids']) : (bool) $parsed_include_word_ids;
    }
    $selection_ids_only = false;
    if (isset($_POST['selection_ids_only'])) {
        $selection_ids_only_raw = wp_unslash($_POST['selection_ids_only']);
        $parsed_selection_ids_only = filter_var(
            is_array($selection_ids_only_raw) ? reset($selection_ids_only_raw) : $selection_ids_only_raw,
            FILTER_VALIDATE_BOOLEAN,
            FILTER_NULL_ON_FAILURE
        );
        $selection_ids_only = ($parsed_selection_ids_only === null)
            ? !empty($_POST['selection_ids_only'])
            : (bool) $parsed_selection_ids_only;
    }
    $selection_ids_only = $selection_ids_only && $include_word_ids && !$include_words;
    $word_limit = isset($_POST['word_limit']) ? max(0, (int) $_POST['word_limit']) : 0;
    $word_offset = isset($_POST['word_offset']) ? max(0, (int) $_POST['word_offset']) : 0;
    $word_filter = [];
    if (isset($_POST['word_filter'])) {
        $word_filter = ll_tools_user_study_parse_request_collection($_POST['word_filter'], 'word_filter', false);
        if (is_wp_error($word_filter)) {
            ll_tools_user_study_send_request_collection_error($word_filter);
        }
    }

    $curriculum_due = null;
    if (!empty($_POST['curriculum_review'])) {
        $resume_after = (int) filter_var($_POST['curriculum_resume_after'] ?? 0, FILTER_VALIDATE_INT);
        $curriculum_due = ll_tools_wordset_level_analytics_due_lookup($wordset_id, get_current_user_id(), resume_after: $resume_after);
        if (is_wp_error($curriculum_due)) {
            $error = ['code' => $curriculum_due->get_error_code(), 'message' => $curriculum_due->get_error_message()];
            $continuation = $curriculum_due->get_error_data()['resume_after'] ?? 0;
            if ($continuation > 0) { $error['resume_after'] = $continuation; }
            wp_send_json_error($error, 503);
        }
    }
    $analytics_complete = true;
    $analytics = ll_tools_build_user_study_analytics_payload(get_current_user_id(), $wordset_id, $category_ids, $days, $include_ignored, [
        'include_words' => $include_words,
        'include_word_ids' => $include_word_ids,
        'selection_ids_only' => $selection_ids_only,
        'summary_only' => $summary_only,
        'card_metrics_only' => !empty($_POST['card_metrics_only']),
        'curriculum_due' => $curriculum_due,
        'word_limit' => $word_limit,
        'word_offset' => $word_offset,
        'word_filter' => $word_filter,
    ], $analytics_complete);
    if (($selection_ids_only || $curriculum_due !== null) && !$analytics_complete) {
        wp_send_json_error([
            'code' => 'selection_query_failed',
            'message' => __('Something went wrong. Please try again.', 'll-tools-text-domain'),
        ], 500);
    }

    wp_send_json_success([
        'analytics' => $analytics,
    ]);
}
add_action('wp_ajax_ll_user_study_analytics', 'll_tools_user_study_analytics_ajax');

/**
 * Resolve word IDs for a progress reset scope.
 *
 * This intentionally resolves scope from current taxonomy relationships so
 * reset actions remain accurate even if legacy rows have stale wordset/category
 * columns.
 *
 * @param int   $wordset_id   Optional wordset scope.
 * @param int[] $category_ids Optional category scope.
 * @param int   $page         One-based result page.
 * @param int   $per_page     Maximum IDs to return for this batch.
 * @return int[]
 */
function ll_tools_user_progress_resolve_scope_word_ids(int $wordset_id = 0, array $category_ids = [], int $page = 1, int $per_page = 500): array {
    $wordset_id = max(0, $wordset_id);
    $page = max(1, $page);
    $max_batch_size = max(1, (int) apply_filters('ll_tools_user_progress_reset_scope_batch_max', 1000, $wordset_id));
    $per_page = ($per_page > 0) ? min($per_page, $max_batch_size) : min(500, $max_batch_size);
    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function ($id) {
        return $id > 0;
    })));

    if ($wordset_id <= 0 && empty($category_ids)) {
        return [];
    }

    $tax_query = [];
    if (!empty($category_ids)) {
        $tax_query[] = [
            'taxonomy' => 'word-category',
            'field' => 'term_id',
            'terms' => $category_ids,
            'operator' => 'IN',
            'include_children' => false,
        ];
    }
    if ($wordset_id > 0) {
        $tax_query[] = [
            'taxonomy' => 'wordset',
            'field' => 'term_id',
            'terms' => [$wordset_id],
            'operator' => 'IN',
            'include_children' => false,
        ];
    }

    $query_args = [
        'post_type' => 'words',
        'post_status' => 'any',
        'fields' => 'ids',
        'posts_per_page' => $per_page,
        'paged' => $page,
        'no_found_rows' => true,
        'orderby' => 'ID',
        'order' => 'ASC',
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ];
    if (!empty($tax_query)) {
        $query_args['tax_query'] = (count($tax_query) > 1)
            ? array_merge(['relation' => 'AND'], $tax_query)
            : $tax_query;
    }

    $ids_raw = get_posts($query_args);
    if (empty($ids_raw) || !is_array($ids_raw)) {
        return [];
    }

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $ids_raw), static function ($id) {
        return $id > 0;
    })));
    sort($word_ids, SORT_NUMERIC);
    return $word_ids;
}

/**
 * Delete user progress rows with optional wordset/category scope.
 *
 * @param int   $user_id User ID.
 * @param array $args {
 *     Optional. Reset scope.
 *
 *     @type int   $wordset_id   Optional wordset scope.
 *     @type int[] $category_ids Optional category scope.
 * }
 * @return array<string,mixed>
 */
function ll_tools_reset_user_progress(int $user_id, array $args = []): array {
    global $wpdb;

    $uid = (int) $user_id;
    $wordset_id = isset($args['wordset_id']) ? max(0, (int) $args['wordset_id']) : 0;
    $category_ids = isset($args['category_ids']) ? (array) $args['category_ids'] : [];
    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), function ($id) {
        return $id > 0;
    })));

    $result = [
        'user_id' => $uid,
        'wordset_id' => $wordset_id,
        'category_ids' => $category_ids,
        'deleted_word_rows' => 0,
        'deleted_event_rows' => 0,
        'cleared_category_meta_entries' => 0,
        'cleared_prompt_card_meta_entries' => 0,
        'scope_word_batches' => 0,
    ];

    if ($uid <= 0) {
        return $result;
    }

    $tables = ll_tools_user_progress_table_names();

    $word_where = ['user_id = %d'];
    $word_params = [$uid];
    $event_where = ['user_id = %d'];
    $event_params = [$uid];

    if ($wordset_id > 0) {
        $word_where[] = 'wordset_id = %d';
        $word_params[] = $wordset_id;
        $event_where[] = 'wordset_id = %d';
        $event_params[] = $wordset_id;
    }

    $query_category_ids = array_values(array_filter(array_map('intval', (array) $category_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (!empty($query_category_ids) && function_exists('ll_tools_wordset_isolation_get_category_query_scope_for_wordset')) {
        $expanded_query_category_ids = ll_tools_wordset_isolation_get_category_query_scope_for_wordset($query_category_ids, $wordset_id);
        if (!empty($expanded_query_category_ids)) {
            $query_category_ids = $expanded_query_category_ids;
        }
    }

    if (!empty($query_category_ids)) {
        $placeholders = implode(', ', array_fill(0, count($query_category_ids), '%d'));
        $word_where[] = "category_id IN ({$placeholders})";
        $event_where[] = "category_id IN ({$placeholders})";
        $word_params = array_merge($word_params, $query_category_ids);
        $event_params = array_merge($event_params, $query_category_ids);
    }

    $word_sql = 'DELETE FROM ' . $tables['words'] . ' WHERE ' . implode(' AND ', $word_where);

    $prepared_word_sql = $wpdb->prepare($word_sql, $word_params);

    if (is_string($prepared_word_sql) && $prepared_word_sql !== '') {
        $deleted_words = $wpdb->query($prepared_word_sql);
        if ($deleted_words !== false) {
            $result['deleted_word_rows'] = max(0, (int) $deleted_words);
        }
    }

    $deleted_events = ll_tools_family_points_retire_events(implode(' AND ', $event_where), $event_params);
    if ($deleted_events !== false) {
        $result['deleted_event_rows'] = $deleted_events;
    }

    $scope_batch_size = max(1, min(
        (int) apply_filters('ll_tools_user_progress_reset_scope_batch_size', 500, $wordset_id, $category_ids),
        (int) apply_filters('ll_tools_user_progress_reset_scope_batch_max', 1000, $wordset_id)
    ));
    $scope_page = 1;
    do {
        $scope_word_ids = ll_tools_user_progress_resolve_scope_word_ids(
            $wordset_id,
            $category_ids,
            $scope_page,
            $scope_batch_size
        );
        if (empty($scope_word_ids)) {
            break;
        }

        $result['scope_word_batches']++;
        foreach (array_chunk($scope_word_ids, 300) as $chunk_ids) {
            $placeholders = implode(', ', array_fill(0, count($chunk_ids), '%d'));

            $word_sql_by_id = "DELETE FROM {$tables['words']} WHERE user_id = %d AND word_id IN ({$placeholders})";
            $word_params_by_id = array_merge([$uid], $chunk_ids);
            $prepared_word_sql_by_id = $wpdb->prepare($word_sql_by_id, $word_params_by_id);
            if (is_string($prepared_word_sql_by_id) && $prepared_word_sql_by_id !== '') {
                $deleted_words_by_id = $wpdb->query($prepared_word_sql_by_id);
                if ($deleted_words_by_id !== false) {
                    $result['deleted_word_rows'] += max(0, (int) $deleted_words_by_id);
                }
            }

            $deleted_events_by_id = ll_tools_family_points_retire_events(
                "user_id = %d AND word_id IN ({$placeholders})", $word_params_by_id
            );
            if ($deleted_events_by_id !== false) {
                $result['deleted_event_rows'] += $deleted_events_by_id;
            }
        }
        $scope_page++;
    } while (count($scope_word_ids) >= $scope_batch_size);

    $category_progress = ll_tools_get_user_category_progress($uid);
    if (!empty($category_progress)) {
        $should_remove_by_category = !empty($category_ids);
        $category_lookup = $should_remove_by_category ? array_fill_keys($category_ids, true) : [];
        foreach ($category_progress as $progress_category_id => $entry) {
            $cid = (int) $progress_category_id;
            if ($cid <= 0 || !is_array($entry)) {
                continue;
            }

            $entry_wordset_id = max(0, (int) ($entry['wordset_id'] ?? 0));
            $matches_category = $should_remove_by_category && !empty($category_lookup[$cid]);
            $matches_wordset = !$should_remove_by_category && $wordset_id > 0 && $entry_wordset_id === $wordset_id;

            if (!$matches_category && !$matches_wordset) {
                continue;
            }

            unset($category_progress[$cid]);
            $result['cleared_category_meta_entries']++;
        }

        if ($result['cleared_category_meta_entries'] > 0) {
            if (empty($category_progress)) {
                delete_user_meta($uid, LL_TOOLS_USER_CATEGORY_PROGRESS_META);
            } else {
                update_user_meta($uid, LL_TOOLS_USER_CATEGORY_PROGRESS_META, $category_progress);
            }
        }
    }

    $prompt_card_progress = ll_tools_get_user_prompt_card_progress($uid);
    if (!empty($prompt_card_progress)) {
        $prompt_card_progress_lookup = $prompt_card_progress;
        $query_category_lookup = !empty($query_category_ids) ? array_fill_keys($query_category_ids, true) : [];

        foreach ($prompt_card_progress as $prompt_card_id => $entry) {
            $card_id = (int) $prompt_card_id;
            if ($card_id <= 0 || !is_array($entry)) {
                continue;
            }

            $entry_category_id = max(0, (int) ($entry['category_id'] ?? 0));
            $entry_wordset_id = max(0, (int) ($entry['wordset_id'] ?? 0));
            $matches_scope = false;

            if (empty($category_ids) && $wordset_id <= 0) {
                $matches_scope = true;
            } elseif (!empty($query_category_lookup) && !empty($query_category_lookup[$entry_category_id])) {
                $matches_scope = true;
            } elseif ($wordset_id > 0 && $entry_wordset_id === $wordset_id) {
                $matches_scope = true;
            }

            if (!$matches_scope) {
                continue;
            }

            unset($prompt_card_progress_lookup[$card_id]);
            $result['cleared_prompt_card_meta_entries']++;
        }

        if ($result['cleared_prompt_card_meta_entries'] > 0) {
            if (empty($prompt_card_progress_lookup)) {
                delete_user_meta($uid, LL_TOOLS_USER_PROMPT_CARD_PROGRESS_META);
            } else {
                update_user_meta($uid, LL_TOOLS_USER_PROMPT_CARD_PROGRESS_META, $prompt_card_progress_lookup);
            }
        }
    }

    if ($wordset_id > 0) {
        ll_tools_save_user_recommendation_queue([], $uid, $wordset_id);
        ll_tools_save_user_last_recommendation_activity(null, $uid, $wordset_id);
        ll_tools_save_user_recommendation_dismissed_signatures([], $uid, $wordset_id);
        if (function_exists('ll_tools_save_user_recommendation_deferrals')) {
            ll_tools_save_user_recommendation_deferrals([], $uid, $wordset_id);
        }
    }

    if ($result['deleted_word_rows'] > 0) {
        ll_tools_wordset_level_reset_completion_cache($uid);
    }
    return $result;
}

function ll_tools_cleanup_user_progress_for_deleted_user($user_id): void {
    global $wpdb;
    $uid = (int) $user_id;
    if ($uid <= 0) {
        return;
    }

    $tables = ll_tools_user_progress_table_names();
    $wpdb->delete($tables['words'], ['user_id' => $uid], ['%d']);
    $wpdb->delete($tables['events'], ['user_id' => $uid], ['%d']);
    delete_user_meta($uid, LL_TOOLS_USER_PROMPT_CARD_PROGRESS_META);
}
add_action('delete_user', 'll_tools_cleanup_user_progress_for_deleted_user');

function ll_tools_cleanup_user_progress_for_deleted_word($post_id): void {
    if (get_post_type($post_id) !== 'words') {
        return;
    }

    global $wpdb;
    $wid = (int) $post_id;
    if ($wid <= 0) {
        return;
    }

    $tables = ll_tools_user_progress_table_names();
    $wpdb->delete($tables['words'], ['word_id' => $wid], ['%d']);
    ll_tools_family_points_retire_events('word_id = %d', [$wid]);
}
add_action('before_delete_post', 'll_tools_cleanup_user_progress_for_deleted_word');
