<?php
if (!defined('WPINC')) { die; }

if (!defined('LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY', 'll_dictionary_entry_senses');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY', 'll_dictionary_entry_lookup_title');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TRANSLATION_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TRANSLATION_META_KEY', 'll_dictionary_entry_lookup_translation');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY', 'll_dictionary_entry_search_index');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_GENDER_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_GENDER_META_KEY', 'll_dictionary_entry_gender_number');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_TYPE_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_TYPE_META_KEY', 'll_dictionary_entry_type');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_PARENT_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_PARENT_META_KEY', 'll_dictionary_entry_parent');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_REVIEW_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_REVIEW_META_KEY', 'll_dictionary_entry_needs_review');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_PAGE_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_PAGE_META_KEY', 'll_dictionary_entry_page_number');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_ENTRY_LANG_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_ENTRY_LANG_META_KEY', 'll_dictionary_entry_entry_lang');
}
if (!defined('LL_TOOLS_DICTIONARY_ENTRY_DEF_LANG_META_KEY')) {
    define('LL_TOOLS_DICTIONARY_ENTRY_DEF_LANG_META_KEY', 'll_dictionary_entry_def_lang');
}
if (!defined('LL_TOOLS_DICTIONARY_BROWSER_CACHE_VERSION_OPTION')) {
    define('LL_TOOLS_DICTIONARY_BROWSER_CACHE_VERSION_OPTION', 'll_tools_dictionary_browser_cache_version');
}
if (!defined('LL_TOOLS_DICTIONARY_BROWSER_CACHE_GROUP')) {
    define('LL_TOOLS_DICTIONARY_BROWSER_CACHE_GROUP', 'll_tools');
}
if (!defined('LL_TOOLS_DICTIONARY_QUERY_CACHE_PAYLOAD_SCHEMA')) {
    define('LL_TOOLS_DICTIONARY_QUERY_CACHE_PAYLOAD_SCHEMA', 4);
}
if (!defined('LL_TOOLS_DICTIONARY_SENSE_POS_META_VERSION_OPTION')) {
    define('LL_TOOLS_DICTIONARY_SENSE_POS_META_VERSION_OPTION', 'll_tools_dictionary_sense_pos_meta_version');
}
if (!defined('LL_TOOLS_DICTIONARY_SENSE_POS_META_CURSOR_OPTION')) {
    define('LL_TOOLS_DICTIONARY_SENSE_POS_META_CURSOR_OPTION', 'll_tools_dictionary_sense_pos_meta_cursor');
}
if (!defined('LL_TOOLS_DICTIONARY_SENSE_POS_META_TARGET_VERSION')) {
    define('LL_TOOLS_DICTIONARY_SENSE_POS_META_TARGET_VERSION', 1);
}

/**
 * Read the legacy numeric invalidation counter.
 */
function ll_tools_get_dictionary_browser_cache_version(): int {
    if (isset($GLOBALS['ll_tools_dictionary_browser_cache_version'])) {
        return max(1, (int) $GLOBALS['ll_tools_dictionary_browser_cache_version']);
    }

    $stored = ll_tools_public_static_cache_read_generation_option(LL_TOOLS_DICTIONARY_BROWSER_CACHE_VERSION_OPTION);
    if ($stored === '') {
        return 1;
    }
    return $GLOBALS['ll_tools_dictionary_browser_cache_version'] = max(1, (int) $stored);
}

/**
 * Invalidate the shared dictionary generation and keep the legacy counter monotonic.
 */
function ll_tools_bump_dictionary_browser_cache_version(): int {
    global $wpdb;
    $option = LL_TOOLS_DICTIONARY_BROWSER_CACHE_VERSION_OPTION;
    $wpdb->query($wpdb->prepare(
        "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '2', 'no')
         ON DUPLICATE KEY UPDATE option_value = GREATEST(CAST(option_value AS UNSIGNED), 1) + 1",
        $option
    ));
    wp_cache_delete($option, 'options');
    wp_cache_delete('notoptions', 'options');
    unset($GLOBALS['ll_tools_dictionary_browser_cache_version']);

    // HTML and payload keys share the durable generation below. A failed
    // compatibility counter write cannot keep a retired payload addressable.
    if (function_exists('ll_tools_purge_dictionary_static_cache_once')) {
        ll_tools_purge_dictionary_static_cache_once();
    } elseif (function_exists('ll_tools_purge_dictionary_static_cache')) {
        ll_tools_purge_dictionary_static_cache();
    }

    return ll_tools_get_dictionary_browser_cache_version();
}

/**
 * Keep late payload writes in the generation that the request first observed.
 */
function ll_tools_dictionary_browser_cache_generation(): string {
    $blog_id = get_current_blog_id();
    return $GLOBALS['ll_tools_dictionary_browser_cache_generation'][$blog_id]
        ??= ll_tools_dictionary_static_cache_generation();
}

/**
 * Build one stable persistent cache key for dictionary browser payloads.
 *
 * @param string               $namespace Cache namespace.
 * @param array<string,mixed>  $args      Key arguments.
 */
function ll_tools_dictionary_browser_build_cache_key(string $namespace, array $args = []): string {
    return 'll_dict_' . sanitize_key($namespace) . '_' . md5((string) wp_json_encode([
        'schema' => LL_TOOLS_DICTIONARY_QUERY_CACHE_PAYLOAD_SCHEMA,
        'generation' => ll_tools_dictionary_browser_cache_generation(),
        'args' => $args,
    ]));
}

/**
 * Build one request-scope key using the same versioned arguments as persistence.
 *
 * @param string              $namespace Cache namespace.
 * @param array<string,mixed> $args      Key arguments.
 */
function ll_tools_dictionary_browser_build_request_cache_key(string $namespace, array $args = []): string {
    return $namespace . ':' . md5((string) wp_json_encode([
        'schema' => LL_TOOLS_DICTIONARY_QUERY_CACHE_PAYLOAD_SCHEMA,
        'generation' => ll_tools_dictionary_browser_cache_generation(),
        'args' => $args,
    ]));
}

/**
 * Read one dictionary browser payload from request/object/transient cache.
 *
 * @param string              $namespace     Cache namespace.
 * @param array<string,mixed> $args          Key arguments.
 * @param array<string,mixed> $request_cache Request-scope cache bucket.
 * @return mixed|null
 */
function ll_tools_dictionary_browser_get_cached_payload(string $namespace, array $args, array &$request_cache) {
    $request_key = ll_tools_dictionary_browser_build_request_cache_key($namespace, $args);
    if (array_key_exists($request_key, $request_cache)) {
        return $request_cache[$request_key];
    }
    if (ll_tools_dictionary_browser_cache_generation() === '') {
        return null;
    }

    $persistent_key = ll_tools_dictionary_browser_build_cache_key($namespace, $args);
    $cached = wp_cache_get($persistent_key, LL_TOOLS_DICTIONARY_BROWSER_CACHE_GROUP);
    if (false === $cached) {
        $cached = get_transient($persistent_key);
    }
    if (false === $cached) {
        return null;
    }

    $request_cache[$request_key] = $cached;

    return $cached;
}

/**
 * Store one dictionary browser payload in request/object/transient cache.
 *
 * @param string              $namespace     Cache namespace.
 * @param array<string,mixed> $args          Key arguments.
 * @param mixed               $payload       Cache value.
 * @param int                 $ttl_seconds   Cache TTL.
 * @param array<string,mixed> $request_cache Request-scope cache bucket.
 * @return mixed
 */
function ll_tools_dictionary_browser_store_cached_payload(string $namespace, array $args, $payload, int $ttl_seconds, array &$request_cache) {
    // Never publish a payload assembled after any source read failed. The
    // top-level caller will turn the preserved WP_Error into a retry response.
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return $payload;
    }

    $request_key = ll_tools_dictionary_browser_build_request_cache_key($namespace, $args);
    $request_cache[$request_key] = $payload;
    if (ll_tools_dictionary_browser_cache_generation() === '') {
        return $payload;
    }

    $persistent_key = ll_tools_dictionary_browser_build_cache_key($namespace, $args);
    wp_cache_set($persistent_key, $payload, LL_TOOLS_DICTIONARY_BROWSER_CACHE_GROUP, $ttl_seconds);
    set_transient($persistent_key, $payload, $ttl_seconds);

    return $payload;
}

/**
 * Reset the request-local source-completeness error for one top-level read.
 */
function ll_tools_dictionary_browser_clear_query_error(): void {
    unset($GLOBALS['ll_tools_dictionary_browser_query_error']);
}

/**
 * Preserve the first source error so a later successful read cannot mask it.
 */
function ll_tools_dictionary_browser_mark_query_error(string $operation, string $detail = ''): WP_Error {
    $existing = $GLOBALS['ll_tools_dictionary_browser_query_error'] ?? null;
    if ($existing instanceof WP_Error) {
        return $existing;
    }

    $error = new WP_Error(
        'dictionary_source_incomplete',
        __('Dictionary data is temporarily unavailable. Please try again in a moment.', 'll-tools-text-domain'),
        [
            'retryable' => true,
            'operation' => sanitize_key($operation),
            'detail' => $detail,
        ]
    );
    $GLOBALS['ll_tools_dictionary_browser_query_error'] = $error;
    do_action('ll_tools_dictionary_browser_query_error', $error, $operation, $detail);

    return $error;
}

function ll_tools_dictionary_browser_get_query_error(): ?WP_Error {
    $error = $GLOBALS['ll_tools_dictionary_browser_query_error'] ?? null;
    return $error instanceof WP_Error ? $error : null;
}

/**
 * Clear stale wpdb state immediately before one authoritative source read.
 */
function ll_tools_dictionary_browser_prepare_source_read(): void {
    global $wpdb;
    $wpdb->last_error = '';
}

/**
 * Capture a source read immediately so a later successful query cannot mask it.
 *
 * @param mixed $result Optional WordPress API result that may be a WP_Error.
 */
function ll_tools_dictionary_browser_capture_query_error(string $operation, $result = null): ?WP_Error {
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
        return ll_tools_dictionary_browser_mark_query_error($operation, $detail);
    }

    return ll_tools_dictionary_browser_get_query_error();
}

/**
 * Discard metadata cache entries that may have been partially published by a
 * failed bulk metadata read. A retry must reach the authoritative source
 * instead of treating an error-produced empty cache entry as real data.
 *
 * @param int[] $post_ids
 */
function ll_tools_dictionary_clear_failed_postmeta_prime(array $post_ids): void {
    $post_ids = array_values(array_unique(array_filter(array_map('intval', $post_ids), static function (int $post_id): bool {
        return $post_id > 0;
    })));
    foreach ($post_ids as $post_id) {
        wp_cache_delete($post_id, 'post_meta');
    }
}

/**
 * Prime several dictionary browser payloads without one cache/database lookup per key.
 *
 * Query-result caches intentionally hydrate their bounded page of entry IDs through
 * the canonical per-entry cache. Batch-reading those entry caches keeps that compact
 * representation from introducing an N+1 query pattern on database-transient sites.
 *
 * @param string                         $namespace     Cache namespace.
 * @param array<int,array<string,mixed>> $args_list     Cache-key arguments.
 * @param array<string,mixed>            $request_cache Request-scope cache bucket.
 */
function ll_tools_dictionary_browser_prime_cached_payloads(string $namespace, array $args_list, array &$request_cache): void {
    if (ll_tools_dictionary_browser_cache_generation() === '') {
        return;
    }

    $pending = [];

    foreach ($args_list as $args) {
        if (!is_array($args)) {
            continue;
        }

        $request_key = ll_tools_dictionary_browser_build_request_cache_key($namespace, $args);
        if (array_key_exists($request_key, $request_cache)) {
            continue;
        }

        $persistent_key = ll_tools_dictionary_browser_build_cache_key($namespace, $args);
        $pending[$persistent_key] = $request_key;
    }

    if (empty($pending)) {
        return;
    }

    $persistent_keys = array_keys($pending);
    $object_cached = function_exists('wp_cache_get_multiple')
        ? wp_cache_get_multiple($persistent_keys, LL_TOOLS_DICTIONARY_BROWSER_CACHE_GROUP)
        : [];

    foreach ($persistent_keys as $persistent_key) {
        $cached = $object_cached[$persistent_key] ?? false;
        if (false === $cached) {
            continue;
        }

        $request_cache[$pending[$persistent_key]] = $cached;
        unset($pending[$persistent_key]);
    }

    if (empty($pending)) {
        return;
    }

    $persistent_keys = array_keys($pending);
    if (wp_using_ext_object_cache() && function_exists('wp_cache_get_multiple')) {
        $transient_cached = wp_cache_get_multiple($persistent_keys, 'transient');
        foreach ($persistent_keys as $persistent_key) {
            $cached = $transient_cached[$persistent_key] ?? false;
            if (false === $cached) {
                continue;
            }

            $request_cache[$pending[$persistent_key]] = $cached;
            unset($pending[$persistent_key]);
        }
        return;
    } elseif (function_exists('wp_prime_option_caches')) {
        $option_names = [];
        foreach ($persistent_keys as $persistent_key) {
            $option_names[] = '_transient_' . $persistent_key;
            $option_names[] = '_transient_timeout_' . $persistent_key;
        }
        wp_prime_option_caches($option_names);
    }

    foreach ($pending as $persistent_key => $request_key) {
        $cached = get_transient($persistent_key);
        if (false !== $cached) {
            $request_cache[$request_key] = $cached;
        }
    }
}

/**
 * Normalize text for accent-insensitive dictionary search.
 */
function ll_tools_dictionary_normalize_search_text(string $value): string {
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    $value = strtr($value, [
        'â' => 'a', 'ê' => 'e', 'î' => 'i', 'ô' => 'o', 'û' => 'u',
        'Â' => 'a', 'Ê' => 'e', 'Î' => 'i', 'Ô' => 'o', 'Û' => 'u',
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
        'Á' => 'a', 'À' => 'a', 'Ä' => 'a', 'Ã' => 'a', 'Å' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e',
        'É' => 'e', 'È' => 'e', 'Ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i',
        'Í' => 'i', 'Ì' => 'i', 'Ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'õ' => 'o',
        'Ó' => 'o', 'Ò' => 'o', 'Ö' => 'o', 'Õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u',
        'Ú' => 'u', 'Ù' => 'u', 'Ü' => 'u',
        'ş' => 's', 'Ş' => 's', 'ç' => 'c', 'Ç' => 'c',
        'ğ' => 'g', 'Ğ' => 'g', 'İ' => 'i', 'ı' => 'i',
    ]);

    if (function_exists('remove_accents')) {
        $value = remove_accents($value);
    }

    $value = function_exists('ll_tools_lowercase_for_language')
        ? ll_tools_lowercase_for_language($value, 'tr')
        : (function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value));
    $value = str_replace(["\xE2\x80\x98", "\xE2\x80\x99", "\xE2\x80\x9B", "\xCA\xBC", "'", '`'], '', $value);
    $value = preg_replace('/[^\p{L}\p{N}\s\'"-]+/u', ' ', $value);
    $value = preg_replace('/\s+/u', ' ', (string) $value);

    return trim((string) $value);
}

/**
 * Return configured visible wordsets that can contribute to global close search.
 *
 * @return int[]
 */
function ll_tools_dictionary_get_global_close_search_wordset_ids(): array {
    static $cache = [];

    $user_id = (int) get_current_user_id();
    $cache_key = (string) $user_id;
    if (array_key_exists($cache_key, $cache)) {
        return $cache[$cache_key];
    }

    if (
        !defined('LL_TOOLS_WORDSET_DICTIONARY_CLOSE_MATCH_GROUPS_META_KEY')
        || !defined('LL_TOOLS_WORDSET_DICTIONARY_OPTIONAL_APOSTROPHES_META_KEY')
        || !function_exists('get_terms')
    ) {
        $cache[$cache_key] = [];
        return [];
    }

    $term_ids = get_terms([
        'taxonomy' => 'wordset',
        'hide_empty' => false,
        'fields' => 'ids',
        'meta_query' => [
            'relation' => 'OR',
            [
                'key' => LL_TOOLS_WORDSET_DICTIONARY_CLOSE_MATCH_GROUPS_META_KEY,
                'compare' => 'EXISTS',
            ],
            [
                'key' => LL_TOOLS_WORDSET_DICTIONARY_OPTIONAL_APOSTROPHES_META_KEY,
                'compare' => 'EXISTS',
            ],
        ],
    ]);
    if (is_wp_error($term_ids)) {
        $term_ids = [];
    }

    $ids = [];
    foreach ((array) $term_ids as $term_id) {
        $wordset_id = (int) $term_id;
        if ($wordset_id <= 0) {
            continue;
        }
        if (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_id, $user_id)) {
            continue;
        }
        $ids[] = $wordset_id;
    }

    $ids = array_values(array_unique($ids));
    sort($ids, SORT_NUMERIC);
    $ids = array_values(array_filter($ids, static function (int $wordset_id): bool {
        return (
            function_exists('ll_tools_get_wordset_dictionary_close_match_groups')
            && !empty(ll_tools_get_wordset_dictionary_close_match_groups([$wordset_id]))
        ) || (
            function_exists('ll_tools_is_wordset_dictionary_apostrophe_optional')
            && ll_tools_is_wordset_dictionary_apostrophe_optional([$wordset_id])
        );
    }));

    $ids = apply_filters('ll_tools_dictionary_global_close_search_wordset_ids', $ids, $user_id);
    $cache[$cache_key] = array_values(array_unique(array_filter(array_map('intval', (array) $ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));

    return $cache[$cache_key];
}

/**
 * Return the wordsets whose close-search settings apply to this context.
 *
 * A zero wordset is the global dictionary context, which inherits merged
 * settings from configured visible wordsets instead of hard-coded language data.
 *
 * @return int[]
 */
function ll_tools_dictionary_get_close_match_config_wordset_ids(int $wordset_id = 0): array {
    $wordset_id = max(0, (int) $wordset_id);
    if ($wordset_id > 0) {
        return [$wordset_id];
    }

    return ll_tools_dictionary_get_global_close_search_wordset_ids();
}

/**
 * Merge close-character groups, unioning groups that share at least one member.
 *
 * @param array<int,array<int,string>> $groups
 * @return array<int,array<int,string>>
 */
function ll_tools_dictionary_merge_close_match_character_groups(array $groups): array {
    if (!function_exists('ll_tools_sanitize_wordset_dictionary_close_match_groups')) {
        return [];
    }

    $sets = [];
    $normalize_key = static function (string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    };

    foreach (ll_tools_sanitize_wordset_dictionary_close_match_groups($groups) as $group) {
        $group_chars = [];
        $group_keys = [];
        foreach ($group as $char) {
            $char = (string) $char;
            $key = $normalize_key($char);
            if ($key === '') {
                continue;
            }
            $group_keys[$key] = true;
            $group_chars[$key] = $char;
        }
        if (count($group_chars) < 2) {
            continue;
        }

        $matching_indexes = [];
        foreach ($sets as $index => $set) {
            if (!empty(array_intersect_key((array) ($set['keys'] ?? []), $group_keys))) {
                $matching_indexes[] = (int) $index;
            }
        }

        if (empty($matching_indexes)) {
            $sets[] = [
                'keys' => $group_keys,
                'chars' => $group_chars,
            ];
            continue;
        }

        $target_index = array_shift($matching_indexes);
        foreach ($group_chars as $key => $char) {
            $sets[$target_index]['keys'][$key] = true;
            $sets[$target_index]['chars'][$key] = $sets[$target_index]['chars'][$key] ?? $char;
        }

        foreach (array_reverse($matching_indexes) as $source_index) {
            foreach ((array) ($sets[$source_index]['chars'] ?? []) as $key => $char) {
                $sets[$target_index]['keys'][$key] = true;
                $sets[$target_index]['chars'][$key] = $sets[$target_index]['chars'][$key] ?? $char;
            }
            unset($sets[$source_index]);
        }
        $sets = array_values($sets);
    }

    return array_values(array_filter(array_map(static function (array $set): array {
        return array_values(array_map('strval', (array) ($set['chars'] ?? [])));
    }, $sets), static function (array $group): bool {
        return count($group) >= 2;
    }));
}

/**
 * Return character groups that should behave as close dictionary-search matches.
 *
 * Exact lookup/title identity intentionally does not use these groups. They are
 * only for search expansion so imports and strict duplicate checks stay stable.
 *
 * @return array<int,array<int,string>>
 */
function ll_tools_dictionary_get_close_match_character_groups(int $wordset_id = 0): array {
    $groups = [];
    if (function_exists('ll_tools_get_wordset_dictionary_close_match_groups')) {
        foreach (ll_tools_dictionary_get_close_match_config_wordset_ids($wordset_id) as $config_wordset_id) {
            $groups = array_merge(
                $groups,
                ll_tools_get_wordset_dictionary_close_match_groups([$config_wordset_id])
            );
        }
    }
    $groups = ll_tools_dictionary_merge_close_match_character_groups($groups);

    $groups = apply_filters('ll_tools_dictionary_close_match_character_groups', $groups, $wordset_id);

    return function_exists('ll_tools_sanitize_wordset_dictionary_close_match_groups') && is_array($groups)
        ? ll_tools_sanitize_wordset_dictionary_close_match_groups($groups)
        : [];
}

/**
 * Determine whether apostrophe-like marker characters are optional in a wordset.
 */
function ll_tools_dictionary_uses_optional_search_apostrophes(int $wordset_id = 0): bool {
    if (!function_exists('ll_tools_is_wordset_dictionary_apostrophe_optional')) {
        return false;
    }

    $uses_optional_apostrophes = false;
    foreach (ll_tools_dictionary_get_close_match_config_wordset_ids($wordset_id) as $config_wordset_id) {
        if (ll_tools_is_wordset_dictionary_apostrophe_optional([$config_wordset_id])) {
            $uses_optional_apostrophes = true;
            break;
        }
    }

    return (bool) apply_filters(
        'll_tools_dictionary_optional_search_apostrophes',
        $uses_optional_apostrophes,
        $wordset_id
    );
}

/**
 * Strip apostrophe-like pharyngeal markers when a wordset configures them as optional.
 */
function ll_tools_dictionary_strip_optional_search_apostrophes(string $value): string {
    return str_replace(
        ["\xE2\x80\x98", "\xE2\x80\x99", "\xE2\x80\x9B", "\xCA\xBC", "'", '`'],
        '',
        $value
    );
}

/**
 * Return the literal lookup values used for optional-apostrophe comparisons.
 *
 * These are intentionally based on the user's search text only. Close-match
 * variants stay on indexed exact/prefix clauses; multiplying unindexed
 * apostrophe stripping by every close variant is too expensive on large
 * dictionaries.
 *
 * @return string[]
 */
function ll_tools_dictionary_get_optional_apostrophe_lookup_variants(string $lookup, int $wordset_id = 0): array {
    if (!ll_tools_dictionary_uses_optional_search_apostrophes($wordset_id)) {
        return [];
    }

    $normalized = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
        ? ll_tools_dictionary_entry_normalize_lookup_value($lookup)
        : (function_exists('mb_strtolower') ? mb_strtolower(trim($lookup), 'UTF-8') : strtolower(trim($lookup)));
    $stripped = trim((string) ll_tools_dictionary_strip_optional_search_apostrophes($normalized));
    if ($stripped === '') {
        return [];
    }

    return [$stripped];
}

/**
 * Determine whether a wordset has any close-search behavior configured.
 */
function ll_tools_dictionary_wordset_has_close_search_config(int $wordset_id = 0): bool {
    return !empty(ll_tools_dictionary_get_close_match_character_groups($wordset_id))
        || ll_tools_dictionary_uses_optional_search_apostrophes($wordset_id);
}

/**
 * Build a stable cache fingerprint for wordset close-search settings.
 */
function ll_tools_dictionary_get_close_match_config_hash(int $wordset_id = 0): string {
    $wordset_id = max(0, (int) $wordset_id);
    if (!ll_tools_dictionary_wordset_has_close_search_config($wordset_id)) {
        return '';
    }

    $payload = [
        'wordset_ids' => ll_tools_dictionary_get_close_match_config_wordset_ids($wordset_id),
        'groups' => ll_tools_dictionary_get_close_match_character_groups($wordset_id),
        'optional_apostrophes' => ll_tools_dictionary_uses_optional_search_apostrophes($wordset_id) ? 1 : 0,
    ];

    return md5((string) wp_json_encode($payload));
}

/**
 * Build a normalized close-match character map from the configured groups.
 *
 * @return array<string,string>
 */
function ll_tools_dictionary_get_close_match_character_map(int $wordset_id = 0): array {
    $map = [];

    foreach (ll_tools_dictionary_get_close_match_character_groups($wordset_id) as $group) {
        $canonical = '';
        $variants = [];

        foreach ($group as $char) {
            $char = (string) $char;
            $normalized_char = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
                ? ll_tools_dictionary_entry_normalize_lookup_value($char)
                : (function_exists('mb_strtolower') ? mb_strtolower($char, 'UTF-8') : strtolower($char));
            if ($canonical === '' && $normalized_char !== '') {
                $canonical = $normalized_char;
            }

            foreach ([$char, $normalized_char] as $variant) {
                $variant = trim((string) $variant);
                if ($variant !== '') {
                    $variant = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
                        ? ll_tools_dictionary_entry_normalize_lookup_value($variant)
                        : (function_exists('mb_strtolower') ? mb_strtolower($variant, 'UTF-8') : strtolower($variant));
                    if ($variant !== '') {
                        $variants[$variant] = true;
                    }
                }
            }
        }

        if ($canonical === '') {
            continue;
        }

        foreach (array_keys($variants) as $variant) {
            $map[$variant] = $canonical;
        }
    }

    return $map;
}

/**
 * Normalize text to a dictionary-search key that folds configured close sounds.
 */
function ll_tools_dictionary_normalize_close_match_text(string $value, int $wordset_id = 0): string {
    $wordset_id = max(0, (int) $wordset_id);
    $value = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
        ? ll_tools_dictionary_entry_normalize_lookup_value($value)
        : (function_exists('mb_strtolower') ? mb_strtolower(trim($value), 'UTF-8') : strtolower(trim($value)));
    if ($value === '') {
        return '';
    }

    if (ll_tools_dictionary_uses_optional_search_apostrophes($wordset_id)) {
        $value = ll_tools_dictionary_strip_optional_search_apostrophes($value);
    }

    $map = ll_tools_dictionary_get_close_match_character_map($wordset_id);
    if (!empty($map)) {
        $value = strtr($value, $map);
    }

    $value = preg_replace('/[^\p{L}\p{N}\s\'"-]+/u', ' ', (string) $value);
    $value = preg_replace('/\s+/u', ' ', (string) $value);

    return trim((string) $value);
}

/**
 * Normalize a language identifier to a stable key when possible.
 */
function ll_tools_dictionary_normalize_language_key(string $value): string {
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    if (function_exists('ll_tools_resolve_language_code_from_label')) {
        $resolved = (string) ll_tools_resolve_language_code_from_label($value, 'lower');
        if ($resolved !== '') {
            return $resolved;
        }
    }

    $normalized = strtolower(preg_replace('/[^a-z0-9_-]+/i', '', $value) ?? '');
    $alias_source = strtr($value, [
        'ı' => 'i',
        'İ' => 'i',
    ]);
    if (function_exists('remove_accents')) {
        $alias_source = remove_accents($alias_source);
    }
    $alias_key = strtolower(preg_replace('/[^a-z0-9_-]+/i', '', $alias_source) ?? '');
    $aliases = [
        'zazaki' => 'zza',
        'zaza' => 'zza',
        'dimilki' => 'zza',
        'kirmancki' => 'zza',
        'kirmanjki' => 'zza',
        'kirdki' => 'zza',
        'turkish' => 'tr',
        'turkce' => 'tr',
        'tur' => 'tr',
        'english' => 'en',
        'ingilizce' => 'en',
        'deutsch' => 'de',
        'german' => 'de',
    ];

    if (isset($aliases[$normalized])) {
        return $aliases[$normalized];
    }
    if (isset($aliases[$alias_key])) {
        return $aliases[$alias_key];
    }

    return trim($normalized);
}

/**
 * Normalize a public dictionary search scope value.
 */
function ll_tools_dictionary_normalize_search_scope(string $value): string {
    $value = trim((string) $value);
    if ($value === '') {
        return 'all';
    }

    $normalized = strtolower(preg_replace('/[^a-z0-9_-]+/i', '', $value) ?? '');
    if ($normalized === '' || $normalized === 'all') {
        return 'all';
    }

    if (in_array($normalized, ['headword', 'entry', 'title', 'zazaki'], true)) {
        return 'headword';
    }

    $language_key = ll_tools_dictionary_normalize_language_key($value);
    if ($language_key === '') {
        return 'all';
    }

    if (in_array($language_key, ['zza', 'diq', 'kiu'], true)) {
        return 'headword';
    }

    return $language_key;
}

/**
 * Normalize one or more public dictionary search scope values.
 *
 * @param string|string[] $value
 * @return string[]
 */
function ll_tools_dictionary_normalize_search_scopes($value): array {
    if (is_array($value)) {
        $raw_values = $value;
    } else {
        $raw = trim((string) $value);
        if ($raw === '') {
            return ['all'];
        }

        $raw_values = preg_split('/[\s,|]+/', $raw, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($raw_values)) {
            $raw_values = [];
        }
    }

    $scopes = [];
    foreach ($raw_values as $raw_scope) {
        $scope = ll_tools_dictionary_normalize_search_scope((string) $raw_scope);
        if ($scope === '' || in_array($scope, $scopes, true)) {
            continue;
        }
        if ($scope === 'all') {
            return ['all'];
        }

        $scopes[] = $scope;
    }

    return !empty($scopes) ? $scopes : ['all'];
}

/**
 * Determine whether the selected scopes should behave like the broad "all" search.
 *
 * @param string[] $scopes
 */
function ll_tools_dictionary_search_scopes_use_all(array $scopes): bool {
    $normalized = ll_tools_dictionary_normalize_search_scopes($scopes);
    return count($normalized) === 1 && $normalized[0] === 'all';
}

/**
 * Determine whether the selected scopes include headword matching.
 *
 * @param string[] $scopes
 */
function ll_tools_dictionary_search_scopes_include_headword(array $scopes): bool {
    if (ll_tools_dictionary_search_scopes_use_all($scopes)) {
        return true;
    }

    return in_array('headword', ll_tools_dictionary_normalize_search_scopes($scopes), true);
}

/**
 * Return the selected translation-language scopes.
 *
 * @param string[] $scopes
 * @return string[]
 */
function ll_tools_dictionary_search_scopes_translation_languages(array $scopes): array {
    if (ll_tools_dictionary_search_scopes_use_all($scopes)) {
        return [];
    }

    $languages = [];
    foreach (ll_tools_dictionary_normalize_search_scopes($scopes) as $scope) {
        if ($scope === '' || $scope === 'all' || $scope === 'headword') {
            continue;
        }

        $languages[] = $scope;
    }

    return $languages;
}

/**
 * Reduce a multi-scope selection to the coarse lookup-table scope it needs.
 *
 * @param string[] $scopes
 */
function ll_tools_dictionary_get_lookup_search_scope_from_scopes(array $scopes): string {
    $normalized = ll_tools_dictionary_normalize_search_scopes($scopes);
    if (ll_tools_dictionary_search_scopes_use_all($normalized)) {
        return 'all';
    }

    $has_headword = ll_tools_dictionary_search_scopes_include_headword($normalized);
    $translation_languages = ll_tools_dictionary_search_scopes_translation_languages($normalized);

    if ($has_headword && !empty($translation_languages)) {
        return 'all';
    }
    if ($has_headword) {
        return 'headword';
    }
    if (!empty($translation_languages)) {
        return (string) $translation_languages[0];
    }

    return 'all';
}

/**
 * Determine whether a search scope should only match entry/headword text.
 */
function ll_tools_dictionary_search_scope_uses_headword(string $scope): bool {
    return ll_tools_dictionary_normalize_search_scope($scope) === 'headword';
}

/**
 * Resolve a requested translation language code from a search scope.
 */
function ll_tools_dictionary_search_scope_translation_language(string $scope): string {
    $scope = ll_tools_dictionary_normalize_search_scope($scope);
    if ($scope === 'all' || $scope === 'headword') {
        return '';
    }

    return $scope;
}

/**
 * Normalize one browse-letter value for the current dictionary title language.
 */
function ll_tools_dictionary_normalize_browse_letter(string $value, string $language = ''): string {
    $value = ll_tools_dictionary_get_first_browse_character($value);
    if ($value === '') {
        return '';
    }

    return ll_tools_dictionary_uppercase_browse_character($value, $language);
}

/**
 * Return the first Unicode letter or number when it is the leading character.
 */
function ll_tools_dictionary_get_first_browse_character(string $value): string {
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    if (preg_match('/^([\p{L}\p{N}])/u', $value, $matches) !== 1) {
        return '';
    }

    return (string) $matches[1];
}

/**
 * Uppercase one browse character without requiring the PHP mbstring extension.
 */
function ll_tools_dictionary_uppercase_browse_character(string $value, string $language = ''): string {
    $value = ll_tools_dictionary_get_first_browse_character($value);
    if ($value === '') {
        return '';
    }

    if (ll_tools_dictionary_language_uses_turkish_casing($language) && $value === 'i') {
        return 'İ';
    }

    $mapped = [
        'â' => 'Â',
        'Â' => 'Â',
        'ç' => 'Ç',
        'Ç' => 'Ç',
        'ê' => 'Ê',
        'Ê' => 'Ê',
        'ğ' => 'Ğ',
        'Ğ' => 'Ğ',
        'ı' => 'I',
        'I' => 'I',
        'İ' => 'İ',
        'î' => 'Î',
        'Î' => 'Î',
        'ô' => 'Ô',
        'Ô' => 'Ô',
        'ö' => 'Ö',
        'Ö' => 'Ö',
        'ş' => 'Ş',
        'Ş' => 'Ş',
        'û' => 'Û',
        'Û' => 'Û',
        'ü' => 'Ü',
        'Ü' => 'Ü',
        'ħ' => 'Ħ',
        'Ħ' => 'Ħ',
    ];
    if (isset($mapped[$value])) {
        return $mapped[$value];
    }

    return function_exists('ll_tools_uppercase_first_char_for_language')
        ? ll_tools_uppercase_first_char_for_language($value, $language)
        : (function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value));
}

