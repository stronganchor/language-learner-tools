<?php
declare(strict_types=1);

final class VocabLessonActivitiesTest extends LL_Tools_TestCase
{
    private function fixture(): array
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $wordset = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $wordset, $category);
        update_term_meta($category, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category, 'll_quiz_option_type', 'text_translation');
        $lesson = (int) self::factory()->post->create(['post_type' => 'll_vocab_lesson', 'post_status' => 'publish']);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category);
        for ($i = 0; $i < 5; $i++) {
            $word = (int) self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Exercise prompt ' . $i]);
            wp_set_object_terms($word, [$wordset], 'wordset');
            wp_set_object_terms($word, [$category], 'word-category');
            update_post_meta($word, 'word_translation', 'PRIVATE ANSWER KEY ' . $i);
            update_post_meta($word, 'translation', 'PRIVATE ANSWER KEY ' . $i);
        }
        return compact('wordset', 'category', 'lesson', 'word');
    }

    private function request(array $f, array $extra = []): array
    {
        return array_merge([
            'll_vocab_lesson_category_settings_action' => 'save',
            'll_vocab_lesson_category_settings_lesson_id' => (string) $f['lesson'],
            'll_vocab_lesson_category_settings_wordset_id' => (string) $f['wordset'],
            'll_vocab_lesson_category_settings_category_id' => (string) $f['category'],
            'll_vocab_lesson_category_settings_nonce' => wp_create_nonce('ll_vocab_lesson_category_settings_' . $f['lesson']),
            'll_vocab_lesson_quiz_prompt_type' => 'text_title',
            'll_vocab_lesson_quiz_option_type' => 'text_translation',
            'll_vocab_lesson_activity_settings_present' => '1',
            'll_vocab_lesson_enabled_modes' => ['practice'],
            'll_vocab_lesson_embedded_mode' => 'practice',
        ], $extra);
    }

    public function test_defaults_keep_overview_but_no_audio_hides_listen(): void
    {
        $f = $this->fixture();
        $this->assertSame('', ll_tools_get_vocab_lesson_games_url($f['lesson']));
        $this->assertSame('', ll_tools_get_vocab_lesson_embedded_mode($f['lesson']));
        $this->assertContains('learning', ll_tools_get_vocab_lesson_activity_settings($f['lesson'])['enabled_modes']);
        $this->assertContains('practice', ll_tools_get_vocab_lesson_available_modes($f['lesson']));
        $this->assertNotContains('listening', ll_tools_get_vocab_lesson_available_modes($f['lesson']));
        $this->assertNotContains('self-check', ll_tools_get_vocab_lesson_available_modes($f['lesson']));
    }

    public function test_guest_gets_one_link_to_the_wordsets_games_for_this_picture_lesson(): void
    {
        $f = $this->fixture();
        update_term_meta($f['category'], 'll_quiz_prompt_type', 'audio');
        update_term_meta($f['category'], 'll_quiz_option_type', 'image');
        update_term_meta($f['category'], LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['bubble-pop']);
        update_term_meta($f['wordset'], 'll_tools_picture_games_starter_category_id', $f['category']);
        $words = get_objects_in_term($f['category'], 'word-category');
        foreach ($words as $word) {
            if (get_post_type($word) !== 'words') { continue; }
            $image = self::factory()->post->create([
                'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit',
            ]);
            update_post_meta($image, '_wp_attached_file', '2026/12/lesson-' . $word . '.jpg');
            set_post_thumbnail($word, $image);
            $clip = self::factory()->post->create([
                'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word,
            ]);
            wp_set_object_terms($clip, ['isolation'], 'recording_type');
            update_post_meta($clip, 'audio_file_path', '/wp-content/uploads/lesson-' . $word . '.mp3');
            update_post_meta($clip, 'recording_text', get_the_title($word));
        }
        wp_set_current_user(0);
        $this->go_to('/?post_type=ll_vocab_lesson&p=' . $f['lesson']);
        ob_start();
        include LL_TOOLS_BASE_PATH . '/templates/vocab-lesson-template.php';
        $html = (string) ob_get_clean();
        $base = ll_tools_get_wordset_page_view_url(get_term($f['wordset'], 'wordset'), 'games');
        $url = add_query_arg('ll_game_category', $f['category'], $base);
        $this->assertSame(1, substr_count($html, 'class="ll-vocab-lesson-games" href="' . esc_url($url) . '"'));
        $this->assertStringContainsString('class="ll-vocab-lesson-games__icon"', $html);
        update_term_meta($f['category'], LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        $this->assertSame('', ll_tools_get_vocab_lesson_games_url($f['lesson']));
    }

    public function test_one_mapped_activity_is_shared_by_guest_cards_and_linked_lesson_pages(): void
    {
        $f = $this->fixture();
        $card = ['id' => $f['category'], 'wordset_id' => $f['wordset'], 'name' => 'Places', 'count' => 5];
        $content = (int) self::factory()->post->create(['post_type' => 'll_content_lesson', 'post_status' => 'publish']);
        update_post_meta($content, LL_TOOLS_CONTENT_LESSON_WORDSET_META, $f['wordset']);
        update_post_meta($content, LL_TOOLS_CONTENT_LESSON_CATEGORY_IDS_META, [$f['category']]);
        update_term_meta($f['wordset'], 'll_tools_lesson_activities', [
            'map-labels' => ['categories' => [$f['category']], 'map' => 'biblical-geography'],
        ]);
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $marker = 'data-ll-lesson-activity="map-labels"';
        $html = ll_tools_wordset_page_render_category_card($card);
        $this->assertStringContainsString('data-mode="practice"', $html);
        $this->assertStringContainsString('ll-lesson-activity--chip', $html);
        $this->assertSame(1, substr_count($html, $marker));
        $this->assertStringContainsString('ll_activity_lesson=' . $f['lesson'], $html);
        $this->assertStringNotContainsString('ll-lesson-activity--banner', $html);
        foreach ([['is_public' => false], ['hidden' => true], ['is_virtual_category' => true], ['deletion_status' => 'running']] as $changes) {
            $this->assertStringNotContainsString($marker, ll_tools_wordset_page_render_category_card($changes + $card));
        }
        $this->assertStringNotContainsString($marker, ll_tools_wordset_page_render_category_card($card, ['manage_hidden' => true]));
        $this->assertSame(1, substr_count(ll_tools_render_lesson_activity_banners($f['wordset'], [$f['category'], $f['category']]), $marker));
        foreach (['vocab' => $f['lesson'], 'content' => $content] as $type => $post_id) {
            $this->go_to('/?post_type=ll_' . $type . '_lesson&p=' . $post_id);
            ob_start();
            include LL_TOOLS_BASE_PATH . '/templates/' . $type . '-lesson-template.php';
            $page = (string) ob_get_clean();
            $this->assertSame(1, substr_count($page, $marker), $type);
            $this->assertStringContainsString('ll-lesson-activity--banner', $page);
            $this->assertStringContainsString('ll_activity_lesson=' . $f['lesson'], $page);
            $this->assertSame($type === 'content', str_contains($page, 'll_activity_from=' . $content));
        }
        $this->assertSame($content, ll_tools_lesson_map_return_lesson($f['lesson'], ['ll_activity_from' => (string) $content]));
        foreach ([null, [$content], 'http://example.org/', $f['lesson']] as $bad) {
            $this->assertSame($f['lesson'], ll_tools_lesson_map_return_lesson($f['lesson'], ['ll_activity_from' => $bad]));
        }
        update_post_meta($content, LL_TOOLS_CONTENT_LESSON_CATEGORY_IDS_META, []);
        $this->assertSame($f['lesson'], ll_tools_lesson_map_return_lesson($f['lesson'], ['ll_activity_from' => $content]));
    }

    public function test_level_card_keeps_the_video_and_direct_launch_but_omits_per_quiz_buttons(): void
    {
        $f = $this->fixture();
        $course = $f['wordset'];
        $cat = $f['category'];
        $content = (int) self::factory()->post->create(['post_type' => 'll_content_lesson', 'post_status' => 'publish']);
        update_post_meta($content, LL_TOOLS_CONTENT_LESSON_WORDSET_META, $course);
        update_post_meta($content, LL_TOOLS_CONTENT_LESSON_CATEGORY_IDS_META, [$cat]);
        $setting = ['categories' => [$cat], 'map' => 'biblical-geography', 'placement' => 'level-card', 'quiz_number' => '55.5'];
        update_term_meta($course, 'll_tools_lesson_activities', ['map-labels' => $setting]);
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $card = ['id' => $cat, 'wordset_id' => $course, 'name' => 'Places', 'count' => 5];
        $links = ll_tools_wordset_page_card_activities($card);
        $this->assertCount(1, $links);
        $this->assertSame('level-card', $links[0]['placement']);
        $this->assertSame('Quiz 55.5', $links[0]['title']);
        $this->assertStringEndsWith('lesson-maps/nile.webp', $links[0]['image']);
        $this->assertStringNotContainsString('data-ll-lesson-activity', ll_tools_wordset_page_render_category_card($card));
        $this->assertSame('', ll_tools_render_lesson_activity_banners($course, [$cat]));
        $this->assertSame(1, substr_count(ll_tools_render_lesson_activity_banners($course, [$cat, $cat], $content), 'data-ll-lesson-activity'));
        parse_str(wp_parse_url($links[0]['url'], PHP_URL_QUERY), $query);
        $this->assertSame($f['lesson'], ll_tools_lesson_map_target($query));
        $this->assertStringEndsWith('#ll-level-55', ll_tools_lesson_map_options($f['lesson'], 55)['returnUrl']);
        $this->assertSame(get_permalink($content), ll_tools_lesson_map_options($content, 55)['returnUrl']);
        $setting['quiz_number'] = '<script>';
        update_term_meta($course, 'll_tools_lesson_activities', ['map-labels' => $setting]);
        $this->assertSame('Label the map', ll_tools_wordset_page_card_activities($card)[0]['title']);
    }

    public function test_self_check_needs_reviewed_isolation_audio_in_the_lesson_and_must_be_enabled(): void
    {
        $f = $this->fixture();
        $clip = (int) self::factory()->post->create([
            'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $f['word'],
        ]);
        wp_set_object_terms($clip, ['isolation'], 'recording_type');
        update_post_meta($clip, 'audio_file_path', '/wp-content/uploads/lesson.mp3');
        $modes = ll_tools_get_vocab_lesson_available_modes($f['lesson']);
        $this->assertContains('listening', $modes);
        $this->assertNotContains('self-check', $modes);
        $this->assertSame('', ll_tools_get_vocab_lesson_activity_embed_url($f['lesson'], 'self-check'));

        update_post_meta($clip, 'recording_text', 'Reviewed word');
        update_post_meta($clip, 'll_auto_transcription_review_fields', ['recording_text' => true]);
        $this->assertNotContains('self-check', ll_tools_get_vocab_lesson_available_modes($f['lesson']));
        delete_post_meta($clip, 'll_auto_transcription_review_fields');
        $this->assertContains('self-check', ll_tools_get_vocab_lesson_available_modes($f['lesson']));

        $other = $this->fixture();
        wp_set_object_terms($f['word'], [$other['category']], 'word-category', true);
        $this->assertNotContains('self-check', ll_tools_get_vocab_lesson_available_modes($other['lesson']));
        update_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, ['enabled_modes' => ['practice', 'listening']]);
        $this->assertNotContains('self-check', ll_tools_get_vocab_lesson_available_modes($f['lesson']));
    }

    public function test_wordset_card_self_check_requires_both_support_and_a_reviewed_short_recording(): void
    {
        $f = $this->fixture();
        $clip = (int) self::factory()->post->create([
            'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $f['word'],
        ]);
        wp_set_object_terms($clip, ['isolation'], 'recording_type');
        update_post_meta($clip, 'audio_file_path', '/wp-content/uploads/lesson.mp3');

        $assert_card = function (bool $expected, bool $configured = true) use ($f): void {
            $cards = ll_tools_wordset_page_hydrate_mixed_card_previews([['type' => 'category', 'data' => [
                'id' => $f['category'], 'wordset_id' => $f['wordset'], 'name' => 'Exercise', 'count' => 5,
                'preview_deferred' => true, 'listening_supported' => true, 'self_check_supported' => $configured,
            ]]]);
            $category = $cards[0]['data'];
            $this->assertSame($expected, $category['self_check_supported']);
            $html = ll_tools_wordset_page_render_category_card($category);
            $this->assertStringContainsString('data-mode="practice"', $html);
            $this->assertStringContainsString('data-mode="listening"', $html);
            $this->assertSame($expected, str_contains($html, 'data-mode="self-check"'));
        };

        $assert_card(false);
        update_post_meta($clip, 'recording_text', 'Reviewed short word');
        update_post_meta($clip, 'll_auto_transcription_review_fields', ['recording_text' => true]);
        $assert_card(false);
        delete_post_meta($clip, 'll_auto_transcription_review_fields');
        $assert_card(true);
        $assert_card(false, false);
    }

    public function test_scoped_settings_save_and_legacy_requests_preserve_them(): void
    {
        $f = $this->fixture();
        $result = ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f));
        $this->assertIsArray($result);
        $this->assertSame(['enabled_modes' => ['practice'], 'embedded_mode' => 'practice'], ll_tools_get_vocab_lesson_activity_settings($f['lesson']));
        $this->assertSame(['practice'], $result['available_modes']);
        $this->assertStringContainsString('lesson_id=' . $f['lesson'], $result['embedded_url']);
        $legacy = $this->request($f);
        unset($legacy['ll_vocab_lesson_activity_settings_present'], $legacy['ll_vocab_lesson_enabled_modes'], $legacy['ll_vocab_lesson_embedded_mode']);
        $this->assertIsArray(ll_tools_save_vocab_lesson_category_settings_from_request($legacy));
        $this->assertSame('practice', ll_tools_get_vocab_lesson_embedded_mode($f['lesson']));
    }

    public function test_embed_url_uses_canonical_permalink_slash_before_query_arguments(): void
    {
        global $wp_rewrite;
        $f = $this->fixture();
        $category = get_term($f['category'], 'word-category');
        $previous = $wp_rewrite->use_trailing_slashes;
        try {
            foreach ([true, false] as $trailing_slash) {
                $wp_rewrite->use_trailing_slashes = $trailing_slash;
                $url = ll_tools_get_vocab_lesson_activity_embed_url($f['lesson'], 'practice');
                $expected = home_url('/embed/' . $category->slug . ($trailing_slash ? '/' : ''));
                $this->assertSame(wp_parse_url($expected, PHP_URL_PATH), wp_parse_url($url, PHP_URL_PATH));
                parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
                $this->assertSame('practice', $query['mode']);
                $this->assertSame((string) $f['lesson'], $query['lesson_id']);
                $this->assertSame('vocab_lesson', $query['ll_context']);
                $this->assertSame(get_term($f['wordset'], 'wordset')->slug, $query['wordset']);
            }
        } finally {
            $wp_rewrite->use_trailing_slashes = $previous;
        }
    }

    public function test_invalid_modes_and_disabled_primary_are_rejected_before_writes(): void
    {
        $f = $this->fixture();
        foreach ([[], ['practice', 'unknown'], [['practice']]] as $modes) {
            $this->assertWPError(ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, ['ll_vocab_lesson_enabled_modes' => $modes])));
        }
        $this->assertWPError(ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, ['ll_vocab_lesson_embedded_mode' => 'listening'])));
        $this->assertSame('', get_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, true));
    }

    public function test_nonce_permission_and_exact_lesson_scope_are_required(): void
    {
        $f = $this->fixture();
        $this->assertWPError(ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, ['ll_vocab_lesson_category_settings_nonce' => 'bad'])));
        $this->assertWPError(ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, ['ll_vocab_lesson_category_settings_wordset_id' => '987654'])));
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->assertWPError(ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f)));
        $this->assertSame('', get_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, true));
    }

    public function test_nontransactional_postmeta_fails_before_category_or_lesson_write(): void
    {
        $f = $this->fixture();
        add_filter('ll_tools_vocab_lesson_activity_settings_storage_is_transactional', '__return_false');
        try {
            $result = ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, ['ll_vocab_lesson_quiz_prompt_type' => 'text_translation']));
            $this->assertWPError($result);
            $this->assertSame('transaction_storage', ll_tools_get_vocab_lesson_category_settings_error_code($result));
            $this->assertSame('text_title', get_term_meta($f['category'], 'll_quiz_prompt_type', true));
            $this->assertSame('', get_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, true));
            $this->assertSame(0, ll_tools_get_vocab_lesson_category_settings_revision($f['category']));
        } finally { remove_filter('ll_tools_vocab_lesson_activity_settings_storage_is_transactional', '__return_false'); }
    }

    public function test_nontransactional_postmeta_allows_category_edits_with_unchanged_default_activities(): void
    {
        $f = $this->fixture();
        $defaults = ll_tools_get_vocab_lesson_activity_settings($f['lesson']);
        $activity_writes = 0;
        $engine_checks = 0;
        $observe_write = static function ($value, $object_id, $meta_key) use ($f, &$activity_writes) {
            if ($object_id === $f['lesson'] && $meta_key === LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META) { $activity_writes++; }
            return $value;
        };
        $nontransactional = static function () use (&$engine_checks): bool { $engine_checks++; return false; };
        add_filter('update_post_metadata', $observe_write, 10, 3);
        add_filter('ll_tools_vocab_lesson_activity_settings_storage_is_transactional', $nontransactional);
        try {
            $result = ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, [
                'll_vocab_lesson_quiz_prompt_type' => 'text_translation',
                'll_vocab_lesson_enabled_modes' => $defaults['enabled_modes'],
                'll_vocab_lesson_embedded_mode' => $defaults['embedded_mode'],
            ]));
            $this->assertIsArray($result);
            $this->assertSame('text_translation', get_term_meta($f['category'], 'll_quiz_prompt_type', true));
            $this->assertSame($defaults, $result['activity_settings']);
            $this->assertFalse(metadata_exists('post', $f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META));
            $this->assertSame(0, $activity_writes);
            $this->assertSame(0, $engine_checks);
            $this->assertSame(1, $result['revision']);
        } finally {
            remove_filter('update_post_metadata', $observe_write, 10);
            remove_filter('ll_tools_vocab_lesson_activity_settings_storage_is_transactional', $nontransactional);
        }
    }

    public function test_nontransactional_postmeta_preserves_unchanged_stored_activities(): void
    {
        $f = $this->fixture();
        $stored = ['enabled_modes' => ['practice'], 'embedded_mode' => 'practice'];
        update_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, $stored);
        $activity_writes = 0;
        $observe_write = static function ($value, $object_id, $meta_key) use ($f, &$activity_writes) {
            if ($object_id === $f['lesson'] && $meta_key === LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META) { $activity_writes++; }
            return $value;
        };
        add_filter('update_post_metadata', $observe_write, 10, 3);
        add_filter('ll_tools_vocab_lesson_activity_settings_storage_is_transactional', '__return_false');
        try {
            $result = ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, ['ll_vocab_lesson_quiz_prompt_type' => 'text_translation']));
            $this->assertIsArray($result);
            $this->assertSame($stored, get_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, true));
            $this->assertSame($stored, $result['activity_settings']);
            $this->assertSame(0, $activity_writes);
            $this->assertSame('text_translation', get_term_meta($f['category'], 'll_quiz_prompt_type', true));
        } finally {
            remove_filter('update_post_metadata', $observe_write, 10);
            remove_filter('ll_tools_vocab_lesson_activity_settings_storage_is_transactional', '__return_false');
        }
    }

    public function test_activity_comparison_read_failure_refuses_category_edits(): void
    {
        global $wpdb;
        $f = $this->fixture();
        $defaults = ll_tools_get_vocab_lesson_activity_settings($f['lesson']);
        $failed_reads = 0;
        $fail_read = static function ($query) use (&$failed_reads): string {
            if (strpos($query, 'SELECT meta_value FROM ') === 0 && strpos($query, LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META) !== false) {
                $failed_reads++;
                return 'SELECT meta_value FROM ll_tools_test_missing_activity_settings_table';
            }
            return $query;
        };
        $previous_suppress = $wpdb->suppress_errors(true);
        add_filter('query', $fail_read);
        try {
            $result = ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, [
                'll_vocab_lesson_quiz_prompt_type' => 'text_translation',
                'll_vocab_lesson_enabled_modes' => $defaults['enabled_modes'],
                'll_vocab_lesson_embedded_mode' => $defaults['embedded_mode'],
            ]));
            $this->assertWPError($result);
            $this->assertSame('activity_settings_source', ll_tools_get_vocab_lesson_category_settings_error_code($result));
            $this->assertSame(1, $failed_reads);
            $this->assertSame('text_title', get_term_meta($f['category'], 'll_quiz_prompt_type', true));
            $this->assertFalse(metadata_exists('post', $f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META));
            $this->assertSame(0, ll_tools_get_vocab_lesson_category_settings_revision($f['category']));
        } finally {
            remove_filter('query', $fail_read);
            $wpdb->suppress_errors($previous_suppress);
            $wpdb->last_error = '';
        }
    }

    public function test_activity_noop_compares_effective_values_without_rewriting_legacy_storage(): void
    {
        $f = $this->fixture();
        $stored = ['enabled_modes' => ['practice', 'learning', 'retired-mode'], 'embedded_mode' => 'practice'];
        update_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, $stored);
        add_filter('ll_tools_vocab_lesson_activity_settings_storage_is_transactional', '__return_false');
        try {
            $result = ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, [
                'll_vocab_lesson_enabled_modes' => ['learning', 'practice'],
            ]));
            $this->assertIsArray($result);
            $this->assertSame(['enabled_modes' => ['learning', 'practice'], 'embedded_mode' => 'practice'], $result['activity_settings']);
            $this->assertSame($stored, get_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, true));
        } finally { remove_filter('ll_tools_vocab_lesson_activity_settings_storage_is_transactional', '__return_false'); }
    }

    public function test_failed_lesson_write_rolls_back_category_changes(): void
    {
        $f = $this->fixture();
        $block = static function ($value, $object_id, $meta_key) use ($f) {
            return $object_id === $f['lesson'] && $meta_key === LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META ? false : $value;
        };
        add_filter('update_post_metadata', $block, 10, 3);
        try {
            $result = ll_tools_save_vocab_lesson_category_settings_from_request($this->request($f, ['ll_vocab_lesson_quiz_prompt_type' => 'text_translation']));
            $this->assertWPError($result);
            $this->assertSame('text_title', get_term_meta($f['category'], 'll_quiz_prompt_type', true));
            $this->assertSame('', get_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, true));
        } finally { remove_filter('update_post_metadata', $block, 10); }
    }

    public function test_embedded_page_omits_answer_grid_and_retains_staff_controls(): void
    {
        $f = $this->fixture();
        update_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, ['enabled_modes' => ['practice'], 'embedded_mode' => 'practice']);
        $this->go_to('/?post_type=ll_vocab_lesson&p=' . $f['lesson']);
        ob_start();
        include LL_TOOLS_BASE_PATH . '/templates/vocab-lesson-template.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('data-ll-lesson-activity-frame', $html);
        $this->assertStringContainsString('data-iframe-state="loading"', $html);
        $this->assertStringContainsString('ll-tools-iframe-state ll-tools-iframe-state--loading', $html);
        $this->assertStringContainsString('ll-tools-iframe-loading-status screen-reader-text', $html);
        $this->assertContains('ll-quiz-pages-js', wp_scripts()->registered['ll-tools-vocab-lesson-page']->deps);
        $this->assertSame(1, preg_match('/<iframe[^>]+data-ll-lesson-activity-frame[^>]+src="([^"]+)"/', $html, $frame));
        $iframe_url = html_entity_decode($frame[1], ENT_QUOTES, 'UTF-8');
        $this->assertSame(ll_tools_get_vocab_lesson_activity_embed_url($f['lesson'], 'practice'), $iframe_url);
        $this->assertSame(
            wp_parse_url(home_url(user_trailingslashit('/embed/' . get_term($f['category'], 'word-category')->slug)), PHP_URL_PATH),
            wp_parse_url($iframe_url, PHP_URL_PATH)
        );
        $this->assertStringContainsString('lesson_id=' . $f['lesson'], $html);
        $this->assertStringContainsString('name="ll_vocab_lesson_enabled_modes[]"', $html);
        $this->assertStringNotContainsString('data-ll-vocab-lesson-grid-shell', $html);
        $this->assertStringNotContainsString('PRIVATE ANSWER KEY', $html);
        $this->assertStringNotContainsString('data-mode="listening"', $html);
        $this->assertStringContainsString('data-self-check-supported="0"', $html);
        $this->assertFalse(ll_tools_vocab_lesson_should_preload_flashcards());
    }

    public function test_unavailable_embedded_activity_does_not_fall_back_to_answer_overview(): void
    {
        $f = $this->fixture();
        update_post_meta($f['lesson'], LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, ['enabled_modes' => ['listening'], 'embedded_mode' => 'listening']);
        $this->assertSame([], ll_tools_get_vocab_lesson_available_modes($f['lesson']));
        $this->assertSame('listening', ll_tools_get_vocab_lesson_embedded_mode($f['lesson']));
        $this->assertSame('', ll_tools_get_vocab_lesson_activity_embed_url($f['lesson'], 'listening'));
        $this->go_to('/?post_type=ll_vocab_lesson&p=' . $f['lesson']);
        ob_start();
        include LL_TOOLS_BASE_PATH . '/templates/vocab-lesson-template.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('This activity is currently unavailable.', $html);
        $this->assertStringNotContainsString('data-ll-vocab-lesson-grid-shell', $html);
        $this->assertStringNotContainsString('PRIVATE ANSWER KEY', $html);
    }

    public function test_embed_access_checks_exact_scope_password_and_draft_status(): void
    {
        $f = $this->fixture();
        $this->assertTrue(ll_tools_vocab_lesson_activity_context_is_accessible($f['lesson'], $f['category'], $f['wordset']));
        $this->assertFalse(ll_tools_vocab_lesson_activity_context_is_accessible($f['lesson'], $f['category'] + 100, $f['wordset']));
        wp_update_post(['ID' => $f['lesson'], 'post_password' => 'protected']);
        $this->assertFalse(ll_tools_vocab_lesson_activity_context_is_accessible($f['lesson'], $f['category'], $f['wordset']));
        wp_update_post(['ID' => $f['lesson'], 'post_password' => '', 'post_status' => 'draft']);
        wp_set_current_user(0);
        $this->assertFalse(ll_tools_vocab_lesson_activity_context_is_accessible($f['lesson'], $f['category'], $f['wordset']));
    }
}
