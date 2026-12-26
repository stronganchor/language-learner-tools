<?php
declare(strict_types=1);

final class WordsetYoungChildHomeTest extends LL_Tools_TestCase
{
    public function test_young_lesson_progress_stars_credit_listening_and_require_full_mastery_for_five(): void
    {
        ll_tools_install_user_progress_schema();
        $parent = self::factory()->user->create();
        $child = self::factory()->user->create(['role' => 'subscriber']);
        add_user_meta($child, ll_tools_family_parent_meta_key(), $parent);
        update_user_meta($child, ll_tools_family_age_range_meta_key(), '0-4');
        wp_set_current_user($child);

        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Photo vocabulary']);
        ll_tools_set_category_wordset_owner($category, $wordset);
        update_term_meta($category, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category, 'll_quiz_option_type', 'text_translation');
        $lesson = self::factory()->post->create(['post_type' => 'll_vocab_lesson', 'post_status' => 'publish']);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category);
        for ($i = 0; $i < 10; ++$i) {
            $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Word ' . $i]);
            wp_set_post_terms($word, [$wordset], 'wordset');
            wp_set_post_terms($word, [$category], 'word-category');
            update_post_meta($word, 'word_translation', 'Meaning ' . $i);
        }
        $this->completeLlToolsSimulatedRequest();

        $card = ['id' => $category, 'name' => 'Photo vocabulary', 'count' => 10, 'has_images' => true];
        $render = static function (array $progress = []) use ($category, $card): string {
            return ll_tools_wordset_page_render_category_card($card, [
                'category_progress_lookup' => [$category => array_merge(['total' => 10], $progress)],
            ]);
        };
        $assert_stars = function (int $stars, string $html): void {
            $this->assertStringContainsString('data-ll-lesson-progress-stars role="meter"', $html);
            $this->assertStringContainsString('aria-valuemin="0" aria-valuemax="5" aria-valuenow="' . $stars . '"', $html);
            $this->assertStringContainsString('aria-valuetext="' . $stars . ' of 5 stars"', $html);
            $this->assertSame(5, substr_count($html, 'class="ll-wordset-card__progress-star'));
            $this->assertSame($stars, substr_count($html, 'll-wordset-card__progress-star is-earned'));
            $this->assertStringNotContainsString('ll-wordset-card__progress-toggle', $html);
        };

        $assert_stars(0, $render());
        $this->assertTrue(ll_tools_record_category_exposure($child, $category, 'listening', $wordset));
        $analytics = ll_tools_build_user_study_analytics_payload($child, $wordset, [$category], 14, false, ['summary_only' => true]);
        $this->assertSame($category, $analytics['categories'][0]['id']);
        $this->assertSame(0, $analytics['categories'][0]['studied_words']);
        $this->assertNotEmpty($analytics['categories'][0]['last_seen_at']);
        $assert_stars(1, $render(['last_seen_at' => $analytics['categories'][0]['last_seen_at']]));
        $assert_stars(1, $render(['studied' => 1, 'new' => 9]));
        $assert_stars(2, $render(['mastered' => 5, 'new' => 5]));
        $assert_stars(4, $render(['mastered' => 9, 'studied' => 1]));
        $assert_stars(5, $render(['mastered' => 10]));

        update_user_meta($child, ll_tools_family_age_range_meta_key(), '5-9');
        $assert_stars(1, $render(['last_seen_at' => $analytics['categories'][0]['last_seen_at']]));
        $assert_stars(2, $render(['mastered' => 5, 'new' => 5]));
        $assert_stars(5, $render(['mastered' => 10]));

