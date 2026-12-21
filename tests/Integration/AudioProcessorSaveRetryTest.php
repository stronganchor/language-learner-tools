<?php
declare(strict_types=1);

final class AudioProcessorSaveRetryTest extends LL_Tools_TestCase
{
    private const BEFORE_PATH = '/wp-content/uploads/audio-save-retry-before.wav';

    private array $uploadFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->uploadFiles as $path) {
            if (is_file($path)) {
                wp_delete_file($path);
            }
        }
        parent::tearDown();
    }

    public function test_a_save_retry_replays_verifiable_success_without_uploading_again(): void
    {
        $recording = $this->createRecording();
        $receipt = $this->storeCompletedSave($recording);

        $response = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);

        $this->assertTrue($response['success']);
        $this->assertSame($recording['id'], $response['data']['audio_post_id']);
        $this->assertSame($receipt['request_id'], $response['data']['save_request_id']);
        $this->assertSame($recording['path'], $response['data']['file_path']);
        $this->assertSame(hash('sha256', $recording['path']), $response['data']['save_base']);
        $this->assertNotSame($receipt['save_base'], $response['data']['save_base']);
        $this->assertSame($receipt['processed_at'], get_post_meta($recording['id'], '_ll_processed_audio_date', true));
        $this->assertFalse(ll_audio_processor_delete_lock_is_active($recording['id']));
    }

    public function test_a_save_retry_finishes_the_same_staged_file_and_clears_queue_flags(): void
    {
        $recording = $this->createRecording();
        $receipt = $this->storeCompletedSave($recording);
        update_post_meta($recording['id'], 'audio_file_path', self::BEFORE_PATH);
        update_post_meta($recording['id'], '_ll_needs_audio_processing', '1');
        update_post_meta($recording['id'], '_ll_needs_audio_review', '1');
        delete_post_meta($recording['id'], LL_TOOLS_AUDIO_PROCESSING_SETTINGS_META_KEY);
        $skip = ll_audio_processor_skip_key(12, 'queue');
        update_post_meta($recording['id'], $skip, 100);
        $block_queue_update = static function ($delete, int $post_id, string $key) use ($recording) {
            return $post_id === $recording['id'] && $key === '_ll_needs_audio_processing' ? false : $delete;
        };
        add_filter('delete_post_metadata', $block_queue_update, 10, 3);
        try {
            $unconfirmed = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);
            $this->assertFalse($unconfirmed['success']);
            $this->assertSame('audio_processor_save_unconfirmed', $unconfirmed['data']['code']);
            $this->assertArrayNotHasKey('save_base', $unconfirmed['data']);
            $this->assertSame('1', get_post_meta($recording['id'], '_ll_needs_audio_processing', true));
            $this->assertSame('100', get_post_meta($recording['id'], $skip, true));
        } finally {
            remove_filter('delete_post_metadata', $block_queue_update, 10);
        }

        $response = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);

        $this->assertTrue($response['success']);
        $this->assertSame($recording['path'], $response['data']['file_path']);
        $this->assertSame($recording['path'], get_post_meta($recording['id'], 'audio_file_path', true));
        $current = ll_audio_processor_build_recording_payload($recording['id']);
        $this->assertSame($current['saveBase'], $response['data']['save_base']);
        $replay = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);
        $this->assertTrue($replay['success']);
        $this->assertSame($response['data']['save_base'], $replay['data']['save_base']);
        $this->assertSame($receipt['processing_settings'], get_post_meta($recording['id'], LL_TOOLS_AUDIO_PROCESSING_SETTINGS_META_KEY, true));
        $this->assertFalse(metadata_exists('post', $recording['id'], '_ll_needs_audio_processing'));
        $this->assertFalse(metadata_exists('post', $recording['id'], '_ll_needs_audio_review'));
        $this->assertFalse(metadata_exists('post', $recording['id'], $skip));
        $this->assertFalse(ll_audio_processor_delete_lock_is_active($recording['id']));
    }

    public function test_a_save_retry_cannot_acknowledge_a_missing_audio_file(): void
    {
        $recording = $this->createRecording();
        $receipt = $this->storeCompletedSave($recording);
        wp_delete_file($recording['file']);
        $this->assertFileDoesNotExist($recording['file']);

        $response = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);

        $this->assertFalse($response['success']);
        $this->assertSame('audio_processor_save_unconfirmed', $response['data']['code']);
        $this->assertSame($recording['path'], get_post_meta($recording['id'], 'audio_file_path', true));
    }

    public function test_an_interrupted_save_with_the_original_pointer_can_retry_the_upload(): void
    {
        $recording = $this->createRecording();
        $receipt = $this->storeCompletedSave($recording);
        wp_delete_file($recording['file']);
        update_post_meta($recording['id'], 'audio_file_path', self::BEFORE_PATH);
        update_post_meta($recording['id'], '_ll_needs_audio_processing', '1');

        $response = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);

        $this->assertFalse($response['success']);
        $this->assertSame('audio_processor_save_invalid', $response['data']['code']);
        $this->assertTrue($response['data']['definitive']);
        $this->assertSame(self::BEFORE_PATH, get_post_meta($recording['id'], 'audio_file_path', true));
        $this->assertSame('1', get_post_meta($recording['id'], '_ll_needs_audio_processing', true));
    }

    public function test_a_late_retry_does_not_overwrite_processing_settings_changed_after_completion(): void
    {
        $recording = $this->createRecording();
        $receipt = $this->storeCompletedSave($recording);
        $completed = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);
        $this->assertTrue($completed['success']);
        $intent = get_post_meta($recording['id'], '_ll_audio_processor_save_intent', true);
        $this->assertTrue($intent['complete']);
        $settings = $receipt['processing_settings'];
        $settings['enable_trim'] = 0;
        update_post_meta($recording['id'], LL_TOOLS_AUDIO_PROCESSING_SETTINGS_META_KEY, $settings);

        $response = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);

        $this->assertFalse($response['success']);
        $this->assertSame('audio_processor_save_unconfirmed', $response['data']['code']);
        $this->assertSame($settings, get_post_meta($recording['id'], LL_TOOLS_AUDIO_PROCESSING_SETTINGS_META_KEY, true));
    }

    public function test_a_new_save_cannot_replace_a_recording_with_a_stale_base(): void
    {
        $recording = $this->createRecording();
        $receipt = $this->storeCompletedSave($recording);
        $new_request_id = str_replace('-', '', wp_generate_uuid4());

        $response = $this->requestSave($recording['id'], $new_request_id, $receipt['save_base']);

        $this->assertFalse($response['success']);
        $this->assertSame('audio_processor_save_stale', $response['data']['code']);
        $this->assertSame($recording['path'], get_post_meta($recording['id'], 'audio_file_path', true));
    }

    public function test_a_save_retry_reports_retryable_contention_while_delete_owns_the_recording(): void
    {
        $recording = $this->createRecording();
        $receipt = $this->storeCompletedSave($recording);
        $lease = ll_audio_processor_acquire_delete_lock($recording['id']);
        $this->assertTrue($lease['acquired']);
        try {
            $response = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);

            $this->assertFalse($response['success']);
            $this->assertSame('audio_processor_save_busy', $response['data']['code']);
            $this->assertTrue($response['data']['retryable']);
            $this->assertTrue(ll_audio_processor_delete_lock_is_active($recording['id']));
        } finally {
            ll_audio_processor_release_delete_lock($lease);
        }

        $response = $this->requestSave($recording['id'], $receipt['request_id'], $receipt['save_base']);
        $this->assertTrue($response['success']);
    }

    private function storeCompletedSave(array $recording): array
    {
        $request_id = str_replace('-', '', wp_generate_uuid4());
        $processed_at = current_time('mysql');
        $settings = [
            'enable_trim' => 1,
            'enable_noise' => 1,
            'enable_loudness' => 1,
            'processed_at' => $processed_at,
            'processed_by' => $recording['user_id'],
            'save_request_id' => $request_id,
        ];
        $receipt = [
            'request_id' => $request_id,
            'user_id' => $recording['user_id'],
            'save_base' => hash('sha256', self::BEFORE_PATH),
            'file_path' => $recording['path'],
            'recording_type' => '',
            'parent_id' => $recording['word_id'],
            'publish_parent' => false,
            'processed_at' => $processed_at,
            'processing_settings' => $settings,
        ];
        update_post_meta($recording['id'], '_ll_processed_audio_date', $processed_at);
        update_post_meta($recording['id'], LL_TOOLS_AUDIO_PROCESSING_SETTINGS_META_KEY, $settings);
        update_post_meta($recording['id'], '_ll_audio_processor_save_intent', $receipt);
        return $receipt;
    }

    private function createRecording(): array
    {
        $user_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($user_id);
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Audio Save Retry Word',
            'post_author' => $user_id,
        ]);
        $audio_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_title' => 'Audio Save Retry Recording',
            'post_parent' => $word_id,
            'post_author' => $user_id,
        ]);
        $audio = 'RIFF' . pack('V', 38) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            . 'data' . pack('Vv', 2, 0);
        $upload = wp_upload_bits('processor-save-' . wp_generate_uuid4() . '.wav', null, $audio);
        $this->assertEmpty($upload['error']);
        $file = wp_normalize_path((string) $upload['file']);
        $root = wp_normalize_path(untrailingslashit(ABSPATH));
        $this->assertStringStartsWith($root . '/', $file);
        $this->assertFileExists($file);
        $this->uploadFiles[] = $file;
        $relative_path = substr($file, strlen($root));
        update_post_meta($audio_id, 'audio_file_path', $relative_path);

        return ['id' => $audio_id, 'word_id' => $word_id, 'user_id' => $user_id, 'file' => $file, 'path' => $relative_path];
    }

    private function requestSave(int $audio_id, string $request_id, string $save_base): array
    {
        $post = $_POST;
        $request = $_REQUEST;
        $files = $_FILES;
        $_POST = [
            'nonce' => wp_create_nonce('ll_audio_processor'),
            'post_id' => $audio_id,
            'save_request_id' => $request_id,
            'save_base' => $save_base,
        ];
        $_REQUEST = $_POST;
        $_FILES = [];
        $stop = static function (): void {
            throw new RuntimeException('wp_die');
        };
        $handler = static fn() => $stop;
        add_filter('wp_die_handler', $handler);
        add_filter('wp_die_ajax_handler', $handler);
        add_filter('wp_doing_ajax', '__return_true');
        ob_start();
        try {
            ll_save_processed_audio_handler();
        } catch (RuntimeException $error) {
            $this->assertSame('wp_die', $error->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_handler', $handler);
            remove_filter('wp_die_ajax_handler', $handler);
            remove_filter('wp_doing_ajax', '__return_true');
            $_POST = $post;
            $_REQUEST = $request;
            $_FILES = $files;
        }
        $response = json_decode($output, true);
        $this->assertIsArray($response, 'Expected a JSON Audio Processor save response.');
        return $response;
    }
}
