<?php
declare(strict_types=1);

final class VoiceReviewReplaceTest extends LL_Tools_TestCase
{
    private int $speaker;
    private int $staff;
    private int $wordset;
    private int $word;
    private int $source;
    private array $original;
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        ll_tools_register_or_refresh_audio_recorder_role();
        $this->speaker = self::factory()->user->create(['role' => 'audio_recorder']);
        $staff = self::factory()->user->create_and_get(['role' => 'administrator']);
        $staff->add_cap('view_ll_tools');
        $this->staff = $staff->ID;
        wp_set_current_user($this->staff);
        $this->wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($this->wordset, LL_TOOLS_WORDSET_KEEP_ORIGINAL_AUDIO_META_KEY, '1');
        update_user_meta($this->speaker, 'll_recording_config', [
            'wordset' => get_term($this->wordset, 'wordset')->slug,
            'auto_process_recordings' => '1',
        ]);
        $this->word = self::factory()->post->create([
            'post_type' => 'words', 'post_title' => 'New voice', 'post_status' => 'draft',
        ]);
        wp_set_object_terms($this->word, [$this->wordset], 'wordset');
        $this->source = self::factory()->post->create([
            'post_type' => 'word_audio', 'post_status' => 'publish',
            'post_parent' => $this->word, 'post_author' => $this->staff,
        ]);
        $this->original = $this->upload(12);
        update_post_meta($this->source, 'audio_file_path', $this->original['relative_path']);
        update_post_meta($this->source, 'speaker_user_id', $this->speaker);
        update_post_meta($this->source, 'recording_text', wp_slash("Çê 'x' \\ y"));
        update_post_meta($this->source, 'recording_translation', 'Örnek');
        update_post_meta($this->source, 'recording_ipa', 'old IPA');
        wp_set_object_terms($this->source, ['review-phrase', 'review-example'], 'recording_type');
        wp_set_current_user($this->speaker);
        add_filter('ll_tools_should_queue_recording_notification', '__return_false');
    }

    protected function tearDown(): void
    {
        remove_filter('ll_tools_should_queue_recording_notification', '__return_false');
        foreach ($this->files as $file) {
            if (is_file($file)) { wp_delete_file($file); }
        }
        parent::tearDown();
    }

    private function upload(int $sample): array
    {
        $wav = 'RIFF' . pack('V', 38) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            . 'data' . pack('Vv', 2, $sample);
        $saved = wp_upload_bits('voice-review-' . wp_generate_uuid4() . '.wav', null, $wav);
        $this->assertEmpty($saved['error']);
        $file = wp_normalize_path($saved['file']);
        $this->files[] = $file;
        return ['file_path' => $file, 'relative_path' => substr($file, strlen(wp_normalize_path(untrailingslashit(ABSPATH))))];
    }

    private function commit(array $upload)
    {
        $lease = ll_audio_processor_acquire_delete_lock($this->source);
        $this->assertTrue($lease['acquired']);
        try {
            return ll_tools_recording_write_run($this->source, fn() => ll_voice_review_commit_replacement($this->source, $upload));
        } finally {
            ll_audio_processor_release_delete_lock($lease);
        }
    }

    public function test_replacement_queues_raw_audio_for_same_speaker_and_moves_only_original_to_archive(): void
    {
        $types = wp_get_post_terms($this->source, 'recording_type', ['fields' => 'ids']);
        $upload = $this->upload(28);
        $id = $this->commit($upload);
        $this->assertNotWPError($id);
        $this->assertNotSame($this->source, $id);
        $this->assertSame('ll_voice_archive', get_post_type($this->source));
        $this->assertSame($id, get_post_meta($this->source, '_ll_voice_archive', true)['replacement']);
        $this->assertSame('old IPA', get_post_meta($this->source, 'recording_ipa', true));
        $this->assertFileExists($this->original['file_path']);
        $this->assertFileExists($upload['file_path']);
        $this->assertSame('draft', get_post_status($id));
        $this->assertSame($this->word, wp_get_post_parent_id($id));
        $this->assertSame($this->speaker, (int) get_post_field('post_author', $id));
        $this->assertSame((string) $this->speaker, get_post_meta($id, 'speaker_user_id', true));
        $this->assertSame($types, wp_get_post_terms($id, 'recording_type', ['fields' => 'ids']));
        $this->assertSame("Çê 'x' \\ y", get_post_meta($id, 'recording_text', true));
        $this->assertSame('Örnek', get_post_meta($id, 'recording_translation', true));
        $this->assertSame('', get_post_meta($id, 'recording_ipa', true));
        $this->assertSame($upload['relative_path'], get_post_meta($id, 'audio_file_path', true));
        $this->assertSame($upload['relative_path'], ll_tools_get_audio_original_file_path($id));
        $this->assertSame('.wav', get_post_meta($id, '_ll_raw_recording_format', true));
        $this->assertFalse(ll_audio_processor_delete_lock_is_active($id));
        $this->assertWPError($this->commit($upload));
        $this->assertFileExists($upload['file_path']);
        wp_set_current_user($this->staff);
        $page = ll_audio_processor_get_queue_page('queue', 1, null, '', $this->wordset);
        $this->assertSame([$id], wp_list_pluck($page['recordings'], 'id'));
    }

    public function test_no_replacement_on_upload_error_or_local_file_disguised_as_an_upload(): void
    {
        $this->assertWPError(ll_voice_review_replace($this->source, ['error' => UPLOAD_ERR_PARTIAL]));
        $this->assertWPError(ll_voice_review_replace($this->source, [
            'error' => UPLOAD_ERR_OK, 'tmp_name' => $this->original['file_path'],
            'name' => 'input.wav', 'type' => 'audio/wav', 'size' => 46,
        ]));
        $this->assertSame('word_audio', get_post_type($this->source));
        $this->assertFileExists($this->original['file_path']);
    }

    public function test_failed_metadata_write_keeps_original_and_does_not_queue_an_extra_take_on_retry(): void
    {
        $attempt = $this->upload(33);
        $block = static fn($check, $id, $key) => $key === '_ll_needs_audio_processing' ? false : $check;
        add_filter('update_post_metadata', $block, 10, 3);
        try {
            $this->assertWPError($this->commit($attempt));
        } finally {
            remove_filter('update_post_metadata', $block, 10);
        }
        $this->assertFileDoesNotExist($attempt['file_path']);
        $this->assertSame('word_audio', get_post_type($this->source));
        $this->assertSame('publish', get_post_status($this->source));
        $this->assertFileExists($this->original['file_path']);
        $this->assertSame($this->original['relative_path'], get_post_meta($this->source, 'audio_file_path', true));
        $this->assertNotWPError($this->commit($this->upload(33)));
        wp_set_current_user($this->staff);
        $this->assertSame(1, ll_audio_processor_wordset_pending_total($this->wordset));
    }

    public function test_archive_failure_rolls_back_only_the_uncommitted_draft(): void
    {
        $this->assertWPError($this->commit($this->original));
        $attempt = $this->upload(45);
        $block = static fn($check, $id, $key) => $key === '_ll_voice_archive' ? false : $check;
        add_filter('update_post_metadata', $block, 10, 3);
        try {
            $this->assertWPError($this->commit($attempt));
        } finally {
            remove_filter('update_post_metadata', $block, 10);
        }
        $this->assertFileDoesNotExist($attempt['file_path']);
        $this->assertSame('word_audio', get_post_type($this->source));
        $this->assertSame('publish', get_post_status($this->source));
        $this->assertFileExists($this->original['file_path']);
        wp_set_current_user($this->staff);
        $this->assertSame(0, ll_audio_processor_wordset_pending_total($this->wordset));
    }
}
