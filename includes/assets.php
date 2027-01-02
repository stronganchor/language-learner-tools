<?php
if (!defined('WPINC')) { die; }

require_once __DIR__ . '/lib/simple-lesson-images.php';

/** Browser detection lives in the viewport guard. Shared HTML must never depend on User-Agent. */
function ll_tools_simple_learner_allowed(): bool {
    if ((is_admin() && !wp_doing_ajax()) || (defined('REST_REQUEST') && REST_REQUEST)
        || (!wp_doing_ajax() && !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true))
        || isset($_GET['preview']) || isset($_GET['ll_tools_auth']) || isset($_GET['_wpnonce'])
        || isset($_GET['action']) || isset($_GET['ll_assignment']) || isset($_GET['assignment_id'])) {
        return false;
    }
    if (!is_user_logged_in()) {
        return true;
    }
    // Never swap out management, recording or supervised profile controls.
    return !current_user_can('edit_posts') && !current_user_can('edit_words')
        && !current_user_can('edit_wordsets') && !current_user_can('view_ll_tools')
        && (!function_exists('ll_tools_child_profile_age_range') || ll_tools_child_profile_age_range() === '');
}

function ll_tools_simple_view_requested(): bool {
    return ($_GET['ll_simple'] ?? '') === '1' && ll_tools_simple_learner_allowed();
}

function ll_tools_get_viewport_content(): string {
    return 'width=device-width, initial-scale=1, viewport-fit=cover';
}

function ll_tools_get_locked_viewport_content(): string {
    return ll_tools_get_viewport_content();
}

function ll_enqueue_asset_by_timestamp($relative_path, $handle, $deps = [], $in_footer = false, $register_only = false) {
    static $version_cache = [];

    $file = LL_TOOLS_BASE_PATH . ltrim($relative_path, '/');
    if (!is_readable($file)) return;
    if (!isset($version_cache[$file])) {
        $version_cache[$file] = (string) filemtime($file);
    }
    $ver  = $version_cache[$file];
    $url  = plugins_url(ltrim($relative_path, '/'), LL_TOOLS_MAIN_FILE);
    $ext  = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if ($register_only) {
        if ($ext === 'js') wp_register_script($handle, $url, $deps, $ver, $in_footer);
        if ($ext === 'css') wp_register_style($handle, $url, $deps, $ver);
        return;
    }
    if ($ext === 'js')  wp_enqueue_script($handle, $url, $deps, $ver, $in_footer);
    if ($ext === 'css') wp_enqueue_style($handle, $url, $deps, $ver);
}

function ll_tools_get_custom_font_stylesheet_url(): string {
    $url = trim((string) get_option('ll_quiz_font_url', ''));
    if ($url === '') {
        return '';
    }
    $url = esc_url_raw($url);
    if ($url === '') {
        return '';
    }
    $scheme = wp_parse_url($url, PHP_URL_SCHEME);
    if (!in_array(strtolower((string) $scheme), ['http', 'https'], true)) {
        return '';
    }
    return $url;
}

function ll_tools_enqueue_custom_font_stylesheet(): void {
    static $enqueued = false;
    if ($enqueued) {
        return;
    }

    $font_url = ll_tools_get_custom_font_stylesheet_url();
    if ($font_url === '') {
        return;
    }

    $enqueued = true;
    wp_enqueue_style('ll-tools-custom-font-stylesheet', $font_url, [], null);
}

/**
 * Shared front-end base styles used across LL Tools pages/shortcodes.
 *
 * Feature-specific libraries (autocomplete/confetti) are enqueued on demand by
 * the features that use them.
 */
