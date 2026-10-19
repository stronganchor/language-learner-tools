<?php
/** Temporary LL Tools E2E request guard. A unique installed copy belongs to one test. */
if (!defined('ABSPATH')) { return; }

$ll_e2e_guard = json_decode(base64_decode('__LL_TOOLS_E2E_GUARD_CONFIG__'), true);
if (!is_array($ll_e2e_guard)
    || (int) ($ll_e2e_guard['expires'] ?? 0) < time()
    || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !is_string($_POST['ll_e2e_guard_token'] ?? null)
    || !hash_equals((string) ($ll_e2e_guard['token'] ?? ''), $_POST['ll_e2e_guard_token'])) {
    return;
}

// Verify installation before sending a mutating request that needs this guard.
if (($_POST['action'] ?? '') === 'll_tools_e2e_guard_probe') {
    header('Content-Type: application/json');
    echo json_encode(['ready' => true, 'action' => $ll_e2e_guard['action'], 'mode' => $ll_e2e_guard['mode']]);
    exit;
}
if (($_POST['action'] ?? '') !== ($ll_e2e_guard['action'] ?? null)) { return; }

if ($ll_e2e_guard['mode'] === 'registration-mail'
    && ($_POST['user_login'] ?? '') === $ll_e2e_guard['username']
    && ($_POST['user_email'] ?? '') === $ll_e2e_guard['email']) {
    add_filter('pre_wp_mail', static fn() => true, PHP_INT_MAX);
    // Mark only the account created by this exact signup so interrupted tests can prove ownership.
    if (preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', (string) ($ll_e2e_guard['fixtureToken'] ?? ''))) {
        $ll_e2e_signup = $ll_e2e_guard;
        add_action('user_register', static function ($user_id) use ($ll_e2e_signup): void {
            $user = get_userdata((int) $user_id);
            if ($user && $user->user_login === $ll_e2e_signup['username'] && $user->user_email === $ll_e2e_signup['email']) {
                update_user_meta((int) $user_id, '_ll_tools_e2e_teacher_fixture', $ll_e2e_signup['fixtureToken']);
            }
        }, PHP_INT_MAX);
    }
} elseif ($ll_e2e_guard['mode'] === 'offline-conflict') {
    $ll_e2e_conflict = static function (): void {
        wp_send_json_error([
            'code' => 'll_tools_e2e_offline_sync_conflict',
            'message' => 'Offline sync conflict from the E2E fixture. Retry is available.',
        ], 409);
    };
    add_action('wp_ajax_nopriv_ll_tools_offline_app_sync', $ll_e2e_conflict, PHP_INT_MIN);
    add_action('wp_ajax_ll_tools_offline_app_sync', $ll_e2e_conflict, PHP_INT_MIN);
}
