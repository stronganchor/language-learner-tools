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
        $this->assertSame(1, $summary['review']['goals'][0]['done']);
        $this->assertSame(0, $summary['review']['goals'][0]['count']);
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
        $this->assertSame(['due' => 94, 'working' => 50, 'hard' => 1, 'starred' => 50, 'least_recent' => 50],
            array_column($start['goals'], 'target', 'reason'));
        $snapshot = get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true);
        $this->assertSame(range(1, 94), $start['activity']['session_word_ids']);
        $this->assertSame([79], $plan('hard')['activity']['session_word_ids']);
        $this->assertNull($plan('gender')['activity']);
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
        $this->assertSame(['due' => 58, 'working' => 58, 'hard' => 0, 'starred' => 58, 'least_recent' => 0],
            array_column($after_switch['goals'], 'done', 'reason'));
        $this->assertSame(['due' => 36, 'working' => 0, 'hard' => 1, 'starred' => 0, 'least_recent' => 50],
            array_column($after_switch['goals'], 'count', 'reason'));
        $events = $this->study(array_fill_keys(range(1, 179), 101));
        $finished = $plan();
        $this->assertNull($finished['activity']);
        $this->assertSame([0, 0, 0, 0, 0], array_column($finished['goals'], 'count'));
        $this->assertSame(['due' => 172, 'working' => 78, 'hard' => 1, 'starred' => 65, 'least_recent' => 100],
            array_column($finished['goals'], 'done', 'reason'));
        $this->assertSame($snapshot, get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true));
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
