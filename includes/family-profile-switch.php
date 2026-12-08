<?php

defined('ABSPATH') || exit;

const LL_TOOLS_FAMILY_SWITCH_CONTEXT = 'll_tools_family_switch_context_v1';
const LL_TOOLS_FAMILY_SWITCH_PIN_OPTION = 'll_tools_family_switch_pin_v1';
const LL_TOOLS_FAMILY_SWITCH_PIN_ATTEMPTS = 5;
const LL_TOOLS_FAMILY_SWITCH_PIN_WINDOW = 15 * MINUTE_IN_SECONDS;
const LL_TOOLS_FAMILY_SWITCH_RECEIPT_TTL = 5 * MINUTE_IN_SECONDS;

function ll_tools_family_switch_unavailable(): WP_Error {
    return new WP_Error('switch_unavailable', __('This profile switch is no longer available.', 'll-tools-text-domain'), 403);
}

function ll_tools_family_switch_busy(): WP_Error {
    return new WP_Error('switch_busy', __('Could not switch profiles. Please try again.', 'll-tools-text-domain'), 503);
}

function ll_tools_family_switch_browser_token(int $user_id): string {
    $cookie = $_COOKIE[LOGGED_IN_COOKIE] ?? null;
    return $user_id > 0 && is_string($cookie) && wp_validate_auth_cookie($cookie, 'logged_in') === $user_id
        ? wp_get_session_token()
        : '';
}

function ll_tools_family_switch_envelope_key(WP_User $parent, int $child_id, string $child_token): string {
    // Bind the envelope to this installation, exact child session and current parent credentials.
    $context = implode("\0", [
        'll-tools-family-switch-v1', get_current_blog_id(), $parent->ID, $child_id, $child_token, $parent->user_pass,
    ]);
    return hash_hmac('sha256', $context, wp_salt('secure_auth'), true);
}

function ll_tools_family_switch_seal(string $token, string $key): string {
    try {
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            return 's:' . base64_encode($nonce . sodium_crypto_secretbox($token, $nonce, $key));
        }
        if (function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            $nonce = random_bytes(12);
            $tag = '';
            $encrypted = openssl_encrypt($token, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
            return $encrypted !== false && strlen($tag) === 16 ? 'g:' . base64_encode($nonce . $tag . $encrypted) : '';
        }
    } catch (Exception $error) {
        return '';
    }
    return '';
}

