<?php
// File: includes/shortcodes/language-switcher-shortcode.php

if (!defined('ABSPATH')) exit;

define('LL_TOOLS_I18N_COOKIE', 'll_locale');
define('LL_TOOLS_TEXTDOMAIN', 'll-tools-text-domain');
define('LL_TOOLS_PUBLIC_LOCALE_META', 'll_tools_public_locale');
define('LL_TOOLS_LANGUAGE_SWITCHER_PRIMARY_COUNT_OPTION', 'll_language_switcher_primary_count');
define('LL_TOOLS_LANGUAGE_SWITCHER_LOCALE_ORDER_OPTION', 'll_language_switcher_locale_order');
define('LL_TOOLS_LANGUAGE_SWITCHER_DEFAULT_PRIMARY_COUNT', 3);
define('LL_TOOLS_LANGUAGE_SWITCHER_MAX_PRIMARY_COUNT', 20);

/**
 * Return locale tier configuration for the public UI translation system.
 */
function ll_tools_get_public_i18n_locale_config(): array {
    static $config = null;
    if (is_array($config)) {
        return $config;
    }

    $path = trailingslashit(LL_TOOLS_BASE_PATH) . 'languages/tier2-public-ui-sources.php';
    $loaded = is_file($path) ? require $path : [];
    $config = is_array($loaded) ? $loaded : [];

    return $config;
}

function ll_tools_get_locale_display_meta($locale): array {
    $normalized = ll_tools_normalize_switcher_locale_code($locale);
    $default = [
        'native' => $normalized !== '' ? $normalized : (string) $locale,
        'english' => $normalized !== '' ? $normalized : (string) $locale,
        'flag' => '',
        'dir' => 'auto',
    ];
    if ($normalized === '') {
        return $default;
    }

    $config = ll_tools_get_public_i18n_locale_config();
    $display_config = is_array($config['locale_display'] ?? null) ? $config['locale_display'] : [];
    $meta = is_array($display_config[$normalized] ?? null) ? $display_config[$normalized] : [];

    if (empty($meta['english']) && isset($config['core_full_locales'][$normalized])) {
        $meta['english'] = (string) $config['core_full_locales'][$normalized];
    }
    if (empty($meta['english']) && isset($config['tier2_locales'][$normalized]['label'])) {
        $meta['english'] = (string) $config['tier2_locales'][$normalized]['label'];
    }
    if (empty($meta['native']) && !empty($meta['english'])) {
        $meta['native'] = (string) $meta['english'];
    }

    $meta = array_merge($default, array_intersect_key($meta, $default));
    $meta['native'] = (string) $meta['native'];
    $meta['english'] = (string) $meta['english'];
    $meta['flag'] = (string) $meta['flag'];
    $meta['dir'] = in_array((string) $meta['dir'], ['ltr', 'rtl', 'auto'], true) ? (string) $meta['dir'] : 'auto';

    return (array) apply_filters('ll_tools_locale_display_meta', $meta, $normalized);
}

function ll_tools_enqueue_language_switcher_assets(): void {
    if (!function_exists('ll_enqueue_asset_by_timestamp')) {
        return;
    }

    ll_enqueue_asset_by_timestamp('/css/language-switcher.css', 'll-tools-language-switcher');
    ll_enqueue_asset_by_timestamp('/js/language-switcher.js', 'll-tools-language-switcher-js', [], true);
}

/**
 * Locales with full plugin coverage, suitable for staff/admin UI.
 *
 * @return string[]
 */
function ll_tools_get_core_full_locales(): array {
    $config = ll_tools_get_public_i18n_locale_config();
    $locales = ['en_US'];

    foreach (array_keys((array) ($config['core_full_locales'] ?? [])) as $locale) {
        if (ll_tools_is_valid_switcher_locale($locale)) {
            $locales[] = (string) $locale;
        }
    }

    return array_values(array_unique($locales));
}

/**
 * Tier-2 locales configured for public UI translation.
 *
 * @return string[]
 */
function ll_tools_get_tier2_public_locales(bool $active_only = false): array {
    $config = ll_tools_get_public_i18n_locale_config();
    $locales = [];

    foreach ((array) ($config['tier2_locales'] ?? []) as $locale => $locale_config) {
        if (!ll_tools_is_valid_switcher_locale($locale)) {
            continue;
        }

        $status = is_array($locale_config) ? (string) ($locale_config['status'] ?? '') : '';
        if ($active_only && !in_array($status, ['active', 'complete'], true)) {
            continue;
        }
        $locales[] = (string) $locale;
    }

    $locales = array_values(array_unique($locales));

    return (array) apply_filters('ll_tools_tier2_public_locales', $locales, $active_only);
}

/**
 * Public-only tier-2 locales configured as ready for the language switcher.
 *
 * @return string[]
 */
function ll_tools_get_active_tier2_public_locales(): array {
    return ll_tools_get_tier2_public_locales(true);
}

function ll_tools_locale_has_full_translation($locale): bool {
    $normalized = ll_tools_normalize_switcher_locale_code($locale);
    if ($normalized === '') {
        return false;
    }

    return in_array($normalized, ll_tools_get_core_full_locales(), true);
}

function ll_tools_is_public_only_locale($locale): bool {
    $normalized = ll_tools_normalize_switcher_locale_code($locale);
    if ($normalized === '') {
        return false;
    }

    return in_array($normalized, ll_tools_get_tier2_public_locales(false), true)
        && !ll_tools_locale_has_full_translation($normalized);
}

function ll_tools_is_available_public_locale($locale): bool {
    $normalized = ll_tools_normalize_switcher_locale_code($locale);
    if ($normalized === '') {
        return false;
    }

    return ll_tools_locale_has_full_translation($normalized)
        || in_array($normalized, ll_tools_get_active_tier2_public_locales(), true);
}

function ll_tools_get_staff_locale_fallback(): string {
    $site_default = ll_tools_get_site_default_locale_preference();
    if (ll_tools_locale_has_full_translation($site_default)) {
        return $site_default;
    }

    return 'en_US';
}

