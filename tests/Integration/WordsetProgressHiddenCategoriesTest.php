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

    /**
     * @return array{
     *   wordset_id:int,
     *   visible_category_id:int,
     *   hidden_category_id:int,
     *   visible_word_id:int,
     *   hidden_word_id:int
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
        $this->createVocabLesson($wordset_id, $hidden_category_id);

        return [
            'wordset_id' => $wordset_id,
            'visible_category_id' => $visible_category_id,
            'hidden_category_id' => $hidden_category_id,
            'visible_word_id' => $visible_word_id,
            'hidden_word_id' => $hidden_word_id,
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