function ll_tools_family_switch_open(string $envelope, string $key): string {
    $value = strlen($envelope) <= 1024 ? base64_decode(substr($envelope, 2), true) : false;
    if ($value === false) {
        return '';
    }
    try {
        if (str_starts_with($envelope, 's:') && function_exists('sodium_crypto_secretbox_open')
            && strlen($value) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            $size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            return sodium_crypto_secretbox_open(substr($value, $size), substr($value, 0, $size), $key) ?: '';
        }
        if (str_starts_with($envelope, 'g:') && function_exists('openssl_decrypt') && strlen($value) > 28) {
            return openssl_decrypt(substr($value, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($value, 0, 12), substr($value, 12, 16)) ?: '';
        }
    } catch (Exception $error) {
        return '';
    }
    return '';
}

/** Serialize family mutations, including one-time consumption of the child session. */
function ll_tools_family_switch_with_lock(int $user_id, callable $callback, bool $child_session = false): array|WP_Error {
    global $wpdb;

    $scope = $child_session ? 'child-session' : 'parent';
    $lock = 'llfs-' . substr(hash('sha256', $wpdb->usermeta . ':' . $scope . ':' . $user_id), 0, 58);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) {
        return ll_tools_family_switch_busy();
    }
    try {
        wp_cache_delete($user_id, 'user_meta');
        return $callback();
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

/** Read the original parent session through the native token manager, without mutating it. */
function ll_tools_family_switch_return_context(int $child_id, string $child_token): array {
    if ($child_id <= 0 || $child_token === '') {
        return [];
    }
    $child_session = WP_Session_Tokens::get_instance($child_id)->get($child_token);
    $context = $child_session[LL_TOOLS_FAMILY_SWITCH_CONTEXT] ?? null;
    if (!is_array($context) || ($context['site'] ?? null) !== get_current_blog_id()
        || !is_int($context['parent'] ?? null) || !is_string($context['envelope'] ?? null)) {
        return [];
    }
    $parent = get_userdata($context['parent']);
    if (!$parent || !ll_tools_family_is_linked($parent->ID, $child_id)) {
        return [];
    }
    $parent_token = ll_tools_family_switch_open(
        $context['envelope'],
        ll_tools_family_switch_envelope_key($parent, $child_id, $child_token)
    );
    if ($parent_token === '') {
        return [];
    }
    $parent_session = WP_Session_Tokens::get_instance($parent->ID)->get($parent_token);
    $expires = min((int) ($parent_session['expiration'] ?? 0), (int) ($child_session['expiration'] ?? 0));
    return $expires > time() ? [
        'parent_id' => $parent->ID,
        'parent_token' => $parent_token,
    ] : [];
}

function ll_tools_family_switch_get_pin(int $parent_id): string {
    $hash = get_user_option(LL_TOOLS_FAMILY_SWITCH_PIN_OPTION, $parent_id);
    return is_string($hash) ? $hash : '';
}

function ll_tools_family_switch_state(): array {
    $user_id = get_current_user_id();
    $context = ll_tools_family_switch_return_context($user_id, ll_tools_family_switch_browser_token($user_id));
    return [
        'canReturn' => (bool) $context,
        'requiresPin' => $context && ll_tools_family_switch_get_pin($context['parent_id']) !== '',
        'hasPin' => $user_id > 0 && ll_tools_family_switch_get_pin($user_id) !== '',
        'parentId' => $context['parent_id'] ?? 0,
    ];
}

/** Switched sessions carry the parent's original browser persistence choice. */
function ll_tools_family_switch_session_remembered(int $user_id, array $session): bool {
    if (isset($session[LL_TOOLS_FAMILY_SWITCH_CONTEXT])) {
        return !empty($session[LL_TOOLS_FAMILY_SWITCH_CONTEXT]['remember']);
    }
    $normal_duration = (int) apply_filters('auth_cookie_expiration', 2 * DAY_IN_SECONDS, $user_id, false);
    return !empty($session['login']) && (int) $session['expiration'] - (int) $session['login'] > $normal_duration;
}

function ll_tools_family_switch_begin(int $parent_id, string $parent_token, int $child_id): array|WP_Error {
    if ($parent_token === '' || !ll_tools_family_is_linked($parent_id, $child_id)) {
        return ll_tools_family_switch_unavailable();
    }
    return ll_tools_family_switch_with_lock($child_id, static function () use ($parent_id, $parent_token, $child_id) {
        wp_cache_delete($parent_id, 'user_meta');
        wp_cache_delete($parent_id, 'users');
        $parent = get_userdata($parent_id);
        $parent_tokens = WP_Session_Tokens::get_instance($parent_id);
        $session = $parent_tokens->get($parent_token);
        $expires = (int) ($session['expiration'] ?? 0);
        if (!$parent || $expires <= time() || !ll_tools_family_is_linked($parent_id, $child_id)) {
            return ll_tools_family_switch_unavailable();
        }
        $remember = ll_tools_family_switch_session_remembered($parent_id, $session);
        if (!$remember) {
            $expires = min($expires, time() + 2 * DAY_IN_SECONDS);
        }

        $child_tokens = WP_Session_Tokens::get_instance($child_id);
        $child_token = $child_tokens->create($expires);
        $child_session = $child_tokens->get($child_token);
        $envelope = ll_tools_family_switch_seal($parent_token, ll_tools_family_switch_envelope_key($parent, $child_id, $child_token));
        if (!$child_session || $envelope === '') {
            $child_tokens->destroy($child_token);
            return ll_tools_family_switch_busy();
        }
        $child_session[LL_TOOLS_FAMILY_SWITCH_CONTEXT] = [
            'site' => get_current_blog_id(),
            'parent' => $parent_id,
            'envelope' => $envelope,
            'remember' => $remember,
        ];
        $child_tokens->update($child_token, $child_session);
        wp_cache_delete($parent_id, 'user_meta');
        if (!ll_tools_family_switch_return_context($child_id, $child_token)) {
            $child_tokens->destroy($child_token);
            return ll_tools_family_switch_unavailable();
        }
        return ['user_id' => $child_id, 'token' => $child_token];
    }, true);
}

function ll_tools_family_switch_pin_valid(string $pin): bool {
    return preg_match('/\A[0-9]{4}\z/', $pin) === 1;
}

function ll_tools_family_switch_pin_input(int $parent_id, string $pin): string {
    return hash_hmac('sha256', 'll-tools-family-switch-pin-v1:' . get_current_blog_id() . ':' . $parent_id . ':' . $pin, wp_salt('secure_auth'));
}

function ll_tools_family_switch_set_pin(int $parent_id, string $parent_token, string $pin): array|WP_Error {
    if ($parent_token === '' || !ll_tools_family_can_manage_profiles($parent_id)) {
        return ll_tools_family_switch_unavailable();
    }
    if ($pin !== '' && !ll_tools_family_switch_pin_valid($pin)) {
        return new WP_Error('invalid_pin', __('Enter a four-digit PIN.', 'll-tools-text-domain'), 400);
    }
    return ll_tools_family_switch_with_lock($parent_id, static function () use ($parent_id, $parent_token, $pin) {
        if (!WP_Session_Tokens::get_instance($parent_id)->verify($parent_token)
            || !ll_tools_family_can_manage_profiles($parent_id)) {
            return ll_tools_family_switch_unavailable();
        }
        $has_pin = ll_tools_family_switch_get_pin($parent_id) !== '';
        if ($pin === '' && $has_pin && !delete_user_option($parent_id, LL_TOOLS_FAMILY_SWITCH_PIN_OPTION)) {
            return ll_tools_family_switch_busy();
        }
        if ($pin !== '' && !update_user_option(
            $parent_id,
            LL_TOOLS_FAMILY_SWITCH_PIN_OPTION,
            wp_hash_password(ll_tools_family_switch_pin_input($parent_id, $pin))
        )) {
            return ll_tools_family_switch_busy();
        }
        return ['requiresPin' => $pin !== ''];
    });
}

function ll_tools_family_switch_verify_pin(int $parent_id, string $pin): array|WP_Error {
    $hash = ll_tools_family_switch_get_pin($parent_id);
    if ($hash === '') {
        return [];
    }
    if ($pin === '') {
        return new WP_Error('pin_required', __('Enter the parent PIN.', 'll-tools-text-domain'), 403);
    }
    if (!ll_tools_family_switch_pin_valid($pin)) {
        return new WP_Error('invalid_pin', __('Enter a four-digit PIN.', 'll-tools-text-domain'), 400);
    }
    $attempt = ll_tools_public_ajax_reserve_counter(
        'family_switch_pin',
        (string) $parent_id,
        LL_TOOLS_FAMILY_SWITCH_PIN_ATTEMPTS,
        LL_TOOLS_FAMILY_SWITCH_PIN_WINDOW
    );
    if (empty($attempt['allowed'])) {
        return new WP_Error('rate_limited', __('Too many PIN attempts. Try again in a few minutes.', 'll-tools-text-domain'), 429);
    }
    if (!wp_check_password(ll_tools_family_switch_pin_input($parent_id, $pin), $hash)) {
        return new WP_Error('wrong_pin', __('That PIN is incorrect.', 'll-tools-text-domain'), 403);
    }
    return $attempt;
}

function ll_tools_family_switch_return(int $child_id, string $child_token, string $pin): array|WP_Error {
    $context = ll_tools_family_switch_return_context($child_id, $child_token);
    if (!$context) {
        return ll_tools_family_switch_unavailable();
    }
    $parent_id = $context['parent_id'];
    return ll_tools_family_switch_with_lock($parent_id, static function () use ($parent_id, $child_id, $child_token, $pin) {
        wp_cache_delete($child_id, 'user_meta');
        wp_cache_delete($parent_id, 'users');
        $context = ll_tools_family_switch_return_context($child_id, $child_token);
        if (($context['parent_id'] ?? 0) !== $parent_id) {
            return ll_tools_family_switch_unavailable();
        }
        $attempt = ll_tools_family_switch_verify_pin($parent_id, $pin);
        if (is_wp_error($attempt)) {
            return $attempt;
        }

        return ll_tools_family_switch_with_lock($child_id, static function () use ($parent_id, $child_id, $child_token, $attempt) {
            // Validate again after the PIN check and leave the child signed in until delivery is confirmed.
            wp_cache_delete($parent_id, 'user_meta');
            wp_cache_delete($parent_id, 'users');
            $context = ll_tools_family_switch_return_context($child_id, $child_token);
            if (($context['parent_id'] ?? 0) !== $parent_id) {
                return ll_tools_family_switch_unavailable();
            }
            if ($attempt) {
                ll_tools_public_ajax_refund_counter($attempt);
            }
            return ['user_id' => $parent_id, 'token' => $context['parent_token']];
        }, true);
    });
}

function ll_tools_family_switch_receipt_key(int $parent_id, string $parent_token): string {
    return hash_hmac('sha256', implode("\0", ['ll-tools-family-return-v1', get_current_blog_id(), $parent_id, $parent_token]),
        wp_salt('secure_auth'), true);
}

function ll_tools_family_switch_return_receipt(int $parent_id, string $parent_token, int $child_id, string $child_token): string {
    if ($parent_id <= 0 || $parent_token === '' || $child_id <= 0 || $child_token === '') {
        return '';
    }
    $payload = wp_json_encode(['child' => $child_id, 'token' => $child_token, 'expires' => time() + LL_TOOLS_FAMILY_SWITCH_RECEIPT_TTL]);
    return is_string($payload) ? ll_tools_family_switch_seal($payload, ll_tools_family_switch_receipt_key($parent_id, $parent_token)) : '';
}

/** The receipt only retires a child session once the exact original parent session is back in the browser. */
function ll_tools_family_switch_finish_return(string $receipt, int $parent_id, string $parent_token): array|WP_Error {
    if ($parent_id <= 0 || $parent_token === '' || !WP_Session_Tokens::get_instance($parent_id)->verify($parent_token)) {
        return ll_tools_family_switch_unavailable();
    }
    $payload = json_decode(ll_tools_family_switch_open($receipt, ll_tools_family_switch_receipt_key($parent_id, $parent_token)), true);
    if (!is_array($payload) || !is_int($payload['child'] ?? null) || $payload['child'] <= 0
        || !is_string($payload['token'] ?? null) || (int) ($payload['expires'] ?? 0) <= time()) {
        return ll_tools_family_switch_unavailable();
    }
    $child_id = $payload['child'];
    $child_token = $payload['token'];
    return ll_tools_family_switch_with_lock($child_id, static function () use ($child_id, $child_token, $parent_id, $parent_token) {
        $child_tokens = WP_Session_Tokens::get_instance($child_id);
        if (!$child_tokens->verify($child_token)) {
            return []; // A second request may confirm the same return.
        }
        wp_cache_delete($parent_id, 'user_meta');
        $context = ll_tools_family_switch_return_context($child_id, $child_token);
        if (($context['parent_id'] ?? 0) !== $parent_id || !hash_equals($parent_token, $context['parent_token'])) {
            return ll_tools_family_switch_unavailable();
        }
        $child_tokens->destroy($child_token);
        return $child_tokens->verify($child_token) ? ll_tools_family_switch_busy() : [];
    }, true);
}

function ll_tools_family_switch_receipt_cookie(): string {
    return 'll_tools_family_return_' . COOKIEHASH . '_' . get_current_blog_id();
}

function ll_tools_family_switch_set_receipt_cookie(string $value, int $expires): void {
    setcookie(ll_tools_family_switch_receipt_cookie(), $value, [
        'expires' => $expires,
        'path' => COOKIEPATH ?: '/',
        'domain' => (string) COOKIE_DOMAIN,
        'secure' => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function ll_tools_family_switch_confirm_browser_return(): void {
    $receipt = $_COOKIE[ll_tools_family_switch_receipt_cookie()] ?? '';
    if (!is_string($receipt) || $receipt === '' || headers_sent()) {
        return;
    }
    $parent_id = get_current_user_id();
    $parent_token = ll_tools_family_switch_browser_token($parent_id);
    if (!is_wp_error(ll_tools_family_switch_finish_return($receipt, $parent_id, $parent_token))) {
        ll_tools_family_switch_set_receipt_cookie('', time() - DAY_IN_SECONDS);
    }
}
add_action('init', 'll_tools_family_switch_confirm_browser_return');

/** Re-issue WordPress cookies for the original token without extending its validity. */
function ll_tools_family_switch_issue_auth_cookie(int $user_id, string $token, bool $returning): bool {
    $session = WP_Session_Tokens::get_instance($user_id)->get($token);
    $expiry = (int) ($session['expiration'] ?? 0);
    if ($expiry <= time() || headers_sent()) {
        return false;
    }
    $remember = ll_tools_family_switch_session_remembered($user_id, $session);
    $remaining = static fn($duration, $id): int => (int) $id === $user_id
        ? min((int) $duration, max(0, $expiry - time())) : (int) $duration;
    $allowed = false;
    $clear_other_scopes = !$returning;
    $observe = static function ($send) use (&$allowed, &$clear_other_scopes) {
        if ($send && $clear_other_scopes) {
            // Clear other parent cookie scopes only when WordPress is about to send the child cookies.
            // The core clear operation also filters send_auth_cookies, so consume this flag first.
            $clear_other_scopes = false;
            wp_clear_auth_cookie();
        }
        $allowed = (bool) $send;
        return $send;
    };
    add_filter('auth_cookie_expiration', $remaining, PHP_INT_MAX, 2);
    add_filter('send_auth_cookies', $observe, PHP_INT_MAX);
    try {
        wp_set_auth_cookie($user_id, $remember, '', $token);
    } finally {
        remove_filter('auth_cookie_expiration', $remaining, PHP_INT_MAX);
        remove_filter('send_auth_cookies', $observe, PHP_INT_MAX);
    }
    return $allowed;
}

function ll_tools_family_switch_redirect_wordset(array $target, array $origin): ?WP_Term {
    global $wp_rewrite;
    $taxonomy = get_taxonomy('wordset');
    $query = [];
    wp_parse_str($target['query'] ?? '', $query);
    $slug = $query['ll_wordset_page'] ?? '';
    if ($slug === '' && !empty($taxonomy->query_var)) {
        $slug = $query[$taxonomy->query_var] ?? '';
    }
    if (!is_string($slug)) {
        return null;
    }
    if ($slug === '') {
        $root = trailingslashit($origin['path'] ?? '/');
        $path = $target['path'] ?? '';
        if (!str_starts_with($path, $root)) {
            return null;
        }
        $route = trim(substr($path, strlen($root)), '/');
        $archive = $wp_rewrite->get_extra_permastruct('wordset');
        $archive_pattern = $archive ? str_replace('%wordset%', '([^/]+)', preg_quote(trim($archive, '/'), '~')) : '';
        if ($archive_pattern !== '' && preg_match('~^' . $archive_pattern . '$~D', $route, $match) && isset($match[1])) {
            $slug = rawurldecode($match[1]);
        } else {
            $segments = explode('/', $route);
            if (count($segments) > 2 || (isset($segments[1]) && !in_array($segments[1], ll_tools_get_wordset_page_allowed_views(), true))) {
                return null;
            }
            $slug = rawurldecode($segments[0]);
        }
    }
    $term = $slug === '' ? false : get_term_by('slug', sanitize_title($slug), 'wordset');
    return $term instanceof WP_Term ? $term : null;
}

/** An explicit destination ID checks access. A future sign-in has public access only. */
function ll_tools_family_switch_redirect_url(string $requested, ?int $destination_user_id = null): string {
    $home = home_url('/');
    if (trim($requested) === '') {
        return $home;
    }
    $target = wp_validate_redirect($requested, $home);
    $parsed = wp_parse_url($target);
    if (!is_array($parsed) || isset($parsed['user']) || isset($parsed['pass'])) {
        return $home;
    }
    $origin = wp_parse_url($home);
    if (!is_array($origin)) {
        return $home;
    }
    if (isset($parsed['host'])) {
        $target_scheme = $parsed['scheme'] ?? '';
        $origin_scheme = $origin['scheme'] ?? '';
        $target_port = $parsed['port'] ?? ($target_scheme === 'https' ? 443 : 80);
        $origin_port = $origin['port'] ?? ($origin_scheme === 'https' ? 443 : 80);
        if ($target_scheme !== $origin_scheme || $target_port !== $origin_port
            || strcasecmp($parsed['host'], $origin['host'] ?? '') !== 0) {
            return $home;
        }
    }
    if ($destination_user_id !== null && ($wordset = ll_tools_family_switch_redirect_wordset($parsed, $origin))) {
        $allowed = $destination_user_id > 0
            ? ll_tools_user_can_view_wordset($wordset, $destination_user_id, $complete)
            : !ll_tools_is_wordset_private($wordset, $complete);
        if (!$complete || !$allowed) {
            return $home;
        }
    }
    return $target;
}

function ll_tools_family_parent_signin_url(): string {
    $current = ll_tools_login_window_strip_internal_query_args(ll_tools_get_current_request_url());
    $return_to = ll_tools_family_switch_redirect_url(remove_query_arg('ll_family_parent_signin', $current), 0);
    $login_url = wp_login_url($return_to);
    if (!wp_parse_url($login_url, PHP_URL_PATH)) {
        // A hidden-login plugin can return only "#" on a 404. The site URL
        // remains filterable so it still resolves to the configured login page.
        $login_url = add_query_arg('redirect_to', rawurlencode($return_to), site_url('wp-login.php', 'login'));
    }
    // An explicit action reaches WordPress's login form when a hidden-login
    // plugin detects a signed-in child.
    return add_query_arg(['action' => 'login', 'll_family_parent_signin' => '1'], $login_url);
}

/** Let a linked parent enter their credentials on the site's normal login screen. */
function ll_tools_family_show_parent_signin(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || ($_GET['ll_family_parent_signin'] ?? '') !== '1'
        || !is_user_logged_in() || !ll_tools_family_parent_ids(get_current_user_id())) {
        return;
    }
    // Core can silently sign the child back in on GET if this site sends admin cookies to its
    // login URL. Ignore them for this request only. Visiting or canceling leaves the browser
    // cookies alone, and the subsequent POST goes through the site's normal authentication.
    unset($_COOKIE[AUTH_COOKIE], $_COOKIE[SECURE_AUTH_COOKIE]);
}
add_action('login_form_login', 'll_tools_family_show_parent_signin');

function ll_tools_family_switch_request(string $action, array $data, string $method): array|WP_Error {
    if ($method !== 'POST') {
        return new WP_Error('invalid_method', __('Only POST requests are supported.', 'll-tools-text-domain'), 405);
    }
    $user_id = get_current_user_id();
    $token = ll_tools_family_switch_browser_token($user_id);
    $nonce = $data['_ajax_nonce'] ?? null;
    if ($token === '' || !is_string($nonce) || !wp_verify_nonce($nonce, 'll_tools_family_switch')) {
        return new WP_Error('invalid_session', __('Your session expired. Refresh and try again.', 'll-tools-text-domain'), 403);
    }
    $pin = $data['pin'] ?? null;
    $raw_id = $data['child_id'] ?? null;
    $child_id = is_string($raw_id) || is_int($raw_id) ? (int) filter_var($raw_id, FILTER_VALIDATE_INT) : 0;
    return match ($action) {
        'll_tools_family_switch_to_child' => ll_tools_family_switch_begin($user_id, $token, $child_id),
        'll_tools_family_set_child_age_range' => ll_tools_family_set_child_age_range(
            $user_id, $child_id, is_string($data['age_range'] ?? null) ? $data['age_range'] : ''
        ),
        'll_tools_family_set_child_birth_year' => ll_tools_family_set_child_birth_year(
            $user_id, $child_id, $data['birth_year'] ?? false
        ),
        'll_tools_family_set_child_display_name' => ll_tools_family_set_child_display_name(
            $user_id, $child_id, is_string($data['display_name'] ?? null) ? $data['display_name'] : ''
        ),
        'll_tools_family_get_child_avatar_settings' => ll_tools_family_get_child_avatar_settings($user_id, $child_id),
        'll_tools_family_switch_to_parent' => ll_tools_family_switch_return($user_id, $token, is_string($pin) ? $pin : ''),
        'll_tools_family_set_switch_pin' => is_string($pin)
            ? ll_tools_family_switch_set_pin($user_id, $token, $pin)
            : new WP_Error('invalid_pin', __('Enter a four-digit PIN.', 'll-tools-text-domain'), 400),
        'll_tools_family_change_avatar' => is_string($data['avatar'] ?? null)
            ? ll_tools_family_change_avatar($user_id, $data['avatar'])
            : ll_tools_family_avatar_invalid(),
        'll_tools_family_set_child_avatar' => is_string($data['avatar'] ?? null)
            ? ll_tools_family_change_child_avatar($child_id, $data['avatar'], $user_id)
            : ll_tools_family_avatar_invalid(),
        default => ll_tools_family_switch_unavailable(),
    };
}

function ll_tools_family_switch_ajax(): void {
    $data = wp_unslash($_POST);
    $requested = is_string($data['redirect_to'] ?? null) ? $data['redirect_to'] : '';
    $redirect = ll_tools_family_switch_redirect_url($requested);
    ll_tools_login_window_switch_to_frontend_request_locale($redirect);
    $action = substr(current_action(), strlen('wp_ajax_'));
    $result = ll_tools_family_switch_request($action, $data, $_SERVER['REQUEST_METHOD'] ?? '');
    if (is_wp_error($result)) {
        $details = $result->get_error_data();
        $error = [
            'code' => $result->get_error_code(),
            'message' => $result->get_error_message(),
        ];
        if (is_array($details)) {
            $error += array_intersect_key($details, ['choices' => true, 'avatar' => true]);
        }
        wp_send_json_error($error, (int) (is_array($details) ? ($details['status'] ?? 400) : $details));
    }
    if (isset($result['token'])) {
        $returning = $action === 'll_tools_family_switch_to_parent';
        $receipt = '';
        if ($returning) {
            $child_id = get_current_user_id();
            $receipt = ll_tools_family_switch_return_receipt($result['user_id'], $result['token'], $child_id,
                ll_tools_family_switch_browser_token($child_id));
        }
        if (($returning && $receipt === '') || !ll_tools_family_switch_issue_auth_cookie($result['user_id'], $result['token'], $returning)) {
            if (!$returning) {
                ll_tools_family_switch_with_lock($result['user_id'], static function () use ($result) {
                    WP_Session_Tokens::get_instance($result['user_id'])->destroy($result['token']);
                    return [];
                }, true);
            }
            $error = ll_tools_family_switch_busy();
            wp_send_json_error(['code' => $error->get_error_code(), 'message' => $error->get_error_message()], 503);
        }
        if ($returning) {
            ll_tools_family_switch_set_receipt_cookie($receipt, time() + LL_TOOLS_FAMILY_SWITCH_RECEIPT_TTL);
        }
        wp_send_json_success(['redirectUrl' => ll_tools_family_switch_redirect_url($redirect, (int) $result['user_id'])]);
    }
    wp_send_json_success($result);
}

add_action('wp_ajax_ll_tools_family_switch_to_child', 'll_tools_family_switch_ajax');
add_action('wp_ajax_ll_tools_family_switch_to_parent', 'll_tools_family_switch_ajax');
add_action('wp_ajax_ll_tools_family_set_switch_pin', 'll_tools_family_switch_ajax');
add_action('wp_ajax_ll_tools_family_change_avatar', 'll_tools_family_switch_ajax');
add_action('wp_ajax_ll_tools_family_set_child_age_range', 'll_tools_family_switch_ajax');
add_action('wp_ajax_ll_tools_family_set_child_birth_year', 'll_tools_family_switch_ajax');
add_action('wp_ajax_ll_tools_family_set_child_display_name', 'll_tools_family_switch_ajax');
add_action('wp_ajax_ll_tools_family_get_child_avatar_settings', 'll_tools_family_switch_ajax');
add_action('wp_ajax_ll_tools_family_set_child_avatar', 'll_tools_family_switch_ajax');