/**
 * Lowercase one browse character without requiring the PHP mbstring extension.
 */
function ll_tools_dictionary_lowercase_browse_character(string $value, string $language = ''): string {
    $value = ll_tools_dictionary_get_first_browse_character($value);
    if ($value === '') {
        return '';
    }

    $uses_turkish_casing = ll_tools_dictionary_language_uses_turkish_casing($language);
    if ($uses_turkish_casing && $value === 'I') {
        return 'ı';
    }
    if ($uses_turkish_casing && $value === 'İ') {
        return 'i';
    }

    $mapped = [
        'Â' => 'â',
        'â' => 'â',
        'Ç' => 'ç',
        'ç' => 'ç',
        'Ê' => 'ê',
        'ê' => 'ê',
        'Ğ' => 'ğ',
        'ğ' => 'ğ',
        'Î' => 'î',
        'î' => 'î',
        'Ô' => 'ô',
        'ô' => 'ô',
        'Ö' => 'ö',
        'ö' => 'ö',
        'Ş' => 'ş',
        'ş' => 'ş',
        'Û' => 'û',
        'û' => 'û',
        'Ü' => 'ü',
        'ü' => 'ü',
        'Ħ' => 'ħ',
        'ħ' => 'ħ',
    ];
    if (isset($mapped[$value])) {
        return $mapped[$value];
    }

    return function_exists('ll_tools_lowercase_for_language')
        ? ll_tools_lowercase_for_language($value, $language)
        : (function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value));
}

/**
 * Whether one dictionary title language should use Turkish dotted-I casing.
 */
function ll_tools_dictionary_language_uses_turkish_casing(string $language = ''): bool {
    $language = ll_tools_dictionary_normalize_language_key($language);
    if (in_array($language, ['tr', 'tur', 'zza', 'diq', 'kiu'], true)) {
        return true;
    }

    return function_exists('ll_tools_language_uses_turkish_casing')
        && ll_tools_language_uses_turkish_casing($language);
}

/**
 * Resolve the active title language code for a dictionary wordset.
 */
function ll_tools_dictionary_get_wordset_title_language_code(int $wordset_id = 0): string {
    if ($wordset_id <= 0 || !function_exists('ll_tools_get_wordset_title_language_label')) {
        return '';
    }

    return ll_tools_dictionary_normalize_language_key((string) ll_tools_get_wordset_title_language_label([$wordset_id]));
}

/**
 * Aggregate direct title-language metadata for an unscoped public dictionary.
 *
 * A null result means the aggregate is not semantically equivalent to the
 * visibility-aware entry scan and the caller must use that existing path.
 *
 * @return array<string,int>|null Normalized language counts, or null to fall back.
 */
function ll_tools_dictionary_get_unscoped_direct_title_language_counts(): ?array {
    if (!defined('LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY')) {
        return null;
    }

    global $wpdb;

    $language_meta_key = LL_TOOLS_DICTIONARY_ENTRY_ENTRY_LANG_META_KEY;
    $wordset_meta_key = LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY;
    if (is_user_logged_in()) {
        // Staff may see protected entries, so do not assume that the anonymous
        // aggregate represents their complete visible dictionary.
        $protected_entry_id = $wpdb->get_var(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_type = 'll_dictionary_entry' AND post_status = 'publish'
               AND OCTET_LENGTH(post_password) > 0 LIMIT 1"
        );
        if ($wpdb->last_error !== '') {
            ll_tools_dictionary_browser_mark_query_error('inferred_title_language_protected', (string) $wpdb->last_error);
            return null;
        }
        if ($protected_entry_id !== null) {
            return null;
        }
    }
    $published_entry_count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*)
         FROM {$wpdb->posts}
         WHERE post_type = %s
           AND post_status = %s
           AND OCTET_LENGTH(post_password) = 0",
        'll_dictionary_entry',
        'publish'
    ));
    if ($wpdb->last_error !== '') {
        ll_tools_dictionary_browser_mark_query_error('inferred_title_language_count', (string) $wpdb->last_error);
        return null;
    }
    if ($published_entry_count <= 0) {
        return [];
    }

    $explicit_wordset_entry_id = $wpdb->get_var($wpdb->prepare(
        "SELECT p.ID
         FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = %s
           AND CAST(TRIM(pm.meta_value) AS UNSIGNED) > 0
            AND p.post_type = %s
            AND p.post_status = %s
            AND OCTET_LENGTH(p.post_password) = 0
         LIMIT 1",
        $wordset_meta_key,
        'll_dictionary_entry',
        'publish'
    ));
    if ($wpdb->last_error !== '') {
        ll_tools_dictionary_browser_mark_query_error('inferred_title_language_scope', (string) $wpdb->last_error);
        return null;
    }
    if ($explicit_wordset_entry_id !== null) {
        return null;
    }

    $rows = $wpdb->get_results($wpdb->prepare(
        "/* ll_tools_dictionary_direct_language_candidates */
        SELECT TRIM(pm.meta_value) AS raw_language,
               COUNT(DISTINCT p.ID) AS entry_count,
               COUNT(*) AS language_meta_rows,
               MIN(p.ID) AS first_entry_id
        FROM {$wpdb->postmeta} pm
        INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
        WHERE pm.meta_key = %s
          AND p.post_type = %s
          AND p.post_status = %s
          AND OCTET_LENGTH(p.post_password) = 0
        GROUP BY TRIM(pm.meta_value)",
        $language_meta_key,
        'll_dictionary_entry',
        'publish'
    ), ARRAY_A);
    if (!is_array($rows) || $wpdb->last_error !== '') {
        ll_tools_dictionary_browser_mark_query_error('inferred_title_language_languages', (string) $wpdb->last_error);
        return null;
    }
    if (empty($rows)) {
        return null;
    }

    $direct_language_entry_total = 0;
    $language_meta_row_total = 0;
    $has_empty_language_group = false;
    $raw_counts = [];
    foreach ($rows as $row) {
        $raw_language = trim((string) ($row['raw_language'] ?? ''));
        $entry_count = max(0, (int) ($row['entry_count'] ?? 0));
        $direct_language_entry_total += $entry_count;
        $language_meta_row_total += max(0, (int) ($row['language_meta_rows'] ?? 0));
        if ($raw_language === '') {
            $has_empty_language_group = true;
            continue;
        }
        if ($entry_count <= 0) {
            continue;
        }
        $raw_counts[] = [
            'language' => $raw_language,
            'count' => $entry_count,
            'first_entry_id' => max(0, (int) ($row['first_entry_id'] ?? 0)),
        ];
    }

    if (
        $has_empty_language_group
        || $direct_language_entry_total !== $published_entry_count
        || $language_meta_row_total !== $published_entry_count
    ) {
        return null;
    }

    usort($raw_counts, static function (array $left, array $right): int {
        return ((int) ($left['first_entry_id'] ?? 0)) <=> ((int) ($right['first_entry_id'] ?? 0));
    });

    $counts = [];
    foreach ($raw_counts as $raw_count) {
        $language = ll_tools_dictionary_normalize_language_key((string) ($raw_count['language'] ?? ''));
        if ($language === '') {
            return null;
        }
        $counts[$language] = ($counts[$language] ?? 0) + max(0, (int) ($raw_count['count'] ?? 0));
    }

    return $counts;
}

/**
 * Keep the existing anonymous-only helper available to internal callers.
 */
function ll_tools_dictionary_get_anonymous_unscoped_title_language_counts(): ?array {
    return is_user_logged_in() ? null : ll_tools_dictionary_get_unscoped_direct_title_language_counts();
}

/**
 * Infer the dictionary title language from published entries when the shortcode
 * is not scoped to a wordset with an explicit title language.
 */
function ll_tools_dictionary_infer_title_language_code_from_entries(int $wordset_id = 0): string {
    static $request_cache = [];
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $cache_args = [
        'wordset_id' => $wordset_id,
        'normalizer' => 2,
        'viewer' => function_exists('ll_tools_dictionary_viewer_cache_key')
            ? ll_tools_dictionary_viewer_cache_key()
            : (is_user_logged_in() ? 'user:' . (int) get_current_user_id() : 'anon'),
    ];
    $cached = ll_tools_dictionary_browser_get_cached_payload('inferred_title_language', $cache_args, $request_cache);
    if (is_string($cached)) {
        return $cached;
    }

    $counts = $wordset_id === 0
        ? ll_tools_dictionary_get_unscoped_direct_title_language_counts()
        : null;
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return '';
    }
    if (!is_array($counts)) {
        $entry_ids = function_exists('ll_tools_dictionary_get_published_entry_ids_for_scope')
            ? ll_tools_dictionary_get_published_entry_ids_for_scope($wordset_id)
            : [];
        if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
            return '';
        }
        if (!empty($entry_ids)) {
            $wpdb->last_error = '';
            update_postmeta_cache($entry_ids);
            $meta_error = (string) $wpdb->last_error;
            if ($meta_error !== '') {
                ll_tools_dictionary_clear_failed_postmeta_prime($entry_ids);
                ll_tools_dictionary_browser_mark_query_error('inferred_title_language_meta', $meta_error);
                $wpdb->last_error = '';
                return '';
            }
        }

        $counts = [];
        foreach ($entry_ids as $entry_id) {
            $entry_id = (int) $entry_id;
            if ($entry_id <= 0) {
                continue;
            }

            $language = ll_tools_dictionary_normalize_language_key(
                (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_ENTRY_LANG_META_KEY, true)
            );
            if ($language === '') {
                $language = ll_tools_dictionary_normalize_language_key(
                    ll_tools_dictionary_get_primary_sense_value(ll_tools_get_dictionary_entry_senses($entry_id), 'entry_lang')
                );
            }
            if ($language === '') {
                continue;
            }

            $counts[$language] = ($counts[$language] ?? 0) + 1;
        }
    }

    if (empty($counts)) {
        return ll_tools_dictionary_browser_store_cached_payload(
            'inferred_title_language',
            $cache_args,
            '',
            HOUR_IN_SECONDS,
            $request_cache
        );
    }

    arsort($counts);
    $language = (string) key($counts);

    return ll_tools_dictionary_browser_store_cached_payload(
        'inferred_title_language',
        $cache_args,
        $language,
        HOUR_IN_SECONDS,
        $request_cache
    );
}

/**
 * Resolve the language used for browse letters in this dictionary scope.
 */
function ll_tools_dictionary_get_effective_title_language_code(int $wordset_id = 0): string {
    $language = ll_tools_dictionary_get_wordset_title_language_code($wordset_id);
    if ($language !== '') {
        return $language;
    }

    return ll_tools_dictionary_infer_title_language_code_from_entries($wordset_id);
}

/**
 * Return a preferred browse alphabet for languages with non-ASCII core letters.
 *
 * @return string[]
 */
function ll_tools_dictionary_get_language_browse_alphabet(string $language = ''): array {
    $language = ll_tools_dictionary_normalize_language_key($language);
    if ($language === '') {
        return [];
    }

    $alphabets = [
        'tr' => ['A', 'B', 'C', 'Ç', 'D', 'E', 'F', 'G', 'Ğ', 'H', 'I', 'İ', 'J', 'K', 'L', 'M', 'N', 'O', 'Ö', 'P', 'R', 'S', 'Ş', 'T', 'U', 'Ü', 'V', 'Y', 'Z'],
        'tur' => ['A', 'B', 'C', 'Ç', 'D', 'E', 'F', 'G', 'Ğ', 'H', 'I', 'İ', 'J', 'K', 'L', 'M', 'N', 'O', 'Ö', 'P', 'R', 'S', 'Ş', 'T', 'U', 'Ü', 'V', 'Y', 'Z'],
        'zza' => ['A', 'Â', 'B', 'C', 'Ç', 'D', 'E', 'Ê', 'F', 'G', 'Ğ', 'H', 'I', 'İ', 'Î', 'J', 'K', 'L', 'M', 'N', 'O', 'Ö', 'Ô', 'P', 'Q', 'R', 'S', 'Ş', 'T', 'U', 'Ü', 'Û', 'V', 'W', 'X', 'Y', 'Z'],
        'diq' => ['A', 'Â', 'B', 'C', 'Ç', 'D', 'E', 'Ê', 'F', 'G', 'Ğ', 'H', 'I', 'İ', 'Î', 'J', 'K', 'L', 'M', 'N', 'O', 'Ö', 'Ô', 'P', 'Q', 'R', 'S', 'Ş', 'T', 'U', 'Ü', 'Û', 'V', 'W', 'X', 'Y', 'Z'],
        'kiu' => ['A', 'Â', 'B', 'C', 'Ç', 'D', 'E', 'Ê', 'F', 'G', 'Ğ', 'H', 'I', 'İ', 'Î', 'J', 'K', 'L', 'M', 'N', 'O', 'Ö', 'Ô', 'P', 'Q', 'R', 'S', 'Ş', 'T', 'U', 'Ü', 'Û', 'V', 'W', 'X', 'Y', 'Z'],
    ];

    return array_values(array_map(static function (string $letter) use ($language): string {
        return ll_tools_dictionary_normalize_browse_letter($letter, $language);
    }, (array) ($alphabets[$language] ?? [])));
}

/**
 * Determine whether one dictionary entry title belongs to a browse-letter bucket.
 */
function ll_tools_dictionary_entry_matches_browse_letter(int $entry_id, string $letter, string $language = ''): bool {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0) {
        return false;
    }

    $letter = ll_tools_dictionary_normalize_browse_letter($letter, $language);
    if ($letter === '') {
        return false;
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $title = (string) get_the_title($entry_id);
    if (ll_tools_dictionary_browser_capture_query_error('entry_browse_title') instanceof WP_Error) {
        return false;
    }

    return ll_tools_dictionary_title_matches_browse_letter($title, $letter, $language);
}

/**
 * Whether a normalized browse letter can rely on simple database prefix matching.
 */
function ll_tools_dictionary_can_query_browse_letter_by_sql_prefix(string $letter): bool {
    return preg_match('/^[A-Z0-9]$/', $letter) === 1;
}

/**
 * Determine whether one raw entry title belongs to a browse-letter bucket.
 */
function ll_tools_dictionary_title_matches_browse_letter(string $title, string $letter, string $language = ''): bool {
    $letter = ll_tools_dictionary_normalize_browse_letter($letter, $language);
    if ($letter === '') {
        return false;
    }

    $title = trim((string) $title);
    if ($title === '') {
        return false;
    }

    $first_letter = ll_tools_dictionary_normalize_browse_letter($title, $language);
    return $first_letter !== '' && $first_letter === $letter;
}

/**
 * Return exact raw first-character variants for one normalized browse letter.
 *
 * @return string[]
 */
function ll_tools_dictionary_get_browse_letter_raw_variants(string $letter, string $language = ''): array {
    $letter = ll_tools_dictionary_normalize_browse_letter($letter, $language);
    if ($letter === '') {
        return [];
    }

    $variants = [];
    $register = static function (string $value) use (&$variants): void {
        $value = ll_tools_dictionary_get_first_browse_character($value);
        if ($value !== '' && !in_array($value, $variants, true)) {
            $variants[] = $value;
        }
    };

    $register($letter);
    $lower = ll_tools_dictionary_lowercase_browse_character($letter, $language);
    $register($lower);
    $register(ll_tools_dictionary_uppercase_browse_character($lower, $language));

    return $variants;
}

/**
 * Collect likely provenance aliases from one imported row or stored sense.
 *
 * @param array<string|int,mixed> $context Row or sense payload.
 * @return string[]
 */
