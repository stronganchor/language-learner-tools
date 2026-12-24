<?php
declare(strict_types=1);

final class WordTextCanonicalFieldsTest extends LL_Tools_TestCase
{
    public function test_legacy_translation_add_update_and_delete_are_retryable_during_a_locale_edit(): void
    {
        $wordset = $this->createTerm('wordset', 'Legacy editor', 'legacy-editor');
        update_term_meta($wordset, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, 'English');
        $word = (int) self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        wp_set_object_terms($word, [$wordset], 'wordset');
        ll_tools_update_word_translation_for_locale($word, 'de', 'Weg', false);
        $lease = ll_tools_mutation_job_acquire('word_translation_map', (string) $word);
        $this->assertNotWPError($lease);
        try {
            $this->assertFalse(add_post_meta($word, 'word_translation', 'Path'));
            $this->assertFalse(metadata_exists('post', $word, 'word_translation'));
        } finally {
            ll_tools_mutation_job_release($lease);
        }
        $this->assertNotFalse(add_post_meta($word, 'word_translation', 'Path'));
        $lease = ll_tools_mutation_job_acquire('word_translation_map', (string) $word);
        $this->assertNotWPError($lease);
        try {
            $this->assertFalse(update_post_meta($word, 'word_translation', 'Road'));
            $this->assertFalse(delete_post_meta($word, 'word_translation'));
            $this->assertSame('Path', get_post_meta($word, 'word_translation', true));
            $this->assertSame(['de' => 'Weg', 'en' => 'Path'], ll_tools_get_word_translation_map($word));
        } finally {
            ll_tools_mutation_job_release($lease);
        }
        $this->assertTrue(update_post_meta($word, 'word_translation', 'Road'));
        $this->assertSame(['de' => 'Weg', 'en' => 'Road'], ll_tools_get_word_translation_map($word));
        $this->assertTrue(delete_post_meta($word, 'word_translation'));
        $this->assertSame(['de' => 'Weg'], ll_tools_get_word_translation_map($word));
    }

    public function test_legacy_write_can_finish_after_overlapping_edit_without_replaying_superseded_text(): void
    {
        global $wp_filter;
        $wordset = $this->createTerm('wordset', 'Overlap', 'translation-overlap');
        update_term_meta($wordset, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, 'English');
        $word = (int) self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        wp_set_object_terms($word, [$wordset], 'wordset');
        update_post_meta($word, 'word_translation', 'First');
        $lease = null;
        $overlap = static function ($meta_id, $id, $key) use ($word, &$lease) {
            if ($id === $word && $key === 'word_translation') {
                $lease = ll_tools_mutation_job_acquire('word_translation_map', (string) $word);
            }
        };
        // Capture the retry without running unrelated WordPress shutdown tasks.
        $original = $wp_filter['shutdown'];
        $deferred = new WP_Hook();
        $wp_filter['shutdown'] = $deferred;
        add_action('update_post_meta', $overlap, 10, 3);
        try {
            $this->assertTrue(update_post_meta($word, 'word_translation', 'Second'));
            $this->assertIsArray($lease);
            $this->assertSame('First', ll_tools_get_word_translation_map($word)['en']);
        } finally {
            remove_action('update_post_meta', $overlap);
            $wp_filter['shutdown'] = $original;
            if (is_array($lease)) {
                ll_tools_mutation_job_release($lease);
            }
        }
        $deferred->do_action([]);
        $this->assertSame('Second', ll_tools_get_word_translation_map($word)['en']);
        update_post_meta($word, 'word_translation', 'Latest');
        $deferred->do_action([]);
        $this->assertSame('Latest', ll_tools_get_word_translation_map($word)['en']);
    }