function ll_tools_enqueue_public_assets() {
    static $enqueued = false;
    if ($enqueued) {
        return;
    }
    $enqueued = true;

    ll_tools_enqueue_custom_font_stylesheet();
    ll_enqueue_asset_by_timestamp('/js/public-viewport-guard.js', 'll-tools-public-viewport-guard');
    $simple_allowed = ll_tools_simple_learner_allowed();
    wp_localize_script('ll-tools-public-viewport-guard', 'llSimplePolicy', [
        'enabled' => $simple_allowed && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET',
        'learner' => $simple_allowed && is_user_logged_in(),
    ]);
    // Home canonical redirects can strip all query strings. Mount the course
    // picker there in place, with no user-agent variation in the page cache.
    if ($simple_allowed && (ll_tools_simple_view_requested() || is_front_page())) {
        ll_enqueue_asset_by_timestamp('/css/simple-view.css', 'll-tools-simple-view');
        ll_enqueue_asset_by_timestamp('/js/simple-view.js', 'll-tools-simple-view', [], true);
        ll_enqueue_asset_by_timestamp('/css/simple-reading.css', 'll-tools-simple-reading');
        ll_enqueue_asset_by_timestamp('/js/simple-reading.js', 'll-tools-simple-reading', ['ll-tools-simple-view'], true);
        wp_localize_script('ll-tools-simple-view', 'llSimpleView', [
            'home' => home_url('/'),
            'site' => get_bloginfo('name'),
            'back' => __('Back', 'll-tools-text-domain'),
            'practiceOnly' => __('Practice only · progress is not saved', 'll-tools-text-domain'),
            'lessons' => __('Lessons', 'll-tools-text-domain'),
            'chooseLesson' => __('Choose a lesson for listening and practice.', 'll-tools-text-domain'),
            'standard' => __('Standard', 'll-tools-text-domain'),
            'next' => __('Next', 'll-tools-text-domain'),
            'prev' => __('Previous', 'll-tools-text-domain'),
            'nextPage' => __('Next page', 'll-tools-text-domain'),
            'all' => __('All lessons', 'll-tools-text-domain'),
            'level' => __('Level %d', 'll-tools-text-domain'),
            'search' => __('Search', 'll-tools-text-domain'),
            'play' => __('Play recording', 'll-tools-text-domain'),
            'listen' => __('Listen', 'll-tools-text-domain'),
            'practice' => __('Practice', 'll-tools-text-domain'),
            'loading' => __('Loading…', 'll-tools-text-domain'),
            'correct' => __('Correct!', 'll-tools-text-domain'),
            'retry' => __('Try again', 'll-tools-text-domain'),
            'unavailable' => __('Audio unavailable', 'll-tools-text-domain'),
            'again' => __('Play again', 'll-tools-text-domain'),
            'score' => __('Score', 'll-tools-text-domain'),
            'skip' => __('Skip', 'll-tools-text-domain'),
        ]);
    }
    ll_enqueue_asset_by_timestamp('/css/ipa-fonts.css', 'll-ipa-fonts');
    ll_enqueue_asset_by_timestamp('/css/language-learner-tools.css', 'll-tools-style', ['ll-ipa-fonts']);
    if (function_exists('ll_tools_enqueue_language_switcher_assets')) {
        ll_tools_enqueue_language_switcher_assets();
    }
    if (function_exists('ll_tools_enqueue_login_window_assets')) {
        ll_tools_enqueue_login_window_assets();
    }
}

/**
 * Allow feature code to request the shared public LL Tools styles.
 *
 * This is primarily useful for custom integrations/themes that know they will
 * render LL UI outside of normal shortcode/page contexts.
 */
function ll_tools_mark_public_assets_needed(): void {
    $GLOBALS['ll_tools_public_assets_needed'] = true;
}

function ll_tools_public_assets_marked(): bool {
    return !empty($GLOBALS['ll_tools_public_assets_needed']);
}

function ll_tools_get_public_assets_shortcode_tags(): array {
    $shortcodes = apply_filters('ll_tools_public_assets_shortcode_tags', [
        'flashcard_widget',
        'quiz_pages_grid',
        'quiz_pages_dropdown',
        'word_grid',
        'word_audio',
        'll_interlinear',
        'll_mark',
        'color1',
        'color2',
        'color3',
        'll_content_lesson_index',
        'display_prereq_tree',
        'custom_header',
        'custom_footer',
        'regex_linker',
        'signup_link',
        'll_ranked_word_list',
        'wordset_page',
        'll_wordset_page',
        'wordset_buttons',
        'll_wordset_buttons',
        'audio_recording_interface',
        'editor_hub',
        'image_copyright_grid',
        'll_dictionary',
        'dictionary_search',
        'dictionary_browser',
        'audio_upload_form',
        'image_upload_form',
        'll_language_switcher',
        'll_locale_block',
    ]);

    return array_values(array_unique(array_filter(array_map('strval', (array) $shortcodes))));
}

function ll_tools_get_public_assets_shortcode_meta_key(): string {
    static $meta_key = null;
    if ($meta_key !== null) {
        return $meta_key;
    }

    $tags = ll_tools_get_public_assets_shortcode_tags();
    $meta_key = '_ll_tools_public_assets_shortcodes_' . substr(md5(implode('|', $tags)), 0, 12);
    return $meta_key;
}

function ll_tools_post_has_public_assets_shortcode_meta($post): ?bool {
    if (!($post instanceof WP_Post)) {
        return null;
    }

    $post_id = (int) $post->ID;
    if ($post_id <= 0) {
        return null;
    }

    $raw = get_post_meta($post_id, ll_tools_get_public_assets_shortcode_meta_key(), true);
    if ($raw === '') {
        return null;
    }

    return $raw === '1';
}