function ll_tools_get_staff_locale_preference($user_id = 0): string {
    $user_id = (int) $user_id;
    if ($user_id <= 0 && function_exists('get_current_user_id')) {
        $user_id = (int) get_current_user_id();
    }

    if ($user_id > 0 && function_exists('get_user_meta')) {
        $wp_locale = (string) get_user_meta($user_id, 'locale', true);
        if (ll_tools_locale_has_full_translation($wp_locale)) {
            return $wp_locale;
        }
    }

    return ll_tools_get_staff_locale_fallback();
}

function ll_tools_user_has_elevated_locale_context($user_id = 0): bool {
    $user_id = (int) $user_id;
    if ($user_id <= 0 && function_exists('get_current_user_id')) {
        $user_id = (int) get_current_user_id();
    }
    if ($user_id <= 0) {
        return false;
    }

    return user_can($user_id, 'view_ll_tools') || user_can($user_id, 'manage_options');
}

function ll_tools_repair_elevated_public_only_wp_locale($user_id = 0): void {
    $user_id = (int) $user_id;
    if ($user_id <= 0 && function_exists('get_current_user_id')) {
        $user_id = (int) get_current_user_id();
    }
    if ($user_id <= 0 || !ll_tools_user_has_elevated_locale_context($user_id) || !function_exists('get_user_meta')) {
        return;
    }

    $wp_locale = (string) get_user_meta($user_id, 'locale', true);
    if (!ll_tools_is_public_only_locale($wp_locale)) {
        return;
    }

    $public_locale = (string) get_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, true);
    if (!ll_tools_is_valid_switcher_locale($public_locale)) {
        update_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, $wp_locale);
    }
    update_user_meta($user_id, 'locale', ll_tools_get_staff_locale_fallback());
}

/**
 * Build the locale list for the language switcher.
 *
 * Sources:
 * - LL Tools plugin translation files (.mo/.json)
 * - WordPress installed locales (core language packs)
 * - Site default locale
 * - en_US (built into WordPress and often not present as a language pack)
 */
function ll_tools_get_plugin_locales($force_refresh = false) {
    static $cache = null;
    if ($force_refresh) {
        $cache = null;
    }
    if ($cache !== null) return $cache;

    $locales = [];
    $dirs = [
        trailingslashit(WP_LANG_DIR) . 'plugins/',          // wp-content/languages/plugins/
        trailingslashit(LL_TOOLS_BASE_PATH) . 'languages/', // plugin/languages/
    ];
    // Support hyphen/underscore + optional hash + .mo/.json
    $patterns = [
        LL_TOOLS_TEXTDOMAIN . '-*.mo',
        LL_TOOLS_TEXTDOMAIN . '_*.mo',
        LL_TOOLS_TEXTDOMAIN . '-*.json',
        LL_TOOLS_TEXTDOMAIN . '_*.json',
    ];
    $re = '#^' . preg_quote(LL_TOOLS_TEXTDOMAIN, '#') .
          '[-_]([a-z]{2,3}(?:_[A-Z]{2})?)(?:-[A-Za-z0-9_.-]+)?\.(?:mo|json)$#';

    foreach ($dirs as $dir) {
        if (!is_dir($dir)) continue;
        foreach ($patterns as $pat) {
            foreach (glob($dir . $pat) ?: [] as $path) {
                $base = basename($path);
                if (preg_match($re, $base, $m)) {
                    $locales[] = $m[1];
                }
            }
        }
    }

    // Include WordPress-installed locales. Core English (en_US) is built-in and
    // is usually not returned here, so we add it explicitly below.
    if (function_exists('get_available_languages')) {
        foreach (get_available_languages() as $wp_locale) {
            if (is_string($wp_locale) && preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $wp_locale)) {
                $locales[] = $wp_locale;
            }
        }
    }

    // Add a non-filtering default without invoking locale hooks:
    // get_option('WPLANG') returns site setting or '' (use en_US as WP default).
    $site_default = get_option('WPLANG');
    $locales[] = $site_default ? $site_default : 'en_US';
    $locales[] = 'en_US';
    $locales = array_merge($locales, ll_tools_get_core_full_locales(), ll_tools_get_active_tier2_public_locales());

    $cache = array_values(array_filter(
        array_unique($locales),
        static fn (string $locale): bool => ll_tools_is_available_public_locale($locale)
    ));
    $preferred_order = ['tr_TR' => 0, 'en_US' => 1, 'de_DE' => 2];
    usort($cache, static function (string $left, string $right) use ($preferred_order): int {
        return (($preferred_order[$left] ?? 50) <=> ($preferred_order[$right] ?? 50)) ?: strcmp($left, $right);
    });

    return $cache;
}

/**
 * Resolve a shortcode locale token such as "tr" or "tr_TR" to an available locale.
 */
function ll_tools_resolve_switcher_locale_token($token, array $available_locales): string {
    $normalized_token = ll_tools_normalize_switcher_locale_code($token);
    if ($normalized_token === '') {
        return '';
    }

    $normalized_available = [];
    foreach ($available_locales as $available_locale) {
        $normalized = ll_tools_normalize_switcher_locale_code($available_locale);
        if ($normalized === '') {
            continue;
        }
        $normalized_available[$normalized] = (string) $available_locale;
    }

    if (isset($normalized_available[$normalized_token])) {
        return $normalized_available[$normalized_token];
    }

    $language = strtok($normalized_token, '_');
    if (!is_string($language) || $language === '') {
        return '';
    }

    if (isset($normalized_available[$language])) {
        return $normalized_available[$language];
    }

    foreach ($normalized_available as $normalized_locale => $available_locale) {
        if (strpos($normalized_locale, $language . '_') === 0) {
            return $available_locale;
        }
    }

    return '';
}

/**
 * Parse a comma/space/pipe-separated list of primary locale tokens.
 *
 * @return string[]
 */
function ll_tools_parse_switcher_primary_locale_list($raw_locales, array $available_locales): array {
    $raw_locales = trim((string) $raw_locales);
    if ($raw_locales === '') {
        return [];
    }

    $primary_locales = [];
    foreach (preg_split('/[\s,|]+/', $raw_locales) ?: [] as $token) {
        $locale = ll_tools_resolve_switcher_locale_token($token, $available_locales);
        if ($locale !== '' && !in_array($locale, $primary_locales, true)) {
            $primary_locales[] = $locale;
        }
    }

    return $primary_locales;
}

