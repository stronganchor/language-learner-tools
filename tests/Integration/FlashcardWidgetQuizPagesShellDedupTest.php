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