    public function test_locale_edits_refresh_stale_metadata_and_retry_without_losing_another_language(): void
    {
        global $wpdb;
        $word = (int) self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        $key = LL_TOOLS_WORD_TRANSLATIONS_META_KEY;
        update_post_meta($word, $key, ['de' => 'Weg']);
        get_post_meta($word);
        $stale = wp_cache_get($word, 'post_meta');
        update_post_meta($word, $key, ['de' => 'Pfad']);
        wp_cache_set($word, $stale, 'post_meta');
        $this->assertSame(['de' => 'Weg'], ll_tools_get_word_translation_map($word));
        $expected = ['de' => 'Pfad', 'en' => 'Path\\road'];
        $this->assertSame($expected, ll_tools_update_word_translation_for_locale($word, 'en', 'Path\\road', false, $saved));
        $this->assertTrue($saved);

        $lease = ll_tools_mutation_job_acquire('word_translation_map', (string) $word);
        $this->assertNotWPError($lease);
        try {
            $this->assertSame($expected, ll_tools_update_word_translation_for_locale($word, 'de', '', false, $saved));
            $this->assertFalse($saved);
        } finally {
            ll_tools_mutation_job_release($lease);
        }

        $fail = static fn(string $sql) => str_contains($sql, "FROM {$wpdb->postmeta} WHERE post_id IN")
            ? 'SELECT * FROM ll_tools_missing_translation_meta' : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            ll_tools_update_word_translation_for_locale($word, 'de', 'Straße', false, $saved);
            $this->assertFalse($saved);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame($expected, ll_tools_get_word_translation_map($word));
        $this->assertSame(['en' => 'Path\\road'], ll_tools_update_word_translation_for_locale($word, 'de', '', false, $saved));
        $this->assertTrue($saved);
    }

