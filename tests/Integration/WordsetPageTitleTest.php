<?php
declare(strict_types=1);

final class WordsetPageTitleTest extends LL_Tools_TestCase
{
    public function test_seeded_default_placeholder_title_renders_as_lessons(): void
    {
        $wordset = $this->upsertDefaultWordset('Default Word Set');

        $this->assertSame(
            'Lessons',
            ll_tools_get_wordset_page_display_title($wordset)
        );

        $html = ll_tools_render_wordset_page_content((int) $wordset->term_id);

        $this->assertStringContainsString('<span class="ll-wordset-menu__title">Lessons</span>', $html);
        $this->assertStringNotContainsString('<span class="ll-wordset-menu__title">Default Word Set</span>', $html);
        $this->assertStringContainsString('class="ll-wordset-hero__icon" aria-hidden="true"', $html);
        $this->assertStringNotContainsString('class="ll-wordset-hero__image"', $html);
    }

    public function test_renamed_default_wordset_keeps_its_custom_title(): void
    {
        $wordset = $this->upsertDefaultWordset('Spanish Lessons');

        $this->assertSame(
            'Spanish Lessons',
            ll_tools_get_wordset_page_display_title($wordset)
        );

        $html = ll_tools_render_wordset_page_content((int) $wordset->term_id);

        $this->assertStringContainsString('<span class="ll-wordset-menu__title">Spanish Lessons</span>', $html);
    }

    public function test_main_header_keeps_guest_actions_and_wordset_information_inside_one_disclosure(): void
    {
        $wordset = $this->upsertDefaultWordset('Spanish Lessons');
        update_term_meta($wordset->term_id, 'll_language', 'es');
        update_term_meta($wordset->term_id, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, 'en');
        update_term_meta($wordset->term_id, LL_TOOLS_WORDSET_PROFILE_BLURB_META_KEY, 'Spanish for daily conversation.');
        $image_id = self::factory()->attachment->create([
            'post_mime_type' => 'image/jpeg',
        ]);
        update_post_meta($image_id, '_wp_attached_file', 'spanish-wordset.jpg');
        update_term_meta($wordset->term_id, LL_TOOLS_WORDSET_BUTTON_IMAGE_ATTACHMENT_ID_META_KEY, $image_id);
        wp_set_current_user(0);
        update_option('ll_allow_learner_self_registration', 1);
        update_option('users_can_register', 1);

        $xpath = $this->renderWordsetXpath($wordset);
        $menu = $this->getWordsetMenu($xpath);
        $summary = $xpath->query('./summary[1]', $menu)->item(0);
        $this->assertInstanceOf(DOMElement::class, $summary);
        $this->assertSame('Spanish Lessons', $xpath->evaluate('normalize-space(.//h1/span[@class="ll-wordset-menu__title"])', $summary));
        $this->assertSame(1, $xpath->query('.//img[@class="ll-wordset-hero__image" and @alt=""]', $summary)->length);
        $this->assertSame(0, $xpath->query('.//a | .//button', $summary)->length);
        $this->assertSame(1, $xpath->query('.//nav//a[normalize-space(.)="Log in"]', $menu)->length);
        $this->assertSame(1, $xpath->query('.//nav//a[normalize-space(.)="Sign up"]', $menu)->length);
        $this->assertSame(0, $xpath->query('.//a[@aria-label="Word set tools" or @aria-label="Log out"]', $menu)->length);
        $this->assertSame(2, $xpath->query('.//dd[normalize-space(.)="es" or normalize-space(.)="en"]', $menu)->length);
        $this->assertSame(1, $xpath->query('.//p[normalize-space(.)="Spanish for daily conversation."]', $menu)->length);
        $this->assertSame(1, $xpath->query('//button[@data-ll-wordset-select-all]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-ll-wordset-selection-bar and @hidden]/button[@data-ll-wordset-select-all and @hidden]')->length);

        $embedded = $this->renderWordsetXpath($wordset, ['show_title' => false]);
        $this->assertSame(0, $embedded->query('//details[contains(@class, "ll-wordset-menu")]')->length);
        $this->assertSame(1, $embedded->query('//p[normalize-space(.)="Spanish for daily conversation."]')->length);
    }

