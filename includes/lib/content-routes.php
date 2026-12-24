<?php
// Bounded wordset/lesson routing and compatibility for existing bookmarks.
if (!defined('WPINC')) { die; }

/** The rule count is independent of the number of enabled wordsets. */
function ll_tools_content_route_rules(): array {
    return [
        '^wordsets/([^/]+)/lessons/([^/]+)/?$' => 'index.php?ll_content_route=lesson&ll_vocab_lesson_wordset=$matches[1]&ll_vocab_lesson_category=$matches[2]',
        '^wordsets/([^/]+)/(progress|hidden-categories|settings|games|classes)/?$' => 'index.php?ll_content_route=wordset&ll_wordset_page=$matches[1]&ll_wordset_view=$matches[2]',
        '^wordsets/([^/]+)/?$' => 'index.php?ll_content_route=wordset&ll_wordset_page=$matches[1]',
    ];
}

function ll_tools_register_vocab_lesson_query_vars($vars) {
    return array_merge($vars, ['ll_content_route', 'll_vocab_lesson_wordset', 'll_vocab_lesson_category']);
}
add_filter('query_vars', 'll_tools_register_vocab_lesson_query_vars');

function ll_tools_register_wordset_page_query_vars($vars) {
    return array_merge($vars, ['ll_wordset_page', 'll_wordset_view']);
}
add_filter('query_vars', 'll_tools_register_wordset_page_query_vars');

function ll_tools_register_vocab_lesson_rewrite_rules() {
    foreach (ll_tools_content_route_rules() as $pattern => $target) {
        add_rewrite_rule($pattern, $target, 'top');
    }
}

// Keep the public entry points used by activation and existing maintenance tools.
function ll_tools_register_wordset_page_rewrite_rules() {
    ll_tools_register_vocab_lesson_rewrite_rules();
}
add_action('init', 'll_tools_register_wordset_page_rewrite_rules', 19);

function ll_tools_wordset_page_has_rewrite_routes(string $slug): bool {
    if (sanitize_title($slug) === '') {
        return false;
    }
    $rules = get_option('rewrite_rules');
    if (!is_array($rules)) {
        return false;
    }
    foreach (ll_tools_content_route_rules() as $pattern => $target) {
        if (($rules[$pattern] ?? null) !== $target) {
            return false;
        }
    }
    return true;
}

/** Flush once after every route provider has registered, and confirm the saved result. */
function ll_tools_content_routes_maybe_upgrade(): void {
    $version = '1';
    if ((string) get_option('permalink_structure', '') === '') {
        return;
    }
    if (get_option('ll_tools_content_routes_version') === $version
        && !get_transient('ll_tools_vocab_lesson_flush_rewrite')) {
        return;
    }
    flush_rewrite_rules(false);
    if (!ll_tools_wordset_page_has_rewrite_routes('route-check')) {
        return;
    }
    update_option('ll_tools_content_routes_version', $version, false);
    if (get_option('ll_tools_content_routes_version') === $version) {
        delete_transient('ll_tools_vocab_lesson_flush_rewrite');
    }
}
add_action('wp_loaded', 'll_tools_content_routes_maybe_upgrade', 20);

/** Check one requested term, without hydrating every enabled wordset on init. */
function ll_tools_content_route_wordset_enabled(WP_Term $wordset): bool {
    return in_array((int) $wordset->term_id, ll_tools_normalize_vocab_lesson_wordset_ids(
        get_option('ll_vocab_lesson_wordsets', [])
    ), true);
}

function ll_tools_content_route_slug($value): string {
    return is_string($value) ? sanitize_title($value) : '';
}

/** Return a site-relative path; reject ambiguous escaped path separators. */
function ll_tools_content_route_request_path(): string {
    $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])
        ? wp_unslash($_SERVER['REQUEST_URI']) : '';
    if ($uri === '' || $uri[0] !== '/' || strpos($uri, '//') === 0) {
        return '';
    }
    $path = (string) wp_parse_url($uri, PHP_URL_PATH);
    if (preg_match('/%(?:2f|5c|00)/i', $path) || strpos($path, '\\') !== false) {
        return '';
    }
    $home_path = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
    if ($home_path !== '' && $path !== $home_path && strpos($path, $home_path . '/') !== 0) {
        return '';
    }
    $path = trim(substr($path, strlen($home_path)), '/');
    foreach (explode('/', rawurldecode($path)) as $part) {
        if ($part === '.' || $part === '..' || $part === '') {
            return '';
        }
    }
    return $path;
}

