<?php
declare(strict_types=1);

final class OfflineAppExportTest extends LL_Tools_TestCase
{
    public function test_android_package_metadata_is_buildable_for_new_and_resumed_exports(): void
    {
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset', 'slug' => 'fixture.quiz']);
        $this->assertSame('app_cards.app2026', ll_tools_offline_app_sanitize_app_id_suffix('_cards.2026', $wordset));
        $this->assertSame('language.quiz_2', ll_tools_offline_app_sanitize_app_id_suffix('language.quiz_2', $wordset));
        $this->assertSame(2147483647, ll_tools_offline_app_version_code('0002147483647'));
        $this->assertSame(1, ll_tools_offline_app_version_code(null));
        foreach (['0', '12abc', '1.5', '2e3', '2147483648', [1]] as $value) {
            $request = ['ll_offline_wordset_id' => $wordset->term_id, 'll_offline_version_code' => $value];
            foreach ([
                ll_tools_offline_app_parse_export_request($request),
                ll_tools_offline_app_export_prepare_job($request),
                ll_tools_build_offline_app_bundle(['wordset_id' => $wordset->term_id, 'version_code' => $value]),
                ll_tools_offline_app_export_build_payload(['options' => ['wordset_id' => $wordset->term_id, 'version_code' => $value]]),
            ] as $result) {
                $this->assertWPError($result);
                $this->assertSame('ll_tools_offline_app_invalid_version_code', $result->get_error_code());
            }
        }
    }
    private const ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAoMBgQf4xX0AAAAASUVORK5CYII=';

    public function test_web_bundle_staging_refuses_unwritable_data_and_shell_destinations(): void
    {
        foreach ([
            'data/offline-data.js' => 'll_tools_offline_app_payload_write_failed',
            'index.html' => 'll_tools_offline_app_template_failed',
        ] as $blocked_path => $expected_code) {
            $www_dir = trailingslashit(get_temp_dir()) . 'll-tools-offline-write-' . wp_generate_uuid4();
            $this->assertTrue(wp_mkdir_p($www_dir . '/' . $blocked_path));
            try {
                $result = ll_tools_offline_app_stage_web_bundle($www_dir, [], [], [], [], []);
                $this->assertWPError($result);
                $this->assertSame($expected_code, $result->get_error_code());
                if ($blocked_path === 'data/offline-data.js') {
                    $this->assertFileDoesNotExist($www_dir . '/index.html');
                }
            } finally {
                ll_tools_rrmdir($www_dir);
            }
        }
    }

    public function test_direct_bundle_and_resumable_writer_render_the_same_shell_and_runtime_order(): void
    {
        $root = trailingslashit(get_temp_dir()) . 'll-tools-offline-parity-' . wp_generate_uuid4();
        $direct_dir = $root . '/direct';
        $job_dir = $root . '/job';
        $this->assertTrue(wp_mkdir_p($direct_dir));
        $this->assertTrue(wp_mkdir_p($job_dir));
        $payload = ['app' => ['title' => 'Runtime parity'], 'flashcards' => ['quiz_mode' => 'listening', 'sortLocale' => 'fr_FR']];
        try {
            $this->assertTrue(ll_tools_offline_app_stage_web_bundle($direct_dir, $payload, [], [], ['Fixture warning'], []));
            $this->assertTrue(ll_tools_offline_app_export_write_shell($job_dir, $payload, ['Fixture warning'], []));
            $html = (string) file_get_contents($direct_dir . '/index.html');
            $this->assertSame($html, file_get_contents($job_dir . '/index.html'));
            $this->assertStringContainsString('<html lang="fr-FR"', $html);
            $this->assertMatchesRegularExpression(
                '~src="\./data/offline-data\.js".*?window\.llToolsFlashcardsData\s*=.*?window\.llToolsFlashcardsMessages\s*=.*?src="\./plugin/js/flashcard-widget/~s',
                $html
            );
            preg_match_all('/<(?:script|link)\b[^>]*(?:src|href)="(\.\/[^\"]+)"/', $html, $matches);
            $this->assertNotEmpty($matches[1]);
            foreach ($matches[1] as $reference) {
                $this->assertFileExists($direct_dir . '/' . substr($reference, 2), 'Shell asset must be staged: ' . $reference);
            }
            $score_position = strpos($html, 'src="./app/speaking-score.js"');
            $bootstrap_position = strpos($html, 'src="./app/offline-app.js"');
            $this->assertNotFalse($score_position);
            $this->assertNotFalse($bootstrap_position);
            $this->assertLessThan($bootstrap_position, $score_position);
            $this->assertSame(
                file_get_contents(LL_TOOLS_BASE_PATH . 'offline-app/speaking-score.js'),
                file_get_contents($direct_dir . '/app/speaking-score.js')
            );
        } finally {
            ll_tools_rrmdir($root);
        }
    }

    public function test_offline_game_sequences_and_unscramble_prompts_use_only_packaged_media(): void
    {
        $word = ['id' => 42, 'title' => 'Answer', 'image' => 'https://source.invalid/picture.jpg',
            'audio' => 'https://source.invalid/clip.mp3', 'speaking_best_correct_audio_url' => 'https://source.invalid/clip.mp3'];
        $catalog = [
            'line-up' => ['sequences' => [['category_id' => 3, 'words' => [$word, ['id' => 99] + $word]]]],
            'unscramble' => ['words' => [$word + [
                'unscramble_prompt_type' => 'image', 'unscramble_prompt_image' => $word['image'], 'unscramble_answer_text' => 'Answer',
            ]]],
        ];
        $bundled = ['image' => './content/images/42.jpg', 'audio' => './content/audio/42.mp3', 'audio_files' => []];
        $direct = ll_tools_offline_app_rewrite_catalog_media($catalog, [42 => $bundled]);
        $root = trailingslashit(get_temp_dir()) . 'll-offline-game-media-' . wp_generate_uuid4();
        $this->assertTrue(wp_mkdir_p($root . '/word-lookup'));
        try {
            file_put_contents($root . '/word-lookup/42.json', wp_json_encode($bundled));
            $streamed = ll_tools_offline_app_export_rewrite_games_from_lookup(['catalog' => $catalog], ['job_dir' => $root]);
            $this->assertSame($direct, $streamed['catalog']);
            $this->assertStringNotContainsString('source.invalid', wp_json_encode($direct));
            $this->assertSame($bundled['audio'], $direct['line-up']['sequences'][0]['words'][0]['audio']);
            $this->assertSame('', $direct['line-up']['sequences'][0]['words'][1]['image']);
            $this->assertSame($bundled['image'], $direct['unscramble']['words'][0]['unscramble_prompt_image']);
        } finally {
            ll_tools_rrmdir($root);
        }
    }

    public function test_primary_word_audio_is_packaged_when_alternate_recordings_are_absent(): void
    {
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
        $path = $this->create_audio_upload_file('offline-primary.mp3');
        update_post_meta($audio, 'audio_file_path', $path);
        $registry = ['audio' => [], 'images' => []];
        $entries = [];
        $warnings = [];
        $rewritten = ll_tools_offline_app_rewrite_category_words(
            [['id' => $word, 'title' => 'Primary audio', 'audio' => ll_tools_resolve_audio_file_url($path)]],
            'Audio', ['prompt_type' => 'audio', 'option_type' => 'text_title'], $registry, $entries, $warnings
        );
        $this->assertCount(1, $rewritten);
        $this->assertSame('./' . $entries[0]['relative_path'], $rewritten[0]['audio']);
    }

