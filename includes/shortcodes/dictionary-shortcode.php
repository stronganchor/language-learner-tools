<?php
if (!defined('WPINC')) { die; }

if (!defined('LL_TOOLS_DICTIONARY_AJAX_CACHE_BUILD_LOCK_OPTION_PREFIX')) {
    define('LL_TOOLS_DICTIONARY_AJAX_CACHE_BUILD_LOCK_OPTION_PREFIX', '_ll_tools_dictionary_ajax_cache_lock_');
}
if (!defined('LL_TOOLS_DICTIONARY_PUBLIC_FILTER_MAX_RAW_BYTES_HARD')) {
    define('LL_TOOLS_DICTIONARY_PUBLIC_FILTER_MAX_RAW_BYTES_HARD', 8192);
}
if (!defined('LL_TOOLS_DICTIONARY_PUBLIC_FILTER_MAX_VALUES_HARD')) {
    define('LL_TOOLS_DICTIONARY_PUBLIC_FILTER_MAX_VALUES_HARD', 64);
}
if (!defined('LL_TOOLS_DICTIONARY_PUBLIC_FILTER_MAX_VALUE_BYTES_HARD')) {
    define('LL_TOOLS_DICTIONARY_PUBLIC_FILTER_MAX_VALUE_BYTES_HARD', 512);
}

function ll_tools_dictionary_shortcode_query_keys(): array {
    return [
        'letter',
        'll_dictionary_q',
        'll_dictionary_scope',
        'll_dictionary_page',
        'll_dictionary_letter',
        'll_dictionary_pos',
        'll_dictionary_source',
        'll_dictionary_dialect',
        'll_dictionary_entry',
    ];
}

function ll_tools_dictionary_live_search_min_chars(): int {
    return max(1, (int) apply_filters('ll_tools_dictionary_live_search_min_chars', 1));
}

function ll_tools_dictionary_live_search_debounce_ms(): int {
    $debounce_ms = (int) apply_filters('ll_tools_dictionary_live_search_debounce_ms', 400);

    return max(300, min(1000, $debounce_ms));
}

function ll_tools_dictionary_request_timeout_ms(): int {
    $timeout_ms = (int) apply_filters('ll_tools_dictionary_request_timeout_ms', 15000);

    return max(3000, min(30000, $timeout_ms));
}

function ll_tools_dictionary_public_search_max_length(): int {
    $max_length = (int) apply_filters('ll_tools_dictionary_public_search_max_length', 80);

    return max(20, min(191, $max_length));
}

/**
 * Return bounded raw-input limits for public dictionary query arguments.
 *
 * These limits apply before unslashing, sanitization, registry hydration,
 * cache-key generation, SQL construction, or rate-limit reservation.
 *
 * @return array<string,array{max_raw_bytes:int,max_values:int,max_value_bytes:int}>
 */
function ll_tools_dictionary_public_filter_limits(): array {
    $defaults = [
        'll_dictionary_q' => [
            'max_raw_bytes' => 512,
            'max_values' => 1,
            'max_value_bytes' => 512,
        ],
        'll_dictionary_scope' => [
            'max_raw_bytes' => 512,
            'max_values' => 8,
            'max_value_bytes' => 80,
        ],
        'll_dictionary_page' => [
            'max_raw_bytes' => 12,
            'max_values' => 1,
            'max_value_bytes' => 12,
        ],
        'll_dictionary_letter' => [
            'max_raw_bytes' => 32,
            'max_values' => 1,
            'max_value_bytes' => 32,
        ],
        'letter' => [
            'max_raw_bytes' => 32,
            'max_values' => 1,
            'max_value_bytes' => 32,
        ],
        'll_dictionary_pos' => [
            'max_raw_bytes' => 2048,
            'max_values' => 32,
            'max_value_bytes' => 96,
        ],
        'll_dictionary_source' => [
            'max_raw_bytes' => 4096,
            'max_values' => 32,
            'max_value_bytes' => 191,
        ],
        'll_dictionary_dialect' => [
            'max_raw_bytes' => 128,
            'max_values' => 1,
            'max_value_bytes' => 128,
        ],
        'll_dictionary_entry' => [
            'max_raw_bytes' => 20,
            'max_values' => 1,
            'max_value_bytes' => 20,
        ],
        'entry_id' => [
            'max_raw_bytes' => 20,
            'max_values' => 1,
            'max_value_bytes' => 20,
        ],
    ];
    $filtered = apply_filters('ll_tools_dictionary_public_filter_limits', $defaults);
    $filtered = is_array($filtered) ? $filtered : [];
    $limits = [];

    foreach ($defaults as $key => $fallback) {
        $candidate = isset($filtered[$key]) && is_array($filtered[$key])
            ? $filtered[$key]
            : [];
        $limits[$key] = [
            'max_raw_bytes' => max(1, min(
                LL_TOOLS_DICTIONARY_PUBLIC_FILTER_MAX_RAW_BYTES_HARD,
                (int) ($candidate['max_raw_bytes'] ?? $fallback['max_raw_bytes'])
            )),
            'max_values' => max(1, min(
                LL_TOOLS_DICTIONARY_PUBLIC_FILTER_MAX_VALUES_HARD,
                (int) ($candidate['max_values'] ?? $fallback['max_values'])
            )),
            'max_value_bytes' => max(1, min(
                LL_TOOLS_DICTIONARY_PUBLIC_FILTER_MAX_VALUE_BYTES_HARD,
                (int) ($candidate['max_value_bytes'] ?? $fallback['max_value_bytes'])
            )),
        ];
    }

    return $limits;
}

/**
 * Validate one raw public dictionary filter without normalizing its values.
 *
 * @param mixed $raw_value
 */
function ll_tools_dictionary_public_filter_input_error(string $key, $raw_value): ?WP_Error {
    $limits = ll_tools_dictionary_public_filter_limits();
    if (!isset($limits[$key])) {
        return null;
    }

    $limit = $limits[$key];
    $is_multi_value = in_array($key, [
        'll_dictionary_scope',
        'll_dictionary_pos',
        'll_dictionary_source',
    ], true);
    if (!$is_multi_value && is_array($raw_value)) {
        return new WP_Error(
            'll_tools_dictionary_filter_input_invalid',
            __('Invalid request.', 'll-tools-text-domain'),
            ['parameter' => $key, 'reason' => 'shape']
        );
    }

    $raw_values = is_array($raw_value) ? $raw_value : [$raw_value];
    if (count($raw_values) > $limit['max_values']) {
        return new WP_Error(
            'll_tools_dictionary_filter_input_too_large',
            __('Invalid request.', 'll-tools-text-domain'),
            ['parameter' => $key, 'reason' => 'cardinality']
        );
    }

    $raw_bytes = 0;
    $value_count = 0;
    $token_pattern = $key === 'll_dictionary_scope' ? '/[\s,|]+/' : '/[\s,|_]+/';

    foreach ($raw_values as $raw_item) {
        if (!is_scalar($raw_item) && $raw_item !== null) {
            return new WP_Error(
                'll_tools_dictionary_filter_input_invalid',
                __('Invalid request.', 'll-tools-text-domain'),
                ['parameter' => $key, 'reason' => 'shape']
            );
        }

        $raw_item = (string) $raw_item;
        $raw_bytes += strlen($raw_item);
        if ($raw_bytes > $limit['max_raw_bytes']) {
            return new WP_Error(
                'll_tools_dictionary_filter_input_too_large',
                __('Invalid request.', 'll-tools-text-domain'),
                ['parameter' => $key, 'reason' => 'raw_bytes']
            );
        }

        if ($is_multi_value) {
            $tokens = preg_split($token_pattern, $raw_item, -1, PREG_SPLIT_NO_EMPTY);
            $tokens = is_array($tokens) ? $tokens : [];
        } else {
            $tokens = $raw_item === '' ? [] : [$raw_item];
        }
        foreach ($tokens as $token) {
            if (strlen((string) $token) > $limit['max_value_bytes']) {
                return new WP_Error(
                    'll_tools_dictionary_filter_input_too_large',
                    __('Invalid request.', 'll-tools-text-domain'),
                    ['parameter' => $key, 'reason' => 'value_bytes']
                );
            }
        }
        $value_count += count($tokens);
        if ($value_count > $limit['max_values']) {
            return new WP_Error(
                'll_tools_dictionary_filter_input_too_large',
                __('Invalid request.', 'll-tools-text-domain'),
                ['parameter' => $key, 'reason' => 'cardinality']
            );
        }
    }

    return null;
}

/**
 * Return the first invalid public dictionary filter in one request.
 *
 * @param array<string,mixed> $source
 */
function ll_tools_dictionary_public_filter_request_error(array $source): ?WP_Error {
    foreach (array_keys(ll_tools_dictionary_public_filter_limits()) as $key) {
        if (!array_key_exists($key, $source)) {
            continue;
        }

        $error = ll_tools_dictionary_public_filter_input_error($key, $source[$key]);
        if ($error instanceof WP_Error) {
            return $error;
        }
    }

    return null;
}

/**
 * Drop only invalid public dictionary filters to their safe default states.
 *
 * @param array<string,mixed> $source
 * @return array<string,mixed>
 */
function ll_tools_dictionary_public_filter_bounded_request(array $source): array {
    foreach (array_keys(ll_tools_dictionary_public_filter_limits()) as $key) {
        if (
            array_key_exists($key, $source)
            && ll_tools_dictionary_public_filter_input_error($key, $source[$key]) instanceof WP_Error
        ) {
            unset($source[$key]);
        }
    }

    return $source;
}

/**
 * Reject oversized public AJAX filters before cache or query preparation.
 *
 * @param array<string,mixed> $source
 */
function ll_tools_dictionary_reject_invalid_public_filters_ajax(array $source): void {
    $error = ll_tools_dictionary_public_filter_request_error($source);
    if (!($error instanceof WP_Error)) {
        return;
    }

    $data = $error->get_error_data();
    wp_send_json_error([
        'code' => $error->get_error_code(),
        'message' => $error->get_error_message(),
        'parameter' => is_array($data) ? (string) ($data['parameter'] ?? '') : '',
    ], 400);
}

function ll_tools_dictionary_public_search_is_noise(string $search): bool {
    $search = trim($search);
    if ($search === '') {
        return false;
    }

    if (preg_match('/(?:https?:\/\/|www\.|\/wp-|xmlrpc\.php|wp-login\.php|\.php\b|<[^>]+>)/i', $search) === 1) {
        return true;
    }

    return preg_match('/[\p{L}\p{N}]/u', $search) !== 1;
}

function ll_tools_dictionary_normalize_public_search(string $search): string {
    $search = trim(sanitize_text_field($search));
    if ($search === '') {
        return '';
    }

    $search = preg_replace('/\s+/u', ' ', $search);
    $search = is_string($search) ? trim($search) : '';
    if ($search === '' || ll_tools_dictionary_public_search_is_noise($search)) {
        return '';
    }

    $max_length = ll_tools_dictionary_public_search_max_length();
    if (function_exists('mb_substr')) {
        $search = mb_substr($search, 0, $max_length, 'UTF-8');
    } else {
        $search = substr($search, 0, $max_length);
    }

    return trim($search);
}

function ll_tools_dictionary_enqueue_assets(): void {
    static $script_localized = false;

    if (function_exists('ll_tools_enqueue_public_assets')) {
        ll_tools_enqueue_public_assets();
    }
    ll_enqueue_asset_by_timestamp('/css/dictionary-shortcode.css', 'll-tools-dictionary-shortcode', ['ll-tools-style']);
    if (ll_tools_simple_view_requested()) {
        // The basic reader preserves the server form, language and filters.
        return;
    }
    ll_enqueue_asset_by_timestamp('/js/dictionary-shortcode.js', 'll-tools-dictionary-shortcode-script', [], true);

    if (!$script_localized && wp_script_is('ll-tools-dictionary-shortcode-script', 'enqueued')) {
        wp_localize_script('ll-tools-dictionary-shortcode-script', 'llToolsDictionary', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'minChars' => ll_tools_dictionary_live_search_min_chars(),
            'debounceMs' => ll_tools_dictionary_live_search_debounce_ms(),
            'request_timeout_ms' => ll_tools_dictionary_request_timeout_ms(),
            'loadingCards' => 3,
            'cacheSize' => 24,
            'loadingLabel' => __('Loading dictionary results...', 'll-tools-text-domain'),
            'detailLoadingLabel' => __('Loading dictionary entry...', 'll-tools-text-domain'),
            'toolbarLoadingLabel' => __('Loading dictionary filters...', 'll-tools-text-domain'),
            'entryTitleRequiredLabel' => __('Enter a dictionary entry title.', 'll-tools-text-domain'),
            'entryDefinitionRequiredLabel' => __('Enter a definition.', 'll-tools-text-domain'),
            'entrySavingLabel' => __('Saving...', 'll-tools-text-domain'),
            'entryErrorLabel' => __('Unable to save this dictionary entry right now.', 'll-tools-text-domain'),
            'readError' => __('Dictionary results could not be loaded.', 'll-tools-text-domain'),
            'retry' => __('Retry', 'll-tools-text-domain'),
        ]);
        $script_localized = true;
    }
}

function ll_tools_dictionary_shortcode_maybe_enqueue_assets(): void {
    if (is_admin() || !is_singular()) {
        return;
    }

    $post = get_queried_object();
    if (!$post instanceof WP_Post || empty($post->post_content)) {
        return;
    }

    $content = (string) $post->post_content;
    $has_shortcode = has_shortcode($content, 'll_dictionary')
        || has_shortcode($content, 'dictionary_search')
        || has_shortcode($content, 'dictionary_browser');
    if (!$has_shortcode) {
        return;
    }

    ll_tools_dictionary_enqueue_assets();
}
add_action('wp_enqueue_scripts', 'll_tools_dictionary_shortcode_maybe_enqueue_assets', 120);

function ll_tools_dictionary_shortcode_resolve_wordset_id($raw_wordset = ''): int {
    $raw_wordset = is_string($raw_wordset) ? trim($raw_wordset) : '';
    if ($raw_wordset !== '' && function_exists('ll_tools_resolve_wordset_term_id')) {
        $resolved = (int) ll_tools_resolve_wordset_term_id($raw_wordset);
        if ($resolved > 0) {
            return $resolved;
        }
    }

    if ($raw_wordset !== '' && is_numeric($raw_wordset)) {
        return (int) $raw_wordset;
    }

    return 0;
}

function ll_tools_dictionary_current_user_can_view_wordset_id(int $wordset_id): bool {
    $wordset_id = max(0, (int) $wordset_id);
    if ($wordset_id <= 0) {
        return true;
    }

    if (!function_exists('ll_tools_user_can_view_wordset')) {
        return true;
    }

    return ll_tools_user_can_view_wordset($wordset_id, (int) get_current_user_id());
}

function ll_tools_dictionary_send_wordset_forbidden_ajax(): void {
    wp_send_json_error([
        'message' => __('You do not have permission to view this dictionary word set.', 'll-tools-text-domain'),
    ], 403);
}

function ll_tools_dictionary_get_current_base_url(): string {
    $base_url = (string) remove_query_arg(ll_tools_dictionary_shortcode_query_keys(), get_pagenum_link(1, false));
    if (function_exists('ll_tools_dictionary_strip_noise_query_args_from_url')) {
        $base_url = ll_tools_dictionary_strip_noise_query_args_from_url($base_url);
    }

    return $base_url;
}

function ll_tools_dictionary_preserve_non_dictionary_query_inputs(): string {
    $exclude = array_flip(ll_tools_dictionary_shortcode_query_keys());
    $html = '';

    foreach ($_GET as $key => $value) {
        if (
            !is_string($key)
            || isset($exclude[$key])
            || (function_exists('ll_tools_dictionary_is_noise_query_key') && ll_tools_dictionary_is_noise_query_key($key))
        ) {
            continue;
        }
        if (is_array($value)) {
            continue;
        }
        $html .= '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr(wp_unslash((string) $value)) . '">';
    }

    return $html;
}

function ll_tools_dictionary_build_url(string $base_url, array $args = []): string {
    $query_args = [];
    foreach ($args as $key => $value) {
        if (!is_string($key)) {
            continue;
        }

        if ($key === 'll_dictionary_scope') {
            $scope_value = ll_tools_dictionary_shortcode_build_scope_query_value($value);
            if ($scope_value === '') {
                continue;
            }

            $query_args[$key] = $scope_value;
            continue;
        }

        if ($key === 'll_dictionary_pos') {
            $pos_value = ll_tools_dictionary_shortcode_build_pos_query_value($value);
            if ($pos_value === '') {
                continue;
            }

            $query_args[$key] = $pos_value;
            continue;
        }

        if ($key === 'll_dictionary_source') {
            $source_value = ll_tools_dictionary_shortcode_build_source_query_value($value);
            if ($source_value === '') {
                continue;
            }

            $query_args[$key] = $source_value;
            continue;
        }

        $string_value = is_scalar($value) ? trim((string) $value) : '';
        if ($string_value === '' || ($key === 'll_dictionary_page' && (int) $string_value <= 1)) {
            continue;
        }

        $query_args[$key] = $string_value;
    }

    return (string) add_query_arg($query_args, $base_url);
}

/**
 * Resolve the current UI language code from the active LL Tools locale.
 */
function ll_tools_dictionary_shortcode_get_current_ui_language(): string {
    $locale = function_exists('get_locale') ? (string) get_locale() : '';
    if ($locale === '' && function_exists('determine_locale')) {
        $locale = (string) determine_locale();
    }
    if ($locale === '') {
        return '';
    }

    if (function_exists('ll_tools_normalize_switcher_locale_code')) {
        $locale = ll_tools_normalize_switcher_locale_code($locale);
    } else {
        $locale = str_replace('-', '_', trim($locale));
    }

    $language = strtolower((string) strtok($locale, '_'));
    return preg_match('/^[a-z]{2,3}$/', $language) === 1 ? $language : '';
}

/**
 * Resolve which gloss languages should be preferred in dictionary summaries.
 *
 * @return string[]
 */
function ll_tools_dictionary_shortcode_resolve_preferred_languages(int $wordset_id = 0, string $raw_gloss_langs = ''): array {
    $languages = [];

    $parts = preg_split('/[\s,|]+/', trim($raw_gloss_langs), -1, PREG_SPLIT_NO_EMPTY);
    if (is_array($parts)) {
        foreach ($parts as $part) {
            $language_key = function_exists('ll_tools_dictionary_normalize_language_key')
                ? ll_tools_dictionary_normalize_language_key((string) $part)
                : strtolower(trim((string) $part));
            if ($language_key === '' || in_array($language_key, $languages, true)) {
                continue;
            }
            $languages[] = $language_key;
        }
    }

    if (empty($languages)) {
        $ui_language = ll_tools_dictionary_shortcode_get_current_ui_language();
        if ($ui_language !== '') {
            $languages[] = $ui_language;
        }
    }

    if ($wordset_id > 0 && function_exists('ll_tools_get_wordset_translation_language')) {
        $wordset_language = (string) ll_tools_get_wordset_translation_language([$wordset_id]);
        $language_key = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key($wordset_language)
            : strtolower(trim($wordset_language));
        if ($language_key !== '' && !in_array($language_key, $languages, true)) {
            $languages[] = $language_key;
        }
    }

    return $languages;
}

/**
 * Resolve visible translation languages from the checked scope UI.
 *
 * @param array<int,string> $search_scopes
 * @return string[]
 */
function ll_tools_dictionary_shortcode_resolve_display_languages(array $search_scopes, int $wordset_id = 0, string $raw_gloss_langs = ''): array {
    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes($search_scopes);
    $scope_languages = function_exists('ll_tools_dictionary_search_scopes_translation_languages')
        ? ll_tools_dictionary_search_scopes_translation_languages($search_scopes)
        : [];
    $preferred_languages = ll_tools_dictionary_shortcode_resolve_preferred_languages($wordset_id, $raw_gloss_langs);

    $resolved_languages = [];
    foreach ($preferred_languages as $language) {
        $language_key = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key((string) $language)
            : strtolower(trim((string) $language));
        if ($language_key === '' || in_array($language_key, $resolved_languages, true)) {
            continue;
        }
        if (!empty($scope_languages) && !in_array($language_key, $scope_languages, true)) {
            continue;
        }

        $resolved_languages[] = $language_key;
    }

    foreach ($scope_languages as $language) {
        $language_key = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key((string) $language)
            : strtolower(trim((string) $language));
        if ($language_key === '' || in_array($language_key, $resolved_languages, true)) {
            continue;
        }

        $resolved_languages[] = $language_key;
    }

    if (!empty($resolved_languages)) {
        return $resolved_languages;
    }

    return $preferred_languages;
}

/**
 * Resolve the current dictionary search scope from request/query input.
 */
function ll_tools_dictionary_shortcode_resolve_search_scope(string $raw_scope = ''): string {
    if (function_exists('ll_tools_dictionary_normalize_search_scope')) {
        return ll_tools_dictionary_normalize_search_scope($raw_scope);
    }

    $raw_scope = trim(strtolower($raw_scope));
    return $raw_scope !== '' ? $raw_scope : 'all';
}

/**
 * Return search-scope options for the public dictionary toolbar.
 *
 * @return array<int,array{value:string,label:string}>
 */
function ll_tools_dictionary_get_search_scope_options(): array {
    return [
        [
            'value' => 'headword',
            'label' => __('Zazaki', 'll-tools-text-domain'),
        ],
        [
            'value' => 'tr',
            'label' => __('Türkçe', 'll-tools-text-domain'),
        ],
        [
            'value' => 'en',
            'label' => __('English', 'll-tools-text-domain'),
        ],
        [
            'value' => 'de',
            'label' => __('Deutsch', 'll-tools-text-domain'),
        ],
    ];
}

/**
 * Return the ordered set of search scopes exposed by the public checkbox UI.
 *
 * @return string[]
 */
function ll_tools_dictionary_shortcode_get_available_search_scopes(): array {
    return array_values(array_filter(array_map(static function (array $option): string {
        return trim((string) ($option['value'] ?? ''));
    }, ll_tools_dictionary_get_search_scope_options())));
}

/**
 * Resolve one or more submitted dictionary search scopes for the public UI.
 *
 * @param string|string[] $raw_scope
 * @return string[]
 */
function ll_tools_dictionary_shortcode_resolve_search_scopes($raw_scope = []): array {
    $available_scopes = ll_tools_dictionary_shortcode_get_available_search_scopes();
    if (empty($available_scopes)) {
        return ['all'];
    }

    $normalized_scopes = function_exists('ll_tools_dictionary_normalize_search_scopes')
        ? ll_tools_dictionary_normalize_search_scopes($raw_scope)
        : [ll_tools_dictionary_shortcode_resolve_search_scope(is_scalar($raw_scope) ? (string) $raw_scope : '')];

    if (in_array('all', $normalized_scopes, true)) {
        return $available_scopes;
    }

    $selected_scopes = [];
    foreach ($available_scopes as $scope) {
        if (in_array($scope, $normalized_scopes, true)) {
            $selected_scopes[] = $scope;
        }
    }

    return !empty($selected_scopes) ? $selected_scopes : $available_scopes;
}

/**
 * Resolve submitted search scopes from a request array.
 *
 * @param array<string,mixed> $source
 * @return string[]
 */