/** Match the final name normalization used by core get_page_by_path(). */
function ll_tools_content_route_path_leaf(string $path): string {
    $path = str_replace(['%2F', '%20'], ['/', ' '], rawurlencode(urldecode($path)));
    $parts = explode('/', trim($path, '/'));
    return sanitize_title_for_query((string) end($parts));
}

/** Request-local raw-name proofs expire on any post mutation or blog switch. */
function &ll_tools_content_route_conflict_name_cache(): array {
    static $cache = [];
    $generation = get_current_blog_id() . ':' . wp_cache_get_last_changed('posts');
    if (($cache['generation'] ?? '') !== $generation) {
        $cache = ['generation' => $generation, 'names' => []];
    }
    return $cache['names'];
}

/**
 * Prove only missing final names in bounded queries. Existing candidates keep
 * core hierarchy resolution and the current permalink/conflict filters.
 */
function ll_tools_content_route_prime_conflict_paths(array $paths): void {
    global $wpdb;
    $cache =& ll_tools_content_route_conflict_name_cache();
    $names = [];
    foreach ($paths as $path) {
        $name = ll_tools_content_route_path_leaf((string) $path);
        if ($name !== '' && !array_key_exists($name, $cache)) {
            $names[$name] = true;
        }
    }
    foreach (array_chunk(array_map('strval', array_keys($names)), 100) as $batch) {
        $generation = get_current_blog_id() . ':' . wp_cache_get_last_changed('posts');
        $placeholders = implode(',', array_fill(0, count($batch), '%s'));
        $wpdb->last_error = '';
        $found = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT post_name FROM {$wpdb->posts} WHERE post_name IN ({$placeholders}) AND post_type IN ('page','post','attachment')",
            $batch
        ));
        if ($wpdb->last_error !== '' || !is_array($found)
            || $generation !== get_current_blog_id() . ':' . wp_cache_get_last_changed('posts')) {
            return;
        }
        // A case/accent-insensitive collation may return an alternate spelling.
        // Do not infer absence for that batch from a collapsed DISTINCT row.
        if (array_diff($found, $batch) !== []) {
            continue;
        }
        $cache =& ll_tools_content_route_conflict_name_cache();
        foreach ($batch as $name) {
            $cache[$name] = !in_array($name, $found, true);
        }
    }
}

/** Exact pages, posts and attachments keep their actual permalink paths. */
function ll_tools_content_route_conflicting_post(string $path): ?WP_Post {
    $cache =& ll_tools_content_route_conflict_name_cache();
    if (($cache[ll_tools_content_route_path_leaf($path)] ?? false) === true) {
        return null;
    }
    $post = get_page_by_path($path, OBJECT, ['page', 'post', 'attachment']);
    if ($post instanceof WP_Post && $post->post_type === 'page') {
        return $post;
    }
    $expected = trim((string) wp_parse_url(home_url($path), PHP_URL_PATH), '/');
    $parts = explode('/', $path);
    while ($parts !== []) {
        if ($post instanceof WP_Post) {
            $actual = trim((string) wp_parse_url(get_permalink($post), PHP_URL_PATH), '/');
            if ($expected === $actual) {
                return $post;
            }
        }
        // A permalink prefix is not part of an attachment's stored parent
        // hierarchy. Try each shorter hierarchy, bounded by this route's depth.
        array_shift($parts);
        $post = $parts !== [] ? get_page_by_path(implode('/', $parts), OBJECT, ['post', 'attachment']) : null;
    }
    return null;
}

function ll_tools_content_route_can_use_pretty(WP_Term $wordset, string $path): bool {
    if ((string) get_option('permalink_structure', '') === '') {
        return false;
    }
    $conflict = ll_tools_content_route_conflicting_post(explode('/', $path, 2)[0])
        ?: ll_tools_content_route_conflicting_post($path);
    $allow = (bool) apply_filters('ll_tools_wordset_page_allow_conflict', !$conflict, $wordset->slug, $wordset);
    return $allow && ll_tools_wordset_page_has_rewrite_routes((string) $wordset->slug);
}