    public function test_canonical_target_and_locale_translation_map_drive_display_text(): void
    {
        $wordset_id = $this->createTerm('wordset', 'Canonical Text Wordset', 'canonical-text-wordset');
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY, 'translation');
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, 'Turkish');

        $category_id = $this->createTerm('word-category', 'Canonical Text Category', 'canonical-text-category');
        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Legacy helper title',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'Legacy target text');
        update_post_meta($word_id, 'word_english_meaning', 'Legacy helper title');
        update_post_meta($word_id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, 'Zazaki canonical');
        update_post_meta($word_id, LL_TOOLS_WORD_TRANSLATIONS_META_KEY, [
            'tr' => 'Turkish helper',
            'en' => 'English helper',
        ]);

        $display = ll_tools_word_grid_resolve_display_text($word_id);
        $this->assertSame('Zazaki canonical', (string) ($display['word_text'] ?? ''));
        $this->assertSame('Turkish helper', (string) ($display['translation_text'] ?? ''));
        $this->assertTrue((bool) ($display['store_in_title'] ?? false));

        $display_map = ll_tools_get_word_display_text_map([$word_id]);
        $this->assertSame('Zazaki canonical', (string) ($display_map[$word_id]['word_text'] ?? ''));
        $this->assertSame('Turkish helper', (string) ($display_map[$word_id]['translation_text'] ?? ''));

        $english_parts = ll_tools_get_word_text_parts($word_id, 'en');
        $this->assertSame('Zazaki canonical', (string) ($english_parts['word_text'] ?? ''));
        $this->assertSame('English helper', (string) ($english_parts['translation_text'] ?? ''));

        $game_texts = ll_tools_wordset_games_resolve_unscramble_display_texts([
            'id' => $word_id,
            'wordset_ids' => [$wordset_id],
        ]);
        $this->assertSame('Zazaki canonical', (string) ($game_texts['answer_text'] ?? ''));
        $this->assertSame('Turkish helper', (string) ($game_texts['translation_text'] ?? ''));
    }

    public function test_translation_title_falls_back_without_a_default_locale_only_for_legacy_words(): void
    {
        $wordset_id = $this->createTerm('wordset', 'Legacy Translation Titles', 'legacy-translation-titles');
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY, 'translation');
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, '');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Slippery',
        ]);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'Gij');

        $legacy = ll_tools_get_word_text_parts($word_id);
        $this->assertSame('', $legacy['default_translation_locale']);
        $this->assertSame('Gij', $legacy['target_text']);
        $this->assertSame('Slippery', $legacy['translation_text']);

        $display_map = ll_tools_get_word_display_text_map([$word_id]);
        $this->assertSame('Gij', $display_map[$word_id]['word_text']);
        $this->assertSame('Slippery', $display_map[$word_id]['translation_text']);

        $canonical_only = ll_tools_get_word_text_parts($word_id, null, false);
        $this->assertSame('', $canonical_only['target_text']);
        $this->assertSame('', $canonical_only['translation_text']);

        update_post_meta($word_id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, 'Gij');
        $canonical = ll_tools_get_word_text_parts($word_id);
        $this->assertSame('Gij', $canonical['target_text']);
        $this->assertSame('', $canonical['translation_text']);

        update_post_meta($word_id, LL_TOOLS_WORD_TRANSLATIONS_META_KEY, ['en' => 'English helper']);
        $this->assertSame('English helper', ll_tools_get_word_text_parts($word_id, 'en', false)['translation_text']);
    }

    public function test_quiz_displays_a_legacy_translation_title_without_a_configured_translation_locale(): void
    {
        $wordset = $this->createTerm('wordset', 'Legacy Quiz Wordset', 'legacy-quiz-wordset');
        update_term_meta($wordset, LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY, 'translation');
        $word = self::factory()->post->create(['post_type' => 'words', 'post_title' => 'Slippery', 'post_status' => 'draft']);
        wp_set_object_terms($word, [$wordset], 'wordset');
        update_post_meta($word, 'word_translation', 'Gij');
        $this->assertFalse(metadata_exists('post', $word, LL_TOOLS_WORD_TARGET_TEXT_META_KEY));
        $display = ll_tools_get_word_display_text_map([$word]);
        $this->assertSame('Gij', $display[$word]['word_text']);
        $this->assertSame('Slippery', $display[$word]['translation_text']);
    }

    public function test_canonical_writers_do_not_swap_target_and_default_translation(): void
    {
        $wordset_id = $this->createTerm('wordset', 'Canonical Writer Wordset', 'canonical-writer-wordset');
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY, 'translation');
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, 'Turkish');

        $category_id = $this->createTerm('word-category', 'Canonical Writer Category', 'canonical-writer-category');
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Old helper title',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'Old target text');
        update_post_meta($word_id, 'word_english_meaning', 'Old helper title');

        $target = 'New Zazaki \\ target';
        $text_result = ll_tools_cli_update_word_text($word_id, $target);
        $this->assertFalse(is_wp_error($text_result));
        ll_tools_cli_update_word_translation($word_id, 'Yeni Turkce helper');

        $this->assertSame($target, (string) get_post_meta($word_id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, true));
        $this->assertSame($target, get_the_title($word_id));
        $this->assertSame('Yeni Turkce helper', (string) get_post_meta($word_id, 'word_translation', true));

        $translations = get_post_meta($word_id, LL_TOOLS_WORD_TRANSLATIONS_META_KEY, true);
        $this->assertIsArray($translations);
        $this->assertSame('Yeni Turkce helper', (string) ($translations['tr'] ?? ''));

        $display = ll_tools_word_grid_resolve_display_text($word_id);
        $this->assertSame($target, (string) ($display['word_text'] ?? ''));
        $this->assertSame('Yeni Turkce helper', (string) ($display['translation_text'] ?? ''));
    }

    private function createTerm(string $taxonomy, string $name, string $slug): int
    {
        $created = wp_insert_term($name, $taxonomy, ['slug' => $slug]);
        $this->assertFalse(is_wp_error($created));
        $this->assertIsArray($created);

        return (int) $created['term_id'];
    }

    public function test_failed_target_write_preserves_the_previous_title(): void
    {
        $word = self::factory()->post->create(['post_type' => 'words', 'post_title' => 'Original']);
        $deny = static fn($check, $id, $key) => $id === $word && $key === LL_TOOLS_WORD_TARGET_TEXT_META_KEY ? false : $check;
        add_filter('update_post_metadata', $deny, 10, 3);
        try {
            $this->assertWPError(ll_tools_update_word_target_text($word, 'New target'));
            $this->assertSame('Original', get_post($word)->post_title);
            $this->assertSame('', ll_tools_get_word_target_text($word, false));
        } finally {
            remove_filter('update_post_metadata', $deny);
        }
        $this->assertNotWPError(ll_tools_update_word_target_text($word, 'New target'));
        $this->assertSame('New target', get_post($word)->post_title);
    }
}
