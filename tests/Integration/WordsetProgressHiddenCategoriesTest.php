<?php
declare(strict_types=1);

final class WordsetProgressHiddenCategoriesTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (function_exists('ll_tools_install_user_progress_schema')) {
            ll_tools_install_user_progress_schema();
        }
    }

    public function test_progress_view_excludes_hidden_categories_from_default_analytics(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user_id);

        $fixture = $this->createWordsetFixture();
        ll_tools_save_user_study_goals([
            'ignored_category_ids' => [(int) $fixture['hidden_category_id']],
        ], $user_id);

        $this->seedWordProgressRow($user_id, (int) $fixture['visible_word_id'], (int) $fixture['visible_category_id'], (int) $fixture['wordset_id'], [
            'total_coverage' => 3,
            'coverage_practice' => 3,
            'correct_clean' => 1,
            'incorrect' => 1,
            'stage' => 1,
        ]);
        $this->seedWordProgressRow($user_id, (int) $fixture['hidden_word_id'], (int) $fixture['hidden_category_id'], (int) $fixture['wordset_id'], [
            'total_coverage' => 3,
            'coverage_practice' => 3,
            'correct_clean' => 1,
            'incorrect' => 1,
            'stage' => 1,
        ]);

        $config = $this->renderProgressConfig((int) $fixture['wordset_id']);
        $analytics = (array) ($config['analytics'] ?? []);

        $this->assertFalse((bool) ($config['progressIncludeHidden'] ?? true));
        $this->assertSame(5, (int) ($analytics['summary']['total_words'] ?? 0));
        $this->assertSame(1, (int) ($analytics['summary']['studied_words'] ?? 0));
        $this->assertSame(4, (int) ($analytics['summary']['new_words'] ?? 0));
        $this->assertSame(4, (int) ($config['summaryCounts']['new'] ?? 0));

        $category_ids = array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($analytics['categories'] ?? []));
        $this->assertSame([(int) $fixture['visible_category_id']], $category_ids);

        $this->assertTrue((bool) ($analytics['words_omitted'] ?? false));
        $this->assertSame([], (array) ($analytics['words'] ?? []));
        $scope_category_ids = array_map('intval', (array) ($analytics['scope']['category_ids'] ?? []));
        $this->assertContains((int) $fixture['visible_category_id'], $scope_category_ids);
        $this->assertNotContains((int) $fixture['hidden_category_id'], $scope_category_ids);
    }

    public function test_curriculum_progress_uses_the_complete_course_then_applies_table_filters(): void
    {
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $fixture = $this->createWordsetFixture();
        $ws = $fixture['wordset_id'];
        $a = $fixture['visible_category_id'];
        $b = $fixture['hidden_category_id'];
        $long = $fixture['visible_word_id'];
        $short = $fixture['hidden_word_id'];
        $shared = $this->createWordWithAudio('Shared word', 'Shared translation', $a, $ws, 'shared-review.mp3');
        wp_set_post_terms($shared, [$b], 'word-category', true);
        foreach ([[$long, $a, 45], [$short, $b, 14], [$shared, $b, 14]] as [$word, $category, $days]) {
            $this->seedWordProgressRow($uid, $word, $category, $ws, [
                'total_coverage' => 1, 'last_seen_at' => gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS),
            ]);
        }
        $this->assertNull(ll_tools_wordset_level_analytics_due_lookup($ws, $uid));
        $this->assertSame(1, ll_tools_build_user_study_analytics_payload($uid, $ws, [], 14, false,
            ['summary_only' => true])['summary']['older_words']);
        update_term_meta($ws, 'll_wordset_category_ordering_mode', 'prerequisite');
        update_term_meta($ws, 'll_wordset_category_prerequisites', [$b => [$a]]);
        ll_tools_wordset_level_save_interval($uid, $ws, 1, 90);
        ll_tools_wordset_level_save_interval($uid, $ws, 2, 7);
        $this->completeLlToolsSimulatedRequest();
        $due = ll_tools_wordset_level_analytics_due_lookup($ws, $uid);
        $this->assertIsArray($due);
        $this->assertEqualsCanonicalizing([$short, $shared], array_keys($due));
        $options = ['curriculum_due' => $due];
        $all = ll_tools_build_user_study_analytics_payload($uid, $ws, [], 14, false, $options);
        $this->assertSame(2, $all['summary']['older_words']);
        $flags = array_column($all['words'], 'review_due', 'id');
        $this->assertSame(false, $flags[$long]);
        $this->assertSame(true, $flags[$shared]);
        $summary = ll_tools_build_user_study_analytics_payload($uid, $ws, [$a], 14, false, $options + ['summary_only' => true]);
        $this->assertSame(1, $summary['summary']['older_words']);
        $filtered = $options + ['include_words' => false, 'include_word_ids' => true, 'selection_ids_only' => true];
        $review_ids = ll_tools_build_user_study_analytics_payload($uid, $ws, [$a], 14, false,
            $filtered + ['word_filter' => ['summary' => 'older']]);
        $this->assertSame([$shared], $review_ids['word_ids']);
        $age_ids = ll_tools_build_user_study_analytics_payload($uid, $ws, [$a], 14, false,
            $filtered + ['word_filter' => ['column_filters' => ['last' => ['older']]]]);
        $this->assertSame([$long], $age_ids['word_ids']);
        $config = $this->renderProgressConfig($ws);
        $this->assertSame(2, $config['analytics']['summary']['older_words']);

        ll_tools_save_user_study_goals(['ignored_category_ids' => [$b]], $uid);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame([], ll_tools_wordset_level_analytics_due_lookup($ws, $uid));
        update_user_meta($uid, LL_TOOLS_LEVEL_REVIEW_INTERVALS_META, 'invalid');
        $incomplete = $this->renderProgressConfig($ws);
        $this->assertTrue((bool) $incomplete['summaryCountsDeferred']);
    }

    public function test_level_card_review_launch_and_progress_page_refresh_together_after_study_today(): void
    {
        update_option('timezone_string', 'Europe/Istanbul');
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $fixture = $this->createWordsetFixture();
        $ws = $fixture['wordset_id'];
        $cat = $fixture['visible_category_id'];
        $word = $fixture['visible_word_id'];
        $other = $fixture['hidden_category_id'];
        update_term_meta($ws, 'll_wordset_category_ordering_mode', 'prerequisite');
        update_term_meta($ws, 'll_wordset_category_prerequisites', [$other => [$cat]]);
        ll_tools_wordset_level_save_interval($uid, $ws, 1, 7);
        $last = current_datetime()->modify('-7 days')->setTime(23, 59, 59);
        $this->seedWordProgressRow($uid, $word, $cat, $ws, [
            'total_coverage' => 10, 'mastery_unlocked' => 1, 'stage' => 5, 'last_seen_at' => gmdate('Y-m-d H:i:s', $last->getTimestamp()),
        ]);
        $this->completeLlToolsSimulatedRequest();
        $scope = [1 => [['id' => $cat]], 2 => [['id' => $other]]];
        $assertDue = function (array $ids) use ($scope, $uid, $ws): void {
            $dashboard = ll_tools_wordset_level_dashboard($ws, $uid, $scope, [1 => 7, 2 => 30]);
            $this->assertSame(count($ids), $dashboard['levels'][1]['due']);
            $this->assertSame($ids, $dashboard['overall']['due_word_ids']);
            $this->assertSame($ids, array_keys(ll_tools_wordset_level_analytics_due_lookup($ws, $uid)));
            $this->assertSame(count($ids), $this->renderProgressConfig($ws)['analytics']['summary']['older_words']);
            $launch = ll_tools_wordset_level_launch($ws, $uid, $scope[1], 7, 'due');
            $this->assertSame($ids, $launch['session_word_ids'] ?? []);
        };
        $assertDue([$word]);
        $this->assertSame(1, ll_tools_process_progress_events_batch($uid, [[
            'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'mode' => 'practice',
            'is_correct' => true, 'word_id' => $word, 'category_id' => $cat, 'wordset_id' => $ws,
        ]])['processed']);
        $this->completeLlToolsSimulatedRequest();
        $assertDue([]);
    }

    public function test_hidden_categories_view_links_the_hidden_card_to_its_lesson_and_back(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user_id);
        $fixture = $this->createWordsetFixture();

        $wordset = get_term($fixture['wordset_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);
        $this->go_to(add_query_arg([
            'll_wordset_page' => $wordset->slug,
            'll_wordset_view' => 'hidden-categories',
        ], home_url('/')));
        $prepared_ids = [];
        $watch_category_payload = static function (array $items) use (&$prepared_ids): array {
            $prepared_ids[] = array_column($items, 'id');
            return $items;
        };
        add_filter('ll_tools_wordset_page_categories', $watch_category_payload);
        try {
            $empty_html = ll_tools_render_wordset_page_content($fixture['wordset_id'], ['show_title' => false]);
            $this->assertStringContainsString('No hidden categories in this word set.', $empty_html);
            $this->assertSame([], $prepared_ids);

            ll_tools_save_user_study_goals(['ignored_category_ids' => [$fixture['hidden_category_id']]], $user_id);
            $html = ll_tools_render_wordset_page_content($fixture['wordset_id'], ['show_title' => false]);
            $this->assertSame([[$fixture['hidden_category_id']]], $prepared_ids);
        } finally {
            remove_filter('ll_tools_wordset_page_categories', $watch_category_payload);
        }
        $document = new DOMDocument();
        $this->assertTrue($document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new DOMXPath($document);
        $cards = $xpath->query('//article[@data-ll-hidden-row]');
        $this->assertCount(1, $cards);
        $card = $cards->item(0);
        $this->assertSame((string) $fixture['hidden_category_id'], $card->getAttribute('data-cat-id'));
        $this->assertSame('1', $card->getAttribute('data-hidden'));
        $this->assertSame('5', $card->getAttribute('data-word-count'));
        $this->assertCount(0, $xpath->query('.//*[@data-ll-wordset-select]', $card));
        $this->assertCount(1, $xpath->query('.//button[@data-ll-wordset-hidden-toggle]', $card));
        $lesson_link = $xpath->query('.//a[.//h2 and contains(@href, "ll_from_hidden_categories=1")]', $card)->item(0);
        $this->assertInstanceOf(DOMElement::class, $lesson_link);
        $lesson_url = add_query_arg('ll_from_hidden_categories', '1', get_permalink($fixture['hidden_lesson_id']));
        $this->assertSame($lesson_url, $lesson_link->getAttribute('href'));
        $preview_link = $xpath->query('.//a[contains(@class, "ll-wordset-card__lesson-link")]', $card)->item(0);
        $this->assertInstanceOf(DOMElement::class, $preview_link);
        $this->assertSame($lesson_url, $preview_link->getAttribute('href'));

        $this->go_to(add_query_arg([
            'post_type' => 'll_vocab_lesson',
            'p' => $fixture['hidden_lesson_id'],
            'll_from_hidden_categories' => '1',
        ], home_url('/')));
        $this->assertTrue(is_singular('ll_vocab_lesson'));
        ob_start();
        include LL_TOOLS_BASE_PATH . '/templates/vocab-lesson-template.php';
        $lesson_html = (string) ob_get_clean();
        $back_url = ll_tools_wordset_page_with_back_url(
            ll_tools_get_wordset_page_view_url($wordset, 'hidden-categories'),
            ll_tools_get_wordset_page_view_url($wordset)
        );
        $this->assertStringContainsString('href="' . esc_url($back_url) . '"', $lesson_html);
        $this->assertStringContainsString('data-ll-vocab-lesson-hidden-toggle', $lesson_html);
        $this->assertStringContainsString('Unhide lesson', $lesson_html);
    }

    public function test_owned_lesson_eligibility_reuses_primed_ownership_and_category_epochs(): void
    {
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $ids = [];
        for ($i = 0; $i < 8; $i++) {
            $id = self::factory()->term->create(['taxonomy' => 'word-category']);
            update_term_meta($id, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, $wordset);
            // Legacy rows without quiz settings should not scan candidates
            // when the image and total counts already agree.
            if ($i < 4) {
                update_term_meta($id, 'll_quiz_prompt_type', 'audio');
                update_term_meta($id, 'll_quiz_option_type', $i < 2 ? 'text_title' : 'image');
            }
            $ids[] = $id;
            unset($GLOBALS['ll_tools_epoch_request_cache'][ll_tools_epoch_request_cache_key('term', $id, '_ll_wc_cache_version')]);
        }
        $counts = ['all' => array_fill_keys($ids, 7), 'with_images' => array_fill_keys($ids, 7), 'complete' => true];
        foreach (array_slice($ids, 0, 4) as $id) {
            $counts['with_images'][$id] = 3;
        }
        $epochs = 0;
        $lookups = [];
        $watch = static function ($query) use (&$epochs, &$lookups) {
            global $wpdb;
            if (str_contains($query, 'MAX(CAST(meta_value AS UNSIGNED)) AS epoch')) {
                ++$epochs;
            }
            // Count SQL round trips, excluding term queries served by cache.
            if (str_contains($query, "FROM {$wpdb->terms} AS t")
                && preg_match('/\bt\.term_id IN \(\s*\d+\s*\)/', $query)) {
                $lookups[] = $query;
            }
            return $query;
        };
        add_filter('query', $watch);
        try {
            $this->assertTrue(ll_tools_wordset_page_prime_category_eligibility_terms($ids));
            foreach ($ids as $i => $id) {
                $this->assertSame(in_array($i, [2, 3], true) ? 3 : 7, ll_tools_get_vocab_lesson_category_word_count($id, $wordset, $counts, $complete));
                $this->assertTrue($complete);
            }
            $this->assertSame(1, $epochs);
            $this->assertSame([], $lookups);
        } finally {
            remove_filter('query', $watch);
        }
    }

    public function test_hidden_preview_batches_are_bounded_reversible_and_recheck_current_access(): void
    {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $fixture = $this->createWordsetFixture();
        $wordset = $fixture['wordset_id'];
        $ids = [$fixture['visible_category_id'], $fixture['hidden_category_id']];
        ll_tools_save_user_study_goals(['ignored_category_ids' => $ids], $user);
        set_query_var('ll_wordset_view', 'hidden-categories');
        $one = static fn(): int => 1;
        $reads = 0;
        $watch = static function ($ttl) use (&$reads) {
            ++$reads;
            return $ttl;
        };
        add_filter('ll_tools_wordset_page_lazy_cards_request_id_cap', $one);
        add_filter('ll_tools_wordset_page_preview_cache_ttl', $watch);
        try {
            $html = ll_tools_render_wordset_page_content($wordset, ['show_title' => false]);
            $this->assertSame(1, $reads);
            $this->assertSame(1, substr_count($html, 'data-ll-hidden-row'));
            $this->assertStringContainsString('data-ll-hidden-load-more', $html);
            $localized = (string) wp_scripts()->get_data('ll-wordset-pages-js', 'data');
            preg_match('/var llWordsetPageData = (\{.*?\});/s', $localized, $matches);
            $config = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
            $this->assertCount(1, $config['categories']);
            $this->assertSame(1, $config['hiddenPaging']['batchSize']);
            $this->assertCount(1, $config['hiddenPaging']['remaining']);
            $remaining = $config['hiddenPaging']['remaining'][0];
            $first = (int) $config['categories'][0]['id'];
            $this->assertEqualsCanonicalizing($ids, [$first, $remaining]);

            $this->assertNotWPError(ll_tools_user_study_set_category_hidden_request($user, $wordset, $first, false));
            $this->assertSame(['html' => '', 'consumed' => 1], ll_tools_wordset_page_read_hidden_batch($wordset, [$first, $remaining], 2));
            $this->assertSame(1, $reads);
            $this->assertWPError(ll_tools_wordset_page_read_hidden_batch($wordset, array_fill(0, 13, $remaining), 2));

            $fault = static function ($sql, WP_Query $query) {
                return $query->get('post_type') === 'words' && $query->get('fields') === 'ids'
                    ? 'SELECT ll_tools_missing_preview_column' : $sql;
            };
            $old = $wpdb->suppress_errors(true);
            add_filter('posts_request', $fault, 10, 2);
            try {
                $this->assertWPError(ll_tools_wordset_page_read_hidden_batch($wordset, [$remaining], 2));
            } finally {
                remove_filter('posts_request', $fault);
                $wpdb->suppress_errors($old);
            }
            $batch = ll_tools_wordset_page_read_hidden_batch($wordset, [$remaining], 2);
            $this->assertNotWPError($batch);
            $this->assertSame(3, $reads, 'The failed preview must not be cached.');
            $this->assertSame(1, $batch['consumed']);
            $this->assertStringContainsString('data-cat-id="' . $remaining . '"', $batch['html']);
            $this->assertStringContainsString('ll_from_hidden_categories=1', $batch['html']);
            $this->assertStringContainsString('data-ll-wordset-hidden-toggle', $batch['html']);

            update_term_meta($remaining, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
            update_term_meta($remaining, LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY, 'private');
            $this->assertSame(['html' => '', 'consumed' => 1], ll_tools_wordset_page_read_hidden_batch($wordset, [$remaining], 2));
            wp_set_current_user(0);
            $this->assertWPError(ll_tools_wordset_page_read_hidden_batch($wordset, [$remaining], 2));
        } finally {
            remove_filter('ll_tools_wordset_page_lazy_cards_request_id_cap', $one);
            remove_filter('ll_tools_wordset_page_preview_cache_ttl', $watch);
        }
    }

    public function test_category_hide_mutation_preserves_other_goals_and_rejects_unavailable_categories(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user_id);
        $fixture = $this->createWordsetFixture();
        $hidden_id = $fixture['hidden_category_id'];
        $visible_id = $fixture['visible_category_id'];
        $wordset_id = $fixture['wordset_id'];
        $goals = ll_tools_save_user_study_goals([
            'ignored_category_ids' => [$hidden_id],
            'enabled_modes' => ['practice'],
            'daily_new_word_target' => 7,
        ], $user_id);

        $expected = ['hidden' => true, 'ignored_category_ids' => [$hidden_id, $visible_id]];
        $this->assertSame($expected, ll_tools_user_study_set_category_hidden_request($user_id, $wordset_id, $visible_id, true));
        $this->assertSame($expected, ll_tools_user_study_set_category_hidden_request($user_id, $wordset_id, $visible_id, true));
        $this->assertSame(
            ['hidden' => false, 'ignored_category_ids' => [$visible_id]],
            ll_tools_user_study_set_category_hidden_request($user_id, $wordset_id, $hidden_id, false)
        );

        $other_wordset = wp_insert_term('Unrelated hidden categories wordset', 'wordset');
        $this->assertNotWPError($other_wordset);
        $this->assertWPError(ll_tools_user_study_set_category_hidden_request($user_id, (int) $other_wordset['term_id'], $visible_id, false));
        update_term_meta($hidden_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        update_term_meta($hidden_id, LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY, 'private');
        $this->assertFalse(ll_tools_user_can_view_category($hidden_id, $user_id));
        $this->assertWPError(ll_tools_user_study_set_category_hidden_request($user_id, $wordset_id, $hidden_id, true));
        $goals['ignored_category_ids'] = [$visible_id];
        $this->assertSame($goals, ll_tools_get_user_study_goals($user_id));
    }

    public function test_hidden_categories_retries_a_failed_lesson_catalog_read(): void
    {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $fixture = $this->createWordsetFixture();
        ll_tools_save_user_study_goals(['ignored_category_ids' => [$fixture['hidden_category_id']]], $user);
        set_query_var('ll_wordset_view', 'hidden-categories');
        $faults = 0;
        $failLookup = static function (string $query) use (&$faults): string {
            if (str_contains($query, 'll_vocab_lesson') && str_contains($query, LL_TOOLS_VOCAB_LESSON_WORDSET_META)
                && str_contains($query, 'ORDER BY') && str_starts_with(ltrim($query), 'SELECT')) {
                ++$faults;
                return 'SELECT ll_tools_missing_lesson_catalog_column';
            }
            return $query;
        };
        $oldSuppression = $wpdb->suppress_errors(true);
        add_filter('query', $failLookup);
        try {
            $html = ll_tools_render_wordset_page_content($fixture['wordset_id'], ['show_title' => false]);
        } finally {
            remove_filter('query', $failLookup);
            $wpdb->suppress_errors($oldSuppression);
        }
        $this->assertGreaterThan(0, $faults);
        $this->assertStringContainsString('Could not load categories.', $html);
        $this->assertStringNotContainsString('No hidden categories in this word set.', $html);
        $this->assertStringContainsString('data-ll-hidden-row', ll_tools_render_wordset_page_content(
            $fixture['wordset_id'], ['show_title' => false]
        ));
    }

    public function test_ownerless_category_mutation_checks_only_the_requested_content_and_retries_read_errors(): void
    {
        global $wpdb;
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user_id);
        $without_isolation = static fn(): string => '0';
        add_filter('pre_option_' . LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION, $without_isolation);
        try {
            $wordset_id = self::factory()->term->create(['taxonomy' => 'wordset']);
            $word_category_id = self::factory()->term->create(['taxonomy' => 'word-category']);
            $image_category_id = self::factory()->term->create(['taxonomy' => 'word-category']);
            $word_id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'pending']);
            $image_id = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'private']);
            wp_set_object_terms($word_id, [$wordset_id], 'wordset');
            wp_set_object_terms($word_id, [$word_category_id], 'word-category');
            wp_set_object_terms($image_id, [$image_category_id], 'word-category');
            update_post_meta($image_id, LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY, $wordset_id);
            $this->assertSame(0, ll_tools_get_category_wordset_owner_id($word_category_id));
            $this->assertSame(0, ll_tools_get_category_wordset_owner_id($image_category_id));

            $fault = true;
            $word_queries = [];
            $image_queries = [];
            $watch_scope = static function (string $sql) use ($word_category_id, &$fault, &$word_queries, &$image_queries): string {
                if (!str_contains($sql, 'SELECT DISTINCT tt_cat.term_id')) {
                    return $sql;
                }
                if (str_contains($sql, 'tr_ws.object_id')) {
                    $word_queries[] = $sql;
                    if ($fault && str_contains($sql, "AND tt_cat.term_id = {$word_category_id} LIMIT 1")) {
                        return 'SELECT ll_tools_missing_hidden_category_column';
                    }
                }
                if (str_contains($sql, 'pm_owner.post_id')) {
                    $image_queries[] = $sql;
                }
                return $sql;
            };
            $old_suppress = $wpdb->suppress_errors(true);
            add_filter('query', $watch_scope);
            try {
                $failed = ll_tools_user_study_set_category_hidden_request($user_id, $wordset_id, $word_category_id, true);
                $this->assertWPError($failed);
                $this->assertSame('category_hide_unavailable', $failed->get_error_code());
                $this->assertSame([], ll_tools_get_user_study_goals($user_id)['ignored_category_ids']);
                $fault = false;

                $from_word = ll_tools_user_study_set_category_hidden_request($user_id, $wordset_id, $word_category_id, true);
                $from_image = ll_tools_user_study_set_category_hidden_request($user_id, $wordset_id, $image_category_id, true);
                $this->assertNotWPError($from_word);
                $this->assertNotWPError($from_image);
                $this->assertContains($word_category_id, $from_word['ignored_category_ids']);
                $this->assertContains($image_category_id, $from_image['ignored_category_ids']);
                $this->assertStringContainsString("AND tt_cat.term_id = {$word_category_id} LIMIT 1", implode("\n", $word_queries));
                $this->assertStringContainsString("AND tt_cat.term_id = {$image_category_id} LIMIT 1", implode("\n", $image_queries));
            } finally {
                remove_filter('query', $watch_scope);
                $wpdb->suppress_errors($old_suppress);
                $wpdb->last_error = '';
            }
        } finally {
            remove_filter('pre_option_' . LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION, $without_isolation);
        }
    }

    /**
     * @return array{
     *   wordset_id:int,
     *   visible_category_id:int,
     *   hidden_category_id:int,
     *   visible_word_id:int,
     *   hidden_word_id:int,
     *   hidden_lesson_id:int
     * }
     */
    private function createWordsetFixture(): array
    {
        $wordset = wp_insert_term('Progress Hidden Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $visible_category = wp_insert_term('Progress Visible Category ' . wp_generate_password(6, false), 'word-category');
        $hidden_category = wp_insert_term('Progress Hidden Category ' . wp_generate_password(6, false), 'word-category');
        $this->assertFalse(is_wp_error($visible_category));
        $this->assertFalse(is_wp_error($hidden_category));
        $this->assertIsArray($visible_category);
        $this->assertIsArray($hidden_category);

        $raw_visible_category_id = (int) $visible_category['term_id'];
        $raw_hidden_category_id = (int) $hidden_category['term_id'];
        $visible_category_id = $this->resolveEffectiveCategoryId($raw_visible_category_id, $wordset_id);
        $hidden_category_id = $this->resolveEffectiveCategoryId($raw_hidden_category_id, $wordset_id);
        foreach (array_values(array_unique([$raw_visible_category_id, $visible_category_id])) as $term_id) {
            update_term_meta($term_id, 'll_quiz_prompt_type', 'audio');
            update_term_meta($term_id, 'll_quiz_option_type', 'text_title');
        }
        foreach (array_values(array_unique([$raw_hidden_category_id, $hidden_category_id])) as $term_id) {
            update_term_meta($term_id, 'll_quiz_prompt_type', 'audio');
            update_term_meta($term_id, 'll_quiz_option_type', 'text_title');
        }

        $visible_word_id = 0;
        $hidden_word_id = 0;
        for ($index = 1; $index <= 5; $index++) {
            $word_id = $this->createWordWithAudio(
                'Progress Visible Word ' . $index,
                'Progress Visible Translation ' . $index,
                $visible_category_id,
                $wordset_id,
                'progress-visible-' . $index . '.mp3'
            );
            if ($visible_word_id === 0) {
                $visible_word_id = $word_id;
            }

            $word_id = $this->createWordWithAudio(
                'Progress Hidden Word ' . $index,
                'Progress Hidden Translation ' . $index,
                $hidden_category_id,
                $wordset_id,
                'progress-hidden-' . $index . '.mp3'
            );
            if ($hidden_word_id === 0) {
                $hidden_word_id = $word_id;
            }
        }

        $this->createVocabLesson($wordset_id, $visible_category_id);
        $hidden_lesson_id = $this->createVocabLesson($wordset_id, $hidden_category_id);

        return [
            'wordset_id' => $wordset_id,
            'visible_category_id' => $visible_category_id,
            'hidden_category_id' => $hidden_category_id,
            'visible_word_id' => $visible_word_id,
            'hidden_word_id' => $hidden_word_id,
            'hidden_lesson_id' => $hidden_lesson_id,
        ];
    }

    private function createWordWithAudio(string $title, string $translation, int $category_id, int $wordset_id, string $audio_file_name): int
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title . ' ' . wp_generate_password(4, false),
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', $translation);

        $audio_post_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Audio ' . $title,
        ]);
        update_post_meta($audio_post_id, 'audio_file_path', '/wp-content/uploads/' . $audio_file_name);

        return (int) $word_id;
    }

    private function resolveEffectiveCategoryId(int $category_id, int $wordset_id): int
    {
        $effective_category_id = function_exists('ll_tools_get_effective_category_id_for_wordset')
            ? (int) ll_tools_get_effective_category_id_for_wordset($category_id, $wordset_id, true)
            : 0;

        return ($effective_category_id > 0) ? $effective_category_id : $category_id;
    }

    private function createVocabLesson(int $wordset_id, int $category_id): int
    {
        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Progress Category Lesson ' . wp_generate_password(4, false),
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, (string) $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, (string) $category_id);

        return (int) $lesson_id;
    }

    /**
     * @return array<string,mixed>
     */
    private function renderProgressConfig(int $wordset_id): array
    {
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $original_get = $_GET;
        $original_wordset_page = get_query_var('ll_wordset_page');
        $original_wordset_view = get_query_var('ll_wordset_view');
        $_GET = [];
        set_query_var('ll_wordset_page', (string) $wordset_term->slug);
        set_query_var('ll_wordset_view', 'progress');
        $bootstrap_filter = static function ($bootstrap, $view): bool {
            return $view === 'progress' ? true : (bool) $bootstrap;
        };
        add_filter('ll_tools_wordset_page_bootstrap_analytics', $bootstrap_filter, 10, 2);

        try {
            $html = ll_tools_render_wordset_page_content($wordset_id, [
                'show_title' => false,
                'wrapper_tag' => 'div',
            ]);
            $this->assertNotSame('', $html);
        } finally {
            remove_filter('ll_tools_wordset_page_bootstrap_analytics', $bootstrap_filter, 10);
            $_GET = $original_get;
            set_query_var('ll_wordset_page', $original_wordset_page);
            set_query_var('ll_wordset_view', $original_wordset_view);
        }

        $localized = (string) wp_scripts()->get_data('ll-wordset-pages-js', 'data');
        $this->assertNotSame('', $localized);
        preg_match_all('/var llWordsetPageData = (\{.*?\});/s', $localized, $matches);
        $this->assertArrayHasKey(1, $matches);

        $decoded = json_decode((string) end($matches[1]), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function seedWordProgressRow(int $user_id, int $word_id, int $category_id, int $wordset_id, array $overrides): void
    {
        global $wpdb;
        $tables = ll_tools_user_progress_table_names();
        $table = $tables['words'];

        $now = gmdate('Y-m-d H:i:s');
        $data = array_merge([
            'user_id' => $user_id,
            'word_id' => $word_id,
            'category_id' => $category_id,
            'wordset_id' => $wordset_id,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'last_mode' => 'practice',
            'total_coverage' => 0,
            'coverage_learning' => 0,
            'coverage_practice' => 0,
            'coverage_listening' => 0,
            'coverage_gender' => 0,
            'coverage_self_check' => 0,
            'correct_clean' => 0,
            'correct_after_retry' => 0,
            'incorrect' => 0,
            'lapse_count' => 0,
            'stage' => 0,
            'due_at' => $now,
            'updated_at' => $now,
        ], $overrides);

        $inserted = $wpdb->replace($table, $data, [
            '%d', '%d', '%d', '%d', '%s', '%s', '%s',
            '%d', '%d', '%d', '%d', '%d', '%d',
            '%d', '%d', '%d', '%d', '%d', '%s', '%s',
        ]);
        $this->assertNotFalse($inserted);
    }
}