function ll_tools_dictionary_collect_import_source_aliases(array $context): array {
    $aliases = [];
    $seen = [];

    $register = static function (string $value) use (&$aliases, &$seen): void {
        $value = trim((string) $value);
        if ($value === '') {
            return;
        }

        $key = strtolower($value);
        if (isset($seen[$key])) {
            return;
        }

        $seen[$key] = true;
        $aliases[] = $value;
    };

    foreach (['source_id', 'source_dictionary', 'source_row_idx'] as $field) {
        $raw_value = isset($context[$field]) ? (string) $context[$field] : '';
        $parts = preg_split('/\s*[|,;]+\s*/', $raw_value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($parts as $part) {
            $part = trim(sanitize_text_field((string) $part));
            if ($part === '') {
                continue;
            }

            if ($field === 'source_row_idx') {
                $part = trim((string) strtok($part, ':'));
            }

            $normalized = ll_tools_dictionary_normalize_source_id($part);
            if ($normalized !== '') {
                $register($normalized);
            }

            if ($field !== 'source_dictionary' || $normalized === '') {
                continue;
            }

            foreach (preg_split('/-+/', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                if (strlen($token) < 4 || in_array($token, ['dictionary', 'sozluk', 'soezluk', 'kirmancki', 'zazaca', 'turkce'], true)) {
                    continue;
                }
                $register($token);
            }
        }
    }

    usort($aliases, static function (string $left, string $right): int {
        return strlen($right) <=> strlen($left);
    });

    return $aliases;
}

/**
 * Strip visible provenance prefixes like "dezd:" or "harun@p123:" from one gloss segment.
 */
function ll_tools_dictionary_strip_import_provenance_prefix(string $value, array $source_aliases = []): string {
    $value = trim(sanitize_text_field($value));
    if ($value === '') {
        return '';
    }

    foreach ($source_aliases as $alias) {
        $alias = ll_tools_dictionary_normalize_source_id((string) $alias);
        if ($alias === '') {
            continue;
        }

        $pattern = '/^' . preg_quote($alias, '/') . '(?:[@:][a-z0-9._-]+)*\s*:\s*/iu';
        $stripped = preg_replace($pattern, '', $value, 1, $count);
        if (is_string($stripped) && $count > 0) {
            return trim($stripped);
        }
    }

    $fallback = preg_replace('/^[a-z0-9_-]+@p?[a-z0-9._-]+\s*:\s*/iu', '', $value, 1);
    return trim(is_string($fallback) ? $fallback : $value);
}

/**
 * Normalize one imported gloss string for public display while preserving content.
 */
function ll_tools_dictionary_normalize_import_gloss_text(string $value, array $source_aliases = []): string {
    $value = trim(sanitize_text_field($value));
    if ($value === '') {
        return '';
    }

    $segments = preg_split('/\s*\|\|\s*/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (empty($segments)) {
        return '';
    }

    $clean_segments = [];
    $seen = [];
    foreach ($segments as $segment) {
        $segment = ll_tools_dictionary_strip_import_provenance_prefix((string) $segment, $source_aliases);
        if ($segment === '') {
            continue;
        }

        $lookup = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
            ? ll_tools_dictionary_entry_normalize_lookup_value($segment)
            : ll_tools_dictionary_normalize_search_text($segment);
        if ($lookup === '' || isset($seen[$lookup])) {
            continue;
        }

        $seen[$lookup] = true;
        $clean_segments[] = $segment;
    }

    return trim(implode('; ', $clean_segments));
}

/**
 * Sanitize a translations map keyed by language code.
 *
 * @param mixed $translations Raw translations payload.
 * @return array<string,string>
 */
function ll_tools_dictionary_sanitize_translations_map($translations, array $source_aliases = []): array {
    if (!is_array($translations)) {
        return [];
    }

    $clean = [];
    foreach ($translations as $lang => $text) {
        $lang_key = ll_tools_dictionary_normalize_language_key((string) $lang);
        $text = ll_tools_dictionary_normalize_import_gloss_text((string) $text, $source_aliases);
        if ($lang_key === '' || $text === '') {
            continue;
        }
        $clean[$lang_key] = $text;
    }
    return $clean;
}

/**
 * Sanitize a stored list of short imported dictionary values.
 *
 * @param mixed $value Raw list payload.
 * @return string[]
 */
function ll_tools_dictionary_sanitize_text_list($value): array {
    if (is_array($value)) {
        $raw_values = $value;
    } elseif (is_string($value)) {
        $raw_values = preg_split('/\s*(?:\|\||\r?\n)\s*/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    } else {
        $raw_values = [];
    }

    $clean = [];
    $seen = [];
    foreach ($raw_values as $raw_value) {
        if (is_array($raw_value)) {
            $raw_value = implode(' ', array_filter(array_map('strval', $raw_value)));
        }
        $text = trim(sanitize_text_field((string) $raw_value));
        $lookup = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
            ? ll_tools_dictionary_entry_normalize_lookup_value($text)
            : ll_tools_dictionary_normalize_search_text($text);
        if ($text === '' || $lookup === '' || isset($seen[$lookup])) {
            continue;
        }

        $seen[$lookup] = true;
        $clean[] = $text;
    }

    return $clean;
}

/**
 * Return the first non-empty import value from a set of possible column names.
 *
 * @param array<string|int,mixed> $row
 * @param string[]                $keys
 */
function ll_tools_dictionary_get_import_row_value(array $row, array $keys): string {
    foreach ($keys as $key) {
        if (!array_key_exists($key, $row)) {
            continue;
        }

        $value = trim(sanitize_text_field((string) $row[$key]));
        if ($value !== '') {
            return $value;
        }
    }

    return '';
}

/**
 * Return a merged text-list value from a set of possible import columns.
 *
 * @param array<string|int,mixed> $row
 * @param string[]                $keys
 * @return string[]
 */
function ll_tools_dictionary_get_import_row_text_list(array $row, array $keys): array {
    $values = [];
    foreach ($keys as $key) {
        if (!array_key_exists($key, $row)) {
            continue;
        }

        $values = array_merge($values, ll_tools_dictionary_sanitize_text_list($row[$key]));
    }

    return ll_tools_dictionary_sanitize_text_list($values);
}

/**
 * Append unique searchable terms to one prepared import row.
 */
function ll_tools_dictionary_append_import_search_terms(string $existing, string $value, array $source_aliases = []): string {
    $value = ll_tools_dictionary_normalize_import_gloss_text($value, $source_aliases);
    if ($value === '') {
        return $existing;
    }

    $segments = ll_tools_dictionary_sanitize_text_list($existing);
    $segments[] = $value;

    return implode(' | ', ll_tools_dictionary_sanitize_text_list($segments));
}

/**
 * Build a source registry update from one import row when source metadata is present.
 *
 * @param array<string|int,mixed> $row
 * @param array<string,mixed>     $prepared
 * @return array{id:string,label:string,attribution_text:string,attribution_url:string,default_dialects:string[]}|null
 */
function ll_tools_dictionary_collect_import_source_registry_update(array $row, array $prepared): ?array {
    if (
        !function_exists('ll_tools_dictionary_normalize_source_id')
        || !function_exists('ll_tools_dictionary_sanitize_dialect_list')
    ) {
        return null;
    }

    $attribution_text = ll_tools_dictionary_get_import_row_value($row, [
        'source_attribution_text',
        'source_attribution',
        'attribution_text',
    ]);
    $attribution_url = ll_tools_dictionary_get_import_row_value($row, [
        'source_attribution_url',
        'attribution_url',
    ]);
    $default_dialects = [];
    foreach (['source_default_dialects', 'source_dialects', 'default_dialects'] as $dialect_key) {
        if (array_key_exists($dialect_key, $row)) {
            $default_dialects = array_merge(
                $default_dialects,
                ll_tools_dictionary_sanitize_dialect_list($row[$dialect_key])
            );
        }
    }
    $default_dialects = ll_tools_dictionary_sanitize_dialect_list($default_dialects);

    if ($attribution_text === '' && $attribution_url === '' && empty($default_dialects)) {
        return null;
    }

    $source_id = ll_tools_dictionary_resolve_source_id(
        (string) ($prepared['source_id'] ?? ''),
        (string) ($prepared['source_dictionary'] ?? '')
    );
    $source_label = ll_tools_dictionary_resolve_source_label(
        $source_id,
        (string) ($prepared['source_dictionary'] ?? '')
    );
    if ($source_label === '') {
        $source_label = ll_tools_dictionary_get_import_row_value($row, [
            'source_label',
            'source_dictionary',
            'dictionary_source',
        ]);
    }

    if ($source_id === '' || $source_label === '') {
        return null;
    }

    return [
        'id' => $source_id,
        'label' => $source_label,
        'attribution_text' => $attribution_text,
        'attribution_url' => $attribution_url,
        'default_dialects' => $default_dialects,
    ];
}

/**
 * Merge one import source update into a pending registry update map.
 *
 * @param array<string,array{id:string,label:string,attribution_text:string,attribution_url:string,default_dialects:string[]}> $updates
 * @param array{id:string,label:string,attribution_text:string,attribution_url:string,default_dialects:string[]}             $source
 */
function ll_tools_dictionary_merge_import_source_registry_update(array &$updates, array $source): void {
    $id = ll_tools_dictionary_normalize_source_id((string) ($source['id'] ?? ''));
    if ($id === '' || trim((string) ($source['label'] ?? '')) === '') {
        return;
    }

    if (!isset($updates[$id])) {
        $updates[$id] = [
            'id' => $id,
            'label' => (string) $source['label'],
            'attribution_text' => '',
            'attribution_url' => '',
            'default_dialects' => [],
        ];
    }

    foreach (['label', 'attribution_text', 'attribution_url'] as $key) {
        $value = trim((string) ($source[$key] ?? ''));
        if ($value !== '') {
            $updates[$id][$key] = $value;
        }
    }

    $updates[$id]['default_dialects'] = ll_tools_dictionary_sanitize_dialect_list(array_merge(
        (array) ($updates[$id]['default_dialects'] ?? []),
        (array) ($source['default_dialects'] ?? [])
    ));
}

/**
 * Upsert pending import source metadata into the dictionary source registry.
 *
 * @param array<string,array{id:string,label:string,attribution_text:string,attribution_url:string,default_dialects:string[]}> $updates
 * @return array{sources_updated:int,sources_replaced:int}
 */
function ll_tools_dictionary_apply_import_source_registry_updates(array $updates): array {
    $summary = [
        'sources_updated' => 0,
        'sources_replaced' => 0,
    ];

    if (
        empty($updates)
        || !function_exists('ll_tools_get_dictionary_source_registry')
        || !function_exists('ll_tools_update_dictionary_source_registry')
        || !function_exists('ll_tools_dictionary_sanitize_source_registry')
    ) {
        return $summary;
    }

    $registry = ll_tools_get_dictionary_source_registry();
    $changed = false;

    foreach ($updates as $source_id => $source) {
        $source_id = ll_tools_dictionary_normalize_source_id((string) $source_id);
        if ($source_id === '') {
            continue;
        }

        $existing = is_array($registry[$source_id] ?? null) ? $registry[$source_id] : null;
        $candidate_label = trim((string) ($source['label'] ?? ''));
        if ($candidate_label === '' && $existing !== null) {
            $candidate_label = trim((string) ($existing['label'] ?? ''));
        }
        $candidate_attribution_text = trim((string) ($source['attribution_text'] ?? ''));
        if ($candidate_attribution_text === '' && $existing !== null) {
            $candidate_attribution_text = trim((string) ($existing['attribution_text'] ?? ''));
        }
        $candidate_attribution_url = trim((string) ($source['attribution_url'] ?? ''));
        if ($candidate_attribution_url === '' && $existing !== null) {
            $candidate_attribution_url = trim((string) ($existing['attribution_url'] ?? ''));
        }
        $candidate = [
            'id' => $source_id,
            'label' => $candidate_label,
            'attribution_text' => $candidate_attribution_text,
            'attribution_url' => $candidate_attribution_url,
            'default_dialects' => !empty($source['default_dialects'])
                ? (array) $source['default_dialects']
                : (array) ($existing['default_dialects'] ?? []),
        ];

        $sanitized = ll_tools_dictionary_sanitize_source_registry([$source_id => $candidate]);
        if (empty($sanitized[$source_id])) {
            continue;
        }
        $candidate = $sanitized[$source_id];

        if ($existing === $candidate) {
            continue;
        }

        if ($existing !== null) {
            $summary['sources_replaced']++;
        }
        $summary['sources_updated']++;
        $registry[$source_id] = $candidate;
        $changed = true;
    }

    if ($changed) {
        ll_tools_update_dictionary_source_registry($registry);
    }

    return $summary;
}

/**
 * Only accept a plain image path inside the uploads tree. Validate the raw
 * input before text sanitization can strip an encoded separator or dot.
 */
function ll_tools_dictionary_sanitize_source_scan($path): string {
    if (!is_string($path) || $path === '' || strlen($path) > 512) {
        return '';
    }

    return preg_match('~\A(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.(?:png|jpe?g|webp)\z~i', $path) ? $path : '';
}

/**
 * Sanitize one imported dictionary sense row.
 *
 * @param array<string,mixed> $sense Raw sense payload.
 * @return array<string,mixed>
 */
function ll_tools_dictionary_sanitize_sense(array $sense): array {
    $clean = [
        'definition' => '',
        'gender_number' => '',
        'entry_type' => '',
        'part_of_speech_slug' => '',
        'parent' => '',
        'needs_review' => '',
        'page_number' => '',
        'entry_lang' => '',
        'def_lang' => '',
        'search_terms' => '',
        'source_id' => '',
        'source_dictionary' => '',
        'source_row_idx' => '',
        'raw_headword' => '',
        'title_keys' => '',
        'source_entry' => '',
        'flex_morph_type' => '',
        'flex_entry_ref_type' => '',
        'flex_homograph_number' => '',
        'flex_pronunciation_note' => '',
        'flex_geographical_note' => '',
        'flex_notes' => '',
        'dialects' => [],
        'translations' => [],
        'headword_forms' => [],
        'reversal_terms' => [],
        'examples' => [],
        'example_translations' => [],
        'semantic_domains' => [],
    ];

    $source_aliases = ll_tools_dictionary_collect_import_source_aliases($sense);

    foreach ($clean as $key => $unused) {
        if (in_array($key, ['translations', 'dialects', 'headword_forms', 'reversal_terms', 'examples', 'example_translations', 'semantic_domains'], true)) {
            continue;
        }
        $clean[$key] = trim(sanitize_text_field((string) ($sense[$key] ?? '')));
    }

    foreach (['definition', 'search_terms'] as $text_key) {
        $clean[$text_key] = ll_tools_dictionary_normalize_import_gloss_text((string) $clean[$text_key], $source_aliases);
    }

    $explicit_pos_slug = sanitize_title((string) ($sense['part_of_speech_slug'] ?? $sense['pos_slug'] ?? ''));
    $clean['part_of_speech_slug'] = ll_tools_dictionary_normalize_part_of_speech_slug(
        $explicit_pos_slug,
        (string) $clean['entry_type']
    );
    $clean['source_id'] = ll_tools_dictionary_resolve_source_id((string) $clean['source_id'], (string) $clean['source_dictionary']);
    $clean['source_dictionary'] = ll_tools_dictionary_resolve_source_label((string) $clean['source_id'], (string) $clean['source_dictionary']);
    $scan = ll_tools_dictionary_sanitize_source_scan($sense['source_scan'] ?? '');
    if ($scan !== '') {
        $clean['source_scan'] = $scan;
    }
    $clean['dialects'] = ll_tools_dictionary_sanitize_dialect_list($sense['dialects'] ?? []);
    $clean['translations'] = ll_tools_dictionary_sanitize_translations_map($sense['translations'] ?? [], $source_aliases);
    $clean['headword_forms'] = ll_tools_dictionary_sanitize_text_list($sense['headword_forms'] ?? []);
    $clean['reversal_terms'] = ll_tools_dictionary_sanitize_text_list($sense['reversal_terms'] ?? []);
    $clean['examples'] = ll_tools_dictionary_sanitize_text_list($sense['examples'] ?? []);
    $clean['example_translations'] = ll_tools_dictionary_sanitize_text_list($sense['example_translations'] ?? []);
    $clean['semantic_domains'] = ll_tools_dictionary_sanitize_text_list($sense['semantic_domains'] ?? []);

    if ($clean['definition'] !== '') {
        $def_lang_key = ll_tools_dictionary_normalize_language_key((string) $clean['def_lang']);
        if ($def_lang_key !== '' && empty($clean['translations'][$def_lang_key])) {
            $clean['translations'][$def_lang_key] = $clean['definition'];
        }
    }

    return $clean;
}

/**
 * Return normalized source data for one sense.
 *
 * @param array<string,mixed> $sense Sense payload.
 * @return array{id:string,label:string,attribution_text:string,attribution_url:string,default_dialects:string[]}
 */
function ll_tools_dictionary_get_sense_source(array $sense): array {
    return ll_tools_dictionary_build_source_payload(
        (string) ($sense['source_id'] ?? ''),
        (string) ($sense['source_dictionary'] ?? '')
    );
}

/**
 * Return all normalized dialect labels attached to one sense.
 *
 * @param array<string,mixed> $sense Sense payload.
 * @return string[]
 */
function ll_tools_dictionary_get_sense_dialects(array $sense): array {
    return ll_tools_dictionary_sanitize_dialect_list($sense['dialects'] ?? []);
}

/**
 * Create a stable sense hash for de-duplication.
 *
 * @param array<string,mixed> $sense Sanitized sense.
 */
function ll_tools_dictionary_sense_hash(array $sense): string {
    $parts = [];
    foreach (['definition', 'gender_number', 'entry_type', 'part_of_speech_slug', 'parent', 'needs_review', 'page_number', 'entry_lang', 'def_lang', 'search_terms', 'source_id', 'source_dictionary', 'source_row_idx', 'raw_headword', 'title_keys', 'source_entry', 'flex_morph_type', 'flex_entry_ref_type', 'flex_homograph_number', 'flex_pronunciation_note', 'flex_geographical_note', 'flex_notes'] as $key) {
        $parts[] = ll_tools_dictionary_normalize_search_text((string) ($sense[$key] ?? ''));
    }
    foreach (ll_tools_dictionary_get_sense_dialects($sense) as $dialect) {
        $parts[] = 'dialect:' . ll_tools_dictionary_normalize_dialect_key($dialect);
    }
    foreach (['headword_forms', 'reversal_terms', 'examples', 'example_translations', 'semantic_domains'] as $key) {
        foreach (ll_tools_dictionary_sanitize_text_list($sense[$key] ?? []) as $value) {
            $parts[] = $key . ':' . ll_tools_dictionary_normalize_search_text($value);
        }
    }
    $translations = ll_tools_dictionary_sanitize_translations_map($sense['translations'] ?? []);
    ksort($translations);
    foreach ($translations as $lang => $text) {
        $parts[] = $lang . ':' . ll_tools_dictionary_normalize_search_text($text);
    }

    return md5(implode('|', $parts));
}

/**
 * Return all translations attached to a sense, including legacy definition/def_lang pairs.
 *
 * @param array<string,mixed> $sense Sense payload.
 * @return array<string,string>
 */
function ll_tools_dictionary_get_sense_translations(array $sense): array {
    return ll_tools_dictionary_sanitize_translations_map($sense['translations'] ?? []);
}

/**
 * Resolve the preferred visible text for a sense.
 *
 * @param array<string,mixed> $sense Sense payload.
 * @param array<int,string>   $preferred_languages Preferred gloss languages.
 */
function ll_tools_dictionary_get_preferred_translation_text(array $sense, array $preferred_languages = [], bool $allow_fallback = true): string {
    $translations = ll_tools_dictionary_get_sense_translations($sense);
    foreach ($preferred_languages as $language) {
        $language = ll_tools_dictionary_normalize_language_key((string) $language);
        if ($language !== '' && !empty($translations[$language])) {
            return (string) $translations[$language];
        }
    }

    $def_lang = ll_tools_dictionary_normalize_language_key((string) ($sense['def_lang'] ?? ''));
    if ($def_lang !== '' && !empty($translations[$def_lang])) {
        return (string) $translations[$def_lang];
    }

    $definition = trim((string) ($sense['definition'] ?? ''));
    if ($definition !== '') {
        return $definition;
    }

    if ($allow_fallback && !empty($translations)) {
        $first = reset($translations);
        return is_string($first) ? trim($first) : '';
    }

    return '';
}

/**
 * Render a compact label for one glossary language.
 */
function ll_tools_dictionary_get_language_label(string $language): string {
    $language = ll_tools_dictionary_normalize_language_key($language);
    if ($language === '') {
        return '';
    }

    $labels = [
        'tr' => 'TR',
        'de' => 'DE',
        'en' => 'EN',
        'zza' => 'ZZA',
        'diq' => 'DIQ',
        'kiu' => 'KIU',
    ];

    if (isset($labels[$language])) {
        return (string) $labels[$language];
    }

    return strtoupper($language);
}

/**
 * Return the translated public label for a canonical part-of-speech slug.
 */
function ll_tools_dictionary_get_part_of_speech_label(string $slug, string $fallback = ''): string {
    $slug = sanitize_title($slug);
    if ($slug === '') {
        return trim($fallback);
    }

    $labels = ll_tools_dictionary_get_canonical_part_of_speech_labels();

    if (isset($labels[$slug])) {
        return $labels[$slug];
    }

    $fallback = trim($fallback);
    return $fallback !== '' ? $fallback : $slug;
}

/**
 * Return canonical dictionary part-of-speech labels by slug.
 *
 * @return array<string,string>
 */
function ll_tools_dictionary_get_canonical_part_of_speech_labels(): array {
    return [
        'adjective' => __('Adjective', 'll-tools-text-domain'),
        'adverb' => __('Adverb', 'll-tools-text-domain'),
        'affix' => __('Affix', 'll-tools-text-domain'),
        'article' => __('Article', 'll-tools-text-domain'),
        'classifier' => __('Classifier', 'll-tools-text-domain'),
        'conjunction' => __('Conjunction', 'll-tools-text-domain'),
        'determiner' => __('Determiner', 'll-tools-text-domain'),
        'idiom' => __('Idiom', 'll-tools-text-domain'),
        'interjection' => __('Interjection', 'll-tools-text-domain'),
        'noun' => __('Noun', 'll-tools-text-domain'),
        'numeral' => __('Numeral', 'll-tools-text-domain'),
        'other' => __('Other', 'll-tools-text-domain'),
        'particle' => __('Particle', 'll-tools-text-domain'),
        'phrase' => __('Phrase', 'll-tools-text-domain'),
        'postposition' => __('Postposition', 'll-tools-text-domain'),
        'preposition' => __('Preposition', 'll-tools-text-domain'),
        'pronoun' => __('Pronoun', 'll-tools-text-domain'),
        'verb' => __('Verb', 'll-tools-text-domain'),
    ];
}

/**
 * Resolve a display label for imported dictionary part-of-speech shorthand.
 */
function ll_tools_dictionary_format_entry_type_label(string $entry_type, string $fallback = ''): string {
    $entry_type = trim((string) $entry_type);
    $fallback = trim((string) $fallback);
    if ($entry_type === '') {
        return trim($fallback);
    }

    $pos_slug = ll_tools_dictionary_resolve_pos_slug_from_entry_type($entry_type);
    if ($pos_slug !== '') {
        return ll_tools_dictionary_get_part_of_speech_label($pos_slug, $fallback !== '' ? $fallback : $entry_type);
    }

    return $entry_type;
}

/**
 * Resolve the canonical part-of-speech slug stored for a sense.
 *
 * @param array<string,mixed> $sense Sense payload.
 */
function ll_tools_dictionary_get_sense_part_of_speech_slug(array $sense): string {
    $stored = ll_tools_dictionary_normalize_part_of_speech_slug((string) ($sense['part_of_speech_slug'] ?? ''), '');
    if ($stored !== '') {
        return $stored;
    }

    return ll_tools_dictionary_resolve_pos_slug_from_entry_type((string) ($sense['entry_type'] ?? ''));
}

/**
 * Resolve the public part-of-speech label for a sense.
 *
 * @param array<string,mixed> $sense Sense payload.
 */
function ll_tools_dictionary_get_sense_part_of_speech_label(array $sense): string {
    $slug = ll_tools_dictionary_get_sense_part_of_speech_slug($sense);
    if ($slug === '') {
        return '';
    }

    return ll_tools_dictionary_get_part_of_speech_label($slug, (string) ($sense['entry_type'] ?? ''));
}

/**
 * Return the active UI locale for dictionary payloads that include translated labels.
 */
function ll_tools_dictionary_get_ui_locale_cache_key(): string {
    $locale = function_exists('determine_locale') ? (string) determine_locale() : '';
    if ($locale === '' && function_exists('get_locale')) {
        $locale = (string) get_locale();
    }
    if (function_exists('ll_tools_normalize_switcher_locale_code')) {
        $locale = (string) ll_tools_normalize_switcher_locale_code($locale);
    }

    return $locale !== '' ? $locale : 'en_US';
}

/**
 * Return sanitized structured senses for a dictionary entry.
 *
 * @return array<int,array<string,mixed>>
 */
function ll_tools_get_dictionary_entry_senses($entry_id): array {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0) {
        return [];
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $post_type = get_post_type($entry_id);
    if (
        ll_tools_dictionary_browser_capture_query_error('entry_senses_post') instanceof WP_Error
        || $post_type !== 'll_dictionary_entry'
    ) {
        return [];
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $raw = get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, true);
    if (ll_tools_dictionary_browser_capture_query_error('entry_senses_meta') instanceof WP_Error) {
        return [];
    }
    $senses = [];

    if (is_array($raw)) {
        foreach ($raw as $sense) {
            if (!is_array($sense)) {
                continue;
            }
            $clean = ll_tools_dictionary_sanitize_sense($sense);
            $has_content = false;
            foreach ($clean as $key => $value) {
                if ($key === 'translations' || $key === 'dialects') {
                    if (!empty($value) && is_array($value)) {
                        $has_content = true;
                        break;
                    }
                    continue;
                }
                if ($value !== '') {
                    $has_content = true;
                    break;
                }
            }
            if ($has_content) {
                $senses[] = $clean;
            }
        }
    }

    if (!empty($senses)) {
        return $senses;
    }

    $fallback_definition = trim((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, true));
    if ($fallback_definition === '') {
        $fallback_definition = trim(wp_strip_all_tags((string) get_post_field('post_content', $entry_id)));
    }

    $fallback = ll_tools_dictionary_sanitize_sense([
        'definition' => $fallback_definition,
        'gender_number' => (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_GENDER_META_KEY, true),
        'entry_type' => (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TYPE_META_KEY, true),
        'parent' => (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_PARENT_META_KEY, true),
        'needs_review' => (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_REVIEW_META_KEY, true),
        'page_number' => (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_PAGE_META_KEY, true),
        'entry_lang' => (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_ENTRY_LANG_META_KEY, true),
        'def_lang' => (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_DEF_LANG_META_KEY, true),
    ]);

    foreach ($fallback as $key => $value) {
        if ($key === 'translations') {
            if (!empty($value)) {
                return [$fallback];
            }
            continue;
        }
        if ($value !== '') {
            return [$fallback];
        }
    }

    return [];
}

/**
 * Collect unique source payloads used by a senses list.
 *
 * @param array<int,array<string,mixed>> $senses Senses list.
 * @return array<int,array{id:string,label:string,attribution_text:string,attribution_url:string,default_dialects:string[]}>
 */
function ll_tools_dictionary_collect_sources(array $senses): array {
    $sources = [];
    foreach ($senses as $sense) {
        if (!is_array($sense)) {
            continue;
        }

        $source = ll_tools_dictionary_get_sense_source($sense);
        $label = trim((string) ($source['label'] ?? ''));
        $key = trim((string) ($source['id'] ?? ''));
        if ($label === '' && $key === '') {
            continue;
        }

        $lookup = $key !== '' ? $key : ll_tools_dictionary_normalize_dialect_key($label);
        if ($lookup === '' || isset($sources[$lookup])) {
            continue;
        }
        $sources[$lookup] = $source;
    }

    uasort($sources, static function (array $left, array $right): int {
        $left_label = (string) ($left['label'] ?? '');
        $right_label = (string) ($right['label'] ?? '');

        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left_label, $right_label)
            : strnatcasecmp($left_label, $right_label);
    });

    return array_values($sources);
}

/**
 * Collect unique dialect labels used by a senses list.
 *
 * @param array<int,array<string,mixed>> $senses Senses list.
 * @return string[]
 */
function ll_tools_dictionary_collect_dialects(array $senses): array {
    $dialects = [];
    foreach ($senses as $sense) {
        if (!is_array($sense)) {
            continue;
        }

        foreach (ll_tools_dictionary_get_sense_dialects($sense) as $dialect) {
            $key = ll_tools_dictionary_normalize_dialect_key($dialect);
            if ($key === '' || isset($dialects[$key])) {
                continue;
            }
            $dialects[$key] = $dialect;
        }
    }

    $labels = array_values($dialects);
    usort($labels, static function (string $left, string $right): int {
        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left, $right)
            : strnatcasecmp($left, $right);
    });

    return $labels;
}

/**
 * Determine whether one wordset's display label matches a dialect list.
 *
 * @param int      $wordset_id Wordset ID.
 * @param string[] $dialects   Dialect labels.
 */
function ll_tools_dictionary_wordset_matches_dialect_labels(int $wordset_id, array $dialects): bool {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0 || empty($dialects)) {
        return false;
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $term = get_term($wordset_id, 'wordset');
    if (ll_tools_dictionary_browser_capture_query_error('wordset_dialect_term', $term) instanceof WP_Error) {
        return false;
    }
    if (!($term instanceof WP_Term) || is_wp_error($term)) {
        return false;
    }

    $lookup_keys = [];
    foreach ([(string) $term->name, (string) $term->slug] as $candidate) {
        $candidate_key = ll_tools_dictionary_normalize_dialect_key(str_replace('-', ' ', trim($candidate)));
        if ($candidate_key !== '') {
            $lookup_keys[$candidate_key] = true;
        }
    }

    if (empty($lookup_keys)) {
        return false;
    }

    foreach ($dialects as $dialect) {
        $dialect_key = ll_tools_dictionary_normalize_dialect_key($dialect);
        if ($dialect_key !== '' && isset($lookup_keys[$dialect_key])) {
            return true;
        }
    }

    return false;
}

/**
 * Determine whether one dictionary entry should appear in a wordset-scoped dictionary view.
 */
function ll_tools_dictionary_entry_matches_wordset_context(int $entry_id, int $wordset_id): bool {
    $entry_id = (int) $entry_id;
    $wordset_id = (int) $wordset_id;
    if ($entry_id <= 0 || $wordset_id <= 0) {
        return true;
    }

    $scope_index = '';
    if (defined('LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY')) {
        ll_tools_dictionary_browser_prepare_source_read();
        $scope_index = (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY, true);
        if (ll_tools_dictionary_browser_capture_query_error('entry_wordset_scope_meta') instanceof WP_Error) {
            ll_tools_dictionary_clear_failed_postmeta_prime([$entry_id]);
            return false;
        }
    }
    if ($scope_index !== '' && strpos($scope_index, '|' . $wordset_id . '|') !== false) {
        return true;
    }

    if ($scope_index === '') {
        ll_tools_dictionary_browser_prepare_source_read();
        $scope_wordset_ids = ll_tools_get_dictionary_entry_scope_wordset_ids($entry_id);
        if (ll_tools_dictionary_browser_capture_query_error('entry_wordset_scope') instanceof WP_Error) {
            ll_tools_dictionary_clear_failed_postmeta_prime([$entry_id]);
            return false;
        }
        if (in_array($wordset_id, $scope_wordset_ids, true)) {
            return true;
        }
    }

    $matches_dialect = ll_tools_dictionary_wordset_matches_dialect_labels(
        $wordset_id,
        ll_tools_dictionary_collect_dialects(ll_tools_get_dictionary_entry_senses($entry_id))
    );
    return ll_tools_dictionary_browser_get_query_error() instanceof WP_Error ? false : $matches_dialect;
}

/**
 * Return whether a dictionary entry has a raw WordPress post password.
 *
 * Public dictionary output must never depend on the request's post-password
 * cookie because anonymous HTML and AJAX payloads are shared between visitors.
 */
function ll_tools_dictionary_entry_has_password(int $entry_id): bool {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0) {
        return false;
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $post = get_post($entry_id);
    if (ll_tools_dictionary_browser_capture_query_error('entry_visibility_post') instanceof WP_Error) {
        return true;
    }

    return $post instanceof WP_Post && (string) $post->post_password !== '';
}

/**
 * Return whether the current user has explicit staff edit access to an entry.
 */
function ll_tools_dictionary_current_user_can_edit_protected_entry(int $entry_id): bool {
    return $entry_id > 0
        && is_user_logged_in()
        && current_user_can('view_ll_tools')
        && current_user_can('edit_post', $entry_id);
}

/**
 * Return whether this private staff response may include protected candidates.
 */
function ll_tools_dictionary_current_user_can_query_protected_entries(): bool {
    return is_user_logged_in() && current_user_can('view_ll_tools');
}

function ll_tools_dictionary_current_user_can_view_entry(int $entry_id): bool {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0) {
        return false;
    }

    if (
        ll_tools_dictionary_entry_has_password($entry_id)
        && !ll_tools_dictionary_current_user_can_edit_protected_entry($entry_id)
    ) {
        return false;
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $explicit_wordset_id = function_exists('ll_tools_get_dictionary_entry_explicit_wordset_id')
        ? (int) ll_tools_get_dictionary_entry_explicit_wordset_id($entry_id)
        : (int) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY, true);
    if (ll_tools_dictionary_browser_capture_query_error('entry_visibility_wordset') instanceof WP_Error) {
        ll_tools_dictionary_clear_failed_postmeta_prime([$entry_id]);
        return false;
    }
    if ($explicit_wordset_id <= 0 || !function_exists('ll_tools_user_can_view_wordset')) {
        return true;
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $can_view = ll_tools_user_can_view_wordset($explicit_wordset_id, (int) get_current_user_id());
    return ll_tools_dictionary_browser_capture_query_error('entry_visibility_access') instanceof WP_Error
        ? false
        : (bool) $can_view;
}

function ll_tools_dictionary_viewer_cache_key(): string {
    return is_user_logged_in() ? 'user_' . (int) get_current_user_id() : 'anon';
}

/**
 * Determine whether one dictionary entry contains a matching source filter.
 */
function ll_tools_dictionary_normalize_source_filter_ids($source_filter): array {
    $raw_filters = [];
    if (is_array($source_filter)) {
        $raw_filters = $source_filter;
    } elseif (is_string($source_filter)) {
        $raw_filters = preg_split('/[\s,|]+/', $source_filter, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    } elseif (is_scalar($source_filter)) {
        $raw_filters = [(string) $source_filter];
    }

    $source_ids = [];
    foreach ($raw_filters as $raw_filter) {
        $source_id = ll_tools_dictionary_normalize_source_id((string) $raw_filter);
        if ($source_id !== '' && !in_array($source_id, $source_ids, true)) {
            $source_ids[] = $source_id;
        }
    }

    return $source_ids;
}

/**
 * Normalize one or more selected part-of-speech filter slugs.
 */
function ll_tools_dictionary_normalize_pos_filter_slugs($pos_filter): array {
    $raw_filters = [];
    if (is_array($pos_filter)) {
        $raw_filters = $pos_filter;
    } elseif (is_string($pos_filter)) {
        $raw_filters = preg_split('/[\s,|]+/', $pos_filter, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    } elseif (is_scalar($pos_filter)) {
        $raw_filters = [(string) $pos_filter];
    }

    $pos_slugs = [];
    foreach ($raw_filters as $raw_filter) {
        foreach (explode('_', (string) $raw_filter) as $raw_slug) {
            $pos_slug = sanitize_title((string) $raw_slug);
            if ($pos_slug !== '' && $pos_slug !== 'all' && !in_array($pos_slug, $pos_slugs, true)) {
                $pos_slugs[] = $pos_slug;
            }
        }
    }

    return $pos_slugs;
}

/**
 * Determine whether one stored source id/label satisfies one selected source filter id.
 */
function ll_tools_dictionary_source_identifier_matches_filter(string $source_identifier, string $source_filter_id): bool {
    $source_identifier = ll_tools_dictionary_normalize_source_id($source_identifier);
    $source_filter_id = ll_tools_dictionary_normalize_source_id($source_filter_id);
    if ($source_identifier === '' || $source_filter_id === '') {
        return false;
    }

    if ($source_identifier === $source_filter_id) {
        return true;
    }

    $filter_pattern = '/(?:^|-)' . preg_quote($source_filter_id, '/') . '(?:-|$)/';
    if (preg_match($filter_pattern, $source_identifier) === 1) {
        return true;
    }

    if (strlen($source_identifier) < 4 || in_array($source_identifier, ['dictionary', 'sozluk', 'soezluk', 'kirmancki', 'zazaca', 'turkce'], true)) {
        return false;
    }

    $identifier_pattern = '/(?:^|-)' . preg_quote($source_identifier, '/') . '(?:-|$)/';
    return preg_match($identifier_pattern, $source_filter_id) === 1;
}

/**
 * Build source search-index terms broad enough for aliases, then let the PHP
 * source matcher remove false positives after the bounded candidate query.
 *
 * @param string[] $source_filter_ids Normalized selected source IDs.
 * @return string[]
 */
function ll_tools_dictionary_get_source_filter_search_terms(array $source_filter_ids): array {
    $terms = [];
    $seen = [];
    $ignored_tokens = ['dictionary', 'sozluk', 'soezluk', 'kirmancki', 'zazaca', 'turkce'];

    $register = static function (string $value) use (&$terms, &$seen, $ignored_tokens): void {
        $value = trim((string) $value);
        if ($value === '') {
            return;
        }

        $candidates = [$value];
        $source_id = ll_tools_dictionary_normalize_source_id($value);
        if ($source_id !== '') {
            $candidates[] = $source_id;
            $candidates[] = str_replace('-', ' ', $source_id);
            foreach (preg_split('/-+/', $source_id, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                $token = trim((string) $token);
                if (strlen($token) < 4 || in_array($token, $ignored_tokens, true)) {
                    continue;
                }
                $candidates[] = $token;
            }
        }

        foreach ($candidates as $candidate) {
            $term = ll_tools_dictionary_normalize_search_text((string) $candidate);
            if ($term === '' || isset($seen[$term])) {
                continue;
            }

            $seen[$term] = true;
            $terms[] = $term;
        }
    };

    $registry = function_exists('ll_tools_get_dictionary_source_registry')
        ? ll_tools_get_dictionary_source_registry()
        : [];

    foreach ($source_filter_ids as $source_filter_id) {
        $source_filter_id = ll_tools_dictionary_normalize_source_id((string) $source_filter_id);
        if ($source_filter_id === '') {
            continue;
        }

        $register($source_filter_id);

        foreach ((array) $registry as $source) {
            if (!is_array($source)) {
                continue;
            }

            $registry_id = ll_tools_dictionary_normalize_source_id((string) ($source['id'] ?? ''));
            $registry_label = trim((string) ($source['label'] ?? ''));
            $registry_label_id = ll_tools_dictionary_normalize_source_id($registry_label);
            if (
                ($registry_id !== '' && ll_tools_dictionary_source_identifier_matches_filter($registry_id, $source_filter_id))
                || ($registry_label_id !== '' && ll_tools_dictionary_source_identifier_matches_filter($registry_label_id, $source_filter_id))
            ) {
                $register($registry_id);
                $register($registry_label);
            }
        }
    }

    return $terms;
}

/**
 * Determine whether one dictionary entry contains a matching source filter.
 *
 * @param string|string[] $source_filter
 */
function ll_tools_dictionary_entry_matches_source_filter(int $entry_id, $source_filter): bool {
    $entry_id = (int) $entry_id;
    $source_filter_ids = ll_tools_dictionary_normalize_source_filter_ids($source_filter);
    if ($entry_id <= 0 || empty($source_filter_ids)) {
        return true;
    }

    $senses = ll_tools_get_dictionary_entry_senses($entry_id);
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return false;
    }
    foreach (ll_tools_dictionary_collect_sources($senses) as $source) {
        $source_id = ll_tools_dictionary_normalize_source_id((string) ($source['id'] ?? ''));
        $source_label_id = ll_tools_dictionary_normalize_source_id((string) ($source['label'] ?? ''));
        foreach ($source_filter_ids as $source_filter_id) {
            if (
                ll_tools_dictionary_source_identifier_matches_filter($source_id, $source_filter_id)
                || ll_tools_dictionary_source_identifier_matches_filter($source_label_id, $source_filter_id)
            ) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Return the source filter that should affect displayed entry data.
 *
 * Multi-source filtering is still an entry-discovery filter. Only a single
 * selected source can safely de-merge a shared entry's visible sense payload.
 *
 * @param string|string[] $source_filter
 * @return string[]
 */
function ll_tools_dictionary_get_single_source_display_filter($source_filter): array {
    $source_filter_ids = function_exists('ll_tools_dictionary_shortcode_resolve_source_ids_from_request')
        ? ll_tools_dictionary_shortcode_resolve_source_ids_from_request(['ll_dictionary_source' => $source_filter])
        : ll_tools_dictionary_normalize_source_filter_ids($source_filter);

    return count($source_filter_ids) === 1 ? $source_filter_ids : [];
}

/**
 * Determine whether one stored sense belongs to a selected source filter.
 *
 * @param array<string,mixed> $sense
 * @param string|string[]     $source_filter
 */
function ll_tools_dictionary_sense_matches_source_filter(array $sense, $source_filter): bool {
    $source_filter_ids = ll_tools_dictionary_normalize_source_filter_ids($source_filter);
    if (empty($source_filter_ids)) {
        return true;
    }

    $source = ll_tools_dictionary_get_sense_source($sense);
    $source_id = ll_tools_dictionary_normalize_source_id((string) ($source['id'] ?? ''));
    $source_label_id = ll_tools_dictionary_normalize_source_id((string) ($source['label'] ?? ''));

    foreach ($source_filter_ids as $source_filter_id) {
        if (
            ll_tools_dictionary_source_identifier_matches_filter($source_id, $source_filter_id)
            || ll_tools_dictionary_source_identifier_matches_filter($source_label_id, $source_filter_id)
        ) {
            return true;
        }
    }

    return false;
}

/**
 * Keep only senses that belong to the selected source filter.
 *
 * @param array<int,array<string,mixed>> $senses
 * @param string|string[]                $source_filter
 * @return array<int,array<string,mixed>>
 */
function ll_tools_dictionary_filter_senses_by_source_filter(array $senses, $source_filter): array {
    $source_filter_ids = ll_tools_dictionary_normalize_source_filter_ids($source_filter);
    if (empty($source_filter_ids)) {
        return array_values(array_filter($senses, 'is_array'));
    }

    return array_values(array_filter($senses, static function ($sense) use ($source_filter_ids): bool {
        return is_array($sense) && ll_tools_dictionary_sense_matches_source_filter($sense, $source_filter_ids);
    }));
}

/**
 * Determine whether one dictionary entry contains a matching dialect filter.
 */
function ll_tools_dictionary_entry_matches_dialect_filter(int $entry_id, string $dialect_filter): bool {
    $entry_id = (int) $entry_id;
    $dialect_filter = ll_tools_dictionary_normalize_dialect_key($dialect_filter);
    if ($entry_id <= 0 || $dialect_filter === '') {
        return true;
    }

    $senses = ll_tools_get_dictionary_entry_senses($entry_id);
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return false;
    }
    foreach (ll_tools_dictionary_collect_dialects($senses) as $dialect) {
        if (ll_tools_dictionary_normalize_dialect_key($dialect) === $dialect_filter) {
            return true;
        }
    }

    return false;
}

/**
 * Merge structured senses without duplicating identical rows.
 *
 * @param array<int,array<string,mixed>> $existing Existing senses.
 * @param array<int,array<string,mixed>> $incoming Incoming senses.
 * @return array<int,array<string,mixed>>
 */
function ll_tools_dictionary_merge_senses(array $existing, array $incoming): array {
    $merged = [];
    $seen = [];

    foreach (array_merge($existing, $incoming) as $sense) {
        if (!is_array($sense)) {
            continue;
        }
        $clean = ll_tools_dictionary_sanitize_sense($sense);
        $hash = ll_tools_dictionary_sense_hash($clean);
        if (isset($seen[$hash])) {
            // A new clipping updates the same row without becoming part of its identity.
            if (isset($clean['source_scan'])) {
                $merged[$seen[$hash]]['source_scan'] = $clean['source_scan'];
            }
            continue;
        }
        $seen[$hash] = count($merged);
        $merged[] = $clean;
    }

    return $merged;
}

/**
 * Build a short translation summary from senses.
 *
 * @param array<int,array<string,mixed>> $senses Senses list.
 */
function ll_tools_dictionary_build_translation_summary(array $senses, string $fallback = '', array $preferred_languages = []): string {
    $definitions = [];
    $seen = [];

    foreach ($senses as $sense) {
        $definition = ll_tools_dictionary_get_preferred_translation_text((array) $sense, $preferred_languages, true);
        if ($definition === '') {
            continue;
        }
        $key = ll_tools_dictionary_entry_normalize_lookup_value($definition);
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $definitions[] = $definition;
        if (count($definitions) >= 3) {
            break;
        }
    }

    if (!empty($definitions)) {
        return implode('; ', $definitions);
    }

    return trim((string) $fallback);
}

/**
 * Build plain post content from structured senses.
 *
 * @param array<int,array<string,mixed>> $senses Senses list.
 */
function ll_tools_dictionary_build_post_content_from_senses(array $senses, array $preferred_languages = []): string {
    $lines = [];
    $seen = [];

    foreach ($senses as $sense) {
        $definition = ll_tools_dictionary_get_preferred_translation_text((array) $sense, $preferred_languages, true);
        if ($definition === '') {
            continue;
        }

        $extras = [];
        $entry_type = trim((string) ($sense['entry_type'] ?? ''));
        $pos_label = ll_tools_dictionary_get_sense_part_of_speech_label((array) $sense);
        $gender = trim((string) ($sense['gender_number'] ?? ''));
        $parent = trim((string) ($sense['parent'] ?? ''));
        $page_number = trim((string) ($sense['page_number'] ?? ''));

        if ($pos_label !== '') {
            $extras[] = $pos_label;
        } elseif ($entry_type !== '') {
            $extras[] = $entry_type;
        }
        if ($gender !== '') {
            $extras[] = $gender;
        }
        if ($parent !== '') {
            /* translators: %s: parent dictionary headword. */
            $extras[] = sprintf(__('Parent: %s', 'll-tools-text-domain'), $parent);
        }
        if ($page_number !== '') {
            /* translators: %s: source page number. */
            $extras[] = sprintf(__('Page %s', 'll-tools-text-domain'), $page_number);
        }

        $line = $definition;
        if (!empty($extras)) {
            $line .= ' (' . implode(', ', $extras) . ')';
        }

        $key = ll_tools_dictionary_entry_normalize_lookup_value($line);
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $lines[] = $line;
    }

    return implode("\n\n", $lines);
}

/**
 * Build a normalized full-text search index string.
 *
 * @param array<int,array<string,mixed>> $senses Senses list.
 */
function ll_tools_dictionary_build_search_index(string $title, string $translation, string $content, array $senses): string {
    $parts = [$title, $translation, $content];

    foreach ($senses as $sense) {
        foreach (['definition', 'gender_number', 'entry_type', 'part_of_speech_slug', 'parent', 'page_number', 'entry_lang', 'def_lang', 'search_terms', 'source_id', 'source_dictionary', 'source_row_idx', 'raw_headword', 'title_keys', 'source_entry', 'flex_morph_type', 'flex_entry_ref_type', 'flex_homograph_number', 'flex_pronunciation_note', 'flex_geographical_note', 'flex_notes'] as $key) {
            $value = trim((string) ($sense[$key] ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }
        foreach (['headword_forms', 'reversal_terms', 'semantic_domains'] as $key) {
            foreach (ll_tools_dictionary_sanitize_text_list($sense[$key] ?? []) as $value) {
                if ($value !== '') {
                    $parts[] = $value;
                }
            }
        }
        foreach (ll_tools_dictionary_get_sense_dialects((array) $sense) as $dialect) {
            if ($dialect !== '') {
                $parts[] = $dialect;
            }
        }
        foreach (ll_tools_dictionary_get_sense_translations((array) $sense) as $lang => $text) {
            if ($text === '') {
                continue;
            }
            $parts[] = $lang;
            $parts[] = $text;
        }
    }

    return ll_tools_dictionary_normalize_search_text(implode(' ', $parts));
}

/**
 * Keep dictionary search meta in sync after save/import.
 */
function ll_tools_dictionary_refresh_entry_search_meta($post_id, $post = null, $update = false): void {
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return;
    }
    if ($post instanceof WP_Post && $post->post_type !== 'll_dictionary_entry') {
        return;
    }
    if (!($post instanceof WP_Post) && get_post_type($post_id) !== 'll_dictionary_entry') {
        return;
    }
    if (wp_is_post_revision($post_id)) {
        return;
    }

    $title = trim((string) get_the_title($post_id));
    $content = trim(wp_strip_all_tags((string) get_post_field('post_content', $post_id)));
    $senses = ll_tools_get_dictionary_entry_senses($post_id);
    $stored_translation = trim((string) get_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, true));
    $resolved_translation = ll_tools_dictionary_build_translation_summary($senses, $stored_translation);

    if ($resolved_translation !== '') {
        update_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, $resolved_translation);
    } elseif ($stored_translation !== '') {
        delete_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY);
    }

    if (!empty($senses)) {
        update_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, $senses);
    } else {
        delete_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY);
    }

    $lookup_title = ll_tools_dictionary_entry_normalize_lookup_value($title);
    $lookup_translation = ll_tools_dictionary_entry_normalize_lookup_value($resolved_translation);
    $search_index = ll_tools_dictionary_build_search_index($title, $resolved_translation, $content, $senses);

    if ($lookup_title !== '') {
        update_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY, $lookup_title);
    } else {
        delete_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY);
    }

    if ($lookup_translation !== '') {
        update_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TRANSLATION_META_KEY, $lookup_translation);
    } else {
        delete_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TRANSLATION_META_KEY);
    }

    if ($search_index !== '') {
        update_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY, $search_index);
    } else {
        delete_post_meta($post_id, LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY);
    }
}
add_action('save_post_ll_dictionary_entry', 'll_tools_dictionary_refresh_entry_search_meta', 50, 3);

