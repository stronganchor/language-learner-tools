<?php
declare(strict_types=1);

final class OrphanMediaAdminTest extends LL_Tools_TestCase
{
    public function test_scan_and_delete_protect_lesson_media_and_restorable_recordings(): void
    {
        $directory = wp_normalize_path(get_temp_dir() . 'll-orphan-audio-' . wp_generate_uuid4());
        $this->assertTrue(wp_mkdir_p($directory));
        $baseurl = home_url('/orphan%20test-uploads');
        $uploads = static function (array $info) use ($directory, $baseurl): array {
            $info['basedir'] = $directory;
            $info['baseurl'] = $baseurl;
            $info['error'] = false;
            return $info;
        };
        $files = ['current.mp3', 'original.wav', 'prompt voice.mp3', 'lesson video.mp4', 'attached.mp3', 'animation.webm', 'unreferenced.mp3', 'relinked.mp3'];
        add_filter('upload_dir', $uploads);
        try {
            foreach ($files as $file) {
                $this->assertNotFalse(file_put_contents($directory . '/' . $file, 'audio fixture'));
            }
            $recording = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'draft']);
            update_post_meta($recording, 'audio_file_path', '//legacy.example/orphan%20test-uploads/Current.MP3?v=3#recording');
            $this->assertTrue(ll_tools_store_original_audio_file_path($recording, $directory . '/original.wav'));
            $this->assertSame($directory . '/original.wav', ll_tools_get_audio_original_file_path($recording));
            $prompt = self::factory()->post->create(['post_type' => LL_TOOLS_PROMPT_CARD_POST_TYPE, 'post_status' => 'draft']);
            update_post_meta($prompt, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_URL_META_KEY, $baseurl . '/prompt%20voice.mp3?v=2');
            $lesson = self::factory()->post->create(['post_type' => 'll_content_lesson', 'post_status' => 'draft']);
            update_post_meta($lesson, LL_TOOLS_CONTENT_LESSON_MEDIA_URL_META, 'orphan%20test-uploads/sub/%2e%2e/lesson%20video.mp4?v=2');
            $this->assertSame('lesson video.mp4', ll_tools_orphan_media_relative_upload_path_from_audio_meta($baseurl . '/sub/../lesson%20video.mp4'));
            $this->assertSame('', ll_tools_orphan_media_relative_upload_path_from_audio_meta($baseurl . '/../unreferenced.mp3'));
            $attachment = self::factory()->post->create(['post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'audio/mpeg']);
            update_post_meta($attachment, '_wp_attached_file', '/orphan%20test-uploads/Attached.MP3');
            $animation = self::factory()->post->create(['post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/gif']);
            update_post_meta($animation, '_wp_attached_file', 'animation.gif');
            wp_update_attachment_metadata($animation, ['file' => 'animation.gif', 'animated_video' => 'animation.webm']);
            $this->assertInstanceOf(WP_Post::class, wp_trash_post($recording));

            $snapshot = ll_tools_orphan_media_get_snapshot(true);
            $keys = ll_tools_orphan_media_get_snapshot_item_map($snapshot);
            $this->assertArrayHasKey('audio:unreferenced.mp3', $keys);
            foreach (array_slice($files, 0, 6) as $file) {
                $this->assertArrayNotHasKey('audio:' . $file, $keys);
            }

            $this->assertArrayHasKey('audio:relinked.mp3', $keys);
            update_post_meta($lesson, LL_TOOLS_CONTENT_LESSON_MEDIA_URL_META, $baseurl . '/Relinked.MP3');
            $this->assertSame(['deleted' => 1, 'failed' => 1], ll_tools_orphan_media_delete_selected_items([
                $keys['audio:unreferenced.mp3'],
                $keys['audio:relinked.mp3'],
            ]));
            $this->assertFileDoesNotExist($directory . '/unreferenced.mp3');
            $this->assertFileExists($directory . '/relinked.mp3');
            update_post_meta($lesson, LL_TOOLS_CONTENT_LESSON_MEDIA_URL_META, $baseurl . '/Animation.WEBM');
            $this->assertSame(['deleted' => 0, 'failed' => 1], ll_tools_orphan_media_delete_selected_items([
                ['kind' => 'image', 'attachment_id' => $animation],
            ]));
            $this->assertFileExists($directory . '/animation.webm');
            $this->assertInstanceOf(WP_Post::class, wp_untrash_post($recording));
            $this->assertFileExists($directory . '/current.mp3');
            $this->assertFileExists($directory . '/original.wav');
        } finally {
            remove_filter('upload_dir', $uploads);
            // Post hooks can also create cache files beneath this isolated uploads root.
            $entries = new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS);
            foreach (new RecursiveIteratorIterator($entries, RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                if ($entry->isDir() && !$entry->isLink()) {
                    rmdir($entry->getPathname());
                } else {
                    unlink($entry->getPathname());
                }
            }
            rmdir($directory);
            unset($GLOBALS['ll_tools_orphan_media_registry_cache'], $GLOBALS['ll_tools_orphan_media_registry_dirty'], $GLOBALS['ll_tools_orphan_media_snapshot_stale']);
        }
    }

