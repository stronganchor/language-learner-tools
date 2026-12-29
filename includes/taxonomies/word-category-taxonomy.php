<?php
if (!defined('WPINC')) { die; }

require_once __DIR__ . '/../lib/complete-source-reads.php';
require_once __DIR__ . '/../lib/site-request-cache.php';

if (!defined('LL_TOOLS_CATEGORY_VISIBILITY_META_KEY')) {
    define('LL_TOOLS_CATEGORY_VISIBILITY_META_KEY', 'll_category_visibility');
}
if (!defined('LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY')) {
    define('LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY', 'll_category_visibility_override');
}
if (!defined('LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY')) {
    define('LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY', 'll_category_access_user_ids');
}
if (!defined('LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY')) {
    define('LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY', 'll_category_enabled_games');
}
if (!defined('LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY')) {
    define('LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY', 'll_category_lineup_word_order');
}
if (!defined('LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY')) {
    define('LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY', 'll_category_lineup_direction');
}
if (!defined('LL_TOOLS_CATEGORY_CARD_REFERENCE_URL_META_KEY')) {
    define('LL_TOOLS_CATEGORY_CARD_REFERENCE_URL_META_KEY', 'll_category_card_reference_url');
}
if (!defined('LL_TOOLS_CATEGORY_CARD_REFERENCE_LABEL_META_KEY')) {
    define('LL_TOOLS_CATEGORY_CARD_REFERENCE_LABEL_META_KEY', 'll_category_card_reference_label');
}

function ll_tools_normalize_category_visibility($value): string {
    $visibility = sanitize_key((string) $value);
    return ($visibility === 'private') ? 'private' : 'public';
}

/**
 * Keep optional category-card references portable and safe.
 *
 * Site-relative paths must begin with one slash. Absolute references are
 * limited to HTTP(S); protocol-relative and executable schemes are rejected.
 */
function ll_tools_sanitize_category_card_reference_url($value): string {
    $url = trim((string) $value);
    if ($url === '' || strlen($url) > 2048) {
        return '';
    }

    if (strpos($url, '/') === 0) {
        if (strpos($url, '//') === 0) {
            return '';
        }

        $parts = wp_parse_url($url);
        if (
            $parts === false
            || isset($parts['scheme'])
            || isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            return '';
        }

        return esc_url_raw($url);
    }

    $sanitized = esc_url_raw($url, ['http', 'https']);
    $scheme = strtolower((string) wp_parse_url($sanitized, PHP_URL_SCHEME));
    return $sanitized !== '' && in_array($scheme, ['http', 'https'], true)
        ? $sanitized
        : '';
}

function ll_tools_sanitize_category_card_reference_label($value): string {
    $label = sanitize_text_field((string) $value);
    if (function_exists('mb_substr')) {
        return mb_substr($label, 0, 160);
    }

    return substr($label, 0, 160);
}

/**
 * Read the reference configured on this exact category term.
 *
 * Deliberately do not fall back to isolation-source metadata: a card reference
 * is presentation for one wordset-owned category, not shared category data.
 *
 * @return array{url:string,label:string}
 */
function ll_tools_get_category_card_reference_link($category, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $term = ll_tools_resolve_word_category_term($category);
    if (!($term instanceof WP_Term)) {
        return [
            'url' => '',
            'label' => '',
        ];
    }

    $wpdb->last_error = '';
    $url = get_term_meta((int) $term->term_id, LL_TOOLS_CATEGORY_CARD_REFERENCE_URL_META_KEY, true);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [
            'url' => '',
            'label' => '',
        ];
    }

    $url = ll_tools_sanitize_category_card_reference_url($url);
    if ($url === '') {
        return [
            'url' => '',
            'label' => '',
        ];
    }

    $wpdb->last_error = '';
    $label = get_term_meta((int) $term->term_id, LL_TOOLS_CATEGORY_CARD_REFERENCE_LABEL_META_KEY, true);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [
            'url' => '',
            'label' => '',
        ];
    }

    $label = ll_tools_sanitize_category_card_reference_label($label);
    return [
        'url' => $url,
        'label' => $label !== '' ? $label : __('Reference', 'll-tools-text-domain'),
    ];
}

/**
 * Resolve a word-category reference and report whether every required read completed.
 *
 * @param mixed     $category Category term object, term ID, slug, or display name.
 * @param bool|null $complete Set false when a database-backed term lookup fails.
 */
function ll_tools_resolve_word_category_term($category, ?bool &$complete = null): ?WP_Term {
    global $wpdb;

    $complete = true;
    if ($category instanceof WP_Term) {
        return ($category->taxonomy === 'word-category') ? $category : null;
    }

    if (is_numeric($category)) {
        $wpdb->last_error = '';
        $term = get_term((int) $category, 'word-category');
        if ($wpdb->last_error !== '') {
            $complete = false;
            return null;
        }
        return ($term instanceof WP_Term && !is_wp_error($term)) ? $term : null;
    }

    if (!is_string($category)) {
        return null;
    }

    $category = trim($category);
    if ($category === '') {
        return null;
    }

    return ll_tools_find_term_by_slug_or_name($category, 'word-category', $complete);
}

function ll_tools_resolve_word_category_term_id($category, ?bool &$complete = null): int {
    $term = ll_tools_resolve_word_category_term($category, $complete);
    return ($term instanceof WP_Term) ? (int) $term->term_id : 0;
}

/**
 * Read category term meta, falling back to the source category when an isolated
 * wordset-owned copy has not stored an explicit override yet.
 *
 * @param WP_Term $term
 * @param string  $meta_key
 * @param bool      $fallback_when_empty Whether an empty stored value should also fall back.
 * @param bool|null $complete            Set false when any source read fails.
 * @return mixed
 */
function ll_tools_get_category_meta_with_source_fallback(
    WP_Term $term,
    string $meta_key,
    bool $fallback_when_empty = false,
    ?bool &$complete = null
) {
    global $wpdb;

    $complete = true;
    $term_id = (int) $term->term_id;
    $wpdb->last_error = '';
    $value = get_term_meta($term_id, $meta_key, true);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return $value;
    }

    $wpdb->last_error = '';
    $has_local_value = metadata_exists('term', $term_id, $meta_key);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return $value;
    }

    if ($has_local_value && (!$fallback_when_empty || $value !== '')) {
        return $value;
    }

    if (
        !function_exists('ll_tools_get_category_wordset_owner_id')
        || !function_exists('ll_tools_get_category_isolation_source_id')
    ) {
        return $value;
    }

    $owner_complete = true;
    $owner_wordset_id = (int) ll_tools_get_category_wordset_owner_id($term, $owner_complete);
    if (!$owner_complete) {
        $complete = false;
        return $value;
    }

    $source_complete = true;
    $source_term_id = (int) ll_tools_get_category_isolation_source_id($term, $source_complete);
    if (!$source_complete) {
        $complete = false;
        return $value;
    }
    if ($owner_wordset_id > 0 && $source_term_id > 0 && $source_term_id !== $term_id) {
        $wpdb->last_error = '';
        $source_has_value = metadata_exists('term', $source_term_id, $meta_key);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return $value;
        }
        if ($source_has_value) {
            $wpdb->last_error = '';
            $source_value = get_term_meta($source_term_id, $meta_key, true);
            if ($wpdb->last_error !== '') {
                $complete = false;
                return $value;
            }
            return $source_value;
        }
    }

    // Ownership is often assigned after creation. Resolve the default at read
    // time, after both local and inherited overrides (including []) have won.
    if ($meta_key === LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY && !$has_local_value
        && ll_tools_wordset_auto_picture_games($owner_wordset_id, $complete)) {
        return ['space-shooter', 'bubble-pop'];
    }
    return $value;
}

/**
 * Normalize a category reference for quiz/count queries.
 *
 * @param mixed $category Category term object, term ID, slug, or display name.
 * @return array{
 *     term:?WP_Term,
 *     term_id:int,
 *     slug:string,
 *     label:string,
 *     query_field:string,
 *     query_terms:mixed
 * }
 */
function ll_tools_get_word_category_query_context($category): array {
    $term = ll_tools_resolve_word_category_term($category);
    if ($term instanceof WP_Term) {
        $term_id = (int) $term->term_id;
        return [
            'term' => $term,
            'term_id' => $term_id,
            'slug' => (string) $term->slug,
            'label' => (string) $term->name,
            'query_field' => 'term_id',
            'query_terms' => [$term_id],
        ];
    }

    $raw_label = is_scalar($category) ? trim((string) $category) : '';

    return [
        'term' => null,
        'term_id' => 0,
        'slug' => sanitize_title($raw_label),
        'label' => $raw_label,
        'query_field' => 'name',
        'query_terms' => $raw_label,
    ];
}

function ll_tools_remap_word_category_query_context_for_wordset(array $category_context, array $wordset_terms): array {
    if (count($wordset_terms) !== 1 || !function_exists('ll_tools_get_effective_category_id_for_wordset')) {
        return $category_context;
    }

    $term = $category_context['term'] ?? null;
    if (!($term instanceof WP_Term) || $term->taxonomy !== 'word-category') {
        return $category_context;
    }

    $term_id = (int) ($category_context['term_id'] ?? 0);
    $wordset_id = (int) ($wordset_terms[0] ?? 0);
    if ($term_id <= 0 || $wordset_id <= 0) {
        return $category_context;
    }

    $effective_term_id = (int) ll_tools_get_effective_category_id_for_wordset($term_id, $wordset_id, true);
    if ($effective_term_id <= 0 || $effective_term_id === $term_id) {
        return $category_context;
    }

    $effective_term = get_term($effective_term_id, 'word-category');
    if (!($effective_term instanceof WP_Term) || is_wp_error($effective_term)) {
        return $category_context;
    }

    return [
        'term' => $effective_term,
        'term_id' => (int) $effective_term->term_id,
        'slug' => (string) $effective_term->slug,
        'label' => (string) $effective_term->name,
        'query_field' => 'term_id',
        'query_terms' => [(int) $effective_term->term_id],
    ];
}

function ll_tools_get_word_category_query_context_for_wordsets($category, array $wordset_terms = []): array {
    $wordset_terms = array_values(array_filter(array_map('intval', $wordset_terms), static function (int $id): bool {
        return $id > 0;
    }));

    return ll_tools_remap_word_category_query_context_for_wordset(
        ll_tools_get_word_category_query_context($category),
        $wordset_terms
    );
}

function ll_tools_resolve_word_category_term_for_wordsets($category, array $wordset_terms = []): ?WP_Term {
    $context = ll_tools_get_word_category_query_context_for_wordsets($category, $wordset_terms);
    $term = $context['term'] ?? null;

    return ($term instanceof WP_Term && !is_wp_error($term) && $term->taxonomy === 'word-category')
        ? $term
        : null;
}

function ll_tools_get_word_category_ids_for_wordset_posts(
    int $wordset_id,
    array $post_types = ['words'],
    array $post_statuses = ['publish'],
    int $category_id = 0
): array {
    global $wpdb;

    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return [];
    }

    $post_types = array_values(array_unique(array_filter(array_map('strval', $post_types), static function (string $value): bool {
        return $value !== '';
    })));
    $post_statuses = array_values(array_unique(array_filter(array_map('strval', $post_statuses), static function (string $value): bool {
        return $value !== '';
    })));
    if (empty($post_types) || empty($post_statuses)) {
        return [];
    }

    $cache_key = 'll_word_category_ids_for_wordset_posts_' . md5(wp_json_encode([
        'wordset_id' => $wordset_id,
        'post_types' => $post_types,
        'post_statuses' => $post_statuses,
    ]));

    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);
    if ($category_id <= 0 && isset($request_cache[$cache_key])) {
        return $request_cache[$cache_key];
    }

    $type_placeholders = implode(',', array_fill(0, count($post_types), '%s'));
    $status_placeholders = implode(',', array_fill(0, count($post_statuses), '%s'));

    $sql = "
        SELECT DISTINCT tt_cat.term_id
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} tr_ws ON tr_ws.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} tt_ws ON tt_ws.term_taxonomy_id = tr_ws.term_taxonomy_id
        INNER JOIN {$wpdb->term_relationships} tr_cat ON tr_cat.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} tt_cat ON tt_cat.term_taxonomy_id = tr_cat.term_taxonomy_id
        WHERE p.post_type IN ({$type_placeholders})
          AND p.post_status IN ({$status_placeholders})
          AND tt_ws.taxonomy = 'wordset'
          AND tt_ws.term_id = %d
          AND tt_cat.taxonomy = 'word-category'
    ";

    $params = array_merge($post_types, $post_statuses, [$wordset_id]);
    if ($category_id > 0) {
        $sql .= ' AND tt_cat.term_id = %d LIMIT 1';
        $params[] = $category_id;
    }
    $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare($sql, $params)));
    $ids = array_values(array_unique(array_filter($ids, static function (int $id): bool {
        return $id > 0;
    })));

    if ($category_id <= 0 && $wpdb->last_error === '') {
        $request_cache[$cache_key] = $ids;
    }
    return $ids;
}

/**
 * Return category IDs that belong to a wordset without hydrating its posts.
 *
 * The scope includes explicitly owned categories, categories used by scoped
 * word posts, and categories assigned to wordset-owned image posts.
 *
 * @param array<string,mixed> $args Scope options. An optional category_id constrains source relations before remapping.
 * @return int[]
 */
function ll_tools_get_word_category_ids_for_wordset_scope(int $wordset_id, array $args = []): array {
    global $wpdb;

    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return [];
    }

    $args = wp_parse_args($args, [
        'post_types' => ['words'],
        'post_statuses' => ['publish', 'draft', 'pending', 'future', 'private'],
        'include_owned' => true,
        'include_word_images' => true,
        'remap_effective' => true,
        'category_id' => 0,
    ]);
    $category_filter_id = max(0, (int) $args['category_id']);
    $post_types = array_values(array_unique(array_filter(array_map('strval', (array) $args['post_types']))));
    $post_statuses = array_values(array_unique(array_filter(array_map('strval', (array) $args['post_statuses']))));
    if (empty($post_types) || empty($post_statuses)) {
        return [];
    }

    $category_ids = [];
    $owner_meta_key = defined('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY')
        ? (string) LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY
        : 'll_wordset_owner_id';

    if (!empty($args['include_owned'])) {
        $owned_args = [
            'taxonomy' => 'word-category',
            'hide_empty' => false,
            'fields' => 'ids',
            'meta_query' => [
                [
                    'key' => $owner_meta_key,
                    'value' => $wordset_id,
                    'compare' => '=',
                    'type' => 'NUMERIC',
                ],
            ],
        ];
        if ($category_filter_id > 0) {
            $owned_args['include'] = [$category_filter_id];
        }
        $owned_ids = get_terms($owned_args);
        if (!is_wp_error($owned_ids)) {
            $category_ids = array_merge($category_ids, array_map('intval', (array) $owned_ids));
        }
    }

    $category_ids = array_merge(
        $category_ids,
        ll_tools_get_word_category_ids_for_wordset_posts($wordset_id, $post_types, $post_statuses, $category_filter_id)
    );

    if (!empty($args['include_word_images']) && defined('LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY')) {
        $status_placeholders = implode(',', array_fill(0, count($post_statuses), '%s'));
        $sql = "
            SELECT DISTINCT tt_cat.term_id
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm_owner
                ON pm_owner.post_id = p.ID
               AND pm_owner.meta_key = %s
               AND CAST(pm_owner.meta_value AS UNSIGNED) = %d
            INNER JOIN {$wpdb->term_relationships} tr_cat ON tr_cat.object_id = p.ID
            INNER JOIN {$wpdb->term_taxonomy} tt_cat ON tt_cat.term_taxonomy_id = tr_cat.term_taxonomy_id
            WHERE p.post_type = %s
              AND p.post_status IN ({$status_placeholders})
              AND tt_cat.taxonomy = %s
        ";
        $params = array_merge(
            [(string) LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY, $wordset_id, 'word_images'],
            $post_statuses,
            ['word-category']
        );
        if ($category_filter_id > 0) {
            $sql .= ' AND tt_cat.term_id = %d LIMIT 1';
            $params[] = $category_filter_id;
        }
        $image_category_ids = $wpdb->get_col($wpdb->prepare($sql, $params));
        $category_ids = array_merge($category_ids, array_map('intval', (array) $image_category_ids));
    }

    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));

    if (!empty($args['remap_effective']) && function_exists('ll_tools_get_effective_category_id_for_wordset')) {
        $effective_ids = [];
        foreach ($category_ids as $category_id) {
            $effective_id = (int) ll_tools_get_effective_category_id_for_wordset($category_id, $wordset_id, false);
            $effective_ids[] = $effective_id > 0 ? $effective_id : $category_id;
        }
        $category_ids = array_values(array_unique(array_filter(array_map('intval', $effective_ids))));
    }

    sort($category_ids, SORT_NUMERIC);
    return $category_ids;
}

function ll_tools_get_word_category_selector_rows(int $wordset_id = 0, array $args = []): array {
    $args = wp_parse_args($args, [
        'post_types' => ['words'],
        'post_statuses' => ['publish'],
        'include_uncategorized' => false,
    ]);

    $wordset_id = (int) $wordset_id;
    $category_ids = [];
    if ($wordset_id > 0) {
        $category_ids = ll_tools_get_word_category_ids_for_wordset_posts(
            $wordset_id,
            (array) $args['post_types'],
            (array) $args['post_statuses']
        );
        if (empty($category_ids)) {
            return [];
        }
    }

    $term_query = [
        'taxonomy'   => 'word-category',
        'hide_empty' => false,
    ];
    if (!empty($category_ids)) {
        $term_query['include'] = $category_ids;
    }

    $terms = get_terms($term_query);
    if (is_wp_error($terms)) {
        return [];
    }

    if (function_exists('ll_tools_filter_category_terms_for_user')) {
        $terms = ll_tools_filter_category_terms_for_user((array) $terms);
    }

    $include_uncategorized = !empty($args['include_uncategorized']);
    $terms = array_values(array_filter((array) $terms, static function ($term) use ($include_uncategorized): bool {
        if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
            return false;
        }
        if (!$include_uncategorized && (string) $term->slug === 'uncategorized') {
            return false;
        }
        return true;
    }));
    if (empty($terms)) {
        return [];
    }

    if ($wordset_id > 0) {
        usort($terms, static function (WP_Term $left, WP_Term $right) use ($wordset_id): int {
            $left_label = function_exists('ll_tools_get_category_display_name')
                ? (string) ll_tools_get_category_display_name($left, ['wordset_ids' => [$wordset_id]])
                : (string) $left->name;
            $right_label = function_exists('ll_tools_get_category_display_name')
                ? (string) ll_tools_get_category_display_name($right, ['wordset_ids' => [$wordset_id]])
                : (string) $right->name;

            if (function_exists('ll_tools_locale_compare_strings')) {
                $cmp = ll_tools_locale_compare_strings($left_label, $right_label);
            } else {
                $cmp = strnatcasecmp($left_label, $right_label);
            }

            return ($cmp !== 0) ? $cmp : (((int) $left->term_id) <=> ((int) $right->term_id));
        });
    } else {
        $terms = ll_tools_sort_category_terms_for_admin_selection($terms);
    }

    $rows = [];
    foreach ($terms as $term) {
        $label = $wordset_id > 0 && function_exists('ll_tools_get_category_display_name')
            ? (string) ll_tools_get_category_display_name($term, ['wordset_ids' => [$wordset_id]])
            : ll_tools_get_category_admin_selection_label($term);

        $rows[] = [
            'id' => (int) $term->term_id,
            'slug' => (string) $term->slug,
            'label' => $label !== '' ? $label : (string) $term->name,
            'name' => (string) $term->name,
        ];
    }

    return $rows;
}

function ll_tools_get_category_visibility($category, ?bool &$complete = null): string {
    $term_id = ll_tools_resolve_word_category_term_id($category, $complete);
    if ($term_id <= 0) {
        return $complete ? 'public' : 'private';
    }

    $meta_term_id = $term_id;
    if (function_exists('ll_tools_get_category_isolation_source_id')) {
        $source_complete = true;
        $source_term_id = (int) ll_tools_get_category_isolation_source_id($term_id, $source_complete);
        if (!$source_complete) {
            $complete = false;
            return 'private';
        }
        if ($source_term_id > 0 && $source_term_id !== $term_id) {
            $meta_term_id = $source_term_id;
        }
    }

    $visibility = ll_tools_normalize_category_visibility(
        ll_tools_get_checked_term_meta($meta_term_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, $complete)
    );
    if (!$complete) {
        return 'private';
    }

    if ($meta_term_id !== $term_id) {
        // A wordset-owned copy may be more restrictive than its source. Keep
        // source privacy authoritative so an override can never publish it.
        $local_visibility = ll_tools_get_checked_term_meta($term_id, LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY, $complete);
        if (!$complete) {
            return 'private';
        }
        if ($local_visibility === 'private') {
            $visibility = 'private';
        }
    }
    return (string) apply_filters('ll_tools_category_visibility', $visibility, $term_id);
}

function ll_tools_is_category_private($category, ?bool &$complete = null): bool {
    return ll_tools_get_category_visibility($category, $complete) === 'private';
}

function ll_tools_normalize_category_access_user_ids($value): array {
    if (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return [];
        }

        if ($trimmed[0] === '[' || $trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = preg_split('/\s*,\s*/', $trimmed);
            }
        } else {
            $value = preg_split('/\s*,\s*/', $trimmed);
        }
    }

    if (!is_array($value)) {
        return [];
    }

    $resolved = [];
    foreach ($value as $candidate) {
        $user_id = (int) $candidate;
        if ($user_id <= 0) {
            continue;
        }

        $user = get_userdata($user_id);
        if ($user instanceof WP_User && $user->exists()) {
            $resolved[$user_id] = true;
        }
    }

    $user_ids = array_map('intval', array_keys($resolved));
    sort($user_ids, SORT_NUMERIC);

    return $user_ids;
}

function ll_tools_get_category_access_user_ids($category, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $term_id = ll_tools_resolve_word_category_term_id($category);
    if ($term_id <= 0) {
        return [];
    }

    $meta_term_ids = [$term_id];
    if (function_exists('ll_tools_get_category_isolation_source_id')) {
        $source_complete = true;
        $source_term_id = (int) ll_tools_get_category_isolation_source_id($term_id, $source_complete);
        if (!$source_complete) {
            $complete = false;
            return [];
        }
        if ($source_term_id > 0 && $source_term_id !== $term_id) {
            $meta_term_ids[] = $source_term_id;
        }
    }

    $user_ids = [];
    foreach (array_values(array_unique(array_map('intval', $meta_term_ids))) as $meta_term_id) {
        if ($meta_term_id <= 0) {
            continue;
        }

        $wpdb->last_error = '';
        $raw_user_ids = get_term_meta($meta_term_id, LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY, true);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }
        $user_ids = array_merge(
            $user_ids,
            ll_tools_normalize_category_access_user_ids($raw_user_ids)
        );
    }

    return array_values(array_unique(array_map('intval', (array) apply_filters('ll_tools_category_access_user_ids', $user_ids, $term_id))));
}

function ll_tools_current_user_can_manage_category_privacy(): bool {
    return current_user_can('manage_options');
}

/**
 * Plan one category's visibility write while retaining source privacy.
 * The caller owns the target-category settings lock and transaction.
 *
 * @return array{key:string,value:string,delete:bool}|WP_Error
 */
function ll_tools_prepare_category_visibility_update(int $category_id, string $visibility) {
    if (!ll_tools_current_user_can_manage_category_privacy()) {
        return ll_tools_vocab_lesson_category_settings_error(
            'permission',
            __('You do not have permission to update this category.', 'll-tools-text-domain'),
            403
        );
    }
    if (!in_array($visibility, ['public', 'private'], true)) {
        return ll_tools_vocab_lesson_category_settings_error('settings_request', __('Invalid request.', 'll-tools-text-domain'), 400);
    }

    $source_complete = true;
    $source_id = (int) ll_tools_get_category_isolation_source_id($category_id, $source_complete);
    if (!$source_complete) {
        return ll_tools_vocab_lesson_category_settings_error(
            'privacy_source',
            __('Unable to save category settings right now.', 'll-tools-text-domain'),
            503,
            ['retryable' => true]
        );
    }
    $isolated_copy = $source_id > 0 && $source_id !== $category_id;
    $delete_override = $isolated_copy && $visibility === 'public';
    if ($isolated_copy) {
        wp_cache_delete($source_id, 'term_meta');
        $source_privacy_complete = true;
        $source_private = ll_tools_is_category_private($source_id, $source_privacy_complete);
        if (!$source_privacy_complete) {
            return ll_tools_vocab_lesson_category_settings_error(
                'privacy_source',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        if ($source_private && $visibility === 'public') {
            return ll_tools_vocab_lesson_category_settings_error(
                'privacy_source_private',
                __('This category inherits private visibility from its source category.', 'll-tools-text-domain'),
                409
            );
        }
        if ($source_private && $visibility === 'private') {
            global $wpdb;
            $wpdb->last_error = '';
            $local_override = get_term_meta($category_id, LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY, true);
            if ($wpdb->last_error !== '') {
                return ll_tools_vocab_lesson_category_settings_error(
                    'privacy_source',
                    __('Unable to save category settings right now.', 'll-tools-text-domain'),
                    503,
                    ['retryable' => true]
                );
            }
            // Ordinary saves must not turn inherited privacy into a permanent
            // copy-only restriction. Retain an existing explicit restriction.
            $delete_override = $local_override !== 'private';
        }
    }

    return [
        'key' => $isolated_copy ? LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY : LL_TOOLS_CATEGORY_VISIBILITY_META_KEY,
        'value' => $visibility,
        'delete' => $delete_override,
    ];
}

function ll_tools_user_can_view_category($category, int $user_id = 0, ?bool &$complete = null): bool {
    $complete = true;
    $term_resolution_complete = true;
    $term_id = ll_tools_resolve_word_category_term_id($category, $term_resolution_complete);
    if (!$term_resolution_complete) {
        $complete = false;
        return false;
    }
    if ($term_id <= 0) {
        return false;
    }

    if (in_array($term_id, ll_tools_child_profile_hidden_category_ids($user_id ?: null), true)) {
        return false;
    }
    $visibility_complete = true;
    $is_private = ll_tools_is_category_private($term_id, $visibility_complete);
    if (!$visibility_complete) {
        $complete = false;
        return false;
    }
    if (!$is_private) {
        return true;
    }

    $user_id = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();
    if ($user_id <= 0) {
        return false;
    }

    $user = get_userdata($user_id);
    if (!($user instanceof WP_User) || !$user->exists()) {
        return false;
    }

    if (user_can($user, 'manage_options')) {
        return true;
    }

    $access_complete = true;
    $allowed = in_array($user_id, ll_tools_get_category_access_user_ids($term_id, $access_complete), true);
    if (!$access_complete) {
        $complete = false;
        return false;
    }
    return (bool) apply_filters('ll_tools_user_can_view_category', $allowed, $term_id, $user_id);
}

function ll_tools_filter_category_terms_for_user(array $terms, int $user_id = 0, ?bool &$complete = null): array {
    $complete = true;
    $filtered = [];
    foreach ($terms as $term) {
        if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
            continue;
        }

        $term_complete = true;
        if (ll_tools_user_can_view_category($term, $user_id, $term_complete)) {
            $filtered[] = $term;
        }
        $complete = $complete && $term_complete;
    }

    return $filtered;
}

function ll_tools_filter_category_ids_for_user(array $category_ids, int $user_id = 0, ?bool &$complete = null): array {
    $complete = true;
    $filtered = [];
    $seen = [];

    foreach ($category_ids as $category_id) {
        $category_id = (int) $category_id;
        if ($category_id <= 0 || isset($seen[$category_id])) {
            continue;
        }
        $seen[$category_id] = true;

        $category_complete = true;
        if (ll_tools_user_can_view_category($category_id, $user_id, $category_complete)) {
            $filtered[] = $category_id;
        }
        $complete = $complete && $category_complete;
    }

    return $filtered;
}

function ll_tools_get_category_privacy_assignable_users(): array {
    $users = get_users([
        'orderby' => 'display_name',
        'order' => 'ASC',
    ]);

    if (!is_array($users)) {
        return [];
    }

    return array_values(array_filter($users, static function ($user): bool {
        return ($user instanceof WP_User) && $user->exists();
    }));
}

function ll_tools_get_category_privacy_user_label(WP_User $user): string {
    $label = trim((string) $user->display_name);
    if ($label === '') {
        $label = (string) $user->user_login;
    }

    if ($user->user_login !== '' && $user->user_login !== $label) {
        $label .= ' (@' . $user->user_login . ')';
    }
    if ($user->user_email !== '') {
        $label .= ' - ' . $user->user_email;
    }

    global $wp_roles;
    $role_labels = [];
    foreach ((array) $user->roles as $role_slug) {
        $role_name = '';
        if ($wp_roles instanceof WP_Roles && !empty($wp_roles->roles[$role_slug]['name'])) {
            $role_name = translate_user_role((string) $wp_roles->roles[$role_slug]['name']);
        } else {
            $role_name = ucwords(str_replace('_', ' ', (string) $role_slug));
        }

        if ($role_name !== '') {
            $role_labels[] = $role_name;
        }
    }

    if (!empty($role_labels)) {
        $label .= ' [' . implode(', ', $role_labels) . ']';
    }

    return $label;
}

function ll_tools_render_category_access_user_select(array $selected_user_ids = [], string $field_id = 'll-category-access-user-ids'): void {
    $selected_lookup = array_fill_keys(array_map('intval', $selected_user_ids), true);
    $users = ll_tools_get_category_privacy_assignable_users();

    echo '<select name="ll_category_access_user_ids[]" id="' . esc_attr($field_id) . '" multiple="multiple" size="8" style="min-width:320px;max-width:100%;">';
    foreach ($users as $user) {
        $user_id = (int) $user->ID;
        if ($user_id <= 0) {
            continue;
        }

        echo '<option value="' . esc_attr((string) $user_id) . '" ' . selected(!empty($selected_lookup[$user_id]), true, false) . '>';
        echo esc_html(ll_tools_get_category_privacy_user_label($user));
        echo '</option>';
    }
    echo '</select>';

    if (empty($users)) {
        echo '<p class="description">' . esc_html__('No user accounts are available yet.', 'll-tools-text-domain') . '</p>';
    }
}

/**
 * Registers the "word-category" taxonomy for "words" and "word_images" post types.
 *
 * @return void
 */
function ll_tools_register_word_category_taxonomy() {
    $labels = [
        "name" => esc_html__("Word Categories", "ll-tools-text-domain"),
        "singular_name" => esc_html__("Word Category", "ll-tools-text-domain"),
    ];

    $args = [
        "label" => esc_html__("Word Categories", "ll-tools-text-domain"),
        "labels" => $labels,
        "public" => true,
        "publicly_queryable" => true,
        "hierarchical" => false,
        "show_ui" => true,
        "show_in_menu" => true,
        "show_in_nav_menus" => true,
        "query_var" => true,
        "rewrite" => ['slug' => 'word-category', 'with_front' => true],
        "show_admin_column" => false,
        "show_in_rest" => true,
        "show_tagcloud" => false,
        "rest_base" => "word-category",
        "rest_controller_class" => "WP_REST_Terms_Controller",
        "rest_namespace" => "wp/v2",
        "show_in_quick_edit" => true,
        "sort" => false,
        "show_in_graphql" => false,
    ];
    register_taxonomy("word-category", ["words", "word_images", LL_TOOLS_PROMPT_CARD_POST_TYPE], $args);

    // Initialize translation meta fields and bulk‐add hooks
    ll_tools_initialize_word_category_meta_fields();
}
add_action('init', 'll_tools_register_word_category_taxonomy');

// Sentinel to mark a category as "do not record"
if (!defined('LL_TOOLS_DESIRED_RECORDING_TYPES_DISABLED')) {
    define('LL_TOOLS_DESIRED_RECORDING_TYPES_DISABLED', '__none__');
}

/**
 * Override the term count for word-category to show only published words.
 * This runs before the terms are displayed in the admin table.
 *
 * @param array $terms Array of term objects.
 * @param array $taxonomies Array of taxonomy names.
 * @param array $args Query arguments.
 * @return array Modified terms with accurate counts.
 */
function ll_fix_word_category_counts_in_admin($terms, $taxonomies, $args) {
    // Only apply to word-category taxonomy in admin
    if (!is_admin() || !in_array('word-category', (array)$taxonomies, true)) {
        return $terms;
    }

    // Only fix counts on the edit-tags.php page
    global $pagenow;
    if ($pagenow !== 'edit-tags.php' && $pagenow !== 'term.php') {
        return $terms;
    }

    foreach ($terms as $term) {
        if (!is_object($term) || !isset($term->term_id)) {
            continue;
        }

        // Count only published words in this category
        $q = new WP_Query([
            'post_type'      => ['words', LL_TOOLS_PROMPT_CARD_POST_TYPE],
            'post_status'    => 'publish',
            'tax_query'      => [[
                'taxonomy' => 'word-category',
                'field'    => 'term_id',
                'terms'    => $term->term_id,
                'include_children' => false,
            ]],
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => false,
        ]);

        $term->count = $q->found_posts;
        wp_reset_postdata();
    }

    return $terms;
}
add_filter('get_terms', 'll_fix_word_category_counts_in_admin', 10, 3);

/**
 * Initializes custom meta fields for the "word-category" taxonomy.
 *
 * @return void
 */
function ll_tools_initialize_word_category_meta_fields() {
    add_action('pre_delete_term', 'll_tools_begin_word_category_delete_settings_lock', 1, 2);
    add_action('delete_word-category', 'll_tools_end_word_category_delete_settings_lock', 100, 4);
    add_action('shutdown', 'll_tools_release_word_category_delete_settings_locks', 100);

    add_action('word-category_add_form_fields', 'll_tools_reset_word_category_shared_settings_render_state', 1);
    add_action('word-category_edit_form_fields', 'll_tools_reset_word_category_shared_settings_render_state', 1);
    add_action('word-category_add_form_fields', 'll_tools_add_category_settings_revision_field', 100);
    add_action('word-category_edit_form_fields', 'll_tools_edit_category_settings_revision_field', 100);
    add_action('created_word-category', 'll_tools_save_word_category_shared_settings', 5, 2);
    add_action('edited_word-category', 'll_tools_save_word_category_shared_settings', 5, 2);
    add_filter('redirect_term_location', 'll_tools_add_category_settings_error_to_redirect', 10, 2);
    add_action('admin_notices', 'll_tools_render_category_settings_error_notice');

    // Add 'Translated Name' field for adding new categories
    add_action('word-category_add_form_fields', 'll_add_translation_field');
    // Add 'Translated Name' field for editing existing categories
    add_action('word-category_edit_form_fields', 'll_edit_translation_field');
    // Save the 'Translated Name' meta field
    add_action('created_word-category', 'll_save_translation_field', 10, 2);
    add_action('edited_word-category', 'll_save_translation_field', 10, 2);

    // Prompt/answer presentation settings (category-level)
    add_action('word-category_add_form_fields', 'll_add_quiz_prompt_option_fields');
    add_action('word-category_edit_form_fields', 'll_edit_quiz_prompt_option_fields');
    add_action('word-category_add_form_fields', 'll_tools_add_category_game_availability_field');
    add_action('word-category_edit_form_fields', 'll_tools_edit_category_game_availability_field');

    add_action('word-category_add_form_fields', 'll_tools_add_category_lineup_field');
    add_action('word-category_edit_form_fields', 'll_tools_edit_category_lineup_field');

    // Bulk‑add form display and processing hooks
    add_action('admin_notices', 'll_render_bulk_add_categories_form');
    add_action('admin_post_ll_word_category_bulk_add', 'll_process_bulk_add_categories');

    // Desired recording types meta (category-level)
    add_action('word-category_add_form_fields', 'll_add_desired_recording_types_field');
    add_action('word-category_edit_form_fields', 'll_edit_desired_recording_types_field');

    // Privacy + explicit user access (admin-only)
    add_action('word-category_add_form_fields', 'll_tools_add_category_privacy_fields');
    add_action('word-category_edit_form_fields', 'll_tools_edit_category_privacy_fields');
}

function ll_tools_reset_word_category_shared_settings_render_state(): void {
    $GLOBALS['ll_tools_word_category_shared_settings_render_incomplete'] = false;
}

function ll_tools_mark_word_category_shared_settings_render_incomplete(): void {
    $GLOBALS['ll_tools_word_category_shared_settings_render_incomplete'] = true;
}

function ll_tools_begin_word_category_delete_settings_lock($term_id, $taxonomy): void {
    $term_id = (int) $term_id;
    if ($taxonomy !== 'word-category' || $term_id <= 0) {
        return;
    }
    if ((int) ($GLOBALS['ll_tools_failed_new_word_category_rollback_id'] ?? 0) === $term_id) {
        return;
    }

    $locks = isset($GLOBALS['ll_tools_word_category_delete_settings_locks'])
        && is_array($GLOBALS['ll_tools_word_category_delete_settings_locks'])
        ? $GLOBALS['ll_tools_word_category_delete_settings_locks']
        : [];
    if (isset($locks[$term_id]) && is_array($locks[$term_id])) {
        $locks[$term_id]['depth'] = max(1, (int) ($locks[$term_id]['depth'] ?? 1)) + 1;
        $GLOBALS['ll_tools_word_category_delete_settings_locks'] = $locks;
        return;
    }

    $lock_name = function_exists('ll_tools_acquire_vocab_lesson_category_settings_lock')
        ? ll_tools_acquire_vocab_lesson_category_settings_lock($term_id)
        : new WP_Error(
            'lock_storage',
            __('Category settings cannot be saved because database locking is unavailable.', 'll-tools-text-domain'),
            ['status' => 503]
        );
    if (is_wp_error($lock_name) || $lock_name === '') {
        $message = is_wp_error($lock_name)
            ? $lock_name->get_error_message()
            : __('This category is being updated elsewhere. Please try again shortly.', 'll-tools-text-domain');
        $error_data = is_wp_error($lock_name) ? $lock_name->get_error_data() : [];
        $status = is_array($error_data) ? (int) ($error_data['status'] ?? 409) : 409;
        wp_die(
            esc_html($message),
            esc_html__('Category not deleted', 'll-tools-text-domain'),
            ['response' => max(400, min(599, $status))]
        );
    }

    $locks[$term_id] = [
        'name' => (string) $lock_name,
        'depth' => 1,
    ];
    $GLOBALS['ll_tools_word_category_delete_settings_locks'] = $locks;
}

function ll_tools_end_word_category_delete_settings_lock($term_id, $term_taxonomy_id = 0, $deleted_term = null, $object_ids = []): void {
    $term_id = (int) $term_id;
    $locks = isset($GLOBALS['ll_tools_word_category_delete_settings_locks'])
        && is_array($GLOBALS['ll_tools_word_category_delete_settings_locks'])
        ? $GLOBALS['ll_tools_word_category_delete_settings_locks']
        : [];
    if ($term_id <= 0 || !isset($locks[$term_id]) || !is_array($locks[$term_id])) {
        return;
    }

    $depth = max(1, (int) ($locks[$term_id]['depth'] ?? 1));
    if ($depth > 1) {
        $locks[$term_id]['depth'] = $depth - 1;
        $GLOBALS['ll_tools_word_category_delete_settings_locks'] = $locks;
        return;
    }

    ll_tools_release_vocab_lesson_category_settings_lock((string) ($locks[$term_id]['name'] ?? ''));
    unset($locks[$term_id]);
    $GLOBALS['ll_tools_word_category_delete_settings_locks'] = $locks;
}

function ll_tools_release_word_category_delete_settings_locks(): void {
    $locks = isset($GLOBALS['ll_tools_word_category_delete_settings_locks'])
        && is_array($GLOBALS['ll_tools_word_category_delete_settings_locks'])
        ? $GLOBALS['ll_tools_word_category_delete_settings_locks']
        : [];
    foreach ($locks as $lock) {
        if (is_array($lock)) {
            ll_tools_release_vocab_lesson_category_settings_lock((string) ($lock['name'] ?? ''));
        }
    }
    $GLOBALS['ll_tools_word_category_delete_settings_locks'] = [];
}

function ll_tools_rollback_failed_new_taxonomy_term(
    int $term_id,
    string $taxonomy,
    int $expected_term_taxonomy_id = 0
): bool {
    global $wpdb;

    $taxonomy = strtolower((string) preg_replace('/[^a-z0-9_-]+/i', '', $taxonomy));
    if ($term_id <= 0 || $taxonomy === '' || !taxonomy_exists($taxonomy)) {
        return false;
    }
    $expected_term_taxonomy_id = max(0, $expected_term_taxonomy_id);

    $deleted = false;
    $relationshipObjectIdsToClean = [];
    try {
        $wpdb->last_error = '';
        $taxonomyMappings = $wpdb->get_results($wpdb->prepare(
            "SELECT term_taxonomy_id, taxonomy FROM {$wpdb->term_taxonomy} WHERE term_id = %d ORDER BY term_taxonomy_id ASC",
            $term_id
        ), ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($taxonomyMappings)) {
            return false;
        }
        $trackedTermTaxonomyIds = $expected_term_taxonomy_id > 0
            ? [$expected_term_taxonomy_id]
            : [];
        $wordCategoryTermTaxonomyIds = [];
        $liveWordCategoryMappingIds = [];
        foreach ($taxonomyMappings as $taxonomyMapping) {
            $termTaxonomyId = (int) ($taxonomyMapping['term_taxonomy_id'] ?? 0);
            if ($termTaxonomyId <= 0) {
                continue;
            }
            if ($termTaxonomyId === $expected_term_taxonomy_id && (string) ($taxonomyMapping['taxonomy'] ?? '') !== $taxonomy) {
                return false;
            }
            if ((string) ($taxonomyMapping['taxonomy'] ?? '') === $taxonomy) {
                if ($expected_term_taxonomy_id > 0 && $termTaxonomyId !== $expected_term_taxonomy_id) {
                    // The caller proved ownership of one exact mapping. Never
                    // adopt or delete a replacement mapping that later reused
                    // the same term ID.
                    return false;
                }
                $wordCategoryTermTaxonomyIds[] = $termTaxonomyId;
                $liveWordCategoryMappingIds[$termTaxonomyId] = true;
                $trackedTermTaxonomyIds[] = $termTaxonomyId;
            }
        }

        if ($expected_term_taxonomy_id > 0 && !isset($liveWordCategoryMappingIds[$expected_term_taxonomy_id])) {
            $wpdb->last_error = '';
            $expectedMapping = $wpdb->get_row($wpdb->prepare(
                "SELECT term_id, taxonomy FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d LIMIT 1",
                $expected_term_taxonomy_id
            ), ARRAY_A);
            if ($wpdb->last_error !== '') {
                return false;
            }
            if (is_array($expectedMapping)) {
                if (
                    (int) ($expectedMapping['term_id'] ?? 0) !== $term_id
                    || (string) ($expectedMapping['taxonomy'] ?? '') !== $taxonomy
                ) {
                    return false;
                }
                $wordCategoryTermTaxonomyIds[] = $expected_term_taxonomy_id;
                $liveWordCategoryMappingIds[$expected_term_taxonomy_id] = true;
            }
        }
        $wordCategoryTermTaxonomyIds = array_values(array_unique(array_filter(array_map('intval', $wordCategoryTermTaxonomyIds))));
        $trackedTermTaxonomyIds = array_values(array_unique(array_filter(array_map('intval', $trackedTermTaxonomyIds))));

        $wpdb->last_error = '';
        $termRows = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->terms} WHERE term_id = %d",
            $term_id
        ));
        if ($wpdb->last_error !== '' || $termRows === null) {
            return false;
        }

        // Relationships must be gone, with readback, before core is allowed to
        // remove the taxonomy mapping that makes them discoverable. Otherwise
        // wp_delete_term() can report success after a silently blocked delete
        // and leave an orphan that a later Undo cannot derive from term_id.
        foreach ($trackedTermTaxonomyIds as $termTaxonomyId) {
            $wpdb->last_error = '';
            $relationshipObjectIds = $wpdb->get_col($wpdb->prepare(
                "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d ORDER BY object_id ASC",
                $termTaxonomyId
            ));
            if ($wpdb->last_error !== '' || !is_array($relationshipObjectIds)) {
                return false;
            }
            foreach ($relationshipObjectIds as $relationshipObjectId) {
                $relationshipObjectId = (int) $relationshipObjectId;
                if ($relationshipObjectId > 0) {
                    $relationshipObjectIdsToClean[$relationshipObjectId] = true;
                }
            }

            if (!empty($relationshipObjectIds)) {
                if ((int) $termRows > 0 && isset($liveWordCategoryMappingIds[$termTaxonomyId])) {
                    foreach (array_values(array_unique(array_map('intval', $relationshipObjectIds))) as $objectId) {
                        try {
                            $removed = wp_remove_object_terms($objectId, $term_id, $taxonomy);
                        } catch (Throwable $throwable) {
                            return false;
                        }
                        if (is_wp_error($removed) || !$removed) {
                            return false;
                        }
                    }
                } else {
                    $wpdb->last_error = '';
                    $wpdb->delete($wpdb->term_relationships, ['term_taxonomy_id' => $termTaxonomyId], ['%d']);
                    if ($wpdb->last_error !== '') {
                        return false;
                    }
                }
            }

            $wpdb->last_error = '';
            $remainingRelationshipRows = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d",
                $termTaxonomyId
            ));
            if ($wpdb->last_error !== '' || $remainingRelationshipRows === null || (int) $remainingRelationshipRows !== 0) {
                return false;
            }
        }

        if (!empty($wordCategoryTermTaxonomyIds)) {
            if ((int) $termRows > 0) {
                $GLOBALS['ll_tools_failed_new_word_category_rollback_id'] = $term_id;
                try {
                    $deleteResult = wp_delete_term($term_id, $taxonomy);
                } finally {
                    unset($GLOBALS['ll_tools_failed_new_word_category_rollback_id']);
                }
                if (is_wp_error($deleteResult) || !$deleteResult) {
                    return false;
                }
            } else {
                // Core can leave the taxonomy half of a newly inserted mapping
                // after its unchecked duplicate cleanup. With the term row
                // already absent, only this exact captured mapping can be
                // repaired safely without normal term hooks.
                foreach ($wordCategoryTermTaxonomyIds as $termTaxonomyId) {
                    $wpdb->last_error = '';
                    $wpdb->delete(
                        $wpdb->term_taxonomy,
                        [
                            'term_taxonomy_id' => $termTaxonomyId,
                            'term_id' => $term_id,
                            'taxonomy' => $taxonomy,
                        ],
                        ['%d', '%d', '%s']
                    );
                    if ($wpdb->last_error !== '') {
                        return false;
                    }
                }
            }
        }

        // A proven-created term can be left without a taxonomy row when core's
        // duplicate cleanup or wp_delete_term() only partially succeeds. Once
        // no taxonomy uses the ID, remove that exact orphan directly.
        $wpdb->last_error = '';
        $remainingTaxonomyRows = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d",
            $term_id
        ));
        if ($wpdb->last_error !== '' || $remainingTaxonomyRows === null) {
            return false;
        }
        if ((int) $remainingTaxonomyRows > 0) {
            return false;
        }

        $wpdb->last_error = '';
        $wpdb->delete($wpdb->termmeta, ['term_id' => $term_id], ['%d']);
        if ($wpdb->last_error !== '') {
            return false;
        }
        $wpdb->last_error = '';
        $wpdb->delete($wpdb->terms, ['term_id' => $term_id], ['%d']);
        if ($wpdb->last_error !== '') {
            return false;
        }

        $wpdb->last_error = '';
        $remainingMetaRows = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE term_id = %d",
            $term_id
        ));
        if ($wpdb->last_error !== '' || $remainingMetaRows === null) {
            return false;
        }

        $wpdb->last_error = '';
        $remainingTermRows = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->terms} WHERE term_id = %d",
            $term_id
        ));
        if ($wpdb->last_error !== '' || $remainingTermRows === null) {
            return false;
        }

        foreach ($trackedTermTaxonomyIds as $termTaxonomyId) {
            $wpdb->last_error = '';
            $remainingMappingRows = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d",
                $termTaxonomyId
            ));
            if ($wpdb->last_error !== '' || $remainingMappingRows === null || (int) $remainingMappingRows !== 0) {
                return false;
            }
            $wpdb->last_error = '';
            $remainingRelationshipRows = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d",
                $termTaxonomyId
            ));
            if ($wpdb->last_error !== '' || $remainingRelationshipRows === null || (int) $remainingRelationshipRows !== 0) {
                return false;
            }
        }

        $deleted = (int) $remainingTaxonomyRows === 0
            && (int) $remainingMetaRows === 0
            && (int) $remainingTermRows === 0;
        if ($deleted) {
            foreach (array_keys($relationshipObjectIdsToClean) as $objectId) {
                try {
                    wp_cache_delete((int) $objectId, $taxonomy . '_relationships');
                } catch (Throwable $throwable) {
                    // Cache failures cannot reverse the verified SQL cleanup.
                }
            }
            try {
                wp_cache_delete($term_id, 'terms');
            } catch (Throwable $throwable) {
                // Cache failures cannot reverse the verified SQL cleanup.
            }
            try {
                wp_cache_delete($term_id, 'term_meta');
            } catch (Throwable $throwable) {
                // Cache failures cannot reverse the verified SQL cleanup.
            }
            try {
                wp_cache_set_terms_last_changed();
            } catch (Throwable $throwable) {
                // Cache failures cannot reverse the verified SQL cleanup.
            }
            try {
                clean_term_cache($term_id, $taxonomy);
            } catch (Throwable $throwable) {
                // The exact cache keys above are already evicted; hook failures
                // must not turn verified SQL cleanup into lost Undo evidence.
            }
        }
    } catch (Throwable $throwable) {
        $deleted = false;
    }

    return $deleted;
}

function ll_tools_rollback_failed_new_word_category(int $term_id, int $expected_term_taxonomy_id = 0): bool {
    $lockName = '';
    try {
        $lockName = ll_tools_acquire_vocab_lesson_category_settings_lock($term_id);
        if (is_wp_error($lockName) || $lockName === '') {
            return false;
        }

        return ll_tools_rollback_failed_new_taxonomy_term(
            $term_id,
            'word-category',
            $expected_term_taxonomy_id
        );
    } catch (Throwable $throwable) {
        return false;
    } finally {
        if (is_string($lockName) && $lockName !== '') {
            try {
                ll_tools_release_vocab_lesson_category_settings_lock($lockName);
            } catch (Throwable $throwable) {
                // The named lock is connection-scoped and will be released when
                // the request ends; never replace the verified cleanup result.
            }
        }
    }
}

function ll_tools_word_category_shared_settings_render_is_complete($term = null): bool {
    global $wpdb;

    $complete = empty($GLOBALS['ll_tools_word_category_shared_settings_render_incomplete']);
    if ($term !== null) {
        if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
            return false;
        }

        $quiz_complete = true;
        ll_tools_get_category_quiz_config($term, $quiz_complete);
        $complete = $complete && $quiz_complete;

        $visibility_complete = true;
        ll_tools_get_category_lesson_grid_text_visibility_override($term, $visibility_complete);
        $complete = $complete && $visibility_complete;

        $games_complete = true;
        ll_tools_get_category_enabled_games($term, $games_complete);
        $complete = $complete && $games_complete;

        $lineup_complete = true;
        ll_tools_get_category_lineup_stored_config($term, $lineup_complete);
        $complete = $complete && $lineup_complete;

        $recording_disabled_complete = true;
        ll_tools_is_category_recording_disabled((int) $term->term_id, $recording_disabled_complete);
        $complete = $complete && $recording_disabled_complete;

        $recording_types_complete = true;
        ll_tools_get_desired_recording_types_for_category((int) $term->term_id, $recording_types_complete);
        $complete = $complete && $recording_types_complete;
        if (ll_tools_current_user_can_manage_category_privacy()) {
            $privacy_complete = true;
            ll_tools_get_category_visibility($term, $privacy_complete);
            $access_complete = true;
            ll_tools_get_category_access_user_ids($term, $access_complete);
            $complete = $complete && $privacy_complete && $access_complete;
        }
    }

    $wpdb->last_error = '';
    $recording_type_terms = get_terms([
        'taxonomy' => 'recording_type',
        'hide_empty' => false,
        'fields' => 'ids',
    ]);
    if (is_wp_error($recording_type_terms) || $wpdb->last_error !== '') {
        $complete = false;
    }

    return $complete;
}

function ll_tools_add_category_settings_revision_field(): void {
    $render_complete = ll_tools_word_category_shared_settings_render_is_complete();
    $GLOBALS['ll_tools_word_category_shared_settings_render_incomplete'] = false;
    ?>
    <input type="hidden" name="_ll_vocab_lesson_category_settings_taxonomy_submitted" value="1">
    <input type="hidden" name="_ll_vocab_lesson_category_settings_render_complete" value="<?php echo $render_complete ? '1' : '0'; ?>">
    <input type="hidden" name="ll_vocab_lesson_category_settings_revision" value="0">
    <?php if (!$render_complete) : ?>
        <div class="notice notice-error inline"><p role="status"><?php echo esc_html__('Category settings are temporarily unavailable. Reload the page and try again.', 'll-tools-text-domain'); ?></p></div>
    <?php endif; ?>
    <?php
}

function ll_tools_edit_category_settings_revision_field($term): void {
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return;
    }

    $revision_state = ll_tools_read_vocab_lesson_category_settings_revision_state((int) $term->term_id);
    $revision = is_wp_error($revision_state) ? '' : (string) ((int) $revision_state['revision']);
    $render_complete = !is_wp_error($revision_state)
        && ll_tools_word_category_shared_settings_render_is_complete($term);
    $GLOBALS['ll_tools_word_category_shared_settings_render_incomplete'] = false;
    ?>
    <tr hidden aria-hidden="true">
        <th scope="row"></th>
        <td>
            <input type="hidden" name="_ll_vocab_lesson_category_settings_taxonomy_submitted" value="1">
            <input type="hidden" name="_ll_vocab_lesson_category_settings_render_complete" value="<?php echo $render_complete ? '1' : '0'; ?>">
            <input type="hidden" name="ll_vocab_lesson_category_settings_revision" value="<?php echo esc_attr($revision); ?>">
        </td>
    </tr>
    <?php if (!$render_complete) : ?>
        <tr class="form-field">
            <th scope="row"><?php echo esc_html__('Category settings', 'll-tools-text-domain'); ?></th>
            <td><div class="notice notice-error inline"><p role="status"><?php echo esc_html__('Category settings are temporarily unavailable. Reload the page and try again.', 'll-tools-text-domain'); ?></p></div></td>
        </tr>
    <?php endif; ?>
    <?php
}

function ll_tools_word_category_shared_settings_request_has_fields(array $request): bool {
    foreach ([
        '_ll_vocab_lesson_category_settings_taxonomy_submitted',
        'll_quiz_prompt_type',
        'll_quiz_option_type',
        'll_quiz_question_limit',
        'll_quiz_sample_enabled',
        'll_lesson_grid_text_visibility_override',
        'll_category_enabled_games_submitted',
        'll_category_lineup_config_submitted',
        'll_desired_recording_types_submitted',
        'll_category_visibility',
        'll_category_access_user_ids_submitted',
    ] as $field_name) {
        if (array_key_exists($field_name, $request)) {
            return true;
        }
    }
    return false;
}

function ll_tools_word_category_shared_settings_error(
    string $error_code,
    string $message,
    int $status = 400,
    array $details = []
): WP_Error {
    return ll_tools_vocab_lesson_category_settings_error($error_code, $message, $status, $details);
}

/**
 * @param mixed $value
 * @return int|WP_Error
 */
function ll_tools_parse_word_category_settings_revision($value) {
    if (is_array($value) || is_object($value)) {
        return ll_tools_word_category_shared_settings_error(
            'revision_request',
            __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
            409
        );
    }

    $raw_revision = trim((string) $value);
    if (
        $raw_revision === ''
        || strlen($raw_revision) > 10
        || !preg_match('/^\d+$/D', $raw_revision)
        || (int) $raw_revision > 2147483646
    ) {
        return ll_tools_word_category_shared_settings_error(
            'revision_request',
            __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
            409
        );
    }

    return (int) $raw_revision;
}

/**
 * @param bool $valid Set false for arrays, objects, or overlong input.
 */
function ll_tools_word_category_settings_request_scalar(
    array $request,
    string $field_name,
    int $max_length,
    bool &$valid
): string {
    $valid = true;
    if (!array_key_exists($field_name, $request)) {
        return '';
    }

    $value = $request[$field_name];
    if (is_array($value) || is_object($value)) {
        $valid = false;
        return '';
    }

    $value = (string) wp_unslash((string) $value);
    if (strlen($value) > max(1, $max_length)) {
        $valid = false;
        return '';
    }
    return $value;
}

/**
 * Apply the submitted shared category settings. The caller owns the named lock
 * and transaction; every source read is completed before the first write.
 *
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_apply_word_category_shared_settings_mutation(int $term_id, array $request) {
    global $wpdb;

    $term = get_term($term_id, 'word-category');
    if (!($term instanceof WP_Term) || is_wp_error($term)) {
        return ll_tools_word_category_shared_settings_error(
            'category',
            __('Category not found.', 'll-tools-text-domain'),
            404
        );
    }

    $writes = [];
    $question_limit = ll_tools_quiz_question_limit_from_request($request, 'll_');
    if (is_wp_error($question_limit)) { return $question_limit; }
    if ($question_limit !== null) {
        $writes[] = ['key' => 'll_quiz_question_limit', 'value' => (string) $question_limit, 'delete' => false];
    }
    if (array_key_exists('ll_category_visibility', $request)) {
        $valid = true;
        $visibility = ll_tools_word_category_settings_request_scalar($request, 'll_category_visibility', 7, $valid);
        if (!$valid) {
            return ll_tools_word_category_shared_settings_error('settings_request', __('Invalid request.', 'll-tools-text-domain'), 400);
        }
        $privacy_write = ll_tools_prepare_category_visibility_update($term_id, $visibility);
        if (is_wp_error($privacy_write)) {
            return $privacy_write;
        }
        $writes[] = $privacy_write;
    }
    if (array_key_exists('ll_category_access_user_ids_submitted', $request)) {
        if (!ll_tools_current_user_can_manage_category_privacy()) {
            return ll_tools_word_category_shared_settings_error('permission', __('You do not have permission to update this category.', 'll-tools-text-domain'), 403);
        }
        $valid = true;
        $marker = ll_tools_word_category_settings_request_scalar($request, 'll_category_access_user_ids_submitted', 1, $valid);
        $raw_user_ids = $request['ll_category_access_user_ids'] ?? [];
        if (!$valid || $marker !== '1' || !is_array($raw_user_ids) || count($raw_user_ids) > 1000) {
            return ll_tools_word_category_shared_settings_error('settings_request', __('Invalid request.', 'll-tools-text-domain'), 400);
        }
        foreach ($raw_user_ids as $raw_user_id) {
            if (!is_scalar($raw_user_id) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $raw_user_id)) {
                return ll_tools_word_category_shared_settings_error('settings_request', __('Invalid request.', 'll-tools-text-domain'), 400);
            }
        }
        $user_ids = ll_tools_normalize_category_access_user_ids(wp_unslash($raw_user_ids));
        $writes[] = ['key' => LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY, 'value' => $user_ids, 'delete' => empty($user_ids)];
    }
    $has_quiz_fields = array_key_exists('ll_quiz_prompt_type', $request)
        || array_key_exists('ll_quiz_option_type', $request)
        || array_key_exists('ll_lesson_grid_text_visibility_override', $request);
    if ($has_quiz_fields) {
        $quiz_config_complete = true;
        $quiz_config = ll_tools_get_category_quiz_config($term, $quiz_config_complete);
        if (!$quiz_config_complete) {
            return ll_tools_word_category_shared_settings_error(
                'quiz_config_source',
                __('Unable to read the current category settings. Reload the page and try again.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }

        $use_titles = !empty($quiz_config['use_titles']);
        $prompt_type = (string) ($quiz_config['prompt_type'] ?? 'audio');
        if (array_key_exists('ll_quiz_prompt_type', $request)) {
            $valid = true;
            $raw_prompt_type = ll_tools_word_category_settings_request_scalar(
                $request,
                'll_quiz_prompt_type',
                64,
                $valid
            );
            if (!$valid) {
                return ll_tools_word_category_shared_settings_error(
                    'settings_request',
                    __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                    400
                );
            }
            $prompt_type = ll_tools_normalize_quiz_prompt_type($raw_prompt_type, $use_titles);
            $writes[] = ['key' => 'll_quiz_prompt_type', 'value' => $prompt_type, 'delete' => false];
        }

        if (array_key_exists('ll_quiz_option_type', $request)) {
            $valid = true;
            $raw_option_type = ll_tools_word_category_settings_request_scalar(
                $request,
                'll_quiz_option_type',
                64,
                $valid
            );
            if (!$valid) {
                return ll_tools_word_category_shared_settings_error(
                    'settings_request',
                    __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                    400
                );
            }
            $option_type = ll_tools_normalize_quiz_option_type(
                $raw_option_type,
                $use_titles,
                $prompt_type
            );
            $keep_word_titles = ll_tools_should_keep_word_titles_for_audio_meta(
                $prompt_type,
                $option_type,
                $use_titles
            );
            $writes[] = ['key' => 'll_quiz_option_type', 'value' => $option_type, 'delete' => false];
            $writes[] = [
                'key' => 'use_word_titles_for_audio',
                'value' => '1',
                'delete' => !$keep_word_titles,
            ];
        }

        if (array_key_exists('ll_lesson_grid_text_visibility_override', $request)) {
            $valid = true;
            $visibility = sanitize_key(ll_tools_word_category_settings_request_scalar(
                $request,
                'll_lesson_grid_text_visibility_override',
                16,
                $valid
            ));
            if (!$valid || !in_array($visibility, ['inherit', 'show', 'hide'], true)) {
                return ll_tools_word_category_shared_settings_error(
                    'settings_request',
                    __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                    400
                );
            }
            $writes[] = [
                'key' => 'll_lesson_grid_text_visibility_override',
                'value' => $visibility,
                'delete' => $visibility === 'inherit',
            ];
        }
    }

    if (array_key_exists('ll_category_enabled_games_submitted', $request)) {
        $valid = true;
        $submitted_marker = ll_tools_word_category_settings_request_scalar(
            $request,
            'll_category_enabled_games_submitted',
            1,
            $valid
        );
        $raw_enabled_games = $request['ll_category_enabled_games'] ?? [];
        if (!$valid || $submitted_marker !== '1' || (!is_array($raw_enabled_games) && !is_string($raw_enabled_games))) {
            return ll_tools_word_category_shared_settings_error(
                'settings_request',
                __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                400
            );
        }
        if (is_array($raw_enabled_games)) {
            if (count($raw_enabled_games) > 32) {
                return ll_tools_word_category_shared_settings_error(
                    'settings_request',
                    __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                    400
                );
            }
            foreach ($raw_enabled_games as $raw_game_slug) {
                if (!is_string($raw_game_slug) || strlen($raw_game_slug) > 64) {
                    return ll_tools_word_category_shared_settings_error(
                        'settings_request',
                        __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                        400
                    );
                }
            }
        } else {
            $raw_enabled_games = (string) $raw_enabled_games;
            $trimmed_enabled_games = ltrim($raw_enabled_games);
            if (
                strlen($raw_enabled_games) > 512
                || ($trimmed_enabled_games !== '' && in_array($trimmed_enabled_games[0], ['[', '{'], true))
            ) {
                return ll_tools_word_category_shared_settings_error(
                    'settings_request',
                    __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                    400
                );
            }
        }
        $writes[] = [
            'key' => LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY,
            'value' => ll_tools_normalize_category_enabled_games(wp_unslash($raw_enabled_games)),
            'delete' => false,
        ];
    }

    if (array_key_exists('ll_category_lineup_config_submitted', $request)) {
        $valid = true;
        $submitted_marker = ll_tools_word_category_settings_request_scalar(
            $request,
            'll_category_lineup_config_submitted',
            1,
            $valid
        );
        $valid_direction = true;
        $raw_direction = ll_tools_word_category_settings_request_scalar(
            $request,
            'll_category_lineup_direction',
            8,
            $valid_direction
        );
        $direction = sanitize_key($raw_direction);
        if (
            !$valid
            || $submitted_marker !== '1'
            || !$valid_direction
            || !in_array($direction, ['auto', 'ltr', 'rtl'], true)
        ) {
            return ll_tools_word_category_shared_settings_error(
                'settings_request',
                __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                400
            );
        }
        $writes[] = [
            'key' => LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY,
            'value' => $direction,
            'delete' => false,
        ];

        if (array_key_exists('ll_category_lineup_replace', $request)) {
            $valid_replace = true;
            $replace_value = ll_tools_word_category_settings_request_scalar(
                $request,
                'll_category_lineup_replace',
                1,
                $valid_replace
            );
            if (!$valid_replace || !in_array($replace_value, ['0', '1'], true)) {
                return ll_tools_word_category_shared_settings_error(
                    'settings_request',
                    __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                    400
                );
            }
            if ($replace_value === '1') {
                $valid_sequence = true;
                $raw_sequence = ll_tools_word_category_settings_request_scalar(
                    $request,
                    'll_category_lineup_word_ids',
                    10000,
                    $valid_sequence
                );
                if (!$valid_sequence) {
                    return ll_tools_word_category_shared_settings_error(
                        'lineup',
                        __('Unable to validate the Line-Up sequence.', 'll-tools-text-domain'),
                        400
                    );
                }
                $wpdb->last_error = '';
                $validated_word_ids = ll_tools_validate_category_lineup_candidate_ids(
                    $term,
                    $raw_sequence,
                    ll_tools_category_lineup_replace_limit()
                );
                if ($wpdb->last_error !== '') {
                    return ll_tools_word_category_shared_settings_error(
                        'lineup_source',
                        __('Unable to validate the Line-Up sequence right now.', 'll-tools-text-domain'),
                        503,
                        ['retryable' => true]
                    );
                }
                if (is_wp_error($validated_word_ids)) {
                    return ll_tools_word_category_shared_settings_error(
                        'lineup',
                        $validated_word_ids->get_error_message(),
                        400
                    );
                }
                $validated_word_ids = array_values(array_map('intval', $validated_word_ids));
                $writes[] = [
                    'key' => LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY,
                    'value' => $validated_word_ids,
                    'delete' => empty($validated_word_ids),
                ];
            }
        }
    }

    if (array_key_exists('ll_desired_recording_types_submitted', $request)) {
        $valid = true;
        $submitted_marker = ll_tools_word_category_settings_request_scalar(
            $request,
            'll_desired_recording_types_submitted',
            1,
            $valid
        );
        $raw_recording_types = $request['ll_desired_recording_types'] ?? [];
        if (!$valid || $submitted_marker !== '1' || !is_array($raw_recording_types) || count($raw_recording_types) > 100) {
            return ll_tools_word_category_shared_settings_error(
                'settings_request',
                __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                400
            );
        }

        $wpdb->last_error = '';
        $available_recording_types = get_terms([
            'taxonomy' => 'recording_type',
            'hide_empty' => false,
            'fields' => 'slugs',
        ]);
        if (is_wp_error($available_recording_types) || $wpdb->last_error !== '') {
            return ll_tools_word_category_shared_settings_error(
                'recording_types_source',
                __('Unable to read recording types right now. Reload the page and try again.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
        $allowed_recording_types = array_fill_keys(array_map('sanitize_key', $available_recording_types), true);
        $selected_recording_types = [];
        foreach (wp_unslash($raw_recording_types) as $raw_recording_type) {
            if (is_array($raw_recording_type) || is_object($raw_recording_type) || strlen((string) $raw_recording_type) > 200) {
                return ll_tools_word_category_shared_settings_error(
                    'settings_request',
                    __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
                    400
                );
            }
            $recording_type = sanitize_key((string) $raw_recording_type);
            if ($recording_type === '' || empty($allowed_recording_types[$recording_type])) {
                return ll_tools_word_category_shared_settings_error(
                    'recording_types_request',
                    __('Recording types changed while this page was open. Reload the page and try again.', 'll-tools-text-domain'),
                    409
                );
            }
            $selected_recording_types[$recording_type] = $recording_type;
        }
        $writes[] = [
            'key' => 'll_desired_recording_types',
            'value' => empty($selected_recording_types)
                ? [LL_TOOLS_DESIRED_RECORDING_TYPES_DISABLED]
                : array_values($selected_recording_types),
            'delete' => false,
        ];
    }

    if (empty($writes)) {
        return ll_tools_word_category_shared_settings_error(
            'settings_request',
            __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
            400
        );
    }

    foreach ($writes as $write) {
        if (!ll_tools_write_verified_vocab_lesson_category_setting_meta(
            $term_id,
            (string) $write['key'],
            $write['value'],
            !empty($write['delete'])
        )) {
            return ll_tools_word_category_shared_settings_error(
                'settings_write',
                __('Unable to save category settings right now.', 'll-tools-text-domain'),
                503,
                ['retryable' => true]
            );
        }
    }

    return [
        'changed' => true,
        'privacy_updated' => array_key_exists('ll_category_visibility', $request)
            || array_key_exists('ll_category_access_user_ids_submitted', $request),
    ];
}

/**
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_save_word_category_shared_settings_request(
    int $term_id,
    array $request,
    bool $is_edit
) {
    if ($term_id <= 0 || !ll_tools_word_category_shared_settings_request_has_fields($request)) {
        return ['changed' => false];
    }

    if (!current_user_can('manage_categories') && !current_user_can('edit_term', $term_id)) {
        return ll_tools_word_category_shared_settings_error(
            'permission',
            __('You do not have permission to update this category.', 'll-tools-text-domain'),
            403
        );
    }

    $render_complete_valid = true;
    $render_complete = ll_tools_word_category_settings_request_scalar(
        $request,
        '_ll_vocab_lesson_category_settings_render_complete',
        1,
        $render_complete_valid
    );
    if (!$render_complete_valid || $render_complete !== '1') {
        return ll_tools_word_category_shared_settings_error(
            'settings_source',
            __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
            503,
            ['retryable' => true]
        );
    }

    $nonce_field = $is_edit ? '_wpnonce' : '_wpnonce_add-tag';
    $nonce_action = $is_edit ? 'update-tag_' . $term_id : 'add-tag';
    $valid_nonce_scalar = true;
    $nonce = ll_tools_word_category_settings_request_scalar(
        $request,
        $nonce_field,
        128,
        $valid_nonce_scalar
    );
    if (!$valid_nonce_scalar || $nonce === '' || !wp_verify_nonce($nonce, $nonce_action)) {
        return ll_tools_word_category_shared_settings_error(
            'nonce',
            __('Your session expired. Reload the page and try again.', 'll-tools-text-domain'),
            403
        );
    }

    if (!array_key_exists('ll_vocab_lesson_category_settings_revision', $request)) {
        return ll_tools_word_category_shared_settings_error(
            'revision_request',
            __('Category settings were not saved. Reload the page and try again.', 'll-tools-text-domain'),
            409
        );
    }
    $expected_revision = ll_tools_parse_word_category_settings_revision(
        $request['ll_vocab_lesson_category_settings_revision']
    );
    if (is_wp_error($expected_revision)) {
        return $expected_revision;
    }

    // The add form does not know the eventual owner. Leave untouched game
    // controls unset until assignment. An explicitly empty list still means off.
    if (!$is_edit && ($request['ll_category_default_games_if_empty'] ?? '') === '1'
        && !array_key_exists('ll_category_enabled_games', $request)) {
        unset($request['ll_category_enabled_games_submitted']);
    }

    return ll_tools_run_vocab_lesson_category_settings_external_mutation(
        $term_id,
        static function () use ($term_id, $request) {
            return ll_tools_apply_word_category_shared_settings_mutation($term_id, $request);
        },
        $expected_revision
    );
}

/** @return WP_Error|null */
function ll_tools_get_word_category_shared_settings_request_error() {
    $error = $GLOBALS['ll_tools_word_category_shared_settings_request_error'] ?? null;
    return $error instanceof WP_Error ? $error : null;
}

function ll_tools_set_word_category_shared_settings_request_error(WP_Error $error): void {
    $GLOBALS['ll_tools_word_category_shared_settings_request_error'] = $error;
}

/**
 * Single guarded writer for all shared settings submitted by taxonomy forms.
 */
function ll_tools_save_word_category_shared_settings($term_id, $term_taxonomy_id = 0): void {
    $term_id = (int) $term_id;
    if ($term_id <= 0 || !ll_tools_word_category_shared_settings_request_has_fields($_POST)) {
        return;
    }

    $result = ll_tools_save_word_category_shared_settings_request(
        $term_id,
        $_POST,
        current_filter() === 'edited_word-category'
    );
    if (!is_wp_error($result)) {
        return;
    }

    // A created-term hook runs after core inserted the taxonomy row. If its
    // required settings snapshot cannot be committed, remove that otherwise
    // unusable term so the add form can be retried without a term_exists trap.
    $createdTermFailed = current_filter() === 'created_word-category';
    $createdTermRolledBack = false;
    if ($createdTermFailed && wp_doing_ajax()) {
        $createdTermRolledBack = ll_tools_rollback_failed_new_word_category($term_id);
    } elseif ($createdTermFailed) {
        add_action(
            'created_word-category',
            static function ($createdTermId) use ($term_id): void {
                if ((int) $createdTermId === $term_id) {
                    $GLOBALS['ll_tools_word_category_shared_settings_created_rollback_pending'] =
                        ll_tools_rollback_failed_new_word_category($term_id);
                }
            },
            PHP_INT_MAX,
            1
        );
    }

    if ($createdTermFailed && wp_doing_ajax() && !$createdTermRolledBack) {
        $errorData = $result->get_error_data();
        $result = new WP_Error(
            'category_created_settings_failed',
            __('The category was created, but its settings were not saved. Reload the category list, open the category, and try again.', 'll-tools-text-domain'),
            is_array($errorData) ? $errorData : ['status' => 503]
        );
    }

    if (wp_doing_ajax()) {
        $error_data = $result->get_error_data();
        $status = is_array($error_data) ? (int) ($error_data['status'] ?? 400) : 400;
        wp_die(
            esc_html($result->get_error_message()),
            esc_html__('Category settings not saved', 'll-tools-text-domain'),
            ['response' => max(400, min(599, $status))]
        );
    }

    ll_tools_set_word_category_shared_settings_request_error($result);
}

function ll_tools_add_category_settings_error_to_redirect($location, $taxonomy) {
    if (!($taxonomy instanceof WP_Taxonomy) || $taxonomy->name !== 'word-category') {
        return $location;
    }

    $error = ll_tools_get_word_category_shared_settings_request_error();
    if (!($error instanceof WP_Error)) {
        return $location;
    }

    unset($GLOBALS['ll_tools_word_category_shared_settings_request_error']);
    if (!empty($GLOBALS['ll_tools_word_category_shared_settings_created_rollback_pending'])) {
        unset($GLOBALS['ll_tools_word_category_shared_settings_created_rollback_pending']);
        $location = remove_query_arg('message', (string) $location);
    }
    return add_query_arg(
        'll_word_category_settings_error',
        ll_tools_get_vocab_lesson_category_settings_error_code($error),
        (string) $location
    );
}

function ll_tools_get_category_settings_admin_error_message(string $error_code): string {
    if ($error_code === 'category_created_settings_failed') {
        return __('The category was created, but its settings were not saved. Open the category and try again.', 'll-tools-text-domain');
    }
    if ($error_code === 'revision_conflict' || $error_code === 'revision_request') {
        return __('Category settings changed elsewhere and were not saved. Reload the category and try again.', 'll-tools-text-domain');
    }
    if ($error_code === 'busy') {
        return __('Category settings are being updated elsewhere and were not saved. Try again.', 'll-tools-text-domain');
    }
    if ($error_code === 'transaction_storage') {
        return __('Category settings cannot be saved until the term metadata table supports transactions. Ask an administrator to enable InnoDB storage.', 'll-tools-text-domain');
    }
    if ($error_code === 'lock_storage') {
        return __('Category settings cannot be saved because database locking is unavailable. Ask an administrator to verify named-lock support.', 'll-tools-text-domain');
    }
    return __('Category settings could not be saved. Reload the category and try again.', 'll-tools-text-domain');
}

function ll_tools_render_category_settings_error_notice(): void {
    if (!is_admin() || !isset($_GET['ll_word_category_settings_error'])) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $rawTaxonomy = $_GET['taxonomy'] ?? '';
    $taxonomy = $screen && !empty($screen->taxonomy)
        ? (string) $screen->taxonomy
        : (is_string($rawTaxonomy) && strlen($rawTaxonomy) <= 64
            ? sanitize_key(wp_unslash($rawTaxonomy))
            : '');
    if ($taxonomy !== 'word-category') {
        return;
    }

    $rawErrorCode = $_GET['ll_word_category_settings_error'];
    if (!is_string($rawErrorCode) || strlen($rawErrorCode) > 64) {
        return;
    }
    $error_code = sanitize_key(wp_unslash($rawErrorCode));
    if (!in_array($error_code, [
        'busy',
        'category',
        'category_created_settings_failed',
        'category_source',
        'games_source',
        'nonce',
        'permission',
        'quiz_config_source',
        'recording_types_source',
        'recording_types_request',
        'lineup',
        'lineup_source',
        'lock_storage',
        'revision_conflict',
        'revision_request',
        'revision_read',
        'revision_write',
        'settings_request',
        'settings_source',
        'settings_write',
        'transaction_commit',
        'transaction_start',
        'transaction_storage',
    ], true)) {
        return;
    }

    echo '<div class="notice notice-error is-dismissible"><p>'
        . esc_html(ll_tools_get_category_settings_admin_error_message($error_code))
        . '</p></div>';
}

/**
 * One-time seeding of desired recording types for existing categories.
 * Uses the main defaults (isolation, question, introduction) and does not
 * overwrite categories that already have a selection.
 */
function ll_tools_get_existing_category_settings_seed_batch(
    string $cursor_option,
    ?bool &$complete = null,
    ?bool &$is_last_batch = null
): array {
    global $wpdb;

    $complete = true;
    $is_last_batch = false;
    $cursor = max(0, (int) get_option($cursor_option, 0));
    $batch_size = max(1, min(100, (int) apply_filters(
        'll_tools_category_settings_seed_batch_size',
        25,
        $cursor_option
    )));
    $wpdb->last_error = '';
    $term_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT term_id
         FROM {$wpdb->term_taxonomy}
         WHERE taxonomy = %s AND term_id > %d
         ORDER BY term_id ASC
         LIMIT %d",
        'word-category',
        $cursor,
        $batch_size
    ));
    if (!is_array($term_ids) || $wpdb->last_error !== '') {
        $complete = false;
        return [];
    }

    $term_ids = array_values(array_unique(array_filter(array_map('intval', $term_ids), static function (int $term_id): bool {
        return $term_id > 0;
    })));
    $is_last_batch = count($term_ids) < $batch_size;
    return $term_ids;
}

function ll_tools_advance_existing_category_settings_seed(
    string $cursor_option,
    string $complete_option,
    array $term_ids,
    bool $is_last_batch
): void {
    if ($is_last_batch) {
        delete_option($cursor_option);
        update_option($complete_option, 1);
        return;
    }

    $last_term_id = empty($term_ids) ? 0 : max(array_map('intval', $term_ids));
    if ($last_term_id > 0) {
        update_option($cursor_option, $last_term_id, false);
    }
}

function ll_tools_seed_existing_categories_desired_types() {
    global $wpdb;

    if (!is_admin()) { return; }
    // Run once; if you need to re-run, delete this option.
    if (get_option('ll_seeded_category_desired_types', false)) { return; }
    if (!function_exists('ll_tools_run_vocab_lesson_category_settings_external_mutation')) { return; }

    $batch_complete = true;
    $is_last_batch = false;
    $cursor_option = 'll_seeded_category_desired_types_cursor';
    $terms = ll_tools_get_existing_category_settings_seed_batch(
        $cursor_option,
        $batch_complete,
        $is_last_batch
    );
    if (!$batch_complete) {
        return;
    }

    $defaults = ll_tools_get_main_recording_types();
    foreach ($terms as $tid) {
        $tid = (int) $tid;
        if ($tid <= 0) {
            continue;
        }

        $wpdb->last_error = '';
        $existing = get_term_meta($tid, 'll_desired_recording_types', true);
        if ($wpdb->last_error !== '') {
            return;
        }
        if (!empty($existing)) {
            continue;
        }

        $result = ll_tools_run_vocab_lesson_category_settings_external_mutation(
            $tid,
            static function () use ($tid, $defaults) {
                global $wpdb;

                $wpdb->last_error = '';
                $locked_existing = get_term_meta($tid, 'll_desired_recording_types', true);
                if ($wpdb->last_error !== '') {
                    return ll_tools_vocab_lesson_category_settings_error(
                        'recording_types_source',
                        __('Unable to read recording types right now. Reload the page and try again.', 'll-tools-text-domain'),
                        503,
                        ['retryable' => true]
                    );
                }
                if (!empty($locked_existing)) {
                    return ['changed' => false];
                }

                $wpdb->last_error = '';
                $is_text_only = get_term_meta($tid, 'use_word_titles_for_audio', true) === '1';
                if ($wpdb->last_error !== '') {
                    return ll_tools_vocab_lesson_category_settings_error(
                        'quiz_config_source',
                        __('Unable to read the current category settings. Reload the page and try again.', 'll-tools-text-domain'),
                        503,
                        ['retryable' => true]
                    );
                }
                $to_seed = $is_text_only ? ['isolation'] : $defaults;
                if (!ll_tools_write_verified_vocab_lesson_category_setting_meta(
                    $tid,
                    'll_desired_recording_types',
                    $to_seed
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
        if (is_wp_error($result)) {
            return;
        }
    }

    ll_tools_advance_existing_category_settings_seed(
        $cursor_option,
        'll_seeded_category_desired_types',
        $terms,
        $is_last_batch
    );
}
add_action('admin_init', 'll_tools_seed_existing_categories_desired_types');

function ll_tools_enqueue_word_category_admin_assets(): void {
    if (!function_exists('get_current_screen')) {
        return;
    }

    $screen = get_current_screen();
    if (!$screen || $screen->taxonomy !== 'word-category') {
        return;
    }

    if (function_exists('ll_tools_enqueue_jquery_ui_autocomplete_assets')) {
        ll_tools_enqueue_jquery_ui_autocomplete_assets();
    }
    ll_enqueue_asset_by_timestamp('/js/locale-sort.js', 'll-tools-locale-sort', array(), true);
    ll_enqueue_asset_by_timestamp('/js/manage-wordsets.js', 'manage-wordsets-script', array('jquery', 'jquery-ui-autocomplete', 'jquery-ui-sortable', 'll-tools-locale-sort'), true);
    if (function_exists('ll_tools_enqueue_category_lineup_manager_assets')) {
        ll_tools_enqueue_category_lineup_manager_assets([
            'nonce' => wp_create_nonce('ll_tools_category_lineup_manager'),
        ]);
    }
}
add_action('admin_enqueue_scripts', 'll_tools_enqueue_word_category_admin_assets');

/**
 * Adds the 'Translated Name' field to the add new category form.
 *
 * @param WP_Term $term Term object.
 */
function ll_add_translation_field($term) {
    if (function_exists('ll_tools_should_show_category_translation_ui')) {
        if (!ll_tools_should_show_category_translation_ui()) {
            return;
        }
    } elseif (!ll_tools_is_category_translation_enabled()) {
        return;
    }
    ?>
    <div class="form-field term-translation-wrap">
        <label for="term-translation"><?php esc_html_e('Translated Name', 'll-tools-text-domain'); ?></label>
        <input type="text" name="term_translation" id="term-translation" value="" />
        <p class="description"><?php esc_html_e('Enter the translated name for this category.', 'll-tools-text-domain'); ?></p>
    </div>
    <?php
}

/**
 * Adds the 'Translated Name' field to the edit category form.
 *
 * @param WP_Term $term Term object.
 */
function ll_edit_translation_field($term) {
    if (function_exists('ll_tools_should_show_category_translation_ui')) {
        if (!ll_tools_should_show_category_translation_ui()) {
            return;
        }
    } elseif (!ll_tools_is_category_translation_enabled()) {
        return;
    }

    $translation = get_term_meta($term->term_id, 'term_translation', true);
    ?>
    <tr class="form-field term-translation-wrap">
        <th scope="row">
            <label for="term-translation"><?php esc_html_e('Translated Name', 'll-tools-text-domain'); ?></label>
        </th>
        <td>
            <input type="text" name="term_translation" id="term-translation" value="<?php echo esc_attr($translation); ?>" />
            <p class="description"><?php esc_html_e('Enter the translated name for this category.', 'll-tools-text-domain'); ?></p>
        </td>
    </tr>
    <?php
}

function ll_tools_add_category_privacy_fields(): void {
    if (!ll_tools_current_user_can_manage_category_privacy()) {
        return;
    }
    ?>
    <div class="form-field term-category-visibility-wrap">
        <label for="ll-category-visibility"><?php esc_html_e('Visibility', 'll-tools-text-domain'); ?></label>
        <select name="ll_category_visibility" id="ll-category-visibility">
            <option value="public"><?php esc_html_e('Public', 'll-tools-text-domain'); ?></option>
            <option value="private"><?php esc_html_e('Private', 'll-tools-text-domain'); ?></option>
        </select>
        <p class="description"><?php esc_html_e('Private categories are visible only to administrators and the users assigned below.', 'll-tools-text-domain'); ?></p>
    </div>
    <div class="form-field term-category-access-users-wrap">
        <input type="hidden" name="ll_category_access_user_ids_submitted" value="1" />
        <label for="ll-category-access-user-ids"><?php esc_html_e('Allowed Users', 'll-tools-text-domain'); ?></label>
        <?php ll_tools_render_category_access_user_select([], 'll-category-access-user-ids'); ?>
        <p class="description"><?php esc_html_e('Assign learners, recorders, or other specific users who should be able to view or work inside this private category.', 'll-tools-text-domain'); ?></p>
    </div>
    <?php
}

function ll_tools_edit_category_privacy_fields($term): void {
    if (!ll_tools_current_user_can_manage_category_privacy()) {
        return;
    }

    $privacy_complete = true;
    $visibility = ll_tools_get_category_visibility($term, $privacy_complete);
    $access_complete = true;
    $selected_user_ids = ll_tools_get_category_access_user_ids($term, $access_complete);
    $source_complete = true;
    $source_id = (int) ll_tools_get_category_isolation_source_id($term, $source_complete);
    $inherited_private = false;
    if ($source_id > 0 && $source_id !== (int) $term->term_id) {
        $source_privacy_complete = true;
        $inherited_private = ll_tools_is_category_private($source_id, $source_privacy_complete);
        $privacy_complete = $privacy_complete && $source_privacy_complete;
    }
    if (!$privacy_complete || !$access_complete || !$source_complete) {
        ll_tools_mark_word_category_shared_settings_render_incomplete();
    }
    ?>
    <tr class="form-field term-category-visibility-wrap">
        <th scope="row">
            <label for="ll-category-visibility"><?php esc_html_e('Visibility', 'll-tools-text-domain'); ?></label>
        </th>
        <td>
            <select name="ll_category_visibility" id="ll-category-visibility" <?php disabled($inherited_private || !$privacy_complete || !$source_complete); ?>>
                <option value="public" <?php selected($visibility, 'public'); ?>><?php esc_html_e('Public', 'll-tools-text-domain'); ?></option>
                <option value="private" <?php selected($visibility, 'private'); ?>><?php esc_html_e('Private', 'll-tools-text-domain'); ?></option>
            </select>
            <p class="description"><?php esc_html_e('Private categories are visible only to administrators and the users assigned below.', 'll-tools-text-domain'); ?></p>
            <?php if ($inherited_private) : ?>
                <p class="description"><?php esc_html_e('This category inherits private visibility from its source category.', 'll-tools-text-domain'); ?></p>
            <?php endif; ?>
        </td>
    </tr>
    <tr class="form-field term-category-access-users-wrap">
        <th scope="row">
            <label for="ll-category-access-user-ids"><?php esc_html_e('Allowed Users', 'll-tools-text-domain'); ?></label>
        </th>
        <td>
            <input type="hidden" name="ll_category_access_user_ids_submitted" value="1" />
            <?php ll_tools_render_category_access_user_select($selected_user_ids, 'll-category-access-user-ids'); ?>
            <p class="description"><?php esc_html_e('Assign learners, recorders, or other specific users who should be able to view or work inside this private category.', 'll-tools-text-domain'); ?></p>
        </td>
    </tr>
    <?php
}

function ll_tools_save_category_privacy_fields($term_id): void {
    // Compatibility entry point; taxonomy hooks use the single guarded writer.
    ll_tools_save_word_category_shared_settings((int) $term_id);
}

/**
 * Saves the 'Translated Name' meta field for a term.
 *
 * @param int    $term_id Term ID.
 * @param string $taxonomy Taxonomy name.
 */
function ll_save_translation_field($term_id, $taxonomy) {
    if (isset($_POST['term_translation'])) {
        $translation = sanitize_text_field($_POST['term_translation']);
        update_term_meta($term_id, 'term_translation', $translation);
    }
}

if (!function_exists('ll_tools_preserve_word_category_name_ampersands')) {
    /**
     * Keep literal ampersands in category names after WordPress' term-name save filters.
     */
    function ll_tools_preserve_word_category_name_ampersands($name): string {
        $value = is_string($name) ? $name : (string) $name;
        if ($value === '' || strpos($value, '&') === false) {
            return $value;
        }

        $normalized = preg_replace_callback(
            '/&(?:amp|#0*38|#x0*26);/i',
            static function (): string {
                return '&';
            },
            $value
        );

        return is_string($normalized) ? $normalized : $value;
    }
}
add_filter('pre_word-category_name', 'll_tools_preserve_word_category_name_ampersands', 99);

/**
 * Resolve the user-facing display name for a word-category term.
 *
 * @param int|WP_Term $term  Term ID or object (taxonomy: word-category)
 * @param array $args {
 *   @type bool|null   $enable_translation  Default: resolved from the provided word set IDs or legacy site option
 *   @type string|null $target_language     Default: resolved from the provided word set IDs or legacy site option
 *   @type string|null $site_language       Default: get_locale() (e.g., 'en_US', 'tr_TR')
 *   @type bool        $use_entity_translation  Read per-locale names. Disable for stored titles.
 *   @type string      $meta_key            Default: 'term_translation'
 *   @type int[]|int|string|WP_Term $wordset_ids Optional word set context used to resolve language settings
 * }
 * @param bool|null $complete Set false when a translation/meta source read fails.
 * @return string
 */
function ll_tools_get_category_display_name($term, array $args = [], ?bool &$complete = null) {
    global $wpdb;

    $complete = true;
    $tax = 'word-category';
    if (!($term instanceof WP_Term)) {
        $wpdb->last_error = '';
        $term = get_term($term, $tax);
        if (is_wp_error($term) || $wpdb->last_error !== '') {
            $complete = false;
        }
    }
    if (!($term instanceof WP_Term) || is_wp_error($term)) {
        return '';
    }

    $wpdb->last_error = '';
    $wordset_ids = isset($args['wordset_ids']) && function_exists('ll_tools_normalize_wordset_setting_ids')
        ? ll_tools_normalize_wordset_setting_ids($args['wordset_ids'])
        : [];
    $defaults = [
        'enable_translation' => function_exists('ll_tools_is_wordset_category_translation_enabled')
            ? ll_tools_is_wordset_category_translation_enabled($wordset_ids)
            : (bool) get_option('ll_enable_category_translation', 0),
        'target_language'    => function_exists('ll_tools_get_wordset_translation_language')
            ? strtolower((string) ll_tools_get_wordset_translation_language($wordset_ids))
            : strtolower((string) get_option('ll_translation_language', 'en')),
        'site_language'      => strtolower((string) get_locale()),
        'meta_key'           => 'term_translation',
        'use_entity_translation' => true,
        'wordset_ids'        => $wordset_ids,
    ];
    $opts = array_merge($defaults, $args);
    if (isset($opts['wordset_ids']) && function_exists('ll_tools_normalize_wordset_setting_ids')) {
        $opts['wordset_ids'] = ll_tools_normalize_wordset_setting_ids($opts['wordset_ids']);
    }
    $complete = $complete && $wpdb->last_error === '';
    $cacheable = !has_filter('ll_tools_category_display_name');

    if ($cacheable) {
        $term_id = (int) $term->term_id;
        $category_version = function_exists('ll_tools_get_category_cache_version')
            ? (int) ll_tools_get_category_cache_version($term_id)
            : 1;
        if ($category_version < 1) {
            $category_version = 1;
        }
        $category_epoch = function_exists('ll_tools_get_category_cache_epoch')
            ? max(1, (int) ll_tools_get_category_cache_epoch())
            : 1;

        $cache_key = 'll_wc_display_name_' . md5(wp_json_encode([
            'term_id' => $term_id,
            'version' => $category_version,
            'category_epoch' => $category_epoch,
            'enable_translation' => !empty($opts['enable_translation']) ? 1 : 0,
            'target_language' => (string) ($opts['target_language'] ?? ''),
            'site_language' => (string) ($opts['site_language'] ?? ''),
            'meta_key' => (string) ($opts['meta_key'] ?? 'term_translation'),
            'use_entity_translation' => !empty($opts['use_entity_translation']),
            'wordset_ids' => array_values(array_map('intval', (array) ($opts['wordset_ids'] ?? []))),
            'schema' => 5,
        ]));
        $cache_group = 'll_tools_quiz_category';
        $cache_ttl = 6 * HOUR_IN_SECONDS;

        $request_cache =& ll_tools_site_request_cache(__FUNCTION__);
        if (isset($request_cache[$cache_key]) && is_string($request_cache[$cache_key])) {
            return $request_cache[$cache_key];
        }

        $cached = wp_cache_get($cache_key, $cache_group);
        if (is_string($cached)) {
            $request_cache[$cache_key] = $cached;
            return $cached;
        }
    }

    $display = $term->name;
    $has_translation = false;
    if (!empty($opts['use_entity_translation']) && function_exists('ll_tools_get_entity_translation')) {
        $wpdb->last_error = '';
        $localized_display = ll_tools_get_entity_translation('term', (int) $term->term_id, 'name', [
            'site_language' => (string) ($opts['site_language'] ?? ''),
        ]);
        $complete = $complete && $wpdb->last_error === '';
        if ($localized_display !== '') {
            $display = $localized_display;
            $has_translation = true;
        }
    }

    $use_translations = $opts['enable_translation']
        && $opts['target_language'] !== ''
        && strpos($opts['site_language'], $opts['target_language']) === 0;

    if (!$has_translation && $use_translations) {
        $wpdb->last_error = '';
        $maybe = get_term_meta($term->term_id, $opts['meta_key'], true);
        $complete = $complete && $wpdb->last_error === '';
        if (is_string($maybe) && $maybe !== '') {
            $display = $maybe;
        }
    }

    /**
     * Filter the resolved display name for a category term.
     *
     * @param string  $display
     * @param WP_Term $term
     * @param array   $opts
     */
    $result = apply_filters('ll_tools_category_display_name', $display, $term, $opts);
    $result = is_string($result) ? $result : (string) $result;
    if (function_exists('ll_tools_decode_display_entities')) {
        $result = ll_tools_decode_display_entities($result);
    }

    if ($cacheable && $complete) {
        $request_cache[$cache_key] = $result;
        wp_cache_set($cache_key, $result, $cache_group, $cache_ttl);
    }

    return $result;
}

/**
 * Checks if category translation is enabled.
 *
 * @return bool True if enabled, false otherwise.
 */
function ll_tools_is_category_translation_enabled($wordset_ids = []) {
    if (function_exists('ll_tools_is_wordset_category_translation_enabled')) {
        return (bool) ll_tools_is_wordset_category_translation_enabled($wordset_ids);
    }

    return (bool) get_option('ll_enable_category_translation', 0);
}

/**
 * Allowed prompt + answer option types for quizzes.
 */
function ll_tools_get_quiz_prompt_types(): array {
    return [
        'audio',
        'audio_text_translation',
        'audio_text_title',
        'image',
        'image_audio',
        'image_text_translation',
        'image_text_title',
        'text_translation',
        'text_title',
    ];
}
function ll_tools_get_quiz_option_types(): array {
    return ['image', 'image_text_translation', 'text_translation', 'text_title', 'audio', 'text_audio'];
}

function ll_tools_get_quiz_prompt_text_type($prompt_type, bool $use_titles = false): string {
    $val = is_string($prompt_type) ? strtolower(trim($prompt_type)) : '';

    switch ($val) {
        case 'text':
            return $use_titles ? 'text_title' : 'text_translation';
        case 'text_translation':
        case 'audio_text_translation':
        case 'image_text_translation':
            return 'text_translation';
        case 'text_title':
        case 'audio_text_title':
        case 'image_text_title':
            return 'text_title';
        default:
            return '';
    }
}

function ll_tools_quiz_prompt_type_has_text($prompt_type, bool $use_titles = false): bool {
    return ll_tools_get_quiz_prompt_text_type($prompt_type, $use_titles) !== '';
}

function ll_tools_quiz_prompt_type_has_audio($prompt_type): bool {
    switch (sanitize_key((string) $prompt_type)) {
        case 'audio':
        case 'audio_text_translation':
        case 'audio_text_title':
        case 'image_audio':
            return true;
        default:
            return false;
    }
}

function ll_tools_quiz_prompt_type_has_image($prompt_type): bool {
    switch (sanitize_key((string) $prompt_type)) {
        case 'image':
        case 'image_audio':
        case 'image_text_translation':
        case 'image_text_title':
            return true;
        default:
            return false;
    }
}

function ll_tools_get_quiz_prompt_type_label(string $prompt_type): string {
    switch (sanitize_key($prompt_type)) {
        case 'audio_text_translation':
            return __('Play audio + show text (translation)', 'll-tools-text-domain');
        case 'audio_text_title':
            return __('Play audio + show text (title)', 'll-tools-text-domain');
        case 'image':
            return __('Show image', 'll-tools-text-domain');
        case 'image_audio':
            return __('Show image + play audio', 'll-tools-text-domain');
        case 'image_text_translation':
            return __('Show image + text (translation)', 'll-tools-text-domain');
        case 'image_text_title':
            return __('Show image + text (title)', 'll-tools-text-domain');
        case 'text_translation':
            return __('Show text (translation)', 'll-tools-text-domain');
        case 'text_title':
            return __('Show text (title)', 'll-tools-text-domain');
        case 'audio':
        default:
            return __('Play audio', 'll-tools-text-domain');
    }
}

function ll_tools_get_quiz_option_type_label(string $option_type): string {
    switch (sanitize_key($option_type)) {
        case 'image_text_translation':
            return __('Images + text (translation)', 'll-tools-text-domain');
        case 'text_translation':
            return __('Text (translation)', 'll-tools-text-domain');
        case 'text_title':
            return __('Text (title)', 'll-tools-text-domain');
        case 'audio':
            return __('Audio', 'll-tools-text-domain');
        case 'text_audio':
            return __('Text + audio pairs', 'll-tools-text-domain');
        case 'image':
        default:
            return __('Images', 'll-tools-text-domain');
    }
}

function ll_tools_get_category_quiz_presentation_label(array $config): string {
    $prompt_type = isset($config['prompt_type']) ? (string) $config['prompt_type'] : 'audio';
    $option_type = isset($config['option_type']) ? (string) $config['option_type'] : 'image';

    return sprintf(
        __('%1$s -> %2$s', 'll-tools-text-domain'),
        ll_tools_get_quiz_prompt_type_label($prompt_type),
        ll_tools_get_quiz_option_type_label($option_type)
    );
}

function ll_tools_is_text_quiz_type($value): bool {
    return ll_tools_quiz_prompt_type_has_text($value);
}

function ll_tools_quiz_option_type_has_image($option_type): bool {
    return in_array(sanitize_key((string) $option_type), ['image', 'image_text_translation'], true);
}

function ll_tools_quiz_option_type_uses_translation_label($option_type): bool {
    return in_array(sanitize_key((string) $option_type), ['image_text_translation', 'text_translation', 'text_audio'], true);
}

/**
 * Normalize stored prompt/option values with safe fallbacks.
 */
function ll_tools_normalize_quiz_prompt_type($value, bool $use_titles = false): string {
    $val = is_string($value) ? strtolower($value) : '';
    // Map legacy value "text" to the appropriate new variant
    if ($val === 'text') {
        return $use_titles ? 'text_title' : 'text_translation';
    }
    return in_array($val, ll_tools_get_quiz_prompt_types(), true) ? $val : 'audio';
}
/**
 * Resolve a text option type so text-only quizzes use the complementary text side.
 *
 * @param string $prompt_type
 * @param bool   $use_titles
 * @return string
 */
function ll_tools_resolve_text_option_type_for_prompt($prompt_type, bool $use_titles = false): string {
    $prompt_text_type = ll_tools_get_quiz_prompt_text_type($prompt_type, $use_titles);
    if ($prompt_text_type === 'text_title') {
        return 'text_translation';
    }
    if ($prompt_text_type === 'text_translation') {
        return 'text_title';
    }
    return $use_titles ? 'text_title' : 'text_translation';
}

function ll_tools_normalize_quiz_option_type($value, bool $use_titles = false, string $prompt_type = ''): string {
    $val = is_string($value) ? strtolower(trim($value)) : '';
    // Map legacy value "text" and UI aliases to the appropriate text variant.
    if (in_array($val, ['text', 'text_match_prompt', 'text_only'], true)) {
        return ll_tools_resolve_text_option_type_for_prompt($prompt_type, $use_titles);
    }
    $normalized = in_array($val, ll_tools_get_quiz_option_types(), true)
        ? $val
        : ($use_titles ? 'text_title' : 'image');

    $normalized_prompt = ll_tools_normalize_quiz_prompt_type($prompt_type, $use_titles);
    $prompt_text_type = ll_tools_get_quiz_prompt_text_type($normalized_prompt, $use_titles);
    if ($prompt_text_type !== '' && $normalized === $prompt_text_type) {
        return ll_tools_resolve_text_option_type_for_prompt($normalized_prompt, $use_titles);
    }

    return $normalized;
}

function ll_tools_should_keep_word_titles_for_audio_meta(string $prompt_type, string $option_type, bool $existing_use_titles): bool {
    if ($option_type === 'text_title') {
        return true;
    }

    return $existing_use_titles
        && $prompt_type === 'audio'
        && $option_type === 'text_translation';
}

function ll_tools_sync_word_titles_for_audio_meta(int $term_id, string $prompt_type, string $option_type, bool $existing_use_titles): void {
    if (ll_tools_should_keep_word_titles_for_audio_meta($prompt_type, $option_type, $existing_use_titles)) {
        update_term_meta($term_id, 'use_word_titles_for_audio', '1');
        return;
    }

    delete_term_meta($term_id, 'use_word_titles_for_audio');
}

/**
 * Resolve defaults + persisted settings for how a category should quiz.
 *
 * @param int|WP_Term $term Term id or object.
 * @param bool|null $complete Set false when a source read needed for a legacy default fails.
 * @return array { prompt_type, option_type, use_titles, learning_supported, self_check_supported }
 */
function ll_tools_get_category_quiz_config($term, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $fallback = [
        'prompt_type'        => 'audio',
        'option_type'        => 'image',
        'use_titles'         => false,
        'learning_supported' => true,
        'self_check_supported' => true,
        'question_limit' => 0,
    ];

    if (!($term instanceof WP_Term)) {
        $wpdb->last_error = '';
        $term = get_term($term, 'word-category');
        if (is_wp_error($term) || $wpdb->last_error !== '') {
            $complete = false;
            return $fallback;
        }
    }
    if (!($term instanceof WP_Term)) {
        return $fallback;
    }

    $term_id = (int) $term->term_id;
    $use_titles_complete = true;
    $question_limit_complete = true;
    $question_limit = ll_tools_get_quiz_question_limit($term, $question_limit_complete);
    $complete = $complete && $question_limit_complete;
    $use_titles_legacy = ll_tools_get_category_meta_with_source_fallback(
        $term,
        'use_word_titles_for_audio',
        true,
        $use_titles_complete
    ) === '1';
    $complete = $complete && $use_titles_complete;

    $option_type_complete = true;
    $stored_option_type_raw = ll_tools_get_category_meta_with_source_fallback(
        $term,
        'll_quiz_option_type',
        true,
        $option_type_complete
    );
    $complete = $complete && $option_type_complete;
    $stored_option_type = is_string($stored_option_type_raw) ? $stored_option_type_raw : (string) $stored_option_type_raw;

    $prompt_type_complete = true;
    $stored_prompt_type_raw = ll_tools_get_category_meta_with_source_fallback(
        $term,
        'll_quiz_prompt_type',
        true,
        $prompt_type_complete
    );
    $complete = $complete && $prompt_type_complete;
    $stored_prompt_type = is_string($stored_prompt_type_raw) ? $stored_prompt_type_raw : (string) $stored_prompt_type_raw;
    $prompt_type = ll_tools_normalize_quiz_prompt_type($stored_prompt_type, $use_titles_legacy);

    $category_version = function_exists('ll_tools_get_category_cache_version')
        ? (int) ll_tools_get_category_cache_version($term_id)
        : 1;
    if ($category_version < 1) {
        $category_version = 1;
    }
    $content_fallback_epoch = function_exists('ll_tools_get_quiz_content_fallback_epoch')
        ? ll_tools_get_quiz_content_fallback_epoch()
        : 'qcf-unavailable';

    $cache_key = 'll_wc_quiz_cfg_' . md5(wp_json_encode([
        'term_id' => $term_id,
        'version' => $category_version,
        'use_titles_legacy' => $use_titles_legacy ? 1 : 0,
        'stored_option_type' => $stored_option_type,
        'stored_prompt_type' => $stored_prompt_type,
        'question_limit' => $question_limit,
        'content_fallback_epoch' => $content_fallback_epoch,
        'schema' => 4,
    ]));
    $cache_group = 'll_tools_quiz_category';
    $cache_ttl = 6 * HOUR_IN_SECONDS;

    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);
    if ($complete && isset($request_cache[$cache_key]) && is_array($request_cache[$cache_key])) {
        return $request_cache[$cache_key];
    }

    if ($complete) {
        $cached = wp_cache_get($cache_key, $cache_group);
        if (is_array($cached)) {
            $request_cache[$cache_key] = $cached;
            return $cached;
        }
    }

    // Back-compat: derive an option type if none stored yet (older categories)
    if ($stored_option_type !== '') {
        $option_type = ll_tools_normalize_quiz_option_type($stored_option_type, $use_titles_legacy, $prompt_type);
    } else {
        $default_complete = true;
        $default_option_type = ll_tools_default_option_type_for_category(
            $term,
            LL_TOOLS_MIN_WORDS_PER_QUIZ,
            [],
            $default_complete
        );
        $complete = $complete && $default_complete;
        $option_type = ll_tools_normalize_quiz_option_type(
            $default_option_type,
            $use_titles_legacy,
            $prompt_type
        );
    }

    // If legacy flag is present with legacy/empty option storage, prefer title-based text option.
    $stored_option_type_normalized = is_string($stored_option_type) ? strtolower(trim($stored_option_type)) : '';
    if ($option_type === 'text_translation' && $use_titles_legacy && in_array($stored_option_type_normalized, ['', 'text'], true)) {
        $option_type = 'text_title';
    }

    $is_prompt_card_question_style = ll_tools_quiz_prompt_type_has_image($prompt_type)
        && ll_tools_quiz_prompt_type_has_audio($prompt_type)
        && in_array($option_type, ['audio', 'text_audio'], true);

    // Learning mode is tricky when prompting with an image but only text answers exist.
    $learning_supported = !(ll_tools_quiz_prompt_type_has_image($prompt_type) && in_array($option_type, ['text_title', 'text_translation'], true));
    if ($is_prompt_card_question_style) {
        $learning_supported = false;
    }

    $result = [
        'prompt_type'        => $prompt_type,
        'option_type'        => $option_type,
        'use_titles'         => ($option_type === 'text_title') || $use_titles_legacy,
        'learning_supported' => $learning_supported,
        'self_check_supported' => !$is_prompt_card_question_style,
        'question_limit' => $question_limit,
    ];

    if ($complete) {
        $request_cache[$cache_key] = $result;
        wp_cache_set($cache_key, $result, $cache_group, $cache_ttl);
    }

    return $result;
}

/**
 * Helpers to evaluate resource requirements for a quiz configuration.
 */
function ll_tools_quiz_requires_audio(array $config, string $display_mode = ''): bool {
    $prompt_type = isset($config['prompt_type']) ? (string) $config['prompt_type'] : 'audio';
    $option_type = isset($config['option_type']) ? (string) $config['option_type'] : $display_mode;
    $needs_option_audio = in_array($option_type, ['audio', 'text_audio'], true);
    $needs_prompt_audio = ll_tools_quiz_prompt_type_has_audio($prompt_type);
    return $needs_option_audio || $needs_prompt_audio;
}

function ll_tools_quiz_requires_image(array $config, string $display_mode = ''): bool {
    $prompt_type = isset($config['prompt_type']) ? (string) $config['prompt_type'] : 'audio';
    $option_type = isset($config['option_type']) ? (string) $config['option_type'] : $display_mode;
    return ll_tools_quiz_prompt_type_has_image($prompt_type) || ll_tools_quiz_option_type_has_image($option_type);
}

function ll_tools_apply_wordset_quiz_presentation_overrides(
    array $config,
    $wordset_ids = [],
    ?bool &$complete = null
): array {
    $complete = true;
    $ids = array_values(array_filter(array_map('intval', (array) $wordset_ids), static function (int $id): bool {
        return $id > 0;
    }));

    if (empty($ids)) {
        return $config;
    }
    if (!function_exists('ll_tools_wordset_uses_sign_language_mode')) {
        $complete = false;
        return $config;
    }

    $sign_mode_complete = true;
    $uses_sign_language_mode = ll_tools_wordset_uses_sign_language_mode($ids, $sign_mode_complete);
    $complete = $sign_mode_complete;
    if (!$sign_mode_complete || !$uses_sign_language_mode) {
        return $config;
    }

    $prompt_type = ll_tools_normalize_quiz_prompt_type((string) ($config['prompt_type'] ?? 'audio'), !empty($config['use_titles']));
    $option_type = ll_tools_normalize_quiz_option_type((string) ($config['option_type'] ?? 'image'), !empty($config['use_titles']), $prompt_type);

    switch ($prompt_type) {
        case 'audio':
            $prompt_type = 'image';
            break;
        case 'audio_text_translation':
            $prompt_type = 'image_text_translation';
            break;
        case 'audio_text_title':
            $prompt_type = 'image_text_title';
            break;
        case 'image_audio':
            $prompt_type = 'image';
            break;
    }

    switch ($option_type) {
        case 'audio':
            $option_type = 'image';
            break;
        case 'text_audio':
            $option_type = !empty($config['use_titles']) ? 'text_title' : 'text_translation';
            break;
    }

    $learning_prompt_type = 'image';
    $learning_option_type = 'image';
    $learning_supported = !(ll_tools_quiz_prompt_type_has_image($learning_prompt_type) && in_array($learning_option_type, ['text_title', 'text_translation'], true));

    $config['prompt_type'] = $prompt_type;
    $config['option_type'] = $option_type;
    $config['learning_prompt_type'] = $learning_prompt_type;
    $config['learning_option_type'] = $learning_option_type;
    $config['use_titles'] = ($option_type === 'text_title') || !empty($config['use_titles']);
    $config['learning_supported'] = $learning_supported;
    $config['self_check_supported'] = true;
    $config['sign_language_mode'] = true;

    return $config;
}

function ll_tools_get_category_game_definitions(): array {
    return [
        'space-shooter' => [
            'slug' => 'space-shooter',
            'label' => __('Space Shooter', 'll-tools-text-domain'),
        ],
        'bubble-pop' => [
            'slug' => 'bubble-pop',
            'label' => __('Bubble Pop', 'll-tools-text-domain'),
        ],
        'unscramble' => [
            'slug' => 'unscramble',
            'label' => __('Unscramble', 'll-tools-text-domain'),
        ],
        'speaking-stack' => [
            'slug' => 'speaking-stack',
            'label' => __('Word Stack', 'll-tools-text-domain'),
        ],
        'line-up' => [
            'slug' => 'line-up',
            'label' => __('Line-Up', 'll-tools-text-domain'),
        ],
    ];
}

function ll_tools_get_category_game_slugs(): array {
    return array_values(array_keys(ll_tools_get_category_game_definitions()));
}

function ll_tools_get_category_default_enabled_game_slugs(): array {
    return array_values(array_filter(
        ll_tools_get_category_game_slugs(),
        static function (string $game_slug): bool {
            return $game_slug !== 'line-up';
        }
    ));
}

function ll_tools_normalize_category_enabled_games($value, bool $include_speaking_preview = false): array {
    if (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return [];
        }

        if ($trimmed[0] === '[' || $trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = preg_split('/\s*,\s*/', $trimmed);
            }
        } else {
            $value = preg_split('/\s*,\s*/', $trimmed);
        }
    }

    if (!is_array($value)) {
        return [];
    }

    $allowed = array_fill_keys(ll_tools_get_category_game_slugs(), true);
    if ($include_speaking_preview) {
        // The hosted diagnostic preview can still use categories configured for the retired game.
        $allowed['speaking-practice'] = true;
    }
    $enabled = [];
    foreach ($value as $raw_slug) {
        $slug = sanitize_key((string) $raw_slug);
        if ($slug === '' || empty($allowed[$slug])) {
            continue;
        }
        $enabled[$slug] = $slug;
    }

    return array_values($enabled);
}

function ll_tools_get_category_enabled_games($term, ?bool &$complete = null, bool $include_speaking_preview = false): array {
    $complete = true;
    if (!($term instanceof WP_Term)) {
        $term_complete = true;
        $term = ll_tools_resolve_word_category_term($term, $term_complete);
        if (!$term_complete) {
            $complete = false;
            return [];
        }
    }
    if (!($term instanceof WP_Term) || $term->taxonomy !== 'word-category') {
        return [];
    }

    $meta_complete = true;
    $enabled_games = ll_tools_get_category_meta_with_source_fallback(
        $term,
        LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY,
        false,
        $meta_complete
    );
    if (!$meta_complete) {
        $complete = false;
        return [];
    }

    return ll_tools_normalize_category_enabled_games($enabled_games, $include_speaking_preview);
}

function ll_tools_is_category_enabled_for_game($term, string $game_slug, ?bool &$complete = null): bool {
    $complete = true;
    $game_slug = sanitize_key($game_slug);
    if ($game_slug === '') {
        return false;
    }
    if ($game_slug === 'line-up' && !($term instanceof WP_Term)) {
        $term_complete = true;
        $term = ll_tools_resolve_word_category_term($term, $term_complete);
        if (!$term_complete) {
            $complete = false;
            return false;
        }
    }
    if ($game_slug === 'line-up' && $term instanceof WP_Term) {
        $term_slug = sanitize_title((string) ($term->slug ?? ''));
        $term_name = strtolower(trim((string) ($term->name ?? '')));
        if ($term_slug === 'numbers' || $term_name === 'numbers') {
            return true;
        }
    }

    $enabled_games_complete = true;
    $enabled_games = ll_tools_get_category_enabled_games($term, $enabled_games_complete, $game_slug === 'speaking-practice');
    if (!$enabled_games_complete) {
        $complete = false;
        return false;
    }

    return in_array($game_slug, $enabled_games, true)
        || ($game_slug === 'speaking-practice' && in_array('speaking-stack', $enabled_games, true));
}

/** Old migrations must not replace the new policy with spelling and speech games. */
function ll_tools_category_has_wordset_game_policy(int $term_id, ?bool &$complete = null): bool {
    $owner = ll_tools_get_category_wordset_owner_id($term_id, $complete);
    return $complete && $owner > 0
        && ll_tools_get_checked_term_meta($owner, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY, $complete) !== '';
}

function ll_tools_seed_existing_categories_enabled_games(): void {
    global $wpdb;

    if (!is_admin()) {
        return;
    }
    if (get_option('ll_seeded_category_enabled_games_v1', false)) {
        return;
    }
    if (!function_exists('ll_tools_run_vocab_lesson_category_settings_external_mutation')) {
        return;
    }

    $enabled_games = ll_tools_get_category_default_enabled_game_slugs();
    $batch_complete = true;
    $is_last_batch = false;
    $cursor_option = 'll_seeded_category_enabled_games_v1_cursor';
    $term_ids = ll_tools_get_existing_category_settings_seed_batch(
        $cursor_option,
        $batch_complete,
        $is_last_batch
    );
    if (!$batch_complete) {
        return;
    }

    foreach ((array) $term_ids as $term_id) {
        $term_id = (int) $term_id;
        if ($term_id <= 0) {
            continue;
        }

        if (ll_tools_category_has_wordset_game_policy($term_id, $policy_complete)) {
            continue;
        }
        if (!$policy_complete) {
            return;
        }

        $wpdb->last_error = '';
        $has_existing_meta = metadata_exists('term', $term_id, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY);
        if ($wpdb->last_error !== '') {
            return;
        }
        if ($has_existing_meta) {
            continue;
        }

        $result = ll_tools_run_vocab_lesson_category_settings_external_mutation(
            $term_id,
            static function () use ($term_id, $enabled_games) {
                global $wpdb;

                $wpdb->last_error = '';
                $locked_has_existing_meta = metadata_exists(
                    'term',
                    $term_id,
                    LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY
                );
                if ($wpdb->last_error !== '') {
                    return ll_tools_vocab_lesson_category_settings_error(
                        'games_source',
                        __('Unable to read the current category settings. Reload the page and try again.', 'll-tools-text-domain'),
                        503,
                        ['retryable' => true]
                    );
                }
                if ($locked_has_existing_meta) {
                    return ['changed' => false];
                }
                if (!ll_tools_write_verified_vocab_lesson_category_setting_meta(
                    $term_id,
                    LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY,
                    $enabled_games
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
        if (is_wp_error($result)) {
            return;
        }
    }

    ll_tools_advance_existing_category_settings_seed(
        $cursor_option,
        'll_seeded_category_enabled_games_v1',
        $term_ids,
        $is_last_batch
    );
}
add_action('admin_init', 'll_tools_seed_existing_categories_enabled_games');

function ll_tools_should_upgrade_category_enabled_games_for_unscramble(array $enabled_games, bool $has_existing_meta = true): bool {
    $enabled_games = ll_tools_normalize_category_enabled_games($enabled_games);
    if (in_array('unscramble', $enabled_games, true)) {
        return false;
    }

    if (!$has_existing_meta) {
        return true;
    }

    $legacy_defaults = ll_tools_normalize_category_enabled_games(array_values(array_filter(
        ll_tools_get_category_default_enabled_game_slugs(),
        static function (string $game_slug): bool {
            return $game_slug !== 'unscramble';
        }
    )));

    return empty(array_diff($enabled_games, $legacy_defaults))
        && empty(array_diff($legacy_defaults, $enabled_games));
}

function ll_tools_seed_existing_categories_enabled_games_v2(): void {
    global $wpdb;

    if (!is_admin()) {
        return;
    }
    if (get_option('ll_seeded_category_enabled_games_v2', false)) {
        return;
    }
    if (!function_exists('ll_tools_run_vocab_lesson_category_settings_external_mutation')) {
        return;
    }

    $batch_complete = true;
    $is_last_batch = false;
    $cursor_option = 'll_seeded_category_enabled_games_v2_cursor';
    $term_ids = ll_tools_get_existing_category_settings_seed_batch(
        $cursor_option,
        $batch_complete,
        $is_last_batch
    );
    if (!$batch_complete) {
        return;
    }

    foreach ((array) $term_ids as $term_id) {
        $term_id = (int) $term_id;
        if ($term_id <= 0) {
            continue;
        }

        if (ll_tools_category_has_wordset_game_policy($term_id, $policy_complete)) {
            continue;
        }
        if (!$policy_complete) {
            return;
        }

        $wpdb->last_error = '';
        $has_existing_meta = metadata_exists('term', $term_id, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY);
        if ($wpdb->last_error !== '') {
            return;
        }
        $enabled_games_complete = true;
        $enabled_games = $has_existing_meta
            ? ll_tools_get_category_enabled_games($term_id, $enabled_games_complete)
            : [];
        if (!$enabled_games_complete) {
            return;
        }
        if (!ll_tools_should_upgrade_category_enabled_games_for_unscramble($enabled_games, $has_existing_meta)) {
            continue;
        }

        $result = ll_tools_run_vocab_lesson_category_settings_external_mutation(
            $term_id,
            static function () use ($term_id) {
                global $wpdb;

                $wpdb->last_error = '';
                $locked_has_existing_meta = metadata_exists(
                    'term',
                    $term_id,
                    LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY
                );
                if ($wpdb->last_error !== '') {
                    return ll_tools_vocab_lesson_category_settings_error(
                        'games_source',
                        __('Unable to read the current category settings. Reload the page and try again.', 'll-tools-text-domain'),
                        503,
                        ['retryable' => true]
                    );
                }

                $locked_enabled_games_complete = true;
                $locked_enabled_games = $locked_has_existing_meta
                    ? ll_tools_get_category_enabled_games($term_id, $locked_enabled_games_complete)
                    : [];
                if (!$locked_enabled_games_complete) {
                    return ll_tools_vocab_lesson_category_settings_error(
                        'games_source',
                        __('Unable to read the current category settings. Reload the page and try again.', 'll-tools-text-domain'),
                        503,
                        ['retryable' => true]
                    );
                }
                if (!ll_tools_should_upgrade_category_enabled_games_for_unscramble(
                    $locked_enabled_games,
                    $locked_has_existing_meta
                )) {
                    return ['changed' => false];
                }

                if ($locked_has_existing_meta) {
                    $locked_enabled_games[] = 'unscramble';
                    $games_to_store = ll_tools_normalize_category_enabled_games($locked_enabled_games);
                } else {
                    $games_to_store = ll_tools_get_category_default_enabled_game_slugs();
                }
                if (!ll_tools_write_verified_vocab_lesson_category_setting_meta(
                    $term_id,
                    LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY,
                    $games_to_store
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
        if (is_wp_error($result)) {
            return;
        }
    }

    ll_tools_advance_existing_category_settings_seed(
        $cursor_option,
        'll_seeded_category_enabled_games_v2',
        $term_ids,
        $is_last_batch
    );
}
add_action('admin_init', 'll_tools_seed_existing_categories_enabled_games_v2');

function ll_tools_normalize_category_lineup_direction($value): string {
    $direction = sanitize_key((string) $value);
    return in_array($direction, ['auto', 'ltr', 'rtl'], true) ? $direction : 'auto';
}

function ll_tools_category_lineup_page_size(): int {
    $page_size = (int) apply_filters('ll_tools_category_lineup_page_size', 25);
    return max(5, min(50, $page_size));
}

function ll_tools_category_lineup_replace_limit(): int {
    $limit = (int) apply_filters('ll_tools_category_lineup_replace_limit', 100);
    return max(1, min(500, $limit));
}

function ll_tools_get_category_lineup_manager_i18n(): array {
    return [
        'loading' => __('Loading Line-Up words...', 'll-tools-text-domain'),
        'sequenceHeading' => __('Custom sequence', 'll-tools-text-domain'),
        'sequenceHelp' => __('Custom-positioned words are used first in the order shown. Other category words follow automatically.', 'll-tools-text-domain'),
        'noSequence' => __('No custom positions yet. Category words currently follow their automatic order.', 'll-tools-text-domain'),
        'candidatesHeading' => __('Find category words', 'll-tools-text-domain'),
        'searchPlaceholder' => __('Search words', 'll-tools-text-domain'),
        'search' => __('Search', 'll-tools-text-domain'),
        'clearSearch' => __('Clear search', 'll-tools-text-domain'),
        'previous' => __('Previous', 'll-tools-text-domain'),
        'next' => __('Next', 'll-tools-text-domain'),
        'pageSummary' => __('Page {page} of {pages}', 'll-tools-text-domain'),
        'selected' => __('Custom positioned', 'll-tools-text-domain'),
        'add' => __('Add to custom sequence', 'll-tools-text-domain'),
        'reset' => __('Reset to automatic position', 'll-tools-text-domain'),
        'moveUp' => __('Move earlier', 'll-tools-text-domain'),
        'moveDown' => __('Move later', 'll-tools-text-domain'),
        'loadError' => __('Unable to load Line-Up words right now.', 'll-tools-text-domain'),
        'retry' => __('Retry', 'll-tools-text-domain'),
        'updateError' => __('Unable to update the Line-Up sequence right now.', 'll-tools-text-domain'),
        'updating' => __('Updating sequence...', 'll-tools-text-domain'),
        'updated' => __('Sequence updated.', 'll-tools-text-domain'),
        'noCandidates' => __('No category words match this search.', 'll-tools-text-domain'),
        'missingWord' => __('Unavailable word #%d', 'll-tools-text-domain'),
    ];
}

function ll_tools_enqueue_category_lineup_manager_assets(array $context = []): void {
    ll_enqueue_asset_by_timestamp(
        '/css/category-lineup-manager.css',
        'll-tools-category-lineup-manager-css'
    );
    ll_enqueue_asset_by_timestamp(
        '/js/category-lineup-manager.js',
        'll-tools-category-lineup-manager',
        ['jquery'],
        true
    );

    wp_localize_script('ll-tools-category-lineup-manager', 'llToolsCategoryLineupManagerData', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'fetchAction' => 'll_tools_get_category_lineup_candidates',
        'updateAction' => 'll_tools_update_category_lineup_sequence',
        'nonce' => isset($context['nonce']) ? (string) $context['nonce'] : '',
        'pageSize' => ll_tools_category_lineup_page_size(),
        'requestTimeoutMs' => max(3000, min(30000, (int) apply_filters('ll_tools_category_lineup_request_timeout_ms', 15000))),
        'i18n' => ll_tools_get_category_lineup_manager_i18n(),
    ]);
}

function ll_tools_get_category_lineup_stored_config($term, ?bool &$complete = null): array {
    $complete = true;
    $empty = [
        'direction' => 'auto',
        'word_ids' => [],
    ];
    if (!($term instanceof WP_Term)) {
        $term_complete = true;
        $term = ll_tools_resolve_word_category_term($term, $term_complete);
        if (!$term_complete) {
            $complete = false;
            return $empty;
        }
    }
    if (!($term instanceof WP_Term) || $term->taxonomy !== 'word-category') {
        return $empty;
    }

    $word_order_complete = true;
    $word_ids = ll_tools_get_category_meta_with_source_fallback(
        $term,
        LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY,
        false,
        $word_order_complete
    );
    $direction_complete = true;
    $direction = ll_tools_get_category_meta_with_source_fallback(
        $term,
        LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY,
        false,
        $direction_complete
    );
    if (!$word_order_complete || !$direction_complete) {
        $complete = false;
        return $empty;
    }

    return ll_tools_normalize_category_lineup_config([
        'word_ids' => $word_ids,
        'direction' => $direction,
    ]);
}

function ll_tools_validate_category_lineup_candidate_ids($term, $value, int $limit = 0) {
    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return new WP_Error('lineup_category', __('Category not found.', 'll-tools-text-domain'));
    }

    $limit = $limit > 0 ? min(500, $limit) : ll_tools_category_lineup_replace_limit();
    $candidate_ids = ll_tools_normalize_category_lineup_word_ids($value);
    if (count($candidate_ids) > $limit) {
        return new WP_Error(
            'lineup_too_many_ids',
            sprintf(
                /* translators: %d is the maximum number of submitted word IDs. */
                __('Submit no more than %d Line-Up words at once.', 'll-tools-text-domain'),
                $limit
            )
        );
    }
    if (empty($candidate_ids)) {
        return [];
    }

    $matched_ids = get_posts([
        'post_type' => 'words',
        'post_status' => 'any',
        'posts_per_page' => count($candidate_ids),
        'post__in' => $candidate_ids,
        'fields' => 'ids',
        'orderby' => 'post__in',
        'no_found_rows' => true,
        'tax_query' => [
            [
                'taxonomy' => 'word-category',
                'field' => 'term_id',
                'terms' => [(int) $term->term_id],
                'include_children' => false,
            ],
        ],
    ]);
    $matched_lookup = array_fill_keys(array_map('intval', (array) $matched_ids), true);
    foreach ($candidate_ids as $candidate_id) {
        if (empty($matched_lookup[$candidate_id])) {
            return new WP_Error(
                'lineup_invalid_word',
                __('One or more submitted words no longer belong to this category.', 'll-tools-text-domain')
            );
        }
    }

    return $candidate_ids;
}

function ll_tools_category_lineup_request_integer($value, bool $allow_zero, bool &$valid): int {
    $valid = (is_int($value) && ($allow_zero ? $value >= 0 : $value > 0))
        || (
            is_string($value)
            && strlen($value) <= 20
            && preg_match($allow_zero ? '/^(?:0|[1-9]\d*)$/D' : '/^[1-9]\d*$/D', $value) === 1
            && (string) (int) $value === $value
        );
    return $valid ? (int) $value : 0;
}

function ll_tools_category_lineup_request_scalar($value, int $max_bytes, bool &$valid): string {
    $valid = is_string($value) || is_int($value);
    if (!$valid || strlen((string) $value) > max(1, $max_bytes)) {
        $valid = false;
        return '';
    }
    return (string) $value;
}

function ll_tools_get_category_lineup_candidate_page($term, array $args = []) {
    global $wpdb;

    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return new WP_Error('lineup_category', __('Category not found.', 'll-tools-text-domain'));
    }

    $view_valid = true;
    $view = sanitize_key(ll_tools_category_lineup_request_scalar(
        $args['view'] ?? 'candidates',
        16,
        $view_valid
    ));
    $page_valid = true;
    $page = ll_tools_category_lineup_request_integer($args['page'] ?? 1, false, $page_valid);
    $per_page_valid = true;
    $per_page = ll_tools_category_lineup_request_integer(
        $args['per_page'] ?? ll_tools_category_lineup_page_size(),
        false,
        $per_page_valid
    );
    $search_valid = true;
    $search = ll_tools_category_lineup_request_scalar($args['search'] ?? '', 1000, $search_valid);
    if (!$view_valid || !$page_valid || !$per_page_valid || !$search_valid) {
        return new WP_Error('lineup_request', __('Invalid request.', 'll-tools-text-domain'));
    }
    $view = $view === 'sequence' ? 'sequence' : 'candidates';
    $per_page = max(5, min(ll_tools_category_lineup_page_size(), $per_page));
    $search = sanitize_text_field($search);
    if (function_exists('mb_substr')) {
        $search = mb_substr($search, 0, 100);
    } else {
        $search = substr($search, 0, 100);
    }

    $stored_config_complete = true;
    $stored_config = ll_tools_get_category_lineup_stored_config($term, $stored_config_complete);
    if (!$stored_config_complete) {
        return new WP_Error(
            'lineup_source_incomplete',
            __('Unable to load the Line-Up sequence right now.', 'll-tools-text-domain'),
            ['status' => 503]
        );
    }
    $sequence_ids = array_values(array_map('intval', (array) ($stored_config['word_ids'] ?? [])));
    $sequence_lookup = array_fill_keys($sequence_ids, true);

    if ($view === 'sequence') {
        $total = count($sequence_ids);
        $total_pages = max(1, (int) ceil($total / $per_page));
        $page = min($page, $total_pages);
        $offset = ($page - 1) * $per_page;
        $page_ids = array_slice($sequence_ids, $offset, $per_page);
        $posts = [];
        if (!empty($page_ids)) {
            $wpdb->last_error = '';
            $posts = get_posts([
                'post_type' => 'words',
                'post_status' => 'any',
                'posts_per_page' => count($page_ids),
                'post__in' => $page_ids,
                'orderby' => 'post__in',
                'no_found_rows' => true,
                'tax_query' => [
                    [
                        'taxonomy' => 'word-category',
                        'field' => 'term_id',
                        'terms' => [(int) $term->term_id],
                        'include_children' => false,
                    ],
                ],
            ]);
            if (is_wp_error($posts) || $wpdb->last_error !== '') {
                return new WP_Error(
                    'lineup_source_incomplete',
                    __('Unable to load the Line-Up sequence right now.', 'll-tools-text-domain'),
                    ['status' => 503]
                );
            }
        }
        $posts_by_id = [];
        foreach ((array) $posts as $post) {
            if ($post instanceof WP_Post) {
                $posts_by_id[(int) $post->ID] = $post;
            }
        }

        $items = [];
        foreach ($page_ids as $index => $word_id) {
            $post = $posts_by_id[$word_id] ?? null;
            $items[] = [
                'id' => $word_id,
                'title' => $post instanceof WP_Post
                    ? (string) $post->post_title
                    : sprintf(__('Unavailable word #%d', 'll-tools-text-domain'), $word_id),
                'selected' => true,
                'missing' => !($post instanceof WP_Post),
                'position' => $offset + $index + 1,
            ];
        }

        return [
            'view' => $view,
            'items' => $items,
            'page' => $page,
            'per_page' => $per_page,
            'total' => $total,
            'total_pages' => $total_pages,
            'search' => '',
        ];
    }

    $query_args = [
        'post_type' => 'words',
        'post_status' => 'any',
        'posts_per_page' => $per_page,
        'paged' => $page,
        'orderby' => 'title',
        'order' => 'ASC',
        'no_found_rows' => false,
        'tax_query' => [
            [
                'taxonomy' => 'word-category',
                'field' => 'term_id',
                'terms' => [(int) $term->term_id],
                'include_children' => false,
            ],
        ],
    ];
    if ($search !== '') {
        $query_args['s'] = $search;
    }
    $wpdb->last_error = '';
    $query = new WP_Query($query_args);
    if ($wpdb->last_error !== '') {
        return new WP_Error(
            'lineup_source_incomplete',
            __('Unable to load the Line-Up sequence right now.', 'll-tools-text-domain'),
            ['status' => 503]
        );
    }
    $items = [];
    foreach ((array) $query->posts as $post) {
        if (!($post instanceof WP_Post)) {
            continue;
        }
        $word_id = (int) $post->ID;
        $items[] = [
            'id' => $word_id,
            'title' => (string) $post->post_title,
            'selected' => !empty($sequence_lookup[$word_id]),
            'missing' => false,
            'position' => 0,
        ];
    }

    return [
        'view' => $view,
        'items' => $items,
        'page' => $page,
        'per_page' => $per_page,
        'total' => (int) $query->found_posts,
        'total_pages' => max(1, (int) $query->max_num_pages),
        'search' => $search,
    ];
}

function ll_tools_apply_category_lineup_sequence_mutation($term, array $request) {
    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return new WP_Error('lineup_category', __('Category not found.', 'll-tools-text-domain'));
    }

    $mutation_valid = true;
    $mutation = sanitize_key(ll_tools_category_lineup_request_scalar(
        $request['mutation'] ?? '',
        16,
        $mutation_valid
    ));
    if (!$mutation_valid || !in_array($mutation, ['add', 'reset', 'move_up', 'move_down'], true)) {
        return new WP_Error('lineup_mutation', __('Invalid Line-Up update.', 'll-tools-text-domain'));
    }
    $word_id_valid = true;
    $word_id = ll_tools_category_lineup_request_integer($request['word_id'] ?? 0, false, $word_id_valid);
    if (!$word_id_valid || $word_id <= 0) {
        return new WP_Error('lineup_word', __('Select a valid word.', 'll-tools-text-domain'));
    }
    $expected_position = null;
    if (array_key_exists('expected_position', $request)) {
        $position_valid = true;
        $expected_position = ll_tools_category_lineup_request_integer($request['expected_position'], true, $position_valid);
        if (!$position_valid) {
            return new WP_Error('lineup_position', __('Invalid Line-Up update.', 'll-tools-text-domain'));
        }
    }

    return ll_tools_run_vocab_lesson_category_settings_external_mutation(
        (int) $term->term_id,
        static function () use ($term, $mutation, $word_id, $expected_position) {
            global $wpdb;

            $config_complete = true;
            $config = ll_tools_get_category_lineup_stored_config($term, $config_complete);
            if (!$config_complete) {
                return ll_tools_word_category_shared_settings_error(
                    'lineup_source',
                    __('Unable to read the Line-Up sequence right now.', 'll-tools-text-domain'),
                    503,
                    ['retryable' => true]
                );
            }
            $sequence_ids = array_values(array_map('intval', (array) ($config['word_ids'] ?? [])));
            $index = array_search($word_id, $sequence_ids, true);
            $position = $index === false ? 0 : $index + 1;
            if ($expected_position !== null && $position !== $expected_position) {
                return ll_tools_word_category_shared_settings_error(
                    'lineup_position',
                    __('Unable to update the Line-Up sequence right now.', 'll-tools-text-domain'),
                    409
                );
            }

            if ($mutation === 'reset') {
                if ($index !== false) {
                    array_splice($sequence_ids, (int) $index, 1);
                }
            } else {
                $wpdb->last_error = '';
                $validated_ids = ll_tools_validate_category_lineup_candidate_ids($term, [$word_id], 1);
                if ($wpdb->last_error !== '') {
                    return ll_tools_word_category_shared_settings_error(
                        'lineup_source',
                        __('Unable to validate the Line-Up sequence right now.', 'll-tools-text-domain'),
                        503,
                        ['retryable' => true]
                    );
                }
                if (is_wp_error($validated_ids)) {
                    return $validated_ids;
                }

                if ($mutation === 'add') {
                    if ($index === false) {
                        $sequence_ids[] = $word_id;
                    }
                } else {
                    if ($index === false) {
                        return new WP_Error(
                            'lineup_not_positioned',
                            __('That word no longer has a custom Line-Up position.', 'll-tools-text-domain')
                        );
                    }
                    $index = (int) $index;
                    $swap_index = $mutation === 'move_up' ? $index - 1 : $index + 1;
                    if ($swap_index >= 0 && $swap_index < count($sequence_ids)) {
                        $swap_word_id = $sequence_ids[$swap_index];
                        $sequence_ids[$swap_index] = $word_id;
                        $sequence_ids[$index] = $swap_word_id;
                    }
                }
            }

            $sequence_ids = array_values($sequence_ids);
            if (!ll_tools_write_verified_vocab_lesson_category_setting_meta(
                (int) $term->term_id,
                LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY,
                $sequence_ids,
                empty($sequence_ids)
            )) {
                return ll_tools_word_category_shared_settings_error(
                    'settings_write',
                    __('Unable to save category settings right now.', 'll-tools-text-domain'),
                    503,
                    ['retryable' => true]
                );
            }

            return [
                'word_id' => $word_id,
                'mutation' => $mutation,
                'sequence_count' => count($sequence_ids),
            ];
        }
    );
}

function ll_tools_authorize_category_lineup_manager_request(array $request) {
    $category_id_valid = true;
    $category_id = ll_tools_category_lineup_request_integer($request['category_id'] ?? 0, false, $category_id_valid);
    if (!$category_id_valid) {
        return new WP_Error('lineup_request', __('Invalid request.', 'll-tools-text-domain'));
    }
    $term = $category_id > 0 ? get_term($category_id, 'word-category') : null;
    if (!($term instanceof WP_Term) || is_wp_error($term)) {
        return new WP_Error('lineup_category', __('Category not found.', 'll-tools-text-domain'));
    }

    $lesson_id_valid = true;
    $lesson_id = ll_tools_category_lineup_request_integer($request['lesson_id'] ?? 0, true, $lesson_id_valid);
    $wordset_id_valid = true;
    $wordset_id = ll_tools_category_lineup_request_integer($request['wordset_id'] ?? 0, true, $wordset_id_valid);
    $nonce_valid = true;
    $nonce = ll_tools_category_lineup_request_scalar($request['nonce'] ?? '', 128, $nonce_valid);
    if (!$lesson_id_valid || !$wordset_id_valid || !$nonce_valid) {
        return new WP_Error('lineup_request', __('Invalid request.', 'll-tools-text-domain'));
    }
    if ($lesson_id > 0) {
        $lesson = get_post($lesson_id);
        if (!($lesson instanceof WP_Post) || $lesson->post_type !== 'll_vocab_lesson') {
            return new WP_Error('lineup_lesson', __('Lesson not found.', 'll-tools-text-domain'));
        }
        if (
            (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true) !== $category_id
            || (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true) !== $wordset_id
        ) {
            return new WP_Error('lineup_lesson_scope', __('This lesson no longer matches that category.', 'll-tools-text-domain'));
        }
        if ($nonce === '' || !wp_verify_nonce($nonce, 'll_vocab_lesson_category_settings_' . $lesson_id)) {
            return new WP_Error('lineup_nonce', __('Your session expired. Please try again.', 'll-tools-text-domain'));
        }
        if (
            !function_exists('ll_tools_user_can_manage_vocab_lesson_category_settings')
            || !ll_tools_user_can_manage_vocab_lesson_category_settings($category_id, $wordset_id)
        ) {
            return new WP_Error('lineup_permission', __('You do not have permission to update this category.', 'll-tools-text-domain'));
        }

        return $term;
    }

    if ($nonce === '' || !wp_verify_nonce($nonce, 'll_tools_category_lineup_manager')) {
        return new WP_Error('lineup_nonce', __('Your session expired. Please try again.', 'll-tools-text-domain'));
    }
    $can_view_tools = current_user_can('view_ll_tools') || current_user_can('manage_options');
    $can_edit_category = current_user_can('manage_options')
        || current_user_can('manage_categories')
        || current_user_can('edit_term', $category_id);
    if (!$can_view_tools || !$can_edit_category) {
        return new WP_Error('lineup_permission', __('You do not have permission to update this category.', 'll-tools-text-domain'));
    }

    return $term;
}

function ll_tools_touch_category_lineup_after_update(int $category_id): void {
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

function ll_tools_get_category_lineup_candidates_ajax_handler(): void {
    $request = wp_unslash($_POST);
    $term = ll_tools_authorize_category_lineup_manager_request($request);
    if (is_wp_error($term)) {
        wp_send_json_error(['message' => $term->get_error_message()], 403);
    }

    $result = ll_tools_get_category_lineup_candidate_page($term, [
        'view' => $request['view'] ?? 'candidates',
        'page' => $request['page'] ?? 1,
        'per_page' => $request['per_page'] ?? ll_tools_category_lineup_page_size(),
        'search' => $request['search'] ?? '',
    ]);
    if (is_wp_error($result)) {
        $error_data = $result->get_error_data();
        $status = is_array($error_data) ? (int) ($error_data['status'] ?? 400) : 400;
        wp_send_json_error(['message' => $result->get_error_message()], max(400, min(599, $status)));
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_ll_tools_get_category_lineup_candidates', 'll_tools_get_category_lineup_candidates_ajax_handler');

function ll_tools_update_category_lineup_sequence_ajax_handler(): void {
    $request = wp_unslash($_POST);
    $term = ll_tools_authorize_category_lineup_manager_request($request);
    if (is_wp_error($term)) {
        wp_send_json_error(['message' => $term->get_error_message()], 403);
    }

    $result = ll_tools_apply_category_lineup_sequence_mutation($term, $request);
    if (is_wp_error($result)) {
        $error_data = $result->get_error_data();
        $status = is_array($error_data) ? (int) ($error_data['status'] ?? 400) : 400;
        $response = [
            'message' => $result->get_error_message(),
            'error' => function_exists('ll_tools_get_vocab_lesson_category_settings_error_code')
                ? ll_tools_get_vocab_lesson_category_settings_error_code($result)
                : sanitize_key((string) $result->get_error_code()),
        ];
        if (is_array($error_data) && array_key_exists('retryable', $error_data)) {
            $response['retryable'] = !empty($error_data['retryable']);
        }
        wp_send_json_error($response, max(400, min(599, $status)));
    }
    ll_tools_touch_category_lineup_after_update((int) $term->term_id);

    wp_send_json_success(array_merge($result, [
        'message' => __('Sequence updated.', 'll-tools-text-domain'),
    ]));
}
add_action('wp_ajax_ll_tools_update_category_lineup_sequence', 'll_tools_update_category_lineup_sequence_ajax_handler');

function ll_tools_get_category_lineup_allowed_word_ids($term): array {
    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return [];
    }

    $word_ids = get_posts([
        'post_type'      => 'words',
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'title',
        'order'          => 'ASC',
        'no_found_rows'  => true,
        'tax_query'      => [
            [
                'taxonomy' => 'word-category',
                'field'    => 'term_id',
                'terms'    => [(int) $term->term_id],
                'include_children' => false,
            ],
        ],
    ]);

    if (is_wp_error($word_ids) || empty($word_ids)) {
        return [];
    }

    $word_ids = array_values(array_unique(array_map('intval', (array) $word_ids)));
    return array_values(array_filter($word_ids, static function (int $word_id): bool {
        return $word_id > 0;
    }));
}

function ll_tools_normalize_category_lineup_word_ids($value, array $allowed_word_ids = []): array {
    if (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '') {
            $value = [];
        } elseif ($trimmed[0] === '[' || $trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            $value = is_array($decoded) ? $decoded : preg_split('/\s*,\s*/', $trimmed);
        } else {
            $value = preg_split('/\s*,\s*/', $trimmed);
        }
    }

    if (!is_array($value)) {
        $value = [];
    }

    $allowed_lookup = [];
    $allowed_order = [];
    foreach ($allowed_word_ids as $allowed_word_id) {
        $allowed_word_id = (int) $allowed_word_id;
        if ($allowed_word_id <= 0 || isset($allowed_lookup[$allowed_word_id])) {
            continue;
        }
        $allowed_lookup[$allowed_word_id] = true;
        $allowed_order[] = $allowed_word_id;
    }

    $sequence = [];
    $seen = [];
    foreach ($value as $candidate) {
        $word_id = (int) $candidate;
        if ($word_id <= 0 || isset($seen[$word_id])) {
            continue;
        }
        if (!empty($allowed_lookup) && empty($allowed_lookup[$word_id])) {
            continue;
        }
        $seen[$word_id] = true;
        $sequence[] = $word_id;
    }

    foreach ($allowed_order as $word_id) {
        if (isset($seen[$word_id])) {
            continue;
        }
        $seen[$word_id] = true;
        $sequence[] = $word_id;
    }

    return array_values($sequence);
}

function ll_tools_normalize_category_lineup_config($value, array $allowed_word_ids = []): array {
    $direction = 'auto';
    $word_ids = [];

    if (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed !== '') {
            $decoded = null;
            if ($trimmed[0] === '[' || $trimmed[0] === '{') {
                $decoded = json_decode($trimmed, true);
            }
            if (is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = ['word_ids' => preg_split('/\s*,\s*/', $trimmed)];
            }
        }
    }

    if (is_array($value)) {
        if (array_key_exists('direction', $value)) {
            $direction = ll_tools_normalize_category_lineup_direction($value['direction']);
        } elseif (array_key_exists('lineup_direction', $value)) {
            $direction = ll_tools_normalize_category_lineup_direction($value['lineup_direction']);
        }

        $word_ids_source = [];
        if (array_key_exists('word_ids', $value)) {
            $word_ids_source = $value['word_ids'];
        } elseif (array_key_exists('sequence', $value)) {
            $word_ids_source = $value['sequence'];
        } elseif (array_keys($value) === range(0, count($value) - 1)) {
            $word_ids_source = $value;
        }

        $word_ids = ll_tools_normalize_category_lineup_word_ids($word_ids_source, $allowed_word_ids);
    }

    return [
        'direction' => $direction,
        'word_ids' => $word_ids,
    ];
}

function ll_tools_get_category_lineup_config($term): array {
    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return [
            'direction' => 'auto',
            'word_ids' => [],
        ];
    }

    $allowed_word_ids = ll_tools_get_category_lineup_allowed_word_ids($term);
    $raw_word_order = ll_tools_get_category_meta_with_source_fallback($term, LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY);
    $raw_direction = ll_tools_get_category_meta_with_source_fallback($term, LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY);
    $config = ll_tools_normalize_category_lineup_config([
        'word_ids' => $raw_word_order,
        'direction' => $raw_direction,
    ], $allowed_word_ids);

    $ordered_ids = array_values(array_map('intval', (array) ($config['word_ids'] ?? [])));
    $ordered_lookup = array_fill_keys($ordered_ids, true);
    foreach ($allowed_word_ids as $allowed_word_id) {
        $allowed_word_id = (int) $allowed_word_id;
        if ($allowed_word_id <= 0 || isset($ordered_lookup[$allowed_word_id])) {
            continue;
        }
        $ordered_lookup[$allowed_word_id] = true;
        $ordered_ids[] = $allowed_word_id;
    }
    $config['word_ids'] = $ordered_ids;

    return $config;
}

function ll_tools_get_category_lineup_word_items($term): array {
    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return [];
    }

    $page = ll_tools_get_category_lineup_candidate_page($term, [
        'view' => 'sequence',
        'page' => 1,
        'per_page' => ll_tools_category_lineup_page_size(),
    ]);
    return is_wp_error($page) ? [] : array_values((array) ($page['items'] ?? []));
}

function ll_tools_get_category_lesson_grid_text_visibility_override($term, ?bool &$complete = null): string {
    global $wpdb;

    $complete = true;
    if (!($term instanceof WP_Term)) {
        $wpdb->last_error = '';
        $term = get_term($term, 'word-category');
        if (is_wp_error($term) || $wpdb->last_error !== '') {
            $complete = false;
        }
    }
    if (!($term instanceof WP_Term)) {
        return 'inherit';
    }

    $wpdb->last_error = '';
    $value = sanitize_key((string) get_term_meta($term->term_id, 'll_lesson_grid_text_visibility_override', true));
    if ($wpdb->last_error !== '') {
        $complete = false;
        return 'inherit';
    }
    if (in_array($value, ['show', 'hide'], true)) {
        return $value;
    }

    return 'inherit';
}

function ll_tools_category_quiz_shows_text($term): bool {
    $config = ll_tools_get_category_quiz_config($term);
    $prompt_type = (string) ($config['prompt_type'] ?? 'audio');
    $option_type = (string) ($config['option_type'] ?? '');

    if (ll_tools_quiz_prompt_type_has_text($prompt_type)) {
        return true;
    }
    if (strpos($option_type, 'text') === 0) {
        return true;
    }

    return false;
}

function ll_tools_should_hide_lesson_grid_text($term, int $wordset_id = 0): bool {
    $override = ll_tools_get_category_lesson_grid_text_visibility_override($term);
    if ($override === 'show') {
        return false;
    }
    if ($override === 'hide') {
        return true;
    }

    if ($wordset_id <= 0 || !function_exists('ll_tools_wordset_hide_lesson_text_for_non_text_quiz')) {
        return false;
    }
    if (!ll_tools_wordset_hide_lesson_text_for_non_text_quiz($wordset_id)) {
        return false;
    }

    return !ll_tools_category_quiz_shows_text($term);
}

/**
 * Field to capture prompt + answer option preferences (add screen)
 */
function ll_add_quiz_prompt_option_fields($term) {
    $defaults = [
        'prompt_type' => 'audio',
        'option_type' => 'image',
    ];
    ?>
    <div class="form-field term-quiz-prompt-wrap">
        <label for="ll_quiz_prompt_type"><?php esc_html_e('Quiz Prompt Type', 'll-tools-text-domain'); ?></label>
        <select name="ll_quiz_prompt_type" id="ll_quiz_prompt_type">
            <option value="audio" <?php selected($defaults['prompt_type'], 'audio'); ?>><?php esc_html_e('Play audio (default)', 'll-tools-text-domain'); ?></option>
            <option value="audio_text_translation" <?php selected($defaults['prompt_type'], 'audio_text_translation'); ?>><?php esc_html_e('Play audio + show text (translation)', 'll-tools-text-domain'); ?></option>
            <option value="audio_text_title" <?php selected($defaults['prompt_type'], 'audio_text_title'); ?>><?php esc_html_e('Play audio + show text (title)', 'll-tools-text-domain'); ?></option>
            <option value="image" <?php selected($defaults['prompt_type'], 'image'); ?>><?php esc_html_e('Show image', 'll-tools-text-domain'); ?></option>
            <option value="image_audio" <?php selected($defaults['prompt_type'], 'image_audio'); ?>><?php esc_html_e('Show image + play audio', 'll-tools-text-domain'); ?></option>
            <option value="image_text_translation" <?php selected($defaults['prompt_type'], 'image_text_translation'); ?>><?php esc_html_e('Show image + text (translation)', 'll-tools-text-domain'); ?></option>
            <option value="image_text_title" <?php selected($defaults['prompt_type'], 'image_text_title'); ?>><?php esc_html_e('Show image + text (title)', 'll-tools-text-domain'); ?></option>
            <option value="text_translation" <?php selected($defaults['prompt_type'], 'text_translation'); ?>><?php esc_html_e('Show text (translation)', 'll-tools-text-domain'); ?></option>
            <option value="text_title" <?php selected($defaults['prompt_type'], 'text_title'); ?>><?php esc_html_e('Show text (title)', 'll-tools-text-domain'); ?></option>
        </select>
        <p class="description"><?php esc_html_e('Choose whether the quiz starts with audio, an image, text, or a mixed prompt for this category.', 'll-tools-text-domain'); ?></p>
    </div>
    <div class="form-field term-quiz-option-wrap">
        <label for="ll_quiz_option_type"><?php esc_html_e('Answer Options', 'll-tools-text-domain'); ?></label>
        <select name="ll_quiz_option_type" id="ll_quiz_option_type">
            <option value="image" <?php selected($defaults['option_type'], 'image'); ?>><?php esc_html_e('Images', 'll-tools-text-domain'); ?></option>
            <option value="image_text_translation"><?php esc_html_e('Images + text (translation)', 'll-tools-text-domain'); ?></option>
            <option value="text"><?php esc_html_e('Text (opposite prompt)', 'll-tools-text-domain'); ?></option>
            <option value="text_translation"><?php esc_html_e('Text (translation)', 'll-tools-text-domain'); ?></option>
            <option value="text_title"><?php esc_html_e('Text (title)', 'll-tools-text-domain'); ?></option>
            <option value="audio"><?php esc_html_e('Audio', 'll-tools-text-domain'); ?></option>
            <option value="text_audio"><?php esc_html_e('Text + audio pairs', 'll-tools-text-domain'); ?></option>
        </select>
        <p class="description"><?php esc_html_e('Use text options for text-only quizzes (no audio/images), or choose audio options to play recordings.', 'll-tools-text-domain'); ?></p>
    </div>
    <div class="form-field"><?php ll_tools_render_quiz_question_limit_fields(0); ?></div>
    <div class="form-field term-lesson-grid-text-visibility-wrap">
        <label for="ll_lesson_grid_text_visibility_override"><?php esc_html_e('Lesson/Grid Text Visibility', 'll-tools-text-domain'); ?></label>
        <select name="ll_lesson_grid_text_visibility_override" id="ll_lesson_grid_text_visibility_override">
            <option value="inherit"><?php esc_html_e('Use word set default', 'll-tools-text-domain'); ?></option>
            <option value="show"><?php esc_html_e('Always show text', 'll-tools-text-domain'); ?></option>
            <option value="hide"><?php esc_html_e('Always hide text', 'll-tools-text-domain'); ?></option>
        </select>
        <p class="description"><?php esc_html_e('Controls lesson pages and [word_grid] displays. "Hide" shows images/audio buttons only. "Use word set default" follows the word set setting for non-text quiz categories.', 'll-tools-text-domain'); ?></p>
    </div>
    <script>
      (function(){
        const prompt = document.getElementById('ll_quiz_prompt_type');
        const option = document.getElementById('ll_quiz_option_type');
        if (!prompt || !option) return;
        function promptHasAudio(value){
          return value === 'audio' || value === 'audio_text_translation' || value === 'audio_text_title' || value === 'image_audio';
        }
        function promptHasImage(value){
          return value === 'image' || value === 'image_audio' || value === 'image_text_translation' || value === 'image_text_title';
        }
        function getPromptTextType(value){
          if (value === 'text_translation' || value === 'audio_text_translation' || value === 'image_text_translation') return 'text_translation';
          if (value === 'text_title' || value === 'audio_text_title' || value === 'image_text_title') return 'text_title';
          return '';
        }
        function promptBlocksAudioOptions(value){
          return promptHasAudio(value) && !promptHasImage(value);
        }
        function getFallbackOption(value){
          const promptTextType = getPromptTextType(value);
          if (promptTextType === 'text_title') return 'text_translation';
          if (promptTextType === 'text_translation') return 'text_title';
          return 'text_translation';
        }
        function syncDisables(){
          Array.from(option.options).forEach(o => { o.disabled = false; });
          if (promptHasImage(prompt.value)) {
            ['image', 'image_text_translation'].forEach(function(value){
              const opt = option.querySelector('option[value="' + value + '"]');
              if (opt) { opt.disabled = true; }
            });
            if (option.value === 'image' || option.value === 'image_text_translation') { option.value = getFallbackOption(prompt.value); }
          }
          if (promptBlocksAudioOptions(prompt.value)) {
            const opt = option.querySelector('option[value="audio"]');
            if (opt) { opt.disabled = true; if (option.value === 'audio') { option.value = getFallbackOption(prompt.value); } }
          }
          const promptTextType = getPromptTextType(prompt.value);
          if (promptTextType) {
            const opposite = promptTextType === 'text_title' ? 'text_translation' : 'text_title';
            const sameTextOpt = option.querySelector('option[value="' + promptTextType + '"]');
            if (sameTextOpt) {
              sameTextOpt.disabled = true;
              if (option.value === promptTextType) { option.value = opposite; }
            }
          }
        }
        prompt.addEventListener('change', syncDisables);
        syncDisables();
      })();
    </script>
    <?php
}

/**
 * Field to capture prompt + answer option preferences (edit screen)
 */
function ll_edit_quiz_prompt_option_fields($term) {
    $configComplete = true;
    $config = ll_tools_get_category_quiz_config($term, $configComplete);
    $visibilityComplete = true;
    $lesson_grid_text_visibility_override = ll_tools_get_category_lesson_grid_text_visibility_override(
        $term,
        $visibilityComplete
    );
    if (!$configComplete || !$visibilityComplete) {
        ll_tools_mark_word_category_shared_settings_render_incomplete();
    }
    ?>
    <tr class="form-field term-quiz-prompt-wrap">
        <th scope="row" valign="top">
            <label for="ll_quiz_prompt_type"><?php esc_html_e('Quiz Prompt Type', 'll-tools-text-domain'); ?></label>
        </th>
        <td>
            <select name="ll_quiz_prompt_type" id="ll_quiz_prompt_type">
                <option value="audio" <?php selected($config['prompt_type'], 'audio'); ?>><?php esc_html_e('Play audio (default)', 'll-tools-text-domain'); ?></option>
                <option value="audio_text_translation" <?php selected($config['prompt_type'], 'audio_text_translation'); ?>><?php esc_html_e('Play audio + show text (translation)', 'll-tools-text-domain'); ?></option>
                <option value="audio_text_title" <?php selected($config['prompt_type'], 'audio_text_title'); ?>><?php esc_html_e('Play audio + show text (title)', 'll-tools-text-domain'); ?></option>
                <option value="image" <?php selected($config['prompt_type'], 'image'); ?>><?php esc_html_e('Show image', 'll-tools-text-domain'); ?></option>
                <option value="image_audio" <?php selected($config['prompt_type'], 'image_audio'); ?>><?php esc_html_e('Show image + play audio', 'll-tools-text-domain'); ?></option>
                <option value="image_text_translation" <?php selected($config['prompt_type'], 'image_text_translation'); ?>><?php esc_html_e('Show image + text (translation)', 'll-tools-text-domain'); ?></option>
                <option value="image_text_title" <?php selected($config['prompt_type'], 'image_text_title'); ?>><?php esc_html_e('Show image + text (title)', 'll-tools-text-domain'); ?></option>
                <option value="text_translation" <?php selected($config['prompt_type'], 'text_translation'); ?>><?php esc_html_e('Show text (translation)', 'll-tools-text-domain'); ?></option>
                <option value="text_title" <?php selected($config['prompt_type'], 'text_title'); ?>><?php esc_html_e('Show text (title)', 'll-tools-text-domain'); ?></option>
            </select>
            <p class="description"><?php esc_html_e('Whether to start rounds with audio, with the word image, with text, or with a mixed prompt.', 'll-tools-text-domain'); ?></p>
        </td>
    </tr>
    <tr class="form-field term-quiz-option-wrap">
        <th scope="row" valign="top">
            <label for="ll_quiz_option_type"><?php esc_html_e('Answer Options', 'll-tools-text-domain'); ?></label>
        </th>
        <td>
            <select name="ll_quiz_option_type" id="ll_quiz_option_type">
                <option value="image" <?php selected($config['option_type'], 'image'); ?>><?php esc_html_e('Images', 'll-tools-text-domain'); ?></option>
                <option value="image_text_translation" <?php selected($config['option_type'], 'image_text_translation'); ?>><?php esc_html_e('Images + text (translation)', 'll-tools-text-domain'); ?></option>
                <option value="text"><?php esc_html_e('Text (opposite prompt)', 'll-tools-text-domain'); ?></option>
                <option value="text_translation" <?php selected($config['option_type'], 'text_translation'); ?>><?php esc_html_e('Text (translation)', 'll-tools-text-domain'); ?></option>
                <option value="text_title" <?php selected($config['option_type'], 'text_title'); ?>><?php esc_html_e('Text (title)', 'll-tools-text-domain'); ?></option>
                <option value="audio" <?php selected($config['option_type'], 'audio'); ?>><?php esc_html_e('Audio', 'll-tools-text-domain'); ?></option>
                <option value="text_audio" <?php selected($config['option_type'], 'text_audio'); ?>><?php esc_html_e('Text + audio pairs', 'll-tools-text-domain'); ?></option>
            </select>
            <p class="description"><?php esc_html_e('Use text options for text-only quizzes (no audio/images), or choose audio options to play recordings.', 'll-tools-text-domain'); ?></p>
        </td>
    </tr>
    <tr class="form-field"><th scope="row"><?php esc_html_e('Practice length', 'll-tools-text-domain'); ?></th><td><?php ll_tools_render_quiz_question_limit_fields((int) ($config['question_limit'] ?? 0)); ?></td></tr>
    <tr class="form-field term-lesson-grid-text-visibility-wrap">
        <th scope="row" valign="top">
            <label for="ll_lesson_grid_text_visibility_override"><?php esc_html_e('Lesson/Grid Text Visibility', 'll-tools-text-domain'); ?></label>
        </th>
        <td>
            <select name="ll_lesson_grid_text_visibility_override" id="ll_lesson_grid_text_visibility_override">
                <option value="inherit" <?php selected($lesson_grid_text_visibility_override, 'inherit'); ?>><?php esc_html_e('Use word set default', 'll-tools-text-domain'); ?></option>
                <option value="show" <?php selected($lesson_grid_text_visibility_override, 'show'); ?>><?php esc_html_e('Always show text', 'll-tools-text-domain'); ?></option>
                <option value="hide" <?php selected($lesson_grid_text_visibility_override, 'hide'); ?>><?php esc_html_e('Always hide text', 'll-tools-text-domain'); ?></option>
            </select>
            <p class="description"><?php esc_html_e('Controls lesson pages and [word_grid] displays. "Hide" shows images/audio buttons only. "Use word set default" follows the word set setting for non-text quiz categories.', 'll-tools-text-domain'); ?></p>
        </td>
    </tr>
    <script>
      (function(){
        const prompt = document.getElementById('ll_quiz_prompt_type');
        const option = document.getElementById('ll_quiz_option_type');
        if (!prompt || !option) return;
        function promptHasAudio(value){
          return value === 'audio' || value === 'audio_text_translation' || value === 'audio_text_title' || value === 'image_audio';
        }
        function promptHasImage(value){
          return value === 'image' || value === 'image_audio' || value === 'image_text_translation' || value === 'image_text_title';
        }
        function getPromptTextType(value){
          if (value === 'text_translation' || value === 'audio_text_translation' || value === 'image_text_translation') return 'text_translation';
          if (value === 'text_title' || value === 'audio_text_title' || value === 'image_text_title') return 'text_title';
          return '';
        }
        function promptBlocksAudioOptions(value){
          return promptHasAudio(value) && !promptHasImage(value);
        }
        function getFallbackOption(value){
          const promptTextType = getPromptTextType(value);
          if (promptTextType === 'text_title') return 'text_translation';
          if (promptTextType === 'text_translation') return 'text_title';
          return 'text_translation';
        }
        function syncDisables(){
          Array.from(option.options).forEach(o => { o.disabled = false; });
          if (promptHasImage(prompt.value)) {
            ['image', 'image_text_translation'].forEach(function(value){
              const opt = option.querySelector('option[value="' + value + '"]');
              if (opt) { opt.disabled = true; }
            });
            if (option.value === 'image' || option.value === 'image_text_translation') { option.value = getFallbackOption(prompt.value); }
          }
          if (promptBlocksAudioOptions(prompt.value)) {
            const opt = option.querySelector('option[value="audio"]');
            if (opt) { opt.disabled = true; if (option.value === 'audio') { option.value = getFallbackOption(prompt.value); } }
          }
          const promptTextType = getPromptTextType(prompt.value);
          if (promptTextType) {
            const opposite = promptTextType === 'text_title' ? 'text_translation' : 'text_title';
            const sameTextOpt = option.querySelector('option[value="' + promptTextType + '"]');
            if (sameTextOpt) {
              sameTextOpt.disabled = true;
              if (option.value === promptTextType) { option.value = opposite; }
            }
          }
        }
        prompt.addEventListener('change', syncDisables);
        syncDisables();
      })();
    </script>
    <?php
}

function ll_tools_add_category_game_availability_field(): void {
    $game_definitions = ll_tools_get_category_game_definitions();
    ?>
    <input type="hidden" name="ll_category_enabled_games_submitted" value="1">
    <input type="hidden" name="ll_category_default_games_if_empty" value="1">
    <div class="form-field term-category-enabled-games-wrap">
        <label><?php esc_html_e('Enabled Games', 'll-tools-text-domain'); ?></label>
        <div style="max-height:180px; overflow:auto; border:1px solid #ccd0d4; padding:6px;">
            <?php foreach ($game_definitions as $game_slug => $game_definition) : ?>
                <label style="display:block; margin:2px 0;">
                    <input type="checkbox" name="ll_category_enabled_games[]" value="<?php echo esc_attr($game_slug); ?>">
                    <?php echo esc_html((string) ($game_definition['label'] ?? $game_slug)); ?>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="description"><?php esc_html_e('Leave all unchecked to use the word set defaults. Select specific games to override them. You can disable all games when editing this category.', 'll-tools-text-domain'); ?></p>
    </div>
    <?php
}

function ll_tools_edit_category_game_availability_field($term): void {
    $gamesComplete = true;
    $enabled_games = array_fill_keys(ll_tools_get_category_enabled_games($term, $gamesComplete), true);
    if (!$gamesComplete) {
        ll_tools_mark_word_category_shared_settings_render_incomplete();
    }
    $game_definitions = ll_tools_get_category_game_definitions();
    ?>
    <input type="hidden" name="ll_category_enabled_games_submitted" value="1">
    <tr class="form-field term-category-enabled-games-wrap">
        <th scope="row" valign="top">
            <label><?php esc_html_e('Enabled Games', 'll-tools-text-domain'); ?></label>
        </th>
        <td>
            <div style="max-height:180px; overflow:auto; border:1px solid #ccd0d4; padding:6px;">
                <?php foreach ($game_definitions as $game_slug => $game_definition) : ?>
                    <label style="display:block; margin:2px 0;">
                        <input type="checkbox" name="ll_category_enabled_games[]" value="<?php echo esc_attr($game_slug); ?>" <?php checked(!empty($enabled_games[$game_slug])); ?>>
                        <?php echo esc_html((string) ($game_definition['label'] ?? $game_slug)); ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="description"><?php esc_html_e('Select which games may use words from this category. Leave all unchecked to keep this category out of every game.', 'll-tools-text-domain'); ?></p>
        </td>
    </tr>
    <?php
}

function ll_tools_add_category_lineup_field(): void {
    ?>
    <div class="form-field term-category-lineup-wrap" data-ll-category-lineup-ordering>
        <label><?php esc_html_e('Line-Up Sequence', 'll-tools-text-domain'); ?></label>
        <p class="description"><?php esc_html_e('Save the category first, then add words. Line-Up can only be configured after the category has words.', 'll-tools-text-domain'); ?></p>
    </div>
    <?php
}

function ll_tools_edit_category_lineup_field($term): void {
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return;
    }

    $configComplete = true;
    $config = ll_tools_get_category_lineup_stored_config($term, $configComplete);
    if (!$configComplete) {
        ll_tools_mark_word_category_shared_settings_render_incomplete();
    }
    $manager_nonce = wp_create_nonce('ll_tools_category_lineup_manager');
    ?>
    <tr
        class="form-field term-category-lineup-wrap"
        data-ll-category-lineup-ordering
        data-ll-category-lineup-term-id="<?php echo esc_attr((string) $term->term_id); ?>"
        data-ll-category-lineup-nonce="<?php echo esc_attr($manager_nonce); ?>"
    >
        <th scope="row" valign="top">
            <label for="ll-category-lineup-direction"><?php esc_html_e('Line-Up Sequence', 'll-tools-text-domain'); ?></label>
        </th>
        <td>
            <input type="hidden" name="ll_category_lineup_config_submitted" value="1">
            <div class="ll-category-lineup-controls">
                <label for="ll-category-lineup-direction"><?php esc_html_e('Direction', 'll-tools-text-domain'); ?></label>
                <select id="ll-category-lineup-direction" name="ll_category_lineup_direction" data-ll-category-lineup-direction>
                    <option value="auto" <?php selected($config['direction'], 'auto'); ?>><?php esc_html_e('Auto', 'll-tools-text-domain'); ?></option>
                    <option value="ltr" <?php selected($config['direction'], 'ltr'); ?>><?php esc_html_e('Left to right', 'll-tools-text-domain'); ?></option>
                    <option value="rtl" <?php selected($config['direction'], 'rtl'); ?>><?php esc_html_e('Right to left', 'll-tools-text-domain'); ?></option>
                </select>
                <p class="description"><?php esc_html_e('Choose the visual reading direction used by the game. Stored sequence order always remains logical and is never reversed.', 'll-tools-text-domain'); ?></p>
            </div>
            <div class="ll-category-lineup-manager-shell" data-ll-category-lineup-manager>
                <p class="description" role="status" aria-live="polite"><?php esc_html_e('Loading Line-Up words...', 'll-tools-text-domain'); ?></p>
            </div>
        </td>
    </tr>
    <?php
}

/**
 * Legacy direct-call compatibility for the individual save helpers below.
 * Production taxonomy requests use ll_tools_save_word_category_shared_settings().
 *
 * @param mixed $term_id
 * @param mixed $value
 */
function ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
    $term_id,
    string $meta_key,
    $value,
    bool $delete = false
): bool {
    return ll_tools_write_verified_vocab_lesson_category_setting_meta(
        (int) $term_id,
        $meta_key,
        $value,
        $delete
    );
}

function ll_tools_save_category_lineup_field($term_id): void {
    if (!isset($_POST['ll_category_lineup_config_submitted'])) {
        return;
    }

    $term_id = (int) $term_id;
    if ($term_id <= 0) {
        return;
    }

    $add_nonce = isset($_POST['_wpnonce_add-tag'])
        ? sanitize_text_field(wp_unslash((string) $_POST['_wpnonce_add-tag']))
        : '';
    $edit_nonce = isset($_POST['_wpnonce'])
        ? sanitize_text_field(wp_unslash((string) $_POST['_wpnonce']))
        : '';
    $nonce_valid = ($add_nonce !== '' && wp_verify_nonce($add_nonce, 'add-tag'))
        || ($edit_nonce !== '' && wp_verify_nonce($edit_nonce, 'update-tag_' . $term_id));
    if (!$nonce_valid) {
        return;
    }

    $raw_direction = isset($_POST['ll_category_lineup_direction'])
        ? wp_unslash((string) $_POST['ll_category_lineup_direction'])
        : 'auto';
    ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
        $term_id,
        LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY,
        ll_tools_normalize_category_lineup_direction($raw_direction)
    );

    $replace_sequence = isset($_POST['ll_category_lineup_replace'])
        && (string) wp_unslash($_POST['ll_category_lineup_replace']) === '1';
    if (!$replace_sequence) {
        return;
    }

    $raw_sequence = isset($_POST['ll_category_lineup_word_ids'])
        ? wp_unslash((string) $_POST['ll_category_lineup_word_ids'])
        : '';
    $validated_word_ids = ll_tools_validate_category_lineup_candidate_ids(
        $term_id,
        $raw_sequence,
        ll_tools_category_lineup_replace_limit()
    );
    if (is_wp_error($validated_word_ids)) {
        return;
    }
    if (empty($validated_word_ids)) {
        ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
            $term_id,
            LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY,
            [],
            true
        );
        return;
    }

    ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
        $term_id,
        LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY,
        $validated_word_ids
    );
}

/**
 * Save prompt + answer option preferences.
 */
function ll_save_quiz_prompt_option_fields($term_id, $taxonomy) {
    $question_limit = ll_tools_quiz_question_limit_from_request($_POST, 'll_');
    if ($question_limit !== null && !is_wp_error($question_limit)) {
        ll_tools_write_vocab_lesson_category_settings_taxonomy_meta($term_id, 'll_quiz_question_limit', (string) $question_limit);
    }
    $use_titles = get_term_meta($term_id, 'use_word_titles_for_audio', true) === '1';
    $prompt_for_option = ll_tools_normalize_quiz_prompt_type(
        get_term_meta($term_id, 'll_quiz_prompt_type', true),
        $use_titles
    );
    if (isset($_POST['ll_quiz_prompt_type'])) {
        $prompt = ll_tools_normalize_quiz_prompt_type(sanitize_text_field($_POST['ll_quiz_prompt_type']), $use_titles);
        ll_tools_write_vocab_lesson_category_settings_taxonomy_meta($term_id, 'll_quiz_prompt_type', $prompt);
        $prompt_for_option = $prompt;
    }
    if (isset($_POST['ll_quiz_option_type'])) {
        $option = ll_tools_normalize_quiz_option_type(
            sanitize_text_field($_POST['ll_quiz_option_type']),
            $use_titles,
            $prompt_for_option
        );
        ll_tools_write_vocab_lesson_category_settings_taxonomy_meta($term_id, 'll_quiz_option_type', $option);
        $keep_word_titles = ll_tools_should_keep_word_titles_for_audio_meta(
            $prompt_for_option,
            $option,
            $use_titles
        );
        ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
            $term_id,
            'use_word_titles_for_audio',
            '1',
            !$keep_word_titles
        );
    }
    if (isset($_POST['ll_lesson_grid_text_visibility_override'])) {
        $visibility_override = sanitize_key((string) $_POST['ll_lesson_grid_text_visibility_override']);
        if (!in_array($visibility_override, ['show', 'hide'], true)) {
            ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
                $term_id,
                'll_lesson_grid_text_visibility_override',
                '',
                true
            );
        } else {
            ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
                $term_id,
                'll_lesson_grid_text_visibility_override',
                $visibility_override
            );
        }
    }
}

function ll_tools_save_category_game_availability_field($term_id): void {
    if (!isset($_POST['ll_category_enabled_games_submitted'])) {
        return;
    }

    $term_id = (int) $term_id;
    if ($term_id <= 0) {
        return;
    }

    $add_nonce = isset($_POST['_wpnonce_add-tag'])
        ? sanitize_text_field(wp_unslash((string) $_POST['_wpnonce_add-tag']))
        : '';
    $edit_nonce = isset($_POST['_wpnonce'])
        ? sanitize_text_field(wp_unslash((string) $_POST['_wpnonce']))
        : '';
    $nonce_valid = ($add_nonce !== '' && wp_verify_nonce($add_nonce, 'add-tag'))
        || ($edit_nonce !== '' && wp_verify_nonce($edit_nonce, 'update-tag_' . $term_id));
    if (!$nonce_valid) {
        return;
    }

    $enabled_games = isset($_POST['ll_category_enabled_games'])
        ? ll_tools_normalize_category_enabled_games(wp_unslash($_POST['ll_category_enabled_games']))
        : [];

    ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
        $term_id,
        LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY,
        $enabled_games
    );
}

/**
 * Category meta UI: Desired Recording Types (add screen)
 */
function ll_add_desired_recording_types_field($term) {
    global $wpdb;

    $wpdb->last_error = '';
    $types = get_terms([
        'taxonomy'   => 'recording_type',
        'hide_empty' => false,
    ]);
    if (is_wp_error($types) || $wpdb->last_error !== '') {
        ll_tools_mark_word_category_shared_settings_render_incomplete();
        $types = [];
    }
    $default_checked = ll_tools_get_main_recording_types();
    ?>
    <input type="hidden" name="ll_desired_recording_types_submitted" value="1">
    <div class="form-field term-desired-recording-types-wrap">
        <label><?php esc_html_e('Desired Recording Types', 'll-tools-text-domain'); ?></label>
        <div style="max-height:140px; overflow:auto; border:1px solid #ccd0d4; padding:6px;">
            <?php foreach ($types as $type): $checked = in_array($type->slug, $default_checked, true) ? 'checked' : ''; ?>
                <label style="display:block; margin:2px 0;">
                    <input type="checkbox" name="ll_desired_recording_types[]" value="<?php echo esc_attr($type->slug); ?>" <?php echo $checked; ?>>
                    <?php echo esc_html($type->name . ' (' . $type->slug . ')'); ?>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="description"><?php esc_html_e('Select the recording types that make sense for words in this category. Leave all unchecked to disable recording for this category.', 'll-tools-text-domain'); ?></p>
    </div>
    <?php
}

/**
 * Category meta UI: Desired Recording Types (edit screen)
 */
function ll_edit_desired_recording_types_field($term) {
    global $wpdb;

    $selectedComplete = true;
    $selected = ll_tools_get_desired_recording_types_for_category($term->term_id, $selectedComplete);
    $disabledComplete = true;
    $disabled = ll_tools_is_category_recording_disabled($term->term_id, $disabledComplete);
    if (!$selectedComplete || !$disabledComplete) {
        ll_tools_mark_word_category_shared_settings_render_incomplete();
    }
    if ($disabled) {
        $selected = [];
    }
    $wpdb->last_error = '';
    $types = get_terms([
        'taxonomy'   => 'recording_type',
        'hide_empty' => false,
    ]);
    if (is_wp_error($types) || $wpdb->last_error !== '') {
        ll_tools_mark_word_category_shared_settings_render_incomplete();
        $types = [];
    }
    ?>
    <input type="hidden" name="ll_desired_recording_types_submitted" value="1">
    <tr class="form-field term-desired-recording-types-wrap">
        <th scope="row" valign="top">
            <label><?php esc_html_e('Desired Recording Types', 'll-tools-text-domain'); ?></label>
        </th>
        <td>
            <div style="max-height:180px; overflow:auto; border:1px solid #ccd0d4; padding:6px;">
                <?php foreach ($types as $type): $checked = in_array($type->slug, $selected, true) ? 'checked' : ''; ?>
                    <label style="display:block; margin:2px 0;">
                        <input type="checkbox" name="ll_desired_recording_types[]" value="<?php echo esc_attr($type->slug); ?>" <?php echo $checked; ?>>
                        <?php echo esc_html($type->name . ' (' . $type->slug . ')'); ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="description">
                <?php
                echo esc_html__('If none selected, recording is disabled for this category.', 'll-tools-text-domain');
                if ($disabled) {
                    echo ' ' . esc_html__('Currently disabled (no recording types selected).', 'll-tools-text-domain');
                }
                ?>
            </p>
        </td>
    </tr>
    <?php
}

/**
 * Save category meta: Desired Recording Types
 */
function ll_save_desired_recording_types_field($term_id, $maybe_tt_id = null) {
    // Hooked to created_word-category / edited_word-category which pass ($term_id, $tt_id)
    // Do not rely on taxonomy parameter here.
    $submitted = isset($_POST['ll_desired_recording_types_submitted']);
    if (!$submitted) { return; }

    $incoming = isset($_POST['ll_desired_recording_types']) ? (array) $_POST['ll_desired_recording_types'] : [];
    $sanitized = array_values(array_unique(array_filter(array_map('sanitize_text_field', $incoming))));

    if (empty($sanitized)) {
        // Explicitly disable recording when nothing is selected
        ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
            $term_id,
            'll_desired_recording_types',
            [LL_TOOLS_DESIRED_RECORDING_TYPES_DISABLED]
        );
    } else {
        ll_tools_write_vocab_lesson_category_settings_taxonomy_meta(
            $term_id,
            'll_desired_recording_types',
            $sanitized
        );
    }
}

/**
 * Helper: main/core recording types
 */
function ll_tools_get_main_recording_types(): array {
    return ['isolation', 'question', 'introduction'];
}

/**
 * Helper: desired recording types when a word has no categories assigned.
 */
function ll_tools_get_uncategorized_desired_recording_types(): array {
    $selected = get_option('ll_uncategorized_desired_recording_types', []);
    if (!is_array($selected)) {
        $selected = [];
    }
    $sanitized = array_values(array_unique(array_map('sanitize_text_field', $selected)));
    if (!empty($sanitized)) {
        return $sanitized;
    }
    // Default to the simplest prompt for uncategorized/text-only cases
    return ['isolation'];
}

/**
 * Helper: get desired recording types for a category term (slugs)
 */
function ll_tools_get_desired_recording_types_for_category($term_id, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    // Normalize stored meta; an unset or empty meta entry can come back as [''], so treat that as empty.
    $wpdb->last_error = '';
    $selected_raw = get_term_meta((int) $term_id, 'll_desired_recording_types', true);
    if ($wpdb->last_error !== '') {
        $complete = false;
    }
    $selected = array_filter(array_map('sanitize_text_field', (array) $selected_raw));

    if (in_array(LL_TOOLS_DESIRED_RECORDING_TYPES_DISABLED, $selected, true)) {
        return [];
    }

    if (!empty($selected)) { return array_values(array_unique($selected)); }

    $wpdb->last_error = '';
    $term = get_term((int) $term_id, 'word-category');
    if (is_wp_error($term) || $wpdb->last_error !== '') {
        $complete = false;
    }
    if ($term && !is_wp_error($term) && $term->slug === 'uncategorized') {
        return ll_tools_get_uncategorized_desired_recording_types();
    }
    // If category is flagged as text-only, default to isolation-only for prompts
    $wpdb->last_error = '';
    $is_text_only = get_term_meta((int) $term_id, 'use_word_titles_for_audio', true) === '1';
    if ($wpdb->last_error !== '') {
        $complete = false;
    }
    if ($is_text_only) { return ['isolation']; }
    return ll_tools_get_main_recording_types();
}

/**
 * Helper: determine if recording is explicitly disabled for a category.
 */
function ll_tools_is_category_recording_disabled($term_id, ?bool &$complete = null): bool {
    global $wpdb;

    $complete = true;
    $wpdb->last_error = '';
    $selected_raw = get_term_meta((int) $term_id, 'll_desired_recording_types', true);
    if ($wpdb->last_error !== '') {
        $complete = false;
    }
    $selected = array_filter(array_map('sanitize_text_field', (array) $selected_raw));
    return in_array(LL_TOOLS_DESIRED_RECORDING_TYPES_DISABLED, $selected, true);
}

/**
 * Helper: get desired recording types for a word (union across its categories)
 */
function ll_tools_get_desired_recording_types_for_word($word_id, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $wpdb->last_error = '';
    $cats = wp_get_post_terms((int) $word_id, 'word-category', ['fields' => 'ids']);
    if (is_wp_error($cats) || $wpdb->last_error !== '') {
        $complete = false;
        return ll_tools_get_uncategorized_desired_recording_types();
    }
    if (empty($cats)) { return ll_tools_get_uncategorized_desired_recording_types(); }
    $acc = [];
    $has_enabled_category = false;
    $has_disabled_category = false;
    foreach ($cats as $tid) {
        $disabled_complete = true;
        if (ll_tools_is_category_recording_disabled($tid, $disabled_complete)) {
            $has_disabled_category = true;
            $complete = $complete && $disabled_complete;
            continue;
        }
        $complete = $complete && $disabled_complete;
        $has_enabled_category = true;
        $category_complete = true;
        $acc = array_merge($acc, ll_tools_get_desired_recording_types_for_category($tid, $category_complete));
        $complete = $complete && $category_complete;
    }
    if (!empty($acc)) { return array_values(array_unique($acc)); }
    if ($has_disabled_category && !$has_enabled_category) { return []; }
    if ($has_enabled_category) { return ll_tools_get_uncategorized_desired_recording_types(); }
    return ll_tools_get_uncategorized_desired_recording_types();
}

function &ll_tools_preferred_speaker_cache_store(): array {
    $cache =& ll_tools_site_request_cache(__FUNCTION__);
    return $cache;
}

function ll_tools_prime_preferred_speaker_cache_for_words(array $word_ids, ?bool &$complete = null): void {
    global $wpdb;

    $complete = true;
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function ($word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return;
    }

    $cache =& ll_tools_preferred_speaker_cache_store();
    $words_to_prime = [];
    foreach ($word_ids as $word_id) {
        if (!array_key_exists($word_id, $cache)) {
            $words_to_prime[] = $word_id;
        }
    }

    if (empty($words_to_prime)) {
        return;
    }

    $word_lookup = array_fill_keys($words_to_prime, true);
    $main = ll_tools_get_main_recording_types();
    $wpdb->last_error = '';
    $audio_posts = get_posts([
        'post_type'      => 'word_audio',
        'post_status'    => ['publish','pending','draft'],
        'post_parent__in'=> $words_to_prime,
        'posts_per_page' => -1,
        'suppress_filters' => true,
        'no_found_rows'  => true,
        'cache_results'  => false,
    ]);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return;
    }
    if (empty($audio_posts)) {
        foreach ($words_to_prime as $word_id) {
            $cache[$word_id] = 0;
        }
        return;
    }

    $audio_post_ids = [];
    foreach ((array) $audio_posts as $audio_post) {
        if ($audio_post instanceof WP_Post) {
            $audio_post_ids[] = (int) $audio_post->ID;
        }
    }
    $audio_post_ids = array_values(array_unique(array_filter($audio_post_ids)));
    if (empty($audio_post_ids)) {
        foreach ($words_to_prime as $word_id) {
            $cache[$word_id] = 0;
        }
        return;
    }

    if (function_exists('update_meta_cache')) {
        $wpdb->last_error = '';
        update_meta_cache('post', $audio_post_ids);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return;
        }
    }

    $wpdb->last_error = '';
    $term_rows = wp_get_object_terms($audio_post_ids, 'recording_type', ['fields' => 'all_with_object_id']);
    if (is_wp_error($term_rows) || $wpdb->last_error !== '') {
        $complete = false;
        return;
    }

    $recording_types_by_audio = [];
    foreach ((array) $term_rows as $term_row) {
        $audio_id = (int) ($term_row->object_id ?? 0);
        $type_slug = sanitize_key((string) ($term_row->slug ?? ''));
        if ($audio_id <= 0 || $type_slug === '') {
            continue;
        }
        if (!isset($recording_types_by_audio[$audio_id])) {
            $recording_types_by_audio[$audio_id] = [];
        }
        $recording_types_by_audio[$audio_id][$type_slug] = true;
    }

    $speaker_types_by_word = [];
    foreach ((array) $audio_posts as $audio_post) {
        if (!($audio_post instanceof WP_Post)) {
            continue;
        }

        $word_id = (int) $audio_post->post_parent;
        $audio_id = (int) $audio_post->ID;
        if ($word_id <= 0 || $audio_id <= 0 || empty($word_lookup[$word_id]) || empty($recording_types_by_audio[$audio_id])) {
            continue;
        }

        $speaker = (int) get_post_meta($audio_id, 'speaker_user_id', true);
        if (!$speaker) {
            $speaker = (int) $audio_post->post_author;
        }
        if (!$speaker) {
            continue;
        }

        if (!isset($speaker_types_by_word[$word_id])) {
            $speaker_types_by_word[$word_id] = [];
        }
        if (!isset($speaker_types_by_word[$word_id][$speaker])) {
            $speaker_types_by_word[$word_id][$speaker] = [];
        }
        foreach (array_keys($recording_types_by_audio[$audio_id]) as $type_slug) {
            $speaker_types_by_word[$word_id][$speaker][$type_slug] = true;
        }
    }

    foreach ($words_to_prime as $word_id) {
        $cache[$word_id] = 0;
        foreach (($speaker_types_by_word[$word_id] ?? []) as $uid => $type_map) {
            if (!array_diff($main, array_keys($type_map))) {
                $cache[$word_id] = (int) $uid;
                break;
            }
        }
    }
}

/**
 * Helper: find a preferred speaker for a word — a user who recorded all 3 main types
 * Returns user_id or 0 if none.
 */
function ll_tools_get_preferred_speaker_for_word($word_id): int {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return 0;
    }

    $cache =& ll_tools_preferred_speaker_cache_store();
    if (!array_key_exists($word_id, $cache)) {
        ll_tools_prime_preferred_speaker_cache_for_words([$word_id]);
    }

    return (int) ($cache[$word_id] ?? 0);
}

/**
 * Build speaker => recording_type lookup for a list of audio posts or IDs.
 *
 * @param array $audio_posts
 * @param array<int,array<string>> $recording_types_by_audio
 * @return array<int,array<string,bool>>
 */
function ll_tools_get_speaker_recording_type_map_from_audio_posts(array $audio_posts, array $recording_types_by_audio = []): array {
    $by_speaker = [];
    $audio_post_ids = [];
    $speaker_by_audio_id = [];

    foreach ($audio_posts as $audio_post_or_id) {
        $audio_post = $audio_post_or_id instanceof WP_Post ? $audio_post_or_id : get_post((int) $audio_post_or_id);
        if (!($audio_post instanceof WP_Post) || $audio_post->post_type !== 'word_audio') {
            continue;
        }

        $speaker = (int) get_post_meta($audio_post->ID, 'speaker_user_id', true);
        if (!$speaker) {
            $speaker = (int) $audio_post->post_author;
        }
        if (!$speaker) {
            continue;
        }

        $audio_id = (int) $audio_post->ID;
        if ($audio_id <= 0) {
            continue;
        }

        $audio_post_ids[] = $audio_id;
        $speaker_by_audio_id[$audio_id] = (int) $speaker;
    }

    if (empty($audio_post_ids)) {
        return $by_speaker;
    }

    if (function_exists('update_meta_cache')) {
        update_meta_cache('post', $audio_post_ids);
    }

    if (!empty($recording_types_by_audio)) {
        foreach ($audio_post_ids as $audio_id) {
            if (empty($speaker_by_audio_id[$audio_id])) {
                continue;
            }

            $recording_types = isset($recording_types_by_audio[$audio_id]) && is_array($recording_types_by_audio[$audio_id])
                ? $recording_types_by_audio[$audio_id]
                : [];
            foreach ($recording_types as $type_slug) {
                $type_slug = sanitize_key((string) $type_slug);
                if ($type_slug === '') {
                    continue;
                }

                $speaker = (int) $speaker_by_audio_id[$audio_id];
                $by_speaker[$speaker][$type_slug] = true;
            }
        }

        return $by_speaker;
    }

    $term_rows = wp_get_object_terms($audio_post_ids, 'recording_type', ['fields' => 'all_with_object_id']);
    if (is_wp_error($term_rows) || empty($term_rows)) {
        return $by_speaker;
    }

    foreach ((array) $term_rows as $term_row) {
        $audio_id = (int) ($term_row->object_id ?? 0);
        if ($audio_id <= 0 || empty($speaker_by_audio_id[$audio_id])) {
            continue;
        }

        $type_slug = sanitize_key((string) ($term_row->slug ?? ''));
        if ($type_slug === '') {
            continue;
        }

        $speaker = (int) $speaker_by_audio_id[$audio_id];
        $by_speaker[$speaker][$type_slug] = true;
    }

    return $by_speaker;
}

/**
 * Find a preferred speaker from already-loaded word_audio posts for a word.
 *
 * @param array $audio_posts
 * @param array<int,array<string>> $recording_types_by_audio
 * @return int
 */
function ll_tools_get_preferred_speaker_from_audio_posts(array $audio_posts, array $recording_types_by_audio = []): int {
    if (empty($audio_posts)) {
        return 0;
    }

    $main = ll_tools_get_main_recording_types();
    $by_speaker = ll_tools_get_speaker_recording_type_map_from_audio_posts($audio_posts, $recording_types_by_audio);
    foreach ($by_speaker as $uid => $typeMap) {
        $has_all = !array_diff($main, array_keys((array) $typeMap));
        if ($has_all) {
            return (int) $uid;
        }
    }

    return 0;
}
/**
 * Saves the "use titles" checkbox for a term.
 *
 * @param int    $term_id Term ID.
 * @param string $taxonomy Taxonomy name.
 */
/**
 * Determines the category terms for a given post.
 *
 * @param int $post_id The post ID.
 * @return array An array of category term objects.
 */
function ll_get_deepest_categories($post_id) {
    $categories = wp_get_post_terms($post_id, 'word-category');
    return is_wp_error($categories) ? [] : (array) $categories;
}

/**
 * Category hierarchy is intentionally ignored; all word categories are flat.
 *
 * @param int $category_id The category ID.
 * @param int $depth The current depth.
 * @return int The depth of the category.
 */
function ll_get_category_depth($category_id, $depth = 0) {
    return 0;
}

/**
 * Determine a sensible default answer option for legacy categories.
 */
function ll_tools_epoch_request_cache_key(string $kind, int $object_id, string $name): string {
    return $kind . ':' . $object_id . ':' . $name;
}

function ll_tools_epoch_request_cache_reset(?string $cache_key = null): void {
    if ($cache_key === null) {
        $GLOBALS['ll_tools_epoch_request_cache'] = [];
        return;
    }
    if (isset($GLOBALS['ll_tools_epoch_request_cache']) && is_array($GLOBALS['ll_tools_epoch_request_cache'])) {
        unset($GLOBALS['ll_tools_epoch_request_cache'][$cache_key]);
    }
}
add_action('switch_blog', 'll_tools_epoch_request_cache_reset', 1, 0);

function ll_tools_epoch_request_cache_set(string $cache_key, int $epoch): int {
    if (!isset($GLOBALS['ll_tools_epoch_request_cache']) || !is_array($GLOBALS['ll_tools_epoch_request_cache'])) {
        $GLOBALS['ll_tools_epoch_request_cache'] = [];
    }
    $epoch = max(1, $epoch);
    $GLOBALS['ll_tools_epoch_request_cache'][$cache_key] = $epoch;
    return $epoch;
}

function ll_tools_epoch_request_cache_reset_for_option(string $option_name): void {
    if (in_array($option_name, [
        'll_tools_wc_cache_epoch',
        'll_tools_category_dependency_epoch',
        'll_tools_recorder_category_eligibility_epoch',
        'll_tools_wordset_cache_epoch',
        'll_tools_structural_failsafe_epoch',
        'll_tools_quiz_content_cache_epoch',
        'll_tools_quiz_content_unknown_epoch',
        'll_tools_quiz_content_failsafe_epoch',
    ], true)) {
        ll_tools_epoch_request_cache_reset(ll_tools_epoch_request_cache_key('option', 0, $option_name));
    }
}
add_action('added_option', static function (string $option_name): void {
    ll_tools_epoch_request_cache_reset_for_option($option_name);
}, 5, 1);
add_action('updated_option', static function (string $option_name): void {
    ll_tools_epoch_request_cache_reset_for_option($option_name);
}, 5, 1);
add_action('deleted_option', static function (string $option_name): void {
    ll_tools_epoch_request_cache_reset_for_option($option_name);
}, 5, 1);

function ll_tools_epoch_request_cache_reset_for_term_meta($meta_id, int $term_id, string $meta_key): void {
    unset($meta_id);
    if (in_array($meta_key, [
        '_ll_wc_cache_version',
        '_ll_quiz_content_epoch',
        '_ll_quiz_unmapped_content_epoch',
        'll_category_aspect_cache_version',
    ], true)) {
        ll_tools_epoch_request_cache_reset(ll_tools_epoch_request_cache_key('term', $term_id, $meta_key));
    }
}
add_action('added_term_meta', 'll_tools_epoch_request_cache_reset_for_term_meta', 5, 3);
add_action('updated_term_meta', 'll_tools_epoch_request_cache_reset_for_term_meta', 5, 3);
add_action('deleted_term_meta', 'll_tools_epoch_request_cache_reset_for_term_meta', 5, 3);

/**
 * Read an epoch option from the database, insulated from persistent-cache races.
 */
function ll_tools_read_option_epoch(string $option_name, bool $force = false): int {
    $option_name = trim($option_name);
    if ($option_name === '') {
        return 1;
    }
    $cache_key = ll_tools_epoch_request_cache_key('option', 0, $option_name);
    $request_epoch = isset($GLOBALS['ll_tools_epoch_request_cache'][$cache_key])
        ? max(1, (int) $GLOBALS['ll_tools_epoch_request_cache'][$cache_key])
        : 1;
    if (!$force && isset($GLOBALS['ll_tools_epoch_request_cache'][$cache_key])) {
        return $request_epoch;
    }

    global $wpdb;
    $wpdb->last_error = '';
    $raw = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
        $option_name
    ));
    if ($raw === null && $wpdb->last_error !== '') {
        // A transient database read failure should not rewind an existing
        // generation. Do not retain the fallback in the request snapshot so a
        // later healthy read can recover.
        return max($request_epoch, 1, (int) get_option($option_name, 1));
    }
    return ll_tools_epoch_request_cache_set($cache_key, max(1, (int) $raw));
}

/**
 * Read the maximum matching term-meta epoch directly from the database.
 */
function ll_tools_read_term_meta_epoch(int $term_id, string $meta_key, bool $force = false): int {
    $term_id = max(0, $term_id);
    $meta_key = trim($meta_key);
    if ($term_id <= 0 || $meta_key === '') {
        return 1;
    }
    $cache_key = ll_tools_epoch_request_cache_key('term', $term_id, $meta_key);
    $request_epoch = isset($GLOBALS['ll_tools_epoch_request_cache'][$cache_key])
        ? max(1, (int) $GLOBALS['ll_tools_epoch_request_cache'][$cache_key])
        : 1;
    if (!$force && isset($GLOBALS['ll_tools_epoch_request_cache'][$cache_key])) {
        return $request_epoch;
    }

    global $wpdb;
    $wpdb->last_error = '';
    $raw = $wpdb->get_var($wpdb->prepare(
        "SELECT MAX(CAST(meta_value AS UNSIGNED))
         FROM {$wpdb->termmeta}
         WHERE term_id = %d AND meta_key = %s",
        $term_id,
        $meta_key
    ));
    if ($raw === null && $wpdb->last_error !== '') {
        $versions = array_map('intval', (array) get_term_meta($term_id, $meta_key, false));
        return empty($versions) ? $request_epoch : max($request_epoch, 1, max($versions));
    }
    return ll_tools_epoch_request_cache_set($cache_key, max(1, (int) $raw));
}

/**
 * Prime and return category versions in one duplicate-safe query.
 *
 * @param int[] $term_ids
 * @return array<int,int>
 */
function ll_tools_get_category_cache_versions(array $term_ids): array {
    $term_ids = array_values(array_unique(array_filter(array_map('intval', $term_ids), static function (int $term_id): bool {
        return $term_id > 0;
    })));
    if (empty($term_ids)) {
        return [];
    }

    $missing_ids = [];
    foreach ($term_ids as $term_id) {
        $cache_key = ll_tools_epoch_request_cache_key('term', $term_id, '_ll_wc_cache_version');
        if (!isset($GLOBALS['ll_tools_epoch_request_cache'][$cache_key])) {
            $missing_ids[] = $term_id;
        }
    }

    $fallback_versions = [];
    if (!empty($missing_ids)) {
        global $wpdb;
        $placeholders = implode(',', array_fill(0, count($missing_ids), '%d'));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT term_id, MAX(CAST(meta_value AS UNSIGNED)) AS epoch
             FROM {$wpdb->termmeta}
             WHERE meta_key = %s AND term_id IN ({$placeholders})
             GROUP BY term_id",
            array_merge(['_ll_wc_cache_version'], $missing_ids)
        ), ARRAY_A);
        $by_id = [];
        if ($wpdb->last_error === '' && is_array($rows)) {
            foreach ($rows as $row) {
                $by_id[(int) ($row['term_id'] ?? 0)] = max(1, (int) ($row['epoch'] ?? 0));
            }
            foreach ($missing_ids as $term_id) {
                ll_tools_epoch_request_cache_set(
                    ll_tools_epoch_request_cache_key('term', $term_id, '_ll_wc_cache_version'),
                    (int) ($by_id[$term_id] ?? 1)
                );
            }
        } else {
            foreach ($missing_ids as $term_id) {
                $fallback_versions[$term_id] = ll_tools_read_term_meta_epoch($term_id, '_ll_wc_cache_version', true);
            }
        }
    }

    $versions = [];
    foreach ($term_ids as $term_id) {
        $cache_key = ll_tools_epoch_request_cache_key('term', $term_id, '_ll_wc_cache_version');
        $versions[$term_id] = max(1, (int) (
            $GLOBALS['ll_tools_epoch_request_cache'][$cache_key]
            ?? $fallback_versions[$term_id]
            ?? 1
        ));
    }
    return $versions;
}

function ll_tools_get_category_cache_version($term_id) {
    $term_id = (int) $term_id;
    $versions = ll_tools_get_category_cache_versions([$term_id]);
    return max(1, (int) ($versions[$term_id] ?? 1));
}

/**
 * Atomically advance an integer option epoch without trusting request-cached state.
 */
function ll_tools_atomic_increment_option_epoch(string $option_name): int {
    $option_name = trim($option_name);
    if ($option_name === '') {
        return 1;
    }

    $clear_option_cache = static function (bool $clear_alloptions = false) use ($option_name): void {
        wp_cache_delete($option_name, 'options');
        if ($clear_alloptions) {
            wp_cache_delete('alloptions', 'options');
        }
        wp_cache_delete('notoptions', 'options');
    };

    global $wpdb;
    $starting_epoch = ll_tools_read_option_epoch($option_name, true);
    $row_exists = $wpdb->get_var($wpdb->prepare(
        "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
        $option_name
    ));
    if ($row_exists === null && $wpdb->last_error === '' && add_option($option_name, 2, '', false)) {
        $clear_option_cache();
        return ll_tools_epoch_request_cache_set(
            ll_tools_epoch_request_cache_key('option', 0, $option_name),
            2
        );
    }

    $increment = static function () use ($wpdb, $option_name) {
        return $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options}
             SET option_value = GREATEST(CAST(option_value AS UNSIGNED), 1) + 1
             WHERE option_name = %s",
            $option_name
        ));
    };
    $epoch = $starting_epoch;
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $updated = $increment();
        if (($updated === false || $updated === 0) && add_option($option_name, 2, '', false)) {
            $epoch = 2;
            break;
        }
        $epoch = ll_tools_read_option_epoch($option_name, true);
        if ($epoch > $starting_epoch) {
            break;
        }
    }

    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s",
        $option_name
    ), ARRAY_A);
    $autoload_value = is_array($row) ? (string) ($row['autoload'] ?? '') : '';
    $autoload_values = function_exists('wp_autoload_values_to_autoload')
        ? wp_autoload_values_to_autoload()
        : ['yes', 'on', 'auto-on', 'auto'];
    $clear_option_cache(in_array($autoload_value, $autoload_values, true));
    $persisted_epoch = is_array($row)
        ? max($starting_epoch, $epoch, (int) ($row['option_value'] ?? 0))
        : max($starting_epoch, $epoch);
    if ($persisted_epoch <= $starting_epoch) {
        $GLOBALS['ll_tools_epoch_bump_failed'] = true;
        do_action('ll_tools_epoch_bump_failed', 'option', 0, $option_name, $starting_epoch);
        error_log(sprintf('LL Tools could not advance epoch option %s after three attempts.', $option_name));
    }
    return ll_tools_epoch_request_cache_set(
        ll_tools_epoch_request_cache_key('option', 0, $option_name),
        $persisted_epoch
    );
}

/**
 * Atomically advance a single-valued integer term-meta epoch.
 */
function ll_tools_atomic_increment_term_meta_epoch(int $term_id, string $meta_key): int {
    $term_id = max(0, $term_id);
    $meta_key = trim($meta_key);
    if ($term_id <= 0 || $meta_key === '') {
        return 1;
    }

    $starting_epoch = ll_tools_read_term_meta_epoch($term_id, $meta_key, true);

    // There is no unique DB index for termmeta. Seed a baseline row, then
    // always execute the atomic UPDATE so even concurrent first writers that
    // both pass WordPress's advisory `unique` check publish later generations.
    add_term_meta($term_id, $meta_key, 1, true);

    global $wpdb;
    $increment = static function () use ($wpdb, $term_id, $meta_key) {
        return $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->termmeta}
             SET meta_value = GREATEST(CAST(meta_value AS UNSIGNED), 1) + 1
             WHERE term_id = %d AND meta_key = %s",
            $term_id,
            $meta_key
        ));
    };
    $epoch = $starting_epoch;
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $updated = $increment();
        if ($updated === false || $updated === 0) {
            add_term_meta($term_id, $meta_key, 1, true);
        }
        $epoch = ll_tools_read_term_meta_epoch($term_id, $meta_key, true);
        if ($epoch > $starting_epoch) {
            break;
        }
    }

    wp_cache_delete($term_id, 'term_meta');
    if ($epoch <= $starting_epoch) {
        $GLOBALS['ll_tools_epoch_bump_failed'] = true;
        do_action('ll_tools_epoch_bump_failed', 'term', $term_id, $meta_key, $starting_epoch);
        error_log(sprintf('LL Tools could not advance term epoch %s for term %d after three attempts.', $meta_key, $term_id));
    }
    return ll_tools_epoch_request_cache_set(
        ll_tools_epoch_request_cache_key('term', $term_id, $meta_key),
        $epoch
    );
}

/**
 * Global epoch used by higher-level caches derived from category quiz data.
 */
function ll_tools_get_category_cache_epoch() {
    return ll_tools_compose_structural_cache_epoch(
        ll_tools_read_option_epoch('ll_tools_wc_cache_epoch')
    );
}

/**
 * Fold a rarely-changing independent fallback into every structural epoch
 * without changing the existing integer cache-key contract.
 */
function ll_tools_compose_structural_cache_epoch(int $primary_epoch): int {
    $primary_epoch = max(1, $primary_epoch);
    $fallback_epoch = ll_tools_read_option_epoch('ll_tools_structural_failsafe_epoch');
    $offset = max(0, $fallback_epoch - 1) * 1000000000;
    return (int) min(PHP_INT_MAX, $primary_epoch + $offset);
}

function ll_tools_bump_structural_failsafe_epoch(): int {
    return ll_tools_atomic_increment_option_epoch('ll_tools_structural_failsafe_epoch');
}

/**
 * Normalize one or more wordset IDs for scoped quiz/content cache epochs.
 *
 * @param array|int $wordset_ids
 * @return int[]
 */
function ll_tools_normalize_quiz_content_wordset_ids($wordset_ids): array {
    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', (array) $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    sort($wordset_ids, SORT_NUMERIC);
    return $wordset_ids;
}

/**
 * Return the all-wordset epoch used only by genuinely unscoped quiz caches.
 */
function ll_tools_get_quiz_content_global_epoch(): int {
    return ll_tools_read_option_epoch('ll_tools_quiz_content_cache_epoch');
}

/**
 * Return the fail-safe epoch for content whose wordset scope is incomplete.
 *
 * Scoped cache signatures include this value so legacy, uncategorized, or
 * otherwise unresolved content cannot leave a known wordset cache stale.
 */
function ll_tools_get_quiz_content_unknown_epoch(): int {
    return ll_tools_read_option_epoch('ll_tools_quiz_content_unknown_epoch');
}

/**
 * Last-resort generation shared by every quiz/content-derived cache key.
 *
 * It normally stays stable. A failed category, wordset, global, or unknown
 * epoch write advances it so a committed content mutation cannot keep an old
 * generation addressable merely because one narrower epoch row was unhealthy.
 */
function ll_tools_get_quiz_content_failsafe_epoch(): int {
    return ll_tools_read_option_epoch('ll_tools_quiz_content_failsafe_epoch');
}

function ll_tools_bump_quiz_content_failsafe_epoch(): int {
    return ll_tools_atomic_increment_option_epoch('ll_tools_quiz_content_failsafe_epoch');
}

/**
 * Narrow fallback component for category-versioned caches.
 *
 * Complete mutations advance the discovered category versions. Incomplete
 * discovery advances unknown; a failed epoch write advances failsafe. Keeping
 * only those two global components avoids evicting every category in a large
 * wordset after an ordinary, fully-scoped word edit.
 */
function ll_tools_get_quiz_content_fallback_epoch(): string {
    return 'qcf1:f' . ll_tools_get_quiz_content_failsafe_epoch()
        . ';u' . ll_tools_get_quiz_content_unknown_epoch();
}

/**
 * Category-versioned consumers can reuse their exact results after another category changes.
 * Legacy source IDs may resolve to a different category and need the broader generation.
 */
function ll_tools_get_category_versioned_content_epoch(array $wordset_ids, array $category_ids = []): string {
    if (count($wordset_ids) !== 1 || (int) reset($wordset_ids) <= 0) {
        return ll_tools_get_quiz_content_cache_epoch($wordset_ids);
    }
    $wordset_id = (int) reset($wordset_ids);
    if ($category_ids && ll_tools_is_wordset_isolation_enabled()) {
        update_meta_cache('term', $category_ids);
        foreach ($category_ids as $id) {
            if (ll_tools_get_category_wordset_owner_id($id, $complete) !== $wordset_id || !$complete) {
                return ll_tools_get_quiz_content_cache_epoch($wordset_ids) . ':s' . ll_tools_get_category_cache_epoch();
            }
        }
    }
    return ll_tools_get_quiz_content_fallback_epoch() . ':w' . $wordset_id . ':'
        . ll_tools_read_term_meta_epoch($wordset_id, '_ll_quiz_unmapped_content_epoch');
}

function ll_tools_get_wordset_quiz_content_epoch(int $wordset_id): int {
    $wordset_id = max(0, $wordset_id);
    $wordset = $wordset_id > 0 ? get_term($wordset_id, 'wordset') : null;
    if (!($wordset instanceof WP_Term) || is_wp_error($wordset)) {
        return ll_tools_get_quiz_content_unknown_epoch();
    }

    return ll_tools_read_term_meta_epoch($wordset_id, '_ll_quiz_content_epoch');
}

/**
 * Build the stable epoch component for a quiz/content cache key.
 *
 * Known wordset scopes include only those wordsets plus the unknown-scope
 * fail-safe. Empty or invalid scopes use the all-content epoch.
 *
 * @param array|int $wordset_ids
 */
function ll_tools_get_quiz_content_cache_epoch($wordset_ids = []): string {
    $wordset_ids = ll_tools_normalize_quiz_content_wordset_ids($wordset_ids);
    $failsafe_epoch = ll_tools_get_quiz_content_failsafe_epoch();
    if (empty($wordset_ids)) {
        return 'qce2:f' . $failsafe_epoch . ';a' . ll_tools_get_quiz_content_global_epoch();
    }

    $parts = [];
    foreach ($wordset_ids as $wordset_id) {
        $wordset = get_term($wordset_id, 'wordset');
        if (!($wordset instanceof WP_Term) || is_wp_error($wordset)) {
            return 'qce2:f' . $failsafe_epoch . ';a' . ll_tools_get_quiz_content_global_epoch();
        }
        $parts[] = $wordset_id . ':' . ll_tools_get_wordset_quiz_content_epoch($wordset_id);
    }

    return 'qce2:f' . $failsafe_epoch . ';u' . ll_tools_get_quiz_content_unknown_epoch() . ';w' . implode(',', $parts);
}

/**
 * Advance quiz/content epochs without disturbing the structural category epoch.
 *
 * The all-content epoch always advances for genuinely unscoped consumers. A
 * complete known scope advances only those wordsets. Incomplete scope also
 * advances the unknown fail-safe, which invalidates every scoped signature.
 *
 * @param array|int $wordset_ids
 * @return array{global_epoch:int,unknown_epoch:int,wordset_epochs:array<int,int>,scope_complete:bool}
 */
function ll_tools_bump_quiz_content_cache_epoch($wordset_ids = [], bool $scope_complete = true, bool $category_versions_advanced = false): array {
    $requested_wordset_ids = ll_tools_normalize_quiz_content_wordset_ids($wordset_ids);
    $valid_wordset_ids = [];
    foreach ($requested_wordset_ids as $wordset_id) {
        $wordset = get_term($wordset_id, 'wordset');
        if (!($wordset instanceof WP_Term) || is_wp_error($wordset)) {
            $scope_complete = false;
            continue;
        }
        $valid_wordset_ids[] = $wordset_id;
    }
    if (empty($valid_wordset_ids)) {
        $scope_complete = false;
    }

    $global_before = ll_tools_get_quiz_content_global_epoch();
    $global_epoch = ll_tools_atomic_increment_option_epoch('ll_tools_quiz_content_cache_epoch');
    $global_advanced = $global_epoch > $global_before;
    if (!$global_advanced) {
        $scope_complete = false;
    }

    $wordset_epochs = [];
    $wordset_epochs_advanced = true;
    foreach ($valid_wordset_ids as $wordset_id) {
        // An import or repair can know the wordset without knowing which category changed.
        if (!$category_versions_advanced) {
            $previous = ll_tools_read_term_meta_epoch($wordset_id, '_ll_quiz_unmapped_content_epoch', true);
            if (ll_tools_atomic_increment_term_meta_epoch($wordset_id, '_ll_quiz_unmapped_content_epoch') <= $previous) {
                $wordset_epochs_advanced = false;
                $scope_complete = false;
            }
        }
        $before = ll_tools_get_wordset_quiz_content_epoch($wordset_id);
        $epoch = ll_tools_atomic_increment_term_meta_epoch($wordset_id, '_ll_quiz_content_epoch');
        $wordset_epochs[$wordset_id] = $epoch;
        if ($epoch <= $before) {
            $wordset_epochs_advanced = false;
            $scope_complete = false;
        }
    }

    $unknown_epoch = ll_tools_get_quiz_content_unknown_epoch();
    $unknown_advanced = true;
    if (!$scope_complete) {
        $unknown_before = $unknown_epoch;
        $unknown_epoch = ll_tools_atomic_increment_option_epoch('ll_tools_quiz_content_unknown_epoch');
        $unknown_advanced = $unknown_epoch > $unknown_before;
    }

    $failsafe_epoch = ll_tools_get_quiz_content_failsafe_epoch();
    $failsafe_advanced = true;
    $failsafe_required = !$global_advanced || !$wordset_epochs_advanced || !$unknown_advanced;
    if ($failsafe_required) {
        $failsafe_before = $failsafe_epoch;
        $failsafe_epoch = ll_tools_bump_quiz_content_failsafe_epoch();
        $failsafe_advanced = $failsafe_epoch > $failsafe_before;
        $scope_complete = false;
    }

    if (function_exists('ll_tools_purge_public_static_cache_once')) {
        ll_tools_purge_public_static_cache_once(
            $scope_complete
                ? ['wordset_ids' => $valid_wordset_ids]
                : []
        );
    }
    if (function_exists('ll_tools_purge_wordset_buttons_shortcode_content_cache_once')) {
        ll_tools_purge_wordset_buttons_shortcode_content_cache_once();
    }

    $result = [
        'global_epoch' => $global_epoch,
        'unknown_epoch' => $unknown_epoch,
        'failsafe_epoch' => $failsafe_epoch,
        'wordset_epochs' => $wordset_epochs,
        'scope_complete' => $scope_complete,
        'generation_advanced' => $failsafe_required
            ? $failsafe_advanced
            : ($global_advanced && $wordset_epochs_advanced && $unknown_advanced),
    ];
    do_action('ll_tools_quiz_content_cache_epoch_bumped', $result);
    return $result;
}

/**
 * Resolve category owners for a scoped quiz/content cache invalidation.
 *
 * @param array|int $term_ids
 * @return array{wordset_ids:int[],complete:bool}
 */
function ll_tools_get_quiz_content_wordset_scope_for_categories($term_ids): array {
    $term_ids = array_values(array_unique(array_filter(array_map('intval', (array) $term_ids), static function (int $term_id): bool {
        return $term_id > 0;
    })));
    if (empty($term_ids) || !defined('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY')) {
        return ['wordset_ids' => [], 'complete' => false];
    }

    $complete = true;
    $wordset_ids = [];
    foreach ($term_ids as $term_id) {
        $term = get_term($term_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            $complete = false;
            continue;
        }

        $wordset_id = (int) get_term_meta($term_id, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, true);
        $wordset = $wordset_id > 0 ? get_term($wordset_id, 'wordset') : null;
        if (!($wordset instanceof WP_Term) || is_wp_error($wordset)) {
            $complete = false;
            continue;
        }
        $wordset_ids[] = $wordset_id;
    }

    $wordset_ids = ll_tools_normalize_quiz_content_wordset_ids($wordset_ids);
    if (empty($wordset_ids)) {
        $complete = false;
    }
    return ['wordset_ids' => $wordset_ids, 'complete' => $complete];
}

/** For caches that already validate their exact category IDs and versions. */
function ll_tools_get_category_dependency_epoch(): int {
    return ll_tools_compose_structural_cache_epoch(ll_tools_read_option_epoch('ll_tools_category_dependency_epoch'));
}

function ll_tools_bump_category_cache_epoch($wordset_ids = [], bool $category_versions_advanced = false) {
    if (!$category_versions_advanced) {
        $before = ll_tools_read_option_epoch('ll_tools_category_dependency_epoch', true);
        if (ll_tools_atomic_increment_option_epoch('ll_tools_category_dependency_epoch') <= $before) {
            ll_tools_bump_structural_failsafe_epoch();
        }
    }
    $before = ll_tools_read_option_epoch('ll_tools_wc_cache_epoch', true);
    $after = ll_tools_atomic_increment_option_epoch('ll_tools_wc_cache_epoch');
    if ($after <= $before) {
        ll_tools_bump_structural_failsafe_epoch();
    }
    if (function_exists('ll_tools_purge_public_static_cache_once')) {
        $wordset_ids = function_exists('ll_tools_public_static_cache_normalize_id_list')
            ? ll_tools_public_static_cache_normalize_id_list($wordset_ids)
            : array_values(array_filter(array_map('intval', (array) $wordset_ids)));
        ll_tools_purge_public_static_cache_once(!empty($wordset_ids) ? ['wordset_ids' => $wordset_ids] : []);
    }
    if (function_exists('ll_tools_purge_wordset_buttons_shortcode_cache_once')) {
        ll_tools_purge_wordset_buttons_shortcode_cache_once();
    }
}

/**
 * Increment only the per-category cache versions.
 *
 * @param array|int $term_ids
 * @return int[] IDs whose version was advanced.
 */
function ll_tools_bump_category_cache_versions_only($term_ids): array {
    $term_ids = array_values(array_unique(array_filter(array_map('intval', (array) $term_ids), static function (int $term_id): bool {
        return $term_id > 0;
    })));
    $bumped_ids = [];
    foreach ($term_ids as $term_id) {
        $delete_locks = isset($GLOBALS['ll_tools_word_category_delete_settings_locks'])
            && is_array($GLOBALS['ll_tools_word_category_delete_settings_locks'])
            ? $GLOBALS['ll_tools_word_category_delete_settings_locks']
            : [];
        if (
            isset($delete_locks[$term_id])
            || (int) ($GLOBALS['ll_tools_failed_new_word_category_rollback_id'] ?? 0) === $term_id
        ) {
            continue;
        }
        $term = get_term($term_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }
        $before = ll_tools_read_term_meta_epoch($term_id, '_ll_wc_cache_version', true);
        $after = ll_tools_atomic_increment_term_meta_epoch($term_id, '_ll_wc_cache_version');
        if ($after > $before) {
            $bumped_ids[] = $term_id;
        }
    }
    sort($bumped_ids, SORT_NUMERIC);
    return $bumped_ids;
}

/**
 * Increment category payload versions and the narrow quiz/content epoch.
 *
 * Passing a wordset scope lets callers that know the complete post scope avoid
 * an owner lookup. Omitting it derives candidate owners, but remains
 * conservative: legacy/migrating content can still reference a category from
 * a different direct wordset, so owner metadata alone is never exhaustive.
 *
 * @param array|int      $term_ids
 * @param array|int|null $wordset_ids
 * @param bool|null      $scope_complete Whether the supplied wordset scope is exhaustive.
 */
function ll_tools_bump_category_cache_version($term_ids, $wordset_ids = null, ?bool $scope_complete = null) {
    $requested_ids = array_values(array_unique(array_filter(array_map('intval', (array) $term_ids), static function (int $term_id): bool {
        return $term_id > 0;
    })));
    $bumped_ids = ll_tools_bump_category_cache_versions_only($term_ids);
    $all_categories_resolved = count($bumped_ids) === count($requested_ids);
    if (!$all_categories_resolved && function_exists('ll_tools_bump_quiz_content_failsafe_epoch')) {
        ll_tools_bump_quiz_content_failsafe_epoch();
    }
    if (empty($bumped_ids)) {
        if (!empty($requested_ids)) {
            ll_tools_bump_quiz_content_cache_epoch([], false);
        }
        return;
    }

    if ($wordset_ids === null) {
        $scope = ll_tools_get_quiz_content_wordset_scope_for_categories($bumped_ids);
        // Preserve the useful owner-specific bumps, but rotate the unknown
        // fail-safe too. Only an explicit caller can prove that every direct
        // and reference-derived wordset has been included.
        $scope['complete'] = false;
    } else {
        $normalized_wordset_ids = ll_tools_normalize_quiz_content_wordset_ids($wordset_ids);
        $scope = [
            'wordset_ids' => $normalized_wordset_ids,
            'complete' => ($scope_complete ?? true) && !empty($normalized_wordset_ids) && $all_categories_resolved,
        ];
    }

    ll_tools_bump_quiz_content_cache_epoch($scope['wordset_ids'], !empty($scope['complete']), $all_categories_resolved);
}

/**
 * Build a cache key for storing words for a category and quiz configuration.
 */
function ll_tools_get_words_cache_key($term_id, array $wordset_terms, $prompt_type, $option_type, array $flags = []) {
    sort($wordset_terms, SORT_NUMERIC);
    $wordset_key = $wordset_terms ? md5(implode(',', $wordset_terms)) : 'all';
    $version     = $term_id ? ll_tools_get_category_cache_version($term_id) : 1;
    $fallback    = function_exists('ll_tools_get_quiz_content_fallback_epoch')
        ? ll_tools_get_quiz_content_fallback_epoch()
        : 'qcf-unavailable';
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $signature   = md5(json_encode([
        'prompt' => $prompt_type,
        'option' => $option_type,
        'flags'  => $flags,
    ]));

    return "ll_wc_words_{$term_id}_{$wordset_key}_{$signature}_v{$version}_s{$wordset_epoch}_{$fallback}";
}

function ll_tools_bump_single_category_cache_version($term_id) {
    $term_id = (int) $term_id;
    $bumped_ids = ll_tools_bump_category_cache_versions_only([$term_id]);
    if ($term_id > 0 && !in_array($term_id, $bumped_ids, true) && function_exists('ll_tools_bump_quiz_content_failsafe_epoch')) {
        ll_tools_bump_quiz_content_failsafe_epoch();
    }
    // Structural term edits are rare and owner metadata alone cannot prove
    // every legacy/direct wordset that renders this category.
    ll_tools_bump_category_cache_epoch([], in_array($term_id, $bumped_ids, true));
}

function ll_tools_bump_deleted_category_cache_epoch($term_id): void {
    $term_id = (int) $term_id;
    if ($term_id > 0 && function_exists('ll_tools_bump_quiz_content_failsafe_epoch')) {
        ll_tools_bump_quiz_content_failsafe_epoch();
    }
    // The term has already been removed when delete_word-category fires. A
    // per-term bump would recreate orphan term metadata, so invalidate only
    // the global structural epochs for deletion.
    ll_tools_bump_category_cache_epoch();
}
add_action('created_word-category', 'll_tools_bump_single_category_cache_version', 20, 1);
add_action('edited_word-category',  'll_tools_bump_single_category_cache_version', 20, 1);
add_action('delete_word-category',  'll_tools_bump_deleted_category_cache_epoch', 20, 1);

function ll_tools_default_option_type_for_category(
    $term,
    $min_word_count = LL_TOOLS_MIN_WORDS_PER_QUIZ,
    $wordset_ids = [],
    ?bool &$complete = null
): string {
    global $wpdb;

    $complete = true;
    if (!($term instanceof WP_Term)) {
        $wpdb->last_error = '';
        $term = get_term($term, 'word-category');
        if (is_wp_error($term) || $wpdb->last_error !== '') {
            $complete = false;
        }
    }
    if (!($term instanceof WP_Term)) {
        return 'image';
    }

    $wpdb->last_error = '';
    $use_titles = get_term_meta($term->term_id, 'use_word_titles_for_audio', true) === '1';
    if ($wpdb->last_error !== '') {
        $complete = false;
    }
    $term_id = (int) $term->term_id;

    static $resolving_term_ids = [];
    if ($term_id > 0 && !empty($resolving_term_ids[$term_id])) {
        // Avoid recursive default-resolution loops triggered by display-text
        // resolution inside ll_get_words_by_category().
        return $use_titles ? 'text_title' : 'image';
    }
    if ($term_id > 0) {
        $resolving_term_ids[$term_id] = true;
    }

    $base = ['prompt_type' => 'audio', '__skip_quiz_config_merge' => true];
    $cfg_image = array_merge($base, ['option_type' => 'image']);
    $cfg_text_translation = array_merge($base, ['option_type' => 'text_translation']);
    $cfg_text_title = array_merge($base, ['option_type' => 'text_title']);

    try {
        $image_complete = true;
        $image_count = ll_get_words_by_category_count(
            $term,
            'image',
            $wordset_ids,
            $cfg_image,
            $image_complete,
            (int) $min_word_count
        );
        $text_title_complete = true;
        $text_title_count = $use_titles ? ll_get_words_by_category_count(
            $term,
            'text',
            $wordset_ids,
            $cfg_text_title,
            $text_title_complete,
            (int) $min_word_count
        ) : 0;
        $text_translation_complete = true;
        $text_translation_count = ll_get_words_by_category_count(
            $term,
            'text',
            $wordset_ids,
            $cfg_text_translation,
            $text_translation_complete,
            (int) $min_word_count
        );
        $complete = $complete && $image_complete && $text_title_complete && $text_translation_complete;

        if ($use_titles && $text_title_count >= $min_word_count) {
            return 'text_title';
        }

        // Threshold hits are intentionally capped at the minimum. When both
        // legacy modes qualify, keep the historical image-on-tie preference
        // without rescanning the full category merely to compare large totals.
        if ($image_count >= $min_word_count && $image_count >= $text_translation_count) {
            return 'image';
        }
        if ($text_translation_count >= $min_word_count) {
            return 'text_translation';
        }

        // Fallback to whichever has more entries (or image if tied/empty)
        if ($text_translation_count > $image_count) {
            return 'text_translation';
        }
        return 'image';
    } finally {
        if ($term_id > 0) {
            unset($resolving_term_ids[$term_id]);
        }
    }
}

/**
 * Determine whether the current user should see LL Tools admin notices.
 *
 * Some installations rely on the custom `view_ll_tools` capability, while
 * others use full administrators with `manage_options`.
 */
function ll_tools_user_can_view_admin_notices(): bool {
    return is_user_logged_in() && (current_user_can('view_ll_tools') || current_user_can('manage_options'));
}

/**
 * Count published words assigned to a category.
 *
 * @param int|WP_Term $term Category term or term ID.
 * @param array|int   $wordset_ids Optional wordset term IDs to scope the count.
 * @return int
 */
function ll_tools_get_category_published_word_count($term, $wordset_ids = []): int {
    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);

    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return 0;
    }

    $term_id = (int) $term->term_id;
    $category_version = function_exists('ll_tools_get_category_cache_version')
        ? (int) ll_tools_get_category_cache_version($term_id)
        : 1;
    if ($category_version < 1) {
        $category_version = 1;
    }

    $wordset_ids = array_values(array_filter(array_map('intval', (array) $wordset_ids), static function (int $id): bool {
        return $id > 0;
    }));
    sort($wordset_ids, SORT_NUMERIC);
    if (!empty($wordset_ids) && function_exists('ll_tools_filter_viewable_wordset_ids')) {
        $wordset_ids = ll_tools_filter_viewable_wordset_ids($wordset_ids, (int) get_current_user_id());
        if (empty($wordset_ids)) {
            return 0;
        }
    }
    $content_fallback_epoch = function_exists('ll_tools_get_quiz_content_fallback_epoch')
        ? ll_tools_get_quiz_content_fallback_epoch()
        : 'qcf-unavailable';

    $request_cache_key = md5(wp_json_encode([
        'term_id' => $term_id,
        'term_slug' => (string) $term->slug,
        'version' => $category_version,
        'wordset_ids' => $wordset_ids,
        'content_fallback_epoch' => $content_fallback_epoch,
        'schema' => 2,
    ]));
    if (array_key_exists($request_cache_key, $request_cache)) {
        return (int) $request_cache[$request_cache_key];
    }

    $cache_key = 'll_wc_pub_words_' . $request_cache_key;
    $cache_group = 'll_tools_quiz_category';
    $cache_ttl = 6 * HOUR_IN_SECONDS;

    $cached = wp_cache_get($cache_key, $cache_group);
    if ($cached !== false) {
        $request_cache[$request_cache_key] = (int) $cached;
        return (int) $cached;
    }

    $tax_query = [[
        'taxonomy' => 'word-category',
        'field' => 'term_id',
        'terms' => [$term_id],
        'include_children' => false,
    ]];
    if (!empty($wordset_ids)) {
        $tax_query[] = [
            'taxonomy' => 'wordset',
            'field' => 'term_id',
            'terms' => $wordset_ids,
        ];
        $tax_query['relation'] = 'AND';
    }

    global $wpdb;
    $wpdb->last_error = '';
    $query = new WP_Query([
        'post_type' => 'words',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => false,
        'cache_results' => false,
        'suppress_filters' => true,
        'tax_query' => $tax_query,
    ]);

    $count = max(0, (int) $query->found_posts);
    if ($wpdb->last_error === '') {
        $request_cache[$request_cache_key] = $count;
        wp_cache_set($cache_key, $count, $cache_group, $cache_ttl);
    }

    return $count;
}

/**
 * Return the published wordset terms currently used by a category.
 *
 * @param int|WP_Term $term Category term or term ID.
 * @return WP_Term[]
 */
function ll_tools_get_category_published_wordset_terms($term): array {
    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);

    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return [];
    }

    $term_id = (int) $term->term_id;
    $category_version = function_exists('ll_tools_get_category_cache_version')
        ? (int) ll_tools_get_category_cache_version($term_id)
        : 1;
    if ($category_version < 1) {
        $category_version = 1;
    }

    $request_cache_key = md5(wp_json_encode([
        'term_id' => $term_id,
        'term_slug' => (string) $term->slug,
        'version' => $category_version,
        'user_id' => (int) get_current_user_id(),
        'schema' => 1,
    ]));
    if (isset($request_cache[$request_cache_key]) && is_array($request_cache[$request_cache_key])) {
        return $request_cache[$request_cache_key];
    }

    $word_query = new WP_Query([
        'post_type' => 'words',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'suppress_filters' => true,
        'tax_query' => [[
            'taxonomy' => 'word-category',
            'field' => 'term_id',
            'terms' => [$term_id],
            'include_children' => false,
        ]],
    ]);

    $word_ids = array_values(array_filter(array_map('intval', (array) $word_query->posts), static function (int $word_id): bool {
        return $word_id > 0;
    }));
    if (empty($word_ids)) {
        $request_cache[$request_cache_key] = [];
        return [];
    }

    $wordset_terms = get_terms([
        'taxonomy' => 'wordset',
        'hide_empty' => false,
        'object_ids' => $word_ids,
    ]);
    if (is_wp_error($wordset_terms) || !is_array($wordset_terms)) {
        $request_cache[$request_cache_key] = [];
        return [];
    }

    $wordset_terms = array_values(array_filter($wordset_terms, static function ($term): bool {
        return $term instanceof WP_Term;
    }));
    if (function_exists('ll_tools_filter_viewable_wordset_ids')) {
        $visible_wordset_ids = ll_tools_filter_viewable_wordset_ids(
            wp_list_pluck($wordset_terms, 'term_id'),
            (int) get_current_user_id()
        );
        if (empty($visible_wordset_ids)) {
            $request_cache[$request_cache_key] = [];
            return [];
        }

        $visible_lookup = array_fill_keys(array_map('intval', $visible_wordset_ids), true);
        $wordset_terms = array_values(array_filter($wordset_terms, static function (WP_Term $wordset_term) use ($visible_lookup): bool {
            return isset($visible_lookup[(int) $wordset_term->term_id]);
        }));
    }
    usort($wordset_terms, static function (WP_Term $left, WP_Term $right): int {
        return ($left->term_id <=> $right->term_id);
    });

    $request_cache[$request_cache_key] = $wordset_terms;

    return $request_cache[$request_cache_key];
}

/**
 * Infer a single mismatching wordset for a category when the current admin
 * screen does not already supply one.
 *
 * @param int|WP_Term $term Category term or term ID.
 * @return WP_Term|null
 */
function ll_tools_get_category_quiz_presentation_single_mismatch_wordset_term($term): ?WP_Term {
    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);

    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return null;
    }

    $term_id = (int) $term->term_id;
    $category_version = function_exists('ll_tools_get_category_cache_version')
        ? (int) ll_tools_get_category_cache_version($term_id)
        : 1;
    if ($category_version < 1) {
        $category_version = 1;
    }

    $request_cache_key = md5(wp_json_encode([
        'term_id' => $term_id,
        'term_slug' => (string) $term->slug,
        'version' => $category_version,
        'user_id' => (int) get_current_user_id(),
        'schema' => 1,
    ]));
    if (array_key_exists($request_cache_key, $request_cache)) {
        return ($request_cache[$request_cache_key] instanceof WP_Term) ? $request_cache[$request_cache_key] : null;
    }

    $mismatch_wordset_terms = [];
    foreach (ll_tools_get_category_published_wordset_terms($term) as $wordset_term) {
        $notice = ll_tools_get_category_quiz_presentation_mismatch_data($term, [
            'wordset' => $wordset_term,
        ]);
        if (!is_array($notice)) {
            continue;
        }

        $mismatch_count = max(0, (int) ($notice['mismatch_count'] ?? 0));
        if ($mismatch_count > 0) {
            $mismatch_wordset_terms[] = $wordset_term;
        }
    }

    if (count($mismatch_wordset_terms) === 1) {
        $request_cache[$request_cache_key] = $mismatch_wordset_terms[0];
        return $mismatch_wordset_terms[0];
    }

    $request_cache[$request_cache_key] = null;

    return null;
}

/**
 * Count audio-prompt category coverage for the option types relevant to the
 * automatic presentation heuristic.
 *
 * @param int|WP_Term $term Category term or term ID.
 * @param array|int   $wordset_ids Optional wordset term IDs to scope the counts.
 * @return array<string,int>
 */
function ll_tools_get_audio_prompt_category_option_counts($term, $wordset_ids = []): array {
    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);

    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return [
            'image' => 0,
            'text_translation' => 0,
            'text_title' => 0,
        ];
    }

    $term_id = (int) $term->term_id;
    $category_version = function_exists('ll_tools_get_category_cache_version')
        ? (int) ll_tools_get_category_cache_version($term_id)
        : 1;
    if ($category_version < 1) {
        $category_version = 1;
    }

    $wordset_ids = array_values(array_filter(array_map('intval', (array) $wordset_ids), static function (int $id): bool {
        return $id > 0;
    }));
    sort($wordset_ids, SORT_NUMERIC);

    $request_cache_key = md5(wp_json_encode([
        'term_id' => $term_id,
        'term_slug' => (string) $term->slug,
        'version' => $category_version,
        'wordset_ids' => $wordset_ids,
        'user_id' => (int) get_current_user_id(),
        'schema' => 1,
    ]));
    if (isset($request_cache[$request_cache_key]) && is_array($request_cache[$request_cache_key])) {
        return $request_cache[$request_cache_key];
    }

    $current_config = ll_tools_get_category_quiz_config($term);
    $base_config = [
        'prompt_type' => (string) ($current_config['prompt_type'] ?? 'audio'),
        '__skip_quiz_config_merge' => true,
    ];

    $request_cache[$request_cache_key] = [
        'image' => ll_get_words_by_category_count($term, 'image', $wordset_ids, array_merge($base_config, ['option_type' => 'image'])),
        'text_translation' => ll_get_words_by_category_count($term, 'text', $wordset_ids, array_merge($base_config, ['option_type' => 'text_translation'])),
        'text_title' => ll_get_words_by_category_count($term, 'text', $wordset_ids, array_merge($base_config, ['option_type' => 'text_title'])),
    ];

    return $request_cache[$request_cache_key];
}

/**
 * Return notice data when an audio-prompt category has published words that
 * no longer match its current presentation.
 *
 * If another audio-prompt presentation would include more words, include that
 * as a suggested alternative in the notice payload.
 *
 * @param int|WP_Term $term Category term or term ID.
 * @param array       $args Optional context such as `wordset`.
 * @return array|null
 */
function ll_tools_get_category_quiz_presentation_mismatch_data($term, array $args = []): ?array {
    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);

    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
        return null;
    }

    $term_id = (int) $term->term_id;
    $category_version = function_exists('ll_tools_get_category_cache_version')
        ? (int) ll_tools_get_category_cache_version($term_id)
        : 1;
    if ($category_version < 1) {
        $category_version = 1;
    }

    $wordset_term = null;
    if (array_key_exists('wordset', $args)) {
        $wordset_term = ll_tools_resolve_wordset_term($args['wordset']);
    }
    $wordset_id = ($wordset_term instanceof WP_Term) ? (int) $wordset_term->term_id : 0;
    $wordset_slug = ($wordset_term instanceof WP_Term) ? (string) $wordset_term->slug : '';
    $wordset_ids = ($wordset_id > 0) ? [$wordset_id] : [];

    $request_cache_key = md5(wp_json_encode([
        'term_id' => $term_id,
        'term_slug' => (string) $term->slug,
        'version' => $category_version,
        'wordset_id' => $wordset_id,
        'wordset_slug' => $wordset_slug,
        'user_id' => (int) get_current_user_id(),
    ]));
    if (array_key_exists($request_cache_key, $request_cache)) {
        return is_array($request_cache[$request_cache_key]) ? $request_cache[$request_cache_key] : null;
    }

    $current_config = ll_tools_get_category_quiz_config($term);
    $prompt_type = isset($current_config['prompt_type']) ? (string) $current_config['prompt_type'] : 'audio';
    $current_option_type = isset($current_config['option_type']) ? (string) $current_config['option_type'] : 'image';

    if (
        $term->slug === 'uncategorized'
        || !ll_tools_quiz_prompt_type_has_audio($prompt_type)
        || !in_array($current_option_type, ['image', 'text_translation', 'text_title'], true)
    ) {
        $request_cache[$request_cache_key] = null;
        return null;
    }

    $published_count = ll_tools_get_category_published_word_count($term, $wordset_ids);
    if ($published_count <= 0) {
        $request_cache[$request_cache_key] = null;
        return null;
    }

    $option_counts = ll_tools_get_audio_prompt_category_option_counts($term, $wordset_ids);
    $current_count = isset($option_counts[$current_option_type])
        ? max(0, (int) $option_counts[$current_option_type])
        : ll_get_words_by_category_count(
            $term->name,
            $current_option_type,
            $wordset_ids,
            array_merge($current_config, ['__skip_quiz_config_merge' => true])
        );
    $mismatch_count = max(0, $published_count - $current_count);
    if ($mismatch_count <= 0) {
        $request_cache[$request_cache_key] = null;
        return null;
    }

    $recommended_option_type = $current_option_type;
    $recommended_count = $current_count;
    foreach ($option_counts as $option_type => $count) {
        $count = max(0, (int) $count);
        if ($count > $recommended_count) {
            $recommended_option_type = (string) $option_type;
            $recommended_count = $count;
        }
    }

    $default_option_type = ll_tools_default_option_type_for_category($term, LL_TOOLS_MIN_WORDS_PER_QUIZ, $wordset_ids);
    if (
        in_array($default_option_type, ['image', 'text_translation', 'text_title'], true)
        && array_key_exists($default_option_type, $option_counts)
        && max(0, (int) $option_counts[$default_option_type]) === $recommended_count
    ) {
        $recommended_option_type = $default_option_type;
    }

    $recommended_config = $current_config;
    $recommended_config['option_type'] = $recommended_option_type;
    $recommended_config['use_titles'] = ($recommended_option_type === 'text_title');

    $settings_url = get_edit_term_link($term_id, 'word-category', 'words');
    if (!is_string($settings_url) || $settings_url === '') {
        $settings_url = add_query_arg([
            'taxonomy' => 'word-category',
            'tag_ID' => $term_id,
            'post_type' => 'words',
        ], admin_url('term.php'));
    }

    $words_url_args = [
        'post_type' => 'words',
        'word_category' => $term_id,
    ];
    if ($wordset_slug !== '') {
        $words_url_args['wordset'] = $wordset_slug;
    }
    $words_url = add_query_arg($words_url_args, admin_url('edit.php'));

    $request_cache[$request_cache_key] = [
        'term_id' => $term_id,
        'category_name' => ll_tools_get_category_display_name($term),
        'wordset_id' => $wordset_id,
        'wordset_slug' => $wordset_slug,
        'wordset_name' => ($wordset_term instanceof WP_Term) ? $wordset_term->name : '',
        'published_count' => (int) $published_count,
        'mismatch_count' => (int) $mismatch_count,
        'current_config' => $current_config,
        'current_count' => (int) $current_count,
        'current_label' => ll_tools_get_category_quiz_presentation_label($current_config),
        'recommended_config' => $recommended_config,
        'recommended_count' => (int) $recommended_count,
        'recommended_label' => ll_tools_get_category_quiz_presentation_label($recommended_config),
        'recommended_changes_presentation' => ($recommended_option_type !== $current_option_type) && ($recommended_count > $current_count),
        'settings_url' => $settings_url,
        'words_url' => $words_url,
    ];

    return $request_cache[$request_cache_key];
}

/**
 * Resolve the active wordset context for the current admin screen when the
 * mismatch notice is rendered.
 *
 * Falls back to a single mismatching wordset for the category when the
 * current screen itself does not already provide one.
 *
 * @param int|WP_Term|null $term Category term or term ID.
 */
function ll_tools_get_category_quiz_presentation_notice_wordset_for_admin_screen($term = null): ?WP_Term {
    if (!ll_tools_user_can_view_admin_notices()) {
        return null;
    }

    $category_term = null;
    if ($term !== null) {
        $category_term = ($term instanceof WP_Term) ? $term : get_term($term, 'word-category');
        if (!($category_term instanceof WP_Term) || is_wp_error($category_term) || $category_term->taxonomy !== 'word-category') {
            $category_term = null;
        }
    }

    if (isset($_GET['wordset'])) {
        $wordset_term = ll_tools_resolve_wordset_term(wp_unslash((string) $_GET['wordset']));
        if ($wordset_term instanceof WP_Term) {
            return $wordset_term;
        }
    }

    global $pagenow;
    if (is_string($pagenow) && $pagenow === 'post.php') {
        $post_id = isset($_GET['post'])
            ? absint(wp_unslash((string) $_GET['post']))
            : (isset($_POST['post_ID']) ? absint(wp_unslash((string) $_POST['post_ID'])) : 0);
        if ($post_id > 0) {
            $post = get_post($post_id);
            if ($post instanceof WP_Post && $post->post_type === 'words') {
                $wordset_terms = wp_get_post_terms($post_id, 'wordset', ['fields' => 'all']);
                if (!is_wp_error($wordset_terms) && count((array) $wordset_terms) === 1) {
                    $post_wordset_term = reset($wordset_terms);
                    if ($post_wordset_term instanceof WP_Term) {
                        return $post_wordset_term;
                    }
                }
            }
        }
    }

    if ($category_term instanceof WP_Term) {
        return ll_tools_get_category_quiz_presentation_single_mismatch_wordset_term($category_term);
    }

    return null;
}

/**
 * Resolve category IDs that should display the quiz-presentation mismatch
 * notice for the current admin page.
 *
 * @return int[]
 */
function ll_tools_get_category_quiz_presentation_notice_term_ids_for_admin_screen(): array {
    if (!ll_tools_user_can_view_admin_notices()) {
        return [];
    }

    global $pagenow;
    $page = is_string($pagenow) ? $pagenow : '';
    $term_ids = [];

    if ($page === 'term.php') {
        $taxonomy = isset($_GET['taxonomy']) ? sanitize_key(wp_unslash((string) $_GET['taxonomy'])) : '';
        if ($taxonomy === 'word-category') {
            $term_id = isset($_GET['tag_ID']) ? absint(wp_unslash((string) $_GET['tag_ID'])) : 0;
            if ($term_id > 0) {
                $term_ids[] = $term_id;
            }
        }
    } elseif ($page === 'edit.php') {
        $post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash((string) $_GET['post_type'])) : 'post';
        if ($post_type === 'words') {
            $category_refs = [];
            foreach (['word-category', 'word_category'] as $query_key) {
                if (!isset($_GET[$query_key])) {
                    continue;
                }

                $query_value = trim((string) wp_unslash($_GET[$query_key]));
                if ($query_value === '') {
                    continue;
                }

                $category_refs[] = $query_value;
            }

            foreach ($category_refs as $category_ref_raw) {
                $term = false;
                if (ctype_digit($category_ref_raw)) {
                    $term = get_term((int) $category_ref_raw, 'word-category');
                }

                if (!($term instanceof WP_Term)) {
                    $category_slug = sanitize_title($category_ref_raw);
                    if ($category_slug !== '') {
                        $term = get_term_by('slug', $category_slug, 'word-category');
                    }
                }

                if ($term instanceof WP_Term) {
                    $term_ids[] = (int) $term->term_id;
                }
            }
        }
    } elseif ($page === 'post.php') {
        $post_id = isset($_GET['post'])
            ? absint(wp_unslash((string) $_GET['post']))
            : (isset($_POST['post_ID']) ? absint(wp_unslash((string) $_POST['post_ID'])) : 0);

        if ($post_id > 0) {
            $post = get_post($post_id);
            if ($post instanceof WP_Post && $post->post_type === 'words') {
                $post_term_ids = wp_get_post_terms($post_id, 'word-category', ['fields' => 'ids']);
                if (!is_wp_error($post_term_ids)) {
                    $term_ids = array_merge($term_ids, array_map('intval', (array) $post_term_ids));
                }
            }
        }
    }

    $term_ids = array_values(array_unique(array_filter(array_map('intval', $term_ids), static function (int $term_id): bool {
        return $term_id > 0;
    })));

    return $term_ids;
}

function ll_tools_render_category_quiz_presentation_mismatch_notice(): void {
    $term_ids = ll_tools_get_category_quiz_presentation_notice_term_ids_for_admin_screen();
    if (empty($term_ids)) {
        return;
    }

    foreach ($term_ids as $term_id) {
        $wordset_term = ll_tools_get_category_quiz_presentation_notice_wordset_for_admin_screen($term_id);
        $notice = ll_tools_get_category_quiz_presentation_mismatch_data($term_id, [
            'wordset' => $wordset_term,
        ]);
        if (!is_array($notice)) {
            continue;
        }

        $mismatch_count = max(0, (int) ($notice['mismatch_count'] ?? 0));
        $current_count = max(0, (int) ($notice['current_count'] ?? 0));
        $published_count = max($current_count, (int) ($notice['published_count'] ?? 0));

        $message = sprintf(
            __('Category "%1$s" is set to %2$s, so %3$d of %4$d published words currently appear for learners.', 'll-tools-text-domain'),
            (string) ($notice['category_name'] ?? ''),
            (string) ($notice['current_label'] ?? ''),
            $current_count,
            $published_count
        );
        $message .= ' ';
        $message .= sprintf(
            _n(
                '%d published word does not match this presentation and will not appear for learners on lesson or quiz pages.',
                '%d published words do not match this presentation and will not appear for learners on lesson or quiz pages.',
                $mismatch_count,
                'll-tools-text-domain'
            ),
            $mismatch_count
        );
        if (!empty($notice['recommended_changes_presentation'])) {
            $message .= ' ';
            $message .= sprintf(
                __('Changing this category to %1$s would include %2$d of %3$d published words instead.', 'll-tools-text-domain'),
                (string) ($notice['recommended_label'] ?? ''),
                max(0, (int) ($notice['recommended_count'] ?? 0)),
                $published_count
            );
        }
        $actions = sprintf(
            __('Either <a href="%1$s">change this category\'s quiz presentation</a> or <a href="%2$s">edit the words in this category</a> so they match the current presentation.', 'll-tools-text-domain'),
            esc_url((string) ($notice['settings_url'] ?? '')),
            esc_url((string) ($notice['words_url'] ?? ''))
        );

        echo '<div class="notice notice-warning"><p>' . esc_html($message) . ' ' . wp_kses_post($actions) . '</p></div>';
    }
}
add_action('admin_notices', 'll_tools_render_category_quiz_presentation_mismatch_notice');

/**
 * Resolve a stored audio path/URL to a browser-safe URL for the current site origin.
 *
 * Handles legacy absolute URLs that still point to old local hosts/ports (e.g. Local WP),
 * while leaving truly external URLs untouched.
 */
function ll_tools_resolve_audio_file_url($audio_path): string {
    $audio_path = trim((string) $audio_path);
    if ($audio_path === '') {
        return '';
    }

    if (strpos($audio_path, '//') === 0) {
        $audio_path = (is_ssl() ? 'https:' : 'http:') . $audio_path;
    }

    $resolved_cache =& ll_tools_site_request_cache(__FUNCTION__);
    if (isset($resolved_cache[$audio_path])) {
        return $resolved_cache[$audio_path];
    }

    // Relative path stored in meta (canonical plugin format).
    if (!preg_match('#^https?://#i', $audio_path)) {
        $resolved_cache[$audio_path] = site_url($audio_path);
        return $resolved_cache[$audio_path];
    }

    $parsed = wp_parse_url($audio_path);
    $path   = is_array($parsed) && !empty($parsed['path']) ? '/' . ltrim((string) $parsed['path'], '/') : '';
    if ($path === '') {
        $resolved_cache[$audio_path] = $audio_path;
        return $resolved_cache[$audio_path];
    }

    $home = wp_parse_url(home_url('/'));
    if (!is_array($home) || empty($home['host'])) {
        $resolved_cache[$audio_path] = $audio_path;
        return $resolved_cache[$audio_path];
    }

    $url_host = strtolower((string) ($parsed['host'] ?? ''));
    $home_host = strtolower((string) $home['host']);
    $url_scheme = strtolower((string) ($parsed['scheme'] ?? 'http'));
    $home_scheme = strtolower((string) ($home['scheme'] ?? 'http'));
    $url_port = isset($parsed['port']) ? (int) $parsed['port'] : (($url_scheme === 'https') ? 443 : 80);
    $home_port = isset($home['port']) ? (int) $home['port'] : (($home_scheme === 'https') ? 443 : 80);

    if ($url_host !== '' && $url_host === $home_host && $url_port === $home_port && $url_scheme === $home_scheme) {
        $resolved_cache[$audio_path] = $audio_path;
        return $resolved_cache[$audio_path];
    }

    // If the path maps to a local file, force current-site origin to avoid cross-origin media requests.
    $local_path = ABSPATH . ltrim($path, '/');
    if (file_exists($local_path) && is_readable($local_path)) {
        $resolved_cache[$audio_path] = home_url($path);
        return $resolved_cache[$audio_path];
    }

    $is_legacy_local_host = in_array($url_host, ['localhost', '127.0.0.1', '::1'], true)
        || substr($url_host, -6) === '.local'
        || substr($url_host, -5) === '.test'
        || substr($url_host, -10) === '.localhost';

    // Fallback: rewrite old local-dev uploads URLs, but leave live/CDN media origins alone.
    $uploads = wp_get_upload_dir();
    if ($is_legacy_local_host && empty($uploads['error']) && !empty($uploads['baseurl'])) {
        $uploads_base_path = (string) wp_parse_url($uploads['baseurl'], PHP_URL_PATH);
        if ($uploads_base_path !== '' && strpos($path, $uploads_base_path) === 0) {
            $relative = ltrim(substr($path, strlen($uploads_base_path)), '/');
            $resolved_cache[$audio_path] = trailingslashit($uploads['baseurl']) . $relative;
            return $resolved_cache[$audio_path];
        }
    }

    $resolved_cache[$audio_path] = $audio_path;
    return $resolved_cache[$audio_path];
}

/**
 * Resolve a stored image URL to a browser-safe URL for the current site origin.
 *
 * Handles cached absolute URLs that point to an old host/port and keeps
 * query arguments for masked image proxy links intact.
 */
function ll_tools_resolve_image_file_url($image_url): string {
    $image_url = trim((string) $image_url);
    if ($image_url === '') {
        return '';
    }

    if (strpos($image_url, '//') === 0) {
        $image_url = (is_ssl() ? 'https:' : 'http:') . $image_url;
    }

    $resolved_cache =& ll_tools_site_request_cache(__FUNCTION__);
    if (isset($resolved_cache[$image_url])) {
        return $resolved_cache[$image_url];
    }

    // Already relative; keep it as-is.
    if (!preg_match('#^https?://#i', $image_url)) {
        $resolved_cache[$image_url] = $image_url;
        return $resolved_cache[$image_url];
    }

    $parsed = wp_parse_url($image_url);
    $path   = is_array($parsed) && !empty($parsed['path']) ? '/' . ltrim((string) $parsed['path'], '/') : '';
    if ($path === '') {
        $resolved_cache[$image_url] = $image_url;
        return $resolved_cache[$image_url];
    }

    $query = (is_array($parsed) && isset($parsed['query'])) ? (string) $parsed['query'] : '';
    $fragment = (is_array($parsed) && isset($parsed['fragment'])) ? (string) $parsed['fragment'] : '';
    $append_query_fragment = static function (string $base_url) use ($query, $fragment): string {
        if ($query !== '') {
            $base_url .= (strpos($base_url, '?') === false ? '?' : '&') . $query;
        }
        if ($fragment !== '') {
            $base_url .= '#' . $fragment;
        }
        return $base_url;
    };

    $query_args = [];
    if ($query !== '') {
        wp_parse_str($query, $query_args);
    }
    $is_masked_proxy = isset($query_args['lltools-img'], $query_args['lltools-size'], $query_args['lltools-sig']);
    if ($is_masked_proxy) {
        $use_masked_proxy = function_exists('ll_tools_should_use_masked_image_proxy')
            ? ll_tools_should_use_masked_image_proxy()
            : true;
        if (!$use_masked_proxy) {
            $attachment_id = absint($query_args['lltools-img']);
            $proxy_size = isset($query_args['lltools-size'])
                ? sanitize_key((string) $query_args['lltools-size'])
                : 'full';
            if ($proxy_size === '') {
                $proxy_size = 'full';
            }
            if ($attachment_id > 0) {
                $direct_url = wp_get_attachment_image_url($attachment_id, $proxy_size);
                if (!empty($direct_url)) {
                    $resolved_cache[$image_url] = (string) $direct_url;
                    return $resolved_cache[$image_url];
                }
            }
        }
    }

    $home = wp_parse_url(home_url('/'));
    if (!is_array($home) || empty($home['host'])) {
        $resolved_cache[$image_url] = $image_url;
        return $resolved_cache[$image_url];
    }

    $url_host = strtolower((string) ($parsed['host'] ?? ''));
    $home_host = strtolower((string) $home['host']);
    $url_scheme = strtolower((string) ($parsed['scheme'] ?? 'http'));
    $home_scheme = strtolower((string) ($home['scheme'] ?? 'http'));
    $url_port = isset($parsed['port']) ? (int) $parsed['port'] : (($url_scheme === 'https') ? 443 : 80);
    $home_port = isset($home['port']) ? (int) $home['port'] : (($home_scheme === 'https') ? 443 : 80);

    if ($url_host !== '' && $url_host === $home_host && $url_port === $home_port && $url_scheme === $home_scheme) {
        $resolved_cache[$image_url] = $image_url;
        return $resolved_cache[$image_url];
    }
    if ($is_masked_proxy) {
        $resolved_cache[$image_url] = $append_query_fragment(home_url($path));
        return $resolved_cache[$image_url];
    }

    // If the path maps to a local file, force current-site origin.
    $local_path = ABSPATH . ltrim($path, '/');
    if (is_file($local_path) && is_readable($local_path)) {
        $resolved_cache[$image_url] = $append_query_fragment(home_url($path));
        return $resolved_cache[$image_url];
    }

    // Fallback: if the URL path is under uploads, prefer current uploads origin.
    $uploads = wp_get_upload_dir();
    if (empty($uploads['error']) && !empty($uploads['baseurl'])) {
        $uploads_base_path = (string) wp_parse_url($uploads['baseurl'], PHP_URL_PATH);
        if ($uploads_base_path !== '' && strpos($path, $uploads_base_path) === 0) {
            $relative = ltrim(substr($path, strlen($uploads_base_path)), '/');
            $rebased = trailingslashit((string) $uploads['baseurl']) . $relative;
            $resolved_cache[$image_url] = $append_query_fragment($rebased);
            return $resolved_cache[$image_url];
        }
    }

    $resolved_cache[$image_url] = $image_url;
    return $resolved_cache[$image_url];
}

/**
 * Normalize media URLs in cached word payload rows.
 *
 * @param array $rows Array of quiz word rows.
 * @return array
 */
function ll_tools_normalize_words_audio_urls(array $rows): array {
    foreach ($rows as $idx => $row) {
        if (!is_array($row)) {
            continue;
        }

        if (!empty($row['audio'])) {
            $rows[$idx]['audio'] = ll_tools_resolve_audio_file_url($row['audio']);
        }

        if (!empty($row['prompt_audio'])) {
            $rows[$idx]['prompt_audio'] = ll_tools_resolve_audio_file_url($row['prompt_audio']);
        }

        if (!empty($row['audio_files']) && is_array($row['audio_files'])) {
            foreach ($row['audio_files'] as $aidx => $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $url = isset($entry['url']) ? (string) $entry['url'] : '';
                if ($url === '') {
                    continue;
                }
                $rows[$idx]['audio_files'][$aidx]['url'] = ll_tools_resolve_audio_file_url($url);
            }
        }

        if (!empty($row['image'])) {
            $rows[$idx]['image'] = ll_tools_resolve_image_file_url($row['image']);
        }
    }

    return $rows;
}

function ll_tools_get_word_post_titles_map(array $word_ids, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $word_ids = array_values(array_filter(array_map('intval', $word_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($word_ids)) {
        return [];
    }

    sort($word_ids, SORT_NUMERIC);

    $map = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $sql = $wpdb->prepare(
            "SELECT ID, post_title FROM {$wpdb->posts} WHERE ID IN ({$placeholders})",
            $chunk
        );
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if ($wpdb->last_error !== '') {
            $complete = false;
            continue;
        }
        foreach ((array) $rows as $row) {
            $post_id = isset($row['ID']) ? (int) $row['ID'] : 0;
            if ($post_id <= 0) {
                continue;
            }
            $map[$post_id] = (string) ($row['post_title'] ?? '');
        }
    }

    return $map;
}

function ll_tools_get_word_audio_presence_map(array $word_ids, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $word_ids = array_values(array_filter(array_map('intval', $word_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($word_ids)) {
        return [];
    }

    sort($word_ids, SORT_NUMERIC);

    $map = [];
    foreach (array_chunk(array_values(array_unique($word_ids)), 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $sql = $wpdb->prepare(
            "
            SELECT p.post_parent
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm
                ON pm.post_id = p.ID
               AND pm.meta_key = %s
               AND pm.meta_value <> ''
            WHERE p.post_type = %s
              AND p.post_status = %s
              AND p.post_parent IN ({$placeholders})
            GROUP BY p.post_parent
            ",
            array_merge(['audio_file_path', 'word_audio', 'publish'], $chunk)
        );
        $wpdb->last_error = '';
        $rows = $wpdb->get_col($sql);
        if ($wpdb->last_error !== '') {
            $complete = false;
            continue;
        }
        foreach ((array) $rows as $parent_id) {
            $parent_id = (int) $parent_id;
            if ($parent_id > 0) {
                $map[$parent_id] = true;
            }
        }
    }

    return $map;
}

function ll_tools_get_word_effective_image_presence_map(array $word_ids, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $word_ids = array_values(array_filter(array_map('intval', $word_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($word_ids)) {
        return [];
    }

    $word_ids = array_values(array_unique($word_ids));
    sort($word_ids, SORT_NUMERIC);

    $map = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));

        $word_thumbnail_sql = $wpdb->prepare(
            "
            SELECT pm.post_id
            FROM {$wpdb->postmeta} pm
            WHERE pm.meta_key = %s
              AND pm.meta_value <> ''
              AND CAST(pm.meta_value AS UNSIGNED) > 0
              AND pm.post_id IN ({$placeholders})
            GROUP BY pm.post_id
            ",
            array_merge(['_thumbnail_id'], $chunk)
        );
        $wpdb->last_error = '';
        $thumbnail_word_ids = $wpdb->get_col($word_thumbnail_sql);
        $complete = $complete && $wpdb->last_error === '';
        foreach ((array) $thumbnail_word_ids as $word_id_raw) {
            $word_id = (int) $word_id_raw;
            if ($word_id > 0) {
                $map[$word_id] = true;
            }
        }

        $linked_image_sql = $wpdb->prepare(
            "
            SELECT linked.post_id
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
            GROUP BY linked.post_id
            ",
            array_merge(['word_images', '_thumbnail_id', '_ll_autopicked_image_id'], $chunk)
        );
        $wpdb->last_error = '';
        $linked_word_ids = $wpdb->get_col($linked_image_sql);
        $complete = $complete && $wpdb->last_error === '';
        foreach ((array) $linked_word_ids as $word_id_raw) {
            $word_id = (int) $word_id_raw;
            if ($word_id > 0) {
                $map[$word_id] = true;
            }
        }
    }

    if (function_exists('ll_tools_get_effective_word_image_attachment_id_for_word')) {
        $legacy_candidates = array_values(array_filter($word_ids, static function (int $word_id) use ($map): bool {
            return empty($map[$word_id]);
        }));
        $legacy_limit = max(0, min(500, (int) apply_filters(
            'll_tools_quiz_legacy_image_lookup_limit',
            100,
            count($legacy_candidates)
        )));
        foreach (array_slice($legacy_candidates, 0, $legacy_limit) as $word_id) {
            $wpdb->last_error = '';
            if ((int) ll_tools_get_effective_word_image_attachment_id_for_word($word_id, true) > 0) {
                $map[$word_id] = true;
            }
            $complete = $complete && $wpdb->last_error === '';
        }
        // Legacy image discovery can issue taxonomy/title scans per word. Keep
        // interactive count paths bounded; an oversized unresolved legacy set
        // is deliberately incomplete so it cannot poison a durable zero.
        if (count($legacy_candidates) > $legacy_limit) {
            $complete = false;
        }
    }

    return $map;
}

function ll_tools_get_object_term_ids_map(array $object_ids, string $taxonomy, ?bool &$complete = null, bool $raw = false): array {
    $complete = true;
    $object_ids = array_values(array_filter(array_map('intval', $object_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($object_ids) || $taxonomy === '') {
        return [];
    }

    sort($object_ids, SORT_NUMERIC);

    global $wpdb;
    $map = [];
    foreach (array_chunk(array_values(array_unique($object_ids)), 500) as $chunk) {
        $wpdb->last_error = '';
        $terms = wp_get_object_terms($chunk, $taxonomy, [
            'fields' => 'all_with_object_id',
            'orderby' => 'none',
            'suppress_filter' => $raw,
        ]);
        if (is_wp_error($terms) || $wpdb->last_error !== '') {
            $complete = false;
            continue;
        }
        foreach ((array) $terms as $term) {
            $object_id = isset($term->object_id) ? (int) $term->object_id : 0;
            $term_id = isset($term->term_id) ? (int) $term->term_id : 0;
            if ($object_id <= 0 || $term_id <= 0) {
                continue;
            }
            if (!isset($map[$object_id])) {
                $map[$object_id] = [];
            }
            $map[$object_id][] = $term_id;
        }
    }

    foreach ($map as $object_id => $term_ids) {
        $normalized = array_values(array_unique(array_map('intval', (array) $term_ids)));
        sort($normalized, SORT_NUMERIC);
        $map[$object_id] = $normalized;
    }

    return $map;
}

function ll_tools_get_object_term_slugs_map(array $object_ids, string $taxonomy, ?bool &$complete = null): array {
    $complete = true;
    $object_ids = array_values(array_filter(array_map('intval', $object_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($object_ids) || $taxonomy === '') {
        return [];
    }

    sort($object_ids, SORT_NUMERIC);

    global $wpdb;
    $map = [];
    foreach (array_chunk(array_values(array_unique($object_ids)), 500) as $chunk) {
        $wpdb->last_error = '';
        $terms = wp_get_object_terms($chunk, $taxonomy, [
            'fields' => 'all_with_object_id',
            'orderby' => 'none',
        ]);
        if (is_wp_error($terms) || $wpdb->last_error !== '') {
            $complete = false;
            continue;
        }
        foreach ((array) $terms as $term) {
            $object_id = isset($term->object_id) ? (int) $term->object_id : 0;
            $slug = isset($term->slug) ? sanitize_key((string) $term->slug) : '';
            if ($object_id <= 0 || $slug === '') {
                continue;
            }
            if (!isset($map[$object_id])) {
                $map[$object_id] = [];
            }
            $map[$object_id][] = $slug;
        }
    }

    foreach ($map as $object_id => $slugs) {
        $normalized = array_values(array_unique(array_filter(array_map('sanitize_key', (array) $slugs))));
        sort($normalized, SORT_STRING);
        $map[$object_id] = $normalized;
    }

    return $map;
}

function ll_tools_get_object_term_names_map(array $object_ids, string $taxonomy, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $object_ids = array_values(array_filter(array_map('intval', $object_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($object_ids) || $taxonomy === '') {
        return [];
    }

    sort($object_ids, SORT_NUMERIC);

    $map = [];
    foreach (array_chunk(array_values(array_unique($object_ids)), 500) as $chunk) {
        $wpdb->last_error = '';
        $terms = wp_get_object_terms($chunk, $taxonomy, [
            'fields' => 'all_with_object_id',
            'orderby' => 'name',
            'order' => 'ASC',
        ]);
        if (is_wp_error($terms) || $wpdb->last_error !== '') {
            $complete = false;
            continue;
        }
        foreach ((array) $terms as $term) {
            $object_id = isset($term->object_id) ? (int) $term->object_id : 0;
            $name = isset($term->name) ? html_entity_decode((string) $term->name, ENT_QUOTES, 'UTF-8') : '';
            if ($object_id <= 0 || $name === '') {
                continue;
            }
            if (!isset($map[$object_id])) {
                $map[$object_id] = [];
            }
            $map[$object_id][] = $name;
        }
    }

    foreach ($map as $object_id => $names) {
        $map[$object_id] = array_values(array_unique(array_map('strval', (array) $names)));
    }

    return $map;
}

function ll_tools_get_word_primary_category_option_type_map(array $word_ids): array {
    $word_ids = array_values(array_filter(array_map('intval', $word_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($word_ids)) {
        return [];
    }

    sort($word_ids, SORT_NUMERIC);

    $terms = wp_get_object_terms($word_ids, 'word-category', [
        'fields' => 'all_with_object_id',
        'orderby' => 'name',
        'order' => 'ASC',
    ]);
    if (is_wp_error($terms) || empty($terms)) {
        return [];
    }

    $map = [];
    foreach ($terms as $term) {
        $object_id = isset($term->object_id) ? (int) $term->object_id : 0;
        if ($object_id <= 0 || isset($map[$object_id])) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : [];
        $map[$object_id] = sanitize_key((string) ($config['option_type'] ?? ''));
    }

    return $map;
}

function ll_tools_get_word_display_text_map(
    array $word_ids,
    ?bool $store_in_title_override = null,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $word_ids = array_values(array_filter(array_map('intval', $word_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($word_ids)) {
        return [];
    }

    sort($word_ids, SORT_NUMERIC);

    $wordset_terms_complete = true;
    $wordset_ids_by_word = ll_tools_get_object_term_ids_map(
        $word_ids,
        'wordset',
        $wordset_terms_complete
    );
    $complete = $complete && $wordset_terms_complete;
    $store_in_title_cache = [];
    $map = [];

    foreach ($word_ids as $word_id) {
        $wordset_ids_for_word = isset($wordset_ids_by_word[$word_id]) && is_array($wordset_ids_by_word[$word_id])
            ? $wordset_ids_by_word[$word_id]
            : [];
        $role_cache_key = empty($wordset_ids_for_word)
            ? '__legacy__'
            : implode(',', array_map('intval', $wordset_ids_for_word));

        $wpdb->last_error = '';
        if (!array_key_exists($role_cache_key, $store_in_title_cache)) {
            if (function_exists('ll_tools_get_wordset_title_language_role')) {
                $store_in_title_cache[$role_cache_key] = (ll_tools_get_wordset_title_language_role($wordset_ids_for_word) === 'target');
            } else {
                $store_in_title_cache[$role_cache_key] = (sanitize_key((string) get_option('ll_word_title_language_role', 'target')) === 'target');
            }
        }

        $store_in_title = $store_in_title_override !== null
            ? $store_in_title_override
            : (bool) $store_in_title_cache[$role_cache_key];
        $display = function_exists('ll_tools_get_word_text_parts')
            ? ll_tools_get_word_text_parts($word_id, null, true, $wordset_ids_for_word)
            : [];
        $raw_post_title = (string) ($display['raw_title'] ?? get_the_title($word_id));
        $complete = $complete && $wpdb->last_error === '';

        $map[$word_id] = [
            'raw_title' => $raw_post_title,
            'word_text' => (string) ($display['word_text'] ?? $raw_post_title),
            'translation_text' => (string) ($display['translation_text'] ?? ''),
            'store_in_title' => $store_in_title,
        ];
    }

    return $map;
}

/**
 * Return quiz-renderable item IDs for a category/config without hydrating full
 * word rows, audio rows, or image URLs.
 *
 * IDs match the row IDs returned by ll_get_words_by_category(): primary word
 * IDs, prompt-card IDs when prompt cards are renderable, and specific wrong
 * answer support word IDs when those support rows would be included.
 *
 * @return int[]
 */
function ll_tools_get_renderable_category_item_ids($categoryName, $displayMode = 'image', $wordset_id = null, $quiz_config = [], ?bool &$complete = null): array {
    $complete = true;
    $sources_complete = true;
    $category_context = ll_tools_get_word_category_query_context($categoryName);
    $wordset_terms = [];
    $requested_wordset_terms = [];
    if (!empty($wordset_id)) {
        $wordset_terms = is_array($wordset_id) ? array_map('intval', $wordset_id) : [(int) $wordset_id];
        $wordset_terms = array_values(array_filter($wordset_terms, static function ($id): bool {
            return $id > 0;
        }));
        $requested_wordset_terms = $wordset_terms;
        if (function_exists('ll_tools_filter_viewable_wordset_ids')) {
            $visibility_complete = true;
            $wordset_terms = ll_tools_filter_viewable_wordset_ids(
                $wordset_terms,
                (int) get_current_user_id(),
                $visibility_complete
            );
            if (!$visibility_complete) {
                $complete = false;
                return [];
            }
        }
        if (!empty($requested_wordset_terms) && empty($wordset_terms)) {
            return [];
        }
    }

    $category_context = ll_tools_remap_word_category_query_context_for_wordset($category_context, $wordset_terms);
    $term = $category_context['term'];
    if ($term instanceof WP_Term && function_exists('ll_tools_user_can_view_category')) {
        $visibility_complete = true;
        $can_view_category = ll_tools_user_can_view_category($term, 0, $visibility_complete);
        if (!$visibility_complete) {
            $complete = false;
            return [];
        }
        if (!$can_view_category) {
            return [];
        }
    }

    $config = $quiz_config;
    $skip_merge = !empty($quiz_config['__skip_quiz_config_merge']);
    if ($term instanceof WP_Term && !$skip_merge) {
        $config_complete = true;
        $stored_config = ll_tools_get_category_quiz_config($term, $config_complete);
        if (!$config_complete) {
            $complete = false;
            return [];
        }
        $config = array_merge($stored_config, (array) $quiz_config);
    }
    $presentation_complete = true;
    $config = ll_tools_apply_wordset_quiz_presentation_overrides(
        $config,
        $wordset_terms,
        $presentation_complete
    );
    if (!$presentation_complete) {
        $complete = false;
        return [];
    }

    $use_titles  = !empty($config['use_titles']);
    $store_in_title_override = $use_titles ? true : null;
    $prompt_type = isset($config['prompt_type']) ? (string) $config['prompt_type'] : 'audio';
    $option_type = isset($config['option_type']) ? (string) $config['option_type'] : $displayMode;
    $require_audio = ll_tools_quiz_requires_audio(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type);
    $option_requires_audio = in_array($option_type, ['audio', 'text_audio'], true);
    $prompt_text_type = ll_tools_get_quiz_prompt_text_type($prompt_type, $use_titles);
    $require_prompt_image = ll_tools_quiz_prompt_type_has_image($prompt_type);
    $require_option_image = ll_tools_quiz_option_type_has_image($option_type);
    $term_id = (int) ($category_context['term_id'] ?? 0);
    $cache_flags = [
        'require_audio'        => $require_audio,
        'require_prompt_image' => $require_prompt_image,
        'require_option_image' => $require_option_image,
        'use_titles'           => $use_titles,
        'term_slug'            => (string) ($category_context['slug'] ?? ''),
        'text_label_schema'    => 8,
        'prompt_card_schema'   => 5,
        'wordset_sign_language_mode' => !empty($config['sign_language_mode']),
        'image_animation_meta' => true,
        'masked_image_url'     => function_exists('ll_tools_should_use_masked_image_proxy')
            ? ll_tools_should_use_masked_image_proxy()
            : true,
        'include_pos'          => true,
        'include_gender'       => true,
        'include_plurality'    => true,
        'source_complete_schema' => 2,
    ];

    $rows_cache_key = ll_tools_get_words_cache_key($term_id, $wordset_terms, $prompt_type, $option_type, $cache_flags);
    $ids_cache_key = 'll_wc_item_ids_' . md5($rows_cache_key . '|v1');
    $ids_cache_group = 'll_tools_words_ids';
    $cache_ttl = 6 * HOUR_IN_SECONDS;

    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);
    if (array_key_exists($ids_cache_key, $request_cache)) {
        return $request_cache[$ids_cache_key];
    }

    $cached_ids = wp_cache_get($ids_cache_key, $ids_cache_group);
    if ($cached_ids === false) {
        $cached_ids = get_transient($ids_cache_key);
    }
    if (
        is_array($cached_ids)
        && isset($cached_ids['__ll_words_item_ids_cache_format'])
        && (int) $cached_ids['__ll_words_item_ids_cache_format'] === 1
        && isset($cached_ids['ids'])
        && is_array($cached_ids['ids'])
    ) {
        $ids = array_values(array_filter(array_map('intval', $cached_ids['ids']), static function (int $id): bool {
            return $id > 0;
        }));
        $request_cache[$ids_cache_key] = $ids;
        return $ids;
    }

    $store_ids = static function (array $ids) use (&$request_cache, $ids_cache_key, $ids_cache_group, $cache_ttl, &$sources_complete, &$complete): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function (int $id): bool {
            return $id > 0;
        })));
        $complete = $sources_complete;
        if (!$sources_complete) {
            return $ids;
        }
        $payload = [
            '__ll_words_item_ids_cache_format' => 1,
            'ids' => $ids,
        ];
        $request_cache[$ids_cache_key] = $ids;
        wp_cache_set($ids_cache_key, $payload, $ids_cache_group, $cache_ttl);
        set_transient($ids_cache_key, $payload, $cache_ttl);
        return $ids;
    };

    $ids_from_rows = static function (array $rows) use ($require_audio, $option_requires_audio): array {
        $ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            if ($id <= 0) {
                continue;
            }

            $is_wrong_only = false;
            if (array_key_exists('is_specific_wrong_answer_only', $row)) {
                $raw_flag = $row['is_specific_wrong_answer_only'];
                if (is_bool($raw_flag)) {
                    $is_wrong_only = $raw_flag;
                } elseif (is_numeric($raw_flag)) {
                    $is_wrong_only = ((int) $raw_flag) > 0;
                } else {
                    $normalized_flag = strtolower(trim((string) $raw_flag));
                    $is_wrong_only = in_array($normalized_flag, ['1', 'true', 'yes', 'on'], true);
                }
            }
            if ($is_wrong_only) {
                $has_audio = !empty($row['has_audio']);
                if ($require_audio && !$option_requires_audio && !$has_audio) {
                    $ids[] = $id;
                }
                continue;
            }

            $is_prompt_card_support_only = false;
            if (array_key_exists('is_prompt_card_support_only', $row)) {
                $raw_flag = $row['is_prompt_card_support_only'];
                if (is_bool($raw_flag)) {
                    $is_prompt_card_support_only = $raw_flag;
                } elseif (is_numeric($raw_flag)) {
                    $is_prompt_card_support_only = ((int) $raw_flag) > 0;
                } else {
                    $normalized_flag = strtolower(trim((string) $raw_flag));
                    $is_prompt_card_support_only = in_array($normalized_flag, ['1', 'true', 'yes', 'on'], true);
                }
            }
            if ($is_prompt_card_support_only) {
                continue;
            }

            $ids[] = $id;
        }

        return $ids;
    };

    $cached_rows = wp_cache_get($rows_cache_key, 'll_tools_words');
    if ($cached_rows === false) {
        $cached_rows = get_transient($rows_cache_key);
    }
    if ($cached_rows !== false) {
        if (
            is_array($cached_rows)
            && isset($cached_rows['__ll_words_cache_format'])
            && (int) $cached_rows['__ll_words_cache_format'] === 3
            && isset($cached_rows['rows'])
            && is_array($cached_rows['rows'])
        ) {
            return $store_ids($ids_from_rows($cached_rows['rows']));
        }
        wp_cache_delete($rows_cache_key, 'll_tools_words');
        delete_transient($rows_cache_key);
    }


    $args = [
        'post_type'      => 'words',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'suppress_filters' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'tax_query'      => [[
            'taxonomy' => 'word-category',
            'field'    => (string) ($category_context['query_field'] ?? 'name'),
            'terms'    => $category_context['query_terms'] ?? '',
            'include_children' => false,
        ]],
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'cache_results'  => false,
    ];

    if (!empty($wordset_terms)) {
        $args['tax_query'][] = [
            'taxonomy' => 'wordset',
            'field'    => 'term_id',
            'terms'    => $wordset_terms,
        ];
        $args['tax_query']['relation'] = 'AND';
    }

    global $wpdb;
    $wpdb->last_error = '';
    $query = new WP_Query($args);
    $sources_complete = $sources_complete && $wpdb->last_error === '';
    $primary_word_ids = array_values(array_filter(array_map('intval', (array) $query->posts), static function (int $post_id): bool {
        return $post_id > 0;
    }));
    $primary_word_lookup = array_fill_keys($primary_word_ids, true);

    $track_prompt_card_support_only = !empty($config['sign_language_mode']) && $require_prompt_image;
    $eligibility_projection = !empty($config['__eligibility_projection']);
    $prompt_cards = [];
    $prompt_card_support_word_ids = [];
    $prompt_card_support_lookup = [];
    $prompt_card_wrong_support_lookup = [];
    if (function_exists('ll_tools_get_prompt_card_reference_data_for_category_context')) {
        $include_prompt_card_audio_url = ll_tools_quiz_prompt_type_has_audio($prompt_type);
        $prompt_cards_complete = true;
        $prompt_card_reference_data = ll_tools_get_prompt_card_reference_data_for_category_context(
            $category_context,
            $wordset_terms,
            $include_prompt_card_audio_url,
            $prompt_cards_complete
        );
        $sources_complete = $sources_complete && $prompt_cards_complete;
        foreach ($prompt_card_reference_data as $card) {
            if (!is_array($card)) {
                continue;
            }

            $prompt_card_id = (int) ($card['id'] ?? 0);
            if ($prompt_card_id <= 0) {
                continue;
            }

            if (empty($card) || empty($card['correct_answer_word_id'])) {
                continue;
            }

            $card['id'] = $prompt_card_id;
            $prompt_cards[] = $card;
            $support_ids = [(int) $card['correct_answer_word_id']];
            if (!empty($card['prompt_image_word_id'])) {
                $support_ids[] = (int) $card['prompt_image_word_id'];
            }
            foreach ((array) ($card['wrong_answer_word_ids'] ?? []) as $wrong_word_id_raw) {
                $wrong_word_id = (int) $wrong_word_id_raw;
                if ($wrong_word_id > 0) {
                    $support_ids[] = $wrong_word_id;
                    if (!isset($primary_word_lookup[$wrong_word_id])) {
                        $prompt_card_wrong_support_lookup[$wrong_word_id] = true;
                    }
                }
            }

            foreach ($support_ids as $support_word_id) {
                $support_word_id = (int) $support_word_id;
                if ($support_word_id <= 0) {
                    continue;
                }
                $prompt_card_support_word_ids[] = $support_word_id;
                if ($track_prompt_card_support_only) {
                    $prompt_card_support_lookup[$support_word_id] = true;
                }
            }
        }
    }

    $all_word_ids = array_values(array_unique(array_filter(array_merge(
        $primary_word_ids,
        array_map('intval', $prompt_card_support_word_ids)
    ), static function (int $post_id): bool {
        return $post_id > 0;
    })));

    if (!empty($all_word_ids)) {
        $wpdb->last_error = '';
        update_meta_cache('post', $all_word_ids);
        $sources_complete = $sources_complete && $wpdb->last_error === '';
    }

    $requires_option_label = in_array($option_type, ['text_translation', 'text_title', 'text_audio'], true);
    $requires_prompt_label = ($prompt_text_type !== '');
    $display_text_complete = true;
    $display_text_by_word = ($requires_option_label || $requires_prompt_label)
        ? ll_tools_get_word_display_text_map($all_word_ids, $store_in_title_override, $display_text_complete)
        : [];
    $sources_complete = $sources_complete && $display_text_complete;
    $audio_complete = true;
    $has_audio_by_word = $require_audio || $option_requires_audio
        ? ll_tools_get_word_audio_presence_map($all_word_ids, $audio_complete)
        : [];
    $sources_complete = $sources_complete && $audio_complete;
    $image_complete = true;
    $has_image_by_word = $require_prompt_image || $require_option_image
        ? ll_tools_get_word_effective_image_presence_map($all_word_ids, $image_complete)
        : [];
    $sources_complete = $sources_complete && $image_complete;
    if (function_exists('ll_tools_specific_wrong_answer_owner_map_initialize_empty_if_unused')) {
        ll_tools_specific_wrong_answer_owner_map_initialize_empty_if_unused();
    }
    $wrong_answer_complete = true;
    $wrong_only_lookup = function_exists('ll_tools_get_specific_wrong_answer_only_word_lookup')
        ? ll_tools_get_specific_wrong_answer_only_word_lookup($all_word_ids, $wrong_answer_complete)
        : [];
    $sources_complete = $sources_complete && $wrong_answer_complete;

    $word_state = static function (int $word_id) use (
        $display_text_by_word,
        $has_audio_by_word,
        $has_image_by_word,
        $option_type,
        $prompt_text_type,
        $wrong_only_lookup
    ): array {
        $display_values = isset($display_text_by_word[$word_id]) && is_array($display_text_by_word[$word_id])
            ? $display_text_by_word[$word_id]
            : [];
        $raw_title = trim((string) ($display_values['raw_title'] ?? get_the_title($word_id)));
        $word_text = trim((string) ($display_values['word_text'] ?? ''));
        $translation_text = trim((string) ($display_values['translation_text'] ?? ''));

        $title = $word_text !== '' ? $word_text : $raw_title;
        $translation_label = $translation_text;
        $label = $title;
        if (ll_tools_quiz_option_type_uses_translation_label($option_type) && $translation_label !== '') {
            $label = $translation_label;
        }

        $prompt_label = $title;
        if ($prompt_text_type === 'text_translation' && $translation_label !== '') {
            $prompt_label = $translation_label;
        } elseif ($prompt_text_type === 'text_title') {
            $prompt_label = $title;
        }

        return [
            'has_audio' => !empty($has_audio_by_word[$word_id]),
            'has_image' => !empty($has_image_by_word[$word_id]),
            'label' => $label,
            'prompt_label' => $prompt_label,
            'is_specific_wrong_answer_only' => !empty($wrong_only_lookup[$word_id]),
        ];
    };

    $item_ids = [];
    foreach ($primary_word_ids as $word_id) {
        if (!empty($prompt_card_support_lookup[$word_id])) {
            continue;
        }

        $state = $word_state($word_id);
        $is_specific_wrong_answer_only = !empty($state['is_specific_wrong_answer_only']);
        if ($require_audio && empty($state['has_audio'])) {
            if (!$is_specific_wrong_answer_only || $option_requires_audio) {
                continue;
            }
        }
        if (($require_prompt_image || $require_option_image) && empty($state['has_image'])) {
            if (!$is_specific_wrong_answer_only || $require_option_image) {
                continue;
            }
        }
        if ($requires_option_label && trim((string) $state['label']) === '') {
            continue;
        }
        if ($requires_prompt_label && trim((string) $state['prompt_label']) === '') {
            continue;
        }

        $item_ids[] = $word_id;
    }

    foreach ($prompt_cards as $card) {
        $prompt_card_id = (int) ($card['id'] ?? 0);
        $answer_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
        if ($prompt_card_id <= 0 || $answer_word_id <= 0) {
            continue;
        }

        $answer_state = $word_state($answer_word_id);
        if ($option_requires_audio && empty($answer_state['has_audio'])) {
            continue;
        }
        if ($requires_option_label && trim((string) $answer_state['label']) === '') {
            continue;
        }
        if ($require_option_image && empty($answer_state['has_image'])) {
            continue;
        }
        if (ll_tools_quiz_prompt_type_has_audio($prompt_type) && trim((string) ($card['prompt_audio_url'] ?? '')) === '') {
            continue;
        }

        $prompt_image_word_id = (int) ($card['prompt_image_word_id'] ?? 0);
        if ($require_prompt_image) {
            if ($prompt_image_word_id <= 0) {
                continue;
            }
            $prompt_image_state = $word_state($prompt_image_word_id);
            if (empty($prompt_image_state['has_image'])) {
                continue;
            }
        }

        $item_ids[] = $prompt_card_id;
    }

    if ($require_audio && !$option_requires_audio && !empty($prompt_card_wrong_support_lookup)) {
        foreach (array_keys($prompt_card_wrong_support_lookup) as $wrong_word_id) {
            $wrong_word_id = (int) $wrong_word_id;
            if ($wrong_word_id <= 0) {
                continue;
            }

            $wrong_state = $word_state($wrong_word_id);
            if (!empty($wrong_state['has_audio'])) {
                continue;
            }
            if ($require_option_image && empty($wrong_state['has_image'])) {
                continue;
            }
            if ($requires_option_label && trim((string) $wrong_state['label']) === '') {
                continue;
            }
            $item_ids[] = $wrong_word_id;
        }
    }

    return $store_ids($item_ids);
}

/**
 * Read one bounded taxonomy-scoped ID-keyset page for resumable eligibility.
 *
 * @return int[]
 */
function ll_tools_get_quiz_eligibility_post_id_batch(
    string $post_type,
    int $category_term_id,
    array $wordset_term_ids,
    int $after_word_id,
    int $limit,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $post_type = sanitize_key($post_type);
    $category_term_id = max(0, $category_term_id);
    $wordset_term_ids = array_values(array_unique(array_filter(array_map('intval', $wordset_term_ids), static function (int $term_id): bool {
        return $term_id > 0;
    })));
    sort($wordset_term_ids, SORT_NUMERIC);
    $limit = max(1, $limit);
    if ($post_type === '' || $category_term_id <= 0) {
        $complete = false;
        return [];
    }

    $join_wordsets = '';
    $wordset_where = '';
    $prepare_args = ['word-category', $category_term_id];
    if (!empty($wordset_term_ids)) {
        $wordset_placeholders = implode(',', array_fill(0, count($wordset_term_ids), '%d'));
        $join_wordsets = "
            INNER JOIN {$wpdb->term_relationships} wordset_rel
                ON wordset_rel.object_id = p.ID
            INNER JOIN {$wpdb->term_taxonomy} wordset_tt
                ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
               AND wordset_tt.taxonomy = %s";
        $wordset_where = " AND wordset_tt.term_id IN ($wordset_placeholders)";
        $prepare_args[] = 'wordset';
    }
    $prepare_args[] = $post_type;
    $prepare_args[] = 'publish';
    if (!empty($wordset_term_ids)) {
        $prepare_args = array_merge($prepare_args, $wordset_term_ids);
    }
    $prepare_args[] = max(0, $after_word_id);
    $prepare_args[] = $limit;

    $sql = $wpdb->prepare(
        "
        SELECT DISTINCT p.ID
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} category_rel
            ON category_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} category_tt
            ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id
           AND category_tt.taxonomy = %s
           AND category_tt.term_id = %d
        {$join_wordsets}
        WHERE p.post_type = %s
          AND p.post_status = %s
          {$wordset_where}
          AND p.ID > %d
        ORDER BY p.ID ASC
        LIMIT %d
        ",
        $prepare_args
    );

    $wpdb->last_error = '';
    $word_ids = $wpdb->get_col($sql);
    if (!is_array($word_ids) || $wpdb->last_error !== '') {
        $complete = false;
        return [];
    }

    return array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
}

/**
 * @return int[]
 */
function ll_tools_get_quiz_eligibility_raw_word_id_batch(
    int $category_term_id,
    array $wordset_term_ids,
    int $after_word_id,
    int $limit,
    ?bool &$complete = null
): array {
    return ll_tools_get_quiz_eligibility_post_id_batch(
        'words',
        $category_term_id,
        $wordset_term_ids,
        $after_word_id,
        $limit,
        $complete
    );
}

/**
 * @return int[]
 */
function ll_tools_get_quiz_eligibility_prompt_card_id_batch(
    int $category_term_id,
    array $wordset_term_ids,
    int $after_prompt_card_id,
    int $limit,
    ?bool &$complete = null
): array {
    $post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE')
        ? (string) LL_TOOLS_PROMPT_CARD_POST_TYPE
        : 'll_prompt_card';
    return ll_tools_get_quiz_eligibility_post_id_batch(
        $post_type,
        $category_term_id,
        $wordset_term_ids,
        $after_prompt_card_id,
        $limit,
        $complete
    );
}

/**
 * Count renderable rows in bounded candidate windows until a threshold is met.
 *
 * The optional resume context is used only by explicitly budgeted callers. The
 * default path retains the existing behavior byte-for-behavior.
 *
 * @return array{count:int,reached:bool}
 */
function ll_tools_count_category_rows_to_threshold_bounded(
    $category_name,
    $display_mode,
    $wordset_id,
    array $config,
    array $category_context,
    array $wordset_terms,
    string $prompt_type,
    bool $require_prompt_image,
    callable $is_promptable_row,
    int $stop_at,
    ?bool &$complete = null,
    ?array &$resume_context = null
): array {
    global $wpdb;

    $complete = true;
    $stop_at = max(1, $stop_at);
    $resumable = is_array($resume_context)
        && !empty($resume_context['enabled'])
        && (int) ($resume_context['schema'] ?? 0) === 1;
    $phase = $resumable ? sanitize_key((string) ($resume_context['phase'] ?? 'primary')) : 'primary';
    if ($phase === '') {
        $phase = 'primary';
    }
    $phase_state = $resumable && isset($resume_context['phases'][$phase]) && is_array($resume_context['phases'][$phase])
        ? $resume_context['phases'][$phase]
        : [];
    $count = $resumable ? max(0, (int) ($phase_state['count'] ?? 0)) : 0;
    $seen_ids = [];
    if ($resumable) {
        foreach ((array) ($phase_state['seen_ids'] ?? []) as $seen_id_raw) {
            $seen_id = (int) $seen_id_raw;
            if ($seen_id > 0) {
                $seen_ids[$seen_id] = true;
            }
        }
        $resume_context['budget_exhausted'] = false;
        $resume_context['failure_reason'] = '';
    }
    $prompt_cards = [];
    $consume = static function (array $candidate_ids) use (
        $category_name,
        $display_mode,
        $wordset_id,
        $config,
        $is_promptable_row,
        $stop_at,
        &$count,
        &$seen_ids,
        &$prompt_cards,
        &$complete
    ): bool {
        $candidate_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_ids), static function (int $word_id): bool {
            return $word_id > 0;
        })));
        // Most image categories qualify in the first few words. Only resolve the
        // remaining media if that first group does not establish eligibility.
        $first_size = min(50, max(1, $stop_at - $count));
        $first_candidates = array_splice($candidate_ids, 0, $first_size);
        $candidate_chunks = array_chunk($candidate_ids, 50);
        if ($first_candidates) {
            array_unshift($candidate_chunks, $first_candidates);
        }
        foreach ($candidate_chunks as $candidate_chunk) {
            $candidate_config = $config;
            $candidate_config['__skip_quiz_config_merge'] = true;
            $candidate_config['__candidate_word_ids'] = $candidate_chunk;
            $candidate_config['__prompt_card_reference_rows'] = $prompt_cards;
            $candidate_config['__eligibility_projection'] = true;
            $rows_complete = true;
            $rows = ll_get_words_by_category(
                $category_name,
                $display_mode,
                $wordset_id,
                $candidate_config,
                $rows_complete
            );
            if (!$rows_complete) {
                $complete = false;
                return false;
            }
            foreach ((array) $rows as $row) {
                if (!is_array($row) || !$is_promptable_row($row)) {
                    continue;
                }
                $row_id = isset($row['id']) ? (int) $row['id'] : 0;
                if ($row_id <= 0 || isset($seen_ids[$row_id])) {
                    continue;
                }
                $seen_ids[$row_id] = true;
                $count++;
                if ($count >= $stop_at) {
                    return true;
                }
            }
        }
        return $count >= $stop_at;
    };

    $persist_resume_state = static function () use (
        &$resume_context,
        $resumable,
        $phase,
        &$phase_state,
        &$count,
        &$seen_ids
    ): void {
        if (!$resumable || !is_array($resume_context)) {
            return;
        }
        $phase_state['schema'] = 1;
        $phase_state['count'] = max(0, (int) $count);
        $phase_state['seen_ids'] = array_values(array_map('intval', array_keys($seen_ids)));
        $resume_context['phases'][$phase] = $phase_state;
    };

    $mark_budget_exhausted = static function () use (&$resume_context, $resumable, &$complete, $persist_resume_state): array {
        if ($resumable && is_array($resume_context)) {
            $resume_context['budget_exhausted'] = true;
            $resume_context['failure_reason'] = 'budget';
        }
        $complete = false;
        $persist_resume_state();
        return ['count' => 0, 'reached' => false];
    };

    $track_support_only = !empty($config['sign_language_mode']) && $require_prompt_image;
    if ($resumable && !$track_support_only && array_key_exists('prompt_support_ids', $phase_state)) {
        unset($phase_state['prompt_support_ids']);
        unset($phase_state['raw_cursor_id'], $phase_state['source_complete']);
        $resume_context['phases'][$phase] = $phase_state;
    }
    if ($resumable && !empty($phase_state['source_complete'])) {
        return [
            'count' => min($count, $stop_at),
            'reached' => $count >= $stop_at,
        ];
    }

    $term_id = (int) ($category_context['term_id'] ?? 0);
    $batch_size = max(20, min(200, (int) apply_filters(
        'll_tools_quiz_eligibility_scan_batch_size',
        max(25, $stop_at * 5),
        $term_id,
        $wordset_terms
    )));
    $prompt_answer_ids = [];
    $prompt_support_lookup = [];
    $persist_prompt_support_state = static function () use (
        &$phase_state,
        &$prompt_support_lookup,
        $track_support_only
    ): void {
        if (!$track_support_only) {
            unset($phase_state['prompt_support_ids']);
            return;
        }
        $phase_state['prompt_support_ids'] = array_values(array_map('intval', array_keys($prompt_support_lookup)));
    };
    if ($resumable) {
        if (!isset($resume_context['budget']) || !is_array($resume_context['budget'])) {
            $resume_context['budget'] = [];
        }
        $budget = &$resume_context['budget'];
        $budget['max_raw_queries'] = max(1, (int) ($budget['max_raw_queries'] ?? 1));
        $budget['max_raw_rows'] = max(1, (int) ($budget['max_raw_rows'] ?? 25));
        $budget['raw_queries_used'] = max(0, (int) ($budget['raw_queries_used'] ?? 0));
        $budget['raw_rows_used'] = max(0, (int) ($budget['raw_rows_used'] ?? 0));
        $budget['max_prompt_queries'] = max(1, (int) ($budget['max_prompt_queries'] ?? $budget['max_raw_queries']));
        $budget['max_prompt_cards'] = max(1, (int) ($budget['max_prompt_cards'] ?? $budget['max_raw_rows']));
        $budget['prompt_queries_used'] = max(0, (int) ($budget['prompt_queries_used'] ?? 0));
        $budget['prompt_cards_used'] = max(0, (int) ($budget['prompt_cards_used'] ?? 0));

        if ($track_support_only) {
            foreach ((array) ($phase_state['prompt_support_ids'] ?? []) as $support_word_id_raw) {
                $support_word_id = (int) $support_word_id_raw;
                if ($support_word_id > 0) {
                    $prompt_support_lookup[$support_word_id] = true;
                }
            }
        }
        $prompt_support_limit = $track_support_only
            ? min(5000, max(50, (int) apply_filters(
                'll_tools_quiz_eligibility_resume_support_limit',
                1000,
                $term_id,
                $wordset_terms
            )))
            : 0;
        $prompt_cursor_id = max(0, (int) ($phase_state['prompt_cursor_id'] ?? 0));
        $prompt_source_complete = !empty($phase_state['prompt_source_complete'])
            || !function_exists('ll_tools_get_prompt_card_reference_data_for_ids');
        while (!$prompt_source_complete) {
            $remaining_queries = $budget['max_prompt_queries'] - $budget['prompt_queries_used'];
            $remaining_rows = $budget['max_prompt_cards'] - $budget['prompt_cards_used'];
            if ($remaining_queries <= 0 || $remaining_rows <= 0) {
                $phase_state['prompt_cursor_id'] = $prompt_cursor_id;
                $persist_prompt_support_state();
                return $mark_budget_exhausted();
            }

            $query_limit = min($batch_size, $remaining_rows);
            $prompt_ids_complete = true;
            $prompt_card_ids = ll_tools_get_quiz_eligibility_prompt_card_id_batch(
                $term_id,
                $wordset_terms,
                $prompt_cursor_id,
                $query_limit,
                $prompt_ids_complete
            );
            $budget['prompt_queries_used']++;
            if (!$prompt_ids_complete) {
                $complete = false;
                $resume_context['failure_reason'] = 'prompt_card_query';
                $phase_state['prompt_cursor_id'] = $prompt_cursor_id;
                $persist_prompt_support_state();
                $persist_resume_state();
                return ['count' => 0, 'reached' => false];
            }

            $prompt_card_count = count($prompt_card_ids);
            $budget['prompt_cards_used'] += $prompt_card_count;
            $prompt_batch_cursor_id = $prompt_card_count > 0
                ? max($prompt_cursor_id, (int) end($prompt_card_ids))
                : $prompt_cursor_id;
            $prompt_cards_complete = true;
            $prompt_cards = ll_tools_get_prompt_card_reference_data_for_ids(
                $prompt_card_ids,
                ll_tools_quiz_prompt_type_has_audio($prompt_type),
                $prompt_cards_complete
            );
            if (!$prompt_cards_complete) {
                $complete = false;
                $resume_context['failure_reason'] = 'prompt_card_data';
                $phase_state['prompt_cursor_id'] = $prompt_cursor_id;
                $persist_prompt_support_state();
                $persist_resume_state();
                return ['count' => 0, 'reached' => false];
            }

            $prompt_answer_ids = [];
            $prompt_support_lookup_before_page = $prompt_support_lookup;
            foreach ((array) $prompt_cards as $card) {
                if (!is_array($card)) {
                    continue;
                }
                $answer_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
                if ($answer_word_id > 0) {
                    $prompt_answer_ids[] = $answer_word_id;
                }
                if ($track_support_only) {
                    if ($answer_word_id > 0) {
                        $prompt_support_lookup[$answer_word_id] = true;
                    }
                    $prompt_image_word_id = (int) ($card['prompt_image_word_id'] ?? 0);
                    if ($prompt_image_word_id > 0) {
                        $prompt_support_lookup[$prompt_image_word_id] = true;
                    }
                    foreach ((array) ($card['wrong_answer_word_ids'] ?? []) as $wrong_word_id_raw) {
                        $wrong_word_id = (int) $wrong_word_id_raw;
                        if ($wrong_word_id > 0) {
                            $prompt_support_lookup[$wrong_word_id] = true;
                        }
                    }
                }
            }
            if ($track_support_only && count($prompt_support_lookup) > $prompt_support_limit) {
                $prompt_support_lookup = $prompt_support_lookup_before_page;
                $complete = false;
                $resume_context['failure_reason'] = 'state_limit';
                $phase_state['prompt_cursor_id'] = $prompt_cursor_id;
                $persist_prompt_support_state();
                $persist_resume_state();
                return ['count' => 0, 'reached' => false];
            }
            if (!empty($prompt_answer_ids) && $consume($prompt_answer_ids)) {
                $prompt_cursor_id = $prompt_batch_cursor_id;
                $phase_state['prompt_cursor_id'] = $prompt_cursor_id;
                $persist_prompt_support_state();
                $persist_resume_state();
                return ['count' => $stop_at, 'reached' => true];
            }
            if (!$complete) {
                $resume_context['failure_reason'] = 'candidate_projection';
                $phase_state['prompt_cursor_id'] = $prompt_cursor_id;
                $persist_prompt_support_state();
                $persist_resume_state();
                return ['count' => 0, 'reached' => false];
            }

            $prompt_cursor_id = $prompt_batch_cursor_id;
            $phase_state['prompt_cursor_id'] = $prompt_cursor_id;
            $persist_prompt_support_state();
            if ($prompt_card_count < $query_limit) {
                $prompt_source_complete = true;
                $phase_state['prompt_source_complete'] = true;
            }
            $persist_resume_state();
        }

        // Every prompt-card support word was already projected with its bounded
        // card page. Excluding it from the raw pass prevents a context-free
        // duplicate while keeping the persisted state to compact integer IDs.
        $prompt_cards = [];
    } else {
        if (function_exists('ll_tools_get_prompt_card_reference_data_for_category_context')) {
            $prompt_cards_complete = true;
            $prompt_cards = ll_tools_get_prompt_card_reference_data_for_category_context(
                $category_context,
                $wordset_terms,
                ll_tools_quiz_prompt_type_has_audio($prompt_type),
                $prompt_cards_complete
            );
            if (!$prompt_cards_complete) {
                $complete = false;
                return ['count' => 0, 'reached' => false];
            }
            foreach ((array) $prompt_cards as $card) {
                if (!is_array($card)) {
                    continue;
                }
                $answer_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
                if ($answer_word_id > 0) {
                    $prompt_answer_ids[] = $answer_word_id;
                }
                if ($track_support_only) {
                    if ($answer_word_id > 0) {
                        $prompt_support_lookup[$answer_word_id] = true;
                    }
                    $prompt_image_word_id = (int) ($card['prompt_image_word_id'] ?? 0);
                    if ($prompt_image_word_id > 0) {
                        $prompt_support_lookup[$prompt_image_word_id] = true;
                    }
                    foreach ((array) ($card['wrong_answer_word_ids'] ?? []) as $wrong_word_id_raw) {
                        $wrong_word_id = (int) $wrong_word_id_raw;
                        if ($wrong_word_id > 0) {
                            $prompt_support_lookup[$wrong_word_id] = true;
                        }
                    }
                }
            }
        }
        if (!empty($prompt_answer_ids) && $consume($prompt_answer_ids)) {
            return ['count' => $stop_at, 'reached' => true];
        }
        if (!$complete) {
            return ['count' => 0, 'reached' => false];
        }
    }

    $page = 1;
    if ($resumable) {
        $raw_cursor_id = max(0, (int) ($phase_state['raw_cursor_id'] ?? 0));
        while (true) {
            $remaining_queries = $budget['max_raw_queries'] - $budget['raw_queries_used'];
            $remaining_rows = $budget['max_raw_rows'] - $budget['raw_rows_used'];
            if ($remaining_queries <= 0 || $remaining_rows <= 0) {
                $phase_state['raw_cursor_id'] = $raw_cursor_id;
                return $mark_budget_exhausted();
            }

            $query_limit = min($batch_size, $remaining_rows);
            $raw_complete = true;
            $batch_ids = ll_tools_get_quiz_eligibility_raw_word_id_batch(
                $term_id,
                $wordset_terms,
                $raw_cursor_id,
                $query_limit,
                $raw_complete
            );
            $budget['raw_queries_used']++;
            if (!$raw_complete) {
                $complete = false;
                $resume_context['failure_reason'] = 'raw_word_query';
                $phase_state['raw_cursor_id'] = $raw_cursor_id;
                $persist_resume_state();
                return ['count' => 0, 'reached' => false];
            }

            $raw_batch_count = count($batch_ids);
            $budget['raw_rows_used'] += $raw_batch_count;
            $batch_cursor_id = $raw_batch_count > 0
                ? max($raw_cursor_id, (int) end($batch_ids))
                : $raw_cursor_id;
            if ($track_support_only && !empty($prompt_support_lookup)) {
                $batch_ids = array_values(array_filter($batch_ids, static function (int $word_id) use ($prompt_support_lookup): bool {
                    return empty($prompt_support_lookup[$word_id]);
                }));
            }
            if (!empty($batch_ids) && $consume($batch_ids)) {
                $raw_cursor_id = $batch_cursor_id;
                $phase_state['raw_cursor_id'] = $raw_cursor_id;
                $persist_resume_state();
                return ['count' => $stop_at, 'reached' => true];
            }
            if (!$complete) {
                $resume_context['failure_reason'] = 'candidate_projection';
                $persist_resume_state();
                return ['count' => 0, 'reached' => false];
            }
            $raw_cursor_id = $batch_cursor_id;
            $phase_state['raw_cursor_id'] = $raw_cursor_id;
            $persist_resume_state();
            if ($raw_batch_count < $query_limit) {
                $phase_state['source_complete'] = true;
                $persist_resume_state();
                return ['count' => $count, 'reached' => false];
            }
        }
    }

    while (true) {
        $query_args = [
            'post_type'              => 'words',
            'post_status'            => 'publish',
            'posts_per_page'         => $batch_size,
            'paged'                  => $page,
            'orderby'                => 'ID',
            'order'                  => 'ASC',
            'suppress_filters'       => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'cache_results'          => false,
            'tax_query'              => [[
                'taxonomy'         => 'word-category',
                'field'            => (string) ($category_context['query_field'] ?? 'name'),
                'terms'            => $category_context['query_terms'] ?? '',
                'include_children' => false,
            ]],
            'fields'                 => 'ids',
            'no_found_rows'          => true,
        ];
        if (!empty($wordset_terms)) {
            $query_args['tax_query'][] = [
                'taxonomy' => 'wordset',
                'field'    => 'term_id',
                'terms'    => $wordset_terms,
            ];
            $query_args['tax_query']['relation'] = 'AND';
        }

        $wpdb->last_error = '';
        $query = new WP_Query($query_args);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return ['count' => 0, 'reached' => false];
        }
        $batch_ids = array_values(array_filter(array_map('intval', (array) $query->posts), static function (int $word_id): bool {
            return $word_id > 0;
        }));
        $raw_batch_count = count($batch_ids);
        if ($track_support_only && !empty($prompt_support_lookup)) {
            $batch_ids = array_values(array_filter($batch_ids, static function (int $word_id) use ($prompt_support_lookup): bool {
                return empty($prompt_support_lookup[$word_id]);
            }));
        }
        if (!empty($batch_ids) && $consume($batch_ids)) {
            return ['count' => $stop_at, 'reached' => true];
        }
        if (!$complete) {
            return ['count' => 0, 'reached' => false];
        }
        if ($raw_batch_count < $batch_size) {
            break;
        }
        $page++;
    }

    return ['count' => $count, 'reached' => false];
}

/**
 * Return an exact count of quiz-eligible words for a category/config without
 * building the full flashcard payload rows.
 *
 * This is primarily used by category list / mode-selection code paths that only
 * need counts to decide eligibility or fallback modes.
 */
function ll_get_words_by_category_count(
    $categoryName,
    $displayMode = 'image',
    $wordset_id = null,
    $quiz_config = [],
    ?bool &$complete = null,
    int $stop_at = 0,
    ?array &$resume_context = null
) {
    $complete = true;
    $sources_complete = true;
    $category_context = ll_tools_get_word_category_query_context($categoryName);
    $wordset_terms = [];
    $requested_wordset_terms = [];
    if (!empty($wordset_id)) {
        $wordset_terms = is_array($wordset_id) ? array_map('intval', $wordset_id) : [(int) $wordset_id];
        $wordset_terms = array_values(array_filter($wordset_terms, static function ($id): bool {
            return $id > 0;
        }));
        $requested_wordset_terms = $wordset_terms;
        if (function_exists('ll_tools_filter_viewable_wordset_ids')) {
            $visibility_complete = true;
            $wordset_terms = ll_tools_filter_viewable_wordset_ids(
                $wordset_terms,
                (int) get_current_user_id(),
                $visibility_complete
            );
            if (!$visibility_complete) {
                $complete = false;
                return 0;
            }
        }
        if (!empty($requested_wordset_terms) && empty($wordset_terms)) {
            return 0;
        }
    }

    $category_context = ll_tools_remap_word_category_query_context_for_wordset($category_context, $wordset_terms);
    $term = $category_context['term'];
    if ($term instanceof WP_Term && function_exists('ll_tools_user_can_view_category')) {
        $visibility_complete = true;
        $can_view_category = ll_tools_user_can_view_category($term, 0, $visibility_complete);
        if (!$visibility_complete) {
            $complete = false;
            return 0;
        }
        if (!$can_view_category) {
            return 0;
        }
    }

    $config = $quiz_config;
    $skip_merge = !empty($quiz_config['__skip_quiz_config_merge']);
    if ($term instanceof WP_Term && !$skip_merge) {
        $config_complete = true;
        $stored_config = ll_tools_get_category_quiz_config($term, $config_complete);
        if (!$config_complete) {
            $complete = false;
            return 0;
        }
        $config = array_merge($stored_config, (array) $quiz_config);
    }
    $presentation_complete = true;
    $config = ll_tools_apply_wordset_quiz_presentation_overrides(
        $config,
        $wordset_terms,
        $presentation_complete
    );
    if (!$presentation_complete) {
        $complete = false;
        return 0;
    }

    $use_titles  = !empty($config['use_titles']);
    $store_in_title_override = $use_titles ? true : null;
    $prompt_type = isset($config['prompt_type']) ? (string) $config['prompt_type'] : 'audio';
    $option_type = isset($config['option_type']) ? (string) $config['option_type'] : $displayMode;
    $require_audio = ll_tools_quiz_requires_audio(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type);
    $option_requires_audio = in_array($option_type, ['audio', 'text_audio'], true);
    $prompt_text_type = ll_tools_get_quiz_prompt_text_type($prompt_type, $use_titles);
    $require_prompt_image = ll_tools_quiz_prompt_type_has_image($prompt_type);
    $require_option_image = ll_tools_quiz_option_type_has_image($option_type);
    $term_id = (int) ($category_context['term_id'] ?? 0);
    $cache_flags = [
        'require_audio'        => $require_audio,
        'require_prompt_image' => $require_prompt_image,
        'require_option_image' => $require_option_image,
        'use_titles'           => $use_titles,
        'term_slug'            => (string) ($category_context['slug'] ?? ''),
        'text_label_schema'    => 8,
        'prompt_card_schema'   => 5,
        'wordset_sign_language_mode' => !empty($config['sign_language_mode']),
        'image_animation_meta' => true,
        'masked_image_url'     => function_exists('ll_tools_should_use_masked_image_proxy')
            ? ll_tools_should_use_masked_image_proxy()
            : true,
        'include_pos'          => true,
        'include_gender'       => true,
        'include_plurality'    => true,
        'source_complete_schema' => 2,
    ];

    $rows_cache_key = ll_tools_get_words_cache_key($term_id, $wordset_terms, $prompt_type, $option_type, $cache_flags);
    $count_cache_key = 'll_wc_words_count_' . md5($rows_cache_key . '|v3');
    $cache_ttl = 6 * HOUR_IN_SECONDS;
    $count_cache_group = 'll_tools_words_count';

    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);
    if (array_key_exists($count_cache_key, $request_cache)) {
        return (int) $request_cache[$count_cache_key];
    }

    $cached_count = wp_cache_get($count_cache_key, $count_cache_group);
    if ($cached_count === false) {
        $cached_count = get_transient($count_cache_key);
    }
    if (is_array($cached_count) && isset($cached_count['__ll_words_count_cache_format']) && (int) $cached_count['__ll_words_count_cache_format'] === 1) {
        $count = isset($cached_count['count']) ? max(0, (int) $cached_count['count']) : 0;
        $request_cache[$count_cache_key] = $count;
        return $count;
    }

    $is_promptable_row = static function (array $row) use ($require_audio, $option_requires_audio): bool {
        $is_wrong_only = false;
        if (array_key_exists('is_specific_wrong_answer_only', $row)) {
            $raw_flag = $row['is_specific_wrong_answer_only'];
            if (is_bool($raw_flag)) {
                $is_wrong_only = $raw_flag;
            } elseif (is_numeric($raw_flag)) {
                $is_wrong_only = ((int) $raw_flag) > 0;
            } else {
                $normalized_flag = strtolower(trim((string) $raw_flag));
                $is_wrong_only = in_array($normalized_flag, ['1', 'true', 'yes', 'on'], true);
            }
        }

        if ($is_wrong_only) {
            $has_audio = !empty($row['has_audio']);
            return $require_audio && !$option_requires_audio && !$has_audio;
        }

        $is_prompt_card_support_only = false;
        if (array_key_exists('is_prompt_card_support_only', $row)) {
            $raw_flag = $row['is_prompt_card_support_only'];
            if (is_bool($raw_flag)) {
                $is_prompt_card_support_only = $raw_flag;
            } elseif (is_numeric($raw_flag)) {
                $is_prompt_card_support_only = ((int) $raw_flag) > 0;
            } else {
                $normalized_flag = strtolower(trim((string) $raw_flag));
                $is_prompt_card_support_only = in_array($normalized_flag, ['1', 'true', 'yes', 'on'], true);
            }
        }
        return !$is_prompt_card_support_only;
    };

    $count_promptable_rows = static function (array $rows) use ($is_promptable_row): int {
        $count = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if ($is_promptable_row($row)) {
                $count++;
            }
        }

        return $count;
    };

    // If the full row cache is already warm, derive the count from it.
    $cached_rows = wp_cache_get($rows_cache_key, 'll_tools_words');
    if ($cached_rows === false) {
        $cached_rows = get_transient($rows_cache_key);
    }
    if ($cached_rows !== false) {
        if (
            is_array($cached_rows)
            && isset($cached_rows['__ll_words_cache_format'])
            && (int) $cached_rows['__ll_words_cache_format'] === 3
            && isset($cached_rows['rows'])
            && is_array($cached_rows['rows'])
        ) {
            $count = $count_promptable_rows($cached_rows['rows']);
            $payload = [
                '__ll_words_count_cache_format' => 1,
                'count' => (int) $count,
            ];
            $request_cache[$count_cache_key] = (int) $count;
            wp_cache_set($count_cache_key, $payload, $count_cache_group, $cache_ttl);
            if ((bool) apply_filters(
                'll_tools_words_count_persist_transient',
                true,
                'quiz',
                $count_cache_key,
                $term_id,
                $wordset_terms
            )) {
                set_transient($count_cache_key, $payload, $cache_ttl);
            }
            return (int) $count;
        }
        wp_cache_delete($rows_cache_key, 'll_tools_words');
        delete_transient($rows_cache_key);
    }

    $stop_at = max(0, $stop_at);
    if ($stop_at > 0) {
        // Eligibility is a lower bound. Keep it separate from exact counts, and
        // let cursor-based maintenance own its budget and checkpoints.
        $minimum_key = 'll_wc_min_' . md5($count_cache_key);
        if ($resume_context === null) {
            $known_minimum = wp_cache_get($minimum_key, $count_cache_group);
            if ($known_minimum === false) {
                $known_minimum = get_transient($minimum_key);
            }
            if ((int) $known_minimum >= $stop_at) {
                return $stop_at;
            }
        }
        $bounded_complete = true;
        $bounded = ll_tools_count_category_rows_to_threshold_bounded(
            $categoryName,
            $displayMode,
            $wordset_id,
            $config,
            $category_context,
            $wordset_terms,
            $prompt_type,
            $require_prompt_image,
            $is_promptable_row,
            $stop_at,
            $bounded_complete,
            $resume_context
        );
        if (!$bounded_complete) {
            $complete = false;
            return 0;
        }

        $bounded_count = max(0, (int) ($bounded['count'] ?? 0));
        if (!empty($bounded['reached'])) {
            if ($resume_context === null) {
                wp_cache_set($minimum_key, $stop_at, $count_cache_group, WEEK_IN_SECONDS);
                if (apply_filters('ll_tools_words_count_persist_transient', true, 'quiz', $minimum_key, $term_id, $wordset_terms)) {
                    set_transient($minimum_key, $stop_at, WEEK_IN_SECONDS);
                }
            }
            return $stop_at;
        }

        $payload = [
            '__ll_words_count_cache_format' => 1,
            'count' => $bounded_count,
        ];
        $request_cache[$count_cache_key] = $bounded_count;
        wp_cache_set($count_cache_key, $payload, $count_cache_group, $cache_ttl);
        if ((bool) apply_filters(
            'll_tools_words_count_persist_transient',
            true,
            'quiz',
            $count_cache_key,
            $term_id,
            $wordset_terms
        )) {
            set_transient($count_cache_key, $payload, $cache_ttl);
        }
        return $bounded_count;
    }

    $args = [
        'post_type'      => 'words',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'suppress_filters' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'tax_query'      => [[
            'taxonomy' => 'word-category',
            'field'    => (string) ($category_context['query_field'] ?? 'name'),
            'terms'    => $category_context['query_terms'] ?? '',
            'include_children' => false,
        ]],
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'cache_results'  => false,
    ];

    if (!empty($wordset_terms)) {
        $args['tax_query'][] = [
            'taxonomy' => 'wordset',
            'field'    => 'term_id',
            'terms'    => $wordset_terms,
        ];
        $args['tax_query']['relation'] = 'AND';
    }

    global $wpdb;
    $wpdb->last_error = '';
    $query = new WP_Query($args);
    $sources_complete = $sources_complete && $wpdb->last_error === '';
    $primary_word_ids = array_values(array_filter(array_map('intval', (array) $query->posts), static function (int $post_id): bool {
        return $post_id > 0;
    }));
    $primary_word_lookup = array_fill_keys($primary_word_ids, true);

    $track_prompt_card_support_only = !empty($config['sign_language_mode']) && $require_prompt_image;
    $prompt_cards = [];
    $prompt_card_support_word_ids = [];
    $prompt_card_support_lookup = [];
    $prompt_card_wrong_support_lookup = [];
    if (function_exists('ll_tools_get_prompt_card_reference_data_for_category_context')) {
        $include_prompt_card_audio_url = ll_tools_quiz_prompt_type_has_audio($prompt_type);
        $prompt_cards_complete = true;
        $prompt_card_reference_data = ll_tools_get_prompt_card_reference_data_for_category_context(
            $category_context,
            $wordset_terms,
            $include_prompt_card_audio_url,
            $prompt_cards_complete
        );
        $sources_complete = $sources_complete && $prompt_cards_complete;
        foreach ($prompt_card_reference_data as $card) {
            if (!is_array($card)) {
                continue;
            }

            $prompt_card_id = (int) ($card['id'] ?? 0);
            if ($prompt_card_id <= 0) {
                continue;
            }

            if (empty($card) || empty($card['correct_answer_word_id'])) {
                continue;
            }

            $prompt_cards[] = $card;
            $support_ids = [(int) $card['correct_answer_word_id']];
            if (!empty($card['prompt_image_word_id'])) {
                $support_ids[] = (int) $card['prompt_image_word_id'];
            }
            foreach ((array) ($card['wrong_answer_word_ids'] ?? []) as $wrong_word_id_raw) {
                $wrong_word_id = (int) $wrong_word_id_raw;
                if ($wrong_word_id > 0) {
                    $support_ids[] = $wrong_word_id;
                    if (!isset($primary_word_lookup[$wrong_word_id])) {
                        $prompt_card_wrong_support_lookup[$wrong_word_id] = true;
                    }
                }
            }

            foreach ($support_ids as $support_word_id) {
                $support_word_id = (int) $support_word_id;
                if ($support_word_id <= 0) {
                    continue;
                }
                $prompt_card_support_word_ids[] = $support_word_id;
                if ($track_prompt_card_support_only) {
                    $prompt_card_support_lookup[$support_word_id] = true;
                }
            }
        }
    }

    $all_word_ids = array_values(array_unique(array_filter(array_merge(
        $primary_word_ids,
        array_map('intval', $prompt_card_support_word_ids)
    ), static function (int $post_id): bool {
        return $post_id > 0;
    })));

    if (!empty($all_word_ids)) {
        $wpdb->last_error = '';
        update_meta_cache('post', $all_word_ids);
        $sources_complete = $sources_complete && $wpdb->last_error === '';
    }

    $requires_option_label = in_array($option_type, ['text_translation', 'text_title', 'text_audio'], true);
    $requires_prompt_label = ($prompt_text_type !== '');
    $display_text_complete = true;
    $display_text_by_word = ($requires_option_label || $requires_prompt_label)
        ? ll_tools_get_word_display_text_map($all_word_ids, $store_in_title_override, $display_text_complete)
        : [];
    $sources_complete = $sources_complete && $display_text_complete;
    $audio_complete = true;
    $has_audio_by_word = $require_audio || $option_requires_audio
        ? ll_tools_get_word_audio_presence_map($all_word_ids, $audio_complete)
        : [];
    $sources_complete = $sources_complete && $audio_complete;
    $image_complete = true;
    $has_image_by_word = $require_prompt_image || $require_option_image
        ? ll_tools_get_word_effective_image_presence_map($all_word_ids, $image_complete)
        : [];
    $sources_complete = $sources_complete && $image_complete;
    if (function_exists('ll_tools_specific_wrong_answer_owner_map_initialize_empty_if_unused')) {
        ll_tools_specific_wrong_answer_owner_map_initialize_empty_if_unused();
    }
    $wrong_answer_complete = true;
    $wrong_only_lookup = function_exists('ll_tools_get_specific_wrong_answer_only_word_lookup')
        ? ll_tools_get_specific_wrong_answer_only_word_lookup($all_word_ids, $wrong_answer_complete)
        : [];
    $sources_complete = $sources_complete && $wrong_answer_complete;

    $word_state = static function (int $word_id) use (
        $display_text_by_word,
        $has_audio_by_word,
        $has_image_by_word,
        $option_type,
        $prompt_text_type,
        $wrong_only_lookup
    ): array {
        $display_values = isset($display_text_by_word[$word_id]) && is_array($display_text_by_word[$word_id])
            ? $display_text_by_word[$word_id]
            : [];
        $raw_title = trim((string) ($display_values['raw_title'] ?? get_the_title($word_id)));
        $word_text = trim((string) ($display_values['word_text'] ?? ''));
        $translation_text = trim((string) ($display_values['translation_text'] ?? ''));

        $title = $word_text !== '' ? $word_text : $raw_title;
        $translation_label = $translation_text;
        $label = $title;
        if (ll_tools_quiz_option_type_uses_translation_label($option_type) && $translation_label !== '') {
            $label = $translation_label;
        }

        $prompt_label = $title;
        if ($prompt_text_type === 'text_translation' && $translation_label !== '') {
            $prompt_label = $translation_label;
        } elseif ($prompt_text_type === 'text_title') {
            $prompt_label = $title;
        }

        return [
            'has_audio' => !empty($has_audio_by_word[$word_id]),
            'has_image' => !empty($has_image_by_word[$word_id]),
            'label' => $label,
            'prompt_label' => $prompt_label,
            'is_specific_wrong_answer_only' => !empty($wrong_only_lookup[$word_id]),
        ];
    };

    $count = 0;
    foreach ($primary_word_ids as $word_id) {
        if (!empty($prompt_card_support_lookup[$word_id])) {
            continue;
        }

        $state = $word_state($word_id);
        $is_specific_wrong_answer_only = !empty($state['is_specific_wrong_answer_only']);
        if ($require_audio && empty($state['has_audio'])) {
            if (!$is_specific_wrong_answer_only || $option_requires_audio) {
                continue;
            }
        }
        if (($require_prompt_image || $require_option_image) && empty($state['has_image'])) {
            if (!$is_specific_wrong_answer_only || $require_option_image) {
                continue;
            }
        }
        if ($requires_option_label && trim((string) $state['label']) === '') {
            continue;
        }
        if ($requires_prompt_label && trim((string) $state['prompt_label']) === '') {
            continue;
        }

        $count++;
    }

    foreach ($prompt_cards as $card) {
        $answer_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
        if ($answer_word_id <= 0) {
            continue;
        }

        $answer_state = $word_state($answer_word_id);
        if ($option_requires_audio && empty($answer_state['has_audio'])) {
            continue;
        }
        if ($requires_option_label && trim((string) $answer_state['label']) === '') {
            continue;
        }
        if ($require_option_image && empty($answer_state['has_image'])) {
            continue;
        }
        if (ll_tools_quiz_prompt_type_has_audio($prompt_type) && trim((string) ($card['prompt_audio_url'] ?? '')) === '') {
            continue;
        }

        $prompt_image_word_id = (int) ($card['prompt_image_word_id'] ?? 0);
        if ($require_prompt_image) {
            if ($prompt_image_word_id <= 0) {
                continue;
            }
            $prompt_image_state = $word_state($prompt_image_word_id);
            if (empty($prompt_image_state['has_image'])) {
                continue;
            }
        }

        $count++;
    }

    if ($require_audio && !$option_requires_audio && !empty($prompt_card_wrong_support_lookup)) {
        foreach (array_keys($prompt_card_wrong_support_lookup) as $wrong_word_id) {
            $wrong_word_id = (int) $wrong_word_id;
            if ($wrong_word_id <= 0) {
                continue;
            }

            $wrong_state = $word_state($wrong_word_id);
            if (!empty($wrong_state['has_audio'])) {
                continue;
            }
            if ($require_option_image && empty($wrong_state['has_image'])) {
                continue;
            }
            if ($requires_option_label && trim((string) $wrong_state['label']) === '') {
                continue;
            }
            $count++;
        }
    }

    $payload = [
        '__ll_words_count_cache_format' => 1,
        'count' => (int) $count,
    ];
    $complete = $sources_complete;
    if (!$sources_complete) {
        return (int) $count;
    }
    $request_cache[$count_cache_key] = (int) $count;
    wp_cache_set($count_cache_key, $payload, $count_cache_group, $cache_ttl);
    if ((bool) apply_filters(
        'll_tools_words_count_persist_transient',
        true,
        'quiz',
        $count_cache_key,
        $term_id,
        $wordset_terms
    )) {
        set_transient($count_cache_key, $payload, $cache_ttl);
    }

    return (int) $count;
}

function ll_tools_count_gender_eligible_words_for_category(
    $categoryName,
    $wordset_id = null,
    array $quiz_config = [],
    array $gender_options = [],
    ?bool &$complete = null
): int {
    $complete = true;
    $category_context = ll_tools_get_word_category_query_context($categoryName);
    $wordset_terms = [];
    $requested_wordset_terms = [];
    if (!empty($wordset_id)) {
        $wordset_terms = is_array($wordset_id) ? array_map('intval', $wordset_id) : [(int) $wordset_id];
        $wordset_terms = array_values(array_filter($wordset_terms, static function (int $id): bool {
            return $id > 0;
        }));
        $requested_wordset_terms = $wordset_terms;
        if (function_exists('ll_tools_filter_viewable_wordset_ids')) {
            $visibility_complete = true;
            $wordset_terms = ll_tools_filter_viewable_wordset_ids(
                $wordset_terms,
                (int) get_current_user_id(),
                $visibility_complete
            );
            if (!$visibility_complete) {
                $complete = false;
                return 0;
            }
        }
        if (!empty($requested_wordset_terms) && empty($wordset_terms)) {
            return 0;
        }
    }

    $category_context = ll_tools_remap_word_category_query_context_for_wordset($category_context, $wordset_terms);
    $term = $category_context['term'];
    if ($term instanceof WP_Term && function_exists('ll_tools_user_can_view_category')) {
        $visibility_complete = true;
        $can_view_category = ll_tools_user_can_view_category($term, 0, $visibility_complete);
        if (!$visibility_complete) {
            $complete = false;
            return 0;
        }
        if (!$can_view_category) {
            return 0;
        }
    }

    $config = $quiz_config;
    $skip_merge = !empty($quiz_config['__skip_quiz_config_merge']);
    if ($term instanceof WP_Term && !$skip_merge) {
        $config_complete = true;
        $config = array_merge(ll_tools_get_category_quiz_config($term, $config_complete), (array) $quiz_config);
        if (!$config_complete) {
            $complete = false;
            return 0;
        }
    }
    $presentation_complete = true;
    $config = ll_tools_apply_wordset_quiz_presentation_overrides(
        $config,
        $wordset_terms,
        $presentation_complete
    );
    if (!$presentation_complete) {
        $complete = false;
        return 0;
    }

    $prompt_type = isset($config['prompt_type']) ? (string) $config['prompt_type'] : 'audio';
    $option_type = isset($config['option_type']) ? (string) $config['option_type'] : 'image';
    $require_audio = ll_tools_quiz_requires_audio(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type);
    $require_image = function_exists('ll_tools_quiz_requires_image')
        ? ll_tools_quiz_requires_image(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type)
        : (($prompt_type === 'image') || ($option_type === 'image'));
    $term_id = (int) ($category_context['term_id'] ?? 0);

    $gender_lookup = [];
    foreach ((array) $gender_options as $option) {
        $normalized = strtolower(trim((string) $option));
        if (function_exists('ll_tools_wordset_strip_variation_selectors')) {
            $normalized = ll_tools_wordset_strip_variation_selectors($normalized);
        }
        if ($normalized !== '') {
            $gender_lookup[$normalized] = true;
        }
    }

    $cache_flags = [
        'require_audio' => $require_audio,
        'require_image' => $require_image,
        'term_slug' => (string) ($category_context['slug'] ?? ''),
        'gender_options' => array_keys($gender_lookup),
        'include_pos' => true,
        'include_gender' => true,
        'source_complete_schema' => 2,
    ];
    $rows_cache_key = ll_tools_get_words_cache_key($term_id, $wordset_terms, $prompt_type, $option_type, $cache_flags);
    $count_cache_key = 'll_wc_gender_count_' . md5($rows_cache_key . '|v2');
    $count_cache_group = 'll_tools_words_count';
    $cache_ttl = 6 * HOUR_IN_SECONDS;

    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);
    if (array_key_exists($count_cache_key, $request_cache)) {
        return (int) $request_cache[$count_cache_key];
    }

    $cached_count = wp_cache_get($count_cache_key, $count_cache_group);
    if ($cached_count === false) {
        $cached_count = get_transient($count_cache_key);
    }
    if (is_array($cached_count) && isset($cached_count['__ll_words_count_cache_format']) && (int) $cached_count['__ll_words_count_cache_format'] === 1) {
        $count = isset($cached_count['count']) ? max(0, (int) $cached_count['count']) : 0;
        $request_cache[$count_cache_key] = $count;
        return $count;
    }

    $count_gender_rows = static function (array $rows) use ($gender_lookup): int {
        $count = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $part_of_speech = isset($row['part_of_speech']) && is_array($row['part_of_speech'])
                ? array_map('sanitize_key', $row['part_of_speech'])
                : [];
            if (!in_array('noun', $part_of_speech, true)) {
                continue;
            }

            $gender = strtolower(trim((string) ($row['grammatical_gender'] ?? '')));
            if ($gender === '' || (!empty($gender_lookup) && !isset($gender_lookup[$gender]))) {
                continue;
            }

            $count++;
        }

        return $count;
    };

    $cached_rows = wp_cache_get($rows_cache_key, 'll_tools_words');
    if ($cached_rows === false) {
        $cached_rows = get_transient($rows_cache_key);
    }
    if ($cached_rows !== false) {
        if (
            is_array($cached_rows)
            && isset($cached_rows['__ll_words_cache_format'])
            && (int) $cached_rows['__ll_words_cache_format'] === 3
            && isset($cached_rows['rows'])
            && is_array($cached_rows['rows'])
        ) {
            $count = $count_gender_rows($cached_rows['rows']);
            $payload = [
                '__ll_words_count_cache_format' => 1,
                'count' => (int) $count,
            ];
            $request_cache[$count_cache_key] = (int) $count;
            wp_cache_set($count_cache_key, $payload, $count_cache_group, $cache_ttl);
            if ((bool) apply_filters(
                'll_tools_words_count_persist_transient',
                true,
                'gender',
                $count_cache_key,
                $term_id,
                $wordset_terms
            )) {
                set_transient($count_cache_key, $payload, $cache_ttl);
            }
            return (int) $count;
        }
        wp_cache_delete($rows_cache_key, 'll_tools_words');
        delete_transient($rows_cache_key);
    }

    $args = [
        'post_type'      => 'words',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'suppress_filters' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'tax_query'      => [[
            'taxonomy' => 'word-category',
            'field'    => (string) ($category_context['query_field'] ?? 'name'),
            'terms'    => $category_context['query_terms'] ?? '',
            'include_children' => false,
        ]],
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'cache_results'  => false,
    ];

    if (!empty($wordset_terms)) {
        $args['tax_query'][] = [
            'taxonomy' => 'wordset',
            'field'    => 'term_id',
            'terms'    => $wordset_terms,
        ];
        $args['tax_query']['relation'] = 'AND';
    }

    global $wpdb;
    $wpdb->last_error = '';
    $query = new WP_Query($args);
    $sources_complete = $wpdb->last_error === '';
    $word_ids = array_values(array_filter(array_map('intval', (array) $query->posts), static function (int $post_id): bool {
        return $post_id > 0;
    }));
    if (empty($word_ids)) {
        $complete = $sources_complete;
        if ($sources_complete) {
            $payload = [
                '__ll_words_count_cache_format' => 1,
                'count' => 0,
            ];
            $request_cache[$count_cache_key] = 0;
            wp_cache_set($count_cache_key, $payload, $count_cache_group, $cache_ttl);
            if ((bool) apply_filters(
                'll_tools_words_count_persist_transient',
                true,
                'gender',
                $count_cache_key,
                $term_id,
                $wordset_terms
            )) {
                set_transient($count_cache_key, $payload, $cache_ttl);
            }
        }
        return 0;
    }

    $wpdb->last_error = '';
    update_meta_cache('post', $word_ids);
    $sources_complete = $sources_complete && $wpdb->last_error === '';
    $audio_complete = true;
    $has_audio_by_word = $require_audio
        ? ll_tools_get_word_audio_presence_map($word_ids, $audio_complete)
        : [];
    $sources_complete = $sources_complete && $audio_complete;
    $image_complete = true;
    $has_image_by_word = $require_image
        ? ll_tools_get_word_effective_image_presence_map($word_ids, $image_complete)
        : [];
    $sources_complete = $sources_complete && $image_complete;
    $part_of_speech_complete = true;
    $part_of_speech_by_word = ll_tools_get_object_term_slugs_map(
        $word_ids,
        'part_of_speech',
        $part_of_speech_complete
    );
    $sources_complete = $sources_complete && $part_of_speech_complete;

    $count = 0;
    foreach ($word_ids as $word_id) {
        if ($require_audio && empty($has_audio_by_word[$word_id])) {
            continue;
        }
        if ($require_image && empty($has_image_by_word[$word_id])) {
            continue;
        }

        $part_of_speech = isset($part_of_speech_by_word[$word_id]) && is_array($part_of_speech_by_word[$word_id])
            ? $part_of_speech_by_word[$word_id]
            : [];
        if (!in_array('noun', $part_of_speech, true)) {
            continue;
        }

        $gender_raw = (string) get_post_meta($word_id, 'll_grammatical_gender', true);
        $gender_label = function_exists('ll_tools_wordset_normalize_gender_value_for_options')
            ? ll_tools_wordset_normalize_gender_value_for_options($gender_raw, $gender_options)
            : trim($gender_raw);
        $gender = strtolower(trim((string) $gender_label));
        if ($gender === '' || (!empty($gender_lookup) && !isset($gender_lookup[$gender]))) {
            continue;
        }

        $count++;
    }

    $payload = [
        '__ll_words_count_cache_format' => 1,
        'count' => (int) $count,
    ];
    $complete = $sources_complete;
    if (!$sources_complete) {
        return $count;
    }
    $request_cache[$count_cache_key] = (int) $count;
    wp_cache_set($count_cache_key, $payload, $count_cache_group, $cache_ttl);
    if ((bool) apply_filters(
        'll_tools_words_count_persist_transient',
        true,
        'gender',
        $count_cache_key,
        $term_id,
        $wordset_terms
    )) {
        set_transient($count_cache_key, $payload, $cache_ttl);
    }

    return $count;
}

/** Query the exact published vocabulary relationships after the caller establishes class/term visibility. */
function ll_tools_exact_vocabulary_tax_query(WP_Term $category, int $wordset_id): ?array {
    $wordset = get_term($wordset_id, 'wordset');
    if ($category->taxonomy !== 'word-category' || !($wordset instanceof WP_Term)) { return null; }
    // term_id expansion runs the dashboard's managed-wordset picker filter, even in admin-post.
    // These existing taxonomy IDs identify the same two relationships without enumerating terms.
    return [
        'relation' => 'AND',
        ['taxonomy' => 'word-category', 'field' => 'term_taxonomy_id', 'terms' => [(int) $category->term_taxonomy_id], 'include_children' => false],
        ['taxonomy' => 'wordset', 'field' => 'term_taxonomy_id', 'terms' => [(int) $wordset->term_taxonomy_id], 'include_children' => false],
    ];
}

function ll_get_words_by_category($categoryName, $displayMode = 'image', $wordset_id = null, $quiz_config = [], ?bool &$complete = null) {
    global $wpdb;

    $complete = true;
    $sources_complete = true;
    $category_context = ll_tools_get_word_category_query_context($categoryName);
    $wordset_terms = [];
    $requested_wordset_terms = [];
    if (!empty($wordset_id)) {
        $wordset_terms = is_array($wordset_id) ? array_map('intval', $wordset_id) : [(int) $wordset_id];
        $wordset_terms = array_filter($wordset_terms, function ($id) { return $id > 0; });
        $requested_wordset_terms = $wordset_terms;
        if (function_exists('ll_tools_filter_viewable_wordset_ids')) {
            $visibility_complete = true;
            $wordset_terms = ll_tools_filter_viewable_wordset_ids(
                $wordset_terms,
                (int) get_current_user_id(),
                $visibility_complete
            );
            if (!$visibility_complete) {
                $complete = false;
                return [];
            }
        }
        if (!empty($requested_wordset_terms) && empty($wordset_terms)) {
            return [];
        }
    }

    $category_context = ll_tools_remap_word_category_query_context_for_wordset($category_context, $wordset_terms);
    $term = $category_context['term'];
    if ($term instanceof WP_Term && function_exists('ll_tools_user_can_view_category')) {
        $visibility_complete = true;
        $can_view_category = ll_tools_user_can_view_category($term, 0, $visibility_complete);
        if (!$visibility_complete) {
            $complete = false;
            return [];
        }
        if (!$can_view_category) {
            return [];
        }
    }

    $config = $quiz_config;
    $skip_merge = !empty($quiz_config['__skip_quiz_config_merge']);
    if ($term instanceof WP_Term && !$skip_merge) {
        $config_complete = true;
        $config = array_merge(ll_tools_get_category_quiz_config($term, $config_complete), (array) $quiz_config);
        if (!$config_complete) {
            $complete = false;
            return [];
        }
    }
    $presentation_complete = true;
    $config = ll_tools_apply_wordset_quiz_presentation_overrides(
        $config,
        $wordset_terms,
        $presentation_complete
    );
    if (!$presentation_complete) {
        $complete = false;
        return [];
    }

    $use_titles  = !empty($config['use_titles']);
    $store_in_title_override = $use_titles ? true : null;
    $prompt_type = isset($config['prompt_type']) ? (string) $config['prompt_type'] : 'audio';
    $option_type = isset($config['option_type']) ? (string) $config['option_type'] : $displayMode;
    $require_audio = ll_tools_quiz_requires_audio(['prompt_type' => $prompt_type, 'option_type' => $option_type], $option_type);
    $option_requires_audio = in_array($option_type, ['audio', 'text_audio'], true);
    $prompt_text_type = ll_tools_get_quiz_prompt_text_type($prompt_type, $use_titles);
    $require_prompt_image = ll_tools_quiz_prompt_type_has_image($prompt_type);
    $require_option_image = ll_tools_quiz_option_type_has_image($option_type);
    $track_prompt_card_support_only = !empty($config['sign_language_mode']) && $require_prompt_image;
    $eligibility_projection = !empty($config['__eligibility_projection']);
    $skip_image_similarity_pairs = !empty($config['__skip_image_similarity_pairs']);
    $candidate_word_ids = [];
    if (isset($config['__candidate_word_ids']) && is_array($config['__candidate_word_ids'])) {
        $candidate_word_ids = array_values(array_unique(array_filter(array_map('intval', $config['__candidate_word_ids']), static function (int $word_id): bool {
            return $word_id > 0;
        })));
    }
    $candidate_word_lookup = !empty($candidate_word_ids) ? array_fill_keys($candidate_word_ids, true) : [];
    $disable_words_cache = !empty($candidate_word_ids);
    $term_id = (int) ($category_context['term_id'] ?? 0);
    $cache_flags = [
        'require_audio'        => $require_audio,
        'require_prompt_image' => $require_prompt_image,
        'require_option_image' => $require_option_image,
        'use_titles'           => $use_titles,
        // Include term identity so in-request static cache rows do not bleed across
        // test cases when term IDs are recycled after DB resets.
        'term_slug'            => (string) ($category_context['slug'] ?? ''),
        // Bump when text label source-selection logic changes so stale cached rows are bypassed.
        'text_label_schema'    => 8,
        'prompt_card_schema'   => 5,
        'wordset_sign_language_mode' => !empty($config['sign_language_mode']),
        'image_animation_meta' => true,
        'masked_image_url'     => function_exists('ll_tools_should_use_masked_image_proxy')
            ? ll_tools_should_use_masked_image_proxy()
            : true,
        'include_pos'          => true,
        'include_gender'       => true,
        'include_plurality'    => true,
        'source_complete_schema' => 2,
    ];
    if (!$eligibility_projection && $require_option_image) {
        $cache_flags['picture_answer_rule_schema'] = 1;
    }
    $cache_key = ll_tools_get_words_cache_key($term_id, $wordset_terms, $prompt_type, $option_type, $cache_flags);
    $cache_ttl = 6 * HOUR_IN_SECONDS;

    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);
    if (!$disable_words_cache && isset($request_cache[$cache_key])) {
        return $request_cache[$cache_key];
    }

    $cached = false;
    if (!$disable_words_cache) {
        $cached = wp_cache_get($cache_key, 'll_tools_words');
        if ($cached === false) {
            $cached = get_transient($cache_key);
        }
    }
    if (!$disable_words_cache && $cached !== false) {
        if (
            is_array($cached)
            && isset($cached['__ll_words_cache_format'])
            && (int) $cached['__ll_words_cache_format'] === 3
            && isset($cached['rows'])
            && is_array($cached['rows'])
        ) {
            $request_cache[$cache_key] = $cached['rows'];
            return $cached['rows'];
        }

        wp_cache_delete($cache_key, 'll_tools_words');
        delete_transient($cache_key);
    }

    $args = [
        'post_type'      => 'words',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'suppress_filters' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'tax_query'      => [[
            'taxonomy' => 'word-category',
            'field'    => (string) ($category_context['query_field'] ?? 'name'),
            'terms'    => $category_context['query_terms'] ?? '',
            'include_children' => false,
        ]],
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'cache_results'  => false,
    ];

    if (!empty($wordset_terms)) {
        $args['tax_query'][] = [
            'taxonomy' => 'wordset',
            'field'    => 'term_id',
            'terms'    => $wordset_terms,
        ];
        $args['tax_query']['relation'] = 'AND';
    }
    if (!empty($candidate_word_ids)) {
        $args['post__in'] = $candidate_word_ids;
        $args['orderby'] = 'post__in';
    }

    if (!empty($config['__class_assignment_vocabulary'])) {
        $exact = $term instanceof WP_Term && count($wordset_terms) === 1 && $candidate_word_ids
            ? ll_tools_exact_vocabulary_tax_query($term, (int) reset($wordset_terms)) : null;
        if ($exact === null) { $complete = false; return []; }
        $args['tax_query'] = $exact;
    }

    $wpdb->last_error = '';
    $query = new WP_Query($args);
    $sources_complete = $sources_complete && $wpdb->last_error === '';
    $primary_word_ids = array_values(array_filter(array_map('intval', (array) $query->posts), static function (int $post_id): bool {
        return $post_id > 0;
    }));

    $prompt_card_post_ids = [];
    $prompt_cards = [];
    $prompt_card_support_word_ids = [];
    $prompt_card_support_owner_map = [];
    $prompt_card_support_role_map = [];
    $register_prompt_card_support_word = static function (int $word_id, int $prompt_card_id, string $role) use (
        $track_prompt_card_support_only,
        &$prompt_card_support_owner_map,
        &$prompt_card_support_role_map
    ): void {
        if (!$track_prompt_card_support_only || $word_id <= 0 || $prompt_card_id <= 0) {
            return;
        }

        $role = sanitize_key($role);
        if ($role === '') {
            return;
        }

        if (!isset($prompt_card_support_owner_map[$word_id])) {
            $prompt_card_support_owner_map[$word_id] = [];
        }
        $prompt_card_support_owner_map[$word_id][$prompt_card_id] = true;

        if (!isset($prompt_card_support_role_map[$word_id])) {
            $prompt_card_support_role_map[$word_id] = [];
        }
        $prompt_card_support_role_map[$word_id][$role] = true;
    };
    if (function_exists('ll_tools_get_prompt_card_reference_data_for_category_context')) {
        $prompt_cards_complete = true;
        $prompt_card_rows = isset($config['__prompt_card_reference_rows']) && is_array($config['__prompt_card_reference_rows'])
            ? $config['__prompt_card_reference_rows']
            : ll_tools_get_prompt_card_reference_data_for_category_context(
                $category_context,
                $wordset_terms,
                true,
                $prompt_cards_complete
            );
        $sources_complete = $sources_complete && $prompt_cards_complete;
        foreach ($prompt_card_rows as $card) {
            if (!is_array($card)) {
                continue;
            }

            $prompt_card_id = (int) ($card['id'] ?? 0);
            if ($prompt_card_id <= 0) {
                continue;
            }

            if (empty($card) || empty($card['correct_answer_word_id'])) {
                continue;
            }

            $correct_answer_word_id = (int) $card['correct_answer_word_id'];
            if (!empty($candidate_word_lookup) && empty($candidate_word_lookup[$correct_answer_word_id])) {
                continue;
            }

            $wpdb->last_error = '';
            $card['prompt_text'] = trim((string) get_post_meta(
                $prompt_card_id,
                defined('LL_TOOLS_PROMPT_CARD_PROMPT_TEXT_META_KEY') ? LL_TOOLS_PROMPT_CARD_PROMPT_TEXT_META_KEY : '_ll_prompt_card_prompt_text',
                true
            ));
            $sources_complete = $sources_complete && $wpdb->last_error === '';
            $wpdb->last_error = '';
            $card['track_answer_word_progress'] = ll_tools_prompt_card_tracks_answer_word_progress($prompt_card_id);
            $sources_complete = $sources_complete && $wpdb->last_error === '';

            $prompt_cards[] = $card;
            $prompt_card_post_ids[] = $prompt_card_id;
            $prompt_card_support_word_ids[] = $correct_answer_word_id;
            $register_prompt_card_support_word($correct_answer_word_id, $prompt_card_id, 'correct');
            if (!empty($card['prompt_image_word_id'])) {
                $prompt_image_word_id = (int) $card['prompt_image_word_id'];
                $prompt_card_support_word_ids[] = $prompt_image_word_id;
                $register_prompt_card_support_word($prompt_image_word_id, $prompt_card_id, 'prompt');
            }
            if (!empty($card['wrong_answer_word_ids']) && is_array($card['wrong_answer_word_ids'])) {
                foreach ($card['wrong_answer_word_ids'] as $wrong_word_id) {
                    $wrong_word_id = (int) $wrong_word_id;
                    $prompt_card_support_word_ids[] = $wrong_word_id;
                    $register_prompt_card_support_word($wrong_word_id, $prompt_card_id, 'wrong');
                }
            }
        }
    }

    $all_word_ids = array_values(array_unique(array_filter(array_merge(
        $primary_word_ids,
        array_map('intval', $prompt_card_support_word_ids)
    ), static function (int $post_id): bool {
        return $post_id > 0;
    })));
    $primary_word_lookup = array_fill_keys($primary_word_ids, true);

    if (!empty($all_word_ids)) {
        foreach (array_chunk($all_word_ids, 500) as $word_id_chunk) {
            $wpdb->last_error = '';
            if (function_exists('_prime_post_caches')) {
                _prime_post_caches($word_id_chunk, false, false);
            }
            update_meta_cache('post', $word_id_chunk);
            $sources_complete = $sources_complete && $wpdb->last_error === '';
        }
    }

    $display_text_complete = true;
    $display_text_by_word = !empty($all_word_ids) ? ll_tools_get_word_display_text_map($all_word_ids, $store_in_title_override, $display_text_complete) : [];
    $sources_complete = $sources_complete && $display_text_complete;
    $category_names_complete = true;
    $category_names_by_word = !$eligibility_projection && !empty($all_word_ids) ? ll_tools_get_object_term_names_map($all_word_ids, 'word-category', $category_names_complete) : [];
    $sources_complete = $sources_complete && $category_names_complete;
    $wordset_terms_complete = true;
    $wordset_ids_by_word = !$eligibility_projection && !empty($all_word_ids) ? ll_tools_get_object_term_ids_map($all_word_ids, 'wordset', $wordset_terms_complete) : [];
    $sources_complete = $sources_complete && $wordset_terms_complete;
    $part_of_speech_complete = true;
    $part_of_speech_by_word = !$eligibility_projection && !empty($all_word_ids) ? ll_tools_get_object_term_slugs_map($all_word_ids, 'part_of_speech', $part_of_speech_complete) : [];
    $sources_complete = $sources_complete && $part_of_speech_complete;
    $prompt_card_categories_complete = true;
    $prompt_card_category_names_by_card = !$eligibility_projection && !empty($prompt_card_post_ids) ? ll_tools_get_object_term_names_map($prompt_card_post_ids, 'word-category', $prompt_card_categories_complete) : [];
    $sources_complete = $sources_complete && $prompt_card_categories_complete;
    $prompt_card_wordsets_complete = true;
    $prompt_card_wordset_ids_by_card = !$eligibility_projection && !empty($prompt_card_post_ids) ? ll_tools_get_object_term_ids_map($prompt_card_post_ids, 'wordset', $prompt_card_wordsets_complete) : [];
    $sources_complete = $sources_complete && $prompt_card_wordsets_complete;

    $audio_posts_by_word = [];
    $recording_types_by_audio = [];
    $audio_presence_by_word = [];
    if (!empty($all_word_ids) && $eligibility_projection && ($require_audio || $option_requires_audio)) {
        $audio_presence_complete = true;
        $audio_presence_by_word = ll_tools_get_word_audio_presence_map($all_word_ids, $audio_presence_complete);
        $sources_complete = $sources_complete && $audio_presence_complete;
    } elseif (!empty($all_word_ids) && !$eligibility_projection) {
        $all_audio_posts = [];
        foreach (array_chunk($all_word_ids, 250) as $word_id_chunk) {
            $wpdb->last_error = '';
            $audio_chunk = get_posts([
                'post_type'              => 'word_audio',
                'post_parent__in'         => $word_id_chunk,
                'post_status'            => 'publish',
                'posts_per_page'         => -1,
                'suppress_filters'       => true,
                'orderby'                => 'date',
                'order'                  => 'DESC',
                'no_found_rows'          => true,
                'cache_results'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);
            $sources_complete = $sources_complete && $wpdb->last_error === '';
            if (!empty($audio_chunk)) {
                $all_audio_posts = array_merge($all_audio_posts, (array) $audio_chunk);
            }
        }

        if (!empty($all_audio_posts)) {
            $audio_ids = array_values(array_filter(array_map(static function ($post): int {
                return ($post instanceof WP_Post) ? (int) $post->ID : 0;
            }, (array) $all_audio_posts), static function (int $post_id): bool {
                return $post_id > 0;
            }));

            if (!empty($audio_ids)) {
                foreach (array_chunk($audio_ids, 500) as $audio_id_chunk) {
                    $wpdb->last_error = '';
                    if (function_exists('_prime_post_caches')) {
                        _prime_post_caches($audio_id_chunk, false, false);
                    }
                    update_meta_cache('post', $audio_id_chunk);
                    $sources_complete = $sources_complete && $wpdb->last_error === '';
                }
                $recording_types_complete = true;
                $recording_types_by_audio = ll_tools_get_object_term_slugs_map($audio_ids, 'recording_type', $recording_types_complete);
                $sources_complete = $sources_complete && $recording_types_complete;
            }

            foreach ($all_audio_posts as $audio_post) {
                if (!($audio_post instanceof WP_Post)) {
                    continue;
                }
                $parent_id = (int) $audio_post->post_parent;
                if ($parent_id <= 0) {
                    continue;
                }
                if (!isset($audio_posts_by_word[$parent_id])) {
                    $audio_posts_by_word[$parent_id] = [];
                }
                $audio_posts_by_word[$parent_id][] = $audio_post;
            }
        }
    }

    $word_ids = $primary_word_ids;

    $words = [];
    $renderable_words_by_id = [];
    $group_maps = [
        'group_map' => [],
        'blocked_map' => [],
        'blocked_map_by_recording_type' => [],
        'similar_image_override_map' => [],
        'similar_image_allowed_map' => [],
    ];
    $rules_wordset_id = (count($wordset_terms) === 1) ? (int) $wordset_terms[0] : 0;
    if (!$eligibility_projection && $rules_wordset_id > 0 && $term_id > 0 && function_exists('ll_tools_get_word_option_maps')) {
        $wpdb->last_error = '';
        $group_maps = ll_tools_get_word_option_maps($rules_wordset_id, $term_id);
        $sources_complete = $sources_complete && $wpdb->last_error === '';
    }
    $group_map = $group_maps['group_map'] ?? [];
    $blocked_map = $group_maps['blocked_map'] ?? [];
    $blocked_map_by_recording_type = $group_maps['blocked_map_by_recording_type'] ?? [];
    $similar_image_override_map = $group_maps['similar_image_override_map'] ?? [];
    $similar_image_allowed_map = $group_maps['similar_image_allowed_map'] ?? [];
    if (function_exists('ll_tools_specific_wrong_answer_owner_map_initialize_empty_if_unused')) {
        ll_tools_specific_wrong_answer_owner_map_initialize_empty_if_unused();
    }
    $specific_wrong_owner_complete = true;
    if (function_exists('ll_tools_get_specific_wrong_answer_owner_scope')) {
        $specific_wrong_owner_scope = ll_tools_get_specific_wrong_answer_owner_scope($word_ids);
        $specific_wrong_owner_map = isset($specific_wrong_owner_scope['owner_map']) && is_array($specific_wrong_owner_scope['owner_map'])
            ? $specific_wrong_owner_scope['owner_map']
            : [];
        $specific_wrong_owner_complete = !empty($specific_wrong_owner_scope['complete']);
    } elseif (function_exists('ll_tools_get_specific_wrong_answer_owner_map')) {
        unset($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete']);
        $specific_wrong_owner_map = ll_tools_get_specific_wrong_answer_owner_map($word_ids);
        $specific_wrong_owner_complete = !empty($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete']);
    } else {
        $specific_wrong_owner_map = [];
    }
    $sources_complete = $sources_complete && $specific_wrong_owner_complete;

    $merge_positive_ids = static function (...$lists): array {
        $merged = [];
        $seen = [];
        foreach ($lists as $list) {
            foreach ((array) $list as $value) {
                $id = (int) $value;
                if ($id <= 0 || isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $merged[] = $id;
            }
        }
        return $merged;
    };

    $legacy_image_lookups_remaining = max(0, min(500, (int) apply_filters(
        'll_tools_quiz_legacy_image_lookup_limit',
        100,
        count($all_word_ids)
    )));
    $images_required = $require_prompt_image || $require_option_image;
    $include_option_image_keys = !$eligibility_projection && $require_option_image;
    $image_keys_by_word = [];
    $blocked_word_image_keys = static function (int $blocked_id) use (&$image_keys_by_word, &$legacy_image_lookups_remaining, &$sources_complete): array {
        if (!isset($image_keys_by_word[$blocked_id])) {
            $attachment_id = 0;
            if (get_post_status($blocked_id) === 'publish') {
                $attachment_id = ll_tools_get_effective_word_image_attachment_id_for_word($blocked_id);
                if (!$attachment_id && $legacy_image_lookups_remaining > 0) {
                    $legacy_image_lookups_remaining--;
                    $attachment_id = ll_tools_get_effective_word_image_attachment_id_for_word($blocked_id, true);
                } elseif (!$attachment_id) {
                    $sources_complete = false;
                }
            }
            $image_keys_by_word[$blocked_id] = ll_tools_get_attachment_image_identity_keys($attachment_id);
        }
        return $image_keys_by_word[$blocked_id];
    };
    $blocked_option_image_keys = static function (array $blocked_ids) use ($blocked_word_image_keys, &$sources_complete, $wpdb): array {
        $keys = [];
        foreach ($blocked_ids as $blocked_id) {
            foreach ($blocked_word_image_keys($blocked_id) as $image_key) {
                $keys[$image_key] = true;
            }
            $sources_complete = $sources_complete && $wpdb->last_error === '';
        }
        return array_keys($keys);
    };

    $build_word_row = function (int $word_id) use (
        $display_text_by_word,
        $term_id,
        $option_type,
        $audio_posts_by_word,
        $recording_types_by_audio,
        $audio_presence_by_word,
        $wordset_ids_by_word,
        $category_names_by_word,
        $part_of_speech_by_word,
        $group_map,
        $blocked_map,
        $blocked_map_by_recording_type,
        $similar_image_allowed_map,
        $specific_wrong_owner_map,
        $prompt_card_support_owner_map,
        $prompt_card_support_role_map,
        $prompt_text_type,
        $images_required,
        $include_option_image_keys,
        $blocked_option_image_keys,
        $merge_positive_ids,
        $eligibility_projection,
        &$image_keys_by_word,
        &$legacy_image_lookups_remaining,
        &$sources_complete,
        $wpdb
    ): array {
        $display_values = isset($display_text_by_word[$word_id]) && is_array($display_text_by_word[$word_id])
            ? $display_text_by_word[$word_id]
            : [];
        $raw_post_title = trim((string) ($display_values['raw_title'] ?? ''));
        $image_size = apply_filters('ll_tools_quiz_image_size', 'full', $word_id, $term_id, $option_type);
        $image_size = $image_size ? sanitize_key($image_size) : 'full';
        if ($image_size === '') {
            $image_size = 'full';
        }
        $wpdb->last_error = '';
        if (($eligibility_projection && !$images_required)) {
            $image_data = ['attachment_id' => 0, 'url' => ''];
        } elseif (function_exists('ll_tools_get_effective_word_image_data_for_word')) {
            $image_data = ll_tools_get_effective_word_image_data_for_word($word_id, $image_size, false);
        } else {
            $image_data = [
                'attachment_id' => (int) get_post_meta($word_id, '_thumbnail_id', true),
                'url' => '',
            ];
        }
        $sources_complete = $sources_complete && $wpdb->last_error === '';
        if (
            $images_required
            && empty($image_data['attachment_id'])
            && function_exists('ll_tools_get_effective_word_image_data_for_word')
        ) {
            if ($legacy_image_lookups_remaining > 0) {
                $legacy_image_lookups_remaining--;
                $wpdb->last_error = '';
                $image_data = ll_tools_get_effective_word_image_data_for_word($word_id, $image_size, true);
                $sources_complete = $sources_complete && $wpdb->last_error === '';
            } else {
                // Do not turn an unbounded legacy title/category search into a
                // page-load cost. Incomplete rows remain usable for this
                // response but are never stored as a durable empty image set.
                $sources_complete = false;
            }
        }
        $image_id = (int) ($image_data['attachment_id'] ?? 0);
        $image = (string) ($image_data['url'] ?? '');
        $image_is_animated_webp = $image_id > 0 && function_exists('ll_tools_is_attachment_animated_webp')
            ? ll_tools_is_attachment_animated_webp((int) $image_id)
            : false;
        $option_image_hash = '';
        if (
            !$eligibility_projection
            && $image_id > 0
            && ll_tools_quiz_option_type_has_image($option_type)
            && function_exists('ll_tools_get_attachment_image_hash')
        ) {
            $wpdb->last_error = '';
            $option_image_hash = ll_tools_get_attachment_image_hash($image_id);
            $sources_complete = $sources_complete && $wpdb->last_error === '';
        }

        $audio_files = [];
        $recording_texts_by_type = [];
        $recording_text_preferred = [];
        $recording_translations_by_type = [];
        $recording_translation_preferred = [];
        $practice_recording_types = [];
        $audio_posts = isset($audio_posts_by_word[$word_id]) && is_array($audio_posts_by_word[$word_id])
            ? $audio_posts_by_word[$word_id]
            : [];

        $preferred_speaker = ll_tools_get_preferred_speaker_from_audio_posts($audio_posts, $recording_types_by_audio);
        foreach ($audio_posts as $audio_post) {
            $audio_path = get_post_meta($audio_post->ID, 'audio_file_path', true);
            if (!$audio_path) {
                continue;
            }

            $audio_url = ll_tools_resolve_audio_file_url($audio_path);
            $recording_types = isset($recording_types_by_audio[$audio_post->ID]) && is_array($recording_types_by_audio[$audio_post->ID])
                ? $recording_types_by_audio[$audio_post->ID]
                : [];
            $recording_text = trim((string) get_post_meta($audio_post->ID, 'recording_text', true));
            $recording_translation = trim((string) get_post_meta($audio_post->ID, 'recording_translation', true));
            $speaker_uid = (int) get_post_meta($audio_post->ID, 'speaker_user_id', true);
            $audio_attribution = function_exists('ll_tools_get_audio_attribution_meta')
                ? ll_tools_get_audio_attribution_meta((int) $audio_post->ID)
                : [];
            if (!$speaker_uid) {
                $speaker_uid = (int) $audio_post->post_author;
            }
            if (empty($recording_types)) {
                $recording_types = ['unknown'];
            }

            // A recording's exclusions apply only when this exact audio is the prompt.
            $option_blocked_ids = array_values(array_diff(
                $merge_positive_ids(get_post_meta($audio_post->ID, '_ll_quiz_blocked_option_word_ids', true)),
                [$word_id]
            ));
            $option_blocked_image_keys = $include_option_image_keys
                ? $blocked_option_image_keys($option_blocked_ids)
                : [];

            foreach ($recording_types as $recording_type) {
                $recording_type = sanitize_key((string) $recording_type);
                if ($recording_type === '') {
                    continue;
                }

                $entry_text = $recording_text;
                if ($entry_text !== '' && $recording_type === 'isolation' && function_exists('ll_tools_trim_isolation_transcript')) {
                    $entry_text = ll_tools_trim_isolation_transcript($entry_text);
                }

                $audio_entry = [
                    'url' => $audio_url,
                    'recording_type' => $recording_type,
                    'speaker_user_id' => $speaker_uid,
                    'recording_text' => $entry_text,
                    'recording_translation' => $recording_translation,
                ];
                if ($option_blocked_ids) {
                    $audio_entry['option_blocked_ids'] = $option_blocked_ids;
                }
                if ($option_blocked_image_keys) {
                    $audio_entry['option_blocked_image_keys'] = $option_blocked_image_keys;
                }
                foreach ($audio_attribution as $field_key => $field_value) {
                    $field_value = trim((string) $field_value);
                    if ($field_value !== '') {
                        $audio_entry[$field_key] = $field_value;
                    }
                }
                $audio_files[] = $audio_entry;
                $practice_recording_types[$recording_type] = $recording_type;

                $is_preferred_speaker = ($preferred_speaker > 0 && $speaker_uid === $preferred_speaker);
                $existing_text = isset($recording_texts_by_type[$recording_type]) ? (string) $recording_texts_by_type[$recording_type] : '';
                $existing_is_preferred = !empty($recording_text_preferred[$recording_type]);
                $should_replace = !array_key_exists($recording_type, $recording_texts_by_type)
                    || ($existing_text === '' && $entry_text !== '')
                    || (!$existing_is_preferred && $is_preferred_speaker && $entry_text !== '');
                if ($should_replace) {
                    $recording_texts_by_type[$recording_type] = $entry_text;
                    $recording_text_preferred[$recording_type] = $is_preferred_speaker ? 1 : 0;
                }

                $existing_translation = isset($recording_translations_by_type[$recording_type]) ? (string) $recording_translations_by_type[$recording_type] : '';
                $existing_translation_is_preferred = !empty($recording_translation_preferred[$recording_type]);
                $should_replace_translation = !array_key_exists($recording_type, $recording_translations_by_type)
                    || ($existing_translation === '' && $recording_translation !== '')
                    || (!$existing_translation_is_preferred && $is_preferred_speaker && $recording_translation !== '');
                if ($should_replace_translation) {
                    $recording_translations_by_type[$recording_type] = $recording_translation;
                    $recording_translation_preferred[$recording_type] = $is_preferred_speaker ? 1 : 0;
                }
            }
        }

        if (!empty($practice_recording_types)) {
            $practice_recording_types = function_exists('ll_tools_sort_practice_recording_types')
                ? ll_tools_sort_practice_recording_types(array_values($practice_recording_types))
                : array_values($practice_recording_types);
        }

        $prioritized_audio = ll_get_prioritized_audio($audio_posts, $preferred_speaker, $recording_types_by_audio);
        $primary_audio = '';
        if ($prioritized_audio) {
            $audio_path = get_post_meta($prioritized_audio->ID, 'audio_file_path', true);
            if ($audio_path) {
                $primary_audio = ll_tools_resolve_audio_file_url($audio_path);
            }
        }

        $has_audio = $eligibility_projection
            ? !empty($audio_presence_by_word[$word_id])
            : (!empty($primary_audio) || !empty($audio_files));
        $title = $raw_post_title;
        $translation_label = '';
        if (!empty($display_values)) {
            $word_text = trim((string) ($display_values['word_text'] ?? ''));
            $translation_text = trim((string) ($display_values['translation_text'] ?? ''));
            if ($word_text !== '') {
                $title = $word_text;
            }
            if ($translation_text !== '') {
                $translation_label = $translation_text;
            }
        } else {
            $wordset_ids = function_exists('ll_tools_get_post_wordset_ids')
                ? ll_tools_get_post_wordset_ids((int) $word_id)
                : [];
            $word_title_role = function_exists('ll_tools_get_wordset_title_language_role')
                ? ll_tools_get_wordset_title_language_role($wordset_ids)
                : sanitize_key((string) get_option('ll_word_title_language_role', 'target'));
            $candidate_keys = ($word_title_role === 'translation')
                ? ['word_translation', 'translation', 'meaning', 'word_english_meaning']
                : ['word_english_meaning', 'word_translation', 'translation', 'meaning'];
            $translation = '';
            foreach ($candidate_keys as $key) {
                $val = trim((string) get_post_meta($word_id, $key, true));
                if ($val !== '') {
                    $translation = $val;
                    break;
                }
            }
            $translation_label = ($translation !== '') ? html_entity_decode($translation, ENT_QUOTES, 'UTF-8') : '';

            if ($word_title_role === 'translation' && $translation_label !== '') {
                $title = $translation_label;
                $translation_label = $raw_post_title;
            }
        }

        $label = $title;
        if (ll_tools_quiz_option_type_uses_translation_label($option_type) && $translation_label !== '') {
            $label = $translation_label;
        }

        $prompt_label = $title;
        if ($prompt_text_type === 'text_translation' && $translation_label !== '') {
            $prompt_label = $translation_label;
        } elseif ($prompt_text_type === 'text_title') {
            $prompt_label = $title;
        }

        $all_categories = isset($category_names_by_word[$word_id]) && is_array($category_names_by_word[$word_id])
            ? $category_names_by_word[$word_id]
            : [];
        $wordset_ids_for_word = isset($wordset_ids_by_word[$word_id]) && is_array($wordset_ids_by_word[$word_id])
            ? array_values(array_filter(array_map('intval', $wordset_ids_by_word[$word_id]), static function ($id) {
                return $id > 0;
            }))
            : [];
        $part_of_speech = isset($part_of_speech_by_word[$word_id]) && is_array($part_of_speech_by_word[$word_id])
            ? $part_of_speech_by_word[$word_id]
            : [];
        $grammatical_gender = trim((string) get_post_meta($word_id, 'll_grammatical_gender', true));
        $grammatical_plurality = trim((string) get_post_meta($word_id, 'll_grammatical_plurality', true));
        $similar_word_id = get_post_meta($word_id, '_ll_similar_word_id', true);
        if ($similar_word_id === '' || $similar_word_id === null) {
            $similar_word_id = get_post_meta($word_id, 'similar_word_id', true);
        }

        $group_labels = isset($group_map[$word_id]) && is_array($group_map[$word_id]) ? $group_map[$word_id] : [];
        $option_groups = [];
        if ($term_id > 0 && !empty($group_labels)) {
            foreach ($group_labels as $group_label) {
                $group_label = trim((string) $group_label);
                if ($group_label === '') {
                    continue;
                }
                $option_groups[] = $term_id . ':' . $group_label;
            }
        }

        $specific_wrong_answer_ids = function_exists('ll_tools_get_word_specific_wrong_answer_ids')
            ? ll_tools_get_word_specific_wrong_answer_ids($word_id)
            : [];
        $specific_wrong_answer_texts = function_exists('ll_tools_get_word_specific_wrong_answer_texts')
            ? ll_tools_get_word_specific_wrong_answer_texts($word_id)
            : [];
        $specific_wrong_answer_owner_ids = isset($specific_wrong_owner_map[$word_id]) && is_array($specific_wrong_owner_map[$word_id])
            ? array_values(array_filter(array_map('intval', $specific_wrong_owner_map[$word_id]), static function ($id) {
                return $id > 0;
            }))
            : [];
        $is_specific_wrong_answer_only = !empty($specific_wrong_answer_owner_ids)
            && empty($specific_wrong_answer_ids)
            && empty($specific_wrong_answer_texts);
        $prompt_card_support_owner_ids = isset($prompt_card_support_owner_map[$word_id]) && is_array($prompt_card_support_owner_map[$word_id])
            ? array_values(array_filter(array_map('intval', array_keys($prompt_card_support_owner_map[$word_id])), static function ($id) {
                return $id > 0;
            }))
            : [];
        sort($prompt_card_support_owner_ids, SORT_NUMERIC);
        $prompt_card_support_roles = isset($prompt_card_support_role_map[$word_id]) && is_array($prompt_card_support_role_map[$word_id])
            ? array_values(array_filter(array_map('strval', array_keys($prompt_card_support_role_map[$word_id])), static function (string $role): bool {
                return $role !== '';
            }))
            : [];
        sort($prompt_card_support_roles, SORT_STRING);
        $is_prompt_card_support_only = !empty($prompt_card_support_owner_ids);
        $is_prompt_card_answer_option_support = in_array('correct', $prompt_card_support_roles, true)
            || in_array('wrong', $prompt_card_support_roles, true);
        $is_prompt_card_prompt_image_support = in_array('prompt', $prompt_card_support_roles, true)
            && !in_array('correct', $prompt_card_support_roles, true);

        $word_data = [
            'id' => $word_id,
            'title' => $title,
            'translation' => $translation_label,
            'label' => $label,
            'prompt_label' => $prompt_label,
            'specific_wrong_answer_ids' => $specific_wrong_answer_ids,
            'specific_wrong_answer_texts' => $specific_wrong_answer_texts,
            'specific_wrong_answer_owner_ids' => $specific_wrong_answer_owner_ids,
            'is_specific_wrong_answer_only' => $is_specific_wrong_answer_only,
            'prompt_card_support_owner_ids' => $prompt_card_support_owner_ids,
            'prompt_card_support_roles' => $prompt_card_support_roles,
            'is_prompt_card_support_only' => $is_prompt_card_support_only,
            'is_prompt_card_answer_option_support' => $is_prompt_card_answer_option_support,
            'is_prompt_card_prompt_image_support' => $is_prompt_card_prompt_image_support,
            'audio' => $primary_audio,
            'audio_files' => $audio_files,
            'recording_texts_by_type' => $recording_texts_by_type,
            'recording_translations_by_type' => $recording_translations_by_type,
            'practice_recording_types' => $practice_recording_types,
            'preferred_speaker_user_id' => $preferred_speaker,
            'image_attachment_id' => (int) $image_id,
            'image' => $image ?: '',
            'image_is_animated_webp' => $image_is_animated_webp,
            'option_image_source_word_id' => $word_id,
            'option_image_hash' => $option_image_hash,
            'option_image_hash_threshold' => function_exists('ll_tools_get_image_hash_threshold')
                ? max(0, (int) ll_tools_get_image_hash_threshold())
                : 5,
            'option_similar_image_allowed_ids' => isset($similar_image_allowed_map[$word_id])
                ? array_values(array_map('intval', (array) $similar_image_allowed_map[$word_id]))
                : [],
            'all_categories' => $all_categories,
            'part_of_speech' => $part_of_speech,
            'grammatical_gender' => $grammatical_gender,
            'grammatical_plurality' => $grammatical_plurality,
            'similar_word_id' => $similar_word_id ?: '',
            'wordset_ids' => $wordset_ids_for_word,
            'has_audio' => $has_audio,
            'has_image' => ($image_id > 0 && !empty($image)),
            'option_groups' => $option_groups,
            'option_blocked_ids' => isset($blocked_map[$word_id]) ? array_values(array_map('intval', (array) $blocked_map[$word_id])) : [],
            'option_blocked_ids_by_recording_type' => isset($blocked_map_by_recording_type[$word_id]) && is_array($blocked_map_by_recording_type[$word_id])
                ? array_map(static function ($blocked_ids): array {
                    return array_values(array_map('intval', (array) $blocked_ids));
                }, $blocked_map_by_recording_type[$word_id])
                : [],
        ];

        if (function_exists('ll_tools_protect_maqqef_for_display')) {
            $word_data['title'] = ll_tools_protect_maqqef_for_display((string) $word_data['title']);
            $word_data['translation'] = ll_tools_protect_maqqef_for_display((string) $word_data['translation']);
            $word_data['label'] = ll_tools_protect_maqqef_for_display((string) $word_data['label']);
            $word_data['prompt_label'] = ll_tools_protect_maqqef_for_display((string) $word_data['prompt_label']);

            if (!empty($word_data['specific_wrong_answer_texts']) && is_array($word_data['specific_wrong_answer_texts'])) {
                $word_data['specific_wrong_answer_texts'] = array_values(array_map(
                    static function ($value): string {
                        return ll_tools_protect_maqqef_for_display((string) $value);
                    },
                    $word_data['specific_wrong_answer_texts']
                ));
            }

            if (!empty($word_data['recording_translations_by_type']) && is_array($word_data['recording_translations_by_type'])) {
                foreach ($word_data['recording_translations_by_type'] as $recording_type => $value) {
                    $word_data['recording_translations_by_type'][$recording_type] = ll_tools_protect_maqqef_for_display((string) $value);
                }
            }

            if (!empty($word_data['audio_files']) && is_array($word_data['audio_files'])) {
                foreach ($word_data['audio_files'] as $audio_idx => $audio_file) {
                    if (!is_array($audio_file) || !isset($audio_file['recording_translation'])) {
                        continue;
                    }
                    $word_data['audio_files'][$audio_idx]['recording_translation'] = ll_tools_protect_maqqef_for_display((string) $audio_file['recording_translation']);
                }
            }
        }

        $sources_complete = $sources_complete && $wpdb->last_error === '';
        if ($include_option_image_keys) {
            // Use the effective answer image even in a partial candidate page.
            // Only saved manual rules contribute image keys.
            $wpdb->last_error = '';
            $word_data['option_image_keys'] = ll_tools_get_attachment_image_identity_keys($image_id);
            if ($word_data['option_image_keys']) {
                $image_keys_by_word[$word_id] = $word_data['option_image_keys'];
            }
            $word_data['option_blocked_image_keys'] = [];
            $blocks_by_type = ['' => $blocked_map[$word_id] ?? []] + ($blocked_map_by_recording_type[$word_id] ?? []);
            foreach ($blocks_by_type as $recording_type => $blocked_ids) {
                $type_keys = $blocked_option_image_keys($blocked_ids);
                if ($type_keys) {
                    $word_data['option_blocked_image_keys'][$recording_type] = $type_keys;
                }
            }
            $sources_complete = $sources_complete && $wpdb->last_error === '';
        }

        return $word_data;
    };

    foreach ($all_word_ids as $word_id) {
        $word_data = $build_word_row($word_id);
        if (empty($word_data)) {
            continue;
        }

        $renderable_words_by_id[$word_id] = $word_data;
        if (!isset($primary_word_lookup[$word_id])) {
            continue;
        }

        $has_audio = !empty($word_data['has_audio']);
        $has_image = !empty($word_data['has_image']);
        $is_specific_wrong_answer_only = !empty($word_data['is_specific_wrong_answer_only']);
        $label = (string) ($word_data['label'] ?? '');
        $prompt_label = (string) ($word_data['prompt_label'] ?? '');

        if ($require_audio && !$has_audio) {
            if (!$is_specific_wrong_answer_only || $option_requires_audio) {
                continue;
            }
        }
        if (($require_prompt_image || $require_option_image) && !$has_image) {
            if (!$is_specific_wrong_answer_only || $require_option_image) {
                continue;
            }
        }
        if (in_array($option_type, ['text_translation', 'text_title', 'text_audio'], true) && $label === '') {
            continue;
        }
        if ($prompt_text_type !== '' && $prompt_label === '') {
            continue;
        }

        $words[] = $word_data;
    }

    if (!empty($prompt_cards)) {
        $prompt_card_output_rows = [];
        $prompt_card_support_rows = [];
        foreach ($prompt_cards as $card) {
            $prompt_card_id = (int) ($card['id'] ?? 0);
            $answer_word_id = (int) ($card['correct_answer_word_id'] ?? 0);
            if ($prompt_card_id <= 0 || $answer_word_id <= 0) {
                continue;
            }

            $answer_row = isset($renderable_words_by_id[$answer_word_id]) && is_array($renderable_words_by_id[$answer_word_id])
                ? $renderable_words_by_id[$answer_word_id]
                : [];
            if (empty($answer_row)) {
                continue;
            }

            $prompt_image_word_id = (int) ($card['prompt_image_word_id'] ?? 0);
            $prompt_image_row = $prompt_image_word_id > 0 && isset($renderable_words_by_id[$prompt_image_word_id]) && is_array($renderable_words_by_id[$prompt_image_word_id])
                ? $renderable_words_by_id[$prompt_image_word_id]
                : [];
            $card_prompt_audio = trim((string) ($card['prompt_audio_url'] ?? ''));
            $card_prompt_text = trim((string) ($card['prompt_text'] ?? ''));
            if ($card_prompt_text !== '' && function_exists('ll_tools_protect_maqqef_for_display')) {
                $card_prompt_text = ll_tools_protect_maqqef_for_display($card_prompt_text);
            }

            $answer_has_audio = !empty($answer_row['has_audio']);
            $answer_label = (string) ($answer_row['label'] ?? '');
            $answer_image = (string) ($answer_row['image'] ?? '');
            if ($option_requires_audio && !$answer_has_audio) {
                continue;
            }
            if (in_array($option_type, ['text_translation', 'text_title', 'text_audio'], true) && $answer_label === '') {
                continue;
            }
            if ($require_option_image && $answer_image === '') {
                continue;
            }
            if (ll_tools_quiz_prompt_type_has_audio($prompt_type) && $card_prompt_audio === '') {
                continue;
            }
            if ($require_prompt_image && empty($prompt_image_row['image'])) {
                continue;
            }

            $card_category_names = isset($prompt_card_category_names_by_card[$prompt_card_id]) && is_array($prompt_card_category_names_by_card[$prompt_card_id])
                ? array_values(array_filter(array_map('strval', $prompt_card_category_names_by_card[$prompt_card_id])))
                : [];
            if (empty($card_category_names) && $term instanceof WP_Term) {
                $card_category_names = [(string) $term->name];
            }
            $card_wordset_ids = isset($prompt_card_wordset_ids_by_card[$prompt_card_id]) && is_array($prompt_card_wordset_ids_by_card[$prompt_card_id])
                ? array_values(array_filter(array_map('intval', $prompt_card_wordset_ids_by_card[$prompt_card_id]), static function ($id): bool {
                    return $id > 0;
                }))
                : [];
            $merged_wordset_ids = $merge_positive_ids($answer_row['wordset_ids'] ?? [], $card_wordset_ids, $wordset_terms);

            $prompt_row = $answer_row;
            $prompt_row['id'] = $prompt_card_id;
            $prompt_row['is_prompt_card'] = true;
            $prompt_row['prompt_card_id'] = $prompt_card_id;
            $prompt_row['answer_word_id'] = $answer_word_id;
            $prompt_row['option_image_source_word_id'] = $answer_word_id;
            $prompt_row['answer_image'] = $answer_image;
            $prompt_row['answer_image_attachment_id'] = (int) ($answer_row['image_attachment_id'] ?? 0);
            $prompt_row['answer_image_is_animated_webp'] = !empty($answer_row['image_is_animated_webp']);
            $prompt_row['progress_word_id'] = !empty($card['track_answer_word_progress']) ? $answer_word_id : 0;
            $prompt_row['track_answer_word_progress'] = !empty($card['track_answer_word_progress']);
            $prompt_row['specific_wrong_answer_ids'] = array_values(array_filter(array_map('intval', (array) ($card['wrong_answer_word_ids'] ?? [])), static function ($id): bool {
                return $id > 0;
            }));
            $prompt_row['specific_wrong_answer_texts'] = [];
            $prompt_row['specific_wrong_answer_owner_ids'] = [];
            $prompt_row['is_specific_wrong_answer_only'] = false;
            $prompt_row['prompt_card_support_owner_ids'] = [];
            $prompt_row['prompt_card_support_roles'] = [];
            $prompt_row['is_prompt_card_support_only'] = false;
            $prompt_row['is_prompt_card_answer_option_support'] = false;
            $prompt_row['is_prompt_card_prompt_image_support'] = false;
            $prompt_row['prompt_audio'] = $card_prompt_audio;
            $prompt_row['has_prompt_audio'] = ($card_prompt_audio !== '');
            $suppress_sign_language_prompt_instruction = !empty($config['sign_language_mode'])
                && $require_prompt_image
                && ($require_option_image || in_array($option_type, ['text_translation', 'text_title', 'text_audio'], true));
            $prompt_row['prompt_label'] = (!$suppress_sign_language_prompt_instruction && $card_prompt_text !== '')
                ? $card_prompt_text
                : (string) ($answer_row['prompt_label'] ?? '');
            $prompt_row['all_categories'] = !empty($card_category_names) ? $card_category_names : (array) ($answer_row['all_categories'] ?? []);
            $prompt_row['wordset_ids'] = $merged_wordset_ids;
            if (!empty($prompt_image_row['image'])) {
                $prompt_row['image'] = (string) $prompt_image_row['image'];
                $prompt_row['image_attachment_id'] = (int) ($prompt_image_row['image_attachment_id'] ?? 0);
                $prompt_row['image_is_animated_webp'] = !empty($prompt_image_row['image_is_animated_webp']);
                $prompt_row['has_image'] = !empty($prompt_image_row['has_image']);
            }

            $prompt_card_output_rows[] = $prompt_row;

            foreach ((array) ($card['wrong_answer_word_ids'] ?? []) as $wrong_word_id_raw) {
                $wrong_word_id = (int) $wrong_word_id_raw;
                if ($wrong_word_id <= 0 || isset($primary_word_lookup[$wrong_word_id])) {
                    continue;
                }

                $wrong_row = isset($renderable_words_by_id[$wrong_word_id]) && is_array($renderable_words_by_id[$wrong_word_id])
                    ? $renderable_words_by_id[$wrong_word_id]
                    : [];
                if (empty($wrong_row)) {
                    continue;
                }
                if ($option_requires_audio && empty($wrong_row['has_audio'])) {
                    continue;
                }
                if ($require_option_image && empty($wrong_row['image'])) {
                    continue;
                }
                if (in_array($option_type, ['text_translation', 'text_title', 'text_audio'], true) && (string) ($wrong_row['label'] ?? '') === '') {
                    continue;
                }

                if (!isset($prompt_card_support_rows[$wrong_word_id])) {
                    $support_row = $wrong_row;
                    $support_row['specific_wrong_answer_ids'] = [];
                    $support_row['specific_wrong_answer_texts'] = [];
                    $support_row['specific_wrong_answer_owner_ids'] = [$prompt_card_id];
                    $support_row['is_specific_wrong_answer_only'] = true;
                    $support_row['wordset_ids'] = $merge_positive_ids($wrong_row['wordset_ids'] ?? [], $card_wordset_ids, $wordset_terms);
                    $prompt_card_support_rows[$wrong_word_id] = $support_row;
                } else {
                    $prompt_card_support_rows[$wrong_word_id]['specific_wrong_answer_owner_ids'] = $merge_positive_ids(
                        $prompt_card_support_rows[$wrong_word_id]['specific_wrong_answer_owner_ids'] ?? [],
                        [$prompt_card_id]
                    );
                    $prompt_card_support_rows[$wrong_word_id]['wordset_ids'] = $merge_positive_ids(
                        $prompt_card_support_rows[$wrong_word_id]['wordset_ids'] ?? [],
                        $card_wordset_ids,
                        $wordset_terms
                    );
                }
            }
        }

        if (!empty($prompt_card_output_rows)) {
            $words = array_merge($words, $prompt_card_output_rows);
        }
        if (!empty($prompt_card_support_rows)) {
            $words = array_merge($words, array_values($prompt_card_support_rows));
        }
    }

    if (!$eligibility_projection && !$skip_image_similarity_pairs && !empty($words) && ll_tools_quiz_option_type_has_image($option_type) && function_exists('ll_tools_collect_word_image_hashes') && function_exists('ll_tools_find_similar_image_pairs')) {
        $word_ids = array_values(array_unique(array_map(function ($row) {
            return isset($row['id']) ? (int) $row['id'] : 0;
        }, $words)));
        $word_ids = array_values(array_filter($word_ids, function ($id) { return $id > 0; }));
        if (!empty($word_ids)) {
            $wpdb->last_error = '';
            $hashes = ll_tools_collect_word_image_hashes($word_ids);
            $pairs = ll_tools_find_similar_image_pairs($hashes);
            $sources_complete = $sources_complete && $wpdb->last_error === '';
            if (!empty($pairs)) {
                $image_blocked = [];
                foreach ($pairs as $pair) {
                    $a = (int) ($pair['a'] ?? 0);
                    $b = (int) ($pair['b'] ?? 0);
                    if ($a <= 0 || $b <= 0) {
                        continue;
                    }
                    $key = $a . '|' . $b;
                    $match_type = (string) ($pair['match_type'] ?? 'similar_image');
                    if ($match_type !== 'same_image' && isset($similar_image_override_map[$key])) {
                        continue;
                    }
                    if (!isset($image_blocked[$a])) {
                        $image_blocked[$a] = [];
                    }
                    if (!isset($image_blocked[$b])) {
                        $image_blocked[$b] = [];
                    }
                    $image_blocked[$a][$b] = true;
                    $image_blocked[$b][$a] = true;
                }
                foreach ($words as $idx => $row) {
                    $word_id = isset($row['id']) ? (int) $row['id'] : 0;
                    if ($word_id <= 0 || empty($image_blocked[$word_id])) {
                        continue;
                    }
                    $blocked_ids = isset($row['option_blocked_ids']) && is_array($row['option_blocked_ids'])
                        ? $row['option_blocked_ids']
                        : [];
                    $blocked_ids = array_merge($blocked_ids, array_keys($image_blocked[$word_id]));
                    $blocked_ids = array_values(array_unique(array_filter(array_map('intval', $blocked_ids), function ($id) use ($word_id) {
                        return $id > 0 && $id !== $word_id;
                    })));
                    $words[$idx]['option_blocked_ids'] = $blocked_ids;
                }
            }
        }
    }

    $words = ll_tools_normalize_words_audio_urls($words);
    $complete = $sources_complete;
    if (!$disable_words_cache && $sources_complete) {
        $request_cache[$cache_key] = $words;
        $cache_payload = [
            '__ll_words_cache_format' => 3,
            'rows' => $words,
        ];
        wp_cache_set($cache_key, $cache_payload, 'll_tools_words', $cache_ttl);
        set_transient($cache_key, $cache_payload, $cache_ttl);
    }

    return $words;
}

/**
 * Check whether a word has at least one child audio post in the given statuses.
 */
function ll_tools_word_has_audio($word_id, $statuses = ['publish']) {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return false;
    }

    if (is_string($statuses)) {
        $post_status = $statuses;
    } else {
        $post_status = array_values(array_filter(array_map('sanitize_key', (array) $statuses)));
        if (empty($post_status)) {
            $post_status = ['publish'];
        }
    }

    $audio_posts = get_posts([
        'post_type'      => 'word_audio',
        'post_parent'    => $word_id,
        'post_status'    => $post_status,
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'suppress_filters' => true,
    ]);

    return !empty($audio_posts);
}

/**
 * Normalize a recording type slug for audio selection comparisons.
 */
function ll_tools_normalize_word_audio_recording_type_slug($type): string {
    $type = trim((string) $type);
    if ($type === '') {
        return '';
    }

    if (function_exists('ll_tools_normalize_practice_recording_type_slug')) {
        return (string) ll_tools_normalize_practice_recording_type_slug($type);
    }

    return sanitize_title($type);
}

/**
 * Check whether a word_audio post has an allowed post status.
 *
 * @param WP_Post $audio_post
 * @param string|array $post_status
 */
function ll_tools_word_audio_post_matches_status(WP_Post $audio_post, $post_status): bool {
    $current_status = (string) $audio_post->post_status;

    if (is_string($post_status)) {
        if ($post_status === '' || $post_status === 'any') {
            return true;
        }

        return $current_status === $post_status;
    }

    $allowed_statuses = array_values(array_filter(array_map('strval', (array) $post_status)));
    if (empty($allowed_statuses) || in_array('any', $allowed_statuses, true)) {
        return true;
    }

    return in_array($current_status, $allowed_statuses, true);
}

/**
 * Resolve the selected word_audio post for a word.
 *
 * Supports explicit recording selection by exact word_audio post ID or
 * recording type slug. Explicit selectors do not silently fall back to
 * another recording when no match exists.
 *
 * @param int $word_id Parent word post ID. Can be 0 when selecting by exact word_audio ID.
 * @param array $args {
 *     Optional selection arguments.
 *
 *     @type int          $word_audio_id      Exact word_audio post ID to use.
 *     @type string       $recording_type     Recording type slug to use.
 *     @type string|array $post_status        Allowed post status or statuses. Default 'publish'.
 *     @type int|null     $preferred_speaker  Preferred speaker ID for tie-breaking.
 * }
 * @return WP_Post|null
 */
function ll_get_word_audio_post($word_id, array $args = []) {
    $word_id = (int) $word_id;
    $args = wp_parse_args($args, [
        'word_audio_id' => 0,
        'recording_type' => '',
        'post_status' => 'publish',
        'preferred_speaker' => null,
    ]);

    $word_audio_id = (int) ($args['word_audio_id'] ?? 0);
    if ($word_audio_id > 0) {
        $audio_post = get_post($word_audio_id);
        if (
            !($audio_post instanceof WP_Post)
            || $audio_post->post_type !== 'word_audio'
            || !ll_tools_word_audio_post_matches_status($audio_post, $args['post_status'])
        ) {
            return null;
        }

        if ($word_id > 0 && (int) $audio_post->post_parent !== $word_id) {
            return null;
        }

        return $audio_post;
    }

    if ($word_id <= 0) {
        return null;
    }

    $audio_posts = get_posts([
        'post_type' => 'word_audio',
        'post_parent' => $word_id,
        'post_status' => $args['post_status'],
        'posts_per_page' => -1,
        'orderby' => 'date',
        'order' => 'DESC',
    ]);

    if (empty($audio_posts)) {
        return null;
    }

    $recording_type = ll_tools_normalize_word_audio_recording_type_slug($args['recording_type'] ?? '');
    if ($recording_type !== '') {
        $matching_audio_posts = [];

        foreach ($audio_posts as $audio_post) {
            $recording_types = wp_get_post_terms($audio_post->ID, 'recording_type', ['fields' => 'slugs']);
            if (is_wp_error($recording_types) || empty($recording_types)) {
                continue;
            }

            foreach ((array) $recording_types as $type_slug) {
                if (ll_tools_normalize_word_audio_recording_type_slug($type_slug) === $recording_type) {
                    $matching_audio_posts[] = $audio_post;
                    break;
                }
            }
        }

        if (empty($matching_audio_posts)) {
            return null;
        }

        $audio_posts = $matching_audio_posts;
    }

    $preferred_speaker = $args['preferred_speaker'];
    if ($preferred_speaker === null || $preferred_speaker === '') {
        $preferred_speaker = null;
    } else {
        $preferred_speaker = (int) $preferred_speaker;
    }

    return ll_get_prioritized_audio($audio_posts, $preferred_speaker);
}

/**
 * Get a default audio URL for a word.
 *
 * Default priority is isolation-first for non-practice flows:
 * isolation > introduction > question > in sentence > any other.
 *
 * Practice prompt audio ordering is handled in the flashcard JS mode layer.
 *
 * @param int $word_id
 * @param array $args Optional selection arguments accepted by ll_get_word_audio_post().
 * @return string
 */
function ll_get_word_audio_url($word_id, array $args = []) {
    $audio_post = ll_get_word_audio_post($word_id, $args);
    if (!$audio_post instanceof WP_Post) {
        return '';
    }

    $audio_path = get_post_meta($audio_post->ID, 'audio_file_path', true);
    if (!$audio_path) {
        return '';
    }

    return ll_tools_resolve_audio_file_url($audio_path);
}

/**
 * Select the highest priority audio from an array of word_audio posts
 *
 * Default priority is isolation-first for non-practice flows:
 * isolation > introduction > question > in sentence > any other.
 *
 * Practice prompt audio ordering is handled in the flashcard JS mode layer.
 *
 * @param array    $audio_posts Array of word_audio post objects
 * @param int|null $preferred_speaker Preferred speaker ID (optional to avoid duplicate lookup)
 * @param array<int,array<string>> $recording_types_by_audio Optional preloaded recording types keyed by audio post ID
 * @return WP_Post|null The highest priority audio post or null
 */
function ll_get_prioritized_audio($audio_posts, ?int $preferred_speaker = null, array $recording_types_by_audio = []) {
    if (empty($audio_posts)) {
        return null;
    }

    $priority_order = ['isolation', 'introduction', 'question', 'in sentence'];

    // Build a map of recording type => audio posts
    $audio_by_type = [];
    $audio_without_type = [];
    $speakers_by_type = [];

    foreach ($audio_posts as $audio_post) {
        $recording_types = isset($recording_types_by_audio[$audio_post->ID]) && is_array($recording_types_by_audio[$audio_post->ID])
            ? $recording_types_by_audio[$audio_post->ID]
            : wp_get_post_terms($audio_post->ID, 'recording_type', ['fields' => 'slugs']);

        if (is_wp_error($recording_types) || empty($recording_types)) {
            $audio_without_type[] = $audio_post;
            continue;
        }

        foreach ($recording_types as $type_slug) {
            if (!isset($audio_by_type[$type_slug])) {
                $audio_by_type[$type_slug] = [];
            }
            $audio_by_type[$type_slug][] = $audio_post;
            $speaker_uid = (int) get_post_meta($audio_post->ID, 'speaker_user_id', true);
            if (!$speaker_uid) { $speaker_uid = (int) $audio_post->post_author; }
            if ($speaker_uid) { $speakers_by_type[$type_slug][$speaker_uid] = true; }
        }
    }

    // Attempt to prefer a speaker who has all main types.
    if ($preferred_speaker === null) {
        $preferred_speaker = 0;
        if (!empty($audio_posts)) {
            $parent_id = (int) (get_post($audio_posts[0])->post_parent ?? 0);
            if ($parent_id) { $preferred_speaker = ll_tools_get_preferred_speaker_for_word($parent_id); }
        }
    } else {
        $preferred_speaker = max(0, (int) $preferred_speaker);
    }

    // Check each priority level in order
    foreach ($priority_order as $type) {
        if (!empty($audio_by_type[$type])) {
            if ($preferred_speaker) {
                foreach ($audio_by_type[$type] as $ap) {
                    $uid = (int) get_post_meta($ap->ID, 'speaker_user_id', true);
                    if (!$uid) { $uid = (int) $ap->post_author; }
                    if ($uid === $preferred_speaker) { return $ap; }
                }
            }
            return $audio_by_type[$type][0];
        }
    }

    // If no priority types found, check for any other typed audio
    foreach ($audio_by_type as $type => $posts) {
        if (!empty($posts)) {
            return $posts[0];
        }
    }

    // Last resort: return first audio without type
    if (!empty($audio_without_type)) {
        return $audio_without_type[0];
    }

    // Fallback: return the first audio post
    return $audio_posts[0];
}

/**
 * Renders a separate "Bulk Add Categories" form at the top of the Word Categories page.
 */
function ll_render_bulk_add_categories_form() {
    $screen = get_current_screen();
    if ('edit-word-category' !== $screen->id) {
        return;
    }

    // Display summary notices after processing
    if (isset($_GET['bulk_added'])) {
        $added  = intval($_GET['bulk_added']);
        $failed = intval($_GET['bulk_failed']);
        if ($added) {
            printf(
                '<div class="notice notice-success"><p>%s</p></div>',
                esc_html(sprintf(_n('Successfully added %d category.', 'Successfully added %d categories.', $added, 'll-tools-text-domain'), $added))
            );
        }
        if ($failed) {
            printf(
                '<div class="notice notice-warning"><p>%s</p></div>',
                esc_html(sprintf(_n('%d entry failed.', '%d entries failed.', $failed, 'll-tools-text-domain'), $failed))
            );
        }
    }

    $action = esc_url(admin_url('admin-post.php'));
    ?>
    <div class="wrap term-bulk-add-wrap">
        <h2><?php esc_html_e('Bulk Add Categories', 'll-tools-text-domain'); ?></h2>
        <form method="post" action="<?php echo $action; ?>">
            <?php wp_nonce_field('ll_bulk_add_categories'); ?>
            <input type="hidden" name="action" value="ll_word_category_bulk_add">
            <textarea name="bulk_categories" rows="5" style="width:60%;" placeholder="<?php esc_attr_e('Enter names separated by commas, tabs or new lines…', 'll-tools-text-domain'); ?>"></textarea>
            <p>
                <input type="submit" class="button button-primary" value="<?php esc_attr_e('Bulk Add Categories', 'll-tools-text-domain'); ?>">
            </p>
        </form>
    </div>
    <?php
}

/**
 * Processes the bulk‑add submission and creates categories.
 */
function ll_process_bulk_add_categories() {
    if (!current_user_can('manage_categories') || !check_admin_referer('ll_bulk_add_categories')) {
        wp_die(__('Permission denied or invalid nonce.', 'll-tools-text-domain'));
    }

    $raw    = isset($_POST['bulk_categories']) ? wp_unslash($_POST['bulk_categories']) : '';
    $names  = preg_split('/[\r\n\t,]+/', $raw);
    $added  = 0;
    $failed = 0;

    foreach ($names as $name) {
        $name = sanitize_text_field(trim($name));
        if ('' === $name || term_exists($name, 'word-category')) {
            $failed++;
            continue;
        }
        $result = wp_insert_term($name, 'word-category');
        if (!is_wp_error($result)) {
            $added++;
        } else {
            $failed++;
        }
    }

    $redirect = add_query_arg(
        [
            'taxonomy'    => 'word-category',
            'bulk_added'  => $added,
            'bulk_failed' => $failed,
        ],
        admin_url('edit-tags.php')
    );
    wp_safe_redirect($redirect);
    exit;
}

/**
 * Apply a natural (numeric-aware) name sort whenever "word-category" terms are fetched.
 *
 * @param array           $terms       Array of results from get_terms (may be WP_Term[], strings, ints, or maps).
 * @param string|string[] $taxonomies  The taxonomy slug or array of slugs.
 * @param array           $args        The get_terms() arguments.
 * @return array                      Possibly sorted array, or original if not applicable.
 */
function ll_tools_nat_sort_word_category_terms( $terms, $taxonomies, $args ) {
    // Only touch our taxonomy.
    $is_word_cat = ( is_array( $taxonomies ) )
        ? in_array( 'word-category', $taxonomies, true )
        : ( $taxonomies === 'word-category' );

    if ( ! $is_word_cat || ! is_array( $terms ) || empty( $terms ) ) {
        return $terms;
    }

    // If the caller did NOT request full objects, don't access ->name.
    // Common values: 'all' (default/objects), 'ids', 'id=>parent', 'names', 'id=>name'
    $fields = isset( $args['fields'] ) ? $args['fields'] : '';

    // Handle string-only responses safely.
    if ( $fields === 'names' ) {
        uasort( $terms, static function ( $a, $b ) {
            if ( function_exists( 'll_tools_locale_compare_strings' ) ) {
                return ll_tools_locale_compare_strings( (string) $a, (string) $b );
            }
            return strnatcasecmp( (string) $a, (string) $b );
        } );
        return $terms;
    }

    // Handle associative map of id => name.
    if ( $fields === 'id=>name' ) {
        uasort( $terms, static function( $a, $b ) {
            if ( function_exists( 'll_tools_locale_compare_strings' ) ) {
                return ll_tools_locale_compare_strings( (string) $a, (string) $b );
            }
            return strnatcasecmp( (string) $a, (string) $b );
        } );
        return $terms;
    }

    // For ids or id=>parent or anything else non-object, do nothing (avoid warnings).
    if ( $fields && $fields !== 'all' ) {
        return $terms;
    }

    // From here on, we expect WP_Term objects.
    $first = reset( $terms );
    if ( ! is_object( $first ) || ! isset( $first->name ) ) {
        return $terms;
    }

    usort( $terms, static function( $a, $b ) {
        $an = isset( $a->name ) ? (string) $a->name : '';
        $bn = isset( $b->name ) ? (string) $b->name : '';
        if ( function_exists( 'll_tools_locale_compare_strings' ) ) {
            return ll_tools_locale_compare_strings( $an, $bn );
        }
        return strnatcasecmp( $an, $bn );
    } );

    return $terms;
}

/**
 * Renders a scrollable category‐checkbox list (with post counts) for the given post type.
 *
 * @param string $post_type Post type slug ('words' or 'word_images').
 */
function ll_render_category_selection_field( $post_type ) {
    echo '<div style="max-height:200px; overflow-y:auto; border:1px solid #ccc; padding:5px;">';
    ll_display_categories_checklist( 'word-category', $post_type );
    echo '</div>';
}

/**
 * Resolve the admin-facing category label used in upload and bulk-edit selectors.
 *
 * Isolated category copies append their owning word set name so duplicate category
 * titles remain distinguishable in admin checklists and dropdowns.
 *
 * @param int|WP_Term $term Category term object or ID.
 * @return string
 */
function ll_tools_get_category_admin_selection_label( $term ) {
    $cache =& ll_tools_site_request_cache(__FUNCTION__);

    if ( ! ( $term instanceof WP_Term ) ) {
        $term = get_term( $term, 'word-category' );
    }
    if ( ! ( $term instanceof WP_Term ) || is_wp_error( $term ) ) {
        return '';
    }

    $term_id = (int) $term->term_id;
    if ( isset( $cache[ $term_id ] ) && is_string( $cache[ $term_id ] ) ) {
        return $cache[ $term_id ];
    }

    $owner_wordset_id = function_exists( 'll_tools_get_category_wordset_owner_id' )
        ? (int) ll_tools_get_category_wordset_owner_id( $term )
        : 0;
    $display_name = function_exists( 'll_tools_get_category_display_name' )
        ? (string) ll_tools_get_category_display_name( $term, [
            'wordset_ids' => $owner_wordset_id > 0 ? [ $owner_wordset_id ] : [],
        ] )
        : (string) $term->name;

    if ( $owner_wordset_id > 0 ) {
        $wordset = get_term( $owner_wordset_id, 'wordset' );
        if ( $wordset instanceof WP_Term && ! is_wp_error( $wordset ) ) {
            $wordset_name = trim( (string) $wordset->name );
            if ( $wordset_name !== '' ) {
                $display_name = sprintf(
                    /* translators: 1: category name, 2: owning word set name */
                    _x( '%1$s - %2$s', 'category label with owning word set in admin selectors', 'll-tools-text-domain' ),
                    $display_name,
                    $wordset_name
                );
            }
        }
    }

    $cache[ $term_id ] = $display_name;
    return $display_name;
}

/**
 * Sort category terms by the labels shown in admin selection UIs.
 *
 * @param array $terms List of category term objects.
 * @return array
 */
function ll_tools_sort_category_terms_for_admin_selection( array $terms ) {
    usort( $terms, static function ( $a, $b ) {
        $a_label = ll_tools_get_category_admin_selection_label( $a );
        $b_label = ll_tools_get_category_admin_selection_label( $b );

        if ( function_exists( 'll_tools_locale_compare_strings' ) ) {
            $cmp = ll_tools_locale_compare_strings( $a_label, $b_label );
        } else {
            $cmp = strnatcasecmp( $a_label, $b_label );
        }

        if ( $cmp !== 0 ) {
            return $cmp;
        }

        $a_id = ( $a instanceof WP_Term ) ? (int) $a->term_id : 0;
        $b_id = ( $b instanceof WP_Term ) ? (int) $b->term_id : 0;
        return $a_id <=> $b_id;
    } );

    return $terms;
}

/**
 * Recursively outputs category checkboxes, indenting child terms and showing a per–post_type count.
 *
 * @param string $taxonomy  Taxonomy slug (always 'word-category').
 * @param string $post_type Post type to count (e.g. 'words' or 'word_images').
 * @param int    $parent    Parent term ID for recursion.
 * @param int    $level     Depth level for indentation.
 */
function ll_display_categories_checklist( $taxonomy, $post_type, $parent = 0, $level = 0 ) {
    if ((int) $parent !== 0) {
        return;
    }

    $terms = get_terms([
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
    ]);
    if ( is_wp_error( $terms ) ) {
        return;
    }

    $terms = ll_tools_sort_category_terms_for_admin_selection( (array) $terms );

    foreach ( $terms as $term ) {
        // Count posts of this type in this term
        $q = new WP_Query([
            'post_type'      => $post_type,
            'tax_query'      => [[
                'taxonomy' => $taxonomy,
                'field'    => 'term_id',
                'terms'    => $term->term_id,
                'include_children' => false,
            ]],
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => false,
        ]);
        $count = $q->found_posts;

        $label  = ll_tools_get_category_admin_selection_label( $term );
        $input_id = sprintf(
            'll-word-category-%1$s-%2$d',
            sanitize_html_class( (string) $post_type ),
            (int) $term->term_id
        );
        printf(
            '<input id="%1$s" type="checkbox" name="ll_word_categories[]" value="%2$d"> <label for="%1$s">%3$s (%4$d)</label><br>',
            esc_attr( $input_id ),
            esc_attr( $term->term_id ),
            esc_html( $label ),
            (int) $count
        );
    }
}

/**
 * Determines if a category can generate a valid quiz.
 *
 * @param WP_Term|int $category The category term object or term ID.
 * @param int $min_word_count The minimum number of words required.
 * @param array|int $wordset_ids Optional wordset term IDs to scope counts.
 * @return bool True if the category can generate a quiz, false otherwise.
 */
function ll_can_category_generate_quiz(
    $category,
    $min_word_count = 5,
    $wordset_ids = [],
    ?bool &$complete = null,
    ?array &$resume_context = null
) {
    global $wpdb;

    $complete = true;
    // Get the term object if we received an ID
    if (is_numeric($category)) {
        $wpdb->last_error = '';
        $term = get_term($category, 'word-category');
        if (!$term || is_wp_error($term)) {
            if (is_wp_error($term) || $wpdb->last_error !== '') {
                $complete = false;
            }
            return false;
        }
    } else {
        $term = $category;
    }

    // Never generate quizzes for the default "uncategorized" bucket.
    if (isset($term->slug) && $term->slug === 'uncategorized') {
        return false;
    }

    $term_id = isset($term->term_id) ? (int) $term->term_id : 0;
    $wordset_key_parts = array_values(array_filter(array_map('intval', (array) $wordset_ids), static function ($id): bool {
        return $id > 0;
    }));
    sort($wordset_key_parts, SORT_NUMERIC);
    if (!empty($wordset_key_parts) && function_exists('ll_tools_filter_viewable_wordset_ids')) {
        $visibility_complete = true;
        $wordset_key_parts = ll_tools_filter_viewable_wordset_ids(
            $wordset_key_parts,
            (int) get_current_user_id(),
            $visibility_complete
        );
        if (!$visibility_complete) {
            $complete = false;
            return false;
        }
        if (empty($wordset_key_parts)) {
            return false;
        }
    }

    $category_version = ($term_id > 0 && function_exists('ll_tools_get_category_cache_version'))
        ? (int) ll_tools_get_category_cache_version($term_id)
        : 1;
    if ($category_version < 1) {
        $category_version = 1;
    }
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $quiz_content_epoch = function_exists('ll_tools_get_quiz_content_cache_epoch')
        ? (string) ll_tools_get_quiz_content_cache_epoch($wordset_key_parts)
        : 'qce-unavailable';

    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);
    $request_cache_key = md5(wp_json_encode([
        'term_id' => $term_id,
        'term_slug' => isset($term->slug) ? (string) $term->slug : '',
        'min' => (int) $min_word_count,
        'wordsets' => $wordset_key_parts,
        'v' => $category_version,
        'wordset_epoch' => $wordset_epoch,
        'quiz_content_epoch' => $quiz_content_epoch,
        'source_complete_schema' => 2,
        'user_id' => (int) get_current_user_id(),
    ]));
    if (array_key_exists($request_cache_key, $request_cache)) {
        return (bool) $request_cache[$request_cache_key];
    }

    $persistent_cache_key = 'll_can_quiz_' . md5(wp_json_encode([
        'term_id' => $term_id,
        'term_slug' => isset($term->slug) ? (string) $term->slug : '',
        'min' => (int) $min_word_count,
        'wordsets' => $wordset_key_parts,
        'v' => $category_version,
        'wordset_epoch' => $wordset_epoch,
        'quiz_content_epoch' => $quiz_content_epoch,
        'source_complete_schema' => 2,
        'user_id' => (int) get_current_user_id(),
    ]));
    $persistent_cache_group = 'll_tools_quiz_category';
    $persist_transient = (bool) apply_filters(
        'll_tools_can_category_generate_quiz_persist_transient',
        true,
        $term_id,
        $wordset_key_parts,
        (int) $min_word_count
    );
    $persistent_cached = wp_cache_get($persistent_cache_key, $persistent_cache_group);
    if ($persistent_cached === false) {
        $persistent_cached = get_transient($persistent_cache_key);
    }
    if (is_array($persistent_cached) && array_key_exists('can_generate', $persistent_cached)) {
        $result = !empty($persistent_cached['can_generate']);
        $request_cache[$request_cache_key] = $result;
        return $result;
    }

    $config_complete = true;
    $category_config = ll_tools_get_category_quiz_config($term, $config_complete);
    if (!$config_complete) {
        $complete = false;
        return false;
    }
    $presentation_complete = true;
    $config = ll_tools_apply_wordset_quiz_presentation_overrides(
        $category_config,
        $wordset_key_parts,
        $presentation_complete
    );
    if (!$presentation_complete) {
        $complete = false;
        return false;
    }
    $option_type = isset($config['option_type']) ? (string) $config['option_type'] : 'image';
    if ($option_type === '') {
        $default_complete = true;
        $option_type = ll_tools_default_option_type_for_category(
            $term,
            $min_word_count,
            $wordset_ids,
            $default_complete
        );
        if (!$default_complete) {
            $complete = false;
            return false;
        }
    }

    if (is_array($resume_context) && !empty($resume_context['enabled'])) {
        $resume_context['schema'] = 1;
        $resume_context['phase'] = 'primary';
    }
    $primary_complete = true;
    $primary_count = ll_get_words_by_category_count(
        $term,
        $option_type,
        $wordset_ids,
        $config,
        $primary_complete,
        $min_word_count,
        $resume_context
    );
    if (!$primary_complete) {
        $complete = false;
        return false;
    }
    if ($primary_count >= $min_word_count) {
        $request_cache[$request_cache_key] = true;
        $payload = ['can_generate' => true];
        wp_cache_set($persistent_cache_key, $payload, $persistent_cache_group, HOUR_IN_SECONDS);
        if ($persist_transient) {
            set_transient($persistent_cache_key, $payload, HOUR_IN_SECONDS);
        }
        return true;
    }

    // Graceful fallback: if audio-heavy options don't have enough data, try text options
    if (in_array($option_type, ['audio', 'text_audio'], true)) {
        $fallback_config = $config;
        $fallback_config['option_type'] = 'text_translation';
        if (is_array($resume_context) && !empty($resume_context['enabled'])) {
            $resume_context['phase'] = 'fallback';
        }
        $fallback_complete = true;
        $text_count = ll_get_words_by_category_count(
            $term,
            'text',
            $wordset_ids,
            $fallback_config,
            $fallback_complete,
            $min_word_count,
            $resume_context
        );
        if (!$fallback_complete) {
            $complete = false;
            return false;
        }
        if ($text_count >= $min_word_count) {
            $request_cache[$request_cache_key] = true;
            $payload = ['can_generate' => true];
            wp_cache_set($persistent_cache_key, $payload, $persistent_cache_group, HOUR_IN_SECONDS);
            if ($persist_transient) {
                set_transient($persistent_cache_key, $payload, HOUR_IN_SECONDS);
            }
            return true;
        }
    }

    $request_cache[$request_cache_key] = false;
    $payload = ['can_generate' => false];
    wp_cache_set($persistent_cache_key, $payload, $persistent_cache_group, HOUR_IN_SECONDS);
    if ($persist_transient) {
        set_transient($persistent_cache_key, $payload, HOUR_IN_SECONDS);
    }
    return false;
}

/** Shared raw eligibility prefilter; a supplied category page bounds worker work. */
function ll_tools_get_quizzable_category_candidate_ids(array $wordset_ids, int $min_word_count, ?array $category_ids = null, ?bool &$complete = null): array {
    global $wpdb;
    $complete = true;
    // A single aggregate query discards the many empty/small categories before
    // exact mode-specific checks. Prompt-card categories stay eligible for the
    // bounded pass even below the raw word minimum because their support rows
    // can legitimately contribute quiz items.
    $prompt_card_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE')
        ? LL_TOOLS_PROMPT_CARD_POST_TYPE
        : 'll_prompt_card';
    $category_where = '';
    if ($category_ids !== null) {
        $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids))));
        if (empty($category_ids)) { return []; }
        $category_where = ' AND wc_tt.term_id IN (' . implode(',', $category_ids) . ')';
    }
    $wordset_join = '';
    $wordset_where = '';
    if (!empty($wordset_ids)) {
        $wordset_placeholders = implode(',', array_fill(0, count($wordset_ids), '%d'));
        $wordset_join = "
            INNER JOIN {$wpdb->term_relationships} ws_tr ON ws_tr.object_id = p.ID
            INNER JOIN {$wpdb->term_taxonomy} ws_tt
                ON ws_tt.term_taxonomy_id = ws_tr.term_taxonomy_id
               AND ws_tt.taxonomy = %s";
        $wordset_where = " AND ws_tt.term_id IN ({$wordset_placeholders})";
    }
    $candidate_sql = "
        SELECT wc_tt.term_id
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} wc_tr ON wc_tr.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} wc_tt
            ON wc_tt.term_taxonomy_id = wc_tr.term_taxonomy_id
           AND wc_tt.taxonomy = %s
        {$wordset_join}
        WHERE p.post_status = 'publish'
          AND p.post_type IN (%s, %s)
          {$wordset_where}
          {$category_where}
        GROUP BY wc_tt.term_id
        HAVING COUNT(DISTINCT CASE WHEN p.post_type = %s THEN p.ID END) >= %d
            OR COUNT(DISTINCT CASE WHEN p.post_type = %s THEN p.ID END) > 0
    ";
    if (!empty($wordset_ids)) {
        // Placeholder order follows the JOIN before the WHERE clause.
        $sql_args = array_merge(
            ['word-category', 'wordset', 'words', $prompt_card_post_type],
            $wordset_ids,
            ['words', $min_word_count, $prompt_card_post_type]
        );
    } else {
        $sql_args = [
            'word-category',
            'words',
            $prompt_card_post_type,
            'words',
            $min_word_count,
            $prompt_card_post_type,
        ];
    }
    $wpdb->last_error = '';
    $candidate_ids = $wpdb->get_col($wpdb->prepare($candidate_sql, $sql_args));
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $candidate_ids = array_values(array_unique(array_filter(array_map('intval', (array) $candidate_ids), static function (int $term_id): bool {
        return $term_id > 0;
    })));
    sort($candidate_ids, SORT_NUMERIC);
    return $candidate_ids;
}

/**
 * Return the category IDs that currently meet quiz-generation requirements.
 *
 * @param array|int $wordset_ids Optional wordset term IDs to scope counts.
 * @param int $min_word_count Minimum number of words required to count as quizzable.
 * @param bool|null $complete Set false when the candidate or eligibility scan is incomplete.
 * @return int[]
 */
function ll_tools_get_quizzable_category_ids($wordset_ids = [], int $min_word_count = 0, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $request_cache =& ll_tools_site_request_cache(__FUNCTION__);

    $requested_wordset_ids = array_values(array_filter(array_map('intval', (array) $wordset_ids), static function (int $id): bool {
        return $id > 0;
    }));
    $wordset_ids = $requested_wordset_ids;
    sort($wordset_ids, SORT_NUMERIC);
    if (!empty($wordset_ids) && function_exists('ll_tools_filter_viewable_wordset_ids')) {
        $visibility_complete = true;
        $wordset_ids = ll_tools_filter_viewable_wordset_ids(
            $wordset_ids,
            (int) get_current_user_id(),
            $visibility_complete
        );
        if (!$visibility_complete) {
            $complete = false;
            return [];
        }
        sort($wordset_ids, SORT_NUMERIC);
        if (empty($wordset_ids)) {
            return [];
        }
    }

    if ($min_word_count <= 0) {
        $min_word_count = (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ);
    }
    if ($min_word_count < 1) {
        $min_word_count = 1;
    }

    $category_epoch = function_exists('ll_tools_get_category_cache_epoch')
        ? max(1, (int) ll_tools_get_category_cache_epoch())
        : 1;
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;
    $quiz_content_epoch = function_exists('ll_tools_get_quiz_content_cache_epoch')
        ? (string) ll_tools_get_quiz_content_cache_epoch($wordset_ids)
        : 'qce-unavailable';
    $cache_key_parts = [
        'wordset_ids' => $wordset_ids,
        'min_word_count' => $min_word_count,
        'category_epoch' => $category_epoch,
        'wordset_epoch' => $wordset_epoch,
        'quiz_content_epoch' => $quiz_content_epoch,
        'user_id' => (int) get_current_user_id(),
        'schema' => 3,
    ];
    $request_cache_key = md5(wp_json_encode($cache_key_parts));
    if (array_key_exists($request_cache_key, $request_cache)) {
        return $request_cache[$request_cache_key];
    }

    $persistent_cache_key = 'll_quizzable_categories_' . $request_cache_key;
    $persistent_cache_group = 'll_tools_quiz_category';
    $cached = wp_cache_get($persistent_cache_key, $persistent_cache_group);
    if ($cached === false) {
        $cached = get_transient($persistent_cache_key);
    }
    if (
        is_array($cached)
        && isset($cached['__ll_quizzable_category_ids_format'])
        && (int) $cached['__ll_quizzable_category_ids_format'] === 1
        && isset($cached['ids'])
        && is_array($cached['ids'])
    ) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $cached['ids']), static function (int $term_id): bool {
            return $term_id > 0;
        })));
        $request_cache[$request_cache_key] = $ids;
        return $ids;
    }

    $candidate_ids = ll_tools_get_quizzable_category_candidate_ids($wordset_ids, $min_word_count, null, $complete);
    if (!$complete) { return []; }
    if (empty($candidate_ids)) {
        $payload = ['__ll_quizzable_category_ids_format' => 1, 'ids' => []];
        $request_cache[$request_cache_key] = [];
        wp_cache_set($persistent_cache_key, $payload, $persistent_cache_group, HOUR_IN_SECONDS);
        set_transient($persistent_cache_key, $payload, HOUR_IN_SECONDS);
        return [];
    }

    $wpdb->last_error = '';
    $terms = get_terms([
        'taxonomy' => 'word-category',
        'hide_empty' => false,
        'fields' => 'all',
        'include' => $candidate_ids,
        'orderby' => 'include',
    ]);
    if (is_wp_error($terms) || $wpdb->last_error !== '') {
        $complete = false;
        return [];
    }

    if (function_exists('ll_tools_get_category_cache_versions')) {
        ll_tools_get_category_cache_versions(array_map(static function ($term): int {
            return $term instanceof WP_Term ? (int) $term->term_id : 0;
        }, $terms));
    }

    $quizzable_ids = [];
    foreach ($terms as $term) {
        if (!($term instanceof WP_Term) || $term->taxonomy !== 'word-category') {
            continue;
        }

        $category_complete = true;
        if (ll_can_category_generate_quiz($term, $min_word_count, $wordset_ids, $category_complete)) {
            $quizzable_ids[] = (int) $term->term_id;
        }
        if (!$category_complete) {
            // Existing callers that do not request the completeness flag must
            // fail open too: an empty NOT IN clause is safer than excluding a
            // partial set of categories from the Words admin screen.
            $complete = false;
            return [];
        }
    }

    $quizzable_ids = array_values(array_unique(array_filter(array_map('intval', $quizzable_ids), static function (int $term_id): bool {
        return $term_id > 0;
    })));
    $request_cache[$request_cache_key] = $quizzable_ids;
    $payload = [
        '__ll_quizzable_category_ids_format' => 1,
        'ids' => $quizzable_ids,
    ];
    wp_cache_set($persistent_cache_key, $payload, $persistent_cache_group, HOUR_IN_SECONDS);
    set_transient($persistent_cache_key, $payload, HOUR_IN_SECONDS);
    return $quizzable_ids;
}

/**
 * SHARED BULK EDIT FUNCTIONS FOR WORD-CATEGORY TAXONOMY
 * Used by both 'words' and 'word_images' post types
 */

/**
 * Enqueue bulk edit script for a specific post type
 *
 * @param string $post_type The post type slug ('words' or 'word_images')
 * @param string $script_handle The script handle
 * @param string $script_path Relative path to the JS file
 * @param string $ajax_action AJAX action used to fetch common categories
 */
function ll_enqueue_bulk_category_edit_script($post_type, $script_handle, $script_path, $ajax_action = '') {
    global $pagenow, $typenow;

    if ($pagenow !== 'edit.php' || $typenow !== $post_type) {
        return;
    }

    if ($ajax_action === '') {
        $ajax_action = ($post_type === 'word_images')
            ? 'll_word_images_get_common_categories'
            : 'll_words_get_common_categories';
    }

    ll_enqueue_asset_by_timestamp($script_path, $script_handle, ['jquery', 'inline-edit-post'], true);

    wp_localize_script($script_handle, 'llBulkEditData', [
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('ll_bulk_category_edit_' . $post_type),
        'postType' => $post_type,
        'actionName' => sanitize_key($ajax_action),
        'i18n' => [
            'categoryStateLoading' => __('Loading categories…', 'll-tools-text-domain'),
            'categoryStateError' => __('Categories could not be loaded. Category changes are unavailable.', 'll-tools-text-domain'),
        ],
    ]);
}

/**
 * AJAX handler to get common categories for selected posts
 *
 * @param string $post_type The post type to check ('words' or 'word_images')
 */
function ll_tools_bulk_common_category_post_ids_request_error($raw_post_ids): ?WP_Error {
    $max_values = max(1, min(500, (int) apply_filters('ll_tools_bulk_common_category_post_ids_limit', 200)));
    $max_raw_bytes = max(1024, min(65536, (int) apply_filters('ll_tools_bulk_common_category_post_ids_max_raw_bytes', 8192)));
    $max_value_bytes = max(1, min(64, (int) apply_filters('ll_tools_bulk_common_category_post_id_max_raw_bytes', 20)));
    $values = is_array($raw_post_ids) ? $raw_post_ids : [$raw_post_ids];

    if (count($values) > $max_values) {
        return new WP_Error(
            'll_tools_bulk_common_categories_too_large',
            __('Invalid request.', 'll-tools-text-domain'),
            ['status' => 413]
        );
    }

    $raw_bytes = 0;
    foreach ($values as $key => $value) {
        $valid_id = (is_int($value) && $value > 0)
            || (
                is_string($value)
                && preg_match('/^[1-9]\d*$/D', $value) === 1
                && (string) (int) $value === $value
            );
        if (!$valid_id) {
            return new WP_Error(
                'll_tools_bulk_common_categories_input_invalid',
                __('Invalid request.', 'll-tools-text-domain'),
                ['status' => 400]
            );
        }

        $value_bytes = strlen((string) $value);
        $raw_bytes += strlen((string) $key) + $value_bytes;
        if ($value_bytes > $max_value_bytes || $raw_bytes > $max_raw_bytes) {
            return new WP_Error(
                'll_tools_bulk_common_categories_too_large',
                __('Invalid request.', 'll-tools-text-domain'),
                ['status' => 413]
            );
        }
    }

    return null;
}

function ll_get_common_categories_for_post_type($post_type) {
    check_ajax_referer('ll_bulk_category_edit_' . $post_type, 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error(__('Permission denied', 'll-tools-text-domain'));
    }

    $raw_post_ids = $_POST['post_ids'] ?? [];
    $request_error = ll_tools_bulk_common_category_post_ids_request_error($raw_post_ids);
    if ($request_error instanceof WP_Error) {
        $error_data = (array) $request_error->get_error_data();
        wp_send_json_error([
            'code' => $request_error->get_error_code(),
            'message' => $request_error->get_error_message(),
        ], (int) ($error_data['status'] ?? 400));
    }

    $post_ids = (array) wp_unslash($raw_post_ids);
    $post_ids = array_values(array_unique(array_filter(array_map('intval', $post_ids), function ($post_id) {
        return $post_id > 0;
    })));

    if (empty($post_ids)) {
        wp_send_json_error(__('No posts selected', 'll-tools-text-domain'));
    }

    $common = ll_tools_get_common_word_category_ids_for_posts($post_ids, (string) $post_type);
    if (is_wp_error($common)) {
        $error_data = (array) $common->get_error_data();
        wp_send_json_error([
            'code' => $common->get_error_code(),
            'message' => $common->get_error_message(),
        ], (int) ($error_data['status'] ?? 503));
    }
    wp_send_json_success(['common' => array_values($common)]);
}

/**
 * Return word-category IDs common to all eligible posts in the given set.
 * A post is eligible when it exists, matches the requested post type, and
 * the current user can edit it.
 *
 * @param int[]  $post_ids
 * @param string $post_type
 * @return int[]|WP_Error
 */
function ll_tools_get_common_word_category_ids_for_posts(array $post_ids, string $post_type) {
    global $wpdb;

    $post_ids = array_values(array_unique(array_filter(array_map('intval', $post_ids), function ($post_id) {
        return $post_id > 0;
    })));
    if (empty($post_ids) || $post_type === '') {
        return [];
    }

    $all_categories = [];

    foreach ($post_ids as $post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== $post_type) {
            continue;
        }
        if (!current_user_can('edit_post', $post_id)) {
            continue;
        }

        $wpdb->last_error = '';
        $terms = wp_get_post_terms($post_id, 'word-category', ['fields' => 'ids']);
        if (is_wp_error($terms) || $wpdb->last_error !== '') {
            return new WP_Error(
                'll_tools_bulk_common_categories_source_unavailable',
                __('Categories could not be loaded. No changes were made.', 'll-tools-text-domain'),
                ['status' => 503]
            );
        }

        $all_categories[] = array_values(array_unique(array_filter(array_map('intval', (array) $terms), function ($term_id) {
            return $term_id > 0;
        })));
    }

    if (empty($all_categories)) {
        return [];
    }

    $common = array_shift($all_categories);
    foreach ($all_categories as $post_categories) {
        $common = array_values(array_intersect($common, $post_categories));
        if (empty($common)) {
            break;
        }
    }

    sort($common, SORT_NUMERIC);
    return $common;
}

/**
 * Handle bulk edit category removal for a specific post type
 *
 * @param int $post_id The post ID being edited
 * @param string $post_type The post type to handle ('words' or 'word_images')
 */
function ll_handle_bulk_category_edit($post_id, $post_type) {
    // Only run if this is part of a bulk edit
    if (!isset($_REQUEST['bulk_edit'])) {
        return;
    }

    $bulk_nonce = isset($_REQUEST['_wpnonce']) ? sanitize_text_field(wp_unslash((string) $_REQUEST['_wpnonce'])) : '';
    $inline_nonce = isset($_REQUEST['_inline_edit']) ? sanitize_text_field(wp_unslash((string) $_REQUEST['_inline_edit'])) : '';
    $has_valid_nonce = ($bulk_nonce !== '' && wp_verify_nonce($bulk_nonce, 'bulk-posts'))
        || ($inline_nonce !== '' && wp_verify_nonce($inline_nonce, 'inlineeditnonce'));
    if (!$has_valid_nonce) {
        return;
    }

    // Only for specified post type
    $post = get_post($post_id);
    if (!$post || $post->post_type !== $post_type) {
        return;
    }

    // Security check
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    // Check if we have categories to remove
    if (!isset($_REQUEST['ll_bulk_categories_to_remove']) || empty($_REQUEST['ll_bulk_categories_to_remove'])) {
        return;
    }

    $categories_to_remove = array_map('intval', (array) wp_unslash($_REQUEST['ll_bulk_categories_to_remove']));

    if (empty($categories_to_remove)) {
        return;
    }

    // Get current categories AFTER WordPress has processed the bulk edit
    $current_terms = wp_get_post_terms($post_id, 'word-category', ['fields' => 'ids']);

    if (is_wp_error($current_terms)) {
        return;
    }

    // Remove the specified categories
    $new_terms = array_diff($current_terms, $categories_to_remove);

    // Only update if something changed
    if (count($new_terms) !== count($current_terms)) {
        wp_set_object_terms($post_id, array_values($new_terms), 'word-category', false);
    }
}