function ll_tools_normalize_language_switcher_primary_count($value): int {
    return min(LL_TOOLS_LANGUAGE_SWITCHER_MAX_PRIMARY_COUNT, absint($value));
}

function ll_tools_sanitize_language_switcher_primary_count($value): int {
    return ll_tools_normalize_language_switcher_primary_count($value);
}

function ll_tools_get_language_switcher_primary_count_setting(): int {
    return ll_tools_normalize_language_switcher_primary_count(
        get_option(LL_TOOLS_LANGUAGE_SWITCHER_PRIMARY_COUNT_OPTION, LL_TOOLS_LANGUAGE_SWITCHER_DEFAULT_PRIMARY_COUNT)
    );
}

function ll_tools_sanitize_language_switcher_locale_order($value): string {
    if (is_array($value)) {
        $value = implode(',', array_map('strval', $value));
    }

    $raw_locales = trim((string) wp_unslash((string) $value));
    if ($raw_locales === '') {
        return '';
    }

    $available_locales = function_exists('ll_tools_get_plugin_locales') ? ll_tools_get_plugin_locales() : [];
    $resolved = [];

    foreach (preg_split('/[\s,|]+/', $raw_locales) ?: [] as $token) {
        $locale = '';
        if (!empty($available_locales)) {
            $locale = ll_tools_resolve_switcher_locale_token($token, $available_locales);
        }
        if ($locale === '') {
            $locale = function_exists('ll_tools_normalize_switcher_locale_code')
                ? ll_tools_normalize_switcher_locale_code($token)
                : trim(str_replace('-', '_', (string) $token));
        }
        if (ll_tools_is_valid_switcher_locale($locale) && !in_array($locale, $resolved, true)) {
            $resolved[] = $locale;
        }
    }

    return implode(',', $resolved);
}

/**
 * Apply the sitewide locale ordering preference to switcher display choices.
 *
 * @return string[]
 */
function ll_tools_get_language_switcher_ordered_available_locales(array $available_locales): array {
    $available_locales = array_values(array_filter(array_map('strval', $available_locales), 'strlen'));
    if (empty($available_locales)) {
        return [];
    }

    $configured_order = ll_tools_parse_switcher_primary_locale_list(
        get_option(LL_TOOLS_LANGUAGE_SWITCHER_LOCALE_ORDER_OPTION, ''),
        $available_locales
    );
    if (empty($configured_order)) {
        return $available_locales;
    }

    $ordered = $configured_order;
    foreach ($available_locales as $locale) {
        if (!in_array($locale, $ordered, true)) {
            $ordered[] = $locale;
        }
    }

    return (array) apply_filters('ll_tools_language_switcher_ordered_available_locales', $ordered, $available_locales, $configured_order);
}

function ll_tools_resolve_language_switcher_primary_count(array $atts): int {
    $raw_count = $atts['primary_count'] ?? '';
    if (is_string($raw_count) && trim($raw_count) === '') {
        return ll_tools_get_language_switcher_primary_count_setting();
    }

    return ll_tools_normalize_language_switcher_primary_count($raw_count);
}

/**
 * Return the primary language bucket for a switcher instance.
 *
 * @return string[]
 */
function ll_tools_get_language_switcher_primary_locales(array $available_locales, array $atts): array {
    $primary_locales = ll_tools_parse_switcher_primary_locale_list($atts['primary_locales'] ?? '', $available_locales);

    if (empty($primary_locales)) {
        $primary_count = ll_tools_resolve_language_switcher_primary_count($atts);
        if ($primary_count > 0) {
            $primary_locales = array_slice($available_locales, 0, $primary_count);
        }
    }

    $primary_locales = (array) apply_filters('ll_tools_language_switcher_primary_locales', $primary_locales, $available_locales, $atts);
    $resolved = [];
    foreach ($primary_locales as $locale) {
        $resolved_locale = ll_tools_resolve_switcher_locale_token($locale, $available_locales);
        if ($resolved_locale !== '' && !in_array($resolved_locale, $resolved, true)) {
            $resolved[] = $resolved_locale;
        }
    }

    return $resolved;
}

/**
 * Split switcher locales into visible primary choices and the secondary bucket.
 */
function ll_tools_partition_language_switcher_locales(array $available_locales, array $primary_locales): array {
    if (empty($primary_locales)) {
        return [
            'primary' => $available_locales,
            'secondary' => [],
        ];
    }

    $primary = array_values(array_filter(
        $primary_locales,
        static fn (string $locale): bool => in_array($locale, $available_locales, true)
    ));
    $secondary = array_values(array_filter(
        $available_locales,
        static fn (string $locale): bool => !in_array($locale, $primary, true)
    ));

    if (empty($secondary)) {
        return [
            'primary' => $available_locales,
            'secondary' => [],
        ];
    }

    return [
        'primary' => $primary,
        'secondary' => $secondary,
    ];
}

/**
 * Validate locale strings accepted by the switcher cookie.
 */
function ll_tools_is_valid_switcher_locale($locale) {
    return is_string($locale) && preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $locale);
}

/**
 * Persist the front-end locale cookie (best effort).
 */
function ll_tools_set_locale_cookie($locale) {
    if (!ll_tools_is_valid_switcher_locale($locale)) {
        return false;
    }

    if (headers_sent()) {
        return false;
    }

    $expire = time() + YEAR_IN_SECONDS;
    $cookie_path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';

    return setcookie(LL_TOOLS_I18N_COOKIE, $locale, $expire, $cookie_path, COOKIE_DOMAIN, is_ssl(), true);
}

/**
 * Return the current front-end locale cookie value when it is valid.
 */
function ll_tools_get_locale_cookie_preference() {
    if (empty($_COOKIE[LL_TOOLS_I18N_COOKIE])) {
        return '';
    }

    $chosen = sanitize_text_field(wp_unslash((string) $_COOKIE[LL_TOOLS_I18N_COOKIE]));
    return ll_tools_is_available_public_locale($chosen) ? $chosen : '';
}

