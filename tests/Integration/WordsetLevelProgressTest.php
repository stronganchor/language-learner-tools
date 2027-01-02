<?php
declare(strict_types=1);

final class WordsetLevelProgressTest extends LL_Tools_TestCase
{
    public function test_level_only_suggests_an_attached_activity_after_study_in_that_lesson(): void {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        $map = self::factory()->term->create(['taxonomy' => 'word-category']);
        $other = self::factory()->term->create(['taxonomy' => 'word-category']);
        foreach ([$map, $other] as $category) {
            ll_tools_set_category_wordset_owner($category, $course);
        }
        $lesson = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson', 'post_status' => 'publish',
            'meta_input' => [LL_TOOLS_VOCAB_LESSON_WORDSET_META => $course, LL_TOOLS_VOCAB_LESSON_CATEGORY_META => $map],
        ]);
        update_term_meta($course, 'll_tools_lesson_activities', [
            'map-labels' => ['categories' => [$map], 'map' => 'biblical-geography'],
        ]);
        $this->completeLlToolsSimulatedRequest();
        set_transient(ll_tools_wordset_level_member_key($course, $map), [801 => 1], HOUR_IN_SECONDS);
        set_transient(ll_tools_wordset_level_member_key($course, $other), [802 => 1], HOUR_IN_SECONDS);
        $summary = static function (array $categories) use ($course, $user) {
            $token = ll_tools_wordset_page_store_category_search_payload([
                'user_id' => $user, 'wordset_id' => $course,
                'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($course, $user),
                'level_policy' => ll_tools_wordset_level_policy_signature($course),
                'level_scope' => [1 => array_map(static fn ($id) => ['id' => $id], $categories)],
            ]);
            return ll_tools_wordset_level_request($user, [
                'wordset_id' => $course, 'token' => $token, 'operation' => 'summary', 'levels_only' => 1,
            ])['levels'][1];
        };
        $study = function (int $category, int $seconds) use ($wpdb, $course, $user) {
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
                'user_id' => $user, 'wordset_id' => $course, 'category_id' => $category,
                'event_uuid' => wp_generate_uuid4(), 'event_type' => 'mode_session_complete',
                'mode' => 'practice', 'created_at' => gmdate('Y-m-d H:i:s', $seconds),
            ]));
        };
        $scope = [$other, $map];
        $this->assertArrayNotHasKey('lesson_activity', $summary($scope));
        $time = time() - 100;
        $study($map, $time);
        $row = $summary($scope);
        $this->assertSame('map-labels', $row['lesson_activity']['id']);
        $this->assertSame($map, $row['lesson_activity']['category_id']);
        $this->assertStringContainsString('ll_activity_lesson=' . $lesson, $row['lesson_activity']['url']);
        $this->assertSame('map', $row['lesson_activity']['icon']);
        $this->assertSame(0, $row['mastered']);
        $this->assertArrayNotHasKey('last_studied_category_ids', $row);
        $this->assertArrayNotHasKey('lesson_activity', $summary([$other]));
        $study($other, $time);
        $this->assertSame($map, $summary($scope)['lesson_activity']['category_id'], 'Mixed study can have tied timestamps.');
        $study($other, $time + 1);
        $this->assertArrayNotHasKey('lesson_activity', $summary($scope));
    }

    public function test_daily_study_tracks_only_this_learners_targets_and_credits_successful_practice_separately(): void {
        global $wpdb;
        update_option('timezone_string', 'America/New_York');
        // On this day the clocks go back. Both occurrences of 01:30 belong to the same local day.
        $midnight = ll_tools_wordset_level_day_start(strtotime('2026-11-01 14:00:00 UTC'));
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $table = ll_tools_user_progress_table_names()['events'];
        $add = function (int $wid, string $mode, string $type, array $fields = []) use ($wpdb, $uid, $ws, $table): int {
            $this->assertNotFalse($wpdb->insert($table, $fields + [
                'user_id' => $uid, 'wordset_id' => $ws, 'word_id' => $wid, 'mode' => $mode, 'event_type' => $type,
                'event_uuid' => wp_generate_uuid4(), 'created_at' => '2026-11-01 06:30:00',
            ]));
            return (int) $wpdb->insert_id;
        };
        $practice = $add(501, 'practice', 'word_outcome', ['is_correct' => 1, 'created_at' => '2026-11-01 05:30:00']);
        $ids = [
            501 => $add(501, 'practice', 'word_outcome', ['is_correct' => 0]),
            502 => $add(502, 'listening', 'category_study', ['created_at' => '2026-11-01 04:00:00']),
            503 => $add(503, 'self-check', 'word_outcome', ['is_correct' => 1]),
            504 => $add(504, 'learning', 'category_study', ['created_at' => '2026-11-02 04:59:59']),
            505 => $add(505, 'gender', 'word_exposure'),
        ];
        $add(0, 'listening', 'category_study');
        $add(506, 'practice', 'mode_session_complete');
        $add(507, 'practice', 'word_exposure', ['created_at' => '2026-11-01 03:59:59']);
        $add(508, 'practice', 'word_exposure', ['created_at' => '2026-11-02 05:00:00']);
        $add(509, 'practice', 'word_exposure', ['wordset_id' => $ws + 1]);
        $add(510, 'practice', 'word_exposure', ['user_id' => $uid + 1]);
        $today = ll_tools_wordset_level_daily_study($uid, $ws, $midnight);
        ksort($today['studied']);
        $this->assertSame($ids, $today['studied']);
        $this->assertSame([501 => $practice], $today['outcomes']);
        $this->assertSame([504 => $ids[504]], $today['learn']);
    }

    public function test_completing_the_only_review_word_leaves_the_learn_only_lesson_as_a_daily_goal(): void {
        global $wpdb;
        $now = time();
        $uid = self::factory()->user->create();
        wp_set_current_user($uid);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $practice = self::factory()->term->create(['taxonomy' => 'word-category']);
        $learn = self::factory()->term->create(['taxonomy' => 'word-category']);
        foreach ([$practice, $learn] as $cid) { ll_tools_set_category_wordset_owner($cid, $ws); }
        $scope = [1 => [['id' => $practice]], 2 => [['id' => $learn, 'practice_supported' => false]]];
        $days = [1 => 30, 2 => 30];
        $tables = ll_tools_user_progress_table_names();
        $old = gmdate('Y-m-d H:i:s', $now - DAY_IN_SECONDS * 60);
        $this->assertNotFalse($wpdb->insert($tables['words'], [
            'user_id' => $uid, 'wordset_id' => $ws, 'category_id' => $practice, 'word_id' => 601,
            'total_coverage' => 20, 'mastery_unlocked' => 1, 'stage' => 5, 'last_seen_at' => $old,
            'first_seen_at' => $old, 'updated_at' => $old,
        ]));
        $this->completeLlToolsSimulatedRequest();
        set_transient(ll_tools_wordset_level_member_key($ws, $practice), [601 => true], HOUR_IN_SECONDS);
        set_transient(ll_tools_wordset_level_member_key($ws, $learn), [602 => true, 601 => true], HOUR_IN_SECONDS);
        $start = static fn() => ll_tools_wordset_level_overall_review($ws, $uid, $scope, $days, $now, true);
        $overview = static fn() => ll_tools_wordset_level_dashboard($ws, $uid, $scope, $days, $now);
        $this->assertSame([601], $start()['activity']['session_word_ids']);
        $saved = get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true);
        $record = function ($word, $cid, $mode, $type) use ($wpdb, $tables, $uid, $ws, $now) {
            $this->assertNotFalse($wpdb->insert($tables['events'], [
                'user_id' => $uid, 'wordset_id' => $ws, 'category_id' => $cid, 'word_id' => $word,
                'mode' => $mode, 'event_type' => $type, 'is_correct' => $type === 'word_outcome' ? 1 : null,
                'event_uuid' => wp_generate_uuid4(), 'created_at' => gmdate('Y-m-d H:i:s', $now),
            ]));
        };
        $record(601, $practice, 'practice', 'word_outcome');
        $preview = $overview();
        $this->assertSame(0, $preview['levels'][2]['next_category_id'],
            'A small level can contribute a new word to the daily goal without a separate Learn suggestion.');
        foreach ([$preview['overall'], $start()] as $plan) {
            $this->assertSame('learning', $plan['activity']['mode']);
            $activity = $plan['activity'];
            $this->assertSame([602], $activity['bounded']['target_word_ids'] ?? $activity['session_word_ids']);
            if (isset($activity['bounded'])) {
                $this->assertSame([602, 601], $activity['session_word_ids']);
                $this->assertSame($learn, $activity['word_category_ids'][601]);
            }
            $this->assertSame(['due' => 1, 'learn' => 0], array_column($plan['goals'], 'done', 'reason'));
            $this->assertSame([601], $plan['due_word_ids']);
        }
        $this->assertSame($saved, get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true));
        $record(602, $learn, 'learning', 'category_study');
        $this->assertNull($overview()['overall']['activity']);
        $this->assertNull($start()['activity']);
    }

    public function test_completion_receipts_baseline_and_claim_once_per_learner_course_and_level(): void {
        $uid = self::factory()->user->create();
        $course = 88;
        $scope = [1 => [['id' => 41]], 2 => [['id' => 42]], 3 => []];
        $observe = static fn ($levels) => ll_tools_wordset_level_observe_completions($uid, $course, $scope, $levels);
        $this->assertSame(['history' => [1 => 1, 2 => 0], 'celebrate' => []], $observe([1 => '1', 2 => '0']));
        $this->assertSame(['history' => [2 => 1], 'celebrate' => [2]], $observe([2 => '1']));
        $this->assertSame(['history' => [2 => 1], 'celebrate' => []], $observe([2 => '1']));
        $this->assertSame(['history' => [1 => 1, 2 => 1], 'celebrate' => []], $observe([1 => '0', 2 => '0']));
        $this->assertWPError($observe([3 => 1]));
        $this->assertWPError($observe([4 => 1]));
        $this->assertWPError($observe([1 => 'yes']));
        $this->assertSame([], ll_tools_wordset_level_observe_completions($uid, $course+1, $scope, [2=>1])['celebrate']);
        $this->assertSame([$course=>[1=>1, 2=>1], $course+1=>[2=>1]], ll_tools_wordset_level_completion_history($uid));
        $this->assertSame([], ll_tools_wordset_level_completion_history(self::factory()->user->create()));
        $this->assertContains(ll_tools_wordset_level_completion_key(), ll_tools_privacy_local_erasure_meta_keys());
        $export = ll_tools_privacy_export_study_settings(get_userdata($uid)->user_email);
        $this->assertContains('ll-tools-level-completions-' . $uid, array_column($export['data'], 'item_id'));
    }

    public function test_completed_level_paints_from_verified_vocabulary_and_invalidates_after_changes_or_reset(): void {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $course);
        $scope = [1 => [['id' => $category]]];
        $words = ll_tools_user_progress_table_names()['words'];
        $seen = gmdate('Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS);
        $this->assertNotFalse($wpdb->insert($words, [
            'user_id' => $user, 'wordset_id' => $course, 'category_id' => $category, 'word_id' => 801,
            'total_coverage' => 20, 'mastery_unlocked' => 1, 'stage' => 5, 'last_seen_at' => $seen,
            'first_seen_at' => $seen, 'updated_at' => $seen,
        ]));
        $remembered = static fn () => ll_tools_wordset_level_saved_completions($user, $course, $scope);
        $publish = static function (array $members) use ($course, $category): void {
            set_transient(ll_tools_wordset_level_member_key($course, $category), $members, HOUR_IN_SECONDS);
        };
        $summary = static function () use ($user, $course, $scope) {
            $token = ll_tools_wordset_page_store_category_search_payload([
                'user_id' => $user, 'wordset_id' => $course,
                'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($course, $user),
                'level_policy' => ll_tools_wordset_level_policy_signature($course), 'level_scope' => $scope,
            ]);
            return ll_tools_wordset_level_request($user, [
                'wordset_id' => $course, 'token' => $token, 'operation' => 'summary', 'progressive' => 1,
            ]);
        };
        $this->completeLlToolsSimulatedRequest();
        $publish([801 => 1]);
        ll_tools_wordset_level_observe_completions($user, $course, $scope, [1 => 1]);
        $this->assertSame([], $remembered(), 'A browser observation cannot establish mastery.');
        $this->assertSame(1, $summary()['levels'][1]['mastered']);
        $this->assertSame([1 => true], $remembered());
        $this->assertSame([], ll_tools_wordset_level_saved_completions($user + 1, $course, $scope));
        $this->assertSame([], ll_tools_wordset_level_saved_completions($user, $course + 1, $scope));

        $shell = static function (array $completed, bool $signed_in = true) use ($course, $category): string {
            return ll_tools_wordset_level_render_initial_catalog([
                'wordsetId' => $course, 'i18n' => ll_tools_wordset_level_labels(), 'completedLevels' => $completed,
                'badgeLayout' => ['rows' => '3'],
                'levels' => [['level' => 1, 'categoryIds' => [$category]]],
            ], $signed_in);
        };
        $first_paint = $shell($remembered());
        $this->assertStringContainsString('class="ll-level-card is-complete"', $first_paint);
        $this->assertStringContainsString('ll-level-complete-trigger', $first_paint);
        $this->assertStringNotContainsString('ll-wordset-card__progress', $first_paint);
        $this->assertStringNotContainsString('is-complete', $shell($remembered(), false));
        $this->assertNotFalse($wpdb->update($words, ['incorrect' => 1], ['user_id' => $user, 'word_id' => 801]));
        $reviewed = $summary()['levels'][1];
        $this->assertSame(1, $reviewed['mastered']);
        $this->assertSame(1, $reviewed['hard'], 'A learned level must still refresh review flags.');

        // Changing a media/config cache version does not change the vocabulary.
        ll_tools_bump_category_cache_versions_only([$category]);
        $publish([801 => 1]);
        $this->assertSame([1 => true], $remembered(), 'A warm, unchanged vocabulary can verify the old completion.');
        $this->assertSame(1, $summary()['levels'][1]['mastered']);
        $this->assertSame([1 => true], $remembered());

        // A new target invalidates the old paint immediately and exposes the progress bar again.
        ll_tools_bump_category_cache_versions_only([$category]);
        $publish([801 => 1, 802 => 1]);
        $this->assertSame([], $remembered());
        $this->assertStringContainsString('ll-wordset-card__progress', $shell($remembered()));
        $level = $summary()['levels'][1];
        $this->assertSame(2, $level['total']);
        $this->assertSame(1, $level['mastered']);
        $this->assertSame(1, $level['new']);
        $this->assertSame([], $remembered());

        // Resetting progress removes the persisted proof as well as the underlying mastery.
        ll_tools_bump_category_cache_versions_only([$category]);
        $publish([801 => 1]);
        $this->assertSame(1, $summary()['levels'][1]['mastered']);
        $this->assertSame(1, ll_tools_reset_user_progress($user, ['wordset_id' => $course])['deleted_word_rows']);
        $this->assertSame([], $remembered());
        $this->assertSame(0, $summary()['levels'][1]['mastered']);
        $this->assertContains(ll_tools_wordset_level_completion_cache_key(), ll_tools_privacy_local_erasure_meta_keys());
    }

    public function test_level_history_batches_owned_lessons_and_keeps_newer_dates_from_legacy_aliases(): void
    {
        $user = self::factory()->user->create();
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        $older = '2025-06-14 12:00:00';
        $recent = '2025-09-01 12:00:00';
        $stored = [];
        for ($i = 0; $i < 20; ++$i) {
            $id = self::factory()->term->create(['taxonomy' => 'word-category']);
            ll_tools_set_category_wordset_owner($id, $course);
            $stored[$id] = ['wordset_id' => $course, 'last_seen_at' => $older];
        }
        $ids = array_keys($stored);
        $stored[999999] = ['wordset_id' => $course, 'last_seen_at' => $recent];
        update_user_meta($user, LL_TOOLS_USER_CATEGORY_PROGRESS_META, $stored);
        $term_reads = 0;
        $watch = static function ($args) use (&$term_reads) { ++$term_reads; return $args; };
        add_filter('get_terms_args', $watch);
        try {
            $this->assertSame(array_fill_keys($ids, $older), ll_tools_wordset_level_history($user, $course, $ids));
        } finally {
            remove_filter('get_terms_args', $watch);
        }
        $this->assertLessThan(5, $term_reads);
        $source = self::factory()->term->create(['taxonomy' => 'word-category']);
        $copy = ll_tools_get_or_create_isolated_category_copy($source, $course);
        $this->assertNotEquals($source, $copy);
        $stored[$copy] = ['wordset_id' => $course, 'last_seen_at' => $older];
        $stored[$source] = ['wordset_id' => $course, 'last_seen_at' => $recent];
        update_user_meta($user, LL_TOOLS_USER_CATEGORY_PROGRESS_META, $stored);
        $this->assertSame([$copy => $recent], ll_tools_wordset_level_history($user, $course, [$copy]));
        $this->assertSame($stored, get_user_meta($user, LL_TOOLS_USER_CATEGORY_PROGRESS_META, true));
    }

    public function test_level_totals_preview_does_not_freeze_goals_or_save_completions(): void
    {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $course);
        $scope = [1 => [['id' => $category]]];
        $word = self::factory()->post->create(['post_type' => 'words']);
        $seen = gmdate('Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS);
        $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['words'], [
            'user_id' => $user, 'wordset_id' => $course, 'category_id' => $category, 'word_id' => $word,
            'total_coverage' => 20, 'mastery_unlocked' => 1, 'stage' => 5, 'last_seen_at' => $seen,
            'first_seen_at' => $seen, 'updated_at' => $seen,
        ]));
        $this->completeLlToolsSimulatedRequest();
        set_transient(ll_tools_wordset_level_member_key($course, $category), [$word => 1], HOUR_IN_SECONDS);
        $token = ll_tools_wordset_page_store_category_search_payload([
            'user_id' => $user, 'wordset_id' => $course, 'level_scope' => $scope,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($course, $user),
            'level_policy' => ll_tools_wordset_level_policy_signature($course),
        ]);
        $request = ['wordset_id' => $course, 'token' => $token, 'operation' => 'summary', 'progressive' => 1];

        $locks = 0;
        $watch = static function (string $sql) use (&$locks): string {
            if (stripos($sql, 'GET_LOCK(') !== false) { ++$locks; }
            return $sql;
        };
        add_filter('query', $watch);
        try {
            $preview = ll_tools_wordset_level_request($user, $request + ['levels_only' => '1']);
        } finally {
            remove_filter('query', $watch);
        }
        $this->assertSame(0, $locks);
        $this->assertTrue($preview['levels_only']);
        $this->assertSame(1, $preview['levels'][1]['total']);
        $this->assertSame(1, $preview['levels'][1]['mastered']);
        $this->assertArrayNotHasKey('due', $preview);
        $this->assertArrayNotHasKey('review', $preview);
        $this->assertArrayNotHasKey('completion_updates', $preview);
        $this->assertFalse(ll_tools_wordset_level_daily_has_board($user, $course, time()));
        $this->assertSame([], ll_tools_wordset_level_completion_cache($user));

        $full = ll_tools_wordset_level_request($user, $request);
        $this->assertArrayHasKey('review', $full);
        $this->assertTrue(ll_tools_wordset_level_daily_has_board($user, $course, time()));
        $this->assertSame([1 => true], ll_tools_wordset_level_saved_completions($user, $course, $scope));
    }

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__, 2) . '/includes/lib/wordset-level-progress.php';
        ll_tools_install_user_progress_schema();
    }

    public function test_progressive_overview_returns_whole_ready_levels_and_defers_course_review(): void
    {
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $scope = [];
        for ($i = 0; $i < 70; ++$i) {
            $category = self::factory()->term->create(['taxonomy' => 'word-category']);
            ll_tools_set_category_wordset_owner($category, $wordset);
            $scope[$i < 68 ? 1 : $i - 66][] = ['id' => $category];
        }
        $this->completeLlToolsSimulatedRequest();
        $warm = ll_tools_wordset_level_member_key($wordset, $scope[3][0]['id']);
        set_transient($warm, [900001 => 7], HOUR_IN_SECONDS);
        $token = ll_tools_wordset_page_store_category_search_payload(['user_id' => $user, 'wordset_id' => $wordset,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset, $user),
            'level_policy' => ll_tools_wordset_level_policy_signature($wordset), 'level_scope' => $scope]);
        $request = ['wordset_id' => $wordset, 'token' => $token, 'operation' => 'summary', 'progressive' => 1,
            'resume_after' => 999999];
        $first = ll_tools_wordset_level_request($user, $request + ['levels_only' => 1]);
        $this->assertTrue($first['levels_only']);
        $this->assertSame([3], $first['ready_levels'], 'A later cached level can render before the first one.');
        $this->assertSame([3], array_keys($first['levels']));
        $this->assertSame(1, $first['levels'][3]['total']);
        $this->assertArrayHasKey('resume_after', $first);
        $this->assertContains($first['resume_after'], array_column($scope[1], 'id'));
        $this->assertLessThanOrEqual(33, $first['ready_lessons']);
        $this->assertArrayNotHasKey('review', $first);
        $request['ready_levels'] = '1,3,999'; // Hints never certify incomplete or out-of-scope levels.
        $request['resume_after'] = $scope[1][67]['id']; // Beyond two full batches: a stalled prefix must not starve the tail.
        $second = ll_tools_wordset_level_request($user, $request);
        $this->assertSame([2, 3], $second['ready_levels']);
        $this->assertSame([2], array_keys($second['levels']));
        $final = $second;
        for ($attempt = 0; !empty($final['preparing']) && $attempt < 70; ++$attempt) {
            $this->assertArrayNotHasKey('review', $final);
            $request['ready_levels'] = implode(',', $final['ready_levels']);
            $request['resume_after'] = $final['resume_after'];
            $final = ll_tools_wordset_level_request($user, $request);
        }
        $this->assertArrayNotHasKey('preparing', $final);
        $this->assertArrayHasKey('review', $final);
        unset($request['ready_levels'], $request['progressive']);
        $legacy = ll_tools_wordset_level_request($user, $request);
        $this->assertSame($legacy['levels'], $final['levels']);
        $this->assertSame($legacy['review'], $final['review']);
    }

    public function test_daily_goal_launch_resumes_cold_lessons_without_skipping_scope_or_changing_the_selected_goal(): void
    {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $categories = self::factory()->term->create_many(67, ['taxonomy' => 'word-category']);
        foreach ($categories as $cid) { ll_tools_set_category_wordset_owner($cid, $wordset); }
        $this->completeLlToolsSimulatedRequest();
        $scope = [1 => array_map(static fn($cid) => ['id' => $cid], $categories)];
        $keys = array_map(static fn($cid) => ll_tools_wordset_level_member_key($wordset, $cid), $categories);
        foreach ($keys as $index => $key) {
            // The hard word occurs twice. A resume hint must not change its owning lesson.
            $members = match ($index) { 0 => [800001 => 7, 800002 => 7], 66 => [800002 => 7], default => [] };
            set_transient($key, $members, HOUR_IN_SECONDS);
        }
        $now = current_time('mysql', true);
        foreach ([800001 => 0, 800002 => 1] as $word => $incorrect) {
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['words'], [
                'user_id' => $user, 'wordset_id' => $wordset, 'word_id' => $word, 'category_id' => $categories[0],
                'last_seen_at' => $now, 'first_seen_at' => $now, 'updated_at' => $now, 'total_coverage' => 1,
                'stage' => 1, 'incorrect' => $incorrect,
            ]));
        }
        $token = ll_tools_wordset_page_store_category_search_payload(['user_id' => $user, 'wordset_id' => $wordset,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset, $user),
            'level_policy' => ll_tools_wordset_level_policy_signature($wordset), 'level_scope' => $scope]);
        $base = ['wordset_id' => $wordset, 'token' => $token];
        $summary = ll_tools_wordset_level_request($user, $base + ['operation' => 'summary']);
        $this->assertSame('working', $summary['review']['reason']);
        $saved = get_user_meta($user, ll_tools_wordset_level_daily_meta_key(), true);
        $launch = $base + ['operation' => 'launch', 'level' => 0, 'launch_mode' => 'review', 'fast_start' => 1,
            'goal_day' => $summary['review']['day'], 'goal_reason' => 'hard'];

        // Expire more than two batches of lessons after the board has rendered.
        foreach (array_slice($keys, 1, 65) as $key) { delete_transient($key); }
        $result = ll_tools_wordset_level_request($user, $launch);
        $this->assertWPError($result);
        $this->assertSame('ll_level_progress_preparing', $result->get_error_code());
        $this->assertContains($result->get_error_data()['resume_after'], array_slice($categories, 1, 32));
        $this->assertFalse(get_transient($keys[65]));

        // A late cursor prioritizes the tail but cannot certify the missing middle.
        $result = ll_tools_wordset_level_request($user, $launch + ['resume_after' => (string) $categories[64]]);
        $this->assertWPError($result);
        $this->assertIsArray(get_transient($keys[65]));
        for ($attempt = 0; is_wp_error($result) && $attempt < 65; ++$attempt) {
            $this->assertSame('ll_level_progress_preparing', $result->get_error_code());
            $this->assertSame(503, $result->get_error_data()['status']);
            $result = ll_tools_wordset_level_request($user, $launch + ['resume_after' => (string) $result->get_error_data()['resume_after']]);
        }
        $this->assertIsArray($result);
        $this->assertSame('hard', $result['reason']);
        $this->assertSame([800002], $result['bounded']['word_ids']);
        $this->assertSame([800002 => $categories[0]], $result['word_category_ids']);
        $this->assertSame($saved, get_user_meta($user, ll_tools_wordset_level_daily_meta_key(), true));
    }

    public function test_fifty_word_lesson_projects_exact_ids_without_building_quiz_media(): void
    {
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $wordset);
        update_term_meta($category, 'll_quiz_prompt_type', 'text_translation');
        update_term_meta($category, 'll_quiz_option_type', 'text_title');
        $words = [];
        for ($i = 0; $i < 50; ++$i) {
            $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish',
                'post_title' => 'Level word ' . $i]);
            wp_set_post_terms($id, [$wordset], 'wordset');
            wp_set_post_terms($id, [$category], 'word-category');
            update_post_meta($id, 'word_translation', 'Meaning ' . $i);
            $words[] = $id;
        }
        $this->completeLlToolsSimulatedRequest();
        $worker_queries = 0;
        $watch = static function (string $sql) use (&$worker_queries): string {
            if (str_contains($sql, ll_tools_flashcard_payload_table_name())) { ++$worker_queries; }
            return $sql;
        };
        add_filter('query', $watch);
        try {
            $budget = 1;
            $members = ll_tools_wordset_level_members($wordset, $category, $budget);
        } finally {
            remove_filter('query', $watch);
        }
        $this->assertSame(0, $worker_queries);
        $this->assertIsArray($members);
        $this->assertEqualsCanonicalizing($words, array_keys($members));
    }

    public function test_counts_launch_and_historical_relationships_use_the_same_visible_words(): void
    {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ws = (int) wp_insert_term('Level test ' . wp_generate_uuid4(), 'wordset')['term_id'];
        $cat = (int) wp_insert_term('Family ' . wp_generate_uuid4(), 'word-category')['term_id'];
        update_term_meta($cat, 'll_quiz_prompt_type', 'audio');
        update_term_meta($cat, 'll_quiz_option_type', 'text_title');
        $ids = [];
        $published = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        for ($i = 0; $i < 6; $i++) {
            $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Family word ' . $i,
                'post_date' => get_date_from_gmt($published), 'post_date_gmt' => $published]);
            wp_set_post_terms($id, [$ws], 'wordset');
            wp_set_post_terms($id, [$cat], 'word-category');
            update_post_meta($id, 'word_translation', 'Family translation ' . $i);
            $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $id]);
            update_post_meta($audio, 'audio_file_path', '/wp-content/uploads/level-' . $i . '.mp3');
            $ids[] = $id;
        }
        $cat = ll_tools_get_effective_category_id_for_wordset($cat, $ws, true);
        $this->completeLlToolsSimulatedRequest();
        $old = gmdate('Y-m-d H:i:s', time() - 15 * DAY_IN_SECONDS);
        $tables = ll_tools_user_progress_table_names();
        $this->assertNotFalse($wpdb->insert($tables['words'], ['user_id' => $uid, 'word_id' => $ids[0], 'category_id' => $cat,
            'wordset_id' => $ws, 'last_seen_at' => $old, 'first_seen_at' => $old, 'updated_at' => $old, 'total_coverage' => 1]));
        $members = [['id' => $cat, 'learning_supported' => true, 'practice_supported' => true]];
        $dashboard = ll_tools_wordset_level_dashboard($ws, $uid, [1 => $members, 2 => $members], [1 => 7, 2 => 30]);
        $this->assertIsArray($dashboard);
        $this->assertSame(6, $dashboard['levels'][1]['total']);
        $this->assertSame('', get_post_meta($ids[0], '_ll_level_published_at', true));
        $this->assertSame('', get_post_meta($ids[0], '_ll_level_added_wordset_' . $ws, true));
        $this->assertSame(5, $dashboard['levels'][1]['new']);
        $this->assertSame(1, $dashboard['levels'][1]['working']);
        $this->assertArrayNotHasKey('added', $dashboard['levels'][1]);
        $this->assertSame(1, $dashboard['levels'][1]['due']);
        $this->assertSame(0, $dashboard['levels'][2]['due']);
        $this->assertSame(1, $dashboard['overall']['due']);
        $this->assertSame([$ids[0]], $dashboard['overall']['activity']['session_word_ids']);
        $this->assertSame([$cat], $dashboard['overall']['activity']['category_ids']);
        $this->assertSame($dashboard['overall']['activity'], ll_tools_wordset_level_launch($ws, $uid, $members, 7, 'due'));
        $this->assertNull(ll_tools_wordset_level_launch($ws, $uid, $members, 30, 'due'));

        $token = ll_tools_wordset_page_store_category_search_payload([
            'user_id' => $uid, 'wordset_id' => $ws,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($ws, $uid),
            'level_policy' => ll_tools_wordset_level_policy_signature($ws), 'level_scope' => [1 => $members],
        ]);
        $request = ['operation' => 'summary', 'wordset_id' => $ws, 'token' => $token];
        $initial = ll_tools_wordset_level_request($uid, $request);
        $this->assertSame(['due' => 1, 'learn' => 5, 'working' => 1], array_column($initial['review']['goals'], 'target', 'reason'));
        $this->assertSame(0, $initial['due']);
        $this->assertArrayNotHasKey('due_word_ids', $initial['review']);
        $this->assertSame('6 words', $initial['levels'][1]['learn_word_count_label']);
        $this->assertSame(['mode' => 'practice', 'category_ids' => [$cat], 'focus' => 'working', 'word_count' => 1,
            'word_count_label' => '1 word'],
            $initial['levels'][1]['practice_activity']);
        $level_practice = ll_tools_wordset_level_request($uid, array_merge($request,
            ['operation' => 'launch', 'level' => 1, 'launch_mode' => 'practice']));
        $this->assertSame([$ids[0]], $level_practice['bounded']['word_ids']);
        $this->assertSame('working', $level_practice['focus']);
        $this->assertSame([$ids[0] => $cat], $level_practice['word_category_ids']);
        $review_request = array_merge($request, ['operation' => 'launch', 'level' => 0, 'launch_mode' => 'review']);
        $fallback = ll_tools_wordset_level_request($uid, $review_request);
        $this->assertSame('due', $fallback['reason']);
        $this->assertSame([$ids[0]], $fallback['session_word_ids']);
        $this->assertSame([$ids[0]], $fallback['bounded']['word_ids']);
        $this->assertSame('ll_level_no_activity', ll_tools_wordset_level_request($uid,
            array_merge($review_request, ['launch_mode' => 'due']))->get_error_code());
        ll_tools_wordset_level_save_interval($uid, $ws, 1, 7);
        $this->assertSame(1, ll_tools_wordset_level_request($uid, $request)['due']);
        $this->assertSame('due', ll_tools_wordset_level_request($uid, $review_request)['reason']);

        $event = ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'mode' => 'practice',
            'word_id' => $ids[0], 'category_id' => $cat, 'wordset_id' => $ws, 'is_correct' => false];
        $this->assertSame(1, ll_tools_process_progress_events_batch($uid, [$event])['processed']);
        $after_miss = ll_tools_wordset_level_request($uid, $request);
        $this->assertSame(['due' => 0, 'learn' => 0, 'working' => 0], array_column($after_miss['review']['goals'], 'done', 'reason'));
        $this->assertSame([$ids[0]], ll_tools_wordset_level_request($uid, $review_request + ['goal_reason' => 'working'])['session_word_ids']);
        $event['is_correct'] = true;
        $event['had_wrong_before'] = true;
        $event['event_uuid'] = wp_generate_uuid4();
        $this->assertSame(1, ll_tools_process_progress_events_batch($uid, [$event])['processed']);
        $finished = ll_tools_wordset_level_request($uid, $request)['review'];
        $this->assertSame(['due' => 1, 'learn' => 0, 'working' => 1], array_column($finished['goals'], 'done', 'reason'));
        $this->assertSame('learn', $finished['reason']);
        $this->assertSame(5, $finished['count']);
        $learn = ll_tools_wordset_level_request($uid, array_merge($request, ['operation' => 'launch', 'launch_mode' => 'learn',
            'level' => 1, 'fast_start' => 1]));
        $this->assertIsArray($learn);
        $fresh = array_slice($ids, 1);
        $this->assertEqualsCanonicalizing($fresh, $learn['session_word_ids']);
        $this->assertSame(array_fill_keys($learn['session_word_ids'], $cat), $learn['word_category_ids']);
        $this->assertSame(1, $learn['bounded']['chunk_count'], 'Fast start cannot split an exact Learn round.');
        $this->assertSame($learn['session_word_ids'], $learn['bounded']['chunks'][0]['target_word_ids']);
        $this->assertNotEmpty($learn['bounded']['compatibility_key']);
    }

    public function test_hard_and_starred_launches_match_the_current_learners_counts_in_each_level(): void
    {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category_ids = [];
        for ($i = 0; $i < 4; ++$i) {
            $category = self::factory()->term->create(['taxonomy' => 'word-category']);
            ll_tools_set_category_wordset_owner($category, $wordset);
            $category_ids[] = $category;
        }
        [$unsupported, $first, $second, $other_level] = $category_ids;
        $scope = [1 => [['id' => $unsupported, 'practice_supported' => false], ['id' => $first], ['id' => $second]],
            2 => [['id' => $other_level]]];
        $this->completeLlToolsSimulatedRequest();
        // Warm the compact projections exactly as the level page does. A shared word can have several owners.
        $members = [$unsupported => [800008, 800090], $first => range(800001, 800008),
            $second => range(800008, 800016), $other_level => [800091]];
        foreach ($members as $category => $words) {
            set_transient(ll_tools_wordset_level_member_key($wordset, $category), array_fill_keys($words, true), HOUR_IN_SECONDS);
        }
        $now = current_time('mysql', true);
        // One miss at stage 1 reaches Hard. The same miss at stage 2 falls below the threshold.
        // The learned word stays mastered and reenters Hard after a miss.
        $progress = [800008 => [$first, 1, 1], 800090 => [$unsupported, 1, 1], 800091 => [$other_level, 1, 1],
            800016 => [$second, 1, 2], 800002 => [$first, 1, 5]];
        foreach ($progress as $word => [$category, $incorrect, $stage]) {
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['words'], [
                'user_id' => $user, 'word_id' => $word, 'category_id' => $category, 'wordset_id' => $wordset,
                'last_seen_at' => $now, 'first_seen_at' => $now, 'updated_at' => $now, 'total_coverage' => 1,
                'incorrect' => $incorrect, 'stage' => $stage, 'mastery_unlocked' => $stage === 5 ? 1 : 0,
                'correct_clean' => $stage === 5 ? 3 : 0,
            ]));
        }
        $stars = range(800001, 800016);
        update_user_meta($user, LL_TOOLS_USER_STARRED_META, array_merge($stars, [800090, 800091]));
        $token = ll_tools_wordset_page_store_category_search_payload(['user_id' => $user, 'wordset_id' => $wordset,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset, $user),
            'level_policy' => ll_tools_wordset_level_policy_signature($wordset), 'level_scope' => $scope]);
        $base = ['wordset_id' => $wordset, 'token' => $token];
        $launch = static function (string $filter, int $level, array $finished = []) use ($user, $base) {
            return ll_tools_wordset_level_request($user, $base + ['operation' => 'launch', 'level' => $level,
                'launch_mode' => $filter, 'finished_word_ids' => implode(',', $finished)]);
        };

        $summary = ll_tools_wordset_level_request($user, $base + ['operation' => 'summary']);
        $first_level = $summary['levels'][1];
        $this->assertSame([1, 3, 2, 16], [$first_level['mastered'], $first_level['working'],
            $first_level['hard'], $first_level['starred']]);
        $this->assertSame([1, 1], [$summary['levels'][2]['hard'], $summary['levels'][2]['starred']]);
        $goals = array_column($summary['review']['goals'], 'target', 'reason');
        $this->assertSame([3, 3, 1], [$goals['working'], $goals['hard'], $goals['least_recent']]);
        $daily = $base + ['operation' => 'launch', 'level' => 0, 'launch_mode' => 'review', 'goal_day' => $summary['review']['day']];
        $this->assertSame([800002, 800008, 800091],
            ll_tools_wordset_level_request($user, $daily + ['goal_reason' => 'hard'])['session_word_ids']);
        $this->assertSame([800002],
            ll_tools_wordset_level_request($user, $daily + ['goal_reason' => 'least_recent'])['session_word_ids']);
        $this->assertArrayNotHasKey('starred_activity', $summary['levels'][1]);
        $this->assertArrayNotHasKey('hard_activity', $summary['levels'][1]);
        $hard = $launch('hard', 1);
        $this->assertSame('practice', $hard['mode']);
        $this->assertSame([800002 => $first, 800008 => $first], $hard['word_category_ids']);
        $this->assertSame([800002, 800008], $hard['bounded']['word_ids']);
        $this->assertSame([800008], $launch('hard', 1, [800002])['session_word_ids']);
        $this->assertSame('ll_level_no_activity', $launch('hard', 1, [800002, 800008])->get_error_code());
        $starred = $launch('starred', 1);
        $played = $starred['session_word_ids'];
        $this->assertCount(8, $played);
        $this->assertSame($played, $starred['bounded']['word_ids']);
        $next = $launch('starred', 1, $played);
        $this->assertCount(8, $next['session_word_ids']);
        $this->assertSame([], array_intersect($played, $next['session_word_ids']));
        $this->assertEqualsCanonicalizing($stars, array_merge($played, $next['session_word_ids']));
        $this->assertSame($first, ($starred['word_category_ids'] + $next['word_category_ids'])[800008]);
        $this->assertSame('ll_level_no_activity', $launch('starred', 1, $stars)->get_error_code());
        foreach (['800001,,800002', [800001], str_repeat('1,', 60000) . '2'] as $invalid) {
            $error = ll_tools_wordset_level_request($user, $base + ['operation' => 'launch', 'level' => 1,
                'launch_mode' => 'starred', 'finished_word_ids' => $invalid]);
            $this->assertWPError($error);
            $this->assertSame('ll_level_action_invalid', $error->get_error_code());
            $this->assertSame(400, $error->get_error_data()['status']);
        }
        foreach (['hard', 'starred'] as $filter) {
            $this->assertSame([800091], $launch($filter, 2)['session_word_ids']);
            $this->assertSame('ll_level_unknown', $launch($filter, 0)->get_error_code());
            $this->assertNull(ll_tools_wordset_level_launch($wordset, 0, $scope[1], 30, $filter));
        }
        $remaining = $next['session_word_ids'];
        update_user_meta($user, LL_TOOLS_USER_STARRED_META, array_merge($played, [$remaining[0], 800091]));
        $this->assertSame([$remaining[0]], $launch('starred', 1, $played)['session_word_ids']);
        update_user_meta($user, LL_TOOLS_USER_STARRED_META, [800091]);
        $this->assertSame('ll_level_no_activity', $launch('starred', 1)->get_error_code());
        $other_user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($other_user);
        foreach (['hard', 'starred'] as $filter) {
            $this->assertSame('ll_level_access', $launch($filter, 1)->get_error_code());
            $this->assertSame('ll_level_scope_changed', ll_tools_wordset_level_request($other_user,
                $base + ['operation' => 'launch', 'level' => 1, 'launch_mode' => $filter])->get_error_code());
        }
    }

    public function test_due_and_hard_practice_keep_balanced_sets_with_exact_unplayed_targets(): void
    {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $wordset);
        $this->completeLlToolsSimulatedRequest();

        $ids = range(810001, 810025);
        set_transient(ll_tools_wordset_level_member_key($wordset, $category), array_fill_keys($ids, true), HOUR_IN_SECONDS);
        $token = ll_tools_wordset_page_store_category_search_payload(['user_id' => $user, 'wordset_id' => $wordset,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset, $user),
            'level_policy' => ll_tools_wordset_level_policy_signature($wordset), 'level_scope' => [1 => [['id' => $category]]]]);
        $base = ['wordset_id' => $wordset, 'token' => $token];
        $old = gmdate('Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS);
        $table = ll_tools_user_progress_table_names()['words'];
        foreach ($ids as $id) {
            $this->assertNotFalse($wpdb->insert($table, ['user_id' => $user, 'word_id' => $id, 'category_id' => $category,
                'wordset_id' => $wordset, 'last_seen_at' => $old, 'first_seen_at' => $old, 'updated_at' => $old,
                'total_coverage' => 1, 'incorrect' => 1, 'stage' => 1]));
        }

        $summary = ll_tools_wordset_level_request($user, $base + ['operation' => 'summary'])['levels'][1];
        $this->assertSame(25, $summary['due']);
        $this->assertSame(array_slice($ids, 0, 13), $summary['due_activity']['session_word_ids']);
        foreach (['due', 'hard'] as $filter) {
            $request = $base + ['operation' => 'launch', 'level' => 1, 'launch_mode' => $filter, 'fast_start' => 1];
            $finished = [];
            foreach ([13, 12] as $size) {
                $plan = ll_tools_wordset_level_request($user, $request + ['finished_word_ids' => implode(',', $finished)]);
                $expected = array_slice($ids, count($finished), $size);
                $this->assertSame($expected, $plan['session_word_ids']);
                $this->assertSame($expected, array_merge(...array_column($plan['bounded']['chunks'], 'word_ids')));
                $finished = array_merge($finished, $expected);
            }
            $this->assertSame('ll_level_no_activity', ll_tools_wordset_level_request($user,
                $request + ['finished_word_ids' => implode(',', $ids)])->get_error_code());
        }
        $this->assertSame(13, ll_tools_wordset_level_filter_batch_size(13));
        $this->assertSame(8, ll_tools_wordset_level_filter_batch_size(16));
    }

    public function test_menu_quizzes_keep_the_oldest_eligible_words_in_the_requested_level_and_gender_stage(): void
    {
        global $wpdb;
        $learner = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($learner);
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($wordset, 'll_wordset_has_gender', 1);
        update_term_meta($wordset, 'll_wordset_gender_options', ['Masculine', 'Feminine']);
        $categories = [];
        for ($i = 0; $i < 3; ++$i) {
            $category = self::factory()->term->create(['taxonomy' => 'word-category']);
            ll_tools_set_category_wordset_owner($category, $wordset);
            update_term_meta($category, 'll_quiz_prompt_type', 'audio');
            update_term_meta($category, 'll_quiz_option_type', 'text_title');
            $categories[] = $category;
        }
        $noun = term_exists('noun', 'part_of_speech') ?: wp_insert_term('Noun', 'part_of_speech', ['slug' => 'noun']);
        $isolation = term_exists('isolation', 'recording_type')
            ?: wp_insert_term('Isolation', 'recording_type', ['slug' => 'isolation']);
        $introduction = term_exists('introduction', 'recording_type')
            ?: wp_insert_term('Introduction', 'recording_type', ['slug' => 'introduction']);
        $table = ll_tools_user_progress_table_names()['words'];
        $words = [];
        for ($i = 0; $i <= 56; ++$i) {
            $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Word ' . $i]);
            $words[] = $word;
            $owner = $categories[$i === 56 ? 2 : $i % 2];
            wp_set_post_terms($word, [$wordset], 'wordset');
            // One shared word must consume only one of the available places.
            wp_set_post_terms($word, $i === 53 ? [$categories[0], $categories[1]] : [$owner], 'word-category');
            update_post_meta($word, 'word_translation', 'Meaning ' . $i);
            $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
            update_post_meta($audio, 'audio_file_path', '/wp-content/uploads/menu-' . $i . '.mp3');
            $type = $i === 55 ? $introduction : $isolation;
            wp_set_object_terms($audio, [(int) $type['term_id']], 'recording_type');
            if ($i !== 53 && $i !== 56) {
                update_post_meta($audio, 'recording_text', 'Word ' . $i);
            }
            if ($i === 54) {
                update_post_meta($audio, 'll_auto_transcription_review_fields', ['recording_text' => true]);
            }
            wp_set_post_terms($word, [(int) $noun['term_id']], 'part_of_speech');
            if ($i >= 55) { continue; } // Unstudied, with no noun gender.
            update_post_meta($word, 'll_grammatical_gender', $i % 2 ? 'Masculine' : 'Feminine');
            // Higher IDs were studied earlier. Alternate Gender stages within the same curriculum level.
            $last_seen = gmdate('Y-m-d H:i:s', strtotime('2026-08-01 UTC') - $i * DAY_IN_SECONDS);
            $this->assertNotFalse($wpdb->insert($table, ['user_id' => $learner, 'wordset_id' => $wordset,
                'category_id' => $owner, 'word_id' => $word, 'total_coverage' => 1, 'first_seen_at' => $last_seen,
                'last_seen_at' => $last_seen, 'updated_at' => $last_seen, 'gender_last_seen_at' => $last_seen,
                'gender_seen_total' => 2, 'gender_level' => $i % 2 ? 3 : 2]));
        }
        $this->completeLlToolsSimulatedRequest();
        $mode_flags = ['learning_supported' => true, 'practice_supported' => true, 'self_check_supported' => true,
            'listening_supported' => true, 'gender_supported' => true];
        $scope = [1 => [['id' => $categories[0]] + $mode_flags, ['id' => $categories[1]] + $mode_flags],
            2 => [['id' => $categories[2]] + $mode_flags]];
        $empty_lesson = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($empty_lesson, $wordset);
        $scope[3] = [
            ['id' => $categories[0], 'listening_supported' => false, 'gender_supported' => false] + $mode_flags,
            ['id' => $categories[1], 'gender_supported' => false] + $mode_flags,
            ['id' => $empty_lesson] + $mode_flags,
        ];
        $token_for = static function (int $viewer) use ($scope, $wordset): string {
            return ll_tools_wordset_page_store_category_search_payload(['wordset_id' => $wordset,
                'user_id' => $viewer, 'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset, $viewer),
                'level_policy' => ll_tools_wordset_level_policy_signature($wordset), 'level_scope' => $scope]);
        };
        $base = ['operation' => 'quiz', 'level' => 1, 'wordset_id' => $wordset, 'token' => $token_for($learner)];
        $ranked = array_reverse(array_slice($words, 0, 56));
        $fast = $base + ['launch_mode' => 'listening', 'fast_start' => 1];
        $cold = ll_tools_wordset_level_request($learner, $fast);
        $this->assertTrue($cold['stream_categories']);
        $this->assertSame([$categories[1], $categories[0]], $cold['category_ids'], 'The least recently studied lesson starts the stream.');
        $this->assertSame([], $cold['session_word_ids']);
        $this->assertArrayNotHasKey('starter_page', $cold, 'An absent payload generation never delays the cold handoff.');
        $term = get_term($categories[1], 'word-category');
        $scope_request = ll_tools_flashcards_resolve_payload_page_scope(['category_id' => $term->term_id,
            'wordset' => get_term($wordset, 'wordset')->slug, 'wordset_fallback' => '0',
            'prompt_type' => 'audio', 'option_type' => 'text_title']);
        $this->assertIsArray($scope_request);
        for ($batch = 0; $batch < 20; ++$batch) {
            $ready = ll_tools_flashcard_payload_ensure_ready($scope_request['scope']);
            if ($ready === true) { break; }
            $this->assertFalse($ready);
        }
        $this->assertTrue($ready);
        $with_page = ll_tools_wordset_level_request($learner, $fast);
        $this->assertSame($categories[1], $with_page['starter_page']['category_id']);
        $this->assertCount(12, $with_page['starter_page']['rows']);
        $after = ll_tools_flashcard_payload_read_page($scope_request['scope'], $with_page['starter_page']['next_cursor']);
        $this->assertIsArray($after);
        $this->assertNotEmpty($after['rows']);
        $this->assertEmpty(array_intersect(array_column($with_page['starter_page']['rows'], 'id'), array_column($after['rows'], 'id')));
        $overview = ll_tools_wordset_level_request($learner, array_merge($base, ['operation' => 'summary']));
        $this->assertIsArray($overview);
        $warm = ll_tools_wordset_level_request($learner, $fast);
        $this->assertSame($ranked, $warm['session_word_ids']);
        $this->assertSame([$ranked[0]], $warm['bounded']['chunks'][0]['word_ids']);
        $this->assertSame([$ranked[0]], array_column($warm['starter_rows'], 'id'));
        $this->assertNotEmpty($warm['starter_rows'][0]['audio']);
        $this->assertSame($ranked, array_merge(...array_column($warm['bounded']['chunks'], 'word_ids')));
        foreach (['learning' => 10, 'practice' => 20, 'self-check' => 50, 'listening' => 56] as $mode => $limit) {
            $result = ll_tools_wordset_level_request($learner, $base + ['launch_mode' => $mode]);
            $this->assertIsArray($result, is_wp_error($result) ? $result->get_error_message() : $mode);
            $this->assertSame($mode, $result['mode']);
            $eligible = $mode === 'self-check' ? array_values(array_diff($ranked, [$words[53], $words[54], $words[55]])) : $ranked;
            $this->assertSame(array_slice($eligible, 0, $limit), $result['session_word_ids'], $mode);
            $this->assertSame($result['session_word_ids'], array_merge(...array_column($result['bounded']['chunks'], 'word_ids')));
            $this->assertNotContains($categories[2], array_values($result['word_category_ids']));
        }
        $no_self_check = ll_tools_wordset_level_request($learner, array_replace($base, ['level' => 2, 'launch_mode' => 'self-check']));
        $this->assertWPError($no_self_check);
        $this->assertSame('ll_level_no_activity', $no_self_check->get_error_code());
        foreach ([2, 3] as $stage) {
            $result = ll_tools_wordset_level_request($learner, $base + ['launch_mode' => 'gender']);
            $this->assertIsArray($result, is_wp_error($result) ? $result->get_error_message() : 'Gender');
            $expected = array_map(static fn(int $i): int => $words[$i], range($stage === 2 ? 54 : 53, $stage === 2 ? 26 : 25, -2));
            $this->assertSame($expected, $result['session_word_ids']);
            $this->assertSame([$stage], array_values(array_unique(array_column(array_column($result['bounded']['chunks'], 'details'), 'gender_level'))));
            if ($stage === 2) {
                $now = current_time('mysql', true);
                $this->assertSame(1, $wpdb->update($table, ['last_seen_at' => $now, 'gender_last_seen_at' => $now],
                    ['user_id' => $learner, 'word_id' => $words[54]]));
                $this->completeLlToolsSimulatedRequest();
            }
        }
        $summary_request = array_merge($base, ['operation' => 'summary']);
        $summary = ll_tools_wordset_level_request($learner, $summary_request);
        $this->assertContains('listening', $summary['levels'][3]['modes']);
        $this->assertNotContains('gender', $summary['levels'][3]['modes'], 'An empty lesson cannot enable a mode.');
        update_user_meta($learner, LL_TOOLS_USER_GOALS_META, ['ignored_category_ids' => [$categories[1]]]);
        $summary = ll_tools_wordset_level_request($learner, $summary_request);
        $this->assertNotContains('listening', $summary['levels'][3]['modes'], 'Only the ignored nonempty lesson supported Listen.');
        $this->assertContains('practice', $summary['levels'][3]['modes']);
        $this->assertSame('ll_level_no_activity', ll_tools_wordset_level_request($learner,
            array_merge($base, ['level' => 3, 'launch_mode' => 'listening']))->get_error_code());
        wp_set_current_user(0);
        $this->assertWPError(ll_tools_wordset_level_request(0, $base + ['launch_mode' => 'listening']));
        $base['token'] = $token_for(0);
        $guest = ll_tools_wordset_level_request(0, $base + ['launch_mode' => 'gender']);
        $this->assertIsArray($guest, is_wp_error($guest) ? $guest->get_error_message() : 'Guest');
        $this->assertCount(10, $guest['session_word_ids']);
        $this->assertSame(1, $guest['bounded']['chunks'][0]['details']['gender_level']);
        $this->assertNotContains($words[55], $guest['session_word_ids']);
        $this->assertWPError(ll_tools_wordset_level_request(0, array_merge($base, ['operation' => 'summary'])));
        $this->assertWPError(ll_tools_wordset_level_request(0, array_merge($base, ['operation' => 'interval', 'days' => 45])));
    }

    public function test_exact_plan_chunks_preserve_rank_for_large_and_category_scattered_sessions(): void
    {
        $targets = range(501, 524);
        $owners = array_combine($targets, array_merge(range(11, 21), array_fill(0, 13, 21)));
        $activity = ll_tools_wordset_level_activity('practice', array_values($owners), $targets);
        $activity['word_category_ids'] = $owners;
        $plan = ll_tools_wordset_level_bounded_plan($activity);
        $this->assertFalse($plan['truncated']);
        $this->assertSame(24, $plan['matched_count']);
        $this->assertSame(24, $plan['planned_count']);
        $this->assertSame(3, $plan['chunk_count']);
        $this->assertSame($plan['chunks'][0]['word_ids'], $plan['word_ids']);
        $this->assertSame($plan['chunks'][0]['category_ids'], $plan['category_ids']);
        $this->assertSame($targets, array_merge(...array_column($plan['chunks'], 'word_ids')));
        foreach ($plan['chunks'] as $chunk) {
            $this->assertLessThanOrEqual(8, count($chunk['category_ids']));
            $this->assertLessThanOrEqual(12, count($chunk['word_ids']));
            $this->assertSame(array_values(array_unique(array_intersect_key($owners, array_flip($chunk['word_ids'])))),
                $chunk['category_ids']);
        }
    }

    public function test_global_review_budget_uses_unique_studied_eligible_words_and_shortest_interval(): void
    {
        $now = time();
        $old = gmdate('Y-m-d H:i:s', $now - 45 * DAY_IN_SECONDS);
        $all = array_fill_keys(range(1, 3000), $old);
        $rows = array_fill_keys(array_keys($all), ['total_coverage' => 1, 'last_seen_at' => $old]);
        $unseen = array_fill_keys(range(3001, 4500), $old);
        $members = [11 => $all, 12 => $all + $unseen, 13 => [5000 => $old]];
        $levels = [1 => [11 => []], 2 => [12 => [], 13 => ['practice_supported' => false]]];
        $rows[5000] = ['total_coverage' => 1, 'last_seen_at' => $old];
        $result = ll_tools_wordset_level_summarize(0, 0, $levels, $members, [], $rows, [1 => 90, 2 => 30], $now);
        $overall = $result['overall'];
        $this->assertSame(0, $result['levels'][1]['due']);
        $this->assertSame(3000, $result['levels'][2]['due']);
        $this->assertSame(range(1, 3000), $overall['due_word_ids']);
        $this->assertSame('due', $overall['reason']);
        $this->assertSame(120, $overall['count']);
        $this->assertSame(range(1, 120), $overall['activity']['session_word_ids']);
        $this->assertSame([12], $overall['activity']['category_ids']);
        $this->assertSame(array_fill_keys(range(1, 120), 12), $overall['activity']['word_category_ids']);
        $this->assertCount(12, $result['levels'][2]['due_activity']['session_word_ids']);

        // Only 7 of the 3,000 are still due. Keep the budget from inflating the selection.
        $recent = gmdate('Y-m-d H:i:s', $now);
        foreach (range(8, 3000) as $wid) { $rows[$wid]['last_seen_at'] = $recent; }
        $limited = ll_tools_wordset_level_summarize(0, 0, $levels, $members, [], $rows, [1 => 90, 2 => 30], $now)['overall'];
        $this->assertSame(7, $limited['count']);
        $this->assertSame(range(1, 7), $limited['activity']['session_word_ids']);
    }


    public function test_global_no_due_plan_uses_one_named_pool_and_filters_unsupported_stars(): void
    {
        $now = time();
        $today = gmdate('Y-m-d H:i:s', $now);
        $studied = ['total_coverage' => 1, 'last_seen_at' => $today];
        $mastered = $studied + ['mastery_unlocked' => 1, 'stage' => 5];
        $rows = [1 => $studied, 2 => $studied + ['incorrect' => 8], 3 => $mastered, 4 => $mastered];
        $members = [11 => array_fill_keys([1, 2, 3, 4], $today), 12 => [7 => $today]];
        $levels = [1 => [11 => [], 12 => ['practice_supported' => false]]];
        $plan = static function (array $progress, array $stars) use ($levels, $members, $now): array {
            return ll_tools_wordset_level_summarize(0, 0, $levels, $members, [], $progress, [1 => 30],
                $now, [], array_fill_keys($stars, true))['overall'];
        };
        $working = $plan($rows, [3, 7]);
        $this->assertSame(['working', 2, 0], [$working['reason'], $working['count'], $working['due']]);
        $this->assertSame([1, 2], $working['activity']['session_word_ids']);
        $rows[1] = $mastered;
        $only_hard = $plan($rows, [3, 7]);
        $this->assertSame(['working' => 1, 'hard' => 1, 'starred' => 1, 'least_recent' => 3],
            array_column($only_hard['goals'], 'target', 'reason'));
        $this->assertSame([2], $only_hard['activity']['session_word_ids']);
        $rows[2] = $mastered;
        $stars = $plan($rows, [3, 7]);
        $this->assertSame('starred', $stars['reason']);
        $this->assertSame([3], $stars['activity']['session_word_ids']);
        $rows[4]['last_seen_at'] = gmdate('Y-m-d H:i:s', $now - DAY_IN_SECONDS);
        $least_recent = $plan($rows, [7]);
        $this->assertSame('least_recent', $least_recent['reason']);
        $this->assertSame(4, array_column($least_recent['goals'], 'target', 'reason')['least_recent'],
            'When fewer than 100 learned words qualify, the daily target is their actual count.');
        $this->assertSame([4, 1, 2, 3], $least_recent['activity']['session_word_ids']);
        $this->assertNull($plan([], [7])['activity']);
    }

    public function test_advanced_level_practice_targets_unfinished_words_and_reinforces_only_their_lesson(): void
    {
        $now = time();
        $old = gmdate('Y-m-d H:i:s', $now - 60 * DAY_IN_SECONDS);
        $today = gmdate('Y-m-d H:i:s', $now);
        $familiar = ['total_coverage' => 1, 'mastery_unlocked' => 1, 'stage' => 5, 'last_seen_at' => $old];
        $rows = array_fill_keys(range(1, 11), $familiar);
        $rows[10] = ['total_coverage' => 1, 'last_seen_at' => $today];
        $members = [11 => array_fill_keys(range(1, 8), $old), 12 => [3 => $old, 9 => $old, 10 => $old, 11 => $old, 12 => $today]];
        $level = ll_tools_wordset_level_summarize(0, 0, [1 => [11 => [], 12 => []]], $members, [12 => $old],
            $rows, [1 => 30], $now)['levels'][1];
        $this->assertSame('mixed', $level['practice_activity']['focus']);
        $this->assertSame('New and in progress', $level['practice_activity']['label']);
        $this->assertSame(12, $level['next_category_id']);
        $this->assertSame(12, $level['practice_category_id']);
        $this->assertSame([12, 10, 3], $level['practice_activity']['session_word_ids']);
        $this->assertSame([12 => 12, 10 => 12, 3 => 12], $level['practice_activity']['word_category_ids']);
        $this->assertNotContains(12, $level['due_activity']['session_word_ids']);
        $this->assertNotContains(10, $level['due_activity']['session_word_ids']);
        $this->assertSame(11, $level['due_category_id']);
        // A level with a simple majority mastered still introduces its unseen words through Learn.
        foreach ([4, 5, 6] as $id) { unset($rows[$id]); }
        $early = ll_tools_wordset_level_summarize(0, 0, [1 => [11 => [], 12 => []]], $members, [12 => $old],
            $rows, [1 => 30], $now)['levels'][1];
        $this->assertSame('working', $early['practice_activity']['focus']);
        $this->assertSame([10, 3], $early['practice_activity']['session_word_ids']);
        $this->assertSame([], array_intersect([4, 5, 6, 12], $early['practice_activity']['session_word_ids']));
        $this->assertNotSame(0, $early['next_category_id']);
    }

    public function test_level_practice_moves_past_studied_targets_in_all_pool_sizes_until_the_next_local_day(): void
    {
        global $wpdb;
        update_option('timezone_string', 'Europe/Istanbul');
        $now = strtotime('2026-11-27 20:59:00 UTC');
        $today = gmdate('Y-m-d H:i:s', $now);
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $tables = ll_tools_user_progress_table_names();
        $learned = range(801001, 801012);
        $working = [801013, 801014];
        $other_working = range(801015, 801022);
        $categories = [];
        foreach ([$learned, $working, $other_working] as $index => $words) {
            $category = self::factory()->term->create(['taxonomy' => 'word-category']);
            ll_tools_set_category_wordset_owner($category, $wordset);
            $categories[] = ['id' => $category];
            $is_learned = $index === 0;
            $seen = $is_learned ? '2026-11-20 00:00:00' : $today;
            foreach ($words as $id) {
                $this->assertNotFalse($wpdb->insert($tables['words'], [
                    'user_id' => $user, 'wordset_id' => $wordset, 'category_id' => $category, 'word_id' => $id,
                    'total_coverage' => 1, 'stage' => $is_learned ? 5 : 1, 'mastery_unlocked' => (int) $is_learned,
                    'last_seen_at' => $seen, 'first_seen_at' => $seen, 'updated_at' => $seen,
                ]));
            }
        }
        $mixed_category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($mixed_category, $wordset);
        $this->completeLlToolsSimulatedRequest();
        foreach ([$learned, $working, $other_working] as $index => $words) {
            $key = ll_tools_wordset_level_member_key($wordset, $categories[$index]['id']);
            set_transient($key, array_fill_keys($words, true), HOUR_IN_SECONDS);
        }
        $unseen = 801023;
        $mixed = array_merge(array_slice($learned, 0, 6), $working, [$other_working[0], $unseen]);
        set_transient(ll_tools_wordset_level_member_key($wordset, $mixed_category), array_fill_keys($mixed, true), HOUR_IN_SECONDS);
        $scope = [1 => [$categories[0], $categories[1]], 2 => [$categories[1], $categories[2]],
            3 => [['id' => $mixed_category]], 4 => [$categories[1]]];
        $dashboard = static fn(int $at) => ll_tools_wordset_level_dashboard($wordset, $user, $scope, [], $at, false)['levels'];
        $correct = ['user_id' => $user, 'wordset_id' => $wordset, 'category_id' => $categories[1]['id'],
            'event_type' => 'word_outcome', 'mode' => 'practice', 'is_correct' => 1, 'created_at' => $today];
        $record = function (int $word, array $overrides = []) use ($wpdb, $tables, $correct): void {
            $this->assertNotFalse($wpdb->insert($tables['events'],
                ['word_id' => $word, 'event_uuid' => wp_generate_uuid4()] + $overrides + $correct));
        };

        $record($working[0], ['user_id' => $user + 1]);
        $record($working[0], ['wordset_id' => $wordset + 1]);
        $record($working[0], ['created_at' => '2026-11-26 20:59:59']);
        $initial = $dashboard($now);
        $this->assertSame($working, $initial[1]['practice_activity']['session_word_ids']);
        $this->assertNotContains($unseen, $initial[3]['practice_activity']['session_word_ids']);

        $record($working[0], ['event_type' => 'word_exposure', 'mode' => 'listening',
            'created_at' => '2026-11-26 21:00:00']); // Local midnight.
        $this->assertSame([$working[1]], $dashboard($now)[1]['practice_activity']['session_word_ids']);
        $record($working[1]);
        $levels = $dashboard($now);
        $card = $levels[1];
        $this->assertSame([12, 2, 0], [$card['mastered'], $card['working'], $card['new']]);
        $this->assertSame($categories[0]['id'], $card['practice_category_id']);
        $this->assertSame($learned, $card['practice_activity']['session_word_ids']);
        $this->assertSame($card['practice_activity'], ll_tools_wordset_level_launch($wordset, $user, $scope[1], 30, 'practice', $now, 1));
        $this->assertSame($other_working, $levels[2]['practice_activity']['session_word_ids'],
            'The ten-word shortcut must exclude targets studied through overlapping levels.');
        $this->assertNull($levels[4]['practice_activity'], 'A level with only the finished pair has no more suggested Practice today.');
        $record($other_working[0]);
        $mixed_level = $dashboard($now)[3];
        $this->assertSame([6, 3, 1], [$mixed_level['mastered'], $mixed_level['working'], $mixed_level['new']]);
        $this->assertContains($unseen, $mixed_level['practice_activity']['session_word_ids']);
        $this->assertSame([], array_intersect(array_merge($working, [$other_working[0]]), $mixed_level['practice_activity']['session_word_ids']));
        $record($learned[0], ['mode' => 'self-check']);
        $this->assertSame(array_slice($learned, 1), $dashboard($now)[1]['practice_activity']['session_word_ids'],
            'Previously mastered words also rotate after study today.');
        $this->assertSame($working, $dashboard($now + 60)[1]['practice_activity']['session_word_ids']);
    }

    public function test_learned_level_moves_from_hard_to_remaining_stars_then_to_fresh_learned_words(): void
    {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        $now = time();
        $yesterday = gmdate('Y-m-d H:i:s', $now - DAY_IN_SECONDS);
        $learned = ['total_coverage' => 3, 'mastery_unlocked' => 1, 'last_seen_at' => $yesterday];
        $hard = 91001;
        $star = 91002;
        $ordinary = 91003;
        $rows = [$hard => ['incorrect' => 8] + $learned, $star => $learned, $ordinary => $learned];
        $members = [$cid => array_fill_keys(array_keys($rows), LL_TOOLS_LEVEL_MEMBER_DIRECT)];
        $scope = [1 => [$cid => ['id' => $cid]]];
        $summarize = static fn($rows) => ll_tools_wordset_level_summarize($ws, $uid, $scope, $members,
            [$cid => $yesterday], $rows, [1 => 30], $now, [], [$hard => true, $star => true], false)['levels'][1];
        $first = $summarize($rows);
        $this->assertSame([3, 0, 1, 2], [$first['mastered'], $first['working'], $first['hard'], $first['starred']]);
        $this->assertSame('hard', $first['practice_activity']['focus']);
        $this->assertSame([$hard], $first['practice_activity']['session_word_ids']);
        $events = ll_tools_user_progress_table_names()['events'];
        foreach ([$hard => ['starred', $star], $star => ['mastered', $ordinary]] as $id => [$expected, $target]) {
            $this->assertNotFalse($wpdb->insert($events, ['user_id' => $uid, 'wordset_id' => $ws, 'category_id' => $cid,
                'word_id' => $id, 'event_type' => 'word_outcome', 'mode' => 'practice', 'is_correct' => 1,
                'event_uuid' => wp_generate_uuid4(), 'created_at' => gmdate('Y-m-d H:i:s', $now)]));
            $plan = $summarize($rows)['practice_activity'];
            $this->assertSame($expected, $plan['focus']);
            $this->assertSame([$target], $plan['session_word_ids']);
        }
    }

    public function test_starred_recommendation_previews_only_its_selected_words(): void
    {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $wordset);
        $words = [];
        $yesterday = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        foreach (['word-without-image', 'starred-direct', 'starred-shared', 'starred-linked', 'ordinary'] as $title) {
            $word_id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => $title]);
            wp_set_post_terms($word_id, [$wordset], 'wordset');
            wp_set_post_terms($word_id, [$category], 'word-category');
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['words'], [
                'user_id' => $uid, 'wordset_id' => $wordset, 'category_id' => $category, 'word_id' => $word_id,
                'total_coverage' => 3, 'stage' => 5, 'mastery_unlocked' => 1,
                'first_seen_at' => $yesterday, 'last_seen_at' => $yesterday, 'updated_at' => $yesterday,
            ]));
            $words[] = $word_id;
        }
        [$without_image, $direct, $shared, $linked, $ordinary] = $words;
        $attach = static function (string $file): int {
            $id = self::factory()->attachment->create(['post_mime_type' => 'image/jpeg']);
            update_post_meta($id, '_wp_attached_file', $file);
            return $id;
        };
        $direct_image = $attach('starred-direct.jpg');
        update_post_meta($direct, '_thumbnail_id', $direct_image);
        update_post_meta($shared, '_thumbnail_id', $direct_image);
        $linked_image = $attach('starred-linked.jpg');
        $image_post = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'publish']);
        update_post_meta($image_post, '_thumbnail_id', $linked_image);
        update_post_meta($linked, '_ll_autopicked_image_id', $image_post);
        update_post_meta($ordinary, '_thumbnail_id', $attach('ordinary.jpg'));
        $starred = [$without_image, $direct, $shared, $linked];
        update_user_meta($uid, LL_TOOLS_USER_STARRED_META, $starred);
        $this->completeLlToolsSimulatedRequest();
        set_transient(ll_tools_wordset_level_member_key($wordset, $category), array_fill_keys($words, LL_TOOLS_LEVEL_MEMBER_DIRECT), HOUR_IN_SECONDS);

        $token = ll_tools_wordset_page_store_category_search_payload(['user_id' => $uid, 'wordset_id' => $wordset,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset, $uid),
            'level_policy' => ll_tools_wordset_level_policy_signature($wordset), 'level_scope' => [1 => [['id' => $category]]]]);
        $request = ['wordset_id' => $wordset, 'token' => $token];
        $summary = static fn() => ll_tools_wordset_level_request($uid, $request + ['operation' => 'summary', 'levels_only' => 1]);
        $preview = $summary()['levels'][1]['practice_activity'];
        $this->assertSame('starred', $preview['focus']);
        $this->assertSame([ll_tools_get_masked_image_url($direct_image, 'medium'), ll_tools_get_masked_image_url($linked_image, 'medium')],
            $preview['thumbnail_urls']);
        $this->assertArrayNotHasKey('session_word_ids', $preview);

        $launch = ll_tools_wordset_level_request($uid, $request + ['operation' => 'launch', 'level' => 1, 'launch_mode' => 'practice']);
        $this->assertSame($starred, $launch['session_word_ids']);
        $this->assertArrayNotHasKey('thumbnail_urls', $launch);

        update_user_meta($uid, LL_TOOLS_USER_STARRED_META, [$without_image]);
        $preview = $summary()['levels'][1]['practice_activity'];
        $this->assertSame('starred', $preview['focus']);
        $this->assertSame([], $preview['thumbnail_urls']);
    }

    public function test_suggested_learning_fill_ranks_only_compatible_words_from_the_level(): void
    {
        $targets = [100 => 10];
        $members = [10 => [100 => true], 20 => array_fill_keys(range(12, 18), true),
            30 => [21 => true]];
        $image = ['option_type' => 'image', 'aspect_bucket' => 'square'];
        $meta = [10 => $image, 20 => $image, 30 => ['aspect_bucket' => 'portrait'] + $image];
        $candidate = ['status' => 'mastered', 'hard' => false, 'starred' => false, 'due' => false];
        // The input arrives oldest-first. Priority still beats age until the learned fallback.
        $ranked = [
            17 => $candidate,
            18 => $candidate,
            15 => ['status' => 'working'] + $candidate,
            14 => ['due' => true] + $candidate,
            13 => ['starred' => true, 'due' => true] + $candidate,
            12 => ['hard' => true, 'starred' => true, 'due' => true] + $candidate,
            21 => ['hard' => true] + $candidate,
            22 => ['hard' => true] + $candidate,
        ];
        $this->assertSame([100 => 10, 12 => 20, 13 => 20, 14 => 20, 15 => 20],
            ll_tools_wordset_level_suggested_learning_fill($targets, $members, $meta, $ranked));
        unset($ranked[14]);
        $this->assertSame([100 => 10, 12 => 20, 13 => 20, 15 => 20, 17 => 20],
            ll_tools_wordset_level_suggested_learning_fill($targets, $members, $meta, $ranked));
        unset($members[20]);
        $this->assertSame([], ll_tools_wordset_level_suggested_learning_fill($targets, $members, $meta, $ranked));
    }

    public function test_suggested_learn_preview_and_launch_use_the_same_five_word_plan(): void
    {
        global $wpdb;
        $learner = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($learner);
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        [$next, $review] = self::factory()->term->create_many(2, ['taxonomy' => 'word-category']);
        $tables = ll_tools_user_progress_table_names();
        $now = time();
        $today = gmdate('Y-m-d H:i:s', $now);
        $words = [];
        foreach ([$next, $review] as $category) {
            ll_tools_set_category_wordset_owner($category, $wordset);
            update_term_meta($category, 'll_quiz_prompt_type', 'audio');
            update_term_meta($category, 'll_quiz_option_type', 'text_title');
            for ($i = 0; $i < 5; ++$i) {
                $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish',
                    'post_title' => "Word $category $i"]);
                $words[$category][] = $word;
                wp_set_post_terms($word, [$wordset], 'wordset');
                wp_set_post_terms($word, [$category], 'word-category');
                $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish',
                    'post_parent' => $word]);
                update_post_meta($audio, 'audio_file_path', "/wp-content/uploads/level-learn-$category-$i.mp3");
            }
        }
        $study = static function (int $category, int $word, string $when, array $progress = []) use ($wpdb, $tables, $learner, $wordset) {
            return $wpdb->insert($tables['words'], $progress + ['user_id' => $learner, 'wordset_id' => $wordset,
                'category_id' => $category, 'word_id' => $word, 'total_coverage' => 3, 'stage' => 5,
                'mastery_unlocked' => 1, 'first_seen_at' => $when, 'last_seen_at' => $when, 'updated_at' => $when]);
        };
        foreach (array_slice($words[$next], 0, 4) as $word) {
            $this->assertNotFalse($study($next, $word, $today));
            $this->assertNotFalse($wpdb->insert($tables['events'], ['user_id' => $learner, 'wordset_id' => $wordset,
                'category_id' => $next, 'word_id' => $word, 'mode' => 'learning', 'event_type' => 'word_exposure',
                'event_uuid' => wp_generate_uuid4(), 'created_at' => $today]));
        }
        [$hard, $starred, $due, $working, $learned] = $words[$review];
        foreach ([[$hard, 1, ['incorrect' => 7]], [$starred, 2, []], [$due, 60, []],
            [$working, 20, ['mastery_unlocked' => 0, 'stage' => 2]], [$learned, 24, []]] as [$word, $age, $progress]) {
            $this->assertNotFalse($study($review, $word, gmdate('Y-m-d H:i:s', $now - $age * DAY_IN_SECONDS), $progress));
        }
        update_user_meta($learner, LL_TOOLS_USER_STARRED_META, [$starred]);
        $this->completeLlToolsSimulatedRequest();
        $scope = [['id' => $next], ['id' => $review]];
        $token = ll_tools_wordset_page_store_category_search_payload(['user_id' => $learner, 'wordset_id' => $wordset,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset, $learner),
            'level_policy' => ll_tools_wordset_level_policy_signature($wordset), 'level_scope' => [1 => $scope]]);
        $request = ['wordset_id' => $wordset, 'token' => $token];
        $preview = ll_tools_wordset_level_request($learner, $request + ['operation' => 'summary', 'levels_only' => 1]);
        $this->assertIsArray($preview, is_wp_error($preview) ? $preview->get_error_message() : 'Preview');
        $this->assertSame($next, $preview['levels'][1]['next_category_id']);
        $this->assertSame('5 words', $preview['levels'][1]['learn_word_count_label']);
        $this->assertTrue($preview['levels'][1]['learn_padded']);
        $this->assertArrayNotHasKey('learn_word_category_ids', $preview['levels'][1]);

        $launch = ll_tools_wordset_level_request($learner, $request + ['operation' => 'launch', 'level' => 1, 'launch_mode' => 'learn']);
        $this->assertIsArray($launch, is_wp_error($launch) ? $launch->get_error_message() : 'Launch');
        $expected = [$words[$next][4], $hard, $starred, $due, $working];
        $this->assertSame(5, $launch['recommended_learn_minimum']);
        $this->assertSame($expected, $launch['session_word_ids']);
        $this->assertSame([$next, $review], $launch['category_ids']);
        $this->assertSame([$words[$next][4] => $next] + array_fill_keys(array_slice($expected, 1), $review),
            $launch['word_category_ids']);
        $this->assertSame($expected, $launch['bounded']['target_word_ids']);
        $this->assertSame($expected, $launch['bounded']['chunks'][0]['word_ids']);
    }

    public function test_level_suggestions_use_today_even_before_word_progress_is_available(): void
    {
        global $wpdb;
        $uid = self::factory()->user->create();
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $seen_id = 802101;
        $fresh_id = 802102;
        $table = ll_tools_user_progress_table_names()['events'];
        $this->assertNotFalse($wpdb->insert($table, ['user_id' => $uid, 'wordset_id' => $wordset, 'category_id' => 1,
            'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_exposure', 'mode' => 'listening',
            'word_id' => $seen_id, 'created_at' => gmdate('Y-m-d H:i:s', $now)]));
        $members = [1 => [$seen_id => true], 2 => [$seen_id => true, $fresh_id => true], 3 => [],
            4 => [$fresh_id => true, 802103 => true], 5 => [802104 => true]];
        $levels = [1 => [1 => []], 2 => [1 => [], 2 => []], 3 => [2 => ['learning_supported' => false]],
            4 => [3 => []], 5 => [4 => [], 5 => []]];
        $result = ll_tools_wordset_level_summarize($wordset, $uid, $levels, $members, [], [], [], $now, [], [], false)['levels'];
        $this->assertSame([0, 0, 1], [$result[1]['next_category_id'], $result[1]['studied'], $result[1]['new']]);
        $this->assertTrue($result[1]['has_study_today']);
        $this->assertNull($result[1]['practice_activity']);
        $this->assertSame(0, $result[2]['next_category_id']);
        $this->assertSame([], $result[2]['learn_word_ids']);
        $this->assertSame(0, $result[2]['learn_word_count']);
        $this->assertSame([$fresh_id], $result[2]['practice_activity']['session_word_ids']);
        $this->assertSame([$fresh_id], $result[3]['practice_activity']['session_word_ids']);
        $this->assertSame(3, $result[4]['next_category_id'], 'An unvisited exercise-only lesson remains available.');
        $this->assertSame(0, $result[4]['learn_word_count']);
        $this->assertSame(0, $result[5]['next_category_id'], 'An untouched level below the minimum offers no Learn suggestion.');

        $unseen = range($fresh_id, $fresh_id + 10);
        $practice_only = ll_tools_wordset_level_summarize($wordset, $uid, [1 => [2 => ['learning_supported' => false]]],
            [2 => array_fill_keys(array_merge([$seen_id], $unseen), true)], [],
            [$seen_id => ['total_coverage' => 1, 'last_seen_at' => gmdate('Y-m-d H:i:s', $now)]], [], $now);
        $this->assertSame($unseen, $practice_only['levels'][1]['practice_activity']['session_word_ids'] ?? [],
            'A partially studied Practice-only lesson can offer unseen targets when its familiar word was studied today.');
        $this->assertSame('unseen', $practice_only['levels'][1]['practice_activity']['focus']);
        $this->assertSame([$seen_id], $practice_only['overall']['activity']['session_word_ids'],
            'Listening alone does not complete the explicit daily Practice goal for this word.');
    }

    public function test_mixed_lesson_practice_labels_the_focus_of_the_round(): void
    {
        $now = time();
        $last = gmdate('Y-m-d H:i:s', $now - DAY_IN_SECONDS);
        $studied = ['total_coverage' => 1, 'last_seen_at' => $last];
        $learned = $studied + ['mastery_unlocked' => 1, 'stage' => 5];
        $members = [11 => array_fill_keys(range(1, 8), true), 12 => array_fill_keys(range(9, 20), true)];
        $rows = array_fill_keys(range(1, 20), $learned);
        $levels = [1 => [11 => [], 12 => []]];
        $summary = ll_tools_wordset_level_summarize(0, 0, $levels, $members, [], $rows, [1 => 30], $now);
        $practice = $summary['levels'][1]['practice_activity'];
        $this->assertSame(range(1, 12), $practice['session_word_ids']);
        $this->assertSame('mastered', $practice['focus']);
        $this->assertSame('12 learned words', $practice['label']);

        $rows[1] = $rows[9] = $studied + ['incorrect' => 8];
        $hard = ll_tools_wordset_level_summarize(0, 0, $levels, $members, [], $rows, [1 => 30], $now)['levels'][1]['practice_activity'];
        $this->assertSame([1, 9, 2], $hard['session_word_ids']);
        $this->assertSame('hard', $hard['focus']);
        $this->assertSame('Hard words · 2', $hard['label']);

        $rows[1] = $studied;
        unset($rows[20]);
        $summary = ll_tools_wordset_level_summarize(0, 0, $levels, $members, [], $rows, [1 => 30], $now);
        $practice = $summary['levels'][1]['practice_activity'];
        $this->assertSame([20, 1, 9, 10], $practice['session_word_ids']);
        $this->assertSame('mixed', $practice['focus']);
        $this->assertSame('New and in progress', $practice['label']);
    }

    public function test_ten_or_more_eligible_in_progress_words_form_the_whole_level_session(): void
    {
        $now = time();
        $recent = ['total_coverage' => 1, 'last_seen_at' => gmdate('Y-m-d H:i:s', $now)];
        $hard = ['incorrect' => 8, 'last_seen_at' => gmdate('Y-m-d H:i:s', $now - DAY_IN_SECONDS)] + $recent;
        $learned = ['mastery_unlocked' => 1, 'stage' => 5] + $recent;
        $members = [
            11 => array_fill_keys(array_merge(range(1, 5), range(41, 140)), true),
            12 => array_fill_keys(array_merge([3], range(6, 40)), true),
            13 => [200 => true],
        ];
        $levels = [1 => [11 => [], 12 => [], 13 => ['practice_supported' => false]]];
        foreach ([9, 10, 11, 25] as $count) {
            $rows = array_fill_keys(range(1, 139), $learned); // 140 is new in this nearly complete level.
            foreach (range(1, $count) as $id) { $rows[$id] = $recent; }
            $rows[$count] = $hard;
            $rows[200] = $recent; // Studied, but its only category cannot launch Practice.
            $level = ll_tools_wordset_level_summarize(0, 0, $levels, $members, [], $rows, [], $now)['levels'][1];
            $activity = $level['practice_activity'];
            if ($count === 9) {
                $this->assertSame('mixed', $activity['focus']);
                $this->assertContains(140, $activity['session_word_ids']);
                $this->assertCount(12, $activity['session_word_ids']);
                $this->assertNotContains(200, $activity['session_word_ids']);
                continue;
            }
            // Keep the older hard word first and a shared word in its first practice-eligible lesson.
            $expected = array_merge([$count], range(1, $count - 1));
            $this->assertSame('working', $activity['focus']);
            $this->assertSame($expected, $activity['session_word_ids']);
            $this->assertSame($count . ' words in progress', $activity['label']);
            foreach ($expected as $id) {
                $this->assertSame($id <= 5 ? 11 : 12, $activity['word_category_ids'][$id]);
            }
            $plan = ll_tools_wordset_level_bounded_plan($activity);
            $this->assertSame(array_chunk($expected, 12), array_column($plan['chunks'], 'word_ids'));
        }
    }

    public function test_large_generation_checkpoints_250_ids_without_publishing_partial_counts(): void
    {
        global $wpdb;
        $this->assertTrue(ll_tools_install_flashcard_payload_schema());
        $hash = hash('sha256', wp_generate_uuid4());
        $generation = hash('sha256', wp_generate_uuid4());
        $key = 'll_lvl_test_' . substr($hash, 0, 20);
        update_option(ll_tools_flashcard_payload_state_option($hash), [
            'scope_hash' => $hash, 'generation' => $generation, 'published_generation' => $generation, 'status' => 'completed',
        ], false);
        $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        $table = ll_tools_flashcard_payload_table_name();
        $values = [];
        for ($n = 0; $n <= 250; ++$n) {
            $values[] = $wpdb->prepare("(%s,%s,7,'word',%d,0,'{}',%s)", $hash, $generation, $id + $n, gmdate('Y-m-d H:i:s'));
        }
        $this->assertSame(251, $wpdb->query("INSERT INTO {$table}
            (scope_hash,generation,category_id,row_kind,row_id,sort_group,payload,updated_at) VALUES " . implode(',', $values)));
        $checkpoint = $key . '_p_' . substr($generation, 0, 20);
        set_transient($checkpoint, ['cursor' => $id + 249, 'sort_group' => 0], HOUR_IN_SECONDS);
        $block_checkpoint = static fn($new, $old) => $old;
        add_filter('pre_update_option__transient_' . $checkpoint, $block_checkpoint, 10, 2);
        try {
            $failed = ll_tools_wordset_level_project_generation($key, $hash, $generation);
            $this->assertWPError($failed);
            $this->assertSame('ll_level_progress_unavailable', $failed->get_error_code());
            $this->assertFalse(get_transient($key));
        } finally {
            remove_filter('pre_update_option__transient_' . $checkpoint, $block_checkpoint);
        }
        $first = ll_tools_wordset_level_project_generation($key, $hash, $generation);
        $this->assertWPError($first);
        $this->assertSame('ll_level_progress_preparing', $first->get_error_code());
        $this->assertFalse(get_transient($key));
        $cursor = get_transient($key . '_p_' . substr($generation, 0, 20));
        $this->assertSame($id + 249, $cursor['cursor']);
        $this->assertArrayHasKey($id, $cursor['members']);
        // Simulate an options-table failure after the last page has been projected.
        $block_final = static function (string $sql) use ($key): string {
            if (str_starts_with($sql, 'INSERT INTO') && str_contains($sql, "'_transient_$key'")) {
                return 'SELECT 1 WHERE 0';
            }
            return $sql;
        };
        add_filter('query', $block_final);
        try {
            $failed = ll_tools_wordset_level_project_generation($key, $hash, $generation);
            $this->assertWPError($failed);
            $this->assertSame('ll_level_progress_unavailable', $failed->get_error_code());
            $this->assertSame($cursor, get_transient($checkpoint));
        } finally {
            remove_filter('query', $block_final);
        }
        $final = ll_tools_wordset_level_project_generation($key, $hash, $generation);
        $this->assertIsArray($final);
        $this->assertArrayHasKey($id, $final);
        $this->assertSame($final, get_transient($key));
        $this->assertFalse(get_transient($key . '_p_' . substr($generation, 0, 20)));
    }

    public function test_distinct_bins_placement_and_batch_rotation_with_duplicate_memberships(): void
    {
        $now = time();
        $old = gmdate('Y-m-d H:i:s', $now - 40 * DAY_IN_SECONDS);
        $today = gmdate('Y-m-d H:i:s', $now);
        $members = [11 => [], 12 => [], 13 => [], 14 => []];
        $progress = [];
        for ($i = 1; $i <= 16; $i++) {
            $members[11][$i] = $old;
            $members[12][$i] = $old;
            $progress[$i] = ['total_coverage' => 1, 'last_seen_at' => $old];
        }
        $progress[1] += ['mastery_unlocked' => 1, 'stage' => 5];
        $members[13][22] = $today;
        $members[14] = [23 => $today] + array_intersect_key($members[11], array_fill_keys(range(1, 4), true));
        $levels = [1 => array_fill_keys([11, 12, 13, 14], []), 2 => [12 => []]];
        $history = [11 => $old, 12 => $old];
        $first = ll_tools_wordset_level_summarize(0, 0, $levels, $members, $history, $progress, [1 => 5, 2 => 35], $now, [13 => true]);
        $one = $first['levels'][1];
        $this->assertSame([18, 1, 15, 2], [$one['total'], $one['mastered'], $one['working'], $one['new']]);
        $this->assertSame(14, $one['next_category_id']);
        $this->assertSame(16, $first['overall']['due']);
        $this->assertCount(12, $first['overall']['activity']['session_word_ids']);
        foreach ($first['overall']['activity']['session_word_ids'] as $wid) {
            $progress[$wid]['last_seen_at'] = $today;
        }
        $next = ll_tools_wordset_level_summarize(0, 0, $levels, $members, $history, $progress, [1 => 5, 2 => 35], $now);
        $this->assertSame(4, $next['overall']['due']);
        $this->assertSame([13, 14, 15, 16], $next['overall']['activity']['session_word_ids']);
    }

    public function test_date_order_preserves_each_selected_words_category_across_levels(): void
    {
        $now = time();
        $older = gmdate('Y-m-d H:i:s', $now - 90 * DAY_IN_SECONDS);
        $old = gmdate('Y-m-d H:i:s', $now - 60 * DAY_IN_SECONDS);
        $members = [11 => [3 => $older], 12 => [3 => $older, 4 => $older]];
        $rows = [3 => ['total_coverage' => 1, 'last_seen_at' => $old], 4 => ['total_coverage' => 1, 'last_seen_at' => $older]];
        $levels = [1 => [11 => [], 12 => []], 2 => [12 => []]];
        $dashboard = ll_tools_wordset_level_summarize(0, 0, $levels, $members, [], $rows, [1 => 7, 2 => 7], $now);
        $this->assertSame([4, 3], $dashboard['overall']['activity']['session_word_ids']);
        $this->assertSame([4 => 12, 3 => 11], $dashboard['overall']['activity']['word_category_ids']);
        $this->assertSame([4 => 12, 3 => 11], $dashboard['levels'][1]['due_activity']['word_category_ids']);
    }

    public function test_clones_and_imports_leave_legacy_notification_metadata_local(): void
    {
        require_once LL_TOOLS_BASE_PATH . 'includes/admin/export-import.php';
        $source = self::factory()->post->create();
        $target = self::factory()->post->create();
        update_post_meta($source, '_ll_level_published_at', '2020-01-01 00:00:00');
        update_post_meta($target, '_ll_level_published_at', '2025-01-01 00:00:00');
        update_post_meta($source, 'word_translation', 'example');
        ll_tools_copy_post_meta($source, $target);
        $this->assertSame('2025-01-01 00:00:00', get_post_meta($target, '_ll_level_published_at', true));
        $this->assertSame('example', get_post_meta($target, 'word_translation', true));
        $this->assertArrayNotHasKey('_ll_level_published_at', ll_tools_prepare_meta_for_export(get_post_meta($source)));
        $this->assertFalse(ll_tools_import_should_replace_post_meta_key('_ll_level_published_at', 'words'));
        $this->assertFalse(ll_tools_import_should_replace_term_meta_key('_ll_level_entry_234', 'word-category'));
    }

    public function test_hundreds_of_warm_memberships_use_batched_reads_and_preserve_private_scope(): void
    {
        global $wpdb;
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $count = 201;
        $categories = [];
        $prefix = 'benchmark-' . wp_generate_uuid4();
        // Only the materialized projections are relevant to a warm read. Seed
        // exact term rows without running authoring/media workflows 201 times.
        for ($i = 0; $i < $count; ++$i) {
            $name = $prefix . '-' . $i;
            $wpdb->insert($wpdb->terms, ['name' => $name, 'slug' => $name]);
            $id = (int) $wpdb->insert_id;
            $wpdb->insert($wpdb->term_taxonomy, ['term_id' => $id, 'taxonomy' => 'word-category', 'description' => '']);
            $wpdb->insert($wpdb->termmeta, ['term_id' => $id, 'meta_key' => LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, 'meta_value' => $wordset]);
            $categories[] = $id;
        }
        $private = end($categories);
        update_term_meta($private, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->completeLlToolsSimulatedRequest();
        foreach ($categories as $index => $id) {
            $word = 8000001 + $index * 12;
            $projection = array_fill_keys(range($word, $word + 11), '2020-01-01 00:00:00');
            $key = ll_tools_wordset_level_member_key($wordset, $id);
            if ($id === $private) {
                // Simulate an extant shared cache and a different learner.
                set_transient($key, [], HOUR_IN_SECONDS);
                set_transient($key . '_u' . ($user + 1), [], HOUR_IN_SECONDS);
                $key .= '_u' . $user;
            }
            set_transient($key, $projection, HOUR_IN_SECONDS);
        }
        wp_cache_flush();
        ll_tools_epoch_request_cache_reset();
        $before = $wpdb->num_queries;
        $summary = ll_tools_wordset_level_dashboard($wordset, $user, [1 => $categories]);
        $queries = $wpdb->num_queries - $before;
        $this->assertIsArray($summary);
        $this->assertSame(12 * $count, $summary['levels'][1]['total']);
        // WordPress 6.1–6.3 lack the bulk options API but still batch the
        // authoritative term, visibility, and category version reads.
        $maximum = function_exists('wp_prime_option_caches') ? 70 : 2 * $count + 70;
        $this->assertLessThan($maximum, $queries);
        $old_key = ll_tools_wordset_level_member_key($wordset, $private);
        ll_tools_bump_category_cache_versions_only([$private]);
        $this->assertNotSame($old_key, ll_tools_wordset_level_member_key($wordset, $private));
    }

    public function test_historical_context_success_obeys_each_levels_interval_and_never_grants_direct_mastery(): void
    {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        $ws = (int) wp_insert_term('Context ' . wp_generate_uuid4(), 'wordset')['term_id'];
        $now = time();
        $old = gmdate('Y-m-d H:i:s', $now - 60 * DAY_IN_SECONDS);
        $recent = gmdate('Y-m-d H:i:s', $now - 10 * DAY_IN_SECONDS);
        $source = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        $base = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        update_option('ll_tools_context_review_' . $ws, wp_json_encode([[$source, $base]]), false);
        $rows = [$base => ['total_coverage' => 1, 'mastery_unlocked' => 1, 'stage' => 5, 'last_seen_at' => $old],
            $source => ['total_coverage' => 1, 'last_seen_at' => gmdate('Y-m-d H:i:s', $now)]];
        $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
            'user_id' => $uid, 'wordset_id' => $ws, 'word_id' => $source, 'event_uuid' => wp_generate_uuid4(),
            'event_type' => 'word_outcome', 'mode' => 'practice', 'is_correct' => 1, 'created_at' => $recent,
        ]));
        $reads = 0;
        $watch = static function (string $sql) use (&$reads, $ws): string {
            if (str_contains($sql, "option_name = 'll_tools_context_review_$ws'")) { ++$reads; }
            return $sql;
        };
        add_filter('query', $watch);
        try {
            $result = ll_tools_wordset_level_summarize($ws, $uid, [1 => [7 => []], 2 => [7 => []]], [7 => [$base => $old, $source => $old]],
                [7 => $old], $rows, [1 => 7, 2 => 30], $now);
        } finally {
            remove_filter('query', $watch);
        }
        $this->assertSame(1, $reads, 'The level summaries and course review share one graph snapshot.');
        $this->assertSame(1, $result['levels'][1]['due']);
        $this->assertSame(0, $result['levels'][2]['due']);
        $this->assertSame([$base], $result['overall']['activity']['session_word_ids']);
        $this->assertSame(1, $result['levels'][2]['mastered']);
        $this->assertSame(1, $result['levels'][2]['working']);
    }

    public function test_pending_richer_word_in_another_level_suppresses_the_base_only_on_the_whole_course(): void
    {
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $source = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        $base = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        foreach ([$source, $base] as $wid) { wp_set_post_terms($wid, [$ws], 'wordset'); }
        update_option('ll_tools_context_review_' . $ws, wp_json_encode([[$source, $base]]), false);
        $now = time();
        $old = gmdate('Y-m-d H:i:s', $now - 100 * DAY_IN_SECONDS);
        $recent = gmdate('Y-m-d H:i:s', $now - 20 * DAY_IN_SECONDS);
        $rows = [$base => ['total_coverage' => 1, 'mastery_unlocked' => 1, 'stage' => 5, 'last_seen_at' => $old],
            $source => ['total_coverage' => 1, 'last_seen_at' => $recent]];
        $levels = [1 => [11 => []], 2 => [12 => []]];
        $members = [11 => [$base => $old], 12 => [$source => $old]];
        $first = ll_tools_wordset_level_summarize($ws, $uid, $levels, $members, [], $rows, [1 => 90, 2 => 7], $now);
        $this->assertSame(1, $first['levels'][1]['due']);
        $this->assertSame(1, $first['levels'][2]['due']);
        $this->assertSame([$source], $first['overall']['due_word_ids']);
        $reverse = ll_tools_wordset_level_summarize($ws, $uid, $levels, $members, [], $rows, [1 => 7, 2 => 90], $now);
        $this->assertSame([$base], $reverse['overall']['due_word_ids']);
    }
}
