<?php
declare(strict_types=1);

final class FamilyPointsTest extends LL_Tools_TestCase
{
    public function test_standings_read_rank_and_coin_total_before_the_profile(): void
    {
        ob_start();
        ll_tools_family_render_points_row([
            'id' => 7, 'name' => 'Ada', 'initial' => 'A', 'avatarSymbol' => '',
            'avatarUrl' => 'https://example.org/avatar.webp', 'rank' => 1, 'points' => 125, 'leader' => true,
        ], 7);
        $html = (string) ob_get_clean();

        $dom = new DOMDocument();
        $this->assertTrue(@$dom->loadHTML('<ul>' . $html . '</ul>'));
        $xpath = new DOMXPath($dom);
        $fields = $xpath->query('//li[@data-family-points-member]/*');
        $this->assertSame(4, $fields->length);
        $this->assertTrue($fields->item(0)->hasAttribute('data-family-points-rank'));
        $score = $xpath->query('./*', $fields->item(1));
        $this->assertSame(2, $score->length);
        $this->assertStringContainsString('ll-family-points__coin', $score->item(0)->getAttribute('class'));
        $this->assertTrue($score->item(1)->hasAttribute('data-family-points-score'));
        $this->assertSame('125', $score->item(1)->textContent);
        $this->assertTrue($fields->item(2)->hasAttribute('data-family-points-badge'));
        $this->assertTrue($fields->item(3)->hasAttribute('data-family-points-name'));
    }

    public function test_members_follow_only_the_viewers_direct_family_relationships(): void
    {
        [$mother, $father, $thirdParent, $shared, $maternal, $paternal, $otherChild] =
            self::factory()->user->create_many(7, ['role' => 'subscriber']);
        foreach ([[$mother, $shared], [$father, $shared], [$mother, $maternal], [$father, $paternal],
            [$thirdParent, $paternal], [$thirdParent, $otherChild]] as [$parent, $child]) {
            $this->assertTrue(ll_tools_family_link_child($parent, $child));
        }

        $this->assertEqualsCanonicalizing([$mother, $father, $shared, $maternal, $paternal],
            array_keys(ll_tools_family_points_members($shared)));
        $this->assertEqualsCanonicalizing([$mother, $father, $shared, $maternal],
            array_keys(ll_tools_family_points_members($mother)));
        $this->assertEqualsCanonicalizing([$mother, $father, $thirdParent, $shared, $paternal],
            array_keys(ll_tools_family_points_members($father)));
        $this->assertEqualsCanonicalizing([$mother, $maternal, $shared], array_keys(ll_tools_family_points_members($maternal)));

        get_userdata($maternal)->add_cap('edit_posts');
        $this->assertSame([], ll_tools_family_points_members($maternal));
        $this->assertArrayNotHasKey($maternal, ll_tools_family_points_members($mother));
        wp_set_current_user($mother);
        $this->assertSame([], ll_tools_family_points_standings(0));
        $this->assertSame([], ll_tools_family_points_standings(self::factory()->user->create()));
    }

    public function test_points_badge_enables_count_up_for_adults_and_children_aged_five_and_up(): void
    {
        [$parent, $child, $middle, $older] = self::factory()->user->create_many(4, ['role' => 'subscriber']);
        foreach ([$child => '0-4', $middle => '5-9', $older => '10+'] as $learner => $age_range) {
            $this->assertTrue(ll_tools_family_link_child($parent, $learner));
            $this->assertNotWPError(ll_tools_family_set_child_age_range($parent, $learner, $age_range));
        }

        foreach ([$parent => true, $child => false, $middle => true, $older => true] as $viewer => $animated) {
            wp_set_current_user($viewer);
            ob_start();
            ll_tools_family_render_points($viewer);
            $markup = (string) ob_get_clean();

            $this->assertStringContainsString('All time', $markup);
            $this->assertStringContainsString('data-family-points-total', $markup);
            $this->assertSame($animated, str_contains($markup, 'data-family-points-animate='));
            $this->assertSame($animated, str_contains($markup, 'data-family-points-reserve='));
        }
    }

