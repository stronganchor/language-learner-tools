<?php
declare(strict_types=1);

final class VocabLessonDeferredGridTest extends LL_Tools_TestCase
{
    private const ONE_PIXEL_PNG_BASE64 =
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO8Bf6kAAAAASUVORK5CYII=';

    public function test_public_lesson_grid_links_to_the_card_without_request_parameters(): void
    {
        wp_set_current_user(0);
        $fixture = $this->createDeferredGridFixture('Shared word');
        $response = $this->postVocabLessonGridAjax($fixture['lesson_id']);
        $this->assertTrue($response['success']);
        $href = get_permalink($fixture['lesson_id']) . '#word-' . $fixture['word_id'];
        $this->assertStringContainsString('class="ll-lesson-word-link" href="' . esc_url($href) . '"', $response['data']['html']);
    }

    public function test_prompt_card_grid_preserves_learner_stars_when_localizing_lesson_assets(): void
    {
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = get_term(self::factory()->term->create(['taxonomy' => 'word-category']), 'word-category');
        wp_set_current_user($uid);
        update_user_meta($uid, LL_TOOLS_USER_STARRED_META, [711, 712]);
        update_user_meta($uid, LL_TOOLS_USER_FAST_TRANSITIONS_META, '1');
        ll_tools_vocab_lesson_enqueue_word_grid_assets($ws, $category);
        $this->assertMatchesRegularExpression('/"starred_word_ids":\s*\[711,\s*712\]/', (string) wp_scripts()->get_data('ll-tools-word-grid', 'data'));
        $this->assertMatchesRegularExpression('/"fast_transitions":\s*true/', (string) wp_scripts()->get_data('ll-tools-word-grid', 'data'));
    }

