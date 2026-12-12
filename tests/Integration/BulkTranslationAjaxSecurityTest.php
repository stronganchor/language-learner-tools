<?php
declare(strict_types=1);

final class BulkTranslationAjaxSecurityTest extends LL_Tools_TestCase
{
    /** @var array<string,mixed> */
    private $postBackup = [];

    /** @var array<string,mixed> */
    private $requestBackup = [];

    /** @var array<string,mixed> */
    private $getBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->postBackup = $_POST;
        $this->requestBackup = $_REQUEST;
        $this->getBackup = $_GET;
    }

    protected function tearDown(): void
    {
        $_POST = $this->postBackup;
        $_REQUEST = $this->requestBackup;
        $_GET = $this->getBackup;
        parent::tearDown();
    }

    public function test_fetch_requires_view_ll_tools_cap(): void
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'No Cap Word',
        ]);

        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user_id);

        $_POST = [
            'nonce' => wp_create_nonce('ll-bulk-translations'),
            'ids' => [$word_id],
        ];
        $_REQUEST = $_POST;

        $response = $this->runJsonEndpoint(static function (): void {
            ll_ajax_bulk_translations_fetch();
        });

        $this->assertFalse((bool) ($response['success'] ?? true));
        $this->assertStringContainsString('permission', strtolower((string) (($response['data']['message'] ?? ''))));
    }

    public function test_fetch_rejects_selected_ids_when_none_are_editable(): void
    {
        $viewer_id = self::factory()->user->create(['role' => 'author']);
        $viewer = get_user_by('id', $viewer_id);
        $this->assertInstanceOf(WP_User::class, $viewer);
        $viewer->add_cap('view_ll_tools');
        clean_user_cache($viewer_id);

        $owner_id = self::factory()->user->create(['role' => 'author']);
        $other_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_author' => $owner_id,
            'post_title' => 'Other Author Word',
        ]);

        wp_set_current_user($viewer_id);
        $_POST = [
            'nonce' => wp_create_nonce('ll-bulk-translations'),
            'ids' => [$other_word_id],
        ];
        $_REQUEST = $_POST;

        $response = $this->runJsonEndpoint(static function (): void {
            ll_ajax_bulk_translations_fetch();
        });

        $this->assertFalse((bool) ($response['success'] ?? true));
        $this->assertStringContainsString('selected items', strtolower((string) (($response['data']['message'] ?? ''))));
    }

    public function test_fetch_returns_only_editable_rows_from_mixed_selection(): void
    {
        $editor_id = self::factory()->user->create(['role' => 'author']);
        $editor = get_user_by('id', $editor_id);
        $this->assertInstanceOf(WP_User::class, $editor);
        $editor->add_cap('view_ll_tools');
        clean_user_cache($editor_id);

        $other_author_id = self::factory()->user->create(['role' => 'author']);
        $own_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_author' => $editor_id,
            'post_title' => 'Own Editable Word',
        ]);
        $other_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_author' => $other_author_id,
            'post_title' => 'Other Locked Word',
        ]);

        wp_set_current_user($editor_id);
        $_POST = [
            'nonce' => wp_create_nonce('ll-bulk-translations'),
            'ids' => [$own_word_id, $other_word_id],
        ];
        $_REQUEST = $_POST;

        $response = $this->runJsonEndpoint(static function (): void {
            ll_ajax_bulk_translations_fetch();
        });

        $this->assertTrue((bool) ($response['success'] ?? false));
        $rows = (array) (($response['data']['rows'] ?? []));
        $this->assertCount(1, $rows);
        $row = (array) ($rows[0] ?? []);
        $this->assertSame($own_word_id, (int) ($row['id'] ?? 0));
    }

    public function test_save_reports_skipped_for_non_editable_and_non_target_rows(): void
    {
        $editor_id = self::factory()->user->create(['role' => 'author']);
        $editor = get_user_by('id', $editor_id);
        $this->assertInstanceOf(WP_User::class, $editor);
        $editor->add_cap('view_ll_tools');
        clean_user_cache($editor_id);

        $other_author_id = self::factory()->user->create(['role' => 'author']);
        $own_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_author' => $editor_id,
            'post_title' => 'Own Word Save',
        ]);
        $other_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_author' => $other_author_id,
            'post_title' => 'Other Word Save',
        ]);
        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_author' => $editor_id,
            'post_title' => 'Page Should Skip',
        ]);

        wp_set_current_user($editor_id);
        $_POST = [
            'nonce' => wp_create_nonce('ll-bulk-translations'),
            'rows' => [
                ['id' => $own_word_id, 'translation' => 'own translation'],
                ['id' => $other_word_id, 'translation' => 'other translation'],
                ['id' => $page_id, 'translation' => 'page translation'],
            ],
        ];
        $_REQUEST = $_POST;

        $response = $this->runJsonEndpoint(static function (): void {
            ll_ajax_bulk_translations_save();
        });

        $this->assertTrue((bool) ($response['success'] ?? false));
        $data = (array) ($response['data'] ?? []);
        $this->assertSame(1, (int) ($data['saved'] ?? 0));
        $this->assertSame(2, (int) ($data['skipped'] ?? 0));
        $this->assertSame([$own_word_id => 'own translation'], $data['saved_translations']);
        $this->assertSame('own translation', (string) get_post_meta($own_word_id, 'word_translation', true));
        $this->assertSame('', (string) get_post_meta($other_word_id, 'word_translation', true));
    }

    public function test_legacy_and_canonical_word_translations_use_the_correct_direction_and_confirm_only_stored_values(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($wordset, LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY, 'translation');
        update_term_meta($wordset, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, 'English');
        update_term_meta($wordset, 'll_language', 'German');
        $legacy = self::factory()->post->create(['post_type' => 'words', 'post_title' => 'Morning']);
        $canonical = self::factory()->post->create(['post_type' => 'words', 'post_title' => 'Old title']);
        $failed = self::factory()->post->create(['post_type' => 'word_images', 'post_title' => 'Image']);
        wp_set_object_terms($legacy, [$wordset], 'wordset');
        wp_set_object_terms($canonical, [$wordset], 'wordset');
        delete_post_meta($legacy, LL_TOOLS_WORD_TARGET_TEXT_META_KEY);
        update_post_meta($canonical, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, 'Abend');
        update_option('ll_deepl_api_key', 'fixture-key');
        $requests = [];
        $http = static function ($response, $args) use (&$requests) {
            $requests[] = $args['body'];
            return ['response' => ['code' => 200], 'body' => '{"translations":[{"text":"fixture"}]}'];
        };
        add_filter('pre_http_request', $http, 10, 2);
        try {
            $_REQUEST = $_POST = ['nonce' => wp_create_nonce('ll-bulk-translations'), 'ids' => [$legacy, $canonical]];
            $this->runJsonEndpoint('ll_ajax_bulk_translations_fetch');
        } finally {
            remove_filter('pre_http_request', $http);
        }
        $this->assertCount(2, $requests);
        $this->assertSame(['Morning', 'Abend'], array_column($requests, 'text'));
        $this->assertSame(['EN', 'DE'], array_column($requests, 'source_lang'));
        $this->assertSame(['DE', 'EN'], array_column($requests, 'target_lang'));

        $denied = static function ($result, $id, $key) use ($failed) {
            return $id === $failed && $key === 'word_translation' ? false : $result;
        };
        add_filter('update_post_metadata', $denied, 10, 3);
        try {
            $_REQUEST = $_POST = wp_slash([
                'nonce' => wp_create_nonce('ll-bulk-translations'),
                'rows' => [
                    ['id' => $legacy, 'translation' => 'Morgen'],
                    ['id' => $canonical, 'translation' => 'Evening\\night'],
                    ['id' => $failed, 'translation' => 'Image suggestion'],
                ],
            ]);
            $response = $this->runJsonEndpoint('ll_ajax_bulk_translations_save');
        } finally {
            remove_filter('update_post_metadata', $denied);
        }
        $this->assertSame([$legacy => 'Morgen', $canonical => 'Evening\\night'], $response['data']['saved_translations']);
        $this->assertSame(1, $response['data']['skipped']);
        $this->assertSame('Morgen', ll_tools_get_word_target_text($legacy));
        $this->assertSame([], ll_tools_get_word_translation_map($legacy));
        $this->assertSame('Evening\\night', ll_tools_get_word_translation_map($canonical)['en']);
    }

    public function test_migrate_only_copies_legacy_meta_for_editable_posts(): void
    {
        $editor_id = self::factory()->user->create(['role' => 'author']);
        $editor = get_user_by('id', $editor_id);
        $this->assertInstanceOf(WP_User::class, $editor);
        $editor->add_cap('view_ll_tools');
        clean_user_cache($editor_id);

        $other_author_id = self::factory()->user->create(['role' => 'author']);
        $own_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_author' => $editor_id,
            'post_title' => 'Own Legacy Word',
        ]);
        $other_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_author' => $other_author_id,
            'post_title' => 'Other Legacy Word',
        ]);
        update_post_meta($own_word_id, 'word_english_meaning', 'legacy own');
        update_post_meta($other_word_id, 'word_english_meaning', 'legacy other');
        delete_post_meta($own_word_id, 'word_translation');
        delete_post_meta($other_word_id, 'word_translation');

        wp_set_current_user($editor_id);
        $_POST = [
            '_wpnonce' => wp_create_nonce('ll-bulk-translations'),
        ];
        $_REQUEST = $_POST;

        $redirect = $this->captureRedirect(static function (): void {
            ll_handle_bulk_translations_migrate();
        });
        $query = $this->parseRedirectQuery($redirect);

        $this->assertSame('1', (string) ($query['migrated'] ?? ''));
        $this->assertSame('legacy own', (string) get_post_meta($own_word_id, 'word_translation', true));
        $this->assertSame('', (string) get_post_meta($other_word_id, 'word_translation', true));
    }

    public function test_migrate_repairs_empty_mirrors_and_retries_a_rejected_localized_write(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($wordset, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, 'English');
        $first = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        $second = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        foreach ([$first, $second] as $word_id) {
            wp_set_object_terms($word_id, [$wordset], 'wordset');
            update_post_meta($word_id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, 'target');
            update_post_meta($word_id, 'word_translation', '');
            update_post_meta($word_id, 'word_english_meaning', 'old');
        }
        ll_tools_update_word_default_translation_text($first, 'newer', false);
        $this->assertSame('', get_post_meta($first, 'word_translation', true));

        $migrate = function (int $cursor): array {
            $_REQUEST = $_POST = ['_wpnonce' => wp_create_nonce('ll-bulk-translations'), 'll_migration_cursor' => $cursor];
            return $this->parseRedirectQuery($this->captureRedirect('ll_handle_bulk_translations_migrate'));
        };
        $reject_map = static function ($previous, $id, $key) use ($second) {
            return $id === $second && $key === LL_TOOLS_WORD_TRANSLATIONS_META_KEY ? false : $previous;
        };
        add_filter('update_post_metadata', $reject_map, 10, 3);
        try {
            $stopped = $migrate(0);
        } finally {
            remove_filter('update_post_metadata', $reject_map);
        }
        $this->assertSame('1', $stopped['migration_failed']);
        $this->assertSame('1', $stopped['migrated']);
        $this->assertSame($first, (int) $stopped['migration_cursor']);
        $this->assertSame('newer', get_post_meta($first, 'word_translation', true));
        $this->assertSame('newer', ll_tools_get_word_translation_map($first)['en']);
        $this->assertSame('', get_post_meta($second, 'word_translation', true));
        $retried = $migrate((int) $stopped['migration_cursor']);
        $this->assertSame('0', $retried['migration_has_more']);
        $this->assertSame('1', $retried['migrated']);
        $this->assertSame('old', ll_tools_get_word_translation_map($second)['en']);
        $this->assertSame('old', get_post_meta($second, 'word_translation', true));
    }

    public function test_migrate_pages_legacy_rows_with_a_resumable_cursor(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $word_ids = [];
        for ($index = 1; $index <= 5; $index++) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_author' => $admin_id,
                'post_title' => 'Paged Legacy Word ' . $index,
            ]);
            update_post_meta($word_id, 'word_english_meaning', 'Legacy value ' . $index);
            delete_post_meta($word_id, 'word_translation');
            $word_ids[] = (int) $word_id;
        }

        $batch_size = static function (): int {
            return 2;
        };
        add_filter('ll_tools_bulk_translations_migration_batch_size', $batch_size);
        try {
            $cursor = 0;
            $migrated_total = 0;
            for ($batch = 1; $batch <= 3; $batch++) {
                $_POST = [
                    '_wpnonce' => wp_create_nonce('ll-bulk-translations'),
                    'll_migration_cursor' => (string) $cursor,
                    'll_migration_total' => (string) $migrated_total,
                ];
                $_REQUEST = $_POST;

                $redirect = $this->captureRedirect(static function (): void {
                    ll_handle_bulk_translations_migrate();
                });
                $query = $this->parseRedirectQuery($redirect);
                $migrated_total = (int) ($query['migrated_total'] ?? 0);
                $cursor = (int) ($query['migration_cursor'] ?? 0);

                $expected_total = min(5, $batch * 2);
                $this->assertSame($expected_total, $migrated_total);
                $this->assertSame($batch < 3 ? '1' : '0', (string) ($query['migration_has_more'] ?? '0'));
                $this->assertSame($batch < 3 ? 2 : 1, (int) ($query['migrated'] ?? 0));
            }
        } finally {
            remove_filter('ll_tools_bulk_translations_migration_batch_size', $batch_size);
        }

        foreach ($word_ids as $index => $word_id) {
            $this->assertSame('Legacy value ' . ($index + 1), (string) get_post_meta($word_id, 'word_translation', true));
        }
    }

    public function test_save_rejects_missing_nonce(): void
    {
        $editor_id = self::factory()->user->create(['role' => 'author']);
        $editor = get_user_by('id', $editor_id);
        $this->assertInstanceOf(WP_User::class, $editor);
        $editor->add_cap('view_ll_tools');
        clean_user_cache($editor_id);
        wp_set_current_user($editor_id);

        $_POST = [
            'rows' => [
                ['id' => 123, 'translation' => 'missing nonce value'],
            ],
        ];
        $_REQUEST = $_POST;

        $dieMessage = $this->runEndpointExpectWpDie(static function (): void {
            ll_ajax_bulk_translations_save();
        }, true);

        $this->assertSame('-1', $dieMessage);
    }

    /**
     * @return array<string,mixed>
     */
    private function runJsonEndpoint(callable $callback): array
    {
        $dieHandler = static function (): void {
            throw new RuntimeException('wp_die');
        };
        $dieFilter = static function () use ($dieHandler) {
            return $dieHandler;
        };
        $ajaxDieFilter = static function () use ($dieHandler) {
            return $dieHandler;
        };
        $doingAjaxFilter = static function (): bool {
            return true;
        };

        add_filter('wp_die_handler', $dieFilter);
        add_filter('wp_die_ajax_handler', $ajaxDieFilter);
        add_filter('wp_doing_ajax', $doingAjaxFilter);

        ob_start();
        try {
            $callback();
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_handler', $dieFilter);
            remove_filter('wp_die_ajax_handler', $ajaxDieFilter);
            remove_filter('wp_doing_ajax', $doingAjaxFilter);
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected JSON response payload.');
        return $decoded;
    }

    private function runEndpointExpectWpDie(callable $callback, bool $doingAjax): string
    {
        $captured = '';
        $dieHandler = static function ($message = '') use (&$captured): void {
            if (is_scalar($message)) {
                $captured = (string) $message;
            } else {
                $captured = '';
            }
            throw new RuntimeException('wp_die');
        };
        $dieFilter = static function () use ($dieHandler) {
            return $dieHandler;
        };
        $ajaxDieFilter = static function () use ($dieHandler) {
            return $dieHandler;
        };
        $doingAjaxFilter = static function () use ($doingAjax): bool {
            return $doingAjax;
        };

        add_filter('wp_die_handler', $dieFilter);
        add_filter('wp_die_ajax_handler', $ajaxDieFilter);
        add_filter('wp_doing_ajax', $doingAjaxFilter);

        try {
            $callback();
            $this->fail('Expected wp_die to be called.');
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            remove_filter('wp_die_handler', $dieFilter);
            remove_filter('wp_die_ajax_handler', $ajaxDieFilter);
            remove_filter('wp_doing_ajax', $doingAjaxFilter);
        }

        return $captured;
    }

    private function captureRedirect(callable $callback): string
    {
        $redirectUrl = '';
        $redirectFilter = static function ($location) use (&$redirectUrl) {
            $redirectUrl = (string) $location;
            throw new RuntimeException('redirect_intercepted');
        };
        add_filter('wp_redirect', $redirectFilter, 10, 1);

        try {
            $callback();
            $this->fail('Expected redirect.');
        } catch (RuntimeException $e) {
            $this->assertSame('redirect_intercepted', $e->getMessage());
        } finally {
            remove_filter('wp_redirect', $redirectFilter, 10);
        }

        $this->assertNotSame('', $redirectUrl);
        return $redirectUrl;
    }

    /**
     * @return array<string,string>
     */
    private function parseRedirectQuery(string $url): array
    {
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        $decoded = [];
        parse_str($query, $decoded);
        return array_map('strval', $decoded);
    }
}
