<?php
declare(strict_types=1);

final class WordsetDailyGenderTest extends LL_Tools_TestCase
{
    private function gender_word(int $id, int $category, int $stage, bool $established = false): array {
        return ['id' => $id, 'category_id' => $category, 'gender_level' => $stage, 'established' => $established,
            'date' => '2026-01-01 12:00:00'];
    }

    public function test_gender_goal_sizes_chunks_and_chooses_the_learners_stage(): void {
        $pool = [1 => $this->gender_word(1, 9, 3, true)];
        foreach (range(2, 78) as $id) { $pool[$id] = $this->gender_word($id, 9, 2); }
        $plan = ll_tools_wordset_level_gender_activity(0, $pool);
        $this->assertSame('gender', $plan['mode']);
        $this->assertSame(range(2, 51), $plan['session_word_ids']);
        $this->assertSame([15, 15, 15, 5], array_map('count', array_column($plan['bounded']['chunks'], 'word_ids')));
        foreach ($plan['bounded']['chunks'] as $chunk) {
            $this->assertSame(['gender_level' => 2, 'gender_auto_continue' => true], $chunk['details']);
        }
        $established = ll_tools_wordset_level_gender_activity(0, [1 => $pool[1]]);
        $this->assertSame([1], $established['session_word_ids']);
        $this->assertSame(3, $established['bounded']['chunks'][0]['details']['gender_level']);

        foreach (range(1, 20) as $id) { $pool[$id] = $this->gender_word($id, $id, 1); }
        $first = ll_tools_wordset_level_gender_activity(0, $pool);
        $this->assertSame(range(1, 8), $first['category_ids']);
        $this->assertSame(range(1, 8), $first['session_word_ids']);
        $this->assertCount(1, $first['bounded']['chunks']);
        $this->assertSame(['gender_level' => 1, 'gender_auto_continue' => false], $first['bounded']['chunks'][0]['details']);
        foreach (range(1, 20) as $id) { $pool[$id]['category_id'] = 7; }
        $this->assertSame(range(1, 10), ll_tools_wordset_level_gender_activity(0, $pool)['session_word_ids']);
    }

