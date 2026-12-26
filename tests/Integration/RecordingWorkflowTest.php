<?php
declare(strict_types=1);

final class RecordingWorkflowTest extends LL_Tools_TestCase
{
    private function recorder_request(array $data, string $handler = 'll_verify_recording_handler'): array
    {
        $_REQUEST = $_POST = ['nonce' => wp_create_nonce('ll_upload_recording')] + $data;
        try {
            return $this->run_json_endpoint($handler);
        } finally {
            $_REQUEST = $_POST = [];
        }
    }

    public function test_upload_recovery_requires_the_exact_recording_and_speaker_in_scope(): void
    {
        $speaker = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($speaker);
        $wordset = $this->ensure_term('wordset', 'Recovery', 'recovery');
        $other_wordset = $this->ensure_term('wordset', 'Other', 'other');
        $this->ensure_term('recording_type', 'Isolation', 'isolation');
        $this->ensure_term('recording_type', 'Question', 'question');
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        wp_set_object_terms($word, [$wordset], 'wordset');
        $audio = self::factory()->post->create([
            'post_type' => 'word_audio', 'post_status' => 'draft', 'post_parent' => $word, 'post_author' => $speaker,
        ]);
        wp_set_object_terms($audio, 'isolation', 'recording_type');
        update_post_meta($audio, 'speaker_user_id', $speaker);
        update_post_meta($audio, ll_tools_get_recording_upload_sha1_meta_key(), sha1('my take'));
        $request = [
            'word_id' => $word, 'wordset_ids' => wp_json_encode([$wordset]),
            'recording_type' => 'isolation', 'upload_sha1' => sha1('my take'),
        ];

        $result = $this->recorder_request($request);
        $this->assertTrue($result['success']);
        $this->assertSame($audio, $result['data']['found_audio_post_id']);
        $this->assertSame(sha1('my take'), $result['data']['upload_sha1']);
        $image = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'publish']);
        update_post_meta($image, '_thumbnail_id', 999);
        update_post_meta($word, '_thumbnail_id', 999);
        delete_post_meta($word, '_ll_autopicked_image_id');
        foreach ([$word, 0] as $posted_word_id) {
            $result = $this->recorder_request(['image_id' => $image, 'word_id' => $posted_word_id] + $request);
            $this->assertSame($audio, $result['data']['found_audio_post_id']);
            $this->assertFalse(metadata_exists('post', $word, '_ll_autopicked_image_id'));
        }
        foreach ([
            ['upload_sha1' => sha1('different take')], ['upload_sha1' => ''], ['recording_type' => 'question'],
        ] as $override) {
            $result = $this->recorder_request($override + $request);
            $this->assertSame(0, $result['data']['found_audio_post_id']);
        }
        $result = $this->recorder_request(['wordset_ids' => wp_json_encode([$other_wordset])] + $request);
        $this->assertFalse($result['success']);
        $this->assertIsString($result['data']);

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $result = $this->recorder_request($request);
        $this->assertSame(0, $result['data']['found_audio_post_id']);
    }

    public function test_prompt_upload_recovery_checks_the_saved_attachment_and_fingerprint(): void
    {
        $speaker = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($speaker);
        $wordset = $this->ensure_term('wordset', 'Prompts', 'prompts');
        $prompt = self::factory()->post->create(['post_type' => LL_TOOLS_PROMPT_CARD_POST_TYPE]);
        wp_set_object_terms($prompt, [$wordset], 'wordset');
        $audio = self::factory()->post->create([
            'post_type' => 'attachment', 'post_mime_type' => 'audio/wav', 'post_parent' => $prompt, 'post_status' => 'inherit',
        ]);
        update_post_meta($prompt, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_ATTACHMENT_ID_META_KEY, $audio);
        update_post_meta($prompt, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_RECORDED_BY_META_KEY, $speaker);
        update_post_meta($prompt, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_UPLOAD_SHA1_META_KEY, sha1('prompt'));
        $request = [
            'prompt_card_id' => $prompt, 'wordset_ids' => wp_json_encode([$wordset]),
            'recording_type' => ll_tools_prompt_audio_recording_type_slug(), 'upload_sha1' => sha1('prompt'),
        ];
        $result = $this->recorder_request($request);
        $this->assertTrue($result['success']);
        $this->assertSame($audio, $result['data']['found_audio_post_id']);
        $this->assertSame($prompt, $result['data']['prompt_card_id']);
        $result = $this->recorder_request(['upload_sha1' => sha1('another prompt')] + $request);
        $this->assertSame(0, $result['data']['found_audio_post_id']);
    }

    public function test_prompt_upload_only_acknowledges_the_same_speakers_exact_retry(): void
    {
        $speaker = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($speaker);
        $wordset = $this->ensure_term('wordset', 'Prompt retry', 'prompt-retry');
        $prompt = self::factory()->post->create(['post_type' => LL_TOOLS_PROMPT_CARD_POST_TYPE]);
        wp_set_object_terms($prompt, [$wordset], 'wordset');
        $attachment = [
            'post_type' => 'attachment', 'post_mime_type' => 'audio/wav', 'post_parent' => $prompt, 'post_status' => 'inherit',
        ];
        $audio = self::factory()->post->create($attachment);
        update_post_meta($prompt, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_ATTACHMENT_ID_META_KEY, $audio);
        update_post_meta($prompt, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_RECORDED_BY_META_KEY, $speaker);
        update_post_meta($prompt, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_UPLOAD_SHA1_META_KEY, sha1('first'));

        $path = tempnam(sys_get_temp_dir(), 'll_prompt_');
        $this->assertNotFalse($path);
        $retry = function (string $bytes) use ($path, $wordset, $prompt): array {
            file_put_contents($path, $bytes);
            return $this->run_json_endpoint(static function () use ($path, $wordset, $prompt): void {
                ll_tools_handle_prompt_card_recording_upload(
                    $prompt, ['tmp_name' => $path], [], [$wordset], get_current_user_id()
                );
            });
        };
        $lock = 'prompt_card|' . $prompt;
        $lock_option = ll_tools_get_recording_upload_lock_option_name($lock);
        try {
            $result = $retry('first');
            $this->assertTrue($result['success']);
            $this->assertTrue($result['data']['deduped']);
            $this->assertSame($audio, $result['data']['attachment_id']);
            $this->assertSame(sha1('first'), $result['data']['upload_sha1']);
            $this->assertFalse(get_option($lock_option));
            $this->assertTrue(ll_tools_acquire_recording_upload_lock($lock));
            $this->assertTrue($retry('first')['success']);
            $this->assertNotFalse(get_option($lock_option), 'A waiter cannot release the writer’s lock.');
            ll_tools_release_recording_upload_lock($lock);

            $this->assertFalse($retry('different')['success']);
            wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
            $this->assertFalse($retry('first')['success']);
            wp_set_current_user($speaker);
            $this->assertSame($audio, (int) get_post_meta($prompt, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_ATTACHMENT_ID_META_KEY, true));

            ll_tools_update_prompt_card_configuration($prompt, ['prompt_audio_attachment_id' => self::factory()->post->create($attachment)]);
            $this->assertFalse($retry('first')['success']);
            ll_tools_update_prompt_card_configuration($prompt, [
                'prompt_audio_attachment_id' => 0, 'prompt_audio_url' => 'https://example.org/other.wav',
            ]);
            $this->assertFalse($retry('first')['success']);
            $this->assertFalse(get_option($lock_option));
        } finally {
            ll_tools_release_recording_upload_lock($lock);
            unlink($path);
        }
    }

    public function test_recorder_processor_and_editors_load_shared_audio_helpers(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $wordset = $this->ensure_term('wordset', 'Recordings', 'recordings');
        ll_enqueue_recording_assets(true);
        ll_audio_processor_enqueue_assets($wordset);
        ll_tools_word_grid_enqueue_frontend_assets_for_context(['can_edit_words' => true, 'wordset_id' => $wordset]);
        ll_tools_word_edit_modal_enqueue_assets($wordset, [], false);
        foreach (['ll-audio-recorder', 'll-audio-processor-js', 'll-tools-word-grid', 'll-tools-word-edit-modal'] as $handle) {
            $this->assertContains('ll-tools-audio-loudness', wp_scripts()->registered[$handle]->deps ?? [], $handle);
        }
        $this->assertTrue(wp_script_is('ll-tools-audio-loudness'));
    }

    public function test_session_only_skip_and_upload_verification_do_not_create_drafts(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $wordset = $this->ensure_term('wordset', 'Read only', 'read-only');
        $this->ensure_term('recording_type', 'Isolation', 'isolation');
        $request = [
            'word_title' => 'Never uploaded', 'wordset_ids' => wp_json_encode([$wordset]),
            'recording_type' => 'isolation', 'upload_sha1' => sha1('lost take'),
        ];
        $before = (int) wp_count_posts('words')->draft;
        $result = $this->recorder_request($request);
        $this->assertSame(0, $result['data']['found_audio_post_id']);
        $this->assertSame($before, (int) wp_count_posts('words')->draft);
        $result = $this->recorder_request($request, 'll_skip_recording_type_handler');
        $this->assertTrue($result['success']);
        $this->assertNotContains('isolation', $result['data']['remaining_types']);
        $this->assertSame($before, (int) wp_count_posts('words')->draft);
    }

    public function test_processor_visit_preserves_due_summary_and_worker_delivers_it_once(): void
    {
        $hook = 'll_tools_send_recording_notification_event';
        $due = time() - 10;
        $state = ['total_count' => 2, 'last_upload_unix' => time() - DAY_IN_SECONDS];
        update_option('ll_tools_recording_notification_state', $state);
        wp_schedule_single_event($due, $hook);
        ll_tools_acknowledge_recording_notification_batch_from_processor_page();
        $this->assertSame($state, get_option('ll_tools_recording_notification_state'));
        $this->assertSame($due, wp_next_scheduled($hook));

        $subjects = [];
        $capture = static function ($sent, $mail) use (&$subjects) {
            $subjects[] = $mail['subject'];
            return true;
        };
        add_filter('pre_wp_mail', $capture, 10, 2);
        try {
            wp_unschedule_event($due, $hook);
            do_action($hook);
            do_action($hook);
        } finally {
            remove_filter('pre_wp_mail', $capture, 10);
        }
        $this->assertCount(1, $subjects);
        $this->assertStringContainsString('2 new recordings', $subjects[0]);
        $this->assertFalse(get_option('ll_tools_recording_notification_state'));
    }

    public function test_processor_visit_restores_missing_event_for_overdue_batch(): void
    {
        $hook = 'll_tools_send_recording_notification_event';
        $state = ['total_count' => 1, 'last_upload_unix' => time() - DAY_IN_SECONDS];
        update_option('ll_tools_recording_notification_state', $state);
        ll_tools_acknowledge_recording_notification_batch_from_processor_page();
        $event = wp_next_scheduled($hook);
        $this->assertIsInt($event);
        $this->assertLessThanOrEqual(time(), $event);
        $this->assertSame($state, get_option('ll_tools_recording_notification_state'));
    }

    public function test_processor_visit_acknowledges_uploads_during_quiet_window(): void
    {
        $hook = 'll_tools_send_recording_notification_event';
        update_option('ll_tools_recording_notification_state', ['total_count' => 1, 'last_upload_unix' => time()]);
        wp_schedule_single_event(time() + 300, $hook);
        ll_tools_acknowledge_recording_notification_batch_from_processor_page();
        $this->assertFalse(get_option('ll_tools_recording_notification_state'));
        $this->assertFalse(wp_next_scheduled($hook));
    }

    public function test_new_word_preparation_marks_only_precreation_rejections_safe_to_retry(): void
    {
        $user_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($user_id);
        $this->ensure_term('recording_type', 'Isolation', 'isolation');
        $word_count_before = (int) wp_count_posts('words')->draft;
        $_POST = [
            'nonce' => wp_create_nonce('ll_upload_recording'),
            'word_text_target' => 'Rejected recorder draft',
            'create_category' => '1',
            'new_category_name' => '',
        ];
        $_REQUEST = $_POST;
        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_prepare_new_word_recording_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }
        $this->assertFalse($response['success']);
        $this->assertTrue($response['safe_to_retry']);
        $this->assertSame('Missing new category name.', $response['data']);
        $this->assertSame($word_count_before, (int) wp_count_posts('words')->draft);
    }

    public function test_prepare_new_word_recording_creates_word_and_category(): void
    {
        ll_tools_register_or_refresh_audio_recorder_role();

        $user_id = self::factory()->user->create(['role' => 'author']);
        $user = get_user_by('id', $user_id);
        $this->assertInstanceOf(WP_User::class, $user);
        $user->add_cap('view_ll_tools');
        clean_user_cache($user_id);

        update_user_meta($user_id, 'll_recording_config', [
            'allow_new_words' => '1',
        ]);
        wp_set_current_user($user_id);

        $wordset_id = $this->ensure_term('wordset', 'Primary Flow Wordset', 'primary-flow-wordset');
        $this->ensure_term('recording_type', 'Isolation', 'isolation');
        $this->ensure_term('recording_type', 'Question', 'question');

        $nonce = wp_create_nonce('ll_upload_recording');

        $_POST = [
            'nonce'                => $nonce,
            'word_text_target'     => 'Merhaba',
            'word_text_translation'=> 'Hello',
            'create_category'      => '1',
            'new_category_name'    => 'Primary Flow New Category',
            'new_category_types'   => ['isolation', 'question'],
            'wordset_ids'          => wp_json_encode([$wordset_id]),
            'include_types'        => '',
            'exclude_types'        => '',
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_prepare_new_word_recording_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $this->assertArrayNotHasKey('safe_to_retry', $response);
        $this->assertIsArray($response['data']);

        $data = $response['data'];
        $word_data = $data['word'] ?? [];
        $word_id = (int) ($word_data['word_id'] ?? 0);
        $this->assertGreaterThan(0, $word_id);

        $word = get_post($word_id);
        $this->assertInstanceOf(WP_Post::class, $word);
        $this->assertSame('words', $word->post_type);
        $this->assertSame('draft', $word->post_status);
        $this->assertSame('Merhaba', $word->post_title);
        $this->assertSame('Hello', (string) get_post_meta($word_id, 'word_translation', true));

        $category = get_term_by('name', 'Primary Flow New Category', 'word-category');
        $this->assertInstanceOf(WP_Term::class, $category);

        $word_categories = wp_get_post_terms($word_id, 'word-category', ['fields' => 'ids']);
        $this->assertContains((int) $category->term_id, array_map('intval', (array) $word_categories));

        $word_wordsets = wp_get_post_terms($word_id, 'wordset', ['fields' => 'ids']);
        $this->assertContains($wordset_id, array_map('intval', (array) $word_wordsets));

        $recording_types = array_map(static function ($entry): string {
            return is_array($entry) && isset($entry['slug']) ? (string) $entry['slug'] : '';
        }, (array) ($data['recording_types'] ?? []));

        $this->assertContains('isolation', $recording_types);
        $this->assertContains('question', $recording_types);
        $this->assertSame(['isolation', 'question'], array_values((array) ($word_data['prompt_types'] ?? [])));
        $this->assertSame([], array_values((array) ($word_data['my_existing_types'] ?? [])));
    }

    /**
     * @return array<string, mixed>
     */
    private function run_json_endpoint(callable $callback): array
    {
        $die_handler = static function (): void {
            throw new RuntimeException('wp_die');
        };
        $die_filter = static function () use ($die_handler) {
            return $die_handler;
        };
        $die_ajax_filter = static function () use ($die_handler) {
            return $die_handler;
        };
        $doing_ajax_filter = static function (): bool {
            return true;
        };

        add_filter('wp_die_handler', $die_filter);
        add_filter('wp_die_ajax_handler', $die_ajax_filter);
        add_filter('wp_doing_ajax', $doing_ajax_filter);

        ob_start();
        try {
            $callback();
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_handler', $die_filter);
            remove_filter('wp_die_ajax_handler', $die_ajax_filter);
            remove_filter('wp_doing_ajax', $doing_ajax_filter);
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected JSON response payload.');
        return $decoded;
    }

    private function ensure_term(string $taxonomy, string $name, string $slug): int
    {
        $existing = get_term_by('slug', $slug, $taxonomy);
        if ($existing instanceof WP_Term) {
            return (int) $existing->term_id;
        }

        $created = wp_insert_term($name, $taxonomy, ['slug' => $slug]);
        $this->assertFalse(is_wp_error($created));
        $this->assertIsArray($created);

        return (int) $created['term_id'];
    }
}
