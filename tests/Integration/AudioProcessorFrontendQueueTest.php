<?php
declare(strict_types=1);

final class AudioProcessorFrontendQueueTest extends LL_Tools_TestCase
{
    private int $wordset;
    private int $otherWordset;

    protected function setUp(): void
    {
        parent::setUp();
        $editor = self::factory()->user->create_and_get(['role' => 'administrator']);
        $editor->add_cap('view_ll_tools');
        wp_set_current_user($editor->ID);
        $this->wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $this->otherWordset = self::factory()->term->create(['taxonomy' => 'wordset']);
    }

    public function test_frontend_queue_is_bounded_and_cursor_cannot_cross_wordsets(): void
    {
        $firstWord = $this->createWord($this->wordset);
        $secondWord = $this->createWord($this->wordset);
        $otherWord = $this->createWord($this->otherWordset);
        $duplicate = $this->createAudio($firstWord, true);
        $first = $this->createAudio($firstWord, true);
        $second = $this->createAudio($secondWord, true);
        $this->createAudio($otherWord, true);
        $reprocess = $this->createAudio($secondWord, false);
        $otherReprocess = $this->createAudio($otherWord, false);

        $counts = $this->runRequest('ll_audio_processor_load_queue_counts_handler', [
            'nonce' => wp_create_nonce(ll_audio_processor_nonce_action($this->wordset)),
            'wordset_id' => (string) $this->wordset,
        ]);
        $this->assertTrue($counts['success']);
        $this->assertSame(['queue' => 2, 'duplicates' => 1, 'reprocess' => 1], $counts['data']);
        $this->assertSame(3, ll_audio_processor_wordset_pending_total($this->wordset));
        $this->assertSame(1, ll_audio_processor_wordset_pending_total($this->otherWordset));

        $page = ll_audio_processor_get_queue_page('queue', 1, 50, '', $this->wordset);
        $this->assertSame(1, $page['perPage']);
        $this->assertSame([$second], array_column($page['recordings'], 'id'));
        $this->assertTrue($page['hasMore']);

        $nextPage = ll_audio_processor_get_queue_page('queue', 2, null, $page['nextCursor'], $this->wordset);
        $this->assertSame([$first], array_column($nextPage['recordings'], 'id'));
        $this->assertTrue($nextPage['cursorApplied']);
        $this->assertFalse($nextPage['hasMore']);
        $this->assertSame([], ll_audio_processor_decode_queue_cursor($page['nextCursor'], 'queue', $this->otherWordset));
        $this->assertSame([], ll_audio_processor_decode_queue_cursor($page['nextCursor'], 'queue'));

        $this->assertSame([$duplicate], array_column(
            ll_audio_processor_get_queue_page('duplicates', 1, null, '', $this->wordset)['recordings'],
            'id'
        ));
        $this->assertSame([$reprocess], array_column(
            ll_audio_processor_get_queue_page('reprocess', 1, null, '', $this->wordset)['recordings'],
            'id'
        ));
        $this->assertSame([$otherReprocess], array_column(
            ll_audio_processor_get_queue_page('reprocess', 1, null, '', $this->otherWordset)['recordings'],
            'id'
        ));
    }

    public function test_review_trim_is_limited_to_the_matching_pending_draft_source(): void
    {
        $id = $this->createAudio($this->createWord($this->wordset), true);
        $path = get_post_meta($id, 'audio_file_path', true);
        $meta = [
            'source' => hash('sha256', $path),
            'start_ms' => 0,
            'end_ms' => 620,
            'duration_ms' => 1390,
        ];
        update_post_meta($id, '_ll_audio_processor_review_trim', $meta);
        $queue = fn () => ll_audio_processor_get_queue_page('queue', 1, null, '', $this->wordset)['recordings'][0];
        $recording = $queue();
        $this->assertSame(site_url($path), $recording['audioUrl']);
        $this->assertSame(['startMs' => 0, 'endMs' => 620, 'durationMs' => 1390], $recording['reviewTrim']);
        $this->assertArrayNotHasKey('reviewTrim', ll_audio_processor_get_queue_page('queue', 1)['recordings'][0]);

        update_post_meta($id, 'audio_file_path', '/wp-content/uploads/replacement.wav');
        $this->assertArrayNotHasKey('reviewTrim', $queue());
        $this->assertSame($meta, get_post_meta($id, '_ll_audio_processor_review_trim', true));
        delete_post_meta($id, '_ll_needs_audio_processing');
        $this->assertNull(ll_audio_processor_get_review_trim($id, $path));
        wp_update_post(['ID' => $id, 'post_status' => 'publish']);
        update_post_meta($id, '_ll_needs_audio_processing', '1');
        $this->assertNull(ll_audio_processor_get_review_trim($id, $path));
    }

