<?php
declare(strict_types=1);

final class CategoryPrivacyAccessTest extends LL_Tools_TestCase
{
    private const ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+tmP8AAAAASUVORK5CYII=';

    public function test_isolated_copy_restriction_does_not_bypass_source_privacy_or_change_legacy_inheritance(): void
    {
        $source_id = $this->ensure_term('word-category', 'Privacy Source', 'privacy-source');
        $copy_id = $this->ensure_term('word-category', 'Privacy Copy', 'privacy-copy');
        ll_tools_set_category_wordset_owner($copy_id, 0, $source_id);
        update_term_meta($source_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        update_term_meta($copy_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'public');
        update_term_meta($copy_id, LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY, 'public');
        $this->assertTrue(ll_tools_is_category_private($copy_id));
        wp_set_current_user(0);
        $this->assertFalse(ll_tools_user_can_view_category($copy_id));

        update_term_meta($source_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'public');
        update_term_meta($copy_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->assertFalse(ll_tools_is_category_private($copy_id), 'Legacy copied metadata must keep following its source.');
        update_term_meta($copy_id, LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY, 'private');
        $this->assertTrue(ll_tools_is_category_private($copy_id));
        $this->assertFalse(ll_tools_is_category_private($source_id));
    }

    public function test_new_isolated_sibling_does_not_inherit_copy_only_privacy_restriction(): void
    {
        $source_id = $this->ensure_term('word-category', 'Clone Privacy Source', 'clone-privacy-source');
        $copy_id = $this->ensure_term('word-category', 'Restricted Privacy Copy', 'restricted-privacy-copy');
        $wordset_id = $this->ensure_term('wordset', 'Privacy Clone Wordset', 'privacy-clone-wordset');
        ll_tools_set_category_wordset_owner($copy_id, 0, $source_id);
        update_term_meta($copy_id, LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY, 'private');
        $new_copy_id = ll_tools_get_or_create_isolated_category_copy($copy_id, $wordset_id);
        $this->assertGreaterThan(0, $new_copy_id);
        $this->assertNotSame($copy_id, $new_copy_id);
        $this->assertFalse(metadata_exists('term', $new_copy_id, LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY));
        $this->assertFalse(ll_tools_is_category_private($new_copy_id));
        $this->assertTrue(ll_tools_is_category_private($copy_id));
    }

    public function test_isolated_copy_restriction_read_failure_fails_closed(): void
    {
        global $wpdb;

        $source_id = $this->ensure_term('word-category', 'Restriction Read Source', 'restriction-read-source');
        $copy_id = $this->ensure_term('word-category', 'Restriction Read Copy', 'restriction-read-copy');
        ll_tools_set_category_wordset_owner($copy_id, 0, $source_id);
        update_term_meta($copy_id, LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY, 'private');
        $fail_read = static function ($value, $term_id, $meta_key) use ($wpdb, $copy_id) {
            if ((int) $term_id === $copy_id && $meta_key === LL_TOOLS_CATEGORY_VISIBILITY_OVERRIDE_META_KEY) {
                $wpdb->last_error = 'll_tools_test_private_restriction_read_failure';
            }
            return $value;
        };
        add_filter('get_term_metadata', $fail_read, 10, 3);
        try {
            $complete = true;
            $this->assertFalse(ll_tools_user_can_view_category($copy_id, 0, $complete));
            $this->assertFalse($complete);
        } finally {
            remove_filter('get_term_metadata', $fail_read, 10);
            $wpdb->last_error = '';
        }
        $complete = false;
        $this->assertSame('private', ll_tools_get_category_visibility($copy_id, $complete));
        $this->assertTrue($complete);
    }

    public function test_private_category_requires_assignment_for_learner_study_access(): void
    {
        $min_words_filter = static function (): int {
            return 1;
        };
        add_filter('ll_tools_quiz_min_words', $min_words_filter);

        try {
            $wordset_id = $this->ensure_term('wordset', 'Private Study Wordset', 'private-study-wordset');
            $category_id = $this->create_private_category('Private Study Category', 'private-study-category');
            $word_id = $this->create_word($wordset_id, $category_id, 'Private Study Word', 'Private Study Translation');
            $assigned_categories = wp_get_post_terms($word_id, 'word-category', [
                'orderby' => 'term_id',
                'order' => 'ASC',
            ]);
            $this->assertNotEmpty($assigned_categories);
            $assigned_category_term = $assigned_categories[0];
            $this->assertInstanceOf(WP_Term::class, $assigned_category_term);

            $learner_id = self::factory()->user->create(['role' => 'll_tools_learner']);

            wp_set_current_user($learner_id);
            $hidden_categories = ll_tools_user_study_categories_for_wordset($wordset_id);
            $hidden_words = ll_get_words_by_category('Private Study Category', 'text_title', [$wordset_id], [
                'prompt_type' => 'text_title',
                'option_type' => 'text_title',
            ]);

            $this->assertSame([], $this->category_ids_from_rows($hidden_categories));
            $this->assertSame([], $hidden_words);
            $this->assertFalse(ll_tools_user_can_view_category($category_id, $learner_id));

            update_term_meta($category_id, LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY, [$learner_id]);

            $visible_categories = ll_tools_user_study_categories_for_wordset($wordset_id);
            $visible_words = ll_get_words_by_category('Private Study Category', 'text_title', [$wordset_id], [
                'prompt_type' => 'text_title',
                'option_type' => 'text_title',
            ]);

            $this->assertSame([(int) $assigned_category_term->term_id], $this->category_ids_from_rows($visible_categories));
            $this->assertCount(1, $visible_words);
            $this->assertSame($word_id, (int) ($visible_words[0]['id'] ?? 0));
            $this->assertTrue(ll_tools_user_can_view_category($category_id, $learner_id));
            $this->assertTrue(ll_tools_user_can_view_category($assigned_category_term, $learner_id));
        } finally {
            remove_filter('ll_tools_quiz_min_words', $min_words_filter);
        }
    }

    public function test_administrator_can_view_private_category_without_assignment(): void
    {
        $category_id = $this->create_private_category('Admin Visible Category', 'admin-visible-category');
        $admin_id = self::factory()->user->create(['role' => 'administrator']);

        $this->assertTrue(ll_tools_user_can_view_category($category_id, $admin_id));
    }

    public function test_category_visibility_meta_failure_fails_closed_and_recovers(): void
    {
        global $wpdb;

        $category_id = $this->ensure_term(
            'word-category',
            'Visibility Failure Category',
            'visibility-failure-category'
        );
        update_term_meta($category_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        wp_cache_delete($category_id, 'term_meta');

        $injected = false;
        $query_filter = static function (string $query) use ($category_id, &$injected): string {
            if (
                !$injected
                && stripos($query, 'termmeta') !== false
                && preg_match('/term_id\\s+IN\\s*\\(\\s*' . preg_quote((string) $category_id, '/') . '\\s*\\)/i', $query) === 1
            ) {
                $injected = true;
                return 'SELECT term_id, meta_key, meta_value FROM ll_tools_missing_termmeta_table';
            }

            return $query;
        };

        $previous_suppress_errors = $wpdb->suppress_errors(true);
        add_filter('query', $query_filter);

        try {
            $complete = true;
            $this->assertSame('private', ll_tools_get_category_visibility($category_id, $complete));
            $this->assertFalse($complete);
            $this->assertTrue($injected, 'Expected the category metadata query failure to be injected.');
        } finally {
            remove_filter('query', $query_filter);
            $wpdb->suppress_errors($previous_suppress_errors);
            $wpdb->last_error = '';
        }

        $complete = false;
        $this->assertFalse(ll_tools_user_can_view_category($category_id, 0, $complete));
        $this->assertTrue($complete);
    }

    public function test_visible_term_list_retries_after_an_incomplete_taxonomy_query(): void
    {
        global $wpdb;
        $user_id = (int) self::factory()->user->create(['role' => 'subscriber']);
        $wordset_id = $this->ensure_term('wordset', 'Visible after retry', 'visible-after-retry');
        $injected = false;
        $fail = static function (string $query) use ($wpdb, &$injected): string {
            if (!$injected && str_contains($query, "FROM {$wpdb->terms} ") && str_contains($query, "'wordset'")) {
                $injected = true;
                return 'SELECT * FROM ll_tools_missing_wordset_terms';
            }
            return $query;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            $this->assertSame([], ll_tools_get_visible_vocab_term_ids_for_request('wordset', $user_id));
            $this->assertTrue($injected);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
            $wpdb->last_error = '';
        }
        $this->assertContains($wordset_id, ll_tools_get_visible_vocab_term_ids_for_request('wordset', $user_id));
    }

    public function test_wordset_visibility_recovers_all_private_terms_in_a_failed_lazyload(): void
    {
        global $wpdb;
        $ids = [
            $this->ensure_term('wordset', 'Private First', 'private-first'),
            $this->ensure_term('wordset', 'Private Second', 'private-second'),
        ];
        foreach ($ids as $id) {
            update_term_meta($id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
            wp_cache_delete($id, 'term_meta');
        }
        wp_metadata_lazyloader()->queue_objects('term', $ids);
        $injected = false;
        $fail = static function (string $query) use ($wpdb, $ids, &$injected): string {
            if (!$injected && strpos($query, "FROM {$wpdb->termmeta} WHERE term_id IN") !== false
                && strpos($query, (string) $ids[0]) !== false && strpos($query, (string) $ids[1]) !== false) {
                $injected = true;
                return 'SELECT * FROM ll_tools_missing_wordset_termmeta';
            }
            return $query;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            $complete = true;
            $this->assertSame('private', ll_tools_get_wordset_visibility($ids[0], $complete));
            $this->assertFalse($complete);
            $this->assertTrue($injected);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
            $wpdb->last_error = '';
        }
        foreach ($ids as $id) {
            $this->assertSame('private', ll_tools_get_wordset_visibility($id, $complete));
            $this->assertTrue($complete);
        }
    }

    public function test_category_term_resolution_reports_query_failure_and_recovers(): void
    {
        global $wpdb;

        $category_name = 'Resolution Failure Category';
        $category_slug = 'resolution-failure-category-' . strtolower(wp_generate_uuid4());
        $category_id = $this->ensure_term('word-category', $category_name, $category_slug);
        clean_term_cache($category_id, 'word-category');

        $injected = false;
        $query_filter = static function (string $query) use ($wpdb, $category_slug, &$injected): string {
            if (
                !$injected
                && stripos($query, "FROM {$wpdb->terms} AS t") !== false
                && stripos($query, 'word-category') !== false
                && stripos($query, $category_slug) !== false
            ) {
                $injected = true;
                return "SELECT t.*, tt.* FROM {$wpdb->terms}_ll_tools_missing AS t";
            }

            return $query;
        };

        $previous_suppress_errors = $wpdb->suppress_errors(true);
        add_filter('query', $query_filter);
        try {
            $complete = true;
            $this->assertNull(ll_tools_resolve_word_category_term($category_slug, $complete));
            $this->assertFalse($complete);
            $this->assertTrue($injected, 'Expected the category lookup query failure to be injected.');
        } finally {
            remove_filter('query', $query_filter);
            $wpdb->suppress_errors($previous_suppress_errors);
            $wpdb->last_error = '';
        }

        $complete = false;
        $resolved = ll_tools_resolve_word_category_term($category_slug, $complete);
        $this->assertInstanceOf(WP_Term::class, $resolved);
        $this->assertSame($category_id, (int) $resolved->term_id);
        $this->assertTrue($complete);
    }

    public function test_private_wordset_is_hidden_from_public_flashcard_queries_and_initial_render(): void
    {
        $min_words_filter = static function (): int {
            return 1;
        };
        add_filter('ll_tools_quiz_min_words', $min_words_filter);

        try {
            $wordset_id = $this->ensure_term('wordset', 'Private Flashcard Wordset', 'private-flashcard-wordset');
            update_term_meta($wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');

            $category_id = $this->ensure_term('word-category', 'Public Flashcard Category', 'public-flashcard-category');
            update_term_meta($category_id, 'll_quiz_prompt_type', 'text_title');
            update_term_meta($category_id, 'll_quiz_option_type', 'text_title');

            $word_id = $this->create_word($wordset_id, $category_id, 'Private Flashcard Word', 'Private Flashcard Translation');

            wp_set_current_user(0);

            $rows = ll_get_words_by_category('Public Flashcard Category', 'text_title', [$wordset_id], [
                'prompt_type' => 'text_title',
                'option_type' => 'text_title',
            ]);
            $count = ll_get_words_by_category_count('Public Flashcard Category', 'text_title', [$wordset_id], [
                'prompt_type' => 'text_title',
                'option_type' => 'text_title',
            ]);

            $this->assertSame([], $rows);
            $this->assertSame(0, $count);
            $this->assertFalse(ll_tools_user_can_view_wordset($wordset_id, 0));

            $shortcode = do_shortcode('[flashcard_widget category="Public Flashcard Category" wordset="private-flashcard-wordset" wordset_fallback="false"]');
            $this->assertStringContainsString('id="ll-tools-flashcard-container"', $shortcode);

            $localized_data = wp_scripts()->get_data('ll-tools-flashcard-audio', 'data');
            $this->assertIsString($localized_data);
            $this->assertStringContainsString('"wordsetIds":[]', $localized_data);
            $this->assertStringNotContainsString('Private Flashcard Word', $localized_data);
            $this->assertStringNotContainsString('Private Flashcard Translation', $localized_data);
            $this->assertStringNotContainsString('"Public Flashcard Category"', $localized_data);

            $_POST = [
                'category' => 'Public Flashcard Category',
                'display_mode' => 'text_title',
                'option_type' => 'text_title',
                'prompt_type' => 'text_title',
                'wordset' => 'private-flashcard-wordset',
                'wordset_fallback' => '0',
            ];
            $_REQUEST = $_POST;

            try {
                $ajax_response = $this->run_json_endpoint(static function (): void {
                    ll_get_words_by_category_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertTrue((bool) ($ajax_response['success'] ?? false));
            $this->assertSame([], $ajax_response['data'] ?? null);

            $admin_id = self::factory()->user->create(['role' => 'administrator']);
            wp_set_current_user($admin_id);

            $admin_rows = ll_get_words_by_category('Public Flashcard Category', 'text_title', [$wordset_id], [
                'prompt_type' => 'text_title',
                'option_type' => 'text_title',
            ]);
            $admin_count = ll_get_words_by_category_count('Public Flashcard Category', 'text_title', [$wordset_id], [
                'prompt_type' => 'text_title',
                'option_type' => 'text_title',
            ]);

            $this->assertCount(1, $admin_rows);
            $this->assertSame($word_id, (int) ($admin_rows[0]['id'] ?? 0));
            $this->assertSame(1, $admin_count);
        } finally {
            wp_set_current_user(0);
            remove_filter('ll_tools_quiz_min_words', $min_words_filter);
        }
    }

    public function test_private_category_recorder_queue_and_new_word_flow_require_assignment(): void
    {
        ll_tools_register_or_refresh_audio_recorder_role();

        $wordset_id = $this->ensure_term('wordset', 'Recorder Private Wordset', 'recorder-private-wordset');
        $category_id = $this->create_private_category('Recorder Private Category', 'recorder-private-category');
        $this->ensure_term('recording_type', 'Isolation', 'isolation');
        $this->ensure_term('recording_type', 'Question', 'question');
        update_term_meta($category_id, 'll_desired_recording_types', ['isolation']);

        $attachment_id = $this->create_image_attachment('recorder-private-category.png');
        $image_id = self::factory()->post->create([
            'post_type' => 'word_images',
            'post_status' => 'publish',
            'post_title' => 'Recorder Private Image',
        ]);
        set_post_thumbnail($image_id, $attachment_id);
        wp_set_object_terms($image_id, [$category_id], 'word-category');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Recorder Private Word',
        ]);
        set_post_thumbnail($word_id, $attachment_id);
        wp_set_object_terms($word_id, [$category_id], 'word-category');
        wp_set_object_terms($word_id, [$wordset_id], 'wordset');
        $assigned_categories = wp_get_post_terms($word_id, 'word-category', [
            'orderby' => 'term_id',
            'order' => 'ASC',
        ]);
        $this->assertNotEmpty($assigned_categories);
        $assigned_category_term = $assigned_categories[0];
        $this->assertInstanceOf(WP_Term::class, $assigned_category_term);

        $recorder_id = self::factory()->user->create(['role' => 'audio_recorder']);
        update_user_meta($recorder_id, 'll_recording_config', [
            'wordset' => 'recorder-private-wordset',
            'allow_new_words' => '1',
        ]);
        wp_set_current_user($recorder_id);

        $hidden_items = ll_get_images_needing_audio('recorder-private-category', [$wordset_id], '', '', true);
        $this->assertSame([], $hidden_items);

        $protected_types_before = get_term_meta($category_id, 'll_desired_recording_types', true);

        $_POST = [
            'nonce' => wp_create_nonce('ll_upload_recording'),
            'word_text_target' => 'Blocked Private Word',
            'word_text_translation' => 'Blocked Translation',
            'create_category' => '1',
            'new_category_name' => 'Recorder Private Category',
            'new_category_types' => ['question'],
            'wordset_ids' => wp_json_encode([$wordset_id]),
            'include_types' => '',
            'exclude_types' => '',
        ];
        $_REQUEST = $_POST;

        try {
            $blocked_response = $this->run_json_endpoint(static function (): void {
                ll_prepare_new_word_recording_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertFalse((bool) ($blocked_response['success'] ?? true));
        $this->assertSame('You do not have access to that category.', (string) ($blocked_response['data'] ?? ''));
        $this->assertSame($protected_types_before, get_term_meta($category_id, 'll_desired_recording_types', true));
        $this->assertSame(0, $this->count_words_by_title('Blocked Private Word'));

        update_term_meta($category_id, LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY, [$recorder_id]);

        $visible_items = ll_get_images_needing_audio('recorder-private-category', [$wordset_id], '', '', true);
        $this->assertCount(1, $visible_items);
        $this->assertSame($word_id, (int) ($visible_items[0]['word_id'] ?? 0));

        $_POST = [
            'nonce' => wp_create_nonce('ll_upload_recording'),
            'word_text_target' => 'Allowed Private Word',
            'word_text_translation' => 'Allowed Translation',
            'create_category' => '1',
            'new_category_name' => 'Recorder Private Category',
            'new_category_types' => ['question'],
            'wordset_ids' => wp_json_encode([$wordset_id]),
            'include_types' => '',
            'exclude_types' => '',
        ];
        $_REQUEST = $_POST;

        try {
            $allowed_response = $this->run_json_endpoint(static function (): void {
                ll_prepare_new_word_recording_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue((bool) ($allowed_response['success'] ?? false));
        $this->assertCount(1, (array) ($allowed_response['data']['recording_types'] ?? []));
        $this->assertSame('question', (string) ($allowed_response['data']['recording_types'][0]['slug'] ?? ''));
        $this->assertSame((int) $assigned_category_term->term_id, (int) ($allowed_response['data']['category']['term_id'] ?? 0));
        $this->assertSame(['question'], array_values((array) get_term_meta((int) $assigned_category_term->term_id, 'll_desired_recording_types', true)));
        $this->assertSame(1, $this->count_words_by_title('Allowed Private Word'));
    }

    /**
     * @return array<string, mixed>
     */
    private function run_json_endpoint(callable $callback): array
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

    private function ensure_term(string $taxonomy, string $name, string $slug): int
    {
        $existing = get_term_by('slug', $slug, $taxonomy);
        if ($existing instanceof WP_Term) {
            return (int) $existing->term_id;
        }

        $created = wp_insert_term($name, $taxonomy, ['slug' => $slug]);
        $this->assertFalse(is_wp_error($created));
        $this->assertIsArray($created);

        return (int) $created['term_id'];
    }

    private function create_private_category(string $name, string $slug): int
    {
        $category_id = $this->ensure_term('word-category', $name, $slug);
        update_term_meta($category_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        update_term_meta($category_id, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_title');

        return $category_id;
    }

    private function create_word(int $wordset_id, int $category_id, string $title, string $translation): int
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title,
        ]);
        update_post_meta($word_id, 'word_translation', $translation);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);

        return (int) $word_id;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return int[]
     */
    private function category_ids_from_rows(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private function count_words_by_title(string $title): int
    {
        $posts = get_posts([
            'post_type' => 'words',
            'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
            'title' => $title,
            'posts_per_page' => -1,
            'fields' => 'ids',
        ]);

        return is_array($posts) ? count($posts) : 0;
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
            'post_title' => preg_replace('/\.[^.]+$/', '', basename($file_path)),
            'post_content' => '',
            'post_status' => 'inherit',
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

        return (int) $attachment_id;
    }
}
