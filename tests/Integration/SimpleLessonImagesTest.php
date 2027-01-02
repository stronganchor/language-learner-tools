<?php
declare(strict_types=1);

final class SimpleLessonImagesTest extends LL_Tools_TestCase
{
    private array $previousGet;
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousGet = $_GET;
        unset($_GET['ll_simple']);
        wp_set_current_user(0);
        update_option('ll_tools_use_masked_image_proxy', '0');
    }

    protected function tearDown(): void
    {
        $_GET = $this->previousGet;
        foreach ($this->files as $path) {
            if (is_file($path)) { unlink($path); }
        }
        parent::tearDown();
    }

    public function test_public_legacy_wave_uses_the_correct_suffix_and_is_retired_on_withdrawal(): void
    {
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        $id = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
        $uploads = wp_upload_dir();
        $dir = '/2025/11/';
        wp_mkdir_p($uploads['basedir'] . $dir);
        $file = $dir . wp_generate_uuid4() . '_isolation_4168_1763725855.mp3';
        $path = $uploads['basedir'] . $file;
        $this->files[] = $path;
        $url = $uploads['baseurl'] . $file;
        update_post_meta($id, 'audio_file_path', wp_parse_url($url, PHP_URL_PATH));
        file_put_contents($path, 'ID3' . str_repeat('a', 48));
        $this->assertSame($url, ll_tools_simple_lesson_audio_url($url, $id, $word));
        $wave = 'RIFF' . pack('V', 38) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 48000, 96000, 2, 16) . 'data' . pack('Vv', 2, 0);
        file_put_contents($path, $wave);
        clearstatcache();
        $this->assertSame($url, ll_tools_simple_lesson_audio_url($url, $id, $word + 1));
        $other = 'https://other.invalid/' . basename($path);
        $this->assertSame($other, ll_tools_simple_lesson_audio_url($other, $id, $word));
        $playable = ll_tools_simple_lesson_audio_url($url, $id, $word);
        $this->assertStringEndsWith('.wav', $playable);
        $cached = $uploads['basedir'] . '/ll-simple-audio/' . basename($playable);
        $this->files[] = $cached;
        $this->assertSame($wave, file_get_contents($cached));
        $this->assertSame($playable, ll_tools_simple_lesson_audio_url($url, $id, $word));
        wp_update_post(['ID' => $id, 'post_status' => 'draft']);
        $this->assertFileDoesNotExist($cached);
        $this->assertSame($url, ll_tools_simple_lesson_audio_url($url, $id, $word));
        $this->assertSame($wave, file_get_contents($path));
    }

    public function test_simple_grid_cache_separates_both_page_shapes_and_mask_modes(): void
    {
        $keys = static function (): array {
            $order = ll_tools_vocab_lesson_grid_order_cache_key(7, 8, 9);
            return [
                ll_tools_vocab_lesson_grid_public_cache_key(7, 8, 9),
                ll_tools_vocab_lesson_grid_page_cache_key($order, 0, 24),
            ];
        };
        $normal = $keys();
        $_GET['ll_simple'] = '1';
        $simple = $keys();
        update_option('ll_tools_use_masked_image_proxy', '1');
        $masked = $keys();
        foreach ([0, 1] as $index) {
            $this->assertNotSame($normal[$index], $simple[$index]);
            $this->assertNotSame($masked[$index], $simple[$index]);
        }
        $_GET['ll_simple'] = ['1'];
        $this->assertSame($normal, $keys());
    }

    public function test_simple_grid_preserves_original_and_only_adds_public_picture_fallbacks(): void
    {
        if (!function_exists('imagewebp') || !function_exists('imagecreatefromwebp')) {
            $this->markTestSkipped('Requires GD with WebP.');
        }
        $ws = self::factory()->term->create(['taxonomy' => 'wordset', 'slug' => 'simple-images']);
        $cat = self::factory()->term->create(['taxonomy' => 'word-category', 'slug' => 'simple-pictures']);
        ll_tools_set_category_wordset_owner($cat, $ws, $cat);
        update_term_meta($cat, 'll_quiz_prompt_type', 'audio');
        update_term_meta($cat, 'll_quiz_option_type', 'image');
        $lesson = self::factory()->post->create(['post_type' => 'll_vocab_lesson', 'post_status' => 'publish']);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $ws);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $cat);
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        wp_set_post_terms($word, [$cat], 'word-category');
        wp_set_post_terms($word, [$ws], 'wordset');
        $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_parent' => $word, 'post_status' => 'publish']);
        update_post_meta($audio, 'audio_file_path', '/wp-content/uploads/simple-test.mp3');
        wp_set_post_terms($audio, ['isolation'], 'recording_type');

        $uploads = wp_upload_dir();
        $path = $uploads['path'] . '/' . wp_generate_uuid4() . '.webp';
        $this->files[] = $path;
        $image = imagecreatetruecolor(640, 320);
        imagefill($image, 0, 0, random_int(0, 0xffffff));
        $this->assertTrue(imagewebp($image, $path));
        $hash = hash_file('sha256', $path);
        $id = wp_insert_attachment(['post_mime_type' => 'image/webp', 'post_status' => 'inherit'], $path);
        wp_update_attachment_metadata($id, ['width' => 640, 'height' => 320, 'file' => _wp_relative_upload_path($path)]);
        set_post_thumbnail($word, $id);
        $render = static fn() => ll_tools_word_grid_shortcode([
            'lesson_id' => $lesson, 'wordset' => 'simple-images', 'category' => 'simple-pictures',
        ]);
        $normal = $render();
        $this->assertStringContainsString('class="word-image"', $normal);
        $this->assertStringNotContainsString('data-ll-simple-image', $normal);
        $_GET['ll_simple'] = '1';
        // Reproduce production's JPEG-to-WebP filter. A concurrent, unrelated save must still use it.
        $other = $uploads['path'] . '/ordinary.jpg';
        $nested = null;
        $optimizer = static function (array $formats, $file, $mime) use ($other, &$nested): array {
            $formats['image/jpeg'] = 'image/webp';
            if ($file !== $other && $mime === 'image/jpeg' && str_contains((string) $file, 'll-simple-images')) {
                $nested = wp_get_image_editor_output_format($other, 'image/jpeg');
            }
            return $formats;
        };
        add_filter('image_editor_output_format', $optimizer, 10, 3);
        try {
            $simple = $render();
            $this->assertSame('image/webp', $nested['image/jpeg'] ?? null);
            $this->assertSame('image/webp', wp_get_image_editor_output_format($other, 'image/jpeg')['image/jpeg']);
        } finally {
            remove_filter('image_editor_output_format', $optimizer, 10);
        }
        $this->assertSame(1, preg_match('~data-ll-simple-image="[^"]+/ll-simple-images/([a-z0-9-]+\.jpg)"~', $simple, $m));
        $target = $uploads['basedir'] . '/ll-simple-images/' . $m[1];
        $this->files[] = $target;
        $this->assertSame([300, 150, IMAGETYPE_JPEG], array_slice(getimagesize($target), 0, 3));
        $this->assertSame($hash, hash_file('sha256', $path));
        $image_tags = new WP_HTML_Tag_Processor($simple);
        $this->assertTrue($image_tags->next_tag(['class_name' => 'word-image']));
        $this->assertSame($image_tags->get_attribute('data-ll-simple-image'), $image_tags->get_attribute('src'));
        $this->assertNull($image_tags->get_attribute('srcset'));
        $this->assertStringContainsString($m[0], $render());
        update_option('ll_tools_use_masked_image_proxy', '1');
        $this->assertStringNotContainsString('data-ll-simple-image', $render());
        update_option('ll_tools_use_masked_image_proxy', '0');
        wp_update_post(['ID' => $lesson, 'post_password' => 'protected']);
        $this->assertStringNotContainsString('data-ll-simple-image', $render());
        update_post_meta($id, '_wp_attached_file', dirname($uploads['basedir']) . '/' . basename($path));
        $this->assertSame('', ll_tools_simple_lesson_image_url($id));
    }

    public function test_static_avif_and_native_png_use_compatible_local_images(): void
    {
        if (!function_exists('imageavif') || !function_exists('imagecreatefromavif')
            || !wp_image_editor_supports(['mime_type' => 'image/avif'])) {
            $this->markTestSkipped('Requires an AVIF-capable editor and GD fixture writer.');
        }
        require_once dirname(__DIR__, 2) . '/includes/lib/simple-lesson-images.php';
        $uploads = wp_upload_dir();
        $image = imagecreatetruecolor(120, 90);
        imagefill($image, 0, 0, random_int(0, 0xffffff));
        foreach (['avif', 'png'] as $format) {
            $path = $uploads['path'] . '/' . wp_generate_uuid4() . '.' . $format;
            $this->files[] = $path;
            $this->assertTrue($format === 'avif' ? imageavif($image, $path) : imagepng($image, $path));
            $id = wp_insert_attachment(['post_mime_type' => 'image/' . $format, 'post_status' => 'inherit'], $path);
            $url = ll_tools_simple_lesson_image_url($id);
            if ($format === 'png') {
                $this->assertSame(wp_get_attachment_url($id), $url);
                continue;
            }
            $this->assertStringEndsWith('.jpg', $url);
            $target = $uploads['basedir'] . '/ll-simple-images/' . basename($url);
            $this->files[] = $target;
            $this->assertSame([120, 90, IMAGETYPE_JPEG], array_slice(getimagesize($target), 0, 3));
        }
    }
}