function ll_tools_dictionary_shortcode_resolve_search_scopes_from_request(array $source): array {
    if (!array_key_exists('ll_dictionary_scope', $source)) {
        return ll_tools_dictionary_shortcode_resolve_search_scopes([]);
    }
    if (ll_tools_dictionary_public_filter_input_error('ll_dictionary_scope', $source['ll_dictionary_scope']) instanceof WP_Error) {
        return ll_tools_dictionary_shortcode_resolve_search_scopes([]);
    }

    $raw_scope = wp_unslash($source['ll_dictionary_scope']);
    if (is_array($raw_scope)) {
        return ll_tools_dictionary_shortcode_resolve_search_scopes(array_map('sanitize_text_field', array_map('strval', $raw_scope)));
    }

    return ll_tools_dictionary_shortcode_resolve_search_scopes(sanitize_text_field((string) $raw_scope));
}

/**
 * Determine whether the selected scopes match the default "all checked" UI state.
 *
 * @param string[] $search_scopes
 */
function ll_tools_dictionary_shortcode_uses_default_search_scopes(array $search_scopes): bool {
    $available_scopes = ll_tools_dictionary_shortcode_get_available_search_scopes();
    $resolved_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes($search_scopes);

    return count($resolved_scopes) === count($available_scopes)
        && empty(array_diff($available_scopes, $resolved_scopes))
        && empty(array_diff($resolved_scopes, $available_scopes));
}

/**
 * Convert the selected scopes to one compact query-string value.
 *
 * @param string|string[] $search_scopes
 */
function ll_tools_dictionary_shortcode_build_scope_query_value($search_scopes): string {
    $resolved_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes($search_scopes);
    if (ll_tools_dictionary_shortcode_uses_default_search_scopes($resolved_scopes)) {
        return '';
    }

    return implode(',', $resolved_scopes);
}

/**
 * Split one compact dictionary filter value into known selected values.
 *
 * @param mixed    $raw_value
 * @param string[] $known_values
 * @return string[]
 */
function ll_tools_dictionary_shortcode_split_compact_filter_values($raw_value, array $known_values = []): array {
    $raw_values = is_array($raw_value)
        ? $raw_value
        : preg_split('/[\s,|]+/', (string) $raw_value, -1, PREG_SPLIT_NO_EMPTY);
    $known_values = array_values(array_filter(array_map('sanitize_title', array_map('strval', $known_values))));
    $resolved = [];
    $resolved_lookup = [];

    $add_value = static function (string $value) use (&$resolved, &$resolved_lookup): void {
        $value = sanitize_title($value);
        if ($value !== '' && $value !== 'all' && !isset($resolved_lookup[$value])) {
            $resolved_lookup[$value] = true;
            $resolved[] = $value;
        }
    };

    foreach ((array) $raw_values as $value) {
        $value = trim((string) $value);
        if ($value === '' || strtolower($value) === 'all') {
            continue;
        }

        if (strpos($value, '_') !== false && !empty($known_values)) {
            $remaining = $value;
            foreach ($known_values as $known_value) {
                if ($known_value === '') {
                    continue;
                }

                $pattern = '/(?:^|_)' . preg_quote($known_value, '/') . '(?=_|$)/';
                if (preg_match($pattern, $value) === 1) {
                    $add_value($known_value);
                    $remaining = trim((string) preg_replace($pattern, '_', $remaining), '_');
                }
            }

            if ($remaining === '') {
                continue;
            }
        }

        $add_value($value);
    }

    return $resolved;
}

/**
 * Resolve selected part-of-speech filters from request data.
 *
 * @return string[]
 */
function ll_tools_dictionary_shortcode_resolve_pos_slugs_from_request(array $source, int $wordset_id = 0): array {
    if (!array_key_exists('ll_dictionary_pos', $source)) {
        return [];
    }
    if (ll_tools_dictionary_public_filter_input_error('ll_dictionary_pos', $source['ll_dictionary_pos']) instanceof WP_Error) {
        return [];
    }

    $known_slugs = [];
    if (function_exists('ll_tools_dictionary_get_pos_filter_options')) {
        foreach (ll_tools_dictionary_get_pos_filter_options($wordset_id) as $option) {
            if (!is_array($option)) {
                continue;
            }
            $slug = sanitize_title((string) ($option['slug'] ?? ''));
            if ($slug !== '') {
                $known_slugs[] = $slug;
            }
        }
    }

    $pos_slugs = ll_tools_dictionary_shortcode_split_compact_filter_values(wp_unslash($source['ll_dictionary_pos']), $known_slugs);
    if (!empty($known_slugs) && count(array_intersect($known_slugs, $pos_slugs)) >= count($known_slugs)) {
        return [];
    }

    return $pos_slugs;
}

/**
 * Convert selected part-of-speech filters to one compact query-string value.
 *
 * @param string|string[] $pos_slugs
 */
function ll_tools_dictionary_shortcode_build_pos_query_value($pos_slugs): string {
    return implode('_', ll_tools_dictionary_shortcode_split_compact_filter_values($pos_slugs));
}

/**
 * Resolve one or more selected dictionary source filters from request data.
 */
function ll_tools_dictionary_shortcode_resolve_source_ids_from_request(array $source): array {
    if (!array_key_exists('ll_dictionary_source', $source)) {
        return [];
    }
    if (ll_tools_dictionary_public_filter_input_error('ll_dictionary_source', $source['ll_dictionary_source']) instanceof WP_Error) {
        return [];
    }

    $raw_value = wp_unslash($source['ll_dictionary_source']);
    $raw_values = is_array($raw_value)
        ? $raw_value
        : preg_split('/[\s,|]+/', (string) $raw_value, -1, PREG_SPLIT_NO_EMPTY);
    $source_registry = function_exists('ll_tools_get_dictionary_source_registry')
        ? ll_tools_get_dictionary_source_registry()
        : [];
    $registered_source_ids = array_map(static function ($source_id): string {
        return function_exists('ll_tools_dictionary_normalize_source_id')
            ? ll_tools_dictionary_normalize_source_id((string) $source_id)
            : sanitize_title((string) $source_id);
    }, array_keys(is_array($source_registry) ? $source_registry : []));
    $registered_source_ids = array_values(array_filter(array_unique($registered_source_ids)));
    $source_ids = [];
    $source_id_lookup = [];

    $register_source_id = static function (string $source_id) use (&$source_ids, &$source_id_lookup): void {
        $source_id = function_exists('ll_tools_dictionary_normalize_source_id')
            ? ll_tools_dictionary_normalize_source_id($source_id)
            : sanitize_title($source_id);
        if ($source_id !== '' && !isset($source_id_lookup[$source_id])) {
            $source_id_lookup[$source_id] = true;
            $source_ids[] = $source_id;
        }
    };

    foreach ((array) $raw_values as $value) {
        $value = trim((string) $value);
        if ($value === '' || strtolower($value) === 'all') {
            continue;
        }

        if (strpos($value, '_') !== false && !empty($registered_source_ids)) {
            $remaining = $value;
            foreach ($registered_source_ids as $registered_source_id) {
                $registered_source_id = function_exists('ll_tools_dictionary_normalize_source_id')
                    ? ll_tools_dictionary_normalize_source_id((string) $registered_source_id)
                    : sanitize_title((string) $registered_source_id);
                if ($registered_source_id === '') {
                    continue;
                }

                $pattern = '/(?:^|_)' . preg_quote($registered_source_id, '/') . '(?=_|$)/';
                if (preg_match($pattern, $value) === 1) {
                    $register_source_id($registered_source_id);
                    $remaining = trim((string) preg_replace($pattern, '_', $remaining), '_');
                }
            }

            if ($remaining === '') {
                continue;
            }
        }

        $register_source_id($value);
    }

    if (!empty($registered_source_ids) && count(array_intersect($registered_source_ids, $source_ids)) >= count($registered_source_ids)) {
        return [];
    }

    return $source_ids;
}

/**
 * Convert selected source filters to one compact query-string value.
 *
 * @param string|string[] $source_ids
 */
function ll_tools_dictionary_shortcode_build_source_query_value($source_ids): string {
    $resolved = [];
    foreach ((array) $source_ids as $source_id) {
        $source_id = function_exists('ll_tools_dictionary_normalize_source_id')
            ? ll_tools_dictionary_normalize_source_id((string) $source_id)
            : sanitize_title((string) $source_id);
        if ($source_id !== '' && !in_array($source_id, $resolved, true)) {
            $resolved[] = $source_id;
        }
    }

    return implode('_', $resolved);
}

/**
 * Resolve a requested dictionary entry ID.
 */
function ll_tools_dictionary_resolve_entry_id($raw_entry, int $wordset_id = 0): int {
    $raw_entry = sanitize_text_field(wp_unslash((string) $raw_entry));
    if ($raw_entry === '' || !ctype_digit($raw_entry)) {
        return 0;
    }

    $entry_id = (int) $raw_entry;
    if ($entry_id <= 0 || !function_exists('ll_tools_is_dictionary_entry_id')) {
        return 0;
    }

    if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
        ll_tools_dictionary_browser_prepare_source_read();
    }
    $is_dictionary_entry = ll_tools_is_dictionary_entry_id($entry_id);
    if (
        function_exists('ll_tools_dictionary_browser_capture_query_error')
        && ll_tools_dictionary_browser_capture_query_error('resolve_entry_post') instanceof WP_Error
    ) {
        return 0;
    }
    if (!$is_dictionary_entry) {
        return 0;
    }

    if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
        ll_tools_dictionary_browser_prepare_source_read();
    }
    $post_status = get_post_status($entry_id);
    if (
        function_exists('ll_tools_dictionary_browser_capture_query_error')
        && ll_tools_dictionary_browser_capture_query_error('resolve_entry_status') instanceof WP_Error
    ) {
        return 0;
    }
    if ($post_status !== 'publish') {
        return 0;
    }

    if (function_exists('ll_tools_dictionary_current_user_can_view_entry')) {
        $can_view_entry = ll_tools_dictionary_current_user_can_view_entry($entry_id);
        if (
            function_exists('ll_tools_dictionary_browser_get_query_error')
            && ll_tools_dictionary_browser_get_query_error() instanceof WP_Error
        ) {
            return 0;
        }
        if (!$can_view_entry) {
            return 0;
        }
    }

    if ($wordset_id > 0 && function_exists('ll_tools_dictionary_entry_matches_wordset_context')) {
        $matches_wordset = ll_tools_dictionary_entry_matches_wordset_context($entry_id, $wordset_id);
        if (
            function_exists('ll_tools_dictionary_browser_get_query_error')
            && ll_tools_dictionary_browser_get_query_error() instanceof WP_Error
        ) {
            return 0;
        }
        if (!$matches_wordset) {
            return 0;
        }
    }

    return $entry_id;
}

/**
 * Resolve a requested dictionary entry from the current query string.
 */
function ll_tools_dictionary_shortcode_resolve_requested_entry_id(int $wordset_id = 0): int {
    $raw_entry = isset($_GET['ll_dictionary_entry']) ? $_GET['ll_dictionary_entry'] : '';

    return ll_tools_dictionary_resolve_entry_id($raw_entry, $wordset_id);
}

/**
 * Build one canonical entry-detail URL.
 */
function ll_tools_dictionary_build_detail_url(string $base_url, int $entry_id, string $search, array $search_scopes, string $letter, string $pos_slug, int $page, string $source_id = '', string $dialect = ''): string {
    $args = [
        'll_dictionary_entry' => (string) $entry_id,
    ];

    $source_ids = function_exists('ll_tools_dictionary_get_single_source_display_filter')
        ? ll_tools_dictionary_get_single_source_display_filter($source_id)
        : [];
    if (count($source_ids) === 1) {
        $args['ll_dictionary_source'] = (string) $source_ids[0];
    }

    return ll_tools_dictionary_build_url($base_url, $args);
}

/**
 * Determine whether the current user can edit one dictionary entry from the public dictionary UI.
 */
function ll_tools_dictionary_user_can_inline_edit_entry(int $entry_id): bool {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0 || !is_user_logged_in()) {
        return false;
    }

    if (!current_user_can('view_ll_tools')) {
        return false;
    }

    return current_user_can('edit_post', $entry_id);
}

function ll_tools_dictionary_inline_sense_has_content(array $sense): bool {
    foreach ($sense as $key => $value) {
        if ($key === 'translations' || $key === 'dialects') {
            if (!empty($value) && is_array($value)) {
                return true;
            }
            continue;
        }

        if (trim((string) $value) !== '') {
            return true;
        }
    }

    return false;
}

/**
 * Normalize and persist structured senses for one dictionary entry.
 *
 * @param array<int,array<string,mixed>> $senses
 * @return true|WP_Error
 */
function ll_tools_dictionary_persist_entry_senses(int $entry_id, array $senses, array $preferred_languages = []) {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0 || get_post_type($entry_id) !== 'll_dictionary_entry') {
        return new WP_Error('ll_tools_dictionary_invalid_entry', __('Dictionary entry not found.', 'll-tools-text-domain'));
    }

    $normalized_senses = [];
    foreach ($senses as $sense) {
        if (!is_array($sense)) {
            continue;
        }

        $clean = function_exists('ll_tools_dictionary_sanitize_sense')
            ? ll_tools_dictionary_sanitize_sense($sense)
            : $sense;
        if (ll_tools_dictionary_inline_sense_has_content($clean)) {
            $normalized_senses[] = $clean;
        }
    }

    $content = function_exists('ll_tools_dictionary_build_post_content_from_senses')
        ? ll_tools_dictionary_build_post_content_from_senses($normalized_senses, $preferred_languages)
        : '';
    $translation = function_exists('ll_tools_dictionary_build_translation_summary')
        ? ll_tools_dictionary_build_translation_summary(
            $normalized_senses,
            (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, true),
            $preferred_languages
        )
        : '';

    if (!empty($normalized_senses)) {
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, $normalized_senses);
    } else {
        delete_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY);
    }

    if ($translation !== '') {
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, $translation);
    } else {
        delete_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY);
    }

    $primary_entry_type = function_exists('ll_tools_dictionary_get_primary_sense_value')
        ? ll_tools_dictionary_get_primary_sense_value($normalized_senses, 'entry_type')
        : '';
    $primary_page_number = function_exists('ll_tools_dictionary_get_primary_sense_value')
        ? ll_tools_dictionary_get_primary_sense_value($normalized_senses, 'page_number')
        : '';
    $primary_parent = function_exists('ll_tools_dictionary_get_primary_sense_value')
        ? ll_tools_dictionary_get_primary_sense_value($normalized_senses, 'parent')
        : '';
    $primary_gender = function_exists('ll_tools_dictionary_get_primary_sense_value')
        ? ll_tools_dictionary_get_primary_sense_value($normalized_senses, 'gender_number')
        : '';
    $primary_entry_lang = function_exists('ll_tools_dictionary_get_primary_sense_value')
        ? ll_tools_dictionary_get_primary_sense_value($normalized_senses, 'entry_lang')
        : '';
    $primary_def_lang = function_exists('ll_tools_dictionary_get_primary_sense_value')
        ? ll_tools_dictionary_get_primary_sense_value($normalized_senses, 'def_lang')
        : '';
    $primary_review = function_exists('ll_tools_dictionary_get_primary_sense_value')
        ? ll_tools_dictionary_get_primary_sense_value($normalized_senses, 'needs_review')
        : '';
    $pos_slug = function_exists('ll_tools_dictionary_get_primary_sense_part_of_speech_slug')
        ? ll_tools_dictionary_get_primary_sense_part_of_speech_slug($normalized_senses)
        : '';

    $meta_updates = [
        LL_TOOLS_DICTIONARY_ENTRY_TYPE_META_KEY => $primary_entry_type,
        LL_TOOLS_DICTIONARY_ENTRY_PAGE_META_KEY => $primary_page_number,
        LL_TOOLS_DICTIONARY_ENTRY_PARENT_META_KEY => $primary_parent,
        LL_TOOLS_DICTIONARY_ENTRY_GENDER_META_KEY => $primary_gender,
        LL_TOOLS_DICTIONARY_ENTRY_ENTRY_LANG_META_KEY => $primary_entry_lang,
        LL_TOOLS_DICTIONARY_ENTRY_DEF_LANG_META_KEY => $primary_def_lang,
        LL_TOOLS_DICTIONARY_ENTRY_REVIEW_META_KEY => $primary_review,
        LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY => $pos_slug,
    ];

    foreach ($meta_updates as $meta_key => $value) {
        if ($value !== '') {
            update_post_meta($entry_id, $meta_key, $value);
        } else {
            delete_post_meta($entry_id, $meta_key);
        }
    }

    $current_content = (string) get_post_field('post_content', $entry_id);
    if ($content !== $current_content) {
        $updated = wp_update_post([
            'ID' => $entry_id,
            'post_content' => $content,
        ], true);
        if (is_wp_error($updated)) {
            return $updated;
        }
    }

    if (function_exists('ll_tools_dictionary_refresh_entry_search_meta')) {
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
    }
    if (function_exists('ll_tools_refresh_dictionary_entry_wordset_scope_meta')) {
        ll_tools_refresh_dictionary_entry_wordset_scope_meta($entry_id);
    }
    if (function_exists('ll_tools_dictionary_sync_lookup_rows_for_entry')) {
        ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id);
    } elseif (function_exists('ll_tools_bump_dictionary_browser_cache_version')) {
        ll_tools_bump_dictionary_browser_cache_version();
    }

    clean_post_cache($entry_id);

    return true;
}

function ll_tools_dictionary_build_inline_entry_response(int $entry_id, array $preferred_languages = [], array $extra = []): array {
    $needs_review = function_exists('ll_tools_dictionary_entry_has_review_flag')
        ? ll_tools_dictionary_entry_has_review_flag($entry_id)
        : false;
    $summary = '';
    if (function_exists('ll_tools_dictionary_build_translation_summary') && function_exists('ll_tools_get_dictionary_entry_senses')) {
        $summary = ll_tools_dictionary_build_translation_summary(
            ll_tools_get_dictionary_entry_senses($entry_id),
            trim((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, true)),
            $preferred_languages
        );
    }
    if ($summary === '') {
        $summary = function_exists('ll_tools_get_dictionary_entry_translation')
            ? ll_tools_get_dictionary_entry_translation($entry_id)
            : trim((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, true));
    }

    return array_merge([
        'title' => (string) get_the_title($entry_id),
        'summary' => $summary,
        'needs_review' => $needs_review,
        'review_label' => $needs_review
            ? __('Needs review', 'll-tools-text-domain')
            : __('Reviewed', 'll-tools-text-domain'),
    ], $extra);
}

function ll_tools_dictionary_get_editable_sense_language(array $sense, array $preferred_languages = []): string {
    $translations = function_exists('ll_tools_dictionary_get_sense_translations')
        ? ll_tools_dictionary_get_sense_translations($sense)
        : [];

    foreach ($preferred_languages as $language) {
        $language_key = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key((string) $language)
            : strtolower(trim((string) $language));
        if ($language_key !== '' && !empty($translations[$language_key])) {
            return $language_key;
        }
    }

    $def_lang = function_exists('ll_tools_dictionary_normalize_language_key')
        ? ll_tools_dictionary_normalize_language_key((string) ($sense['def_lang'] ?? ''))
        : strtolower(trim((string) ($sense['def_lang'] ?? '')));
    if ($def_lang !== '' && !empty($translations[$def_lang])) {
        return $def_lang;
    }

    if (!empty($translations)) {
        $first_language = (string) array_key_first($translations);
        if ($first_language !== '') {
            return $first_language;
        }
    }

    return $def_lang;
}

/**
 * @param array<int,array<string,mixed>> $senses
 * @return array<int,array{language:string,label:string,items:array<int,array{sense_index:int,text:string,language:string}>}>
 */
function ll_tools_dictionary_collect_editable_translation_groups(array $senses, array $preferred_languages = []): array {
    $groups = [];

    foreach ($senses as $sense_index => $sense) {
        if (!is_array($sense)) {
            continue;
        }

        $translations = function_exists('ll_tools_dictionary_get_sense_translations')
            ? ll_tools_dictionary_get_sense_translations($sense)
            : [];
        if (empty($translations)) {
            continue;
        }

        foreach ($translations as $language => $text) {
            $language = function_exists('ll_tools_dictionary_normalize_language_key')
                ? ll_tools_dictionary_normalize_language_key((string) $language)
                : strtolower(trim((string) $language));
            $text = trim((string) $text);
            if ($language === '' || $text === '') {
                continue;
            }

            if (!isset($groups[$language])) {
                $groups[$language] = [
                    'language' => $language,
                    'label' => function_exists('ll_tools_dictionary_get_language_label')
                        ? ll_tools_dictionary_get_language_label($language)
                        : strtoupper($language),
                    'items' => [],
                ];
            }

            $groups[$language]['items'][] = [
                'sense_index' => (int) $sense_index,
                'language' => $language,
                'text' => $text,
            ];
        }
    }

    if (empty($groups)) {
        return [];
    }

    $ordered_languages = [];
    foreach ($preferred_languages as $language) {
        $language = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key((string) $language)
            : strtolower(trim((string) $language));
        if ($language !== '' && isset($groups[$language]) && !in_array($language, $ordered_languages, true)) {
            $ordered_languages[] = $language;
        }
    }

    $remaining_languages = array_values(array_diff(array_keys($groups), $ordered_languages));
    usort($remaining_languages, static function (string $left, string $right): int {
        $left_label = function_exists('ll_tools_dictionary_get_language_label')
            ? ll_tools_dictionary_get_language_label($left)
            : strtoupper($left);
        $right_label = function_exists('ll_tools_dictionary_get_language_label')
            ? ll_tools_dictionary_get_language_label($right)
            : strtoupper($right);

        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left_label, $right_label)
            : strnatcasecmp($left_label, $right_label);
    });

    $ordered_groups = [];
    foreach (array_merge($ordered_languages, $remaining_languages) as $language) {
        $ordered_groups[] = $groups[$language];
    }

    return $ordered_groups;
}

function ll_tools_dictionary_render_inline_title_editor(int $entry_id, string $title): string {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0) {
        return '<h3 class="ll-dictionary__detail-title">' . esc_html($title) . '</h3>';
    }

    $nonce = wp_create_nonce('ll_dictionary_entry_inline_edit_' . $entry_id);
    $input_id = 'll-dictionary-inline-title-' . $entry_id;
    $html = '<div class="ll-dictionary__detail-title-edit ll-dictionary__inline-editor ll-dictionary__inline-editor--title"'
        . ' data-ll-dictionary-inline-editor'
        . ' data-entry-id="' . esc_attr((string) $entry_id) . '"'
        . ' data-action="ll_tools_dictionary_update_entry"'
        . ' data-nonce="' . esc_attr($nonce) . '"'
        . ' data-update-type="title">';
    $html .= '<div class="ll-dictionary__inline-display">';
    $html .= '<h3 class="ll-dictionary__detail-title"><span class="ll-dictionary__detail-title-text ll-dictionary__inline-text" data-ll-dictionary-inline-text>' . esc_html($title) . '</span></h3>';
    $html .= '<button type="button" class="ll-dictionary__inline-edit-button ll-dictionary__inline-edit-button--title" data-ll-dictionary-inline-trigger aria-label="' . esc_attr__('Edit dictionary entry title', 'll-tools-text-domain') . '" title="' . esc_attr__('Edit dictionary entry title', 'll-tools-text-domain') . '">'
        . '<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">'
        . '<path d="M4 20.5h4l10-10-4-4-10 10v4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<path d="M13.5 6.5l4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>'
        . '</button>';
    $html .= '</div>';
    $html .= '<div class="ll-dictionary__inline-field" data-ll-dictionary-inline-field hidden>';
    $html .= '<label class="screen-reader-text" for="' . esc_attr($input_id) . '">' . esc_html__('Dictionary entry title', 'll-tools-text-domain') . '</label>';
    $html .= '<input type="text" id="' . esc_attr($input_id) . '" class="ll-dictionary__input ll-dictionary__inline-input ll-dictionary__inline-input--title" data-ll-dictionary-inline-input value="' . esc_attr($title) . '" autocomplete="off" aria-label="' . esc_attr__('Dictionary entry title', 'll-tools-text-domain') . '">';
    $html .= '</div>';
    $html .= '<span class="ll-dictionary__inline-status" data-ll-dictionary-inline-status aria-live="polite" hidden></span>';
    $html .= '</div>';

    return $html;
}