    public function test_case_alias_does_not_protect_a_separate_file_with_a_distinct_identity(): void
    {
        $directory = wp_normalize_path(get_temp_dir() . 'll-orphan-case-' . wp_generate_uuid4());
        $this->assertTrue(wp_mkdir_p($directory));
        $lowercase_path = $directory . '/voice.mp3';
        $uppercase_path = $directory . '/Voice.MP3';
        try {
            $this->assertNotFalse(file_put_contents($lowercase_path, 'lowercase fixture'));
            clearstatcache(true, $uppercase_path);
            $reference_index = ll_tools_orphan_media_reference_index(['voice.mp3' => ['word_audio:1']]);
            $this->assertTrue(ll_tools_orphan_media_has_audio_reference('voice.mp3', $reference_index, $directory));
            if (DIRECTORY_SEPARATOR === '\\' || file_exists($uppercase_path)) {
                $this->assertTrue(ll_tools_orphan_media_has_audio_reference('Voice.MP3', $reference_index, $directory));
                return;
            }
            $this->assertNotFalse(file_put_contents($uppercase_path, 'uppercase fixture'));
            $this->assertFalse(ll_tools_orphan_media_has_audio_reference('Voice.MP3', $reference_index, $directory));
        } finally {
            if (file_exists($uppercase_path)) {
                unlink($uppercase_path);
            }
            if (file_exists($lowercase_path)) {
                unlink($lowercase_path);
            }
            rmdir($directory);
        }
    }

