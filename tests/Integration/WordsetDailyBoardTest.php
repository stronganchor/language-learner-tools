<?php
declare(strict_types=1);

final class WordsetDailyBoardTest extends LL_Tools_TestCase
{
    public function test_signed_daily_button_rejects_a_stale_day_an_unknown_goal_and_a_finished_goal(): void {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $course);
        $word = 800127;
        update_user_meta($user, LL_TOOLS_USER_STARRED_META, [$word]);
        $this->completeLlToolsSimulatedRequest();
        set_transient(ll_tools_wordset_level_member_key($course, $category), [$word => LL_TOOLS_LEVEL_MEMBER_DIRECT], HOUR_IN_SECONDS);
        $token = ll_tools_wordset_page_store_category_search_payload([
            'user_id' => $user, 'wordset_id' => $course, 'level_scope' => [1 => [['id' => $category]]],
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($course, $user),
            'level_policy' => ll_tools_wordset_level_policy_signature($course),
        ]);
        $base = ['token' => $token, 'wordset_id' => $course];
        $launch = static fn($reason, $day) => ll_tools_wordset_level_request($user, $base + [
            'operation' => 'launch', 'launch_mode' => 'review', 'level' => 0, 'goal_reason' => $reason, 'goal_day' => $day,
        ]);
        $summary = ll_tools_wordset_level_request($user, $base + ['operation' => 'summary']);
        $day = $summary['review']['day'];
        $this->assertSame(['starred'], array_column($summary['review']['goals'], 'reason'));
        $this->assertSame('ll_level_goal_changed', $launch('learn', $day)->get_error_code(), 'A new word alone has no possible alternate.');
        $this->assertSame('ll_level_action_invalid', $launch(['starred'], $day)->get_error_code());
        $this->assertSame('ll_level_goal_changed', $launch('starred', '2001-01-01')->get_error_code());
        $this->assertSame('ll_level_goal_changed', $launch('working', $day)->get_error_code());
        $this->assertSame([$word], $launch('starred', $day)['session_word_ids']);