function ll_tools_dictionary_render_inline_definition_editor(int $entry_id, string $value, int $sense_index, string $language = '', string $label = ''): string {
    $entry_id = (int) $entry_id;
    $sense_index = max(0, $sense_index);
    $value = trim((string) $value);
    if ($entry_id <= 0 || $value === '') {
        return '<div class="ll-dictionary__inline-text ll-dictionary__inline-text--definition">' . nl2br(esc_html($value)) . '</div>';
    }

    $nonce = wp_create_nonce('ll_dictionary_entry_inline_edit_' . $entry_id);
    $input_id = 'll-dictionary-inline-definition-' . $entry_id . '-' . $sense_index . '-' . ($language !== '' ? sanitize_html_class($language) : 'default');
    $aria_label = $label !== ''
        ? sprintf(
            /* translators: %s: glossary language label. */
            __('Edit %s definition', 'll-tools-text-domain'),
            $label
        )
        : __('Edit definition', 'll-tools-text-domain');

    $html = '<div class="ll-dictionary__inline-editor ll-dictionary__inline-editor--definition"'
        . ' data-ll-dictionary-inline-editor'
        . ' data-entry-id="' . esc_attr((string) $entry_id) . '"'
        . ' data-action="ll_tools_dictionary_update_entry"'
        . ' data-nonce="' . esc_attr($nonce) . '"'
        . ' data-update-type="sense"'
        . ' data-sense-index="' . esc_attr((string) $sense_index) . '"'
        . ($language !== '' ? ' data-language="' . esc_attr($language) . '"' : '')
        . '>';
    $html .= '<div class="ll-dictionary__inline-display ll-dictionary__inline-display--definition">';
    $html .= '<div class="ll-dictionary__inline-text ll-dictionary__inline-text--definition" data-ll-dictionary-inline-text>' . nl2br(esc_html($value)) . '</div>';
    $html .= '<button type="button" class="ll-dictionary__inline-edit-button ll-dictionary__inline-edit-button--definition" data-ll-dictionary-inline-trigger aria-label="' . esc_attr($aria_label) . '" title="' . esc_attr($aria_label) . '">'
        . '<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">'
        . '<path d="M4 20.5h4l10-10-4-4-10 10v4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<path d="M13.5 6.5l4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>'
        . '</button>';
    $html .= '</div>';
    $html .= '<div class="ll-dictionary__inline-field" data-ll-dictionary-inline-field hidden>';
    $html .= '<label class="screen-reader-text" for="' . esc_attr($input_id) . '">' . esc_html($aria_label) . '</label>';
    $html .= '<textarea id="' . esc_attr($input_id) . '" class="ll-dictionary__inline-input ll-dictionary__inline-input--definition" data-ll-dictionary-inline-input rows="2" aria-label="' . esc_attr($aria_label) . '">' . esc_textarea($value) . '</textarea>';
    $html .= '</div>';
    $html .= '<span class="ll-dictionary__inline-status" data-ll-dictionary-inline-status aria-live="polite" hidden></span>';
    $html .= '</div>';

    return $html;
}

function ll_tools_dictionary_render_review_state(int $entry_id, bool $needs_review): string {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0) {
        return '';
    }

    $nonce = wp_create_nonce('ll_dictionary_entry_inline_edit_' . $entry_id);
    $html = '<div class="ll-dictionary__review-state' . ($needs_review ? ' is-needs-review' : ' is-reviewed') . '"'
        . ' data-ll-dictionary-review-state'
        . ' data-entry-id="' . esc_attr((string) $entry_id) . '"'
        . ' data-action="ll_tools_dictionary_update_entry"'
        . ' data-nonce="' . esc_attr($nonce) . '">';
    $html .= '<span class="ll-dictionary__review-pill' . ($needs_review ? ' is-active' : '') . '" data-ll-dictionary-entry-review-pill>';
    $html .= '<span data-ll-dictionary-entry-review-label>' . esc_html($needs_review ? __('Needs review', 'll-tools-text-domain') : __('Reviewed', 'll-tools-text-domain')) . '</span>';
    $html .= '<button type="button" class="ll-dictionary__review-clear" data-ll-dictionary-review-clear' . ($needs_review ? '' : ' hidden') . ' aria-label="' . esc_attr__('Clear review flag', 'll-tools-text-domain') . '" title="' . esc_attr__('Clear review flag', 'll-tools-text-domain') . '">'
        . '<span aria-hidden="true">&times;</span>'
        . '</button>';
    $html .= '</span>';
    $html .= '<button type="button" class="ll-dictionary__review-mark" data-ll-dictionary-review-mark' . ($needs_review ? ' hidden' : '') . '>' . esc_html__('Mark for review', 'll-tools-text-domain') . '</button>';
    $html .= '<span class="ll-dictionary__inline-status ll-dictionary__inline-status--review" data-ll-dictionary-review-status aria-live="polite" hidden></span>';
    $html .= '</div>';

    return $html;
}

function ll_tools_dictionary_render_detail_admin_meta(int $entry_id, bool $needs_review): string {
    $edit_link = get_edit_post_link($entry_id, '');

    $html = '<div class="ll-dictionary__admin-meta">';
    $html .= ll_tools_dictionary_render_review_state($entry_id, $needs_review);
    if (is_string($edit_link) && $edit_link !== '') {
        $html .= '<a class="ll-dictionary__admin-link" href="' . esc_url($edit_link) . '">'
            . '<span class="ll-dictionary__admin-link-icon" aria-hidden="true">'
            . '<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">'
            . '<path d="M4 20.5h4l10-10-4-4-10 10v4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
            . '<path d="M13.5 6.5l4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>'
            . '</span>'
            . '<span>' . esc_html__('Open in admin', 'll-tools-text-domain') . '</span>'
            . '</a>';
    }
    $html .= '</div>';

    return $html;
}

/**
 * Collect all visible translations grouped by language.
 *
 * @param array<int,array<string,mixed>> $senses
 * @param array<int,string> $preferred_languages
 * @return array<int,array{language:string,label:string,values:array<int,string>}>
 */
function ll_tools_dictionary_collect_translation_groups(array $senses, array $preferred_languages = []): array {
    $values_by_language = [];

    foreach ($senses as $sense) {
        if (!is_array($sense)) {
            continue;
        }

        $translations = function_exists('ll_tools_dictionary_get_sense_translations')
            ? ll_tools_dictionary_get_sense_translations($sense)
            : [];
        if (empty($translations)) {
            $definition = trim((string) ($sense['definition'] ?? ''));
            $language = function_exists('ll_tools_dictionary_normalize_language_key')
                ? ll_tools_dictionary_normalize_language_key((string) ($sense['def_lang'] ?? ''))
                : strtolower(trim((string) ($sense['def_lang'] ?? '')));
            if ($definition !== '' && $language !== '') {
                $translations = [$language => $definition];
            }
        }

        foreach ($translations as $language => $text) {
            $language = function_exists('ll_tools_dictionary_normalize_language_key')
                ? ll_tools_dictionary_normalize_language_key((string) $language)
                : strtolower(trim((string) $language));
            $text = trim((string) $text);
            if ($language === '' || $text === '') {
                continue;
            }

            $lookup = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
                ? ll_tools_dictionary_entry_normalize_lookup_value($text)
                : strtolower($text);
            if ($lookup === '' || isset($values_by_language[$language][$lookup])) {
                continue;
            }
            $values_by_language[$language][$lookup] = $text;
        }
    }

    if (empty($values_by_language)) {
        return [];
    }

    $ordered_languages = [];
    foreach ($preferred_languages as $language) {
        $language = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key((string) $language)
            : strtolower(trim((string) $language));
        if ($language !== '' && isset($values_by_language[$language]) && !in_array($language, $ordered_languages, true)) {
            $ordered_languages[] = $language;
        }
    }

    $remaining_languages = array_values(array_diff(array_keys($values_by_language), $ordered_languages));
    usort($remaining_languages, static function (string $left, string $right): int {
        $left_label = function_exists('ll_tools_dictionary_get_language_label')
            ? ll_tools_dictionary_get_language_label($left)
            : strtoupper($left);
        $right_label = function_exists('ll_tools_dictionary_get_language_label')
            ? ll_tools_dictionary_get_language_label($right)
            : strtoupper($right);

        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left_label, $right_label)
            : strnatcasecmp($left_label, $right_label);
    });

    $groups = [];
    foreach (array_merge($ordered_languages, $remaining_languages) as $language) {
        $groups[] = [
            'language' => $language,
            'label' => function_exists('ll_tools_dictionary_get_language_label')
                ? ll_tools_dictionary_get_language_label($language)
                : strtoupper($language),
            'values' => array_values($values_by_language[$language]),
        ];
    }

    return $groups;
}

/**
 * Keep only the translation groups for the requested display languages.
 *
 * @param array<int,array{language:string,label:string,values:array<int,string>}> $translation_groups
 * @param array<int,string> $visible_languages
 * @return array<int,array{language:string,label:string,values:array<int,string>}>
 */
function ll_tools_dictionary_filter_translation_groups(array $translation_groups, array $visible_languages = []): array {
    $visible_lookup = [];
    foreach ($visible_languages as $language) {
        $language_key = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key((string) $language)
            : strtolower(trim((string) $language));
        if ($language_key === '') {
            continue;
        }

        $visible_lookup[$language_key] = true;
    }

    if (empty($visible_lookup)) {
        return [];
    }

    return array_values(array_filter($translation_groups, static function (array $group) use ($visible_lookup): bool {
        $language = trim((string) ($group['language'] ?? ''));
        return $language !== '' && !empty($visible_lookup[$language]);
    }));
}

/**
 * Keep only editable translation groups for the requested display languages.
 *
 * @param array<int,array{language:string,label:string,items:array<int,array{sense_index:int,text:string,language:string}>}> $translation_groups
 * @param array<int,string> $visible_languages
 * @return array<int,array{language:string,label:string,items:array<int,array{sense_index:int,text:string,language:string}>}>
 */
function ll_tools_dictionary_filter_editable_translation_groups(array $translation_groups, array $visible_languages = []): array {
    $visible_lookup = [];
    foreach ($visible_languages as $language) {
        $language_key = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key((string) $language)
            : strtolower(trim((string) $language));
        if ($language_key === '') {
            continue;
        }

        $visible_lookup[$language_key] = true;
    }

    if (empty($visible_lookup)) {
        return [];
    }

    return array_values(array_filter($translation_groups, static function (array $group) use ($visible_lookup): bool {
        $language = trim((string) ($group['language'] ?? ''));
        return $language !== '' && !empty($visible_lookup[$language]);
    }));
}

/**
 * Collect source-dictionary labels used by an entry.
 *
 * @param array<int,array<string,mixed>> $senses
 * @return string[]
 */
function ll_tools_dictionary_collect_source_labels(array $senses): array {
    $labels = [];
    foreach ((array) (function_exists('ll_tools_dictionary_collect_sources') ? ll_tools_dictionary_collect_sources($senses) : []) as $source) {
        $label = trim((string) ($source['label'] ?? ''));
        if ($label !== '') {
            $labels[] = $label;
        }
    }

    return array_values(array_unique($labels));
}

/**
 * Collect dialect labels used by an entry.
 *
 * @param array<int,array<string,mixed>> $senses
 * @return string[]
 */
function ll_tools_dictionary_collect_entry_dialects(array $senses): array {
    return function_exists('ll_tools_dictionary_collect_dialects')
        ? ll_tools_dictionary_collect_dialects($senses)
        : [];
}

/**
 * Return published words linked to one dictionary entry.
 *
 * @return int[]
 */
function ll_tools_dictionary_get_public_word_ids_for_entry(int $entry_id, int $limit = -1): array {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0 || !function_exists('ll_tools_is_dictionary_entry_id')) {
        return [];
    }

    if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
        ll_tools_dictionary_browser_prepare_source_read();
    }
    $is_dictionary_entry = ll_tools_is_dictionary_entry_id($entry_id);
    if (
        function_exists('ll_tools_dictionary_browser_capture_query_error')
        && ll_tools_dictionary_browser_capture_query_error('detail_linked_words_entry') instanceof WP_Error
    ) {
        return [];
    }
    if (!$is_dictionary_entry) {
        return [];
    }

    $limit = (int) $limit;
    if ($limit === 0) {
        $limit = -1;
    }

    if (ll_tools_child_profile_age_range() !== '') {
        return ll_tools_dictionary_child_linked_words($entry_id, $limit)['ids'];
    }

    // Apply the same public membership rules before the preview limit as in search.
    $page = ll_tools_dictionary_public_linked_word_page([$entry_id], $limit > 0 ? $limit : PHP_INT_MAX);
    return $page[$entry_id]['ids'] ?? [];
}

function ll_tools_dictionary_detail_linked_words_preview_limit(): int {
    $limit = (int) apply_filters('ll_tools_dictionary_detail_linked_words_preview_limit', 24);
    if ($limit <= 0) {
        return 0;
    }

    $max_limit = (int) apply_filters('ll_tools_dictionary_detail_linked_words_preview_max_limit', 50);
    $max_limit = max(1, min(100, $max_limit));

    return min($limit, $max_limit);
}

/**
 * Build related-entry suggestions for one dictionary entry.
 *
 * @param array<int,string> $preferred_languages
 * @return array<int,array<string,mixed>>
 */
function ll_tools_dictionary_collect_related_entries(int $entry_id, array $preferred_languages = [], int $limit = 6, $source_filter = []): array {
    static $request_cache = [];

    $entry_id = (int) $entry_id;
    if ($entry_id <= 0 || !function_exists('ll_tools_is_dictionary_entry_id')) {
        return [];
    }
    if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
        ll_tools_dictionary_browser_prepare_source_read();
    }
    $is_dictionary_entry = ll_tools_is_dictionary_entry_id($entry_id);
    if (
        function_exists('ll_tools_dictionary_browser_capture_query_error')
        && ll_tools_dictionary_browser_capture_query_error('related_entry_post') instanceof WP_Error
    ) {
        return [];
    }
    if (!$is_dictionary_entry) {
        return [];
    }

    $normalized_preferred_languages = [];
    foreach ($preferred_languages as $language) {
        $language_key = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key((string) $language)
            : strtolower(trim((string) $language));
        if ($language_key === '' || in_array($language_key, $normalized_preferred_languages, true)) {
            continue;
        }
        $normalized_preferred_languages[] = $language_key;
    }
    $display_source_filter_ids = function_exists('ll_tools_dictionary_get_single_source_display_filter')
        ? ll_tools_dictionary_get_single_source_display_filter($source_filter)
        : [];

    $cache_args = [
        'entry_id' => $entry_id,
        'preferred_languages' => $normalized_preferred_languages,
        'limit' => max(1, $limit),
        'display_source_filter_ids' => $display_source_filter_ids,
        'source_completeness_contract' => 2,
    ];
    if (function_exists('ll_tools_dictionary_browser_get_cached_payload')) {
        $cached = ll_tools_dictionary_browser_get_cached_payload('related_entries', $cache_args, $request_cache);
        if (is_array($cached)) {
            return $cached;
        }
    }

    if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
        ll_tools_dictionary_browser_prepare_source_read();
    }
    $title = trim((string) get_the_title($entry_id));
    if (
        function_exists('ll_tools_dictionary_browser_capture_query_error')
        && ll_tools_dictionary_browser_capture_query_error('related_entry_title') instanceof WP_Error
    ) {
        return [];
    }
    $title_norm = function_exists('ll_tools_dictionary_normalize_search_text')
        ? ll_tools_dictionary_normalize_search_text($title)
        : strtolower($title);
    if ($title_norm === '') {
        return [];
    }

    if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
        ll_tools_dictionary_browser_prepare_source_read();
    }
    $current_wordset_id = function_exists('ll_tools_get_dictionary_entry_wordset_id')
        ? (int) ll_tools_get_dictionary_entry_wordset_id($entry_id)
        : 0;
    if (
        function_exists('ll_tools_dictionary_browser_capture_query_error')
        && ll_tools_dictionary_browser_capture_query_error('related_entry_wordset') instanceof WP_Error
    ) {
        return [];
    }
    $candidate_ids = [];
    $search_queries = [
        [
            'search' => $title,
            'page' => 1,
            'per_page' => 40,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'preferred_languages' => $preferred_languages,
            'post_status' => ['publish'],
        ],
    ];

    if ($current_wordset_id > 0) {
        $search_queries[] = [
            'letter' => function_exists('mb_substr') ? (string) mb_substr($title, 0, 1, 'UTF-8') : substr($title, 0, 1),
            'wordset_id' => $current_wordset_id,
            'page' => 1,
            'per_page' => 40,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'preferred_languages' => $preferred_languages,
            'post_status' => ['publish'],
        ];
    }

    if (!empty($display_source_filter_ids)) {
        foreach ($search_queries as &$search_query) {
            $search_query['source_ids'] = $display_source_filter_ids;
        }
        unset($search_query);
    }

    foreach ($search_queries as $query_args) {
        $query = function_exists('ll_tools_dictionary_query_entries')
            ? ll_tools_dictionary_query_entries($query_args)
            : ['items' => []];
        $query_source_error = function_exists('ll_tools_dictionary_browser_get_query_error')
            ? ll_tools_dictionary_browser_get_query_error()
            : null;
        if (!empty($query['retryable']) || $query_source_error instanceof WP_Error) {
            if (!($query_source_error instanceof WP_Error) && function_exists('ll_tools_dictionary_browser_mark_query_error')) {
                ll_tools_dictionary_browser_mark_query_error(
                    'related_entries_query',
                    (string) ($query['error_code'] ?? 'dictionary_source_incomplete')
                );
            }
            return [];
        }
        foreach ((array) ($query['items'] ?? []) as $item) {
            $candidate_id = isset($item['id']) ? (int) $item['id'] : 0;
            if ($candidate_id > 0 && $candidate_id !== $entry_id) {
                $candidate_ids[$candidate_id] = true;
            }
        }
    }

    if (empty($candidate_ids)) {
        return [];
    }

    $related = [];
    foreach (array_keys($candidate_ids) as $candidate_id) {
        $candidate_id = (int) $candidate_id;
        if ($candidate_id <= 0) {
            continue;
        }

        if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
            ll_tools_dictionary_browser_prepare_source_read();
        }
        $candidate_title = trim((string) get_the_title($candidate_id));
        if (
            function_exists('ll_tools_dictionary_browser_capture_query_error')
            && ll_tools_dictionary_browser_capture_query_error('related_candidate_title') instanceof WP_Error
        ) {
            return [];
        }
        $candidate_norm = function_exists('ll_tools_dictionary_normalize_search_text')
            ? ll_tools_dictionary_normalize_search_text($candidate_title)
            : strtolower($candidate_title);
        if ($candidate_norm === '') {
            continue;
        }

        $score = 0;
        if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
            ll_tools_dictionary_browser_prepare_source_read();
        }
        $candidate_wordset_id = function_exists('ll_tools_get_dictionary_entry_wordset_id')
            ? (int) ll_tools_get_dictionary_entry_wordset_id($candidate_id)
            : 0;
        if (
            function_exists('ll_tools_dictionary_browser_capture_query_error')
            && ll_tools_dictionary_browser_capture_query_error('related_candidate_wordset') instanceof WP_Error
        ) {
            return [];
        }

        if ($candidate_norm === $title_norm) {
            $score += 140;
        }

        if ($candidate_norm !== $title_norm && (strpos($candidate_norm, $title_norm) !== false || strpos($title_norm, $candidate_norm) !== false)) {
            $score += 90;
        }

        similar_text($title_norm, $candidate_norm, $percent);
        if ($percent >= 72.0) {
            $score += (int) round($percent / 2);
        }

        $ascii_title = preg_replace('/[^a-z]/', '', $title_norm) ?? '';
        $ascii_candidate = preg_replace('/[^a-z]/', '', $candidate_norm) ?? '';
        if ($ascii_title !== '' && $ascii_candidate !== '' && function_exists('metaphone') && metaphone($ascii_title) === metaphone($ascii_candidate)) {
            $score += 20;
        }

        if ($current_wordset_id > 0 && $candidate_wordset_id === $current_wordset_id) {
            $score += 10;
        }

        if ($score <= 0) {
            continue;
        }

        $item = function_exists('ll_tools_dictionary_get_entry_data')
            ? ll_tools_dictionary_get_entry_data($candidate_id, 1, 0, $preferred_languages, $display_source_filter_ids)
            : [];
        if (
            function_exists('ll_tools_dictionary_browser_get_query_error')
            && ll_tools_dictionary_browser_get_query_error() instanceof WP_Error
        ) {
            return [];
        }
        if (empty($item)) {
            continue;
        }

        $item['related_score'] = $score;
        $related[] = $item;
    }

    usort($related, static function (array $left, array $right): int {
        $left_score = (int) ($left['related_score'] ?? 0);
        $right_score = (int) ($right['related_score'] ?? 0);
        if ($left_score !== $right_score) {
            return $right_score <=> $left_score;
        }

        $left_title = (string) ($left['title'] ?? '');
        $right_title = (string) ($right['title'] ?? '');
        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left_title, $right_title)
            : strnatcasecmp($left_title, $right_title);
    });

    $related = array_slice($related, 0, max(1, $limit));
    if (function_exists('ll_tools_dictionary_browser_store_cached_payload')) {
        return ll_tools_dictionary_browser_store_cached_payload(
            'related_entries',
            $cache_args,
            $related,
            10 * MINUTE_IN_SECONDS,
            $request_cache
        );
    }

    return $related;
}

function ll_tools_dictionary_render_badge(string $text, string $modifier = '', string $url = ''): string {
    $modifier = sanitize_html_class($modifier);
    $classes = 'll-dictionary__badge';
    if ($modifier !== '') {
        $classes .= ' ll-dictionary__badge--' . $modifier;
    }

    $content = esc_html($text);
    if ($url !== '') {
        $classes .= ' ll-dictionary__badge--external';
        $content .= '<span class="ll-dictionary__badge-icon" aria-hidden="true">&#8599;</span>';

        $aria_label = sprintf(
            /* translators: %s: source label */
            __('Open source page for %s', 'll-tools-text-domain'),
            $text
        );

        return '<a class="' . esc_attr($classes) . '" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr($aria_label) . '">' . $content . '</a>';
    }

    return '<span class="' . esc_attr($classes) . '">' . $content . '</span>';
}

function ll_tools_dictionary_render_ai_translation_indicator(): string {
    $label = __('AI translation', 'll-tools-text-domain');
    $description = __('This translation was generated by AI.', 'll-tools-text-domain');
    $icon = '<span class="ll-dictionary__translation-ai-icon" aria-hidden="true">'
        . '<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">'
        . '<path d="M12 4v3"></path>'
        . '<path d="M8 4h8"></path>'
        . '<rect x="5" y="7" width="14" height="11" rx="3"></rect>'
        . '<path d="M8 13h.01"></path>'
        . '<path d="M16 13h.01"></path>'
        . '<path d="M10 16h4"></path>'
        . '</svg>'
        . '</span>';

    return '<span class="ll-dictionary__translation-ai" aria-label="' . esc_attr($description) . '" title="' . esc_attr($description) . '">'
        . $icon
        . '<span class="ll-dictionary__translation-ai-text">' . esc_html($label) . '</span>'
        . '</span>';
}