/**
 * Determine whether one entry matches the exact-title lookup scope rules.
 */
function ll_tools_dictionary_entry_matches_exact_title_scope(int $entry_id, int $wordset_id): bool {
    $entry_id = (int) $entry_id;
    if ($entry_id <= 0) {
        return false;
    }

    $wordset_id = max(0, (int) $wordset_id);
    $explicit_wordset_id = function_exists('ll_tools_get_dictionary_entry_explicit_wordset_id')
        ? (int) ll_tools_get_dictionary_entry_explicit_wordset_id($entry_id)
        : (int) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY, true);

    if ($wordset_id > 0) {
        return $explicit_wordset_id === $wordset_id;
    }

    return $explicit_wordset_id <= 0;
}

/**
 * Find candidate dictionary entry IDs by normalized lookup title.
 *
 * @param string[] $statuses Allowed post statuses.
 * @return int[]
 */
function ll_tools_dictionary_find_entry_ids_by_lookup_title(string $lookup, array $statuses): array {
    global $wpdb;

    $lookup = trim((string) $lookup);
    if ($lookup === '' || empty($statuses)) {
        return [];
    }

    $status_placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
    $params = array_merge([
        LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY,
        $lookup,
    ], $statuses);

    $sql = "
        SELECT DISTINCT pm.post_id
        FROM {$wpdb->postmeta} pm
        INNER JOIN {$wpdb->posts} p
                ON p.ID = pm.post_id
        WHERE pm.meta_key = %s
          AND pm.meta_value = %s
          AND p.post_type = 'll_dictionary_entry'
          AND p.post_status IN ({$status_placeholders})
    ";

    $ids = array_values(array_filter(array_map('intval', (array) $wpdb->get_col($wpdb->prepare($sql, $params)))));
    sort($ids, SORT_NUMERIC);

    return array_values(array_unique($ids));
}

/**
 * Fallback exact-title lookup for legacy entries missing lookup meta.
 *
 * @param string[] $statuses Allowed post statuses.
 * @return int[]
 */
function ll_tools_dictionary_find_entry_ids_by_exact_post_title(string $title, array $statuses): array {
    global $wpdb;

    $title = trim((string) $title);
    if ($title === '' || empty($statuses)) {
        return [];
    }

    $status_placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
    $params = array_merge($statuses, [$title]);
    $sql = "
        SELECT ID
        FROM {$wpdb->posts}
        WHERE post_type = 'll_dictionary_entry'
          AND post_status IN ({$status_placeholders})
          AND post_title = %s
        LIMIT 50
    ";

    $ids = array_values(array_filter(array_map('intval', (array) $wpdb->get_col($wpdb->prepare($sql, $params)))));
    sort($ids, SORT_NUMERIC);

    return array_values(array_unique($ids));
}

/**
 * Backfill lookup meta for legacy exact-title matches so future lookups stay on indexed meta.
 *
 * @param int[] $entry_ids Candidate entry IDs.
 */
function ll_tools_dictionary_backfill_lookup_title_meta(array $entry_ids): void {
    $entry_ids = array_values(array_unique(array_filter(array_map('intval', $entry_ids), static function (int $entry_id): bool {
        return $entry_id > 0;
    })));
    if (empty($entry_ids)) {
        return;
    }

    update_postmeta_cache($entry_ids);

    foreach ($entry_ids as $entry_id) {
        if (get_post_type($entry_id) !== 'll_dictionary_entry') {
            continue;
        }

        $stored_lookup = trim((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY, true));
        if ($stored_lookup !== '') {
            continue;
        }

        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
    }
}

/**
 * Choose the best exact-title lookup match from candidate IDs.
 *
 * @param int[]  $candidate_ids Candidate entry IDs.
 * @param string $lookup        Normalized title lookup value.
 */
function ll_tools_dictionary_select_entry_id_for_exact_title(array $candidate_ids, string $lookup, int $wordset_id = 0): int {
    $candidate_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_ids), static function (int $entry_id): bool {
        return $entry_id > 0;
    })));
    if (empty($candidate_ids)) {
        return 0;
    }

    sort($candidate_ids, SORT_NUMERIC);
    update_postmeta_cache($candidate_ids);

    foreach ($candidate_ids as $entry_id) {
        if (get_post_type($entry_id) !== 'll_dictionary_entry') {
            continue;
        }

        $candidate_lookup = trim((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY, true));
        if ($candidate_lookup === '') {
            $candidate_lookup = ll_tools_dictionary_entry_normalize_lookup_value((string) get_the_title($entry_id));
        }

        if ($candidate_lookup !== $lookup) {
            continue;
        }

        if (!ll_tools_dictionary_entry_matches_exact_title_scope($entry_id, $wordset_id)) {
            continue;
        }

        return $entry_id;
    }

    return 0;
}

/**
 * Resolve existing dictionary entries for a batch of imported headwords.
 *
 * @param string[] $titles Dictionary entry titles.
 * @return array<string,int> Map of normalized lookup title to entry id, or 0 when none exists.
 */
function ll_tools_dictionary_preload_entry_ids_by_titles(array $titles, int $wordset_id = 0): array {
    global $wpdb;

    $lookup_to_titles = [];
    foreach ($titles as $title) {
        $title = trim((string) $title);
        if ($title === '') {
            continue;
        }

        $lookup = ll_tools_dictionary_entry_normalize_lookup_value($title);
        if ($lookup === '') {
            continue;
        }

        if (!isset($lookup_to_titles[$lookup])) {
            $lookup_to_titles[$lookup] = [];
        }
        $lookup_to_titles[$lookup][] = $title;
    }

    if (empty($lookup_to_titles)) {
        return [];
    }

    $statuses = ['publish', 'draft', 'pending', 'private', 'future'];
    $entry_ids_by_lookup = array_fill_keys(array_keys($lookup_to_titles), 0);
    $candidate_ids_by_lookup = [];
    $lookups = array_keys($lookup_to_titles);
    $lookup_placeholders = implode(', ', array_fill(0, count($lookups), '%s'));
    $status_placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
    $params = array_merge([
        LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY,
    ], $lookups, $statuses);
    $sql = "
        SELECT pm.meta_value AS lookup_title, pm.post_id
        FROM {$wpdb->postmeta} pm
        INNER JOIN {$wpdb->posts} p
                ON p.ID = pm.post_id
        WHERE pm.meta_key = %s
          AND pm.meta_value IN ({$lookup_placeholders})
          AND p.post_type = 'll_dictionary_entry'
          AND p.post_status IN ({$status_placeholders})
        ORDER BY pm.post_id ASC
    ";

    foreach ((array) $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) as $row) {
        $lookup = trim((string) ($row['lookup_title'] ?? ''));
        $entry_id = (int) ($row['post_id'] ?? 0);
        if ($lookup === '' || $entry_id <= 0 || !array_key_exists($lookup, $entry_ids_by_lookup)) {
            continue;
        }

        if (!isset($candidate_ids_by_lookup[$lookup])) {
            $candidate_ids_by_lookup[$lookup] = [];
        }
        $candidate_ids_by_lookup[$lookup][] = $entry_id;
    }

    $candidate_ids = [];
    foreach ($candidate_ids_by_lookup as $ids) {
        $candidate_ids = array_merge($candidate_ids, (array) $ids);
    }
    $candidate_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_ids))));
    if (!empty($candidate_ids)) {
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($candidate_ids, false, false);
        }
        update_postmeta_cache($candidate_ids);
    }

    foreach ($candidate_ids_by_lookup as $lookup => $ids) {
        $entry_ids_by_lookup[$lookup] = ll_tools_dictionary_select_entry_id_for_exact_title((array) $ids, (string) $lookup, $wordset_id);
    }

    $unresolved_lookups = array_keys(array_filter($entry_ids_by_lookup, static function (int $entry_id): bool {
        return $entry_id <= 0;
    }));
    if (empty($unresolved_lookups)) {
        return $entry_ids_by_lookup;
    }

    $exact_titles = [];
    foreach ($unresolved_lookups as $lookup) {
        foreach ((array) ($lookup_to_titles[$lookup] ?? []) as $title) {
            $exact_titles[$title] = true;
        }
    }

    if (empty($exact_titles)) {
        return $entry_ids_by_lookup;
    }

    $titles = array_keys($exact_titles);
    $title_placeholders = implode(', ', array_fill(0, count($titles), '%s'));
    $params = array_merge($statuses, $titles);
    $sql = "
        SELECT ID, post_title
        FROM {$wpdb->posts}
        WHERE post_type = 'll_dictionary_entry'
          AND post_status IN ({$status_placeholders})
          AND post_title IN ({$title_placeholders})
        ORDER BY ID ASC
    ";

    $legacy_candidate_ids_by_lookup = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) as $row) {
        $entry_id = (int) ($row['ID'] ?? 0);
        $lookup = ll_tools_dictionary_entry_normalize_lookup_value((string) ($row['post_title'] ?? ''));
        if ($entry_id <= 0 || $lookup === '' || !in_array($lookup, $unresolved_lookups, true)) {
            continue;
        }

        if (!isset($legacy_candidate_ids_by_lookup[$lookup])) {
            $legacy_candidate_ids_by_lookup[$lookup] = [];
        }
        $legacy_candidate_ids_by_lookup[$lookup][] = $entry_id;
    }

    $legacy_candidate_ids = [];
    foreach ($legacy_candidate_ids_by_lookup as $ids) {
        $legacy_candidate_ids = array_merge($legacy_candidate_ids, (array) $ids);
    }
    $legacy_candidate_ids = array_values(array_unique(array_filter(array_map('intval', $legacy_candidate_ids))));
    if (!empty($legacy_candidate_ids)) {
        ll_tools_dictionary_backfill_lookup_title_meta($legacy_candidate_ids);
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($legacy_candidate_ids, false, false);
        }
        update_postmeta_cache($legacy_candidate_ids);
    }

    foreach ($legacy_candidate_ids_by_lookup as $lookup => $ids) {
        $entry_ids_by_lookup[$lookup] = ll_tools_dictionary_select_entry_id_for_exact_title((array) $ids, (string) $lookup, $wordset_id);
    }

    return $entry_ids_by_lookup;
}

/**
 * Return the canonical part-of-speech slug for imported shorthand text.
 */
function ll_tools_dictionary_normalize_part_of_speech_slug(string $raw_slug = '', string $entry_type = ''): string {
    $map = [
        'n' => 'noun',
        'noun' => 'noun',
        'v' => 'verb',
        'verb' => 'verb',
        'adj' => 'adjective',
        'adjective' => 'adjective',
        'adv' => 'adverb',
        'adverb' => 'adverb',
        'pron' => 'pronoun',
        'pronoun' => 'pronoun',
        'pn' => 'pronoun',
        'zm' => 'pronoun',
        'interj' => 'interjection',
        'interjection' => 'interjection',
        'prep' => 'preposition',
        'preposition' => 'preposition',
        'postp' => 'postposition',
        'postposition' => 'postposition',
        'arka-ed' => 'postposition',
        'arka-edat' => 'postposition',
        'conj' => 'conjunction',
        'conjunction' => 'conjunction',
        'particle' => 'particle',
        'ptcl' => 'particle',
        'prt' => 'particle',
        'v-prt' => 'particle',
        'f-ilgeci' => 'particle',
    ];

    $candidates = [];
    $raw_slug = sanitize_title($raw_slug);
    if ($raw_slug !== '') {
        $candidates[] = $raw_slug;
    }

    $entry_type = trim((string) $entry_type);
    if ($entry_type !== '') {
        $candidates[] = sanitize_title($entry_type);
    }
    foreach (preg_split('/\s*(?:\|\||[;,\/])\s*/', $entry_type) ?: [] as $token) {
        $token = sanitize_title((string) $token);
        if ($token !== '') {
            $candidates[] = $token;
        }
    }
    $candidates = array_values(array_unique(array_filter($candidates)));

    foreach ($candidates as $candidate) {
        $normalized = $candidate;
        if (isset($map[$normalized])) {
            $normalized = $map[$normalized];
        } else {
            $tokenized = '-' . $normalized . '-';
            if (preg_match('/(?:^|-)interj(?:-|$)/', $normalized) || strpos($tokenized, '-unl-') !== false) {
                $normalized = 'interjection';
            } elseif (preg_match('/(?:^|-)adv(?:-|$)/', $normalized) || strpos($tokenized, '-zf-') !== false) {
                $normalized = 'adverb';
            } elseif (preg_match('/(?:^|-)adj(?:-|$)/', $normalized) || preg_match('/(?:^|-)s(?:-|$)/', $normalized)) {
                $normalized = 'adjective';
            } elseif (preg_match('/(?:^|-)pron(?:-|$)/', $normalized)) {
                $normalized = 'pronoun';
            } elseif (preg_match('/(?:^|-)conj(?:-|$)/', $normalized)) {
                $normalized = 'conjunction';
            } elseif (preg_match('/(?:^|-)postp(?:-|$)/', $normalized)) {
                $normalized = 'postposition';
            } elseif (
                preg_match('/(?:^|-)verb(?:-|$)/', $normalized)
                || preg_match('/(?:^|-)(?:i|t)-v(?:-|$)/', $normalized)
                || strpos($tokenized, '-gcs-f-') !== false
                || strpos($tokenized, '-gcl-f-') !== false
            ) {
                $normalized = 'verb';
            } elseif (
                preg_match('/(?:^|-)noun(?:-|$)/', $normalized)
                || preg_match('/(?:^|-)n(?:-|$)/', $normalized)
                || preg_match('/(?:^|-)n-(?:m|f|pl)(?:-|$)/', $normalized)
                || strpos($tokenized, '-is-') !== false
                || strpos($tokenized, '-oz-') !== false
            ) {
                $normalized = 'noun';
            }
        }

        if (array_key_exists($normalized, ll_tools_dictionary_get_canonical_part_of_speech_labels())) {
            return $normalized;
        }

        if (taxonomy_exists('part_of_speech')) {
            $term = get_term_by('slug', $normalized, 'part_of_speech');
            if ($term && !is_wp_error($term)) {
                return (string) $term->slug;
            }
        }
    }

    if ($entry_type !== '' && taxonomy_exists('part_of_speech')) {
        $term = get_term_by('name', $entry_type, 'part_of_speech');
        if ($term && !is_wp_error($term)) {
            return (string) $term->slug;
        }
    }

    return '';
}

/**
 * Resolve a part-of-speech slug from imported entry-type text.
 */
function ll_tools_dictionary_resolve_pos_slug_from_entry_type(string $entry_type): string {
    return ll_tools_dictionary_normalize_part_of_speech_slug('', $entry_type);
}

/**
 * Resolve one supported import-language suffix from a TSV header token.
 */
function ll_tools_dictionary_resolve_import_translation_language(string $value): string {
    $value = trim((string) $value, " \t\n\r\0\x0B_-");
    if ($value === '') {
        return '';
    }

    if (function_exists('ll_tools_resolve_language_code_from_label')) {
        $resolved = (string) ll_tools_resolve_language_code_from_label($value, 'lower');
        if (preg_match('/^[a-z]{2,3}$/', $resolved) === 1) {
            return $resolved;
        }
    }

    $normalized = ll_tools_dictionary_normalize_language_key($value);
    if (preg_match('/^[a-z]{2,3}$/', $normalized) === 1) {
        return $normalized;
    }

    return '';
}

/**
 * Collect any per-language translation columns from an import row.
 *
 * @param array<string|int,mixed> $row Raw import row.
 * @return array<string,string>
 */
function ll_tools_dictionary_collect_row_translations(array $row, array $source_aliases = []): array {
    $translations = [];

    if (isset($row['translations']) && is_array($row['translations'])) {
        foreach ($row['translations'] as $language => $text) {
            $language_key = ll_tools_dictionary_normalize_language_key((string) $language);
            $text = trim(sanitize_text_field((string) $text));
            if ($language_key === '' || $text === '' || isset($translations[$language_key])) {
                continue;
            }
            $translations[$language_key] = $text;
        }
    }

    foreach ($row as $key => $value) {
        if (!is_string($key)) {
            continue;
        }

        $column = strtolower(trim($key));
        $language = '';
        if (strpos($column, 'definition_full_') === 0) {
            $language = substr($column, strlen('definition_full_'));
        } elseif (strpos($column, 'gloss_full_') === 0) {
            $language = substr($column, strlen('gloss_full_'));
        } elseif (strpos($column, 'definition_') === 0) {
            $language = substr($column, strlen('definition_'));
        } elseif (strpos($column, 'gloss_') === 0) {
            $language = substr($column, strlen('gloss_'));
        } elseif (strpos($column, 'translation_') === 0) {
            $language = substr($column, strlen('translation_'));
        } elseif (strpos($column, 'meaning_') === 0) {
            $language = substr($column, strlen('meaning_'));
        } elseif (strpos($column, 'reversal_') === 0) {
            $language = substr($column, strlen('reversal_'));
        }

        $language_key = ll_tools_dictionary_resolve_import_translation_language($language);
        $text = ll_tools_dictionary_normalize_import_gloss_text((string) $value, $source_aliases);
        if ($language_key === '' || $text === '' || isset($translations[$language_key])) {
            continue;
        }

        $translations[$language_key] = $text;
    }

    return ll_tools_dictionary_sanitize_translations_map($translations, $source_aliases);
}

/**
 * Collect any dialect columns from an import row.
 *
 * @param array<string|int,mixed> $row Raw import row.
 * @return string[]
 */
function ll_tools_dictionary_collect_row_dialects(array $row): array {
    $dialects = [];

    if (isset($row['dialects'])) {
        $dialects = ll_tools_dictionary_sanitize_dialect_list($row['dialects']);
    }

    if (empty($dialects) && isset($row['dialect'])) {
        $dialects = ll_tools_dictionary_sanitize_dialect_list($row['dialect']);
    }

    return $dialects;
}

/**
 * Return an explicitly provided boolean flag from one import row.
 *
 * Blank values are treated as absent so optional TSV columns do not clear
 * existing metadata unless they contain an explicit false-like value.
 *
 * @param array<string|int,mixed> $row
 * @param string[]                $keys
 */
function ll_tools_dictionary_get_import_row_optional_bool(array $row, array $keys): ?bool {
    foreach ($keys as $key) {
        if (!array_key_exists($key, $row)) {
            continue;
        }

        $value = $row[$key];
        if (is_array($value)) {
            continue;
        }

        if (function_exists('ll_tools_dictionary_sanitize_optional_boolean_flag')) {
            return ll_tools_dictionary_sanitize_optional_boolean_flag($value);
        }

        $normalized = strtolower(trim(sanitize_text_field((string) $value)));
        if ($normalized === '') {
            return null;
        }

        return in_array($normalized, ['1', 'true', 'yes', 'y', 'on'], true);
    }

    return null;
}

/**
 * Normalize one import row.
 *
 * @param array<string|int,mixed> $row Raw import row.
 * @param array<string,mixed>     $defaults Default values.
 * @return array<string,mixed>
 */
function ll_tools_dictionary_prepare_import_row(array $row, array $defaults = []): array {
    $prepared = [
        'entry' => '',
        'definition' => '',
        'gender_number' => '',
        'entry_type' => '',
        'part_of_speech_slug' => '',
        'parent' => '',
        'needs_review' => '',
        'page_number' => '',
        'entry_lang' => '',
        'def_lang' => '',
        'search_terms' => '',
        'source_id' => '',
        'source_dictionary' => '',
        'source_row_idx' => '',
        'raw_headword' => '',
        'title_keys' => '',
        'source_entry' => '',
        'flex_morph_type' => '',
        'flex_entry_ref_type' => '',
        'flex_homograph_number' => '',
        'flex_pronunciation_note' => '',
        'flex_geographical_note' => '',
        'flex_notes' => '',
        'dialects' => [],
        'translations' => [],
        'headword_forms' => [],
        'reversal_terms' => [],
        'examples' => [],
        'example_translations' => [],
        'semantic_domains' => [],
        'translation_is_ai' => null,
    ];

    $source_aliases = ll_tools_dictionary_collect_import_source_aliases($row);
    $raw_definition = ll_tools_dictionary_normalize_import_gloss_text((string) ($row['definition'] ?? $row['gloss'] ?? $row[1] ?? ''), $source_aliases);

    $prepared['entry'] = ll_tools_dictionary_get_import_row_value($row, ['entry', 'headword_zza', 'headword', 'lexeme', 'lexeme_form', 'citation_form']);
    if ($prepared['entry'] === '' && isset($row[0])) {
        $prepared['entry'] = trim(sanitize_text_field((string) $row[0]));
    }
    $prepared['definition'] = $raw_definition;
    $prepared['gender_number'] = trim(sanitize_text_field((string) ($row['gender_number'] ?? $row[2] ?? '')));
    $prepared['entry_type'] = ll_tools_dictionary_get_import_row_value($row, ['entry_type', 'part_of_speech_abbr_tr', 'part_of_speech_tr', 'part_of_speech', 'pos', 'grammatical_info']);
    if ($prepared['entry_type'] === '' && isset($row[3])) {
        $prepared['entry_type'] = trim(sanitize_text_field((string) $row[3]));
    }
    $prepared['part_of_speech_slug'] = ll_tools_dictionary_normalize_part_of_speech_slug(
        ll_tools_dictionary_get_import_row_value($row, ['part_of_speech_slug', 'pos_slug']),
        (string) $prepared['entry_type']
    );
    $prepared['parent'] = ll_tools_dictionary_get_import_row_value($row, ['parent', 'parent_zza', 'component_headwords']);
    if ($prepared['parent'] === '' && isset($row[4])) {
        $prepared['parent'] = trim(sanitize_text_field((string) $row[4]));
    }
    $prepared['needs_review'] = trim(sanitize_text_field((string) ($row['needs_review'] ?? $row[5] ?? '')));
    $prepared['page_number'] = trim(sanitize_text_field((string) ($row['page_number'] ?? $row[6] ?? '')));
    $prepared['entry_lang'] = trim(sanitize_text_field((string) ($row['entry_lang'] ?? $defaults['entry_lang'] ?? '')));
    $prepared['def_lang'] = trim(sanitize_text_field((string) ($row['def_lang'] ?? $defaults['def_lang'] ?? '')));
    $prepared['search_terms'] = ll_tools_dictionary_normalize_import_gloss_text((string) ($row['search_terms'] ?? ''), $source_aliases);
    $prepared['source_id'] = trim(sanitize_text_field((string) ($row['source_id'] ?? '')));
    $prepared['source_dictionary'] = trim(sanitize_text_field((string) ($row['source_dictionary'] ?? '')));
    $prepared['source_scan'] = ll_tools_dictionary_sanitize_source_scan($row['source_scan'] ?? '');
    $prepared['source_row_idx'] = ll_tools_dictionary_get_import_row_value($row, ['source_row_idx', 'sense_guid']);
    if ($prepared['source_row_idx'] === '') {
        $entry_guid = ll_tools_dictionary_get_import_row_value($row, ['entry_guid']);
        if ($entry_guid !== '') {
            $prepared['source_row_idx'] = $entry_guid;
        }
    } elseif (!empty($row['entry_guid'])) {
        $entry_guid = trim(sanitize_text_field((string) $row['entry_guid']));
        if ($entry_guid !== '' && strpos($prepared['source_row_idx'], $entry_guid) === false) {
            $prepared['source_row_idx'] = $entry_guid . ':' . $prepared['source_row_idx'];
        }
    }
    $prepared['raw_headword'] = ll_tools_dictionary_get_import_row_value($row, ['raw_headword', 'all_forms_zza', 'headword_zza']);
    $prepared['title_keys'] = ll_tools_dictionary_get_import_row_value($row, ['title_keys', 'all_forms_zza']);
    $prepared['source_entry'] = ll_tools_dictionary_get_import_row_value($row, ['source_entry']);
    $prepared['flex_morph_type'] = ll_tools_dictionary_get_import_row_value($row, ['flex_morph_type', 'morph_type']);
    $prepared['flex_entry_ref_type'] = ll_tools_dictionary_get_import_row_value($row, ['flex_entry_ref_type', 'entry_ref_type']);
    $prepared['flex_homograph_number'] = ll_tools_dictionary_get_import_row_value($row, ['flex_homograph_number', 'homograph_number']);
    $prepared['flex_pronunciation_note'] = implode(' | ', ll_tools_dictionary_get_import_row_text_list($row, ['flex_pronunciation_note', 'pronunciation_note', 'pronunciation_note1']));
    $prepared['flex_geographical_note'] = implode(' | ', ll_tools_dictionary_get_import_row_text_list($row, ['flex_geographical_note', 'geographical_note', 'geographical_note1']));
    $prepared['flex_notes'] = ll_tools_dictionary_get_import_row_value($row, ['flex_notes', 'jep_notes']);
    $prepared['dialects'] = ll_tools_dictionary_collect_row_dialects($row);
    $prepared['headword_forms'] = ll_tools_dictionary_get_import_row_text_list($row, ['headword_forms', 'all_forms_zza']);
    $prepared['reversal_terms'] = ll_tools_dictionary_get_import_row_text_list($row, ['reversal_terms', 'reversal_tr', 'reversal_en']);
    $prepared['examples'] = ll_tools_dictionary_get_import_row_text_list($row, ['examples', 'examples_zza', 'example_zza']);
    $prepared['example_translations'] = ll_tools_dictionary_get_import_row_text_list($row, ['example_translations', 'example_translations_tr', 'examples_translation_tr']);
    $prepared['semantic_domains'] = ll_tools_dictionary_get_import_row_text_list($row, ['semantic_domains', 'semantic_domain']);
    $prepared['translation_is_ai'] = ll_tools_dictionary_get_import_row_optional_bool($row, [
        'translation_is_ai',
        'translation_ai',
        'ai_translation',
        'is_ai_translation',
        'll_dictionary_entry_translation_is_ai',
    ]);

    $prepared['source_id'] = ll_tools_dictionary_resolve_source_id($prepared['source_id'], $prepared['source_dictionary']);
    $prepared['source_dictionary'] = ll_tools_dictionary_resolve_source_label($prepared['source_id'], $prepared['source_dictionary']);
    if (empty($prepared['dialects'])) {
        $prepared['dialects'] = ll_tools_dictionary_get_source_default_dialects($prepared['source_id'], $prepared['source_dictionary']);
    }

    if ($raw_definition !== '') {
        if ($prepared['search_terms'] === '') {
            $prepared['search_terms'] = $raw_definition;
        } elseif (ll_tools_dictionary_normalize_search_text($prepared['search_terms']) !== ll_tools_dictionary_normalize_search_text($raw_definition)) {
            $prepared['search_terms'] .= ' | ' . $raw_definition;
        }
    }

    foreach ([
        $prepared['raw_headword'],
        $prepared['title_keys'],
        $prepared['source_entry'],
        $prepared['flex_morph_type'],
        $prepared['flex_entry_ref_type'],
        $prepared['flex_pronunciation_note'],
        $prepared['flex_geographical_note'],
        $prepared['flex_notes'],
        implode(' | ', $prepared['headword_forms']),
        implode(' | ', $prepared['reversal_terms']),
        implode(' | ', $prepared['semantic_domains']),
    ] as $search_candidate) {
        $prepared['search_terms'] = ll_tools_dictionary_append_import_search_terms($prepared['search_terms'], (string) $search_candidate, $source_aliases);
    }

    $translations = ll_tools_dictionary_collect_row_translations($row, $source_aliases);
    $def_lang_key = ll_tools_dictionary_normalize_language_key($prepared['def_lang']);
    if ($raw_definition !== '' && $def_lang_key !== '' && empty($translations[$def_lang_key])) {
        $translations[$def_lang_key] = $raw_definition;
    }

    $prepared['translations'] = ll_tools_dictionary_sanitize_translations_map($translations, $source_aliases);
    if (!empty($prepared['translations'])) {
        $prepared['definition'] = ll_tools_dictionary_get_preferred_translation_text([
            'definition' => $raw_definition,
            'def_lang' => $prepared['def_lang'],
            'translations' => $prepared['translations'],
        ], $def_lang_key !== '' ? [$def_lang_key] : [], true);

        if ($prepared['def_lang'] === '') {
            $first_language = array_key_first($prepared['translations']);
            if (is_string($first_language) && $first_language !== '') {
                $prepared['def_lang'] = $first_language;
            }
        }
    }

    return $prepared;
}

/**
 * Find one dictionary entry by exact title within an optional word set.
 */
function ll_tools_dictionary_find_entry_by_title(string $title, int $wordset_id = 0): int {
    static $request_cache = [];

    $title = trim((string) $title);
    if ($title === '') {
        return 0;
    }

    $lookup = ll_tools_dictionary_entry_normalize_lookup_value($title);
    if ($lookup === '') {
        return 0;
    }

    $statuses = ['publish', 'draft', 'pending', 'private', 'future'];
    $cache_args = [
        'title' => $lookup,
        'wordset_id' => max(0, $wordset_id),
        'statuses' => $statuses,
    ];
    $cached = ll_tools_dictionary_browser_get_cached_payload('find_entry_by_title', $cache_args, $request_cache);
    if (is_int($cached) || is_numeric($cached)) {
        return (int) $cached;
    }

    $candidate_ids = ll_tools_dictionary_find_entry_ids_by_lookup_title($lookup, $statuses);
    if (empty($candidate_ids)) {
        $candidate_ids = ll_tools_dictionary_find_entry_ids_by_exact_post_title($title, $statuses);
        if (!empty($candidate_ids)) {
            ll_tools_dictionary_backfill_lookup_title_meta($candidate_ids);
        }
    }

    return (int) ll_tools_dictionary_browser_store_cached_payload(
        'find_entry_by_title',
        $cache_args,
        ll_tools_dictionary_select_entry_id_for_exact_title($candidate_ids, $lookup, $wordset_id),
        10 * MINUTE_IN_SECONDS,
        $request_cache
    );
}

/**
 * Return the first non-empty value from a senses list.
 *
 * @param array<int,array<string,string>> $senses Senses list.
 */
function ll_tools_dictionary_get_primary_sense_value(array $senses, string $field): string {
    foreach ($senses as $sense) {
        $value = trim((string) ($sense[$field] ?? ''));
        if ($value !== '') {
            return $value;
        }
    }

    return '';
}

/**
 * Return the first canonical part-of-speech slug from a senses list.
 *
 * @param array<int,array<string,mixed>> $senses Senses list.
 */
function ll_tools_dictionary_get_primary_sense_part_of_speech_slug(array $senses): string {
    foreach ($senses as $sense) {
        if (!is_array($sense)) {
            continue;
        }

        $slug = ll_tools_dictionary_get_sense_part_of_speech_slug($sense);
        if ($slug !== '') {
            return $slug;
        }
    }

    return '';
}

/**
 * Backfill canonical POS metadata into existing structured dictionary senses.
 *
 * @return array{processed:int,updated:int,last_id:int,complete:bool,version:int}
 */
function ll_tools_dictionary_backfill_sense_part_of_speech_metadata(int $limit = 200): array {
    global $wpdb;

    $result = [
        'processed' => 0,
        'updated' => 0,
        'last_id' => max(0, (int) get_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_CURSOR_OPTION, 0)),
        'complete' => false,
        'version' => LL_TOOLS_DICTIONARY_SENSE_POS_META_TARGET_VERSION,
    ];

    if (!($wpdb instanceof wpdb)) {
        return $result;
    }

    $limit = max(1, min(1000, (int) $limit));
    $cursor = max(0, (int) get_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_CURSOR_OPTION, 0));
    $entry_ids = array_values(array_filter(array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
        "SELECT ID
         FROM {$wpdb->posts}
         WHERE post_type = %s
           AND ID > %d
         ORDER BY ID ASC
         LIMIT %d",
        'll_dictionary_entry',
        $cursor,
        $limit
    )))));

    if (empty($entry_ids)) {
        update_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_VERSION_OPTION, LL_TOOLS_DICTIONARY_SENSE_POS_META_TARGET_VERSION, false);
        delete_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_CURSOR_OPTION);
        $result['complete'] = true;
        return $result;
    }

    $changed_any = false;
    foreach ($entry_ids as $entry_id) {
        $entry_id = (int) $entry_id;
        $result['processed']++;
        $result['last_id'] = $entry_id;

        $raw_senses = get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, true);
        $senses = [];
        if (is_array($raw_senses)) {
            foreach ($raw_senses as $sense) {
                if (is_array($sense)) {
                    $senses[] = ll_tools_dictionary_sanitize_sense($sense);
                }
            }
        }
        if (empty($senses)) {
            $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        }
        if (empty($senses)) {
            continue;
        }

        $entry_changed = false;
        if (maybe_serialize($raw_senses) !== maybe_serialize($senses)) {
            update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, $senses);
            $entry_changed = true;
        }

        $primary_pos_slug = ll_tools_dictionary_get_primary_sense_part_of_speech_slug($senses);
        $stored_pos_slug = sanitize_title((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, true));
        if ($primary_pos_slug !== '' && $primary_pos_slug !== $stored_pos_slug) {
            update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, $primary_pos_slug);
            $entry_changed = true;
        }

        if ($entry_changed) {
            ll_tools_dictionary_refresh_entry_search_meta($entry_id);
            $result['updated']++;
            $changed_any = true;
        }
    }

    update_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_CURSOR_OPTION, $result['last_id'], false);
    if (count($entry_ids) < $limit) {
        update_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_VERSION_OPTION, LL_TOOLS_DICTIONARY_SENSE_POS_META_TARGET_VERSION, false);
        delete_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_CURSOR_OPTION);
        $result['complete'] = true;
    }

    if ($changed_any && function_exists('ll_tools_bump_dictionary_browser_cache_version')) {
        ll_tools_bump_dictionary_browser_cache_version();
    }

    return $result;
}

