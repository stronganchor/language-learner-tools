<?php
declare(strict_types=1);

final class LocalePreferenceTest extends LL_Tools_TestCase
{
    private array $originalRequestServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalRequestServer = array_intersect_key(
            $_SERVER,
            array_flip(['REQUEST_METHOD', 'REQUEST_URI'])
        );
        update_option('ll_enable_browser_language_autoswitch', 1);
    }

    protected function tearDown(): void
    {
        unset(
            $_COOKIE[LL_TOOLS_I18N_COOKIE],
            $_REQUEST['ll_locale'],
            $_GET['ll_locale'],
            $_POST['ll_locale'],
            $_REQUEST['ll_locale_nonce'],
            $_GET['ll_locale_nonce'],
            $_POST['ll_locale_nonce']
        );
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
        $_SERVER = array_merge($_SERVER, $this->originalRequestServer);
        unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
        delete_option('ll_enable_browser_language_autoswitch');
        delete_option(LL_TOOLS_LANGUAGE_SWITCHER_PRIMARY_COUNT_OPTION);
        delete_option(LL_TOOLS_LANGUAGE_SWITCHER_LOCALE_ORDER_OPTION);
        remove_all_filters('ll_tools_tier2_public_locales');
        if (function_exists('ll_tools_get_plugin_locales')) {
            ll_tools_get_plugin_locales(true);
        }
        wp_dequeue_style('ll-tools-language-switcher');
        wp_deregister_style('ll-tools-language-switcher');
        wp_dequeue_script('ll-tools-language-switcher-js');
        wp_deregister_script('ll-tools-language-switcher-js');
        if (function_exists('set_current_screen')) {
            set_current_screen('front');
        }
        parent::tearDown();
    }

    public function test_locale_block_can_hide_content_from_all_child_profiles(): void
    {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $hidden = static fn(): string => ll_locale_block_shortcode([
            'lang' => ll_tools_language_switcher_current_language_key(),
            'hide_for_children' => '1',
        ], 'Contact');

        wp_set_current_user(0);
        $this->assertSame('Contact', $hidden());
        wp_set_current_user($parent);
        $this->assertSame('Contact', $hidden());

        foreach (['0-4', '5-9', '10+'] as $age) {
            $this->assertNotWPError(ll_tools_family_set_child_age_range($parent, $child, $age));
            wp_set_current_user($child);
            $this->assertSame('', $hidden());
            $this->assertSame('Contact', ll_locale_block_shortcode([
                'lang' => ll_tools_language_switcher_current_language_key(),
            ], 'Contact'));
        }
    }

    public function test_filter_locale_prefers_logged_in_user_locale_over_conflicting_cookie(): void
    {
        $user_id = self::factory()->user->create();
        update_user_meta($user_id, 'locale', 'tr_TR');
        wp_set_current_user($user_id);
        $_COOKIE[LL_TOOLS_I18N_COOKIE] = 'en_US';

        $this->assertSame('tr_TR', ll_tools_filter_locale('en_US'));
    }

    public function test_persist_locale_preference_updates_current_user_locale_and_cookie(): void
    {
        $user_id = self::factory()->user->create();
        wp_set_current_user($user_id);

        $this->assertTrue(ll_tools_persist_locale_preference('tr_TR'));
        $this->assertSame('tr_TR', (string) get_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, true));
        $this->assertSame('tr_TR', (string) get_user_meta($user_id, 'locale', true));
        $this->assertSame('tr_TR', $_COOKIE[LL_TOOLS_I18N_COOKIE] ?? '');
    }

    public function test_public_only_locale_preference_is_stored_separately_from_staff_wp_locale(): void
    {
        add_filter('ll_tools_tier2_public_locales', static function (array $locales, bool $active_only): array {
            $locales[] = 'ru_RU';
            return array_values(array_unique($locales));
        }, 10, 2);
        ll_tools_get_plugin_locales(true);
        $user_id = self::factory()->user->create();
        $user = get_user_by('id', $user_id);
        $user->add_cap('view_ll_tools');
        wp_set_current_user($user_id);
        update_user_meta($user_id, 'locale', 'de_DE');

        $this->assertTrue(ll_tools_persist_locale_preference('ru_RU'));

        $this->assertSame('ru_RU', (string) get_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, true));
        $this->assertSame('de_DE', (string) get_user_meta($user_id, 'locale', true));
        $this->assertSame('ru_RU', ll_tools_get_user_locale_preference($user_id, false));
    }

    public function test_inactive_tier2_locale_preference_is_not_accepted_by_default(): void
    {
        $user_id = self::factory()->user->create();
        wp_set_current_user($user_id);

        $this->assertFalse(ll_tools_persist_locale_preference('zh_CN'));
        $this->assertSame('', (string) get_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, true));
        update_user_meta($user_id, 'locale', 'zh_CN');
        $this->assertSame('', ll_tools_get_user_locale_preference($user_id, false));
        $this->assertNotContains('zh_CN', ll_tools_get_plugin_locales());
    }

    public function test_frontend_locale_filter_allows_public_only_preference_for_elevated_user(): void
    {
        add_filter('ll_tools_tier2_public_locales', static function (array $locales, bool $active_only): array {
            $locales[] = 'ru_RU';
            return array_values(array_unique($locales));
        }, 10, 2);
        ll_tools_get_plugin_locales(true);
        $user_id = self::factory()->user->create();
        $user = get_user_by('id', $user_id);
        $user->add_cap('view_ll_tools');
        wp_set_current_user($user_id);
        update_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, 'ru_RU');
        update_user_meta($user_id, 'locale', 'de_DE');
        if (function_exists('set_current_screen')) {
            set_current_screen('front');
        }

        $this->assertSame('ru_RU', ll_tools_filter_locale('en_US'));
    }

    public function test_admin_locale_falls_back_for_elevated_public_only_preference(): void
    {
        add_filter('ll_tools_tier2_public_locales', static function (array $locales, bool $active_only): array {
            $locales[] = 'ru_RU';
            return array_values(array_unique($locales));
        }, 10, 2);
        ll_tools_get_plugin_locales(true);
        $user_id = self::factory()->user->create();
        $user = get_user_by('id', $user_id);
        $user->add_cap('view_ll_tools');
        wp_set_current_user($user_id);
        update_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, 'ru_RU');
        update_user_meta($user_id, 'locale', 'ru_RU');
        if (function_exists('set_current_screen')) {
            set_current_screen('dashboard');
        }

        $this->assertSame('en_US', ll_tools_pre_determine_locale_for_staff_public_only_preference(null));
        $this->assertSame('en_US', (string) get_user_meta($user_id, 'locale', true));
        $this->assertSame('ru_RU', (string) get_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, true));
    }

    public function test_admin_locale_prefers_full_wp_locale_over_public_only_preference(): void
    {
        add_filter('ll_tools_tier2_public_locales', static function (array $locales, bool $active_only): array {
            $locales[] = 'ru_RU';
            return array_values(array_unique($locales));
        }, 10, 2);
        ll_tools_get_plugin_locales(true);
        $user_id = self::factory()->user->create();
        $user = get_user_by('id', $user_id);
        $user->add_cap('view_ll_tools');
        wp_set_current_user($user_id);
        update_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, 'ru_RU');
        update_user_meta($user_id, 'locale', 'de_DE');
        if (function_exists('set_current_screen')) {
            set_current_screen('dashboard');
        }

        $this->assertSame('de_DE', ll_tools_pre_determine_locale_for_staff_public_only_preference(null));
        $this->assertSame('de_DE', (string) get_user_meta($user_id, 'locale', true));
    }

    public function test_append_preferred_locale_to_url_uses_saved_user_locale(): void
    {
        $user_id = self::factory()->user->create();
        update_user_meta($user_id, 'locale', 'tr_TR');

        $url = home_url('/record-audio/');
        $redirect = ll_tools_append_preferred_locale_to_url($url, $user_id);
        $query = wp_parse_args((string) wp_parse_url($redirect, PHP_URL_QUERY));

        $this->assertSame('tr_TR', (string) ($query['ll_locale'] ?? ''));
        $this->assertSame($url, remove_query_arg(['ll_locale', 'll_locale_nonce'], $redirect));
        $this->assertNotSame('', (string) ($query['ll_locale_nonce'] ?? ''));

        $nonce = (string) ($query['ll_locale_nonce'] ?? '');
        $this->assertSame(1, wp_verify_nonce($nonce, ll_tools_get_locale_switch_nonce_action()));
    }

    public function test_recorder_ajax_locale_preference_prefers_explicit_request_then_user_locale(): void
    {
        $user_id = self::factory()->user->create();
        update_user_meta($user_id, 'locale', 'tr_TR');
        wp_set_current_user($user_id);
        $_COOKIE[LL_TOOLS_I18N_COOKIE] = 'en_US';

        $this->assertSame('tr_TR', ll_tools_get_recorder_ajax_locale_preference());

        $_REQUEST['ll_locale'] = 'en_US';
        $_GET['ll_locale'] = 'en_US';

        $this->assertSame('en_US', ll_tools_get_recorder_ajax_locale_preference());
    }

    public function test_recorder_ajax_locale_preference_uses_staff_locale_for_elevated_public_only_locale(): void
    {
        add_filter('ll_tools_tier2_public_locales', static function (array $locales, bool $active_only): array {
            $locales[] = 'ru_RU';
            return array_values(array_unique($locales));
        }, 10, 2);
        ll_tools_get_plugin_locales(true);
        $user_id = self::factory()->user->create();
        $user = get_user_by('id', $user_id);
        $user->add_cap('view_ll_tools');
        wp_set_current_user($user_id);
        update_user_meta($user_id, LL_TOOLS_PUBLIC_LOCALE_META, 'ru_RU');
        update_user_meta($user_id, 'locale', 'de_DE');
        $_REQUEST['ll_locale'] = 'ru_RU';
        $_GET['ll_locale'] = 'ru_RU';
        $_REQUEST['ll_locale_nonce'] = wp_create_nonce(ll_tools_get_locale_switch_nonce_action());
        $_GET['ll_locale_nonce'] = $_REQUEST['ll_locale_nonce'];

        $this->assertSame('de_DE', ll_tools_get_recorder_ajax_locale_preference());
    }

    public function test_recorder_ajax_locale_preference_rejects_inactive_tier2_request(): void
    {
        $_REQUEST['ll_locale'] = 'zh_CN';
        $_GET['ll_locale'] = 'zh_CN';

        $this->assertSame('', ll_tools_get_recorder_ajax_locale_preference());
    }

    public function test_filter_locale_ignores_unsigned_locale_switch_requests(): void
    {
        $_REQUEST['ll_locale'] = 'tr_TR';
        $_GET['ll_locale'] = 'tr_TR';

        $this->assertSame('en_US', ll_tools_filter_locale('en_US'));
    }

    public function test_filter_locale_accepts_signed_locale_switch_requests(): void
    {
        $_REQUEST['ll_locale'] = 'tr_TR';
        $_GET['ll_locale'] = 'tr_TR';
        $_REQUEST['ll_locale_nonce'] = wp_create_nonce(ll_tools_get_locale_switch_nonce_action());
        $_GET['ll_locale_nonce'] = $_REQUEST['ll_locale_nonce'];

        $this->assertSame('tr_TR', ll_tools_filter_locale('en_US'));
    }

    public function test_unsigned_locale_switch_query_redirects_to_clean_url_without_persisting_locale(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/learn/?ll_locale=tr_TR&ll_locale_nonce=bad&keep=1';
        $_GET = [
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => 'bad',
            'keep' => '1',
        ];
        $_REQUEST = $_GET;

        $redirect = $this->captureLocaleSwitchRedirect(static function (): void {
            ll_tools_handle_locale_switch();
        });

        $this->assertStringContainsString('keep=1', $redirect);
        $this->assertStringNotContainsString('ll_locale=', $redirect);
        $this->assertStringNotContainsString('ll_locale_nonce=', $redirect);
        $this->assertNotSame('tr_TR', $_COOKIE[LL_TOOLS_I18N_COOKIE] ?? '');
    }

    public function test_signed_locale_switch_query_persists_locale_then_redirects_to_clean_url(): void
    {
        $nonce = wp_create_nonce(ll_tools_get_locale_switch_nonce_action());
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/learn/?ll_locale=tr_TR&ll_locale_nonce=' . rawurlencode($nonce);
        $_GET = [
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => $nonce,
        ];
        $_REQUEST = $_GET;

        $redirect = $this->captureLocaleSwitchRedirect(static function (): void {
            ll_tools_handle_locale_switch();
        });

        $this->assertStringNotContainsString('ll_locale=', $redirect);
        $this->assertStringNotContainsString('ll_locale_nonce=', $redirect);
        $this->assertSame('tr_TR', $_COOKIE[LL_TOOLS_I18N_COOKIE] ?? '');
    }

    public function test_signed_locale_switch_post_persists_locale_then_redirects_to_clean_url(): void
    {
        $nonce = wp_create_nonce(ll_tools_get_locale_switch_nonce_action());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/learn/?keep=1';
        $_POST = [
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => $nonce,
        ];
        $_REQUEST = $_POST;

        $redirect = $this->captureLocaleSwitchRedirect(static function (): void {
            ll_tools_handle_locale_switch();
        });

        $this->assertStringContainsString('keep=1', $redirect);
        $this->assertStringNotContainsString('ll_locale=', $redirect);
        $this->assertStringNotContainsString('ll_locale_nonce=', $redirect);
        $this->assertSame('tr_TR', $_COOKIE[LL_TOOLS_I18N_COOKIE] ?? '');
    }

    public function test_unsigned_locale_switch_post_redirects_without_persisting_locale(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/learn/?keep=1';
        $_POST = [
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => 'bad',
        ];
        $_REQUEST = $_POST;

        $redirect = $this->captureLocaleSwitchRedirect(static function (): void {
            ll_tools_handle_locale_switch();
        });

        $this->assertStringContainsString('keep=1', $redirect);
        $this->assertStringNotContainsString('ll_locale=', $redirect);
        $this->assertStringNotContainsString('ll_locale_nonce=', $redirect);
        $this->assertNotSame('tr_TR', $_COOKIE[LL_TOOLS_I18N_COOKIE] ?? '');
    }

    public function test_locale_switch_post_values_take_precedence_without_mixing_get_nonce(): void
    {
        $_POST = [
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => 'bad',
        ];
        $_GET = [
            'll_locale' => 'de_DE',
            'll_locale_nonce' => wp_create_nonce(ll_tools_get_locale_switch_nonce_action()),
        ];
        $_REQUEST = array_merge($_GET, $_POST);

        $this->assertSame('tr_TR', ll_tools_get_requested_switcher_locale(true));
        $this->assertFalse(ll_tools_verify_locale_switch_request_nonce());

        $_POST['ll_locale_nonce'] = wp_create_nonce(ll_tools_get_locale_switch_nonce_action());
        $_REQUEST = array_merge($_GET, $_POST);

        $this->assertSame('tr_TR', ll_tools_get_requested_switcher_locale(true));
        $this->assertTrue(ll_tools_verify_locale_switch_request_nonce());
    }

    public function test_unrelated_post_does_not_process_legacy_get_locale_switch_values(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/learn/?ll_locale=tr_TR';
        $_POST = ['unrelated_action' => 'save'];
        $_GET = [
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => wp_create_nonce(ll_tools_get_locale_switch_nonce_action()),
        ];
        $_REQUEST = array_merge($_GET, $_POST);
        $redirected = false;
        $redirect_filter = static function ($location) use (&$redirected) {
            $redirected = true;
            throw new RuntimeException('unexpected_redirect');
        };
        add_filter('wp_redirect', $redirect_filter, 10, 1);

        try {
            ll_tools_handle_locale_switch();
        } finally {
            remove_filter('wp_redirect', $redirect_filter, 10);
        }

        $this->assertFalse($redirected);
        $this->assertNotSame('tr_TR', $_COOKIE[LL_TOOLS_I18N_COOKIE] ?? '');
    }

    public function test_browser_locale_preference_skips_explicit_posted_locale(): void
    {
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de-DE,de;q=0.9';
        $_POST['ll_locale'] = 'tr_TR';
        $_REQUEST['ll_locale'] = 'tr_TR';

        $this->assertSame('', ll_tools_get_browser_locale_preference());
    }

    public function test_filter_locale_defaults_to_browser_language_when_enabled(): void
    {
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'tr-TR,tr;q=0.9,en-US;q=0.8,en;q=0.7';

        $this->assertSame('tr_TR', ll_tools_filter_locale('en_US'));
    }

    public function test_filter_locale_matches_available_german_plugin_locale(): void
    {
        $this->assertContains('de_DE', ll_tools_get_plugin_locales());

        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de-DE,de;q=0.9,en-US;q=0.8,en;q=0.7';

        $this->assertSame('de_DE', ll_tools_filter_locale('en_US'));
    }

    public function test_header_language_switcher_includes_flags(): void
    {
        ob_start();
        ll_tools_render_header_language_switcher();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('ll-tools-header-language-switcher', $html);
        $this->assertStringContainsString('ll-lang-switcher--dropdown', $html);
        $this->assertStringContainsString('ll-lang-switcher--has-secondary', $html);
        $this->assertStringContainsString('data-ll-language-switcher-more', $html);
        $this->assertStringContainsString('ll-flag', $html);
        $this->assertStringNotContainsString('ll-tools-compact-site-header', $html);
    }

    public function test_compact_site_header_is_opt_in_with_branding_and_account_access(): void
    {
        global $shortcode_tags;
        $previous_account_shortcode = $shortcode_tags['ll_account_menu'] ?? null;
        $test_logo_url = home_url('/wp-content/uploads/brand-logo.webp');
        $site_icon = static function () use ($test_logo_url): string {
            return $test_logo_url;
        };
        $front_page = self::factory()->post->create(['post_type' => 'page']);
        $lesson_page = self::factory()->post->create(['post_type' => 'page']);
        $previous_front_page = get_option('page_on_front');
        $previous_front_display = get_option('show_on_front');
        $previous_account_expansion = get_option('ll_tools_compact_header_expand_account', null);
        $account_attributes = [];
        add_shortcode('ll_account_menu', static function ($attributes) use (&$account_attributes): string {
            $account_attributes = $attributes;
            return '<nav data-test-account-menu></nav>';
        });
        add_filter('get_site_icon_url', $site_icon);

        try {
            $this->assertFalse(ll_tools_compact_site_header_is_enabled());
            update_option('ll_tools_compact_site_header', 1);
            $this->assertTrue(ll_tools_compact_site_header_is_enabled());

            update_option('show_on_front', 'page');
            update_option('page_on_front', $front_page);
            $this->go_to(home_url('/'));
            $this->assertTrue(is_front_page());
            $switcher = '<nav data-test-language-menu></nav>';
            $html = ll_tools_render_compact_site_header($switcher);

            $this->assertStringContainsString('<header class="ll-tools-header-language-switcher ll-tools-compact-site-header">', $html);
            $this->assertStringContainsString('<h1 class="ll-tools-compact-site-header__title">' . esc_html(get_bloginfo('name')) . '</h1>', $html);
            $this->assertStringContainsString('href="' . esc_url(home_url('/')) . '"', $html);
            $this->assertStringContainsString('src="' . esc_url($test_logo_url) . '"', $html);
            $this->assertStringContainsString($switcher, $html);
            $this->assertStringContainsString('<nav data-test-account-menu></nav>', $html);
            $this->assertEmpty($account_attributes);

            update_option('ll_tools_compact_header_expand_account', 1);
            $this->assertStringContainsString('<nav data-test-account-menu></nav>', ll_tools_render_compact_site_header($switcher));
            $this->assertSame('auto', $account_attributes['expand'] ?? null);

            $this->go_to(get_permalink($lesson_page));
            $lesson_header = ll_tools_render_compact_site_header($switcher);
            $this->assertStringContainsString('<span class="ll-tools-compact-site-header__title">', $lesson_header);
            $this->assertStringNotContainsString('<h1', $lesson_header);

            remove_shortcode('ll_account_menu');
            $this->assertFalse(ll_tools_compact_site_header_is_enabled());
        } finally {
            remove_filter('get_site_icon_url', $site_icon);
            delete_option('ll_tools_compact_site_header');
            if ($previous_account_expansion === null) {
                delete_option('ll_tools_compact_header_expand_account');
            } else {
                update_option('ll_tools_compact_header_expand_account', $previous_account_expansion);
            }
            update_option('page_on_front', $previous_front_page);
            update_option('show_on_front', $previous_front_display);
            if ($previous_account_shortcode !== null) {
                add_shortcode('ll_account_menu', $previous_account_shortcode);
            } else {
                remove_shortcode('ll_account_menu');
            }
        }
    }

    public function test_language_switcher_dropdown_display_renders_current_language_summary(): void
    {
        $html = ll_language_switcher_shortcode([
            'display' => 'dropdown',
            'button_label' => 'Language',
        ]);

        $this->assertStringContainsString('ll-lang-switcher--dropdown', $html);
        $this->assertStringContainsString('ll-lang-switcher__summary', $html);
        $this->assertStringContainsString('&#127760;', $html);
        $this->assertStringContainsString('ll-lang-switcher__summary-current', $html);
        $this->assertMatchesRegularExpression(
            '~<span class="ll-lang-switcher__summary-current"><span class="ll-flag" aria-hidden="true">🇺🇸</span><span class="ll-label"[^>]*>English</span></span>~u',
            $html
        );
        $this->assertStringContainsString('aria-label="Language: English"', $html);
        $this->assertStringNotContainsString('ll-lang-switcher__summary-label', $html);
        $this->assertStringNotContainsString('A/あ', $html);
        $this->assertStringContainsString('<form method="post" class="ll-lang-switcher__locale-form">', $html);
        $this->assertStringContainsString('name="ll_locale"', $html);
        $this->assertStringContainsString('name="ll_locale_nonce"', $html);
        $this->assertDoesNotMatchRegularExpression('/<a\b[^>]*href="[^"]*ll_locale/i', $html);

        $matches = [];
        $this->assertSame(1, preg_match('/name="ll_locale_nonce" value="([^"]+)"/', $html, $matches));
        $this->assertSame(1, wp_verify_nonce(html_entity_decode($matches[1], ENT_QUOTES), ll_tools_get_locale_switch_nonce_action()));
    }

    public function test_language_switcher_dropdown_keeps_its_name_and_globe_without_flags(): void
    {
        $html = ll_language_switcher_shortcode([
            'display' => 'dropdown',
            'show_flags' => '0',
        ]);

        $this->assertStringContainsString('aria-label="Language: English"', $html);
        $this->assertStringContainsString('ll-lang-switcher__summary-icon" aria-hidden="true">&#127760;', $html);
        $this->assertMatchesRegularExpression(
            '~<span class="ll-lang-switcher__summary-current"><span class="ll-label"[^>]*>English</span></span>~',
            $html
        );
        $this->assertStringNotContainsString('ll-flag', $html);
    }

    public function test_compact_header_uses_packaged_flags_and_base_language_codes(): void
    {
        $attributes = ['display' => 'dropdown', 'class' => 'll-lang-switcher--header'];
        $previous_option = get_option('ll_tools_compact_site_header', null);
        update_option('ll_tools_compact_site_header', 0);
        $ordinary_header = ll_language_switcher_shortcode($attributes);
        $this->assertStringNotContainsString('ll-lang-switcher__flag-image', $ordinary_header);
        $this->assertStringNotContainsString('ll-lang-switcher__summary-code', $ordinary_header);

        try {
            update_option('ll_tools_compact_site_header', 1);
            $html = ll_language_switcher_shortcode($attributes);
            $this->assertStringContainsString('aria-label="Language: English"', $html);
            $this->assertStringContainsString(
                '<span class="ll-flag" aria-hidden="true"><img class="ll-lang-switcher__flag-image" src="' .
                esc_url(LL_TOOLS_BASE_URL . 'media/language-flags/us.png') . '" width="24" height="16" alt=""></span>',
                $html
            );
            $this->assertMatchesRegularExpression('~<span class="ll-lang-switcher__summary-code"[^>]* aria-hidden="true"[^>]*>EN</span>~', $html);
            $this->assertFileExists(LL_TOOLS_BASE_PATH . 'media/language-flags/us.png');

            $regional = ll_tools_language_switcher_current_summary_markup('pt_BR', 'native', true, true);
            $this->assertStringContainsString('media/language-flags/br.png', $regional);
            $this->assertStringContainsString('>Português (Brasil)</span>', $regional);
            $this->assertMatchesRegularExpression('~<span class="ll-lang-switcher__summary-code"[^>]* aria-hidden="true"[^>]*>PT</span>~', $regional);
            $this->assertFileExists(LL_TOOLS_BASE_PATH . 'media/language-flags/br.png');

            $standalone = ll_language_switcher_shortcode(['display' => 'dropdown']);
            $this->assertStringNotContainsString('ll-lang-switcher__flag-image', $standalone);
            $this->assertStringNotContainsString('ll-lang-switcher__summary-code', $standalone);
            $unflagged = ll_tools_language_switcher_current_summary_markup('zz_ZZ', 'native', true, true);
            $this->assertStringNotContainsString('ll-flag', $unflagged);
            $this->assertMatchesRegularExpression('~<span class="ll-lang-switcher__summary-code"[^>]* aria-hidden="true"[^>]*>ZZ</span>~', $unflagged);
            $this->assertStringNotContainsString('ll-lang-switcher__summary-code', ll_language_switcher_shortcode($attributes + ['show_current' => '0']));
        } finally {
            if ($previous_option === null) {
                delete_option('ll_tools_compact_site_header');
            } else {
                update_option('ll_tools_compact_site_header', $previous_option);
            }
        }
    }

    public function test_language_switcher_list_defaults_to_first_three_languages_then_more_button(): void
    {
        $html = ll_language_switcher_shortcode([]);

        $more_position = strpos($html, 'data-ll-language-switcher-more');
        $secondary_start = strpos($html, 'll-lang-switcher__secondary-locale');
        $turkish_position = strpos($html, 'name="ll_locale" value="tr_TR"');
        $english_position = strpos($html, 'English');
        $german_position = strpos($html, 'name="ll_locale" value="de_DE"');
        $russian_position = strpos($html, 'name="ll_locale" value="ru_RU"');

        $this->assertStringContainsString('ll-lang-switcher--list', $html);
        $this->assertStringContainsString('ll-lang-switcher--has-secondary', $html);
        $this->assertIsInt($more_position);
        $this->assertIsInt($secondary_start);
        $this->assertIsInt($turkish_position);
        $this->assertIsInt($english_position);
        $this->assertIsInt($german_position);
        $this->assertIsInt($russian_position);
        $this->assertLessThan($more_position, $turkish_position);
        $this->assertLessThan($more_position, $english_position);
        $this->assertLessThan($more_position, $german_position);
        $this->assertGreaterThan($more_position, $secondary_start);
        $this->assertGreaterThan($secondary_start, $russian_position);
    }

    public function test_language_switcher_uses_sitewide_count_and_locale_order(): void
    {
        update_option(LL_TOOLS_LANGUAGE_SWITCHER_PRIMARY_COUNT_OPTION, 4);
        update_option(LL_TOOLS_LANGUAGE_SWITCHER_LOCALE_ORDER_OPTION, 'fr_FR,en_US,tr_TR,de_DE');

        $html = ll_language_switcher_shortcode([]);

        $more_position = strpos($html, 'data-ll-language-switcher-more');
        $french_position = strpos($html, 'name="ll_locale" value="fr_FR"');
        $english_position = strpos($html, 'English');
        $turkish_position = strpos($html, 'name="ll_locale" value="tr_TR"');
        $german_position = strpos($html, 'name="ll_locale" value="de_DE"');
        $russian_position = strpos($html, 'name="ll_locale" value="ru_RU"');

        $this->assertIsInt($more_position);
        $this->assertIsInt($french_position);
        $this->assertIsInt($english_position);
        $this->assertIsInt($turkish_position);
        $this->assertIsInt($german_position);
        $this->assertIsInt($russian_position);
        $this->assertLessThan($more_position, $french_position);
        $this->assertLessThan($more_position, $english_position);
        $this->assertLessThan($more_position, $turkish_position);
        $this->assertLessThan($more_position, $german_position);
        $this->assertLessThan($turkish_position, $french_position);
        $this->assertLessThan($german_position, $turkish_position);
        $this->assertGreaterThan($more_position, $russian_position);
    }

    public function test_language_switcher_primary_count_zero_shows_all_languages(): void
    {
        $html = ll_language_switcher_shortcode([
            'primary_count' => '0',
        ]);

        $this->assertStringNotContainsString('ll-lang-switcher--has-secondary', $html);
        $this->assertStringNotContainsString('data-ll-language-switcher-more', $html);
        $this->assertStringContainsString('name="ll_locale" value="ru_RU"', $html);
    }

    public function test_language_switcher_can_bucket_secondary_languages_after_primary_locales(): void
    {
        $html = ll_language_switcher_shortcode([
            'primary_locales' => 'tr,en,de',
        ]);

        $more_position = strpos($html, 'data-ll-language-switcher-more');
        $secondary_start = strpos($html, 'll-lang-switcher__secondary-locale');
        $turkish_position = strpos($html, 'name="ll_locale" value="tr_TR"');
        $german_position = strpos($html, 'name="ll_locale" value="de_DE"');
        $russian_position = strpos($html, 'name="ll_locale" value="ru_RU"');

        $this->assertStringContainsString('ll-lang-switcher--has-secondary', $html);
        $this->assertStringContainsString('ll-lang-switcher__more', $html);
        $this->assertStringContainsString('data-ll-language-switcher-more', $html);
        $this->assertStringContainsString('ll-lang-switcher__secondary-locale', $html);
        $this->assertIsInt($more_position);
        $this->assertIsInt($secondary_start);
        $this->assertIsInt($turkish_position);
        $this->assertIsInt($german_position);
        $this->assertIsInt($russian_position);
        $this->assertLessThan($more_position, $turkish_position);
        $this->assertLessThan($more_position, $german_position);
        $this->assertGreaterThan($more_position, $secondary_start);
        $this->assertGreaterThan($secondary_start, $russian_position);
    }

    public function test_language_switcher_modal_display_renders_dialog_controls(): void
    {
        $html = ll_language_switcher_shortcode([
            'display' => 'modal',
            'button_label' => 'Language',
        ]);

        $this->assertStringContainsString('ll-lang-switcher--modal', $html);
        $this->assertStringContainsString('data-ll-language-switcher-open', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('data-ll-language-switcher-close', $html);
        $this->assertStringContainsString('ll_locale_nonce', $html);
        $this->assertStringContainsString('<form method="post" class="ll-lang-switcher__locale-form">', $html);
    }

    public function test_language_switcher_uses_configured_locale_display_metadata(): void
    {
        $this->assertSame('Russian', ll_tools_locale_label('ru_RU', 'english'));
        $this->assertNotSame('ru_RU', ll_tools_locale_label('ru_RU', 'native'));
        $this->assertNotSame('', ll_tools_locale_flag('ru_RU'));
    }

    public function test_header_language_switcher_enqueues_assets(): void
    {
        ll_tools_maybe_enqueue_header_language_switcher_assets();

        $this->assertTrue(wp_style_is('ll-tools-language-switcher', 'enqueued'));
        $this->assertTrue(wp_script_is('ll-tools-language-switcher-js', 'enqueued'));
    }

    public function test_language_switcher_dropdown_styles_stack_above_theme_headers_and_avoid_horizontal_scroll(): void
    {
        $css = preg_replace(
            '/\s+/',
            ' ',
            (string) file_get_contents(LL_TOOLS_BASE_PATH . 'css/language-switcher.css')
        );

        $this->assertMatchesRegularExpression(
            '/\.ll-tools-header-language-switcher\s*\{[^}]*z-index:\s*99990;/',
            $css
        );
        $this->assertMatchesRegularExpression(
            '/\.ll-lang-switcher--dropdown \.ll-lang-switcher__details > \.ll-lang-switcher__list,\s*\.ll-lang-switcher--button \.ll-lang-switcher__details > \.ll-lang-switcher__list\s*\{[^}]*z-index:\s*100000;[^}]*width:\s*max-content;[^}]*max-width:\s*min\([^;]*100vw[^;]*\);[^}]*overflow-x:\s*hidden;/',
            $css
        );
        $this->assertMatchesRegularExpression(
            '/\.ll-lang-switcher--has-secondary:not\(\.ll-lang-switcher--secondary-expanded\) \.ll-lang-switcher__secondary-locale\s*\{[^}]*display:\s*none;/',
            $css
        );
        $this->assertMatchesRegularExpression(
            '/\.ll-lang-switcher--secondary-expanded \.ll-lang-switcher__more-item\s*\{[^}]*display:\s*none;/',
            $css
        );
    }

    public function test_browser_locale_preference_skips_saved_logged_in_user_locale(): void
    {
        $user_id = self::factory()->user->create();
        update_user_meta($user_id, 'locale', 'en_US');
        wp_set_current_user($user_id);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'tr-TR,tr;q=0.9,en-US;q=0.8,en;q=0.7';

        $this->assertSame('', ll_tools_get_browser_locale_preference());
        $this->assertSame('en_US', ll_tools_filter_locale('tr_TR'));
    }

    public function test_accept_language_parser_discards_explicitly_rejected_locales(): void
    {
        $this->assertSame(
            ['fr_FR', 'en_US'],
            ll_tools_get_accept_language_preferences('fr-FR;q=1,tr-TR;q=0,en-US;q=0.5')
        );
    }

    public function test_filter_locale_skips_browser_language_when_admin_setting_disables_it(): void
    {
        update_option('ll_enable_browser_language_autoswitch', 0);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'tr-TR,tr;q=0.9,en-US;q=0.8,en;q=0.7';

        $this->assertSame('en_US', ll_tools_filter_locale('en_US'));
    }

    private function captureLocaleSwitchRedirect(callable $callback): string
    {
        $redirect_url = '';
        $redirect_filter = static function ($location) use (&$redirect_url) {
            $redirect_url = (string) $location;
            throw new RuntimeException('redirect_intercepted');
        };

        add_filter('wp_redirect', $redirect_filter, 10, 1);

        try {
            $callback();
            $this->fail('Expected locale switch handler to redirect.');
        } catch (RuntimeException $e) {
            $this->assertSame('redirect_intercepted', $e->getMessage());
        } finally {
            remove_filter('wp_redirect', $redirect_filter, 10);
        }

        $this->assertNotSame('', $redirect_url);

        return $redirect_url;
    }
}