/**
 * Return the site default locale used when the user has not set a preference.
 */
function ll_tools_get_site_default_locale_preference() {
    $site_default = trim((string) get_option('WPLANG'));
    if ($site_default === '') {
        $site_default = 'en_US';
    }

    return ll_tools_is_valid_switcher_locale($site_default) ? $site_default : 'en_US';
}

/**
 * Read a stored user locale preference without invoking get_locale() recursion.
 */
function ll_tools_get_user_locale_preference($user_id = 0, $fallback_to_site_default = false) {
    $user_id = (int) $user_id;
    if ($user_id <= 0 && function_exists('get_current_user_id')) {
        $user_id = (int) get_current_user_id();
    }
    if ($user_id <= 0) {
        return $fallback_to_site_default ? ll_tools_get_site_default_locale_preference() : '';
    }

    $user_locale = '';
    if (function_exists('get_user_meta')) {
        $public_locale = (string) get_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, true);
        if (ll_tools_is_available_public_locale($public_locale)) {
            return $public_locale;
        }

        $user_locale = (string) get_user_meta($user_id, 'locale', true);
    } else {
        $user = get_userdata($user_id);
        if ($user instanceof WP_User && isset($user->locale)) {
            $user_locale = (string) $user->locale;
        }
    }

    if (ll_tools_is_available_public_locale($user_locale)) {
        return $user_locale;
    }

    return $fallback_to_site_default ? ll_tools_get_site_default_locale_preference() : '';
}

/**
 * Persist a locale preference to the cookie and, for logged-in users, their account.
 */
function ll_tools_persist_locale_preference($locale, $user_id = 0) {
    if (!ll_tools_is_available_public_locale($locale)) {
        return false;
    }

    $updated = false;
    if (ll_tools_set_locale_cookie($locale)) {
        $updated = true;
    }
    $_COOKIE[LL_TOOLS_I18N_COOKIE] = $locale;

    $user_id = (int) $user_id;
    if ($user_id <= 0 && function_exists('get_current_user_id')) {
        $user_id = (int) get_current_user_id();
    }
    if ($user_id > 0 && function_exists('update_user_meta')) {
        update_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, $locale);
        if (ll_tools_locale_has_full_translation($locale)) {
            update_user_meta($user_id, 'locale', $locale);
        }
        $updated = true;
    }

    return $updated;
}

/**
 * Read a paired locale-switch action from POST first, then GET.
 *
 * @return array{has_locale:bool,source:string,locale:mixed,nonce:mixed}
 */
function ll_tools_get_locale_switch_request_data(): array {
    if (isset($_POST['ll_locale'])) {
        return [
            'has_locale' => true,
            'source' => 'post',
            'locale' => $_POST['ll_locale'],
            'nonce' => $_POST['ll_locale_nonce'] ?? '',
        ];
    }

    if (isset($_GET['ll_locale'])) {
        return [
            'has_locale' => true,
            'source' => 'get',
            'locale' => $_GET['ll_locale'],
            'nonce' => $_GET['ll_locale_nonce'] ?? '',
        ];
    }

    return [
        'has_locale' => false,
        'source' => '',
        'locale' => '',
        'nonce' => '',
    ];
}

/**
 * Return a requested locale from the current request when it is valid.
 */
function ll_tools_get_requested_switcher_locale($require_available = false) {
    $request = ll_tools_get_locale_switch_request_data();
    if (!$request['has_locale'] || !is_scalar($request['locale'])) {
        return '';
    }

    $requested = sanitize_text_field(wp_unslash((string) $request['locale']));
    if (!ll_tools_is_valid_switcher_locale($requested)) {
        return '';
    }

    if ($require_available) {
        $available = ll_tools_get_plugin_locales();
        if (!in_array($requested, $available, true)) {
            return '';
        }
    }

    return $requested;
}

/**
 * Build the nonce action used by locale-switch forms and legacy links.
 */
function ll_tools_get_locale_switch_nonce_action(): string {
    return 'll_tools_switch_locale';
}

/**
 * Verify the current locale-switch request nonce.
 */
function ll_tools_verify_locale_switch_request_nonce(): bool {
    $request = ll_tools_get_locale_switch_request_data();
    if (!$request['has_locale'] || !is_scalar($request['nonce'])) {
        return false;
    }

    $nonce = sanitize_text_field(wp_unslash((string) $request['nonce']));
    if ($nonce === '') {
        return false;
    }

    return (bool) wp_verify_nonce($nonce, ll_tools_get_locale_switch_nonce_action());
}

function ll_tools_has_locale_switch_request(): bool {
    return ll_tools_get_locale_switch_request_data()['has_locale'];
}

function ll_tools_locale_switch_request_allows_clean_redirect(): bool {
    $request = ll_tools_get_locale_switch_request_data();
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';

    if ($request['source'] === 'post') {
        return $method === 'POST';
    }

    return $request['source'] === 'get' && in_array($method, ['GET', 'HEAD'], true);
}

function ll_tools_get_clean_locale_switch_redirect_url(): string {
    $target = remove_query_arg(['ll_locale', 'll_locale_nonce']);
    if ($target) {
        return (string) $target;
    }

    $path = isset($_SERVER['REQUEST_URI']) ? (string) wp_parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) : '/';
    if ($path === '') {
        $path = '/';
    }

    return home_url($path);
}

function ll_tools_send_locale_switch_noindex_header(): void {
    if (!headers_sent()) {
        header('X-Robots-Tag: noindex, nofollow', false);
    }
}

function ll_tools_redirect_clean_locale_switch_request(): void {
    ll_tools_send_locale_switch_noindex_header();
    nocache_headers();
    wp_safe_redirect(ll_tools_get_clean_locale_switch_redirect_url(), 302);
    exit;
}

/**
 * Add the preferred locale to an internal URL so redirects land in the right UI language.
 */