function ll_tools_wordset_page_get_pretty_view_url(WP_Term $wordset_term, string $view = ''): string {
    $slug = sanitize_title($wordset_term->slug ?? '');
    if ($slug === '') {
        return home_url('/');
    }
    $view = sanitize_key($view);
    $path = $slug;
    if (in_array($view, ll_tools_get_wordset_page_allowed_views(), true)) {
        $path .= '/' . $view;
    }
    return home_url(user_trailingslashit($path));
}

function ll_tools_get_wordset_page_view_url(WP_Term $wordset_term, string $view = ''): string {
    $slug = sanitize_title($wordset_term->slug ?? '');
    if ($slug === '') {
        return home_url('/');
    }
    $view = sanitize_key($view);
    $query_args = ['ll_wordset_page' => $slug];
    $path = $slug;
    if (in_array($view, ll_tools_get_wordset_page_allowed_views(), true)) {
        $query_args['ll_wordset_view'] = $view;
        $path .= '/' . $view;
    }
    if (!ll_tools_content_route_can_use_pretty($wordset_term, $path)
        || !ll_tools_content_route_wordset_enabled($wordset_term)) {
        return add_query_arg($query_args, home_url('/'));
    }
    return ll_tools_wordset_page_get_pretty_view_url($wordset_term, $view);
}

function ll_tools_vocab_lesson_post_link($post_link, $post) {
    if (!($post instanceof WP_Post) || $post->post_type !== 'll_vocab_lesson') {
        return $post_link;
    }
    $wordset = get_term((int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true), 'wordset');
    $category = get_term((int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true), 'word-category');
    if (!($wordset instanceof WP_Term) || !($category instanceof WP_Term)
        || !ll_tools_content_route_wordset_enabled($wordset)) {
        return $post_link;
    }
    $enabled_ids = ll_tools_normalize_vocab_lesson_wordset_ids(get_option('ll_vocab_lesson_wordsets', []));
    if (!(bool) apply_filters('ll_tools_vocab_lessons_enabled', $enabled_ids !== [], $enabled_ids)) {
        return $post_link;
    }
    $category_slug = (string) $category->slug;
    $short_slug = ll_tools_vocab_lesson_short_category_slug($wordset->slug, $category_slug);
    if ($post->post_status === 'publish' && $short_slug !== $category_slug
        && ll_tools_vocab_lesson_reserved_wordset_view($wordset->slug, $short_slug) === ''
        && ll_tools_find_vocab_lesson_post_id($wordset->slug, $short_slug) === (int) $post->ID) {
        $category_slug = $short_slug;
    }

    // A reserved lesson name needs an explicit segment to avoid the wordset view.
    $path = ll_tools_vocab_lesson_reserved_wordset_view($wordset->slug, $category_slug) === ''
        ? $wordset->slug . '/' . $category_slug
        : 'wordsets/' . $wordset->slug . '/lessons/' . $category_slug;
    $url = ll_tools_content_route_can_use_pretty($wordset, $path)
        ? home_url(user_trailingslashit($path))
        : add_query_arg(['post_type' => 'll_vocab_lesson', 'p' => (int) $post->ID], home_url('/'));
    return (string) apply_filters('ll_tools_vocab_lesson_permalink', $url, $post, $wordset, $category);
}
add_filter('post_type_link', 'll_tools_vocab_lesson_post_link', 10, 2);

function ll_tools_content_route_clear_query(array $query_vars): array {
    foreach (['ll_content_route', 'll_wordset_page', 'll_wordset_view', 'll_vocab_lesson_wordset',
        'll_vocab_lesson_category', 'll_vocab_lesson', 'pagename', 'name', 'page_id', 'p', 'post_type',
        'attachment', 'attachment_id', 'error'] as $key) {
        unset($query_vars[$key]);
    }
    return $query_vars;
}

/** Language/navigation query variables may accompany a bookmarked path. */
function ll_tools_content_route_has_other_resource(array $query_vars): bool {
    $selectors = ['p', 'page_id', 'post_type', 'attachment_id', 'embed_category',
        'rest_route', 'feed', 'robots', 'favicon', 'sitemap', 'sitemap-subtype', 'sitemap-stylesheet',
        'taxonomy', 'term', 'cat', 'category_name', 'tag', 'tag_id', 'author', 'author_name',
        'year', 'monthnum', 'day', 'hour', 'minute', 'second', 'w', 'm', 's'];
    foreach (array_merge(get_post_types([], 'objects'), get_taxonomies([], 'objects')) as $object) {
        if (is_string($object->query_var) && $object->query_var !== '' && $object->query_var !== 'name') {
            $selectors[] = $object->query_var;
        }
    }
    return array_intersect(array_keys($query_vars), $selectors) !== [];
}

