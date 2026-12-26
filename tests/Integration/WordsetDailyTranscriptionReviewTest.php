<?php
declare(strict_types=1);

final class WordsetDailyTranscriptionReviewTest extends LL_Tools_TestCase {
    private int $wordset;
    private int $manager;
    private int $now;

    protected function setUp(): void {
        parent::setUp();
        $this->now = time();
        $this->wordset = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Daily transcription review']);
        $this->manager = self::factory()->user->create(['role' => 'wordset_manager']);
        get_userdata($this->manager)->add_cap('view_ll_tools');
        ll_tools_set_wordset_manager_user_ids($this->wordset, [$this->manager], $this->manager);
        wp_set_current_user($this->manager);
    }

    private function recording(array $flags, int $wordset = 0, int $word = 0, string $status = 'publish'): int {
        if (!$word) {
            $word = self::factory()->post->create([
                'post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Vocabulary title',
            ]);
            wp_set_object_terms($word, [$wordset ?: $this->wordset], 'wordset');
        }
        $id = self::factory()->post->create([
            'post_type' => 'word_audio', 'post_status' => $status, 'post_parent' => $word,
        ]);
        update_post_meta($id, 'recording_text', 'Rast?');
        update_post_meta($id, 'recording_ipa', 'ɾast');
        update_post_meta($id, 'audio_file_path', 'wp-content/uploads/daily-review/audio.mp3');
        update_post_meta($id, 'll_auto_transcription_review_fields', $flags);
        update_post_meta($id, 'll_auto_transcription_needs_review', '1');
        update_post_meta($id, 'll_auto_transcription_review_note', 'Check saved pronunciation');
        wp_set_object_terms($id, ['isolation'], 'recording_type');
        return $id;
    }

    private function request(string $operation = 'load', array $item = [], ?string $text = null, ?int $now = null) {
        return ll_tools_daily_transcription_request($this->manager, [
            'operation' => $operation, 'wordset_id' => $this->wordset, 'day' => $item['day'] ?? '',
            'recording_id' => $item['recording_id'] ?? $item['id'] ?? 0, 'revision' => $item['revision'] ?? '',
            'text' => $text ?? ($item['text'] ?? ''),
        ], $now ?? $this->now);
    }

    public function test_scoped_manager_can_skip_review_and_edit_with_real_practice_credit(): void {
        $first = $this->recording(['recording_text' => true]);
        $second = $this->recording(['recording_text' => true, 'recording_ipa' => true]);
        $third = $this->recording(['recording_text' => true]);
        $this->recording(['recording_ipa' => true]);
        $this->recording(['recording_text' => false, 'recording_ipa' => true]);
        $this->recording(['recording_text' => true], status: 'draft');
        $day = ll_tools_wordset_level_day_start($this->now);
        $initial = ll_tools_daily_transcription_goal($this->manager, $this->wordset, $day->format('Y-m-d'));
        $this->assertSame(['reason' => 'orthography', 'mode' => 'orthography', 'target' => 3, 'done' => 0, 'count' => 3], $initial);

        $loaded = $this->request();
        $this->assertSame($first, $loaded['item']['id']);
        $this->assertStringContainsString('/daily-review/audio.mp3', $loaded['item']['audio_url']);
        $skipped = $this->request('skip', $loaded['item']);
        $this->assertSame(0, $skipped['done']);
        $this->assertSame($second, $skipped['item']['id']);
        $this->assertSame($skipped, $this->request());
        $this->assertSame([], ll_tools_wordset_level_daily_study($this->manager, $this->wordset, $day)['outcomes']);

        $approved = $this->request('approve', $skipped['item']);
        $this->assertIsArray($approved);
        $this->assertSame(1, $approved['done']);
        $this->assertSame($third, $approved['item']['id']);
        $this->assertSame($approved, $this->request('approve', $skipped['item']));
        $this->assertSame('Rast?', get_post_meta($second, 'recording_text', true));
        $this->assertFalse(ll_tools_ipa_keyboard_recording_field_needs_review($second, 'recording_text'));
        $this->assertTrue(ll_tools_ipa_keyboard_recording_field_needs_review($second, 'recording_ipa'));
        $this->assertSame('Check saved pronunciation', get_post_meta($second, 'll_auto_transcription_review_note', true));

        $corrected = $this->request('approve', $approved['item'], 'Mıcê şıno.');
        $this->assertSame(2, $corrected['done']);
        $this->assertSame($first, $corrected['item']['id']);
        $this->assertSame('Mıcê şıno.', get_post_meta($third, 'recording_text', true));
        $this->assertSame('ɾast', get_post_meta($third, 'recording_ipa', true));
        $this->assertSame('Vocabulary title', get_post(wp_get_post_parent_id($third))->post_title);

        $finished = $this->request('approve', $corrected['item']);
        $this->assertSame(3, $finished['done']);
        $this->assertNull($finished['item']);
        $goal = ll_tools_daily_transcription_goal($this->manager, $this->wordset, $day->format('Y-m-d'));
        $this->assertSame(3, $goal['done']);
        $this->assertSame(0, $goal['count']);
        $study = ll_tools_wordset_level_daily_study($this->manager, $this->wordset, $day);
        $this->assertEqualSets(array_map('wp_get_post_parent_id', [$first, $second, $third]), array_keys($study['outcomes']));
        $this->assertSame($study['outcomes'], $study['review_outcomes']);

        $word = (int) wp_get_post_parent_id($second);
        $item = ['target' => 1, 'ids' => [$word]];
        $board = ['items' => ['starred' => $item, 'least_recent' => $item + ['focus' => 'mastered']]];
        $daily = ll_tools_wordset_level_daily_result($this->wordset, $day->format('Y-m-d'), $board,
            [$word => ['due' => false]], [], [$word => true], $study['outcomes'], [], $study['studied'],
            review_outcomes: $study['review_outcomes'], orthography: $goal);
        $this->assertSame(['orthography', 'starred', 'least_recent'], array_column($daily['goals'], 'reason'));
        $this->assertSame([3, 1, 1], array_column($daily['goals'], 'done'));
    }

