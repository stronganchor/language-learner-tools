<?php
declare(strict_types=1);

final class VoiceReviewArchiveTest extends LL_Tools_TestCase
{
    private int $admin;
    private int $speaker;
    private int $word;
    private int $audio;
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        ll_tools_register_or_refresh_audio_recorder_role();
        $this->admin = self::factory()->user->create(['role' => 'administrator']);
        $this->speaker = self::factory()->user->create(['role' => 'audio_recorder']);
        wp_set_current_user($this->admin);
        $this->word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        $this->audio = self::factory()->post->create([
            'post_type' => 'word_audio', 'post_parent' => $this->word, 'post_status' => 'publish',
            'post_author' => $this->speaker,
        ]);
        foreach (['audio_file_path', LL_TOOLS_ORIGINAL_AUDIO_FILE_PATH_META_KEY] as $key) {
            $upload = wp_upload_bits('voice-archive-' . wp_generate_uuid4() . '.wav', null, 'audio');
            $this->assertEmpty($upload['error']);
            $path = wp_normalize_path($upload['file']);
            $this->files[] = $path;
            update_post_meta($this->audio, $key, substr($path, strlen(wp_normalize_path(untrailingslashit(ABSPATH)))));
        }
        wp_update_post(['ID' => $this->word, 'post_status' => 'publish']);
        update_post_meta($this->word, 'word_audio_file', get_post_meta($this->audio, 'audio_file_path', true));
        wp_set_current_user($this->speaker);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) { wp_delete_file($file); }
        }
        parent::tearDown();
    }

    private function archive(): string
    {
        $this->assertTrue(ll_tools_recording_write_run($this->audio, fn() => ll_voice_review_archive($this->audio)));
        return get_post_meta($this->audio, '_ll_voice_archive', true)['token'];
    }

    public function test_archived_files_survive_cleanup_and_only_admin_can_restore_original_state(): void
    {
        $type = self::factory()->term->create(['taxonomy' => 'recording_type']);
        wp_set_object_terms($this->audio, [$type], 'recording_type');
        $this->assertSame('publish', get_post_status($this->word));
        $token = $this->archive();
        $this->assertSame('ll_voice_archive', get_post_type($this->audio));
        $this->assertSame('ll_archived', get_post_status($this->audio));
        $this->assertSame('draft', get_post_status($this->word));
        $this->assertSame('', get_post_meta($this->word, 'word_audio_file', true));
        $this->assertWPError(ll_voice_archive_change($this->audio, $token, 'restore', false, true));
        $this->assertWPError(ll_voice_archive_change($this->audio, $token, 'delete', true, false));
        wp_set_current_user($this->admin);
        $refs = ll_tools_orphan_media_get_current_audio_reference_map();
        foreach ($this->files as $file) {
            $rel = ll_tools_orphan_media_relative_upload_path_from_absolute($file);
            $this->assertArrayHasKey($rel, $refs);
            $this->assertFalse(ll_tools_orphan_media_delete_item(['kind' => 'audio', 'rel_path' => $rel]));
            $this->assertTrue(apply_filters('ll_audio_processor_delete_file_result', null, $file, []));
            $this->assertFileExists($file);
        }
        $this->assertContains($this->audio, array_map('intval', wp_list_pluck(ll_voice_archive_rows(false, 1), 'ID')));
        $this->assertSame('restored', ll_voice_archive_change($this->audio, $token, 'restore', false, true));
        $this->assertSame('word_audio', get_post_type($this->audio));
        $this->assertSame('publish', get_post_status($this->audio));
        $this->assertSame('publish', get_post_status($this->word));
        $this->assertSame([$type], wp_get_post_terms($this->audio, 'recording_type', ['fields' => 'ids']));
        $this->assertWPError(ll_voice_archive_change($this->audio, $token, 'delete', true, false));
    }

    public function test_admin_deletion_requires_fresh_confirmation_and_preserves_shared_file_and_sibling(): void
    {
        $sibling = self::factory()->post->create([
            'post_type' => 'word_audio', 'post_parent' => $this->word, 'post_status' => 'publish',
        ]);
        $original = ll_tools_get_audio_original_file_path($this->audio);
        update_post_meta($sibling, 'audio_file_path', site_url($original) . '?v=3');
        $token = $this->archive();
        $this->assertSame('publish', get_post_status($this->word));
        $this->assertSame('', get_post_meta($this->word, 'word_audio_file', true));
        wp_set_current_user($this->admin);
        $this->assertWPError(ll_voice_archive_change($this->audio, $token, 'delete', false, false));
        $this->assertWPError(ll_voice_archive_change($this->audio, 'older-token', 'delete', true, false));
        $this->assertFileExists($this->files[0]);
        $this->assertSame('retained', ll_voice_archive_change($this->audio, $token, 'delete', true, false));
        $this->assertNull(get_post($this->audio));
        $this->assertSame('publish', get_post_status($sibling));
        $this->assertFileDoesNotExist($this->files[0]);
        $this->assertFileExists($this->files[1]);
    }

    public function test_notes_are_escaped_and_only_an_admin_can_resolve_the_displayed_version(): void
    {
        $key = '_ll_voice_note_' . $this->speaker;
        $note = 'Check <recording>';
        update_post_meta($this->word, $key, $note);
        $token = hash('sha256', $note);
        $this->assertFalse(ll_voice_archive_resolve_note($this->word, $this->speaker, $token));
        wp_set_current_user($this->admin);
        $rows = ll_voice_archive_rows(true, 1);
        $this->assertSame($this->word, (int) $rows[0]['word_id']);
        ob_start();
        ll_voice_archive_render_item($rows[0], true, 1);
        $html = ob_get_clean();
        $this->assertStringContainsString('Check &lt;recording&gt;', $html);
        update_post_meta($this->word, $key, 'New note');
        $this->assertFalse(ll_voice_archive_resolve_note($this->word, $this->speaker, $token));
        $this->assertTrue(ll_voice_archive_resolve_note($this->word, $this->speaker, hash('sha256', 'New note')));
        $this->assertFalse(metadata_exists('post', $this->word, $key));
    }
}
