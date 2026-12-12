<?php
declare(strict_types=1);

final class WordsetEditorToolTest extends LL_Tools_TestCase
{
    private const ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+tmP8AAAAASUVORK5CYII=';

    /** @var array<string,mixed> */
    private $getBackup = [];

    /** @var array<string,mixed> */
    private $postBackup = [];

    /** @var array<string,mixed> */
    private $serverBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getBackup = $_GET;
        $this->postBackup = $_POST;
        $this->serverBackup = $_SERVER;
        delete_option(LL_TOOLS_WORDSET_EDITOR_HISTORY_OPTION);
    }

    protected function tearDown(): void
    {
        $_GET = $this->getBackup;
        $_POST = $this->postBackup;
        $_SERVER = $this->serverBackup;
        set_query_var('ll_wordset_page', null);
        set_query_var('ll_wordset_view', null);
        delete_option(LL_TOOLS_WORDSET_EDITOR_HISTORY_OPTION);
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function test_wordset_editor_tool_renders_searchable_filterable_word_table(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-render');
        $wordset_term = get_term((int) $fixture['wordset_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);
        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Alpha Lesson',
        ]);
        update_post_meta((int) $lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, (string) $fixture['wordset_id']);
        update_post_meta((int) $lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, (string) $fixture['category_a_id']);
        set_post_thumbnail((int) $fixture['alpha_word_id'], $this->createImageAttachment('wordset-editor-alpha.png'));
        update_term_meta((int) $fixture['wordset_id'], 'll_wordset_has_gender', '1');
        update_term_meta((int) $fixture['wordset_id'], 'll_wordset_gender_options', ['Masculine', 'Feminine']);
        update_term_meta((int) $fixture['wordset_id'], 'll_wordset_has_plurality', '1');
        update_term_meta((int) $fixture['wordset_id'], 'll_wordset_plurality_options', ['Singular', 'Plural']);
        $noun_id = $this->ensureTerm('part_of_speech', 'Noun', 'noun');
        wp_set_object_terms((int) $fixture['alpha_word_id'], [$noun_id], 'part_of_speech', false);
        update_post_meta((int) $fixture['alpha_word_id'], 'll_grammatical_gender', 'Masculine');
        update_post_meta((int) $fixture['alpha_word_id'], 'll_grammatical_plurality', 'Singular');
        update_post_meta((int) $fixture['alpha_word_id'], 'word_example_sentence', 'Alpha example sentence');
        update_post_meta((int) $fixture['alpha_word_id'], 'word_example_sentence_translation', 'Alpha example translation');
        update_post_meta((int) $fixture['alpha_word_id'], 'll_word_usage_note', 'Alpha usage note');
        update_post_meta((int) $fixture['alpha_recording_id'], 'recording_text', 'Alpha spoken form');
        update_post_meta((int) $fixture['alpha_recording_id'], 'recording_translation', 'Alpha recording translation');
        update_post_meta((int) $fixture['alpha_recording_id'], 'recording_ipa', 'al.fa');

        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_editor_q' => 'Alpha Translation',
            'll_editor_sort' => 'recording',
            'll_editor_dir' => 'desc',
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $html = ll_tools_render_wordset_page_content((int) $fixture['wordset_id']);

        $this->assertStringContainsString('data-ll-wordset-editor', $html);
        $this->assertStringContainsString('name="ll_editor_q"', $html);
        $this->assertStringContainsString('name="ll_editor_exact"', $html);
        $this->assertStringContainsString('Exact letters + diacritics', $html);
        $this->assertStringContainsString('name="ll_editor_category[]"', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-category-filter', $html);
        $this->assertStringContainsString('name="ll_editor_status"', $html);
        $this->assertStringContainsString('name="ll_editor_image"', $html);
        $this->assertStringContainsString('name="ll_editor_recording"', $html);
        $this->assertStringContainsString('name="ll_editor_sort"', $html);
        $this->assertStringContainsString('ll_editor_sort=word', $html);
        $this->assertStringContainsString('ll_editor_sort=translation', $html);
        $this->assertStringContainsString('ll_wordset_editor_all_filtered', $html);
        $this->assertStringContainsString('All 1 filtered word', $html);
        $this->assertStringContainsString('Alpha Word', $html);
        $this->assertStringContainsString('Alpha Translation', $html);
        $this->assertStringContainsString('ll-wordset-editor-word-details', $html);
        $this->assertStringContainsString('Word text', $html);
        $this->assertStringContainsString('Example', $html);
        $this->assertStringContainsString('Alpha example sentence', $html);
        $this->assertStringContainsString('Example translation', $html);
        $this->assertStringContainsString('Alpha example translation', $html);
        $this->assertStringContainsString('Alpha usage note', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-meta="part_of_speech"', $html);
        $this->assertStringContainsString('Noun', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-meta="grammatical_gender"', $html);
        $this->assertStringContainsString('Masculine', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-meta="grammatical_plurality"', $html);
        $this->assertStringContainsString('Singular', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-thumb', $html);
        $this->assertStringContainsString('class="ll-wordset-editor-recording-play ll-study-recording-btn', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-audio', $html);
        $this->assertStringContainsString('wordset-editor-render-alpha.wav', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-recording-field="recording_text"', $html);
        $this->assertStringContainsString('Alpha spoken form', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-recording-field="recording_translation"', $html);
        $this->assertStringContainsString('Alpha recording translation', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-recording-field="recording_ipa"', $html);
        $this->assertStringContainsString('al.fa', $html);
        $this->assertStringContainsString('ll_wordset_editor_recording_id', $html);
        $this->assertStringNotContainsString('ll_wordset_editor_target_word_id', $html);
        $this->assertStringNotContainsString('data-ll-wordset-editor-move-target', $html);
        $this->assertStringNotContainsString('ll-wordset-editor-move-options-', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-confirm', $html);
        $this->assertStringContainsString('ll_wordset_manager_editor_action', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-bulk-action', $html);
        $this->assertMatchesRegularExpression('/<label[^>]+data-ll-wordset-editor-category-target-field[^>]+hidden/', $html);
        $this->assertStringContainsString('aria-label="Show all words"', $html);
        $this->assertStringContainsString('aria-label="Show words missing published audio"', $html);
        $this->assertStringContainsString('ll_editor_recording=missing', $html);
        $this->assertStringContainsString('aria-label="Show words missing images"', $html);
        $this->assertStringContainsString('ll_editor_image=missing', $html);
        $this->assertStringContainsString('#ll-wordset-editor-history', $html);
        $this->assertStringNotContainsString('Review queues', $html);
        $this->assertStringNotContainsString('No published audio', $html);
        $this->assertStringNotContainsString('Missing required audio', $html);
        $this->assertStringContainsString('Saved views', $html);
        $this->assertStringContainsString('ll_wordset_editor_filter_name', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-open-word-edit', $html);
        $this->assertStringContainsString('data-ll-wordset-id="' . (int) $fixture['wordset_id'] . '"', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-category-id="0"', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-review-note-label="Review note"', $html);
        $this->assertStringContainsString('data-ll-wordset-editor-word-details-label="Word details"', $html);
        $this->assertStringContainsString('data-ll-word-edit-modal-host', $html);
        $this->assertStringContainsString('data-ll-word-edit-modal-grid="1"', $html);
        $this->assertStringNotContainsString('data-ll-wordset-editor-modal-grid', $html);
        $this->assertStringNotContainsString('data-ll-word-edit-panel', $html);
        $this->assertTrue(wp_script_is('ll-tools-word-edit-modal', 'enqueued'));
        $this->assertStringContainsString('ll-wordset-editor-pill--link', $html);
        $this->assertStringContainsString(esc_url(get_permalink((int) $lesson_id)), $html);
        $this->assertStringContainsString('missing_image_review', $html);
        $this->assertStringContainsString('Action history', $html);
        $this->assertStringContainsString('ll_editor_history_type', $html);
        $this->assertStringContainsString('Recent actions', $html);
    }

    public function test_wordset_editor_empty_results_do_not_enqueue_or_render_modal_shell(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-empty-results');
        $wordset_term = get_term((int) $fixture['wordset_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        wp_dequeue_script('ll-tools-word-edit-modal');
        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_editor_q' => 'No word can possibly match this exact text 749318',
            'll_editor_exact' => '1',
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $html = ll_tools_render_wordset_page_content((int) $fixture['wordset_id']);

        $this->assertStringContainsString('No words match these filters.', $html);
        $this->assertStringNotContainsString('data-ll-word-edit-modal-host', $html);
        $this->assertFalse(wp_script_is('ll-tools-word-edit-modal', 'enqueued'));
    }

    public function test_wordset_editor_search_folds_diacritics_by_default_and_allows_exact_match(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-diacritic-search');
        $wordset_id = (int) $fixture['wordset_id'];
        wp_update_post([
            'ID' => (int) $fixture['alpha_word_id'],
            'post_title' => "\u{00C7}arna",
        ]);

        $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
            ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
            : [];
        $base_filters = [
            'q'         => 'Carna',
            'category'  => 0,
            'status'    => '',
            'image'     => '',
            'recording' => '',
            'sort'      => 'word',
            'dir'       => 'asc',
            'paged'     => 1,
        ];

        $folded_result = ll_tools_wordset_editor_build_rows($wordset_id, $category_rows, $base_filters);
        $folded_ids = array_map('intval', wp_list_pluck((array) ($folded_result['rows'] ?? []), 'id'));
        $this->assertContains((int) $fixture['alpha_word_id'], $folded_ids);
        $folded_query = ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, $base_filters);
        $this->assertContains((int) $fixture['alpha_word_id'], (array) ($folded_query['ids'] ?? []));

        $exact_result = ll_tools_wordset_editor_build_rows($wordset_id, $category_rows, array_merge($base_filters, [
            'exact' => true,
        ]));
        $exact_ids = array_map('intval', wp_list_pluck((array) ($exact_result['rows'] ?? []), 'id'));
        $this->assertNotContains((int) $fixture['alpha_word_id'], $exact_ids);
        $exact_query = ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, array_merge($base_filters, [
            'exact' => true,
        ]));
        $this->assertNotContains((int) $fixture['alpha_word_id'], (array) ($exact_query['ids'] ?? []));

        $exact_diacritic_result = ll_tools_wordset_editor_build_rows($wordset_id, $category_rows, array_merge($base_filters, [
            'q'     => "\u{00C7}arna",
            'exact' => true,
        ]));
        $exact_diacritic_ids = array_map('intval', wp_list_pluck((array) ($exact_diacritic_result['rows'] ?? []), 'id'));
        $this->assertContains((int) $fixture['alpha_word_id'], $exact_diacritic_ids);
        $exact_diacritic_query = ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, array_merge($base_filters, [
            'q'     => "\u{00C7}arna",
            'exact' => true,
        ]));
        $this->assertContains((int) $fixture['alpha_word_id'], (array) ($exact_diacritic_query['ids'] ?? []));
    }

    public function test_missing_audio_filter_includes_words_with_no_published_audio_even_when_audio_is_not_required(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-missing-audio');
        update_term_meta((int) $fixture['category_a_id'], 'll_quiz_prompt_type', 'text_title');
        update_term_meta((int) $fixture['category_a_id'], 'll_quiz_option_type', 'text_translation');

        $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
            ? ll_tools_word_grid_get_category_editor_rows((int) $fixture['wordset_id'])
            : [];
        $result = ll_tools_wordset_editor_build_rows((int) $fixture['wordset_id'], $category_rows, [
            'q'         => '',
            'category'  => 0,
            'status'    => '',
            'image'     => '',
            'recording' => 'missing',
            'sort'      => 'word',
            'dir'       => 'asc',
            'paged'     => 1,
        ]);

        $rows = (array) ($result['rows'] ?? []);
        $summary = (array) ($result['summary'] ?? []);
        $this->assertSame(1, (int) ($summary['missing_audio'] ?? 0));
        $this->assertCount(1, $rows);
        $this->assertSame((int) $fixture['beta_word_id'], (int) ($rows[0]['id'] ?? 0));
        $this->assertFalse((bool) ($rows[0]['requires_audio'] ?? true));
        $this->assertTrue((bool) ($rows[0]['missing_audio'] ?? false));
    }

    public function test_category_filter_dropdown_scopes_options_to_other_active_filters_and_supports_multiple_selection(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-category-filter');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        set_post_thumbnail((int) $fixture['alpha_word_id'], $this->createImageAttachment('wordset-editor-category-filter-alpha.png'));
        $image_ready_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Image Ready Word',
        ]);
        wp_set_object_terms((int) $image_ready_word_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms((int) $image_ready_word_id, [(int) $fixture['category_b_id']], 'word-category', false);
        set_post_thumbnail((int) $image_ready_word_id, $this->createImageAttachment('wordset-editor-category-filter-ready.png'));

        $category_c_id = $this->createOwnedCategory('wordset-editor-category-filter-c', $wordset_id);
        $gamma_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Gamma Missing Image',
        ]);
        wp_set_object_terms((int) $gamma_word_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms((int) $gamma_word_id, [$category_c_id], 'word-category', false);

        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_editor_image' => 'missing',
            'll_editor_category' => [
                (string) $fixture['category_a_id'],
                (string) $category_c_id,
            ],
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $html = ll_tools_render_wordset_page_content($wordset_id);
        $filter_html = $this->extractCategoryFilterHtml($html);

        $this->assertStringContainsString('name="ll_editor_category[]"', $filter_html);
        $this->assertMatchesRegularExpression('/name="ll_editor_category\\[\\]"[^>]+value="' . preg_quote((string) $fixture['category_a_id'], '/') . '"[^>]+checked/', $filter_html);
        $this->assertMatchesRegularExpression('/name="ll_editor_category\\[\\]"[^>]+value="' . preg_quote((string) $category_c_id, '/') . '"[^>]+checked/', $filter_html);
        $this->assertStringContainsString('data-ll-wordset-editor-category-filter-option-id="' . (int) $fixture['category_a_id'] . '"', $filter_html);
        $this->assertStringContainsString('data-ll-wordset-editor-category-filter-option-id="' . (int) $category_c_id . '"', $filter_html);
        $this->assertStringNotContainsString('data-ll-wordset-editor-category-filter-option-id="' . (int) $fixture['category_b_id'] . '"', $filter_html);
        $this->assertStringContainsString('2 categories', $filter_html);
        $this->assertStringContainsString('Beta Word', $html);
        $this->assertStringContainsString('Gamma Missing Image', $html);
        $this->assertStringNotContainsString('Image Ready Word</strong>', $html);
    }

    public function test_wordset_editor_category_filter_queries_matching_category_before_row_build(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-category-query');
        $wordset_id = (int) $fixture['wordset_id'];
        $gamma_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Gamma Word',
        ]);
        wp_set_object_terms((int) $gamma_word_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms((int) $gamma_word_id, [(int) $fixture['category_b_id']], 'word-category', false);
        update_post_meta((int) $gamma_word_id, 'word_translation', 'Gamma Translation');

        $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
            ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
            : [];

        $_GET = [];
        $captured_queries = [];
        $capture = static function (WP_Query $query) use (&$captured_queries): void {
            if ((string) $query->get('post_type') !== 'words' || (string) $query->get('fields') !== 'ids') {
                return;
            }
            $captured_queries[] = $query->query_vars;
        };

        add_action('pre_get_posts', $capture);
        try {
            $result = ll_tools_wordset_editor_build_rows($wordset_id, $category_rows, [
                'q'         => '',
                'category'  => (int) $fixture['category_b_id'],
                'status'    => '',
                'image'     => '',
                'recording' => '',
                'sort'      => 'word',
                'dir'       => 'asc',
                'paged'     => 1,
            ], [
                'hydrate_details' => false,
                'hydrate_images'  => false,
            ]);
        } finally {
            remove_action('pre_get_posts', $capture);
        }

        $row_ids = array_map('intval', wp_list_pluck((array) ($result['rows'] ?? []), 'id'));
        $this->assertSame([(int) $gamma_word_id], $row_ids);

        $category_query_seen = false;
        foreach ($captured_queries as $query_vars) {
            foreach ((array) ($query_vars['tax_query'] ?? []) as $tax_clause) {
                if (!is_array($tax_clause) || (string) ($tax_clause['taxonomy'] ?? '') !== 'word-category') {
                    continue;
                }
                $terms = array_map('intval', (array) ($tax_clause['terms'] ?? []));
                if (in_array((int) $fixture['category_b_id'], $terms, true)) {
                    $category_query_seen = true;
                    break 2;
                }
            }
        }
        $this->assertTrue($category_query_seen, 'Expected the editor word query to apply the selected category in SQL.');
    }

    public function test_uncategorized_filter_renders_orphaned_words_for_managers(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-uncategorized');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $orphan_word_id = $this->createUncategorizedWord(
            'Orphan Word',
            'Orphan Translation',
            $wordset_id
        );

        $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
            ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
            : [];
        $result = ll_tools_wordset_editor_build_rows($wordset_id, $category_rows, [
            'category_state' => 'uncategorized',
            'sort' => 'word',
            'dir' => 'asc',
            'paged' => 1,
        ]);
        $row_ids = array_map('intval', wp_list_pluck((array) ($result['rows'] ?? []), 'id'));
        $this->assertSame([$orphan_word_id], $row_ids);

        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_editor_category_state' => 'uncategorized',
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(add_query_arg($_GET, ll_tools_get_wordset_page_view_url($wordset_term, 'settings')));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $html = ll_tools_render_wordset_page_content($wordset_id);

        $this->assertStringContainsString('Orphan Word', $html);
        $this->assertStringContainsString('Orphan Translation', $html);
        $this->assertStringContainsString('No category', $html);
        $this->assertStringContainsString('name="ll_editor_category_state" value="uncategorized"', $html);
        $this->assertStringContainsString('All 1 filtered word', $html);
        $this->assertStringNotContainsString('Alpha Word', $html);
        $this->assertStringNotContainsString('Beta Word', $html);
    }

    public function test_all_filtered_bulk_category_move_can_target_uncategorized_words(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-all-filtered-uncategorized');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $orphan_word_id = $this->createUncategorizedWord(
            'All Filtered Orphan Word',
            'All Filtered Orphan Translation',
            $wordset_id
        );

        $_GET = [];
        $_POST = [
            'll_wordset_manager_editor_action' => 'move_category',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_all_filtered' => '1',
            'll_editor_category_state' => 'uncategorized',
            'll_editor_sort' => 'word',
            'll_editor_dir' => 'asc',
            'll_wordset_editor_target_category' => (string) $fixture['category_b_id'],
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $query = $this->parseRedirectQuery($redirect);
        $this->assertSame('move_category', (string) ($query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('1', (string) ($query['ll_wordset_manager_editor_count'] ?? ''));
        $this->assertSame('uncategorized', (string) ($query['ll_editor_category_state'] ?? ''));

        $orphan_categories = array_map('intval', wp_get_post_terms($orphan_word_id, 'word-category', ['fields' => 'ids']));
        $alpha_categories = array_map('intval', wp_get_post_terms((int) $fixture['alpha_word_id'], 'word-category', ['fields' => 'ids']));
        $beta_categories = array_map('intval', wp_get_post_terms((int) $fixture['beta_word_id'], 'word-category', ['fields' => 'ids']));
        $this->assertContains((int) $fixture['category_b_id'], $orphan_categories);
        $this->assertContains((int) $fixture['category_a_id'], $alpha_categories);
        $this->assertContains((int) $fixture['category_a_id'], $beta_categories);
    }

    public function test_owned_category_editor_rows_do_not_scan_all_words_or_images(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-owned-category-scan');
        $wordset_id = (int) $fixture['wordset_id'];
        $captured_post_type_queries = [];
        $capture = static function (WP_Query $query) use (&$captured_post_type_queries): void {
            $post_type = $query->get('post_type');
            if ($post_type === 'words' || $post_type === 'word_images' || (is_array($post_type) && array_intersect($post_type, ['words', 'word_images']))) {
                $captured_post_type_queries[] = $query->query_vars;
            }
        };

        add_action('pre_get_posts', $capture);
        try {
            $rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
                ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
                : [];
        } finally {
            remove_action('pre_get_posts', $capture);
        }

        $row_ids = array_map('intval', wp_list_pluck($rows, 'id'));
        sort($row_ids);
        $expected_ids = [(int) $fixture['category_a_id'], (int) $fixture['category_b_id']];
        sort($expected_ids);
        $this->assertSame($expected_ids, $row_ids);
        $this->assertSame([], $captured_post_type_queries, 'Owned wordset categories should avoid broad words/word_images scans.');
    }

    public function test_effective_image_summary_filter_and_sort_reuse_batched_membership(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-batched-images');
        $wordset_id = (int) $fixture['wordset_id'];
        $category_id = (int) $fixture['category_a_id'];
        $attachment_id = $this->createImageAttachment('wordset-editor-batched-images.png');

        wp_update_post(['ID' => (int) $fixture['alpha_word_id'], 'post_title' => 'Alpha Direct Image']);
        wp_update_post(['ID' => (int) $fixture['beta_word_id'], 'post_title' => 'Beta Linked Image']);
        set_post_thumbnail((int) $fixture['alpha_word_id'], $attachment_id);

        $linked_image_id = self::factory()->post->create([
            'post_type' => 'word_images',
            'post_status' => 'draft',
            'post_title' => 'Linked Draft Image',
        ]);
        set_post_thumbnail($linked_image_id, $attachment_id);
        update_post_meta((int) $fixture['beta_word_id'], '_ll_autopicked_image_id', $linked_image_id);

        $source_image_id = self::factory()->post->create([
            'post_type' => 'word_images',
            'post_status' => 'publish',
            'post_title' => 'Source Image Without Thumbnail',
        ]);
        $copy_image_id = self::factory()->post->create([
            'post_type' => 'word_images',
            'post_status' => 'private',
            'post_title' => 'Target Copy With Thumbnail',
        ]);
        set_post_thumbnail($copy_image_id, $attachment_id);
        if (function_exists('ll_tools_set_word_image_wordset_owner')) {
            ll_tools_set_word_image_wordset_owner($source_image_id, $wordset_id + 1000, $source_image_id);
            ll_tools_set_word_image_wordset_owner($copy_image_id, $wordset_id, $source_image_id);
        } else {
            update_post_meta($source_image_id, 'll_wordset_owner_id', $wordset_id + 1000);
            update_post_meta($source_image_id, 'll_word_image_isolation_source_id', $source_image_id);
            update_post_meta($copy_image_id, 'll_wordset_owner_id', $wordset_id);
            update_post_meta($copy_image_id, 'll_word_image_isolation_source_id', $source_image_id);
        }

        $copy_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Gamma Isolated Copy',
        ]);
        wp_set_object_terms($copy_word_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms($copy_word_id, [$category_id], 'word-category', false);
        update_post_meta($copy_word_id, '_ll_autopicked_image_id', $source_image_id);

        $missing_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Delta Missing Image',
        ]);
        wp_set_object_terms($missing_word_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms($missing_word_id, [$category_id], 'word-category', false);

        $trashed_image_id = self::factory()->post->create([
            'post_type' => 'word_images',
            'post_status' => 'trash',
            'post_title' => 'Trashed Linked Image',
        ]);
        set_post_thumbnail($trashed_image_id, $attachment_id);
        $trashed_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Epsilon Trashed Image',
        ]);
        wp_set_object_terms($trashed_word_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms($trashed_word_id, [$category_id], 'word-category', false);
        update_post_meta($trashed_word_id, '_ll_autopicked_image_id', $trashed_image_id);

        $filters = [
            'q' => '',
            'exact' => false,
            'category' => 0,
            'status' => '',
            'image' => '',
            'recording' => '',
            'sort' => 'word',
            'dir' => 'asc',
        ];
        $batch_size = static function (): int {
            return 2;
        };
        $captured_sql = [];
        $query_watcher = static function (string $sql) use (&$captured_sql): string {
            if (strpos($sql, 'll_tools_editor_') !== false || strpos($sql, 'linked_image.post_id = p.ID') !== false) {
                $captured_sql[] = $sql;
            }
            return $sql;
        };

        add_filter('ll_tools_wordset_editor_effective_image_batch_size', $batch_size);
        add_filter('query', $query_watcher);
        try {
            $summary = ll_tools_wordset_editor_get_aggregate_summary($wordset_id, $filters, 5);

            $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
                ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
                : [];
            $filtered_summary = ll_tools_wordset_editor_get_filtered_aggregate_summary(
                $wordset_id,
                $category_rows,
                array_merge($filters, ['q' => 'Gamma Isolated']),
                1
            );
            $has_images = ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, array_merge($filters, [
                'image' => 'has',
                'sort' => 'image',
            ]), ['posts_per_page' => 10]);
            $missing_images = ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, array_merge($filters, [
                'image' => 'missing',
                'sort' => 'image',
            ]), ['posts_per_page' => 10]);
            $image_sorted = ll_tools_wordset_editor_query_filtered_word_ids($wordset_id, $category_rows, array_merge($filters, [
                'sort' => 'image',
            ]), ['posts_per_page' => 10]);
        } finally {
            remove_filter('query', $query_watcher);
            remove_filter('ll_tools_wordset_editor_effective_image_batch_size', $batch_size);
        }

        $this->assertSame([
            'total' => 5,
            'missing_audio' => 4,
            'missing_image' => 2,
            'no_audio' => 4,
        ], $summary);
        $this->assertSame([
            'total' => 1,
            'missing_audio' => 1,
            'missing_image' => 0,
            'no_audio' => 1,
        ], $filtered_summary);

        $expected_has = [(int) $fixture['alpha_word_id'], (int) $fixture['beta_word_id'], (int) $copy_word_id];
        $actual_has = array_map('intval', (array) ($has_images['ids'] ?? []));
        sort($expected_has, SORT_NUMERIC);
        sort($actual_has, SORT_NUMERIC);
        $this->assertSame($expected_has, $actual_has);

        $expected_missing = [(int) $missing_word_id, (int) $trashed_word_id];
        $actual_missing = array_map('intval', (array) ($missing_images['ids'] ?? []));
        sort($expected_missing, SORT_NUMERIC);
        sort($actual_missing, SORT_NUMERIC);
        $this->assertSame($expected_missing, $actual_missing);
        $this->assertSame([
            (int) $missing_word_id,
            (int) $trashed_word_id,
            (int) $fixture['alpha_word_id'],
            (int) $fixture['beta_word_id'],
            (int) $copy_word_id,
        ], array_map('intval', (array) ($image_sorted['ids'] ?? [])));

        $scope_queries = array_values(array_filter($captured_sql, static function (string $sql): bool {
            return strpos($sql, 'll_tools_editor_image_scope_batch') !== false;
        }));
        $this->assertCount(3, $scope_queries, 'Five words with a batch size of two should require three keyset scope reads.');
        foreach ($scope_queries as $sql) {
            $this->assertStringContainsString('ORDER BY p.ID ASC', $sql);
            $this->assertStringContainsString('p.ID >', $sql);
            $this->assertStringContainsString('LIMIT 2', $sql);
            $this->assertStringNotContainsString('OFFSET', $sql);
        }

        $aggregate_scope_queries = array_values(array_filter($captured_sql, static function (string $sql): bool {
            return strpos($sql, 'll_tools_editor_image_aggregate_scope_batch') !== false;
        }));
        $this->assertCount(4, $aggregate_scope_queries, 'Unfiltered and one-word filtered summaries should use four bounded aggregate scope reads.');
        foreach ($aggregate_scope_queries as $sql) {
            $this->assertStringContainsString('ORDER BY p.ID ASC', $sql);
            $this->assertStringContainsString('p.ID >', $sql);
            $this->assertStringContainsString('LIMIT 2', $sql);
            $this->assertStringNotContainsString('OFFSET', $sql);
        }

        $meta_queries = array_values(array_filter($captured_sql, static function (string $sql): bool {
            return strpos($sql, 'll_tools_editor_image_meta_batch') !== false;
        }));
        $this->assertCount(3, $meta_queries);
        foreach ($meta_queries as $sql) {
            $this->assertSame(1, preg_match('/post_id IN \(([^)]+)\)/', $sql, $matches));
            $this->assertLessThanOrEqual(2, count(array_filter(array_map('trim', explode(',', (string) ($matches[1] ?? ''))))));
        }
        $this->assertStringNotContainsString('linked_image.post_id = p.ID', implode("\n", $captured_sql));
    }

    public function test_wordset_editor_normal_pagination_uses_bounded_word_query(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-bounded-pagination');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);
        update_term_meta((int) $fixture['category_a_id'], 'll_quiz_option_type', 'text_title');
        update_term_meta((int) $fixture['category_b_id'], 'll_quiz_option_type', 'text_title');
        $this->createPagedWords('Bounded Pagination', $wordset_id, (int) $fixture['category_a_id'], 80);

        $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
            ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
            : [];
        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_editor_page' => '2',
            'll_editor_sort' => 'word',
            'll_editor_dir' => 'asc',
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(add_query_arg($_GET, ll_tools_get_wordset_page_view_url($wordset_term, 'settings')));

        $captured_word_queries = [];
        $capture = static function (WP_Query $query) use (&$captured_word_queries): void {
            if ((string) $query->get('post_type') === 'words' && (string) $query->get('fields') === 'ids') {
                $captured_word_queries[] = $query->query_vars;
            }
        };

        add_action('pre_get_posts', $capture);
        try {
            $html = ll_tools_wordset_page_render_settings_editor_tool($wordset_term, $wordset_id, '', $category_rows);
        } finally {
            remove_action('pre_get_posts', $capture);
        }

        $this->assertStringContainsString('All 82 filtered words', $html);
        $this->assertStringContainsString('Bounded Pagination 074', $html);
        $this->assertStringContainsString('Bounded Pagination 080', $html);
        $this->assertStringNotContainsString('Alpha Word', $html);
        $this->assertSame(7, substr_count($html, 'data-ll-wordset-editor-row '));
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('data-ll-word-edit-modal-host', $html);
        $this->assertStringNotContainsString('data-ll-word-edit-panel', $html);

        $bounded_query = null;
        foreach ($captured_word_queries as $query_vars) {
            if ((int) ($query_vars['posts_per_page'] ?? 0) === 75 && (int) ($query_vars['paged'] ?? 0) === 2) {
                $bounded_query = $query_vars;
                break;
            }
        }
        $this->assertIsArray($bounded_query, 'Expected normal editor render to use a page-bounded word ID query.');
        foreach ($captured_word_queries as $query_vars) {
            $post_in = ll_tools_wordset_editor_normalize_word_ids((array) ($query_vars['post__in'] ?? []));
            $is_page_scoped_unbounded_query = (int) ($query_vars['posts_per_page'] ?? 0) === -1 && !empty($post_in) && count($post_in) <= 75;
            if ($is_page_scoped_unbounded_query) {
                continue;
            }
            $this->assertNotSame(-1, (int) ($query_vars['posts_per_page'] ?? 0), 'Normal editor render should not query every word ID before slicing: ' . wp_json_encode($query_vars));
        }
    }

    public function test_wordset_editor_translation_backed_word_sort_preserves_page_boundaries(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-translation-pagination');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $early_raw_late_display_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'AAAA Raw Title',
        ]);
        wp_set_object_terms($early_raw_late_display_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms($early_raw_late_display_id, [(int) $fixture['category_a_id']], 'word-category', false);
        update_post_meta($early_raw_late_display_id, 'word_translation', 'Zulu Visible Text');

        $late_raw_early_display_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'ZZZZ Raw Title',
        ]);
        wp_set_object_terms($late_raw_early_display_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms($late_raw_early_display_id, [(int) $fixture['category_a_id']], 'word-category', false);
        update_post_meta($late_raw_early_display_id, 'word_translation', 'Aardvark Visible Text');

        for ($index = 1; $index <= 76; $index++) {
            $label = sprintf('Middle Visible %03d', $index);
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => sprintf('Middle Raw %03d', $index),
            ]);
            wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
            wp_set_object_terms($word_id, [(int) $fixture['category_a_id']], 'word-category', false);
            update_post_meta($word_id, 'word_translation', $label);
        }

        $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
            ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
            : [];
        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_editor_page' => '1',
            'll_editor_sort' => 'word',
            'll_editor_dir' => 'asc',
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(add_query_arg($_GET, ll_tools_get_wordset_page_view_url($wordset_term, 'settings')));

        $filters = ll_tools_wordset_editor_get_filters();
        $this->assertTrue(ll_tools_wordset_editor_can_use_paged_query($filters, $wordset_id, $category_rows));
        $this->assertTrue(ll_tools_wordset_editor_requires_filtered_sql($filters, $wordset_id, $category_rows));

        $html = ll_tools_wordset_page_render_settings_editor_tool($wordset_term, $wordset_id, '', $category_rows);

        $this->assertStringContainsString('Aardvark Visible Text', $html);
        $this->assertStringNotContainsString('Zulu Visible Text', $html);
        $this->assertSame(75, substr_count($html, 'data-ll-wordset-editor-row '));
        $this->assertStringContainsString('data-ll-word-edit-modal-host', $html);
        $this->assertStringNotContainsString('data-ll-word-edit-panel', $html);
        $this->assertLessThan(1000000, strlen($html), 'The visible editor page must not embed 75 complete word-edit dialogs.');
    }

    public function test_wordset_editor_filtered_pagination_queries_and_hydrates_only_the_visible_page(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-filtered-pagination');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);
        $this->createPagedWords('Bounded Candidate', $wordset_id, (int) $fixture['category_a_id'], 80);

        $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
            ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
            : [];
        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_editor_q' => 'Bounded Candidate',
            'll_editor_page' => '2',
            'll_editor_sort' => 'translation',
            'll_editor_dir' => 'asc',
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(add_query_arg($_GET, ll_tools_get_wordset_page_view_url($wordset_term, 'settings')));

        $captured_word_queries = [];
        $capture = static function (WP_Query $query) use (&$captured_word_queries): void {
            if ((string) $query->get('post_type') === 'words' && (string) $query->get('fields') === 'ids') {
                $captured_word_queries[] = $query->query_vars;
            }
        };

        add_action('pre_get_posts', $capture);
        try {
            $html = ll_tools_wordset_page_render_settings_editor_tool($wordset_term, $wordset_id, '', $category_rows);
        } finally {
            remove_action('pre_get_posts', $capture);
        }

        $this->assertStringContainsString('All 80 filtered words', $html);
        $this->assertStringContainsString('Bounded Candidate 076', $html);
        $this->assertStringContainsString('Bounded Candidate 080', $html);
        $this->assertStringNotContainsString('Bounded Candidate 075</strong>', $html);
        $this->assertSame(5, substr_count($html, 'data-ll-wordset-editor-row '));
        foreach ($captured_word_queries as $query_vars) {
            $post_in = ll_tools_wordset_editor_normalize_word_ids((array) ($query_vars['post__in'] ?? []));
            $this->assertFalse(
                (int) ($query_vars['posts_per_page'] ?? 0) === -1 && empty($post_in),
                'Filtered editor render must not issue an unbounded all-word ID query: ' . wp_json_encode($query_vars)
            );
            $this->assertLessThanOrEqual(75, count($post_in));
        }
    }

    public function test_all_filtered_bulk_selection_is_capped_to_the_visible_page_limit(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-all-filtered-large');
        $wordset_id = (int) $fixture['wordset_id'];
        $paged_word_ids = $this->createPagedWords('All Filtered Large', $wordset_id, (int) $fixture['category_a_id'], 80);
        $category_rows = function_exists('ll_tools_word_grid_get_category_editor_rows')
            ? ll_tools_word_grid_get_category_editor_rows($wordset_id)
            : [];

        $_POST = [
            'll_wordset_editor_all_filtered' => '1',
            'll_editor_sort' => 'word',
            'll_editor_dir' => 'asc',
        ];

        $selected_ids = ll_tools_wordset_editor_get_selected_word_ids_from_post($wordset_id, $category_rows);
        $all_word_ids = array_merge([
            (int) $fixture['alpha_word_id'],
            (int) $fixture['beta_word_id'],
        ], $paged_word_ids);

        $this->assertCount(75, $selected_ids);
        $this->assertSame([], array_values(array_diff($selected_ids, $all_word_ids)));
        $this->assertCount(7, array_diff($all_word_ids, $selected_ids));
    }

    public function test_large_all_filtered_bulk_action_uses_resumable_bounded_job_batches(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-bulk-job');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);
        $paged_word_ids = $this->createPagedWords('Bulk Job Candidate', $wordset_id, (int) $fixture['category_a_id'], 80);

        $_GET = [];
        $_POST = [
            'll_wordset_manager_editor_action' => 'draft',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_all_filtered' => '1',
            'll_editor_sort' => 'word',
            'll_editor_dir' => 'asc',
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $queued_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });
        $queued_query = $this->parseRedirectQuery($queued_redirect);
        $job_id = sanitize_key((string) ($queued_query['ll_wordset_editor_bulk_job'] ?? ''));
        $this->assertSame('bulk_queued', (string) ($queued_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertNotSame('', $job_id);
        $job = ll_tools_wordset_editor_get_bulk_job($job_id);
        $this->assertIsArray($job);
        $this->assertSame(82, (int) ($job['total'] ?? 0));
        $this->assertSame(0, (int) ($job['processed'] ?? -1));
        $this->assertSame('publish', get_post_status((int) $fixture['alpha_word_id']));
        foreach ($paged_word_ids as $word_id) {
            $this->assertSame('publish', get_post_status($word_id));
        }

        $batch_count = 0;
        do {
            $_POST = [
                'll_wordset_manager_editor_action' => 'process_bulk_job',
                'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
                'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
                'll_wordset_editor_bulk_job_id' => $job_id,
                'll_wordset_tool' => 'editor',
            ];
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $this->captureRedirect(static function (): void {
                ll_tools_wordset_page_handle_manager_editor_action();
            });
            $batch_count++;
            $job = ll_tools_wordset_editor_get_bulk_job($job_id);
            $this->assertIsArray($job);
            $this->assertLessThanOrEqual($batch_count * ll_tools_wordset_editor_bulk_job_batch_size(), (int) ($job['processed'] ?? 0));
            if ($batch_count === 1) {
                $this->assertSame(25, (int) ($job['processed'] ?? 0));
                $this->assertLessThan(80, count(array_filter($paged_word_ids, static function (int $word_id): bool {
                    return get_post_status($word_id) === 'draft';
                })));
            }
        } while ((string) ($job['status'] ?? '') !== 'complete' && $batch_count < 10);

        $this->assertSame('complete', (string) ($job['status'] ?? ''));
        $this->assertSame(82, (int) ($job['processed'] ?? 0));
        $this->assertSame(4, $batch_count);
        $this->assertSame('draft', get_post_status((int) $fixture['alpha_word_id']));
        foreach ($paged_word_ids as $word_id) {
            $this->assertSame('draft', get_post_status($word_id));
        }

        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_wordset_editor_bulk_job' => $job_id,
        ];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $html = ll_tools_wordset_page_render_settings_editor_tool(
            $wordset_term,
            $wordset_id,
            '',
            ll_tools_word_grid_get_category_editor_rows($wordset_id)
        );
        $this->assertStringContainsString('Bulk action progress', $html);
        $this->assertStringContainsString('id="ll-wordset-editor-bulk-job-title"', $html);
        $this->assertStringContainsString('aria-labelledby="ll-wordset-editor-bulk-job-title"', $html);
        $this->assertStringContainsString('Processed 82 of 82', $html);
        $this->assertStringContainsString('Batch complete.', $html);

        delete_option(ll_tools_wordset_editor_bulk_job_option_key($job_id));
    }

    public function test_quick_update_changes_word_fields_and_is_undoable(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-quick-update');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_POST = [
            'll_wordset_manager_editor_action' => 'quick_update',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_word_id' => (string) $fixture['beta_word_id'],
            'll_wordset_editor_word_title' => 'Beta Updated',
            'll_wordset_editor_word_translation' => 'Beta Updated Translation',
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $update_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $update_query = $this->parseRedirectQuery($update_redirect);
        $this->assertSame('quick_update', (string) ($update_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('1', (string) ($update_query['ll_wordset_manager_editor_count'] ?? ''));
        $this->assertSame('Beta Updated', get_the_title((int) $fixture['beta_word_id']));
        $this->assertSame('Beta Updated Translation', (string) get_post_meta((int) $fixture['beta_word_id'], 'word_translation', true));
        $this->assertSame('Beta Updated Translation', (string) get_post_meta((int) $fixture['beta_word_id'], 'word_english_meaning', true));

        $recent = ll_tools_wordset_editor_get_recent_actions($wordset_id, 1);
        $this->assertCount(1, $recent);
        $this->assertSame('quick_update', (string) ($recent[0]['type'] ?? ''));

        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_editor_history_type' => 'quick_update',
        ];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));

        $html = ll_tools_render_wordset_page_content($wordset_id);
        $this->assertStringContainsString('Quick edits', $html);
        $this->assertStringContainsString('Details', $html);
        $this->assertStringContainsString('Beta Updated', $html);

        $_POST = [
            'll_wordset_manager_editor_action' => 'undo',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_action_id' => (string) ($recent[0]['id'] ?? ''),
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $undo_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $undo_query = $this->parseRedirectQuery($undo_redirect);
        $this->assertSame('undo', (string) ($undo_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('Beta Word', get_the_title((int) $fixture['beta_word_id']));
        $this->assertSame('Beta Translation', (string) get_post_meta((int) $fixture['beta_word_id'], 'word_translation', true));
        $this->assertSame('', (string) get_post_meta((int) $fixture['beta_word_id'], 'word_english_meaning', true));
        $this->assertSame('Beta Word', ll_tools_get_word_target_text((int) $fixture['beta_word_id']));
        $this->assertFalse(metadata_exists('post', (int) $fixture['beta_word_id'], LL_TOOLS_WORD_TARGET_TEXT_META_KEY));
    }

    public function test_translation_only_quick_edit_and_undo_preserve_legacy_word_roles_and_other_locales(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('legacy-quick-edit');
        $wordset = (int) $fixture['wordset_id'];
        $word = (int) $fixture['beta_word_id'];
        update_term_meta($wordset, LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY, 'translation');
        update_term_meta($wordset, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, 'English');
        wp_update_post(['ID' => $word, 'post_title' => 'Slippery']);
        delete_post_meta($word, LL_TOOLS_WORD_TARGET_TEXT_META_KEY);
        update_post_meta($word, 'word_translation', 'Gij');
        delete_post_meta($word, LL_TOOLS_WORD_TRANSLATIONS_META_KEY);
        $this->assertSame('Gij', ll_tools_get_word_target_text($word));
        $_POST = [
            'll_wordset_manager_editor_action' => 'quick_update',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset),
            'll_wordset_editor_word_id' => (string) $word,
            'll_wordset_editor_word_title' => 'Gij',
            'll_wordset_editor_word_translation' => wp_slash('Slick\\slippery'),
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $term = get_term($wordset, 'wordset');
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($term, 'editor'));
        set_query_var('ll_wordset_page', $term->slug);
        set_query_var('ll_wordset_view', 'settings');
        $this->captureRedirect('ll_tools_wordset_page_handle_manager_editor_action');
        $this->assertSame('Gij', get_post($word)->post_title);
        $this->assertSame('Slick\\slippery', ll_tools_get_word_translation_map($word)['en']);
        ll_tools_update_word_translation_for_locale($word, 'de', 'Glatt', false);
        $history = ll_tools_wordset_editor_get_recent_actions($wordset, 1);
        $this->assertSame(1, ll_tools_wordset_editor_undo_action($history[0]['id'], $wordset));
        $this->assertSame('Slippery', get_post($word)->post_title);
        $this->assertFalse(metadata_exists('post', $word, LL_TOOLS_WORD_TARGET_TEXT_META_KEY));
        $this->assertSame('Gij', get_post_meta($word, 'word_translation', true));
        $this->assertSame(['de' => 'Glatt'], ll_tools_get_word_translation_map($word));
        $this->assertSame('Slippery', ll_tools_get_word_text_parts($word)['translation_text']);
    }

    public function test_saved_filter_views_can_be_created_rendered_and_deleted(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-saved-view');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_POST = [
            'll_wordset_manager_editor_action' => 'save_filter',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_filter_name' => 'Needs media',
            'll_editor_image' => 'missing',
            'll_editor_recording' => 'missing',
            'll_editor_sort' => 'translation',
            'll_editor_dir' => 'desc',
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $save_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $save_query = $this->parseRedirectQuery($save_redirect);
        $this->assertSame('save_filter', (string) ($save_query['ll_wordset_manager_editor_result'] ?? ''));
        $saved_filters = ll_tools_wordset_editor_get_saved_filters($wordset_id);
        $this->assertCount(1, $saved_filters);
        $this->assertSame('Needs media', (string) ($saved_filters[0]['name'] ?? ''));
        $this->assertSame('missing', (string) ($saved_filters[0]['filters']['image'] ?? ''));
        $this->assertSame('missing', (string) ($saved_filters[0]['filters']['recording'] ?? ''));

        $_GET = ['ll_wordset_tool' => 'editor'];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));

        $html = ll_tools_render_wordset_page_content($wordset_id);
        $this->assertStringContainsString('Needs media', $html);
        $this->assertStringContainsString('ll_editor_image=missing', $html);
        $this->assertStringContainsString('Delete saved view', $html);

        $_POST = [
            'll_wordset_manager_editor_action' => 'delete_filter',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_filter_id' => (string) ($saved_filters[0]['id'] ?? ''),
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $delete_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $delete_query = $this->parseRedirectQuery($delete_redirect);
        $this->assertSame('delete_filter', (string) ($delete_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame([], ll_tools_wordset_editor_get_saved_filters($wordset_id));
    }

    public function test_all_filtered_bulk_category_move_uses_current_filters(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-all-filtered');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_GET = [];
        $_POST = [
            'll_wordset_manager_editor_action' => 'move_category',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_all_filtered' => '1',
            'll_editor_q' => 'Alpha Translation',
            'll_editor_sort' => 'word',
            'll_editor_dir' => 'asc',
            'll_wordset_editor_target_category' => (string) $fixture['category_b_id'],
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $query = $this->parseRedirectQuery($redirect);
        $this->assertSame('move_category', (string) ($query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('1', (string) ($query['ll_wordset_manager_editor_count'] ?? ''));
        $this->assertSame('Alpha Translation', (string) ($query['ll_editor_q'] ?? ''));

        $alpha_categories = array_map('intval', wp_get_post_terms((int) $fixture['alpha_word_id'], 'word-category', ['fields' => 'ids']));
        $beta_categories = array_map('intval', wp_get_post_terms((int) $fixture['beta_word_id'], 'word-category', ['fields' => 'ids']));
        $this->assertContains((int) $fixture['category_b_id'], $alpha_categories);
        $this->assertNotContains((int) $fixture['category_a_id'], $alpha_categories);
        $this->assertContains((int) $fixture['category_a_id'], $beta_categories);
        $this->assertNotContains((int) $fixture['category_b_id'], $beta_categories);
    }

    public function test_split_category_panel_renders_for_single_category_filter(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-split-panel');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_GET = [
            'll_wordset_tool' => 'editor',
            'll_editor_category' => (string) $fixture['category_a_id'],
            'll_editor_split_category' => '1',
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(add_query_arg($_GET, ll_tools_get_wordset_page_view_url($wordset_term, 'settings')));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $html = ll_tools_render_wordset_page_content($wordset_id);

        $this->assertStringContainsString('id="ll-wordset-editor-split"', $html);
        $this->assertStringContainsString('name="ll_wordset_manager_editor_action" value="split_category"', $html);
        $this->assertStringContainsString('name="ll_wordset_editor_new_category_name"', $html);
        $this->assertStringContainsString('ll_wordset_editor_copy_category_settings', $html);
        $this->assertStringContainsString('Select all 2 matching words', $html);
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="ll_wordset_editor_word_ids\[\]"[^>]*form="ll-wordset-editor-split-' . $wordset_id . '"/', $html);
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="ll_wordset_editor_all_filtered"[^>]*form="ll-wordset-editor-split-' . $wordset_id . '"/', $html);
        $this->assertSame(1, preg_match_all('/name="ll_wordset_manager_editor_action"/', $html));
        $this->assertStringNotContainsString('data-ll-wordset-editor-bulk-form', $html);
        $this->assertStringNotContainsString('data-ll-wordset-editor-bulk-action', $html);
    }

    public function test_split_category_action_creates_target_moves_filtered_words_and_linked_images(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-split-action');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $word_image_id = self::factory()->post->create([
            'post_type' => 'word_images',
            'post_status' => 'publish',
            'post_title' => 'Split Action Alpha Image',
        ]);
        wp_set_object_terms($word_image_id, [(int) $fixture['category_a_id']], 'word-category', false);
        if (function_exists('ll_tools_set_word_image_wordset_owner')) {
            ll_tools_set_word_image_wordset_owner($word_image_id, $wordset_id, $word_image_id);
        }
        update_post_meta((int) $fixture['alpha_word_id'], '_ll_autopicked_image_id', (int) $word_image_id);

        $_GET = [];
        $_POST = [
            'll_wordset_manager_editor_action' => 'split_category',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_all_filtered' => '1',
            'll_editor_category' => (string) $fixture['category_a_id'],
            'll_editor_split_category' => '1',
            'll_editor_q' => 'Alpha Translation',
            'll_editor_sort' => 'word',
            'll_editor_dir' => 'asc',
            'll_wordset_editor_new_category_name' => 'Split Action Target',
            'll_wordset_editor_copy_category_settings' => '1',
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $split_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $split_query = $this->parseRedirectQuery($split_redirect);
        $this->assertSame('split_category', (string) ($split_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('1', (string) ($split_query['ll_wordset_manager_editor_count'] ?? ''));
        $this->assertArrayNotHasKey('ll_editor_q', $split_query);
        $this->assertArrayNotHasKey('ll_editor_split_category', $split_query);

        $target_category = get_term_by('name', 'Split Action Target', 'word-category');
        $this->assertInstanceOf(WP_Term::class, $target_category);
        $target_category_id = (int) $target_category->term_id;
        $this->assertSame((string) $target_category_id, (string) ($split_query['ll_editor_category'] ?? ''));
        $this->assertSame((string) $target_category_id, (string) ($split_query['ll_wordset_manager_editor_target_category'] ?? ''));
        $this->assertSame('audio', (string) get_term_meta($target_category_id, 'll_quiz_prompt_type', true));
        $this->assertSame(['isolation'], array_values((array) get_term_meta($target_category_id, 'll_desired_recording_types', true)));

        $alpha_categories = array_map('intval', wp_get_post_terms((int) $fixture['alpha_word_id'], 'word-category', ['fields' => 'ids']));
        $beta_categories = array_map('intval', wp_get_post_terms((int) $fixture['beta_word_id'], 'word-category', ['fields' => 'ids']));
        $image_categories = array_map('intval', wp_get_post_terms((int) $word_image_id, 'word-category', ['fields' => 'ids']));
        $this->assertContains($target_category_id, $alpha_categories);
        $this->assertNotContains((int) $fixture['category_a_id'], $alpha_categories);
        $this->assertContains((int) $fixture['category_a_id'], $beta_categories);
        $this->assertNotContains($target_category_id, $beta_categories);
        $this->assertContains($target_category_id, $image_categories);
        $this->assertNotContains((int) $fixture['category_a_id'], $image_categories);

        $recent = ll_tools_wordset_editor_get_recent_actions($wordset_id, 1);
        $this->assertCount(1, $recent);
        $this->assertSame('category_split', (string) ($recent[0]['type'] ?? ''));

        $_POST = [
            'll_wordset_manager_editor_action' => 'undo',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_action_id' => (string) ($recent[0]['id'] ?? ''),
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $undo_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $undo_query = $this->parseRedirectQuery($undo_redirect);
        $this->assertSame('undo', (string) ($undo_query['ll_wordset_manager_editor_result'] ?? ''));
        $alpha_categories_after_undo = array_map('intval', wp_get_post_terms((int) $fixture['alpha_word_id'], 'word-category', ['fields' => 'ids']));
        $image_categories_after_undo = array_map('intval', wp_get_post_terms((int) $word_image_id, 'word-category', ['fields' => 'ids']));
        $this->assertContains((int) $fixture['category_a_id'], $alpha_categories_after_undo);
        $this->assertNotContains($target_category_id, $alpha_categories_after_undo);
        $this->assertContains((int) $fixture['category_a_id'], $image_categories_after_undo);
        $this->assertNotContains($target_category_id, $image_categories_after_undo);
    }

    public function test_bulk_category_move_logs_undo_and_restores_previous_category(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-category');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_POST = [
            'll_wordset_manager_editor_action' => 'move_category',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_word_ids' => [(string) $fixture['alpha_word_id']],
            'll_wordset_editor_target_category' => (string) $fixture['category_b_id'],
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $move_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $move_query = $this->parseRedirectQuery($move_redirect);
        $this->assertSame('ok', (string) ($move_query['ll_wordset_manager_editor'] ?? ''));
        $this->assertContains((int) $fixture['category_b_id'], array_map('intval', wp_get_post_terms((int) $fixture['alpha_word_id'], 'word-category', ['fields' => 'ids'])));

        $recent = ll_tools_wordset_editor_get_recent_actions($wordset_id, 1);
        $this->assertCount(1, $recent);
        $this->assertSame('bulk_categories', (string) ($recent[0]['type'] ?? ''));

        $_POST = [
            'll_wordset_manager_editor_action' => 'undo',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_action_id' => (string) ($recent[0]['id'] ?? ''),
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $undo_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $undo_query = $this->parseRedirectQuery($undo_redirect);
        $this->assertSame('undo', (string) ($undo_query['ll_wordset_manager_editor_result'] ?? ''));
        $category_ids = array_map('intval', wp_get_post_terms((int) $fixture['alpha_word_id'], 'word-category', ['fields' => 'ids']));
        $this->assertContains((int) $fixture['category_a_id'], $category_ids);
        $this->assertNotContains((int) $fixture['category_b_id'], $category_ids);
    }

    public function test_split_category_moves_only_selected_words_preserving_status_and_other_categories(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-split-selected');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);
        wp_set_object_terms((int) $fixture['beta_word_id'], [(int) $fixture['category_a_id'], (int) $fixture['category_b_id']], 'word-category', false);

        $back_url = home_url('/split-return/');
        $_GET = ['ll_wordset_back' => $back_url];
        $_POST = [
            'll_wordset_manager_editor_action' => 'split_category',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_word_ids' => [(string) $fixture['beta_word_id']],
            'll_editor_category' => (string) $fixture['category_a_id'],
            'll_editor_split_category' => '1',
            'll_editor_q' => 'Beta Translation',
            'll_editor_exact' => '1',
            'll_editor_status' => 'draft',
            'll_editor_image' => 'missing',
            'll_editor_recording' => 'missing',
            'll_editor_page' => '3',
            'll_wordset_editor_new_category_name' => 'Selected Split Target',
            'll_wordset_editor_copy_category_settings' => '1',
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $query = $this->parseRedirectQuery($redirect);
        $this->assertSame('ok', (string) ($query['ll_wordset_manager_editor'] ?? ''));
        $this->assertSame('split_category', (string) ($query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('1', (string) ($query['ll_wordset_manager_editor_count'] ?? ''));
        $target = get_term_by('name', 'Selected Split Target', 'word-category');
        $this->assertInstanceOf(WP_Term::class, $target);
        $this->assertSame((string) $target->term_id, (string) ($query['ll_editor_category'] ?? ''));
        $this->assertSame($back_url, (string) ($query['ll_wordset_back'] ?? ''));
        foreach (['ll_editor_q', 'll_editor_exact', 'll_editor_split_category', 'll_editor_status', 'll_editor_image', 'll_editor_recording', 'll_editor_page'] as $filter_key) {
            $this->assertArrayNotHasKey($filter_key, $query);
        }
        $_GET = $query;
        $notice = ll_tools_wordset_page_manager_editor_notice();
        $this->assertSame('success', (string) ($notice['type'] ?? ''));
        $this->assertSame('Moved 1 word to "Selected Split Target".', (string) ($notice['message'] ?? ''));
        $beta_categories = array_map('intval', wp_get_post_terms((int) $fixture['beta_word_id'], 'word-category', ['fields' => 'ids']));
        $this->assertContains((int) $target->term_id, $beta_categories);
        $this->assertContains((int) $fixture['category_b_id'], $beta_categories);
        $this->assertNotContains((int) $fixture['category_a_id'], $beta_categories);
        $this->assertSame([(int) $fixture['category_a_id']], array_map('intval', wp_get_post_terms((int) $fixture['alpha_word_id'], 'word-category', ['fields' => 'ids'])));
        $this->assertSame('draft', get_post_status((int) $fixture['beta_word_id']));
        $this->assertSame('publish', get_post_status((int) $fixture['alpha_word_id']));

        $recent = ll_tools_wordset_editor_get_recent_actions($wordset_id, 1);
        $this->assertCount(1, $recent);
        $this->assertSame('category_split', (string) ($recent[0]['type'] ?? ''));
        $this->assertSame((int) $fixture['beta_word_id'], (int) ($recent[0]['payload']['words'][0]['word_id'] ?? 0));
    }

    public function test_split_category_rejects_words_outside_source_before_creating_target(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-split-source-guard');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);
        wp_set_object_terms((int) $fixture['beta_word_id'], [(int) $fixture['category_b_id']], 'word-category', false);

        $_GET = [];
        $_POST = [
            'll_wordset_manager_editor_action' => 'split_category',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_word_ids' => [(string) $fixture['beta_word_id']],
            'll_editor_category' => (string) $fixture['category_a_id'],
            'll_editor_split_category' => '1',
            'll_wordset_editor_new_category_name' => 'Invalid Source Split Target',
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $query = $this->parseRedirectQuery($redirect);
        $this->assertSame('error', (string) ($query['ll_wordset_manager_editor'] ?? ''));
        $this->assertSame('split_selection', (string) ($query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertFalse(get_term_by('name', 'Invalid Source Split Target', 'word-category'));
        $this->assertSame([(int) $fixture['category_b_id']], array_map('intval', wp_get_post_terms((int) $fixture['beta_word_id'], 'word-category', ['fields' => 'ids'])));
        $this->assertSame([], ll_tools_wordset_editor_get_recent_actions($wordset_id, 1));
    }

    public function test_split_category_rejects_conflicting_destinations_before_creating_target(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-split-target-guard');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_GET = [];
        $_POST = [
            'll_wordset_manager_editor_action' => 'split_category',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_word_ids' => [(string) $fixture['alpha_word_id']],
            'll_editor_category' => (string) $fixture['category_a_id'],
            'll_editor_split_category' => '1',
            'll_wordset_editor_target_category' => (string) $fixture['category_b_id'],
            'll_wordset_editor_new_category_name' => 'Conflicting Split Target',
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $query = $this->parseRedirectQuery($redirect);
        $this->assertSame('error', (string) ($query['ll_wordset_manager_editor'] ?? ''));
        $this->assertSame('split_target_ambiguous', (string) ($query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertFalse(get_term_by('name', 'Conflicting Split Target', 'word-category'));
        $this->assertSame([(int) $fixture['category_a_id']], array_map('intval', wp_get_post_terms((int) $fixture['alpha_word_id'], 'word-category', ['fields' => 'ids'])));
        $this->assertSame([], ll_tools_wordset_editor_get_recent_actions($wordset_id, 1));
    }

    public function test_split_category_invalid_submissions_return_specific_notices_without_changes(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-split-invalid');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);
        $base_post = [
            'll_wordset_manager_editor_action' => 'split_category',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_editor_category' => (string) $fixture['category_a_id'],
            'll_editor_split_category' => '1',
            'll_wordset_tool' => 'editor',
        ];
        $selected = ['ll_wordset_editor_word_ids' => [(string) $fixture['alpha_word_id']]];
        $cases = [
            'split_selection' => [
                'post' => ['ll_wordset_editor_new_category_name' => 'Empty Split Target'],
                'message' => 'Select at least one word from the category you are splitting.',
            ],
            'split_target' => [
                'post' => $selected,
                'message' => 'Enter a new category name or choose a destination from this word set.',
            ],
            'split_target_same' => [
                'post' => array_merge($selected, ['ll_wordset_editor_target_category' => (string) $fixture['category_a_id']]),
                'message' => 'Choose a destination different from the source category.',
            ],
            'split_source' => [
                'post' => array_merge($selected, ['ll_editor_category' => '0', 'll_wordset_editor_target_category' => (string) $fixture['category_b_id']]),
                'message' => 'Choose one source category and open Split Category again.',
            ],
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        foreach ($cases as $expected_result => $case) {
            $_GET = [];
            $_POST = array_merge($base_post, $case['post']);
            $redirect = $this->captureRedirect(static function (): void {
                ll_tools_wordset_page_handle_manager_editor_action();
            });
            $query = $this->parseRedirectQuery($redirect);
            $this->assertSame('error', (string) ($query['ll_wordset_manager_editor'] ?? ''));
            $this->assertSame($expected_result, (string) ($query['ll_wordset_manager_editor_result'] ?? ''));
            $this->assertSame('1', (string) ($query['ll_editor_split_category'] ?? ''));
            $_GET = $query;
            $notice = ll_tools_wordset_page_manager_editor_notice();
            $this->assertSame('error', (string) ($notice['type'] ?? ''));
            $this->assertSame($case['message'], (string) ($notice['message'] ?? ''));
            $this->completeLlToolsSimulatedRequest();
        }

        $this->assertFalse(get_term_by('name', 'Empty Split Target', 'word-category'));
        $this->assertSame([(int) $fixture['category_a_id']], array_map('intval', wp_get_post_terms((int) $fixture['alpha_word_id'], 'word-category', ['fields' => 'ids'])));
        $this->assertSame([], ll_tools_wordset_editor_get_recent_actions($wordset_id, 1));
    }

    public function test_split_category_notice_hides_destinations_from_unmanaged_wordsets(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-split-notice-scope');
        $private_wordset_id = self::factory()->term->create([
            'taxonomy' => 'wordset',
            'name' => 'Private Split Notice Wordset',
        ]);
        update_term_meta($private_wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $private_category_id = $this->createOwnedCategory('private-split-notice-destination', $private_wordset_id);
        $manager_id = self::factory()->user->create(['role' => 'wordset_manager']);
        ll_tools_cli_assign_wordset_manager((int) $fixture['wordset_id'], $manager_id);
        wp_set_current_user($manager_id);
        $this->assertTrue(ll_tools_wordset_editor_user_can_manage_categories((int) $fixture['wordset_id']));
        $this->assertFalse(ll_tools_wordset_editor_user_can_manage_categories($private_wordset_id));

        $_GET = [
            'll_wordset_manager_editor' => 'ok',
            'll_wordset_manager_editor_result' => 'split_category',
            'll_wordset_manager_editor_count' => '1',
            'll_wordset_manager_editor_target_category' => (string) $fixture['category_a_id'],
        ];
        $allowed_notice = ll_tools_wordset_page_manager_editor_notice();
        $allowed_category = get_term((int) $fixture['category_a_id'], 'word-category');
        $this->assertInstanceOf(WP_Term::class, $allowed_category);
        $this->assertStringContainsString($allowed_category->name, (string) ($allowed_notice['message'] ?? ''));

        $_GET['ll_wordset_manager_editor_target_category'] = (string) $private_category_id;
        $private_notice = ll_tools_wordset_page_manager_editor_notice();
        $this->assertSame('Split 1 word into another category.', (string) ($private_notice['message'] ?? ''));
        $this->assertStringNotContainsString('Private Split Notice Destination', (string) ($private_notice['message'] ?? ''));
    }

    public function test_missing_audio_review_adds_internal_note_and_is_undoable(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-review');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_POST = [
            'll_wordset_manager_editor_action' => 'missing_audio_review',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_word_ids' => [(string) $fixture['beta_word_id']],
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $review_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $review_query = $this->parseRedirectQuery($review_redirect);
        $this->assertSame('missing_audio_review', (string) ($review_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertStringContainsString('Missing audio review', ll_tools_get_internal_review_note((int) $fixture['beta_word_id']));
        $this->assertSame('draft', get_post_status((int) $fixture['beta_word_id']));

        $recent = ll_tools_wordset_editor_get_recent_actions($wordset_id, 1);
        $this->assertSame('bulk_missing_audio_review', (string) ($recent[0]['type'] ?? ''));

        $_POST = [
            'll_wordset_manager_editor_action' => 'undo',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_action_id' => (string) ($recent[0]['id'] ?? ''),
            'll_wordset_tool' => 'editor',
        ];

        $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $this->assertSame('', ll_tools_get_internal_review_note((int) $fixture['beta_word_id']));
    }

    public function test_missing_image_review_adds_internal_note_and_is_undoable(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $fixture = $this->createFixture('wordset-editor-image-review');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_POST = [
            'll_wordset_manager_editor_action' => 'missing_image_review',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_word_ids' => [(string) $fixture['alpha_word_id']],
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $review_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $review_query = $this->parseRedirectQuery($review_redirect);
        $this->assertSame('missing_image_review', (string) ($review_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertStringContainsString('Missing image review', ll_tools_get_internal_review_note((int) $fixture['alpha_word_id']));
        $this->assertSame('draft', get_post_status((int) $fixture['alpha_word_id']));

        $recent = ll_tools_wordset_editor_get_recent_actions($wordset_id, 1);
        $this->assertSame('bulk_missing_image_review', (string) ($recent[0]['type'] ?? ''));

        $_POST = [
            'll_wordset_manager_editor_action' => 'undo',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_action_id' => (string) ($recent[0]['id'] ?? ''),
            'll_wordset_tool' => 'editor',
        ];

        $undo_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $undo_query = $this->parseRedirectQuery($undo_redirect);
        $this->assertSame('undo', (string) ($undo_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('', ll_tools_get_internal_review_note((int) $fixture['alpha_word_id']));
        $this->assertSame('publish', get_post_status((int) $fixture['alpha_word_id']));
    }

    public function test_recording_move_logs_recent_action_and_is_undoable(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-recording-move');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_POST = [
            'll_wordset_manager_editor_action' => 'move_recording',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_recording_id' => (string) $fixture['alpha_recording_id'],
            'll_wordset_editor_target_word_id' => (string) $fixture['beta_word_id'],
            'll_editor_recording' => 'has',
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $move_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $move_query = $this->parseRedirectQuery($move_redirect);
        $this->assertSame('move_recording', (string) ($move_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('has', (string) ($move_query['ll_editor_recording'] ?? ''));
        $this->assertSame((int) $fixture['beta_word_id'], (int) wp_get_post_parent_id((int) $fixture['alpha_recording_id']));

        $recent = ll_tools_wordset_editor_get_recent_actions($wordset_id, 1);
        $this->assertCount(1, $recent);
        $this->assertSame('recording_move', (string) ($recent[0]['type'] ?? ''));

        $_POST = [
            'll_wordset_manager_editor_action' => 'undo',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_action_id' => (string) ($recent[0]['id'] ?? ''),
            'll_wordset_tool' => 'editor',
        ];

        $undo_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $undo_query = $this->parseRedirectQuery($undo_redirect);
        $this->assertSame('undo', (string) ($undo_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame((int) $fixture['alpha_word_id'], (int) wp_get_post_parent_id((int) $fixture['alpha_recording_id']));
    }

    public function test_recording_delete_moves_to_trash_and_can_be_undone(): void
    {
        $this->loginEditor();
        $fixture = $this->createFixture('wordset-editor-recording-delete');
        $wordset_id = (int) $fixture['wordset_id'];
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $_POST = [
            'll_wordset_manager_editor_action' => 'delete_recording',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_recording_id' => (string) $fixture['alpha_recording_id'],
            'll_wordset_tool' => 'editor',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_settings_tool_url($wordset_term, 'editor'));
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'settings');

        $delete_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $delete_query = $this->parseRedirectQuery($delete_redirect);
        $this->assertSame('delete_recording', (string) ($delete_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('trash', get_post_status((int) $fixture['alpha_recording_id']));

        $recent = ll_tools_wordset_editor_get_recent_actions($wordset_id, 1);
        $this->assertCount(1, $recent);
        $this->assertSame('recording_trash', (string) ($recent[0]['type'] ?? ''));

        $_POST = [
            'll_wordset_manager_editor_action' => 'undo',
            'll_wordset_manager_editor_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_editor_nonce' => wp_create_nonce('ll_wordset_manager_editor_' . $wordset_id),
            'll_wordset_editor_action_id' => (string) ($recent[0]['id'] ?? ''),
            'll_wordset_tool' => 'editor',
        ];

        $undo_redirect = $this->captureRedirect(static function (): void {
            ll_tools_wordset_page_handle_manager_editor_action();
        });

        $undo_query = $this->parseRedirectQuery($undo_redirect);
        $this->assertSame('undo', (string) ($undo_query['ll_wordset_manager_editor_result'] ?? ''));
        $this->assertSame('publish', get_post_status((int) $fixture['alpha_recording_id']));
        $this->assertSame((int) $fixture['alpha_word_id'], (int) wp_get_post_parent_id((int) $fixture['alpha_recording_id']));
    }

    /**
     * @return array{wordset_id:int,category_a_id:int,category_b_id:int,alpha_word_id:int,beta_word_id:int,alpha_recording_id:int}
     */
    private function createFixture(string $prefix): array
    {
        $wordset = wp_insert_term(ucwords(str_replace('-', ' ', $prefix)) . ' Wordset', 'wordset', ['slug' => $prefix . '-wordset']);
        $this->assertFalse(is_wp_error($wordset));
        $wordset_id = (int) ($wordset['term_id'] ?? 0);
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_RECORDING_TRANSCRIPTION_MODE_META_KEY, 'ipa');

        $category_a = wp_insert_term(ucwords(str_replace('-', ' ', $prefix)) . ' A', 'word-category', ['slug' => $prefix . '-a']);
        $category_b = wp_insert_term(ucwords(str_replace('-', ' ', $prefix)) . ' B', 'word-category', ['slug' => $prefix . '-b']);
        $this->assertFalse(is_wp_error($category_a));
        $this->assertFalse(is_wp_error($category_b));
        $category_a_id = (int) ($category_a['term_id'] ?? 0);
        $category_b_id = (int) ($category_b['term_id'] ?? 0);

        foreach ([$category_a_id, $category_b_id] as $category_id) {
            update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
            update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
            update_term_meta($category_id, 'll_desired_recording_types', ['isolation']);
            if (function_exists('ll_tools_set_category_wordset_owner')) {
                ll_tools_set_category_wordset_owner($category_id, $wordset_id, $category_id);
            }
        }

        $recording_type_id = $this->ensureTerm('recording_type', 'Isolation', 'isolation');

        $alpha_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_title' => 'Alpha Word',
        ]);
        wp_set_object_terms($alpha_word_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms($alpha_word_id, [$category_a_id], 'word-category', false);
        update_post_meta($alpha_word_id, 'word_translation', 'Alpha Translation');

        $alpha_recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $alpha_word_id,
            'post_title' => 'Alpha Recording',
        ]);
        wp_set_object_terms($alpha_recording_id, [$recording_type_id], 'recording_type', false);
        update_post_meta($alpha_recording_id, 'audio_file_path', '/wp-content/uploads/' . $prefix . '-alpha.wav');
        wp_update_post([
            'ID' => $alpha_word_id,
            'post_status' => 'publish',
        ]);

        $beta_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_title' => 'Beta Word',
        ]);
        wp_set_object_terms($beta_word_id, [$wordset_id], 'wordset', false);
        wp_set_object_terms($beta_word_id, [$category_a_id], 'word-category', false);
        update_post_meta($beta_word_id, 'word_translation', 'Beta Translation');

        return [
            'wordset_id' => $wordset_id,
            'category_a_id' => $category_a_id,
            'category_b_id' => $category_b_id,
            'alpha_word_id' => (int) $alpha_word_id,
            'beta_word_id' => (int) $beta_word_id,
            'alpha_recording_id' => (int) $alpha_recording_id,
        ];
    }

    /**
     * @return int[]
     */
    private function createPagedWords(string $prefix, int $wordset_id, int $category_id, int $count): array
    {
        $word_ids = [];
        for ($index = 1; $index <= $count; $index++) {
            $label = sprintf('%s %03d', $prefix, $index);
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => $label,
            ]);
            wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
            wp_set_object_terms($word_id, [$category_id], 'word-category', false);
            update_post_meta($word_id, 'word_translation', $label . ' Translation');
            $word_ids[] = (int) $word_id;
        }

        return $word_ids;
    }

    private function createImageAttachment(string $filename): int
    {
        $bytes = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($bytes);

        $upload = wp_upload_bits($filename, null, $bytes);
        $this->assertIsArray($upload);
        $this->assertSame('', (string) ($upload['error'] ?? ''));

        $file_path = (string) ($upload['file'] ?? '');
        $this->assertNotSame('', $file_path);
        $this->assertFileExists($file_path);

        $filetype = wp_check_filetype(basename($file_path), null);
        $attachment_id = wp_insert_attachment([
            'post_mime_type' => (string) ($filetype['type'] ?? 'image/png'),
            'post_title' => preg_replace('/\.[^.]+$/', '', basename($file_path)),
            'post_content' => '',
            'post_status' => 'inherit',
        ], $file_path);

        $this->assertIsInt($attachment_id);
        $this->assertGreaterThan(0, $attachment_id);

        $relative_path = function_exists('_wp_relative_upload_path')
            ? (string) _wp_relative_upload_path($file_path)
            : '';
        if ($relative_path === '') {
            $relative_path = ltrim((string) wp_normalize_path($file_path), '/');
        }
        update_post_meta($attachment_id, '_wp_attached_file', $relative_path);

        return (int) $attachment_id;
    }

    private function createOwnedCategory(string $slug, int $wordset_id): int
    {
        $name = ucwords(str_replace('-', ' ', $slug));
        $created = wp_insert_term($name, 'word-category', ['slug' => $slug]);
        $this->assertFalse(is_wp_error($created));
        $category_id = (int) ($created['term_id'] ?? 0);
        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
        update_term_meta($category_id, 'll_desired_recording_types', ['isolation']);
        if (function_exists('ll_tools_set_category_wordset_owner')) {
            ll_tools_set_category_wordset_owner($category_id, $wordset_id, $category_id);
        }

        return $category_id;
    }

    private function createUncategorizedWord(string $title, string $translation, int $wordset_id): int
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title,
        ]);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', $translation);

        return (int) $word_id;
    }

    private function extractCategoryFilterHtml(string $html): string
    {
        $start = strpos($html, 'data-ll-wordset-editor-category-filter');
        $this->assertIsInt($start);
        $end = strpos($html, 'name="ll_editor_status"', $start);
        $this->assertIsInt($end);

        return substr($html, $start, $end - $start);
    }

    private function ensureTerm(string $taxonomy, string $name, string $slug): int
    {
        $existing = get_term_by('slug', $slug, $taxonomy);
        if ($existing instanceof WP_Term) {
            return (int) $existing->term_id;
        }

        $created = wp_insert_term($name, $taxonomy, ['slug' => $slug]);
        $this->assertFalse(is_wp_error($created));
        return (int) ($created['term_id'] ?? 0);
    }

    private function loginEditor(): void
    {
        if (function_exists('ll_create_ll_tools_editor_role')) {
            ll_create_ll_tools_editor_role();
        }
        $role = get_role('ll_tools_editor') ? 'll_tools_editor' : 'administrator';
        $editor_id = self::factory()->user->create(['role' => $role]);
        $editor = get_user_by('id', $editor_id);
        $this->assertInstanceOf(WP_User::class, $editor);
        $editor->add_cap('view_ll_tools');
        clean_user_cache($editor_id);
        wp_set_current_user($editor_id);
    }

    private function requestUriFromUrl(string $url): string
    {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);

        return $path . ($query !== '' ? ('?' . $query) : '');
    }

    /**
     * @return array<string,string>
     */
    private function parseRedirectQuery(string $url): array
    {
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        if ($query === '') {
            return [];
        }

        $parsed = [];
        parse_str($query, $parsed);

        return array_map('strval', $parsed);
    }

    private function captureRedirect(callable $callback): string
    {
        $redirect_url = '';
        $redirect_filter = static function ($location) use (&$redirect_url) {
            $redirect_url = (string) $location;
            throw new RuntimeException('redirect_intercepted');
        };

        add_filter('wp_redirect', $redirect_filter, 10, 1);

        try {
            $callback();
            $this->fail('Expected redirect.');
        } catch (RuntimeException $e) {
            $this->assertSame('redirect_intercepted', $e->getMessage());
        } finally {
            remove_filter('wp_redirect', $redirect_filter, 10);
        }

        $this->assertNotSame('', $redirect_url);
        return $redirect_url;
    }
}