function ll_tools_append_preferred_locale_to_url($url, $user_id = 0) {
    $url = is_string($url) ? trim($url) : '';
    if ($url === '') {
        return '';
    }

    $validated = (string) wp_validate_redirect($url, '');
    if ($validated === '') {
        return $url;
    }

    $preferred = ll_tools_get_user_locale_preference($user_id, false);
    if ($preferred === '') {
        $preferred = ll_tools_get_locale_cookie_preference();
    }
    if ($preferred === '') {
        return $url;
    }

    return (string) add_query_arg([
        'll_locale' => $preferred,
        'll_locale_nonce' => wp_create_nonce(ll_tools_get_locale_switch_nonce_action()),
    ], $validated);
}

/**
 * Sync the front-end locale cookie to the user's profile locale on login.
 */
function ll_tools_sync_locale_cookie_on_login($user_login, $user) {
    if (!($user instanceof WP_User)) {
        return;
    }

    $user_locale = ll_tools_get_user_locale_preference((int) $user->ID, false);
    if ($user_locale !== '') {
        ll_tools_persist_locale_preference($user_locale, (int) $user->ID);
        return;
    }

    ll_tools_persist_locale_preference(ll_tools_get_site_default_locale_preference(), 0);
}
add_action('wp_login', 'll_tools_sync_locale_cookie_on_login', 10, 2);

/**
 * Front-end locale for a logged-in user's account preference.
 */
function ll_tools_get_logged_in_user_locale_preference() {
    if (!function_exists('is_user_logged_in') || !is_user_logged_in()) {
        return '';
    }

    return ll_tools_get_user_locale_preference(0, false);
}

/**
 * Get a nice display label for a locale
 * $style: 'native' (Türkçe), 'english' (Turkish), or 'code' (tr_TR)
 */
function ll_tools_locale_label($locale, $style = 'native') {
    if ($style === 'code') {
        return (string) $locale;
    }

    $meta = ll_tools_get_locale_display_meta($locale);
    return $style === 'english' ? (string) $meta['english'] : (string) $meta['native'];
}

/**
 * Emoji flag for a locale (best-effort). If unknown, returns ''.
 */
function ll_tools_locale_flag($locale) {
    $meta = ll_tools_get_locale_display_meta($locale);
    if (!empty($meta['flag'])) {
        return (string) $meta['flag'];
    }

    // Map by region subtag
    $region = '';
    if (strpos($locale, '_') !== false) {
        $region = substr(strrchr($locale, '_'), 1);
    }
    $region_map = [
        'US' => '🇺🇸',
        'GB' => '🇬🇧',
        'TR' => '🇹🇷',
        'DE' => '🇩🇪',
        'FR' => '🇫🇷',
        'ES' => '🇪🇸',
        'RU' => '🇷🇺',
        'IT' => '🇮🇹',
        'NL' => '🇳🇱',
        'PT' => '🇵🇹',
        'BR' => '🇧🇷',
        'AR' => '🇦🇷',
        'MX' => '🇲🇽',
        'SA' => '🇸🇦',
        'EG' => '🇪🇬',
    ];
    return $region && isset($region_map[$region]) ? $region_map[$region] : '';
}

/**
 * Handle ?ll_locale=xx_XX switches and persist to a cookie, then redirect.
 */
function ll_tools_handle_locale_switch() {
    if (is_admin() || (defined('DOING_AJAX') && DOING_AJAX) || (defined('REST_REQUEST') && REST_REQUEST)) {
        return; // front-end only
    }
    $has_locale_switch_request = ll_tools_has_locale_switch_request();
    $request_allows_clean_redirect = ll_tools_locale_switch_request_allows_clean_redirect();
    if (!$has_locale_switch_request || !$request_allows_clean_redirect) {
        return;
    }
    $requested = ll_tools_get_requested_switcher_locale(true);
    if ($requested === '') {
        ll_tools_redirect_clean_locale_switch_request();
        return;
    }
    if (!ll_tools_verify_locale_switch_request_nonce()) {
        ll_tools_redirect_clean_locale_switch_request();
        return;
    }

    ll_tools_persist_locale_preference($requested);

    // Prevent any output + send no-cache headers before redirect
    ll_tools_redirect_clean_locale_switch_request();
}
add_action('template_redirect', 'll_tools_handle_locale_switch');

/**
 * Keep the locale cookie aligned with the logged-in user's saved preference.
 */
