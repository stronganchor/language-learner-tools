<?php
declare(strict_types=1);

final class LoginWindowRegistrationTest extends LL_Tools_TestCase
{
    /** @var array<string,mixed> */
    private $getBackup = [];

    /** @var array<string,mixed> */
    private $postBackup = [];

    /** @var array<string,mixed> */
    private $requestBackup = [];

    /** @var array<string,mixed> */
    private $serverBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getBackup = $_GET;
        $this->postBackup = $_POST;
        $this->requestBackup = $_REQUEST;
        $this->serverBackup = $_SERVER;
        unset($_GET[LL_TOOLS_RECORDER_INVITE_QUERY_ARG], $_POST[LL_TOOLS_RECORDER_INVITE_QUERY_ARG], $_REQUEST[LL_TOOLS_RECORDER_INVITE_QUERY_ARG]);
        unset($GLOBALS['ll_tools_recorder_invite_request_context']);
    }

    protected function tearDown(): void
    {
        $_GET = $this->getBackup;
        $_POST = $this->postBackup;
        $_REQUEST = $this->requestBackup;
        $_SERVER = $this->serverBackup;
        unset($GLOBALS['ll_tools_recorder_invite_request_context']);
        parent::tearDown();
    }

    public function test_registration_setting_defaults_to_enabled(): void
    {
        delete_option('ll_allow_learner_self_registration');

        $this->assertTrue(ll_tools_is_learner_self_registration_enabled());
    }

    public function test_generated_registration_password_visibility_defaults_to_enabled(): void
    {
        delete_option('ll_show_generated_registration_password');

        $this->assertTrue(ll_tools_is_generated_registration_password_visible());
    }

    public function test_registration_admin_notification_setting_defaults_to_enabled(): void
    {
        delete_option('ll_tools_send_registration_admin_email');

        $this->assertTrue(ll_tools_is_registration_admin_notification_enabled());
    }

    public function test_registration_setting_can_disable_frontend_signup(): void
    {
        update_option('ll_allow_learner_self_registration', 0);

        $this->assertFalse(ll_tools_is_learner_self_registration_enabled());
    }

    public function test_registration_setting_syncs_wordpress_registration_when_enabled(): void
    {
        update_option('users_can_register', 0);

        update_option('ll_allow_learner_self_registration', 1);

        $this->assertSame(1, (int) get_option('users_can_register', 0));
    }

    public function test_registration_setting_syncs_wordpress_registration_when_disabled(): void
    {
        update_option('users_can_register', 1);

        update_option('ll_allow_learner_self_registration', 0);

        $this->assertSame(0, (int) get_option('users_can_register', 1));
    }

    public function test_admin_notification_recipient_falls_back_to_site_admin_email(): void
    {
        delete_option('ll_tools_recording_notification_email');
        update_option('admin_email', 'site-admin@example.net');

        $this->assertSame('site-admin@example.net', ll_tools_get_admin_notification_recipient());
    }

    public function test_registration_admin_notification_filter_can_disable_core_admin_email(): void
    {
        update_option('ll_tools_send_registration_admin_email', 0);
        $user_id = self::factory()->user->create([
            'user_login' => 'notifyoff',
            'user_email' => 'notifyoff@example.org',
        ]);
        $user = get_userdata($user_id);

        $this->assertInstanceOf(WP_User::class, $user);
        $this->assertFalse(apply_filters('wp_send_new_user_notification_to_admin', true, $user));
    }

    public function test_registration_admin_notification_email_filter_uses_shared_recipient_and_site_domain_sender(): void
    {
        update_option('ll_tools_send_registration_admin_email', 1);
        update_option('ll_tools_recording_notification_email', 'alerts@example.net');
        update_option('blogname', 'Starter English');

        $user_id = self::factory()->user->create([
            'user_login' => 'notifyheaders',
            'user_email' => 'notifyheaders@example.org',
        ]);
        $user = get_userdata($user_id);

        $email = apply_filters('wp_new_user_notification_email_admin', [
            'to' => 'placeholder@example.com',
            'subject' => '[%s] New User Registration',
            'message' => 'Placeholder',
            'headers' => '',
        ], $user, 'Starter English');

        $this->assertSame('alerts@example.net', $email['to']);
        $this->assertStringContainsString(
            'From: Starter English <wordpress@example.org>',
            $this->normalizeMailHeaders($email['headers'])
        );
    }

    public function test_custom_registration_helper_sends_admin_notification_when_enabled(): void
    {
        update_option('ll_tools_send_registration_admin_email', 1);
        update_option('ll_tools_recording_notification_email', 'alerts@example.net');
        update_option('blogname', 'Starter English');

        $user_id = self::factory()->user->create([
            'user_login' => 'newlearner',
            'user_email' => 'newlearner@example.org',
        ]);

        $captured = [];
        $mail_filter = static function ($pre, $atts) use (&$captured) {
            $captured[] = $atts;
            return true;
        };
        add_filter('pre_wp_mail', $mail_filter, 10, 2);

        try {
            $this->assertTrue(ll_tools_maybe_send_registration_admin_notification($user_id));
        } finally {
            remove_filter('pre_wp_mail', $mail_filter, 10);
        }

        $this->assertCount(1, $captured);
        $mail = $captured[0];

        $this->assertSame('alerts@example.net', $mail['to']);
        $this->assertStringContainsString('New User Registration', (string) $mail['subject']);
        $this->assertStringContainsString('newlearner', (string) $mail['message']);
        $this->assertStringContainsString('newlearner@example.org', (string) $mail['message']);
        $this->assertStringContainsString(
            'From: Starter English <wordpress@example.org>',
            $this->normalizeMailHeaders($mail['headers'])
        );
    }

    public function test_custom_registration_helper_skips_admin_notification_when_disabled(): void
    {
        update_option('ll_tools_send_registration_admin_email', 0);

        $user_id = self::factory()->user->create([
            'user_login' => 'skipnotify',
            'user_email' => 'skipnotify@example.org',
        ]);

        $captured = [];
        $mail_filter = static function ($pre, $atts) use (&$captured) {
            $captured[] = $atts;
            return true;
        };
        add_filter('pre_wp_mail', $mail_filter, 10, 2);

        try {
            $this->assertFalse(ll_tools_maybe_send_registration_admin_notification($user_id));
        } finally {
            remove_filter('pre_wp_mail', $mail_filter, 10);
        }

        $this->assertSame([], $captured);
    }

    public function test_login_window_renders_custom_auth_forms_when_enabled(): void
    {
        update_option('ll_allow_learner_self_registration', 1);
        update_option('ll_show_generated_registration_password', 1);
        update_option('users_can_register', 1);

        $markup = ll_tools_render_login_window([
            'show_registration' => true,
            'show_lost_password' => false,
        ]);

        $this->assertStringContainsString('name="log"', $markup);
        $this->assertStringContainsString('name="pwd"', $markup);
        $this->assertSame(2, substr_count($markup, 'name="rememberme"'));
        $this->assertSame(2, substr_count($markup, 'Keep me signed in'));
        $this->assertStringContainsString('name="user_email"', $markup);
        $this->assertStringContainsString('name="user_login"', $markup);
        $this->assertStringContainsString('name="user_pass"', $markup);
        $this->assertStringContainsString('id="ll-tools-register-remember-', $markup);
        $this->assertStringContainsString('data-ll-auth-layout="toggle"', $markup);
        $this->assertStringContainsString('data-ll-auth-mode="login"', $markup);
        $this->assertStringContainsString('data-ll-auth-toggle="1"', $markup);
        $this->assertStringContainsString('Create account', $markup);
        $this->assertStringContainsString('data-ll-register-email="1"', $markup);
        $this->assertStringContainsString('data-ll-register-password="1"', $markup);
        $this->assertStringContainsString('data-ll-register-password-toggle="1"', $markup);
        $this->assertStringContainsString('ll_tools_register_math_answer', $markup);
        $this->assertStringNotContainsString('ll-tools-login-window__register-message', $markup);
        $this->assertStringNotContainsString('ll-tools-login-window__divider', $markup);
        $this->assertMatchesRegularExpression('/type="text"\s+id="ll-tools-register-password-[^"]+"\s+name="user_pass"[\s\S]*?autocomplete="new-password"/', $markup);
        $this->assertMatchesRegularExpression('/>\s*[1-5] \+ [1-5] =\s*<\/label>/', $markup);
        $this->assertStringContainsString('action="http://example.org/wp-admin/admin-post.php"', $markup);
        $this->assertStringContainsString('width="20"', $markup);
        $this->assertStringContainsString('height="20"', $markup);
        $this->assertStringNotContainsString('wp-login.php', $markup);
        $this->assertStringNotContainsString('We suggest a username', $markup);
        $this->assertStringNotContainsString('A strong password', $markup);
    }

    public function test_login_window_can_mask_generated_registration_password_by_default(): void
    {
        update_option('ll_allow_learner_self_registration', 1);
        update_option('ll_show_generated_registration_password', 0);
        update_option('users_can_register', 1);

        $markup = ll_tools_render_login_window([
            'show_registration' => true,
            'show_lost_password' => false,
        ]);

        $this->assertMatchesRegularExpression('/type="password"\s+id="ll-tools-register-password-[^"]+"\s+name="user_pass"[\s\S]*?data-ll-register-password="1"/', $markup);
        $this->assertStringContainsString('data-ll-register-password-toggle="1"', $markup);
        $this->assertStringContainsString('ll-tools-login-window__password-toggle-icon--show', $markup);
        $this->assertStringContainsString('ll-tools-login-window__password-toggle-icon--hide', $markup);
        $this->assertStringContainsString('data-password-visible="0"', $markup);
        $this->assertStringContainsString('aria-label="Show"', $markup);
    }

    public function test_login_window_hides_registration_form_when_disabled(): void
    {
        update_option('ll_allow_learner_self_registration', 0);
        update_option('users_can_register', 1);

        $markup = ll_tools_render_login_window([
            'show_registration' => true,
            'show_lost_password' => false,
        ]);

        $this->assertStringNotContainsString('name="user_email"', $markup);
        $this->assertStringContainsString('New account registration is currently disabled.', $markup);
        $this->assertStringNotContainsString('data-ll-auth-toggle="1"', $markup);
    }

    public function test_registration_availability_requires_wordpress_user_registration(): void
    {
        update_option('ll_allow_learner_self_registration', 1);
        update_option('users_can_register', 0);

        $this->assertFalse(ll_tools_is_wordpress_user_registration_enabled());
        $this->assertFalse(ll_tools_is_learner_self_registration_available());

        update_option('users_can_register', 1);

        $this->assertTrue(ll_tools_is_wordpress_user_registration_enabled());
        $this->assertTrue(ll_tools_is_learner_self_registration_available());
    }

    public function test_login_window_hides_registration_form_when_wordpress_registration_is_disabled(): void
    {
        update_option('ll_allow_learner_self_registration', 1);
        update_option('users_can_register', 0);

        $markup = ll_tools_render_login_window([
            'show_registration' => true,
            'show_lost_password' => false,
        ]);

        $this->assertStringNotContainsString('name="user_email"', $markup);
        $this->assertStringContainsString('New account registration is currently disabled.', $markup);
        $this->assertStringNotContainsString('data-ll-auth-toggle="1"', $markup);
    }

    public function test_register_auth_request_defaults_the_combined_window_to_signup_mode(): void
    {
        update_option('ll_allow_learner_self_registration', 1);
        update_option('users_can_register', 1);

        $_GET['ll_tools_auth'] = 'register';

        try {
            $markup = ll_tools_render_login_window([
                'show_registration' => true,
                'show_lost_password' => false,
                'title' => __('Sign in or create an account', 'll-tools-text-domain'),
                'registration_title' => __('Create learner account', 'll-tools-text-domain'),
                'message' => __('Use an account to save your progress and keep learning from this page.', 'll-tools-text-domain'),
            ]);
        } finally {
            unset($_GET['ll_tools_auth']);
        }

        $this->assertStringContainsString('data-ll-auth-layout="toggle"', $markup);
        $this->assertStringContainsString('data-ll-auth-mode="register"', $markup);
        $this->assertMatchesRegularExpression('/<input[^>]*data-ll-auth-toggle="1"[^>]*checked/', $markup);
        $this->assertStringContainsString('name="log"', $markup);
        $this->assertStringContainsString('name="pwd"', $markup);
        $this->assertStringContainsString('name="user_email"', $markup);
        $this->assertStringContainsString('name="user_login"', $markup);
        $this->assertStringContainsString('id="ll-tools-register-remember-', $markup);
        $this->assertStringContainsString('Create learner account', $markup);
        $this->assertStringContainsString('Use an account to save your progress and keep learning from this page.', $markup);
        $this->assertStringContainsString('Already have an account?', $markup);
        $this->assertMatchesRegularExpression('/<a href="[^"]*ll_tools_auth=login#ll-tools-auth-window" data-ll-switch-to-login>/', $markup);
        $this->assertStringNotContainsString('Need an account?', $markup);
        $this->assertStringNotContainsString('ll-tools-login-window__divider', $markup);
    }

    public function test_login_auth_request_defaults_the_combined_window_to_login_mode(): void
    {
        update_option('ll_allow_learner_self_registration', 1);
        update_option('users_can_register', 1);

        $_GET['ll_tools_auth'] = 'login';

        try {
            $markup = ll_tools_render_login_window([
                'show_registration' => true,
                'show_lost_password' => false,
            ]);
        } finally {
            unset($_GET['ll_tools_auth']);
        }

        $this->assertStringContainsString('data-ll-auth-layout="toggle"', $markup);
        $this->assertStringContainsString('data-ll-auth-mode="login"', $markup);
        $this->assertMatchesRegularExpression('/<input[^>]*data-ll-auth-toggle="1"(?![^>]*checked)/', $markup);
        $this->assertStringContainsString('name="log"', $markup);
        $this->assertStringContainsString('name="pwd"', $markup);
        $this->assertStringContainsString('name="user_email"', $markup);
        $this->assertStringNotContainsString('Need an account?', $markup);
        $this->assertStringNotContainsString('ll-tools-login-window__divider', $markup);
    }

    public function test_frontend_auth_url_keeps_auth_inside_plugin_ui(): void
    {
        $url = ll_tools_get_frontend_auth_url('http://example.org/learn/?foo=bar', 'register');

        $this->assertSame('http://example.org/learn/?foo=bar&ll_tools_auth=register#ll-tools-auth-window', $url);
    }

    public function test_username_suggestion_uses_email_base_and_numeric_suffix(): void
    {
        self::factory()->user->create([
            'user_login' => 'johndoe',
            'user_email' => 'existing@example.org',
        ]);

        $this->assertSame('janedoe', ll_tools_login_window_available_username_from_email('jane.doe@example.org'));
        $this->assertSame('johndoe1', ll_tools_login_window_available_username_from_email('john.doe@example.org'));
    }

    public function test_username_suggestion_checks_a_bounded_candidate_set_in_one_query(): void
    {
        global $wpdb;

        self::factory()->user->create([
            'user_login' => 'boundedname',
            'user_email' => 'bounded-name@example.org',
        ]);
        $queries = [];
        $capture = static function (string $query) use (&$queries, $wpdb): string {
            if (strpos($query, "SELECT user_login FROM {$wpdb->users} WHERE user_login IN") !== false) {
                $queries[] = $query;
            }
            return $query;
        };

        add_filter('query', $capture);
        try {
            $suggestion = ll_tools_login_window_available_username('boundedname');
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertSame('boundedname1', $suggestion);
        $this->assertCount(1, $queries);
        $this->assertLessThanOrEqual(128, substr_count($queries[0], ',') + 1);
    }

    public function test_authentication_byte_bounds_allow_reasonable_long_passwords_before_hashing(): void
    {
        $this->assertTrue(ll_tools_login_window_auth_input_within_byte_bounds('learner@example.org', str_repeat('p', 4096)));
        $this->assertFalse(ll_tools_login_window_auth_input_within_byte_bounds('learner@example.org', str_repeat('p', 4097)));
        $this->assertFalse(ll_tools_login_window_auth_input_within_byte_bounds(str_repeat('i', 321), 'reasonable-password'));
    }

    public function test_registration_email_validation_rejects_addresses_that_only_become_valid_after_sanitization(): void
    {
        $validation = ll_tools_login_window_validate_registration_email(
            '%spinfile-namesdat%_%spinfile-lnamesdat%_%random-10-10000%@bientotmail.com'
        );

        $this->assertSame('', $validation['email']);
        $this->assertSame(
            ['Please enter a valid email address.'],
            array_values(array_map('strval', $validation['errors']))
        );
    }

    public function test_disposable_email_detection_blocks_known_domains_and_subdomains(): void
    {
        $this->assertTrue(ll_tools_login_window_is_blocked_email('new@mailinator.com'));
        $this->assertTrue(ll_tools_login_window_is_blocked_email('new@sub.yopmail.com'));
        $this->assertFalse(ll_tools_login_window_is_blocked_email('new@gmail.com'));
    }

    public function test_frontend_registration_rejects_template_style_email_addresses(): void
    {
        $redirect = $this->runRegistrationRequest([
            'user_login' => 'PeggyRoara',
            'user_email' => '%spinfile-namesdat%_%spinfile-lnamesdat%_%random-10-10000%@bientotmail.com',
        ]);

        $payload = $this->getFeedbackPayloadFromRedirect($redirect);

        $this->assertSame('register', (string) ($payload['form'] ?? ''));
        $this->assertSame('error', (string) ($payload['type'] ?? ''));
        $this->assertContains('Please enter a valid email address.', $payload['messages']);
        $this->assertFalse(username_exists('PeggyRoara'));
    }

    public function test_core_registration_blocks_disposable_email_domains(): void
    {
        $result = register_new_user('tempblockeduser', 'tempblocked@mailinator.com');

        $this->assertWPError($result);
        $this->assertContains('Please use a non-temporary email address.', $result->get_error_messages());
        $this->assertFalse(username_exists('tempblockeduser'));
    }

    public function test_registration_rate_limit_blocks_after_configured_attempts(): void
    {
        $ip = '203.0.113.24';
        $limit_filter = static function (): int {
            return 2;
        };
        $window_filter = static function (): int {
            return 5 * MINUTE_IN_SECONDS;
        };

        add_filter('ll_tools_registration_ip_attempt_limit', $limit_filter);
        add_filter('ll_tools_registration_ip_attempt_window', $window_filter);

        try {
            ll_tools_login_window_reset_registration_attempts($ip);

            $this->assertFalse(ll_tools_login_window_get_registration_rate_limit_status($ip)['limited']);

            ll_tools_login_window_record_registration_attempt($ip);
            $this->assertFalse(ll_tools_login_window_get_registration_rate_limit_status($ip)['limited']);

            ll_tools_login_window_record_registration_attempt($ip);
            $status = ll_tools_login_window_get_registration_rate_limit_status($ip);

            $this->assertTrue($status['limited']);
            $this->assertSame(2, (int) $status['attempts']);
            $this->assertSame(2, (int) $status['limit']);
        } finally {
            ll_tools_login_window_reset_registration_attempts($ip);
            remove_filter('ll_tools_registration_ip_attempt_limit', $limit_filter);
            remove_filter('ll_tools_registration_ip_attempt_window', $window_filter);
        }
    }

    public function test_disabled_registration_reuses_stable_feedback_for_repeated_posts(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.126';

        $first_redirect = $this->runRegistrationRequest([
            '__registration_enabled' => false,
        ]);
        $second_redirect = $this->runRegistrationRequest([
            '__registration_enabled' => false,
        ]);

        $first_query = [];
        $second_query = [];
        parse_str((string) wp_parse_url($first_redirect, PHP_URL_QUERY), $first_query);
        parse_str((string) wp_parse_url($second_redirect, PHP_URL_QUERY), $second_query);
        $first_token = ll_tools_login_window_sanitize_feedback_token($first_query['ll_tools_auth_feedback'] ?? '');
        $second_token = ll_tools_login_window_sanitize_feedback_token($second_query['ll_tools_auth_feedback'] ?? '');

        $this->assertNotSame('', $first_token);
        $this->assertSame($first_token, $second_token);

        $payload = get_transient(ll_tools_login_window_feedback_storage_key($first_token));
        $this->assertIsArray($payload);
        $this->assertSame('register', (string) ($payload['form'] ?? ''));
        $this->assertSame(
            ['New account registration is currently disabled.'],
            $payload['messages'] ?? []
        );
    }

    public function test_registration_email_validation_matches_the_database_field_limit_before_lookup(): void
    {
        global $wpdb;

        $queries = [];
        $capture = static function (string $query) use (&$queries, $wpdb): string {
            if (stripos($query, (string) $wpdb->users) !== false && stripos($query, 'user_email') !== false) {
                $queries[] = $query;
            }
            return $query;
        };

        add_filter('query', $capture);
        try {
            $validation = ll_tools_login_window_validate_registration_email(
                str_repeat('a', 89) . '@example.org'
            );
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertSame(101, strlen(str_repeat('a', 89) . '@example.org'));
        $this->assertSame('', $validation['email']);
        $this->assertSame(['Please enter a valid email address.'], $validation['errors']);
        $this->assertSame([], $queries);
    }

    public function test_registration_bounds_raw_username_and_email_before_database_lookups(): void
    {
        global $wpdb;

        $oversized_username = 'oversized-user-' . str_repeat('u', 1024 * 1024);
        $oversized_email = str_repeat('e', 1024 * 1024) . '@example.org';
        $username_queries = [];
        $email_queries = [];
        $capture = static function (string $query) use (&$username_queries, &$email_queries, $wpdb): string {
            if (stripos($query, (string) $wpdb->users) === false) {
                return $query;
            }
            if (stripos($query, 'user_login') !== false) {
                $username_queries[] = $query;
            }
            if (stripos($query, 'user_email') !== false) {
                $email_queries[] = $query;
            }
            return $query;
        };

        add_filter('query', $capture);
        try {
            $username_redirect = $this->runRegistrationRequest([
                'user_login' => $oversized_username,
                'user_email' => 'bounded-raw-input@example.org',
            ]);
            $username_payload = $this->getFeedbackPayloadFromRedirect($username_redirect);
            $this->assertContains('That username is not valid.', $username_payload['messages']);
            $this->assertSame('', (string) ($username_payload['prefill']['username'] ?? ''));
            $this->assertSame([], $username_queries);

            $email_queries = [];
            $email_redirect = $this->runRegistrationRequest([
                'user_login' => 'boundedrawinput',
                'user_email' => $oversized_email,
            ]);
            $email_payload = $this->getFeedbackPayloadFromRedirect($email_redirect);
            $this->assertContains('Please enter a valid email address.', $email_payload['messages']);
            $this->assertSame('', (string) ($email_payload['prefill']['email'] ?? ''));
            $this->assertSame([], $email_queries);
        } finally {
            remove_filter('query', $capture);
        }
    }

    public function test_username_suggestion_rate_limit_blocks_after_configured_attempts(): void
    {
        $ip = '203.0.113.25';
        $limit_filter = static function (): int {
            return 2;
        };
        $window_filter = static function (): int {
            return 5 * MINUTE_IN_SECONDS;
        };

        add_filter('ll_tools_username_suggestion_ip_attempt_limit', $limit_filter);
        add_filter('ll_tools_username_suggestion_ip_attempt_window', $window_filter);

        try {
            ll_tools_login_window_reset_username_suggestion_attempts($ip);

            $this->assertFalse(ll_tools_login_window_get_username_suggestion_rate_limit_status($ip)['limited']);

            ll_tools_login_window_record_username_suggestion_attempt($ip);
            $this->assertFalse(ll_tools_login_window_get_username_suggestion_rate_limit_status($ip)['limited']);

            ll_tools_login_window_record_username_suggestion_attempt($ip);
            $status = ll_tools_login_window_get_username_suggestion_rate_limit_status($ip);

            $this->assertTrue($status['limited']);
            $this->assertSame(2, (int) $status['attempts']);
            $this->assertSame(2, (int) $status['limit']);
        } finally {
            ll_tools_login_window_reset_username_suggestion_attempts($ip);
            remove_filter('ll_tools_username_suggestion_ip_attempt_limit', $limit_filter);
            remove_filter('ll_tools_username_suggestion_ip_attempt_window', $window_filter);
        }
    }

    public function test_guest_utility_menu_hides_sign_up_link_when_registration_is_unavailable(): void
    {
        update_option('ll_allow_learner_self_registration', 1);
        update_option('users_can_register', 0);

        $markup = ll_tools_render_frontend_user_utility_menu([
            'current_area' => 'wordset',
        ]);

        $this->assertStringContainsString('ll_tools_auth=login', $markup);
        $this->assertStringContainsString('data-ll-force-hard-nav="1"', $markup);
        $this->assertStringNotContainsString('ll_tools_auth=register', $markup);
        $this->assertStringNotContainsString('wp-login.php', $markup);
    }

    public function test_guest_utility_menu_shows_plugin_auth_links_when_registration_is_available(): void
    {
        update_option('ll_allow_learner_self_registration', 1);
        update_option('users_can_register', 1);

        $markup = ll_tools_render_frontend_user_utility_menu([
            'current_area' => 'wordset',
        ]);

        $this->assertStringContainsString('ll_tools_auth=login', $markup);
        $this->assertStringContainsString('ll_tools_auth=register', $markup);
        $this->assertSame(2, substr_count($markup, 'data-ll-force-hard-nav="1"'));
        $this->assertStringNotContainsString('wp-login.php', $markup);
    }

    public function test_teacher_signup_invite_in_registration_redirect_can_create_learner_when_public_signup_is_closed(): void
    {
        $class_id = self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
        ]);
        $token = ll_tools_teacher_class_build_invite_token($class_id);
        $this->assertNotSame('', $token);
        $return_url = add_query_arg(LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG, $token, home_url('/learn/'));

        $redirect = $this->runRegistrationRequest([
            '__registration_enabled' => false,
            'redirect_to' => $return_url,
            'user_login' => 'classsignupinvite',
            'user_email' => 'class-signup-invite@example.org',
        ]);

        $this->assertSame($return_url, $redirect);
        $learner = get_user_by('email', 'class-signup-invite@example.org');
        $this->assertInstanceOf(WP_User::class, $learner);
        $this->assertContains('ll_tools_learner', $learner->roles);
        $this->assertFalse(ll_tools_is_wordpress_user_registration_enabled());
    }

    public function test_teacher_invite_redirect_does_not_open_registration_for_invalid_invites_or_other_origins(): void
    {
        $class_id = self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
        ]);
        $inactive_class_id = self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'draft',
        ]);
        $valid = ll_tools_teacher_class_build_invite_token($class_id);
        $existing = ll_tools_teacher_class_build_invite_token($class_id, [
            'mode' => 'existing',
            'email' => 'denied-class-signup@example.org',
        ]);
        $inactive = ll_tools_teacher_class_build_invite_token($inactive_class_id);
        $expired_seconds = static fn(): int => -60;
        add_filter('ll_tools_teacher_class_invite_expiration_seconds', $expired_seconds);
        try {
            $expired = ll_tools_teacher_class_build_invite_token($class_id);
        } finally {
            remove_filter('ll_tools_teacher_class_invite_expiration_seconds', $expired_seconds);
        }
        foreach ([$valid, $existing, $inactive, $expired] as $token) {
            $this->assertNotSame('', $token);
        }

        $local = home_url('/learn/');
        $home = wp_parse_url($local);
        $scheme = $home['scheme'] === 'https' ? 'http' : 'https';
        $port = ($home['port'] ?? ($home['scheme'] === 'https' ? 443 : 80)) === 8080 ? 8081 : 8080;
        $invite_url = static fn(string $token, string $url): string =>
            add_query_arg(LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG, $token, $url);
        $redirects = [
            'missing token' => $local,
            'invalid signature' => $invite_url($valid . 'a', $local),
            'expired signup' => $invite_url($expired, $local),
            'existing mode' => $invite_url($existing, $local),
            'inactive class' => $invite_url($inactive, $local),
            'different host' => $invite_url($valid, 'https://offsite.example/learn/'),
            'different scheme' => $invite_url($valid, home_url('/learn/', $scheme)),
            'different port' => $invite_url($valid, $home['scheme'] . '://' . $home['host'] . ':' . $port . '/learn/'),
        ];
        $allow_offsite = static fn(array $hosts): array => array_merge($hosts, ['offsite.example']);
        add_filter('allowed_redirect_hosts', $allow_offsite);
        try {
            foreach ($redirects as $case => $return_url) {
                $redirect = $this->runRegistrationRequest([
                    '__registration_enabled' => false,
                    'redirect_to' => $return_url,
                    'user_login' => 'deniedclasssignup',
                    'user_email' => 'denied-class-signup@example.org',
                ]);
                $payload = $this->getFeedbackPayloadFromRedirect($redirect);
                $this->assertSame(['New account registration is currently disabled.'], $payload['messages'] ?? [], $case);
                $this->assertFalse(email_exists('denied-class-signup@example.org'), $case);
            }
        } finally {
            remove_filter('allowed_redirect_hosts', $allow_offsite);
        }
    }

    public function test_recorder_invite_registration_creates_audio_recorder_and_assigns_wordset(): void
    {
        ll_tools_register_or_refresh_audio_recorder_role();

        $wordset = wp_insert_term('Invite Recorder Wordset', 'wordset', ['slug' => 'invite-recorder-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) ($wordset['term_id'] ?? 0);
        $token = ll_tools_recorder_invite_build_token($wordset_id, [
            'email' => 'invited-recorder@example.org',
        ]);
        $this->assertNotSame('', $token);

        $redirect = $this->runRegistrationRequest([
            'user_login' => 'invitedrecorder',
            'user_email' => 'invited-recorder@example.org',
            'll_tools_register_children' => [
                ['first_name' => 'Not an invite field', 'birth_year' => '2020'],
            ],
            '__request' => [
                LL_TOOLS_RECORDER_INVITE_QUERY_ARG => $token,
            ],
        ]);

        $this->assertSame('http://example.org/learn/', $redirect);

        $user = get_user_by('email', 'invited-recorder@example.org');
        $this->assertInstanceOf(WP_User::class, $user);
        $this->assertContains('audio_recorder', (array) $user->roles);
        $this->assertSame([], ll_tools_family_child_ids((int) $user->ID));

        $config = get_user_meta((int) $user->ID, 'll_recording_config', true);
        $this->assertIsArray($config);
        $this->assertSame('invite-recorder-wordset', (string) ($config['wordset'] ?? ''));
        $this->assertSame('', (string) ($config['category'] ?? ''));
    }

    public function test_recorder_invite_registration_rejects_different_email_address(): void
    {
        ll_tools_register_or_refresh_audio_recorder_role();

        $wordset = wp_insert_term('Invite Recorder Rejection Wordset', 'wordset', ['slug' => 'invite-recorder-rejection-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) ($wordset['term_id'] ?? 0);
        $token = ll_tools_recorder_invite_build_token($wordset_id, [
            'email' => 'expected-recorder@example.org',
        ]);
        $this->assertNotSame('', $token);

        $redirect = $this->runRegistrationRequest([
            'user_login' => 'wronginviteemail',
            'user_email' => 'different-recorder@example.org',
            '__request' => [
                LL_TOOLS_RECORDER_INVITE_QUERY_ARG => $token,
            ],
        ]);

        $payload = $this->getFeedbackPayloadFromRedirect($redirect);
        $this->assertSame('register', (string) ($payload['form'] ?? ''));
        $this->assertSame('error', (string) ($payload['type'] ?? ''));
        $this->assertContains('Please use the invited recorder email address for this signup link.', $payload['messages']);
        $this->assertFalse(email_exists('expected-recorder@example.org'));
        $this->assertFalse(email_exists('different-recorder@example.org'));
    }

    public function test_adult_signup_keeps_child_profiles_optional(): void
    {
        $redirect = $this->runRegistrationRequest([
            'user_login' => 'adultonlysignup',
            'user_email' => 'adult-only-signup@example.org',
        ]);
        $this->assertSame('http://example.org/learn/', $redirect);
        $parent = get_user_by('email', 'adult-only-signup@example.org');
        $this->assertInstanceOf(WP_User::class, $parent);
        $this->assertSame([], ll_tools_family_child_ids((int) $parent->ID));
    }

    public function test_created_account_with_failed_auto_login_returns_to_sign_in_once(): void
    {
        $deny = static fn() => new WP_Error('denied', 'Private provider error');
        add_filter('authenticate', $deny, PHP_INT_MAX);
        $course = 'http://example.org/learn/?ll_wordset_page=first';
        try {
            $redirect = $this->runRegistrationRequest([
                'redirect_to' => $course,
                'user_login' => 'newlearner',
                'user_email' => 'new-learner@example.org',
            ]);
        } finally {
            remove_filter('authenticate', $deny, PHP_INT_MAX);
        }

        $this->assertInstanceOf(WP_User::class, get_user_by('email', 'new-learner@example.org'));
        $this->assertSame($course, ll_tools_login_window_strip_internal_query_args($redirect));
        $this->assertStringContainsString('ll_tools_auth=login', $redirect);
        $this->assertStringNotContainsString('newlearner', $redirect);
        $payload = $this->getFeedbackPayloadFromRedirect($redirect);
        $this->assertSame('login', $payload['form']);
        $this->assertSame(['login_identifier' => 'newlearner', 'login_remember' => '0'], $payload['prefill']);
        $this->assertStringNotContainsString('password123', wp_json_encode($payload));
        $this->assertStringNotContainsString('Private provider error', wp_json_encode($payload));

        parse_str((string) wp_parse_url($redirect, PHP_URL_QUERY), $_GET);
        $markup = ll_tools_render_login_window(['show_registration' => true, 'redirect_to' => $redirect]);
        $this->assertStringContainsString('data-ll-auth-mode="login"', $markup);
        $this->assertStringContainsString('Your account was created', $markup);
        $this->assertStringContainsString('value="newlearner"', $markup);
        $this->assertStringContainsString('name="redirect_to" value="' . $course . '"', $markup);
        $this->assertSame([], ll_tools_login_window_consume_feedback_from_request());
    }

    public function test_signup_creates_linked_children_with_age_ranges_and_distinct_pictures(): void
    {
        update_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION, []);
        $picture = ll_tools_family_avatar_pool()[0]['value'];
        $year = (int) wp_date('Y');
        $rows = [
            ['first_name' => 'Rojîn', 'birth_year' => (string) $year, 'avatar' => ''],
            ['first_name' => "D'ara", 'birth_year' => (string) ($year - 5), 'avatar' => $picture],
            ['first_name' => "D'ara", 'birth_year' => (string) ($year - 10), 'avatar' => ''],
        ];
        $request = [
            'user_login' => 'familysignup',
            'user_email' => 'family-signup@example.org',
            'll_tools_register_children' => wp_slash($rows),
        ];
        $this->assertSame('http://example.org/learn/', $this->runRegistrationRequest($request));
        $parent = get_user_by('email', 'family-signup@example.org');
        $this->assertInstanceOf(WP_User::class, $parent);
        $children = ll_tools_family_list_child_profiles((int) $parent->ID);
        $this->assertCount(3, $children);
        $by_age = array_column($children, null, 'ageRange');
        $this->assertSame('Rojîn', $by_age['0-4']['name']);
        $this->assertSame("D'ara", $by_age['5-9']['name']);
        $this->assertSame("D'ara", $by_age['10+']['name']);
        $this->assertSame($picture, $by_age['5-9']['avatarSymbol']);
        $this->assertCount(3, array_unique(array_column($children, 'avatarSymbol')));
        foreach ($rows as $i => $row) {
            $id = $by_age[['0-4', '5-9', '10+'][$i]]['id'];
            $child = get_user_by('id', $id);
            $this->assertInstanceOf(WP_User::class, $child);
            $this->assertSame('', $child->user_email);
            $this->assertSame([(int) $parent->ID], ll_tools_family_parent_ids($id));
            $this->assertSame((int) $row['birth_year'], ll_tools_family_child_birth_year($id));
            $this->assertArrayNotHasKey('birthYear', ll_tools_family_child_profile($child));
        }

        $this->runRegistrationRequest($request);
        $this->assertSame($children, ll_tools_family_list_child_profiles((int) $parent->ID));
    }

    public function test_signup_accepts_blank_and_omitted_child_birth_years(): void
    {
        $redirect = $this->runRegistrationRequest([
            'user_login' => 'signupwithoutyears',
            'user_email' => 'signup-without-years@example.org',
            'll_tools_register_children' => [
                ['first_name' => 'Rojda', 'birth_year' => ''],
                ['first_name' => 'Zerya'],
            ],
        ]);
        $this->assertSame('http://example.org/learn/', $redirect);
        $parent = get_user_by('email', 'signup-without-years@example.org');
        $this->assertInstanceOf(WP_User::class, $parent);
        $children = ll_tools_family_list_child_profiles((int) $parent->ID);
        $this->assertSame(['Rojda', 'Zerya'], array_column($children, 'name'));
        $this->assertSame(['10+', '10+'], array_column($children, 'ageRange'));
        foreach ($children as $child) {
            $this->assertNull(ll_tools_family_child_birth_year($child['id']));
        }
    }

    public function test_signup_validation_retains_bounded_child_values_and_creates_no_accounts(): void
    {
        $bad_year = (string) ((int) wp_date('Y') + 1);
        $rows = [
            ['first_name' => 'Sîlan', 'birth_year' => (string) ((int) wp_date('Y') - 3), 'avatar' => ''],
            ['first_name' => 'Dara', 'birth_year' => $bad_year, 'avatar' => ''],
        ];
        $users_before = get_users(['fields' => 'ids']);
        $redirect = $this->runRegistrationRequest([
            'user_login' => 'invalidfamilysignup',
            'user_email' => 'invalid-family-signup@example.org',
            'll_tools_register_children' => wp_slash($rows),
        ]);
        $payload = $this->getFeedbackPayloadFromRedirect($redirect);
        $this->assertSame('error', $payload['type']);
        $this->assertSame('Sîlan', $payload['prefill']['children'][0]['first_name']);
        $this->assertSame($rows[0]['birth_year'], $payload['prefill']['children'][0]['birth_year']);
        $this->assertStringNotContainsString(rawurlencode('Sîlan'), $redirect);
        $this->assertSame($users_before, get_users(['fields' => 'ids']));

        parse_str((string) wp_parse_url($redirect, PHP_URL_QUERY), $_GET);
        $markup = ll_tools_render_login_window(['show_registration' => true]);
        $this->assertStringContainsString('data-ll-register-children', $markup);
        $this->assertStringContainsString('value="Sîlan"', $markup);
    }

    public function test_signup_rejects_invalid_child_payloads_and_failed_challenges_before_creation(): void
    {
        update_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION, []);
        $picture = ll_tools_family_avatar_pool()[0]['value'];
        $row = ['first_name' => 'Mîra', 'birth_year' => wp_date('Y'), 'avatar' => $picture];
        $cases = [
            'arbitrary avatar' => ['ll_tools_register_children' => [array_replace($row, ['avatar' => '99999999'])]],
            'avatar picked twice' => ['ll_tools_register_children' => [$row, $row]],
            'oversized list' => ['ll_tools_register_children' => array_fill(0, LL_TOOLS_FAMILY_MAX_CHILD_PROFILES + 1, $row)],
            'failed challenge' => ['ll_tools_register_children' => [$row], 'll_tools_register_math_answer' => '9'],
        ];
        $users_before = get_users(['fields' => 'ids']);
        foreach ($cases as $label => $submission) {
            $redirect = $this->runRegistrationRequest(wp_slash($submission));
            $payload = $this->getFeedbackPayloadFromRedirect($redirect);
            $this->assertSame('error', $payload['type'], $label);
            $this->assertSame($users_before, get_users(['fields' => 'ids']), $label);
        }
    }

    public function test_signup_keeps_created_profiles_and_reports_an_operational_child_error(): void
    {
        $inserts = 0;
        $fail_second_child = static function (string $login) use (&$inserts): string {
            if (str_starts_with($login, 'll-child-') && ++$inserts === 2) {
                return '';
            }
            return $login;
        };
        add_filter('pre_user_login', $fail_second_child);
        try {
            $redirect = $this->runRegistrationRequest([
                'user_login' => 'partialfamilysignup',
                'user_email' => 'partial-family-signup@example.org',
                'll_tools_register_children' => [
                    ['first_name' => 'Rojda', 'birth_year' => wp_date('Y')],
                    ['first_name' => 'Zerya', 'birth_year' => wp_date('Y')],
                ],
            ]);
        } finally {
            remove_filter('pre_user_login', $fail_second_child);
        }
        $parent = get_user_by('email', 'partial-family-signup@example.org');
        $this->assertInstanceOf(WP_User::class, $parent);
        $this->assertSame(['Rojda'], array_column(ll_tools_family_list_child_profiles((int) $parent->ID), 'name'));
        $this->assertStringContainsString('ll_tools_family_setup_notice=', $redirect);
        $this->assertStringNotContainsString('Zerya', $redirect);

        parse_str((string) wp_parse_url($redirect, PHP_URL_QUERY), $_GET);
        $previous_user_id = get_current_user_id();
        try {
            foreach ([0, self::factory()->user->create()] as $unrelated_user) {
                wp_set_current_user((int) $unrelated_user);
                ob_start();
                ll_tools_login_window_render_family_setup_notice();
                $this->assertSame('', ob_get_clean());
            }
            wp_set_current_user((int) $parent->ID);
            ob_start();
            ll_tools_login_window_render_family_setup_notice();
            $notice = ob_get_clean();
            $this->assertStringContainsString('Add child profile', $notice);
            $this->assertStringNotContainsString('Zerya', $notice);
            ob_start();
            ll_tools_login_window_render_family_setup_notice();
            $this->assertSame('', ob_get_clean());
        } finally {
            wp_set_current_user($previous_user_id);
        }
    }

    public function test_recorder_invite_accept_for_existing_matching_user_promotes_and_assigns_account(): void
    {
        ll_tools_register_or_refresh_audio_recorder_role();

        $wordset = wp_insert_term('Invite Existing Recorder Wordset', 'wordset', ['slug' => 'invite-existing-recorder-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) ($wordset['term_id'] ?? 0);
        $token = ll_tools_recorder_invite_build_token($wordset_id, [
            'email' => 'existing-recorder@example.org',
        ]);
        $this->assertNotSame('', $token);

        $user_id = self::factory()->user->create([
            'role' => 'subscriber',
            'user_login' => 'existingrecorderaccept',
            'user_email' => 'existing-recorder@example.org',
        ]);

        $acceptance = ll_tools_recorder_invite_accept_for_user($token, $user_id);

        $this->assertIsArray($acceptance);
        $this->assertSame($wordset_id, (int) ($acceptance['wordset_id'] ?? 0));
        $this->assertFalse((bool) ($acceptance['already_assigned'] ?? true));

        $user = get_userdata($user_id);
        $this->assertInstanceOf(WP_User::class, $user);
        $this->assertContains('audio_recorder', (array) $user->roles);

        $config = get_user_meta($user_id, 'll_recording_config', true);
        $this->assertIsArray($config);
        $this->assertSame('invite-existing-recorder-wordset', (string) ($config['wordset'] ?? ''));
        $this->assertSame('', (string) ($config['category'] ?? ''));
    }

    private function normalizeMailHeaders($headers): string
    {
        if (is_array($headers)) {
            return implode("\n", array_map('strval', $headers));
        }

        return (string) $headers;
    }

    private function runRegistrationRequest(array $overrides = []): string
    {
        $registration_enabled = !array_key_exists('__registration_enabled', $overrides)
            || (bool) $overrides['__registration_enabled'];
        unset($overrides['__registration_enabled']);
        update_option('ll_allow_learner_self_registration', $registration_enabled ? 1 : 0);
        update_option('users_can_register', $registration_enabled ? 1 : 0);

        $left = 2;
        $right = 3;
        $timestamp = time() - 5;
        $request_overrides = isset($overrides['__request']) && is_array($overrides['__request'])
            ? $overrides['__request']
            : [];
        unset($overrides['__request']);
        $previous_post = $_POST;
        $previous_request = $_REQUEST;
        $previous_server = $_SERVER;

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = array_merge([
            'action' => 'll_tools_register_learner',
            'redirect_to' => 'http://example.org/learn/',
            'll_tools_register_learner_nonce' => wp_create_nonce('ll_tools_register_learner'),
            'user_email' => 'learner@example.org',
            'user_login' => 'learneruser',
            'user_pass' => 'password123',
            'll_tools_register_username_is_custom' => '1',
            'll_tools_register_rendered_at' => (string) $timestamp,
            'll_tools_register_math_left' => (string) $left,
            'll_tools_register_math_right' => (string) $right,
            'll_tools_register_math_signature' => ll_tools_login_window_sign_registration_challenge($timestamp, $left, $right),
            'll_tools_register_math_answer' => (string) ($left + $right),
        ], $overrides);
        $_REQUEST = array_merge($_POST, $request_overrides);
        unset($GLOBALS['ll_tools_recorder_invite_request_context']);

        $redirect_url = '';
        $redirect_filter = static function ($location) use (&$redirect_url) {
            $redirect_url = (string) $location;
            throw new RuntimeException('redirect_intercepted');
        };
        add_filter('wp_redirect', $redirect_filter, 10, 1);

        try {
            ll_tools_handle_frontend_learner_registration();
            $this->fail('Expected frontend registration handler to redirect.');
        } catch (RuntimeException $e) {
            $this->assertSame('redirect_intercepted', $e->getMessage());
        } finally {
            remove_filter('wp_redirect', $redirect_filter, 10);
            $_POST = $previous_post;
            $_REQUEST = $previous_request;
            $_SERVER = $previous_server;
            unset($GLOBALS['ll_tools_recorder_invite_request_context']);
        }

        $this->assertNotSame('', $redirect_url);
        return $redirect_url;
    }

    private function getFeedbackPayloadFromRedirect(string $url): array
    {
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        $args = [];
        parse_str($query, $args);

        $token = ll_tools_login_window_sanitize_feedback_token($args['ll_tools_auth_feedback'] ?? '');
        $this->assertNotSame('', $token);

        $payload = get_transient(ll_tools_login_window_feedback_storage_key($token));
        $this->assertIsArray($payload);

        return $payload;
    }
}
