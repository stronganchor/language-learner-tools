<?php
declare(strict_types=1);

final class WordsetPreReaderProgressTest extends LL_Tools_TestCase {
    public function test_child_goals_keep_only_learning_and_practice_groups(): void {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $now = time();
        $course = 27;
        $day = ll_tools_wordset_level_day_start($now)->format('Y-m-d');
        $new = [18 => 4];
        $progress = [
            17 => ['total_coverage' => 3, 'correct_clean' => 2, 'stage' => 2, 'incorrect' => 7],
            19 => ['total_coverage' => 7, 'correct_clean' => 7, 'stage' => 8],
        ];
        $eligible = [
            17 => ['id' => 17, 'category_id' => 4, 'days' => 30, 'date' => '2025-01-01', 'due' => true],
            19 => ['id' => 19, 'category_id' => 4, 'days' => 30, 'date' => '2025-01-02', 'due' => true],
        ];
        $starred = [17 => true];
        $adult = ll_tools_wordset_level_build_daily_board($course, $eligible, $progress, $starred, [], [], $new);
        $this->assertSame(['due', 'learn', 'working', 'hard', 'starred'], array_keys($adult['items']));
        update_user_meta($child, ll_tools_wordset_level_daily_meta_key(), ['day' => $day, 'goals' => [$course => $adult]]);
        $this->assertTrue(ll_tools_wordset_level_daily_has_board($child, $course, $now));

        ll_tools_family_set_child_age_range($parent, $child, '0-4');
        $this->assertFalse(ll_tools_wordset_level_daily_has_board($child, $course, $now));
        $board = ll_tools_wordset_level_build_daily_board($course, $eligible, $progress, $starred, [], [], $new, 0, true);
        $this->assertSame(['learn', 'working', 'least_recent'], array_keys($board['items']));
        $this->assertSame([17], $board['items']['working']['ids']);
        $this->assertSame([19], $board['items']['least_recent']['ids']);
        $result = ll_tools_wordset_level_daily_result($course, $day, $board, $eligible, [], $starred,
            [], [], [], 'working', ['words' => $new, 'meta' => [], 'progress' => $progress],
            scope: ['members' => [4 => [17 => 1, 18 => 1, 19 => 1]]]);
        $this->assertSame(0, $result['due']);
        $this->assertSame(['learn', 'working', 'least_recent'], wp_list_pluck($result['goals'], 'reason'));
        $this->assertSame([17], $result['activity']['session_word_ids']);
    }

    public function test_stars_are_hidden_and_unchanged_during_a_pre_reader_profile(): void {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        update_user_meta($child, LL_TOOLS_USER_STARRED_META, [12]);
        $this->assertSame([12], ll_tools_get_user_study_starred_word_ids($child));
        ll_tools_family_set_child_age_range($parent, $child, '0-4');
        $this->assertSame([], ll_tools_get_user_study_starred_word_ids($child));
        $this->assertSame([], ll_tools_get_user_study_state($child)['starred_word_ids']);
        $result = ll_tools_user_study_set_stars_request($child, [13], [12]);
        $this->assertWPError($result);
        $this->assertSame(403, $result->get_error_data()['status']);
        $this->assertSame([], ll_tools_save_user_study_state(['starred_word_ids' => [14]], $child)['starred_word_ids']);
        $this->assertSame([12], get_user_meta($child, LL_TOOLS_USER_STARRED_META, true));
        ll_tools_family_set_child_age_range($parent, $child, '5+');
        $this->assertSame([12], ll_tools_get_user_study_starred_word_ids($child));
    }