    public function test_review_item_includes_its_linked_vocabulary_image_when_available(): void {
        $pictured = $this->recording(['recording_text' => true]);
        $without_picture = $this->recording(['recording_text' => true]);
        $word_id = (int) wp_get_post_parent_id($pictured);
        $word_image = self::factory()->post->create([
            'post_type' => 'word_images', 'post_status' => 'publish', 'post_title' => 'Market Scene',
        ]);
        $attachment = self::factory()->attachment->create_upload_object(DIR_TESTDATA . '/images/test-image-1-100x100.jpg');
        set_post_thumbnail($word_image, $attachment);
        update_post_meta($word_id, '_ll_autopicked_image_id', $word_image);
        update_post_meta($attachment, '_wp_attachment_image_alt', 'Apples &amp; pears');

        $loaded = $this->request();
        $this->assertSame($pictured, $loaded['item']['id']);
        $expected_url = ll_tools_get_effective_word_image_data_for_word($word_id, 'medium')['url'];
        $this->assertNotSame('', $expected_url);
        $this->assertSame($expected_url, $loaded['item']['image_url']);
        $this->assertSame('Apples & pears', $loaded['item']['image_alt']);

        $skipped = $this->request('skip', $loaded['item']);
        $this->assertSame($without_picture, $skipped['item']['id']);
        $this->assertArrayNotHasKey('image_url', $skipped['item']);
        $this->assertArrayNotHasKey('image_alt', $skipped['item']);

        $approved = $this->request('approve', $skipped['item']);
        $this->assertSame($pictured, $approved['item']['id']);
        $this->assertSame($expected_url, $approved['item']['image_url']);
    }

    public function test_mutations_recheck_scope_queue_head_revision_and_site_day(): void {
        $first = $this->recording(['recording_text' => true]);
        $second = $this->recording(['recording_text' => true]);
        $outside = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Not managed']);
        $other = $this->recording(['recording_text' => true], $outside);
        $loaded = $this->request();
        $this->assertSame($first, $loaded['item']['id']);
        $this->assertSame('edit_conflict', $this->request('approve', ['id' => $other] + $loaded['item'])->get_error_code());
        $this->assertSame('edit_conflict', $this->request('approve', ['id' => $second] + $loaded['item'])->get_error_code());
        $this->assertSame('edit_conflict', $this->request('approve', ['day' => '2020-01-01'] + $loaded['item'])->get_error_code());
        update_post_meta($first, 'recording_text', 'Another editor');
        $this->assertSame('edit_conflict', $this->request('approve', $loaded['item'])->get_error_code());
        $this->assertSame('Another editor', get_post_meta($first, 'recording_text', true));
        $this->assertSame(0, $this->request()['done']);

        $viewer = self::factory()->user->create(['role' => 'subscriber']);
        get_userdata($viewer)->add_cap('view_ll_tools');
        wp_set_current_user($viewer);
        $this->assertFalse(ll_tools_daily_transcription_can_access($viewer, $this->wordset));
        $this->assertSame('forbidden', ll_tools_daily_transcription_request($viewer, ['wordset_id' => $this->wordset])->get_error_code());
    }

