<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class IpaKeyboardAdminAjaxTest extends LL_Tools_TestCase
{
    /** @var array<string,mixed> */
    private $postBackup = [];

    /** @var array<string,mixed> */
    private $requestBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->postBackup = $_POST;
        $this->requestBackup = $_REQUEST;
    }

    protected function tearDown(): void
    {
        $_POST = $this->postBackup;
        $_REQUEST = $this->requestBackup;
        parent::tearDown();
    }

    // WordPress skips status_header() once PHPUnit has printed progress output.
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_search_autosave_updates_both_fields_and_keeps_invalid_recording_validation(): void
    {
        [$wordset_id, $recording_id] = $this->prepare_search_autosave_request();
        $response = $this->runJsonEndpoint('ll_tools_update_ipa_keyboard_recording_handler');
        $this->assertTrue($response['success']);
        $this->assertSame('Edited text', get_post_meta($recording_id, 'recording_text', true));
        $this->assertSame('ʒa', get_post_meta($recording_id, 'recording_ipa', true));
        $this->assertSame('Edited text', $response['data']['recording']['recording_text']);
        $this->assertSame('ʒa', $response['data']['recording']['recording_ipa']);

        $_POST['wordset_id'] = $this->create_wordset('Other autosave wordset');
        $_POST['recording_text'] = 'Wrong wordset';
        $_REQUEST = $_POST;
        $status = 0;
        $response = $this->runJsonEndpoint('ll_tools_update_ipa_keyboard_recording_handler', $status);
        $this->assertFalse($response['success']);
        $this->assertSame(400, $status);
        $this->assertSame('Invalid recording', $response['data']);
        $this->assertSame('Edited text', get_post_meta($recording_id, 'recording_text', true));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_recording_save_endpoints_preserve_busy_write_status(): void
    {
        [$wordset_id, $recording_id] = $this->prepare_search_autosave_request();
        $lease = ll_tools_mutation_job_acquire('recording_metadata', (string) $recording_id);
        $this->assertIsArray($lease);
        try {
            $result = ll_tools_ipa_keyboard_update_recording_fields($recording_id, $wordset_id, ['recording_text' => 'Blocked']);
            $this->assertWPError($result);
            $this->assertSame(429, $result->get_error_data()['status']);
            $_POST['rule_key'] = 'orthography_mismatch';
            $_POST['enabled'] = 1;
            $_REQUEST = $_POST;
            foreach ([
                'll_tools_update_ipa_keyboard_recording_handler',
                'll_tools_update_recording_ipa_handler',
                'll_tools_toggle_ipa_keyboard_validation_exception_handler',
            ] as $handler) {
                $status = 0;
                $response = $this->runJsonEndpoint($handler, $status);
                $this->assertFalse($response['success'], $handler);
                $this->assertSame(429, $status, $handler);
                $this->assertSame($result->get_error_message(), $response['data'], $handler);
            }
        } finally {
            ll_tools_mutation_job_release($lease);
        }
        $this->assertSame('Original text', get_post_meta($recording_id, 'recording_text', true));
        $this->assertSame('ʃa', get_post_meta($recording_id, 'recording_ipa', true));
        $response = $this->runJsonEndpoint('ll_tools_update_ipa_keyboard_recording_handler');
        $this->assertTrue($response['success']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_search_autosave_preserves_storage_failure_status_and_stops_later_fields(): void
    {
        [, $recording_id] = $this->prepare_search_autosave_request();
        $block = static fn($check, $object_id, $key) => (int) $object_id === $recording_id && $key === 'recording_text' ? false : $check;
        add_filter('update_post_metadata', $block, 10, 3);
        $status = 0;
        try {
            $response = $this->runJsonEndpoint('ll_tools_update_ipa_keyboard_recording_handler', $status);
        } finally {
            remove_filter('update_post_metadata', $block, 10);
        }
        $this->assertFalse($response['success']);
        $this->assertSame(503, $status);
        $this->assertSame(ll_tools_recording_write_error($recording_id)->get_error_message(), $response['data']);
        $this->assertSame('Original text', get_post_meta($recording_id, 'recording_text', true));
        $this->assertSame('ʃa', get_post_meta($recording_id, 'recording_ipa', true));
    }

    /** @return array{int,int} */
    private function prepare_search_autosave_request(): array
    {
        wp_set_current_user($this->create_viewer_user());
        $wordset_id = $this->create_wordset('Search Autosave Wordset');
        $word_id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Save fixture']);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
        $recording_id = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word_id]);
        update_post_meta($recording_id, 'recording_text', 'Original text');
        update_post_meta($recording_id, 'recording_ipa', 'ʃa');
        $_POST = [
            'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
            'wordset_id' => $wordset_id,
            'recording_id' => $recording_id,
            'recording_text' => 'Edited text',
            'recording_ipa' => 'ʒa',
        ];
        $_REQUEST = $_POST;
        return [$wordset_id, $recording_id];
    }

    public function test_update_recording_ipa_returns_symbol_diff_and_updated_recording_payload(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('IPA Admin Wordset');
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Ship',
        ]);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'Gem');

        $recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Ship Recording',
        ]);
        wp_set_object_terms($recording_id, ['Isolation'], 'recording_type', false);
        update_post_meta($recording_id, 'audio_file_path', 'wp-content/uploads/test-audio/ship.mp3');
        update_post_meta($recording_id, 'recording_text', 'ship');
        update_post_meta($recording_id, 'recording_translation', 'gem');
        update_post_meta($recording_id, 'recording_ipa', 'ʃʃ');
        ll_tools_ipa_keyboard_mark_recording_needs_auto_review($recording_id);

        wp_set_current_user($user_id);
        $_POST = [
            'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
            'wordset_id' => $wordset_id,
            'recording_id' => $recording_id,
            'recording_ipa' => 'ʒ',
        ];
        $_REQUEST = $_POST;

        $response = $this->runJsonEndpoint(static function (): void {
            ll_tools_update_recording_ipa_handler();
        });

        $this->assertTrue((bool) ($response['success'] ?? false));
        $this->assertSame('ʒ', (string) get_post_meta($recording_id, 'recording_ipa', true));

        $data = (array) ($response['data'] ?? []);
        $this->assertSame($recording_id, (int) ($data['recording_id'] ?? 0));
        $this->assertSame('ʒ', (string) ($data['recording_ipa'] ?? ''));
        $this->assertSame([], array_values((array) ($data['keyboard_symbols'] ?? [])));
        $this->assertSame(['ʃ'], array_values((array) ($data['previous_symbols'] ?? [])));
        $this->assertSame(['ʒ'], array_values((array) ($data['symbols'] ?? [])));
        $this->assertSame(2, (int) (($data['previous_symbol_counts']['ʃ'] ?? 0)));
        $this->assertSame(1, (int) (($data['symbol_counts']['ʒ'] ?? 0)));
        $this->assertTrue((bool) ($data['letter_map_refresh_required'] ?? false));
        $this->assertArrayNotHasKey('letter_map', $data);

        $recording = (array) ($data['recording'] ?? []);
        $this->assertSame($recording_id, (int) ($recording['recording_id'] ?? 0));
        $this->assertSame($word_id, (int) ($recording['word_id'] ?? 0));
        $this->assertSame('Ship', (string) ($recording['word_text'] ?? ''));
        $this->assertSame('Gem', (string) ($recording['word_translation'] ?? ''));
        $this->assertSame('Isolation', (string) ($recording['recording_type'] ?? ''));
        $this->assertSame('isolation', (string) ($recording['recording_type_slug'] ?? ''));
        $this->assertSame('isolation', (string) ($recording['recording_icon_type'] ?? ''));
        $this->assertSame('ship', (string) ($recording['recording_text'] ?? ''));
        $this->assertSame('gem', (string) ($recording['recording_translation'] ?? ''));
        $this->assertSame('ʒ', (string) ($recording['recording_ipa'] ?? ''));
        $this->assertTrue((bool) ($recording['needs_review'] ?? false));
        $this->assertTrue((bool) (($recording['review_fields'] ?? [])['recording_ipa'] ?? false));
        $this->assertSame(site_url('wp-content/uploads/test-audio/ship.mp3'), (string) ($recording['audio_url'] ?? ''));
        $this->assertSame('Play Isolation recording', (string) ($recording['audio_label'] ?? ''));
        $this->assertNotSame('', (string) ($recording['word_edit_link'] ?? ''));
        $this->assertTrue(ll_tools_ipa_keyboard_recording_needs_auto_review($recording_id));

        $this->assertSame([], ll_tools_word_grid_get_wordset_ipa_special_chars($wordset_id));

        $_POST = [
            'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
            'wordset_id' => $wordset_id,
        ];
        $_REQUEST = $_POST;

        $letterMapResponse = $this->runJsonEndpoint(static function (): void {
            ll_tools_get_ipa_keyboard_letter_map_handler();
        });

        $this->assertTrue((bool) ($letterMapResponse['success'] ?? false));
        $this->assertIsArray($letterMapResponse['data']['letter_map'] ?? null);
    }

    public function test_lesson_url_lookup_is_bounded_to_requested_categories(): void
    {
        $wordset_id = $this->create_wordset('Bounded IPA Lesson Lookup');
        $requested_category_ids = [];
        $lesson_urls = [];

        foreach (range(1, 3) as $index) {
            $category = wp_insert_term('IPA Lesson Category ' . $index . ' ' . wp_generate_password(5, false), 'word-category');
            $this->assertFalse(is_wp_error($category));
            $category_id = (int) $category['term_id'];
            $requested_category_ids[] = $category_id;

            $lesson_id = self::factory()->post->create([
                'post_type' => 'll_vocab_lesson',
                'post_status' => 'publish',
                'post_title' => 'IPA Lookup Lesson ' . $index,
            ]);
            update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
            update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);
            $lesson_urls[$category_id] = (string) get_permalink($lesson_id);
        }

        $limit = static function (): int {
            return 2;
        };
        add_filter('ll_tools_ipa_keyboard_lesson_url_lookup_limit', $limit);
        try {
            $map = ll_tools_ipa_keyboard_get_wordset_lesson_url_map($wordset_id, $requested_category_ids);
        } finally {
            remove_filter('ll_tools_ipa_keyboard_lesson_url_lookup_limit', $limit);
        }

        $this->assertCount(2, $map);
        $this->assertSame($lesson_urls[$requested_category_ids[0]], (string) ($map[$requested_category_ids[0]] ?? ''));
        $this->assertSame($lesson_urls[$requested_category_ids[1]], (string) ($map[$requested_category_ids[1]] ?? ''));
        $this->assertArrayNotHasKey($requested_category_ids[2], $map);
    }

    public function test_search_recordings_handler_returns_paginated_review_results(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('Search Pagination Wordset');
        update_term_meta($wordset_id, 'll_wordset_ipa_special_chars', ['ɬ']);

        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo'] as $title) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => $title,
            ]);
            wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);

            $recording_id = self::factory()->post->create([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $word_id,
                'post_title' => $title . ' Recording',
            ]);
            update_post_meta($recording_id, 'recording_text', strtolower($title));
            update_post_meta($recording_id, 'recording_ipa', 'a');
            ll_tools_ipa_keyboard_mark_recording_needs_auto_review($recording_id);
        }

        $pageSizeFilter = static function (): int {
            return 2;
        };
        $wordAudioQueryCount = 0;
        $wordAudioQueryCounter = static function (WP_Query $query) use (&$wordAudioQueryCount): void {
            if ($query->get('post_type') === 'word_audio' && $query->get('fields') === 'ids') {
                $wordAudioQueryCount++;
            }
        };
        add_filter('ll_tools_ipa_keyboard_search_results_per_page', $pageSizeFilter);
        add_action('pre_get_posts', $wordAudioQueryCounter);

        try {
            wp_set_current_user($user_id);
            $_POST = [
                'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
                'wordset_id' => $wordset_id,
                'review_only' => 1,
                'search_page' => 2,
            ];
            $_REQUEST = $_POST;

            $response = $this->runJsonEndpoint(static function (): void {
                ll_tools_search_ipa_keyboard_recordings_handler();
            });

            $this->assertTrue((bool) ($response['success'] ?? false));
            $this->assertLessThanOrEqual(3, $wordAudioQueryCount);
            $data = (array) ($response['data'] ?? []);
            $this->assertSame(5, (int) ($data['total_matches'] ?? 0));
            $this->assertSame(2, (int) ($data['shown_count'] ?? 0));
            $this->assertSame(2, (int) ($data['current_page'] ?? 0));
            $this->assertSame(3, (int) ($data['total_pages'] ?? 0));
            $this->assertSame(2, (int) ($data['per_page'] ?? 0));
            $this->assertSame(3, (int) ($data['page_start'] ?? 0));
            $this->assertSame(4, (int) ($data['page_end'] ?? 0));
            $this->assertTrue((bool) ($data['has_more'] ?? false));
            $this->assertSame(['ɬ'], array_values((array) (($data['transcription'] ?? [])['keyboard_symbols'] ?? [])));

            $results = array_values((array) ($data['results'] ?? []));
            $this->assertCount(2, $results);
            $this->assertSame('Charlie', (string) ($results[0]['word_text'] ?? ''));
            $this->assertSame('Delta', (string) ($results[1]['word_text'] ?? ''));

            $wordAudioQueryCount = 0;
            $_POST['search_page'] = 1;
            $_POST['per_page'] = 3;
            $_REQUEST = $_POST;

            $customPageSizeResponse = $this->runJsonEndpoint(static function (): void {
                ll_tools_search_ipa_keyboard_recordings_handler();
            });

            $this->assertTrue((bool) ($customPageSizeResponse['success'] ?? false));
            $this->assertLessThanOrEqual(3, $wordAudioQueryCount);
            $customPageSizeData = (array) ($customPageSizeResponse['data'] ?? []);
            $this->assertSame(5, (int) ($customPageSizeData['total_matches'] ?? 0));
            $this->assertSame(3, (int) ($customPageSizeData['shown_count'] ?? 0));
            $this->assertSame(1, (int) ($customPageSizeData['current_page'] ?? 0));
            $this->assertSame(2, (int) ($customPageSizeData['total_pages'] ?? 0));
            $this->assertSame(3, (int) ($customPageSizeData['per_page'] ?? 0));
            $this->assertSame(1, (int) ($customPageSizeData['page_start'] ?? 0));
            $this->assertSame(3, (int) ($customPageSizeData['page_end'] ?? 0));
            $this->assertTrue((bool) ($customPageSizeData['has_more'] ?? false));

            $customPageSizeResults = array_values((array) ($customPageSizeData['results'] ?? []));
            $this->assertCount(3, $customPageSizeResults);
            $this->assertSame('Alpha', (string) ($customPageSizeResults[0]['word_text'] ?? ''));
            $this->assertSame('Bravo', (string) ($customPageSizeResults[1]['word_text'] ?? ''));
            $this->assertSame('Charlie', (string) ($customPageSizeResults[2]['word_text'] ?? ''));

            $wordAudioQueryCount = 0;
            unset($_POST['per_page']);
            $_POST['search_page'] = 99;
            $_REQUEST = $_POST;

            $lastPageResponse = $this->runJsonEndpoint(static function (): void {
                ll_tools_search_ipa_keyboard_recordings_handler();
            });

            $this->assertTrue((bool) ($lastPageResponse['success'] ?? false));
            $this->assertLessThanOrEqual(3, $wordAudioQueryCount);
            $lastPageData = (array) ($lastPageResponse['data'] ?? []);
            $this->assertSame(3, (int) ($lastPageData['current_page'] ?? 0));
            $this->assertSame(5, (int) ($lastPageData['page_start'] ?? 0));
            $this->assertSame(5, (int) ($lastPageData['page_end'] ?? 0));
            $this->assertSame(1, (int) ($lastPageData['shown_count'] ?? 0));
            $this->assertFalse((bool) ($lastPageData['has_more'] ?? true));

            $lastPageResults = array_values((array) ($lastPageData['results'] ?? []));
            $this->assertCount(1, $lastPageResults);
            $this->assertSame('Echo', (string) ($lastPageResults[0]['word_text'] ?? ''));
        } finally {
            remove_filter('ll_tools_ipa_keyboard_search_results_per_page', $pageSizeFilter);
            remove_action('pre_get_posts', $wordAudioQueryCounter);
        }
    }

    public function test_search_query_scans_one_bounded_candidate_page_per_request(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('Bounded Search Wordset');
        foreach (range(1, 7) as $index) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => sprintf('Search %02d', $index),
            ]);
            wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
            $recording_id = self::factory()->post->create([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $word_id,
                'post_title' => sprintf('Recording %02d', $index),
            ]);
            update_post_meta($recording_id, 'recording_text', 'needle');
            update_post_meta($recording_id, 'recording_ipa', 'n');
        }

        $unbounded_recording_queries = [];
        $query_guard = static function (WP_Query $query) use (&$unbounded_recording_queries): void {
            if ($query->get('post_type') === 'word_audio'
                && $query->get('fields') === 'ids'
                && (int) $query->get('posts_per_page') === -1) {
                $unbounded_recording_queries[] = [
                    'post_parent' => $query->get('post_parent'),
                    'post_parent__in' => $query->get('post_parent__in'),
                    'meta_key' => $query->get('meta_key'),
                    'meta_query' => $query->get('meta_query'),
                ];
            }
        };
        add_action('pre_get_posts', $query_guard);

        try {
            wp_set_current_user($user_id);
            $_POST = [
                'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
                'wordset_id' => $wordset_id,
                'query' => 'needle',
                'search_page' => 1,
                'per_page' => 3,
            ];
            $_REQUEST = $_POST;

            $first_response = $this->runJsonEndpoint(static function (): void {
                ll_tools_search_ipa_keyboard_recordings_handler();
            });
            $first_data = (array) ($first_response['data'] ?? []);
            $this->assertTrue((bool) ($first_response['success'] ?? false));
            $this->assertTrue((bool) ($first_data['scan_batched'] ?? false));
            $this->assertFalse((bool) ($first_data['total_exact'] ?? true));
            $this->assertTrue((bool) ($first_data['has_more'] ?? false));
            $this->assertSame(3, (int) ($first_data['candidate_count'] ?? 0));
            $this->assertCount(3, (array) ($first_data['results'] ?? []));

            $_POST['search_page'] = 3;
            $_REQUEST = $_POST;
            $last_response = $this->runJsonEndpoint(static function (): void {
                ll_tools_search_ipa_keyboard_recordings_handler();
            });
            $last_data = (array) ($last_response['data'] ?? []);
            $this->assertTrue((bool) ($last_response['success'] ?? false));
            $this->assertTrue((bool) ($last_data['total_exact'] ?? false));
            $this->assertFalse((bool) ($last_data['has_more'] ?? true));
            $this->assertSame(1, (int) ($last_data['candidate_count'] ?? 0));
            $this->assertCount(1, (array) ($last_data['results'] ?? []));
            $this->assertSame([], $unbounded_recording_queries);
        } finally {
            remove_action('pre_get_posts', $query_guard);
        }
    }

    public function test_search_query_rejects_unsafe_regex_and_overlong_input(): void
    {
        $this->assertInstanceOf(
            WP_Error::class,
            ll_tools_ipa_keyboard_validate_search_query(str_repeat('x', ll_tools_ipa_keyboard_get_search_query_max_length() + 1))
        );
        $this->assertInstanceOf(WP_Error::class, ll_tools_ipa_keyboard_validate_search_query('rx:(?R)'));
        $this->assertInstanceOf(WP_Error::class, ll_tools_ipa_keyboard_validate_search_query('rx:/(invalid/'));

        $pattern = ll_tools_ipa_keyboard_validate_search_query('rx:^safe+$');
        $this->assertIsString($pattern);
        $this->assertStringContainsString('(*LIMIT_MATCH=50000)', $pattern);
        $this->assertStringContainsString('(*LIMIT_DEPTH=250)', $pattern);
        $this->assertTrue(ll_tools_ipa_keyboard_text_matches_pattern('safe', 'rx:^safe+$'));
    }

    public function test_get_recordings_handler_returns_only_requested_wordset_rows(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('Row Sync Wordset');
        $other_wordset_id = $this->create_wordset('Other Row Sync Wordset');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Gamma',
        ]);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'Third');
        ll_tools_set_internal_review_note($word_id, 'Check the word-level note from the transcription queue.');

        $recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Gamma Recording',
        ]);
        update_post_meta($recording_id, 'recording_text', 'gamma');
        update_post_meta($recording_id, 'recording_ipa', 'ga');

        $other_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Outside',
        ]);
        wp_set_object_terms($other_word_id, [$other_wordset_id], 'wordset', false);
        $other_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $other_word_id,
            'post_title' => 'Outside Recording',
        ]);

        wp_set_current_user($user_id);
        $_POST = [
            'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
            'wordset_id' => $wordset_id,
            'recording_ids' => [$recording_id, $other_recording_id, 99999999, $recording_id],
        ];
        $_REQUEST = $_POST;

        $response = $this->runJsonEndpoint(static function (): void {
            ll_tools_get_ipa_keyboard_recordings_handler();
        });

        $this->assertTrue((bool) ($response['success'] ?? false), wp_json_encode($response));
        $data = (array) ($response['data'] ?? []);
        $recordings = array_values((array) ($data['recordings'] ?? []));
        $this->assertCount(1, $recordings);
        $this->assertSame($recording_id, (int) ($recordings[0]['recording_id'] ?? 0));
        $this->assertSame($word_id, (int) ($recordings[0]['word_id'] ?? 0));
        $this->assertSame('Gamma', (string) ($recordings[0]['word_text'] ?? ''));
        $this->assertSame('Third', (string) ($recordings[0]['word_translation'] ?? ''));
        $this->assertSame('Check the word-level note from the transcription queue.', (string) ($recordings[0]['internal_review_note'] ?? ''));
        $this->assertTrue((bool) ($recordings[0]['can_manage_internal_review_note'] ?? false));
        $this->assertSame('gamma', (string) ($recordings[0]['recording_text'] ?? ''));

        $missing = array_values(array_map('intval', (array) ($data['missing_recording_ids'] ?? [])));
        $this->assertContains($other_recording_id, $missing);
        $this->assertContains(99999999, $missing);
    }

    public function test_review_toggles_use_bounded_keyboard_inventory_for_both_fields(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('Bounded review flags');
        $fixture = $this->create_aggregate_fixture($wordset_id);
        $recording_id = $fixture['review_recording_id'];
        wp_set_current_user($user_id);

        ll_tools_ipa_keyboard_start_aggregate_rebuild($wordset_id);
        $job = ll_tools_ipa_keyboard_process_aggregate_rebuild($wordset_id);
        $this->assertSame('complete', $job['state']);
        $unbounded = [];
        $guard = static function (WP_Query $query) use (&$unbounded): void {
            if ((int) $query->get('posts_per_page') === -1
                && array_intersect(['words', 'word_audio'], (array) $query->get('post_type'))) {
                $unbounded[] = $query->get('post_type');
            }
        };
        add_action('pre_get_posts', $guard);
        try {
            foreach (['recording_ipa', 'recording_text'] as $field) {
                foreach ($field === 'recording_ipa' ? [0, 1] : [1, 0] as $needs_review) {
                    $_POST = [
                        'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
                        'wordset_id' => $wordset_id,
                        'recording_id' => $recording_id,
                        'review_field' => $field,
                        'needs_review' => $needs_review,
                    ];
                    $_REQUEST = $_POST;
                    $response = $this->runJsonEndpoint(static function (): void {
                        ll_tools_set_ipa_keyboard_transcription_review_state_handler();
                    });
                    $this->assertTrue($response['success'], wp_json_encode($response));
                    $data = $response['data'];
                    $this->assertSame((bool) $needs_review, $data['recording']['review_fields'][$field]);
                    $this->assertSame('ipa', $data['transcription']['mode']);
                    // Four more reviewed recordings share this symbol.
                    $this->assertContains("\u{026C}", $data['transcription']['keyboard_symbols']);
                    if ($field === 'recording_ipa') {
                        // Review changes queue a bounded snapshot rebuild for this wordset.
                        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$wordset_id]));
                        ll_tools_ipa_inventory_run($wordset_id);
                        $summary = ll_tools_ipa_inventory_symbol_summary($wordset_id);
                        $this->assertSame(5 - $needs_review, $summary['recording_counts']["\u{026C}"]);
                    }
                }
            }
        } finally {
            remove_action('pre_get_posts', $guard);
        }
        $this->assertSame([], $unbounded);
    }

    public function test_set_review_state_handler_can_mark_and_clear_recording_review(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('Review Toggle Wordset');
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Later',
        ]);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);

        $recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Later Recording',
        ]);
        update_post_meta($recording_id, 'recording_text', 'later');
        update_post_meta($recording_id, 'recording_ipa', 'la');

        wp_set_current_user($user_id);
        $_POST = [
            'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
            'wordset_id' => $wordset_id,
            'recording_id' => $recording_id,
            'review_field' => 'recording_text',
            'review_note' => 'Unsure whether this is a short or long vowel.',
            'needs_review' => 1,
        ];
        $_REQUEST = $_POST;

        $markResponse = $this->runJsonEndpoint(static function (): void {
            ll_tools_set_ipa_keyboard_transcription_review_state_handler();
        });

        $this->assertTrue((bool) ($markResponse['success'] ?? false));
        $this->assertTrue(ll_tools_ipa_keyboard_recording_needs_auto_review($recording_id));
        $this->assertTrue(ll_tools_ipa_keyboard_recording_field_needs_review($recording_id, 'recording_text'));
        $this->assertSame('Unsure whether this is a short or long vowel.', ll_tools_ipa_keyboard_get_recording_review_note($recording_id));
        $markedRecording = (array) (($markResponse['data'] ?? [])['recording'] ?? []);
        $this->assertTrue((bool) ($markedRecording['needs_review'] ?? false));
        $this->assertTrue((bool) (($markedRecording['review_fields'] ?? [])['recording_text'] ?? false));
        $this->assertSame('Unsure whether this is a short or long vowel.', (string) ($markedRecording['review_note'] ?? ''));

        $_POST['needs_review'] = 0;
        $_POST['review_note'] = '';
        $_REQUEST = $_POST;

        $clearResponse = $this->runJsonEndpoint(static function (): void {
            ll_tools_set_ipa_keyboard_transcription_review_state_handler();
        });

        $this->assertTrue((bool) ($clearResponse['success'] ?? false));
        $this->assertFalse(ll_tools_ipa_keyboard_recording_needs_auto_review($recording_id));
        $this->assertSame('', ll_tools_ipa_keyboard_get_recording_review_note($recording_id));
        $clearedRecording = (array) (($clearResponse['data'] ?? [])['recording'] ?? []);
        $this->assertFalse((bool) ($clearedRecording['needs_review'] ?? true));
    }

    public function test_validation_flags_bad_dental_marks_and_unapproved_symbols(): void
    {
        $wordset_id = $this->create_wordset('IPA Validation Wordset');
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Invalid IPA',
        ]);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);

        $recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Invalid IPA Recording',
        ]);
        update_post_meta($recording_id, 'recording_ipa', 'q̪ʰ aġʒɨz');

        $validation = ll_tools_ipa_keyboard_validate_recording_for_wordset($recording_id, $wordset_id);
        $codes = array_map(static function (array $issue): string {
            return (string) ($issue['code'] ?? '');
        }, (array) ($validation['active'] ?? []));

        $this->assertContains('dental_diacritic_context', $codes);
        $this->assertContains('unapproved_ipa_symbol', $codes);
    }

    public function test_flag_illegal_symbol_adds_validation_issue_and_removes_keyboard_symbol(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('Illegal IPA Symbol Wordset');
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Illegal IPA',
        ]);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);

        $recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Illegal IPA Recording',
        ]);
        update_post_meta($recording_id, 'recording_ipa', 'ʃa');

        $this->assertNotWPError(ll_tools_ipa_inventory_step($wordset_id));
        $this->assertContains('ʃ', ll_tools_ipa_keyboard_get_keyboard_symbols($wordset_id, 'ipa'));

        wp_set_current_user($user_id);
        $_POST = [
            'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
            'wordset_id' => $wordset_id,
            'symbol' => 'ʃ',
        ];
        $_REQUEST = $_POST;

        $response = $this->runJsonEndpoint(static function (): void {
            ll_tools_flag_ipa_keyboard_illegal_symbol_handler();
        });

        $this->assertTrue((bool) ($response['success'] ?? false));
        $data = (array) ($response['data'] ?? []);
        $this->assertContains('ʃ', (array) ($data['illegal_symbols'] ?? []));
        $this->assertNotContains('ʃ', (array) (($data['transcription'] ?? [])['keyboard_symbols'] ?? []));

        $state = ll_tools_ipa_keyboard_get_recording_wordset_validation_result($recording_id, $wordset_id);
        $codes = array_map(static function (array $issue): string {
            return (string) ($issue['code'] ?? '');
        }, (array) ($state['active'] ?? []));

        $this->assertContains('illegal_ipa_symbol', $codes);
    }

    public function test_approve_symbol_mapping_adds_wordset_approval_and_orthography_rule(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('IPA Symbol Approval Wordset');

        $first_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Blind',
        ]);
        wp_set_object_terms($first_word_id, [$wordset_id], 'wordset', false);
        $first_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $first_word_id,
            'post_title' => 'Blind Recording',
        ]);
        update_post_meta($first_recording_id, 'recording_text', 'kör');
        update_post_meta($first_recording_id, 'recording_ipa', 'kør');

        $second_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Word',
        ]);
        wp_set_object_terms($second_word_id, [$wordset_id], 'wordset', false);
        $second_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $second_word_id,
            'post_title' => 'Word Recording',
        ]);
        update_post_meta($second_recording_id, 'recording_text', 'söz');
        update_post_meta($second_recording_id, 'recording_ipa', 'søz');

        $before = ll_tools_ipa_keyboard_validate_recording_for_wordset($first_recording_id, $wordset_id);
        $beforeCodes = array_map(static function (array $issue): string {
            return (string) ($issue['code'] ?? '');
        }, (array) ($before['active'] ?? []));
        $this->assertContains('unapproved_ipa_symbol', $beforeCodes);
        $approvalOptions = (array) (((array) ($before['active'][0] ?? []))['approval_options'] ?? []);
        $this->assertSame('ø', (string) (($approvalOptions[0] ?? [])['symbol'] ?? ''));
        $this->assertSame('ö', (string) (($approvalOptions[0] ?? [])['output'] ?? ''));

        wp_set_current_user($user_id);
        $_POST = [
            'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
            'wordset_id' => $wordset_id,
            'recording_id' => $first_recording_id,
            'symbol' => 'ø',
        ];
        $_REQUEST = $_POST;

        $response = $this->runJsonEndpoint(static function (): void {
            ll_tools_approve_ipa_keyboard_symbol_mapping_handler();
        });

        $this->assertTrue((bool) ($response['success'] ?? false));
        $data = (array) ($response['data'] ?? []);
        $this->assertSame('ø', (string) ($data['approved_symbol'] ?? ''));
        $this->assertSame('ö', (string) ($data['orthography_output'] ?? ''));
        $this->assertContains('ø', (array) ($data['approved_ipa_symbols'] ?? []));
        $this->assertContains('ø', ll_tools_ipa_keyboard_get_wordset_approved_ipa_symbols($wordset_id));

        $manualRules = ll_tools_ipa_orthography_get_manual_rules($wordset_id);
        $this->assertSame('ö', (string) (($manualRules['ø'] ?? [])['any'] ?? ''));

        $firstAfter = ll_tools_ipa_keyboard_get_recording_wordset_validation_result($first_recording_id, $wordset_id);
        $secondAfter = ll_tools_ipa_keyboard_get_recording_wordset_validation_result($second_recording_id, $wordset_id);
        $this->assertSame([], (array) ($firstAfter['active'] ?? []));
        $this->assertSame([], (array) ($secondAfter['active'] ?? []));

        $recording = (array) ($data['recording'] ?? []);
        $this->assertSame($first_recording_id, (int) ($recording['recording_id'] ?? 0));
        $this->assertSame(0, (int) ($recording['issue_count'] ?? -1));
    }

    public function test_search_row_payload_uses_cached_validation_unless_refresh_requested(): void
    {
        $wordset_id = $this->create_wordset('Stale Validation Search Wordset');
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Fresh IPA',
        ]);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);

        $recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Fresh IPA Recording',
        ]);
        update_post_meta($recording_id, 'recording_text', 'Biregê ispanax');
        update_post_meta($recording_id, 'recording_ipa', 'biʁege ispʰanaχ');
        update_post_meta($recording_id, ll_tools_ipa_keyboard_validation_state_meta_key(), [
            $wordset_id => [
                'active' => [
                    [
                        'rule_key' => 'builtin:unapproved_ipa_symbol',
                        'code' => 'unapproved_ipa_symbol',
                        'type' => 'builtin',
                        'label' => 'Unapproved IPA symbol',
                        'message' => 'This IPA token contains a symbol outside the approved inventory.',
                        'count' => 1,
                        'samples' => ['ø'],
                    ],
                ],
                'ignored' => [],
            ],
        ]);
        update_post_meta($recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), 1);

        $payload = ll_tools_ipa_keyboard_build_search_row_payload($recording_id, $wordset_id, [
            'word_text' => 'Fresh IPA',
            'translation' => '',
        ]);

        $this->assertSame('unapproved_ipa_symbol', (string) (($payload['issues'][0]['code'] ?? '')));
        $this->assertSame(1, (int) ($payload['issue_count'] ?? -1));
        $this->assertSame('1', (string) get_post_meta($recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), true));

        $payload = ll_tools_ipa_keyboard_build_search_row_payload($recording_id, $wordset_id, [
            'word_text' => 'Fresh IPA',
            'translation' => '',
        ], '', true);

        $this->assertSame([], (array) ($payload['issues'] ?? []));
        $this->assertSame(0, (int) ($payload['issue_count'] ?? -1));
        $this->assertSame('', (string) get_post_meta($recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), true));
    }

    public function test_approve_symbol_mapping_clears_stale_unapproved_symbol_warning(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('Stale IPA Symbol Approval Wordset');
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Ispanakli Borek',
        ]);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);

        $recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Ispanakli Borek Recording',
        ]);
        update_post_meta($recording_id, 'recording_text', 'Biregê ispanax');
        update_post_meta($recording_id, 'recording_ipa', 'biʁege ispʰanaχ');
        update_post_meta($recording_id, ll_tools_ipa_keyboard_validation_state_meta_key(), [
            $wordset_id => [
                'active' => [
                    [
                        'rule_key' => 'builtin:unapproved_ipa_symbol',
                        'code' => 'unapproved_ipa_symbol',
                        'type' => 'builtin',
                        'label' => 'Unapproved IPA symbol',
                        'message' => 'This IPA token contains a symbol outside the approved inventory.',
                        'count' => 1,
                        'samples' => ['ø'],
                        'approval_options' => [
                            [
                                'symbol' => 'ø',
                                'output' => 'ö',
                            ],
                        ],
                    ],
                ],
                'ignored' => [],
            ],
        ]);
        update_post_meta($recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), 1);

        wp_set_current_user($user_id);
        $_POST = [
            'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
            'wordset_id' => $wordset_id,
            'recording_id' => $recording_id,
            'symbol' => 'ø',
            'output' => 'ö',
        ];
        $_REQUEST = $_POST;

        $response = $this->runJsonEndpoint(static function (): void {
            ll_tools_approve_ipa_keyboard_symbol_mapping_handler();
        });

        $this->assertTrue((bool) ($response['success'] ?? false));
        $data = (array) ($response['data'] ?? []);
        $this->assertContains('ø', (array) ($data['approved_ipa_symbols'] ?? []));

        $recording = (array) ($data['recording'] ?? []);
        $this->assertSame($recording_id, (int) ($recording['recording_id'] ?? 0));
        $this->assertSame([], (array) ($recording['issues'] ?? []));
        $this->assertSame(0, (int) ($recording['issue_count'] ?? -1));
        $this->assertSame('', (string) get_post_meta($recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), true));

        $state = ll_tools_ipa_keyboard_get_recording_wordset_validation_result($recording_id, $wordset_id);
        $this->assertSame([], (array) ($state['active'] ?? []));
    }

    public function test_flagged_validation_notice_counts_ignore_orphaned_wordset_state(): void
    {
        $user_id = $this->create_viewer_user();
        wp_set_current_user($user_id);

        $stale_wordset_id = $this->create_wordset('Stale Notice Wordset');
        $valid_wordset_id = $this->create_wordset('Valid Notice Wordset');
        $issue = [
            'rule_key' => 'builtin:orthography_mismatch',
            'code' => 'orthography_mismatch',
            'type' => 'builtin',
            'label' => 'Orthography mismatch',
            'message' => 'Saved text does not match the current orthography rules.',
            'count' => 1,
        ];

        $orphaned_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Moved Word',
        ]);
        wp_set_object_terms($orphaned_word_id, [$valid_wordset_id], 'wordset', false);

        $orphaned_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $orphaned_word_id,
            'post_title' => 'Moved Word Recording',
        ]);
        update_post_meta($orphaned_recording_id, ll_tools_ipa_keyboard_validation_state_meta_key(), [
            $stale_wordset_id => [
                'schema_version' => ll_tools_ipa_keyboard_get_validation_schema_version(),
                'active' => [$issue],
                'ignored' => [],
            ],
        ]);
        update_post_meta($orphaned_recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), 1);

        $hidden_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_title' => 'Hidden Word',
        ]);
        wp_set_object_terms($hidden_word_id, [$stale_wordset_id], 'wordset', false);

        $hidden_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $hidden_word_id,
            'post_title' => 'Hidden Word Recording',
        ]);
        update_post_meta($hidden_recording_id, ll_tools_ipa_keyboard_validation_state_meta_key(), [
            $stale_wordset_id => [
                'schema_version' => ll_tools_ipa_keyboard_get_validation_schema_version(),
                'active' => [$issue],
                'ignored' => [],
            ],
        ]);
        update_post_meta($hidden_recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), 1);

        $valid_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Still Flagged',
        ]);
        wp_set_object_terms($valid_word_id, [$valid_wordset_id], 'wordset', false);

        $valid_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $valid_word_id,
            'post_title' => 'Still Flagged Recording',
        ]);
        update_post_meta($valid_recording_id, ll_tools_ipa_keyboard_validation_state_meta_key(), [
            $valid_wordset_id => [
                'schema_version' => ll_tools_ipa_keyboard_get_validation_schema_version(),
                'active' => [$issue],
                'ignored' => [],
            ],
        ]);
        update_post_meta($valid_recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), 1);

        $stale_search = ll_tools_ipa_keyboard_search_recordings($stale_wordset_id, '', 'both', true);
        $this->assertSame(0, (int) ($stale_search['total_matches'] ?? -1));

        $counts_by_wordset = [];
        foreach (ll_tools_ipa_keyboard_get_flagged_validation_recording_counts_by_wordset() as $entry) {
            $counts_by_wordset[(int) ($entry['wordset_id'] ?? 0)] = (int) ($entry['count'] ?? 0);
        }

        $this->assertArrayNotHasKey($stale_wordset_id, $counts_by_wordset);
        $this->assertSame(1, (int) ($counts_by_wordset[$valid_wordset_id] ?? 0));
        $this->assertSame(1, ll_tools_ipa_keyboard_get_flagged_validation_recording_count());
    }

    public function test_admin_notice_counts_use_one_bounded_aggregate_and_keep_wordset_semantics(): void
    {
        $user_id = $this->create_viewer_user();
        wp_set_current_user($user_id);

        $first_wordset_id = $this->create_wordset('Aggregate Notice First');
        $second_wordset_id = $this->create_wordset('Aggregate Notice Second');
        $issue = [
            'rule_key' => 'builtin:test_notice_count',
            'code' => 'test_notice_count',
            'type' => 'builtin',
            'label' => 'Test notice count',
            'message' => 'Test notice count.',
            'count' => 1,
        ];

        $shared_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Shared Notice Word',
        ]);
        wp_set_object_terms($shared_word_id, [$first_wordset_id, $second_wordset_id], 'wordset', false);
        $shared_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $shared_word_id,
            'post_title' => 'Shared Notice Recording',
        ]);
        ll_tools_ipa_keyboard_mark_recording_needs_auto_review($shared_recording_id);
        update_post_meta($shared_recording_id, ll_tools_ipa_keyboard_validation_state_meta_key(), [
            $first_wordset_id => [
                'schema_version' => ll_tools_ipa_keyboard_get_validation_schema_version(),
                'active' => [$issue],
                'ignored' => [],
            ],
            $second_wordset_id => [
                'schema_version' => ll_tools_ipa_keyboard_get_validation_schema_version(),
                'active' => [],
                'ignored' => [$issue],
            ],
        ]);
        update_post_meta($shared_recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), 1);

        $moved_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Moved Notice Word',
        ]);
        wp_set_object_terms($moved_word_id, [$second_wordset_id], 'wordset', false);
        $moved_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $moved_word_id,
            'post_title' => 'Moved Notice Recording',
        ]);
        ll_tools_ipa_keyboard_mark_recording_needs_auto_review($moved_recording_id);
        update_post_meta($moved_recording_id, ll_tools_ipa_keyboard_validation_state_meta_key(), [
            $first_wordset_id => [
                'schema_version' => ll_tools_ipa_keyboard_get_validation_schema_version(),
                'active' => [$issue],
                'ignored' => [],
            ],
        ]);
        update_post_meta($moved_recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), 1);

        $draft_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_title' => 'Draft Notice Word',
        ]);
        wp_set_object_terms($draft_word_id, [$first_wordset_id], 'wordset', false);
        $draft_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $draft_word_id,
            'post_title' => 'Draft Notice Recording',
        ]);
        ll_tools_ipa_keyboard_mark_recording_needs_auto_review($draft_recording_id);
        update_post_meta($draft_recording_id, ll_tools_ipa_keyboard_validation_state_meta_key(), [
            $first_wordset_id => [
                'schema_version' => ll_tools_ipa_keyboard_get_validation_schema_version(),
                'active' => [$issue],
                'ignored' => [],
            ],
        ]);
        update_post_meta($draft_recording_id, ll_tools_ipa_keyboard_validation_issue_count_meta_key(), 1);

        $aggregate_queries = [];
        $unbounded_word_audio_queries = [];
        $query_capture = static function (string $query) use (&$aggregate_queries): string {
            if (strpos($query, 'll_tools_ipa_admin_notice_counts') !== false) {
                $aggregate_queries[] = $query;
            }
            return $query;
        };
        $query_guard = static function (WP_Query $query) use (&$unbounded_word_audio_queries): void {
            $post_types = array_map('strval', (array) $query->get('post_type'));
            if (in_array('word_audio', $post_types, true) && (int) $query->get('posts_per_page') === -1) {
                $unbounded_word_audio_queries[] = $query->query_vars;
            }
        };
        add_filter('query', $query_capture);
        add_action('pre_get_posts', $query_guard);
        try {
            $tasks = ll_tools_get_admin_maintenance_tasks();
        } finally {
            remove_filter('query', $query_capture);
            remove_action('pre_get_posts', $query_guard);
        }

        $tasks_by_key = [];
        foreach ($tasks as $task) {
            $tasks_by_key[(string) ($task['key'] ?? '')] = $task;
        }

        $this->assertCount(1, $aggregate_queries, 'The global notice should compute both IPA task types with one aggregate query.');
        $this->assertSame([], $unbounded_word_audio_queries, 'The global notice must not request every matching audio post.');
        $this->assertArrayHasKey('transcription_validation_' . $first_wordset_id, $tasks_by_key);
        $this->assertArrayNotHasKey('transcription_validation_' . $second_wordset_id, $tasks_by_key);
        $this->assertArrayHasKey('transcription_review_' . $first_wordset_id, $tasks_by_key);
        $this->assertArrayHasKey('transcription_review_' . $second_wordset_id, $tasks_by_key);
        $this->assertStringContainsString('1 recording in Aggregate Notice First has auto-generated transcription data that needs review', (string) $tasks_by_key['transcription_review_' . $first_wordset_id]['message']);
        $this->assertStringContainsString('2 recordings in Aggregate Notice Second have auto-generated transcription data that needs review', (string) $tasks_by_key['transcription_review_' . $second_wordset_id]['message']);
    }

    public function test_notice_counts_preserve_duplicate_flag_and_validation_rows_with_viewer_privacy(): void
    {
        wp_set_current_user($this->create_viewer_user());
        $beta = $this->create_wordset('Beta Notice');
        $alpha = $this->create_wordset('Alpha Notice');
        $private = $this->create_wordset('Private Notice');
        update_term_meta($private, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        wp_set_object_terms($word, [$beta, $alpha, $private], 'wordset');
        $recording = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
        $review_key = ll_tools_ipa_keyboard_auto_review_meta_key();
        $issue_key = ll_tools_ipa_keyboard_validation_issue_count_meta_key();
        $state_key = ll_tools_ipa_keyboard_validation_state_meta_key();
        foreach (['1', '1', '0'] as $flag) { add_post_meta($recording, $review_key, $flag); }
        foreach ([1, 2, 0] as $count) { add_post_meta($recording, $issue_key, $count); }
        $active = ['schema_version' => ll_tools_ipa_keyboard_get_validation_schema_version(), 'active' => [['code' => 'test']], 'ignored' => []];
        $ignored = ['schema_version' => ll_tools_ipa_keyboard_get_validation_schema_version(), 'active' => [], 'ignored' => [['code' => 'test']]];
        // The first state is ignored, but any later matching state still counts.
        add_post_meta($recording, $state_key, [$alpha => $ignored, $beta => $ignored, $private => $ignored]);
        add_post_meta($recording, $state_key, [$alpha => $active, $beta => $active, $private => $active]);
        add_post_meta($recording, $state_key, [$alpha => $active, $beta => $active, $private => $active]);

        $review_only = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
        add_post_meta($review_only, $review_key, '1');
        add_post_meta($review_only, $issue_key, 0);
        add_post_meta($review_only, $state_key, [$alpha => $active, $beta => $active, $private => $active]);
        $unflagged = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
        add_post_meta($unflagged, $review_key, '01');
        add_post_meta($unflagged, $issue_key, 0);
        add_post_meta($unflagged, $state_key, [$alpha => $active, $beta => $active, $private => $active]);

        $counts = ll_tools_ipa_keyboard_get_admin_notice_recording_counts_by_wordset();
        foreach (['auto_review' => 2, 'validation' => 1] as $kind => $expected) {
            $this->assertSame([$alpha, $beta, $private], array_column($counts[$kind], 'wordset_id'));
            $this->assertSame([$expected, $expected, $expected], array_column($counts[$kind], 'count'));
        }
        $viewer = self::factory()->user->create_and_get(['role' => 'subscriber']);
        $viewer->add_cap('view_ll_tools');
        wp_set_current_user($viewer->ID);
        $this->assertFalse(ll_tools_ipa_keyboard_current_user_can_view_wordset($private));
        $counts = ll_tools_ipa_keyboard_get_admin_notice_recording_counts_by_wordset();
        foreach (['auto_review' => 2, 'validation' => 1] as $kind => $expected) {
            $this->assertSame([$alpha, $beta], array_column($counts[$kind], 'wordset_id'));
            $this->assertSame([$expected, $expected], array_column($counts[$kind], 'count'));
        }
        wp_set_current_user(0);
        $this->assertSame(['auto_review' => [], 'validation' => []], ll_tools_ipa_keyboard_get_admin_notice_recording_counts_by_wordset());
    }

    public function test_symbol_and_letter_summaries_use_a_bounded_resumable_aggregate(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('Bounded IPA Aggregate Wordset');
        $fixture = $this->create_aggregate_fixture($wordset_id);
        wp_set_current_user($user_id);

        $batch_filter = static function (): int {
            return 3;
        };
        add_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $batch_filter);
        try {
            $progress = [];
            $operation = 'start';
            do {
                $_POST = [
                    'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
                    'wordset_id' => $wordset_id,
                    'operation' => $operation,
                ];
                $_REQUEST = $_POST;
                $response = $this->runJsonEndpoint(static function (): void {
                    ll_tools_rebuild_ipa_keyboard_aggregates_handler();
                });
                $this->assertTrue((bool) ($response['success'] ?? false), wp_json_encode($response));
                $status = (array) (($response['data'] ?? [])['aggregate_status'] ?? []);
                $progress[] = (int) (($status['rebuild'] ?? [])['processed'] ?? 0);
                $operation = 'step';
            } while (($status['state'] ?? '') === 'rebuilding' && count($progress) < 10);

            $this->assertSame([3, 6, 8], $progress);
            $this->assertSame('fresh', (string) ($status['state'] ?? ''));
            $this->assertSame(8, (int) (($status['rebuild'] ?? [])['total'] ?? 0));
        } finally {
            remove_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $batch_filter);
        }

        $summary = ll_tools_ipa_inventory_symbol_summary($wordset_id);
        $this->assertIsArray($summary);
        $this->assertSame(4, (int) (($summary['recording_counts']["\u{026C}"] ?? 0)));
        $this->assertLessThanOrEqual(3, count((array) ($summary['sample_recording_ids']["\u{026C}"] ?? [])));
        $this->assertNotContains($fixture['review_recording_id'], (array) ($summary['sample_recording_ids']["\u{026C}"] ?? []));

        $unbounded_queries = [];
        $query_guard = static function (WP_Query $query) use (&$unbounded_queries): void {
            if (in_array($query->get('post_type'), ['words', 'word_audio'], true)
                && (int) $query->get('posts_per_page') === -1) {
                $unbounded_queries[] = (array) $query->query_vars;
            }
        };
        add_action('pre_get_posts', $query_guard);
        try {
            $_POST = [
                'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
                'wordset_id' => $wordset_id,
            ];
            $_REQUEST = $_POST;
            $symbols_response = $this->runJsonEndpoint(static function (): void {
                ll_tools_get_ipa_keyboard_symbols_handler();
            });
            $letter_response = $this->runJsonEndpoint(static function (): void {
                ll_tools_get_ipa_keyboard_letter_map_handler();
            });
        } finally {
            remove_action('pre_get_posts', $query_guard);
        }

        $this->assertTrue((bool) ($symbols_response['success'] ?? false), wp_json_encode($symbols_response));
        $this->assertTrue((bool) ($letter_response['success'] ?? false), wp_json_encode($letter_response));
        $this->assertSame([], $unbounded_queries);
        $symbol_entries = array_values((array) (($symbols_response['data'] ?? [])['symbols'] ?? []));
        $special_entry = current(array_filter($symbol_entries, static function (array $entry): bool {
            return (string) ($entry['symbol'] ?? '') === "\u{026C}";
        }));
        $this->assertIsArray($special_entry);
        $this->assertArrayNotHasKey('recordings', $special_entry);
        $this->assertLessThanOrEqual(2, count((array) ($special_entry['samples'] ?? [])));
        $this->assertSame('fresh', (string) (($symbols_response['data']['aggregate_status']['state'] ?? '')));
        $this->assertNotEmpty((array) (($letter_response['data'] ?? [])['letter_map'] ?? []));
    }

    public function test_expanded_symbol_rows_are_paged_and_keep_reviewed_only_semantics(): void
    {
        $user_id = $this->create_viewer_user();
        $wordset_id = $this->create_wordset('Paged IPA Symbol Rows Wordset');
        $fixture = $this->create_aggregate_fixture($wordset_id);
        wp_set_current_user($user_id);

        ll_tools_ipa_keyboard_start_aggregate_rebuild($wordset_id);
        while ((ll_tools_ipa_keyboard_get_aggregate_status_payload($wordset_id)['state'] ?? '') === 'rebuilding') {
            ll_tools_ipa_keyboard_process_aggregate_rebuild($wordset_id);
        }

        $page_filter = static function (): int {
            return 2;
        };
        $scan_filter = static function (): int {
            return 8;
        };
        $unbounded_queries = [];
        $query_guard = static function (WP_Query $query) use (&$unbounded_queries): void {
            if (in_array($query->get('post_type'), ['words', 'word_audio'], true)
                && (int) $query->get('posts_per_page') === -1) {
                $unbounded_queries[] = (array) $query->query_vars;
            }
        };
        add_filter('ll_tools_ipa_keyboard_recording_rows_per_page', $page_filter);
        add_filter('ll_tools_ipa_keyboard_recording_row_scan_limit', $scan_filter);
        add_action('pre_get_posts', $query_guard);
        try {
            $cursor = 0;
            $returned_ids = [];
            $page_sizes = [];
            do {
                $_POST = [
                    'nonce' => wp_create_nonce('ll_ipa_keyboard_admin'),
                    'wordset_id' => $wordset_id,
                    'kind' => 'symbol',
                    'value' => "\u{026C}",
                    'cursor' => $cursor,
                ];
                $_REQUEST = $_POST;
                $response = $this->runJsonEndpoint(static function (): void {
                    ll_tools_get_ipa_keyboard_summary_recordings_handler();
                });
                $this->assertTrue((bool) ($response['success'] ?? false), wp_json_encode($response));
                $data = (array) ($response['data'] ?? []);
                $rows = array_values((array) ($data['recordings'] ?? []));
                $page_sizes[] = count($rows);
                foreach ($rows as $row) {
                    $returned_ids[] = (int) ($row['recording_id'] ?? 0);
                }
                $cursor = (int) ($data['next_cursor'] ?? $cursor);
                $has_more = !empty($data['has_more']);
            } while ($has_more && count($page_sizes) < 10);
        } finally {
            remove_filter('ll_tools_ipa_keyboard_recording_rows_per_page', $page_filter);
            remove_filter('ll_tools_ipa_keyboard_recording_row_scan_limit', $scan_filter);
            remove_action('pre_get_posts', $query_guard);
        }

        $this->assertSame([2, 2, 0], $page_sizes);
        $this->assertCount(4, array_unique($returned_ids));
        $this->assertNotContains($fixture['review_recording_id'], $returned_ids);
        $this->assertSame([], $unbounded_queries);
    }

    private function create_viewer_user(): int
    {
        $user_id = self::factory()->user->create(['role' => 'administrator']);
        $user = get_user_by('id', $user_id);
        $this->assertInstanceOf(WP_User::class, $user);
        $user->add_cap('view_ll_tools');
        clean_user_cache($user_id);

        return $user_id;
    }

    private function create_wordset(string $name): int
    {
        $wordset = wp_insert_term($name, 'wordset');
        $this->assertIsArray($wordset);

        $wordset_id = (int) ($wordset['term_id'] ?? 0);
        $this->assertGreaterThan(0, $wordset_id);
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_RECORDING_TRANSCRIPTION_MODE_META_KEY, 'ipa');

        return $wordset_id;
    }

    /**
     * @return array{recording_ids:array<int,int>,review_recording_id:int}
     */
    private function create_aggregate_fixture(int $wordset_id): array
    {
        $recording_ids = [];
        for ($index = 1; $index <= 8; $index++) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => 'Aggregate Word ' . $index,
            ]);
            wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
            $recording_id = self::factory()->post->create([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $word_id,
                'post_title' => 'Aggregate Recording ' . $index,
            ]);
            update_post_meta($recording_id, 'recording_text', $index <= 5 ? 'la' : 'a');
            update_post_meta($recording_id, 'recording_ipa', $index <= 5 ? "\u{026C}a" : 'a');
            $recording_ids[] = $recording_id;
        }
        $review_recording_id = (int) $recording_ids[4];
        ll_tools_ipa_keyboard_set_recording_review_state($review_recording_id, true, 'recording_ipa', 'Review this IPA value.');

        return [
            'recording_ids' => $recording_ids,
            'review_recording_id' => $review_recording_id,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function runJsonEndpoint(callable $callback, ?int &$status = null): array
    {
        $statusFilter = static function ($header, $code) use (&$status) {
            $status = (int) $code;
            return $header;
        };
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
        add_filter('status_header', $statusFilter, 10, 2);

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
            remove_filter('status_header', $statusFilter, 10);
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected JSON response payload.');

        return $decoded;
    }
}
