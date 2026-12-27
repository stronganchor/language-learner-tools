<?php
declare(strict_types=1);

final class ListeningGamesTest extends LL_Tools_TestCase
{
    private int $student;
    private int $ws;
    private int $cid;
    private int $lesson;
    private array $ids = [];
    private array $clips = [];
    private const VOICE = 42;

    protected function setUp(): void
    {
        parent::setUp();
        ll_tools_install_user_progress_schema();
        $this->student = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($this->student);
        $this->ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $this->cid = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($this->cid, $this->ws);
        update_term_meta($this->cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['bubble-pop']);
        update_term_meta($this->cid, 'll_quiz_prompt_type', 'audio');
        update_term_meta($this->cid, 'll_quiz_option_type', 'image');
        $this->lesson = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson', 'post_status' => 'publish',
            'meta_input' => [LL_TOOLS_VOCAB_LESSON_WORDSET_META => $this->ws, LL_TOOLS_VOCAB_LESSON_CATEGORY_META => $this->cid],
        ]);
        foreach (['isolation', 'introduction', 'question'] as $type) {
            if (!term_exists($type, 'recording_type')) {
                wp_insert_term($type, 'recording_type', ['slug' => $type]);
            }
        }
        for ($i = 0; $i < 7; $i++) { $this->ids[] = $this->word(); }
        $this->configure();
    }

    private function configure(array $overrides = []): void
    {
        update_term_meta($this->ws, 'll_tools_listening_games', $overrides + [
            'wordset' => $this->ws, 'speaker' => self::VOICE,
            'market' => [$this->cid], 'flight' => [$this->cid], 'decks' => [$this->cid => ['ids' => $this->ids]],
        ]);
    }

    private function clip(int $word, string $type, int $voice = self::VOICE): int
    {
        $audio = self::factory()->post->create([
            'post_type' => 'word_audio', 'post_parent' => $word, 'post_status' => 'publish',
        ]);
        update_post_meta($audio, 'audio_file_path', "/wp-content/uploads/flight-$word-$audio-$type.mp3");
        update_post_meta($audio, 'speaker_user_id', $voice);
        wp_set_post_terms($audio, [$type], 'recording_type');
        return $audio;
    }

    private function word(): int
    {
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        wp_set_post_terms($word, [$this->cid], 'word-category');
        wp_set_post_terms($word, [$this->ws], 'wordset');
        update_post_meta($word, 'word_translation', "Picture $word");
        $image = self::factory()->post->create([
            'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit',
        ]);
        update_post_meta($image, '_wp_attached_file', "2026/12/flight-$word.jpg");
        set_post_thumbnail($word, $image);
        foreach (['isolation', 'introduction'] as $type) {
            $this->clips[$word][$type] = $this->clip($word, $type);
        }
        return $word;
    }

    private function request(array $parameters = []): array
    {
        $post = $_POST;
        $request = $_REQUEST;
        $_REQUEST = $_POST = $parameters + [
            'nonce' => wp_create_nonce(is_user_logged_in() ? 'll_user_study' : 'll_wordset_guest_games_' . $this->ws),
            'wordset_id' => $this->ws, 'll_game_category' => $this->cid, 'game_slug' => 'flight',
        ];
        $stop = static fn() => static function (): void { throw new RuntimeException('wp_die'); };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $stop);
        ob_start();
        try {
            $prefix = is_user_logged_in() ? 'wp_ajax_' : 'wp_ajax_nopriv_';
            do_action($prefix . 'll_listening_flight_deck');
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

    public function test_flight_uses_reviewed_speaker_and_current_learner_only(): void
    {
        global $wpdb;
        [$fresh, $seen, $other_voice, $same_file, $mismatch] = $this->ids;
        $unreviewed = $this->word();
        $this->clip($fresh, 'question');
        $this->clip($fresh, 'introduction', 7);
        update_post_meta($this->clips[$other_voice]['introduction'], 'speaker_user_id', 7);
        update_post_meta($this->clips[$same_file]['introduction'], 'audio_file_path',
            get_post_meta($this->clips[$same_file]['isolation'], 'audio_file_path', true));
        update_post_meta($this->clips[$mismatch]['isolation'], 'recording_text', 'Different word');
        update_post_meta($this->clips[$fresh]['isolation'], '_ll_quiz_blocked_option_word_ids', [$seen]);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $now = gmdate('Y-m-d H:i:s');
        foreach ([$fresh => $other, $seen => $this->student] as $id => $uid) {
            $wpdb->insert(ll_tools_user_progress_table_names()['words'], [
                'user_id' => $uid, 'word_id' => $id, 'first_seen_at' => $now, 'last_seen_at' => $now, 'updated_at' => $now,
            ]);
        }
        $result = $this->request(['user_id' => $other, 'speaker' => 7, 'ids' => [$unreviewed]]);
        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['progress_known']);
        $game = $result['data']['game'];
        $this->assertSame([$this->cid], $game['category_ids']);
        $words = array_column($game['words'], null, 'id');
        $this->assertSame(array_values(array_diff($this->ids, [$mismatch])), array_keys($words));
        $this->assertTrue($words[$fresh]['is_new']);
        $this->assertFalse($words[$seen]['is_new']);
        $this->assertSame('', $words[$other_voice]['introduction']);
        $this->assertSame('', $words[$same_file]['introduction']);
        $word = $words[$fresh];
        $this->assertSame([$this->ws], $word['wordset_ids']);
        $this->assertSame($this->cid, $word['category_id']);
        $this->assertNotEmpty($word['category_name']);
        $this->assertArrayHasKey('option_image_keys', $word);
        $clips = array_column($word['audio_files'], null, 'recording_type');
        $this->assertSame([$seen], $clips['isolation']['option_blocked_ids']);
        foreach (['isolation' => 'audio', 'introduction' => 'introduction', 'question' => 'question'] as $type => $key) {
            $this->assertSame($word[$key], $clips[$type]['url']);
            $this->assertStringEndsWith("-$type.mp3", $word[$key]);
            $this->assertArrayNotHasKey('speaker_user_id', $clips[$type]);
        }
        $this->assertStringContainsString('-' . $this->clips[$fresh]['introduction'] . '-', $word['introduction']);
        $this->assertSame([], ll_tools_get_user_word_progress_rows($this->student, [$fresh]));
        ll_tools_save_user_study_goals(['placement_known_category_ids' => [$this->cid]], $this->student);
        $known = $this->request()['data']['game']['words'];
        $this->assertSame([], array_filter(array_column($known, 'is_new')));
    }

    public function test_guest_flight_requires_a_public_reviewed_lesson_and_has_no_account_state(): void
    {
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $guest = $this->request();
        $this->assertTrue($guest['success']);
        $this->assertFalse($guest['data']['progress_known']);
        $this->assertSame(array_fill(0, 7, null), array_column($guest['data']['game']['words'], 'is_new'));
        foreach ([
            ['nonce' => 'bad'], ['nonce' => wp_create_nonce('ll_wordset_guest_games_999999')],
            ['ll_game_category' => []], ['ll_game_category' => 0], ['ll_game_category' => $this->cid + 1],
            ['game_slug' => 'bubble-pop'], ['wordset_id' => -1], ['ll_level_game' => 'flight'], ['test_id' => 7],
        ] as $invalid) {
            $this->assertFalse($this->request($invalid)['success']);
        }
        $this->configure(['flight' => []]);
        $this->assertFalse($this->request()['success']);
        $this->configure(['wordset' => $this->ws + 1]);
        $this->assertFalse($this->request()['success']);
        $this->configure();
        wp_update_post(['ID' => $this->lesson, 'post_password' => 'secret']);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse($this->request()['success']);
    }

    public function test_reviewed_ids_cannot_bypass_current_media_and_course_restrictions(): void
    {
        $extra = [];
        for ($i = 0; $i < 5; $i++) { $extra[] = $this->word(); }
        $this->configure(['decks' => [$this->cid => ['ids' => array_merge($this->ids, $extra)]]]);
        wp_update_post(['ID' => $extra[0], 'post_password' => 'protected']);
        wp_update_post(['ID' => get_post_thumbnail_id($extra[1]), 'post_status' => 'private']);
        wp_update_post(['ID' => $this->clips[$extra[2]]['isolation'], 'post_password' => 'secret']);
        wp_set_post_terms($extra[3], [self::factory()->term->create(['taxonomy' => 'word-category'])], 'word-category');
        wp_set_post_terms($extra[4], [self::factory()->term->create(['taxonomy' => 'wordset'])], 'wordset', true);
        $this->assertSame($this->ids, array_column($this->request()['data']['game']['words'], 'id'));
        ll_tools_save_user_study_goals(['ignored_category_ids' => [$this->cid]], $this->student);
        $this->assertFalse($this->request()['success']);
        $this->assertFalse($this->request(['nonce' => 'invalid'])['success']);
    }

    public function test_reviewed_allowlist_stays_bounded_and_never_expands_on_invalid_input(): void
    {
        $deck = static fn(array $ids) => ll_tools_listening_reviewed_deck(['decks' => [9 => ['ids' => $ids]]], 9);
        $this->assertSame(range(1, 50), $deck(range(1, 70))['ids']);
        $this->assertNull($deck([-1, '7wrong', 2, 2, 3, 4, 5, 6]));
        $this->assertSame([], ll_tools_game_learning_ids($this->ws, $this->cid, 0, 0, [], []));
        $this->assertSame([], ll_tools_game_learning_rows($this->ws, $this->cid, $this->student, []));
        $this->configure(['speaker' => '42wrong']);
        $this->assertFalse($this->request()['success']);
        $this->configure(['decks' => [$this->cid => ['ids' => $this->ids, 'colors' => [$this->ids[0] => '#f0aabb']]]]);
        $this->assertFalse($this->request()['success']);
        $this->configure();
        update_term_meta($this->cid, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse($this->request()['success']);
    }
}