    public function test_review_trim_rejects_malformed_or_out_of_range_times(): void
    {
        $id = $this->createAudio($this->createWord($this->wordset), true);
        $path = get_post_meta($id, 'audio_file_path', true);
        $valid = ['source' => hash('sha256', $path), 'start_ms' => 100, 'end_ms' => 500, 'duration_ms' => 1000];
        foreach ([
            ['source' => []], ['start_ms' => -1], ['start_ms' => '100'], ['end_ms' => 100],
            ['end_ms' => 500.5], ['end_ms' => 1001], ['duration_ms' => null],
        ] as $invalid) {
            update_post_meta($id, '_ll_audio_processor_review_trim', $invalid + $valid);
            $this->assertNull(ll_audio_processor_get_review_trim($id, $path));
        }
    }

    public function test_skips_follow_fresh_recordings_across_cursors_for_this_reviewer_only(): void
    {
        foreach (['queue', 'reprocess'] as $tab) {
            $one = $this->createAudio($this->createWord($this->wordset), $tab === 'queue');
            $two = $this->createAudio($this->createWord($this->wordset), $tab === 'queue');
            $three = $this->createAudio($this->createWord($this->wordset), $tab === 'queue');
            $key = ll_audio_processor_skip_key($this->wordset, $tab);
            update_post_meta($two, $key, 100);
            update_post_meta($three, $key, 200);
            $cursor = '';
            foreach ([$one, $two, $three] as $index => $id) {
                $page = ll_audio_processor_get_queue_page($tab, $index + 1, null, $cursor, $this->wordset);
                $this->assertSame([$id], array_column($page['recordings'], 'id'));
                $this->assertSame($index < 2, $page['hasMore']);
                $cursor = $page['nextCursor'];
            }
            $reviewer = get_current_user_id();
            wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
            $fresh = ll_audio_processor_get_queue_page($tab, 1, null, '', $this->wordset);
            $this->assertSame([$three], array_column($fresh['recordings'], 'id'));
            wp_set_current_user($reviewer);
        }
    }

    private function skipRequest(int $id, string $tab = 'queue', array $overrides = []): array
    {
        return $this->runRequest('ll_audio_processor_defer_recording_handler', $overrides + [
            'nonce' => wp_create_nonce(ll_audio_processor_nonce_action($this->wordset)),
            'wordset_id' => (string) $this->wordset,
            'post_id' => (string) $id,
            'tab' => $tab,
            'save_base' => hash('sha256', get_post_meta($id, 'audio_file_path', true)),
        ]);
    }

    public function test_skip_rotates_only_the_requested_tab_without_changing_queue_membership(): void
    {
        $parent = $this->createWord($this->wordset);
        $old = $this->createAudio($parent, true);
        $first = $this->createAudio($parent, true);
        $second = $this->createAudio($this->createWord($this->wordset), true);
        $again = $this->createAudio($parent, false);
        $before = ll_audio_processor_get_queue_counts($this->wordset);
        $date = get_post($second)->post_date;
        $original = get_post_meta($second, 'audio_file_path', true);
        $response = $this->skipRequest($second);
        $this->assertTrue($response['success']);
        $this->assertSame($second, $response['data']['id']);
        $this->assertSame($first, ll_audio_processor_get_queue_page('queue', 1, null, '', $this->wordset)['recordings'][0]['id']);
        $this->assertTrue($this->skipRequest($first)['success']);
        $page = ll_audio_processor_get_queue_page('queue', 1, null, '', $this->wordset);
        $this->assertSame($second, $page['recordings'][0]['id']);
        $this->assertTrue($this->skipRequest($second)['success']);
        $this->assertSame($first, ll_audio_processor_get_queue_page('queue', 1, null, '', $this->wordset)['recordings'][0]['id']);
        $this->assertTrue($this->skipRequest($old, 'duplicates')['success']);
        $this->assertTrue($this->skipRequest($again, 'reprocess')['success']);
        $this->assertSame($before, ll_audio_processor_get_queue_counts($this->wordset));
        $this->assertSame($date, get_post($second)->post_date);
        $this->assertSame('draft', get_post_status($second));
        $this->assertSame('1', get_post_meta($second, '_ll_needs_audio_processing', true));
        $this->assertSame($original, get_post_meta($second, 'audio_file_path', true));
        $fresh = $this->createAudio($this->createWord($this->wordset), true);
        $this->assertSame($fresh, ll_audio_processor_get_queue_page('queue', 1, null, '', $this->wordset)['recordings'][0]['id']);
    }