function ll_tools_dictionary_measure_text_length(string $text): int {
    return function_exists('mb_strlen')
        ? (int) mb_strlen($text, 'UTF-8')
        : strlen($text);
}

function ll_tools_dictionary_render_text_block(string $text, string $modifier = '', int $collapse_threshold = 0): string {
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }

    $modifier = sanitize_html_class($modifier);
    $classes = 'll-dictionary__text-block';
    $content_classes = 'll-dictionary__text-block-content';
    if ($modifier !== '') {
        $classes .= ' ll-dictionary__text-block--' . $modifier;
        $content_classes .= ' ll-dictionary__text-block-content--' . $modifier;
    }

    $content = nl2br(esc_html($text));
    $should_collapse = $collapse_threshold > 0 && ll_tools_dictionary_measure_text_length($text) > $collapse_threshold;
    if (!$should_collapse) {
        return '<div class="' . esc_attr($classes) . '"><div class="' . esc_attr($content_classes) . '">' . $content . '</div></div>';
    }

    return '<div class="' . esc_attr($classes) . ' is-collapsed" data-ll-dictionary-text-block>'
        . '<div class="' . esc_attr($content_classes) . '">' . $content . '</div>'
        . '<button type="button" class="ll-dictionary__text-toggle" data-ll-dictionary-toggle'
        . '" data-expand-label="' . esc_attr__('Show more', 'll-tools-text-domain') . '"'
        . ' data-collapse-label="' . esc_attr__('Show less', 'll-tools-text-domain') . '"'
        . ' aria-expanded="false">'
        . esc_html__('Show more', 'll-tools-text-domain')
        . '</button></div>';
}

/**
 * @param array<int,array{language:string,label:string,values:array<int,string>}> $translation_groups
 */
function ll_tools_dictionary_render_translation_groups(array $translation_groups): string {
    if (empty($translation_groups)) {
        return '';
    }

    $html = '<div class="ll-dictionary__translation-groups">';
    foreach ($translation_groups as $group) {
        $label = trim((string) ($group['label'] ?? ''));
        $values = array_values(array_filter(array_map('strval', (array) ($group['values'] ?? [])), static function (string $value): bool {
            return trim($value) !== '';
        }));
        if ($label === '' || empty($values)) {
            continue;
        }

        $html .= '<article class="ll-dictionary__translation-group">';
        $html .= '<div class="ll-dictionary__translation-label">' . esc_html($label) . '</div>';
        $html .= '<div class="ll-dictionary__translation-values">';
        $html .= ll_tools_dictionary_render_text_block(implode('; ', $values), 'translation', 220);
        $html .= '</div></article>';
    }
    $html .= '</div>';

    return $html;
}

/**
 * @param array<int,array{language:string,label:string,items:array<int,array{sense_index:int,text:string,language:string}>}> $translation_groups
 */
function ll_tools_dictionary_render_editable_translation_groups(int $entry_id, array $translation_groups): string {
    if ($entry_id <= 0 || empty($translation_groups)) {
        return '';
    }

    $html = '<div class="ll-dictionary__translation-groups">';
    foreach ($translation_groups as $group) {
        $label = trim((string) ($group['label'] ?? ''));
        $items = isset($group['items']) && is_array($group['items']) ? array_values($group['items']) : [];
        if ($label === '' || empty($items)) {
            continue;
        }

        $html .= '<article class="ll-dictionary__translation-group">';
        $html .= '<div class="ll-dictionary__translation-label">' . esc_html($label) . '</div>';
        $html .= '<div class="ll-dictionary__translation-values">';
        foreach ($items as $item) {
            $text = trim((string) ($item['text'] ?? ''));
            $sense_index = isset($item['sense_index']) ? (int) $item['sense_index'] : -1;
            $language = trim((string) ($item['language'] ?? ''));
            if ($text === '' || $sense_index < 0) {
                continue;
            }

            $html .= '<div class="ll-dictionary__translation-chip ll-dictionary__translation-chip--editable">';
            $html .= ll_tools_dictionary_render_inline_definition_editor($entry_id, $text, $sense_index, $language, $label);
            $html .= '</div>';
        }
        $html .= '</div></article>';
    }
    $html .= '</div>';

    return $html;
}

/**
 * @param array<int,array<string,mixed>> $senses
 * @return string[]
 */
function ll_tools_dictionary_collect_parent_notes(array $senses): array {
    $notes = [];
    $seen = [];

    foreach ($senses as $sense) {
        if (!is_array($sense)) {
            continue;
        }

        $parent = trim((string) ($sense['parent'] ?? ''));
        if ($parent === '') {
            continue;
        }

        $note = sprintf(
            /* translators: %s: parent dictionary headword */
            __('Parent: %s', 'll-tools-text-domain'),
            $parent
        );
        $lookup = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
            ? ll_tools_dictionary_entry_normalize_lookup_value($note)
            : strtolower($note);
        if ($lookup === '' || isset($seen[$lookup])) {
            continue;
        }

        $seen[$lookup] = true;
        $notes[] = $note;
    }

    return $notes;
}

/**
 * Collect imported example sentences for one dictionary detail view.
 *
 * @param array<int,array<string,mixed>> $senses
 * @return array<int,array{example:string,translation:string}>
 */
function ll_tools_dictionary_collect_sense_examples(array $senses, int $limit = 12): array {
    $limit = max(1, min(50, $limit));
    $examples_out = [];
    $seen = [];

    foreach ($senses as $sense) {
        if (!is_array($sense)) {
            continue;
        }

        $examples = function_exists('ll_tools_dictionary_sanitize_text_list')
            ? ll_tools_dictionary_sanitize_text_list($sense['examples'] ?? [])
            : array_values(array_filter(array_map('strval', (array) ($sense['examples'] ?? []))));
        $translations = function_exists('ll_tools_dictionary_sanitize_text_list')
            ? ll_tools_dictionary_sanitize_text_list($sense['example_translations'] ?? [])
            : array_values(array_filter(array_map('strval', (array) ($sense['example_translations'] ?? []))));

        foreach ($examples as $index => $example) {
            $example = trim((string) $example);
            if ($example === '') {
                continue;
            }

            $translation = trim((string) ($translations[$index] ?? ''));
            $lookup = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
                ? ll_tools_dictionary_entry_normalize_lookup_value($example . ' ' . $translation)
                : strtolower($example . ' ' . $translation);
            if ($lookup === '' || isset($seen[$lookup])) {
                continue;
            }

            $seen[$lookup] = true;
            $examples_out[] = [
                'example' => $example,
                'translation' => $translation,
            ];
            if (count($examples_out) >= $limit) {
                return $examples_out;
            }
        }
    }

    return $examples_out;
}

function ll_tools_dictionary_should_render_entry_type_badge(string $entry_type, string $pos_slug = '', string $pos_label = ''): bool {
    $entry_type = trim((string) $entry_type);
    if ($entry_type === '') {
        return false;
    }

    $pos_slug = sanitize_title((string) $pos_slug);
    $pos_label = trim((string) $pos_label);

    if (function_exists('ll_tools_dictionary_resolve_pos_slug_from_entry_type')) {
        $entry_type_slug = ll_tools_dictionary_resolve_pos_slug_from_entry_type($entry_type);
        if ($entry_type_slug !== '' && $pos_slug !== '' && $entry_type_slug === $pos_slug) {
            return false;
        }
    }

    $normalize = static function (string $value): string {
        return function_exists('ll_tools_dictionary_normalize_search_text')
            ? ll_tools_dictionary_normalize_search_text($value)
            : strtolower(trim($value));
    };

    $entry_lookup = $normalize($entry_type);
    $pos_lookup = $normalize($pos_label);
    if ($entry_lookup !== '' && $pos_lookup !== '' && $entry_lookup === $pos_lookup) {
        return false;
    }

    return true;
}

/**
 * Count example sentences already present in a bounded result-card payload.
 *
 * @param array<int,array<string,mixed>> $senses
 */
function ll_tools_dictionary_count_result_sense_examples(array $senses): int {
    return count(ll_tools_dictionary_collect_sense_examples($senses, 50));
}

/**
 * Render the visible entry-detail affordance for one result card.
 *
 * @param array<int,string> $summary_chips
 */
function ll_tools_dictionary_render_result_detail_action(string $detail_url, int $entry_id = 0, array $summary_chips = []): string {
    if ($detail_url === '') {
        return '';
    }

    $attrs = ' class="ll-dictionary__details-link ll-dictionary__more-link" href="' . esc_url($detail_url) . '" data-ll-dictionary-detail-link';
    if ($entry_id > 0) {
        $attrs .= ' data-entry-id="' . esc_attr((string) $entry_id) . '"';
    }

    $html = '<div class="ll-dictionary__card-actions">';
    $html .= '<a' . $attrs . '>' . esc_html__('View details', 'll-tools-text-domain') . '</a>';
    if (!empty($summary_chips)) {
        $html .= '<span class="ll-dictionary__detail-chips" aria-label="' . esc_attr__('Additional entry information', 'll-tools-text-domain') . '">';
        foreach ($summary_chips as $chip) {
            $chip = trim((string) $chip);
            if ($chip === '') {
                continue;
            }
            $html .= '<span class="ll-dictionary__detail-chip">' . esc_html($chip) . '</span>';
        }
        $html .= '</span>';
    }
    $html .= '</div>';

    return $html;
}

/**
 * Only known Jacobson-based forms can be respelled. Lerch has a modern
 * practical title, but the printed headword bypasses this helper entirely.
 */
function ll_tools_dictionary_display_spelling(string $text, array $sources): string {
    $escaped = esc_html($text);
    if (!$sources || !function_exists('ll_tools_zza_markup') || preg_match('/[îÎ]|[iI]\x{0302}/u', $text)) {
        return $escaped;
    }
    foreach ($sources as $source) {
        if (!in_array($source['id'] ?? '', ['dezd', 'harun', 'harun-turgut', 'palu-bingol-harun-turgut', 'lerch-1858'], true)
            && !in_array($source['label'] ?? '', ['DEZD - Kirmancki Dictionary', 'Palu - Bingöl Harun Turgut', 'Peter Lerch (1858)'], true)) {
            return $escaped;
        }
    }
    return ll_tools_zza_markup($escaped);
}

/**
 * @param array<string,mixed> $item
 */
function ll_tools_dictionary_render_result_card(array $item, string $detail_url = ''): string {
    $entry_id = max(0, (int) ($item['id'] ?? 0));
    $title = trim((string) ($item['title'] ?? ''));
    $translation = trim((string) ($item['translation'] ?? ''));
    $pos_slug = sanitize_title((string) ($item['pos_slug'] ?? ''));
    $pos_label = trim((string) ($item['pos_label'] ?? ''));
    $entry_type = trim((string) ($item['entry_type'] ?? ''));
    $wordset_name = trim((string) ($item['wordset_name'] ?? ''));
    $wordset_names = array_values(array_filter(array_map('strval', (array) ($item['wordset_names'] ?? []))));
    $translation_is_ai = !empty($item['translation_is_ai']);
    $sense_count = max(0, (int) ($item['sense_count'] ?? 0));
    $linked_word_count = max(0, (int) ($item['linked_word_count'] ?? 0));
    $senses = (array) ($item['senses'] ?? []);
    $linked_words = (array) ($item['linked_words'] ?? []);
    $sources = array_values(array_filter((array) ($item['sources'] ?? []), 'is_array'));
    $dialects = array_values(array_filter(array_map('strval', (array) ($item['dialects'] ?? []))));
    $preferred_languages = array_values(array_filter(array_map('strval', (array) ($item['preferred_languages'] ?? []))));
    $visible_translation_groups = ll_tools_dictionary_filter_translation_groups(
        array_values(array_filter((array) ($item['translation_groups'] ?? []), 'is_array')),
        $preferred_languages
    );

    if (empty($wordset_names) && $wordset_name !== '') {
        $wordset_names[] = $wordset_name;
    }

    $html = '<article class="ll-dictionary__card">';
    $html .= '<div class="ll-dictionary__card-head">';
    $html .= '<div class="ll-dictionary__title-wrap">';
    $html .= '<h3 class="ll-dictionary__title">';
    $title_html = ll_tools_dictionary_display_spelling($title, $sources);
    if ($detail_url !== '') {
        $html .= '<a class="ll-dictionary__title-link" href="' . esc_url($detail_url) . '" data-ll-dictionary-detail-link' . ($entry_id > 0 ? ' data-entry-id="' . esc_attr((string) $entry_id) . '"' : '') . '>' . $title_html . '</a>';
    } else {
        $html .= $title_html;
    }
    $html .= '</h3>';
    if (empty($visible_translation_groups) && $translation !== '') {
        $html .= '<div class="ll-dictionary__summary">' . ll_tools_dictionary_render_text_block($translation, 'summary', 220);
        if ($translation_is_ai) {
            $html .= ll_tools_dictionary_render_ai_translation_indicator();
        }
        $html .= '</div>';
    }
    $html .= '</div>';
    $html .= '<div class="ll-dictionary__badges">';
    if ($pos_label !== '') {
        $html .= ll_tools_dictionary_render_badge($pos_label, 'pos');
    }
    if (ll_tools_dictionary_should_render_entry_type_badge($entry_type, $pos_slug, $pos_label)) {
        $html .= ll_tools_dictionary_render_badge($entry_type, 'type');
    }
    foreach ($wordset_names as $name) {
        $name = trim((string) $name);
        if ($name === '') {
            continue;
        }
        $html .= ll_tools_dictionary_render_badge($name, 'wordset');
    }
    if ($linked_word_count > 0) {
        $html .= ll_tools_dictionary_render_badge(
            sprintf(
                /* translators: %d: linked word count */
                _n('%d linked word', '%d linked words', $linked_word_count, 'll-tools-text-domain'),
                $linked_word_count
            ),
            'linked'
        );
    }
    foreach ($sources as $source) {
        $label = trim((string) ($source['label'] ?? ''));
        if ($label === '') {
            continue;
        }
        $html .= ll_tools_dictionary_render_badge($label, 'source', (string) ($source['attribution_url'] ?? ''));
    }
    foreach ($dialects as $dialect) {
        if ($dialect === '') {
            continue;
        }
        $html .= ll_tools_dictionary_render_badge($dialect, 'dialect');
    }
    $html .= '</div></div>';

    if (!empty($visible_translation_groups)) {
        $html .= '<div class="ll-dictionary__card-translations">';
        if ($translation_is_ai) {
            $html .= '<div class="ll-dictionary__translation-ai-row">' . ll_tools_dictionary_render_ai_translation_indicator() . '</div>';
        }
        $html .= ll_tools_dictionary_render_translation_groups($visible_translation_groups) . '</div>';
    }

    $hidden_sense_count = 0;
    if (!empty($senses)) {
        $summary_lookup = $translation !== '' && function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
            ? ll_tools_dictionary_entry_normalize_lookup_value($translation)
            : strtolower($translation);
        $rendered_sense_count = 0;
        $summary_replaced_sense = 0;
        $sense_items_html = '';
        foreach ($senses as $sense) {
            if (!is_array($sense)) {
                continue;
            }

            $definition = function_exists('ll_tools_dictionary_get_preferred_translation_text')
                ? ll_tools_dictionary_get_preferred_translation_text($sense, $preferred_languages, true)
                : trim((string) ($sense['definition'] ?? ''));
            $sense_type = trim((string) ($sense['entry_type'] ?? ''));
            $gender = trim((string) ($sense['gender_number'] ?? ''));
            $parent = trim((string) ($sense['parent'] ?? ''));
            if ($definition === '') {
                continue;
            }
            $definition_lookup = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
                ? ll_tools_dictionary_entry_normalize_lookup_value($definition)
                : strtolower($definition);
            if ($summary_lookup !== '' && $definition_lookup !== '' && $definition_lookup === $summary_lookup) {
                $summary_replaced_sense = 1;
                continue;
            }

            $meta_parts = [];
            $sense_label = function_exists('ll_tools_dictionary_get_sense_part_of_speech_label')
                ? ll_tools_dictionary_get_sense_part_of_speech_label((array) $sense)
                : '';
            if ($sense_label !== '') {
                $meta_parts[] = $sense_label;
            } elseif ($sense_type !== '') {
                $meta_parts[] = function_exists('ll_tools_dictionary_format_entry_type_label')
                    ? ll_tools_dictionary_format_entry_type_label($sense_type)
                    : $sense_type;
            }
            if ($gender !== '') {
                $meta_parts[] = $gender;
            }
            if ($parent !== '') {
                $meta_parts[] = sprintf(
                    /* translators: %s: parent headword */
                    __('Parent: %s', 'll-tools-text-domain'),
                    $parent
                );
            }
            $sense_items_html .= '<li class="ll-dictionary__sense-item">';
            $sense_items_html .= ll_tools_dictionary_render_text_block($definition, 'sense', 240);
            if (!empty($meta_parts)) {
                $sense_items_html .= '<span class="ll-dictionary__sense-meta">' . esc_html(implode(' • ', $meta_parts)) . '</span>';
            }
            $sense_items_html .= '</li>';
            $rendered_sense_count++;
        }
        if ($sense_items_html !== '') {
            $html .= '<ol class="ll-dictionary__sense-list">' . $sense_items_html . '</ol>';
        }
        $hidden_sense_count = max(0, $sense_count - $rendered_sense_count - $summary_replaced_sense);
    }

    if (!empty($linked_words)) {
        $html .= '<div class="ll-dictionary__linked">';
        foreach ($linked_words as $word) {
            if (!is_array($word)) {
                continue;
            }
            $word_text = trim((string) ($word['word_text'] ?? ''));
            $translation_text = trim((string) ($word['translation_text'] ?? ''));
            $wordset_text = trim((string) ($word['wordset_name'] ?? ''));
            if ($word_text === '') {
                continue;
            }
            $html .= '<span class="ll-dictionary__chip">';
            $word_html = esc_html($word_text);
            if (function_exists('ll_tools_zza_target_wordset') && ll_tools_zza_target_wordset((int) ($word['wordset_id'] ?? 0))) {
                $word_html = ll_tools_zza_markup($word_html);
            }
            $html .= '<span class="ll-dictionary__chip-word">' . $word_html . '</span>';
            if ($translation_text !== '') {
                $html .= '<span class="ll-dictionary__chip-translation">' . esc_html($translation_text) . '</span>';
            }
            if ($wordset_text !== '') {
                $html .= '<span class="ll-dictionary__chip-translation">' . esc_html($wordset_text) . '</span>';
            }
            $html .= '</span>';
        }
        $html .= '</div>';
    }

    $detail_chips = [];
    if ($hidden_sense_count > 0) {
        $detail_chips[] = sprintf(
            /* translators: %d: number of hidden senses */
            _n('+ %d more sense', '+ %d more senses', $hidden_sense_count, 'll-tools-text-domain'),
            $hidden_sense_count
        );
    }

    $example_count = ll_tools_dictionary_count_result_sense_examples($senses);
    if ($example_count > 0) {
        $detail_chips[] = sprintf(
            /* translators: %d: example sentence count */
            _n('%d example', '%d examples', $example_count, 'll-tools-text-domain'),
            $example_count
        );
    }

    $hidden_linked_word_count = max(0, $linked_word_count - count($linked_words));
    if ($hidden_linked_word_count > 0) {
        $detail_chips[] = sprintf(
            /* translators: %d: number of hidden linked words */
            _n('+ %d more linked word', '+ %d more linked words', $hidden_linked_word_count, 'll-tools-text-domain'),
            $hidden_linked_word_count
        );
    }

    $html .= ll_tools_dictionary_render_result_detail_action($detail_url, $entry_id, $detail_chips);
    $html .= '</article>';

    return $html;
}

/**
 * Render the fail-closed state used by synchronous detail requests.
 */
function ll_tools_dictionary_render_source_incomplete_state(): string {
    return '<div class="ll-dictionary__empty"><p>'
        . esc_html__('Dictionary data is temporarily unavailable. Please try again in a moment.', 'll-tools-text-domain')
        . '</p></div>';
}

/**
 * Pair a facsimile with its own printed spelling, citation and preferred gloss.
 * Keep the original outside all alphabet-switching and inline editor markup.
 */
function ll_tools_dictionary_render_source_scan(array $sense, int $sense_index, array $preferred_languages): string {
    $path = ll_tools_dictionary_sanitize_source_scan($sense['source_scan'] ?? '');
    if ($path === '') {
        return '';
    }

    $base_url = (string) (wp_get_upload_dir()['baseurl'] ?? '');
    if ($base_url === '') {
        return '';
    }
    $url = esc_url(trailingslashit($base_url) . $path, ['http', 'https']);
    if ($url === '') {
        return '';
    }

    $source = trim((string) ($sense['source_dictionary'] ?? ''));
    $citation = $source !== '' ? $source : __('Source', 'll-tools-text-domain');
    $page = trim((string) ($sense['page_number'] ?? ''));
    if ($page !== '') {
        /* translators: %s: printed page number. */
        $citation .= ' · ' . sprintf(__('Page %s', 'll-tools-text-domain'), $page);
    }
    $headword = (string) ($sense['raw_headword'] ?? '');
    $meaning = ll_tools_dictionary_get_preferred_translation_text($sense, $preferred_languages, true);
    $label = $headword !== '' ? $citation . ' · ' . $headword : $citation;
    $open = __('Open in a new tab', 'll-tools-text-domain');

    $html = '<figure class="ll-dictionary__detail-section ll-dictionary__source-scan">';
    $html .= '<figcaption><span class="ll-dictionary__scan-citation">' . esc_html($citation) . '</span>';
    if ($headword !== '') {
        $language = ll_tools_dictionary_normalize_language_key((string) ($sense['entry_lang'] ?? ''));
        $html .= '<span class="ll-dictionary__scan-headword" dir="auto"'
            . ($language !== '' ? ' lang="' . esc_attr(str_replace('_', '-', $language)) . '"' : '')
            . '>' . esc_html($headword) . '</span>';
    }
    if (($sense['source_id'] ?? '') === 'lerch-1858' && !empty($sense['source_entry'])) {
        $html .= '<span lang="zza">' . ll_tools_dictionary_display_spelling(
            (string) $sense['source_entry'], [['id' => 'lerch-1858']]
        ) . '</span>';
    }
    if ($meaning !== '') {
        $language = ll_tools_dictionary_get_editable_sense_language($sense, $preferred_languages);
        $html .= '<span data-ll-dictionary-scan-meaning data-sense-index="' . (int) $sense_index . '" data-language="' . esc_attr($language) . '" dir="auto"'
            . ($language !== '' ? ' lang="' . esc_attr(str_replace('_', '-', $language)) . '"' : '')
            . '>' . esc_html($meaning) . '</span>';
    }
    $html .= '</figcaption>';
    $html .= '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr($open . ' · ' . $label) . '">';
    $html .= '<img loading="lazy" decoding="async" src="' . $url . '" alt="' . esc_attr($label) . '">';
    $html .= '<span>' . esc_html($open) . ' <span aria-hidden="true">↗</span></span></a></figure>';
    return $html;
}

/**
 * Render one dictionary entry detail view.
 */