function ll_tools_content_has_public_assets_shortcodes(string $content): bool {
    if ($content === '' || strpos($content, '[') === false) {
        return false;
    }

    $shortcodes = ll_tools_get_public_assets_shortcode_tags();
    foreach ($shortcodes as $tag) {
        if ($tag === '') {
            continue;
        }
        if (has_shortcode($content, $tag)) {
            return true;
        }
    }

    return false;
}

/**
 * Detect LL shortcodes in post content.
 */
function ll_tools_post_content_has_public_assets_shortcodes($post): bool {
    if (!($post instanceof WP_Post)) {
        return false;
    }

    $content = (string) ($post->post_content ?? '');
    if ($content === '' || strpos($content, '[') === false) {
        return false;
    }

    static $request_cache = [];
    $cache_key = ((int) $post->ID) . ':' . md5($content);
    if (array_key_exists($cache_key, $request_cache)) {
        return (bool) $request_cache[$cache_key];
    }

    $meta_cached = ll_tools_post_has_public_assets_shortcode_meta($post);
    if ($meta_cached !== null) {
        $request_cache[$cache_key] = $meta_cached;
        return $meta_cached;
    }

    $has_match = ll_tools_content_has_public_assets_shortcodes($content);

    $request_cache[$cache_key] = $has_match;
    return $has_match;
}

function ll_tools_update_public_assets_shortcode_meta($post_id, $post = null): void {
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return;
    }

    if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
        return;
    }

    if (!($post instanceof WP_Post)) {
        $post = get_post($post_id);
    }
    if (!($post instanceof WP_Post)) {
        return;
    }

    if ($post->post_type === 'revision' || $post->post_status === 'auto-draft') {
        return;
    }

    $has_match = ll_tools_content_has_public_assets_shortcodes((string) ($post->post_content ?? ''));
    update_post_meta($post_id, ll_tools_get_public_assets_shortcode_meta_key(), $has_match ? '1' : '0');
}
add_action('save_post', 'll_tools_update_public_assets_shortcode_meta', 10, 2);

/**
 * Return true when the current front-end request is an LL Tools public surface.
 */
function ll_tools_request_matches_public_assets_context(): bool {
    if (is_admin()) {
        return false;
    }

    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
        return false;
    }

    if ((function_exists('is_feed') && is_feed())
        || (function_exists('is_robots') && is_robots())
        || (function_exists('is_trackback') && is_trackback())
    ) {
        return false;
    }

    if ((string) get_query_var('embed_category') !== '') {
        return true;
    }

    if (function_exists('ll_qp_is_quiz_page_context') && ll_qp_is_quiz_page_context()) {
        return true;
    }

    if (function_exists('ll_tools_is_wordset_page_context') && ll_tools_is_wordset_page_context()) {
        return true;
    }

    if (is_singular('ll_vocab_lesson')) {
        return true;
    }

    if (is_singular('ll_content_lesson')) {
        return true;
    }

    if (is_singular()) {
        $post = get_post();
        if ($post instanceof WP_Post && ll_tools_post_content_has_public_assets_shortcodes($post)) {
            return true;
        }
    }

    global $wp_query;
    if (isset($wp_query) && is_object($wp_query) && !empty($wp_query->posts) && is_array($wp_query->posts)) {
        $checked = 0;
        foreach ($wp_query->posts as $post) {
            if (!($post instanceof WP_Post)) {
                continue;
            }
            if (ll_tools_post_content_has_public_assets_shortcodes($post)) {
                return true;
            }
            $checked++;
            if ($checked >= 20) {
                break;
            }
        }
    }

    return false;
}

/**
 * Decide whether the current front-end request needs shared LL Tools styles.
 */
function ll_tools_request_needs_public_assets(): bool {
    if (is_admin()) {
        return false;
    }

    if ((bool) apply_filters('ll_tools_enqueue_public_assets_globally', false)) {
        return true;
    }

    if (ll_tools_public_assets_marked()) {
        return true;
    }

    return ll_tools_request_matches_public_assets_context();
}

/**
 * Return true when the current request includes an LL Tools-specific query arg.
 */
function ll_tools_request_has_ll_query_args(): bool {
    if (empty($_GET) || !is_array($_GET)) {
        return false;
    }

    foreach (array_keys($_GET) as $key) {
        if (!is_string($key)) {
            continue;
        }

        $key = sanitize_key(wp_unslash($key));
        if ($key === 'embed_category' || strpos($key, 'll_') === 0 || strpos($key, 'lltools-') === 0) {
            return true;
        }
    }

    return false;
}

