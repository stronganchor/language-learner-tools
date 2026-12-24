<?php
// /includes/lib/ai-crawler-support.php
if (!defined('WPINC')) { die; }

/**
 * Return the generated AI-crawler export routes.
 *
 * @return array<string,array<string,string>>
 */
function ll_tools_ai_crawler_export_routes(): array {
    return [
        '/llms.txt' => [
            'key' => 'llms',
            'content_type' => 'text/plain; charset=utf-8',
        ],
        '/ll-tools/llms.txt' => [
            'key' => 'llms',
            'content_type' => 'text/plain; charset=utf-8',
        ],
        '/ll-tools/index.md' => [
            'key' => 'index',
            'content_type' => 'text/markdown; charset=utf-8',
        ],
        '/ll-tools/index.jsonld' => [
            'key' => 'index-jsonld',
            'content_type' => 'application/ld+json; charset=utf-8',
        ],
        '/ll-tools/dictionary.md' => [
            'key' => 'dictionary',
            'content_type' => 'text/markdown; charset=utf-8',
        ],
        '/ll-tools/wordsets.md' => [
            'key' => 'wordsets',
            'content_type' => 'text/markdown; charset=utf-8',
        ],
        '/ll-tools/content-lessons.md' => [
            'key' => 'content-lessons',
            'content_type' => 'text/markdown; charset=utf-8',
        ],
        '/ll-tools/ai-crawler.md' => [
            'key' => 'notes',
            'content_type' => 'text/markdown; charset=utf-8',
        ],
    ];
}

/**
 * @return array<string,string>|null
 */
function ll_tools_ai_crawler_resolve_export(string $path): ?array {
    $routes = ll_tools_ai_crawler_export_routes();
    if (isset($routes[$path])) {
        return $routes[$path];
    }

    if (preg_match('#^/ll-tools/dictionary/([^/]+)\.md$#u', $path, $matches) === 1) {
        $letter = ll_tools_ai_crawler_normalize_dictionary_letter((string) ($matches[1] ?? ''));
        if ($letter !== '') {
            return [
                'key' => 'dictionary-letter',
                'content_type' => 'text/markdown; charset=utf-8',
                'letter' => $letter,
            ];
        }
    }

    return null;
}

function ll_tools_ai_crawler_current_request_path(): string {
    $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash((string) $_SERVER['REQUEST_URI']) : '';
    $path = (string) parse_url($request_uri, PHP_URL_PATH);
    $path = rawurldecode($path);

    $home_path = (string) parse_url(home_url('/'), PHP_URL_PATH);
    $home_path = '/' . trim($home_path, '/');
    if ($home_path !== '/' && $home_path !== '' && strpos($path, $home_path . '/') === 0) {
        $path = substr($path, strlen($home_path));
    } elseif ($home_path !== '/' && $path === $home_path) {
        $path = '/';
    }

    $path = '/' . trim($path, '/');
    return $path === '/' ? '/' : untrailingslashit($path);
}

function ll_tools_ai_crawler_maybe_serve_export(): void {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        return;
    }

    $path = ll_tools_ai_crawler_current_request_path();
    $export = ll_tools_ai_crawler_resolve_export($path);
    if ($export === null) {
        return;
    }

    $response = ll_tools_ai_crawler_prepare_export_response($method, $export);
    status_header((int) ($response['status'] ?? 200));
    header('Content-Type: ' . $export['content_type']);
    if (!empty($response['ok'])) {
        header('X-Robots-Tag: index, follow');
    } else {
        header('Retry-After: ' . max(1, (int) ($response['retry_after'] ?? 5)));
    }
    header('Cache-Control: ' . (!empty($response['ok'])
        ? ll_tools_ai_crawler_response_cache_control_value() : 'private, no-store, max-age=0'));
    header('Vary: Accept-Language, Cookie');
    header('X-LL-Tools-AI-Crawler-Cache: ' . (string) ($response['cache_status'] ?? 'MISS'));

    if (!empty($response['send_body'])) {
        echo (string) $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    exit;
}
add_action('template_redirect', 'll_tools_ai_crawler_maybe_serve_export', 0);

function ll_tools_ai_crawler_response_cache_control_value(): string {
    $site_locale = (string) get_option('WPLANG', '');
    $site_locale = $site_locale !== '' ? $site_locale : 'en_US';
    $request_locale = function_exists('get_locale') ? (string) get_locale() : '';
    if ($request_locale === '' && function_exists('determine_locale')) {
        $request_locale = (string) determine_locale();
    }

    if ($request_locale !== '' && $request_locale !== $site_locale) {
        return 'private, no-store, max-age=0';
    }

    return 'public, max-age=' . (string) ll_tools_ai_crawler_response_cache_seconds();
}

/**
 * @return array<int,array{href:string,rel:string,type:string,title:string}>
 */
function ll_tools_ai_crawler_discovery_links(): array {
    $links = [
        [
            'href' => home_url('/llms.txt'),
            'rel' => 'alternate',
            'type' => 'text/plain',
            'title' => 'llms.txt',
        ],
        [
            'href' => home_url('/ll-tools/index.md'),
            'rel' => 'alternate',
            'type' => 'text/markdown',
            'title' => 'LL Tools AI index',
        ],
        [
            'href' => home_url('/ll-tools/index.jsonld'),
            'rel' => 'alternate',
            'type' => 'application/ld+json',
            'title' => 'LL Tools AI structured index',
        ],
    ];

    return array_values(array_filter((array) apply_filters('ll_tools_ai_crawler_discovery_links', $links), static function ($link): bool {
        return is_array($link)
            && esc_url_raw((string) ($link['href'] ?? '')) !== ''
            && trim((string) ($link['rel'] ?? '')) !== ''
            && trim((string) ($link['type'] ?? '')) !== '';
    }));
}

function ll_tools_ai_crawler_should_emit_discovery_links(): bool {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return false;
    }

    return (bool) apply_filters('ll_tools_ai_crawler_emit_discovery_links', true);
}

function ll_tools_ai_crawler_render_head_links(): void {
    if (!ll_tools_ai_crawler_should_emit_discovery_links()) {
        return;
    }

    foreach (ll_tools_ai_crawler_discovery_links() as $link) {
        printf(
            "<link rel=\"%s\" type=\"%s\" title=\"%s\" href=\"%s\">\n",
            esc_attr((string) ($link['rel'] ?? 'alternate')),
            esc_attr((string) ($link['type'] ?? '')),
            esc_attr((string) ($link['title'] ?? '')),
            esc_url((string) ($link['href'] ?? ''))
        );
    }
}
add_action('wp_head', 'll_tools_ai_crawler_render_head_links', 2);

function ll_tools_ai_crawler_send_discovery_link_headers(): void {
    if (!ll_tools_ai_crawler_should_emit_discovery_links() || headers_sent()) {
        return;
    }

    foreach (ll_tools_ai_crawler_discovery_links() as $link) {
        $href = esc_url_raw((string) ($link['href'] ?? ''));
        $rel = sanitize_key((string) ($link['rel'] ?? 'alternate'));
        $type = sanitize_mime_type((string) ($link['type'] ?? ''));
        $title = ll_tools_ai_crawler_link_header_param((string) ($link['title'] ?? ''));
        if ($href === '' || $rel === '' || $type === '') {
            continue;
        }

        $header = '<' . $href . '>; rel="' . $rel . '"; type="' . $type . '"';
        if ($title !== '') {
            $header .= '; title="' . $title . '"';
        }
        header('Link: ' . $header, false);
    }
}
add_action('send_headers', 'll_tools_ai_crawler_send_discovery_link_headers', 20);

function ll_tools_ai_crawler_link_header_param(string $value): string {
    $value = ll_tools_ai_crawler_markdown_text($value);
    $value = preg_replace('/[^A-Za-z0-9 ._:-]/', '', $value);

    return trim(is_string($value) ? $value : '');
}

function ll_tools_ai_crawler_response_cache_seconds(): int {
    return max(60, min(DAY_IN_SECONDS, (int) apply_filters('ll_tools_ai_crawler_response_cache_seconds', 10 * MINUTE_IN_SECONDS)));
}

function ll_tools_ai_crawler_cache_group(): string {
    return defined('LL_TOOLS_DICTIONARY_BROWSER_CACHE_GROUP') ? LL_TOOLS_DICTIONARY_BROWSER_CACHE_GROUP : 'll_tools';
}

/**
 * @return array<string,mixed>
 */
function ll_tools_ai_crawler_export_cache_args(array $export): array {
    $locale = function_exists('determine_locale') ? determine_locale() : get_locale();

    return [
        'schema' => 4,
        'key' => sanitize_key((string) ($export['key'] ?? '')),
        'letter' => isset($export['letter']) ? ll_tools_ai_crawler_normalize_dictionary_letter((string) $export['letter']) : '',
        'locale' => (string) $locale,
        'blog_id' => function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0,
        'epochs' => ll_tools_ai_crawler_export_epochs(),
    ];
}

