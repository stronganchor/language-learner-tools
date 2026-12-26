<?php
declare(strict_types=1);

final class ContentRoutesTest extends LL_Tools_TestCase
{
    private array $serverBackup;
    private array $getBackup;
    private int $userBackup;
    private WP_Rewrite $rewriteBackup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->serverBackup = $_SERVER;
        $this->getBackup = $_GET;
        $this->userBackup = get_current_user_id();
        global $wp_rewrite;
        $this->rewriteBackup = clone $wp_rewrite;
        $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        update_option('permalink_structure', '/%postname%/');
        $wp_rewrite->init();
        update_option('rewrite_rules', ll_tools_content_route_rules());
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        $_GET = $this->getBackup;
        wp_set_current_user($this->userBackup);
        global $wp_rewrite;
        $wp_rewrite = $this->rewriteBackup;
        set_query_var('ll_wordset_page', null);
        set_query_var('ll_wordset_view', null);
        unset($GLOBALS['ll_tools_content_route_request'], $GLOBALS['ll_tools_vocab_lesson_request']);
        parent::tearDown();
    }

    public function test_registration_is_constant_and_does_not_read_enabled_terms(): void
    {
        global $wp_rewrite;
        $before = $wp_rewrite->extra_rules_top;
        $queries = [];
        $watch = static function ($args) use (&$queries) { $queries[] = $args; return $args; };
        update_option('ll_vocab_lesson_wordsets', range(1000, 5000));
        add_filter('get_terms_args', $watch);
        try {
            $wp_rewrite->extra_rules_top = [];
            ll_tools_register_wordset_page_rewrite_rules();
            ll_tools_register_vocab_lesson_rewrite_rules();
            $this->assertSame(ll_tools_content_route_rules(), $wp_rewrite->extra_rules_top);
            $this->assertCount(3, $wp_rewrite->extra_rules_top);
            $this->assertSame([], $queries);
        } finally {
            remove_filter('get_terms_args', $watch);
            $wp_rewrite->extra_rules_top = $before;
        }
    }

    public function test_canonical_and_legacy_wordset_routes_preserve_query_intent_and_post_method(): void
    {
        [$wordset] = $this->fixture();
        foreach (['GET', 'HEAD', 'POST'] as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $query = $this->route('wordsets/' . $wordset->slug . '/settings', [
                'll_content_route' => 'wordset', 'll_wordset_page' => $wordset->slug, 'll_wordset_view' => 'settings',
            ]);
            $this->assertSame($wordset->slug, $query['ll_wordset_page']);
            $this->assertSame('settings', $query['ll_wordset_view']);
            set_query_var('ll_wordset_page', $query['ll_wordset_page']);
            set_query_var('ll_wordset_view', $query['ll_wordset_view']);
            $_GET = ['ll_wordset_tool' => 'categories', 'll_wordset_back' => 'https://elsewhere.invalid/'];
            $target = ll_tools_content_route_get_redirect_url();
            if ($method === 'POST') {
                $this->assertSame('', $target);
            } else {
                $expected = $_GET;
                $expected['ll_wordset_back'] = rawurlencode($expected['ll_wordset_back']);
                $this->assertSame(add_query_arg($expected, home_url('/' . $wordset->slug . '/settings/')), $target);
                $this->assertSame(wp_parse_url(home_url('/'), PHP_URL_HOST), wp_parse_url($target, PHP_URL_HOST));
            }
            $this->assertFalse(apply_filters('redirect_canonical', 'https://elsewhere.invalid/'));
        }
    }

    public function test_canonical_lesson_segment_can_use_reserved_view_name(): void
    {
        [$wordset, $category, $lesson] = $this->fixture('settings');
        $legacy = $this->route($wordset->slug . '/settings', ['pagename' => $wordset->slug . '/settings']);
        $this->assertSame('settings', $legacy['ll_wordset_view']);
        $canonical = $this->route('wordsets/' . $wordset->slug . '/lessons/settings', [
            'll_content_route' => 'lesson', 'll_vocab_lesson_wordset' => $wordset->slug,
            'll_vocab_lesson_category' => $category->slug,
        ]);
        $this->assertSame($lesson, $canonical['p']);
        $this->assertSame('ll_vocab_lesson', $canonical['post_type']);
        $this->assertSame(home_url('/wordsets/' . $wordset->slug . '/lessons/settings/'), get_permalink($lesson));
    }

    public function test_legacy_routes_accept_registered_language_and_navigation_query_vars(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        $query = $this->route($wordset->slug . '/settings', [
            'pagename' => $wordset->slug . '/settings', 'lang' => 'de', 'll_wordset_tool' => 'categories',
        ]);
        $this->assertSame($wordset->slug, $query['ll_wordset_page']);
        $this->assertSame('settings', $query['ll_wordset_view']);
        $this->assertSame('de', $query['lang']);
        $this->assertSame('categories', $query['ll_wordset_tool']);
        $query = $this->route($wordset->slug . '/' . $category->slug, [
            'pagename' => $wordset->slug . '/' . $category->slug, 'lang' => 'de',
        ]);
        $this->assertSame($lesson, $query['p']);
        $this->assertSame('de', $query['lang']);
        foreach ([['name' => $wordset->slug, 'post_type' => 'll_teacher_class'], ['pagename' => $wordset->slug, 'wordset' => 'archive']] as $other) {
            $this->assertSame($other, $this->route($wordset->slug, $other));
        }
    }

    public function test_legacy_lesson_redirects_and_canonical_request_does_not_loop(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        $legacy = $this->route($wordset->slug . '/' . $category->slug, ['pagename' => $wordset->slug . '/' . $category->slug]);
        $this->assertSame($lesson, $legacy['p']);
        $this->go_to(add_query_arg(['post_type' => 'll_vocab_lesson', 'p' => $lesson], home_url('/')));
        $_GET = ['mode' => 'learning', 'lang' => 'de'];
        $this->setPath('wordsets/' . $wordset->slug . '/lessons/' . $category->slug);
        $target = ll_tools_content_route_get_redirect_url();
        $this->assertSame(add_query_arg($_GET, get_permalink($lesson)), $target);
        $_SERVER['REQUEST_URI'] = (string) wp_parse_url($target, PHP_URL_PATH) . '?' . (string) wp_parse_url($target, PHP_URL_QUERY);
        $this->assertSame('', ll_tools_content_route_get_redirect_url());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->setPath('wordsets/' . $wordset->slug . '/lessons/' . $category->slug);
        $this->assertSame('', ll_tools_content_route_get_redirect_url());
    }

    public function test_real_legacy_page_and_post_are_not_claimed(): void
    {
        [$wordset] = $this->fixture();
        foreach (['page', 'post'] as $type) {
            $id = self::factory()->post->create(['post_type' => $type, 'post_status' => 'publish', 'post_name' => $wordset->slug]);
            $query = ['pagename' => $wordset->slug];
            $this->assertSame($query, $this->route($wordset->slug, $query));
            wp_delete_post($id, true);
        }
    }

    public function test_namespace_page_wins_and_both_content_types_use_query_fallback(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        $parent = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'wordsets']);
        $child = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $wordset->slug, 'post_parent' => $parent]);
        $query = $this->route('wordsets/' . $wordset->slug, ['ll_content_route' => 'wordset', 'll_wordset_page' => $wordset->slug]);
        $this->assertSame($child, $query['page_id']);
        $this->assertArrayNotHasKey('ll_wordset_page', $query);
        $this->assertSame(home_url('/' . $wordset->slug . '/'), ll_tools_get_wordset_page_view_url($wordset));
        $this->assertSame(home_url('/' . $wordset->slug . '/' . $category->slug . '/'), get_permalink($lesson));
        self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $wordset->slug]);
        $this->assertSame(add_query_arg('ll_wordset_page', $wordset->slug, home_url('/')), ll_tools_get_wordset_page_view_url($wordset));
        $this->assertSame(add_query_arg(['post_type' => 'll_vocab_lesson', 'p' => $lesson], home_url('/')), get_permalink($lesson));
        $missing = $this->route('wordsets/' . $wordset->slug . '/settings', [
            'll_content_route' => 'wordset', 'll_wordset_page' => $wordset->slug, 'll_wordset_view' => 'settings',
        ]);
        $this->assertSame('404', $missing['error']);
        $this->assertArrayNotHasKey('ll_wordset_page', $missing);
    }

    public function test_existing_embed_and_quiz_routes_are_untouched_even_for_matching_wordsets(): void
    {
        [$wordset] = $this->fixture();
        wp_update_term($wordset->term_id, 'wordset', ['slug' => 'embed']);
        $embed = ['embed_category' => 'animals'];
        $this->assertSame($embed, $this->route('embed/animals', $embed));
        $quiz = ['ll_quiz_page' => 'animals'];
        $this->assertSame($quiz, $this->route('quiz/animals', $quiz));
    }

    public function test_post_using_canonical_prefix_keeps_its_permalink(): void
    {
        [$wordset] = $this->fixture();
        update_option('permalink_structure', '/wordsets/%postname%/');
        $post = self::factory()->post->create(['post_type' => 'post', 'post_status' => 'publish', 'post_name' => $wordset->slug]);
        $this->assertSame(home_url('/wordsets/' . $wordset->slug . '/'), get_permalink($post));
        $this->assertSame(home_url('/' . $wordset->slug . '/'), ll_tools_get_wordset_page_view_url($wordset));
        $query = $this->route('wordsets/' . $wordset->slug, ['ll_content_route' => 'wordset', 'll_wordset_page' => $wordset->slug]);
        $this->assertSame($post, $query['p']);
        $this->assertSame('post', $query['post_type']);
        $this->assertArrayNotHasKey('ll_wordset_page', $query);
    }

    public function test_same_named_post_under_another_permalink_base_is_not_a_legacy_path_conflict(): void
    {
        [$wordset] = $this->fixture();
        update_option('permalink_structure', '/blog/%postname%/');
        $post = self::factory()->post->create(['post_type' => 'post', 'post_status' => 'publish', 'post_name' => $wordset->slug]);
        $this->assertSame(home_url('/blog/' . $wordset->slug . '/'), get_permalink($post));
        $query = $this->route($wordset->slug, ['pagename' => $wordset->slug]);
        $this->assertSame($wordset->slug, $query['ll_wordset_page']);
        $this->assertNull(ll_tools_content_route_conflicting_post($wordset->slug));
        $this->assertSame($post, ll_tools_content_route_conflicting_post('blog/' . $wordset->slug)->ID);
    }

    public function test_explicit_conflict_override_routes_only_the_enabled_wordset(): void
    {
        [$wordset] = $this->fixture();
        self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'wordsets']);
        self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $wordset->slug]);
        self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'unrelated-page']);
        add_filter('ll_tools_wordset_page_allow_conflict', '__return_true');
        try {
            $this->assertSame(home_url('/' . $wordset->slug . '/'), ll_tools_get_wordset_page_view_url($wordset));
            foreach ([$wordset->slug, 'wordsets/' . $wordset->slug] as $path) {
                $input = $path === $wordset->slug ? ['pagename' => $path]
                    : ['ll_content_route' => 'wordset', 'll_wordset_page' => $wordset->slug];
                $this->assertSame($wordset->slug, $this->route($path, $input)['ll_wordset_page']);
            }
            $other = ['pagename' => 'unrelated-page'];
            $this->assertSame($other, $this->route('unrelated-page', $other));
            update_option('ll_vocab_lesson_wordsets', []);
            $legacy = ['pagename' => $wordset->slug];
            $this->assertSame($legacy, $this->route($wordset->slug, $legacy));
        } finally {
            remove_filter('ll_tools_wordset_page_allow_conflict', '__return_true');
        }
    }

    public function test_explicit_pretty_route_veto_keeps_query_fallback_usable(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        add_filter('ll_tools_wordset_page_allow_conflict', '__return_false');
        try {
            $this->assertStringContainsString('ll_wordset_page=', ll_tools_get_wordset_page_view_url($wordset));
            $input = ['ll_content_route' => 'wordset', 'll_wordset_page' => $wordset->slug];
            $this->assertSame('404', $this->route('wordsets/' . $wordset->slug, $input)['error']);
            $legacy = $wordset->slug . '/' . $category->slug;
            $this->assertSame($lesson, $this->route($legacy, ['pagename' => $legacy])['p']);
            $this->assertStringContainsString('post_type=ll_vocab_lesson', get_permalink($lesson));
            $_GET = ['ll_wordset_page' => $wordset->slug];
            $this->assertSame($_GET, $this->route('', $_GET));
        } finally {
            remove_filter('ll_tools_wordset_page_allow_conflict', '__return_false');
        }
    }

    public function test_disabled_wordsets_and_unpublished_lessons_do_not_gain_pretty_routes(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        wp_update_post(['ID' => $lesson, 'post_status' => 'draft']);
        $this->assertSame('404', $this->route($wordset->slug . '/' . $category->slug, ['pagename' => $wordset->slug . '/' . $category->slug])['error']);
        update_option('ll_vocab_lesson_wordsets', []);
        $query = ['pagename' => $wordset->slug];
        $this->assertSame($query, $this->route($wordset->slug, $query));
        $canonical = $this->route('wordsets/' . $wordset->slug, ['ll_content_route' => 'wordset', 'll_wordset_page' => $wordset->slug]);
        $this->assertSame('404', $canonical['error']);
        $this->assertArrayNotHasKey('ll_wordset_page', $canonical);
    }

    public function test_private_wordset_and_lesson_never_disclose_redirect_destination(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        update_term_meta($wordset->term_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        set_query_var('ll_wordset_page', $wordset->slug);
        $this->setPath('wordsets/' . $wordset->slug);
        $this->assertSame('', ll_tools_content_route_get_redirect_url());
        set_query_var('ll_wordset_page', null);
        $this->go_to(add_query_arg(['post_type' => 'll_vocab_lesson', 'p' => $lesson], home_url('/')));
        $this->setPath('wordsets/' . $wordset->slug . '/lessons/' . $category->slug);
        $this->assertSame('', ll_tools_content_route_get_redirect_url());
        ll_tools_vocab_lesson_enforce_frontend_access();
        $this->assertTrue(is_404());
    }

    public function test_missing_or_changed_rules_fall_back_without_stale_request_cache(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        $this->assertTrue(ll_tools_wordset_page_has_rewrite_routes($wordset->slug));
        update_option('rewrite_rules', []);
        $this->assertFalse(ll_tools_wordset_page_has_rewrite_routes($wordset->slug));
        $this->assertStringContainsString('ll_wordset_page=', ll_tools_get_wordset_page_view_url($wordset));
        $this->assertStringContainsString('post_type=ll_vocab_lesson', get_permalink($lesson));
        update_option('rewrite_rules', ll_tools_content_route_rules());
        $this->assertTrue(ll_tools_wordset_page_has_rewrite_routes($wordset->slug));
        update_option('permalink_structure', '');
        $this->assertStringContainsString('ll_wordset_page=', ll_tools_get_wordset_page_view_url($wordset));
    }

    public function test_request_paths_and_redirects_respect_subdirectory_and_origin(): void
    {
        $home = get_option('home');
        try {
            update_option('home', 'https://example.org:8443/site');
            $_SERVER['REQUEST_URI'] = '/site/example/settings/?lang=de';
            $this->assertSame('example/settings', ll_tools_content_route_request_path());
            $this->assertSame('https://example.org:8443/site/example/settings/?lang=de', ll_tools_wordset_page_current_url());
            foreach (['https://example.org/site/', 'http://example.org:8443/site/', 'https://other.example:8443/site/'] as $url) {
                $this->assertSame('', ll_tools_wordset_page_normalize_same_origin_url($url));
            }
            foreach (['//other.example/site/example', '/other/example', '/site/a%2fb/c', '/site/a/../b', '/site/a//b'] as $uri) {
                $_SERVER['REQUEST_URI'] = $uri;
                $this->assertSame('', ll_tools_content_route_request_path(), $uri);
                $query = ll_tools_route_content_request(['ll_content_route' => 'wordset', 'll_wordset_page' => 'example']);
                $this->assertSame('404', $query['error']);
                $this->assertArrayNotHasKey('ll_wordset_page', $query);
            }
        } finally {
            update_option('home', $home);
        }
    }

    public function test_wordpress_parses_new_and_bookmarked_routes_without_canonical_interference(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        foreach ([$wordset->slug, 'wordsets/' . $wordset->slug] as $path) {
            $this->go_to(home_url('/' . $path . '/'));
            $this->assertSame($wordset->slug, get_query_var('ll_wordset_page'));
            $this->assertNull(redirect_canonical(null, false));
        }
        foreach ([$wordset->slug . '/' . $category->slug, 'wordsets/' . $wordset->slug . '/lessons/' . $category->slug] as $path) {
            $this->go_to(home_url('/' . $path . '/'));
            $this->assertTrue(is_singular('ll_vocab_lesson'), $path);
            $this->assertSame($lesson, get_queried_object_id());
            $this->assertNull(redirect_canonical(null, false));
        }
    }

    public function test_root_relative_back_targets_preserve_intent_without_allowing_other_origins(): void
    {
        $home = get_option('home');
        try {
            update_option('home', 'https://example.org:8443/site');
            $relative = '/some/path/?intent=kept&next=%2Fother%2F';
            $absolute = 'https://example.org:8443' . $relative;
            $this->assertSame($absolute, ll_tools_wordset_page_normalize_same_origin_url($relative));
            $this->assertSame(
                add_query_arg('ll_wordset_back', rawurlencode($absolute), home_url('/wordsets/test/classes/')),
                ll_tools_wordset_page_with_back_url(home_url('/wordsets/test/classes/'), $relative)
            );
            foreach ([
                '//other.example/path/', '//example.org:8443/path/', '/\\other.example/path/',
                '/%5cother.example/path/', '/%2fother.example/path/',
                'https://other.example/path/', 'http://example.org:8443/path/',
                'https://example.org/path/', 'javascript:alert(1)', 'data:text/html,example',
            ] as $url) {
                $this->assertSame('', ll_tools_wordset_page_normalize_same_origin_url($url), $url);
            }
        } finally {
            update_option('home', $home);
        }
    }

    public function test_legacy_lesson_survives_wordpress_attachment_candidate_rewrite(): void
    {
        global $wp_rewrite;
        [$wordset, $category, $lesson] = $this->fixture();
        ll_tools_register_wordset_page_rewrite_rules();
        $wp_rewrite->flush_rules(false);
        $this->go_to(home_url('/' . $wordset->slug . '/' . $category->slug . '/'));
        $this->assertTrue(is_singular('ll_vocab_lesson'), wp_json_encode($GLOBALS['wp']->query_vars));
        $this->assertSame($lesson, get_queried_object_id());
    }

    public function test_real_attachment_using_legacy_lesson_shape_keeps_its_url(): void
    {
        [$wordset, $category] = $this->fixture();
        $parent = self::factory()->post->create(['post_type' => 'post', 'post_status' => 'publish', 'post_name' => $wordset->slug]);
        $attachment = self::factory()->attachment->create(['post_parent' => $parent, 'post_name' => $category->slug, 'post_status' => 'inherit']);
        $path = $wordset->slug . '/' . $category->slug;
        $this->assertSame(home_url('/' . $path . '/'), get_permalink($attachment));
        $this->assertSame($attachment, ll_tools_content_route_conflicting_post($path)->ID);
        $query = ['attachment' => $category->slug];
        $this->assertSame($query, $this->route($path, $query));
    }

    public function test_private_legacy_shortcode_page_does_not_redirect_and_public_alias_does(): void
    {
        [$wordset] = $this->fixture();
        $page = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish',
            'post_name' => $wordset->slug, 'post_content' => '[wordset_page]']);
        $this->go_to(add_query_arg('page_id', $page, home_url('/')));
        $this->setPath($wordset->slug);
        $this->assertSame(ll_tools_get_wordset_page_view_url($wordset), ll_tools_get_wordset_page_shortcode_legacy_redirect_url());
        update_term_meta($wordset->term_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $this->assertSame('', ll_tools_get_wordset_page_shortcode_legacy_redirect_url());
    }

    public function test_real_attachment_using_canonical_view_shape_keeps_attachment_query_flags(): void
    {
        global $wp_rewrite;
        [$wordset] = $this->fixture();
        update_option('permalink_structure', '/wordsets/%postname%/');
        $wp_rewrite->init();
        $parent = self::factory()->post->create([
            'post_type' => 'post', 'post_status' => 'publish', 'post_name' => $wordset->slug,
        ]);
        $attachment = self::factory()->attachment->create([
            'post_parent' => $parent, 'post_name' => 'settings', 'post_status' => 'inherit',
        ]);
        $url = home_url('/wordsets/' . $wordset->slug . '/settings/');
        $this->assertSame($url, get_permalink($attachment));
        $this->assertNull(ll_tools_content_route_conflicting_post('wordsets/unrelated-parent/settings'));
        $this->assertNull(ll_tools_content_route_conflicting_post('unrelated-prefix/' . $wordset->slug . '/settings'));
        ll_tools_register_wordset_page_rewrite_rules();
        $wp_rewrite->flush_rules(false);
        $this->go_to($url);
        $this->assertTrue(is_attachment(), wp_json_encode($GLOBALS['wp']->query_vars));
        $this->assertTrue(is_singular('attachment'));
        $this->assertSame($attachment, get_queried_object_id());
        $this->assertSame($attachment, (int) get_query_var('attachment_id'));
        $this->assertFalse(ll_tools_is_wordset_page_context());
        $this->assertSame('', ll_tools_content_route_get_redirect_url());
    }

    public function test_migration_removes_old_rules_and_does_not_flush_again_after_success(): void
    {
        global $wp_rewrite;
        $original = clone $wp_rewrite;
        $flushes = 0;
        $watch = static function ($rules) use (&$flushes) { ++$flushes; return $rules; };
        add_filter('rewrite_rules_array', $watch);
        try {
            delete_option('ll_tools_content_routes_version');
            set_transient('ll_tools_vocab_lesson_flush_rewrite', 1);
            update_option('rewrite_rules', ['^retired/?$' => 'index.php?ll_wordset_page=retired']);
            ll_tools_register_wordset_page_rewrite_rules();
            ll_tools_content_routes_maybe_upgrade();
            $this->assertSame('1', get_option('ll_tools_content_routes_version'));
            $this->assertFalse(get_transient('ll_tools_vocab_lesson_flush_rewrite'));
            $this->assertTrue(ll_tools_wordset_page_has_rewrite_routes('any'));
            $this->assertArrayNotHasKey('^retired/?$', get_option('rewrite_rules'));
            $after = $flushes;
            $this->assertGreaterThan(0, $after);
            ll_tools_content_routes_maybe_upgrade();
            $this->assertSame($after, $flushes);
        } finally {
            remove_filter('rewrite_rules_array', $watch);
            $wp_rewrite = $original;
        }
    }

    public function test_incomplete_migration_keeps_retry_marker_and_does_not_claim_success(): void
    {
        global $wp_rewrite;
        $original = clone $wp_rewrite;
        $omit = static function ($rules) {
            foreach (ll_tools_content_route_rules() as $pattern => $target) {
                unset($rules[$pattern]);
            }
            return $rules;
        };
        add_filter('rewrite_rules_array', $omit);
        try {
            delete_option('ll_tools_content_routes_version');
            set_transient('ll_tools_vocab_lesson_flush_rewrite', 1);
            ll_tools_content_routes_maybe_upgrade();
            $this->assertFalse(get_option('ll_tools_content_routes_version'));
            $this->assertSame(1, (int) get_transient('ll_tools_vocab_lesson_flush_rewrite'));
            $this->assertFalse(ll_tools_wordset_page_has_rewrite_routes('any'));
        } finally {
            remove_filter('rewrite_rules_array', $omit);
            $wp_rewrite = $original;
        }
    }

    public function test_plain_permalinks_defer_migration_without_repeated_flushes(): void
    {
        $flushes = 0;
        $watch = static function ($rules) use (&$flushes) { ++$flushes; return $rules; };
        add_filter('rewrite_rules_array', $watch);
        try {
            update_option('permalink_structure', '');
            delete_option('ll_tools_content_routes_version');
            ll_tools_content_routes_maybe_upgrade();
            ll_tools_content_routes_maybe_upgrade();
            $this->assertSame(0, $flushes);
            $this->assertFalse(get_option('ll_tools_content_routes_version'));
        } finally {
            remove_filter('rewrite_rules_array', $watch);
        }
    }

    public function test_wordset_selection_and_slug_changes_do_not_require_rewrite_flushes(): void
    {
        [$wordset] = $this->fixture();
        delete_transient('ll_tools_vocab_lesson_flush_rewrite');
        update_option('ll_vocab_lesson_wordsets', []);
        $this->assertFalse(get_transient('ll_tools_vocab_lesson_flush_rewrite'));
        $this->assertTrue(ll_tools_ensure_vocab_lessons_enabled_for_wordset((int) $wordset->term_id));
        $this->assertFalse(get_transient('ll_tools_vocab_lesson_flush_rewrite'));
        wp_update_term($wordset->term_id, 'wordset', ['slug' => $wordset->slug . '-renamed']);
        $this->assertFalse(get_transient('ll_tools_vocab_lesson_flush_rewrite'));
        $updated = get_term($wordset->term_id, 'wordset');
        $query = $this->route('wordsets/' . $updated->slug, [
            'll_content_route' => 'wordset', 'll_wordset_page' => $updated->slug,
        ]);
        $this->assertSame($updated->slug, $query['ll_wordset_page']);
    }

    public function test_missing_conflict_names_are_primed_in_bounded_batches_and_reused(): void
    {
        global $wpdb;
        $prefix = 'absent-' . wp_generate_uuid4() . '-';
        $paths = array_map(static fn($i) => 'wordsets/example/lessons/' . $prefix . $i, range(1, 205));
        $queries = [];
        $watch = static function ($sql) use (&$queries, $wpdb) {
            if (str_contains($sql, $wpdb->posts)) { $queries[] = $sql; }
            return $sql;
        };
        add_filter('query', $watch);
        try {
            ll_tools_content_route_prime_conflict_paths(array_merge($paths, [$paths[0]]));
            $this->assertCount(3, $queries);
            foreach ($queries as $sql) {
                $this->assertStringStartsWith('SELECT DISTINCT post_name', $sql);
                preg_match('/post_name IN \(([^)]+)\)/', $sql, $matches);
                $this->assertLessThanOrEqual(100, count(explode(',', $matches[1])));
            }
            $queries = [];
            foreach ($paths as $path) { $this->assertNull(ll_tools_content_route_conflicting_post($path)); }
            ll_tools_content_route_prime_conflict_paths($paths);
            $this->assertSame([], $queries, 'Negative proofs avoid repeated core hierarchy reads.');
        } finally { remove_filter('query', $watch); }
    }

    public function test_conflict_name_priming_retains_hierarchy_and_actual_permalink_checks(): void
    {
        $parent = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'route-parent']);
        $child = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'route-child', 'post_parent' => $parent]);
        $post = self::factory()->post->create(['post_type' => 'post', 'post_status' => 'publish', 'post_name' => 'route-leaf']);
        ll_tools_content_route_prime_conflict_paths(['route-parent/route-child', 'other/route-child', 'route-leaf', 'other/route-leaf']);
        $this->assertSame($child, ll_tools_content_route_conflicting_post('route-parent/route-child')->ID);
        $this->assertNull(ll_tools_content_route_conflicting_post('other/route-child'));
        $this->assertSame($post, ll_tools_content_route_conflicting_post('route-leaf')->ID);
        $this->assertNull(ll_tools_content_route_conflicting_post('other/route-leaf'));
    }

    public function test_numeric_conflict_names_are_not_mistaken_for_missing_string_results(): void
    {
        global $wp_rewrite;
        update_option('permalink_structure', '/wordsets/example/lessons/%postname%/');
        $wp_rewrite->init();
        $post = self::factory()->post->create(['post_type' => 'post', 'post_status' => 'publish', 'post_name' => '2026']);
        $this->assertSame('2026', get_post_field('post_name', $post));
        $path = 'wordsets/example/lessons/2026';
        $this->assertSame($post, ll_tools_content_route_conflicting_post($path)->ID);
        ll_tools_content_route_prime_conflict_paths([$path]);
        $this->assertSame($post, ll_tools_content_route_conflicting_post($path)->ID);
    }

    public function test_missing_conflict_proof_expires_after_post_creation_and_rename(): void
    {
        $slug = 'new-route-' . wp_generate_uuid4();
        ll_tools_content_route_prime_conflict_paths([$slug, $slug . '-renamed']);
        $this->assertNull(ll_tools_content_route_conflicting_post($slug));
        $page = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug]);
        $this->assertSame($page, ll_tools_content_route_conflicting_post($slug)->ID);
        wp_update_post(['ID' => $page, 'post_name' => $slug . '-renamed']);
        $this->assertNull(ll_tools_content_route_conflicting_post($slug));
        $this->assertSame($page, ll_tools_content_route_conflicting_post($slug . '-renamed')->ID);
        wp_delete_post($page, true);
        $this->assertNull(ll_tools_content_route_conflicting_post($slug . '-renamed'));
    }

    public function test_failed_conflict_prime_does_not_hide_an_existing_page(): void
    {
        global $wpdb;
        $page = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'failed-prime-' . wp_generate_uuid4()]);
        $slug = get_post_field('post_name', $page);
        $injected = false;
        $fail = static function ($sql) use (&$injected) {
            if (str_starts_with($sql, 'SELECT DISTINCT post_name')) {
                $injected = true;
                return 'SELECT * FROM ll_tools_missing_route_prime_table';
            }
            return $sql;
        };
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { ll_tools_content_route_prime_conflict_paths([$slug]); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($suppressed); }
        $this->assertTrue($injected);
        $this->assertSame($page, ll_tools_content_route_conflicting_post($slug)->ID);
    }

    public function test_conflict_prime_does_not_publish_proofs_across_a_reentrant_post_mutation(): void
    {
        $slug = 'concurrent-prime-' . wp_generate_uuid4();
        $page = 0;
        $mutate = static function ($sql) use ($slug, &$page) {
            if (!$page && str_starts_with($sql, 'SELECT DISTINCT post_name')) {
                // The stale query sees no row even though a hook created one.
                $page = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug]);
                return $sql . ' AND 1=0';
            }
            return $sql;
        };
        add_filter('query', $mutate);
        try { ll_tools_content_route_prime_conflict_paths([$slug]); }
        finally { remove_filter('query', $mutate); }
        $this->assertGreaterThan(0, $page);
        $this->assertSame($page, ll_tools_content_route_conflicting_post($slug)->ID);
    }

    public function test_legacy_redirects_skip_exhausted_static_cache_budget_and_rebuild_leases(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        $this->withStaticCacheAdmission(function () use ($wordset, $category, $lesson): void {
            $this->assertTrue(ll_tools_public_static_cache_reserve_miss()['allowed']);
            $writes = [];
            $watch = static function ($sql) use (&$writes) {
                if (preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i', $sql)
                    && (strpos($sql, LL_TOOLS_PUBLIC_STATIC_CACHE_REBUILD_LOCK_OPTION_PREFIX) !== false
                        || strpos($sql, 'll_public_static_miss_') !== false)) {
                    $writes[] = $sql;
                }
                return $sql;
            };
            add_filter('query', $watch);
            try {
                foreach (['wordset', 'lesson'] as $type) {
                    foreach (['GET', 'HEAD'] as $method) {
                        $this->go_to($type === 'wordset'
                            ? home_url('/wordsets/' . $wordset->slug . '/')
                            : add_query_arg(['post_type' => 'll_vocab_lesson', 'p' => $lesson], home_url('/')));
                        $_GET = [];
                        $_SERVER['REQUEST_METHOD'] = $method;
                        $this->setPath('wordsets/' . $wordset->slug . ($type === 'lesson' ? '/lessons/' . $category->slug : ''));
                        $target = $type === 'wordset' ? ll_tools_get_wordset_page_view_url($wordset) : get_permalink($lesson);
                        $this->assertSame($target, ll_tools_content_route_get_redirect_url());
                        $this->assertTrue(ll_tools_is_cacheable_public_static_request());
                        $denial = null;
                        try { ll_tools_serve_public_static_cache(); }
                        catch (RuntimeException $error) { $denial = $error->getMessage(); }
                        $this->assertNull($denial, 'A validated redirect must not be denied by the exhausted HTML-build quota.');
                        $this->assertSame($target, ll_tools_content_route_get_redirect_url());
                        $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
                    }
                }
                $this->assertSame([], $writes, 'Redirects must not reserve/refund counters or acquire/release rebuild leases.');
                $this->assertSame(1, ll_tools_public_ajax_counter_status('ll_public_static_miss_ip_', '203.0.113.209', 1, 60)['count']);
                $this->assertSame(1, ll_tools_public_ajax_counter_status('ll_public_static_miss_site_', 'site', 1, 60)['count']);
            } finally {
                remove_filter('query', $watch);
            }
        });
    }

    public function test_canonical_pages_keep_static_cache_admission_and_owned_rebuild_leases(): void
    {
        [$wordset] = $this->fixture();
        $this->withStaticCacheAdmission(function () use ($wordset): void {
            $this->go_to(home_url('/' . $wordset->slug . '/'));
            $_GET = [];
            $this->assertSame('', ll_tools_content_route_get_redirect_url());
            $this->assertTrue(ll_tools_is_cacheable_public_static_request());
            $key = ll_tools_public_static_cache_key();
            $this->assertTrue(ll_tools_public_static_cache_reserve_miss()['allowed']);
            $denial = null;
            try { ll_tools_serve_public_static_cache(); }
            catch (RuntimeException $error) { $denial = $error->getMessage(); }
            $this->assertSame('response-429', $denial, 'Canonical HTML generation still needs cold-work admission.');
            $this->assertSame('', ll_tools_public_static_cache_get_rebuild_lease_value($key));
            ll_tools_public_ajax_reset_counter('ll_public_static_miss_ip_', '203.0.113.209');
            ll_tools_public_ajax_reset_counter('ll_public_static_miss_site_', 'site');
            ll_tools_serve_public_static_cache();
            $context = $GLOBALS['ll_tools_public_static_cache_request'] ?? [];
            $this->assertTrue($context['active'] ?? false);
            $this->assertSame($key, $context['key']);
            $this->assertTrue(ll_tools_public_static_cache_owns_rebuild_lock($key, $context['lease_value']));
            $this->assertSame(1, ll_tools_public_ajax_counter_status('ll_public_static_miss_ip_', '203.0.113.209', 1, 60)['count']);
        });
    }

    public function test_legacy_redirect_takes_precedence_over_existing_cached_html(): void
    {
        [$wordset] = $this->fixture();
        $this->withStaticCacheAdmission(function () use ($wordset): void {
            $this->go_to(home_url('/wordsets/' . $wordset->slug . '/'));
            $_GET = [];
            $this->setPath('wordsets/' . $wordset->slug);
            $identity = ll_tools_public_static_cache_request_identity();
            $this->assertIsArray($identity);
            $file = ll_tools_public_static_cache_file_path(ll_tools_public_static_cache_key($identity));
            $this->assertTrue(wp_mkdir_p(dirname($file)));
            $html = '<!doctype html><html><body>' . str_repeat('Previously cached legacy wordset. ', 30) . '</body></html>';
            $this->assertNotFalse(file_put_contents($file, ll_tools_public_static_cache_prepare_html_for_storage($html, $identity)));
            $this->assertTrue(ll_tools_public_static_cache_file_is_fresh($file, ll_tools_public_static_cache_ttl()));
            $this->assertSame($html, ll_tools_public_static_cache_read_prepared_file($file, $identity));
            // Cached output refreshes nonces before sending/exiting. Interrupt
            // that path so a regression fails this test instead of the process.
            $read_cached_output = static function (): void { throw new RuntimeException('unexpected-cached-output'); };
            add_filter('nonce_life', $read_cached_output, PHP_INT_MAX);
            try {
                $failure = null;
                try { ll_tools_serve_public_static_cache(); }
                catch (RuntimeException $error) { $failure = $error->getMessage(); }
                $this->assertNull($failure, 'A warm legacy cache must not suppress the canonical redirect.');
                $this->assertSame(ll_tools_get_wordset_page_view_url($wordset), ll_tools_content_route_get_redirect_url());
                $this->assertSame(0, ll_tools_public_ajax_counter_status('ll_public_static_miss_ip_', '203.0.113.209', 1, 60)['count']);
                $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
            } finally {
                remove_filter('nonce_life', $read_cached_output, PHP_INT_MAX);
                wp_delete_file($file);
            }
        });
    }

    public function test_redirect_cache_bypass_preserves_nonpublic_and_nonredirect_request_guards(): void
    {
        [$wordset, $category, $lesson] = $this->fixture();
        $this->withStaticCacheAdmission(function () use ($wordset, $category, $lesson): void {
            foreach (['private', 'preview', 'preview-only', 'password', 'post', 'real-page'] as $case) {
                $_SERVER['REQUEST_METHOD'] = 'GET';
                update_term_meta($wordset->term_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, $case === 'private' ? 'private' : 'public');
                update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, $case === 'preview-only' ? '1' : '0');
                wp_update_post(['ID' => $lesson, 'post_password' => $case === 'password' ? 'route-secret' : '']);
                $page = 0;
                if ($case === 'real-page') {
                    $page = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $wordset->slug]);
                    ll_tools_register_wordset_page_rewrite_rules();
                    $GLOBALS['wp_rewrite']->flush_rules(false);
                    $this->go_to(home_url('/' . $wordset->slug . '/'));
                    $this->assertSame($page, get_queried_object_id());
                } else {
                    $this->go_to(add_query_arg(['post_type' => 'll_vocab_lesson', 'p' => $lesson], home_url('/')));
                    $this->setPath('wordsets/' . $wordset->slug . '/lessons/' . $category->slug);
                }
                $_GET = [];
                $_SERVER['REQUEST_METHOD'] = $case === 'post' ? 'POST' : 'GET';
                if ($case === 'preview') { $GLOBALS['wp_query']->is_preview = true; }
                if (in_array($case, ['private', 'preview-only'], true)) {
                    ll_tools_vocab_lesson_enforce_frontend_access();
                    $this->assertTrue(is_404());
                }
                $target = ll_tools_content_route_get_redirect_url();
                if ($case === 'password') {
                    $this->assertSame(get_permalink($lesson), $target, 'Existing password-page canonicalization stays unchanged.');
                    $this->assertTrue(post_password_required(get_post($lesson)));
                } else {
                    $this->assertSame('', $target, $case);
                }
                $this->assertFalse(ll_tools_is_cacheable_public_static_request(), $case);
                ll_tools_serve_public_static_cache();
                $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS, $case);
                if ($page > 0) { wp_delete_post($page, true); }
            }
            $this->assertSame(0, ll_tools_public_ajax_counter_status('ll_public_static_miss_ip_', '203.0.113.209', 1, 60)['count']);
        });
    }

    private function withStaticCacheAdmission(callable $test): void
    {
        $buffer_level = ob_get_level();
        $_SERVER['REMOTE_ADDR'] = '203.0.113.209';
        ll_tools_purge_public_static_cache();
        update_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION, LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA);
        $config = static fn(): array => ['window' => 60, 'ip_limit' => 1, 'site_limit' => 1];
        $die = static fn() => static function ($message, $title, $args): void {
            throw new RuntimeException('response-' . (int) $args['response']);
        };
        add_filter('ll_tools_public_static_cache_miss_throttle', $config);
        add_filter('wp_die_handler', $die, PHP_INT_MAX);
        ll_tools_public_ajax_reset_counter('ll_public_static_miss_ip_', '203.0.113.209');
        ll_tools_public_ajax_reset_counter('ll_public_static_miss_site_', 'site');
        unset($GLOBALS['ll_tools_public_static_cache_request']);
        try { $test(); }
        finally {
            while (ob_get_level() > $buffer_level) { ob_end_clean(); }
            foreach (array_keys($GLOBALS['ll_tools_public_static_cache_rebuild_leases'] ?? []) as $key) {
                ll_tools_public_static_cache_release_rebuild_lock($key);
            }
            unset($GLOBALS['ll_tools_public_static_cache_request']);
            ll_tools_public_ajax_reset_counter('ll_public_static_miss_ip_', '203.0.113.209');
            ll_tools_public_ajax_reset_counter('ll_public_static_miss_site_', 'site');
            remove_filter('ll_tools_public_static_cache_miss_throttle', $config);
            remove_filter('wp_die_handler', $die, PHP_INT_MAX);
        }
    }

    private function fixture(string $categorySlug = ''): array
    {
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create_and_get(['taxonomy' => 'word-category', 'slug' => $categorySlug ?: 'category-' . $wordset->term_id]);
        ll_tools_set_category_wordset_owner($category->term_id, $wordset->term_id, $category->term_id);
        $lesson = self::factory()->post->create(['post_type' => 'll_vocab_lesson', 'post_status' => 'publish']);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset->term_id);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category->term_id);
        update_option('ll_vocab_lesson_wordsets', [$wordset->term_id]);
        return [$wordset, $category, $lesson];
    }

    private function setPath(string $path): void
    {
        $_SERVER['REQUEST_URI'] = (string) wp_parse_url(home_url('/' . trim($path, '/') . '/'), PHP_URL_PATH);
    }

    private function route(string $path, array $query): array
    {
        $this->setPath($path);
        return ll_tools_route_vocab_lesson_request(ll_tools_route_content_request($query));
    }
}
