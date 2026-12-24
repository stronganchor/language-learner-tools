<?php
declare(strict_types=1);

final class ImportCategoryChoicesTest extends LL_Tools_TestCase
{
    public function test_both_importers_enqueue_without_enumerating_any_wordsets_or_categories(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $queries = [];
        $capture = static function ($args, $taxonomies) use (&$queries) {
            $queries = array_merge($queries, array_intersect(['wordset', 'word-category'], $taxonomies));
            return $args;
        };
        add_filter('get_terms_args', $capture, 10, 2);
        try {
            ll_tools_bulk_word_import_enqueue_admin_assets('tools_page_ll-bulk-word-import');
            ll_tools_prompt_audio_import_enqueue_admin_assets('tools_page_ll-prompt-audio-import');
            $asset_data = wp_scripts()->get_data('ll-tools-bulk-word-import-admin', 'data');
            $this->assertStringContainsString('ll_tools_bulk_word_import_categories', $asset_data);
            $this->assertStringContainsString('ll_tools_prompt_audio_import_categories', $asset_data);
            $this->assertStringNotContainsString('categoryRowsByWordset', $asset_data);
            $this->assertSame([], $queries);
        } finally {
            remove_filter('get_terms_args', $capture);
            wp_dequeue_script('ll-tools-bulk-word-import-admin');
            wp_deregister_script('ll-tools-bulk-word-import-admin');
        }
    }

    public function test_category_read_refuses_unknown_wordsets_and_retries_after_failed_term_reads(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $category = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Selectable category']);
        $this->assertWPError(ll_tools_bulk_word_import_read_category_choices(PHP_INT_MAX));
        $reject = static function ($terms, WP_Term_Query $query) {
            return in_array('word-category', (array) $query->query_vars['taxonomy'], true)
                ? new WP_Error('fixture', 'Category query temporarily unavailable') : $terms;
        };
        add_filter('terms_pre_query', $reject, 10, 2);
        try {
            $this->assertWPError(ll_tools_bulk_word_import_read_category_choices(0));
        } finally {
            remove_filter('terms_pre_query', $reject);
        }
        $this->assertContains($category, wp_list_pluck(ll_tools_bulk_word_import_read_category_choices(0), 'id'));
    }

    public function test_wordset_choices_and_lookup_apply_the_same_private_scope(): void
    {
        $public = self::factory()->term->create(['taxonomy' => 'wordset']);
        $private = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($private, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $visible = wp_list_pluck(ll_tools_import_get_selectable_wordsets(), 'term_id');
        $this->assertContains($public, $visible);
        $this->assertNotContains($private, $visible);
        $this->assertWPError(ll_tools_bulk_word_import_read_category_choices($private));
        $this->assertTrue(ll_tools_import_wordset_is_selectable(0));
    }
}
