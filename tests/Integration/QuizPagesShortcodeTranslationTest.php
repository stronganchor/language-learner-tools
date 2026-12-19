<?php
declare(strict_types=1);

final class QuizPagesShortcodeTranslationTest extends LL_Tools_TestCase
{
    /** @var mixed */
    private $originalIsolationOption = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalIsolationOption = get_option(LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION, null);
        update_option(LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION, '0', false);
    }

    protected function tearDown(): void
    {
        if ($this->originalIsolationOption === null) {
            delete_option(LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION);
        } else {
            update_option(LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION, $this->originalIsolationOption, false);
        }

        parent::tearDown();
    }

    public function test_saved_lesson_names_follow_the_public_locale_without_renaming_the_category(): void
    {
        $fixture = $this->createQuizPageFixture();
        $this->assertIsArray(wp_update_term($fixture['category_id'], 'word-category', ['name' => 'Quiz 54.1']));
        ll_tools_save_entity_translations('term', $fixture['category_id'], [
            'es_ES' => ['name' => 'Un día en casa'],
            'fr' => ['name' => 'Une journée à la maison'],
        ]);
        $term = get_term($fixture['category_id'], 'word-category');
        $wordset = get_term($fixture['wordset_id'], 'wordset');
        $opts = ['wordset_ids' => [$fixture['wordset_id']], 'enable_translation' => false];

        $this->assertSame('Quiz 54.1', ll_tools_get_category_display_name($term, $opts));
        $this->assertSame('Un día en casa', ll_tools_get_category_display_name($term, $opts + ['site_language' => 'es_ES']));
        $this->assertSame('Une journée à la maison', ll_tools_get_category_display_name($term, $opts + ['site_language' => 'fr_FR']));

        $restore = ll_tools_flashcard_payload_enter_locale('es_ES');
        $this->assertIsCallable($restore);
        try {
            $this->assertSame('Un día en casa', ll_tools_get_category_display_name($term, $opts));
            $this->assertStringContainsString('Quiz 54.1', ll_tools_get_vocab_lesson_title($term, $wordset));
            $rows = ll_flashcards_get_processed_categories_cached([$term], false, 1, [$fixture['wordset_id']]);
            $this->assertSame('Un día en casa', $rows[0]['translation']);
            $this->assertSame('Quiz 54.1', $rows[0]['name']);
            $this->assertSame($term->slug, $rows[0]['slug']);
            $items = ll_tools_quiz_pages_rebuild_catalog_data(['wordset' => $wordset->slug]);
            $this->assertSame('Un día en casa', $items[0]['display_name']);
        } finally {
            $restore();
        }
        $this->assertSame('Quiz 54.1', ll_tools_get_category_display_name($term, $opts));
        $this->assertSame('Quiz 54.1', get_term($term->term_id)->name);
    }

    public function test_per_locale_names_take_precedence_over_the_legacy_single_translation(): void
    {
        $id = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Quiz 12.1']);
        update_term_meta($id, 'term_translation', 'Repaso');
        $opts = ['site_language' => 'es_ES', 'enable_translation' => true, 'target_language' => 'es'];
        $this->assertSame('Repaso', ll_tools_get_category_display_name($id, $opts));
        ll_tools_save_entity_translations('term', $id, ['es_ES' => ['name' => 'Los verbos']]);
        $this->assertSame('Los verbos', ll_tools_get_category_display_name($id, $opts));

        $post = self::factory()->post->create_and_get(['post_type' => 'll_content_lesson', 'post_title' => 'Quiz 12.1']);
        $this->assertSame('Quiz 12.1', ll_tools_get_lesson_display_title($post, ['locale' => 'es_ES']));
        ll_tools_save_entity_translations('post', $post->ID, ['es' => ['title' => 'Verbos en pasado']]);
        $this->assertSame('Verbos en pasado', ll_tools_get_lesson_display_title($post, ['locale' => 'es_ES']));
    }

    public function test_translated_lesson_browser_title_does_not_override_custom_titles_or_protected_pages(): void
    {
        $fixture = $this->createQuizPageFixture();
        $term = get_term($fixture['category_id'], 'word-category');
        $wordset = get_term($fixture['wordset_id'], 'wordset');
        $title = ll_tools_get_vocab_lesson_title($term, $wordset);
        $lesson = self::factory()->post->create_and_get([
            'post_type' => 'll_vocab_lesson', 'post_title' => $title, 'post_status' => 'publish',
            'meta_input' => [
                LL_TOOLS_VOCAB_LESSON_CATEGORY_META => $term->term_id,
                LL_TOOLS_VOCAB_LESSON_WORDSET_META => $wordset->term_id,
            ],
        ]);
        ll_tools_save_entity_translations('term', $term->term_id, ['es_ES' => ['name' => 'Un día en casa']]);
        $this->go_to('/?post_type=ll_vocab_lesson&p=' . $lesson->ID);
        $this->assertTrue(is_singular('ll_vocab_lesson'));
        $this->assertSame($title, ll_tools_vocab_lesson_document_title_parts(['title' => $title])['title']);
        $restore = ll_tools_flashcard_payload_enter_locale('es_ES');
        $this->assertIsCallable($restore);
        try {
            $parts = apply_filters('document_title_parts', ['title' => $title, 'site' => 'Example']);
            $this->assertStringContainsString('Un día en casa', $parts['title']);
            $this->assertSame('Example', $parts['site']);
            foreach (['wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title'] as $filter) {
                $this->assertSame($parts['title'] . ' - Example', apply_filters($filter, $title . ' - Example'));
                $this->assertSame('Manual', apply_filters($filter, 'Manual'));
            }
            $this->assertSame('Manual', ll_tools_vocab_lesson_document_title_parts(['title' => 'Manual'])['title']);
            $this->assertSame($title, get_the_title($lesson));
            get_queried_object()->post_password = 'locked';
            $this->assertSame($title, ll_tools_vocab_lesson_document_title_parts(['title' => $title])['title']);
        } finally {
            $restore();
        }
    }

    public function test_quiz_pages_data_uses_translated_category_display_name_without_warning(): void
    {
        $fixture = $this->createQuizPageFixture();

        $locale_prefix = strtolower(substr((string) get_locale(), 0, 2));
        if ($locale_prefix === '') {
            $locale_prefix = 'en';
        }

        update_term_meta($fixture['wordset_id'], LL_TOOLS_WORDSET_CATEGORY_TRANSLATION_ENABLED_META_KEY, '1');
        update_term_meta($fixture['wordset_id'], LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, $locale_prefix);
        update_term_meta($fixture['category_id'], 'term_translation', 'Translated Quiz Category');

        $wordset = get_term($fixture['wordset_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        $warnings = [];
        set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0) use (&$warnings): bool {
            if (in_array($severity, [E_WARNING, E_NOTICE, E_USER_WARNING, E_USER_NOTICE], true)) {
                $warnings[] = $message . ' @ ' . $file . ':' . $line;
                return true;
            }

            return false;
        });

        try {
            $items = ll_tools_quiz_pages_rebuild_catalog_data([
                'wordset' => $wordset->slug,
            ]);
        } finally {
            restore_error_handler();
        }

        $this->assertCount(1, $items);
        $item = $items[0];

        $this->assertSame('Translated Quiz Category', (string) ($item['translation'] ?? ''));
        $this->assertSame('Translated Quiz Category', (string) ($item['display_name'] ?? ''));
        $this->assertSame($fixture['page_id'], (int) ($item['post_id'] ?? 0));

        $warning_text = implode("\n", $warnings);
        $this->assertStringNotContainsString('enable_translation', $warning_text);
    }

    /**
     * @return array{wordset_id:int,category_id:int,page_id:int}
     */
    private function createQuizPageFixture(): array
    {
        $wordset = wp_insert_term('Quiz Page Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Raw Quiz Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));

        $wordset_id = (int) ($wordset['term_id'] ?? 0);
        $category_id = (int) ($category['term_id'] ?? 0);

        update_term_meta($category_id, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_title');

        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Quiz Page Fixture',
        ]);
        update_post_meta($page_id, '_ll_tools_word_category_id', $category_id);

        $recording_type = term_exists('isolation', 'recording_type');
        if (is_array($recording_type) && !empty($recording_type['term_id'])) {
            $recording_type_id = (int) $recording_type['term_id'];
        } elseif (is_int($recording_type) && $recording_type > 0) {
            $recording_type_id = $recording_type;
        } else {
            $created_recording_type = wp_insert_term('Isolation', 'recording_type', ['slug' => 'isolation']);
            $this->assertFalse(is_wp_error($created_recording_type));
            $this->assertIsArray($created_recording_type);
            $recording_type_id = (int) ($created_recording_type['term_id'] ?? 0);
        }

        for ($index = 1; $index <= 5; $index++) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => 'Quiz Word ' . $index,
            ]);

            wp_set_post_terms($word_id, [$category_id], 'word-category', false);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
            update_post_meta($word_id, 'word_translation', 'Quiz Translation ' . $index);

            $audio_post_id = self::factory()->post->create([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $word_id,
                'post_title' => 'Quiz Audio ' . $index,
            ]);
            update_post_meta($audio_post_id, 'audio_file_path', '/wp-content/uploads/quiz-audio-' . $index . '.mp3');
            wp_set_post_terms($audio_post_id, [$recording_type_id], 'recording_type', false);
        }

        return [
            'wordset_id' => $wordset_id,
            'category_id' => $category_id,
            'page_id' => (int) $page_id,
        ];
    }
}
