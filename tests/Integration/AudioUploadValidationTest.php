<?php
declare(strict_types=1);

final class AudioUploadValidationTest extends LL_Tools_TestCase
{
    public function test_empty_batch_fails_without_creating_a_category(): void
    {
        $user_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($user_id);
        $title = 'No audio ' . wp_generate_uuid4();
        $saved = [$_FILES, $_POST, $_REQUEST];

        try {
            $_POST = $_REQUEST = [
                'll_audio_upload_nonce' => wp_create_nonce('ll_process_audio_files'),
                'll_category_mode' => 'new',
                'll_new_category_title' => $title,
            ];
            $empty = ['error' => [UPLOAD_ERR_NO_FILE], 'tmp_name' => [''], 'name' => [''], 'size' => [0]];
            foreach ([[], ['ll_audio_files' => $empty], ['ll_audio_files' => ['error' => []]]] as $files) {
                $_FILES = $files;
                ob_start();
                try {
                    ll_handle_audio_file_uploads();
                    $html = ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                $this->assertStringContainsString('Please choose at least one audio file.', $html);
                $this->assertEmpty(term_exists($title, 'word-category'));
            }
        } finally {
            [$_FILES, $_POST, $_REQUEST] = $saved;
        }
    }

    public function test_wordset_form_and_empty_selection_feedback(): void
    {
        $user_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($user_id);
        $html = ll_audio_upload_form_shortcode();
        $this->assertMatchesRegularExpression('/<input[^>]+name="ll_audio_files\[\]"[^>]+\brequired\b/', $html);
        $this->assertStringContainsString('data-ll-uploading-label=', $html);

        $saved = $_GET;
        try {
            $_GET = ['ll_wordset_audio_upload' => 'no_file', 'll_wordset_audio_upload_failed' => '1'];
            $notice = ll_tools_wordset_page_audio_upload_notice();
            $this->assertSame('error', $notice['type']);
            $this->assertSame('Please choose at least one audio file.', $notice['message']);
        } finally {
            $_GET = $saved;
        }
    }

    public function test_failed_uploads_never_reach_file_inspection(): void
    {
        $types = ['audio/mpeg'];
        $this->assertIsString(ll_validate_uploaded_file('', '', 0, $types, 1024));
        $this->assertIsString(ll_validate_uploaded_file('', 'voice.mp3', 1, $types, 1024));
        $this->assertIsString(ll_validate_uploaded_file(__FILE__, 'voice.mp3', 0, $types, 1024));
        $this->assertIsString(ll_validate_uploaded_file([], [], [], $types, 1024));
        foreach ([UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE, UPLOAD_ERR_PARTIAL, UPLOAD_ERR_NO_FILE,
                  UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION] as $error) {
            $this->assertIsString(ll_validate_uploaded_file('', 'voice.mp3', 0, $types, 1024, $error));
        }
    }

    public function test_valid_audio_after_a_partial_upload_still_passes_validation(): void
    {
        if (!extension_loaded('fileinfo')) {
            $this->markTestSkipped('Audio MIME validation requires fileinfo.');
        }
        $path = LL_TOOLS_BASE_PATH . 'media/bubble-pop.mp3';
        $args = [$path, 'voice.mp3', filesize($path), ['audio/mpeg'], 10 * MB_IN_BYTES];
        $this->assertIsString(ll_validate_uploaded_file(...array_merge($args, [UPLOAD_ERR_PARTIAL])));
        $this->assertTrue(ll_validate_uploaded_file(...$args));
        $this->assertIsString(ll_validate_uploaded_file($path, 'voice.mp3', filesize($path), ['audio/mpeg'], 1));
        $this->assertIsString(ll_validate_uploaded_file($path, 'voice.mp3', filesize($path), ['audio/ogg'], 10 * MB_IN_BYTES));
    }
}