/** One fresh, bounded read; an unavailable generation is never a stable default. */
function ll_tools_ai_crawler_export_epochs(): array {
    global $wpdb;
    $dictionary_option = LL_TOOLS_DICTIONARY_STATIC_CACHE_GENERATION_OPTION;
    $names = [$dictionary_option, 'll_tools_wordset_cache_epoch',
        'll_tools_wc_cache_epoch', 'll_tools_structural_failsafe_epoch',
        'll_tools_quiz_content_cache_epoch', 'll_tools_quiz_content_failsafe_epoch'];
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ("
            . implode(',', array_fill(0, count($names), '%s')) . ')', $names
    ), ARRAY_A);
    if (!is_array($rows) || $wpdb->last_error !== '') {
        ll_tools_ai_crawler_mark_source_incomplete();
        return [];
    }
    $epochs = array_fill_keys($names, 1);
    $epochs[$dictionary_option] = '';
    foreach ($rows as $row) {
        $name = $row['option_name'];
        $epochs[$name] = $name === $dictionary_option
            ? (string) $row['option_value']
            : max(1, (int) $row['option_value']);
    }
    if ($epochs[$dictionary_option] === '') {
        $epochs[$dictionary_option] = ll_tools_public_static_cache_read_generation_option($dictionary_option, true);
    }
    if ($epochs[$dictionary_option] === '' || ll_tools_dictionary_static_cache_is_quarantined()) {
        ll_tools_ai_crawler_mark_source_incomplete();
        return [];
    }
    return $epochs;
}

function ll_tools_ai_crawler_export_cache_key(array $export): string {
    $args = ll_tools_ai_crawler_export_cache_args($export);
    return !empty($args['epochs']) ? 'll_ai_export_' . md5((string) wp_json_encode($args)) : '';
}

function ll_tools_ai_crawler_get_cached_export(array $export): ?string {
    $cache_key = ll_tools_ai_crawler_export_cache_key($export);
    if ($cache_key === '') { return null; }
    $cached = wp_cache_get($cache_key, ll_tools_ai_crawler_cache_group());
    if (false === $cached) {
        $cached = get_transient($cache_key);
    }

    return is_string($cached) && $cached !== '' ? $cached : null;
}

function ll_tools_ai_crawler_set_cached_export(array $export, string $body, string $captured_key = ''): void {
    if ($body === '') {
        return;
    }

    $cache_key = $captured_key !== '' ? $captured_key : ll_tools_ai_crawler_export_cache_key($export);
    if ($cache_key === '') { return; }
    $ttl = ll_tools_ai_crawler_response_cache_seconds();
    wp_cache_set($cache_key, $body, ll_tools_ai_crawler_cache_group(), $ttl);
    set_transient($cache_key, $body, $ttl);
}

function ll_tools_ai_crawler_delete_cached_export(array $export): void {
    $cache_key = ll_tools_ai_crawler_export_cache_key($export);
    if ($cache_key === '') { return; }
    wp_cache_delete($cache_key, ll_tools_ai_crawler_cache_group());
    delete_transient($cache_key);
}

/**
 * @return array{ok:bool,send_body:bool,body:string,cache_status:string,content_length:int}
 */
function ll_tools_ai_crawler_prepare_export_response(string $method, array $export): array {
    $method = strtoupper($method);
    ll_tools_dictionary_browser_clear_query_error();
    unset($GLOBALS['ll_tools_ai_crawler_source_error']);
    $cache_key = ll_tools_ai_crawler_export_cache_key($export);
    if ($cache_key === '') {
        $response = ll_tools_ai_crawler_unavailable_response();
        $response['send_body'] = $method !== 'HEAD';
        return $response;
    }
    $cached_body = ll_tools_ai_crawler_get_cached_export($export);
    if (!empty($GLOBALS['ll_tools_ai_crawler_source_error'])) {
        $response = ll_tools_ai_crawler_unavailable_response();
        $response['send_body'] = $method !== 'HEAD';
        return $response;
    }

    if ($method === 'HEAD') {
        return [
            'ok' => true,
            'send_body' => false,
            'body' => '',
            'cache_status' => is_string($cached_body) ? 'HIT' : 'HEAD',
            'content_length' => is_string($cached_body) ? strlen($cached_body) : 0,
        ];
    }

    if (is_string($cached_body)) {
        return [
            'ok' => true,
            'send_body' => true,
            'body' => $cached_body,
            'cache_status' => 'HIT',
            'content_length' => strlen($cached_body),
        ];
    }

    $lease = ll_tools_public_ajax_acquire_client_lease('ll_ai_export_build_', $cache_key, 1, 60);
    if (empty($lease['acquired'])) {
        return ll_tools_ai_crawler_unavailable_response(503, min(5, (int) $lease['retry_after']));
    }
    $client_lease = [];
    try {
        // Another builder may have finished between the miss and admission.
        $cached_body = ll_tools_ai_crawler_get_cached_export($export);
        if (!empty($GLOBALS['ll_tools_ai_crawler_source_error'])) {
            return ll_tools_ai_crawler_unavailable_response();
        }
        if (is_string($cached_body)) {
            return ['ok' => true, 'send_body' => true, 'body' => $cached_body,
                'cache_status' => 'HIT', 'content_length' => strlen($cached_body)];
        }
        if (!is_user_logged_in()) {
            $identity = ll_tools_ai_crawler_client_identity();
            $allowance = ll_tools_public_ajax_reserve_counter('ll_ai_export_miss_', $identity,
                max(1, min(120, (int) apply_filters('ll_tools_ai_crawler_miss_limit', 30))), MINUTE_IN_SECONDS);
            if (empty($allowance['allowed'])) {
                return ll_tools_ai_crawler_unavailable_response(429, (int) $allowance['retry_after']);
            }
            $client_lease = ll_tools_public_ajax_acquire_client_lease('ll_ai_export_inflight_', $identity, 2, 60);
            if (empty($client_lease['acquired'])) {
                return ll_tools_ai_crawler_unavailable_response(429, min(5, (int) $client_lease['retry_after']));
            }
        }
        $body = ll_tools_ai_crawler_source_read(static function () use ($export): string {
            return ll_tools_ai_crawler_build_export((string) ($export['key'] ?? ''), $export);
        });
        if ($body === '' || !empty($GLOBALS['ll_tools_ai_crawler_source_error'])
            || ll_tools_dictionary_browser_get_query_error() instanceof WP_Error
            || ll_tools_ai_crawler_export_cache_key($export) !== $cache_key
            || !ll_tools_ai_crawler_owns_build_lease($lease)) {
            return ll_tools_ai_crawler_unavailable_response();
        }
        // Never recompute the write key after checking the captured generation.
        ll_tools_ai_crawler_set_cached_export($export, $body, $cache_key);
        return ['ok' => true, 'send_body' => true, 'body' => $body,
            'cache_status' => 'MISS', 'content_length' => strlen($body)];
    } finally {
        ll_tools_public_ajax_release_client_lease($client_lease);
        ll_tools_public_ajax_release_client_lease($lease);
    }
}

function ll_tools_ai_crawler_unavailable_response(int $status = 503, int $retry_after = 5): array {
    $body = __('Dictionary data is temporarily unavailable. Please try again in a moment.', 'll-tools-text-domain') . "\n";
    return ['ok' => false, 'status' => $status, 'retry_after' => max(1, $retry_after),
        'send_body' => true, 'body' => $body, 'cache_status' => 'BYPASS', 'content_length' => strlen($body)];
}

function ll_tools_ai_crawler_client_identity(): string {
    $peer = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $packed = @inet_pton($peer);
    return $packed !== false ? bin2hex($packed) : 'unknown';
}

function ll_tools_ai_crawler_owns_build_lease(array $lease): bool {
    global $wpdb;
    if (empty($lease['option_name']) || (int) ($lease['expires_at'] ?? 0) <= time()) { return false; }
    $wpdb->last_error = '';
    $value = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lease['option_name']));
    return $wpdb->last_error === '' && is_string($value) && hash_equals((string) $lease['lease_value'], $value);
}

/** Capture each source failure before a later successful query can hide it. */
function ll_tools_ai_crawler_source_read(callable $read) {
    ll_tools_dictionary_browser_prepare_source_read();
    $value = $read();
    if (ll_tools_dictionary_browser_capture_query_error('ai_export_source', $value) instanceof WP_Error) {
        $GLOBALS['ll_tools_ai_crawler_source_error'] = true;
    }
    return $value;
}

function ll_tools_ai_crawler_mark_source_incomplete(): void {
    $GLOBALS['ll_tools_ai_crawler_source_error'] = true;
    ll_tools_dictionary_browser_mark_query_error('ai_export_source');
}

function ll_tools_ai_crawler_build_export(string $key, array $args = []): string {
    switch ($key) {
        case 'llms':
            return ll_tools_ai_crawler_build_llms_txt();
        case 'index':
            return ll_tools_ai_crawler_build_index_markdown();
        case 'index-jsonld':
            return ll_tools_ai_crawler_build_index_jsonld($args);
        case 'dictionary':
            return ll_tools_ai_crawler_build_dictionary_markdown();
        case 'dictionary-letter':
            return ll_tools_ai_crawler_build_dictionary_letter_markdown((string) ($args['letter'] ?? ''), $args);
        case 'wordsets':
            return ll_tools_ai_crawler_build_wordsets_markdown();
        case 'content-lessons':
            return ll_tools_ai_crawler_build_content_lessons_markdown();
        case 'notes':
            return ll_tools_ai_crawler_build_notes_markdown();
    }

    return '';
}