    public function test_main_header_keeps_administrator_actions_inside_the_disclosure(): void
    {
        $wordset = $this->upsertDefaultWordset('Spanish Lessons');
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);
        $site_tools_page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
        ]);
        update_option('ll_default_site_tools_page_id', $site_tools_page_id);

        $xpath = $this->renderWordsetXpath($wordset);
        $menu = $this->getWordsetMenu($xpath);
        foreach (['Recorder', 'Site Tools'] as $label) {
            $this->assertSame(1, $xpath->query('.//nav//a[normalize-space(.)="' . $label . '"]', $menu)->length);
        }
        $this->assertSame(1, $xpath->query('.//a[normalize-space(.)="Classes"]', $menu)->length);
        $this->assertSame(1, $xpath->query('.//a[@aria-label="Log out"]', $menu)->length);
        $this->assertSame(1, $xpath->query('.//a[@aria-label="Word set tools"]', $menu)->length);
    }

    public function test_main_header_distinguishes_subscriber_and_recorder_actions(): void
    {
        $wordset = $this->upsertDefaultWordset('Spanish Lessons');
        ll_tools_register_or_refresh_audio_recorder_role();

        foreach (['subscriber' => 0, 'audio_recorder' => 1] as $role => $recorder_links) {
            wp_set_current_user(self::factory()->user->create(['role' => $role]));

            $xpath = $this->renderWordsetXpath($wordset);
            $menu = $this->getWordsetMenu($xpath);
            $this->assertSame($recorder_links, $xpath->query('.//nav//a[normalize-space(.)="Recorder"]', $menu)->length, $role);
            $this->assertSame(0, $xpath->query('.//a[normalize-space(.)="Classes" or normalize-space(.)="Site Tools"]', $menu)->length, $role);
            $this->assertSame(1, $xpath->query('.//a[@aria-label="Log out"]', $menu)->length, $role);
            $this->assertSame(1, $xpath->query('.//a[@aria-label="Word set tools"]', $menu)->length, $role);
        }
    }

    public function test_compact_site_header_separates_account_and_role_tools(): void
    {
        $wordset = $this->upsertDefaultWordset('Spanish Lessons');
        update_option('ll_tools_compact_site_header', true);
        update_option('ll_allow_learner_self_registration', 1);
        update_option('users_can_register', 1);
        update_option('ll_default_site_tools_page_id', self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
        ]));
        ll_tools_register_or_refresh_audio_recorder_role();

        $roles = [
            'guest' => [],
            'subscriber' => [],
            'audio_recorder' => ['Recorder'],
            'administrator' => ['Recorder', 'Site Tools'],
        ];
        foreach ($roles as $role => $expected_tools) {
            wp_set_current_user($role === 'guest' ? 0 : self::factory()->user->create(['role' => $role]));
            $xpath = $this->renderWordsetXpath($wordset);
            $menu = $this->getWordsetMenu($xpath, false);
            $tools = [];
            foreach ($xpath->query('.//div[@class="ll-wordset-menu__staff-actions"]/a[@class="ll-wordset-link-chip"]', $menu) as $link) {
                $tools[] = trim($link->textContent);
            }
            $this->assertSame($expected_tools, $tools, $role);
            $this->assertSame(0, $xpath->query('.//a[@aria-label="Log out" or normalize-space(.)="Log in"]', $menu)->length);

            $account = do_shortcode('[ll_account_menu]');
            $this->assertStringContainsString('ll-account-menu__trigger', $account);
            $this->assertStringNotContainsString('>Site Tools<', $account);
            if ($role === 'guest') {
                $this->assertStringContainsString('Log in', $account);
                $this->assertStringContainsString('Sign up', $account);
            } else {
                $this->assertStringContainsString('aria-label="Log out"', $account);
                $this->assertStringContainsString(esc_html(wp_get_current_user()->display_name), $account);
            }
        }
    }

    public function test_account_shortcode_provides_one_login_form_on_an_ordinary_page(): void
    {
        $query = $_GET;
        $form_render_count = $GLOBALS['wp_actions']['ll_tools_login_window_rendered'] ?? null;
        unset($GLOBALS['wp_actions']['ll_tools_login_window_rendered']);
        try {
            wp_set_current_user(0);
            $_GET['ll_tools_auth'] = 'register';
            update_option('ll_allow_learner_self_registration', 1);
            update_option('users_can_register', 1);

            $this->assertStringContainsString('ll_tools_auth=register', do_shortcode('[ll_account_menu]'));
            $this->assertStringContainsString('ll_tools_auth=register', do_shortcode('[ll_account_menu expand="auto"]'));
            $this->assertSame(5, has_action('wp_footer', 'll_tools_render_account_menu_login_fallback'));

            ob_start();
            ll_tools_render_account_menu_login_fallback();
            $form = (string) ob_get_clean();
            $this->assertStringContainsString('id="ll-tools-auth-window"', $form);
            $this->assertStringContainsString('ll-account-menu-login', $form);
            $this->assertStringContainsString('Create account', $form);

            ob_start();
            ll_tools_render_account_menu_login_fallback();
            $this->assertSame('', (string) ob_get_clean());
        } finally {
            remove_action('wp_footer', 'll_tools_render_account_menu_login_fallback', 5);
            $_GET = $query;
            if ($form_render_count === null) {
                unset($GLOBALS['wp_actions']['ll_tools_login_window_rendered']);
            } else {
                $GLOBALS['wp_actions']['ll_tools_login_window_rendered'] = $form_render_count;
            }
        }
    }

    public function test_account_shortcode_keeps_a_compact_default_and_provides_opt_in_wide_actions(): void
    {
        update_option('ll_allow_learner_self_registration', 1);
        update_option('users_can_register', 1);
        wp_set_current_user(0);

        foreach (['', ' expand="auto"', ' expand="invalid"'] as $attributes) {
            $menu = $this->getAccountMenuXpath(do_shortcode('[ll_account_menu' . $attributes . ']'));
            $this->assertSame((int) ($attributes === ' expand="auto"'), $menu->query('//nav[contains(@class,"ll-account-menu--auto")]')->length);
            $this->assertSame(1, $menu->query('//summary[not(ancestor::details[@open])]/svg[@fill="none" and @aria-hidden="true"]')->length);
            $this->assertSame(0, $menu->query('//summary/span[@class="ll-account-menu__initial"]')->length);
            $this->assertSame(2, $menu->query('//details//a[@data-ll-force-hard-nav="1"]')->length);
            $this->assertSame(2, $menu->query('//a[@data-ll-force-hard-nav="1"]')->length);
        }

        update_option('users_can_register', 0);
        $closed_registration = do_shortcode('[ll_account_menu expand="auto"]');
        $this->assertStringNotContainsString('ll_tools_auth=register', $closed_registration);
        $this->assertStringContainsString('ll_tools_auth=login', $closed_registration);
    }

    public function test_account_shortcode_badge_uppercases_the_first_username_grapheme_in_the_site_language(): void
    {
        $user_id = self::factory()->user->create([
            'role' => 'subscriber',
            'user_login' => 'ipek-account',
            'display_name' => 'Test Learner',
        ]);
        wp_set_current_user($user_id);

        $user = wp_get_current_user();
        $old_login = $user->user_login;
        $cookies = $_COOKIE;
        try {
            foreach (['en_US' => 'I', 'tr_TR' => 'İ'] as $locale => $expected) {
                $this->assertTrue(ll_tools_persist_locale_preference($locale, $user_id));
                foreach (['', ' expand="auto"'] as $attributes) {
                    $menu = $this->getAccountMenuXpath(do_shortcode('[ll_account_menu' . $attributes . ']'));
                    $this->assertSame(1, $menu->query('//summary[@class="ll-account-menu__trigger"]//svg[@class="ll-family-avatar-silhouette" and @aria-hidden="true"]')->length);
                    $this->assertSame($expected, $menu->evaluate('normalize-space(//summary//span[@data-family-initial])'));
                    $this->assertSame(1, $menu->query('//details//span[normalize-space(.)="Test Learner"]')->length);
                    $this->assertSame(1, $menu->query('//a[contains(@href,"action=logout")]')->length);
                }
            }

            // Exercise non-ASCII usernames without WordPress's ASCII signup sanitizer.
            foreach (['ışık' => 'I', "e\u{0301}mile" => "E\u{0301}"] as $login => $expected) {
                $user->user_login = $login;
                $menu = $this->getAccountMenuXpath(do_shortcode('[ll_account_menu expand="auto"]'));
                $this->assertSame($expected, $menu->evaluate('normalize-space(//summary//span[@data-family-initial])'));
            }
        } finally {
            $user->user_login = $old_login;
            $_COOKIE = $cookies;
        }
    }

    public function test_document_title_parts_fill_in_wordset_name_without_touching_site_name(): void
    {
        $wordset = $this->upsertDefaultWordset('Spanish Lessons');
        $site_name = trim(wp_strip_all_tags((string) get_bloginfo('name')));

        $parts = ll_tools_filter_wordset_page_document_title_parts([
            'title' => '',
            'site' => $site_name,
        ], $wordset);

        $this->assertSame('Spanish Lessons', $parts['title']);
        $this->assertSame($site_name, $parts['site']);
        $this->assertNotFalse(has_filter('document_title_parts', 'll_tools_filter_wordset_page_document_title_parts'));
    }

    public function test_long_profile_keeps_metadata_visible_and_the_complete_blurb_in_a_disclosure(): void
    {
        $wordset = $this->upsertDefaultWordset('Spanish Lessons');
        $blurb = str_repeat('A paragraph about this course. ', 8) . 'Final sentence.';
        $profile = ll_tools_wordset_page_render_profile_section($wordset, [
            'language_code' => 'es',
            'profile_blurb' => $blurb,
        ], true);

        $this->assertMatchesRegularExpression('~<dd>es</dd>.*<details class="ll-wordset-profile__disclosure">\s*<summary>About this word set</summary>~s', $profile);
        $this->assertStringContainsString('<p>' . $blurb . '</p>', $profile);
        $this->assertSame('', ll_tools_wordset_page_render_profile_section($wordset, [], true));
    }

    public function test_document_title_parts_do_not_override_existing_manual_title(): void
    {
        $wordset = $this->upsertDefaultWordset('Spanish Lessons');

        $parts = ll_tools_filter_wordset_page_document_title_parts([
            'title' => 'Custom Browser Title',
            'site' => 'Example Site',
        ], $wordset);

        $this->assertSame('Custom Browser Title', $parts['title']);
        $this->assertSame('Example Site', $parts['site']);
    }

    private function upsertDefaultWordset(string $name): WP_Term
    {
        $existing = get_term_by('slug', 'default-word-set', 'wordset');
        if ($existing instanceof WP_Term) {
            wp_update_term($existing->term_id, 'wordset', [
                'name' => $name,
            ]);

            $term = get_term((int) $existing->term_id, 'wordset');
            $this->assertInstanceOf(WP_Term::class, $term);

            return $term;
        }

        $created = wp_insert_term($name, 'wordset', [
            'slug' => 'default-word-set',
        ]);

        $this->assertIsArray($created);
        $this->assertFalse(is_wp_error($created));

        $term = get_term((int) ($created['term_id'] ?? 0), 'wordset');
        $this->assertInstanceOf(WP_Term::class, $term);

        return $term;
    }

    private function renderWordsetXpath(WP_Term $wordset, array $args = []): DOMXPath
    {
        $html = ll_tools_render_wordset_page_content((int) $wordset->term_id, $args);
        $document = new DOMDocument();
        $this->assertTrue($document->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING));
        return new DOMXPath($document);
    }

    private function getAccountMenuXpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $this->assertTrue($document->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING));
        return new DOMXPath($document);
    }

    private function getWordsetMenu(DOMXPath $xpath, bool $has_shared_navigation = true): DOMElement
    {
        $menus = $xpath->query('//details[contains(concat(" ", normalize-space(@class), " "), " ll-wordset-menu ")]');
        $this->assertSame(1, $menus->length);
        $menu = $menus->item(0);
        $this->assertInstanceOf(DOMElement::class, $menu);
        $this->assertFalse($menu->hasAttribute('open'));
        $this->assertSame(0, $xpath->query('.//a[@data-ll-wordset-progress-mini-root]', $menu)->length);
        $this->assertSame(1, $xpath->query('../following-sibling::a[@data-ll-wordset-progress-mini-root]', $menu)->length);
        $this->assertSame((int) $has_shared_navigation, $xpath->query('//nav[contains(@class, "ll-wordset-utility-bar--shared")]')->length);
        return $menu;
    }
}
