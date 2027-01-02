<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class PublicStaticCacheTest extends LL_Tools_TestCase
{
    public function test_private_base_partitions_both_caches_and_preserves_existing_access_rules(): void
    {
        $base = wp_normalize_path(realpath(get_temp_dir())) . '/ll-static-' . wp_generate_uuid4();
        $public = $dictionary = $site = '';
        $override = static fn() => $base;
        add_filter('ll_tools_static_cache_base_dir', $override);
        try {
            $this->assertSame('', ll_tools_public_static_cache_dir(), 'A missing mount must not fall back to uploads.');
            $this->assertSame('', ll_tools_dictionary_static_cache_dir());
            $this->assertFalse(ll_tools_public_static_cache_gc_path_is_safe(getcwd() . '/example.html'));
            $this->assertTrue(wp_mkdir_p($base));
            $public = wp_normalize_path(ll_tools_public_static_cache_dir());
            $dictionary = wp_normalize_path(ll_tools_dictionary_static_cache_dir());
            $site = dirname($public);
            $this->assertStringStartsWith($base . '/ll-tools-html-', $site);
            $this->assertSame($site . '/ll-public-static-cache', $public);
            $this->assertSame($site . '/ll-dictionary-cache', $dictionary);
            foreach ([$public, $dictionary] as $dir) {
                $this->assertTrue(ll_tools_static_cache_prepare_directory($dir));
                $this->assertStringContainsString('Require all denied', file_get_contents($dir . '/.htaccess'));
                file_put_contents($dir . '/.htaccess', '# site policy');
                $this->assertTrue(ll_tools_static_cache_prepare_directory($dir));
                $this->assertSame('# site policy', file_get_contents($dir . '/.htaccess'));
            }
            $this->assertFileDoesNotExist($base . '/.htaccess');
            $this->assertFileDoesNotExist($site . '/.htaccess');
            foreach (['', '.', '..', 'test/../ll-public-static-cache', '/uploads', 'C:\temp'] as $invalid) {
                $this->assertSame('', ll_tools_static_cache_private_dir($invalid));
            }
        } finally {
            remove_filter('ll_tools_static_cache_base_dir', $override);
            foreach ([$public, $dictionary] as $dir) {
                if ($dir === '' || !str_starts_with($dir, $base . '/')) { continue; }
                @unlink($dir . '/.htaccess');
                @rmdir($dir);
            }
            if (str_starts_with($site, $base . '/')) { @rmdir($site); }
            @rmdir($base);
        }
    }

    public function test_invalid_private_base_disables_file_access_for_both_caches(): void
    {
        foreach (['', 'relative/cache', 'php://memory', false, []] as $base) {
            $override = static fn() => $base;
            add_filter('ll_tools_static_cache_base_dir', $override);
            try {
                $this->assertSame('', ll_tools_public_static_cache_dir());
                $this->assertSame('', ll_tools_dictionary_static_cache_dir());
            } finally {
                remove_filter('ll_tools_static_cache_base_dir', $override);
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (function_exists('ll_tools_public_static_cache_reset_purge_once_state')) {
            ll_tools_public_static_cache_reset_purge_once_state();
        }
        if (function_exists('ll_tools_purge_dictionary_static_cache')) {
            ll_tools_purge_dictionary_static_cache();
        }
        if (function_exists('ll_tools_purge_public_static_cache')) {
            ll_tools_purge_public_static_cache();
        }
        if (function_exists('ll_tools_cloudflare_static_cache_reset_purge_once_state')) {
            ll_tools_cloudflare_static_cache_reset_purge_once_state();
        }
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        set_query_var('ll_wordset_page', '');
        set_query_var('ll_wordset_view', '');
        if (function_exists('ll_tools_purge_public_static_cache')) {
            ll_tools_purge_public_static_cache();
        }
        if (function_exists('ll_tools_purge_dictionary_static_cache')) {
            ll_tools_purge_dictionary_static_cache();
        }
        if (function_exists('ll_tools_public_static_cache_reset_purge_once_state')) {
            ll_tools_public_static_cache_reset_purge_once_state();
        }
        if (function_exists('ll_tools_cloudflare_static_cache_reset_purge_once_state')) {
            ll_tools_cloudflare_static_cache_reset_purge_once_state();
        }
        if (function_exists('ll_tools_public_static_cache_delete_rebuild_locks')) {
            ll_tools_public_static_cache_delete_rebuild_locks();
        }
        parent::tearDown();
    }

    public function test_public_static_cache_key_ignores_tracking_and_auth_noise(): void
    {
        $identity = [
            'type' => 'wordset_main',
            'id' => 17,
            'path' => '/dersler',
            'wordset_id' => 17,
        ];

        $first = ll_tools_public_static_cache_key($identity, [
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => 'first',
            'll_tools_auth' => 'login',
            'll_wordset_back' => home_url('/?ll_tools_auth=register'),
            'utm_source' => 'crawler',
            'fbclid' => 'abc',
        ], 'tr_TR');
        $second = ll_tools_public_static_cache_key($identity, [
            'fbclid' => 'def',
            'utm_source' => 'other',
            'll_tools_auth' => 'register',
            'll_wordset_back' => home_url('/?ll_tools_auth=login'),
            'll_locale_nonce' => 'second',
            'll_locale' => 'tr_TR',
        ], 'tr_TR');

        $this->assertSame($first, $second);
        $this->assertNotSame(
            $first,
            ll_tools_public_static_cache_key($identity, ['ll_locale' => 'en_US'], 'en_US')
        );
        $this->assertSame(
            $first,
            ll_tools_public_static_cache_key($identity, [
                'll_locale' => 'tr_TR',
                'll_text_view' => 'interlinear',
            ], 'tr_TR')
        );
        $this->assertSame(
            $first,
            ll_tools_public_static_cache_key($identity, [
                'll_locale' => 'tr_TR',
                'll_translation' => 'de',
            ], 'tr_TR')
        );
        $this->assertSame(
            $first,
            ll_tools_public_static_cache_key($identity, [
                'll_locale' => 'tr_TR',
                'll_book_language' => 'de',
                'll_book_section' => 'intro',
            ], 'tr_TR')
        );
        $this->assertSame([], ll_tools_public_static_cache_normalize_query_args([
            'll_book_language' => 'de',
            'll_book_section' => 'intro',
            'll_locale' => 'tr_TR',
            'll_text_view' => 'sources',
            'll_translation' => 'de',
            'utm_campaign' => 'ignored',
            'll_locale_nonce' => 'ignored',
            'll_wordset_back' => home_url('/?ll_tools_auth=register'),
            'unknown' => 'ignored',
        ], $identity));
    }

    public function test_simple_guest_html_and_standard_html_never_share_a_cache_entry(): void
    {
        foreach (['wordset_main', 'vocab_lesson', 'content_lesson'] as $type) {
            $identity = ['type' => $type, 'id' => 17, 'path' => '/example', 'wordset_id' => 17];
            $standard = ll_tools_public_static_cache_key($identity, [], 'tr_TR');
            $simple = ll_tools_public_static_cache_key($identity, ['ll_simple' => '1'], 'tr_TR');
            $this->assertNotSame($standard, $simple);
            $this->assertSame($simple, ll_tools_public_static_cache_key($identity, ['ll_simple' => '1', 'utm_source' => 'ignored'], 'tr_TR'));
            foreach (['0', 'yes', ' 1 ', ''] as $other) {
                $this->assertSame($standard, ll_tools_public_static_cache_key($identity, ['ll_simple' => $other], 'tr_TR'));
            }
        }
        $this->assertTrue(ll_tools_public_static_cache_has_supported_display_args(['ll_simple' => '1']));
        $this->assertFalse(ll_tools_public_static_cache_has_supported_display_args(['ll_simple' => ['1']]));
    }

    public function test_random_ignored_selectors_cannot_create_wordset_or_vocab_cache_variants(): void
    {
        foreach (['wordset_main', 'vocab_lesson'] as $type) {
            $identity = ['type' => $type, 'id' => 17, 'path' => '/vocabulary', 'wordset_id' => 17];
            $base = ll_tools_public_static_cache_key($identity, [], 'tr_TR');
            for ($index = 0; $index < 100; $index++) {
                $this->assertSame($base, ll_tools_public_static_cache_key($identity, [
                    'll_text_view' => 'ignored-' . $index,
                    'll_translation' => 'unused-' . $index,
                    'll_book_language' => 'unused-' . $index,
                    'll_locale' => 'invalid-' . $index,
                ], 'tr_TR'));
            }
        }
        $identity['type'] = 'content_lesson';
        $reader = ll_tools_public_static_cache_key($identity, [], 'tr_TR');
        $this->assertSame($reader, ll_tools_public_static_cache_key($identity, ['ll_text_view' => 'reader'], 'tr_TR'));
        $this->assertSame($reader, ll_tools_public_static_cache_key($identity, ['ll_text_view' => 'invalid'], 'tr_TR'));
        $this->assertNotSame($reader, ll_tools_public_static_cache_key($identity, ['ll_text_view' => 'sources'], 'tr_TR'));
        $this->assertNotSame($reader, ll_tools_public_static_cache_key($identity, ['ll_text_view' => 'interlinear'], 'tr_TR'));
        $this->assertSame(ll_tools_public_static_cache_key($identity, ['ll_text_view' => 'sources'], 'tr_TR'), ll_tools_public_static_cache_key($identity, ['ll_text_view' => 'SOURCES!'], 'tr_TR'));
        $this->assertSame(ll_tools_public_static_cache_key($identity, ['ll_text_view' => 'interlinear'], 'tr_TR'), ll_tools_public_static_cache_key($identity, ['ll_text_view' => 'Linguist'], 'tr_TR'));
    }

    public function test_unbounded_or_unsupported_display_variants_bypass_static_files(): void
    {
        foreach ([['ll_text_view' => ['sources']], ['ll_translation' => str_repeat('x', 129)], ['ll_book_section' => 'valid-section']] as $args) {
            $this->assertFalse(ll_tools_public_static_cache_has_supported_display_args($args));
        }
        $this->assertTrue(ll_tools_public_static_cache_has_supported_display_args(['ll_text_view' => 'invalid-but-ignored']));
        $extra_key = static fn(array $keys): array => array_merge($keys, ['ll_custom_display']);
        add_filter('ll_tools_public_static_cache_query_keys', $extra_key);
        try {
            $this->assertFalse(ll_tools_public_static_cache_has_supported_display_args(['ll_custom_display' => 'custom-output']));
        } finally {
            remove_filter('ll_tools_public_static_cache_query_keys', $extra_key);
        }
    }

    public function test_cold_work_is_shared_across_keys_and_denial_releases_exact_build_owner(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.207';
        $config = static fn(): array => ['window' => 60, 'ip_limit' => 2, 'site_limit' => 1];
        add_filter('ll_tools_public_static_cache_miss_throttle', $config);
        ll_tools_public_ajax_reset_counter('ll_public_static_miss_ip_', '203.0.113.207');
        ll_tools_public_ajax_reset_counter('ll_public_static_miss_site_', 'site');
        $key = md5('budget-denied-owner');
        $die = static fn() => static function ($message, $title, $args): void {
            throw new RuntimeException('response-' . (int) $args['response']);
        };
        add_filter('wp_die_handler', $die, PHP_INT_MAX);
        try {
            $this->assertTrue(ll_tools_public_static_cache_reserve_miss()['allowed']);
            $this->assertFalse(ll_tools_public_static_cache_reserve_miss()['allowed']);
            $ip_status = ll_tools_public_ajax_counter_status('ll_public_static_miss_ip_', '203.0.113.207', 2, 60);
            $this->assertSame(1, $ip_status['count'], 'Rejected site reservation refunds client capacity.');
            $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));
            try {
                ll_tools_public_static_cache_admit_cold_request($key, ['type' => 'vocab_lesson', 'id' => 1, 'path' => '/budget']);
                $this->fail('Expected retryable cold admission failure.');
            } catch (RuntimeException $error) {
                $this->assertSame('response-429', $error->getMessage());
            }
            $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key), 'Rejected work releases its owner before wp_die exits.');
        } finally {
            ll_tools_public_static_cache_release_rebuild_lock($key);
            ll_tools_public_ajax_reset_counter('ll_public_static_miss_ip_', '203.0.113.207');
            ll_tools_public_ajax_reset_counter('ll_public_static_miss_site_', 'site');
            remove_filter('wp_die_handler', $die, PHP_INT_MAX);
            remove_filter('ll_tools_public_static_cache_miss_throttle', $config);
            unset($_SERVER['REMOTE_ADDR']);
        }
    }

    public function test_public_static_cache_frontend_auth_args_bypass_every_public_cache_key(): void
    {
        $this->assertFalse(ll_tools_public_static_cache_has_frontend_auth_args([]));
        $this->assertFalse(ll_tools_public_static_cache_has_frontend_auth_args([
            'll_wordset_back' => home_url('/?ll_tools_auth=login'),
        ]));

        foreach ([
            ['ll_tools_auth' => 'login'],
            ['ll_tools_auth' => 'register'],
            ['ll_tools_auth' => 'not-a-valid-mode'],
            ['ll_tools_auth' => ''],
            ['ll_tools_auth' => null],
            ['ll_tools_auth_feedback' => 'one-time-token'],
            ['ll_tools_auth_feedback' => ''],
            ['ll_tools_auth_feedback' => null],
        ] as $args) {
            $this->assertTrue(ll_tools_public_static_cache_has_frontend_auth_args($args));
        }

        $this->assertSame(
            'private, no-store, no-cache, must-revalidate, max-age=0',
            ll_tools_public_static_cache_auth_cache_control_value()
        );
    }

    public function test_public_cache_uses_private_storage_and_allows_rendering_when_it_is_unavailable(): void
    {
        $private = ll_tools_public_static_cache_dir();
        $uploads = wp_upload_dir(null, false, false);
        $this->assertNotSame('', $private);
        $this->assertFalse(ll_tools_static_cache_path_is_within($private, (string) $uploads['basedir']));
        $this->assertFalse(ll_tools_static_cache_path_is_within($private, ABSPATH));

        $wordset = wp_insert_term('Static Cache Private Storage Fallback', 'wordset');
        $this->assertIsArray($wordset);
        $term = get_term((int) $wordset['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $term);
        wp_set_current_user(0);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/' . $term->slug . '/';
        $_GET = [];
        set_query_var('ll_wordset_page', $term->slug);
        set_query_var('ll_wordset_view', '');
        $this->clear404Flag();
        $this->assertIsArray(ll_tools_public_static_cache_request_identity());

        $document_root = $_SERVER['DOCUMENT_ROOT'] ?? null;
        $_SERVER['DOCUMENT_ROOT'] = dirname(dirname($private));
        $level = ob_get_level();
        try {
            $this->assertSame('', ll_tools_public_static_cache_dir());
            $this->assertFalse(ll_tools_is_cacheable_public_static_request());
            ll_tools_serve_public_static_cache();
            $this->assertSame($level, ob_get_level());
            $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
        } finally {
            if ($document_root === null) {
                unset($_SERVER['DOCUMENT_ROOT']);
            } else {
                $_SERVER['DOCUMENT_ROOT'] = $document_root;
            }
        }
    }

    public function test_public_static_cache_never_reads_or_captures_frontend_auth_requests(): void
    {
        $term = wp_insert_term('Public Static Cache Auth Bypass', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));

        $term_id = (int) ($term['term_id'] ?? 0);
        $wordset = get_term($term_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        wp_set_current_user(0);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/' . $wordset->slug . '/';
        $_GET = [];
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', '');
        $this->clear404Flag();

        $identity = ll_tools_public_static_cache_request_identity();
        $this->assertIsArray($identity);
        $this->assertTrue(ll_tools_is_cacheable_public_static_request());

        $key = ll_tools_public_static_cache_key($identity);
        $file = ll_tools_public_static_cache_file_path($key);
        $this->assertNotSame('', $file);
        $this->assertTrue(wp_mkdir_p(dirname($file)));
        $baseline = '<!doctype html><html><body>' . str_repeat('ordinary cached wordset ', 40) . '</body></html>';
        $this->assertNotFalse(file_put_contents($file, $baseline));
        touch($file, time());

        foreach ([
            ['ll_tools_auth' => 'login'],
            ['ll_tools_auth' => 'register'],
            ['ll_tools_auth' => 'malformed'],
            ['ll_tools_auth_feedback' => 'one-time-token'],
            ['ll_locale' => 'tr_TR'],
            ['ll_locale' => 'invalid-locale', 'll_locale_nonce' => 'invalid'],
            ['ll_locale' => ['tr_TR']],
        ] as $args) {
            $_GET = $args;
            $_SERVER['REQUEST_URI'] = '/' . $wordset->slug . '/?' . http_build_query($args);
            unset($GLOBALS['ll_tools_public_static_cache_request']);

            $this->assertFalse(ll_tools_public_static_cache_has_safe_request_shape());
            $this->assertFalse(ll_tools_is_cacheable_public_static_request());
            ll_tools_serve_public_static_cache();
            $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
            $this->assertSame($baseline, file_get_contents($file));
        }

        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/' . $wordset->slug . '/';
        $this->assertTrue(ll_tools_public_static_cache_has_safe_request_shape());
        $this->assertTrue(ll_tools_is_cacheable_public_static_request());
    }

    public function test_public_wordset_auth_and_recovery_loads_share_the_anonymous_cold_budget(): void
    {
        $this->withDynamicBypassBudget(function (WP_Term $wordset, array $identity, string $path, string $ip): void {
            foreach ([['ll_tools_auth' => 'login'], ['ll_category_search_recovery' => '1']] as $args) {
                $_GET = $args;
                $_SERVER['REQUEST_URI'] = $path . '?' . http_build_query($args);
                ll_tools_serve_public_static_cache();
                $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
            }
            $_GET = ['ll_tools_auth' => 'malformed', 'preview_nonce' => 'fake'];
            $_SERVER['REQUEST_URI'] = $path . '?' . http_build_query($_GET);
            try {
                ll_tools_serve_public_static_cache();
                $this->fail('Untrusted auth and preview noise must not evade the shared cold budget.');
            } catch (RuntimeException $error) {
                $this->assertSame('response-429', $error->getMessage());
            }
            $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
        }, 2);
    }

    public function test_auth_and_recovery_variants_share_cold_budget_without_reading_a_warm_file(): void
    {
        $this->withDynamicBypassBudget(function (WP_Term $wordset, array $identity, string $path, string $ip): void {
            $file = ll_tools_public_static_cache_file_path(ll_tools_public_static_cache_key($identity));
            $this->assertTrue(wp_mkdir_p(dirname($file)));
            $html = '<!doctype html><html><body>' . str_repeat('ordinary public baseline ', 40) . '</body></html>';
            $stored = ll_tools_public_static_cache_prepare_html_for_storage($html, $identity);
            $this->assertNotFalse(file_put_contents($file, $stored));
            $read_cached_output = static function (): void { throw new RuntimeException('cached-output'); };
            add_filter('nonce_life', $read_cached_output, PHP_INT_MAX);
            try {
                $variants = [
                    ['ll_tools_auth' => 'login'],
                    ['ll_tools_auth' => 'register'],
                    ['ll_tools_auth_feedback' => 'one-time-token'],
                    ['ll_category_search_recovery' => '1'],
                    ['ll_tools_auth' => 'malformed-rotated-value'],
                    ['ll_tools_auth_feedback' => 'another-token'],
                    ['ll_category_search_recovery' => '1', 'ignored_noise' => 'another-url'],
                ];
                foreach ($variants as $index => $args) {
                    $_GET = $args;
                    $_SERVER['REQUEST_METHOD'] = $index % 2 ? 'HEAD' : 'GET';
                    $_SERVER['REQUEST_URI'] = $path . '?' . http_build_query($args);
                    $this->assertSame('', ll_tools_content_route_get_redirect_url());
                    $this->assertFalse(ll_tools_public_static_cache_has_safe_request_shape());
                    $this->assertTrue(ll_tools_public_static_cache_has_safe_request_shape(true));
                    $failure = null;
                    try { ll_tools_serve_public_static_cache(); }
                    catch (RuntimeException $error) { $failure = $error->getMessage(); }
                    $this->assertSame($index < 4 ? null : 'response-429', $failure);
                    $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
                    $this->assertSame($stored, file_get_contents($file));
                }
                $this->assertSame(4, ll_tools_public_ajax_counter_status('ll_public_static_miss_ip_', $ip, 4, 60)['count']);
                $this->assertSame(4, ll_tools_public_ajax_counter_status('ll_public_static_miss_site_', 'site', 4, 60)['count']);

                // The same exhausted budget must not turn a normal warm public
                // HIT into a denial. Interrupt output before the real exit.
                $_GET = [];
                $_SERVER['REQUEST_METHOD'] = 'GET';
                $_SERVER['REQUEST_URI'] = $path;
                $failure = null;
                try { ll_tools_serve_public_static_cache(); }
                catch (RuntimeException $error) { $failure = $error->getMessage(); }
                $this->assertSame('cached-output', $failure);
                $this->assertSame(4, ll_tools_public_ajax_counter_status('ll_public_static_miss_ip_', $ip, 4, 60)['count']);
            } finally {
                remove_filter('nonce_life', $read_cached_output, PHP_INT_MAX);
                wp_delete_file($file);
            }
        }, 4);
    }

    public function test_auth_and_recovery_canonical_redirects_do_not_spend_cold_budget(): void
    {
        $this->withDynamicBypassBudget(function (WP_Term $wordset, array $identity, string $path, string $ip): void {
            $this->assertTrue(ll_tools_public_static_cache_reserve_miss()['allowed']);
            foreach ([['ll_tools_auth' => 'login'], ['ll_tools_auth_feedback' => 'token'], ['ll_category_search_recovery' => '1']] as $args) {
                foreach (['GET', 'HEAD'] as $method) {
                    $_GET = $args;
                    $_SERVER['REQUEST_METHOD'] = $method;
                    $_SERVER['REQUEST_URI'] = '/wordsets/' . $wordset->slug . '/?' . http_build_query($args);
                    $this->assertNotSame('', ll_tools_content_route_get_redirect_url());
                    ll_tools_serve_public_static_cache();
                    $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
                }
            }
            $this->assertSame(1, ll_tools_public_ajax_counter_status('ll_public_static_miss_ip_', $ip, 1, 60)['count']);
            $this->assertSame(1, ll_tools_public_ajax_counter_status('ll_public_static_miss_site_', 'site', 1, 60)['count']);
        });
    }

    public function test_dynamic_bypass_admission_leaves_authenticated_post_and_private_requests_unchanged(): void
    {
        $this->withDynamicBypassBudget(function (WP_Term $wordset, array $identity, string $path, string $ip): void {
            $this->assertTrue(ll_tools_public_static_cache_reserve_miss()['allowed']);
            $_GET = ['ll_tools_auth' => 'login'];
            foreach (['authenticated', 'post', 'private'] as $case) {
                wp_set_current_user($case === 'authenticated' ? self::factory()->user->create(['role' => 'subscriber']) : 0);
                $_SERVER['REQUEST_METHOD'] = $case === 'post' ? 'POST' : 'GET';
                $_SERVER['REQUEST_URI'] = $path . '?ll_tools_auth=login';
                if ($case === 'private') {
                    update_term_meta($wordset->term_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
                    $this->assertNull(ll_tools_public_static_cache_request_identity());
                } else {
                    $this->assertFalse(ll_tools_public_static_cache_has_safe_request_shape(true));
                }
                ll_tools_serve_public_static_cache();
                $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
            }
            $this->assertSame(1, ll_tools_public_ajax_counter_status('ll_public_static_miss_ip_', $ip, 1, 60)['count']);
        });
    }

    private function withDynamicBypassBudget(callable $test, int $limit = 1): void
    {
        $server = $_SERVER;
        $get = $_GET;
        $user_id = get_current_user_id();
        $permalinks = get_option('permalink_structure');
        $enabled_wordsets = get_option('ll_vocab_lesson_wordsets', []);
        $rewrite_rules = get_option('rewrite_rules');
        $rewrite = clone $GLOBALS['wp_rewrite'];
        update_option('permalink_structure', '/%postname%/');
        $GLOBALS['wp_rewrite']->init();
        update_option('rewrite_rules', ll_tools_content_route_rules());
        $ip = '203.0.113.233';
        $config = static fn(): array => ['window' => 60, 'ip_limit' => $limit, 'site_limit' => $limit];
        $die = static fn() => static function ($message, $title, $args): void {
            throw new RuntimeException('response-' . (int) $args['response']);
        };
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        update_option('ll_vocab_lesson_wordsets', [$wordset->term_id]);
        wp_set_current_user(0);
        $_SERVER['REMOTE_ADDR'] = $ip;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [];
        set_query_var('ll_wordset_page', $wordset->slug);
        set_query_var('ll_wordset_view', '');
        $this->clear404Flag();
        $path = (string) wp_parse_url(ll_tools_get_wordset_page_view_url($wordset), PHP_URL_PATH);
        $_SERVER['REQUEST_URI'] = $path;
        $identity = ll_tools_public_static_cache_request_identity();
        $this->assertIsArray($identity);
        add_filter('ll_tools_public_static_cache_miss_throttle', $config);
        add_filter('wp_die_handler', $die, PHP_INT_MAX);
        ll_tools_public_ajax_reset_counter('ll_public_static_miss_ip_', $ip);
        ll_tools_public_ajax_reset_counter('ll_public_static_miss_site_', 'site');
        try { $test($wordset, $identity, $path, $ip); }
        finally {
            ll_tools_public_ajax_reset_counter('ll_public_static_miss_ip_', $ip);
            ll_tools_public_ajax_reset_counter('ll_public_static_miss_site_', 'site');
            remove_filter('ll_tools_public_static_cache_miss_throttle', $config);
            remove_filter('wp_die_handler', $die, PHP_INT_MAX);
            $_SERVER = $server;
            $_GET = $get;
            wp_set_current_user($user_id);
            update_option('permalink_structure', $permalinks);
            update_option('ll_vocab_lesson_wordsets', $enabled_wordsets);
            if ($rewrite_rules === false) delete_option('rewrite_rules');
            else update_option('rewrite_rules', $rewrite_rules);
            $GLOBALS['wp_rewrite'] = $rewrite;
        }
    }

    public function test_public_static_cache_shutdown_refuses_auth_content_even_with_an_active_capture(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = trailingslashit($dir) . 'public-auth-capture-guard-test.html';
        @unlink($file);
        $key = md5('public-auth-capture-guard-test');
        $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['ll_tools_auth_feedback' => 'one-time-token'];
        $buffer_level = ob_get_level();
        $GLOBALS['ll_tools_public_static_cache_request'] = [
            'active' => true,
            'key' => $key,
            'file' => $file,
            'identity' => [
                'type' => 'wordset_main',
                'id' => 17,
                'path' => '/cached-wordset',
                'wordset_id' => 17,
            ],
            'lock_acquired' => true,
            'buffer_level' => $buffer_level,
        ];

        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('private auth response ', 40) . '</body></html>';
            ll_tools_store_public_static_cache();
            $this->assertFileDoesNotExist($file);
            $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            ll_tools_public_static_cache_release_rebuild_lock($key);
            unset($GLOBALS['ll_tools_public_static_cache_request']);
        }
    }

    public function test_category_search_recovery_marker_bypasses_public_cache_read_and_capture(): void
    {
        $term = wp_insert_term('Public Static Cache Search Recovery', 'wordset');
        $this->assertIsArray($term);
        $wordset = get_term((int) ($term['term_id'] ?? 0), 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        wp_set_current_user(0);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/' . $wordset->slug . '/';
        $_GET = [];
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', '');
        $this->clear404Flag();

        $identity = ll_tools_public_static_cache_request_identity();
        $this->assertIsArray($identity);
        $key = ll_tools_public_static_cache_key($identity);
        $file = ll_tools_public_static_cache_file_path($key);
        $this->assertNotSame('', $file);
        $this->assertTrue(wp_mkdir_p(dirname($file)));
        $baseline = '<!doctype html><html><body>' . str_repeat('cached baseline search page ', 40) . '</body></html>';
        $this->assertNotFalse(file_put_contents($file, $baseline));
        touch($file, time());

        $_GET = ['ll_category_search_recovery' => '1'];
        $_SERVER['REQUEST_URI'] = '/' . $wordset->slug . '/?ll_category_search_recovery=1';
        unset($GLOBALS['ll_tools_public_static_cache_request']);

        $this->assertTrue(ll_tools_public_static_cache_has_category_search_recovery_arg());
        $this->assertFalse(ll_tools_public_static_cache_has_category_search_recovery_arg([
            'll_category_search_recovery' => '0',
        ]));
        $this->assertFalse(ll_tools_public_static_cache_has_safe_request_shape());
        $this->assertFalse(ll_tools_is_cacheable_public_static_request());
        $this->assertSame(
            'private, no-store, no-cache, must-revalidate, max-age=0',
            ll_tools_public_static_cache_category_search_recovery_cache_control_value()
        );

        ll_tools_serve_public_static_cache();
        $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
        $this->assertSame($baseline, file_get_contents($file));

        $capture_file = trailingslashit(dirname($file)) . 'public-search-recovery-capture-guard-test.html';
        @unlink($capture_file);
        $capture_key = md5('public-search-recovery-capture-guard-test');
        $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($capture_key));
        $buffer_level = ob_get_level();
        $GLOBALS['ll_tools_public_static_cache_request'] = [
            'active' => true,
            'key' => $capture_key,
            'file' => $capture_file,
            'identity' => $identity,
            'lock_acquired' => true,
            'buffer_level' => $buffer_level,
        ];

        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('fresh recovery response ', 40) . '</body></html>';
            ll_tools_store_public_static_cache();
            $this->assertFileDoesNotExist($capture_file);
            $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($capture_key));
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            ll_tools_public_static_cache_release_rebuild_lock($capture_key);
            unset($GLOBALS['ll_tools_public_static_cache_request']);
            @unlink($capture_file);
        }
    }

    public function test_legacy_wordset_redirect_reaches_canonical_handler_when_cold_budget_is_saturated(): void
    {
        $redirecting = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $query_only = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $this->assertInstanceOf(WP_Term::class, $redirecting);
        $this->assertInstanceOf(WP_Term::class, $query_only);

        $old_server = $_SERVER;
        $old_get = $_GET;
        $old_permalinks = get_option('permalink_structure');
        $old_rules = get_option('rewrite_rules');
        $slug = (string) $redirecting->slug;
        $old_enabled = get_option('ll_vocab_lesson_wordsets', []);

        $ip = '203.0.113.211';
        $budget_checks = 0;
        $config = static function () use (&$budget_checks): array {
            $budget_checks++;
            return ['window' => 3600, 'ip_limit' => 1, 'site_limit' => 0];
        };
        $die = static fn() => static function ($message, $title, $args): void {
            throw new RuntimeException('response-' . (int) $args['response']);
        };
        add_filter('ll_tools_public_static_cache_miss_throttle', $config);
        add_filter('wp_die_handler', $die, PHP_INT_MAX);
        try {
            wp_set_current_user(0);
            update_option('permalink_structure', '/%postname%/');
            update_option('rewrite_rules', ll_tools_content_route_rules());
            update_option('ll_vocab_lesson_wordsets', [(int) $redirecting->term_id]);
            $_SERVER['REMOTE_ADDR'] = $ip;
            $this->assertTrue(ll_tools_public_static_cache_reserve_miss()['allowed']);

            $request_url = add_query_arg('ll_wordset_page', $slug, home_url('/'));
            $this->go_to($request_url);
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REMOTE_ADDR'] = $ip;
            $this->assertSame('wordset_main', ll_tools_public_static_cache_request_identity()['type'] ?? null);
            $this->assertSame(home_url('/' . $slug), untrailingslashit(ll_tools_wordset_page_get_query_request_redirect_url()));
            ll_tools_serve_public_static_cache();
            $this->assertSame(1, $budget_checks);
            $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);

            $request_url = add_query_arg('ll_wordset_page', (string) $query_only->slug, home_url('/'));
            $this->go_to($request_url);
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REMOTE_ADDR'] = $ip;
            $this->assertSame('', ll_tools_wordset_page_get_query_request_redirect_url());
            try {
                ll_tools_serve_public_static_cache();
                $this->fail('A public query route without a redirect must honor the saturated cold budget.');
            } catch (RuntimeException $error) {
                $this->assertSame('response-429', $error->getMessage());
            }
            $this->assertSame(2, $budget_checks);

            update_term_meta($query_only->term_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
            $this->assertNull(ll_tools_public_static_cache_request_identity());
            ll_tools_serve_public_static_cache();
            $this->assertSame(2, $budget_checks);
            $this->assertArrayNotHasKey('ll_tools_public_static_cache_request', $GLOBALS);
        } finally {
            remove_filter('ll_tools_public_static_cache_miss_throttle', $config);
            remove_filter('wp_die_handler', $die, PHP_INT_MAX);
            ll_tools_public_ajax_reset_counter('ll_public_static_miss_ip_', $ip);
            update_option('permalink_structure', $old_permalinks);
            update_option('ll_vocab_lesson_wordsets', $old_enabled);
            if ($old_rules === false) {
                delete_option('rewrite_rules');
            } else {
                update_option('rewrite_rules', $old_rules);
            }
            $_SERVER = $old_server;
            $_GET = $old_get;
        }
    }

    public function test_public_static_cache_identifies_only_public_wordset_main_view(): void
    {
        $term = wp_insert_term('Public Static Cache Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));

        $term_id = (int) ($term['term_id'] ?? 0);
        $wordset = get_term($term_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        wp_set_current_user(0);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/' . $wordset->slug . '/';
        $_GET = [];
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', '');
        $this->clear404Flag();

        $identity = ll_tools_public_static_cache_request_identity();
        $this->assertIsArray($identity);
        $this->assertSame('wordset_main', $identity['type']);
        $this->assertSame($term_id, $identity['id']);

        set_query_var('ll_wordset_view', 'settings');
        $this->assertNull(ll_tools_public_static_cache_request_identity());

        set_query_var('ll_wordset_view', '');
        update_term_meta($term_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $this->assertNull(ll_tools_public_static_cache_request_identity());
    }

    public function test_public_static_cache_refreshes_embedded_public_nonces(): void
    {
        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Cached Vocab Lesson',
        ]);
        $identity = [
            'type' => 'vocab_lesson',
            'id' => (int) $lesson_id,
            'path' => '/lesson',
            'wordset_id' => 0,
        ];

        $lazy_nonce = wp_create_nonce('ll_tools_wordset_page_lazy_cards');
        $category_search_nonce = wp_create_nonce('ll_tools_wordset_page_category_search');
        $levels_nonce = wp_create_nonce('ll_tools_wordset_levels');
        $grid_nonce = wp_create_nonce('ll_vocab_lesson_grid_' . (int) $lesson_id);
        $stored = ll_tools_public_static_cache_prepare_html_for_storage(
            '<!doctype html><html><body><script>' . $lazy_nonce . '</script><div data-search-nonce="' . $category_search_nonce
                . '" data-levels-nonce="' . $levels_nonce . '" data-nonce="' . $grid_nonce . '"></div></body></html>',
            $identity
        );

        $this->assertStringContainsString(LL_TOOLS_PUBLIC_STATIC_CACHE_WORDSET_LAZY_NONCE_PLACEHOLDER, $stored);
        $this->assertStringContainsString(LL_TOOLS_PUBLIC_STATIC_CACHE_WORDSET_CATEGORY_SEARCH_NONCE_PLACEHOLDER, $stored);
        $this->assertStringContainsString(LL_TOOLS_PUBLIC_STATIC_CACHE_WORDSET_LEVELS_NONCE_PLACEHOLDER, $stored);
        $this->assertStringContainsString(ll_tools_public_static_cache_vocab_grid_nonce_placeholder((int) $lesson_id), $stored);
        $this->assertStringNotContainsString($lazy_nonce, $stored);
        $this->assertStringNotContainsString($category_search_nonce, $stored);
        $this->assertStringNotContainsString($levels_nonce, $stored);
        $this->assertStringNotContainsString($grid_nonce, $stored);

        $output = ll_tools_public_static_cache_prepare_html_for_output($stored, $identity);
        $this->assertStringContainsString($lazy_nonce, $output);
        $this->assertStringContainsString($category_search_nonce, $output);
        $this->assertStringContainsString($levels_nonce, $output);
        $this->assertStringContainsString($grid_nonce, $output);
        $this->assertStringNotContainsString(LL_TOOLS_PUBLIC_STATIC_CACHE_WORDSET_LAZY_NONCE_PLACEHOLDER, $output);
        $this->assertStringNotContainsString(LL_TOOLS_PUBLIC_STATIC_CACHE_WORDSET_CATEGORY_SEARCH_NONCE_PLACEHOLDER, $output);
        $this->assertStringNotContainsString(LL_TOOLS_PUBLIC_STATIC_CACHE_WORDSET_LEVELS_NONCE_PLACEHOLDER, $output);
        $this->assertStringNotContainsString(ll_tools_public_static_cache_vocab_grid_nonce_placeholder((int) $lesson_id), $output);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_public_static_cache_status_defaults_unset_php_status_to_success(): void
    {
        $this->assertFalse(http_response_code());
        $this->assertSame(200, ll_tools_public_static_cache_current_status_code());
        $this->assertSame(404, ll_tools_public_static_cache_status_code_from_headers([
            'Content-Type: text/html',
            'HTTP/1.1 404 Not Found',
        ]));
        $this->assertSame(503, ll_tools_public_static_cache_status_code_from_headers([
            'Status: 503 Service Unavailable',
        ]));
    }

    public function test_public_static_cache_miss_uses_no_cache_until_response_is_known(): void
    {
        $this->assertSame('no-cache, must-revalidate', ll_tools_public_static_cache_cache_control_value(false));
        $this->assertSame('no-cache, must-revalidate', ll_tools_public_static_cache_cache_control_value(false, 30));
        $this->assertSame(
            'public, max-age=' . ll_tools_public_static_cache_browser_max_age(),
            ll_tools_public_static_cache_cache_control_value(true)
        );
    }

    public function test_public_static_cache_remaining_max_age_uses_full_ttl_for_new_files(): void
    {
        $ttl = 86400;
        $now = 1783850000;

        $this->assertSame($ttl, ll_tools_public_static_cache_remaining_max_age($now, $ttl, $now));
        $this->assertSame($ttl, ll_tools_public_static_cache_remaining_max_age($now + 300, $ttl, $now));
        $this->assertSame(
            'public, max-age=' . ll_tools_public_static_cache_browser_max_age(),
            ll_tools_public_static_cache_cache_control_value(true, $ttl + 300)
        );
    }

    public function test_public_static_cache_remaining_max_age_decays_with_file_age(): void
    {
        $ttl = 86400;
        $now = 1783850000;
        $remaining = $ttl - 3600;

        $this->assertSame($remaining, ll_tools_public_static_cache_remaining_max_age($now - 3600, $ttl, $now));
        $this->assertSame(
            'public, max-age=' . ll_tools_public_static_cache_browser_max_age(),
            ll_tools_public_static_cache_cache_control_value(true, $remaining)
        );
    }

    public function test_public_static_cache_browser_lifetime_is_capped_below_nonce_window(): void
    {
        $long_browser_ttl = static function (): int {
            return DAY_IN_SECONDS;
        };
        $seen_nonce_action = '';
        $short_nonce_life = static function (int $life, string $action) use (&$seen_nonce_action): int {
            $seen_nonce_action = $action;
            return 2 * HOUR_IN_SECONDS;
        };
        add_filter('ll_tools_public_static_cache_browser_max_age', $long_browser_ttl);
        add_filter('nonce_life', $short_nonce_life, 10, 2);

        try {
            $this->assertSame(30 * MINUTE_IN_SECONDS, ll_tools_public_static_cache_browser_max_age());
            $this->assertSame('ll_tools_public_static_cache', $seen_nonce_action);
            $this->assertSame(
                'public, max-age=' . (30 * MINUTE_IN_SECONDS),
                ll_tools_public_static_cache_cache_control_value(true, DAY_IN_SECONDS)
            );
        } finally {
            remove_filter('ll_tools_public_static_cache_browser_max_age', $long_browser_ttl);
            remove_filter('nonce_life', $short_nonce_life, 10);
        }
    }

    public function test_public_static_cache_remaining_max_age_is_safe_at_expiry_boundary(): void
    {
        $ttl = 86400;
        $now = 1783850000;

        $this->assertSame(1, ll_tools_public_static_cache_remaining_max_age($now - $ttl + 1, $ttl, $now));
        $this->assertSame(0, ll_tools_public_static_cache_remaining_max_age($now - $ttl, $ttl, $now));
        $this->assertSame(0, ll_tools_public_static_cache_remaining_max_age(0, $ttl, $now));
        $this->assertSame(
            'public, max-age=0, must-revalidate',
            ll_tools_public_static_cache_cache_control_value(true, 0)
        );
    }

    public function test_public_static_cache_rebuild_lock_blocks_parallel_rebuilds_until_released(): void
    {
        $key = md5('public-static-cache-lock-test');
        $option = ll_tools_public_static_cache_rebuild_lock_option($key);
        delete_option($option);

        try {
            $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));
            $this->assertFalse(ll_tools_public_static_cache_acquire_rebuild_lock($key));

            ll_tools_public_static_cache_release_rebuild_lock($key);
            $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));

            update_option($option, (string) (time() - 10), false);
            $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));
        } finally {
            delete_option($option);
        }
    }

    public function test_public_static_cache_cold_rebuild_wait_is_opt_in(): void
    {
        $this->assertSame(0, ll_tools_public_static_cache_rebuild_wait_ms());
    }

    public function test_public_static_cache_expired_owner_cannot_release_replacement_lease(): void
    {
        $key = md5('public-static-cache-owner-fence-test');
        $option = ll_tools_public_static_cache_rebuild_lock_option($key);
        delete_option($option);

        try {
            $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));
            $owner_a = $GLOBALS['ll_tools_public_static_cache_rebuild_leases'][$key];

            update_option($option, (time() - 10) . '|expired-owner', false);
            unset($GLOBALS['ll_tools_public_static_cache_rebuild_leases'][$key]);

            $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));
            $owner_b = $GLOBALS['ll_tools_public_static_cache_rebuild_leases'][$key];
            $this->assertNotSame($owner_a['lease_value'], $owner_b['lease_value']);

            $GLOBALS['ll_tools_public_static_cache_rebuild_leases'][$key] = $owner_a;
            ll_tools_public_static_cache_release_rebuild_lock($key);
            $this->assertSame($owner_b['lease_value'], get_option($option));

            $GLOBALS['ll_tools_public_static_cache_rebuild_leases'][$key] = $owner_b;
            ll_tools_public_static_cache_release_rebuild_lock($key);
            $this->assertFalse(get_option($option, false));
        } finally {
            delete_option($option);
            unset($GLOBALS['ll_tools_public_static_cache_rebuild_leases'][$key]);
        }
    }

    public function test_public_static_cache_old_purge_owner_cannot_clear_successor_quarantine(): void
    {
        $owner_a = 'purge-owner-a-' . wp_generate_password(12, false, false);
        $owner_b = 'purge-owner-b-' . wp_generate_password(12, false, false);

        $this->assertTrue(ll_tools_public_static_cache_quarantine($owner_a));
        $this->assertTrue(ll_tools_public_static_cache_quarantine($owner_b));
        $this->assertFalse(ll_tools_public_static_cache_clear_quarantine($owner_a));
        $this->assertTrue(ll_tools_public_static_cache_is_quarantined());
        $this->assertSame($owner_b, file_get_contents(ll_tools_public_static_cache_quarantine_file()));
        $this->assertTrue(ll_tools_public_static_cache_clear_quarantine($owner_b));
        $this->assertFalse(ll_tools_public_static_cache_is_quarantined());
    }

    public function test_overlapping_targeted_purges_release_only_their_own_active_markers(): void
    {
        $this->assertIsArray(ll_tools_public_static_cache_begin_purge('overlap-a'));
        $this->assertIsArray(ll_tools_public_static_cache_begin_purge('overlap-b'));
        $this->assertTrue(ll_tools_public_static_cache_finish_purge('overlap-a', true));
        $this->assertTrue(ll_tools_public_static_cache_is_quarantined());
        $this->assertFalse(ll_tools_public_static_cache_finish_purge('overlap-a', true));
        $this->assertTrue(ll_tools_public_static_cache_finish_purge('overlap-b', true));
        $this->assertFalse(ll_tools_public_static_cache_is_quarantined());
    }

    public function test_targeted_purge_can_overlap_another_targeted_purge_without_retained_quarantine(): void
    {
        $overlap = false;
        $trigger = static function ($files, string $pattern) use (&$overlap) {
            if (!$overlap && str_ends_with($pattern, 'public-*.html')) {
                $overlap = true;
                ll_tools_purge_public_static_cache(['wordset_ids' => [999998]]);
            }
            return $files;
        };
        add_filter('ll_tools_static_cache_generated_files', $trigger, 10, 2);
        try {
            ll_tools_purge_public_static_cache(['wordset_ids' => [999999]]);
            $this->assertTrue($overlap);
            $this->assertFalse(ll_tools_public_static_cache_is_quarantined());
        } finally {
            remove_filter('ll_tools_static_cache_generated_files', $trigger);
        }
    }

    public function test_marker_admission_failure_still_rotates_the_requested_generation(): void
    {
        $identity = ['type' => 'wordset_main', 'id' => 17, 'wordset_id' => 17, 'path' => '/scope-17'];
        $before = ll_tools_public_static_cache_generation($identity);
        $fail_directory = static fn() => ['error' => 'unavailable'];
        add_filter('upload_dir', $fail_directory);
        try {
            $this->assertSame(0, ll_tools_purge_public_static_cache(['wordset_ids' => [17]]));
            $this->assertNotSame($before, ll_tools_public_static_cache_generation($identity));
        } finally {
            remove_filter('upload_dir', $fail_directory);
        }
        ll_tools_purge_public_static_cache();
        $this->assertFalse(ll_tools_public_static_cache_is_quarantined());
    }

    public function test_marker_write_failure_does_not_prevent_deleting_old_generated_html(): void
    {
        $file = trailingslashit(ll_tools_public_static_cache_dir()) . 'public-marker-write-failure.html';
        $marker = ll_tools_public_static_cache_quarantine_file();
        file_put_contents($file, '<!doctype html><html><body>old content</body></html>');
        $this->assertTrue(wp_mkdir_p($marker));
        try {
            $this->assertSame(1, ll_tools_purge_public_static_cache());
            $this->assertFileDoesNotExist($file);
            $this->assertTrue(ll_tools_public_static_cache_is_quarantined());
        } finally {
            rmdir($marker);
            ll_tools_purge_public_static_cache();
        }
        $this->assertFalse(ll_tools_public_static_cache_is_quarantined());
    }

    public function test_overlapping_purge_failure_survives_successful_targeted_completion(): void
    {
        ll_tools_public_static_cache_begin_purge('failed-a');
        ll_tools_public_static_cache_begin_purge('successful-b');
        $this->assertTrue(ll_tools_public_static_cache_finish_purge('failed-a', false));
        $this->assertTrue(ll_tools_public_static_cache_finish_purge('successful-b', true));
        $this->assertTrue(ll_tools_public_static_cache_is_quarantined());
        ll_tools_purge_public_static_cache();
        $this->assertFalse(ll_tools_public_static_cache_is_quarantined());
    }

    public function test_full_purge_cannot_clear_a_later_failure_or_an_active_purge(): void
    {
        ll_tools_public_static_cache_quarantine('original-failure');
        $full = ll_tools_public_static_cache_begin_purge('full-a');
        ll_tools_public_static_cache_begin_purge('targeted-b');
        ll_tools_public_static_cache_quarantine('later-publisher-failure');
        $this->assertTrue(ll_tools_public_static_cache_finish_purge('full-a', true, $full['previous_failure']));
        $this->assertTrue(ll_tools_public_static_cache_is_quarantined());
        $this->assertFalse(ll_tools_public_static_cache_clear_quarantine('later-publisher-failure'));
        $this->assertTrue(ll_tools_public_static_cache_finish_purge('targeted-b', true));
        $this->assertSame('later-publisher-failure', file_get_contents(ll_tools_public_static_cache_quarantine_file()));
        ll_tools_purge_public_static_cache();
        $this->assertFalse(ll_tools_public_static_cache_is_quarantined());
    }

    public function test_interrupted_purge_is_recovered_only_by_a_full_purge(): void
    {
        $file = ll_tools_public_static_cache_quarantine_file();
        file_put_contents($file, wp_json_encode(['active' => ['interrupted' => time() - 11 * MINUTE_IN_SECONDS], 'failure' => '']));
        ll_tools_purge_public_static_cache(['wordset_ids' => [999999]]);
        $this->assertTrue(ll_tools_public_static_cache_is_quarantined());
        ll_tools_purge_public_static_cache();
        $this->assertFalse(ll_tools_public_static_cache_is_quarantined());
    }

    public function test_public_schema_requests_only_schedule_cleanup_and_do_not_scan_or_call_providers(): void
    {
        $deny = static fn() => false;
        $scans = 0;
        $count = static function ($files) use (&$scans) { $scans++; return $files; };
        $old_dictionary = get_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION);
        $old_public = get_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION);
        update_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION, 0, false);
        update_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION, 0, false);
        delete_option('ll_tools_dictionary_static_cache_retry_after');
        delete_option('ll_tools_public_static_cache_retry_after');
        add_filter('ll_tools_schema_maintenance_upgrade_is_allowed', $deny);
        add_filter('ll_tools_static_cache_generated_files', $count);
        try {
            for ($i = 0; $i < 3; $i++) {
                ll_tools_dictionary_static_cache_maybe_purge_legacy_schema();
                ll_tools_public_static_cache_maybe_purge_legacy_schema();
            }
            $this->assertSame(0, $scans);
            $this->assertFalse(ll_tools_is_cacheable_dictionary_request());
            $this->assertFalse(ll_tools_is_cacheable_public_static_request());
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_SCHEMA_MAINTENANCE_HOOK, ['dictionary_static_cache']));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_SCHEMA_MAINTENANCE_HOOK, ['public_static_cache']));
        } finally {
            remove_filter('ll_tools_schema_maintenance_upgrade_is_allowed', $deny);
            remove_filter('ll_tools_static_cache_generated_files', $count);
            update_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION, $old_dictionary, false);
            update_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION, $old_public, false);
        }
    }

    public function test_failed_enumeration_preserves_schema_and_backs_off_across_requests(): void
    {
        $old = get_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION);
        $scans = 0;
        $fail = static function () use (&$scans) { $scans++; return false; };
        update_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION, 0, false);
        delete_option('ll_tools_dictionary_static_cache_retry_after');
        wp_mkdir_p(ll_tools_dictionary_static_cache_dir());
        add_filter('ll_tools_static_cache_generated_files', $fail);
        try {
            ll_tools_dictionary_static_cache_maybe_purge_legacy_schema();
            $this->assertSame(0, (int) get_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION));
            $this->assertGreaterThan(time(), (int) get_option('ll_tools_dictionary_static_cache_retry_after'));
            $first_scans = $scans;
            $this->completeLlToolsSimulatedRequest();
            ll_tools_dictionary_static_cache_maybe_purge_legacy_schema();
            $this->assertSame($first_scans, $scans);
        } finally {
            remove_filter('ll_tools_static_cache_generated_files', $fail);
            delete_option('ll_tools_dictionary_static_cache_retry_after');
            update_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION, $old, false);
        }
    }

    public function test_public_enumeration_failure_retains_quarantine_and_durable_retry(): void
    {
        $old = get_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION);
        $scans = 0;
        $fail = static function () use (&$scans) { $scans++; return false; };
        update_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION, 0, false);
        delete_option('ll_tools_public_static_cache_retry_after');
        add_filter('ll_tools_static_cache_generated_files', $fail);
        try {
            ll_tools_public_static_cache_maybe_purge_legacy_schema();
            $this->assertSame(0, (int) get_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION));
            $this->assertTrue(ll_tools_public_static_cache_is_quarantined());
            $this->assertGreaterThan(time(), (int) get_option('ll_tools_public_static_cache_retry_after'));
            $first_scans = $scans;
            $this->completeLlToolsSimulatedRequest();
            ll_tools_public_static_cache_maybe_purge_legacy_schema();
            $this->assertSame($first_scans, $scans);
        } finally {
            remove_filter('ll_tools_static_cache_generated_files', $fail);
            delete_option('ll_tools_public_static_cache_retry_after');
            update_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION, $old, false);
            ll_tools_purge_public_static_cache();
        }
    }

    public function test_public_static_cache_lock_and_generation_fail_closed_on_option_table_error(): void
    {
        global $wpdb;

        $original_options_table = $wpdb->options;
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        $wpdb->options = $original_options_table . '_missing_for_public_cache_test';

        try {
            $this->assertFalse(ll_tools_public_static_cache_acquire_rebuild_lock(md5('db-error-lock')));
            $this->assertSame('', ll_tools_public_static_cache_generation());
            $this->assertSame('', ll_tools_public_static_cache_rotate_generation());
            ll_tools_purge_public_static_cache();
        } finally {
            $wpdb->options = $original_options_table;
            $wpdb->suppress_errors($previous_suppress_errors);
            $wpdb->last_error = '';
        }

        $this->assertTrue(ll_tools_public_static_cache_is_quarantined());
        $this->assertFalse(ll_tools_is_cacheable_public_static_request());
        ll_tools_purge_public_static_cache(['wordset_ids' => [999999]]);
        $this->assertTrue(ll_tools_public_static_cache_is_quarantined());
        ll_tools_purge_public_static_cache();
        $this->assertFalse(ll_tools_public_static_cache_is_quarantined());
    }

    public function test_public_static_cache_excludes_password_lessons_even_with_valid_unlock_cookie(): void
    {
        $cookie_name = 'wp-postpass_' . COOKIEHASH;
        $original_cookie = $_COOKIE[$cookie_name] ?? null;

        try {
            require_once ABSPATH . WPINC . '/class-phpass.php';
            $hasher = new PasswordHash(8, true);
            foreach (['ll_vocab_lesson', 'll_content_lesson'] as $post_type) {
                $password = 'shared-cache-secret-' . $post_type;
                $post_id = self::factory()->post->create([
                    'post_type' => $post_type,
                    'post_status' => 'publish',
                    'post_title' => 'Protected Static Cache Lesson',
                    'post_password' => $password,
                ]);
                $_COOKIE[$cookie_name] = $hasher->HashPassword($password);

                $this->go_to(get_permalink($post_id));
                $this->assertFalse(post_password_required(get_post($post_id)));
                $this->assertNull(ll_tools_public_static_cache_request_identity());
            }
        } finally {
            if ($original_cookie === null) {
                unset($_COOKIE[$cookie_name]);
            } else {
                $_COOKIE[$cookie_name] = $original_cookie;
            }
        }
    }

    public function test_static_cache_excludes_raw_whitespace_passwords(): void
    {
        $dictionary_page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Whitespace Protected Dictionary',
            'post_content' => '[ll_dictionary]',
            'post_password' => '   ',
        ]);
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Whitespace Protected Entry',
            'post_password' => '   ',
        ]);
        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Whitespace Protected Lesson',
            'post_password' => '   ',
        ]);

        $this->assertSame('   ', (string) get_post($dictionary_page_id)->post_password);
        $this->assertFalse(ll_tools_dictionary_static_cache_entry_is_public($entry_id));

        $this->go_to(get_permalink($dictionary_page_id));
        $this->assertNull(ll_tools_dictionary_static_cache_request_identity());

        $this->go_to(get_permalink($lesson_id));
        $this->assertNull(ll_tools_public_static_cache_request_identity());
    }

    public function test_public_static_cache_file_freshness_helpers_detect_stale_files(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = trailingslashit($dir) . 'public-stale-helper-test.html';
        file_put_contents($file, '<!doctype html><html><body>stale helper</body></html>');
        touch($file, time() - 120);
        clearstatcache(true, $file);

        $this->assertFalse(ll_tools_public_static_cache_file_is_fresh($file, 60));
        $this->assertTrue(ll_tools_public_static_cache_file_is_stale($file, 60));

        touch($file, time());
        clearstatcache(true, $file);

        $this->assertTrue(ll_tools_public_static_cache_file_is_fresh($file, 60));
        $this->assertFalse(ll_tools_public_static_cache_file_is_stale($file, 60));
    }

    public function test_public_static_cache_reader_misses_while_publication_stripe_is_exclusive(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = trailingslashit($dir) . 'public-reader-publication-lock-test.html';
        file_put_contents(
            $file,
            ll_tools_public_static_cache_prepare_html_for_storage(
                '<!doctype html><html><body>' . str_repeat('shared reader lock ', 40) . '</body></html>'
            )
        );

        $publication_lock = ll_tools_public_static_cache_open_publication_lock($file, LOCK_EX);
        $this->assertIsResource($publication_lock);
        try {
            $this->assertNull(ll_tools_public_static_cache_read_prepared_file($file));
        } finally {
            ll_tools_public_static_cache_close_publication_lock($publication_lock);
        }

        $this->assertIsString(ll_tools_public_static_cache_read_prepared_file($file));
    }

    public function test_public_static_cache_publication_locks_use_bounded_stripes(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file_by_stripe = [];
        $collision = [];
        for ($index = 0; $index <= 256; $index++) {
            $file = trailingslashit($dir) . 'public-stripe-' . $index . '.html';
            $stripe = substr(hash('sha256', basename($file)), 0, 2);
            if (isset($file_by_stripe[$stripe])) {
                $collision = [$file_by_stripe[$stripe], $file];
                break;
            }
            $file_by_stripe[$stripe] = $file;
        }
        $this->assertCount(2, $collision);

        $first_lock = ll_tools_public_static_cache_open_publication_lock($collision[0], LOCK_EX);
        $this->assertIsResource($first_lock);
        try {
            $this->assertNull(ll_tools_public_static_cache_open_publication_lock($collision[1], LOCK_EX));
        } finally {
            ll_tools_public_static_cache_close_publication_lock($first_lock);
        }

        $this->assertLessThanOrEqual(
            256,
            count(glob(trailingslashit($dir) . '.ll-tools-public-static-publish-*.lock') ?: [])
        );
    }

    public function test_static_caches_do_not_cache_front_page_requests(): void
    {
        $old_show_on_front = get_option('show_on_front');
        $old_page_on_front = get_option('page_on_front');
        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Static Cache Front Page',
            'post_content' => '[ll_dictionary]',
        ]);

        update_option('show_on_front', 'page');
        update_option('page_on_front', $page_id);
        wp_set_current_user(0);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';

        try {
            $this->go_to('/');

            $this->assertTrue(is_front_page());
            $this->assertFalse(ll_tools_is_cacheable_dictionary_request());
            $this->assertFalse(ll_tools_public_static_cache_has_safe_request_shape());
        } finally {
            update_option('show_on_front', $old_show_on_front);
            update_option('page_on_front', $old_page_on_front);
        }
    }

    public function test_public_static_cache_allows_wordset_routes_that_resolve_as_home(): void
    {
        $old_show_on_front = get_option('show_on_front');
        $old_page_on_front = get_option('page_on_front');
        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Static Cache Wordset Host',
            'post_content' => '',
        ]);
        $term = wp_insert_term('Public Static Cache Home Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));

        $wordset = get_term((int) ($term['term_id'] ?? 0), 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        update_option('show_on_front', 'page');
        update_option('page_on_front', $page_id);
        wp_set_current_user(0);
        $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/' . $wordset->slug . '/';

        try {
            $this->go_to('/');
            set_query_var('ll_wordset_page', (string) $wordset->slug);
            set_query_var('ll_wordset_view', '');

            $this->assertTrue(is_front_page() || is_home());
            $this->assertTrue(ll_tools_is_wordset_page_context());
            $this->assertTrue(ll_tools_public_static_cache_has_safe_request_shape());
        } finally {
            update_option('show_on_front', $old_show_on_front);
            update_option('page_on_front', $old_page_on_front);
            set_query_var('ll_wordset_page', '');
            set_query_var('ll_wordset_view', '');
        }
    }

    public function test_public_static_cache_store_writes_when_php_status_is_unset(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $key = md5('public-store-test');
        $file = ll_tools_public_static_cache_file_path($key);
        $this->assertTrue(wp_mkdir_p(dirname($file)));
        @unlink($file);

        $lock_option = ll_tools_public_static_cache_rebuild_lock_option($key);
        delete_option($lock_option);
        $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $buffer_level = ob_get_level();
        $GLOBALS['ll_tools_public_static_cache_request'] = [
            'active' => true,
            'key' => $key,
            'file' => $file,
            'identity' => [
                'type' => 'wordset_main',
                'id' => 17,
                'path' => '/cached-wordset',
                'wordset_id' => 17,
            ],
            'lock_acquired' => true,
            'lease_value' => ll_tools_public_static_cache_get_rebuild_lease_value($key),
            'generation' => ll_tools_public_static_cache_generation([
                'type' => 'wordset_main',
                'id' => 17,
                'path' => '/cached-wordset',
                'wordset_id' => 17,
            ]),
            'buffer_level' => $buffer_level,
        ];

        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('public cache store test ', 40) . '</body></html>';
            ll_tools_store_public_static_cache();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_public_static_cache_request']);
        }

        $this->assertFileExists($file);
        $this->assertStringContainsString('public cache store test', (string) file_get_contents($file));
        $this->assertFalse(get_option($lock_option, false));
        delete_option($lock_option);
    }

    public function test_public_static_cache_purge_fences_capture_started_before_purge(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $key = md5('public-generation-fence-test');
        $file = ll_tools_public_static_cache_file_path($key);
        $this->assertTrue(wp_mkdir_p(dirname($file)));
        @unlink($file);
        $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $buffer_level = ob_get_level();
        $GLOBALS['ll_tools_public_static_cache_request'] = [
            'active' => true,
            'key' => $key,
            'file' => $file,
            'identity' => [
                'type' => 'wordset_main',
                'id' => 17,
                'path' => '/generation-fenced-wordset',
                'wordset_id' => 17,
            ],
            'lock_acquired' => true,
            'lease_value' => ll_tools_public_static_cache_get_rebuild_lease_value($key),
            'generation' => ll_tools_public_static_cache_generation([
                'type' => 'wordset_main',
                'id' => 17,
                'path' => '/generation-fenced-wordset',
                'wordset_id' => 17,
            ]),
            'buffer_level' => $buffer_level,
        ];

        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('stale captured output ', 40) . '</body></html>';
            ll_tools_purge_public_static_cache(['wordset_ids' => [999999]]);
            ll_tools_store_public_static_cache();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_public_static_cache_request']);
        }

        $this->assertFileDoesNotExist($file);
        $this->assertFalse(get_option(ll_tools_public_static_cache_rebuild_lock_option($key), false));
    }

    public function test_public_static_cache_rebuild_does_not_overwrite_successor_publication(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $key = md5('public-successor-publication-test');
        $file = ll_tools_public_static_cache_file_path($key);
        $this->assertTrue(wp_mkdir_p(dirname($file)));
        @unlink($file);
        $identity = [
            'type' => 'wordset_main',
            'id' => 42,
            'path' => '/successor-publication',
            'wordset_id' => 42,
        ];
        $generation = ll_tools_public_static_cache_generation($identity);
        $this->assertNotSame('', $generation);
        $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $buffer_level = ob_get_level();
        $GLOBALS['ll_tools_public_static_cache_request'] = [
            'active' => true,
            'key' => $key,
            'file' => $file,
            'identity' => $identity,
            'lock_acquired' => true,
            'lease_value' => ll_tools_public_static_cache_get_rebuild_lease_value($key),
            'generation' => $generation,
            'original_file_signature' => '',
            'buffer_level' => $buffer_level,
        ];

        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('older owner body ', 40) . '</body></html>';
            file_put_contents(
                $file,
                ll_tools_public_static_cache_prepare_html_for_storage(
                    '<!doctype html><html><body>' . str_repeat('successor body ', 40) . '</body></html>',
                    $identity,
                    $generation
                )
            );
            ll_tools_store_public_static_cache();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_public_static_cache_request']);
        }

        $stored = ll_tools_public_static_cache_read_prepared_file($file, $identity);
        $this->assertIsString($stored);
        $this->assertStringContainsString('successor body', $stored);
        $this->assertStringNotContainsString('older owner body', $stored);
    }

    public function test_public_static_cache_discards_owner_that_loses_lease_between_precheck_and_rename(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $key = md5('public-mid-publish-lease-turnover-test');
        $file = ll_tools_public_static_cache_file_path($key);
        $this->assertTrue(wp_mkdir_p(dirname($file)));
        @unlink($file);
        $identity = [
            'type' => 'wordset_main',
            'id' => 43,
            'path' => '/mid-publish-lease-turnover',
            'wordset_id' => 43,
        ];
        $generation = ll_tools_public_static_cache_generation($identity);
        $this->assertNotSame('', $generation);
        $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));

        $option_name = ll_tools_public_static_cache_rebuild_lock_option($key);
        $successor_lease = (time() + 60) . '|successor-publish-owner';
        $turnover_count = 0;
        $replace_lease = static function (array $context, string $publishing_file) use (
            &$turnover_count,
            $file,
            $option_name,
            $successor_lease
        ): void {
            if ($publishing_file !== $file) {
                return;
            }
            $turnover_count++;
            update_option($option_name, $successor_lease, false);
        };

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $buffer_level = ob_get_level();
        $GLOBALS['ll_tools_public_static_cache_request'] = [
            'active' => true,
            'key' => $key,
            'file' => $file,
            'identity' => $identity,
            'lock_acquired' => true,
            'lease_value' => ll_tools_public_static_cache_get_rebuild_lease_value($key),
            'generation' => $generation,
            'original_file_signature' => '',
            'buffer_level' => $buffer_level,
        ];

        add_action('ll_tools_public_static_cache_before_publish_rename', $replace_lease, 10, 2);
        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('expired owner body ', 40) . '</body></html>';
            ll_tools_store_public_static_cache();
        } finally {
            remove_action('ll_tools_public_static_cache_before_publish_rename', $replace_lease, 10);
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_public_static_cache_request']);
        }

        $this->assertSame(1, $turnover_count);
        $this->assertFileDoesNotExist($file);
        $this->assertSame($successor_lease, get_option($option_name));

        $GLOBALS['ll_tools_public_static_cache_rebuild_leases'][$key] = [
            'option_name' => $option_name,
            'lease_value' => $successor_lease,
        ];
        $GLOBALS['ll_tools_public_static_cache_request'] = [
            'active' => true,
            'key' => $key,
            'file' => $file,
            'identity' => $identity,
            'lock_acquired' => true,
            'lease_value' => $successor_lease,
            'generation' => $generation,
            'original_file_signature' => '',
            'buffer_level' => $buffer_level,
        ];

        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('successor owner body ', 40) . '</body></html>';
            ll_tools_store_public_static_cache();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_public_static_cache_request']);
        }

        $stored = ll_tools_public_static_cache_read_prepared_file($file, $identity);
        $this->assertIsString($stored);
        $this->assertStringContainsString('successor owner body', $stored);
        $this->assertStringNotContainsString('expired owner body', $stored);
    }

    public function test_public_static_cache_rejects_old_generation_file_without_deleting_it(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = trailingslashit($dir) . 'public-old-generation-test.html';
        $generation = ll_tools_public_static_cache_generation();
        $this->assertNotSame('', $generation);
        file_put_contents(
            $file,
            ll_tools_public_static_cache_prepare_html_for_storage(
                '<!doctype html><html><body>' . str_repeat('generation marker test ', 40) . '</body></html>',
                null,
                $generation
            )
        );

        $this->assertIsString(ll_tools_public_static_cache_read_prepared_file($file));
        $this->assertNotSame('', ll_tools_public_static_cache_rotate_generation());
        $this->assertNull(ll_tools_public_static_cache_read_prepared_file($file));
        $this->assertFileExists($file);
    }

    public function test_public_static_cache_targeted_generation_keeps_unrelated_identity_current(): void
    {
        $matching = [
            'type' => 'wordset_main',
            'id' => 17,
            'path' => '/matching-generation',
            'wordset_id' => 17,
        ];
        $unrelated = [
            'type' => 'wordset_main',
            'id' => 18,
            'path' => '/unrelated-generation',
            'wordset_id' => 18,
        ];
        $matching_before = ll_tools_public_static_cache_generation($matching);
        $unrelated_before = ll_tools_public_static_cache_generation($unrelated);

        $this->assertNotSame('', ll_tools_public_static_cache_rotate_generation(['wordset_ids' => [17]]));

        $this->assertNotSame($matching_before, ll_tools_public_static_cache_generation($matching));
        $this->assertSame($unrelated_before, ll_tools_public_static_cache_generation($unrelated));
    }

    public function test_public_static_cache_store_skips_oversized_payloads(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = trailingslashit($dir) . 'public-oversized-store-test.html';
        $meta_file = ll_tools_public_static_cache_meta_file_path($file);
        @unlink($file);
        @unlink($meta_file);

        $max_bytes_filter = static function (): int {
            return 600;
        };

        add_filter('ll_tools_public_static_cache_max_bytes', $max_bytes_filter);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $buffer_level = ob_get_level();
        $GLOBALS['ll_tools_public_static_cache_request'] = [
            'active' => true,
            'file' => $file,
            'identity' => [
                'type' => 'wordset_main',
                'id' => 17,
                'path' => '/oversized-cached-wordset',
                'wordset_id' => 17,
            ],
            'buffer_level' => $buffer_level,
        ];

        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('oversized public cache payload ', 40) . '</body></html>';
            $this->assertGreaterThan(600, ob_get_length());
            ll_tools_store_public_static_cache();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_public_static_cache_request']);
            remove_filter('ll_tools_public_static_cache_max_bytes', $max_bytes_filter);
        }

        $this->assertFileDoesNotExist($file);
        $this->assertFileDoesNotExist($meta_file);
    }

    public function test_public_static_cache_store_runs_before_wordpress_flushes_output_buffers(): void
    {
        $this->assertSame(0, has_action('shutdown', 'll_tools_store_public_static_cache'));
    }

    public function test_public_static_cache_purge_removes_html_files(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = trailingslashit($dir) . 'public-test.html';
        $tmp = trailingslashit($dir) . 'public-test.html.tmp-abc';
        $key = md5('public-static-cache-purge-lock-test');
        $lock_option = ll_tools_public_static_cache_rebuild_lock_option($key);
        file_put_contents($file, '<!doctype html><html><body>cached</body></html>');
        file_put_contents($tmp, 'tmp');
        delete_option($lock_option);
        $this->assertTrue(ll_tools_public_static_cache_acquire_rebuild_lock($key));
        $this->assertFileExists($file);
        $this->assertFileExists($tmp);
        $this->assertNotFalse(get_option($lock_option, false));

        ll_tools_purge_public_static_cache();

        $this->assertFileDoesNotExist($file);
        $this->assertFileDoesNotExist($tmp);
        $this->assertFalse(get_option($lock_option, false));
    }

    public function test_static_cache_purge_helper_clears_dictionary_and_public_files(): void
    {
        $dictionary_dir = ll_tools_dictionary_static_cache_dir();
        $public_dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dictionary_dir);
        $this->assertNotSame('', $public_dir);
        $this->assertTrue(wp_mkdir_p($dictionary_dir));
        $this->assertTrue(wp_mkdir_p($public_dir));

        $dictionary_file = trailingslashit($dictionary_dir) . 'dictionary-helper-test.html';
        $public_file = trailingslashit($public_dir) . 'public-helper-test.html';
        file_put_contents($dictionary_file, '<!doctype html><html><body>dictionary</body></html>');
        file_put_contents($public_file, '<!doctype html><html><body>public</body></html>');
        ll_tools_public_static_cache_write_meta($public_file, 'helper-test', [
            'type' => 'wordset_main',
            'id' => 17,
            'path' => '/helper-test',
            'wordset_id' => 17,
        ]);

        $result = ll_tools_purge_static_caches();

        $this->assertSame('all', $result['target']);
        $this->assertSame(2, (int) $result['deleted']);
        $this->assertSame(1, (int) $result['caches']['dictionary']['deleted']);
        $this->assertSame(1, (int) $result['caches']['public']['deleted']);
        $this->assertIsArray($result['edge']['cloudflare'] ?? null);
        $this->assertFalse((bool) ($result['edge']['cloudflare']['attempted'] ?? true));
        $this->assertFileDoesNotExist($dictionary_file);
        $this->assertFileDoesNotExist($public_file);
        $this->assertFileDoesNotExist(ll_tools_public_static_cache_meta_file_path($public_file));
    }

    public function test_security_schema_migration_removes_only_generated_static_cache_files(): void
    {
        $dictionary_dir = ll_tools_dictionary_static_cache_dir();
        $public_dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dictionary_dir);
        $this->assertNotSame('', $public_dir);
        $this->assertTrue(wp_mkdir_p($dictionary_dir));
        $this->assertTrue(wp_mkdir_p($public_dir));

        $dictionary_file = trailingslashit($dictionary_dir) . 'dictionary-legacy-security-schema.html';
        $dictionary_unrelated = trailingslashit($dictionary_dir) . 'keep-unrelated.txt';
        $public_file = trailingslashit($public_dir) . 'public-legacy-security-schema.html';
        $public_unrelated = trailingslashit($public_dir) . 'keep-unrelated.txt';
        file_put_contents($dictionary_file, '<!doctype html><html><body>legacy dictionary cache</body></html>');
        file_put_contents($dictionary_unrelated, 'keep');
        file_put_contents($public_file, '<!doctype html><html><body>legacy public cache</body></html>');
        file_put_contents($public_unrelated, 'keep');

        $old_dictionary_schema = get_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION, false);
        $old_public_schema = get_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION, false);
        update_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION, LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA - 1, false);
        update_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION, LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA - 1, false);

        try {
            ll_tools_dictionary_static_cache_maybe_purge_legacy_schema();
            ll_tools_public_static_cache_maybe_purge_legacy_schema();

            $this->assertFileDoesNotExist($dictionary_file);
            $this->assertFileExists($dictionary_unrelated);
            $this->assertFileDoesNotExist($public_file);
            $this->assertFileExists($public_unrelated);
            $this->assertSame(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA, (int) get_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION));
            $this->assertSame(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA, (int) get_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION));
        } finally {
            @unlink($dictionary_unrelated);
            @unlink($public_unrelated);
            if ($old_dictionary_schema === false) {
                delete_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION);
            } else {
                update_option(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION, $old_dictionary_schema, false);
            }
            if ($old_public_schema === false) {
                delete_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION);
            } else {
                update_option(LL_TOOLS_PUBLIC_STATIC_CACHE_SCHEMA_OPTION, $old_public_schema, false);
            }
        }
    }

    public function test_static_cache_purge_does_not_call_cloudflare_when_not_configured(): void
    {
        $http_requests = [];
        $http_filter = static function ($preempt, $args, $url) use (&$http_requests) {
            $http_requests[] = [
                'url' => $url,
                'args' => $args,
            ];
            return new WP_Error('unexpected_http', 'Cloudflare purge should not run without configuration.');
        };

        add_filter('pre_http_request', $http_filter, 10, 3);
        try {
            $result = ll_tools_purge_static_caches('dictionary');
        } finally {
            remove_filter('pre_http_request', $http_filter, 10);
        }

        $edge = $result['edge']['cloudflare'] ?? [];
        $this->assertIsArray($edge);
        $this->assertFalse((bool) ($edge['configured'] ?? true));
        $this->assertFalse((bool) ($edge['attempted'] ?? true));
        $this->assertSame('not_configured', (string) ($edge['error'] ?? ''));
        $this->assertSame([], $http_requests);
    }

    public function test_static_cache_purge_respects_cloudflare_disabled_filter_when_configured(): void
    {
        $zone_filter = static function (): string {
            return 'test-zone-id';
        };
        $token_filter = static function (): string {
            return 'test-api-token';
        };
        $enabled_filter = static function (): bool {
            return false;
        };
        $http_requests = [];
        $http_filter = static function ($preempt, $args, $url) use (&$http_requests) {
            $http_requests[] = [
                'url' => $url,
                'args' => $args,
            ];
            return new WP_Error('unexpected_http', 'Cloudflare purge should not run while disabled.');
        };

        add_filter('ll_tools_cloudflare_static_cache_zone_id', $zone_filter);
        add_filter('ll_tools_cloudflare_static_cache_api_token', $token_filter);
        add_filter('ll_tools_cloudflare_static_cache_purge_enabled', $enabled_filter);
        add_filter('pre_http_request', $http_filter, 10, 3);
        try {
            $result = ll_tools_purge_static_caches('dictionary');
        } finally {
            remove_filter('pre_http_request', $http_filter, 10);
            remove_filter('ll_tools_cloudflare_static_cache_purge_enabled', $enabled_filter);
            remove_filter('ll_tools_cloudflare_static_cache_api_token', $token_filter);
            remove_filter('ll_tools_cloudflare_static_cache_zone_id', $zone_filter);
        }

        $edge = $result['edge']['cloudflare'] ?? [];
        $this->assertIsArray($edge);
        $this->assertTrue((bool) ($edge['configured'] ?? false));
        $this->assertFalse((bool) ($edge['enabled'] ?? true));
        $this->assertFalse((bool) ($edge['attempted'] ?? true));
        $this->assertSame('disabled', (string) ($edge['error'] ?? ''));
        $this->assertSame([], $http_requests);
    }

    public function test_dictionary_static_cache_purge_sends_dictionary_url_to_cloudflare_when_configured(): void
    {
        $dictionary_page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Cloudflare Dictionary',
            'post_content' => '[ll_dictionary]',
        ]);
        $secondary_dictionary_page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Cloudflare Secondary Dictionary',
            'post_content' => '<!-- wp:shortcode -->[ll_dictionary wordset="0"]<!-- /wp:shortcode -->',
        ]);
        update_option('ll_default_dictionary_page_id', $dictionary_page_id);
        $dictionary_url = (string) get_permalink($dictionary_page_id);
        $secondary_dictionary_url = (string) get_permalink($secondary_dictionary_page_id);
        $this->assertNotSame('', $dictionary_url);
        $this->assertNotSame('', $secondary_dictionary_url);

        $zone_filter = static function (): string {
            return 'test-zone-id';
        };
        $token_filter = static function (): string {
            return 'test-api-token';
        };
        $http_requests = [];
        $http_filter = static function ($preempt, $args, $url) use (&$http_requests) {
            $http_requests[] = [
                'url' => $url,
                'args' => $args,
            ];

            return [
                'headers' => [],
                'body' => wp_json_encode(['success' => true]),
                'response' => [
                    'code' => 200,
                    'message' => 'OK',
                ],
                'cookies' => [],
                'filename' => null,
            ];
        };

        ll_tools_cloudflare_static_cache_reset_purge_once_state();
        add_filter('ll_tools_cloudflare_static_cache_zone_id', $zone_filter);
        add_filter('ll_tools_cloudflare_static_cache_api_token', $token_filter);
        add_filter('pre_http_request', $http_filter, 10, 3);
        try {
            $result = ll_tools_purge_static_caches('dictionary');
        } finally {
            remove_filter('pre_http_request', $http_filter, 10);
            remove_filter('ll_tools_cloudflare_static_cache_api_token', $token_filter);
            remove_filter('ll_tools_cloudflare_static_cache_zone_id', $zone_filter);
        }

        $edge = $result['edge']['cloudflare'] ?? [];
        $this->assertIsArray($edge);
        $this->assertTrue((bool) ($edge['configured'] ?? false));
        $this->assertTrue((bool) ($edge['attempted'] ?? false));
        $this->assertTrue((bool) ($edge['purged'] ?? false));
        $this->assertSame([$dictionary_url, $secondary_dictionary_url], $edge['urls'] ?? []);
        $this->assertCount(1, $http_requests);
        $this->assertSame('https://api.cloudflare.com/client/v4/zones/test-zone-id/purge_cache', (string) ($http_requests[0]['url'] ?? ''));

        $args = $http_requests[0]['args'] ?? [];
        $this->assertSame('Bearer test-api-token', (string) ($args['headers']['Authorization'] ?? ''));
        $body = json_decode((string) ($args['body'] ?? ''), true);
        $this->assertSame(['files' => [$dictionary_url, $secondary_dictionary_url]], $body);
    }

    public function test_static_cache_purge_can_request_cloudflare_purge_everything(): void
    {
        $zone_filter = static function (): string {
            return 'test-zone-id';
        };
        $token_filter = static function (): string {
            return 'test-api-token';
        };
        $http_requests = [];
        $http_filter = static function ($preempt, $args, $url) use (&$http_requests) {
            $http_requests[] = [
                'url' => $url,
                'args' => $args,
            ];

            return [
                'headers' => [],
                'body' => wp_json_encode(['success' => true]),
                'response' => [
                    'code' => 200,
                    'message' => 'OK',
                ],
                'cookies' => [],
                'filename' => null,
            ];
        };

        ll_tools_cloudflare_static_cache_reset_purge_once_state();
        add_filter('ll_tools_cloudflare_static_cache_zone_id', $zone_filter);
        add_filter('ll_tools_cloudflare_static_cache_api_token', $token_filter);
        add_filter('pre_http_request', $http_filter, 10, 3);
        try {
            $result = ll_tools_purge_static_caches('all', [
                'cloudflare_purge_everything' => true,
            ]);
        } finally {
            remove_filter('pre_http_request', $http_filter, 10);
            remove_filter('ll_tools_cloudflare_static_cache_api_token', $token_filter);
            remove_filter('ll_tools_cloudflare_static_cache_zone_id', $zone_filter);
        }

        $edge = $result['edge']['cloudflare'] ?? [];
        $this->assertIsArray($edge);
        $this->assertTrue((bool) ($edge['purge_everything'] ?? false));
        $this->assertTrue((bool) ($edge['attempted'] ?? false));
        $this->assertTrue((bool) ($edge['purged'] ?? false));
        $this->assertCount(1, $http_requests);

        $args = $http_requests[0]['args'] ?? [];
        $body = json_decode((string) ($args['body'] ?? ''), true);
        $this->assertSame(['purge_everything' => true], $body);
    }

    public function test_static_cache_purge_capability_defaults_to_manage_options(): void
    {
        $viewer_id = self::factory()->user->create(['role' => 'subscriber']);
        $viewer = get_user_by('id', $viewer_id);
        $this->assertInstanceOf(WP_User::class, $viewer);
        $viewer->add_cap('view_ll_tools');
        clean_user_cache($viewer_id);
        wp_set_current_user($viewer_id);

        $this->assertFalse(ll_tools_current_user_can_purge_static_cache());

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->assertTrue(ll_tools_current_user_can_purge_static_cache());
    }

    public function test_public_static_cache_targeted_purge_keeps_unrelated_wordset_files(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $matching = trailingslashit($dir) . 'public-matching.html';
        $unrelated = trailingslashit($dir) . 'public-unrelated.html';
        file_put_contents($matching, '<!doctype html><html><body>matching</body></html>');
        file_put_contents($unrelated, '<!doctype html><html><body>unrelated</body></html>');

        ll_tools_public_static_cache_write_meta($matching, 'matching', [
            'type' => 'wordset_main',
            'id' => 17,
            'path' => '/matching',
            'wordset_id' => 17,
        ]);
        ll_tools_public_static_cache_write_meta($unrelated, 'unrelated', [
            'type' => 'wordset_main',
            'id' => 18,
            'path' => '/unrelated',
            'wordset_id' => 18,
        ]);

        $deleted = ll_tools_purge_public_static_cache(['wordset_ids' => [17]]);

        $this->assertSame(1, $deleted);
        $this->assertFileDoesNotExist($matching);
        $this->assertFileDoesNotExist(ll_tools_public_static_cache_meta_file_path($matching));
        $this->assertFileExists($unrelated);
        $this->assertFileExists(ll_tools_public_static_cache_meta_file_path($unrelated));
    }

    public function test_public_static_cache_targeted_purge_deletes_legacy_files_without_metadata(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $legacy = trailingslashit($dir) . 'public-legacy.html';
        file_put_contents($legacy, '<!doctype html><html><body>legacy</body></html>');

        $deleted = ll_tools_purge_public_static_cache(['wordset_ids' => [17]]);

        $this->assertSame(1, $deleted);
        $this->assertFileDoesNotExist($legacy);
    }

    public function test_public_static_cache_draft_save_does_not_purge_public_files(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = $this->writePublicCacheFileForWordset($dir, 17, 'draft-save');
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_title' => 'Draft Cache Word',
        ]);

        ll_tools_public_static_cache_purge_on_post_change((int) $word_id);

        $this->assertFileExists($file);
    }

    public function test_public_static_cache_publish_status_transition_purges_public_files(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'draft',
            'post_title' => 'Draft Lesson Becoming Public',
        ]);
        // The explicit transition below represents a later request. The draft
        // creation already consumed this request's coalesced purge guard.
        $this->completeLlToolsSimulatedRequest();
        $file = trailingslashit($dir) . 'public-status-purge.html';
        file_put_contents($file, '<!doctype html><html><body>status purge</body></html>');
        ll_tools_public_static_cache_write_meta($file, 'status-purge', [
            'type' => 'vocab_lesson',
            'id' => (int) $lesson_id,
            'path' => '/status-purge',
            'wordset_id' => 0,
        ]);

        ll_tools_public_static_cache_purge_on_status_transition('publish', 'draft', get_post((int) $lesson_id));

        $this->assertFileDoesNotExist($file);
    }

    public function test_public_static_cache_term_move_purges_old_and_new_wordsets_only(): void
    {
        $dir = ll_tools_public_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $old = wp_insert_term('Old Public Cache Wordset', 'wordset');
        $new = wp_insert_term('New Public Cache Wordset', 'wordset');
        $unrelated = wp_insert_term('Unrelated Public Cache Wordset', 'wordset');
        $this->assertIsArray($old);
        $this->assertIsArray($new);
        $this->assertIsArray($unrelated);

        $old_id = (int) ($old['term_id'] ?? 0);
        $new_id = (int) ($new['term_id'] ?? 0);
        $unrelated_id = (int) ($unrelated['term_id'] ?? 0);
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Moved Cache Word',
        ]);

        $old_term = get_term($old_id, 'wordset');
        $new_term = get_term($new_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $old_term);
        $this->assertInstanceOf(WP_Term::class, $new_term);
        ll_tools_public_static_cache_reset_purge_once_state();
        $old_file = $this->writePublicCacheFileForWordset($dir, $old_id, 'old');
        $new_file = $this->writePublicCacheFileForWordset($dir, $new_id, 'new');
        $unrelated_file = $this->writePublicCacheFileForWordset($dir, $unrelated_id, 'unrelated-term-move');

        ll_tools_public_static_cache_purge_on_object_terms_change(
            (int) $word_id,
            [$new_id],
            [(int) $new_term->term_taxonomy_id],
            'wordset',
            false,
            [(int) $old_term->term_taxonomy_id]
        );

        $this->assertFileDoesNotExist($old_file);
        $this->assertFileDoesNotExist($new_file);
        $this->assertFileExists($unrelated_file);
    }

    private function writePublicCacheFileForWordset(string $dir, int $wordset_id, string $slug): string
    {
        $file = trailingslashit($dir) . 'public-' . sanitize_key($slug) . '.html';
        file_put_contents($file, '<!doctype html><html><body>' . esc_html($slug) . '</body></html>');
        ll_tools_public_static_cache_write_meta($file, sanitize_key($slug), [
            'type' => 'wordset_main',
            'id' => $wordset_id,
            'path' => '/' . sanitize_key($slug),
            'wordset_id' => $wordset_id,
        ]);

        return $file;
    }

    private function clear404Flag(): void
    {
        $wp_query = $GLOBALS['wp_query'] ?? null;
        if ($wp_query instanceof WP_Query) {
            $wp_query->is_404 = false;
        }
    }
}