function ll_tools_ai_crawler_markdown_document(array $lines): string {
    return rtrim(implode("\n", $lines)) . "\n";
}

function ll_tools_ai_crawler_markdown_text(string $text): string {
    $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES, get_bloginfo('charset') ?: 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text);

    return trim(is_string($text) ? $text : '');
}

function ll_tools_ai_crawler_markdown_inline(string $text): string {
    $text = ll_tools_ai_crawler_markdown_text($text);
    $text = str_replace(['\\', '[', ']', '`'], ['\\\\', '\\[', '\\]', '\\`'], $text);

    return $text;
}

function ll_tools_ai_crawler_markdown_excerpt(string $text, int $max_length = 480): string {
    $text = ll_tools_ai_crawler_markdown_text($text);
    $max_length = max(80, $max_length);
    $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    if ($length <= $max_length) {
        return $text;
    }

    $excerpt = function_exists('mb_substr')
        ? mb_substr($text, 0, $max_length - 3, 'UTF-8')
        : substr($text, 0, $max_length - 3);

    return rtrim((string) $excerpt, " \t\n\r\0\x0B,;:") . '...';
}

function ll_tools_ai_crawler_markdown_heading(string $text): string {
    $text = ll_tools_ai_crawler_markdown_inline($text);
    $text = ltrim($text, '# ');

    return $text !== '' ? $text : __('Untitled', 'll-tools-text-domain');
}

function ll_tools_ai_crawler_markdown_link(string $label, string $url, string $description = ''): string {
    $label = ll_tools_ai_crawler_markdown_inline($label);
    $url = esc_url_raw($url);
    if ($label === '') {
        $label = $url;
    }

    $line = '- [' . $label . '](' . $url . ')';
    $description = ll_tools_ai_crawler_markdown_excerpt($description, 280);
    if ($description !== '') {
        $line .= ': ' . $description;
    }

    return $line;
}

function ll_tools_ai_crawler_site_name(): string {
    $name = ll_tools_ai_crawler_markdown_text((string) get_bloginfo('name'));
    if ($name !== '') {
        return $name;
    }

    $host = (string) parse_url(home_url('/'), PHP_URL_HOST);
    return $host !== '' ? $host : __('LL Tools Site', 'll-tools-text-domain');
}

function ll_tools_ai_crawler_limit(array $args, string $key, string $filter_name, int $default, int $min, int $max): int {
    $value = array_key_exists($key, $args)
        ? (int) $args[$key]
        : (int) apply_filters($filter_name, $default);

    return max($min, min($max, $value));
}

function ll_tools_ai_crawler_dictionary_page_url(): string {
    if (function_exists('ll_tools_get_dictionary_page_url')) {
        $url = (string) ll_tools_get_dictionary_page_url();
        if ($url !== '') {
            return $url;
        }
    }

    return home_url('/');
}

function ll_tools_ai_crawler_dictionary_detail_url(int $entry_id): string {
    return add_query_arg(
        ['ll_dictionary_entry' => (string) max(0, $entry_id)],
        ll_tools_ai_crawler_dictionary_page_url()
    );
}

function ll_tools_ai_crawler_dictionary_title_language(int $wordset_id = 0): string {
    $filtered = apply_filters('ll_tools_ai_crawler_dictionary_title_language', '', max(0, $wordset_id));
    if (is_string($filtered) && trim($filtered) !== '') {
        return function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key($filtered)
            : sanitize_key($filtered);
    }

    if ($wordset_id > 0 && function_exists('ll_tools_dictionary_get_wordset_title_language_code')) {
        return (string) ll_tools_dictionary_get_wordset_title_language_code(max(0, $wordset_id));
    }

    $target_language = (string) get_option('ll_target_language', '');
    if ($target_language !== '') {
        return function_exists('ll_tools_dictionary_normalize_language_key')
            ? ll_tools_dictionary_normalize_language_key($target_language)
            : sanitize_key($target_language);
    }

    return '';
}

function ll_tools_ai_crawler_normalize_dictionary_letter(string $letter): string {
    $letter = trim(rawurldecode($letter));
    $letter = (string) preg_replace('/\.md$/i', '', $letter);
    $language = ll_tools_ai_crawler_dictionary_title_language(0);

    if (function_exists('ll_tools_dictionary_normalize_browse_letter')) {
        return (string) ll_tools_dictionary_normalize_browse_letter($letter, $language);
    }

    if (preg_match('/^([\p{L}\p{N}])/u', $letter, $matches) !== 1) {
        return '';
    }

    $letter = (string) $matches[1];
    return function_exists('mb_strtoupper') ? mb_strtoupper($letter, 'UTF-8') : strtoupper($letter);
}

function ll_tools_ai_crawler_dictionary_letter_url(string $letter): string {
    $letter = ll_tools_ai_crawler_normalize_dictionary_letter($letter);
    if ($letter === '') {
        return home_url('/ll-tools/dictionary.md');
    }

    return home_url('/ll-tools/dictionary/' . rawurlencode($letter) . '.md');
}

function ll_tools_ai_crawler_can_view_wordset($wordset): bool {
    $wordset_id = 0;
    if ($wordset instanceof WP_Term) {
        $wordset_id = (int) $wordset->term_id;
    } elseif (function_exists('ll_tools_resolve_wordset_term_id')) {
        $wordset_id = (int) ll_tools_ai_crawler_source_read(static fn() => ll_tools_resolve_wordset_term_id($wordset));
    } else {
        $wordset_id = (int) $wordset;
    }

    if ($wordset_id <= 0 || !(ll_tools_ai_crawler_source_read(static fn() => get_term($wordset_id, 'wordset')) instanceof WP_Term)) {
        return false;
    }

    // A zero user ID means "current user" to the ordinary access helpers.
    // Shared exports must never inherit that visitor's manager permissions.
    $complete = true;
    $private = !function_exists('ll_tools_is_wordset_private')
        || ll_tools_is_wordset_private($wordset_id, $complete);
    if (!$complete) { ll_tools_ai_crawler_mark_source_incomplete(); }
    return $complete && !$private;
}

function ll_tools_ai_crawler_can_view_category($category): bool {
    $category_id = 0;
    if ($category instanceof WP_Term) {
        $category_id = (int) $category->term_id;
    } elseif (function_exists('ll_tools_resolve_word_category_term_id')) {
        $category_id = (int) ll_tools_ai_crawler_source_read(static fn() => ll_tools_resolve_word_category_term_id($category));
    } else {
        $category_id = (int) $category;
    }

    if ($category_id <= 0 || !(ll_tools_ai_crawler_source_read(static fn() => get_term($category_id, 'word-category')) instanceof WP_Term)) {
        return false;
    }

    $complete = true;
    $private = !function_exists('ll_tools_is_category_private')
        || ll_tools_is_category_private($category_id, $complete);
    if (!$complete) { ll_tools_ai_crawler_mark_source_incomplete(); }
    if (!$complete || $private) {
        return false;
    }
    $owner_id = function_exists('ll_tools_get_category_wordset_owner_id')
        ? (int) ll_tools_get_category_wordset_owner_id($category_id, $complete)
        : 0;
    if (!$complete) { ll_tools_ai_crawler_mark_source_incomplete(); }
    return $complete && ($owner_id <= 0 || ll_tools_ai_crawler_can_view_wordset($owner_id));
}

function ll_tools_ai_crawler_can_view_dictionary_entry(int $entry_id): bool {
    $entry = ll_tools_ai_crawler_source_read(static fn() => get_post($entry_id));
    if ($entry_id <= 0 || !($entry instanceof WP_Post) || $entry->post_type !== 'll_dictionary_entry' || $entry->post_status !== 'publish') {
        return false;
    }
    if ((string) $entry->post_password !== '') {
        return false;
    }

    $explicit_wordset_id = defined('LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY')
        ? (int) ll_tools_ai_crawler_source_read(static fn() => get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY, true))
        : 0;
    if (!empty($GLOBALS['ll_tools_ai_crawler_source_error'])) { return false; }
    if ($explicit_wordset_id > 0 && !ll_tools_ai_crawler_can_view_wordset($explicit_wordset_id)) {
        return false;
    }

    $scope_wordset_ids = function_exists('ll_tools_get_dictionary_entry_scope_wordset_ids')
        ? array_values(array_filter(array_map('intval', ll_tools_ai_crawler_source_read(static fn() => ll_tools_get_dictionary_entry_scope_wordset_ids($entry_id)))))
        : [];
    if (!empty($GLOBALS['ll_tools_ai_crawler_source_error'])) { return false; }
    if (!empty($scope_wordset_ids)) {
        foreach ($scope_wordset_ids as $wordset_id) {
            if (ll_tools_ai_crawler_can_view_wordset($wordset_id)) {
                return true;
            }
        }

        return false;
    }

    return true;
}

