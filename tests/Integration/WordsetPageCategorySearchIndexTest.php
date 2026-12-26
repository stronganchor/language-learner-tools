<?php
declare(strict_types=1);

final class WordsetPageCategorySearchIndexTest extends LL_Tools_TestCase
{
    public function test_category_search_index_uses_flat_exact_allowed_categories_without_promoting_children(): void
    {
        global $wpdb;

        $wordset = wp_insert_term('Search Index Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        $wordset_exists = term_exists($wordset_id, 'wordset');
        $this->assertIsArray($wordset_exists);
        $this->assertSame($wordset_id, (int) $wordset_exists['term_id']);

        $allowed = wp_insert_term('Search Index Allowed ' . wp_generate_password(4, false), 'word-category');
        $this->assertFalse(is_wp_error($allowed));
        $this->assertIsArray($allowed);
        $allowed_id = (int) $allowed['term_id'];

        $child = wp_insert_term('Search Index Child ' . wp_generate_password(4, false), 'word-category', [
            'parent' => $allowed_id,
        ]);
        $this->assertFalse(is_wp_error($child));
        $this->assertIsArray($child);
        $child_id = (int) $child['term_id'];
        $owner_meta_key = defined('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY') ? LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY : 'll_wordset_owner_id';
        update_term_meta($allowed_id, $owner_meta_key, (string) $wordset_id);
        update_term_meta($child_id, $owner_meta_key, (string) $wordset_id);

        $only_allowed = $this->createSearchWord('Allowed Search Token', 'Allowed Translation Token', $wordset_id, [$allowed_id]);
        $allowed_with_stale_child = $this->createSearchWord('Allowed With Stale Child Token', 'Allowed Stale Child Translation Token', $wordset_id, [$allowed_id, $child_id]);
        $child_only = $this->createSearchWord('Child Only Search Token', 'Child Only Translation Token', $wordset_id, [$child_id]);

        $this->assertWordHasTerm($only_allowed, 'wordset', $wordset_id);
        $this->assertWordHasTerm($only_allowed, 'word-category', $allowed_id);

        $captured_queries = [];
        $capture = static function (string $query) use (&$captured_queries): string {
            if (
                strpos($query, 'll_wordset_category_search') === false
                && strpos($query, 'wordset_taxonomy') === false
            ) {
                return $query;
            }
            $captured_queries[] = $query;
            return $query;
        };

        add_filter('query', $capture);
        try {
            $index = ll_tools_get_wordset_page_category_search_index($wordset_id, [$allowed_id]);
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertArrayHasKey($allowed_id, $index);
        $search_text = (string) ($index[$allowed_id]['search_text'] ?? '');
        $this->assertStringContainsString('Allowed Search Token', $search_text);
        $this->assertStringContainsString('Allowed Translation Token', $search_text);
        $this->assertStringContainsString('Allowed With Stale Child Token', $search_text);
        $this->assertStringContainsString('Allowed Stale Child Translation Token', $search_text);
        $this->assertStringNotContainsString('Child Only Search Token', $search_text);
        $this->assertStringNotContainsString('Child Only Translation Token', $search_text);

        $queries_sql = implode("\n", $captured_queries);
        $this->assertStringContainsString(ll_tools_wordset_category_search_table_name(), $queries_sql);
        $this->assertStringContainsString('posts.ID >', $queries_sql);
        $this->assertStringNotContainsString('allowed_category_relationships', $queries_sql);
        $this->assertStringNotContainsString(' OFFSET ', strtoupper($queries_sql));

        $this->assertGreaterThan(0, $only_allowed);
        $this->assertGreaterThan(0, $allowed_with_stale_child);
        $this->assertGreaterThan(0, $child_only);
        $this->assertNotEmpty($wpdb->last_query);
    }

    public function test_category_search_index_returns_empty_fallback_when_rebuild_lock_is_held(): void
    {
        global $wpdb;

        $wordset_id = 987654;
        $allowed_category_id = 987655;
        $state_option = ll_tools_wordset_category_search_state_option($wordset_id);
        $lock_option = ll_tools_wordset_category_search_lock_option($wordset_id);

        delete_option($state_option);
        delete_option($lock_option);
        $lock = ll_tools_acquire_wordset_category_search_lock($wordset_id, 30);
        $this->assertTrue((bool) ($lock['acquired'] ?? false));

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('query', $capture);
        $complete = true;
        try {
            $index = ll_tools_get_wordset_page_category_search_index($wordset_id, [$allowed_category_id], $complete);
        } finally {
            remove_filter('query', $capture);
            ll_tools_release_wordset_category_search_lock($lock);
            delete_option($state_option);
            delete_option($lock_option);
        }

        $this->assertSame([], $index);
        $this->assertFalse($complete);
        $queries_sql = implode("\n", $queries);
        $this->assertStringNotContainsString('wordset_taxonomy', $queries_sql);
        $this->assertStringNotContainsString('title_value', $queries_sql);
        $this->assertNotEmpty($wpdb->last_query);
    }

    public function test_category_search_materializer_advances_in_bounded_keyset_batches(): void
    {
        $wordset = wp_insert_term('Bounded Search Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Bounded Search Category ' . wp_generate_password(4, false), 'word-category');
        $this->assertFalse(is_wp_error($category));
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);

        for ($index = 1; $index <= 12; $index++) {
            $this->createSearchWord(
                'Bounded Search Word ' . $index,
                'Bounded Translation ' . $index,
                $wordset_id,
                [$category_id]
            );
        }

        delete_option(ll_tools_wordset_category_search_state_option($wordset_id));
        $batch_size = static function (): int {
            return 10;
        };
        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            if (strpos($query, 'wordset_taxonomy') !== false) {
                $queries[] = $query;
            }
            return $query;
        };

        add_filter('ll_tools_wordset_category_search_rebuild_batch_size', $batch_size);
        add_filter('query', $capture);
        try {
            $complete = true;
            $first = ll_tools_get_wordset_page_category_search_index(
                $wordset_id,
                [$category_id],
                $complete
            );
            $this->assertSame([], $first);
            $this->assertFalse($complete);

            $state = ll_tools_get_wordset_category_search_state($wordset_id);
            $this->assertSame('running', $state['status']);
            $this->assertSame(10, $state['processed']);
            $this->assertGreaterThan(0, $state['last_id']);

            ll_tools_wordset_category_search_process_rebuild_batch($wordset_id);
            $complete = false;
            $index = ll_tools_get_wordset_page_category_search_index(
                $wordset_id,
                [$category_id],
                $complete
            );
        } finally {
            remove_filter('query', $capture);
            remove_filter('ll_tools_wordset_category_search_rebuild_batch_size', $batch_size);
        }

        $this->assertTrue($complete);
        $this->assertArrayHasKey($category_id, $index);
        $this->assertCount(12, (array) ($index[$category_id]['words'] ?? []));
        $queries_sql = implode("\n", $queries);
        $this->assertStringContainsString('posts.ID >', $queries_sql);
        $this->assertStringContainsString('LIMIT 11', $queries_sql);
        $this->assertStringNotContainsString(' OFFSET ', strtoupper($queries_sql));
    }