function ll_tools_sync_frontend_locale_cookie_from_user_preference() {
    if (is_admin() || (defined('DOING_AJAX') && DOING_AJAX) || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    $user_locale = ll_tools_get_logged_in_user_locale_preference();
    if ($user_locale === '') {
        return;
    }

    if (ll_tools_get_locale_cookie_preference() === $user_locale) {
        return;
    }

    ll_tools_persist_locale_preference($user_locale);
}
add_action('init', 'll_tools_sync_frontend_locale_cookie_from_user_preference', 20);

/**
 * Apply the chosen locale to all requests, if it's allowed.
 */
function ll_tools_filter_locale($locale) {
    // Only front-end overrides; never run in admin/AJAX/REST.
    if (is_admin() || (defined('DOING_AJAX') && DOING_AJAX) || (defined('REST_REQUEST') && REST_REQUEST)) {
        return $locale;
    }

    $requested = ll_tools_get_requested_switcher_locale(true);
    if ($requested !== '' && !ll_tools_verify_locale_switch_request_nonce()) {
        $requested = '';
    }
    if ($requested !== '') {
        return $requested;
    }

    $user_locale = ll_tools_get_logged_in_user_locale_preference();
    if ($user_locale !== '') {
        return $user_locale;
    }

    $cookie_locale = ll_tools_get_locale_cookie_preference();
    if ($cookie_locale !== '') {
        return $cookie_locale;
    }

    if (function_exists('ll_tools_get_browser_locale_preference')) {
        $browser_locale = ll_tools_get_browser_locale_preference();
        if ($browser_locale !== '') {
            return $browser_locale;
        }
    }

    return $locale;
}
add_filter('locale', 'll_tools_filter_locale');

function ll_tools_language_switcher_current_summary_markup($locale, string $style, bool $show_flags, bool $compact_header = false): string {
    $label = ll_tools_locale_label($locale, $style);
    $flag = $show_flags ? ll_tools_locale_flag($locale) : '';
    $meta = ll_tools_get_locale_display_meta($locale);
    $dir = (string) ($meta['dir'] ?? 'auto');

    $markup = '<span class="ll-lang-switcher__summary-current">';
    if ($flag !== '') {
        $flag_markup = esc_html($flag);
        if ($compact_header) {
            // Bundled images preserve the configured flag on systems without flag emoji.
            $country = [
                '🇦🇷' => 'ar', '🇧🇩' => 'bd', '🇧🇷' => 'br', '🇨🇳' => 'cn', '🇩🇪' => 'de',
                '🇪🇬' => 'eg', '🇪🇸' => 'es', '🇫🇷' => 'fr', '🇬🇧' => 'gb', '🇮🇩' => 'id',
                '🇮🇳' => 'in', '🇮🇹' => 'it', '🇰🇷' => 'kr', '🇲🇽' => 'mx', '🇳🇱' => 'nl',
                '🇵🇹' => 'pt', '🇷🇺' => 'ru', '🇸🇦' => 'sa', '🇹🇷' => 'tr', '🇺🇸' => 'us',
            ][$flag] ?? '';
            if ($country !== '') {
                $flag_markup = '<img class="ll-lang-switcher__flag-image" src="' . esc_url(LL_TOOLS_BASE_URL . 'media/language-flags/' . $country . '.png') . '" width="24" height="16" alt="">';
            }
        }
        $markup .= '<span class="ll-flag" aria-hidden="true">' . $flag_markup . '</span>';
    }
    if ($compact_header) {
        $language = explode('_', ll_tools_normalize_switcher_locale_code($locale), 2)[0];
        if ($language !== '') {
            $markup .= '<span class="ll-lang-switcher__summary-code" dir="ltr" aria-hidden="true">' . esc_html(strtoupper($language)) . '</span>';
        }
    }
    $markup .= '<span class="ll-label" dir="' . esc_attr($dir) . '">' . esc_html($label) . '</span>';
    $markup .= '</span>';

    return $markup;
}

function ll_tools_render_language_switcher_locale_item(string $locale, string $current, string $style, bool $show_flags, string $item_class = ''): string {
    $is_current = ($locale === $current);
    $label = ll_tools_locale_label($locale, $style);
    $flag = $show_flags ? ll_tools_locale_flag($locale) : '';
    $meta = ll_tools_get_locale_display_meta($locale);
    $dir = (string) ($meta['dir'] ?? 'auto');
    $nonce = wp_create_nonce(ll_tools_get_locale_switch_nonce_action());
    $item_classes = array_filter([
        $is_current ? 'is-current' : '',
        sanitize_html_class($item_class),
    ]);

    ob_start();
    ?>
    <li<?php echo !empty($item_classes) ? ' class="' . esc_attr(implode(' ', $item_classes)) . '"' : ''; ?>>
        <?php if ($is_current): ?>
            <span aria-current="true" class="ll-lang-current">
                <?php echo $flag ? '<span class="ll-flag" aria-hidden="true">' . esc_html($flag) . '</span> ' : ''; ?>
                <span class="ll-label" dir="<?php echo esc_attr($dir); ?>"><?php echo esc_html($label); ?></span>
            </span>
        <?php else: ?>
            <form method="post" class="ll-lang-switcher__locale-form">
                <input type="hidden" name="ll_locale" value="<?php echo esc_attr($locale); ?>" />
                <input type="hidden" name="ll_locale_nonce" value="<?php echo esc_attr($nonce); ?>" />
                <button type="submit" class="ll-lang-link">
                    <?php echo $flag ? '<span class="ll-flag" aria-hidden="true">' . esc_html($flag) . '</span> ' : ''; ?>
                    <span class="ll-label" dir="<?php echo esc_attr($dir); ?>"><?php echo esc_html($label); ?></span>
                </button>
            </form>
        <?php endif; ?>
    </li>
    <?php
    return ob_get_clean();
}

/**
 * Keep public-only tier-2 preferences out of wp-admin/staff locale selection.
 */
function ll_tools_pre_determine_locale_for_staff_public_only_preference($locale) {
    if ($locale !== null) {
        return $locale;
    }
    if (!is_admin() || !ll_tools_user_has_elevated_locale_context()) {
        return $locale;
    }

    $user_id = (int) get_current_user_id();
    ll_tools_repair_elevated_public_only_wp_locale($user_id);
    $public_locale = (string) get_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, true);
    $wp_locale = (string) get_user_meta($user_id, 'locale', true);

    if (ll_tools_is_public_only_locale($public_locale) || ll_tools_is_public_only_locale($wp_locale)) {
        return ll_tools_get_staff_locale_preference($user_id);
    }

    return $locale;
}
add_filter('pre_determine_locale', 'll_tools_pre_determine_locale_for_staff_public_only_preference', 20);

/**
 * Shortcode: [ll_language_switcher show_flags="1" style="native" display="list" class=""]
 *  - show_flags: 1 or 0 (default 1)
 *  - style: 'native' | 'english' | 'code' (default 'native')
 *  - display: 'list' | 'dropdown' | 'button' | 'modal' (default 'list')
 *  - primary_locales: comma/space/pipe-separated locale list for top-level choices
 *  - primary_count: number of top-level choices to show before secondary bucket (default: site setting; 0 shows all)
 *  - secondary_label: label for the secondary language bucket
 *  - class: extra CSS class to add to wrapper
 */