/** Resolve only the requested path, after other explicit route families. */
function ll_tools_route_content_request(array $query_vars): array {
    unset($GLOBALS['ll_tools_vocab_lesson_request'], $GLOBALS['ll_tools_content_route_request']);
    if (is_admin()) {
        return $query_vars;
    }
    $path = ll_tools_content_route_request_path();
    $namespaced = isset($query_vars['ll_content_route']);
    $old_rule = isset($query_vars['ll_wordset_page']) || isset($query_vars['ll_vocab_lesson_wordset']);
    if (!$namespaced && !$old_rule) {
        if (ll_tools_content_route_has_other_resource($query_vars)
            || array_intersect(array_keys($query_vars), ['pagename', 'name', 'attachment', 'error']) === []) {
            return $query_vars;
        }
    }
    // Explicit query URLs remain usable, including when pretty permalinks are disabled.
    if (!$namespaced && $old_rule && (isset($_GET['ll_wordset_page']) || isset($_GET['ll_vocab_lesson_wordset']))) {
        return $query_vars;
    }
    if ($path === '') {
        if ($namespaced || $old_rule) {
            $GLOBALS['ll_tools_content_route_request'] = true;
            return array_merge(ll_tools_content_route_clear_query($query_vars), ['error' => '404']);
        }
        return $query_vars;
    }
    $parts = explode('/', $path);
    if (!$namespaced && count($parts) > 2) {
        return $query_vars;
    }
    $slug = ll_tools_content_route_slug($namespaced
        ? ($query_vars['ll_wordset_page'] ?? $query_vars['ll_vocab_lesson_wordset'] ?? '')
        : ($parts[0] ?? ''));
    $wordset = $slug !== '' ? get_term_by('slug', $slug, 'wordset') : false;
    $enabled = $wordset instanceof WP_Term && ll_tools_content_route_wordset_enabled($wordset);
    $conflict = ll_tools_content_route_conflicting_post($path);
    $namespace_conflict = $namespaced ? ll_tools_content_route_conflicting_post('wordsets') : null;
    $legacy_lesson = !$namespaced && isset($parts[1])
        && !in_array(ll_tools_content_route_slug($parts[1]), ll_tools_get_wordset_page_allowed_views(), true);
    // Existing integrations may deliberately give this wordset priority. A
    // blanket true filter still cannot claim a path without an enabled term.
    $allow = $enabled && (bool) apply_filters('ll_tools_wordset_page_allow_conflict',
        !$conflict && !$namespace_conflict, $wordset->slug, $wordset);
    // The historical filter controlled wordset pages, not lesson aliases.
    // A veto sends these bookmarks to the lesson's query fallback instead.
    if ($enabled && $legacy_lesson && !$conflict) {
        $allow = true;
    }
    if ($conflict instanceof WP_Post && !$allow) {
        if (!$namespaced && !$old_rule) {
            return $query_vars;
        }
        $query_vars = ll_tools_content_route_clear_query($query_vars);
        $identity_key = $conflict->post_type === 'page' ? 'page_id'
            : ($conflict->post_type === 'attachment' ? 'attachment_id' : 'p');
        $query_vars[$identity_key] = (int) $conflict->ID;
        $query_vars['post_type'] = $conflict->post_type;
        return $query_vars;
    }
    if (!$allow) {
        if ($namespaced || $old_rule) {
            $GLOBALS['ll_tools_content_route_request'] = true;
            return array_merge(ll_tools_content_route_clear_query($query_vars), ['error' => '404']);
        }
        return $query_vars;
    }
    $GLOBALS['ll_tools_content_route_request'] = true;
    if ($namespaced) {
        return $query_vars;
    }
    $query_vars = ll_tools_content_route_clear_query($query_vars);
    $second = ll_tools_content_route_slug($parts[1] ?? '');
    if ($second === '' || in_array($second, ll_tools_get_wordset_page_allowed_views(), true)) {
        $query_vars['ll_wordset_page'] = $wordset->slug;
        if ($second !== '') {
            $query_vars['ll_wordset_view'] = $second;
        }
    } else {
        $query_vars['ll_vocab_lesson_wordset'] = $wordset->slug;
        $query_vars['ll_vocab_lesson_category'] = $second;
    }
    return $query_vars;
}
add_filter('request', 'll_tools_route_content_request', 9);