    public function test_middle_profile_restages_daily_goals_and_keeps_hard_practice(): void {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        $now = time();
        $day = ll_tools_wordset_level_day_start($now)->format('Y-m-d');
        $progress = [
            17 => ['total_coverage' => 3, 'correct_clean' => 2, 'stage' => 2, 'incorrect' => 7],
            19 => ['total_coverage' => 7, 'correct_clean' => 7, 'stage' => 8],
        ];
        $eligible = [
            17 => ['id' => 17, 'category_id' => 4, 'days' => 30, 'date' => '2025-01-01', 'due' => true],
            19 => ['id' => 19, 'category_id' => 4, 'days' => 30, 'date' => '2025-01-02', 'due' => true],
        ];
        $starred = [17 => true];
        $previous = ll_tools_wordset_level_build_daily_board($course, $eligible, $progress, $starred, []);
        $this->assertSame(['due', 'working', 'hard', 'starred'], array_keys($previous['items']));
        update_user_meta($child, ll_tools_wordset_level_daily_meta_key(), ['day' => $day, 'goals' => [$course => $previous]]);
        $this->assertTrue(ll_tools_wordset_level_daily_has_board($child, $course, $now));

        $this->assertNotWPError(ll_tools_family_set_child_age_range($parent, $child, '5-9'));
        $this->assertFalse(ll_tools_wordset_level_daily_has_board($child, $course, $now));
        $result = ll_tools_wordset_level_daily_plan($child, $course, $eligible, $progress, $starred, $now,
            events: ['studied' => [], 'outcomes' => [], 'gender_outcomes' => []]);
        $this->assertNotWPError($result);
        $this->assertSame(0, $result['due']);
        $this->assertSame(['working', 'hard', 'least_recent'], wp_list_pluck($result['goals'], 'reason'));
        $this->assertSame([17], $result['activity']['session_word_ids']);
        $this->assertTrue(ll_tools_wordset_level_daily_has_board($child, $course, $now));
    }

    public function test_middle_profile_blocks_star_writes_and_advanced_launches(): void {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $course = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_user_meta($child, LL_TOOLS_USER_STARRED_META, [12]);
        ll_tools_save_user_study_goals(['enabled_modes' => ['practice', 'self-check', 'gender'], 'priority_focus' => 'starred'], $child);
        $this->assertNotWPError(ll_tools_family_set_child_age_range($parent, $child, '5-9'));
        wp_set_current_user($child);

        $this->assertSame(['learning', 'practice', 'listening'], ll_tools_get_study_launch_mode_order(true));
        $goals = ll_tools_get_user_study_goals($child);
        $this->assertSame(['practice'], $goals['enabled_modes']);
        $this->assertSame('', $goals['priority_focus']);
        $this->assertSame([], ll_tools_get_user_study_starred_word_ids($child));
        $this->assertSame('star_unavailable', ll_tools_user_study_set_stars_request($child, [13], [12])->get_error_code());
        foreach ([['', 'self-check'], ['', 'gender'], ['starred', 'practice']] as [$criteria, $mode]) {
            $plan = ll_tools_build_user_study_selection_launch_plan($child, $course, [4], $criteria, $mode);
            $this->assertWPError($plan);
            $this->assertSame('invalid_scope', $plan->get_error_code());
        }
        $this->assertSame('ll_level_action_invalid', ll_tools_wordset_level_save_interval($child, $course, 1, 5)->get_error_code());
        $this->assertSame([12], get_user_meta($child, LL_TOOLS_USER_STARRED_META, true));
        $this->assertNotWPError(ll_tools_family_set_child_age_range($parent, $child, '10+'));
        $this->assertSame([12], ll_tools_get_user_study_starred_word_ids($child));
        $this->assertSame('starred', ll_tools_get_user_study_goals($child)['priority_focus']);
    }

    public function test_picture_quizzes_do_not_require_reading_the_prompt_or_choice(): void {
        $this->assertTrue(ll_tools_young_child_picture_quiz_config(['prompt_type' => 'audio', 'option_type' => 'image_text_translation']));
        $this->assertTrue(ll_tools_young_child_picture_quiz_config(['prompt_type' => 'image', 'option_type' => 'text_audio']));
        $numbers = ['prompt_type' => 'audio', 'option_type' => 'text_translation'];
        $this->assertFalse(ll_tools_young_child_picture_quiz_config($numbers));
        $this->assertFalse(ll_tools_young_child_picture_quiz_config($numbers, 'learning'));
        $this->assertTrue(ll_tools_young_child_picture_quiz_config($numbers + ['learning_option_type' => 'image'], 'learning'));
        $this->assertFalse(ll_tools_young_child_picture_quiz_config(['prompt_type' => 'text_title', 'option_type' => 'image']));
    }
}