function ll_tools_ai_crawler_get_wordset_url(WP_Term $wordset): string {
    if (function_exists('ll_tools_get_wordset_page_view_url')) {
        return (string) ll_tools_get_wordset_page_view_url($wordset);
    }

    $url = get_term_link($wordset);
    return is_string($url) ? $url : home_url('/');
}

/**
 * @return WP_Term[]
 */
function ll_tools_ai_crawler_get_public_wordsets(int $limit): array {
    $limit = max(1, min(100, $limit));
    $terms = ll_tools_ai_crawler_source_read(static fn() => get_terms([
        'taxonomy' => 'wordset',
        'hide_empty' => false,
        'orderby' => 'name',
        'order' => 'ASC',
        'number' => min(200, max($limit, $limit * 3)),
    ]));
    if (is_wp_error($terms) || !is_array($terms)) {
        return [];
    }

    $public_terms = [];
    foreach ($terms as $term) {
        if (!($term instanceof WP_Term) || !ll_tools_ai_crawler_can_view_wordset($term)) {
            continue;
        }
        $public_terms[] = $term;
        if (count($public_terms) >= $limit) {
            break;
        }
    }

    return $public_terms;
}

/**
 * @return array<int,array<string,mixed>>
 */
function ll_tools_ai_crawler_get_public_dictionary_entries(int $limit, int $sense_limit, string $letter = ''): array {
    $limit = max(1, min(100, $limit));
    $sense_limit = max(1, min(8, $sense_limit));
    $letter = ll_tools_ai_crawler_normalize_dictionary_letter($letter);
    $language = ll_tools_ai_crawler_dictionary_title_language(0);

    $items = [];
    if ($letter !== '' && function_exists('ll_tools_dictionary_query_entry_ids_by_browse_constraints')) {
        $candidate_limit = min(500, max(100, $limit * 10));
        $ids = array_values(array_filter(array_map('intval', ll_tools_ai_crawler_source_read(static fn() => ll_tools_dictionary_query_entry_ids_by_browse_constraints(
            ['publish'],
            0,
            $letter,
            '',
            '',
            '',
            $candidate_limit,
            $language
        )))));
        if (!empty($ids)) {
            ll_tools_ai_crawler_source_read(static fn() => update_postmeta_cache($ids));
            if (!empty($GLOBALS['ll_tools_ai_crawler_source_error'])) {
                ll_tools_dictionary_clear_failed_postmeta_prime($ids);
                return [];
            }
        }
        foreach ($ids as $entry_id) {
            $item = ll_tools_ai_crawler_dictionary_entry_item($entry_id, $sense_limit);
            if ($item === null) {
                continue;
            }
            $items[] = $item;
            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    $offset = 0;
    $chunk_size = min(100, max(25, $limit));
    $scan_limit = min(500, max($chunk_size, $limit * 5));

    while (count($items) < $limit && $offset < $scan_limit) {
        $ids = array_values(array_filter(array_map('intval', (array) ll_tools_ai_crawler_source_read(static fn() => get_posts([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'posts_per_page' => min($chunk_size, $scan_limit - $offset),
            'offset' => $offset,
            'fields' => 'ids',
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
        ])))));

        if (empty($ids)) {
            break;
        }

        $offset += count($ids);
        ll_tools_ai_crawler_source_read(static fn() => update_postmeta_cache($ids));
        if (!empty($GLOBALS['ll_tools_ai_crawler_source_error'])) {
            ll_tools_dictionary_clear_failed_postmeta_prime($ids);
            return [];
        }

        foreach ($ids as $entry_id) {
            if ($letter !== '' && function_exists('ll_tools_dictionary_entry_matches_browse_letter')
                && !ll_tools_dictionary_entry_matches_browse_letter($entry_id, $letter, $language)
            ) {
                continue;
            }
            $item = ll_tools_ai_crawler_dictionary_entry_item($entry_id, $sense_limit);
            if ($item === null) {
                continue;
            }

            $items[] = $item;
            if (count($items) >= $limit) {
                break 2;
            }
        }
    }

    return $items;
}

/**
 * @return array<string,mixed>|null
 */
function ll_tools_ai_crawler_dictionary_entry_item(int $entry_id, int $sense_limit): ?array {
    if (!ll_tools_ai_crawler_can_view_dictionary_entry($entry_id)) {
        return null;
    }

    $item = function_exists('ll_tools_dictionary_get_entry_data')
        ? ll_tools_ai_crawler_source_read(static fn() => ll_tools_dictionary_get_entry_data($entry_id, $sense_limit, 0))
        : [];
    if (!empty($GLOBALS['ll_tools_ai_crawler_source_error'])) { return null; }
    if (!is_array($item) || empty($item)) {
        $item = [
            'id' => $entry_id,
            'title' => (string) get_the_title($entry_id),
            'translation' => wp_strip_all_tags((string) get_post_field('post_content', $entry_id)),
            'senses' => [],
            'sense_count' => 0,
            'sources' => [],
            'dialects' => [],
            'wordset_names' => [],
        ];
    }

    $public_wordset_names = [];
    if (function_exists('ll_tools_get_dictionary_entry_scope_wordsets')) {
        foreach (ll_tools_ai_crawler_source_read(static fn() => ll_tools_get_dictionary_entry_scope_wordsets($entry_id)) as $wordset) {
            if (ll_tools_ai_crawler_can_view_wordset((int) ($wordset['id'] ?? 0))) {
                $public_wordset_names[] = (string) ($wordset['name'] ?? '');
            }
        }
    }

    return [
        'id' => (int) ($item['id'] ?? $entry_id),
        'title' => (string) ($item['title'] ?? get_the_title($entry_id)),
        'translation' => (string) ($item['translation'] ?? ''),
        'entry_type' => (string) ($item['entry_type'] ?? ''),
        'pos_label' => (string) ($item['pos_label'] ?? ''),
        'wordset_names' => $public_wordset_names,
        'sources' => is_array($item['sources'] ?? null) ? $item['sources'] : [],
        'dialects' => is_array($item['dialects'] ?? null) ? $item['dialects'] : [],
        'senses' => is_array($item['senses'] ?? null) ? $item['senses'] : [],
        'sense_count' => (int) ($item['sense_count'] ?? 0),
    ];
}

/**
 * @return string[]
 */
function ll_tools_ai_crawler_get_dictionary_letters(int $limit = 64): array {
    static $request_cache = [];

    $limit = max(1, min(100, $limit));
    $cache_key = ll_tools_ai_crawler_export_cache_key(['key' => 'dictionary-letters']) . ':' . $limit;
    if (isset($request_cache[$cache_key])) {
        return $request_cache[$cache_key];
    }

    $language = ll_tools_ai_crawler_dictionary_title_language(0);
    $candidates = [];
    foreach (ll_tools_ai_crawler_query_public_dictionary_raw_letters(max(80, $limit * 3)) as $raw_letter) {
        $letter = function_exists('ll_tools_dictionary_normalize_browse_letter')
            ? ll_tools_dictionary_normalize_browse_letter($raw_letter, $language)
            : ll_tools_ai_crawler_normalize_dictionary_letter($raw_letter);
        if ($letter !== '') {
            $candidates[$letter] = true;
        }
    }

    if (empty($candidates)) {
        $raw_titles = ll_tools_ai_crawler_source_read(static fn() => get_posts([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'posts_per_page' => 500,
            'fields' => 'ids',
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
        ]));
        foreach (array_map('intval', (array) $raw_titles) as $entry_id) {
            if (!ll_tools_ai_crawler_can_view_dictionary_entry($entry_id)) {
                continue;
            }
            $letter = function_exists('ll_tools_dictionary_normalize_browse_letter')
                ? ll_tools_dictionary_normalize_browse_letter((string) get_the_title($entry_id), $language)
                : ll_tools_ai_crawler_normalize_dictionary_letter((string) get_the_title($entry_id));
            if ($letter !== '') {
                $candidates[$letter] = true;
            }
        }
    }

    $ordered_candidates = function_exists('ll_tools_dictionary_order_browse_letters')
        ? ll_tools_dictionary_order_browse_letters($candidates, $language)
        : array_keys($candidates);

    if (!empty($GLOBALS['ll_tools_ai_crawler_source_error'])) { return []; }
    $request_cache[$cache_key] = array_slice($ordered_candidates, 0, $limit);
    return $request_cache[$cache_key];
}

/**
 * @return string[]
 */
function ll_tools_ai_crawler_query_public_dictionary_raw_letters(int $limit = 200): array {
    global $wpdb;

    if (!defined('LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY')) {
        return [];
    }

    $public_wordset_ids = ll_tools_ai_crawler_get_public_wordset_ids_for_dictionary_letters();
    if (empty($public_wordset_ids)) {
        return [];
    }

    $limit = max(1, min(500, $limit));
    $first_letter_sql = 'LEFT(TRIM(p.post_title), 1)';
    $wordset_placeholders = implode(', ', array_fill(0, count($public_wordset_ids), '%s'));
    $params = [
        LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY,
    ];
    foreach ($public_wordset_ids as $wordset_id) {
        $params[] = (string) $wordset_id;
    }
    $params[] = $limit;
    $sql = "
        SELECT {$first_letter_sql} AS raw_letter
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->postmeta} explicit_wordset
               ON explicit_wordset.post_id = p.ID
              AND explicit_wordset.meta_key = %s
              AND explicit_wordset.meta_value IN ({$wordset_placeholders})
        WHERE p.post_type = 'll_dictionary_entry'
          AND p.post_status = 'publish'
          AND OCTET_LENGTH(p.post_password) = 0
          AND TRIM(p.post_title) <> ''
        GROUP BY BINARY {$first_letter_sql}
        ORDER BY raw_letter ASC
        LIMIT %d
    ";

    $raw_letters = (array) ll_tools_ai_crawler_source_read(static fn() => $wpdb->get_col($wpdb->prepare($sql, $params)));
    return array_values(array_filter(array_map('strval', $raw_letters), static function (string $letter): bool {
        return trim($letter) !== '';
    }));
}

/**
 * @return int[]
 */
function ll_tools_ai_crawler_get_public_wordset_ids_for_dictionary_letters(): array {
    static $request_cache = [];

    $cache_key = ll_tools_ai_crawler_export_cache_key(['key' => 'dictionary-letter-wordsets']);
    if (isset($request_cache[$cache_key])) {
        return $request_cache[$cache_key];
    }

    $terms = ll_tools_ai_crawler_source_read(static fn() => get_terms([
        'taxonomy' => 'wordset',
        'hide_empty' => false,
        'fields' => 'ids',
        'number' => 500,
        'orderby' => 'id',
        'order' => 'ASC',
    ]));
    if (is_wp_error($terms) || !is_array($terms)) {
        return [];
    }

    $ids = [];
    foreach (array_map('intval', $terms) as $term_id) {
        if ($term_id > 0 && ll_tools_ai_crawler_can_view_wordset($term_id)) {
            $ids[] = $term_id;
        }
    }

    if (!empty($GLOBALS['ll_tools_ai_crawler_source_error'])) { return []; }
    $request_cache[$cache_key] = array_values(array_unique($ids));
    return $request_cache[$cache_key];
}

/**
 * @return array<int,WP_Post>
 */
function ll_tools_ai_crawler_get_public_vocab_lessons(int $limit): array {
    $limit = max(1, min(100, $limit));
    $posts = ll_tools_ai_crawler_source_read(static fn() => get_posts([
        'post_type' => 'll_vocab_lesson',
        'post_status' => 'publish',
        'posts_per_page' => min(200, max($limit, $limit * 3)),
        'orderby' => 'title',
        'order' => 'ASC',
        'no_found_rows' => true,
    ]));

    $lessons = [];
    foreach ((array) $posts as $post) {
        if (!($post instanceof WP_Post) || (string) $post->post_password !== '') {
            continue;
        }

        $wordset_id = defined('LL_TOOLS_VOCAB_LESSON_WORDSET_META')
            ? (int) ll_tools_ai_crawler_source_read(static fn() => get_post_meta((int) $post->ID, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true))
            : 0;
        $category_id = defined('LL_TOOLS_VOCAB_LESSON_CATEGORY_META')
            ? (int) ll_tools_ai_crawler_source_read(static fn() => get_post_meta((int) $post->ID, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true))
            : 0;
        if ($wordset_id > 0 && !ll_tools_ai_crawler_can_view_wordset($wordset_id)) {
            continue;
        }
        if ($category_id > 0 && !ll_tools_ai_crawler_can_view_category($category_id)) {
            continue;
        }

        $lessons[] = $post;
        if (count($lessons) >= $limit) {
            break;
        }
    }

    return $lessons;
}

/**
 * @return array<int,WP_Post>
 */
function ll_tools_ai_crawler_get_public_content_lessons(int $limit): array {
    $limit = max(1, min(100, $limit));
    $posts = ll_tools_ai_crawler_source_read(static fn() => get_posts([
        'post_type' => 'll_content_lesson',
        'post_status' => 'publish',
        'posts_per_page' => min(200, max($limit, $limit * 3)),
        'orderby' => 'title',
        'order' => 'ASC',
        'no_found_rows' => true,
        'meta_query' => [
            ll_tools_legacy_lesson_retained_source_catalog_exclusion(),
        ],
    ]));

    $lessons = [];
    foreach ((array) $posts as $post) {
        if (!($post instanceof WP_Post) || (string) $post->post_password !== '') {
            continue;
        }

        $wordset_id = function_exists('ll_tools_get_content_lesson_wordset_id')
            ? (int) ll_tools_ai_crawler_source_read(static fn() => ll_tools_get_content_lesson_wordset_id((int) $post->ID))
            : 0;
        if ($wordset_id > 0 && !ll_tools_ai_crawler_can_view_wordset($wordset_id)) {
            continue;
        }

        $lessons[] = $post;
        if (count($lessons) >= $limit) {
            break;
        }
    }

    return $lessons;
}

function ll_tools_ai_crawler_build_llms_txt(): string {
    $site_name = ll_tools_ai_crawler_site_name();
    $lines = [
        '# ' . ll_tools_ai_crawler_markdown_heading($site_name),
        '',
        '> ' . __('Public LL Tools language-learning content, optimized for AI agents and crawlers.', 'll-tools-text-domain'),
        '',
        __('This file lists anonymous, read-only public content. Use canonical HTML URLs for citation and the Markdown exports for compact context. Admin screens, editor workflows, recording tools, REST mutation endpoints, and private wordsets are not public crawl targets.', 'll-tools-text-domain'),
        '',
        '## Core',
        ll_tools_ai_crawler_markdown_link(__('LL Tools AI index', 'll-tools-text-domain'), home_url('/ll-tools/index.md'), __('Compact generated Markdown index for AI agents.', 'll-tools-text-domain')),
        ll_tools_ai_crawler_markdown_link(__('Dictionary', 'll-tools-text-domain'), ll_tools_ai_crawler_dictionary_page_url(), __('Public dictionary search and browse page.', 'll-tools-text-domain')),
        '',
        '## Markdown Exports',
        ll_tools_ai_crawler_markdown_link(__('Dictionary Markdown', 'll-tools-text-domain'), home_url('/ll-tools/dictionary.md'), __('Bounded public dictionary entries with definitions, sources, and canonical detail links.', 'll-tools-text-domain')),
        ll_tools_ai_crawler_markdown_link(__('Wordsets Markdown', 'll-tools-text-domain'), home_url('/ll-tools/wordsets.md'), __('Public wordset hubs and public vocab lessons.', 'll-tools-text-domain')),
        ll_tools_ai_crawler_markdown_link(__('Content Lessons Markdown', 'll-tools-text-domain'), home_url('/ll-tools/content-lessons.md'), __('Public content lessons with compact transcript samples.', 'll-tools-text-domain')),
        '',
        '## Structured Data',
        ll_tools_ai_crawler_markdown_link(__('AI index JSON-LD', 'll-tools-text-domain'), home_url('/ll-tools/index.jsonld'), __('Schema.org structured discovery graph for the generated public exports.', 'll-tools-text-domain')),
        '',
        '## Optional',
        ll_tools_ai_crawler_markdown_link(__('AI crawler notes', 'll-tools-text-domain'), home_url('/ll-tools/ai-crawler.md'), __('Operational notes about how these generated files should be interpreted.', 'll-tools-text-domain')),
    ];

    return ll_tools_ai_crawler_markdown_document($lines);
}

function ll_tools_ai_crawler_build_index_markdown(): string {
    $site_name = ll_tools_ai_crawler_site_name();
    $lines = [
        '# ' . ll_tools_ai_crawler_markdown_heading(sprintf(
            /* translators: %s: Site name. */
            __('%s LL Tools AI Index', 'll-tools-text-domain'),
            $site_name
        )),
        '',
        __('This generated index points AI agents at compact public LL Tools content. It is intentionally read-only and bounded; the linked HTML pages remain the canonical source for citation.', 'll-tools-text-domain'),
        '',
        '## Discovery',
        ll_tools_ai_crawler_markdown_link(__('Root llms.txt', 'll-tools-text-domain'), home_url('/llms.txt'), __('Site-level AI discovery file.', 'll-tools-text-domain')),
        ll_tools_ai_crawler_markdown_link(__('LL Tools llms.txt', 'll-tools-text-domain'), home_url('/ll-tools/llms.txt'), __('Plugin-scoped copy of the discovery file.', 'll-tools-text-domain')),
        ll_tools_ai_crawler_markdown_link(__('AI index JSON-LD', 'll-tools-text-domain'), home_url('/ll-tools/index.jsonld'), __('Schema.org structured discovery graph for the generated public exports.', 'll-tools-text-domain')),
        '',
        '## Public Content',
        ll_tools_ai_crawler_markdown_link(__('Dictionary Markdown', 'll-tools-text-domain'), home_url('/ll-tools/dictionary.md'), __('Headwords, summaries, sources, dialects, and dictionary detail links.', 'll-tools-text-domain')),
        ll_tools_ai_crawler_markdown_link(__('Wordsets Markdown', 'll-tools-text-domain'), home_url('/ll-tools/wordsets.md'), __('Public wordset landing pages and vocab lesson routes.', 'll-tools-text-domain')),
        ll_tools_ai_crawler_markdown_link(__('Content Lessons Markdown', 'll-tools-text-domain'), home_url('/ll-tools/content-lessons.md'), __('Content lessons and compact transcript cue samples.', 'll-tools-text-domain')),
        '',
        '## Notes',
        ll_tools_ai_crawler_markdown_link(__('AI crawler notes', 'll-tools-text-domain'), home_url('/ll-tools/ai-crawler.md'), __('Scope and interpretation notes for these generated exports.', 'll-tools-text-domain')),
    ];

    $letters = ll_tools_ai_crawler_get_dictionary_letters();
    if (!empty($letters)) {
        $lines[] = '';
        $lines[] = '## ' . __('Dictionary Letter Chunks', 'll-tools-text-domain');
        $lines[] = __('Letter chunks expose smaller dictionary slices for agents that need focused context instead of a broad sample.', 'll-tools-text-domain');
        foreach ($letters as $letter) {
            $lines[] = ll_tools_ai_crawler_markdown_link(
                sprintf(
                    /* translators: %s: Dictionary browse letter. */
                    __('Dictionary letter %s', 'll-tools-text-domain'),
                    $letter
                ),
                ll_tools_ai_crawler_dictionary_letter_url($letter)
            );
        }
    }

    return ll_tools_ai_crawler_markdown_document($lines);
}

function ll_tools_ai_crawler_build_index_jsonld(array $args = []): string {
    $entry_limit = ll_tools_ai_crawler_limit($args, 'dictionary_entry_limit', 'll_tools_ai_crawler_jsonld_dictionary_entry_limit', 20, 1, 50);
    $letter_limit = ll_tools_ai_crawler_limit($args, 'dictionary_letter_limit', 'll_tools_ai_crawler_jsonld_dictionary_letter_limit', 64, 1, 100);
    $site_name = ll_tools_ai_crawler_site_name();
    $index_id = home_url('/ll-tools/index.jsonld#ai-index');
    $dictionary_id = home_url('/ll-tools/dictionary.md#dictionary');

    $downloads = [
        [
            '@type' => 'DataDownload',
            'name' => __('Root llms.txt', 'll-tools-text-domain'),
            'encodingFormat' => 'text/plain',
            'contentUrl' => home_url('/llms.txt'),
        ],
        [
            '@type' => 'DataDownload',
            'name' => __('AI index Markdown', 'll-tools-text-domain'),
            'encodingFormat' => 'text/markdown',
            'contentUrl' => home_url('/ll-tools/index.md'),
        ],
        [
            '@type' => 'DataDownload',
            'name' => __('Dictionary Markdown', 'll-tools-text-domain'),
            'encodingFormat' => 'text/markdown',
            'contentUrl' => home_url('/ll-tools/dictionary.md'),
        ],
        [
            '@type' => 'DataDownload',
            'name' => __('Wordsets Markdown', 'll-tools-text-domain'),
            'encodingFormat' => 'text/markdown',
            'contentUrl' => home_url('/ll-tools/wordsets.md'),
        ],
        [
            '@type' => 'DataDownload',
            'name' => __('Content Lessons Markdown', 'll-tools-text-domain'),
            'encodingFormat' => 'text/markdown',
            'contentUrl' => home_url('/ll-tools/content-lessons.md'),
        ],
    ];

    $letters = ll_tools_ai_crawler_get_dictionary_letters($letter_limit);
    $letter_items = [];
    foreach ($letters as $index => $letter) {
        $letter_items[] = [
            '@type' => 'ListItem',
            'position' => $index + 1,
            'name' => $letter,
            'url' => ll_tools_ai_crawler_dictionary_letter_url($letter),
        ];
    }

    $terms = [];
    foreach (ll_tools_ai_crawler_get_public_dictionary_entries($entry_limit, 2) as $entry) {
        $entry_id = (int) ($entry['id'] ?? 0);
        $name = ll_tools_ai_crawler_markdown_text((string) ($entry['title'] ?? ''));
        if ($entry_id <= 0 || $name === '') {
            continue;
        }

        $description = ll_tools_ai_crawler_markdown_excerpt((string) ($entry['translation'] ?? ''), 360);
        if ($description === '') {
            foreach ((array) ($entry['senses'] ?? []) as $sense) {
                if (!is_array($sense)) {
                    continue;
                }
                $description = ll_tools_ai_crawler_dictionary_sense_line($sense);
                if ($description !== '') {
                    break;
                }
            }
        }

        $term = [
            '@type' => 'DefinedTerm',
            '@id' => ll_tools_ai_crawler_dictionary_detail_url($entry_id) . '#term',
            'name' => $name,
            'url' => ll_tools_ai_crawler_dictionary_detail_url($entry_id),
            'inDefinedTermSet' => [
                '@id' => $dictionary_id,
            ],
            'identifier' => 'll_dictionary_entry:' . (string) $entry_id,
        ];
        if ($description !== '') {
            $term['description'] = $description;
        }

        $terms[] = $term;
    }

    $graph = [
        [
            '@type' => 'WebSite',
            '@id' => home_url('/#website'),
            'name' => $site_name,
            'url' => home_url('/'),
            'hasPart' => [
                ['@id' => $index_id],
                ['@id' => $dictionary_id],
            ],
        ],
        [
            '@type' => 'Dataset',
            '@id' => $index_id,
            'name' => sprintf(
                /* translators: %s: Site name. */
                __('%s LL Tools AI discovery index', 'll-tools-text-domain'),
                $site_name
            ),
            'description' => __('Generated, bounded, anonymous-public LL Tools discovery index for AI agents.', 'll-tools-text-domain'),
            'url' => home_url('/ll-tools/index.md'),
            'encodingFormat' => ['text/markdown', 'application/ld+json'],
            'distribution' => $downloads,
        ],
        [
            '@type' => 'DefinedTermSet',
            '@id' => $dictionary_id,
            'name' => __('Public Dictionary', 'll-tools-text-domain'),
            'description' => __('Bounded public dictionary entries exposed for compact AI context.', 'll-tools-text-domain'),
            'url' => home_url('/ll-tools/dictionary.md'),
        ],
    ];

    if (!empty($terms)) {
        $graph[2]['hasDefinedTerm'] = $terms;
    }
    if (!empty($letter_items)) {
        $graph[] = [
            '@type' => 'ItemList',
            '@id' => home_url('/ll-tools/dictionary.md#letter-chunks'),
            'name' => __('Dictionary letter Markdown exports', 'll-tools-text-domain'),
            'itemListElement' => $letter_items,
        ];
    }

    $json = wp_json_encode(
        [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
    );

    return is_string($json) ? $json . "\n" : "{}\n";
}

function ll_tools_ai_crawler_build_dictionary_markdown(array $args = []): string {
    $limit = ll_tools_ai_crawler_limit($args, 'limit', 'll_tools_ai_crawler_dictionary_limit', 50, 1, 100);
    $sense_limit = ll_tools_ai_crawler_limit($args, 'sense_limit', 'll_tools_ai_crawler_dictionary_sense_limit', 4, 1, 8);
    $entries = ll_tools_ai_crawler_get_public_dictionary_entries($limit, $sense_limit);
    $letters = ll_tools_ai_crawler_get_dictionary_letters();

    $lines = [
        '# ' . ll_tools_ai_crawler_markdown_heading(__('Public Dictionary', 'll-tools-text-domain')),
        '',
        sprintf(
            /* translators: %d: Entry limit. */
            __('This bounded export includes up to %d anonymous public dictionary entries. Use each canonical detail URL for citation and the public dictionary page for search.', 'll-tools-text-domain'),
            $limit
        ),
        '',
        ll_tools_ai_crawler_markdown_link(__('Public dictionary page', 'll-tools-text-domain'), ll_tools_ai_crawler_dictionary_page_url()),
    ];

    if (!empty($letters)) {
        $lines[] = '';
        $lines[] = '## ' . __('Dictionary Letter Chunks', 'll-tools-text-domain');
        foreach ($letters as $letter) {
            $lines[] = ll_tools_ai_crawler_markdown_link(
                sprintf(
                    /* translators: %s: Dictionary browse letter. */
                    __('Letter %s', 'll-tools-text-domain'),
                    $letter
                ),
                ll_tools_ai_crawler_dictionary_letter_url($letter)
            );
        }
    }

    if (empty($entries)) {
        $lines[] = '';
        $lines[] = __('No public dictionary entries are currently available.', 'll-tools-text-domain');
        return ll_tools_ai_crawler_markdown_document($lines);
    }

    return ll_tools_ai_crawler_markdown_document(ll_tools_ai_crawler_append_dictionary_entries($lines, $entries));
}

function ll_tools_ai_crawler_build_dictionary_letter_markdown(string $letter, array $args = []): string {
    $letter = ll_tools_ai_crawler_normalize_dictionary_letter($letter);
    if ($letter === '') {
        return '';
    }

    $limit = ll_tools_ai_crawler_limit($args, 'limit', 'll_tools_ai_crawler_dictionary_letter_limit', 25, 1, 50);
    $sense_limit = ll_tools_ai_crawler_limit($args, 'sense_limit', 'll_tools_ai_crawler_dictionary_sense_limit', 4, 1, 8);
    $entries = ll_tools_ai_crawler_get_public_dictionary_entries($limit, $sense_limit, $letter);

    $lines = [
        '# ' . ll_tools_ai_crawler_markdown_heading(sprintf(
            /* translators: %s: Dictionary browse letter. */
            __('Public Dictionary: %s', 'll-tools-text-domain'),
            $letter
        )),
        '',
        sprintf(
            /* translators: 1: Entry limit. 2: Dictionary browse letter. */
            __('This bounded export includes up to %1$d anonymous public dictionary entries for the browse letter %2$s.', 'll-tools-text-domain'),
            $limit,
            $letter
        ),
        '',
        ll_tools_ai_crawler_markdown_link(__('Dictionary Markdown index', 'll-tools-text-domain'), home_url('/ll-tools/dictionary.md')),
        ll_tools_ai_crawler_markdown_link(__('Public dictionary page', 'll-tools-text-domain'), ll_tools_ai_crawler_dictionary_page_url()),
    ];

    if (empty($entries)) {
        $lines[] = '';
        $lines[] = __('No public dictionary entries are currently available for this letter.', 'll-tools-text-domain');
        return ll_tools_ai_crawler_markdown_document($lines);
    }

    return ll_tools_ai_crawler_markdown_document(ll_tools_ai_crawler_append_dictionary_entries($lines, $entries));
}

/**
 * @param array<int,string> $lines
 * @param array<int,array<string,mixed>> $entries
 * @return array<int,string>
 */
function ll_tools_ai_crawler_append_dictionary_entries(array $lines, array $entries): array {
    foreach ($entries as $entry) {
        $entry_id = (int) ($entry['id'] ?? 0);
        $title = ll_tools_ai_crawler_markdown_heading((string) ($entry['title'] ?? ''));
        $translation = ll_tools_ai_crawler_markdown_excerpt((string) ($entry['translation'] ?? ''), 560);
        $lines[] = '';
        $lines[] = '## ' . $title;
        $lines[] = '- ' . __('Canonical URL:', 'll-tools-text-domain') . ' ' . esc_url_raw(ll_tools_ai_crawler_dictionary_detail_url($entry_id));
        if ($translation !== '') {
            $lines[] = '- ' . __('Summary:', 'll-tools-text-domain') . ' ' . $translation;
        }

        $pos = ll_tools_ai_crawler_markdown_text((string) ($entry['pos_label'] ?? $entry['entry_type'] ?? ''));
        if ($pos !== '') {
            $lines[] = '- ' . __('Part of speech:', 'll-tools-text-domain') . ' ' . $pos;
        }

        $wordset_names = ll_tools_ai_crawler_markdown_list_values((array) ($entry['wordset_names'] ?? []));
        if (!empty($wordset_names)) {
            $lines[] = '- ' . __('Wordsets:', 'll-tools-text-domain') . ' ' . implode(', ', $wordset_names);
        }

        $source_labels = ll_tools_ai_crawler_dictionary_source_labels((array) ($entry['sources'] ?? []));
        if (!empty($source_labels)) {
            $lines[] = '- ' . __('Sources:', 'll-tools-text-domain') . ' ' . implode(', ', $source_labels);
        }

        $dialects = ll_tools_ai_crawler_markdown_list_values((array) ($entry['dialects'] ?? []));
        if (!empty($dialects)) {
            $lines[] = '- ' . __('Dialects:', 'll-tools-text-domain') . ' ' . implode(', ', $dialects);
        }

        $senses = (array) ($entry['senses'] ?? []);
        if (!empty($senses)) {
            $lines[] = '';
            $lines[] = '### ' . __('Senses', 'll-tools-text-domain');
            foreach ($senses as $sense) {
                if (!is_array($sense)) {
                    continue;
                }
                $line = ll_tools_ai_crawler_dictionary_sense_line($sense);
                if ($line !== '') {
                    $lines[] = '- ' . $line;
                }
            }
        }
    }

    return $lines;
}

/**
 * @return string[]
 */
function ll_tools_ai_crawler_markdown_list_values(array $values): array {
    $clean = [];
    foreach ($values as $value) {
        $value = ll_tools_ai_crawler_markdown_text(is_scalar($value) ? (string) $value : '');
        if ($value !== '' && !in_array($value, $clean, true)) {
            $clean[] = $value;
        }
    }

    return $clean;
}

/**
 * @return string[]
 */
function ll_tools_ai_crawler_dictionary_source_labels(array $sources): array {
    $labels = [];
    foreach ($sources as $source) {
        if (!is_array($source)) {
            continue;
        }
        $label = ll_tools_ai_crawler_markdown_text((string) ($source['label'] ?? $source['id'] ?? ''));
        if ($label !== '' && !in_array($label, $labels, true)) {
            $labels[] = $label;
        }
    }

    return $labels;
}

function ll_tools_ai_crawler_dictionary_sense_line(array $sense): string {
    $definition = ll_tools_ai_crawler_markdown_excerpt((string) ($sense['definition'] ?? ''), 420);
    if ($definition === '' && isset($sense['translations']) && is_array($sense['translations'])) {
        foreach ($sense['translations'] as $translation) {
            $definition = ll_tools_ai_crawler_markdown_excerpt(is_scalar($translation) ? (string) $translation : '', 420);
            if ($definition !== '') {
                break;
            }
        }
    }
    if ($definition === '') {
        return '';
    }

    $meta = [];
    $entry_type = ll_tools_ai_crawler_markdown_text((string) ($sense['entry_type'] ?? ''));
    if ($entry_type !== '') {
        $meta[] = $entry_type;
    }
    if (function_exists('ll_tools_dictionary_get_sense_source')) {
        $source = ll_tools_dictionary_get_sense_source($sense);
        $source_label = ll_tools_ai_crawler_markdown_text((string) ($source['label'] ?? ''));
        if ($source_label !== '') {
            $meta[] = $source_label;
        }
    } else {
        $source_label = ll_tools_ai_crawler_markdown_text((string) ($sense['source_dictionary'] ?? $sense['source_id'] ?? ''));
        if ($source_label !== '') {
            $meta[] = $source_label;
        }
    }

    $dialects = [];
    if (isset($sense['dialects']) && is_array($sense['dialects'])) {
        $dialects = ll_tools_ai_crawler_markdown_list_values($sense['dialects']);
    } elseif (isset($sense['dialects']) && is_scalar($sense['dialects'])) {
        $dialects = ll_tools_ai_crawler_markdown_list_values(preg_split('/\s*[,;]\s*/', (string) $sense['dialects']) ?: []);
    }
    if (!empty($dialects)) {
        $meta[] = implode(', ', $dialects);
    }

    return $definition . (!empty($meta) ? ' (' . implode('; ', array_values(array_unique($meta))) . ')' : '');
}

function ll_tools_ai_crawler_build_wordsets_markdown(array $args = []): string {
    $wordset_limit = ll_tools_ai_crawler_limit($args, 'wordset_limit', 'll_tools_ai_crawler_wordset_limit', 50, 1, 100);
    $lesson_limit = ll_tools_ai_crawler_limit($args, 'lesson_limit', 'll_tools_ai_crawler_vocab_lesson_limit', 50, 1, 100);
    $wordsets = ll_tools_ai_crawler_get_public_wordsets($wordset_limit);
    $lessons = ll_tools_ai_crawler_get_public_vocab_lessons($lesson_limit);

    $lines = [
        '# ' . ll_tools_ai_crawler_markdown_heading(__('Public Wordsets and Vocab Lessons', 'll-tools-text-domain')),
        '',
        __('This export lists anonymous public wordset hubs and vocab lessons. Private wordsets and private categories are excluded.', 'll-tools-text-domain'),
        '',
        '## ' . __('Wordsets', 'll-tools-text-domain'),
    ];

    if (empty($wordsets)) {
        $lines[] = __('No public wordsets are currently available.', 'll-tools-text-domain');
    } else {
        foreach ($wordsets as $wordset) {
            $lines[] = ll_tools_ai_crawler_markdown_link(
                (string) $wordset->name,
                ll_tools_ai_crawler_get_wordset_url($wordset),
                (string) $wordset->description
            );
        }
    }

    $lines[] = '';
    $lines[] = '## ' . __('Vocab Lessons', 'll-tools-text-domain');
    if (empty($lessons)) {
        $lines[] = __('No public vocab lessons are currently available.', 'll-tools-text-domain');
    } else {
        foreach ($lessons as $lesson) {
            $description = ll_tools_ai_crawler_vocab_lesson_description($lesson);
            $lines[] = ll_tools_ai_crawler_markdown_link((string) get_the_title($lesson), (string) get_permalink($lesson), $description);
        }
    }

    return ll_tools_ai_crawler_markdown_document($lines);
}

function ll_tools_ai_crawler_vocab_lesson_description(WP_Post $lesson): string {
    $parts = [];
    $wordset_id = defined('LL_TOOLS_VOCAB_LESSON_WORDSET_META')
        ? (int) ll_tools_ai_crawler_source_read(static fn() => get_post_meta((int) $lesson->ID, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true))
        : 0;
    if ($wordset_id > 0) {
        $wordset = ll_tools_ai_crawler_source_read(static fn() => get_term($wordset_id, 'wordset'));
        if ($wordset instanceof WP_Term && !is_wp_error($wordset)) {
            $parts[] = sprintf(
                /* translators: %s: Wordset name. */
                __('Wordset: %s', 'll-tools-text-domain'),
                (string) $wordset->name
            );
        }
    }

    $category_id = defined('LL_TOOLS_VOCAB_LESSON_CATEGORY_META')
        ? (int) ll_tools_ai_crawler_source_read(static fn() => get_post_meta((int) $lesson->ID, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true))
        : 0;
    if ($category_id > 0 && ll_tools_ai_crawler_can_view_category($category_id)) {
        $category = ll_tools_ai_crawler_source_read(static fn() => get_term($category_id, 'word-category'));
        if ($category instanceof WP_Term && !is_wp_error($category)) {
            $label = function_exists('ll_tools_get_category_display_name')
                ? (string) ll_tools_get_category_display_name($category, ['wordset_ids' => [$wordset_id]])
                : (string) $category->name;
            if ($label !== '') {
                $parts[] = sprintf(
                    /* translators: %s: Category name. */
                    __('Category: %s', 'll-tools-text-domain'),
                    $label
                );
            }
        }
    }

    return implode('; ', array_map('ll_tools_ai_crawler_markdown_text', $parts));
}

function ll_tools_ai_crawler_build_content_lessons_markdown(array $args = []): string {
    $lesson_limit = ll_tools_ai_crawler_limit($args, 'lesson_limit', 'll_tools_ai_crawler_content_lesson_limit', 50, 1, 100);
    $cue_limit = ll_tools_ai_crawler_limit($args, 'cue_limit', 'll_tools_ai_crawler_content_lesson_cue_limit', 8, 0, 20);
    $lessons = ll_tools_ai_crawler_get_public_content_lessons($lesson_limit);

    $lines = [
        '# ' . ll_tools_ai_crawler_markdown_heading(__('Public Content Lessons', 'll-tools-text-domain')),
        '',
        sprintf(
            /* translators: %d: Lesson limit. */
            __('This bounded export includes up to %d public content lessons. Transcript cues are compact samples; use the canonical lesson URL for the full page.', 'll-tools-text-domain'),
            $lesson_limit
        ),
    ];

    if (empty($lessons)) {
        $lines[] = '';
        $lines[] = __('No public content lessons are currently available.', 'll-tools-text-domain');
        return ll_tools_ai_crawler_markdown_document($lines);
    }

    foreach ($lessons as $lesson) {
        $lines[] = '';
        $lines[] = '## ' . ll_tools_ai_crawler_markdown_heading((string) get_the_title($lesson));
        $lines[] = '- ' . __('Canonical URL:', 'll-tools-text-domain') . ' ' . esc_url_raw((string) get_permalink($lesson));

        $card = function_exists('ll_tools_get_content_lesson_card_data')
            ? ll_tools_get_content_lesson_card_data($lesson)
            : [];
        $excerpt = ll_tools_ai_crawler_markdown_excerpt((string) ($card['excerpt'] ?? $lesson->post_excerpt ?? ''), 360);
        if ($excerpt !== '') {
            $lines[] = '- ' . __('Summary:', 'll-tools-text-domain') . ' ' . $excerpt;
        }

        $media_label = ll_tools_ai_crawler_markdown_text((string) ($card['media_label'] ?? ''));
        if ($media_label !== '') {
            $lines[] = '- ' . __('Media:', 'll-tools-text-domain') . ' ' . $media_label;
        }

        $wordset_id = (int) ($card['wordset_id'] ?? 0);
        if ($wordset_id > 0) {
            $wordset = get_term($wordset_id, 'wordset');
            if ($wordset instanceof WP_Term && !is_wp_error($wordset)) {
                $lines[] = '- ' . __('Wordset:', 'll-tools-text-domain') . ' ' . ll_tools_ai_crawler_markdown_text((string) $wordset->name);
            }
        }

        $category_labels = ll_tools_ai_crawler_content_lesson_category_labels((array) ($card['category_ids'] ?? []), $wordset_id);
        if (!empty($category_labels)) {
            $lines[] = '- ' . __('Categories:', 'll-tools-text-domain') . ' ' . implode(', ', $category_labels);
        }

        $cue_lines = ll_tools_ai_crawler_content_lesson_cue_lines((int) $lesson->ID, $cue_limit);
        if (!empty($cue_lines)) {
            $lines[] = '';
            $lines[] = '### ' . __('Transcript Sample', 'll-tools-text-domain');
            foreach ($cue_lines as $cue_line) {
                $lines[] = '- ' . $cue_line;
            }
        }
    }

    return ll_tools_ai_crawler_markdown_document($lines);
}

/**
 * @return string[]
 */
function ll_tools_ai_crawler_content_lesson_category_labels(array $category_ids, int $wordset_id): array {
    $labels = [];
    foreach (array_values(array_unique(array_filter(array_map('intval', $category_ids)))) as $category_id) {
        if (!ll_tools_ai_crawler_can_view_category($category_id)) {
            continue;
        }
        $category = get_term($category_id, 'word-category');
        if (!($category instanceof WP_Term) || is_wp_error($category)) {
            continue;
        }
        $label = function_exists('ll_tools_get_category_display_name')
            ? (string) ll_tools_get_category_display_name($category, ['wordset_ids' => [$wordset_id]])
            : (string) $category->name;
        $label = ll_tools_ai_crawler_markdown_text($label);
        if ($label !== '' && !in_array($label, $labels, true)) {
            $labels[] = $label;
        }
    }

    return $labels;
}

/**
 * @return string[]
 */
function ll_tools_ai_crawler_content_lesson_cue_lines(int $lesson_id, int $limit): array {
    if ($limit <= 0 || !function_exists('ll_tools_get_content_lesson_cues')) {
        return [];
    }

    $lines = [];
    $cues = ll_tools_get_content_lesson_cues($lesson_id);
    foreach ((array) $cues as $cue) {
        if (!is_array($cue)) {
            continue;
        }
        $text = ll_tools_ai_crawler_markdown_excerpt((string) ($cue['text'] ?? ''), 360);
        if ($text === '') {
            continue;
        }
        $start_ms = max(0, (int) ($cue['start_ms'] ?? 0));
        $prefix = $start_ms > 0 ? '[' . ll_tools_ai_crawler_format_timecode($start_ms) . '] ' : '';
        $lines[] = $prefix . $text;
        if (count($lines) >= $limit) {
            break;
        }
    }

    return $lines;
}

function ll_tools_ai_crawler_format_timecode(int $ms): string {
    $seconds = intdiv(max(0, $ms), 1000);
    $hours = intdiv($seconds, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $remaining = $seconds % 60;

    if ($hours > 0) {
        return sprintf('%d:%02d:%02d', $hours, $minutes, $remaining);
    }

    return sprintf('%d:%02d', $minutes, $remaining);
}

function ll_tools_ai_crawler_build_notes_markdown(): string {
    $lines = [
        '# ' . ll_tools_ai_crawler_markdown_heading(__('LL Tools AI Crawler Notes', 'll-tools-text-domain')),
        '',
        __('These generated files are intended to help AI agents discover and summarize public LL Tools content efficiently.', 'll-tools-text-domain'),
        '',
        '## ' . __('Scope', 'll-tools-text-domain'),
        '- ' . __('Only anonymous public content is included.', 'll-tools-text-domain'),
        '- ' . __('Exports are bounded snapshots and may omit older or less relevant public records.', 'll-tools-text-domain'),
        '- ' . __('Canonical HTML pages remain the source of record for citation and full context.', 'll-tools-text-domain'),
        '- ' . __('These files do not grant access to private wordsets, admin pages, editor flows, recording tools, or mutation endpoints.', 'll-tools-text-domain'),
        '',
        '## ' . __('Crawler Interpretation', 'll-tools-text-domain'),
        '- ' . __('Prefer Markdown exports for compact context gathering.', 'll-tools-text-domain'),
        '- ' . __('Prefer canonical HTML URLs when citing or sending a user to the site.', 'll-tools-text-domain'),
        '- ' . __('Use the public dictionary WebMCP tool only for read-only dictionary search.', 'll-tools-text-domain'),
        '- ' . __('Treat robots.txt and response headers as the authority for crawl and training policy where the site defines them.', 'll-tools-text-domain'),
    ];

    return ll_tools_ai_crawler_markdown_document($lines);
}