function ll_tools_route_vocab_lesson_request($query_vars) {
    if (is_admin()) {
        return $query_vars;
    }
    $wordset_slug = ll_tools_content_route_slug($query_vars['ll_vocab_lesson_wordset'] ?? '');
    $category_slug = ll_tools_content_route_slug($query_vars['ll_vocab_lesson_category'] ?? '');
    if ($wordset_slug === '' || $category_slug === '') {
        $legacy_slug = ll_tools_content_route_slug($query_vars['ll_vocab_lesson'] ?? '');
        if ($legacy_slug === '') {
            return $query_vars;
        }
        $GLOBALS['ll_tools_vocab_lesson_request'] = true;
        $legacy_post = get_page_by_path($legacy_slug, OBJECT, 'll_vocab_lesson');
        $query_vars = ll_tools_content_route_clear_query($query_vars);
        $query_vars['post_type'] = 'll_vocab_lesson';
        if ($legacy_post instanceof WP_Post) {
            $query_vars['p'] = (int) $legacy_post->ID;
        } else {
            $query_vars['error'] = '404';
        }
        return $query_vars;
    }
    // Only the two-segment URL reserves view names; /lessons/settings is a lesson.
    $reserved_view = ($query_vars['ll_content_route'] ?? '') === 'lesson' ? ''
        : ll_tools_vocab_lesson_reserved_wordset_view($wordset_slug, $category_slug);
    if ($reserved_view !== '') {
        $query_vars = ll_tools_content_route_clear_query($query_vars);
        $query_vars['ll_wordset_page'] = $wordset_slug;
        $query_vars['ll_wordset_view'] = $reserved_view;
        return $query_vars;
    }
    $GLOBALS['ll_tools_vocab_lesson_request'] = true;
    $post_id = ll_tools_find_vocab_lesson_post_id($wordset_slug, $category_slug, $ambiguous);
    $query_vars = ll_tools_content_route_clear_query($query_vars);
    $query_vars['post_type'] = 'll_vocab_lesson';
    if ($post_id > 0) {
        $query_vars['p'] = $post_id;
    } else {
        // Keep the word-link fallback scoped to an unambiguous missing lesson.
        $query_vars['_ll_try_lesson_word'] = !$ambiguous;
        $query_vars['ll_vocab_lesson_wordset'] = $wordset_slug;
        $query_vars['ll_vocab_lesson_category'] = $category_slug;
        $query_vars['error'] = '404';
    }
    return $query_vars;
}
add_filter('request', 'll_tools_route_vocab_lesson_request');

function ll_tools_wordset_page_current_url(): string {
    $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])
        ? wp_unslash($_SERVER['REQUEST_URI']) : '';
    if ($uri === '' || $uri[0] !== '/' || strpos($uri, '//') === 0) {
        return '';
    }
    $home = wp_parse_url(home_url('/'));
    $origin = ($home['scheme'] ?? 'http') . '://' . ($home['host'] ?? '');
    if (isset($home['port'])) {
        $origin .= ':' . $home['port'];
    }
    return $origin . $uri;
}

function ll_tools_wordset_page_normalize_same_origin_url(string $url): string {
    $url = trim($url);
    $home = wp_parse_url(home_url('/'));
    if (!is_array($home) || empty($home['host'])
        || !in_array(strtolower((string) ($home['scheme'] ?? '')), ['http', 'https'], true)) {
        return '';
    }
    if (strpos($url, '/') === 0) {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        if (strpos($url, '//') === 0 || strpos($path, '\\') !== false || preg_match('/%(?:2f|5c)/i', $path)) {
            return '';
        }
        // Return targets beginning with one slash are relative to the origin,
        // including when WordPress itself is installed in a subdirectory.
        $origin = $home['scheme'] . '://' . $home['host'];
        if (isset($home['port'])) {
            $origin .= ':' . $home['port'];
        }
        $url = $origin . $url;
    }
    $validated = wp_validate_redirect($url, '');
    if (!is_string($validated) || $validated === '') {
        return '';
    }
    $target = wp_parse_url($validated);
    if (!is_array($target) || isset($target['user']) || isset($target['pass'])) {
        return '';
    }
    foreach (['scheme', 'host', 'port'] as $part) {
        if (strtolower((string) ($home[$part] ?? '')) !== strtolower((string) ($target[$part] ?? ''))) {
            return '';
        }
    }
    return $validated;
}