/**
 * Run one bounded dictionary POS metadata backfill batch from admin requests.
 */
function ll_tools_dictionary_maybe_backfill_sense_part_of_speech_metadata(): void {
    if ((int) get_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_VERSION_OPTION, 0) >= LL_TOOLS_DICTIONARY_SENSE_POS_META_TARGET_VERSION) {
        return;
    }

    if (!function_exists('current_user_can') || !current_user_can('view_ll_tools')) {
        return;
    }

    ll_tools_dictionary_backfill_sense_part_of_speech_metadata();
}
add_action('admin_init', 'll_tools_dictionary_maybe_backfill_sense_part_of_speech_metadata', 30);

/**
 * Temporarily suspend expensive dictionary-entry save hooks during imports.
 *
 * @return array<int,array{tag:string,callback:string,priority:int,args:int}>
 */
function ll_tools_dictionary_suspend_entry_save_side_effect_hooks(): array {
    $hooks = [
        ['tag' => 'save_post_ll_dictionary_entry', 'callback' => 'll_tools_dictionary_refresh_entry_search_meta', 'priority' => 50, 'args' => 3],
        ['tag' => 'save_post_ll_dictionary_entry', 'callback' => 'll_tools_dictionary_entry_refresh_scope_on_save', 'priority' => 55, 'args' => 1],
        ['tag' => 'save_post_ll_dictionary_entry', 'callback' => 'll_tools_dictionary_sync_lookup_rows_on_save', 'priority' => 60, 'args' => 3],
        ['tag' => 'save_post_ll_dictionary_entry', 'callback' => 'll_tools_dictionary_browser_invalidate_on_post_save', 'priority' => 60, 'args' => 2],
    ];
    $removed_hooks = [];

    foreach ($hooks as $hook) {
        if (!function_exists($hook['callback']) || !has_action($hook['tag'], $hook['callback'])) {
            continue;
        }

        remove_action($hook['tag'], $hook['callback'], $hook['priority']);
        $removed_hooks[] = $hook;
    }

    return $removed_hooks;
}

/**
 * Restore dictionary-entry save hooks previously removed for imports.
 *
 * @param array<int,array{tag:string,callback:string,priority:int,args:int}> $removed_hooks
 */
function ll_tools_dictionary_restore_entry_save_side_effect_hooks(array $removed_hooks): void {
    foreach ($removed_hooks as $hook) {
        if (!is_array($hook) || empty($hook['tag']) || empty($hook['callback']) || !function_exists((string) $hook['callback'])) {
            continue;
        }

        add_action(
            (string) $hook['tag'],
            (string) $hook['callback'],
            (int) ($hook['priority'] ?? 10),
            (int) ($hook['args'] ?? 1)
        );
    }
}

/**
 * Create or update one dictionary entry from grouped import rows.
 *
 * @param array<int,array<string,mixed>>  $rows Grouped prepared rows.
 * @param array<string,mixed>             $options Import options.
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_dictionary_upsert_entry_from_rows(array $rows, array $options = []) {
    $title = trim((string) (($rows[0]['entry'] ?? '') ?: ''));
    if ($title === '') {
        return new WP_Error('ll_tools_dictionary_missing_title', __('Dictionary entry title cannot be empty.', 'll-tools-text-domain'));
    }

    $wordset_id = max(0, (int) ($options['wordset_id'] ?? 0));
    $replace_existing_senses = !empty($options['replace_existing_senses']);
    $entry_id = max(0, (int) ($options['entry_id'] ?? 0));
    if ($entry_id <= 0 && empty($options['skip_entry_lookup'])) {
        $entry_id = ll_tools_dictionary_find_entry_by_title($title, $wordset_id);
    }
    if (
        $entry_id > 0
        && (
            (function_exists('ll_tools_is_dictionary_entry_id') && !ll_tools_is_dictionary_entry_id($entry_id))
            || (!function_exists('ll_tools_is_dictionary_entry_id') && get_post_type($entry_id) !== 'll_dictionary_entry')
        )
    ) {
        $entry_id = 0;
    }

    $existing_senses = [];
    if ($entry_id > 0 && !$replace_existing_senses) {
        $existing_senses = ll_tools_get_dictionary_entry_senses($entry_id);
    }

    $preferred_languages = [];
    foreach ((array) ($options['preferred_languages'] ?? []) as $language) {
        $language_key = ll_tools_dictionary_normalize_language_key((string) $language);
        if ($language_key === '' || in_array($language_key, $preferred_languages, true)) {
            continue;
        }
        $preferred_languages[] = $language_key;
    }

    $has_explicit_translation_ai_flag = false;
    $translation_is_ai = false;
    foreach ($rows as $row) {
        if (!is_array($row) || !array_key_exists('translation_is_ai', $row) || $row['translation_is_ai'] === null) {
            continue;
        }

        $has_explicit_translation_ai_flag = true;
        if (!empty($row['translation_is_ai'])) {
            $translation_is_ai = true;
        }
    }

    $incoming_senses = [];
    foreach ($rows as $row) {
        $sense = ll_tools_dictionary_sanitize_sense([
            'definition' => (string) ($row['definition'] ?? ''),
            'gender_number' => (string) ($row['gender_number'] ?? ''),
            'entry_type' => (string) ($row['entry_type'] ?? ''),
            'part_of_speech_slug' => (string) ($row['part_of_speech_slug'] ?? ''),
            'parent' => (string) ($row['parent'] ?? ''),
            'needs_review' => (string) ($row['needs_review'] ?? ''),
            'page_number' => (string) ($row['page_number'] ?? ''),
            'entry_lang' => (string) ($row['entry_lang'] ?? ''),
            'def_lang' => (string) ($row['def_lang'] ?? ''),
            'search_terms' => (string) ($row['search_terms'] ?? ''),
            'source_id' => (string) ($row['source_id'] ?? ''),
            'source_dictionary' => (string) ($row['source_dictionary'] ?? ''),
            'source_scan' => $row['source_scan'] ?? '',
            'source_row_idx' => (string) ($row['source_row_idx'] ?? ''),
            'raw_headword' => (string) ($row['raw_headword'] ?? ''),
            'title_keys' => (string) ($row['title_keys'] ?? ''),
            'source_entry' => (string) ($row['source_entry'] ?? ''),
            'flex_morph_type' => (string) ($row['flex_morph_type'] ?? ''),
            'flex_entry_ref_type' => (string) ($row['flex_entry_ref_type'] ?? ''),
            'flex_homograph_number' => (string) ($row['flex_homograph_number'] ?? ''),
            'flex_pronunciation_note' => (string) ($row['flex_pronunciation_note'] ?? ''),
            'flex_geographical_note' => (string) ($row['flex_geographical_note'] ?? ''),
            'flex_notes' => (string) ($row['flex_notes'] ?? ''),
            'dialects' => $row['dialects'] ?? [],
            'translations' => $row['translations'] ?? [],
            'headword_forms' => $row['headword_forms'] ?? [],
            'reversal_terms' => $row['reversal_terms'] ?? [],
            'examples' => $row['examples'] ?? [],
            'example_translations' => $row['example_translations'] ?? [],
            'semantic_domains' => $row['semantic_domains'] ?? [],
        ]);
        $incoming_senses[] = $sense;
    }

    $merged_senses = ll_tools_dictionary_merge_senses($existing_senses, $incoming_senses);
    $content = ll_tools_dictionary_build_post_content_from_senses($merged_senses, $preferred_languages);
    $translation = ll_tools_dictionary_build_translation_summary(
        $merged_senses,
        ($entry_id > 0 ? (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, true) : ''),
        $preferred_languages
    );

    $postarr = [
        'post_type' => 'll_dictionary_entry',
        'post_title' => $title,
        'post_status' => 'publish',
        'post_content' => $content,
    ];
    if ($entry_id > 0) {
        $postarr['ID'] = $entry_id;
    }

    $removed_hooks = ll_tools_dictionary_suspend_entry_save_side_effect_hooks();
    try {
        $saved_entry_id = wp_insert_post($postarr, true);
    } finally {
        ll_tools_dictionary_restore_entry_save_side_effect_hooks($removed_hooks);
    }
    if (is_wp_error($saved_entry_id) || (int) $saved_entry_id <= 0) {
        return new WP_Error(
            'll_tools_dictionary_entry_save_failed',
            is_wp_error($saved_entry_id)
                ? $saved_entry_id->get_error_message()
                : __('Unable to save dictionary entry.', 'll-tools-text-domain')
        );
    }

    $saved_entry_id = (int) $saved_entry_id;
    if (function_exists('ll_tools_get_dictionary_entry_import_key')) {
        ll_tools_get_dictionary_entry_import_key($saved_entry_id, true);
    }
    update_post_meta($saved_entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, $merged_senses);

    if ($translation !== '') {
        update_post_meta($saved_entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, $translation);
    } else {
        delete_post_meta($saved_entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY);
    }

    if ($has_explicit_translation_ai_flag && function_exists('ll_tools_update_dictionary_entry_translation_ai_flag')) {
        ll_tools_update_dictionary_entry_translation_ai_flag($saved_entry_id, $translation_is_ai);
    }

    if ($wordset_id > 0) {
        update_post_meta($saved_entry_id, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY, $wordset_id);
    }

    $primary_entry_type = ll_tools_dictionary_get_primary_sense_value($merged_senses, 'entry_type');
    $primary_page_number = ll_tools_dictionary_get_primary_sense_value($merged_senses, 'page_number');
    $primary_parent = ll_tools_dictionary_get_primary_sense_value($merged_senses, 'parent');
    $primary_gender = ll_tools_dictionary_get_primary_sense_value($merged_senses, 'gender_number');
    $primary_entry_lang = ll_tools_dictionary_get_primary_sense_value($merged_senses, 'entry_lang');
    $primary_def_lang = ll_tools_dictionary_get_primary_sense_value($merged_senses, 'def_lang');
    $primary_review = ll_tools_dictionary_get_primary_sense_value($merged_senses, 'needs_review');
    $pos_slug = ll_tools_dictionary_get_primary_sense_part_of_speech_slug($merged_senses);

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
            update_post_meta($saved_entry_id, $meta_key, $value);
        } elseif ($replace_existing_senses) {
            delete_post_meta($saved_entry_id, $meta_key);
        }
    }

    ll_tools_dictionary_refresh_entry_search_meta($saved_entry_id);
    if (function_exists('ll_tools_refresh_dictionary_entry_wordset_scope_meta')) {
        ll_tools_refresh_dictionary_entry_wordset_scope_meta($saved_entry_id);
    }
    if (function_exists('ll_tools_dictionary_sync_lookup_rows_for_entry') && empty($options['defer_lookup_sync'])) {
        ll_tools_dictionary_sync_lookup_rows_for_entry(
            $saved_entry_id,
            empty($options['defer_cache_invalidation'])
        );
    } elseif (empty($options['defer_cache_invalidation']) && function_exists('ll_tools_bump_dictionary_browser_cache_version')) {
        ll_tools_bump_dictionary_browser_cache_version();
    }

    return [
        'entry_id' => $saved_entry_id,
        'entry_title' => $title,
        'created' => ($entry_id <= 0),
        'updated' => ($entry_id > 0),
        'sense_count' => count($merged_senses),
    ];
}

/**
 * Group raw dictionary import rows into prepared headword buckets.
 *
 * @param array<int,array<string|int,mixed>> $rows Raw rows.
 * @param array<string,mixed>                $options Import options.
 * @return array{grouped_rows:array<int,array<int,array<string,mixed>>>,summary:array<string,mixed>}
 */
function ll_tools_dictionary_group_import_rows(array $rows, array $options = []): array {
    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }

    $defaults = [
        'entry_lang' => trim(sanitize_text_field((string) ($options['entry_lang'] ?? ''))),
        'def_lang' => trim(sanitize_text_field((string) ($options['def_lang'] ?? ''))),
    ];

    $summary = [
        'rows_total' => count($rows),
        'rows_grouped' => 0,
        'rows_skipped_empty' => 0,
        'entries_created' => 0,
        'entries_updated' => 0,
        'entry_ids' => [],
        'errors' => [],
    ];

    $grouped_rows = [];
    $source_registry_updates = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            $summary['rows_skipped_empty']++;
            continue;
        }

        $prepared = ll_tools_dictionary_prepare_import_row($row, $defaults);
        if ($prepared['entry'] === '') {
            $summary['rows_skipped_empty']++;
            continue;
        }

        $group_key = max(0, (int) ($options['wordset_id'] ?? 0))
            . '|'
            . ll_tools_dictionary_entry_normalize_lookup_value($prepared['entry']);
        if (!isset($grouped_rows[$group_key])) {
            $grouped_rows[$group_key] = [];
        }
        $grouped_rows[$group_key][] = $prepared;

        $source_registry_update = ll_tools_dictionary_collect_import_source_registry_update($row, $prepared);
        if (is_array($source_registry_update)) {
            ll_tools_dictionary_merge_import_source_registry_update($source_registry_updates, $source_registry_update);
        }
    }

    $summary['rows_grouped'] = count($grouped_rows);
    $summary = array_merge(
        $summary,
        ll_tools_dictionary_apply_import_source_registry_updates($source_registry_updates)
    );

    return [
        'grouped_rows' => array_values($grouped_rows),
        'summary' => $summary,
    ];
}

/**
 * Import prepared headword groups into ll_dictionary_entry posts.
 *
 * @param array<int,array<int,array<string,mixed>>> $grouped_rows Grouped prepared rows.
 * @param array<string,mixed>                       $options Import options.
 * @return array<string,mixed>
 */
function ll_tools_dictionary_apply_grouped_import_rows(array $grouped_rows, array $options = []): array {
    $summary = [
        'entries_created' => 0,
        'entries_updated' => 0,
        'entry_ids' => [],
        'errors' => [],
    ];
    $touched_entries = 0;
    $wordset_id = max(0, (int) ($options['wordset_id'] ?? 0));
    $entry_ids_by_lookup = [];

    if (empty($options['disable_batch_title_lookup'])) {
        $titles = [];
        foreach ($grouped_rows as $group_rows) {
            if (!is_array($group_rows) || empty($group_rows)) {
                continue;
            }

            $title = trim((string) (($group_rows[0]['entry'] ?? '') ?: ''));
            if ($title !== '') {
                $titles[] = $title;
            }
        }

        $entry_ids_by_lookup = ll_tools_dictionary_preload_entry_ids_by_titles($titles, $wordset_id);
    }

    foreach ($grouped_rows as $group_rows) {
        if (!is_array($group_rows) || empty($group_rows)) {
            continue;
        }

        $group_options = $options;
        if (!isset($group_options['entry_id']) && empty($options['disable_batch_title_lookup'])) {
            $lookup = ll_tools_dictionary_entry_normalize_lookup_value((string) (($group_rows[0]['entry'] ?? '') ?: ''));
            $group_options['entry_id'] = max(0, (int) ($entry_ids_by_lookup[$lookup] ?? 0));
            $group_options['skip_entry_lookup'] = true;
        }

        $result = ll_tools_dictionary_upsert_entry_from_rows($group_rows, $group_options);
        if (is_wp_error($result)) {
            $summary['errors'][] = $result->get_error_message();
            continue;
        }

        $entry_id = (int) ($result['entry_id'] ?? 0);
        if ($entry_id > 0) {
            $summary['entry_ids'][] = $entry_id;
            $touched_entries++;
        }
        if (!empty($result['created'])) {
            $summary['entries_created']++;
        } else {
            $summary['entries_updated']++;
        }
    }

    if (
        $touched_entries > 0
        && !empty($options['defer_cache_invalidation'])
        && function_exists('ll_tools_bump_dictionary_browser_cache_version')
    ) {
        ll_tools_bump_dictionary_browser_cache_version();
    }

    $summary['entry_ids'] = array_values(array_unique(array_filter(array_map('intval', (array) $summary['entry_ids']))));
    $summary['error_count'] = count((array) $summary['errors']);

    return $summary;
}

/**
 * Import prepared dictionary rows into ll_dictionary_entry posts.
 *
 * @param array<int,array<string|int,mixed>> $rows Raw rows.
 * @param array<string,mixed>                $options Import options.
 * @return array<string,mixed>
 */
function ll_tools_dictionary_import_rows(array $rows, array $options = []): array {
    $grouped = ll_tools_dictionary_group_import_rows($rows, $options);
    $summary = isset($grouped['summary']) && is_array($grouped['summary']) ? $grouped['summary'] : [];
    $import_summary = ll_tools_dictionary_apply_grouped_import_rows(
        isset($grouped['grouped_rows']) && is_array($grouped['grouped_rows']) ? $grouped['grouped_rows'] : [],
        $options
    );

    $summary['entries_created'] = (int) ($import_summary['entries_created'] ?? 0);
    $summary['entries_updated'] = (int) ($import_summary['entries_updated'] ?? 0);
    $summary['entry_ids'] = array_values(array_unique(array_filter(array_map('intval', (array) ($import_summary['entry_ids'] ?? [])))));
    $summary['errors'] = array_values(array_filter(array_map('strval', (array) ($import_summary['errors'] ?? []))));
    $summary['error_count'] = count($summary['errors']);

    return $summary;
}

/**
 * Dictionary result cards are cached across users. Unlike the editor's link
 * queries, they must only describe public words. Resolve taxonomy visibility
 * once per distinct term on this page, before counting or limiting previews.
 *
 * @return array<int,array{count:int,ids:int[],wordsets:int[]}>
 */
function ll_tools_dictionary_public_linked_word_page(array $entry_ids, int $limit): array {
    global $wpdb;
    $entry_ids = array_values(array_unique(array_filter(array_map('absint', $entry_ids))));
    $page = array_fill_keys($entry_ids, ['count' => 0, 'ids' => [], 'wordsets' => []]);
    foreach (array_chunk($entry_ids, 250) as $batch) {
        $marks = implode(',', array_fill(0, count($batch), '%s'));
        $from = " FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id";
        $where = $wpdb->prepare(
            " WHERE pm.meta_key = %s AND pm.meta_value IN ($marks)
              AND p.post_type = 'words' AND p.post_status = 'publish' AND p.post_password = ''",
            array_merge([LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY], $batch)
        );
        $terms_join = " INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
                        INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id";
        ll_tools_dictionary_browser_prepare_source_read();
        $terms = $wpdb->get_results(
            "SELECT DISTINCT tt.taxonomy, tt.term_id $from $terms_join $where
             AND tt.taxonomy IN ('wordset','word-category')"
        );
        if (ll_tools_dictionary_browser_capture_query_error('linked_word_memberships') instanceof WP_Error) {
            return [];
        }
        $public = ['wordset' => [], 'word-category' => []];
        foreach ($terms as $term) {
            $id = (int) $term->term_id;
            $complete = true;
            $private = $term->taxonomy === 'wordset'
                ? ll_tools_is_wordset_private($id, $complete)
                : ll_tools_is_category_private($id, $complete);
            if (!$complete) {
                ll_tools_dictionary_browser_mark_query_error('linked_word_visibility');
                return [];
            }
            if (!$private) {
                $public[$term->taxonomy][] = $id;
            }
        }
        // Match the grid: an unassigned word is visible, and a shared word
        // must have at least one public membership in each attached taxonomy.
        foreach ($public as $taxonomy => $term_ids) {
            $ids = implode(',', $term_ids) ?: '0';
            $where .= " AND NOT EXISTS (
                SELECT 1 FROM {$wpdb->term_relationships} r
                INNER JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id
                WHERE r.object_id = p.ID AND t.taxonomy = '$taxonomy'
                GROUP BY r.object_id HAVING MAX(t.term_id IN ($ids)) = 0
            )";
        }
        ll_tools_dictionary_browser_prepare_source_read();
        $counts = $wpdb->get_results(
            "SELECT pm.meta_value AS entry_id, COUNT(DISTINCT p.ID) AS linked_word_count
             $from $where GROUP BY pm.meta_value"
        );
        if (ll_tools_dictionary_browser_capture_query_error('entry_linked_word_counts') instanceof WP_Error) {
            return [];
        }
        foreach ($counts as $row) {
            $id = (int) $row->entry_id;
            $page[$id]['count'] = (int) $row->linked_word_count;
            if ($limit > 0) {
                ll_tools_dictionary_browser_prepare_source_read();
                $ids = $wpdb->get_col(
                    "SELECT DISTINCT p.ID, p.post_title $from $where AND pm.meta_value = '$id'
                     ORDER BY p.post_title, p.ID LIMIT $limit"
                );
                if (ll_tools_dictionary_browser_capture_query_error('entry_linked_word_ids') instanceof WP_Error) {
                    return [];
                }
                $page[$id]['ids'] = array_map('intval', $ids);
            }
        }
        if ($counts && $public['wordset']) {
            $ids = implode(',', $public['wordset']);
            ll_tools_dictionary_browser_prepare_source_read();
            $sets = $wpdb->get_results(
                "SELECT DISTINCT pm.meta_value AS entry_id, tt.term_id $from $terms_join $where
                 AND tt.taxonomy = 'wordset' AND tt.term_id IN ($ids)"
            );
            if (ll_tools_dictionary_browser_capture_query_error('linked_word_sets') instanceof WP_Error) {
                return [];
            }
            foreach ($sets as $set) {
                $page[(int) $set->entry_id]['wordsets'][] = (int) $set->term_id;
            }
        }
    }
    return $page;
}

// Refresh cached previews when a category changes membership or a visibility
// setting changes, including the source and override of an isolated category.
add_action('set_object_terms', static function ($post_id, $terms, $tt_ids, $taxonomy): void {
    if ($taxonomy === 'word-category' && get_post_type($post_id) === 'words'
        && get_post_meta($post_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, true)) {
        ll_tools_bump_dictionary_browser_cache_version();
    }
}, 20, 4);
foreach (['added_term_meta', 'updated_term_meta', 'deleted_term_meta'] as $hook) {
    add_action($hook, static function ($meta_id, $term_id, $key): void {
        if (in_array($key, [
            LL_TOOLS_WORDSET_VISIBILITY_META_KEY, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY,
            LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY, LL_TOOLS_CATEGORY_ISOLATION_SOURCE_META_KEY,
        ], true)) {
            ll_tools_bump_dictionary_browser_cache_version();
        }
    }, 20, 3);
}

/**
 * Build front-end preview data for words linked to a dictionary entry.
 *
 * @return array<int,array{word_text:string,translation_text:string,wordset_id:int,wordset_name:string}>
 */
function ll_tools_dictionary_get_linked_word_previews(int $entry_id, int $limit = 4, ?array $word_ids = null): array {
    $entry_id = (int) $entry_id;
    $limit = (int) $limit;
    if ($entry_id <= 0 || $limit <= 0 || !function_exists('ll_tools_get_dictionary_entry_word_ids')) {
        return [];
    }

    ll_tools_dictionary_browser_prepare_source_read();
    if ($word_ids === null) {
        $word_ids = ll_tools_child_profile_content_signature() !== ''
            ? ll_tools_dictionary_child_linked_words($entry_id, $limit)['ids']
            : (ll_tools_dictionary_public_linked_word_page([$entry_id], $limit)[$entry_id]['ids'] ?? []);
    }
    if (ll_tools_dictionary_browser_capture_query_error('entry_linked_word_ids') instanceof WP_Error) {
        return [];
    }

    if (!empty($word_ids)) {
        ll_tools_dictionary_browser_prepare_source_read();
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($word_ids, false, false);
        } else {
            get_posts([
                'post_type' => 'words',
                'post_status' => 'any',
                'posts_per_page' => count($word_ids),
                'post__in' => $word_ids,
                'orderby' => 'post__in',
                'suppress_filters' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);
        }
        if (ll_tools_dictionary_browser_capture_query_error('entry_linked_word_posts') instanceof WP_Error) {
            return [];
        }

        ll_tools_dictionary_browser_prepare_source_read();
        update_postmeta_cache($word_ids);
        if (ll_tools_dictionary_browser_capture_query_error('entry_linked_word_meta') instanceof WP_Error) {
            ll_tools_dictionary_clear_failed_postmeta_prime($word_ids);
            return [];
        }
    }
    $items = [];

    foreach ($word_ids as $word_id) {
        ll_tools_dictionary_browser_prepare_source_read();
        $display = function_exists('ll_tools_get_word_display_with_translation')
            ? ll_tools_get_word_display_with_translation((int) $word_id)
            : ['word_text' => trim((string) get_the_title((int) $word_id)), 'translation_text' => ''];
        if (ll_tools_dictionary_browser_capture_query_error('entry_linked_word_display') instanceof WP_Error) {
            return [];
        }
        $word_text = trim((string) ($display['word_text'] ?? ''));
        $translation_text = trim((string) ($display['translation_text'] ?? ''));
        if ($word_text === '') {
            continue;
        }
        ll_tools_dictionary_browser_prepare_source_read();
        $wordset_id = function_exists('ll_tools_get_word_primary_wordset_id')
            ? (int) ll_tools_get_word_primary_wordset_id((int) $word_id)
            : 0;
        if (ll_tools_dictionary_browser_capture_query_error('entry_linked_word_wordset') instanceof WP_Error) {
            return [];
        }
        $wordset_name = '';
        $complete = true;
        if ($wordset_id > 0 && ll_tools_is_wordset_private($wordset_id, $complete)) {
            $wordset_id = 0;
        }
        if (!$complete) {
            ll_tools_dictionary_browser_mark_query_error('entry_linked_word_set_visibility');
            return [];
        }
        if ($wordset_id > 0) {
            ll_tools_dictionary_browser_prepare_source_read();
            $wordset = get_term($wordset_id, 'wordset');
            if (ll_tools_dictionary_browser_capture_query_error('entry_linked_word_wordset_term', $wordset) instanceof WP_Error) {
                return [];
            }
            if ($wordset && !is_wp_error($wordset)) {
                $wordset_name = (string) $wordset->name;
            }
        }
        $items[] = [
            'word_text' => $word_text,
            'translation_text' => $translation_text,
            'wordset_id' => $wordset_id,
            'wordset_name' => $wordset_name,
        ];
    }

    return $items;
}

/** Restrict linked vocabulary before pagination so hidden words do not displace visible ones. */
function ll_tools_dictionary_child_linked_words(int $entry_id, int $limit, bool $count_total = false): array {
    ll_tools_dictionary_browser_prepare_source_read();
    $query = new WP_Query(ll_tools_apply_vocab_access_constraints_to_query([
        'post_type' => 'words',
        'post_status' => 'publish',
        'has_password' => false,
        'fields' => 'ids',
        'posts_per_page' => $limit < 0 ? -1 : max(1, $limit),
        'orderby' => ['title' => 'ASC', 'ID' => 'ASC'],
        'meta_key' => LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY,
        'meta_value' => (string) $entry_id,
        'no_found_rows' => !$count_total,
    ]));
    if (ll_tools_dictionary_browser_capture_query_error('child_linked_words') instanceof WP_Error) {
        return ['ids' => [], 'count' => 0];
    }
    return [
        'ids' => $limit === 0 ? [] : array_map('intval', $query->posts),
        'count' => (int) $query->found_posts,
    ];
}

/**
 * Return the shared request-scope cache for canonical dictionary entry payloads.
 *
 * @return array<string,mixed>
 */
function &ll_tools_dictionary_entry_data_request_cache(): array {
    static $request_cache = [];

    return $request_cache;
}

/**
 * Normalize the arguments that identify one canonical dictionary entry payload.
 *
 * @param string[] $preferred_languages
 * @param mixed    $source_filter
 * @return array<string,mixed>
 */
function ll_tools_dictionary_entry_data_cache_args(int $entry_id, int $sense_limit = 3, int $linked_word_limit = 4, array $preferred_languages = [], $source_filter = []): array {
    $normalized_preferred_languages = [];
    foreach ($preferred_languages as $language) {
        $language_key = ll_tools_dictionary_normalize_language_key((string) $language);
        if ($language_key === '' || in_array($language_key, $normalized_preferred_languages, true)) {
            continue;
        }
        $normalized_preferred_languages[] = $language_key;
    }
    $display_source_filter_ids = function_exists('ll_tools_dictionary_get_single_source_display_filter')
        ? ll_tools_dictionary_get_single_source_display_filter($source_filter)
        : [];

    $args = [
        'entry_id' => max(0, (int) $entry_id),
        'sense_limit' => max(1, $sense_limit),
        'linked_word_limit' => max(0, $linked_word_limit),
        'preferred_languages' => $normalized_preferred_languages,
        'display_source_filter_ids' => $display_source_filter_ids,
        'locale' => ll_tools_dictionary_get_ui_locale_cache_key(),
        'public_linked_word_contract' => 1,
        'source_completeness_contract' => 2,
    ];
    $child_scope = ll_tools_child_profile_content_signature();
    if ($child_scope !== '') {
        $args['child_linked_word_scope'] = get_current_user_id() . ':' . $child_scope;
    }
    return $args;
}

/**
 * Prime dictionary entry post objects for a bounded result page.
 *
 * @param int[] $entry_ids
 */
