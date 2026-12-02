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

    public function test_daily_gender_goal_freezes_one_curriculum_level_and_one_stage_batch_until_finished(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $levels = [1 => [], 2 => []];
        foreach (range(300, 320) as $id) { $levels[1][$id] = $this->gender_word($id, 10, 2); }
        foreach (range(100, 125) as $id) { $levels[2][$id] = $this->gender_word($id, 20, 2); }
        $levels[1][101] = $this->gender_word(101, 10, 2); // Shared noun with a different owner on each level.
        $levels[2][100]['date'] = '2025-12-30 12:00:00';
        $levels[2][102] = $this->gender_word(102, 21, 3);
        $levels[1][99] = $this->gender_word(99, 10, 3, true);
        $levels[1][99]['date'] = '2025-01-01 12:00:00'; // Already established, despite the older date.
        $answered = [];
        $plan = static function () use ($uid, $ws, $now, &$levels, &$answered) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], $now, $levels,
                ['outcomes' => [], 'studied' => $answered, 'gender_outcomes' => $answered], 'gender');
        };

        $ids = [100, 101, ...range(103, 115)];
        $initial = $plan();
        $this->assertSame($ids, $initial['activity']['session_word_ids']);
        $this->assertSame([20], $initial['activity']['category_ids']);
        $this->assertCount(1, $initial['activity']['bounded']['chunks']);
        $this->assertSame($ids, $initial['activity']['bounded']['chunks'][0]['word_ids']);
        $this->assertSame(2, $initial['activity']['bounded']['chunks'][0]['details']['gender_level']);
        $item = get_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), true)['goals'][$ws]['items']['gender'];
        $this->assertSame(2, $item['level']);
        $this->assertEqualsCanonicalizing($ids, $item['ids']);

        $answered = [100 => 1, 103 => 2, 300 => 3];
        $levels[1][300]['date'] = '2024-01-01 12:00:00';
        $resumed = $plan();
        $this->assertSame([['reason' => 'gender', 'mode' => 'gender', 'target' => 15, 'done' => 2, 'count' => 13]],
            $resumed['goals']);
        $this->assertSame([101, ...range(104, 115)], $resumed['activity']['session_word_ids']);
        $this->assertSame([20], $resumed['activity']['category_ids']);

        unset($levels[2][101]); // It is still visible elsewhere, but can no longer be launched in this level.
        $levels[2][110]['gender_level'] = 1; // A miss in another activity changed this word's current stage.
        $remaining = [...range(104, 109), ...range(111, 115)];
        $trimmed = $plan();
        $this->assertSame([['reason' => 'gender', 'mode' => 'gender', 'target' => 13, 'done' => 2, 'count' => 11]],
            $trimmed['goals']);
        $this->assertSame($remaining, $trimmed['activity']['session_word_ids']);
        $this->assertSame([$remaining], array_column($trimmed['activity']['bounded']['chunks'], 'word_ids'));

        $levels[2][101] = $this->gender_word(101, 20, 2);
        $levels[2][110]['gender_level'] = 2;
        $this->assertSame($remaining, $plan()['activity']['session_word_ids']);
        $answered += array_fill_keys($remaining, 4);
        $finished = $plan();
        $this->assertNull($finished['activity']);
        $this->assertSame(['reason' => 'gender', 'count' => 13], $finished['completed']);
    }

    public function test_daily_gender_goal_honors_category_and_intro_limits_even_with_more_lessons_available(): void {
        $uid = self::factory()->user->create();
        foreach ([1 => 10, 2 => 8, 3 => 8] as $stage => $target) {
            $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
            $words = [];
            foreach (range(1, 18) as $id) {
                $words[$id] = $this->gender_word($id, $stage === 1 ? 10 : $id, $stage);
            }
            $goal = ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], time(), [4 => $words],
                ['outcomes' => [], 'studied' => [], 'gender_outcomes' => []], 'gender');
            $this->assertSame($target, $goal['count']);
            $this->assertSame(range(1, $target), $goal['activity']['session_word_ids']);
            $this->assertCount(1, $goal['activity']['bounded']['chunks']);
            $this->assertSame($stage, $goal['activity']['bounded']['chunks'][0]['details']['gender_level']);
        }
    }

    public function test_an_open_cross_level_board_keeps_earned_credit_and_finishes_after_one_remaining_gender_batch(): void {
        $uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $key = ll_tools_wordset_level_daily_meta_key();
        $day = ll_tools_wordset_level_day_start($now)->format('Y-m-d');
        $ids = range(1, 60);
        update_user_meta($uid, $key, ['day' => $day, 'goals' => [$ws => ['items' => [
            'gender' => ['target' => 50, 'ids' => $ids],
        ]]]]);
        $levels = [];
        foreach ($ids as $id) {
            $level = $id <= 25 ? 1 : 2;
            $levels[$level][$id] = $this->gender_word($id, $level * 10, 2);
        }
        $levels[2][27]['date'] = '2024-01-01 12:00:00';
        $levels[1][61] = $this->gender_word(61, 10, 1);
        $levels[1][61]['date'] = '2023-01-01 12:00:00'; // Eligible now, but never part of the old board.
        $answered = [1 => 1, 26 => 2];
        $resume = static function () use ($uid, $ws, $now, $levels, &$answered) {
            return ll_tools_wordset_level_daily_plan($uid, $ws, [], [], [], $now, $levels,
                ['outcomes' => [], 'studied' => $answered, 'gender_outcomes' => $answered], 'gender');
        };
        $migrated = $resume();
        $this->assertSame([['reason' => 'gender', 'mode' => 'gender', 'target' => 17, 'done' => 2, 'count' => 15]],
            $migrated['goals']);
        $this->assertSame(range(27, 41), $migrated['activity']['session_word_ids']);
        $this->assertCount(1, $migrated['activity']['bounded']['chunks']);
        $item = get_user_meta($uid, $key, true)['goals'][$ws]['items']['gender'];
        $this->assertSame(2, $item['level']);
        $this->assertEqualsCanonicalizing([1, 26, ...range(27, 41)], $item['ids']);

        $answered += array_fill_keys([2, ...range(27, 41)], 3);
        $finished = $resume();
        $this->assertSame(['reason' => 'gender', 'count' => 17], $finished['completed']);
        $this->assertNull($finished['activity']);
    }

    public function test_a_saved_practice_goal_rotates_into_gender_and_credits_only_new_correct_gender_answers(): void {
        global $wpdb;
        $now = time();
        $user = self::factory()->user->create();
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $days = [1 => 30];
        $gender = [1 => [1 => $this->gender_word(1, 9, 2), 2 => $this->gender_word(2, 9, 2)]];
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
        $this->assertSame(['reason' => 'gender', 'count' => 2], $plan()['completed']);
        $this->assertNull($plan()['activity'], 'A completed day never queues another round.');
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
        $this->assertSame(['one', 'two'], array_keys(array_intersect($words, $launch['session_word_ids'])));
        $this->assertSame([['reason' => 'gender', 'mode' => 'gender', 'target' => 2, 'done' => 0, 'count' => 2]], $summary['review']['goals']);
        $this->assertSame([$categories['visible']], $launch['category_ids']);
        $this->assertSame(['gender_level' => 2, 'gender_auto_continue' => true], $launch['bounded']['chunks'][0]['details']);
        update_term_meta($ws, 'll_wordset_has_gender', 0);
        $this->assertNull(ll_tools_wordset_level_overall_review($ws, $user, $scope, [1 => 30], time(), true)['activity']);
    }
}