    public function test_skip_rejects_stale_or_unauthorized_requests(): void
    {
        $audio = $this->createAudio($this->createWord($this->wordset), true);
        $other = $this->createAudio($this->createWord($this->otherWordset), true);
        $this->assertFalse($this->skipRequest($other)['success']);
        $this->assertFalse($this->skipRequest($audio, 'queue', ['nonce' => 'invalid'])['success']);
        $this->assertFalse($this->skipRequest($audio, 'queue', ['save_base' => str_repeat('a', 64)])['success']);
        foreach (['other', 'duplicates', 'reprocess'] as $tab) {
            $this->assertFalse($this->skipRequest($audio, $tab)['success']);
        }
        $lease = ll_audio_processor_acquire_delete_lock($audio);
        try {
            $this->assertFalse($this->skipRequest($audio)['success']);
        } finally {
            ll_audio_processor_release_delete_lock($lease);
        }
        $key = ll_audio_processor_skip_key($this->wordset, 'queue');
        $this->assertSame('', get_post_meta($other, $key, true));
        $this->assertSame('', get_post_meta($audio, $key, true));
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->assertFalse($this->skipRequest($audio)['success']);
    }

    public function test_pending_probe_ignores_other_wordsets_and_processed_sources(): void
    {
        $word = $this->createWord($this->wordset);
        $this->createAudio($word, false);
        $this->createAudio($this->createWord($this->otherWordset), true);
        $this->assertFalse(ll_audio_processor_wordset_has_pending($this->wordset));

        $pending = $this->createAudio($word, true);
        $this->assertTrue(ll_audio_processor_wordset_has_pending($this->wordset));
        update_post_meta($pending, 'audio_file_path', '');
        $this->assertFalse(ll_audio_processor_wordset_has_pending($this->wordset));

        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->assertFalse(ll_audio_processor_can_access_wordset($this->otherWordset));
        $this->assertNull(ll_audio_processor_wordset_pending_total($this->otherWordset));
        $this->assertFalse(ll_audio_processor_wordset_has_pending($this->otherWordset));
        $this->assertSame([], ll_audio_processor_get_queue_page('queue', 1, null, '', $this->otherWordset)['recordings']);
    }

    public function test_frontend_nonce_cannot_be_used_as_an_admin_nonce_or_for_another_wordset(): void
    {
        $word = $this->createWord($this->otherWordset);
        $nonce = wp_create_nonce(ll_audio_processor_nonce_action($this->wordset));
        $payload = ['nonce' => $nonce, 'word_id' => $word, 'word_text' => 'Unexpected change'];
        $before = get_the_title($word);

        $this->assertSame('-1', $this->runRequest('ll_audio_processor_update_word_text_handler', $payload));
        $this->assertSame('-1', $this->runRequest('ll_audio_processor_update_word_text_handler', $payload + [
            'wordset_id' => (string) $this->otherWordset,
        ]));
        $response = $this->runRequest('ll_audio_processor_update_word_text_handler', $payload + [
            'wordset_id' => (string) $this->wordset,
        ]);
        $this->assertFalse($response['success']);
        $this->assertSame($before, get_the_title($word));
        $this->assertFalse($this->runRequest('ll_audio_processor_load_queue_counts_handler', [
            'nonce' => $nonce,
            'wordset_id' => (string) $this->otherWordset,
        ])['success']);
    }

    public function test_delete_can_retry_after_its_parent_leaves_the_wordset(): void
    {
        $parent = $this->createWord($this->wordset);
        $audio = $this->createAudio($parent, true);
        $payload = [
            'nonce' => wp_create_nonce(ll_audio_processor_nonce_action($this->wordset)),
            'wordset_id' => (string) $this->wordset,
            'post_id' => (string) $audio,
        ];
        $deleted = $this->runRequest('ll_delete_audio_recording_handler', $payload);
        $this->assertTrue($deleted['success']);
        $this->assertNull(get_post($audio));
        wp_set_object_terms($parent, [$this->otherWordset], 'wordset');
        $this->assertFalse(has_term($this->wordset, 'wordset', $parent));

        $retry = $this->runRequest('ll_delete_audio_recording_handler', $payload);
        $this->assertTrue($retry['success']);
        $this->assertTrue($retry['data']['already_deleted']);

        $otherScope = $this->runRequest('ll_delete_audio_recording_handler', [
            'nonce' => wp_create_nonce(ll_audio_processor_nonce_action($this->otherWordset)),
            'wordset_id' => (string) $this->otherWordset,
            'post_id' => (string) $audio,
        ]);
        $this->assertFalse($otherScope['success']);
    }

