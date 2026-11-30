<?php
declare(strict_types=1);

final class CalendarReviewTest extends LL_Tools_TestCase
{
    public function test_every_study_hour_on_a_site_date_has_the_same_review_midnight(): void
    {
        update_option('timezone_string', 'America/New_York');
        // All timestamps below are UTC, as stored in word progress.
        foreach ([
            ['2026-03-07 05:05:00', '2026-03-08 04:50:00', 2, '2026-03-09 04:00:00'], // Spring forward.
            ['2026-11-01 04:05:00', '2026-11-02 04:50:00', 1, '2026-11-02 05:00:00'], // Fall back.
        ] as [$early, $late, $days, $midnight]) {
            $boundary = strtotime($midnight . ' UTC');
            foreach ([$early, $late] as $last) {
                $row = ['last_seen_at' => $last];
                $this->assertSame($boundary, ll_tools_context_review_deadline($last, $days));
                $this->assertFalse(ll_tools_context_review_word_due($row, $days, $boundary - 1));
                $this->assertTrue(ll_tools_context_review_word_due($row, $days, $boundary));
                $this->assertTrue(ll_tools_context_review_word_due($row, $days, $boundary + 12 * HOUR_IN_SECONDS));
                $this->assertFalse(ll_tools_context_review_word_due(['last_seen_at' => $midnight], $days, $boundary + 12 * HOUR_IN_SECONDS));
            }
        }
    }

    public function test_warm_review_decisions_reuse_the_site_day_and_follow_live_progress_and_intervals(): void
    {
        update_option('timezone_string', 'America/New_York');
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = strtotime('2026-11-02 05:05:00 UTC');
        $rows = [
            11 => ['last_seen_at' => '2026-11-02 04:55:00'],
            12 => ['last_seen_at' => '2026-10-01 22:00:00', 'context_reviewed_at' => '2026-11-02 05:01:00'],
            13 => ['last_seen_at' => '2026-11-01 18:00:00'],
        ];
        $days = [];
        $due = static function (int $time) use ($uid, $ws, &$rows, &$days): array {
            return array_keys(ll_tools_context_review_daily_flags($uid, $ws, 'course', $rows, 1, $time, $days));
        };
        $writes = 0;
        $hook = 'set_transient_ll_review_day_' . md5($uid . ':' . $ws . ':course');
        $watch = static function () use (&$writes): void { ++$writes; };
        add_action($hook, $watch);
        try {
            $this->assertSame([11, 13], $due($now));
            $this->assertSame(1, $writes, 'Persist the batched decisions once.');
            $this->assertSame([11, 13], $due($now + 12 * HOUR_IN_SECONDS));
            $this->assertSame(1, $writes, 'An unchanged snapshot later on the same site date reuses the batch.');

            $rows[13]['last_seen_at'] = '2026-11-02 05:02:00';
            $this->assertSame([11], $due($now));
            $rows[11]['review_in_context'] = true;
            $this->assertSame([], $due($now));
            unset($rows[11]['review_in_context']);
            $days[11] = 2;
            $this->assertSame([], $due($now));
            $days[11] = 1;
            $this->assertSame([11], $due($now));

            update_option('timezone_string', 'UTC'); // Still Nov 2, but 04:55 UTC was today in this zone.
            $this->assertSame([], $due($now));
            $this->assertSame([], $due(strtotime('2026-11-02 23:59:59 UTC')));
            $this->assertSame([11, 12, 13], $due(strtotime('2026-11-03 00:00:00 UTC')));
        } finally {
            remove_action($hook, $watch);
        }
    }

