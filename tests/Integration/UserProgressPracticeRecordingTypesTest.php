<?php
declare(strict_types=1);

final class UserProgressPracticeRecordingTypesTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (function_exists('ll_tools_install_user_progress_schema')) {
            ll_tools_install_user_progress_schema();
        }
    }

    public function test_word_rush_scores_isolation_hits_and_corrections_as_practice(): void
    {
        [$uid, $child] = self::factory()->user->create_many(2, ['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($uid, $child));
        [$id, $cid, $ws] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Find this', 'isolation' => 'Example',
        ]);
        $target = [
            'mode' => 'practice', 'word_id' => $id, 'category_id' => $cid, 'wordset_id' => $ws,
            'payload' => [
                'recording_type' => 'isolation', 'available_recording_types' => ['question', 'isolation'],
                'game_slug' => 'word-rush', 'event_source' => 'word_rush',
            ],
        ];
        // The first tap earns the exposure coin. A correction and a replayed batch earn no extra coins.
        foreach ([[false, false, 1], [true, true, 1], [true, false, 2]] as [$correct, $retry, $coins]) {
            $events = [];
            if (!$retry) {
                $events[] = $target + ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_exposure'];
            }
            $events[] = [
                'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome',
                'is_correct' => $correct, 'had_wrong_before' => $retry,
                'payload' => $target['payload'] + ['wrong_hit' => !$correct],
            ] + $target;
            $this->assertSame(count($events), ll_tools_process_progress_events_batch($uid, $events)['processed']);
            $this->assertSame(count($events), ll_tools_process_progress_events_batch($uid, $events)['duplicates']);
            $this->assertSame([$uid => $coins, $child => 0], array_column(ll_tools_family_points_standings($uid), 'points', 'id'));
        }
        $row = ll_tools_get_user_word_progress_rows($uid, [$id])[$id];
        foreach (['incorrect', 'correct_after_retry', 'correct_clean'] as $counter) {
            $this->assertSame(1, (int) $row[$counter], $counter);
        }
        $this->assertSame(['isolation'], $row['practice_correct_recording_types']);
        $this->assertSame(['question', 'isolation'], $row['practice_required_recording_types_resolved']);
    }

    public function test_practice_mastery_requires_all_recording_types_once_tracking_is_present(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        [$word_id, $category_id, $wordset_id] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
            'isolation' => 'Isolation text',
        ]);

        $stage_filter = static function (): int {
            return 1;
        };
        $clean_filter = static function (): int {
            return 1;
        };

        add_filter('ll_tools_user_progress_mastered_stage_threshold', $stage_filter);
        add_filter('ll_tools_user_progress_mastered_clean_threshold', $clean_filter);

        try {
            $first_event = [
                'event_uuid' => wp_generate_uuid4(),
                'event_type' => 'word_outcome',
                'mode' => 'practice',
                'word_id' => $word_id,
                'category_id' => $category_id,
                'wordset_id' => $wordset_id,
                'is_correct' => true,
                'had_wrong_before' => false,
                'payload' => [
                    'recording_type' => 'question',
                    'available_recording_types' => ['question', 'isolation'],
                ],
            ];

            $stats = ll_tools_process_progress_events_batch($user_id, [$first_event]);
            $this->assertSame(1, (int) ($stats['processed'] ?? 0));

            $rows = ll_tools_get_user_word_progress_rows($user_id, [$word_id]);
            $this->assertArrayHasKey($word_id, $rows);
            $after_first = $rows[$word_id];

            $this->assertSame(['question'], $after_first['practice_correct_recording_types'] ?? []);
            $this->assertSame(['question', 'isolation'], $after_first['practice_required_recording_types_resolved'] ?? []);
            $this->assertFalse(ll_tools_user_progress_word_is_mastered($after_first));

            $second_event = [
                'event_uuid' => wp_generate_uuid4(),
                'event_type' => 'word_outcome',
                'mode' => 'practice',
                'word_id' => $word_id,
                'category_id' => $category_id,
                'wordset_id' => $wordset_id,
                'is_correct' => true,
                'had_wrong_before' => false,
                'payload' => [
                    'recording_type' => 'isolation',
                    'available_recording_types' => ['question', 'isolation'],
                ],
            ];

            $stats = ll_tools_process_progress_events_batch($user_id, [$second_event]);
            $this->assertSame(1, (int) ($stats['processed'] ?? 0));

            $rows = ll_tools_get_user_word_progress_rows($user_id, [$word_id]);
            $this->assertArrayHasKey($word_id, $rows);
            $after_second = $rows[$word_id];

            $this->assertSame(['question', 'isolation'], $after_second['practice_correct_recording_types'] ?? []);
            $this->assertTrue(ll_tools_user_progress_word_is_mastered($after_second));
            $this->assertSame('mastered', ll_tools_user_progress_word_status($after_second));
        } finally {
            remove_filter('ll_tools_user_progress_mastered_stage_threshold', $stage_filter);
            remove_filter('ll_tools_user_progress_mastered_clean_threshold', $clean_filter);
        }
    }

    public function test_legacy_mastered_rows_without_practice_tracking_remain_mastered(): void
    {
        global $wpdb;

        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        [$word_id, $category_id, $wordset_id] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
            'isolation' => 'Isolation text',
        ]);

        $stage_filter = static function (): int {
            return 1;
        };
        $clean_filter = static function (): int {
            return 1;
        };

        add_filter('ll_tools_user_progress_mastered_stage_threshold', $stage_filter);
        add_filter('ll_tools_user_progress_mastered_clean_threshold', $clean_filter);

        try {
            $tables = ll_tools_user_progress_table_names();
            $table = $tables['words'];
            $now = gmdate('Y-m-d H:i:s');

            $inserted = $wpdb->replace($table, [
                'user_id' => $user_id,
                'word_id' => $word_id,
                'category_id' => $category_id,
                'wordset_id' => $wordset_id,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'last_mode' => 'practice',
                'total_coverage' => 2,
                'coverage_learning' => 0,
                'coverage_practice' => 2,
                'coverage_listening' => 0,
                'coverage_gender' => 0,
                'coverage_self_check' => 0,
                'correct_clean' => 2,
                'correct_after_retry' => 0,
                'incorrect' => 0,
                'lapse_count' => 0,
                'stage' => 1,
                'due_at' => $now,
                'updated_at' => $now,
            ], [
                '%d', '%d', '%d', '%d', '%s', '%s', '%s',
                '%d', '%d', '%d', '%d', '%d', '%d',
                '%d', '%d', '%d', '%d', '%d', '%s', '%s',
            ]);

            $this->assertNotFalse($inserted);

            $rows = ll_tools_get_user_word_progress_rows($user_id, [$word_id]);
            $this->assertArrayHasKey($word_id, $rows);
            $row = $rows[$word_id];

            $this->assertFalse(ll_tools_progress_row_has_practice_recording_tracking($row));
            $this->assertTrue(ll_tools_user_progress_word_is_mastered($row));
            $this->assertSame(0, (int) $row['mastery_unlocked']);

            $miss = $this->buildPracticeOutcomeEvent($word_id, $category_id, $wordset_id, false, false, [
                'recording_type' => 'question',
                'available_recording_types' => ['question', 'isolation'],
            ]);
            $stats = ll_tools_process_progress_events_batch($user_id, [$miss]);
            $this->assertSame(1, (int) $stats['processed']);
            $after_miss = ll_tools_get_user_word_progress_rows($user_id, [$word_id])[$word_id];
            $this->assertSame(0, (int) $after_miss['stage']);
            $this->assertSame(1, (int) $after_miss['mastery_unlocked']);
            $this->assertSame('mastered', ll_tools_user_progress_word_status($after_miss));
            $this->assertTrue(ll_tools_user_progress_word_is_hard($after_miss));
        } finally {
            remove_filter('ll_tools_user_progress_mastered_stage_threshold', $stage_filter);
            remove_filter('ll_tools_user_progress_mastered_clean_threshold', $clean_filter);
        }
    }

    public function test_a_legacy_hard_word_must_have_answered_all_current_recording_types_to_keep_mastery(): void
    {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        [$word, $category, $wordset] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
            'isolation' => 'Isolation text',
        ]);
        $now = current_time('mysql', true);
        $this->assertSame(1, $wpdb->insert(ll_tools_user_progress_table_names()['words'], [
            'user_id' => $uid,
            'word_id' => $word,
            'wordset_id' => $wordset,
            'category_id' => $category,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'updated_at' => $now,
            'stage' => ll_tools_user_progress_mastered_stage_threshold(),
            'correct_clean' => ll_tools_user_progress_mastered_clean_threshold(),
            'incorrect' => 5,
            'practice_correct_recording_types' => ll_tools_encode_practice_recording_types(['question']),
        ]));

        $row = ll_tools_get_user_word_progress_summary_rows($uid, [$word])[$word];
        $this->assertTrue(ll_tools_user_progress_word_is_hard($row));
        $this->assertSame('studied', ll_tools_user_progress_word_status($row));

        $miss = $this->buildPracticeOutcomeEvent($word, $category, $wordset, false, false, [
            'recording_type' => 'question',
            'available_recording_types' => ['question', 'isolation'],
        ]);
        $stats = ll_tools_process_progress_events_batch($uid, [$miss]);
        $this->assertSame(1, (int) $stats['processed']);
        $after_miss = ll_tools_get_user_word_progress_rows($uid, [$word])[$word];
        $this->assertSame(0, (int) $after_miss['mastery_unlocked']);
        $this->assertSame('studied', ll_tools_user_progress_word_status($after_miss));
    }

    public function test_space_shooter_incorrect_outcomes_track_incorrect_without_stage_drop(): void
    {
        global $wpdb;

        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        [$word_id, $category_id, $wordset_id] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
            'isolation' => 'Isolation text',
            'introduction' => 'Introduction text',
        ]);

        $tables = ll_tools_user_progress_table_names();
        $table = $tables['words'];
        $now = gmdate('Y-m-d H:i:s');

        $inserted = $wpdb->replace($table, [
            'user_id' => $user_id,
            'word_id' => $word_id,
            'category_id' => $category_id,
            'wordset_id' => $wordset_id,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'last_mode' => 'practice',
            'total_coverage' => 4,
            'coverage_learning' => 0,
            'coverage_practice' => 4,
            'coverage_listening' => 0,
            'coverage_gender' => 0,
            'coverage_self_check' => 0,
            'correct_clean' => 2,
            'correct_after_retry' => 0,
            'incorrect' => 1,
            'lapse_count' => 1,
            'stage' => 3,
            'due_at' => $now,
            'practice_required_recording_types' => ll_tools_encode_practice_recording_types(['question', 'isolation', 'introduction']),
            'practice_correct_recording_types' => ll_tools_encode_practice_recording_types(['question']),
            'updated_at' => $now,
        ]);
        $this->assertNotFalse($inserted);

        $event = [
            'event_uuid' => wp_generate_uuid4(),
            'event_type' => 'word_outcome',
            'mode' => 'practice',
            'word_id' => $word_id,
            'category_id' => $category_id,
            'wordset_id' => $wordset_id,
            'is_correct' => false,
            'had_wrong_before' => false,
            'payload' => [
                'recording_type' => 'question',
                'available_recording_types' => ['question', 'isolation', 'introduction'],
                'event_source' => 'space_shooter',
                'wrong_hit' => true,
            ],
        ];

        $stats = ll_tools_process_progress_events_batch($user_id, [$event]);
        $this->assertSame(1, (int) ($stats['processed'] ?? 0));

        $rows = ll_tools_get_user_word_progress_rows($user_id, [$word_id]);
        $this->assertArrayHasKey($word_id, $rows);
        $row = $rows[$word_id];

        $this->assertSame(2, (int) ($row['incorrect'] ?? 0));
        $this->assertSame(1, (int) ($row['lapse_count'] ?? 0));
        $this->assertSame(3, (int) ($row['stage'] ?? 0));
        $this->assertSame(['question', 'isolation', 'introduction'], $row['practice_required_recording_types_resolved'] ?? []);
        $this->assertSame(['question'], $row['practice_correct_recording_types'] ?? []);
    }

    public function test_a_single_miss_flags_a_learned_word_through_correction_without_demoting_it(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        [$word_id, $category_id, $wordset_id] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
        ]);

        $stage_filter = static function (): int {
            return 3;
        };
        $clean_filter = static function (): int {
            return 1;
        };

        add_filter('ll_tools_user_progress_mastered_stage_threshold', $stage_filter);
        add_filter('ll_tools_user_progress_mastered_clean_threshold', $clean_filter);

        try {
            $base_payload = [
                'recording_type' => 'question',
                'available_recording_types' => ['question'],
            ];

            $mastery_events = [];
            for ($i = 0; $i < 3; $i++) {
                $mastery_events[] = $this->buildPracticeOutcomeEvent(
                    $word_id,
                    $category_id,
                    $wordset_id,
                    true,
                    false,
                    $base_payload
                );
            }
            $stats = ll_tools_process_progress_events_batch($user_id, $mastery_events);
            $this->assertSame(3, (int) ($stats['processed'] ?? 0));

            $rows = ll_tools_get_user_word_progress_rows($user_id, [$word_id]);
            $this->assertArrayHasKey($word_id, $rows);
            $mastered = $rows[$word_id];
            $this->assertSame('mastered', ll_tools_user_progress_word_status($mastered));
            $this->assertSame(1, (int) ($mastered['mastery_unlocked'] ?? 0));

            $miss = $this->buildPracticeOutcomeEvent($word_id, $category_id, $wordset_id, false, false, $base_payload);
            $stats = ll_tools_process_progress_events_batch($user_id, [$miss]);
            $this->assertSame(1, (int) $stats['processed']);

            $rows = ll_tools_get_user_word_progress_rows($user_id, [$word_id]);
            $this->assertArrayHasKey($word_id, $rows);
            $hard = $rows[$word_id];
            $this->assertFalse(ll_tools_user_progress_row_meets_mastery_requirements($hard));
            $this->assertTrue(ll_tools_user_progress_word_is_hard($hard));
            $this->assertSame('mastered', ll_tools_user_progress_word_status($hard));
            $this->assertSame(1, (int) ($hard['mastery_unlocked'] ?? 0));

            $correction = $this->buildPracticeOutcomeEvent($word_id, $category_id, $wordset_id, true, true, $base_payload + [
                'audio_progress_ratio' => 0.6,
                'answered_before_audio_end' => true,
            ]);
            $stats = ll_tools_process_progress_events_batch($user_id, [$correction]);
            $this->assertSame(1, (int) $stats['processed']);
            $corrected = ll_tools_get_user_word_progress_rows($user_id, [$word_id])[$word_id];
            $this->assertSame(1, (int) $corrected['current_correct_streak']);
            $this->assertTrue(ll_tools_user_progress_word_is_hard($corrected));
            $this->assertSame('mastered', ll_tools_user_progress_word_status($corrected));

            $review = $this->buildPracticeOutcomeEvent($word_id, $category_id, $wordset_id, true, false, $base_payload);
            $stats = ll_tools_process_progress_events_batch($user_id, [$review]);
            $this->assertSame(1, (int) $stats['processed']);

            $rows = ll_tools_get_user_word_progress_rows($user_id, [$word_id]);
            $this->assertArrayHasKey($word_id, $rows);
            $recovered = $rows[$word_id];
            $this->assertFalse(ll_tools_user_progress_word_is_hard($recovered));
            $this->assertSame('mastered', ll_tools_user_progress_word_status($recovered));
        } finally {
            remove_filter('ll_tools_user_progress_mastered_stage_threshold', $stage_filter);
            remove_filter('ll_tools_user_progress_mastered_clean_threshold', $clean_filter);
        }
    }

    public function test_long_correct_streak_can_offset_deep_error_history_in_difficulty_score(): void
    {
        $base_row = [
            'total_coverage' => 1,
            'incorrect' => 8,
            'lapse_count' => 8,
            'correct_clean' => 0,
            'correct_after_retry' => 0,
            'stage' => 0,
            'current_correct_streak' => 0,
        ];
        $recovered_row = $base_row;
        $recovered_row['current_correct_streak'] = 9;

        $hard_threshold = ll_tools_user_progress_hard_difficulty_threshold();

        $this->assertGreaterThanOrEqual($hard_threshold, ll_tools_user_progress_word_difficulty_score($base_row));
        $this->assertLessThan($hard_threshold, ll_tools_user_progress_word_difficulty_score($recovered_row));
    }

    public function test_practice_audio_timing_rewards_early_corrects_and_softens_early_wrongs(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        [$fast_correct_word, $fast_correct_category, $fast_correct_wordset] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
        ]);
        [$normal_correct_word, $normal_correct_category, $normal_correct_wordset] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
        ]);
        [$fast_wrong_word, $fast_wrong_category, $fast_wrong_wordset] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
        ]);
        [$normal_wrong_word, $normal_wrong_category, $normal_wrong_wordset] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
        ]);

        $base_payload = [
            'recording_type' => 'question',
            'available_recording_types' => ['question'],
        ];

        $stats = ll_tools_process_progress_events_batch($user_id, [
            $this->buildPracticeOutcomeEvent(
                $fast_correct_word,
                $fast_correct_category,
                $fast_correct_wordset,
                true,
                false,
                array_merge($base_payload, [
                    'audio_progress_ratio' => 0.25,
                    'answered_before_audio_end' => true,
                ])
            ),
            $this->buildPracticeOutcomeEvent(
                $normal_correct_word,
                $normal_correct_category,
                $normal_correct_wordset,
                true,
                false,
                array_merge($base_payload, [
                    'audio_progress_ratio' => 1.0,
                    'answered_before_audio_end' => false,
                ])
            ),
        ]);
        $this->assertSame(2, (int) ($stats['processed'] ?? 0));

        $rows = ll_tools_get_user_word_progress_rows($user_id, [$fast_correct_word, $normal_correct_word]);
        $fast_correct = $rows[$fast_correct_word] ?? [];
        $normal_correct = $rows[$normal_correct_word] ?? [];

        $this->assertSame(2, (int) ($fast_correct['current_correct_streak'] ?? 0));
        $this->assertSame(1, (int) ($normal_correct['current_correct_streak'] ?? 0));
        $this->assertSame(2, (int) ($fast_correct['stage'] ?? 0));
        $this->assertSame(1, (int) ($normal_correct['stage'] ?? 0));

        $seed_stats = ll_tools_process_progress_events_batch($user_id, [
            $this->buildPracticeOutcomeEvent($fast_wrong_word, $fast_wrong_category, $fast_wrong_wordset, true, false, $base_payload),
            $this->buildPracticeOutcomeEvent($fast_wrong_word, $fast_wrong_category, $fast_wrong_wordset, true, false, $base_payload),
            $this->buildPracticeOutcomeEvent($normal_wrong_word, $normal_wrong_category, $normal_wrong_wordset, true, false, $base_payload),
            $this->buildPracticeOutcomeEvent($normal_wrong_word, $normal_wrong_category, $normal_wrong_wordset, true, false, $base_payload),
        ]);
        $this->assertSame(4, (int) ($seed_stats['processed'] ?? 0));

        $wrong_stats = ll_tools_process_progress_events_batch($user_id, [
            $this->buildPracticeOutcomeEvent(
                $fast_wrong_word,
                $fast_wrong_category,
                $fast_wrong_wordset,
                false,
                false,
                array_merge($base_payload, [
                    'audio_progress_ratio' => 0.20,
                    'answered_before_audio_end' => true,
                ])
            ),
            $this->buildPracticeOutcomeEvent(
                $normal_wrong_word,
                $normal_wrong_category,
                $normal_wrong_wordset,
                false,
                false,
                array_merge($base_payload, [
                    'audio_progress_ratio' => 1.0,
                    'answered_before_audio_end' => false,
                ])
            ),
        ]);
        $this->assertSame(2, (int) ($wrong_stats['processed'] ?? 0));

        $rows = ll_tools_get_user_word_progress_rows($user_id, [$fast_wrong_word, $normal_wrong_word]);
        $fast_wrong = $rows[$fast_wrong_word] ?? [];
        $normal_wrong = $rows[$normal_wrong_word] ?? [];

        $this->assertSame(1, (int) ($fast_wrong['incorrect'] ?? 0));
        $this->assertSame(1, (int) ($normal_wrong['incorrect'] ?? 0));
        $this->assertSame(0, (int) ($fast_wrong['lapse_count'] ?? 0));
        $this->assertSame(1, (int) ($normal_wrong['lapse_count'] ?? 0));
        $this->assertSame(2, (int) ($fast_wrong['stage'] ?? 0));
        $this->assertSame(1, (int) ($normal_wrong['stage'] ?? 0));
        $this->assertSame(0, (int) ($fast_wrong['current_correct_streak'] ?? 0));
        $this->assertSame(0, (int) ($normal_wrong['current_correct_streak'] ?? 0));
    }

    public function test_attach_user_practice_progress_to_words_includes_progress_snapshot(): void
    {
        global $wpdb;

        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        [$word_id, $category_id, $wordset_id] = $this->createScopedWordWithRecordingTypes([
            'question' => 'Question text',
            'isolation' => 'Isolation text',
        ]);

        $tables = ll_tools_user_progress_table_names();
        $table = $tables['words'];
        $now = gmdate('Y-m-d H:i:s');

        $inserted = $wpdb->replace($table, [
            'user_id' => $user_id,
            'word_id' => $word_id,
            'category_id' => $category_id,
            'wordset_id' => $wordset_id,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'last_mode' => 'practice',
            'total_coverage' => 3,
            'coverage_learning' => 0,
            'coverage_practice' => 3,
            'coverage_listening' => 0,
            'coverage_gender' => 0,
            'coverage_self_check' => 0,
            'practice_required_recording_types' => wp_json_encode(['question', 'isolation']),
            'practice_correct_recording_types' => wp_json_encode(['question']),
            'correct_clean' => 1,
            'correct_after_retry' => 0,
            'incorrect' => 0,
            'lapse_count' => 0,
            'stage' => 1,
            'due_at' => $now,
            'updated_at' => $now,
        ], [
            '%d', '%d', '%d', '%d', '%s', '%s', '%s',
            '%d', '%d', '%d', '%d', '%d', '%d',
            '%s', '%s',
            '%d', '%d', '%d', '%d', '%d', '%s', '%s',
        ]);

        $this->assertNotFalse($inserted);

        $words = ll_tools_attach_user_practice_progress_to_words([
            ['id' => $word_id],
        ], $user_id);

        $this->assertCount(1, $words);
        $this->assertSame(['question'], $words[0]['practice_correct_recording_types'] ?? []);
        $this->assertSame(3, (int) ($words[0]['practice_exposure_count'] ?? 0));
        $this->assertSame('studied', (string) ($words[0]['progress_status'] ?? ''));
        $this->assertSame(3, (int) ($words[0]['progress_total_coverage'] ?? 0));
    }

    public function test_practice_recording_types_map_does_not_hydrate_word_audio_posts(): void
    {
        [$word_id] = $this->createScopedWordWithRecordingTypes([
            'isolation' => 'Isolation text',
            'question' => 'Question text',
        ]);

        $word_audio_queries = 0;
        $capture_word_audio_query = static function (WP_Query $query) use (&$word_audio_queries): void {
            $post_type = $query->get('post_type');
            $post_types = is_array($post_type) ? array_map('strval', $post_type) : [(string) $post_type];
            if (in_array('word_audio', $post_types, true)) {
                $word_audio_queries++;
            }
        };

        add_action('pre_get_posts', $capture_word_audio_query);
        try {
            $map = ll_tools_get_word_practice_recording_types_map([$word_id]);
        } finally {
            remove_action('pre_get_posts', $capture_word_audio_query);
        }

        $this->assertSame(['question', 'isolation'], $map[$word_id] ?? []);
        $this->assertSame(0, $word_audio_queries, 'Practice recording type resolution should not hydrate word_audio post rows.');
    }

    public function test_simulated_request_boundary_refreshes_empty_and_positive_recording_type_cache_entries(): void
    {
        [$empty_word_id] = $this->createScopedWordWithRecordingTypes([]);
        [$positive_word_id] = $this->createScopedWordWithRecordingTypes(['question' => 'Original question']);
        $ids = [$empty_word_id, $positive_word_id];
        $queries = 0;
        $observe = static function (string $sql) use (&$queries): string {
            if (str_contains($sql, 'SELECT p.post_parent AS word_id, t.slug AS recording_type')) {
                $queries++;
            }
            return $sql;
        };
        add_filter('query', $observe);
        try {
            $initial = ll_tools_get_word_practice_recording_types_map($ids);
            $this->assertSame([], $initial[$empty_word_id]);
            $this->assertSame(['question'], $initial[$positive_word_id]);
            $this->assertSame($initial, ll_tools_get_word_practice_recording_types_map($ids));
            $this->assertSame(1, $queries, 'Repeated reads in one request remain memoized and batched.');
        } finally {
            remove_filter('query', $observe);
        }

        foreach (['isolation', 'introduction'] as $slug) {
            if (!term_exists($slug, 'recording_type')) {
                $this->assertIsArray(wp_insert_term(ucfirst($slug), 'recording_type', ['slug' => $slug]));
            }
        }
        $new_audio = self::factory()->post->create([
            'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $empty_word_id,
            'post_title' => 'New question in next fixture state',
        ]);
        update_post_meta($new_audio, 'audio_file_path', '/wp-content/uploads/request-boundary-question.mp3');
        $this->assertIsArray(wp_set_post_terms($new_audio, ['question'], 'recording_type', false));
        $existing_audio = get_posts([
            'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $positive_word_id,
            'numberposts' => 1, 'fields' => 'ids',
        ]);
        $this->assertCount(1, $existing_audio);
        $this->assertIsArray(wp_set_post_terms((int) $existing_audio[0], ['isolation', 'introduction'], 'recording_type', false));

        $this->completeLlToolsSimulatedRequest();
        $queries = 0;
        add_filter('query', $observe);
        try {
            $complete = false;
            $next = ll_tools_get_word_practice_recording_types_map($ids, $complete);
            $this->assertTrue($complete);
            $this->assertSame(['question'], $next[$empty_word_id]);
            $this->assertSame(['isolation', 'introduction'], $next[$positive_word_id]);
            $this->assertSame($next, ll_tools_get_word_practice_recording_types_map($ids));
            $this->assertSame(1, $queries, 'The new request reloads both reused IDs in one bounded query.');
        } finally {
            remove_filter('query', $observe);
        }
    }

    /**
     * @param array<string,string> $recording_types
     * @return array{0:int,1:int,2:int}
     */
    private function createScopedWordWithRecordingTypes(array $recording_types): array
    {
        $wordset = wp_insert_term('Practice Types Wordset ' . wp_generate_password(5, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Practice Types Category ' . wp_generate_password(5, false), 'word-category');
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_title');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Practice Types Word ' . wp_generate_password(4, false),
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'Practice Types Translation');

        foreach ($recording_types as $slug => $recording_text) {
            $term = term_exists($slug, 'recording_type');
            if (!$term) {
                $term = wp_insert_term(ucwords(str_replace('-', ' ', $slug)), 'recording_type', ['slug' => $slug]);
            }

            $this->assertFalse(is_wp_error($term));
            $this->assertIsArray($term);
            $term_id = (int) $term['term_id'];

            $audio_post_id = self::factory()->post->create([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $word_id,
                'post_title' => 'Audio ' . $slug,
            ]);

            update_post_meta($audio_post_id, 'audio_file_path', '/wp-content/uploads/' . $slug . '-' . wp_generate_password(6, false) . '.mp3');
            update_post_meta($audio_post_id, 'recording_text', $recording_text);
            wp_set_post_terms($audio_post_id, [$term_id], 'recording_type', false);
        }

        return [$word_id, $category_id, $wordset_id];
    }

    private function buildPracticeOutcomeEvent(
        int $word_id,
        int $category_id,
        int $wordset_id,
        bool $is_correct,
        bool $had_wrong_before,
        array $payload
    ): array {
        return [
            'event_uuid' => wp_generate_uuid4(),
            'event_type' => 'word_outcome',
            'mode' => 'practice',
            'word_id' => $word_id,
            'category_id' => $category_id,
            'wordset_id' => $wordset_id,
            'is_correct' => $is_correct,
            'had_wrong_before' => $had_wrong_before,
            'payload' => $payload,
        ];
    }
}