    public function test_frontend_cannot_save_or_delete_another_wordsets_recording(): void
    {
        $audio = $this->createAudio($this->createWord($this->otherWordset), true);
        $payload = [
            'nonce' => wp_create_nonce(ll_audio_processor_nonce_action($this->wordset)),
            'wordset_id' => (string) $this->wordset,
            'post_id' => (string) $audio,
        ];
        $save = $this->runRequest('ll_save_processed_audio_handler', $payload + [
            'save_request_id' => str_repeat('a', 32),
            'save_base' => str_repeat('b', 64),
        ]);
        $this->assertFalse($save['success']);
        $this->assertSame('audio_processor_save_permission', $save['data']['code']);

        $delete = $this->runRequest('ll_delete_audio_recording_handler', $payload);
        $this->assertFalse($delete['success']);
        $this->assertInstanceOf(WP_Post::class, get_post($audio));
        $this->assertSame('1', get_post_meta($audio, '_ll_needs_audio_processing', true));
    }

    public function test_split_return_keeps_the_frontend_queue_context(): void
    {
        $base = ll_audio_processor_get_frontend_return_url($this->wordset);
        $return = add_query_arg([
            'll_ap_tab' => 'duplicates',
            'll_ap_focus_recording' => '456',
        ], $base);
        $this->assertNotSame('', $base);
        $this->assertSame($return, ll_tools_validate_split_word_return_url($return));
        $this->assertSame('', ll_tools_validate_split_word_return_url(remove_query_arg('ll_ap_wordset', $return)));

        $home = add_query_arg('ll_text_view', 'reader', ll_tools_get_wordset_page_view_url(get_term($this->wordset)));
        $from_home = add_query_arg('ll_ap_from', 'wordset', ll_tools_wordset_page_with_back_url($return, $home));
        $validated = ll_tools_validate_split_word_return_url($from_home);
        wp_parse_str((string) wp_parse_url($validated, PHP_URL_QUERY), $params);
        $this->assertSame('wordset', $params['ll_ap_from']);
        $this->assertSame($home, $params['ll_wordset_back']);
        $this->assertSame('duplicates', $params['ll_ap_tab']);
        $this->assertSame('456', $params['ll_ap_focus_recording']);
        $this->assertSame($return, ll_tools_validate_split_word_return_url(add_query_arg([
            'll_ap_from' => 'unknown',
            'll_wordset_back' => rawurlencode('https://unrelated.example/'),
        ], $return)));

        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->assertSame('', ll_tools_validate_split_word_return_url($return));
    }

    private function createWord(int $wordset): int
    {
        $word = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_author' => get_current_user_id(),
        ]);
        wp_set_object_terms($word, [$wordset], 'wordset');
        return $word;
    }

    private function createAudio(int $parent, bool $pending): int
    {
        $audio = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'draft',
            'post_parent' => $parent,
            'post_author' => get_current_user_id(),
            'post_date' => '2026-07-17 09:00:00',
        ]);
        update_post_meta($audio, 'audio_file_path', "/wp-content/uploads/test-{$audio}.mp3");
        if ($pending) {
            update_post_meta($audio, '_ll_needs_audio_processing', '1');
        } else {
            update_post_meta($audio, LL_TOOLS_ORIGINAL_AUDIO_FILE_PATH_META_KEY, "/wp-content/uploads/original-{$audio}.wav");
        }
        return $audio;
    }

    private function runRequest(string $handler, array $payload): array|string
    {
        $oldPost = $_POST;
        $oldRequest = $_REQUEST;
        $_POST = $_REQUEST = $payload;
        $doingAjax = static fn (): bool => true;
        $dieHandler = static fn (): callable => static function ($message): void {
            throw new RuntimeException((string) $message);
        };
        add_filter('wp_doing_ajax', $doingAjax);
        add_filter('wp_die_ajax_handler', $dieHandler);
        ob_start();
        try {
            $handler();
            $this->fail('Expected the AJAX handler to finish with wp_die.');
        } catch (RuntimeException $error) {
            $message = $error->getMessage();
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_ajax_handler', $dieHandler);
            remove_filter('wp_doing_ajax', $doingAjax);
            $_POST = $oldPost;
            $_REQUEST = $oldRequest;
        }

        return $output !== '' ? json_decode($output, true, 512, JSON_THROW_ON_ERROR) : $message;
    }
}