    public function test_rank_counts_distinct_journal_events_across_wordsets_from_the_fixed_start(): void
    {
        global $wpdb;
        ll_tools_install_user_progress_schema();
        $parent = self::factory()->user->create(['role' => 'subscriber', 'display_name' => 'Zoe']);
        $child = self::factory()->user->create(['role' => 'subscriber', 'display_name' => 'Amy']);
        $other = self::factory()->user->create(['role' => 'subscriber', 'display_name' => 'Casey']);
        $stranger = self::factory()->user->create();
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertTrue(ll_tools_family_link_child($parent, $other));
        update_user_meta($child, ll_tools_family_avatar_meta_key(), LL_TOOLS_FAMILY_ANIMAL_SYMBOLS[0]);
        $now = strtotime('2026-12-02 12:34:56 UTC');
        $cutoff = $now - 30 * DAY_IN_SECONDS;
        update_option('ll_tools_family_points_start_utc', $cutoff);
        $this->assertSame([false, false, false], array_column(ll_tools_family_points_standings($parent, $now), 'leader'));
        $table = ll_tools_user_progress_table_names()['events'];
        foreach ([
            [$parent, 14, $cutoff, 'word_outcome', 'gender'], [$parent, 15, $now, 'word_exposure', 'listening'],
            [$other, 14, $cutoff, 'word_exposure', 'gender'], [$parent, 14, $now, 'mode_session_complete', 'gender'],
            [$child, 14, $now - 3, 'word_exposure', 'practice'], [$child, 14, $now - 2, 'word_exposure', 'practice'],
            [$child, 14, $now - 2, 'word_outcome', 'practice'], [$child, 14, $now - 1, 'mode_session_complete', 'practice'],
            [$other, 15, $cutoff - 1, 'word_outcome', 'gender'], [$other, 15, $now + 1, 'word_exposure', 'practice'],
            [$other, 15, $now, 'category_study', 'listening'], [$other, 15, $now, 'mode_session_complete', 'listening'],
            [$other, 15, $now, 'listening_activity', 'practice'], [$stranger, 14, $now, 'word_exposure', 'practice'],
        ] as [$uid, $wordset, $at, $type, $mode]) {
            $this->assertNotFalse($wpdb->insert($table, ['user_id' => $uid, 'word_id' => 5, 'wordset_id' => $wordset,
                'event_uuid' => wp_generate_uuid4(), 'event_type' => $type, 'mode' => $mode, 'created_at' => gmdate('Y-m-d H:i:s', $at)]));
        }

        $queries = [];
        $capture = static function ($query) use (&$queries, $table) {
            if (str_contains($query, $table)) { $queries[] = $query; }
            return $query;
        };
        add_filter('query', $capture);
        try {
            $rows = ll_tools_family_points_standings($parent, $now);
        } finally {
            remove_filter('query', $capture);
        }
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('GROUP BY user_id', $queries[0]);
        $this->assertSame([$child, $parent, $other], array_column($rows, 'id'));
        $this->assertSame([2, 2, 0], array_column($rows, 'points'));
        $this->assertSame([1, 1, 3], array_column($rows, 'rank'));
        $this->assertSame([true, true, false], array_column($rows, 'leader'));
        $this->assertSame(LL_TOOLS_FAMILY_ANIMAL_SYMBOLS[0], $rows[0]['avatarSymbol']);
        $this->assertSame('A', $rows[0]['initial']);
        $this->assertSame(['id', 'name', 'initial', 'avatarUrl', 'avatarSymbol', 'avatarCrop', 'points', 'rank', 'leader'],
            array_keys($rows[0]));
        foreach ([$now + 1, $now + YEAR_IN_SECONDS] as $later) {
            $this->assertSame([$child => 2, $parent => 2, $other => 1],
                array_column(ll_tools_family_points_standings($parent, $later), 'points', 'id'));
        }

        $unavailable = static fn($sql) => str_contains($sql, "FROM $table") ? str_replace('COUNT(*)', 'missing_points_column', $sql) : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $unavailable);
        try {
            $error = ll_tools_family_points_standings($parent, $now);
            $this->assertWPError($error);
            $this->assertSame('ll_family_points_unavailable', $error->get_error_code());
        } finally {
            remove_filter('query', $unavailable);
            $wpdb->suppress_errors($previous);
        }
    }

    public function test_start_is_frozen_once_from_the_previous_thirty_day_window(): void
    {
        delete_option('ll_tools_family_points_start_utc');
        $earliest = time() - 30 * DAY_IN_SECONDS;
        $start = ll_tools_family_points_start_utc();
        $this->assertGreaterThanOrEqual($earliest, strtotime($start . ' UTC'));
        $this->assertLessThanOrEqual(time() - 30 * DAY_IN_SECONDS, strtotime($start . ' UTC'));
        $this->assertSame($start, ll_tools_family_points_start_utc());

        update_option('ll_tools_family_points_start_utc', $earliest - YEAR_IN_SECONDS);
        $this->assertSame(gmdate('Y-m-d H:i:s', $earliest - YEAR_IN_SECONDS), ll_tools_family_points_start_utc());
    }

    public function test_resetting_a_course_and_removing_a_word_preserve_earned_coins(): void
    {
        global $wpdb;
        $this->assertTrue(ll_tools_install_user_progress_schema());
        [$parent, $child] = self::factory()->user->create_many(2, ['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        $table = ll_tools_user_progress_table_names()['events'];
        $scores = static fn() => array_column(ll_tools_family_points_standings($parent), 'points', 'id');
        foreach ([$parent, $child, $child] as $uid) {
            $this->assertSame(1, $wpdb->insert($table, [
                'user_id' => $uid, 'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_exposure',
                'mode' => 'practice', 'word_id' => $word, 'wordset_id' => $course, 'created_at' => gmdate('Y-m-d H:i:s'),
            ]));
        }
        $expected = [$child => 2, $parent => 1];
        $this->assertSame($expected, $scores());
        $reset = ll_tools_reset_user_progress($child, ['wordset_id' => $course]);
        $this->assertSame(2, $reset['deleted_event_rows']);
        $this->assertSame($expected, $scores());
        $this->assertSame('', get_user_meta($parent, ll_tools_family_points_saved_meta_key(), true));
        wp_delete_post($word, true);
        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE word_id = %d", $word)));
        $this->assertSame($expected, $scores());
    }

    public function test_listening_activity_counts_once_per_launch_and_leaves_study_coverage_alone(): void
    {
        global $wpdb;
        $this->assertTrue(ll_tools_install_user_progress_schema());
        [$parent, $child] = self::factory()->user->create_many(2, ['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $event = [
            'event_uuid' => wp_generate_uuid4(),
            'event_type' => 'listening_activity',
            'mode' => 'listening',
            'wordset_id' => self::factory()->term->create(['taxonomy' => 'wordset']),
            'category_id' => self::factory()->term->create(['taxonomy' => 'word-category']),
        ];
        $invalid = ['event_uuid' => wp_generate_uuid4(), 'mode' => 'practice'] + $event;
        $this->assertNull(ll_tools_sanitize_progress_event($invalid));
        $this->assertSame([], ll_tools_sanitize_progress_event($event + ['payload' => ['units' => 50]])['payload']);
        $failed = ll_tools_user_progress_core_engine_failure_stats([$event, $invalid], ['failure_code' => 'progress_schema_unavailable']);
        $this->assertSame(1, $failed['invalid']);
        $this->assertSame([$event['event_uuid']], $failed['failed_event_uuids']);

        $first = ll_tools_process_progress_events_batch($child, [$event, $invalid]);
        $this->assertSame(1, $first['processed']);
        $this->assertSame(1, $first['invalid']);
        $replayed = ll_tools_process_progress_events_batch($child, [$event]);
        $this->assertSame(1, $replayed['duplicates']);
        $this->assertSame([1, 0], array_column(ll_tools_family_points_standings($child), 'points'));

        $event['event_uuid'] = wp_generate_uuid4();
        $this->assertSame(1, ll_tools_process_progress_events_batch($child, [$event])['processed']);
        $this->assertSame([2, 0], array_column(ll_tools_family_points_standings($child), 'points'));
        $words = ll_tools_user_progress_table_names()['words'];
        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$words} WHERE user_id = %d", $child)));
        $this->assertSame([], ll_tools_get_user_category_progress($child));
    }

    public function test_queued_listening_credit_uses_the_current_courses_own_lesson_and_can_finish_syncing(): void
    {
        global $wpdb;
        $this->assertTrue(ll_tools_install_user_progress_schema());
        update_option(LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION, '0', false);
        $user = self::factory()->user->create(['role' => 'subscriber']);
        $course = self::factory()->term->create(['taxonomy' => 'wordset', 'slug' => 'listen-target']);
        $name = 'Listen Vehicles';
        $source = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => $name, 'slug' => 'listen-vehicles']);
        $owned = wp_insert_term($name, 'word-category', [
            'slug' => ll_tools_build_isolated_category_slug('listen-vehicles', $course),
        ]);
        $this->assertIsArray($owned);
        $lesson = (int) $owned['term_id'];
        ll_tools_set_category_wordset_owner($lesson, $course, $lesson);
        update_option(LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION, '1', false);
        $this->assertSame($source, (int) get_term_by('slug', sanitize_title($name), 'word-category')->term_id);

        // Older tabs send a lesson ID for the word and only the display name for the Listen credit.
        $base = ['mode' => 'listening', 'wordset_id' => $course, 'category_name' => $name];
        $study = ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'category_study', 'category_id' => $lesson] + $base;
        $credit = ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'listening_activity'] + $base;
        $stats = ll_tools_process_progress_events_batch($user, [$study, $credit]);
        $this->assertSame([], $stats['failed_event_uuids'], wp_json_encode($stats));
        $this->assertSame(2, $stats['processed']);
        $this->assertSame(1, ll_tools_process_progress_events_batch($user, [$credit])['duplicates']);
        $table = ll_tools_user_progress_table_names()['events'];
        $this->assertSame([$lesson], array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT category_id FROM $table WHERE user_id = %d AND event_type = 'listening_activity'", $user
        ))));
        $this->assertSame(1, ll_tools_get_user_category_progress($user)[$lesson]['exposure_total']);
        $this->assertSame($lesson, ll_tools_get_category_isolation_source_id($lesson));

        // A different course with no matching lesson must not acquire a copy on retry.
        $other = self::factory()->term->create(['taxonomy' => 'wordset']);
        $unknown = ['wordset_id' => $other, 'event_uuid' => wp_generate_uuid4()] + $credit;
        $this->assertSame(1, ll_tools_process_progress_events_batch($user, [$unknown])['processed']);
        $this->assertSame('0', $wpdb->get_var($wpdb->prepare(
            "SELECT category_id FROM $table WHERE user_id = %d AND wordset_id = %d", $user, $other
        )));
        $this->assertSame(0, ll_tools_get_existing_isolated_category_copy_id($source, $other));
    }

    public function test_listen_credit_survives_an_ambiguous_name_but_retries_an_incomplete_read(): void
    {
        global $wpdb;
        $this->assertTrue(ll_tools_install_user_progress_schema());
        update_option(LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION, '0', false);
        $user = self::factory()->user->create(['role' => 'subscriber']);
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        $name = 'Shared Listen Title';
        foreach (['first', 'second'] as $slug) {
            $term = wp_insert_term($name, 'word-category', ['slug' => 'listen-' . $slug]);
            $this->assertIsArray($term);
            ll_tools_set_category_wordset_owner((int) $term['term_id'], $course);
        }
        update_option(LL_TOOLS_WORDSET_ISOLATION_ENABLED_OPTION, '1', false);
        $credit = [
            'event_type' => 'listening_activity', 'mode' => 'listening', 'event_uuid' => wp_generate_uuid4(),
            'wordset_id' => $course, 'category_name' => $name,
        ];
        $fail = static function ($terms, $taxonomies, $args) use ($name) {
            return in_array($name, (array) ($args['name'] ?? []), true) ? new WP_Error('term_read_failed') : $terms;
        };
        add_filter('get_terms', $fail, 10, 3);
        try {
            $failed = ll_tools_process_progress_events_batch($user, [$credit]);
            $this->assertSame([$credit['event_uuid']], $failed['failed_event_uuids']);
        } finally {
            remove_filter('get_terms', $fail, 10);
        }
        $this->assertSame(1, ll_tools_process_progress_events_batch($user, [$credit])['processed']);
        $table = ll_tools_user_progress_table_names()['events'];
        $this->assertSame('0', $wpdb->get_var($wpdb->prepare(
            "SELECT category_id FROM $table WHERE user_id = %d AND wordset_id = %d", $user, $course
        )));
    }

    public function test_a_middle_child_hard_practice_round_credits_one_family_point(): void
    {
        global $wpdb;
        $this->assertTrue(ll_tools_install_user_progress_schema());
        [$parent, $child] = self::factory()->user->create_many(2, ['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertNotWPError(ll_tools_family_set_child_age_range($parent, $child, '5-9'));
        wp_set_current_user($child);
        $this->assertTrue(ll_tools_is_middle_child_profile($child));

        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $wordset);
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        wp_set_post_terms($word, [$wordset], 'wordset');
        wp_set_post_terms($word, [$category], 'word-category');
        $this->completeLlToolsSimulatedRequest();

        set_transient(ll_tools_wordset_level_member_key($wordset, $category), [$word => true], HOUR_IN_SECONDS);
        $seen = gmdate('Y-m-d H:i:s', time() - MINUTE_IN_SECONDS);
        $tables = ll_tools_user_progress_table_names();
        $this->assertNotFalse($wpdb->insert($tables['words'], [
            'user_id' => $child, 'word_id' => $word, 'category_id' => $category, 'wordset_id' => $wordset,
            'last_seen_at' => $seen, 'first_seen_at' => $seen, 'updated_at' => $seen, 'total_coverage' => 1,
            'incorrect' => 1, 'stage' => 1,
        ]));
        $scope = [1 => [['id' => $category, 'practice_supported' => true]]];
        $token = ll_tools_wordset_page_store_category_search_payload([
            'user_id' => $child, 'wordset_id' => $wordset, 'level_scope' => $scope,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset, $child),
            'level_policy' => ll_tools_wordset_level_policy_signature($wordset),
        ]);
        $plan = ll_tools_wordset_level_request($child, [
            'operation' => 'launch', 'launch_mode' => 'hard', 'level' => 1,
            'wordset_id' => $wordset, 'token' => $token, 'fast_start' => 1,
        ]);
        $this->assertIsArray($plan);
        $this->assertSame('practice', $plan['mode']);
        $this->assertSame([$word], $plan['bounded']['word_ids']);
        $points = static fn(int $viewer): array => array_column(ll_tools_family_points_standings($viewer), 'points', 'id');
        $this->assertSame(0, $points($child)[$child], 'Opening the quiz does not count as a round.');

        $target = [
            'mode' => $plan['mode'], 'wordset_id' => $wordset, 'word_id' => $word,
            'category_id' => $plan['word_category_ids'][$word],
        ];
        // Practice sends one exposure for the round and one outcome per attempt.
        $events = [
            $target + ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_exposure'],
            $target + ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'is_correct' => false],
            $target + ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'is_correct' => true, 'had_wrong_before' => true],
        ];
        $this->assertSame(3, ll_tools_process_progress_events_batch($child, $events)['processed']);
        $this->assertSame(3, ll_tools_process_progress_events_batch($child, $events)['duplicates']);
        $this->assertSame([$child => 1, $parent => 0], $points($child));
        $this->assertSame([$child => 1, $parent => 0], $points($parent));
    }

    public function test_self_check_coins_require_a_positive_outcome_per_word(): void
    {
        $this->assertTrue(ll_tools_install_user_progress_schema());
        [$parent, $child] = self::factory()->user->create_many(2, ['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $wordset);
        $words = self::factory()->post->create_many(5, ['post_type' => 'words', 'post_status' => 'publish']);
        foreach ($words as $word) {
            wp_set_post_terms($word, [$wordset], 'wordset');
            wp_set_post_terms($word, [$category], 'word-category');
        }
        $this->completeLlToolsSimulatedRequest();

        $points = static fn() => array_column(ll_tools_family_points_standings($parent), 'points', 'id');
        $round = static function (int $word, string $bucket, string $group = '', int $group_size = 1) use ($wordset, $category): array {
            $target = ['mode' => 'self-check', 'word_id' => $word, 'category_id' => $category, 'wordset_id' => $wordset];
            return [
                $target + ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_exposure'],
                $target + [
                    'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome',
                    'is_correct' => in_array($bucket, ['right', 'close'], true), 'had_wrong_before' => $bucket !== 'right',
                    'payload' => [
                        'self_check_bucket' => $bucket,
                        'self_check_result' => $bucket,
                        'self_check_group_key' => $group,
                        'self_check_group_size' => $group_size,
                    ],
                ],
            ];
        };

        $unsuccessful = [...$round($words[0], 'wrong'), ...$round($words[1], 'idk')];
        $this->assertSame(4, ll_tools_process_progress_events_batch($child, $unsuccessful)['processed']);
        $this->assertSame(0, $points()[$child]);

        // Both words in a shared visual prompt still have their own progress and coin credit.
        $successful = [
            ...$round($words[2], 'right', 'shared-image', 2),
            ...$round($words[3], 'right', 'shared-image', 2),
            ...$round($words[4], 'close'),
        ];
        $this->assertSame(6, ll_tools_process_progress_events_batch($child, $successful)['processed']);
        $this->assertSame(6, ll_tools_process_progress_events_batch($child, $successful)['duplicates']);
        $this->assertSame(3, $points()[$child]);
    }

    public function test_ajax_requires_the_viewers_own_nonce_and_ignores_requested_family_ids(): void
    {
        [$parent, $child, $outsider] = self::factory()->user->create_many(3, ['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertFalse(has_action('wp_ajax_nopriv_ll_tools_family_points'));
        wp_set_current_user($child);
        $childNonce = wp_create_nonce('ll_tools_family_switch');
        $this->assertFalse($this->request('GET', ['nonce' => $childNonce])['success']);
        $this->assertFalse($this->request('POST', ['nonce' => []])['success']);
        $response = $this->request('POST', ['nonce' => $childNonce, 'user_id' => $outsider]);
        $this->assertTrue($response['success']);
        $this->assertEqualsCanonicalizing([$parent, $child], array_column($response['data']['rows'], 'id'));
        wp_set_current_user($outsider);
        $this->assertFalse($this->request('POST', ['nonce' => $childNonce])['success']);
        $response = $this->request('POST', ['nonce' => wp_create_nonce('ll_tools_family_switch'), 'user_id' => $parent]);
        $this->assertSame(['success' => true, 'data' => ['rows' => []]], $response);
    }

    public function test_ajax_uses_the_public_page_language_for_avatar_initials(): void
    {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber', 'display_name' => 'ipek']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        update_user_meta($parent, 'locale', 'en_US');
        update_user_meta($parent, LL_TOOLS_PUBLIC_LOCALE_META, 'en_US');
        ll_tools_install_user_progress_schema();
        wp_set_current_user($parent);

        $fields = ['nonce' => wp_create_nonce('ll_tools_family_switch'), 'll_locale' => 'tr_TR'];
        foreach (['invalid' => 'I', wp_create_nonce(ll_tools_get_locale_switch_nonce_action()) => 'İ'] as $locale_nonce => $expected) {
            $response = $this->request('POST', $fields + ['ll_locale_nonce' => $locale_nonce]);
            $this->assertTrue($response['success']);
            $initials = array_column($response['data']['rows'], 'initial', 'id');
            $this->assertSame($expected, $initials[$child]);
        }
    }

    private function request(string $method, array $fields): array
    {
        $previousPost = $_POST;
        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_POST = $fields;
        $_SERVER['REQUEST_METHOD'] = $method;
        $die = static fn() => static fn() => throw new RuntimeException('family_points_json_sent');
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $die);
        ob_start();
        try {
            do_action('wp_ajax_ll_tools_family_points');
            $this->fail('The points endpoint did not return JSON.');
        } catch (RuntimeException $exception) {
            $this->assertSame('family_points_json_sent', $exception->getMessage());
            return json_decode(ob_get_contents(), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            ob_end_clean();
            remove_filter('wp_die_ajax_handler', $die);
            remove_filter('wp_doing_ajax', '__return_true');
            $_POST = $previousPost;
            if ($previousMethod === null) { unset($_SERVER['REQUEST_METHOD']); } else { $_SERVER['REQUEST_METHOD'] = $previousMethod; }
        }
    }
}
