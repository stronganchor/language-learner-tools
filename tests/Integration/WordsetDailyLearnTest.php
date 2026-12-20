<?php
declare(strict_types=1);

final class WordsetDailyLearnTest extends LL_Tools_TestCase
{
    public function test_new_learner_can_launch_a_frozen_course_ordered_goal_and_resume_just_the_unintroduced_words(): void {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $lessons = [];
        foreach (['early', 'later', 'practice only', 'hidden', 'placed'] as $name) {
            $lessons[$name] = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => $name]);
            ll_tools_set_category_wordset_owner($lessons[$name], $ws);
        }
        $prior = $lessons['early'];
        $later = $lessons['later'];
        update_user_meta($uid, LL_TOOLS_USER_GOALS_META, [
            'placement_known_category_ids' => [$lessons['placed']], 'ignored_category_ids' => [$lessons['hidden']],
        ]);
        $this->completeLlToolsSimulatedRequest();
        $learn_only = ['learning_supported' => true, 'practice_supported' => false];
        // The first-level lesson contains the highest IDs. A shared word belongs to the earlier lesson.
        $levels = [2 => [['id' => $later] + $learn_only], 1 => [
            ['id' => $lessons['practice only'], 'learning_supported' => false],
            ['id' => $lessons['hidden']] + $learn_only, ['id' => $lessons['placed']] + $learn_only, ['id' => $prior] + $learn_only,
        ]];
        $ids = ['early' => [91, 92, 93], 'later' => array_merge([93], range(1, 15)),
            'hidden' => [81], 'placed' => [82, 84], 'practice only' => [83]];
        foreach ($ids as $name => $words) {
            set_transient(ll_tools_wordset_level_member_key($ws, $lessons[$name]), array_fill_keys($words, 1), HOUR_IN_SECONDS);
        }
        ll_tools_user_progress_prime_selection_category_payload_cache($ws, [
            $prior => ['id' => $prior, 'option_type' => 'image'], $later => ['id' => $later, 'option_type' => 'text_title'],
        ]);
        $token = ll_tools_wordset_page_store_category_search_payload(['user_id' => $uid, 'wordset_id' => $ws, 'level_scope' => $levels,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($ws, $uid),
            'level_policy' => ll_tools_wordset_level_policy_signature($ws)]);
        $base = ['token' => $token, 'wordset_id' => $ws];
        $summary = static fn() => ll_tools_wordset_level_request($uid, $base + ['operation' => 'summary']);
        $launch = static fn($day) => ll_tools_wordset_level_request($uid, $base + ['operation' => 'launch', 'level' => 0,
            'launch_mode' => 'review', 'goal_reason' => 'learn', 'goal_day' => $day]);
        $initial = $summary()['review'];
        $this->assertSame([['reason' => 'learn', 'mode' => 'learning', 'target' => 12, 'done' => 0, 'count' => 12]], $initial['goals']);
        $day = $initial['day'];
        $expected = array_merge([91, 92, 93], range(1, 9));
        $activity = $launch($day);
        $this->assertSame('learning', $activity['mode']);
        $this->assertSame($expected, $activity['session_word_ids']);
        $this->assertSame($prior, $activity['word_category_ids'][93]);
        $this->assertSame([[91, 92, 93], range(1, 9)], array_column($activity['bounded']['chunks'], 'target_word_ids'));
        $this->assertSame(0, $activity['bounded']['expanded_count']);
        $this->assertSame($activity, $launch($day), 'Opening a session earns no credit.');

        $event = function ($id, $mode, $type, $correct = null, $category = null) use ($wpdb, $ws, $uid, $prior, $later) {
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
                'user_id' => $uid, 'wordset_id' => $ws, 'category_id' => $category ?? ($id >= 91 ? $prior : $later), 'word_id' => $id,
                'mode' => $mode, 'event_type' => $type, 'is_correct' => $correct,
                'event_uuid' => wp_generate_uuid4(), 'created_at' => current_time('mysql', true),
            ]));
        };
        $event(91, 'learning', 'category_study');
        $event(91, 'learning', 'category_study');
        $event(92, 'learning', 'word_outcome', 1);
        $event(93, 'learning', 'word_outcome', 0);
        $event(1, 'learning', 'word_exposure');
        $event(102, 'listening', 'category_study');
        $event(103, 'practice', 'word_outcome', 1);
        $event(100, 'learning', 'category_study');
        $event(0, 'learning', 'mode_session_complete');
        $this->assertSame(2, $summary()['review']['goals'][0]['done']);
        $resumed = $launch($day);
        $this->assertSame(array_slice($expected, 2), array_merge(...array_column($resumed['bounded']['chunks'], 'target_word_ids')));
        $this->assertSame([93, 91, 92], $resumed['bounded']['chunks'][0]['word_ids']);
        $this->assertSame(2, $resumed['bounded']['expanded_count']);
        $event(82, 'learning', 'category_study', null, $lessons['placed']);
        $this->assertSame(3, $summary()['review']['goals'][0]['done'], 'Manually learning a placement-known lesson word earns credit.');
        $this->assertSame(array_slice($expected, 2, 9), array_merge(...array_column($launch($day)['bounded']['chunks'], 'target_word_ids')),
            'The new credit shortens the exact launch without adding words from the placement-known lesson.');
        foreach (array_slice($expected, 2, 8) as $id) { $event($id, 'learning', 'category_study'); }
        $final = $launch($day);
        $this->assertSame([8, 93, 1, 2], $final['session_word_ids']);
        $this->assertSame(1, $final['bounded']['matched_count']);
        $this->assertSame(4, $final['bounded']['planned_count']);
        $this->assertSame([$later], array_unique(array_values($final['word_category_ids'])));
        $this->assertSame([8], $final['bounded']['chunks'][0]['target_word_ids']);
        $event(8, 'learning', 'category_study');
        $this->assertSame(['reason' => 'learn', 'mode' => 'learning', 'target' => 12, 'done' => 12, 'count' => 0],
            $summary()['review']['goals'][0]);
        $this->assertSame('ll_level_goal_changed', $launch($day)->get_error_code());
    }

    public function test_an_existing_board_keeps_its_finish_line_and_tomorrow_uses_only_remaining_new_targets(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        $now = time();
        $events = ['studied' => [], 'outcomes' => [], 'gender_outcomes' => []];
        $scope = ['levels' => [1 => [$cid => ['learning_supported' => true]]],
            'members' => [$cid => [20 => 1, 21 => 1, 22 => 1, 23 => 1]], 'placement' => []];
        ll_tools_user_progress_prime_selection_category_payload_cache($ws, [$cid => ['id' => $cid]]);
        $eligible = [20 => ['id' => 20, 'category_id' => $cid, 'date' => '2001-01-01 00:00:00', 'due' => true, 'days' => 30]];
        $progress = [20 => ['total_coverage' => 1], 21 => ['total_coverage' => 1]];
        $day = ll_tools_wordset_level_day_start($now);
        $key = ll_tools_wordset_level_daily_meta_key();
        $old = ['day' => $day->format('Y-m-d'), 'goals' => [$ws => ['items' => ['due' => ['ids' => [20], 'target' => 1]]]]];
        update_user_meta($uid, $key, $old);
        $plan = static function ($when) use ($uid, $ws, $eligible, $progress, &$events, &$scope) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, $eligible, $progress, [], $when, [], $events, '', true, $scope);
        };
        $this->assertSame(['due'], array_column($plan($now)['goals'], 'reason'));
        $events['outcomes'][20] = 1;
        $this->assertNull($plan($now)['activity']);
        $this->assertSame($old, get_user_meta($uid, $key, true));
        $tomorrow = ll_tools_wordset_level_day_start($now, 1)->getTimestamp();
        $events['outcomes'] = [];
        $events['studied'][22] = 8;
        $result = $plan($tomorrow);
        $this->assertSame(['due' => 1, 'learn' => 1, 'working' => 1], array_column($result['goals'], 'target', 'reason'));
        $this->assertSame([23], get_user_meta($uid, $key, true)['goals'][$ws]['items']['learn']['ids']);
        $scope['placement'][$cid] = true;
        $this->assertNotContains('learn', array_column($plan($tomorrow)['goals'], 'reason'), 'Placement revokes an unfinished word.');
        $scope['placement'] = [];
        $this->assertNotContains('learn', array_column($plan($tomorrow)['goals'], 'reason'), 'An exhausted goal cannot re-open later today.');
    }

    public function test_ordinary_learning_study_is_credited_today_and_is_no_longer_new_tomorrow(): void {
        global $wpdb;
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        $scope = ['levels' => [1 => [$cid => ['learning_supported' => true]]], 'members' => [$cid => [701 => 1, 702 => 1, 703 => 1]], 'placement' => []];
        $now = time();
        $record = function ($user, $course, $word, $mode, $when) use ($wpdb, $cid) {
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
                'user_id' => $user, 'wordset_id' => $course, 'category_id' => $cid, 'word_id' => $word,
                'mode' => $mode, 'event_type' => 'category_study', 'event_uuid' => wp_generate_uuid4(), 'created_at' => gmdate('Y-m-d H:i:s', $when),
            ]));
        };
        $yesterday = ll_tools_wordset_level_day_start($now, -1)->getTimestamp();
        $record($uid, $ws, 701, 'listening', $yesterday);
        $record($uid, $ws, 702, 'learning', $now);
        $record($uid + 1, $ws, 703, 'learning', $yesterday);
        $record($uid, $ws + 1, 703, 'learning', $yesterday);
        $plan = static fn($when) => ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], $when, [], null, 'learn', true, $scope);
        $first = $plan($now);
        $this->assertSame([703], $first['activity']['session_word_ids'], 'Pre-board activity and history exclude only this learner’s actual words in this course.');
        $this->assertSame(2, $first['goals'][0]['target']);
        $this->assertSame(1, $first['goals'][0]['done'], 'New Learn activity before the first board counts.');
        $record($uid, $ws, 703, 'learning', $now);
        $this->assertSame(2, $plan($now)['goals'][0]['done']);
        $this->assertSame([], $plan(ll_tools_wordset_level_day_start($now, 1)->getTimestamp())['goals'],
            'The introduction remains visible to the next roster even without a word outcome or a word-progress row.');
    }

    public function test_no_standalone_singleton_and_older_daily_introduction_events_still_count(): void {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($cid, $ws);
        $wid = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        wp_set_post_terms($wid, [$ws], 'wordset');
        wp_set_post_terms($wid, [$cid], 'word-category');
        $cid = ll_tools_get_effective_category_id_for_wordset($cid, $ws, true);
        $now = time();
        $midnight = ll_tools_wordset_level_day_start($now);
        $scope = ['levels' => [1 => [$cid => ['learning_supported' => true]]], 'members' => [$cid => [$wid => 1]], 'placement' => []];
        $plan = static fn($when, $progress) => ll_tools_wordset_level_daily_plan($uid, $ws, [], $progress, [], $when, [], null, 'learn', true, $scope);
        $this->assertSame([], $plan($now, [])['goals'], 'No other answer is possible in a one-word lesson.');
        $event = ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_exposure', 'mode' => 'learning', 'word_id' => $wid,
            'category_id' => $cid, 'wordset_id' => $ws, 'payload' => ['event_source' => 'learning_introduction']];
        $this->assertSame(1, ll_tools_process_progress_events_batch($uid, [$event])['processed']);
        $this->assertSame(0, ll_tools_process_progress_events_batch($uid, [$event])['processed'], 'Retrying the same intro is idempotent.');
        $row = ll_tools_get_user_word_progress_summary_rows($uid, [$wid], $complete);
        $this->assertTrue($complete);
        $this->assertSame(1, (int) $row[$wid]['total_coverage']);
        $this->assertSame(1, (int) ll_tools_get_user_category_progress($uid)[$cid]['exposure_total']);
        $this->assertArrayHasKey($wid, ll_tools_wordset_level_daily_study($uid, $ws, $midnight)['learn']);
        $this->assertSame(1, $plan($now, $row)['goals'][0]['done']);
        // A raw event may be erased by retention. The durable word row still excludes the word from a later roster.
        $this->assertSame(1, $wpdb->delete(ll_tools_user_progress_table_names()['events'], ['user_id' => $uid, 'word_id' => $wid]));
        $this->assertSame([], $plan(ll_tools_wordset_level_day_start($now, 1)->getTimestamp(), $row)['goals']);
    }

    public function test_incompatible_singletons_share_familiar_words_without_stranding_a_playable_target(): void {
        $meta = [1 => ['id' => 1, 'option_type' => 'image'], 2 => ['id' => 2, 'option_type' => 'text_title'],
            3 => ['id' => 3, 'aspect_bucket' => 'portrait', 'option_type' => 'image']];
        $members = [1 => [21 => 1, 31 => 1, 32 => 1], 2 => [22 => 1, 31 => 1], 3 => [23 => 1]];
        $progress = array_fill_keys([31, 32], ['total_coverage' => 1, 'mastery_unlocked' => true]);
        $activity = ll_tools_wordset_level_daily_learning_activity(10, [21 => 1, 22 => 2, 23 => 3],
            compact('meta', 'progress'), compact('members'), []);
        $this->assertSame([[21, 32], [22, 31]], array_column($activity['bounded']['chunks'], 'word_ids'));
        $this->assertSame([[21], [22]], array_column($activity['bounded']['chunks'], 'target_word_ids'));
        $this->assertSame(2, $activity['bounded']['matched_count']);
        $this->assertSame([1, 2], $activity['category_ids']);
    }

    public function test_short_daily_goal_needs_three_clean_answers_and_resumes_partial_credit(): void {
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($cid, $ws);
        $words = self::factory()->post->create_many(6, ['post_type' => 'words', 'post_status' => 'publish']);
        foreach ($words as $id) {
            wp_set_post_terms($id, [$ws], 'wordset');
            wp_set_post_terms($id, [$cid], 'word-category');
        }
        [$target, $partial, $first, $second, $third, $outside] = $words;
        $cid = ll_tools_get_effective_category_id_for_wordset($cid, $ws, true);
        $now = time();
        $scope = ['levels' => [1 => [$cid => ['learning_supported' => true]]], 'launch' => true,
            'members' => [$cid => array_fill_keys(array_slice($words, 0, 5), 1)], 'placement' => []];
        ll_tools_user_progress_prime_selection_category_payload_cache($ws, [$cid => ['id' => $cid]]);
        $progress = [$partial => ['total_coverage' => 1]] + array_fill_keys([$outside, $first, $second, $third],
            ['correct_clean' => 6, 'mastery_unlocked' => true]);
        $plan = static function () use ($uid, $ws, $target, $progress, $now, $scope) {
            $current = ll_tools_get_user_word_progress_summary_rows($uid, [$target], $complete);
            return ll_tools_wordset_level_daily_plan($uid, $ws, [], $progress + $current, [], $now, [], null, 'learn', true, $scope);
        };
        $initial = $plan();
        $this->assertSame([['reason' => 'learn', 'mode' => 'learning', 'target' => 1, 'done' => 0, 'count' => 1]], $initial['goals']);
        $this->assertSame([$target], $initial['activity']['bounded']['target_word_ids']);
        $this->assertSame([$target, $first, $second, $third], $initial['activity']['bounded']['word_ids']);
        $this->assertSame([$target], get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true)['goals'][$ws]['items']['learn']['ids']);
        $record = function ($id, $correct = null, $retry = false) use ($uid, $ws, $cid, $target) {
            $event = ['event_uuid' => wp_generate_uuid4(), 'event_type' => $correct === null ? 'word_exposure' : 'word_outcome',
                'wordset_id' => $ws, 'word_id' => $id, 'category_id' => $cid, 'mode' => 'learning',
                'payload' => ['event_source' => $id === $target ? 'daily_learn_round' : 'daily_learn_review']];
            if ($correct !== null) { $event += ['is_correct' => $correct, 'had_wrong_before' => $retry]; }
            $this->assertSame(1, ll_tools_process_progress_events_batch($uid, [$event])['processed']);
            $this->assertSame(0, ll_tools_process_progress_events_batch($uid, [$event])['processed']);
        };
        $record($target);
        $this->assertSame($initial['goals'], $plan()['goals'], 'An introduction is not a clean answer.');
        $record($first, true);
        $record($target, false);
        $record($target, true, true);
        $record($target, true);
        $record($target, true);
        $resumed = $plan();
        $this->assertSame($initial['goals'], $resumed['goals']);
        $this->assertSame([$target => 2], $resumed['activity']['details']['daily_learn_correct']);
        $record($target, true);
        $this->assertSame([['reason' => 'learn', 'mode' => 'learning', 'target' => 1, 'done' => 1, 'count' => 0]], $plan()['goals']);
        $this->assertNull($plan()['activity']);
    }

    public function test_new_words_learned_outside_daily_roster_count_once_and_shorten_its_launch(): void {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $other_ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $level_cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        $other_cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        $private_cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        update_term_meta($private_cid, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        foreach ([$level_cid, $other_cid, $private_cid] as $category) {
            ll_tools_set_category_wordset_owner($category, $ws);
        }
        $word = static function (int $wordset, int $category): int {
            $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
            wp_set_post_terms($id, [$wordset], 'wordset');
            wp_set_post_terms($id, [$category], 'word-category');
            return $id;
        };
        $progress_word = $word($ws, $other_cid);
        $old_intro = $word($ws, $other_cid);
        $known_word = $word($ws, $other_cid);
        $inaccessible_word = $word($ws, $private_cid);
        $outside_word = $word($other_ws, $other_cid);
        $roster = range(10001, 10013);
        $scope = ['levels' => [1 => [$level_cid => ['learning_supported' => true]]],
            'members' => [$level_cid => array_fill_keys($roster, 1)], 'launch' => true, 'placement' => []];
        ll_tools_user_progress_prime_selection_category_payload_cache($ws, [$level_cid => ['id' => $level_cid]]);
        $midnight = ll_tools_wordset_level_day_start(time())->getTimestamp();
        $plan = static fn() => ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], $midnight + HOUR_IN_SECONDS,
            [], null, 'learn', true, $scope);
        $rows = ll_tools_user_progress_table_names();
        $event = function (int $id, int $cid, string $mode = 'learning', string $type = 'category_study', int $offset = 60,
            ?int $correct = null) use ($wpdb, $rows, $uid, $ws, $midnight) {
            $this->assertNotFalse($wpdb->insert($rows['events'], [
                'event_uuid' => wp_generate_uuid4(), 'user_id' => $uid, 'wordset_id' => $ws, 'category_id' => $cid, 'word_id' => $id,
                'mode' => $mode, 'event_type' => $type, 'is_correct' => $correct, 'created_at' => gmdate('Y-m-d H:i:s', $midnight + $offset),
            ]));
        };

        $initial = $plan();
        $this->assertSame(array_slice($roster, 0, 12), $initial['activity']['session_word_ids']);
        $event(10001, $level_cid, 'practice', 'word_exposure');
        $event(10001, $level_cid, 'learning', 'category_study', 120);
        $replacement = $plan();
        $this->assertSame([['reason' => 'learn', 'mode' => 'learning', 'target' => 12, 'done' => 0, 'count' => 12]], $replacement['goals']);
        $this->assertSame(array_slice($roster, 1), $replacement['activity']['session_word_ids']);
        $this->assertSame(array_slice($roster, 1), get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true)['goals'][$ws]['items']['learn']['ids']);

        // Earlier Learn round exposure is part of the same first encounter, even if the journal arrives late.
        $event(10002, $level_cid, 'practice', 'word_exposure', 180);
        $event(10002, $level_cid, 'learning', 'word_exposure', 120);
        $event(10002, $level_cid, 'learning', 'word_outcome', 240, 1);
        $event($progress_word, $other_cid);
        $event($progress_word, $other_cid);
        $event($old_intro, $other_cid, 'listening', 'category_study', -DAY_IN_SECONDS);
        $event($old_intro, $other_cid);
        $event($inaccessible_word, $private_cid);
        $event($outside_word, $other_cid);
        $this->assertNotFalse($wpdb->insert($rows['words'], [
            'user_id' => $uid, 'word_id' => $known_word, 'wordset_id' => $ws, 'category_id' => $other_cid,
            'first_seen_at' => gmdate('Y-m-d H:i:s', $midnight - DAY_IN_SECONDS),
            'last_seen_at' => gmdate('Y-m-d H:i:s', $midnight - DAY_IN_SECONDS),
            'updated_at' => gmdate('Y-m-d H:i:s', $midnight - DAY_IN_SECONDS), 'last_mode' => 'practice',
            'total_coverage' => 1,
        ]));
        $event($known_word, $other_cid);

        $partial = $plan();
        $this->assertSame([['reason' => 'learn', 'mode' => 'learning', 'target' => 12, 'done' => 2, 'count' => 10]], $partial['goals']);
        $this->assertSame(range(10003, 10012), $partial['activity']['session_word_ids']);
        $this->assertSame(range(10003, 10012), $partial['activity']['bounded']['chunks'][0]['target_word_ids']);
        foreach (range(10003, 10012) as $id) { $event($id, $level_cid); }
        $finished = $plan();
        $this->assertSame([['reason' => 'learn', 'mode' => 'learning', 'target' => 12, 'done' => 12, 'count' => 0]], $finished['goals']);
        $this->assertNull($finished['activity']);
    }

    public function test_first_board_can_show_a_finished_goal_when_earlier_learning_used_every_new_word(): void {
        global $wpdb;
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        $scope = ['levels' => [1 => [$cid => ['learning_supported' => true]]], 'members' => [$cid => [902 => 1]]];
        $now = time();
        $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
            'event_uuid' => wp_generate_uuid4(), 'user_id' => $uid, 'wordset_id' => $ws, 'category_id' => $cid, 'word_id' => 902,
            'mode' => 'learning', 'event_type' => 'category_study', 'created_at' => gmdate('Y-m-d H:i:s', $now),
        ]));
        $result = ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], $now, [], null, 'learn', true, $scope);
        $this->assertSame([['reason' => 'learn', 'mode' => 'learning', 'target' => 1, 'done' => 1, 'count' => 0]], $result['goals']);
        $this->assertNull($result['activity']);
    }
}
