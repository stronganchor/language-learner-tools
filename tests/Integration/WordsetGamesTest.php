<?php
declare(strict_types=1);

final class LL_Tools_Lineup_Order_Tail_Sentinel implements JsonSerializable
{
    public function jsonSerialize(): mixed
    {
        throw new RuntimeException('The bounded Line-Up reader reached the unscanned saved-order suffix.');
    }
}

final class WordsetGamesTest extends LL_Tools_TestCase
{
    /** @var array<string,mixed> */
    private $getBackup = [];

    /** @var array<string,mixed> */
    private $serverBackup = [];
    private array $speakingFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getBackup = $_GET;
        $this->serverBackup = $_SERVER;
        if (function_exists('ll_tools_install_user_progress_schema')) {
            ll_tools_install_user_progress_schema();
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->speakingFiles as $file) {
            wp_delete_file($file);
        }
        $_GET = $this->getBackup;
        $_SERVER = $this->serverBackup;
        set_query_var('ll_wordset_view', null);
        set_query_var('ll_wordset_page', null);
        unset($GLOBALS['ll_tools_vocab_lesson_request']);
        parent::tearDown();
    }

    public function test_private_demos_remain_owner_only_and_unscoped_catalogs_never_get_the_public_games(): void
    {
        $term = get_term(self::factory()->term->create(['taxonomy' => 'wordset']), 'wordset');
        $term->term_id = 7970;
        $term->slug = 'bingol-merkez';
        $admin = self::factory()->user->create(['role' => 'administrator']);
        if ($admin === 2) {
            $admin = self::factory()->user->create(['role' => 'administrator']);
        }
        $site = static fn() => 'https://zazacaogren.com/';
        add_filter('home_url', $site);
        try {
            foreach ([0, $admin] as $id) {
                wp_set_current_user($id);
                $_GET['ll_demo'] = 'do-what-i-say';
                ob_start();
                ll_tools_render_game_demos($term, false);
                $this->assertSame('', ob_get_clean());
                foreach (['hungry-monsters', 'dragon-hatchery', 'do-what-i-say', 'word-rush', 'village', 'family-tree'] as $slug) {
                    $_GET['ll_game'] = $slug;
                    $this->assertFalse(ll_tools_game_demos_allowed($term));
                    $this->assertFalse(ll_tools_wordset_games_guest_can_play($slug));
                    $this->assertArrayNotHasKey($slug, ll_tools_wordset_games_shell_catalog());
                    ll_tools_enqueue_game_demos($term);
                    $this->assertFalse(wp_script_is('ll-' . $slug, 'enqueued'));
                    $this->assertFalse(wp_style_is('ll-' . $slug . '-css', 'enqueued'));
                }
            }
        } finally {
            remove_filter('home_url', $site);
        }
    }

    public function test_do_what_i_say_is_an_owner_preview_outside_the_launch_catalog(): void
    {
        // Seed the two IDs used by the site-specific preview gate in the test database.
        $fixture = static fn(array $data): array => ['ID' => 2] + $data;
        add_filter('wp_pre_insert_user_data', $fixture);
        try {
            $owner = self::factory()->user->create(['role' => 'administrator']);
        } finally {
            remove_filter('wp_pre_insert_user_data', $fixture);
        }
        [$ws, $student] = $this->createBingolPictureFixture();
        $term = get_term($ws, 'wordset');
        wp_set_current_user($owner);
        $this->assertFalse(ll_tools_game_demos_allowed($term));
        $site = static fn(): string => 'https://zazacaogren.com/';
        add_filter('home_url', $site);
        try {
            $this->assertTrue(ll_tools_game_demos_allowed($term));
            $other = self::factory()->term->create(['taxonomy' => 'wordset']);
            $this->assertFalse(ll_tools_game_demos_allowed(get_term($other, 'wordset')));
            ob_start();
            ll_tools_render_game_demos($term, false);
            $html = ob_get_clean();
            $this->assertStringContainsString('data-ll-demo-card="do-what-i-say"', $html);
            $this->assertStringNotContainsString('word-rush', $html);
            $this->assertStringNotContainsString('data-ll-demo-card="village"', $html);
            $this->assertArrayNotHasKey('village', ll_tools_wordset_games_shell_catalog(false, $owner, $ws));
            $this->assertFalse(ll_tools_wordset_games_guest_can_play('village', $ws));
            $this->assertArrayHasKey('word-rush', ll_tools_wordset_games_shell_catalog(false, $owner, $ws));
            // Word Rush launches its own paged deck, never the fixed-pool launch action.
            $this->assertNull(ll_tools_wordset_games_build_launch_entry('word-rush', $ws, $owner));
            $this->assertTrue(ll_tools_wordset_games_guest_can_play('word-rush', $ws));
            $this->assertStringContainsString('media/do-what-i-say/card.webp', $html);
            $this->assertStringContainsString('data-ll-demo-play', $html);
            $this->assertStringNotContainsString('data-ll-wordset-game-launch', $html);
            $this->assertArrayNotHasKey('do-what-i-say', ll_tools_wordset_games_shell_catalog(false, $owner, $ws));
            $this->assertNull(ll_tools_wordset_games_build_launch_entry('do-what-i-say', $ws, $owner));
            $this->assertFalse(ll_tools_wordset_games_guest_can_play('do-what-i-say', $ws));
            wp_set_current_user($student);
            $this->assertFalse(ll_tools_game_demos_allowed($term));
        } finally {
            remove_filter('home_url', $site);
        }
    }

    private function createBingolPictureFixture(): array
    {
        $fixture = static fn(array $data): array => ['term_id' => 7970] + $data;
        add_filter('wp_insert_term_data', $fixture);
        try {
            $ws = self::factory()->term->create(['taxonomy' => 'wordset', 'slug' => 'bingol-merkez']);
        } finally {
            remove_filter('wp_insert_term_data', $fixture);
        }
        delete_term_meta($ws, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        $user = self::factory()->user->create(['role' => 'subscriber']);
        update_term_meta($ws, 'll_wordset_has_gender', 1);
        update_term_meta($ws, 'll_wordset_gender_options', ['masculine', 'feminine']);
        $cid = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Kitchen']);
        ll_tools_set_category_wordset_owner($cid, $ws);
        update_term_meta($cid, 'll_quiz_prompt_type', 'audio');
        update_term_meta($cid, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($cid, ['bubble-pop']);
        $ids = [];
        foreach (['Spoon', 'Plate', 'Cup', 'Pot', 'Fork'] as $i => $label) {
            $clips = ['isolation' => $label, 'introduction' => 'This is ' . $label];
            if ($i !== 3) { $clips['question'] = $label . ($i % 2 ? ' ha ça da?' : ' ho ça da?'); }
            $id = $ids[] = $this->createWordWithGameMedia($label, $label, $cid, $ws, true, $clips);
            if ($i !== 2) { update_post_meta($id, 'll_grammatical_gender', $i % 2 ? 'feminine' : 'masculine'); }
            if ($i === 4) { wp_update_post(['ID' => $id, 'post_password' => 'protected']); }
        }
        $this->completeLlToolsSimulatedRequest();
        return [$ws, $user, $cid, $ids];
    }

    public function test_family_tree_uses_only_visible_media_on_published_courses(): void
    {
        $fixture = static fn(array $data): array => ['ID' => 2] + $data;
        add_filter('wp_pre_insert_user_data', $fixture);
        try {
            $owner = self::factory()->user->create(['role' => 'administrator']);
        } finally {
            remove_filter('wp_pre_insert_user_data', $fixture);
        }
        [$ws, $student, $category, $ids] = $this->createBingolPictureFixture();
        $other = self::factory()->term->create(['taxonomy' => 'wordset']);
        $otherCategory = self::factory()->term->create(['taxonomy' => 'word-category']);
        $foreign = $this->createWordWithGameMedia('Foreign', 'Foreign', $otherCategory, $other, true, ['isolation' => 'Foreign']);
        $term = get_term($ws, 'wordset');
        $image = $this->createImageAttachment('family.jpg');
        foreach ([$image, get_post_thumbnail_id($ids[0])] as $attachment) {
            wp_update_attachment_metadata($attachment, [
                'width' => 1024, 'height' => 1024, 'file' => get_post_meta($attachment, '_wp_attached_file', true),
            ]);
        }
        $takes = [];
        foreach (ll_tools_wordset_games_get_word_audio_posts($ids[0]) as $take) {
            $takes[ll_tools_wordset_games_get_audio_recording_type($take)] = $take->ID;
        }
        wp_update_post(['ID' => $takes['question'], 'post_password' => 'hidden']);
        $cue = ['from' => 'child', 'to' => ['myDad'], 'word' => $ids[0], 'kind' => 'isolation', 'group' => 'dad'];
        $graph = [
            'people' => [
                'child' => ['x' => 0, 'y' => 0, 'attachment' => $image],
                'myDad' => ['x' => -1, 'y' => -1, 'photo' => $ids[0], 'crop' => [50, 30, 40], 'image' => 'bad-url'],
            ],
            'speakers' => ['child'],
            'families' => [['parents' => ['myDad'], 'children' => ['child'], 'kind' => 'step']],
            'cues' => [
                ['recording' => $takes['isolation'], 'audio' => 'bad-url'] + $cue,
                ['from' => 'myDad', 'to' => ['child'], 'kind' => 'introduction', 'tourOnly' => true] + $cue,
                ['kind' => 'question'] + $cue,
                ['word' => $foreign] + $cue,
                ['word' => $ids[4]] + $cue,
                ['recording' => $takes['introduction']] + $cue,
                ['word' => $ids[1], 'recording' => $takes['isolation']] + $cue,
            ],
        ];
        $site = static fn(): string => 'https://zazacaogren.com/';
        add_filter('home_url', $site);
        try {
            wp_set_current_user($owner);
            $this->assertSame([], ll_tools_family_tree_config($term));
            update_term_meta($ws, 'll_tools_family_tree', $graph);
            $this->assertSame([], ll_tools_family_tree_config($term));
            $this->publishGameLesson($ws, $category);
            update_term_meta($ws, 'll_tools_lesson_activities', ['family-tree' => ['categories' => [$category]]]);
            $this->assertSame([], ll_tools_lesson_activities_for_category($ws, $category));
            update_term_meta($ws, 'll_tools_family_tree_live', '1');
            $tree_links = ll_tools_lesson_activities_for_category($ws, $category);
            $this->assertSame(['family-tree'], array_column($tree_links, 'id'));
            $this->assertStringContainsString('ll_game=family-tree', $tree_links[0]['url']);
            $this->assertSame([], ll_tools_lesson_activities_for_category($ws, $otherCategory));
            $data = ll_tools_family_tree_config($term);
            $this->assertSame(['child'], $data['speakers']);
            $this->assertSame($graph['families'], $data['families']);
            $this->assertStringEndsWith('family.jpg', $data['people']['child']['image']);
            $this->assertStringEndsWith('spoon.jpg', $data['people']['myDad']['image']);
            $this->assertSame([$takes['isolation'], $takes['introduction']], array_column($data['cues'], 'recording'));
            $this->assertSame('Spoon', $data['cues'][0]['label']);
            $this->assertStringEndsWith('spoon-isolation.mp3', $data['cues'][0]['audio']);
            $this->assertTrue($data['cues'][1]['tourOnly']);
            $this->assertArrayNotHasKey('family-tree', ll_tools_wordset_games_shell_catalog(false, $owner, $ws));
            $scripts = wp_scripts();
            $styles = wp_styles();
            unset($GLOBALS['wp_scripts'], $GLOBALS['wp_styles']);
            try {
                ll_tools_enqueue_game_demos($term);
                $this->assertNotContains('ll-family-tree', wp_scripts()->registered['ll-wordset-game-demos']->deps);
                $this->assertTrue(ll_tools_family_tree_enqueue($term));
                $this->assertTrue(wp_style_is('ll-family-tree-css', 'enqueued'));
                $localized = (string) wp_scripts()->get_data('ll-family-tree-launch', 'data');
                preg_match('/var LLToolsFamilyTree = (\{.*\});/s', $localized, $matches);
                $demo = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
                $this->assertSame($data['cues'], $demo['data']['cues']);
                $this->assertSame(trim(file_get_contents(LL_TOOLS_BASE_PATH . 'media/practice-symbol.svg')), $demo['practiceIcon']);
                $this->assertSame(LL_TOOLS_BASE_URL . 'media/right-answer.mp3?ver=2', $demo['correctSoundUrl']);
                $this->assertSame(LL_TOOLS_BASE_URL . 'media/wrong-answer.mp3?ver=2', $demo['wrongSoundUrl']);
                $this->assertStringContainsString('%d', $demo['text']['person']);
                ob_start();
                ll_tools_render_game_demos($term, false);
                $this->assertStringNotContainsString('data-ll-demo-card="family-tree"', ob_get_clean());
                $shell = ll_tools_render_wordset_games_shell([
                    'wordset_term' => $term, 'is_study_user' => true,
                    'games_catalog' => ll_tools_wordset_games_shell_catalog(false, $owner, $ws),
                ]);
                $this->assertSame(1, substr_count($shell, 'data-ll-family-tree-card'));
                $this->assertNotFalse(strrpos($shell, 'data-ll-wordset-game-card'));
                $this->assertGreaterThan(strrpos($shell, 'data-ll-wordset-game-card'), strpos($shell, 'data-ll-family-tree-card'));
                ob_start();
                ll_tools_family_tree_render_card(get_term($other, 'wordset'));
                $this->assertSame('', ob_get_clean());
            } finally {
                $GLOBALS['wp_scripts'] = $scripts;
                $GLOBALS['wp_styles'] = $styles;
            }
            foreach ([0, $student] as $uid) {
                wp_set_current_user($uid);
                $this->assertSame($data['cues'], ll_tools_family_tree_config($term)['cues']);
            }
            update_post_meta($takes['isolation'], 'recording_text', 'Unreviewed text');
            update_post_meta($takes['isolation'], 'll_auto_transcription_review_fields', ['recording_text' => true]);
            $this->assertSame(get_post_field('post_title', $ids[0]), ll_tools_family_tree_config($term)['cues'][0]['label']);
            update_term_meta($ws, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
            $this->completeLlToolsSimulatedRequest();
            $this->assertSame([], ll_tools_family_tree_config($term));
            delete_term_meta($ws, LL_TOOLS_WORDSET_VISIBILITY_META_KEY);
            update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
            $this->completeLlToolsSimulatedRequest();
            $this->assertSame([], ll_tools_family_tree_config($term));
            delete_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY);
            $this->completeLlToolsSimulatedRequest();
            wp_set_current_user($owner);
            $graph['cues'] = [$graph['cues'][0]];
            update_term_meta($ws, 'll_tools_family_tree', $graph);
            $this->assertCount(1, ll_tools_family_tree_config($term)['cues']);
            wp_update_post(['ID' => $takes['isolation'], 'post_status' => 'draft']);
            $this->assertSame([], ll_tools_family_tree_config($term));
            $graph['cues'] = [['word' => $ids[1]] + $cue];
            $graph['people']['myDad']['photo'] = $foreign;
            update_term_meta($ws, 'll_tools_family_tree', $graph);
            $this->assertSame([], ll_tools_family_tree_config($term));
        } finally {
            remove_filter('home_url', $site);
        }
    }

    public function test_family_tree_rejects_dangling_or_oversized_maps_before_loading_media(): void
    {
        $graph = [
            'people' => [
                'a' => ['x' => 0, 'y' => 0, 'photo' => 1],
                'b' => ['x' => 1, 'y' => 0, 'photo' => 2],
                'c' => ['x' => 1, 'y' => 1, 'photo' => 3],
                'd' => ['x' => 0, 'y' => 1, 'photo' => 4],
            ],
            'speakers' => ['a'],
            'families' => [['parents' => ['a', 'b'], 'kind' => 'engaged']],
            'cues' => [['word' => 1, 'from' => 'a', 'to' => ['b', 'c'], 'kind' => 'isolation', 'group' => 'family']],
        ];
        $this->assertTrue(ll_tools_family_tree_graph($graph)['cues'][0]['tourOnly']);
        $graph['cues'][0]['alsoFrom'] = 'd';
        $graph['cues'][] = ['to' => ['b']] + $graph['cues'][0];
        $cues = ll_tools_family_tree_graph($graph)['cues'];
        $this->assertSame(['d', 'd'], array_column($cues, 'alsoFrom'));
        $this->assertSame([true, false], array_column($cues, 'tourOnly'));
        foreach (['a', 'b', 'c', 'x', ['d'], null] as $invalid) {
            $bad = $graph;
            $bad['cues'][0]['alsoFrom'] = $invalid;
            $this->assertSame([], ll_tools_family_tree_graph($bad));
        }
        $this->assertSame([], ll_tools_family_tree_graph(['speakers' => ['x']] + $graph));
        $this->assertSame([], ll_tools_family_tree_graph(['cues' => array_fill(0, 401, $graph['cues'][0])] + $graph));
        $graph['cues'][0]['to'][] = 'x';
        $this->assertSame([], ll_tools_family_tree_graph($graph));
    }

    public function test_bingol_public_games_use_visible_reviewed_words_without_exposing_other_demos(): void
    {
        [$ws, $user, $cid, $ids] = $this->createBingolPictureFixture();
        wp_set_current_user(0);
        $this->assertNull(ll_tools_wordset_games_build_launch_entry('hungry-monsters', $ws));
        $this->assertNull(ll_tools_wordset_games_build_launch_entry('dragon-hatchery', $ws));
        $this->assertArrayNotHasKey('word-rush', ll_tools_wordset_games_shell_catalog(false, 0, $ws));
        $site = static fn(): string => 'https://zazacaogren.com/';
        add_filter('home_url', $site);
        try {
            foreach ([0, $user] as $uid) {
                wp_set_current_user($uid);
                $catalog = ll_tools_wordset_games_build_catalog($ws, $uid, false);
                $this->assertFalse(ll_tools_game_demos_allowed(get_term($ws, 'wordset')));
                $this->assertArrayHasKey('word-rush', ll_tools_wordset_games_shell_catalog(false, $uid, $ws));
                $this->assertTrue(ll_tools_wordset_games_guest_can_play('word-rush', $ws));
                foreach (['hungry-monsters' => [$ids[0], $ids[1], $ids[3]], 'dragon-hatchery' => array_slice($ids, 0, 3)] as $slug => $expected) {
                    $this->assertTrue(ll_tools_wordset_games_guest_can_play($slug, $ws));
                    $this->assertTrue($catalog[$slug]['payload_deferred']);
                    $this->assertSame([], $catalog[$slug]['words']);
                    $this->assertSame(3, $catalog[$slug]['available_word_count'], $slug);
                    $_REQUEST = $_POST = [
                        'wordset_id' => $ws, 'game_slug' => $slug,
                        'nonce' => wp_create_nonce($uid ? 'll_user_study' : 'll_wordset_guest_games_' . $ws),
                    ];
                    $response = $this->runJsonEndpoint('ll_tools_wordset_games_launch_ajax');
                    $this->assertTrue($response['success']);
                    $entry = $response['data']['game'];
                    $this->assertTrue($entry['launchable']);
                    $this->assertEqualsCanonicalizing($expected, array_column($entry['words'], 'id'));
                    foreach ($entry['words'] as $word) {
                        $this->assertNotEmpty($word['intro']);
                        $this->assertNotEmpty($word['audio']);
                        if ($slug === 'dragon-hatchery') {
                            $this->assertNotEmpty($word['question']);
                        } else {
                            $this->assertContains($word['gender'], ['masculine', 'feminine']);
                        }
                    }
                }
            }
            $offline = ll_tools_wordset_games_build_catalog($ws, $user, true, [$cid]);
            $this->assertArrayNotHasKey('hungry-monsters', $offline);
            $this->assertArrayNotHasKey('dragon-hatchery', $offline);
            $this->assertArrayNotHasKey('word-rush', $offline);
            wp_set_current_user(0);
            update_term_meta($ws, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
            $this->assertFalse(ll_tools_wordset_games_guest_can_play('word-rush', $ws));
            $this->assertArrayNotHasKey('word-rush', ll_tools_wordset_games_shell_catalog(false, 0, $ws));
            $this->assertNull(ll_tools_wordset_games_build_launch_entry('hungry-monsters', $ws));
            $this->assertNull(ll_tools_wordset_games_build_launch_entry('dragon-hatchery', $ws));
        } finally {
            remove_filter('home_url', $site);
            $_REQUEST = $_POST = [];
        }
    }

    public function test_bingol_guest_games_page_enqueues_word_rush_without_private_demo_assets_or_deck_data(): void
    {
        [$ws] = $this->createBingolPictureFixture();
        wp_set_current_user(0);
        // Simulate a new page without carrying its catalog assets into child homes.
        $scripts = wp_scripts();
        $styles = wp_styles();
        unset($GLOBALS['wp_scripts'], $GLOBALS['wp_styles']);
        $site = static fn(): string => 'https://zazacaogren.com/';
        add_filter('home_url', $site);
        try {
            set_query_var('ll_wordset_page', 'bingol-merkez');
            set_query_var('ll_wordset_view', 'games');
            $html = ll_tools_render_wordset_page_content($ws);
            $this->assertSame(1, substr_count($html, 'data-game-slug="word-rush"'));
            $this->assertStringContainsString('media/game-preview-word-rush.webp', $html);
            $this->assertStringNotContainsString('data-ll-game-demos', $html);
            $this->assertFalse(wp_script_is('ll-wordset-game-demos', 'enqueued'));
            $this->assertTrue(wp_style_is('ll-word-rush-css', 'enqueued'));
            $this->assertContains('ll-word-rush', wp_scripts()->registered['ll-wordset-games-js']->deps);
            $localized = (string) wp_scripts()->get_data('ll-wordset-pages-js', 'data');
            preg_match('/var llWordsetPageData = (\{.*\});/s', $localized, $matches);
            $games = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR)['games'];
            $this->assertSame(wp_create_nonce('ll_tools_word_rush_deck'), $games['wordRush']['nonce']);
            $this->assertSame($games['catalog']['word-rush']['title'], $games['wordRush']['text']['title']);
            $this->assertArrayNotHasKey('words', $games['wordRush']);
        } finally {
            $GLOBALS['wp_scripts'] = $scripts;
            $GLOBALS['wp_styles'] = $styles;
            remove_filter('home_url', $site);
        }
    }

    public function test_bingol_monster_pool_reserves_both_genders_before_the_launch_cap(): void
    {
        $cards = [];
        foreach (range(1, 60) as $id) {
            $cards[] = [
                'id' => $id, 'image' => $id . '.jpg',
                'gender' => $id <= 40 ? 'masculine' : 'feminine',
            ];
        }
        $this->assertSame([], ll_tools_bingol_monster_pool(array_slice($cards, 0, 40)));
        $this->assertSame(
            array_merge(range(1, 18), range(41, 58)),
            array_column(ll_tools_bingol_monster_pool($cards), 'id')
        );

        // A scarce gender beyond the cutoff can share a picture with a
        // higher-ranked word. Include the picture only once, even across sizes.
        $cards[0]['image_attachment_id'] = $cards[40]['image_attachment_id'] = 45;
        $cards[2]['image'] = $cards[1]['image'];
        $this->assertSame(
            array_merge([2], range(4, 35), range(41, 43)),
            array_column(ll_tools_bingol_monster_pool(array_slice($cards, 0, 43)), 'id')
        );
    }

    public function test_bingol_monsters_requires_both_genders_at_catalog_and_launch(): void
    {
        [$ws, , , $ids] = $this->createBingolPictureFixture();
        update_post_meta($ids[0], 'll_grammatical_gender', 'feminine');
        $this->completeLlToolsSimulatedRequest();
        wp_set_current_user(0);
        $site = static fn(): string => 'https://zazacaogren.com/';
        add_filter('home_url', $site);
        try {
            $catalog = ll_tools_wordset_games_build_catalog($ws, 0, false);
            $this->assertFalse($catalog['hungry-monsters']['launchable']);
            $this->assertTrue($catalog['dragon-hatchery']['launchable']);
            $entry = ll_tools_wordset_games_build_launch_entry('hungry-monsters', $ws);
            $this->assertFalse($entry['launchable']);
            $this->assertSame([], $entry['words']);
        } finally {
            remove_filter('home_url', $site);
        }
    }

    public static function monsterAges(): array
    {
        return [
            'legacy pre-reader' => ['0-4', null, false],
            'age three' => ['0-4', 3, false],
            'age four' => ['0-4', 4, true],
            'ages five through nine' => ['5-9', null, true],
            'age nine' => ['5-9', 9, true],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('monsterAges')]
    public function test_bingol_child_monsters_shortcut_and_launch(string $range, ?int $age, bool $allowed): void
    {
        [$ws, $child, $cid, $ids] = $this->createBingolPictureFixture();
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, $range));
        if ($age !== null) {
            $this->assertIsArray(ll_tools_family_set_child_birth_year($parent, $child, ll_tools_family_current_year() - $age));
        }
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$ids[3]]]);
        wp_set_current_user($child);
        $site = static fn(): string => 'https://zazacaogren.com/';
        add_filter('home_url', $site);
        try {
            $term = get_term($ws, 'wordset');
            $this->assertSame([], ll_tools_gender_game_gender_options($term));
            $this->assertSame([], ll_tools_gender_game_word_candidates($term, $cid, $ids));
            $this->assertFalse(ll_tools_game_demos_allowed($term));
            set_query_var('ll_wordset_page', $term->slug);
            set_query_var('ll_wordset_view', '');
            $home = ll_tools_render_wordset_page_content($ws);
            $this->assertSame($allowed, str_contains($home, 'data-ll-young-hungry-monsters'));
            $this->assertSame($allowed, wp_style_is('ll-hungry-monsters-css', 'enqueued'));
            $this->assertSame($allowed, in_array('ll-hungry-monsters', wp_scripts()->registered['ll-wordset-games-js']->deps, true));
            $config = (string) wp_scripts()->get_data('ll-wordset-pages-js', 'data');
            $this->assertSame($allowed, str_contains($config, '"hungryMonsters":'));
            $catalog = ll_tools_wordset_games_build_catalog($ws, $child, false);
            $this->assertSame($allowed, isset($catalog['hungry-monsters']));
            $_REQUEST = $_POST = [
                'wordset_id' => $ws, 'game_slug' => 'hungry-monsters', 'nonce' => wp_create_nonce('ll_user_study'),
            ];
            $response = $this->runJsonEndpoint('ll_tools_wordset_games_launch_ajax');
            $this->assertSame($allowed, $response['success']);
            if ($allowed) {
                $game = $response['data']['game'];
                $this->assertTrue($game['launchable']);
                $this->assertEqualsCanonicalizing([$ids[0], $ids[1]], array_column($game['words'], 'id'));
            }
        } finally {
            remove_filter('home_url', $site);
            $_REQUEST = $_POST = [];
        }
    }

    public function test_picture_games_cache_only_local_mislabeled_wav_recordings(): void
    {
        $dir = get_temp_dir() . 'll-demo-' . wp_generate_uuid4();
        $uploads = ['basedir' => $dir, 'baseurl' => 'https://example.test/uploads'];
        $url = $uploads['baseurl'] . '/word.mp3';
        $source = $dir . '/word.mp3';
        $wav = 'RIFF' . pack('V', 36) . 'WAVE' . str_repeat("\0", 32);
        $this->assertTrue(wp_mkdir_p($dir));
        try {
            file_put_contents($source, str_repeat('MP3', 40));
            $this->assertSame($url, ll_tools_game_demo_audio_url($url, $uploads));
            file_put_contents($source, $wav);
            clearstatcache(true, $source);
            $other = 'https://elsewhere.test/uploads/word.mp3';
            $this->assertSame($other, ll_tools_game_demo_audio_url($other, $uploads));
            $fixed = ll_tools_game_demo_audio_url($url, $uploads);
            $this->assertStringEndsWith('.wav', $fixed);
            $this->assertSame($fixed, ll_tools_game_demo_audio_url($url, $uploads));
            $this->assertSame($wav, file_get_contents(str_replace($uploads['baseurl'], $dir, $fixed)));
            $this->assertSame($wav, file_get_contents($source));
        } finally {
            foreach (glob($dir . '/ll-tools-game-audio/*.wav') as $file) {
                unlink($file);
            }
            if (is_dir($dir . '/ll-tools-game-audio')) {
                rmdir($dir . '/ll-tools-game-audio');
            }
            unlink($source);
            rmdir($dir);
        }
    }

    public function test_monster_cues_require_matching_isolation_and_introduction_recordings(): void
    {
        $word = [
            'id' => 12, 'image' => 'cat.webp', 'title' => 'Cat',
            'audio_files' => [['url' => 'cat.mp3', 'recording_type' => 'isolation', 'option_blocked_ids' => [13]]],
        ];
        $clips = [
            'isolation' => ['url' => 'cat.mp3', 'text' => 'Pısing'],
            'question' => ['url' => 'question.mp3'],
        ];
        $this->assertSame([], ll_tools_game_demo_word($word, 'feminine', $clips));
        $clips['introduction'] = ['url' => 'intro.mp3'];
        $card = ll_tools_game_demo_word($word, 'feminine', $clips);
        $this->assertSame('intro.mp3', $card['intro']);
        $this->assertSame('cat.mp3', $card['audio']);
        $this->assertSame('', $card['question']);
        $clips['question']['text'] = 'Pısing HA ça da?';
        $this->assertSame('question.mp3', ll_tools_game_demo_word($word, 'feminine', $clips)['question']);
        $this->assertSame('', ll_tools_game_demo_word($word, 'masculine', $clips)['question']);
        foreach (['hane', 'Şaha', 'êha', 'haş', 'ho ha', 'ha2', 'ha_lık', 'Pısing ça da?'] as $false_cue) {
            $clips['question']['text'] = $false_cue;
            $this->assertSame('', ll_tools_game_demo_word($word, 'feminine', $clips)['question']);
        }
        $clips['question']['text'] = 'Dik (ho) ça da?';
        $this->assertSame('question.mp3', ll_tools_game_demo_word($word, 'masculine', $clips)['question']);
        $this->assertSame([13], $card['audio_files'][0]['option_blocked_ids']);
        $this->assertSame([], ll_tools_game_demo_word($word, 'other', $clips));
        $this->assertSame([], ll_tools_game_demo_word($word + ['grammatical_plurality' => 'Plural'], 'feminine', $clips));
        $clips['isolation']['url'] = 'wrong-word.mp3';
        $this->assertSame([], ll_tools_game_demo_word($word, 'feminine', $clips));
    }

    public function test_dragon_uses_an_exact_question_without_requiring_a_singular_gender_or_hint(): void
    {
        $word = [
            'id' => 32, 'title' => 'Windows', 'image' => 'windows.webp', 'grammatical_plurality' => 'plural',
            'audio_files' => [
                ['url' => 'word.wav', 'recording_type' => 'isolation'],
                ['url' => 'ask.wav', 'recording_type' => 'question', 'option_blocked_ids' => [41]],
            ],
        ];
        $clips = [
            'isolation' => ['url' => 'word.wav', 'text' => 'Windows'],
            'introduction' => ['url' => 'intro.wav'],
            'question' => ['url' => 'ask.wav', 'text' => 'Where are the windows?'],
        ];
        $this->assertSame([], ll_tools_game_demo_word($word, '', $clips));
        $dragon = ll_tools_game_demo_card($word, $clips, true);
        $this->assertSame('ask.wav', $dragon['question']);
        $this->assertSame([41], $dragon['audio_files'][1]['option_blocked_ids']);
        $this->assertSame([], ll_tools_game_demo_card($word + ['is_prompt_card_support_only' => true], $clips, true));
        foreach (['word.wav', 'intro.wav', 'mismatch.wav', ''] as $wrong) {
            $clips['question']['url'] = $wrong;
            $this->assertSame([], ll_tools_game_demo_card($word, $clips, true));
        }
    }

    public function test_gender_game_pilot_requires_both_genders_and_exact_reviewed_source_recordings(): void
    {
        wp_set_current_user(0);
        $wordsetId = self::factory()->term->create(['taxonomy' => 'wordset']);
        $wordset = get_term($wordsetId, 'wordset');
        $categoryId = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Household objects']);
        ll_tools_set_category_wordset_owner($categoryId, $wordsetId);
        update_term_meta($wordsetId, 'll_wordset_has_gender', 1);
        update_term_meta($wordsetId, 'll_wordset_gender_options', ['Masculine', 'Feminine']);
        $assets = require LL_TOOLS_BASE_PATH . 'includes/data/wordset-gender-game-pilot.php';
        $rows = [];

        foreach (['masculine' => 'Key', 'feminine' => 'Bowl'] as $gender => $noun) {
            $sentence = 'Where is the ' . $noun;
            $wordId = $this->createWordWithGameMedia($noun, $noun, $categoryId, $wordsetId, true, [
                'isolation' => $noun,
                'question' => $sentence,
            ]);
            update_post_meta($wordId, 'll_grammatical_gender', ucfirst($gender));
            wp_update_attachment_metadata(get_post_thumbnail_id($wordId), [
                'file' => '2026/03/' . sanitize_title($noun) . '.jpg', 'width' => 640, 'height' => 480,
            ]);
            $question = ll_tools_wordset_games_get_audio_details($wordId, 'question');
            $rows[] = [
                'word_id' => $wordId, 'gender' => $gender, 'frame' => 'question',
                'isolation_audio_id' => ll_tools_wordset_games_get_audio_details($wordId, 'isolation')['audio_post_id'],
                'sentence_audio_id' => $question['audio_post_id'], 'source_audio_path' => $question['stored_path'],
                'sentence_text' => $sentence, 'alternate_text' => 'Where was the ' . $noun,
                'noun_masked_text' => $gender === 'masculine' ? 'Where is the {blank}' : $sentence,
                'noun_clip' => $assets['items'][0]['noun_clip'], 'agreement_clip' => $assets['items'][0]['agreement_clip'],
            ];
        }

        $choices = $assets['agreement_choices']['question'];
        $choices['masculine']['word_id'] = $rows[0]['word_id'];
        $choices['feminine']['word_id'] = $rows[1]['word_id'];
        $pilot = [
            'wordset_id' => $wordsetId, 'category_id' => $categoryId, 'items' => $rows,
            'agreement_choices' => ['question' => $choices],
        ];
        $items = ll_tools_gender_game_materialize($wordset, $pilot)['items'] ?? [];
        $this->assertSame(['masculine', 'feminine'], array_column($items, 'gender'));
        $this->assertSame(['Where is the {blank}', '{blank}'], array_column($items, 'nounMaskedText'));
        $this->assertStringContainsString('/media/game-gender/', $items[0]['agreementClip']);
        $this->assertStringEndsWith($choices['masculine']['clip'], wp_parse_url($items[0]['agreementChoice'], PHP_URL_PATH));
        $this->assertSame(
            'ver=' . filemtime(LL_TOOLS_BASE_PATH . $rows[0]['agreement_clip']),
            wp_parse_url($items[0]['agreementClip'], PHP_URL_QUERY)
        );
        $this->assertStringEndsWith($choices['feminine']['clip'], wp_parse_url($items[0]['alternateAgreementChoice'], PHP_URL_PATH));
        $this->assertSame($items[0]['agreementChoice'], $items[1]['alternateAgreementChoice']);
        $this->assertSame($items[0]['alternateAgreementChoice'], $items[1]['agreementChoice']);
        $this->assertStringContainsString('key-isolation.mp3', $items[0]['isolation']);
        $this->assertSame('', ll_tools_gender_game_clip_url('media/game-gender/../busy-pictures-correct.mp3'));

        $incompletePilot = $pilot;
        unset($incompletePilot['agreement_choices']['question']['feminine']);
        $this->assertSame([], ll_tools_gender_game_materialize($wordset, $incompletePilot));

        $recordingId = $rows[0]['sentence_audio_id'];
        update_post_meta($recordingId, 'recording_text', 'Edited after the pilot was cut');
        $this->assertSame([], ll_tools_gender_game_materialize($wordset, $pilot));
        update_post_meta($recordingId, 'recording_text', $rows[0]['sentence_text']);
        $this->assertCount(2, ll_tools_gender_game_materialize($wordset, $pilot)['items'] ?? []);

        $childId = self::factory()->user->create(['role' => 'subscriber']);
        $parentId = self::factory()->user->create(['role' => 'subscriber']);
        add_user_meta($childId, ll_tools_family_parent_meta_key(), $parentId);
        update_user_meta($childId, ll_tools_family_age_range_meta_key(), '5-9');
        wp_set_current_user($childId);
        $this->assertSame([], ll_tools_gender_game_materialize($wordset, $pilot));
    }

    public function test_gender_game_only_resolves_on_games_and_unavailable_stage_returns_to_catalog(): void
    {
        $wordsetId = self::factory()->term->create(['taxonomy' => 'wordset', 'slug' => 'unconfigured-gender-pilot']);
        $wordset = get_term($wordsetId, 'wordset');
        unset($_GET['ll_game']);
        set_query_var('ll_wordset_view', 'games');
        $catalog = ll_tools_render_wordset_page_content($wordset);
        $this->assertStringContainsString('data-ll-wordset-games-catalog', $catalog);
        $this->assertStringNotContainsString('data-ll-gender-embedded', $catalog);
        $this->assertStringNotContainsString('data-ll-gender-game-card', $catalog);

        $_GET['ll_game'] = 'listen-for-gender';
        set_query_var('ll_wordset_view', '');
        $this->assertFalse(ll_tools_gender_game_requested());
        set_query_var('ll_wordset_view', 'games');
        $this->assertTrue(ll_tools_gender_game_requested());

        $markup = ll_tools_render_wordset_page_content($wordset);
        $this->assertStringContainsString('ll-gender-game--fallback-page', $markup);
        $this->assertStringNotContainsString('<dialog id="ll-gender-game"', $markup);
        $this->assertStringContainsString('Game is unavailable right now.', $markup);
        $this->assertStringNotContainsString('ll_game=listen-for-gender', $markup);
        $this->assertStringContainsString('Back to games', $markup);
    }

    public function test_3d_card_requires_a_public_matching_installed_release_and_a_real_games_page(): void
    {
        $id = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $other = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $args = ['wordset_term' => get_term($id, 'wordset'), 'busy_pictures' => [
            'text' => ['title' => 'Test', 'description' => 'Test'], 'scenes' => [],
        ]];
        $release = ['id' => bin2hex(random_bytes(8)), 'places' => 42];
        $path = '/ll-games/' . $id . '/' . $release['id'] . '/';
        $file = WP_CONTENT_DIR . $path;
        $card = 'data-ll-busy-pictures-3d-card';
        update_term_meta($id, 'll_wordset_visibility', 'public');
        update_term_meta($id, LL_TOOLS_BUSY_PICTURES_3D_RELEASE_KEY, $release);
        $this->assertStringNotContainsString($card, ll_tools_render_wordset_games_shell($args));
        $this->assertTrue(wp_mkdir_p($file));
        try {
            file_put_contents($file . 'index.html', 'test');
            file_put_contents($file . 'cover.webp', 'test');
            $out = ll_tools_render_wordset_games_shell($args);
            $this->assertSame(1, substr_count($out, $card));
            $this->assertStringContainsString($path . 'index.html', $out);
            $this->assertStringContainsString($path . 'cover.webp', $out);
            $this->assertStringContainsString('42 places', $out);
            $this->assertStringContainsString($card, ll_tools_render_wordset_games_shell($args + ['as_modal' => true]));
            foreach (['preview_only', 'young_direct'] as $flag) {
                $this->assertStringNotContainsString($card, ll_tools_render_wordset_games_shell($args + [$flag => true]));
            }
            $this->assertStringNotContainsString($card, ll_tools_render_wordset_games_shell(['wordset_term' => get_term($other, 'wordset')] + $args));
            update_term_meta($id, 'll_wordset_visibility', 'private');
            $this->assertStringNotContainsString($card, ll_tools_render_wordset_games_shell($args));
            update_term_meta($id, 'll_wordset_visibility', 'public');
            update_term_meta($id, LL_TOOLS_BUSY_PICTURES_3D_RELEASE_KEY, ['id' => '../' . $id . '/' . $release['id']] + $release);
            $this->assertStringNotContainsString($card, ll_tools_render_wordset_games_shell($args));
        } finally {
            unlink($file . 'index.html');
            unlink($file . 'cover.webp');
            rmdir($file);
        }
    }

    public function test_busy_pictures_only_exposes_playable_targets_from_the_current_wordset(): void
    {
        wp_set_current_user(0);
        $wordsetId = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $otherWordsetId = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $categoryId = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        $wordIds = [];
        for ($index = 0; $index < 8; $index++) {
            $wordIds[] = $this->createWordWithGameMedia(
                'Busy Word ' . $index,
                'Word ' . $index,
                $categoryId,
                $index === 6 ? $otherWordsetId : $wordsetId,
                false,
                ['isolation' => 'Word']
            );
        }
        $scene = $this->busyPicturesScene($wordIds);
        $actionId = $this->createWordWithGameMedia(
            'Busy Word Action', 'Word action', $categoryId, $wordsetId, false,
            ['isolation' => 'Acts', 'introduction' => 'The word acts']
        );
        $scene['tap_effect'] = ['type' => 'rooster-crow', 'word_id' => $wordIds[0], 'action_word_id' => $actionId];
        $neck = [[0.05, 0.07], [0.09, 0.08], [0.06, 0.11]];
        $scene['tap_effect']['neck_outline'] = $neck;
        $scene['targets'][7]['box'] = [95, 10, 9, 20];
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [
            $scene,
            array_replace($scene, ['id' => 'too-few', 'targets' => array_slice($scene['targets'], 0, 5)]),
        ]);

        $locale = static fn() => 'tr_TR';
        add_filter('determine_locale', $locale);
        try {
            $config = ll_tools_busy_pictures_config($wordsetId);
        } finally {
            remove_filter('determine_locale', $locale);
        }
        $this->assertCount(1, $config['scenes']);
        $this->assertSame('Bahçe', $config['scenes'][0]['title']);
        $this->assertSame(1536, $config['scenes'][0]['width']);
        $this->assertSame(1024, $config['scenes'][0]['height']);
        $this->assertSame(array_slice($wordIds, 0, 6), array_column($config['scenes'][0]['targets'], 'id'));
        $this->assertSame([2.5, 4.75, 8.5, 18.0], $config['scenes'][0]['targets'][0]['box']);
        $this->assertStringEndsWith('-isolation.mp3', $config['scenes'][0]['targets'][0]['audioUrl']);
        $this->assertSame(0, $config['scenes'][0]['learnedCount']);
        $effect = $config['scenes'][0]['tapEffect'];
        $this->assertSame('rooster-crow', $effect['type']);
        $this->assertSame($wordIds[0], $effect['wordId']);
        $this->assertSame($neck, $effect['neckOutline']);
        $this->assertStringEndsWith('/busy-pictures-rooster.mp3', $effect['soundUrl']);
        $this->assertStringEndsWith('-introduction.mp3', $effect['actionUrl']);
        $this->assertArrayNotHasKey('recording_ipa', $config['scenes'][0]['targets'][0]);
        $this->assertNull($config['speech']);

        wp_update_post(['ID' => $actionId, 'post_password' => 'locked']);
        $this->assertArrayNotHasKey('actionUrl', ll_tools_busy_pictures_config($wordsetId)['scenes'][0]['tapEffect']);

        $scene['tap_effect'] = ['type' => 'fish-bubbles', 'word_id' => $wordIds[0], 'neck_outline' => $neck];
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$scene]);
        $this->assertSame(['type' => 'fish-bubbles', 'wordId' => $wordIds[0]],
            ll_tools_busy_pictures_config($wordsetId)['scenes'][0]['tapEffect']);
        $scene['tap_effect']['word_id'] = $wordIds[6];
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$scene]);
        $this->assertArrayNotHasKey('tapEffect', ll_tools_busy_pictures_config($wordsetId)['scenes'][0]);

        $args = ['wordset_term' => get_term($wordsetId, 'wordset')];
        $this->assertStringNotContainsString('data-ll-busy-pictures-open', ll_tools_render_wordset_games_shell($args));
        $this->assertStringContainsString('data-ll-busy-pictures-open', ll_tools_render_wordset_games_shell($args + ['busy_pictures' => $config]));
        $this->assertSame([], ll_tools_busy_pictures_config($otherWordsetId));

        wp_update_post(['ID' => $wordIds[0], 'post_password' => 'locked']);
        $this->assertSame([], ll_tools_busy_pictures_config($wordsetId));
    }

    public function test_busy_pictures_rabbit_effect_requires_two_valid_ear_outlines(): void
    {
        wp_set_current_user(0);
        $fixture = $this->createSpeakingGamesFixture(6);
        $wordset = $fixture['wordset_id'];
        $scene = $this->busyPicturesScene($fixture['eligible_word_ids']);
        $rabbit = $fixture['eligible_word_ids'][0];
        $action = $this->createWordWithGameMedia(
            'Rabbit Listens', 'Rabbit listens', $fixture['category_id'], $wordset,
            false, ['introduction' => 'The rabbit listens']
        );
        $left = [[0.13, 0.23], [0.10, 0.18], [0.14, 0.20]];
        $right = [[0.15, 0.22], [0.17, 0.17], [0.18, 0.19]];
        $scene['tap_effect'] = [
            'type' => 'rabbit-ears', 'word_id' => $rabbit, 'action_word_id' => $action,
            'ear_outlines' => [array_merge($left, [$left[0]]), $right], 'neck_outline' => $left,
        ];
        update_term_meta($wordset, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$scene]);
        $effect = ll_tools_busy_pictures_config($wordset)['scenes'][0]['tapEffect'];
        $this->assertStringEndsWith('/rabbit-listens-introduction.mp3', $effect['actionUrl']);
        unset($effect['actionUrl']);
        $expected = ['type' => 'rabbit-ears', 'wordId' => $rabbit, 'earOutlines' => [$left, $right]];
        $this->assertSame($expected, $effect);

        $otherWordset = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        wp_set_post_terms($action, [$otherWordset], 'wordset');
        $this->assertSame($expected, ll_tools_busy_pictures_config($wordset)['scenes'][0]['tapEffect']);

        $invalidPairs = [
            'missing outlines' => null,
            'one ear' => [$left],
            'extra ear' => [$left, $right, $right],
            'object instead of list' => ['left' => $left, 'right' => $right],
            'second ear outside image' => [$left, [[0, 0], [1.1, 0], [0, 1]]],
            'first ear without area' => [[[0, 0], [0.5, 0.5], [1, 1]], $right],
        ];
        foreach ($invalidPairs as $reason => $invalid) {
            $raw = array_replace($scene['tap_effect'], ['ear_outlines' => $invalid]);
            $this->assertSame([], ll_tools_busy_pictures_tap_effect($raw, $wordset, [$rabbit => true]), $reason);
        }

        unset($scene['tap_effect']['ear_outlines']);
        update_term_meta($wordset, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$scene]);
        $publicScene = ll_tools_busy_pictures_config($wordset)['scenes'][0];
        $this->assertArrayNotHasKey('tapEffect', $publicScene);
        $this->assertStringEndsWith('-isolation.mp3', $publicScene['targets'][0]['audioUrl']);
    }

    public function test_busy_pictures_card_defers_words_and_recordings_and_launch_rechecks_authority(): void
    {
        $fixture = $this->createSpeakingGamesFixture(6);
        $id = $fixture['wordset_id'];
        $wordIds = $fixture['eligible_word_ids'];
        wp_set_current_user(0);
        $this->assertSame([], ll_tools_busy_pictures_frontend_catalog($id));
        update_term_meta($id, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$this->busyPicturesScene($wordIds)]);
        $reads = [];
        $capture = static function (WP_Query $query) use (&$reads): void {
            $reads = array_merge($reads, (array) $query->get('post_type'));
        };
        add_action('pre_get_posts', $capture);
        try {
            $catalog = ll_tools_busy_pictures_frontend_catalog($id);
        } finally {
            remove_action('pre_get_posts', $capture);
        }
        $this->assertSame([], array_values(array_intersect(['words', 'word_audio', 'attachment'], $reads)));
        $this->assertSame(['rotationKey', 'request', 'correctSoundUrl', 'transitionSoundUrl', 'text'], array_keys($catalog));
        $this->assertLessThan(4096, strlen(wp_json_encode($catalog)));
        $this->assertSame($catalog['text']['listen'], $catalog['text']['description']);
        ob_start();
        ll_tools_busy_pictures_render_card(['text' => $catalog['text'], 'preview_only' => true]);
        $preview = ob_get_clean();
        $this->assertMatchesRegularExpression('/data-ll-busy-pictures-open[^>]+disabled/', $preview);
        $this->assertStringNotContainsString($catalog['request']['nonce'], $preview);

        $saved = [$_POST, $_REQUEST, $_SERVER];
        try {
            $_REQUEST = $_POST = [
                'wordset_id' => $id, 'locale' => 'tr_TR', 'scope' => $catalog['rotationKey'], 'nonce' => 'expired',
            ];
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
            $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
            $this->assertSame([], $this->runJsonEndpoint('ll_tools_busy_pictures_load_ajax')['data']);
            $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
            $renewal = $this->runJsonEndpoint('ll_tools_busy_pictures_load_ajax');
            $this->assertSame($catalog['request']['nonce'], $renewal['data']['nonce']);
            $_POST['nonce'] = $_REQUEST['nonce'] = $renewal['data']['nonce'];
            wp_set_current_user($fixture['user_id']);
            $this->assertSame(['code' => 'profile_changed'], $this->runJsonEndpoint('ll_tools_busy_pictures_load_ajax')['data']);
            wp_set_current_user(0);
            $roster = $this->runJsonEndpoint('ll_tools_busy_pictures_load_ajax');
            $this->assertTrue($roster['success']);
            $this->assertSame('Bahçe', $roster['data']['scenes'][0]['title']);
            $this->assertCount(6, $roster['data']['scenes'][0]['targets']);
            $this->assertSame($catalog['rotationKey'], $roster['data']['rotationKey']);
            $this->assertNotEmpty($roster['data']['sceneCountLabel']);
            wp_update_post(['ID' => $wordIds[0], 'post_password' => 'locked']);
            $this->assertSame(['code' => 'game_unavailable'], $this->runJsonEndpoint('ll_tools_busy_pictures_load_ajax')['data']);
        } finally {
            [$_POST, $_REQUEST, $_SERVER] = $saved;
            wp_set_current_user(0);
        }
    }

    public function test_busy_pictures_counts_only_the_current_learners_words_and_checks_speech_access(): void
    {
        $fixture = $this->createSpeakingGamesFixture(6);
        $wordsetId = $fixture['wordset_id'];
        $wordIds = $fixture['eligible_word_ids'];
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$this->busyPicturesScene($wordIds)]);
        $this->assertTrue(ll_tools_zipa_save_settings($wordsetId, [
            'enabled' => true,
            'audience' => 'learners',
            'cardIds' => $wordIds,
        ]));

        wp_set_current_user(0);
        $guest = ll_tools_busy_pictures_config($wordsetId);
        $this->assertSame(0, $guest['scenes'][0]['learnedCount']);
        $this->assertNull($guest['speech']);

        wp_set_current_user($fixture['user_id']);
        try {
            $learner = ll_tools_busy_pictures_config($wordsetId);
            $this->assertSame(6, $learner['scenes'][0]['learnedCount']);
            $this->assertNotSame($guest['rotationKey'], $learner['rotationKey']);
            $this->assertSame('', $learner['speech']['modelManifestUrl']);
            $target = $learner['scenes'][0]['targets'][0];
            $this->assertSame('speaking launch ipa 1', $target['recording_ipa']);
            $this->assertSame([], $target['ipaVariants']);
            $this->assertSame($target['title'], $target['label']);
        } finally {
            wp_set_current_user(0);
        }
    }

    public function test_busy_pictures_provides_progress_scope_only_for_visible_learner_categories(): void
    {
        wp_set_current_user(0);
        $learnerId = (int) self::factory()->user->create(['role' => 'subscriber']);
        $wordsetId = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $categoryId = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        $otherCategoryId = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        $ignoredCategoryId = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        $privateCategoryId = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        update_term_meta($privateCategoryId, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $wordIds = [];
        $categories = [$otherCategoryId, ...array_fill(0, 5, $categoryId), $ignoredCategoryId, $privateCategoryId];
        foreach ($categories as $index => $wordCategoryId) {
            $recordings = $index === 0
                ? ['isolation' => 'Word', 'introduction' => 'This is a word', 'question' => 'Where is the word?']
                : ['isolation' => 'Word'];
            $wordIds[] = $this->createWordWithGameMedia(
                'Progress Word ' . $index, 'Word', $wordCategoryId, $wordsetId, false, $recordings
            );
        }
        $categoryId = $this->resolveEffectiveCategoryId($categoryId, $wordsetId);
        $otherCategoryId = $this->resolveEffectiveCategoryId($otherCategoryId, $wordsetId);
        $ignoredCategoryId = $this->resolveEffectiveCategoryId($ignoredCategoryId, $wordsetId);
        ll_tools_save_user_study_goals(['ignored_category_ids' => [$ignoredCategoryId]], $learnerId);
        $this->seedWordProgressRow($learnerId, $wordIds[1], $categoryId, $wordsetId, ['total_coverage' => 1]);
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$this->busyPicturesScene($wordIds)]);

        $guest = ll_tools_busy_pictures_config($wordsetId);
        $expectedWordIds = array_slice($wordIds, 0, 7);
        $this->assertNull($guest['progress']);
        $this->assertSame($expectedWordIds, array_column($guest['scenes'][0]['targets'], 'id'));
        $this->assertSame([], array_column($guest['scenes'][0]['targets'], 'categoryId'));

        wp_set_current_user($learnerId);
        try {
            $learner = ll_tools_busy_pictures_config($wordsetId);
            $this->assertNull($learner['speech']);
            $this->assertSame([
                'wordsetId' => $wordsetId,
                'categoryIds' => [$otherCategoryId, $categoryId],
                'signedIn' => true,
            ], $learner['progress']);
            $targets = $learner['scenes'][0]['targets'];
            $this->assertSame($expectedWordIds, array_column($targets, 'id'));
            $this->assertSame($otherCategoryId, $targets[0]['categoryId']);
            $this->assertSame(get_term($otherCategoryId, 'word-category')->name, $targets[0]['categoryName']);
            $this->assertTrue($targets[0]['isNew']);
            $this->assertEqualsCanonicalizing(['isolation', 'introduction', 'question'], $targets[0]['practiceRecordingTypes']);
            $this->assertSame($categoryId, $targets[1]['categoryId']);
            $this->assertFalse($targets[1]['isNew']);
            $this->assertArrayNotHasKey('categoryId', $targets[6]);
        } finally {
            wp_set_current_user(0);
        }
    }

    public function test_busy_pictures_keeps_the_first_twelve_scenes_and_their_valid_exits(): void
    {
        wp_set_current_user(0);
        $wordsetId = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $categoryId = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        $definitions = [];
        foreach (range(1, 13) as $sceneNumber) {
            $wordIds = [];
            foreach (range(1, 6) as $wordNumber) {
                $wordIds[] = $this->createWordWithGameMedia(
                    "Scene $sceneNumber Word $wordNumber", 'Word', $categoryId, $wordsetId, false, ['isolation' => 'Word']
                );
            }
            $definitions[] = array_replace($this->busyPicturesScene($wordIds), [
                'id' => "scene-$sceneNumber",
                'exit' => ['box' => [85, 10, 10, 25], 'nextId' => 'scene-' . ($sceneNumber + 1)],
            ]);
        }
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, $definitions);

        $scenes = ll_tools_busy_pictures_config($wordsetId)['scenes'];
        $expectedIds = array_map(static fn(int $number): string => "scene-$number", range(1, 12));
        $this->assertSame($expectedIds, array_column($scenes, 'id'));
        foreach ($scenes as $index => $scene) {
            $this->assertSame(array_column($definitions[$index]['targets'], 'word_id'), array_column($scene['targets'], 'id'));
        }
        $this->assertSame(array_slice($expectedIds, 1), array_column(array_column($scenes, 'exit'), 'nextId'));
        $this->assertArrayNotHasKey('nextId', $scenes[11]['exit']);
    }

    public function test_busy_pictures_gets_public_exact_speech_references_outside_the_curated_deck(): void
    {
        wp_set_current_user(0);
        $fixture = $this->createSpeakingGamesFixture(8);
        $wordsetId = $fixture['wordset_id'];
        $wordIds = $fixture['eligible_word_ids'];
        [$curatedWord, $authoredWord] = $wordIds;
        // This word is compared with Self Check, which accepts at most three tokens.
        $authoredRecording = ll_tools_wordset_games_get_word_audio_posts($authoredWord)[0];
        update_post_meta($authoredRecording->ID, 'recording_ipa', 'launch ipa 2');
        delete_post_meta($authoredRecording->ID, 'recording_text');
        $approvedRecording = ll_tools_wordset_games_get_word_audio_posts($curatedWord)[0];
        $untranscribedRecording = ll_tools_wordset_games_get_word_audio_posts($wordIds[5])[0];
        delete_post_meta($untranscribedRecording->ID, 'recording_ipa');
        wp_update_post(['ID' => $wordIds[6], 'post_password' => 'locked']);
        $privateRecording = ll_tools_wordset_games_get_word_audio_posts($wordIds[7])[0];
        wp_update_post(['ID' => $privateRecording->ID, 'post_password' => 'locked']);

        $otherWordsetId = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $outsideWord = $this->createWordWithGameMedia(
            'Outside Word', 'Word', $fixture['category_id'], $otherWordsetId, false, ['isolation' => 'Word']
        );
        $outsideRecording = ll_tools_wordset_games_get_word_audio_posts($outsideWord)[0];
        update_post_meta($outsideRecording->ID, 'recording_ipa', 'outside ipa');
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [
            $this->busyPicturesScene([...$wordIds, $outsideWord]),
        ]);
        $this->assertTrue(ll_tools_zipa_save_settings($wordsetId, [
            'enabled' => true,
            'audience' => 'everyone',
            'cardIds' => [$curatedWord],
            'cardReferences' => [$curatedWord => [
                'recordingId' => $approvedRecording->ID,
                'ipa' => 'reviewed ipa',
                'title' => 'Reviewed Word',
            ]],
            'ipaAliases' => [$curatedWord => ['reviewed alternative']],
        ]));

        $this->assertSame(ll_tools_busy_pictures_text()['description'], ll_tools_busy_pictures_frontend_catalog($wordsetId)['text']['description']);
        $settings = ll_tools_zipa_get_settings($wordsetId);
        $targets = ll_tools_busy_pictures_config($wordsetId)['scenes'][0]['targets'];
        $this->assertSame(array_slice($wordIds, 0, 6), array_column($targets, 'id'));
        $this->assertSame('Reviewed Word', $targets[0]['title']);
        $this->assertSame('reviewed ipa', $targets[0]['recording_ipa']);
        $this->assertSame(['reviewed alternative'], $targets[0]['ipaVariants']);
        $this->assertSame('launch ipa 2', $targets[1]['recording_ipa']);
        $this->assertStringEndsWith('/speaking-launch-word-2-isolation.mp3', $targets[1]['audioUrl']);
        $this->assertSame(
            ll_tools_zipa_self_check_reference($wordsetId, $authoredWord, $settings),
            array_intersect_key($targets[1], array_flip(['id', 'title', 'recording_ipa', 'ipaVariants']))
        );
        $this->assertStringEndsWith('/speaking-launch-word-6-isolation.mp3', $targets[5]['audioUrl']);
        $this->assertArrayNotHasKey('recording_ipa', $targets[5]);

        wp_set_current_user($fixture['user_id']);
        try {
            $this->assertSame([$curatedWord], array_keys(ll_tools_zipa_build_cards($wordsetId, $settings, 'speaking-stack')));
        } finally {
            wp_set_current_user(0);
        }
    }

    public function test_busy_pictures_keeps_up_to_forty_targets(): void
    {
        wp_set_current_user(0);
        $wordsetId = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $categoryId = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        $wordIds = [];
        foreach (range(1, 41) as $index) {
            $wordIds[] = $this->createWordWithGameMedia(
                'Scene Word ' . $index, 'Word', $categoryId, $wordsetId, false, ['isolation' => 'Word']
            );
        }
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$this->busyPicturesScene($wordIds)]);

        $targets = ll_tools_busy_pictures_config($wordsetId)['scenes'][0]['targets'];
        $this->assertSame(array_slice($wordIds, 0, 40), array_column($targets, 'id'));
        $this->assertArrayNotHasKey('voiceAliases', $targets[39]);
    }

    public function test_busy_pictures_uses_multiple_valid_regions_under_one_canonical_target(): void
    {
        $fixture = $this->createSpeakingGamesFixture(6);
        $wordsetId = $fixture['wordset_id'];
        $wordIds = $fixture['eligible_word_ids'];
        $scene = $this->busyPicturesScene($wordIds);
        $outline = [[0.1, 0.15], [0.4, 0.15], [0.4, 0.35], [0.1, 0.35]];
        $holes = [
            [[0.2, 0.2], [0.25, 0.2], [0.23, 0.25]],
            [[0.12, 0.17], [0.17, 0.17], [0.15, 0.21]],
            [[0.27, 0.16], [0.32, 0.16], [0.3, 0.2]],
            [[0.31, 0.25], [0.37, 0.25], [0.34, 0.3]],
            [[0.14, 0.27], [0.19, 0.27], [0.17, 0.32]],
        ];
        unset($scene['targets'][0]['box']);
        $scene['targets'][0]['regions'] = [
            ['outline' => [...$outline, $outline[0]], 'holes' => $holes, 'instance' => 1, 'voice_only' => true],
            ['box' => [60, 45, 20, 10], 'instance' => 1, 'voice_only' => false],
            ['box' => [80, 45, 10, 10], 'instance' => 33, 'voice_only' => 'false'],
            ['outline' => [[-0.1, 0.2], [0.3, 0.1], [0.4, 0.4]]],
        ];
        $scene['targets'][1]['regions'] = [
            ['outline' => $outline, 'holes' => [[[0.2, 0.2], [0.8, 0.3], [0.25, 0.3]]]],
            ['outline' => [[0.2, 0.3], [0.4, 0.3], [0.5, 0.3]]],
            ['box' => [97, 20, 5, 10]],
        ];
        $scene['targets'][2]['regions'] = array_fill(0, 33, ['box' => [20, 25, 10, 10]]);
        $scene['targets'][3]['regions'] = [['outline' => array_fill(0, 129, [0.3, 0.4])]];
        $circle = array_map(static function (int $index): array {
            $angle = $index * 2 * M_PI / 128;
            return [0.5 + 0.1 * cos($angle), 0.5 + 0.1 * sin($angle)];
        }, range(0, 127));
        $scene['targets'][4]['regions'] = array_fill(0, 7, ['outline' => $circle]);
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$scene]);

        wp_set_current_user($fixture['user_id']);
        try {
            $config = ll_tools_busy_pictures_config($wordsetId);
            $result = $config['scenes'][0];
            $targets = $result['targets'];
            $this->assertSame($wordIds, array_column($targets, 'id'));
            $this->assertSame(6, $result['learnedCount']);
            $this->assertSame([10.0, 15.0, 80.0, 40.0], $targets[0]['box']);
            $this->assertSame([
                ['outline' => $outline, 'holes' => $holes, 'instance' => 1, 'voiceOnly' => true],
                ['box' => [60.0, 45.0, 20.0, 10.0], 'instance' => 1],
                ['box' => [80.0, 45.0, 10.0, 10.0]],
            ], $targets[0]['regions']);
            $this->assertSame([13.5, 4.75, 8.5, 18.0], $targets[1]['box']);
            $this->assertArrayNotHasKey('regions', $targets[1]);
            $this->assertSame([24.5, 4.75, 8.5, 18.0], $targets[2]['box']);
            $this->assertCount(32, $targets[2]['regions']);
            $this->assertArrayNotHasKey('regions', $targets[3]);
            $this->assertCount(6, $targets[4]['regions']);
            $this->assertSame([$targets[0]['categoryId']], $config['progress']['categoryIds']);
        } finally {
            wp_set_current_user(0);
        }
    }

    public function test_busy_pictures_limits_accepted_answers_to_valid_regions_in_the_same_scene(): void
    {
        wp_set_current_user(0);
        $fixture = $this->createSpeakingGamesFixture(8);
        $wordIds = $fixture['eligible_word_ids'];
        [$table, $boxChild, $multiChild] = $wordIds;
        [$privateChild, $otherSceneChild] = array_slice($wordIds, 6);
        wp_update_post(['ID' => $privateChild, 'post_password' => 'locked']);
        $scene = $this->busyPicturesScene(array_slice($wordIds, 0, 7));
        $scene['targets'][0]['regions'] = [['box' => [10, 20, 30, 40]], ['box' => [60, 50, 30, 40]]];
        $scene['targets'][2]['regions'] = [['box' => [10, 20, 5, 10]], ['box' => [20, 20, 5, 10]]];
        $valid = [[$boxChild, 0, 1], [$multiChild, 1, 0]];
        $scene['targets'][0]['accepted_answer_regions'] = array_pad([
            ...$valid,
            [$boxChild, 0, 1],
            [$boxChild, 0, 0],
            [$table, 1, 0],
            [$privateChild, 0, 0],
            [$otherSceneChild, 0, 0],
            [$boxChild, 1, 0],
            [$multiChild, -1, 0],
            [$multiChild, 0, 2],
            [$multiChild, 0, 0.5],
            [$boxChild, 0],
            'invalid',
        ], LL_TOOLS_BUSY_PICTURES_MAX_ACCEPTED_ANSWER_REGIONS, $valid[0]);
        $scene['targets'][0]['accepted_answer_regions'][] = [$multiChild, 0, 1];
        $scene['targets'][1]['accepted_answer_regions'] = [[$multiChild, 0, 1]];
        $otherScene = array_replace(
            $this->busyPicturesScene([...array_slice($wordIds, 0, 5), $otherSceneChild]),
            ['id' => 'other']
        );
        update_term_meta($fixture['wordset_id'], LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$scene, $otherScene]);

        $scenes = ll_tools_busy_pictures_config($fixture['wordset_id'])['scenes'];
        $this->assertSame(array_slice($wordIds, 0, 6), array_column($scenes[0]['targets'], 'id'));
        $this->assertContains($otherSceneChild, array_column($scenes[1]['targets'], 'id'));
        $this->assertSame($valid, $scenes[0]['targets'][0]['acceptedAnswerRegions']);
        $this->assertArrayNotHasKey('acceptedAnswerRegions', $scenes[0]['targets'][1]);
    }

    public function test_busy_pictures_voice_aliases_are_scoped_to_speech_and_the_current_wordset(): void
    {
        wp_set_current_user(0);
        $fixture = $this->createSpeakingGamesFixture(12);
        $wordsetId = $fixture['wordset_id'];
        $wordIds = $fixture['eligible_word_ids'];
        $targetIds = array_slice($wordIds, 0, 6);
        [$alias, $secondAlias, $excessAlias, $privateWord, $privateAudioWord, $untranscribedWord] = array_slice($wordIds, 6);
        $this->ensureRecordingTypeTerm('introduction');
        foreach ([$alias => '', $secondAlias => 'locked'] as $id => $password) {
            $introductionId = self::factory()->post->create([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $id,
                'post_password' => $password,
            ]);
            update_post_meta($introductionId, 'audio_file_path', '/wp-content/uploads/alias-' . $id . '-introduction.mp3');
            wp_set_post_terms($introductionId, ['introduction'], 'recording_type', false);
        }
        wp_update_post(['ID' => $privateWord, 'post_password' => 'locked']);
        $privateRecording = ll_tools_wordset_games_get_word_audio_posts($privateAudioWord)[0];
        wp_update_post(['ID' => $privateRecording->ID, 'post_password' => 'locked']);
        $untranscribedRecording = ll_tools_wordset_games_get_word_audio_posts($untranscribedWord)[0];
        delete_post_meta($untranscribedRecording->ID, 'recording_ipa');

        $otherWordsetId = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $outsideWord = $this->createWordWithGameMedia(
            'Outside Alias', 'Word', $fixture['category_id'], $otherWordsetId, false, ['isolation' => 'Word']
        );
        $outsideRecording = ll_tools_wordset_games_get_word_audio_posts($outsideWord)[0];
        update_post_meta($outsideRecording->ID, 'recording_ipa', 'outside ipa');

        $scene = $this->busyPicturesScene($targetIds);
        $scene['targets'][0]['voice_alias_word_ids'] = [$targetIds[0], $alias, (string) $alias, $secondAlias, $excessAlias];
        $scene['targets'][1]['voice_alias_word_ids'] = [$privateWord, $outsideWord, $privateAudioWord, $untranscribedWord];
        $scene['targets'][2]['voice_alias_word_ids'] = [$alias, $targetIds[0], 0, 'bogus'];
        $shortScene = array_replace($scene, ['id' => 'too-few', 'targets' => array_slice($scene['targets'], 0, 5)]);
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$scene, $shortScene]);
        $this->assertTrue(ll_tools_zipa_save_settings($wordsetId, [
            'enabled' => true,
            'audience' => 'learners',
            'cardIds' => [$targetIds[0]],
            'ipaAliases' => [$alias => ['reviewed variant']],
        ]));

        $guest = ll_tools_busy_pictures_config($wordsetId);
        $this->assertNull($guest['speech']);
        $this->assertSame($targetIds, array_column($guest['scenes'][0]['targets'], 'id'));
        $this->assertArrayNotHasKey('voiceAliases', $guest['scenes'][0]['targets'][0]);

        wp_set_current_user($fixture['user_id']);
        try {
            $config = ll_tools_busy_pictures_config($wordsetId);
            $this->assertCount(1, $config['scenes']);
            $this->assertSame(6, $config['scenes'][0]['learnedCount']);
            $targets = $config['scenes'][0]['targets'];
            $this->assertSame($targetIds, array_column($targets, 'id'));
            $this->assertSame('speaking launch ipa 1', $targets[0]['recording_ipa']);
            $this->assertSame([], $targets[0]['ipaVariants']);
            $this->assertSame($guest['scenes'][0]['targets'][0]['audioUrl'], $targets[0]['audioUrl']);
            $this->assertSame([$alias, $secondAlias], array_column($targets[0]['voiceAliases'], 'id'));
            $this->assertSame([
                'id' => $alias,
                'title' => get_the_title($alias),
                'recording_ipa' => 'speaking launch ipa 7',
                'ipaVariants' => ['reviewed variant'],
                'audioUrl' => ll_tools_busy_pictures_public_audio($alias, 'isolation'),
                'introductionUrl' => ll_tools_busy_pictures_public_audio($alias, 'introduction'),
            ], $targets[0]['voiceAliases'][0]);
            $this->assertStringEndsWith('/speaking-launch-word-7-isolation.mp3', $targets[0]['voiceAliases'][0]['audioUrl']);
            $this->assertStringEndsWith('/alias-' . $alias . '-introduction.mp3', $targets[0]['voiceAliases'][0]['introductionUrl']);
            $this->assertStringEndsWith('/speaking-launch-word-8-isolation.mp3', $targets[0]['voiceAliases'][1]['audioUrl']);
            $this->assertArrayNotHasKey('introductionUrl', $targets[0]['voiceAliases'][1]);
            $this->assertArrayNotHasKey('voiceAliases', $targets[1]);
            $this->assertSame([$alias, $targetIds[0]], array_column($targets[2]['voiceAliases'], 'id'));
            $this->assertSame($targets[0]['audioUrl'], $targets[2]['voiceAliases'][1]['audioUrl']);
        } finally {
            wp_set_current_user(0);
        }
    }

    public function test_busy_pictures_loads_public_dialogue_audio_and_valid_scene_exits(): void
    {
        wp_set_current_user(0);
        $wordsetId = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $otherWordsetId = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $categoryId = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        $words = [];
        for ($index = 0; $index < 6; $index++) {
            $recordings = ['isolation' => 'Name'];
            if ($index < 2) {
                $recordings += ['introduction' => 'This is the name', 'question' => 'Where is it?'];
            }
            $words[] = $this->createWordWithGameMedia(
                'Dialog Word ' . $index, 'Word', $categoryId, $wordsetId, false, $recordings
            );
        }
        foreach (ll_tools_wordset_games_get_word_audio_posts($words[1]) as $audio) {
            if (ll_tools_wordset_games_get_audio_recording_type($audio) === 'question') {
                wp_update_post(['ID' => $audio->ID, 'post_password' => 'locked']);
            }
        }
        $yesWord = $this->createWordWithGameMedia('Answer Yes', 'Yes', $categoryId, $wordsetId, false, ['isolation' => 'Yes']);
        $externalYes = $this->createWordWithGameMedia('Other Yes', 'Yes', $categoryId, $otherWordsetId, false, ['isolation' => 'Yes']);
        $noWord = $this->createWordWithGameMedia('Answer No', 'No', $categoryId, $wordsetId, false, ['isolation' => 'No']);
        $externalNo = $this->createWordWithGameMedia('Other No', 'No', $categoryId, $otherWordsetId, false, ['isolation' => 'No']);
        $scene = $this->busyPicturesScene($words);
        $door = [[0.4, 0.2], [0.52, 0.24], [0.52, 0.8], [0.4, 0.8]];
        $doorHoles = [[[0.42, 0.67], [0.43, 0.67], [0.425, 0.69]]];
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [
            $scene + ['focus_box' => [18, 4.5, 72, 85], 'exit' => [
                'box' => [89, 2, 8, 25],
                'titles' => ['en' => 'Go inside', 'tr' => 'İçeri gir'],
                'nextId' => 'house',
            ]],
            array_replace($scene, ['id' => 'house']) + ['focus_box' => [95, 5, 20, 30], 'exit' => [
                'box' => [1, 4, 98, 90], 'nextId' => 'retired',
                'regions' => [['outline' => $door, 'holes' => $doorHoles, 'voice_only' => true, 'instance' => 1]],
            ]],
            array_replace($scene, ['id' => 'yard']) + ['exit' => [
                'box' => [98, 4, 18, 42], 'nextId' => 'house', 'regions' => [['outline' => [[0.1, 0.2]]]],
            ]],
            array_replace($scene, ['id' => 'retired', 'targets' => array_slice($scene['targets'], 0, 5)]),
        ]);

        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_YES_WORD_META_KEY, $externalYes);
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_NO_WORD_META_KEY, $externalNo);
        $excluded = ll_tools_busy_pictures_config($wordsetId);
        $this->assertArrayNotHasKey('yesUrl', $excluded);
        $this->assertArrayNotHasKey('noUrl', $excluded);
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_YES_WORD_META_KEY, $yesWord);
        update_term_meta($wordsetId, LL_TOOLS_BUSY_PICTURES_NO_WORD_META_KEY, $noWord);

        $locale = static fn() => 'tr_TR';
        add_filter('determine_locale', $locale);
        try {
            $config = ll_tools_busy_pictures_config($wordsetId);
        } finally {
            remove_filter('determine_locale', $locale);
        }
        $this->assertStringEndsWith('/answer-yes-isolation.mp3', $config['yesUrl']);
        $this->assertStringEndsWith('/answer-no-isolation.mp3', $config['noUrl']);
        $this->assertSame(LL_TOOLS_BASE_URL . 'media/busy-pictures-correct.mp3', $config['correctSoundUrl']);
        $this->assertFileExists(LL_TOOLS_BASE_PATH . 'media/busy-pictures-correct.mp3');
        $this->assertSame(LL_TOOLS_BASE_URL . 'media/busy-pictures-transition.mp3', $config['transitionSoundUrl']);
        $this->assertFileExists(LL_TOOLS_BASE_PATH . 'media/busy-pictures-transition.mp3');
        $scenes = $config['scenes'];
        $this->assertSame(['garden', 'house', 'yard'], array_column($scenes, 'id'));
        $this->assertSame([18.0, 4.5, 72.0, 85.0], $scenes[0]['focusBox']);
        $this->assertArrayNotHasKey('focusBox', $scenes[1]);
        $this->assertArrayNotHasKey('focusBox', $scenes[2]);
        $this->assertSame(['box' => [89.0, 2.0, 8.0, 25.0], 'label' => 'İçeri gir', 'nextId' => 'house'], $scenes[0]['exit']);
        $this->assertArrayNotHasKey('nextId', $scenes[1]['exit']);
        $this->assertSame([40.0, 20.0, 12.0, 60.0], $scenes[1]['exit']['box']);
        $this->assertSame([['outline' => $door, 'holes' => $doorHoles]], $scenes[1]['exit']['regions']);
        $this->assertArrayNotHasKey('exit', $scenes[2]);
        $this->assertStringEndsWith('/dialog-word-0-introduction.mp3', $scenes[0]['targets'][0]['introductionUrl']);
        $this->assertStringEndsWith('/dialog-word-0-question.mp3', $scenes[0]['targets'][0]['questionUrl']);
        $this->assertArrayNotHasKey('questionUrl', $scenes[0]['targets'][1]);
        $this->assertArrayNotHasKey('introductionUrl', $scenes[0]['targets'][2]);

        $noRecording = ll_tools_wordset_games_get_word_audio_posts($noWord)[0];
        wp_update_post(['ID' => $noRecording->ID, 'post_password' => 'locked']);
        $this->assertArrayNotHasKey('noUrl', ll_tools_busy_pictures_config($wordsetId));
    }

    public function test_games_view_url_normalization_and_rewrite_detection_work(): void
    {
        $term = wp_insert_term('Games View Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        $slug = (string) $wordset->slug;
        $this->setValidWordsetRewriteRules($slug);

        set_query_var('ll_wordset_view', 'games');

        $gamesUrl = (string) ll_tools_get_wordset_page_view_url($wordset, 'games');
        $settingsUrl = (string) ll_tools_get_wordset_page_view_url($wordset, 'settings');
        $this->assertSame(ll_tools_wordset_page_get_pretty_view_url($wordset, 'games'), $gamesUrl);
        $this->assertSame(ll_tools_wordset_page_get_pretty_view_url($wordset, 'settings'), $settingsUrl);
        $this->assertSame('games', ll_tools_get_wordset_page_view());
        $this->assertTrue(ll_tools_wordset_page_has_rewrite_routes($slug));
    }

    public function test_games_and_settings_urls_fall_back_to_query_args_when_rewrite_targets_are_stale(): void
    {
        $term = wp_insert_term('Stale Games Routes ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        $slug = (string) $wordset->slug;
        update_option('permalink_structure', '/%postname%/');
        update_option('rewrite_rules', [
            '^' . preg_quote($slug, '/') . '/?$' => 'index.php?ll_wordset_page=' . $slug,
            '^' . preg_quote($slug, '/') . '/progress/?$' => 'index.php?ll_wordset_page=' . $slug . '&ll_wordset_view=progress',
            '^' . preg_quote($slug, '/') . '/hidden-categories/?$' => 'index.php?ll_wordset_page=' . $slug . '&ll_wordset_view=hidden-categories',
            '^' . preg_quote($slug, '/') . '/settings/?$' => 'index.php?ll_wordset_page=' . $slug . '&ll_wordset_view=settings',
            '^' . preg_quote($slug, '/') . '/games/?$' => 'index.php?ll_wordset_page=' . $slug . '&ll_wordset_view=settings',
        ]);

        $gamesUrl = (string) ll_tools_get_wordset_page_view_url($wordset, 'games');
        $settingsUrl = (string) ll_tools_get_wordset_page_view_url($wordset, 'settings');

        $this->assertFalse(ll_tools_wordset_page_has_rewrite_routes($slug));
        $this->assertStringContainsString('ll_wordset_page=' . rawurlencode($slug), $gamesUrl);
        $this->assertStringContainsString('ll_wordset_view=games', $gamesUrl);
        $this->assertStringContainsString('ll_wordset_page=' . rawurlencode($slug), $settingsUrl);
        $this->assertStringContainsString('ll_wordset_view=settings', $settingsUrl);
    }

    public function test_query_wordset_subpage_requests_redirect_to_pretty_paths_when_rewrites_are_current(): void
    {
        $term = wp_insert_term('Canonical Games Routes ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        $slug = (string) $wordset->slug;
        $this->setValidWordsetRewriteRules($slug);

        $expectedBack = add_query_arg(['ll_locale' => 'tr', 'll_translation' => 'de'], ll_tools_get_wordset_page_view_url($wordset)) . '#lessons';
        $queryUrl = add_query_arg([
            'll_wordset_page' => $slug,
            'll_wordset_view' => 'settings',
            'll_wordset_tool' => 'transcription',
            'll_wordset_back' => rawurlencode($expectedBack),
        ], home_url('/'));

        $_GET = [
            'll_wordset_page' => $slug,
            'll_wordset_view' => 'settings',
            'll_wordset_tool' => 'transcription',
            'll_wordset_back' => $expectedBack,
        ];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl($queryUrl);
        set_query_var('ll_wordset_page', $slug);
        set_query_var('ll_wordset_view', 'settings');

        $redirectUrl = ll_tools_wordset_page_get_query_request_redirect_url();

        $this->assertStringStartsWith(ll_tools_wordset_page_get_pretty_view_url($wordset, 'settings'), $redirectUrl);
        $this->assertSame('transcription', $this->getQueryArgFromUrl($redirectUrl, 'll_wordset_tool'));
        $this->assertSame($expectedBack, $this->getQueryArgFromUrl($redirectUrl, 'll_wordset_back'));
        $this->assertSame('', $this->getQueryArgFromUrl($redirectUrl, 'll_translation'));
        $this->assertNull(wp_parse_url($redirectUrl, PHP_URL_FRAGMENT));
    }

    public function test_reserved_wordset_subpage_slugs_are_not_treated_as_vocab_lesson_categories(): void
    {
        $term = wp_insert_term('Reserved Subpage Routes ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        foreach (['progress', 'settings', 'games', 'hidden-categories', 'classes'] as $view) {
            $queryVars = ll_tools_route_vocab_lesson_request([
                'll_vocab_lesson_wordset' => (string) $wordset->slug,
                'll_vocab_lesson_category' => $view,
            ]);

            $this->assertSame((string) $wordset->slug, (string) ($queryVars['ll_wordset_page'] ?? ''));
            $this->assertSame($view, (string) ($queryVars['ll_wordset_view'] ?? ''));
            $this->assertArrayNotHasKey('ll_vocab_lesson_wordset', $queryVars);
            $this->assertArrayNotHasKey('ll_vocab_lesson_category', $queryVars);
            $this->assertArrayNotHasKey('post_type', $queryVars);
            $this->assertArrayNotHasKey('error', $queryVars);
        }

        $this->assertArrayNotHasKey('ll_tools_vocab_lesson_request', $GLOBALS);
    }

    public function test_wordset_page_render_outputs_games_navigation_and_games_view_shell_when_games_are_enabled(): void
    {
        $fixture = $this->createGamesFixture(5);
        $categoryId = $this->resolveEffectiveCategoryId($fixture['category_id'], $fixture['wordset_id']);
        self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'meta_input' => [
                LL_TOOLS_VOCAB_LESSON_WORDSET_META => $fixture['wordset_id'],
                LL_TOOLS_VOCAB_LESSON_CATEGORY_META => $categoryId,
            ],
        ]);
        $wordset = get_term((int) $fixture['wordset_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);
        $this->setValidWordsetRewriteRules((string) $wordset->slug);
        wp_set_current_user((int) $fixture['user_id']);
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordset));
        set_query_var('ll_wordset_page', (string) $wordset->slug);

        set_query_var('ll_wordset_view', '');
        $mainHtml = ll_tools_render_wordset_page_content((int) $fixture['wordset_id']);
        $expectedBack = ll_tools_get_wordset_page_view_url($wordset);
        $expectedGamesUrl = ll_tools_wordset_page_with_back_url(
            ll_tools_get_wordset_page_view_url($wordset, 'games'),
            $expectedBack
        );
        $expectedSettingsUrl = ll_tools_get_wordset_settings_tool_url($wordset, '', $expectedBack);
        $this->assertStringContainsString('ll-wordset-hero__action-links', $mainHtml);
        $mainDocument = new DOMDocument();
        $this->assertTrue($mainDocument->loadHTML('<?xml encoding="utf-8" ?>' . $mainHtml, LIBXML_NOERROR | LIBXML_NOWARNING));
        $mainXpath = new DOMXPath($mainDocument);
        $gamesLinks = $mainXpath->query('//header//a[@aria-label="Open games"]');
        $this->assertSame(1, $gamesLinks->length);
        $gamesLink = $gamesLinks->item(0);
        $this->assertInstanceOf(DOMElement::class, $gamesLink);
        $this->assertSame($expectedGamesUrl, $gamesLink->getAttribute('href'));
        $this->assertSame('', trim($gamesLink->textContent));
        $this->assertSame(1, $mainXpath->query('.//*[local-name()="svg" and @aria-hidden="true"]', $gamesLink)->length);
        $this->assertSame(1, $mainXpath->query('following-sibling::*[1][self::details]', $gamesLink)->length);
        $this->assertStringNotContainsString('data-ll-wordset-games-transition-template', $mainHtml);
        $this->assertStringNotContainsString('data-ll-wordset-games-catalog', $mainHtml);
        $this->assertStringEndsWith('/js/wordset-pages.js', wp_scripts()->registered['ll-wordset-pages-js']->src);
        $this->assertStringContainsString(
            'href="' . esc_url(ll_tools_get_wordset_page_view_url($wordset, 'settings')),
            $mainHtml
        );
        $this->assertStringContainsString(
            'll_wordset_back=' . rawurlencode($expectedBack),
            $mainHtml
        );

        // A new document has a fresh script registry.
        wp_deregister_script('ll-wordset-pages-js');
        set_query_var('ll_wordset_view', 'games');
        $dashboardReads = [];
        $trackReads = static function ($value, $uid, $key) use (&$dashboardReads) {
            if (in_array($key, [LL_TOOLS_USER_CATEGORY_META, LL_TOOLS_USER_RECOMMENDATION_QUEUE_META], true)) {
                $dashboardReads[] = $key;
            }
            return $value;
        };
        add_filter('get_user_metadata', $trackReads, 10, 3);
        try {
            $gamesHtml = ll_tools_render_wordset_page_content((int) $fixture['wordset_id']);
        } finally {
            remove_filter('get_user_metadata', $trackReads, 10);
        }
        $this->assertSame([], $dashboardReads);
        $this->assertMatchesRegularExpression('~<dialog\b(?![^>]*\bopen\b)[^>]*data-ll-level-game-loading[^>]*>.*?'
            . '<a href="' . preg_quote(esc_url($expectedBack), '~') . '" data-ll-level-game-cancel>.*?</dialog>\s*'
            . '<script\b[^>]*data-ll-level-game-slugs="' . implode(',', ll_tools_wordset_level_game_slugs()) . '"[^>]*>.*?</script>'
            . '.*?data-ll-wordset-games-catalog~s', $gamesHtml);
        $this->assertStringContainsString('data-ajax-url="' . esc_url(admin_url('admin-ajax.php')) . '"', $gamesHtml);
        $this->assertStringNotContainsString('data-ll-level-game-slugs=', $mainHtml);
        $boot = wp_scripts()->registered['ll-wordset-pages-js'];
        $this->assertStringEndsWith('/js/wordset-games-page.js', $boot->src);
        $this->assertContains('ll-wordset-games-js', $boot->deps);
        $this->assertNotContains('ll-tools-locale-sort', $boot->deps);
        $this->assertNotContains('ll-tools-star-save', $boot->deps);
        $this->assertFalse(wp_script_is('ll-wordset-games-navigation', 'enqueued'));
        $this->assertStringContainsString('data-ll-wordset-games-root', $gamesHtml);
        $this->assertStringContainsString('data-ll-wordset-game-run-modal', $gamesHtml);
        $this->assertStringContainsString('data-ll-wordset-games-back', $gamesHtml);
        $this->assertStringContainsString('data-ll-wordset-games-back-label', $gamesHtml);
        $this->assertStringContainsString('data-ll-wordset-games-page-title', $gamesHtml);
        $this->assertStringContainsString('data-ll-wordset-games-speaking-notice', $gamesHtml);
        $this->assertStringContainsString('data-game-slug="space-shooter"', $gamesHtml);
        $this->assertStringContainsString('data-game-slug="bubble-pop"', $gamesHtml);
        $this->assertStringNotContainsString('data-ll-wordset-game-close', $gamesHtml);
        $gamesDocument = new DOMDocument();
        $this->assertTrue($gamesDocument->loadHTML('<?xml encoding="utf-8" ?>' . $gamesHtml, LIBXML_NOERROR | LIBXML_NOWARNING));
        $gamesXpath = new DOMXPath($gamesDocument);
        $this->assertSame(0, $gamesXpath->query('//*[@data-ll-wordset-games-transition or @data-ll-wordset-games-home]')->length);
        $this->assertSame($expectedBack, $gamesXpath->evaluate('string(//a[@data-ll-wordset-games-back]/@href)'));
        foreach (['space-shooter', 'bubble-pop', 'frog-pond', 'unscramble', 'line-up'] as $slug) {
            $pending = './/*[@data-game-slug="' . $slug . '" and @data-ll-wordset-game-pending and @aria-busy="true"]';
            $this->assertSame(1, $gamesXpath->query($pending . '//button[@disabled]')->length, $slug);
            $is_optional = in_array($slug, ['unscramble', 'line-up'], true);
            $this->assertSame($is_optional, $gamesXpath->evaluate('boolean(' . $pending . '/@hidden)'), $slug);
            $this->assertNotSame('', trim($gamesXpath->evaluate('string(' . $pending . '//h2)')), $slug);
        }

        $localized = (string) wp_scripts()->get_data('ll-wordset-pages-js', 'data');
        preg_match('/var llWordsetPageData = (\{.*\});/s', $localized, $matches);
        $this->assertArrayHasKey(1, $matches);
        $gamesData = json_decode((string) $matches[1], true);
        $this->assertIsArray($gamesData);
        $this->assertSame('Frog Pond', $gamesData['games']['frogPond']['text']['title']);
        $this->assertSame(LL_TOOLS_BASE_URL, $gamesData['games']['frogPond']['assets']);
        $this->assertTrue($gamesData['games']['frogPond']['showWords']);
        $this->assertSame(1, $gamesData['games']['frogPond']['mistakeLimit']);
        $this->assertSame('Game over', $gamesData['games']['frogPond']['text']['gameOver']);
        $this->assertNotEmpty($gamesData['i18n']['gamesPlay']);
        $this->assertArrayNotHasKey('nextNone', $gamesData['i18n']);
        $this->assertNull($gamesData['nextActivity']);
        $this->assertSame([], $gamesData['recommendationQueue']);
        $this->assertSame([], $gamesData['visibleCategoryIds']);
        $this->assertSame([], $gamesData['categories']);
        $progressScope = (string) ($gamesData['progressStorageScope'] ?? '');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $progressScope);
        $this->assertSame(
            ll_tools_user_progress_storage_scope((int) $fixture['user_id']),
            $progressScope
        );
        $this->assertNotSame((string) $fixture['user_id'], $progressScope);
    }

    public function test_catalog_uses_gameplay_previews_and_compact_controls_keep_decorative_icons(): void
    {
        $wordsetId = self::factory()->term->create(['taxonomy' => 'wordset']);
        $config = ll_tools_get_wordset_games_frontend_config($wordsetId);
        $icons = $config['icons'];
        $assets = ll_tools_wordset_games_preview_assets();
        $this->assertCount(count($assets), array_unique($assets));
        foreach ($assets as $slug => $path) {
            $this->assertFileExists(LL_TOOLS_BASE_PATH . $path);
            $this->assertSame(LL_TOOLS_BASE_URL . $path, $config['previewImages'][$slug]);
        }
        $motion_assets = ll_tools_wordset_games_motion_preview_assets();
        $this->assertArrayHasKey('unscramble', $motion_assets);
        $preview_stems = ['busy-pictures' => 'busy-pictures-cow', 'speaking-stack' => 'speaking-stack-drop'];
        foreach (array_keys($preview_stems) as $slug) {
            $this->assertArrayHasKey($slug, $motion_assets);
        }
        foreach ($motion_assets as $slug => $path) {
            $stem = 'media/game-preview-' . ($preview_stems[$slug] ?? $slug);
            $this->assertSame($stem . '-opening.webp', $assets[$slug]);
            $this->assertSame($stem . '-loop.webp', $path);
            $this->assertFileExists(LL_TOOLS_BASE_PATH . $path);
            $this->assertSame(LL_TOOLS_BASE_URL . $path, $config['previewAnimations'][$slug]);
            $this->assertStringContainsString(
                'media="(prefers-reduced-motion: no-preference)" data-ll-game-preview-motion="' . esc_url(LL_TOOLS_BASE_URL . $path) . '"',
                ll_tools_wordset_games_render_catalog_preview($slug)
            );
        }
        $this->assertEqualsCanonicalizing(ll_tools_get_category_game_slugs(), array_keys($icons));
        $this->assertCount(count($icons), array_unique($icons));
        $this->assertSame($icons, ll_tools_offline_app_rewrite_games_frontend_config(['icons' => $icons])['icons']);
        $this->assertSame([LL_TOOLS_BASE_URL . 'media/right-answer.mp3'], $config['bubblePop']['bonusLifeAudioSources']);
        $offline_config = ll_tools_offline_app_rewrite_games_frontend_config($config);
        $this->assertSame(['./plugin/media/right-answer.mp3'], $offline_config['bubblePop']['bonusLifeAudioSources']);
        $catalog = [];
        foreach (ll_tools_get_category_game_definitions() as $slug => $definition) {
            $catalog[$slug] = ['slug' => $slug, 'title' => $definition['label']];
        }
        $shell = ll_tools_render_wordset_games_shell([
            'wordset_term' => get_term($wordsetId, 'wordset'), 'games_catalog' => $catalog, 'is_study_user' => true,
        ]);
        foreach ($icons as $slug => $icon) {
            $this->assertStringContainsString('src="' . esc_url($config['previewImages'][$slug]) . '"', $shell, $slug);
            $this->assertStringNotContainsString($icon, $shell, $slug);
            $this->assertStringContainsString(esc_html($catalog[$slug]['title']), $shell, $slug);
            $levelIcon = ll_tools_wordset_games_render_game_icon($slug, 'll-level-mode-icon');
            $this->assertSame($levelIcon, str_replace('ll-wordset-game-card__icon-svg', 'll-level-mode-icon', $icon));
            $doc = new DOMDocument();
            $this->assertTrue($doc->loadXML($icon));
            $this->assertSame('svg', $doc->documentElement->localName);
            $this->assertSame('true', $doc->documentElement->getAttribute('aria-hidden'));
            $this->assertSame('false', $doc->documentElement->getAttribute('focusable'));
        }
        $this->assertSame($icons['space-shooter'], ll_tools_wordset_games_render_game_icon('unknown', 'll-wordset-game-card__icon-svg'));
        ob_start();
        ll_tools_busy_pictures_render_card(['text' => ['title' => 'Busy Pictures', 'description' => 'A scene to explore']]);
        $busyCard = (string) ob_get_clean();
        $this->assertStringContainsString('src="' . esc_url($config['previewImages']['busy-pictures']) . '"', $busyCard);
    }

    public function test_guest_picture_games_render_play_controls(): void
    {
        $term = wp_insert_term('Guest Games Login ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        wp_set_current_user(0);

        $gamesHtml = ll_tools_render_wordset_games_shell([
            'wordset_term' => $wordset,
            'games_catalog' => ll_tools_wordset_games_base_catalog(),
            'is_study_user' => false,
            'back_url' => ll_tools_get_wordset_page_view_url($wordset),
        ]);

        $this->assertStringContainsString('data-ll-wordset-game-launch', $gamesHtml);
        $this->assertStringNotContainsString('ll-wordset-game-card__launch--login', $gamesHtml);
    }

    public function test_picture_games_audio_only_is_scoped_to_one_course_and_preserves_lesson_text(): void
    {
        $fixture = $this->createGamesFixture(6);
        $ws = (int) $fixture['wordset_id'];
        $category = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $category);
        wp_set_current_user(0);
        set_query_var('ll_wordset_page', get_term($ws, 'wordset')->slug);
        set_query_var('ll_wordset_view', 'games');
        $showsWords = function () use ($ws): bool {
            ll_tools_render_wordset_page_content($ws);
            $data = (string) wp_scripts()->get_data('ll-wordset-pages-js', 'data');
            $this->assertSame(1, preg_match('/var llWordsetPageData = (\{.*\});/s', $data, $matches));
            $games = json_decode($matches[1], true)['games'];
            $this->assertArrayHasKey('dragonHatchery', $games);
            return $games['frogPond']['showWords'];
        };

        $other = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($other, 'll_tools_picture_games_audio_only', '1');
        $this->assertTrue($showsWords());
        update_term_meta($ws, 'll_tools_picture_games_audio_only', '1');
        $this->assertFalse($showsWords());
        $this->assertFalse(ll_tools_wordset_hide_lesson_text_for_non_text_quiz($ws));
        delete_term_meta($ws, 'll_tools_picture_games_audio_only');
        $this->assertTrue($showsWords());
        update_term_meta($ws, 'll_wordset_hide_lesson_text_for_non_text_quiz', '1');
        $this->assertFalse($showsWords());
    }

    public function test_opted_in_child_home_loads_both_picture_games_even_without_bubble_pop(): void
    {
        $fixture = $this->createGamesFixture(6);
        $ws = $fixture['wordset_id'];
        $category = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        delete_term_meta($fixture['category_id'], LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY);
        delete_term_meta($category, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY);
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $category);
        $child = $fixture['user_id'];
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, '0-4'));
        wp_set_current_user($child);
        set_query_var('ll_wordset_page', get_term($ws, 'wordset')->slug);
        set_query_var('ll_wordset_view', '');
        $home = ll_tools_render_wordset_page_content($ws);
        $this->assertStringContainsString('data-ll-young-frog-pond', $home);
        $this->assertStringContainsString('data-ll-young-dragon-hatchery', $home);
        $this->assertStringNotContainsString('data-ll-young-bubble-pop', $home);
        $this->assertStringContainsString('data-ll-young-game-run', $home);
        $this->assertTrue(wp_style_is('ll-dragon-hatchery-css', 'enqueued'));
        $this->assertContains('ll-dragon-hatchery', wp_scripts()->registered['ll-wordset-games-js']->deps);
        $this->assertTrue(ll_tools_wordset_games_build_launch_entry('dragon-hatchery', $ws, $child)['launchable']);
        $this->assertNull(ll_tools_wordset_games_build_launch_entry('space-shooter', $ws, $child));
    }

    public function test_young_child_home_has_direct_picture_games_without_catalog_ui(): void
    {
        $fixture = $this->createGamesFixture(6);
        $child = $fixture['user_id'];
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $ws = $fixture['wordset_id'];
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, '0-4'));
        wp_set_current_user($child);
        ll_tools_zipa_save_settings($ws, ['enabled' => true, 'audience' => 'everyone']);
        update_term_meta($ws, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$this->busyPicturesScene($fixture['eligible_word_ids'])]);
        $term = get_term($ws, 'wordset');
        set_query_var('ll_wordset_page', $term->slug);
        set_query_var('ll_wordset_view', '');
        $home = ll_tools_render_wordset_page_content($ws);
        $this->assertStringContainsString('data-ll-young-child-games', $home);
        $this->assertMatchesRegularExpression('/<button[^>]+aria-label="Busy Pictures"[^>]+data-ll-busy-pictures-open/s', $home);
        $this->assertMatchesRegularExpression('/<button[^>]+aria-label="Bubble Pop"[^>]+data-ll-young-bubble-pop/s', $home);
        $this->assertChildHomeUsesCatalogGamePreviews($home, 0);
        $this->assertStringContainsString('data-ll-young-game-run', $home);
        $this->assertStringNotContainsString('data-ll-wordset-games-catalog', $home);
        $this->assertStringNotContainsString('data-ll-wordset-game-length-picker', $home);
        $this->assertStringNotContainsString('#ll_game=bubble-pop', $home);
        $this->assertTrue(wp_script_is('ll-wordset-games-js', 'enqueued'));
        $this->assertTrue(wp_script_is('ll-zipa-games', 'enqueued'), 'Busy Pictures still supports voice identification.');
        $this->assertSame(['bubble-pop', 'frog-pond'], array_keys(ll_tools_wordset_games_shell_catalog()));
        $catalog = ll_tools_wordset_games_build_catalog($ws, $child, false);
        $this->assertSame(['bubble-pop', 'frog-pond'], array_keys($catalog));
        $this->assertTrue($catalog['frog-pond']['payload_deferred']);
        $this->assertSame([], $catalog['frog-pond']['words']);
        $this->assertSame($catalog['bubble-pop']['available_word_count'], $catalog['frog-pond']['available_word_count']);
        $this->assertArrayNotHasKey('frog-pond', ll_tools_wordset_games_build_catalog($ws, $child, true, [$fixture['category_id']]));
        $this->assertTrue(ll_tools_wordset_games_build_launch_entry('bubble-pop', $ws, $child)['launchable']);
        foreach (['space-shooter', 'unscramble', 'line-up', 'speaking-stack', 'speaking-practice'] as $slug) {
            $this->assertNull(ll_tools_wordset_games_build_launch_entry($slug, $ws, $child), $slug);
        }
        $this->assertSame(['bubble-pop'], ll_tools_wordset_level_game_slugs($child));
        $this->assertSame([], ll_tools_zipa_build_catalog($ws, ll_tools_zipa_get_settings($ws), false));

        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, '5+'));
        $this->assertArrayHasKey('space-shooter', ll_tools_wordset_games_shell_catalog());
        $this->assertArrayHasKey('speaking-stack', ll_tools_zipa_catalog_metadata());
    }

    public function test_middle_child_home_offers_picture_shortcuts_and_the_full_games_page(): void
    {
        $fixture = $this->createGamesFixture(6);
        $child = $fixture['user_id'];
        $wordset_id = $fixture['wordset_id'];
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, '5-9'));
        wp_set_current_user($child);
        ll_tools_zipa_save_settings($wordset_id, ['enabled' => true, 'audience' => 'everyone']);
        update_term_meta($wordset_id, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, [$this->busyPicturesScene($fixture['eligible_word_ids'])]);

        $wordset = get_term($wordset_id, 'wordset');
        set_query_var('ll_wordset_page', $wordset->slug);
        set_query_var('ll_wordset_view', '');
        $home = ll_tools_render_wordset_page_content($wordset_id);
        $this->assertMatchesRegularExpression('/data-ll-young-child-games.*?<button[^>]+data-ll-busy-pictures-open.*?<button[^>]+data-ll-young-bubble-pop.*?<a[^>]+ll-wordset-young-games__all.*?<span>All games<\/span>/s', $home);
        $this->assertChildHomeUsesCatalogGamePreviews($home, 2);
        $this->assertStringContainsString(esc_url(ll_tools_get_wordset_page_view_url($wordset, 'games')), $home);
        $this->assertStringContainsString('data-ll-young-game-run="text"', $home);
        $this->assertStringContainsString('data-ll-wordset-game-return aria-label="Close">Close</button>', $home);
        $this->assertStringNotContainsString('data-ll-wordset-games-catalog', $home);
        $this->assertTrue(wp_style_is('ll-wordset-games-css', 'enqueued'));
        $zipa = wp_scripts()->get_inline_script_data('ll-zipa-games', 'before');
        $this->assertStringContainsString('"busyPicturesOnly":true', $zipa);
        $this->assertTrue(ll_tools_wordset_games_build_launch_entry('bubble-pop', $wordset_id, $child)['launchable']);

        $this->completeLlToolsSimulatedRequest();
        set_query_var('ll_wordset_view', 'games');
        $games = ll_tools_render_wordset_page_content($wordset_id);
        $this->assertStringNotContainsString('data-ll-young-game-run', $games);
        $this->assertStringContainsString('data-ll-wordset-games-catalog', $games);
        $this->assertStringContainsString('data-game-slug="space-shooter"', $games);
        $this->assertStringContainsString('data-game-slug="frog-pond"', $games);
        $zipa = wp_scripts()->get_inline_script_data('ll-zipa-games', 'before');
        $this->assertStringContainsString('"busyPicturesOnly":false', $zipa);
    }

    private function assertChildHomeUsesCatalogGamePreviews(string $home, int $mistakeLimit): void
    {
        $this->assertMatchesRegularExpression('/<button[^>]+aria-label="Frog Pond"[^>]+data-ll-young-frog-pond[^>]*>.*?game-preview-frog-pond\.webp/s', $home);
        $this->assertTrue(wp_script_is('ll-tools-frog-pond', 'enqueued'));
        $this->assertTrue(wp_style_is('ll-tools-frog-pond-css', 'enqueued'));
        $this->assertContains('ll-tools-frog-pond', wp_scripts()->registered['ll-wordset-games-js']->deps);
        $localized = (string) wp_scripts()->get_data('ll-wordset-pages-js', 'data');
        $this->assertSame(1, preg_match('/var llWordsetPageData = (\{.*\});/s', $localized, $matches));
        $games = json_decode($matches[1], true)['games'];
        $this->assertTrue($games['directPictureGame']);
        $this->assertSame('Frog Pond', $games['frogPond']['text']['title']);
        $this->assertSame($mistakeLimit, $games['frogPond']['mistakeLimit']);
        $this->assertSame(!ll_tools_is_young_child_profile(), $games['frogPond']['showWords']);
        $stills = ll_tools_wordset_games_preview_assets();
        $clips = ll_tools_wordset_games_motion_preview_assets();
        foreach (['busy-pictures' => 'data-ll-busy-pictures-open', 'bubble-pop' => 'data-ll-young-bubble-pop'] as $slug => $opener) {
            $this->assertSame(1, preg_match('/<button\b[^>]*\b' . $opener . '\b[^>]*>(.*?)<\/button>/s', $home, $matches), $slug);
            $preview = $matches[1];
            $this->assertStringContainsString('<picture>', $preview, $slug);
            $this->assertStringContainsString('media="(prefers-reduced-motion: no-preference)"', $preview, $slug);
            $this->assertStringContainsString('srcset="' . esc_url(LL_TOOLS_BASE_URL . $clips[$slug]) . '"', $preview, $slug);
            $this->assertStringContainsString('src="' . esc_url(LL_TOOLS_BASE_URL . $stills[$slug]) . '"', $preview, $slug);
            $this->assertStringContainsString('loading="lazy"', $preview, $slug);
        }
    }

    public function test_frog_pond_games_page_uses_profile_mistake_limits_even_when_words_are_hidden(): void
    {
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $ws = (int) $wordset->term_id;
        update_term_meta($ws, 'll_wordset_hide_lesson_text_for_non_text_quiz', 1);
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        foreach (['guest' => 1, '5-9' => 2, '10+' => 1] as $profile => $limit) {
            if ($profile !== 'guest') {
                $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, $profile));
            }
            wp_set_current_user($profile === 'guest' ? 0 : $child);
            set_query_var('ll_wordset_page', $wordset->slug);
            set_query_var('ll_wordset_view', 'games');
            ll_tools_render_wordset_page_content($ws);
            $localized = (string) wp_scripts()->get_data('ll-wordset-pages-js', 'data');
            $this->assertGreaterThan(0, preg_match_all('/var llWordsetPageData = (\{.*\});/', $localized, $matches));
            $games = json_decode(end($matches[1]), true)['games'];
            $this->assertFalse($games['preReader'], $profile);
            $this->assertFalse($games['frogPond']['showWords'], $profile);
            $this->assertSame($limit, $games['frogPond']['mistakeLimit'], $profile);
            $this->completeLlToolsSimulatedRequest();
        }
    }

    public function test_frog_pond_launch_respects_hidden_words_for_every_child_age_range(): void
    {
        $fixture = $this->createGamesFixture(9);
        $child = $fixture['user_id'];
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        wp_set_current_user($child);
        $hidden = $fixture['eligible_word_ids'][0];
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$hidden]]);
        foreach (['0-4', '5-9', '10+'] as $age) {
            $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, $age));
            $_REQUEST = $_POST = [
                'wordset_id' => $fixture['wordset_id'],
                'nonce' => wp_create_nonce('ll_user_study'),
                'game_slug' => 'frog-pond',
            ];
            try {
                $response = $this->runJsonEndpoint('ll_tools_wordset_games_launch_ajax');
            } finally {
                $_REQUEST = $_POST = [];
            }
            $this->assertTrue($response['success'], $age);
            $game = $response['data']['game'];
            $this->assertSame('frog-pond', $game['slug']);
            $this->assertTrue($game['launchable'], $age);
            $ids = array_column($game['words'], 'id');
            $this->assertGreaterThanOrEqual(5, count($ids), $age);
            $this->assertNotContains($hidden, $ids, $age);
            $this->assertNotContains($fixture['out_of_scope_word_id'], $ids, $age);
        }
    }

    private function publishGameLesson(int $ws, int $category): int
    {
        return self::factory()->post->create([
            'post_type' => 'll_vocab_lesson', 'post_status' => 'publish',
            'meta_input' => [LL_TOOLS_VOCAB_LESSON_WORDSET_META => $ws, LL_TOOLS_VOCAB_LESSON_CATEGORY_META => $category],
        ]);
    }

    public function test_game_lesson_parameter_distinguishes_an_absent_selection_from_invalid_links(): void
    {
        $this->assertNull(ll_tools_wordset_games_requested_category([]));
        $this->assertSame(123, ll_tools_wordset_games_requested_category(['ll_game_category' => '123']));
        foreach (['', '0', '-1', '123abc', '1.2', '1e2', ['123'], str_repeat('9', 40)] as $invalid) {
            $this->assertSame(0, ll_tools_wordset_games_requested_category(['ll_game_category' => $invalid]));
        }
    }

    public function test_lesson_map_only_opens_for_the_current_visible_explicit_assignment(): void
    {
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cat = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($cat, $ws);
        $lesson = $this->publishGameLesson($ws, $cat);
        $other = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($other, $ws);
        $other_lesson = $this->publishGameLesson($ws, $other);
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $request = ['ll_lesson_activity' => 'map-labels', 'll_activity_lesson' => (string) $lesson];
        $this->assertSame(0, ll_tools_lesson_map_target($request));
        $settings = ['categories' => [$cat], 'map' => 'biblical-geography'];
        foreach ([['map' => '../other'], ['categories' => [$cat . 'x']], ['categories' => array_fill(0, 65, $cat)]] as $bad) {
            update_term_meta($ws, 'll_tools_lesson_activities', ['map-labels' => $bad + $settings]);
            $this->assertSame(0, ll_tools_lesson_map_target($request));
        }
        update_term_meta($ws, 'll_tools_lesson_activities', ['map-labels' => $settings]);
        $this->assertSame($lesson, (int) (ll_tools_wordset_page_get_published_vocab_lesson_category_map($ws)['map'][$cat] ?? 0));
        $this->assertSame(['map-labels'], array_column(ll_tools_lesson_activities_for_category($ws, $cat), 'id'));
        $this->assertSame($lesson, ll_tools_lesson_map_target($request));
        $this->assertSame([5, 5], array_map('count', array_column(ll_tools_biblical_map_boards(), 'places')));
        ob_start();
        ll_tools_lesson_map_page($lesson);
        $html = ob_get_clean();
        $this->assertStringContainsString('var LLLessonMap = ', $html);
        $this->assertStringContainsString('/js/lesson-map.js', $html);
        $this->assertStringContainsString('/css/lesson-map.css', $html);
        foreach ([$other_lesson, [$lesson], '0' . $lesson, $lesson . 'oops', -1, ''] as $bad) {
            $this->assertSame(0, ll_tools_lesson_map_target(['ll_activity_lesson' => $bad] + $request));
        }
        $this->assertSame(0, ll_tools_lesson_map_target(['ll_lesson_activity' => 'family-tree'] + $request));
        $this->assertStringNotContainsString('map-labels', ll_tools_render_wordset_games_shell(['wordset_term' => get_term($ws)]));
        wp_update_post(['ID' => $lesson, 'post_password' => 'hidden']);
        $this->assertSame(0, ll_tools_lesson_map_target($request));
        wp_update_post(['ID' => $lesson, 'post_password' => '', 'post_status' => 'draft']);
        $this->assertSame(0, ll_tools_lesson_map_target($request));
        delete_term_meta($ws, 'll_tools_lesson_activities');
        $this->assertSame([], ll_tools_lesson_activities_for_category($ws, $cat));
    }

    public function test_game_lesson_ajax_uses_only_the_selected_lesson_even_before_study_or_with_progress_elsewhere(): void
    {
        $fixture = $this->createGamesFixture(5);
        $ws = $fixture['wordset_id'];
        $starter = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $starter);
        update_term_meta($ws, 'll_tools_games_starter_category_id', $starter);
        $lesson = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'School colours']);
        ll_tools_set_category_wordset_owner($lesson, $ws);
        $this->publishGameLesson($ws, $lesson);
        update_term_meta($lesson, 'll_quiz_prompt_type', 'audio');
        update_term_meta($lesson, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($lesson, ['space-shooter', 'bubble-pop']);
        $ids = [];
        foreach (['Red', 'Blue', 'Green', 'Yellow', 'Orange'] as $name) {
            $ids[] = $this->createWordWithGameMedia($name, $name, $lesson, $ws, true, ['isolation' => $name]);
        }
        // A shared word must be attributed to the chosen lesson for game progress.
        $shared = $fixture['eligible_word_ids'][0];
        $ids[] = $shared;
        wp_set_post_terms($shared, [$lesson], 'word-category', true);
        update_user_meta($fixture['user_id'], LL_TOOLS_USER_STARRED_META, [$fixture['eligible_word_ids'][1]]);
        $this->completeLlToolsSimulatedRequest();

        foreach ([0, $fixture['user_id']] as $uid) {
            wp_set_current_user($uid);
            $this->assertTrue(ll_tools_wordset_games_can_offer_lesson($ws, $lesson, $uid));
            $request = function (string $slug = '', string|array|null $category = null) use ($ws, $uid, $lesson): array {
                $_REQUEST = $_POST = [
                    'wordset_id' => $ws, 'game_slug' => $slug, 'll_game_category' => $category ?? (string) $lesson,
                    'nonce' => wp_create_nonce($uid ? 'll_user_study' : 'll_wordset_guest_games_' . $ws),
                ];
                try {
                    return $this->runJsonEndpoint($slug === '' ? 'll_tools_wordset_games_bootstrap_ajax' : 'll_tools_wordset_games_launch_ajax');
                } finally {
                    $_REQUEST = $_POST = [];
                }
            };
            $catalog = $request();
            $this->assertTrue($catalog['success']);
            $games = $catalog['data']['games'];
            $this->assertEqualsCanonicalizing(['frog-pond', 'dragon-hatchery', 'bubble-pop', 'space-shooter'], array_keys($games));
            foreach ($games as $slug => $card) {
                $this->assertSame(count($ids), $card['available_word_count'], $slug);
                $this->assertSame([], $card['words']);
                $launch = $request($slug);
                $this->assertTrue($launch['success'], $slug);
                $entry = $launch['data']['game'];
                $this->assertTrue($entry['launchable']);
                $this->assertSame([$lesson], $entry['category_ids']);
                $this->assertEqualsCanonicalizing($ids, array_column($entry['words'], 'id'), $slug);
                $this->assertSame([$lesson], array_unique(array_column($entry['words'], 'category_id')));
            }
            $this->assertFalse($request('frog-pond', [$lesson])['success']);
            $this->assertFalse($request('frog-pond', $lesson . 'bad')['success']);
            $this->assertFalse($request('line-up')['success']);
        }
    }

    public function test_game_lesson_does_not_expose_protected_lesson_or_fall_back_when_too_small(): void
    {
        $fixture = $this->createGamesFixture(5);
        $ws = $fixture['wordset_id'];
        $category = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Small group']);
        ll_tools_set_category_wordset_owner($category, $ws);
        $this->setCategoryEnabledGames($category, ['bubble-pop']);
        $post = $this->publishGameLesson($ws, $category);
        for ($i = 1; $i <= 4; $i++) {
            $this->createWordWithGameMedia("Small $i", "Small $i", $category, $ws, true, ['isolation' => "Small $i"]);
        }
        wp_set_current_user(0);
        $this->completeLlToolsSimulatedRequest();
        $this->assertArrayNotHasKey($category, ll_tools_wordset_games_lesson_options($ws, 0));
        $this->assertFalse(ll_tools_wordset_games_can_offer_lesson($ws, $category));
        $round = ll_tools_wordset_games_lesson_catalog($ws, 0, $category, 'frog-pond')['frog-pond'];
        $this->assertFalse($round['launchable']);
        $this->assertSame([$category], $round['category_ids']);
        $this->assertSame(4, $round['available_word_count']);
        wp_update_post(['ID' => $post, 'post_password' => 'class']);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame([], ll_tools_wordset_games_lesson_catalog($ws, 0, $category, 'frog-pond'));
    }

    public function test_game_lesson_selection_rechecks_visibility_ownership_and_per_game_exclusions(): void
    {
        $fixture = $this->createGamesFixture(5);
        $ws = $fixture['wordset_id'];
        $uid = $fixture['user_id'];
        $lesson = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $lesson);
        $this->publishGameLesson($ws, $lesson);
        wp_set_current_user($uid);
        $foreign = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($foreign, self::factory()->term->create(['taxonomy' => 'wordset']));
        foreach ([0, $foreign] as $invalid) {
            $this->assertFalse(ll_tools_wordset_games_can_offer_lesson($ws, $invalid, $uid));
            $this->assertSame([], ll_tools_wordset_games_lesson_catalog($ws, $uid, $invalid, 'frog-pond'));
        }
        $this->assertTrue(ll_tools_wordset_games_lesson_catalog($ws, $uid, $lesson, 'frog-pond')['frog-pond']['launchable']);
        set_query_var('ll_wordset_view', 'games');
        $_GET['ll_game_category'] = (string) $lesson;
        try {
            $html = ll_tools_render_wordset_page_content($ws);
            $this->assertStringContainsString('data-ll-game-lesson', $html);
            $this->assertStringContainsString('value="' . $lesson . '" selected=', $html);
            $this->assertStringContainsString('data-game-slug="frog-pond"', $html);
            $this->assertStringNotContainsString('data-game-slug="unscramble"', $html);
            $_GET['ll_game_category'] = 'wrong';
            $this->assertStringNotContainsString('data-game-slug="frog-pond"', ll_tools_render_wordset_page_content($ws));
        } finally {
            unset($_GET['ll_game_category']);
            set_query_var('ll_wordset_view', '');
        }
        ll_tools_save_user_study_goals(['ignored_category_ids' => [$lesson]], $uid);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse(ll_tools_wordset_games_can_offer_lesson($ws, $lesson, $uid));
        $this->assertSame([], ll_tools_wordset_games_lesson_catalog($ws, $uid, $lesson, 'frog-pond'));
        wp_set_current_user(0);
        $this->setCategoryEnabledGames($lesson, ['space-shooter']);
        $this->assertSame(['space-shooter'], array_keys(ll_tools_wordset_games_lesson_catalog($ws, 0, $lesson)));
        foreach (['frog-pond', 'dragon-hatchery', 'bubble-pop'] as $slug) {
            $this->assertSame([], ll_tools_wordset_games_lesson_catalog($ws, 0, $lesson, $slug));
        }
        $this->setCategoryEnabledGames($lesson, []);
        $this->assertFalse(ll_tools_wordset_games_can_offer_lesson($ws, $lesson));
        $this->assertSame([], ll_tools_wordset_games_lesson_catalog($ws, 0, $lesson));
        $this->setCategoryEnabledGames($lesson, ['bubble-pop']);
        // Copies inherit their source's visibility. The per-copy override is authoritative here.
        $source = ll_tools_get_category_isolation_source_id($lesson);
        update_term_meta($lesson, $source && $source !== $lesson
            ? LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY : LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->completeLlToolsSimulatedRequest();
        $this->assertTrue(ll_tools_is_category_private($lesson));
        $this->assertFalse(ll_tools_wordset_games_can_offer_lesson($ws, $lesson));
        $this->assertSame([], ll_tools_wordset_games_lesson_catalog($ws, 0, $lesson, 'frog-pond'));
    }

    public function test_bingol_frog_pond_broadens_only_the_default_starter_to_level_one_picture_lessons(): void
    {
        $fixture = static fn(array $data): array => ['term_id' => 7970] + $data;
        add_filter('wp_insert_term_data', $fixture);
        try {
            $ws = self::factory()->term->create(['taxonomy' => 'wordset', 'slug' => 'bingol-merkez']);
        } finally {
            remove_filter('wp_insert_term_data', $fixture);
        }
        delete_term_meta($ws, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        $lessons = $ids = [];
        foreach ([
            'Hayvanlar 1' => ['Dog', 'Cat', 'Sheep', 'Horse', 'Goat'],
            'Fruit' => ['Lemon', 'Pear', 'Apple'],
            'Kitchen' => ['Cup', 'Plate', 'Spoon'],
            'Captioned' => ['My cup'],
            'Disabled' => ['Chair'],
            'Advanced' => ['Chandelier'],
        ] as $name => $labels) {
            $cid = $lessons[$name] = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => $name]);
            ll_tools_set_category_wordset_owner($cid, $ws);
            update_term_meta($cid, 'll_quiz_prompt_type', 'audio');
            update_term_meta($cid, 'll_quiz_option_type', $name === 'Captioned' ? 'image_text_translation' : 'image');
            $this->setCategoryEnabledGames($cid, $name === 'Disabled' ? ['space-shooter'] : ['bubble-pop']);
            foreach ($labels as $label) {
                $ids[$name][] = $this->createWordWithGameMedia($label, $label, $cid, $ws, true, ['isolation' => $label]);
            }
        }
        update_term_meta($ws, 'll_wordset_category_ordering_mode', 'prerequisite');
        update_term_meta($ws, 'll_wordset_category_prerequisites', [$lessons['Advanced'] => [$lessons['Kitchen']]]);
        wp_set_post_terms($ids['Captioned'][0], [$lessons['Kitchen']], 'word-category', true);
        $this->completeLlToolsSimulatedRequest();
        $animals = $ids['Hayvanlar 1'];
        $other = array_merge($ids['Fruit'], $ids['Kitchen']);
        $level = array_merge($animals, $other);
        wp_set_current_user(0);
        $this->assertEqualsCanonicalizing($animals, array_column(ll_tools_wordset_games_build_launch_entry('frog-pond', $ws)['words'], 'id'));
        $site = static fn(): string => 'https://zazacaogren.com/';
        add_filter('home_url', $site);
        try {
            foreach ([0, $uid] as $user) {
                wp_set_current_user($user);
                $catalog = ll_tools_wordset_games_build_catalog($ws, $user, false);
                $this->assertSame(count($animals), $catalog['bubble-pop']['available_word_count']);
                $this->assertSame(count($level), $catalog['frog-pond']['available_word_count']);
                $this->assertSame([], $catalog['frog-pond']['words']);
                $_REQUEST = $_POST = [
                    'wordset_id' => $ws, 'game_slug' => 'frog-pond',
                    'nonce' => wp_create_nonce($user ? 'll_user_study' : 'll_wordset_guest_games_' . $ws),
                ];
                $response = $this->runJsonEndpoint('ll_tools_wordset_games_launch_ajax');
                $this->assertTrue($response['success']);
                $this->assertEqualsCanonicalizing($level, array_column($response['data']['game']['words'], 'id'));
            }
            update_term_meta($ws, 'll_tools_games_starter_category_id', $lessons['Hayvanlar 1']);
            $this->assertEqualsCanonicalizing($animals, array_column(ll_tools_wordset_games_build_launch_entry('frog-pond', $ws)['words'], 'id'));
            delete_term_meta($ws, 'll_tools_games_starter_category_id');
            foreach (['Fruit', 'Kitchen'] as $name) {
                foreach ($ids[$name] as $id) {
                    $this->seedWordProgressRow($uid, $id, $lessons[$name], $ws, ['total_coverage' => 1]);
                }
            }
            $this->completeLlToolsSimulatedRequest();
            $this->assertEqualsCanonicalizing($other, array_column(ll_tools_wordset_games_build_launch_entry('frog-pond', $ws)['words'], 'id'));
            $child = self::factory()->user->create(['role' => 'subscriber']);
            $this->assertTrue(ll_tools_family_link_child($uid, $child));
            $this->assertIsArray(ll_tools_family_set_child_age_range($uid, $child, '5-9'));
            $hidden = $ids['Kitchen'][0];
            update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$hidden]]);
            $this->seedWordProgressRow($child, $ids['Fruit'][0], $lessons['Fruit'], $ws, ['total_coverage' => 1]);
            wp_set_current_user($child);
            $this->completeLlToolsSimulatedRequest();
            $entry = ll_tools_wordset_games_build_launch_entry('frog-pond', $ws);
            $this->assertEqualsCanonicalizing(array_diff($level, [$hidden]), array_column($entry['words'], 'id'));
        } finally {
            remove_filter('home_url', $site);
            $_REQUEST = $_POST = [];
        }
    }

    public function test_new_course_automatically_finds_a_playable_lesson_and_honors_saved_exclusions(): void
    {
        wp_set_current_user(0);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $lessons = [];
        foreach (['First', 'Next', 'Disabled'] as $title) {
            $cid = $lessons[] = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => $title]);
            ll_tools_set_category_wordset_owner($cid, $ws);
            $this->publishGameLesson($ws, $cid);
            update_term_meta($cid, 'll_quiz_prompt_type', 'audio');
            update_term_meta($cid, 'll_quiz_option_type', 'image');
            for ($i = 0; $i < 6; ++$i) {
                $label = "$title $i";
                $this->createWordWithGameMedia($label, $label, $cid, $ws, true,
                    $title === 'First' && $i > 1 ? [] : ['isolation' => $label]);
            }
        }
        update_term_meta($ws, LL_TOOLS_WORDSET_STARTER_LESSON_META, $lessons[0]);
        $this->setCategoryEnabledGames($lessons[2], []);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame($lessons[1], ll_tools_wordset_games_picture_starter($ws));
        $catalog = ll_tools_wordset_games_build_catalog($ws, 0, false);
        foreach (['bubble-pop', 'space-shooter', 'frog-pond', 'dragon-hatchery'] as $slug) {
            $this->assertTrue($catalog[$slug]['launchable'], $slug);
            $entry = ll_tools_wordset_games_build_launch_entry($slug, $ws);
            $this->assertTrue($entry['launchable'], $slug);
            $this->assertSame([$lessons[1]], $entry['category_ids'], $slug);
        }
        $this->assertArrayNotHasKey('hungry-monsters', $catalog);
        $this->setCategoryEnabledGames($lessons[1], ['space-shooter']);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame(0, ll_tools_wordset_games_picture_starter($ws));
        $this->assertNull(ll_tools_wordset_games_build_launch_entry('dragon-hatchery', $ws));
        $this->assertTrue(ll_tools_wordset_games_build_launch_entry('space-shooter', $ws)['launchable']);
    }

    public function test_automatic_picture_games_use_an_opted_in_starter_until_five_studied_pictures_are_ready(): void
    {
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        delete_term_meta($ws, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        $starter = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($starter, $ws);
        $this->publishGameLesson($ws, $starter);
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $starter);
        update_term_meta($ws, 'll_tools_games_starter_category_id', $starter);
        update_term_meta($starter, 'll_quiz_prompt_type', 'audio');
        update_term_meta($starter, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($starter, ['space-shooter', 'bubble-pop']);
        $words = [];
        foreach (['Red', 'Blue', 'Green', 'Yellow', 'Orange', 'Purple'] as $name) {
            $words[] = $this->createWordWithGameMedia($name, $name, $starter, $ws, true, ['isolation' => $name]);
        }
        wp_set_current_user($uid);
        foreach (array_slice($words, 0, 2) as $id) {
            $this->seedWordProgressRow($uid, $id, $starter, $ws, ['total_coverage' => 1]);
        }
        $this->completeLlToolsSimulatedRequest();
        $before = ll_tools_wordset_games_build_catalog($ws, $uid, false);
        foreach (['bubble-pop', 'space-shooter'] as $slug) {
            $this->assertSame(2, $before[$slug]['available_word_count'], $slug);
            $this->assertFalse($before[$slug]['launchable'], $slug);
            $this->assertFalse(ll_tools_wordset_games_build_launch_entry($slug, $ws, $uid)['launchable'], $slug);
        }

        update_term_meta($ws, 'll_tools_games_allow_starter_top_up', '1');
        foreach ([2, 5] as $studied) {
            if ($studied === 5) {
                foreach (array_slice($words, 2, 3) as $id) {
                    $this->seedWordProgressRow($uid, $id, $starter, $ws, ['total_coverage' => 1]);
                }
            }
            $this->completeLlToolsSimulatedRequest();
            $expected = $studied === 2 ? $words : array_slice($words, 0, 5);
            $catalog = ll_tools_wordset_games_build_catalog($ws, $uid, false);
            foreach (['frog-pond', 'dragon-hatchery', 'bubble-pop', 'space-shooter'] as $slug) {
                $this->assertTrue($catalog[$slug]['launchable'], $slug);
                $this->assertSame(count($expected), $catalog[$slug]['available_word_count'], $slug);
                $launch = ll_tools_wordset_games_build_launch_entry($slug, $ws, $uid);
                $this->assertTrue($launch['launchable'], $slug);
                $this->assertEqualsCanonicalizing($expected, array_column($launch['words'], 'id'), $slug);
            }
        }
    }

    public function test_frog_pond_starter_keeps_partial_child_progress_playable_without_changing_bubble_pop_or_adults(): void
    {
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        delete_term_meta($ws, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        $starter = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($starter, $ws);
        update_term_meta($ws, 'll_tools_games_starter_category_id', $starter);
        update_term_meta($starter, 'll_quiz_prompt_type', 'audio');
        update_term_meta($starter, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($starter, ['bubble-pop']);
        $words = [];
        for ($i = 0; $i < 6; ++$i) {
            $words[] = $this->createWordWithGameMedia("Pond $i", "Picture $i", $starter, $ws, true, ['isolation' => "Pond $i"]);
        }
        $noImage = $this->createWordWithGameMedia('Audio only', 'No picture', $starter, $ws, false, ['isolation' => 'Audio only']);
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$words[5]]]);
        $visible = array_slice($words, 0, 5);
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        foreach (['0-4' => 0, '5-9' => 1, '10+' => 4, 'adult' => 1] as $age => $studied) {
            $child = $age !== 'adult';
            $uid = $child ? self::factory()->user->create(['role' => 'subscriber']) : $parent;
            if ($child) {
                $this->assertTrue(ll_tools_family_link_child($parent, $uid));
                $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $uid, $age));
            }
            wp_set_current_user($uid);
            $this->seedWordProgressRow($uid, $noImage, $starter, $ws, ['total_coverage' => 1]);
            foreach (array_slice($visible, 0, $studied) as $id) {
                $this->seedWordProgressRow($uid, $id, $starter, $ws, ['total_coverage' => 1]);
            }
            $this->assertTrue(ll_tools_wordset_games_progress_scope($ws, $uid)['has_progress']);
            $expected = $child ? $visible : array_slice($visible, 0, $studied);
            foreach ([false, true] as $full) {
                $catalog = ll_tools_wordset_games_build_catalog($ws, $uid, $full);
                $this->assertSame($studied, $catalog['bubble-pop']['available_word_count'], $age);
                $this->assertFalse($catalog['bubble-pop']['launchable'], $age);
                $frog = $catalog['frog-pond'];
                $this->assertSame($child, $frog['launchable'], $age);
                $this->assertSame(count($expected), $frog['available_word_count'], $age);
                $this->assertEqualsCanonicalizing($full ? $expected : [], array_column($frog['words'], 'id'), $age);
            }
            $launch = ll_tools_wordset_games_build_launch_entry('frog-pond', $ws, $uid);
            $this->assertSame($child, $launch['launchable'], $age);
            $this->assertEqualsCanonicalizing($expected, array_column($launch['words'], 'id'), $age);
            $this->assertFalse(ll_tools_wordset_games_build_launch_entry('bubble-pop', $ws, $uid)['launchable'], $age);
        }
    }

    public function test_frog_pond_starter_respects_lesson_visibility_and_game_settings_even_with_prior_progress(): void
    {
        $fixture = $this->createGamesFixture(6);
        $ws = $fixture['wordset_id'];
        $starter = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        $this->assertNotWPError(wp_update_term($starter, 'word-category', ['name' => 'Hayvanlar 1']));
        $this->assertSame($starter, ll_tools_wordset_games_starter_category_id($ws));
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, '0-4'));
        wp_set_current_user($child);
        $this->seedWordProgressRow($child, $fixture['missing_image_word_id'], $starter, $ws, ['total_coverage' => 1]);
        $this->assertTrue(ll_tools_wordset_games_build_launch_entry('frog-pond', $ws, $child)['launchable']);
        foreach (['hidden', 'game disabled'] as $reason) {
            update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, $reason === 'hidden' ? ['categories' => [$starter]] : []);
            if ($reason === 'game disabled') {
                $this->setCategoryEnabledGames($starter, ['space-shooter']);
            }
            foreach ([false, true] as $full) {
                $catalog = ll_tools_wordset_games_build_catalog($ws, $child, $full);
                $this->assertFalse($catalog['frog-pond']['launchable'], $reason);
                $this->assertSame(0, $catalog['frog-pond']['available_word_count'], $reason);
            }
            $entry = ll_tools_wordset_games_build_launch_entry('frog-pond', $ws, $child);
            $this->assertFalse($entry['launchable'], $reason);
            $this->assertSame([], $entry['words'], $reason);
        }
    }

    public function test_child_selection_plans_exclude_restricted_words_and_the_youngest_profiles_cannot_open_advanced_modes(): void
    {
        $fixture = $this->createGamesFixture(10);
        $child = $fixture['user_id'];
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, '0-4'));
        wp_set_current_user($child);
        $ws = $fixture['wordset_id'];
        $category = ll_tools_get_effective_category_id_for_wordset($fixture['category_id'], $ws, true);
        $categories = [$category ?: $fixture['category_id']];
        $candidates = $fixture['eligible_word_ids'];
        $hidden = $candidates[0];
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$hidden]]);
        foreach (['self-check', 'gender'] as $mode) {
            $this->assertWPError(ll_tools_build_user_study_selection_launch_plan($child, $ws, $categories, '', $mode));
            $this->assertNull(ll_tools_wordset_level_quiz($ws, $child, [], $mode));
            $widget = ll_flashcards_enqueue_and_localize(['wordset' => '', 'quiz_mode' => $mode], [], false, [], '');
            $this->assertSame(['learning', 'practice', 'listening'], $widget['availableModes']);
            $this->assertContains($widget['quiz_mode'], $widget['availableModes']);
        }
        foreach (['0-4', '5+'] as $age) {
            $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, $age));
            $plan = ll_tools_build_user_study_selection_launch_plan($child, $ws, $categories, '', 'practice', $candidates);
            $this->assertNotWPError($plan);
            $this->assertEqualsCanonicalizing(array_slice($candidates, 1), $plan['word_ids']);
            $hiddenOnly = ll_tools_build_user_study_selection_launch_plan($child, $ws, $categories, '', 'practice', [$hidden]);
            $this->assertSame([], $hiddenOnly['word_ids']);
        }
        $this->assertContains('gender', ll_tools_get_study_launch_mode_order(true, $child));
    }

    public function test_initial_games_page_renders_pending_zipa_cards_only_for_its_audience(): void
    {
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);
        $wordsetId = (int) $wordset->term_id;
        wp_set_current_user(0);
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', 'games');

        $this->assertTrue(ll_tools_zipa_save_settings($wordsetId, ['enabled' => true, 'audience' => 'managers']));
        $restrictedHtml = ll_tools_render_wordset_page_content($wordsetId);
        $this->assertStringContainsString('data-ll-wordset-games-root', $restrictedHtml);
        $this->assertStringNotContainsString('data-ll-wordset-zipa-catalog-card', $restrictedHtml);

        $this->assertTrue(ll_tools_zipa_save_settings($wordsetId, ['enabled' => true, 'audience' => 'everyone']));
        $publicHtml = ll_tools_render_wordset_page_content($wordsetId);
        preg_match_all('/<article[^>]*data-ll-wordset-game-card[^>]*data-game-slug="([^"]+)"[^>]*>.*?<\/article>/s', $publicHtml, $cards);
        $this->assertSame('speaking-stack', end($cards[1]));
        $this->assertNotContains('speaking-practice', $cards[1]);
        $this->assertContains('space-shooter', $cards[1]);
        $this->assertContains('bubble-pop', $cards[1]);
        $this->assertCount(1, array_filter($cards[0], static fn(string $card): bool => str_contains($card, 'data-ll-wordset-zipa-catalog-card')));

        foreach (array_combine(array_slice($cards[1], -1), array_slice($cards[0], -1)) as $slug => $card) {
            $this->assertMatchesRegularExpression('/<article[^>]*data-ll-wordset-zipa-pending\s+aria-busy="true"[^>]*>/', $card);
            $this->assertStringContainsString(esc_html(ll_tools_zipa_catalog_metadata()[$slug]['title']), $card);
            $this->assertMatchesRegularExpression('/<button[^>]+data-ll-wordset-game-launch\s+disabled>/', $card);
            $this->assertStringNotContainsString('ll-wordset-game-card__launch--login', $card);
        }
    }

    public function test_retired_speaking_practice_is_only_in_the_hosted_preview_catalog(): void
    {
        $fixture = $this->createSpeakingGamesFixture(6);
        $wordsetId = (int) $fixture['wordset_id'];
        wp_set_current_user((int) $fixture['user_id']);
        $this->assertArrayNotHasKey('speaking-practice', ll_tools_zipa_catalog_metadata());
        $this->assertArrayHasKey('speaking-practice', ll_tools_zipa_catalog_metadata(true));
        $this->assertNotContains('speaking-practice', ll_tools_wordset_level_game_slugs());

        $settings = ['enabled' => true, 'hostedEnabled' => true, 'audience' => 'everyone', 'cardIds' => []];
        $catalog = ll_tools_zipa_build_catalog($wordsetId, $settings, false);
        $this->assertSame(['speaking-stack'], array_keys($catalog));
        $this->assertEqualsCanonicalizing($fixture['eligible_word_ids'], array_column($catalog['speaking-stack']['words'], 'id'));
        $preview = ll_tools_zipa_build_catalog($wordsetId, $settings, true);
        $this->assertSame(['speaking-practice', 'speaking-stack'], array_keys($preview));
        $this->assertEqualsCanonicalizing($fixture['eligible_word_ids'], array_column($preview['speaking-practice']['words'], 'id'));

        $_REQUEST = $_POST = ['wordset_id' => $wordsetId, 'nonce' => wp_create_nonce('ll_user_study'), 'game_slug' => 'speaking-practice'];
        try {
            $response = $this->runJsonEndpoint(static function (): void { ll_tools_wordset_games_launch_ajax(); });
        } finally {
            $_REQUEST = $_POST = [];
        }
        $this->assertFalse($response['success']);
        $this->assertSame('Speaking practice is now part of Self Check.', $response['data']['message']);
    }

    public function test_wordset_page_shows_games_navigation_for_staff_preview_without_enabled_categories(): void
    {
        $wordset = wp_insert_term('Hidden Games Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Hidden Games Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        update_term_meta($wordsetId, 'll_language', 'de');
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId, []);
        $this->createWordWithGameMedia(
            'Hidden Games Word',
            'Hidden Games Translation',
            $categoryId,
            $wordsetId,
            true,
            ['isolation' => 'Hidden games isolation']
        );

        $wordsetTerm = get_term($wordsetId, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordsetTerm);
        $this->setValidWordsetRewriteRules((string) $wordsetTerm->slug);
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordsetTerm));
        set_query_var('ll_wordset_page', (string) $wordsetTerm->slug);
        set_query_var('ll_wordset_view', '');

        $mainHtml = ll_tools_render_wordset_page_content($wordsetId);

        $this->assertFalse(ll_tools_wordset_games_has_enabled_categories($wordsetId));
        $this->assertStringNotContainsString('ll-wordset-link-chip--games', $mainHtml);

        update_term_meta($wordsetId, 'll_language', 'en');
        $this->assertStringNotContainsString('ll-wordset-link-chip--games', ll_tools_render_wordset_page_content($wordsetId));
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->assertStringContainsString('ll-wordset-link-chip--games', ll_tools_render_wordset_page_content($wordsetId));
    }

    public function test_picture_parts_retirement_withholds_both_activities_and_assets_even_from_the_bingol_owner(): void
    {
        $fixture = static fn(array $data): array => ['ID' => 2] + $data;
        add_filter('wp_pre_insert_user_data', $fixture);
        try {
            $owner = self::factory()->user->create(['role' => 'administrator']);
        } finally {
            remove_filter('wp_pre_insert_user_data', $fixture);
        }
        [$ws] = $this->createBingolPictureFixture();
        $term = get_term($ws, 'wordset');
        wp_set_current_user($owner);
        // Force the English fallback and seed the request cache on a different host.
        update_term_meta($ws, 'll_language', 'en');
        $this->assertArrayHasKey('tree', ll_tools_picture_parts_activities($ws));
        $site = static fn(): string => 'https://zazacaogren.com/';
        add_filter('home_url', $site);
        $scripts = wp_scripts();
        $styles = wp_styles();
        unset($GLOBALS['wp_scripts'], $GLOBALS['wp_styles']);
        try {
            $_GET['ll_game'] = 'picture-parts';
            $this->assertTrue(ll_tools_game_demos_allowed($term));
            $this->assertFalse(ll_tools_picture_parts_staff_can_preview($ws));
            $this->assertFalse(ll_tools_picture_parts_is_available($ws));
            $this->assertSame([], ll_tools_picture_parts_activities($ws));
            $this->assertSame([], ll_tools_picture_parts_load_zazaki_views($ws, [
                ll_tools_picture_parts_tree_view(), ...ll_tools_picture_parts_body_views(),
            ]));
            $this->assertNull(ll_tools_wordset_games_build_launch_entry('picture-parts', $ws, $owner));
            $html = ll_tools_render_wordset_games_shell([
                'wordset_term' => $term, 'include_picture_parts' => true, 'is_study_user' => true,
            ]);
            $this->assertStringContainsString('data-ll-demo-card="do-what-i-say"', $html);
            $this->assertStringNotContainsString('data-ll-picture-parts', $html);
            $this->assertStringNotContainsString('data-game-slug="picture-parts"', $html);
            ob_start();
            ll_tools_render_picture_parts_card($ws);
            $this->assertSame('', ob_get_clean());
            ll_tools_enqueue_picture_parts_assets($ws);
            $this->assertFalse(wp_script_is('ll-picture-parts-js', 'enqueued'));
            $this->assertFalse(wp_style_is('ll-picture-parts-css', 'enqueued'));
            $this->assertFalse(wp_scripts()->get_data('ll-picture-parts-js', 'data'));
        } finally {
            $GLOBALS['wp_scripts'] = $scripts;
            $GLOBALS['wp_styles'] = $styles;
            remove_filter('home_url', $site);
        }
        $this->assertArrayHasKey('tree', ll_tools_picture_parts_activities($ws));
    }

    public function test_picture_parts_preview_hides_the_cards_dialog_and_assets_from_non_staff(): void
    {
        $wordsetId = self::factory()->term->create(['taxonomy' => 'wordset']);
        $wordset = get_term($wordsetId, 'wordset');
        update_term_meta($wordsetId, 'll_language', 'en');
        $args = [
            'wordset_term' => $wordset,
            'include_picture_parts' => true,
        ];
        ll_tools_register_or_refresh_teacher_role();
        $visitors = [
            0,
            self::factory()->user->create(['role' => 'subscriber']),
            self::factory()->user->create(['role' => ll_tools_get_teacher_role_slug()]),
        ];

        wp_dequeue_script('ll-picture-parts-js');
        wp_dequeue_style('ll-picture-parts-css');
        foreach ($visitors as $visitorId) {
            wp_set_current_user((int) $visitorId);
            $this->assertFalse(ll_tools_picture_parts_staff_can_preview($wordsetId));
            $html = ll_tools_render_wordset_games_shell($args);
            $this->assertStringNotContainsString('data-ll-picture-parts-launch', $html);
            $this->assertStringNotContainsString('data-ll-picture-parts-dialog', $html);
            ll_tools_enqueue_picture_parts_assets($wordsetId);
            $this->assertFalse(wp_script_is('ll-picture-parts-js', 'enqueued'));
            $this->assertFalse(wp_style_is('ll-picture-parts-css', 'enqueued'));
        }

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->assertTrue(ll_tools_picture_parts_staff_can_preview($wordsetId));
        $html = ll_tools_render_wordset_games_shell($args);
        $this->assertStringContainsString('data-ll-picture-parts-launch="learn"', $html);
        $this->assertSame(1, substr_count($html, 'data-ll-picture-parts-dialog'));
        ll_tools_enqueue_picture_parts_assets($wordsetId);
        $this->assertTrue(wp_script_is('ll-picture-parts-js', 'enqueued'));
        $this->assertTrue(wp_style_is('ll-picture-parts-css', 'enqueued'));
        wp_dequeue_script('ll-picture-parts-js');
        wp_dequeue_style('ll-picture-parts-css');

        $teacherId = (int) $visitors[2];
        ll_tools_set_wordset_manager_user_ids($wordsetId, [$teacherId]);
        wp_set_current_user($teacherId);
        $this->assertTrue(ll_tools_picture_parts_staff_can_preview($wordsetId));
    }

    public function test_teacher_classes_view_renders_frontend_management_ui(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $term = wp_insert_term('Rendered Classes Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);
        $this->setValidWordsetRewriteRules((string) $wordset->slug);

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-frontend@example.org',
        ]);
        $learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'learner-frontend@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Frontend Class', (int) $wordset->term_id);
        $this->assertIsInt($class_id);
        $this->assertTrue(ll_tools_teacher_class_add_student((int) $class_id, $learner_id));

        wp_set_current_user($teacher_id);
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordset));
        set_query_var('ll_wordset_page', (string) $wordset->slug);

        set_query_var('ll_wordset_view', '');
        $mainHtml = ll_tools_render_wordset_page_content((int) $term['term_id']);
        $this->assertStringContainsString('ll-wordset-link-chip--classes', $mainHtml);
        $this->assertStringContainsString(
            'href="' . esc_url(ll_tools_get_teacher_classes_frontend_url([], $wordset)) . '"',
            $mainHtml
        );

        set_query_var('ll_wordset_view', 'classes');
        $classesHtml = ll_tools_render_wordset_page_content((int) $term['term_id']);
        $this->assertStringContainsString('data-ll-teacher-classes', $classesHtml);
        $this->assertStringContainsString('Frontend Class', $classesHtml);
        $this->assertStringContainsString('Create class', $classesHtml);
        $this->assertStringContainsString('Copy link', $classesHtml);
        $this->assertStringContainsString('Student progress', $classesHtml);
        $this->assertStringContainsString('learner-frontend@example.org', $classesHtml);
        $this->assertStringContainsString('data-ll-teacher-classes-sort="learner"', $classesHtml);
        $this->assertStringNotContainsString('ll_tools_teacher_assign_class_student', $classesHtml);
    }

    public function test_teacher_classes_view_pages_student_progress_rows(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $term = wp_insert_term('Paged Class Progress ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);
        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);
        $this->setValidWordsetRewriteRules((string) $wordset->slug);

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-paged-progress@example.org',
        ]);
        $class_id = ll_tools_teacher_class_create($teacher_id, 'Paged Progress Class', (int) $wordset->term_id);
        $this->assertIsInt($class_id);

        $learner_emails = [];
        for ($index = 1; $index <= 26; $index++) {
            $email = sprintf('paged-progress-%02d@example.org', $index);
            $learner_id = self::factory()->user->create([
                'role' => 'll_tools_learner',
                'user_email' => $email,
            ]);
            $this->assertTrue(ll_tools_teacher_class_add_student((int) $class_id, $learner_id));
            $learner_emails[] = $email;
        }

        wp_set_current_user($teacher_id);
        $_GET['class_id'] = (string) $class_id;
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordset, 'classes'));
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', 'classes');

        $first_page_html = ll_tools_render_wordset_page_content((int) $term['term_id']);
        $this->assertStringContainsString($learner_emails[0], $first_page_html);
        $this->assertStringNotContainsString($learner_emails[25], $first_page_html);
        $this->assertStringContainsString('ll_tools_student_page=2', $first_page_html);

        $_GET['ll_tools_student_page'] = '2';
        $second_page_html = ll_tools_render_wordset_page_content((int) $term['term_id']);
        $this->assertStringNotContainsString($learner_emails[0], $second_page_html);
        $this->assertStringContainsString($learner_emails[25], $second_page_html);
        $this->assertStringContainsString('Page 2', $second_page_html);
    }

    public function test_teacher_classes_view_renders_direct_assignment_controls_for_admins(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $term = wp_insert_term('Rendered Classes Admin Assignment ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);
        $this->setValidWordsetRewriteRules((string) $wordset->slug);

        $admin_user = self::factory()->user->create_and_get([
            'role' => 'administrator',
            'user_email' => 'frontend-assignment-admin@example.org',
        ]);
        $this->assertInstanceOf(WP_User::class, $admin_user);
        $admin_user->add_cap('view_ll_tools');
        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'frontend-assignment-teacher@example.org',
        ]);
        $assigned_learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'assigned-frontend-assignment@example.org',
        ]);
        self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'available-frontend-assignment@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Frontend Admin Assignment Class', (int) $wordset->term_id);
        $this->assertIsInt($class_id);
        $this->assertTrue(ll_tools_teacher_class_add_student((int) $class_id, $assigned_learner_id));

        wp_set_current_user((int) $admin_user->ID);
        $_GET['class_id'] = (string) $class_id;
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordset, 'classes'));
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', 'classes');

        $classesHtml = ll_tools_render_wordset_page_content((int) $term['term_id']);

        $this->assertStringContainsString('Add existing learner', $classesHtml);
        $this->assertStringContainsString('ll_tools_teacher_assign_class_student', $classesHtml);
        $this->assertStringContainsString('ll_tools_teacher_assign_user_id', $classesHtml);
        $this->assertStringContainsString('Select a learner account', $classesHtml);
        $this->assertMatchesRegularExpression(
            '/<select[^>]+name="ll_tools_teacher_assign_user_id"[^>]*>(.*?)<\/select>/s',
            $classesHtml
        );
        preg_match('/<select[^>]+name="ll_tools_teacher_assign_user_id"[^>]*>(.*?)<\/select>/s', $classesHtml, $assign_select_matches);
        $assign_select_html = isset($assign_select_matches[1]) ? (string) $assign_select_matches[1] : '';
        $this->assertStringContainsString('available-frontend-assignment@example.org', $assign_select_html);
        $this->assertStringNotContainsString('assigned-frontend-assignment@example.org', $assign_select_html);
    }

    public function test_teacher_classes_view_renders_frontend_student_progress_stats(): void
    {
        global $wpdb;

        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $term = wp_insert_term('Rendered Classes Progress ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Rendered Classes Progress Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($term));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($term);
        $this->assertIsArray($category);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);
        $this->setValidWordsetRewriteRules((string) $wordset->slug);

        $wordset_id = (int) $term['term_id'];
        $category_id = (int) $category['term_id'];
        $effective_category_id = $this->resolveEffectiveCategoryId($category_id, $wordset_id);

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-progress@example.org',
        ]);
        $learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'display_name' => 'Frontend Progress Learner',
            'user_email' => 'learner-progress@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Frontend Progress Class', $wordset_id);
        $this->assertIsInt($class_id);
        $this->assertTrue(ll_tools_teacher_class_add_student((int) $class_id, $learner_id));

        $word_one_id = $this->createWordWithGameMedia(
            'Progress One',
            'Progress One Translation',
            $category_id,
            $wordset_id,
            false,
            []
        );
        $word_two_id = $this->createWordWithGameMedia(
            'Progress Two',
            'Progress Two Translation',
            $category_id,
            $wordset_id,
            false,
            []
        );

        ll_tools_save_user_study_state([
            'wordset_id' => $wordset_id,
            'category_ids' => [$effective_category_id],
        ], $learner_id);

        $recent_activity_at = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        $older_activity_at = gmdate('Y-m-d H:i:s', time() - (2 * DAY_IN_SECONDS));

        $this->seedWordProgressRow($learner_id, $word_one_id, $category_id, $wordset_id, [
            'total_coverage' => 3,
            'correct_clean' => 3,
            'current_correct_streak' => 3,
            'mastery_unlocked' => 1,
            'stage' => 6,
            'last_seen_at' => $recent_activity_at,
            'updated_at' => $recent_activity_at,
        ]);
        $this->seedWordProgressRow($learner_id, $word_two_id, $category_id, $wordset_id, [
            'total_coverage' => 1,
            'incorrect' => 2,
            'lapse_count' => 1,
            'stage' => 0,
            'last_seen_at' => $older_activity_at,
            'updated_at' => $older_activity_at,
        ]);

        $events_table = ll_tools_user_progress_table_names()['events'];
        for ($index = 0; $index < 11; $index++) {
            $inserted = $wpdb->insert(
                $events_table,
                [
                    'user_id' => $learner_id,
                    'event_uuid' => wp_generate_uuid4(),
                    'event_type' => 'word_exposure',
                    'mode' => 'practice',
                    'word_id' => $word_one_id,
                    'category_id' => $effective_category_id,
                    'wordset_id' => $wordset_id,
                    'is_correct' => null,
                    'had_wrong_before' => 0,
                    'payload_json' => null,
                    'created_at' => $recent_activity_at,
                ],
                ['%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s']
            );
            $this->assertNotFalse($inserted);
        }

        wp_set_current_user($teacher_id);
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordset, 'classes'));
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', 'classes');

        $classesHtml = ll_tools_render_wordset_page_content($wordset_id);

        $this->assertStringContainsString('Frontend Progress Class', $classesHtml);
        $this->assertStringContainsString('Frontend Progress Learner', $classesHtml);
        $this->assertStringContainsString('learner-progress@example.org', $classesHtml);
        $this->assertStringContainsString($wordset->name, $classesHtml);
        $this->assertStringContainsString($recent_activity_at, $classesHtml);
        $this->assertStringContainsString('>11<', $classesHtml);
        $this->assertStringContainsString('>2<', $classesHtml);
        $this->assertStringContainsString('>1<', $classesHtml);
    }

    public function test_teacher_classes_view_only_lists_classes_for_the_current_wordset(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $term = wp_insert_term('Current Classes Wordset ' . wp_generate_password(6, false), 'wordset');
        $other_term = wp_insert_term('Other Classes Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertFalse(is_wp_error($other_term));
        $this->assertIsArray($term);
        $this->assertIsArray($other_term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);
        $this->setValidWordsetRewriteRules((string) $wordset->slug);

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-wordset-filter@example.org',
        ]);

        $visible_class_id = ll_tools_teacher_class_create($teacher_id, 'Visible Wordset Class', (int) $term['term_id']);
        $hidden_class_id = ll_tools_teacher_class_create($teacher_id, 'Hidden Wordset Class', (int) $other_term['term_id']);
        $this->assertIsInt($visible_class_id);
        $this->assertIsInt($hidden_class_id);

        wp_set_current_user($teacher_id);
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordset, 'classes'));
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', 'classes');

        $classesHtml = ll_tools_render_wordset_page_content((int) $term['term_id']);

        $this->assertStringContainsString('Visible Wordset Class', $classesHtml);
        $this->assertStringNotContainsString('Hidden Wordset Class', $classesHtml);
    }

    public function test_speaking_hidden_notice_is_only_returned_for_users_who_can_manage_wordset_settings(): void
    {
        $managerId = self::factory()->user->create(['role' => 'administrator']);
        $learnerId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Speaking Notice Wordset ' . wp_generate_password(6, false), 'wordset');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);

        $wordsetId = (int) $wordset['term_id'];
        $settingsUrl = 'https://example.test/wordsets/speaking-notice/settings/?ll_wordset_tool=transcription';

        $managerNotice = ll_tools_wordset_games_get_speaking_hidden_notice($wordsetId, $managerId, [
            'settings_url' => $settingsUrl,
        ]);
        $learnerNotice = ll_tools_wordset_games_get_speaking_hidden_notice($wordsetId, $learnerId, [
            'settings_url' => $settingsUrl,
        ]);

        $this->assertTrue((bool) ($managerNotice['show'] ?? false));
        $this->assertSame('speaking_disabled', (string) ($managerNotice['reason_code'] ?? ''));
        $this->assertSame(
            'Word Stack is hidden because speech scoring is turned off for this word set.',
            (string) ($managerNotice['message'] ?? '')
        );
        $this->assertSame($settingsUrl, (string) ($managerNotice['settings_url'] ?? ''));
        $this->assertSame('Open speaking settings', (string) ($managerNotice['settings_label'] ?? ''));

        $this->assertFalse((bool) ($learnerNotice['show'] ?? false));
        $this->assertSame('', (string) ($learnerNotice['message'] ?? ''));
    }

    public function test_games_view_renders_speaking_hidden_notice_for_wordset_managers(): void
    {
        $managerId = self::factory()->user->create(['role' => 'administrator']);
        $wordset = wp_insert_term('Rendered Speaking Notice ' . wp_generate_password(6, false), 'wordset');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);

        wp_set_current_user($managerId);
        set_query_var('ll_wordset_view', 'games');

        $gamesHtml = ll_tools_render_wordset_page_content((int) $wordset['term_id']);

        $reason = 'Word Stack is hidden because speech scoring is turned off for this word set.';
        $this->assertStringContainsString('data-ll-wordset-games-speaking-notice hidden', $gamesHtml);
        $this->assertStringNotContainsString($reason, $gamesHtml);

        $_REQUEST = $_POST = ['wordset_id' => (int) $wordset['term_id'], 'nonce' => wp_create_nonce('ll_user_study')];
        try {
            $response = $this->runJsonEndpoint(static function (): void { ll_tools_wordset_games_bootstrap_ajax(); });
        } finally {
            $_REQUEST = $_POST = [];
        }
        $this->assertTrue($response['success']);
        $notice = $response['data']['speaking_hidden_notice'];
        $this->assertTrue($notice['show']);
        $this->assertSame('speaking_disabled', $notice['reason_code']);
        $this->assertSame($reason, $notice['message']);
        $this->assertSame('Open speaking settings', $notice['settings_label']);
    }

    public function test_subpage_return_url_preserves_original_back_target_when_switching_subpages(): void
    {
        $term = wp_insert_term('Games Back Target ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        $expectedBack = ll_tools_get_wordset_page_view_url($wordset);
        $settingsToolUrl = ll_tools_get_wordset_settings_tool_url($wordset, 'transcription', $expectedBack);

        $_GET = [
            'll_wordset_page' => (string) $wordset->slug,
            'll_wordset_view' => 'settings',
            'll_wordset_tool' => 'transcription',
            'll_wordset_back' => $expectedBack,
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl($settingsToolUrl);
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', 'settings');

        $returnUrl = ll_tools_wordset_page_get_subpage_return_url($wordset);
        $gamesUrl = ll_tools_wordset_page_with_back_url(
            ll_tools_get_wordset_page_view_url($wordset, 'games'),
            $returnUrl
        );

        $this->assertSame($expectedBack, $returnUrl);
        $this->assertSame($expectedBack, $this->getQueryArgFromUrl($gamesUrl, 'll_wordset_back'));
    }

    public function test_subpage_return_url_falls_back_to_wordset_home_for_direct_subpage_requests(): void
    {
        $term = wp_insert_term('Games Direct Subpage ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $wordset = get_term((int) $term['term_id'], 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);

        $expectedBack = ll_tools_get_wordset_page_view_url($wordset);
        $settingsToolUrl = ll_tools_get_wordset_settings_tool_url($wordset, 'transcription');

        $_GET = [
            'll_wordset_page' => (string) $wordset->slug,
            'll_wordset_view' => 'settings',
            'll_wordset_tool' => 'transcription',
        ];
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl($settingsToolUrl);
        set_query_var('ll_wordset_page', (string) $wordset->slug);
        set_query_var('ll_wordset_view', 'settings');

        $this->assertSame($expectedBack, ll_tools_wordset_page_get_subpage_return_url($wordset));
    }

    public function test_games_header_and_level_cancel_return_to_this_wordset_even_with_a_stale_destination(): void
    {
        $fixture = $this->createGamesFixture(4);
        wp_set_current_user($fixture['user_id']);
        $wordset = get_term($fixture['wordset_id'], 'wordset');
        set_query_var('ll_wordset_page', $wordset->slug);
        set_query_var('ll_wordset_view', 'games');
        foreach ([false, true] as $pretty) {
            if ($pretty) {
                $this->setValidWordsetRewriteRules($wordset->slug);
            } else {
                update_option('permalink_structure', '');
            }
            $home = ll_tools_get_wordset_page_view_url($wordset);
            $games = ll_tools_get_wordset_page_view_url($wordset, 'games');
            $context = add_query_arg(['ll_locale' => 'tr', 'll_translation' => 'de'], $home) . '#lessons';
            $launch = ll_tools_wordset_page_with_back_url($games, $context);
            $this->assertSame($context, $this->getQueryArgFromUrl($launch, 'll_wordset_back'));
            $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl($games);
            $_SERVER['HTTP_REFERER'] = ll_tools_wordset_page_with_back_url($games, $home);
            foreach ([
                '' => $home,
                ll_tools_get_wordset_page_view_url($wordset, 'settings') => $home,
                $_SERVER['HTTP_REFERER'] => $home,
                add_query_arg('ll_wordset_page', 'another-wordset', home_url('/')) => $home,
                add_query_arg('ll_assignment', 'unrelated', $home) => $home,
                $context => $context,
            ] as $back => $expected) {
                $_GET = $back === '' ? [] : ['ll_wordset_back' => $back];
                $html = ll_tools_render_wordset_page_content($fixture['wordset_id']);
                $document = new DOMDocument();
                $this->assertTrue($document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING));
                $xpath = new DOMXPath($document);
                $this->assertSame($expected, $xpath->evaluate('string(//a[@data-ll-wordset-games-back]/@href)'));
                $this->assertSame($expected, $xpath->evaluate('string(//a[@data-ll-level-game-cancel]/@href)'));
            }
        }
    }

    public function test_space_shooter_pool_includes_studied_and_mastered_words_with_images_and_core_prompt_recordings_in_scope(): void
    {
        $fixture = $this->createGamesFixture(5);
        wp_set_current_user((int) $fixture['user_id']);

        $pool = ll_tools_wordset_games_build_space_shooter_pool((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $returnedIds = array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($pool['words'] ?? []));
        sort($returnedIds);

        $expectedIds = array_map('intval', $fixture['eligible_word_ids']);
        $expectedIds[] = (int) $fixture['mastered_word_id'];
        sort($expectedIds);

        $this->assertSame(6, (int) ($pool['available_word_count'] ?? 0));
        $this->assertTrue((bool) ($pool['launchable'] ?? false));
        $this->assertSame($expectedIds, $returnedIds);
        $this->assertNotContains((int) $fixture['missing_image_word_id'], $returnedIds);
        $this->assertNotContains((int) $fixture['sentence_only_word_id'], $returnedIds);
        $this->assertSame((int) $fixture['mastered_word_id'], end($pool['words'])['id']);
        $this->assertNotContains((int) $fixture['new_word_id'], $returnedIds);
        $this->assertNotContains((int) $fixture['out_of_scope_word_id'], $returnedIds);

        $firstWord = (array) (($pool['words'][0] ?? []));
        $this->assertArrayHasKey('option_blocked_ids', $firstWord);
        $this->assertArrayHasKey('similar_word_id', $firstWord);
        $this->assertArrayHasKey('practice_recording_types', $firstWord);
        $this->assertArrayHasKey('game_prompt_recording_types', $firstWord);
        $this->assertNotEmpty($firstWord['game_prompt_recording_types'] ?? []);
        $this->assertNotEmpty(array_intersect(
            ['question', 'isolation', 'introduction'],
            (array) ($firstWord['game_prompt_recording_types'] ?? [])
        ));
    }

    public function test_learned_level_reaches_fresh_playable_picture_words_after_an_empty_page_and_stays_in_scope(): void
    {
        $fixture = $this->createGamesFixture(7);
        $ws = $fixture['wordset_id'];
        $uid = $fixture['user_id'];
        $cid = $fixture['category_id'];
        wp_set_current_user($uid);
        $this->setCategoryEnabledGames($cid, ['space-shooter']);
        $scoped = array_slice($fixture['eligible_word_ids'], 0, 6);
        $without_images = [];
        for ($i = 0; $i < 24; $i++) {
            $wid = $this->createWordWithGameMedia("Audio only $i", "Translation $i", $cid, $ws, false, ['isolation' => "Audio $i"]);
            $this->seedWordProgressRow($uid, $wid, $cid, $ws, ['total_coverage' => 1]);
            $without_images[] = $wid;
        }
        $members = [$cid => array_fill_keys(array_merge($without_images, $scoped), LL_TOOLS_LEVEL_MEMBER_DIRECT | LL_TOOLS_LEVEL_MEMBER_RECORDED)];
        $categories = [$cid => ['id' => $cid]];
        $budget = 1;
        $studied = [$scoped[0] => true];
        $cold = ll_tools_wordset_level_game_suggestion($ws, $uid, 2, time(), $categories, $members, $studied, $budget);
        $this->assertWPError($cold);
        $budget = 1;
        $activity = ll_tools_wordset_level_game_suggestion($ws, $uid, 2, time(), $categories, $members, $studied, $budget);
        $this->assertIsArray($activity);
        $this->assertSame('space-shooter', $activity['game_slug']);
        $expected = array_slice($scoped, 1);
        $this->assertEqualsCanonicalizing($expected, $activity['session_word_ids']);
        $entry = ll_tools_wordset_level_game_entry($ws, $uid, $activity);
        $this->assertEqualsCanonicalizing($expected, array_column($entry['words'], 'id'));
        $this->assertSame([$cid], $entry['category_ids']);
    }

    public function test_level_bubble_pop_reserves_two_pictures_from_a_second_lesson_after_filling_the_limit(): void
    {
        $fixture = $this->createGamesFixture(13);
        $ws = $fixture['wordset_id'];
        $uid = $fixture['user_id'];
        $primary = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        wp_set_current_user($uid);
        $this->setCategoryEnabledGames($primary, ['bubble-pop']);

        $singleton = self::factory()->term->create(['taxonomy' => 'word-category']);
        $paired = self::factory()->term->create(['taxonomy' => 'word-category']);
        $categories = [];
        $members = [];
        $flags = LL_TOOLS_LEVEL_MEMBER_DIRECT | LL_TOOLS_LEVEL_MEMBER_RECORDED;
        foreach ([$primary, $singleton, $paired] as $cid) {
            ll_tools_set_category_wordset_owner($cid, $ws);
            $this->setCategoryEnabledGames($cid, ['bubble-pop']);
            $categories[$cid] = ['id' => $cid];
        }
        $members[$primary] = array_fill_keys($fixture['eligible_word_ids'], $flags);
        $members[$singleton] = [];
        $members[$paired] = [];
        foreach ([$singleton, $paired, $paired] as $index => $cid) {
            $word = $this->createWordWithGameMedia(
                "Level picture $index", "Level translation $index", $cid, $ws, true, ['isolation' => "Level audio $index"]
            );
            $this->seedWordProgressRow($uid, $word, $cid, $ws, $index === 2
                ? ['total_coverage' => 6, 'correct_clean' => 4, 'stage' => 6, 'mastery_unlocked' => 1]
                : ['total_coverage' => 1]);
            $members[$cid][$word] = $flags;
        }
        $this->completeLlToolsSimulatedRequest();

        $budget = 6;
        $activity = ll_tools_wordset_level_game_for_slug($ws, $uid, 'bubble-pop', $categories, $members, [], $budget);
        $this->assertIsArray($activity);
        $this->assertCount(12, $activity['session_word_ids']);
        $this->assertSame([$primary => 10, $paired => 2], array_count_values($activity['word_category_ids']));
        $this->assertSame(array_keys($members[$paired]), array_keys(array_filter(
            $activity['word_category_ids'], static fn(int $cid): bool => $cid === $paired
        )));
        $entry = ll_tools_wordset_level_game_entry($ws, $uid, $activity);
        $this->assertSame($activity['session_word_ids'], array_column($entry['words'], 'id'));

        $budget = 0;
        $restricted = ll_tools_wordset_level_game_for_slug($ws, $uid, 'bubble-pop',
            [$primary => $categories[$primary]], [$primary => $members[$primary]], [], $budget);
        $this->assertIsArray($restricted);
        $this->assertCount(12, $restricted['session_word_ids']);
        $this->assertSame([$primary], $restricted['category_ids']);
    }

    public function test_bubble_launch_cap_preserves_complete_category_pairs_across_progress_groups(): void
    {
        $studied = $mastered = [];
        foreach (range(1, 10) as $category) {
            $studied[] = ['id' => $category, 'category_id' => $category, 'progress_status' => 'studied'];
            $mastered[] = ['id' => 100 + $category, 'category_id' => $category, 'progress_status' => 'mastered'];
        }
        $words = ll_tools_wordset_games_limit_bubble_launch_words([...$studied, ...$mastered], 8);
        $this->assertCount(8, $words);
        $this->assertSame([1 => 2, 2 => 2, 3 => 2, 4 => 2], array_count_values(array_column($words, 'category_id')));
        $this->assertSame([1, 101, 2, 102, 3, 103, 4, 104], array_column($words, 'id'));
    }

    public function test_bubble_launch_cap_prefers_fresh_pairs_and_keeps_a_recent_mate_when_needed(): void
    {
        $categories = [10, 10, 20, 20, 30, 30, 40, 40];
        $words = array_map(
            static fn(int $id, int $cid): array => ['id' => $id, 'category_id' => $cid],
            range(1, 8),
            $categories
        );
        $selected = ll_tools_wordset_games_limit_bubble_launch_words($words, 6, [4, 3, 1]);

        $this->assertSame([5, 6, 7, 8, 2, 1], array_column($selected, 'id'));
        $this->assertSame([30 => 2, 40 => 2, 10 => 2], array_count_values(array_column($selected, 'category_id')));
    }

    public function test_bubble_cycle_cap_keeps_the_last_fresh_word_among_played_pairs(): void
    {
        $categories = [10, 10, 20, 20, 30, 30, 40, 50, 50];
        $words = array_map(
            static fn(int $id, int $cid): array => ['id' => $id, 'category_id' => $cid],
            range(1, 9),
            $categories
        );
        $seen = array_fill_keys(range(1, 9), true);
        unset($seen[7]);
        $selected = ll_tools_wordset_games_limit_bubble_cycle_words($words, 5, $seen);
        $this->assertContains(7, array_column($selected, 'id'));
        $this->assertCount(5, $selected);

        $seen[7] = true;
        unset($seen[9]);
        $selected = ll_tools_wordset_games_limit_bubble_cycle_words($words, 5, $seen);
        $this->assertSame([9, 8], array_slice(array_column($selected, 'id'), 0, 2));
        $this->assertCount(5, $selected);

        $seen = array_fill_keys([2, 4, 6, 7, 8], true);
        $selected = ll_tools_wordset_games_limit_bubble_cycle_words($words, 8, $seen);
        $this->assertSame([10 => 2, 20 => 2, 30 => 2, 50 => 2], array_count_values(array_column($selected, 'category_id')));
    }

    public function test_learned_level_offers_unscramble_for_text_only_words_and_omits_recent_words(): void
    {
        $fixture = $this->createUnscrambleFixture(false, 'Gloss', 7, ['unscramble']);
        $cid = $fixture['category_id'];
        wp_set_current_user($fixture['user_id']);
        $words = array_slice($fixture['word_ids'], 0, 6);
        foreach ($words as $id) {
            $this->seedWordProgressRow($fixture['user_id'], $id, $cid, $fixture['wordset_id'], [
                'total_coverage' => 6, 'coverage_practice' => 6, 'correct_clean' => 4, 'stage' => 6,
            ]);
        }
        $budget = 6;
        $activity = ll_tools_wordset_level_game_suggestion($fixture['wordset_id'], $fixture['user_id'], 2, time(),
            [$cid => ['id' => $cid]], [$cid => array_fill_keys($words, LL_TOOLS_LEVEL_MEMBER_DIRECT)], [$words[0] => true], $budget);
        $this->assertSame('unscramble', $activity['game_slug']);
        $entry = ll_tools_wordset_level_game_entry($fixture['wordset_id'], $fixture['user_id'], $activity);
        $this->assertEqualsCanonicalizing(array_slice($words, 1), array_column($entry['words'], 'id'));
    }

    public function test_level_rotates_playable_games_and_one_practice_session_across_visits(): void
    {
        $fixture = $this->createGamesFixture(6);
        $uid = $fixture['user_id'];
        $ws = $fixture['wordset_id'];
        $cid = $fixture['category_id'];
        $words = $fixture['eligible_word_ids'];
        wp_set_current_user($uid);
        $this->setCategoryEnabledGames($cid, ['bubble-pop', 'space-shooter']);
        $members = [$cid => array_fill_keys($words, LL_TOOLS_LEVEL_MEMBER_DIRECT | LL_TOOLS_LEVEL_MEMBER_RECORDED)];
        $now = time();
        $last = gmdate('Y-m-d H:i:s', $now - DAY_IN_SECONDS);
        $rows = array_fill_keys($words, ['total_coverage' => 4, 'stage' => 6, 'mastery_unlocked' => 1, 'last_seen_at' => $last]);
        $plan = static function (int $level = 2, int $offset = 0) use ($ws, $uid, $cid, $members, &$rows, $now, $last) {
            $dashboard = ll_tools_wordset_level_summarize($ws, $uid, [$level => [$cid => ['id' => $cid]]],
                $members, [$cid => $last], $rows, [], $now + $offset, [], [], false);
            return $dashboard['levels'][$level]['practice_activity'];
        };
        $outcome = static function ($token, $slot, $correct = true) use ($uid, $ws, $cid, $words) {
            return ll_tools_process_progress_events_batch($uid, [[
                'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'mode' => 'practice',
                'word_id' => $words[0], 'category_id' => $cid, 'wordset_id' => $ws, 'is_correct' => $correct,
                'payload' => ['game_slug' => $slot, 'level_rotation_turn' => $token],
            ]])['processed'];
        };
        $first = $plan();
        $this->assertSame('bubble-pop', $first['game_slug']);
        $this->assertSame($first, $plan(), 'Reloading the overview cannot consume a turn.');
        $other_level = $plan(3)['rotation_turn'];
        $this->assertSame(1, $outcome($first['rotation_turn'], 'space-shooter'));
        $this->assertSame(1, $outcome($first['rotation_turn'], 'bubble-pop', false));
        $this->assertSame('bubble-pop', $plan()['game_slug']);
        $this->assertSame(1, $outcome($first['rotation_turn'], 'bubble-pop'));
        $second = $plan();
        $this->assertSame('space-shooter', $second['game_slug']);
        $this->assertSame($other_level, $plan(3)['rotation_turn'], 'An overlapping lesson in another level keeps its own turn.');
        $this->assertSame(1, $outcome($first['rotation_turn'], 'bubble-pop'));
        $this->assertSame($second['rotation_turn'], $plan(2, DAY_IN_SECONDS)['rotation_turn']);
        $this->assertSame(1, $outcome($second['rotation_turn'], 'space-shooter'));
        $practice = $plan();
        $this->assertSame('practice', $practice['mode']);
        $this->assertNotContains($words[0], $practice['session_word_ids'], 'Practice prefers words the games have not covered today.');
        $this->assertSame(1, $outcome($practice['rotation_turn'], 'space-shooter'));
        $this->assertSame($practice['rotation_turn'], $plan()['rotation_turn']);
        $result = ['schema' => 1, 'kind' => 'practice_first_try', 'score_given' => 3, 'score_maximum' => 4,
            'score_basis' => 'first_try_distinct_words'];
        $complete = ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'mode_session_complete', 'mode' => 'practice',
            'wordset_id' => $ws, 'payload' => ['category_ids' => [$cid], 'result' => $result, 'level_rotation_turn' => $practice['rotation_turn']]];
        $this->assertSame(1, ll_tools_process_progress_events_batch($uid, [$complete])['processed']);
        $this->assertSame(1, ll_tools_process_progress_events_batch($uid, [$complete])['duplicates']);
        $again = $plan();
        $this->assertSame($first['game_slug'], $again['game_slug']);
        $this->assertNotSame($first['rotation_turn'], $again['rotation_turn'], 'A late result cannot advance the next lap.');
        $this->assertSame(1, $outcome($first['rotation_turn'], 'bubble-pop'));
        $this->assertSame($again['rotation_turn'], $plan()['rotation_turn']);
        $rows[$words[1]] = ['total_coverage' => 1, 'last_seen_at' => $last];
        $this->assertSame('working', $plan()['focus'], 'Fresh core work still takes priority.');
        $this->assertContains(ll_tools_wordset_level_rotation_meta_key(), ll_tools_privacy_local_erasure_meta_keys());
    }

    public function test_a_small_fully_studied_level_can_reuse_words_and_launch_its_cold_cache_fallback(): void
    {
        $fixture = $this->createGamesFixture(5);
        $uid = $fixture['user_id'];
        $ws = $fixture['wordset_id'];
        $cid = $fixture['category_id'];
        wp_set_current_user($uid);
        $this->setCategoryEnabledGames($cid, ['bubble-pop']);
        $members = [$cid => array_fill_keys($fixture['eligible_word_ids'], LL_TOOLS_LEVEL_MEMBER_DIRECT | LL_TOOLS_LEVEL_MEMBER_RECORDED)];
        $eligible = [];
        foreach ($fixture['eligible_word_ids'] as $wid) {
            $eligible[$wid] = ['id' => $wid, 'status' => 'mastered', 'category_id' => $cid];
        }
        $progress = array_fill_keys(array_keys($eligible), ['total_coverage' => 6, 'stage' => 6, 'mastery_unlocked' => 1]);
        $budget = 0;
        $rotation = static function (bool $launch_practice = false) use ($ws, $uid, $cid, $members, $eligible, $progress, &$budget) {
            return ll_tools_wordset_level_rotation($ws, $uid, 1, [$cid => ['id' => $cid]], $members, $eligible, $progress,
                array_fill_keys(array_keys($eligible), true), $budget, $launch_practice);
        };
        $fallback = $rotation();
        $this->assertSame(array_keys($eligible), $fallback['session_word_ids']);
        $this->assertArrayNotHasKey('rotation_turn', $fallback);
        $budget = 6;
        $this->assertSame('bubble-pop', $rotation()['game_slug']);
        $this->assertSame($fallback, $rotation(true), 'The displayed Practice button still opens after game eligibility finishes warming.');
        $this->assertSame('bubble-pop', $rotation()['game_slug']);
    }

    private function requestUriFromUrl(string $url): string
    {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);

        return $path . ($query !== '' ? ('?' . $query) : '');
    }

    private function captureUnboundedWordIdQueries(array &$captured_queries): callable
    {
        return static function (WP_Query $query) use (&$captured_queries): void {
            if ((string) $query->get('post_type') !== 'words') {
                return;
            }

            if ((string) $query->get('fields') !== 'ids') {
                return;
            }

            if ((int) $query->get('posts_per_page') !== -1) {
                return;
            }

            if (!empty($query->get('post__in'))) {
                return;
            }

            $captured_queries[] = $query->query_vars;
        };
    }

    /**
     * @param int[] $candidate_word_ids
     */
    private function captureCandidateHydrationInListSizes(array $candidate_word_ids, array &$captured_sizes): callable
    {
        $candidate_word_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_word_ids), static function (int $word_id): bool {
            return $word_id > 0;
        })));
        $candidate_lookup = array_fill_keys($candidate_word_ids, true);

        return static function (string $sql) use ($candidate_lookup, &$captured_sizes): string {
            if (empty($candidate_lookup)) {
                return $sql;
            }

            if (!preg_match_all('/`?(?:post_parent|post_id|object_id|word_id)`?\s+IN\s*\(([^)]*)\)/i', $sql, $matches)) {
                return $sql;
            }

            foreach ((array) ($matches[1] ?? []) as $raw_list) {
                if (!preg_match_all('/\d+/', (string) $raw_list, $number_matches)) {
                    continue;
                }

                $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($number_matches[0] ?? [])), static function (int $word_id): bool {
                    return $word_id > 0;
                })));
                if (empty($ids)) {
                    continue;
                }

                foreach ($ids as $word_id) {
                    if (isset($candidate_lookup[$word_id])) {
                        $captured_sizes[] = count($ids);
                        break;
                    }
                }
            }

            return $sql;
        };
    }

    private function setValidWordsetRewriteRules(string $slug): void
    {
        update_option('permalink_structure', '/%postname%/');
        update_option('ll_vocab_lesson_wordsets', array_values(array_unique(array_merge(
            ll_tools_normalize_vocab_lesson_wordset_ids(get_option('ll_vocab_lesson_wordsets', [])),
            [(int) get_term_by('slug', $slug, 'wordset')->term_id]
        ))));
        update_option('rewrite_rules', ll_tools_content_route_rules());
    }

    private function getQueryArgFromUrl(string $url, string $key): string
    {
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        if ($query === '') {
            return '';
        }

        parse_str($query, $params);
        return isset($params[$key]) && is_string($params[$key]) ? $params[$key] : '';
    }

    public function test_space_shooter_pool_is_unavailable_below_minimum_count(): void
    {
        $fixture = $this->createGamesFixture(3);
        wp_set_current_user((int) $fixture['user_id']);

        $pool = ll_tools_wordset_games_build_space_shooter_pool((int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertSame(4, (int) ($pool['available_word_count'] ?? 0));
        $this->assertFalse((bool) ($pool['launchable'] ?? true));
        $this->assertSame(5, (int) ($pool['minimum_word_count'] ?? 0));
    }

    public function test_bubble_pop_pool_reuses_practice_mode_word_selection_rules(): void
    {
        $fixture = $this->createGamesFixture(5);
        wp_set_current_user((int) $fixture['user_id']);

        $spacePool = ll_tools_wordset_games_build_space_shooter_pool((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $bubblePool = ll_tools_wordset_games_build_bubble_pop_pool((int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $spaceIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($spacePool['words'] ?? []))));
        $bubbleIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($bubblePool['words'] ?? []))));
        sort($spaceIds);
        sort($bubbleIds);

        $this->assertSame('space-shooter', (string) ($spacePool['slug'] ?? ''));
        $this->assertSame('bubble-pop', (string) ($bubblePool['slug'] ?? ''));
        $this->assertSame((int) ($spacePool['available_word_count'] ?? 0), (int) ($bubblePool['available_word_count'] ?? -1));
        $this->assertSame((int) ($spacePool['minimum_word_count'] ?? 0), (int) ($bubblePool['minimum_word_count'] ?? -1));
        $this->assertSame((string) ($spacePool['pool_source'] ?? ''), (string) ($bubblePool['pool_source'] ?? ''));
        $this->assertSame($spaceIds, $bubbleIds);
    }

    public function test_bubble_pop_excludes_captioned_words_from_counts_launches_and_offline_export(): void
    {
        $fixture = $this->createGamesFixture(5);
        $wordsetId = $fixture['wordset_id'];
        $userId = $fixture['user_id'];
        $pictureCategory = $this->resolveEffectiveCategoryId($fixture['category_id'], $wordsetId);
        wp_set_current_user($userId);

        $captionedIds = [];
        $categoryIds = [$pictureCategory];
        foreach (['ll_quiz_option_type' => 'image_text_translation', 'll_quiz_prompt_type' => 'image_text_title'] as $key => $value) {
            $categoryId = self::factory()->term->create(['taxonomy' => 'word-category']);
            update_term_meta($categoryId, $key, $value);
            $this->setCategoryEnabledGames($categoryId, ['space-shooter', 'bubble-pop']);
            $id = $this->createWordWithGameMedia($value, 'Caption', $categoryId, $wordsetId, true, ['isolation' => 'Caption']);
            $categoryId = $this->resolveEffectiveCategoryId($categoryId, $wordsetId);
            $this->seedWordProgressRow($userId, $id, $categoryId, $wordsetId, ['total_coverage' => 1]);
            $captionedIds[] = $id;
            $categoryIds[] = $categoryId;
        }
        // A word in both types of lessons still relies on a caption in one of them.
        wp_set_post_terms($captionedIds[0], [$pictureCategory], 'word-category', true);
        $this->completeLlToolsSimulatedRequest();

        $deferred = ll_tools_wordset_games_build_catalog($wordsetId, $userId, false);
        $this->assertSame(6, $deferred['bubble-pop']['available_word_count']);
        $this->assertSame(8, $deferred['space-shooter']['available_word_count']);

        $bubble = ll_tools_wordset_games_build_launch_entry('bubble-pop', $wordsetId, $userId);
        $this->assertTrue($bubble['launchable']);
        $this->assertSame(6, $bubble['launch_word_count']);
        $this->assertSame([], array_intersect($captionedIds, array_column($bubble['words'], 'id')));
        $this->assertSame([], array_diff($fixture['eligible_word_ids'], array_column($bubble['words'], 'id')));

        $offline = ll_tools_wordset_games_build_catalog($wordsetId, 0, true, $categoryIds, false);
        $this->assertTrue($offline['bubble-pop']['launchable']);
        $this->assertSame([], array_intersect($captionedIds, array_column($offline['bubble-pop']['words'], 'id')));
        $this->assertSame([], array_diff($captionedIds, array_column($offline['space-shooter']['words'], 'id')));
    }

    public function test_games_exclude_words_with_animated_webp_images_by_default(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Animated Games Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Animated Games Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        $categoryTerm = get_term($categoryId, 'word-category');
        $this->assertInstanceOf(WP_Term::class, $categoryTerm);

        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);

        $expectedIds = [];
        for ($index = 1; $index <= 5; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Static Game Word ' . $index,
                'Static Translation ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['isolation' => 'Static word ' . $index]
            );
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 3,
                'coverage_practice' => 3,
                'correct_clean' => 1,
                'incorrect' => 1,
                'stage' => 1,
            ]);
            $expectedIds[] = $wordId;
        }

        $animatedAttachmentId = $this->createAnimatedWebpAttachment('animated-game-word.webp');
        $animatedWordId = $this->createWordWithGameMedia(
            'Animated Game Word',
            'Animated Translation',
            $categoryId,
            $wordsetId,
            true,
            ['question' => 'Animated word'],
            $animatedAttachmentId
        );
        $this->seedWordProgressRow($userId, $animatedWordId, $categoryId, $wordsetId, [
            'total_coverage' => 3,
            'coverage_practice' => 3,
            'correct_clean' => 1,
            'incorrect' => 1,
            'stage' => 1,
        ]);

        $rows = ll_get_words_by_category((string) $categoryTerm->name, 'image', [$wordsetId], [
            'prompt_type' => 'audio',
            'option_type' => 'image',
            '__skip_quiz_config_merge' => true,
        ]);
        $animatedRow = null;
        foreach ($rows as $row) {
            if ((int) ($row['id'] ?? 0) !== $animatedWordId) {
                continue;
            }
            $animatedRow = $row;
            break;
        }

        $this->assertIsArray($animatedRow);
        $this->assertTrue((bool) ($animatedRow['image_is_animated_webp'] ?? false));

        wp_set_current_user($userId);
        $pool = ll_tools_wordset_games_build_space_shooter_pool($wordsetId, $userId);
        $returnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($pool['words'] ?? []))));
        sort($expectedIds);
        sort($returnedIds);

        $this->assertSame(5, (int) ($pool['available_word_count'] ?? 0));
        $this->assertTrue((bool) ($pool['launchable'] ?? false));
        $this->assertSame($expectedIds, $returnedIds);
        $this->assertNotContains($animatedWordId, $returnedIds);
    }

    public function test_speaking_stack_excludes_words_with_animated_webp_images_by_default(): void
    {
        $fixture = $this->createSpeakingGamesFixture(5);
        $animatedAttachmentId = $this->createAnimatedWebpAttachment('animated-speaking-stack-word.webp');
        $animatedWordId = $this->createWordWithGameMedia(
            'Animated Speaking Stack Word',
            'Animated Stack Translation',
            (int) $fixture['category_id'],
            (int) $fixture['wordset_id'],
            true,
            ['isolation' => 'Animated stack isolation'],
            $animatedAttachmentId
        );
        $audioPosts = get_posts([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $animatedWordId,
            'posts_per_page' => -1,
        ]);
        $this->assertNotEmpty($audioPosts);
        foreach ($audioPosts as $audioPost) {
            $this->assertInstanceOf(WP_Post::class, $audioPost);
            update_post_meta((int) $audioPost->ID, 'recording_ipa', 'animated stack ipa');
        }
        $this->seedWordProgressRow((int) $fixture['user_id'], $animatedWordId, (int) $fixture['category_id'], (int) $fixture['wordset_id'], [
            'total_coverage' => 6,
            'coverage_practice' => 6,
            'correct_clean' => 4,
            'incorrect' => 0,
            'lapse_count' => 0,
            'stage' => 6,
        ]);

        wp_set_current_user((int) $fixture['user_id']);
        $countPool = ll_tools_wordset_games_build_speaking_deferred_count_pool(
            (int) $fixture['wordset_id'],
            (int) $fixture['user_id'],
            'speaking-stack',
            true
        );
        $launchPool = ll_tools_wordset_games_build_speaking_launch_pool(
            (int) $fixture['wordset_id'],
            (int) $fixture['user_id'],
            'speaking-stack',
            true
        );
        $returnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($launchPool['words'] ?? []))));

        $this->assertSame(5, (int) ($countPool['available_word_count'] ?? 0));
        $this->assertSame(5, (int) ($launchPool['available_word_count'] ?? 0));
        $this->assertCount(5, (array) ($launchPool['words'] ?? []));
        $this->assertNotContains($animatedWordId, $returnedIds);
    }

    public function test_space_shooter_pool_caps_launch_words_but_preserves_full_available_count(): void
    {
        $fixture = $this->createGamesFixture(10);
        wp_set_current_user((int) $fixture['user_id']);

        $capFilter = static function (): int {
            return 6;
        };
        add_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $capFilter);

        try {
            $pool = ll_tools_wordset_games_build_space_shooter_pool((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        } finally {
            remove_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $capFilter);
        }

        $returnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($pool['words'] ?? []))));
        $expectedLaunchIds = array_values(array_intersect(
            array_map('intval', $fixture['eligible_word_ids']),
            $returnedIds
        ));
        sort($returnedIds);
        sort($expectedLaunchIds);

        $this->assertSame(11, (int) ($pool['available_word_count'] ?? 0));
        $this->assertSame(6, (int) ($pool['launch_word_cap'] ?? 0));
        $this->assertSame(6, (int) ($pool['launch_word_count'] ?? 0));
        $this->assertCount(6, (array) ($pool['words'] ?? []));
        $this->assertTrue((bool) ($pool['launchable'] ?? false));
        $this->assertSame($expectedLaunchIds, $returnedIds);
    }

    public function test_limited_candidate_word_rows_do_not_replace_full_category_cache(): void
    {
        $fixture = $this->createGamesFixture(6);
        $term = get_term((int) $fixture['category_id'], 'word-category');
        $this->assertInstanceOf(WP_Term::class, $term);

        $config = [
            'prompt_type' => 'audio',
            'option_type' => 'image',
            '__skip_quiz_config_merge' => true,
        ];
        $fullRows = ll_get_words_by_category($term, 'image', [(int) $fixture['wordset_id']], $config);
        $limitedIds = array_slice(array_map('intval', (array) $fixture['eligible_word_ids']), 0, 2);
        $limitedRows = ll_get_words_by_category($term, 'image', [(int) $fixture['wordset_id']], array_merge($config, [
            '__candidate_word_ids' => $limitedIds,
        ]));
        $fullRowsAfterLimited = ll_get_words_by_category($term, 'image', [(int) $fixture['wordset_id']], $config);

        $limitedReturnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) $limitedRows), static function (int $id): bool {
            return $id > 0;
        }));
        sort($limitedReturnedIds);
        sort($limitedIds);

        $this->assertGreaterThan(count($limitedRows), count($fullRows));
        $this->assertSame($limitedIds, $limitedReturnedIds);
        $this->assertSame(count($fullRows), count($fullRowsAfterLimited));
    }

    public function test_practice_deferred_count_pool_does_not_query_all_visible_words_for_capped_launch_candidates(): void
    {
        $fixture = $this->createGamesFixture(60);
        $progressTable = ll_tools_user_progress_table_names()['words'];
        $capturedQueries = [];
        $queryCapture = $this->captureUnboundedWordIdQueries($capturedQueries);
        $hydrationInListSizes = [];
        $capturedUnboundedProgressScans = [];
        $candidateSqlCapture = $this->captureCandidateHydrationInListSizes(array_merge(
            array_map('intval', (array) $fixture['eligible_word_ids']),
            [
                (int) $fixture['missing_image_word_id'],
                (int) $fixture['sentence_only_word_id'],
                (int) $fixture['mastered_word_id'],
            ]
        ), $hydrationInListSizes);
        $sqlCapture = static function (string $sql) use ($candidateSqlCapture, $progressTable, &$capturedUnboundedProgressScans): string {
            if (
                stripos($sql, 'SELECT DISTINCT progress.word_id') !== false
                && stripos($sql, $progressTable) !== false
                && stripos($sql, 'LIMIT') === false
            ) {
                $capturedUnboundedProgressScans[] = $sql;
            }

            return $candidateSqlCapture($sql);
        };

        add_action('pre_get_posts', $queryCapture);
        add_filter('query', $sqlCapture);
        try {
            $pool = ll_tools_wordset_games_build_practice_deferred_count_pool(
                (int) $fixture['wordset_id'],
                (int) $fixture['user_id'],
                'space-shooter',
                5
            );
        } finally {
            remove_filter('query', $sqlCapture);
            remove_action('pre_get_posts', $queryCapture);
        }

        $this->assertSame('studied_mastered_deferred_count', (string) ($pool['pool_source'] ?? ''));
        $this->assertSame(61, (int) ($pool['available_word_count'] ?? 0));
        $this->assertCount(5, (array) ($pool['launch_candidate_words'] ?? []));
        $this->assertCount(5, (array) ($pool['launch_candidate_word_ids'] ?? []));
        $this->assertSame([], $capturedQueries);
        $this->assertSame([], $capturedUnboundedProgressScans, 'Practice deferred count should stream progress word ids in bounded batches.');
        $this->assertNotEmpty($hydrationInListSizes);
        $this->assertLessThanOrEqual(50, max($hydrationInListSizes));
    }

    public function test_offline_game_catalog_hydrates_selected_lessons_in_bounded_batches(): void
    {
        $fixture = $this->createGamesFixture(12);
        wp_set_current_user($fixture['user_id']);
        $wordset = get_term($fixture['wordset_id'], 'wordset');
        $categoryId = $this->resolveEffectiveCategoryId($fixture['category_id'], $fixture['wordset_id']);
        $captured = [];
        $capture = $this->captureUnboundedWordIdQueries($captured);
        $cap = static function (): int { return 5; };
        add_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $cap);
        add_filter('ll_tools_wordset_games_bubble_pop_launch_word_cap', $cap);
        add_action('pre_get_posts', $capture);
        try {
            $games = ll_tools_offline_app_build_games_payload($fixture['wordset_id'], $wordset, [$categoryId]);
        } finally {
            remove_action('pre_get_posts', $capture);
            remove_filter('ll_tools_wordset_games_bubble_pop_launch_word_cap', $cap);
            remove_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $cap);
        }
        $this->assertCount(0, $captured, 'The offline games phase must hydrate full lessons in bounded batches.');
        foreach (['space-shooter', 'bubble-pop'] as $slug) {
            $entry = $games['catalog'][$slug];
            $this->assertTrue($entry['launchable'], $slug . ' ' . $entry['reason_code']);
            // Local progress is established on-device, independently of the exporter.
            $this->assertEqualsCanonicalizing(
                array_merge($fixture['eligible_word_ids'], [$fixture['mastered_word_id'], $fixture['new_word_id']]),
                array_column($entry['words'], 'id')
            );
        }
    }

    public function test_practice_deferred_count_pool_counts_entire_starter_category_for_capped_launch_candidates(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Games Frontier Count ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Hayvanlar 1', 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];

        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);

        for ($index = 1; $index <= 7; $index++) {
            $this->createWordWithGameMedia(
                'Frontier Count Word ' . $index,
                'Frontier Count Translation ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['question' => 'Frontier count ' . $index]
            );
        }

        wp_set_current_user($userId);
        $capturedQueries = [];
        $queryCapture = $this->captureUnboundedWordIdQueries($capturedQueries);

        add_action('pre_get_posts', $queryCapture);
        try {
            $pool = ll_tools_wordset_games_build_practice_deferred_count_pool($wordsetId, $userId, 'space-shooter', 5);
            $cycle = ll_tools_wordset_games_build_practice_deferred_count_pool($wordsetId, $userId, 'bubble-pop', 5, null, null, [], []);
        } finally {
            remove_action('pre_get_posts', $queryCapture);
        }

        $this->assertSame('starter_deferred_count', (string) ($pool['pool_source'] ?? ''));
        $this->assertSame(7, (int) ($pool['available_word_count'] ?? 0));
        $this->assertCount(5, (array) ($pool['launch_candidate_words'] ?? []));
        $this->assertCount(5, (array) ($pool['launch_candidate_word_ids'] ?? []));
        $this->assertSame('starter_deferred_count', $cycle['pool_source']);
        $this->assertTrue($cycle['bubble_cycle']['source_complete']);
        $this->assertSame(7, $cycle['bubble_cycle']['remaining']);
        $this->assertCount(5, $cycle['bubble_cycle']['candidate_ids']);
        $this->assertSame([], $capturedQueries);
    }

    public function test_practice_deferred_count_pool_counts_mastered_fallback_beyond_capped_launch_candidates(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Games Deferred Mastered Count ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Games Deferred Mastered Count Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];

        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);

        $expectedIds = [];
        for ($index = 1; $index <= 3; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Deferred Fallback Studied Word ' . $index,
                'Deferred Fallback Studied Translation ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['isolation' => 'Deferred fallback studied ' . $index]
            );
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 2,
                'coverage_practice' => 2,
                'correct_clean' => 1,
                'incorrect' => 1,
                'stage' => 1,
            ]);
            $expectedIds[] = $wordId;
        }

        for ($index = 1; $index <= 8; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Deferred Fallback Mastered Word ' . $index,
                'Deferred Fallback Mastered Translation ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['question' => 'Deferred fallback mastered ' . $index]
            );
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 6,
                'coverage_practice' => 6,
                'correct_clean' => 4,
                'incorrect' => 0,
                'lapse_count' => 0,
                'stage' => 6,
            ]);
            $expectedIds[] = $wordId;
        }

        $newWordId = $this->createWordWithGameMedia(
            'Deferred Fallback New Word',
            'Deferred Fallback New Translation',
            $categoryId,
            $wordsetId,
            true,
            ['introduction' => 'Deferred fallback new']
        );

        wp_set_current_user($userId);
        $pool = ll_tools_wordset_games_build_practice_deferred_count_pool($wordsetId, $userId, 'space-shooter', 5);
        $returnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($pool['launch_candidate_words'] ?? []))));

        $this->assertSame('studied_mastered_deferred_count', (string) ($pool['pool_source'] ?? ''));
        $this->assertSame(11, (int) ($pool['available_word_count'] ?? 0));
        $this->assertCount(5, $returnedIds);
        foreach ($returnedIds as $wordId) {
            $this->assertContains($wordId, $expectedIds);
        }
        $this->assertNotContains($newWordId, $returnedIds);
    }

    public function test_practice_deferred_count_pool_retains_capped_launch_candidates_per_category_for_balancing(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Games Deferred Balance ' . wp_generate_password(6, false), 'wordset');
        $categoryA = wp_insert_term('Games Deferred Balance A ' . wp_generate_password(6, false), 'word-category');
        $categoryB = wp_insert_term('Games Deferred Balance B ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($categoryA));
        $this->assertFalse(is_wp_error($categoryB));
        $this->assertIsArray($wordset);
        $this->assertIsArray($categoryA);
        $this->assertIsArray($categoryB);

        $wordsetId = (int) $wordset['term_id'];
        $categoryAId = (int) $categoryA['term_id'];
        $categoryBId = (int) $categoryB['term_id'];

        foreach ([$categoryAId, $categoryBId] as $categoryId) {
            update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
            update_term_meta($categoryId, 'll_quiz_option_type', 'image');
            $this->setCategoryEnabledGames($categoryId);
        }

        for ($index = 1; $index <= 5; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Deferred Balance Older B Word ' . $index,
                'Deferred Balance Older B Translation ' . $index,
                $categoryBId,
                $wordsetId,
                true,
                ['isolation' => 'Deferred balance older B ' . $index]
            );
            $this->seedWordProgressRow($userId, $wordId, $categoryBId, $wordsetId, [
                'total_coverage' => 3,
                'coverage_practice' => 3,
                'correct_clean' => 1,
                'incorrect' => 1,
                'stage' => 1,
            ]);
        }

        for ($index = 1; $index <= 10; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Deferred Balance Newer A Word ' . $index,
                'Deferred Balance Newer A Translation ' . $index,
                $categoryAId,
                $wordsetId,
                true,
                ['question' => 'Deferred balance newer A ' . $index]
            );
            $this->seedWordProgressRow($userId, $wordId, $categoryAId, $wordsetId, [
                'total_coverage' => 3,
                'coverage_practice' => 3,
                'correct_clean' => 1,
                'incorrect' => 1,
                'stage' => 1,
            ]);
        }

        wp_set_current_user($userId);
        $pool = ll_tools_wordset_games_build_practice_deferred_count_pool($wordsetId, $userId, 'space-shooter', 5);
        $categoryAId = $this->resolveEffectiveCategoryId($categoryAId, $wordsetId);
        $categoryBId = $this->resolveEffectiveCategoryId($categoryBId, $wordsetId);
        $categoryCounts = [];
        foreach ((array) ($pool['launch_candidate_words'] ?? []) as $word) {
            if (!is_array($word)) {
                continue;
            }
            $categoryId = (int) ($word['category_id'] ?? 0);
            $categoryCounts[$categoryId] = (int) ($categoryCounts[$categoryId] ?? 0) + 1;
        }

        $this->assertSame('studied_deferred_count', (string) ($pool['pool_source'] ?? ''));
        $this->assertSame(15, (int) ($pool['available_word_count'] ?? 0));
        $this->assertCount(5, (array) ($pool['launch_candidate_words'] ?? []));
        $this->assertSame(3, (int) ($categoryCounts[$categoryAId] ?? 0));
        $this->assertSame(2, (int) ($categoryCounts[$categoryBId] ?? 0));
    }

    public function test_space_shooter_pool_falls_back_to_mastered_words_when_studied_words_are_below_minimum_count(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Games Mastered Fallback ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Games Mastered Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];

        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);

        $expectedIds = [];
        for ($index = 1; $index <= 3; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Fallback Studied Word ' . $index,
                'Fallback Studied Translation ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['isolation' => 'Fallback studied ' . $index]
            );
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 2,
                'coverage_practice' => 2,
                'correct_clean' => 1,
                'incorrect' => 1,
                'stage' => 1,
            ]);
            $expectedIds[] = $wordId;
        }

        for ($index = 1; $index <= 2; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Fallback Mastered Word ' . $index,
                'Fallback Mastered Translation ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['question' => 'Fallback mastered ' . $index]
            );
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 6,
                'coverage_practice' => 6,
                'correct_clean' => 4,
                'incorrect' => 0,
                'lapse_count' => 0,
                'stage' => 6,
            ]);
            $expectedIds[] = $wordId;
        }

        $newWordId = $this->createWordWithGameMedia(
            'Fallback New Word',
            'Fallback New Translation',
            $categoryId,
            $wordsetId,
            true,
            ['introduction' => 'Fallback new']
        );

        wp_set_current_user($userId);
        $pool = ll_tools_wordset_games_build_space_shooter_pool($wordsetId, $userId);
        $returnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($pool['words'] ?? []))));

        sort($expectedIds);
        sort($returnedIds);

        $this->assertSame('studied_mastered', (string) ($pool['pool_source'] ?? ''));
        $this->assertSame(5, (int) ($pool['available_word_count'] ?? 0));
        $this->assertTrue((bool) ($pool['launchable'] ?? false));
        $this->assertSame($expectedIds, $returnedIds);
        $this->assertNotContains($newWordId, $returnedIds);
    }

    public function test_space_shooter_pool_stays_within_one_starter_category_when_no_progress_exists(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Games Frontier Fallback ' . wp_generate_password(6, false), 'wordset');
        $rootA = wp_insert_term('Hayvanlar 1', 'word-category');
        $rootB = wp_insert_term('Games Frontier B ' . wp_generate_password(4, false), 'word-category');
        $advanced = wp_insert_term('Games Frontier Advanced ' . wp_generate_password(4, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($rootA));
        $this->assertFalse(is_wp_error($rootB));
        $this->assertFalse(is_wp_error($advanced));
        $this->assertIsArray($wordset);
        $this->assertIsArray($rootA);
        $this->assertIsArray($rootB);
        $this->assertIsArray($advanced);

        $wordsetId = (int) $wordset['term_id'];
        delete_term_meta($wordsetId, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        $rootAId = (int) $rootA['term_id'];
        $rootBId = (int) $rootB['term_id'];
        $advancedId = (int) $advanced['term_id'];

        foreach ([$rootAId, $rootBId, $advancedId] as $categoryId) {
            update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
            update_term_meta($categoryId, 'll_quiz_option_type', 'image');
            $this->setCategoryEnabledGames($categoryId);
        }

        update_term_meta($wordsetId, 'll_wordset_category_ordering_mode', 'prerequisite');
        update_term_meta($wordsetId, 'll_wordset_category_prerequisites', [
            $advancedId => [$rootAId],
        ]);

        $expectedIds = [];
        for ($index = 1; $index <= 3; $index++) {
            $expectedIds[] = $this->createWordWithGameMedia(
                'Frontier Root A Word ' . $index,
                'Frontier Root A Translation ' . $index,
                $rootAId,
                $wordsetId,
                true,
                ['question' => 'Frontier root A ' . $index]
            );
        }
        for ($index = 1; $index <= 2; $index++) {
            $this->createWordWithGameMedia(
                'Frontier Root B Word ' . $index,
                'Frontier Root B Translation ' . $index,
                $rootBId,
                $wordsetId,
                true,
                ['isolation' => 'Frontier root B ' . $index]
            );
        }
        for ($index = 1; $index <= 2; $index++) {
            $this->createWordWithGameMedia(
                'Frontier Advanced Word ' . $index,
                'Frontier Advanced Translation ' . $index,
                $advancedId,
                $wordsetId,
                true,
                ['introduction' => 'Frontier advanced ' . $index]
            );
        }

        wp_set_current_user($userId);
        $capturedQueries = [];
        $queryCapture = $this->captureUnboundedWordIdQueries($capturedQueries);

        add_action('pre_get_posts', $queryCapture);
        try {
            $pool = ll_tools_wordset_games_build_space_shooter_pool($wordsetId, $userId);
        } finally {
            remove_action('pre_get_posts', $queryCapture);
        }
        $returnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($pool['words'] ?? []))));
        $returnedCategoryIds = array_values(array_unique(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['category_id'] ?? 0) : 0;
        }, (array) ($pool['words'] ?? [])))));

        $rootAId = $this->resolveEffectiveCategoryId($rootAId, $wordsetId);
        $rootBId = $this->resolveEffectiveCategoryId($rootBId, $wordsetId);

        sort($expectedIds);
        sort($returnedIds);
        sort($returnedCategoryIds);

        $this->assertSame('starter', (string) ($pool['pool_source'] ?? ''));
        $this->assertSame(3, (int) ($pool['available_word_count'] ?? 0));
        $this->assertFalse($pool['launchable']);
        $this->assertSame($expectedIds, $returnedIds);
        $this->assertSame([$rootAId], $returnedCategoryIds);
        $this->assertSame([], $capturedQueries);
    }

    public function test_legacy_categories_are_disabled_for_games_by_default_until_enabled(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Games Disabled Default ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Games Disabled Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        delete_term_meta($wordsetId, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        $categoryId = (int) $category['term_id'];

        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');

        for ($index = 1; $index <= 5; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Disabled Default Word ' . $index,
                'Disabled Default Translation ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['question' => 'Disabled default ' . $index]
            );
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 3,
                'coverage_practice' => 3,
                'correct_clean' => 1,
                'incorrect' => 1,
                'stage' => 1,
            ]);
        }

        wp_set_current_user($userId);

        $this->assertSame([], ll_tools_get_category_enabled_games($categoryId));
        $this->assertFalse(ll_tools_is_category_enabled_for_game($categoryId, 'space-shooter'));
        $this->assertSame([], ll_tools_wordset_games_visible_category_ids($wordsetId, $userId, 'space-shooter'));

        $pool = ll_tools_wordset_games_build_space_shooter_pool($wordsetId, $userId);

        $this->assertSame(0, (int) ($pool['available_word_count'] ?? -1));
        $this->assertFalse((bool) ($pool['launchable'] ?? true));
        $this->assertSame([], (array) ($pool['words'] ?? []));
    }

    public function test_unscramble_category_upgrade_only_targets_legacy_default_game_selection(): void
    {
        $this->assertTrue(ll_tools_should_upgrade_category_enabled_games_for_unscramble([
            'space-shooter',
            'bubble-pop',
            'speaking-practice',
            'speaking-stack',
        ]));
        $this->assertTrue(ll_tools_should_upgrade_category_enabled_games_for_unscramble([], false));
        $this->assertFalse(ll_tools_should_upgrade_category_enabled_games_for_unscramble([
            'space-shooter',
            'unscramble',
            'speaking-practice',
        ]));
        $this->assertFalse(ll_tools_should_upgrade_category_enabled_games_for_unscramble([
            'space-shooter',
            'bubble-pop',
        ]));
    }

    public function test_category_game_availability_can_be_cherry_picked_per_game(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Games Cherry Pick Wordset ' . wp_generate_password(6, false), 'wordset');
        $spaceCategory = wp_insert_term('Games Space Only ' . wp_generate_password(6, false), 'word-category');
        $bubbleCategory = wp_insert_term('Games Bubble Only ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($spaceCategory));
        $this->assertFalse(is_wp_error($bubbleCategory));
        $this->assertIsArray($wordset);
        $this->assertIsArray($spaceCategory);
        $this->assertIsArray($bubbleCategory);

        $wordsetId = (int) $wordset['term_id'];
        $spaceCategoryId = (int) $spaceCategory['term_id'];
        $bubbleCategoryId = (int) $bubbleCategory['term_id'];

        foreach ([$spaceCategoryId, $bubbleCategoryId] as $categoryId) {
            update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
            update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        }

        $this->setCategoryEnabledGames($spaceCategoryId, ['space-shooter']);
        $this->setCategoryEnabledGames($bubbleCategoryId, ['bubble-pop']);

        $spaceExpectedIds = [];
        $bubbleExpectedIds = [];

        for ($index = 1; $index <= 5; $index++) {
            $spaceWordId = $this->createWordWithGameMedia(
                'Space Only Word ' . $index,
                'Space Only Translation ' . $index,
                $spaceCategoryId,
                $wordsetId,
                true,
                ['question' => 'Space only ' . $index]
            );
            $this->seedWordProgressRow($userId, $spaceWordId, $spaceCategoryId, $wordsetId, [
                'total_coverage' => 3,
                'coverage_practice' => 3,
                'correct_clean' => 1,
                'incorrect' => 1,
                'stage' => 1,
            ]);
            $spaceExpectedIds[] = $spaceWordId;

            $bubbleWordId = $this->createWordWithGameMedia(
                'Bubble Only Word ' . $index,
                'Bubble Only Translation ' . $index,
                $bubbleCategoryId,
                $wordsetId,
                true,
                ['isolation' => 'Bubble only ' . $index]
            );
            $this->seedWordProgressRow($userId, $bubbleWordId, $bubbleCategoryId, $wordsetId, [
                'total_coverage' => 3,
                'coverage_practice' => 3,
                'correct_clean' => 1,
                'incorrect' => 1,
                'stage' => 1,
            ]);
            $bubbleExpectedIds[] = $bubbleWordId;
        }

        wp_set_current_user($userId);

        $spacePool = ll_tools_wordset_games_build_space_shooter_pool($wordsetId, $userId);
        $bubblePool = ll_tools_wordset_games_build_bubble_pop_pool($wordsetId, $userId);

        $spaceReturnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($spacePool['words'] ?? []))));
        $bubbleReturnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($bubblePool['words'] ?? []))));

        $spaceCategoryId = $this->resolveEffectiveCategoryId($spaceCategoryId, $wordsetId);
        $bubbleCategoryId = $this->resolveEffectiveCategoryId($bubbleCategoryId, $wordsetId);

        sort($spaceExpectedIds);
        sort($bubbleExpectedIds);
        sort($spaceReturnedIds);
        sort($bubbleReturnedIds);

        $this->assertSame([$spaceCategoryId], ll_tools_wordset_games_visible_category_ids($wordsetId, $userId, 'space-shooter'));
        $this->assertSame([$bubbleCategoryId], ll_tools_wordset_games_visible_category_ids($wordsetId, $userId, 'bubble-pop'));
        $this->assertSame(5, (int) ($spacePool['available_word_count'] ?? 0));
        $this->assertSame(5, (int) ($bubblePool['available_word_count'] ?? 0));
        $this->assertTrue((bool) ($spacePool['launchable'] ?? false));
        $this->assertTrue((bool) ($bubblePool['launchable'] ?? false));
        $this->assertSame($spaceExpectedIds, $spaceReturnedIds);
        $this->assertSame($bubbleExpectedIds, $bubbleReturnedIds);
        $this->assertSame([$spaceCategoryId], array_values(array_unique(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['category_id'] ?? 0) : 0;
        }, (array) ($spacePool['words'] ?? [])))));
        $this->assertSame([$bubbleCategoryId], array_values(array_unique(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['category_id'] ?? 0) : 0;
        }, (array) ($bubblePool['words'] ?? [])))));
    }

    public function test_lineup_is_disabled_by_default_and_only_launches_after_explicit_enable_with_valid_sequence(): void
    {
        $fixture = $this->createLineupFixture('en');
        wp_set_current_user((int) $fixture['user_id']);

        $this->setCategoryEnabledGames((int) $fixture['category_id']);

        $defaultCatalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $defaultLaunch = ll_tools_wordset_games_build_launch_entry('line-up', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertFalse(ll_tools_is_category_enabled_for_game((int) $fixture['category_id'], 'line-up'));
        $this->assertNotContains('line-up', ll_tools_get_category_enabled_games((int) $fixture['category_id']));
        $this->assertArrayNotHasKey('line-up', $defaultCatalog);
        $this->assertNull($defaultLaunch);

        $this->setCategoryEnabledGames((int) $fixture['category_id'], ['line-up']);

        $enabledCatalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $enabledLaunch = ll_tools_wordset_games_build_launch_entry('line-up', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertTrue(ll_tools_is_category_enabled_for_game((int) $fixture['category_id'], 'line-up'));
        $this->assertArrayHasKey('line-up', $enabledCatalog);
        $this->assertSame(1, (int) ($enabledCatalog['line-up']['available_sequence_count'] ?? 0));
        $this->assertTrue((bool) ($enabledCatalog['line-up']['launchable'] ?? false));
        $this->assertIsArray($enabledLaunch);
        $this->assertSame(1, (int) ($enabledLaunch['available_sequence_count'] ?? 0));
        $this->assertTrue((bool) ($enabledLaunch['launchable'] ?? false));
    }

    public function test_lineup_payload_preserves_saved_order_and_resolves_direction_from_wordset_and_category(): void
    {
        $rtlFixture = $this->createLineupFixture('he');
        wp_set_current_user((int) $rtlFixture['user_id']);
        $this->setCategoryEnabledGames((int) $rtlFixture['category_id'], ['line-up']);

        $rtlOrder = [
            $rtlFixture['word_ids'][2],
            $rtlFixture['word_ids'][0],
            $rtlFixture['word_ids'][1],
        ];
        update_term_meta((int) $rtlFixture['category_id'], 'll_category_lineup_word_order', $rtlOrder);

        $rtlCatalog = ll_tools_wordset_games_build_catalog((int) $rtlFixture['wordset_id'], (int) $rtlFixture['user_id']);
        $rtlLaunch = ll_tools_wordset_games_build_launch_entry('line-up', (int) $rtlFixture['wordset_id'], (int) $rtlFixture['user_id']);

        $this->assertArrayHasKey('line-up', $rtlCatalog);
        $this->assertSame('rtl', (string) ($rtlCatalog['line-up']['sequences'][0]['direction'] ?? ''));
        $this->assertSame($rtlOrder, $this->extractLineupSequenceWordIds((array) ($rtlCatalog['line-up']['sequences'][0]['words'] ?? [])));
        $this->assertSame('rtl', (string) ($rtlLaunch['sequences'][0]['direction'] ?? ''));
        $this->assertSame($rtlOrder, $this->extractLineupSequenceWordIds((array) ($rtlLaunch['sequences'][0]['words'] ?? [])));

        $forcedFixture = $this->createLineupFixture('en', 'rtl');
        wp_set_current_user((int) $forcedFixture['user_id']);
        $this->setCategoryEnabledGames((int) $forcedFixture['category_id'], ['line-up']);
        update_term_meta((int) $forcedFixture['category_id'], 'll_category_lineup_word_order', [
            $forcedFixture['word_ids'][1],
            $forcedFixture['word_ids'][0],
            $forcedFixture['word_ids'][2],
        ]);

        $forcedLaunch = ll_tools_wordset_games_build_launch_entry('line-up', (int) $forcedFixture['wordset_id'], (int) $forcedFixture['user_id']);

        $this->assertSame('rtl', (string) ($forcedLaunch['sequences'][0]['direction'] ?? ''));
        $this->assertSame([
            $forcedFixture['word_ids'][1],
            $forcedFixture['word_ids'][0],
            $forcedFixture['word_ids'][2],
        ], $this->extractLineupSequenceWordIds((array) ($forcedLaunch['sequences'][0]['words'] ?? [])));
    }

    public function test_lineup_chooses_studied_words_before_mastered_backfill_and_keeps_authored_order(): void
    {
        $fixture = $this->createLineupFixture('en', null, 8, ['line-up']);
        $uid = self::factory()->user->create();
        $ws = $fixture['wordset_id'];
        $cid = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        $ids = $fixture['word_ids'];
        update_term_meta($cid, 'll_category_lineup_word_order', array_reverse($ids));
        $limit = static fn() => 4;
        add_filter('ll_tools_wordset_games_lineup_launch_word_cap', $limit);
        try {
            $this->assertSame(0, ll_tools_wordset_games_build_lineup_pool($ws, $uid)['available_sequence_count']);
            $starter = static fn() => get_term($cid)->name;
            add_filter('ll_tools_wordset_games_starter_lesson_name', $starter);
            try {
                $this->assertSame(array_slice(array_reverse($ids), 0, 4), array_column(ll_tools_wordset_games_build_lineup_pool($ws, $uid)['sequences'][0]['words'], 'id'));
            } finally {
                remove_filter('ll_tools_wordset_games_starter_lesson_name', $starter);
            }
            foreach ([0, 2] as $index) {
                $this->seedWordProgressRow($uid, $ids[$index], $cid, $ws, ['total_coverage' => 1]);
            }
            $this->assertSame(0, ll_tools_wordset_games_build_lineup_deferred_count_pool($ws, $uid)['available_sequence_count']);
            foreach ([1, 4, 5] as $index) {
                $this->seedWordProgressRow($uid, $ids[$index], $cid, $ws, ['total_coverage' => 10, 'mastery_unlocked' => 1]);
            }
            $this->assertSame(1, ll_tools_wordset_games_build_lineup_deferred_count_pool($ws, $uid)['available_sequence_count']);
            $launch = ll_tools_wordset_games_build_launch_entry('line-up', $ws, $uid);
            $this->assertSame([$ids[5], $ids[4], $ids[2], $ids[0]], array_column($launch['sequences'][0]['words'], 'id'));
        } finally {
            remove_filter('ll_tools_wordset_games_lineup_launch_word_cap', $limit);
        }
    }

    public function test_lineup_prefers_sequences_with_in_progress_words_on_catalog_and_level(): void
    {
        $fixture = $this->createLineupFixture('en', null, 4, ['line-up']);
        $ws = $fixture['wordset_id'];
        $uid = $fixture['user_id'];
        $first = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        foreach ($fixture['word_ids'] as $id) {
            $this->seedWordProgressRow($uid, $id, $first, $ws, ['total_coverage' => 10, 'mastery_unlocked' => 1]);
        }
        $term = wp_insert_term('ZZZ New sequence ' . wp_generate_password(4, false), 'word-category');
        $second = (int) $term['term_id'];
        $second_words = [];
        foreach ([1, 2, 3] as $i) {
            $id = $this->createWordWithGameMedia('New item ' . $i, 'Translation ' . $i, $second, $ws, false, []);
            $this->seedWordProgressRow($uid, $id, $second, $ws, ['total_coverage' => 1]);
            $second_words[] = $id;
        }
        $second = $this->resolveEffectiveCategoryId($second, $ws);
        $this->setCategoryEnabledGames($second, ['line-up']);
        $cap = static fn() => 1;
        add_filter('ll_tools_wordset_games_lineup_launch_sequence_cap', $cap);
        try {
            $pool = ll_tools_wordset_games_build_lineup_pool($ws, $uid);
            $this->assertSame(2, $pool['available_sequence_count']);
            $this->assertSame([$second], array_column($pool['sequences'], 'category_id'));
            $cats = [$first => ['id' => $first], $second => ['id' => $second]];
            $members = [$first => array_fill_keys($fixture['word_ids'], LL_TOOLS_LEVEL_MEMBER_DIRECT),
                $second => array_fill_keys($second_words, LL_TOOLS_LEVEL_MEMBER_DIRECT)];
            $batches = 0;
            $level = ll_tools_wordset_level_game_for_slug($ws, $uid, 'line-up', $cats, $members, [], $batches);
            $this->assertSame([$second], $level['category_ids']);
        } finally {
            remove_filter('ll_tools_wordset_games_lineup_launch_sequence_cap', $cap);
        }
    }

    public function test_lineup_with_incomplete_sequence_is_not_launchable(): void
    {
        $fixture = $this->createLineupFixture('en', null, 2);
        wp_set_current_user((int) $fixture['user_id']);
        $this->setCategoryEnabledGames((int) $fixture['category_id'], ['line-up']);

        update_term_meta((int) $fixture['category_id'], 'll_category_lineup_word_order', [
            $fixture['word_ids'][1],
            $fixture['word_ids'][0],
        ]);

        $pool = ll_tools_wordset_games_build_lineup_pool((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $catalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $launch = ll_tools_wordset_games_build_launch_entry('line-up', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertSame(0, (int) ($pool['available_sequence_count'] ?? -1));
        $this->assertSame(1, (int) ($pool['enabled_category_count'] ?? 0));
        $this->assertSame(1, (int) ($pool['invalid_sequence_count'] ?? -1));
        $this->assertSame('lineup_not_configured', (string) ($pool['reason_code'] ?? ''));
        $this->assertArrayHasKey('line-up', $catalog);
        $this->assertFalse((bool) ($catalog['line-up']['launchable'] ?? true));
        $this->assertIsArray($launch);
        $this->assertFalse((bool) ($launch['launchable'] ?? true));
        $this->assertSame('lineup_not_configured', (string) ($launch['reason_code'] ?? ''));
    }

    public function test_lineup_category_id_discovery_failure_is_retryable_for_both_pools_and_ajax(): void
    {
        global $wpdb;

        $fixture = $this->createLineupFixture('en', null, 3, ['line-up']);
        $wordsetId = (int) $fixture['wordset_id'];
        $userId = (int) $fixture['user_id'];
        wp_set_current_user($userId);

        $faultCount = 0;
        $failCategoryIdQuery = static function (string $query) use ($wpdb, &$faultCount): string {
            if (
                stripos($query, 'SELECT DISTINCT category_tt.term_id') === false
                || stripos($query, (string) $wpdb->term_taxonomy) === false
            ) {
                return $query;
            }

            $faultCount++;
            return 'SELECT ll_tools_missing_lineup_category_id_column FROM ' . $wpdb->posts;
        };

        $previousSuppressErrors = $wpdb->suppress_errors(true);
        add_filter('query', $failCategoryIdQuery);
        try {
            $pool = ll_tools_wordset_games_build_lineup_pool($wordsetId, $userId);
            $deferredPool = ll_tools_wordset_games_build_lineup_deferred_count_pool($wordsetId, $userId);
            $catalog = ll_tools_wordset_games_build_catalog($wordsetId, $userId, false);
            $launch = ll_tools_wordset_games_build_launch_entry('line-up', $wordsetId, $userId);

            $nonce = wp_create_nonce('ll_user_study');
            $_POST = [
                'nonce' => $nonce,
                'wordset_id' => $wordsetId,
            ];
            $_REQUEST = $_POST;
            $bootstrapResponse = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_bootstrap_ajax();
            });

            $_POST = [
                'nonce' => $nonce,
                'wordset_id' => $wordsetId,
                'game_slug' => 'line-up',
            ];
            $_REQUEST = $_POST;
            $launchResponse = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_launch_ajax();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
            remove_filter('query', $failCategoryIdQuery);
            $wpdb->suppress_errors($previousSuppressErrors);
            $wpdb->last_error = '';
        }

        $this->assertGreaterThanOrEqual(6, $faultCount);
        foreach ([$pool, $deferredPool] as $failedPool) {
            $this->assertFalse((bool) ($failedPool['source_complete'] ?? true));
            $this->assertTrue((bool) ($failedPool['retryable'] ?? false));
            $this->assertSame('source_incomplete', (string) ($failedPool['reason_code'] ?? ''));
            $this->assertSame('category_id_query', (string) ($failedPool['source_operation'] ?? ''));
            $this->assertSame(0, (int) ($failedPool['available_sequence_count'] ?? -1));
            $this->assertFalse((bool) ($failedPool['available_sequence_count_is_exact'] ?? true));
        }

        $this->assertArrayHasKey('line-up', $catalog);
        $this->assertFalse((bool) ($catalog['line-up']['source_complete'] ?? true));
        $this->assertSame('category_id_query', (string) ($catalog['line-up']['source_operation'] ?? ''));
        $this->assertIsArray($launch);
        $this->assertFalse((bool) ($launch['source_complete'] ?? true));
        $this->assertSame('category_id_query', (string) ($launch['source_operation'] ?? ''));

        foreach ([$bootstrapResponse, $launchResponse] as $response) {
            $this->assertFalse((bool) ($response['success'] ?? true));
            $this->assertSame('source_incomplete', (string) ($response['data']['code'] ?? ''));
            $this->assertTrue((bool) ($response['data']['retryable'] ?? false));
        }
    }

    public function test_lineup_terms_discovery_failure_is_retryable_for_both_pools(): void
    {
        $fixture = $this->createLineupFixture('en', null, 3, ['line-up']);
        $wordsetId = (int) $fixture['wordset_id'];
        $userId = (int) $fixture['user_id'];
        $faultCount = 0;
        $failTermsQuery = static function ($terms, array $taxonomies, array $args) use (&$faultCount) {
            if (
                !in_array('word-category', $taxonomies, true)
                || empty($args['include'])
            ) {
                return $terms;
            }

            $faultCount++;
            return new WP_Error('forced_lineup_terms_failure', 'Forced Line-Up terms query failure.');
        };

        add_filter('get_terms', $failTermsQuery, 10, 3);
        try {
            $pool = ll_tools_wordset_games_build_lineup_pool($wordsetId, $userId);
            $deferredPool = ll_tools_wordset_games_build_lineup_deferred_count_pool($wordsetId, $userId);
        } finally {
            remove_filter('get_terms', $failTermsQuery, 10);
        }

        $this->assertSame(2, $faultCount);
        foreach ([$pool, $deferredPool] as $failedPool) {
            $this->assertFalse((bool) ($failedPool['source_complete'] ?? true));
            $this->assertTrue((bool) ($failedPool['retryable'] ?? false));
            $this->assertSame('source_incomplete', (string) ($failedPool['reason_code'] ?? ''));
            $this->assertSame('category_terms_query', (string) ($failedPool['source_operation'] ?? ''));
            $this->assertSame(0, (int) ($failedPool['available_sequence_count'] ?? -1));
            $this->assertFalse((bool) ($failedPool['available_sequence_count_is_exact'] ?? true));
        }
    }

    public function test_lineup_privacy_and_enabled_game_meta_read_failures_are_retryable_for_both_pools(): void
    {
        global $wpdb;

        $fixture = $this->createLineupFixture('en', null, 3, ['line-up']);
        $wordsetId = (int) $fixture['wordset_id'];
        $userId = (int) $fixture['user_id'];
        $categoryId = $this->resolveEffectiveCategoryId((int) $fixture['category_id'], $wordsetId);
        $this->setCategoryEnabledGames($categoryId, ['line-up']);
        update_term_meta($categoryId, 'll_category_lineup_word_order', $fixture['word_ids']);
        wp_set_current_user($userId);

        $enabledGamesComplete = false;
        $this->assertContains('line-up', ll_tools_get_category_enabled_games($categoryId, $enabledGamesComplete));
        $this->assertTrue($enabledGamesComplete);
        $lineupEnabledComplete = false;
        $this->assertTrue(ll_tools_is_category_enabled_for_game($categoryId, 'line-up', $lineupEnabledComplete));
        $this->assertTrue($lineupEnabledComplete);

        $faults = [
            LL_TOOLS_CATEGORY_VISIBILITY_META_KEY => 'category_visibility',
            LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY => 'category_enabled_games',
        ];
        foreach ($faults as $metaKey => $expectedOperation) {
            $faultCount = 0;
            $failMetaRead = static function ($value, int $objectId, string $requestedMetaKey) use (
                $wpdb,
                $metaKey,
                &$faultCount
            ) {
                if ($requestedMetaKey !== $metaKey) {
                    return $value;
                }

                $faultCount++;
                $wpdb->last_error = 'Forced Line-Up category metadata read failure.';
                return '';
            };

            add_filter('get_term_metadata', $failMetaRead, 10, 3);
            try {
                if ($metaKey === LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY) {
                    $helperComplete = true;
                    $this->assertSame([], ll_tools_get_category_enabled_games($categoryId, $helperComplete));
                    $this->assertFalse($helperComplete);

                    $predicateComplete = true;
                    $this->assertFalse(ll_tools_is_category_enabled_for_game($categoryId, 'line-up', $predicateComplete));
                    $this->assertFalse($predicateComplete);
                }

                $pool = ll_tools_wordset_games_build_lineup_pool($wordsetId, $userId);
                $deferredPool = ll_tools_wordset_games_build_lineup_deferred_count_pool($wordsetId, $userId);
            } finally {
                remove_filter('get_term_metadata', $failMetaRead, 10);
                $wpdb->last_error = '';
            }

            $this->assertGreaterThanOrEqual(2, $faultCount);
            foreach ([$pool, $deferredPool] as $failedPool) {
                $this->assertFalse((bool) ($failedPool['source_complete'] ?? true));
                $this->assertTrue((bool) ($failedPool['retryable'] ?? false));
                $this->assertSame('source_incomplete', (string) ($failedPool['reason_code'] ?? ''));
                $this->assertSame($expectedOperation, (string) ($failedPool['source_operation'] ?? ''));
                $this->assertSame(0, (int) ($failedPool['available_sequence_count'] ?? -1));
                $this->assertFalse((bool) ($failedPool['available_sequence_count_is_exact'] ?? true));
                $this->assertSame([], (array) ($failedPool['category_ids'] ?? []));
            }

            $recovered = ll_tools_wordset_games_build_lineup_pool($wordsetId, $userId);
            $this->assertTrue((bool) ($recovered['source_complete'] ?? false));
            $this->assertSame(1, (int) ($recovered['available_sequence_count'] ?? 0));
        }
    }

    public function test_lineup_runtime_and_deferred_launchability_exclude_nonpublished_words(): void
    {
        $fixture = $this->createLineupFixture('en', null, 5, ['line-up']);
        $wordsetId = (int) $fixture['wordset_id'];
        $userId = (int) $fixture['user_id'];
        $categoryId = $this->resolveEffectiveCategoryId((int) $fixture['category_id'], $wordsetId);
        $wordIds = array_values(array_map('intval', (array) $fixture['word_ids']));
        $this->assertCount(5, $wordIds);

        wp_update_post(['ID' => $wordIds[0], 'post_status' => 'draft']);
        wp_update_post(['ID' => $wordIds[1], 'post_status' => 'private']);
        $savedOrder = [$wordIds[0], $wordIds[2], $wordIds[1], $wordIds[4], $wordIds[3]];
        update_term_meta($categoryId, 'll_category_lineup_word_order', $savedOrder);
        clean_post_cache($wordIds[0]);
        clean_post_cache($wordIds[1]);
        clean_term_cache($categoryId, 'word-category');
        wp_set_current_user($userId);

        $runtime = ll_tools_wordset_games_get_category_lineup_runtime_config($categoryId, 60);
        $pool = ll_tools_wordset_games_build_lineup_pool($wordsetId, $userId);
        $deferredPool = ll_tools_wordset_games_build_lineup_deferred_count_pool($wordsetId, $userId);
        $launch = ll_tools_wordset_games_build_launch_entry('line-up', $wordsetId, $userId);
        $expectedPublishedOrder = [$wordIds[2], $wordIds[4], $wordIds[3]];

        $this->assertSame($expectedPublishedOrder, (array) ($runtime['word_ids'] ?? []));
        $this->assertSame(3, (int) ($runtime['configured_word_count'] ?? 0));
        $this->assertTrue((bool) ($runtime['configured_word_count_is_exact'] ?? false));
        $this->assertSame(1, (int) ($pool['available_sequence_count'] ?? 0));
        $this->assertSame(1, (int) ($deferredPool['available_sequence_count'] ?? 0));
        $this->assertTrue((bool) ($deferredPool['available_sequence_count_is_exact'] ?? false));
        $this->assertIsArray($launch);
        $this->assertTrue((bool) ($launch['launchable'] ?? false));
        $this->assertSame(
            $expectedPublishedOrder,
            $this->extractLineupSequenceWordIds((array) ($launch['sequences'][0]['words'] ?? []))
        );
        $this->assertNotContains($wordIds[0], $expectedPublishedOrder);
        $this->assertNotContains($wordIds[1], $expectedPublishedOrder);
    }

    public function test_lineup_runtime_clamps_hostile_limits_and_bounds_huge_saved_order_normalization(): void
    {
        $fixture = $this->createLineupFixture('en', null, 3, ['line-up']);
        $categoryId = $this->resolveEffectiveCategoryId(
            (int) $fixture['category_id'],
            (int) $fixture['wordset_id']
        );
        $hugeOrder = array_merge(
            $fixture['word_ids'],
            range(1000000, 1003000),
            [new LL_Tools_Lineup_Order_Tail_Sentinel()]
        );
        update_term_meta($categoryId, 'll_category_lineup_word_order', $hugeOrder);

        $hostileMinimum = static function (): int {
            return PHP_INT_MAX;
        };
        $hostileScanCap = static function (): int {
            return PHP_INT_MAX;
        };
        $wordQueries = [];
        $captureWordQueries = static function (WP_Query $query) use (&$wordQueries): void {
            if ((string) $query->get('post_type') === 'words') {
                $wordQueries[] = $query->query_vars;
            }
        };

        add_filter('ll_tools_wordset_games_lineup_min_sequence_length', $hostileMinimum);
        add_filter('ll_tools_wordset_games_lineup_saved_scan_cap', $hostileScanCap);
        add_action('pre_get_posts', $captureWordQueries);
        try {
            $minimumLength = ll_tools_wordset_games_lineup_min_sequence_length();
            $launchWordCap = ll_tools_wordset_games_lineup_launch_word_cap();
            $runtime = ll_tools_wordset_games_get_category_lineup_runtime_config($categoryId, 1);
        } finally {
            remove_filter('ll_tools_wordset_games_lineup_min_sequence_length', $hostileMinimum);
            remove_filter('ll_tools_wordset_games_lineup_saved_scan_cap', $hostileScanCap);
            remove_action('pre_get_posts', $captureWordQueries);
        }

        $this->assertSame(60, $minimumLength);
        $this->assertSame(60, $launchWordCap);
        $this->assertTrue((bool) ($runtime['source_complete'] ?? false));
        $this->assertSame($fixture['word_ids'], (array) ($runtime['word_ids'] ?? []));
        $this->assertTrue((bool) ($runtime['saved_order_scan_truncated'] ?? false));
        $this->assertSame(3, (int) ($runtime['configured_word_count'] ?? 0));
        $this->assertSame(3, (int) ($runtime['configured_word_count_lower_bound'] ?? 0));
        $this->assertTrue((bool) ($runtime['configured_word_count_is_exact'] ?? false));
        $this->assertFalse((bool) ($runtime['sequence_truncated'] ?? true));

        $savedCandidateCount = 0;
        foreach ($wordQueries as $queryVars) {
            $postsPerPage = (int) ($queryVars['posts_per_page'] ?? 0);
            $this->assertGreaterThan(0, $postsPerPage);
            $this->assertLessThanOrEqual(61, $postsPerPage);
            $postIds = array_values(array_filter(array_map('intval', (array) ($queryVars['post__in'] ?? []))));
            if (!empty($postIds)) {
                $savedCandidateCount += count($postIds);
                $this->assertLessThanOrEqual(60, count($postIds));
            }
        }
        $this->assertGreaterThan(0, $savedCandidateCount);
        $this->assertLessThanOrEqual(1000, $savedCandidateCount);
    }

    public function test_lineup_saved_order_parser_bounds_invalid_string_bytes_and_duplicate_array_items(): void
    {
        $stringTruncated = false;
        $stringIds = ll_tools_wordset_games_parse_lineup_word_order_meta(
            str_repeat(',', 200000) . '91,92,93',
            3,
            $stringTruncated
        );
        $this->assertSame([], $stringIds);
        $this->assertTrue($stringTruncated);

        $arrayTruncated = false;
        $arrayIds = ll_tools_wordset_games_parse_lineup_word_order_meta(
            array_merge(array_fill(0, 10000, 71), [72, 73]),
            3,
            $arrayTruncated
        );
        $this->assertSame([71], $arrayIds);
        $this->assertTrue($arrayTruncated);
    }

    public function test_lineup_runtime_default_query_failure_is_retryable_and_not_cached(): void
    {
        global $wpdb;

        $fixture = $this->createLineupFixture('en', null, 3, ['line-up']);
        $categoryId = $this->resolveEffectiveCategoryId(
            (int) $fixture['category_id'],
            (int) $fixture['wordset_id']
        );
        $faultCount = 0;
        $failDefaultQuery = static function (string $query) use ($wpdb, &$faultCount): string {
            if (
                stripos($query, 'select') !== false
                && stripos($query, (string) $wpdb->posts) !== false
                && preg_match("/post_type\\s*=\\s*'words'/i", $query) === 1
                && preg_match('/post_title\s+ASC/i', $query) === 1
            ) {
                $faultCount++;
                return 'SELECT ll_tools_missing_lineup_default_column FROM ' . $wpdb->posts;
            }

            return $query;
        };
        $previousSuppressErrors = $wpdb->suppress_errors(true);
        add_filter('query', $failDefaultQuery);
        try {
            $runtime = ll_tools_wordset_games_get_category_lineup_runtime_config($categoryId, 3);
        } finally {
            remove_filter('query', $failDefaultQuery);
            $wpdb->suppress_errors($previousSuppressErrors);
            $wpdb->last_error = '';
        }

        $this->assertGreaterThan(0, $faultCount);
        $this->assertFalse((bool) ($runtime['source_complete'] ?? true));
        $this->assertTrue((bool) ($runtime['retryable'] ?? false));
        $this->assertSame('source_incomplete', (string) ($runtime['reason_code'] ?? ''));
        $this->assertSame('default_order_query', (string) ($runtime['source_operation'] ?? ''));
        $this->assertSame([], (array) ($runtime['word_ids'] ?? []));
        $this->assertFalse((bool) ($runtime['configured_word_count_is_exact'] ?? true));

        $recovered = ll_tools_wordset_games_get_category_lineup_runtime_config($categoryId, 3);
        $this->assertTrue((bool) ($recovered['source_complete'] ?? false));
        $this->assertSame($fixture['word_ids'], (array) ($recovered['word_ids'] ?? []));
        $this->assertTrue((bool) ($recovered['configured_word_count_is_exact'] ?? false));
    }

    public function test_lineup_runtime_term_read_failure_is_retryable_and_not_cached(): void
    {
        global $wpdb;

        $fixture = $this->createLineupFixture('en', null, 3, ['line-up']);
        $categoryId = $this->resolveEffectiveCategoryId(
            (int) $fixture['category_id'],
            (int) $fixture['wordset_id']
        );
        update_term_meta($categoryId, 'll_category_lineup_word_order', $fixture['word_ids']);
        clean_term_cache($categoryId, 'word-category');

        $faultCount = 0;
        $failTermRead = static function (string $query) use ($wpdb, $categoryId, &$faultCount): string {
            if (
                stripos($query, 'select') !== false
                && stripos($query, (string) $wpdb->terms) !== false
                && preg_match('/\\bterm_id\\s*=\\s*' . preg_quote((string) $categoryId, '/') . '\\b/i', $query) === 1
            ) {
                $faultCount++;
                return 'SELECT ll_tools_missing_lineup_term_column FROM ' . $wpdb->terms;
            }

            return $query;
        };
        $previousSuppressErrors = $wpdb->suppress_errors(true);
        add_filter('query', $failTermRead);
        try {
            $runtime = ll_tools_wordset_games_get_category_lineup_runtime_config($categoryId, 3);
        } finally {
            remove_filter('query', $failTermRead);
            $wpdb->suppress_errors($previousSuppressErrors);
            $wpdb->last_error = '';
            clean_term_cache($categoryId, 'word-category');
        }

        $this->assertGreaterThan(0, $faultCount);
        $this->assertFalse((bool) ($runtime['source_complete'] ?? true));
        $this->assertTrue((bool) ($runtime['retryable'] ?? false));
        $this->assertSame('source_incomplete', (string) ($runtime['reason_code'] ?? ''));
        $this->assertSame('category_term_read', (string) ($runtime['source_operation'] ?? ''));
        $this->assertSame([], (array) ($runtime['word_ids'] ?? []));
        $this->assertFalse((bool) ($runtime['configured_word_count_is_exact'] ?? true));

        $recovered = ll_tools_wordset_games_get_category_lineup_runtime_config($categoryId, 3);
        $this->assertTrue((bool) ($recovered['source_complete'] ?? false));
        $this->assertSame($fixture['word_ids'], (array) ($recovered['word_ids'] ?? []));
    }

    public function test_lineup_runtime_meta_read_failures_are_retryable_and_not_cached(): void
    {
        global $wpdb;

        $fixture = $this->createLineupFixture('en', null, 3, ['line-up']);
        $categoryId = $this->resolveEffectiveCategoryId(
            (int) $fixture['category_id'],
            (int) $fixture['wordset_id']
        );
        update_term_meta($categoryId, 'll_category_lineup_word_order', $fixture['word_ids']);
        update_term_meta($categoryId, 'll_category_lineup_direction', 'rtl');

        $faults = [
            'll_category_lineup_word_order' => 'saved_order_meta_read',
            'll_category_lineup_direction' => 'direction_meta_read',
        ];
        foreach ($faults as $metaKey => $expectedOperation) {
            $faultCount = 0;
            $failMetaRead = static function ($value, int $objectId, string $requestedMetaKey) use (
                $wpdb,
                $categoryId,
                $metaKey,
                &$faultCount
            ) {
                if ($objectId !== $categoryId || $requestedMetaKey !== $metaKey) {
                    return $value;
                }

                $faultCount++;
                $wpdb->last_error = 'Forced Line-Up metadata read failure.';
                return '';
            };

            add_filter('get_term_metadata', $failMetaRead, 10, 3);
            try {
                $runtime = ll_tools_wordset_games_get_category_lineup_runtime_config($categoryId, 3);
            } finally {
                remove_filter('get_term_metadata', $failMetaRead, 10);
                $wpdb->last_error = '';
            }

            $this->assertGreaterThan(0, $faultCount);
            $this->assertFalse((bool) ($runtime['source_complete'] ?? true));
            $this->assertTrue((bool) ($runtime['retryable'] ?? false));
            $this->assertSame('source_incomplete', (string) ($runtime['reason_code'] ?? ''));
            $this->assertSame($expectedOperation, (string) ($runtime['source_operation'] ?? ''));
            $this->assertSame([], (array) ($runtime['word_ids'] ?? []));
            $this->assertFalse((bool) ($runtime['configured_word_count_is_exact'] ?? true));

            $recovered = ll_tools_wordset_games_get_category_lineup_runtime_config($categoryId, 3);
            $this->assertTrue((bool) ($recovered['source_complete'] ?? false));
            $this->assertSame($fixture['word_ids'], (array) ($recovered['word_ids'] ?? []));
            $this->assertSame('rtl', (string) ($recovered['direction'] ?? ''));
        }
    }

    public function test_lineup_sequence_mutation_rejects_each_incomplete_stored_config_meta_read(): void
    {
        global $wpdb;

        $fixture = $this->createLineupFixture('en', 'rtl', 3, ['line-up']);
        $wordsetId = (int) $fixture['wordset_id'];
        $categoryId = $this->resolveEffectiveCategoryId((int) $fixture['category_id'], $wordsetId);
        $wordIds = array_values(array_map('intval', (array) $fixture['word_ids']));
        $this->assertCount(3, $wordIds);
        update_term_meta($categoryId, LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY, $wordIds);
        update_term_meta($categoryId, LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY, 'rtl');

        foreach ([
            LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY,
            LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY,
        ] as $metaKey) {
            $faultCount = 0;
            $failMetaRead = static function ($value, int $objectId, string $requestedMetaKey) use (
                $wpdb,
                $categoryId,
                $metaKey,
                &$faultCount
            ) {
                if ($objectId !== $categoryId || $requestedMetaKey !== $metaKey) {
                    return $value;
                }

                $faultCount++;
                $wpdb->last_error = 'Forced stored Line-Up config metadata read failure.';
                return '';
            };

            add_filter('get_term_metadata', $failMetaRead, 10, 3);
            try {
                $storedConfigComplete = true;
                $storedConfig = ll_tools_get_category_lineup_stored_config($categoryId, $storedConfigComplete);
                $mutationResult = ll_tools_apply_category_lineup_sequence_mutation($categoryId, [
                    'mutation' => 'reset',
                    'word_id' => $wordIds[0],
                ]);
            } finally {
                remove_filter('get_term_metadata', $failMetaRead, 10);
                $wpdb->last_error = '';
            }

            $this->assertGreaterThanOrEqual(2, $faultCount);
            $this->assertFalse($storedConfigComplete);
            $this->assertSame(['direction' => 'auto', 'word_ids' => []], $storedConfig);
            $this->assertWPError($mutationResult);
            $this->assertSame(
                'lineup_source',
                ll_tools_get_vocab_lesson_category_settings_error_code($mutationResult)
            );
            $this->assertTrue((bool) ($mutationResult->get_error_data()['retryable'] ?? false));
            $this->assertSame(
                $wordIds,
                array_values(array_map(
                    'intval',
                    (array) get_term_meta($categoryId, LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY, true)
                ))
            );

            $recoveredComplete = false;
            $recovered = ll_tools_get_category_lineup_stored_config($categoryId, $recoveredComplete);
            $this->assertTrue($recoveredComplete);
            $this->assertSame($wordIds, array_values(array_map('intval', (array) ($recovered['word_ids'] ?? []))));
            $this->assertSame('rtl', (string) ($recovered['direction'] ?? ''));
        }
    }

    public function test_lineup_saved_query_failure_discards_partial_sequences_and_fails_catalog_and_ajax_closed(): void
    {
        global $wpdb;

        $fixture = $this->createLineupFixture('en', null, 3, ['line-up']);
        $wordsetId = (int) $fixture['wordset_id'];
        $userId = (int) $fixture['user_id'];
        update_term_meta((int) $fixture['category_id'], 'll_category_lineup_word_order', $fixture['word_ids']);

        $secondCategory = wp_insert_term(
            'Lineup Failure Category ' . wp_generate_password(6, false),
            'word-category'
        );
        $this->assertIsArray($secondCategory);
        $secondCategoryId = (int) $secondCategory['term_id'];
        update_term_meta($secondCategoryId, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($secondCategoryId, 'll_quiz_option_type', 'text_title');
        $secondWordIds = [];
        for ($index = 1; $index <= 3; $index++) {
            $secondWordIds[] = $this->createWordWithGameMedia(
                'Lineup Failure Word ' . $index,
                'Lineup Failure Translation ' . $index,
                $secondCategoryId,
                $wordsetId,
                false,
                []
            );
        }
        $secondCategoryId = $this->resolveEffectiveCategoryId($secondCategoryId, $wordsetId);
        $this->setCategoryEnabledGames($secondCategoryId, ['line-up']);
        foreach ($secondWordIds as $id) {
            $this->seedWordProgressRow($userId, $id, $secondCategoryId, $wordsetId, ['total_coverage' => 1]);
        }
        update_term_meta($secondCategoryId, 'll_category_lineup_word_order', $secondWordIds);

        $faultCount = 0;
        $failSecondCategorySavedQuery = static function (string $query) use (
            $wpdb,
            $secondWordIds,
            &$faultCount
        ): string {
            $containsSecondCategoryCandidate = false;
            foreach ($secondWordIds as $wordId) {
                if (preg_match('/\\b' . preg_quote((string) $wordId, '/') . '\\b/', $query) === 1) {
                    $containsSecondCategoryCandidate = true;
                    break;
                }
            }
            $isSavedLineupQuery = stripos($query, 'select') !== false
                && stripos($query, (string) $wpdb->posts) !== false
                && preg_match("/post_type\\s*=\\s*'words'/i", $query) === 1
                && preg_match("/post_status\\s*=\\s*'publish'/i", $query) === 1
                && preg_match('/ORDER BY\s+FIELD\s*\(/i', $query) === 1
                && preg_match('/LIMIT\s+0\s*,\s*\d+/i', $query) === 1
                && $containsSecondCategoryCandidate;
            if (!$isSavedLineupQuery) {
                return $query;
            }

            $faultCount++;
            return 'SELECT ll_tools_missing_lineup_saved_column FROM ' . $wpdb->posts;
        };

        wp_set_current_user($userId);
        $previousSuppressErrors = $wpdb->suppress_errors(true);
        add_filter('query', $failSecondCategorySavedQuery);
        try {
            $pool = ll_tools_wordset_games_build_lineup_pool($wordsetId, $userId);
            $catalog = ll_tools_wordset_games_build_catalog($wordsetId, $userId, false);
            $launch = ll_tools_wordset_games_build_launch_entry('line-up', $wordsetId, $userId);

            $nonce = wp_create_nonce('ll_user_study');
            $_POST = [
                'nonce' => $nonce,
                'wordset_id' => $wordsetId,
            ];
            $_REQUEST = $_POST;
            $bootstrapResponse = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_bootstrap_ajax();
            });

            $_POST = [
                'nonce' => $nonce,
                'wordset_id' => $wordsetId,
                'game_slug' => 'line-up',
            ];
            $_REQUEST = $_POST;
            $launchResponse = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_launch_ajax();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
            remove_filter('query', $failSecondCategorySavedQuery);
            $wpdb->suppress_errors($previousSuppressErrors);
            $wpdb->last_error = '';
        }

        $this->assertGreaterThan(0, $faultCount);
        $this->assertFalse((bool) ($pool['source_complete'] ?? true));
        $this->assertTrue((bool) ($pool['retryable'] ?? false));
        $this->assertSame('source_incomplete', (string) ($pool['reason_code'] ?? ''));
        $this->assertSame('saved_order_validation', (string) ($pool['source_operation'] ?? ''));
        $this->assertSame(0, (int) ($pool['available_sequence_count'] ?? -1));
        $this->assertFalse((bool) ($pool['available_sequence_count_is_exact'] ?? true));
        $this->assertSame(0, (int) ($pool['invalid_sequence_count'] ?? -1));
        $this->assertSame([], (array) ($pool['sequences'] ?? []));

        $this->assertArrayHasKey('line-up', $catalog);
        $this->assertFalse((bool) ($catalog['line-up']['source_complete'] ?? true));
        $this->assertTrue((bool) ($catalog['line-up']['retryable'] ?? false));
        $this->assertFalse((bool) ($catalog['line-up']['launchable'] ?? true));
        $this->assertSame('source_incomplete', (string) ($catalog['line-up']['reason_code'] ?? ''));
        $this->assertFalse((bool) ($catalog['line-up']['available_sequence_count_is_exact'] ?? true));

        $this->assertIsArray($launch);
        $this->assertFalse((bool) ($launch['source_complete'] ?? true));
        $this->assertTrue((bool) ($launch['retryable'] ?? false));
        $this->assertFalse((bool) ($launch['launchable'] ?? true));
        $this->assertSame('source_incomplete', (string) ($launch['reason_code'] ?? ''));
        $this->assertSame([], (array) ($launch['sequences'] ?? []));

        foreach ([$bootstrapResponse, $launchResponse] as $response) {
            $this->assertFalse((bool) ($response['success'] ?? true));
            $this->assertSame('source_incomplete', (string) ($response['data']['code'] ?? ''));
            $this->assertTrue((bool) ($response['data']['retryable'] ?? false));
            $this->assertGreaterThan(0, (int) ($response['data']['retry_after'] ?? 0));
            $this->assertSame('line-up', (string) ($response['data']['game_slug'] ?? ''));
        }
    }

    public function test_lineup_word_hydration_failure_discards_partial_sequences_and_fails_catalog_and_launch_closed(): void
    {
        global $wpdb;

        $fixture = $this->createLineupFixture('en', null, 3, ['line-up']);
        $wordsetId = (int) $fixture['wordset_id'];
        $userId = (int) $fixture['user_id'];
        $categoryId = $this->resolveEffectiveCategoryId((int) $fixture['category_id'], $wordsetId);
        $this->setCategoryEnabledGames($categoryId, ['line-up']);
        update_term_meta($categoryId, 'll_category_lineup_word_order', $fixture['word_ids']);

        $faultCount = 0;
        $failHydrationQuery = static function (string $query) use ($wpdb, &$faultCount): string {
            $isLineupHydrationQuery = stripos($query, 'select') !== false
                && stripos($query, (string) $wpdb->posts) !== false
                && preg_match("/post_type\\s*=\\s*'words'/i", $query) === 1
                && preg_match("/post_status\\s*=\\s*'publish'/i", $query) === 1
                && preg_match('/ORDER BY\\s+FIELD\\s*\\(/i', $query) === 1
                && preg_match('/LIMIT\\s+0\\s*,\\s*\\d+/i', $query) !== 1;
            if (!$isLineupHydrationQuery) {
                return $query;
            }

            $faultCount++;
            return 'SELECT ll_tools_missing_lineup_hydration_column FROM ' . $wpdb->posts;
        };

        wp_set_current_user($userId);
        $previousSuppressErrors = $wpdb->suppress_errors(true);
        add_filter('query', $failHydrationQuery);
        try {
            $pool = ll_tools_wordset_games_build_lineup_pool($wordsetId, $userId);
            $catalog = ll_tools_wordset_games_build_catalog($wordsetId, $userId, true);
            $launch = ll_tools_wordset_games_build_launch_entry('line-up', $wordsetId, $userId);
        } finally {
            remove_filter('query', $failHydrationQuery);
            $wpdb->suppress_errors($previousSuppressErrors);
            $wpdb->last_error = '';
        }

        $this->assertGreaterThan(0, $faultCount);
        $this->assertFalse((bool) ($pool['source_complete'] ?? true));
        $this->assertTrue((bool) ($pool['retryable'] ?? false));
        $this->assertSame('source_incomplete', (string) ($pool['reason_code'] ?? ''));
        $this->assertSame('sequence_word_hydration', (string) ($pool['source_operation'] ?? ''));
        $this->assertSame(0, (int) ($pool['available_sequence_count'] ?? -1));
        $this->assertSame([], (array) ($pool['sequences'] ?? []));

        $this->assertArrayHasKey('line-up', $catalog);
        $this->assertFalse((bool) ($catalog['line-up']['source_complete'] ?? true));
        $this->assertTrue((bool) ($catalog['line-up']['retryable'] ?? false));
        $this->assertFalse((bool) ($catalog['line-up']['launchable'] ?? true));
        $this->assertSame('sequence_word_hydration', (string) ($catalog['line-up']['source_operation'] ?? ''));

        $this->assertIsArray($launch);
        $this->assertFalse((bool) ($launch['source_complete'] ?? true));
        $this->assertTrue((bool) ($launch['retryable'] ?? false));
        $this->assertFalse((bool) ($launch['launchable'] ?? true));
        $this->assertSame('sequence_word_hydration', (string) ($launch['source_operation'] ?? ''));
        $this->assertSame([], (array) ($launch['sequences'] ?? []));

        $recovered = ll_tools_wordset_games_build_lineup_pool($wordsetId, $userId);
        $this->assertTrue((bool) ($recovered['source_complete'] ?? false));
        $this->assertSame(1, (int) ($recovered['available_sequence_count'] ?? 0));
        $this->assertCount(1, (array) ($recovered['sequences'] ?? []));
    }

    public function test_lineup_large_launch_caps_sequence_and_word_payloads(): void
    {
        $fixture = $this->createLineupFixture('en', null, 8, ['line-up']);
        $wordsetId = (int) $fixture['wordset_id'];
        $userId = (int) $fixture['user_id'];
        $baseCategoryId = $this->resolveEffectiveCategoryId((int) $fixture['category_id'], $wordsetId);
        $this->setCategoryEnabledGames($baseCategoryId, ['line-up']);
        update_term_meta($baseCategoryId, 'll_category_lineup_word_order', $fixture['word_ids']);

        $categoryWords = [$baseCategoryId => $fixture['word_ids']];
        for ($categoryIndex = 2; $categoryIndex <= 6; $categoryIndex++) {
            $term = wp_insert_term(
                'Lineup Bounded Category ' . $categoryIndex . ' ' . wp_generate_password(5, false),
                'word-category'
            );
            $this->assertIsArray($term);
            $categoryId = (int) $term['term_id'];
            update_term_meta($categoryId, 'll_quiz_prompt_type', 'text_title');
            update_term_meta($categoryId, 'll_quiz_option_type', 'text_title');
            $wordIds = [];
            for ($wordIndex = 1; $wordIndex <= 8; $wordIndex++) {
                $wordIds[] = $this->createWordWithGameMedia(
                    'Lineup Bounded ' . $categoryIndex . '-' . $wordIndex,
                    'Lineup Bounded Translation ' . $categoryIndex . '-' . $wordIndex,
                    $categoryId,
                    $wordsetId,
                    false,
                    []
                );
            }
            $effectiveCategoryId = $this->resolveEffectiveCategoryId($categoryId, $wordsetId);
            $this->setCategoryEnabledGames($effectiveCategoryId, ['line-up']);
            foreach ($wordIds as $id) {
                $this->seedWordProgressRow($userId, $id, $effectiveCategoryId, $wordsetId, ['total_coverage' => 1]);
            }
            update_term_meta($effectiveCategoryId, 'll_category_lineup_word_order', $wordIds);
            $categoryWords[$effectiveCategoryId] = $wordIds;
        }

        $sequenceCapFilter = static function (): int {
            return 2;
        };
        $wordCapFilter = static function (): int {
            return 5;
        };
        $wordQueries = [];
        $captureWordQueries = static function (WP_Query $query) use (&$wordQueries): void {
            if ((string) $query->get('post_type') === 'words') {
                $wordQueries[] = $query->query_vars;
            }
        };
        wp_set_current_user($userId);
        add_filter('ll_tools_wordset_games_lineup_launch_sequence_cap', $sequenceCapFilter);
        add_filter('ll_tools_wordset_games_lineup_launch_word_cap', $wordCapFilter);
        add_action('pre_get_posts', $captureWordQueries);
        try {
            $launch = ll_tools_wordset_games_build_launch_entry('line-up', $wordsetId, $userId);
        } finally {
            remove_filter('ll_tools_wordset_games_lineup_launch_sequence_cap', $sequenceCapFilter);
            remove_filter('ll_tools_wordset_games_lineup_launch_word_cap', $wordCapFilter);
            remove_action('pre_get_posts', $captureWordQueries);
        }

        $this->assertIsArray($launch);
        $this->assertSame(6, (int) ($launch['available_sequence_count'] ?? 0));
        $this->assertSame(2, (int) ($launch['launch_sequence_cap'] ?? 0));
        $this->assertSame(2, (int) ($launch['launch_sequence_count'] ?? 0));
        $this->assertCount(2, (array) ($launch['sequences'] ?? []));
        foreach ((array) ($launch['sequences'] ?? []) as $sequence) {
            $this->assertCount(5, (array) ($sequence['words'] ?? []));
            $this->assertTrue((bool) ($sequence['sequence_truncated'] ?? false));
            $this->assertGreaterThanOrEqual(6, (int) ($sequence['configured_word_count'] ?? 0));
            $this->assertSame(
                (int) ($sequence['configured_word_count'] ?? 0),
                (int) ($sequence['configured_word_count_lower_bound'] ?? 0)
            );
            $this->assertFalse((bool) ($sequence['configured_word_count_is_exact'] ?? true));
        }
        $candidateQueries = 0;
        foreach ($wordQueries as $queryVars) {
            $postIds = array_values(array_filter(array_map('intval', (array) ($queryVars['post__in'] ?? []))));
            if (!empty($postIds)) {
                $candidateQueries++;
                $postsPerPage = (int) ($queryVars['posts_per_page'] ?? 0);
                if ($postsPerPage === -1) {
                    $this->assertLessThanOrEqual(5, count($postIds));
                } else {
                    $this->assertGreaterThan(0, $postsPerPage);
                    $this->assertLessThanOrEqual(60, $postsPerPage);
                }
                $this->assertLessThanOrEqual(60, count($postIds));
            }
        }
        $this->assertGreaterThan(0, $candidateQueries);
        $this->assertLessThanOrEqual(8, $candidateQueries);
        $omitted = array_values(array_diff(array_keys($categoryWords), array_column($launch['sequences'], 'category_id')));
        $selected = $omitted[0];
        add_filter('ll_tools_wordset_games_lineup_launch_sequence_cap', $sequenceCapFilter);
        add_filter('ll_tools_wordset_games_lineup_launch_word_cap', $wordCapFilter);
        try {
            $offline = ll_tools_offline_app_build_games_payload($wordsetId, get_term($wordsetId, 'wordset'), [$selected], []);
        } finally {
            remove_filter('ll_tools_wordset_games_lineup_launch_sequence_cap', $sequenceCapFilter);
            remove_filter('ll_tools_wordset_games_lineup_launch_word_cap', $wordCapFilter);
        }
        $lineup = $offline['catalog']['line-up'];
        $this->assertTrue($lineup['launchable']);
        $this->assertSame(1, $lineup['available_sequence_count']);
        $this->assertSame(1, $lineup['launch_word_count']);
        $this->assertSame([$selected], array_column($lineup['sequences'], 'category_id'));
        $this->assertSame(array_slice($categoryWords[$selected], 0, 5), array_column($lineup['sequences'][0]['words'], 'id'));
    }

    public function test_unscramble_launch_uses_text_clues_when_available(): void
    {
        $fixture = $this->createUnscrambleFixture(false, 'Unscramble Clue', 5, ['unscramble']);
        wp_set_current_user((int) $fixture['user_id']);

        $catalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertArrayHasKey('unscramble', $catalog);
        $this->assertIsArray($launch);
        $this->assertTrue((bool) ($launch['launchable'] ?? false));
        $this->assertSame(5, (int) ($launch['available_word_count'] ?? 0));
        $this->assertCount(5, (array) ($launch['words'] ?? []));

        $firstWord = (array) ($launch['words'][0] ?? []);
        $this->assertSame('text', (string) ($firstWord['unscramble_prompt_type'] ?? ''));
        $this->assertNotSame('', (string) ($firstWord['unscramble_prompt_text'] ?? ''));
        $this->assertNotSame(
            (string) ($firstWord['unscramble_answer_text'] ?? ''),
            (string) ($firstWord['unscramble_prompt_text'] ?? '')
        );
        $this->assertSame('rtl', (string) ($firstWord['unscramble_direction'] ?? ''));
        $this->assertGreaterThanOrEqual(3, (int) ($firstWord['unscramble_movable_unit_count'] ?? 0));
        $this->assertNotEmpty((array) ($firstWord['unscramble_units'] ?? []));
    }

    public function test_unscramble_answer_uses_learning_language_even_when_titles_are_translation_facing(): void
    {
        $previousTitleRole = get_option('ll_word_title_language_role', null);
        update_option('ll_word_title_language_role', 'translation');

        try {
            $fixture = $this->createUnscrambleFixture(false, 'Turkish', 5, ['unscramble']);
            update_term_meta(
                (int) $fixture['wordset_id'],
                defined('LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY') ? LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY : 'll_wordset_word_title_language_role',
                'translation'
            );
            foreach ((array) $fixture['word_ids'] as $index => $wordId) {
                wp_update_post([
                    'ID' => (int) $wordId,
                    'post_title' => 'Turkish ' . ($index + 1),
                ]);
                update_post_meta((int) $wordId, 'word_translation', 'zazaki' . ($index + 1));
                update_post_meta((int) $wordId, 'word_english_meaning', 'Turkish ' . ($index + 1));
            }
            wp_set_current_user((int) $fixture['user_id']);

            $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

            $this->assertIsArray($launch);
            $this->assertTrue((bool) ($launch['launchable'] ?? false));

            $firstWord = (array) ($launch['words'][0] ?? []);
            $wordId = (int) ($firstWord['id'] ?? 0);
            $this->assertGreaterThan(0, $wordId);
            $this->assertSame(
                (string) get_post_meta($wordId, 'word_translation', true),
                (string) ($firstWord['unscramble_answer_text'] ?? '')
            );
            $this->assertSame(
                (string) get_post_field('post_title', $wordId),
                (string) ($firstWord['unscramble_prompt_text'] ?? '')
            );
        } finally {
            if ($previousTitleRole === null) {
                delete_option('ll_word_title_language_role');
            } else {
                update_option('ll_word_title_language_role', $previousTitleRole);
            }
        }
    }

    public function test_unscramble_prefers_image_clues_when_word_images_exist(): void
    {
        $fixture = $this->createUnscrambleFixture(true, 'Picture Clue', 5, ['unscramble']);
        wp_set_current_user((int) $fixture['user_id']);

        $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertIsArray($launch);
        $this->assertTrue((bool) ($launch['launchable'] ?? false));

        $firstWord = (array) ($launch['words'][0] ?? []);
        $this->assertSame('image', (string) ($firstWord['unscramble_prompt_type'] ?? ''));
        $this->assertNotSame('', (string) ($firstWord['unscramble_prompt_image'] ?? ''));
    }

    public function test_unscramble_removes_punctuation_from_target_text(): void
    {
        $fixture = $this->createUnscrambleFixture(false, 'Prompt', 5, ['unscramble']);
        foreach ((array) $fixture['word_ids'] as $index => $wordId) {
            wp_update_post([
                'ID' => (int) $wordId,
                'post_title' => 'keq-piş ' . ($index + 1) . '!',
            ]);
        }

        wp_set_current_user((int) $fixture['user_id']);

        $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertIsArray($launch);
        $this->assertTrue((bool) ($launch['launchable'] ?? false));

        $firstWord = (array) ($launch['words'][0] ?? []);
        $this->assertStringNotContainsString('-', (string) ($firstWord['unscramble_answer_text'] ?? ''));
        $this->assertStringNotContainsString('!', (string) ($firstWord['unscramble_answer_text'] ?? ''));

        $unitText = implode('', array_map(static function ($unit): string {
            return is_array($unit) ? (string) ($unit['text'] ?? '') : '';
        }, (array) ($firstWord['unscramble_units'] ?? [])));
        $this->assertStringNotContainsString('-', $unitText);
        $this->assertStringNotContainsString('!', $unitText);
    }

    public function test_unscramble_includes_preferred_word_audio_url_when_available(): void
    {
        $fixture = $this->createUnscrambleFixture(false, 'Prompt', 5, ['unscramble']);
        $this->ensureRecordingTypeTerm('isolation');

        foreach ((array) $fixture['word_ids'] as $index => $wordId) {
            $audioPostId = self::factory()->post->create([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => (int) $wordId,
                'post_title' => 'Unscramble Audio ' . ($index + 1),
            ]);
            update_post_meta($audioPostId, 'audio_file_path', '/wp-content/uploads/unscramble-audio-' . ($index + 1) . '.mp3');
            update_post_meta($audioPostId, 'recording_text', 'Unscramble Audio ' . ($index + 1));
            wp_set_post_terms($audioPostId, ['isolation'], 'recording_type', false);
        }

        wp_set_current_user((int) $fixture['user_id']);

        $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertIsArray($launch);
        $this->assertTrue((bool) ($launch['launchable'] ?? false));

        $firstWord = (array) ($launch['words'][0] ?? []);
        $this->assertNotSame('', (string) ($firstWord['speaking_best_correct_audio_url'] ?? ''));
    }

    public function test_unscramble_stays_hidden_when_all_words_are_too_short_to_scramble(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Unscramble Short Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Hayvanlar 1', 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        update_term_meta($wordsetId, 'll_language', 'he');
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($categoryId, 'll_quiz_option_type', 'text_title');
        $this->setCategoryEnabledGames($categoryId, ['unscramble']);

        foreach (['א', 'ב', 'ג', 'ד', 'ה'] as $index => $title) {
            $wordId = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => $title,
            ]);
            wp_set_post_terms($wordId, [$categoryId], 'word-category', false);
            wp_set_post_terms($wordId, [$wordsetId], 'wordset', false);
            update_post_meta($wordId, 'word_translation', $title);
            set_post_thumbnail($wordId, $this->createImageAttachment('unscramble-short-' . ($index + 1) . '.jpg'));
        }

        $fixture = [
            'user_id' => $userId,
            'wordset_id' => $wordsetId,
        ];
        wp_set_current_user((int) $fixture['user_id']);

        $catalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertArrayNotHasKey('unscramble', $catalog);
        $this->assertNull($launch);
    }

    public function test_unscramble_excludes_words_that_are_too_wide_for_a_single_row(): void
    {
        $fixture = $this->createUnscrambleFixture(false, 'Fit Width', 5, ['unscramble']);
        $letters = array_fill(0, intdiv(ll_tools_wordset_games_unscramble_max_unit_count(), 2) + 1, 'A');
        $tooWideWordId = $this->createWordWithGameMedia(
            implode(' ', $letters),
            'Very wide clue',
            (int) $fixture['category_id'],
            (int) $fixture['wordset_id'],
            false,
            []
        );

        wp_set_current_user((int) $fixture['user_id']);

        $catalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertArrayHasKey('unscramble', $catalog);
        $this->assertIsArray($launch);
        $this->assertTrue((bool) ($launch['launchable'] ?? false));
        $this->assertSame(5, (int) ($launch['available_word_count'] ?? 0));

        $launchWordIds = array_values(array_filter(array_map(static function ($word): int {
            return is_array($word) ? (int) ($word['id'] ?? 0) : 0;
        }, (array) ($launch['words'] ?? []))));

        $this->assertNotContains($tooWideWordId, $launchWordIds);
    }

    public function test_unscramble_hides_game_when_target_language_text_is_missing(): void
    {
        $previousTitleRole = get_option('ll_word_title_language_role', null);
        update_option('ll_word_title_language_role', 'translation');

        try {
            $fixture = $this->createUnscrambleFixture(false, 'Turkish Missing', 5, ['unscramble']);
            update_term_meta(
                (int) $fixture['wordset_id'],
                defined('LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY') ? LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY : 'll_wordset_word_title_language_role',
                'translation'
            );

            foreach ((array) $fixture['word_ids'] as $index => $wordId) {
                wp_update_post([
                    'ID' => (int) $wordId,
                    'post_title' => 'Turkish Missing ' . ($index + 1),
                ]);
                delete_post_meta((int) $wordId, 'word_translation');
                update_post_meta((int) $wordId, 'word_english_meaning', 'Turkish Missing ' . ($index + 1));
            }

            wp_set_current_user((int) $fixture['user_id']);

            $catalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
            $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

            $this->assertArrayNotHasKey('unscramble', $catalog);
            $this->assertNull($launch);
        } finally {
            if ($previousTitleRole === null) {
                delete_option('ll_word_title_language_role');
            } else {
                update_option('ll_word_title_language_role', $previousTitleRole);
            }
        }
    }

    public function test_unscramble_is_hidden_when_lesson_pages_hide_non_text_category_word_text(): void
    {
        $fixture = $this->createUnscrambleFixture(false, 'Hidden Lesson', 5, ['unscramble']);
        update_term_meta((int) $fixture['wordset_id'], 'll_wordset_hide_lesson_text_for_non_text_quiz', 1);
        update_term_meta((int) $fixture['category_id'], 'll_quiz_prompt_type', 'audio');
        update_term_meta((int) $fixture['category_id'], 'll_quiz_option_type', 'image');

        wp_set_current_user((int) $fixture['user_id']);

        $this->assertTrue(
            ll_tools_should_hide_lesson_grid_text((int) $fixture['category_id'], (int) $fixture['wordset_id'])
        );
        $this->assertSame(
            [],
            ll_tools_wordset_games_visible_category_ids((int) $fixture['wordset_id'], (int) $fixture['user_id'], 'unscramble')
        );

        $catalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertArrayNotHasKey('unscramble', $catalog);
        $this->assertNull($launch);
    }

    public function test_unscramble_shows_locked_card_when_fewer_than_minimum_words_are_ready(): void
    {
        $fixture = $this->createUnscrambleFixture(false, 'Few Clue', 3, ['unscramble']);
        wp_set_current_user((int) $fixture['user_id']);

        $catalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
        $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);

        $this->assertArrayHasKey('unscramble', $catalog);
        $this->assertFalse((bool) ($catalog['unscramble']['launchable'] ?? true));
        $this->assertSame('not_enough_words', (string) ($catalog['unscramble']['reason_code'] ?? ''));
        $this->assertIsArray($launch);
        $this->assertFalse((bool) ($launch['launchable'] ?? true));
        $this->assertSame(3, (int) ($launch['available_word_count'] ?? 0));
    }

    public function test_unscramble_launch_caps_words_before_attaching_progress_payload(): void
    {
        $fixture = $this->createUnscrambleFixture(false, 'Cap Clue', 10, ['unscramble']);
        foreach ((array) $fixture['word_ids'] as $wordId) {
            $this->seedWordProgressRow((int) $fixture['user_id'], (int) $wordId, (int) $fixture['category_id'], (int) $fixture['wordset_id'], [
                'total_coverage' => 3,
                'coverage_practice' => 3,
                'correct_clean' => 1,
                'incorrect' => 1,
                'stage' => 1,
            ]);
        }
        $capFilter = static function (): int {
            return 5;
        };

        add_filter('ll_tools_wordset_games_unscramble_launch_word_cap', $capFilter);
        try {
            $launch = ll_tools_wordset_games_build_launch_entry('unscramble', (int) $fixture['wordset_id'], (int) $fixture['user_id']);
        } finally {
            remove_filter('ll_tools_wordset_games_unscramble_launch_word_cap', $capFilter);
        }

        $this->assertIsArray($launch);
        $this->assertSame(10, (int) ($launch['available_word_count'] ?? 0));
        $this->assertSame(5, (int) ($launch['launch_word_cap'] ?? 0));
        $this->assertSame(5, (int) ($launch['launch_word_count'] ?? 0));
        $this->assertCount(5, (array) ($launch['words'] ?? []));
        foreach ((array) ($launch['words'] ?? []) as $wordRow) {
            $this->assertIsArray($wordRow);
            $this->assertSame('studied', (string) ($wordRow['progress_status'] ?? ''));
            $this->assertSame(3, (int) ($wordRow['practice_exposure_count'] ?? 0));
            $this->assertSame(3, (int) ($wordRow['progress_total_coverage'] ?? 0));
        }
    }

    public function test_unscramble_large_launch_hydrates_only_bounded_candidates(): void
    {
        $fixture = $this->createUnscrambleFixture(false, 'Bounded Clue', 80, ['unscramble']);
        wp_set_current_user((int) $fixture['user_id']);
        // These recent words sit on the first candidate page, and the remaining pages still count.
        foreach (array_slice($fixture['word_ids'], -16) as $id) {
            wp_update_post(['ID' => $id, 'post_title' => 'X']);
        }
        $capFilter = static function (): int {
            return 5;
        };
        $wordQueries = [];
        $captureWordQueries = static function (WP_Query $query) use (&$wordQueries): void {
            if ((string) $query->get('post_type') === 'words') {
                $wordQueries[] = $query->query_vars;
            }
        };

        add_filter('ll_tools_wordset_games_unscramble_launch_word_cap', $capFilter);
        add_action('pre_get_posts', $captureWordQueries);
        try {
            $launch = ll_tools_wordset_games_build_launch_entry(
                'unscramble',
                (int) $fixture['wordset_id'],
                (int) $fixture['user_id']
            );
        } finally {
            remove_filter('ll_tools_wordset_games_unscramble_launch_word_cap', $capFilter);
            remove_action('pre_get_posts', $captureWordQueries);
        }

        $this->assertIsArray($launch);
        $this->assertSame(64, (int) ($launch['available_word_count'] ?? 0));
        $this->assertSame(64, ll_tools_wordset_games_build_unscramble_deferred_count_pool(
            $fixture['wordset_id'], $fixture['user_id']
        )['available_word_count']);
        $this->assertSame(5, (int) ($launch['launch_word_count'] ?? 0));
        $this->assertCount(5, (array) ($launch['words'] ?? []));

        $candidateCap = ll_tools_wordset_games_unscramble_candidate_word_cap(5);
        $this->assertSame(15, $candidateCap);
        $this->assertNotEmpty($wordQueries);
        foreach ($wordQueries as $queryVars) {
            $postIds = array_values(array_filter(array_map('intval', (array) ($queryVars['post__in'] ?? []))));
            if ((int) ($queryVars['posts_per_page'] ?? 0) === -1) {
                $this->assertNotEmpty($postIds, 'Unbounded Unscramble hydration must remain candidate-scoped.');
            }
            if (!empty($postIds)) {
                $this->assertLessThanOrEqual($candidateCap, count($postIds));
            }
        }
    }

    public function test_picture_and_unscramble_catalogs_count_both_progress_groups_and_fill_studied_first(): void
    {
        $fixture = $this->createUnscrambleFixture(true, 'Animal', 16, ['space-shooter', 'bubble-pop', 'unscramble']);
        $ws = $fixture['wordset_id'];
        delete_term_meta($ws, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        $uid = $fixture['user_id'];
        $cid = $fixture['category_id'];
        wp_set_current_user($uid);
        $expected = [];
        foreach ($fixture['word_ids'] as $i => $word_id) {
            $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word_id]);
            update_post_meta($audio, 'audio_file_path', '/wp-content/uploads/goal-animal-' . $i . '.mp3');
            wp_set_post_terms($audio, ['isolation'], 'recording_type');
            if ($i < 15) {
                $this->seedWordProgressRow($uid, $word_id, $cid, $ws, $i < 6
                    ? ['total_coverage' => 3, 'correct_clean' => 1, 'incorrect' => 1, 'stage' => 1]
                    : ['total_coverage' => 6, 'coverage_practice' => 6, 'correct_clean' => 4, 'stage' => 6]);
                $expected[] = $word_id;
            }
        }
        $full = ll_tools_wordset_games_build_catalog($ws, $uid, true);
        $deferred = ll_tools_wordset_games_build_catalog($ws, $uid, false);
        foreach (['space-shooter', 'bubble-pop', 'frog-pond', 'unscramble'] as $slug) {
            $entry = ll_tools_wordset_games_build_launch_entry($slug, $ws, $uid);
            $this->assertSame($slug, $entry['slug']);
            foreach ([$full[$slug], $entry] as $pool) {
                $this->assertSame(15, $pool['available_word_count'], $slug);
                $this->assertEqualsCanonicalizing($expected, array_column($pool['words'], 'id'), $slug);
                $this->assertSame(array_merge(array_fill(0, 6, 'studied'), array_fill(0, 9, 'mastered')), array_column($pool['words'], 'progress_status'), $slug);
            }
            $this->assertSame(15, $deferred[$slug]['available_word_count'], $slug);
            $this->assertSame([], $deferred[$slug]['words']);
        }

        // The export includes the selected lesson in full, independently of this exporter's account or launch cap.
        ll_tools_save_user_study_goals(['ignored_category_ids' => [$cid]], $uid);
        $online = ll_tools_wordset_games_build_catalog($ws, $uid, false);
        $this->assertSame(0, $online['space-shooter']['available_word_count']);
        $this->assertArrayNotHasKey('unscramble', $online);
        $cap = static fn(): int => 5;
        $slugs = ['space-shooter', 'bubble-pop', 'unscramble'];
        foreach ($slugs as $slug) {
            add_filter('ll_tools_wordset_games_' . str_replace('-', '_', $slug) . '_launch_word_cap', $cap);
        }
        try {
            $effective_cid = $this->resolveEffectiveCategoryId($cid, $ws);
            $export = ll_tools_wordset_games_build_catalog($ws, $uid, true, [$effective_cid]);
            foreach ($slugs as $slug) {
                $this->assertSame(16, $export[$slug]['launch_word_count']);
                $this->assertEqualsCanonicalizing($fixture['word_ids'], array_column($export[$slug]['words'], 'id'));
                $this->assertSame(['new'], array_values(array_unique(array_column($export[$slug]['words'], 'progress_status'))));
            }
        } finally {
            foreach ($slugs as $slug) {
                remove_filter('ll_tools_wordset_games_' . str_replace('-', '_', $slug) . '_launch_word_cap', $cap);
            }
        }

        // A returning learner with progress solely outside this game's lessons cannot draw from its starter.
        $other_uid = self::factory()->user->create(['role' => 'subscriber']);
        $other = wp_insert_term('Other study', 'word-category');
        $other_cid = (int) $other['term_id'];
        $unplayable = $this->createWordWithGameMedia('Other', 'Other clue', $other_cid, $ws, false, []);
        $this->seedWordProgressRow($other_uid, $unplayable, $other_cid, $ws, ['total_coverage' => 1]);
        wp_set_current_user($other_uid);
        foreach ([true, false] as $payload) {
            $catalog = ll_tools_wordset_games_build_catalog($ws, $other_uid, $payload);
            $this->assertSame(0, $catalog['space-shooter']['available_word_count']);
            $this->assertSame(0, $catalog['bubble-pop']['available_word_count']);
            $this->assertArrayNotHasKey('unscramble', $catalog);
        }
    }

    public function test_browser_speaking_bootstrap_returns_ordinary_cards_without_reading_native_speech_configuration(): void
    {
        $f = $this->createSpeakingGamesFixture(6);
        $ws = (int) $f['wordset_id'];
        $uid = (int) $f['user_id'];
        wp_set_current_user($uid);
        $this->setCategoryEnabledGames($this->resolveEffectiveCategoryId((int) $f['category_id'], $ws), ['space-shooter', 'speaking-practice', 'speaking-stack']);
        $native = ll_tools_wordset_games_build_catalog($ws, $uid, false);
        $this->assertArrayNotHasKey('speaking-practice', $native);
        $this->assertSame(6, $native['speaking-stack']['available_word_count']);
        $this->assertSame(6, $native['space-shooter']['available_word_count']);
        $speech_reads = 0;
        $capture = static function ($value, $id, $key) use ($ws, &$speech_reads) {
            if ((int) $id === $ws && $key === LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY) {
                ++$speech_reads;
            }
            return $value;
        };
        add_filter('get_term_metadata', $capture, 10, 3);
        $_REQUEST = $_POST = ['nonce' => wp_create_nonce('ll_user_study'), 'wordset_id' => $ws, 'browser_speaking_only' => '1'];
        try {
            $response = $this->runJsonEndpoint(static function (): void { ll_tools_wordset_games_bootstrap_ajax(); });
        } finally {
            remove_filter('get_term_metadata', $capture, 10);
            $_REQUEST = $_POST = [];
        }
        $this->assertTrue($response['success']);
        $this->assertSame($native['space-shooter'], $response['data']['games']['space-shooter']);
        $this->assertSame([], $response['data']['speaking_hidden_notice']);
        $this->assertArrayNotHasKey('speaking-practice', $response['data']['games']);
        $this->assertArrayNotHasKey('speaking-stack', $response['data']['games']);
        $this->assertSame(0, $speech_reads);
    }

    public function test_public_catalog_ajax_launches_starter_games_and_keeps_private_wordsets_and_hosted_speech_restricted(): void
    {
        $fixture = $this->createUnscrambleFixture(true, 'Guest animal', 5, ['bubble-pop', 'unscramble']);
        foreach ($fixture['word_ids'] as $id) {
            $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $id]);
            update_post_meta($audio, 'audio_file_path', '/wp-content/uploads/guest-animal-' . $id . '.mp3');
            wp_set_post_terms($audio, ['isolation'], 'recording_type');
        }
        $ws = $fixture['wordset_id'];
        delete_term_meta($ws, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        wp_set_current_user(0);
        $nonce = wp_create_nonce('ll_wordset_guest_games_' . $ws);
        $request = function (string $slug = '') use ($ws, $nonce): array {
            $action = 'll_wordset_games_' . ($slug === '' ? 'bootstrap' : 'launch');
            $this->assertNotFalse(has_action('wp_ajax_nopriv_' . $action));
            $_REQUEST = $_POST = ['wordset_id' => $ws, 'nonce' => $nonce, 'game_slug' => $slug];
            try {
                return $this->runJsonEndpoint(static function () use ($action): void {
                    do_action('wp_ajax_nopriv_' . $action);
                });
            } finally {
                $_REQUEST = $_POST = [];
            }
        };
        $catalog = $request();
        $this->assertTrue($catalog['success']);
        $this->assertSame(5, $catalog['data']['games']['unscramble']['available_word_count']);
        $this->assertArrayNotHasKey('speaking-stack', $catalog['data']['games']);
        $game = $request('unscramble');
        $this->assertTrue($game['success']);
        $this->assertEqualsCanonicalizing($fixture['word_ids'], array_column($game['data']['game']['words'], 'id'));
        $frog = $catalog['data']['games']['frog-pond'];
        $this->assertTrue($frog['payload_deferred']);
        $this->assertSame([], $frog['words']);
        $this->assertTrue($frog['launchable']);
        $launch = $request('frog-pond');
        $this->assertTrue($launch['success']);
        $this->assertSame('frog-pond', $launch['data']['game']['slug']);
        $this->assertEqualsCanonicalizing($fixture['word_ids'], array_column($launch['data']['game']['words'], 'id'));
        $this->assertArrayNotHasKey('frog-pond', ll_tools_wordset_games_build_catalog($ws, 0, true, [$fixture['category_id']]));
        $this->assertFalse($request('dragon-hatchery')['success']);
        $category = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $category);
        $dragon = $request()['data']['games']['dragon-hatchery'];
        $this->assertTrue($dragon['launchable']);
        $this->assertTrue($dragon['payload_deferred']);
        $this->assertSame([], $dragon['words']);
        $this->assertEqualsCanonicalizing($fixture['word_ids'], array_column($request('dragon-hatchery')['data']['game']['words'], 'id'));
        $this->assertArrayNotHasKey('dragon-hatchery', ll_tools_wordset_games_build_catalog($ws, 0, true, [$category]));
        $this->assertFalse($request('hungry-monsters')['success']);
        $this->assertFalse($request('speaking-practice')['success']);
        $this->assertFalse($request('speaking-stack')['success']);
        update_term_meta($ws, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $this->assertFalse($request()['success']);
        $this->assertFalse($request('unscramble')['success']);
        $this->assertFalse($request('frog-pond')['success']);
        $this->assertFalse($request('dragon-hatchery')['success']);
    }

    public function test_game_launch_priorities_survive_caps_and_only_scored_answers_retire_daily_targets(): void
    {
        $fixture = $this->createGamesFixture(12);
        $uid = $fixture['user_id'];
        $ws = $fixture['wordset_id'];
        $cid = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        wp_set_current_user($uid);
        ll_tools_set_category_wordset_owner($cid, $ws);
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $cid);
        [$star, $due, $working] = $fixture['eligible_word_ids'];
        $mastery = ['total_coverage' => 6, 'coverage_practice' => 6, 'correct_clean' => 4, 'stage' => 6];
        $this->seedWordProgressRow($uid, $star, $cid, $ws, $mastery);
        $this->seedWordProgressRow($uid, $due, $cid, $ws, $mastery + ['last_seen_at' => gmdate('Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS)]);
        update_user_meta($uid, LL_TOOLS_USER_STARRED_META, [$star, $fixture['missing_image_word_id']]);
        $cap = static fn(): int => 5;
        $filters = ['ll_tools_wordset_games_space_shooter_launch_word_cap', 'll_tools_wordset_games_bubble_pop_launch_word_cap'];
        foreach ($filters as $filter) { add_filter($filter, $cap); }
        try {
            foreach (['space-shooter', 'bubble-pop', 'frog-pond', 'dragon-hatchery'] as $slug) {
                $words = ll_tools_wordset_games_build_launch_entry($slug, $ws, $uid)['words'];
                $this->assertCount(5, $words, $slug);
                $this->assertEqualsCanonicalizing([$star, $due], array_slice(array_column($words, 'id'), 0, 2), $slug);
                $this->assertGreaterThan($words[2]['game_priority'], $words[0]['game_priority']);
                $this->assertNotContains($fixture['missing_image_word_id'], array_column($words, 'id'));
            }
            $this->assertFalse(ll_tools_wordset_level_daily_has_board($uid, $ws, time()));
            $day = ll_tools_wordset_level_day_start(time());
            $board = ['items' => [
                'due' => ['ids' => [$due], 'target' => 1],
                'starred' => ['ids' => [$star, $due], 'target' => 2],
                'working' => ['ids' => [$working], 'target' => 1],
            ]];
            update_user_meta($uid, LL_TOOLS_USER_STARRED_META, [$star, $due]);
            update_user_meta($uid, ll_tools_wordset_level_daily_meta_key(), ['day' => $day->format('Y-m-d'), 'goals' => [$ws => $board]]);
            $launch = static fn() => array_column(ll_tools_wordset_games_build_launch_entry('dragon-hatchery', $ws, $uid)['words'], 'id');
            $this->assertSame([$due, $star, $working], array_slice($launch(), 0, 3));
            $answer = static fn($correct) => ll_tools_process_progress_events_batch($uid, [[
                'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'mode' => 'practice',
                'word_id' => $due, 'category_id' => $cid, 'wordset_id' => $ws, 'is_correct' => $correct,
                'had_wrong_before' => $correct, 'payload' => ['game_slug' => 'dragon-hatchery', 'event_source' => 'dragon_hatchery'],
            ]])['processed'];
            $this->assertSame(1, $answer(false));
            $this->assertSame($due, $launch()[0], 'A miss must not clear a frozen review target.');
            $this->assertSame(1, $answer(true));
            $this->assertNotContains($due, $launch());
            $study = ll_tools_wordset_level_daily_study($uid, $ws, $day);
            $eligible = array_fill_keys([$star, $due, $working], ['category_id' => $cid, 'due' => false]);
            $result = ll_tools_wordset_level_daily_result($ws, $day->format('Y-m-d'), $board, $eligible, [],
                [$star => true, $due => true], $study['outcomes'], [], $study['studied']);
            $this->assertSame(['due' => 1, 'working' => 0, 'starred' => 1], array_column($result['goals'], 'done', 'reason'));
        } finally {
            foreach ($filters as $filter) { remove_filter($filter, $cap); }
        }
    }

    public function test_picture_game_opt_in_works_on_legacy_lessons_with_no_other_games_and_respects_exclusions(): void
    {
        $fixture = $this->createUnscrambleFixture(true, 'Animals', 6);
        $ws = $fixture['wordset_id'];
        delete_term_meta($ws, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        $category = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        $uid = $fixture['user_id'];
        $key = 'll_tools_picture_games_starter_category_id';
        delete_term_meta($fixture['category_id'], LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY);
        wp_update_term($category, 'word-category', ['name' => 'Animals']);
        delete_term_meta($category, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY);
        foreach ($fixture['word_ids'] as $id) {
            $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $id]);
            update_post_meta($audio, 'audio_file_path', '/wp-content/uploads/animal-' . $id . '.mp3');
            wp_set_post_terms($audio, ['isolation'], 'recording_type');
        }
        $other = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($other, $key, $category);
        $this->assertNull(ll_tools_wordset_games_build_launch_entry('dragon-hatchery', $other, $uid));
        update_term_meta($ws, $key, $category);
        $this->seedWordProgressRow($uid, $fixture['word_ids'][0], $category, $ws, ['total_coverage' => 1]);
        foreach ([0, $uid] as $user) {
            wp_set_current_user($user);
            $catalog = ll_tools_wordset_games_build_catalog($ws, $user, false);
            $this->assertFalse($catalog['bubble-pop']['launchable']);
            foreach (['frog-pond', 'dragon-hatchery'] as $game) {
                $this->assertTrue($catalog[$game]['launchable']);
                $this->assertSame(6, $catalog[$game]['available_word_count']);
                $this->assertEqualsCanonicalizing($fixture['word_ids'], array_column(ll_tools_wordset_games_build_launch_entry($game, $ws, $user)['words'], 'id'));
            }
        }
        $another = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Another lesson']);
        ll_tools_set_category_wordset_owner($another, $ws);
        $this->setCategoryEnabledGames($another, ['bubble-pop']);
        $outside = $this->createWordWithGameMedia('Star', 'Star', $another, $ws, true, ['isolation' => 'Star']);
        $this->seedWordProgressRow($uid, $outside, $another, $ws, ['total_coverage' => 1]);
        update_user_meta($uid, LL_TOOLS_USER_STARRED_META, [$outside]);
        foreach (['frog-pond', 'dragon-hatchery'] as $game) {
            $this->assertSame(7, ll_tools_wordset_games_build_catalog($ws, $uid, false)[$game]['available_word_count']);
            $deck = ll_tools_wordset_games_build_launch_entry($game, $ws, $uid)['words'];
            $this->assertCount(7, $deck);
            $this->assertSame($outside, $deck[0]['id']);
        }
        $this->setCategoryEnabledGames($another, []);
        foreach (array_slice($fixture['word_ids'], 1, 4) as $id) {
            $this->seedWordProgressRow($uid, $id, $category, $ws, ['total_coverage' => 1]);
        }
        $this->assertCount(5, ll_tools_wordset_games_build_launch_entry('dragon-hatchery', $ws, $uid)['words']);
        $this->setCategoryEnabledGames($category, []);
        foreach (['frog-pond', 'dragon-hatchery'] as $game) {
            $this->assertFalse(ll_tools_wordset_games_build_launch_entry($game, $ws, $uid)['launchable']);
        }
    }

    public function test_unscramble_casing_follows_the_target_language_even_when_titles_are_translations(): void
    {
        $wordsetId = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY, 'translation');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_TRANSLATION_LANGUAGE_META_KEY, 'tr');
        foreach (['English' => 'en', 'Türkçe' => 'tr', 'Zazaki' => 'tr', 'diq' => 'tr', 'kiu' => 'tr'] as $target => $locale) {
            update_term_meta($wordsetId, 'll_language', $target);
            $config = ll_tools_get_wordset_games_frontend_config($wordsetId);
            $this->assertSame($locale, $config['unscramble']['casingLocale'], $target);
        }
        $this->assertSame('', ll_tools_get_wordset_games_frontend_config()['unscramble']['casingLocale']);
    }

    public function test_large_image_wordsets_keep_four_bubbles_and_use_three_space_shooter_cards(): void
    {
        $wordset = wp_insert_term('Games Large Images ' . wp_generate_password(6, false), 'wordset');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);

        $wordsetId = (int) $wordset['term_id'];

        $defaultConfig = ll_tools_get_wordset_games_frontend_config($wordsetId);
        $this->assertSame(4, (int) ($defaultConfig['spaceShooter']['cardCount'] ?? 0));
        $this->assertSame(4, (int) ($defaultConfig['bubblePop']['cardCount'] ?? 0));

        update_term_meta($wordsetId, LL_TOOLS_WORDSET_GAMES_IMAGE_SIZE_META_KEY, 'large');

        $largeConfig = ll_tools_get_wordset_games_frontend_config($wordsetId);
        $this->assertSame('large', ll_tools_get_wordset_games_image_size($wordsetId));
        $this->assertSame(3, ll_tools_wordset_get_image_game_card_count($wordsetId));
        $this->assertSame(3, (int) ($largeConfig['spaceShooter']['cardCount'] ?? 0));
        $this->assertSame(4, (int) ($largeConfig['bubblePop']['cardCount'] ?? 0));
    }

    public function test_games_bootstrap_ajax_checks_the_guest_nonce_and_signed_in_study_permission(): void
    {
        $fixture = $this->createGamesFixture(5);
        $nonce = wp_create_nonce('ll_user_study');

        wp_set_current_user(0);
        $_POST = [
            'nonce' => $nonce,
            'wordset_id' => (int) $fixture['wordset_id'],
        ];
        $_REQUEST = $_POST;

        try {
            $loggedOut = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_bootstrap_ajax();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertFalse((bool) ($loggedOut['success'] ?? true));
        $this->assertSame('You do not have permission.', (string) ($loggedOut['data']['message'] ?? ''));

        wp_set_current_user((int) $fixture['user_id']);
        $loggedInNonce = wp_create_nonce('ll_user_study');
        $denyAccess = static function (): bool {
            return false;
        };
        add_filter('ll_tools_allow_basic_user_study_access', $denyAccess);

        $_POST = [
            'nonce' => $loggedInNonce,
            'wordset_id' => (int) $fixture['wordset_id'],
        ];
        $_REQUEST = $_POST;

        try {
            $forbidden = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_bootstrap_ajax();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
            remove_filter('ll_tools_allow_basic_user_study_access', $denyAccess);
        }

        $this->assertFalse((bool) ($forbidden['success'] ?? true));
        $this->assertSame('You do not have permission.', (string) ($forbidden['data']['message'] ?? ''));

        $_POST = [
            'nonce' => $loggedInNonce,
            'wordset_id' => (int) $fixture['wordset_id'],
        ];
        $_REQUEST = $_POST;

        $capFilter = static function (): int {
            return 5;
        };
        add_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $capFilter);

        try {
            $allowed = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_bootstrap_ajax();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
            remove_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $capFilter);
        }

        $this->assertTrue((bool) ($allowed['success'] ?? false));
        $this->assertSame((int) $fixture['wordset_id'], (int) ($allowed['data']['wordset_id'] ?? 0));
        $this->assertIsArray($allowed['data']['games']['space-shooter'] ?? null);
        $this->assertSame(6, (int) ($allowed['data']['games']['space-shooter']['available_word_count'] ?? 0));
        $this->assertSame(5, (int) ($allowed['data']['games']['space-shooter']['launch_word_cap'] ?? 0));
        $this->assertSame(5, (int) ($allowed['data']['games']['space-shooter']['launch_word_count'] ?? 0));
        $this->assertTrue((bool) ($allowed['data']['games']['space-shooter']['payload_deferred'] ?? false));
        $this->assertSame([], (array) ($allowed['data']['games']['space-shooter']['words'] ?? []));
        $this->assertTrue((bool) ($allowed['data']['games']['space-shooter']['launchable'] ?? false));
    }

    public function test_launch_ajax_returns_capped_game_pool_while_preserving_available_count(): void
    {
        $fixture = $this->createGamesFixture(10);
        wp_set_current_user((int) $fixture['user_id']);

        $nonce = wp_create_nonce('ll_user_study');
        $capFilter = static function (): int {
            return 5;
        };
        add_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $capFilter);

        $_POST = [
            'nonce' => $nonce,
            'wordset_id' => (int) $fixture['wordset_id'],
            'game_slug' => 'space-shooter',
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_launch_ajax();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
            remove_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $capFilter);
        }

        $this->assertTrue((bool) ($response['success'] ?? false));
        $this->assertSame((int) $fixture['wordset_id'], (int) ($response['data']['wordset_id'] ?? 0));
        $this->assertIsArray($response['data']['game'] ?? null);
        $this->assertSame('space-shooter', (string) ($response['data']['game']['slug'] ?? ''));
        $this->assertSame(11, (int) ($response['data']['game']['available_word_count'] ?? 0));
        $this->assertSame(5, (int) ($response['data']['game']['launch_word_cap'] ?? 0));
        $this->assertSame(5, (int) ($response['data']['game']['launch_word_count'] ?? 0));
        $this->assertCount(5, (array) ($response['data']['game']['words'] ?? []));
        $this->assertTrue((bool) ($response['data']['game']['launchable'] ?? false));
    }

    public function test_bubble_launch_ajax_rotates_the_capped_pool_without_expanding_study_scope(): void
    {
        $fixture = $this->createGamesFixture(10);
        wp_set_current_user($fixture['user_id']);
        $nonce = wp_create_nonce('ll_user_study');
        $cap = static fn(): int => 5;
        add_filter('ll_tools_wordset_games_bubble_pop_launch_word_cap', $cap);

        $launch = function ($history) use ($fixture, $nonce): array {
            $_POST = $_REQUEST = [
                'nonce' => $nonce, 'wordset_id' => $fixture['wordset_id'], 'game_slug' => 'bubble-pop',
                'bubble_recent_word_ids' => $history,
            ];
            $response = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_launch_ajax();
            });
            $this->assertTrue($response['success']);
            $game = $response['data']['game'];
            $this->assertSame(11, $game['available_word_count']);
            $this->assertSame(5, $game['launch_word_count']);
            return array_column($game['words'], 'id');
        };

        try {
            $first = $launch('');
            $history = implode(',', [...$first, $fixture['out_of_scope_word_id'], '-1', 'malformed']);
            $second = $launch($history);
            $this->assertSame([], array_intersect($first, $second));
            $this->assertSame([], array_diff($second, [...$fixture['eligible_word_ids'], $fixture['mastered_word_id']]));
            $this->assertSame($first, $launch($first));
            $this->assertSame($first, $launch(implode(',', range(1, LL_TOOLS_BUBBLE_POP_RECENT_WORD_LIMIT + 1))));
        } finally {
            $_POST = $_REQUEST = [];
            remove_filter('ll_tools_wordset_games_bubble_pop_launch_word_cap', $cap);
        }
    }

    public static function boundedPictureCycleGames(): array
    {
        return [
            'bubble-pop' => ['bubble-pop'],
            'space-shooter' => ['space-shooter'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('boundedPictureCycleGames')]
    public function test_bubble_cycle_ajax_counts_the_uncapped_scope_and_keeps_history_past_120_ids(string $gameSlug): void
    {
        $fixture = $this->createGamesFixture(10);
        wp_set_current_user($fixture['user_id']);
        $nonce = wp_create_nonce('ll_user_study');
        $cap = static fn(): int => 5;
        $capFilter = 'll_tools_wordset_games_' . str_replace('-', '_', $gameSlug) . '_launch_word_cap';
        add_filter($capFilter, $cap);

        $launch = function (array $fields) use ($fixture, $nonce, $gameSlug): array {
            $_POST = $_REQUEST = $fields + [
                'nonce' => $nonce, 'wordset_id' => $fixture['wordset_id'], 'game_slug' => $gameSlug,
            ];
            return $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_launch_ajax();
            });
        };

        try {
            $legacy = $launch([]);
            $this->assertTrue($legacy['success']);
            $this->assertArrayNotHasKey('bubble_cycle_remaining', $legacy['data']['game']);

            $first = $launch(['bubble_cycle_word_ids' => '']);
            $this->assertTrue($first['success']);
            $this->assertSame(11, $first['data']['game']['bubble_cycle_remaining']);
            $this->assertCount(5, $first['data']['game']['bubble_cycle_candidate_ids']);
            $this->assertEqualsCanonicalizing(
                array_column($first['data']['game']['words'], 'id'),
                $first['data']['game']['bubble_cycle_candidate_ids']
            );

            $last = $fixture['mastered_word_id'];
            $history = [...range(1000000, 1000120), ...$fixture['eligible_word_ids'], $fixture['out_of_scope_word_id']];
            $next = $launch(['bubble_cycle_word_ids' => implode(',', $history)]);
            $this->assertTrue($next['success']);
            $this->assertSame(1, $next['data']['game']['bubble_cycle_remaining']);
            $this->assertSame([$last], $next['data']['game']['bubble_cycle_candidate_ids']);
            $this->assertContains($last, array_column($next['data']['game']['words'], 'id'));
            $this->assertCount(5, $next['data']['game']['words']);
            $this->assertNotContains($fixture['out_of_scope_word_id'], array_column($next['data']['game']['words'], 'id'));

            $finished = $launch(['bubble_cycle_word_ids' => implode(',', [...$history, $last])]);
            $this->assertTrue($finished['success']);
            $this->assertSame(0, $finished['data']['game']['bubble_cycle_remaining']);
            $this->assertSame([], $finished['data']['game']['bubble_cycle_candidate_ids']);

            foreach (['1,-2', ['1'], str_repeat('1,', LL_TOOLS_BUBBLE_POP_CYCLE_WORD_LIMIT) . '1'] as $invalid) {
                $response = $launch(['bubble_cycle_word_ids' => $invalid]);
                $this->assertFalse($response['success']);
                $this->assertSame('invalid_bubble_cycle', $response['data']['code']);
            }
        } finally {
            $_POST = $_REQUEST = [];
            remove_filter($capFilter, $cap);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('boundedPictureCycleGames')]
    public function test_bubble_cycle_ajax_never_reports_exhaustion_after_a_progress_query_error(string $gameSlug): void
    {
        global $wpdb;

        $fixture = $this->createGamesFixture(5);
        wp_set_current_user($fixture['user_id']);
        $_POST = $_REQUEST = [
            'nonce' => wp_create_nonce('ll_user_study'),
            'wordset_id' => $fixture['wordset_id'],
            'game_slug' => $gameSlug,
            'bubble_cycle_word_ids' => implode(',', [...$fixture['eligible_word_ids'], $fixture['mastered_word_id']]),
        ];
        $failQuery = static function (string $query) use ($wpdb): string {
            return stripos($query, 'SELECT DISTINCT progress.word_id') === false
                ? $query
                : 'SELECT ll_tools_missing_bubble_progress_column FROM ' . $wpdb->posts;
        };
        $previousSuppressErrors = $wpdb->suppress_errors(true);
        add_filter('query', $failQuery);
        try {
            $response = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_launch_ajax();
            });
            $this->assertFalse($response['success']);
            $this->assertSame('source_incomplete', $response['data']['code']);
            $this->assertTrue($response['data']['retryable']);
        } finally {
            $_POST = $_REQUEST = [];
            remove_filter('query', $failQuery);
            $wpdb->suppress_errors($previousSuppressErrors);
        }
    }

    public function test_launch_entries_apply_word_caps_but_preserve_available_counts(): void
    {
        $gamesFixture = $this->createGamesFixture(10);
        $speakingFixture = $this->createSpeakingGamesFixture(10);

        $spaceCapFilter = static function (): int {
            return 5;
        };
        $bubbleCapFilter = static function (): int {
            return 6;
        };
        $speakingPracticeCapFilter = static function (): int {
            return 7;
        };
        $speakingStackCapFilter = static function (): int {
            return 8;
        };

        add_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $spaceCapFilter);
        add_filter('ll_tools_wordset_games_bubble_pop_launch_word_cap', $bubbleCapFilter);
        add_filter('ll_tools_wordset_games_speaking_practice_launch_word_cap', $speakingPracticeCapFilter);
        add_filter('ll_tools_wordset_games_speaking_stack_launch_word_cap', $speakingStackCapFilter);

        try {
            $entries = [
                'space-shooter' => ll_tools_wordset_games_build_launch_entry(
                    'space-shooter',
                    (int) $gamesFixture['wordset_id'],
                    (int) $gamesFixture['user_id']
                ),
                'bubble-pop' => ll_tools_wordset_games_build_launch_entry(
                    'bubble-pop',
                    (int) $gamesFixture['wordset_id'],
                    (int) $gamesFixture['user_id']
                ),
                'speaking-practice' => ll_tools_wordset_games_build_launch_entry(
                    'speaking-practice',
                    (int) $speakingFixture['wordset_id'],
                    (int) $speakingFixture['user_id']
                ),
                'speaking-stack' => ll_tools_wordset_games_build_launch_entry(
                    'speaking-stack',
                    (int) $speakingFixture['wordset_id'],
                    (int) $speakingFixture['user_id']
                ),
            ];
        } finally {
            remove_filter('ll_tools_wordset_games_space_shooter_launch_word_cap', $spaceCapFilter);
            remove_filter('ll_tools_wordset_games_bubble_pop_launch_word_cap', $bubbleCapFilter);
            remove_filter('ll_tools_wordset_games_speaking_practice_launch_word_cap', $speakingPracticeCapFilter);
            remove_filter('ll_tools_wordset_games_speaking_stack_launch_word_cap', $speakingStackCapFilter);
        }

        $expectedCaps = [
            'space-shooter' => 5,
            'bubble-pop' => 6,
            'speaking-practice' => 7,
            'speaking-stack' => 8,
        ];

        foreach ($expectedCaps as $slug => $expectedCap) {
            $entry = $entries[$slug] ?? null;
            $this->assertIsArray($entry);
            $this->assertSame($slug, (string) ($entry['slug'] ?? ''));
            $this->assertSame(in_array($slug, ['space-shooter', 'bubble-pop'], true) ? 11 : 10, (int) ($entry['available_word_count'] ?? 0));
            $this->assertSame($expectedCap, (int) ($entry['launch_word_cap'] ?? 0));
            $this->assertSame($expectedCap, (int) ($entry['launch_word_count'] ?? 0));
            $this->assertCount($expectedCap, (array) ($entry['words'] ?? []));
            $this->assertTrue((bool) ($entry['launchable'] ?? false));
        }
    }

    public function test_explicit_game_starter_requires_owned_members_and_respects_study_history(): void
    {
        $f = $this->createLineupFixture('en', null, 8, ['line-up']);
        $ws = (int) $f['wordset_id'];
        $cat = $this->resolveEffectiveCategoryId((int) $f['category_id'], $ws);
        $uid = self::factory()->user->create();
        $other = self::factory()->term->create(['taxonomy' => 'wordset']);
        $empty = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($empty, $ws);
        ll_tools_set_category_wordset_owner($cat, $ws);
        $key = 'll_tools_games_starter_category_id';
        update_term_meta($other, $key, $cat);
        $this->assertSame(0, ll_tools_wordset_games_starter_category_id($other, $complete));
        $this->assertTrue($complete);
        update_term_meta($ws, $key, $empty);
        $this->assertSame(0, ll_tools_wordset_games_starter_category_id($ws, $complete));
        update_term_meta($ws, $key, $cat);
        $this->assertSame($cat, ll_tools_wordset_games_progress_scope($ws, 0, $complete)['starter_category_id']);
        $this->assertTrue($complete);
        $this->assertSame(1, ll_tools_wordset_games_build_lineup_pool($ws, $uid)['available_sequence_count']);
        $this->seedWordProgressRow($uid, $f['word_ids'][0], $cat, $ws, ['total_coverage' => 1]);
        $this->assertSame(0, ll_tools_wordset_games_progress_scope($ws, $uid, $complete)['starter_category_id']);
        $this->assertTrue($complete);
    }

    public function test_speaking_games_start_only_in_hayvanlar_until_the_learner_studies_any_word(): void
    {
        $fixture = $this->createSpeakingGamesFixture(6);
        $ws = (int) $fixture['wordset_id'];
        $starter = $this->resolveEffectiveCategoryId((int) $fixture['category_id'], $ws);
        $this->assertNotWPError(wp_update_term($starter, 'word-category', ['name' => 'Hayvanlar 1']));
        $other = (int) wp_insert_term('Outside starter', 'word-category')['term_id'];
        $this->setCategoryEnabledGames($other);
        $other = $this->resolveEffectiveCategoryId($other, $ws);
        $outsideId = $fixture['eligible_word_ids'][0];
        wp_set_object_terms($outsideId, [$other], 'word-category');
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);

        foreach (['speaking-practice' => false, 'speaking-stack' => true] as $slug => $image) {
            $pool = ll_tools_wordset_games_build_speaking_launch_pool($ws, $user, $slug, $image);
            $this->assertSame(5, $pool['available_word_count']);
            $this->assertEqualsCanonicalizing(array_slice($fixture['eligible_word_ids'], 1), array_column($pool['words'], 'id'));
            $this->assertSame(['new'], array_values(array_unique(array_column($pool['words'], 'progress_status'))));
        }
        $this->seedWordProgressRow($user, $outsideId, $other, $ws, ['total_coverage' => 1]);
        foreach (['speaking-practice' => false, 'speaking-stack' => true] as $slug => $image) {
            $pool = ll_tools_wordset_games_build_speaking_launch_pool($ws, $user, $slug, $image);
            $this->assertSame(1, $pool['available_word_count']);
            $this->assertSame([$outsideId], array_column($pool['words'], 'id'));
            $this->assertSame(['studied'], array_column($pool['words'], 'progress_status'));
        }
    }

    public function test_speaking_zipa_catalog_preserves_curated_order_within_each_eligible_progress_tier(): void
    {
        $fixture = $this->createSpeakingGamesFixture(8);
        $ws = (int) $fixture['wordset_id'];
        $ids = $fixture['eligible_word_ids'];
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        foreach ([0, 2, 5, 7] as $index) {
            $this->seedWordProgressRow($user, $ids[$index], $fixture['category_id'], $ws,
                ['total_coverage' => 6, 'coverage_practice' => 6, 'correct_clean' => 4, 'stage' => 6]);
        }
        foreach ([1, 3] as $index) {
            $this->seedWordProgressRow($user, $ids[$index], $fixture['category_id'], $ws, ['total_coverage' => 1]);
        }
        wp_update_post(['ID' => $ids[7], 'post_password' => 'private']);
        $curated = array_map(static fn($index) => $ids[$index], [3, 5, 7, 0, 4, 1, 2]);
        update_user_meta($user, ll_tools_wordset_level_daily_meta_key(), [
            'day' => ll_tools_wordset_level_day_start(time())->format('Y-m-d'),
            'goals' => [$ws => ['items' => ['due' => ['target' => 2, 'ids' => [$ids[3], $ids[0], $ids[7], $ids[4]]]]]],
        ]);
        foreach ([false, true] as $hosted) {
            $catalog = ll_tools_zipa_build_catalog($ws, ['cardIds' => $curated], $hosted);
            $this->assertSame($hosted ? ['speaking-practice', 'speaking-stack'] : ['speaking-stack'], array_keys($catalog));
            foreach ($catalog as $entry) {
                $this->assertSame([$ids[0], $ids[3], $ids[1], $ids[5], $ids[2]], array_column($entry['words'], 'id'));
                $ranks = array_column($entry['words'], 'game_priority');
                $this->assertGreaterThan(2, $ranks[0]);
                $this->assertSame([$ranks[0], $ranks[0], 1, 0, 0], $ranks);
                $this->assertSame(['mastered', 'studied', 'studied', 'mastered', 'mastered'], array_column($entry['words'], 'progress_status'));
                $this->assertSame($hosted, array_key_exists('score_roster_nonce', $entry));
            }
        }
    }

    public function test_hosted_zipa_can_score_a_started_round_after_progress_changes(): void
    {
        $fixture = $this->createSpeakingGamesFixture(6);
        $ws = (int) $fixture['wordset_id'];
        $category = $this->resolveEffectiveCategoryId($fixture['category_id'], $ws);
        $this->assertNotWPError(wp_update_term($category, 'word-category', ['name' => 'Hayvanlar 1']));
        $user = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($user);
        $ids = $fixture['eligible_word_ids'];
        $settings = ['cardIds' => $ids];
        $catalog = ll_tools_zipa_build_catalog($ws, $settings, true);
        $roster = implode(',', array_column($catalog['speaking-stack']['words'], 'id'));
        $nonce = $catalog['speaking-stack']['score_roster_nonce'];
        $this->seedWordProgressRow($user, $ids[0], $category, $ws, ['total_coverage' => 1]);

        $this->assertSame([$ids[0]], array_keys(ll_tools_zipa_build_cards($ws, $settings, 'speaking-stack')));
        $this->assertEqualsCanonicalizing($ids, array_keys(ll_tools_zipa_hosted_score_cards($ws, $settings, 'speaking-stack', $roster, $nonce)));
        $this->assertSame([], ll_tools_zipa_hosted_score_cards($ws, $settings, 'speaking-practice', $roster, $nonce));
        $this->assertSame([], ll_tools_zipa_hosted_score_cards($ws, $settings, 'speaking-stack', $roster . ',1', $nonce));
        $settings['cardIds'] = [$ids[1], $ids[2]];
        $this->assertEqualsCanonicalizing($settings['cardIds'], array_keys(ll_tools_zipa_hosted_score_cards($ws, $settings, 'speaking-stack', $roster, $nonce)));
    }

    public function test_speaking_catalog_payload_uses_capped_candidate_pool(): void
    {
        $fixture = $this->createSpeakingGamesFixture(10);
        $oldest = $fixture['eligible_word_ids'][0];
        $ws = $fixture['wordset_id'];
        wp_set_current_user($fixture['user_id']);
        update_user_meta($fixture['user_id'], ll_tools_wordset_level_daily_meta_key(), [
            'day' => ll_tools_wordset_level_day_start(time())->format('Y-m-d'),
            'goals' => [$ws => ['items' => ['due' => ['target' => 1, 'ids' => [$oldest]]]]],
        ]);
        // Simulate a course whose oldest goal is outside all ordinary ZIPA
        // windows. Its ID must come from the independently gated goal query.
        $omitOldest = static function (string $sql) use ($oldest): string {
            return str_contains($sql, 'clip.post_parent = word.ID')
                ? str_replace('AND word.ID < ', "AND word.ID <> {$oldest} AND word.ID < ", $sql)
                : $sql;
        };
        add_filter('query', $omitOldest);
        try {
            $zipa = ll_tools_zipa_build_cards($ws, [], 'speaking-stack');
        } finally {
            remove_filter('query', $omitOldest);
        }
        $this->assertSame($oldest, array_key_first($zipa));
        $this->assertGreaterThan(2, $zipa[$oldest]['game_priority']);
        $practiceCapFilter = static function (): int {
            return 7;
        };
        $stackCapFilter = static function (): int {
            return 8;
        };

        add_filter('ll_tools_wordset_games_speaking_practice_launch_word_cap', $practiceCapFilter);
        add_filter('ll_tools_wordset_games_speaking_stack_launch_word_cap', $stackCapFilter);
        try {
            $practiceCountPool = ll_tools_wordset_games_build_speaking_deferred_count_pool(
                (int) $fixture['wordset_id'],
                (int) $fixture['user_id'],
                'speaking-practice',
                false,
                7
            );
            $stackCountPool = ll_tools_wordset_games_build_speaking_deferred_count_pool(
                (int) $fixture['wordset_id'],
                (int) $fixture['user_id'],
                'speaking-stack',
                true,
                8
            );
            $catalog = ll_tools_wordset_games_build_catalog((int) $fixture['wordset_id'], (int) $fixture['user_id']);
            $preview = ll_tools_wordset_games_build_launch_entry('speaking-practice', (int) $fixture['wordset_id'], (int) $fixture['user_id']);
        } finally {
            remove_filter('ll_tools_wordset_games_speaking_practice_launch_word_cap', $practiceCapFilter);
            remove_filter('ll_tools_wordset_games_speaking_stack_launch_word_cap', $stackCapFilter);
        }

        $this->assertSame(10, (int) ($practiceCountPool['available_word_count'] ?? 0));
        $this->assertCount(7, (array) ($practiceCountPool['launch_candidate_words'] ?? []));
        $this->assertCount(7, (array) ($practiceCountPool['launch_candidate_word_ids'] ?? []));
        $this->assertSame(10, (int) ($stackCountPool['available_word_count'] ?? 0));
        $this->assertCount(8, (array) ($stackCountPool['launch_candidate_words'] ?? []));
        $this->assertCount(8, (array) ($stackCountPool['launch_candidate_word_ids'] ?? []));
        foreach ([$practiceCountPool, $stackCountPool] as $pool) {
            $this->assertSame($oldest, $pool['launch_candidate_word_ids'][0]);
        }

        $entries = [
            7 => $preview,
            8 => $catalog['speaking-stack'] ?? null,
        ];
        $this->assertArrayNotHasKey('speaking-practice', $catalog);
        foreach ($entries as $expectedCap => $entry) {
            $this->assertIsArray($entry);
            $this->assertSame($oldest, $entry['words'][0]['id']);
            $this->assertSame($zipa[$oldest]['game_priority'], $entry['words'][0]['game_priority']);
            $this->assertSame(10, (int) ($entry['available_word_count'] ?? 0));
            $this->assertSame($expectedCap, (int) ($entry['launch_word_cap'] ?? 0));
            $this->assertSame($expectedCap, (int) ($entry['launch_word_count'] ?? 0));
            $this->assertCount($expectedCap, (array) ($entry['words'] ?? []));
            $this->assertSame('recording_ipa', (string) ($entry['target_field'] ?? ''));
        }
    }

    public function test_speaking_deferred_count_pool_does_not_scan_all_mastered_progress_before_capping_candidates(): void
    {
        $fixture = $this->createSpeakingGamesFixture(10);
        $progressTable = ll_tools_user_progress_table_names()['words'];
        $capturedFullProgressScans = [];
        $capturedAudioParentInSizes = [];
        $capture = static function (string $sql) use ($progressTable, &$capturedFullProgressScans, &$capturedAudioParentInSizes): string {
            if (
                stripos($sql, 'SELECT *') !== false
                && stripos($sql, $progressTable) !== false
                && stripos($sql, 'wordset_id') !== false
            ) {
                $capturedFullProgressScans[] = $sql;
            }

            if (preg_match('/post_parent\s+IN\s*\(([^)]*)\)/i', $sql, $matches)) {
                $ids = array_values(array_filter(array_map('trim', explode(',', (string) $matches[1])), static function (string $id): bool {
                    return $id !== '';
                }));
                $capturedAudioParentInSizes[] = count($ids);
            }

            return $sql;
        };

        add_filter('query', $capture);
        try {
            $countPool = ll_tools_wordset_games_build_speaking_deferred_count_pool(
                (int) $fixture['wordset_id'],
                (int) $fixture['user_id'],
                'speaking-practice',
                false,
                7
            );
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertSame(10, (int) ($countPool['available_word_count'] ?? 0));
        $this->assertCount(7, (array) ($countPool['launch_candidate_words'] ?? []));
        $this->assertCount(7, (array) ($countPool['launch_candidate_word_ids'] ?? []));
        $this->assertSame([], $capturedFullProgressScans, 'Speaking deferred count should not SELECT * all mastered progress rows before capping launch candidates.');
        if (!empty($capturedAudioParentInSizes)) {
            $this->assertLessThanOrEqual(7, max($capturedAudioParentInSizes), 'Speaking deferred count should not probe isolation audio for the full mastered set before capping launch candidates.');
        }
    }

    public function test_speaking_text_deferred_count_pool_pages_fallback_progress_and_audio_checks(): void
    {
        $fixture = $this->createSpeakingGamesFixture(60);
        // A pending goal on the second 50-ID page must displace recent words.
        $oldest = $fixture['eligible_word_ids'][0];
        update_user_meta($fixture['user_id'], ll_tools_wordset_level_daily_meta_key(), [
            'day' => ll_tools_wordset_level_day_start(time())->format('Y-m-d'),
            'goals' => [$fixture['wordset_id'] => ['items' => ['due' => ['target' => 1, 'ids' => [$oldest]]]]],
        ]);
        update_term_meta((int) $fixture['wordset_id'], LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_TARGET_META_KEY, 'recording_text');
        update_term_meta((int) $fixture['wordset_id'], LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_text');
        foreach (array_values((array) ($fixture['eligible_word_ids'] ?? [])) as $index => $wordId) {
            $audioPosts = get_posts([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => (int) $wordId,
                'posts_per_page' => -1,
            ]);
            foreach ($audioPosts as $audioPost) {
                if ($audioPost instanceof WP_Post) {
                    update_post_meta((int) $audioPost->ID, 'recording_text', 'speak' . ($index + 1));
                }
            }
        }

        $progressTable = ll_tools_user_progress_table_names()['words'];
        $capturedFullProgressScans = [];
        $capturedUnboundedProgressScans = [];
        $capturedAudioParentInSizes = [];
        $capture = static function (string $sql) use ($progressTable, &$capturedFullProgressScans, &$capturedUnboundedProgressScans, &$capturedAudioParentInSizes): string {
            if (
                stripos($sql, 'SELECT *') !== false
                && stripos($sql, $progressTable) !== false
                && stripos($sql, 'wordset_id') !== false
            ) {
                $capturedFullProgressScans[] = $sql;
            }

            if (
                stripos($sql, 'SELECT DISTINCT') !== false
                && stripos($sql, 'progress.word_id') !== false
                && stripos($sql, $progressTable) !== false
                && stripos($sql, 'LIMIT') === false
            ) {
                $capturedUnboundedProgressScans[] = $sql;
            }

            if (preg_match('/post_parent\s+IN\s*\(([^)]*)\)/i', $sql, $matches)) {
                $ids = array_values(array_filter(array_map('trim', explode(',', (string) $matches[1])), static function (string $id): bool {
                    return $id !== '';
                }));
                $capturedAudioParentInSizes[] = count($ids);
            }

            return $sql;
        };

        add_filter('query', $capture);
        try {
            $countPool = ll_tools_wordset_games_build_speaking_deferred_count_pool(
                (int) $fixture['wordset_id'],
                (int) $fixture['user_id'],
                'speaking-practice',
                false,
                7
            );
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertSame('recording_text', (string) ($countPool['target_field'] ?? ''));
        $this->assertSame(60, (int) ($countPool['available_word_count'] ?? 0));
        $this->assertSame($oldest, $countPool['launch_candidate_word_ids'][0]);
        $this->assertGreaterThan(2, $countPool['launch_candidate_words'][0]['game_priority']);
        $this->assertCount(7, (array) ($countPool['launch_candidate_words'] ?? []));
        $this->assertCount(7, (array) ($countPool['launch_candidate_word_ids'] ?? []));
        $this->assertSame([], $capturedFullProgressScans, 'Speaking text fallback should not SELECT * all mastered progress rows before capping launch candidates.');
        $this->assertSame([], $capturedUnboundedProgressScans, 'Speaking text fallback should page mastered progress rows with LIMIT.');
        $this->assertNotEmpty($capturedAudioParentInSizes);
        $this->assertLessThanOrEqual(50, max($capturedAudioParentInSizes), 'Speaking text fallback should keep isolation-audio probes bounded.');
    }

    public function test_speaking_practice_prioritizes_in_progress_text_prompts_before_learned_backfill(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Speaking Games Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Speaking Games Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($categoryId, 'll_quiz_option_type', 'text_title');
        $this->setCategoryEnabledGames($categoryId);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_ENDPOINT_META_KEY, 'http://127.0.0.1:8765/transcribe');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_TARGET_META_KEY, 'recording_ipa');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'local_browser');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_ipa');

        $wordIds = [];
        for ($index = 1; $index <= 5; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Speaking Word ' . $index,
                'Speaking Prompt ' . $index,
                $categoryId,
                $wordsetId,
                false,
                ['isolation' => 'Speaking isolation ' . $index]
            );
            $audioPosts = get_posts([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $wordId,
                'posts_per_page' => -1,
            ]);
            $this->assertNotEmpty($audioPosts);
            foreach ($audioPosts as $audioPost) {
                $this->assertInstanceOf(WP_Post::class, $audioPost);
                update_post_meta((int) $audioPost->ID, 'recording_ipa', 'ipa ' . $index);
                if ($index === 1) {
                    update_post_meta((int) $audioPost->ID, 'recording_type', 'isolation');
                    wp_set_object_terms((int) $audioPost->ID, [], 'recording_type', false);
                }
            }
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 6,
                'coverage_practice' => 6,
                'correct_clean' => 4,
                'incorrect' => 0,
                'lapse_count' => 0,
                'stage' => 6,
            ]);
            $wordIds[] = $wordId;
        }

        $studiedWordId = $this->createWordWithGameMedia(
            'Speaking Studied Word',
            'Speaking Studied Prompt',
            $categoryId,
            $wordsetId,
            false,
            ['isolation' => 'Speaking studied isolation']
        );
        $studiedAudioPosts = get_posts([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $studiedWordId,
            'posts_per_page' => -1,
        ]);
        $this->assertNotEmpty($studiedAudioPosts);
        foreach ($studiedAudioPosts as $audioPost) {
            $this->assertInstanceOf(WP_Post::class, $audioPost);
            update_post_meta((int) $audioPost->ID, 'recording_ipa', 'ipa studied');
        }
        $this->seedWordProgressRow($userId, $studiedWordId, $categoryId, $wordsetId, [
            'total_coverage' => 2,
            'coverage_practice' => 2,
            'correct_clean' => 1,
            'incorrect' => 1,
            'stage' => 1,
        ]);

        $newWordId = $this->createWordWithGameMedia(
            'Speaking New Word',
            'Speaking New Prompt',
            $categoryId,
            $wordsetId,
            false,
            ['isolation' => 'Speaking new isolation']
        );
        $newAudioPosts = get_posts([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $newWordId,
            'posts_per_page' => -1,
        ]);
        $this->assertNotEmpty($newAudioPosts);
        foreach ($newAudioPosts as $audioPost) {
            $this->assertInstanceOf(WP_Post::class, $audioPost);
            update_post_meta((int) $audioPost->ID, 'recording_ipa', 'ipa new');
        }

        wp_set_current_user($userId);

        $firstAudio = ll_tools_wordset_games_get_audio_details((int) $wordIds[0], 'isolation');
        $this->assertSame('isolation', (string) ($firstAudio['recording_type'] ?? ''));
        $this->assertNotSame('', (string) ($firstAudio['url'] ?? ''));

        $entry = ll_tools_wordset_games_build_launch_entry('speaking-practice', $wordsetId, $userId);
        $this->assertIsArray($entry);
        $this->assertSame(6, (int) ($entry['available_word_count'] ?? 0));
        $this->assertTrue((bool) ($entry['launchable'] ?? false));
        $this->assertCount(6, (array) ($entry['words'] ?? []));
        $this->assertSame('recording_ipa', (string) ($entry['target_field'] ?? ''));
        $this->assertSame('text', (string) ($entry['words'][0]['speaking_prompt_type'] ?? ''));
        $returnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($entry['words'] ?? []))));
        $this->assertSame($studiedWordId, $returnedIds[0]);
        $this->assertSame(1, $entry['words'][0]['game_priority']);
        sort($returnedIds);
        $expectedIds = array_merge($wordIds, [$studiedWordId]);
        sort($expectedIds);
        $this->assertSame($expectedIds, $returnedIds);
        $this->assertNotContains($newWordId, $returnedIds);
        foreach ((array) ($entry['words'] ?? []) as $wordRow) {
            $this->assertSame((int) $wordRow['id'] === $studiedWordId ? 'studied' : 'mastered', $wordRow['progress_status']);
        }

        foreach ([true, false] as $includePayload) {
            $catalog = ll_tools_wordset_games_build_catalog($wordsetId, $userId, $includePayload);
            $this->assertArrayNotHasKey('speaking-practice', $catalog);
        }
    }

    public function test_speaking_practice_payload_preserves_recording_text_and_ipa_for_display(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Speaking Payload Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Speaking Payload Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($categoryId, 'll_quiz_option_type', 'text_title');
        $this->setCategoryEnabledGames($categoryId);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_ENDPOINT_META_KEY, 'http://127.0.0.1:8765/transcribe');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_TARGET_META_KEY, 'recording_text');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'local_browser');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_text');

        $wordId = $this->createWordWithGameMedia(
            'Speaking Payload Word',
            'Speaking Payload Translation',
            $categoryId,
            $wordsetId,
            false,
            ['isolation' => 'cat']
        );
        $audioPosts = get_posts([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $wordId,
            'posts_per_page' => -1,
        ]);
        $this->assertNotEmpty($audioPosts);
        foreach ($audioPosts as $audioPost) {
            $this->assertInstanceOf(WP_Post::class, $audioPost);
            update_post_meta((int) $audioPost->ID, 'recording_ipa', 'kæt');
        }

        $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
            'total_coverage' => 6,
            'coverage_practice' => 6,
            'correct_clean' => 4,
            'incorrect' => 0,
            'lapse_count' => 0,
            'stage' => 6,
        ]);

        wp_set_current_user($userId);
        $entry = ll_tools_wordset_games_build_launch_entry('speaking-practice', $wordsetId, $userId);
        $this->assertIsArray($entry);
        $this->assertSame('recording_text', (string) ($entry['target_field'] ?? ''));
        $this->assertCount(1, (array) ($entry['words'] ?? []));

        $wordRow = (array) ($entry['words'][0] ?? []);
        $displayTexts = (array) ($wordRow['speaking_display_texts'] ?? []);
        $this->assertSame('cat', (string) ($wordRow['recording_text'] ?? ''));
        $this->assertSame('kæt', (string) ($wordRow['recording_ipa'] ?? ''));
        $this->assertSame('cat', (string) ($wordRow['speaking_target_text'] ?? ''));
        $this->assertSame('text', (string) ($wordRow['speaking_prompt_type'] ?? ''));
        $this->assertSame('cat', (string) ($displayTexts['target_text'] ?? ''));
        $this->assertSame('kæt', (string) ($displayTexts['ipa'] ?? ''));
    }

    public function test_speaking_stack_prioritizes_in_progress_pictures_before_learned_backfill(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Speaking Stack Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Speaking Stack Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_ENDPOINT_META_KEY, 'http://127.0.0.1:8765/transcribe');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_TARGET_META_KEY, 'recording_ipa');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'local_browser');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_ipa');

        $learnedWordIds = [];
        for ($index = 1; $index <= 5; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Speaking Stack Word ' . $index,
                'Stack Prompt ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['isolation' => 'Stack isolation ' . $index]
            );
            $audioPosts = get_posts([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $wordId,
                'posts_per_page' => -1,
            ]);
            $this->assertNotEmpty($audioPosts);
            foreach ($audioPosts as $audioPost) {
                $this->assertInstanceOf(WP_Post::class, $audioPost);
                update_post_meta((int) $audioPost->ID, 'recording_ipa', 'stack ipa ' . $index);
            }
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 6,
                'coverage_practice' => 6,
                'correct_clean' => 4,
                'incorrect' => 0,
                'lapse_count' => 0,
                'stage' => 6,
            ]);
            $learnedWordIds[] = $wordId;
        }

        $imageLessWordId = $this->createWordWithGameMedia(
            'Speaking Stack No Image',
            'Stack Prompt No Image',
            $categoryId,
            $wordsetId,
            false,
            ['isolation' => 'Stack isolation no image']
        );
        $audioPosts = get_posts([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $imageLessWordId,
            'posts_per_page' => -1,
        ]);
        $this->assertNotEmpty($audioPosts);
        foreach ($audioPosts as $audioPost) {
            $this->assertInstanceOf(WP_Post::class, $audioPost);
            update_post_meta((int) $audioPost->ID, 'recording_ipa', 'stack ipa no image');
        }

        $studiedImageWordId = $this->createWordWithGameMedia(
            'Speaking Stack Studied Image',
            'Stack Prompt Studied Image',
            $categoryId,
            $wordsetId,
            true,
            ['isolation' => 'Stack isolation studied image']
        );
        $studiedAudioPosts = get_posts([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $studiedImageWordId,
            'posts_per_page' => -1,
        ]);
        $this->assertNotEmpty($studiedAudioPosts);
        foreach ($studiedAudioPosts as $audioPost) {
            $this->assertInstanceOf(WP_Post::class, $audioPost);
            update_post_meta((int) $audioPost->ID, 'recording_ipa', 'stack ipa studied image');
        }
        $this->seedWordProgressRow($userId, $studiedImageWordId, $categoryId, $wordsetId, [
            'total_coverage' => 2,
            'coverage_practice' => 2,
            'correct_clean' => 1,
            'incorrect' => 1,
            'stage' => 1,
        ]);

        wp_set_current_user($userId);

        $catalog = ll_tools_wordset_games_build_catalog($wordsetId, $userId);
        $this->assertArrayHasKey('speaking-stack', $catalog);
        $this->assertSame(6, (int) ($catalog['speaking-stack']['available_word_count'] ?? 0));
        $this->assertTrue((bool) ($catalog['speaking-stack']['launchable'] ?? false));
        $this->assertCount(6, (array) ($catalog['speaking-stack']['words'] ?? []));
        $this->assertSame('recording_ipa', (string) ($catalog['speaking-stack']['target_field'] ?? ''));
        $returnedIds = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, (array) ($catalog['speaking-stack']['words'] ?? []))));
        $this->assertSame($studiedImageWordId, $returnedIds[0]);
        $this->assertSame(1, $catalog['speaking-stack']['words'][0]['game_priority']);
        sort($returnedIds);
        $learnedWordIds[] = $studiedImageWordId;
        sort($learnedWordIds);
        $this->assertSame($learnedWordIds, $returnedIds);
        $this->assertNotContains($imageLessWordId, $returnedIds);

        foreach ((array) ($catalog['speaking-stack']['words'] ?? []) as $wordRow) {
            $this->assertIsArray($wordRow);
            $this->assertNotSame('', trim((string) ($wordRow['image'] ?? '')));
            $this->assertSame((int) $wordRow['id'] === $studiedImageWordId ? 'studied' : 'mastered', $wordRow['progress_status']);
        }

        $summaryCatalog = ll_tools_wordset_games_build_catalog($wordsetId, $userId, false);
        $this->assertArrayHasKey('speaking-stack', $summaryCatalog);
        $this->assertTrue((bool) ($summaryCatalog['speaking-stack']['payload_deferred'] ?? false));
        $this->assertSame(6, (int) ($summaryCatalog['speaking-stack']['available_word_count'] ?? 0));
        $this->assertSame(6, (int) ($summaryCatalog['speaking-stack']['launch_word_count'] ?? 0));
        $this->assertTrue((bool) ($summaryCatalog['speaking-stack']['launchable'] ?? false));
        $this->assertSame([], (array) ($summaryCatalog['speaking-stack']['words'] ?? []));
        $this->assertSame('recording_ipa', (string) ($summaryCatalog['speaking-stack']['target_field'] ?? ''));
    }

    public function test_speaking_games_can_be_restricted_to_managers_and_hidden_from_learners(): void
    {
        $managerId = self::factory()->user->create(['role' => 'administrator']);
        $learnerId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Speaking Access Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Speaking Access Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'audio_matcher');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_text');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ACCESS_META_KEY, 'managers');

        for ($index = 1; $index <= 5; $index++) {
            $this->createWordWithGameMedia(
                'Speaking Access Word ' . $index,
                'Speaking Access Prompt ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['isolation' => 'Speaking access ' . $index]
            );
        }

        $wordsetTerm = get_term($wordsetId, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordsetTerm);
        $this->setValidWordsetRewriteRules((string) $wordsetTerm->slug);
        set_query_var('ll_wordset_page', (string) $wordsetTerm->slug);
        set_query_var('ll_wordset_view', 'games');

        $this->assertFalse(ll_tools_user_can_access_wordset_speaking_games($wordsetId, $learnerId));
        $this->assertTrue(ll_tools_user_can_access_wordset_speaking_games($wordsetId, $managerId));

        wp_set_current_user($learnerId);
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordsetTerm, 'games'));
        $learnerCatalog = ll_tools_wordset_games_build_catalog($wordsetId, $learnerId);
        $learnerHtml = ll_tools_render_wordset_page_content($wordsetId);

        $this->assertArrayNotHasKey('speaking-practice', $learnerCatalog);
        $this->assertArrayNotHasKey('speaking-stack', $learnerCatalog);
        $this->assertStringNotContainsString('data-game-slug="speaking-practice"', $learnerHtml);
        $this->assertStringNotContainsString('data-game-slug="speaking-stack"', $learnerHtml);

        wp_set_current_user($managerId);
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordsetTerm, 'games'));
        $managerCatalog = ll_tools_wordset_games_build_catalog($wordsetId, $managerId);
        $managerHtml = ll_tools_render_wordset_page_content($wordsetId);

        $this->assertArrayNotHasKey('speaking-practice', $managerCatalog);
        $this->assertArrayHasKey('speaking-stack', $managerCatalog);
        $this->assertStringNotContainsString('data-game-slug="speaking-practice"', $managerHtml);
        $this->assertStringContainsString('data-game-slug="speaking-stack"', $managerHtml);

        set_query_var('ll_wordset_view', '');
        $_SERVER['REQUEST_URI'] = $this->requestUriFromUrl(ll_tools_get_wordset_page_view_url($wordsetTerm));
        foreach ([$learnerId, $managerId] as $userId) {
            wp_set_current_user($userId);
            $html = ll_tools_render_wordset_page_content($wordsetId);
            $this->assertStringNotContainsString('data-ll-wordset-games-catalog', $html);
            $this->assertStringNotContainsString('data-game-slug="speaking-stack"', $html);
        }
    }

    public function test_speaking_score_endpoint_allows_study_users_when_wordset_access_is_learners(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Speaking Endpoint Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Speaking Endpoint Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'audio_matcher');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_text');

        $wordId = $this->createWordWithGameMedia(
            'Speaking Endpoint Word',
            'Speaking Endpoint Prompt',
            $categoryId,
            $wordsetId,
            true,
            ['isolation' => 'cat']
        );

        wp_set_current_user($userId);
        $nonce = wp_create_nonce('ll_user_study');
        $_POST = [
            'nonce' => $nonce,
            'wordset_id' => $wordsetId,
            'word_id' => $wordId,
            'transcript' => 'cat',
            'target_field' => 'recording_text',
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_score_attempt_ajax();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue((bool) ($response['success'] ?? false));
        $this->assertSame($wordId, (int) ($response['data']['word_id'] ?? 0));
        $this->assertSame('right', (string) ($response['data']['bucket'] ?? ''));
    }

    public function test_speaking_score_and_match_recheck_each_words_current_visible_game_categories(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordsetId = $this->createServerSideSpeakingRateLimitWordset('Speaking visibility');
        $privateId = self::factory()->term->create(['taxonomy' => 'word-category']);
        $publicId = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($privateId, $wordsetId, $privateId);
        ll_tools_set_category_wordset_owner($publicId, $wordsetId, $publicId);
        $this->setCategoryEnabledGames($privateId);
        $this->setCategoryEnabledGames($publicId);
        $cat = $this->createWordWithGameMedia('Cat', 'Cat', $privateId, $wordsetId, true, ['isolation' => 'cat']);
        $dog = $this->createWordWithGameMedia('Dog', 'Dog', $publicId, $wordsetId, true, ['isolation' => 'dog']);
        wp_set_current_user($userId);
        $request = function (array $fields, callable $callback) use ($wordsetId): array {
            $_REQUEST = $_POST = $fields + [
                'nonce' => wp_create_nonce('ll_user_study'),
                'wordset_id' => $wordsetId,
                'transcript' => 'cat',
                'target_field' => 'recording_text',
            ];
            try {
                return $this->runJsonEndpoint($callback);
            } finally {
                $_REQUEST = $_POST = [];
            }
        };
        $score = static fn() => $request(['word_id' => $cat], 'll_tools_wordset_games_score_attempt_ajax');
        $match = static fn(array $ids) => $request(['word_ids' => $ids], 'll_tools_wordset_games_match_attempt_ajax');

        $this->assertTrue($score()['success']);
        update_term_meta($privateId, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->assertFalse(ll_tools_user_can_view_category($privateId, $userId));
        $this->assertSame('invalid_word', $score()['data']['code']);
        $this->assertSame('no_candidates', $match([$cat])['data']['code']);
        $mixed = $match([$cat, $dog]);
        $this->assertSame($dog, $mixed['data']['word_id']);
        $this->assertSame([$dog], $mixed['data']['candidate_word_ids']);
        $this->assertSame(1, $mixed['data']['candidate_count']);

        update_term_meta($privateId, LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY, [$userId]);
        $this->assertTrue($score()['success']);
        update_term_meta($privateId, LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY, []);
        wp_set_post_terms($cat, [$privateId, $publicId], 'word-category');
        $this->setCategoryEnabledGames($publicId, ['space-shooter']);
        $this->assertSame('invalid_word', $score()['data']['code']);
        $this->assertSame('no_candidates', $match([$cat])['data']['code']);

        // Spoken Self Check shares the scoring endpoint with Stack. A legacy
        // preview setting still allows scoring, but cannot enable Stack.
        $this->setCategoryEnabledGames($publicId, ['speaking-stack']);
        $this->assertTrue($score()['success']);
        $this->assertSame($cat, $match([$cat])['data']['word_id']);
        update_term_meta($publicId, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['speaking-practice']);
        $this->assertTrue($score()['success']);
        $this->assertSame('no_candidates', $match([$cat])['data']['code']);
    }

    private function attachSpeakingReference(int $wordId): int
    {
        $audioId = (int) ll_tools_wordset_games_get_audio_details($wordId, 'isolation')['audio_post_id'];
        $this->assertGreaterThan(0, $audioId);
        $upload = wp_upload_bits('speaking-' . wp_generate_uuid4() . '.mp3', null, file_get_contents(LL_TOOLS_BASE_PATH . 'media/right-answer.mp3'));
        $this->assertEmpty($upload['error']);
        $this->speakingFiles[] = $upload['file'];
        $path = str_replace(wp_normalize_path(ABSPATH), '', wp_normalize_path($upload['file']));
        update_post_meta($audioId, 'audio_file_path', '/' . ltrim($path, '/'));
        return $audioId;
    }

    public function test_speaking_match_charges_each_uncached_reference_and_propagates_exhaustion(): void
    {
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        $wordsetId = $this->createServerSideSpeakingRateLimitWordset('Speaking reference charges');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'reference_stt');
        $categoryId = self::factory()->term->create(['taxonomy' => 'word-category']);
        $this->setCategoryEnabledGames($categoryId);
        $ids = [];
        foreach (['cat', 'dog'] as $word) {
            $id = $this->createWordWithGameMedia($word, $word, $categoryId, $wordsetId, true, ['isolation' => $word]);
            $this->attachSpeakingReference($id);
            $ids[] = $id;
        }
        $calls = 0;
        $http = static function () use (&$calls) {
            ++$calls;
            return ['response' => ['code' => 200], 'headers' => [], 'body' => '{"transcript":"cat"}'];
        };
        $limit = static fn() => 1;
        $resolve = static fn() => ['93.184.216.34'];
        wp_set_current_user($uid);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $limit);
        add_filter('ll_tools_hosted_stt_endpoint_resolved_ips', $resolve);
        add_filter('pre_http_request', $http);
        try {
            $_REQUEST = $_POST = [
                'nonce' => wp_create_nonce('ll_user_study'),
                'wordset_id' => $wordsetId,
                'word_ids' => $ids,
                'target_field' => 'reference_stt',
                'transcript' => 'cat',
            ];
            $response = $this->runJsonEndpoint('ll_tools_wordset_games_match_attempt_ajax');
            $this->assertSame(1, $calls);
            $this->assertFalse($response['success']);
            $this->assertSame('rate_limited', $response['data']['code']);
            $this->assertSame('user', $response['data']['scope']);
            $this->assertGreaterThan(0, $response['data']['retry_after']);
            $_REQUEST['word_ids'] = $_POST['word_ids'] = [$ids[0]];
            $cached = $this->runJsonEndpoint('ll_tools_wordset_games_match_attempt_ajax');
            $this->assertTrue($cached['success']);
            $this->assertSame($ids[0], $cached['data']['word_id']);
            $this->assertSame(1, $calls);
        } finally {
            $_REQUEST = $_POST = [];
            remove_filter('pre_http_request', $http);
            remove_filter('ll_tools_hosted_stt_endpoint_resolved_ips', $resolve);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $limit);
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($uid);
        }
    }

    public function test_speaking_reservation_respects_shared_ip_lock_and_preserves_window_end(): void
    {
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $ip = $_SERVER['REMOTE_ADDR'] = '198.51.100.77';
        $key = ll_tools_wordset_games_speaking_transcription_rate_limit_key('user', 'daily', (string) $uid);
        $end = time() + 120;
        set_transient($key, ['attempts' => 3, 'expires_at' => $end], 120);
        $lease = ll_tools_mutation_job_acquire('speaking_quota', 'ip:' . $ip);
        $this->assertIsArray($lease);
        try {
            $busy = ll_tools_wordset_games_reserve_transcription_attempt();
            $this->assertWPError($busy);
            $this->assertSame('rate_limited', $busy->get_error_code());
            $this->assertSame(3, get_transient($key)['attempts']);
            $this->assertFalse(ll_tools_mutation_job_is_locked('speaking_quota', 'user:' . $uid));
        } finally {
            ll_tools_mutation_job_release($lease);
        }
        $this->assertNull(ll_tools_wordset_games_reserve_transcription_attempt());
        $this->assertSame(['attempts' => 4, 'expires_at' => $end], get_transient($key));
        $this->assertFalse(ll_tools_mutation_job_is_locked('speaking_quota', 'ip:' . $ip));
        ll_tools_wordset_games_reset_speaking_transcription_rate_limit($uid, $ip);
    }

    public function test_speaking_reference_busy_does_not_start_a_second_request_or_consume_quota(): void
    {
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $audioId = self::factory()->post->create(['post_type' => 'word_audio']);
        $metaKey = ll_tools_wordset_games_get_assemblyai_reference_cache_meta_key();
        $calls = 0;
        $generate = static function () use (&$calls): array {
            ++$calls;
            return ['signature' => 'sig', 'text' => 'a\\b'];
        };
        $lookup = static fn() => ll_tools_wordset_games_cached_reference($audioId, $metaKey, 'profile', 'sig', $generate);
        $lease = ll_tools_mutation_job_acquire('speaking_reference', $audioId . ':' . $metaKey);
        $this->assertIsArray($lease);
        try {
            $busy = $lookup();
            $this->assertWPError($busy);
            $this->assertSame('rate_limited', $busy->get_error_code());
            $this->assertSame(0, $calls);
        } finally {
            ll_tools_mutation_job_release($lease);
        }
        $this->assertSame('a\\b', $lookup()['text']);
        $this->assertSame('a\\b', $lookup()['text']);
        $this->assertSame(1, $calls);
        $this->assertSame(1, ll_tools_wordset_games_speaking_transcription_rate_limit_bucket('user', 'short', (string) $uid)['attempts']);
        ll_tools_wordset_games_reset_speaking_transcription_rate_limit($uid);
    }

    public function test_speaking_score_endpoint_returns_429_for_reference_stt_when_rate_limited(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordsetId = $this->createServerSideSpeakingRateLimitWordset('Speaking Score Limit Wordset');
        $category = wp_insert_term('Speaking Score Limit Category ' . wp_generate_password(6, false), 'word-category');
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($category);
        $categoryId = (int) $category['term_id'];
        $this->setCategoryEnabledGames($categoryId);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'reference_stt');

        $wordId = $this->createWordWithGameMedia(
            'Speaking Score Limit Word',
            'Speaking Score Limit Prompt',
            $categoryId,
            $wordsetId,
            true,
            ['isolation' => 'cat']
        );
        $this->attachSpeakingReference($wordId);
        $ip = '198.51.100.61';
        $oldRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;

        $userLimitFilter = static function (): int {
            return 1;
        };
        $userWindowFilter = static function (): int {
            return 5 * MINUTE_IN_SECONDS;
        };
        $userDailyLimitFilter = static function (): int {
            return 20;
        };
        $userWeeklyLimitFilter = static function (): int {
            return 40;
        };
        $ipLimitFilter = static function (): int {
            return 50;
        };
        $ipDailyLimitFilter = static function (): int {
            return 500;
        };
        $ipWeeklyLimitFilter = static function (): int {
            return 1000;
        };

        add_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_window', $userWindowFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);

        try {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userId, $ip);
            ll_tools_wordset_games_record_speaking_transcription_attempt($userId, $ip);
            wp_set_current_user($userId);
            $_SERVER['REMOTE_ADDR'] = $ip;
            $_POST = [
                'nonce' => wp_create_nonce('ll_user_study'),
                'wordset_id' => $wordsetId,
                'word_id' => $wordId,
                'target_field' => 'reference_stt',
                'transcript' => 'cat',
            ];
            $_REQUEST = $_POST;

            $httpRequests = [];
            $httpFilter = static function ($preempt, $args, $url) use (&$httpRequests) {
                $httpRequests[] = [
                    'url' => (string) $url,
                    'args' => $args,
                ];

                return new WP_Error('unexpected_http', 'External HTTP call should not run for rate-limited speaking score requests.');
            };
            add_filter('pre_http_request', $httpFilter, 10, 3);

            try {
                $response = $this->runJsonEndpoint(static function (): void {
                    ll_tools_wordset_games_score_attempt_ajax();
                });
            } finally {
                remove_filter('pre_http_request', $httpFilter, 10);
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertFalse((bool) ($response['success'] ?? true));
            $this->assertSame('rate_limited', (string) (($response['data']['code'] ?? '')));
            $this->assertSame('user', (string) (($response['data']['scope'] ?? '')));
            $this->assertGreaterThan(0, (int) (($response['data']['retry_after'] ?? 0)));
            $this->assertSame([], $httpRequests);
        } finally {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userId, $ip);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_window', $userWindowFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);
            if ($oldRemoteAddr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $oldRemoteAddr;
            }
        }
    }

    public function test_speaking_match_endpoint_rejects_oversized_candidate_list_before_scoring(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordsetId = $this->createServerSideSpeakingRateLimitWordset('Speaking Match Limit Wordset');
        $category = wp_insert_term('Speaking Match Limit Category ' . wp_generate_password(6, false), 'word-category');
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($category);
        $categoryId = (int) $category['term_id'];
        $this->setCategoryEnabledGames($categoryId);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'reference_stt');

        $wordIds = [];
        for ($index = 1; $index <= 3; $index++) {
            $wordIds[] = $this->createWordWithGameMedia(
                'Speaking Match Limit Word ' . $index,
                'Speaking Match Limit Prompt ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['isolation' => 'cat ' . $index]
            );
        }

        $candidateCapFilter = static function (): int {
            return 2;
        };
        add_filter('ll_tools_wordset_games_speaking_match_candidate_cap', $candidateCapFilter);

        $ip = '198.51.100.62';
        $oldRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $httpRequests = [];
        $httpFilter = static function ($preempt, $args, $url) use (&$httpRequests) {
            $httpRequests[] = [
                'url' => (string) $url,
                'args' => $args,
            ];

            return new WP_Error('unexpected_http', 'External HTTP call should not run for oversized speaking match requests.');
        };
        add_filter('pre_http_request', $httpFilter, 10, 3);

        try {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userId, $ip);
            wp_set_current_user($userId);
            $_SERVER['REMOTE_ADDR'] = $ip;
            $_POST = [
                'nonce' => wp_create_nonce('ll_user_study'),
                'wordset_id' => $wordsetId,
                'target_field' => 'reference_stt',
                'transcript' => 'cat',
                'word_ids' => $wordIds,
            ];
            $_REQUEST = $_POST;

            $response = $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_games_match_attempt_ajax();
            });

            $status = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($userId, $ip);

            $this->assertFalse((bool) ($response['success'] ?? true));
            $this->assertSame('too_many_candidates', (string) (($response['data']['code'] ?? '')));
            $this->assertSame(3, (int) (($response['data']['candidate_count'] ?? 0)));
            $this->assertSame(2, (int) (($response['data']['max_candidates'] ?? 0)));
            $this->assertSame(0, (int) ($status['user']['windows']['short']['attempts'] ?? -1));
            $this->assertSame([], $httpRequests);
        } finally {
            remove_filter('pre_http_request', $httpFilter, 10);
            remove_filter('ll_tools_wordset_games_speaking_match_candidate_cap', $candidateCapFilter);
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userId, $ip);
            $_POST = [];
            $_REQUEST = [];
            if ($oldRemoteAddr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $oldRemoteAddr;
            }
        }
    }

    public function test_speaking_transcribe_endpoint_returns_429_after_user_rate_limit_is_reached(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordsetId = $this->createServerSideSpeakingRateLimitWordset('Speaking User Limit Wordset');
        $ip = '198.51.100.21';

        $userLimitFilter = static function (): int {
            return 2;
        };
        $userWindowFilter = static function (): int {
            return 5 * MINUTE_IN_SECONDS;
        };
        $userDailyLimitFilter = static function (): int {
            return 20;
        };
        $userWeeklyLimitFilter = static function (): int {
            return 40;
        };
        $ipLimitFilter = static function (): int {
            return 50;
        };
        $ipWindowFilter = static function (): int {
            return 10 * MINUTE_IN_SECONDS;
        };
        $ipDailyLimitFilter = static function (): int {
            return 500;
        };
        $ipWeeklyLimitFilter = static function (): int {
            return 1000;
        };

        add_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_window', $userWindowFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_window', $ipWindowFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);

        try {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userId, $ip);
            ll_tools_wordset_games_record_speaking_transcription_attempt($userId, $ip);
            $firstStatus = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($userId, $ip);
            $this->assertFalse((bool) ($firstStatus['limited'] ?? true));
            $this->assertSame(1, (int) ($firstStatus['user']['windows']['short']['attempts'] ?? 0));

            ll_tools_wordset_games_record_speaking_transcription_attempt($userId, $ip);
            $limitedStatus = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($userId, $ip);
            $this->assertTrue((bool) ($limitedStatus['limited'] ?? false));
            $this->assertSame('user', (string) ($limitedStatus['scope'] ?? ''));
            $this->assertSame('short', (string) ($limitedStatus['window_key'] ?? ''));
            $this->assertSame(2, (int) ($limitedStatus['user']['windows']['short']['attempts'] ?? 0));

            wp_set_current_user($userId);
            $_SERVER['REMOTE_ADDR'] = $ip;
            $_POST = [
                'nonce' => wp_create_nonce('ll_user_study'),
                'wordset_id' => $wordsetId,
            ];
            $_REQUEST = $_POST;

            $httpRequests = [];
            $httpFilter = static function ($preempt, $args, $url) use (&$httpRequests) {
                $httpRequests[] = [
                    'url' => (string) $url,
                    'args' => $args,
                ];

                return new WP_Error('unexpected_http', 'External HTTP call should not run for rate-limited speaking requests.');
            };
            add_filter('pre_http_request', $httpFilter, 10, 3);

            try {
                $response = $this->runJsonEndpoint(static function (): void {
                    ll_tools_wordset_games_transcribe_attempt_ajax();
                });
            } finally {
                remove_filter('pre_http_request', $httpFilter, 10);
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertFalse((bool) ($response['success'] ?? true));
            $this->assertSame('rate_limited', (string) (($response['data']['code'] ?? '')));
            $this->assertSame('user', (string) (($response['data']['scope'] ?? '')));
            $this->assertGreaterThan(0, (int) (($response['data']['retry_after'] ?? 0)));
            $this->assertSame([], $httpRequests);
        } finally {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userId, $ip);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_window', $userWindowFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_window', $ipWindowFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);
        }
    }

    public function test_speaking_transcription_rate_limit_tracks_shared_ip_usage_across_users(): void
    {
        $userOneId = self::factory()->user->create(['role' => 'subscriber']);
        $userTwoId = self::factory()->user->create(['role' => 'subscriber']);
        $ip = '198.51.100.42';

        $userLimitFilter = static function (): int {
            return 10;
        };
        $userWindowFilter = static function (): int {
            return 5 * MINUTE_IN_SECONDS;
        };
        $userDailyLimitFilter = static function (): int {
            return 50;
        };
        $userWeeklyLimitFilter = static function (): int {
            return 100;
        };
        $ipLimitFilter = static function (): int {
            return 2;
        };
        $ipWindowFilter = static function (): int {
            return 10 * MINUTE_IN_SECONDS;
        };
        $ipDailyLimitFilter = static function (): int {
            return 100;
        };
        $ipWeeklyLimitFilter = static function (): int {
            return 200;
        };

        add_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_window', $userWindowFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_window', $ipWindowFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);

        try {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userOneId, $ip);
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userTwoId, $ip);

            ll_tools_wordset_games_record_speaking_transcription_attempt($userOneId, $ip);
            $firstStatus = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($userOneId, $ip);
            $this->assertFalse((bool) ($firstStatus['limited'] ?? true));
            $this->assertSame(1, (int) ($firstStatus['ip']['windows']['short']['attempts'] ?? 0));

            ll_tools_wordset_games_record_speaking_transcription_attempt($userTwoId, $ip);
            $secondStatus = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($userTwoId, $ip);
            $this->assertTrue((bool) ($secondStatus['limited'] ?? false));
            $this->assertSame('ip', (string) ($secondStatus['scope'] ?? ''));
            $this->assertSame('short', (string) ($secondStatus['window_key'] ?? ''));
            $this->assertSame(1, (int) ($secondStatus['user']['windows']['short']['attempts'] ?? 0));
            $this->assertSame(2, (int) ($secondStatus['ip']['windows']['short']['attempts'] ?? 0));
        } finally {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userOneId, $ip);
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userTwoId, $ip);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_window', $userWindowFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_window', $ipWindowFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);
        }
    }

    public function test_speaking_transcription_rate_limit_applies_daily_window_for_user(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $ip = '198.51.100.77';

        $userLimitFilter = static function (): int {
            return 20;
        };
        $userDailyLimitFilter = static function (): int {
            return 2;
        };
        $userWeeklyLimitFilter = static function (): int {
            return 50;
        };
        $ipLimitFilter = static function (): int {
            return 100;
        };
        $ipDailyLimitFilter = static function (): int {
            return 200;
        };
        $ipWeeklyLimitFilter = static function (): int {
            return 500;
        };

        add_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);

        try {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userId, $ip);

            ll_tools_wordset_games_record_speaking_transcription_attempt($userId, $ip);
            $firstStatus = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($userId, $ip);
            $this->assertFalse((bool) ($firstStatus['limited'] ?? true));
            $this->assertSame(1, (int) ($firstStatus['user']['windows']['daily']['attempts'] ?? 0));

            ll_tools_wordset_games_record_speaking_transcription_attempt($userId, $ip);
            $secondStatus = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($userId, $ip);
            $this->assertTrue((bool) ($secondStatus['limited'] ?? false));
            $this->assertSame('user', (string) ($secondStatus['scope'] ?? ''));
            $this->assertSame('daily', (string) ($secondStatus['window_key'] ?? ''));
            $this->assertSame(2, (int) ($secondStatus['user']['windows']['daily']['attempts'] ?? 0));
            $this->assertGreaterThan(0, (int) ($secondStatus['retry_after'] ?? 0));
        } finally {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userId, $ip);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);
        }
    }

    public function test_speaking_transcription_rate_limit_applies_weekly_window_for_shared_ip(): void
    {
        $userOneId = self::factory()->user->create(['role' => 'subscriber']);
        $userTwoId = self::factory()->user->create(['role' => 'subscriber']);
        $ip = '198.51.100.88';

        $userLimitFilter = static function (): int {
            return 100;
        };
        $userDailyLimitFilter = static function (): int {
            return 100;
        };
        $userWeeklyLimitFilter = static function (): int {
            return 100;
        };
        $ipLimitFilter = static function (): int {
            return 100;
        };
        $ipDailyLimitFilter = static function (): int {
            return 100;
        };
        $ipWeeklyLimitFilter = static function (): int {
            return 2;
        };

        add_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
        add_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);

        try {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userOneId, $ip);
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userTwoId, $ip);

            ll_tools_wordset_games_record_speaking_transcription_attempt($userOneId, $ip);
            $firstStatus = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($userOneId, $ip);
            $this->assertFalse((bool) ($firstStatus['limited'] ?? true));
            $this->assertSame(1, (int) ($firstStatus['ip']['windows']['weekly']['attempts'] ?? 0));

            ll_tools_wordset_games_record_speaking_transcription_attempt($userTwoId, $ip);
            $secondStatus = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($userTwoId, $ip);
            $this->assertTrue((bool) ($secondStatus['limited'] ?? false));
            $this->assertSame('ip', (string) ($secondStatus['scope'] ?? ''));
            $this->assertSame('weekly', (string) ($secondStatus['window_key'] ?? ''));
            $this->assertSame(2, (int) ($secondStatus['ip']['windows']['weekly']['attempts'] ?? 0));
            $this->assertGreaterThan(0, (int) ($secondStatus['retry_after'] ?? 0));
        } finally {
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userOneId, $ip);
            ll_tools_wordset_games_reset_speaking_transcription_rate_limit($userTwoId, $ip);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_limit', $userLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_daily_limit', $userDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', $userWeeklyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_limit', $ipLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', $ipDailyLimitFilter);
            remove_filter('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', $ipWeeklyLimitFilter);
        }
    }

    public function test_speaking_score_treats_capitalization_only_text_differences_as_exact_matches(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Speaking Case Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Speaking Case Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'hosted_api');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_text');

        $wordId = $this->createWordWithGameMedia(
            'Speaking Case Word',
            'Speaking Case Prompt',
            $categoryId,
            $wordsetId,
            true,
            ['isolation' => 'Her']
        );

        wp_set_current_user($userId);

        $result = ll_tools_wordset_games_score_speaking_transcript($wordsetId, $wordId, 'her', 'recording_text');

        $this->assertIsArray($result);
        $this->assertSame('right', (string) ($result['bucket'] ?? ''));
        $this->assertSame(100.0, (float) ($result['score'] ?? 0.0));
        $this->assertSame('her', (string) ($result['normalized_target_text'] ?? ''));
        $this->assertSame('her', (string) ($result['normalized_transcript_text'] ?? ''));
    }

    public function test_best_speaking_match_scores_active_words_and_returns_no_match_for_distant_transcripts(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Speaking Match Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Speaking Match Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_ENDPOINT_META_KEY, 'http://127.0.0.1:8765/transcribe');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_TARGET_META_KEY, 'recording_ipa');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'local_browser');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_ipa');

        $targetWordId = $this->createWordWithGameMedia(
            'Speaking Match Target',
            'Target Prompt',
            $categoryId,
            $wordsetId,
            true,
            ['isolation' => 'Target isolation']
        );
        $distractorWordId = $this->createWordWithGameMedia(
            'Speaking Match Distractor',
            'Distractor Prompt',
            $categoryId,
            $wordsetId,
            true,
            ['isolation' => 'Distractor isolation']
        );

        foreach ([
            $targetWordId => 'aqa',
            $distractorWordId => 'rʉɛ',
        ] as $wordId => $ipa) {
            $audioPosts = get_posts([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $wordId,
                'posts_per_page' => -1,
            ]);
            $this->assertNotEmpty($audioPosts);
            foreach ($audioPosts as $audioPost) {
                $this->assertInstanceOf(WP_Post::class, $audioPost);
                update_post_meta((int) $audioPost->ID, 'recording_ipa', $ipa);
            }
        }

        wp_set_current_user($userId);

        $unpublishedId = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        $unavailable = ll_tools_wordset_games_score_speaking_transcript($wordsetId, $unpublishedId, 'aka', 'recording_ipa');
        $this->assertWPError($unavailable);
        $this->assertSame('invalid_word', $unavailable->get_error_code());

        $match = ll_tools_wordset_games_score_best_speaking_match($wordsetId, [$unpublishedId, $targetWordId, $distractorWordId], 'aka', 'recording_ipa');
        $this->assertIsArray($match);
        $this->assertSame(2, $match['candidate_count']);
        $this->assertTrue((bool) ($match['matched'] ?? false));
        $this->assertSame($targetWordId, (int) ($match['word_id'] ?? 0));
        $this->assertSame('right', (string) ($match['bucket'] ?? ''));

        $noMatch = ll_tools_wordset_games_score_best_speaking_match($wordsetId, [$targetWordId, $distractorWordId], 'zzz', 'recording_ipa');
        $this->assertIsArray($noMatch);
        $this->assertFalse((bool) ($noMatch['matched'] ?? true));
        $this->assertSame('wrong', (string) ($noMatch['bucket'] ?? ''));
    }

    public function test_ipa_similarity_score_gives_partial_credit_to_nearby_sounds(): void
    {
        $nearVowelScore = ll_tools_wordset_games_similarity_score('rʉɛ', 'rwɨ', 'recording_ipa');
        $farVowelScore = ll_tools_wordset_games_similarity_score('rʉɛ', 'saq', 'recording_ipa');
        $nearPlaceScore = ll_tools_wordset_games_similarity_score('aqa', 'aka', 'recording_ipa');
        $farPlaceScore = ll_tools_wordset_games_similarity_score('aqa', 'ata', 'recording_ipa');

        $this->assertGreaterThan(65.0, $nearVowelScore);
        $this->assertGreaterThan($farVowelScore, $nearVowelScore);
        $this->assertSame('close', ll_tools_wordset_games_score_bucket($nearVowelScore));

        $this->assertGreaterThan(80.0, $nearPlaceScore);
        $this->assertGreaterThan($farPlaceScore, $nearPlaceScore);
        $this->assertSame('right', ll_tools_wordset_games_score_bucket($nearPlaceScore));
    }

    /**
     * @return array{
     *   user_id:int,
     *   wordset_id:int,
     *   eligible_word_ids:int[],
     *   missing_image_word_id:int,
     *   sentence_only_word_id:int,
     *   mastered_word_id:int,
     *   new_word_id:int,
     *   out_of_scope_word_id:int
     * }
     */
    private function createGamesFixture(int $eligibleCount): array
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);

        $wordset = wp_insert_term('Games Fixture Wordset ' . wp_generate_password(6, false), 'wordset');
        $otherWordset = wp_insert_term('Games Fixture Other Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Games Fixture Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($otherWordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($otherWordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        delete_term_meta($wordsetId, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        $otherWordsetId = (int) $otherWordset['term_id'];
        $categoryId = (int) $category['term_id'];

        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId);

        $eligibleWordIds = [];
        for ($index = 1; $index <= $eligibleCount; $index++) {
            $recordingMap = match ((($index - 1) % 5) + 1) {
                1 => ['question' => 'Eligible question ' . $index],
                2 => ['isolation' => 'Eligible isolation ' . $index],
                3 => ['introduction' => 'Eligible introduction ' . $index],
                4 => ['question' => 'Eligible question ' . $index, 'isolation' => 'Eligible isolation ' . $index],
                default => ['isolation' => 'Eligible isolation ' . $index, 'introduction' => 'Eligible introduction ' . $index],
            };
            $wordId = $this->createWordWithGameMedia(
                'Eligible Game Word ' . $index,
                'Eligible Translation ' . $index,
                $categoryId,
                $wordsetId,
                true,
                $recordingMap
            );
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 3,
                'coverage_practice' => 3,
                'correct_clean' => 1,
                'incorrect' => 1,
                'lapse_count' => 1,
                'stage' => 1,
            ]);
            $eligibleWordIds[] = $wordId;
        }

        $missingImageWordId = $this->createWordWithGameMedia(
            'Missing Image Word',
            'Missing Image Translation',
            $categoryId,
            $wordsetId,
            false,
            ['isolation' => 'Missing image']
        );
        $this->seedWordProgressRow($userId, $missingImageWordId, $categoryId, $wordsetId, [
            'total_coverage' => 2,
            'coverage_practice' => 2,
            'correct_clean' => 1,
            'incorrect' => 1,
            'stage' => 1,
        ]);

        $sentenceOnlyWordId = $this->createWordWithGameMedia(
            'Sentence Only Word',
            'Sentence Only Translation',
            $categoryId,
            $wordsetId,
            true,
            ['sentence' => 'Sentence only']
        );
        $this->seedWordProgressRow($userId, $sentenceOnlyWordId, $categoryId, $wordsetId, [
            'total_coverage' => 2,
            'coverage_practice' => 2,
            'correct_clean' => 1,
            'incorrect' => 1,
            'stage' => 1,
        ]);

        $masteredWordId = $this->createWordWithGameMedia(
            'Mastered Word',
            'Mastered Translation',
            $categoryId,
            $wordsetId,
            true,
            ['isolation' => 'Mastered']
        );
        $this->seedWordProgressRow($userId, $masteredWordId, $categoryId, $wordsetId, [
            'total_coverage' => 6,
            'coverage_practice' => 6,
            'correct_clean' => 4,
            'incorrect' => 0,
            'lapse_count' => 0,
            'stage' => 6,
        ]);

        $newWordId = $this->createWordWithGameMedia(
            'New Word',
            'New Translation',
            $categoryId,
            $wordsetId,
            true,
            ['isolation' => 'New word']
        );

        $outOfScopeWordId = $this->createWordWithGameMedia(
            'Other Wordset Word',
            'Other Wordset Translation',
            $categoryId,
            $otherWordsetId,
            true,
            ['isolation' => 'Other wordset']
        );
        $this->seedWordProgressRow($userId, $outOfScopeWordId, $categoryId, $otherWordsetId, [
            'total_coverage' => 2,
            'coverage_practice' => 2,
            'correct_clean' => 1,
            'incorrect' => 1,
            'stage' => 1,
        ]);

        return [
            'user_id' => $userId,
            'wordset_id' => $wordsetId,
            'category_id' => $categoryId,
            'eligible_word_ids' => $eligibleWordIds,
            'missing_image_word_id' => $missingImageWordId,
            'sentence_only_word_id' => $sentenceOnlyWordId,
            'mastered_word_id' => $masteredWordId,
            'new_word_id' => $newWordId,
            'out_of_scope_word_id' => $outOfScopeWordId,
        ];
    }

    /**
     * @return array{
     *   user_id:int,
     *   wordset_id:int,
     *   category_id:int,
     *   eligible_word_ids:int[]
     * }
     */
    private function createSpeakingGamesFixture(int $eligibleCount): array
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);

        $wordset = wp_insert_term('Speaking Launch Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Speaking Launch Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];

        update_term_meta($categoryId, 'll_quiz_prompt_type', 'audio');
        update_term_meta($categoryId, 'll_quiz_option_type', 'image');
        $this->setCategoryEnabledGames($categoryId, ['speaking-practice', 'speaking-stack']);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_ENDPOINT_META_KEY, 'http://127.0.0.1:8765/transcribe');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_TARGET_META_KEY, 'recording_ipa');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'local_browser');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_ipa');

        $eligibleWordIds = [];
        for ($index = 1; $index <= $eligibleCount; $index++) {
            $wordId = $this->createWordWithGameMedia(
                'Speaking Launch Word ' . $index,
                'Speaking Launch Translation ' . $index,
                $categoryId,
                $wordsetId,
                true,
                ['isolation' => 'Speaking launch isolation ' . $index]
            );
            $audioPosts = get_posts([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $wordId,
                'posts_per_page' => -1,
            ]);
            $this->assertNotEmpty($audioPosts);
            foreach ($audioPosts as $audioPost) {
                $this->assertInstanceOf(WP_Post::class, $audioPost);
                update_post_meta((int) $audioPost->ID, 'recording_ipa', 'speaking launch ipa ' . $index);
            }
            $this->seedWordProgressRow($userId, $wordId, $categoryId, $wordsetId, [
                'total_coverage' => 6,
                'coverage_practice' => 6,
                'correct_clean' => 4,
                'incorrect' => 0,
                'lapse_count' => 0,
                'stage' => 6,
            ]);
            $eligibleWordIds[] = $wordId;
        }

        return [
            'user_id' => $userId,
            'wordset_id' => $wordsetId,
            'category_id' => $categoryId,
            'eligible_word_ids' => $eligibleWordIds,
        ];
    }

    /**
     * @param string[]|null $games
     */
    private function setCategoryEnabledGames(int $categoryId, ?array $games = null): void
    {
        $games = $games ?? (
            function_exists('ll_tools_get_category_default_enabled_game_slugs')
                ? ll_tools_get_category_default_enabled_game_slugs()
                : ['space-shooter', 'bubble-pop', 'unscramble', 'speaking-practice', 'speaking-stack']
        );
        $normalizedGames = function_exists('ll_tools_normalize_category_enabled_games')
            ? ll_tools_normalize_category_enabled_games($games)
            : array_values(array_unique(array_filter(array_map('sanitize_key', $games))));

        update_term_meta($categoryId, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, $normalizedGames);
    }

    /**
     * @param array<string,string> $recordingTypes
     */
    private function createWordWithGameMedia(
        string $title,
        string $translation,
        int $categoryId,
        int $wordsetId,
        bool $withImage,
        array $recordingTypes,
        int $attachmentId = 0
    ): int {
        $categoryId = $this->resolveEffectiveCategoryId($categoryId, $wordsetId);
        $wordId = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title . ' ' . wp_generate_password(4, false),
        ]);

        wp_set_post_terms($wordId, [$categoryId], 'word-category', false);
        wp_set_post_terms($wordId, [$wordsetId], 'wordset', false);
        update_post_meta($wordId, 'word_translation', $translation);

        if ($withImage) {
            if ($attachmentId <= 0) {
                $attachmentId = $this->createImageAttachment(sanitize_title($title) . '.jpg');
            }
            set_post_thumbnail($wordId, (int) $attachmentId);
        }

        foreach ($recordingTypes as $slug => $recordingText) {
            $this->ensureRecordingTypeTerm($slug);
            $audioPostId = self::factory()->post->create([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $wordId,
                'post_title' => 'Audio ' . $slug . ' ' . $title,
            ]);
            update_post_meta($audioPostId, 'audio_file_path', '/wp-content/uploads/' . sanitize_title($title) . '-' . $slug . '.mp3');
            update_post_meta($audioPostId, 'recording_text', $recordingText);
            wp_set_post_terms($audioPostId, [$slug], 'recording_type', false);
        }

        return (int) $wordId;
    }

    /**
     * @return array{user_id:int,wordset_id:int,category_id:int,word_ids:int[]}
     */
    private function createLineupFixture(
        string $wordsetLanguage,
        ?string $categoryDirection = null,
        int $wordCount = 3,
        ?array $enabledGames = null
    ): array
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Lineup Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Lineup Category ' . wp_generate_password(6, false), 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];

        update_term_meta($wordsetId, 'll_language', $wordsetLanguage);
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($categoryId, 'll_quiz_option_type', 'text_title');
        if ($categoryDirection !== null) {
            update_term_meta($categoryId, 'll_category_lineup_direction', $categoryDirection);
        }
        if ($enabledGames !== null) {
            $this->setCategoryEnabledGames($categoryId, $enabledGames);
        }

        $wordIds = [];
        for ($index = 1; $index <= $wordCount; $index++) {
            $wordIds[] = $this->createWordWithGameMedia(
                'Lineup Word ' . $index,
                'Lineup Translation ' . $index,
                $categoryId,
                $wordsetId,
                false,
                []
            );
        }
        foreach ($wordIds as $id) {
            $this->seedWordProgressRow($userId, $id, $categoryId, $wordsetId, ['total_coverage' => 1]);
        }

        return [
            'user_id' => $userId,
            'wordset_id' => $wordsetId,
            'category_id' => $categoryId,
            'word_ids' => $wordIds,
        ];
    }

    /**
     * @return array{user_id:int,wordset_id:int,category_id:int,word_ids:int[]}
     */
    private function createUnscrambleFixture(
        bool $withImage,
        string $translationPrefix = 'Unscramble Translation',
        int $wordCount = 5,
        ?array $enabledGames = null
    ): array {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        $wordset = wp_insert_term('Unscramble Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Hayvanlar 1', 'word-category');

        $this->assertFalse(is_wp_error($wordset));
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);

        $wordsetId = (int) $wordset['term_id'];
        $categoryId = (int) $category['term_id'];

        update_term_meta($wordsetId, 'll_language', 'he');
        update_term_meta($categoryId, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($categoryId, 'll_quiz_option_type', 'text_title');
        if ($enabledGames !== null) {
            $this->setCategoryEnabledGames($categoryId, $enabledGames);
        }

        $wordIds = [];
        for ($index = 1; $index <= $wordCount; $index++) {
            $wordIds[] = $this->createWordWithGameMedia(
                'Word ' . $index,
                $translationPrefix === '' ? '' : ($translationPrefix . ' ' . $index),
                $categoryId,
                $wordsetId,
                $withImage,
                []
            );
        }

        return [
            'user_id' => $userId,
            'wordset_id' => $wordsetId,
            'category_id' => $categoryId,
            'word_ids' => $wordIds,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $words
     * @return int[]
     */
    private function extractLineupSequenceWordIds(array $words): array
    {
        return array_values(array_filter(array_map(static function ($word): int {
            return is_array($word) ? (int) ($word['id'] ?? 0) : 0;
        }, $words), static function (int $wordId): bool {
            return $wordId > 0;
        }));
    }

    private function createImageAttachment(string $filename): int
    {
        $attachmentId = self::factory()->post->create([
            'post_type' => 'attachment',
            'post_mime_type' => 'image/jpeg',
            'post_status' => 'inherit',
            'post_title' => $filename,
        ]);

        update_post_meta($attachmentId, '_wp_attached_file', '2026/03/' . $filename);

        return (int) $attachmentId;
    }

    private function busyPicturesScene(array $wordIds): array
    {
        $imageId = $this->createImageAttachment('busy-pictures.jpg');
        wp_update_attachment_metadata($imageId, ['width' => 1536, 'height' => 1024, 'file' => '2026/03/busy-pictures.jpg']);
        $targets = [];
        foreach ($wordIds as $index => $wordId) {
            $targets[] = ['word_id' => $wordId, 'box' => [2.5 + 11 * ($index % 9), 4.75 + 18 * intdiv($index, 9), 8.5, 18]];
        }
        return ['id' => 'garden', 'titles' => ['en' => 'Garden', 'tr' => 'Bahçe'], 'image_id' => $imageId, 'targets' => $targets];
    }

    private function createAnimatedWebpAttachment(string $filename): int
    {
        $uploads = wp_upload_dir();
        $this->assertIsArray($uploads);

        $subdir = '/2026/03';
        $basedir = rtrim((string) ($uploads['basedir'] ?? ''), '/\\');
        $targetDir = $basedir . $subdir;
        wp_mkdir_p($targetDir);

        $path = $targetDir . '/' . ltrim($filename, '/');
        $bytes = "RIFF"
            . pack('V', 22)
            . "WEBP"
            . "ANIM"
            . pack('V', 6)
            . "\x00\x00\x00\x00\x00\x00"
            . "ANMF"
            . pack('V', 0);
        $this->assertNotFalse(file_put_contents($path, $bytes));

        $attachmentId = self::factory()->post->create([
            'post_type' => 'attachment',
            'post_mime_type' => 'image/webp',
            'post_status' => 'inherit',
            'post_title' => $filename,
        ]);

        update_post_meta($attachmentId, '_wp_attached_file', ltrim($subdir . '/' . $filename, '/'));

        return (int) $attachmentId;
    }

    private function ensureRecordingTypeTerm(string $slug): void
    {
        $existing = get_term_by('slug', $slug, 'recording_type');
        if ($existing instanceof WP_Term) {
            return;
        }

        $term = wp_insert_term(ucwords(str_replace('-', ' ', $slug)), 'recording_type', ['slug' => $slug]);
        $this->assertFalse(is_wp_error($term));
    }

    /**
     * @param array<string,int|string> $overrides
     */
    private function seedWordProgressRow(int $userId, int $wordId, int $categoryId, int $wordsetId, array $overrides): void
    {
        global $wpdb;
        $table = ll_tools_user_progress_table_names()['words'];
        $now = gmdate('Y-m-d H:i:s');
        $categoryId = $this->resolveEffectiveCategoryId($categoryId, $wordsetId);

        $data = array_merge([
            'user_id' => $userId,
            'word_id' => $wordId,
            'category_id' => $categoryId,
            'wordset_id' => $wordsetId,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'last_mode' => 'practice',
            'total_coverage' => 0,
            'coverage_learning' => 0,
            'coverage_practice' => 0,
            'coverage_listening' => 0,
            'coverage_gender' => 0,
            'coverage_self_check' => 0,
            'correct_clean' => 0,
            'correct_after_retry' => 0,
            'incorrect' => 0,
            'lapse_count' => 0,
            'stage' => 0,
            'updated_at' => $now,
        ], $overrides);

        $wpdb->replace($table, $data);
    }

    private function resolveEffectiveCategoryId(int $categoryId, int $wordsetId): int
    {
        if ($categoryId <= 0 || $wordsetId <= 0 || !function_exists('ll_tools_get_effective_category_id_for_wordset')) {
            return $categoryId;
        }

        $effectiveCategoryId = (int) ll_tools_get_effective_category_id_for_wordset($categoryId, $wordsetId, true);
        return $effectiveCategoryId > 0 ? $effectiveCategoryId : $categoryId;
    }

    private function createServerSideSpeakingRateLimitWordset(string $label): int
    {
        $wordset = wp_insert_term($label . ' ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);

        $wordsetId = (int) $wordset['term_id'];
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, 1);
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'hosted_api');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_ACCESS_META_KEY, 'learners');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_text');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_TRANSCRIPTION_PROVIDER_META_KEY, 'hosted_api');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_ENDPOINT_META_KEY, 'https://example.test/transcribe');
        update_term_meta($wordsetId, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_TARGET_META_KEY, 'recording_text');

        return $wordsetId;
    }

    private function runJsonEndpoint(callable $callback): array
    {
        $dieHandler = static function (): void {
            throw new RuntimeException('wp_die');
        };
        $dieFilter = static function () use ($dieHandler) {
            return $dieHandler;
        };
        $doingAjaxFilter = static function (): bool {
            return true;
        };
        $status = 0;
        $statusHeaderFilter = static function ($statusHeader, $code) use (&$status) {
            $status = (int) $code;
            return $statusHeader;
        };

        add_filter('wp_die_handler', $dieFilter);
        add_filter('wp_die_ajax_handler', $dieFilter);
        add_filter('wp_doing_ajax', $doingAjaxFilter);
        add_filter('status_header', $statusHeaderFilter, 10, 2);
        $headersBefore = function_exists('headers_list') ? headers_list() : [];

        ob_start();
        try {
            $callback();
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_handler', $dieFilter);
            remove_filter('wp_die_ajax_handler', $dieFilter);
            remove_filter('wp_doing_ajax', $doingAjaxFilter);
            remove_filter('status_header', $statusHeaderFilter, 10);
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected JSON response payload.');
        if (function_exists('headers_list')) {
            $headersAfter = headers_list();
            $newHeaders = array_values(array_diff($headersAfter, $headersBefore));
            foreach ($newHeaders as $headerLine) {
                if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', (string) $headerLine, $matches)) {
                    $status = (int) $matches[1];
                    break;
                }
                if (preg_match('/^Status:\s+(\d{3})\b/', (string) $headerLine, $matches)) {
                    $status = (int) $matches[1];
                    break;
                }
            }
        }
        if ($status === 0) {
            $status = (int) http_response_code();
        }
        $decoded['status'] = $status;
        return $decoded;
    }
}
