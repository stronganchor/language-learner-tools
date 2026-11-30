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
        $gender_before_launch = $record(1, 9, 'gender', 'word_outcome', 1);
        $record(2, 10, 'practice', 'word_outcome', 1, ['game_slug' => 'pictures']);
        $record(99, 11, 'practice', 'word_outcome', 1);
        $plan = static fn($start = false) => ll_tools_wordset_level_daily_plan($user, $wordset, [], [], [], $days,
            $now, $start, null, null, null, $gender);
        $preview = $plan();
        $this->assertSame('gender', $preview['reason']);
        $this->assertSame(['reason' => 'starred', 'count' => 1], $preview['completed']);
        $this->assertSame($saved, get_user_meta($user, $key, true));
        $this->assertSame([1, 2], $plan(true)['activity']['session_word_ids']);
        $goal = get_user_meta($user, $key, true)['goals'][$wordset];
        $this->assertSame($gender_before_launch, $goal['after_id']);
        $record(2, 9, 'gender', 'word_exposure', null);
        $record(2, 9, 'gender', 'word_outcome', 0);
        $record(3, 12, 'practice', 'word_outcome', 0, ['game_slug' => 'pictures']);
        $record(4, 14, 'practice', 'word_exposure', null, ['game_slug' => 'pictures']);
        $practice_two = $record(2, 13, 'practice', 'word_outcome', 1);
        $this->assertSame(2, $plan()['count']);
        $record(1, 9, 'gender', 'word_outcome', 1);
        $correct_one = $record(1, 9, 'gender', 'word_outcome', 1);
        $this->assertSame([2], $plan(true)['activity']['session_word_ids']);
        $this->assertSame($goal, get_user_meta($user, $key, true)['goals'][$wordset]);
        $events = ll_tools_wordset_level_daily_study($user, $wordset, $day);
        $this->assertSame([9 => true], $events['gender_categories']);
        $this->assertEquals([10 => true, 12 => true], $events['game_categories']);
        $this->assertArrayNotHasKey(3, $events['outcomes'], 'A wrong game answer rotates its level without completing a Practice target.');
        $this->assertSame([1 => $correct_one], $events['gender_outcomes']);
        $this->assertSame($practice_two, $events['outcomes'][2]);
        $record(2, 9, 'gender', 'word_outcome', 1);
        $this->assertSame(['reason' => 'gender', 'count' => 2], $plan(true)['completed']);
        $this->assertSame(2, $plan()['count'], 'A fresh watermark permits another round once all cohorts are exhausted.');
    }

    public function test_daily_gender_launch_includes_only_familiar_playable_visible_nouns_when_practice_is_disabled(): void {
        global $wpdb;
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($ws, 'll_wordset_has_gender', 1);
        update_term_meta($ws, 'll_wordset_gender_options', ['Masculine', 'Feminine']);
        $categories = [];
        foreach (['visible', 'hidden', 'disabled'] as $name) {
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
        foreach (['one', 'two', 'unknown', 'verb', 'invalid gender', 'missing audio', 'hidden', 'disabled', 'indirect'] as $case) {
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
            $scope[1][] = ['id' => $cid, 'gender_supported' => $name !== 'disabled',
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
        $this->assertSame(['reason' => 'gender', 'count' => 2, 'due' => 0], $summary['review']);
        $this->assertSame([$categories['visible']], $launch['category_ids']);
        $this->assertSame(['gender_level' => 2, 'gender_auto_continue' => true], $launch['bounded']['chunks'][0]['details']);
        update_term_meta($ws, 'll_wordset_has_gender', 0);
        $this->assertNull(ll_tools_wordset_level_overall_review($ws, $user, $scope, [1 => 30], time(), true)['activity']);
    }
}