function ll_tools_dictionary_prime_entry_posts(array $entry_ids): void {
    $entry_ids = array_values(array_unique(array_filter(array_map('intval', $entry_ids), static function (int $entry_id): bool {
        return $entry_id > 0;
    })));
    if (empty($entry_ids)) {
        return;
    }

    ll_tools_dictionary_browser_prepare_source_read();
    if (function_exists('_prime_post_caches')) {
        _prime_post_caches($entry_ids, false, false);
        ll_tools_dictionary_browser_capture_query_error('entry_posts_prime');
        return;
    }

    $posts = get_posts([
        'post_type' => 'll_dictionary_entry',
        'post_status' => 'any',
        'posts_per_page' => count($entry_ids),
        'post__in' => $entry_ids,
        'orderby' => 'post__in',
        'suppress_filters' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    ll_tools_dictionary_browser_capture_query_error('entry_posts_prime', $posts);
}

/**
 * Prime post, taxonomy, and metadata dependencies for a bounded entry page.
 *
 * @param int[] $entry_ids
 */
function ll_tools_dictionary_prime_entry_data_dependencies(array $entry_ids): bool {
    $entry_ids = array_values(array_unique(array_filter(array_map('intval', $entry_ids), static function (int $entry_id): bool {
        return $entry_id > 0;
    })));
    if (empty($entry_ids)) {
        return true;
    }

    ll_tools_dictionary_prime_entry_posts($entry_ids);
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return false;
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $primed = update_postmeta_cache($entry_ids);
    if (ll_tools_dictionary_browser_capture_query_error('entry_meta_prime', $primed) instanceof WP_Error) {
        ll_tools_dictionary_clear_failed_postmeta_prime($entry_ids);
        return false;
    }

    return true;
}

/**
 * Build a structured display payload for one dictionary entry.
 *
 * @param int|array|null $linked_word_count_override Public linked data. Legacy integer counts are recomputed for visibility.
 * @return array<string,mixed>
 */
function ll_tools_dictionary_get_entry_data(int $entry_id, int $sense_limit = 3, int $linked_word_limit = 4, array $preferred_languages = [], $source_filter = [], int|array|null $linked_word_count_override = null): array {
    $request_cache =& ll_tools_dictionary_entry_data_request_cache();

    $entry_id = (int) $entry_id;
    if ($entry_id <= 0) {
        return [];
    }

    ll_tools_dictionary_browser_cache_generation();
    if (!ll_tools_dictionary_current_user_can_view_entry($entry_id)) {
        return [];
    }

    $cache_args = ll_tools_dictionary_entry_data_cache_args(
        $entry_id,
        $sense_limit,
        $linked_word_limit,
        $preferred_languages,
        $source_filter
    );
    $normalized_preferred_languages = (array) $cache_args['preferred_languages'];
    $display_source_filter_ids = (array) $cache_args['display_source_filter_ids'];
    $cached = ll_tools_dictionary_browser_get_cached_payload('entry_data', $cache_args, $request_cache);
    if (is_array($cached)) {
        return $cached;
    }

    if (!ll_tools_dictionary_prime_entry_data_dependencies([$entry_id])) {
        return [];
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $post_type = get_post_type($entry_id);
    if (
        ll_tools_dictionary_browser_capture_query_error('entry_data_post') instanceof WP_Error
        || $post_type !== 'll_dictionary_entry'
    ) {
        return [];
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $title = trim((string) get_the_title($entry_id));
    if (ll_tools_dictionary_browser_capture_query_error('entry_data_title') instanceof WP_Error) {
        return [];
    }
    if ($title === '') {
        $title = __('(no title)', 'll-tools-text-domain');
    }

    $senses = ll_tools_get_dictionary_entry_senses($entry_id);
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return [];
    }
    if (!empty($display_source_filter_ids)) {
        $senses = ll_tools_dictionary_filter_senses_by_source_filter($senses, $display_source_filter_ids);
        if (empty($senses)) {
            return ll_tools_dictionary_browser_store_cached_payload(
                'entry_data',
                $cache_args,
                [],
                10 * MINUTE_IN_SECONDS,
                $request_cache
            );
        }
    }

    $translation = '';
    if (empty($display_source_filter_ids) && empty($normalized_preferred_languages) && function_exists('ll_tools_get_dictionary_entry_translation')) {
        ll_tools_dictionary_browser_prepare_source_read();
        $translation = ll_tools_get_dictionary_entry_translation($entry_id);
        if (ll_tools_dictionary_browser_capture_query_error('entry_data_translation') instanceof WP_Error) {
            return [];
        }
    }
    if ($translation === '') {
        ll_tools_dictionary_browser_prepare_source_read();
        $post_content = trim(wp_strip_all_tags((string) get_post_field('post_content', $entry_id)));
        if (ll_tools_dictionary_browser_capture_query_error('entry_data_content') instanceof WP_Error) {
            return [];
        }
        $translation = ll_tools_dictionary_build_translation_summary(
            $senses,
            $post_content,
            $normalized_preferred_languages
        );
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $wordset_id = function_exists('ll_tools_get_dictionary_entry_wordset_id')
        ? (int) ll_tools_get_dictionary_entry_wordset_id($entry_id)
        : 0;
    if (ll_tools_dictionary_browser_capture_query_error('entry_data_wordset') instanceof WP_Error) {
        return [];
    }
    $linked_page = is_array($linked_word_count_override) ? $linked_word_count_override : null;
    $linked_page = $linked_page ?? (ll_tools_dictionary_public_linked_word_page([$entry_id], $linked_word_limit)[$entry_id] ?? null);
    if (!$linked_page || ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return [];
    }
    $linked_word_count = $linked_page['count'];
    $visible_word_ids = $linked_page['ids'];
    if (isset($cache_args['child_linked_word_scope'])) {
        ['ids' => $visible_word_ids, 'count' => $linked_word_count] = ll_tools_dictionary_child_linked_words(
            $entry_id, $linked_word_limit, true
        );
        if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
            return [];
        }
    }

    $wordset_name = '';
    if ($wordset_id > 0) {
        ll_tools_dictionary_browser_prepare_source_read();
        $wordset = get_term($wordset_id, 'wordset');
        if (ll_tools_dictionary_browser_capture_query_error('entry_data_wordset_term', $wordset) instanceof WP_Error) {
            return [];
        }
        if ($wordset && !is_wp_error($wordset)) {
            $wordset_name = (string) $wordset->name;
        }
    }
    ll_tools_dictionary_browser_prepare_source_read();
    $linked_wordsets = function_exists('ll_tools_get_dictionary_entry_scope_wordsets')
        ? ll_tools_get_dictionary_entry_scope_wordsets($entry_id)
        : [];
    if (ll_tools_dictionary_browser_capture_query_error('entry_data_scope_wordsets') instanceof WP_Error) {
        return [];
    }
    $linked_wordsets = array_values(array_filter($linked_wordsets, static function (array $item) use ($linked_page): bool {
        return !empty($item['explicit']) || in_array((int) $item['id'], $linked_page['wordsets'], true);
    }));
    if ($wordset_id && !in_array($wordset_id, array_column($linked_wordsets, 'id'), true)) {
        $wordset_id = 0;
        $wordset_name = '';
    }
    $wordset_names = array_values(array_filter(array_map(static function (array $item): string {
        return trim((string) ($item['name'] ?? ''));
    }, $linked_wordsets)));

    ll_tools_dictionary_browser_prepare_source_read();
    $pos_slug = function_exists('ll_tools_get_dictionary_entry_primary_pos_slug')
        ? ll_tools_get_dictionary_entry_primary_pos_slug($entry_id)
        : '';
    if (ll_tools_dictionary_browser_capture_query_error('entry_data_pos') instanceof WP_Error) {
        return [];
    }
    if (!empty($display_source_filter_ids)) {
        $filtered_pos_slug = function_exists('ll_tools_dictionary_get_primary_sense_part_of_speech_slug')
            ? ll_tools_dictionary_get_primary_sense_part_of_speech_slug($senses)
            : '';
        if ($filtered_pos_slug !== '') {
            $pos_slug = $filtered_pos_slug;
        }
    }
    $pos_label = '';
    if ($pos_slug !== '') {
        ll_tools_dictionary_browser_prepare_source_read();
        $term = get_term_by('slug', $pos_slug, 'part_of_speech');
        if (ll_tools_dictionary_browser_capture_query_error('entry_data_pos_term', $term) instanceof WP_Error) {
            return [];
        }
        if ($term && !is_wp_error($term)) {
            $pos_label = ll_tools_dictionary_get_part_of_speech_label($pos_slug, (string) $term->name);
        } else {
            $pos_label = ll_tools_dictionary_get_part_of_speech_label($pos_slug, $pos_slug);
        }
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $entry_type = trim((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TYPE_META_KEY, true));
    if (ll_tools_dictionary_browser_capture_query_error('entry_data_type') instanceof WP_Error) {
        return [];
    }
    if (!empty($display_source_filter_ids) || $entry_type === '') {
        $entry_type = ll_tools_dictionary_get_primary_sense_value($senses, 'entry_type');
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $page_number = trim((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_PAGE_META_KEY, true));
    if (ll_tools_dictionary_browser_capture_query_error('entry_data_page') instanceof WP_Error) {
        return [];
    }
    if (!empty($display_source_filter_ids) || $page_number === '') {
        $page_number = ll_tools_dictionary_get_primary_sense_value($senses, 'page_number');
    }

    $sources = ll_tools_dictionary_collect_sources($senses);
    $dialects = ll_tools_dictionary_collect_dialects($senses);
    ll_tools_dictionary_browser_prepare_source_read();
    $translation_is_ai = function_exists('ll_tools_dictionary_entry_translation_is_ai')
        ? ll_tools_dictionary_entry_translation_is_ai($entry_id)
        : false;
    if (ll_tools_dictionary_browser_capture_query_error('entry_data_translation_flag') instanceof WP_Error) {
        return [];
    }

    $linked_words = ll_tools_dictionary_get_linked_word_previews($entry_id, $linked_word_limit, $visible_word_ids);
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return [];
    }

    return ll_tools_dictionary_browser_store_cached_payload(
        'entry_data',
        $cache_args,
        [
        'id' => $entry_id,
        'title' => $title,
        'translation' => $translation,
        'translation_is_ai' => $translation_is_ai,
        'entry_type' => $entry_type,
        'page_number' => $page_number,
        'wordset_id' => $wordset_id,
        'wordset_name' => $wordset_name,
        'wordset_names' => $wordset_names,
        'linked_wordsets' => $linked_wordsets,
        'pos_slug' => $pos_slug,
        'pos_label' => $pos_label,
        'linked_word_count' => $linked_word_count,
        'linked_words' => $linked_words,
        'preferred_languages' => $normalized_preferred_languages,
        'display_source_filter_ids' => $display_source_filter_ids,
        'translation_groups' => function_exists('ll_tools_dictionary_collect_translation_groups')
            ? ll_tools_dictionary_collect_translation_groups($senses, $normalized_preferred_languages)
            : [],
        'sources' => $sources,
        'dialects' => $dialects,
        'senses' => array_slice($senses, 0, max(1, $sense_limit)),
        'sense_count' => count($senses),
        ],
        10 * MINUTE_IN_SECONDS,
        $request_cache
    );
}

/**
 * Order normalized browse letters using the language-specific alphabet first.
 *
 * @param array<string,bool> $letters Present letters keyed by normalized value.
 * @return string[]
 */
function ll_tools_dictionary_order_browse_letters(array $letters, string $language = ''): array {
    if (empty($letters)) {
        return [];
    }

    $alphabet = ll_tools_dictionary_get_language_browse_alphabet($language);
    $ordered = [];

    foreach ($alphabet as $letter) {
        if ($letter === '' || !isset($letters[$letter]) || isset($ordered[$letter])) {
            continue;
        }
        $ordered[$letter] = true;
    }

    if (!empty($alphabet)) {
        return array_keys($ordered);
    }

    $extras = array_values(array_diff(array_keys($letters), array_keys($ordered)));
    usort($extras, static function (string $left, string $right) use ($language): int {
        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left, $right, $language)
            : strnatcasecmp($left, $right);
    });

    foreach ($extras as $letter) {
        $ordered[$letter] = true;
    }

    return array_keys($ordered);
}

/**
 * Query a reduced dictionary-entry candidate set for browse-style filters.
 *
 * @param string[] $statuses Allowed post statuses.
 * @return int[]
 */
function ll_tools_dictionary_query_entry_ids_by_browse_constraints(
    array $statuses,
    int $wordset_id = 0,
    string $letter = '',
    $pos_filter = '',
    $source_filter = '',
    string $dialect = '',
    int $limit = 0,
    string $language = ''
): array {
    static $request_cache = [];
    global $wpdb;

    ll_tools_dictionary_browser_clear_query_error();

    $statuses = array_values(array_filter(array_map('sanitize_key', $statuses)));
    if (empty($statuses)) {
        return [];
    }

    $wordset_id = max(0, $wordset_id);
    $language = $language !== '' ? ll_tools_dictionary_normalize_language_key($language) : ll_tools_dictionary_get_effective_title_language_code($wordset_id);
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return [];
    }
    $letter = ll_tools_dictionary_normalize_browse_letter($letter, $language);
    $pos_slugs = ll_tools_dictionary_normalize_pos_filter_slugs($pos_filter);
    $pos_slug = implode('_', $pos_slugs);
    $source_ids = ll_tools_dictionary_normalize_source_filter_ids($source_filter);
    $dialect = function_exists('ll_tools_dictionary_normalize_dialect_key')
        ? ll_tools_dictionary_normalize_dialect_key($dialect)
        : strtolower(trim($dialect));
    $limit = max(0, $limit);

    $cache_args = [
        'statuses' => $statuses,
        'wordset_id' => $wordset_id,
        'letter' => $letter,
        'pos_slug' => $pos_slug,
        'pos_slugs' => $pos_slugs,
        'source_ids' => $source_ids,
        'dialect' => $dialect,
        'limit' => $limit,
        'language' => $language,
        'letter_query_schema' => 5,
        'viewer' => ll_tools_dictionary_viewer_cache_key(),
        'include_password_protected' => ll_tools_dictionary_current_user_can_query_protected_entries() ? 1 : 0,
    ];
    $cached = ll_tools_dictionary_browser_get_cached_payload('browse_entry_ids', $cache_args, $request_cache);
    if (is_array($cached)) {
        return array_values(array_filter(array_map('intval', $cached)));
    }

    $joins = [];
    $where = ["p.post_type = 'll_dictionary_entry'"];
    $params = [];

    $status_placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
    $where[] = "p.post_status IN ({$status_placeholders})";
    $params = array_merge($params, $statuses);
    if (!ll_tools_dictionary_current_user_can_query_protected_entries()) {
        $where[] = 'OCTET_LENGTH(p.post_password) = 0';
    }

    if ($wordset_id > 0 && defined('LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY')) {
        $joins[] = "
            LEFT JOIN {$wpdb->postmeta} scope_meta
                   ON scope_meta.post_id = p.ID
                  AND scope_meta.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY) . "'
        ";
        $where[] = '(scope_meta.meta_value LIKE %s OR scope_meta.post_id IS NULL)';
        $params[] = '%|' . $wordset_id . '|%';
    }

    if (!empty($pos_slugs)) {
        $joins[] = "
            INNER JOIN {$wpdb->postmeta} pos_meta
                    ON pos_meta.post_id = p.ID
                   AND pos_meta.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY) . "'
        ";
        $pos_placeholders = implode(', ', array_fill(0, count($pos_slugs), '%s'));
        $where[] = "pos_meta.meta_value IN ({$pos_placeholders})";
        $params = array_merge($params, $pos_slugs);
    }

    $indexed_unicode_letter = $letter !== '' && !ll_tools_dictionary_can_query_browse_letter_by_sql_prefix($letter);
    if ($letter !== '' && !$indexed_unicode_letter) {
        $letter_variants = ll_tools_dictionary_get_browse_letter_raw_variants($letter, $language);
        if (!empty($letter_variants)) {
            $letter_clauses = [];
            foreach ($letter_variants as $variant) {
                $letter_clauses[] = 'BINARY TRIM(p.post_title) LIKE BINARY %s';
                $params[] = $wpdb->esc_like($variant) . '%';
            }
            $where[] = '(' . implode(' OR ', $letter_clauses) . ')';
        }
    }

    if (!empty($source_ids) || $dialect !== '') {
        $joins[] = "
            INNER JOIN {$wpdb->postmeta} search_index
                    ON search_index.post_id = p.ID
                   AND search_index.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY) . "'
        ";

        if (!empty($source_ids)) {
            $source_search_terms = ll_tools_dictionary_get_source_filter_search_terms($source_ids);
            $source_clauses = [];
            foreach ($source_search_terms as $source_term) {
                $source_clauses[] = 'search_index.meta_value LIKE %s';
                $params[] = '%' . $wpdb->esc_like($source_term) . '%';
            }
            if (empty($source_clauses)) {
                $source_clauses[] = '1 = 0';
            }
            $where[] = '(' . implode(' OR ', $source_clauses) . ')';
        }
        if ($dialect !== '') {
            $where[] = 'search_index.meta_value LIKE %s';
            $params[] = '%' . $wpdb->esc_like($dialect) . '%';
        }
    }

    $from = "{$wpdb->posts} p";
    if ($indexed_unicode_letter) {
        if (!ll_tools_dictionary_browse_lookup_is_ready()) {
            ll_tools_dictionary_browser_mark_query_error('browse_initials_preparing');
            return [];
        }
        $kind = ll_tools_dictionary_language_uses_turkish_casing($language)
            ? 'browse_initial_tr' : 'browse_initial';
        // Match the same final normalization used by title_matches_browse_letter,
        // including Unicode uppercase expansions, without scanning source titles.
        $initial = ll_tools_dictionary_normalize_browse_letter($letter, $language);
        // Start at the selective bucket index even when an ID-order plan could
        // otherwise choose to inspect every post for a rare or absent initial.
        $from = $wpdb->prepare(
            ll_tools_dictionary_lookup_table_name() . " browse_initial FORCE INDEX (idx_kind_value)
                STRAIGHT_JOIN {$wpdb->posts} p ON browse_initial.entry_id = p.ID
                AND browse_initial.lookup_kind = %s AND browse_initial.lookup_value = %s",
            $kind, bin2hex($initial)
        );
    }

    $sql = "
        SELECT " . (!empty($joins) ? 'DISTINCT ' : '') . "p.ID
        FROM {$from}
        " . implode("\n", $joins) . "
        WHERE " . implode(' AND ', $where) . "
        ORDER BY " . ($indexed_unicode_letter ? 'p.ID' : 'p.post_title') . " ASC
    ";
    if ($limit > 0) {
        $sql .= "\nLIMIT %d";
        $params[] = $limit;
    }

    $wpdb->last_error = '';
    $raw_ids = $wpdb->get_col($wpdb->prepare($sql, $params));
    $query_error = (string) $wpdb->last_error;
    if (!is_array($raw_ids) || $query_error !== '') {
        ll_tools_dictionary_browser_mark_query_error('browse_constraints_final', $query_error);
        $wpdb->last_error = '';
        return [];
    }
    $ids = array_values(array_filter(array_map('intval', $raw_ids)));

    return ll_tools_dictionary_browser_store_cached_payload(
        'browse_entry_ids',
        $cache_args,
        $ids,
        10 * MINUTE_IN_SECONDS,
        $request_cache
    );
}

/**
 * Return the minimum normalized length before the postmeta fallback may use contains search.
 */
function ll_tools_dictionary_postmeta_contains_fallback_min_chars(): int {
    $min_chars = (int) apply_filters('ll_tools_dictionary_postmeta_contains_fallback_min_chars', 3);

    return max(3, $min_chars);
}

/**
 * Determine whether the legacy postmeta fallback may use broad contains matching.
 *
 * The public dictionary should normally use the lookup table or exact/prefix
 * postmeta checks only. Contains matching against wp_postmeta is intentionally
 * reserved for staff/debug contexts or explicit site opt-in.
 *
 * @param string[] $statuses Allowed post statuses.
 */
function ll_tools_dictionary_allow_postmeta_contains_fallback(
    string $search,
    array $statuses,
    string $search_scope = 'all',
    int $wordset_id = 0,
    string $pos_slug = '',
    int $limit = 0
): bool {
    $lookup = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
        ? ll_tools_dictionary_entry_normalize_lookup_value($search)
        : strtolower(trim($search));
    $search_norm = ll_tools_dictionary_normalize_search_text($search);
    $lookup_length = function_exists('mb_strlen')
        ? max((int) mb_strlen($lookup, 'UTF-8'), (int) mb_strlen($search_norm, 'UTF-8'))
        : max(strlen($lookup), strlen($search_norm));
    if ($lookup_length < ll_tools_dictionary_postmeta_contains_fallback_min_chars()) {
        return false;
    }

    $allowed = function_exists('current_user_can')
        && (current_user_can('view_ll_tools') || current_user_can('edit_posts'));

    return (bool) apply_filters(
        'll_tools_dictionary_allow_postmeta_contains_fallback',
        $allowed,
        $search,
        $statuses,
        $search_scope,
        $wordset_id,
        $pos_slug,
        $limit
    );
}

/**
 * Query dictionary-entry candidate IDs from stored lookup/search meta.
 *
 * @param string[] $statuses Allowed post statuses.
 * @return int[]
 */
function ll_tools_dictionary_query_entry_ids_from_search_meta(
    string $search,
    array $statuses,
    string $search_scope = 'all',
    int $wordset_id = 0,
    string $pos_slug = '',
    int $limit = 0
): array {
    static $request_cache = [];
    global $wpdb;

    $search = trim($search);
    $statuses = array_values(array_filter(array_map('sanitize_key', $statuses)));
    if ($search === '' || empty($statuses)) {
        return [];
    }

    $lookup = function_exists('ll_tools_dictionary_entry_normalize_lookup_value')
        ? ll_tools_dictionary_entry_normalize_lookup_value($search)
        : strtolower($search);
    $search_norm = ll_tools_dictionary_normalize_search_text($search);
    if ($lookup === '' && $search_norm === '') {
        return [];
    }

    $is_short_query = function_exists('ll_tools_dictionary_is_short_search_lookup')
        && ll_tools_dictionary_is_short_search_lookup($lookup);
    $search_scope = ll_tools_dictionary_normalize_search_scope($search_scope);
    $wordset_id = max(0, $wordset_id);
    $pos_slug = sanitize_title($pos_slug);
    $headword_variants = ll_tools_dictionary_zza_headword_variants($lookup, $search_scope);
    $limit = max(0, $limit);
    $allow_contains = !$is_short_query && ll_tools_dictionary_allow_postmeta_contains_fallback(
        $search,
        $statuses,
        $search_scope,
        $wordset_id,
        $pos_slug,
        $limit
    );
    $has_close_config = !$is_short_query
        && function_exists('ll_tools_dictionary_wordset_has_close_search_config')
        && ll_tools_dictionary_wordset_has_close_search_config($wordset_id);
    $close_variants = ($has_close_config && function_exists('ll_tools_dictionary_get_non_strict_close_lookup_variants'))
        ? ll_tools_dictionary_get_non_strict_close_lookup_variants($lookup, $wordset_id)
        : [];
    $allow_unindexed_apostrophe_search = !$is_short_query
        && function_exists('current_user_can')
        && (current_user_can('view_ll_tools') || current_user_can('edit_posts'));
    $allow_unindexed_apostrophe_search = (bool) apply_filters(
        'll_tools_dictionary_allow_postmeta_apostrophe_fallback',
        $allow_unindexed_apostrophe_search,
        $search,
        $statuses,
        $search_scope,
        $wordset_id,
        $pos_slug,
        $limit
    );
    $apostrophe_variants = ($allow_unindexed_apostrophe_search && $has_close_config && function_exists('ll_tools_dictionary_get_optional_apostrophe_lookup_variants'))
        ? array_values(array_filter(array_unique(array_map(static function (string $variant): string {
            return function_exists('ll_tools_dictionary_prepare_lookup_value')
                ? ll_tools_dictionary_prepare_lookup_value($variant)
                : strtolower(trim($variant));
        }, ll_tools_dictionary_get_optional_apostrophe_lookup_variants($lookup, $wordset_id)))))
        : [];

    $cache_args = [
        'search' => $search,
        'statuses' => $statuses,
        'search_scope' => $search_scope,
        'wordset_id' => $wordset_id,
        'pos_slug' => $pos_slug,
        'limit' => $limit,
        'allow_contains' => $allow_contains ? 1 : 0,
        'short_query_mode' => $is_short_query ? 1 : 0,
        'allow_unindexed_apostrophe' => $allow_unindexed_apostrophe_search ? 1 : 0,
        'headword_variants' => $headword_variants,
        'close_config' => function_exists('ll_tools_dictionary_get_close_match_config_hash')
            ? ll_tools_dictionary_get_close_match_config_hash($wordset_id)
            : '',
        'viewer' => ll_tools_dictionary_viewer_cache_key(),
        'include_password_protected' => ll_tools_dictionary_current_user_can_query_protected_entries() ? 1 : 0,
    ];
    $cached = ll_tools_dictionary_browser_get_cached_payload('search_meta_entry_ids', $cache_args, $request_cache);
    if (is_array($cached)) {
        return array_values(array_filter(array_map('intval', $cached)));
    }

    $status_placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
    $lookup_prefix = $wpdb->esc_like($lookup) . '%';
    $lookup_contains = '%' . $wpdb->esc_like($lookup) . '%';
    $norm_prefix = $wpdb->esc_like($search_norm) . '%';
    $norm_contains = '%' . $wpdb->esc_like($search_norm) . '%';

    $include_password_protected = ll_tools_dictionary_current_user_can_query_protected_entries();
    $run_meta_query = static function (bool $contains_only) use (
        $wpdb,
        $statuses,
        $status_placeholders,
        $search_scope,
        $wordset_id,
        $pos_slug,
        $lookup,
        $lookup_prefix,
        $lookup_contains,
        $search_norm,
        $norm_prefix,
        $norm_contains,
        $headword_variants,
        $close_variants,
        $apostrophe_variants,
        $is_short_query,
        $limit,
        $include_password_protected
    ): ?array {
        $joins = [];
        $where = ["p.post_type = 'll_dictionary_entry'"];
        $params = [];

        $where[] = "p.post_status IN ({$status_placeholders})";
        $params = array_merge($params, $statuses);
        if (!$include_password_protected) {
            $where[] = 'OCTET_LENGTH(p.post_password) = 0';
        }

        if ($wordset_id > 0 && defined('LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY')) {
            $joins[] = "
                LEFT JOIN {$wpdb->postmeta} scope_meta
                       ON scope_meta.post_id = p.ID
                      AND scope_meta.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY) . "'
            ";
            $where[] = '(scope_meta.meta_value LIKE %s OR scope_meta.post_id IS NULL)';
            $params[] = '%|' . $wordset_id . '|%';
        }

        if ($pos_slug !== '') {
            $joins[] = "
                INNER JOIN {$wpdb->postmeta} pos_meta
                        ON pos_meta.post_id = p.ID
                       AND pos_meta.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY) . "'
            ";
            $where[] = 'pos_meta.meta_value = %s';
            $params[] = $pos_slug;
        }

        $search_clauses = [];
        $case_sql = [];
        $case_params = [];

        if ($search_scope === 'all' || $search_scope === 'headword') {
            $joins[] = "
                LEFT JOIN {$wpdb->postmeta} lookup_title
                       ON lookup_title.post_id = p.ID
                      AND lookup_title.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY) . "'
            ";

            if ($contains_only) {
                $search_clauses[] = 'lookup_title.meta_value LIKE %s';
                $params[] = $lookup_contains;
                $case_sql[] = 'WHEN lookup_title.meta_value LIKE %s THEN 4';
                $case_params[] = $lookup_contains;
            } else {
                $search_clauses[] = 'lookup_title.meta_value = %s';
                $params[] = $lookup;
                $search_clauses[] = 'lookup_title.meta_value LIKE %s';
                $params[] = $lookup_prefix;

                $case_sql[] = 'WHEN lookup_title.meta_value = %s THEN 0';
                $case_params[] = $lookup;
                $case_sql[] = 'WHEN lookup_title.meta_value LIKE %s THEN 2';
                $case_params[] = $lookup_prefix;

                foreach (array_unique(array_merge($headword_variants, $close_variants)) as $variant) {
                    $variant_prefix = $wpdb->esc_like((string) $variant) . '%';
                    $search_clauses[] = 'lookup_title.meta_value = %s';
                    $params[] = (string) $variant;
                    $search_clauses[] = 'lookup_title.meta_value LIKE %s';
                    $params[] = $variant_prefix;
                    $case_sql[] = 'WHEN lookup_title.meta_value = %s THEN 6';
                    $case_params[] = (string) $variant;
                    $case_sql[] = 'WHEN lookup_title.meta_value LIKE %s THEN 8';
                    $case_params[] = $variant_prefix;
                }
                foreach ($apostrophe_variants as $variant) {
                    $variant_prefix = $wpdb->esc_like((string) $variant) . '%';
                    $search_clauses[] = "REPLACE(lookup_title.meta_value, CHAR(39), '') = %s";
                    $params[] = (string) $variant;
                    $search_clauses[] = "REPLACE(lookup_title.meta_value, CHAR(39), '') LIKE %s";
                    $params[] = $variant_prefix;
                    $case_sql[] = "WHEN REPLACE(lookup_title.meta_value, CHAR(39), '') = %s THEN 6";
                    $case_params[] = (string) $variant;
                    $case_sql[] = "WHEN REPLACE(lookup_title.meta_value, CHAR(39), '') LIKE %s THEN 8";
                    $case_params[] = $variant_prefix;
                }

                if (!$is_short_query && $search_norm !== '' && $search_norm !== $lookup) {
                    $joins[] = "
                        LEFT JOIN {$wpdb->postmeta} search_index
                               ON search_index.post_id = p.ID
                              AND search_index.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY) . "'
                    ";
                    $search_clauses[] = 'search_index.meta_value LIKE %s';
                    $params[] = $norm_prefix;
                    $case_sql[] = 'WHEN search_index.meta_value LIKE %s THEN 4';
                    $case_params[] = $norm_prefix;
                }
            }
        }

        if ($search_scope !== 'headword') {
            $joins[] = "
                LEFT JOIN {$wpdb->postmeta} lookup_translation
                       ON lookup_translation.post_id = p.ID
                      AND lookup_translation.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TRANSLATION_META_KEY) . "'
            ";

            if ($contains_only) {
                $search_clauses[] = 'lookup_translation.meta_value LIKE %s';
                $params[] = $lookup_contains;
                $case_sql[] = 'WHEN lookup_translation.meta_value LIKE %s THEN 5';
                $case_params[] = $lookup_contains;

                if ($search_norm !== '') {
                    $joins[] = "
                        LEFT JOIN {$wpdb->postmeta} search_index
                               ON search_index.post_id = p.ID
                              AND search_index.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY) . "'
                    ";
                    $search_clauses[] = 'search_index.meta_value LIKE %s';
                    $params[] = $norm_contains;
                    $case_sql[] = 'WHEN search_index.meta_value LIKE %s THEN 6';
                    $case_params[] = $norm_contains;
                }
            } else {
                $search_clauses[] = 'lookup_translation.meta_value = %s';
                $params[] = $lookup;
                $search_clauses[] = 'lookup_translation.meta_value LIKE %s';
                $params[] = $lookup_prefix;

                $case_sql[] = 'WHEN lookup_translation.meta_value = %s THEN 1';
                $case_params[] = $lookup;
                $case_sql[] = 'WHEN lookup_translation.meta_value LIKE %s THEN 3';
                $case_params[] = $lookup_prefix;

                foreach ($close_variants as $variant) {
                    $variant_prefix = $wpdb->esc_like((string) $variant) . '%';
                    $search_clauses[] = 'lookup_translation.meta_value = %s';
                    $params[] = (string) $variant;
                    $search_clauses[] = 'lookup_translation.meta_value LIKE %s';
                    $params[] = $variant_prefix;
                    $case_sql[] = 'WHEN lookup_translation.meta_value = %s THEN 7';
                    $case_params[] = (string) $variant;
                    $case_sql[] = 'WHEN lookup_translation.meta_value LIKE %s THEN 9';
                    $case_params[] = $variant_prefix;
                }
                foreach ($apostrophe_variants as $variant) {
                    $variant_prefix = $wpdb->esc_like((string) $variant) . '%';
                    $search_clauses[] = "REPLACE(lookup_translation.meta_value, CHAR(39), '') = %s";
                    $params[] = (string) $variant;
                    $search_clauses[] = "REPLACE(lookup_translation.meta_value, CHAR(39), '') LIKE %s";
                    $params[] = $variant_prefix;
                    $case_sql[] = "WHEN REPLACE(lookup_translation.meta_value, CHAR(39), '') = %s THEN 7";
                    $case_params[] = (string) $variant;
                    $case_sql[] = "WHEN REPLACE(lookup_translation.meta_value, CHAR(39), '') LIKE %s THEN 9";
                    $case_params[] = $variant_prefix;
                }
            }
        }

        if (empty($search_clauses)) {
            return [];
        }

        $where[] = '(' . implode(' OR ', $search_clauses) . ')';
        $order_sql = empty($case_sql)
            ? 'p.post_title ASC'
            : "CASE\n                        " . implode("\n                        ", $case_sql) . "\n                        ELSE 7\n                    END,\n                    p.post_title ASC";

        $sql = "
            SELECT DISTINCT p.ID
            FROM {$wpdb->posts} p
            " . implode("\n", array_values(array_unique($joins))) . "
            WHERE " . implode(' AND ', $where) . "
            ORDER BY {$order_sql}
        ";
        if ($limit > 0) {
            $sql .= "\nLIMIT %d";
            $case_params[] = $limit;
        }

        $wpdb->last_error = '';
        $raw_ids = $wpdb->get_col($wpdb->prepare($sql, array_merge($params, $case_params)));
        $query_error = (string) $wpdb->last_error;
        if (!is_array($raw_ids) || $query_error !== '') {
            ll_tools_dictionary_browser_mark_query_error('search_meta_candidates', $query_error);
            $wpdb->last_error = '';
            return null;
        }

        return array_values(array_filter(array_map('intval', $raw_ids)));
    };

    $ids = $run_meta_query(false);
    if (!is_array($ids)) {
        return [];
    }
    if ($allow_contains) {
        $contains_ids = $run_meta_query(true);
        if (!is_array($contains_ids)) {
            return [];
        }
        if (!empty($contains_ids)) {
            $ids = array_values(array_unique(array_merge($ids, $contains_ids)));
        }
    }

    return ll_tools_dictionary_browser_store_cached_payload(
        'search_meta_entry_ids',
        $cache_args,
        $ids,
        10 * MINUTE_IN_SECONDS,
        $request_cache
    );
}

/**
 * Convert one fully hydrated query result to its compact persistent shape.
 *
 * @param array<string,mixed> $result
 * @return array<string,mixed>
 */
function ll_tools_dictionary_query_entries_compact_cache_payload(array $result): array {
    $entry_ids = [];
    foreach ((array) ($result['items'] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $entry_id = (int) ($item['id'] ?? 0);
        if ($entry_id > 0) {
            $entry_ids[] = $entry_id;
        }
    }

    $metadata = $result;
    unset($metadata['items']);

    return [
        '_ll_tools_dictionary_query_cache_schema' => LL_TOOLS_DICTIONARY_QUERY_CACHE_PAYLOAD_SCHEMA,
        'entry_ids' => $entry_ids,
        'metadata' => $metadata,
    ];
}

/**
 * Hydrate a compact query cache through the canonical per-entry cache.
 *
 * Full legacy payloads are returned unchanged so caches created by an earlier
 * plugin version remain usable until their normal expiry or version bump.
 * Unknown or malformed compact schemas return null and are rebuilt by the caller.
 *
 * @param array<string,mixed> $cached
 * @param string[]            $preferred_languages
 * @param string[]            $source_ids
 * @return array<string,mixed>|null
 */
function ll_tools_dictionary_query_entries_hydrate_cached_payload(
    array $cached,
    int $sense_limit,
    int $linked_word_limit,
    array $preferred_languages,
    array $source_ids
): ?array {
    if (!array_key_exists('_ll_tools_dictionary_query_cache_schema', $cached)) {
        return $cached;
    }

    if (
        (int) $cached['_ll_tools_dictionary_query_cache_schema'] !== LL_TOOLS_DICTIONARY_QUERY_CACHE_PAYLOAD_SCHEMA
        || !isset($cached['entry_ids'])
        || !is_array($cached['entry_ids'])
        || !isset($cached['metadata'])
        || !is_array($cached['metadata'])
    ) {
        return null;
    }

    $entry_ids = [];
    foreach ($cached['entry_ids'] as $entry_id) {
        if (!is_numeric($entry_id) || (int) $entry_id <= 0) {
            return null;
        }
        $entry_ids[] = (int) $entry_id;
    }

    $entry_request_cache =& ll_tools_dictionary_entry_data_request_cache();
    $entry_cache_args = [];
    foreach ($entry_ids as $entry_id) {
        $entry_cache_args[] = ll_tools_dictionary_entry_data_cache_args(
            $entry_id,
            $sense_limit,
            $linked_word_limit,
            $preferred_languages,
            $source_ids
        );
    }
    ll_tools_dictionary_browser_prime_cached_payloads('entry_data', $entry_cache_args, $entry_request_cache);
    ll_tools_dictionary_prime_entry_posts($entry_ids);
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return null;
    }

    $missing_entry_ids = [];
    foreach ($entry_cache_args as $index => $entry_args) {
        $request_key = ll_tools_dictionary_browser_build_request_cache_key('entry_data', $entry_args);
        if (!array_key_exists($request_key, $entry_request_cache) || !is_array($entry_request_cache[$request_key])) {
            $missing_entry_ids[] = $entry_ids[$index];
        }
    }

    if (!ll_tools_dictionary_prime_entry_data_dependencies($missing_entry_ids)) {
        return null;
    }
    ll_tools_dictionary_browser_prepare_source_read();
    $linked_pages = ll_tools_dictionary_public_linked_word_page($missing_entry_ids, $linked_word_limit);
    if (ll_tools_dictionary_browser_capture_query_error('cached_entry_linked_word_counts') instanceof WP_Error) {
        return null;
    }

    $items = [];
    foreach ($entry_ids as $entry_id) {
        $item = ll_tools_dictionary_get_entry_data(
            $entry_id,
            $sense_limit,
            $linked_word_limit,
            $preferred_languages,
            $source_ids,
            $linked_pages[$entry_id] ?? null
        );
        if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
            return null;
        }
        if (!empty($item)) {
            $items[] = $item;
        } else {
            return null;
        }
    }

    $result = ['items' => $items];
    foreach ($cached['metadata'] as $key => $value) {
        if ($key !== 'items') {
            $result[$key] = $value;
        }
    }

    return $result;
}

