<?php
declare(strict_types=1);

final class WordsetDailyGenderGrammarTest extends LL_Tools_TestCase
{
    private function word(int $wordset, int $category, string $title, string $gender): int {
        $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => $title]);
        wp_set_object_terms($id, [$wordset], 'wordset');
        wp_set_object_terms($id, [$category], 'word-category');
        update_post_meta($id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, $title);
        update_post_meta($id, 'll_grammatical_gender', $gender);
        return $id;
    }

    public function test_only_the_enrolled_learner_and_wordset_get_grammar_practice(): void {
        $uid = self::factory()->user->create();
        $other_uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $other_ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        update_term_meta($ws, 'll_wordset_has_gender', 1);
        update_term_meta($ws, 'll_wordset_gender_options', ['masculine', 'feminine']);
        update_user_meta($uid, LL_TOOLS_LEVEL_GENDER_GRAMMAR_PILOT_META, $ws);

        $masculine = $this->word($ws, $category, 'Word A', 'masculine');
        $feminine = $this->word($ws, $category, 'Word B', 'feminine');
        $new = $this->word($ws, $category, 'Unstudied word', 'feminine');
        $invalid = $this->word($ws, $category, 'Unsupported gender', 'neuter');
        $indirect = $this->word($ws, $category, 'Indirect prompt', 'feminine');
        $progress = array_fill_keys([$masculine, $feminine, $invalid, $indirect], ['total_coverage' => 2]);
        $scope = ['levels' => [1 => [$category => ['id' => $category]]], 'members' => [$category =>
            array_fill_keys([$masculine, $feminine, $new, $invalid], LL_TOOLS_LEVEL_MEMBER_DIRECT) + [$indirect => 1]]];
        $legacy = [$masculine => ['id' => $masculine, 'category_id' => $category, 'gender_level' => 1,
            'date' => '', 'established' => false]];
        $events = ['outcomes' => [], 'gender_outcomes' => [], 'studied' => []];
        $now = time();

        $plan = static function (int $user, int $wordset) use ($progress, $now, $legacy, &$events, $scope) {
            return ll_tools_wordset_level_daily_plan($user, $wordset, [], $progress, [], $now, $legacy,
                $events, 'gender', true, $scope);
        };
        $legacy_plan = $plan($other_uid, $ws)['activity'];
        $this->assertSame([$masculine], $legacy_plan['session_word_ids']);
        $this->assertSame(1, $legacy_plan['bounded']['chunks'][0]['details']['gender_level']);
        $this->assertArrayNotHasKey('grammar', $legacy_plan);
        $this->assertArrayNotHasKey('grammar', $plan($uid, $other_ws)['activity']);

        $pilot = $plan($uid, $ws);
        $this->assertSame([$masculine, $feminine], $pilot['activity']['session_word_ids']);
        $this->assertTrue($pilot['activity']['grammar']);
        $this->assertArrayNotHasKey('bounded', $pilot['activity']);
        delete_user_meta($uid, LL_TOOLS_LEVEL_GENDER_GRAMMAR_PILOT_META);
        $rolled_back = $plan($uid, $ws)['activity'];
        $this->assertSame([$masculine], $rolled_back['session_word_ids']);
        $this->assertSame(1, $rolled_back['bounded']['chunks'][0]['details']['gender_level']);
        update_user_meta($uid, LL_TOOLS_LEVEL_GENDER_GRAMMAR_PILOT_META, $ws);
        update_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), []);
        $plan($uid, $ws);
        $events['gender_outcomes'][$masculine] = 123;
        $resumed = $plan($uid, $ws);
        $this->assertSame([$feminine], $resumed['activity']['session_word_ids']);
        $this->assertSame(['reason' => 'gender', 'mode' => 'gender', 'target' => 2, 'done' => 1, 'count' => 1],
            array_column($resumed['goals'], null, 'reason')['gender']);
    }

    public function test_daily_grammar_answers_need_issued_targets_and_credit_correct_words_once(): void {
        $uid = self::factory()->user->create();
        $other_uid = self::factory()->user->create();
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $ws);
        update_term_meta($ws, 'll_wordset_has_gender', 1);
        update_term_meta($ws, 'll_wordset_gender_options', ['masculine', 'feminine']);
        $first = $this->word($ws, $category, 'Word A', 'masculine');
        $second = $this->word($ws, $category, 'Word B', 'feminine');
        $foil = $this->word($ws, $category, 'Word C', 'feminine');

        wp_set_current_user($uid);
        update_user_meta($uid, LL_TOOLS_LEVEL_GENDER_GRAMMAR_PILOT_META, $ws);
        $day = ll_tools_wordset_level_day_start(time());
        $wordset = get_term($ws, 'wordset');
        $this->assertCount(2, ll_tools_gender_game_gender_options($wordset));
        $this->assertNotNull(ll_tools_gender_game_allowed_category($wordset, $category, []));
        $this->assertSame([$first, $second], array_keys(ll_tools_gender_game_word_candidates($wordset, $category, [$first, $second])));
        $activity = ll_tools_wordset_level_gender_grammar_activity([$first => $category, $second => $category]);
        $game = ll_tools_wordset_level_gender_grammar_launch($uid, $ws, $day->format('Y-m-d'), $activity);
        $this->assertIsArray($game);
        $this->assertSame([$first, $second], $game['targetWordIds']);
        $this->assertSame([$first, $second], array_column($game['items'], 'wordId'));
        $send = static function (int $user, int $word_id, string $correct, array $overrides = []) use ($game, $category, $first) {
            $study = $game['study'];
            return ll_tools_wordset_level_gender_grammar_record_answer($user, $overrides + [
                'wordset_id' => $study['wordsetId'], 'day' => $study['day'], 'session_id' => $study['sessionId'],
                'word_id' => $word_id, 'category_id' => $category, 'is_correct' => $correct,
                'nonce' => $study['targets'][$word_id]['nonce'] ?? $study['targets'][$first]['nonce'],
            ]);
        };
        $this->assertWPError($send($uid, $foil, '1'));
        $this->assertWPError($send($uid, $first, '1', ['day' => $day->modify('-1 day')->format('Y-m-d')]));
        $this->assertWPError($send($uid, $first, '1', ['attempt' => '0']));
        $this->assertWPError($send($uid, $first, '1', ['attempt' => '1025']));
        update_user_meta($other_uid, LL_TOOLS_LEVEL_GENDER_GRAMMAR_PILOT_META, $ws);
        wp_set_current_user($other_uid);
        $this->assertWPError($send($other_uid, $first, '1'));
        wp_set_current_user($uid);
        $this->assertSame(['recorded' => true], $send($uid, $first, '1'));
        $this->assertSame(['recorded' => true], $send($uid, $first, '1', ['attempt' => '1']));
        $this->assertSame(['recorded' => true], $send($uid, $second, '0'));

        $events = ll_tools_wordset_level_daily_study($uid, $ws, $day);
        $this->assertSame([$first], array_keys($events['gender_outcomes']));
        $this->assertEqualsCanonicalizing([$first, $second], array_keys($events['studied']));
        $rows = ll_tools_get_user_word_progress_rows($uid, [$first, $second]);
        $this->assertSame(1, (int) $rows[$first]['correct_clean']);
        $this->assertSame(1, (int) $rows[$second]['incorrect']);
        $this->assertEmpty($rows[$first]['gender_state_json'], 'Grammar must not overwrite adaptive quiz stages.');

        // A replay of the same submitted attempt does not change its original outcome.
        $this->assertSame(['recorded' => true], $send($uid, $second, '1', ['attempt' => '1']));
        $events = ll_tools_wordset_level_daily_study($uid, $ws, $day);
        $this->assertSame([$first], array_keys($events['gender_outcomes']));

        $this->assertSame(['recorded' => true], $send($uid, $second, '1', ['attempt' => '2']));
        $this->assertSame(['recorded' => true], $send($uid, $second, '1', ['attempt' => '2']));
        $events = ll_tools_wordset_level_daily_study($uid, $ws, $day);
        $this->assertEqualsCanonicalizing([$first, $second], array_keys($events['gender_outcomes']));
        $rows = ll_tools_get_user_word_progress_rows($uid, [$first, $second]);
        $this->assertSame(1, (int) $rows[$second]['incorrect']);
        $this->assertSame(1, (int) $rows[$second]['correct_after_retry']);
        $this->assertSame(0, (int) $rows[$second]['correct_clean']);
    }
}
