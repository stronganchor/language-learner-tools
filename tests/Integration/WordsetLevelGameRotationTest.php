<?php
declare(strict_types=1);

final class WordsetLevelGameRotationTest extends LL_Tools_TestCase
{
    private function course(): array {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($cid, $ws);
        update_term_meta($cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ll_tools_get_category_game_slugs());
        update_term_meta($ws, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_ENDPOINT_META_KEY, 'http://127.0.0.1:8765/transcribe');
        update_term_meta($ws, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_TARGET_META_KEY, 'recording_ipa');
        update_term_meta($ws, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($ws, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'local_browser');
        update_term_meta($ws, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_ipa');
        $ids = [];
        $now = current_time('mysql', true);
        foreach (['apple', 'lemon', 'orange', 'peach', 'grape', 'pear', 'plum'] as $name) {
            $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => $name]);
            wp_set_post_terms($id, [$cid], 'word-category');
            wp_set_post_terms($id, [$ws], 'wordset');
            update_post_meta($id, 'word_translation', $name . ' translation');
            $clip = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $id]);
            wp_set_object_terms($clip, 'isolation', 'recording_type');
            update_post_meta($clip, 'audio_file_path', '/wp-content/uploads/' . $name . '.mp3');
            update_post_meta($clip, 'recording_text', $name);
            update_post_meta($clip, 'recording_ipa', 'ipa' . $name);
            if ($name !== 'pear') {
                $image = self::factory()->post->create(['post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit']);
                update_post_meta($image, '_wp_attached_file', '2026/11/' . $name . '.jpg');
                set_post_thumbnail($id, $image);
            }
            if ($name !== 'plum') {
                $this->assertNotFalse($wpdb->insert(ll_tools_user_progress_table_names()['words'], [
                    'user_id' => $uid, 'word_id' => $id, 'category_id' => $cid, 'wordset_id' => $ws,
                    'total_coverage' => 6, 'correct_clean' => 4, 'mastery_unlocked' => 1, 'stage' => 6,
                    'first_seen_at' => $now, 'last_seen_at' => $now, 'updated_at' => $now,
                ]));
            }
            $ids[] = $id;
        }
        $this->completeLlToolsSimulatedRequest();
        return [$uid, $ws, $cid, $ids];
    }

    private function game($uid, $ws, $cid, $slug, $ids, $studied = []) {
        $budget = 6;
        return ll_tools_wordset_level_game_for_slug($ws, $uid, $slug, [$cid => ['id' => $cid]],
            [$cid => array_fill_keys($ids, LL_TOOLS_LEVEL_MEMBER_DIRECT | LL_TOOLS_LEVEL_MEMBER_RECORDED)], $studied, $budget);
    }

    public function test_every_defined_game_has_a_level_turn_and_classic_speaking_rechecks_the_level_and_the_learner(): void {
        $this->assertEqualsCanonicalizing(ll_tools_get_category_game_slugs(), ll_tools_wordset_level_game_slugs());
        [$uid, $ws, $cid, $ids] = $this->course();
        // The first five studied words have pictures. The sixth is text-only and the seventh is unstudied.
        $game = $this->game($uid, $ws, $cid, 'speaking-stack', $ids);
        $this->assertIsArray($game);
        $this->assertSame(array_slice($ids, 0, 5), $game['session_word_ids']);
        $entry = ll_tools_wordset_level_game_entry($ws, $uid, $game);
        $this->assertSame($game['session_word_ids'], array_column($entry['words'], 'id'));
        $this->assertSame('local_browser', $entry['provider']);
        $this->assertSame('recording_ipa', $entry['target_field']);
        $this->assertNotEmpty($entry['words'][0]['speaking_target_text']);

        $this->assertNull($this->game($uid, $ws, $cid, 'speaking-stack', $ids, [$ids[0] => true]), 'Four fresh pictures are insufficient.');
        $this->assertNull($this->game($uid, $ws, $cid, 'speaking-stack', array_slice($ids, 0, 4)), 'Other level words cannot fill a short selection.');
        $this->assertNull($this->game($uid, $ws, $cid, 'speaking-practice', $ids));
        update_term_meta($ws, LL_TOOLS_WORDSET_SPEAKING_GAME_ACCESS_META_KEY, 'managers');
        $this->assertNull(ll_tools_wordset_level_game_entry($ws, $uid, $game));
        $this->assertNull($this->game($uid, $ws, $cid, 'speaking-stack', $ids));
    }

    public function test_level_and_speaking_games_rank_daily_targets_then_in_progress_across_lessons(): void {
        global $wpdb;
        [$uid, $ws, $cid, $ids] = $this->course();
        $table = ll_tools_user_progress_table_names()['words'];
        $wpdb->update($table, ['total_coverage' => 1, 'stage' => 0, 'correct_clean' => 0, 'mastery_unlocked' => 0],
            ['user_id' => $uid, 'word_id' => $ids[0]]);
        $other = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($other, $ws);
        update_term_meta($other, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ll_tools_get_category_game_slugs());
        wp_set_post_terms($ids[0], [$other], 'word-category');
        $flags = LL_TOOLS_LEVEL_MEMBER_DIRECT | LL_TOOLS_LEVEL_MEMBER_RECORDED;
        $members = [$cid => array_fill_keys(array_slice($ids, 1), $flags), $other => [$ids[0] => $flags]];
        $categories = [$cid => ['id' => $cid], $other => ['id' => $other]];
        $this->completeLlToolsSimulatedRequest();

        // The in-progress word is in the last lesson and appears after a
        // learned word in the curated list. Neither input order sets priority.
        $settings = ['cardIds' => [$ids[1], $ids[0], $ids[6]]];
        foreach ([false, true] as $has_goal) {
            if ($has_goal) {
                update_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), [
                    'day' => ll_tools_wordset_level_day_start(time())->format('Y-m-d'),
                    'goals' => [$ws => ['items' => ['due' => ['target' => 1, 'ids' => [$ids[1], $ids[6]]]]]],
                ]);
                $this->completeLlToolsSimulatedRequest();
            }
            $order = $has_goal ? [$ids[1], $ids[0]] : [$ids[0], $ids[1]];
            foreach (['speaking-stack', 'bubble-pop'] as $slug) {
                $budget = 6;
                $activity = ll_tools_wordset_level_game_for_slug($ws, $uid, $slug, $categories, $members, [], $budget);
                $this->assertSame($order, array_slice($activity['session_word_ids'], 0, 2), $slug);
                $entry = ll_tools_wordset_level_game_entry($ws, $uid, $activity);
                $statuses = array_column($entry['words'], 'progress_status', 'id');
                $this->assertSame('studied', $statuses[$ids[0]]);
                $this->assertSame('mastered', $statuses[$ids[1]]);
                $this->assertArrayNotHasKey($ids[6], $statuses);
                $this->assertSame($order, array_slice(array_keys($statuses), 0, 2), $slug);
            }
            foreach (['speaking-practice', 'speaking-stack'] as $slug) {
                $cards = ll_tools_zipa_build_cards($ws, $settings, $slug);
                $this->assertSame($order, array_column($cards, 'id'), $slug);
                $this->assertSame('studied', $cards[$ids[0]]['progress_status']);
                $this->assertSame('mastered', $cards[$ids[1]]['progress_status']);
                $this->assertSame(1, $cards[$ids[0]]['game_priority']);
                $this->assertSame($has_goal, $cards[$ids[1]]['game_priority'] > 2);
            }
        }
        $starter = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Hayvanlar 1']);
        wp_set_post_terms($ids[6], [$starter], 'word-category');
        ll_tools_set_category_wordset_owner($starter, $ws);
        foreach ([0, self::factory()->user->create(['role' => 'subscriber'])] as $beginner) {
            wp_set_current_user($beginner);
            $this->completeLlToolsSimulatedRequest();
            foreach (['speaking-practice', 'speaking-stack'] as $slug) {
                $cards = ll_tools_zipa_build_cards($ws, $settings, $slug);
                $this->assertSame([$ids[6] => 'new'], array_column($cards, 'progress_status', 'id'));
            }
        }
    }

    public function test_bubble_pop_rechecks_captioned_words_with_warm_picture_eligibility(): void {
        [$uid, $ws, $cid, $ids] = $this->course();
        $activity = $this->game($uid, $ws, $cid, 'bubble-pop', $ids);
        $this->assertIsArray($activity);
        $this->assertSame(array_slice($ids, 0, 5), $activity['session_word_ids']);
        $this->assertIsArray(ll_tools_wordset_level_game_entry($ws, $uid, $activity));

        $captioned = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($captioned, $ws);
        update_term_meta($captioned, 'll_quiz_option_type', 'image_text_translation');
        wp_set_post_terms($ids[0], [$captioned], 'word-category', true);
        $this->completeLlToolsSimulatedRequest();

        $this->assertNull($this->game($uid, $ws, $cid, 'bubble-pop', $ids));
        $this->assertNull(ll_tools_wordset_level_game_entry($ws, $uid, $activity));
        $this->assertIsArray($this->game($uid, $ws, $cid, 'space-shooter', $ids));
    }

    public function test_zipa_preserves_curated_references_and_the_level_allowlist_even_when_classic_speaking_is_off(): void {
        [$uid, $ws, $cid, $ids] = $this->course();
        update_term_meta($ws, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 0);
        $roster = $ids;
        $reference = (int) get_posts(['post_type' => 'word_audio', 'post_parent' => $ids[0], 'fields' => 'ids', 'numberposts' => 1])[0];
        $settings = ['enabled' => true, 'audience' => 'learners', 'cardIds' => $roster, 'ipaAliases' => [$ids[0] => ['variant']],
            'cardReferences' => [$ids[0] => ['recordingId' => $reference, 'ipa' => 'aːpəl']]];
        update_term_meta($ws, LL_TOOLS_ZIPA_SETTINGS_META_KEY, $settings);
        $this->assertFalse((bool) ll_tools_get_wordset_speaking_game_config([$ws], true)['enabled']);
        $scope = $this->game($uid, $ws, $cid, 'speaking-stack', $ids);
        $this->assertIsArray($scope);
        $entry = ll_tools_wordset_level_game_entry($ws, $uid, $scope);
        $this->assertSame('embedded_model', $entry['provider']);
        $this->assertSame(array_slice($ids, 0, 5), array_column($entry['words'], 'id'));
        $this->assertSame(['variant'], $entry['words'][0]['ipaVariants']);
        $this->assertSame('aːpəl', $entry['words'][0]['speaking_target_text']);
        $this->assertArrayHasKey('stackCapture', $entry['zipa']);
        $this->assertArrayNotHasKey('cardIds', $entry['zipa']);

        $this->assertNull($this->game($uid, $ws, $cid, 'speaking-stack', array_slice($ids, 1)), 'A restricted level cannot add a card outside its roster.');
        wp_update_post(['ID' => $reference, 'post_status' => 'private']);
        $this->assertNull(ll_tools_wordset_level_game_entry($ws, $uid, $scope), 'A withdrawn reference makes the five-picture Stack roster unplayable.');
        wp_update_post(['ID' => $reference, 'post_status' => 'publish']);
        update_term_meta($cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['bubble-pop']);
        $this->assertNull(ll_tools_wordset_level_game_entry($ws, $uid, $scope));
        $this->assertNull($this->game($uid, $ws, $cid, 'speaking-stack', $ids));
    }
}