    public function test_receipt_failure_rolls_back_audio_edit_and_practice_answer(): void {
        $recording = $this->recording(['recording_text' => true]);
        $loaded = $this->request();
        $this->assertSame($recording, $loaded['item']['id']);
        $fail = static fn($check, $user_id, $meta_key) => $meta_key === ll_tools_daily_transcription_meta_key() ? false : $check;
        add_filter('update_user_metadata', $fail, 10, 3);
        try {
            $error = $this->request('approve', $loaded['item'], 'Would not save');
            $this->assertWPError($error);
            $this->assertSame('ll_daily_transcription_save_failed', $error->get_error_code());
            $this->assertSame('receipt', $error->get_error_data()['stage']);
        } finally {
            remove_filter('update_user_metadata', $fail, 10);
        }
        $this->assertSame('Rast?', get_post_meta($recording, 'recording_text', true));
        $this->assertTrue(ll_tools_ipa_keyboard_recording_field_needs_review($recording, 'recording_text'));
        $this->assertSame($loaded, $this->request());
        $study = ll_tools_wordset_level_daily_study($this->manager, $this->wordset, ll_tools_wordset_level_day_start($this->now));
        $this->assertSame([], $study['outcomes']);
    }

    public function test_an_approval_receipt_survives_a_temporary_failure_loading_the_next_recording(): void {
        $first = $this->recording(['recording_text' => true]);
        $second = $this->recording(['recording_text' => true]);
        $loaded = $this->request();
        $this->assertSame($first, $loaded['item']['id']);
        $fail_next_read = static function ($check, $id, $key) use ($second) {
            global $wpdb;
            if ((int) $id === $second && $key === 'll_auto_transcription_review_fields') {
                $wpdb->last_error = 'Temporary next recording read failure';
                return [[]];
            }
            return $check;
        };
        add_filter('get_post_metadata', $fail_next_read, 10, 3);
        try {
            $approved = $this->request('approve', $loaded['item']);
            $this->assertSame($first, $approved['undo']['recording_id']);
            $this->assertSame(['day' => $loaded['day'], 'target' => 2, 'done' => 1,
                'item' => null, 'load_pending' => true], array_diff_key($approved, ['undo' => true]));
            $this->assertSame($approved, $this->request('approve', $loaded['item']));
        } finally {
            remove_filter('get_post_metadata', $fail_next_read, 10);
        }
        $resumed = $this->request();
        $this->assertSame(1, $resumed['done']);
        $this->assertSame($second, $resumed['item']['id']);
        $this->assertFalse(ll_tools_ipa_keyboard_recording_field_needs_review($first, 'recording_text'));
        $study = ll_tools_wordset_level_daily_study($this->manager, $this->wordset, ll_tools_wordset_level_day_start($this->now));
        $this->assertSame([wp_get_post_parent_id($first)], array_keys($study['outcomes']));
    }

    public function test_edit_and_undo_schedule_validation_without_loading_the_recording_corpus(): void {
        $recording = $this->recording(['recording_text' => true, 'recording_ipa' => true]);
        $draft = 'Rast? \\ original';
        $edited = "Mıcê d'êno.";
        update_post_meta($recording, 'recording_text', wp_slash($draft));
        $item = $this->request()['item'];
        $this->assertSame($draft, $item['text']);
        ll_tools_ipa_keyboard_clear_scheduled_recording_validation($recording);

        $corpus_queries = 0;
        $observe = static function (WP_Query $query) use (&$corpus_queries): void {
            if (array_intersect(['words', 'word_audio'], (array) $query->get('post_type'))
                && ((int) $query->get('posts_per_page') === -1 || $query->get('nopaging'))) {
                ++$corpus_queries;
            }
        };
        add_action('pre_get_posts', $observe);
        try {
            $approved = $this->request('approve', $item, $edited);
            $this->assertIsArray($approved);
            $this->assertSame(1, $approved['done']);
            $this->assertSame($edited, get_post_meta($recording, 'recording_text', true));
            $this->assertFalse(ll_tools_ipa_keyboard_recording_field_needs_review($recording, 'recording_text'));
            $this->assertSame(0, $corpus_queries);
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_KEYBOARD_VALIDATION_HOOK, [$recording]));
            ll_tools_ipa_keyboard_clear_scheduled_recording_validation($recording);