    public function test_category_search_schema_version_is_not_published_when_verification_fails(): void
    {
        global $wpdb;

        $force_missing = static function (): bool {
            return false;
        };

        delete_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_VERSION_OPTION);
        delete_transient('ll_tools_wordset_category_search_schema_retry');
        add_filter('ll_tools_wordset_category_search_schema_exists_after_install', $force_missing);
        try {
            $this->assertFalse(ll_tools_install_wordset_category_search_schema());
            $this->assertSame('', (string) get_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_VERSION_OPTION, ''));
            $this->assertSame('0', (string) get_option(LL_TOOLS_WORDSET_CATEGORY_SEARCH_EXISTS_OPTION, ''));
            $this->assertNotFalse(get_transient('ll_tools_wordset_category_search_schema_retry'));
        } finally {
            remove_filter('ll_tools_wordset_category_search_schema_exists_after_install', $force_missing);
            delete_transient('ll_tools_wordset_category_search_schema_retry');
            $this->assertTrue(ll_tools_install_wordset_category_search_schema());
        }

        $table = ll_tools_wordset_category_search_table_name();
        $this->assertSame(
            'generation',
            (string) $wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'generation'")
        );
        $primary_rows = $wpdb->get_results(
            "SHOW INDEX FROM {$table} WHERE Key_name = 'PRIMARY'",
            ARRAY_A
        );
        $primary_columns = [];
        foreach ((array) $primary_rows as $primary_row) {
            $primary_columns[(int) $primary_row['Seq_in_index']] = (string) $primary_row['Column_name'];
        }
        ksort($primary_columns);
        $this->assertSame(
            ['wordset_id', 'generation', 'category_id', 'word_id'],
            array_values($primary_columns)
        );
    }

    public function test_category_search_rebuild_lock_rejects_a_stale_owner(): void
    {
        $wordset_id = 987660;
        $lock = ll_tools_acquire_wordset_category_search_lock($wordset_id, 30);
        $this->assertTrue((bool) ($lock['acquired'] ?? false));
        $option_name = ll_tools_wordset_category_search_lock_option($wordset_id);
        $replacement = (time() + 60) . '|replacement-owner';
        update_option($option_name, $replacement, false);

        $this->assertFalse(ll_tools_renew_wordset_category_search_lock($lock, 30));
        ll_tools_release_wordset_category_search_lock($lock);
        $this->assertSame($replacement, (string) get_option($option_name, ''));

        delete_option($option_name);
    }

    public function test_expired_lease_rotates_generation_and_stale_rows_cannot_clobber_published_rows(): void
    {
        global $wpdb;

        $wordset_id = 987665;
        $category_id = 987666;
        $word_id = 987667;
        $table = ll_tools_wordset_category_search_table_name();
        $state_option = ll_tools_wordset_category_search_state_option($wordset_id);
        $lock_option = ll_tools_wordset_category_search_lock_option($wordset_id);
        $signature = ll_tools_wordset_category_search_dependency_signature($wordset_id);
        $stale_generation = ll_tools_wordset_category_search_generate_generation($wordset_id);

        $wpdb->delete($table, ['wordset_id' => $wordset_id], ['%d']);
        delete_option($state_option);
        delete_option($lock_option);
        ll_tools_update_wordset_category_search_state($wordset_id, [
            'status' => 'running',
            'signature' => $signature,
            'generation' => $stale_generation,
            'published_generation' => '',
            'last_id' => 123,
            'processed' => 1,
            'started_at' => current_time('mysql', true),
        ]);

        $stale_lock = ll_tools_acquire_wordset_category_search_lock($wordset_id, 30);
        $this->assertTrue((bool) ($stale_lock['acquired'] ?? false));
        $separator = strpos((string) $stale_lock['value'], '|');
        $this->assertNotFalse($separator);
        update_option(
            $lock_option,
            (time() - 1) . substr((string) $stale_lock['value'], (int) $separator),
            false
        );

        $replacement_lock = ll_tools_acquire_wordset_category_search_lock($wordset_id, 30);
        $this->assertTrue((bool) ($replacement_lock['acquired'] ?? false));
        $this->assertTrue((bool) ($replacement_lock['replaced'] ?? false));

        try {
            $replacement_state = ll_tools_wordset_category_search_begin_generation(
                $wordset_id,
                $signature,
                $replacement_lock
            );
            $replacement_generation = (string) $replacement_state['generation'];
            $this->assertNotSame('', $replacement_generation);
            $this->assertNotSame($stale_generation, $replacement_generation);

            $base_row = [
                'wordset_id' => $wordset_id,
                'category_id' => $category_id,
                'word_id' => $word_id,
                'translation_value' => 'Replacement translation',
                'translation_normalized' => 'replacement translation',
                'translation_tokens' => ' replacement translation ',
                'updated_at' => current_time('mysql', true),
            ];
            $replacement_row = array_merge($base_row, [
                'generation' => $replacement_generation,
                'title_value' => 'Replacement generation',
                'title_normalized' => 'replacement generation',
                'title_tokens' => ' replacement generation ',
            ]);
            $this->assertTrue(ll_tools_wordset_category_search_insert_row_chunk([
                $replacement_row,
            ]));

            $replacement_state['status'] = 'completed';
            $replacement_state['published_generation'] = $replacement_generation;
            $replacement_state['completed_at'] = current_time('mysql', true);
            $did_publish = false;
            $replacement_state = ll_tools_wordset_category_search_update_owned_state(
                $wordset_id,
                $replacement_state,
                $replacement_generation,
                $replacement_lock,
                $did_publish
            );
            $this->assertTrue($did_publish);

            // This simulates an insert that was already in flight when the old
            // 90-second lease expired. Its generation remains isolated.
            $stale_row = array_merge($base_row, [
                'generation' => $stale_generation,
                'title_value' => 'Stale generation',
                'title_normalized' => 'stale generation',
                'title_tokens' => ' stale generation ',
            ]);
            $this->assertTrue(ll_tools_wordset_category_search_insert_row_chunk([
                $stale_row,
            ]));

            $stale_publish = $replacement_state;
            $stale_publish['generation'] = $stale_generation;
            $stale_publish['published_generation'] = $stale_generation;
            $stale_updated = true;
            ll_tools_update_wordset_category_search_state(
                $wordset_id,
                $stale_publish,
                $stale_generation,
                $stale_updated
            );
            $this->assertFalse($stale_updated);
        } finally {
            ll_tools_release_wordset_category_search_lock($replacement_lock);
            ll_tools_release_wordset_category_search_lock($stale_lock);
        }

        $complete = false;
        $rows = ll_tools_wordset_category_search_get_index_rows(
            $wordset_id,
            [$category_id],
            $complete
        );
        $this->assertTrue($complete);
        $this->assertCount(1, $rows);
        $this->assertSame('Replacement generation', (string) $rows[0]['title_value']);
        $this->assertSame(
            2,
            (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(1)
                 FROM {$table}
                 WHERE wordset_id = %d
                   AND category_id = %d
                   AND word_id = %d",
                $wordset_id,
                $category_id,
                $word_id
            ))
        );

        $wpdb->delete($table, ['wordset_id' => $wordset_id], ['%d']);
        delete_option($state_option);
        delete_option($lock_option);
    }

    public function test_category_search_insert_statements_obey_row_and_byte_chunk_limits(): void
    {
        global $wpdb;

        $wordset_id = 987670;
        $large_value = str_repeat('Ã¼', 1000);
        $rows = [];
        for ($index = 1; $index <= 12; $index++) {
            $rows[] = [
                'wordset_id' => $wordset_id,
                'category_id' => 990000 + $index,
                'word_id' => 995000 + $index,
                'title_value' => $large_value,
                'translation_value' => $large_value,
                'title_normalized' => $large_value,
                'translation_normalized' => $large_value,
                'title_tokens' => ' ' . $large_value . ' ',
                'translation_tokens' => ' ' . $large_value . ' ',
                'updated_at' => current_time('mysql', true),
            ];
        }

        $row_limit = static function (): int {
            return 5;
        };
        $byte_limit = static function (): int {
            return 64 * 1024;
        };
        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            if (strpos($query, 'INSERT INTO ' . ll_tools_wordset_category_search_table_name()) !== false) {
                $queries[] = $query;
            }
            return $query;
        };

        add_filter('ll_tools_wordset_category_search_insert_chunk_rows', $row_limit);
        add_filter('ll_tools_wordset_category_search_insert_chunk_bytes', $byte_limit);
        add_filter('query', $capture);
        try {
            $this->assertTrue(ll_tools_wordset_category_search_insert_rows($rows));
        } finally {
            remove_filter('query', $capture);
            remove_filter('ll_tools_wordset_category_search_insert_chunk_bytes', $byte_limit);
            remove_filter('ll_tools_wordset_category_search_insert_chunk_rows', $row_limit);
            $wpdb->delete(
                ll_tools_wordset_category_search_table_name(),
                ['wordset_id' => $wordset_id],
                ['%d']
            );
        }

        $this->assertGreaterThan(1, count($queries));
        foreach ($queries as $query) {
            $this->assertLessThan(64 * 1024, strlen($query));
        }
    }

    public function test_category_search_normalization_is_stable_across_request_locales(): void
    {
        $original_locale = determine_locale();
        switch_to_locale('de_DE');
        $german_request = ll_tools_wordset_page_normalize_category_search_match_text('Ã„pfel fÃ¼r ÄŸÄ±da');
        switch_to_locale('tr_TR');
        $turkish_request = ll_tools_wordset_page_normalize_category_search_match_text('Ã„pfel fÃ¼r ÄŸÄ±da');
        restore_previous_locale();
        restore_previous_locale();

        $this->assertSame($german_request, $turkish_request);
        $this->assertSame(
            $german_request,
            ll_tools_wordset_page_normalize_category_search_match_text('Ã„pfel fÃ¼r ÄŸÄ±da')
        );
        $this->assertNotSame('', $original_locale);
    }

    public function test_deterministic_category_fanout_failure_does_not_hot_loop_cron(): void
    {
        $wordset = wp_insert_term('Fanout Search Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $wordset_id = (int) $wordset['term_id'];
        $category_ids = [];
        for ($index = 1; $index <= 5; $index++) {
            $category = wp_insert_term(
                'Fanout Search Category ' . $index . ' ' . wp_generate_password(4, false),
                'word-category'
            );
            $this->assertFalse(is_wp_error($category));
            $category_id = (int) $category['term_id'];
            $this->setCategoryOwner($category_id, $wordset_id);
            $category_ids[] = $category_id;
        }
        $this->createSearchWord('Fanout Search Word', 'Fanout Translation', $wordset_id, $category_ids);

        $limit = static function (): int {
            return 4;
        };
        delete_option(ll_tools_wordset_category_search_state_option($wordset_id));
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        add_filter('ll_tools_wordset_category_search_categories_per_word_limit', $limit);
        try {
            $complete = true;
            $this->assertSame([], ll_tools_get_wordset_page_category_search_index(
                $wordset_id,
                [$category_ids[0]],
                $complete
            ));
            $this->assertFalse($complete);
            $state = ll_tools_get_wordset_category_search_state($wordset_id);
            $this->assertSame('pending', $state['status']);
            $this->assertSame('category_relationship_limit', $state['last_error']);
            $this->assertSame(1, $state['terminal']);
            $this->assertFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
                [$wordset_id]
            ));

            ll_tools_wordset_category_search_run_scheduled_rebuild($wordset_id);
            $this->assertFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
                [$wordset_id]
            ));
        } finally {
            remove_filter('ll_tools_wordset_category_search_categories_per_word_limit', $limit);
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        }
    }

    public function test_unrelated_audio_transcription_and_quiz_epochs_do_not_invalidate_category_search_materialization(): void
    {
        $wordset = wp_insert_term('Stable Search Sources ' . wp_generate_password(5, false), 'wordset');
        $category = wp_insert_term('Stable Search Category ' . wp_generate_password(5, false), 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);
        $word_id = $this->createSearchWord('Stable Indexed Title', 'Stable indexed translation', $wordset_id, [$category_id]);
        $audio_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Original recording title',
        ]);

        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        $cache_args = [
            'token' => 'search_stable_source_test',
            'wordset_id' => $wordset_id,
            'query' => 'stable',
        ];
        $dependency_before = ll_tools_wordset_category_search_dependency_signature($wordset_id);
        $source_epoch_before = ll_tools_wordset_category_search_source_epoch_signature($wordset_id);
        $ajax_cache_before = ll_tools_wordset_page_category_search_ajax_cache_key($cache_args);
        $category_search_access_before = ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, 0);
        $lazy_access_before = ll_tools_wordset_page_payload_access_signature($wordset_id, 0);
        $quiz_epoch_before = ll_tools_get_quiz_content_cache_epoch([$wordset_id]);

        try {
            $result = ll_tools_bump_quiz_content_cache_epoch([$wordset_id], true);
            $this->assertTrue((bool) ($result['scope_complete'] ?? false));
            update_post_meta($audio_id, 'recording_text', 'changed transcription text');
            update_post_meta($audio_id, 'internal_review_notes', 'changed review note');
            wp_update_post([
                'ID' => $audio_id,
                'post_title' => 'Edited recording title',
            ]);

            $this->assertNotSame($quiz_epoch_before, ll_tools_get_quiz_content_cache_epoch([$wordset_id]));
            $this->assertSame($dependency_before, ll_tools_wordset_category_search_dependency_signature($wordset_id));
            $this->assertSame($source_epoch_before, ll_tools_wordset_category_search_source_epoch_signature($wordset_id));
            $this->assertNotSame($ajax_cache_before, ll_tools_wordset_page_category_search_ajax_cache_key($cache_args), 'Hydrated image/media fields require a fresh AJAX response cache generation.');
            $this->assertSame($category_search_access_before, ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, 0));
            $this->assertNotSame($lazy_access_before, ll_tools_wordset_page_payload_access_signature($wordset_id, 0));
            $this->assertFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
                [$wordset_id]
            ));
            $this->assertFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK,
                []
            ));
        } finally {
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        }
    }

    public function test_combined_unpublish_and_wordset_move_invalidates_old_and_new_published_scopes_once(): void
    {
        $wordset_one = wp_insert_term('Unpublish Move Search One ' . wp_generate_password(5, false), 'wordset');
        $wordset_two = wp_insert_term('Unpublish Move Search Two ' . wp_generate_password(5, false), 'wordset');
        $category = wp_insert_term('Unpublish Move Category ' . wp_generate_password(5, false), 'word-category');
        $this->assertIsArray($wordset_one);
        $this->assertIsArray($wordset_two);
        $this->assertIsArray($category);
        $wordset_one_id = (int) $wordset_one['term_id'];
        $wordset_two_id = (int) $wordset_two['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_one_id);
        $word_id = $this->createSearchWord(
            'Combined Unpublish Move Word',
            'Combined unpublish move translation',
            $wordset_one_id,
            [$category_id]
        );
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        $previous_user_id = get_current_user_id();

        foreach ([$wordset_one_id, $wordset_two_id] as $wordset_id) {
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        }
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        wp_set_current_user($admin_id);
        try {
            $one_epoch_before = ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_one_id)
            );
            $two_epoch_before = ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_two_id)
            );

            $updated = wp_update_post([
                'ID' => $word_id,
                'post_status' => 'draft',
                'tax_input' => [
                    'wordset' => [$wordset_two_id],
                ],
            ], true);

            $this->assertSame($word_id, $updated);
            $this->assertSame('draft', get_post_status($word_id));
            $this->assertSame([$wordset_two_id], array_values(array_map('intval', wp_get_object_terms(
                $word_id,
                'wordset',
                ['fields' => 'ids']
            ))));
            $this->assertSame($one_epoch_before + 1, ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_one_id)
            ));
            $this->assertSame($two_epoch_before + 1, ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_two_id)
            ));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_one_id]));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_two_id]));
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []));
        } finally {
            wp_set_current_user($previous_user_id);
            foreach ([$wordset_one_id, $wordset_two_id] as $wordset_id) {
                wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
            }
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        }
    }

    public function test_published_post_type_exit_and_entry_invalidate_the_wordset_source(): void
    {
        $wordset = wp_insert_term('Post Type Search Scope ' . wp_generate_password(5, false), 'wordset');
        $category = wp_insert_term('Post Type Search Category ' . wp_generate_password(5, false), 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);
        $word_id = $this->createSearchWord(
            'Published Post Type Word',
            'Published post type translation',
            $wordset_id,
            [$category_id]
        );

        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        try {
            $epoch_before = ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_id)
            );
            $this->assertSame($word_id, wp_update_post([
                'ID' => $word_id,
                'post_type' => 'post',
            ]));
            $this->assertSame($epoch_before + 1, ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_id)
            ));

            $epoch_before = ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_id)
            );
            $this->assertSame($word_id, wp_update_post([
                'ID' => $word_id,
                'post_type' => 'words',
            ]));
            $this->assertSame($epoch_before + 1, ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_id)
            ));
        } finally {
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        }
    }

    public function test_wordset_scope_query_failure_advances_unknown_source_instead_of_no_op(): void
    {
        global $wpdb;

        $wordset = wp_insert_term('Failed Scope Search ' . wp_generate_password(5, false), 'wordset');
        $category = wp_insert_term('Failed Scope Category ' . wp_generate_password(5, false), 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);
        $word_id = $this->createSearchWord(
            'Failed Scope Indexed Word',
            'Failed scope indexed translation',
            $wordset_id,
            [$category_id]
        );
        $unknown_before = ll_tools_wordset_category_search_read_source_epoch_option(
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION
        );
        $faulted = false;
        $fail_wordset_terms = static function (string $query) use ($wpdb, $word_id, &$faulted): string {
            if (
                !$faulted
                && stripos($query, 'SELECT DISTINCT taxonomy.term_id') !== false
                && stripos($query, $wpdb->term_relationships) !== false
                && stripos($query, 'relationships.object_id = ' . $word_id) !== false
            ) {
                $faulted = true;
                return str_replace(
                    'SELECT DISTINCT taxonomy.term_id',
                    'SELECT invalid_ll_tools_wordset_scope_column',
                    $query
                );
            }
            return $query;
        };

        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        add_filter('query', $fail_wordset_terms);
        try {
            $scope = ll_tools_wordset_category_search_wordset_scope_for_word($word_id);
        } finally {
            remove_filter('query', $fail_wordset_terms);
            $wpdb->suppress_errors($previous_suppress_errors);
        }

        $this->assertTrue($faulted, 'The test must fault the direct wordset-term lookup.');
        $this->assertFalse((bool) ($scope['complete'] ?? true));
        $this->assertSame([], $scope['wordset_ids'] ?? null);
        $wpdb->last_error = '';
        ll_tools_wordset_category_search_invalidate_scope($scope);
        $this->assertGreaterThan($unknown_before, ll_tools_wordset_category_search_read_source_epoch_option(
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION
        ));
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []));
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
    }

    public function test_wordset_scope_lookup_is_bounded_and_overflow_advances_unknown_source(): void
    {
        $wordset_ids = [];
        for ($index = 1; $index <= 3; $index++) {
            $wordset = wp_insert_term(
                'Bounded Word Scope ' . $index . ' ' . wp_generate_password(5, false),
                'wordset'
            );
            $this->assertIsArray($wordset);
            $wordset_ids[] = (int) $wordset['term_id'];
        }
        sort($wordset_ids, SORT_NUMERIC);
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Bounded Wordset Scope ' . wp_generate_password(5, false),
        ]);
        $assigned = wp_set_object_terms($word_id, $wordset_ids, 'wordset', false);
        $this->assertIsArray($assigned);
        $limit = static function (): int {
            return 2;
        };
        $unknown_before = ll_tools_wordset_category_search_read_source_epoch_option(
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION
        );

        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        add_filter('ll_tools_wordset_category_search_word_wordset_limit', $limit);
        try {
            $scope = ll_tools_wordset_category_search_wordset_scope_for_word($word_id);
        } finally {
            remove_filter('ll_tools_wordset_category_search_word_wordset_limit', $limit);
        }

        $this->assertFalse((bool) ($scope['complete'] ?? true));
        $this->assertSame([], $scope['wordset_ids'] ?? null, 'Unknown-scope sweep must own overflow without partial per-wordset writes.');
        ll_tools_wordset_category_search_invalidate_scope($scope);
        $this->assertGreaterThan($unknown_before, ll_tools_wordset_category_search_read_source_epoch_option(
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_UNKNOWN_SOURCE_EPOCH_OPTION
        ));
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []));
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        foreach ($wordset_ids as $wordset_id) {
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        }
    }

    public function test_title_translation_and_publish_status_advance_only_the_wordset_search_source(): void
    {
        $wordset = wp_insert_term('Mutable Search Sources ' . wp_generate_password(5, false), 'wordset');
        $category = wp_insert_term('Mutable Search Category ' . wp_generate_password(5, false), 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);
        $word_id = $this->createSearchWord('Original Indexed Title', 'Original indexed translation', $wordset_id, [$category_id]);
        $cache_args = [
            'token' => 'search_mutable_source_test',
            'wordset_id' => $wordset_id,
            'query' => 'original',
        ];

        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        $access_signature = ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, 0);
        try {
            $dependency = ll_tools_wordset_category_search_dependency_signature($wordset_id);
            $ajax_cache_key = ll_tools_wordset_page_category_search_ajax_cache_key($cache_args);
            wp_update_post(['ID' => $word_id, 'post_title' => 'Changed Indexed Title']);
            $this->assertNotSame($dependency, ll_tools_wordset_category_search_dependency_signature($wordset_id));
            $this->assertNotSame($ajax_cache_key, ll_tools_wordset_page_category_search_ajax_cache_key($cache_args));
            $this->assertSame($access_signature, ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, 0), 'An existing search payload remains usable after source-only edits.');
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]));

            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
            $dependency = ll_tools_wordset_category_search_dependency_signature($wordset_id);
            update_post_meta($word_id, 'word_translation', 'Changed current translation');
            $this->assertNotSame($dependency, ll_tools_wordset_category_search_dependency_signature($wordset_id));

            $dependency = ll_tools_wordset_category_search_dependency_signature($wordset_id);
            update_post_meta($word_id, 'word_english_meaning', 'Changed legacy translation');
            $this->assertNotSame($dependency, ll_tools_wordset_category_search_dependency_signature($wordset_id));

            $dependency = ll_tools_wordset_category_search_dependency_signature($wordset_id);
            wp_update_post(['ID' => $word_id, 'post_status' => 'draft']);
            $this->assertNotSame($dependency, ll_tools_wordset_category_search_dependency_signature($wordset_id));
        } finally {
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        }
    }

    public function test_wordset_and_category_membership_changes_cover_old_and_new_wordset_scopes(): void
    {
        $wordset_one = wp_insert_term('Membership Search One ' . wp_generate_password(5, false), 'wordset');
        $wordset_two = wp_insert_term('Membership Search Two ' . wp_generate_password(5, false), 'wordset');
        $category_one = wp_insert_term('Membership Category One ' . wp_generate_password(5, false), 'word-category');
        $category_one_replacement = wp_insert_term('Membership Category One Replacement ' . wp_generate_password(5, false), 'word-category');
        $category_two = wp_insert_term('Membership Category Two ' . wp_generate_password(5, false), 'word-category');
        $this->assertIsArray($wordset_one);
        $this->assertIsArray($wordset_two);
        $this->assertIsArray($category_one);
        $this->assertIsArray($category_one_replacement);
        $this->assertIsArray($category_two);
        $wordset_one_id = (int) $wordset_one['term_id'];
        $wordset_two_id = (int) $wordset_two['term_id'];
        $category_one_id = (int) $category_one['term_id'];
        $category_one_replacement_id = (int) $category_one_replacement['term_id'];
        $category_two_id = (int) $category_two['term_id'];
        $this->setCategoryOwner($category_one_id, $wordset_one_id);
        $this->setCategoryOwner($category_one_replacement_id, $wordset_one_id);
        $this->setCategoryOwner($category_two_id, $wordset_two_id);
        $word_id = $this->createSearchWord('Moved Indexed Word', 'Moved indexed translation', $wordset_one_id, [$category_one_id]);

        foreach ([$wordset_one_id, $wordset_two_id] as $wordset_id) {
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        }
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);

        try {
            $one_before = ll_tools_wordset_category_search_dependency_signature($wordset_one_id);
            $removed = wp_remove_object_terms($word_id, $category_one_id, 'word-category');
            $this->assertTrue($removed);
            $this->assertNotSame($one_before, ll_tools_wordset_category_search_dependency_signature($wordset_one_id));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_one_id]));

            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_one_id]);
            $one_before = ll_tools_wordset_category_search_dependency_signature($wordset_one_id);
            $added = wp_add_object_terms($word_id, $category_one_id, 'word-category');
            $this->assertIsArray($added);
            $this->assertNotSame($one_before, ll_tools_wordset_category_search_dependency_signature($wordset_one_id));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_one_id]));

            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_one_id]);
            $one_epoch_before = ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_one_id)
            );
            wp_set_object_terms($word_id, [$category_one_replacement_id], 'word-category', false);
            $this->assertSame($one_epoch_before + 1, ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_one_id)
            ), 'A normal replacement with removals must advance the source epoch once.');

            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_one_id]);
            $one_before = ll_tools_wordset_category_search_dependency_signature($wordset_one_id);
            $two_before = ll_tools_wordset_category_search_dependency_signature($wordset_two_id);
            $one_epoch_before = ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_one_id)
            );
            $two_epoch_before = ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_two_id)
            );
            wp_set_object_terms($word_id, [$wordset_two_id], 'wordset', false);
            $this->assertNotSame($one_before, ll_tools_wordset_category_search_dependency_signature($wordset_one_id));
            $this->assertNotSame($two_before, ll_tools_wordset_category_search_dependency_signature($wordset_two_id));
            $this->assertSame($one_epoch_before + 1, ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_one_id)
            ));
            $this->assertGreaterThan($two_epoch_before, ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_two_id)
            ), 'The wordset move and its isolation-owned category remap must invalidate the new scope.');
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_one_id]));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_two_id]));

            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_two_id]);
            $two_before = ll_tools_wordset_category_search_dependency_signature($wordset_two_id);
            $added = wp_add_object_terms($word_id, $category_two_id, 'word-category');
            $this->assertIsArray($added);
            $this->assertNotSame($two_before, ll_tools_wordset_category_search_dependency_signature($wordset_two_id));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_two_id]));

            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_two_id]);
            $two_before = ll_tools_wordset_category_search_dependency_signature($wordset_two_id);
            $two_epoch_before = ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_two_id)
            );
            wp_delete_post($word_id, true);
            $this->assertNotSame($two_before, ll_tools_wordset_category_search_dependency_signature($wordset_two_id));
            $this->assertSame($two_epoch_before + 1, ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_two_id)
            ), 'Hard deletion must not bump again while core removes terms and translation metadata.');
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_two_id]));
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []));

            $source_epoch_option = ll_tools_wordset_category_search_source_epoch_option($wordset_two_id);
            $this->assertNotFalse(get_option($source_epoch_option, false));
            $deleted_wordset = wp_delete_term($wordset_two_id, 'wordset');
            $this->assertTrue($deleted_wordset);
            $this->assertFalse(get_option($source_epoch_option, false));

            $unknown_scope_before = ll_tools_wordset_category_search_dependency_signature($wordset_one_id);
            $deleted_category = wp_delete_term($category_two_id, 'word-category');
            $this->assertTrue($deleted_category);
            $this->assertSame($unknown_scope_before, ll_tools_wordset_category_search_dependency_signature($wordset_one_id));
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []));
        } finally {
            foreach ([$wordset_one_id, $wordset_two_id] as $wordset_id) {
                wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
            }
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        }
    }

    public function test_category_deletion_invalidates_only_bounded_attached_wordset_scopes(): void
    {
        $wordset = wp_insert_term('Category Delete Search ' . wp_generate_password(5, false), 'wordset');
        $category = wp_insert_term('Category Delete Candidate ' . wp_generate_password(5, false), 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);
        $this->createSearchWord(
            'Category Delete Indexed Word',
            'Category delete indexed translation',
            $wordset_id,
            [$category_id]
        );

        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        try {
            $dependency_before = ll_tools_wordset_category_search_dependency_signature($wordset_id);
            $epoch_before = ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_id)
            );

            $deleted = wp_delete_term($category_id, 'word-category');
            $this->assertTrue($deleted);
            $this->assertNotSame($dependency_before, ll_tools_wordset_category_search_dependency_signature($wordset_id));
            $this->assertSame($epoch_before + 1, ll_tools_wordset_category_search_read_source_epoch_option(
                ll_tools_wordset_category_search_source_epoch_option($wordset_id)
            ));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]));
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []));
        } finally {
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        }
    }

    public function test_deleted_wordset_rows_are_cleaned_in_bounded_continuation_batches(): void
    {
        global $wpdb;

        $wordset = wp_insert_term('Deleted Search Rows ' . wp_generate_password(5, false), 'wordset');
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        $table = ll_tools_wordset_category_search_table_name();
        $generation = 'deleted-wordset-' . wp_generate_password(8, false);
        $rows = [];
        for ($index = 1; $index <= 121; $index++) {
            $rows[] = [
                'wordset_id' => $wordset_id,
                'generation' => $generation,
                'category_id' => 900000 + $index,
                'word_id' => 910000 + $index,
                'title_value' => 'Deleted row ' . $index,
                'translation_value' => 'Deleted translation ' . $index,
                'title_normalized' => 'deleted row ' . $index,
                'translation_normalized' => 'deleted translation ' . $index,
                'title_tokens' => ' deleted row ' . $index . ' ',
                'translation_tokens' => ' deleted translation ' . $index . ' ',
                'updated_at' => current_time('mysql', true),
            ];
        }
        $this->assertTrue(ll_tools_wordset_category_search_insert_rows($rows));
        update_option(ll_tools_wordset_category_search_state_option($wordset_id), ['status' => 'completed'], false);
        update_option(ll_tools_wordset_category_search_lock_option($wordset_id), 'test-lock', false);
        update_option(ll_tools_wordset_category_search_source_epoch_option($wordset_id), 7, false);
        wp_schedule_single_event(
            time() + HOUR_IN_SECONDS,
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
            [$wordset_id]
        );
        $cleanup_limit = static function (): int {
            return 50;
        };

        wp_clear_scheduled_hook(
            LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK,
            [$wordset_id]
        );
        add_filter('ll_tools_wordset_category_search_cleanup_row_limit', $cleanup_limit);
        try {
            $this->assertTrue(wp_delete_term($wordset_id, 'wordset'));
            $this->assertSame(71, (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(1) FROM {$table} WHERE wordset_id = %d",
                $wordset_id
            )));
            $this->assertFalse(get_option(ll_tools_wordset_category_search_state_option($wordset_id), false));
            $this->assertFalse(get_option(ll_tools_wordset_category_search_lock_option($wordset_id), false));
            $this->assertFalse(get_option(ll_tools_wordset_category_search_source_epoch_option($wordset_id), false));
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]));
            $this->assertNotFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK,
                [$wordset_id]
            ));

            ll_tools_wordset_category_search_run_deleted_wordset_cleanup($wordset_id);
            $this->assertSame(21, (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(1) FROM {$table} WHERE wordset_id = %d",
                $wordset_id
            )));
            $this->assertNotFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK,
                [$wordset_id]
            ));

            ll_tools_wordset_category_search_run_deleted_wordset_cleanup($wordset_id);
            $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(1) FROM {$table} WHERE wordset_id = %d",
                $wordset_id
            )));
            $this->assertFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK,
                [$wordset_id]
            ));
            $this->assertFalse(get_option(ll_tools_wordset_category_search_state_option($wordset_id), false));
            $this->assertFalse(get_option(ll_tools_wordset_category_search_lock_option($wordset_id), false));
            $this->assertFalse(get_option(ll_tools_wordset_category_search_source_epoch_option($wordset_id), false));
        } finally {
            remove_filter('ll_tools_wordset_category_search_cleanup_row_limit', $cleanup_limit);
            wp_clear_scheduled_hook(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_DELETED_WORDSET_CLEANUP_HOOK,
                [$wordset_id]
            );
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE wordset_id = %d LIMIT 2000",
                $wordset_id
            ));
        }
    }

    public function test_broad_structural_cache_epochs_do_not_schedule_a_search_source_rebuild(): void
    {
        $wordset = wp_insert_term('Unrelated Structural Search Epoch ' . wp_generate_password(5, false), 'wordset');
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        $dependency_before = ll_tools_wordset_category_search_dependency_signature($wordset_id);
        try {
            ll_tools_bump_category_cache_epoch([$wordset_id]);
            ll_tools_bump_wordset_cache_epoch([$wordset_id]);

            $this->assertSame($dependency_before, ll_tools_wordset_category_search_dependency_signature($wordset_id));
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]));
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []));
        } finally {
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
        }
    }

    public function test_global_scheduling_sweep_uses_bounded_wordset_keyset_pages(): void
    {
        $wordset_ids = [];
        for ($index = 1; $index <= 3; $index++) {
            $wordset = wp_insert_term(
                'Global Search Sweep ' . $index . ' ' . wp_generate_password(5, false),
                'wordset'
            );
            $this->assertFalse(is_wp_error($wordset));
            $wordset_ids[] = (int) $wordset['term_id'];
        }
        sort($wordset_ids, SORT_NUMERIC);
        foreach ($wordset_ids as $wordset_id) {
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
        }
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);

        $batch_size = static function (): int {
            return 2;
        };
        add_filter('ll_tools_wordset_category_search_sweep_batch_size', $batch_size);
        $generation = ll_tools_request_wordset_category_search_rebuild_sweep();
        $first_cursor = max(0, $wordset_ids[0] - 1);

        try {
            $this->assertNotFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK,
                []
            ));

            ll_tools_wordset_category_search_run_scheduling_sweep($generation, $first_cursor);

            $this->assertNotFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
                [$wordset_ids[0]]
            ));
            $this->assertNotFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
                [$wordset_ids[1]]
            ));
            $this->assertFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
                [$wordset_ids[2]]
            ));
            $this->assertNotFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK,
                [$generation, $wordset_ids[1]]
            ));

            ll_tools_wordset_category_search_run_scheduling_sweep(
                $generation,
                $wordset_ids[1]
            );
            $this->assertNotFalse(wp_next_scheduled(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK,
                [$wordset_ids[2]]
            ));
        } finally {
            remove_filter('ll_tools_wordset_category_search_sweep_batch_size', $batch_size);
            wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK, []);
            wp_clear_scheduled_hook(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK,
                [$generation, $wordset_ids[1]]
            );
            wp_clear_scheduled_hook(
                LL_TOOLS_WORDSET_CATEGORY_SEARCH_SWEEP_HOOK,
                [$generation, $wordset_ids[2]]
            );
            foreach ($wordset_ids as $wordset_id) {
                wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id]);
            }
        }
    }

    public function test_wordset_page_initial_config_defers_category_search_text_to_ajax(): void
    {
        $wordset = wp_insert_term('Deferred Search Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Deferred Search Category ' . wp_generate_password(4, false), 'word-category');
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);

        for ($index = 1; $index <= 5; $index++) {
            $this->createSearchWordWithAudio(
                'Deferred Search Apple ' . $index,
                'Deferred Search Elma ' . $index,
                $wordset_id,
                [$category_id],
                'deferred-search-' . $index . '.mp3'
            );
        }
        $this->createVocabLesson($wordset_id, $category_id);

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            if (strpos($query, 'allowed_category_relationships') !== false) {
                $queries[] = $query;
            }
            return $query;
        };

        add_filter('query', $capture);
        try {
            ll_tools_render_wordset_page_content($wordset_id, [
                'show_title' => false,
                'wrapper_tag' => 'div',
            ]);
        } finally {
            remove_filter('query', $capture);
        }

        $localized = (string) wp_scripts()->get_data('ll-wordset-pages-js', 'data');
        $this->assertNotSame('', $localized);
        $config = $this->extractLocalizedConfig($localized);
        $this->assertIsArray($config['categorySearch'] ?? null);
        $this->assertTrue((bool) ($config['categorySearch']['enabled'] ?? false));
        $this->assertNotSame('', (string) ($config['categorySearch']['token'] ?? ''));
        $this->assertIsArray($config['categories'] ?? null);

        foreach ((array) ($config['categories'] ?? []) as $category_config) {
            $this->assertIsArray($category_config);
            $this->assertArrayNotHasKey('search_text', $category_config);
        }

        $this->assertSame([], $queries);
    }

    public function test_category_search_recovery_markup_only_exposes_the_current_authorized_scope(): void
    {
        $wordset = wp_insert_term('Search Recovery Credentials Wordset', 'wordset');
        $category = wp_insert_term('Search Recovery Credentials Category', 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);
        for ($index = 1; $index <= 5; $index++) {
            $this->createSearchWordWithAudio(
                'Recovery Word ' . $index,
                'Recovery Translation ' . $index,
                $wordset_id,
                [$category_id],
                'search-recovery-' . $index . '.mp3'
            );
        }
        $this->createVocabLesson($wordset_id, $category_id);

        $previous_get = $_GET;
        $previous_user_id = get_current_user_id();
        wp_set_current_user(0);
        try {
            $marker = 'data-ll-wordset-page-search-credentials';
            $args = ['show_title' => false, 'wrapper_tag' => 'div'];
            foreach ([[], ['ll_category_search_recovery' => '0']] as $query) {
                $_GET = $query;
                $this->assertStringNotContainsString($marker, ll_tools_render_wordset_page_content($wordset_id, $args));
            }

            $_GET = ['ll_category_search_recovery' => '1'];
            $html = ll_tools_render_wordset_page_content($wordset_id, $args);
            $this->assertSame(1, preg_match('/<script type="application\/json" ' . $marker . '>([^<]+)<\/script>/', $html, $matches));
            $credentials = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
            $config = $this->extractLocalizedConfig((string) wp_scripts()->get_data('ll-wordset-pages-js', 'data'));
            $this->assertSame([
                'wordsetId' => $wordset_id,
                'nonce' => $config['categorySearch']['nonce'],
                'token' => $config['categorySearch']['token'],
            ], $credentials);
            $this->assertNotFalse(wp_verify_nonce($credentials['nonce'], 'll_tools_wordset_page_category_search'));

            $payload = ll_tools_wordset_page_get_category_search_payload($credentials['token']);
            $this->assertIsArray($payload);
            $this->assertSame($wordset_id, $payload['wordset_id']);
            $this->assertSame(0, $payload['user_id']);
            $this->assertSame([$category_id], $payload['category_ids']);
            $this->assertTrue(ll_tools_wordset_page_category_search_payload_scope_is_current($wordset_id, $payload['access_signature']));

            update_term_meta($wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
            $this->assertStringNotContainsString($marker, ll_tools_render_wordset_page_content($wordset_id, $args));
        } finally {
            $_GET = $previous_get;
            wp_set_current_user($previous_user_id);
        }
    }

    public function test_signed_in_category_search_survives_the_old_expiry_and_still_checks_owner_and_scope(): void
    {
        $previous_user_id = get_current_user_id();
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        $other_user_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        try {
            $wordset = wp_insert_term('Long Open Search ' . wp_generate_password(6, false), 'wordset');
            $category = wp_insert_term('Long Open Category ' . wp_generate_password(4, false), 'word-category');
            $this->assertIsArray($wordset);
            $this->assertIsArray($category);
            $wordset_id = (int) $wordset['term_id'];
            $category_id = (int) $category['term_id'];
            $this->setCategoryOwner($category_id, $wordset_id);
            $word_id = $this->createSearchWord('Long Open Needle', 'needle', $wordset_id, [$category_id]);
            ll_tools_get_wordset_page_category_search_index($wordset_id, [$category_id]);

            $created_at = time();
            $token = ll_tools_wordset_page_store_category_search_payload([
                'wordset_id' => $wordset_id,
                'category_ids' => [$category_id],
                'user_id' => $admin_id,
                'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, $admin_id),
            ]);
            $this->assertNotSame('', $token);
            $cache_key = ll_tools_wordset_page_category_search_payload_cache_key($token);
            $timeout_option = '_transient_timeout_' . $cache_key;
            $expires_at = (int) get_option($timeout_option, 0);
            $this->assertGreaterThanOrEqual($created_at + DAY_IN_SECONDS, $expires_at);

            // Age the durable copy past the former 30-minute lifetime and
            // bypass the object-cache shortcut before the first AJAX read.
            update_option($timeout_option, $expires_at - 31 * MINUTE_IN_SECONDS);
            wp_cache_delete($cache_key, 'll_tools');
            $request = [
                'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
                'token' => $token,
                'wordset_id' => $wordset_id,
                'query' => 'needle',
            ];
            $response = $this->postCategorySearchAjax($request);
            $this->assertTrue((bool) ($response['success'] ?? false));
            $this->assertSame($word_id, (int) ($response['data']['wordMatches'][$category_id][0]['id'] ?? 0));

            wp_set_current_user($other_user_id);
            $request['nonce'] = wp_create_nonce('ll_tools_wordset_page_category_search');
            $wrong_owner = $this->postCategorySearchAjax($request);
            $this->assertFalse((bool) ($wrong_owner['success'] ?? true));

            wp_set_current_user($admin_id);
            $request['nonce'] = wp_create_nonce('ll_tools_wordset_page_category_search');
            ll_tools_bump_category_cache_epoch([$wordset_id]);
            $stale_scope = $this->postCategorySearchAjax($request);
            $this->assertFalse((bool) ($stale_scope['success'] ?? true));
        } finally {
            wp_set_current_user($previous_user_id);
        }
    }

    public function test_signed_in_category_search_default_ttl_tracks_the_search_action_nonce_lifetime(): void
    {
        foreach ([2 * HOUR_IN_SECONDS, 2 * DAY_IN_SECONDS, 10 * MINUTE_IN_SECONDS] as $nonce_life) {
            $seen_actions = [];
            $custom_nonce_life = static function (int $life, $action) use ($nonce_life, &$seen_actions): int {
                $seen_actions[] = $action;
                return $action === 'll_tools_wordset_page_category_search' ? $nonce_life : $life;
            };
            add_filter('nonce_life', $custom_nonce_life, 10, 2);
            try {
                $created_at = time();
                $token = ll_tools_wordset_page_store_category_search_payload(['user_id' => 123]);
                $this->assertNotSame('', $token);
                $cache_key = ll_tools_wordset_page_category_search_payload_cache_key($token);
                $expires_at = (int) get_option('_transient_timeout_' . $cache_key, 0);
                $expected_ttl = max(30 * MINUTE_IN_SECONDS, $nonce_life);
                $this->assertGreaterThanOrEqual($created_at + $expected_ttl, $expires_at);
                $this->assertLessThanOrEqual(time() + $expected_ttl, $expires_at);
                $this->assertContains('ll_tools_wordset_page_category_search', $seen_actions);
            } finally {
                remove_filter('nonce_life', $custom_nonce_life, 10);
            }
        }
    }

    public function test_category_search_preserves_private_ttl_overrides_and_guest_dependency_lifetimes(): void
    {
        $seen_default = 0;
        $custom_ttl = static function (int $ttl) use (&$seen_default): int {
            $seen_default = $ttl;
            return 5 * MINUTE_IN_SECONDS;
        };
        add_filter('ll_tools_wordset_page_category_search_payload_cache_ttl', $custom_ttl);
        try {
            $created_at = time();
            $filtered_token = ll_tools_wordset_page_store_category_search_payload(['user_id' => 123]);
            $this->assertSame(DAY_IN_SECONDS, $seen_default);
            $filtered_key = ll_tools_wordset_page_category_search_payload_cache_key($filtered_token);
            $this->assertGreaterThanOrEqual($created_at + 5 * MINUTE_IN_SECONDS, (int) get_option('_transient_timeout_' . $filtered_key, 0));
            $this->assertLessThanOrEqual(time() + 5 * MINUTE_IN_SECONDS, (int) get_option('_transient_timeout_' . $filtered_key, 0));

            $explicit_token = ll_tools_wordset_page_store_category_search_payload(['user_id' => 123], 2 * MINUTE_IN_SECONDS);
            $explicit_key = ll_tools_wordset_page_category_search_payload_cache_key($explicit_token);
            $this->assertGreaterThanOrEqual($created_at + 2 * MINUTE_IN_SECONDS, (int) get_option('_transient_timeout_' . $explicit_key, 0));
            $this->assertLessThanOrEqual(time() + 2 * MINUTE_IN_SECONDS, (int) get_option('_transient_timeout_' . $explicit_key, 0));

            $guest_payload = ['user_id' => 0];
            $guest_token = ll_tools_wordset_page_build_category_search_token($guest_payload);
            $expected_guest_ttl = ll_tools_wordset_page_public_static_dependency_ttl(30 * MINUTE_IN_SECONDS, 'category_search');
            $guest_token = ll_tools_wordset_page_store_category_search_payload($guest_payload, 0, $guest_token);
            $guest_key = ll_tools_wordset_page_category_search_payload_cache_key($guest_token);
            $this->assertGreaterThanOrEqual($created_at + $expected_guest_ttl, (int) get_option('_transient_timeout_' . $guest_key, 0));
            $this->assertLessThanOrEqual(time() + $expected_guest_ttl, (int) get_option('_transient_timeout_' . $guest_key, 0));
        } finally {
            remove_filter('ll_tools_wordset_page_category_search_payload_cache_ttl', $custom_ttl);
        }
    }

    public function test_category_search_ajax_returns_diacritic_insensitive_word_matches(): void
    {
        $wordset = wp_insert_term('Ajax Search Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Ajax Search Category ' . wp_generate_password(4, false), 'word-category');
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);

        $word_id = $this->createSearchWord('Ajax Search Travel', 'cirûn otel', $wordset_id, [$category_id]);
        $this->assertWordHasTerm($word_id, 'wordset', $wordset_id);
        $this->assertWordHasTerm($word_id, 'word-category', $category_id);
        if (function_exists('ll_tools_bump_category_cache_epoch')) {
            ll_tools_bump_category_cache_epoch([$wordset_id]);
        }
        if (function_exists('ll_tools_bump_wordset_cache_epoch')) {
            ll_tools_bump_wordset_cache_epoch([$wordset_id]);
        }

        $index = ll_tools_get_wordset_page_category_search_index($wordset_id, [$category_id]);
        $this->assertArrayHasKey($category_id, $index);
        $this->assertStringContainsString('otel', (string) ($index[$category_id]['search_text'] ?? ''));
        $this->assertIsArray($index[$category_id]['words'] ?? null);
        $this->assertNotEmpty($index[$category_id]['words']);

        $token = ll_tools_wordset_page_store_category_search_payload([
            'wordset_id' => $wordset_id,
            'category_ids' => [$category_id],
            'user_id' => 0,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, 0),
        ]);
        $this->assertNotSame('', $token);

        $response = $this->postCategorySearchAjax([
            'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
            'token' => $token,
            'wordset_id' => $wordset_id,
            'query' => 'cirun',
        ]);

        $this->assertTrue((bool) ($response['success'] ?? false));
        $this->assertIsArray($response['data'] ?? null);
        $data = (array) $response['data'];
        $this->assertSame('cirun', (string) ($data['query'] ?? ''));
        $this->assertSame([$category_id], array_values(array_map('intval', (array) ($data['categoryIds'] ?? []))));
        $this->assertIsArray($data['wordMatches'] ?? null);
        $this->assertArrayHasKey((string) $category_id, $data['wordMatches']);
        $matches = (array) $data['wordMatches'][(string) $category_id];
        $this->assertNotEmpty($matches);
        $first_match = (array) $matches[0];
        $this->assertSame($word_id, (int) ($first_match['id'] ?? 0));
        $this->assertSame('translation', (string) ($first_match['match_field'] ?? ''));
        $this->assertGreaterThan(0, (int) ($first_match['match_rank'] ?? 0));
    }

    public function test_category_search_selects_the_base_word_before_older_phrases_in_the_bounded_candidate_window(): void
    {
        $wordset = wp_insert_term('Exact Base Search ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Exact Base Category ' . wp_generate_password(4, false), 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);

        // More older token matches than the four candidates fetched for one
        // preview ensure SQL must retain the exact field before PHP re-ranking.
        for ($index = 1; $index <= 6; $index++) {
            $this->createSearchWord('el phrase ' . $index, 'phrase translation', $wordset_id, [$category_id]);
        }
        $word_id = $this->createSearchWord('el', 'hand', $wordset_id, [$category_id]);
        $this->assertSame($word_id, wp_update_post(['ID' => $word_id, 'post_title' => 'ÉL']));

        $complete = false;
        $matches = ll_tools_wordset_page_get_category_search_matches($wordset_id, [$category_id], '  el  ', 1, $complete);

        $this->assertTrue($complete);
        $this->assertCount(1, $matches[$category_id] ?? []);
        $this->assertSame($word_id, (int) ($matches[$category_id][0]['id'] ?? 0));
        $this->assertSame(400, (int) ($matches[$category_id][0]['match_rank'] ?? 0));
        $this->assertSame('title', (string) ($matches[$category_id][0]['match_field'] ?? ''));
    }

    public function test_category_search_finds_bedirxan_x_only_for_source_gh_in_the_target_field(): void
    {
        $wordset = wp_insert_term('Alphabet Search ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Alphabet Category ' . wp_generate_password(6, false), 'word-category');
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_WORD_TITLE_LANGUAGE_ROLE_META_KEY, 'translation');
        $this->createSearchWord('Ağa', 'aga', $wordset_id, [$category_id]);
        $match = $this->createSearchWord('Other', 'ağa', $wordset_id, [$category_id]);
        $target_sets = static fn() => [$wordset_id];
        add_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        add_filter('ll_tools_zza_target_wordsets', $target_sets);
        try {
            $rows = ll_tools_wordset_page_get_category_search_matches($wordset_id, [$category_id], 'axa', 8, $complete);
            $this->assertTrue($complete);
            $this->assertSame([$match], array_column($rows[$category_id], 'id'));
            $this->assertSame('ağa', $rows[$category_id][0]['translation']);
            $this->assertSame(400, $rows[$category_id][0]['match_rank']);
        } finally {
            remove_filter('ll_tools_zza_target_wordsets', $target_sets);
            remove_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        }
    }

    public function test_category_search_selects_an_exact_translation_before_older_translation_phrases(): void
    {
        $wordset = wp_insert_term('Exact Translation Search ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Exact Translation Category ' . wp_generate_password(4, false), 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);

        for ($index = 1; $index <= 6; $index++) {
            $this->createSearchWord('older phrase ' . $index, 'el phrase ' . $index, $wordset_id, [$category_id]);
        }
        $word_id = $this->createSearchWord('hand', '  ÉL  ', $wordset_id, [$category_id]);

        $complete = false;
        $matches = ll_tools_wordset_page_get_category_search_matches($wordset_id, [$category_id], 'el', 1, $complete);

        $this->assertTrue($complete);
        $this->assertCount(1, $matches[$category_id] ?? []);
        $this->assertSame($word_id, (int) ($matches[$category_id][0]['id'] ?? 0));
        $this->assertSame(400, (int) ($matches[$category_id][0]['match_rank'] ?? 0));
        $this->assertSame('translation', (string) ($matches[$category_id][0]['match_field'] ?? ''));
    }

    public function test_category_search_selects_an_exact_multiword_field_before_longer_phrases(): void
    {
        $wordset = wp_insert_term('Exact Phrase Search ' . wp_generate_password(6, false), 'wordset');
        $category = wp_insert_term('Exact Phrase Category ' . wp_generate_password(4, false), 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);

        for ($index = 1; $index <= 6; $index++) {
            $this->createSearchWord('el ele phrase ' . $index, 'longer phrase', $wordset_id, [$category_id]);
        }
        $word_id = $this->createSearchWord('el ele', 'hand in hand', $wordset_id, [$category_id]);
        $this->assertSame($word_id, wp_update_post(['ID' => $word_id, 'post_title' => 'ÉL   ELE']));

        $complete = false;
        $matches = ll_tools_wordset_page_get_category_search_matches($wordset_id, [$category_id], '  el   ele  ', 1, $complete);

        $this->assertTrue($complete);
        $this->assertCount(1, $matches[$category_id] ?? []);
        $this->assertSame($word_id, (int) ($matches[$category_id][0]['id'] ?? 0));
        $this->assertSame(400, (int) ($matches[$category_id][0]['match_rank'] ?? 0));
        $this->assertSame('title', (string) ($matches[$category_id][0]['match_field'] ?? ''));
    }

    public function test_anonymous_category_search_cache_miss_reservation_is_atomic(): void
    {
        global $wpdb;

        wp_set_current_user(0);
        $original_remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.31';
        $token = 'search_' . str_repeat('a', 32);
        $now = 1700000100;
        $window = 5 * MINUTE_IN_SECONDS;
        $token_option = ll_tools_wordset_page_category_search_cache_miss_reservation_option('token', $token, $window, $now);
        $ip_option = ll_tools_wordset_page_category_search_cache_miss_reservation_option('ip', '203.0.113.31', $window, $now);
        $token_timeout_option = ll_tools_wordset_page_category_search_cache_miss_reservation_timeout_option($token_option);
        $ip_timeout_option = ll_tools_wordset_page_category_search_cache_miss_reservation_timeout_option($ip_option);
        delete_option($token_option);
        delete_option($ip_option);
        delete_option($token_timeout_option);
        delete_option($ip_timeout_option);

        $fixed_now = static function () use ($now): int {
            return $now;
        };
        $token_limit = static function (): int {
            return 1;
        };
        $ip_limit = static function (): int {
            return 10;
        };
        $reservation_updates = [];
        $capture = static function (string $query) use (&$reservation_updates): string {
            if (strpos($query, 'CAST(option_value AS UNSIGNED) < 1') !== false) {
                $reservation_updates[] = $query;
            }
            return $query;
        };

        add_filter('ll_tools_wordset_page_category_search_cache_miss_now', $fixed_now);
        add_filter('ll_tools_wordset_page_category_search_cache_miss_token_limit', $token_limit);
        add_filter('ll_tools_wordset_page_category_search_cache_miss_ip_limit', $ip_limit);
        add_filter('query', $capture);
        try {
            $this->assertTrue(ll_tools_wordset_page_reserve_category_search_cache_miss($token));
            $this->assertFalse(ll_tools_wordset_page_reserve_category_search_cache_miss($token));
            $this->assertTrue(ll_tools_wordset_page_category_search_cache_miss_limited($token));
            $this->assertSame(1, (int) get_option($token_option, 0));
            $this->assertSame(1, (int) get_option($ip_option, 0));
            $this->assertSame($now + $window, (int) get_option($token_timeout_option, 0));
            $this->assertSame($now + $window, (int) get_option($ip_timeout_option, 0));
            $this->assertNotEmpty($reservation_updates, 'The second request must use one conditional SQL increment instead of a transient get/set pair.');
            $this->assertStringContainsString($wpdb->options, $reservation_updates[0]);
        } finally {
            remove_filter('query', $capture);
            remove_filter('ll_tools_wordset_page_category_search_cache_miss_ip_limit', $ip_limit);
            remove_filter('ll_tools_wordset_page_category_search_cache_miss_token_limit', $token_limit);
            remove_filter('ll_tools_wordset_page_category_search_cache_miss_now', $fixed_now);
            delete_option($token_option);
            delete_option($ip_option);
            delete_option($token_timeout_option);
            delete_option($ip_timeout_option);
            if ($original_remote_addr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $original_remote_addr;
            }
        }
    }

    public function test_anonymous_category_search_build_lock_prevents_duplicate_scan_without_consuming_miss_budget(): void
    {
        wp_set_current_user(0);
        $original_remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.32';

        $wordset = wp_insert_term('Locked Search Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        $category = wp_insert_term('Locked Search Category ' . wp_generate_password(4, false), 'word-category');
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);
        $this->createSearchWord('Needle', 'Target', $wordset_id, [$category_id]);

        $payload = [
            'wordset_id' => $wordset_id,
            'category_ids' => [$category_id],
            'user_id' => 0,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, 0),
        ];
        $token = ll_tools_wordset_page_build_category_search_token($payload);
        $this->assertTrue(ll_tools_wordset_page_is_shared_category_search_token($token));
        $this->assertSame($token, ll_tools_wordset_page_store_category_search_payload($payload, 0, $token));
        $cache_args = [
            'token' => $token,
            'wordset_id' => $wordset_id,
            'query' => 'n',
        ];
        $cache_key = ll_tools_wordset_page_category_search_ajax_cache_key($cache_args);
        $lock_option = ll_tools_wordset_page_category_search_ajax_cache_lock_option($cache_args);
        ll_tools_wordset_page_delete_durable_cached_payload($cache_key);
        delete_option($lock_option);

        $now = 1700000400;
        $window = 5 * MINUTE_IN_SECONDS;
        $token_option = ll_tools_wordset_page_category_search_cache_miss_reservation_option('token', $token, $window, $now);
        $ip_option = ll_tools_wordset_page_category_search_cache_miss_reservation_option('ip', '203.0.113.32', $window, $now);
        $token_timeout_option = ll_tools_wordset_page_category_search_cache_miss_reservation_timeout_option($token_option);
        $ip_timeout_option = ll_tools_wordset_page_category_search_cache_miss_reservation_timeout_option($ip_option);
        delete_option($token_option);
        delete_option($ip_option);
        delete_option($token_timeout_option);
        delete_option($ip_timeout_option);

        $fixed_now = static function () use ($now): int {
            return $now;
        };
        $token_limit = static function (): int {
            return 1;
        };
        $ip_limit = static function (): int {
            return 10;
        };
        $no_wait = static function (): int {
            return 0;
        };
        $index_queries = [];
        $capture = static function (string $query) use (&$index_queries): string {
            if (strpos($query, 'wordset_taxonomy') !== false && strpos($query, 'posts.ID >') !== false) {
                $index_queries[] = $query;
            }
            return $query;
        };

        add_filter('ll_tools_wordset_page_category_search_cache_miss_now', $fixed_now);
        add_filter('ll_tools_wordset_page_category_search_cache_miss_token_limit', $token_limit);
        add_filter('ll_tools_wordset_page_category_search_cache_miss_ip_limit', $ip_limit);
        add_filter('ll_tools_wordset_page_category_search_ajax_cache_build_wait_ms', $no_wait);
        add_filter('query', $capture);
        try {
            $this->assertTrue(ll_tools_wordset_page_acquire_category_search_ajax_cache_lock($cache_args, 30));
            $locked_response = $this->postCategorySearchAjax([
                'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
                'token' => $token,
                'wordset_id' => $wordset_id,
                'query' => 'n',
            ]);
            $this->assertFalse((bool) ($locked_response['success'] ?? true));
            $this->assertTrue((bool) (($locked_response['data'] ?? [])['retry'] ?? false));
            $this->assertSame([], $index_queries);
            $this->assertFalse(get_option($token_option, false), 'A lock loser must not consume the expensive-work budget.');
            $this->assertNotFalse(get_option($lock_option, false), 'A lock loser must not release another request\'s lock.');

            ll_tools_wordset_page_release_category_search_ajax_cache_lock($cache_args);
            $miss_response = $this->postCategorySearchAjax([
                'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
                'token' => $token,
                'wordset_id' => $wordset_id,
                'query' => 'n',
            ]);
            $this->assertTrue((bool) ($miss_response['success'] ?? false));
            $this->assertSame('n', (string) (($miss_response['data'] ?? [])['query'] ?? ''), 'One-character category search remains supported.');
            $this->assertSame([$category_id], array_values(array_map('intval', (array) (($miss_response['data'] ?? [])['categoryIds'] ?? []))));
            $this->assertCount(1, $index_queries);
            $this->assertSame(1, (int) get_option($token_option, 0));
            $this->assertFalse(get_option($lock_option, false));

            $hit_response = $this->postCategorySearchAjax([
                'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
                'token' => $token,
                'wordset_id' => $wordset_id,
                'query' => 'n',
            ]);
            $this->assertTrue((bool) ($hit_response['success'] ?? false));
            $this->assertSame(1, (int) get_option($token_option, 0), 'A cache hit must not reserve additional miss work.');
            $this->assertCount(1, $index_queries);
        } finally {
            remove_filter('query', $capture);
            remove_filter('ll_tools_wordset_page_category_search_ajax_cache_build_wait_ms', $no_wait);
            remove_filter('ll_tools_wordset_page_category_search_cache_miss_ip_limit', $ip_limit);
            remove_filter('ll_tools_wordset_page_category_search_cache_miss_token_limit', $token_limit);
            remove_filter('ll_tools_wordset_page_category_search_cache_miss_now', $fixed_now);
            ll_tools_wordset_page_release_category_search_ajax_cache_lock($cache_args);
            ll_tools_wordset_page_delete_durable_cached_payload($cache_key);
            delete_option($token_option);
            delete_option($ip_option);
            delete_option($token_timeout_option);
            delete_option($ip_timeout_option);
            if ($original_remote_addr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $original_remote_addr;
            }
        }
    }

    public function test_staff_category_search_includes_only_pending_recording_text_transcriptions(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset = wp_insert_term('Pending Transcription Search ' . $admin_id, 'wordset');
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        $category = wp_insert_term('Pending Transcription Category ' . $wordset_id, 'word-category');
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];
        $this->setCategoryOwner($category_id, $wordset_id);

        $word_id = $this->createSearchWord('Unrelated Visible Word', 'Unrelated translation', $wordset_id, [$category_id]);
        // Numeric identities cannot accidentally match the short transcription probes.
        $this->assertSame($word_id, wp_update_post(['ID' => $word_id, 'post_title' => 'Unrelated Visible Word ' . $word_id]));
        $recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Pending transcription recording',
        ]);
        update_post_meta($recording_id, 'recording_text', 'remembered pending needle xyz');
        update_post_meta($recording_id, 'll_auto_transcription_review_fields', ['recording_text' => true]);

        $token = ll_tools_wordset_page_store_category_search_payload([
            'wordset_id' => $wordset_id,
            'category_ids' => [$category_id],
            'user_id' => $admin_id,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, $admin_id),
        ]);
        $transcription_queries = [];
        $capture_query = static function (string $sql) use (&$transcription_queries): string {
            if (strpos($sql, 'recording_text.meta_value') !== false) {
                $transcription_queries[] = $sql;
            }
            return $sql;
        };
        add_filter('query', $capture_query);
        try {
            $response = $this->postCategorySearchAjax([
                'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
                'token' => $token,
                'wordset_id' => $wordset_id,
                'query' => 'xyz',
            ]);
        } finally {
            remove_filter('query', $capture_query);
        }

        $this->assertTrue((bool) ($response['success'] ?? false));
        $word_matches = (array) (($response['data'] ?? [])['wordMatches'] ?? []);
        $matches = (array) ($word_matches[$category_id] ?? $word_matches[(string) $category_id] ?? []);
        $this->assertNotEmpty($matches);
        $this->assertSame($word_id, (int) ($matches[0]['id'] ?? 0));
        $this->assertSame('recording_text', (string) ($matches[0]['match_field'] ?? ''));
        $this->assertArrayNotHasKey('matched_transcription', (array) $matches[0]);
        $this->assertNotEmpty($transcription_queries);
        $this->assertStringContainsString('SELECT DISTINCT', $transcription_queries[0]);
        $this->assertStringContainsString('FROM ' . $GLOBALS['wpdb']->posts . ' AS audio', $transcription_queries[0]);
        $this->assertStringContainsString('WHERE audio.ID IN (', $transcription_queries[0]);
        $this->assertStringNotContainsString('STRAIGHT_JOIN', $transcription_queries[0]);

        $short_query_sql = [];
        $capture_short_query = static function (string $sql) use (&$short_query_sql): string {
            if (strpos($sql, 'recording_text.meta_value') !== false) {
                $short_query_sql[] = $sql;
            }
            return $sql;
        };
        add_filter('query', $capture_short_query);
        try {
            $short_response = $this->postCategorySearchAjax([
                'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
                'token' => $token,
                'wordset_id' => $wordset_id,
                'query' => 'xy',
            ]);
            $short_word_response = $this->postCategorySearchAjax([
                'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
                'token' => $token,
                'wordset_id' => $wordset_id,
                'query' => 'un',
            ]);
        } finally {
            remove_filter('query', $capture_short_query);
        }
        $this->assertSame([], $short_query_sql);
        $this->assertTrue((bool) ($short_response['success'] ?? false));
        $this->assertSame([], (array) (($short_response['data'] ?? [])['categoryIds'] ?? []));
        $this->assertTrue((bool) ($short_word_response['success'] ?? false));
        $this->assertSame([$category_id], (array) (($short_word_response['data'] ?? [])['categoryIds'] ?? []));
        $short_word_matches = (array) (($short_word_response['data'] ?? [])['wordMatches'] ?? []);
        $short_matches = (array) ($short_word_matches[$category_id] ?? $short_word_matches[(string) $category_id] ?? []);
        $this->assertSame($word_id, (int) ($short_matches[0]['id'] ?? 0));
        $this->assertNotSame('recording_text', (string) ($short_matches[0]['match_field'] ?? ''));

        update_post_meta($recording_id, 'll_auto_transcription_review_fields', ['recording_ipa' => true]);
        $reviewed_response = $this->postCategorySearchAjax([
            'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
            'token' => $token,
            'wordset_id' => $wordset_id,
            'query' => 'xyz',
        ]);
        $this->assertSame([], (array) (($reviewed_response['data'] ?? [])['categoryIds'] ?? []));

        update_post_meta($recording_id, 'll_auto_transcription_review_fields', ['recording_text' => true]);
        wp_set_current_user(0);
        $public_token = ll_tools_wordset_page_store_category_search_payload([
            'wordset_id' => $wordset_id,
            'category_ids' => [$category_id],
            'user_id' => 0,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, 0),
        ]);
        $public_response = $this->postCategorySearchAjax([
            'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
            'token' => $public_token,
            'wordset_id' => $wordset_id,
            'query' => 'xyz',
        ]);
        $this->assertSame([], (array) (($public_response['data'] ?? [])['categoryIds'] ?? []));
    }

    public function test_uncategorized_virtual_category_uses_bounded_preview_and_ajax_search(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset = wp_insert_term('Uncategorized Search Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $needle_word_id = 0;
        for ($index = 1; $index <= 6; $index++) {
            $title = sprintf('Bounded Orphan %02d', $index);
            $translation = sprintf('Bounded Translation %02d', $index);
            if ($index === 6) {
                $title .= ' Needle';
                $translation .= ' Hidden Needle';
            }
            $word_id = $this->createSearchWord($title, $translation, $wordset_id, []);
            if ($index === 6) {
                $needle_word_id = $word_id;
            }
        }
        $this->assertGreaterThan(0, $needle_word_id);

        $virtual_category_id = ll_tools_wordset_page_uncategorized_virtual_category_id();
        $categories = ll_tools_get_wordset_page_categories($wordset_id, 2);
        $virtual_category = null;
        foreach ($categories as $category) {
            if (is_array($category) && (int) ($category['id'] ?? 0) === $virtual_category_id) {
                $virtual_category = $category;
                break;
            }
        }

        $this->assertIsArray($virtual_category);
        $this->assertSame(6, (int) ($virtual_category['count'] ?? 0));
        $this->assertSame(6, (int) ($virtual_category['content_count'] ?? 0));
        $this->assertIsArray($virtual_category['preview'] ?? null);
        $this->assertCount(4, (array) ($virtual_category['preview'] ?? []));
        $search_text = (string) ($virtual_category['search_text'] ?? '');
        $this->assertStringContainsString('Uncategorized', $search_text);
        $this->assertStringNotContainsString('Needle', $search_text);

        $token = ll_tools_wordset_page_store_category_search_payload([
            'wordset_id' => $wordset_id,
            'category_ids' => [$virtual_category_id],
            'user_id' => $admin_id,
            'access_signature' => ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, $admin_id),
        ]);
        $this->assertNotSame('', $token);

        $response = $this->postCategorySearchAjax([
            'nonce' => wp_create_nonce('ll_tools_wordset_page_category_search'),
            'token' => $token,
            'wordset_id' => $wordset_id,
            'query' => 'needle',
        ]);

        $this->assertTrue((bool) ($response['success'] ?? false));
        $this->assertIsArray($response['data'] ?? null);
        $data = (array) $response['data'];
        $this->assertContains($virtual_category_id, array_values(array_map('intval', (array) ($data['categoryIds'] ?? []))));
        $word_matches = (array) ($data['wordMatches'] ?? []);
        $virtual_matches = $word_matches[$virtual_category_id] ?? $word_matches[(string) $virtual_category_id] ?? [];
        $this->assertNotEmpty($virtual_matches);
        $first_match = (array) $virtual_matches[0];
        $this->assertSame($needle_word_id, (int) ($first_match['id'] ?? 0));
    }

    /**
     * @param int[] $category_ids
     */
    private function createSearchWord(string $title, string $translation, int $wordset_id, array $category_ids): int
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title . ' ' . wp_generate_password(4, false),
        ]);
        $wordset_result = wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
        $category_result = wp_set_object_terms($word_id, array_values(array_map('intval', $category_ids)), 'word-category', false);
        $this->assertFalse(is_wp_error($wordset_result));
        $this->assertFalse(is_wp_error($category_result));
        update_post_meta($word_id, 'word_translation', $translation);

        return (int) $word_id;
    }

    private function setCategoryOwner(int $category_id, int $wordset_id): void
    {
        $owner_meta_key = defined('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY') ? LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY : 'll_wordset_owner_id';
        update_term_meta($category_id, $owner_meta_key, (string) $wordset_id);
    }

    /**
     * @param int[] $category_ids
     */
    private function createSearchWordWithAudio(string $title, string $translation, int $wordset_id, array $category_ids, string $audio_file_name): int
    {
        $word_id = $this->createSearchWord($title, $translation, $wordset_id, $category_ids);
        $audio_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Audio ' . $title,
        ]);
        update_post_meta($audio_id, 'audio_file_path', '/wp-content/uploads/' . $audio_file_name);

        return $word_id;
    }

    private function createVocabLesson(int $wordset_id, int $category_id): int
    {
        $effective_category_id = function_exists('ll_tools_get_effective_category_id_for_wordset')
            ? (int) ll_tools_get_effective_category_id_for_wordset($category_id, $wordset_id, true)
            : $category_id;

        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => 'Deferred Search Lesson ' . wp_generate_password(4, false),
        ]);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, (string) $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, (string) $effective_category_id);

        return (int) $lesson_id;
    }

    private function assertWordHasTerm(int $word_id, string $taxonomy, int $term_id): void
    {
        global $wpdb;

        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(1)
             FROM {$wpdb->term_relationships} AS relationships
             INNER JOIN {$wpdb->term_taxonomy} AS taxonomy
                ON taxonomy.term_taxonomy_id = relationships.term_taxonomy_id
                AND taxonomy.taxonomy = %s
                AND taxonomy.term_id = %d
             WHERE relationships.object_id = %d",
            $taxonomy,
            $term_id,
            $word_id
        ));

        $this->assertSame(1, $count);
    }

    /**
     * @return array<string,mixed>
     */
    private function extractLocalizedConfig(string $localized): array
    {
        preg_match('/var llWordsetPageData = (\{.*?\});/s', $localized, $matches);
        $this->assertArrayHasKey(1, $matches);

        $decoded = json_decode($matches[1], true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    /**
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    private function postCategorySearchAjax(array $post): array
    {
        $original_post = $_POST;
        $original_request = $_REQUEST;
        $_POST = $post;
        $_REQUEST = $_POST;

        try {
            return $this->runJsonEndpoint(static function (): void {
                ll_tools_wordset_page_handle_category_search_ajax();
            });
        } finally {
            $_POST = $original_post;
            $_REQUEST = $original_request;
        }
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