    public function test_failed_reference_read_returns_no_actionable_snapshot_and_preserves_the_last_scan(): void
    {
        global $wpdb;
        $previous = [
            'generated_at_gmt' => current_time('mysql', true),
            'summary' => ['total_count' => 1],
            'items' => [['kind' => 'audio', 'rel_path' => 'previous.mp3']],
        ];
        update_option(LL_TOOLS_ORPHAN_MEDIA_OPTION_SNAPSHOT, $previous, false);
        $fault_count = 0;
        $fail = static function (string $sql) use (&$fault_count): string {
            if (strpos($sql, 'AS stored_path') !== false) {
                $fault_count++;
                return 'SELECT * FROM ll_missing_orphan_media_reference_source';
            }
            return $sql;
        };
        $old_suppress = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            $failed = ll_tools_orphan_media_get_snapshot(true);
            $delete = ll_tools_orphan_media_delete_selected_items($previous['items']);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($old_suppress);
            $wpdb->last_error = '';
        }
        $this->assertSame(2, $fault_count);
        $this->assertSame([], $failed);
        $this->assertNull($delete);
        $this->assertSame($previous, ll_tools_orphan_media_get_stored_snapshot());
    }

    public function test_snapshot_storage_caps_items_without_changing_summary_totals(): void
    {
        $limit_filter = static function (): int {
            return 2;
        };
        add_filter('ll_tools_orphan_media_stored_item_limit', $limit_filter);

        try {
            $stored_snapshot = ll_tools_orphan_media_prepare_snapshot_for_storage([
                'generated_at_gmt' => '2026-04-26 12:00:00',
                'summary' => [
                    'total_count' => 3,
                    'total_bytes' => 600,
                ],
                'items' => [
                    ['kind' => 'audio', 'filename' => 'first.mp3', 'size_bytes' => 300],
                    ['kind' => 'image', 'filename' => 'second.jpg', 'size_bytes' => 200],
                    ['kind' => 'audio', 'filename' => 'third.mp3', 'size_bytes' => 100],
                ],
            ]);
        } finally {
            remove_filter('ll_tools_orphan_media_stored_item_limit', $limit_filter);
        }

        $this->assertCount(2, $stored_snapshot['items']);
        $this->assertTrue((bool) ($stored_snapshot['items_truncated'] ?? false));
        $this->assertSame(2, (int) ($stored_snapshot['stored_item_count'] ?? 0));
        $this->assertSame(2, (int) (($stored_snapshot['summary'] ?? [])['stored_item_count'] ?? 0));
        $this->assertSame(3, (int) (($stored_snapshot['summary'] ?? [])['total_count'] ?? 0));
        $this->assertSame('first.mp3', (string) (($stored_snapshot['items'][0] ?? [])['filename'] ?? ''));
        $this->assertSame('second.jpg', (string) (($stored_snapshot['items'][1] ?? [])['filename'] ?? ''));
    }

    public function test_snapshot_storage_limit_can_be_disabled(): void
    {
        $limit_filter = static function (): int {
            return 0;
        };
        add_filter('ll_tools_orphan_media_stored_item_limit', $limit_filter);

        try {
            $stored_snapshot = ll_tools_orphan_media_prepare_snapshot_for_storage([
                'generated_at_gmt' => '2026-04-26 12:00:00',
                'summary' => [
                    'total_count' => 2,
                ],
                'items' => [
                    ['kind' => 'audio', 'filename' => 'first.mp3'],
                    ['kind' => 'audio', 'filename' => 'second.mp3'],
                ],
            ]);
        } finally {
            remove_filter('ll_tools_orphan_media_stored_item_limit', $limit_filter);
        }

        $this->assertCount(2, $stored_snapshot['items']);
        $this->assertArrayNotHasKey('items_truncated', $stored_snapshot);
        $this->assertArrayNotHasKey('stored_item_count', $stored_snapshot);
    }

    public function test_maintenance_task_uses_cached_snapshot_without_refreshing_stale_scan(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        update_option(LL_TOOLS_ORPHAN_MEDIA_OPTION_SNAPSHOT, [
            'generated_at_gmt' => '2026-04-26 12:00:00',
            'summary' => [
                'total_count' => 7,
                'image_count' => 4,
                'audio_count' => 3,
            ],
            'items' => [
                ['kind' => 'audio', 'filename' => 'stale.mp3'],
            ],
        ], false);
        $GLOBALS['ll_tools_orphan_media_snapshot_stale'] = true;

        try {
            $tasks = ll_tools_orphan_media_add_maintenance_task([]);
        } finally {
            unset($GLOBALS['ll_tools_orphan_media_snapshot_stale']);
            delete_option(LL_TOOLS_ORPHAN_MEDIA_OPTION_SNAPSHOT);
        }

        $this->assertCount(1, $tasks);
        $this->assertSame('orphan_media', (string) ($tasks[0]['key'] ?? ''));
        $this->assertStringContainsString('7 orphaned media items', (string) ($tasks[0]['message'] ?? ''));
    }
}
