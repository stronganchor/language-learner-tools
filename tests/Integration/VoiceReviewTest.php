<?php
declare(strict_types=1);

final class VoiceReviewTest extends LL_Tools_TestCase
{
    private int $speaker;
    private int $staff;
    private int $set;
    private int $word;
    private int $mine;
    private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        ll_tools_register_or_refresh_audio_recorder_role();
        $this->speaker = self::factory()->user->create(['role' => 'audio_recorder']);
        $this->staff = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($this->staff);
        $this->set = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_user_meta($this->speaker, 'll_recording_config', ['wordset' => get_term($this->set)->slug]);
        $this->word = $this->makeWord();
        $this->mine = $this->clip($this->word, $this->speaker);
        $this->other = $this->clip($this->word, $this->staff);
        wp_set_current_user($this->speaker);
    }

    private function makeWord(): int
    {
        $id = self::factory()->post->create(['post_type' => 'words', 'post_title' => 'Çem',
            'post_status' => 'draft', 'post_author' => $this->staff]);
        wp_set_object_terms($id, [$this->set], 'wordset');
        return $id;
    }

    private function clip(int $word, int $speaker): int
    {
        $id = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'draft',
            'post_author' => $speaker === $this->staff ? $this->speaker : $this->staff, 'post_parent' => $word]);
        update_post_meta($id, 'speaker_user_id', $speaker);
        update_post_meta($id, 'audio_file_path', '/wp-content/uploads/voice-' . $id . '.wav');
        update_post_meta($id, 'recording_text', 'Test');
        update_post_meta($id, 'recording_translation', 'Deneme');
        update_post_meta($id, 'recording_ipa', 'hidden pronunciation');
        update_post_meta($id, '_ll_needs_audio_processing', '1');
        return $id;
    }

    private function page(array $args = [])
    {
        return ll_voice_review_request($args + ['op' => 'get', 'wordset_id' => $this->set]);
    }

    private function change(string $op, array $word, array $patch = [], int $recording = 0)
    {
        return $this->page(['op' => $op, 'word_id' => $word['id'], 'revision' => $word['revision'],
            'changes' => wp_json_encode($patch), 'recording_id' => $recording]);
    }

    public function test_one_word_per_step_effective_speaker_only_and_approval_survives_revisit(): void
    {
        $oldest = $this->makeWord();
        $one = $this->clip($oldest, $this->speaker);
        $two = $this->clip($oldest, $this->speaker);
        $this->clip($oldest, $this->staff);
        // The newest parent has both the oldest and newest of this speaker's takes.
        update_post_meta($this->other, 'recording_date', '2019-04-01 00:00:00');
        update_post_meta($this->mine, 'recording_date', '2021-04-01 00:00:00');
        update_post_meta($one, 'recording_date', '2022-04-01 00:00:00');
        update_post_meta($two, 'recording_date', '2020-04-01 00:00:00');
        $first = $this->page();
        $this->assertSame(2, $first['total']);
        $this->assertSame(2, $first['remaining']);
        $this->assertSame($oldest, $first['word']['id']);
        $this->assertSame([$one, $two], array_column($first['word']['recordings'], 'id'));
        $this->assertStringNotContainsString('hidden pronunciation', wp_json_encode($first));
        $this->assertStringNotContainsString('recording_ipa', wp_json_encode($first));
        $this->assertSame('Deneme', $first['word']['recordings'][0]['translation']);
        $this->assertSame($this->word, $this->page(['after' => $first['cursor']])['word']['id']);
        $this->assertSame($this->word, $this->page(['before_id' => $oldest])['word']['id']);

        $approved = $this->change('approve', $first['word']);
        $this->assertIsArray($approved);
        $this->assertTrue($approved['word']['approved']);
        $this->assertSame(1, $approved['remaining']);
        $this->assertSame('draft', get_post_status($one));
        $this->assertSame('1', get_post_meta($one, '_ll_needs_audio_processing', true));
        $this->assertSame($this->word, $this->page()['word']['id']);
        $previous = $this->page(['word_id' => $oldest]);
        $this->assertTrue($previous['word']['approved']);
        $this->assertSame($first['cursor'], $previous['cursor']);
        $this->assertSame($oldest, $this->page(['mode' => 'all'])['word']['id']);
        $this->clip($oldest, $this->speaker);
        $this->assertSame(2, $this->page()['remaining']);
    }

    public function test_tied_recording_times_and_missing_dates_page_once_in_stable_order(): void
    {
        $last = $this->makeWord();
        $middle = $this->makeWord();
        $lastClip = $this->clip($last, $this->speaker);
        $middleClip = $this->clip($middle, $this->speaker);
        wp_update_post(['ID' => $this->mine, 'edit_date' => true, 'post_date' => '2021-03-02 13:00:00']);
        $this->assertSame('2021-03-02 13:00:00', get_post($this->mine)->post_date);
        update_post_meta($lastClip, 'recording_date', '2021-03-02 13:00:01');
        update_post_meta($middleClip, 'recording_date', '2021-03-02 13:00:00');
        add_post_meta($middleClip, 'recording_date', '2020-01-01 00:00:00');
        $after = '';
        foreach ([$this->word, $middle, $last] as $id) {
            $page = $this->page(['after' => $after]);
            $this->assertSame($id, $page['word']['id']);
            $this->assertGreaterThan(0, strcmp($page['cursor'], $after));
            $after = $page['cursor'];
        }
        $end = $this->page(['after' => $after]);
        $this->assertNull($end['word']);
        $this->assertFalse($end['has_more']);
        foreach (['123', str_repeat('0', 35), ['bad']] as $bad) {
            $this->assertSame(400, $this->page(['after' => $bad])->get_error_data()['status']);
        }
    }

    public function test_cursor_still_advances_after_archiving_the_last_take_on_a_word(): void
    {
        $middle = $this->makeWord();
        $last = $this->makeWord();
        update_post_meta($this->mine, 'recording_date', '2021-01-01 00:00:00');
        update_post_meta($this->clip($last, $this->speaker), 'recording_date', '2021-02-01 00:00:00');
        $clip = $this->clip($middle, $this->speaker);
        update_post_meta($clip, 'recording_date', strtotime('2021-01-10 UTC'));
        $page = $this->page(['after' => $this->page()['cursor']]);
        $this->assertSame($middle, $page['word']['id']);
        $this->assertNull($this->change('archive', $page['word'], [], $clip)['word']);
        $this->assertSame($last, $this->page(['after' => $page['cursor']])['word']['id']);
    }

    public function test_inline_edits_save_to_canonical_fields_and_preserve_ipa_and_staff_flags(): void
    {
        update_post_meta($this->mine, 'll_auto_transcription_review_note', 'Staff only');
        $word = $this->page()['word'];
        $this->assertSame('Çem', $word['title']);
        $this->assertStringNotContainsString('Staff only', wp_json_encode($word));
        $approved = $this->change('approve', $word);
        $note = $this->change('save', $approved['word'], ['note' => "Bak\nLütfen"]);
        $this->assertTrue($note['word']['approved']);
        $result = $this->change('save', $note['word'], [
            'title' => 'Çêm', 'translation' => 'Nehir',
            'recordings' => [['id' => $this->mine, 'text' => "Ez 'a'!", 'translation' => 'Örnek cümle.']],
        ]);
        $this->assertIsArray($result);
        $this->assertSame('Çêm', get_post_field('post_title', $this->word, 'raw'));
        $this->assertSame('Nehir', $result['word']['translation']);
        $this->assertSame("Bak\nLütfen", $result['word']['note']);
        $this->assertSame("Ez 'a'!", get_post_meta($this->mine, 'recording_text', true));
        $this->assertSame('Örnek cümle.', get_post_meta($this->mine, 'recording_translation', true));
        $this->assertSame('Test', get_post_meta($this->other, 'recording_text', true));
        $this->assertSame('hidden pronunciation', get_post_meta($this->mine, 'recording_ipa', true));
        $this->assertSame('Staff only', get_post_meta($this->mine, 'll_auto_transcription_review_note', true));
        $this->assertFalse($result['word']['approved']);
        $this->assertSame(1, $result['remaining']);
        $this->assertSame('draft', get_post_status($this->word));
    }

    public function test_read_only_speaker_can_review_and_leave_notes_but_cannot_edit_content(): void
    {
        $open = $this->page()['word'];
        $this->assertTrue($open['can_edit_text']);
        update_user_meta($this->speaker, '_ll_voice_review_text_disabled', '1');
        $word = $this->page()['word'];
        $this->assertFalse($word['can_edit_text']);
        $this->assertSame('Çem', $word['title']);
        $this->assertSame('Deneme', $word['recordings'][0]['translation']);
        $this->assertSame($open['revision'], $word['revision']);
        foreach ([
            ['title' => 'Changed'],
            ['translation' => 'Changed'],
            ['recordings' => [['id' => $this->mine, 'text' => 'Changed']]],
            ['recordings' => [['id' => $this->mine, 'translation' => 'Changed']]],
        ] as $patch) {
            $bad = $this->change('save', $open, $patch + ['note' => 'Invalid']);
            $this->assertWPError($bad);
            $this->assertSame(403, $bad->get_error_data()['status']);
            $this->assertSame($word, $this->page()['word']);
        }
        $this->assertWPError(ll_voice_review_save($open, ['title' => 'Changed']));
        $approved = $this->change('approve', $open)['word'];
        $this->assertTrue($approved['approved']);
        $result = $this->change('save', $approved, ['note' => 'Eksik'])['word'];
        $this->assertSame('Eksik', $result['note']);
        $this->assertTrue($result['approved']);
        $this->assertFalse($result['can_edit_text']);
        $this->assertNull($this->change('archive', $result, [], $this->mine)['word']);
        $this->assertSame('ll_voice_archive', get_post_type($this->mine));
        $this->assertSame('word_audio', get_post_type($this->other));
    }

    public function test_only_an_admin_can_change_text_editing_for_one_profile(): void
    {
        $saved_post = $_POST;
        $key = 'll_voice_review_settings_nonce';
        $action = 'll_voice_review_settings_' . $this->speaker;
        try {
            wp_set_current_user($this->staff);
            ob_start();
            ll_audio_recorder_profile_fields(get_userdata($this->speaker));
            $html = ob_get_clean();
            $this->assertStringContainsString('id="ll_voice_review_allow_text"', $html);
            $this->assertStringContainsString('name="' . $key . '"', $html);
            $_POST = ['ll_voice_review_allow_text' => '0', $key => wp_create_nonce($action)];
            ll_save_audio_recorder_profile_fields($this->speaker);
            $this->assertFalse(ll_voice_review_can_edit_text($this->speaker));
            $this->assertTrue(ll_voice_review_can_edit_text($this->staff));
            ll_set_user_recording_config($this->speaker, ['wordset' => get_term($this->set)->slug]);
            wp_set_current_user($this->speaker);
            $_POST = ['ll_voice_review_allow_text' => '1', $key => wp_create_nonce($action)];
            ll_save_audio_recorder_profile_fields($this->speaker);
            $this->assertFalse(ll_voice_review_can_edit_text($this->speaker));
            wp_set_current_user($this->staff);
            $_POST[$key] = wp_create_nonce('ll_voice_review_settings_' . $this->staff);
            ll_save_audio_recorder_profile_fields($this->speaker);
            $this->assertFalse(ll_voice_review_can_edit_text($this->speaker));
            $_POST[$key] = wp_create_nonce($action);
            ll_save_audio_recorder_profile_fields($this->speaker);
            wp_set_current_user($this->speaker);
            $word = $this->page()['word'];
            $this->assertTrue($word['can_edit_text']);
            $this->assertSame('Nehir', $this->change('save', $word, ['translation' => 'Nehir'])['word']['translation']);
        } finally {
            $_POST = $saved_post;
        }
    }

    public function test_invalid_or_foreign_patch_rejected_before_any_write_and_stale_revision_fails(): void
    {
        $word = $this->page()['word'];
        foreach ([['id' => $this->other, 'text' => 'Bad'], ['id' => $this->mine, 'recording_ipa' => 'Bad']] as $clip) {
            $bad = $this->change('save', $word, ['title' => 'Bad', 'recordings' => [$clip]]);
            $this->assertWPError($bad);
            $this->assertSame(400, $bad->get_error_data()['status']);
            $this->assertSame('Çem', get_post_field('post_title', $this->word, 'raw'));
        }
        $this->assertWPError($this->change('archive', $word, [], $this->other));
        $this->assertWPError($this->change('replace', $word, [], $this->other));
        update_post_meta($this->mine, 'recording_text', 'Newer');
        $this->assertSame(409, $this->change('approve', $word)->get_error_data()['status']);
        $this->assertWPError($this->change('archive', $word, [], $this->mine));
        $this->assertSame('word_audio', get_post_type($this->mine));
        $this->assertSame('word_audio', get_post_type($this->other));
    }

    public function test_archive_last_take_leaves_note_and_sibling_intact(): void
    {
        $word = $this->change('save', $this->page()['word'], ['note' => 'Check'])['word'];
        $result = $this->change('archive', $word, [], $this->mine);
        $this->assertIsArray($result);
        $this->assertNull($result['word']);
        $this->assertSame(0, $result['total']);
        $this->assertSame('ll_voice_archive', get_post_type($this->mine));
        $this->assertSame('word_audio', get_post_type($this->other));
        $this->assertSame('Check', get_post_meta($this->word, '_ll_voice_note_' . $this->speaker, true));
        $this->assertWPError($this->change('archive', $word, [], $this->mine));
    }

    public function test_recorder_header_scope_unassigned_public_only_and_no_learner_access(): void
    {
        $this->assertSame([$this->set], array_column(ll_voice_review_header_sets(), 'id'));
        $this->assertStringContainsString('data-ll-voice-review', ll_voice_review_button());
        wp_set_current_user($this->staff);
        $another = self::factory()->term->create(['taxonomy' => 'wordset']);
        wp_set_current_user($this->speaker);
        $this->assertWPError($this->page(['wordset_id' => $another]));
        update_user_meta($this->speaker, 'll_recording_config', ['wordset' => 'retired-slug']);
        $this->assertSame([$this->set], array_column(ll_voice_review_header_sets(), 'id'));
        update_term_meta($this->set, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $this->assertWPError($this->page());
        $this->assertSame([], ll_voice_review_header_sets());
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->assertSame([], ll_voice_review_header_sets());
        $this->assertWPError($this->page());
        wp_set_current_user(0);
        $this->assertWPError($this->page());
        $this->assertFalse(has_action('wp_ajax_nopriv_ll_voice_review'));
    }

    public function test_hidden_categories_do_not_leak_into_the_queue_or_its_counts(): void
    {
        $private = self::factory()->term->create(['taxonomy' => 'word-category']);
        update_term_meta($private, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        wp_set_object_terms($this->word, [$private], 'word-category');
        $result = $this->page();
        $this->assertSame(0, $result['total']);
        $this->assertSame(0, $result['remaining']);
        $this->assertNull($result['word']);
        $this->assertNull($this->page(['word_id' => $this->word])['word']);
        $visible = self::factory()->term->create(['taxonomy' => 'word-category']);
        wp_set_object_terms($this->word, [$visible], 'word-category', true);
        $this->assertSame($this->word, $this->page()['word']['id']);
    }

    public function test_review_uses_short_labels_and_preserves_recorder_instructions(): void
    {
        $type = get_term_by('slug', 'isolation', 'recording_type');
        $id = $type ? $type->term_id : self::factory()->term->create([
            'taxonomy' => 'recording_type', 'name' => 'Isolation', 'slug' => 'isolation',
        ]);
        update_term_meta($id, 'term_translation', 'Record this word by itself.');
        wp_set_object_terms($this->mine, [$id], 'recording_type');
        $this->assertSame('Word alone', $this->page()['word']['recordings'][0]['type']);
        $history = ll_tools_recording_history_item($this->mine, $this->set);
        $this->assertSame('Record this word by itself.', $history['recording_type']);
    }
}