function ll_language_switcher_shortcode($atts) {
    ll_tools_enqueue_language_switcher_assets();

    $atts = shortcode_atts([
        'show_flags' => '1',
        'style'      => 'native',
        'display'    => 'list',
        'button_label' => '',
        'show_current' => '1',
        'primary_locales' => '',
        'primary_count' => '',
        'secondary_label' => '',
        'class'      => '',
    ], $atts, 'll_language_switcher');

    $available = ll_tools_get_plugin_locales();
    if (empty($available)) return '';
    $available = ll_tools_get_language_switcher_ordered_available_locales($available);

    static $instance = 0;
    $instance++;

    $current = get_locale();
    $show_flags = $atts['show_flags'] !== '0';
    $style = in_array($atts['style'], ['native','english','code'], true) ? $atts['style'] : 'native';
    $display = in_array($atts['display'], ['list', 'dropdown', 'button', 'modal'], true) ? $atts['display'] : 'list';
    $show_current = $atts['show_current'] !== '0';
    $button_label = trim((string) $atts['button_label']);
    if ($button_label === '') {
        $button_label = __('Language', 'll-tools-text-domain');
    }
    $secondary_label = trim((string) $atts['secondary_label']);
    if ($secondary_label === '') {
        $secondary_label = __('Other languages', 'll-tools-text-domain');
    }
    $primary_locales = ll_tools_get_language_switcher_primary_locales($available, $atts);
    $locale_groups = ll_tools_partition_language_switcher_locales($available, $primary_locales);
    $primary_available = $locale_groups['primary'];
    $secondary_available = $locale_groups['secondary'];
    $has_secondary_bucket = !empty($secondary_available);
    $extra_class = sanitize_html_class($atts['class']);
    $current_label = ll_tools_locale_label($current, $style);
    $compact_header = $extra_class === 'll-lang-switcher--header' && ll_tools_compact_site_header_is_enabled();
    $current_summary = $show_current ? ll_tools_language_switcher_current_summary_markup($current, $style, $show_flags, $compact_header) : '';
    $summary_aria_label = sprintf(
        /* translators: %s: Current language name. */
        __('Language: %s', 'll-tools-text-domain'),
        $current_label
    );
    $wrapper_classes = trim('ll-lang-switcher ll-lang-switcher--' . $display . ($has_secondary_bucket ? ' ll-lang-switcher--has-secondary' : '') . ' ' . $extra_class);
    $modal_id = 'll-lang-switcher-modal-' . $instance;

    ob_start();
    ?>
    <nav class="<?php echo esc_attr($wrapper_classes); ?>" aria-label="<?php echo esc_attr__('Language', 'll-tools-text-domain'); ?>" data-ll-language-switcher>
        <?php if ($display === 'modal') : ?>
            <button type="button" class="ll-lang-switcher__summary" data-ll-language-switcher-open aria-label="<?php echo esc_attr($summary_aria_label); ?>" aria-haspopup="dialog" aria-expanded="false" aria-controls="<?php echo esc_attr($modal_id); ?>">
                <span class="ll-lang-switcher__summary-icon" aria-hidden="true">&#127760;</span>
                <?php echo $current_summary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </button>
            <div id="<?php echo esc_attr($modal_id); ?>" class="ll-lang-switcher__modal" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Language', 'll-tools-text-domain'); ?>" data-ll-language-switcher-modal hidden>
                <div class="ll-lang-switcher__backdrop" data-ll-language-switcher-close></div>
                <div class="ll-lang-switcher__panel" role="document">
                    <div class="ll-lang-switcher__panel-header">
                        <span><?php echo esc_html($button_label); ?></span>
                        <button type="button" class="ll-lang-switcher__close" data-ll-language-switcher-close aria-label="<?php echo esc_attr__('Cancel', 'll-tools-text-domain'); ?>">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
        <?php elseif ($display !== 'list') : ?>
            <details class="ll-lang-switcher__details">
                <summary class="ll-lang-switcher__summary" aria-label="<?php echo esc_attr($summary_aria_label); ?>">
                    <span class="ll-lang-switcher__summary-icon" aria-hidden="true">&#127760;</span>
                    <?php echo $current_summary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </summary>
        <?php endif; ?>
        <ul class="ll-lang-switcher__list">
            <?php foreach ($primary_available as $loc) : ?>
                <?php echo ll_tools_render_language_switcher_locale_item($loc, $current, $style, $show_flags); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php endforeach; ?>
            <?php if ($has_secondary_bucket) : ?>
                <li class="ll-lang-switcher__more-item">
                    <button type="button" class="ll-lang-switcher__more" data-ll-language-switcher-more aria-expanded="false" aria-label="<?php echo esc_attr($secondary_label); ?>">
                        <span aria-hidden="true">...</span>
                    </button>
                </li>
                <?php foreach ($secondary_available as $loc) : ?>
                    <?php echo ll_tools_render_language_switcher_locale_item($loc, $current, $style, $show_flags, 'll-lang-switcher__secondary-locale'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </ul>
        <?php if ($display === 'modal') : ?>
                </div>
            </div>
        <?php elseif ($display !== 'list') : ?>
            </details>
        <?php endif; ?>
    </nav>
    <?php
    return ob_get_clean();
}
add_shortcode('ll_language_switcher', 'll_language_switcher_shortcode');

function ll_tools_language_switcher_current_language_key(): string {
    if (function_exists('ll_tools_text_document_current_language_candidates')) {
        $candidates = ll_tools_text_document_current_language_candidates();
        if (!empty($candidates)) {
            return (string) $candidates[0];
        }
    }

    $locale = function_exists('get_locale') ? (string) get_locale() : '';
    $locale = strtolower(str_replace('-', '_', $locale));
    if (strpos($locale, 'tr') === 0) {
        return 'tr';
    }
    if (strpos($locale, 'de') === 0) {
        return 'de';
    }
    if (strpos($locale, 'en') === 0) {
        return 'en';
    }

    return 'tr';
}

function ll_locale_block_shortcode($atts, $content = ''): string {
    $atts = shortcode_atts([
        'lang' => '',
        'language' => '',
        'hide_for_children' => '0',
    ], is_array($atts) ? $atts : [], 'll_locale_block');

    if (filter_var($atts['hide_for_children'], FILTER_VALIDATE_BOOLEAN) && ll_tools_child_profile_age_range() !== '') {
        return '';
    }

    $raw_languages = trim((string) ($atts['lang'] !== '' ? $atts['lang'] : $atts['language']));
    if ($raw_languages === '') {
        return '';
    }

    $current = ll_tools_language_switcher_current_language_key();
    $languages = preg_split('/[\s,|]+/', strtolower($raw_languages));
    $languages = is_array($languages) ? array_filter($languages) : [];
    foreach ($languages as $language) {
        $language = sanitize_key((string) $language);
        if (function_exists('ll_tools_text_document_language_key_from_locale')) {
            $language = ll_tools_text_document_language_key_from_locale($language);
        }
        if ($language === $current) {
            return do_shortcode((string) $content);
        }
    }

    return '';
}
add_shortcode('ll_locale_block', 'll_locale_block_shortcode');

function ll_tools_should_render_header_language_switcher(): bool {
    if (is_admin() || (defined('DOING_AJAX') && DOING_AJAX) || (defined('REST_REQUEST') && REST_REQUEST)) {
        return false;
    }

    return (bool) apply_filters('ll_tools_header_language_switcher_enabled', true);
}

function ll_tools_compact_site_header_is_enabled(): bool {
    return (bool) get_option('ll_tools_compact_site_header', false)
        && shortcode_exists('ll_account_menu')
        && ll_tools_should_render_header_language_switcher();
}

function ll_tools_compact_site_header_expand_account(): bool {
    return (bool) get_option('ll_tools_compact_header_expand_account', false) && !ll_tools_is_young_child_profile();
}

function ll_tools_maybe_enqueue_header_language_switcher_assets(): void {
    if (!ll_tools_should_render_header_language_switcher()) {
        return;
    }

    ll_tools_enqueue_language_switcher_assets();
    if (ll_tools_compact_site_header_is_enabled() && function_exists('ll_tools_enqueue_frontend_utility_assets')) {
        ll_tools_enqueue_frontend_utility_assets(!ll_tools_compact_site_header_expand_account());
        ll_voice_review_enqueue(ll_voice_review_header_sets());
        if (is_user_logged_in()) {
            ll_enqueue_asset_by_timestamp('/css/family-profiles.css', 'll-tools-family-profiles-css', ['ll-tools-frontend-utility-menu-css']);
            ll_enqueue_asset_by_timestamp('/css/family-points.css', 'll-tools-family-points-css', ['ll-tools-family-profiles-css']);
        }
    }
}
add_action('wp_enqueue_scripts', 'll_tools_maybe_enqueue_header_language_switcher_assets', 20);

function ll_tools_get_header_language_switcher_primary_locales(): array {
    $available = function_exists('ll_tools_get_plugin_locales') ? ll_tools_get_plugin_locales() : [];
    $available = ll_tools_get_language_switcher_ordered_available_locales($available);
    $primary_count = ll_tools_get_language_switcher_primary_count_setting();
    $default_locales = $primary_count > 0 ? array_slice($available, 0, $primary_count) : [];
    $locales = (array) apply_filters(
        'll_tools_header_language_switcher_primary_locales',
        $default_locales,
        $available,
        $primary_count
    );

    return array_values(array_filter(array_map('strval', $locales)));
}

function ll_tools_render_compact_site_header(string $language_switcher): string {
    $title_tag = is_front_page() && get_option('show_on_front') === 'page' ? 'h1' : 'span';
    $site_icon_url = get_site_icon_url(96);
    $pictorial = ll_tools_is_young_child_profile();
    $wordset = $pictorial ? ll_tools_get_wordset_page_term() : null;
    $home = $wordset instanceof WP_Term ? ll_tools_get_wordset_page_view_url($wordset) : home_url('/');

    ob_start();
    ?>
    <header class="ll-tools-header-language-switcher ll-tools-compact-site-header">
        <div class="ll-tools-compact-site-header__inner">
            <a class="ll-tools-compact-site-header__brand" href="<?php echo esc_url($home); ?>">
                <?php if ($site_icon_url !== '') : ?>
                    <img class="ll-tools-compact-site-header__logo" src="<?php echo esc_url($site_icon_url); ?>" width="44" height="44" alt="">
                <?php elseif ($pictorial) : ?>
                    <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true" focusable="false"><path d="m3 10 9-7 9 7v10h-6v-6H9v6H3z" stroke-linejoin="round"/></svg>
                <?php endif; ?>
                <<?php echo esc_html($title_tag); ?> class="<?php echo $pictorial ? 'screen-reader-text' : 'll-tools-compact-site-header__title'; ?>"><?php
                    echo esc_html(get_bloginfo('name'));
                    if (!$pictorial) {
                        echo ll_tools_zza_subtitle(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    }
                ?></<?php echo esc_html($title_tag); ?>>
            </a>
            <div class="ll-tools-compact-site-header__controls">
                <?php if (!$pictorial) echo $language_switcher . ll_tools_zza_switch(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if (!$pictorial && wp_script_is('ll-voice-review', 'enqueued') && in_array('audio_recorder', wp_get_current_user()->roles, true)) {
                    echo ll_voice_review_button(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } ?>
                <?php echo do_shortcode(ll_tools_compact_site_header_expand_account() ? '[ll_account_menu expand="auto"]' : '[ll_account_menu]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        </div>
    </header>
    <?php
    return (string) ob_get_clean();
}

function ll_tools_render_header_language_switcher(): void {
    static $printed = false;
    if ($printed || !ll_tools_should_render_header_language_switcher()) {
        return;
    }

    $markup = ll_language_switcher_shortcode([
        'show_flags' => '1',
        'style' => 'native',
        'display' => 'dropdown',
        'button_label' => __('Language', 'll-tools-text-domain'),
        'primary_locales' => implode(',', ll_tools_get_header_language_switcher_primary_locales()),
        'secondary_label' => __('Other languages', 'll-tools-text-domain'),
        'class' => 'll-lang-switcher--header',
    ]);
    $compact_header = ll_tools_compact_site_header_is_enabled();
    if (!$compact_header && trim((string) $markup) === '') {
        return;
    }

    $printed = true;
    if ($compact_header) {
        echo ll_tools_render_compact_site_header($markup); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        if (ll_tools_compact_site_header_expand_account()) {
            // Fit before the browser paints the header, rather than waiting for its footer scripts.
            wp_print_inline_script_tag('window.LLToolsFrontendUtilityMenu?.initAccountMenus();');
        }
        return;
    }

    echo '<div class="ll-tools-header-language-switcher" role="region" aria-label="' . esc_attr__('Language', 'll-tools-text-domain') . '">';
    echo $markup . ll_tools_zza_switch(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo '</div>';
}
add_action('wp_body_open', 'll_tools_render_header_language_switcher', 20);
add_action('wp_footer', 'll_tools_render_header_language_switcher', 1);
