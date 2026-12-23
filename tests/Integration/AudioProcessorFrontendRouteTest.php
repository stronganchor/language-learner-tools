<?php
declare(strict_types=1);

final class AudioProcessorFrontendRouteTest extends LL_Tools_TestCase {
    private array $originalGet = [];
    private array $originalServer = [];

    protected function setUp(): void {
        parent::setUp();
        $this->originalGet = $_GET;
        $this->originalServer = $_SERVER;
        $_GET = [];
    }

    protected function tearDown(): void {
        wp_dequeue_script('ll-audio-processor-js');
        wp_dequeue_style('ll-audio-processor-css');
        $_GET = $this->originalGet;
        $_SERVER = $this->originalServer;
        set_query_var('ll_wordset_page', null);
        set_query_var('ll_wordset_view', null);
        wp_set_current_user(0);
        parent::tearDown();
    }

    private function createPendingRecording(WP_Term $wordset, int $word_id = 0): int {
        if (!$word_id) {
            $word_id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
            wp_set_object_terms($word_id, [$wordset->term_id], 'wordset');
        }
        $audio_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'draft',
            'post_parent' => $word_id,
        ]);
        update_post_meta($audio_id, '_ll_needs_audio_processing', '1');
        update_post_meta($audio_id, 'audio_file_path', 'wp-content/uploads/frontend-processor-fixture.wav');
        return $audio_id;
    }

    public function test_wordset_links_to_processor_only_for_pending_audio_in_that_wordset(): void {
        $staff = self::factory()->user->create_and_get(['role' => 'administrator']);
        $staff->add_cap('view_ll_tools');
        wp_set_current_user($staff->ID);
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $other_wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $audio_id = $this->createPendingRecording($wordset);

        $link_marker = 'data-ll-wordset-audio-processor-link';
        $this->assertStringContainsString($link_marker, $this->render($wordset));
        $this->assertStringNotContainsString($link_marker, $this->render($other_wordset));
        wp_set_current_user(0);
        $this->assertStringNotContainsString($link_marker, $this->render($wordset));

        wp_set_current_user($staff->ID);
        $_GET['ll_wordset_tool'] = 'audio-processor';
        $this->assertStringContainsString('data-pending-total="1"', $this->render($wordset, 'settings'));
        unset($_GET['ll_wordset_tool']);
        delete_post_meta($audio_id, '_ll_needs_audio_processing');
        $this->assertStringNotContainsString($link_marker, $this->render($wordset));
        $this->assertStringContainsString('ll-wordset-settings-tool-card--audio-processor', $this->render($wordset, 'settings'));
        $_GET['ll_wordset_tool'] = 'audio-processor';
        $settings = $this->render($wordset, 'settings');
        $this->assertStringContainsString('data-auto-select-work="true"', $settings);
        $this->assertStringContainsString('data-pending-total="0"', $settings);
    }

    public function test_wordset_shortcut_counts_queue_and_duplicates_even_when_only_duplicates_remain(): void {
        $staff = self::factory()->user->create_and_get(['role' => 'administrator']);
        $staff->add_cap('view_ll_tools');
        wp_set_current_user($staff->ID);
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $this->createPendingRecording(self::factory()->term->create_and_get(['taxonomy' => 'wordset']));
        $older = $this->createPendingRecording($wordset);
        $newer = $this->createPendingRecording($wordset, wp_get_post_parent_id($older));
        $home = ll_tools_get_wordset_page_view_url($wordset);
        $count = 'string(//a[@data-ll-wordset-audio-processor-link]/span[@class="ll-wordset-link-chip__count"])';
        $this->assertSame('2', $this->visit($wordset, $home, '')->evaluate($count));

        delete_post_meta($newer, '_ll_needs_audio_processing');
        wp_update_post(['ID' => $newer, 'post_status' => 'publish']);
        $this->assertSame(1, ll_audio_processor_get_queue_counts($wordset->term_id)['duplicates']);
        $this->assertSame('1', $this->visit($wordset, $home, '')->evaluate($count));
    }

    public function test_close_returns_to_the_wordset_shortcut_or_tools_card_that_opened_the_processor(): void {
        $staff = self::factory()->user->create_and_get(['role' => 'administrator']);
        $staff->add_cap('view_ll_tools');
        wp_set_current_user($staff->ID);
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $this->createPendingRecording($wordset);
        $home = add_query_arg('ll_text_view', 'reader', ll_tools_get_wordset_page_view_url($wordset));
        $page = $this->visit($wordset, $home, '');
        $shortcut = $page->evaluate('string(//a[@data-ll-wordset-audio-processor-link]/@href)');
        $hub = $page->evaluate('string(//a[contains(@class, "ll-wordset-settings-link")]/@href)');
        $this->assertNotSame('', $hub);
        $close = 'string(//dialog//a[@data-ll-audio-processor-close]/@href)';

        $processor = $this->visit($wordset, $shortcut);
        $this->assertSame('wordset', $_GET['ll_ap_from'] ?? '');
        $this->assertSame($home, $_GET['ll_wordset_back'] ?? '');
        $this->assertSame($home, $processor->evaluate($close));

        $tools = $this->visit($wordset, $hub);
        $card = $tools->evaluate('string(//a[contains(@class, "ll-wordset-settings-tool-card--audio-processor")]/@href)');
        $processor = $this->visit($wordset, $card);
        $this->assertSame($hub, $processor->evaluate($close));
    }

    public function test_direct_processor_link_closes_to_tools_and_cannot_redirect_offsite(): void {
        $staff = self::factory()->user->create_and_get(['role' => 'administrator']);
        $staff->add_cap('view_ll_tools');
        wp_set_current_user($staff->ID);
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $home = ll_tools_get_wordset_page_view_url($wordset);
        $url = ll_tools_get_wordset_settings_tool_url($wordset, 'audio-processor');
        $close = 'string(//dialog//a[@data-ll-audio-processor-close]/@href)';
        $this->assertSame(
            ll_tools_get_wordset_settings_tool_url($wordset, '', $home),
            $this->visit($wordset, $url)->evaluate($close)
        );
        $external = add_query_arg([
            'll_ap_from' => 'wordset',
            'll_wordset_back' => rawurlencode('https://unrelated.example/'),
        ], $url);
        $target = $this->visit($wordset, $external)->evaluate($close);
        $this->assertSame(wp_parse_url($home, PHP_URL_HOST), wp_parse_url($target, PHP_URL_HOST));
    }

    public function test_only_staff_with_processing_privileges_can_render_processor_shell(): void {
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $_GET['ll_wordset_tool'] = 'audio-processor';
        $_GET['ll_ap_tab'] = 'reprocess';
        $_GET['ll_ap_page'] = '2';

        $staff = self::factory()->user->create_and_get(['role' => 'administrator']);
        $staff->add_cap('view_ll_tools');
        wp_set_current_user($staff->ID);
        $settings = $this->render($wordset, 'settings');
        $this->assertStringContainsString('ll-audio-processor-frontend', $settings);
        $this->assertMatchesRegularExpression('/<dialog\b[^>]*\bid="ll-audio-processor-dialog"/', $settings);
        $this->assertStringContainsString('data-ll-audio-processor-close', $settings);
        $this->assertStringContainsString('data-initial-tab="reprocess"', $settings);
        $this->assertStringContainsString('data-auto-select-work="false"', $settings);
        $this->assertStringContainsString('data-page="2"', $settings);
        $this->assertStringContainsString('id="ll-save-all"', $settings);
        $this->assertStringNotContainsString('id="ll-process-selected"', $settings);
        ll_tools_wordset_page_enqueue_assets();
        $this->assertTrue(wp_script_is('ll-audio-processor-js', 'enqueued'));
        $this->assertTrue(wp_style_is('ll-audio-processor-css', 'enqueued'));
        wp_dequeue_script('ll-audio-processor-js');
        wp_dequeue_style('ll-audio-processor-css');

        $staff->add_cap('upload_files', false);
        wp_set_current_user(0);
        wp_set_current_user($staff->ID);
        $this->assertStringNotContainsString('ll-audio-processor-frontend', $this->render($wordset, 'settings'));

        $non_editor = self::factory()->user->create_and_get(['role' => 'subscriber']);
        $non_editor->add_cap('view_ll_tools');
        $non_editor->add_cap('upload_files');
        wp_set_current_user($non_editor->ID);
        $this->assertStringNotContainsString('ll-audio-processor-frontend', $this->render($wordset, 'settings'));
        ll_tools_wordset_page_enqueue_assets();
        $this->assertFalse(wp_script_is('ll-audio-processor-js', 'enqueued'));
        $this->assertFalse(wp_style_is('ll-audio-processor-css', 'enqueued'));
    }

    public function test_processor_renders_labeled_approval_and_queue_buttons_with_icons(): void {
        $staff = self::factory()->user->create_and_get(['role' => 'administrator']);
        $staff->add_cap('view_ll_tools');
        wp_set_current_user($staff->ID);
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $_GET['ll_wordset_tool'] = 'audio-processor';
        $html = $this->render($wordset, 'settings');
        $document = new DOMDocument();
        $this->assertTrue($document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new DOMXPath($document);
        $actions = [
            'll-btn-save-all' => 'Approve',
            'll-queue-page-previous' => 'Previous',
            'll-queue-page-next' => 'Next',
        ];
        foreach ($actions as $class => $label) {
            $buttons = $xpath->query("//dialog//button[contains(@class, '$class')]");
            $this->assertGreaterThan(0, $buttons->length);
            foreach ($buttons as $button) {
                $this->assertSame($label, trim($button->textContent));
                $this->assertSame(1, $xpath->query('./svg[@aria-hidden="true"]', $button)->length);
            }
        }
    }

    private function visit(WP_Term $wordset, string $url, string $view = 'settings'): DOMXPath {
        $_SERVER['REQUEST_URI'] = wp_make_link_relative($url);
        wp_parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $_GET);
        $document = new DOMDocument();
        $this->assertTrue($document->loadHTML($this->render($wordset, $view), LIBXML_NOERROR | LIBXML_NOWARNING));
        return new DOMXPath($document);
    }

    private function render(WP_Term $wordset, string $view = ''): string {
        set_query_var('ll_wordset_page', $wordset->slug);
        set_query_var('ll_wordset_view', $view);
        return ll_tools_render_wordset_page_content($wordset);
    }
}