    private function assertArchiveRuntimeAssets(ZipArchive $zip): void
    {
        $html = $zip->getFromName('www/index.html');
        $this->assertIsString($html);
        preg_match_all('/<(?:script|link)\b[^>]*(?:src|href)="(\.\/[^\"]+)"/', $html, $matches);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $reference) {
            $this->assertNotFalse($zip->locateName('www/' . substr($reference, 2)), 'Shell asset must be archived: ' . $reference);
        }
        $this->assertSame(
            file_get_contents(LL_TOOLS_BASE_PATH . 'offline-app/speaking-score.js'),
            $zip->getFromName('www/app/speaking-score.js')
        );
        $score_position = strpos($html, 'src="./app/speaking-score.js"');
        $bootstrap_position = strpos($html, 'src="./app/offline-app.js"');
        $this->assertNotFalse($score_position);
        $this->assertNotFalse($bootstrap_position);
        $this->assertLessThan($bootstrap_position, $score_position);
    }

    public function test_offline_app_export_capability_defaults_to_manage_options_but_can_be_filtered(): void
    {
        ll_tools_register_or_refresh_audio_recorder_role();

        $recorder_id = self::factory()->user->create(['role' => 'audio_recorder']);
        $admin_id = self::factory()->user->create(['role' => 'administrator']);

        wp_set_current_user($recorder_id);
        $this->assertSame('manage_options', ll_tools_get_offline_app_export_capability());
        $this->assertFalse(ll_tools_current_user_can_offline_app_export());

        wp_set_current_user($admin_id);
        $this->assertTrue(ll_tools_current_user_can_offline_app_export());

        $filter = static function (): string {
            return 'view_ll_tools';
        };
        add_filter('ll_tools_offline_app_export_capability', $filter);

        try {
            wp_set_current_user($recorder_id);
            $this->assertSame('view_ll_tools', ll_tools_get_offline_app_export_capability());
            $this->assertTrue(ll_tools_current_user_can_offline_app_export());
        } finally {
            remove_filter('ll_tools_offline_app_export_capability', $filter);
        }
    }

    public function test_repeated_export_start_recovers_the_owned_checkpoint_and_contends_with_active_steps(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for offline export job coverage.');
        }
        $owner = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($owner);
        $wordset = wp_insert_term('Replayable offline start', 'wordset');
        $this->assertIsArray($wordset);
        $request = ['ll_offline_wordset_id' => $wordset['term_id'], 'll_offline_request_id' => wp_generate_uuid4()];
        $tokens = [];
        $lock = null;
        try {
            $start = ll_tools_offline_app_export_prepare_job($request);
            $this->assertIsArray($start);
            $token = $tokens[] = $start['token'];
            $lock = ll_tools_offline_app_export_acquire_job_lock($token);
            $this->assertIsResource($lock);
            $busy = ll_tools_offline_app_export_prepare_job($request);
            $this->assertWPError($busy);
            $this->assertSame('ll_tools_offline_app_job_busy', $busy->get_error_code());
            ll_tools_offline_app_export_release_job_lock($lock);

            $advanced = ll_tools_offline_app_export_run_step($token);
            $this->assertIsArray($advanced);
            $replay = ll_tools_offline_app_export_prepare_job($request);
            $this->assertSame($token, $replay['token']);
            $this->assertSame($advanced['status'], $replay['status']);
            $this->assertSame($advanced['progress'], $replay['progress']);

            $changed = ll_tools_offline_app_export_prepare_job($request + ['ll_offline_version_code' => 2]);
            $tokens[] = $changed['token'];
            $this->assertNotSame($token, $changed['token']);
            wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
            $other = ll_tools_offline_app_export_prepare_job($request);
            $tokens[] = $other['token'];
            $this->assertNotSame($token, $other['token']);
        } finally {
            ll_tools_offline_app_export_release_job_lock($lock);
            foreach ($tokens as $token) {
                ll_tools_offline_app_export_delete_job($token);
            }
        }
    }

    public function test_wordset_manager_export_starts_and_resumes_the_owned_bounded_job(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for offline export job coverage.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        $other_admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset = wp_insert_term('Manager Offline Wordset ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Manager Offline Category ' . wp_generate_password(6, false), 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Manager Offline Word',
        ]);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        update_post_meta($word_id, 'word_translation', 'Manager Offline Translation');

        $options = ll_tools_offline_app_get_wordset_category_options($wordset_id);
        $this->assertNotEmpty($options);
        $export_category_id = (int) ($options[0]['id'] ?? 0);
        $this->assertGreaterThan(0, $export_category_id);

        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);
        $request = [
            'll_wordset_manager_offline_wordset_id' => (string) $wordset_id,
            'll_wordset_manager_offline_nonce' => wp_create_nonce('ll_wordset_manager_offline_export_' . $wordset_id),
            'll_offline_wordset_id' => (string) $wordset_id,
            'll_offline_category_scope' => 'custom',
            'll_offline_category_ids' => [(string) $export_category_id],
            'll_offline_app_name' => 'Manager Offline App',
            'll_offline_version_name' => '1.0.0',
            'll_offline_version_code' => '1',
            'll_offline_app_id_suffix' => 'tests.manager.offline',
        ];

        $full_builder_started = false;
        $full_builder_listener = static function () use (&$full_builder_started): void {
            $full_builder_started = true;
        };
        add_action('ll_tools_offline_app_full_builder_started', $full_builder_listener);

        $token = '';
        $original_get = $_GET;
        try {
            $start = ll_tools_wordset_page_prepare_manager_offline_export_job($wordset_term, $request);
            $this->assertIsArray($start, is_wp_error($start) ? $start->get_error_message() : '');
            $this->assertSame('queued', (string) ($start['status'] ?? ''));
            $this->assertSame('categories', (string) ($start['phase'] ?? ''));
            $this->assertFalse($full_builder_started, 'The manager start request must not invoke the full bundle builder.');
            $token = (string) ($start['token'] ?? '');
            $this->assertNotSame('', $token);

            $step = ll_tools_wordset_page_continue_manager_offline_export_job($wordset_term, array_merge($request, [
                'll_wordset_manager_offline_job_token' => $token,
            ]));
            $this->assertIsArray($step, is_wp_error($step) ? $step->get_error_message() : '');
            $this->assertLessThanOrEqual(ll_tools_offline_app_export_category_batch_size(), (int) (($step['batch'] ?? [])['categories'] ?? 0));
            $this->assertFalse($full_builder_started, 'The manager continuation must use the bounded job step.');

            wp_set_current_user($other_admin_id);
            $foreign_job = ll_tools_wordset_page_get_manager_offline_export_job($token, $wordset_id);
            $this->assertWPError($foreign_job);
            $this->assertSame('ll_tools_offline_app_job_forbidden', $foreign_job->get_error_code());

            wp_set_current_user($admin_id);
            $_GET['ll_offline_job'] = $token;
            $html = ll_tools_wordset_page_render_settings_offline_app_tool(
                $wordset_term,
                $wordset_id,
                '',
                $options,
                true
            );
            $this->assertStringContainsString('data-ll-wordset-offline-export-form', $html);
            $this->assertStringContainsString('name="ll_offline_category_scope" value="custom"', $html);
            $this->assertStringContainsString('data-ll-wordset-offline-export-job', $html);
            $this->assertStringContainsString('data-ll-wordset-offline-export-progress', $html);
            $this->assertStringContainsString('name="ll_wordset_manager_offline_job_token" value="' . esc_attr($token) . '"', $html);
            $this->assertTrue(wp_script_is('ll-wordset-offline-export-js', 'enqueued'));
            $this->assertTrue(wp_style_is('ll-wordset-offline-export-css', 'enqueued'));
            $localized = (string) wp_scripts()->get_data('ll-wordset-offline-export-js', 'data');
            $this->assertStringContainsString($token, $localized);
        } finally {
            $_GET = $original_get;
            wp_set_current_user($admin_id);
            remove_action('ll_tools_offline_app_full_builder_started', $full_builder_listener);
            wp_dequeue_script('ll-wordset-offline-export-js');
            wp_dequeue_style('ll-wordset-offline-export-css');
            if ($token !== '') {
                ll_tools_offline_app_export_delete_job($token);
            }
        }
    }

    public function test_offline_app_category_options_are_filtered_to_selected_wordset_content(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_a = wp_insert_term('Offline UI Wordset A ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_a));
        $this->assertIsArray($wordset_a);
        $wordset_a_id = (int) $wordset_a['term_id'];

        $wordset_b = wp_insert_term('Offline UI Wordset B ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_b));
        $this->assertIsArray($wordset_b);
        $wordset_b_id = (int) $wordset_b['term_id'];

        $category_a = wp_insert_term('Offline UI Category A ' . wp_generate_password(6, false), 'word-category');
        $this->assertFalse(is_wp_error($category_a));
        $this->assertIsArray($category_a);
        $category_a_id = (int) $category_a['term_id'];

        $category_b = wp_insert_term('Offline UI Category B ' . wp_generate_password(6, false), 'word-category');
        $this->assertFalse(is_wp_error($category_b));
        $this->assertIsArray($category_b);
        $category_b_id = (int) $category_b['term_id'];

        $category_draft_only = wp_insert_term('Offline UI Draft Only ' . wp_generate_password(6, false), 'word-category');
        $this->assertFalse(is_wp_error($category_draft_only));
        $this->assertIsArray($category_draft_only);
        $category_draft_only_id = (int) $category_draft_only['term_id'];

        $word_a = self::factory()->post->create([
            'post_type'   => 'words',
            'post_status' => 'draft',
            'post_title'  => 'Offline UI Word A',
        ]);
        wp_set_post_terms($word_a, [$category_a_id], 'word-category', false);
        wp_set_post_terms($word_a, [$wordset_a_id], 'wordset', false);
        wp_update_post([
            'ID'          => $word_a,
            'post_status' => 'publish',
        ]);

        $word_b = self::factory()->post->create([
            'post_type'   => 'words',
            'post_status' => 'draft',
            'post_title'  => 'Offline UI Word B',
        ]);
        wp_set_post_terms($word_b, [$category_b_id], 'word-category', false);
        wp_set_post_terms($word_b, [$wordset_b_id], 'wordset', false);
        wp_update_post([
            'ID'          => $word_b,
            'post_status' => 'publish',
        ]);

        $draft_word = self::factory()->post->create([
            'post_type'   => 'words',
            'post_status' => 'draft',
            'post_title'  => 'Offline UI Draft Word',
        ]);
        wp_set_post_terms($draft_word, [$category_draft_only_id], 'word-category', false);
        wp_set_post_terms($draft_word, [$wordset_a_id], 'wordset', false);

        $category_a_id = $this->getOfflineWordCategoryId($word_a) ?: $category_a_id;
        $category_b_id = $this->getOfflineWordCategoryId($word_b) ?: $category_b_id;
        $category_draft_only_id = $this->getOfflineWordCategoryId($draft_word) ?: $category_draft_only_id;
        $category_a_id = $this->applyOfflineWordsetCategoryConfig($category_a_id, $wordset_a_id, 'text_title', 'text_title');
        $category_b_id = $this->applyOfflineWordsetCategoryConfig($category_b_id, $wordset_b_id, 'text_title', 'text_title');
        $category_draft_only_id = $this->applyOfflineWordsetCategoryConfig($category_draft_only_id, $wordset_a_id, 'text_title', 'text_title');

        $options = ll_tools_offline_app_get_wordset_category_options($wordset_a_id);
        $option_ids = array_values(array_filter(array_map(static function ($row): int {
            return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        }, $options), static function (int $category_id): bool {
            return $category_id > 0;
        }));
        sort($option_ids, SORT_NUMERIC);

        $this->assertSame([$category_a_id], $option_ids);
    }

    public function test_offline_export_page_loads_categories_only_for_selected_wordset(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_ids = [];
        $category_names = [];
        foreach (range(1, 2) as $index) {
            $wordset_insert = wp_insert_term('Lazy Offline Wordset ' . $index, 'wordset');
            $category_insert = wp_insert_term('Lazy Offline Category ' . $index, 'word-category');
            $this->assertIsArray($wordset_insert);
            $this->assertIsArray($category_insert);
            $wordset_id = (int) $wordset_insert['term_id'];
            $category_id = (int) $category_insert['term_id'];
            $wordset_ids[] = $wordset_id;
            $category_names[] = (string) get_term($category_id, 'word-category')->name;

            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => 'Lazy Offline Word ' . $index,
            ]);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
            wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        }

        ob_start();
        ll_tools_render_offline_app_export_page();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('const categoriesByWordset = {};', $html);
        $this->assertStringContainsString('ll_tools_offline_app_export_categories', $html);
        $this->assertStringContainsString('data-ll-wordset-offline-export-resume', $html);
        $this->assertTrue(wp_script_is('ll-wordset-offline-export-js', 'enqueued'));
        foreach ($category_names as $category_name) {
            $this->assertStringNotContainsString($category_name, $html);
        }

        $_POST = [
            'nonce' => wp_create_nonce('ll_tools_offline_app_export_categories'),
            'wordset_id' => (string) $wordset_ids[0],
        ];
        $_REQUEST = $_POST;
        $response = $this->runJsonEndpoint(static function (): void {
            ll_tools_ajax_offline_app_export_categories();
        });

        $this->assertTrue((bool) ($response['success'] ?? false));
        $categories = (array) (($response['data'] ?? [])['categories'] ?? []);
        $this->assertCount(1, $categories);
        $this->assertSame($category_names[0], (string) ($categories[0]['name'] ?? ''));
    }

    public function test_offline_app_export_bundles_effective_word_image_when_word_lacks_thumbnail(): void
    {
        $wordset = wp_insert_term('Offline Effective Image Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Offline Effective Image Category ' . wp_generate_password(6, false), 'word-category');
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        $attachment_id = $this->create_image_attachment('offline-effective-word-image.png');
        $word_image_id = self::factory()->post->create([
            'post_type'   => 'word_images',
            'post_status' => 'publish',
            'post_title'  => 'Offline Effective Image Source',
        ]);
        set_post_thumbnail($word_image_id, $attachment_id);
        wp_set_post_terms($word_image_id, [$category_id], 'word-category', false);

        $word_id = self::factory()->post->create([
            'post_type'   => 'words',
            'post_status' => 'publish',
            'post_title'  => 'Offline Effective Image Word',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, '_ll_autopicked_image_id', $word_image_id);
        delete_post_meta($word_id, '_thumbnail_id');

        $registry = ['images' => []];
        $entries = [];
        $warnings = [];
        $relative_image = ll_tools_offline_app_register_word_image_asset($word_id, $registry, $entries, $warnings);

        $this->assertNotSame('', $relative_image);
        $this->assertStringContainsString('./content/images/' . $attachment_id . '-', $relative_image);
        $this->assertCount(1, $entries);
        $this->assertSame([], $warnings);

        $preview = ll_tools_offline_app_build_launcher_preview([
            [
                'id' => $word_id,
                'title' => 'Offline Effective Image Word',
                'translation' => 'Offline effective translation',
                'image' => $relative_image,
            ],
        ]);

        $this->assertSame('image', (string) ($preview[0]['type'] ?? ''));
        $this->assertSame($relative_image, (string) ($preview[0]['url'] ?? ''));
    }

    public function test_offline_app_bundle_includes_shell_runtime_data_and_local_media(): void
    {
        $min_words_filter = static function (): int {
            return 1;
        };
        add_filter('ll_tools_quiz_min_words', $min_words_filter);

        try {
            $admin_id = self::factory()->user->create(['role' => 'administrator']);
            wp_set_current_user($admin_id);

            $wordset_term = wp_insert_term('Offline Bundle Wordset ' . wp_generate_password(6, false), 'wordset');
            $this->assertFalse(is_wp_error($wordset_term));
            $this->assertIsArray($wordset_term);
            $wordset_id = (int) $wordset_term['term_id'];
            update_term_meta($wordset_id, 'll_wordset_has_gender', '1');
            update_term_meta($wordset_id, 'll_language', 'Zazaki');

            $category_term = wp_insert_term('Offline Bundle Category ' . wp_generate_password(6, false), 'word-category');
            $this->assertFalse(is_wp_error($category_term));
            $this->assertIsArray($category_term);
            $category_id = (int) $category_term['term_id'];

            $recording_term = wp_insert_term('Isolation', 'recording_type', ['slug' => 'isolation']);
            if (is_wp_error($recording_term)) {
                $existing = get_term_by('slug', 'isolation', 'recording_type');
                $this->assertInstanceOf(WP_Term::class, $existing);
                $recording_type_id = (int) $existing->term_id;
            } else {
                $this->assertIsArray($recording_term);
                $recording_type_id = (int) $recording_term['term_id'];
            }

            $part_of_speech_term = wp_insert_term('Noun', 'part_of_speech', ['slug' => 'noun']);
            if (is_wp_error($part_of_speech_term)) {
                $existing_pos = get_term_by('slug', 'noun', 'part_of_speech');
                $this->assertInstanceOf(WP_Term::class, $existing_pos);
                $part_of_speech_id = (int) $existing_pos->term_id;
            } else {
                $this->assertIsArray($part_of_speech_term);
                $part_of_speech_id = (int) $part_of_speech_term['term_id'];
            }

            $image_attachment_id = $this->create_image_attachment('offline-export-word-image.png');

            $word_id = self::factory()->post->create([
                'post_type'   => 'words',
                'post_status' => 'draft',
                'post_title'  => 'Offline Export Word',
            ]);
            wp_set_post_terms($word_id, [$category_id], 'word-category', false);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
            wp_set_post_terms($word_id, [$part_of_speech_id], 'part_of_speech', false);
            set_post_thumbnail($word_id, $image_attachment_id);
            update_post_meta($word_id, 'word_translation', 'Offline Export Translation');
            update_post_meta($word_id, 'll_grammatical_gender', 'masculine');

            $audio_path = $this->create_audio_upload_file('offline-export-word.mp3');
            $audio_post_id = self::factory()->post->create([
                'post_type'   => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $word_id,
                'post_title'  => 'Offline Export Audio',
            ]);
            update_post_meta($audio_post_id, 'audio_file_path', $audio_path);
            update_post_meta($audio_post_id, 'recording_text', 'Offline Export Word');
            update_post_meta($audio_post_id, 'recording_ipa', 'ɔflaɪn');
            wp_set_post_terms($audio_post_id, [$recording_type_id], 'recording_type', false);

            update_term_meta($wordset_id, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_ENDPOINT_META_KEY, 'http://127.0.0.1:8765/transcribe');
            update_term_meta($wordset_id, LL_TOOLS_WORDSET_LOCAL_TRANSCRIPTION_TARGET_META_KEY, 'recording_ipa');
            update_term_meta($wordset_id, LL_TOOLS_WORDSET_SPEAKING_GAME_ENABLED_META_KEY, '1');
            update_term_meta($wordset_id, LL_TOOLS_WORDSET_SPEAKING_GAME_PROVIDER_META_KEY, 'local_browser');
            update_term_meta($wordset_id, LL_TOOLS_WORDSET_SPEAKING_GAME_TARGET_META_KEY, 'recording_ipa');
            $offline_stt_bundle_path = $this->create_offline_stt_bundle_dir('offline-stt-bundle');
            update_term_meta($wordset_id, LL_TOOLS_WORDSET_OFFLINE_STT_BUNDLE_PATH_META_KEY, $offline_stt_bundle_path);

            wp_update_post([
                'ID'          => $word_id,
                'post_status' => 'publish',
            ]);

            $category_id = $this->getOfflineWordCategoryId($word_id) ?: $category_id;
            $this->applyOfflineWordsetCategoryConfig($category_id, $wordset_id, 'audio', 'text_translation');

            for ($index = 2; $index <= 5; $index += 1) {
                $extra_word_id = $this->createPublishedOfflineBundleWord(
                    'Offline Export Word ' . $index,
                    'Offline Export Translation ' . $index,
                    $category_id,
                    $wordset_id,
                    $recording_type_id,
                    'offline-export-word-image-' . $index . '.png',
                    'offline-export-word-' . $index . '.mp3'
                );
                $extra_audio_posts = get_posts([
                    'post_type' => 'word_audio',
                    'post_status' => 'publish',
                    'post_parent' => $extra_word_id,
                    'posts_per_page' => 1,
                    'orderby' => 'ID',
                    'order' => 'DESC',
                    'suppress_filters' => true,
                    'no_found_rows' => true,
                ]);
                $this->assertNotEmpty($extra_audio_posts);
                $extra_audio_post = $extra_audio_posts[0] ?? null;
                $this->assertInstanceOf(WP_Post::class, $extra_audio_post);
                update_post_meta((int) $extra_audio_post->ID, 'recording_ipa', 'ɔflaɪn' . $index);
            }

            $term = get_term($category_id, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $term);
            $resolved_config = ll_tools_resolve_effective_category_quiz_config($term, 1, [$wordset_id]);
            $rows_with_wordset_scope = ll_get_words_by_category(
                (string) $term->name,
                'text_translation',
                [$wordset_id],
                [
                    'prompt_type' => 'audio',
                    'option_type' => 'text_translation',
                ]
            );
            $rows_with_resolved_config = ll_get_words_by_category(
                (string) $term->name,
                (string) ($resolved_config['option_type'] ?? 'text_translation'),
                [$wordset_id],
                $resolved_config
            );

            $this->assertSame(
                5,
                ll_get_words_by_category_count(
                    (string) $term->name,
                    'text_translation',
                    [$wordset_id],
                    [
                        'prompt_type' => 'audio',
                        'option_type' => 'text_translation',
                    ]
                ),
                'Expected the wordset-scoped category count helper to find the test word.'
            );
            $this->assertCount(
                5,
                $rows_with_wordset_scope,
                'Expected the wordset-scoped quiz rows to include the test word.'
            );
            $this->assertCount(5, $rows_with_resolved_config, 'Expected the resolved category config to preserve the test word.');

            $bundle = ll_tools_build_offline_app_bundle([
                'wordset_id'    => $wordset_id,
                'category_ids'  => [$category_id],
                'app_name'      => 'Offline Bundle App',
                'version_name'  => '1.2.3',
                'version_code'  => 7,
                'app_id_suffix' => 'tests.offline.bundle',
            ]);

            $this->assertFalse(is_wp_error($bundle), is_wp_error($bundle) ? $bundle->get_error_message() : '');
            $this->assertIsArray($bundle);

            $zip_path = (string) ($bundle['zip_path'] ?? '');
            $staging_dir = (string) ($bundle['staging_dir'] ?? '');
            $this->assertNotSame('', $zip_path);
            $this->assertFileExists($zip_path);

            try {
                $zip = new ZipArchive();
                $this->assertTrue($zip->open($zip_path) === true);

                $this->assertArchiveRuntimeAssets($zip);

                $this->assertNotFalse($zip->locateName('bundle-manifest.json'));
                $this->assertNotFalse($zip->locateName('README.txt'));
                $this->assertNotFalse($zip->locateName('www/index.html'));
                $this->assertNotFalse($zip->locateName('www/data/offline-data.js'));
                $this->assertNotFalse($zip->locateName('www/app/offline-app.js'));
                $this->assertNotFalse($zip->locateName('www/vendor/jquery/jquery.min.js'));
                $this->assertNotFalse($zip->locateName('www/plugin/js/flashcard-widget/loader.js'));
                $this->assertNotFalse($zip->locateName('www/plugin/js/wordset-games.js'));
                $this->assertNotFalse($zip->locateName('www/plugin/js/flashcard-widget/audio-visualizer.js'));
                $this->assertNotFalse($zip->locateName('www/plugin/js/flashcard-widget/modes/listening.js'));
                $this->assertNotFalse($zip->locateName('www/plugin/js/flashcard-widget/modes/self-check.js'));
                $this->assertNotFalse($zip->locateName('www/plugin/js/flashcard-widget/modes/gender.js'));
                $this->assertNotFalse($zip->locateName('www/plugin/js/self-check-shared.js'));
                $this->assertNotFalse($zip->locateName('www/plugin/css/wordset-games.css'));
                $this->assertNotFalse($zip->locateName('www/plugin/css/flashcard/mode-listening.css'));
                $this->assertNotFalse($zip->locateName('www/plugin/css/flashcard/mode-gender.css'));
                $this->assertNotFalse($zip->locateName('www/plugin/css/self-check-shared.css'));
                $this->assertNotFalse($zip->locateName('www/plugin/media/space-shooter-correct-hit.mp3'));
                $this->assertNotFalse($zip->locateName('www/plugin/media/space-shooter-wrong-hit.mp3'));
                $this->assertNotFalse($zip->locateName('www/plugin/media/bubble-pop.mp3'));
                $this->assertNotFalse($zip->locateName('www/plugin/media/game-preview-space-shooter-opening.webp'));
                $this->assertNotFalse($zip->locateName('www/plugin/media/game-preview-bubble-pop-opening.webp'));
                $this->assertNotFalse($zip->locateName('www/plugin/media/game-preview-bubble-pop-loop.webp'));
                $this->assertNotFalse($zip->locateName('www/plugin/media/game-preview-unscramble-opening.webp'));
                $this->assertNotFalse($zip->locateName('www/plugin/media/game-preview-unscramble-loop.webp'));

                $entry_names = [];
                for ($index = 0; $index < $zip->numFiles; $index++) {
                    $stat = $zip->statIndex($index);
                    if (is_array($stat) && isset($stat['name'])) {
                        $entry_names[] = (string) $stat['name'];
                    }
                }

                $offline_data = $zip->getFromName('www/data/offline-data.js');
                $this->assertIsString($offline_data);
                $this->assertSame(1, preg_match('/\Awindow\.llToolsOfflineData\s*=\s*(.+);\s*\z/s', $offline_data, $matches));
                $payload = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
                $offline_words = array_column($payload['flashcards']['firstCategoryData'], null, 'id');
                $self_check_reference = $offline_words[$word_id]['self_check_reference'] ?? null;
                $this->assertIsArray($self_check_reference);
                $this->assertSame('Offline Export Word', $self_check_reference['text']);
                $this->assertStringStartsWith('./content/audio/', $self_check_reference['url']);
                $this->assertNotFalse($zip->locateName('www/' . substr($self_check_reference['url'], 2)));
                $this->assertSame(
                    ll_tools_wordset_games_render_game_icon('space-shooter', 'll-wordset-game-card__icon-svg'),
                    $payload['games']['icons']['space-shooter']
                );
                $this->assertStringContainsString('"runtimeMode":"offline"', $offline_data);
                $this->assertStringContainsString('"availableModes":["learning","practice","listening","self-check","gender"]', $offline_data);
                $this->assertStringContainsString('"offlineSync":{"enabled":true', $offline_data);
                $this->assertStringContainsString('"loginAction":"ll_tools_offline_app_login"', $offline_data);
                $this->assertStringContainsString('"logoutAction":"ll_tools_offline_app_logout"', $offline_data);
                $this->assertStringContainsString('"syncAction":"ll_tools_offline_app_sync"', $offline_data);
                $this->assertStringContainsString('"queueFullLabel":"The sync queue is full.', $offline_data);
                $this->assertStringContainsString('admin-ajax.php', $offline_data);
                $this->assertStringContainsString('./content/images/', $offline_data);
                $this->assertStringContainsString('./content/audio/', $offline_data);
                $this->assertStringContainsString('"launcher":{"categories":[', $offline_data);
                $this->assertStringContainsString('"preview":[', $offline_data);
                $this->assertStringContainsString('"label":"Offline Export Translation', $offline_data);
                $this->assertStringContainsString('"preview_limit":4', $offline_data);
                $this->assertStringContainsString('"preview_aspect_ratio":"', $offline_data);
                $this->assertStringContainsString('"genderEnabled":true', $offline_data);
                $this->assertStringContainsString('"gender_supported":true', $offline_data);
                $this->assertStringContainsString('"genderOptions":["', $offline_data);
                $this->assertStringContainsString('"games":{', $offline_data);
                $this->assertStringContainsString('"casingLocale":"tr"', $offline_data);
                $this->assertStringContainsString('"runtimeMode":"offline"', $offline_data);
                $this->assertStringContainsString('"./plugin/media/space-shooter-correct-hit.mp3"', $offline_data);
                $this->assertStringContainsString('"./plugin/media/bubble-pop.mp3"', $offline_data);
                $this->assertStringContainsString('"./plugin/media/game-preview-space-shooter-opening.webp"', $offline_data);
                $this->assertStringContainsString('"./plugin/media/game-preview-bubble-pop-opening.webp"', $offline_data);
                $this->assertStringContainsString('"./plugin/media/game-preview-bubble-pop-loop.webp"', $offline_data);
                $this->assertSame('./plugin/media/game-preview-unscramble-opening.webp', $payload['games']['previewImages']['unscramble']);
                $this->assertSame('./plugin/media/game-preview-unscramble-loop.webp', $payload['games']['previewAnimations']['unscramble']);
                foreach (['busy-pictures' => 'busy-pictures-cow', 'speaking-stack' => 'speaking-stack-drop'] as $slug => $preview_stem) {
                    $poster = "media/game-preview-{$preview_stem}-opening.webp";
                    $clip = "media/game-preview-{$preview_stem}-loop.webp";
                    $this->assertNotFalse($zip->locateName('www/plugin/' . $poster));
                    $this->assertNotFalse($zip->locateName('www/plugin/' . $clip));
                    $this->assertSame('./plugin/' . $poster, $payload['games']['previewImages'][$slug]);
                    $this->assertSame('./plugin/' . $clip, $payload['games']['previewAnimations'][$slug]);
                }
                $this->assertStringNotContainsString('"speaking-practice":{"slug":"speaking-practice"', $offline_data);
                $this->assertStringNotContainsString('"speaking-stack":{"slug":"speaking-stack"', $offline_data);
                $this->assertStringNotContainsString('"embedded_model"', $offline_data);
                $this->assertStringNotContainsString('"offline_stt"', $offline_data);
                $this->assertStringNotContainsString('"speechToText"', $offline_data);

                $index_html = $zip->getFromName('www/index.html');
                $this->assertIsString($index_html);
                $offline_app_js = $zip->getFromName('www/app/offline-app.js');
                $this->assertIsString($offline_app_js);
                $manifest_json = $zip->getFromName('bundle-manifest.json');
                $this->assertIsString($manifest_json);
                $this->assertStringContainsString('id="ll-offline-category-grid"', $index_html);
                $this->assertStringContainsString('class="ll-wordset-grid"', $index_html);
                $this->assertStringContainsString('id="ll-offline-next-card"', $index_html);
                $this->assertStringContainsString('data-ll-offline-next', $index_html);
                $this->assertStringContainsString('data-ll-offline-category-search', $index_html);
                $this->assertStringContainsString('data-ll-offline-sort-toggle', $index_html);
                $this->assertStringContainsString('data-ll-offline-sort-option="progress-desc"', $index_html);
                $this->assertStringContainsString('id="ll-offline-select-all"', $index_html);
                $this->assertStringContainsString('id="ll-offline-selection-bar"', $index_html);
                $this->assertStringContainsString('data-ll-offline-view-toggle', $index_html);
                $this->assertStringContainsString('data-ll-offline-view="games"', $index_html);
                $this->assertStringContainsString('data-ll-wordset-games-root', $index_html);
                $this->assertStringContainsString('data-ll-offline-launch-selected', $index_html);
                $this->assertStringContainsString('id="ll-offline-sync-panel"', $index_html);
                $this->assertStringContainsString('id="ll-offline-sync-sheet"', $index_html);
                $this->assertStringContainsString('id="ll-offline-sync-connect"', $index_html);
                $this->assertStringContainsString('id="ll-offline-sync-password-toggle"', $index_html);
                $this->assertStringNotContainsString('Speaking Practice is temporarily disabled in offline app exports.', $index_html);
                $this->assertStringContainsString('src="./app/offline-app.js"', $index_html);
                $this->assertStringContainsString('href="./plugin/css/language-learner-tools.css"', $index_html);
                $this->assertStringContainsString('href="./plugin/css/wordset-pages.css"', $index_html);
                $this->assertStringContainsString('href="./plugin/css/wordset-games.css"', $index_html);
                $this->assertStringContainsString('href="./plugin/css/flashcard/mode-listening.css"', $index_html);
                $this->assertStringContainsString('href="./plugin/css/flashcard/mode-gender.css"', $index_html);
                $this->assertStringNotContainsString('http://./', $index_html);
                $this->assertStringNotContainsString('id="ll-tools-start-flashcard"', $index_html);
                $this->assertStringContainsString('data-ll-offline-category-mode', $offline_app_js);
                $this->assertStringContainsString('buildCategoryProgressMarkup', $offline_app_js);
                $this->assertStringContainsString('data-ll-offline-sort-option', $offline_app_js);
                $this->assertStringContainsString('buildOfflineSpeakingBridge', $offline_app_js);
                $this->assertStringContainsString('id="restart-self-check-mode"', $index_html);
                $this->assertStringContainsString('id="restart-listening-mode"', $index_html);
                $this->assertStringContainsString('id="restart-gender-mode"', $index_html);
                $this->assertStringNotContainsString('id="ll-tools-settings-button"', $index_html);
                $this->assertStringNotContainsString('id="ll-tools-settings-panel"', $index_html);
                $this->assertStringContainsString('data-mode="listening"', $index_html);
                $this->assertStringContainsString('data-mode="self-check"', $index_html);
                $this->assertStringContainsString('data-mode="gender"', $index_html);
                $this->assertStringNotContainsString('"speechToText"', $manifest_json);
                $this->assertStringNotContainsString('"androidAssetModelPath"', $offline_data);
                $this->assertStringNotContainsString('"engine":"whisper.cpp"', $offline_data);

                $has_image_asset = false;
                $has_audio_asset = false;
                $has_model_asset = false;
                foreach ($entry_names as $entry_name) {
                    if (strpos($entry_name, 'www/content/images/') === 0) {
                        $has_image_asset = true;
                    }
                    if (strpos($entry_name, 'www/content/audio/') === 0) {
                        $has_audio_asset = true;
                    }
                    if (strpos($entry_name, 'www/content/stt-models/') === 0) {
                        $has_model_asset = true;
                    }
                }

                $this->assertTrue($has_image_asset, 'Expected bundled offline image assets.');
                $this->assertTrue($has_audio_asset, 'Expected bundled offline audio assets.');
                $this->assertFalse($has_model_asset, 'Offline export should not bundle STT model assets while mobile speaking is disabled.');
                $zip->close();
            } finally {
                @unlink($zip_path);
                if ($staging_dir !== '' && is_dir($staging_dir)) {
                    ll_tools_rrmdir($staging_dir);
                }
                if (is_dir($offline_stt_bundle_path)) {
                    ll_tools_rrmdir($offline_stt_bundle_path);
                }
            }
        } finally {
            remove_filter('ll_tools_quiz_min_words', $min_words_filter);
        }
    }

    public function test_offline_app_build_categories_uses_wordset_smart_alphabetical_order(): void
    {
        $min_words_filter = static function (): int {
            return 1;
        };

        add_filter('ll_tools_quiz_min_words', $min_words_filter);

        try {
            $admin_id = self::factory()->user->create(['role' => 'administrator']);
            wp_set_current_user($admin_id);

            $wordset_term = wp_insert_term('Offline Order Wordset ' . wp_generate_password(6, false), 'wordset');
            $this->assertFalse(is_wp_error($wordset_term));
            $this->assertIsArray($wordset_term);
            $wordset_id = (int) $wordset_term['term_id'];

            $suffix = wp_generate_password(4, false, false);
            $category_55_name = 'Quiz 55.4 ' . $suffix;
            $category_6_name = 'Quiz 6.1 ' . $suffix;
            $category_55 = wp_insert_term($category_55_name, 'word-category');
            $category_6 = wp_insert_term($category_6_name, 'word-category');
            $this->assertFalse(is_wp_error($category_55));
            $this->assertFalse(is_wp_error($category_6));
            $this->assertIsArray($category_55);
            $this->assertIsArray($category_6);

            $category_55_id = (int) $category_55['term_id'];
            $category_6_id = (int) $category_6['term_id'];

            $recording_term = wp_insert_term('Isolation', 'recording_type', ['slug' => 'isolation']);
            if (is_wp_error($recording_term)) {
                $existing = get_term_by('slug', 'isolation', 'recording_type');
                $this->assertInstanceOf(WP_Term::class, $existing);
                $recording_type_id = (int) $existing->term_id;
            } else {
                $this->assertIsArray($recording_term);
                $recording_type_id = (int) $recording_term['term_id'];
            }

            update_term_meta($wordset_id, 'll_wordset_category_ordering_mode', 'none');

            $word_55_id = $this->createPublishedOfflineBundleWord(
                'Order Word 55',
                'Order Translation 55',
                $category_55_id,
                $wordset_id,
                $recording_type_id,
                'offline-order-55.png',
                'offline-order-55.mp3'
            );
            $word_6_id = $this->createPublishedOfflineBundleWord(
                'Order Word 6',
                'Order Translation 6',
                $category_6_id,
                $wordset_id,
                $recording_type_id,
                'offline-order-6.png',
                'offline-order-6.mp3'
            );

            $category_55_id = $this->getOfflineWordCategoryId($word_55_id) ?: $category_55_id;
            $category_6_id = $this->getOfflineWordCategoryId($word_6_id) ?: $category_6_id;
            $this->applyOfflineWordsetCategoryConfig($category_55_id, $wordset_id, 'audio', 'text_translation');
            $this->applyOfflineWordsetCategoryConfig($category_6_id, $wordset_id, 'audio', 'text_translation');

            $bundle = ll_tools_build_offline_app_bundle([
                'wordset_id' => $wordset_id,
                'category_ids' => [$category_55_id, $category_6_id],
                'app_name' => 'Offline Order App',
                'version_name' => '1.0.0',
                'version_code' => 1,
                'app_id_suffix' => 'tests.offline.order',
            ]);

            $this->assertFalse(is_wp_error($bundle), is_wp_error($bundle) ? $bundle->get_error_message() : '');
            $this->assertIsArray($bundle);

            $zip_path = (string) ($bundle['zip_path'] ?? '');
            $staging_dir = (string) ($bundle['staging_dir'] ?? '');
            $this->assertNotSame('', $zip_path);
            $this->assertFileExists($zip_path);

            try {
                $zip = new ZipArchive();
                $this->assertTrue($zip->open($zip_path) === true);

                $offline_data = $zip->getFromName('www/data/offline-data.js');
                $this->assertIsString($offline_data);

                $quiz_6_position = strpos($offline_data, '"name":"' . $category_6_name . '"');
                $quiz_55_position = strpos($offline_data, '"name":"' . $category_55_name . '"');

                $this->assertNotFalse($quiz_6_position);
                $this->assertNotFalse($quiz_55_position);
                $this->assertLessThan($quiz_55_position, $quiz_6_position);

                $zip->close();
            } finally {
                @unlink($zip_path);
                if ($staging_dir !== '' && is_dir($staging_dir)) {
                    ll_tools_rrmdir($staging_dir);
                }
            }
        } finally {
            remove_filter('ll_tools_quiz_min_words', $min_words_filter);
        }
    }

    public function test_offline_app_launcher_uses_four_text_previews_for_text_categories(): void
    {
        $min_words_filter = static function (): int {
            return 1;
        };

        add_filter('ll_tools_quiz_min_words', $min_words_filter);

        try {
            $admin_id = self::factory()->user->create(['role' => 'administrator']);
            wp_set_current_user($admin_id);

            $category_name = 'Offline Text Preview Category ' . wp_generate_password(4, false, false);
            $categories = [[
                'id' => 501,
                'slug' => 'offline-text-preview-category',
                'name' => $category_name,
                'translation' => $category_name,
                'mode' => 'text_title',
                'option_type' => 'text_title',
                'prompt_type' => 'text_translation',
                'requires_images' => false,
                'learning_supported' => true,
                'use_titles' => false,
                'aspect_bucket' => 'no-image',
            ]];

            $launcher_categories = ll_tools_offline_app_build_launcher_categories($categories, [
                $category_name => [
                    ['title' => 'Alpha preview', 'translation' => 'Text Preview Translation 1'],
                    ['title' => 'Beta preview', 'translation' => 'Text Preview Translation 2'],
                    ['title' => 'Gamma preview', 'translation' => 'Text Preview Translation 3'],
                    ['title' => 'Delta preview', 'translation' => 'Text Preview Translation 4'],
                    ['title' => 'Epsilon preview', 'translation' => 'Text Preview Translation 5'],
                ],
            ]);

            $this->assertCount(1, $launcher_categories);
            $launcher_category = $launcher_categories[0];
            $preview = (array) ($launcher_category['preview'] ?? []);

            $this->assertSame(4, (int) ($launcher_category['preview_limit'] ?? 0));
            $this->assertCount(4, $preview);
            $this->assertSame(['text', 'text', 'text', 'text'], array_map(static function ($item): string {
                return is_array($item) ? (string) ($item['type'] ?? '') : '';
            }, $preview));
        } finally {
            remove_filter('ll_tools_quiz_min_words', $min_words_filter);
        }
    }

    public function test_interrupted_source_reads_can_resume_without_skipping_categories_or_words(): void
    {
        global $wpdb;
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $wordset = wp_insert_term('Offline read recovery ' . wp_generate_uuid4(), 'wordset');
        $category = wp_insert_term('Offline read recovery ' . wp_generate_uuid4(), 'word-category');
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $first = $this->createPublishedOfflineTextWord('Offline read alpha', 'alpha', $category_id, $wordset_id);
        $this->createPublishedOfflineTextWord('Offline read beta', 'beta', $category_id, $wordset_id);
        $this->applyOfflineWordsetCategoryConfig($this->getOfflineWordCategoryId($first), $wordset_id, 'text_title', 'text_translation');
        $one_word = static fn(): int => 1;
        add_filter('ll_tools_offline_app_export_word_batch_size', $one_word);
        add_filter('ll_tools_quiz_min_words', $one_word);
        $token = '';
        try {
            $start = ll_tools_offline_app_export_prepare_job(['ll_offline_wordset_id' => $wordset_id]);
            $this->assertIsArray($start);
            $token = $start['token'];
            foreach (['categories' => 'SELECT DISTINCT tt_cat.term_id', 'words' => 'SELECT DISTINCT p.ID'] as $phase => $needle) {
                if ($phase === 'words') {
                    $first_batch = ll_tools_offline_app_export_run_step($token);
                    $this->assertSame(1, $first_batch['batch']['words']);
                }
                $before = ll_tools_offline_app_export_load_job($token);
                $this->assertSame($phase, $before['phase']);
                $failure = static fn(string $query): string => str_contains($query, $needle) && str_contains($query, 'tr_ws')
                    ? 'SELECT * FROM ll_tools_missing_offline_export_source' : $query;
                $suppressed = $wpdb->suppress_errors(true);
                add_filter('query', $failure);
                try { $result = ll_tools_offline_app_export_run_step($token); }
                finally { remove_filter('query', $failure); $wpdb->suppress_errors($suppressed); }
                $this->assertWPError($result);
                $this->assertSame('ll_tools_export_source_unavailable', $result->get_error_code());
                $after = ll_tools_offline_app_export_load_job($token);
                $this->assertFalse($after['step_pending']);
                foreach (['phase', 'category_cursor', 'word_cursor', 'processed_categories', 'processed_words', 'usable_words'] as $key) {
                    $this->assertSame($before[$key], $after[$key], $key);
                }
                $this->assertIsArray(ll_tools_offline_app_export_run_step($token));
            }
            $recovered = ll_tools_offline_app_export_load_job($token);
            $this->assertSame(2, $recovered['usable_words']);
            $this->assertSame('media', $recovered['phase']);
            for ($i = 0; $i < 30 && $recovered['phase'] === 'media'; $i++) {
                $recovered = ll_tools_offline_app_export_run_step($token);
                $this->assertIsArray($recovered);
            }
            $this->assertSame('data', $recovered['phase']);
            wp_cache_delete($wordset_id, 'terms');
            $failure = static fn(string $query): string => str_contains($query, "FROM {$wpdb->terms} AS t INNER JOIN {$wpdb->term_taxonomy} AS tt")
                ? 'SELECT * FROM ll_tools_missing_offline_export_source' : $query;
            $suppressed = $wpdb->suppress_errors(true);
            add_filter('query', $failure);
            try { $result = ll_tools_offline_app_export_run_step($token); }
            finally { remove_filter('query', $failure); $wpdb->suppress_errors($suppressed); }
            $this->assertWPError($result);
            $this->assertSame('ll_tools_export_source_unavailable', $result->get_error_code());
            $this->assertSame('init', ll_tools_offline_app_export_load_job($token)['data_stage']);
            $this->assertIsArray(ll_tools_offline_app_export_run_step($token));
            $this->assertSame('first_rows', ll_tools_offline_app_export_load_job($token)['data_stage']);
        } finally {
            remove_filter('ll_tools_offline_app_export_word_batch_size', $one_word);
            remove_filter('ll_tools_quiz_min_words', $one_word);
            if ($token !== '') { ll_tools_offline_app_export_delete_job($token); }
        }
    }

    public function test_offline_app_export_job_starts_cheap_and_caps_every_phase(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset = wp_insert_term('Offline Job Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        $category_ids = [];
        foreach (range(1, 3) as $category_index) {
            $category = wp_insert_term('Offline Job Category ' . $category_index . ' ' . wp_generate_password(4, false, false), 'word-category');
            $this->assertIsArray($category);
            $category_id = (int) $category['term_id'];
            $effective_category_id = 0;
            foreach (range(1, 5) as $word_index) {
                $word_id = $this->createPublishedOfflineTextWord(
                    'Offline Job Word ' . $category_index . '-' . $word_index,
                    'Offline Job Translation ' . $category_index . '-' . $word_index,
                    $category_id,
                    $wordset_id
                );
                if ($effective_category_id <= 0) {
                    $effective_category_id = $this->getOfflineWordCategoryId($word_id);
                }
            }
            $effective_category_id = $effective_category_id > 0 ? $effective_category_id : $category_id;
            $category_ids[] = $this->applyOfflineWordsetCategoryConfig(
                $effective_category_id,
                $wordset_id,
                'text_title',
                'text_translation'
            );
        }

        $full_builder_started = false;
        $full_builder_listener = static function () use (&$full_builder_started): void {
            $full_builder_started = true;
        };
        $minimum_filter = static function (): int {
            return 1;
        };
        $category_batch_filter = static function (): int {
            return 2;
        };
        $word_batch_filter = static function (): int {
            return 3;
        };
        $media_batch_filter = static function (): int {
            return 7;
        };
        $data_batch_filter = static function (): int {
            return 4;
        };
        $zip_batch_filter = static function (): int {
            return 8;
        };
        $word_candidate_queries = [];
        $query_filter = static function (string $query) use (&$word_candidate_queries): string {
            if (stripos($query, 'SELECT DISTINCT p.ID') !== false && stripos($query, 'AND p.ID >') !== false) {
                $word_candidate_queries[] = $query;
            }
            return $query;
        };

        add_action('ll_tools_offline_app_full_builder_started', $full_builder_listener);
        add_filter('ll_tools_quiz_min_words', $minimum_filter);
        add_filter('ll_tools_offline_app_export_category_batch_size', $category_batch_filter);
        add_filter('ll_tools_offline_app_export_word_batch_size', $word_batch_filter);
        add_filter('ll_tools_offline_app_export_media_batch_size', $media_batch_filter);
        add_filter('ll_tools_offline_app_export_data_batch_size', $data_batch_filter);
        add_filter('ll_tools_offline_app_export_zip_batch_size', $zip_batch_filter);
        add_filter('query', $query_filter);

        $token = '';
        try {
            $start = ll_tools_offline_app_export_prepare_job([
                'll_offline_wordset_id' => $wordset_id,
                'll_offline_category_scope' => 'custom',
                'll_offline_category_ids' => $category_ids,
                'll_offline_app_name' => 'Offline Bounded Job',
                'll_offline_version_name' => '1.0.0',
                'll_offline_version_code' => 1,
                'll_offline_app_id_suffix' => 'tests.offline.job',
            ]);
            $this->assertIsArray($start, is_wp_error($start) ? $start->get_error_message() : '');
            $this->assertFalse($full_builder_started, 'Starting a resumable export must not invoke the full bundle builder.');
            $this->assertSame('categories', (string) ($start['phase'] ?? ''));
            $token = (string) ($start['token'] ?? '');
            $this->assertNotSame('', $token);

            $phase_batches = [];
            $response = $start;
            for ($iteration = 0; $iteration < 160; $iteration++) {
                $response = ll_tools_offline_app_export_run_step($token);
                $this->assertIsArray($response, is_wp_error($response) ? $response->get_error_message() : '');
                $batch = (array) ($response['batch'] ?? []);
                $batch_phase = (string) ($batch['phase'] ?? '');
                if ($batch_phase !== '') {
                    $phase_batches[$batch_phase][] = $batch;
                }
                $this->assertLessThanOrEqual(2, (int) ($batch['categories'] ?? 0));
                $this->assertLessThanOrEqual(3, (int) ($batch['words'] ?? 0));
                $this->assertLessThanOrEqual(7, (int) ($batch['media'] ?? 0));
                $this->assertLessThanOrEqual(4, (int) ($batch['data'] ?? 0));
                $this->assertLessThanOrEqual(8, (int) ($batch['zip'] ?? 0));
                if ((string) ($response['status'] ?? '') === 'completed') {
                    break;
                }
            }

            $this->assertSame('completed', (string) ($response['status'] ?? ''), wp_json_encode($response));
            $this->assertFalse($full_builder_started, 'Resumable export steps must not invoke the full bundle builder.');
            foreach (['categories', 'words', 'media', 'data', 'zip'] as $phase) {
                $this->assertArrayHasKey($phase, $phase_batches, 'Expected at least one bounded ' . $phase . ' batch.');
            }
            $this->assertNotEmpty($word_candidate_queries);
            foreach ($word_candidate_queries as $candidate_query) {
                $this->assertMatchesRegularExpression('/LIMIT\s+4\s*$/i', trim($candidate_query));
            }

            $job = ll_tools_offline_app_export_load_job($token);
            $this->assertIsArray($job);
            $zip_path = (string) ($job['zip_path'] ?? '');
            $this->assertFileExists($zip_path);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($zip_path) === true);
            $this->assertArchiveRuntimeAssets($zip);
            $offline_data = $zip->getFromName('www/data/offline-data.js');
            $this->assertIsString($offline_data);
            $this->assertStringContainsString('Offline Job Translation 1-1', $offline_data);
            $this->assertStringContainsString('Offline Job Translation 3-5', $offline_data);
            $payload_json = preg_replace('/^window\.llToolsOfflineData\s*=\s*/', '', trim($offline_data));
            $payload_json = is_string($payload_json) ? preg_replace('/;$/', '', $payload_json) : '';
            $this->assertIsString($payload_json);
            $payload = json_decode($payload_json, true);
            $this->assertSame(ll_tools_offline_app_get_sync_messages(), $payload['app']['sync']['messages'] ?? null);
            $this->assertIsArray($payload, json_last_error_msg());
            $this->assertCount(5, (array) (($payload['flashcards'] ?? [])['firstCategoryData'] ?? []));
            $this->assertCount(3, (array) (($payload['flashcards'] ?? [])['offlineCategoryData'] ?? []));
            $zip->close();
        } finally {
            remove_action('ll_tools_offline_app_full_builder_started', $full_builder_listener);
            remove_filter('ll_tools_quiz_min_words', $minimum_filter);
            remove_filter('ll_tools_offline_app_export_category_batch_size', $category_batch_filter);
            remove_filter('ll_tools_offline_app_export_word_batch_size', $word_batch_filter);
            remove_filter('ll_tools_offline_app_export_media_batch_size', $media_batch_filter);
            remove_filter('ll_tools_offline_app_export_data_batch_size', $data_batch_filter);
            remove_filter('ll_tools_offline_app_export_zip_batch_size', $zip_batch_filter);
            remove_filter('query', $query_filter);
            if ($token !== '') {
                ll_tools_offline_app_export_delete_job($token);
            }
        }
    }

    public function test_competing_export_steps_reload_state_under_ownership_and_emit_each_row_once(): void
    {
        $job = $this->createStreamingExportJob();
        $token = $job['token'];
        $pointer_key = ll_tools_offline_app_export_job_option_key($token);
        $legacy_lock_key = ll_tools_offline_app_export_job_lock_key($token);
        $reads = 0;
        $interleaved = false;
        $nested = null;
        // The old implementation's second read was its lock option, after it
        // had already read the manifest. The current implementation's second
        // read is the fresh pointer under its file lock. Exercise both orders.
        $interleave = static function ($pre, string $option) use ($token, $pointer_key, $legacy_lock_key, &$reads, &$interleaved, &$nested) {
            if (!in_array($option, [$pointer_key, $legacy_lock_key], true)) {
                return $pre;
            }
            $reads++;
            if (!$interleaved && $reads === 2) {
                $interleaved = true;
                $nested = ll_tools_offline_app_export_run_step($token);
            }
            return $pre;
        };
        $batch = static fn(): int => 1;
        add_filter('pre_option', $interleave, 10, 2);
        add_filter('ll_tools_offline_app_export_data_batch_size', $batch);
        try {
            $first = ll_tools_offline_app_export_run_step($token);
            $this->assertIsArray($first);
            $this->assertTrue($interleaved);
            if (is_wp_error($nested)) {
                $this->assertSame('ll_tools_offline_app_job_busy', $nested->get_error_code());
                $nested = ll_tools_offline_app_export_run_step($token);
            }
            $this->assertIsArray($nested);
            $json = file_get_contents($job['data_path']) . ']';
            $this->assertSame([['id' => 1], ['id' => 2]], json_decode($json, true), $json);
            $stored = ll_tools_offline_app_export_load_job($token);
            $this->assertSame(2, $stored['processed_data_rows']);
            $this->assertFalse($stored['step_pending']);
        } finally {
            remove_filter('pre_option', $interleave, 10);
            remove_filter('ll_tools_offline_app_export_data_batch_size', $batch);
            ll_tools_offline_app_export_delete_job($token);
        }
    }

    public function test_live_export_owner_cannot_expire_or_be_deleted_and_stale_release_cannot_unlock_successor(): void
    {
        $job = $this->createStreamingExportJob();
        $token = $job['token'];
        $owner = ll_tools_offline_app_export_acquire_job_lock($token);
        $stale_owner = $owner;
        $successor = null;
        try {
            $this->assertIsResource($owner);
            // A leftover old-version timestamp must not expire an active file
            // owner, even when its value is well past the former five minutes.
            update_option(ll_tools_offline_app_export_job_lock_key($token), ['created_at' => time() - 600], false);
            $blocked = ll_tools_offline_app_export_run_step($token);
            $this->assertWPError($blocked);
            $this->assertSame('ll_tools_offline_app_job_busy', $blocked->get_error_code());
            ll_tools_offline_app_export_delete_job($token);
            $this->assertFileExists($job['manifest_path']);
            $this->assertIsArray(get_option(ll_tools_offline_app_export_job_option_key($token)));
            ll_tools_offline_app_export_release_job_lock($owner);
            $successor = ll_tools_offline_app_export_acquire_job_lock($token);
            $this->assertIsResource($successor);
            ll_tools_offline_app_export_release_job_lock($stale_owner);
            $blocked = ll_tools_offline_app_export_acquire_job_lock($token);
            $this->assertWPError($blocked);
            $this->assertSame('ll_tools_offline_app_job_busy', $blocked->get_error_code());
        } finally {
            ll_tools_offline_app_export_release_job_lock($owner);
            ll_tools_offline_app_export_release_job_lock($successor);
            ll_tools_offline_app_export_delete_job($token);
        }
        $this->assertDirectoryDoesNotExist($job['job_dir']);
        $lock_path = trailingslashit(ll_tools_offline_app_export_storage_dir()) . '.locks/' . hash('sha256', strtolower($token)) . '.lock';
        $this->assertFileExists($lock_path, 'Cleanup must not unlink and recreate the shared lock inode.');
    }

    public function test_case_and_sanitized_token_aliases_cannot_acquire_or_clean_up_an_owned_job(): void
    {
        $job = $this->createStreamingExportJob();
        $token = $job['token'];
        $option = ll_tools_offline_app_export_job_option_key($token);
        $pointer = get_option($option);
        $pointer['expires_at'] = time() - 1;
        update_option($option, $pointer, false);
        $owner = ll_tools_offline_app_export_acquire_job_lock($token);
        $contender = null;
        try {
            $this->assertIsResource($owner);
            foreach ([strtoupper($token), ' /' . strtoupper($token) . '+ ', ' /' . $token . '+ '] as $alias) {
                $contender = ll_tools_offline_app_export_acquire_job_lock($alias);
                $this->assertWPError($contender, 'All aliases of the same option must share native lock ownership.');
                $this->assertSame('ll_tools_offline_app_job_busy', $contender->get_error_code());
                ll_tools_offline_app_export_delete_job($alias);
                $expired = ll_tools_offline_app_export_load_job($alias);
                $this->assertWPError($expired);
                $this->assertSame('ll_tools_offline_app_job_expired', $expired->get_error_code());
                $this->assertDirectoryExists($job['job_dir']);
                $this->assertFileExists($job['manifest_path']);
                wp_cache_delete($option, 'options');
                $this->assertSame($pointer, get_option($option), 'Alias cleanup must preserve the canonical pointer.');
            }
        } finally {
            ll_tools_offline_app_export_release_job_lock($contender);
            ll_tools_offline_app_export_release_job_lock($owner);
            ll_tools_offline_app_export_delete_job($token);
        }
        $this->assertDirectoryDoesNotExist($job['job_dir']);
    }

    public function test_expired_continuation_removes_job_after_releasing_its_own_step_lock(): void
    {
        $job = $this->createStreamingExportJob();
        $option = ll_tools_offline_app_export_job_option_key($job['token']);
        $pointer = get_option($option);
        $pointer['expires_at'] = time() - 1;
        update_option($option, $pointer, false);
        $result = ll_tools_offline_app_export_run_step($job['token']);
        $this->assertWPError($result);
        $this->assertSame('ll_tools_offline_app_job_expired', $result->get_error_code());
        $this->assertFalse(get_option($option));
        $this->assertDirectoryDoesNotExist($job['job_dir']);
    }

    public function test_failed_final_checkpoint_never_replays_an_already_appended_data_fragment(): void
    {
        $job = $this->createStreamingExportJob();
        $token = $job['token'];
        $manifest = $job['manifest_path'];
        $backup = $manifest . '.pending';
        $interleaved = false;
        $break_checkpoint = static function () use ($manifest, $backup, &$interleaved): int {
            if (!$interleaved) {
                $interleaved = true;
                rename($manifest, $backup);
                mkdir($manifest);
            }
            return 1;
        };
        add_filter('ll_tools_offline_app_export_data_batch_size', $break_checkpoint);
        try {
            $result = ll_tools_offline_app_export_run_step($token);
            $this->assertIsArray($result);
            $this->assertSame('failed', $result['status']);
            $this->assertArrayNotHasKey('downloadUrl', $result);
            $this->assertTrue(json_decode(file_get_contents($backup), true)['step_pending']);
            $appended = file_get_contents($job['data_path']);
            $this->assertSame('[{"id":1}', $appended);
            rmdir($manifest);
            rename($backup, $manifest);
            $retry = ll_tools_offline_app_export_run_step($token);
            $this->assertSame('failed', $retry['status']);
            $this->assertStringContainsString('Start a new export.', $retry['error']);
            $this->assertArrayNotHasKey('downloadUrl', $retry);
            $this->assertSame($appended, file_get_contents($job['data_path']));
            $this->assertSame('failed', ll_tools_offline_app_export_load_job($token)['status']);
        } finally {
            remove_filter('ll_tools_offline_app_export_data_batch_size', $break_checkpoint);
            if (is_dir($manifest)) {
                rmdir($manifest);
            }
            if (is_file($backup)) {
                rename($backup, $manifest);
            }
            ll_tools_offline_app_export_delete_job($token);
        }
    }

    public function test_completed_export_retry_after_a_lost_response_does_not_write_again(): void
    {
        $job = $this->createStreamingExportJob();
        $job['status'] = 'completed';
        $job['phase'] = 'completed';
        $job['zip_path'] = $job['job_dir'] . '/finished.zip';
        file_put_contents($job['zip_path'], 'finished archive sentinel');
        ll_tools_offline_app_export_save_job($job);
        $before = file_get_contents($job['manifest_path']);
        try {
            $first = ll_tools_offline_app_export_run_step($job['token']);
            $retry = ll_tools_offline_app_export_run_step($job['token']);
            $this->assertSame($first, $retry);
            $this->assertSame('completed', $retry['status']);
            $this->assertArrayHasKey('downloadUrl', $retry);
            $this->assertSame($before, file_get_contents($job['manifest_path']));
            $this->assertSame('[', file_get_contents($job['data_path']));
            $this->assertSame('finished archive sentinel', file_get_contents($job['zip_path']));
        } finally {
            ll_tools_offline_app_export_delete_job($job['token']);
        }
    }

    public function test_resumed_export_rejects_missing_archive_and_truncated_manifest(): void
    {
        $one_file = static fn(): int => 1;
        add_filter('ll_tools_offline_app_export_zip_batch_size', $one_file);
        try {
            foreach (['missing', 'manifest', 'asset', 'completed'] as $fault) {
                $job = $this->createStreamingExportJob();
                try {
                    $job['phase'] = 'zip';
                    $job['zip_path'] = $job['job_dir'] . '/bundle.zip';
                    $job['zip_manifest_path'] = $job['job_dir'] . '/zip.ndjson';
                    foreach (['first', 'second'] as $name) {
                        $path = $job['job_dir'] . '/' . $name . '.txt';
                        file_put_contents($path, $name);
                        $this->assertTrue(ll_tools_offline_app_export_append_zip_entry($job, $path, $name . '.txt'));
                    }
                    $this->assertTrue(ll_tools_offline_app_export_save_job($job));
                    $this->assertSame('processing', ll_tools_offline_app_export_run_step($job['token'])['status']);
                    if ($fault === 'missing') {
                        unlink($job['zip_path']);
                    } elseif ($fault === 'manifest') {
                        $entries = file($job['zip_manifest_path']);
                        file_put_contents($job['zip_manifest_path'], $entries[0]);
                    } elseif ($fault === 'asset') {
                        file_put_contents($job['job_dir'] . '/second.txt', '');
                    } else {
                        $finished = ll_tools_offline_app_export_run_step($job['token']);
                        if ($finished['status'] === 'processing') {
                            $finished = ll_tools_offline_app_export_run_step($job['token']);
                        }
                        $this->assertSame('completed', $finished['status']);
                        file_put_contents($job['zip_path'], 'truncated');
                    }
                    $result = ll_tools_offline_app_export_run_step($job['token']);
                    $this->assertSame('failed', $result['status'], $fault);
                    $this->assertArrayNotHasKey('downloadUrl', $result, $fault);
                } finally {
                    ll_tools_offline_app_export_delete_job($job['token']);
                }
            }
        } finally {
            remove_filter('ll_tools_offline_app_export_zip_batch_size', $one_file);
        }
    }

    public function test_truncated_offline_data_between_steps_is_never_replaced_with_a_partial_script(): void
    {
        $job = $this->createStreamingExportJob();
        $one_row = static fn(): int => 1;
        add_filter('ll_tools_offline_app_export_data_batch_size', $one_row);
        try {
            $first = ll_tools_offline_app_export_run_step($job['token']);
            $this->assertSame('processing', $first['status']);
            file_put_contents($job['data_path'], '[');
            $result = ll_tools_offline_app_export_run_step($job['token']);
            $this->assertSame('failed', $result['status']);
            $this->assertArrayNotHasKey('downloadUrl', $result);
            $this->assertSame('[', file_get_contents($job['data_path']));
        } finally {
            remove_filter('ll_tools_offline_app_export_data_batch_size', $one_row);
            ll_tools_offline_app_export_delete_job($job['token']);
        }
    }

    /** A bounded synthetic data-phase job; no source-content hydration needed. */
    private function createStreamingExportJob(): array
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $token = 'stream-test-' . wp_generate_uuid4();
        $storage = ll_tools_offline_app_export_storage_dir();
        $this->assertIsString($storage);
        $job_dir = trailingslashit($storage) . $token;
        $this->assertTrue(wp_mkdir_p($job_dir . '/categories'));
        file_put_contents($job_dir . '/categories/1.ndjson', "{\"id\":1}\n{\"id\":2}\n{\"id\":3}\n");
        file_put_contents($job_dir . '/offline-data.js', '[');
        $job = [
            'token' => $token,
            'created_by' => get_current_user_id(),
            'expires_at' => time() + HOUR_IN_SECONDS,
            'status' => 'processing',
            'phase' => 'data',
            'data_stage' => 'first_rows',
            'categories' => [['id' => 1]],
            'job_dir' => $job_dir,
            'manifest_path' => $job_dir . '/job.json',
            'data_path' => $job_dir . '/offline-data.js',
        ];
        $this->assertTrue(ll_tools_offline_app_export_save_job($job));
        $this->assertTrue(add_option(ll_tools_offline_app_export_job_option_key($token), [
            'manifest_path' => $job['manifest_path'],
            'created_by' => $job['created_by'],
            'expires_at' => $job['expires_at'],
        ], '', false));
        return $job;
    }

    private function create_image_attachment(string $filename): int
    {
        $bytes = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($bytes);

        $upload = wp_upload_bits($filename, null, $bytes);
        $this->assertIsArray($upload);
        $this->assertSame('', (string) ($upload['error'] ?? ''));

        $file_path = (string) ($upload['file'] ?? '');
        $this->assertNotSame('', $file_path);
        $this->assertFileExists($file_path);

        $filetype = wp_check_filetype(basename($file_path), null);
        $attachment_id = wp_insert_attachment([
            'post_mime_type' => (string) ($filetype['type'] ?? 'image/png'),
            'post_title'     => preg_replace('/\\.[^.]+$/', '', basename($file_path)),
            'post_status'    => 'inherit',
        ], $file_path);
        $this->assertIsInt($attachment_id);
        $this->assertGreaterThan(0, $attachment_id);

        $relative_path = function_exists('_wp_relative_upload_path')
            ? (string) _wp_relative_upload_path($file_path)
            : '';
        if ($relative_path === '') {
            $relative_path = ltrim((string) wp_normalize_path($file_path), '/');
        }
        update_post_meta($attachment_id, '_wp_attached_file', $relative_path);
        wp_update_attachment_metadata($attachment_id, [
            'width'  => 2,
            'height' => 2,
            'file'   => $relative_path,
            'sizes'  => [],
        ]);

        return (int) $attachment_id;
    }

    private function create_audio_upload_file(string $filename): string
    {
        $upload = wp_upload_bits($filename, null, "offline audio bytes\n");
        $this->assertIsArray($upload);
        $this->assertSame('', (string) ($upload['error'] ?? ''));

        $file_path = (string) ($upload['file'] ?? '');
        $this->assertNotSame('', $file_path);
        $this->assertFileExists($file_path);

        $uploads = wp_upload_dir();
        $base_dir = wp_normalize_path((string) ($uploads['basedir'] ?? ''));
        $base_url = (string) ($uploads['baseurl'] ?? '');
        $base_url_path = (string) wp_parse_url($base_url, PHP_URL_PATH);
        $normalized_file_path = wp_normalize_path($file_path);
        $relative_path = '';

        if ($base_dir !== '' && strpos($normalized_file_path, trailingslashit($base_dir)) === 0) {
            $relative_path = ltrim(substr($normalized_file_path, strlen(trailingslashit($base_dir))), '/');
        }

        if ($relative_path === '') {
            $relative_path = basename($normalized_file_path);
        }

        return '/' . ltrim(trailingslashit($base_url_path) . $relative_path, '/');
    }

    private function create_offline_stt_bundle_dir(string $prefix): string
    {
        $upload_dir = wp_upload_dir();
        $base_dir = trailingslashit((string) ($upload_dir['basedir'] ?? ''));
        $bundle_dir = $base_dir . $prefix . '-' . wp_generate_password(6, false, false);
        $this->assertTrue(wp_mkdir_p($bundle_dir));
        $manifest = wp_json_encode([
            'engine' => 'whisper.cpp',
            'modelPath' => 'model.bin',
            'language' => 'auto',
            'task' => 'transcribe',
        ]);
        $this->assertIsString($manifest);
        $this->assertNotFalse(file_put_contents(trailingslashit($bundle_dir) . 'manifest.json', $manifest));
        $this->assertNotFalse(file_put_contents(trailingslashit($bundle_dir) . 'model.bin', "offline-stt\n"));

        return wp_normalize_path($bundle_dir);
    }

    private function createPublishedOfflineTextWord(string $title, string $translation, int $category_id, int $wordset_id): int
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title,
        ]);

        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', $translation);

        return (int) $word_id;
    }

    private function createPublishedOfflineBundleWord(string $title, string $translation, int $category_id, int $wordset_id, int $recording_type_id, string $image_file_name, string $audio_file_name): int
    {
        $image_attachment_id = $this->create_image_attachment($image_file_name);
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_title' => $title,
        ]);

        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        set_post_thumbnail($word_id, $image_attachment_id);
        update_post_meta($word_id, 'word_translation', $translation);

        $audio_path = $this->create_audio_upload_file($audio_file_name);

        $audio_post_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Audio ' . $title,
        ]);

        update_post_meta($audio_post_id, 'audio_file_path', $audio_path);
        update_post_meta($audio_post_id, 'recording_text', $title);
        wp_set_post_terms($audio_post_id, [$recording_type_id], 'recording_type', false);

        wp_update_post([
            'ID' => $word_id,
            'post_status' => 'publish',
        ]);

        return (int) $word_id;
    }

    private function applyOfflineWordsetCategoryConfig(int $category_id, int $wordset_id, string $prompt_type, string $option_type): int
    {
        if ($category_id <= 0 || $wordset_id <= 0) {
            return 0;
        }

        update_term_meta($category_id, 'll_quiz_prompt_type', $prompt_type);
        update_term_meta($category_id, 'll_quiz_option_type', $option_type);

        return $category_id;
    }

    private function getOfflineWordCategoryId(int $word_id): int
    {
        $term_ids = wp_get_object_terms($word_id, 'word-category', ['fields' => 'ids']);
        if (is_wp_error($term_ids) || empty($term_ids)) {
            return 0;
        }

        return (int) ($term_ids[0] ?? 0);
    }

    /**
     * @return array<string,mixed>
     */
    private function runJsonEndpoint(callable $callback): array
    {
        $die_handler = static function (): void {
            throw new RuntimeException('wp_die');
        };
        $die_filter = static function () use ($die_handler) {
            return $die_handler;
        };
        $doing_ajax_filter = static function (): bool {
            return true;
        };

        add_filter('wp_die_handler', $die_filter);
        add_filter('wp_die_ajax_handler', $die_filter);
        add_filter('wp_doing_ajax', $doing_ajax_filter);

        ob_start();
        try {
            $callback();
            $this->fail('Expected wp_die to be called.');
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_handler', $die_filter);
            remove_filter('wp_die_ajax_handler', $die_filter);
            remove_filter('wp_doing_ajax', $doing_ajax_filter);
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected JSON response payload.');
        return $decoded;
    }
}