        $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
            'user_id' => $user, 'wordset_id' => $course, 'category_id' => $category, 'word_id' => $word,
            'mode' => 'practice', 'event_type' => 'word_outcome', 'is_correct' => 1,
            'event_uuid' => wp_generate_uuid4(), 'created_at' => current_time('mysql', true),
        ]));
        $this->assertSame('ll_level_goal_changed', $launch('starred', $day)->get_error_code());
        $summary = ll_tools_wordset_level_request($user, $base + ['operation' => 'summary']);
        $goals = array_column($summary['review']['goals'], null, 'reason');
        $this->assertArrayNotHasKey('learn', $goals);
        $this->assertSame(1, $goals['starred']['done']);
        $this->assertSame(0, $goals['starred']['count']);
    }

    public function test_right_self_check_answers_count_once_toward_matching_starred_and_learned_goals(): void {
        global $wpdb;
        update_option('timezone_string', 'Europe/Istanbul');
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = strtotime('2026-11-27 12:00:00 UTC');
        $eligible = $this->targets([911, 912, 913, 914]);
        $learned = ['total_coverage' => 1, 'mastery_unlocked' => true];
        $progress = [911 => $learned, 912 => $learned, 913 => $learned, 914 => ['total_coverage' => 1]];
        $stars = array_fill_keys([911, 912, 914], true);
        $summary = static fn() => array_column(
            ll_tools_wordset_level_daily_plan($uid, $ws, $eligible, $progress, $stars, $now)['goals'],
            'done', 'reason'
        );
        $this->assertSame(['working' => 0, 'starred' => 0, 'least_recent' => 0], $summary());

        $table = ll_tools_user_progress_table_names()['events'];
        $record = function (int $word, array $fields = []) use ($wpdb, $table, $uid, $ws): void {
            $this->assertNotFalse($wpdb->insert($table, $fields + [
                'user_id' => $uid, 'wordset_id' => $ws, 'category_id' => 10, 'word_id' => $word,
                'mode' => 'self-check', 'event_type' => 'word_outcome', 'is_correct' => 1, 'had_wrong_before' => 0,
                'event_uuid' => wp_generate_uuid4(), 'created_at' => '2026-11-27 10:00:00',
            ]));
        };
        $record(911);
        $record(911, ['category_id' => 11]);
        $record(911, ['mode' => 'practice']);
        $record(912, ['had_wrong_before' => 1]); // Self Check "I got close".
        $record(912, ['is_correct' => 0]);
        $record(912, ['event_type' => 'word_exposure']);
        $record(913, ['created_at' => '2026-11-26 20:59:59']); // Before local midnight.
        $record(913, ['wordset_id' => $ws + 1]);
        $record(913, ['user_id' => $uid + 1]);
        $record(914); // The starred word still needs Practice for the Working goal.
        $record(915); // Outside the review pools.

        $this->assertSame(['working' => 0, 'starred' => 2, 'least_recent' => 1], $summary());
        $record(913, ['created_at' => '2026-11-26 21:00:00']); // Exactly local midnight.
        $this->assertSame(['working' => 0, 'starred' => 2, 'least_recent' => 2], $summary());
    }

    public function test_signed_working_launch_keeps_all_six_words_across_lessons_and_transport_chunks(): void {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $ids = range(870001, 870006);
        $lessons = [];
        foreach (array_chunk($ids, 3) as $group) {
            $category = self::factory()->term->create(['taxonomy' => 'word-category']);
            ll_tools_set_category_wordset_owner($category, $ws);
            $lessons[$category] = $group;
            foreach ($group as $id) {
                $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['words'], [
                    'user_id' => $uid, 'wordset_id' => $ws, 'category_id' => $category, 'word_id' => $id,
                    'total_coverage' => 1, 'incorrect' => $id > $ids[1] ? 7 : 0, 'last_seen_at' => current_time('mysql', true),
                ]));
            }
        }
        $this->completeLlToolsSimulatedRequest();
        $level_scope = [];
        foreach ($lessons as $cid => $group) {
            set_transient(ll_tools_wordset_level_member_key($ws, $cid), array_fill_keys($group, LL_TOOLS_LEVEL_MEMBER_DIRECT), HOUR_IN_SECONDS);
            $level_scope[] = ['id' => $cid, 'practice_supported' => true];
        }
        $token = ll_tools_wordset_page_store_category_search_payload([
            'user_id' => $uid, 'wordset_id' => $ws, 'level_scope' => [1 => $level_scope],
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($ws, $uid),
            'level_policy' => ll_tools_wordset_level_policy_signature($ws),
        ]);
        $base = ['token' => $token, 'wordset_id' => $ws];
        $summary = ll_tools_wordset_level_request($uid, $base + ['operation' => 'summary']);
        $this->assertSame(6, $summary['levels'][1]['working']);
        $this->assertSame(6, array_column($summary['review']['goals'], 'target', 'reason')['working']);
        $launch = ll_tools_wordset_level_request($uid, $base + ['operation' => 'launch', 'launch_mode' => 'review',
            'level' => 0, 'goal_reason' => 'working', 'goal_day' => $summary['review']['day'], 'fast_start' => 1]);
        $this->assertSame(2, $launch['bounded']['chunk_count']);
        $this->assertEqualsCanonicalizing($ids, array_merge(...array_column($launch['bounded']['chunks'], 'word_ids')));
    }

    public function test_signed_learned_goal_relaunch_excludes_credited_words_and_keeps_partial_exit_open(): void {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        $ids = range(880001, 880100);
        $word_categories = [];
        $level_scope = [];
        $memberships = [];
        $tables = ll_tools_user_progress_table_names();
        $last_seen = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        foreach (array_chunk($ids, 20) as $group) {
            $category = self::factory()->term->create(['taxonomy' => 'word-category']);
            ll_tools_set_category_wordset_owner($category, $course);
            $level_scope[] = ['id' => $category, 'practice_supported' => true];
            $memberships[$category] = array_fill_keys($group, LL_TOOLS_LEVEL_MEMBER_DIRECT);
            foreach ($group as $id) {
                $word_categories[$id] = $category;
                $this->assertNotFalse($wpdb->insert($tables['words'], [
                    'user_id' => $user, 'wordset_id' => $course, 'category_id' => $category, 'word_id' => $id,
                    'total_coverage' => 20, 'mastery_unlocked' => 1, 'stage' => 5, 'last_seen_at' => $last_seen,
                ]));
            }
        }
        $this->completeLlToolsSimulatedRequest();
        foreach ($memberships as $category => $members) {
            set_transient(ll_tools_wordset_level_member_key($course, $category), $members, HOUR_IN_SECONDS);
        }
        $token = ll_tools_wordset_page_store_category_search_payload([
            'user_id' => $user, 'wordset_id' => $course, 'level_scope' => [1 => $level_scope],
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($course, $user),
            'level_policy' => ll_tools_wordset_level_policy_signature($course),
        ]);
        $base = ['token' => $token, 'wordset_id' => $course];
        $summary = static fn() => ll_tools_wordset_level_request($user, $base + ['operation' => 'summary']);
        $initial = $summary();
        $this->assertIsArray($initial, is_wp_error($initial) ? $initial->get_error_message() : '');
        $this->assertContains('least_recent', array_column($initial['review']['goals'], 'reason'));
        $read_goal = static fn(array $snapshot): array => array_column($snapshot['review']['goals'], null, 'reason')['least_recent'];
        $day = $initial['review']['day'];
        $launch = static fn() => ll_tools_wordset_level_request($user, $base + [
            'operation' => 'launch', 'launch_mode' => 'review', 'level' => 0, 'goal_reason' => 'least_recent',
            'goal_day' => $day, 'fast_start' => 1,
        ]);
        $before = $read_goal($initial);
        $this->assertSame([100, 0, 100], [$before['target'], $before['done'], $before['count']]);
        $first = $launch();
        $this->assertIsArray($first, is_wp_error($first) ? $first->get_error_message() : '');
        $this->assertSame($ids, array_merge(...array_column($first['bounded']['chunks'], 'word_ids')));

        $record = function (int $word, array $fields = []) use ($wpdb, $tables, $user, $course, $word_categories): void {
            $this->assertNotFalse($wpdb->insert($tables['events'], $fields + [
                'user_id' => $user, 'wordset_id' => $course, 'category_id' => $word_categories[$word], 'word_id' => $word,
                'mode' => 'practice', 'event_type' => 'word_outcome', 'is_correct' => 1,
                'event_uuid' => wp_generate_uuid4(), 'created_at' => current_time('mysql', true),
            ]));
        };
        foreach (array_slice($ids, 0, 77) as $index => $word) {
            $record($word, ['had_wrong_before' => (int) ($index % 2)]);
        }
        $record($ids[0]); // A repeated correct answer counts once.
        $record($ids[77], ['event_type' => 'word_exposure', 'is_correct' => null]);
        $record($ids[78], ['is_correct' => 0]);
        $partial = $read_goal($summary());
        $this->assertSame([100, 77, 23], [$partial['target'], $partial['done'], $partial['count']]);
        $retry = $launch();
        $this->assertIsArray($retry, is_wp_error($retry) ? $retry->get_error_message() : '');
        $remaining = array_merge(...array_column($retry['bounded']['chunks'], 'word_ids'));
        $this->assertEqualsCanonicalizing(array_slice($ids, 77), $remaining);

        foreach (array_slice($remaining, 0, 5) as $word) { $record($word); }
        $closed_early = $read_goal($summary());
        $this->assertSame([100, 82, 18], [$closed_early['target'], $closed_early['done'], $closed_early['count']]);
        foreach (array_slice($remaining, 5) as $word) { $record($word); }
        $finished = $read_goal($summary());
        $this->assertSame([100, 100, 0], [$finished['target'], $finished['done'], $finished['count']]);
        $this->assertSame('ll_level_goal_changed', $launch()->get_error_code());
    }

    private function targets(array $ids, array $due = []): array {
        $rows = [];
        foreach ($ids as $id) {
            $rows[$id] = ['id' => $id, 'category_id' => 10, 'date' => '2026-01-01 00:00:00',
                'due' => in_array($id, $due, true), 'days' => 30];
        }
        return $rows;
    }

    private function study(array $correct, array $touched = [], array $gender = []): array {
        return ['outcomes' => $correct, 'studied' => $touched + $correct + $gender, 'gender_outcomes' => $gender];
    }

    public function test_small_due_goals_leave_a_rounded_learned_budget(): void {
        $ids = range(1, 130);
        $progress = array_fill_keys($ids, ['total_coverage' => 1, 'mastery_unlocked' => true]);
        foreach ([0 => 100, 1 => 100, 5 => 100, 6 => 90, 15 => 90, 19 => 80, 20 => 0] as $due_count => $target) {
            $due = array_slice($ids, 0, $due_count);
            $eligible = $this->targets($ids, $due);
            $board = ll_tools_wordset_level_build_daily_board(24, $eligible, $progress, [], []);
            $learned = $board['items']['least_recent'] ?? [];
            $this->assertSame($target, (int) ($learned['target'] ?? 0));
            $this->assertSame([], array_intersect($due, $learned['ids'] ?? []), 'Due targets belong only to the Due daily roster.');
        }

        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $day = ll_tools_wordset_level_day_start($now)->format('Y-m-d');
        $key = ll_tools_wordset_level_daily_meta_key();
        update_user_meta($uid, $key, ['day' => $day, 'goals' => [$ws => ['items' => ['due' => ['target' => 1, 'ids' => [1]]]]]]);
        // The original board knew about one Due word. Answering it before this release does not put it back into Practice.
        $eligible = $this->targets($ids);
        $plan = static fn(bool $locked) => ll_tools_wordset_level_daily_plan($uid, $ws, $eligible, $progress, [], $now,
            [], ['outcomes' => [1 => 41], 'gender_outcomes' => [], 'studied' => [1 => 41]], 'least_recent', $locked);
        $this->assertSame('ll_level_daily_board_recheck', $plan(false)->get_error_code());
        $added = $plan(true);
        $this->assertSame(['due' => 1, 'least_recent' => 100], array_column($added['goals'], 'target', 'reason'));
        $this->assertSame(['due' => 1, 'least_recent' => 0], array_column($added['goals'], 'done', 'reason'));
        $this->assertSame(range(2, 101), $added['activity']['session_word_ids']);
        $this->assertSame($added, $plan(false));
    }

    public function test_signed_self_check_goal_unlocks_after_other_goals_and_counts_each_finished_word_once(): void {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($cid, $ws);
        $isolation = term_exists('isolation', 'recording_type')
            ?: wp_insert_term('Isolation', 'recording_type', ['slug' => 'isolation']);
        $reviewed = $unreviewed = [];
        for ($index = 0; $index < 21; ++$index) {
            $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
            $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
            wp_set_object_terms($audio, [(int) $isolation['term_id']], 'recording_type');
            update_post_meta($audio, 'audio_file_path', '/wp-content/uploads/daily-self-' . $index . '.mp3');
            update_post_meta($audio, 'recording_text', 'Reference ' . $index);
            if ($index === 20) {
                update_post_meta($audio, 'll_auto_transcription_review_fields', ['recording_text' => true]);
                $unreviewed[] = $word;
            } else {
                $reviewed[] = $word;
            }
        }
        $practice_only = range(891001, 891101);
        $due = $practice_only[0];
        $members = array_fill_keys(array_merge($reviewed, $unreviewed), LL_TOOLS_LEVEL_MEMBER_RECORDED | LL_TOOLS_LEVEL_MEMBER_DIRECT)
            + array_fill_keys($practice_only, LL_TOOLS_LEVEL_MEMBER_DIRECT);
        $tables = ll_tools_user_progress_table_names();
        foreach (array_keys($members) as $word) {
            $seen = gmdate('Y-m-d H:i:s', time() - ($word === $due ? 60 : 3) * DAY_IN_SECONDS);
            $this->assertNotFalse($wpdb->insert($tables['words'], [
                'user_id' => $uid, 'wordset_id' => $ws, 'category_id' => $cid, 'word_id' => $word,
                'total_coverage' => 20, 'mastery_unlocked' => 1, 'stage' => 5, 'last_seen_at' => $seen,
            ]));
        }
        $this->completeLlToolsSimulatedRequest();
        set_transient(ll_tools_wordset_level_member_key($ws, $cid), $members, HOUR_IN_SECONDS);
        $token = ll_tools_wordset_page_store_category_search_payload([
            'user_id' => $uid, 'wordset_id' => $ws, 'level_scope' => [1 => [[
                'id' => $cid, 'practice_supported' => true, 'learning_supported' => false, 'self_check_supported' => true,
            ]]],
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($ws, $uid),
            'level_policy' => ll_tools_wordset_level_policy_signature($ws),
        ]);
        $base = ['token' => $token, 'wordset_id' => $ws];
        $summary = static fn() => ll_tools_wordset_level_request($uid, $base + ['operation' => 'summary'])['review'];
        $initial = $summary();
        $launch = static fn(string $reason) => ll_tools_wordset_level_request($uid, $base + [
            'operation' => 'launch', 'launch_mode' => 'review', 'level' => 0, 'goal_reason' => $reason, 'goal_day' => $initial['day'],
        ]);
        $this->assertSame(['due' => 1, 'least_recent' => 80], array_column($initial['goals'], 'target', 'reason'));
        $this->assertSame('ll_level_goal_changed', $launch('self_check')->get_error_code());
        $practice = $launch('least_recent');
        $this->assertCount(80, $practice['session_word_ids']);
        $this->assertSame([], array_intersect([$due, ...$reviewed], $practice['session_word_ids']));

        $record = function (int $word, array $fields = []) use ($wpdb, $tables, $uid, $ws, $cid): void {
            $this->assertNotFalse($wpdb->insert($tables['events'], $fields + [
                'user_id' => $uid, 'wordset_id' => $ws, 'category_id' => $cid, 'word_id' => $word,
                'mode' => 'practice', 'event_type' => 'word_outcome', 'is_correct' => 1, 'had_wrong_before' => 0,
                'event_uuid' => wp_generate_uuid4(), 'created_at' => current_time('mysql', true),
            ]));
        };
        foreach ($practice['session_word_ids'] as $word) { $record($word); }
        $this->assertArrayNotHasKey('self_check', array_column($summary()['goals'], 'target', 'reason'));
        $record($due);
        $all = array_column($summary()['goals'], null, 'reason');
        $this->assertSame(['reason' => 'self_check', 'mode' => 'self-check', 'target' => 20, 'done' => 0, 'count' => 20], $all['self_check']);
        $activity = $launch('self_check');
        $this->assertSame('self-check', $activity['mode']);
        $this->assertEqualsCanonicalizing($reviewed, array_merge(...array_column($activity['bounded']['chunks'], 'word_ids')));

        $goal = static fn() => array_column($summary()['goals'], null, 'reason')['self_check'];
        $self_check = ['mode' => 'self-check'];
        $wrong = $self_check + ['is_correct' => 0, 'had_wrong_before' => 1];
        $unknown = $wrong + ['payload_json' => wp_json_encode(['self_check_bucket' => 'idk'])];
        $close = $self_check + ['had_wrong_before' => 1];
        [$first, $second, $third, $fourth] = $activity['session_word_ids'];
        $record($first);
        $record($first, ['mode' => 'gender']);
        $record($first, $self_check + ['event_type' => 'word_exposure']);
        $record($first, $self_check + ['is_correct' => null]);
        $record($unreviewed[0], $wrong);
        $this->assertSame(0, $goal()['done']);

        $record($first, $wrong);
        $record($first, $self_check);
        $record($second, $unknown);
        $record($third, $close);
        $record($fourth, $self_check);
        $this->assertSame(4, $goal()['done']);
        $this->assertSame(16, $goal()['count']);
        $remaining = array_slice($activity['session_word_ids'], 4);
        $this->assertSame($remaining, $launch('self_check')['session_word_ids']);

        foreach ($remaining as $word) { $record($word, $unknown); }
        $this->assertSame(20, $goal()['done']);
        $this->assertSame(0, $goal()['count']);
        $this->assertSame('ll_level_goal_changed', $launch('self_check')->get_error_code());
    }

    public function test_named_launches_resume_independently_and_credit_unique_qualifying_words_in_all_matching_goals(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $eligible = $this->targets(range(1, 2350), range(1, 172));
        $learned = ['total_coverage' => 1, 'mastery_unlocked' => true];
        $rows = array_fill_keys(range(1, 2350), $learned);
        foreach (range(1, 78) as $id) { $rows[$id] = ['total_coverage' => 1]; }
        $rows[79] = ['total_coverage' => 1, 'incorrect' => 10];
        $stars = array_fill_keys(range(1, 65), true);
        $events = $this->study([]);
        $plan = static function ($reason = '') use ($uid, $ws, $now, &$eligible, &$rows, &$stars, &$events) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, $eligible, $rows, $stars, $now, [], $events, $reason);
        };
        $start = $plan();
        $this->assertSame(['due' => 94, 'working' => 50, 'hard' => 1, 'starred' => 50],
            array_column($start['goals'], 'target', 'reason'));
        $snapshot = get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true);
        $this->assertSame(range(1, 94), $start['activity']['session_word_ids']);
        $this->assertSame([79], $plan('hard')['activity']['session_word_ids']);
        $this->assertNull($plan('gender')['activity']);
        $this->assertNull($plan('least_recent')['activity'], 'At least one word in the course is due.');

        $events = $this->study(array_fill_keys(range(1, 16), 41), [17 => 42]);
        $partial = $plan('due');
        $this->assertSame(78, $partial['count']);
        $this->assertSame(range(18, 95), $partial['activity']['session_word_ids'], 'An exposed but unfinished target yields to untouched eligible words.');
        $working = $plan('working');
        $this->assertSame(34, $working['count']);
        $this->assertSame(range(18, 51), $working['activity']['session_word_ids']);
        $this->assertSame(34, $plan('starred')['count']);
        // Some of the same words were mastered, ceased to be due, or were answered in a different activity.
        foreach (range(1, 58) as $id) { $rows[$id] = $learned; $eligible[$id]['due'] = false; }
        $events = $this->study(array_fill_keys(range(1, 58), 86));
        wp_cache_flush();
        $after_switch = $plan('starred');
        $this->assertNull($after_switch['activity']);
        $this->assertSame(['due' => 58, 'working' => 58, 'hard' => 0, 'starred' => 58],
            array_column($after_switch['goals'], 'done', 'reason'));
        $this->assertSame(['due' => 36, 'working' => 0, 'hard' => 1, 'starred' => 0],
            array_column($after_switch['goals'], 'count', 'reason'));
        $events = $this->study(array_fill_keys(range(1, 179), 101));
        $finished = $plan();
        $this->assertNull($finished['activity']);
        $this->assertSame([0, 0, 0, 0], array_column($finished['goals'], 'count'));
        $this->assertSame(['due' => 172, 'working' => 79, 'hard' => 1, 'starred' => 65],
            array_column($finished['goals'], 'done', 'reason'));
        $this->assertSame($snapshot, get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true));
        foreach ($eligible as &$word) { $word['due'] = false; }
        unset($word);
        $this->assertArrayNotHasKey('least_recent', array_column($plan()['goals'], 'target', 'reason'),
            'Clearing the entire backlog does not add a new goal to a board frozen this morning.');
    }

    public function test_small_open_working_goal_includes_all_six_words_and_resumes_after_overlapping_practice(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $eligible = $this->targets(range(1, 70));
        $studied = ['total_coverage' => 1];
        $hard = $studied + ['incorrect' => 7];
        $rows = array_fill_keys([1, 2], $studied) + array_fill_keys([3, 4, 5, 6], $hard);
        $events = $this->study([]);
        $goal = static function (bool $locked = true) use ($uid, $ws, $now, $eligible, &$rows, &$events) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, $eligible, $rows, [], $now, [], $events, 'working', $locked);
        };
        $first = $goal();
        $this->assertSame(['working' => 6, 'hard' => 4], array_column($first['goals'], 'target', 'reason'));
        $this->assertSame(range(1, 6), $first['activity']['session_word_ids']);

        // An existing board from the former split, or a board opened before four more words were introduced.
        $key = ll_tools_wordset_level_daily_meta_key();
        $saved = get_user_meta($uid, $key, true);
        $saved['goals'][$ws]['items']['working'] = ['target' => 2, 'ids' => [1, 2]];
        update_user_meta($uid, $key, $saved);
        $events = $this->study([1 => 51, 4 => 52]);
        $rows[1]['mastery_unlocked'] = true;
        $this->assertSame('ll_level_daily_board_recheck', $goal(false)->get_error_code());
        $expanded = $goal();
        $this->assertSame(['working' => 6, 'hard' => 4], array_column($expanded['goals'], 'target', 'reason'));
        $this->assertSame(['working' => 2, 'hard' => 1], array_column($expanded['goals'], 'done', 'reason'));
        $this->assertSame([2, 3, 5, 6], $expanded['activity']['session_word_ids']);
        $this->assertSame($expanded, $goal(false));

        $rows += array_fill_keys(range(7, 65), $studied);
        $capped = $goal();
        $this->assertSame(50, $capped['goals'][0]['target']);
        $this->assertCount(48, $capped['activity']['session_word_ids']);
        $events = $this->study(array_fill_keys(range(1, 55), 100));
        $this->assertNull($goal(false)['activity']);

        update_user_meta($uid, $key, $saved);
        $events = $this->study([1 => 101, 2 => 102]);
        $finished = $goal(false);
        $this->assertSame([2, 2, 0], [$finished['goals'][0]['target'], $finished['goals'][0]['done'], $finished['count']]);
        $this->assertNull($finished['activity'], 'A completed small goal never reopens.');
    }

    public function test_learned_goal_selects_up_to_100_mastered_words_by_their_next_personal_deadline_and_resumes(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = strtotime('2026-11-30 12:00 UTC');
        $seen = static fn(int $days) => gmdate('Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS);
        $mastered = ['total_coverage' => 1, 'mastery_unlocked' => 1, 'stage' => 5];
        $levels = [1 => [10 => []], 2 => [20 => []], 3 => [30 => [], 31 => ['practice_supported' => false]]];
        $intervals = [1 => 90, 2 => 10, 3 => 60];
        $members = [10 => array_fill_keys([...range(1, 108), 201], true), 20 => [201 => true, 203 => true, 204 => true],
            30 => [202 => true], 31 => [205 => true]];
        $rows = array_fill_keys(range(1, 108), $mastered + ['last_seen_at' => $seen(31)]);
        $rows[108]['last_seen_at'] = ''; // No known deadline; do not displace a word with a scheduled one.
        $rows[201] = $mastered + ['last_seen_at' => $seen(9)]; // Shared word, due tomorrow on its shortest interval.
        $rows[202] = $mastered + ['last_seen_at' => $seen(58)]; // Due in two days despite the older study date.
        $rows[203] = $mastered + ['last_seen_at' => $seen(0)];
        $rows[204] = ['total_coverage' => 1, 'last_seen_at' => $seen(9)];
        $rows[205] = $mastered + ['last_seen_at' => $seen(59)];
        $eligible = ll_tools_wordset_level_course_reviews($ws, $uid, $levels, $members, $rows, $intervals, $now);
        $events = $this->study([]);
        $plan = static function (bool $locked = true) use ($uid, $ws, &$eligible, $rows, $now, &$events) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, $eligible, $rows, [], $now, [], $events, 'least_recent', $locked);
        };
        $full = $plan();
        $this->assertSame(0, $full['due']);
        $this->assertSame(100, array_column($full['goals'], 'target', 'reason')['least_recent']);
        $this->assertSame([201, 202, 203, ...range(1, 97)], $full['activity']['session_word_ids']);
        $this->assertSame(20, $full['activity']['word_category_ids'][201]);

        $eligible[107]['days'] = 32; // A changed interval puts this word one day from review.
        $events = $this->study([201 => 31, 1 => 32], [202 => 33]);
        $partial = $plan();
        $this->assertSame([2, 98], [array_column($partial['goals'], 'done', 'reason')['least_recent'], $partial['count']]);
        $this->assertSame([107, 203, ...range(2, 97)], $partial['activity']['session_word_ids'],
            'Resume with the nearest untouched deadlines, leaving answered and just-exposed words out of this batch.');
        $eligible[2]['due'] = true;
        $this->assertNotContains(2, $plan(false)['activity']['session_word_ids'], 'Small Due pools leave learned Practice available.');
        foreach (range(3, 21) as $word) { $eligible[$word]['due'] = true; }
        $this->assertSame('ll_level_daily_board_recheck', $plan(false)->get_error_code());
        $retired = $plan();
        $this->assertNull($retired['activity'], 'A saved learned-goal link cannot launch once 20 words are due.');
        $receipt = array_column($retired['goals'], null, 'reason')['least_recent'];
        $this->assertSame([2, 2, 0], [$receipt['target'], $receipt['done'], $receipt['count']]);
        foreach (range(2, 21) as $word) { $eligible[$word]['due'] = false; }
        $revisited = $plan(false);
        $this->assertNull($revisited['activity']);
        $this->assertSame($receipt, array_column($revisited['goals'], null, 'reason')['least_recent'],
            'Clearing newly due words leaves the earned receipt and does not reopen the learned goal.');
    }

    public function test_saved_learned_targets_preserve_credit_and_finished_goals_when_the_quota_changes(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $day = ll_tools_wordset_level_day_start($now)->format('Y-m-d');
        $key = ll_tools_wordset_level_daily_meta_key();
        $pool = $this->targets(range(1, 120));
        $rows = array_fill_keys(range(1, 120), ['total_coverage' => 1, 'mastery_unlocked' => true]);
        foreach ($pool as $id => $_) { $pool[$id]['date'] = gmdate('Y-m-d H:i:s', $now); }
        $pool[110]['days'] = 5; // The saved IDs are in last-study order from the old version.
        $pool[120]['days'] = 1; // This newer member is outside the agreed daily roster.
        $old = ['target' => 50, 'ids' => range(1, 110), 'focus' => 'mastered'];
        $save = static function (array $items) use ($uid, $ws, $day, $key) {
            update_user_meta($uid, $key, ['day' => $day, 'goals' => [$ws => ['items' => $items]]]);
        };
        $events = $this->study(array_fill_keys(range(1, 12), 50));
        $plan = static function () use ($uid, $ws, &$pool, $rows, $now, &$events) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, $pool, $rows, [], $now, [], $events, 'least_recent');
        };

        $save(['least_recent' => $old]);
        $partial = $plan();
        $this->assertSame([100, 12, 88], [$partial['goals'][0]['target'], $partial['goals'][0]['done'], $partial['count']]);
        $this->assertSame([110, ...range(13, 99)], $partial['activity']['session_word_ids'],
            'Frozen membership survives an upgrade, while an older saved order yields to the nearest deadline.');

        $events = $this->study(array_fill_keys(range(1, 51), 80));
        $save(['least_recent' => $old]);
        $completed = $plan();
        $this->assertSame([50, 51, 0], [$completed['goals'][0]['target'], $completed['goals'][0]['done'], $completed['goals'][0]['count']]);
        $this->assertNull($completed['activity']);
        $pool[52]['due'] = true;
        $this->assertSame($completed['goals'], $plan()['goals'], 'A newly due word cannot erase a completed 51/50 receipt.');
        $pool[52]['due'] = false;

        // The old roster had promised both activities. Finishing Due must not introduce a second review quota.
        $save(['due' => ['target' => 5, 'ids' => range(1, 5)], 'least_recent' => $old]);
        $updated = $plan();
        $this->assertSame(['due' => 5], array_column($updated['goals'], 'done', 'reason'));
        $this->assertNull($updated['activity']);
    }

    public function test_first_snapshot_is_serialized_courses_are_independent_and_local_midnight_resets_the_roster(): void {
        update_option('timezone_string', 'Europe/Istanbul');
        $uid = self::factory()->user->create();
        $first = self::factory()->term->create(['taxonomy' => 'wordset']);
        $second = self::factory()->term->create(['taxonomy' => 'wordset']);
        $before_midnight = strtotime('2026-11-27 20:59:59 UTC');
        $eligible = $this->targets([11, 12], [11]);
        $rows = array_fill_keys([11, 12], ['total_coverage' => 1]);
        $events = $this->study([]);
        $plan = static function ($ws, $time, $can_create) use ($uid, &$eligible, &$rows, $events) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, $eligible, $rows, [], $time, [], $events, '', $can_create);
        };
        $this->assertFalse(ll_tools_wordset_level_daily_has_board($uid, $first, $before_midnight));
        $missing = $plan($first, $before_midnight, false);
        $this->assertSame('ll_level_progress_preparing', $missing->get_error_code());
        $this->assertSame('', get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true));
        $this->assertSame('2026-11-27', $plan($first, $before_midnight, true)['day']);
        $this->assertTrue(ll_tools_wordset_level_daily_has_board($uid, $first, $before_midnight));
        $eligible = $this->targets([31, 32]);
        $rows = array_fill_keys([31, 32], ['total_coverage' => 1, 'mastery_unlocked' => 1]);
        $this->assertSame('least_recent', $plan($second, $before_midnight, true)['reason']);
        $boards = get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true);
        $this->assertSame([$first, $second], array_keys($boards['goals']));
        $this->assertSame('ll_level_daily_board_recheck', $plan($first, $before_midnight, false)->get_error_code());
        $this->assertNull($plan($first, $before_midnight, true)['activity'], 'An updated scope cannot launch a hidden word.');
        $this->assertSame('2026-11-28', $plan($first, $before_midnight + 1, true)['day']);
        $this->assertSame(['least_recent'], array_column($plan($first, $before_midnight + 1, false)['goals'], 'reason'));
        $this->assertFalse(ll_tools_wordset_level_daily_has_board($uid, $second, $before_midnight + 1));
        $this->assertContains(ll_tools_wordset_level_daily_meta_key(), ll_tools_privacy_local_erasure_meta_keys());
        $export = ll_tools_privacy_export_study_settings(get_userdata($uid)->user_email);
        $this->assertContains('ll-tools-daily-review-' . $uid, array_column($export['data'], 'item_id'));
        delete_user_meta($uid, ll_tools_wordset_level_daily_meta_key());
        $this->assertSame('ll_level_progress_preparing', $plan($first, $before_midnight + 1, false)->get_error_code(),
            'A previously authorized read cannot recreate a board that disappeared during erasure.');
    }

    public function test_legacy_quota_and_receipt_survive_without_replaying_old_correct_answers_and_scope_only_narrows(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $key = ll_tools_wordset_level_daily_meta_key();
        update_user_meta($uid, $key, ['day' => ll_tools_wordset_level_day_start($now)->format('Y-m-d'), 'goals' => [$ws =>
            ['reason' => 'due', 'word_ids' => [3, 2, 1], 'after_id' => 400, 'completed' => ['reason' => 'hard', 'count' => 6]]]]);
        $eligible = $this->targets([1, 2, 3, 4, 5], [4]);
        $rows = array_fill_keys([1, 2, 3, 4, 5], ['total_coverage' => 1]);
        $stars = array_fill_keys([1, 2, 3], true);
        $events = $this->study([1 => 404, 5 => 499, 3 => 300]);
        $plan = static function ($reason) use ($uid, $ws, &$eligible, $rows, &$stars, $now, &$events) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, $eligible, $rows, $stars, $now, [], $events, $reason);
        };
        $due = $plan('due');
        $goals = array_column($due['goals'], null, 'reason');
        $this->assertSame([3, 1, 2], [$goals['due']['target'], $goals['due']['done'], $goals['due']['count']]);
        $this->assertSame([2, 3], $due['activity']['session_word_ids'], 'Resume the original unfinished words, including one answered only before its old watermark.');
        $this->assertSame([6, 6, 0], [$goals['hard']['target'], $goals['hard']['done'], $goals['hard']['count']]);
        $stars = [1 => true, 3 => true, 4 => true, 5 => true];
        $this->assertNull($plan('starred')['activity'], 'Unstarring removes unanswered words; adding stars cannot expand the snapshot.');
        $this->assertSame(2, array_column($plan('starred')['goals'], 'done', 'reason')['starred']);
        unset($eligible[2]);
        $eligible[4]['review_in_context'] = true;
        $this->assertSame([3], $plan('due')['activity']['session_word_ids']);
        $events = $this->study([1 => 404, 3 => 502, 5 => 499]);
        $this->assertNull($plan('due')['activity']);
    }

    public function test_unstarring_preserves_earned_credit_and_never_reopens_a_finished_goal_after_restarring(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $eligible = $this->targets(range(1, 60));
        $all = $stars = array_fill_keys(array_keys($eligible), true);
        $now = time();
        $events = $this->study([1 => 22]);
        $plan = static function ($locked = true) use ($uid, $ws, $eligible, &$stars, $now, &$events) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, $eligible, [], $stars, $now, [], $events, 'starred', $locked);
        };
        $this->assertSame(50, $plan()['goals'][0]['target']);
        $stars = array_fill_keys([11, 12], true);
        $narrow = $plan(false);
        $this->assertSame([11, 12], $narrow['activity']['session_word_ids']);
        $this->assertSame([50, 1, 49], array_values(array_intersect_key($narrow['goals'][0], ['target' => true, 'done' => true, 'count' => true])));
        $events = $this->study([1 => 22, 11 => 25, 12 => 26]);
        $this->assertSame('ll_level_daily_board_recheck', $plan(false)->get_error_code());
        $done = $plan();
        $this->assertSame([['reason' => 'starred', 'mode' => 'practice', 'target' => 3, 'done' => 3, 'count' => 0]], $done['goals']);
        $stars = [];
        $this->assertSame($done, $plan(false), 'The completed tile retains the real earned count after clearing every star.');
        $stars = $all;
        $this->assertSame($done, $plan(false), 'Re-starring former members does not reopen the goal.');
        $events = $this->study([1 => 22, 11 => 25, 12 => 26, 20 => 29]);
        $this->assertSame(4, $plan(false)['goals'][0]['done'], 'External answers increase the overrun even on a permanently reduced target.');
    }
}
