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

    public function test_a_child_with_a_direct_login_has_a_visible_parent_signin_in_every_age_range(): void
    {
        [$parent, $child] = $this->family();
        $returnTo = home_url('/?s=language');
        $this->go_to($returnTo);
        $this->browserSession($child);
        foreach (['0-4', '5-9', '10+'] as $age) {
            $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, $age));
            $markup = $this->profileActions($child);
            $this->assertTrue($markup->next_tag(['tag_name' => 'A', 'class_name' => 'll-family__return']), $age);
            $this->assertNotNull($markup->get_attribute('data-family-parent-signin'));
            $this->assertNull($markup->get_attribute('hidden'));
            $signin = $markup->get_attribute('href');
            $this->assertSame(wp_parse_url(wp_login_url(), PHP_URL_PATH), wp_parse_url($signin, PHP_URL_PATH));
            wp_parse_str(wp_parse_url($signin, PHP_URL_QUERY), $args);
            $this->assertSame('1', $args['ll_family_parent_signin']);
            $this->assertSame('login', $args['action']);
            $this->assertSame($returnTo, $args['redirect_to']);
            $this->assertArrayNotHasKey('reauth', $args);
        }
        $this->assertSame($child, wp_validate_auth_cookie($_COOKIE[LOGGED_IN_COOKIE], 'logged_in'));
    }

    public function test_parent_signin_from_a_missing_wordset_keeps_the_configured_login_path(): void
    {
        [, $child] = $this->family();
        $private = $this->privateWordset();
        $this->go_to(home_url('/' . $private->slug . '/?ll_family_parent_signin=1'));
        $this->browserSession($child);
        $hideFrom404 = static fn(): string => '#';
        $customLogin = static fn(string $url, string $path): string =>
            $path === 'wp-login.php' ? home_url('/hidden-sign-in/') : $url;
        add_filter('login_url', $hideFrom404);
        add_filter('site_url', $customLogin, 10, 2);
        try {
            $signin = ll_tools_family_parent_signin_url();
            $this->assertSame(wp_parse_url(home_url('/hidden-sign-in/'), PHP_URL_PATH), wp_parse_url($signin, PHP_URL_PATH));
            wp_parse_str(wp_parse_url($signin, PHP_URL_QUERY), $args);
            $this->assertSame('1', $args['ll_family_parent_signin']);
            $this->assertSame('login', $args['action']);
            $this->assertSame(home_url('/'), $args['redirect_to']);
        } finally {
            remove_filter('site_url', $customLogin);
            remove_filter('login_url', $hideFrom404);
        }
    }

    public function test_profile_switch_redirect_checks_the_receiving_profile_on_wordset_routes(): void
    {
        global $wp_rewrite;
        [$parent, $child] = $this->family();
        $private = $this->privateWordset();
        $public = wp_insert_term('Family Public Course', 'wordset', ['slug' => 'family-public-course']);
        $this->assertNotWPError($public);
        $this->browserSession($parent);

        foreach ([
            home_url('/' . $private->slug . '/'),
            home_url('/' . $private->slug . '/progress/?level=2'),
            add_query_arg(['ll_wordset_page' => $private->slug, 'll_wordset_view' => 'games'], home_url('/')),
            add_query_arg('wordset', $private->slug, home_url('/')),
        ] as $url) {
            $this->assertSame(home_url('/'), ll_tools_family_switch_redirect_url($url, $child));
            $this->assertSame(home_url('/'), ll_tools_family_switch_redirect_url($url, 0));
        }

        $public_url = home_url('/family-public-course/?level=2#lessons');
        $this->assertSame($public_url, ll_tools_family_switch_redirect_url($public_url, $child));
        $this->browserSession($child);
        $private_url = home_url('/' . $private->slug . '/');
        $this->assertSame($private_url, ll_tools_family_switch_redirect_url($private_url, $parent));

        $original_struct = $wp_rewrite->extra_permastructs['wordset'] ?? null;
        $original_permalink = $wp_rewrite->permalink_structure;
        $wp_rewrite->permalink_structure = '/study/%postname%/';
        $wp_rewrite->add_permastruct('wordset', 'study/wordsets/%wordset%', ['with_front' => false]);
        try {
            $archive = home_url('/study/wordsets/' . $private->slug . '/');
            $this->assertSame(home_url('/'), ll_tools_family_switch_redirect_url($archive, $child));
            $this->assertSame($archive, ll_tools_family_switch_redirect_url($archive, $parent));
        } finally {
            $wp_rewrite->permalink_structure = $original_permalink;
            if ($original_struct === null) {
                unset($wp_rewrite->extra_permastructs['wordset']);
            } else {
                $wp_rewrite->extra_permastructs['wordset'] = $original_struct;
            }
        }
    }

    public function test_menu_offers_credentials_when_a_previously_valid_parent_handoff_ends(): void
    {
        [$parent, $child] = $this->family();
        $parentToken = $this->browserSession($parent);
        $handoff = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->browserSession($child, $handoff['token']);
        $markup = $this->profileActions($child);
        $this->assertTrue($markup->next_tag(['tag_name' => 'BUTTON', 'class_name' => 'll-family__return']));
        $this->assertNull($markup->get_attribute('hidden'));
        $this->assertTrue($markup->next_tag('A'));
        $this->assertNotNull($markup->get_attribute('data-family-parent-signin'));
        $this->assertNotNull($markup->get_attribute('hidden'));

        WP_Session_Tokens::get_instance($parent)->destroy($parentToken);
        $markup = $this->profileActions($child);
        $this->assertTrue($markup->next_tag(['tag_name' => 'A', 'class_name' => 'll-family__return']));
        $this->assertNull($markup->get_attribute('hidden'));
        $this->assertSame($child, wp_validate_auth_cookie($_COOKIE[LOGGED_IN_COOKIE], 'logged_in'));
    }

    public function test_parent_signin_displays_the_login_form_without_ending_the_child_session(): void
    {
        [, $child] = $this->family();
        $childToken = $this->browserSession($child);
        $cookies = [
            AUTH_COOKIE => wp_generate_auth_cookie($child, $this->expires, 'auth', $childToken),
            SECURE_AUTH_COOKIE => wp_generate_auth_cookie($child, $this->expires, 'secure_auth', $childToken),
        ] + $_COOKIE;
        $originalGet = $_GET;
        try {
            $_COOKIE = $cookies;
            $_GET['ll_family_parent_signin'] = '1';
            $_SERVER['REQUEST_METHOD'] = 'GET';
            do_action('login_form_login');
            $this->assertFalse(wp_validate_auth_cookie('', 'auth'));
            $this->assertFalse(wp_validate_auth_cookie('', 'secure_auth'));
            $this->assertSame($child, wp_validate_auth_cookie('', 'logged_in'));
            $this->assertTrue(WP_Session_Tokens::get_instance($child)->verify($childToken));

            // A fresh, ordinary login request with the browser's cookies still sees the child.
            $_COOKIE = $cookies;
            unset($_GET['ll_family_parent_signin']);
            do_action('login_form_login');
            $this->assertSame($child, wp_validate_auth_cookie('', 'auth'));
            $this->assertSame($child, wp_validate_auth_cookie('', 'secure_auth'));
        } finally {
            $_GET = $originalGet;
        }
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
        $this->assertError('ll_family_avatar_invalid', $this->request($action, $data));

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
    public function test_child_handoff_preserves_the_parent_browser_choice_and_remaining_lifetime(bool $remember): void
    {
        [$parent, $child] = $this->family();
        $duration = (int) apply_filters('auth_cookie_expiration', ($remember ? 14 : 2) * DAY_IN_SECONDS, $parent, $remember);
        $this->expires = time() + $duration;
        $parentToken = $this->browserSession($parent);
        $issued = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
        $this->assertIsArray($issued);
        $session = WP_Session_Tokens::get_instance($child)->get($issued['token']);
        $this->assertSame($remember, ll_tools_family_switch_session_remembered($child, $session));
        $this->assertSame($this->expires, $session['expiration']);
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

    public function test_a_custom_long_session_only_login_keeps_the_two_day_child_limit(): void
    {
        [$parent, $child] = $this->family();
        $normalDuration = static fn($duration, $id, $remember) =>
            $id === $parent && !$remember ? 7 * DAY_IN_SECONDS : $duration;
        add_filter('auth_cookie_expiration', $normalDuration, 20, 3);
        try {
            $start = time();
            $this->expires = $start + 7 * DAY_IN_SECONDS;
            $this->browserSession($parent);
            $issued = $this->request('ll_tools_family_switch_to_child', ['child_id' => $child]);
            $this->assertIsArray($issued);
            $session = WP_Session_Tokens::get_instance($child)->get($issued['token']);
            $this->assertFalse(ll_tools_family_switch_session_remembered($child, $session));
            $this->assertGreaterThanOrEqual($start + 2 * DAY_IN_SECONDS, $session['expiration']);
            $this->assertLessThanOrEqual(time() + 2 * DAY_IN_SECONDS, $session['expiration']);
        } finally {
            remove_filter('auth_cookie_expiration', $normalDuration, 20);
        }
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

    public function test_child_settings_are_available_only_to_either_linked_parent_with_a_current_session(): void
    {
        [$parent, $child] = $this->family();
        [$other, $outsider] = $this->family();
        $secondParent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($secondParent, $child));
        $sibling = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $sibling));
        $this->assertTrue(ll_tools_family_assign_avatar($sibling));
        $siblingPicture = (string) get_user_meta($sibling, ll_tools_family_avatar_meta_key(), true);
        $year = ll_tools_family_current_year();
        $action = 'll_tools_family_set_child_birth_year';
        $nameAction = 'll_tools_family_set_child_display_name';
        $picturesAction = 'll_tools_family_get_child_avatar_settings';
        $data = ['child_id' => $child, 'birth_year' => (string) ($year - 4)];
        foreach ([$action, $nameAction, $picturesAction, 'll_tools_family_set_child_avatar'] as $ajax) {
            $this->assertNotFalse(has_action('wp_ajax_' . $ajax));
        }
        $this->browserSession($parent);
        $this->assertError('invalid_session', ll_tools_family_switch_request($action, $data, 'POST'));
        $this->assertError('invalid_method', ll_tools_family_switch_request($action, $data, 'GET'));
        $this->assertError('ll_family_child_settings_not_allowed', $this->request($action, ['child_id' => $outsider] + $data));
        $this->assertError('ll_family_invalid_birth_year', $this->request($action, ['birth_year' => [$year]] + $data));
        $this->assertError('ll_family_invalid_birth_year', $this->request($action, ['birth_year' => $year + 1] + $data));
        $this->assertError('ll_family_invalid_birth_year', $this->request($action, ['child_id' => $child]));
        $expected = ['childId' => $child, 'birthYear' => $year - 4, 'ageRange' => '0-4'];
        $this->assertSame($expected, $this->request($action, $data));
        $this->assertSame($expected, $this->request($action, $data));
        $this->assertSame(['childId' => $child, 'name' => "D'ara", 'initial' => 'D'],
            $this->request($nameAction, ['display_name' => " D'ara "] + $data));
        $this->assertSame("D'ara", get_userdata($child)->display_name);
        $this->assertError('ll_family_child_name', $this->request($nameAction, ['display_name' => '<b></b>'] + $data));
        $this->browserSession($other);
        foreach ([$action, $nameAction, $picturesAction, 'll_tools_family_set_child_avatar'] as $ajax) {
            $this->assertError('ll_family_child_settings_not_allowed', $this->request($ajax,
                $data + ['parent_id' => $parent, 'display_name' => 'Someone else', 'avatar' => 'default']));
        }
        $this->browserSession($child);
        $this->assertError('ll_family_child_settings_not_allowed', $this->request($action, $data));
        $this->assertTrue(ll_tools_is_young_child_profile());
        ob_start();
        ll_tools_family_render_profile_actions(ll_tools_family_profile_menu_context(get_userdata($child)));
        $this->assertStringNotContainsString('name="birth_year"', ob_get_clean());
        $this->browserSession($secondParent);
        ob_start();
        ll_tools_family_render_profile_actions(ll_tools_family_profile_menu_context(get_userdata($secondParent)));
        $form = ob_get_clean();
        $this->assertStringContainsString('data-family-child-settings="' . $child . '"', $form);
        $this->assertStringContainsString('name="birth_year"', $form);
        $this->assertStringContainsString('value="' . ($year - 4) . '"', $form);
        $this->assertStringNotContainsString('name="age_range"', $form);
        $pictures = $this->request($picturesAction, $data);
        $this->assertNotWPError($pictures);
        $this->assertError('ll_family_avatar_taken', $this->request('ll_tools_family_set_child_avatar',
            ['avatar' => $siblingPicture] + $data));
        $available = array_values(array_filter($pictures['choices'], static fn(array $choice): bool => $choice['available']));
        $this->assertNotEmpty($available);
        $chosen = $available[0]['value'];
        $this->assertNotWPError($this->request('ll_tools_family_set_child_avatar', ['avatar' => $chosen] + $data));
        $this->assertSame($chosen, get_user_meta($child, ll_tools_family_avatar_meta_key(), true));
        $this->assertSame(['childId' => $child, 'birthYear' => $year - 5, 'ageRange' => '5-9'],
            $this->request($action, ['birth_year' => $year - 5] + $data));
        $this->assertTrue(ll_tools_is_middle_child_profile($child));
        $this->assertSame(['childId' => $child, 'birthYear' => $year - 10, 'ageRange' => '10+'],
            $this->request($action, ['birth_year' => $year - 10] + $data));
        $this->assertFalse(ll_tools_is_young_child_profile($child));
        $this->assertFalse(ll_tools_is_middle_child_profile($child));
        update_user_meta($child, ll_tools_family_age_range_meta_key(), '5-9');
        $this->assertSame('10+', ll_tools_child_profile_age_range($child));
        $this->assertSame(['childId' => $child, 'birthYear' => null, 'ageRange' => '5-9'],
            $this->request($action, ['birth_year' => ''] + $data));
        $this->assertFalse(metadata_exists('user', $child, ll_tools_family_birth_year_meta_key()));
    }

    private function family(): array
    {
        $parent = self::factory()->user->create(['role' => 'administrator']);
        ll_tools_register_or_refresh_learner_role();
        $child = self::factory()->user->create(['role' => 'll_tools_learner']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        return [$parent, $child];
    }

    private function privateWordset(): WP_Term
    {
        $result = wp_insert_term('Family Private Course', 'wordset', ['slug' => 'family-private-course']);
        $this->assertNotWPError($result);
        update_term_meta($result['term_id'], LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $term = get_term($result['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $term);
        return $term;
    }

    private function profileActions(int $userId): WP_HTML_Tag_Processor
    {
        ob_start();
        try {
            ll_tools_family_render_profile_actions(ll_tools_family_profile_menu_context(get_userdata($userId)));
            return new WP_HTML_Tag_Processor(ob_get_contents());
        } finally {
            ob_end_clean();
        }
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