function ll_tools_dictionary_render_detail_view(int $entry_id, string $base_url, array $preferred_languages = [], array $source_ids = []): string {
    $display_source_filter_ids = function_exists('ll_tools_dictionary_get_single_source_display_filter')
        ? ll_tools_dictionary_get_single_source_display_filter($source_ids)
        : [];
    $entry = function_exists('ll_tools_dictionary_get_entry_data')
        ? ll_tools_dictionary_get_entry_data($entry_id, 12, 8, $preferred_languages, $display_source_filter_ids)
        : [];
    if (
        function_exists('ll_tools_dictionary_browser_get_query_error')
        && ll_tools_dictionary_browser_get_query_error() instanceof WP_Error
    ) {
        return ll_tools_dictionary_render_source_incomplete_state();
    }
    if (empty($entry)) {
        return '<div class="ll-dictionary__empty"><p>' . esc_html__('That dictionary entry could not be found.', 'll-tools-text-domain') . '</p></div>';
    }

    $title = trim((string) ($entry['title'] ?? ''));
    $summary = trim((string) ($entry['translation'] ?? ''));
    $translation_is_ai = !empty($entry['translation_is_ai']);
    $senses = array_values(array_filter((array) ($entry['senses'] ?? []), 'is_array'));
    if (function_exists('ll_tools_get_dictionary_entry_senses')) {
        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        if (
            function_exists('ll_tools_dictionary_browser_get_query_error')
            && ll_tools_dictionary_browser_get_query_error() instanceof WP_Error
        ) {
            return ll_tools_dictionary_render_source_incomplete_state();
        }
        if (!empty($display_source_filter_ids) && function_exists('ll_tools_dictionary_filter_senses_by_source_filter')) {
            $senses = ll_tools_dictionary_filter_senses_by_source_filter($senses, $display_source_filter_ids);
            if (empty($senses)) {
                return '<div class="ll-dictionary__empty"><p>' . esc_html__('That dictionary entry could not be found.', 'll-tools-text-domain') . '</p></div>';
            }
            if (function_exists('ll_tools_dictionary_build_translation_summary')) {
                $summary = ll_tools_dictionary_build_translation_summary($senses, '', $preferred_languages);
            }
        }
    }
    $can_inline_edit = empty($display_source_filter_ids) && ll_tools_dictionary_user_can_inline_edit_entry($entry_id);
    $translation_groups = ll_tools_dictionary_filter_translation_groups(
        ll_tools_dictionary_collect_translation_groups($senses, $preferred_languages),
        $preferred_languages
    );
    $editable_translation_groups = $can_inline_edit
        ? ll_tools_dictionary_filter_editable_translation_groups(
            ll_tools_dictionary_collect_editable_translation_groups($senses, $preferred_languages),
            $preferred_languages
        )
        : [];
    $parent_notes = ll_tools_dictionary_collect_parent_notes($senses);
    $sense_examples = ll_tools_dictionary_collect_sense_examples($senses, 12);
    $should_render_sense_breakdown = !empty($senses) && (empty($translation_groups) || count($senses) > 1);
    $sources = function_exists('ll_tools_dictionary_collect_sources') ? ll_tools_dictionary_collect_sources($senses) : [];
    $dialects = ll_tools_dictionary_collect_entry_dialects($senses);
    if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
        ll_tools_dictionary_browser_prepare_source_read();
    }
    $needs_review = function_exists('ll_tools_dictionary_entry_has_review_flag')
        ? ll_tools_dictionary_entry_has_review_flag($entry_id)
        : false;
    if (
        function_exists('ll_tools_dictionary_browser_capture_query_error')
        && ll_tools_dictionary_browser_capture_query_error('detail_review_flag') instanceof WP_Error
    ) {
        return ll_tools_dictionary_render_source_incomplete_state();
    }
    $wordset_names = array_values(array_filter(array_map('strval', (array) ($entry['wordset_names'] ?? []))));
    $linked_word_preview_limit = ll_tools_dictionary_detail_linked_words_preview_limit();
    $linked_word_preview_ids = $linked_word_preview_limit > 0
        ? ll_tools_dictionary_get_public_word_ids_for_entry($entry_id, $linked_word_preview_limit + 1)
        : [];
    if (
        function_exists('ll_tools_dictionary_browser_get_query_error')
        && ll_tools_dictionary_browser_get_query_error() instanceof WP_Error
    ) {
        return ll_tools_dictionary_render_source_incomplete_state();
    }
    $has_more_linked_words = count($linked_word_preview_ids) > $linked_word_preview_limit;
    $word_ids = $linked_word_preview_limit > 0
        ? array_slice($linked_word_preview_ids, 0, $linked_word_preview_limit)
        : [];
    $related_entries = ll_tools_dictionary_collect_related_entries($entry_id, $preferred_languages, 6, $display_source_filter_ids);
    if (
        function_exists('ll_tools_dictionary_browser_get_query_error')
        && ll_tools_dictionary_browser_get_query_error() instanceof WP_Error
    ) {
        return ll_tools_dictionary_render_source_incomplete_state();
    }
    $current_source_query = ll_tools_dictionary_shortcode_build_source_query_value($source_ids);

    $back_url = ll_tools_dictionary_build_url($base_url, [
        'll_dictionary_q' => isset($_GET['ll_dictionary_q']) ? sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_q'])) : '',
        'll_dictionary_scope' => ll_tools_dictionary_shortcode_resolve_search_scopes_from_request($_GET),
        'll_dictionary_letter' => isset($_GET['ll_dictionary_letter']) ? sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_letter'])) : '',
        'll_dictionary_pos' => isset($_GET['ll_dictionary_pos']) ? sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_pos'])) : '',
        'll_dictionary_source' => $current_source_query,
        'll_dictionary_dialect' => isset($_GET['ll_dictionary_dialect']) ? sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_dialect'])) : '',
        'll_dictionary_page' => isset($_GET['ll_dictionary_page']) ? (string) max(1, (int) wp_unslash((string) $_GET['ll_dictionary_page'])) : '',
    ]);

    $html = '<article class="ll-dictionary__detail" data-ll-dictionary-detail>';
    $html .= '<div class="ll-dictionary__detail-top">';
    $html .= '<a class="ll-dictionary__back" href="' . esc_url($back_url) . '" data-ll-dictionary-back>' . esc_html__('Back to dictionary', 'll-tools-text-domain') . '</a>';
    $html .= '</div>';

    $html .= '<header class="ll-dictionary__detail-header">';
    $html .= '<div class="ll-dictionary__detail-heading-wrap">';
    if ($can_inline_edit) {
        $html .= ll_tools_dictionary_render_inline_title_editor($entry_id, $title);
    } else {
        $html .= '<h3 class="ll-dictionary__detail-title">' . ll_tools_dictionary_display_spelling($title, $sources) . '</h3>';
    }
    if (empty($translation_groups) && ($summary !== '' || $can_inline_edit)) {
        $html .= '<div class="ll-dictionary__detail-summary-wrap">';
        $html .= '<p class="ll-dictionary__detail-summary" data-ll-dictionary-summary' . ($summary === '' ? ' hidden' : '') . '>' . esc_html($summary) . '</p>';
        if ($summary !== '' && $translation_is_ai) {
            $html .= ll_tools_dictionary_render_ai_translation_indicator();
        }
        $html .= '</div>';
    }
    $html .= '</div>';
    $html .= '<div class="ll-dictionary__detail-side">';
    if ($can_inline_edit) {
        $html .= ll_tools_dictionary_render_detail_admin_meta($entry_id, $needs_review);
    }
    $html .= '<div class="ll-dictionary__badges">';
    if (!empty($entry['pos_label'])) {
        $html .= ll_tools_dictionary_render_badge((string) $entry['pos_label'], 'pos');
    }
    if (ll_tools_dictionary_should_render_entry_type_badge(
        (string) ($entry['entry_type'] ?? ''),
        (string) ($entry['pos_slug'] ?? ''),
        (string) ($entry['pos_label'] ?? '')
    )) {
        $html .= ll_tools_dictionary_render_badge((string) $entry['entry_type'], 'type');
    }
    foreach ($wordset_names as $wordset_name) {
        $wordset_name = trim((string) $wordset_name);
        if ($wordset_name === '') {
            continue;
        }
        $html .= ll_tools_dictionary_render_badge($wordset_name, 'wordset');
    }
    foreach ($sources as $source) {
        $label = trim((string) ($source['label'] ?? ''));
        if ($label === '') {
            continue;
        }
        $html .= ll_tools_dictionary_render_badge($label, 'source', (string) ($source['attribution_url'] ?? ''));
    }
    foreach ($dialects as $dialect) {
        if ($dialect === '') {
            continue;
        }
        $html .= ll_tools_dictionary_render_badge($dialect, 'dialect');
    }
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</header>';

    if (!empty($translation_groups)) {
        $html .= '<section class="ll-dictionary__detail-section">';
        $html .= '<h4 class="ll-dictionary__section-title">' . esc_html__('Definitions', 'll-tools-text-domain') . '</h4>';
        if ($translation_is_ai) {
            $html .= '<div class="ll-dictionary__translation-ai-row">' . ll_tools_dictionary_render_ai_translation_indicator() . '</div>';
        }
        $html .= $can_inline_edit
            ? ll_tools_dictionary_render_editable_translation_groups($entry_id, $editable_translation_groups)
            : ll_tools_dictionary_render_translation_groups($translation_groups);
        if (!empty($parent_notes)) {
            $html .= '<div class="ll-dictionary__detail-notes">';
            foreach ($parent_notes as $note) {
                $html .= '<p class="ll-dictionary__detail-note">' . esc_html($note) . '</p>';
            }
            $html .= '</div>';
        }
        $html .= '</section>';
    }

    // Single-sense entries often have definitions but no separate sense list.
    foreach ($senses as $sense_index => $sense) {
        if (isset($sense['source_scan'])) {
            $html .= ll_tools_dictionary_render_source_scan($sense, $sense_index, $preferred_languages);
        }
    }

    if ($should_render_sense_breakdown) {
        $html .= '<section class="ll-dictionary__detail-section">';
        $html .= '<h4 class="ll-dictionary__section-title">' . esc_html__('Senses', 'll-tools-text-domain') . '</h4>';
        $html .= '<ol class="ll-dictionary__sense-list ll-dictionary__sense-list--detail">';
        foreach ($senses as $sense_index => $sense) {
            $sense_text = function_exists('ll_tools_dictionary_get_preferred_translation_text')
                ? ll_tools_dictionary_get_preferred_translation_text((array) $sense, $preferred_languages, true)
                : trim((string) ($sense['definition'] ?? ''));
            if ($sense_text === '') {
                continue;
            }

            $meta_parts = [];
            foreach (['entry_type', 'gender_number'] as $field) {
                $value = trim((string) ($sense[$field] ?? ''));
                if ($field === 'entry_type') {
                    $sense_label = function_exists('ll_tools_dictionary_get_sense_part_of_speech_label')
                        ? ll_tools_dictionary_get_sense_part_of_speech_label((array) $sense)
                        : '';
                    if ($sense_label !== '') {
                        $meta_parts[] = $sense_label;
                        continue;
                    }
                    if ($value !== '' && function_exists('ll_tools_dictionary_format_entry_type_label')) {
                        $value = ll_tools_dictionary_format_entry_type_label($value);
                    }
                }
                if ($value !== '') {
                    $meta_parts[] = $value;
                }
            }
            if (!empty($sense['parent'])) {
                $meta_parts[] = sprintf(__('Parent: %s', 'll-tools-text-domain'), (string) $sense['parent']);
            }
            foreach ((array) (function_exists('ll_tools_dictionary_get_sense_dialects') ? ll_tools_dictionary_get_sense_dialects((array) $sense) : []) as $dialect) {
                $dialect = trim((string) $dialect);
                if ($dialect !== '') {
                    $meta_parts[] = $dialect;
                }
            }

            $detail_translations = [];
            foreach ((array) (function_exists('ll_tools_dictionary_get_sense_translations') ? ll_tools_dictionary_get_sense_translations((array) $sense) : []) as $language => $value) {
                $value = trim((string) $value);
                if ($value === '') {
                    continue;
                }
                $detail_translations[] = '<span class="ll-dictionary__sense-translation">'
                    . '<span class="ll-dictionary__sense-lang">' . esc_html(function_exists('ll_tools_dictionary_get_language_label') ? ll_tools_dictionary_get_language_label((string) $language) : strtoupper((string) $language)) . '</span>'
                    . '<span class="ll-dictionary__sense-value">' . esc_html($value) . '</span>'
                    . '</span>';
            }

            $html .= '<li class="ll-dictionary__sense-item">';
            if ($can_inline_edit) {
                $html .= ll_tools_dictionary_render_inline_definition_editor(
                    $entry_id,
                    $sense_text,
                    (int) $sense_index,
                    ll_tools_dictionary_get_editable_sense_language((array) $sense, $preferred_languages),
                    __('Definition', 'll-tools-text-domain')
                );
            } else {
                $html .= '<span class="ll-dictionary__sense-text">' . esc_html($sense_text) . '</span>';
            }
            if (!empty($detail_translations)) {
                $html .= '<span class="ll-dictionary__sense-translations">' . implode('', $detail_translations) . '</span>';
            }
            if (!empty($meta_parts)) {
                $html .= '<span class="ll-dictionary__sense-meta">' . esc_html(implode(' • ', $meta_parts)) . '</span>';
            }
            $html .= '</li>';
        }
        $html .= '</ol></section>';
    }

    if (!empty($sense_examples)) {
        $html .= '<section class="ll-dictionary__detail-section">';
        $html .= '<h4 class="ll-dictionary__section-title">' . esc_html__('Examples', 'll-tools-text-domain') . '</h4>';
        $html .= '<ol class="ll-dictionary__example-list">';
        foreach ($sense_examples as $example) {
            $example_text = trim((string) ($example['example'] ?? ''));
            $translation_text = trim((string) ($example['translation'] ?? ''));
            if ($example_text === '') {
                continue;
            }

            $html .= '<li class="ll-dictionary__example-item">';
            $html .= '<p class="ll-dictionary__example-text">' . ll_tools_dictionary_display_spelling($example_text, $sources) . '</p>';
            if ($translation_text !== '') {
                $html .= '<p class="ll-dictionary__example-translation">' . esc_html($translation_text) . '</p>';
            }
            $html .= '</li>';
        }
        $html .= '</ol></section>';
    }

    if (!empty($sources)) {
        $html .= '<section class="ll-dictionary__detail-section">';
        $html .= '<h4 class="ll-dictionary__section-title">' . esc_html__('Sources', 'll-tools-text-domain') . '</h4>';
        foreach ($sources as $source) {
            $label = trim((string) ($source['label'] ?? ''));
            $attribution_text = trim((string) ($source['attribution_text'] ?? ''));
            $attribution_url = trim((string) ($source['attribution_url'] ?? ''));
            if ($label === '') {
                continue;
            }

            $html .= '<div class="ll-dictionary__source-item">';
            $html .= '<div class="ll-dictionary__source-heading">';
            $html .= ll_tools_dictionary_render_badge($label, 'source', $attribution_url);
            $html .= '</div>';
            if ($attribution_text !== '') {
                $html .= '<p class="ll-dictionary__source-copy">' . esc_html($attribution_text) . '</p>';
            }
            if ($attribution_url !== '') {
                $html .= '<p class="ll-dictionary__source-copy"><a href="' . esc_url($attribution_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View source page', 'll-tools-text-domain') . '</a></p>';
            }
            $html .= '</div>';
        }
        $html .= '</section>';
    }

    if (!empty($word_ids)) {
        $linked_words_attrs = $has_more_linked_words
            ? ' data-ll-linked-words-truncated="1" data-ll-linked-words-limit="' . esc_attr((string) $linked_word_preview_limit) . '"'
            : '';
        $html .= '<section class="ll-dictionary__detail-section"' . $linked_words_attrs . '>';
        $html .= '<h4 class="ll-dictionary__section-title">' . esc_html__('Linked Words', 'll-tools-text-domain') . '</h4>';
        $shortcode = '[word_grid dictionary_links="1" word_ids="' . esc_attr(implode(',', $word_ids)) . '"]';
        if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
            ll_tools_dictionary_browser_prepare_source_read();
        }
        $linked_words_html = do_shortcode($shortcode);
        if (
            function_exists('ll_tools_dictionary_browser_capture_query_error')
            && ll_tools_dictionary_browser_capture_query_error('detail_linked_words_render') instanceof WP_Error
        ) {
            return ll_tools_dictionary_render_source_incomplete_state();
        }
        $html .= $linked_words_html;
        $html .= '</section>';
    }

    if (!empty($related_entries)) {
        $html .= '<section class="ll-dictionary__detail-section">';
        $html .= '<h4 class="ll-dictionary__section-title">' . esc_html__('Related Entries', 'll-tools-text-domain') . '</h4>';
        $html .= '<div class="ll-dictionary__related-list">';
        foreach ($related_entries as $related_entry) {
            $related_id = isset($related_entry['id']) ? (int) $related_entry['id'] : 0;
            if ($related_id <= 0) {
                continue;
            }
            $related_url = ll_tools_dictionary_build_detail_url(
                $base_url,
                $related_id,
                isset($_GET['ll_dictionary_q']) ? sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_q'])) : '',
                ll_tools_dictionary_shortcode_resolve_search_scopes_from_request($_GET),
                isset($_GET['ll_dictionary_letter']) ? sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_letter'])) : '',
                isset($_GET['ll_dictionary_pos']) ? sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_pos'])) : '',
                isset($_GET['ll_dictionary_page']) ? max(1, (int) wp_unslash((string) $_GET['ll_dictionary_page'])) : 1,
                $current_source_query,
                isset($_GET['ll_dictionary_dialect']) ? sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_dialect'])) : ''
            );
            $html .= '<a class="ll-dictionary__related-card" href="' . esc_url($related_url) . '" data-ll-dictionary-detail-link data-entry-id="' . esc_attr((string) $related_id) . '">';
            $html .= '<span class="ll-dictionary__related-title">' . esc_html((string) ($related_entry['title'] ?? '')) . '</span>';
            if (!empty($related_entry['translation'])) {
                $html .= '<span class="ll-dictionary__related-summary">' . esc_html((string) $related_entry['translation']) . '</span>';
            }
            $html .= '</a>';
        }
        $html .= '</div></section>';
    }

    $html .= '</article>';

    if (
        function_exists('ll_tools_dictionary_browser_capture_query_error')
        && ll_tools_dictionary_browser_capture_query_error('detail_view_final') instanceof WP_Error
    ) {
        return ll_tools_dictionary_render_source_incomplete_state();
    }

    return $html;
}

/**
 * @param array<string,mixed> $query
 */
function ll_tools_dictionary_render_pagination(array $query, string $base_url, string $search, array $search_scopes, string $letter, string $pos_slug, array $source_ids = [], string $dialect = ''): string {
    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes($search_scopes);
    $page = max(1, (int) ($query['page'] ?? 1));
    $total_pages = max(1, (int) ($query['total_pages'] ?? 1));
    if ($total_pages <= 1) {
        return '';
    }

    $html = '<nav class="ll-dictionary__pagination" aria-label="' . esc_attr__('Dictionary pagination', 'll-tools-text-domain') . '">';

    $prev_url = ll_tools_dictionary_build_url($base_url, [
        'll_dictionary_q' => $search,
        'll_dictionary_scope' => $search_scopes,
        'll_dictionary_letter' => $letter,
        'll_dictionary_pos' => $pos_slug,
        'll_dictionary_source' => $source_ids,
        'll_dictionary_dialect' => $dialect,
        'll_dictionary_page' => (string) max(1, $page - 1),
    ]);
    $next_url = ll_tools_dictionary_build_url($base_url, [
        'll_dictionary_q' => $search,
        'll_dictionary_scope' => $search_scopes,
        'll_dictionary_letter' => $letter,
        'll_dictionary_pos' => $pos_slug,
        'll_dictionary_source' => $source_ids,
        'll_dictionary_dialect' => $dialect,
        'll_dictionary_page' => (string) min($total_pages, $page + 1),
    ]);

    $html .= '<a class="ll-dictionary__page-button' . ($page <= 1 ? ' is-disabled' : '') . '" href="' . esc_url($page <= 1 ? '#' : $prev_url) . '"' . ($page <= 1 ? ' tabindex="-1" aria-disabled="true"' : '') . '>' . esc_html__('Previous', 'll-tools-text-domain') . '</a>';

    $start = max(1, $page - 2);
    $end = min($total_pages, $page + 2);
    if ($start > 1) {
        $start = max(1, min($start, $total_pages - 4));
        $end = min($total_pages, max($end, $start + 4));
    }

    for ($current = $start; $current <= $end; $current++) {
        $url = ll_tools_dictionary_build_url($base_url, [
            'll_dictionary_q' => $search,
            'll_dictionary_scope' => $search_scopes,
            'll_dictionary_letter' => $letter,
            'll_dictionary_pos' => $pos_slug,
            'll_dictionary_source' => $source_ids,
            'll_dictionary_dialect' => $dialect,
            'll_dictionary_page' => (string) $current,
        ]);
        $active = ($current === $page) ? ' is-active' : '';
        $html .= '<a class="ll-dictionary__page-number' . $active . '" href="' . esc_url($url) . '">' . esc_html((string) $current) . '</a>';
    }

    $html .= '<a class="ll-dictionary__page-button' . ($page >= $total_pages ? ' is-disabled' : '') . '" href="' . esc_url($page >= $total_pages ? '#' : $next_url) . '"' . ($page >= $total_pages ? ' tabindex="-1" aria-disabled="true"' : '') . '>' . esc_html__('Next', 'll-tools-text-domain') . '</a>';
    $html .= '</nav>';

    return $html;
}

/**
 * Run one dictionary browse/search query with normalized limits.
 *
 * @param array<int,string> $preferred_languages
 * @return array<string,mixed>
 */
function ll_tools_dictionary_run_browse_query(
    int $wordset_id,
    string $search,
    array $search_scopes,
    string $letter,
    int $page,
    string $pos_slug,
    array $source_ids,
    string $dialect,
    int $per_page,
    int $sense_limit,
    int $linked_word_limit,
    array $preferred_languages = [],
    array $query_limits = []
): array {
    if (!function_exists('ll_tools_dictionary_query_entries')) {
        return [
            'items' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => max(1, $per_page),
            'total_pages' => 1,
        ];
    }

    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes($search_scopes);
    $candidate_scan_limit = max(0, (int) ($query_limits['candidate_scan_limit'] ?? 0));
    $result_depth_limit = max(0, (int) ($query_limits['result_depth_limit'] ?? 0));

    $started = microtime(true);
    $query_args = [
        'search' => $search,
        'search_scopes' => $search_scopes,
        'letter' => $letter,
        'page' => max(1, $page),
        'per_page' => max(1, $per_page),
        'wordset_id' => max(0, $wordset_id),
        'pos_slug' => $pos_slug,
        'source_ids' => $source_ids,
        'dialect' => $dialect,
        'sense_limit' => max(1, $sense_limit),
        'linked_word_limit' => max(0, $linked_word_limit),
        'preferred_languages' => $preferred_languages,
        'post_status' => ['publish'],
    ];
    if ($candidate_scan_limit > 0) {
        $query_args['candidate_scan_limit'] = $candidate_scan_limit;
    }
    if ($result_depth_limit > 0) {
        $query_args['result_depth_limit'] = $result_depth_limit;
    }

    $query = ll_tools_dictionary_query_entries($query_args);
    if (!current_user_can('manage_options')) {
        $page_cap = ll_tools_dictionary_anonymous_live_search_page_cap();
        if ((int) ($query['total_pages'] ?? 1) > $page_cap) {
            $query['total_pages'] = $page_cap;
            $query['result_depth_limited'] = true;
        }
    }

    if (function_exists('ll_tools_dictionary_static_cache_debug_log')) {
        ll_tools_dictionary_static_cache_debug_log('browse_query', [
            'elapsed_ms' => round((microtime(true) - $started) * 1000, 2),
            'search' => $search !== '',
            'letter' => $letter,
            'page' => (int) ($query['page'] ?? $page),
            'total' => (int) ($query['total'] ?? 0),
        ]);
    }

    return $query;
}