/**
 * Store a query result compactly while returning its fully hydrated response.
 *
 * @param array<string,mixed> $cache_args
 * @param array<string,mixed> $result
 * @param array<string,mixed> $request_cache
 * @return array<string,mixed>
 */
function ll_tools_dictionary_query_entries_store_cached_result(array $cache_args, array $result, array &$request_cache): array {
    $source_error = ll_tools_dictionary_browser_get_query_error();
    if ($source_error instanceof WP_Error) {
        $context = $result;
        unset($context['items'], $context['total'], $context['total_pages'], $context['retryable'], $context['error_code'], $context['message']);
        return ll_tools_dictionary_query_entries_retryable_result($source_error, $context);
    }

    ll_tools_dictionary_browser_store_cached_payload(
        'query_entries',
        $cache_args,
        ll_tools_dictionary_query_entries_compact_cache_payload($result),
        10 * MINUTE_IN_SECONDS,
        $request_cache
    );

    return $result;
}

/**
 * Return the normal query shape with an explicit retryable completeness error.
 *
 * @param array<string,mixed> $context
 * @return array<string,mixed>
 */
function ll_tools_dictionary_query_entries_retryable_result(WP_Error $error, array $context = []): array {
    return array_merge([
        'items' => [],
        'total' => 0,
        'page' => 1,
        'per_page' => 20,
        'total_pages' => 1,
        'retryable' => true,
        'error_code' => (string) $error->get_error_code(),
        'message' => (string) $error->get_error_message(),
        'retry_after' => 2,
    ], $context);
}

/**
 * Query dictionary entries with ranked search and pagination.
 *
 * @param array<string,mixed> $args Query arguments.
 * @return array<string,mixed>
 */
function ll_tools_dictionary_query_entries(array $args = []): array {
    static $request_cache = [];
    global $wpdb;

    ll_tools_dictionary_browser_clear_query_error();
    ll_tools_dictionary_browser_cache_generation();

    $search = trim((string) ($args['search'] ?? ''));
    $search_scopes = array_key_exists('search_scopes', $args)
        ? ll_tools_dictionary_normalize_search_scopes($args['search_scopes'])
        : ll_tools_dictionary_normalize_search_scopes((string) ($args['search_scope'] ?? 'all'));
    $search_scope = ll_tools_dictionary_search_scopes_use_all($search_scopes)
        ? 'all'
        : ((count($search_scopes) === 1) ? (string) $search_scopes[0] : ll_tools_dictionary_get_lookup_search_scope_from_scopes($search_scopes));
    $page = max(1, (int) ($args['page'] ?? 1));
    $per_page = max(1, min(100, (int) ($args['per_page'] ?? 20)));
    $result_depth_limit = max(0, (int) ($args['result_depth_limit'] ?? 0));
    if ($result_depth_limit > 0) {
        $per_page = min($per_page, $result_depth_limit);
        $page = min($page, 1 + intdiv($result_depth_limit - 1, $per_page));
    }
    $candidate_scan_limit = max(0, (int) ($args['candidate_scan_limit'] ?? 0));
    if ($result_depth_limit > 0 && $candidate_scan_limit <= 0) {
        $candidate_scan_limit = $result_depth_limit;
    }
    $candidate_fetch_limit = $candidate_scan_limit > 0 ? $candidate_scan_limit + 1 : 0;
    $wordset_id = max(0, (int) ($args['wordset_id'] ?? 0));
    $title_language = ll_tools_dictionary_get_effective_title_language_code($wordset_id);
    $letter = ll_tools_dictionary_normalize_browse_letter((string) ($args['letter'] ?? ''), $title_language);
    $pos_slugs = array_key_exists('pos_slugs', $args)
        ? ll_tools_dictionary_normalize_pos_filter_slugs($args['pos_slugs'])
        : ll_tools_dictionary_normalize_pos_filter_slugs((string) ($args['pos_slug'] ?? ''));
    $pos_slug = count($pos_slugs) === 1 ? (string) $pos_slugs[0] : '';
    $pos_query_value = implode('_', $pos_slugs);
    $source_ids = !empty($args['source_ids'])
        ? ll_tools_dictionary_normalize_source_filter_ids($args['source_ids'])
        : ll_tools_dictionary_normalize_source_filter_ids((string) ($args['source_id'] ?? ''));
    $source_id = count($source_ids) === 1 ? (string) $source_ids[0] : '';
    $dialect = trim(sanitize_text_field((string) ($args['dialect'] ?? '')));
    $sense_limit = max(1, min(8, (int) ($args['sense_limit'] ?? 3)));
    $linked_word_limit = max(0, min(8, (int) ($args['linked_word_limit'] ?? 4)));
    $preferred_languages = [];
    foreach ((array) ($args['preferred_languages'] ?? []) as $language) {
        $language_key = ll_tools_dictionary_normalize_language_key((string) $language);
        if ($language_key === '' || in_array($language_key, $preferred_languages, true)) {
            continue;
        }
        $preferred_languages[] = $language_key;
    }
    $statuses = array_values(array_filter(array_map('sanitize_key', (array) ($args['post_status'] ?? ['publish']))));
    if (empty($statuses)) {
        $statuses = ['publish'];
    }
    sort($statuses);

    $cache_args = [
        'search' => $search,
        'search_scopes' => $search_scopes,
        'page' => $page,
        'per_page' => $per_page,
        'wordset_id' => $wordset_id,
        'title_language' => $title_language,
        'letter' => $letter,
        'pos_slug' => $pos_query_value,
        'pos_slugs' => $pos_slugs,
        'source_ids' => $source_ids,
        'dialect' => $dialect,
        'sense_limit' => $sense_limit,
        'linked_word_limit' => $linked_word_limit,
        'candidate_scan_limit' => $candidate_scan_limit,
        'result_depth_limit' => $result_depth_limit,
        'preferred_languages' => $preferred_languages,
        'statuses' => $statuses,
        'viewer' => ll_tools_dictionary_viewer_cache_key(),
        'query_schema' => function_exists('ll_tools_zza_enabled') && ll_tools_zza_enabled() ? 9 : 8,
        'public_linked_word_contract' => 1,
        'source_completeness_contract' => 2,
    ];
    $child_scope = ll_tools_child_profile_content_signature();
    if ($child_scope !== '') {
        $cache_args['child_linked_word_scope'] = $child_scope;
    }
    $source_error = ll_tools_dictionary_browser_get_query_error();
    if ($source_error instanceof WP_Error) {
        return ll_tools_dictionary_query_entries_retryable_result($source_error, [
            'page' => $page,
            'per_page' => $per_page,
            'search' => $search,
            'letter' => $letter,
            'wordset_id' => $wordset_id,
        ]);
    }
    $cached = ll_tools_dictionary_browser_get_cached_payload('query_entries', $cache_args, $request_cache);
    if (is_array($cached)) {
        $hydrated_cached = ll_tools_dictionary_query_entries_hydrate_cached_payload(
            $cached,
            $sense_limit,
            $linked_word_limit,
            $preferred_languages,
            $source_ids
        );
        if (is_array($hydrated_cached)) {
            $source_error = ll_tools_dictionary_browser_get_query_error();
            if (!($source_error instanceof WP_Error)) {
                return $hydrated_cached;
            }
            return ll_tools_dictionary_query_entries_retryable_result($source_error, [
                'page' => $page,
                'per_page' => $per_page,
                'search' => $search,
                'letter' => $letter,
                'wordset_id' => $wordset_id,
            ]);
        }
        $source_error = ll_tools_dictionary_browser_get_query_error();
        if ($source_error instanceof WP_Error) {
            return ll_tools_dictionary_query_entries_retryable_result($source_error, [
                'page' => $page,
                'per_page' => $per_page,
                'search' => $search,
                'letter' => $letter,
                'wordset_id' => $wordset_id,
            ]);
        }
    }

    $candidate_ids = [];
    $used_published_scope_cache = false;
    $search_results_pre_ranked = false;
    $needs_candidate_meta_cache = $candidate_scan_limit > 0;
    $candidate_scan_limited = false;
    if ($search === '' && $statuses === ['publish']) {
        if ($letter !== '' || !empty($pos_slugs) || !empty($source_ids) || $dialect !== '') {
            $candidate_ids = ll_tools_dictionary_query_entry_ids_by_browse_constraints(
                $statuses,
                $wordset_id,
                $letter,
                $pos_slugs,
                $source_ids,
                $dialect,
                $candidate_fetch_limit,
                $title_language
            );
        } else {
            $used_published_scope_cache = true;
            $candidate_ids = ll_tools_dictionary_get_published_entry_ids_for_scope($wordset_id);
        }

        if (!empty($candidate_ids) && (!empty($pos_slugs) || !empty($source_ids) || $dialect !== '' || ($wordset_id > 0 && !$used_published_scope_cache))) {
            $needs_candidate_meta_cache = true;
        }
    } elseif (
        $search !== ''
        && function_exists('ll_tools_dictionary_lookup_is_ready')
        && ll_tools_dictionary_lookup_is_ready()
        && function_exists('ll_tools_dictionary_query_entry_ids_from_lookup_table')
    ) {
        $candidate_ids = ll_tools_dictionary_query_entry_ids_from_lookup_table($search, $statuses, $search_scope, $candidate_fetch_limit, $wordset_id);
        $search_results_pre_ranked = ll_tools_dictionary_search_scopes_use_all($search_scopes) && !empty($candidate_ids);
        if (!empty($candidate_ids)) {
            $needs_meta_cache = (!ll_tools_dictionary_search_scopes_use_all($search_scopes) || !empty($pos_slugs) || !empty($source_ids) || $dialect !== '');
            if ($needs_meta_cache) {
                $needs_candidate_meta_cache = true;
            }
        }
    } else {
        $candidate_ids = ll_tools_dictionary_query_entry_ids_from_search_meta(
            $search,
            $statuses,
            $search_scope,
            $wordset_id,
            $pos_slug,
            $candidate_fetch_limit
        );
        if (!empty($candidate_ids)) {
            $needs_candidate_meta_cache = true;
        }
    }

    $source_error = ll_tools_dictionary_browser_get_query_error();
    if ($source_error instanceof WP_Error) {
        return ll_tools_dictionary_query_entries_retryable_result($source_error, [
            'page' => $page,
            'per_page' => $per_page,
            'search' => $search,
            'letter' => $letter,
            'wordset_id' => $wordset_id,
            'source_id' => $source_id,
            'source_ids' => $source_ids,
            'dialect' => $dialect,
            'pos_slug' => $pos_query_value,
            'pos_slugs' => $pos_slugs,
        ]);
    }

    if ($candidate_scan_limit > 0 && count($candidate_ids) > $candidate_scan_limit) {
        $candidate_scan_limited = true;
        $candidate_ids = array_slice($candidate_ids, 0, $candidate_scan_limit);
    }

    if (!empty($candidate_ids)) {
        ll_tools_dictionary_prime_entry_posts($candidate_ids);
        if ($needs_candidate_meta_cache && !(ll_tools_dictionary_browser_get_query_error() instanceof WP_Error)) {
            ll_tools_dictionary_browser_prepare_source_read();
            update_postmeta_cache($candidate_ids);
            if (ll_tools_dictionary_browser_capture_query_error('candidate_meta_prime') instanceof WP_Error) {
                ll_tools_dictionary_clear_failed_postmeta_prime($candidate_ids);
            }
        }
    }
    $source_error = ll_tools_dictionary_browser_get_query_error();
    if ($source_error instanceof WP_Error) {
        return ll_tools_dictionary_query_entries_retryable_result($source_error, [
            'page' => $page,
            'per_page' => $per_page,
            'search' => $search,
            'letter' => $letter,
            'wordset_id' => $wordset_id,
            'source_id' => $source_id,
            'source_ids' => $source_ids,
            'dialect' => $dialect,
            'pos_slug' => $pos_query_value,
            'pos_slugs' => $pos_slugs,
        ]);
    }

    $filtered_ids = [];
    foreach ($candidate_ids as $entry_id) {
        ll_tools_dictionary_browser_prepare_source_read();
        $can_view_entry = ll_tools_dictionary_current_user_can_view_entry($entry_id);
        if (ll_tools_dictionary_browser_capture_query_error('candidate_visibility') instanceof WP_Error) {
            break;
        }
        if (!$can_view_entry) {
            continue;
        }
        if (!empty($pos_slugs)) {
            ll_tools_dictionary_browser_prepare_source_read();
            $entry_pos_slug = sanitize_title((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, true));
            if (ll_tools_dictionary_browser_capture_query_error('candidate_pos') instanceof WP_Error) {
                break;
            }
            if (!in_array($entry_pos_slug, $pos_slugs, true)) {
                continue;
            }
        }
        if ($wordset_id > 0 && !$used_published_scope_cache) {
            ll_tools_dictionary_browser_prepare_source_read();
            $matches_wordset = ll_tools_dictionary_entry_matches_wordset_context($entry_id, $wordset_id);
            if (ll_tools_dictionary_browser_capture_query_error('candidate_wordset') instanceof WP_Error) {
                break;
            }
            if (!$matches_wordset) {
                continue;
            }
        }
        if (!empty($source_ids)) {
            ll_tools_dictionary_browser_prepare_source_read();
            $matches_source = ll_tools_dictionary_entry_matches_source_filter($entry_id, $source_ids);
            if (ll_tools_dictionary_browser_capture_query_error('candidate_source') instanceof WP_Error) {
                break;
            }
            if (!$matches_source) {
                continue;
            }
        }
        if ($dialect !== '') {
            ll_tools_dictionary_browser_prepare_source_read();
            $matches_dialect = ll_tools_dictionary_entry_matches_dialect_filter($entry_id, $dialect);
            if (ll_tools_dictionary_browser_capture_query_error('candidate_dialect') instanceof WP_Error) {
                break;
            }
            if (!$matches_dialect) {
                continue;
            }
        }
        if ($letter !== '') {
            ll_tools_dictionary_browser_prepare_source_read();
            $matches_letter = ll_tools_dictionary_entry_matches_browse_letter($entry_id, $letter, $title_language);
            if (ll_tools_dictionary_browser_capture_query_error('candidate_letter') instanceof WP_Error) {
                break;
            }
            if (!$matches_letter) {
                continue;
            }
        }
        if ($search !== '' && !ll_tools_dictionary_search_scopes_use_all($search_scopes)) {
            ll_tools_dictionary_browser_prepare_source_read();
            $rank = ll_tools_dictionary_get_entry_search_rank_for_scopes($entry_id, $search, $search_scopes, $wordset_id);
            if (ll_tools_dictionary_browser_capture_query_error('candidate_search_rank') instanceof WP_Error) {
                break;
            }
            if ((int) ($rank['bucket'] ?? 9) >= 9) {
                continue;
            }
        }

        $filtered_ids[] = $entry_id;
    }

    $source_error = ll_tools_dictionary_browser_get_query_error();
    if ($source_error instanceof WP_Error) {
        return ll_tools_dictionary_query_entries_retryable_result($source_error, [
            'page' => $page,
            'per_page' => $per_page,
            'search' => $search,
            'letter' => $letter,
            'wordset_id' => $wordset_id,
            'source_id' => $source_id,
            'source_ids' => $source_ids,
            'dialect' => $dialect,
            'pos_slug' => $pos_query_value,
            'pos_slugs' => $pos_slugs,
        ]);
    }

    if ($search === '' && !empty($filtered_ids)) {
        usort($filtered_ids, static function (int $left_id, int $right_id) use ($title_language): int {
            ll_tools_dictionary_browser_prepare_source_read();
            $left_title = (string) get_the_title($left_id);
            ll_tools_dictionary_browser_capture_query_error('candidate_sort_left_title');
            ll_tools_dictionary_browser_prepare_source_read();
            $right_title = (string) get_the_title($right_id);
            ll_tools_dictionary_browser_capture_query_error('candidate_sort_right_title');
            $compared = function_exists('ll_tools_locale_compare_strings')
                ? ll_tools_locale_compare_strings($left_title, $right_title, $title_language)
                : strnatcasecmp($left_title, $right_title);
            if ($compared !== 0) {
                return $compared;
            }

            return $left_id <=> $right_id;
        });
    } elseif ($search !== '' && !empty($filtered_ids) && !$search_results_pre_ranked) {
        usort($filtered_ids, static function (int $left_id, int $right_id) use ($search, $search_scopes, $title_language, $wordset_id): int {
            ll_tools_dictionary_browser_prepare_source_read();
            $left_rank = ll_tools_dictionary_get_entry_search_rank_for_scopes($left_id, $search, $search_scopes, $wordset_id);
            ll_tools_dictionary_browser_capture_query_error('candidate_sort_left_rank');
            ll_tools_dictionary_browser_prepare_source_read();
            $right_rank = ll_tools_dictionary_get_entry_search_rank_for_scopes($right_id, $search, $search_scopes, $wordset_id);
            ll_tools_dictionary_browser_capture_query_error('candidate_sort_right_rank');

            foreach (['bucket', 'secondary_score', 'title_exact_priority', 'secondary_length'] as $field) {
                $compared = ((int) ($left_rank[$field] ?? 0)) <=> ((int) ($right_rank[$field] ?? 0));
                if ($compared !== 0) {
                    return $compared;
                }
            }

            $left_title = (string) ($left_rank['title'] ?? get_the_title($left_id));
            $right_title = (string) ($right_rank['title'] ?? get_the_title($right_id));
            $compared = function_exists('ll_tools_locale_compare_strings')
                ? ll_tools_locale_compare_strings($left_title, $right_title, $title_language)
                : strnatcasecmp($left_title, $right_title);
            if ($compared !== 0) {
                return $compared;
            }

            return $left_id <=> $right_id;
        });
    }

    $source_error = ll_tools_dictionary_browser_get_query_error();
    if ($source_error instanceof WP_Error) {
        return ll_tools_dictionary_query_entries_retryable_result($source_error, [
            'page' => $page,
            'per_page' => $per_page,
            'search' => $search,
            'letter' => $letter,
            'wordset_id' => $wordset_id,
            'source_id' => $source_id,
            'source_ids' => $source_ids,
            'dialect' => $dialect,
            'pos_slug' => $pos_query_value,
            'pos_slugs' => $pos_slugs,
        ]);
    }

    $total = count($filtered_ids);
    $result_depth_limited = $result_depth_limit > 0 && $total > $result_depth_limit;
    if ($result_depth_limited) {
        $total = $result_depth_limit;
    }
    $total_pages = max(1, (int) ceil($total / $per_page));
    if ($total === 0) {
        return ll_tools_dictionary_query_entries_store_cached_result(
            $cache_args,
            [
            'items' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => $per_page,
            'total_pages' => 1,
            'search' => $search,
            'letter' => $letter,
            'wordset_id' => $wordset_id,
            'source_id' => $source_id,
            'source_ids' => $source_ids,
            'dialect' => $dialect,
            'pos_slug' => $pos_query_value,
            'pos_slugs' => $pos_slugs,
            'preferred_languages' => $preferred_languages,
            'candidate_scan_limited' => $candidate_scan_limited,
            'candidate_scan_limit' => $candidate_scan_limit,
            'result_depth_limit' => $result_depth_limit,
            ],
            $request_cache
        );
    }

    if ($page > $total_pages) {
        $page = $total_pages;
    }
    $offset = ($page - 1) * $per_page;
    $ids = array_slice($filtered_ids, $offset, min($per_page, $total - $offset));

    if (!empty($ids)) {
        if (!ll_tools_dictionary_prime_entry_data_dependencies($ids)) {
            $source_error = ll_tools_dictionary_browser_get_query_error();
            return ll_tools_dictionary_query_entries_retryable_result(
                $source_error instanceof WP_Error
                    ? $source_error
                    : ll_tools_dictionary_browser_mark_query_error('entry_data_prime', 'Entry dependencies were incomplete.'),
                ['page' => $page, 'per_page' => $per_page, 'search' => $search, 'letter' => $letter, 'wordset_id' => $wordset_id]
            );
        }
    }

    ll_tools_dictionary_browser_prepare_source_read();
    $linked_pages = ll_tools_dictionary_public_linked_word_page($ids, $linked_word_limit);
    $source_error = ll_tools_dictionary_browser_capture_query_error('entry_linked_word_counts');
    if ($source_error instanceof WP_Error) {
        return ll_tools_dictionary_query_entries_retryable_result($source_error, [
            'page' => $page,
            'per_page' => $per_page,
            'search' => $search,
            'letter' => $letter,
            'wordset_id' => $wordset_id,
            'source_id' => $source_id,
            'source_ids' => $source_ids,
            'dialect' => $dialect,
            'pos_slug' => $pos_query_value,
            'pos_slugs' => $pos_slugs,
        ]);
    }

    $items = [];
    foreach ($ids as $entry_id) {
        $item = ll_tools_dictionary_get_entry_data(
            $entry_id,
            $sense_limit,
            $linked_word_limit,
            $preferred_languages,
            $source_ids,
            $linked_pages[$entry_id] ?? null
        );
        $source_error = ll_tools_dictionary_browser_get_query_error();
        if ($source_error instanceof WP_Error) {
            return ll_tools_dictionary_query_entries_retryable_result($source_error, [
                'page' => $page,
                'per_page' => $per_page,
                'search' => $search,
                'letter' => $letter,
                'wordset_id' => $wordset_id,
                'source_id' => $source_id,
                'source_ids' => $source_ids,
                'dialect' => $dialect,
                'pos_slug' => $pos_query_value,
                'pos_slugs' => $pos_slugs,
            ]);
        }
        if (!empty($item)) {
            $items[] = $item;
        }
    }

    return ll_tools_dictionary_query_entries_store_cached_result(
        $cache_args,
        [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $per_page,
        'total_pages' => $total_pages,
        'search' => $search,
        'letter' => $letter,
        'wordset_id' => $wordset_id,
        'source_id' => $source_id,
        'source_ids' => $source_ids,
        'dialect' => $dialect,
        'pos_slug' => $pos_query_value,
        'pos_slugs' => $pos_slugs,
        'preferred_languages' => $preferred_languages,
        'candidate_scan_limited' => $candidate_scan_limited,
        'result_depth_limited' => $result_depth_limited,
        'candidate_scan_limit' => $candidate_scan_limit,
        'result_depth_limit' => $result_depth_limit,
        ],
        $request_cache
    );
}

/**
 * Return published dictionary entry IDs for scope-sensitive filter builders.
 *
 * @return int[]
 */
function ll_tools_dictionary_get_published_entry_ids_for_scope(int $wordset_id = 0): array {
    static $request_cache = [];
    global $wpdb;

    ll_tools_dictionary_browser_clear_query_error();

    $cache_args = [
        'wordset_id' => $wordset_id,
        'viewer' => ll_tools_dictionary_viewer_cache_key(),
        'source_contract' => 1,
    ];
    $cached = ll_tools_dictionary_browser_get_cached_payload('published_entry_ids', $cache_args, $request_cache);
    if (is_array($cached)) {
        return $cached;
    }

    $include_password_protected = ll_tools_dictionary_current_user_can_query_protected_entries();
    $wpdb->last_error = '';
    $raw_ids = $wpdb->get_col(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'll_dictionary_entry' AND post_status = 'publish'"
        . ($include_password_protected ? '' : ' AND OCTET_LENGTH(post_password) = 0')
    );
    $query_error = (string) $wpdb->last_error;
    if (!is_array($raw_ids) || $query_error !== '') {
        ll_tools_dictionary_browser_mark_query_error('published_entry_ids', $query_error);
        $wpdb->last_error = '';
        return [];
    }
    $ids = array_values(array_filter(array_map('intval', $raw_ids)));
    if ($wordset_id <= 0 || $include_password_protected) {
        $visible_ids = [];
        foreach ($ids as $entry_id) {
            $wpdb->last_error = '';
            $is_visible = ll_tools_dictionary_current_user_can_view_entry($entry_id);
            $source_error = (string) $wpdb->last_error;
            if ($source_error !== '') {
                ll_tools_dictionary_browser_mark_query_error('published_entry_visibility', $source_error);
                $wpdb->last_error = '';
                return [];
            }
            if ($is_visible) {
                $visible_ids[] = $entry_id;
            }
        }
        $ids = $visible_ids;
    }

    if ($wordset_id <= 0) {
        return ll_tools_dictionary_browser_store_cached_payload(
            'published_entry_ids',
            $cache_args,
            $ids,
            10 * MINUTE_IN_SECONDS,
            $request_cache
        );
    }

    $scoped_ids = [];
    foreach ($ids as $entry_id) {
        $wpdb->last_error = '';
        $matches_scope = ll_tools_dictionary_entry_matches_wordset_context($entry_id, $wordset_id);
        $source_error = (string) $wpdb->last_error;
        if ($source_error !== '') {
            ll_tools_dictionary_browser_mark_query_error('published_entry_scope', $source_error);
            $wpdb->last_error = '';
            return [];
        }
        if ($matches_scope) {
            $scoped_ids[] = $entry_id;
        }
    }
    $ids = $scoped_ids;

    return ll_tools_dictionary_browser_store_cached_payload(
        'published_entry_ids',
        $cache_args,
        $ids,
        10 * MINUTE_IN_SECONDS,
        $request_cache
    );
}

/**
 * Build the cached front-end filter index for one dictionary scope.
 *
 * This remains an internal/cache-validation helper until the dictionary
 * toolbar renders filter options from the precomputed index directly.
 *
 * @return array{letters:string[],pos_options:array<int,array{slug:string,label:string}>,source_options:array<int,array{id:string,label:string}>,dialect_options:string[]}
 */
function ll_tools_dictionary_get_scope_filter_index(int $wordset_id = 0): array {
    static $request_cache = [];
    global $wpdb;

    ll_tools_dictionary_browser_clear_query_error();

    $language = ll_tools_dictionary_get_effective_title_language_code($wordset_id);
    $source_error = ll_tools_dictionary_browser_get_query_error();
    if ($source_error instanceof WP_Error) {
        return [
            'letters' => [],
            'pos_options' => [],
            'source_options' => [],
            'dialect_options' => [],
            'retryable' => true,
            'error_code' => (string) $source_error->get_error_code(),
            'message' => (string) $source_error->get_error_message(),
        ];
    }
    $cache_args = [
        'wordset_id' => $wordset_id,
        'title_language' => $language,
        'letter_presence_schema' => 8,
        'viewer' => ll_tools_dictionary_viewer_cache_key(),
        'locale' => ll_tools_dictionary_get_ui_locale_cache_key(),
    ];
    $cached = ll_tools_dictionary_browser_get_cached_payload('scope_filter_index', $cache_args, $request_cache);
    if (is_array($cached)) {
        return $cached;
    }

    $letters = [];
    $pos_slugs = [];
    $source_options = [];
    $dialects = [];
    $entry_ids = ll_tools_dictionary_get_published_entry_ids_for_scope($wordset_id);
    $source_error = ll_tools_dictionary_browser_get_query_error();
    if ($source_error instanceof WP_Error) {
        return [
            'letters' => [],
            'pos_options' => [],
            'source_options' => [],
            'dialect_options' => [],
            'retryable' => true,
            'error_code' => (string) $source_error->get_error_code(),
            'message' => (string) $source_error->get_error_message(),
        ];
    }

    if (!empty($entry_ids)) {
        $wpdb->last_error = '';
        update_postmeta_cache($entry_ids);
        $prime_error = (string) $wpdb->last_error;
        if ($prime_error !== '') {
            ll_tools_dictionary_clear_failed_postmeta_prime($entry_ids);
            $source_error = ll_tools_dictionary_browser_mark_query_error('scope_filter_meta', $prime_error);
            $wpdb->last_error = '';
            return [
                'letters' => [],
                'pos_options' => [],
                'source_options' => [],
                'dialect_options' => [],
                'retryable' => true,
                'error_code' => (string) $source_error->get_error_code(),
                'message' => (string) $source_error->get_error_message(),
            ];
        }
    }

    foreach ($entry_ids as $entry_id) {
        $wpdb->last_error = '';
        $letter = ll_tools_dictionary_normalize_browse_letter((string) get_the_title($entry_id), $language);
        if ($letter !== '') {
            $letters[$letter] = true;
        }

        $slug = sanitize_title((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, true));
        if ($slug !== '') {
            $pos_slugs[$slug] = true;
        }

        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        foreach (ll_tools_dictionary_collect_sources($senses) as $source) {
            $source_id = ll_tools_dictionary_normalize_source_id((string) ($source['id'] ?? ''));
            $label = trim((string) ($source['label'] ?? ''));
            if ($source_id === '' || $label === '') {
                continue;
            }
            $source_options[$source_id] = [
                'id' => $source_id,
                'label' => $label,
            ];
        }
        foreach (ll_tools_dictionary_collect_dialects($senses) as $dialect) {
            $dialect_key = ll_tools_dictionary_normalize_dialect_key($dialect);
            if ($dialect_key === '' || isset($dialects[$dialect_key])) {
                continue;
            }
            $dialects[$dialect_key] = $dialect;
        }
        $entry_error = (string) $wpdb->last_error;
        if ($entry_error !== '') {
            $source_error = ll_tools_dictionary_browser_mark_query_error('scope_filter_entry', $entry_error);
            $wpdb->last_error = '';
            return [
                'letters' => [],
                'pos_options' => [],
                'source_options' => [],
                'dialect_options' => [],
                'retryable' => true,
                'error_code' => (string) $source_error->get_error_code(),
                'message' => (string) $source_error->get_error_message(),
            ];
        }
    }

    $ordered_letters = ll_tools_dictionary_order_browse_letters($letters, $language);

    $options = [];
    foreach (array_keys($pos_slugs) as $slug) {
        $wpdb->last_error = '';
        $term = get_term_by('slug', (string) $slug, 'part_of_speech');
        $term_error = (string) $wpdb->last_error;
        if ($term_error !== '' || is_wp_error($term)) {
            $source_error = ll_tools_dictionary_browser_mark_query_error(
                'scope_filter_term',
                $term_error !== '' ? $term_error : $term->get_error_message()
            );
            $wpdb->last_error = '';
            return [
                'letters' => [],
                'pos_options' => [],
                'source_options' => [],
                'dialect_options' => [],
                'retryable' => true,
                'error_code' => (string) $source_error->get_error_code(),
                'message' => (string) $source_error->get_error_message(),
            ];
        }
        $label = ($term && !is_wp_error($term))
            ? (string) $term->name
            : (string) $slug;
        $label = ll_tools_dictionary_get_part_of_speech_label((string) $slug, $label);
        if ($label === '') {
            continue;
        }
        $options[$slug] = [
            'slug' => (string) $slug,
            'label' => $label,
        ];
    }

    $options = array_values($options);
    usort($options, static function (array $left, array $right): int {
        $left_label = (string) ($left['label'] ?? '');
        $right_label = (string) ($right['label'] ?? '');
        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left_label, $right_label)
            : strnatcasecmp($left_label, $right_label);
    });

    $source_items = array_values($source_options);
    usort($source_items, static function (array $left, array $right): int {
        $left_label = (string) ($left['label'] ?? '');
        $right_label = (string) ($right['label'] ?? '');
        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left_label, $right_label)
            : strnatcasecmp($left_label, $right_label);
    });

    $dialect_labels = array_values($dialects);
    usort($dialect_labels, static function (string $left, string $right): int {
        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left, $right)
            : strnatcasecmp($left, $right);
    });

    return ll_tools_dictionary_browser_store_cached_payload(
        'scope_filter_index',
        $cache_args,
        [
            'letters' => $ordered_letters,
            'pos_options' => array_values($options),
            'source_options' => $source_items,
            'dialect_options' => $dialect_labels,
        ],
        HOUR_IN_SECONDS,
        $request_cache
    );
}

/**
 * Collect available browse letters for the current dictionary scope.
 *
 * @return string[]
 */
