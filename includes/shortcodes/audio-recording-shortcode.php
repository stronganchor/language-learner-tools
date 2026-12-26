<?php
/**
 * [audio_recording_interface] - Public-facing interface for native speakers
 * to record audio for word images that don't have audio yet.
 */

if (!defined('WPINC')) { die; }

require_once dirname(__DIR__) . '/lib/recorder-mutations.php';

/**
 * Get translatable name for a recording type by slug
 */
function ll_get_recording_type_name($slug, $term_name = '') {
    $term = get_term_by('slug', $slug, 'recording_type');
    if ($term && !is_wp_error($term)) {
        $translated = get_term_meta((int) $term->term_id, 'term_translation', true);
        if ($translated !== '') {
            return $translated;
        }
    }

    $english_defaults = [
        'isolation'     => 'Isolation',
        'question'      => 'Question',
        'introduction'  => 'Introduction',
        'sentence'      => 'In Sentence',
    ];

    $translated_defaults = [
        'isolation'     => __('Isolation', 'll-tools-text-domain'),
        'question'      => __('Question', 'll-tools-text-domain'),
        'introduction'  => __('Introduction', 'll-tools-text-domain'),
        'sentence'      => __('In Sentence', 'll-tools-text-domain'),
    ];

    if ($term_name !== '') {
        if (!empty($english_defaults[$slug]) && $term_name !== $english_defaults[$slug]) {
            return $term_name;
        }
        if (isset($translated_defaults[$slug]) && isset($english_defaults[$slug])) {
            if ($translated_defaults[$slug] !== $english_defaults[$slug]) {
                return $translated_defaults[$slug];
            }
        }
        return $term_name;
    }

    if ($term && !is_wp_error($term) && !empty($term->name)) {
        if (!empty($english_defaults[$slug]) && $term->name !== $english_defaults[$slug]) {
            return $term->name;
        }
    }

    if (isset($translated_defaults[$slug]) && isset($english_defaults[$slug])) {
        if ($translated_defaults[$slug] !== $english_defaults[$slug]) {
            return $translated_defaults[$slug];
        }
    }

    if ($term && !is_wp_error($term) && !empty($term->name)) {
        return $term->name;
    }

    return isset($translated_defaults[$slug]) ? $translated_defaults[$slug] : ucfirst($slug);
}

/**
 * Resolve the effective recorder locale for the current request.
 */
function ll_tools_get_recorder_ajax_locale_preference(): string {
    if (function_exists('ll_tools_get_requested_switcher_locale')) {
        $requested = ll_tools_get_requested_switcher_locale(true);
        if ($requested !== '') {
            if (function_exists('ll_tools_user_has_elevated_locale_context')
                && function_exists('ll_tools_is_public_only_locale')
                && ll_tools_user_has_elevated_locale_context()
                && ll_tools_is_public_only_locale($requested)
                && function_exists('ll_tools_get_staff_locale_preference')
            ) {
                return ll_tools_get_staff_locale_preference();
            }

            return $requested;
        }
    }

    if (function_exists('ll_tools_get_logged_in_user_locale_preference')) {
        $user_locale = ll_tools_get_logged_in_user_locale_preference();
        if ($user_locale !== '') {
            if (function_exists('ll_tools_user_has_elevated_locale_context')
                && function_exists('ll_tools_is_public_only_locale')
                && ll_tools_user_has_elevated_locale_context()
                && ll_tools_is_public_only_locale($user_locale)
                && function_exists('ll_tools_get_staff_locale_preference')
            ) {
                return ll_tools_get_staff_locale_preference();
            }

            return $user_locale;
        }
    }

    if (function_exists('ll_tools_get_locale_cookie_preference')) {
        $cookie_locale = ll_tools_get_locale_cookie_preference();
        if ($cookie_locale !== '') {
            if (function_exists('ll_tools_user_has_elevated_locale_context')
                && function_exists('ll_tools_is_public_only_locale')
                && ll_tools_user_has_elevated_locale_context()
                && ll_tools_is_public_only_locale($cookie_locale)
                && function_exists('ll_tools_get_staff_locale_preference')
            ) {
                return ll_tools_get_staff_locale_preference();
            }

            return $cookie_locale;
        }
    } elseif (defined('LL_TOOLS_I18N_COOKIE') && !empty($_COOKIE[LL_TOOLS_I18N_COOKIE])) {
        $requested = sanitize_text_field(wp_unslash((string) $_COOKIE[LL_TOOLS_I18N_COOKIE]));
        $is_valid = function_exists('ll_tools_is_valid_switcher_locale')
            ? ll_tools_is_valid_switcher_locale($requested)
            : (bool) preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $requested);
        if ($is_valid && function_exists('ll_tools_is_available_public_locale')) {
            $is_valid = ll_tools_is_available_public_locale($requested);
        }
        if ($is_valid) {
            return $requested;
        }
    }

    return '';
}

/**
 * Apply recorder-request locale for front-end AJAX calls when provided.
 */
function ll_tools_recorder_apply_ajax_locale(): void {
    if (!(defined('DOING_AJAX') && DOING_AJAX)) {
        return;
    }

    $requested = ll_tools_get_recorder_ajax_locale_preference();
    if ($requested === '') {
        return;
    }

    if (function_exists('switch_to_locale')) {
        switch_to_locale($requested);
    }
}

/**
 * Returns an ordered list of recording type slugs for prompting.
 *
 * @return string[]
 */
function ll_get_recording_type_prompt_order(): array {
    $default_order = ['isolation', 'introduction', 'question', 'sentence'];
    $order = apply_filters('ll_tools_recording_type_prompt_order', $default_order);
    if (!is_array($order)) {
        return $default_order;
    }
    $sanitized = [];
    foreach ($order as $slug) {
        $normalized = sanitize_title((string) $slug);
        if ($normalized !== '') {
            $sanitized[] = $normalized;
        }
    }
    $sanitized = array_values(array_unique($sanitized));
    return !empty($sanitized) ? $sanitized : $default_order;
}

/**
 * Returns recording-type icon map keyed by slug.
 *
 * @return array<string, string>
 */
function ll_get_recording_type_icons_map(): array {
    $defaults = [
        'isolation'    => '🔍',
        'introduction' => '💬',
        'question'     => '❓',
        'sentence'     => '📝',
        'default'      => '🎙️',
    ];
    $maybe_map = apply_filters('ll_tools_recording_type_icons_map', $defaults);
    if (!is_array($maybe_map)) {
        return $defaults;
    }

    $icons = [];
    foreach ($maybe_map as $slug => $icon) {
        $slug_key = sanitize_title((string) $slug);
        if ($slug_key === '') {
            if ((string) $slug !== 'default') {
                continue;
            }
            $slug_key = 'default';
        }
        $icons[$slug_key] = sanitize_text_field((string) $icon);
    }

    foreach ($defaults as $slug => $icon) {
        if (!isset($icons[$slug]) || $icons[$slug] === '') {
            $icons[$slug] = $icon;
        }
    }
    return $icons;
}

/**
 * Return the icon associated with a recording type slug.
 */
function ll_get_recording_type_icon($slug): string {
    $icons = ll_get_recording_type_icons_map();
    $key = sanitize_title((string) $slug);
    if ($key !== '' && !empty($icons[$key])) {
        return (string) $icons[$key];
    }
    return (string) ($icons['default'] ?? '');
}

/**
 * Compare two recording type slugs by canonical prompt order.
 */
function ll_compare_recording_type_slugs($left, $right): int {
    $left_slug = sanitize_title((string) $left);
    $right_slug = sanitize_title((string) $right);
    $priority = array_flip(ll_get_recording_type_prompt_order());

    $left_in_priority = array_key_exists($left_slug, $priority);
    $right_in_priority = array_key_exists($right_slug, $priority);

    if ($left_in_priority && $right_in_priority) {
        return (int) $priority[$left_slug] <=> (int) $priority[$right_slug];
    }
    if ($left_in_priority) {
        return -1;
    }
    if ($right_in_priority) {
        return 1;
    }
    return strnatcasecmp($left_slug, $right_slug);
}

/**
 * Sort + normalize a list of recording type slugs into canonical order.
 *
 * @param array $slugs
 * @return string[]
 */
function ll_sort_recording_type_slugs(array $slugs): array {
    $normalized = [];
    foreach ($slugs as $slug) {
        $clean = sanitize_title((string) $slug);
        if ($clean !== '') {
            $normalized[] = $clean;
        }
    }
    $normalized = array_values(array_unique($normalized));
    if (count($normalized) < 2) {
        return $normalized;
    }
    usort($normalized, 'll_compare_recording_type_slugs');
    return $normalized;
}

/**
 * Build standardized recording-type payload entries for recorder UI.
 *
 * @param array $recording_type_slugs
 * @return array<int, array<string, mixed>>
 */
function ll_build_recording_type_payload(array $recording_type_slugs): array {
    $sorted_slugs = ll_sort_recording_type_slugs($recording_type_slugs);
    if (empty($sorted_slugs)) {
        return [];
    }

    $terms = get_terms([
        'taxonomy'   => 'recording_type',
        'hide_empty' => false,
        'slug'       => $sorted_slugs,
    ]);
    if (is_wp_error($terms) || empty($terms)) {
        return [];
    }

    $terms_by_slug = [];
    foreach ($terms as $term) {
        if (!empty($term->slug)) {
            $terms_by_slug[$term->slug] = $term;
        }
    }

    $payload = [];
    foreach ($sorted_slugs as $slug) {
        if (!isset($terms_by_slug[$slug])) {
            continue;
        }
        $term = $terms_by_slug[$slug];
        $name = ll_get_recording_type_name($term->slug, $term->name);
        $icon = ll_get_recording_type_icon($term->slug);
        $label = trim($icon . ' ' . $name);
        $payload[] = [
            'slug'    => $term->slug,
            'name'    => $name,
            'term_id' => (int) $term->term_id,
            'icon'    => $icon,
            'label'   => $label,
        ];
    }

    return $payload;
}

/**
 * Fetch all recording-type slugs in canonical prompt order.
 *
 * @return string[]
 */
function ll_tools_get_all_recording_type_slugs(): array {
    $all_types = get_terms([
        'taxonomy'   => 'recording_type',
        'fields'     => 'slugs',
        'hide_empty' => false,
    ]);
    if (is_wp_error($all_types) || empty($all_types)) {
        return [];
    }

    return ll_sort_recording_type_slugs((array) $all_types);
}

/**
 * Apply include/exclude filters to recording-type slugs.
 *
 * @param string[] $all_types
 * @return string[]
 */
function ll_tools_filter_recording_type_slugs(array $all_types, string $include_types_csv = '', string $exclude_types_csv = ''): array {
    $include_types = $include_types_csv !== '' ? array_map('trim', explode(',', $include_types_csv)) : [];
    $exclude_types = $exclude_types_csv !== '' ? array_map('trim', explode(',', $exclude_types_csv)) : [];

    $filtered_types = $all_types;
    if (!empty($include_types)) {
        $filtered_types = array_values(array_intersect($filtered_types, $include_types));
    } elseif (!empty($exclude_types)) {
        $filtered_types = array_values(array_diff($filtered_types, $exclude_types));
    }

    return ll_sort_recording_type_slugs($filtered_types);
}

/**
 * Parse include/exclude recording-type filters from the current request.
 *
 * @param string[]|null $all_types
 * @return array{include_types_csv:string,exclude_types_csv:string,all_types:array<int,string>,filtered_types:array<int,string>}
 */
function ll_tools_get_recording_type_filters_from_request(?array $all_types = null): array {
    $include_types_csv = sanitize_text_field($_POST['include_types'] ?? '');
    $exclude_types_csv = sanitize_text_field($_POST['exclude_types'] ?? '');

    if ($all_types === null) {
        $all_types = ll_tools_get_all_recording_type_slugs();
    } else {
        $all_types = ll_sort_recording_type_slugs($all_types);
    }

    $filtered_types = ll_tools_filter_recording_type_slugs($all_types, $include_types_csv, $exclude_types_csv);

    return [
        'include_types_csv' => $include_types_csv,
        'exclude_types_csv' => $exclude_types_csv,
        'all_types' => $all_types,
        'filtered_types' => $filtered_types,
    ];
}

/**
 * Return allowed MIME map for recorder uploads.
 *
 * @return array<string,string>
 */
function ll_tools_get_allowed_recording_upload_mimes(): array {
    $defaults = [
        'mp3'  => 'audio/mpeg|audio/mp3|audio/x-mp3',
        'wav'  => 'audio/wav|audio/x-wav|audio/wave',
        'aac'  => 'audio/aac|audio/x-aac',
        'm4a'  => 'audio/mp4|video/mp4|audio/x-m4a',
        'mp4'  => 'audio/mp4|video/mp4',
        'ogg'  => 'audio/ogg|application/ogg',
        'oga'  => 'audio/ogg|application/ogg',
        'opus' => 'audio/ogg|application/ogg|audio/opus',
        'webm' => 'audio/webm|video/webm|audio/x-webm|video/x-webm',
    ];

    $raw_mimes = apply_filters('ll_tools_allowed_recording_upload_mimes', $defaults);
    if (!is_array($raw_mimes) || empty($raw_mimes)) {
        return $defaults;
    }

    $sanitized = [];
    foreach ($raw_mimes as $ext => $mime_pattern) {
        $ext_key = sanitize_key((string) $ext);
        if ($ext_key === '') {
            continue;
        }
        $pattern = preg_replace('/[^a-z0-9_+.\-|\/]/i', '', (string) $mime_pattern);
        if ($pattern === '') {
            continue;
        }
        $sanitized[$ext_key] = $pattern;
    }

    return !empty($sanitized) ? $sanitized : $defaults;
}

/**
 * Normalize recorder upload MIME values into canonical, comparable strings.
 */
function ll_tools_normalize_recording_upload_mime($mime): string {
    $mime = strtolower(trim((string) $mime));
    if ($mime === '') {
        return '';
    }

    // Browsers often append codec parameters (e.g. audio/webm;codecs=opus).
    $mime = preg_replace('/\s*;.*$/', '', $mime);
    $mime = strtolower(trim((string) $mime));
    if ($mime === '') {
        return '';
    }

    $mime = (string) preg_replace('/[^a-z0-9+.\-\/]/i', '', $mime);
    if ($mime === '') {
        return '';
    }

    $aliases = [
        'audio/mp3'    => 'audio/mpeg',
        'audio/x-mp3'  => 'audio/mpeg',
        'audio/x-m4a'  => 'audio/mp4',
        'audio/wave'   => 'audio/wav',
        'audio/x-wav'  => 'audio/wav',
        'audio/x-webm' => 'audio/webm',
        'video/x-webm' => 'video/webm',
    ];

    return isset($aliases[$mime]) ? (string) $aliases[$mime] : $mime;
}

/**
 * Validate recorder audio upload payload before moving the file.
 *
 * @param array<string,mixed> $file
 * @return array{valid:bool,error:string,status:int,ext:string,mime:string,size:int}
 */
function ll_tools_validate_recording_upload_file(array $file, bool $require_uploaded_file = true): array {
    $result = [
        'valid'  => false,
        'error'  => __('Invalid audio upload.', 'll-tools-text-domain'),
        'status' => 400,
        'ext'    => '',
        'mime'   => '',
        'size'   => 0,
    ];

    $error_code = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
    if ($error_code !== UPLOAD_ERR_OK) {
        if ($error_code === UPLOAD_ERR_INI_SIZE || $error_code === UPLOAD_ERR_FORM_SIZE) {
            $result['error'] = __('Audio file is too large.', 'll-tools-text-domain');
            $result['status'] = 413;
            return $result;
        }
        if ($error_code === UPLOAD_ERR_NO_FILE) {
            $result['error'] = __('No audio file was uploaded.', 'll-tools-text-domain');
            return $result;
        }

        $result['error'] = __('Audio upload failed. Please try again.', 'll-tools-text-domain');
        return $result;
    }

    $tmp_path = isset($file['tmp_name']) ? (string) $file['tmp_name'] : '';
    if ($tmp_path === '' || !file_exists($tmp_path) || !is_readable($tmp_path)) {
        $result['error'] = __('Uploaded audio file is missing or unreadable.', 'll-tools-text-domain');
        return $result;
    }

    if ($require_uploaded_file && !is_uploaded_file($tmp_path)) {
        $result['error'] = __('Upload source is invalid.', 'll-tools-text-domain');
        return $result;
    }

    $size = isset($file['size']) ? (int) $file['size'] : (int) @filesize($tmp_path);
    $size = max(0, $size);
    $result['size'] = $size;
    if ($size <= 0) {
        $result['error'] = __('Uploaded audio file is empty.', 'll-tools-text-domain');
        return $result;
    }

    $max_size = (int) apply_filters('ll_tools_max_recording_upload_bytes', wp_max_upload_size());
    if ($max_size <= 0) {
        $max_size = 10 * 1024 * 1024;
    }
    if ($size > $max_size) {
        $result['error'] = sprintf(
            /* translators: %s: max upload size */
            __('Audio file is too large. Maximum allowed size is %s.', 'll-tools-text-domain'),
            size_format($max_size)
        );
        $result['status'] = 413;
        return $result;
    }

    if (!function_exists('wp_check_filetype_and_ext')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    $allowed_mimes = ll_tools_get_allowed_recording_upload_mimes();
    $original_name = isset($file['name']) ? sanitize_file_name((string) $file['name']) : '';
    if ($original_name === '') {
        $original_name = 'recording';
    }

    $detected = wp_check_filetype_and_ext($tmp_path, $original_name, $allowed_mimes);
    $ext = sanitize_key((string) ($detected['ext'] ?? ''));
    $mime = ll_tools_normalize_recording_upload_mime((string) ($detected['type'] ?? ''));

    // Some hosts/browsers report sparse MIME metadata for media blobs; fall back
    // to client-reported values while still enforcing our allowed map + audio probe.
    $original_ext = sanitize_key((string) pathinfo($original_name, PATHINFO_EXTENSION));
    if ($ext === '' && $original_ext !== '' && isset($allowed_mimes[$original_ext])) {
        $ext = $original_ext;
    }

    $client_mime = ll_tools_normalize_recording_upload_mime((string) ($file['type'] ?? ''));
    if ($mime === '' && $client_mime !== '') {
        $mime = $client_mime;
    }

    if ($ext === '' && $mime !== '') {
        foreach ($allowed_mimes as $candidate_ext => $candidate_pattern) {
            $candidate_ext = sanitize_key((string) $candidate_ext);
            if ($candidate_ext === '') {
                continue;
            }
            $candidate_mimes = array_values(array_filter(array_map(static function ($value) {
                return ll_tools_normalize_recording_upload_mime((string) $value);
            }, explode('|', (string) $candidate_pattern))));
            if (!empty($candidate_mimes) && wp_match_mime_types($candidate_mimes, $mime)) {
                $ext = $candidate_ext;
                break;
            }
        }
    }

    $allowed_for_ext = [];
    if ($ext !== '' && isset($allowed_mimes[$ext])) {
        $allowed_for_ext = array_values(array_filter(array_map(static function ($value) {
            return ll_tools_normalize_recording_upload_mime((string) $value);
        }, explode('|', (string) $allowed_mimes[$ext]))));
        if ($mime === '' && !empty($allowed_for_ext)) {
            $mime = (string) $allowed_for_ext[0];
        }
    }

    if ($ext === '' || $mime === '' || empty($allowed_for_ext) || !wp_match_mime_types($allowed_for_ext, $mime)) {
        $result['error'] = __('Uploaded file type is not allowed.', 'll-tools-text-domain');
        return $result;
    }

    if (empty(ll_tools_analyze_audio_file($tmp_path)['audio'])) {
        $result['error'] = __('Uploaded file is not a valid audio recording.', 'll-tools-text-domain');
        return $result;
    }

    $result['valid'] = true;
    $result['ext'] = $ext;
    $result['mime'] = $mime;
    $result['error'] = '';
    return $result;
}

/**
 * User meta key for recorder-hidden words.
 */
function ll_tools_recording_hidden_words_meta_key(): string {
    return 'll_recording_hidden_words';
}

/**
 * Return the request-local recorder-hidden cache store.
 *
 * The outer key is the recorder user ID. Each entry keeps the normalized raw
 * snapshot, locale-specific sorted maps, and the key lookup derived from that
 * same snapshot. Persistent/object caching is intentionally avoided here:
 * hidden rows are user-specific mutable state and this reuse is only needed
 * while one summary request walks its bounded category batch.
 *
 * @return array<int, array<string, mixed>>
 */
function &ll_tools_hidden_recording_words_request_cache(): array {
    static $request_cache = [];
    return $request_cache;
}

/**
 * Invalidate request-local recorder-hidden data for one user (or every user).
 */
function ll_tools_invalidate_hidden_recording_words_request_cache(int $user_id = 0): void {
    $request_cache =& ll_tools_hidden_recording_words_request_cache();
    if ($user_id > 0) {
        unset($request_cache[$user_id]);
        return;
    }

    $request_cache = [];
}

/**
 * Keep request-local recorder-hidden data coherent when another in-request
 * caller writes the underlying user meta through the WordPress metadata API.
 */
function ll_tools_invalidate_hidden_recording_words_request_cache_on_meta_change($meta_id, $user_id, $meta_key, $meta_value): void {
    unset($meta_id, $meta_value);
    if ((string) $meta_key !== ll_tools_recording_hidden_words_meta_key()) {
        return;
    }

    ll_tools_invalidate_hidden_recording_words_request_cache(absint($user_id));
}
add_action('added_user_meta', 'll_tools_invalidate_hidden_recording_words_request_cache_on_meta_change', 10, 4);
add_action('updated_user_meta', 'll_tools_invalidate_hidden_recording_words_request_cache_on_meta_change', 10, 4);
add_action('deleted_user_meta', 'll_tools_invalidate_hidden_recording_words_request_cache_on_meta_change', 10, 4);
add_action('clean_user_cache', 'll_tools_invalidate_hidden_recording_words_request_cache', 10, 1);

/**
 * Normalize a title into a deterministic key fragment for hide/unhide matching.
 */
function ll_tools_normalize_recording_hide_title($title): string {
    $clean = html_entity_decode((string) $title, ENT_QUOTES, 'UTF-8');
    if (function_exists('ll_tools_strip_display_word_joiners')) {
        $clean = ll_tools_strip_display_word_joiners($clean);
    }
    $clean = sanitize_text_field($clean);
    $clean = trim(preg_replace('/\s+/', ' ', $clean));
    if ($clean === '') {
        return '';
    }

    $slug = sanitize_title($clean);
    if ($slug === '') {
        $slug = 't' . substr(md5($clean), 0, 12);
    }
    return $slug;
}

/**
 * Build the canonical hide key for a recording item.
 */
function ll_tools_recorder_add_missing_tasks(array &$tasks, string $identity, array $types): void {
    foreach ($types as $type) {
        if ($identity !== '' && $type !== '') {
            $tasks[$identity][$type] = true;
        }
    }
}

function ll_tools_build_recording_hide_key(int $word_id = 0, int $image_id = 0, string $title = '', int $prompt_card_id = 0): string {
    if ($prompt_card_id > 0) {
        return 'prompt_card:' . $prompt_card_id;
    }
    if ($word_id > 0) {
        return 'word:' . $word_id;
    }
    if ($image_id > 0) {
        return 'image:' . $image_id;
    }
    $normalized_title = ll_tools_normalize_recording_hide_title($title);
    if ($normalized_title !== '') {
        return 'title:' . $normalized_title;
    }
    return '';
}

/**
 * Sanitize a hide key and verify its prefix.
 */
function ll_tools_sanitize_recording_hide_key($hide_key): string {
    $hide_key = strtolower(trim((string) $hide_key));
    $hide_key = preg_replace('/[^a-z0-9:_-]/', '', $hide_key);
    if ($hide_key === '') {
        return '';
    }
    if (strpos($hide_key, 'word:') === 0 || strpos($hide_key, 'image:') === 0 || strpos($hide_key, 'title:') === 0 || strpos($hide_key, 'prompt_card:') === 0) {
        return $hide_key;
    }
    return '';
}

/**
 * Normalize one hidden-word entry into a sanitized shape.
 *
 * @return array<string, mixed>|null
 */
function ll_tools_normalize_hidden_recording_entry($entry, $fallback_key = '') {
    if (is_string($entry)) {
        $entry = ['key' => $entry];
    }
    if (!is_array($entry)) {
        return null;
    }

    $word_id = absint($entry['word_id'] ?? 0);
    $image_id = absint($entry['image_id'] ?? 0);
    $prompt_card_id = absint($entry['prompt_card_id'] ?? 0);
    $title = sanitize_text_field((string) ($entry['title'] ?? ''));
    $category_name = sanitize_text_field((string) ($entry['category_name'] ?? ''));
    $category_slug = sanitize_title((string) ($entry['category_slug'] ?? ''));
    $hidden_at = sanitize_text_field((string) ($entry['hidden_at'] ?? ''));

    $hide_key = ll_tools_sanitize_recording_hide_key($entry['key'] ?? '');
    if ($hide_key === '' && $fallback_key !== '') {
        $hide_key = ll_tools_sanitize_recording_hide_key($fallback_key);
    }
    if ($hide_key === '') {
        $hide_key = ll_tools_build_recording_hide_key($word_id, $image_id, $title, $prompt_card_id);
    }
    if ($hide_key === '') {
        return null;
    }

    if ($title === '' && strpos($hide_key, 'title:') === 0) {
        $title = str_replace('-', ' ', substr($hide_key, 6));
    }

    return [
        'key'           => $hide_key,
        'word_id'       => $word_id,
        'image_id'      => $image_id,
        'prompt_card_id' => $prompt_card_id,
        'title'         => $title,
        'category_name' => $category_name,
        'category_slug' => $category_slug,
        'hidden_at'     => $hidden_at,
    ];
}

/**
 * Get the hidden-word map for the current (or specified) user.
 *
 * @return array<string, array<string, mixed>>
 */
function ll_tools_get_hidden_recording_words(int $user_id = 0): array {
    $user_id = $user_id > 0 ? $user_id : get_current_user_id();
    if ($user_id <= 0) {
        return [];
    }

    $sort_locale = function_exists('ll_tools_get_sort_locale')
        ? ll_tools_get_sort_locale()
        : (function_exists('get_locale') ? strtolower(str_replace('-', '_', (string) get_locale())) : 'en_us');
    if ($sort_locale === '') {
        $sort_locale = 'en_us';
    }

    $request_cache =& ll_tools_hidden_recording_words_request_cache();
    if (isset($request_cache[$user_id]['sorted'][$sort_locale]) && is_array($request_cache[$user_id]['sorted'][$sort_locale])) {
        return $request_cache[$user_id]['sorted'][$sort_locale];
    }

    if (!isset($request_cache[$user_id]) || !array_key_exists('normalized', $request_cache[$user_id])) {
        $raw = get_user_meta($user_id, ll_tools_recording_hidden_words_meta_key(), true);
        $normalized = [];
        if (is_array($raw) && !empty($raw)) {
            foreach ($raw as $maybe_key => $entry) {
                $fallback_key = is_string($maybe_key) ? $maybe_key : '';
                $normalized_entry = ll_tools_normalize_hidden_recording_entry($entry, $fallback_key);
                if (!$normalized_entry) {
                    continue;
                }
                $normalized[(string) $normalized_entry['key']] = $normalized_entry;
            }
        }

        $request_cache[$user_id] = [
            'normalized' => $normalized,
            'sorted'     => [],
        ];
    }

    $normalized = (array) ($request_cache[$user_id]['normalized'] ?? []);
    if (empty($normalized)) {
        $request_cache[$user_id]['sorted'][$sort_locale] = [];
        $request_cache[$user_id]['lookup'] = [];
        return [];
    }

    uasort($normalized, static function ($left, $right) use ($sort_locale): int {
        $left_time = strtotime((string) ($left['hidden_at'] ?? '')) ?: 0;
        $right_time = strtotime((string) ($right['hidden_at'] ?? '')) ?: 0;
        if ($left_time !== $right_time) {
            return $right_time <=> $left_time;
        }
        $left_title = (string) ($left['title'] ?? '');
        $right_title = (string) ($right['title'] ?? '');
        if (function_exists('ll_tools_locale_compare_strings')) {
            return ll_tools_locale_compare_strings($left_title, $right_title, $sort_locale);
        }
        return strnatcasecmp($left_title, $right_title);
    });

    $request_cache[$user_id]['sorted'][$sort_locale] = $normalized;
    return $normalized;
}

/**
 * Persist hidden-word entries for a user.
 */
function ll_tools_save_hidden_recording_words(int $user_id, array $entries): bool {
    if ($user_id <= 0) {
        return false;
    }

    $normalized = [];
    foreach ($entries as $maybe_key => $entry) {
        $fallback_key = is_string($maybe_key) ? $maybe_key : '';
        $normalized_entry = ll_tools_normalize_hidden_recording_entry($entry, $fallback_key);
        if (!$normalized_entry) {
            continue;
        }
        $normalized[(string) $normalized_entry['key']] = $normalized_entry;
    }

    ll_tools_invalidate_hidden_recording_words_request_cache($user_id);

    if (empty($normalized)) {
        delete_user_meta($user_id, ll_tools_recording_hidden_words_meta_key());
        ll_tools_invalidate_hidden_recording_words_request_cache($user_id);
        return true;
    }

    if (count($normalized) > 500) {
        uasort($normalized, static function ($left, $right): int {
            $left_time = strtotime((string) ($left['hidden_at'] ?? '')) ?: 0;
            $right_time = strtotime((string) ($right['hidden_at'] ?? '')) ?: 0;
            return $right_time <=> $left_time;
        });
        $normalized = array_slice($normalized, 0, 500, true);
    }

    $updated = (bool) update_user_meta($user_id, ll_tools_recording_hidden_words_meta_key(), $normalized);
    ll_tools_invalidate_hidden_recording_words_request_cache($user_id);
    return $updated;
}

/**
 * Return hidden-word entries as an indexed list suitable for JSON transport.
 *
 * @return array<int, array<string, mixed>>
 */
function ll_tools_get_hidden_recording_words_list(int $user_id = 0): array {
    return array_values(ll_tools_get_hidden_recording_words($user_id));
}

/**
 * Build a key lookup for hidden words.
 *
 * @return array<string, bool>
 */
function ll_tools_get_hidden_recording_word_lookup(int $user_id = 0): array {
    $user_id = $user_id > 0 ? $user_id : get_current_user_id();
    if ($user_id <= 0) {
        return [];
    }

    $request_cache =& ll_tools_hidden_recording_words_request_cache();
    if (isset($request_cache[$user_id]['lookup']) && is_array($request_cache[$user_id]['lookup'])) {
        return $request_cache[$user_id]['lookup'];
    }

    $lookup = [];
    $hidden_words = ll_tools_get_hidden_recording_words($user_id);
    foreach ($hidden_words as $entry) {
        $primary = ll_tools_sanitize_recording_hide_key((string) ($entry['key'] ?? ''));
        if ($primary !== '') {
            $lookup[$primary] = true;
        }

        $fallback = ll_tools_build_recording_hide_key(
            absint($entry['word_id'] ?? 0),
            absint($entry['image_id'] ?? 0),
            (string) ($entry['title'] ?? ''),
            absint($entry['prompt_card_id'] ?? 0)
        );
        if ($fallback !== '') {
            $lookup[$fallback] = true;
        }
    }

    $request_cache[$user_id]['lookup'] = $lookup;
    return $lookup;
}

/**
 * Get all possible hide keys for an item payload.
 *
 * @param array<string, mixed> $item
 * @return string[]
 */
function ll_tools_get_recording_item_hide_keys(array $item): array {
    $keys = [];

    $explicit = ll_tools_sanitize_recording_hide_key($item['hide_key'] ?? '');
    if ($explicit !== '') {
        $keys[] = $explicit;
    }

    $prompt_card_id = absint($item['prompt_card_id'] ?? 0);
    $word_id = absint($item['word_id'] ?? 0);
    $image_id = absint($item['id'] ?? ($item['image_id'] ?? 0));
    if ($prompt_card_id > 0) {
        $keys[] = 'prompt_card:' . $prompt_card_id;
    }
    if ($word_id > 0) {
        $keys[] = 'word:' . $word_id;
    }
    if ($image_id > 0) {
        $keys[] = 'image:' . $image_id;
    }

    $title_candidates = [];
    if (!empty($item['word_title'])) {
        $title_candidates[] = (string) $item['word_title'];
    }
    if (!empty($item['title'])) {
        $title_candidates[] = (string) $item['title'];
    }
    foreach ($title_candidates as $candidate) {
        $title_key = ll_tools_build_recording_hide_key(0, 0, $candidate);
        if ($title_key !== '') {
            $keys[] = $title_key;
        }
    }

    return array_values(array_unique(array_filter($keys)));
}

/**
 * Remove hidden items from recorder payloads for the current user.
 *
 * @param array<int, array<string, mixed>> $items
 * @return array<int, array<string, mixed>>
 */
function ll_tools_filter_hidden_recording_items(array $items, int $user_id = 0): array {
    if (empty($items)) {
        return $items;
    }

    $lookup = ll_tools_get_hidden_recording_word_lookup($user_id);
    $has_hidden = !empty($lookup);
    $filtered = [];

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $hide_keys = ll_tools_get_recording_item_hide_keys($item);
        if (empty($item['hide_key']) && !empty($hide_keys)) {
            $item['hide_key'] = $hide_keys[0];
        }
        if (!$has_hidden) {
            $filtered[] = $item;
            continue;
        }

        $is_hidden = false;
        foreach ($hide_keys as $hide_key) {
            if (isset($lookup[$hide_key])) {
                $is_hidden = true;
                break;
            }
        }
        if ($is_hidden) {
            continue;
        }
        $filtered[] = $item;
    }

    return $filtered;
}

/**
 * Post meta key for staff-entered recorder prompt hints.
 */
function ll_tools_recording_prompt_hints_meta_key(): string {
    return '_ll_recording_prompt_hints';
}

/**
 * Normalize a recording-type keyed prompt map.
 *
 * @param mixed $raw
 * @return array<string,string>
 */
function ll_tools_normalize_recording_prompt_hints($raw): array {
    if (!is_array($raw) || empty($raw)) {
        return [];
    }

    $normalized = [];
    foreach ($raw as $slug => $value) {
        $slug = sanitize_title((string) $slug);
        if ($slug === '' || (!is_scalar($value) && $value !== null)) {
            continue;
        }

        $text = trim(sanitize_textarea_field((string) $value));
        if ($text === '') {
            continue;
        }

        $normalized[$slug] = $text;
    }

    if (count($normalized) > 1) {
        uksort($normalized, 'll_compare_recording_type_slugs');
    }

    return $normalized;
}

/**
 * Determine whether a post type can carry recorder prompt hints.
 */
function ll_tools_recording_prompt_hints_supports_post_type(string $post_type): bool {
    $supported = ['words', 'word_images'];
    if (defined('LL_TOOLS_PROMPT_CARD_POST_TYPE')) {
        $supported[] = LL_TOOLS_PROMPT_CARD_POST_TYPE;
    }

    return in_array($post_type, array_values(array_unique(array_filter($supported))), true);
}

/**
 * Resolve the post that should own prompt hints for a recorder item.
 */
function ll_tools_get_recording_prompt_target_post_id(int $word_id = 0, int $image_id = 0, int $prompt_card_id = 0, ?bool &$complete = null): int {
    global $wpdb;

    $complete = true;
    $candidates = [$prompt_card_id, $word_id, $image_id];
    foreach ($candidates as $candidate_id) {
        $candidate_id = (int) $candidate_id;
        if ($candidate_id <= 0) {
            continue;
        }

        $wpdb->last_error = '';
        $post = get_post($candidate_id);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return 0;
        }
        if ($post instanceof WP_Post && ll_tools_recording_prompt_hints_supports_post_type((string) $post->post_type)) {
            return $candidate_id;
        }
    }

    return 0;
}

/**
 * Resolve the post that should own prompt hints for a recorder item payload.
 */
function ll_tools_get_recording_prompt_target_post_id_for_item(array $item, ?bool &$complete = null): int {
    return ll_tools_get_recording_prompt_target_post_id(
        absint($item['word_id'] ?? 0),
        absint($item['image_id'] ?? ($item['id'] ?? 0)),
        absint($item['prompt_card_id'] ?? 0),
        $complete
    );
}

/**
 * Fetch prompt hints from a supported post.
 *
 * @return array<string,string>
 */
function ll_tools_get_recording_prompt_hints_for_post(int $post_id, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $wpdb->last_error = '';
    $post = $post_id > 0 ? get_post($post_id) : null;
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    if (!($post instanceof WP_Post) || !ll_tools_recording_prompt_hints_supports_post_type((string) $post->post_type)) {
        return [];
    }

    $wpdb->last_error = '';
    $raw_hints = get_post_meta($post_id, ll_tools_recording_prompt_hints_meta_key(), true);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }

    return ll_tools_normalize_recording_prompt_hints($raw_hints);
}

/**
 * Store prompt hints on a supported post.
 *
 * @return array<string,string>
 */
function ll_tools_save_recording_prompt_hints_for_post(int $post_id, array $raw_hints): array {
    $post = $post_id > 0 ? get_post($post_id) : null;
    if (!($post instanceof WP_Post) || !ll_tools_recording_prompt_hints_supports_post_type((string) $post->post_type)) {
        return [];
    }

    $hints = ll_tools_normalize_recording_prompt_hints($raw_hints);
    if (empty($hints)) {
        delete_post_meta($post_id, ll_tools_recording_prompt_hints_meta_key());
        return [];
    }

    update_post_meta($post_id, ll_tools_recording_prompt_hints_meta_key(), $hints);
    return $hints;
}

/**
 * Fetch prompt hints for a recorder item payload.
 *
 * @return array<string,string>
 */
function ll_tools_get_recording_prompt_hints_for_item(array $item, ?bool &$complete = null): array {
    $target_complete = true;
    $post_id = ll_tools_get_recording_prompt_target_post_id_for_item($item, $target_complete);
    $complete = $target_complete;
    if ($post_id <= 0) {
        return [];
    }

    $hints_complete = true;
    $hints = ll_tools_get_recording_prompt_hints_for_post($post_id, $hints_complete);
    $complete = $complete && $hints_complete;

    return $hints;
}

/**
 * Attach prompt hints to recorder item payloads.
 *
 * @param array<int, array<string,mixed>> $items
 * @return array<int, array<string,mixed>>
 */
function ll_tools_apply_recording_prompt_hints_to_items(array $items, ?bool &$complete = null): array {
    $complete = true;
    foreach ($items as &$item) {
        if (!is_array($item)) {
            continue;
        }

        $item_complete = true;
        $item['recording_prompts'] = ll_tools_get_recording_prompt_hints_for_item($item, $item_complete);
        $complete = $complete && $item_complete;
    }
    unset($item);

    return $items;
}

/**
 * Add (or replace) one hidden-word entry for a user.
 *
 * @param array<string, mixed> $entry
 * @return array<string, array<string, mixed>>
 */
function ll_tools_add_hidden_recording_word(int $user_id, array $entry): array {
    $existing = ll_tools_get_hidden_recording_words($user_id);
    $normalized = ll_tools_normalize_hidden_recording_entry($entry);
    if (!$normalized) {
        return $existing;
    }
    if (empty($normalized['hidden_at'])) {
        $normalized['hidden_at'] = current_time('mysql');
    }
    $existing[(string) $normalized['key']] = $normalized;
    ll_tools_save_hidden_recording_words($user_id, $existing);
    return ll_tools_get_hidden_recording_words($user_id);
}

/**
 * Remove one hidden-word entry using key and optional fallback identity fields.
 *
 * @return array<string, array<string, mixed>>
 */
function ll_tools_remove_hidden_recording_word(int $user_id, string $hide_key, int $word_id = 0, int $image_id = 0, string $title = '', int $prompt_card_id = 0): array {
    $existing = ll_tools_get_hidden_recording_words($user_id);
    if (empty($existing)) {
        return [];
    }

    $remove_keys = [];
    $primary = ll_tools_sanitize_recording_hide_key($hide_key);
    if ($primary !== '') {
        $remove_keys[] = $primary;
    }
    if ($word_id > 0) {
        $remove_keys[] = 'word:' . $word_id;
    }
    if ($image_id > 0) {
        $remove_keys[] = 'image:' . $image_id;
    }
    if ($prompt_card_id > 0) {
        $remove_keys[] = 'prompt_card:' . $prompt_card_id;
    }
    $title_key = ll_tools_build_recording_hide_key(0, 0, $title);
    if ($title_key !== '') {
        $remove_keys[] = $title_key;
    }
    $remove_keys = array_values(array_unique(array_filter($remove_keys)));

    if (empty($remove_keys)) {
        return $existing;
    }

    foreach ($remove_keys as $candidate) {
        unset($existing[$candidate]);
    }

    ll_tools_save_hidden_recording_words($user_id, $existing);
    return ll_tools_get_hidden_recording_words($user_id);
}

function ll_audio_recording_interface_shortcode($atts) {
    $utility_nav_base = function_exists('ll_tools_render_frontend_user_utility_menu')
        ? ll_tools_render_frontend_user_utility_menu([
            'current_area' => 'recorder',
        ])
        : '';

    // Require user to be logged in
    if (!is_user_logged_in()) {
        $is_recorder_invite_signup = function_exists('ll_tools_recorder_invite_current_request_allows_signup_registration')
            && ll_tools_recorder_invite_current_request_allows_signup_registration();
        return $utility_nav_base . ll_tools_render_login_window([
            'container_class' => 'll-recording-interface ll-login-required',
            'title' => __('Sign in to record', 'll-tools-text-domain'),
            'message' => __('Use an account with recording access to continue.', 'll-tools-text-domain'),
            'submit_label' => __('Continue', 'll-tools-text-domain'),
            'redirect_to' => ll_tools_get_current_request_url(),
            'show_registration' => $is_recorder_invite_signup,
            'registration_title' => __('Create recorder account', 'll-tools-text-domain'),
            'registration_message' => __('This invite can create a recorder account for this word set or connect an existing account with the invited email address.', 'll-tools-text-domain'),
            'registration_submit_label' => __('Create recorder account', 'll-tools-text-domain'),
        ]);
    }

    if (!ll_tools_user_can_record()) {
        return $utility_nav_base . '<div class="ll-recording-interface"><p>' .
               __('You do not have permission to record audio. If you think this is a mistake, ask for the "Audio Recorder" user role to be added to your user account.', 'll-tools-text-domain') . '</p></div>';
    }

    // Get user-specific configuration from meta (if exists)
    $current_user_id = get_current_user_id();
    $user_config = get_user_meta($current_user_id, 'll_recording_config', true);
    $hidden_recording_words = ll_tools_get_hidden_recording_words_list($current_user_id);

    // Merge user config with shortcode attributes (shortcode takes precedence if specified)
    $defaults = [];
    if (is_array($user_config)) {
        $defaults = $user_config;
    }

    $atts = shortcode_atts(array_merge([
        'category' => '',
        'wordset'  => '',
        'language' => '',
        'include_recording_types' => '',
        'exclude_recording_types' => '',
        'allow_new_words' => '',
        'auto_process_recordings' => '',
        'start_word' => '',
    ], $defaults), $atts);
    $launch_category = sanitize_title(ll_tools_recorder_get_launch_request_value('ll_record_category'));
    $launch_word_id = absint(ll_tools_recorder_get_launch_request_value('ll_record_word'));
    $atts = ll_tools_recorder_apply_launch_request_overrides($atts);
    $start_word_id = absint($atts['start_word'] ?? 0);

    // Resolve wordset term IDs
    $requested_wordset_spec = trim((string) ($atts['wordset'] ?? ''));
    $wordset_term_ids = ll_resolve_wordset_term_ids_or_default($atts['wordset']);
    if (function_exists('ll_tools_filter_recording_wordset_ids_for_user')) {
        $wordset_term_ids = ll_tools_filter_recording_wordset_ids_for_user($wordset_term_ids, $current_user_id);
    }
    if (function_exists('ll_tools_select_recording_wordset_ids_for_user')) {
        $wordset_term_ids = ll_tools_select_recording_wordset_ids_for_user($wordset_term_ids, $current_user_id);
    }
    if ($requested_wordset_spec === '' && function_exists('ll_tools_get_recording_switchable_wordset_ids_for_user')) {
        $switchable_ids = ll_tools_get_recording_switchable_wordset_ids_for_user($current_user_id);
        if (!empty($switchable_ids)) {
            $primary_wordset_id = ll_tools_get_primary_recording_wordset_id_for_user($switchable_ids, $current_user_id);
            if ($primary_wordset_id > 0) {
                $wordset_term_ids = [$primary_wordset_id];
            }
        }
    }
    if (empty($wordset_term_ids)) {
        return $utility_nav_base . '<div class="ll-recording-interface"><p>' .
               __('No recording word set is assigned for this account. Ask the word set manager to assign a private word set.', 'll-tools-text-domain') .
               '</p></div>';
    }
    $utility_nav_context = function_exists('ll_tools_render_frontend_user_utility_menu')
        ? ll_tools_render_frontend_user_utility_menu([
            'current_area' => 'recorder',
            'wordset' => (int) $wordset_term_ids[0],
        ])
        : $utility_nav_base;

    $allow_new_words = !empty($atts['allow_new_words']);
    $auto_process_recordings = !empty($atts['auto_process_recordings']);

    $initial_queue_pagination = [
        'category' => '',
        'page' => 1,
        'per_page' => 0,
        'has_more' => false,
        'count' => 0,
        'count_is_lower_bound' => false,
    ];

    $requested_category = sanitize_title((string) ($atts['category'] ?? ''));
    if ($requested_category === '' && $start_word_id > 0) {
        $requested_category = ll_tools_get_recording_category_slug_for_word($start_word_id, $wordset_term_ids);
    }
    $recorder_view = $requested_category === '' ? 'overview' : 'category';
    $show_recorder_overview_back = $recorder_view === 'category'
        && ($launch_category !== '' || $launch_word_id > 0);
    $recorder_summary_categories = [];
    $recorder_summary_catalog_complete = true;
    $recorder_summary_cached_overview = [
        'complete' => false,
        'generation' => '',
        'groups' => [],
        'resolved_slugs' => [],
        'pending_slugs' => [],
        'status' => [],
    ];
    $recorder_summary_cached_group_lookup = [];
    $recorder_summary_resolved_slug_lookup = [];
    if (
        !empty($wordset_term_ids)
        && function_exists('ll_tools_wordset_page_get_recorder_queue_summary_categories')
    ) {
        $recorder_summary_categories = ll_tools_wordset_page_get_recorder_queue_summary_categories(
            (int) $wordset_term_ids[0],
            $current_user_id,
            $recorder_summary_catalog_complete
        );
        if (!$recorder_summary_catalog_complete) {
            // A partial catalog is not authoritative. Keep the overview in a
            // retryable loading/error state rather than inventing or omitting
            // queues from incomplete source data.
            $recorder_summary_categories = [];
        }
    }
    if ($requested_category !== '') {
        $queue_page = ll_tools_get_recording_category_queue_page($requested_category, $wordset_term_ids, $atts['include_recording_types'], $atts['exclude_recording_types'], 1, 0, $current_user_id);
        $images_needing_audio = (array) ($queue_page['items'] ?? []);
        $initial_queue_pagination = (array) ($queue_page['pagination'] ?? $initial_queue_pagination);
        if ($start_word_id > 0) {
            $images_needing_audio = ll_tools_prioritize_recording_item_by_word_id($images_needing_audio, $start_word_id);
        }
        $available_categories = ll_tools_get_recording_categories_from_items($images_needing_audio);
        $available_category_counts = ll_tools_get_recording_category_counts_from_items($images_needing_audio);

        if (!empty($available_categories)) {
            $initial_category = isset($available_categories[$requested_category])
                ? $requested_category
                : (string) key($available_categories);
        } else {
            $initial_category = $requested_category;
            $category_label = __('Uncategorized', 'll-tools-text-domain');
            if ($requested_category !== 'uncategorized') {
                $requested_term = function_exists('ll_tools_recorder_resolve_category_term_for_wordsets')
                    ? ll_tools_recorder_resolve_category_term_for_wordsets($requested_category, $wordset_term_ids, false)
                    : get_term_by('slug', $requested_category, 'word-category');
                if ($requested_term instanceof WP_Term && !is_wp_error($requested_term)) {
                    $initial_category = (string) $requested_term->slug;
                    $category_label = ll_tools_recorder_get_category_label($requested_term, $wordset_term_ids);
                } else {
                    $category_label = $requested_category;
                }
            }
            $available_categories = [
                $initial_category => $category_label,
            ];
            $available_category_counts = [
                $initial_category => 0,
            ];
        }
        if (!empty($initial_queue_pagination['count'])) {
            $available_category_counts[$initial_category] = max(
                (int) ($available_category_counts[$initial_category] ?? 0),
                (int) $initial_queue_pagination['count']
            );
        }
    } else {
        $available_categories = [];
        $available_category_counts = [];
        foreach ($recorder_summary_categories as $summary_category) {
            if (!is_array($summary_category)) {
                continue;
            }
            $summary_slug = sanitize_title((string) ($summary_category['slug'] ?? ''));
            if ($summary_slug === '') {
                continue;
            }
            $summary_name = trim((string) ($summary_category['name'] ?? ''));
            if ($summary_name === '') {
                $summary_name = $summary_slug === 'uncategorized'
                    ? __('Uncategorized', 'll-tools-text-domain')
                    : $summary_slug;
            }
            $available_categories[$summary_slug] = $summary_name;
            $available_category_counts[$summary_slug] = -1;
        }
        // The overview is intentionally category-neutral. Category cards load
        // independently, and the focused queue is hydrated only after the user
        // opens a category URL.
        $initial_category = '';
        $images_needing_audio = [];
    }
    if ($requested_category === '' && $recorder_summary_catalog_complete && empty($recorder_summary_categories)) {
        foreach ($available_categories as $summary_slug => $summary_name) {
            $recorder_summary_categories[] = [
                'id' => 0,
                'slug' => (string) $summary_slug,
                'name' => (string) $summary_name,
            ];
        }
    }

    ll_enqueue_recording_assets($auto_process_recordings);

    // Get recording types for dropdown (based on initial images)
    $recording_types = [];
    foreach ($images_needing_audio as $img) {
        if (is_array($img['missing_types'])) {
            $recording_types = array_merge($recording_types, $img['missing_types']);
        }
        if (is_array($img['existing_types'])) {
            $recording_types = array_merge($recording_types, $img['existing_types']);
        }
    }
    $dropdown_types = ll_build_recording_type_payload($recording_types);

    // Get current user info for display
    $current_user = wp_get_current_user();

    $all_recording_types = [];
    if ($allow_new_words) {
        $all_recording_types = get_terms([
            'taxonomy'   => 'recording_type',
            'hide_empty' => false,
        ]);
        if (is_wp_error($all_recording_types)) {
            $all_recording_types = [];
        } else {
            usort($all_recording_types, static function ($left, $right) {
                return ll_compare_recording_type_slugs($left->slug, $right->slug);
            });
        }
    }

    // Get wordset name and switchable options for display.
    $current_wordset_id = !empty($wordset_term_ids) ? (int) $wordset_term_ids[0] : 0;
    $current_wordset_term = $current_wordset_id > 0 ? get_term($current_wordset_id, 'wordset') : null;
    $wordset_name = '';
    $current_wordset_slug = '';
    if ($current_wordset_term instanceof WP_Term && !is_wp_error($current_wordset_term)) {
        $wordset_name = (string) $current_wordset_term->name;
        $current_wordset_slug = (string) $current_wordset_term->slug;
    }
    if ($current_wordset_slug === '') {
        $current_wordset_slug = (string) $atts['wordset'];
    }
    $switchable_wordsets = function_exists('ll_tools_get_recording_switchable_wordsets_for_user')
        ? ll_tools_get_recording_switchable_wordsets_for_user($current_user_id)
        : [];
    $hide_recorder_text = function_exists('ll_tools_wordset_should_hide_recorder_text')
        ? ll_tools_wordset_should_hide_recorder_text($wordset_term_ids)
        : (bool) get_option('ll_hide_recording_titles', 0);
    $images_needing_audio = ll_tools_recorder_add_queue_display_text($images_needing_audio, $wordset_term_ids, $hide_recorder_text);
    $recorder_overview_url = remove_query_arg(
        ['ll_record_category', 'll_record_word'],
        function_exists('ll_tools_get_current_request_url') ? ll_tools_get_current_request_url() : ''
    );
    if (
        !empty($wordset_term_ids)
        && $recorder_summary_catalog_complete
        && function_exists('ll_tools_wordset_page_get_recorder_queue_cached_overview')
    ) {
        $recorder_summary_cached_overview = ll_tools_wordset_page_get_recorder_queue_cached_overview(
            (int) $wordset_term_ids[0],
            $current_user_id,
            $recorder_summary_categories,
            (string) $atts['include_recording_types'],
            (string) $atts['exclude_recording_types'],
            $recorder_summary_catalog_complete
        );
        foreach ((array) ($recorder_summary_cached_overview['groups'] ?? []) as $cached_group) {
            if (!is_array($cached_group)) {
                continue;
            }
            $cached_slug = sanitize_title((string) ($cached_group['slug'] ?? ''));
            if ($cached_slug !== '') {
                $recorder_summary_cached_group_lookup[$cached_slug] = $cached_group;
            }
        }
        foreach ((array) ($recorder_summary_cached_overview['resolved_slugs'] ?? []) as $resolved_slug) {
            $resolved_slug = sanitize_title((string) $resolved_slug);
            if ($resolved_slug !== '') {
                $recorder_summary_resolved_slug_lookup[$resolved_slug] = true;
            }
        }

        $pending_summary_slugs = array_values(array_filter(array_map(
            'sanitize_title',
            (array) ($recorder_summary_cached_overview['pending_slugs'] ?? [])
        )));
        ll_tools_wordset_page_track_active_recorder_overview(
            (int) $wordset_term_ids[0],
            $current_user_id,
            (string) $atts['include_recording_types'],
            (string) $atts['exclude_recording_types']
        );
        if (!empty($pending_summary_slugs) && function_exists('ll_tools_wordset_page_schedule_recorder_queue_summary_warmup')) {
            ll_tools_wordset_page_schedule_recorder_queue_summary_warmup(
                (int) $wordset_term_ids[0],
                $current_user_id,
                (string) $atts['include_recording_types'],
                (string) $atts['exclude_recording_types'],
                (string) ($recorder_summary_cached_overview['generation'] ?? ''),
                0,
                $pending_summary_slugs
            );
        }
    }

    wp_localize_script('ll-audio-recorder', 'll_recorder_data', [
        'ajax_url'        => admin_url('admin-ajax.php'),
        'nonce'           => wp_create_nonce('ll_upload_recording'),
        'view'             => $recorder_view,
        'images'          => $images_needing_audio,
        'available_categories' => $available_categories,
        'language'        => $atts['language'],
        'target_text_language' => ll_tools_resolve_language_code_from_label(ll_tools_get_wordset_language_label($wordset_term_ids)),
        'translation_text_language' => ll_tools_resolve_language_code_from_label(ll_tools_get_wordset_translation_language($wordset_term_ids)),
        'wordset'         => $current_wordset_slug,
        'wordset_ids'     => $wordset_term_ids,
        'sort_locale'     => get_locale(),
        'hide_name'       => $hide_recorder_text,
        'hide_recorder_text' => $hide_recorder_text,
        'recording_types' => $dropdown_types,
        'recording_type_order' => ll_get_recording_type_prompt_order(),
        'recording_type_icons' => ll_get_recording_type_icons_map(),
        'allow_new_words' => $allow_new_words,
        'assembly_enabled' => ((string) get_option('ll_assemblyai_api_key', '') !== ''),
        'deepl_enabled'    => ((string) get_option('ll_deepl_api_key', '') !== ''),
        'user_display_name' => $current_user->display_name,
        'require_all_types' => true,
        'initial_category' => $initial_category,
        'include_types'    => $atts['include_recording_types'],
        'exclude_types'    => $atts['exclude_recording_types'],
        'auto_process_recordings' => $auto_process_recordings,
        'request_timeout_ms' => max(5000, min(120000, (int) apply_filters(
            'll_tools_recorder_request_timeout_ms',
            30000,
            $wordset_term_ids,
            $recorder_view
        ))),
        'category_queue' => array_merge($initial_queue_pagination, [
            'category' => $initial_category,
        ]),
        'category_overview' => [
            'enabled' => $requested_category === ''
                && !empty($wordset_term_ids)
                && function_exists('ll_tools_wordset_page_build_recorder_queue_summary_batch'),
            'catalog_complete' => $recorder_summary_catalog_complete,
            'generation' => (string) ($recorder_summary_cached_overview['generation'] ?? ''),
            'cache_complete' => !empty($recorder_summary_cached_overview['complete']),
            'action' => 'll_tools_recorder_queue_summaries',
            'category_url_base' => $recorder_overview_url,
            'show_all_categories' => true,
            'batch_size' => function_exists('ll_tools_wordset_page_get_recorder_queue_summary_batch_size')
                ? ll_tools_wordset_page_get_recorder_queue_summary_batch_size()
                : 6,
            'max_auto_retries' => 12,
        ],
        'preserve_original_audio' => function_exists('ll_tools_should_keep_original_audio_for_wordsets')
            ? ll_tools_should_keep_original_audio_for_wordsets($wordset_term_ids)
            : false,
        'stop_delay_ms'    => max(0, (int) apply_filters('ll_tools_recorder_stop_delay_ms', 500)),
        'transcribe_poll_attempts' => (int) apply_filters('ll_tools_recorder_transcribe_poll_attempts', 20),
        'transcribe_poll_interval_ms' => (int) apply_filters('ll_tools_recorder_transcribe_poll_interval_ms', 1200),
        'current_user_id'  => get_current_user_id(),
        'hidden_words'    => $hidden_recording_words,
        'hidden_count'    => count($hidden_recording_words),
        'i18n' => [
            'uploading' => __('Uploading...', 'll-tools-text-domain'),
            'checking_upload' => __('Checking upload...', 'll-tools-text-domain'),
            'success' => __('Success! Recording will be processed later.', 'll-tools-text-domain'),
            'success_processed' => __('Success! Recording published.', 'll-tools-text-domain'),
            'error_prefix' => __('Error:', 'll-tools-text-domain'),
            'upload_failed' => __('Upload failed:', 'll-tools-text-domain'),
            'saved_next_type' => __('Saved. Next type selected.', 'll-tools-text-domain'),
            'skipped_type' => __('Skipped this type. Next type selected.', 'll-tools-text-domain'),
            'skipped_word' => __('Word skipped. Moving to next item.', 'll-tools-text-domain'),
            'all_complete' => __('All recordings completed for the selected set. Thank you!', 'll-tools-text-domain'),
            'category' => __('Category:', 'll-tools-text-domain'),
            'uncategorized' => __('Uncategorized', 'll-tools-text-domain'),
            'no_blob' => __('No audio blob to submit', 'll-tools-text-domain'),
            'microphone_error' => __('Error: Could not access microphone', 'll-tools-text-domain'),
            'keep_mic_on' => __('Keep mic on between takes', 'll-tools-text-domain'),
            'mic_ready' => __('Mic on between takes', 'll-tools-text-domain'),
            'mic_interrupted' => __('Microphone disconnected. Try recording again.', 'll-tools-text-domain'),
            'recording_starting' => __('Starting...', 'll-tools-text-domain'),
            'processing' => __('Processing audio...', 'll-tools-text-domain'),
            'processing_ready' => __('Review the processed audio below.', 'll-tools-text-domain'),
            'processing_trim_failed' => __('Unable to process audio.', 'll-tools-text-domain'),
            'processing_failed' => __('Audio processing failed. You can upload the raw recording instead.', 'll-tools-text-domain'),
            'starting_upload' => __('Starting upload for image:', 'll-tools-text-domain'),
            'http_error' => __('HTTP %d: %s', 'll-tools-text-domain'),
            'invalid_response' => __('Server returned invalid response format', 'll-tools-text-domain'),
            'request_failed' => __('Request failed', 'll-tools-text-domain'),
            'switching_category' => __('Switching category...', 'll-tools-text-domain'),
            'loading_more_category' => __('Loading more words in this category...', 'll-tools-text-domain'),
            'category_read_failed' => __('Unable to load words right now. Please try again.', 'll-tools-text-domain'),
            'skipping'            => __('Skipping...', 'll-tools-text-domain'),
            'skip_failed'         => __('Skip failed:', 'll-tools-text-domain'),
            'no_images_in_category'=> __('No images need audio in this category.', 'll-tools-text-domain'),
            'category_switched'   => __('Category switched. Ready to record.', 'll-tools-text-domain'),
            'switch_failed'       => __('Switch failed:', 'll-tools-text-domain'),
            'switch_failed_message' => __('Switch failed', 'll-tools-text-domain'),
            'category_overview_loading' => __('Loading recording queues...', 'll-tools-text-domain'),
            'category_overview_loaded' => __('Recording queues loaded.', 'll-tools-text-domain'),
            'category_overview_error' => __('Some recording queues could not be loaded.', 'll-tools-text-domain'),
            'category_overview_retry' => __('Retry', 'll-tools-text-domain'),
            'category_overview_empty' => __('No words currently need recordings.', 'll-tools-text-domain'),
            'new_word_preparing'  => __('Preparing new word...', 'll-tools-text-domain'),
            'new_word_failed'     => __('New word setup failed:', 'll-tools-text-domain'),
            'new_word_update_text_failed' => __('Failed to update word text', 'll-tools-text-domain'),
            'new_word_prepare_failed' => __('Failed to prepare new word', 'll-tools-text-domain'),
            'new_word_prepare_unknown' => __('New word creation could not be confirmed. Check for an existing draft before recording this word again.', 'll-tools-text-domain'),
            'new_word_prepare_retry' => __('Retry preparation', 'll-tools-text-domain'),
            'new_word_download_recording' => __('Download recording', 'll-tools-text-domain'),
            'new_word_prepare_recovering' => __('Checking new word...', 'll-tools-text-domain'),
            'new_word_text_conflict' => __('This word changed elsewhere. Review the saved text before choosing which changes to keep.', 'll-tools-text-domain'),
            'new_word_saved_text' => __('Current saved text', 'll-tools-text-domain'),
            'new_word_use_saved_text' => __('Use saved text', 'll-tools-text-domain'),
            'new_word_save_my_changes' => __('Save my changes', 'll-tools-text-domain'),
            'new_word_check_saved_text' => __('Check saved text', 'll-tools-text-domain'),
            'new_word_text_read_failed' => __('The saved word text could not be checked. Please try again.', 'll-tools-text-domain'),
            'new_word_saving' => __('Saving...', 'll-tools-text-domain'),
            'new_word_saved' => __('Saved', 'll-tools-text-domain'),
            'new_word_missing_data' => __('Missing word data', 'll-tools-text-domain'),
            'new_word_label'      => __('New word', 'll-tools-text-domain'),
            'new_word_missing_category' => __('Enter a category name or disable "Create new category".', 'll-tools-text-domain'),
            'new_word_missing_recording' => __('Record audio before saving this word.', 'll-tools-text-domain'),
            'transcribing'        => __('Transcribing...', 'll-tools-text-domain'),
            'translating'         => __('Translating...', 'll-tools-text-domain'),
            'transcription_failed'=> __('Transcription failed:', 'll-tools-text-domain'),
            'transcription_request_failed' => __('Transcription failed', 'll-tools-text-domain'),
            'transcription_timeout'=> __('Transcription is still processing. Please try again in a moment.', 'll-tools-text-domain'),
            'transcription_unavailable' => __('Speech-to-text is not available. Please enter the word manually.', 'll-tools-text-domain'),
            'translation_failed'  => __('Translation failed:', 'll-tools-text-domain'),
            'translation_request_failed' => __('Translation failed', 'll-tools-text-domain'),
            'translation_ready'   => __('Translation ready.', 'll-tools-text-domain'),
            'insecure_context'    => __('Microphone requires a secure connection. Please use HTTPS or localhost.', 'll-tools-text-domain'),
            'mic_permission_blocked' => __('Microphone permission is blocked for this site. Click the lock icon in the address bar → Site settings → allow Microphone, then reload.', 'll-tools-text-domain'),
            'no_mic_devices'      => __('No microphone input devices detected. Check Windows microphone privacy and Sound settings.', 'll-tools-text-domain'),
            'mic_error_insecure'  => __('Microphone requires a secure connection. Open this page over HTTPS or localhost and try again.', 'll-tools-text-domain'),
            'mic_error_permission_blocked' => __('Microphone permission is blocked for this site. Click the lock icon → Site settings → set Microphone to Allow, then reload the page.', 'll-tools-text-domain'),
            'mic_error_permission_not_granted' => __('Microphone access was not granted. If no browser prompt appears, open Site settings from the lock icon and allow Microphone for this site, then reload.', 'll-tools-text-domain'),
            'mic_error_in_use'    => __('Microphone is in use by another app or blocked by the OS. Close apps that use the mic (Zoom/Teams/Discord), then try again.', 'll-tools-text-domain'),
            'mic_error_not_found' => __('No microphone found. Connect a microphone and check Windows Privacy & Sound settings.', 'll-tools-text-domain'),
            'mic_error_constraints' => __('The selected microphone doesn’t meet the requested constraints. Set your default input device in system settings and try again.', 'll-tools-text-domain'),
            'mic_error_security'  => __('Browser blocked access due to security policy. Ensure you are on HTTPS and try again.', 'll-tools-text-domain'),
            'mic_error_abort'     => __('Audio capture aborted unexpectedly. Try again.', 'll-tools-text-domain'),
            'mic_hint_permission' => __('Windows/Chrome: Click the lock icon → Site settings → Microphone: Allow.', 'll-tools-text-domain'),
            'mic_hint_no_inputs'  => __('No input devices detected: Windows Settings → Privacy & Security → Microphone → allow apps and desktop apps; then check Sound settings for the default input.', 'll-tools-text-domain'),
            'recording_format_unsupported' => __('Browser does not support required audio formats for recording', 'll-tools-text-domain'),
            'hiding'             => __('Hiding...', 'll-tools-text-domain'),
            'hide_failed'        => __('Hide failed:', 'll-tools-text-domain'),
            'hidden_success'     => __('Word hidden. Moving to the next item.', 'll-tools-text-domain'),
            'hide_while_recording' => __('Stop recording before hiding this word.', 'll-tools-text-domain'),
            'hidden_words'       => __('Hidden words', 'll-tools-text-domain'),
            'hidden_empty'       => __('No hidden words yet.', 'll-tools-text-domain'),
            'unhide'             => __('Unhide', 'll-tools-text-domain'),
            'unhide_failed'      => __('Unhide failed:', 'll-tools-text-domain'),
            'unhide_success'     => __('Word unhidden.', 'll-tools-text-domain'),
            'verify_no_recording_found' => __('HTTP 500 (no recording found)', 'll-tools-text-domain'),
            'verify_failed'      => __('Verify failed', 'll-tools-text-domain'),
            'play'               => __('Play', 'll-tools-text-domain'),
            'processing_short'   => __('Processing...', 'll-tools-text-domain'),
            'type_state_active'  => __('Selected', 'll-tools-text-domain'),
            'type_state_recorded_by_me' => __('Recorded by you', 'll-tools-text-domain'),
            'type_state_needed'  => __('Needs recording', 'll-tools-text-domain'),
            'type_state_optional'=> __('Available', 'll-tools-text-domain'),
            'type_chip_aria_template' => __('%1$s (%2$s)', 'll-tools-text-domain'),
            'recording_prompt_label' => __('Say:', 'll-tools-text-domain'),
        ],
    ]);
    $recording_history = function_exists('ll_tools_recording_history_render')
        ? ll_tools_recording_history_render((int) $current_wordset_id)
        : '';

    ob_start();
    ?>
    <?php
    $initial_count = is_array($images_needing_audio) ? count($images_needing_audio) : 0;
    // This site-specific account preference cannot be enabled by a shortcode or launch URL.
    $keep_mic_on = get_user_option('ll_tools_recorder_keep_mic_on', $current_user_id) === '1';
    $render_keep_mic = static function () use ($keep_mic_on): void {
        ?>
        <label class="ll-keep-mic">
            <input type="checkbox" autocomplete="off" class="ll-keep-mic-input"<?php checked($keep_mic_on); ?>>
            <span class="ll-keep-mic-label" aria-live="polite"><?php esc_html_e('Keep mic on between takes', 'll-tools-text-domain'); ?></span>
        </label>
        <?php
    };
    ?>
    <?php if ($show_recorder_overview_back) : ?>
    <dialog class="ll-recorder-workspace" open aria-label="<?php esc_attr_e('Record Audio', 'll-tools-text-domain'); ?>">
    <?php else : ?>
    <?php echo $utility_nav_context; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    <?php endif; ?>
    <div class="ll-recording-interface">
        <!-- Compact header - focused progress, wordset, actions, user -->
        <div class="ll-recording-header">
            <?php if ($recorder_view === 'category') : ?>
            <?php if ($show_recorder_overview_back) : ?>
            <a class="ll-recorder-category-back" href="<?php echo esc_url($recorder_overview_url); ?>" data-ll-recorder-category-back aria-label="<?php esc_attr_e('Back to categories', 'll-tools-text-domain'); ?>">
                <span class="ll-recorder-category-back__icon" aria-hidden="true">
                    <svg viewBox="0 0 16 16" focusable="false" aria-hidden="true">
                        <path d="M9.8 3.2L5 8l4.8 4.8" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="ll-recorder-category-back__label"><?php esc_html_e('Back to categories', 'll-tools-text-domain'); ?></span>
            </a>
            <?php endif; ?>
            <div class="ll-recording-progress">
                <span class="ll-current-num"><?php echo $initial_count ? 1 : 0; ?></span> / <span class="ll-total-num"><?php echo $initial_count; ?></span>
            </div>
            <input type="hidden" id="ll-category-select" value="<?php echo esc_attr($initial_category); ?>">
            <?php endif; ?>

            <?php if ($show_recorder_overview_back) : ?>
            <details class="ll-recorder-workspace-menu">
                <summary class="ll-recorder-workspace-menu__toggle" aria-label="<?php esc_attr_e('Tools', 'll-tools-text-domain'); ?>" title="<?php esc_attr_e('Tools', 'll-tools-text-domain'); ?>">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" focusable="false" aria-hidden="true">
                        <circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/>
                    </svg>
                </summary>
                <div class="ll-recorder-workspace-menu__content">
            <?php endif; ?>

            <?php if (count($switchable_wordsets) > 1): ?>
            <div class="ll-wordset-selector">
                <label for="ll-wordset-select"><?php esc_html_e('Set', 'll-tools-text-domain'); ?></label>
                <select id="ll-wordset-select" aria-label="<?php esc_attr_e('Word set', 'll-tools-text-domain'); ?>">
                    <?php foreach ($switchable_wordsets as $switchable_wordset): ?>
                        <?php
                        if (!($switchable_wordset instanceof WP_Term) || is_wp_error($switchable_wordset)) {
                            continue;
                        }
                        ?>
                        <option value="<?php echo esc_attr((string) $switchable_wordset->term_id); ?>" <?php selected($current_wordset_id, (int) $switchable_wordset->term_id); ?>>
                            <?php echo esc_html($switchable_wordset->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php elseif ($wordset_name): ?>
            <div class="ll-wordset-display">
                <span><?php _e('Set:', 'll-tools-text-domain'); ?></span>
                <strong><?php echo esc_html($wordset_name); ?></strong>
            </div>
            <?php endif; ?>

            <?php if (!empty($wordset_term_ids)) :
                $remaining = $recorder_summary_cached_overview['recording_total'] ?? null;
                ?>
                <span class="ll-recording-remaining" role="status">
                    <?php esc_html_e('Recordings remaining', 'll-tools-text-domain'); ?>
                    <strong data-ll-recording-remaining aria-busy="<?php echo $remaining === null ? 'true' : 'false'; ?>"><?php echo $remaining === null ? '…' : esc_html(number_format_i18n($remaining)); ?></strong>
                </span>
            <?php endif; ?>
            <?php if ($allow_new_words): ?>
            <div class="ll-new-word-toggle">
                <button
                    type="button"
                    class="ll-btn ll-btn-secondary"
                    id="ll-new-word-toggle"
                    aria-haspopup="dialog"
                    aria-expanded="false"
                    aria-controls="ll-new-word-panel"
                >
                    <?php _e('Record New Word', 'll-tools-text-domain'); ?>
                </button>
            </div>
            <?php endif; ?>

            <div class="ll-hidden-words-toggle">
                <button
                    type="button"
                    class="ll-btn ll-hidden-words-toggle-btn"
                    id="ll-hidden-words-toggle"
                    aria-haspopup="dialog"
                    aria-expanded="false"
                    aria-controls="ll-hidden-words-panel"
                    title="<?php esc_attr_e('Hidden words', 'll-tools-text-domain'); ?>"
                >
                    <span class="ll-hidden-words-toggle-icon" aria-hidden="true">
                        <svg viewBox="0 0 64 64" width="18" height="18" fill="none" focusable="false" aria-hidden="true">
                            <path d="M6 32 C14 26, 22 22, 32 22 C42 22, 50 26, 58 32 C50 38, 42 42, 32 42 C22 42, 14 38, 6 32Z" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                            <circle cx="32" cy="32" r="7" fill="currentColor" />
                            <path d="M16 16 L48 48" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" />
                        </svg>
                    </span>
                    <span class="ll-hidden-words-toggle-label"><?php esc_html_e('Hidden', 'll-tools-text-domain'); ?></span>
                    <span class="ll-hidden-words-count" id="ll-hidden-words-count"><?php echo esc_html((string) count($hidden_recording_words)); ?></span>
                </button>
            </div>

            <div class="ll-recorder-info">
                <?php echo esc_html($current_user->display_name); ?>
            </div>

            <?php if ($show_recorder_overview_back) : ?>
                <?php echo $recording_history; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </details>
            <?php endif; ?>
        </div>

        <?php if (!$show_recorder_overview_back) : ?>
            <?php echo $recording_history; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <?php endif; ?>

        <?php if ($recorder_view === 'overview') : ?>
        <?php
        $recorder_summary_pending_slugs = array_values(array_filter(array_map(
            'sanitize_title',
            (array) ($recorder_summary_cached_overview['pending_slugs'] ?? [])
        )));
        $recorder_summary_cache_complete = !empty($recorder_summary_cached_overview['complete']);
        $recorder_summary_cached_groups = array_values(array_filter(
            (array) ($recorder_summary_cached_overview['groups'] ?? []),
            'is_array'
        ));
        ?>
        <section class="ll-recorder-category-overview" data-ll-recorder-category-overview aria-busy="<?php echo $recorder_summary_catalog_complete && empty($recorder_summary_pending_slugs) ? 'false' : 'true'; ?>">
            <div class="ll-recorder-category-grid" data-ll-recorder-category-grid>
                <?php foreach ($recorder_summary_categories as $summary_category) : ?>
                    <?php
                    if (!is_array($summary_category) || !function_exists('ll_tools_wordset_page_render_recorder_queue_category_placeholder')) {
                        continue;
                    }
                    $summary_slug = sanitize_title((string) ($summary_category['slug'] ?? ''));
                    if ($summary_slug === '') {
                        continue;
                    }
                    $summary_category_url = add_query_arg(
                        'll_record_category',
                        $summary_slug,
                        $recorder_overview_url
                    );
                    if (isset($recorder_summary_resolved_slug_lookup[$summary_slug])) {
                        $cached_group = $recorder_summary_cached_group_lookup[$summary_slug] ?? null;
                        if (is_array($cached_group) && function_exists('ll_tools_wordset_page_render_recorder_queue_category_card')) {
                            echo ll_tools_wordset_page_render_recorder_queue_category_card(
                                $cached_group,
                                $summary_category_url,
                                [
                                    'interaction' => 'link',
                                    'class' => 'll-recorder-category-card',
                                ]
                            ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        }
                        continue;
                    }
                    echo ll_tools_wordset_page_render_recorder_queue_category_placeholder($summary_category, [
                        // Unknown summaries remain native links with a fixed
                        // card footprint while the bounded cache warmer runs.
                        'hidden' => false,
                        'neutral' => false,
                        'interactive' => true,
                        'category_url' => $summary_category_url,
                    ]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    ?>
                <?php endforeach; ?>
                <span class="ll-recorder-category-overview__more" data-ll-recorder-category-more aria-hidden="true" hidden>&hellip;</span>
            </div>
            <p class="ll-recorder-category-overview__empty" data-ll-recorder-category-empty<?php echo $recorder_summary_cache_complete && empty($recorder_summary_cached_groups) ? '' : ' hidden'; ?>>
                <?php esc_html_e('No words currently need recordings.', 'll-tools-text-domain'); ?>
            </p>
            <div class="ll-recorder-category-overview__status-row">
                <span data-ll-recorder-category-status role="status" aria-live="polite">
                    <?php
                    if (!$recorder_summary_catalog_complete) {
                        esc_html_e('Some recording queues could not be loaded.', 'll-tools-text-domain');
                    } elseif (!empty($recorder_summary_pending_slugs)) {
                        esc_html_e('Loading recording queues...', 'll-tools-text-domain');
                    }
                    ?>
                </span>
                <button type="button" class="ll-btn ll-btn-secondary ll-recorder-category-overview__retry" data-ll-recorder-category-retry<?php echo $recorder_summary_catalog_complete ? ' hidden' : ''; ?>>
                    <?php esc_html_e('Retry', 'll-tools-text-domain'); ?>
                </button>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($recorder_view === 'overview' && $allow_new_words) : ?>
        <?php
        // New-word recording shares the focused recorder's type state. Keep
        // that state available without rendering the focused recorder UI.
        ?>
        <select id="ll-recording-type" hidden aria-hidden="true" tabindex="-1"></select>
        <?php endif; ?>

        <div class="ll-hidden-words-overlay" id="ll-hidden-words-overlay" hidden>
            <div class="ll-hidden-words-overlay-backdrop" id="ll-hidden-words-backdrop"></div>
            <div class="ll-hidden-words-panel" id="ll-hidden-words-panel" role="dialog" aria-modal="true" aria-labelledby="ll-hidden-words-title" tabindex="-1" hidden>
                <div class="ll-hidden-words-panel-head">
                    <h3 class="ll-hidden-words-title" id="ll-hidden-words-title"><?php esc_html_e('Hidden words', 'll-tools-text-domain'); ?></h3>
                    <button type="button" class="ll-btn ll-hidden-words-close" id="ll-hidden-words-close" title="<?php esc_attr_e('Close', 'll-tools-text-domain'); ?>" aria-label="<?php esc_attr_e('Close', 'll-tools-text-domain'); ?>">
                        <svg viewBox="0 0 24 24" width="16" height="16" focusable="false" aria-hidden="true">
                            <path d="M6.7 5.3a1 1 0 0 0-1.4 1.4L10.6 12l-5.3 5.3a1 1 0 0 0 1.4 1.4l5.3-5.3 5.3 5.3a1 1 0 0 0 1.4-1.4L13.4 12l5.3-5.3a1 1 0 0 0-1.4-1.4L12 10.6Z" fill="currentColor" />
                        </svg>
                    </button>
                </div>
                <ul id="ll-hidden-words-list" class="ll-hidden-words-list"></ul>
                <p id="ll-hidden-words-empty" class="ll-hidden-words-empty"><?php esc_html_e('No hidden words yet.', 'll-tools-text-domain'); ?></p>
            </div>
        </div>

        <?php if ($allow_new_words): ?>
        <div class="ll-new-word-overlay" id="ll-new-word-overlay" hidden>
            <div class="ll-new-word-overlay-backdrop"></div>
            <div class="ll-new-word-panel" id="ll-new-word-panel" role="dialog" aria-modal="true" aria-labelledby="ll-new-word-title" tabindex="-1" style="display: none;">
                <div class="ll-new-word-card">
                    <div class="ll-new-word-shell">
                        <div class="ll-new-word-header">
                            <h3 id="ll-new-word-title"><?php _e('Record a New Word', 'll-tools-text-domain'); ?></h3>
                            <div class="ll-new-word-header-actions">
                                <div class="ll-new-word-auto-status" id="ll-new-word-auto-status" style="display:none;" role="status" aria-live="polite" aria-busy="false">
                                    <span class="ll-new-word-auto-icon" aria-hidden="true">🤖</span>
                                    <span class="ll-new-word-auto-spinner" aria-hidden="true"></span>
                                    <button type="button" class="ll-btn ll-new-word-auto-cancel" id="ll-new-word-auto-cancel" aria-label="<?php esc_attr_e('Cancel automatic transcription', 'll-tools-text-domain'); ?>">x</button>
                                </div>
                                <button type="button" class="ll-btn ll-new-word-close" id="ll-new-word-back" title="<?php esc_attr_e('Close', 'll-tools-text-domain'); ?>" aria-label="<?php esc_attr_e('Close', 'll-tools-text-domain'); ?>">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>
                        </div>
                        <div id="ll-new-word-status" class="ll-new-word-status" hidden role="status" aria-live="polite" aria-atomic="true"></div>

                        <div class="ll-new-word-layout">
                            <div class="ll-new-word-form">
                                <div class="ll-new-word-form-grid">
                                    <div class="ll-new-word-row ll-new-word-row--toggle ll-new-word-checkbox">
                                        <label>
                                            <input type="checkbox" id="ll-new-word-create-category" />
                                            <?php _e('Create a new category for these words', 'll-tools-text-domain'); ?>
                                        </label>
                                    </div>

                                    <div class="ll-new-word-row ll-new-word-row--category" id="ll-new-word-category-row">
                                        <label for="ll-new-word-category"><?php _e('Category', 'll-tools-text-domain'); ?></label>
                                        <select id="ll-new-word-category">
                                            <?php
                                            $uncat_label = __('Uncategorized', 'll-tools-text-domain');
                                            $category_terms = ll_tools_recorder_get_category_terms_for_wordsets($wordset_term_ids, get_current_user_id());
                                            $category_options = [];
                                            foreach ($category_terms as $term) {
                                                if (!($term instanceof WP_Term) || is_wp_error($term)) {
                                                    continue;
                                                }
                                                if ($term->slug === 'uncategorized') {
                                                    $uncat_label = ll_tools_recorder_get_category_label($term, $wordset_term_ids) ?: $uncat_label;
                                                    continue;
                                                }
                                                $category_options[$term->slug] = ll_tools_recorder_get_category_label($term, $wordset_term_ids);
                                            }
                                            if (!empty($category_options)) {
                                                asort($category_options, SORT_FLAG_CASE | SORT_NATURAL);
                                            }
                                            ?>
                                            <option value="uncategorized"><?php echo esc_html($uncat_label); ?></option>
                                            <?php foreach ($category_options as $slug => $name): ?>
                                                <option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($name); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="ll-new-word-create-fields" style="display: none;">
                                        <div class="ll-new-word-row">
                                            <label for="ll-new-word-category-name"><?php _e('New Category Name', 'll-tools-text-domain'); ?></label>
                                            <input type="text" id="ll-new-word-category-name" placeholder="<?php esc_attr_e('e.g., Food', 'll-tools-text-domain'); ?>" />
                                        </div>
                                        <div class="ll-new-word-row">
                                            <label><?php _e('Desired Recording Types', 'll-tools-text-domain'); ?></label>
                                            <div class="ll-new-word-types">
                                                <?php if (!empty($all_recording_types)): ?>
                                                    <?php foreach ($all_recording_types as $type): ?>
                                                        <?php
                                                        $type_name = ll_get_recording_type_name($type->slug, $type->name);
                                                        $type_icon = ll_get_recording_type_icon($type->slug);
                                                        ?>
                                                        <label class="ll-recording-type-option" data-recording-type="<?php echo esc_attr($type->slug); ?>">
                                                            <input
                                                                type="checkbox"
                                                                value="<?php echo esc_attr($type->slug); ?>"
                                                                data-type-name="<?php echo esc_attr($type_name); ?>"
                                                                <?php checked($type->slug, 'isolation'); ?>
                                                            />
                                                            <span class="ll-recording-type-option-icon" aria-hidden="true"><?php echo esc_html($type_icon); ?></span>
                                                            <span class="ll-recording-type-option-label"><?php echo esc_html($type_name); ?></span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <em><?php _e('No recording types available.', 'll-tools-text-domain'); ?></em>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="ll-new-word-row ll-new-word-row--target">
                                        <label for="ll-new-word-text-target"><?php _e('Target Word (optional)', 'll-tools-text-domain'); ?></label>
                                        <input type="text" id="ll-new-word-text-target" placeholder="<?php esc_attr_e('Enter the word in the target language', 'll-tools-text-domain'); ?>" />
                                    </div>
                                    <div class="ll-new-word-row ll-new-word-row--translation">
                                        <label for="ll-new-word-text-translation"><?php _e('Translation (optional)', 'll-tools-text-domain'); ?></label>
                                        <input type="text" id="ll-new-word-text-translation" placeholder="<?php esc_attr_e('Enter the translation', 'll-tools-text-domain'); ?>" />
                                    </div>
                                </div>
                            </div>

                            <div class="ll-new-word-sidebar">
                                <div class="ll-new-word-recording">
                                    <div class="ll-new-word-recording-controls">
                                        <button id="ll-new-word-record-btn" class="ll-btn ll-btn-record"
                                                title="<?php esc_attr_e('Record', 'll-tools-text-domain'); ?>"></button>
                                        <div id="ll-new-word-recording-indicator" class="ll-recording-indicator" style="display:none;">
                                            <span class="ll-recording-dot"></span>
                                            <span id="ll-new-word-recording-meter" class="ll-recording-meter" aria-hidden="true">
                                                <span class="ll-recording-meter-bar"></span>
                                                <span class="ll-recording-meter-bar"></span>
                                                <span class="ll-recording-meter-bar"></span>
                                                <span class="ll-recording-meter-bar"></span>
                                                <span class="ll-recording-meter-bar"></span>
                                                <span class="ll-recording-meter-bar"></span>
                                                <span class="ll-recording-meter-bar"></span>
                                                <span class="ll-recording-meter-bar"></span>
                                            </span>
                                            <span id="ll-new-word-recording-timer">0:00</span>
                                        </div>
                                    </div>
                                    <?php $render_keep_mic(); ?>
                                    <div id="ll-new-word-recording-type" class="ll-new-word-recording-type" style="display:none;" role="status" aria-live="polite">
                                        <span class="ll-new-word-recording-type-dot" aria-hidden="true"></span>
                                        <span id="ll-new-word-recording-type-label" class="ll-new-word-recording-type-label"></span>
                                    </div>
                                    <div id="ll-new-word-playback-controls" class="ll-new-word-playback-controls" style="display:none;">
                                        <audio id="ll-new-word-playback-audio" controls></audio>
                                        <div class="ll-new-word-playback-actions">
                                            <button id="ll-new-word-redo-btn" class="ll-btn ll-btn-secondary"
                                                    title="<?php esc_attr_e('Record again', 'll-tools-text-domain'); ?>"></button>
                                            <button type="button" class="ll-btn ll-btn-primary ll-new-word-submit-btn" id="ll-new-word-start" title="<?php esc_attr_e('Save and continue', 'll-tools-text-domain'); ?>" aria-label="<?php esc_attr_e('Save and continue', 'll-tools-text-domain'); ?>"></button>
                                        </div>
                                    </div>
                                </div>

                                <div id="ll-new-word-review-slot" class="ll-new-word-review-slot"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($recorder_view === 'category') : ?>
        <div class="ll-recording-main">
            <?php
            $flashcard_size = get_option('ll_flashcard_image_size', 'small');
            $size_class = 'flashcard-size-' . sanitize_html_class($flashcard_size);
            ?>

            <!-- Image on left -->
            <div class="ll-recording-image-container">
                <div class="flashcard-container <?php echo esc_attr($size_class); ?>">
                    <img id="ll-current-image" class="quiz-image" src="" alt="">
                </div>
                <p id="ll-image-title" class="ll-image-title" dir="auto"></p>
                <p id="ll-image-translation" class="ll-image-translation" dir="auto" hidden></p>
                <p id="ll-image-category" class="ll-image-category"></p>
            </div>

            <!-- Controls on right -->
            <div class="ll-recording-controls-column">
                <!-- Recording type moved here for better visibility and more space -->
                <div class="ll-recording-type-selector">
                    <label for="ll-recording-type"><?php esc_html_e('Recording Type', 'll-tools-text-domain'); ?>:</label>
                    <?php
                    $initial_recording_type = '';
                    if (!empty($images_needing_audio[0]['missing_types']) && is_array($images_needing_audio[0]['missing_types'])) {
                        $initial_recording_type = (string) $images_needing_audio[0]['missing_types'][0];
                    } elseif (!empty($dropdown_types[0]['slug'])) {
                        $initial_recording_type = (string) $dropdown_types[0]['slug'];
                    }
                    ?>
                    <select id="ll-recording-type">
                        <?php
                        if (!empty($dropdown_types) && !is_wp_error($dropdown_types)) {
                            foreach ($dropdown_types as $type) {
                                $selected = ($type['slug'] === $initial_recording_type) ? 'selected' : '';
                                printf(
                                    '<option value="%s" %s>%s</option>',
                                    esc_attr($type['slug']),
                                    $selected,
                                    esc_html($type['label'] ?? $type['name'])
                                );
                            }
                        }
                        ?>
                    </select>
                </div>

                <div id="ll-recording-prompt" class="ll-recording-prompt" hidden></div>

                <div class="ll-recording-buttons">
                    <button id="ll-record-btn" class="ll-btn ll-btn-record"
                            title="<?php esc_attr_e('Record', 'll-tools-text-domain'); ?>"></button>

                    <button id="ll-skip-btn" class="ll-btn ll-btn-skip"
                            title="<?php esc_attr_e('Skip', 'll-tools-text-domain'); ?>">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="white">
                            <path d="M6 18l8.5-6L6 6v12zM16 6v12h2V6h-2z"/>
                        </svg>
                    </button>

                    <button id="ll-hide-btn" class="ll-btn ll-btn-hide" title="<?php esc_attr_e('Hide this word', 'll-tools-text-domain'); ?>" aria-label="<?php esc_attr_e('Hide this word', 'll-tools-text-domain'); ?>">
                        <svg viewBox="0 0 64 64" width="20" height="20" fill="none" focusable="false" aria-hidden="true">
                            <path d="M6 32 C14 26, 22 22, 32 22 C42 22, 50 26, 58 32 C50 38, 42 42, 32 42 C22 42, 14 38, 6 32Z" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                            <circle cx="32" cy="32" r="7" fill="currentColor" />
                            <path d="M16 16 L48 48" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" />
                        </svg>
                    </button>
                </div>

                <div id="ll-recording-indicator" class="ll-recording-indicator" style="display:none;">
                    <span class="ll-recording-dot"></span>
                    <span id="ll-recording-meter" class="ll-recording-meter" aria-hidden="true">
                        <span class="ll-recording-meter-bar"></span>
                        <span class="ll-recording-meter-bar"></span>
                        <span class="ll-recording-meter-bar"></span>
                        <span class="ll-recording-meter-bar"></span>
                        <span class="ll-recording-meter-bar"></span>
                        <span class="ll-recording-meter-bar"></span>
                        <span class="ll-recording-meter-bar"></span>
                        <span class="ll-recording-meter-bar"></span>
                    </span>
                    <span id="ll-recording-timer">0:00</span>
                </div>

                <?php $render_keep_mic(); ?>
                <div id="ll-playback-controls" class="ll-playback-controls" style="display:none;">
                    <audio id="ll-playback-audio" controls></audio>
                    <div class="ll-playback-actions">
                        <button id="ll-redo-btn" class="ll-btn ll-btn-secondary"
                                title="<?php esc_attr_e('Record again', 'll-tools-text-domain'); ?>"></button>
                        <button id="ll-submit-btn" class="ll-btn ll-btn-primary"
                                title="<?php esc_attr_e('Save and continue', 'll-tools-text-domain'); ?>"></button>
                    </div>
                </div>

                <div id="ll-upload-status" class="ll-upload-status"></div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($auto_process_recordings): ?>
        <div class="ll-recording-review-overlay" id="ll-recording-review-overlay" hidden>
            <div class="ll-recording-review-overlay-backdrop"></div>
            <div class="ll-recording-review-shell" role="dialog" aria-modal="true" aria-labelledby="ll-recording-review-title" tabindex="-1">
                <div id="ll-recording-review-slot" class="ll-recording-review-slot">
                    <div id="ll-recording-review" class="ll-review-interface ll-recording-review" style="display:none;">
                        <h2 id="ll-recording-review-title"><?php _e('Review Processed Audio', 'll-tools-text-domain'); ?></h2>
                        <div id="ll-review-files-container"></div>
                        <div class="ll-review-actions">
                            <button type="button" id="ll-review-redo" class="ll-btn ll-btn-secondary" title="<?php esc_attr_e('Record again', 'll-tools-text-domain'); ?>" aria-label="<?php esc_attr_e('Record again', 'll-tools-text-domain'); ?>"></button>
                            <button type="button" id="ll-review-submit" class="ll-btn ll-btn-primary" title="<?php esc_attr_e('Save and continue', 'll-tools-text-domain'); ?>" aria-label="<?php esc_attr_e('Save and continue', 'll-tools-text-domain'); ?>"></button>
                        </div>
                        <?php $render_keep_mic(); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($recorder_view === 'category') : ?>
        <div class="ll-recording-complete" style="display:none;">
            <h2>✓</h2>
            <p><span class="ll-completed-count"></span> <?php _e('recordings completed', 'll-tools-text-domain'); ?></p>
        </div>
        <?php endif; ?>

        <div id="ll-upload-feedback" class="ll-upload-feedback" hidden role="status" aria-live="polite" aria-busy="false">
            <div class="ll-upload-feedback-row">
                <span id="ll-upload-feedback-label" class="ll-upload-feedback-label"></span>
                <span id="ll-upload-feedback-value" class="ll-upload-feedback-value" hidden></span>
            </div>
            <div id="ll-upload-progress-bar" class="ll-upload-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <span id="ll-upload-progress-fill" class="ll-upload-progress-fill"></span>
            </div>
        </div>
    </div>
    <?php if ($show_recorder_overview_back) : ?>
    </dialog>
    <?php endif; ?>
    <?php
    return ob_get_clean();
}
add_shortcode('audio_recording_interface', 'll_audio_recording_interface_shortcode');

/**
 * Build category dropdown options from recorder items.
 *
 * @param array<int, array<string, mixed>> $items
 * @return array<string, string>
 */
function ll_tools_get_recording_categories_from_items(array $items): array {
    $uncategorized_label = __('Uncategorized', 'll-tools-text-domain');
    $categories = [];
    $has_uncategorized = false;

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $slug = sanitize_title((string) ($item['category_slug'] ?? ''));
        if ($slug === '') {
            $slug = 'uncategorized';
        }

        $name = sanitize_text_field((string) ($item['category_name'] ?? ''));
        if ($name === '') {
            $name = ($slug === 'uncategorized') ? $uncategorized_label : $slug;
        }

        if ($slug === 'uncategorized') {
            $has_uncategorized = true;
        }

        if (!isset($categories[$slug])) {
            $categories[$slug] = $name;
        }
    }

    $uncat_label = isset($categories['uncategorized']) ? $categories['uncategorized'] : $uncategorized_label;
    unset($categories['uncategorized']);

    if (!empty($categories)) {
        asort($categories, SORT_FLAG_CASE | SORT_NATURAL);
    }

    if ($has_uncategorized) {
        $categories = array_merge(['uncategorized' => $uncat_label], $categories);
    }

    return $categories;
}

/**
 * Count recorder items per category slug.
 *
 * @param array<int, array<string, mixed>> $items
 * @return array<string, int>
 */
function ll_tools_get_recording_category_counts_from_items(array $items): array {
    $counts = [];

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $slug = sanitize_title((string) ($item['category_slug'] ?? ''));
        if ($slug === '') {
            $slug = 'uncategorized';
        }

        if (!isset($counts[$slug])) {
            $counts[$slug] = 0;
        }

        $counts[$slug]++;
    }

    return $counts;
}

/**
 * Check whether a translated recorder label template kept enough sprintf placeholders.
 */
function ll_tools_recorder_template_has_minimum_sprintf_placeholders(string $template, int $minimum): bool {
    if ($template === '' || $minimum < 1) {
        return $minimum < 1;
    }

    if (!preg_match_all('/(?<!%)%(?:\d+\$)?[-+0-9\'.]*[bcdeEfFgGosuxX]/', $template, $matches)) {
        return false;
    }

    return count($matches[0]) >= $minimum;
}

/**
 * Format a category dropdown label with the ready-to-record item count.
 */
function ll_tools_format_recording_category_dropdown_label(string $name, int $count): string {
    $template = (string) __('%1$s (%2$d)', 'll-tools-text-domain');
    if (!ll_tools_recorder_template_has_minimum_sprintf_placeholders($template, 2)) {
        $template = '%1$s (%2$d)';
    }

    return sprintf(
        /* translators: 1: word category name, 2: number of ready-to-record words */
        $template,
        $name,
        max(0, $count)
    );
}

/**
 * Build category dropdown labels from category names and ready-item counts.
 *
 * @param array<string, string> $categories
 * @param array<string, int>    $counts
 * @return array<string, string>
 */
function ll_tools_get_recording_category_dropdown_labels(array $categories, array $counts): array {
    $labels = [];

    foreach ($categories as $slug => $name) {
        $count = array_key_exists($slug, $counts) ? (int) $counts[$slug] : -1;
        $labels[$slug] = $count >= 0
            ? ll_tools_format_recording_category_dropdown_label((string) $name, $count)
            : (string) $name;
    }

    return $labels;
}

function ll_tools_get_recording_category_summary_for_wordsets(array $wordset_term_ids): array {
    global $wpdb;

    $wordset_term_ids = ll_tools_recorder_normalize_wordset_ids($wordset_term_ids);
    if (empty($wordset_term_ids)) {
        return [];
    }

    $fallback_terms_by_id = [];
    if (count($wordset_term_ids) === 1 && function_exists('ll_tools_wordset_page_get_owned_category_terms')) {
        foreach (ll_tools_wordset_page_get_owned_category_terms((int) $wordset_term_ids[0]) as $term) {
            if ($term instanceof WP_Term && !is_wp_error($term)) {
                $fallback_terms_by_id[(int) $term->term_id] = $term;
            }
        }
    }

    $terms_by_id = [];
    $wordset_placeholders = implode(',', array_fill(0, count($wordset_term_ids), '%d'));
    $term_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT category_taxonomy.term_id
         FROM {$wpdb->posts} words
         INNER JOIN {$wpdb->term_relationships} wordset_relationship
            ON wordset_relationship.object_id = words.ID
         INNER JOIN {$wpdb->term_taxonomy} wordset_taxonomy
            ON wordset_taxonomy.term_taxonomy_id = wordset_relationship.term_taxonomy_id
           AND wordset_taxonomy.taxonomy = 'wordset'
           AND wordset_taxonomy.term_id IN ({$wordset_placeholders})
         INNER JOIN {$wpdb->term_relationships} category_relationship
            ON category_relationship.object_id = words.ID
         INNER JOIN {$wpdb->term_taxonomy} category_taxonomy
            ON category_taxonomy.term_taxonomy_id = category_relationship.term_taxonomy_id
           AND category_taxonomy.taxonomy = 'word-category'
         WHERE words.post_type = 'words'
           AND words.post_status IN ('publish', 'draft')",
        $wordset_term_ids
    ));
    $prompt_card_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE')
        ? (string) LL_TOOLS_PROMPT_CARD_POST_TYPE
        : 'll_prompt_card';
    $prompt_card_term_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT category_taxonomy.term_id
         FROM {$wpdb->posts} prompt_cards
         INNER JOIN {$wpdb->term_relationships} wordset_relationship
            ON wordset_relationship.object_id = prompt_cards.ID
         INNER JOIN {$wpdb->term_taxonomy} wordset_taxonomy
            ON wordset_taxonomy.term_taxonomy_id = wordset_relationship.term_taxonomy_id
           AND wordset_taxonomy.taxonomy = 'wordset'
           AND wordset_taxonomy.term_id IN ({$wordset_placeholders})
         INNER JOIN {$wpdb->term_relationships} category_relationship
            ON category_relationship.object_id = prompt_cards.ID
         INNER JOIN {$wpdb->term_taxonomy} category_taxonomy
            ON category_taxonomy.term_taxonomy_id = category_relationship.term_taxonomy_id
           AND category_taxonomy.taxonomy = 'word-category'
         WHERE prompt_cards.post_type = %s
           AND prompt_cards.post_status = 'publish'",
        array_merge($wordset_term_ids, [$prompt_card_post_type])
    ));
    $term_ids = array_values(array_unique(array_filter(array_map('intval', array_merge(
        (array) $term_ids,
        (array) $prompt_card_term_ids
    )))));
    if (!empty($term_ids)) {
        $terms = get_terms([
            'taxonomy' => 'word-category',
            'hide_empty' => false,
            'include' => $term_ids,
        ]);
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if ($term instanceof WP_Term && !is_wp_error($term)) {
                    $terms_by_id[(int) $term->term_id] = $term;
                }
            }
        }
    }
    if (empty($terms_by_id)) {
        $terms_by_id = $fallback_terms_by_id;
    }

    $categories = [];
    foreach ($terms_by_id as $term) {
        $slug = sanitize_title((string) $term->slug);
        if ($slug === '') {
            continue;
        }
        $categories[$slug] = ll_tools_recorder_get_category_label($term, $wordset_term_ids);
    }
    if (!empty($categories)) {
        asort($categories, SORT_FLAG_CASE | SORT_NATURAL);
    }

    return $categories;
}

function ll_tools_get_recording_category_slug_for_word(int $word_id, array $wordset_term_ids): string {
    if ($word_id <= 0) {
        return '';
    }

    $terms = wp_get_post_terms($word_id, 'word-category');
    if (is_wp_error($terms) || empty($terms)) {
        return 'uncategorized';
    }
    foreach ((array) $terms as $term) {
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }
        if (function_exists('ll_tools_recorder_category_is_viewable_for_wordsets')) {
            if (!ll_tools_recorder_category_is_viewable_for_wordsets($term, $wordset_term_ids)) {
                continue;
            }
        }
        return sanitize_title((string) $term->slug);
    }

    return 'uncategorized';
}

/**
 * Filter recorder items to one category slug.
 *
 * @param array<int, array<string, mixed>> $items
 * @param string $category_slug
 * @return array<int, array<string, mixed>>
 */
function ll_tools_filter_recording_items_by_category(array $items, string $category_slug): array {
    $target = sanitize_title($category_slug);
    if ($target === '') {
        return $items;
    }

    $result = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $item_slug = sanitize_title((string) ($item['category_slug'] ?? ''));
        if ($item_slug === '') {
            $item_slug = 'uncategorized';
        }
        if ($item_slug === $target) {
            $result[] = $item;
        }
    }

    return $result;
}

function ll_tools_recorder_get_launch_request_value(string $key): string {
    if (!isset($_GET[$key]) || is_array($_GET[$key])) {
        return '';
    }

    return trim(sanitize_text_field(wp_unslash((string) $_GET[$key])));
}

function ll_tools_recorder_apply_launch_request_overrides(array $atts): array {
    $category = ll_tools_recorder_get_launch_request_value('ll_record_category');
    if ($category !== '') {
        $atts['category'] = sanitize_title($category);
    }

    $wordset = ll_tools_recorder_get_launch_request_value('ll_record_wordset');
    if ($wordset !== '') {
        $atts['wordset'] = $wordset;
    }

    $start_word = absint(ll_tools_recorder_get_launch_request_value('ll_record_word'));
    if ($start_word > 0) {
        $atts['start_word'] = (string) $start_word;
    }

    return $atts;
}

function ll_tools_get_recording_switchable_wordsets_for_user(int $user_id = 0): array {
    $user_id = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    if ($user_id <= 0) {
        return [];
    }

    $user = get_userdata($user_id);
    if (!($user instanceof WP_User) || !$user->exists()) {
        return [];
    }

    $term_args = [
        'taxonomy'   => 'wordset',
        'hide_empty' => false,
        'orderby'    => 'name',
        'order'      => 'ASC',
    ];

    if (!user_can($user, 'manage_options')) {
        if (!function_exists('ll_tools_get_user_managed_wordset_ids')) {
            return [];
        }

        $managed_ids = array_values(array_filter(array_map('intval', ll_tools_get_user_managed_wordset_ids($user_id)), static function (int $id): bool {
            return $id > 0;
        }));
        if (empty($managed_ids)) {
            return [];
        }

        if (function_exists('ll_tools_user_can_manage_wordset_content')) {
            $managed_ids = array_values(array_filter($managed_ids, static function (int $wordset_id) use ($user_id): bool {
                return ll_tools_user_can_manage_wordset_content($wordset_id, $user_id);
            }));
        }
        if (empty($managed_ids)) {
            return [];
        }

        $term_args['include'] = $managed_ids;
    }

    $wordsets = get_terms($term_args);
    if (is_wp_error($wordsets) || !is_array($wordsets)) {
        return [];
    }

    return array_values(array_filter($wordsets, static function ($wordset): bool {
        return $wordset instanceof WP_Term && !is_wp_error($wordset) && $wordset->taxonomy === 'wordset';
    }));
}

function ll_tools_get_recording_switchable_wordset_ids_for_user(int $user_id = 0): array {
    $ids = [];
    foreach (ll_tools_get_recording_switchable_wordsets_for_user($user_id) as $wordset) {
        $ids[] = (int) $wordset->term_id;
    }
    $ids = array_values(array_unique(array_filter($ids, static function (int $id): bool {
        return $id > 0;
    })));
    sort($ids, SORT_NUMERIC);
    return $ids;
}

function ll_tools_get_primary_recording_wordset_id_for_user(array $allowed_wordset_ids, int $user_id = 0): int {
    $allowed_wordset_ids = ll_tools_recorder_normalize_wordset_ids($allowed_wordset_ids);
    if (empty($allowed_wordset_ids)) {
        return 0;
    }

    $user_id = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    if ($user_id > 0) {
        $assigned_ids = ll_tools_get_assigned_recorder_wordset_ids_for_user($user_id);
        foreach ($assigned_ids as $assigned_id) {
            $assigned_id = (int) $assigned_id;
            if ($assigned_id > 0 && in_array($assigned_id, $allowed_wordset_ids, true)) {
                return $assigned_id;
            }
        }

        $primary_managed_id = (int) get_user_meta($user_id, 'll_primary_managed_wordset_id', true);
        if ($primary_managed_id > 0 && in_array($primary_managed_id, $allowed_wordset_ids, true)) {
            return $primary_managed_id;
        }
    }

    $default_id = function_exists('ll_get_default_wordset_term_id') ? (int) ll_get_default_wordset_term_id() : 0;
    if ($default_id > 0 && in_array($default_id, $allowed_wordset_ids, true)) {
        return $default_id;
    }

    return (int) $allowed_wordset_ids[0];
}

function ll_tools_select_recording_wordset_ids_for_user($wordset_ids, int $user_id = 0): array {
    $wordset_ids = ll_tools_recorder_normalize_wordset_ids((array) $wordset_ids);
    $switchable_ids = ll_tools_get_recording_switchable_wordset_ids_for_user($user_id);
    if (empty($switchable_ids)) {
        return $wordset_ids;
    }

    $selected_ids = array_values(array_intersect($wordset_ids, $switchable_ids));
    if (!empty($selected_ids)) {
        return [(int) $selected_ids[0]];
    }

    $fallback_id = ll_tools_get_primary_recording_wordset_id_for_user($switchable_ids, $user_id);
    return $fallback_id > 0 ? [$fallback_id] : [];
}

function ll_tools_get_recording_item_for_word_id(array $items, int $word_id): ?array {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return null;
    }

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        if ((int) ($item['word_id'] ?? 0) === $word_id) {
            return $item;
        }
    }

    return null;
}

function ll_tools_prioritize_recording_item_by_word_id(array $items, int $word_id): array {
    $word_id = (int) $word_id;
    if ($word_id <= 0 || empty($items)) {
        return $items;
    }

    foreach ($items as $index => $item) {
        if (!is_array($item) || (int) ($item['word_id'] ?? 0) !== $word_id) {
            continue;
        }
        if ((int) $index === 0) {
            return array_values($items);
        }

        unset($items[$index]);
        array_unshift($items, $item);
        return array_values($items);
    }

    return array_values($items);
}

function ll_tools_recorder_normalize_wordset_ids(array $wordset_ids): array {
    $normalized = array_values(array_unique(array_filter(array_map('intval', $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    sort($normalized, SORT_NUMERIC);

    return $normalized;
}

function ll_tools_recorder_get_single_wordset_id(array $wordset_ids): int {
    $normalized = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if (count($normalized) !== 1) {
        return 0;
    }

    return (int) $normalized[0];
}

function ll_tools_recorder_get_category_label(WP_Term $term, array $wordset_ids = [], ?bool &$complete = null): string {
    $complete = true;
    $wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if (function_exists('ll_tools_get_category_display_name')) {
        $display_complete = true;
        $display_name = (string) ll_tools_get_category_display_name($term, [
            'wordset_ids' => $wordset_ids,
        ], $display_complete);
        $complete = $complete && $display_complete;
        if ($display_name !== '') {
            return $display_name;
        }
    }

    return (string) $term->name;
}

function ll_tools_recorder_resolve_category_term_for_wordsets($category, array $wordset_ids = [], bool $create_missing = false, ?bool &$complete = null): ?WP_Term {
    global $wpdb;

    $complete = true;
    $wpdb->last_error = '';
    $term = function_exists('ll_tools_resolve_word_category_term')
        ? ll_tools_resolve_word_category_term($category)
        : get_term($category, 'word-category');
    if ($wpdb->last_error !== '') {
        $complete = false;
    }
    if (!($term instanceof WP_Term) || is_wp_error($term)) {
        if (is_wp_error($term)) {
            $complete = false;
        }
        return null;
    }

    $single_wordset_id = ll_tools_recorder_get_single_wordset_id($wordset_ids);
    if ($single_wordset_id <= 0 || !function_exists('ll_tools_get_effective_category_id_for_wordset')) {
        return $term;
    }

    $wpdb->last_error = '';
    $effective_term_id = (int) ll_tools_get_effective_category_id_for_wordset((int) $term->term_id, $single_wordset_id, $create_missing);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return null;
    }
    if ($effective_term_id <= 0 || $effective_term_id === (int) $term->term_id) {
        return $term;
    }

    $wpdb->last_error = '';
    $effective_term = get_term($effective_term_id, 'word-category');
    if ($wpdb->last_error !== '' || is_wp_error($effective_term)) {
        $complete = false;
        return null;
    }
    if (!($effective_term instanceof WP_Term) || is_wp_error($effective_term)) {
        return $term;
    }

    return $effective_term;
}

function ll_tools_recorder_remap_category_terms_for_wordsets(array $terms, array $wordset_ids = [], bool $create_missing = false, ?bool &$complete = null): array {
    $complete = true;
    $normalized_wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if (empty($normalized_wordset_ids)) {
        return array_values(array_filter($terms, static function ($term): bool {
            return $term instanceof WP_Term && !is_wp_error($term) && $term->taxonomy === 'word-category';
        }));
    }

    $resolved_terms = [];
    foreach ($terms as $term) {
        $term_complete = true;
        $resolved_term = ll_tools_recorder_resolve_category_term_for_wordsets($term, $normalized_wordset_ids, $create_missing, $term_complete);
        if (!$term_complete) {
            $complete = false;
        }
        if (!($resolved_term instanceof WP_Term) || is_wp_error($resolved_term)) {
            continue;
        }

        $resolved_terms[(int) $resolved_term->term_id] = $resolved_term;
    }

    return array_values($resolved_terms);
}

/**
 * Return the category IDs used by legacy, non-owner-scoped content in one wordset.
 *
 * This is the fallback for wordsets that predate category ownership metadata.
 * Keep it set-based: callers only need the distinct category identities, not
 * every matching word or word-image post ID.
 *
 * @return int[]
 */
function ll_tools_recorder_get_legacy_category_ids_for_wordset(int $wordset_id, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return [];
    }

    $statuses = ['publish', 'draft', 'pending', 'future', 'private'];
    $status_placeholders = implode(',', array_fill(0, count($statuses), '%s'));
    $selects = [
        "
        SELECT word_categories.term_id AS category_id
        FROM {$wpdb->posts} AS scoped_words
        INNER JOIN {$wpdb->term_relationships} AS wordset_relationships
            ON wordset_relationships.object_id = scoped_words.ID
        INNER JOIN {$wpdb->term_taxonomy} AS wordset_taxonomy
            ON wordset_taxonomy.term_taxonomy_id = wordset_relationships.term_taxonomy_id
            AND wordset_taxonomy.taxonomy = %s
            AND wordset_taxonomy.term_id = %d
        INNER JOIN {$wpdb->term_relationships} AS word_category_relationships
            ON word_category_relationships.object_id = scoped_words.ID
        INNER JOIN {$wpdb->term_taxonomy} AS word_categories
            ON word_categories.term_taxonomy_id = word_category_relationships.term_taxonomy_id
            AND word_categories.taxonomy = %s
        WHERE scoped_words.post_type = %s
            AND scoped_words.post_status IN ({$status_placeholders})
        ",
    ];
    $params = array_merge(
        ['wordset', $wordset_id, 'word-category', 'words'],
        $statuses
    );

    if (defined('LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY')) {
        $selects[] = "
            SELECT image_categories.term_id AS category_id
            FROM {$wpdb->posts} AS scoped_images
            INNER JOIN {$wpdb->postmeta} AS image_owner
                ON image_owner.post_id = scoped_images.ID
                AND image_owner.meta_key = %s
                AND image_owner.meta_value = %s
            INNER JOIN {$wpdb->term_relationships} AS image_category_relationships
                ON image_category_relationships.object_id = scoped_images.ID
            INNER JOIN {$wpdb->term_taxonomy} AS image_categories
                ON image_categories.term_taxonomy_id = image_category_relationships.term_taxonomy_id
                AND image_categories.taxonomy = %s
            WHERE scoped_images.post_type = %s
                AND scoped_images.post_status IN ({$status_placeholders})
        ";
        $params = array_merge(
            $params,
            [LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY, (string) $wordset_id, 'word-category', 'word_images'],
            $statuses
        );
    }

    $sql = "
        SELECT DISTINCT scoped_categories.category_id
        /* ll_tools_recorder_legacy_category_ids */
        FROM (
            " . implode("\nUNION\n", $selects) . "
        ) AS scoped_categories
        WHERE scoped_categories.category_id > 0
    ";
    $prepared = $wpdb->prepare($sql, $params);
    if (!is_string($prepared) || $prepared === '') {
        $complete = false;
        return [];
    }
    $wpdb->last_error = '';
    $category_ids = array_values(array_unique(array_filter(array_map(
        'intval',
        (array) $wpdb->get_col($prepared)
    ), static function (int $category_id): bool {
        return $category_id > 0;
    })));
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    sort($category_ids, SORT_NUMERIC);

    return $category_ids;
}

function ll_tools_recorder_get_category_terms_for_wordsets(array $wordset_ids, int $user_id = 0, ?bool &$complete = null, bool $sort_by_label = true): array {
    global $wpdb;

    $complete = true;
    $normalized_wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    $single_wordset_id = ll_tools_recorder_get_single_wordset_id($normalized_wordset_ids);
    $single_wordset_ids_pre_remapped = false;

    if ($single_wordset_id > 0) {
        $category_ids = [];

        if (defined('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY')) {
            $wpdb->last_error = '';
            $owned_ids = get_terms([
                'taxonomy'   => 'word-category',
                'hide_empty' => false,
                'fields'     => 'ids',
                'meta_query' => [
                    [
                        'key'   => LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY,
                        'value' => $single_wordset_id,
                    ],
                ],
            ]);
            if (is_wp_error($owned_ids) || $wpdb->last_error !== '') {
                $complete = false;
            } else {
                foreach ((array) $owned_ids as $category_id) {
                    $category_id = (int) $category_id;
                    if ($category_id > 0) {
                        $category_ids[$category_id] = true;
                    }
                }
            }
        }

        if (empty($category_ids)) {
            $legacy_complete = true;
            foreach (ll_tools_recorder_get_legacy_category_ids_for_wordset($single_wordset_id, $legacy_complete) as $category_id) {
                $category_ids[(int) $category_id] = true;
            }
            if (!$legacy_complete) {
                $complete = false;
            }
        }

        if (!empty($category_ids) && function_exists('ll_tools_wordset_isolation_get_category_id_map_for_wordset')) {
            $source_category_ids = array_map('intval', array_keys($category_ids));
            $wpdb->last_error = '';
            $effective_category_id_map = ll_tools_wordset_isolation_get_category_id_map_for_wordset(
                $single_wordset_id,
                $source_category_ids,
                false
            );
            $bulk_remap_complete = $wpdb->last_error === '';
            if (
                $bulk_remap_complete
                && function_exists('ll_tools_is_wordset_isolation_enabled')
                && ll_tools_is_wordset_isolation_enabled()
                && function_exists('ll_tools_get_category_wordset_owner_id')
                && function_exists('ll_tools_get_category_isolation_source_id')
            ) {
                $remap_validation_ids = array_values(array_unique(array_merge(
                    $source_category_ids,
                    array_map('intval', array_values($effective_category_id_map))
                )));
                $wpdb->last_error = '';
                update_meta_cache('term', $remap_validation_ids);
                $bulk_remap_complete = $wpdb->last_error === '';
                $privacy_source_ids = [];
                foreach ($remap_validation_ids as $validation_category_id) {
                    $owner_complete = true;
                    $origin_complete = true;
                    ll_tools_get_category_wordset_owner_id($validation_category_id, $owner_complete);
                    $privacy_source_ids[] = ll_tools_get_category_isolation_source_id($validation_category_id, $origin_complete);
                    if (!$owner_complete || !$origin_complete) {
                        $bulk_remap_complete = false;
                        break;
                    }
                }
                if ($bulk_remap_complete && $privacy_source_ids) {
                    $wpdb->last_error = '';
                    update_meta_cache('term', array_unique($privacy_source_ids));
                    $bulk_remap_complete = $wpdb->last_error === '';
                }
            }
            if ($bulk_remap_complete) {
                $effective_category_ids = [];
                foreach ($source_category_ids as $category_id) {
                    $effective_category_id = (int) ($effective_category_id_map[$category_id] ?? $category_id);
                    if ($effective_category_id > 0) {
                        $effective_category_ids[$effective_category_id] = true;
                    }
                }
                $category_ids = $effective_category_ids;
                $single_wordset_ids_pre_remapped = true;
            } else {
                $complete = false;
            }
        }

        // Retain the previous per-ID path as an error/compatibility fallback.
        if (
            !empty($category_ids)
            && !$single_wordset_ids_pre_remapped
            && function_exists('ll_tools_get_effective_category_id_for_wordset')
        ) {
            $effective_category_ids = [];
            foreach (array_keys($category_ids) as $category_id) {
                $wpdb->last_error = '';
                $effective_category_id = (int) ll_tools_get_effective_category_id_for_wordset((int) $category_id, $single_wordset_id, false);
                if ($wpdb->last_error !== '') {
                    $complete = false;
                    continue;
                }
                if ($effective_category_id <= 0) {
                    $effective_category_id = (int) $category_id;
                }
                if ($effective_category_id > 0) {
                    $effective_category_ids[$effective_category_id] = true;
                }
            }
            $category_ids = $effective_category_ids;
        }

        if (!empty($category_ids)) {
            $wpdb->last_error = '';
            $terms = get_terms([
                'taxonomy'   => 'word-category',
                'hide_empty' => false,
                'include'    => array_map('intval', array_keys($category_ids)),
            ]);
        } else {
            $terms = [];
        }
    } else {
        $wpdb->last_error = '';
        $terms = get_terms([
            'taxonomy'   => 'word-category',
            'hide_empty' => false,
        ]);
    }

    if (is_wp_error($terms) || $wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    if (empty($terms)) {
        return [];
    }

    if (!$single_wordset_ids_pre_remapped) {
        $remap_complete = true;
        $terms = ll_tools_recorder_remap_category_terms_for_wordsets((array) $terms, $normalized_wordset_ids, false, $remap_complete);
        if (!$remap_complete) {
            $complete = false;
        }
    }
    if (empty($terms)) {
        return [];
    }

    if (function_exists('ll_tools_filter_category_terms_for_user')) {
        $filter_complete = true;
        $terms = ll_tools_filter_category_terms_for_user($terms, $user_id, $filter_complete);
        if (!$filter_complete) {
            $complete = false;
            return [];
        }
    }
    if (empty($terms)) {
        return [];
    }

    if (!$sort_by_label) {
        return $terms;
    }
    if (function_exists('ll_tools_get_category_cache_versions')) {
        $wpdb->last_error = '';
        ll_tools_get_category_cache_versions(array_map('intval', wp_list_pluck($terms, 'term_id')));
        if ($wpdb->last_error !== '') {
            $complete = false;
        }
    }

    usort($terms, static function (WP_Term $left, WP_Term $right) use ($normalized_wordset_ids): int {
        $left_label = ll_tools_recorder_get_category_label($left, $normalized_wordset_ids);
        $right_label = ll_tools_recorder_get_category_label($right, $normalized_wordset_ids);

        if (function_exists('ll_tools_locale_compare_strings')) {
            $name_cmp = ll_tools_locale_compare_strings($left_label, $right_label);
        } else {
            $name_cmp = strnatcasecmp($left_label, $right_label);
        }
        if ($name_cmp !== 0) {
            return $name_cmp;
        }

        return ((int) $left->term_id) <=> ((int) $right->term_id);
    });

    return $terms;
}

function ll_tools_recorder_get_category_id_map_for_wordsets(array $wordset_ids, int $user_id = 0, ?bool &$complete = null): array {
    $complete = true;
    $normalized_wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if (empty($normalized_wordset_ids)) {
        return [];
    }

    $last_changed = '';
    if (function_exists('wp_cache_get_last_changed')) {
        $last_changed = wp_cache_get_last_changed('terms') . '|' . wp_cache_get_last_changed('posts');
    }
    $category_eligibility_epoch = function_exists('ll_tools_get_category_cache_epoch')
        ? (string) ll_tools_get_category_cache_epoch()
        : (function_exists('ll_tools_wordset_page_get_recorder_queue_structure_epoch')
            ? ll_tools_wordset_page_get_recorder_queue_structure_epoch()
            : '1');
    $category_access_signature = function_exists('ll_tools_wordset_page_get_recorder_category_access_signature')
        ? ll_tools_wordset_page_get_recorder_category_access_signature(max(0, (int) $user_id))
        : 'scoped';

    static $cache = [];
    $cache_key = implode(',', $normalized_wordset_ids)
        . '|' . max(0, (int) $user_id)
        . '|' . $category_access_signature
        . '|' . $category_eligibility_epoch
        . '|' . $last_changed;
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    $terms_complete = true;
    $terms = ll_tools_recorder_get_category_terms_for_wordsets($normalized_wordset_ids, $user_id, $terms_complete, false);
    if (!$terms_complete) {
        $complete = false;
    }
    $map = [];
    foreach ($terms as $term) {
        if ($term instanceof WP_Term && !is_wp_error($term) && $term->taxonomy === 'word-category') {
            $map[(int) $term->term_id] = true;
        }
    }

    if ($complete) {
        $cache[$cache_key] = $map;
    }
    return $map;
}

function ll_tools_recorder_category_term_is_in_wordset_scope(WP_Term $term, array $wordset_ids, int $user_id = 0, ?bool &$complete = null): bool {
    $complete = true;
    $normalized_wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if (empty($normalized_wordset_ids)) {
        return true;
    }
    if ($term->taxonomy !== 'word-category') {
        return false;
    }

    $allowed_category_ids = ll_tools_recorder_get_category_id_map_for_wordsets($normalized_wordset_ids, $user_id, $complete);
    return isset($allowed_category_ids[(int) $term->term_id]);
}

function ll_tools_recorder_word_image_is_owned_by_wordsets(int $image_id, array $wordset_ids): bool {
    $image_id = (int) $image_id;
    $normalized_wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if ($image_id <= 0 || empty($normalized_wordset_ids) || !function_exists('ll_tools_get_word_image_wordset_owner_id')) {
        return false;
    }

    $owner_wordset_id = (int) ll_tools_get_word_image_wordset_owner_id($image_id);
    return $owner_wordset_id > 0 && in_array($owner_wordset_id, $normalized_wordset_ids, true);
}

function ll_tools_recorder_word_image_is_allowed_for_wordset_queue(int $image_id, int $resolved_word_id, array $wordset_ids): bool {
    $normalized_wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if (empty($normalized_wordset_ids)) {
        return true;
    }
    if ($resolved_word_id > 0) {
        return true;
    }

    return ll_tools_recorder_word_image_is_owned_by_wordsets($image_id, $normalized_wordset_ids);
}

function ll_tools_recorder_get_word_ids_for_wordset_scope(array $wordset_ids, string $category_slug = '', int $category_term_id = 0, array $candidate_word_ids = [], ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $normalized_wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if (empty($normalized_wordset_ids)) {
        return [];
    }
    $candidate_word_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));

    $tax_query = [
        [
            'taxonomy' => 'wordset',
            'field'    => 'term_id',
            'terms'    => $normalized_wordset_ids,
        ],
    ];

    $category_slug = sanitize_title($category_slug);
    if ($category_slug !== '' && $category_slug !== 'uncategorized') {
        $tax_query[] = [
            'taxonomy' => 'word-category',
            'field'    => $category_term_id > 0 ? 'term_id' : 'slug',
            'terms'    => $category_term_id > 0 ? [$category_term_id] : [$category_slug],
        ];
        $tax_query['relation'] = 'AND';
    }

    $query_args = [
        'post_type'      => 'words',
        'post_status'    => ['publish', 'draft', 'pending', 'future', 'private'],
        'posts_per_page' => !empty($candidate_word_ids) ? count($candidate_word_ids) : -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'cache_results'  => false,
        'tax_query'      => $tax_query,
    ];
    if (!empty($candidate_word_ids)) {
        $query_args['post__in'] = $candidate_word_ids;
        $query_args['orderby'] = 'post__in';
    }

    $wpdb->last_error = '';
    $word_ids = get_posts($query_args);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }

    return array_values(array_unique(array_filter(array_map('intval', (array) $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
}

function ll_tools_recorder_get_referenced_word_image_ids_for_wordset_scope(
    array $wordset_ids,
    string $category_slug = '',
    int $category_term_id = 0,
    array $candidate_word_ids = [],
    array &$word_id_by_image = [],
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $word_id_by_image = [];
    $word_scope_complete = true;
    $word_ids = ll_tools_recorder_get_word_ids_for_wordset_scope($wordset_ids, $category_slug, $category_term_id, $candidate_word_ids, $word_scope_complete);
    if (!$word_scope_complete) {
        $complete = false;
        return [];
    }
    if (empty($word_ids)) {
        return [];
    }

    if (function_exists('_prime_post_caches')) {
        // The ID-only scope query does not hydrate posts, metadata, or terms.
        // Canonical image resolution needs all three and otherwise repeats
        // those lookups once for every preview word.
        $wpdb->last_error = '';
        _prime_post_caches($word_ids, true, true);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
    } else {
        $wpdb->last_error = '';
        update_postmeta_cache($word_ids);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
    }

    $stored_image_ids = [];
    foreach ($word_ids as $word_id) {
        $wpdb->last_error = '';
        $stored_image_id = (int) get_post_meta((int) $word_id, '_ll_autopicked_image_id', true);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if ($stored_image_id > 0) {
            $stored_image_ids[$stored_image_id] = true;
        }
    }
    if (!empty($stored_image_ids) && function_exists('_prime_post_caches')) {
        // Isolation-aware canonical resolution reads the linked image post and
        // its owner/source metadata. Prime the bounded candidate set together.
        $wpdb->last_error = '';
        _prime_post_caches(array_map('intval', array_keys($stored_image_ids)), false, true);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
    }

    $image_ids = [];
    $attachment_ids = [];
    $resolved_image_id_by_word = [];
    foreach ($word_ids as $word_id) {
        $wpdb->last_error = '';
        $image_id = function_exists('ll_tools_get_canonical_word_image_post_id_for_word')
            ? (int) ll_tools_get_canonical_word_image_post_id_for_word((int) $word_id, true)
            : (int) get_post_meta((int) $word_id, '_ll_autopicked_image_id', true);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }

        if ($image_id > 0) {
            $resolved_image_id_by_word[(int) $word_id] = $image_id;
        }
    }
    if (!empty($resolved_image_id_by_word) && function_exists('_prime_post_caches')) {
        $wpdb->last_error = '';
        _prime_post_caches(
            array_values(array_unique(array_map('intval', array_values($resolved_image_id_by_word)))),
            false,
            true
        );
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
    }

    foreach ($word_ids as $word_id) {
        $word_id = (int) $word_id;
        $image_id = (int) ($resolved_image_id_by_word[$word_id] ?? 0);

        if ($image_id > 0) {
            $wpdb->last_error = '';
            $image_post = get_post($image_id);
            if ($wpdb->last_error !== '') {
                $complete = false;
                return [];
            }
            if ($image_post instanceof WP_Post && $image_post->post_type === 'word_images' && $image_post->post_status === 'publish') {
                $image_ids[$image_id] = true;
                // Match the existing reverse resolver's deterministic choice
                // when multiple candidate words point at one image.
                $word_id_by_image[$image_id] = max($word_id, (int) ($word_id_by_image[$image_id] ?? 0));
                continue;
            }
        }

        $wpdb->last_error = '';
        $attachment_id = (int) get_post_thumbnail_id((int) $word_id);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if ($attachment_id > 0) {
            $attachment_ids[$attachment_id] = true;
        }
    }

    if (!empty($attachment_ids)) {
        $wpdb->last_error = '';
        $matched_image_ids = get_posts([
            'post_type'      => 'word_images',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'cache_results'  => false,
            'meta_query'     => [[
                'key'     => '_thumbnail_id',
                'value'   => array_map('intval', array_keys($attachment_ids)),
                'compare' => 'IN',
            ]],
        ]);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }

        foreach ((array) $matched_image_ids as $image_id) {
            $image_id = (int) $image_id;
            if ($image_id > 0) {
                $image_ids[$image_id] = true;
            }
        }
    }

    $image_ids = array_values(array_map('intval', array_keys($image_ids)));
    sort($image_ids, SORT_NUMERIC);
    if (!empty($image_ids) && function_exists('_prime_post_caches')) {
        $wpdb->last_error = '';
        _prime_post_caches($image_ids, false, true);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
    }
    return $image_ids;
}

/**
 * Resolve a bounded set of word-image posts to words in the requested wordsets.
 *
 * Candidate-scoped recorder requests must not use the legacy reverse lookup in
 * ll_get_word_for_image_in_wordset(), because that helper intentionally builds
 * a reusable map by hydrating every image-backed word in the wordset. Query the
 * explicit image-post and attachment identifiers instead, returning at most one
 * word for each identifier in the candidate batch.
 *
 * @param int[] $image_post_ids
 * @param int[] $wordset_ids
 * @param bool $include_non_published_images Keep stale hidden-history identities attributable.
 * @return array<int, int> Map of word_images post ID to words post ID.
 */
function ll_tools_recorder_get_candidate_image_word_map(array $image_post_ids, array $wordset_ids, bool $include_non_published_images = false, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;

    $image_post_ids = array_values(array_unique(array_filter(array_map('intval', $image_post_ids), static function (int $image_id): bool {
        return $image_id > 0;
    })));
    $wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if (empty($image_post_ids)) {
        return [];
    }

    $wpdb->last_error = '';
    if (function_exists('_prime_post_caches')) {
        _prime_post_caches($image_post_ids, false, true);
    } else {
        update_postmeta_cache($image_post_ids);
    }
    if ($wpdb->last_error !== '') {
        $complete = false;
    }

    $valid_image_ids = [];
    $attachment_id_by_image = [];
    $origin_id_by_image = [];
    $isolation_enabled = function_exists('ll_tools_is_wordset_isolation_enabled')
        && ll_tools_is_wordset_isolation_enabled();
    $isolation_source_meta_key = defined('LL_TOOLS_WORD_IMAGE_ISOLATION_SOURCE_META_KEY')
        ? (string) LL_TOOLS_WORD_IMAGE_ISOLATION_SOURCE_META_KEY
        : 'll_word_image_isolation_source_id';
    foreach ($image_post_ids as $image_id) {
        $image_post = get_post($image_id);
        if (
            !($image_post instanceof WP_Post)
            || $image_post->post_type !== 'word_images'
            || (!$include_non_published_images && $image_post->post_status !== 'publish')
        ) {
            continue;
        }

        $valid_image_ids[] = $image_id;
        $stored_origin_id = $isolation_enabled
            ? (int) get_post_meta($image_id, $isolation_source_meta_key, true)
            : 0;
        $origin_id_by_image[$image_id] = $stored_origin_id > 0 ? $stored_origin_id : $image_id;
        $attachment_id = (int) get_post_thumbnail_id($image_id);
        if ($attachment_id > 0) {
            $attachment_id_by_image[$image_id] = $attachment_id;
        }
    }
    if (empty($valid_image_ids)) {
        return [];
    }

    $get_word_by_meta_value = static function (
        string $meta_key,
        array $lookup_values,
        bool $exclude_words_with_valid_linked_images = false
    ) use ($wpdb, $wordset_ids, &$complete): array {
        $lookup_values = array_values(array_unique(array_filter(array_map('intval', $lookup_values), static function (int $lookup_value): bool {
            return $lookup_value > 0;
        })));
        if (empty($lookup_values)) {
            return [];
        }

        $lookup_placeholders = implode(',', array_fill(0, count($lookup_values), '%s'));
        $scope_sql = '';
        $linked_image_exclusion_sql = $exclude_words_with_valid_linked_images
            ? "
                AND NOT EXISTS (
                    SELECT 1
                    FROM {$wpdb->postmeta} linked_image_meta
                    INNER JOIN {$wpdb->posts} linked_image_post
                        ON linked_image_post.ID = CAST(linked_image_meta.meta_value AS UNSIGNED)
                       AND linked_image_post.post_type = 'word_images'
                    INNER JOIN {$wpdb->postmeta} linked_image_thumbnail
                        ON linked_image_thumbnail.post_id = linked_image_post.ID
                       AND linked_image_thumbnail.meta_key = '_thumbnail_id'
                       AND CAST(linked_image_thumbnail.meta_value AS UNSIGNED) > 0
                    WHERE linked_image_meta.post_id = candidate_word.ID
                      AND linked_image_meta.meta_key = '_ll_autopicked_image_id'
                      AND CAST(linked_image_meta.meta_value AS UNSIGNED) > 0
                )"
            : '';
        $prepare_values = array_merge([$meta_key], array_map('strval', $lookup_values));
        if (!empty($wordset_ids)) {
            $wordset_placeholders = implode(',', array_fill(0, count($wordset_ids), '%d'));
            $scope_sql = "
                AND EXISTS (
                    SELECT 1
                    FROM {$wpdb->term_relationships} wordset_relationship
                    INNER JOIN {$wpdb->term_taxonomy} wordset_taxonomy
                        ON wordset_taxonomy.term_taxonomy_id = wordset_relationship.term_taxonomy_id
                       AND wordset_taxonomy.taxonomy = 'wordset'
                       AND wordset_taxonomy.term_id IN ({$wordset_placeholders})
                    WHERE wordset_relationship.object_id = candidate_word.ID
                )";
            $prepare_values = array_merge($prepare_values, $wordset_ids);
        }
        $prepare_values[] = count($lookup_values);

        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT CAST(candidate_meta.meta_value AS UNSIGNED) AS lookup_id,
                    MAX(candidate_word.ID) AS word_id
             FROM {$wpdb->postmeta} candidate_meta
             INNER JOIN {$wpdb->posts} candidate_word
                ON candidate_word.ID = candidate_meta.post_id
             WHERE candidate_meta.meta_key = %s
               AND candidate_meta.meta_value IN ({$lookup_placeholders})
               AND candidate_word.post_type = 'words'
               AND candidate_word.post_status IN ('publish', 'draft', 'pending')
               {$linked_image_exclusion_sql}
               {$scope_sql}
             GROUP BY CAST(candidate_meta.meta_value AS UNSIGNED)
             LIMIT %d",
            $prepare_values
        ), ARRAY_A);

        if ($wpdb->last_error !== '' || !is_array($rows)) {
            $complete = false;
            return [];
        }

        $word_by_lookup = [];
        foreach ((array) $rows as $row) {
            $lookup_id = (int) ($row['lookup_id'] ?? 0);
            $word_id = (int) ($row['word_id'] ?? 0);
            if ($lookup_id > 0 && $word_id > 0) {
                $word_by_lookup[$lookup_id] = $word_id;
            }
        }

        return $word_by_lookup;
    };

    $get_word_by_linked_attachment = static function (array $attachment_ids) use ($wpdb, $wordset_ids, &$complete): array {
        $attachment_ids = array_values(array_unique(array_filter(array_map('intval', $attachment_ids), static function (int $attachment_id): bool {
            return $attachment_id > 0;
        })));
        if (empty($attachment_ids)) {
            return [];
        }

        $attachment_placeholders = implode(',', array_fill(0, count($attachment_ids), '%s'));
        $scope_sql = '';
        $prepare_values = array_map('strval', $attachment_ids);
        if (!empty($wordset_ids)) {
            $wordset_placeholders = implode(',', array_fill(0, count($wordset_ids), '%d'));
            $scope_sql = "
                AND EXISTS (
                    SELECT 1
                    FROM {$wpdb->term_relationships} wordset_relationship
                    INNER JOIN {$wpdb->term_taxonomy} wordset_taxonomy
                        ON wordset_taxonomy.term_taxonomy_id = wordset_relationship.term_taxonomy_id
                       AND wordset_taxonomy.taxonomy = 'wordset'
                       AND wordset_taxonomy.term_id IN ({$wordset_placeholders})
                    WHERE wordset_relationship.object_id = candidate_word.ID
                )";
            $prepare_values = array_merge($prepare_values, $wordset_ids);
        }
        $prepare_values[] = count($attachment_ids);

        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT CAST(linked_thumbnail.meta_value AS UNSIGNED) AS lookup_id,
                    MAX(candidate_word.ID) AS word_id
             FROM {$wpdb->postmeta} linked_image_meta
             INNER JOIN {$wpdb->posts} candidate_word
                ON candidate_word.ID = linked_image_meta.post_id
             INNER JOIN {$wpdb->posts} linked_image
                ON linked_image.ID = CAST(linked_image_meta.meta_value AS UNSIGNED)
               AND linked_image.post_type = 'word_images'
             INNER JOIN {$wpdb->postmeta} linked_thumbnail
                ON linked_thumbnail.post_id = linked_image.ID
               AND linked_thumbnail.meta_key = '_thumbnail_id'
               AND linked_thumbnail.meta_value IN ({$attachment_placeholders})
             WHERE linked_image_meta.meta_key = '_ll_autopicked_image_id'
               AND candidate_word.post_type = 'words'
               AND candidate_word.post_status IN ('publish', 'draft', 'pending')
               {$scope_sql}
             GROUP BY CAST(linked_thumbnail.meta_value AS UNSIGNED)
             LIMIT %d",
            $prepare_values
        ), ARRAY_A);

        if ($wpdb->last_error !== '' || !is_array($rows)) {
            $complete = false;
            return [];
        }

        $word_by_attachment = [];
        foreach ((array) $rows as $row) {
            $attachment_id = (int) ($row['lookup_id'] ?? 0);
            $word_id = (int) ($row['word_id'] ?? 0);
            if ($attachment_id > 0 && $word_id > 0) {
                $word_by_attachment[$attachment_id] = $word_id;
            }
        }

        return $word_by_attachment;
    };

    $linked_image_lookup_ids = array_values(array_unique(array_merge(
        array_map('intval', $valid_image_ids),
        array_map('intval', array_values($origin_id_by_image))
    )));
    $word_by_linked_image = $get_word_by_meta_value('_ll_autopicked_image_id', $linked_image_lookup_ids);

    // A direct image/origin link always wins. Only unresolved images need the
    // more expensive attachment reverse joins; on an explicitly linked queue
    // neither fallback query is necessary. Keep the lookup scoped to candidate
    // identifiers rather than hydrating a wordset-wide reverse map.
    $unresolved_attachment_ids = [];
    foreach ($attachment_id_by_image as $image_id => $attachment_id) {
        $origin_id = (int) ($origin_id_by_image[$image_id] ?? $image_id);
        if ((int) ($word_by_linked_image[$image_id] ?? $word_by_linked_image[$origin_id] ?? 0) <= 0) {
            $unresolved_attachment_ids[$attachment_id] = $attachment_id;
        }
    }
    $word_by_linked_attachment = $get_word_by_linked_attachment(array_values($unresolved_attachment_ids));

    // The legacy resolver is attachment-based. Once one candidate image (or
    // its isolation origin) has a directly linked word, every candidate that
    // shares that attachment must resolve to the same word as well.
    $word_by_candidate_attachment = $word_by_linked_attachment;
    foreach ($attachment_id_by_image as $image_id => $attachment_id) {
        $origin_id = (int) ($origin_id_by_image[$image_id] ?? $image_id);
        $direct_word_id = (int) (
            $word_by_linked_image[$image_id]
            ?? $word_by_linked_image[$origin_id]
            ?? 0
        );
        if ($direct_word_id > 0 && !isset($word_by_candidate_attachment[$attachment_id])) {
            $word_by_candidate_attachment[$attachment_id] = $direct_word_id;
        }
    }

    // An attachment-linked match outranks a plain word thumbnail. Query the
    // latter only for identifiers not resolved by either stronger source.
    $fallback_attachment_ids = array_diff_key($unresolved_attachment_ids, $word_by_candidate_attachment);
    $word_by_attachment = $get_word_by_meta_value('_thumbnail_id', array_values($fallback_attachment_ids), true);

    $word_by_image = [];
    foreach ($valid_image_ids as $image_id) {
        $attachment_id = (int) ($attachment_id_by_image[$image_id] ?? 0);
        $origin_id = (int) ($origin_id_by_image[$image_id] ?? $image_id);
        $direct_word_id = (int) (
            $word_by_linked_image[$image_id]
            ?? $word_by_linked_image[$origin_id]
            ?? ($attachment_id > 0 ? ($word_by_candidate_attachment[$attachment_id] ?? 0) : 0)
            ?? 0
        );
        if ($direct_word_id > 0) {
            $word_by_image[$image_id] = $direct_word_id;
            continue;
        }

        $fallback_word_id = $attachment_id > 0 ? (int) ($word_by_attachment[$attachment_id] ?? 0) : 0;
        if ($fallback_word_id <= 0) {
            continue;
        }

        $word_by_image[$image_id] = $fallback_word_id;
    }

    return $word_by_image;
}

function ll_tools_recorder_resolve_accessible_category_context(int $word_id = 0, int $image_id = 0, int $user_id = 0, array $wordset_ids = [], ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $user_id = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    $uncategorized_label = __('Uncategorized', 'll-tools-text-domain');
    $normalized_wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);

    if ($word_id > 0) {
        $word_scope_complete = true;
        $word_in_scope = ll_tools_recorder_word_is_in_wordset_scope($word_id, $normalized_wordset_ids, $word_scope_complete);
        if (!$word_scope_complete) {
            $complete = false;
            return [];
        }
        if (!$word_in_scope) {
            return [];
        }
    }

    $term_sets = [];
    if ($word_id > 0) {
        $wpdb->last_error = '';
        $word_terms = wp_get_post_terms($word_id, 'word-category', [
            'orderby' => 'name',
            'order' => 'ASC',
        ]);
        if (is_wp_error($word_terms) || $wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if (!is_wp_error($word_terms) && !empty($word_terms)) {
            $term_sets[] = (array) $word_terms;
        }
    }
    if ($image_id > 0) {
        $wpdb->last_error = '';
        $image_terms = wp_get_post_terms($image_id, 'word-category', [
            'orderby' => 'name',
            'order' => 'ASC',
        ]);
        if (is_wp_error($image_terms) || $wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if (!is_wp_error($image_terms) && !empty($image_terms)) {
            $term_sets[] = (array) $image_terms;
        }
    }

    $had_terms = false;
    foreach ($term_sets as $terms) {
        if (empty($terms)) {
            continue;
        }
        $had_terms = true;

        $remap_complete = true;
        $terms = ll_tools_recorder_remap_category_terms_for_wordsets((array) $terms, $normalized_wordset_ids, false, $remap_complete);
        if (!$remap_complete) {
            $complete = false;
        }
        if (empty($terms)) {
            continue;
        }

        $wpdb->last_error = '';
        $filter_complete = true;
        $viewable_terms = function_exists('ll_tools_filter_category_terms_for_user')
            ? ll_tools_filter_category_terms_for_user($terms, $user_id, $filter_complete)
            : $terms;
        if (!$filter_complete || $wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if (empty($viewable_terms)) {
            continue;
        }

        if (!empty($normalized_wordset_ids)) {
            $scoped_viewable_terms = [];
            foreach ($viewable_terms as $viewable_term) {
                if (!($viewable_term instanceof WP_Term) || is_wp_error($viewable_term)) {
                    continue;
                }
                $scope_complete = true;
                if (ll_tools_recorder_category_term_is_in_wordset_scope($viewable_term, $normalized_wordset_ids, $user_id, $scope_complete)) {
                    $scoped_viewable_terms[] = $viewable_term;
                }
                if (!$scope_complete) {
                    $complete = false;
                }
            }
            $viewable_terms = $scoped_viewable_terms;
            if (empty($viewable_terms)) {
                continue;
            }
        }

        usort($viewable_terms, static function (WP_Term $left, WP_Term $right) use ($normalized_wordset_ids): int {
            $left_label = ll_tools_recorder_get_category_label($left, $normalized_wordset_ids);
            $right_label = ll_tools_recorder_get_category_label($right, $normalized_wordset_ids);

            if (function_exists('ll_tools_locale_compare_strings')) {
                $name_cmp = ll_tools_locale_compare_strings($left_label, $right_label);
            } else {
                $name_cmp = strnatcasecmp($left_label, $right_label);
            }
            if ($name_cmp !== 0) {
                return $name_cmp;
            }

            return ((int) $left->term_id) <=> ((int) $right->term_id);
        });

        $term = $viewable_terms[0];
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        return [
            'term_id' => (int) $term->term_id,
            'slug' => (string) $term->slug,
            'name' => ll_tools_recorder_get_category_label($term, $normalized_wordset_ids),
            'term' => $term,
            'is_uncategorized' => false,
        ];
    }

    if ($had_terms) {
        $wpdb->last_error = '';
        $image_is_owned = ll_tools_recorder_word_image_is_owned_by_wordsets($image_id, $normalized_wordset_ids);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if ($word_id > 0 || $image_is_owned) {
            return [
                'term_id' => 0,
                'slug' => 'uncategorized',
                'name' => $uncategorized_label,
                'term' => null,
                'is_uncategorized' => true,
            ];
        }

        return [];
    }

    return [
        'term_id' => 0,
        'slug' => 'uncategorized',
        'name' => $uncategorized_label,
        'term' => null,
        'is_uncategorized' => true,
    ];
}

function ll_tools_recorder_get_category_queue_page_size(): int {
    $default = function_exists('ll_tools_wordset_page_get_recorder_queue_page_size')
        ? (int) ll_tools_wordset_page_get_recorder_queue_page_size()
        : 40;
    $size = (int) apply_filters('ll_tools_recorder_category_switch_page_size', $default);

    return max(1, min(100, $size));
}

function ll_tools_recorder_queue_cursor_base64url_encode(string $value): string {
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function ll_tools_recorder_queue_cursor_base64url_decode(string $value): string {
    if ($value === '' || preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1) {
        return '';
    }

    $encoded_value = $value;
    $padding = strlen($value) % 4;
    if ($padding > 0) {
        $value .= str_repeat('=', 4 - $padding);
    }
    $decoded = base64_decode(strtr($value, '-_', '+/'), true);
    if (!is_string($decoded) || ll_tools_recorder_queue_cursor_base64url_encode($decoded) !== $encoded_value) {
        // Unpadded base64 can otherwise accept alternate final characters
        // whose unused bits decode to the same signed bytes. Require the one
        // canonical representation so any token-string mutation is rejected.
        return '';
    }

    return $decoded;
}

/**
 * Normalize the request scope that an opaque recorder queue cursor may resume.
 *
 * Queue epochs make a cursor fail closed after relevant content changes rather
 * than allowing its raw offsets to skip newly-added work.
 *
 * @return array<string,mixed>
 */
function ll_tools_recorder_queue_cursor_context(
    string $category_slug,
    array $wordset_term_ids,
    string $include_types_csv,
    string $exclude_types_csv,
    int $page,
    int $per_page,
    int $recorder_user_id,
    int $viewer_user_id = 0
): array {
    $wordset_term_ids = ll_tools_recorder_normalize_wordset_ids($wordset_term_ids);
    sort($wordset_term_ids, SORT_NUMERIC);
    $viewer_user_id = $viewer_user_id > 0 ? $viewer_user_id : (int) get_current_user_id();

    $context = [
        'schema' => 1,
        'viewer_user_id' => max(0, $viewer_user_id),
        'recorder_user_id' => max(0, $recorder_user_id),
        'wordset_term_ids' => $wordset_term_ids,
        'category_slug' => sanitize_title($category_slug),
        'include_types' => trim($include_types_csv),
        'exclude_types' => trim($exclude_types_csv),
        'page' => max(1, $page),
        'per_page' => max(1, min(100, $per_page)),
        'structure_epoch' => function_exists('ll_tools_wordset_page_get_recorder_queue_structure_epoch')
            ? ll_tools_wordset_page_get_recorder_queue_structure_epoch()
            : '1',
        'recording_type_epoch' => function_exists('ll_tools_wordset_page_get_recorder_queue_recording_type_epoch')
            ? ll_tools_wordset_page_get_recorder_queue_recording_type_epoch()
            : '1',
    ];

    if (
        !empty($wordset_term_ids)
        && function_exists('ll_tools_is_wordset_isolation_enabled')
        && ll_tools_is_wordset_isolation_enabled()
    ) {
        // The legacy missing-audio option is site-wide and cannot prove a
        // collision-free wordset identity. Fence pre-6.6.76 isolated cursors
        // so their retained legacy rows rebase instead of surviving after the
        // source is disabled. Keep legacy-mode contexts byte-for-byte stable.
        $context['legacy_source_mode'] = 'disabled-under-wordset-isolation-v1';
    }

    return $context;
}

function ll_tools_recorder_queue_cursor_secret(): string {
    $secret = function_exists('wp_salt') ? (string) wp_salt('nonce') : '';
    if ($secret === '' && defined('NONCE_SALT')) {
        $secret = (string) NONCE_SALT;
    }
    if ($secret === '' && defined('AUTH_SALT')) {
        $secret = (string) AUTH_SALT;
    }

    return $secret;
}

/**
 * Encode server-produced queue scan state for an authenticated continuation.
 */
function ll_tools_recorder_encode_queue_cursor_token(array $state, array $context): string {
    if (empty($state)) {
        return '';
    }
    $secret = ll_tools_recorder_queue_cursor_secret();
    if ($secret === '') {
        return '';
    }

    $ttl = (int) apply_filters('ll_tools_recorder_queue_cursor_ttl', 6 * HOUR_IN_SECONDS);
    $ttl = max(5 * MINUTE_IN_SECONDS, min(DAY_IN_SECONDS, $ttl));
    $payload = wp_json_encode([
        'schema' => 1,
        'expires_at' => time() + $ttl,
        'context_hash' => hash('sha256', (string) wp_json_encode($context)),
        'state' => $state,
    ]);
    if (!is_string($payload) || $payload === '' || strlen($payload) > 65536) {
        return '';
    }

    $max_body_bytes = (int) apply_filters('ll_tools_recorder_queue_cursor_max_body_bytes', 12288);
    $max_body_bytes = max(1, min(12288, $max_body_bytes));
    $encoded_payload = '';
    if (function_exists('gzdeflate')) {
        $compressed = gzdeflate($payload, 6);
        if (is_string($compressed) && $compressed !== '' && strlen($compressed) <= $max_body_bytes) {
            $encoded_payload = 'z' . ll_tools_recorder_queue_cursor_base64url_encode($compressed);
        }
    }
    if ($encoded_payload === '' && strlen($payload) <= $max_body_bytes) {
        $encoded_payload = 'j' . ll_tools_recorder_queue_cursor_base64url_encode($payload);
    }
    if ($encoded_payload === '') {
        return '';
    }
    $signature = hash_hmac('sha256', $encoded_payload, $secret, true);

    return $encoded_payload . '.' . ll_tools_recorder_queue_cursor_base64url_encode($signature);
}

/**
 * Verify an opaque queue cursor and return only its bounded server state.
 *
 * @return array<string,mixed>
 */
function ll_tools_recorder_decode_queue_cursor_token(string $token, array $context): array {
    $token = trim($token);
    if ($token === '' || strlen($token) > 20000 || substr_count($token, '.') !== 1) {
        return [];
    }
    [$encoded_payload, $encoded_signature] = explode('.', $token, 2);
    $secret = ll_tools_recorder_queue_cursor_secret();
    $provided_signature = ll_tools_recorder_queue_cursor_base64url_decode($encoded_signature);
    if ($secret === '' || $provided_signature === '') {
        return [];
    }
    $expected_signature = hash_hmac('sha256', $encoded_payload, $secret, true);
    if (!hash_equals($expected_signature, $provided_signature)) {
        return [];
    }

    $encoding = substr($encoded_payload, 0, 1);
    $encoded_body = substr($encoded_payload, 1);
    $decoded_body = ll_tools_recorder_queue_cursor_base64url_decode($encoded_body);
    if ($decoded_body === '') {
        return [];
    }
    if ($encoding === 'z' && function_exists('gzinflate')) {
        $payload_json = @gzinflate($decoded_body, 65536);
    } elseif ($encoding === 'j') {
        $payload_json = $decoded_body;
    } else {
        return [];
    }
    if (!is_string($payload_json) || $payload_json === '' || strlen($payload_json) > 65536) {
        return [];
    }
    $payload = json_decode($payload_json, true);
    if (!is_array($payload)
        || (int) ($payload['schema'] ?? 0) !== 1
        || (int) ($payload['expires_at'] ?? 0) < time()
        || !is_array($payload['state'] ?? null)
    ) {
        return [];
    }

    $expected_context_hash = hash('sha256', (string) wp_json_encode($context));
    $provided_context_hash = (string) ($payload['context_hash'] ?? '');
    if ($provided_context_hash === '' || !hash_equals($expected_context_hash, $provided_context_hash)) {
        return [];
    }

    return (array) $payload['state'];
}

/**
 * Hydrate exactly the ordered word/image matches selected by the bounded scan.
 *
 * @param array<int,array{type:string,id:int}> $matches
 * @return array<int,array<string,mixed>>
 */
function ll_tools_recorder_get_candidate_queue_items_for_matches(
    array $matches,
    string $category_slug,
    int $wordset_id,
    string $include_types_csv,
    string $exclude_types_csv,
    int $user_id,
    ?bool &$complete = null
): array {
    $complete = true;
    $normalized_matches = [];
    $word_ids = [];
    $image_ids = [];
    foreach ($matches as $match) {
        if (!is_array($match) || !in_array((string) ($match['type'] ?? ''), ['word', 'image'], true)) {
            continue;
        }
        $match_id = (int) ($match['id'] ?? 0);
        if ($match_id <= 0) {
            continue;
        }
        $type = (string) $match['type'];
        $normalized_matches[] = ['type' => $type, 'id' => $match_id];
        if ($type === 'word') {
            $word_ids[] = $match_id;
        } else {
            $image_ids[] = $match_id;
        }
    }
    if (empty($normalized_matches)) {
        return [];
    }

    $hydration_complete = true;
    $items = ll_tools_get_recording_queue_items(
        $category_slug,
        [$wordset_id],
        $include_types_csv,
        $exclude_types_csv,
        true,
        $user_id,
        array_values(array_unique($word_ids)),
        [
            'candidate_word_ids_limited' => true,
            'candidate_image_ids' => array_values(array_unique($image_ids)),
            'include_prompt_cards' => false,
        ],
        $hydration_complete
    );
    if (!$hydration_complete) {
        $complete = false;
        return [];
    }
    $items = ll_tools_filter_hidden_recording_items((array) $items, $user_id);
    $requested_word_lookup = array_fill_keys($word_ids, true);
    $requested_image_lookup = array_fill_keys($image_ids, true);
    $item_lookup = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $word_id = (int) ($item['word_id'] ?? 0);
        $image_id = (int) ($item['id'] ?? ($item['image_id'] ?? 0));
        if ($word_id > 0 && isset($requested_word_lookup[$word_id])) {
            $item_lookup['word:' . $word_id] = $item;
        }
        if ($image_id > 0 && isset($requested_image_lookup[$image_id])) {
            $item_lookup['image:' . $image_id] = $item;
        }
    }

    $ordered = [];
    foreach ($normalized_matches as $match) {
        $key = $match['type'] . ':' . $match['id'];
        if (isset($item_lookup[$key])) {
            $ordered[] = $item_lookup[$key];
        }
    }

    return $ordered;
}

function ll_tools_recorder_empty_category_queue_page(string $category_slug, int $page = 1, int $per_page = 0): array {
    $page = max(1, (int) $page);
    $per_page = $per_page > 0 ? max(1, min(100, (int) $per_page)) : ll_tools_recorder_get_category_queue_page_size();

    return [
        'items' => [],
        'pagination' => [
            'category' => sanitize_title($category_slug),
            'page' => $page,
            'per_page' => $per_page,
            'has_more' => false,
            'count' => 0,
            'count_is_lower_bound' => false,
        ],
    ];
}

function ll_tools_get_recording_category_queue_page(string $category_slug, array $wordset_term_ids = [], string $include_types_csv = '', string $exclude_types_csv = '', int $page = 1, int $per_page = 0, int $user_id = 0, array $options = []): array {
    $category_slug = sanitize_title($category_slug);
    $wordset_term_ids = ll_tools_recorder_normalize_wordset_ids($wordset_term_ids);
    $page = max(1, (int) $page);
    $per_page = $per_page > 0 ? max(1, min(100, (int) $per_page)) : ll_tools_recorder_get_category_queue_page_size();
    $user_id = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    $viewer_user_id = isset($options['viewer_user_id'])
        ? max(0, (int) $options['viewer_user_id'])
        : (int) get_current_user_id();
    $incremental = !empty($options['incremental']);

    if ($category_slug === '' || empty($wordset_term_ids)) {
        return ll_tools_recorder_empty_category_queue_page($category_slug, $page, $per_page);
    }

    $single_wordset_id = ll_tools_recorder_get_single_wordset_id($wordset_term_ids);
    if ($single_wordset_id > 0 && function_exists('ll_tools_wordset_page_get_recorder_queue_category_candidate_word_page')) {
        $request_context = ll_tools_recorder_queue_cursor_context(
            $category_slug,
            [$single_wordset_id],
            $include_types_csv,
            $exclude_types_csv,
            $page,
            $per_page,
            $user_id,
            $viewer_user_id
        );
        $cursor_token = is_scalar($options['cursor_token'] ?? null)
            ? trim((string) $options['cursor_token'])
            : '';
        $state = $cursor_token !== ''
            ? ll_tools_recorder_decode_queue_cursor_token($cursor_token, $request_context)
            : [];
        if ($cursor_token !== '' && empty($state)) {
            // Never reinterpret a rejected continuation as the requested
            // numeric page. The eligible queue changes while a recorder works,
            // so offset pagination after an expired/tampered token can skip or
            // repeat a complete batch. Rebase to the current first page and
            // tell the client to replace its exhausted in-memory queue.
            $rebase_options = $options;
            unset($rebase_options['cursor_token']);
            $rebased = ll_tools_get_recording_category_queue_page(
                $category_slug,
                [$single_wordset_id],
                $include_types_csv,
                $exclude_types_csv,
                1,
                $per_page,
                $user_id,
                $rebase_options
            );
            if (is_array($rebased['pagination'] ?? null)) {
                $rebased['pagination']['cursor_rebased'] = true;
                $rebased['pagination']['reset_queue'] = true;
            }

            return $rebased;
        }
        $stage = in_array((string) ($state['stage'] ?? ''), ['candidate', 'legacy', 'prompt'], true)
            ? (string) $state['stage']
            : 'candidate';
        $combined_start = ($page - 1) * $per_page;
        $page_delivered = max(0, min($per_page, (int) ($state['page_delivered'] ?? 0)));
        $candidate_page_delivered = max(0, min($page_delivered, (int) ($state['candidate_page_delivered'] ?? 0)));
        $candidate_total = max(0, (int) ($state['candidate_total'] ?? 0));
        $legacy_total = max(0, (int) ($state['legacy_total'] ?? 0));
        $items = !$incremental
            ? array_values(array_slice(array_filter((array) ($state['page_items'] ?? []), 'is_array'), 0, $per_page))
            : [];
        if (!$incremental && !empty($items)) {
            $page_delivered = max($page_delivered, count($items));
        }
        $flags = [
            'candidate_truncated' => false,
            'missing_audio_truncated' => false,
            'prompt_truncated' => false,
        ];

        $finalize = static function (
            array $response_items,
            bool $has_more,
            int $next_page,
            array $next_state,
            int $count,
            bool $count_is_lower_bound,
            array $pagination_flags
        ) use (
            $category_slug,
            $single_wordset_id,
            $include_types_csv,
            $exclude_types_csv,
            $page,
            $per_page,
            $user_id,
            $viewer_user_id
        ): array {
            $next_page = max(1, $next_page);
            $next_token = '';
            if ($has_more && !empty($next_state)) {
                $next_context = ll_tools_recorder_queue_cursor_context(
                    $category_slug,
                    [$single_wordset_id],
                    $include_types_csv,
                    $exclude_types_csv,
                    $next_page,
                    $per_page,
                    $user_id,
                    $viewer_user_id
                );
                $next_token = ll_tools_recorder_encode_queue_cursor_token($next_state, $next_context);
            }

            if ($has_more && $next_token === '') {
                // Invariant: never advertise resumable queue work without a
                // usable signed cursor. A cursor can fail closed because its
                // cumulative page state is too large or no signing secret is
                // available. Keep this bounded response, but terminalize its
                // automatic pagination rather than letting the client repeat
                // or restart a mutable numeric page.
                $has_more = false;
                $next_page = 0;
                $count_is_lower_bound = true;
                $pagination_flags['continuation_unavailable'] = true;
            }

            return [
                'items' => array_values(array_slice(array_filter($response_items, 'is_array'), 0, $per_page)),
                'pagination' => array_merge([
                    'category' => $category_slug,
                    'page' => $page,
                    'per_page' => $per_page,
                    'next_page' => $has_more ? $next_page : 0,
                    'cursor_token' => $next_token,
                    'is_continuation' => $has_more && $next_page === $page,
                    'has_more' => $has_more,
                    'count' => max(0, $count),
                    'count_is_lower_bound' => $count_is_lower_bound,
                ], $pagination_flags),
            ];
        };

        if ($stage === 'candidate') {
            $candidate_scan_state = [];
            if (is_array($state['candidate_cursor'] ?? null)) {
                $candidate_scan_state['cursor'] = (array) $state['candidate_cursor'];
            } elseif (is_array($state['candidate_resume_cursor'] ?? null)) {
                $candidate_scan_state['resume_cursor'] = (array) $state['candidate_resume_cursor'];
            }
            $candidate_page = ll_tools_wordset_page_get_recorder_queue_category_candidate_word_page(
                $single_wordset_id,
                $category_slug,
                $page,
                $per_page,
                $include_types_csv,
                $exclude_types_csv,
                $user_id,
                $candidate_scan_state
            );
            $candidate_cursor = is_array($candidate_page['cursor'] ?? null) ? (array) $candidate_page['cursor'] : [];
            $candidate_matches = array_values(array_filter((array) ($candidate_cursor['page_matches'] ?? []), static function ($match): bool {
                return is_array($match)
                    && in_array((string) ($match['type'] ?? ''), ['word', 'image'], true)
                    && (int) ($match['id'] ?? 0) > 0;
            }));
            $candidate_matches = array_slice($candidate_matches, 0, $per_page);
            $prior_candidate_delivered = min($candidate_page_delivered, count($candidate_matches));
            $response_matches = $incremental
                ? array_slice($candidate_matches, $prior_candidate_delivered)
                : $candidate_matches;
            $items_before_candidate_hydration = $items;
            $candidate_hydration_complete = true;
            $items = ll_tools_recorder_get_candidate_queue_items_for_matches(
                $response_matches,
                $category_slug,
                $single_wordset_id,
                $include_types_csv,
                $exclude_types_csv,
                $user_id,
                $candidate_hydration_complete
            );
            if (!$candidate_hydration_complete) {
                $items = $items_before_candidate_hydration;
                $flags['candidate_truncated'] = true;
                $flags['candidate_hydration_incomplete'] = true;
                $next_state = [
                    'schema' => 1,
                    'stage' => 'candidate',
                    'page_delivered' => $page_delivered,
                    'candidate_page_delivered' => $candidate_page_delivered,
                ];
                if (isset($candidate_scan_state['cursor']) && is_array($candidate_scan_state['cursor'])) {
                    $next_state['candidate_cursor'] = $candidate_scan_state['cursor'];
                } elseif (isset($candidate_scan_state['resume_cursor']) && is_array($candidate_scan_state['resume_cursor'])) {
                    $next_state['candidate_resume_cursor'] = $candidate_scan_state['resume_cursor'];
                }
                if (!$incremental && !empty($items)) {
                    $next_state['page_items'] = $items;
                }

                return $finalize(
                    $items,
                    true,
                    $page,
                    $next_state,
                    max((int) ($candidate_page['count'] ?? 0), $combined_start + $page_delivered + 1),
                    true,
                    $flags
                );
            }
            $candidate_page_delivered = count($candidate_matches);
            $page_delivered = max($page_delivered, $candidate_page_delivered);
            $flags['candidate_truncated'] = !empty($candidate_page['truncated']);

            if (!empty($candidate_page['truncated'])) {
                $next_state = [
                    'schema' => 1,
                    'stage' => 'candidate',
                    'page_delivered' => $page_delivered,
                    'candidate_page_delivered' => $candidate_page_delivered,
                    'candidate_cursor' => $candidate_cursor,
                ];

                return $finalize(
                    $items,
                    true,
                    $page,
                    $next_state,
                    max((int) ($candidate_page['count'] ?? 0), $combined_start + $page_delivered + 1),
                    true,
                    $flags
                );
            }

            if (!empty($candidate_page['has_more'])) {
                $next_state = [
                    'schema' => 1,
                    'stage' => 'candidate',
                    'page_delivered' => 0,
                    'candidate_page_delivered' => 0,
                    'candidate_resume_cursor' => $candidate_cursor,
                ];

                return $finalize(
                    $items,
                    true,
                    $page + 1,
                    $next_state,
                    max((int) ($candidate_page['count'] ?? 0), $combined_start + $per_page + 1),
                    true,
                    $flags
                );
            }

            $candidate_total = max(0, (int) ($candidate_page['count'] ?? $candidate_page_delivered));
            $stage = 'legacy';
            if ($page_delivered >= $per_page) {
                return $finalize(
                    $items,
                    true,
                    $page + 1,
                    [
                        'schema' => 1,
                        'stage' => 'legacy',
                        'page_delivered' => 0,
                        'candidate_page_delivered' => 0,
                        'candidate_total' => $candidate_total,
                    ],
                    max($candidate_total, $combined_start + $per_page),
                    true,
                    $flags
                );
            }
        }

        if ($stage === 'legacy') {
            $remaining = max(0, $per_page - $page_delivered);
            $legacy_cursor_before = is_array($state['legacy_cursor'] ?? null) ? (array) $state['legacy_cursor'] : [];
            $legacy_page = ll_tools_get_legacy_missing_audio_instances_page(
                $category_slug,
                [$single_wordset_id],
                $include_types_csv,
                $exclude_types_csv,
                false,
                $user_id,
                [
                    'limit' => max(1, $remaining),
                    'offset' => max(0, $combined_start - $candidate_total),
                    'cursor' => $legacy_cursor_before,
                ]
            );
            $legacy_items = array_values(array_filter((array) ($legacy_page['items'] ?? []), 'is_array'));
            $flags['missing_audio_truncated'] = !empty($legacy_page['truncated']);
            if ($remaining <= 0 && !empty($legacy_items)) {
                return $finalize(
                    $items,
                    true,
                    $page + 1,
                    [
                        'schema' => 1,
                        'stage' => 'legacy',
                        'page_delivered' => 0,
                        'candidate_page_delivered' => 0,
                        'candidate_total' => $candidate_total,
                        'legacy_cursor' => $legacy_cursor_before,
                    ],
                    max($candidate_total, $combined_start + $per_page + 1),
                    true,
                    $flags
                );
            }
            if ($remaining > 0 && !empty($legacy_items)) {
                $append = array_slice($legacy_items, 0, $remaining);
                $items = array_merge($items, $append);
                $page_delivered += count($append);
            }
            if (empty($legacy_page['complete'])) {
                $next_page = $page_delivered >= $per_page ? $page + 1 : $page;
                $next_state = [
                    'schema' => 1,
                    'stage' => 'legacy',
                    'page_delivered' => $next_page === $page ? $page_delivered : 0,
                    'candidate_page_delivered' => 0,
                    'candidate_total' => $candidate_total,
                    'legacy_cursor' => (array) ($legacy_page['cursor'] ?? []),
                ];
                if (!$incremental && $next_page === $page && !empty($items)) {
                    $next_state['page_items'] = $items;
                }
                return $finalize(
                    $items,
                    true,
                    $next_page,
                    $next_state,
                    max(
                        $candidate_total + (int) ($legacy_page['eligible_seen'] ?? 0),
                        $combined_start + $page_delivered + 1
                    ),
                    true,
                    $flags
                );
            }

            $legacy_total = max(0, (int) ($legacy_page['eligible_seen'] ?? 0));
            $stage = 'prompt';
            if ($page_delivered >= $per_page) {
                return $finalize(
                    $items,
                    true,
                    $page + 1,
                    [
                        'schema' => 1,
                        'stage' => 'prompt',
                        'page_delivered' => 0,
                        'candidate_page_delivered' => 0,
                        'candidate_total' => $candidate_total,
                        'legacy_total' => $legacy_total,
                    ],
                    max($candidate_total + $legacy_total, $combined_start + $per_page),
                    true,
                    $flags
                );
            }
        }

        $remaining = max(0, $per_page - $page_delivered);
        $prompt_cursor_before = is_array($state['prompt_cursor'] ?? null) ? (array) $state['prompt_cursor'] : [];
        $prompt_page = ll_tools_get_prompt_cards_needing_audio_page(
            $category_slug,
            [$single_wordset_id],
            $include_types_csv,
            $exclude_types_csv,
            false,
            $user_id,
            [
                'limit' => max(1, $remaining),
                'offset' => max(0, $combined_start - $candidate_total - $legacy_total),
                'cursor' => $prompt_cursor_before,
            ]
        );
        $prompt_items = array_values(array_filter((array) ($prompt_page['items'] ?? []), 'is_array'));
        $flags['prompt_truncated'] = !empty($prompt_page['truncated']);
        if ($remaining <= 0 && !empty($prompt_items)) {
            return $finalize(
                $items,
                true,
                $page + 1,
                [
                    'schema' => 1,
                    'stage' => 'prompt',
                    'page_delivered' => 0,
                    'candidate_page_delivered' => 0,
                    'candidate_total' => $candidate_total,
                    'legacy_total' => $legacy_total,
                    'prompt_cursor' => $prompt_cursor_before,
                ],
                max($candidate_total + $legacy_total, $combined_start + $per_page + 1),
                true,
                $flags
            );
        }
        if ($remaining > 0 && !empty($prompt_items)) {
            $append = array_slice($prompt_items, 0, $remaining);
            $items = array_merge($items, $append);
            $page_delivered += count($append);
        }
        if (empty($prompt_page['complete'])) {
            $next_page = $page_delivered >= $per_page ? $page + 1 : $page;
            $next_state = [
                'schema' => 1,
                'stage' => 'prompt',
                'page_delivered' => $next_page === $page ? $page_delivered : 0,
                'candidate_page_delivered' => 0,
                'candidate_total' => $candidate_total,
                'legacy_total' => $legacy_total,
                'prompt_cursor' => (array) ($prompt_page['cursor'] ?? []),
            ];
            if (!$incremental && $next_page === $page && !empty($items)) {
                $next_state['page_items'] = $items;
            }
            return $finalize(
                $items,
                true,
                $next_page,
                $next_state,
                max(
                    $candidate_total + $legacy_total + (int) ($prompt_page['eligible_seen'] ?? 0),
                    $combined_start + $page_delivered + 1
                ),
                true,
                $flags
            );
        }

        $prompt_total = max(0, (int) ($prompt_page['eligible_seen'] ?? 0));
        return $finalize(
            $items,
            false,
            0,
            [],
            $candidate_total + $legacy_total + $prompt_total,
            false,
            $flags
        );
    }

    $items = ll_tools_get_recording_queue_items(
        $category_slug,
        $wordset_term_ids,
        $include_types_csv,
        $exclude_types_csv,
        false,
        $user_id
    );
    $items = array_values(array_filter((array) $items, 'is_array'));

    return [
        'items' => $items,
        'pagination' => [
            'category' => $category_slug,
            'page' => $page,
            'per_page' => max($per_page, count($items)),
            'has_more' => false,
            'count' => count($items),
            'count_is_lower_bound' => false,
        ],
    ];
}

function ll_get_categories_for_wordset($wordset_term_ids, $include_types_csv, $exclude_types_csv) {
    $items = ll_tools_get_recording_queue_items('', $wordset_term_ids, $include_types_csv, $exclude_types_csv, true);
    return ll_tools_get_recording_categories_from_items($items);
}

/**
 * Diagnose why no categories are available and provide helpful feedback
 */
function ll_diagnose_no_categories($wordset_term_ids, $include_types_csv, $exclude_types_csv) {
    $messages = [];

    // Check if any word_images posts exist at all
    $total_images = wp_count_posts('word_images');
    $published_images = $total_images->publish ?? 0;

    if ($published_images === 0) {
        $messages[] = __('No word images have been created yet. Please create some word images first.', 'll-tools-text-domain');
        $messages[] = sprintf(
            '<a href="%s">%s</a>',
            admin_url('post-new.php?post_type=word_images'),
            __('Create a word image', 'll-tools-text-domain')
        );
        return '<p>' . implode('</p><p>', $messages) . '</p>';
    }

    // Check what's actually being looked for by the recording interface
    $args = [
        'post_type' => 'word_images',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => '_thumbnail_id',
                'compare' => 'EXISTS',
            ],
        ],
    ];

    $images_with_featured = get_posts($args);

    if (empty($images_with_featured)) {
        $messages[] = sprintf(
            __('You have %d word image(s), but none have a featured image set.', 'll-tools-text-domain'),
            $published_images
        );
        $messages[] = __('<strong>To fix this:</strong> Edit each word image and set a featured image using the "Featured Image" panel on the right side of the editor.', 'll-tools-text-domain');
        $messages[] = sprintf(
            '<a href="%s" class="button button-primary">%s</a>',
            admin_url('edit.php?post_type=word_images'),
            __('Edit Word Images', 'll-tools-text-domain')
        );
        return '<p>' . implode('</p><p>', $messages) . '</p>';
    }

    // Check if any have categories
    $images_with_categories = 0;
    $sample_categories = [];

    foreach ($images_with_featured as $img_id) {
        $categories = wp_get_post_terms($img_id, 'word-category');
        if (!is_wp_error($categories) && !empty($categories)) {
            $images_with_categories++;
            if (count($sample_categories) < 3) {
                foreach ($categories as $cat) {
                    $sample_categories[$cat->slug] = $cat->name;
                }
            }
        }
    }

    if ($images_with_categories === 0) {
        $messages[] = sprintf(
            __('You have %d word image(s) with featured images, but none are assigned to any word categories.', 'll-tools-text-domain'),
            count($images_with_featured)
        );
        $messages[] = __('<strong>To fix this:</strong> Edit each word image and assign it to at least one word category.', 'll-tools-text-domain');
        $messages[] = sprintf(
            '<a href="%s" class="button button-primary">%s</a>',
            admin_url('edit.php?post_type=word_images'),
            __('Edit Word Images', 'll-tools-text-domain')
        );
        return '<p>' . implode('</p><p>', $messages) . '</p>';
    }

    // At this point we have images with featured images and categories.
    // Check recording types.

    $all_types = get_terms([
        'taxonomy' => 'recording_type',
        'hide_empty' => false,
        'fields' => 'slugs'
    ]);

    if (is_wp_error($all_types) || empty($all_types)) {
        $messages[] = __('No recording types are configured in your system.', 'll-tools-text-domain');
        $messages[] = sprintf(
            '<a href="%s" class="button button-primary">%s</a>',
            admin_url('tools.php?page=ll-recording-types'),
            __('Set Up Recording Types', 'll-tools-text-domain')
        );
        return '<p>' . implode('</p><p>', $messages) . '</p>';
    }

    // Everything looks good but still no categories showing
    $messages[] = sprintf(
        __('You have %d word image(s) with featured images in categories (%s), but all images in the selected wordset already have recordings.', 'll-tools-text-domain'),
        $images_with_categories,
        implode(', ', array_slice($sample_categories, 0, 3)) . (count($sample_categories) > 3 ? '...' : '')
    );

    if (!empty($wordset_term_ids)) {
        $wordset = get_term($wordset_term_ids[0], 'wordset');
        if ($wordset && !is_wp_error($wordset)) {
            $messages[] = sprintf(__('Current wordset filter: <strong>%s</strong>', 'll-tools-text-domain'), $wordset->name);
        }
    }

    $messages[] = __('This means all available images already have the required recording types. Great work!', 'll-tools-text-domain');

    return '<p>' . implode('</p><p>', $messages) . '</p>';
}

/** Resolve current text just for the authorized recorder page being delivered. */
function ll_tools_recorder_add_queue_display_text(array $items, array $wordset_ids, bool $hide_recorder_text): array {
    $visible_items = $hide_recorder_text
        ? array_filter($items, static fn(array $item): bool => !empty($item['is_text_only']))
        : $items;
    $post_ids = [];
    foreach ($visible_items as $item) {
        $id = (int) ($item['word_id'] ?? 0) ?: (int) ($item['id'] ?? 0);
        if ($id > 0) {
            $post_ids[$id] = $id;
        }
    }
    if (!$post_ids) {
        return $items;
    }

    _prime_post_caches(array_values($post_ids), false, true);
    $title_role = ll_tools_get_wordset_title_language_role($wordset_ids);
    $text_by_post = [];
    foreach ($visible_items as $index => $item) {
        $word_id = (int) ($item['word_id'] ?? 0);
        $id = $word_id ?: (int) ($item['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        if (!isset($text_by_post[$id])) {
            $text_by_post[$id] = $word_id > 0
                ? ll_tools_get_word_text_parts($word_id, null, true, $wordset_ids)
                : ll_tools_get_legacy_word_text_parts_from_values(
                    (string) get_post_field('post_title', $id),
                    (string) get_post_meta($id, 'word_translation', true),
                    (string) get_post_meta($id, 'word_english_meaning', true),
                    $title_role
                );
        }
        $items[$index]['word_text_target'] = $text_by_post[$id]['word_text'];
        $items[$index]['word_text_translation'] = $text_by_post[$id]['translation_text'];
    }
    return $items;
}

/** AJAX handler to get new images for a selected category. */
add_action('wp_ajax_ll_get_images_for_recording', 'll_get_images_for_recording_handler');

function ll_get_images_for_recording_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in.', 'll-tools-text-domain'));
    }
    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('You do not have permission to record audio.', 'll-tools-text-domain'), 403);
    }

    if (!isset($_POST['category']) || !isset($_POST['wordset_ids'])) {
        wp_send_json_error(__('Missing parameters.', 'll-tools-text-domain'));
    }

    $category = sanitize_text_field($_POST['category']);
    $wordset_ids = json_decode(stripslashes($_POST['wordset_ids']), true);
    $wordset_term_ids = is_array($wordset_ids) ? array_map('intval', $wordset_ids) : [];
    if (function_exists('ll_tools_filter_recording_wordset_ids_for_user')) {
        $wordset_term_ids = ll_tools_filter_recording_wordset_ids_for_user($wordset_term_ids, get_current_user_id());
    }
    if (empty($wordset_term_ids)) {
        wp_send_json_error(__('No recording word set is assigned for this account.', 'll-tools-text-domain'), 403);
    }
    $include_types = isset($_POST['include_types']) ? sanitize_text_field($_POST['include_types']) : '';
    $exclude_types = isset($_POST['exclude_types']) ? sanitize_text_field($_POST['exclude_types']) : '';
    $hide_recorder_text = function_exists('ll_tools_wordset_should_hide_recorder_text')
        ? ll_tools_wordset_should_hide_recorder_text($wordset_term_ids)
        : (bool) get_option('ll_hide_recording_titles', 0);

    $page = isset($_POST['category_page'])
        ? absint(wp_unslash((string) $_POST['category_page']))
        : 1;
    if ($page <= 0 && isset($_POST['page'])) {
        $page = absint(wp_unslash((string) $_POST['page']));
    }
    $per_page = isset($_POST['per_page'])
        ? absint(wp_unslash((string) $_POST['per_page']))
        : 0;
    $queue_cursor_token = isset($_POST['queue_cursor'])
        ? trim((string) wp_unslash($_POST['queue_cursor']))
        : '';

    $queue_page = ll_tools_get_recording_category_queue_page(
        $category,
        $wordset_term_ids,
        $include_types,
        $exclude_types,
        $page,
        $per_page,
        get_current_user_id(),
        [
            'cursor_token' => $queue_cursor_token,
            'viewer_user_id' => get_current_user_id(),
            'incremental' => true,
        ]
    );
    $images = (array) ($queue_page['items'] ?? []);
    $pagination = (array) ($queue_page['pagination'] ?? []);

    if (empty($images)) {
        wp_send_json_success([
            'images' => [],
            'recording_types' => [],
            'pagination' => $pagination,
            'hide_name' => $hide_recorder_text,
            'hide_recorder_text' => $hide_recorder_text,
        ]);
    }

    $recording_types = [];
    foreach ($images as $img) {
        if (is_array($img['missing_types'])) {
            $recording_types = array_merge($recording_types, $img['missing_types']);
        }
        if (is_array($img['existing_types'])) {
            $recording_types = array_merge($recording_types, $img['existing_types']);
        }
    }
    $dropdown_types = ll_build_recording_type_payload($recording_types);

    wp_send_json_success([
        'images' => ll_tools_recorder_add_queue_display_text($images, $wordset_term_ids, $hide_recorder_text),
        'recording_types' => $dropdown_types,
        'pagination' => $pagination,
        'hide_name' => $hide_recorder_text,
        'hide_recorder_text' => $hide_recorder_text,
    ]);
}

add_action('wp_ajax_ll_tools_recorder_queue_summaries', 'll_tools_recorder_queue_summaries_handler');
function ll_tools_recorder_queue_summaries_handler(): void {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in() || !ll_tools_user_can_record()) {
        wp_send_json_error([
            'message' => __('You do not have permission to view recording queues.', 'll-tools-text-domain'),
        ], 403);
    }

    $posted_wordset_ids = isset($_POST['wordset_ids'])
        ? json_decode((string) wp_unslash($_POST['wordset_ids']), true)
        : [];
    $wordset_ids = is_array($posted_wordset_ids) ? array_map('intval', $posted_wordset_ids) : [];
    if (function_exists('ll_tools_filter_recording_wordset_ids_for_user')) {
        $wordset_ids = ll_tools_filter_recording_wordset_ids_for_user($wordset_ids, get_current_user_id());
    }
    $wordset_id = !empty($wordset_ids) ? (int) reset($wordset_ids) : 0;
    $wordset_term = $wordset_id > 0 ? get_term($wordset_id, 'wordset') : null;
    if (!($wordset_term instanceof WP_Term) || is_wp_error($wordset_term)) {
        wp_send_json_error([
            'message' => __('No recording word set is assigned for this account.', 'll-tools-text-domain'),
        ], 403);
    }

    $requested_slugs = [];
    if (isset($_POST['category_slugs'])) {
        $raw_slugs = wp_unslash($_POST['category_slugs']);
        $requested_slugs = is_array($raw_slugs)
            ? $raw_slugs
            : preg_split('/\s*,\s*/', (string) $raw_slugs, -1, PREG_SPLIT_NO_EMPTY);
    }
    $requested_slugs = function_exists('ll_tools_wordset_page_normalize_recorder_queue_summary_slugs')
        ? ll_tools_wordset_page_normalize_recorder_queue_summary_slugs((array) $requested_slugs)
        : array_values(array_unique(array_filter(array_map('sanitize_title', (array) $requested_slugs))));
    $total_only = !empty($_POST['recording_total_only']);
    if (empty($requested_slugs) && !$total_only) {
        wp_send_json_error([
            'message' => __('No queue categories were requested.', 'll-tools-text-domain'),
        ], 400);
    }
    if (!function_exists('ll_tools_wordset_page_build_recorder_queue_summary_batch')) {
        wp_send_json_error([
            'message' => __('Recording queues are not available right now.', 'll-tools-text-domain'),
        ], 503);
    }

    $include_types = isset($_POST['include_recording_types']) && !is_array($_POST['include_recording_types'])
        ? implode(',', ll_tools_wordset_page_recorder_queue_type_csv_to_slugs(
            sanitize_text_field(wp_unslash((string) $_POST['include_recording_types']))
        ))
        : '';
    $exclude_types = isset($_POST['exclude_recording_types']) && !is_array($_POST['exclude_recording_types'])
        ? implode(',', ll_tools_wordset_page_recorder_queue_type_csv_to_slugs(
            sanitize_text_field(wp_unslash((string) $_POST['exclude_recording_types']))
        ))
        : '';
    if ($total_only) {
        $user_id = get_current_user_id();
        $categories = ll_tools_wordset_page_get_recorder_queue_summary_categories($wordset_id, $user_id, $catalog_complete);
        $overview = ll_tools_wordset_page_get_recorder_queue_cached_overview(
            $wordset_id, $user_id, $categories, $include_types, $exclude_types, $catalog_complete
        );
        if (!empty($overview['pending_slugs']) && $catalog_complete) {
            ll_tools_wordset_page_schedule_recorder_queue_summary_warmup(
                $wordset_id, $user_id, $include_types, $exclude_types, $overview['generation'], 0, $overview['pending_slugs']
            );
        }
        $total = $overview['recording_total'] ?? null;
        wp_send_json_success(['total' => $total, 'formatted' => $total === null ? '' : number_format_i18n($total)]);
    }
    $category_url_base = isset($_POST['category_url_base']) && !is_array($_POST['category_url_base'])
        ? wp_validate_redirect(
            esc_url_raw(wp_unslash((string) $_POST['category_url_base'])),
            ''
        )
        : '';
    if ($category_url_base !== '') {
        $category_url_base = remove_query_arg(['ll_record_category', 'll_record_word'], $category_url_base);
    }

    wp_send_json_success(ll_tools_wordset_page_build_recorder_queue_summary_batch(
        $wordset_id,
        $wordset_term,
        get_current_user_id(),
        $requested_slugs,
        '',
        [
            // Keep hydrated cards as native links so middle/right-click and
            // modified clicks retain browser navigation behavior.
            'card_interaction' => $category_url_base !== '' ? 'link' : 'button',
            'category_url_base' => $category_url_base,
            'category_url_query_arg' => 'll_record_category',
            'category_card_class' => 'll-recorder-category-card',
            'include_recording_types' => $include_types,
            'exclude_recording_types' => $exclude_types,
        ]
    ));
}

// AJAX: hide a recorder word/image for the current user
add_action('wp_ajax_ll_hide_recording_word', 'll_hide_recording_word_handler');
function ll_hide_recording_word_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in.', 'll-tools-text-domain'));
    }
    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('You do not have permission to record audio.', 'll-tools-text-domain'), 403);
    }

    $user_id = get_current_user_id();
    $word_id = absint($_POST['word_id'] ?? 0);
    $image_id = absint($_POST['image_id'] ?? 0);
    $prompt_card_id = absint($_POST['prompt_card_id'] ?? 0);
    $title = sanitize_text_field((string) ($_POST['title'] ?? ($_POST['word_title'] ?? '')));
    $category_name = sanitize_text_field((string) ($_POST['category_name'] ?? ''));
    $category_slug = sanitize_title((string) ($_POST['category_slug'] ?? ''));

    $hide_key = ll_tools_sanitize_recording_hide_key($_POST['hide_key'] ?? '');
    if ($hide_key === '') {
        $hide_key = ll_tools_build_recording_hide_key($word_id, $image_id, $title, $prompt_card_id);
    }
    if ($hide_key === '') {
        wp_send_json_error(__('Missing hide key.', 'll-tools-text-domain'));
    }

    $hidden_words = ll_tools_add_hidden_recording_word($user_id, [
        'key'           => $hide_key,
        'word_id'       => $word_id,
        'image_id'      => $image_id,
        'prompt_card_id' => $prompt_card_id,
        'title'         => $title,
        'category_name' => $category_name,
        'category_slug' => $category_slug,
        'hidden_at'     => current_time('mysql'),
    ]);

    $entry = $hidden_words[$hide_key] ?? ll_tools_normalize_hidden_recording_entry([
        'key'           => $hide_key,
        'word_id'       => $word_id,
        'image_id'      => $image_id,
        'prompt_card_id' => $prompt_card_id,
        'title'         => $title,
        'category_name' => $category_name,
        'category_slug' => $category_slug,
        'hidden_at'     => current_time('mysql'),
    ]);

    wp_send_json_success([
        'entry'        => $entry,
        'hidden_words' => array_values($hidden_words),
        'hidden_count' => count($hidden_words),
    ]);
}

// AJAX: unhide a recorder word/image for the current user
add_action('wp_ajax_ll_unhide_recording_word', 'll_unhide_recording_word_handler');
function ll_unhide_recording_word_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in.', 'll-tools-text-domain'));
    }
    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('You do not have permission to record audio.', 'll-tools-text-domain'), 403);
    }

    $user_id = get_current_user_id();
    $hide_key = ll_tools_sanitize_recording_hide_key($_POST['hide_key'] ?? '');
    $word_id = absint($_POST['word_id'] ?? 0);
    $image_id = absint($_POST['image_id'] ?? 0);
    $prompt_card_id = absint($_POST['prompt_card_id'] ?? 0);
    $title = sanitize_text_field((string) ($_POST['title'] ?? ''));

    if ($hide_key === '' && $word_id < 1 && $image_id < 1 && $prompt_card_id < 1 && $title === '') {
        wp_send_json_error(__('Missing hide key.', 'll-tools-text-domain'));
    }

    $hidden_words = ll_tools_remove_hidden_recording_word($user_id, $hide_key, $word_id, $image_id, $title, $prompt_card_id);

    wp_send_json_success([
        'hidden_words' => array_values($hidden_words),
        'hidden_count' => count($hidden_words),
    ]);
}

// AJAX: fetch desired recording types for a category (new-word preflight)
add_action('wp_ajax_ll_get_recording_types_for_category', 'll_get_recording_types_for_category_handler');

function ll_get_recording_types_for_category_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in.', 'll-tools-text-domain'));
    }

    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('You do not have permission to record audio.', 'll-tools-text-domain'));
    }

    $category_slug = sanitize_text_field($_POST['category'] ?? 'uncategorized');
    $posted_ids = ll_tools_get_recording_wordset_ids_from_request(false);
    if (empty($posted_ids)) {
        wp_send_json_error(__('No accessible recording word set was selected.', 'll-tools-text-domain'), 403);
    }
    $type_filters = ll_tools_get_recording_type_filters_from_request();
    $all_types = $type_filters['all_types'];
    if (empty($all_types)) {
        wp_send_json_error(__('No recording types are configured.', 'll-tools-text-domain'));
    }

    $category_term_id = 0;
    if (!empty($category_slug) && $category_slug !== 'uncategorized') {
        $category_term = ll_tools_recorder_resolve_category_term_for_wordsets($category_slug, $posted_ids, false);
        if ($category_term instanceof WP_Term && !is_wp_error($category_term)) {
            $category_term_id = (int) $category_term->term_id;
        }
    } elseif ($category_slug === 'uncategorized') {
        $maybe_uncat = get_term_by('slug', 'uncategorized', 'word-category');
        if ($maybe_uncat && !is_wp_error($maybe_uncat)) {
            $category_term_id = (int) $maybe_uncat->term_id;
        }
    }

    if ($category_term_id > 0 && function_exists('ll_tools_user_can_view_category')) {
        if (!ll_tools_user_can_view_category($category_term_id, get_current_user_id())) {
            wp_send_json_error(__('You do not have access to that category.', 'll-tools-text-domain'), 403);
        }
    }

    if ($category_term_id && function_exists('ll_tools_is_category_recording_disabled') && ll_tools_is_category_recording_disabled($category_term_id)) {
        wp_send_json_error(__('Recording is disabled for this category.', 'll-tools-text-domain'));
    }

    $desired_types = [];
    if ($category_term_id) {
        $desired_types = ll_tools_get_desired_recording_types_for_category($category_term_id);
    }
    if (empty($desired_types)) {
        $desired_types = ll_tools_get_uncategorized_desired_recording_types();
    }

    $filtered_types = $type_filters['filtered_types'];
    $filtered_types = ll_sort_recording_type_slugs(array_values(array_intersect($desired_types, $filtered_types)));

    if (empty($filtered_types)) {
        wp_send_json_error(__('No recording types are available for this category.', 'll-tools-text-domain'));
    }

    $dropdown_types = ll_build_recording_type_payload($filtered_types);

    wp_send_json_success([
        'recording_types' => $dropdown_types,
    ]);
}

// AJAX: prepare a new word (and optional category) for recording
add_action('wp_ajax_ll_prepare_new_word_recording', 'll_prepare_new_word_recording_handler');

/**
 * Reject preparation before a draft exists without changing legacy error data.
 *
 * Category setup may have happened already; the marker authorizes only an
 * explicit retry of draft preparation, never automatic mutation replay.
 */
function ll_tools_recorder_send_prepare_error($data, $status_code = null): void {
    wp_send_json([
        'success' => false,
        'data' => $data,
        'safe_to_retry' => true,
    ], $status_code);
}

function ll_prepare_new_word_recording_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();
    if (!is_user_logged_in() || !ll_tools_user_can_record()) {
        ll_tools_recorder_send_prepare_error(__('Forbidden.', 'll-tools-text-domain'), 403);
    }
    $config = ll_get_user_recording_config(get_current_user_id());
    if (empty($config['allow_new_words']) && !current_user_can('manage_options')) {
        ll_tools_recorder_send_prepare_error(__('New word recording is not enabled for your account.', 'll-tools-text-domain'), 403);
    }
    $context = ll_tools_recorder_prepare_begin($_POST);
    if (is_wp_error($context)) {
        ll_tools_recorder_send_protocol_error($context);
    }
    try {
        if (isset($context['response'])) {
            wp_send_json_success($context['response']);
        }
        $response = ll_tools_recorder_prepare_new_word_payload();
        if ($context) {
            $receipt = $context['receipt'];
            $receipt['state'] = 'complete';
            $receipt['response'] = $response;
            if (!ll_tools_recorder_prepare_receipt_write($context['key'], $receipt, $context['receipt'])) {
                ll_tools_recorder_send_protocol_error(ll_tools_recorder_protocol_error('recorder_receipt_unavailable',
                    __('New word creation could not be confirmed. Check for an existing draft before recording this word again.', 'll-tools-text-domain')));
            }
        }
        wp_send_json_success($response);
    } finally {
        ll_tools_recorder_mutation_unlock((string) ($context['lock'] ?? ''));
    }
}

function ll_tools_recorder_prepare_new_word_payload(): array {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        ll_tools_recorder_send_prepare_error(__('You must be logged in.', 'll-tools-text-domain'));
    }

    if (!ll_tools_user_can_record()) {
        ll_tools_recorder_send_prepare_error(__('You do not have permission to record audio.', 'll-tools-text-domain'));
    }

    $config = function_exists('ll_get_user_recording_config') ? ll_get_user_recording_config(get_current_user_id()) : [];
    $allow_new = is_array($config) && !empty($config['allow_new_words']);
    if (!$allow_new && !current_user_can('manage_options')) {
        ll_tools_recorder_send_prepare_error(__('New word recording is not enabled for your account.', 'll-tools-text-domain'));
    }

    $target_text_raw = sanitize_text_field($_POST['word_text_target'] ?? '');
    $target_text = ll_sanitize_word_title_text($target_text_raw);
    $translation_text = sanitize_text_field($_POST['word_text_translation'] ?? '');
    $translation_text = trim($translation_text);

    $category_slug = sanitize_text_field($_POST['category'] ?? 'uncategorized');
    $create_category = !empty($_POST['create_category']);
    $new_category_name = sanitize_text_field($_POST['new_category_name'] ?? '');

    $posted_ids = ll_tools_get_recording_wordset_ids_from_request();

    $type_filters = ll_tools_get_recording_type_filters_from_request();
    $all_types = $type_filters['all_types'];
    if (empty($all_types)) {
        ll_tools_recorder_send_prepare_error(__('No recording types are configured.', 'll-tools-text-domain'));
    }

    $category_term = null;
    $category_name = __('Uncategorized', 'll-tools-text-domain');
    $category_slug_value = 'uncategorized';
    $category_term_id = 0;
    $created_category = false;

    if ($create_category) {
        if ($new_category_name === '') {
            ll_tools_recorder_send_prepare_error(__('Missing new category name.', 'll-tools-text-domain'));
        }
        $target_wordset_id = (int) ($posted_ids[0] ?? 0);
        if (function_exists('ll_tools_create_or_get_wordset_category')) {
            $created = ll_tools_create_or_get_wordset_category($new_category_name, $target_wordset_id);
            if (is_wp_error($created)) {
                ll_tools_recorder_send_prepare_error(sprintf(
                    /* translators: %s: category creation error message */
                    __('Failed to create category: %s', 'll-tools-text-domain'),
                    $created->get_error_message()
                ));
            }
            $category_term_id = (int) $created;
            $created_category = ($category_term_id > 0);
        } else {
            $existing = term_exists($new_category_name, 'word-category');
            if (is_array($existing)) {
                $category_term_id = (int) $existing['term_id'];
            } elseif ($existing) {
                $category_term_id = (int) $existing;
            } else {
                $created = wp_insert_term($new_category_name, 'word-category');
                if (is_wp_error($created)) {
                    ll_tools_recorder_send_prepare_error(sprintf(
                        /* translators: %s: category creation error message */
                        __('Failed to create category: %s', 'll-tools-text-domain'),
                        $created->get_error_message()
                    ));
                }
                $category_term_id = (int) $created['term_id'];
                $created_category = true;
            }
        }

        if (!$created_category && $category_term_id > 0 && function_exists('ll_tools_user_can_view_category')) {
            if (!ll_tools_user_can_view_category($category_term_id, get_current_user_id())) {
                ll_tools_recorder_send_prepare_error(__('You do not have access to that category.', 'll-tools-text-domain'), 403);
            }
        }

        $selected_types = isset($_POST['new_category_types']) ? (array) $_POST['new_category_types'] : [];
        $selected_types = array_values(array_unique(array_filter(array_map('sanitize_text_field', $selected_types))));
        $selected_types = array_values(array_intersect($selected_types, $all_types));
        if (empty($selected_types)) {
            $selected_types = in_array('isolation', $all_types, true) ? ['isolation'] : array_slice($all_types, 0, 1);
        }
        $settings_result = ll_tools_run_vocab_lesson_category_settings_external_mutation(
            $category_term_id,
            static function () use ($category_term_id, $selected_types) {
                if (!ll_tools_write_verified_vocab_lesson_category_setting_meta(
                    $category_term_id,
                    'll_desired_recording_types',
                    $selected_types
                )) {
                    return ll_tools_vocab_lesson_category_settings_error(
                        'settings_write',
                        __('Unable to save category settings right now.', 'll-tools-text-domain'),
                        503,
                        ['retryable' => true]
                    );
                }
                return ['changed' => true];
            }
        );
        if (is_wp_error($settings_result)) {
            $error_data = $settings_result->get_error_data();
            $status = is_array($error_data) ? (int) ($error_data['status'] ?? 503) : 503;
            ll_tools_recorder_send_prepare_error([
                'message' => $settings_result->get_error_message(),
                'error' => ll_tools_get_vocab_lesson_category_settings_error_code($settings_result),
            ], max(400, min(599, $status)));
        }

        $category_term = get_term($category_term_id, 'word-category');
    } elseif (!empty($category_slug) && $category_slug !== 'uncategorized') {
        $category_term = ll_tools_recorder_resolve_category_term_for_wordsets($category_slug, $posted_ids, false);
    } elseif ($category_slug === 'uncategorized') {
        $maybe_uncat = get_term_by('slug', 'uncategorized', 'word-category');
        if ($maybe_uncat && !is_wp_error($maybe_uncat)) {
            $category_term = $maybe_uncat;
        }
    }

    if ($category_term && !is_wp_error($category_term)) {
        $category_term_id = (int) $category_term->term_id;
        $category_name = ll_tools_recorder_get_category_label($category_term, $posted_ids);
        $category_slug_value = $category_term->slug;
    }

    if ($category_term_id > 0 && function_exists('ll_tools_user_can_view_category')) {
        if (!ll_tools_user_can_view_category($category_term_id, get_current_user_id())) {
            ll_tools_recorder_send_prepare_error(__('You do not have access to that category.', 'll-tools-text-domain'), 403);
        }
    }

    if ($category_term_id && function_exists('ll_tools_is_category_recording_disabled') && ll_tools_is_category_recording_disabled($category_term_id)) {
        ll_tools_recorder_send_prepare_error(__('Recording is disabled for this category.', 'll-tools-text-domain'));
    }

    $desired_types = [];
    if ($category_term_id) {
        $desired_types = ll_tools_get_desired_recording_types_for_category($category_term_id);
    }
    if (empty($desired_types)) {
        $desired_types = ll_tools_get_uncategorized_desired_recording_types();
    }

    $filtered_types = ll_sort_recording_type_slugs(array_values(array_intersect($desired_types, $type_filters['filtered_types'])));

    if (empty($filtered_types)) {
        ll_tools_recorder_send_prepare_error(__('No recording types are available for this category.', 'll-tools-text-domain'));
    }

    $placeholder = sprintf(
        __('New word %s', 'll-tools-text-domain'),
        date_i18n('Y-m-d H:i', current_time('timestamp'))
    );
    $post_title = $target_text !== '' ? $target_text : $placeholder;

    $word_id = wp_insert_post([
        'post_title'  => $post_title,
        'post_type'   => 'words',
        'post_status' => 'draft',
    ]);

    if (is_wp_error($word_id) || !$word_id) {
        $err = is_wp_error($word_id) ? $word_id->get_error_message() : 'Unknown error';
        ll_tools_recorder_send_prepare_error(sprintf(
            /* translators: %s: word creation error */
            __('Failed to create word: %s', 'll-tools-text-domain'),
            $err
        ));
    }

    if ($category_term_id) {
        wp_set_object_terms($word_id, [$category_term_id], 'word-category');
    }

    if (!empty($posted_ids)) {
        wp_set_object_terms($word_id, array_map('intval', $posted_ids), 'wordset');
    }

    if ($target_text !== '' && function_exists('ll_tools_update_word_target_text')) {
        ll_tools_update_word_target_text((int) $word_id, $target_text, true);
    }
    if ($translation_text !== '') {
        if (function_exists('ll_tools_update_word_default_translation_text')) {
            ll_tools_update_word_default_translation_text((int) $word_id, $translation_text, true);
        } else {
            update_post_meta($word_id, 'word_translation', $translation_text);
        }
    }

    $display_text = $post_title;

    $dropdown_types = ll_build_recording_type_payload($filtered_types);

    $item = [
        'id'               => 0,
        'title'            => $display_text,
        'image_url'        => '',
        'category_name'    => $category_name,
        'category_slug'    => $category_slug_value,
        'word_id'          => (int) $word_id,
        'word_title'       => $display_text,
        'word_translation' => $translation_text !== '' ? $translation_text : '',
        'use_word_display' => true,
        'missing_types'    => ll_sort_recording_type_slugs($filtered_types),
        'existing_types'   => [],
        'prompt_types'     => ll_sort_recording_type_slugs($filtered_types),
        'my_existing_types'=> [],
        'is_text_only'     => true,
    ];

    $snapshot = ll_tools_recorder_word_text_snapshot((int) $word_id);
    if (is_wp_error($snapshot)) {
        ll_tools_recorder_send_protocol_error($snapshot);
    }
    $saved_categories = wp_get_object_terms((int) $word_id, 'word-category', ['fields' => 'ids']);
    $saved_wordsets = wp_get_object_terms((int) $word_id, 'wordset', ['fields' => 'ids']);
    if (is_wp_error($saved_categories) || is_wp_error($saved_wordsets)
        || ($category_term_id && !in_array($category_term_id, array_map('intval', $saved_categories), true))
        || array_diff(array_map('intval', $posted_ids), array_map('intval', $saved_wordsets))
        || ($target_text !== '' && $snapshot['word_text_target'] !== ll_tools_sanitize_word_target_text($target_text))
        || $snapshot['word_translation'] !== ll_tools_sanitize_word_translation_text($translation_text)) {
        ll_tools_recorder_send_protocol_error(ll_tools_recorder_protocol_error('recorder_preparation_incomplete',
            __('New word creation could not be confirmed. Check for an existing draft before recording this word again.', 'll-tools-text-domain')));
    }
    $item['word_text_target'] = $snapshot['word_text_target'];
    $item['word_text_translation'] = $snapshot['word_translation'];
    $item['word_translation'] = $snapshot['word_translation'];
    $item['text_revision'] = $snapshot['text_revision'];

    return [
        'word' => $item,
        'recording_types' => $dropdown_types,
        'category' => [
            'slug' => $category_slug_value,
            'name' => $category_name,
            'term_id' => $category_term_id,
        ],
    ];
}

/**
 * Normalize a language code for external APIs (AssemblyAI/DeepL).
 *
 * @param string $raw
 * @param string $case lower|upper
 * @return string
 */
function ll_tools_normalize_language_code($raw, $case = 'lower') {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }

    $raw = str_replace('_', '-', $raw);
    $raw = preg_replace('/[^A-Za-z\-]+/', '', $raw);
    if (strpos($raw, '-') !== false) {
        $parts = explode('-', $raw);
        $raw = $parts[0];
    }

    $raw_lower = strtolower($raw);
    if ($raw_lower === 'auto') {
        return 'auto';
    }

    $iso3_map = [
        'eng' => 'en',
        'tur' => 'tr',
        'deu' => 'de',
        'ger' => 'de',
        'fra' => 'fr',
        'fre' => 'fr',
        'spa' => 'es',
        'ita' => 'it',
        'por' => 'pt',
        'rus' => 'ru',
        'ara' => 'ar',
        'hin' => 'hi',
        'jpn' => 'ja',
        'kor' => 'ko',
        'zho' => 'zh',
        'cmn' => 'zh',
        'vie' => 'vi',
        'nld' => 'nl',
        'dut' => 'nl',
        'swe' => 'sv',
        'dan' => 'da',
        'fin' => 'fi',
        'nor' => 'no',
        'pol' => 'pl',
        'ces' => 'cs',
        'cze' => 'cs',
        'slk' => 'sk',
        'hun' => 'hu',
        'ron' => 'ro',
        'rum' => 'ro',
        'bul' => 'bg',
        'ukr' => 'uk',
        'heb' => 'he',
        'ind' => 'id',
        'msa' => 'ms',
        'tha' => 'th',
    ];

    if (strlen($raw_lower) === 3 && isset($iso3_map[$raw_lower])) {
        $raw_lower = $iso3_map[$raw_lower];
    }

    if (strlen($raw_lower) > 3) {
        return '';
    }

    return ($case === 'upper') ? strtoupper($raw_lower) : $raw_lower;
}

/**
 * Resolve a language code from labels, IDs, or taxonomy names.
 *
 * @param string $raw
 * @param string $case lower|upper
 * @return string
 */
function ll_tools_resolve_language_code_from_label($raw, $case = 'lower') {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }

    $normalized = ll_tools_normalize_language_code($raw, $case);
    if ($normalized !== '' && $normalized !== 'auto') {
        return $normalized;
    }

    $term = null;
    if (ctype_digit($raw)) {
        $term = get_term((int) $raw, 'language');
    }
    if (!$term || is_wp_error($term)) {
        $term = get_term_by('slug', sanitize_title($raw), 'language');
    }
    if (!$term || is_wp_error($term)) {
        $term = get_term_by('name', $raw, 'language');
    }
    if ($term && !is_wp_error($term)) {
        $normalized = ll_tools_normalize_language_code((string) $term->slug, $case);
        if ($normalized !== '') {
            return $normalized;
        }
    }

    $label_lookup = str_replace(['_', '-'], ' ', $raw);
    if (function_exists('remove_accents')) {
        $label_lookup = remove_accents($label_lookup);
    }
    $label_lookup = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', ' ', $label_lookup)));
    if ($label_lookup !== '') {
        $label_aliases = [
            'arabic' => 'ar',
            'azerbaijani' => 'az',
            'bosnian' => 'bs',
            'bulgarian' => 'bg',
            'catalan' => 'ca',
            'chinese' => 'zh',
            'chinese mandarin' => 'zh',
            'croatian' => 'hr',
            'czech' => 'cs',
            'danish' => 'da',
            'dutch' => 'nl',
            'english' => 'en',
            'english american' => 'en',
            'english british' => 'en',
            'estonian' => 'et',
            'finnish' => 'fi',
            'french' => 'fr',
            'german' => 'de',
            'greek' => 'el',
            'hebrew' => 'he',
            'hindi' => 'hi',
            'hungarian' => 'hu',
            'indonesian' => 'id',
            'italian' => 'it',
            'japanese' => 'ja',
            'korean' => 'ko',
            'malay' => 'ms',
            'mandarin' => 'zh',
            'norwegian' => 'no',
            'polish' => 'pl',
            'portuguese' => 'pt',
            'romanian' => 'ro',
            'russian' => 'ru',
            'slovak' => 'sk',
            'spanish' => 'es',
            'swedish' => 'sv',
            'tagalog' => 'tl',
            'thai' => 'th',
            'turkish' => 'tr',
            'turkce' => 'tr',
            'turkish turkiye turkcesi' => 'tr',
            'ukrainian' => 'uk',
            'urdu' => 'ur',
            'vietnamese' => 'vi',
            'zazaki' => 'zza',
            'zaza' => 'zza',
        ];

        if (isset($label_aliases[$label_lookup])) {
            return ll_tools_normalize_language_code($label_aliases[$label_lookup], $case);
        }
    }

    return '';
}

/**
 * Get the wordset language label for the current recording scope.
 *
 * @param array $wordset_ids
 * @return string
 */
function ll_tools_get_wordset_language_label($wordset_ids) {
    if (function_exists('ll_tools_get_wordset_target_language')) {
        return (string) ll_tools_get_wordset_target_language($wordset_ids);
    }

    return '';
}

/**
 * Resolve AssemblyAI language code from wordset or settings.
 *
 * @param array $wordset_ids
 * @return string
 */
function ll_tools_get_assemblyai_language_code($wordset_ids) {
    $raw = ll_tools_get_wordset_language_label($wordset_ids);

    $normalized = ll_tools_resolve_language_code_from_label($raw, 'lower');
    if ($normalized !== '' && $normalized !== 'auto' && strlen($normalized) !== 2) {
        $normalized = '';
    }
    if ($normalized === 'auto') {
        $normalized = '';
    }
    $normalized = apply_filters('ll_tools_assemblyai_language_code', $normalized, $raw, $wordset_ids);
    return $normalized;
}

/**
 * Resolve DeepL source/target language codes.
 *
 * @param array $wordset_ids
 * @return array [source, target]
 */
function ll_tools_get_deepl_language_codes($wordset_ids) {
    $source_raw = ll_tools_get_wordset_language_label($wordset_ids);
    if ($source_raw === '') {
        $source_raw = 'auto';
    }
    $target_raw = function_exists('ll_tools_get_wordset_translation_language')
        ? (string) ll_tools_get_wordset_translation_language($wordset_ids)
        : (string) get_option('ll_translation_language', '');

    $source = ll_tools_resolve_language_code_from_label($source_raw, 'upper');
    if ($source === 'AUTO') {
        $source = 'auto';
    }
    $target = ll_tools_resolve_language_code_from_label($target_raw, 'upper');

    return [$source, $target];
}

/**
 * Determine whether a word should store the target language in the title.
 *
 * @param int $word_id
 * @return bool
 */
function ll_tools_should_store_word_in_title($word_id, ?array $wordset_ids = null) {
    if ($wordset_ids === null && function_exists('ll_tools_get_post_wordset_ids')) {
        $wordset_ids = ll_tools_get_post_wordset_ids((int) $word_id);
    }

    $store_in_title = function_exists('ll_tools_get_wordset_title_language_role')
        ? (ll_tools_get_wordset_title_language_role((array) $wordset_ids) === 'target')
        : (get_option('ll_word_title_language_role', 'target') === 'target');
    $terms = wp_get_post_terms($word_id, 'word-category');
    if (!empty($terms) && !is_wp_error($terms) && function_exists('ll_tools_get_category_quiz_config')) {
        $cat_cfg = ll_tools_get_category_quiz_config($terms[0]);
        $opt_type = isset($cat_cfg['option_type']) ? (string) $cat_cfg['option_type'] : '';
        if ($opt_type === 'text_title') {
            $store_in_title = true;
        } elseif ((function_exists('ll_tools_quiz_option_type_uses_translation_label') && ll_tools_quiz_option_type_uses_translation_label($opt_type))
            || in_array($opt_type, ['image_text_translation', 'text_translation', 'text_audio'], true)
        ) {
            $store_in_title = false;
        }
    }
    return $store_in_title;
}

// AJAX: update word title/translation text after transcription/manual edits
add_action('wp_ajax_ll_update_new_word_text', 'll_update_new_word_text_handler');
function ll_update_new_word_text_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in.', 'll-tools-text-domain'));
    }

    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('Forbidden.', 'll-tools-text-domain'), 403);
    }

    $word_id = intval($_POST['word_id'] ?? 0);
    if (!$word_id) {
        wp_send_json_error(__('Missing word ID.', 'll-tools-text-domain'));
    }

    $word_post = get_post($word_id);
    if (!$word_post || $word_post->post_type !== 'words') {
        wp_send_json_error(__('Invalid word ID.', 'll-tools-text-domain'));
    }

    $current_user_id = get_current_user_id();
    $can_edit_word = current_user_can('edit_post', $word_id);
    $owns_word = ((int) $word_post->post_author === $current_user_id);
    if (!$can_edit_word && !$owns_word) {
        wp_send_json_error(__('Forbidden.', 'll-tools-text-domain'), 403);
    }

    $lock = ll_tools_recorder_mutation_lock('word:' . $word_id);
    if ($lock === '') {
        ll_tools_recorder_send_protocol_error(ll_tools_recorder_protocol_error('recorder_text_busy', __('Failed to update word text', 'll-tools-text-domain')));
    }
    try {
        $before = ll_tools_recorder_word_text_snapshot($word_id);
        if (is_wp_error($before)) {
            ll_tools_recorder_send_protocol_error($before);
        }
        if (array_key_exists('expected_text_revision', $_POST)
            && (!is_string($_POST['expected_text_revision'])
                || !hash_equals($before['text_revision'], $_POST['expected_text_revision']))) {
            wp_send_json_error([
                'code' => 'recorder_text_conflict',
                'message' => __('This word changed elsewhere. Review the saved text before choosing which changes to keep.', 'll-tools-text-domain'),
                'current' => $before,
            ], 409);
        }
        ll_tools_recorder_update_new_word_text_payload($word_id, $word_post, $before);
    } finally {
        ll_tools_recorder_mutation_unlock($lock);
    }
}

function ll_tools_recorder_update_new_word_text_payload(int $word_id, WP_Post $word_post, array $before): void {
    $target_text_raw = sanitize_text_field($_POST['word_text_target'] ?? '');
    $target_text = ll_sanitize_word_title_text($target_text_raw);
    $translation_text = sanitize_text_field($_POST['word_text_translation'] ?? '');
    $translation_text = trim($translation_text);
    $expected_target = ll_tools_sanitize_word_target_text($target_text);
    $expected_translation = ll_tools_sanitize_word_translation_text($translation_text);

    // The revision has already been checked under the word lock. Compare
    // stored values too, so matching display text does not skip legacy repair.
    $write_target = $target_text !== '' && ($before['word_text_target'] !== $expected_target
        || get_post_field('post_title', $word_id, 'raw') !== $expected_target
        || get_post_meta($word_id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, true) !== $expected_target);
    $has_translation = array_key_exists('word_text_translation', $_POST);
    $write_translation = $has_translation && ($write_target
        || $before['word_translation'] !== $expected_translation
        || !ll_tools_recorder_default_translation_matches_storage($word_id, $expected_translation));
    if (!$write_target && !$write_translation) {
        wp_send_json_success($before);
    }

    if ($write_target) {
        if (function_exists('ll_tools_update_word_target_text')) {
            // The caller holds the recorder word lock. Repair canonical metadata
            // without firing post-save hooks for an unchanged raw title.
            ll_tools_update_word_target_text($word_id, $target_text, (string) get_post_field('post_title', $word_id, 'raw') !== ll_tools_sanitize_word_target_text($target_text));
        } elseif ($target_text !== $word_post->post_title) {
            wp_update_post([
                'ID' => $word_id,
                'post_title' => $target_text,
            ]);
        }
    }

    if ($write_translation) {
        if (function_exists('ll_tools_update_word_default_translation_text')) {
            ll_tools_update_word_default_translation_text($word_id, $translation_text, true);
        } elseif ($translation_text === '') {
            delete_post_meta($word_id, 'word_translation');
        } else {
            update_post_meta($word_id, 'word_translation', $translation_text);
        }
    }

    $display_values = function_exists('ll_tools_word_grid_resolve_display_text')
        ? ll_tools_word_grid_resolve_display_text($word_id)
        : [
            'word_text' => (string) get_the_title($word_id),
            'translation_text' => (string) get_post_meta($word_id, 'word_translation', true),
            'store_in_title' => true,
        ];

    if (($target_text !== '' && (string) ($display_values['word_text'] ?? '') !== $expected_target)
        || ($has_translation && (string) ($display_values['translation_text'] ?? '') !== $expected_translation)) {
        wp_send_json_error(__('Failed to update word text', 'll-tools-text-domain'), 503);
    }

    $snapshot = ll_tools_recorder_word_text_snapshot($word_id);
    if (is_wp_error($snapshot)) {
        ll_tools_recorder_send_protocol_error($snapshot);
    }
    if (($target_text !== '' && $snapshot['word_text_target'] !== $expected_target)
        || ($has_translation && $snapshot['word_translation'] !== $expected_translation)) {
        wp_send_json_error(__('Failed to update word text', 'll-tools-text-domain'), 503);
    }
    wp_send_json_success($snapshot);
}

/**
 * Get recorder-assigned wordset IDs for a user (Audio Recorder role only).
 *
 * Returns an empty array when no explicit assignment is configured.
 *
 * @param int $user_id
 * @return int[]
 */
function ll_tools_get_assigned_recorder_wordset_ids_for_user($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return [];
    }

    $user = get_userdata($user_id);
    if (!$user) {
        return [];
    }
    if (!in_array('audio_recorder', (array) $user->roles, true)) {
        return [];
    }
    if (user_can($user, 'manage_options') || user_can($user, 'manage_wordsets')) {
        return [];
    }

    $config = function_exists('ll_get_user_recording_config')
        ? ll_get_user_recording_config($user_id)
        : get_user_meta($user_id, 'll_recording_config', true);
    if (!is_array($config)) {
        return [];
    }

    $configured_wordset_slug = sanitize_title((string) ($config['wordset'] ?? ''));
    if ($configured_wordset_slug === '') {
        return [];
    }

    $term = get_term_by('slug', $configured_wordset_slug, 'wordset');
    if (!$term || is_wp_error($term)) {
        return [];
    }

    $term_id = isset($term->term_id) ? (int) $term->term_id : 0;
    return ($term_id > 0) ? [$term_id] : [];
}

/**
 * Clamp recording wordset IDs to a user's assigned recorder scope (if any).
 *
 * @param array $wordset_ids
 * @param int   $user_id
 * @return int[]
 */
function ll_tools_filter_recording_wordset_ids_for_user($wordset_ids, $user_id = 0) {
    $filtered_ids = array_values(array_unique(array_filter(array_map('intval', (array) $wordset_ids), static function ($id) {
        return $id > 0;
    })));

    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        $user_id = get_current_user_id();
    }
    if ($user_id <= 0) {
        return $filtered_ids;
    }

    if (function_exists('ll_tools_get_recording_switchable_wordset_ids_for_user')) {
        $switchable_ids = ll_tools_get_recording_switchable_wordset_ids_for_user($user_id);
        if (!empty($switchable_ids)) {
            if (empty($filtered_ids)) {
                $primary_id = ll_tools_get_primary_recording_wordset_id_for_user($switchable_ids, $user_id);
                return $primary_id > 0 ? [$primary_id] : [];
            }

            $clamped = array_values(array_intersect($filtered_ids, $switchable_ids));
            if (empty($clamped)) {
                $primary_id = ll_tools_get_primary_recording_wordset_id_for_user($switchable_ids, $user_id);
                return $primary_id > 0 ? [$primary_id] : [];
            }

            return array_map('intval', $clamped);
        }
    }

    $assigned_ids = ll_tools_get_assigned_recorder_wordset_ids_for_user($user_id);
    if (empty($assigned_ids)) {
        return $filtered_ids;
    }

    if (empty($filtered_ids)) {
        return $assigned_ids;
    }

    $clamped = array_values(array_intersect($filtered_ids, $assigned_ids));
    if (empty($clamped)) {
        return $assigned_ids;
    }

    return array_map('intval', $clamped);
}

/**
 * Resolve wordset term IDs from recorder AJAX requests.
 *
 * @param bool $allow_default Whether an omitted scope may fall back to the default wordset.
 * @return int[]
 */
function ll_tools_get_recording_wordset_ids_from_request($allow_default = true) {
    $posted_ids = [];
    if (isset($_POST['wordset_ids'])) {
        $decoded = json_decode(stripslashes((string) $_POST['wordset_ids']), true);
        if (is_array($decoded)) {
            $posted_ids = array_map('intval', $decoded);
        }
    }

    $wordset_spec = sanitize_text_field($_POST['wordset'] ?? '');
    if (empty($posted_ids) && !$allow_default && $wordset_spec !== '' && function_exists('ll_raw_resolve_wordset_term_ids')) {
        $posted_ids = ll_raw_resolve_wordset_term_ids($wordset_spec);
    } elseif (empty($posted_ids) && $allow_default) {
        $posted_ids = ll_resolve_wordset_term_ids_or_default($wordset_spec);
    }

    $requested_ids = array_values(array_filter(array_map('intval', (array) $posted_ids), static function ($id) {
        return $id > 0;
    }));
    if (!$allow_default && empty($requested_ids)) {
        return [];
    }

    if (function_exists('ll_tools_filter_recording_wordset_ids_for_user')) {
        $posted_ids = ll_tools_filter_recording_wordset_ids_for_user($posted_ids, get_current_user_id());
    }

    if (!$allow_default) {
        $posted_ids = array_intersect((array) $posted_ids, $requested_ids);
    }

    return array_values(array_filter(array_map('intval', (array) $posted_ids), static function ($id) {
        return $id > 0;
    }));
}

/**
 * Convert a WP_Error to the recorder AJAX error format.
 *
 * @param WP_Error $error
 * @return void
 */
function ll_tools_send_recording_error($error) {
    if (is_wp_error($error)) {
        wp_send_json_error([
            'code' => (string) $error->get_error_code(),
            'message' => (string) $error->get_error_message(),
        ]);
    }

    wp_send_json_error([
        'code' => 'unknown_error',
        'message' => __('Unknown recorder error.', 'll-tools-text-domain'),
    ]);
}

/**
 * Build recorder response payload from AssemblyAI text and optional DeepL translation.
 *
 * @param string $raw_transcript
 * @param array  $posted_ids
 * @param string $language_code
 * @return array|WP_Error
 */
function ll_tools_prepare_transcription_response_data($raw_transcript, $posted_ids, $language_code = '') {
    $transcript = trim((string) $raw_transcript);
    if ($transcript !== '' && function_exists('ll_tools_normalize_transcript_case')) {
        $transcript = ll_tools_normalize_transcript_case($transcript, $posted_ids);
    }

    $transcript = sanitize_text_field($transcript);
    if ($transcript === '') {
        return new WP_Error('empty_transcript', __('No transcript text returned.', 'll-tools-text-domain'));
    }

    $trimmed = trim($transcript);
    $word_count = $trimmed === '' ? 0 : count(preg_split('/\s+/', $trimmed));
    if ($word_count > 0 && $word_count <= 3) {
        $transcript = preg_replace('/\.\s*$/', '', $trimmed);
    }

    $translation = '';
    $source_lang = '';
    $target_lang = '';
    $has_deepl = ((string) get_option('ll_deepl_api_key') !== '');
    if ($has_deepl && function_exists('translate_with_deepl')) {
        [$source_lang, $target_lang] = ll_tools_get_deepl_language_codes($posted_ids);
        if ($target_lang !== '') {
            $translated = translate_with_deepl($transcript, $target_lang, $source_lang);
            if ($translated !== null) {
                $translation = sanitize_text_field($translated);
            }
        }
    }

    return [
        'transcript'      => $transcript,
        'translation'     => $translation,
        'source_language' => $source_lang,
        'target_language' => $target_lang,
        'language_code'   => $language_code,
    ];
}

// AJAX: start transcription with AssemblyAI, optionally translate via DeepL
add_action('wp_ajax_ll_transcribe_recording', 'll_transcribe_recording_handler');
function ll_transcribe_recording_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in.', 'll-tools-text-domain'));
    }

    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('Forbidden.', 'll-tools-text-domain'), 403);
    }

    if (empty($_FILES['audio'])) {
        wp_send_json_error(__('Missing audio file.', 'll-tools-text-domain'));
    }

    $upload_validation = ll_tools_validate_recording_upload_file((array) $_FILES['audio']);
    if (empty($upload_validation['valid'])) {
        $status = max(400, (int) ($upload_validation['status'] ?? 400));
        $message = (string) ($upload_validation['error'] ?? '');
        if ($message === '') {
            $message = __('Invalid audio upload.', 'll-tools-text-domain');
        }
        wp_send_json_error($message, $status);
    }

    $posted_ids = ll_tools_get_recording_wordset_ids_from_request();
    $language_code = ll_tools_get_assemblyai_language_code($posted_ids);

    if (!function_exists('ll_tools_assemblyai_start_transcription') || !function_exists('ll_tools_assemblyai_get_transcript')) {
        wp_send_json_error(__('AssemblyAI integration not available.', 'll-tools-text-domain'));
    }

    $transcript_id = ll_tools_assemblyai_start_transcription($_FILES['audio']['tmp_name'], $language_code);
    if (is_wp_error($transcript_id)) {
        ll_tools_send_recording_error($transcript_id);
    }

    $status = ll_tools_assemblyai_get_transcript($transcript_id);
    if (is_wp_error($status)) {
        ll_tools_send_recording_error($status);
    }

    $state = isset($status['status']) ? (string) $status['status'] : '';
    if ($state === 'completed') {
        $payload = ll_tools_prepare_transcription_response_data($status['text'] ?? '', $posted_ids, $language_code);
        if (is_wp_error($payload)) {
            ll_tools_send_recording_error($payload);
        }

        $payload['pending'] = false;
        $payload['transcript_id'] = (string) $transcript_id;
        $payload['status'] = 'completed';
        wp_send_json_success($payload);
    }

    if ($state === 'error') {
        $message = isset($status['error']) ? (string) $status['error'] : __('AssemblyAI transcription failed.', 'll-tools-text-domain');
        wp_send_json_error([
            'code' => 'transcript_error',
            'message' => $message,
        ]);
    }

    wp_send_json_success([
        'pending'         => true,
        'transcript_id'   => (string) $transcript_id,
        'status'          => ($state !== '' ? $state : 'processing'),
        'language_code'   => $language_code,
    ]);
}

// AJAX: poll AssemblyAI transcript status for recorder flow
add_action('wp_ajax_ll_transcribe_recording_status', 'll_transcribe_recording_status_handler');
function ll_transcribe_recording_status_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in.', 'll-tools-text-domain'));
    }

    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('Forbidden.', 'll-tools-text-domain'), 403);
    }

    $transcript_id = sanitize_text_field($_POST['transcript_id'] ?? '');
    if ($transcript_id === '') {
        wp_send_json_error(__('Missing transcript ID.', 'll-tools-text-domain'));
    }

    if (!function_exists('ll_tools_assemblyai_get_transcript')) {
        wp_send_json_error(__('AssemblyAI integration not available.', 'll-tools-text-domain'));
    }

    $posted_ids = ll_tools_get_recording_wordset_ids_from_request();
    $language_code = ll_tools_get_assemblyai_language_code($posted_ids);
    $status = ll_tools_assemblyai_get_transcript($transcript_id);
    if (is_wp_error($status)) {
        ll_tools_send_recording_error($status);
    }

    $state = isset($status['status']) ? (string) $status['status'] : '';
    if ($state === 'completed') {
        $payload = ll_tools_prepare_transcription_response_data($status['text'] ?? '', $posted_ids, $language_code);
        if (is_wp_error($payload)) {
            ll_tools_send_recording_error($payload);
        }

        $payload['pending'] = false;
        $payload['transcript_id'] = $transcript_id;
        $payload['status'] = 'completed';
        wp_send_json_success($payload);
    }

    if ($state === 'error') {
        $message = isset($status['error']) ? (string) $status['error'] : __('AssemblyAI transcription failed.', 'll-tools-text-domain');
        wp_send_json_error([
            'code' => 'transcript_error',
            'message' => $message,
        ]);
    }

    wp_send_json_success([
        'pending'       => true,
        'transcript_id' => $transcript_id,
        'status'        => ($state !== '' ? $state : 'processing'),
        'language_code' => $language_code,
    ]);
}

// AJAX: translate text via DeepL (manual fallback)
add_action('wp_ajax_ll_translate_recording_text', 'll_translate_recording_text_handler');
function ll_translate_recording_text_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in.', 'll-tools-text-domain'));
    }

    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('Forbidden.', 'll-tools-text-domain'), 403);
    }

    $text = sanitize_text_field($_POST['text'] ?? '');
    if ($text === '') {
        wp_send_json_error(__('Missing text.', 'll-tools-text-domain'));
    }

    $has_deepl = ((string) get_option('ll_deepl_api_key') !== '');
    if (!$has_deepl || !function_exists('translate_with_deepl')) {
        wp_send_json_error([
            'code' => 'missing_key',
            'message' => __('DeepL API key not configured.', 'll-tools-text-domain'),
        ]);
    }

    $posted_ids = ll_tools_get_recording_wordset_ids_from_request();

    [$source_lang, $target_lang] = ll_tools_get_deepl_language_codes($posted_ids);
    if ($target_lang === '') {
        wp_send_json_error(__('Translation language is not configured.', 'll-tools-text-domain'));
    }

    $translated = translate_with_deepl($text, $target_lang, $source_lang);
    if ($translated === null) {
        wp_send_json_error(__('Translation failed.', 'll-tools-text-domain'));
    }

    wp_send_json_success([
        'translation'     => sanitize_text_field($translated),
        'source_language' => $source_lang,
        'target_language' => $target_lang,
    ]);
}

/**
 * Resolve a recorder read without creating a draft, attaching an image or
 * normalizing categories. A request can arrive before the upload even starts.
 */
function ll_tools_recorder_lookup_existing_request_word(array $wordset_ids): int {
    $image_id = (int) ($_POST['image_id'] ?? 0);
    $word_id = (int) ($_POST['word_id'] ?? 0);
    $user_id = get_current_user_id();
    if ($image_id) {
        $image_post = get_post($image_id);
        if (!$image_post || $image_post->post_type !== 'word_images') {
            wp_send_json_error(__('Invalid image ID.', 'll-tools-text-domain'));
        }
        if (!ll_tools_recorder_resolve_accessible_category_context(0, $image_id, $user_id, $wordset_ids)) {
            wp_send_json_error(__('You do not have access to that category.', 'll-tools-text-domain'), 403);
        }
        if ($word_id && !ll_tools_recorder_word_matches_image_request($word_id, $image_id, $wordset_ids, true)) {
            return 0;
        }
        if (!$word_id) {
            $match = ll_find_or_create_word_for_image($image_id, $image_post, $wordset_ids, true);
            if (is_wp_error($match)) {
                wp_send_json_error($match->get_error_message());
            }
            $word_id = (int) $match;
        }
    } elseif (!$word_id) {
        $title = ll_sanitize_word_title_text(sanitize_text_field($_POST['word_title'] ?? ''));
        if ($title === '') {
            wp_send_json_error(__('Missing image_id or word_id.', 'll-tools-text-domain'));
        }
        $match = ll_tools_find_existing_word_post_by_title_in_wordsets($title, $wordset_ids);
        $word_id = (int) ($match->ID ?? 0);
    }

    if ($word_id) {
        if (get_post_type($word_id) !== 'words') {
            wp_send_json_error(__('Invalid word ID.', 'll-tools-text-domain'));
        }
        if (!ll_tools_recorder_resolve_accessible_category_context($word_id, 0, $user_id, $wordset_ids)) {
            wp_send_json_error(__('You do not have access to that category.', 'll-tools-text-domain'), 403);
        }
    }
    return $word_id;
}

// AJAX: confirm the uploaded bytes after a lost response. An earlier take
// of the same type is never proof that this one was saved.
add_action('wp_ajax_ll_verify_recording', 'll_verify_recording_handler');

function ll_verify_recording_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in to verify recordings.', 'll-tools-text-domain'));
    }
    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('You do not have permission to verify recordings.', 'll-tools-text-domain'), 403);
    }

    $prompt_card_id = absint($_POST['prompt_card_id'] ?? 0);
    $recording_type = sanitize_text_field($_POST['recording_type'] ?? '');
    $wordset_ids = ll_tools_get_recording_wordset_ids_from_request();
    $user_id = get_current_user_id();
    $upload_sha1 = $_POST['upload_sha1'] ?? '';
    if (!is_string($upload_sha1) || !preg_match('/^[a-f0-9]{40}$/D', $upload_sha1) || $recording_type === '') {
        wp_send_json_success(['found_audio_post_id' => 0]);
    }

    if ($prompt_card_id > 0) {
        $category = sanitize_title((string) ($_POST['category_slug'] ?? ($_POST['active_category'] ?? '')));
        if (!ll_tools_prompt_card_audio_recording_is_accessible($prompt_card_id, $wordset_ids, $user_id, $category)) {
            wp_send_json_error(__('You do not have access to that prompt card.', 'll-tools-text-domain'), 403);
        }

        $attachment_id = ll_tools_recorder_prompt_upload_status($prompt_card_id, $user_id, $upload_sha1)['matching_attachment_id'];
        if (!$attachment_id || $recording_type !== ll_tools_prompt_audio_recording_type_slug()) {
            wp_send_json_success(['found_audio_post_id' => 0]);
        }

        wp_send_json_success([
            'found_audio_post_id' => $attachment_id,
            'attachment_id'       => $attachment_id,
            'prompt_card_id'      => $prompt_card_id,
            'recording_type'      => $recording_type,
            'upload_sha1'         => $upload_sha1,
            'remaining_types'     => [],
        ]);
    }

    $word_id = ll_tools_recorder_lookup_existing_request_word($wordset_ids);
    if (!$word_id) {
        wp_send_json_success(['found_audio_post_id' => 0]);
    }

    // A new upload already has its fingerprint. Do not read files or backfill
    // metadata for older recordings during a verification request.
    $matched = get_posts([
        'post_type'      => 'word_audio',
        'post_status'    => ['draft', 'pending', 'publish', 'private', 'inherit'],
        'perm'           => 'any',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'post_parent'    => $word_id,
        'author'         => $user_id,
        'tax_query'      => [[
            'taxonomy' => 'recording_type',
            'field'    => 'slug',
            'terms'    => [$recording_type],
        ]],
        'meta_query'     => [
            ['key' => ll_tools_get_recording_upload_sha1_meta_key(), 'value' => $upload_sha1],
            ['key' => 'speaker_user_id', 'value' => $user_id],
        ],
    ]);
    if (!$matched) {
        wp_send_json_success(['found_audio_post_id' => 0]);
    }

    $filtered_types = ll_tools_get_recording_type_filters_from_request()['filtered_types'];
    wp_send_json_success([
        'found_audio_post_id' => (int) $matched[0],
        'word_id'             => $word_id,
        'recording_type'      => $recording_type,
        'upload_sha1'         => $upload_sha1,
        'remaining_types'     => ll_tools_get_recorder_remaining_recording_types($word_id, $filtered_types, $user_id),
    ]);
}

/**
 * Return the earliest-created wordset term_id (approximate via lowest term_id).
 */
function ll_get_default_wordset_term_id() {
    $terms = get_terms([
        'taxonomy'   => 'wordset',
        'hide_empty' => false,
        'orderby'    => 'id',   // lowest term_id first
        'order'      => 'ASC',
        'number'     => 1,
    ]);
    if (!is_wp_error($terms) && !empty($terms)) {
        return (int) $terms[0]->term_id;
    }
    return 0;
}

/**
 * Resolve explicit wordset spec to term IDs, otherwise fall back to default wordset.
 */
function ll_resolve_wordset_term_ids_or_default($wordset_spec) {
    $ids = [];
    if (!empty($wordset_spec) && function_exists('ll_raw_resolve_wordset_term_ids')) {
        $ids = ll_raw_resolve_wordset_term_ids($wordset_spec);
    }
    if (empty($ids)) {
        $default_id = ll_get_default_wordset_term_id();
        if ($default_id) {
            $ids = [$default_id];
        }
    }
    return array_map('intval', $ids);
}

function ll_tools_prompt_audio_recording_type_slug(): string {
    return 'prompt';
}

function ll_tools_recording_type_filters_allow_prompt_audio(string $include_types_csv = '', string $exclude_types_csv = ''): bool {
    $prompt_slug = ll_tools_prompt_audio_recording_type_slug();
    $include_types = $include_types_csv !== ''
        ? array_values(array_filter(array_map('sanitize_title', array_map('trim', explode(',', $include_types_csv)))))
        : [];
    $exclude_types = $exclude_types_csv !== ''
        ? array_values(array_filter(array_map('sanitize_title', array_map('trim', explode(',', $exclude_types_csv)))))
        : [];

    if (!empty($include_types) && !in_array($prompt_slug, $include_types, true)) {
        return false;
    }

    return !in_array($prompt_slug, $exclude_types, true);
}

function ll_tools_prompt_card_matches_recording_wordsets(int $prompt_card_id, array $wordset_term_ids, ?bool &$complete = null): bool {
    global $wpdb;

    $complete = true;
    $wordset_term_ids = ll_tools_recorder_normalize_wordset_ids($wordset_term_ids);
    if (empty($wordset_term_ids)) {
        return true;
    }

    $wpdb->last_error = '';
    $assigned_wordset_terms = get_the_terms($prompt_card_id, 'wordset');
    if ($wpdb->last_error !== '' || is_wp_error($assigned_wordset_terms)) {
        $complete = false;
        return false;
    }
    if (empty($assigned_wordset_terms)) {
        return false;
    }

    $assigned_wordset_ids = array_map(static function (WP_Term $term): int {
        return (int) $term->term_id;
    }, array_values(array_filter((array) $assigned_wordset_terms, static function ($term): bool {
        return $term instanceof WP_Term && !is_wp_error($term);
    })));

    return !empty(array_intersect($wordset_term_ids, $assigned_wordset_ids));
}

function ll_tools_prompt_card_recorder_category_context(int $prompt_card_id, array $wordset_term_ids = [], int $user_id = 0, string $requested_category_slug = '', ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $user_id = $user_id > 0 ? $user_id : (int) get_current_user_id();
    $wordset_term_ids = ll_tools_recorder_normalize_wordset_ids($wordset_term_ids);
    $requested_category_slug = sanitize_title($requested_category_slug);
    $is_uncategorized_request = ($requested_category_slug === 'uncategorized');
    $uncategorized_label = __('Uncategorized', 'll-tools-text-domain');

    $active_category_term = null;
    if ($requested_category_slug !== '' && !$is_uncategorized_request) {
        $resolve_complete = true;
        $maybe_active = ll_tools_recorder_resolve_category_term_for_wordsets($requested_category_slug, $wordset_term_ids, false, $resolve_complete);
        if (!$resolve_complete) {
            $complete = false;
            return [];
        }
        if ($maybe_active instanceof WP_Term && !is_wp_error($maybe_active)) {
            $active_category_term = $maybe_active;
        }
        if (!($active_category_term instanceof WP_Term) || is_wp_error($active_category_term)) {
            return [];
        }
        if (function_exists('ll_tools_user_can_view_category')) {
            $wpdb->last_error = '';
            $can_view_active = ll_tools_user_can_view_category($active_category_term, $user_id);
            if ($wpdb->last_error !== '') {
                $complete = false;
                return [];
            }
            if (!$can_view_active) {
                return [];
            }
        }
    }

    $wpdb->last_error = '';
    $terms = get_the_terms($prompt_card_id, 'word-category');
    if ($wpdb->last_error !== '' || is_wp_error($terms)) {
        $complete = false;
        return [];
    }
    if ($terms === false) {
        $terms = [];
    }
    $remap_complete = true;
    $terms = ll_tools_recorder_remap_category_terms_for_wordsets((array) $terms, $wordset_term_ids, false, $remap_complete);
    if (!$remap_complete) {
        $complete = false;
        return [];
    }

    if ($is_uncategorized_request) {
        if (!empty($terms)) {
            return [];
        }
        return [
            'term_id' => 0,
            'slug' => 'uncategorized',
            'name' => $uncategorized_label,
            'term' => null,
            'is_uncategorized' => true,
        ];
    }

    if ($active_category_term instanceof WP_Term && !is_wp_error($active_category_term)) {
        foreach ($terms as $term) {
            if ($term instanceof WP_Term && !is_wp_error($term) && (int) $term->term_id === (int) $active_category_term->term_id) {
                return [
                    'term_id' => (int) $active_category_term->term_id,
                    'slug' => (string) $active_category_term->slug,
                    'name' => ll_tools_recorder_get_category_label($active_category_term, $wordset_term_ids, $complete),
                    'term' => $active_category_term,
                    'is_uncategorized' => false,
                ];
            }
        }
        return [];
    }

    if (empty($terms)) {
        return [
            'term_id' => 0,
            'slug' => 'uncategorized',
            'name' => $uncategorized_label,
            'term' => null,
            'is_uncategorized' => true,
        ];
    }

    $viewable_terms = [];
    foreach ($terms as $term) {
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        if (function_exists('ll_tools_user_can_view_category')) {
            $wpdb->last_error = '';
            $can_view_term = ll_tools_user_can_view_category($term, $user_id);
            if ($wpdb->last_error !== '') {
                $complete = false;
                return [];
            }
            if (!$can_view_term) {
                continue;
            }
        }
        $viewable_terms[] = $term;
    }
    if (empty($viewable_terms)) {
        return [];
    }

    $category_labels = [];
    foreach ($viewable_terms as $viewable_term) {
        $label_complete = true;
        $category_labels[(int) $viewable_term->term_id] = ll_tools_recorder_get_category_label($viewable_term, $wordset_term_ids, $label_complete);
        if (!$label_complete) {
            $complete = false;
            return [];
        }
    }

    usort($viewable_terms, static function (WP_Term $left, WP_Term $right) use ($category_labels): int {
        $left_label = (string) ($category_labels[(int) $left->term_id] ?? $left->name);
        $right_label = (string) ($category_labels[(int) $right->term_id] ?? $right->name);

        if (function_exists('ll_tools_locale_compare_strings')) {
            $cmp = ll_tools_locale_compare_strings($left_label, $right_label);
        } else {
            $cmp = strnatcasecmp($left_label, $right_label);
        }

        return $cmp !== 0 ? $cmp : (((int) $left->term_id) <=> ((int) $right->term_id));
    });

    $term = $viewable_terms[0];
    if (!($term instanceof WP_Term) || is_wp_error($term)) {
        return [];
    }

    return [
        'term_id' => (int) $term->term_id,
        'slug' => (string) $term->slug,
        'name' => (string) ($category_labels[(int) $term->term_id] ?? $term->name),
        'term' => $term,
        'is_uncategorized' => false,
    ];
}

/**
 * Resolve a bounded batch of legacy missing-audio titles to word posts.
 *
 * The historical implementation performed one exact-title query per option
 * entry. Focused recorder pages call this set-based resolver once per bounded
 * raw batch instead.
 *
 * @param string[] $titles
 * @param int[]    $wordset_term_ids
 * @param bool     $complete Completeness output for the title-map query.
 * @return array<string,int> Word post IDs keyed by the requested title.
 */
function ll_tools_recorder_get_legacy_missing_audio_word_map(array $titles, array $wordset_term_ids = [], bool &$complete = true): array {
    global $wpdb;

    $complete = true;

    $titles = array_values(array_unique(array_filter(array_map(static function ($title): string {
        return sanitize_text_field((string) $title);
    }, $titles), static function (string $title): bool {
        return $title !== '';
    })));
    $wordset_term_ids = ll_tools_recorder_normalize_wordset_ids($wordset_term_ids);
    if (empty($titles)) {
        return [];
    }

    $title_placeholders = implode(',', array_fill(0, count($titles), '%s'));
    if (!empty($wordset_term_ids)) {
        $wordset_placeholders = implode(',', array_fill(0, count($wordset_term_ids), '%d'));
        $sql = "SELECT DISTINCT p.ID, p.post_title, tt.term_id
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
                INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                WHERE p.post_type = 'words'
                  AND p.post_status NOT IN ('trash', 'auto-draft')
                  AND tt.taxonomy = 'wordset'
                  AND tt.term_id IN ({$wordset_placeholders})
                  AND p.post_title IN ({$title_placeholders})
                ORDER BY p.ID ASC";
        $query_args = array_merge($wordset_term_ids, $titles);
    } else {
        $sql = "SELECT p.ID, p.post_title, 0 AS term_id
                FROM {$wpdb->posts} p
                WHERE p.post_type = 'words'
                  AND p.post_status IN ('publish', 'draft', 'pending', 'private')
                  AND p.post_title IN ({$title_placeholders})
                ORDER BY p.ID ASC";
        $query_args = $titles;
    }

    $prepared_sql = $wpdb->prepare($sql, $query_args);
    if (!is_string($prepared_sql) || $prepared_sql === '') {
        $complete = false;
        return [];
    }

    $wpdb->last_error = '';
    $rows = $wpdb->get_results($prepared_sql, ARRAY_A);
    if ($wpdb->last_error !== '' || !is_array($rows)) {
        $complete = false;
        return [];
    }
    if (empty($rows)) {
        return [];
    }

    $wordset_priority = array_flip($wordset_term_ids);
    usort($rows, static function (array $left, array $right) use ($wordset_priority): int {
        $left_priority = (int) ($wordset_priority[(int) ($left['term_id'] ?? 0)] ?? PHP_INT_MAX);
        $right_priority = (int) ($wordset_priority[(int) ($right['term_id'] ?? 0)] ?? PHP_INT_MAX);
        if ($left_priority !== $right_priority) {
            return $left_priority <=> $right_priority;
        }

        return ((int) ($left['ID'] ?? 0)) <=> ((int) ($right['ID'] ?? 0));
    });

    $casefold = static function (string $title): string {
        return function_exists('mb_strtolower') ? mb_strtolower($title, 'UTF-8') : strtolower($title);
    };
    $requested_exact = array_fill_keys($titles, true);
    $requested_by_fold = [];
    foreach ($titles as $title) {
        $requested_by_fold[$casefold($title)][] = $title;
    }

    $word_id_by_title = [];
    foreach ($rows as $row) {
        $word_id = (int) ($row['ID'] ?? 0);
        $post_title = sanitize_text_field((string) ($row['post_title'] ?? ''));
        if ($word_id <= 0 || $post_title === '') {
            continue;
        }

        if (isset($requested_exact[$post_title])) {
            $requested_title = $post_title;
        } else {
            $folded_matches = (array) ($requested_by_fold[$casefold($post_title)] ?? []);
            $requested_title = !empty($folded_matches) ? (string) $folded_matches[0] : '';
        }
        if ($requested_title === '' || isset($word_id_by_title[$requested_title])) {
            continue;
        }

        $word_id_by_title[$requested_title] = $word_id;
    }

    return $word_id_by_title;
}

/**
 * Page the global legacy [word_audio] missing-instance cache in bounded scans.
 *
 * Offset is measured in eligible recorder rows, while cursor raw_offset makes
 * a hard-cap truncation resumable without rescanning prior option entries.
 * The source/scope fingerprint prevents a stale cursor from being applied
 * after the option or recorder filters change.
 * Wordset-isolated queues ignore this site-wide source without hydrating it;
 * the canonical word/image/prompt sources are authoritative in that mode.
 *
 * @return array{items:array<int,array<string,mixed>>,cursor:array{fingerprint:string,raw_offset:int,eligible_seen:int},complete:bool,truncated:bool,has_more:bool,eligible_seen:int,raw_scanned:int}
 */
function ll_tools_get_legacy_missing_audio_instances_page($category_slug = '', $wordset_term_ids = [], $include_types_csv = '', $exclude_types_csv = '', $include_hidden = false, $user_id = 0, array $options = []): array {
    global $wpdb;

    $default_limit = function_exists('ll_tools_recorder_get_category_queue_page_size')
        ? ll_tools_recorder_get_category_queue_page_size()
        : 40;
    $limit = isset($options['limit'])
        ? max(1, min(100, absint($options['limit'])))
        : max(1, min(100, (int) $default_limit));
    $collect_limit = array_key_exists('collect_limit', $options)
        ? max(0, min(100, absint($options['collect_limit'])))
        : $limit;
    $continue_after_limit = !empty($options['continue_after_limit']);
    $eligible_offset = isset($options['offset']) ? max(0, absint($options['offset'])) : 0;
    $wordset_term_ids = ll_tools_recorder_normalize_wordset_ids((array) $wordset_term_ids);
    $category_slug = sanitize_title((string) $category_slug);
    $current_uid = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    $legacy_source_disabled = !empty($wordset_term_ids)
        && function_exists('ll_tools_is_wordset_isolation_enabled')
        && ll_tools_is_wordset_isolation_enabled();
    $missing_audio_instances = !$legacy_source_disabled
        && ($category_slug === '' || $category_slug === 'uncategorized')
        ? get_option('ll_missing_audio_instances', [])
        : [];
    $missing_audio_instances = is_array($missing_audio_instances) ? $missing_audio_instances : [];

    $fingerprint = hash('sha256', maybe_serialize([
        'schema' => 1,
        'source' => $missing_audio_instances,
        'category' => $category_slug,
        'wordsets' => $wordset_term_ids,
        'include_types' => (string) $include_types_csv,
        'exclude_types' => (string) $exclude_types_csv,
        'include_hidden' => (bool) $include_hidden,
        'user_id' => $current_uid,
    ]));
    $cursor = is_array($options['cursor'] ?? null) ? $options['cursor'] : [];
    $cursor_is_current = isset($cursor['fingerprint']) && hash_equals($fingerprint, (string) $cursor['fingerprint']);
    $raw_offset = $cursor_is_current ? max(0, (int) ($cursor['raw_offset'] ?? 0)) : 0;
    $eligible_seen = $cursor_is_current ? max(0, (int) ($cursor['eligible_seen'] ?? 0)) : 0;
    $empty_result = static function (bool $complete = true) use ($fingerprint, $raw_offset, $eligible_seen): array {
        return [
            'items' => [],
            'cursor' => [
                'fingerprint' => $fingerprint,
                'raw_offset' => $raw_offset,
                'eligible_seen' => $eligible_seen,
            ],
            'complete' => $complete,
            'truncated' => !$complete,
            'has_more' => !$complete,
            'eligible_seen' => $eligible_seen,
            'raw_scanned' => 0,
        ];
    };

    if ($legacy_source_disabled || ($category_slug !== '' && $category_slug !== 'uncategorized') || empty($missing_audio_instances)) {
        return $empty_result();
    }

    $wpdb->last_error = '';
    $all_types = get_terms([
        'taxonomy' => 'recording_type',
        'hide_empty' => false,
        'fields' => 'slugs',
    ]);
    if (is_wp_error($all_types) || $wpdb->last_error !== '') {
        return $empty_result(false);
    }
    if (empty($all_types)) {
        return $empty_result();
    }

    $include_types = !empty($include_types_csv) ? array_map('trim', explode(',', (string) $include_types_csv)) : [];
    $exclude_types = !empty($exclude_types_csv) ? array_map('trim', explode(',', (string) $exclude_types_csv)) : [];
    $filtered_types = (array) $all_types;
    if (!empty($include_types)) {
        $filtered_types = array_values(array_intersect($filtered_types, $include_types));
    } elseif (!empty($exclude_types)) {
        $filtered_types = array_values(array_diff($filtered_types, $exclude_types));
    }
    $uncategorized_types = ll_sort_recording_type_slugs(ll_tools_get_uncategorized_desired_recording_types());
    $types_for_missing = ll_sort_recording_type_slugs(array_values(array_intersect($uncategorized_types, $filtered_types)));
    if (empty($types_for_missing)) {
        return $empty_result();
    }

    $batch_size = (int) apply_filters('ll_tools_recorder_legacy_missing_audio_scan_batch_size', 80, $wordset_term_ids);
    $batch_size = max(1, min(250, $batch_size));
    $hard_cap = (int) apply_filters('ll_tools_recorder_legacy_missing_audio_scan_hard_cap', 1200, $wordset_term_ids);
    $hard_cap = max($batch_size, min(5000, $hard_cap));
    if (array_key_exists('raw_scan_limit', $options)) {
        $hard_cap = max(1, min(5000, absint($options['raw_scan_limit'])));
    }
    $hidden_lookup = !$include_hidden ? ll_tools_get_hidden_recording_word_lookup($current_uid) : [];
    $uncategorized_label = __('Uncategorized', 'll-tools-text-domain');
    $main_types = ll_tools_get_main_recording_types();
    $types_equal_main = empty(array_diff($types_for_missing, $main_types))
        && empty(array_diff($main_types, $types_for_missing));
    $items = [];
    $raw_scanned = 0;
    $source_count = count($missing_audio_instances);
    $source_exhausted = ($raw_offset >= $source_count);
    $source_read_complete = true;
    $stopped_before_extra = false;

    while ($raw_scanned < $hard_cap && !$source_exhausted && !$stopped_before_extra) {
        $query_limit = min($batch_size, $hard_cap - $raw_scanned);
        $raw_batch = array_slice($missing_audio_instances, $raw_offset, $query_limit, true);
        if (empty($raw_batch)) {
            $source_exhausted = true;
            break;
        }

        $batch_titles = [];
        foreach ($raw_batch as $missing_word => $_source_post_id) {
            $word_title = sanitize_text_field((string) $missing_word);
            if ($word_title !== '') {
                $batch_titles[] = $word_title;
            }
        }
        $word_map_complete = true;
        $word_id_by_title = ll_tools_recorder_get_legacy_missing_audio_word_map(
            $batch_titles,
            $wordset_term_ids,
            $word_map_complete
        );
        if (!$word_map_complete) {
            $source_read_complete = false;
            break;
        }
        $batch_word_ids = array_values(array_unique(array_filter(array_map('intval', array_values($word_id_by_title)))));
        if (!empty($batch_word_ids)) {
            if (function_exists('_prime_post_caches')) {
                _prime_post_caches($batch_word_ids, true, true);
            } else {
                update_postmeta_cache($batch_word_ids);
                update_object_term_cache($batch_word_ids, 'words');
            }
            ll_prime_recording_type_cache_for_words($batch_word_ids, $current_uid);
            if (function_exists('ll_tools_prime_preferred_speaker_cache_for_words')) {
                ll_tools_prime_preferred_speaker_cache_for_words($batch_word_ids);
            }
        }

        // Existing words that are already emitted by the canonical bounded
        // word/image source are not separate legacy rows. This preserves the
        // old final-result deduplication across the newly split sources.
        $canonical_word_lookup = [];
        if (!empty($batch_word_ids)) {
            $canonical_items = ll_get_images_needing_audio(
                'uncategorized',
                $wordset_term_ids,
                (string) $include_types_csv,
                (string) $exclude_types_csv,
                true,
                $current_uid,
                $batch_word_ids,
                [
                    'candidate_word_ids_limited' => true,
                    'include_prompt_cards' => false,
                ]
            );
            foreach ((array) $canonical_items as $canonical_item) {
                $canonical_word_id = is_array($canonical_item) ? (int) ($canonical_item['word_id'] ?? 0) : 0;
                if ($canonical_word_id > 0) {
                    $canonical_word_lookup[$canonical_word_id] = true;
                }
            }
        }

        foreach ($raw_batch as $missing_word => $source_post_id) {
            $before_raw_offset = $raw_offset;
            $before_eligible_seen = $eligible_seen;
            $raw_offset++;
            $raw_scanned++;

            $word_title = sanitize_text_field((string) $missing_word);
            if ($word_title === '') {
                continue;
            }

            $word_id = (int) ($word_id_by_title[$word_title] ?? 0);
            if ($word_id > 0 && isset($canonical_word_lookup[$word_id])) {
                continue;
            }

            $existing_types = [];
            $missing_types = $types_for_missing;
            $my_existing_types = [];
            if ($word_id > 0) {
                $missing_context = ll_tools_recorder_resolve_accessible_category_context($word_id, 0, $current_uid, $wordset_term_ids);
                if (empty($missing_context)) {
                    continue;
                }
                if ($types_equal_main && ll_tools_get_preferred_speaker_for_word($word_id)) {
                    continue;
                }
                $missing_types = $types_equal_main
                    ? ll_get_user_missing_recording_types_for_word($word_id, $types_for_missing, $current_uid)
                    : ll_get_missing_recording_types_for_word($word_id, $types_for_missing);
                $existing_types = ll_get_existing_recording_types_for_word($word_id);
                $my_existing_types = ll_get_existing_recording_types_for_word_by_user($word_id, $current_uid);
                $my_existing_types = array_values(array_intersect($types_for_missing, $my_existing_types));
            }

            $missing_types = ll_sort_recording_type_slugs($missing_types);
            if (empty($missing_types)) {
                continue;
            }
            $existing_types = ll_sort_recording_type_slugs($existing_types);
            $prompt_types = ll_sort_recording_type_slugs($types_for_missing);
            $my_existing_types = ll_sort_recording_type_slugs($my_existing_types);
            $item = [
                'id' => 0,
                'title' => $word_title,
                'image_url' => '',
                'category_name' => $uncategorized_label,
                'category_slug' => 'uncategorized',
                'word_id' => $word_id,
                'word_title' => $word_title,
                'word_translation' => '',
                'use_word_display' => true,
                'missing_types' => $missing_types,
                'existing_types' => $existing_types,
                'prompt_types' => $prompt_types,
                'my_existing_types' => $my_existing_types,
                'is_text_only' => true,
                'missing_audio_source_post' => (int) $source_post_id,
            ];
            $hide_keys = ll_tools_get_recording_item_hide_keys($item);
            $item['hide_key'] = !empty($hide_keys) ? (string) $hide_keys[0] : '';
            if (!empty($hidden_lookup)) {
                $is_hidden = false;
                foreach ($hide_keys as $hide_key) {
                    if (isset($hidden_lookup[$hide_key])) {
                        $is_hidden = true;
                        break;
                    }
                }
                if ($is_hidden) {
                    continue;
                }
            }

            if ($eligible_seen >= $eligible_offset) {
                if (count($items) >= $collect_limit && !$continue_after_limit) {
                    // Leave the continuation cursor immediately before the
                    // first eligible row that did not fit this page.
                    $raw_offset = $before_raw_offset;
                    $eligible_seen = $before_eligible_seen;
                    $stopped_before_extra = true;
                    break;
                }
                if (count($items) < $collect_limit) {
                    $items[] = $item;
                }
            }
            if (isset($options['on_eligible_item']) && is_callable($options['on_eligible_item'])) {
                $options['on_eligible_item']($item);
            }
            $eligible_seen++;
        }

        if (!$stopped_before_extra && $raw_offset >= $source_count) {
            $source_exhausted = true;
        }
    }

    if (function_exists('ll_tools_protect_maqqef_for_display')) {
        foreach ($items as &$item) {
            foreach (['title', 'category_name', 'word_title', 'word_translation'] as $key) {
                if (array_key_exists($key, $item) && $item[$key] !== null) {
                    $item[$key] = ll_tools_protect_maqqef_for_display((string) $item[$key]);
                }
            }
        }
        unset($item);
    }
    $items = ll_tools_apply_recording_prompt_hints_to_items($items);
    $complete = $source_exhausted && $source_read_complete;

    return [
        'items' => array_values($items),
        'cursor' => [
            'fingerprint' => $fingerprint,
            'raw_offset' => $raw_offset,
            'eligible_seen' => $eligible_seen,
        ],
        'complete' => $complete,
        'truncated' => !$complete,
        'has_more' => !$complete,
        'eligible_seen' => $eligible_seen,
        'raw_scanned' => $raw_scanned,
    ];
}

/**
 * Scan prompt cards in bounded raw-post batches, then paginate the eligible
 * recorder items rather than the pre-filter query rows.
 *
 * @return array{items:array<int,array<string,mixed>>,cursor:array{raw_offset:int,eligible_seen:int},complete:bool,truncated:bool,has_more:bool,eligible_seen:int,raw_scanned:int}
 */
function ll_tools_get_prompt_cards_needing_audio_page($category_slug = '', $wordset_term_ids = [], $include_types_csv = '', $exclude_types_csv = '', $include_hidden = false, $user_id = 0, array $options = []): array {
    global $wpdb;

    $limit = isset($options['limit']) ? max(0, min(100, absint($options['limit']))) : 0;
    $collect_limit = array_key_exists('collect_limit', $options)
        ? max(0, min(100, absint($options['collect_limit'])))
        : ($limit > 0 ? $limit : PHP_INT_MAX);
    $continue_after_limit = !empty($options['continue_after_limit']);
    $eligible_offset = isset($options['offset']) ? max(0, absint($options['offset'])) : 0;
    $cursor = is_array($options['cursor'] ?? null) ? $options['cursor'] : [];
    $raw_offset = max(0, (int) ($cursor['raw_offset'] ?? 0));
    $eligible_seen = max(0, (int) ($cursor['eligible_seen'] ?? 0));
    $empty_result = static function (bool $complete = true) use ($raw_offset, $eligible_seen): array {
        return [
            'items' => [],
            'cursor' => [
                'raw_offset' => $raw_offset,
                'eligible_seen' => $eligible_seen,
            ],
            'complete' => $complete,
            'truncated' => !$complete,
            'has_more' => !$complete,
            'eligible_seen' => $eligible_seen,
            'raw_scanned' => 0,
        ];
    };

    if (!defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') || !defined('LL_TOOLS_PROMPT_CARD_PROMPT_TEXT_META_KEY')) {
        return $empty_result();
    }
    if (!ll_tools_recording_type_filters_allow_prompt_audio((string) $include_types_csv, (string) $exclude_types_csv)) {
        return $empty_result();
    }

    $wordset_term_ids = ll_tools_recorder_normalize_wordset_ids((array) $wordset_term_ids);
    $current_uid = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    $category_slug = sanitize_title((string) $category_slug);
    $prompt_slug = ll_tools_prompt_audio_recording_type_slug();
    $uncategorized_label = __('Uncategorized', 'll-tools-text-domain');

    $tax_query = [];
    if (!empty($wordset_term_ids)) {
        $tax_query[] = [
            'taxonomy' => 'wordset',
            'field'    => 'term_id',
            'terms'    => $wordset_term_ids,
        ];
    }
    if ($category_slug !== '' && $category_slug !== 'uncategorized') {
        $category_complete = true;
        $active_category_term = ll_tools_recorder_resolve_category_term_for_wordsets($category_slug, $wordset_term_ids, false, $category_complete);
        if (!$category_complete) {
            return $empty_result(false);
        }
        if (!($active_category_term instanceof WP_Term) || is_wp_error($active_category_term)) {
            return $empty_result();
        }
        if (function_exists('ll_tools_user_can_view_category')) {
            $wpdb->last_error = '';
            $can_view_active = ll_tools_user_can_view_category($active_category_term, $current_uid);
            if ($wpdb->last_error !== '') {
                return $empty_result(false);
            }
            if (!$can_view_active) {
                return $empty_result();
            }
        }
        $tax_query[] = [
            'taxonomy' => 'word-category',
            'field'    => 'term_id',
            'terms'    => [(int) $active_category_term->term_id],
        ];
    } elseif ($category_slug === 'uncategorized') {
        $tax_query[] = [
            'taxonomy' => 'word-category',
            'operator' => 'NOT EXISTS',
        ];
    }

    $batch_size = (int) apply_filters('ll_tools_recorder_prompt_scan_batch_size', 80, $wordset_term_ids, $category_slug);
    $batch_size = max(20, min(250, $batch_size));
    $hard_cap = (int) apply_filters('ll_tools_recorder_prompt_scan_hard_cap', 1200, $wordset_term_ids, $category_slug);
    $hard_cap = max($batch_size, min(5000, $hard_cap));
    if (array_key_exists('raw_scan_limit', $options)) {
        $hard_cap = max(1, min(5000, absint($options['raw_scan_limit'])));
    }
    $wpdb->last_error = '';
    $hidden_lookup = !$include_hidden ? ll_tools_get_hidden_recording_word_lookup($current_uid) : [];
    if ($wpdb->last_error !== '') {
        return $empty_result(false);
    }
    $items = [];
    $raw_scanned = 0;
    $source_exhausted = false;
    $stopped_before_extra = false;
    $sources_complete = true;

    while ($sources_complete && $raw_scanned < $hard_cap && !$source_exhausted && !$stopped_before_extra) {
        $query_limit = min($batch_size, $hard_cap - $raw_scanned);
        $query_args = [
            'post_type' => LL_TOOLS_PROMPT_CARD_POST_TYPE,
            'post_status' => ['publish', 'draft', 'pending'],
            'posts_per_page' => $query_limit,
            'offset' => $raw_offset,
            'fields' => 'ids',
            'no_found_rows' => true,
            'orderby' => [
                'title' => 'ASC',
                'ID' => 'ASC',
            ],
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'cache_results' => false,
        ];
        if (!empty($tax_query)) {
            $query_args['tax_query'] = count($tax_query) > 1
                ? array_merge(['relation' => 'AND'], $tax_query)
                : $tax_query;
        }

        $wpdb->last_error = '';
        $prompt_card_ids = array_values(array_filter(array_map('intval', (array) get_posts($query_args)), static function (int $prompt_card_id): bool {
            return $prompt_card_id > 0;
        }));
        if ($wpdb->last_error !== '') {
            $sources_complete = false;
            break;
        }
        if (empty($prompt_card_ids)) {
            $source_exhausted = true;
            break;
        }

        $wpdb->last_error = '';
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($prompt_card_ids, false, false);
        }
        if ($wpdb->last_error !== '') {
            $sources_complete = false;
            break;
        }

        $wpdb->last_error = '';
        $term_cache_result = update_object_term_cache($prompt_card_ids, LL_TOOLS_PROMPT_CARD_POST_TYPE);
        if (is_wp_error($term_cache_result) || $wpdb->last_error !== '') {
            $sources_complete = false;
            break;
        }

        $wpdb->last_error = '';
        update_postmeta_cache($prompt_card_ids);
        if ($wpdb->last_error !== '') {
            $sources_complete = false;
            break;
        }
        if (defined('LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_ATTACHMENT_ID_META_KEY')) {
            $attachment_ids = [];
            foreach ($prompt_card_ids as $prompt_card_id) {
                $wpdb->last_error = '';
                $attachment_id = absint(get_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_ATTACHMENT_ID_META_KEY, true));
                if ($wpdb->last_error !== '') {
                    $sources_complete = false;
                    break;
                }
                if ($attachment_id > 0) {
                    $attachment_ids[] = $attachment_id;
                }
            }
            if (!$sources_complete) {
                break;
            }
            $attachment_ids = array_values(array_unique($attachment_ids));
            if (!empty($attachment_ids) && function_exists('_prime_post_caches')) {
                $wpdb->last_error = '';
                _prime_post_caches($attachment_ids, false, false);
                if ($wpdb->last_error !== '') {
                    $sources_complete = false;
                    break;
                }
                $wpdb->last_error = '';
                update_postmeta_cache($attachment_ids);
                if ($wpdb->last_error !== '') {
                    $sources_complete = false;
                    break;
                }
            }
        }

        foreach ($prompt_card_ids as $prompt_card_id) {
            $before_raw_offset = $raw_offset;
            $before_eligible_seen = $eligible_seen;

            $audio_complete = true;
            $needs_prompt_audio = ll_tools_prompt_card_needs_prompt_audio($prompt_card_id, $audio_complete);
            if (!$audio_complete) {
                $sources_complete = false;
                break;
            }
            if (!$needs_prompt_audio) {
                $raw_offset++;
                $raw_scanned++;
                continue;
            }

            $wordset_complete = true;
            $matches_wordsets = ll_tools_prompt_card_matches_recording_wordsets($prompt_card_id, $wordset_term_ids, $wordset_complete);
            if (!$wordset_complete) {
                $sources_complete = false;
                break;
            }
            if (!$matches_wordsets) {
                $raw_offset++;
                $raw_scanned++;
                continue;
            }

            $context_complete = true;
            $category_context = ll_tools_prompt_card_recorder_category_context($prompt_card_id, $wordset_term_ids, $current_uid, $category_slug, $context_complete);
            if (!$context_complete) {
                $sources_complete = false;
                break;
            }
            if (empty($category_context)) {
                $raw_offset++;
                $raw_scanned++;
                continue;
            }

            $wpdb->last_error = '';
            $raw_prompt_text = get_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_PROMPT_TEXT_META_KEY, true);
            if ($wpdb->last_error !== '') {
                $sources_complete = false;
                break;
            }
            $prompt_text = sanitize_textarea_field((string) $raw_prompt_text);
            $wpdb->last_error = '';
            $title = get_the_title($prompt_card_id);
            if ($wpdb->last_error !== '') {
                $sources_complete = false;
                break;
            }
            $display_title = trim($prompt_text) !== '' ? $prompt_text : (string) $title;
            if ($display_title === '') {
                $display_title = sprintf(
                    /* translators: %d: prompt card post ID */
                    __('Prompt card #%d', 'll-tools-text-domain'),
                    $prompt_card_id
                );
            }

            $item = [
                'id'                    => 0,
                'prompt_card_id'        => $prompt_card_id,
                'title'                 => $display_title,
                'image_url'             => '',
                'category_name'         => (string) ($category_context['name'] ?? $uncategorized_label),
                'category_slug'         => (string) ($category_context['slug'] ?? 'uncategorized'),
                'word_id'               => 0,
                'word_title'            => $display_title,
                'word_translation'      => '',
                'use_word_display'      => true,
                'missing_types'         => [$prompt_slug],
                'existing_types'        => [],
                'prompt_types'          => [$prompt_slug],
                'my_existing_types'     => [],
                'is_text_only'          => true,
                'is_prompt_audio'       => true,
                'hide_key'              => ll_tools_build_recording_hide_key(0, 0, $display_title, $prompt_card_id),
            ];

            $hints_complete = true;
            $item['recording_prompts'] = ll_tools_get_recording_prompt_hints_for_item($item, $hints_complete);
            if (!$hints_complete) {
                $sources_complete = false;
                break;
            }

            $raw_offset++;
            $raw_scanned++;
            if (!empty($hidden_lookup)) {
                $is_hidden = false;
                foreach (ll_tools_get_recording_item_hide_keys($item) as $hide_key) {
                    if (isset($hidden_lookup[$hide_key])) {
                        $is_hidden = true;
                        break;
                    }
                }
                if ($is_hidden) {
                    continue;
                }
            }

            if ($eligible_seen >= $eligible_offset) {
                if (count($items) >= $collect_limit && !$continue_after_limit) {
                    // Keep the continuation cursor immediately before the
                    // first eligible item that was not returned.
                    $raw_offset = $before_raw_offset;
                    $eligible_seen = $before_eligible_seen;
                    $stopped_before_extra = true;
                    break;
                }
                if (count($items) < $collect_limit) {
                    $items[] = $item;
                }
            }
            if (isset($options['on_eligible_item']) && is_callable($options['on_eligible_item'])) {
                $options['on_eligible_item']($item);
            }
            $eligible_seen++;
        }

        if ($sources_complete && !$stopped_before_extra && count($prompt_card_ids) < $query_limit) {
            $source_exhausted = true;
        }
    }

    if (function_exists('ll_tools_protect_maqqef_for_display')) {
        foreach ($items as &$item) {
            foreach (['title', 'category_name', 'word_title', 'word_translation'] as $key) {
                if (array_key_exists($key, $item) && $item[$key] !== null) {
                    $item[$key] = ll_tools_protect_maqqef_for_display((string) $item[$key]);
                }
            }
        }
        unset($item);
    }

    $complete = $sources_complete && $source_exhausted;

    return [
        'items' => array_values($items),
        'cursor' => [
            'raw_offset' => $raw_offset,
            'eligible_seen' => $eligible_seen,
        ],
        'complete' => $complete,
        'truncated' => !$complete,
        'has_more' => !$complete,
        'eligible_seen' => $eligible_seen,
        'raw_scanned' => $raw_scanned,
    ];
}

function ll_tools_get_prompt_cards_needing_audio($category_slug = '', $wordset_term_ids = [], $include_types_csv = '', $exclude_types_csv = '', $include_hidden = false, $user_id = 0, array $options = [], ?bool &$complete = null): array {
    $page = ll_tools_get_prompt_cards_needing_audio_page(
        $category_slug,
        $wordset_term_ids,
        $include_types_csv,
        $exclude_types_csv,
        $include_hidden,
        $user_id,
        $options
    );
    $complete = !empty($page['complete']);

    return array_values((array) ($page['items'] ?? []));
}

function ll_tools_get_recording_queue_items($category_slug = '', $wordset_term_ids = [], $include_types_csv = '', $exclude_types_csv = '', $include_hidden = false, $user_id = 0, array $candidate_word_ids = [], array $options = [], ?bool &$complete = null): array {
    $image_complete = true;
    $items = ll_get_images_needing_audio($category_slug, $wordset_term_ids, $include_types_csv, $exclude_types_csv, $include_hidden, $user_id, $candidate_word_ids, $options, $image_complete);
    $include_prompt_cards = array_key_exists('include_prompt_cards', $options)
        ? !empty($options['include_prompt_cards'])
        : true;
    $prompt_complete = true;
    $prompt_items = $include_prompt_cards
        ? ll_tools_get_prompt_cards_needing_audio($category_slug, $wordset_term_ids, $include_types_csv, $exclude_types_csv, $include_hidden, $user_id, (array) ($options['prompt_cards'] ?? []), $prompt_complete)
        : [];
    $complete = $image_complete && $prompt_complete;

    if (empty($prompt_items)) {
        return $items;
    }
    if (empty($items)) {
        return $prompt_items;
    }

    return array_merge($items, $prompt_items);
}

/**
 * Get word images that need audio recordings for a specific wordset (by term IDs),
 * returning per-image missing/existing recording types so the UI can prompt for each type.
 *
 * @param string $category_slug
 * @param array  $wordset_term_ids
 * @param string $include_types_csv Comma-separated slugs to include
 * @param string $exclude_types_csv Comma-separated slugs to exclude
 * @param bool   $include_hidden Whether to include words hidden by the target recorder.
 * @param int    $user_id        Optional recorder user ID to scope per-user queue state.
 * @return array [
 *   [
 *     'id'            => int,
 *     'title'         => string,
 *     'image_url'     => string,
 *     'category_name' => string,
 *     'word_id'       => int|null,      // the word in this wordset that uses the image (if any)
 *     'word_title'    => string|null,   // NEW: word post title (target lang, preferred)
 *     'word_translation' => string|null, // NEW: word's English meaning (fallback)
 *     'use_word_display' => bool,       // NEW: true if word data is preferred over image title
 *     'category_slug' => string,        // category slug or "uncategorized" placeholder
 *     'missing_types' => string[],       // recording_type slugs still needed (filtered)
 *     'existing_types'=> string[],       // recording_type slugs already present (not filtered, all)
 *     'prompt_types'  => string[],       // recording_type slugs selectable for this word in UI order
 *     'my_existing_types' => string[],   // recording_type slugs current recorder has already uploaded
 *     'hide_key'      => string,         // stable key used for per-user hide/unhide
 *     'recording_prompts' => array<string,string>, // optional staff-entered prompt text by recording_type slug
 *   ],
 *   ...
 * ]
 */
function ll_get_images_needing_audio($category_slug = '', $wordset_term_ids = [], $include_types_csv = '', $exclude_types_csv = '', $include_hidden = false, $user_id = 0, array $candidate_word_ids = [], array $options = [], ?bool &$complete = null) {
    global $wpdb;

    $complete = true;
    if (empty($wordset_term_ids)) {
        $default_id = ll_get_default_wordset_term_id();
        if ($default_id) {
            $wordset_term_ids = [$default_id];
        }
    }
    $wordset_term_ids = ll_tools_recorder_normalize_wordset_ids((array) $wordset_term_ids);
    $candidate_word_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    $candidate_word_ids_limited = !empty($options['candidate_word_ids_limited']);
    $candidate_image_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($options['candidate_image_ids'] ?? [])), static function (int $image_id): bool {
        return $image_id > 0;
    })));
    $candidate_scope_is_limited = $candidate_word_ids_limited || !empty($candidate_word_ids) || !empty($candidate_image_ids);

    $is_uncategorized_request = ($category_slug === 'uncategorized');
    $uncategorized_label = __('Uncategorized', 'll-tools-text-domain');
    $current_uid = $user_id > 0 ? (int) $user_id : get_current_user_id();
    $wpdb->last_error = '';
    $title_role = function_exists('ll_tools_get_wordset_title_language_role')
        ? ll_tools_get_wordset_title_language_role($wordset_term_ids)
        : get_option('ll_word_title_language_role', 'target');
    if ($wpdb->last_error !== '') {
        $complete = false;
    }

    $wpdb->last_error = '';
    $all_types = get_terms([
        'taxonomy'   => 'recording_type',
        'hide_empty' => false,
        'fields'     => 'slugs',
    ]);
    if (is_wp_error($all_types) || $wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    if (empty($all_types)) {
        $all_types = [];
    }

    $include_types = !empty($include_types_csv) ? array_map('trim', explode(',', $include_types_csv)) : [];
    $exclude_types = !empty($exclude_types_csv) ? array_map('trim', explode(',', $exclude_types_csv)) : [];

    $filtered_types = $all_types;
    if (!empty($include_types)) {
        $filtered_types = array_intersect($filtered_types, $include_types);
    } elseif (!empty($exclude_types)) {
        $filtered_types = array_diff($filtered_types, $exclude_types);
    }
    $filtered_types = ll_sort_recording_type_slugs(array_values($filtered_types));

    if (empty($filtered_types)) {
        return [];
    }
    $items_by_category = [];
    // Candidate-limited calls are the bounded word/image hot path used by
    // category summaries and focused queue pages. The legacy shortcode cache
    // is a separate global source and must never be hydrated from that path;
    // focused callers page it explicitly via
    // ll_tools_get_legacy_missing_audio_instances_page().
    $missing_audio_instances = $candidate_scope_is_limited
        ? []
        : get_option('ll_missing_audio_instances', []);
    $active_category_term = null;
    if (!empty($category_slug) && !$is_uncategorized_request) {
        $active_term_complete = true;
        $maybe_active = ll_tools_recorder_resolve_category_term_for_wordsets((string) $category_slug, $wordset_term_ids, false, $active_term_complete);
        if (!$active_term_complete) {
            $complete = false;
            return [];
        }
        if ($maybe_active instanceof WP_Term && !is_wp_error($maybe_active)) {
            $active_category_term = $maybe_active;
        }
    }
    $active_category_term_id = ($active_category_term && !is_wp_error($active_category_term))
        ? (int) $active_category_term->term_id
        : 0;
    if ($active_category_term_id > 0) {
        $category_scope_complete = true;
        $category_in_scope = ll_tools_recorder_category_term_is_in_wordset_scope($active_category_term, $wordset_term_ids, $current_uid, $category_scope_complete);
        if (!$category_scope_complete) {
            $complete = false;
            return [];
        }
        if (!$category_in_scope) {
            return [];
        }
    }
    if ($active_category_term_id > 0 && function_exists('ll_tools_user_can_view_category')) {
        $wpdb->last_error = '';
        $can_view_active_category = ll_tools_user_can_view_category($active_category_term_id, $current_uid);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if (!$can_view_active_category) {
            return [];
        }
    }

    // Compute once so image-only translation fallback doesn't requery these values per item.
    $translation_lookup_wordset_ids = array_map('intval', (array) $wordset_term_ids);
    if ($title_role === 'translation' && !empty($translation_lookup_wordset_ids) && function_exists('ll_get_wordset_language')) {
        $langs = [];
        foreach ($translation_lookup_wordset_ids as $wsid) {
            $wpdb->last_error = '';
            $lang = ll_get_wordset_language((int) $wsid);
            if ($wpdb->last_error !== '') {
                $complete = false;
                return [];
            }
            if (!empty($lang)) {
                $langs[(string) $lang] = true;
            }
        }
        if (!empty($langs)) {
            $lang_list = array_keys($langs);
            $mq = ['relation' => (count($lang_list) > 1 ? 'OR' : 'AND')];
            foreach ($lang_list as $lang_code) {
                $mq[] = ['key' => 'll_language', 'value' => $lang_code, 'compare' => '='];
            }
            $wpdb->last_error = '';
            $lang_sets = get_terms([
                'taxonomy'   => 'wordset',
                'hide_empty' => false,
                'fields'     => 'ids',
                'meta_query' => $mq,
            ]);
            if (is_wp_error($lang_sets) || $wpdb->last_error !== '') {
                $complete = false;
                return [];
            }
            if (!empty($lang_sets)) {
                $translation_lookup_wordset_ids = array_values(array_unique(array_merge(
                    $translation_lookup_wordset_ids,
                    array_map('intval', $lang_sets)
                )));
            }
        }
    }

    $image_args = [
        'post_type'      => 'word_images',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
        'fields'         => 'ids',
        'cache_results'  => false,
    ];
    if (!empty($wordset_term_ids) && function_exists('ll_tools_is_wordset_isolation_enabled') && ll_tools_is_wordset_isolation_enabled() && function_exists('ll_tools_get_word_image_owner_meta_query')) {
        $image_args['meta_query'] = ll_tools_get_word_image_owner_meta_query(array_map('intval', (array) $wordset_term_ids), false);
    }

    if (!empty($category_slug) && !$is_uncategorized_request) {
        $image_args['tax_query'] = [[
            'taxonomy' => 'word-category',
            'field'    => $active_category_term_id > 0 ? 'term_id' : 'slug',
            'terms'    => $active_category_term_id > 0 ? [$active_category_term_id] : $category_slug,
        ]];
    }

    $image_posts = [];
    if (!$candidate_word_ids_limited && empty($candidate_word_ids) && empty($candidate_image_ids)) {
        $wpdb->last_error = '';
        $image_posts = get_posts($image_args);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
    }
    $referenced_image_word_map = [];
    $referenced_images_complete = true;
    $referenced_image_posts = !empty($candidate_word_ids)
        ? ll_tools_recorder_get_referenced_word_image_ids_for_wordset_scope(
            $wordset_term_ids,
            (string) $category_slug,
            $active_category_term_id,
            $candidate_word_ids,
            $referenced_image_word_map,
            $referenced_images_complete
        )
        : [];
    if (!$referenced_images_complete) {
        $complete = false;
        return [];
    }
    if (!empty($referenced_image_posts)) {
        $image_posts = array_values(array_unique(array_merge(
            array_map('intval', (array) $image_posts),
            array_map('intval', (array) $referenced_image_posts)
        )));
    }
    if (!empty($candidate_image_ids)) {
        $image_posts = array_values(array_unique(array_merge(
            array_map('intval', (array) $image_posts),
            $candidate_image_ids
        )));
    }

    // Category-specific fallback:
    // Include image posts referenced by words in this category even when those image posts
    // were not categorized yet (common after category-duplication workflows).
    if (!$candidate_scope_is_limited && !empty($category_slug) && !$is_uncategorized_request) {
        $word_image_word_query = [
            'post_type'      => 'words',
            'post_status'    => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'cache_results'  => false,
            'meta_query'     => [
                [
                    'key'     => '_thumbnail_id',
                    'compare' => 'EXISTS',
                ],
                [
                    'key'     => '_thumbnail_id',
                    'value'   => '',
                    'compare' => '!=',
                ],
            ],
            'tax_query'      => [
                [
                    'taxonomy' => 'word-category',
                    'field'    => $active_category_term_id > 0 ? 'term_id' : 'slug',
                    'terms'    => $active_category_term_id > 0 ? [$active_category_term_id] : [$category_slug],
                ],
            ],
        ];
        if (!empty($wordset_term_ids)) {
            $word_image_word_query['tax_query'][] = [
                'taxonomy' => 'wordset',
                'field'    => 'term_id',
                'terms'    => array_map('intval', $wordset_term_ids),
            ];
            $word_image_word_query['tax_query']['relation'] = 'AND';
        }

        $wpdb->last_error = '';
        $word_ids_for_category = get_posts($word_image_word_query);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if (!empty($word_ids_for_category)) {
            ll_prime_post_thumbnail_meta((array) $word_ids_for_category);
            $thumb_ids = [];
            foreach ($word_ids_for_category as $wid) {
                $thumb_id = (int) get_post_thumbnail_id((int) $wid);
                if ($thumb_id > 0) {
                    $thumb_ids[$thumb_id] = true;
                }
            }
            $thumb_ids = array_keys($thumb_ids);

            if (!empty($thumb_ids)) {
                $fallback_query = [
                    'post_type'      => 'word_images',
                    'post_status'    => 'publish',
                    'posts_per_page' => -1,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                    'cache_results'  => false,
                    'meta_query'     => [[
                        'key'     => '_thumbnail_id',
                        'value'   => array_map('intval', $thumb_ids),
                        'compare' => 'IN',
                    ]],
                ];
                if (!empty($wordset_term_ids) && function_exists('ll_tools_is_wordset_isolation_enabled') && ll_tools_is_wordset_isolation_enabled() && function_exists('ll_tools_get_word_image_owner_meta_query')) {
                    $fallback_query['meta_query'] = [
                        'relation' => 'AND',
                        [
                            'key'     => '_thumbnail_id',
                            'value'   => array_map('intval', $thumb_ids),
                            'compare' => 'IN',
                        ],
                        ll_tools_get_word_image_owner_meta_query(array_map('intval', (array) $wordset_term_ids), true),
                    ];
                }
                $wpdb->last_error = '';
                $fallback_image_posts = get_posts($fallback_query);
                if ($wpdb->last_error !== '') {
                    $complete = false;
                    return [];
                }
                if (!empty($fallback_image_posts)) {
                    $image_posts = array_values(array_unique(array_merge(
                        array_map('intval', (array) $image_posts),
                        array_map('intval', (array) $fallback_image_posts)
                    )));
                }
            }
        }
    }

    $image_word_ids_to_prime = [];
    $image_word_map = [];
    $scoped_image_posts = [];
    $candidate_image_word_map = [];
    if ($candidate_scope_is_limited) {
        $image_post_lookup = array_fill_keys(array_map('intval', (array) $image_posts), true);
        $known_image_word_map = array_intersect_key($referenced_image_word_map, $image_post_lookup);
        $unresolved_image_ids = array_values(array_diff(
            array_map('intval', (array) $image_posts),
            array_map('intval', array_keys($known_image_word_map))
        ));
        $candidate_map_complete = true;
        $resolved_image_word_map = !empty($unresolved_image_ids)
            ? ll_tools_recorder_get_candidate_image_word_map($unresolved_image_ids, $wordset_term_ids, false, $candidate_map_complete)
            : [];
        if (!$candidate_map_complete) {
            $complete = false;
            return [];
        }

        // Exact canonical word links are already known from the bounded word
        // scope. Preserve them, while retaining the full reverse resolver for
        // explicit image-only, shared-attachment, and legacy fallback cases.
        $candidate_image_word_map = array_replace($resolved_image_word_map, $known_image_word_map);
    }

    if (!empty($image_posts) && function_exists('_prime_post_caches')) {
        $image_posts = array_values(array_unique(array_map('intval', (array) $image_posts)));
        $wpdb->last_error = '';
        _prime_post_caches($image_posts, false, true);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        $candidate_attachment_ids = [];
        foreach ($image_posts as $image_id) {
            $attachment_id = (int) get_post_thumbnail_id($image_id);
            if ($attachment_id > 0) {
                $candidate_attachment_ids[$attachment_id] = true;
            }
        }
        if (!empty($candidate_attachment_ids)) {
            // Preview URLs read both attachment rows and attachment metadata.
            // Prime those bounded IDs once instead of twice per card.
            $wpdb->last_error = '';
            _prime_post_caches(array_map('intval', array_keys($candidate_attachment_ids)), false, true);
            if ($wpdb->last_error !== '') {
                $complete = false;
                return [];
            }
        }
    }
    foreach ((array) $image_posts as $img_id) {
        $wpdb->last_error = '';
        $image_post = get_post((int) $img_id);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if (!($image_post instanceof WP_Post) || $image_post->post_type !== 'word_images' || $image_post->post_status !== 'publish') {
            continue;
        }

        $resolved_word_id = $candidate_scope_is_limited
            ? (int) ($candidate_image_word_map[(int) $img_id] ?? 0)
            : ll_get_word_for_image_in_wordset((int) $img_id, $wordset_term_ids);
        $wpdb->last_error = '';
        $image_allowed = ll_tools_recorder_word_image_is_allowed_for_wordset_queue((int) $img_id, (int) $resolved_word_id, $wordset_term_ids);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        if (!$image_allowed) {
            continue;
        }

        $scoped_image_posts[] = (int) $img_id;
        $image_word_map[(int) $img_id] = (int) $resolved_word_id;
        if ((int) $resolved_word_id > 0) {
            $image_word_ids_to_prime[(int) $resolved_word_id] = (int) $resolved_word_id;
        }
    }
    $image_posts = array_values(array_unique($scoped_image_posts));
    if (!empty($image_word_ids_to_prime)) {
        if (function_exists('_prime_post_caches')) {
            $wpdb->last_error = '';
            _prime_post_caches(array_values($image_word_ids_to_prime), true, true);
            if ($wpdb->last_error !== '') {
                $complete = false;
                return [];
            }
        }
        $recording_prime_complete = true;
        ll_prime_recording_type_cache_for_words(array_values($image_word_ids_to_prime), $current_uid, $recording_prime_complete);
        if (!$recording_prime_complete) {
            $complete = false;
        }
        if (function_exists('ll_tools_prime_preferred_speaker_cache_for_words')) {
            $speaker_prime_complete = true;
            ll_tools_prime_preferred_speaker_cache_for_words(array_values($image_word_ids_to_prime), $speaker_prime_complete);
            if (!$speaker_prime_complete) {
                $complete = false;
            }
        }
    }

    foreach ($image_posts as $img_id) {
        $word_id = (int) ($image_word_map[(int) $img_id] ?? 0);

        // NEW: Enrich with word display data (title or translation)
        $word_title = null;
        $word_translation = null;
        $use_word_display = false;
        if ($word_id) {
            $wpdb->last_error = '';
            $word_post = get_post($word_id);
            if ($wpdb->last_error !== '') {
                $complete = false;
                return [];
            }
            if ($word_post && $word_post->post_type === 'words') {
                $use_word_display = true;
                $word_title = get_the_title($word_id);
                $word_translation = get_post_meta($word_id, 'word_translation', true);
                if ($word_translation === '') {
                    $word_translation = get_post_meta($word_id, 'word_english_meaning', true);
                }
                // If titles are in translation language (helper) and we have a learned-language translation,
                // prefer showing the translation for recording UI.
                if ($title_role === 'translation' && !empty($word_translation)) {
                    $word_title = $word_translation;
                }
            }
        }

        // Determine desired + filtered types for this item
        $desired = [];
        $has_disabled_cat = false;
        if ($word_id) {
            $category_disabled = false;
            // If a specific category is being recorded, respect only that category's settings
            if ($active_category_term_id > 0) {
                $disabled_complete = true;
                if (ll_tools_is_category_recording_disabled($active_category_term_id, $disabled_complete)) {
                    $category_disabled = true;
                } else {
                    $desired_complete = true;
                    $desired = ll_tools_get_desired_recording_types_for_category($active_category_term_id, $desired_complete);
                    if (!$desired_complete) {
                        $complete = false;
                    }
                }
                if (!$disabled_complete) {
                    $complete = false;
                }
            }
            // Fallback to union across the word's categories when no specific category context
            if (empty($desired) && !$category_disabled) {
                $word_desired_complete = true;
                $desired = ll_tools_get_desired_recording_types_for_word($word_id, $word_desired_complete);
                if (!$word_desired_complete) {
                    $complete = false;
                }
            }
            if ($category_disabled && empty($desired)) {
                $has_disabled_cat = true;
            }
        } else {
            $wpdb->last_error = '';
            $terms = wp_get_post_terms($img_id, 'word-category');
            if (is_wp_error($terms) || $wpdb->last_error !== '') {
                $complete = false;
                $terms = [];
            }
            if (!empty($terms)) {
                $remap_complete = true;
                $terms = ll_tools_recorder_remap_category_terms_for_wordsets((array) $terms, $wordset_term_ids, false, $remap_complete);
                if (!$remap_complete) {
                    $complete = false;
                }
                if (!empty($wordset_term_ids)) {
                    $scoped_terms = [];
                    foreach ($terms as $term) {
                        if (!($term instanceof WP_Term) || is_wp_error($term)) {
                            continue;
                        }
                        $scope_complete = true;
                        if (ll_tools_recorder_category_term_is_in_wordset_scope($term, $wordset_term_ids, $current_uid, $scope_complete)) {
                            $scoped_terms[] = $term;
                        }
                        if (!$scope_complete) {
                            $complete = false;
                        }
                    }
                    $terms = $scoped_terms;
                }

                foreach ($terms as $term) {
                    if (!($term instanceof WP_Term) || is_wp_error($term)) {
                        continue;
                    }
                    $tid = (int) $term->term_id;
                    $disabled_complete = true;
                    $category_is_disabled = ll_tools_is_category_recording_disabled($tid, $disabled_complete);
                    if (!$disabled_complete) {
                        $complete = false;
                    }
                    if ($category_is_disabled) {
                        $has_disabled_cat = true;
                        continue;
                    }
                    $desired_complete = true;
                    $desired = array_merge($desired, ll_tools_get_desired_recording_types_for_category($tid, $desired_complete));
                    if (!$desired_complete) {
                        $complete = false;
                    }
                }
            }
        }
        if (empty($desired)) {
            if ($has_disabled_cat) {
                $desired = [];
            } else {
                $desired = ll_tools_get_uncategorized_desired_recording_types();
            }
        }
        $desired = ll_sort_recording_type_slugs($desired);
        $types_for_item = ll_sort_recording_type_slugs(array_values(array_intersect($desired, $filtered_types)));

        // Decide whether to enforce single-speaker gating and per-user missing logic
        $main_types = ll_tools_get_main_recording_types();
        $types_equal_main = empty(array_diff($types_for_item, $main_types)) && empty(array_diff($main_types, $types_for_item));

        // If a complete speaker exists and we're asking for all main types, skip this item entirely
        if ($word_id && $types_equal_main && ll_tools_get_preferred_speaker_for_word($word_id)) {
            continue;
        }

        if ($word_id) {
            if ($types_equal_main) {
                // Encourage a single speaker to complete the full set
                $missing_types = ll_get_user_missing_recording_types_for_word($word_id, $types_for_item, $current_uid);
            } else {
                // For subset requests (e.g., isolation-only), consider any existing recording sufficient
                $missing_types = ll_get_missing_recording_types_for_word($word_id, $types_for_item);
            }
            $existing_types = ll_get_existing_recording_types_for_word($word_id);
            $my_existing_types = ll_get_existing_recording_types_for_word_by_user($word_id, $current_uid);
            $my_existing_types = ll_sort_recording_type_slugs(array_values(array_intersect($types_for_item, $my_existing_types)));
        } else {
            $missing_types = $types_for_item;
            $existing_types = [];
            $my_existing_types = [];
        }
        $missing_types = ll_sort_recording_type_slugs($missing_types);
        $existing_types = ll_sort_recording_type_slugs($existing_types);
        $prompt_types = ll_sort_recording_type_slugs($types_for_item);
        $my_existing_types = ll_sort_recording_type_slugs($my_existing_types);

        if (!empty($missing_types)) {
            $thumb_url = get_the_post_thumbnail_url($img_id, 'large');
            if ($thumb_url) {
                if (isset($active_category_term) && $active_category_term) {
                    $category_name       = ll_tools_recorder_get_category_label($active_category_term, $wordset_term_ids);
                    $category_slug_value = $active_category_term->slug;
                } else {
                    $category_context_complete = true;
                    $category_context = function_exists('ll_tools_recorder_resolve_accessible_category_context')
                        ? ll_tools_recorder_resolve_accessible_category_context((int) $word_id, (int) $img_id, $current_uid, $wordset_term_ids, $category_context_complete)
                        : [];
                    if (!$category_context_complete) {
                        $complete = false;
                    }
                    if (empty($category_context)) {
                        continue;
                    }
                    $category_name = (string) ($category_context['name'] ?? $uncategorized_label);
                    $category_slug_value = (string) ($category_context['slug'] ?? 'uncategorized');
                }

                if (!isset($items_by_category[$category_slug_value])) {
                    $items_by_category[$category_slug_value] = [
                        'name'  => $category_name,
                        'slug'  => $category_slug_value,
                        'items' => [],
                    ];
                }

                // Try to find a translation for image-only cases when titles are helper-language
                $img_translation = get_post_meta($img_id, 'word_translation', true);
                if ($img_translation === '') {
                    $img_translation = get_post_meta($img_id, 'word_english_meaning', true);
                }

                if (!$word_id && $title_role === 'translation' && empty($img_translation)) {
                    // Search for a word with the same title in the same wordset or same-language wordsets
                    $image_title = get_the_title($img_id);

                    $wpdb->last_error = '';
                    $related_words = get_posts([
                        'post_type'      => 'words',
                        'post_status'    => ['publish','draft','pending'],
                        'posts_per_page' => 25,
                        's'              => $image_title,
                        'fields'         => 'ids',
                        'no_found_rows'  => true,
                        'cache_results'  => false,
                        'tax_query'      => !empty($translation_lookup_wordset_ids) ? [[
                            'taxonomy' => 'wordset',
                            'field'    => 'term_id',
                            'terms'    => $translation_lookup_wordset_ids,
                        ]] : [],
                    ]);
                    if ($wpdb->last_error !== '') {
                        $complete = false;
                        $related_words = [];
                    }
                    if (!is_wp_error($related_words) && !empty($related_words)) {
                        foreach ($related_words as $rw_id) {
                            if (strcasecmp(get_the_title($rw_id), $image_title) === 0) {
                                $img_translation = get_post_meta($rw_id, 'word_translation', true);
                                if ($img_translation === '') {
                                    $img_translation = get_post_meta($rw_id, 'word_english_meaning', true);
                                }
                                if (!empty($img_translation)) {
                                    break;
                                }
                            }
                        }
                    }
                }

                $items_by_category[$category_slug_value]['items'][] = [
                    'id'               => $img_id,
                    'title'            => ($title_role === 'translation' && !empty($img_translation)) ? $img_translation : get_the_title($img_id),
                    'image_url'        => $thumb_url,
                    'category_name'    => $category_name,
                    'category_slug'    => $category_slug_value,
                    'word_id'          => $word_id ?: 0,
                    'word_title'       => $word_title,
                    'word_translation' => $word_translation,
                    'use_word_display' => ($use_word_display || ($title_role === 'translation' && (!empty($img_translation) || !empty($word_translation)))),
                    'missing_types'    => $missing_types,
                    'existing_types'   => $existing_types,
                    'prompt_types'     => $prompt_types,
                    'my_existing_types'=> $my_existing_types,
                    'is_text_only'     => false,
                ];
            }
        }
    }

    $word_args = [
        'post_type'      => 'words',
        'post_status'    => ['publish', 'draft'],
        'posts_per_page' => !empty($candidate_word_ids) ? count($candidate_word_ids) : -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'cache_results'  => false,
        'meta_query'     => [
            'relation' => 'OR',
            [
                'key'     => '_thumbnail_id',
                'compare' => 'NOT EXISTS',
            ],
            [
                'key'     => '_thumbnail_id',
                'value'   => '',
                'compare' => '=',
            ],
        ],
    ];
    if (!empty($candidate_word_ids)) {
        $word_args['post__in'] = $candidate_word_ids;
        $word_args['orderby'] = 'post__in';
    }

    if (!empty($wordset_term_ids)) {
        $word_args['tax_query'] = [[
            'taxonomy' => 'wordset',
            'field'    => 'term_id',
            'terms'    => array_map('intval', $wordset_term_ids),
        ]];
    }

    if (!empty($category_slug) && !$is_uncategorized_request) {
        if (empty($word_args['tax_query'])) {
            $word_args['tax_query'] = [];
        }
        $word_args['tax_query'][] = [
            'taxonomy' => 'word-category',
            'field'    => $active_category_term_id > 0 ? 'term_id' : 'slug',
            'terms'    => $active_category_term_id > 0 ? [$active_category_term_id] : $category_slug,
        ];
        if (count($word_args['tax_query']) > 1) {
            $word_args['tax_query']['relation'] = 'AND';
        }
    }

    $text_words = [];
    if (!$candidate_scope_is_limited || !empty($candidate_word_ids)) {
        $wpdb->last_error = '';
        $text_words = get_posts($word_args);
        if ($wpdb->last_error !== '') {
            $complete = false;
            $text_words = [];
        }
    }
    if (!empty($text_words)) {
        if (function_exists('_prime_post_caches')) {
            $wpdb->last_error = '';
            _prime_post_caches(array_map('intval', (array) $text_words), true, true);
            if ($wpdb->last_error !== '') {
                $complete = false;
            }
        }
        $recording_prime_complete = true;
        ll_prime_recording_type_cache_for_words((array) $text_words, $current_uid, $recording_prime_complete);
        if (!$recording_prime_complete) {
            $complete = false;
        }
        if (function_exists('ll_tools_prime_preferred_speaker_cache_for_words')) {
            $speaker_prime_complete = true;
            ll_tools_prime_preferred_speaker_cache_for_words((array) $text_words, $speaker_prime_complete);
            if (!$speaker_prime_complete) {
                $complete = false;
            }
        }
    }

    foreach ($text_words as $word_id) {
        // Respect category-specific desired types when a category is targeted
        $desired = [];
        $category_disabled = false;
        if ($active_category_term_id > 0) {
            $disabled_complete = true;
            if (ll_tools_is_category_recording_disabled($active_category_term_id, $disabled_complete)) {
                $category_disabled = true;
            } else {
                $desired_complete = true;
                $desired = ll_tools_get_desired_recording_types_for_category($active_category_term_id, $desired_complete);
                if (!$desired_complete) {
                    $complete = false;
                }
            }
            if (!$disabled_complete) {
                $complete = false;
            }
        }
        if (empty($desired) && !$category_disabled) {
            $word_desired_complete = true;
            $desired = ll_tools_get_desired_recording_types_for_word($word_id, $word_desired_complete);
            if (!$word_desired_complete) {
                $complete = false;
            }
        }
        $desired = ll_sort_recording_type_slugs($desired);
        $types_for_word = ll_sort_recording_type_slugs(array_values(array_intersect($desired, $filtered_types)));
        if (empty($types_for_word)) { continue; }

        $main_types = ll_tools_get_main_recording_types();
        $types_equal_main = empty(array_diff($types_for_word, $main_types)) && empty(array_diff($main_types, $types_for_word));

        // Skip only if complete speaker exists AND we’re collecting the full main set
        if ($types_equal_main && ll_tools_get_preferred_speaker_for_word($word_id)) { continue; }

        if ($types_equal_main) {
            $missing_types = ll_get_user_missing_recording_types_for_word($word_id, $types_for_word, $current_uid);
        } else {
            $missing_types = ll_get_missing_recording_types_for_word($word_id, $types_for_word);
        }
        $existing_types = ll_get_existing_recording_types_for_word($word_id);
        $my_existing_types = ll_get_existing_recording_types_for_word_by_user($word_id, $current_uid);
        $my_existing_types = ll_sort_recording_type_slugs(array_values(array_intersect($types_for_word, $my_existing_types)));
        $missing_types = ll_sort_recording_type_slugs($missing_types);
        $existing_types = ll_sort_recording_type_slugs($existing_types);
        $prompt_types = ll_sort_recording_type_slugs($types_for_word);
        $my_existing_types = ll_sort_recording_type_slugs($my_existing_types);

        if (!empty($missing_types)) {
            if (isset($active_category_term) && $active_category_term) {
                $category_name       = ll_tools_recorder_get_category_label($active_category_term, $wordset_term_ids);
                $category_slug_value = $active_category_term->slug;
            } else {
                $category_context_complete = true;
                $category_context = function_exists('ll_tools_recorder_resolve_accessible_category_context')
                    ? ll_tools_recorder_resolve_accessible_category_context((int) $word_id, 0, $current_uid, $wordset_term_ids, $category_context_complete)
                    : [];
                if (!$category_context_complete) {
                    $complete = false;
                }
                if (empty($category_context)) {
                    continue;
                }
                $category_name = (string) ($category_context['name'] ?? $uncategorized_label);
                $category_slug_value = (string) ($category_context['slug'] ?? 'uncategorized');
            }

            if (!isset($items_by_category[$category_slug_value])) {
                $items_by_category[$category_slug_value] = [
                    'name'  => $category_name,
                    'slug'  => $category_slug_value,
                    'items' => [],
                ];
            }

            $translation = get_post_meta($word_id, 'word_translation', true);
            if ($translation === '') {
                $translation = get_post_meta($word_id, 'word_english_meaning', true);
            }

            $display_word_title = get_the_title($word_id);
            if ($title_role === 'translation' && !empty($translation)) {
                $display_word_title = $translation;
            }

            $items_by_category[$category_slug_value]['items'][] = [
                'id'             => 0,
                'title'          => $display_word_title,
                'image_url'      => '',
                'category_name'  => $category_name,
                'category_slug'  => $category_slug_value,
                'word_id'        => $word_id,
                // NEW: For text-only (no image), use word's own title and translation
                'word_title'       => $display_word_title,
                'word_translation' => $translation,
                'use_word_display' => true, // Always prefer word data for text-only
                'missing_types'    => $missing_types,
                'existing_types'  => $existing_types,
                'prompt_types'    => $prompt_types,
                'my_existing_types'=> $my_existing_types,
                'is_text_only'   => true,
            ];
        }
    }

    // Missing audio words captured by [word_audio] shortcode (no matching word/audio found)
    if ($is_uncategorized_request || empty($category_slug)) {
        $missing_audio_instances = is_array($missing_audio_instances) ? $missing_audio_instances : [];
        if (!empty($missing_audio_instances)) {
            $uncat_desired = ll_tools_get_uncategorized_desired_recording_types();
            $uncat_desired = ll_sort_recording_type_slugs($uncat_desired);
            $types_for_missing = ll_sort_recording_type_slugs(array_values(array_intersect($uncat_desired, $filtered_types)));

            if (!empty($types_for_missing)) {
                if (!isset($items_by_category['uncategorized'])) {
                    $items_by_category['uncategorized'] = [
                        'name'  => $uncategorized_label,
                        'slug'  => 'uncategorized',
                        'items' => [],
                    ];
                }

                $seen_missing_titles = [];
                foreach ($missing_audio_instances as $missing_word => $source_post_id) {
                    $word_title = sanitize_text_field($missing_word);
                    if ($word_title === '' || isset($seen_missing_titles[$word_title])) {
                        continue;
                    }
                    $seen_missing_titles[$word_title] = true;

                    $word_id = 0;
                    $existing_types = [];
                    $missing_types = $types_for_missing;
                    $my_existing_types = [];

                    $requested_wordset_ids = function_exists('ll_tools_get_recording_wordset_ids_from_request')
                        ? ll_tools_get_recording_wordset_ids_from_request()
                        : [];
                    if (function_exists('ll_tools_find_existing_word_post_by_title_in_wordsets') && !empty($requested_wordset_ids)) {
                        $maybe_word = ll_tools_find_existing_word_post_by_title_in_wordsets($word_title, $requested_wordset_ids);
                    } elseif (function_exists('ll_find_post_by_exact_title')) {
                        $maybe_word = ll_find_post_by_exact_title($word_title, 'words');
                    } else {
                        $maybe_word = null;
                    }
                    if ($maybe_word) {
                        $word_id = (int) $maybe_word->ID;
                        if (function_exists('ll_tools_recorder_resolve_accessible_category_context')) {
                            $missing_context_complete = true;
                            $missing_context = ll_tools_recorder_resolve_accessible_category_context($word_id, 0, $current_uid, $wordset_term_ids, $missing_context_complete);
                            if (!$missing_context_complete) {
                                $complete = false;
                            }
                            if (empty($missing_context)) {
                                continue;
                            }
                        }
                        $main_types = ll_tools_get_main_recording_types();
                        $types_equal_main = empty(array_diff($types_for_missing, $main_types)) && empty(array_diff($main_types, $types_for_missing));
                        if ($types_equal_main && ll_tools_get_preferred_speaker_for_word($word_id)) {
                            continue;
                        }
                        if ($types_equal_main) {
                            $missing_types = ll_get_user_missing_recording_types_for_word($word_id, $types_for_missing, $current_uid);
                        } else {
                            $missing_types = ll_get_missing_recording_types_for_word($word_id, $types_for_missing);
                        }
                        $existing_types = ll_get_existing_recording_types_for_word($word_id);
                        $my_existing_types = ll_get_existing_recording_types_for_word_by_user($word_id, $current_uid);
                        $my_existing_types = ll_sort_recording_type_slugs(array_values(array_intersect($types_for_missing, $my_existing_types)));
                    }
                    $missing_types = ll_sort_recording_type_slugs($missing_types);
                    $existing_types = ll_sort_recording_type_slugs($existing_types);
                    $prompt_types = ll_sort_recording_type_slugs($types_for_missing);
                    $my_existing_types = ll_sort_recording_type_slugs($my_existing_types);

                    if (empty($missing_types)) {
                        continue;
                    }

                    $items_by_category['uncategorized']['items'][] = [
                        'id'               => 0,
                        'title'            => $word_title,
                        'image_url'        => '',
                        'category_name'    => $uncategorized_label,
                        'category_slug'    => 'uncategorized',
                        'word_id'          => $word_id,
                        'word_title'       => $word_title,
                        'word_translation' => '',
                        'use_word_display' => true,
                        'missing_types'    => $missing_types,
                        'existing_types'   => $existing_types,
                        'prompt_types'     => $prompt_types,
                        'my_existing_types'=> $my_existing_types,
                        'is_text_only'     => true,
                        'missing_audio_source_post' => intval($source_post_id),
                    ];
                }
            }
        }
    }

    uasort($items_by_category, function($a, $b) {
        $left_name = isset($a['name']) ? (string) $a['name'] : '';
        $right_name = isset($b['name']) ? (string) $b['name'] : '';
        if (function_exists('ll_tools_locale_compare_strings')) {
            return ll_tools_locale_compare_strings($left_name, $right_name);
        }
        return strcasecmp($left_name, $right_name);
    });

    if (!empty($category_slug)) {
        $target_slug = $category_slug;
        if (!$is_uncategorized_request && $active_category_term instanceof WP_Term && !is_wp_error($active_category_term)) {
            $target_slug = (string) $active_category_term->slug;
        }
        $target_slugs = $is_uncategorized_request ? ['uncategorized'] : [$target_slug];
    } else {
        $target_slugs = array_keys($items_by_category);
    }

    $result = [];
    $seen_queue_items = [];
    foreach ($target_slugs as $slug) {
        if (!isset($items_by_category[$slug])) {
            continue;
        }
        foreach ($items_by_category[$slug]['items'] as $item) {
            if (!is_array($item)) {
                $result[] = $item;
                continue;
            }

            $word_id_for_key = (int) ($item['word_id'] ?? 0);
            $image_id_for_key = (int) ($item['id'] ?? 0);
            $category_slug_for_key = (string) ($item['category_slug'] ?? $slug);
            if ($word_id_for_key > 0) {
                $dedupe_key = $category_slug_for_key . '|word:' . $word_id_for_key;
            } elseif ($image_id_for_key > 0) {
                $dedupe_key = $category_slug_for_key . '|image:' . $image_id_for_key;
            } else {
                $dedupe_key = $category_slug_for_key . '|title:' . sanitize_title((string) ($item['title'] ?? ''));
            }

            if (isset($seen_queue_items[$dedupe_key])) {
                $existing_index = (int) $seen_queue_items[$dedupe_key];
                foreach (['missing_types', 'existing_types', 'prompt_types', 'my_existing_types'] as $type_key) {
                    $merged_types = array_merge(
                        (array) ($result[$existing_index][$type_key] ?? []),
                        (array) ($item[$type_key] ?? [])
                    );
                    $result[$existing_index][$type_key] = ll_sort_recording_type_slugs(array_values(array_unique(array_filter(array_map('strval', $merged_types)))));
                }
                if (!empty($item['image_url']) && empty($result[$existing_index]['image_url'])) {
                    $result[$existing_index]['image_url'] = $item['image_url'];
                    $result[$existing_index]['id'] = $image_id_for_key;
                    $result[$existing_index]['is_text_only'] = false;
                }
                continue;
            }

            $seen_queue_items[$dedupe_key] = count($result);
            $result[] = $item;
        }
    }

    foreach ($result as &$item) {
        if (!is_array($item)) {
            continue;
        }
        $hide_keys = ll_tools_get_recording_item_hide_keys($item);
        $item['hide_key'] = !empty($hide_keys) ? (string) $hide_keys[0] : '';
    }
    unset($item);

    if (!$include_hidden) {
        $result = ll_tools_filter_hidden_recording_items($result, $current_uid);
    }

    if (function_exists('ll_tools_protect_maqqef_for_display')) {
        foreach ($result as &$item) {
            if (!is_array($item)) {
                continue;
            }

            foreach (['title', 'category_name', 'word_title', 'word_translation'] as $key) {
                if (!array_key_exists($key, $item) || $item[$key] === null) {
                    continue;
                }
                $item[$key] = ll_tools_protect_maqqef_for_display((string) $item[$key]);
            }
        }
        unset($item);
    }

    $result = ll_tools_apply_recording_prompt_hints_to_items($result);

    return $result;
}

/**
 * Return the first "words" post (ID) in the given wordset(s) that uses this image.
 */
function ll_prime_post_thumbnail_meta(array $post_ids): void {
    $post_ids = array_values(array_unique(array_filter(array_map('intval', $post_ids), static function ($post_id): bool {
        return $post_id > 0;
    })));
    if (empty($post_ids)) {
        return;
    }

    update_postmeta_cache($post_ids);
}

function ll_get_word_for_image_in_wordset(int $image_post_id, array $wordset_term_ids) {
    $attachment_id = get_post_thumbnail_id($image_post_id);
    if (!$attachment_id) {
        return 0;
    }

    $wordset_term_ids = array_map('intval', (array) $wordset_term_ids);
    sort($wordset_term_ids, SORT_NUMERIC);
    $cache_key = empty($wordset_term_ids) ? 'all' : implode(',', $wordset_term_ids);

    static $word_map_by_wordset = [];
    if (!isset($word_map_by_wordset[$cache_key])) {
        $query_args = [
            'post_type'      => 'words',
            'post_status'    => ['publish', 'draft', 'pending'], // Include draft/pending words
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_query'     => [
                'relation' => 'OR',
                [
                    'relation' => 'AND',
                    [
                        'key'     => '_thumbnail_id',
                        'compare' => 'EXISTS',
                    ],
                    [
                        'key'     => '_thumbnail_id',
                        'value'   => '',
                        'compare' => '!=',
                    ],
                ],
                [
                    'relation' => 'AND',
                    [
                        'key'     => '_ll_autopicked_image_id',
                        'compare' => 'EXISTS',
                    ],
                    [
                        'key'     => '_ll_autopicked_image_id',
                        'value'   => '',
                        'compare' => '!=',
                    ],
                ],
            ],
        ];

        if (!empty($wordset_term_ids)) {
            $query_args['tax_query'] = [[
                'taxonomy' => 'wordset',
                'field'    => 'term_id',
                'terms'    => $wordset_term_ids,
            ]];
        }

        $word_ids = get_posts($query_args);
        ll_prime_post_thumbnail_meta((array) $word_ids);
        $map = [];
        foreach ((array) $word_ids as $word_id) {
            $thumb_id = function_exists('ll_tools_get_effective_word_image_attachment_id_for_word')
                ? (int) ll_tools_get_effective_word_image_attachment_id_for_word((int) $word_id, true)
                : (int) get_post_thumbnail_id((int) $word_id);
            if ($thumb_id > 0 && !isset($map[$thumb_id])) {
                $map[$thumb_id] = (int) $word_id;
            }
        }

        $word_map_by_wordset[$cache_key] = $map;
    }

    return (int) ($word_map_by_wordset[$cache_key][$attachment_id] ?? 0);
}

/**
 * For a given word (parent of word_audio), return the recording_type slugs already present.
 */
function &ll_existing_recording_types_cache_store(): array {
    static $cache = [];
    return $cache;
}

function &ll_existing_recording_types_by_user_cache_store(): array {
    static $cache = [];
    return $cache;
}

function ll_prime_recording_type_cache_for_words(array $word_ids, int $user_id = 0, ?bool &$complete = null): void {
    global $wpdb;

    $complete = true;
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function ($word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return;
    }

    $all_cache =& ll_existing_recording_types_cache_store();
    $user_cache =& ll_existing_recording_types_by_user_cache_store();

    $words_to_prime = [];
    foreach ($word_ids as $word_id) {
        $all_cached = array_key_exists($word_id, $all_cache);
        $user_cached = ($user_id <= 0) || array_key_exists($word_id . ':' . $user_id, $user_cache);
        if (!$all_cached || !$user_cached) {
            $words_to_prime[] = $word_id;
        }
    }

    if (empty($words_to_prime)) {
        return;
    }

    $wpdb->last_error = '';
    $audio_posts = get_posts([
        'post_type'      => 'word_audio',
        'post_status'    => ['draft', 'pending', 'publish', 'private', 'inherit'],
        'perm'           => 'any',
        'posts_per_page' => -1,
        'post_parent__in'=> $words_to_prime,
        'no_found_rows'  => true,
        'cache_results'  => false,
    ]);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return;
    }
    if (empty($audio_posts)) {
        foreach ($words_to_prime as $word_id) {
            $all_cache[$word_id] = [];
            if ($user_id > 0) {
                $user_cache[$word_id . ':' . $user_id] = [];
            }
        }
        return;
    }

    $audio_post_ids = [];
    $audio_posts_by_id = [];
    foreach ((array) $audio_posts as $audio_post) {
        if (!$audio_post instanceof WP_Post) {
            continue;
        }
        $audio_post_id = (int) $audio_post->ID;
        if ($audio_post_id <= 0) {
            continue;
        }
        $audio_post_ids[] = $audio_post_id;
        $audio_posts_by_id[$audio_post_id] = $audio_post;
    }
    if (empty($audio_post_ids)) {
        foreach ($words_to_prime as $word_id) {
            $all_cache[$word_id] = [];
            if ($user_id > 0) {
                $user_cache[$word_id . ':' . $user_id] = [];
            }
        }
        return;
    }

    $wpdb->last_error = '';
    $terms = wp_get_object_terms($audio_post_ids, 'recording_type', ['fields' => 'all_with_object_id']);
    if (is_wp_error($terms) || $wpdb->last_error !== '') {
        $complete = false;
        return;
    }

    $slugs_by_audio_post = [];
    foreach ((array) $terms as $term) {
        if (!$term instanceof WP_Term) {
            continue;
        }
        $audio_post_id = isset($term->object_id) ? (int) $term->object_id : 0;
        $slug = sanitize_key($term->slug);
        if ($audio_post_id <= 0 || $slug === '') {
            continue;
        }
        if (!isset($slugs_by_audio_post[$audio_post_id])) {
            $slugs_by_audio_post[$audio_post_id] = [];
        }
        $slugs_by_audio_post[$audio_post_id][$slug] = true;
    }

    $all_types_by_word = [];
    $user_types_by_word = [];
    foreach ($audio_posts_by_id as $audio_post_id => $audio_post) {
        $word_id = (int) $audio_post->post_parent;
        if ($word_id <= 0 || !in_array($word_id, $words_to_prime, true)) {
            continue;
        }
        $slugs = array_keys($slugs_by_audio_post[$audio_post_id] ?? []);
        if (empty($slugs)) {
            continue;
        }

        if (!isset($all_types_by_word[$word_id])) {
            $all_types_by_word[$word_id] = [];
        }
        foreach ($slugs as $slug) {
            $all_types_by_word[$word_id][$slug] = true;
            if ($user_id > 0 && (int) $audio_post->post_author === $user_id) {
                if (!isset($user_types_by_word[$word_id])) {
                    $user_types_by_word[$word_id] = [];
                }
                $user_types_by_word[$word_id][$slug] = true;
            }
        }
    }

    foreach ($words_to_prime as $word_id) {
        $all_cache[$word_id] = ll_sort_recording_type_slugs(array_keys($all_types_by_word[$word_id] ?? []));
        if ($user_id > 0) {
            $user_cache[$word_id . ':' . $user_id] = ll_sort_recording_type_slugs(array_keys($user_types_by_word[$word_id] ?? []));
        }
    }
}

function ll_get_existing_recording_types_for_word(int $word_id): array {
    $cache =& ll_existing_recording_types_cache_store();
    if (isset($cache[$word_id])) {
        return $cache[$word_id];
    }

    ll_prime_recording_type_cache_for_words([$word_id]);
    if (isset($cache[$word_id])) {
        return $cache[$word_id];
    }

    $audio_posts = get_posts([
        'post_type'      => 'word_audio',
        'post_status'    => ['draft','pending','publish','private','inherit'], // count in-flight too
        'perm'           => 'any', // bypass capability gating so recorder drafts still count
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'post_parent'    => $word_id,
        'no_found_rows'  => true,
    ]);

    if (empty($audio_posts)) {
        $cache[$word_id] = [];
        return $cache[$word_id];
    }

    $terms = wp_get_object_terms(array_map('intval', $audio_posts), 'recording_type', ['fields' => 'slugs']);
    if (is_wp_error($terms) || empty($terms)) {
        $cache[$word_id] = [];
        return $cache[$word_id];
    }

    $cache[$word_id] = ll_sort_recording_type_slugs(array_values(array_unique(array_map('sanitize_key', (array) $terms))));
    return $cache[$word_id];
}

/**
 * For a given word (parent of word_audio), return the recording_type slugs missing (not recorded), limited to provided filtered types.
 * The $ignore_skipped flag is retained for backward compatibility but has no effect now that skipped types are session-only.
 *
 * @param int $word_id
 * @param array $filtered_types Slugs available for this shortcode instance
 * @param bool  $ignore_skipped Legacy flag (unused)
 * @return array
 */
function ll_get_missing_recording_types_for_word(int $word_id, array $filtered_types, bool $ignore_skipped = false): array {
    $existing = ll_get_existing_recording_types_for_word($word_id);
    $missing = array_values(array_diff($filtered_types, $existing));
    return ll_sort_recording_type_slugs($missing);
}

/**
 * Get existing recording types for a word recorded by a specific user.
 */
function ll_get_existing_recording_types_for_word_by_user(int $word_id, int $user_id): array {
    if (!$user_id) { return []; }

    $cache_key = $word_id . ':' . $user_id;
    $cache =& ll_existing_recording_types_by_user_cache_store();
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    ll_prime_recording_type_cache_for_words([$word_id], $user_id);
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    $audio_posts = get_posts([
        'post_type'      => 'word_audio',
        'post_status'    => ['draft','pending','publish','private','inherit'],
        'perm'           => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'post_parent'    => $word_id,
        'author'         => $user_id,
        'no_found_rows'  => true,
    ]);
    if (empty($audio_posts)) {
        $cache[$cache_key] = [];
        return $cache[$cache_key];
    }

    $terms = wp_get_object_terms(array_map('intval', $audio_posts), 'recording_type', ['fields' => 'slugs']);
    if (is_wp_error($terms) || empty($terms)) {
        $cache[$cache_key] = [];
        return $cache[$cache_key];
    }

    $cache[$cache_key] = ll_sort_recording_type_slugs(array_values(array_unique(array_map('sanitize_key', (array) $terms))));
    return $cache[$cache_key];
}

/**
 * User-specific missing types for a word among the provided desired/filter set.
 * The $ignore_skipped flag is retained for backward compatibility but has no effect now that skipped types are session-only.
 */
function ll_get_user_missing_recording_types_for_word(int $word_id, array $filtered_types, int $user_id, bool $ignore_skipped = false): array {
    $user_existing = ll_get_existing_recording_types_for_word_by_user($word_id, $user_id);
    $missing = array_values(array_diff($filtered_types, $user_existing));
    return ll_sort_recording_type_slugs($missing);
}

/**
 * Remaining recorder-facing types for this word in the current shortcode context.
 */
function ll_tools_get_recorder_remaining_recording_types(int $word_id, array $filtered_types, int $user_id): array {
    $desired_word = ll_tools_get_desired_recording_types_for_word($word_id);
    $desired_word = ll_sort_recording_type_slugs($desired_word);
    $filtered_types = ll_sort_recording_type_slugs(array_values(array_intersect($filtered_types, $desired_word)));

    $main_types = ll_tools_get_main_recording_types();
    $types_equal_main = empty(array_diff($filtered_types, $main_types)) && empty(array_diff($main_types, $filtered_types));

    if ($types_equal_main) {
        if (ll_tools_get_preferred_speaker_for_word($word_id)) {
            return [];
        }

        return ll_get_user_missing_recording_types_for_word($word_id, $filtered_types, $user_id);
    }

    return ll_get_missing_recording_types_for_word($word_id, $filtered_types);
}

function ll_tools_get_recording_upload_sha1_meta_key(): string {
    return '_ll_recording_upload_sha1';
}

function ll_tools_get_recording_upload_sha1_for_file(string $path): string {
    $path = trim($path);
    if ($path === '' || !is_file($path) || !is_readable($path)) {
        return '';
    }

    $hash = @hash_file('sha1', $path);
    if (!is_string($hash)) {
        return '';
    }

    $hash = strtolower(trim($hash));
    return preg_match('/^[a-f0-9]{40}$/', $hash) ? $hash : '';
}

function ll_tools_resolve_recording_upload_absolute_path(string $audio_path): string {
    $audio_path = trim($audio_path);
    if ($audio_path === '') {
        return '';
    }

    if (function_exists('ll_tools_export_resolve_audio_source_path')) {
        $resolved = (string) ll_tools_export_resolve_audio_source_path($audio_path);
        if ($resolved !== '') {
            return $resolved;
        }
    }

    $candidate = wp_normalize_path($audio_path);
    if ($candidate !== '' && is_file($candidate)) {
        return $candidate;
    }

    $upload_dir = wp_get_upload_dir();
    $base_url = isset($upload_dir['baseurl']) ? (string) $upload_dir['baseurl'] : '';
    $base_dir = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';

    if (preg_match('#^https?://#i', $audio_path)) {
        if ($base_url !== '' && strpos($audio_path, $base_url) === 0) {
            $relative = ltrim(substr($audio_path, strlen($base_url)), '/');
            $candidate = wp_normalize_path(trailingslashit($base_dir) . $relative);
            if ($candidate !== '' && is_file($candidate)) {
                return $candidate;
            }
        }

        $url_path = wp_parse_url($audio_path, PHP_URL_PATH);
        if (!is_string($url_path) || $url_path === '') {
            return '';
        }

        $audio_path = $url_path;
    }

    $audio_path = wp_normalize_path($audio_path);
    if ($audio_path === '') {
        return '';
    }

    if ($audio_path[0] === '/') {
        $candidate = wp_normalize_path(untrailingslashit(ABSPATH) . $audio_path);
    } else {
        $candidate = wp_normalize_path(untrailingslashit(ABSPATH) . '/' . ltrim($audio_path, '/'));
    }

    return is_file($candidate) ? $candidate : '';
}

function ll_tools_get_recording_upload_sha1_for_audio_post(int $audio_post_id): string {
    $audio_post_id = (int) $audio_post_id;
    if ($audio_post_id <= 0) {
        return '';
    }

    $meta_key = ll_tools_get_recording_upload_sha1_meta_key();
    $stored_hash = strtolower(trim((string) get_post_meta($audio_post_id, $meta_key, true)));
    if (preg_match('/^[a-f0-9]{40}$/', $stored_hash)) {
        return $stored_hash;
    }

    $audio_path = (string) get_post_meta($audio_post_id, 'audio_file_path', true);
    $absolute_path = ll_tools_resolve_recording_upload_absolute_path($audio_path);
    if ($absolute_path === '') {
        return '';
    }

    $hash = ll_tools_get_recording_upload_sha1_for_file($absolute_path);
    if ($hash !== '') {
        update_post_meta($audio_post_id, $meta_key, $hash);
    }

    return $hash;
}

function ll_tools_find_matching_recording_upload(int $word_id, string $recording_type, int $speaker_user_id, string $upload_sha1): int {
    $word_id = (int) $word_id;
    $recording_type = sanitize_key($recording_type);
    $speaker_user_id = (int) $speaker_user_id;
    $upload_sha1 = strtolower(trim($upload_sha1));

    if ($word_id <= 0 || !preg_match('/^[a-f0-9]{40}$/', $upload_sha1)) {
        return 0;
    }

    $query_args = [
        'post_type'      => 'word_audio',
        'post_status'    => ['draft', 'pending', 'publish', 'private', 'future', 'inherit'],
        'perm'           => 'any',
        'posts_per_page' => -1,
        'post_parent'    => $word_id,
        'no_found_rows'  => true,
    ];

    if ($recording_type !== '') {
        $query_args['tax_query'] = [[
            'taxonomy' => 'recording_type',
            'field'    => 'slug',
            'terms'    => [$recording_type],
        ]];
    }

    $candidate_posts = get_posts($query_args);
    if (empty($candidate_posts)) {
        return 0;
    }

    foreach ((array) $candidate_posts as $candidate_post) {
        if (!($candidate_post instanceof WP_Post)) {
            continue;
        }

        $candidate_post_id = (int) $candidate_post->ID;
        if ($candidate_post_id <= 0) {
            continue;
        }

        $candidate_speaker_user_id = (int) get_post_meta($candidate_post_id, 'speaker_user_id', true);
        if ($candidate_speaker_user_id <= 0) {
            $candidate_speaker_user_id = (int) $candidate_post->post_author;
        }

        if ($speaker_user_id > 0 && $candidate_speaker_user_id !== $speaker_user_id) {
            continue;
        }

        $candidate_sha1 = ll_tools_get_recording_upload_sha1_for_audio_post($candidate_post_id);
        if ($candidate_sha1 !== '' && hash_equals($candidate_sha1, $upload_sha1)) {
            return $candidate_post_id;
        }
    }

    return 0;
}

function ll_tools_build_recording_upload_dedupe_signature(int $word_id, string $recording_type, int $speaker_user_id, string $upload_sha1): string {
    $word_id = (int) $word_id;
    $recording_type = sanitize_key($recording_type);
    $speaker_user_id = (int) $speaker_user_id;
    $upload_sha1 = strtolower(trim($upload_sha1));

    if ($word_id <= 0 || !preg_match('/^[a-f0-9]{40}$/', $upload_sha1)) {
        return '';
    }

    return implode('|', [
        (string) $word_id,
        $recording_type !== '' ? $recording_type : '__none__',
        (string) max(0, $speaker_user_id),
        $upload_sha1,
    ]);
}

function ll_tools_get_recording_upload_lock_option_name(string $signature): string {
    return 'll_recording_upload_lock_' . substr(md5($signature), 0, 24);
}

function ll_tools_acquire_recording_upload_lock(string $signature, int $stale_after_seconds = 180): bool {
    $signature = trim($signature);
    if ($signature === '') {
        return false;
    }

    $option_name = ll_tools_get_recording_upload_lock_option_name($signature);
    $now = time();
    if (add_option($option_name, (string) $now, '', false)) {
        return true;
    }

    $existing = (int) get_option($option_name, 0);
    if ($existing > 0 && ($now - $existing) < max(30, $stale_after_seconds)) {
        return false;
    }

    delete_option($option_name);
    return add_option($option_name, (string) $now, '', false);
}

function ll_tools_release_recording_upload_lock(string $signature): void {
    $signature = trim($signature);
    if ($signature === '') {
        return;
    }

    delete_option(ll_tools_get_recording_upload_lock_option_name($signature));
}

function ll_tools_wait_for_matching_recording_upload(int $word_id, string $recording_type, int $speaker_user_id, string $upload_sha1, int $attempts = 8, int $sleep_microseconds = 250000): int {
    $attempts = max(1, $attempts);
    $sleep_microseconds = max(0, $sleep_microseconds);

    for ($attempt = 0; $attempt < $attempts; $attempt++) {
        $existing_audio_post_id = ll_tools_find_matching_recording_upload($word_id, $recording_type, $speaker_user_id, $upload_sha1);
        if ($existing_audio_post_id > 0) {
            return $existing_audio_post_id;
        }

        if ($attempt < ($attempts - 1) && $sleep_microseconds > 0) {
            usleep($sleep_microseconds);
        }
    }

    return 0;
}

function ll_tools_prompt_card_audio_recording_is_accessible(int $prompt_card_id, array $wordset_ids = [], int $user_id = 0, string $category_slug = ''): bool {
    $post = get_post($prompt_card_id);
    if (!($post instanceof WP_Post) || !defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') || $post->post_type !== LL_TOOLS_PROMPT_CARD_POST_TYPE) {
        return false;
    }
    if (!ll_tools_prompt_card_matches_recording_wordsets($prompt_card_id, $wordset_ids)) {
        return false;
    }

    return !empty(ll_tools_prompt_card_recorder_category_context($prompt_card_id, $wordset_ids, $user_id, $category_slug));
}

/**
 * Read the prompt's single audio slot in one fresh query. A competing upload
 * may have committed after this request cached the prompt's metadata.
 */
function ll_tools_recorder_prompt_upload_status(int $prompt_card_id, int $user_id, string $upload_sha1): array {
    $rows = ll_tools_get_prompt_card_meta_map([$prompt_card_id], [
        LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_ATTACHMENT_ID_META_KEY,
        LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_URL_META_KEY,
        LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_RECORDED_BY_META_KEY,
        LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_UPLOAD_SHA1_META_KEY,
    ], $complete);
    $meta = $rows[$prompt_card_id] ?? [];
    $attachment_id = ll_tools_normalize_prompt_card_audio_attachment_id(
        $meta[LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_ATTACHMENT_ID_META_KEY] ?? 0,
        $attachment_complete
    );
    $complete = $complete && $attachment_complete;
    $matched = $complete && $upload_sha1 !== '' && $user_id > 0
        && $user_id === (int) ($meta[LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_RECORDED_BY_META_KEY] ?? 0)
        && $upload_sha1 === ($meta[LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_UPLOAD_SHA1_META_KEY] ?? '');
    return [
        'complete' => $complete,
        'matching_attachment_id' => $matched ? $attachment_id : 0,
        'available' => $complete && !$attachment_id && empty($meta[LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_URL_META_KEY]),
    ];
}

function ll_tools_handle_prompt_card_recording_upload(int $prompt_card_id, array $file, array $upload_validation, array $wordset_ids, int $current_user_id, string $category_slug = ''): void {
    $prompt_card_id = (int) $prompt_card_id;
    if (!ll_tools_prompt_card_audio_recording_is_accessible($prompt_card_id, $wordset_ids, $current_user_id, $category_slug)) {
        wp_send_json_error(__('You do not have access to that prompt card.', 'll-tools-text-domain'), 403);
    }

    $upload_sha1 = ll_tools_get_recording_upload_sha1_for_file((string) ($file['tmp_name'] ?? ''));
    if ($upload_sha1 === '') {
        wp_send_json_error(__('Failed to save file', 'll-tools-text-domain'), 400);
    }

    // All takes compete for the same slot, even across different speakers.
    $upload_lock_signature = 'prompt_card|' . $prompt_card_id;
    $upload_lock_acquired = ll_tools_acquire_recording_upload_lock($upload_lock_signature);
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $status = ll_tools_recorder_prompt_upload_status($prompt_card_id, $current_user_id, $upload_sha1);
        if ($upload_lock_acquired || $status['matching_attachment_id'] || !$status['complete']) {
            break;
        }
        if ($attempt < 7) {
            usleep(250000);
        }
    }
    if (!$upload_lock_acquired || !$status['available']) {
        if ($upload_lock_acquired) {
            ll_tools_release_recording_upload_lock($upload_lock_signature);
        }
        if ($status['matching_attachment_id']) {
            wp_send_json_success([
                'attachment_id' => $status['matching_attachment_id'],
                'prompt_card_id' => $prompt_card_id,
                'recording_type' => ll_tools_prompt_audio_recording_type_slug(),
                'remaining_types' => [],
                'deduped' => true,
                'upload_sha1' => $upload_sha1,
            ]);
        }
        if (!$status['complete']) {
            wp_send_json_error(__('Could not check prompt audio. Please try again.', 'll-tools-text-domain'), 503);
        }
        if (!$upload_lock_acquired) {
            wp_send_json_error(__('This recording is already uploading. Please wait a moment and try again.', 'll-tools-text-domain'), 409);
        }
        wp_send_json_error(__('This prompt already has audio. Your take was not saved.', 'll-tools-text-domain'), 409);
    }

    $prompt_text = defined('LL_TOOLS_PROMPT_CARD_PROMPT_TEXT_META_KEY')
        ? sanitize_textarea_field((string) get_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_PROMPT_TEXT_META_KEY, true))
        : '';
    $title = trim($prompt_text) !== '' ? $prompt_text : get_the_title($prompt_card_id);
    if ($title === '') {
        $title = sprintf(
            /* translators: %d: prompt card post ID */
            __('Prompt card #%d', 'll-tools-text-domain'),
            $prompt_card_id
        );
    }

    $safe_title = sanitize_file_name($title);
    $safe_title = str_replace(["'", '"'], '', $safe_title);
    $safe_title = preg_replace('/[^A-Za-z0-9._-]+/', '-', $safe_title);
    $safe_title = trim($safe_title, '-_.');
    if ($safe_title === '') {
        $safe_title = 'prompt-audio';
    }

    $validated_ext = sanitize_key((string) ($upload_validation['ext'] ?? ''));
    if ($validated_ext === '') {
        $validated_ext = 'webm';
    }

    $file['name'] = $safe_title . '_' . time() . '.' . $validated_ext;
    if (!empty($upload_validation['mime'])) {
        $file['type'] = (string) $upload_validation['mime'];
    }

    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    $upload_result = wp_handle_upload($file, [
        'test_form' => false,
        'test_type' => false,
        'mimes'     => ll_tools_get_allowed_recording_upload_mimes(),
    ]);
    if (!is_array($upload_result) || !empty($upload_result['error']) || empty($upload_result['file'])) {
        if ($upload_lock_acquired) {
            ll_tools_release_recording_upload_lock($upload_lock_signature);
        }
        $upload_error = is_array($upload_result) ? (string) ($upload_result['error'] ?? '') : '';
        $status = ($upload_error !== '' && stripos($upload_error, 'file type') !== false) ? 415 : 400;
        wp_send_json_error(
            $upload_error !== ''
                ? sprintf(
                    /* translators: %s: upload subsystem error message */
                    __('Failed to save file: %s', 'll-tools-text-domain'),
                    $upload_error
                )
                : __('Failed to save file', 'll-tools-text-domain'),
            $status
        );
    }

    $filepath = (string) $upload_result['file'];
    $mime_type = ll_tools_normalize_recording_upload_mime((string) ($upload_result['type'] ?? ''));
    if ($mime_type === '') {
        $mime_type = ll_tools_normalize_recording_upload_mime((string) ($upload_validation['mime'] ?? ''));
    }
    if ($mime_type === '') {
        $mime_type = 'audio/webm';
    }
    $attachment_title = sprintf(
        /* translators: %s: prompt text or prompt card title */
        __('Prompt audio: %s', 'll-tools-text-domain'),
        $title
    );

    $attachment_id = wp_insert_attachment([
        'post_mime_type' => $mime_type,
        'post_title'     => wp_strip_all_tags($attachment_title),
        'post_content'   => '',
        'post_status'    => 'inherit',
        'post_author'    => $current_user_id,
    ], $filepath, $prompt_card_id, true);

    if (is_wp_error($attachment_id) || !$attachment_id) {
        if ($upload_lock_acquired) {
            ll_tools_release_recording_upload_lock($upload_lock_signature);
        }
        if ($filepath !== '' && is_file($filepath)) {
            @unlink($filepath);
        }
        $message = is_wp_error($attachment_id) ? $attachment_id->get_error_message() : __('Unknown insert failure', 'll-tools-text-domain');
        wp_send_json_error(sprintf(
            /* translators: %s: attachment creation error */
            __('Failed to create prompt audio attachment: %s', 'll-tools-text-domain'),
            $message
        ));
    }

    if (!function_exists('wp_generate_attachment_metadata')) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    $attachment_metadata = wp_generate_attachment_metadata((int) $attachment_id, $filepath);
    if (is_array($attachment_metadata)) {
        wp_update_attachment_metadata((int) $attachment_id, $attachment_metadata);
    }

    update_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_ATTACHMENT_ID_META_KEY, (int) $attachment_id);
    delete_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_URL_META_KEY);
    update_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_RECORDED_BY_META_KEY, $current_user_id);
    update_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_RECORDED_AT_META_KEY, current_time('mysql'));
    update_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_UPLOAD_SHA1_META_KEY, $upload_sha1);
    $status = ll_tools_recorder_prompt_upload_status($prompt_card_id, $current_user_id, $upload_sha1);
    ll_tools_release_recording_upload_lock($upload_lock_signature);
    if ($status['matching_attachment_id'] !== (int) $attachment_id) {
        wp_send_json_error(__('Could not check prompt audio. Please try again.', 'll-tools-text-domain'), 503);
    }

    wp_send_json_success([
        'attachment_id'   => (int) $attachment_id,
        'prompt_card_id'  => $prompt_card_id,
        'recording_type'  => ll_tools_prompt_audio_recording_type_slug(),
        'remaining_types' => [],
    ]);
}

function ll_tools_enqueue_recording_styles(): void {
    // Enqueue flashcard styles first so recording interface can use them
    ll_enqueue_asset_by_timestamp('/css/flashcard/base.css', 'll-flashcard-style');
    ll_enqueue_asset_by_timestamp('/css/flashcard/mode-practice.css', 'll-flashcard-mode-practice', ['ll-flashcard-style']);
    ll_enqueue_asset_by_timestamp('/css/flashcard/mode-learning.css', 'll-flashcard-mode-learning', ['ll-flashcard-style']);
    ll_enqueue_asset_by_timestamp('/css/flashcard/mode-listening.css', 'll-flashcard-mode-listening', ['ll-flashcard-style']);
    ll_enqueue_asset_by_timestamp(
        '/css/recording-interface.css',
        'll-recording-interface',
        [
            'll-flashcard-style',
            'll-flashcard-mode-practice',
            'll-flashcard-mode-learning',
            'll-flashcard-mode-listening'
        ]
    );
}

// Shortcodes render after wp_head on classic themes. Queue the recorder layout
// during the normal head pass so the first paint has the final grid geometry.
add_action('wp_enqueue_scripts', static function (): void {
    $post = get_queried_object();
    if (is_singular() && $post instanceof WP_Post && has_shortcode($post->post_content, 'audio_recording_interface')) {
        ll_enqueue_asset_by_timestamp('/css/frontend-utility-menu.css', 'll-tools-frontend-utility-menu-css');
        if (ll_tools_user_can_record()) {
            ll_tools_enqueue_recording_styles();
            ll_enqueue_asset_by_timestamp('/css/recording-history.css', 'll-recording-history');
        }
    }
}, 101);

function ll_enqueue_recording_assets($auto_process_recordings = false) {
    ll_tools_enqueue_recording_styles();
    if ($auto_process_recordings) {
        ll_enqueue_asset_by_timestamp('/css/audio-processor.css', 'll-audio-processor-css', ['ll-recording-interface']);
    }

    ll_enqueue_asset_by_timestamp('/js/locale-sort.js', 'll-tools-locale-sort', [], true);
    ll_enqueue_asset_by_timestamp('/js/audio-loudness.js', 'll-tools-audio-loudness', [], true);
    ll_enqueue_asset_by_timestamp('/js/audio-recorder.js', 'll-audio-recorder', ['ll-tools-locale-sort', 'll-tools-audio-loudness'], true);
}

/**
 * AJAX handler: Skip recording a type for a word
 */
add_action('wp_ajax_ll_skip_recording_type', 'll_skip_recording_type_handler');

function ll_skip_recording_type_handler() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in to skip recordings.', 'll-tools-text-domain'));
    }
    if (!ll_tools_user_can_record()) {
        wp_send_json_error(__('You do not have permission to skip recordings.', 'll-tools-text-domain'), 403);
    }

    $recording_type = sanitize_text_field($_POST['recording_type'] ?? '');
    $word_id = ll_tools_recorder_lookup_existing_request_word(ll_tools_get_recording_wordset_ids_from_request());
    $filtered_types = ll_tools_get_recording_type_filters_from_request()['filtered_types'];
    $remaining_missing = $word_id
        ? ll_tools_get_recorder_remaining_recording_types($word_id, $filtered_types, get_current_user_id())
        : $filtered_types;
    // Drop the skipped type for this session so the UI can move on, but do not persist anything.
    if ($recording_type) {
        $remaining_missing = array_values(array_diff($remaining_missing, [$recording_type]));
    }
    $remaining_missing = ll_sort_recording_type_slugs($remaining_missing);

    wp_send_json_success([
        'remaining_types' => $remaining_missing,
    ]);
}

/**
 * Register recording notification settings on the main LL Tools settings page.
 */
function ll_tools_register_recording_notification_settings() {
    register_setting('language-learning-tools-options', 'll_tools_recording_notification_email', [
        'type' => 'string',
        'sanitize_callback' => 'll_tools_sanitize_recording_notification_email',
        'default' => '',
    ]);

    register_setting('language-learning-tools-options', 'll_tools_recording_notification_delay_minutes', [
        'type' => 'integer',
        'sanitize_callback' => 'll_tools_sanitize_recording_notification_delay_minutes',
        'default' => 5,
    ]);
}
add_action('admin_init', 'll_tools_register_recording_notification_settings');

/**
 * Sanitize recording notification email value.
 */
function ll_tools_sanitize_recording_notification_email($value) {
    if (function_exists('ll_tools_sanitize_notification_email')) {
        return ll_tools_sanitize_notification_email(
            $value,
            'll_tools_recording_notification_email',
            'll_tools_recording_notification_email_invalid'
        );
    }

    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    $email = sanitize_email($value);
    return is_email($email) ? $email : '';
}

/**
 * Sanitize recording notification inactivity delay.
 */
function ll_tools_sanitize_recording_notification_delay_minutes($value) {
    $minutes = absint($value);
    if ($minutes < 1) {
        $minutes = 5;
    }
    if ($minutes > 1440) {
        $minutes = 1440;
    }
    return $minutes;
}

/**
 * Get first-email notification inactivity delay in minutes.
 */
function ll_tools_get_recording_notification_delay_minutes() {
    $raw = get_option('ll_tools_recording_notification_delay_minutes', null);
    $minutes = (int) $raw;

    // Migrate the legacy default (20 min) to the new first-email default (5 min).
    if ($minutes === 20) {
        $minutes = 5;
    }
    if ($minutes < 1) {
        return 5;
    }
    if ($minutes > 1440) {
        return 1440;
    }
    return $minutes;
}

/**
 * Get follow-up notification inactivity delay in minutes after the first daily email.
 */
function ll_tools_get_recording_notification_followup_delay_minutes() {
    $minutes = (int) apply_filters('ll_tools_recording_notification_followup_delay_minutes', 120);
    if ($minutes < 1) {
        return 120;
    }
    if ($minutes > 1440) {
        return 1440;
    }
    return $minutes;
}

/**
 * Check whether a recording notification email has already been sent today (site local date).
 */
function ll_tools_has_sent_recording_notification_email_today() {
    $today_local = (string) current_time('Y-m-d');
    if ($today_local === '') {
        return false;
    }

    $last_sent_local = (string) get_option('ll_tools_recording_notification_last_sent_local_date', '');
    return ($last_sent_local !== '' && $last_sent_local === $today_local);
}

/**
 * Get the active quiet-window delay in seconds (first email vs same-day follow-up).
 */
function ll_tools_get_recording_notification_delay_seconds() {
    $delay_minutes = ll_tools_has_sent_recording_notification_email_today()
        ? ll_tools_get_recording_notification_followup_delay_minutes()
        : ll_tools_get_recording_notification_delay_minutes();

    return max(MINUTE_IN_SECONDS, $delay_minutes * MINUTE_IN_SECONDS);
}

/**
 * Resolve recipient email (custom LL Tools setting, then fallback to site admin email).
 */
function ll_tools_get_recording_notification_recipient() {
    if (function_exists('ll_tools_get_admin_notification_recipient')) {
        return ll_tools_get_admin_notification_recipient();
    }

    $configured = trim((string) get_option('ll_tools_recording_notification_email', ''));
    if ($configured !== '' && is_email($configured)) {
        return $configured;
    }

    $admin_email = trim((string) get_option('admin_email'));
    return is_email($admin_email) ? $admin_email : '';
}

/**
 * Render the shared admin notification recipient row.
 */
function ll_tools_render_admin_notification_email_settings_row() {
    $configured_email = (string) get_option('ll_tools_recording_notification_email', '');
    $admin_email = (string) get_option('admin_email', '');
    ?>
    <tr valign="top">
        <th scope="row"><?php esc_html_e('Admin Notification Email', 'll-tools-text-domain'); ?></th>
        <td>
            <input
                type="email"
                name="ll_tools_recording_notification_email"
                id="ll_tools_recording_notification_email"
                value="<?php echo esc_attr($configured_email); ?>"
                class="regular-text"
            />
            <p class="description">
                <?php esc_html_e('Used for recording summaries and user registration alerts.', 'll-tools-text-domain'); ?>
            </p>
            <p class="description">
                <?php
                if ($admin_email !== '' && is_email($admin_email)) {
                    printf(
                        /* translators: %s: admin email address */
                        esc_html__('Leave blank to use the site admin email (%s).', 'll-tools-text-domain'),
                        esc_html($admin_email)
                    );
                } else {
                    esc_html_e('Leave blank to use the site admin email.', 'll-tools-text-domain');
                }
                ?>
            </p>
        </td>
    </tr>
    <?php
}
add_action('ll_tools_settings_after_translations', 'll_tools_render_admin_notification_email_settings_row', 9);

/**
 * Render the recording-summary delay row.
 */
function ll_tools_render_recording_notification_delay_settings_row() {
    $delay_minutes = ll_tools_get_recording_notification_delay_minutes();
    ?>
    <tr valign="top">
        <th scope="row"><?php esc_html_e('Recording Notification First Email Delay (minutes)', 'll-tools-text-domain'); ?></th>
        <td>
            <input
                type="number"
                name="ll_tools_recording_notification_delay_minutes"
                id="ll_tools_recording_notification_delay_minutes"
                value="<?php echo esc_attr((string) $delay_minutes); ?>"
                min="1"
                max="1440"
                step="1"
            />
            <p class="description">
                <?php esc_html_e('For the first recording email sent each day, wait this many quiet minutes after the most recent upload.', 'll-tools-text-domain'); ?>
            </p>
            <p class="description">
                <?php esc_html_e('After the first email is sent that day, follow-up summaries wait about 2 hours after recording activity stops.', 'll-tools-text-domain'); ?>
            </p>
        </td>
    </tr>
    <?php
}
add_action('ll_tools_settings_after_translations', 'll_tools_render_recording_notification_delay_settings_row', 30);

/**
 * Add word-category summary data for this audio upload into the pending notification state.
 */
function ll_tools_recording_notification_add_audio_categories_to_state(array $state, $audio_post_id) {
    $audio_post = get_post((int) $audio_post_id);
    if (!$audio_post || $audio_post->post_type !== 'word_audio') {
        return $state;
    }

    $word_id = (int) $audio_post->post_parent;
    if ($word_id <= 0) {
        return $state;
    }

    $terms = wp_get_post_terms($word_id, 'word-category');
    if (is_wp_error($terms) || empty($terms)) {
        $state['uncategorized_count'] = max(0, (int) ($state['uncategorized_count'] ?? 0)) + 1;
        return $state;
    }

    $categories = isset($state['categories']) && is_array($state['categories']) ? $state['categories'] : [];
    $added_any = false;

    foreach ($terms as $term) {
        if (!is_object($term)) {
            continue;
        }
        $term_id = isset($term->term_id) ? (int) $term->term_id : 0;
        if ($term_id <= 0) {
            continue;
        }

        $term_name = '';
        if (isset($term->name)) {
            $term_name = sanitize_text_field((string) $term->name);
        }
        if ($term_name === '') {
            $term_name = sprintf(
                /* translators: %d: term ID */
                __('Category #%d', 'll-tools-text-domain'),
                $term_id
            );
        }

        $term_key = (string) $term_id;
        if (!isset($categories[$term_key]) || !is_array($categories[$term_key])) {
            $categories[$term_key] = [
                'name' => $term_name,
                'count' => 0,
            ];
        } elseif (empty($categories[$term_key]['name'])) {
            $categories[$term_key]['name'] = $term_name;
        }

        $categories[$term_key]['count'] = max(0, (int) ($categories[$term_key]['count'] ?? 0)) + 1;
        $added_any = true;
    }

    if ($added_any) {
        $state['categories'] = $categories;
        return $state;
    }

    $state['uncategorized_count'] = max(0, (int) ($state['uncategorized_count'] ?? 0)) + 1;
    return $state;
}

/**
 * Build category summary lines for the recording notification email.
 *
 * @return string[]
 */
function ll_tools_get_recording_notification_category_summary_lines(array $state) {
    $lines = [];
    $categories = isset($state['categories']) && is_array($state['categories']) ? $state['categories'] : [];

    if (!empty($categories)) {
        uasort($categories, static function ($a, $b) {
            $count_compare = ((int) ($b['count'] ?? 0)) <=> ((int) ($a['count'] ?? 0));
            if ($count_compare !== 0) {
                return $count_compare;
            }
            return strnatcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        $all_names = [];
        foreach ($categories as $entry) {
            $name = sanitize_text_field((string) ($entry['name'] ?? ''));
            if ($name !== '') {
                $all_names[] = $name;
            }
        }

        $all_names = array_values(array_unique($all_names));
        $total_categories = count($all_names);
        if ($total_categories > 0) {
            $max_named_categories = 4;
            $shown_names = array_slice($all_names, 0, $max_named_categories);
            $shown_list = implode(', ', $shown_names);
            $remaining_count = max(0, $total_categories - count($shown_names));

            if ($remaining_count > 0) {
                $lines[] = sprintf(
                    /* translators: 1: total distinct categories, 2: shown category names, 3: remaining category count */
                    _n(
                        'Categories (%1$d total): %2$s (+%3$d more category)',
                        'Categories (%1$d total): %2$s (+%3$d more categories)',
                        $remaining_count,
                        'll-tools-text-domain'
                    ),
                    $total_categories,
                    $shown_list,
                    $remaining_count
                );
            } else {
                $lines[] = sprintf(
                    /* translators: 1: total distinct categories, 2: category names */
                    __('Categories (%1$d total): %2$s', 'll-tools-text-domain'),
                    $total_categories,
                    $shown_list
                );
            }
        }
    }

    $uncategorized_count = max(0, (int) ($state['uncategorized_count'] ?? 0));
    if ($uncategorized_count > 0) {
        $lines[] = sprintf(
            /* translators: %d: recording count */
            _n(
                'Uncategorized recording: %d',
                'Uncategorized recordings: %d',
                $uncategorized_count,
                'll-tools-text-domain'
            ),
            $uncategorized_count
        );
    }

    return $lines;
}

function ll_tools_recording_notification_is_due(array $state): bool {
    $last_upload = (int) ($state['last_upload_unix'] ?? 0);
    return $last_upload <= 0 || time() >= $last_upload + ll_tools_get_recording_notification_delay_seconds();
}

/**
 * A processor visit acknowledges uploads only during their quiet window.
 */
function ll_tools_acknowledge_recording_notification_batch_from_processor_page() {
    $state = get_option('ll_tools_recording_notification_state', []);
    if (!is_array($state)) {
        return;
    }

    $total_count = max(0, (int) ($state['total_count'] ?? 0));
    if ($total_count < 1) {
        return;
    }

    if (ll_tools_recording_notification_is_due($state)) {
        // A delayed cron runner still owes this summary, even if someone opens the processor.
        if (false === wp_next_scheduled('ll_tools_send_recording_notification_event')) {
            wp_schedule_single_event(time(), 'll_tools_send_recording_notification_event');
        }
        return;
    }

    delete_option('ll_tools_recording_notification_state');
    wp_clear_scheduled_hook('ll_tools_send_recording_notification_event');
}

/**
 * Save a successful recording upload into the pending-notification batch.
 */
function ll_tools_queue_recording_upload_notification($audio_post_id, $user_id) {
    $audio_post_id = (int) $audio_post_id;
    $user_id = (int) $user_id;
    if ($audio_post_id <= 0 || $user_id <= 0) {
        return;
    }

    $now_unix = time();
    $now_local = current_time('mysql');

    $state = get_option('ll_tools_recording_notification_state', []);
    if (!is_array($state)) {
        $state = [];
    }

    $state['total_count'] = isset($state['total_count']) ? max(0, (int) $state['total_count']) : 0;
    $state['total_count']++;

    if (empty($state['batch_started_at'])) {
        $state['batch_started_at'] = $now_local;
    }
    if (empty($state['batch_started_unix'])) {
        $state['batch_started_unix'] = $now_unix;
    }

    $state['last_upload_at'] = $now_local;
    $state['last_upload_unix'] = $now_unix;

    $users = isset($state['users']) && is_array($state['users']) ? $state['users'] : [];
    $user_key = (string) $user_id;
    if (!isset($users[$user_key]) || !is_array($users[$user_key])) {
        $display_name = '';
        $user = get_userdata($user_id);
        if ($user && !empty($user->display_name)) {
            $display_name = sanitize_text_field((string) $user->display_name);
        }
        if ($display_name === '') {
            $display_name = sprintf(
                /* translators: %d: user ID */
                __('User #%d', 'll-tools-text-domain'),
                $user_id
            );
        }
        $users[$user_key] = [
            'display_name' => $display_name,
            'count' => 0,
        ];
    }
    $users[$user_key]['count'] = max(0, (int) ($users[$user_key]['count'] ?? 0)) + 1;
    $state['users'] = $users;

    $state = ll_tools_recording_notification_add_audio_categories_to_state($state, $audio_post_id);

    update_option('ll_tools_recording_notification_state', $state, false);
    ll_tools_schedule_recording_notification_event();
}

/**
 * Schedule (or reschedule) the summary notification email.
 */
function ll_tools_schedule_recording_notification_event() {
    wp_clear_scheduled_hook('ll_tools_send_recording_notification_event');

    $delay_seconds = ll_tools_get_recording_notification_delay_seconds();
    wp_schedule_single_event(time() + $delay_seconds, 'll_tools_send_recording_notification_event');
}

/**
 * Cron callback for sending recording summary notification email.
 */
function ll_tools_send_recording_notification_email() {
    $state = get_option('ll_tools_recording_notification_state', []);
    if (!is_array($state)) {
        return;
    }

    $total_count = isset($state['total_count']) ? max(0, (int) $state['total_count']) : 0;
    if ($total_count < 1) {
        delete_option('ll_tools_recording_notification_state');
        return;
    }

    if (!ll_tools_recording_notification_is_due($state)) {
        ll_tools_schedule_recording_notification_event();
        return;
    }

    $recipient = ll_tools_get_recording_notification_recipient();
    if ($recipient === '') {
        return;
    }

    $site_name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $subject = sprintf(
        /* translators: 1: site name, 2: number of recordings */
        _n(
            '[%1$s] %2$d new recording is ready for processing',
            '[%1$s] %2$d new recordings are ready for processing',
            $total_count,
            'll-tools-text-domain'
        ),
        $site_name,
        $total_count
    );

    $users = isset($state['users']) && is_array($state['users']) ? $state['users'] : [];
    uasort($users, function ($a, $b) {
        return ((int) ($b['count'] ?? 0)) <=> ((int) ($a['count'] ?? 0));
    });

    $lines = [];
    $lines[] = sprintf(
        /* translators: %d: number of new recordings */
        _n(
            '%d new audio recording was uploaded through the recording interface.',
            '%d new audio recordings were uploaded through the recording interface.',
            $total_count,
            'll-tools-text-domain'
        ),
        $total_count
    );
    $lines[] = '';

    if (!empty($users)) {
        $lines[] = __('Recorders:', 'll-tools-text-domain');
        foreach ($users as $entry) {
            $display_name = isset($entry['display_name']) ? sanitize_text_field((string) $entry['display_name']) : __('Unknown user', 'll-tools-text-domain');
            $user_count = max(0, (int) ($entry['count'] ?? 0));
            $lines[] = sprintf(
                /* translators: 1: display name, 2: recording count */
                _n(
                    '- %1$s (%2$d recording)',
                    '- %1$s (%2$d recordings)',
                    $user_count,
                    'll-tools-text-domain'
                ),
                $display_name,
                $user_count
            );
        }
        $lines[] = '';
    }

    $category_lines = ll_tools_get_recording_notification_category_summary_lines($state);
    if (!empty($category_lines)) {
        foreach ($category_lines as $category_line) {
            $lines[] = $category_line;
        }
        $lines[] = '';
    }

    if (!empty($state['batch_started_at'])) {
        $lines[] = sprintf(
            /* translators: %s: date/time */
            __('Batch started: %s', 'll-tools-text-domain'),
            (string) $state['batch_started_at']
        );
    }
    if (!empty($state['last_upload_at'])) {
        $lines[] = sprintf(
            /* translators: %s: date/time */
            __('Most recent upload: %s', 'll-tools-text-domain'),
            (string) $state['last_upload_at']
        );
    }
    $lines[] = '';
    $lines[] = __('Review and process recordings:', 'll-tools-text-domain');
    $lines[] = admin_url('tools.php?page=ll-audio-processor');

    $headers = ['Content-Type: text/plain; charset=UTF-8'];
    $sent = wp_mail($recipient, $subject, implode("\n", $lines), $headers);

    if ($sent) {
        update_option('ll_tools_recording_notification_last_sent_local_date', (string) current_time('Y-m-d'), false);
        delete_option('ll_tools_recording_notification_state');
        return;
    }

    // Keep state and try again after another quiet window if sending fails.
    ll_tools_schedule_recording_notification_event();
}
add_action('ll_tools_send_recording_notification_event', 'll_tools_send_recording_notification_email');

/**
 * AJAX handler: Upload recording and create word_audio post
 */
add_action('wp_ajax_ll_upload_recording', 'll_handle_recording_upload');

function ll_tools_save_preserved_original_recording_upload(array $file, string $safe_title, int $timestamp) {
    $upload_validation = ll_tools_validate_recording_upload_file($file);
    if (empty($upload_validation['valid'])) {
        $message = (string) ($upload_validation['error'] ?? '');
        if ($message === '') {
            $message = __('Invalid original audio upload.', 'll-tools-text-domain');
        }
        return new WP_Error('invalid_original_audio', $message, [
            'status' => max(400, (int) ($upload_validation['status'] ?? 400)),
        ]);
    }

    $validated_ext = sanitize_key((string) ($upload_validation['ext'] ?? ''));
    if ($validated_ext === '') {
        $validated_ext = 'webm';
    }

    $file['name'] = $safe_title . '_' . $timestamp . '_original.' . $validated_ext;
    if (!empty($upload_validation['mime'])) {
        $file['type'] = (string) $upload_validation['mime'];
    }

    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    $upload_result = wp_handle_upload($file, [
        'test_form' => false,
        'test_type' => false,
        'mimes' => ll_tools_get_allowed_recording_upload_mimes(),
    ]);
    if (!is_array($upload_result) || !empty($upload_result['error']) || empty($upload_result['file'])) {
        $upload_error = is_array($upload_result) ? (string) ($upload_result['error'] ?? '') : '';
        $message = $upload_error !== ''
            ? sprintf(
                /* translators: %s: upload subsystem error message */
                __('Failed to save original audio: %s', 'll-tools-text-domain'),
                $upload_error
            )
            : __('Failed to save original audio.', 'll-tools-text-domain');
        return new WP_Error('original_audio_save_failed', $message, [
            'status' => ($upload_error !== '' && stripos($upload_error, 'file type') !== false) ? 415 : 400,
        ]);
    }

    $filepath = (string) $upload_result['file'];
    $relative_path = str_replace(
        wp_normalize_path(untrailingslashit(ABSPATH)),
        '',
        wp_normalize_path($filepath)
    );

    return [
        'file_path' => $filepath,
        'relative_path' => $relative_path,
    ];
}

function ll_handle_recording_upload() {
    check_ajax_referer('ll_upload_recording', 'nonce');
    ll_tools_recorder_apply_ajax_locale();

    if (!is_user_logged_in()) {
        wp_send_json_error(__('You must be logged in to upload recordings', 'll-tools-text-domain'));
    }
    if (!current_user_can('view_ll_tools')) {
        wp_send_json_error(__('You do not have permission to upload recordings', 'll-tools-text-domain'));
    }
    if (!current_user_can('upload_files')) {
        wp_send_json_error(__('You do not have permission to upload recordings', 'll-tools-text-domain'));
    }

    $current_user_id = get_current_user_id();
    $auto_processed_request = isset($_POST['auto_processed']) ? sanitize_text_field($_POST['auto_processed']) : '';
    $auto_processed_request = ($auto_processed_request === '1');
    $user_recording_config = function_exists('ll_get_user_recording_config')
        ? ll_get_user_recording_config($current_user_id)
        : [];
    $auto_process_allowed = is_array($user_recording_config) && !empty($user_recording_config['auto_process_recordings']);
    $auto_publish = $auto_processed_request && $auto_process_allowed;

    if (empty($_FILES['audio'])) {
        wp_send_json_error(__('Missing data', 'll-tools-text-domain'));
    }

    $upload_validation = ll_tools_validate_recording_upload_file((array) $_FILES['audio']);
    if (empty($upload_validation['valid'])) {
        $status = max(400, (int) ($upload_validation['status'] ?? 400));
        $message = (string) ($upload_validation['error'] ?? '');
        if ($message === '') {
            $message = __('Invalid audio upload.', 'll-tools-text-domain');
        }
        wp_send_json_error($message, $status);
    }

    $image_id       = intval($_POST['image_id'] ?? 0);
    $word_id        = intval($_POST['word_id'] ?? 0);
    $prompt_card_id = absint($_POST['prompt_card_id'] ?? 0);
    $recording_type = sanitize_text_field($_POST['recording_type'] ?? 'isolation');
    $word_title     = sanitize_text_field($_POST['word_title'] ?? '');
    $posted_ids     = ll_tools_get_recording_wordset_ids_from_request();
    $type_filters   = ll_tools_get_recording_type_filters_from_request();
    $filtered_types = $type_filters['filtered_types'];
    $request_category_slug = sanitize_title((string) ($_POST['category_slug'] ?? ($_POST['active_category'] ?? '')));

    if ($request_category_slug !== '' && $request_category_slug !== 'uncategorized' && function_exists('ll_tools_user_can_view_category')) {
        $request_category_term = ll_tools_recorder_resolve_category_term_for_wordsets($request_category_slug, $posted_ids, false);
        if ($request_category_term instanceof WP_Term && !is_wp_error($request_category_term) && !ll_tools_user_can_view_category($request_category_term, $current_user_id)) {
            wp_send_json_error(__('You do not have access to that category.', 'll-tools-text-domain'), 403);
        }
    }

    if ($prompt_card_id > 0) {
        ll_tools_handle_prompt_card_recording_upload($prompt_card_id, (array) $_FILES['audio'], $upload_validation, $posted_ids, $current_user_id, $request_category_slug);
        return;
    }

    if (!$image_id && !$word_id) {
        if ($word_title === '') {
            wp_send_json_error(__('Missing image_id or word_id', 'll-tools-text-domain'));
        }
    }

    if ($image_id) {
        $image_post = get_post($image_id);
        if (!$image_post || $image_post->post_type !== 'word_images') {
            error_log('Upload step: Invalid image ID');
            wp_send_json_error(__('Invalid image ID', 'll-tools-text-domain'));
        }
        if (function_exists('ll_tools_recorder_resolve_accessible_category_context')) {
            $image_category_context = ll_tools_recorder_resolve_accessible_category_context(0, $image_id, $current_user_id, $posted_ids);
            if (empty($image_category_context)) {
                wp_send_json_error(__('You do not have access to that category.', 'll-tools-text-domain'), 403);
            }
        }
        $title = $image_post->post_title;
        $word_id = ll_tools_resolve_recorder_word_for_image_request($image_id, $image_post, $word_id, $posted_ids);
        if (is_wp_error($word_id)) {
            if ($word_id->get_error_code() === 'invalid_word_id') {
                wp_send_json_error($word_id->get_error_message(), 409);
            }
            error_log('Upload step: Failed to find/create word post: ' . $word_id->get_error_message());
            wp_send_json_error(sprintf(
                __('Failed to find/create word post: %s', 'll-tools-text-domain'),
                $word_id->get_error_message()
            ));
        }
        $word_id = (int) $word_id;
    } else {
        if ($word_id) {
            $word_post = get_post($word_id);
            if (!$word_post || $word_post->post_type !== 'words') {
                error_log('Upload step: Invalid word ID');
                wp_send_json_error(__('Invalid word ID', 'll-tools-text-domain'));
            }
            if (function_exists('ll_tools_recorder_resolve_accessible_category_context')) {
                $word_category_context = ll_tools_recorder_resolve_accessible_category_context($word_id, 0, $current_user_id, $posted_ids);
                if (empty($word_category_context)) {
                    wp_send_json_error(__('You do not have access to that category.', 'll-tools-text-domain'), 403);
                }
            }
            $title = $word_post->post_title;
        } else {
            $created_word_id = ll_find_or_create_word_by_title($word_title, $posted_ids);
            if (is_wp_error($created_word_id)) {
                error_log('Upload step: Failed to create word post: ' . $created_word_id->get_error_message());
                wp_send_json_error(sprintf(
                    __('Failed to create word post: %s', 'll-tools-text-domain'),
                    $created_word_id->get_error_message()
                ));
            }
            $word_id = (int) $created_word_id;
            $title = $word_title;
        }
    }

    if (function_exists('ll_tools_recorder_resolve_accessible_category_context')) {
        $accessible_category_context = ll_tools_recorder_resolve_accessible_category_context($word_id, $image_id, $current_user_id, $posted_ids);
        if (empty($accessible_category_context)) {
            wp_send_json_error(__('You do not have access to that category.', 'll-tools-text-domain'), 403);
        }
    }

    $file       = (array) $_FILES['audio'];
    $upload_sha1 = ll_tools_get_recording_upload_sha1_for_file((string) ($file['tmp_name'] ?? ''));
    $upload_lock_signature = ll_tools_build_recording_upload_dedupe_signature($word_id, $recording_type, $current_user_id, $upload_sha1);
    $upload_lock_acquired = false;

    if ($upload_lock_signature !== '') {
        $upload_lock_acquired = ll_tools_acquire_recording_upload_lock($upload_lock_signature);
        if (!$upload_lock_acquired) {
            $existing_audio_post_id = ll_tools_wait_for_matching_recording_upload($word_id, $recording_type, $current_user_id, $upload_sha1);
            if ($existing_audio_post_id > 0) {
                $remaining_missing = ll_tools_get_recorder_remaining_recording_types($word_id, $filtered_types, $current_user_id);
                wp_send_json_success([
                    'audio_post_id'   => (int) $existing_audio_post_id,
                    'word_id'         => (int) $word_id,
                    'recording_type'  => $recording_type,
                    'remaining_types' => $remaining_missing,
                    'deduped'         => true,
                ]);
            }

            wp_send_json_error(__('This recording is already uploading. Please wait a moment and try again.', 'll-tools-text-domain'), 409);
        }

        $existing_audio_post_id = ll_tools_find_matching_recording_upload($word_id, $recording_type, $current_user_id, $upload_sha1);
        if ($existing_audio_post_id > 0) {
            ll_tools_release_recording_upload_lock($upload_lock_signature);
            $remaining_missing = ll_tools_get_recorder_remaining_recording_types($word_id, $filtered_types, $current_user_id);
            wp_send_json_success([
                'audio_post_id'   => (int) $existing_audio_post_id,
                'word_id'         => (int) $word_id,
                'recording_type'  => $recording_type,
                'remaining_types' => $remaining_missing,
                'deduped'         => true,
            ]);
        }
    }

    $safe_title = sanitize_file_name($title);
    // Extra hardening for edge-case titles (quotes, exotic punctuation)
    $safe_title = str_replace(array("'", '"'), '', $safe_title);
    $safe_title = preg_replace('/[^A-Za-z0-9._-]+/', '-', $safe_title);
    $safe_title = trim($safe_title, '-_.');
    if ($safe_title === '') {
        $safe_title = 'recording';
    }
    $timestamp  = time();

    $word_wordset_ids = function_exists('ll_tools_get_post_wordset_ids')
        ? ll_tools_get_post_wordset_ids((int) $word_id)
        : [];
    $original_audio_wordset_ids = !empty($posted_ids)
        ? array_merge($posted_ids, $word_wordset_ids)
        : $word_wordset_ids;
    $original_audio_wordset_ids = function_exists('ll_tools_normalize_wordset_setting_ids')
        ? ll_tools_normalize_wordset_setting_ids($original_audio_wordset_ids)
        : array_values(array_unique(array_filter(array_map('intval', (array) $original_audio_wordset_ids), static function (int $id): bool {
            return $id > 0;
        })));
    $preserve_original_audio = function_exists('ll_tools_should_keep_original_audio_for_wordsets')
        && ll_tools_should_keep_original_audio_for_wordsets($original_audio_wordset_ids);
    $original_upload_result = null;
    if ($preserve_original_audio && $auto_publish) {
        if (empty($_FILES['original_audio'])) {
            if ($upload_lock_acquired) {
                ll_tools_release_recording_upload_lock($upload_lock_signature);
            }
            wp_send_json_error(__('Original audio source was not included with the processed upload.', 'll-tools-text-domain'), 400);
        }

        $original_upload_result = ll_tools_save_preserved_original_recording_upload(
            (array) $_FILES['original_audio'],
            $safe_title,
            $timestamp
        );
        if (is_wp_error($original_upload_result)) {
            if ($upload_lock_acquired) {
                ll_tools_release_recording_upload_lock($upload_lock_signature);
            }
            $error_data = $original_upload_result->get_error_data();
            $status = is_array($error_data) ? (int) ($error_data['status'] ?? 400) : 400;
            wp_send_json_error($original_upload_result->get_error_message(), max(400, $status));
        }
    }

    $validated_ext = sanitize_key((string) ($upload_validation['ext'] ?? ''));
    if ($validated_ext === '') {
        $validated_ext = 'webm';
    }
    $filename = $safe_title . '_' . $timestamp . '.' . $validated_ext;
    $file['name'] = $filename;
    if (!empty($upload_validation['mime'])) {
        $file['type'] = (string) $upload_validation['mime'];
    }

    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    $upload_result = wp_handle_upload($file, [
        'test_form' => false,
        // We already enforce extension, MIME, size, and audio-content checks above.
        // Disable duplicate core MIME validation here to avoid false rejections
        // for valid recorder blobs on hosts with strict/legacy MIME mappings.
        'test_type' => false,
        'mimes' => ll_tools_get_allowed_recording_upload_mimes(),
    ]);
    if (!is_array($upload_result) || !empty($upload_result['error']) || empty($upload_result['file'])) {
        if ($upload_lock_acquired) {
            ll_tools_release_recording_upload_lock($upload_lock_signature);
        }
        if (is_array($original_upload_result) && !empty($original_upload_result['file_path']) && file_exists((string) $original_upload_result['file_path'])) {
            @unlink((string) $original_upload_result['file_path']);
        }
        $upload_error = is_array($upload_result) ? (string) ($upload_result['error'] ?? '') : '';
        error_log('Upload step: Failed to save file' . ($upload_error !== '' ? ': ' . $upload_error : ''));
        $status = ($upload_error !== '' && stripos($upload_error, 'file type') !== false) ? 415 : 400;
        if ($upload_error !== '') {
            wp_send_json_error(
                sprintf(
                    /* translators: %s: upload subsystem error message */
                    __('Failed to save file: %s', 'll-tools-text-domain'),
                    $upload_error
                ),
                $status
            );
        }
        wp_send_json_error(__('Failed to save file', 'll-tools-text-domain'), $status);
    }
    $filepath = (string) $upload_result['file'];

    $relative_path = str_replace(
        wp_normalize_path(untrailingslashit(ABSPATH)),
        '',
        wp_normalize_path($filepath)
    );

    $audio_post_id = wp_insert_post([
        'post_title'  => $title,
        'post_type'   => 'word_audio',
        'post_status' => $auto_publish ? 'publish' : 'draft',
        'post_parent' => $word_id,
        'post_author' => $current_user_id,
    ]);
    if (is_wp_error($audio_post_id) || !$audio_post_id) {
        if ($upload_lock_acquired) {
            ll_tools_release_recording_upload_lock($upload_lock_signature);
        }
        $err_msg = is_wp_error($audio_post_id) ? $audio_post_id->get_error_message() : 'Unknown insert failure';
        if (is_string($filepath) && $filepath !== '' && file_exists($filepath)) {
            @unlink($filepath);
        }
        if (is_array($original_upload_result) && !empty($original_upload_result['file_path']) && file_exists((string) $original_upload_result['file_path'])) {
            @unlink((string) $original_upload_result['file_path']);
        }
        error_log('Upload step: Failed to create word_audio post: ' . $err_msg);
        wp_send_json_error(sprintf(
            __('Failed to create word_audio post: %s', 'll-tools-text-domain'),
            $err_msg
        ));
    }

    $extension = '.' . strtolower((string) pathinfo($filepath, PATHINFO_EXTENSION));
    if ($extension === '.') {
        $extension = '.' . $validated_ext;
    }

    update_post_meta($audio_post_id, 'audio_file_path', $relative_path);
    if ($preserve_original_audio && function_exists('ll_tools_store_original_audio_file_path')) {
        if ($auto_publish && is_array($original_upload_result) && !empty($original_upload_result['relative_path'])) {
            ll_tools_store_original_audio_file_path((int) $audio_post_id, (string) $original_upload_result['relative_path'], 'recorder_raw');
        } elseif (!$auto_publish) {
            ll_tools_store_original_audio_file_path((int) $audio_post_id, $relative_path, 'recorder_upload');
        }
    }
    update_post_meta($audio_post_id, 'speaker_user_id', $current_user_id);
    update_post_meta($audio_post_id, 'recording_date', current_time('mysql'));
    if ($upload_sha1 !== '') {
        update_post_meta($audio_post_id, ll_tools_get_recording_upload_sha1_meta_key(), $upload_sha1);
    }
    if ($auto_publish) {
        update_post_meta($audio_post_id, '_ll_processed_audio_date', current_time('mysql'));
    } else {
        update_post_meta($audio_post_id, '_ll_needs_audio_processing', '1');
    }
    update_post_meta($audio_post_id, '_ll_raw_recording_format', $extension);

    if (!empty($recording_type)) {
        wp_set_object_terms($audio_post_id, $recording_type, 'recording_type');
    }

    if ($auto_publish) {
        $parent_word = get_post($word_id);
        if ($parent_word && $parent_word->post_status !== 'publish') {
            wp_update_post([
                'ID'          => $word_id,
                'post_status' => 'publish',
            ]);
        }
    }

    $remaining_missing = ll_tools_get_recorder_remaining_recording_types($word_id, $filtered_types, $current_user_id);

    if (function_exists('ll_remove_missing_audio_instance')) {
        $title_wordset_ids = function_exists('ll_tools_get_post_wordset_ids')
            ? ll_tools_get_post_wordset_ids((int) $word_id)
            : [];
        // Match the normalization pipeline used when populating the cache (normalize case, then sanitize)
        $normalized_for_cache = $title;
        if (function_exists('ll_normalize_case')) {
            $normalized_for_cache = ll_normalize_case($normalized_for_cache, $title_wordset_ids);
        }
        if (function_exists('ll_missing_audio_sanitize_word_text')) {
            $normalized_for_cache = ll_missing_audio_sanitize_word_text($normalized_for_cache);
        }

        // Canonicalize apostrophes to avoid smart-quote vs straight-quote mismatches
        $canonicalize_apostrophes = function ($text) {
            return str_replace(
                array("\u{2019}", "\u{2018}", "\u{201B}", "\u{02BC}", "\u{FF07}"),
                "'",
                (string) $text
            );
        };

        $candidates = [];
        if (is_string($normalized_for_cache) && $normalized_for_cache !== '') {
            $candidates[] = $normalized_for_cache;
            $candidates[] = $canonicalize_apostrophes($normalized_for_cache);
            // Version without apostrophes to catch legacy keys
            $candidates[] = preg_replace("/['’ʼ`´]/u", '', $normalized_for_cache);
        }
        // Fall back to raw title variants in case earlier cache entries were stored differently
        if ($title !== '') {
            $candidates[] = $title;
            $candidates[] = $canonicalize_apostrophes($title);
            $candidates[] = preg_replace("/['’ʼ`´]/u", '', $title);
            if (function_exists('ll_normalize_case')) {
                $norm = ll_normalize_case($title, $title_wordset_ids);
                $candidates[] = $norm;
                $candidates[] = $canonicalize_apostrophes($norm);
                $candidates[] = preg_replace("/['’ʼ`´]/u", '', $norm);
            }
        }

        foreach (array_unique(array_filter($candidates, function ($v) { return is_string($v) && $v !== ''; })) as $cand) {
            ll_remove_missing_audio_instance($cand);
        }
    }

    $should_notify = apply_filters(
        'll_tools_should_queue_recording_notification',
        !$auto_publish,
        (int) $audio_post_id,
        (int) $word_id,
        (int) $current_user_id
    );
    if ($should_notify) {
        ll_tools_queue_recording_upload_notification((int) $audio_post_id, (int) $current_user_id);
    }

    if ($upload_lock_acquired) {
        ll_tools_release_recording_upload_lock($upload_lock_signature);
    }

    wp_send_json_success([
        'audio_post_id'   => (int) $audio_post_id,
        'word_id'         => (int) $word_id,
        'recording_type'  => $recording_type,
        'remaining_types' => ll_sort_recording_type_slugs($remaining_missing),
    ]);
}

/**
 * Find existing word post for an image, or create one
 */
function ll_tools_recorder_word_is_in_wordset_scope(int $word_id, array $wordset_ids, ?bool &$complete = null): bool {
    global $wpdb;

    $complete = true;
    $word_id = (int) $word_id;
    $wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    if ($word_id <= 0 || empty($wordset_ids)) {
        return $word_id > 0;
    }

    $wpdb->last_error = '';
    $word_wordset_ids = wp_get_post_terms($word_id, 'wordset', ['fields' => 'ids']);
    if (is_wp_error($word_wordset_ids) || $wpdb->last_error !== '') {
        $complete = false;
        return false;
    }
    if (empty($word_wordset_ids)) {
        return false;
    }

    $word_wordset_ids = array_values(array_filter(array_map('intval', (array) $word_wordset_ids), static function (int $id): bool {
        return $id > 0;
    }));

    return !empty(array_intersect($word_wordset_ids, $wordset_ids));
}

// Reads may use an existing wordset copy but must never create one.
function ll_tools_recorder_resolve_image_id(int $image_id, int $wordset_id, bool $lookup_only): int {
    if ($wordset_id <= 0 || !function_exists('ll_tools_get_effective_word_image_id_for_wordset')) {
        return $image_id;
    }
    if (!$lookup_only) {
        return ll_tools_get_effective_word_image_id_for_wordset($image_id, $wordset_id) ?: $image_id;
    }
    if (!ll_tools_is_wordset_isolation_enabled() || ll_tools_get_word_image_wordset_owner_id($image_id) === $wordset_id) {
        return $image_id;
    }
    $source = ll_tools_get_word_image_isolation_source_id($image_id);
    return ll_tools_get_existing_isolated_word_image_copy_id($source, $wordset_id) ?: $image_id;
}

function ll_tools_recorder_word_matches_image_request(int $word_id, int $image_id, array $wordset_ids, bool $lookup_only = false): bool {
    $word_id = (int) $word_id;
    $image_id = (int) $image_id;
    if ($word_id <= 0 || $image_id <= 0) {
        return false;
    }

    $word_post = get_post($word_id);
    if (!($word_post instanceof WP_Post) || $word_post->post_type !== 'words') {
        return false;
    }
    if (!ll_tools_recorder_word_is_in_wordset_scope($word_id, $wordset_ids)) {
        return false;
    }

    $image_post = get_post($image_id);
    if (!($image_post instanceof WP_Post) || $image_post->post_type !== 'word_images') {
        return false;
    }

    $wordset_ids = ll_tools_recorder_normalize_wordset_ids($wordset_ids);
    $primary_wordset_id = (int) ($wordset_ids[0] ?? 0);
    $effective_id = ll_tools_recorder_resolve_image_id($image_id, $primary_wordset_id, $lookup_only);
    $image_ids_to_match = array_unique([$image_id, $effective_id]);

    // Canonical resolution can backfill image metadata for older words.
    $canonical_image_id = !$lookup_only && function_exists('ll_tools_get_canonical_word_image_post_id_for_word')
        ? (int) ll_tools_get_canonical_word_image_post_id_for_word($word_id, true)
        : 0;
    if ($canonical_image_id > 0 && in_array($canonical_image_id, $image_ids_to_match, true)) {
        return true;
    }

    $autopicked_image_id = (int) get_post_meta($word_id, '_ll_autopicked_image_id', true);
    if ($autopicked_image_id > 0 && in_array($autopicked_image_id, $image_ids_to_match, true)) {
        return true;
    }

    $word_attachment_id = (int) get_post_thumbnail_id($word_id);
    if ($word_attachment_id <= 0) {
        return false;
    }

    foreach ($image_ids_to_match as $candidate_image_id) {
        if ((int) get_post_thumbnail_id((int) $candidate_image_id) === $word_attachment_id) {
            return true;
        }
    }

    return false;
}

function ll_tools_resolve_recorder_word_for_image_request(int $image_id, $image_post, int $posted_word_id, array $wordset_ids) {
    // A stale queue must never redirect a take to another word sharing the
    // picture. Only image-only prompts may find or create a word.
    if ($posted_word_id !== 0) {
        return ll_tools_recorder_word_matches_image_request($posted_word_id, $image_id, $wordset_ids, true)
            ? $posted_word_id
            : new WP_Error('invalid_word_id', __('Invalid word ID.', 'll-tools-text-domain'));
    }

    return ll_find_or_create_word_for_image($image_id, $image_post, $wordset_ids);
}

function ll_find_or_create_word_for_image($image_id, $image_post, $wordset_ids, bool $lookup_only = false) {
    $wordset_ids = array_values(array_filter(array_map('intval', (array) $wordset_ids), static function (int $id): bool {
        return $id > 0;
    }));
    $primary_wordset_id = (int) ($wordset_ids[0] ?? 0);
    $requested_image_id = (int) $image_id;
    $image_id = ll_tools_recorder_resolve_image_id($requested_image_id, $primary_wordset_id, $lookup_only);
    if ($image_id !== $requested_image_id) {
        $image_post = get_post($image_id);
    }

    $attachment_id = get_post_thumbnail_id($image_id);

    if (!$attachment_id) {
        return new WP_Error('no_attachment', __('Image has no attachment', 'll-tools-text-domain'));
    }

    $image_ids_to_match = array_values(array_unique(array_filter([
        $requested_image_id,
        (int) $image_id,
    ], static function (int $id): bool {
        return $id > 0;
    })));

    if (!empty($image_ids_to_match)) {
        $linked_query_args = [
            'post_type'      => 'words',
            'post_status'    => ['publish', 'draft', 'pending'],
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_query'     => [[
                'key'     => '_ll_autopicked_image_id',
                'value'   => $image_ids_to_match,
                'compare' => 'IN',
            ]],
        ];

        if (!empty($wordset_ids)) {
            $linked_query_args['tax_query'] = [[
                'taxonomy' => 'wordset',
                'field'    => 'term_id',
                'terms'    => array_map('intval', $wordset_ids),
            ]];
        }

        $linked_words = get_posts($linked_query_args);
        if (!empty($linked_words)) {
            $linked_word_id = (int) $linked_words[0];
            if ($lookup_only) {
                return $linked_word_id;
            }
            if ($linked_word_id > 0 && function_exists('ll_tools_normalize_word_categories_for_isolation')) {
                ll_tools_normalize_word_categories_for_isolation($linked_word_id, false);
            }
            return $linked_word_id;
        }
    }

    // Check if a word already exists with this image IN THE SPECIFIED WORDSET
    $query_args = [
        'post_type' => 'words',
        'post_status' => ['publish', 'draft', 'pending'],
        'posts_per_page' => 1,
        'fields' => 'ids',
        'meta_query' => [[
            'key' => '_thumbnail_id',
            'value' => $attachment_id,
        ]],
    ];

    // Filter by wordset if specified
    if (!empty($wordset_ids)) {
        $query_args['tax_query'] = [[
            'taxonomy' => 'wordset',
            'field'    => 'term_id',
            'terms'    => array_map('intval', $wordset_ids),
        ]];
    }

    $existing_words = get_posts($query_args);
    if ($lookup_only) {
        return (int) ($existing_words[0] ?? 0);
    }

    if (!empty($existing_words)) {
        $existing_word_id = (int) $existing_words[0];
        if ($existing_word_id > 0 && function_exists('ll_tools_normalize_word_categories_for_isolation')) {
            ll_tools_normalize_word_categories_for_isolation($existing_word_id, false);
        }
        if ($existing_word_id > 0 && $image_id > 0) {
            update_post_meta($existing_word_id, '_ll_autopicked_image_id', (int) $image_id);
        }
        return $existing_word_id;
    }

    // Create new word post
    $word_id = wp_insert_post([
        'post_title'  => $image_post->post_title,
        'post_type'   => 'words',
        'post_status' => 'draft',
    ]);

    if (is_wp_error($word_id)) {
        return $word_id;
    }

    // Set the featured image
    set_post_thumbnail($word_id, $attachment_id);

    // Copy categories from image to word
    $categories = wp_get_post_terms($image_id, 'word-category', ['fields' => 'ids']);
    if (!is_wp_error($categories) && !empty($categories)) {
        if ($primary_wordset_id > 0 && function_exists('ll_tools_get_isolated_category_ids_for_wordsets')) {
            $categories = ll_tools_get_isolated_category_ids_for_wordsets(array_map('intval', (array) $categories), [$primary_wordset_id]);
        }
        if (function_exists('ll_tools_filter_category_ids_for_user')) {
            $categories = ll_tools_filter_category_ids_for_user(array_map('intval', (array) $categories), get_current_user_id());
        }
        wp_set_object_terms($word_id, $categories, 'word-category');
    }

    // Assign to wordset before writing locale-scoped translation metadata.
    if (!empty($wordset_ids)) {
        wp_set_object_terms($word_id, $wordset_ids, 'wordset');
    }

    if (function_exists('ll_tools_update_word_target_text')) {
        ll_tools_update_word_target_text((int) $word_id, (string) $image_post->post_title, true);
    }

    // Copy translation from image if present
    $img_translation = get_post_meta($image_id, 'word_translation', true);
    if (!empty($img_translation)) {
        if (function_exists('ll_tools_update_word_default_translation_text')) {
            ll_tools_update_word_default_translation_text((int) $word_id, (string) $img_translation, true);
        } else {
            update_post_meta($word_id, 'word_translation', $img_translation);
        }
    }

    if ($image_id > 0) {
        update_post_meta($word_id, '_ll_autopicked_image_id', (int) $image_id);
    }

    return $word_id;
}

/**
 * Find an existing word by exact title or create a new one (draft) with the default wordset.
 *
 * @param string $word_title
 * @param array  $wordset_ids
 * @return int|WP_Error
 */
function ll_find_or_create_word_by_title($word_title, $wordset_ids = []) {
    $word_title = ll_sanitize_word_title_text($word_title);
    if ($word_title === '') {
        return new WP_Error('empty_title', __('Missing word title', 'll-tools-text-domain'));
    }

    $wordset_ids = array_values(array_filter(array_map('intval', (array) $wordset_ids), static function (int $id): bool {
        return $id > 0;
    }));

    // Try to find existing by exact title
    if (!empty($wordset_ids) && function_exists('ll_tools_find_existing_word_post_by_title_in_wordsets')) {
        $matching_post = ll_tools_find_existing_word_post_by_title_in_wordsets($word_title, $wordset_ids);
        if ($matching_post instanceof WP_Post) {
            $word_id = (int) $matching_post->ID;
            if ($word_id > 0 && function_exists('ll_tools_normalize_word_categories_for_isolation')) {
                ll_tools_normalize_word_categories_for_isolation($word_id, false);
            }
            return $word_id;
        }
    }

    if (empty($wordset_ids) && function_exists('ll_find_post_by_exact_title')) {
        $maybe = ll_find_post_by_exact_title($word_title, 'words');
        if ($maybe) {
            return (int) $maybe->ID;
        }
    }

    if (empty($wordset_ids)) {
        $default_id = ll_get_default_wordset_term_id();
        if ($default_id) {
            $wordset_ids = [$default_id];
        }
    }

    $word_id = wp_insert_post([
        'post_title'  => $word_title,
        'post_type'   => 'words',
        'post_status' => 'draft',
    ]);

    if (is_wp_error($word_id)) {
        return $word_id;
    }

    if (!empty($wordset_ids)) {
        wp_set_object_terms($word_id, $wordset_ids, 'wordset');
    }

    return (int) $word_id;
}

/**
 * Strip shortcodes while keeping their inner content intact.
 *
 * @param string $text
 * @return string
 */
function ll_strip_shortcodes_preserve_content($text) {
    if (!function_exists('get_shortcode_regex')) {
        return $text;
    }

    $pattern = '/' . get_shortcode_regex() . '/s';
    $previous = null;

    while ($previous !== $text) {
        $previous = $text;
        $text = preg_replace_callback($pattern, function ($m) {
            // Respect escaped shortcodes [[tag]]
            if ($m[1] === '[' && $m[6] === ']') {
                return substr($m[0], 1, -1);
            }
            // Group 5 is the inner content of enclosing shortcodes.
            return isset($m[5]) ? $m[5] : '';
        }, $text);
    }

    return $text;
}

/**
 * Sanitize a word title by stripping shortcodes, HTML, parentheses, and extra whitespace.
 *
 * @param string $text
 * @return string
 */
function ll_sanitize_word_title_text($text) {
    $text = (string) $text;
    if (function_exists('ll_tools_strip_display_word_joiners')) {
        $text = ll_tools_strip_display_word_joiners($text);
    }
    // Remove shortcode wrappers while keeping the inner text (e.g., color tags)
    $text = ll_strip_shortcodes_preserve_content($text);
    // Strip BBCode-style or unknown bracket tags (e.g., [color]...[/color])
    $text = preg_replace('/\[[^\]]+\]/u', '', $text);
    $text = wp_kses_decode_entities($text);
    // Strip HTML tags
    $text = wp_strip_all_tags($text);
    // Remove anything in parentheses (multiple occurrences)
    $text = preg_replace('/\s*\([^)]*\)/u', '', $text);
    // Collapse whitespace
    $text = preg_replace('/\s+/u', ' ', $text);
    return trim($text);
}