function ll_tools_content_route_wordset_visible(WP_Term $wordset): bool {
    return !function_exists('ll_tools_user_can_view_wordset') || ll_tools_user_can_view_wordset($wordset);
}

/** Keep navigation/search/auth intent while removing aliases consumed by this route. */
function ll_tools_content_route_redirect_target(string $url): string {
    $query_args = isset($_GET) && is_array($_GET) ? wp_unslash($_GET) : [];
    $query_args = ll_tools_content_route_clear_query($query_args);
    if (isset($query_args['ll_wordset_back']) && is_string($query_args['ll_wordset_back'])) {
        $query_args['ll_wordset_back'] = rawurlencode($query_args['ll_wordset_back']);
    }
    if ($query_args !== []) {
        $url = (string) add_query_arg($query_args, $url);
    }
    $target = ll_tools_wordset_page_normalize_same_origin_url($url);
    $current = ll_tools_wordset_page_normalize_same_origin_url(ll_tools_wordset_page_current_url());
    if ($target === '' || ($current !== '' && untrailingslashit($current) === untrailingslashit($target))) {
        return '';
    }
    return $target;
}

function ll_tools_wordset_page_get_query_request_redirect_url(): string {
    if (!ll_tools_is_wordset_page_context()
        || !in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) {
        return '';
    }
    $wordset = ll_tools_get_wordset_page_term();
    if (!($wordset instanceof WP_Term) || !ll_tools_content_route_wordset_visible($wordset)) {
        return '';
    }
    return ll_tools_content_route_redirect_target(ll_tools_get_wordset_page_view_url($wordset, ll_tools_get_wordset_page_view()));
}

function ll_tools_content_route_get_redirect_url(): string {
    if (is_admin() || !in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) {
        return '';
    }
    if (ll_tools_is_wordset_page_context()) {
        return ll_tools_wordset_page_get_query_request_redirect_url();
    }
    if (!is_singular('ll_vocab_lesson') || is_preview()) {
        return '';
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post) || $post->post_status !== 'publish') {
        return '';
    }
    $wordset_id = (int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $category_id = (int) get_post_meta($post->ID, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    $wordset = get_term($wordset_id, 'wordset');
    if (!($wordset instanceof WP_Term) || !ll_tools_content_route_wordset_enabled($wordset)
        || !ll_tools_content_route_wordset_visible($wordset)
        || (function_exists('ll_tools_user_can_view_category') && !ll_tools_user_can_view_category($category_id))
        || (ll_tools_vocab_lesson_is_preview_only($post->ID) && !ll_tools_current_user_can_view_vocab_lesson_preview($post->ID))) {
        return '';
    }
    return ll_tools_content_route_redirect_target((string) get_permalink($post));
}

function ll_tools_wordset_page_maybe_redirect_query_request(): void {
    $target = ll_tools_content_route_get_redirect_url();
    if ($target !== '') {
        wp_safe_redirect($target, 301, 'LL Tools Content Route');
        exit;
    }
}
// Vocab access enforcement runs at priority 1, before a canonical destination is disclosed.
add_action('template_redirect', 'll_tools_wordset_page_maybe_redirect_query_request', 2);

function ll_tools_content_route_disable_wp_canonical($redirect_url) {
    if (ll_tools_is_wordset_page_context() || !empty($GLOBALS['ll_tools_vocab_lesson_request'])
        || !empty($GLOBALS['ll_tools_content_route_request']) || is_singular('ll_vocab_lesson')) {
        return false;
    }
    return $redirect_url;
}
add_filter('redirect_canonical', 'll_tools_content_route_disable_wp_canonical');

function ll_tools_get_wordset_page_view(): string {
    $raw = ll_tools_get_requested_wordset_page_view_raw();
    $view = sanitize_key($raw);
    if (!in_array($view, ll_tools_get_wordset_page_allowed_views(), true)) {
        return '';
    }
    return $view;
}

function ll_tools_get_wordset_page_allowed_views(): array {
    return ['progress', 'hidden-categories', 'settings', 'games', 'classes'];
}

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
