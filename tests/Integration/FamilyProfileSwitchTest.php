<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

final class FamilyProfileSwitchTest extends LL_Tools_TestCase
{
    private array $originalCookies;
    private ?string $originalMethod;
    private int $expires;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCookies = $_COOKIE;
        $this->originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->expires = time() + HOUR_IN_SECONDS;
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        if ($this->originalMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->originalMethod;
        }
        parent::tearDown();
    }

    public function test_parent_return_retries_until_the_original_parent_session_confirms(): void
    {
        [$parent, $child] = $this->family();
        $otherParent = self::factory()->user->create(['role' => 'administrator']);
        $otherChild = self::factory()->user->create(['role' => 'subscriber']);
        $parentSessions = WP_Session_Tokens::get_instance($parent);
        $parentToken = $this->browserSession($parent);
        $original = $parentSessions->get($parentToken);
        $parentNonce = wp_create_nonce('ll_tools_family_switch');

        $this->assertError('invalid_method', ll_tools_family_switch_request(
            'll_tools_family_switch_to_child', ['_ajax_nonce' => $parentNonce, 'child_id' => $child], 'GET'
        ));
        $this->assertError('invalid_session', ll_tools_family_switch_request(
            'll_tools_family_switch_to_child', ['child_id' => $child], 'POST'
        ));
        $this->assertError('switch_unavailable', $this->request('ll_tools_family_switch_to_child', ['child_id' => $otherChild]));

        $switch = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertIsArray($switch);
        $this->assertSame($child, $switch['user_id']);
        $this->assertSame($original, $parentSessions->get($parentToken));
        $childSessions = WP_Session_Tokens::get_instance($child);
        $childSession = $childSessions->get($switch['token']);
        $this->assertSame($this->expires, $childSession['expiration']);
        $this->assertStringNotContainsString($parentToken, wp_json_encode($childSession));
        $this->browserSession($child, $switch['token']);
        $this->assertSame([
            'canReturn' => true, 'requiresPin' => false, 'hasPin' => false, 'parentId' => $parent,
        ], ll_tools_family_switch_state());
        $this->assertError('invalid_session', ll_tools_family_switch_request(
            'll_tools_family_switch_to_parent', ['_ajax_nonce' => $parentNonce], 'POST'
        ));
        $restored = $this->request('ll_tools_family_switch_to_parent', ['parent_id' => $otherParent]);
        $this->assertIsArray($restored);
        $this->assertSame($parent, $restored['user_id']);
        $this->assertSame($parentToken, $restored['token']);
        $this->assertSame($this->expires, $parentSessions->get($restored['token'])['expiration']);
        $this->assertCount(1, $parentSessions->get_all());
        $this->assertTrue($childSessions->verify($switch['token']));

        // Simulate an interrupted return response. The original child cookie can still retry.
        $this->assertSame($child, wp_validate_auth_cookie($_COOKIE[LOGGED_IN_COOKIE], 'logged_in'));
        $this->assertSame($restored, $this->request('ll_tools_family_switch_to_parent'));
        $receipt = ll_tools_family_switch_return_receipt($parent, $parentToken, $child, $switch['token']);
        $this->assertNotSame('', $receipt);
        $this->assertStringNotContainsString($parentToken, $receipt);
        $this->assertStringNotContainsString($switch['token'], $receipt);

        // Another session of the same account cannot finish this browser’s transfer.
        $otherToken = $this->browserSession($parent);
        $this->assertWPError(ll_tools_family_switch_finish_return($receipt, $parent, $otherToken));
        $this->assertTrue($childSessions->verify($switch['token']));
        $this->browserSession($parent, $parentToken);
        $this->assertIsArray(ll_tools_family_switch_finish_return($receipt, $parent, $parentToken));
        $this->assertFalse($childSessions->verify($switch['token']));
        $this->assertIsArray(ll_tools_family_switch_finish_return($receipt, $parent, $parentToken));
        $this->assertTrue($parentSessions->verify($parentToken));
        $this->assertTrue($parentSessions->verify($otherToken));
        $this->assertError('switch_unavailable', ll_tools_family_switch_return($child, $switch['token'], ''));
    }

    public function test_direct_login_context_copy_and_parent_revocation_cannot_restore(): void
    {
        [$parent, $child] = $this->family();
        $parentToken = $this->browserSession($parent);
        $issued = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertIsArray($issued);
        $directToken = $this->browserSession($child);
        $this->assertFalse(ll_tools_family_switch_state()['canReturn']);
        $this->assertError('switch_unavailable', $this->request('ll_tools_family_switch_to_parent', ['parent_id' => $parent]));

        $childSessions = WP_Session_Tokens::get_instance($child);
        $direct = $childSessions->get($directToken);
        $direct[LL_TOOLS_FAMILY_SWITCH_CONTEXT] = $childSessions->get($issued['token'])[LL_TOOLS_FAMILY_SWITCH_CONTEXT];
        $childSessions->update($directToken, $direct);
        $this->assertError('switch_unavailable', $this->request('ll_tools_family_switch_to_parent'));

        $parentSessions = WP_Session_Tokens::get_instance($parent);
        $receipt = ll_tools_family_switch_return_receipt($parent, $parentToken, $child, $issued['token']);
        $otherParentToken = $parentSessions->create($this->expires);
        $parentSessions->destroy($parentToken);
        $this->browserSession($child, $issued['token']);
        $this->assertFalse(ll_tools_family_switch_state()['canReturn']);
        $this->assertError('switch_unavailable', $this->request('ll_tools_family_switch_to_parent'));
        $this->assertError('switch_unavailable', ll_tools_family_switch_finish_return($receipt, $parent, $parentToken));
        $this->assertTrue($childSessions->verify($issued['token']));
        $this->assertTrue($parentSessions->verify($otherParentToken));
    }

    public function test_two_parents_using_the_same_child_restore_their_own_sessions(): void
    {
        [$firstParent, $child] = $this->family();
        $secondParent = self::factory()->user->create(['role' => 'editor']);
        $this->assertTrue(ll_tools_family_link_child($secondParent, $child));
        $firstParentToken = $this->browserSession($firstParent);
        $first = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertIsArray($first);
        $secondParentToken = $this->browserSession($secondParent);
        $second = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertIsArray($second);
        $this->assertNotSame($first['token'], $second['token']);

        $this->browserSession($child, $first['token']);
        $this->assertSame($firstParent, ll_tools_family_switch_state()['parentId']);
        $this->assertSame(
            ['user_id' => $firstParent, 'token' => $firstParentToken],
            $this->request('ll_tools_family_switch_to_parent', ['parent_id' => $secondParent])
        );
        $this->browserSession($child, $second['token']);
        $this->assertSame($secondParent, ll_tools_family_switch_state()['parentId']);
        $this->assertSame(
            ['user_id' => $secondParent, 'token' => $secondParentToken],
            $this->request('ll_tools_family_switch_to_parent', ['parent_id' => $firstParent])
        );
    }

    public function test_parent_password_child_role_and_relationship_changes_revoke_live_handoffs(): void
    {
        [$parent, $child] = $this->family();
        $this->browserSession($parent);
        $issued = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertIsArray($issued);
        $this->browserSession($child, $issued['token']);
        $user = get_userdata($child);
        $user->set_role('editor');
        $this->assertError('switch_unavailable', $this->request('ll_tools_family_switch_to_parent'));
        $user->set_role('subscriber');
        $this->assertTrue(ll_tools_family_switch_state()['canReturn']);

        delete_user_meta($child, ll_tools_family_parent_meta_key(), $parent);
        $this->assertError('switch_unavailable', $this->request('ll_tools_family_switch_to_parent'));
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertTrue(ll_tools_family_switch_state()['canReturn']);

        wp_set_password(wp_generate_password(32), $parent);
        $this->assertError('switch_unavailable', $this->request('ll_tools_family_switch_to_parent'));
    }

    public function test_avatar_request_only_changes_the_authenticated_child_and_requires_a_current_nonce(): void
    {
        [$parent, $child] = $this->family();
        $sibling = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $sibling));
        delete_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION);
        [$original, $other, $available] = LL_TOOLS_FAMILY_ANIMAL_SYMBOLS;
        $key = ll_tools_family_avatar_meta_key();
        update_user_meta($child, $key, $original);
        update_user_meta($sibling, $key, $other);
        $action = 'll_tools_family_change_avatar';
        $this->assertNotFalse(has_action('wp_ajax_' . $action));
        $this->browserSession($parent);
        $parentNonce = wp_create_nonce('ll_tools_family_switch');
        $choice = array_column(ll_tools_family_avatar_choices($child), 'value', 'symbol')[$available];
        $data = ['avatar' => $choice, 'child_id' => $sibling, 'user_id' => $sibling];
        $this->assertError('ll_family_avatar_not_allowed', $this->request($action, $data));

        $this->browserSession($child);
        $this->assertError('invalid_session', ll_tools_family_switch_request($action, $data, 'POST'));
        $this->assertError('invalid_session', $this->request($action, $data + ['_ajax_nonce' => $parentNonce]));
        $this->assertError('invalid_method', ll_tools_family_switch_request($action, $data, 'GET'));
        $this->assertError('ll_family_avatar_invalid', $this->request($action, ['avatar' => [$choice]]));
        $this->assertSame($original, get_user_meta($child, $key, true));
        $this->assertSame($other, get_user_meta($sibling, $key, true));

        $picked = $this->request($action, $data);
        $this->assertIsArray($picked);
        $this->assertSame(['url' => '', 'symbol' => $available], $picked['avatar']);
        $this->assertSame($available, get_user_meta($child, $key, true));
        $this->assertSame($other, get_user_meta($sibling, $key, true));
        $this->assertSame('', get_user_meta($parent, $key, true));
    }

    public function test_pin_changes_apply_to_active_handoffs_and_guesses_share_the_parent_limit(): void
    {
        [$parent, $child] = $this->family();
        $sibling = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $sibling));
        $parentToken = $this->browserSession($parent);
        $first = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $second = $this->request('ll_tools_family_switch_to_child', ['child_id' => $sibling]);
        $this->assertIsArray($first);
        $this->assertIsArray($second);
        $this->assertError('invalid_pin', $this->request('ll_tools_family_set_switch_pin', ['pin' => '42']));
        $this->assertSame(['requiresPin' => true], $this->request('ll_tools_family_set_switch_pin', ['pin' => '0042']));
        $this->assertNotSame('0042', ll_tools_family_switch_get_pin($parent));
        $this->assertTrue(ll_tools_family_switch_state()['hasPin']);

        $this->browserSession($child, $first['token']);
        $this->assertTrue(ll_tools_family_switch_state()['requiresPin']);
        $this->assertError('pin_required', $this->request('ll_tools_family_switch_to_parent'));
        $this->assertError('switch_unavailable', $this->request('ll_tools_family_set_switch_pin', ['pin' => '', 'parent_id' => $parent]));

        for ($index = 0; $index < LL_TOOLS_FAMILY_SWITCH_PIN_ATTEMPTS; $index++) {
            $active = $index % 2 === 0 ? $first : $second;
            $this->browserSession($active['user_id'], $active['token']);
            $this->assertError('wrong_pin', $this->request('ll_tools_family_switch_to_parent', ['pin' => '9999']));
        }
        $this->browserSession($sibling, $second['token']);
        $this->assertError('rate_limited', $this->request('ll_tools_family_switch_to_parent', ['pin' => '0042']));

        $this->browserSession($parent, $parentToken);
        $this->assertSame(['requiresPin' => false], $this->request('ll_tools_family_set_switch_pin', ['pin' => '']));
        $this->browserSession($sibling, $second['token']);
        $this->assertFalse(ll_tools_family_switch_state()['requiresPin']);
        $restored = $this->request('ll_tools_family_switch_to_parent');
        $this->assertIsArray($restored);
        $this->assertSame($parent, $restored['user_id']);
    }

    public function test_correct_pin_restores_and_redirects_stay_on_the_site(): void
    {
        [$parent, $child] = $this->family();
        $this->browserSession($parent);
        $this->assertSame(['requiresPin' => true], $this->request('ll_tools_family_set_switch_pin', ['pin' => '0086']));
        $switch = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertIsArray($switch);
        $this->browserSession($child, $switch['token']);
        $this->assertError('wrong_pin', $this->request('ll_tools_family_switch_to_parent', ['pin' => '0087']));
        $restored = $this->request('ll_tools_family_switch_to_parent', ['pin' => '0086']);
        $this->assertIsArray($restored);
        $this->assertSame($parent, $restored['user_id']);
        $this->assertSame(home_url('/'), ll_tools_family_switch_redirect_url(''));
        $this->assertSame(home_url('/'), ll_tools_family_switch_redirect_url('https://other.example/path'));
        $this->assertSame(home_url('/'), ll_tools_family_switch_redirect_url('//other.example/path'));
        $this->assertSame(home_url('/'), ll_tools_family_switch_redirect_url('javascript:alert(1)'));
        $public = home_url('/learn/?level=1#lessons');
        $this->assertSame($public, ll_tools_family_switch_redirect_url($public));
    }

    public static function parentBrowserCookieDurations(): array
    {
        return ['session-only' => [false], 'remembered' => [true]];
    }

    #[DataProvider('parentBrowserCookieDurations')]
    public function test_child_handoff_preserves_browser_persistence_and_caps_the_child_session(bool $remember): void
    {
        [$parent, $child] = $this->family();
        $duration = (int) apply_filters('auth_cookie_expiration', ($remember ? 14 : 2) * DAY_IN_SECONDS, $parent, $remember);
        $this->expires = time() + $duration;
        $parentToken = $this->browserSession($parent);
        $issued = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertIsArray($issued);
        $session = WP_Session_Tokens::get_instance($child)->get($issued['token']);
        $this->assertSame($remember, ll_tools_family_switch_session_remembered($child, $session));
        $this->assertLessThanOrEqual(min($this->expires, time() + 2 * DAY_IN_SECONDS), $session['expiration']);
        $this->assertGreaterThan(time(), $session['expiration']);

        $blocked = $this->blockedSwitch('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertSame(0, $blocked['clears']);
        if ($blocked['cookie']) {
            $cookie = $blocked['cookie'];
            $this->assertSame($remember ? $cookie['expiration'] + 12 * HOUR_IN_SECONDS : 0, $cookie['expire']);
        }
        $this->assertCount(1, WP_Session_Tokens::get_instance($child)->get_all());
        $this->assertSame($parentToken, ll_tools_family_switch_browser_token($parent));
        if (!headers_sent()) {
            $clears = did_action('clear_auth_cookie');
            $this->assertTrue(ll_tools_family_switch_issue_auth_cookie($child, $issued['token'], false));
            $this->assertSame($clears + 1, did_action('clear_auth_cookie'));
        }
    }

    #[DataProvider('parentBrowserCookieDurations')]
    public function test_blocked_parent_cookie_leaves_the_child_session_available_for_retry(bool $remember): void
    {
        [$parent, $child] = $this->family();
        $now = time();
        $originalDuration = (int) apply_filters('auth_cookie_expiration',
            ($remember ? 14 : 2) * DAY_IN_SECONDS, $parent, $remember);
        $this->expires = $now + $originalDuration - HOUR_IN_SECONDS;
        $parentToken = $this->browserSession($parent);
        $parentSessions = WP_Session_Tokens::get_instance($parent);
        $original = $parentSessions->get($parentToken);
        $original['login'] = $now - HOUR_IN_SECONDS;
        $parentSessions->update($parentToken, $original);
        $switch = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertIsArray($switch);
        $this->browserSession($child, $switch['token']);
        $blocked = $this->blockedSwitch('ll_tools_family_switch_to_parent');
        $this->assertSame(0, $blocked['clears']);
        $this->assertStringNotContainsString($parentToken, $blocked['response']);
        if ($blocked['cookie']) {
            $cookie = $blocked['cookie'];
            $this->assertSame($parent, wp_validate_auth_cookie($cookie['value'], 'logged_in'));
            $this->assertSame($parentToken, wp_parse_auth_cookie($cookie['value'], 'logged_in')['token']);
            // Core and the expiration filter can read the clock on either side of a second boundary.
            $this->assertLessThanOrEqual($this->expires, $cookie['expiration']);
            $this->assertGreaterThanOrEqual($this->expires - 1, $cookie['expiration']);
            $this->assertSame($remember ? $cookie['expiration'] + 12 * HOUR_IN_SECONDS : 0, $cookie['expire']);
        }
        $this->assertSame($original, $parentSessions->get($parentToken));
        $this->assertSame($child, wp_validate_auth_cookie($_COOKIE[LOGGED_IN_COOKIE], 'logged_in'));
        $this->assertSame(['user_id' => $parent, 'token' => $parentToken], $this->request('ll_tools_family_switch_to_parent'));
    }

    private function blockedSwitch(string $action, array $data = []): array
    {
        $previousPost = $_POST;
        $_POST = $data + ['_ajax_nonce' => wp_create_nonce('ll_tools_family_switch'), 'redirect_to' => home_url('/learn/')];
        $cookie = [];
        $capture = static function (string $current, int $expire, int $expiration) use (&$cookie): void {
            $cookie = ['value' => $current, 'expire' => $expire, 'expiration' => $expiration];
        };
        $interceptDie = static function (): callable {
            return static function (): void {
                throw new RuntimeException('family-ajax-complete');
            };
        };
        add_action('set_logged_in_cookie', $capture, 10, 3);
        add_filter('send_auth_cookies', '__return_false');
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $interceptDie);
        ob_start();
        $headersAlreadySent = headers_sent();
        $initialClears = did_action('clear_auth_cookie');
        try {
            do_action('wp_ajax_' . $action);
            $this->fail('Expected the JSON response to end the AJAX request.');
        } catch (RuntimeException $error) {
            $this->assertSame('family-ajax-complete', $error->getMessage());
        } finally {
            $response = ob_get_clean();
            remove_action('set_logged_in_cookie', $capture);
            remove_filter('send_auth_cookies', '__return_false');
            remove_filter('wp_doing_ajax', '__return_true');
            remove_filter('wp_die_ajax_handler', $interceptDie);
            $_POST = $previousPost;
        }
        $decoded = json_decode($response, true);
        $this->assertFalse($decoded['success']);
        $this->assertSame('switch_busy', $decoded['data']['code']);
        // WP’s CLI test bootstrap can write to stdout before this test has a chance to start buffering.
        $this->assertSame(!$headersAlreadySent, !empty($cookie));
        return ['response' => $response, 'cookie' => $cookie, 'clears' => did_action('clear_auth_cookie') - $initialClears];
    }

    public function test_age_settings_are_available_only_to_either_linked_parent_with_a_current_session(): void
    {
        [$parent, $child] = $this->family();
        [$other, $outsider] = $this->family();
        $secondParent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($secondParent, $child));
        $action = 'll_tools_family_set_child_age_range';
        $data = ['child_id' => $child, 'age_range' => '0-4'];
        $this->assertNotFalse(has_action('wp_ajax_' . $action));
        $this->browserSession($parent);
        $this->assertError('invalid_session', ll_tools_family_switch_request($action, $data, 'POST'));
        $this->assertError('invalid_method', ll_tools_family_switch_request($action, $data, 'GET'));
        $this->assertError('ll_family_age_not_allowed', $this->request($action, ['child_id' => $outsider] + $data));
        $this->assertError('ll_family_invalid_age_range', $this->request($action, ['age_range' => ['5+']] + $data));
        $this->assertSame(['childId' => $child, 'ageRange' => '0-4'], $this->request($action, $data));
        $this->assertSame(['childId' => $child, 'ageRange' => '0-4'], $this->request($action, $data));
        $this->browserSession($other);
        $this->assertError('ll_family_age_not_allowed', $this->request($action, $data + ['parent_id' => $parent]));
        $this->browserSession($child);
        $this->assertError('ll_family_age_not_allowed', $this->request($action, ['age_range' => '5+', 'parent_id' => $parent] + $data));
        $this->assertTrue(ll_tools_is_young_child_profile());
        ob_start();
        ll_tools_family_render_profile_actions(ll_tools_family_profile_menu_context(get_userdata($child)));
        $this->assertStringNotContainsString('name="age_range"', ob_get_clean());
        $this->browserSession($secondParent);
        ob_start();
        ll_tools_family_render_profile_actions(ll_tools_family_profile_menu_context(get_userdata($secondParent)));
        $form = ob_get_clean();
        $this->assertStringContainsString('data-family-age-child="' . $child . '"', $form);
        $this->assertStringContainsString('value="5-9"', $form);
        $this->assertStringContainsString('value="10+"', $form);
        $this->assertStringNotContainsString('value="5+"', $form);
        $this->assertSame(['childId' => $child, 'ageRange' => '5-9'], $this->request($action, ['age_range' => '5-9'] + $data));
        $this->assertTrue(ll_tools_is_middle_child_profile($child));
        $this->assertSame(['childId' => $child, 'ageRange' => '10+'], $this->request($action, ['age_range' => '10+'] + $data));
        $this->assertFalse(ll_tools_is_young_child_profile($child));
        $this->assertFalse(ll_tools_is_middle_child_profile($child));
    }

    private function family(): array
    {
        $parent = self::factory()->user->create(['role' => 'administrator']);
        ll_tools_register_or_refresh_learner_role();
        $child = self::factory()->user->create(['role' => 'll_tools_learner']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        return [$parent, $child];
    }

    private function browserSession(int $userId, string $token = ''): string
    {
        wp_set_current_user($userId);
        $token = $token !== '' ? $token : WP_Session_Tokens::get_instance($userId)->create($this->expires);
        $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($userId, $this->expires, 'logged_in', $token);
        return $token;
    }

    private function request(string $action, array $data = []): array|WP_Error
    {
        return ll_tools_family_switch_request($action, $data + ['_ajax_nonce' => wp_create_nonce('ll_tools_family_switch')], 'POST');
    }

    private function assertError(string $code, $result): void
    {
        $this->assertWPError($result);
        $this->assertSame($code, $result->get_error_code());
    }
}