    public function test_visibility_read_failure_cannot_publish_an_empty_small_or_paged_grid(): void
    {
        $original_status = http_response_code();
        wp_set_current_user(0);
        foreach ([false, true] as $paged) {
            $fixture = $this->createDeferredGridFixture('Visibility Failure ' . ($paged ? 'Paged' : 'Small'));
            $force_pages = static fn(): bool => $paged;
            add_filter('ll_tools_vocab_lesson_grid_should_use_paged_loading', $force_pages);
            $order_key = ll_tools_vocab_lesson_grid_order_cache_key($fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id']);
            if ($paged) {
                $state = ll_tools_vocab_lesson_grid_advance_order_state($order_key, $fixture['lesson_id'], get_term($fixture['wordset_id'], 'wordset'), get_term($fixture['category_id'], 'word-category'));
                $this->assertIsArray($state);
                $this->assertTrue($state['complete']);
            }
            $fault = static function ($terms, array $object_ids, array $taxonomies, array $args) use ($fixture) {
                return in_array($fixture['word_id'], array_map('intval', $object_ids), true)
                    && in_array('wordset', $taxonomies, true)
                    && !empty($args['suppress_filter']) && ($args['fields'] ?? '') === 'all_with_object_id'
                    ? new WP_Error('test-visibility-unavailable') : $terms;
            };
            add_filter('get_object_terms', $fault, 10, 4);
            try {
                $failed = $this->postVocabLessonGridAjax($fixture['lesson_id']);
                $this->assertFalse($failed['success']);
                $this->assertSame('visibility_unavailable', $failed['data']['code']);
                $this->assertSame(5, $failed['data']['retry_after']);
                $this->assertNull(ll_tools_vocab_lesson_grid_public_cache_get($fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id']));
                $page_key = ll_tools_vocab_lesson_grid_page_cache_key($order_key, 0, ll_tools_vocab_lesson_grid_page_size($fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id']));
                $this->assertNull(ll_tools_vocab_lesson_grid_page_cache_get($page_key));
            } finally {
                remove_filter('get_object_terms', $fault);
            }
            try {
                $retry = $this->postVocabLessonGridAjax($fixture['lesson_id']);
                $this->assertTrue($retry['success']);
                $this->assertStringContainsString((string) $fixture['word_id'], $retry['data']['html']);
            } finally {
                remove_filter('ll_tools_vocab_lesson_grid_should_use_paged_loading', $force_pages);
                if (!headers_sent()) {
                    http_response_code($original_status ?: 200);
                }
            }
        }
    }

    public function test_paged_cold_misses_share_client_budget_while_completed_page_hits_bypass_it(): void
    {
        wp_set_current_user(0);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.208';
        $first = $this->createDeferredGridFixture('Paged Admission First');
        $second = $this->createDeferredGridFixture('Paged Admission Second');
        $force_pages = static fn(): bool => true;
        $ip_limit = static fn(): int => 1;
        add_filter('ll_tools_vocab_lesson_grid_should_use_paged_loading', $force_pages);
        add_filter('ll_tools_vocab_lesson_grid_public_cache_miss_ip_limit', $ip_limit);
        try {
            $response = $this->postVocabLessonGridAjax($first['lesson_id']);
            $this->assertTrue($response['success']);
            $this->assertTrue($response['data']['paged']);
            $this->assertFalse($response['data']['preparing']);
            $order_key = ll_tools_vocab_lesson_grid_order_cache_key($first['lesson_id'], $first['wordset_id'], $first['category_id']);
            wp_cache_delete($order_key, 'll_tools_vocab_lesson');
            delete_transient($order_key);
            $hit = $this->postVocabLessonGridAjax($first['lesson_id']);
            $this->assertTrue($hit['success']);
            $this->assertSame($response['data'], $hit['data']);
            $this->assertNull(ll_tools_vocab_lesson_grid_order_state_get($order_key), 'A cached page does not restart the expired order scan.');

            $denied = $this->postVocabLessonGridAjax($second['lesson_id']);
            $this->assertFalse($denied['success']);
            $this->assertSame('rate_limited', $denied['data']['code']);
            $this->assertGreaterThan(0, $denied['data']['retry_after']);
            $second_key = ll_tools_vocab_lesson_grid_order_cache_key($second['lesson_id'], $second['wordset_id'], $second['category_id']);
            $this->assertNull(ll_tools_vocab_lesson_grid_order_state_get($second_key), 'Denied work never starts the second lesson scan.');
        } finally {
            remove_filter('ll_tools_vocab_lesson_grid_should_use_paged_loading', $force_pages);
            remove_filter('ll_tools_vocab_lesson_grid_public_cache_miss_ip_limit', $ip_limit);
            ll_tools_public_ajax_reset_counter(ll_tools_vocab_lesson_grid_public_cache_miss_counter_prefix('ip'), '203.0.113.208');
            unset($_SERVER['REMOTE_ADDR']);
        }
    }

    public function test_failed_order_checkpoint_never_claims_progress_and_can_retry_cleanly(): void
    {
        global $wpdb;
        $fixture = $this->createDeferredGridFixture('Checkpoint Failure');
        $wordset = get_term($fixture['wordset_id'], 'wordset');
        $category = get_term($fixture['category_id'], 'word-category');
        $key = ll_tools_vocab_lesson_grid_order_cache_key($fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id']);
        $reject_checkpoint = static function (string $sql) use ($wpdb, $key): string {
            if ((stripos($sql, 'INSERT') === 0 || stripos($sql, 'UPDATE') === 0)
                && strpos($sql, $wpdb->options) !== false && strpos($sql, '_transient_' . $key) !== false) {
                return 'SELECT * FROM ll_tools_intentionally_missing_checkpoint_table';
            }
            return $sql;
        };
        $old_suppression = $wpdb->suppress_errors(true);
        add_filter('query', $reject_checkpoint);
        try {
            $failed = ll_tools_vocab_lesson_grid_advance_order_state($key, $fixture['lesson_id'], $wordset, $category);
        } finally {
            remove_filter('query', $reject_checkpoint);
            $wpdb->suppress_errors($old_suppression);
            $wpdb->last_error = '';
        }
        $this->assertWPError($failed);
        $this->assertSame('checkpoint_failed', $failed->get_error_code());
        $this->assertNull(ll_tools_vocab_lesson_grid_order_state_get($key));
        $this->assertFalse(wp_cache_get($key, 'll_tools_vocab_lesson'));
        $retry = ll_tools_vocab_lesson_grid_advance_order_state($key, $fixture['lesson_id'], $wordset, $category);
        $this->assertIsArray($retry);
        $this->assertTrue($retry['complete']);
        $this->assertSame([$fixture['word_id']], $retry['ordered_ids']);
        $this->assertSame($retry, get_transient($key));
        $this->assertTrue(ll_tools_vocab_lesson_grid_order_state_set($key, $retry), 'An unchanged durable checkpoint is still a successful save.');
    }

    public function test_failed_order_checkpoint_update_preserves_prior_frontier_without_duplicate_rows(): void
    {
        global $wpdb;
        $fixture = $this->createDeferredGridFixture('Checkpoint Prior State');
        $secondWordId = (int) self::factory()->post->create([
            'post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Checkpoint Second Word',
        ]);
        wp_set_post_terms($secondWordId, [$fixture['wordset_id']], 'wordset', false);
        wp_set_post_terms($secondWordId, [$fixture['category_id']], 'word-category', false);
        update_post_meta($secondWordId, 'word_translation', 'Checkpoint Second Translation');
        $this->createAudioRecording($secondWordId, 'isolation', 'checkpoint-second.mp3');
        $this->completeLlToolsSimulatedRequest();
        $wordset = get_term($fixture['wordset_id'], 'wordset');
        $category = get_term($fixture['category_id'], 'word-category');
        $key = ll_tools_vocab_lesson_grid_order_cache_key($fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id']);
        $firstWord = get_post($fixture['word_id']);
        $prior = [
            'schema' => 2, 'cursor_id' => $fixture['word_id'], 'scanned' => 1,
            'rows' => [[
                'id' => $fixture['word_id'], 't' => $firstWord->post_title, 'd' => $firstWord->post_date,
                'w' => $firstWord->post_title, 'x' => 'Checkpoint Prior State Translation',
                's' => true, 'i' => 0, 'h' => '',
            ]],
            'ordered_ids' => [], 'complete' => false, 'started_at' => time(),
        ];
        $this->assertTrue(ll_tools_vocab_lesson_grid_order_state_set($key, $prior));
        $failedUpdate = false;
        $rejectUpdate = static function (string $sql) use ($wpdb, $key, &$failedUpdate): string {
            if (stripos($sql, 'UPDATE') === 0 && strpos($sql, $wpdb->options) !== false
                && strpos($sql, '_transient_' . $key) !== false) {
                $failedUpdate = true;
                return 'SELECT * FROM ll_tools_intentionally_missing_checkpoint_update_table';
            }
            return $sql;
        };
        $oldSuppression = $wpdb->suppress_errors(true);
        add_filter('query', $rejectUpdate);
        try {
            $failed = ll_tools_vocab_lesson_grid_advance_order_state($key, $fixture['lesson_id'], $wordset, $category);
        } finally {
            remove_filter('query', $rejectUpdate);
            $wpdb->suppress_errors($oldSuppression);
            $wpdb->last_error = '';
        }
        $this->assertTrue($failedUpdate);
        $this->assertWPError($failed);
        $this->assertSame('checkpoint_failed', $failed->get_error_code());
        $this->assertFalse(wp_cache_get($key, 'll_tools_vocab_lesson'));
        $this->assertSame($prior, get_transient($key), 'Failed progress must preserve the last durable scan frontier.');
        $retry = ll_tools_vocab_lesson_grid_advance_order_state($key, $fixture['lesson_id'], $wordset, $category);
        $this->assertIsArray($retry);
        $this->assertTrue($retry['complete']);
        $this->assertSame(2, $retry['scanned']);
        $expectedIds = [$fixture['word_id'], $secondWordId];
        $actualIds = $retry['ordered_ids'];
        sort($expectedIds, SORT_NUMERIC);
        sort($actualIds, SORT_NUMERIC);
        $this->assertSame($expectedIds, $actualIds);
        $this->assertCount(2, $retry['ordered_ids']);
        $this->assertSame($retry, get_transient($key));
    }

    public function test_lesson_grid_ajax_returns_rendered_word_grid_markup(): void
    {
        $wordset = wp_insert_term('Deferred Grid Wordset', 'wordset', ['slug' => 'deferred-grid-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Grid Category', 'word-category', ['slug' => 'deferred-grid-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
        $this->createRecordingType('isolation', 'Isolation');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Nehir',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'River');
        $this->createAudioRecording($word_id, 'isolation', 'deferred-grid-nehir.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('data-ll-word-grid', $html);
        $this->assertStringContainsString('Nehir', $html);
        $this->assertStringContainsString('River', $html);

        $cached_html = ll_tools_vocab_lesson_grid_public_cache_get($lesson_id, $wordset_id, $category_id);
        $this->assertIsString($cached_html);
        $this->assertStringContainsString('Nehir', $cached_html);
        $cache_key = ll_tools_vocab_lesson_grid_public_cache_key($lesson_id, $wordset_id, $category_id);
        $this->assertFalse(get_option(ll_tools_vocab_lesson_grid_public_cache_lock_option($cache_key), false));

        ll_tools_bump_category_cache_version([$category_id]);
        $this->assertNull(ll_tools_vocab_lesson_grid_public_cache_get($lesson_id, $wordset_id, $category_id));
    }

    public function test_lesson_grid_ajax_returns_retryable_error_when_public_cache_rebuild_lock_is_held(): void
    {
        wp_set_current_user(0);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.21';

        $fixture = $this->createDeferredGridFixture('Locked Public Grid');
        $cache_key = ll_tools_vocab_lesson_grid_public_cache_key(
            $fixture['lesson_id'],
            $fixture['wordset_id'],
            $fixture['category_id']
        );
        $lock_option = ll_tools_vocab_lesson_grid_public_cache_lock_option($cache_key);

        wp_cache_delete($cache_key, 'll_tools_vocab_lesson');
        delete_transient($cache_key);
        delete_option($lock_option);
        add_option($lock_option, (string) (time() + 30), '', false);

        $word_query_count = 0;
        $capture_query = static function (WP_Query $query) use (&$word_query_count): void {
            $post_type = $query->get('post_type');
            $post_types = is_array($post_type) ? $post_type : [$post_type];
            if (in_array('words', array_map('strval', $post_types), true)) {
                $word_query_count++;
            }
        };
        $no_wait = static function (): int {
            return 0;
        };

        add_action('pre_get_posts', $capture_query);
        add_filter('ll_tools_vocab_lesson_grid_public_cache_build_wait_ms', $no_wait);
        try {
            $response = $this->postVocabLessonGridAjax($fixture['lesson_id']);
        } finally {
            remove_filter('ll_tools_vocab_lesson_grid_public_cache_build_wait_ms', $no_wait);
            remove_action('pre_get_posts', $capture_query);
            delete_option($lock_option);
            unset($_SERVER['REMOTE_ADDR']);
        }

        $this->assertFalse($response['success']);
        $this->assertSame('cache_warming', (string) (($response['data'] ?? [])['code'] ?? ''));
        $this->assertSame(0, $word_query_count);
    }

    public function test_lesson_grid_public_cache_hits_bypass_miss_throttle(): void
    {
        wp_set_current_user(0);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.22';

        $fixture = $this->createDeferredGridFixture('Throttle Public Grid');
        $lesson_id = (int) $fixture['lesson_id'];
        $wordset_id = (int) $fixture['wordset_id'];
        $category_id = (int) $fixture['category_id'];
        $cached_grid_html = '<div data-ll-word-grid>Cached throttle grid</div>';

        ll_tools_vocab_lesson_grid_public_cache_set($lesson_id, $wordset_id, $category_id, $cached_grid_html);

        $config = ll_tools_vocab_lesson_grid_public_cache_miss_throttle_config();
        $window = (int) ($config['window'] ?? MINUTE_IN_SECONDS);
        set_transient(
            ll_tools_vocab_lesson_grid_public_cache_miss_throttle_key('lesson', (string) $lesson_id),
            (int) ($config['lesson_limit'] ?? 60),
            $window
        );
        set_transient(
            ll_tools_vocab_lesson_grid_public_cache_miss_throttle_key('ip', '203.0.113.22'),
            (int) ($config['ip_limit'] ?? 180),
            $window
        );

        try {
            $hit_response = $this->postVocabLessonGridAjax($lesson_id);
            $this->assertTrue($hit_response['success']);
            $this->assertSame($cached_grid_html, (string) (($hit_response['data'] ?? [])['html'] ?? ''));

            $cache_key = ll_tools_vocab_lesson_grid_public_cache_key($lesson_id, $wordset_id, $category_id);
            wp_cache_delete($cache_key, 'll_tools_vocab_lesson');
            delete_transient($cache_key);

            $miss_response = $this->postVocabLessonGridAjax($lesson_id);
        } finally {
            unset($_SERVER['REMOTE_ADDR']);
        }

        $this->assertFalse($miss_response['success']);
        $this->assertSame('rate_limited', (string) (($miss_response['data'] ?? [])['code'] ?? ''));
    }

    public function test_lesson_grid_cache_lock_release_preserves_successor_owner(): void
    {
        $cache_key = 'll_tools_vocab_grid_owner_test';
        ll_tools_public_ajax_reset_client_leases('ll_tools_vocab_grid_lock_', $cache_key);

        try {
            $this->assertTrue(ll_tools_vocab_lesson_grid_public_cache_acquire_build_lock($cache_key));
            $option_name = ll_tools_vocab_lesson_grid_public_cache_lock_option($cache_key);
            $successor_value = (time() + 30) . '|successor-owner';
            update_option($option_name, $successor_value, false);

            ll_tools_vocab_lesson_grid_public_cache_release_build_lock($cache_key);

            $this->assertSame($successor_value, get_option($option_name));
        } finally {
            unset($GLOBALS['ll_tools_vocab_lesson_grid_public_cache_leases'][$cache_key]);
            ll_tools_public_ajax_reset_client_leases('ll_tools_vocab_grid_lock_', $cache_key);
        }
    }

    public function test_lesson_grid_order_lock_takeover_and_release_are_exact_owner_operations(): void
    {
        $cache_key = 'll_tools_vocab_order_owner_test';
        $prefix = 'll_tools_vocab_order_lock_';
        ll_tools_public_ajax_reset_client_leases($prefix, $cache_key);

        try {
            $first_token = ll_tools_vocab_lesson_grid_acquire_order_lock($cache_key);
            $this->assertIsString($first_token);
            $this->assertNotSame('', $first_token);

            $option_name = ll_tools_vocab_lesson_grid_order_lock_option($cache_key);
            $successor_value = (time() + 60) . '|successor-owner';
            update_option($option_name, $successor_value, false);
            ll_tools_vocab_lesson_grid_release_order_lock($cache_key, $first_token);
            $this->assertSame($successor_value, get_option($option_name));

            update_option($option_name, (time() - 1) . '|expired-owner', false);
            $takeover_token = ll_tools_vocab_lesson_grid_acquire_order_lock($cache_key);
            $this->assertIsString($takeover_token);
            $this->assertNotSame('', $takeover_token);
            $this->assertSame($takeover_token, get_option($option_name));

            $blocked_contender = ll_tools_vocab_lesson_grid_acquire_order_lock($cache_key);
            $this->assertFalse($blocked_contender);
            $this->assertSame($takeover_token, get_option($option_name));

            ll_tools_vocab_lesson_grid_release_order_lock($cache_key, $takeover_token);
            $this->assertFalse(get_option($option_name, false));
            $timeout_names = ll_tools_public_ajax_client_lease_option_names($prefix, $cache_key, 1);
            $this->assertFalse(get_option($timeout_names['timeout'], false));
        } finally {
            unset($GLOBALS['ll_tools_vocab_lesson_grid_order_leases'][$cache_key]);
            ll_tools_public_ajax_reset_client_leases($prefix, $cache_key);
        }
    }

    public function test_lesson_grid_miss_admission_refunds_lesson_when_ip_is_full(): void
    {
        wp_set_current_user(0);
        $ip = '203.0.113.31';
        $_SERVER['REMOTE_ADDR'] = $ip;
        $lesson_limit = static function (): int {
            return 100;
        };
        $ip_limit = static function (): int {
            return 1;
        };
        add_filter('ll_tools_vocab_lesson_grid_public_cache_miss_lesson_limit', $lesson_limit);
        add_filter('ll_tools_vocab_lesson_grid_public_cache_miss_ip_limit', $ip_limit);

        try {
            $first = ll_tools_vocab_lesson_grid_public_cache_reserve_miss(901);
            $blocked = ll_tools_vocab_lesson_grid_public_cache_reserve_miss(902);
            $config = ll_tools_vocab_lesson_grid_public_cache_miss_throttle_config();
            $second_lesson = ll_tools_public_ajax_counter_status(
                ll_tools_vocab_lesson_grid_public_cache_miss_counter_prefix('lesson'),
                '902',
                100,
                (int) $config['window']
            );

            $this->assertTrue($first['allowed']);
            $this->assertFalse($blocked['allowed']);
            $this->assertSame('ip', $blocked['scope']);
            $this->assertSame(0, $second_lesson['count']);
        } finally {
            ll_tools_public_ajax_reset_counter(ll_tools_vocab_lesson_grid_public_cache_miss_counter_prefix('lesson'), '901');
            ll_tools_public_ajax_reset_counter(ll_tools_vocab_lesson_grid_public_cache_miss_counter_prefix('lesson'), '902');
            ll_tools_public_ajax_reset_counter(ll_tools_vocab_lesson_grid_public_cache_miss_counter_prefix('ip'), $ip);
            remove_filter('ll_tools_vocab_lesson_grid_public_cache_miss_lesson_limit', $lesson_limit);
            remove_filter('ll_tools_vocab_lesson_grid_public_cache_miss_ip_limit', $ip_limit);
            unset($_SERVER['REMOTE_ADDR']);
        }
    }

    public function test_title_backed_audio_translation_lesson_grid_uses_category_labels(): void
    {
        $wordset = wp_insert_term('Title Backed Grid Wordset', 'wordset', ['slug' => 'title-backed-grid-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, 'll_wordset_word_title_language_role', 'translation');

        $category = wp_insert_term('Title Backed Grid Category', 'word-category', ['slug' => 'title-backed-grid-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
        update_term_meta($category_id, 'use_word_titles_for_audio', '1');
        $this->createRecordingType('isolation', 'Isolation');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Bin yo',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', '1');
        update_post_meta($word_id, 'word_english_meaning', '1');
        $this->createAudioRecording($word_id, 'isolation', 'title-backed-grid-bin-yo.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Title Backed Grid Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $context = ll_tools_word_grid_resolve_context([
            'category' => 'title-backed-grid-category',
            'wordset' => 'title-backed-grid-wordset',
            'deepest_only' => true,
            'lesson_id' => $lesson_id,
        ]);
        $spec = ll_tools_word_grid_get_shell_spec($context);
        $cards = (array) ($spec['cards'] ?? []);
        $this->assertNotEmpty($cards);
        $this->assertSame('Bin yo', (string) ($cards[0]['word_text'] ?? ''));
        $this->assertSame('1', (string) ($cards[0]['translation_text'] ?? ''));

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Bin yo', $html);
        $this->assertStringContainsString('data-ll-word-translation dir="auto">1</span>', $html);
    }

    public function test_lesson_grid_ajax_decodes_stored_entities_for_visible_text(): void
    {
        $wordset = wp_insert_term('Encoded Entity Grid Wordset', 'wordset', ['slug' => 'encoded-entity-grid-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Encoded Entity Grid Category', 'word-category', ['slug' => 'encoded-entity-grid-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
        $this->createRecordingType('isolation', 'Isolation');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'She can&#8217;t open &amp; close the door',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'Kap&#305;y&#305; a&ccedil;am&#305;yor &amp; bekliyor');
        $this->createAudioRecording($word_id, 'isolation', 'encoded-entity-grid-word.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Encoded Entity Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');
        $visible_text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringNotContainsString('&amp;#8217;', $html);
        $this->assertStringNotContainsString('&amp;#305;', $html);
        $this->assertStringNotContainsString('&amp;ccedil;', $html);
        $this->assertStringContainsString(
            html_entity_decode('She can&#8217;t open &amp; close the door', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $visible_text
        );
        $this->assertStringContainsString(
            html_entity_decode('Kap&#305;y&#305; a&ccedil;am&#305;yor &amp; bekliyor', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $visible_text
        );
    }

    public function test_lesson_grid_ajax_shows_draft_words_to_staff_with_audio_status_notes(): void
    {
        $wordset = wp_insert_term('Deferred Draft Wordset', 'wordset', ['slug' => 'deferred-draft-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Draft Category', 'word-category', ['slug' => 'deferred-draft-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
        $this->createRecordingType('isolation', 'Isolation');

        $published_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Published Visible',
        ]);
        wp_set_post_terms($published_word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($published_word_id, [$wordset_id], 'wordset', false);
        update_post_meta($published_word_id, 'word_translation', 'Ready');
        $this->createAudioRecording($published_word_id, 'isolation', 'published-visible.mp3');

        $draft_no_audio_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_title' => 'Draft No Audio',
        ]);
        wp_set_post_terms($draft_no_audio_id, [$category_id], 'word-category', false);
        wp_set_post_terms($draft_no_audio_id, [$wordset_id], 'wordset', false);
        update_post_meta($draft_no_audio_id, 'word_translation', 'Missing audio');

        $draft_unpublished_audio_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_title' => 'Draft Unpublished Audio',
        ]);
        wp_set_post_terms($draft_unpublished_audio_id, [$category_id], 'word-category', false);
        wp_set_post_terms($draft_unpublished_audio_id, [$wordset_id], 'wordset', false);
        update_post_meta($draft_unpublished_audio_id, 'word_translation', 'Audio pending');

        $audio_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'draft',
            'post_parent' => $draft_unpublished_audio_id,
            'post_title' => 'Draft child audio',
        ]);
        update_post_meta($audio_id, 'audio_file_path', '/wp-content/uploads/draft-unpublished-audio.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Draft Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $public_response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($public_response['success']);
        $public_html = (string) (($public_response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Published Visible', $public_html);
        $this->assertStringNotContainsString('Draft No Audio', $public_html);
        $this->assertStringNotContainsString('Draft Unpublished Audio', $public_html);
        $this->assertStringNotContainsString('ll-word-item--draft', $public_html);

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        $admin = get_user_by('id', $admin_id);
        $this->assertInstanceOf(WP_User::class, $admin);
        $admin->add_cap('view_ll_tools');
        wp_set_current_user($admin_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $staff_response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($staff_response['success']);
        $staff_html = (string) (($staff_response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Published Visible', $staff_html);
        $this->assertStringContainsString('Draft No Audio', $staff_html);
        $this->assertStringContainsString('Draft Unpublished Audio', $staff_html);
        $this->assertSame(2, substr_count($staff_html, 'll-word-item--draft'));
        $this->assertSame(2, substr_count($staff_html, 'data-ll-word-status="draft"'));
        $this->assertStringContainsString('No audio recording yet.', $staff_html);
        $this->assertStringContainsString('Audio exists but is not published yet.', $staff_html);
    }

    public function test_lesson_grid_ajax_shows_published_image_mismatches_to_staff_at_bottom(): void
    {
        $wordset = wp_insert_term('Deferred Presentation Hidden Wordset', 'wordset', ['slug' => 'deferred-presentation-hidden-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Presentation Hidden Category', 'word-category', ['slug' => 'deferred-presentation-hidden-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'image');
        $this->createRecordingType('isolation', 'Isolation');

        $alpha_id = $this->createWordWithThumbnail('Alpha Visible', $category_id, $wordset_id, 'alpha-visible.png');
        update_post_meta($alpha_id, 'word_translation', 'Alpha');
        $this->createAudioRecording($alpha_id, 'isolation', 'alpha-visible.mp3');

        $hidden_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Middle Hidden',
        ]);
        wp_set_post_terms($hidden_id, [$category_id], 'word-category', false);
        wp_set_post_terms($hidden_id, [$wordset_id], 'wordset', false);
        update_post_meta($hidden_id, 'word_translation', 'Middle');
        $this->createAudioRecording($hidden_id, 'isolation', 'middle-hidden.mp3');

        $zebra_id = $this->createWordWithThumbnail('Zebra Visible', $category_id, $wordset_id, 'zebra-visible.png');
        update_post_meta($zebra_id, 'word_translation', 'Zebra');
        $this->createAudioRecording($zebra_id, 'isolation', 'zebra-visible.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Presentation Hidden Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        wp_set_current_user(0);
        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $public_response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($public_response['success']);
        $public_html = (string) (($public_response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Alpha Visible', $public_html);
        $this->assertStringContainsString('Zebra Visible', $public_html);
        $this->assertStringNotContainsString('Middle Hidden', $public_html);
        // The public permalink itself includes the fixture's "presentation-hidden" slug.
        $this->assertStringNotContainsString('ll-word-item--presentation-hidden', $public_html);
        $this->assertStringNotContainsString('data-ll-word-presentation-hidden', $public_html);
        $this->assertStringNotContainsString('#word-' . $hidden_id . '"', $public_html);

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        $admin = get_user_by('id', $admin_id);
        $this->assertInstanceOf(WP_User::class, $admin);
        $admin->add_cap('view_ll_tools');
        wp_set_current_user($admin_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $staff_response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($staff_response['success']);
        $staff_html = (string) (($staff_response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Alpha Visible', $staff_html);
        $this->assertStringContainsString('Zebra Visible', $staff_html);
        $this->assertStringContainsString('Middle Hidden', $staff_html);
        $this->assertStringContainsString('ll-word-item--presentation-hidden', $staff_html);
        $this->assertStringContainsString('ll-word-item--no-image', $staff_html);
        $this->assertStringContainsString('data-ll-word-status="publish" data-ll-word-presentation-hidden="1"', $staff_html);
        $this->assertStringContainsString('ll-word-draft-notice__badge">Hidden', $staff_html);
        $this->assertStringContainsString('Published but hidden. Reason: missing image.', $staff_html);
        $this->assertStringNotContainsString('#word-' . $hidden_id . '"', $staff_html);

        $position_alpha = strpos($staff_html, 'Alpha Visible');
        $position_zebra = strpos($staff_html, 'Zebra Visible');
        $position_hidden = strpos($staff_html, 'Middle Hidden');
        $this->assertIsInt($position_alpha);
        $this->assertIsInt($position_zebra);
        $this->assertIsInt($position_hidden);
        $this->assertGreaterThan($position_alpha, $position_hidden);
        $this->assertGreaterThan($position_zebra, $position_hidden);

        $doing_ajax = static function (): bool {
            return true;
        };
        add_filter('wp_doing_ajax', $doing_ajax);
        $GLOBALS['ll_tools_word_grid_force_lesson_context'] = true;
        try {
            $specific_staff_html = ll_tools_word_grid_shortcode([
                'category' => 'deferred-presentation-hidden-category',
                'wordset' => 'deferred-presentation-hidden-wordset',
                'deepest_only' => true,
                'lesson_id' => $lesson_id,
                'word_ids' => implode(',', [$alpha_id, $hidden_id]),
            ]);
        } finally {
            unset($GLOBALS['ll_tools_word_grid_force_lesson_context']);
            remove_filter('wp_doing_ajax', $doing_ajax);
        }
        $this->assertStringContainsString('Alpha Visible', $specific_staff_html);
        $this->assertStringContainsString('Middle Hidden', $specific_staff_html);
        $this->assertStringContainsString('data-ll-word-presentation-hidden-reason="missing_image"', $specific_staff_html);
    }

    public function test_lesson_grid_ajax_shows_published_audio_mismatches_to_staff_at_bottom(): void
    {
        $wordset = wp_insert_term('Deferred Audio Hidden Wordset', 'wordset', ['slug' => 'deferred-audio-hidden-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Audio Hidden Category', 'word-category', ['slug' => 'deferred-audio-hidden-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'image');
        $this->createRecordingType('isolation', 'Isolation');

        $alpha_id = $this->createWordWithThumbnail('Audio Alpha Visible', $category_id, $wordset_id, 'audio-alpha-visible.png');
        $this->createAudioRecording($alpha_id, 'isolation', 'audio-alpha-visible.mp3');

        $hidden_id = $this->createWordWithThumbnail('Audio Middle Hidden', $category_id, $wordset_id, 'audio-middle-hidden.png');
        $this->assertGreaterThan(0, $hidden_id);

        $zebra_id = $this->createWordWithThumbnail('Audio Zebra Visible', $category_id, $wordset_id, 'audio-zebra-visible.png');
        $this->createAudioRecording($zebra_id, 'isolation', 'audio-zebra-visible.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Audio Hidden Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        wp_set_current_user(0);
        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $public_response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($public_response['success']);
        $public_html = (string) (($public_response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Audio Alpha Visible', $public_html);
        $this->assertStringContainsString('Audio Zebra Visible', $public_html);
        $this->assertStringNotContainsString('Audio Middle Hidden', $public_html);

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        $admin = get_user_by('id', $admin_id);
        $this->assertInstanceOf(WP_User::class, $admin);
        $admin->add_cap('view_ll_tools');
        wp_set_current_user($admin_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $staff_response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($staff_response['success']);
        $staff_html = (string) (($staff_response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Audio Alpha Visible', $staff_html);
        $this->assertStringContainsString('Audio Zebra Visible', $staff_html);
        $this->assertStringContainsString('Audio Middle Hidden', $staff_html);
        $this->assertStringContainsString('ll-word-item--presentation-hidden', $staff_html);
        $this->assertStringContainsString('data-ll-word-presentation-hidden-reason="missing_audio"', $staff_html);
        $this->assertStringContainsString('ll-word-draft-notice__badge">Hidden', $staff_html);
        $this->assertStringContainsString('Published but hidden. Reason: missing audio.', $staff_html);

        $position_alpha = strpos($staff_html, 'Audio Alpha Visible');
        $position_zebra = strpos($staff_html, 'Audio Zebra Visible');
        $position_hidden = strpos($staff_html, 'Audio Middle Hidden');
        $this->assertIsInt($position_alpha);
        $this->assertIsInt($position_zebra);
        $this->assertIsInt($position_hidden);
        $this->assertGreaterThan($position_alpha, $position_hidden);
        $this->assertGreaterThan($position_zebra, $position_hidden);
    }

    public function test_lesson_grid_ajax_renders_prompt_card_question_and_audio_answers(): void
    {
        $wordset = wp_insert_term('Deferred Prompt Card Wordset', 'wordset', ['slug' => 'deferred-prompt-card-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_RECORDING_TRANSCRIPTION_MODE_META_KEY, 'ipa');

        $prompt_category = wp_insert_term('Deferred Prompt Card Category', 'word-category', ['slug' => 'deferred-prompt-card-category']);
        $this->assertIsArray($prompt_category);
        $prompt_category_id = (int) $prompt_category['term_id'];

        $asset_category = wp_insert_term('Deferred Prompt Card Assets', 'word-category', ['slug' => 'deferred-prompt-card-assets']);
        $this->assertIsArray($asset_category);
        $asset_category_id = (int) $asset_category['term_id'];

        update_term_meta($prompt_category_id, 'll_quiz_prompt_type', 'image_audio');
        update_term_meta($prompt_category_id, 'll_quiz_option_type', 'audio');
        $this->createRecordingType('isolation', 'Isolation');

        $image_word_id = $this->createWordWithThumbnail('Prompt Image', $asset_category_id, $wordset_id, 'deferred-prompt-card-image.png');
        $correct_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Logos',
        ]);
        $wrong_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Doron',
        ]);
        wp_set_post_terms($correct_word_id, [$asset_category_id], 'word-category', false);
        wp_set_post_terms($wrong_word_id, [$asset_category_id], 'word-category', false);
        wp_set_post_terms($correct_word_id, [$wordset_id], 'wordset', false);
        wp_set_post_terms($wrong_word_id, [$wordset_id], 'wordset', false);
        update_post_meta($correct_word_id, 'word_translation', 'Word');
        update_post_meta($wrong_word_id, 'word_translation', 'Gift');

        $this->createAudioRecording($correct_word_id, 'isolation', 'prompt-card-logos.mp3', [
            'recording_text' => 'logos',
            'recording_translation' => 'word',
            'recording_ipa' => 'logos ipa',
        ]);
        $this->createAudioRecording($wrong_word_id, 'isolation', 'prompt-card-doron.mp3', [
            'recording_text' => 'doron',
            'recording_translation' => 'gift',
            'recording_ipa' => 'doron ipa',
        ]);

        $prompt_card_id = $this->createPromptCard($prompt_category_id, $wordset_id, [
            'title' => 'What is in the picture?',
            'prompt_text' => 'What is this?',
            'prompt_translation' => 'Identify the picture.',
            'prompt_transcription' => 'prompt ipa',
            'prompt_audio_url' => 'https://example.com/prompt-card-question.mp3',
            'prompt_image_word_id' => $image_word_id,
            'correct_answer_word_id' => $correct_word_id,
            'wrong_answer_word_ids' => [$wrong_word_id],
        ]);

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Prompt Card Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $prompt_category_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('ll-vocab-prompt-card-grid', $html);
        $this->assertStringContainsString('data-prompt-card-id="' . $prompt_card_id . '"', $html);
        $this->assertStringContainsString('ll-vocab-prompt-card__question-icon', $html);
        $this->assertStringContainsString('What is this?', $html);
        $this->assertStringContainsString('Identify the picture.', $html);
        $this->assertStringContainsString('prompt ipa', $html);
        $this->assertStringContainsString('https://example.com/prompt-card-question.mp3', $html);
        $this->assertStringContainsString('class="ll-vocab-prompt-card-answer is-correct"', $html);
        $this->assertStringContainsString('class="ll-vocab-prompt-card-answer is-wrong"', $html);
        $this->assertStringContainsString('Logos', $html);
        $this->assertStringContainsString('Word', $html);
        $this->assertStringContainsString('logos ipa', $html);
        $this->assertStringContainsString('Doron', $html);
        $this->assertStringContainsString('Gift', $html);
        $this->assertStringContainsString('doron ipa', $html);
        $this->assertStringContainsString('prompt-card-logos.mp3', $html);
        $this->assertStringContainsString('prompt-card-doron.mp3', $html);
        $this->assertStringNotContainsString('No words found', $html);

        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        add_user_meta($child, ll_tools_family_parent_meta_key(), $parent);
        update_user_meta($child, ll_tools_family_age_range_meta_key(), '5-9');
        wp_set_current_user($child);
        try {
            $child_html = ll_tools_render_vocab_lesson_prompt_cards_grid($wordset_id, get_term($prompt_category_id), $lesson_id);
        } finally {
            wp_set_current_user(0);
        }
        $this->assertStringContainsString('What is this?', $child_html);
        $this->assertStringContainsString('prompt-card-logos.mp3', $child_html);
        $this->assertStringNotContainsString('prompt ipa', $child_html);
        $this->assertStringNotContainsString('logos ipa', $child_html);
        $this->assertStringNotContainsString('doron ipa', $child_html);
    }

    public function test_sign_language_image_choice_prompt_cards_render_image_choice_lesson_grid(): void
    {
        $wordset = wp_insert_term('Sign Image Choice Wordset', 'wordset', ['slug' => 'sign-image-choice-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_SIGN_LANGUAGE_MODE_META_KEY, '1');

        $prompt_category = wp_insert_term('Sign Image Choice Category', 'word-category', ['slug' => 'sign-image-choice-category']);
        $this->assertIsArray($prompt_category);
        $prompt_category_id = (int) $prompt_category['term_id'];

        $asset_category = wp_insert_term('Sign Image Choice Assets', 'word-category', ['slug' => 'sign-image-choice-assets']);
        $this->assertIsArray($asset_category);
        $asset_category_id = (int) $asset_category['term_id'];

        update_term_meta($prompt_category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($prompt_category_id, 'll_quiz_option_type', 'audio');

        $prompt_image_word_id = $this->createWordWithThumbnail('Tree ASL sign', $asset_category_id, $wordset_id, 'sign-image-choice-prompt.png');
        $correct_word_id = $this->createWordWithThumbnail('Tree', $asset_category_id, $wordset_id, 'sign-image-choice-tree.png');
        $wrong_word_id = $this->createWordWithThumbnail('House', $asset_category_id, $wordset_id, 'sign-image-choice-house.png');

        $prompt_card_id = $this->createPromptCard($prompt_category_id, $wordset_id, [
            'title' => 'Tree sign prompt',
            'prompt_text' => 'Choose the matching ASL sign.',
            'prompt_audio_url' => 'https://example.com/should-not-render.mp3',
            'prompt_image_word_id' => $prompt_image_word_id,
            'correct_answer_word_id' => $correct_word_id,
            'wrong_answer_word_ids' => [$wrong_word_id],
        ]);

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Sign Image Choice Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $prompt_category_id);

        wp_dequeue_script('ll-tools-word-grid');

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('ll-vocab-image-choice-grid', $html);
        $this->assertStringContainsString('data-ll-image-choice-lesson-grid="1"', $html);
        $this->assertTrue(wp_script_is('ll-tools-word-grid', 'enqueued'));
        $this->assertStringContainsString('data-prompt-card-id="' . $prompt_card_id . '"', $html);
        $this->assertStringContainsString('ll-vocab-image-choice-card--referent', $html);
        $this->assertStringContainsString('ll-vocab-image-choice-card__referent', $html);
        $this->assertStringContainsString('ll-vocab-image-choice-referent', $html);
        $this->assertStringContainsString('Tree', $html);
        $this->assertStringContainsString('sign-image-choice-tree', $html);
        $this->assertStringNotContainsString('ll-vocab-image-choice-card__options', $html);
        $this->assertStringNotContainsString('ll-vocab-image-choice-option is-correct', $html);
        $this->assertStringNotContainsString('ll-vocab-image-choice-option is-wrong', $html);
        $this->assertStringNotContainsString('ll-vocab-image-choice-option__state', $html);
        $this->assertStringNotContainsString('House', $html);
        $this->assertStringNotContainsString('sign-image-choice-house', $html);
        $this->assertStringNotContainsString('ll-vocab-prompt-card__question-icon', $html);
        $this->assertStringNotContainsString('Choose the matching ASL sign.', $html);
        $this->assertStringNotContainsString('should-not-render.mp3', $html);
    }

    public function test_sign_language_image_to_text_prompt_cards_keep_text_grid_without_instruction_prompt(): void
    {
        $wordset = wp_insert_term('Sign Text Prompt Wordset', 'wordset', ['slug' => 'sign-text-prompt-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_SIGN_LANGUAGE_MODE_META_KEY, '1');

        $prompt_category = wp_insert_term('Sign Text Prompt Category', 'word-category', ['slug' => 'sign-text-prompt-category']);
        $this->assertIsArray($prompt_category);
        $prompt_category_id = (int) $prompt_category['term_id'];

        $asset_category = wp_insert_term('Sign Text Prompt Assets', 'word-category', ['slug' => 'sign-text-prompt-assets']);
        $this->assertIsArray($asset_category);
        $asset_category_id = (int) $asset_category['term_id'];

        update_term_meta($prompt_category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($prompt_category_id, 'll_quiz_option_type', 'text_audio');
        update_term_meta($prompt_category_id, 'use_word_titles_for_audio', '1');

        $prompt_image_word_id = $this->createWordWithThumbnail('Airplane ASL sign', $asset_category_id, $wordset_id, 'sign-text-prompt-sign.png');
        $correct_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Airplane',
        ]);
        $wrong_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Apple',
        ]);
        wp_set_post_terms($correct_word_id, [$asset_category_id], 'word-category', false);
        wp_set_post_terms($wrong_word_id, [$asset_category_id], 'word-category', false);
        wp_set_post_terms($correct_word_id, [$wordset_id], 'wordset', false);
        wp_set_post_terms($wrong_word_id, [$wordset_id], 'wordset', false);

        $this->createPromptCard($prompt_category_id, $wordset_id, [
            'title' => 'Airplane sign prompt',
            'prompt_text' => 'Choose the matching ASL sign.',
            'prompt_image_word_id' => $prompt_image_word_id,
            'correct_answer_word_id' => $correct_word_id,
            'wrong_answer_word_ids' => [$wrong_word_id],
        ]);

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Sign Text Prompt Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $prompt_category_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('word-grid ll-word-grid', $html);
        $this->assertStringContainsString('ll-vocab-prompt-card-word-item', $html);
        $this->assertStringContainsString('word-image-container', $html);
        $this->assertStringContainsString('sign-text-prompt-sign', $html);
        $this->assertStringNotContainsString('ll-vocab-image-choice-grid', $html);
        $this->assertStringNotContainsString('ll-vocab-prompt-card-grid', $html);
        $this->assertStringNotContainsString('Choose the matching ASL sign.', $html);
        $this->assertStringNotContainsString('ll-vocab-prompt-card__question-icon', $html);
        $this->assertStringNotContainsString('ll-vocab-prompt-card-answer--referent', $html);
        $this->assertStringContainsString('Airplane', $html);
        $this->assertStringNotContainsString('Apple', $html);
        $this->assertStringNotContainsString('ll-vocab-prompt-card-answer is-wrong', $html);
        $this->assertStringNotContainsString('ll-vocab-prompt-card-answer__state', $html);
    }

    public function test_prompt_card_lesson_shell_uses_full_row_loading_cards(): void
    {
        $wordset = wp_insert_term('Prompt Card Shell Wordset', 'wordset', ['slug' => 'prompt-card-shell-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $prompt_category = wp_insert_term('Prompt Card Shell Category', 'word-category', ['slug' => 'prompt-card-shell-category']);
        $this->assertIsArray($prompt_category);
        $prompt_category_id = (int) $prompt_category['term_id'];

        $asset_category = wp_insert_term('Prompt Card Shell Assets', 'word-category', ['slug' => 'prompt-card-shell-assets']);
        $this->assertIsArray($asset_category);
        $asset_category_id = (int) $asset_category['term_id'];

        update_term_meta($prompt_category_id, 'll_quiz_prompt_type', 'image_audio');
        update_term_meta($prompt_category_id, 'll_quiz_option_type', 'audio');

        $image_word_id = $this->createWordWithThumbnail('Shell Prompt Image', $asset_category_id, $wordset_id, 'prompt-card-shell-image.png');
        $correct_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Hippos',
        ]);
        $wrong_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Camels',
        ]);
        wp_set_post_terms($correct_word_id, [$asset_category_id], 'word-category', false);
        wp_set_post_terms($wrong_word_id, [$asset_category_id], 'word-category', false);
        wp_set_post_terms($correct_word_id, [$wordset_id], 'wordset', false);
        wp_set_post_terms($wrong_word_id, [$wordset_id], 'wordset', false);

        for ($card_index = 1; $card_index <= 7; $card_index++) {
            $this->createPromptCard($prompt_category_id, $wordset_id, [
                'title' => 'Shell Prompt Card ' . $card_index,
                'prompt_text' => 'Is this a hippo or a camel?',
                'prompt_audio_url' => 'https://example.com/shell-question.mp3',
                'prompt_image_word_id' => $image_word_id,
                'correct_answer_word_id' => $correct_word_id,
                'wrong_answer_word_ids' => [$wrong_word_id],
            ]);
        }

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Prompt Card Shell Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $prompt_category_id);

        $this->go_to('/?post_type=ll_vocab_lesson&p=' . $lesson_id);
        $this->assertTrue(is_singular('ll_vocab_lesson'));

        $captured_prompt_card_queries = [];
        $capture = static function (WP_Query $query) use (&$captured_prompt_card_queries): void {
            if ($query->get('post_type') === LL_TOOLS_PROMPT_CARD_POST_TYPE) {
                $captured_prompt_card_queries[] = $query->query_vars;
            }
        };
        add_action('pre_get_posts', $capture, 10, 1);
        try {
            ob_start();
            include LL_TOOLS_BASE_PATH . '/templates/vocab-lesson-template.php';
            $html = (string) ob_get_clean();
        } finally {
            remove_action('pre_get_posts', $capture, 10);
        }

        $summary_queries = array_values(array_filter($captured_prompt_card_queries, static function (array $query_vars): bool {
            return ($query_vars['fields'] ?? '') === 'ids' && (int) ($query_vars['posts_per_page'] ?? 0) === 3;
        }));
        $this->assertNotEmpty($summary_queries);
        $this->assertFalse((bool) ($summary_queries[0]['update_post_meta_cache'] ?? true));
        $this->assertFalse((bool) ($summary_queries[0]['update_post_term_cache'] ?? true));

        $this->assertStringContainsString('ll-vocab-lesson-grid-shell--prompt-cards', $html);
        $this->assertStringContainsString('ll-vocab-prompt-card-grid--skeleton', $html);
        $this->assertStringContainsString('data-ll-prompt-card-lesson-grid="1"', $html);
        $this->assertStringContainsString('ll-vocab-lesson-skeleton-card--prompt-card', $html);
        $this->assertStringContainsString('ll-vocab-lesson-skeleton-prompt-box', $html);
        $this->assertStringContainsString('ll-vocab-lesson-skeleton-answer-list', $html);
        $this->assertSame(3, substr_count($html, 'll-vocab-lesson-skeleton-card--prompt-card'));
    }

    public function test_sign_language_image_choice_lesson_shell_uses_image_choice_loading_cards(): void
    {
        $wordset = wp_insert_term('Sign Choice Shell Wordset', 'wordset', ['slug' => 'sign-choice-shell-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_SIGN_LANGUAGE_MODE_META_KEY, '1');

        $prompt_category = wp_insert_term('Sign Choice Shell Category', 'word-category', ['slug' => 'sign-choice-shell-category']);
        $this->assertIsArray($prompt_category);
        $prompt_category_id = (int) $prompt_category['term_id'];

        $asset_category = wp_insert_term('Sign Choice Shell Assets', 'word-category', ['slug' => 'sign-choice-shell-assets']);
        $this->assertIsArray($asset_category);
        $asset_category_id = (int) $asset_category['term_id'];

        update_term_meta($prompt_category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($prompt_category_id, 'll_quiz_option_type', 'audio');

        $prompt_image_word_id = $this->createWordWithThumbnail('Shell Sign Prompt', $asset_category_id, $wordset_id, 'sign-choice-shell-prompt.png');
        $correct_word_id = $this->createWordWithThumbnail('Shell Tree', $asset_category_id, $wordset_id, 'sign-choice-shell-tree.png');
        $wrong_word_id = $this->createWordWithThumbnail('Shell House', $asset_category_id, $wordset_id, 'sign-choice-shell-house.png');

        $this->createPromptCard($prompt_category_id, $wordset_id, [
            'title' => 'Shell Sign Prompt Card',
            'prompt_text' => 'Choose the matching ASL sign.',
            'prompt_audio_url' => 'https://example.com/shell-should-not-render.mp3',
            'prompt_image_word_id' => $prompt_image_word_id,
            'correct_answer_word_id' => $correct_word_id,
            'wrong_answer_word_ids' => [$wrong_word_id],
        ]);

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Sign Choice Shell Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $prompt_category_id);

        $this->go_to('/?post_type=ll_vocab_lesson&p=' . $lesson_id);
        $this->assertTrue(is_singular('ll_vocab_lesson'));
        wp_dequeue_script('ll-tools-word-grid');

        $captured_prompt_card_queries = [];
        $capture = static function (WP_Query $query) use (&$captured_prompt_card_queries): void {
            $post_type = $query->get('post_type');
            $post_types = is_array($post_type) ? array_map('strval', $post_type) : [(string) $post_type];
            if (in_array(LL_TOOLS_PROMPT_CARD_POST_TYPE, $post_types, true)) {
                $captured_prompt_card_queries[] = $query->query_vars;
            }
        };
        add_action('pre_get_posts', $capture, 10, 1);
        try {
            ll_tools_vocab_lesson_enqueue_assets();
        } finally {
            remove_action('pre_get_posts', $capture, 10);
        }

        foreach ($captured_prompt_card_queries as $query_vars) {
            $this->assertNotSame(
                -1,
                (int) ($query_vars['posts_per_page'] ?? 0),
                'Prompt-card asset checks should not load every prompt card in the lesson category.'
            );
        }
        $this->assertTrue(wp_script_is('ll-tools-word-grid', 'enqueued'));

        ob_start();
        include LL_TOOLS_BASE_PATH . '/templates/vocab-lesson-template.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('ll-vocab-lesson-grid-shell--image-choice', $html);
        $this->assertStringContainsString('ll-vocab-image-choice-grid--skeleton', $html);
        $this->assertStringContainsString('data-ll-image-choice-lesson-grid="1"', $html);
        $this->assertStringContainsString('ll-vocab-lesson-skeleton-card--image-choice', $html);
        $this->assertStringContainsString('ll-vocab-lesson-skeleton-image-choice-referent', $html);
        $this->assertStringNotContainsString('ll-vocab-lesson-skeleton-image-choice-options', $html);
        $this->assertStringNotContainsString('ll-vocab-lesson-grid-shell--prompt-cards', $html);
        $this->assertStringNotContainsString('ll-vocab-lesson-skeleton-prompt-box', $html);
    }

    public function test_lesson_grid_ajax_strips_broken_one_pixel_thumbnail_dimensions(): void
    {
        $wordset = wp_insert_term('Deferred Grid Image Wordset', 'wordset', ['slug' => 'deferred-grid-image-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Grid Image Category', 'word-category', ['slug' => 'deferred-grid-image-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'image');
        update_term_meta($category_id, 'll_quiz_option_type', 'image');

        $word_id = $this->createWordWithThumbnail('Fil', $category_id, $wordset_id, 'deferred-grid-fil.png');
        update_post_meta($word_id, 'word_translation', 'Elephant');

        $thumbnail_id = (int) get_post_thumbnail_id($word_id);
        $this->assertGreaterThan(0, $thumbnail_id);

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Image Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $attr_filter = static function (array $attr, WP_Post $attachment, $size) use ($thumbnail_id): array {
            if ((int) $attachment->ID !== $thumbnail_id) {
                return $attr;
            }

            $attr['width'] = 1;
            $attr['height'] = 1;
            unset($attr['srcset'], $attr['sizes']);

            return $attr;
        };

        add_filter('wp_get_attachment_image_attributes', $attr_filter, 10, 3);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            remove_filter('wp_get_attachment_image_attributes', $attr_filter, 10);
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('class="word-image', $html);
        $this->assertStringContainsString('loading="eager"', $html);
        $this->assertStringContainsString('fetchpriority="high"', $html);
        $this->assertStringNotContainsString('width="1"', $html);
        $this->assertStringNotContainsString('height="1"', $html);
    }

    private function renderGridLesson(int $lesson_id, bool $force_shell = false): string
    {
        $this->go_to('/?post_type=ll_vocab_lesson&p=' . $lesson_id);
        $this->assertTrue(is_singular('ll_vocab_lesson'));
        if ($force_shell) {
            add_filter('ll_tools_vocab_lesson_inline_grid_limit', '__return_zero');
        }

        ob_start();
        try {
            include LL_TOOLS_BASE_PATH . '/templates/vocab-lesson-template.php';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            if ($force_shell) {
                remove_filter('ll_tools_vocab_lesson_inline_grid_limit', '__return_zero');
            }
        }
    }

    public function test_small_cold_lesson_includes_all_words_and_populates_the_guest_cache(): void
    {
        wp_set_current_user(0);
        $fixture = $this->createDeferredGridFixture('Inline Public');
        $ids = [$fixture['word_id']];
        for ($i = 2; $i <= 14; $i++) {
            $id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => 'Inline Public Word ' . $i,
            ]);
            wp_set_post_terms($id, [$fixture['wordset_id']], 'wordset');
            wp_set_post_terms($id, [$fixture['category_id']], 'word-category');
            $this->createAudioRecording($id, 'isolation', 'inline-' . $i . '.mp3');
            $ids[] = $id;
        }
        ll_tools_bump_category_cache_version([$fixture['category_id']]);
        ll_tools_bump_wordset_cache_epoch([$fixture['wordset_id']]);

        $html = $this->renderGridLesson($fixture['lesson_id']);
        $this->assertStringNotContainsString('data-ll-vocab-lesson-grid-shell', $html);
        $cached = ll_tools_vocab_lesson_grid_public_cache_get(
            $fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id']
        );
        $this->assertIsString($cached);
        $this->assertStringContainsString($cached, $html);
        foreach ($ids as $id) {
            $this->assertStringContainsString('data-word-id="' . $id . '"', $cached);
        }
        $this->assertStringContainsString('inline-14.mp3', $cached);
        $this->assertStringNotContainsString('data-ll-word-edit-deferred', $cached);
    }

    public function test_small_staff_lesson_keeps_deferred_editors_and_never_publishes_personalized_html(): void
    {
        $fixture = $this->createDeferredGridFixture('Inline Staff');
        $admin = self::factory()->user->create_and_get(['role' => 'administrator']);
        $admin->add_cap('view_ll_tools');
        wp_set_current_user($admin->ID);
        $html = $this->renderGridLesson($fixture['lesson_id']);
        $this->assertStringNotContainsString('data-ll-vocab-lesson-grid-shell', $html);
        $this->assertStringContainsString('data-ll-word-edit-deferred-grid="1"', $html);
        $this->assertStringContainsString('data-ll-word-edit-deferred data-word-id="' . $fixture['word_id'] . '"', $html);
        $this->assertStringNotContainsString('data-ll-word-edit-panel ', $html);
        wp_set_current_user(0);
        $this->assertNull(ll_tools_vocab_lesson_grid_public_cache_get(
            $fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id']
        ));
    }

    public function test_inline_candidate_overflow_is_bounded_and_never_publishes_a_partial_grid(): void
    {
        wp_set_current_user(0);
        $fixture = $this->createDeferredGridFixture('Inline Overflow');
        $other = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        wp_set_post_terms($other, [$fixture['wordset_id']], 'wordset');
        wp_set_post_terms($other, [$fixture['category_id']], 'word-category');
        $context = ll_tools_vocab_lesson_grid_context(
            $fixture['lesson_id'], get_term($fixture['wordset_id'], 'wordset'), get_term($fixture['category_id'], 'word-category')
        );

        $limits = [];
        $capture = static function (WP_Query $query) use (&$limits): void {
            if ($query->get('post_type') === 'words') {
                $limits[] = (int) $query->get('posts_per_page');
            }
        };
        $limit = static fn(): int => 1;
        add_filter('ll_tools_vocab_lesson_inline_grid_limit', $limit);
        add_action('pre_get_posts', $capture);
        try {
            // Simulate a targeted count smaller than the raw result.
            $html = ll_tools_vocab_lesson_grid_initial_html(
                $fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id'], $context, 1
            );
        } finally {
            remove_action('pre_get_posts', $capture);
            remove_filter('ll_tools_vocab_lesson_inline_grid_limit', $limit);
        }
        $this->assertSame([2], $limits);
        $this->assertSame('', $html);
        $this->assertNull(ll_tools_vocab_lesson_grid_public_cache_get(
            $fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id']
        ));
    }

    public function test_busy_public_build_leaves_a_retryable_shell_and_preserves_the_owner(): void
    {
        wp_set_current_user(0);
        $fixture = $this->createDeferredGridFixture('Inline Busy');
        $key = ll_tools_vocab_lesson_grid_public_cache_key(
            $fixture['lesson_id'], $fixture['wordset_id'], $fixture['category_id']
        );
        $this->assertTrue(ll_tools_vocab_lesson_grid_public_cache_acquire_build_lock($key));
        try {
            $html = $this->renderGridLesson($fixture['lesson_id']);
            $this->assertStringContainsString('data-ll-vocab-lesson-grid-shell', $html);
            $this->assertNull(ll_tools_vocab_lesson_grid_public_cache_get_by_key($key));
            $this->assertNotFalse(get_option(ll_tools_vocab_lesson_grid_public_cache_lock_option($key)));
        } finally {
            ll_tools_vocab_lesson_grid_public_cache_release_build_lock($key);
        }
    }

    public function test_lesson_template_shell_renders_early_word_text_recording_buttons_and_image_preview(): void
    {
        $wordset = wp_insert_term('Early Shell Render Wordset', 'wordset', ['slug' => 'early-shell-render-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Early Shell Render Category', 'word-category', ['slug' => 'early-shell-render-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'image');
        update_term_meta($category_id, 'll_quiz_option_type', 'image');
        $this->createRecordingType('question', 'Question');

        $word_id = $this->createWordWithThumbnail('Shell Early Word', $category_id, $wordset_id, 'shell-early-word.png');
        update_post_meta($word_id, 'word_translation', 'Early Translation');
        $this->createAudioRecording($word_id, 'question', 'shell-early-word-question.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Early Shell Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $html = $this->renderGridLesson($lesson_id, true);

        $this->assertStringContainsString('data-ll-vocab-lesson-grid-shell', $html);
        $this->assertStringContainsString('data-ll-shell-word-id="' . $word_id . '"', $html);
        $this->assertStringContainsString('ll-vocab-lesson-shell-word-text', $html);
        $this->assertStringContainsString('Shell Early Word', $html);
        $this->assertStringContainsString('Early Translation', $html);
        $this->assertStringContainsString('ll-vocab-lesson-shell-preview-image', $html);
        $this->assertStringContainsString('ll-vocab-lesson-shell-recording-btn', $html);
        $this->assertStringContainsString('ll-study-recording-btn--question', $html);
        $this->assertMatchesRegularExpression(
            '/<button(?=[^>]*ll-vocab-lesson-shell-recording-btn)(?=[^>]*data-audio-url="[^"]*shell-early-word-question\.mp3")(?![^>]*disabled)[^>]*>/s',
            $html
        );
    }

    public function test_lesson_template_shell_exposes_the_full_expected_word_count_without_hydrating_every_word(): void
    {
        wp_set_current_user(0);
        $fixture = $this->createDeferredGridFixture('Full Count Shell');
        $wordset_id = (int) $fixture['wordset_id'];
        $category_id = (int) $fixture['category_id'];
        $lesson_id = (int) $fixture['lesson_id'];
        ll_tools_set_category_wordset_owner($category_id, $wordset_id, $category_id);
        wp_set_post_terms((int) $fixture['word_id'], [$wordset_id], 'wordset', false);
        wp_set_post_terms((int) $fixture['word_id'], [$category_id], 'word-category', false);

        for ($index = 2; $index <= 12; $index++) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => 'Full Count Shell Word ' . $index,
            ]);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
            wp_set_post_terms($word_id, [$category_id], 'word-category', false);
            $this->createAudioRecording($word_id, 'isolation', 'full-count-shell-word-' . $index . '.mp3');
        }
        ll_tools_bump_category_cache_version([$category_id]);
        ll_tools_bump_wordset_cache_epoch([$wordset_id]);
        $category = get_term($category_id, 'word-category');
        $this->assertInstanceOf(WP_Term::class, $category);
        $this->assertFalse(ll_tools_vocab_lesson_category_requires_images($category, $wordset_id));
        $expected_count = ll_tools_get_vocab_lesson_category_word_count_targeted($category, $wordset_id);
        $this->assertGreaterThan(6, $expected_count);

        $html = $this->renderGridLesson($lesson_id, true);

        $this->assertStringContainsString('data-ll-expected-card-count="' . $expected_count . '"', $html);
        $this->assertSame($expected_count, substr_count($html, 'class="word-item ll-vocab-lesson-skeleton-card'));
        $this->assertSame($expected_count - 6, substr_count($html, 'll-vocab-lesson-skeleton-card--count-placeholder'));
        $this->assertLessThanOrEqual(6, substr_count($html, 'data-ll-shell-word-id='));
        $this->assertLessThanOrEqual(6, substr_count($html, 'Full Count Shell Word '));
        $this->assertStringNotContainsString('Full Count Shell Word 12', $html);
        $this->assertSame(
            $expected_count - 6,
            preg_match_all('/<article[^>]*ll-vocab-lesson-skeleton-card--count-placeholder[^>]*>.*?ll-vocab-lesson-skeleton-media/s', $html)
        );

        $bounded_shell_limit = static function (): int {
            return 8;
        };
        add_filter('ll_tools_vocab_lesson_initial_shell_card_limit', $bounded_shell_limit);
        try {
            $bounded_html = $this->renderGridLesson($lesson_id, true);
        } finally {
            remove_filter('ll_tools_vocab_lesson_initial_shell_card_limit', $bounded_shell_limit);
        }

        $unrendered_count = $expected_count - 8;
        $this->assertSame(9, substr_count($bounded_html, 'class="word-item ll-vocab-lesson-skeleton-card'));
        $this->assertStringContainsString('data-ll-rendered-shell-count="9"', $bounded_html);
        $this->assertStringContainsString('data-ll-unrendered-card-count="' . $unrendered_count . '"', $bounded_html);
        $this->assertStringContainsString('+' . number_format_i18n($unrendered_count), $bounded_html);
    }

    public function test_lesson_template_renders_warm_public_grid_cache_without_shell(): void
    {
        wp_set_current_user(0);

        $wordset = wp_insert_term('Warm Grid Cache Wordset', 'wordset', ['slug' => 'warm-grid-cache-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Warm Grid Cache Category', 'word-category', ['slug' => 'warm-grid-cache-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Warm Cached Word',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'Warm Cached Translation');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Warm Cached Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $cached_grid_html = '<div id="word-grid" class="word-grid ll-word-grid" data-ll-word-grid data-ll-wordset-id="' . (int) $wordset_id . '" data-ll-category-id="' . (int) $category_id . '">';
        $cached_grid_html .= '<div class="word-item" data-word-id="' . (int) $word_id . '">';
        $cached_grid_html .= '<span class="ll-word-text" data-ll-word-text>Warm Cached Word</span>';
        $cached_grid_html .= '<span class="ll-word-translation" data-ll-word-translation>Warm Cached Translation</span>';
        $cached_grid_html .= '</div></div>';

        ll_tools_vocab_lesson_grid_public_cache_set($lesson_id, $wordset_id, $category_id, $cached_grid_html);

        $this->go_to('/?post_type=ll_vocab_lesson&p=' . $lesson_id);
        $this->assertTrue(is_singular('ll_vocab_lesson'));

        ob_start();
        include LL_TOOLS_BASE_PATH . '/templates/vocab-lesson-template.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Warm Cached Word', $html);
        $this->assertStringContainsString('Warm Cached Translation', $html);
        $this->assertStringContainsString('data-ll-word-grid', $html);
        $this->assertStringNotContainsString('data-ll-vocab-lesson-grid-shell', $html);
        $this->assertStringNotContainsString('ll-vocab-lesson-skeleton-card', $html);
    }

    public function test_text_answer_lesson_grid_renders_images_when_every_visible_word_has_an_image(): void
    {
        $wordset = wp_insert_term('Deferred Text Image Wordset', 'wordset', ['slug' => 'deferred-text-image-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Text Image Category', 'word-category', ['slug' => 'deferred-text-image-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_title');
        $this->createRecordingType('isolation', 'Isolation');

        $word_id = $this->createWordWithThumbnail('Kedi', $category_id, $wordset_id, 'deferred-text-image-kedi.png');
        update_post_meta($word_id, 'word_translation', 'Cat');
        $this->createAudioRecording($word_id, 'isolation', 'deferred-text-image-kedi.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Text Image Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $context = ll_tools_word_grid_resolve_context([
            'category' => 'deferred-text-image-category',
            'wordset' => 'deferred-text-image-wordset',
            'deepest_only' => true,
            'lesson_id' => $lesson_id,
        ]);
        $spec = ll_tools_word_grid_get_shell_spec($context);

        $this->assertTrue((bool) ($spec['show_media'] ?? false));
        $this->assertStringNotContainsString('ll-word-grid--text', (string) ($spec['class'] ?? ''));

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('class="word-image', $html);
        $this->assertStringNotContainsString('ll-word-grid--text', $html);
    }

    public function test_text_answer_lesson_grid_stays_text_only_when_visible_words_lack_images(): void
    {
        $wordset = wp_insert_term('Deferred Text Only Wordset', 'wordset', ['slug' => 'deferred-text-only-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Text Only Category', 'word-category', ['slug' => 'deferred-text-only-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Metin',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', 'Text');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Text Only Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $context = ll_tools_word_grid_resolve_context([
            'category' => 'deferred-text-only-category',
            'wordset' => 'deferred-text-only-wordset',
            'deepest_only' => true,
            'lesson_id' => $lesson_id,
        ]);
        $spec = ll_tools_word_grid_get_shell_spec($context);

        $this->assertFalse((bool) ($spec['show_media'] ?? true));
        $this->assertStringContainsString('ll-word-grid--text', (string) ($spec['class'] ?? ''));
    }

    public function test_text_answer_mixed_image_lesson_grid_shows_inactive_images_only_to_staff(): void
    {
        $wordset = wp_insert_term('Deferred Mixed Image Staff Wordset', 'wordset', ['slug' => 'deferred-mixed-image-staff-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Mixed Image Staff Category', 'word-category', ['slug' => 'deferred-mixed-image-staff-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
        $this->createRecordingType('isolation', 'Isolation');

        $image_word_id = $this->createWordWithThumbnail('Image Backed Staff Word', $category_id, $wordset_id, 'deferred-staff-inactive-image.png');
        update_post_meta($image_word_id, 'word_translation', 'Image backed');
        $this->createAudioRecording($image_word_id, 'isolation', 'deferred-staff-inactive-image.mp3');

        $text_only_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Plain Staff Word',
        ]);
        wp_set_post_terms($text_only_word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($text_only_word_id, [$wordset_id], 'wordset', false);
        update_post_meta($text_only_word_id, 'word_translation', 'Plain');
        $this->createAudioRecording($text_only_word_id, 'isolation', 'deferred-staff-plain.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Mixed Image Staff Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        wp_set_current_user(0);
        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $public_response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($public_response['success']);
        $public_html = (string) (($public_response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Image Backed Staff Word', $public_html);
        $this->assertStringContainsString('Plain Staff Word', $public_html);
        $this->assertStringContainsString('ll-word-grid--text', $public_html);
        $this->assertStringNotContainsString('class="word-image', $public_html);
        $this->assertStringNotContainsString('ll-word-image-staff-overlay', $public_html);
        $this->assertStringNotContainsString('Not public: quiz does not use pictures.', $public_html);

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        $admin = get_user_by('id', $admin_id);
        $this->assertInstanceOf(WP_User::class, $admin);
        $admin->add_cap('view_ll_tools');
        wp_set_current_user($admin_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $staff_response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($staff_response['success']);
        $staff_html = (string) (($staff_response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Image Backed Staff Word', $staff_html);
        $this->assertStringContainsString('Plain Staff Word', $staff_html);
        $this->assertStringContainsString('ll-word-grid--staff-inactive-images', $staff_html);
        $this->assertStringContainsString('ll-word-item--staff-inactive-image', $staff_html);
        $this->assertStringContainsString('ll-word-image-container--staff-inactive', $staff_html);
        $this->assertStringContainsString('class="word-image', $staff_html);
        $this->assertSame(1, substr_count($staff_html, 'll-word-image-staff-overlay'));
        $this->assertStringContainsString('Not public: quiz does not use pictures.', $staff_html);
    }

    public function test_lesson_grid_naturally_sorts_visible_word_titles(): void
    {
        $wordset = wp_insert_term('Deferred Sort Wordset', 'wordset', ['slug' => 'deferred-sort-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Sort Category', 'word-category', ['slug' => 'deferred-sort-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_title');
        $this->createRecordingType('isolation', 'Isolation');

        $titles = ['Lesson 10', 'Lesson 2', 'Lesson 9'];
        foreach ($titles as $title) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => $title,
            ]);
            wp_set_post_terms($word_id, [$category_id], 'word-category', false);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
            $this->createAudioRecording($word_id, 'isolation', sanitize_title($title) . '.mp3');
        }

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Sort Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');

        $position_two = strpos($html, 'Lesson 2');
        $position_nine = strpos($html, 'Lesson 9');
        $position_ten = strpos($html, 'Lesson 10');

        $this->assertIsInt($position_two);
        $this->assertIsInt($position_nine);
        $this->assertIsInt($position_ten);
        $this->assertLessThan($position_nine, $position_two);
        $this->assertLessThan($position_ten, $position_nine);
    }

    public function test_order_materializer_preserves_state_when_a_descendant_term_read_is_incomplete(): void
    {
        $fixture = $this->createDeferredGridFixture('Incomplete Descendant Scope');
        $child = wp_insert_term(
            'Incomplete Descendant Child',
            'word-category',
            [
                'slug' => 'incomplete-descendant-child',
                'parent' => (int) $fixture['category_id'],
            ]
        );
        $this->assertIsArray($child);
        $child_id = (int) $child['term_id'];

        $wordset = get_term((int) $fixture['wordset_id'], 'wordset');
        $category = get_term((int) $fixture['category_id'], 'word-category');
        $this->assertInstanceOf(WP_Term::class, $wordset);
        $this->assertInstanceOf(WP_Term::class, $category);

        $cache_key = ll_tools_vocab_lesson_grid_order_cache_key(
            (int) $fixture['lesson_id'],
            (int) $fixture['wordset_id'],
            (int) $fixture['category_id'],
            'public'
        );
        $existing_state = [
            'schema' => 2,
            'cursor_id' => 123,
            'scanned' => 1,
            'rows' => [
                [
                    'id' => (int) $fixture['word_id'],
                    't' => 'Preserved row',
                ],
            ],
            'ordered_ids' => [],
            'complete' => false,
            'started_at' => time(),
        ];
        ll_tools_vocab_lesson_grid_order_state_set($cache_key, $existing_state);

        $fail_child_term = static function ($term, string $taxonomy) use ($child_id) {
            if ($taxonomy === 'word-category' && $term instanceof WP_Term && (int) $term->term_id === $child_id) {
                return null;
            }
            return $term;
        };

        $word_category_taxonomy = get_taxonomy('word-category');
        $this->assertInstanceOf(WP_Taxonomy::class, $word_category_taxonomy);
        $was_hierarchical = (bool) $word_category_taxonomy->hierarchical;
        // LL Tools treats categories as flat by default. Opt this fixture into
        // hierarchy only long enough to exercise the defensive descendant path.
        $word_category_taxonomy->hierarchical = true;
        delete_option('word-category_children');
        $this->assertTrue(is_taxonomy_hierarchical('word-category'));
        $this->assertContains($child_id, get_term_children((int) $fixture['category_id'], 'word-category'));
        add_filter('get_term', $fail_child_term, 10, 2);
        try {
            $result = ll_tools_vocab_lesson_grid_advance_order_state(
                $cache_key,
                (int) $fixture['lesson_id'],
                $wordset,
                $category
            );
        } finally {
            remove_filter('get_term', $fail_child_term, 10);
            $word_category_taxonomy->hierarchical = $was_hierarchical;
            delete_option('word-category_children');
        }

        $this->assertWPError($result);
        $this->assertSame('taxonomy_source_failed', $result->get_error_code());
        $this->assertSame($existing_state, ll_tools_vocab_lesson_grid_order_state_get($cache_key));
        $this->assertFalse(get_option(ll_tools_vocab_lesson_grid_order_lock_option($cache_key), false));
    }

    public function test_candidate_rows_discards_failed_hierarchy_cache_and_succeeds_on_retry(): void
    {
        global $wpdb;

        $fixture = $this->createDeferredGridFixture('Hierarchy Source Retry');
        $child = wp_insert_term(
            'Hierarchy Source Retry Child',
            'word-category',
            [
                'slug' => 'hierarchy-source-retry-child',
                'parent' => (int) $fixture['category_id'],
            ]
        );
        $this->assertIsArray($child);

        $wordCategoryTaxonomy = get_taxonomy('word-category');
        $this->assertInstanceOf(WP_Taxonomy::class, $wordCategoryTaxonomy);
        $wasHierarchical = (bool) $wordCategoryTaxonomy->hierarchical;
        // LL Tools categories are flat in production. Temporarily opt this
        // fixture into Core's hierarchy source path, then restore the canonical
        // taxonomy shape even if an assertion fails.
        $wordCategoryTaxonomy->hierarchical = true;
        delete_option('word-category_children');
        try {
            $this->assertTrue(is_taxonomy_hierarchical('word-category'));
            // A non-array option forces Core to rebuild the hierarchy. The
            // failed source query below would otherwise be replaced with a
            // cached empty hierarchy, causing retries to omit descendants.
            $this->assertTrue(update_option('word-category_children', 'poisoned-hierarchy', false));
            wp_cache_flush();
            $this->assertSame('poisoned-hierarchy', get_option('word-category_children'));

            $failedHierarchyQuery = false;
            $failHierarchySource = static function (string $query) use (&$failedHierarchyQuery, $wpdb): string {
                if (
                    stripos($query, "FROM {$wpdb->terms} AS t") !== false
                    && stripos($query, "JOIN {$wpdb->term_taxonomy} AS tt") !== false
                    && stripos($query, 'word-category') !== false
                    && stripos($query, 'ORDER BY t.term_id ASC') !== false
                ) {
                    $failedHierarchyQuery = true;
                    return 'SELECT term_id FROM ll_tools_missing_word_category_hierarchy';
                }
                return $query;
            };

            $previousSuppressErrors = $wpdb->suppress_errors(true);
            add_filter('query', $failHierarchySource);
            try {
                $failed = ll_tools_vocab_lesson_grid_candidate_rows(
                    (int) $fixture['wordset_id'],
                    (int) $fixture['category_id'],
                    0,
                    20
                );
            } finally {
                remove_filter('query', $failHierarchySource);
                $wpdb->suppress_errors($previousSuppressErrors);
            }

            $this->assertTrue($failedHierarchyQuery, 'The fixture must fail Core\'s hierarchy source query.');
            $this->assertWPError($failed);
            $this->assertSame('taxonomy_source_failed', $failed->get_error_code());
            $this->assertFalse(
                get_option('word-category_children', false),
                'The empty hierarchy produced by the failed source read must not remain cached.'
            );

            $retried = ll_tools_vocab_lesson_grid_candidate_rows(
                (int) $fixture['wordset_id'],
                (int) $fixture['category_id'],
                0,
                20
            );

            $this->assertIsArray($retried);
            $retriedIds = array_values(array_map('intval', wp_list_pluck($retried, 'ID')));
            $this->assertContains((int) $fixture['word_id'], $retriedIds);
            $rebuiltHierarchy = get_option('word-category_children', false);
            $this->assertIsArray($rebuiltHierarchy);
            $this->assertContains((int) $child['term_id'], array_map('intval', (array) ($rebuiltHierarchy[$fixture['category_id']] ?? [])));
        } finally {
            $wordCategoryTaxonomy->hierarchical = $wasHierarchical;
            delete_option('word-category_children');
        }
    }

    public function test_grid_ajax_fails_closed_when_targeted_word_count_is_incomplete(): void
    {
        global $wpdb;

        wp_set_current_user(0);
        $fixture = $this->createDeferredGridFixture('Incomplete Targeted Count');
        $failedCountQuery = false;
        $legacyWordQueries = 0;
        $failTargetedCount = static function (string $query) use (&$failedCountQuery): string {
            if (
                !$failedCountQuery
                && stripos($query, 'COUNT(DISTINCT posts.ID) AS total') !== false
                && stripos($query, 'wordset_relationships') !== false
                && stripos($query, "posts.post_type = 'words'") !== false
                && stripos($query, 'GROUP BY category_taxonomy.term_id') !== false
            ) {
                $failedCountQuery = true;
                return 'SELECT total FROM ll_tools_missing_vocab_lesson_count';
            }
            return $query;
        };
        $captureLegacyQuery = static function (WP_Query $query) use (&$failedCountQuery, &$legacyWordQueries): void {
            $postTypes = (array) $query->get('post_type');
            if (
                $failedCountQuery
                && in_array('words', $postTypes, true)
                && (int) $query->get('posts_per_page') === -1
            ) {
                $legacyWordQueries++;
            }
        };

        $previousSuppressErrors = $wpdb->suppress_errors(true);
        add_filter('query', $failTargetedCount);
        add_action('pre_get_posts', $captureLegacyQuery);
        try {
            $response = $this->postVocabLessonGridAjax((int) $fixture['lesson_id']);
        } finally {
            remove_filter('query', $failTargetedCount);
            remove_action('pre_get_posts', $captureLegacyQuery);
            $wpdb->suppress_errors($previousSuppressErrors);
        }

        $this->assertTrue($failedCountQuery, 'The fixture must fail the targeted word-count source query.');
        $this->assertFalse((bool) ($response['success'] ?? true));
        $this->assertSame('source_incomplete', (string) ($response['data']['code'] ?? ''));
        $this->assertTrue((bool) ($response['data']['retryable'] ?? false));
        $this->assertSame(5, (int) ($response['data']['retry_after'] ?? 0));
        $this->assertSame(0, $legacyWordQueries);
    }

    /**
     * @return array<string, mixed>
     */
    private function postVocabLessonGridAjax(int $lesson_id, string $cursor = ''): array
    {
        $_POST = [
            'lesson_id' => $lesson_id,
            'nonce' => wp_create_nonce('ll_vocab_lesson_grid_' . $lesson_id),
        ];
        if ($cursor !== '') {
            $_POST['cursor'] = $cursor;
        }
        $_REQUEST = $_POST;

        try {
            return $this->run_json_endpoint(static function (): void {
                ll_tools_get_vocab_lesson_grid_handler();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }
    }

    /**
     * @return array{wordset_id:int, category_id:int, word_id:int, lesson_id:int}
     */
    private function createDeferredGridFixture(string $prefix): array
    {
        $slug = sanitize_title($prefix);

        $wordset = wp_insert_term($prefix . ' Wordset', 'wordset', ['slug' => $slug . '-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term($prefix . ' Category', 'word-category', ['slug' => $slug . '-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];
        ll_tools_set_category_wordset_owner($category_id, $wordset_id, $category_id);

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
        $this->createRecordingType('isolation', 'Isolation');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $prefix . ' Word',
        ]);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        update_post_meta($word_id, 'word_translation', $prefix . ' Translation');
        $this->createAudioRecording($word_id, 'isolation', $slug . '.mp3');

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => $prefix . ' Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        return [
            'wordset_id' => $wordset_id,
            'category_id' => $category_id,
            'word_id' => (int) $word_id,
            'lesson_id' => (int) $lesson_id,
        ];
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
        $die_ajax_filter = static function () use ($die_handler) {
            return $die_handler;
        };
        $doing_ajax_filter = static function (): bool {
            return true;
        };

        add_filter('wp_die_handler', $die_filter);
        add_filter('wp_die_ajax_handler', $die_ajax_filter);
        add_filter('wp_doing_ajax', $doing_ajax_filter);

        ob_start();
        try {
            $callback();
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_handler', $die_filter);
            remove_filter('wp_die_ajax_handler', $die_ajax_filter);
            remove_filter('wp_doing_ajax', $doing_ajax_filter);
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected JSON response payload.');
        return $decoded;
    }

    public function test_shell_spec_uses_final_lesson_title_sort_for_preview_cards(): void
    {
        $wordset = wp_insert_term('Shell Sort Wordset', 'wordset', ['slug' => 'shell-sort-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Shell Sort Category', 'word-category', ['slug' => 'shell-sort-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'image');
        $this->createRecordingType('isolation', 'Isolation');

        foreach (['Lesson 10', 'Lesson 2', 'Lesson 9'] as $title) {
            $word_id = $this->createWordWithThumbnail($title, $category_id, $wordset_id, sanitize_title($title) . '.png');
            $this->createAudioRecording($word_id, 'isolation', sanitize_title($title) . '.mp3');
        }

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Shell Sort Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $context = ll_tools_word_grid_resolve_context([
            'category' => 'shell-sort-category',
            'wordset' => 'shell-sort-wordset',
            'deepest_only' => true,
            'lesson_id' => $lesson_id,
        ]);
        $spec = ll_tools_word_grid_get_shell_spec($context);
        $cards = isset($spec['cards']) && is_array($spec['cards']) ? array_values($spec['cards']) : [];
        $titles = array_map(static function (array $card): string {
            return (string) ($card['word_text'] ?? '');
        }, array_slice($cards, 0, 3));

        $this->assertSame(['Lesson 2', 'Lesson 9', 'Lesson 10'], $titles);
    }

    public function test_shell_spec_uses_bounded_manual_order_preview_cards(): void
    {
        $wordset = wp_insert_term('Shell Full Count Wordset', 'wordset', ['slug' => 'shell-full-count-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Shell Full Count Category', 'word-category', ['slug' => 'shell-full-count-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category_id, 'll_quiz_option_type', 'image');
        $this->createRecordingType('question', 'Question');

        $word_ids = [];
        for ($index = 1; $index <= 8; $index++) {
            $word_id = $this->createWordWithThumbnail(
                'Shell Ordered Word ' . $index,
                $category_id,
                $wordset_id,
                'shell-ordered-word-' . $index . '.png'
            );
            $this->createAudioRecording($word_id, 'question', 'shell-ordered-word-' . $index . '-question.mp3');
            $word_ids[] = $word_id;
        }

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Shell Full Count Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $manual_order = array_reverse($word_ids);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORD_ORDER_META, $manual_order);

        $context = ll_tools_word_grid_resolve_context([
            'category' => 'shell-full-count-category',
            'wordset' => 'shell-full-count-wordset',
            'deepest_only' => true,
            'lesson_id' => $lesson_id,
        ]);
        $spec = ll_tools_word_grid_get_shell_spec($context);
        $cards = isset($spec['cards']) && is_array($spec['cards']) ? array_values($spec['cards']) : [];

        $this->assertCount(6, $cards);
        $this->assertSame(array_slice($manual_order, 0, 6), array_map(static function (array $card): int {
            return (int) ($card['word_id'] ?? 0);
        }, $cards));
        $this->assertNotSame('', (string) ($cards[0]['image_preview_url'] ?? ''));
        $this->assertNotSame('', (string) ($cards[5]['image_preview_url'] ?? ''));
        $this->assertSame(['question'], array_values((array) ($cards[5]['recording_types'] ?? [])));
        $recordings = isset($cards[5]['recordings']) && is_array($cards[5]['recordings']) ? array_values($cards[5]['recordings']) : [];
        $this->assertNotEmpty($recordings);
        $this->assertStringContainsString('shell-ordered-word-3-question.mp3', (string) ($recordings[0]['url'] ?? ''));
    }

    public function test_large_shell_preview_uses_bounded_candidates_while_deferred_grid_returns_full_lesson(): void
    {
        $wordset = wp_insert_term('Bounded Shell Wordset', 'wordset', ['slug' => 'bounded-shell-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Bounded Shell Category', 'word-category', ['slug' => 'bounded-shell-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];
        update_term_meta($category_id, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');

        for ($index = 1; $index <= 40; $index++) {
            $title = sprintf('Bounded Shell Word %02d', $index);
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => $title,
            ]);
            wp_set_post_terms($word_id, [$category_id], 'word-category', false);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
            update_post_meta($word_id, 'word_translation', $title . ' Translation');
        }

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Bounded Shell Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $context = ll_tools_word_grid_resolve_context([
            'category' => 'bounded-shell-category',
            'wordset' => 'bounded-shell-wordset',
            'deepest_only' => true,
            'lesson_id' => $lesson_id,
        ]);
        $captured_word_queries = [];
        $capture = static function (WP_Query $query) use (&$captured_word_queries): void {
            if ((string) $query->get('post_type') === 'words') {
                $captured_word_queries[] = $query->query_vars;
            }
        };
        add_action('pre_get_posts', $capture);
        try {
            $spec = ll_tools_word_grid_get_shell_spec($context);
        } finally {
            remove_action('pre_get_posts', $capture);
        }

        $cards = isset($spec['cards']) && is_array($spec['cards']) ? array_values($spec['cards']) : [];
        $this->assertCount(6, $cards);
        $this->assertNotEmpty($captured_word_queries);
        foreach ($captured_word_queries as $query_vars) {
            $posts_per_page = (int) ($query_vars['posts_per_page'] ?? 0);
            $this->assertGreaterThan(0, $posts_per_page);
            $this->assertLessThanOrEqual(96, $posts_per_page);
        }

        $response = $this->postVocabLessonGridAjax($lesson_id);
        $this->assertTrue($response['success']);
        $html = (string) (($response['data'] ?? [])['html'] ?? '');
        $this->assertStringContainsString('Bounded Shell Word 01', $html);
        $this->assertStringContainsString('Bounded Shell Word 40', $html);
    }

    public function test_large_public_lesson_grid_loads_in_ordered_bounded_pages(): void
    {
        wp_set_current_user(0);

        $wordset = wp_insert_term('Paged Grid Wordset', 'wordset', ['slug' => 'paged-grid-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Paged Grid Category', 'word-category', ['slug' => 'paged-grid-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];
        ll_tools_set_category_wordset_owner($category_id, $wordset_id, $category_id);
        update_term_meta($category_id, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');

        $word_ids = [];
        for ($index = 1; $index <= 55; $index++) {
            $title = sprintf('Paged Grid Word %02d', $index);
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => $title,
            ]);
            wp_set_post_terms($word_id, [$category_id], 'word-category', false);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
            update_post_meta($word_id, 'word_translation', $title . ' Translation');
            $word_ids[] = $word_id;
        }

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Paged Grid Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORD_ORDER_META, array_reverse($word_ids));

        $captured_word_queries = [];
        $capture = static function (WP_Query $query) use (&$captured_word_queries): void {
            if ((string) $query->get('post_type') === 'words') {
                $captured_word_queries[] = $query->query_vars;
            }
        };
        $small_scan_batch = static function (): int {
            return 24;
        };
        add_action('pre_get_posts', $capture);
        add_filter('ll_tools_vocab_lesson_grid_scan_batch_size', $small_scan_batch);
        try {
            $preparing_first = $this->postVocabLessonGridAjax($lesson_id);
            $preparing_second = $this->postVocabLessonGridAjax($lesson_id);
            $first = $this->postVocabLessonGridAjax($lesson_id);
        } finally {
            remove_filter('ll_tools_vocab_lesson_grid_scan_batch_size', $small_scan_batch);
            remove_action('pre_get_posts', $capture);
        }

        $this->assertTrue($preparing_first['success']);
        $this->assertTrue((bool) (($preparing_first['data'] ?? [])['preparing'] ?? false));
        $this->assertSame('', (string) (($preparing_first['data'] ?? [])['html'] ?? 'missing'));
        $this->assertSame(24, (int) (($preparing_first['data'] ?? [])['scanned'] ?? 0));
        $this->assertTrue($preparing_second['success']);
        $this->assertTrue((bool) (($preparing_second['data'] ?? [])['preparing'] ?? false));
        $this->assertSame(48, (int) (($preparing_second['data'] ?? [])['scanned'] ?? 0));

        $this->assertTrue($first['success']);
        $first_data = (array) ($first['data'] ?? []);
        $this->assertTrue((bool) ($first_data['paged'] ?? false));
        $this->assertFalse((bool) ($first_data['preparing'] ?? true));
        $this->assertTrue((bool) ($first_data['has_more'] ?? false));
        $this->assertSame(24, (int) ($first_data['loaded'] ?? 0));
        $this->assertSame(55, (int) ($first_data['total'] ?? 0));
        $first_html = (string) ($first_data['html'] ?? '');
        $this->assertStringContainsString('Paged Grid Word 55', $first_html);
        $this->assertStringContainsString('Paged Grid Word 32', $first_html);
        $this->assertStringNotContainsString('Paged Grid Word 31', $first_html);
        $this->assertStringNotContainsString('Paged Grid Word 01', $first_html);
        $this->assertLessThan(
            strpos($first_html, 'Paged Grid Word 54'),
            strpos($first_html, 'Paged Grid Word 55')
        );
        $this->assertNotSame('', (string) ($first_data['next_cursor'] ?? ''));
        foreach ($captured_word_queries as $query_vars) {
            $posts_per_page = (int) ($query_vars['posts_per_page'] ?? 0);
            $this->assertGreaterThan(0, $posts_per_page);
            $this->assertLessThanOrEqual(48, $posts_per_page);
        }

        $second = $this->postVocabLessonGridAjax(
            $lesson_id,
            (string) ($first_data['next_cursor'] ?? '')
        );
        $this->assertTrue($second['success']);
        $second_data = (array) ($second['data'] ?? []);
        $this->assertTrue((bool) ($second_data['paged'] ?? false));
        $this->assertTrue((bool) ($second_data['has_more'] ?? false));
        $this->assertSame(48, (int) ($second_data['loaded'] ?? 0));
        $second_html = (string) ($second_data['html'] ?? '');
        $this->assertStringContainsString('Paged Grid Word 31', $second_html);
        $this->assertStringContainsString('Paged Grid Word 08', $second_html);
        $this->assertStringNotContainsString('Paged Grid Word 32', $second_html);
        $this->assertStringNotContainsString('Paged Grid Word 07', $second_html);

        $third = $this->postVocabLessonGridAjax(
            $lesson_id,
            (string) ($second_data['next_cursor'] ?? '')
        );
        $this->assertTrue($third['success']);
        $third_data = (array) ($third['data'] ?? []);
        $this->assertTrue((bool) ($third_data['paged'] ?? false));
        $this->assertFalse((bool) ($third_data['has_more'] ?? true));
        $this->assertSame(55, (int) ($third_data['loaded'] ?? 0));
        $third_html = (string) ($third_data['html'] ?? '');
        $this->assertStringContainsString('Paged Grid Word 07', $third_html);
        $this->assertStringContainsString('Paged Grid Word 01', $third_html);
        $this->assertStringNotContainsString('Paged Grid Word 08', $third_html);
        $this->assertSame('', (string) ($third_data['next_cursor'] ?? ''));

        $this->assertNull(ll_tools_vocab_lesson_grid_public_cache_get($lesson_id, $wordset_id, $category_id));
    }

    public function test_large_staff_lesson_grid_pages_drafts_without_unbounded_word_queries(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        $admin = get_user_by('id', $admin_id);
        $this->assertInstanceOf(WP_User::class, $admin);
        $admin->add_cap('view_ll_tools');
        wp_set_current_user($admin_id);

        $wordset = wp_insert_term('Paged Staff Wordset', 'wordset', ['slug' => 'paged-staff-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Paged Staff Category', 'word-category', ['slug' => 'paged-staff-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];
        ll_tools_set_category_wordset_owner($category_id, $wordset_id, $category_id);
        update_term_meta($category_id, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');

        for ($index = 1; $index <= 52; $index++) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => sprintf('Paged Staff Published %02d', $index),
            ]);
            wp_set_post_terms($word_id, [$category_id], 'word-category', false);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
            update_post_meta($word_id, 'word_translation', 'Published Translation ' . $index);
        }
        for ($index = 1; $index <= 2; $index++) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'draft',
                'post_title' => sprintf('Paged Staff Draft %02d', $index),
            ]);
            wp_set_post_terms($word_id, [$category_id], 'word-category', false);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
            update_post_meta($word_id, 'word_translation', 'Draft Translation ' . $index);
        }

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Paged Staff Lesson',
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $category_id);

        $word_query_sizes = [];
        $capture = static function (WP_Query $query) use (&$word_query_sizes): void {
            if ((string) $query->get('post_type') === 'words') {
                $word_query_sizes[] = (int) $query->get('posts_per_page');
            }
        };
        $small_scan_batch = static function (): int {
            return 24;
        };
        add_action('pre_get_posts', $capture);
        add_filter('ll_tools_vocab_lesson_grid_scan_batch_size', $small_scan_batch);
        try {
            $preparing_first = $this->postVocabLessonGridAjax($lesson_id);
            $preparing_second = $this->postVocabLessonGridAjax($lesson_id);
            $first = $this->postVocabLessonGridAjax($lesson_id);
            $second = $this->postVocabLessonGridAjax(
                $lesson_id,
                (string) (($first['data'] ?? [])['next_cursor'] ?? '')
            );
            $third = $this->postVocabLessonGridAjax(
                $lesson_id,
                (string) (($second['data'] ?? [])['next_cursor'] ?? '')
            );
        } finally {
            remove_filter('ll_tools_vocab_lesson_grid_scan_batch_size', $small_scan_batch);
            remove_action('pre_get_posts', $capture);
        }

        $this->assertTrue((bool) ($preparing_first['success'] ?? false));
        $this->assertTrue((bool) (($preparing_first['data'] ?? [])['preparing'] ?? false));
        $this->assertSame(24, (int) (($preparing_first['data'] ?? [])['scanned'] ?? 0));
        $this->assertTrue((bool) ($preparing_second['success'] ?? false));
        $this->assertTrue((bool) (($preparing_second['data'] ?? [])['preparing'] ?? false));
        $this->assertSame(48, (int) (($preparing_second['data'] ?? [])['scanned'] ?? 0));

        $first_data = (array) ($first['data'] ?? []);
        $second_data = (array) ($second['data'] ?? []);
        $third_data = (array) ($third['data'] ?? []);
        $this->assertTrue((bool) ($first_data['paged'] ?? false));
        $this->assertTrue((bool) ($second_data['paged'] ?? false));
        $this->assertTrue((bool) ($third_data['paged'] ?? false));
        $this->assertSame(54, (int) ($first_data['total'] ?? 0));
        $this->assertSame(24, (int) ($first_data['loaded'] ?? 0));
        $this->assertSame(48, (int) ($second_data['loaded'] ?? 0));
        $this->assertSame(54, (int) ($third_data['loaded'] ?? 0));
        $this->assertFalse((bool) ($third_data['has_more'] ?? true));

        $all_html = (string) ($first_data['html'] ?? '')
            . (string) ($second_data['html'] ?? '')
            . (string) ($third_data['html'] ?? '');
        $this->assertStringContainsString('Paged Staff Published 01', $all_html);
        $this->assertStringContainsString('Paged Staff Published 52', $all_html);
        $this->assertStringContainsString('Paged Staff Draft 01', $all_html);
        $this->assertStringContainsString('Paged Staff Draft 02', $all_html);
        $this->assertSame(2, substr_count($all_html, 'll-word-item--draft'));
        $this->assertStringContainsString('data-ll-word-edit-deferred', $all_html);
        $this->assertStringContainsString('data-ll-word-edit-deferred-grid="1"', $all_html);
        $this->assertStringNotContainsString('data-ll-word-edit-panel', $all_html);
        $this->assertStringNotContainsString('data-ll-word-category-list', $all_html);

        $this->assertNotEmpty($word_query_sizes);
        foreach ($word_query_sizes as $posts_per_page) {
            $this->assertGreaterThan(0, $posts_per_page);
            $this->assertLessThanOrEqual(24, $posts_per_page);
        }
        $this->assertNotSame(
            ll_tools_vocab_lesson_grid_order_cache_key($lesson_id, $wordset_id, $category_id, 'public'),
            ll_tools_vocab_lesson_grid_order_cache_key($lesson_id, $wordset_id, $category_id, 'staff:' . $admin_id)
        );
    }

    public function test_shell_spec_defaults_skeleton_media_to_square_when_no_aspect_ratio_is_known(): void
    {
        $wordset = wp_insert_term('Square Shell Wordset', 'wordset', ['slug' => 'square-shell-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Square Shell Category', 'word-category', ['slug' => 'square-shell-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'image');
        update_term_meta($category_id, 'll_quiz_option_type', 'image');

        $context = ll_tools_word_grid_resolve_context([
            'category' => 'square-shell-category',
            'wordset' => 'square-shell-wordset',
            'deepest_only' => true,
        ]);
        $spec = ll_tools_word_grid_get_shell_spec($context);
        $style = (string) (($spec['attributes']['style'] ?? ''));

        $this->assertStringContainsString('--ll-word-grid-shell-image-aspect:1 / 1;', $style);
    }

    public function test_shell_spec_uses_known_image_aspect_ratio_when_a_thumbnail_is_available(): void
    {
        $wordset = wp_insert_term('Ratio Shell Wordset', 'wordset', ['slug' => 'ratio-shell-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Ratio Shell Category', 'word-category', ['slug' => 'ratio-shell-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'image');
        update_term_meta($category_id, 'll_quiz_option_type', 'image');

        $attachment_id = $this->createImageAttachment('ratio-shell.png');
        wp_update_attachment_metadata($attachment_id, [
            'width' => 400,
            'height' => 300,
            'file' => (string) get_post_meta($attachment_id, '_wp_attached_file', true),
        ]);

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Ratio Shell Word',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        set_post_thumbnail($word_id, $attachment_id);

        $context = ll_tools_word_grid_resolve_context([
            'category' => 'ratio-shell-category',
            'wordset' => 'ratio-shell-wordset',
            'deepest_only' => true,
        ]);
        $spec = ll_tools_word_grid_get_shell_spec($context);
        $style = (string) (($spec['attributes']['style'] ?? ''));

        $this->assertStringContainsString('--ll-word-grid-shell-image-aspect:4 / 3;', $style);
    }

    public function test_shell_spec_cards_follow_visible_recording_button_counts(): void
    {
        $wordset = wp_insert_term('Shell Card Count Wordset', 'wordset', ['slug' => 'shell-card-count-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Shell Card Count Category', 'word-category', ['slug' => 'shell-card-count-category']);
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];

        update_term_meta($category_id, 'll_quiz_prompt_type', 'image');
        update_term_meta($category_id, 'll_quiz_option_type', 'image');

        $this->createRecordingType('question', 'Question');
        $this->createRecordingType('isolation', 'Isolation');

        $first_word_id = $this->createWordWithThumbnail('Shell Card One', $category_id, $wordset_id, 'shell-card-one.png');
        $second_word_id = $this->createWordWithThumbnail('Shell Card Two', $category_id, $wordset_id, 'shell-card-two.png');
        update_post_meta($first_word_id, 'word_translation', 'First Shell Translation');
        update_post_meta($second_word_id, 'word_translation', 'Second Shell Translation');

        $this->createAudioRecording($first_word_id, 'question', 'shell-card-one-question.mp3');
        $this->createAudioRecording($second_word_id, 'question', 'shell-card-two-question.mp3');
        $this->createAudioRecording($second_word_id, 'isolation', 'shell-card-two-isolation.mp3');

        $context = ll_tools_word_grid_resolve_context([
            'category' => 'shell-card-count-category',
            'wordset' => 'shell-card-count-wordset',
            'deepest_only' => true,
        ]);
        $spec = ll_tools_word_grid_get_shell_spec($context);
        $cards = isset($spec['cards']) && is_array($spec['cards']) ? array_values($spec['cards']) : [];

        $this->assertGreaterThanOrEqual(2, count($cards));
        $recording_counts = array_map(static function (array $card): int {
            return (int) ($card['recording_count'] ?? 0);
        }, $cards);
        sort($recording_counts);
        $this->assertSame([1, 2], array_slice($recording_counts, 0, 2));

        $cards_by_word_id = [];
        foreach ($cards as $card) {
            $card_word_id = (int) ($card['word_id'] ?? 0);
            if ($card_word_id > 0) {
                $cards_by_word_id[$card_word_id] = $card;
            }
        }

        $this->assertArrayHasKey($first_word_id, $cards_by_word_id);
        $this->assertArrayHasKey($second_word_id, $cards_by_word_id);
        $this->assertSame('Shell Card One', (string) ($cards_by_word_id[$first_word_id]['word_text'] ?? ''));
        $this->assertSame('First Shell Translation', (string) ($cards_by_word_id[$first_word_id]['translation_text'] ?? ''));
        $this->assertSame(['question'], array_values((array) ($cards_by_word_id[$first_word_id]['recording_types'] ?? [])));
        $this->assertSame(['question', 'isolation'], array_values((array) ($cards_by_word_id[$second_word_id]['recording_types'] ?? [])));
        $this->assertNotSame('', (string) ($cards_by_word_id[$first_word_id]['image_preview_url'] ?? ''));
    }

    public function test_bulk_deepest_filter_keeps_only_words_where_the_requested_category_is_deepest(): void
    {
        $parent = wp_insert_term('Deepest Parent', 'word-category', ['slug' => 'deepest-parent']);
        $this->assertIsArray($parent);
        $parent_id = (int) $parent['term_id'];

        $child = wp_insert_term('Deepest Child', 'word-category', [
            'slug' => 'deepest-child',
            'parent' => $parent_id,
        ]);
        $this->assertIsArray($child);
        $child_id = (int) $child['term_id'];

        $parent_only_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Parent Only',
        ]);
        wp_set_post_terms($parent_only_word_id, [$parent_id], 'word-category', false);

        $child_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Child Word',
        ]);
        wp_set_post_terms($child_word_id, [$parent_id, $child_id], 'word-category', false);

        $filtered_ids = ll_tools_word_grid_filter_word_ids_to_deepest_category(
            [$parent_only_word_id, $child_word_id],
            $child_id
        );

        $this->assertSame([$child_word_id], array_values($filtered_ids));
    }

    private function createImageAttachment(string $filename): int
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

    private function createWordWithThumbnail(string $title, int $category_id, int $wordset_id, string $image_filename): int
    {
        $attachment_id = $this->createImageAttachment($image_filename);
        wp_update_attachment_metadata($attachment_id, [
            'width' => 300,
            'height' => 300,
            'file' => (string) get_post_meta($attachment_id, '_wp_attached_file', true),
        ]);

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title,
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        set_post_thumbnail($word_id, $attachment_id);

        return (int) $word_id;
    }

    /**
     * @param array<string,string> $meta
     */
    private function createAudioRecording(int $word_id, string $recording_type, string $audio_file_name, array $meta = []): int
    {
        $audio_post_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Audio ' . $recording_type . ' ' . $word_id,
        ]);
        update_post_meta($audio_post_id, 'audio_file_path', '/wp-content/uploads/' . $audio_file_name);
        wp_set_post_terms($audio_post_id, [$recording_type], 'recording_type', false);
        foreach (['recording_text', 'recording_translation', 'recording_ipa'] as $meta_key) {
            if (array_key_exists($meta_key, $meta)) {
                update_post_meta($audio_post_id, $meta_key, (string) $meta[$meta_key]);
            }
        }

        return (int) $audio_post_id;
    }

    /**
     * @param array<string,mixed> $args
     */
    private function createPromptCard(int $category_id, int $wordset_id, array $args): int
    {
        $post_id = self::factory()->post->create([
            'post_type' => LL_TOOLS_PROMPT_CARD_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => (string) ($args['title'] ?? 'Prompt Card'),
        ]);

        wp_set_post_terms($post_id, [$category_id], 'word-category', false);
        wp_set_post_terms($post_id, [$wordset_id], 'wordset', false);
        update_post_meta($post_id, LL_TOOLS_PROMPT_CARD_PROMPT_TEXT_META_KEY, (string) ($args['prompt_text'] ?? ''));
        update_post_meta($post_id, '_ll_prompt_card_prompt_translation', (string) ($args['prompt_translation'] ?? ''));
        update_post_meta($post_id, '_ll_prompt_card_prompt_transcription', (string) ($args['prompt_transcription'] ?? ''));
        update_post_meta($post_id, LL_TOOLS_PROMPT_CARD_PROMPT_AUDIO_URL_META_KEY, (string) ($args['prompt_audio_url'] ?? ''));
        update_post_meta($post_id, LL_TOOLS_PROMPT_CARD_PROMPT_IMAGE_WORD_ID_META_KEY, (int) ($args['prompt_image_word_id'] ?? 0));
        update_post_meta($post_id, LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY, (int) ($args['correct_answer_word_id'] ?? 0));
        update_post_meta($post_id, LL_TOOLS_PROMPT_CARD_WRONG_ANSWER_WORD_IDS_META_KEY, array_values(array_map('intval', (array) ($args['wrong_answer_word_ids'] ?? []))));

        return (int) $post_id;
    }

    private function createRecordingType(string $slug, string $label): void
    {
        $existing_term = get_term_by('slug', $slug, 'recording_type');
        if ($existing_term && !is_wp_error($existing_term)) {
            return;
        }

        $result = wp_insert_term($label, 'recording_type', ['slug' => $slug]);
        $this->assertIsArray($result);
    }
}
