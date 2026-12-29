<?php
declare(strict_types=1);

final class GameLearningTest extends LL_Tools_TestCase
{
    private const WS = 7970;
    private int $student;
    private int $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        ll_tools_install_user_progress_schema();
        $this->student = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($this->student);
        $course = static fn(array $data) => ['term_id' => self::WS] + $data;
        add_filter('wp_insert_term_data', $course);
        try {
            self::factory()->term->create(['taxonomy' => 'wordset', 'slug' => 'bingol-merkez']);
        } finally {
            remove_filter('wp_insert_term_data', $course);
        }
        add_filter('home_url', [$this, 'site']);
        $this->lesson = $this->lesson();
        foreach (['isolation', 'introduction'] as $type) {
            if (!term_exists($type, 'recording_type')) {
                wp_insert_term($type, 'recording_type', ['slug' => $type]);
            }
        }
    }

    public function site(): string
    {
        return 'https://zazacaogren.com/';
    }

    protected function tearDown(): void
    {
        remove_filter('home_url', [$this, 'site']);
        parent::tearDown();
    }

    private function lesson(string $status = 'publish', int $ws = self::WS): int
    {
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($cid, $ws);
        update_term_meta($cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['bubble-pop', 'space-shooter']);
        update_term_meta($cid, 'll_quiz_prompt_type', 'audio');
        update_term_meta($cid, 'll_quiz_option_type', 'image');
        self::factory()->post->create([
            'post_type' => 'll_vocab_lesson', 'post_status' => $status,
            'meta_input' => [LL_TOOLS_VOCAB_LESSON_WORDSET_META => $ws, LL_TOOLS_VOCAB_LESSON_CATEGORY_META => $cid],
        ]);
        return $cid;
    }

    private function word(int $cid = 0, int $ws = self::WS, string $skip = ''): int
    {
        $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        wp_set_post_terms($id, [$cid ?: $this->lesson], 'word-category');
        wp_set_post_terms($id, [$ws], 'wordset');
        if ($skip !== 'image') {
            $image = self::factory()->post->create([
                'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit',
            ]);
            update_post_meta($image, '_wp_attached_file', "2026/12/intro-$id.jpg");
            set_post_thumbnail($id, $image);
        }
        foreach (['isolation', 'introduction'] as $type) {
            if ($type === $skip) { continue; }
            $audio = self::factory()->post->create([
                'post_type' => 'word_audio', 'post_parent' => $id, 'post_status' => 'publish',
                'post_password' => $skip === 'private' && $type === 'introduction' ? 'secret' : '',
            ]);
            update_post_meta($audio, 'audio_file_path', "/wp-content/uploads/learn-$id-$type.mp3");
            wp_set_post_terms($audio, [$type], 'recording_type');
        }
        return $id;
    }

    private function request(array $parameters = [], string $action = 'll_game_learning_candidates'): array
    {
        $post = $_POST;
        $request = $_REQUEST;
        $_REQUEST = $_POST = $parameters + [
            'nonce' => wp_create_nonce(is_user_logged_in() ? 'll_user_study' : 'll_wordset_guest_games_' . self::WS),
            'wordset_id' => self::WS, 'game_slug' => 'bubble-pop',
        ];
        $stop = static fn() => static function (): void { throw new RuntimeException('wp_die'); };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $stop);
        ob_start();
        try {
            $prefix = is_user_logged_in() ? 'wp_ajax_' : 'wp_ajax_nopriv_';
            do_action($prefix . $action);
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = ob_get_clean();
            remove_filter('wp_die_ajax_handler', $stop);
            remove_filter('wp_doing_ajax', '__return_true');
            $_POST = $post;
            $_REQUEST = $request;
        }
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_signed_in_candidates_are_new_in_scope_playable_and_read_only(): void
    {
        global $wpdb;
        $fresh = $this->word();
        $seen = $this->word();
        $exclude = $this->word();
        $other = $this->word($this->lesson());
        foreach (['image', 'isolation', 'introduction', 'private'] as $missing) {
            $this->word(0, self::WS, $missing);
        }
        $table = ll_tools_user_progress_table_names()['words'];
        $now = gmdate('Y-m-d H:i:s');
        foreach ([$seen => $this->student, $fresh => self::factory()->user->create()] as $id => $uid) {
            $wpdb->insert($table, [
                'user_id' => $uid, 'word_id' => $id, 'first_seen_at' => $now, 'last_seen_at' => $now, 'updated_at' => $now,
            ]);
        }
        foreach (['bubble-pop', 'space-shooter', 'word-rush'] as $slug) {
            $response = $this->request([
                'game_slug' => $slug, 'll_game_category' => $this->lesson, 'exclude_word_ids' => (string) $exclude,
                'resume_word_id' => $slug === 'bubble-pop' ? $other : $seen, 'user_id' => 1,
            ]);
            $this->assertTrue($response['success'], $slug);
            $this->assertTrue($response['data']['progress_known']);
            $words = $response['data']['words'];
            $this->assertSame([$fresh], array_column($words, 'id'), $slug);
            $this->assertSame([$this->lesson], $words[0]['category_ids']);
            $this->assertNotEmpty($words[0]['image']);
            $this->assertSame(['isolation', 'introduction'], array_column($words[0]['audio_files'], 'recording_type'));
            $this->assertSame(2, count(array_unique(array_column($words[0]['audio_files'], 'url'))));
        }
        $this->assertSame([$seen], array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT word_id FROM $table WHERE user_id=%d", $this->student
        ))));
    }

    public function test_completed_learning_sequence_enters_the_studied_pool_exactly_once(): void
    {
        global $wpdb;
        $id = $this->word();
        $next = $this->word();
        $hint = ['resume_word_id' => $id];
        $this->assertSame($id, $this->request($hint)['data']['words'][0]['id']);
        $this->assertFalse(ll_tools_wordset_games_progress_scope(self::WS, $this->student)['has_progress']);

        // Mirror the tracker batch that gameLearningOptions releases after the last clean check.
        $base = ['mode' => 'learning', 'word_id' => $id, 'category_id' => $this->lesson, 'wordset_id' => self::WS];
        $payload = ['game_slug' => 'bubble-pop', 'recording_type' => 'isolation'];
        $events = [$base + [
            'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_exposure',
            'payload' => $payload + ['event_source' => 'learning_introduction'],
        ]];
        foreach ([2, 3, 4] as $choices) {
            $events[] = $base + [
                'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome',
                'is_correct' => true, 'had_wrong_before' => false,
                'payload' => $payload + ['event_source' => 'game_learning', 'option_count' => $choices],
            ];
        }
        $batch = ['events' => wp_slash(wp_json_encode($events)), 'category_ids' => [$this->lesson]];
        $saved = $this->request($batch, 'll_user_study_progress_batch');
        $this->assertTrue($saved['success']);
        $this->assertSame(4, $saved['data']['stats']['processed']);
        $retry = $this->request($batch, 'll_user_study_progress_batch');
        $this->assertSame(4, $retry['data']['stats']['duplicates']);

        $row = ll_tools_get_user_word_progress_rows($this->student, [$id])[$id];
        $this->assertSame('studied', ll_tools_user_progress_word_status($row));
        $this->assertSame('learning', $row['last_mode']);
        $this->assertSame(1, (int) $row['coverage_learning']);
        foreach (['correct_clean', 'stage', 'current_correct_streak'] as $key) {
            $this->assertSame(3, (int) $row[$key], $key);
        }
        foreach (['coverage_practice', 'correct_after_retry', 'incorrect', 'lapse_count', 'mastery_unlocked'] as $key) {
            $this->assertSame(0, (int) $row[$key], $key);
        }
        $table = ll_tools_user_progress_table_names()['events'];
        $journal = $wpdb->get_results($wpdb->prepare(
            "SELECT event_type, mode, is_correct, had_wrong_before, payload_json FROM $table
             WHERE user_id=%d AND word_id=%d AND wordset_id=%d AND category_id=%d ORDER BY id",
            $this->student, $id, self::WS, $this->lesson
        ), ARRAY_A);
        $this->assertSame(['word_exposure', 'word_outcome', 'word_outcome', 'word_outcome'], array_column($journal, 'event_type'));
        foreach (array_slice($journal, 1) as $outcome) {
            $this->assertSame('learning', $outcome['mode']);
            $this->assertSame(1, (int) $outcome['is_correct']);
            $this->assertSame(0, (int) $outcome['had_wrong_before']);
            $details = json_decode($outcome['payload_json'], true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('game_learning', $details['event_source']);
            $this->assertArrayNotHasKey('level_rotation_turn', $details);
        }
        $this->assertTrue(ll_tools_wordset_games_progress_scope(self::WS, $this->student)['has_progress']);
        foreach (['bubble-pop', 'space-shooter', 'word-rush'] as $slug) {
            $this->assertSame([$next], array_column($this->request($hint + ['game_slug' => $slug])['data']['words'], 'id'));
        }
    }

    public function test_guest_uses_one_public_lesson_and_filters_board_and_insets(): void
    {
        $board = $this->word();
        $next = $this->word();
        $inset = $this->word();
        update_post_meta(get_post_thumbnail_id($inset), '_ll_tools_picture_in_picture', '1');
        $this->word($this->lesson());
        $this->word($draft = $this->lesson('draft'));
        $this->word($hidden = $this->lesson());
        update_term_meta($hidden, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->word($disabled = $this->lesson());
        update_term_meta($disabled, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        $foreign = self::factory()->term->create(['taxonomy' => 'wordset']);
        $this->word($outside = $this->lesson('publish', $foreign), $foreign);
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $params = ['exclude_word_ids' => (string) $board, 'resume_word_id' => $next];
        $response = $this->request(['game_slug' => 'word-rush'] + $params);
        $this->assertFalse($response['data']['progress_known']);
        $this->assertSame([$next], array_column($response['data']['words'], 'id'));
        foreach (['space-shooter', 'bubble-pop'] as $slug) {
            $game = ['game_slug' => $slug] + $params;
            $this->assertEqualsCanonicalizing([$next, $inset], array_column($this->request($game)['data']['words'], 'id'));
            foreach ([$draft, $hidden, $disabled, $outside] as $cid) {
                $this->assertSame([], $this->request(['ll_game_category' => $cid] + $game)['data']['words']);
            }
        }
        $this->assertFalse($this->request(['nonce' => 'bad'])['success']);
        $this->assertFalse($this->request(['nonce' => wp_create_nonce('ll_wordset_guest_games_' . $foreign)])['success']);
    }

    public function test_word_rush_in_another_course_honors_picture_switches_and_cannot_resume_foreign_words(): void
    {
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $visible = $this->lesson('publish', $ws);
        $disabled = $this->lesson('publish', $ws);
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $visible);
        update_term_meta($disabled, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        $allowed = $this->word($visible, $ws);
        $blocked = $this->word($disabled, $ws);
        $outside = $this->word();
        foreach ([$this->student, 0] as $uid) {
            wp_set_current_user($uid);
            $this->completeLlToolsSimulatedRequest();
            $request = [
                'wordset_id' => $ws, 'game_slug' => 'word-rush',
                'nonce' => wp_create_nonce($uid ? 'll_user_study' : 'll_wordset_guest_games_' . $ws),
            ];
            $words = $this->request($request + ['resume_word_id' => $outside])['data']['words'];
            $this->assertSame([$allowed], array_column($words, 'id'));
            $reply = $this->request($request + ['ll_game_category' => $disabled, 'resume_word_id' => $blocked]);
            $this->assertSame([], $reply['data']['words']);
        }
    }

    public function test_resume_takes_priority_but_exclusions_win_and_the_response_is_bounded(): void
    {
        $first = $this->word();
        for ($i = 0; $i < 9; $i++) { $this->word(); }
        $params = ['resume_word_id' => $first];
        $words = $this->request($params)['data']['words'];
        $this->assertCount(8, $words);
        $this->assertSame($first, $words[0]['id']);
        $reply = $this->request(['exclude_word_ids' => (string) $first] + $params);
        $this->assertNotContains($first, array_column($reply['data']['words'], 'id'));
    }

    public function test_hidden_child_content_and_placement_known_or_ignored_lessons_cannot_resume(): void
    {
        $visible = $this->word();
        $hidden = $this->word();
        $this->word($known = $this->lesson());
        $this->word($ignored = $this->lesson());
        ll_tools_save_user_study_goals([
            'ignored_category_ids' => [$ignored], 'placement_known_category_ids' => [$known],
        ], $this->student);
        $this->assertEqualsCanonicalizing([$visible, $hidden], array_column($this->request()['data']['words'], 'id'));
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $this->student));
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $this->student, '5-9'));
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$hidden]]);
        $this->completeLlToolsSimulatedRequest();
        foreach (['bubble-pop', 'space-shooter', 'word-rush'] as $slug) {
            $reply = $this->request([
                'game_slug' => $slug, 'resume_word_id' => $hidden, 'll_game_category' => $this->lesson,
            ]);
            $this->assertSame([$visible], array_column($reply['data']['words'], 'id'), $slug);
        }
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $this->student, '0-4'));
        $this->completeLlToolsSimulatedRequest();
        foreach (['space-shooter', 'word-rush'] as $slug) {
            $this->assertSame([], $this->request(['game_slug' => $slug])['data']['words']);
        }
    }

    public function test_private_media_and_caption_dependent_words_do_not_bypass_picture_rules(): void
    {
        $safe = $this->word();
        $captioned = $this->word();
        $other = $this->lesson();
        update_term_meta($other, 'll_quiz_option_type', 'image_text_translation');
        wp_set_post_terms($captioned, [$other], 'word-category', true);
        wp_update_post(['ID' => get_post_thumbnail_id($this->word()), 'post_status' => 'private']);
        wp_update_post(['ID' => $this->word(), 'post_password' => 'protected']);
        foreach (['bubble-pop', 'word-rush'] as $slug) {
            $reply = $this->request(['game_slug' => $slug, 'resume_word_id' => $captioned]);
            $this->assertSame([$safe], array_column($reply['data']['words'], 'id'), $slug);
        }
        update_term_meta(self::WS, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse($this->request()['success']);
    }

    public function test_invalid_and_assessment_requests_never_expand_to_the_course(): void
    {
        foreach ([
            ['nonce' => 'bad'], ['game_slug' => 'line-up'], ['ll_game_category' => ''], ['ll_game_category' => []],
            ['resume_word_id' => -1], ['exclude_word_ids' => implode(',', range(1, 49))], ['ll_level_game' => 2],
            ['assessment_id' => 4], ['game_slug' => 'word-rush', 'wordset_id' => self::factory()->term->create(['taxonomy' => 'wordset'])],
        ] as $invalid) {
            $this->assertFalse($this->request($invalid)['success']);
        }
        add_filter('ll_tools_allow_basic_user_study_access', '__return_false');
        try {
            $this->assertFalse($this->request()['success']);
        } finally {
            remove_filter('ll_tools_allow_basic_user_study_access', '__return_false');
        }
    }
}