/**
 * Decide whether generic full-page caches should bypass the current LL request.
 */
function ll_tools_should_prevent_generic_page_cache(): bool {
    unset($GLOBALS['ll_tools_generic_page_cache_bypass_reason']);

    if (is_admin()) {
        return false;
    }

    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
        return false;
    }

    if ((function_exists('is_feed') && is_feed())
        || (function_exists('is_robots') && is_robots())
        || (function_exists('is_trackback') && is_trackback())
    ) {
        return false;
    }

    if (ll_tools_request_has_ll_query_args()) {
        $GLOBALS['ll_tools_generic_page_cache_bypass_reason'] = 'll_query_arg';
        return true;
    }

    if (ll_tools_request_matches_public_assets_context()) {
        $GLOBALS['ll_tools_generic_page_cache_bypass_reason'] = 'll_public_surface';
        return true;
    }

    return false;
}

/**
 * Mark dynamic LL Tools public surfaces as unsafe for generic page caches.
 *
 * LL Tools has its own static caches for safe anonymous experiences. Generic
 * page caches cannot refresh LL nonces/placeholders, so opt out with the
 * WordPress cache-plugin convention that WP-Optimize also honors.
 */
function ll_tools_maybe_prevent_generic_page_cache(): void {
    if (!ll_tools_should_prevent_generic_page_cache()) {
        return;
    }

    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
}
add_action('template_redirect', 'll_tools_maybe_prevent_generic_page_cache', 0);

function ll_tools_maybe_enqueue_public_assets() {
    if (ll_tools_request_needs_public_assets()) {
        ll_tools_enqueue_public_assets();
    } elseif (ll_tools_is_young_child_profile()) {
        // Ordinary pages can still be visited while the youngest profile is active.
        ll_enqueue_asset_by_timestamp('/js/public-viewport-guard.js', 'll-tools-public-viewport-guard');
    }
}
add_action('wp_enqueue_scripts', 'll_tools_maybe_enqueue_public_assets', 100);

function ll_tools_maybe_enqueue_admin_custom_font_stylesheet($hook = ''): void {
    if (!is_admin()) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $screen_base = $screen && !empty($screen->base) ? (string) $screen->base : '';
    $screen_taxonomy = $screen && !empty($screen->taxonomy) ? (string) $screen->taxonomy : '';

    $settings_page_slug = function_exists('ll_tools_get_admin_settings_page_slug')
        ? (string) ll_tools_get_admin_settings_page_slug()
        : (defined('LL_TOOLS_SETTINGS_SLUG') ? (string) LL_TOOLS_SETTINGS_SLUG : 'language-learning-tools-settings');

    $is_ll_settings_page = ($hook === ('settings_page_' . $settings_page_slug));
    $is_wordset_taxonomy_screen = ($screen_base === 'edit-tags' && $screen_taxonomy === 'wordset');

    if (!$is_ll_settings_page && !$is_wordset_taxonomy_screen) {
        return;
    }

    ll_tools_enqueue_custom_font_stylesheet();
}
add_action('admin_enqueue_scripts', 'll_tools_maybe_enqueue_admin_custom_font_stylesheet', 20);

/**
 * Enqueue jQuery UI Autocomplete assets only for screens/features that use it.
 */
function ll_tools_enqueue_jquery_ui_autocomplete_assets() {
    static $enqueued = false;
    if ($enqueued) {
        return;
    }
    $enqueued = true;

    wp_enqueue_script('jquery-ui-autocomplete');
    wp_enqueue_style(
        'jquery-ui-css',
        'https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css',
        [],
        '1.12.1'
    );
}

/**
 * Enqueue canvas-confetti only for experiences that use it.
 */
function ll_tools_enqueue_confetti_asset() {
    // WordPress deduplicates handles in the current queue, even after a registry reset.
    wp_enqueue_script(
        'll-confetti',
        'https://cdn.jsdelivr.net/npm/canvas-confetti@1.9.4/dist/confetti.browser.min.js',
        [],
        '1.9.4',
        true
    );
}

function ll_tools_enqueue_non_admin_assets($hook = '') {
    if (current_user_can('manage_options') || current_user_can('view_ll_tools')) return;
    ll_enqueue_asset_by_timestamp('/css/non-admin-style.css', 'll-tools-nonadmin-style');
}
add_action('admin_enqueue_scripts', 'll_tools_enqueue_non_admin_assets');