    public function test_daily_gender_goal_freezes_one_difficulty_batch_while_drawing_from_multiple_lessons(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $pool = [];
        foreach (range(100, 125) as $id) { $pool[$id] = $this->gender_word($id, $id % 2 ? 10 : 20, 2); }
        $pool[100]['date'] = '2025-12-30 12:00:00';
        $pool[102]['gender_level'] = 3;
        $pool[99] = $this->gender_word(99, 10, 3, true);
        $pool[99]['date'] = '2025-01-01 12:00:00'; // Already established, despite the older date.
        $answered = [];
        $plan = static function () use ($uid, $ws, $now, &$pool, &$answered) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], $now, $pool,
                ['outcomes' => [], 'studied' => $answered, 'gender_outcomes' => $answered], 'gender');
        };

        $ids = [100, 101, ...range(103, 115)];
        $initial = $plan();
        $this->assertSame($ids, $initial['activity']['session_word_ids']);
        $this->assertEqualsCanonicalizing([10, 20], $initial['activity']['category_ids']);
        $this->assertCount(1, $initial['activity']['bounded']['chunks']);
        $this->assertSame($ids, $initial['activity']['bounded']['chunks'][0]['word_ids']);
        $this->assertSame(2, $initial['activity']['bounded']['chunks'][0]['details']['gender_level']);
        $item = get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true)['goals'][$ws]['items']['gender'];
        $this->assertSame(2, $item['stage']);
        $this->assertArrayNotHasKey('level', $item);
        $this->assertEqualsCanonicalizing($ids, $item['ids']);

        $answered = [100 => 1, 103 => 2, 102 => 3];
        $pool[102]['date'] = '2024-01-01 12:00:00';
        $resumed = $plan();
        $this->assertSame([['reason' => 'gender', 'mode' => 'gender', 'target' => 15, 'done' => 2, 'count' => 13]],
            $resumed['goals']);
        $this->assertSame([101, ...range(104, 115)], $resumed['activity']['session_word_ids']);
        $this->assertEqualsCanonicalizing([10, 20], $resumed['activity']['category_ids']);

        unset($pool[101]); // Its lesson is no longer visible.
        $pool[110]['gender_level'] = 1; // A miss elsewhere changed its difficulty.
        $pool[110]['date'] = '2023-01-01 12:00:00'; // It would outrank all remaining words if the difficulty were reselected.
        $remaining = [...range(104, 109), ...range(111, 115)];
        $trimmed = $plan();
        $this->assertSame([['reason' => 'gender', 'mode' => 'gender', 'target' => 13, 'done' => 2, 'count' => 11]],
            $trimmed['goals']);
        $this->assertSame($remaining, $trimmed['activity']['session_word_ids']);
        $this->assertSame([$remaining], array_column($trimmed['activity']['bounded']['chunks'], 'word_ids'));

        $pool[101] = $this->gender_word(101, 10, 2);
        $pool[110]['gender_level'] = 2;
        $this->assertSame($remaining, $plan()['activity']['session_word_ids']);
        $answered += array_fill_keys($remaining, 4);
        $finished = $plan();
        $this->assertNull($finished['activity']);
        $this->assertSame(['reason' => 'gender', 'count' => 13], $finished['completed']);
    }

    public function test_daily_gender_goal_honors_category_and_intro_limits_even_with_more_lessons_available(): void {
        $uid = self::factory()->user->create();
        foreach ([[1, 1, 10], [1, 18, 8], [2, 2, 15], [2, 18, 8], [3, 2, 15], [3, 18, 8]] as [$stage, $categories, $target]) {
            $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
            $words = [];
            foreach (range(1, 18) as $id) {
                $words[$id] = $this->gender_word($id, 1 + ($id - 1) % $categories, $stage);
            }
            $goal = ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], time(), $words,
                ['outcomes' => [], 'studied' => [], 'gender_outcomes' => []], 'gender');
            $this->assertSame($target, $goal['count']);
            $this->assertSame(range(1, $target), $goal['activity']['session_word_ids']);
            $this->assertCount(1, $goal['activity']['bounded']['chunks']);
            $this->assertSame($stage, $goal['activity']['bounded']['chunks'][0]['details']['gender_level']);
        }
    }

    public function test_a_legacy_mixed_difficulty_board_keeps_earned_credit_and_finishes_after_one_remaining_gender_batch(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $key = ll_tools_wordset_level_daily_meta_key();
        $day = ll_tools_wordset_level_day_start($now)->format('Y-m-d');
        $ids = range(1, 60);
        update_user_meta($uid, $key, ['day' => $day, 'goals' => [$ws => ['items' => [
            'gender' => ['target' => 50, 'ids' => $ids],
        ]]]]);
        $pool = [];
        foreach ($ids as $id) {
            $pool[$id] = $this->gender_word($id, $id % 2 ? 10 : 20, $id <= 25 ? 1 : 2);
        }
        $pool[27]['date'] = '2024-01-01 12:00:00';
        $pool[61] = $this->gender_word(61, 10, 1);
        $pool[61]['date'] = '2023-01-01 12:00:00'; // Eligible now, but never part of the old board.
        $answered = [1 => 1, 26 => 2];
        $resume = static function () use ($uid, $ws, $now, $pool, &$answered) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], $now, $pool,
                ['outcomes' => [], 'studied' => $answered, 'gender_outcomes' => $answered], 'gender');
        };
        $migrated = $resume();
        $this->assertSame([['reason' => 'gender', 'mode' => 'gender', 'target' => 17, 'done' => 2, 'count' => 15]],
            $migrated['goals']);
        $this->assertSame(range(27, 41), $migrated['activity']['session_word_ids']);
        $this->assertCount(1, $migrated['activity']['bounded']['chunks']);
        $item = get_user_meta($uid, $key, true)['goals'][$ws]['items']['gender'];
        $this->assertSame(2, $item['stage']);
        $this->assertArrayNotHasKey('level', $item);
        $this->assertEqualsCanonicalizing([1, 26, ...range(27, 41)], $item['ids']);

        $answered += array_fill_keys([2, ...range(27, 41)], 3);
        $finished = $resume();
        $this->assertSame(['reason' => 'gender', 'count' => 17], $finished['completed']);
        $this->assertNull($finished['activity']);
    }

    public function test_a_curriculum_restricted_saved_goal_reopens_the_course_pool_without_growing_the_goal(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $key = ll_tools_wordset_level_daily_meta_key();
        $day = ll_tools_wordset_level_day_start($now)->format('Y-m-d');
        update_user_meta($uid, $key, ['day' => $day, 'goals' => [$ws => ['items' => [
            'gender' => ['target' => 6, 'ids' => range(101, 106), 'level' => 3],
        ]]]]);
        $pool = [];
        foreach (range(101, 106) as $id) { $pool[$id] = $this->gender_word($id, 30, 1); }
        foreach (range(1, 19) as $id) {
            $pool[$id] = $this->gender_word($id, $id % 2 ? 10 : 20, 3);
        }
        $answered = [101 => 1, 102 => 2, 1 => 3]; // Word 1 was studied outside the old goal.
        $plan = static function () use ($uid, $ws, $now, $pool, &$answered) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], $now, $pool,
                ['outcomes' => [], 'studied' => $answered, 'gender_outcomes' => $answered], 'gender');
        };
        $result = $plan();
        $this->assertSame([['reason' => 'gender', 'mode' => 'gender', 'target' => 6, 'done' => 2, 'count' => 4]],
            $result['goals']);
        $this->assertSame([[2, 3, 4, 5]], array_column($result['activity']['bounded']['chunks'], 'word_ids'));
        $this->assertEqualsCanonicalizing([10, 20], $result['activity']['category_ids']);
        $this->assertSame(3, $result['activity']['bounded']['chunks'][0]['details']['gender_level']);
        $item = get_user_meta($uid, $key, true)['goals'][$ws]['items']['gender'];
        $this->assertArrayNotHasKey('level', $item);
        $this->assertSame(3, $item['stage']);
        $this->assertEqualsCanonicalizing([101, 102, 2, 3, 4, 5], $item['ids']);
        $answered += array_fill_keys(range(2, 5), 4);
        $finished = $plan();
        $this->assertSame(['reason' => 'gender', 'count' => 6], $finished['completed']);
        $this->assertNull($finished['activity']);
    }

    public function test_a_saved_practice_goal_rotates_into_gender_and_credits_only_new_correct_gender_answers(): void {
        global $wpdb;
        $now = time();
        $user = self::factory()->user->create();
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $days = [1 => 30];
        $gender = [1 => $this->gender_word(1, 9, 2), 2 => $this->gender_word(2, 9, 2)];
        $day = ll_tools_wordset_level_day_start($now);
        $key = ll_tools_wordset_level_daily_meta_key();
        $saved = ['day' => $day->format('Y-m-d'), 'goals' => [$wordset => [
            'reason' => 'starred', 'word_ids' => [99], 'after_id' => 0, 'policy' => hash('sha256', wp_json_encode($days))]]];
        update_user_meta($user, $key, $saved);
        $record = function ($word, $cid, $mode, $type, $correct, $payload = []) use ($wpdb, $now, $wordset, $user) {
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
                'user_id' => $user, 'wordset_id' => $wordset, 'category_id' => $cid, 'word_id' => $word, 'mode' => $mode,
                'event_type' => $type, 'is_correct' => $correct, 'event_uuid' => wp_generate_uuid4(),
                'created_at' => gmdate('Y-m-d H:i:s', $now), 'payload_json' => wp_json_encode($payload)]));
            return (int) $wpdb->insert_id;
        };
        $record(1, 9, 'gender', 'word_outcome', 1);
        $record(2, 10, 'practice', 'word_outcome', 1, ['game_slug' => 'pictures']);
        $record(99, 11, 'practice', 'word_outcome', 1);
        $plan = static fn() => ll_tools_wordset_level_daily_plan($user, $wordset, [], [], [], $now, $gender);
        $preview = $plan();
        $this->assertSame('gender', $preview['reason']);
        $this->assertSame(['reason' => 'starred', 'count' => 1], $preview['completed']);
        $this->assertSame([2], $plan()['activity']['session_word_ids'], 'Credit the earlier Gender answer, including one recorded before first viewing the board.');
        $goal = get_user_meta($user, $key, true)['goals'][$wordset];
        $this->assertSame(2, $goal['items']['gender']['target']);
        $record(2, 9, 'gender', 'word_exposure', null);
        $record(2, 9, 'gender', 'word_outcome', 0);
        $record(3, 12, 'practice', 'word_outcome', 0, ['game_slug' => 'pictures']);
        $record(4, 14, 'practice', 'word_exposure', null, ['game_slug' => 'pictures']);
        $practice_two = $record(2, 13, 'practice', 'word_outcome', 1);
        $this->assertSame(1, $plan()['count']);
        $record(1, 9, 'gender', 'word_outcome', 1);
        $correct_one = $record(1, 9, 'gender', 'word_outcome', 1);
        $this->assertSame([2], $plan()['activity']['session_word_ids']);
        $this->assertSame($goal, get_user_meta($user, $key, true)['goals'][$wordset]);
        $events = ll_tools_wordset_level_daily_study($user, $wordset, $day);
        $this->assertSame([9 => true], $events['gender_categories']);
        $this->assertArrayHasKey(3, $events['studied']);
        $this->assertArrayNotHasKey(3, $events['outcomes'], 'A wrong game answer is study but does not complete a Practice target.');
        $this->assertSame([1 => $correct_one], $events['gender_outcomes']);
        $this->assertSame($practice_two, $events['outcomes'][2]);
        $record(2, 9, 'gender', 'word_outcome', 1);
        $this->assertSame(['gender' => 2, 'starred' => 1], array_column($plan()['goals'], 'done', 'reason'));
        $this->assertNull($plan()['activity'], 'A completed day never queues another round.');
    }

    public function test_gender_precedes_and_credits_overlapping_vocabulary_goals_on_an_existing_board(): void {
        global $wpdb;
        $now = time();
        $uid = self::factory()->user->create();
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $record = function (int $id, string $mode, ?int $correct, string $type = 'word_outcome') use ($wpdb, $now, $uid, $wordset): int {
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['events'], [
                'user_id' => $uid, 'wordset_id' => $wordset, 'category_id' => 9, 'word_id' => $id, 'mode' => $mode,
                'event_type' => $type, 'is_correct' => $correct, 'event_uuid' => wp_generate_uuid4(),
                'created_at' => gmdate('Y-m-d H:i:s', $now),
            ]));
            return (int) $wpdb->insert_id;
        };
        $record(1, 'practice', 1);
        $after = $record(2, 'gender', 1);
        $make_item = static fn(array $ids): array => ['target' => count($ids), 'ids' => $ids, 'after_id' => $after];
        $saved = ['day' => ll_tools_wordset_level_day_start($now)->format('Y-m-d'), 'goals' => [$wordset => [
            'learned_due_count' => 2,
            'items' => [
                'due' => $make_item([1, 3]), 'working' => $make_item([1, 2, 3]), 'hard' => $make_item([1, 3, 4]),
                'starred' => $make_item([1, 2, 3, 4, 5]), 'gender' => $make_item([1, 2, 3, 4, 5]) + ['stage' => 2],
                'least_recent' => $make_item([2, 4, 5]) + ['focus' => 'mastered'],
            ],
        ]]];
        $key = ll_tools_wordset_level_daily_meta_key();
        update_user_meta($uid, $key, $saved);
        $eligible = $gender = [];
        foreach (range(1, 5) as $id) {
            $gender[$id] = $this->gender_word($id, 9, 2);
            $eligible[$id] = ['id' => $id, 'category_id' => 9, 'date' => '2026-01-01 12:00:00', 'days' => 30,
                'due' => in_array($id, [1, 3], true)];
        }
        $progress = array_fill_keys([1, 2, 3], ['total_coverage' => 1])
            + array_fill_keys([4, 5], ['total_coverage' => 20, 'mastery_unlocked' => true]);
        $starred = array_fill_keys(range(1, 5), true);
        $plan = static fn(string $reason = '') => ll_tools_wordset_level_daily_plan($uid, $wordset, $eligible,
            $progress, $starred, $now, $gender, reason: $reason, allow_board_creation: false);

        $record(2, 'practice', 1);
        $record(1, 'gender', 1);
        $record(4, 'gender', 1);
        $record(1, 'gender', 1);
        $record(3, 'gender', 0);
        $record(5, 'gender', null, 'word_exposure');

        $result = $plan();
        $this->assertIsArray($result);
        $this->assertSame('gender', $result['reason']);
        $this->assertSame(['gender' => 2, 'due' => 1, 'working' => 2, 'hard' => 2, 'starred' => 3, 'least_recent' => 2],
            array_column($result['goals'], 'done', 'reason'));
        $this->assertEqualsCanonicalizing([2, 3, 5], $result['activity']['session_word_ids']);
        $this->assertSame([3], $plan('due')['activity']['session_word_ids']);
        $this->assertSame([3], $plan('working')['activity']['session_word_ids']);
        $this->assertSame([5], $plan('least_recent')['activity']['session_word_ids']);
        $this->assertSame($saved, get_user_meta($uid, $key, true));
    }

    public function test_daily_gender_launch_includes_only_familiar_playable_visible_nouns_when_practice_is_disabled(): void {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($ws, 'll_wordset_has_gender', 1);
        update_term_meta($ws, 'll_wordset_gender_options', ['Masculine', 'Feminine']);
        $categories = [];
        foreach (['visible', 'hidden', 'disabled', 'another level'] as $name) {
            $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
            $categories[$name] = $cid;
            ll_tools_set_category_wordset_owner($cid, $ws);
            update_term_meta($cid, 'll_quiz_prompt_type', 'audio');
            update_term_meta($cid, 'll_quiz_option_type', 'text_title');
        }
        update_user_meta($user, LL_TOOLS_USER_GOALS_META, ['ignored_category_ids' => [$categories['hidden']]]);
        $noun = term_exists('noun', 'part_of_speech') ?: wp_insert_term('Noun', 'part_of_speech', ['slug' => 'noun']);
        $words = $members = [];
        $recent = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        foreach (['one', 'two', 'unknown', 'verb', 'invalid gender', 'missing audio', 'hidden', 'disabled', 'indirect', 'another level'] as $case) {
            $cid = $categories[$case] ?? $categories['visible'];
            $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => $case]);
            $words[$case] = $word;
            wp_set_post_terms($word, [$ws], 'wordset');
            wp_set_post_terms($word, [$cid], 'word-category');
            update_post_meta($word, 'word_translation', 'Meaning of ' . $case);
            if ($case !== 'verb') { wp_set_post_terms($word, [(int) $noun['term_id']], 'part_of_speech'); }
            $gender = ['invalid gender' => 'Unknown', 'one' => 'female'][$case] ?? 'Feminine';
            update_post_meta($word, 'll_grammatical_gender', $gender);
            if ($case !== 'missing audio') {
                $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
                update_post_meta($audio, 'audio_file_path', '/wp-content/uploads/gender-' . $word . '.mp3');
            }
            $members[$cid][$word] = $case === 'indirect' ? 1 : (1 | LL_TOOLS_LEVEL_MEMBER_DIRECT);
            if ($case === 'unknown') { continue; }
            $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['words'], [
                'user_id' => $user, 'wordset_id' => $ws, 'category_id' => $cid, 'word_id' => $word,
                'total_coverage' => $case === 'two' ? 0 : 4, 'gender_level' => 2, 'gender_seen_total' => 2,
                'first_seen_at' => $recent, 'last_seen_at' => $recent, 'updated_at' => $recent, 'gender_last_seen_at' => $recent]));
        }
        $this->completeLlToolsSimulatedRequest();
        $scope = [];
        foreach ($categories as $name => $cid) {
            set_transient(ll_tools_wordset_level_member_key($ws, $cid), $members[$cid], HOUR_IN_SECONDS);
            $scope[$name === 'another level' ? 2 : 1][] = ['id' => $cid, 'gender_supported' => $name !== 'disabled',
                'practice_supported' => false, 'learning_supported' => false];
        }
        $token = ll_tools_wordset_page_store_category_search_payload(['user_id' => $user, 'wordset_id' => $ws,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($ws, $user),
            'level_policy' => ll_tools_wordset_level_policy_signature($ws), 'level_scope' => $scope]);
        $request = ['wordset_id' => $ws, 'token' => $token];
        $summary = ll_tools_wordset_level_request($user, $request + ['operation' => 'summary']);
        $this->assertIsArray($summary);
        $launch = ll_tools_wordset_level_request($user, $request + ['operation' => 'launch', 'launch_mode' => 'review', 'level' => 0]);
        $this->assertIsArray($launch);
        $this->assertSame('gender', $launch['mode']);
        $this->assertSame('gender', $launch['reason']);
        $this->assertSame(['one', 'two', 'another level'], array_keys(array_intersect($words, $launch['session_word_ids'])));
        $this->assertSame([['reason' => 'gender', 'mode' => 'gender', 'target' => 3, 'done' => 0, 'count' => 3]], $summary['review']['goals']);
        $this->assertEqualsCanonicalizing([$categories['visible'], $categories['another level']], $launch['category_ids']);
        $this->assertCount(1, $launch['bounded']['chunks']);
        $this->assertSame(['gender_level' => 2, 'gender_auto_continue' => true], $launch['bounded']['chunks'][0]['details']);
        update_term_meta($ws, 'll_wordset_has_gender', 0);
        $this->assertNull(ll_tools_wordset_level_overall_review($ws, $user, $scope, [1 => 30], time(), true)['activity']);
    }
}