function ll_tools_dictionary_browse_results_limited(array $query): bool {
    return !empty($query['candidate_scan_limited']) || !empty($query['result_depth_limited']);
}

/**
 * Render the browse-results region used by both the shortcode and live AJAX search.
 */
function ll_tools_dictionary_render_browse_results(array $query, string $base_url, string $search, array $search_scopes, string $letter, string $pos_slug, array $source_ids = [], string $dialect = ''): string {
    if (!empty($query['retryable'])) {
        return '<div class="ll-dictionary__empty ll-dictionary__empty--retryable" role="status">'
            . esc_html((string) ($query['message'] ?? __('Dictionary data is temporarily unavailable. Please try again in a moment.', 'll-tools-text-domain')))
            . '</div>';
    }

    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes($search_scopes);
    $items = (array) ($query['items'] ?? []);
    $total = max(0, (int) ($query['total'] ?? 0));
    $current_page = max(1, (int) ($query['page'] ?? 1));
    $per_page = max(1, (int) ($query['per_page'] ?? 20));
    $start_index = $total > 0 ? (($current_page - 1) * $per_page) + 1 : 0;
    $end_index = $total > 0 ? min($total, $start_index + count($items) - 1) : 0;

    ob_start();
    $limited = ll_tools_dictionary_browse_results_limited($query);
    if ($limited) : ?>
        <div class="ll-dictionary__meta">
            <p class="ll-dictionary__count"><?php esc_html_e('Results may be incomplete. Try a more specific search.', 'll-tools-text-domain'); ?></p>
        </div>
    <?php elseif ($total > 0) : ?>
        <div class="ll-dictionary__meta">
            <p class="ll-dictionary__count">
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: first visible result number, 2: last visible result number, 3: total result count */
                    __('Showing %1$d-%2$d of %3$d', 'll-tools-text-domain'),
                    $start_index,
                    $end_index,
                    $total
                ));
                ?>
            </p>
        </div>
    <?php else : ?>
        <div class="ll-dictionary__meta">
            <p class="ll-dictionary__count"><?php esc_html_e('No entries found.', 'll-tools-text-domain'); ?></p>
        </div>
    <?php endif;

    if (!empty($items)) : ?>
        <div class="ll-dictionary__results">
            <?php foreach ($items as $item) : ?>
                <?php
                $entry_id = isset($item['id']) ? (int) $item['id'] : 0;
                $detail_url = $entry_id > 0
                    ? ll_tools_dictionary_build_detail_url($base_url, $entry_id, $search, $search_scopes, $letter, $pos_slug, $current_page, ll_tools_dictionary_shortcode_build_source_query_value($source_ids), $dialect)
                    : '';
                ?>
                <?php echo ll_tools_dictionary_render_result_card((array) $item, $detail_url); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php endforeach; ?>
        </div>
        <?php echo ll_tools_dictionary_render_pagination($query, $base_url, $search, $search_scopes, $letter, $pos_slug, $source_ids, $dialect); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    <?php elseif (!$limited) : ?>
        <div class="ll-dictionary__empty">
            <?php if ($search !== '') : ?>
                <p><?php esc_html_e('Try a shorter query, another spelling, or switch to letter browsing.', 'll-tools-text-domain'); ?></p>
            <?php else : ?>
                <p><?php esc_html_e('No entries matched this filter yet.', 'll-tools-text-domain'); ?></p>
            <?php endif; ?>
        </div>
    <?php endif;

    return (string) ob_get_clean();
}

/**
 * Resolve a safe base URL for live dictionary responses.
 */
function ll_tools_dictionary_resolve_live_base_url(string $raw_base_url = ''): string {
    foreach ([$raw_base_url, (string) wp_get_referer()] as $candidate) {
        $candidate = wp_validate_redirect(trim(esc_url_raw($candidate)), '');
        if ($candidate === '') {
            continue;
        }

        $candidate = (string) remove_query_arg(ll_tools_dictionary_shortcode_query_keys(), $candidate);
        if (function_exists('ll_tools_dictionary_strip_noise_query_args_from_url')) {
            $candidate = ll_tools_dictionary_strip_noise_query_args_from_url($candidate);
        }
        $page_id = url_to_postid($candidate);
        if ($page_id > 0 && get_post_status($page_id) === 'publish') {
            return (string) get_permalink($page_id);
        }
    }

    return function_exists('ll_tools_get_dictionary_page_url')
        ? (string) ll_tools_get_dictionary_page_url()
        : home_url('/');
}

function ll_tools_dictionary_ajax_cache_ttl(): int {
    $ttl = (int) apply_filters('ll_tools_dictionary_ajax_cache_ttl', 10 * MINUTE_IN_SECONDS);
    return max(60, $ttl);
}

function ll_tools_dictionary_ajax_cache_enabled(): bool {
    return !is_user_logged_in();
}

function ll_tools_dictionary_ajax_cache_locale(): string {
    if (function_exists('determine_locale')) {
        return (string) determine_locale();
    }

    return function_exists('get_locale') ? (string) get_locale() : '';
}

function ll_tools_dictionary_send_ajax_cache_header(string $status): void {
    if (!headers_sent()) {
        header('X-LL-Dictionary-Ajax-Cache: ' . strtoupper($status));
    }
}

function ll_tools_dictionary_ajax_cache_args(array $args): array {
    $args['locale'] = ll_tools_dictionary_ajax_cache_locale();
    $args['plugin_version'] = defined('LL_TOOLS_VERSION') ? (string) LL_TOOLS_VERSION : '';
    ksort($args, SORT_STRING);

    return $args;
}

function ll_tools_dictionary_ajax_cache_build_lock_key(string $namespace, array $args): string {
    if (
        !ll_tools_dictionary_ajax_cache_enabled()
        || !function_exists('ll_tools_dictionary_browser_build_cache_key')
    ) {
        return '';
    }

    return ll_tools_dictionary_browser_build_cache_key(
        'ajax_' . sanitize_key($namespace),
        ll_tools_dictionary_ajax_cache_args($args)
    );
}

function ll_tools_dictionary_ajax_cache_build_lock_option(string $key): string {
    $normalized_key = preg_replace('/[^a-f0-9]/', '', strtolower($key));
    if (!is_string($normalized_key) || $normalized_key === '') {
        $normalized_key = md5($key);
    }

    return LL_TOOLS_DICTIONARY_AJAX_CACHE_BUILD_LOCK_OPTION_PREFIX . $normalized_key;
}

function ll_tools_dictionary_ajax_cache_build_lock_ttl(): int {
    $ttl = (int) apply_filters('ll_tools_dictionary_ajax_cache_build_lock_ttl', 15);
    return max(5, min(300, $ttl));
}

function ll_tools_dictionary_ajax_cache_acquire_build_lock(string $key): bool {
    global $wpdb;

    if ($key === '') {
        return true;
    }

    $option_name = ll_tools_dictionary_ajax_cache_build_lock_option($key);
    $now = time();
    $expires_at = $now + ll_tools_dictionary_ajax_cache_build_lock_ttl();
    $token = function_exists('wp_generate_uuid4')
        ? wp_generate_uuid4()
        : hash('sha256', $key . '|' . microtime(true) . '|' . wp_rand());
    $lease_value = $expires_at . '|' . $token;

    if (add_option($option_name, $lease_value, '', false)) {
        if (
            !isset($GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'])
            || !is_array($GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'])
        ) {
            $GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'] = [];
        }
        $GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'][$key] = [
            'option_name' => $option_name,
            'lease_value' => $lease_value,
        ];
        return true;
    }

    $current_value = (string) $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
        $option_name
    ));
    $separator = strpos($current_value, '|');
    $current_expires_at = $separator === false
        ? (int) $current_value
        : (int) substr($current_value, 0, $separator);
    if ($current_expires_at > $now) {
        return false;
    }

    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options}
         SET option_value = %s
         WHERE option_name = %s AND option_value = %s",
        $lease_value,
        $option_name,
        $current_value
    ));
    wp_cache_delete($option_name, 'options');
    if ($updated !== 1) {
        return false;
    }

    if (
        !isset($GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'])
        || !is_array($GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'])
    ) {
        $GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'] = [];
    }
    $GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'][$key] = [
        'option_name' => $option_name,
        'lease_value' => $lease_value,
    ];
    return true;
}

function ll_tools_dictionary_ajax_cache_release_build_lock(string $key): void {
    global $wpdb;

    if ($key === '') {
        return;
    }

    $leases = isset($GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'])
        && is_array($GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'])
        ? $GLOBALS['ll_tools_dictionary_ajax_cache_build_leases']
        : [];
    $lease = isset($leases[$key]) && is_array($leases[$key])
        ? $leases[$key]
        : [];
    $option_name = (string) ($lease['option_name'] ?? '');
    $lease_value = (string) ($lease['lease_value'] ?? '');
    if ($option_name === '' || $lease_value === '') {
        return;
    }

    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options}
         WHERE option_name = %s AND option_value = %s",
        $option_name,
        $lease_value
    ));
    wp_cache_delete($option_name, 'options');
    unset($GLOBALS['ll_tools_dictionary_ajax_cache_build_leases'][$key]);
}

function ll_tools_dictionary_ajax_cache_get(string $namespace, array $args) {
    static $request_cache = [];

    if (!ll_tools_dictionary_ajax_cache_enabled() || !function_exists('ll_tools_dictionary_browser_get_cached_payload')) {
        return null;
    }

    $cached = ll_tools_dictionary_browser_get_cached_payload(
        'ajax_' . sanitize_key($namespace),
        ll_tools_dictionary_ajax_cache_args($args),
        $request_cache
    );

    return is_array($cached) ? $cached : null;
}

function ll_tools_dictionary_ajax_cache_set(string $namespace, array $args, array $payload): void {
    static $request_cache = [];

    if (!ll_tools_dictionary_ajax_cache_enabled() || !function_exists('ll_tools_dictionary_browser_store_cached_payload')) {
        return;
    }

    ll_tools_dictionary_browser_store_cached_payload(
        'ajax_' . sanitize_key($namespace),
        ll_tools_dictionary_ajax_cache_args($args),
        $payload,
        ll_tools_dictionary_ajax_cache_ttl(),
        $request_cache
    );
}

function ll_tools_dictionary_anonymous_live_search_page_cap(): int {
    return max(1, (int) apply_filters('ll_tools_dictionary_anonymous_live_search_page_cap', 500));
}

function ll_tools_dictionary_anonymous_live_search_result_depth_cap(): int {
    $cap = (int) apply_filters('ll_tools_dictionary_anonymous_live_search_result_depth_cap', 600);
    return $cap > 0 ? max(1, $cap) : 0;
}

function ll_tools_dictionary_anonymous_live_search_candidate_scan_cap(): int {
    $cap = (int) apply_filters(
        'll_tools_dictionary_anonymous_live_search_candidate_scan_cap',
        ll_tools_dictionary_anonymous_live_search_result_depth_cap()
    );

    return $cap > 0 ? max(1, $cap) : 0;
}

function ll_tools_dictionary_clamp_page_to_result_depth(int $page, int $per_page, int $result_depth_cap): int {
    $page = max(1, $page);
    $per_page = max(1, $per_page);
    $result_depth_cap = max(0, $result_depth_cap);
    if ($result_depth_cap <= 0) {
        return $page;
    }

    return min($page, 1 + intdiv($result_depth_cap - 1, $per_page));
}

function ll_tools_dictionary_live_search_length(string $search): int {
    if (function_exists('mb_strlen')) {
        return (int) mb_strlen($search, 'UTF-8');
    }

    return strlen($search);
}

function ll_tools_dictionary_live_search_rate_limit_window(): int {
    return max(10, (int) apply_filters('ll_tools_dictionary_live_search_rate_limit_window', MINUTE_IN_SECONDS));
}

function ll_tools_dictionary_live_search_rate_limit_max_requests(): int {
    return max(1, (int) apply_filters('ll_tools_dictionary_live_search_rate_limit_max_requests', 60));
}

function ll_tools_dictionary_live_search_rate_limit_key(): string {
    $identity = ll_tools_dictionary_live_search_client_identifier();
    $hash = function_exists('wp_hash') ? wp_hash($identity) : md5($identity);

    return 'll_dict_live_search_rl_' . md5($hash);
}

function ll_tools_dictionary_live_search_client_identifier(): string {
    $ip = isset($_SERVER['REMOTE_ADDR'])
        ? trim((string) wp_unslash($_SERVER['REMOTE_ADDR']))
        : '';

    return $ip !== '' ? $ip : 'unknown';
}

function ll_tools_dictionary_live_search_rate_limit_status(): array {
    if (is_user_logged_in()) {
        return [
            'allowed' => true,
            'count' => 0,
            'limit' => 0,
            'retry_after' => 0,
        ];
    }

    return ll_tools_public_ajax_reserve_counter(
        'll_dict_live_search_rl_',
        ll_tools_dictionary_live_search_client_identifier(),
        ll_tools_dictionary_live_search_rate_limit_max_requests(),
        ll_tools_dictionary_live_search_rate_limit_window()
    );
}

function ll_tools_dictionary_live_search_rate_limit_allows(): bool {
    $status = ll_tools_dictionary_live_search_rate_limit_status();
    return !empty($status['allowed']);
}

function ll_tools_dictionary_live_search_reset_rate_limit(string $identifier = ''): void {
    if ($identifier === '') {
        $identifier = ll_tools_dictionary_live_search_client_identifier();
    }

    ll_tools_public_ajax_reset_counter('ll_dict_live_search_rl_', $identifier);
    delete_transient(ll_tools_dictionary_live_search_rate_limit_key());
}

function ll_tools_dictionary_live_search_client_inflight_limit(): int {
    return max(0, min(10, (int) apply_filters(
        'll_tools_dictionary_live_search_client_inflight_limit',
        2
    )));
}

function ll_tools_dictionary_live_search_client_inflight_ttl(): int {
    return max(5, min(120, (int) apply_filters(
        'll_tools_dictionary_live_search_client_inflight_ttl',
        30
    )));
}

function ll_tools_dictionary_live_search_acquire_client_inflight(): array {
    return ll_tools_public_ajax_acquire_client_lease(
        'll_dict_live_search_inflight_',
        ll_tools_dictionary_live_search_client_identifier(),
        ll_tools_dictionary_live_search_client_inflight_limit(),
        ll_tools_dictionary_live_search_client_inflight_ttl()
    );
}

function ll_tools_dictionary_live_search_reset_client_inflight(string $identifier = ''): void {
    if ($identifier === '') {
        $identifier = ll_tools_dictionary_live_search_client_identifier();
    }

    ll_tools_public_ajax_reset_client_leases('ll_dict_live_search_inflight_', $identifier);
}

function ll_tools_dictionary_live_search_build_wait_ms(): int {
    return max(0, min(5000, (int) apply_filters(
        'll_tools_dictionary_live_search_build_wait_ms',
        750
    )));
}

function ll_tools_dictionary_ajax_cache_wait_for_payload(string $namespace, array $args, int $wait_ms) {
    return ll_tools_public_ajax_wait_for_value(
        static function () use ($namespace, $args) {
            return ll_tools_dictionary_ajax_cache_get($namespace, $args);
        },
        $wait_ms
    );
}

function ll_tools_dictionary_send_cache_warming_ajax(int $retry_after = 1): void {
    $retry_after = max(1, min(10, $retry_after));
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    ll_tools_dictionary_send_ajax_cache_header('WARMING');
    wp_send_json_error([
        'code' => 'cache_warming',
        'message' => __('Search results are still being prepared. Please try again in a moment.', 'll-tools-text-domain'),
        'retry_after' => $retry_after,
    ], 202);
}

function ll_tools_dictionary_send_source_incomplete_ajax(?WP_Error $error = null): void {
    $retry_after = 2;
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'code' => $error instanceof WP_Error ? (string) $error->get_error_code() : 'dictionary_source_incomplete',
        'message' => $error instanceof WP_Error
            ? (string) $error->get_error_message()
            : __('Dictionary data is temporarily unavailable. Please try again in a moment.', 'll-tools-text-domain'),
        'retryable' => true,
        'retry_after' => $retry_after,
    ], 503);
}

/**
 * Abort one public dictionary request when a completeness-sensitive read failed.
 */
function ll_tools_dictionary_abort_on_source_incomplete_ajax(): void {
    $error = function_exists('ll_tools_dictionary_browser_get_query_error')
        ? ll_tools_dictionary_browser_get_query_error()
        : null;
    if ($error instanceof WP_Error) {
        ll_tools_dictionary_send_ajax_cache_header('SOURCE_INCOMPLETE');
        ll_tools_dictionary_send_source_incomplete_ajax($error);
    }
}

function ll_tools_dictionary_send_rate_limited_ajax(array $status = []): void {
    $retry_after = max(1, (int) ($status['retry_after'] ?? 1));
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'message' => __('Too many dictionary searches. Please wait a moment and try again.', 'll-tools-text-domain'),
        'code' => 'rate_limited',
        'retry_after' => $retry_after,
    ], 429);
}

function ll_tools_dictionary_shortcode_public_source_label(string $source_id, string $label): string {
    if ($source_id === 'hayig-werner' || stripos($label, 'hayig') !== false) {
        return str_replace('Hayig', 'Hayıg', $label !== '' ? $label : 'Hayıg/Werner');
    }

    return $label;
}

function ll_tools_dictionary_shortcode_get_source_filter_description(string $source_id, string $label): string {
    $source_id = function_exists('ll_tools_dictionary_normalize_source_id')
        ? ll_tools_dictionary_normalize_source_id($source_id)
        : sanitize_title($source_id);
    $label = trim($label);
    $registry = function_exists('ll_tools_get_dictionary_source_registry')
        ? ll_tools_get_dictionary_source_registry()
        : [];

    if (isset($registry[$source_id]) && is_array($registry[$source_id])) {
        $dialects = array_values(array_filter(array_map('strval', (array) ($registry[$source_id]['default_dialects'] ?? []))));
        if (!empty($dialects)) {
            return implode(', ', $dialects);
        }
    }

    if ($source_id === 'hayig-werner' || stripos($label, 'hayig') !== false || stripos($label, 'hayıg') !== false) {
        return 'Çermik';
    }
    if ($source_id === 'palu-bingol-harun-turgut' || $source_id === 'harun-turgut' || stripos($label, 'harun') !== false) {
        return 'Palu - Bingöl';
    }
    if ($source_id === 'dezd-kirmancki-dictionary' || $source_id === 'dezd' || stripos($label, 'dezd') !== false) {
        return __('Dialect not marked', 'll-tools-text-domain');
    }

    return '';
}

/**
 * Render a consistent multi-select dictionary filter dropdown.
 *
 * @param array<int,array<string,mixed>> $options
 * @param string[]                       $selected_values Empty means the public default: all options selected.
 */
function ll_tools_dictionary_render_filter_dropdown(
    string $label,
    string $all_label,
    string $input_name,
    array $options,
    array $selected_values = [],
    string $value_key = 'value',
    string $label_key = 'label',
    string $description_key = 'description'
): string {
    $normalized_options = [];
    foreach ($options as $option) {
        if (!is_array($option)) {
            continue;
        }
        $value = trim((string) ($option[$value_key] ?? ''));
        $option_label = trim((string) ($option[$label_key] ?? $value));
        if ($value === '' || $option_label === '') {
            continue;
        }
        $normalized_options[] = [
            'value' => $value,
            'label' => $option_label,
            'description' => trim((string) ($option[$description_key] ?? '')),
        ];
    }

    if (empty($normalized_options)) {
        return '';
    }

    $option_values = array_values(array_unique(array_map(static function (array $option): string {
        return (string) $option['value'];
    }, $normalized_options)));
    $selected_values = array_values(array_unique(array_filter(array_map('strval', $selected_values), static function (string $value): bool {
        return trim($value) !== '';
    })));
    $selected_lookup = array_fill_keys($selected_values, true);
    $all_selected = empty($selected_values) || count(array_intersect($option_values, $selected_values)) >= count($option_values);
    $selected_count = $all_selected ? count($option_values) : count(array_intersect($option_values, $selected_values));
    $summary = $all_label;
    if (!$all_selected && $selected_count === 1) {
        foreach ($normalized_options as $option) {
            if (isset($selected_lookup[(string) $option['value']])) {
                $summary = (string) $option['label'];
                break;
            }
        }
    } elseif (!$all_selected && $selected_count > 1) {
        $summary = sprintf(__('%d selected', 'll-tools-text-domain'), $selected_count);
    }

    $menu_id = 'll-dictionary-filter-' . sanitize_html_class($input_name) . '-' . wp_unique_id();
    $summary_id = $menu_id . '-summary';
    ob_start();
    ?>
    <details class="ll-dictionary__filter-menu" data-ll-dictionary-filter-menu>
        <summary id="<?php echo esc_attr($summary_id); ?>" class="ll-dictionary__filter-summary">
            <span class="ll-dictionary__filter-heading"><?php echo esc_html($label); ?></span>
            <span
                class="ll-dictionary__filter-current"
                data-ll-dictionary-filter-summary
                data-summary-all="<?php echo esc_attr($all_label); ?>"
                data-summary-selected="<?php echo esc_attr__('%d selected', 'll-tools-text-domain'); ?>"
            ><?php echo esc_html($summary); ?></span>
        </summary>
        <div class="ll-dictionary__filter-popover" role="group" aria-labelledby="<?php echo esc_attr($summary_id); ?>">
            <?php foreach ($normalized_options as $option) : ?>
                <?php
                $value = (string) $option['value'];
                $checked = $all_selected || isset($selected_lookup[$value]);
                $option_id = $menu_id . '-' . sanitize_html_class($value) . '-' . wp_unique_id();
                ?>
                <label class="ll-dictionary__filter-option" for="<?php echo esc_attr($option_id); ?>">
                    <input
                        type="checkbox"
                        id="<?php echo esc_attr($option_id); ?>"
                        class="ll-dictionary__filter-checkbox"
                        name="<?php echo esc_attr($input_name); ?>[]"
                        value="<?php echo esc_attr($value); ?>"
                        <?php checked($checked); ?>
                    >
                    <span class="ll-dictionary__filter-option-text">
                        <span class="ll-dictionary__filter-option-label"><?php echo esc_html((string) $option['label']); ?></span>
                        <?php if ((string) $option['description'] !== '') : ?>
                            <span class="ll-dictionary__filter-option-note"><?php echo esc_html((string) $option['description']); ?></span>
                        <?php endif; ?>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
    </details>
    <?php

    return (string) ob_get_clean();
}

function ll_tools_dictionary_build_toolbar_panel_context(int $wordset_id, array $source_ids = [], string $dialect = ''): array {
    if (function_exists('ll_tools_dictionary_browser_clear_query_error')) {
        ll_tools_dictionary_browser_clear_query_error();
    }
    $letters = function_exists('ll_tools_dictionary_get_available_letters')
        ? ll_tools_dictionary_get_available_letters($wordset_id)
        : [];
    $source_options = function_exists('ll_tools_dictionary_get_source_filter_options')
        ? ll_tools_dictionary_get_source_filter_options($wordset_id)
        : [];
    $dialect_options = function_exists('ll_tools_dictionary_get_dialect_filter_options')
        ? ll_tools_dictionary_get_dialect_filter_options($wordset_id)
        : [];

    foreach ($source_ids as $source_id) {
        if ($source_id === '') {
            continue;
        }

        $has_selected_source = false;
        foreach ($source_options as $option) {
            $option_id = function_exists('ll_tools_dictionary_normalize_source_id')
                ? ll_tools_dictionary_normalize_source_id((string) ($option['id'] ?? ''))
                : sanitize_title((string) ($option['id'] ?? ''));
            if ($option_id === $source_id) {
                $has_selected_source = true;
                break;
            }
        }
        if (!$has_selected_source) {
            $source_options[] = [
                'id' => $source_id,
                'label' => $source_id,
            ];
        }
    }

    if ($dialect !== '' && !in_array($dialect, $dialect_options, true)) {
        $dialect_options[] = $dialect;
        usort($dialect_options, static function (string $left, string $right): int {
            return function_exists('ll_tools_locale_compare_strings')
                ? ll_tools_locale_compare_strings($left, $right)
                : strnatcasecmp($left, $right);
        });
    }

    $source_error = function_exists('ll_tools_dictionary_browser_get_query_error')
        ? ll_tools_dictionary_browser_get_query_error()
        : null;

    return [
        'letters' => $letters,
        'source_options' => $source_options,
        'dialect_options' => $dialect_options,
        'retryable' => $source_error instanceof WP_Error,
        'error_code' => $source_error instanceof WP_Error ? (string) $source_error->get_error_code() : '',
        'message' => $source_error instanceof WP_Error ? (string) $source_error->get_error_message() : '',
    ];
}

