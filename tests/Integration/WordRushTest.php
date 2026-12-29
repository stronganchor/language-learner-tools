<?php
declare(strict_types=1);

final class WordRushTest extends LL_Tools_TestCase
{
    private int $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        ll_tools_install_user_progress_schema();
        $user = static fn(array $data) => ['ID' => 2] + $data;
        $course = static fn(array $data) => ['term_id' => 7970] + $data;
        add_filter('wp_pre_insert_user_data', $user);
        add_filter('wp_insert_term_data', $course);
        try {
            $owner = self::factory()->user->create(['role' => 'administrator']);
            self::factory()->term->create(['taxonomy' => 'wordset', 'slug' => 'bingol-merkez']);
        } finally {
            remove_filter('wp_pre_insert_user_data', $user);
            remove_filter('wp_insert_term_data', $course);
        }
        wp_set_current_user($owner);
        add_filter('home_url', [$this, 'site']);
        $this->lesson = $this->lesson(7970);
        foreach (['isolation', 'question'] as $type) {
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

    private function lesson(int $ws): int
    {
        $cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($cid, $ws);
        update_term_meta($cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        return $cid;
    }

    private function study(int $id, array $progress): void
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert(ll_tools_user_progress_table_names()['words'], $progress + [
            'user_id' => 2, 'word_id' => $id, 'first_seen_at' => $now, 'last_seen_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function clip(int $id, string $type, string $password = ''): int
    {
        $audio = self::factory()->post->create([
            'post_type' => 'word_audio', 'post_parent' => $id, 'post_status' => 'publish', 'post_password' => $password,
        ]);
        update_post_meta($audio, 'audio_file_path', "/wp-content/uploads/rush-$id-$audio-$type.mp3");
        wp_set_post_terms($audio, [$type], 'recording_type');
        return $audio;
    }

    private function word(?array $progress = ['total_coverage' => 1], int $cid = 0, int $ws = 7970): int
    {
        $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        wp_set_post_terms($id, [$cid ?: $this->lesson], 'word-category');
        wp_set_post_terms($id, [$ws], 'wordset');
        $image = self::factory()->post->create([
            'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit',
        ]);
        update_post_meta($image, '_wp_attached_file', "2026/12/rush-$id.jpg");
        set_post_thumbnail($id, $image);
        if ($progress !== null) { $this->study($id, $progress); }
        return $id;
    }

    private function request(array $parameters = [], string $action = 'deck'): array
    {
        $post = $_POST;
        $request = $_REQUEST;
        $_REQUEST = $_POST = $parameters + ['nonce' => wp_create_nonce('ll_tools_word_rush_deck'), 'wordset_id' => 7970];
        $stop = static fn() => static function (): void { throw new RuntimeException('wp_die'); };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $stop);
        ob_start();
        try {
            $prefix = is_user_logged_in() ? 'wp_ajax_' : 'wp_ajax_nopriv_';
            do_action($prefix . 'll_tools_word_rush_' . $action);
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

    public function test_learner_deck_is_scoped_to_the_current_user_and_visible_course(): void
    {
        $this->assertSame(['success' => true, 'data' => ['words' => [], 'cursor' => '', 'more' => false]], $this->request());
        $this->assertFalse($this->request(['nonce' => 'bad'])['success']);
        $disabled = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($disabled, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY, '0');
        $this->assertFalse($this->request(['wordset_id' => $disabled])['success']);
        $this->assertFalse($this->request(['cursor' => '2:999;'])['success']);
        $this->assertFalse($this->request(['cursor' => []])['success']);
        $student = self::factory()->user->create(['role' => 'subscriber']);
        $this->clip($this->word(), 'isolation');
        $mine = $this->word(['user_id' => $student, 'incorrect' => 1]);
        $this->clip($mine, 'isolation');
        $hidden = $this->lesson(7970);
        update_term_meta($hidden, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $shared = $this->word(['user_id' => $student, 'incorrect' => 1], $hidden);
        $other = self::factory()->term->create(['taxonomy' => 'wordset']);
        // Assign both courses first, or isolation creates a visible local copy
        // of the other lesson and the word really is playable here.
        $foreign = $this->lesson($other);
        wp_set_post_terms($shared, [$other], 'wordset', true);
        wp_set_post_terms($shared, [$hidden, $foreign], 'word-category');
        $this->assertEqualsCanonicalizing([$hidden, $foreign], wp_get_post_terms($shared, 'word-category', ['fields' => 'ids']));
        $this->clip($shared, 'isolation');
        wp_set_current_user($student);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame([$mine], array_column($this->request(['user_id' => 2])['data']['words'], 'id'));
        add_filter('ll_tools_allow_basic_user_study_access', '__return_false');
        try {
            $this->assertFalse($this->request()['success']);
            $this->assertFalse($this->request(['starter' => '1'])['success']);
            $this->assertFalse($this->request(['score' => 1], 'score')['success']);
        } finally {
            remove_filter('ll_tools_allow_basic_user_study_access', '__return_false');
        }
        update_term_meta(7970, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $this->assertFalse($this->request()['success']);
        $this->assertFalse($this->request(['score' => 1], 'score')['success']);
        wp_set_current_user(0);
        $this->assertFalse($this->request()['success']);
    }

    public function test_guest_and_explicit_starter_use_only_visible_level_one_pictures_with_isolation(): void
    {
        $student = self::factory()->user->create(['role' => 'subscriber']);
        $second = $this->lesson(7970);
        $advanced = $this->lesson(7970);
        foreach ([$this->lesson, $second, $advanced] as $cid) {
            update_term_meta($cid, 'll_quiz_prompt_type', 'audio');
            update_term_meta($cid, 'll_quiz_option_type', 'image');
            update_term_meta($cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['bubble-pop']);
        }
        update_term_meta(7970, 'll_wordset_category_ordering_mode', 'prerequisite');
        update_term_meta(7970, 'll_wordset_category_prerequisites', [$advanced => [$this->lesson]]);
        $first = [];
        for ($n = 0; $n < 6; ++$n) {
            $first[] = $id = $this->word(null);
            $this->clip($id, 'isolation');
        }
        $also = $this->word(null, $second);
        $this->clip($also, 'isolation');
        $this->clip($this->word(['correct_clean' => 1], $advanced), 'isolation');
        $this->clip($this->word(null, $this->lesson(7970)), 'isolation');
        $this->clip($this->word(null), 'question');
        $this->clip($this->word(null), 'isolation', 'protected');
        $locked = $this->word(null);
        $this->clip($locked, 'isolation');
        wp_update_post(['ID' => $locked, 'post_password' => 'protected']);
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $this->assertTrue(has_action('wp_ajax_nopriv_ll_tools_word_rush_deck'));
        $this->assertFalse($this->request(['nonce' => 'bad'])['success']);
        $this->assertFalse($this->request(['cursor' => '1:42'])['success']);
        $page = $this->request(['user_id' => 2])['data'];
        $this->assertFalse($page['more']);
        $this->assertSame('', $page['cursor']);
        $this->assertEqualsCanonicalizing([...$first, $also], array_column($page['words'], 'id'));
        $this->assertSame([], array_column($page['words'], 'game_priority'));
        wp_set_current_user($student);
        update_user_meta($student, LL_TOOLS_USER_GOALS_META, ['ignored_category_ids' => [$second]]);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame([], $this->request()['data']['words']);
        $this->assertEqualsCanonicalizing($first, array_column($this->request(['starter' => '1'])['data']['words'], 'id'));
        update_term_meta(7970, 'll_tools_games_starter_category_id', $second);
        $this->assertSame([], $this->request(['starter' => '1'])['data']['words']);
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame([$also], array_column($this->request()['data']['words'], 'id'));
    }

    public function test_course_starter_supplements_small_lessons_and_rechecks_game_and_viewer_scope(): void
    {
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $term = get_term($ws, 'wordset');
        $first = $this->lesson($ws);
        $second = $this->lesson($ws);
        $hidden = $this->lesson($ws);
        $disabled = $this->lesson($ws);
        foreach ([$first, $second, $hidden, $disabled] as $cid) {
            update_term_meta($cid, 'll_quiz_prompt_type', 'audio');
            update_term_meta($cid, 'll_quiz_option_type', 'image');
            if ($cid !== $disabled) { delete_term_meta($cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY); }
        }
        update_term_meta($hidden, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        update_term_meta($ws, 'll_tools_games_starter_category_id', $first);
        $student = self::factory()->user->create(['role' => 'subscriber']);
        $progress = ['user_id' => $student, 'total_coverage' => 1];
        $visible = [];
        foreach ([$first => 3, $second => 3] as $cid => $count) {
            for ($n = 0; $n < $count; ++$n) {
                $visible[] = $word = $this->word($progress, $cid, $ws);
                $this->clip($word, 'isolation');
            }
        }
        $this->clip($this->word($progress, $first, $ws), 'question');
        $blocked = $this->word($progress, $disabled, $ws);
        $this->clip($blocked, 'isolation');
        $this->clip($this->word($progress, $hidden, $ws), 'isolation');
        $outside = $this->word($progress);
        $this->clip($outside, 'isolation');
        update_user_meta($student, LL_TOOLS_USER_STARRED_META, [$blocked, $outside, $visible[4]]);
        $request = ['wordset_id' => $ws];
        foreach ([0, $student] as $uid) {
            wp_set_current_user($uid);
            $this->completeLlToolsSimulatedRequest();
            $this->assertSame(0, ll_tools_wordset_games_picture_starter($ws));
            $this->assertTrue(ll_tools_word_rush_has_starter($term));
            $catalog = ll_tools_wordset_games_build_catalog($ws, $uid, false);
            $this->assertTrue($catalog['word-rush']['launchable']);
            $this->assertArrayNotHasKey('dragon-hatchery', $catalog);
            $page = $this->request($request + ['starter' => '1'])['data'];
            $this->assertFalse($page['more']);
            $this->assertEqualsCanonicalizing($visible, array_column($page['words'], 'id'));
        }
        $studied = $this->request($request)['data']['words'];
        $this->assertEqualsCanonicalizing($visible, array_column($studied, 'id'));
        $this->assertSame($visible[4], $studied[0]['id']);
        $this->assertSame(30, $this->request($request + ['score' => 30], 'score')['data']['best']);
        $this->assertSame(0, $this->request(['score' => 0], 'score')['data']['best']);

        update_user_meta($student, LL_TOOLS_USER_GOALS_META, ['ignored_category_ids' => [$second]]);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse(ll_tools_word_rush_has_starter($term));
        $this->assertSame([], $this->request($request + ['starter' => '1'])['data']['words']);
        $this->assertEqualsCanonicalizing(array_slice($visible, 0, 3), array_column($this->request($request)['data']['words'], 'id'));

        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $student));
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $student, '0-4'));
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse($this->request($request)['success']);
        $this->assertFalse($this->request($request + ['score' => 40], 'score')['success']);
    }

    public function test_configured_picture_starter_needs_six_distinct_isolation_choices(): void
    {
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cid = $this->lesson($ws);
        update_term_meta($ws, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY, '0');
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $cid);
        delete_term_meta($cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY);
        $ids = [];
        for ($n = 0; $n < 6; ++$n) {
            $ids[] = $id = $this->word(null, $cid, $ws);
            $this->clip($id, 'isolation');
        }
        set_post_thumbnail($ids[1], get_post_thumbnail_id($ids[0]));
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $term = get_term($ws, 'wordset');
        $this->assertFalse(ll_tools_word_rush_has_starter($term));
        $this->assertSame([], $this->request(['wordset_id' => $ws])['data']['words']);
        wp_set_current_user(2);
        $this->clip($this->word(null, $cid, $ws), 'isolation');
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $this->assertTrue(ll_tools_word_rush_has_starter($term));
        $words = $this->request(['wordset_id' => $ws])['data']['words'];
        $this->assertCount(6, array_unique(array_column($words, 'image_attachment_id')));
        update_term_meta($cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse(ll_tools_word_rush_has_starter($term));
        $this->assertSame([], $this->request(['wordset_id' => $ws])['data']['words']);
    }

    public function test_personal_best_requires_a_learner_nonce_and_a_bounded_score(): void
    {
        $this->assertFalse(has_action('wp_ajax_nopriv_ll_tools_word_rush_score'));
        $other = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($other, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY, '0');
        foreach ([['nonce' => 'bad'], ['wordset_id' => $other]] as $invalid) {
            $this->assertSame('forbidden', $this->request($invalid + ['score' => '25'], 'score')['data']['code']);
        }
        foreach ([null, [], '', -1, '2.5', '1e3', '2147483648'] as $invalid) {
            $result = $this->request(['score' => $invalid], 'score');
            $this->assertSame(['success' => false, 'data' => ['code' => 'invalid_score']], $result);
        }
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->assertSame(30, $this->request(['score' => 30, 'user_id' => 2], 'score')['data']['best']);
        wp_set_current_user(2);
        $this->assertSame(0, $this->request(['score' => 0], 'score')['data']['best']);
    }

    public function test_personal_best_only_celebrates_a_confirmed_improvement(): void
    {
        foreach ([[0, 0], [50, 0], [50, 50], [20, 50], [0, 50], [80, 50]] as [$score, $previous]) {
            $this->completeLlToolsSimulatedRequest();
            $result = $this->request(['score' => (string) $score], 'score');
            $this->assertSame(['success' => true, 'data' => [
                'best' => max($score, $previous), 'previous' => $previous, 'record' => $score > $previous,
            ]], $result);
        }

        // A persistence filter can report success without actually storing the higher score.
        $skip = static fn($check, $user, $key) => str_starts_with($key, '_ll_tools_word_rush_best_') ? true : $check;
        add_filter('update_user_metadata', $skip, 10, 3);
        try {
            $this->assertSame(['success' => false, 'data' => ['code' => 'score_unavailable']],
                $this->request(['score' => '99'], 'score'));
        } finally {
            remove_filter('update_user_metadata', $skip, 10);
        }
        $this->assertSame(['best' => 80, 'previous' => 80, 'record' => false], $this->request(['score' => '0'], 'score')['data']);
        $this->assertSame(['best' => 2147483647, 'previous' => 80, 'record' => true],
            $this->request(['score' => '2147483647'], 'score')['data']);
    }

    public function test_only_visible_studied_and_learned_picture_words_with_public_isolation_are_returned(): void
    {
        $other = self::factory()->term->create(['taxonomy' => 'wordset']);
        $hidden = $this->lesson(7970);
        update_user_meta(2, LL_TOOLS_USER_GOALS_META, ['ignored_category_ids' => [$hidden]]);
        $learned = $this->word(['mastery_unlocked' => 1, 'correct_clean' => 5, 'wordset_id' => $other]);
        $retry = $this->word(['correct_after_retry' => 1]);
        $miss = $this->word(['incorrect' => 1]);
        $exposed = $this->word();
        $isolation = $this->clip($learned, 'isolation');
        update_post_meta($isolation, '_ll_quiz_blocked_option_word_ids', [$retry]);
        $this->clip($learned, 'question');
        $this->clip($learned, 'isolation', 'protected');
        $noPicture = $this->word();
        delete_post_thumbnail($noPicture);
        $protected = $this->word();
        wp_update_post(['ID' => $protected, 'post_password' => 'protected']);
        $private = $this->word();
        wp_update_post(['ID' => $private, 'post_status' => 'private']);
        $this->clip($this->word(), 'question');
        $this->clip($this->word(), 'isolation', 'protected');
        $draft = $this->clip($this->word(), 'isolation');
        wp_update_post(['ID' => $draft, 'post_status' => 'draft']);
        foreach ([$retry, $miss, $exposed, $noPicture, $protected, $private, $this->word([]), $this->word(null),
            $this->word(['user_id' => 100, 'correct_clean' => 3]), $this->word(['total_coverage' => 1], $hidden),
            $this->word(['total_coverage' => 1], $this->lesson($other), $other)] as $id) {
            $this->clip($id, 'isolation');
        }
        $this->completeLlToolsSimulatedRequest();
        $result = $this->request();
        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['more']);
        $words = array_column($result['data']['words'], null, 'id');
        $this->assertEqualsCanonicalizing([$learned, $retry, $miss, $exposed], array_keys($words));
        $card = $words[$learned];
        $this->assertSame($this->lesson, $card['category_id']);
        $this->assertNotEmpty($card['category_name']);
        $this->assertNotEmpty($card['image']);
        $this->assertNotEmpty($card['option_image_keys']);
        $this->assertStringEndsWith("-$isolation-isolation.mp3", $card['audio']);
        $this->assertSame($card['audio'], $card['audio_files'][0]['url']);
        $this->assertSame([$retry], $card['audio_files'][0]['option_blocked_ids']);
        $this->assertEqualsCanonicalizing(['isolation', 'question'], $card['practice_recording_types']);
    }

    private function rankedDeck(): array
    {
        $this->completeLlToolsSimulatedRequest();
        $result = $this->request();
        $this->assertTrue($result['success']);
        $words = $result['data']['words'];
        $ranks = array_column($words, 'game_priority', 'id');
        $this->assertCount(count($words), $ranks);
        foreach ($ranks as $rank) { $this->assertIsInt($rank); }
        $sorted = array_values($ranks);
        rsort($sorted);
        $this->assertSame($sorted, array_values($ranks));
        return $ranks;
    }

    public function test_outstanding_goals_take_priority_until_answered_without_granting_eligibility(): void
    {
        $learned = ['mastery_unlocked' => 1, 'correct_clean' => 5];
        $overlap = $this->word(['incorrect' => 2]);
        $due = $this->word($learned);
        // A frozen Hard goal still needs an answer even if the live difficulty has fallen.
        $hard = $this->word($learned);
        $star = $this->word($learned);
        $removed = $this->word($learned);
        $working = $this->word();
        $unstudied = $this->word(null);
        foreach ([$overlap, $due, $hard, $star, $removed, $working, $unstudied] as $id) {
            $this->clip($id, 'isolation');
        }
        update_user_meta(2, LL_TOOLS_USER_STARRED_META, [$overlap, $star, $unstudied]);
        update_user_meta(2, ll_tools_wordset_level_daily_meta_key(), [
            'day' => ll_tools_wordset_level_day_start(time())->format('Y-m-d'),
            'goals' => [7970 => ['items' => [
                'due' => ['ids' => [$overlap, $due], 'target' => 2],
                'hard' => ['ids' => [$overlap, $hard], 'target' => 2],
                'starred' => ['ids' => [$overlap, $star, $removed, $unstudied], 'target' => 4],
                'working' => ['ids' => [$overlap, $working], 'target' => 2],
            ]]],
        ]);
        $ranks = $this->rankedDeck();
        $this->assertEqualsCanonicalizing([$overlap, $due, $hard, $star, $removed, $working], array_keys($ranks));
        $this->assertSame(0, $ranks[$removed]);
        foreach ([$due, $hard, $star, $working] as $id) {
            $this->assertGreaterThan(2, $ranks[$id]);
            $this->assertGreaterThan($ranks[$id], $ranks[$overlap]);
        }

        foreach ([false, true] as $correct) {
            $saved = ll_tools_process_progress_events_batch(2, [[
                'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'mode' => 'practice',
                'word_id' => $overlap, 'category_id' => $this->lesson, 'wordset_id' => 7970,
                'is_correct' => $correct, 'had_wrong_before' => $correct,
                'payload' => ['game_slug' => 'word-rush', 'event_source' => 'word_rush', 'recording_type' => 'isolation'],
            ]]);
            $this->assertSame(1, $saved['processed']);
            $this->assertSame($correct ? 0 : $ranks[$overlap], $this->rankedDeck()[$overlap]);
        }
    }

    public function test_direct_launch_ranks_live_reviews_and_in_progress_words_without_creating_daily_goals(): void
    {
        $learned = ['mastery_unlocked' => 1, 'correct_clean' => 5, 'stage' => 6];
        $ordinary = $this->word($learned);
        $hard = $this->word($learned + ['incorrect' => 1, 'current_correct_streak' => 0]);
        $due = $this->word($learned + ['last_seen_at' => gmdate('Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS)]);
        $star = $this->word($learned);
        $working = $this->word();
        foreach ([$ordinary, $hard, $due, $star, $working] as $id) {
            $this->clip($id, 'isolation');
        }
        update_user_meta(2, LL_TOOLS_USER_STARRED_META, [$star]);
        $ranks = $this->rankedDeck();
        $this->assertSame(0, $ranks[$ordinary]);
        $this->assertGreaterThan($ranks[$ordinary], $ranks[$working]);
        foreach ([$hard, $due, $star] as $id) {
            $this->assertGreaterThan($ranks[$working], $ranks[$id]);
        }
        $this->assertFalse(ll_tools_wordset_level_daily_has_board(2, 7970, time()));
    }

    public function test_quiz_captions_exclude_the_whole_word_from_the_picture_deck(): void
    {
        $plain = $this->word();
        $this->clip($plain, 'isolation');

        $answers = $this->lesson(7970);
        $prompt = $this->lesson(7970);
        $source = $this->lesson(7970);
        $inherited = $this->lesson(7970);
        update_term_meta($answers, 'll_quiz_option_type', 'image_text_translation');
        update_term_meta($prompt, 'll_quiz_prompt_type', 'image_text_title');
        update_term_meta($source, 'll_quiz_prompt_type', 'image_text_translation');
        ll_tools_set_category_wordset_owner($inherited, 7970, $source);

        foreach ([$answers, $prompt, $inherited] as $cid) {
            $this->clip($this->word(['correct_clean' => 5], $cid), 'isolation');
        }
        // The earlier picture-only lesson must not hide a captioned assignment.
        $shared = $this->word();
        wp_set_post_terms($shared, [$answers], 'word-category', true);
        $this->clip($shared, 'isolation');

        // Text on a separate audio prompt does not caption the picture choices.
        $audio = $this->lesson(7970);
        update_term_meta($audio, 'll_quiz_prompt_type', 'audio_text_title');
        update_term_meta($audio, 'll_quiz_option_type', 'image');
        $picture = $this->word(['incorrect' => 1], $audio);
        $this->clip($picture, 'isolation');

        $this->completeLlToolsSimulatedRequest();
        $result = $this->request();
        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['more']);
        $this->assertEqualsCanonicalizing([$plain, $picture], array_column($result['data']['words'], 'id'));
    }

    public function test_hin_is_excluded_by_word_id_even_as_a_goal_or_starter_but_keeps_its_lesson_audio(): void
    {
        update_term_meta($this->lesson, 'll_quiz_prompt_type', 'audio');
        update_term_meta($this->lesson, 'll_quiz_option_type', 'image');
        update_term_meta($this->lesson, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['bubble-pop']);
        update_term_meta(7970, 'll_tools_games_starter_category_id', $this->lesson);
        $other = $this->word();
        wp_update_post(['ID' => $other, 'post_title' => 'Hin']);
        $this->clip($other, 'isolation');
        $hin = self::factory()->post->create([
            'import_id' => 78646, 'post_title' => 'Hin', 'post_type' => 'words', 'post_status' => 'publish',
        ]);
        $this->assertSame(78646, $hin);
        wp_set_post_terms($hin, [$this->lesson], 'word-category');
        wp_set_post_terms($hin, [7970], 'wordset');
        set_post_thumbnail($hin, get_post_thumbnail_id($other));
        $this->study($hin, ['total_coverage' => 1]);
        foreach (['isolation', 'introduction', 'question'] as $type) {
            $this->clip($hin, $type);
        }
        update_user_meta(2, LL_TOOLS_USER_STARRED_META, [$hin]);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame([$other], array_keys($this->rankedDeck()));
        $this->assertSame([$other], array_column($this->request(['starter' => '1'])['data']['words'], 'id'));
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame([$other], array_column($this->request()['data']['words'], 'id'));
        $words = ll_get_words_by_category(get_term($this->lesson, 'word-category'), 'image', [7970], [
            'prompt_type' => 'audio', 'option_type' => 'image', '__candidate_word_ids' => [$hin],
        ], $complete);
        $this->assertTrue($complete);
        $this->assertSame([$hin], array_column($words, 'id'));
        $this->assertEqualsCanonicalizing(['isolation', 'introduction', 'question'], array_column($words[0]['audio_files'], 'recording_type'));
    }

    public function test_insets_follow_the_picture_across_goals_aliases_and_starters_without_banning_a_lesson(): void
    {
        wp_update_term($this->lesson, 'word-category', ['name' => 'Yapayım, Yapalım']);
        update_term_meta($this->lesson, 'll_quiz_prompt_type', 'audio');
        update_term_meta($this->lesson, 'll_quiz_option_type', 'image');
        update_term_meta($this->lesson, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['bubble-pop']);
        update_term_meta(7970, 'll_tools_games_starter_category_id', $this->lesson);

        $plain = [];
        foreach (['ben-odeyeyim', 'empty-speech-bubble', 'pipe', 'piping-hot'] as $name) {
            $plain[] = $id = $this->word();
            $this->clip($id, 'isolation');
            update_post_meta(get_post_thumbnail_id($id), '_wp_attached_file', "2026/05/$name.jpg");
        }
        $insets = [];
        foreach (['aunt-PIP-2026', 'parent-inset', 'picture_in_picture', 'pip'] as $name) {
            $insets[] = $id = $this->word();
            $this->clip($id, 'isolation');
            update_post_meta(get_post_thumbnail_id($id), '_wp_attached_file', "2026/05/$name.jpg");
        }
        $insets[] = $tagged = $this->word();
        $this->clip($tagged, 'isolation');
        $media = get_post_thumbnail_id($tagged);
        update_post_meta($media, '_ll_tools_picture_in_picture', '1');
        $insets[] = $alias = $this->word(['correct_clean' => 2], $this->lesson(7970));
        $this->clip($alias, 'isolation');
        set_post_thumbnail($alias, $media);
        update_user_meta(2, LL_TOOLS_USER_STARRED_META, $insets);
        $this->completeLlToolsSimulatedRequest();
        $this->assertEqualsCanonicalizing($plain, array_keys($this->rankedDeck()));
        $this->assertEqualsCanonicalizing($plain, array_column($this->request(['starter' => '1'])['data']['words'], 'id'));

        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $this->assertEqualsCanonicalizing($plain, array_column($this->request()['data']['words'], 'id'));
        foreach ([79402, 82353, 105235, 76132, 84009, 108182] as $id) {
            $this->assertTrue(ll_tools_word_rush_has_inset($id));
        }
        foreach ([79305, 79333, 79335, 75822, 82006] as $id) {
            $this->assertFalse(ll_tools_word_rush_has_inset($id));
        }
    }

    public function test_shuffled_pages_wrap_without_skips_or_repeats_and_advance_past_sparse_windows(): void
    {
        $ids = [];
        for ($i = 0; $i < 51; ++$i) {
            $id = $this->word();
            $this->clip($id, 'isolation');
            $ids[] = $id;
        }
        $this->completeLlToolsSimulatedRequest();
        $first = $this->request()['data'];
        $this->assertCount(48, $first['words']);
        $this->assertTrue($first['more']);
        $second = $this->request(['cursor' => $first['cursor']])['data'];
        $this->assertFalse($second['more']);
        $this->assertSame('', $second['cursor']);
        $this->assertEqualsCanonicalizing($ids, array_column(array_merge($first['words'], $second['words']), 'id'));

        // A late goal must outrank the page cap. Recording credit for it
        // during play must not shift the following page or deal it twice.
        $goal = end($ids);
        update_user_meta(2, ll_tools_wordset_level_daily_meta_key(), [
            'day' => ll_tools_wordset_level_day_start(time())->format('Y-m-d'),
            'goals' => [7970 => ['items' => [
                'working' => ['ids' => $ids, 'target' => 50],
                'hard' => ['ids' => [$goal], 'target' => 1],
            ]]],
        ]);
        $this->completeLlToolsSimulatedRequest();
        $first = $this->request()['data'];
        $this->assertSame($goal, $first['words'][0]['id']);
        $this->assertCount(48, $first['words']);
        ll_tools_process_progress_events_batch(2, [[
            'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'mode' => 'practice',
            'word_id' => $goal, 'wordset_id' => 7970, 'category_id' => $this->lesson, 'is_correct' => true,
        ]]);
        $this->completeLlToolsSimulatedRequest();
        $second = $this->request(['cursor' => $first['cursor']])['data'];
        $this->assertFalse($second['more']);
        $this->assertEqualsCanonicalizing($ids, array_column(array_merge($first['words'], $second['words']), 'id'));

        $last = end($ids);
        for ($i = 1; $i <= 193; ++$i) {
            $this->study($last + 5000 + $i, []);
        }
        $sparse = $this->request(['cursor' => "$last:$last"])['data'];
        $this->assertSame([], $sparse['words']);
        $this->assertTrue($sparse['more']);
        $next = $this->request(['cursor' => $sparse['cursor']])['data'];
        $this->assertCount(48, $next['words']);
        $this->assertTrue($next['more']);

        // Force the random pivot into a full window of rows with no media.
        // The board still supplies all eligible goals by ID, outside that window.
        $force = static fn(string $sql): string => str_contains($sql, 'ORDER BY word_id LIMIT 1 OFFSET')
            ? preg_replace('/OFFSET [0-9]+/', 'OFFSET 51', $sql) : $sql;
        add_filter('query', $force);
        try {
            $first = $this->request()['data'];
        } finally {
            remove_filter('query', $force);
        }
        $this->assertCount(48, $first['words']);
        $this->assertNotContains($goal, array_column($first['words'], 'id'));
        $this->assertGreaterThan(2, min(array_column($first['words'], 'game_priority')));
        $seen = array_column($first['words'], 'id');
        for ($page = $first, $i = 0; $page['more'] && $i < 4; ++$i) {
            $page = $this->request(['cursor' => $page['cursor']])['data'];
            array_push($seen, ...array_column($page['words'], 'id'));
        }
        $this->assertFalse($page['more']);
        $this->assertEqualsCanonicalizing($ids, $seen);
    }
}