            $reopened = $this->request('undo', $approved['undo']);
            $this->assertIsArray($reopened);
            $this->assertSame(0, $reopened['done']);
            $this->assertSame($draft, $reopened['item']['text']);
            $this->assertSame($draft, get_post_meta($recording, 'recording_text', true));
            $this->assertTrue(ll_tools_ipa_keyboard_recording_field_needs_review($recording, 'recording_text'));
            $this->assertTrue(ll_tools_ipa_keyboard_recording_field_needs_review($recording, 'recording_ipa'));
            $this->assertSame('ɾast', get_post_meta($recording, 'recording_ipa', true));
            $this->assertSame('Check saved pronunciation', get_post_meta($recording, 'll_auto_transcription_review_note', true));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_KEYBOARD_VALIDATION_HOOK, [$recording]));
            $this->assertSame(0, $corpus_queries);
        } finally {
            remove_action('pre_get_posts', $observe);
        }
    }

    public function test_undo_reopens_the_last_approval_and_restores_only_its_text_and_credit(): void {
        global $wpdb;
        $first = $this->recording(['recording_text' => true]);
        $word = (int) wp_get_post_parent_id($first);
        $second = $this->recording(['recording_text' => true, 'recording_ipa' => true], word: $word);
        $draft = 'Rast? \\ original';
        update_post_meta($second, 'recording_text', wp_slash($draft));
        $this->assertSame($draft, get_post_meta($second, 'recording_text', true));
        $tables = ll_tools_user_progress_table_names();
        $study_ids = fn() => $wpdb->get_col($wpdb->prepare(
            "SELECT event_uuid FROM {$tables['events']} WHERE user_id = %d AND word_id = %d ORDER BY id", $this->manager, $word));

        $first_approved = $this->request('approve', $this->request()['item']);
        $first_progress = ll_tools_daily_transcription_progress_row($this->manager, $word);
        $first_events = $study_ids();
        $this->assertCount(1, $first_events);
        $this->assertSame($first, $first_approved['undo']['recording_id']);
        $this->assertSame($second, $first_approved['item']['id']);
        $second_approved = $this->request('approve', $first_approved['item'], 'An incorrect edit');
        $this->assertSame($second, $second_approved['undo']['recording_id']);
        $this->assertCount(2, $study_ids());
        $this->assertNull($second_approved['item']);
        $this->assertSame(2, $second_approved['done']);
        $this->assertSame('edit_conflict', $this->request('undo', $first_approved['undo'])->get_error_code());

        $undo = $second_approved['undo'] + ['day' => $second_approved['day']];
        $reopened = $this->request('undo', $undo);
        $this->assertIsArray($reopened);
        $this->assertSame($reopened, $this->request('undo', $undo));
        $this->assertSame($first_approved['undo'], $reopened['undo']);
        $this->assertSame(1, $reopened['done']);
        $this->assertSame($second, $reopened['item']['id']);
        $this->assertSame($draft, $reopened['item']['text']);
        $this->assertTrue(ll_tools_ipa_keyboard_recording_field_needs_review($second, 'recording_text'));
        $this->assertTrue(ll_tools_ipa_keyboard_recording_field_needs_review($second, 'recording_ipa'));
        $this->assertFalse(ll_tools_ipa_keyboard_recording_field_needs_review($first, 'recording_text'));
        $this->assertSame($first_events, $study_ids());
        $this->assertSame($first_progress, ll_tools_daily_transcription_progress_row($this->manager, $word));
        $this->assertSame('edit_conflict', $this->request('approve', $first_approved['item'], 'An incorrect edit')->get_error_code());

        $corrected = $this->request('approve', $reopened['item'], 'A corrected edit');
        $this->assertSame(2, $corrected['done']);
        $this->assertSame('A corrected edit', get_post_meta($second, 'recording_text', true));
        $this->assertCount(2, $study_ids());
        $this->assertNotSame($undo['revision'], $corrected['undo']['revision']);
        $this->assertSame('edit_conflict', $this->request('undo', $undo)->get_error_code());
    }

    public function test_undo_does_not_overwrite_a_later_recording_edit(): void {
        $id = $this->recording(['recording_text' => true]);
        $approved = $this->request('approve', $this->request()['item']);
        update_post_meta($id, 'recording_text', 'A later edit');
        $this->assertSame('edit_conflict', $this->request('undo', $approved['undo'])->get_error_code());
        $this->assertSame('A later edit', get_post_meta($id, 'recording_text', true));
        $this->assertFalse(ll_tools_ipa_keyboard_recording_field_needs_review($id, 'recording_text'));
        $loaded = $this->request();
        $this->assertSame(1, $loaded['done']);
        $this->assertArrayNotHasKey('undo', $loaded);
    }

    public function test_undo_does_not_revert_later_study_for_that_word(): void {
        $id = $this->recording(['recording_text' => true]);
        $word = (int) wp_get_post_parent_id($id);
        $approved = $this->request('approve', $this->request()['item']);
        $stats = ll_tools_process_progress_events_batch($this->manager, [[
            'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'mode' => 'practice',
            'word_id' => $word, 'wordset_id' => $this->wordset, 'is_correct' => true,
        ]]);
        $this->assertSame(1, $stats['processed']);
        $progress = ll_tools_daily_transcription_progress_row($this->manager, $word);
        $this->assertSame('edit_conflict', $this->request('undo', $approved['undo'])->get_error_code());
        $this->assertSame($progress, ll_tools_daily_transcription_progress_row($this->manager, $word));
        $this->assertFalse(ll_tools_ipa_keyboard_recording_field_needs_review($id, 'recording_text'));
        $this->assertArrayNotHasKey('undo', $this->request());
    }

    public function test_goal_stages_only_under_the_planner_lock_and_caps_at_fifty(): void {
        $first = $this->recording(['recording_text' => true]);
        $word = (int) wp_get_post_parent_id($first);
        for ($index = 0; $index < 50; ++$index) {
            $this->recording(['recording_text' => true], word: $word);
        }
        $day = ll_tools_wordset_level_day_start($this->now)->format('Y-m-d');
        $recheck = ll_tools_daily_transcription_goal($this->manager, $this->wordset, $day, false);
        $this->assertSame('ll_level_daily_board_recheck', $recheck->get_error_code());
        $this->assertSame('', get_user_meta($this->manager, ll_tools_daily_transcription_meta_key(), true));
        $this->assertSame(50, $this->request()['target']);
        $goal = ll_tools_daily_transcription_goal($this->manager, $this->wordset, $day, false);
        $this->assertSame(50, $goal['count']);
        $this->assertContains(ll_tools_daily_transcription_meta_key(), ll_tools_privacy_local_erasure_meta_keys());
        $export = ll_tools_privacy_export_study_settings(get_userdata($this->manager)->user_email);
        $this->assertContains('ll-tools-daily-transcriptions-' . $this->manager, array_column($export['data'], 'item_id'));
    }

    public function test_staff_get_independent_goals_in_each_managed_wordset_without_study_history(): void {
        $other = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Another managed set']);
        $admin = self::factory()->user->create(['role' => 'administrator']);
        ll_tools_set_wordset_manager_user_ids($other, [$this->manager], $admin);
        foreach ([$this->wordset, $other] as $set) {
            $first = $this->recording(['recording_text' => true], $set);
            $word = (int) wp_get_post_parent_id($first);
            for ($index = 1; $index <= 50; ++$index) {
                $this->recording(['recording_text' => true], $set, $word);
            }
        }
        foreach ([$admin, $this->manager] as $uid) {
            wp_set_current_user($uid);
            foreach ([$this->wordset, $other] as $set) {
                $plan = ll_tools_wordset_level_daily_plan($uid, $set, [], [], [], $this->now);
                $this->assertIsArray($plan);
                $this->assertSame(['orthography'], array_column($plan['goals'], 'reason'));
                $this->assertSame(50, $plan['goals'][0]['target']);
            }
        }
        $this->assertSame(1, $this->request('approve', $this->request()['item'])['done']);
        $flat = ll_tools_daily_transcription_request($this->manager, ['wordset_id' => $other, 'operation' => 'summary'], $this->now);
        $this->assertSame(0, $flat['review']['goals'][0]['done']);
        $this->assertSame(50, $flat['review']['goals'][0]['count']);
        $this->assertSame(1, $this->request('summary')['review']['goals'][0]['done']);
    }

    public function test_flat_course_summary_stays_scoped_and_handles_same_day_additions_without_losing_skips(): void {
        $admin = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin);
        $unassigned = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Unassigned set']);
        ll_tools_set_wordset_manager_user_ids($unassigned, [$admin], $admin);
        wp_set_current_user($this->manager);
        $this->recording(['recording_text' => true], $unassigned);
        $denied = ['wordset_id' => $unassigned, 'operation' => 'summary'];
        $this->assertWPError(ll_tools_daily_transcription_request($this->manager, $denied, $this->now));
        $learner = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($learner);
        $this->assertWPError(ll_tools_daily_transcription_request($learner, ['wordset_id' => $this->wordset, 'operation' => 'summary'], $this->now));
        wp_set_current_user($this->manager);

        $older = $this->recording(['recording_ipa' => true]);
        $empty = $this->request('summary');
        $this->assertSame([], $empty['review']['goals']);
        $this->assertGreaterThan(0, $empty['next_reset_in']);
        $one = $this->recording(['recording_text' => true]);
        $two = $this->recording(['recording_text' => true]);
        $three = $this->recording(['recording_text' => true]);
        $day = $empty['review']['day'];
        $recheck = ll_tools_daily_transcription_goal($this->manager, $this->wordset, $day, false);
        $this->assertSame('ll_level_daily_board_recheck', $recheck->get_error_code());
        $summary = $this->request('summary');
        $this->assertSame(3, $summary['review']['goals'][0]['target']);
        $this->assertArrayNotHasKey('item', $summary);
        $this->assertSame('', get_user_meta($this->manager, ll_tools_wordset_level_daily_meta_key(), true));
        $first = $this->request()['item'];
        $this->assertSame($one, $first['id']);
        $second = $this->request('skip', $first)['item'];
        $this->assertSame($two, $second['id']);
        $third = $this->request('approve', $second)['item'];
        $this->assertSame($three, $third['id']);
        update_post_meta($older, 'll_auto_transcription_review_fields', ['recording_text' => true]);
        $goal = $this->request('summary')['review']['goals'][0];
        $this->assertSame(4, $goal['target']);
        $this->assertSame(1, $goal['done']);
        $this->assertSame($third, $this->request()['item']);
        $late = $this->request('approve', $third)['item'];
        $this->assertSame($older, $late['id']);
        $last = $this->request('approve', $late)['item'];
        $this->assertSame($one, $last['id']);
        $this->assertSame(4, $this->request('approve', $last)['done']);
        $this->recording(['recording_text' => true]);
        $finished = $this->request('summary')['review']['goals'][0];
        $this->assertSame(0, $finished['count']);
        $this->assertTrue($finished['undo_available']);
        $tomorrow = $this->request('summary', now: $this->now + DAY_IN_SECONDS)['review']['goals'][0];
        $this->assertSame(1, $tomorrow['count']);
        $this->assertSame(0, $tomorrow['done']);
    }

    public function test_summary_closes_an_exhausted_queue_after_another_editor_finishes_it(): void {
        $this->recording(['recording_text' => true]);
        $second = $this->recording(['recording_text' => true]);
        $first = $this->request()['item'];
        $this->assertSame(1, $this->request('approve', $first)['done']);
        ll_tools_ipa_keyboard_set_recording_review_state($second, false, 'recording_text');

        $day = ll_tools_wordset_level_day_start($this->now)->format('Y-m-d');
        $recheck = ll_tools_daily_transcription_goal($this->manager, $this->wordset, $day, false);
        $this->assertSame('ll_level_daily_board_recheck', $recheck->get_error_code());
        $goal = ll_tools_daily_transcription_goal($this->manager, $this->wordset, $day);
        $this->assertSame(['reason' => 'orthography', 'mode' => 'orthography', 'target' => 1, 'done' => 1, 'count' => 0,
            'undo_available' => true], $goal);
        $this->assertNull($this->request()['item']);
    }
}