function ll_tools_dictionary_get_available_letters(int $wordset_id = 0): array {
    static $request_cache = [];
    global $wpdb;

    ll_tools_dictionary_browser_clear_query_error();

    $language = ll_tools_dictionary_get_effective_title_language_code($wordset_id);
    if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
        return [];
    }
    $cache_args = [
        'wordset_id' => $wordset_id,
        'title_language' => $language,
        'letter_presence_schema' => 8,
    ];
    $cached = ll_tools_dictionary_browser_get_cached_payload('available_letters_fast', $cache_args, $request_cache);
    if (is_array($cached)) {
        return array_values(array_filter(array_map('strval', $cached)));
    }

    $joins = [];
    $where = [
        "p.post_type = 'll_dictionary_entry'",
        "p.post_status = 'publish'",
        'OCTET_LENGTH(p.post_password) = 0',
        "TRIM(p.post_title) <> ''",
    ];
    $params = [];

    if ($wordset_id > 0 && defined('LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY')) {
        $joins[] = "
            LEFT JOIN {$wpdb->postmeta} scope_meta
                   ON scope_meta.post_id = p.ID
                  AND scope_meta.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY) . "'
        ";
        $where[] = '(scope_meta.meta_value LIKE %s OR scope_meta.post_id IS NULL)';
        $params[] = '%|' . (int) $wordset_id . '|%';
    }

    $first_letter_sql = 'LEFT(TRIM(p.post_title), 1)';
    $sql = "
        SELECT {$first_letter_sql}
        FROM {$wpdb->posts} p
        " . implode("\n", $joins) . "
        WHERE " . implode(' AND ', $where) . "
        GROUP BY BINARY {$first_letter_sql}
    ";
    $wpdb->last_error = '';
    $raw_letters = empty($params)
        ? $wpdb->get_col($sql)
        : $wpdb->get_col($wpdb->prepare($sql, $params));
    $query_error = (string) $wpdb->last_error;
    if (!is_array($raw_letters) || $query_error !== '') {
        ll_tools_dictionary_browser_mark_query_error('available_letters', $query_error);
        $wpdb->last_error = '';
        return [];
    }

    $letters = [];
    foreach ($raw_letters as $raw_letter) {
        $normalized = ll_tools_dictionary_normalize_browse_letter((string) $raw_letter, $language);
        if ($normalized !== '') {
            $letters[$normalized] = true;
        }
    }

    foreach (ll_tools_dictionary_get_language_browse_alphabet($language) as $alphabet_letter) {
        if ($alphabet_letter === '' || isset($letters[$alphabet_letter])) {
            continue;
        }
        if (preg_match('/^[A-Z0-9]$/', $alphabet_letter) === 1) {
            continue;
        }
        if (ll_tools_dictionary_title_prefix_exists_for_browse_letter($alphabet_letter, $wordset_id, $language)) {
            $letters[$alphabet_letter] = true;
        }
        if (ll_tools_dictionary_browser_get_query_error() instanceof WP_Error) {
            return [];
        }
    }

    $ordered_letters = ll_tools_dictionary_order_browse_letters($letters, $language);

    return ll_tools_dictionary_browser_store_cached_payload(
        'available_letters_fast',
        $cache_args,
        $ordered_letters,
        HOUR_IN_SECONDS,
        $request_cache
    );
}

/**
 * Check whether at least one published entry title has the requested browse-letter prefix.
 */
function ll_tools_dictionary_title_prefix_exists_for_browse_letter(string $letter, int $wordset_id = 0, string $language = ''): bool {
    $letter = ll_tools_dictionary_normalize_browse_letter($letter, $language);
    if ($letter === '') {
        return false;
    }

    return !empty(ll_tools_dictionary_query_entry_ids_by_browse_constraints(
        ['publish'],
        $wordset_id,
        $letter,
        '',
        '',
        '',
        1,
        $language
    ));
}

/**
 * Collect available part-of-speech filter options for the current scope.
 *
 * @return array<int,array{slug:string,label:string}>
 */
function ll_tools_dictionary_get_pos_filter_options(int $wordset_id = 0): array {
    static $request_cache = [];
    global $wpdb;

    ll_tools_dictionary_browser_clear_query_error();

    $cache_args = [
        'wordset_id' => $wordset_id,
        'locale' => ll_tools_dictionary_get_ui_locale_cache_key(),
        'source_contract' => 1,
        'viewer' => ll_tools_dictionary_viewer_cache_key(),
    ];
    $cached = ll_tools_dictionary_browser_get_cached_payload('pos_filter_options_fast', $cache_args, $request_cache);
    if (is_array($cached)) {
        return array_values(array_filter($cached, 'is_array'));
    }

    $joins = ["
        INNER JOIN {$wpdb->postmeta} pos_meta
                ON pos_meta.post_id = p.ID
               AND pos_meta.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY) . "'
    "];
    $where = [
        "p.post_type = 'll_dictionary_entry'",
        "p.post_status = 'publish'",
        'OCTET_LENGTH(p.post_password) = 0',
        "pos_meta.meta_value <> ''",
    ];
    $params = [];

    if ($wordset_id > 0 && defined('LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY')) {
        $joins[] = "
            LEFT JOIN {$wpdb->postmeta} scope_meta
                   ON scope_meta.post_id = p.ID
                  AND scope_meta.meta_key = '" . esc_sql(LL_TOOLS_DICTIONARY_ENTRY_WORDSET_SCOPE_INDEX_META_KEY) . "'
        ";
        $where[] = '(scope_meta.meta_value LIKE %s OR scope_meta.post_id IS NULL)';
        $params[] = '%|' . (int) $wordset_id . '|%';
    }

    $sql = "
        SELECT DISTINCT pos_meta.meta_value
        FROM {$wpdb->posts} p
        " . implode("\n", $joins) . "
        WHERE " . implode(' AND ', $where) . "
    ";
    $wpdb->last_error = '';
    $slugs = empty($params)
        ? $wpdb->get_col($sql)
        : $wpdb->get_col($wpdb->prepare($sql, $params));
    $query_error = (string) $wpdb->last_error;
    if (!is_array($slugs) || $query_error !== '') {
        ll_tools_dictionary_browser_mark_query_error('pos_filter_options', $query_error);
        $wpdb->last_error = '';
        return [];
    }

    $options = [];
    foreach (array_unique(array_map('sanitize_title', array_map('strval', $slugs))) as $slug) {
        if ($slug === '') {
            continue;
        }

        $wpdb->last_error = '';
        $term = get_term_by('slug', $slug, 'part_of_speech');
        $term_error = (string) $wpdb->last_error;
        if ($term_error !== '' || is_wp_error($term)) {
            ll_tools_dictionary_browser_mark_query_error('pos_filter_term', $term_error !== '' ? $term_error : $term->get_error_message());
            $wpdb->last_error = '';
            return [];
        }
        $label = ($term && !is_wp_error($term))
            ? (string) $term->name
            : (string) $slug;
        $label = ll_tools_dictionary_get_part_of_speech_label($slug, $label);
        if ($label === '') {
            continue;
        }

        $options[$slug] = [
            'slug' => $slug,
            'label' => $label,
        ];
    }

    $options = array_values($options);
    usort($options, static function (array $left, array $right): int {
        $left_label = (string) ($left['label'] ?? '');
        $right_label = (string) ($right['label'] ?? '');
        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left_label, $right_label)
            : strnatcasecmp($left_label, $right_label);
    });

    return ll_tools_dictionary_browser_store_cached_payload(
        'pos_filter_options_fast',
        $cache_args,
        $options,
        HOUR_IN_SECONDS,
        $request_cache
    );
}

/**
 * Collect available source filter options for the current dictionary scope.
 *
 * @return array<int,array{id:string,label:string}>
 */
function ll_tools_dictionary_get_source_filter_options(int $wordset_id = 0): array {
    static $request_cache = [];

    $cache_args = ['wordset_id' => $wordset_id];
    $cached = ll_tools_dictionary_browser_get_cached_payload('source_filter_options_fast', $cache_args, $request_cache);
    if (is_array($cached)) {
        return array_values(array_filter($cached, 'is_array'));
    }

    $options = [];
    if (function_exists('ll_tools_get_dictionary_source_registry')) {
        foreach (ll_tools_get_dictionary_source_registry() as $source) {
            if (!is_array($source)) {
                continue;
            }

            $source_id = ll_tools_dictionary_normalize_source_id((string) ($source['id'] ?? ''));
            $label = trim((string) ($source['label'] ?? ''));
            if ($source_id === '' || $label === '') {
                continue;
            }

            $options[$source_id] = [
                'id' => $source_id,
                'label' => $label,
            ];
        }
    }

    $options = array_values($options);

    return ll_tools_dictionary_browser_store_cached_payload(
        'source_filter_options_fast',
        $cache_args,
        $options,
        HOUR_IN_SECONDS,
        $request_cache
    );
}

/**
 * Collect available dialect filter options for the current dictionary scope.
 *
 * @return string[]
 */
function ll_tools_dictionary_get_dialect_filter_options(int $wordset_id = 0): array {
    static $request_cache = [];

    $cache_args = ['wordset_id' => $wordset_id];
    $cached = ll_tools_dictionary_browser_get_cached_payload('dialect_filter_options_fast', $cache_args, $request_cache);
    if (is_array($cached)) {
        return array_values(array_filter(array_map('strval', $cached)));
    }

    $dialects = [];
    if (function_exists('ll_tools_get_dictionary_source_registry')) {
        foreach (ll_tools_get_dictionary_source_registry() as $source) {
            if (!is_array($source)) {
                continue;
            }

            foreach ((array) ($source['default_dialects'] ?? []) as $dialect) {
                $label = trim((string) $dialect);
                $key = ll_tools_dictionary_normalize_dialect_key($label);
                if ($label === '' || $key === '') {
                    continue;
                }

                $dialects[$key] = $label;
            }
        }
    }

    $dialect_labels = array_values($dialects);
    usort($dialect_labels, static function (string $left, string $right): int {
        return function_exists('ll_tools_locale_compare_strings')
            ? ll_tools_locale_compare_strings($left, $right)
            : strnatcasecmp($left, $right);
    });

    return ll_tools_dictionary_browser_store_cached_payload(
        'dialect_filter_options_fast',
        $cache_args,
        $dialect_labels,
        HOUR_IN_SECONDS,
        $request_cache
    );
}

/**
 * Compare stored/requested language values loosely by label or code.
 */
function ll_tools_dictionary_language_matches(string $stored, string $requested): bool {
    $requested = trim((string) $requested);
    if ($requested === '' || strtolower($requested) === 'auto') {
        return true;
    }

    $stored = trim((string) $stored);
    if ($stored === '') {
        return true;
    }

    $normalize = static function (string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (function_exists('ll_tools_resolve_language_code_from_label')) {
            $resolved = (string) ll_tools_resolve_language_code_from_label($value, 'lower');
            if ($resolved !== '') {
                return $resolved;
            }
        }
        return strtolower($value);
    };

    return $normalize($stored) === $normalize($requested);
}

/**
 * Compute a small lookup score for one text candidate.
 */
function ll_tools_dictionary_lookup_text_score(string $candidate, string $term, int $wordset_id = 0): int {
    $candidate_lookup = ll_tools_dictionary_entry_normalize_lookup_value($candidate);
    $term_lookup = ll_tools_dictionary_entry_normalize_lookup_value($term);
    $candidate_norm = ll_tools_dictionary_normalize_search_text($candidate);
    $term_norm = ll_tools_dictionary_normalize_search_text($term);
    $has_close_config = ll_tools_dictionary_wordset_has_close_search_config($wordset_id);
    $candidate_close = $has_close_config ? ll_tools_dictionary_normalize_close_match_text($candidate, $wordset_id) : '';
    $term_close = $has_close_config ? ll_tools_dictionary_normalize_close_match_text($term, $wordset_id) : '';

    if ($candidate_lookup !== '' && $candidate_lookup === $term_lookup) {
        return 0;
    }
    if ($candidate_norm !== '' && $candidate_norm === $term_norm) {
        return 1;
    }
    if ($term_lookup !== '' && strpos($candidate_lookup, $term_lookup) === 0) {
        return 2;
    }
    if ($term_norm !== '' && strpos($candidate_norm, $term_norm) === 0) {
        return 3;
    }
    if ($term_lookup !== '' && strpos($candidate_lookup, $term_lookup) !== false) {
        return 4;
    }
    if ($term_norm !== '' && strpos($candidate_norm, $term_norm) !== false) {
        return 5;
    }
    if ($candidate_close !== '' && $term_close !== '' && $candidate_close === $term_close) {
        return 6;
    }
    if ($term_close !== '' && strpos($candidate_close, $term_close) === 0) {
        return 7;
    }
    if ($term_close !== '' && strpos($candidate_close, $term_close) !== false) {
        return 8;
    }

    return 99;
}

/**
 * Split one headword/alias string into unique searchable candidates.
 *
 * @return string[]
 */
function ll_tools_dictionary_split_lookup_candidates(string $value): array {
    $value = trim((string) $value);
    if ($value === '') {
        return [];
    }

    $parts = preg_split('/\s*(?:\||,|;|\/)\s*/u', $value, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($parts) || empty($parts)) {
        $parts = [$value];
    } else {
        array_unshift($parts, $value);
    }

    $unique = [];
    $seen = [];
    foreach ($parts as $part) {
        $part = trim((string) $part);
        $lookup = ll_tools_dictionary_entry_normalize_lookup_value($part);
        if ($part === '' || $lookup === '' || isset($seen[$lookup])) {
            continue;
        }

        $seen[$lookup] = true;
        $unique[] = $part;
    }

    return $unique;
}

/**
 * Collect searchable headword candidates for one dictionary entry.
 *
 * @param array<int,array<string,mixed>> $senses Entry senses.
 * @return string[]
 */
function ll_tools_dictionary_get_entry_headword_candidates(int $entry_id, array $senses): array {
    $candidates = [];
    $seen = [];

    $append = static function (string $candidate) use (&$candidates, &$seen): void {
        $candidate = trim($candidate);
        $lookup = ll_tools_dictionary_entry_normalize_lookup_value($candidate);
        if ($candidate === '' || $lookup === '' || isset($seen[$lookup])) {
            return;
        }

        $seen[$lookup] = true;
        $candidates[] = $candidate;
    };

    foreach (ll_tools_dictionary_split_lookup_candidates((string) get_the_title($entry_id)) as $candidate) {
        $append($candidate);
    }

    foreach ($senses as $sense) {
        if (!is_array($sense)) {
            continue;
        }

        foreach (['raw_headword', 'title_keys'] as $field) {
            foreach (ll_tools_dictionary_split_lookup_candidates((string) ($sense[$field] ?? '')) as $candidate) {
                $append($candidate);
            }
        }
        foreach (ll_tools_dictionary_sanitize_text_list($sense['headword_forms'] ?? []) as $candidate) {
            $append($candidate);
        }
    }

    return $candidates;
}

/**
 * Collect searchable translation candidates for one dictionary entry.
 *
 * @param array<int,array<string,mixed>> $senses Entry senses.
 * @return string[]
 */
function ll_tools_dictionary_get_entry_translation_candidates(array $senses, string $requested_language = 'auto'): array {
    $candidates = [];
    $seen = [];
    $allow_fallback = ($requested_language === '' || strtolower($requested_language) === 'auto');

    foreach ($senses as $sense) {
        if (!is_array($sense)) {
            continue;
        }

        foreach (ll_tools_dictionary_get_sense_lookup_candidates($sense, $requested_language, $allow_fallback) as $candidate) {
            $candidate = trim((string) $candidate);
            $lookup = ll_tools_dictionary_entry_normalize_lookup_value($candidate);
            if ($candidate === '' || $lookup === '' || isset($seen[$lookup])) {
                continue;
            }

            $seen[$lookup] = true;
            $candidates[] = $candidate;
        }
    }

    return $candidates;
}

/**
 * Build one sortable search-rank tuple for a dictionary entry across selected scopes.
 *
 * @param string[]|string $scopes
 * @return array{bucket:int,secondary_score:int,title_exact_priority:int,secondary_length:int,title:string}
 */
function ll_tools_dictionary_get_entry_search_rank_for_scopes(int $entry_id, string $term, $scopes = ['all'], int $wordset_id = 0): array {
    static $request_cache = [];

    $normalized_scopes = ll_tools_dictionary_normalize_search_scopes($scopes);
    if (ll_tools_dictionary_search_scopes_use_all($normalized_scopes)) {
        return ll_tools_dictionary_get_entry_search_rank($entry_id, $term, 'all', $wordset_id);
    }

    if (count($normalized_scopes) === 1) {
        return ll_tools_dictionary_get_entry_search_rank($entry_id, $term, (string) $normalized_scopes[0], $wordset_id);
    }

    $cache_key = $entry_id . ':' . max(0, $wordset_id) . ':' . ll_tools_dictionary_get_close_match_config_hash($wordset_id) . ':' . implode('|', $normalized_scopes) . ':' . ll_tools_dictionary_entry_normalize_lookup_value($term);
    if ($cache_key !== '' && isset($request_cache[$cache_key]) && is_array($request_cache[$cache_key])) {
        return $request_cache[$cache_key];
    }

    $best_rank = [
        'bucket' => 9,
        'secondary_score' => 99,
        'title_exact_priority' => 1,
        'secondary_length' => PHP_INT_MAX,
        'title' => trim((string) get_the_title($entry_id)),
    ];

    foreach ($normalized_scopes as $scope) {
        $rank = ll_tools_dictionary_get_entry_search_rank($entry_id, $term, (string) $scope, $wordset_id);
        $is_better = false;

        foreach (['bucket', 'secondary_score', 'title_exact_priority', 'secondary_length'] as $field) {
            $current = (int) ($rank[$field] ?? 0);
            $best = (int) ($best_rank[$field] ?? 0);
            if ($current < $best) {
                $is_better = true;
                break;
            }
            if ($current > $best) {
                break;
            }
        }

        if ($is_better) {
            $best_rank = $rank;
        }
    }

    if ($cache_key !== '') {
        $request_cache[$cache_key] = $best_rank;
    }

    return $best_rank;
}

/**
 * Build one sortable search-rank tuple for a dictionary entry.
 *
 * @return array{bucket:int,secondary_score:int,title_exact_priority:int,secondary_length:int,title:string}
 */
function ll_tools_dictionary_get_entry_search_rank(int $entry_id, string $term, string $scope = 'all', int $wordset_id = 0): array {
    static $request_cache = [];

    $entry_id = (int) $entry_id;
    $term = trim((string) $term);
    $scope = ll_tools_dictionary_normalize_search_scope($scope);
    $wordset_id = max(0, (int) $wordset_id);
    $cache_key = $entry_id . ':' . $wordset_id . ':' . ll_tools_dictionary_get_close_match_config_hash($wordset_id) . ':' . $scope . ':' . ll_tools_dictionary_entry_normalize_lookup_value($term);
    if ($cache_key !== '' && isset($request_cache[$cache_key]) && is_array($request_cache[$cache_key])) {
        return $request_cache[$cache_key];
    }

    $measure_length = static function (string $value): int {
        return function_exists('mb_strlen') ? (int) mb_strlen($value, 'UTF-8') : strlen($value);
    };

    $title = trim((string) get_the_title($entry_id));
    $term_lookup = ll_tools_dictionary_entry_normalize_lookup_value($term);
    $title_lookup = ll_tools_dictionary_entry_normalize_lookup_value($title);
    $title_exact_priority = ($term_lookup !== '' && $title_lookup === $term_lookup) ? 0 : 1;
    $title_length = $title !== '' ? $measure_length($title) : PHP_INT_MAX;
    $senses = ll_tools_get_dictionary_entry_senses($entry_id);
    $translation_language = ll_tools_dictionary_search_scope_translation_language($scope);
    $use_headword = ($scope === 'all' || ll_tools_dictionary_search_scope_uses_headword($scope));
    $use_translation = ($scope === 'all' || $translation_language !== '');
    $headword_candidates = $use_headword
        ? ll_tools_dictionary_get_entry_headword_candidates($entry_id, $senses)
        : [];
    $translation_candidates = $use_translation
        ? ll_tools_dictionary_get_entry_translation_candidates($senses, $translation_language !== '' ? $translation_language : 'auto')
        : [];

    $headword_score = 99;
    $headword_length = PHP_INT_MAX;
    $headword_variants = ll_tools_dictionary_zza_headword_variants($term_lookup, $scope);
    foreach ($headword_candidates as $candidate) {
        $score = ll_tools_dictionary_lookup_text_score($candidate, $term, $wordset_id);
        if ($score > 0 && $headword_variants) {
            $literal = ll_tools_dictionary_entry_normalize_lookup_value($candidate);
            foreach ($headword_variants as $variant) {
                if ($literal === $variant) {
                    $score = 1;
                    break;
                }
                if (strpos($literal, $variant) === 0) {
                    $score = min(3, $score);
                }
            }
        }
        $length = $measure_length($candidate);
        if ($score < $headword_score || ($score === $headword_score && $length < $headword_length)) {
            $headword_score = $score;
            $headword_length = $length;
        }
    }

    $translation_score = 99;
    $translation_length = PHP_INT_MAX;
    foreach ($translation_candidates as $candidate) {
        $score = ll_tools_dictionary_lookup_text_score($candidate, $term, $wordset_id);
        $length = $measure_length($candidate);
        if ($score < $translation_score || ($score === $translation_score && $length < $translation_length)) {
            $translation_score = $score;
            $translation_length = $length;
        }
    }

    $search_index = ($scope === 'all')
        ? trim((string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY, true))
        : '';
    $fulltext_score = $search_index !== '' ? ll_tools_dictionary_lookup_text_score($search_index, $term, $wordset_id) : 99;

    $bucket = 9;
    $secondary_score = $fulltext_score;
    $secondary_length = $title_length;

    if ($headword_score <= 1) {
        $bucket = 0;
        $secondary_score = $headword_score;
        $secondary_length = $headword_length;
    } elseif ($translation_score <= 1) {
        $bucket = 1;
        $secondary_score = $translation_score;
        $secondary_length = $translation_length;
    } elseif ($headword_score <= 3) {
        $bucket = 2;
        $secondary_score = $headword_score;
        $secondary_length = $headword_length;
    } elseif ($translation_score <= 3) {
        $bucket = 3;
        $secondary_score = $translation_score;
        $secondary_length = $translation_length;
    } elseif ($headword_score <= 5) {
        $bucket = 4;
        $secondary_score = $headword_score;
        $secondary_length = $headword_length;
    } elseif ($translation_score <= 5) {
        $bucket = 5;
        $secondary_score = $translation_score;
        $secondary_length = $translation_length;
    } elseif ($headword_score <= 8) {
        $bucket = 6;
        $secondary_score = $headword_score;
        $secondary_length = $headword_length;
    } elseif ($translation_score <= 8) {
        $bucket = 7;
        $secondary_score = $translation_score;
        $secondary_length = $translation_length;
    } elseif ($fulltext_score <= 5) {
        $bucket = 8;
        $secondary_score = $fulltext_score;
        $secondary_length = $title_length;
    }

    $rank = [
        'bucket' => $bucket,
        'secondary_score' => $secondary_score,
        'title_exact_priority' => $title_exact_priority,
        'secondary_length' => $secondary_length,
        'title' => $title,
    ];

    if ($cache_key !== '') {
        $request_cache[$cache_key] = $rank;
    }

    return $rank;
}

/**
 * Collect lookup candidates from one sense for a requested language.
 *
 * @return string[]
 */
function ll_tools_dictionary_get_sense_lookup_candidates(array $sense, string $requested_language = '', bool $allow_fallback = true): array {
    $requested_language = trim((string) $requested_language);
    $requested_language_key = ll_tools_dictionary_normalize_language_key($requested_language);
    $translations = ll_tools_dictionary_get_sense_translations($sense);
    $candidates = [];

    if ($requested_language === '' || strtolower($requested_language) === 'auto') {
        foreach ($translations as $text) {
            $text = trim((string) $text);
            if ($text !== '') {
                $candidates[] = $text;
            }
        }
        foreach (ll_tools_dictionary_sanitize_text_list($sense['reversal_terms'] ?? []) as $text) {
            if ($text !== '') {
                $candidates[] = $text;
            }
        }
    } elseif ($requested_language_key !== '' && !empty($translations[$requested_language_key])) {
        $candidates[] = (string) $translations[$requested_language_key];
    }

    $definition = trim((string) ($sense['definition'] ?? ''));
    $def_lang_key = ll_tools_dictionary_normalize_language_key((string) ($sense['def_lang'] ?? ''));
    if ($definition !== '' && (
        empty($translations)
        || $requested_language === ''
        || strtolower($requested_language) === 'auto'
        || $requested_language_key === ''
        || $def_lang_key === ''
        || $def_lang_key === $requested_language_key
    )) {
        $candidates[] = $definition;
    }

    if ($allow_fallback && empty($candidates)) {
        $fallback = ll_tools_dictionary_get_preferred_translation_text(
            $sense,
            $requested_language_key !== '' ? [$requested_language_key] : [],
            true
        );
        if ($fallback !== '') {
            $candidates[] = $fallback;
        }
    }

    $unique = [];
    $seen = [];
    foreach ($candidates as $candidate) {
        $candidate = trim((string) $candidate);
        $lookup = ll_tools_dictionary_entry_normalize_lookup_value($candidate);
        if ($candidate === '' || $lookup === '' || isset($seen[$lookup])) {
            continue;
        }
        $seen[$lookup] = true;
        $unique[] = $candidate;
    }

    return $unique;
}

/**
 * Build a short translation summary for a requested language, if available.
 *
 * @param array<int,array<string,mixed>> $senses Sense list.
 */
function ll_tools_dictionary_build_requested_translation_summary(array $senses, string $language = ''): string {
    $language = trim((string) $language);
    $values = [];
    $seen = [];

    foreach ($senses as $sense) {
        foreach (ll_tools_dictionary_get_sense_lookup_candidates((array) $sense, $language, false) as $candidate) {
            $lookup = ll_tools_dictionary_entry_normalize_lookup_value($candidate);
            if ($lookup === '' || isset($seen[$lookup])) {
                continue;
            }
            $seen[$lookup] = true;
            $values[] = $candidate;
            if (count($values) >= 3) {
                break 2;
            }
        }
    }

    if (!empty($values)) {
        return implode('; ', $values);
    }

    if ($language === '' || strtolower($language) === 'auto') {
        return ll_tools_dictionary_build_translation_summary($senses);
    }

    return '';
}

/**
 * Lookup the best dictionary translation suggestion from ll_dictionary_entry posts.
 */
function ll_tools_dictionary_lookup_best($word, $source_lang, $target_lang, $reverse = false): ?string {
    $term = trim((string) $word);
    if ($term === '' || !function_exists('ll_tools_dictionary_query_entries')) {
        return null;
    }

    $results = ll_tools_dictionary_query_entries([
        'search' => $term,
        'per_page' => 40,
        'page' => 1,
        'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
        'sense_limit' => 8,
        'linked_word_limit' => 0,
        'preferred_languages' => !$reverse ? [(string) $target_lang] : [(string) $source_lang],
    ]);

    $items = (array) ($results['items'] ?? []);
    if (empty($items)) {
        return null;
    }

    $best_score = 999;
    $best_value = null;

    foreach ($items as $item) {
        $entry_id = (int) ($item['id'] ?? 0);
        if ($entry_id <= 0) {
            continue;
        }

        $entry_lang = (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_ENTRY_LANG_META_KEY, true);
        if ($reverse) {
            if (!ll_tools_dictionary_language_matches($entry_lang, (string) $target_lang)) {
                continue;
            }
        } else {
            if (!ll_tools_dictionary_language_matches($entry_lang, (string) $source_lang)) {
                continue;
            }
        }

        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        $score = 99;
        $candidate_value = '';

        if ($reverse) {
            foreach ($senses as $sense) {
                if (!ll_tools_dictionary_language_matches((string) ($sense['entry_lang'] ?? $entry_lang), (string) $target_lang)) {
                    continue;
                }

                foreach (ll_tools_dictionary_get_sense_lookup_candidates((array) $sense, (string) $source_lang, false) as $definition) {
                    $def_score = ll_tools_dictionary_lookup_text_score($definition, $term);
                    if ($def_score < $score) {
                        $score = $def_score;
                    }
                }
            }

            if ($score < 99) {
                $candidate_value = trim((string) ($item['title'] ?? ''));
            }
        } else {
            $score = ll_tools_dictionary_lookup_text_score((string) ($item['title'] ?? ''), $term);
            $candidate_value = ll_tools_dictionary_build_requested_translation_summary($senses, (string) $target_lang);
            if ($candidate_value === '' && (trim((string) $target_lang) === '' || strtolower(trim((string) $target_lang)) === 'auto')) {
                $candidate_value = (string) ($item['translation'] ?? '');
            }
            if ($candidate_value === '' && (trim((string) $target_lang) === '' || strtolower(trim((string) $target_lang)) === 'auto')) {
                $candidate_value = ll_tools_dictionary_build_translation_summary($senses);
            }
        }

        if ($candidate_value === '' || $score >= 99) {
            continue;
        }

        if ($score < $best_score) {
            $best_score = $score;
            $best_value = $candidate_value;
        }
    }

    return ($best_value !== null && trim((string) $best_value) !== '') ? trim((string) $best_value) : null;
}

/**
 * Show imported senses on the dictionary entry edit screen.
 */
function ll_tools_dictionary_entry_add_imported_senses_metabox(): void {
    add_meta_box(
        'll-tools-dictionary-entry-imported-senses',
        __('Imported Senses', 'll-tools-text-domain'),
        'll_tools_dictionary_entry_render_imported_senses_metabox',
        'll_dictionary_entry',
        'normal',
        'default'
    );
}
add_action('add_meta_boxes_ll_dictionary_entry', 'll_tools_dictionary_entry_add_imported_senses_metabox');

/**
 * Render imported senses metabox content.
 */
function ll_tools_dictionary_entry_render_imported_senses_metabox($post): void {
    if (!($post instanceof WP_Post) || $post->post_type !== 'll_dictionary_entry') {
        return;
    }
    if (!current_user_can('view_ll_tools')) {
        return;
    }

    $senses = ll_tools_get_dictionary_entry_senses((int) $post->ID);
    if (empty($senses)) {
        echo '<p>' . esc_html__('No structured senses have been imported for this entry yet.', 'll-tools-text-domain') . '</p>';
        return;
    }

    echo '<div class="widefat striped" style="border:1px solid #dcdcde;border-radius:6px;overflow:hidden;">';
    echo '<table class="widefat striped" style="border:0;margin:0;">';
    echo '<thead><tr>';
    echo '<th>' . esc_html__('Glosses', 'll-tools-text-domain') . '</th>';
    echo '<th>' . esc_html__('Type', 'll-tools-text-domain') . '</th>';
    echo '<th>' . esc_html__('Gender/Number', 'll-tools-text-domain') . '</th>';
    echo '<th>' . esc_html__('Parent', 'll-tools-text-domain') . '</th>';
    echo '<th>' . esc_html__('Page', 'll-tools-text-domain') . '</th>';
    echo '<th>' . esc_html__('Source', 'll-tools-text-domain') . '</th>';
    echo '<th>' . esc_html__('Examples', 'll-tools-text-domain') . '</th>';
    echo '</tr></thead><tbody>';

    foreach ($senses as $sense) {
        $gloss_lines = [];
        foreach (ll_tools_dictionary_get_sense_translations((array) $sense) as $language => $text) {
            $text = trim((string) $text);
            if ($text === '') {
                continue;
            }

            $label = ll_tools_dictionary_get_language_label((string) $language);
            $line = $label !== ''
                ? '<strong>' . esc_html($label) . ':</strong> ' . esc_html($text)
                : esc_html($text);
            $gloss_lines[] = $line;
        }

        if (empty($gloss_lines)) {
            $definition = trim((string) ($sense['definition'] ?? ''));
            if ($definition !== '') {
                $gloss_lines[] = esc_html($definition);
            }
        }

        $source_parts = [];
        foreach (['source_dictionary', 'source_entry', 'source_row_idx'] as $source_field) {
            $value = trim((string) ($sense[$source_field] ?? ''));
            if ($value !== '') {
                $source_parts[] = $value;
            }
        }

        $example_lines = [];
        $examples = ll_tools_dictionary_sanitize_text_list($sense['examples'] ?? []);
        $translations = ll_tools_dictionary_sanitize_text_list($sense['example_translations'] ?? []);
        foreach ($examples as $index => $example) {
            $line = esc_html($example);
            $translation = trim((string) ($translations[$index] ?? ''));
            if ($translation !== '') {
                $line .= '<br><span style="opacity:.78;">' . esc_html($translation) . '</span>';
            }
            $example_lines[] = $line;
        }

        echo '<tr>';
        echo '<td>' . wp_kses_post(implode('<br>', $gloss_lines)) . '</td>';
        echo '<td>' . esc_html((string) ($sense['entry_type'] ?? '')) . '</td>';
        echo '<td>' . esc_html((string) ($sense['gender_number'] ?? '')) . '</td>';
        echo '<td>' . esc_html((string) ($sense['parent'] ?? '')) . '</td>';
        echo '<td>' . esc_html((string) ($sense['page_number'] ?? '')) . '</td>';
        echo '<td>' . esc_html(implode(' | ', $source_parts)) . '</td>';
        echo '<td>' . wp_kses_post(implode('<br><br>', $example_lines)) . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table></div>';
}
