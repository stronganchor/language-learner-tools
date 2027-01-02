<?php
declare(strict_types=1);

final class SimpleMediaTest extends LL_Tools_TestCase
{
    private array $previousGet;
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousGet = $_GET;
        $_GET = [];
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

    public function test_ordinary_and_masked_card_html_cannot_reuse_a_simple_render(): void
    {
        $keys = static fn() => [
            ll_tools_wordset_page_lazy_cards_ajax_cache_key(['wordset_id' => 8]),
            ll_tools_wordset_page_category_search_ajax_cache_key(['wordset_id' => 8]),
        ];
        $normal = $keys();
        $_GET['ll_simple'] = '1';
        $simple = $keys();
        update_option('ll_tools_use_masked_image_proxy', '1');
        $masked = $keys();
        $this->assertNotSame($normal[0], $simple[0]);
        $this->assertNotSame($masked[0], $simple[0]);
        $this->assertSame($normal[1], $simple[1]);
    }

    public function test_picture_conversion_is_limited_to_the_rendered_public_attachment(): void
    {
        if (!function_exists('imagewebp') || !function_exists('imagecreatefromwebp')) {
            $this->markTestSkipped('Requires GD with WebP.');
        }
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cat = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($cat, $ws, $cat);
        $uploads = wp_upload_dir();
        $path = $uploads['path'] . '/' . wp_generate_uuid4() . '.webp';
        $this->files[] = $path;
        $image = imagecreatetruecolor(300, 300);
        imagefill($image, 0, 0, random_int(0, 0xffffff));
        $this->assertTrue(imagewebp($image, $path));
        $id = wp_insert_attachment(['post_mime_type' => 'image/webp', 'post_status' => 'inherit'], $path);
        wp_update_attachment_metadata($id, ['width' => 300, 'height' => 300, 'file' => _wp_relative_upload_path($path)]);
        $url = wp_get_attachment_url($id);
        $rows = [[
            'category_id' => $cat, 'image_attachment_id' => $id, 'image' => $url,
            'answer_image_attachment_id' => $id, 'answer_image' => $url, 'unscramble_prompt_image' => $url,
        ]];
        $this->assertSame($rows, ll_tools_simple_quiz_picture_rows($rows, [$ws]));
        $_GET['ll_simple'] = '1';
        $converted = ll_tools_simple_quiz_picture_rows($rows, [$ws]);
        $jpeg = $converted[0]['image'];
        $this->assertStringEndsWith('.jpg', $jpeg);
        $target = $uploads['basedir'] . '/ll-simple-images/' . basename($jpeg);
        $this->files[] = $target;
        $this->assertSame('image/jpeg', wp_get_image_mime($target));
        $this->assertSame($jpeg, $converted[0]['answer_image']);
        $this->assertSame($jpeg, $converted[0]['unscramble_prompt_image']);
        $this->assertSame($url, $rows[0]['image']);
        $this->assertSame($url, wp_get_attachment_url($id));
        $this->assertSame($rows, ll_tools_simple_quiz_picture_rows($rows, [$ws, $ws + 1]));
        $other = $uploads['url'] . '/other.webp';
        $this->assertSame($other, ll_tools_simple_picture_url($other, $id, $ws, $cat));
        $external = 'https://example.invalid/' . basename($url);
        $this->assertSame($external, ll_tools_simple_picture_url($external, $id, $ws, $cat));
        $card = [
            'wordset_id' => $ws, 'id' => $cat, 'name' => 'Test', 'count' => 3, 'url' => home_url('/lesson/'),
            'preview' => [['type' => 'image', 'url' => $url, 'attachment_id' => $id]],
            'has_images' => true, 'preview_limit' => 1,
        ];
        $this->assertStringContainsString($jpeg, ll_tools_wordset_page_render_category_card($card));
        $this->assertStringNotContainsString($jpeg, ll_tools_wordset_page_render_category_card($card + ['hidden' => true]));
        update_term_meta($ws, LL_TOOLS_WORDSET_BUTTON_IMAGE_ATTACHMENT_ID_META_KEY, $id);
        $html = '<a data-ll-wordset-id="' . $ws . '"><img class="ll-wordset-buttons-shortcode__image" src="' . $url . '"></a>';
        $this->assertStringContainsString($jpeg, ll_tools_simple_course_button_images($html));
        $this->assertSame($html, ll_tools_simple_content_lesson_picture($html, 'the_content', $id));
        update_option('ll_tools_use_masked_image_proxy', '1');
        $this->assertSame($rows, ll_tools_simple_quiz_picture_rows($rows, [$ws]));
        $this->assertSame($html, ll_tools_simple_course_button_images($html));
        update_option('ll_tools_use_masked_image_proxy', '0');
        update_term_meta($cat, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->assertSame($rows, ll_tools_simple_quiz_picture_rows($rows, [$ws]));
        update_term_meta($ws, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $this->assertSame($html, ll_tools_simple_course_button_images($html));
    }
}