function ll_tools_dictionary_render_toolbar_panel(
    string $base_url,
    int $wordset_id,
    array $search_scopes = ['headword', 'tr', 'en', 'de'],
    string $letter = '',
    string $pos_slug = '',
    array $source_ids = [],
    string $dialect = '',
    bool $include_letters = true
): string {
    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes($search_scopes);
    $source_ids = ll_tools_dictionary_shortcode_resolve_source_ids_from_request(['ll_dictionary_source' => $source_ids]);
    $context = ll_tools_dictionary_build_toolbar_panel_context($wordset_id, $source_ids, $dialect);
    // Check against the real alphabet already loaded for this wordset. The
    // selected letter alone is user input, even when normalized to one glyph.
    if (!empty($GLOBALS['ll_tools_dictionary_static_cache_request']['active'])
        && (!empty($context['retryable']) || ($letter !== '' && !in_array($letter, $context['letters'], true)))) {
        $GLOBALS['ll_tools_dictionary_static_cache_request']['publishable'] = false;
    }
    if (!empty($context['retryable'])) {
        return '<div class="ll-dictionary__toolbar-panel ll-dictionary__toolbar-panel--retryable" role="status" data-ll-dictionary-toolbar-panel>'
            . esc_html((string) ($context['message'] ?? __('Dictionary data is temporarily unavailable. Please try again in a moment.', 'll-tools-text-domain')))
            . '</div>';
    }
    $letters = (isset($context['letters']) && is_array($context['letters'])) ? $context['letters'] : [];
    $source_options = (isset($context['source_options']) && is_array($context['source_options'])) ? $context['source_options'] : [];
    $search_scope_options = ll_tools_dictionary_get_search_scope_options();
    $selected_scope_values = ll_tools_dictionary_shortcode_uses_default_search_scopes($search_scopes) ? [] : $search_scopes;
    $pos_slugs = ll_tools_dictionary_shortcode_split_compact_filter_values($pos_slug);
    $source_options = array_values(array_filter(array_map(static function ($option): array {
        $option_id = function_exists('ll_tools_dictionary_normalize_source_id')
            ? ll_tools_dictionary_normalize_source_id((string) ($option['id'] ?? ''))
            : sanitize_title((string) ($option['id'] ?? ''));
        $label = ll_tools_dictionary_shortcode_public_source_label($option_id, trim((string) ($option['label'] ?? $option_id)));

        return [
            'id' => $option_id,
            'label' => $label,
            'description' => ll_tools_dictionary_shortcode_get_source_filter_description($option_id, $label),
        ];
    }, $source_options), static function (array $option): bool {
        return (string) ($option['id'] ?? '') !== '';
    }));

    ob_start();
    ?>
    <div class="ll-dictionary__toolbar-panel" data-ll-dictionary-toolbar-panel>
        <?php if (!empty($search_scope_options) || !empty($source_options)) : ?>
            <div class="ll-dictionary__filter-group-label"><?php esc_html_e('Search settings', 'll-tools-text-domain'); ?></div>
            <div class="ll-dictionary__filters" aria-label="<?php echo esc_attr__('Search settings', 'll-tools-text-domain'); ?>">
                <?php
                echo ll_tools_dictionary_render_filter_dropdown(
                    __('Search in languages', 'll-tools-text-domain'),
                    __('All languages', 'll-tools-text-domain'),
                    'll_dictionary_scope',
                    $search_scope_options,
                    $selected_scope_values
                ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo ll_tools_dictionary_render_filter_dropdown(
                    __('Source dictionaries', 'll-tools-text-domain'),
                    __('All sources', 'll-tools-text-domain'),
                    'll_dictionary_source',
                    $source_options,
                    $source_ids,
                    'id'
                ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
            </div>
        <?php endif; ?>
        <?php if ($include_letters && !empty($letters)) : ?>
            <nav class="ll-dictionary__letters" aria-label="<?php echo esc_attr__('Browse dictionary by letter', 'll-tools-text-domain'); ?>">
                <?php foreach ($letters as $browse_letter) : ?>
                    <?php
                    $browse_url = ll_tools_dictionary_build_url($base_url, [
                        'll_dictionary_scope' => $search_scopes,
                        'll_dictionary_letter' => (string) $browse_letter,
                        'll_dictionary_pos' => $pos_slug,
                        'll_dictionary_source' => $source_ids,
                        'll_dictionary_dialect' => $dialect,
                    ]);
                    ?>
                    <a class="ll-dictionary__letter<?php echo $browse_letter === $letter ? ' is-active' : ''; ?>" href="<?php echo esc_url($browse_url); ?>">
                        <?php echo esc_html((string) $browse_letter); ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </div>
    <?php

    return (string) ob_get_clean();
}

/**
 * Handle admin-only inline dictionary entry edits from the public dictionary UI.
 */
function ll_tools_dictionary_handle_entry_update(): void {
    ll_tools_dictionary_reject_invalid_public_filters_ajax($_POST);

    $entry_id = isset($_POST['entry_id']) ? (int) wp_unslash((string) $_POST['entry_id']) : 0;
    $nonce = isset($_POST['nonce']) ? (string) wp_unslash((string) $_POST['nonce']) : '';
    $update_type = isset($_POST['update_type']) ? sanitize_key(wp_unslash((string) $_POST['update_type'])) : 'title';
    $wordset_id = isset($_POST['wordset_id']) ? max(0, (int) wp_unslash((string) $_POST['wordset_id'])) : 0;
    $gloss_lang = isset($_POST['gloss_lang']) ? sanitize_text_field(wp_unslash((string) $_POST['gloss_lang'])) : '';
    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes_from_request($_POST);
    $preferred_languages = ll_tools_dictionary_shortcode_resolve_display_languages($search_scopes, $wordset_id, $gloss_lang);
    $submitted_title = isset($_POST['title']) ? (string) wp_unslash((string) $_POST['title']) : '';
    $submitted_value = isset($_POST['value']) ? (string) wp_unslash((string) $_POST['value']) : '';
    $sense_index = isset($_POST['sense_index']) ? max(0, (int) wp_unslash((string) $_POST['sense_index'])) : -1;
    $language = isset($_POST['language']) ? sanitize_text_field(wp_unslash((string) $_POST['language'])) : '';
    $raw_needs_review = isset($_POST['needs_review']) ? strtolower(trim((string) wp_unslash((string) $_POST['needs_review']))) : '';
    $needs_review = in_array($raw_needs_review, ['1', 'true', 'yes', 'on', 'needs_review'], true);

    if ($entry_id <= 0) {
        wp_send_json_error([
            'message' => __('Missing dictionary entry.', 'll-tools-text-domain'),
        ], 400);
    }

    if ($nonce === '' || !wp_verify_nonce($nonce, 'll_dictionary_entry_inline_edit_' . $entry_id)) {
        wp_send_json_error([
            'message' => __('Invalid request.', 'll-tools-text-domain'),
        ], 403);
    }

    if (!ll_tools_dictionary_user_can_inline_edit_entry($entry_id)) {
        wp_send_json_error([
            'message' => __('You do not have permission to edit this dictionary entry.', 'll-tools-text-domain'),
        ], 403);
    }

    $entry = get_post($entry_id);
    if (!$entry instanceof WP_Post || $entry->post_type !== 'll_dictionary_entry') {
        wp_send_json_error([
            'message' => __('Dictionary entry not found.', 'll-tools-text-domain'),
        ], 404);
    }

    if ($update_type === 'title') {
        $title = sanitize_text_field($submitted_title);
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));
        if ($title === '') {
            wp_send_json_error([
                'message' => __('Enter a dictionary entry title.', 'll-tools-text-domain'),
            ], 400);
        }

        $current_title = trim((string) get_the_title($entry_id));
        if ($title !== $current_title) {
            $updated = wp_update_post([
                'ID' => $entry_id,
                'post_title' => $title,
                'post_name' => (string) $entry->post_name,
            ], true);

            if (is_wp_error($updated)) {
                wp_send_json_error([
                    'message' => __('Unable to save this dictionary entry right now.', 'll-tools-text-domain'),
                ], 500);
            }
        }

        clean_post_cache($entry_id);

        wp_send_json_success(array_merge(
            [
                'message' => __('Dictionary entry updated.', 'll-tools-text-domain'),
            ],
            ll_tools_dictionary_build_inline_entry_response($entry_id, $preferred_languages)
        ));
    }

    if ($update_type === 'review') {
        if (function_exists('ll_tools_dictionary_entry_set_review_flag')) {
            ll_tools_dictionary_entry_set_review_flag($entry_id, $needs_review);
        } else {
            $review_value = $needs_review ? 'needs_review' : '';
            if ($review_value !== '') {
                update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_REVIEW_META_KEY, $review_value);
            } else {
                delete_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_REVIEW_META_KEY);
            }
            if (function_exists('ll_tools_bump_dictionary_browser_cache_version')) {
                ll_tools_bump_dictionary_browser_cache_version();
            }
        }

        clean_post_cache($entry_id);

        wp_send_json_success(array_merge(
            [
                'message' => __('Dictionary entry updated.', 'll-tools-text-domain'),
            ],
            ll_tools_dictionary_build_inline_entry_response($entry_id, $preferred_languages)
        ));
    }

    if ($update_type === 'sense') {
        $value = trim(sanitize_textarea_field($submitted_value));
        if ($value === '') {
            wp_send_json_error([
                'message' => __('Enter a definition.', 'll-tools-text-domain'),
            ], 400);
        }

        $senses = function_exists('ll_tools_get_dictionary_entry_senses')
            ? ll_tools_get_dictionary_entry_senses($entry_id)
            : [];
        if (!isset($senses[$sense_index]) || !is_array($senses[$sense_index])) {
            wp_send_json_error([
                'message' => __('Dictionary definition not found.', 'll-tools-text-domain'),
            ], 404);
        }

        $sense = $senses[$sense_index];
        $language = function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key($language)
            : strtolower(trim($language));
        if ($language === '') {
            $language = ll_tools_dictionary_get_editable_sense_language($sense, $preferred_languages);
        }
        if ($language === '') {
            $language = function_exists('ll_tools_dictionary_normalize_language_key')
                ? ll_tools_dictionary_normalize_language_key((string) ($sense['def_lang'] ?? ''))
                : strtolower(trim((string) ($sense['def_lang'] ?? '')));
        }

        if ($language !== '') {
            $translations = function_exists('ll_tools_dictionary_get_sense_translations')
                ? ll_tools_dictionary_get_sense_translations($sense)
                : [];
            $previous_translation = trim((string) ($translations[$language] ?? ''));
            $translations[$language] = $value;
            $sense['translations'] = $translations;

            $definition_language = function_exists('ll_tools_dictionary_normalize_language_key')
                ? ll_tools_dictionary_normalize_language_key((string) ($sense['def_lang'] ?? ''))
                : strtolower(trim((string) ($sense['def_lang'] ?? '')));
            $current_definition = trim((string) ($sense['definition'] ?? ''));
            if (
                $definition_language === $language
                || ($definition_language === '' && ($current_definition === '' || $current_definition === $previous_translation))
            ) {
                $sense['definition'] = $value;
                if ($definition_language === '') {
                    $sense['def_lang'] = $language;
                }
            }
        } else {
            $sense['definition'] = $value;
        }

        $senses[$sense_index] = $sense;
        $persisted = ll_tools_dictionary_persist_entry_senses($entry_id, $senses, $preferred_languages);
        if (is_wp_error($persisted)) {
            wp_send_json_error([
                'message' => __('Unable to save this dictionary entry right now.', 'll-tools-text-domain'),
            ], 500);
        }

        wp_send_json_success(array_merge(
            [
                'message' => __('Dictionary entry updated.', 'll-tools-text-domain'),
                'value' => $value,
                'sense_index' => $sense_index,
                'language' => $language,
            ],
            ll_tools_dictionary_build_inline_entry_response($entry_id, $preferred_languages)
        ));
    }

    wp_send_json_error([
        'message' => __('Invalid dictionary update request.', 'll-tools-text-domain'),
    ], 400);
}
add_action('wp_ajax_ll_tools_dictionary_update_entry', 'll_tools_dictionary_handle_entry_update');