        update_user_meta($child, ll_tools_family_age_range_meta_key(), '10+');
        $older_card = $render(['mastered' => 5, 'new' => 5]);
        $this->assertStringContainsString('class="ll-wordset-card__progress-track', $older_card);
        $this->assertStringNotContainsString('data-ll-lesson-progress-stars', $older_card);
    }

    public function test_young_lesson_cards_require_each_accessible_ancestor_and_all_its_eligible_words(): void
    {
        global $wpdb;
        ll_tools_install_user_progress_schema();
        $parent = self::factory()->user->create();
        $child = self::factory()->user->create(['role' => 'subscriber']);
        add_user_meta($child, ll_tools_family_parent_meta_key(), $parent);
        update_user_meta($child, ll_tools_family_age_range_meta_key(), '0-4');
        wp_set_current_user($child);
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $categories = $words = $rows = [];
        $photos = [];
        for ($i = 0; $i < 5; ++$i) {
            $photos[] = self::factory()->attachment->create_upload_object(DIR_TESTDATA . '/images/test-image-1-100x100.jpg');
        }
        foreach (['First', 'Second', 'Bridge', 'Final', 'Hidden', 'Behind hidden', 'Numbers', 'Behind numbers'] as $title) {
            $category = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => $title]);
            ll_tools_set_category_wordset_owner($category, $wordset);
            $text_based = $title === 'Numbers';
            $prompt_type = $text_based ? 'audio' : 'image';
            $option_type = $text_based ? 'text_translation' : 'image';
            update_term_meta($category, 'll_quiz_prompt_type', $prompt_type);
            update_term_meta($category, 'll_quiz_option_type', $option_type);
            $lesson = self::factory()->post->create(['post_type' => 'll_vocab_lesson', 'post_status' => 'publish', 'post_title' => $title]);
            update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset);
            update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category);
            $categories[] = $category;
            $rows[] = ['id' => $category, 'is_public' => true, 'learning_supported' => true,
                'prompt_type' => $prompt_type, 'option_type' => $option_type];
            for ($i = 0; $i < 5; ++$i) {
                $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => $title . $i]);
                wp_set_post_terms($word, [$wordset], 'wordset');
                wp_set_post_terms($word, [$category], 'word-category');
                update_post_meta($word, 'word_translation', 'Meaning ' . $title . $i);
                if ($text_based) {
                    $recording = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
                    update_post_meta($recording, 'audio_file_path', '/wp-content/uploads/number-' . $i . '.mp3');
                } else {
                    update_post_meta($word, '_thumbnail_id', $photos[$i]);
                }
                $words[$category][] = $word;
            }
        }
        [$first, $second, $bridge, $final, $hidden, $behindHidden, $numbers, $behindNumbers] = $categories;
        update_term_meta($wordset, 'll_wordset_category_ordering_mode', 'prerequisite');
        update_term_meta($wordset, 'll_wordset_category_prerequisites', [
            $bridge => [$first, $second], $final => [$bridge], $behindHidden => [$hidden], $behindNumbers => [$numbers],
        ]);
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['categories' => [$hidden], 'words' => [$words[$first][4]]]);
        $this->completeLlToolsSimulatedRequest();
        $available = static fn() => wp_list_pluck(ll_tools_wordset_young_child_lessons($wordset, $child, $rows), 'id');
        $this->assertSame([$first, $second], $available());
        $table = ll_tools_user_progress_table_names()['words'];
        $learn = function (int $category, int $word) use ($wpdb, $table, $child, $wordset): void {
            $now = current_time('mysql', true);
            $this->assertNotFalse($wpdb->insert($table, [
                'user_id' => $child, 'wordset_id' => $wordset, 'category_id' => $category, 'word_id' => $word,
                'correct_clean' => 8, 'total_coverage' => 10, 'mastery_unlocked' => 1, 'stage' => 6,
                'first_seen_at' => $now, 'last_seen_at' => $now, 'updated_at' => $now,
            ]));
        };
        foreach ([$first, $second, $bridge, $hidden] as $category) {
            foreach ($words[$category] as $i => $word) {
                // The missing first-lesson word is age-filtered. The missing second-lesson word is eligible.
                if (($category === $first || $category === $second) && $i === 4) { continue; }
                $learn($category, $word);
            }
        }
        $this->assertSame([$first, $second], $available());

        update_term_meta($wordset, LL_TOOLS_YOUNG_CHILD_EARLY_LESSONS_META, [$bridge, $hidden, $numbers]);
        $this->assertSame([$first, $second, $bridge], $available());
        $this->assertTrue(ll_tools_child_profile_can_load_quiz_category($bridge, [$wordset]));
        $this->assertFalse(ll_tools_child_profile_can_load_quiz_category($hidden, [$wordset]));
        $this->assertFalse(ll_tools_child_profile_can_load_quiz_category($final, [$wordset]));
        $this->assertFalse(ll_tools_child_profile_can_load_quiz_category($numbers, [$wordset]));
        $this->assertFalse(ll_tools_child_profile_can_load_quiz_category($behindNumbers, [$wordset]));
        delete_term_meta($wordset, LL_TOOLS_YOUNG_CHILD_EARLY_LESSONS_META);
        $this->assertSame([$first, $second], $available());

        $game_config = ll_tools_get_wordset_games_frontend_config($wordset);
        $this->assertTrue($game_config['preReader']);
        $this->assertSame([LL_TOOLS_BASE_URL . 'media/wrong-answer.mp3'], $game_config['bubblePop']['wrongHitAudioSources']);
        $this->assertSame(LL_TOOLS_BASE_URL . 'media/space-shooter-wrong-hit.mp3', $game_config['spaceShooter']['wrongHitAudioSources'][0]);
        $original_get = $_GET;
        $_GET['ll_category_search_recovery'] = '1';
        try {
            $html = ll_tools_render_wordset_page_content($wordset);
        } finally {
            $_GET = $original_get;
        }
        $this->assertSame(1, preg_match('/<script type="application\/json" data-ll-wordset-level-credentials>([^<]+)<\/script>/', $html, $marker));
        $credentials = json_decode($marker[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($wordset, $credentials['wordsetId']);
        $this->assertNotFalse(wp_verify_nonce($credentials['nonce'], 'll_tools_wordset_levels'));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $credentials['recoveryScope']);
        $this->assertSame($child, ll_tools_wordset_page_get_category_search_payload($credentials['token'])['user_id']);
        $this->assertStringContainsString('data-ll-young-lessons', $html);
        $this->assertStringContainsString('data-ll-lesson-progress-stars', $html);
        $this->assertStringNotContainsString('data-ll-daily-goals', $html);
        $this->assertStringNotContainsString('data-ll-wordset-progress-mini-root', $html);
        $this->assertStringNotContainsString('data-ll-level-card=', $html);
        $this->assertStringNotContainsString('class="ll-wordset-menu__toggle"', $html);
        $this->assertDoesNotMatchRegularExpression('/<a[^>]*class="ll-wordset-card__(heading|lesson-link)/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-ll-wordset-category-mode\s+data-mode="(?:gender|self-check)"/', $html);
        $this->assertStringContainsString('data-ll-wordset-category-mode data-mode="practice"', $html);
        $this->assertStringNotContainsString('data-cat-id="' . $numbers . '"', $html);
        $picture_data = [
            'id' => $first, 'name' => 'First', 'count' => 5, 'prompt_type' => 'audio', 'option_type' => 'image',
            'url' => 'https://example.org/first/',
            'has_images' => true, 'learning_supported' => true, 'listening_supported' => true,
            'preview' => [['type' => 'image', 'url' => 'https://example.org/family.jpg']],
        ];
        $pictureCard = ll_tools_wordset_page_render_category_card($picture_data, ['category_starred_lookup' => [$first => 4]]);
        $this->assertStringContainsString('class="screen-reader-text">First</h2>', $pictureCard);
        $this->assertStringContainsString('src="https://example.org/family.jpg"', $pictureCard);
        $this->assertStringContainsString('data-ll-wordset-category-mode data-mode="practice"', $pictureCard);
        $this->assertStringNotContainsString('ll-wordset-card__starred-pill', $pictureCard);
        $this->assertStringNotContainsString('data-cat-id="' . $bridge . '"', $html);
        $pageRows = ll_tools_get_wordset_page_categories($wordset, 2, ['defer_previews' => true]);
        $this->assertTrue(array_column($pageRows, null, 'id')[$numbers]['listening_supported']);
        $allowedRows = ll_tools_wordset_young_child_lessons($wordset, $child, $pageRows);
        $catalog = ll_tools_wordset_level_page_catalog($wordset, $allowedRows, []);
        $payload = ['wordset_id' => $wordset, 'user_id' => $child, 'category_ids' => wp_list_pluck($allowedRows, 'id'),
            'level_scope' => $catalog['scope'], 'level_policy' => ll_tools_wordset_level_policy_signature($wordset),
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset, $child)];
        $this->assertSame('ll_level_action_invalid',
            ll_tools_wordset_level_request_in_scope($child, $wordset, $payload,
                ['operation' => 'launch', 'launch_mode' => 'review', 'goal_reason' => 'learn'])->get_error_code());
        $summary = ll_tools_wordset_level_request_in_scope($child, $wordset, $payload, ['operation' => 'summary'], true);
        $this->assertIsArray($summary);
        $this->assertArrayHasKey('levels', $summary);
        $this->assertArrayNotHasKey('review', $summary);
        set_query_var('ll_wordset_page', get_term($wordset, 'wordset')->slug);
        set_query_var('ll_wordset_view', 'games');
        $this->assertSame(ll_tools_wordset_page_get_pretty_view_url(get_term($wordset, 'wordset')), ll_tools_child_profile_blocked_page_destination());
        set_query_var('ll_wordset_view', '');
        $learn($second, $words[$second][4]);
        $this->assertSame([$first, $second, $bridge, $final], $available());
        $stale = ll_tools_wordset_level_request_in_scope($child, $wordset, $payload, ['operation' => 'summary']);
        $this->assertWPError($stale);
        $this->assertSame('ll_level_scope_changed', $stale->get_error_code());
        foreach ($words[$numbers] as $word) {
            $learn($numbers, $word);
        }
        $this->assertSame([$first, $second, $bridge, $behindNumbers, $final], $available());
        $this->assertTrue(ll_tools_child_profile_can_load_quiz_category($behindNumbers, [$wordset]));
        $this->assertFalse(ll_tools_child_profile_can_load_quiz_category($numbers, [$wordset]));
        update_user_meta($child, ll_tools_family_age_range_meta_key(), '5-9');
        $this->assertTrue(ll_tools_child_profile_can_load_quiz_category($numbers, [$wordset]));
        $this->assertContains($numbers, wp_list_pluck(ll_tools_get_wordset_page_categories($wordset), 'id'));
        $this->assertFalse(ll_tools_get_wordset_games_frontend_config($wordset)['preReader']);
        $middle = ll_tools_render_wordset_page_content($wordset);
        $this->assertStringContainsString('data-ll-middle-child', $middle);
        $this->assertStringContainsString('data-ll-level-card=', $middle);
        $this->assertStringContainsString('data-ll-lesson-progress-stars', $middle);
        $this->assertStringNotContainsString('ll-wordset-card__progress-track', $middle);
        $this->assertStringContainsString('data-ll-wordset-main-sort-root', $middle);
        $this->assertStringNotContainsString('id="ll-wordset-page-search-input"', $middle);
        $middle_card = ll_tools_wordset_page_render_category_card($picture_data);
        $this->assertStringContainsString('class="screen-reader-text">First</h2>', $middle_card);
        $this->assertMatchesRegularExpression('/<a[^>]+class="ll-wordset-card__lesson-link"[^>]+aria-label="First"/', $middle_card);

        update_user_meta($child, ll_tools_family_age_range_meta_key(), '5+');
        $older = ll_tools_render_wordset_page_content($wordset);
        $this->assertStringNotContainsString('data-ll-young-lessons', $older);
        $this->assertStringNotContainsString('data-ll-lesson-progress-stars', $older);
        $this->assertStringContainsString('id="ll-wordset-page-search-input"', $older);
        $this->assertStringContainsString('data-ll-daily-goals', $older);
        $this->assertStringContainsString('data-ll-level-card=', $older);
        $this->assertMatchesRegularExpression('/<a\s+class="ll-wordset-progress-mini/', $older);
    }
}