    public function test_two_midnights_on_the_same_date_start_the_review_day_at_the_first_midnight(): void
    {
        update_option('timezone_string', 'America/Havana');
        $first = strtotime('2026-11-01 04:00:00 UTC');
        $row = ['last_seen_at' => '2026-01-01 16:00:00'];
        $this->assertSame($first, ll_tools_context_review_deadline($row['last_seen_at'], 304));
        $this->assertFalse(ll_tools_context_review_word_due($row, 304, $first - 1));
        foreach ([$first, $first + 30 * MINUTE_IN_SECONDS, $first + HOUR_IN_SECONDS] as $now) {
            $this->assertTrue(ll_tools_context_review_word_due($row, 304, $now));
            $this->assertSame($first, ll_tools_wordset_level_day_start($now)->getTimestamp());
        }
    }

    public function test_study_credit_and_layout_reset_at_the_next_midnight_after_a_site_date_started_at_one_am(): void
    {
        global $wpdb;
        update_option('timezone_string', 'America/Santiago');
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = strtotime('2024-09-08 12:00:00 UTC');
        $start = ll_tools_wordset_level_day_start($now);
        $this->assertSame('01:00:00', $start->format('H:i:s'));
        $next = strtotime('2024-09-09 03:00:00 UTC');
        foreach ([71 => $next - 1, 72 => $next] as $word => $timestamp) {
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
                'user_id' => $uid, 'wordset_id' => $ws, 'word_id' => $word, 'event_uuid' => wp_generate_uuid4(),
                'event_type' => 'word_exposure', 'mode' => 'practice', 'created_at' => gmdate('Y-m-d H:i:s', $timestamp),
            ]));
        }
        $this->assertSame([71], array_keys(ll_tools_wordset_level_daily_study($uid, $ws, $start)['studied']));
        $this->assertSame([72], array_keys(ll_tools_wordset_level_daily_study($uid, $ws, ll_tools_wordset_level_day_start($next))['studied']));
        $_COOKIE['calendar_test_daily'] = '2024-09-08|0|due:1:1';
        try {
            $hint = ll_tools_wordset_level_daily_layout('calendar_test', '2024-09-08', $now);
            $this->assertSame($next - $now, $hint['resetIn']);
        } finally {
            unset($_COOKIE['calendar_test_daily']);
        }
    }

    public function test_success_on_a_richer_word_expires_at_the_base_words_review_midnight_and_renews_it_today(): void
    {
        global $wpdb;
        update_option('timezone_string', 'America/New_York');
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $base = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        $source = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        update_option('ll_tools_context_review_' . $ws, wp_json_encode([[$source, $base]]), false);
        $rows = [
            $source => ['total_coverage' => 3, 'last_seen_at' => '2026-10-31 12:00:00'],
            $base => ['total_coverage' => 10, 'mastery_unlocked' => 1, 'last_seen_at' => '2026-08-01 12:00:00'],
        ];
        $older = '2026-11-02 04:55:00'; // 23:55 on Nov 1. The base's one-day interval ends five minutes later.
        $newer = '2026-11-02 05:10:00';
        foreach ([$older, $newer] as $success) {
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
                'user_id' => $uid, 'wordset_id' => $ws, 'word_id' => $source, 'event_uuid' => wp_generate_uuid4(),
                'event_type' => 'word_outcome', 'mode' => 'practice', 'is_correct' => 1, 'created_at' => $success,
            ]));
        }
        foreach ([
            ['2026-11-02 04:59:59', $older, false],
            ['2026-11-02 05:00:00', $older, true],
            [$newer, $newer, false],
            ['2026-11-03 04:59:59', $newer, false],
            ['2026-11-03 05:00:00', $newer, true],
        ] as [$time, $last, $due]) {
            $now = strtotime($time . ' UTC');
            $projection = $rows;
            ll_tools_context_review_mark_rows($uid, $ws, $projection, [$source, $base], 30, $now, $complete, [$base => 1]);
            $this->assertTrue($complete);
            $this->assertSame($last, $projection[$base]['context_reviewed_at']);
            $this->assertSame(!$due, !empty($projection[$base]['review_in_context']), $time);
            $this->assertSame($due, ll_tools_context_review_word_due($projection[$base], 1, $now), $time);
        }
    }
}