function ll_tools_dictionary_handle_toolbar_bootstrap(): void {
    check_ajax_referer('ll_tools_dictionary_live_search', 'nonce');
    ll_tools_dictionary_reject_invalid_public_filters_ajax($_POST);
    if (function_exists('ll_tools_dictionary_browser_clear_query_error')) {
        ll_tools_dictionary_browser_clear_query_error();
    }
    ll_tools_dictionary_browser_cache_generation();

    $wordset_id = isset($_POST['wordset_id']) ? max(0, (int) wp_unslash((string) $_POST['wordset_id'])) : 0;
    if (!ll_tools_dictionary_current_user_can_view_wordset_id($wordset_id)) {
        ll_tools_dictionary_send_wordset_forbidden_ajax();
    }

    $base_url = ll_tools_dictionary_resolve_live_base_url(isset($_POST['base_url']) ? (string) wp_unslash((string) $_POST['base_url']) : '');
    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes_from_request($_POST);
    $letter = isset($_POST['ll_dictionary_letter']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_letter']))) : '';
    $pos_slug = ll_tools_dictionary_shortcode_build_pos_query_value(
        ll_tools_dictionary_shortcode_resolve_pos_slugs_from_request($_POST, $wordset_id)
    );
    ll_tools_dictionary_abort_on_source_incomplete_ajax();
    $source_ids = ll_tools_dictionary_shortcode_resolve_source_ids_from_request($_POST);
    $dialect = isset($_POST['ll_dictionary_dialect']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_dialect']))) : '';
    $title_language = function_exists('ll_tools_dictionary_get_effective_title_language_code')
        ? ll_tools_dictionary_get_effective_title_language_code($wordset_id)
        : '';
    ll_tools_dictionary_abort_on_source_incomplete_ajax();

    $cache_args = [
        'wordset_id' => $wordset_id,
        'base_url' => $base_url,
        'search_scopes' => $search_scopes,
        'letter' => $letter,
        'pos_slug' => $pos_slug,
        'source_ids' => $source_ids,
        'dialect' => $dialect,
        'title_language' => $title_language,
        'browse_letter_schema' => 8,
    ];
    $cached = ll_tools_dictionary_ajax_cache_get('toolbar_bootstrap', $cache_args);
    if (is_array($cached)) {
        ll_tools_dictionary_send_ajax_cache_header('HIT');
        wp_send_json_success($cached);
    }
    $rate_limit_status = ll_tools_dictionary_live_search_rate_limit_status();
    if (empty($rate_limit_status['allowed'])) {
        ll_tools_dictionary_send_ajax_cache_header('RATE_LIMITED');
        ll_tools_dictionary_send_rate_limited_ajax($rate_limit_status);
    }

    $lock_key = ll_tools_dictionary_ajax_cache_build_lock_key('toolbar_bootstrap', $cache_args);
    $lock_acquired = ll_tools_dictionary_ajax_cache_acquire_build_lock($lock_key);
    if (!$lock_acquired) {
        $cached = ll_tools_dictionary_ajax_cache_get('toolbar_bootstrap', $cache_args);
        if (is_array($cached)) {
            ll_tools_dictionary_send_ajax_cache_header('HIT');
            wp_send_json_success($cached);
        }

        ll_tools_dictionary_send_ajax_cache_header('WARMING');
        wp_send_json_error([
            'code' => 'cache_warming',
            'retry_after' => min(5, ll_tools_dictionary_ajax_cache_build_lock_ttl()),
        ], 202);
    }
    $cached = ll_tools_dictionary_ajax_cache_get('toolbar_bootstrap', $cache_args);
    if (is_array($cached)) {
        ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
        $lock_acquired = false;
        ll_tools_dictionary_send_ajax_cache_header('WAIT_HIT');
        wp_send_json_success($cached);
    }

    $source_error = null;
    try {
        $payload = [
            'html' => ll_tools_dictionary_render_toolbar_panel($base_url, $wordset_id, $search_scopes, $letter, $pos_slug, $source_ids, $dialect),
        ];
        $source_error = function_exists('ll_tools_dictionary_browser_get_query_error')
            ? ll_tools_dictionary_browser_get_query_error()
            : null;
        if (!($source_error instanceof WP_Error)) {
            ll_tools_dictionary_ajax_cache_set('toolbar_bootstrap', $cache_args, $payload);
        }
    } finally {
        if ($lock_acquired) {
            ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
        }
    }

    if ($source_error instanceof WP_Error) {
        ll_tools_dictionary_send_ajax_cache_header('SOURCE_INCOMPLETE');
        ll_tools_dictionary_send_source_incomplete_ajax($source_error);
    }

    ll_tools_dictionary_send_ajax_cache_header('MISS');
    wp_send_json_success($payload);
}
add_action('wp_ajax_ll_tools_dictionary_toolbar_bootstrap', 'll_tools_dictionary_handle_toolbar_bootstrap');
add_action('wp_ajax_nopriv_ll_tools_dictionary_toolbar_bootstrap', 'll_tools_dictionary_handle_toolbar_bootstrap');

/**
 * Handle enhanced in-place entry detail requests for the dictionary shortcode.
 */
function ll_tools_dictionary_handle_entry_detail(): void {
    check_ajax_referer('ll_tools_dictionary_live_search', 'nonce');
    ll_tools_dictionary_reject_invalid_public_filters_ajax($_POST);
    if (function_exists('ll_tools_dictionary_browser_clear_query_error')) {
        ll_tools_dictionary_browser_clear_query_error();
    }
    ll_tools_dictionary_browser_cache_generation();

    $wordset_id = isset($_POST['wordset_id']) ? max(0, (int) wp_unslash((string) $_POST['wordset_id'])) : 0;
    if (!ll_tools_dictionary_current_user_can_view_wordset_id($wordset_id)) {
        ll_tools_dictionary_send_wordset_forbidden_ajax();
    }

    $raw_entry_id = $_POST['entry_id'] ?? ($_POST['ll_dictionary_entry'] ?? '');
    $entry_id = ll_tools_dictionary_resolve_entry_id($raw_entry_id, $wordset_id);
    ll_tools_dictionary_abort_on_source_incomplete_ajax();
    if ($entry_id <= 0) {
        wp_send_json_error([
            'message' => __('That dictionary entry could not be found.', 'll-tools-text-domain'),
        ], 404);
    }

    $gloss_lang = isset($_POST['gloss_lang']) ? sanitize_text_field(wp_unslash((string) $_POST['gloss_lang'])) : '';
    $search = isset($_POST['ll_dictionary_q']) ? ll_tools_dictionary_normalize_public_search(wp_unslash((string) $_POST['ll_dictionary_q'])) : '';
    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes_from_request($_POST);
    $letter = isset($_POST['ll_dictionary_letter']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_letter']))) : '';
    if ($search !== '') {
        $letter = '';
    }
    $page = isset($_POST['ll_dictionary_page']) ? max(1, (int) wp_unslash((string) $_POST['ll_dictionary_page'])) : 1;
    $pos_slug = ll_tools_dictionary_shortcode_build_pos_query_value(
        ll_tools_dictionary_shortcode_resolve_pos_slugs_from_request($_POST, $wordset_id)
    );
    ll_tools_dictionary_abort_on_source_incomplete_ajax();
    $source_ids = ll_tools_dictionary_shortcode_resolve_source_ids_from_request($_POST);
    $source_query = ll_tools_dictionary_shortcode_build_source_query_value($source_ids);
    $dialect = isset($_POST['ll_dictionary_dialect']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_dialect']))) : '';
    $base_url = ll_tools_dictionary_resolve_live_base_url(isset($_POST['base_url']) ? (string) wp_unslash((string) $_POST['base_url']) : '');
    $preferred_languages = ll_tools_dictionary_shortcode_resolve_display_languages($search_scopes, $wordset_id, $gloss_lang);
    $title_language = function_exists('ll_tools_dictionary_get_effective_title_language_code')
        ? ll_tools_dictionary_get_effective_title_language_code($wordset_id)
        : '';
    ll_tools_dictionary_abort_on_source_incomplete_ajax();

    $detail_url = ll_tools_dictionary_build_detail_url(
        $base_url,
        $entry_id,
        $search,
        $search_scopes,
        $letter,
        $pos_slug,
        $page,
        $source_query,
        $dialect
    );
    $back_url = ll_tools_dictionary_build_url($base_url, [
        'll_dictionary_q' => $search,
        'll_dictionary_scope' => $search_scopes,
        'll_dictionary_letter' => $letter,
        'll_dictionary_pos' => $pos_slug,
        'll_dictionary_source' => $source_ids,
        'll_dictionary_dialect' => $dialect,
        'll_dictionary_page' => (string) $page,
    ]);

    $cache_args = [
        'entry_id' => $entry_id,
        'wordset_id' => $wordset_id,
        'gloss_lang' => $gloss_lang,
        'base_url' => $base_url,
        'search' => $search,
        'search_scopes' => $search_scopes,
        'letter' => $letter,
        'page' => $page,
        'pos_slug' => $pos_slug,
        'source_ids' => $source_ids,
        'dialect' => $dialect,
        'preferred_languages' => $preferred_languages,
        'title_language' => $title_language,
        'linked_word_preview_limit' => ll_tools_dictionary_detail_linked_words_preview_limit(),
        'detail_view_schema' => 3,
    ];
    $cached = ll_tools_dictionary_ajax_cache_get('entry_detail', $cache_args);
    if (is_array($cached)) {
        ll_tools_dictionary_send_ajax_cache_header('HIT');
        wp_send_json_success($cached);
    }
    $rate_limit_status = ll_tools_dictionary_live_search_rate_limit_status();
    if (empty($rate_limit_status['allowed'])) {
        ll_tools_dictionary_send_ajax_cache_header('RATE_LIMITED');
        ll_tools_dictionary_send_rate_limited_ajax($rate_limit_status);
    }

    $lock_key = ll_tools_dictionary_ajax_cache_build_lock_key('entry_detail', $cache_args);
    $lock_acquired = ll_tools_dictionary_ajax_cache_acquire_build_lock($lock_key);
    if (!$lock_acquired) {
        $cached = ll_tools_dictionary_ajax_cache_get('entry_detail', $cache_args);
        if (is_array($cached)) {
            ll_tools_dictionary_send_ajax_cache_header('HIT');
            wp_send_json_success($cached);
        }

        ll_tools_dictionary_send_ajax_cache_header('WARMING');
        wp_send_json_error([
            'code' => 'cache_warming',
            'retry_after' => min(5, ll_tools_dictionary_ajax_cache_build_lock_ttl()),
        ], 202);
    }
    $cached = ll_tools_dictionary_ajax_cache_get('entry_detail', $cache_args);
    if (is_array($cached)) {
        ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
        $lock_acquired = false;
        ll_tools_dictionary_send_ajax_cache_header('WAIT_HIT');
        wp_send_json_success($cached);
    }

    $previous_get = $_GET;
    $_GET = [
        'll_dictionary_q' => $search,
        'll_dictionary_scope' => ll_tools_dictionary_shortcode_build_scope_query_value($search_scopes),
        'll_dictionary_letter' => $letter,
        'll_dictionary_pos' => $pos_slug,
        'll_dictionary_source' => $source_query,
        'll_dictionary_dialect' => $dialect,
        'll_dictionary_page' => (string) $page,
    ];
    $payload = [];
    $source_error = null;
    try {
        try {
            if (function_exists('ll_tools_dictionary_browser_prepare_source_read')) {
                ll_tools_dictionary_browser_prepare_source_read();
            }
            $html = ll_tools_dictionary_render_detail_view($entry_id, $base_url, $preferred_languages, $source_ids);
        } finally {
            $_GET = $previous_get;
        }

        $source_error = function_exists('ll_tools_dictionary_browser_capture_query_error')
            ? ll_tools_dictionary_browser_capture_query_error('entry_detail_render')
            : null;
        if (!($source_error instanceof WP_Error)) {
            $payload = [
                'html' => $html,
                'url' => $detail_url,
                'back_url' => $back_url,
                'entry_id' => $entry_id,
            ];
            ll_tools_dictionary_ajax_cache_set('entry_detail', $cache_args, $payload);
        }
    } finally {
        if ($lock_acquired) {
            ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
        }
    }

    if ($source_error instanceof WP_Error) {
        ll_tools_dictionary_send_ajax_cache_header('SOURCE_INCOMPLETE');
        ll_tools_dictionary_send_source_incomplete_ajax($source_error);
    }

    ll_tools_dictionary_send_ajax_cache_header('MISS');
    wp_send_json_success($payload);
}
add_action('wp_ajax_ll_tools_dictionary_entry_detail', 'll_tools_dictionary_handle_entry_detail');
add_action('wp_ajax_nopriv_ll_tools_dictionary_entry_detail', 'll_tools_dictionary_handle_entry_detail');

/**
 * Handle public live-search requests for the dictionary shortcode.
 */
function ll_tools_dictionary_handle_live_search(): void {
    check_ajax_referer('ll_tools_dictionary_live_search', 'nonce');
    ll_tools_dictionary_reject_invalid_public_filters_ajax($_POST);
    if (function_exists('ll_tools_dictionary_browser_clear_query_error')) {
        ll_tools_dictionary_browser_clear_query_error();
    }
    ll_tools_dictionary_browser_cache_generation();

    $wordset_id = isset($_POST['wordset_id']) ? max(0, (int) wp_unslash((string) $_POST['wordset_id'])) : 0;
    if (!ll_tools_dictionary_current_user_can_view_wordset_id($wordset_id)) {
        ll_tools_dictionary_send_wordset_forbidden_ajax();
    }

    $per_page_cap = is_user_logged_in()
        ? 100
        : max(1, min(100, (int) apply_filters('ll_tools_dictionary_anonymous_live_search_per_page_cap', 40)));
    $per_page = isset($_POST['per_page']) ? max(1, min($per_page_cap, (int) wp_unslash((string) $_POST['per_page']))) : 20;
    $sense_limit = isset($_POST['sense_limit']) ? max(1, min(8, (int) wp_unslash((string) $_POST['sense_limit']))) : 3;
    $linked_word_limit = isset($_POST['linked_word_limit']) ? max(0, min(8, (int) wp_unslash((string) $_POST['linked_word_limit']))) : 4;
    $gloss_lang = isset($_POST['gloss_lang']) ? sanitize_text_field(wp_unslash((string) $_POST['gloss_lang'])) : '';
    $search = isset($_POST['ll_dictionary_q']) ? ll_tools_dictionary_normalize_public_search(wp_unslash((string) $_POST['ll_dictionary_q'])) : '';
    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes_from_request($_POST);
    $letter = isset($_POST['ll_dictionary_letter']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_letter']))) : '';
    $page = isset($_POST['ll_dictionary_page']) ? max(1, (int) wp_unslash((string) $_POST['ll_dictionary_page'])) : 1;
    $query_limits = [];
    if (!current_user_can('manage_options')) {
        $page = min($page, ll_tools_dictionary_anonymous_live_search_page_cap());
        $result_depth_cap = ll_tools_dictionary_anonymous_live_search_result_depth_cap();
        if ($result_depth_cap > 0) {
            $per_page = min($per_page, $result_depth_cap);
            $page = ll_tools_dictionary_clamp_page_to_result_depth($page, $per_page, $result_depth_cap);
            $query_limits['result_depth_limit'] = $result_depth_cap;
        }

        $candidate_scan_cap = ll_tools_dictionary_anonymous_live_search_candidate_scan_cap();
        if ($candidate_scan_cap > 0) {
            $query_limits['candidate_scan_limit'] = $candidate_scan_cap;
        }
    }
    $pos_slug = ll_tools_dictionary_shortcode_build_pos_query_value(
        ll_tools_dictionary_shortcode_resolve_pos_slugs_from_request($_POST, $wordset_id)
    );
    ll_tools_dictionary_abort_on_source_incomplete_ajax();
    $source_ids = ll_tools_dictionary_shortcode_resolve_source_ids_from_request($_POST);
    $dialect = isset($_POST['ll_dictionary_dialect']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['ll_dictionary_dialect']))) : '';
    $base_url = ll_tools_dictionary_resolve_live_base_url(isset($_POST['base_url']) ? (string) wp_unslash((string) $_POST['base_url']) : '');
    $preferred_languages = ll_tools_dictionary_shortcode_resolve_display_languages($search_scopes, $wordset_id, $gloss_lang);
    $title_language = function_exists('ll_tools_dictionary_get_effective_title_language_code')
        ? ll_tools_dictionary_get_effective_title_language_code($wordset_id)
        : '';
    ll_tools_dictionary_abort_on_source_incomplete_ajax();

    if ($search !== '') {
        $letter = '';
    }

    $has_non_search_filter = ($letter !== '' || $pos_slug !== '' || !empty($source_ids) || $dialect !== '');
    if (
        $search !== ''
        && ll_tools_dictionary_live_search_length($search) < ll_tools_dictionary_live_search_min_chars()
        && !$has_non_search_filter
    ) {
        $search = '';
    }

    // Clearing a search has no query work to share or cache across visitors.
    if ($search === '' && !$has_non_search_filter) {
        ll_tools_dictionary_send_ajax_cache_header('BYPASS');
        wp_send_json_success([
            'html' => '',
            'has_active_query' => false,
            'is_limited' => false,
            'url' => $base_url,
        ]);
    }

    $cache_args = [
        'wordset_id' => $wordset_id,
        'per_page' => $per_page,
        'sense_limit' => $sense_limit,
        'linked_word_limit' => $linked_word_limit,
        'gloss_lang' => $gloss_lang,
        'base_url' => $base_url,
        'search' => $search,
        'search_scopes' => $search_scopes,
        'letter' => $letter,
        'page' => $page,
        'pos_slug' => $pos_slug,
        'source_ids' => $source_ids,
        'dialect' => $dialect,
        'preferred_languages' => $preferred_languages,
        'title_language' => $title_language,
        'browse_letter_schema' => 8,
        'has_active_query' => true,
        'query_limits' => $query_limits,
    ];
    $cached = ll_tools_dictionary_ajax_cache_get('live_search', $cache_args);
    if (is_array($cached)) {
        ll_tools_dictionary_send_ajax_cache_header('HIT');
        wp_send_json_success($cached);
    }

    $client_lease = [];
    $lock_key = ll_tools_dictionary_ajax_cache_build_lock_key('live_search', $cache_args);
    $lock_acquired = ll_tools_dictionary_ajax_cache_acquire_build_lock($lock_key);
    if (!$lock_acquired) {
        $cached = ll_tools_dictionary_ajax_cache_wait_for_payload(
            'live_search',
            $cache_args,
            ll_tools_dictionary_live_search_build_wait_ms()
        );
        if (is_array($cached)) {
            ll_tools_dictionary_send_ajax_cache_header('WAIT_HIT');
            wp_send_json_success($cached);
        }

        ll_tools_dictionary_send_cache_warming_ajax(1);
    }
    $cached = ll_tools_dictionary_ajax_cache_get('live_search', $cache_args);
    if (is_array($cached)) {
        ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
        $lock_acquired = false;
        ll_tools_dictionary_send_ajax_cache_header('WAIT_HIT');
        wp_send_json_success($cached);
    }

    $rate_limit_status = ll_tools_dictionary_live_search_rate_limit_status();
    if (empty($rate_limit_status['allowed'])) {
        ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
        $lock_acquired = false;
        ll_tools_dictionary_send_ajax_cache_header('RATE_LIMITED');
        ll_tools_dictionary_send_rate_limited_ajax($rate_limit_status);
    }

    if (!is_user_logged_in()) {
        $client_lease = ll_tools_dictionary_live_search_acquire_client_inflight();
        if (empty($client_lease['acquired'])) {
            ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
            $lock_acquired = false;
            ll_tools_dictionary_send_cache_warming_ajax(
                (int) ($client_lease['retry_after'] ?? 1)
            );
        }
    }

    $source_error = null;
    try {
        $query = ll_tools_dictionary_run_browse_query(
            $wordset_id,
            $search,
            $search_scopes,
            $letter,
            $page,
            $pos_slug,
            $source_ids,
            $dialect,
            $per_page,
            $sense_limit,
            $linked_word_limit,
            $preferred_languages,
            $query_limits
        );

        if (!empty($query['retryable'])) {
            $source_error = function_exists('ll_tools_dictionary_browser_get_query_error')
                ? ll_tools_dictionary_browser_get_query_error()
                : null;
            if (!($source_error instanceof WP_Error)) {
                $source_error = new WP_Error(
                    (string) ($query['error_code'] ?? 'dictionary_source_incomplete'),
                    (string) ($query['message'] ?? __('Dictionary data is temporarily unavailable. Please try again in a moment.', 'll-tools-text-domain'))
                );
            }
            $payload = [];
        } else {
            $payload = [
                'html' => ll_tools_dictionary_render_browse_results($query, $base_url, $search, $search_scopes, $letter, $pos_slug, $source_ids, $dialect),
                'has_active_query' => true,
                'is_limited' => ll_tools_dictionary_browse_results_limited($query),
                'url' => ll_tools_dictionary_build_url($base_url, [
                    'll_dictionary_q' => $search,
                    'll_dictionary_scope' => $search_scopes,
                    'll_dictionary_letter' => $letter,
                    'll_dictionary_pos' => $pos_slug,
                    'll_dictionary_source' => $source_ids,
                    'll_dictionary_dialect' => $dialect,
                    'll_dictionary_page' => (string) max(1, (int) ($query['page'] ?? $page)),
                ]),
            ];
            ll_tools_dictionary_ajax_cache_set('live_search', $cache_args, $payload);
        }
    } finally {
        if (!empty($client_lease['option_name'])) {
            ll_tools_public_ajax_release_client_lease($client_lease);
        }
        if ($lock_acquired) {
            ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
        }
    }

    if ($source_error instanceof WP_Error) {
        ll_tools_dictionary_send_ajax_cache_header('SOURCE_INCOMPLETE');
        ll_tools_dictionary_send_source_incomplete_ajax($source_error);
    }

    ll_tools_dictionary_send_ajax_cache_header('MISS');
    wp_send_json_success($payload);
}
add_action('wp_ajax_ll_tools_dictionary_live_search', 'll_tools_dictionary_handle_live_search');
add_action('wp_ajax_nopriv_ll_tools_dictionary_live_search', 'll_tools_dictionary_handle_live_search');

function ll_tools_dictionary_shortcode($atts = [], $content = null, $tag = ''): string {
    $atts = shortcode_atts([
        'wordset' => '',
        'show_title' => '1',
        'per_page' => '20',
        'sense_limit' => '3',
        'linked_word_limit' => '4',
        'title' => '',
        'gloss_lang' => '',
    ], $atts, $tag ?: 'll_dictionary');

    // Keep later render helpers and static/global request consumers from
    // re-reading an oversized filter after it has been defaulted safely.
    $_GET = ll_tools_dictionary_public_filter_bounded_request($_GET);
    // A template, widget, or preview query can reach the shortcode without
    // passing through the dedicated dictionary page's template_redirect hook.
    if (empty($GLOBALS['ll_tools_dictionary_html_admitted']) && !is_user_logged_in()
        && !is_admin() && !wp_doing_ajax() && !wp_doing_cron() && !(defined('REST_REQUEST') && REST_REQUEST)) {
        $args = ll_tools_dictionary_static_cache_normalize_query_args();
        ll_tools_dictionary_static_cache_admit_html(isset($args['ll_dictionary_q']), 'dynamic-template');
    }
    if (function_exists('ll_tools_dictionary_browser_clear_query_error')) {
        ll_tools_dictionary_browser_clear_query_error();
    }
    ll_tools_dictionary_browser_cache_generation();

    ll_tools_dictionary_enqueue_assets();

    $wordset_id = ll_tools_dictionary_shortcode_resolve_wordset_id((string) $atts['wordset']);
    if (!ll_tools_dictionary_current_user_can_view_wordset_id($wordset_id)) {
        $wordset_id = 0;
    }

    $search = isset($_GET['ll_dictionary_q']) ? ll_tools_dictionary_normalize_public_search(wp_unslash((string) $_GET['ll_dictionary_q'])) : '';
    $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes_from_request($_GET);
    $preferred_languages = ll_tools_dictionary_shortcode_resolve_display_languages($search_scopes, $wordset_id, (string) $atts['gloss_lang']);
    $letter = isset($_GET['ll_dictionary_letter'])
        ? trim(sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_letter'])))
        : (isset($_GET['letter']) ? trim(sanitize_text_field(wp_unslash((string) $_GET['letter']))) : '');
    $page = isset($_GET['ll_dictionary_page']) ? max(1, (int) wp_unslash((string) $_GET['ll_dictionary_page'])) : 1;
    $pos_slug = ll_tools_dictionary_shortcode_build_pos_query_value(
        ll_tools_dictionary_shortcode_resolve_pos_slugs_from_request($_GET, $wordset_id)
    );
    $source_ids = ll_tools_dictionary_shortcode_resolve_source_ids_from_request($_GET);
    $dialect = isset($_GET['ll_dictionary_dialect']) ? trim(sanitize_text_field(wp_unslash((string) $_GET['ll_dictionary_dialect']))) : '';
    $requested_entry_id = ll_tools_dictionary_shortcode_resolve_requested_entry_id($wordset_id);
    $source_error = function_exists('ll_tools_dictionary_browser_get_query_error')
        ? ll_tools_dictionary_browser_get_query_error()
        : null;
    if ($search !== '') {
        $letter = '';
    }
    $has_non_search_filter = ($letter !== '' || $pos_slug !== '' || !empty($source_ids) || $dialect !== '');
    if (
        $search !== ''
        && ll_tools_dictionary_live_search_length($search) < ll_tools_dictionary_live_search_min_chars()
        && !$has_non_search_filter
    ) {
        $search = '';
    }
    $has_active_browse_query = ($search !== '' || $letter !== '' || $pos_slug !== '' || !empty($source_ids) || $dialect !== '' || $source_error instanceof WP_Error);
    $per_page = max(1, (int) $atts['per_page']);
    $sense_limit = max(1, (int) $atts['sense_limit']);
    $linked_word_limit = max(0, (int) $atts['linked_word_limit']);
    $query_limits = [];
    if (!current_user_can('manage_options')) {
        $page = min($page, ll_tools_dictionary_anonymous_live_search_page_cap());
        $result_depth_cap = ll_tools_dictionary_anonymous_live_search_result_depth_cap();
        if ($result_depth_cap > 0) {
            $per_page = min($per_page, $result_depth_cap);
            $page = ll_tools_dictionary_clamp_page_to_result_depth($page, $per_page, $result_depth_cap);
            $query_limits['result_depth_limit'] = $result_depth_cap;
        }

        $candidate_scan_cap = ll_tools_dictionary_anonymous_live_search_candidate_scan_cap();
        if ($candidate_scan_cap > 0) {
            $query_limits['candidate_scan_limit'] = $candidate_scan_cap;
        }
    }

    $query = [
        'items' => [],
        'total' => 0,
        'page' => 1,
        'per_page' => $per_page,
        'total_pages' => 1,
    ];
    if ($source_error instanceof WP_Error) {
        $query['retryable'] = true;
        $query['error_code'] = (string) $source_error->get_error_code();
        $query['message'] = (string) $source_error->get_error_message();
        $query['retry_after'] = 2;
    } elseif ($has_active_browse_query) {
        $query = ll_tools_dictionary_run_browse_query(
            $wordset_id,
            $search,
            $search_scopes,
            $letter,
            $page,
            $pos_slug,
            $source_ids,
            $dialect,
            $per_page,
            $sense_limit,
            $linked_word_limit,
            $preferred_languages,
            $query_limits
        );
    }

    $wordset_name = '';
    if ($wordset_id > 0) {
        $wordset_term = get_term($wordset_id, 'wordset');
        if ($wordset_term && !is_wp_error($wordset_term)) {
            $wordset_name = (string) $wordset_term->name;
        }
    }

    $custom_title = trim((string) $atts['title']);
    $show_title_raw = strtolower(trim((string) $atts['show_title']));
    $show_title = !in_array($show_title_raw, ['0', 'false', 'no', 'off'], true);
    $heading = $custom_title !== ''
        ? $custom_title
        : ($wordset_name !== '' ? $wordset_name : __('Dictionary', 'll-tools-text-domain'));

    $base_url = ll_tools_dictionary_get_current_base_url();
    $has_explicit_scope = array_key_exists('ll_dictionary_scope', $_GET);
    $defer_toolbar_panel = !$has_active_browse_query && !$has_explicit_scope;
    $toolbar_classes = ['ll-dictionary__toolbar', $has_active_browse_query ? 'is-expanded' : 'is-collapsed'];
    if ($has_active_browse_query || $has_explicit_scope) {
        $toolbar_classes[] = 'is-scope-visible';
    }

    ob_start();
    ?>
    <section
        class="ll-dictionary"
        data-ll-dictionary-root
        data-wordset-id="<?php echo esc_attr((string) $wordset_id); ?>"
        data-per-page="<?php echo esc_attr((string) $per_page); ?>"
        data-sense-limit="<?php echo esc_attr((string) $sense_limit); ?>"
        data-linked-word-limit="<?php echo esc_attr((string) $linked_word_limit); ?>"
        data-gloss-lang="<?php echo esc_attr((string) $atts['gloss_lang']); ?>"
        data-base-url="<?php echo esc_attr($base_url); ?>"
        data-ll-dictionary-toolbar-deferred="<?php echo $defer_toolbar_panel ? '1' : '0'; ?>"
        data-ll-dictionary-has-explicit-scope="<?php echo $has_explicit_scope ? '1' : '0'; ?>"
    >
        <?php if ($show_title) : ?>
            <header class="ll-dictionary__header">
                <h2 class="ll-dictionary__heading"><?php echo esc_html($heading); ?></h2>
                <?php if ($wordset_name !== '' && $custom_title !== '' && $custom_title !== $wordset_name) : ?>
                    <p class="ll-dictionary__scope"><?php echo esc_html($wordset_name); ?></p>
                <?php endif; ?>
            </header>
        <?php endif; ?>

        <?php if ($requested_entry_id > 0) : ?>
            <?php echo ll_tools_dictionary_render_detail_view($requested_entry_id, $base_url, $preferred_languages, $source_ids); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <?php else : ?>
            <div class="<?php echo esc_attr(implode(' ', $toolbar_classes)); ?>">
                <form
                    class="ll-dictionary__form"
                    method="get"
                    action="<?php echo esc_url($base_url); ?>"
                    autocomplete="off"
                    data-ll-dictionary-form
                    toolname="searchLlToolsDictionary"
                    tooldescription="<?php echo esc_attr__('Searches the public LL Tools dictionary for matching headwords, definitions, translations, sources, and dialect notes.', 'll-tools-text-domain'); ?>"
                    toolautosubmit
                >
                    <?php echo ll_tools_dictionary_preserve_non_dictionary_query_inputs(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <input type="hidden" name="ll_dictionary_letter" value="<?php echo esc_attr($letter); ?>">
                    <div class="ll-dictionary__search-row">
                        <div class="ll-dictionary__field ll-dictionary__field--search">
                            <label class="screen-reader-text" for="ll-dictionary-search"><?php esc_html_e('Search dictionary', 'll-tools-text-domain'); ?></label>
                            <input
                                type="search"
                                id="ll-dictionary-search"
                                class="ll-dictionary__input"
                                name="ll_dictionary_q"
                                value="<?php echo esc_attr($search); ?>"
                                placeholder="<?php echo esc_attr__('Search dictionary', 'll-tools-text-domain'); ?>"
                                autocomplete="off"
                                autocapitalize="none"
                                autocorrect="off"
                                spellcheck="false"
                                toolparamdescription="<?php echo esc_attr__('Dictionary search query. Use a headword, translated meaning, example text, source name, or dialect term.', 'll-tools-text-domain'); ?>"
                            >
                        </div>
                        <div class="ll-dictionary__actions ll-dictionary__actions--primary">
                            <button class="ll-dictionary__button" type="submit"><?php esc_html_e('Search', 'll-tools-text-domain'); ?></button>
                        </div>
                    </div>
                    <?php if ($defer_toolbar_panel) : ?>
                        <div
                            class="ll-dictionary__toolbar-panel ll-dictionary__toolbar-panel--deferred"
                            data-ll-dictionary-toolbar-panel
                        ></div>
                    <?php else : ?>
                        <?php echo ll_tools_dictionary_render_toolbar_panel($base_url, $wordset_id, $search_scopes, $letter, $pos_slug, $source_ids, $dialect); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
                </form>
            </div>

            <div class="ll-dictionary__browse-results" data-ll-dictionary-results>
                <?php
                if ($has_active_browse_query) {
                    echo ll_tools_dictionary_render_browse_results($query, $base_url, $search, $search_scopes, $letter, $pos_slug, $source_ids, $dialect); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
                ?>
            </div>
        <?php endif; ?>
    </section>
    <?php

    $html = (string) ob_get_clean();
    if (!empty($GLOBALS['ll_tools_dictionary_static_cache_request']['active'])) {
        // A published entry may still be invisible in this shortcode's scope.
        // Never persist a missing detail, clamped page, or partial result.
        $capture = $GLOBALS['ll_tools_dictionary_static_cache_request'];
        $args = $capture['args'];
        $complete = empty($query['retryable']) && !ll_tools_dictionary_browser_get_query_error()
            && !ll_tools_dictionary_browse_results_limited($query);
        if (isset($args['ll_dictionary_entry'])) {
            $complete = $complete && (int) $args['ll_dictionary_entry'] === $requested_entry_id
                && strpos($html, 'data-ll-dictionary-detail>') !== false;
        } elseif (isset($args['ll_dictionary_letter'])) {
            $complete = $complete && !empty($query['items']) && $letter === $args['ll_dictionary_letter']
                && (int) ($args['ll_dictionary_page'] ?? 1) === (int) $query['page'];
        }
        $GLOBALS['ll_tools_dictionary_static_cache_request']['publishable'] = ($capture['publishable'] ?? true) && $complete;
    }
    return $html;
}

add_shortcode('ll_dictionary', 'll_tools_dictionary_shortcode');
add_shortcode('dictionary_search', 'll_tools_dictionary_shortcode');
add_shortcode('dictionary_browser', 'll_tools_dictionary_shortcode');
