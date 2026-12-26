<?php
declare(strict_types=1);

final class FlashcardWidgetQuizPagesShellDedupTest extends LL_Tools_TestCase
{
    public function test_quiz_pages_shell_skips_duplicate_markup_when_widget_already_rendered(): void
    {
        $widget = do_shortcode('[flashcard_widget embed="false" wordset="" wordset_fallback="true" quiz_mode="practice"]');

        ob_start();
        ll_qpg_print_flashcard_shell_once();
        $shell = (string) ob_get_clean();

        $combined = (string) $widget . $shell;

        $this->assertSame(1, substr_count($combined, 'id="ll-tools-flashcard-container"'));
        $this->assertSame(1, substr_count($combined, 'id="ll-tools-flashcard-popup"'));
        $this->assertStringContainsString('window.llOpenFlashcardForCategory = function', $shell);
    }

    public static function gridLayouts(): array
    {
        return [['grid'], ['widget then grid'], ['grid then widget']];
    }

    public static function nativePageLayouts(): array
    {
        return [['standalone'], ['widget first'], ['widget last']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nativePageLayouts')]
    public function test_native_hub_lets_an_independent_widget_own_the_popup(string $layout): void
    {
        $this->assertNativePagePopupOwnership('', $layout);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nativePageLayouts')]
    public function test_native_signed_in_progress_lets_an_independent_widget_own_the_popup(string $layout): void
    {
        $this->assertNativePagePopupOwnership('progress', $layout);
    }

    private function assertNativePagePopupOwnership(string $view, string $layout): void
    {
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $previous_user = get_current_user_id();
        $previous_page = get_query_var('ll_wordset_page');
        $previous_view = get_query_var('ll_wordset_view');
        $previous_scripts = wp_scripts();
        $previous_styles = wp_styles();
        $previous_footer = $GLOBALS['wp_filter']['wp_footer'];
        $GLOBALS['wp_filter']['wp_footer'] = new WP_Hook();
        $GLOBALS['wp_scripts'] = new WP_Scripts();
        $GLOBALS['wp_styles'] = new WP_Styles();
        try {
            if ($view === 'progress') {
                wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
            }
            set_query_var('ll_wordset_page', $wordset->slug);
            set_query_var('ll_wordset_view', $view);
            add_action('wp_footer', static function () {
                wp_styles()->do_items();
                wp_scripts()->do_items();
            }, 20);
            $widget = '[flashcard_widget embed="true" quiz_mode="learning"]';
            ob_start();
            if ($layout === 'widget first') {
                echo do_shortcode($widget);
            }
            $page = ll_tools_render_wordset_page_content($wordset, ['defer_quiz_assets' => true]);
            echo $page;
            if ($layout === 'widget last') {
                echo do_shortcode($widget);
            }
            $body = (string) ob_get_clean();
            $standalone = $layout === 'standalone';
            if ($view === 'progress') {
                $this->assertStringContainsString('data-ll-wordset-progress-summary', $page);
            }
            $this->assertStringNotContainsString('id="ll-tools-flashcard-popup"', $page);
            $this->assertSame(!$standalone, wp_script_is('ll-flc-main', 'enqueued'));
            $this->assertSame(!$standalone, wp_style_is('ll-tools-flashcard-style', 'enqueued'));

            ob_start();
            do_action('wp_footer');
            $html = $body . (string) ob_get_clean();
            $this->assertSame(1, substr_count($html, 'id="ll-tools-flashcard-popup"'));
            $this->assertSame(1, substr_count($html, 'id="ll-flc-main-js"') + substr_count($html, "id='ll-flc-main-js'"));
            $this->assertSame(1, substr_count($html, 'var llToolsFlashcardsData ='));
            $this->assertSame($standalone ? 1 : 0, substr_count($html, '<template data-ll-quiz-assets>'));
            $this->assertSame(1, substr_count($html, 'var llToolsFlashcardsMessages ='));
            $this->assertSame(1, substr_count($html, 'progress-tracker.js?'));
            if ($standalone) {
                [$initial, $deferred] = explode('<template data-ll-quiz-assets>', $html, 2);
                $this->assertStringContainsString('ll-flc-main-js', $deferred);
                $this->assertStringContainsString('var llToolsFlashcardsData =', $initial);
                $this->assertStringContainsString('var llToolsFlashcardsMessages =', $initial);
                $this->assertSame($view === 'progress', str_contains($initial, 'progress-tracker.js?'));
                if ($view === 'progress') {
                    $this->assertLessThan(strpos($initial, 'progress-tracker.js?'), strpos($initial, 'var llToolsFlashcardsData ='));
                }
            }
            $this->assertStringContainsString(
                $standalone ? '"quiz_mode":"practice"' : '"quiz_mode":"learning"',
                $html
            );
        } finally {
            set_query_var('ll_wordset_page', $previous_page);
            set_query_var('ll_wordset_view', $previous_view);
            wp_set_current_user($previous_user);
            $GLOBALS['wp_scripts'] = $previous_scripts;
            $GLOBALS['wp_styles'] = $previous_styles;
            $GLOBALS['wp_filter']['wp_footer'] = $previous_footer;
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('gridLayouts')]
    public function test_only_a_standalone_grid_defers_the_flashcard_runtime(string $layout): void
    {
        $previous_scripts = wp_scripts();
        $previous_styles = wp_styles();
        $previous_footer = $GLOBALS['wp_filter']['wp_footer'];
        $GLOBALS['wp_filter']['wp_footer'] = new WP_Hook();
        $GLOBALS['wp_scripts'] = new WP_Scripts();
        $GLOBALS['wp_styles'] = new WP_Styles();
        try {
            ob_start();
            if ($layout === 'widget then grid') {
                do_shortcode('[flashcard_widget quiz_mode="learning"]');
            }
            ll_qpg_bootstrap_flashcards_for_grid('', [['term_id' => 1, 'name' => 'Grid row']]);
            if ($layout === 'grid then widget') {
                do_shortcode('[flashcard_widget quiz_mode="learning"]');
            }
            ob_end_clean();

            $standalone = $layout === 'grid';
            $this->assertSame(!$standalone, wp_script_is('ll-flc-main', 'enqueued'));
            $this->assertSame(!$standalone, wp_style_is('ll-tools-flashcard-style', 'enqueued'));
            ob_start();
            wp_styles()->do_items();
            wp_scripts()->do_items();
            do_action('wp_footer');
            $html = (string) ob_get_clean();
            $this->assertSame(1, substr_count($html, 'id="ll-flc-main-js"') + substr_count($html, "id='ll-flc-main-js'"));
            $this->assertSame(1, substr_count($html, 'var llToolsFlashcardsData ='));
            $this->assertSame($standalone, str_contains($html, '<template data-ll-quiz-assets>'));
            if ($standalone) {
                $this->assertLessThan(strpos($html, '<template data-ll-quiz-assets>'), strpos($html, 'var llToolsFlashcardsData ='));
            } else {
                $this->assertStringContainsString('"quiz_mode":"learning"', $html);
            }
        } finally {
            $GLOBALS['wp_scripts'] = $previous_scripts;
            $GLOBALS['wp_styles'] = $previous_styles;
            $GLOBALS['wp_filter']['wp_footer'] = $previous_footer;
        }
    }
}
