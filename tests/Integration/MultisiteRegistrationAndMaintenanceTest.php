<?php
declare(strict_types=1);

final class MultisiteRegistrationAndMaintenanceTest extends LL_Tools_TestCase
{
    private static int $taxonomySite = 0;

    public static function wpSetUpBeforeClass($factory): void
    {
        if (is_multisite()) {
            // MySQL cannot self-join the temporary relationship tables that
            // WordPress creates for sites built inside a test transaction.
            $site = $factory->blog->create();
            self::assertNotInstanceOf(WP_Error::class, $site);
            self::$taxonomySite = (int) $site;
        }
    }

    public static function wpTearDownAfterClass(): void
    {
        if (self::$taxonomySite > 0) {
            self::assertNotInstanceOf(WP_Error::class, wp_delete_site(self::$taxonomySite));
            self::$taxonomySite = 0;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_multisite()) {
            $this->markTestSkipped('Run with tests/phpunit.multisite.xml.dist.');
        }

        $this->assertTrue(ll_tools_install_user_progress_schema());
        $this->assertTrue(ll_tools_install_offline_app_session_schema());
        $this->assertTrue(ll_tools_install_lms_assignment_schema());
        $this->assertTrue(ll_tools_install_grade_delivery_schema());
        $this->assertTrue(ll_tools_install_google_classroom_schema());
    }

    public function test_registration_sync_preserves_the_network_site_registration_state(): void
    {
        $original_registration = get_site_option('registration', null);
        $cases = [
            ['current' => 'none', 'enabled' => 1, 'expected' => 'user', 'available' => true],
            ['current' => 'user', 'enabled' => 1, 'expected' => 'user', 'available' => true],
            ['current' => 'blog', 'enabled' => 1, 'expected' => 'all', 'available' => true],
            ['current' => 'all', 'enabled' => 1, 'expected' => 'all', 'available' => true],
            ['current' => 'none', 'enabled' => 0, 'expected' => 'none', 'available' => false],
            ['current' => 'user', 'enabled' => 0, 'expected' => 'none', 'available' => false],
            ['current' => 'blog', 'enabled' => 0, 'expected' => 'blog', 'available' => false],
            ['current' => 'all', 'enabled' => 0, 'expected' => 'blog', 'available' => false],
        ];

        try {
            foreach ($cases as $case) {
                update_site_option('registration', $case['current']);

                ll_tools_sync_wordpress_registration_setting($case['enabled']);

                $this->assertSame($case['expected'], get_site_option('registration'));
                $this->assertSame($case['available'], ll_tools_is_wordpress_user_registration_enabled());
            }
        } finally {
            if ($original_registration === null) {
                delete_site_option('registration');
            } else {
                update_site_option('registration', $original_registration);
            }
        }
    }

    public function test_learner_option_updates_use_the_shared_network_synchronizer(): void
    {
        $original_registration = get_site_option('registration', null);
        $original_learner_setting = get_option('ll_allow_learner_self_registration', null);

        try {
            delete_option('ll_allow_learner_self_registration');
            update_site_option('registration', 'blog');

            update_option('ll_allow_learner_self_registration', '1');
            $this->assertSame(1, get_option('ll_allow_learner_self_registration'));
            $this->assertSame('all', get_site_option('registration'));

            update_option('ll_allow_learner_self_registration', '0');
            $this->assertSame(0, get_option('ll_allow_learner_self_registration'));
            $this->assertSame('blog', get_site_option('registration'));
        } finally {
            if ($original_learner_setting === null) {
                delete_option('ll_allow_learner_self_registration');
            } else {
                update_option('ll_allow_learner_self_registration', $original_learner_setting);
            }

            if ($original_registration === null) {
                delete_site_option('registration');
            } else {
                update_site_option('registration', $original_registration);
            }
        }
    }

    public function test_network_media_cache_schedule_and_cleanup_visit_each_site_and_restore_context(): void
    {
        $original_blog_id = get_current_blog_id();
        $second_blog_id = (int) self::factory()->blog->create();
        $site_ids = [$original_blog_id, $second_blog_id];

        try {
            foreach ($site_ids as $site_id) {
                switch_to_blog($site_id);
                wp_clear_scheduled_hook(LL_TOOLS_MEDIA_PROXY_CACHE_MAINTENANCE_HOOK);
                wp_clear_scheduled_hook(LL_TOOLS_MEDIA_PROXY_CACHE_MAINTENANCE_CONTINUATION_HOOK);
                delete_option(LL_TOOLS_MEDIA_PROXY_CACHE_MAINTENANCE_CURSOR_OPTION);
                restore_current_blog();
            }

            ll_tools_schedule_media_proxy_cache_maintenance(true);
            $this->assertSame($original_blog_id, get_current_blog_id());

            foreach ($site_ids as $site_id) {
                switch_to_blog($site_id);
                $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_MEDIA_PROXY_CACHE_MAINTENANCE_HOOK));
                wp_schedule_single_event(
                    time() + MINUTE_IN_SECONDS,
                    LL_TOOLS_MEDIA_PROXY_CACHE_MAINTENANCE_CONTINUATION_HOOK
                );
                update_option(LL_TOOLS_MEDIA_PROXY_CACHE_MAINTENANCE_CURSOR_OPTION, ['offset' => 7], false);
                restore_current_blog();
            }

            ll_tools_clear_media_proxy_cache_maintenance_schedule(true);
            $this->assertSame($original_blog_id, get_current_blog_id());

            foreach ($site_ids as $site_id) {
                switch_to_blog($site_id);
                $this->assertFalse(wp_next_scheduled(LL_TOOLS_MEDIA_PROXY_CACHE_MAINTENANCE_HOOK));
                $this->assertFalse(wp_next_scheduled(LL_TOOLS_MEDIA_PROXY_CACHE_MAINTENANCE_CONTINUATION_HOOK));
                $this->assertFalse(get_option(LL_TOOLS_MEDIA_PROXY_CACHE_MAINTENANCE_CURSOR_OPTION, false));
                restore_current_blog();
            }
        } finally {
            while (ms_is_switched()) {
                restore_current_blog();
            }
            ll_tools_clear_media_proxy_cache_maintenance_schedule(true);
        }
    }

    public function test_switching_sites_isolates_word_preview_lookups_and_overlapping_rebuild_leases(): void
    {
        global $wpdb;
        $other = (int) self::factory()->blog->create();
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        // This lookup reads the posts table directly. Set the fixture's stored status
        // independently of a wordset's publication and audio requirements.
        $this->assertSame(1, $wpdb->update($wpdb->posts, ['post_status' => 'publish'], ['ID' => $word]));
        $this->assertTrue(ll_tools_wordset_page_word_is_public_for_lesson_preview($word, false));
        $key = 'overlapping-site-lease';
        $this->assertTrue(ll_tools_wordset_page_acquire_cache_rebuild_lock($key));
        try {
            switch_to_blog($other);
            try {
                $this->assertSame($word, wp_insert_post([
                    'import_id' => $word,
                    'post_title' => 'Private word',
                    'post_type' => 'words',
                    'post_status' => 'private',
                ]));
                $this->assertFalse(ll_tools_wordset_page_word_is_public_for_lesson_preview($word, false));
                $this->assertFalse(ll_tools_wordset_page_renew_cache_rebuild_lock($key));
                $this->assertTrue(ll_tools_wordset_page_acquire_cache_rebuild_lock($key));
                ll_tools_wordset_page_release_cache_rebuild_lock($key);
            } finally {
                restore_current_blog();
            }
            $this->assertTrue(ll_tools_wordset_page_word_is_public_for_lesson_preview($word, false));
            $this->assertTrue(ll_tools_wordset_page_renew_cache_rebuild_lock($key));
        } finally {
            ll_tools_wordset_page_release_cache_rebuild_lock($key);
        }
    }

    public static function inventoryDeactivationScopes(): array
    {
        return ['site' => [false], 'network' => [true]];
    }

    public function test_taxonomy_and_media_lookups_follow_the_current_blog(): void
    {
        global $wpdb;
        $other = self::$taxonomySite;
        $this->assertGreaterThan(0, $other);
        $this->assertNotSame(get_current_blog_id(), $other);
        $wordset = (int) self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Main site QA wordset']);
        $category = (int) self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Main site QA category']);
        update_term_meta($category, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, (string) $wordset);
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        $this->assertNotWPError(wp_set_object_terms($word, [$wordset], 'wordset'));
        $this->assertNotWPError(wp_set_object_terms($word, [$category], 'word-category'));
        $this->assertSame([$category], wp_get_object_terms($word, 'word-category', ['fields' => 'ids']));
        $path = '/wp-content/uploads/qa-site-recording.mp3';
        $this->assertContains($wordset, ll_tools_get_visible_vocab_term_ids_for_request('wordset'));
        $this->assertContains($category, ll_tools_get_word_category_ids_for_wordset_posts($wordset, ['words'], ['draft']));
        $url = ll_tools_resolve_audio_file_url($path);
        $this->assertSame(site_url($path), $url);
        switch_to_blog($other);
        try {
            $this->assertNotContains($wordset, ll_tools_get_visible_vocab_term_ids_for_request('wordset'));
            $this->assertSame([], ll_tools_get_word_category_ids_for_wordset_posts($wordset, ['words'], ['draft']));
            $this->assertSame('', $wpdb->last_error, 'A failed membership query cannot prove the other site is empty.');
            $this->assertNotSame($url, site_url($path));
            $this->assertSame(site_url($path), ll_tools_resolve_audio_file_url($path));
        } finally {
            restore_current_blog();
        }
        $this->assertContains($wordset, ll_tools_get_visible_vocab_term_ids_for_request('wordset'));
        $this->assertSame($url, ll_tools_resolve_audio_file_url($path));
    }

    public function test_recorder_queue_invalidates_each_modified_site_and_restores_the_calling_site(): void
    {
        $original = get_current_blog_id();
        $other = (int) self::factory()->blog->create();
        $option = ll_tools_wordset_page_get_recorder_queue_epoch_option_name('content');
        unset($GLOBALS['ll_tools_wordset_page_recorder_queue_epoch_states']['content']);
        $dirty = [];
        foreach ([$original, $other] as $id) {
            switch_to_blog($id);
            try {
                update_option($option, 'before');
                ll_tools_wordset_page_mark_recorder_queue_content_dirty();
                $dirty[$id] = get_option($option);
                $this->assertNotSame('before', $dirty[$id]);
                ll_tools_wordset_page_mark_recorder_queue_content_dirty();
                $this->assertSame($dirty[$id], get_option($option));
            } finally {
                restore_current_blog();
            }
        }
        ll_tools_wordset_page_finalize_recorder_queue_content_epoch();
        $this->assertSame($original, get_current_blog_id());
        foreach ([$original, $other] as $id) {
            $this->assertNotSame($dirty[$id], get_blog_option($id, $option));
        }
    }

    public function test_health_reports_and_option_epochs_follow_the_active_blog(): void
    {
        $first = get_current_blog_id();
        $other = (int) self::factory()->blog->create();
        $name = 'll_tools_qa_blog_epoch';
        $report = LL_TOOLS_WORDSET_ISOLATION_HEALTH_REPORT_TRANSIENT;
        try {
            update_option($name, 7);
            set_transient($report, ['site' => $first]);
            $this->assertSame(7, ll_tools_read_option_epoch($name));
            $this->assertSame(['site' => $first], ll_tools_get_wordset_isolation_health_report());
            switch_to_blog($other);
            try {
                update_option($name, 20);
                set_transient($report, ['site' => $other]);
                $this->assertSame(20, ll_tools_read_option_epoch($name));
                $this->assertSame(['site' => $other], ll_tools_get_wordset_isolation_health_report());
            } finally {
                delete_option($name);
                delete_transient($report);
                restore_current_blog();
            }
            $this->assertSame(7, ll_tools_read_option_epoch($name));
            $this->assertSame(['site' => $first], ll_tools_get_wordset_isolation_health_report());
        } finally {
            delete_option($name);
            delete_transient($report);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('inventoryDeactivationScopes')]
    public function test_registered_deactivation_clears_inventory_jobs_in_its_site_scope_and_retains_snapshots(bool $network_wide): void
    {
        $original_blog_id = get_current_blog_id();
        $second_blog_id = (int) self::factory()->blog->create();
        $other_network_id = self::factory()->network->create();
        $this->assertIsInt($other_network_id);
        $other_network_blog_id = self::factory()->blog->create(['network_id' => $other_network_id]);
        $this->assertIsInt($other_network_blog_id);
        $site_ids = [$original_blog_id, $second_blog_id, $other_network_blog_id];
        $hooks = [LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, LL_TOOLS_IPA_INVENTORY_HOOK, LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK];
        $args = [[81001], [81002]];
        $unrelated_hook = 'll_tools_inventory_deactivation_unrelated_test';
        $options = [ll_tools_admin_quiz_count_option(81001), ll_tools_ipa_inventory_option(81001), ll_tools_webp_optimizer_summary_option(81001)];
        $snapshot = ['snapshot' => ['sentinel' => true]];
        $capabilities = [];

        try {
            foreach ($site_ids as $site_id) {
                switch_to_blog($site_id);
                try {
                    $role = get_role('administrator');
                    $capabilities[$site_id] = $role && $role->has_cap('view_ll_tools');
                    foreach ($options as $option) { update_option($option, $snapshot, false); }
                    foreach ($hooks as $hook) {
                        foreach ($args as $event_args) {
                            $this->assertTrue(wp_schedule_single_event(time() + MINUTE_IN_SECONDS, $hook, $event_args));
                        }
                    }
                    $this->assertTrue(wp_schedule_single_event(time() + MINUTE_IN_SECONDS, $unrelated_hook));
                } finally {
                    restore_current_blog();
                }
            }

            // The real registered callback receives WordPress's network flag,
            // including when invoked from an already switched site context.
            switch_to_blog($second_blog_id);
            try {
                $stack_before = $GLOBALS['_wp_switched_stack'];
                do_action('deactivate_' . plugin_basename(LL_TOOLS_MAIN_FILE), $network_wide);
                $this->assertSame($second_blog_id, get_current_blog_id());
                $this->assertSame($stack_before, $GLOBALS['_wp_switched_stack']);
            } finally {
                restore_current_blog();
            }

            foreach ($site_ids as $site_id) {
                switch_to_blog($site_id);
                try {
                    foreach ($hooks as $hook) {
                        foreach ($args as $event_args) {
                            $scheduled = wp_next_scheduled($hook, $event_args);
                            if (($network_wide && $site_id !== $other_network_blog_id) || $site_id === $second_blog_id) {
                                $this->assertFalse($scheduled);
                            } else {
                                $this->assertNotFalse($scheduled);
                            }
                        }
                    }
                    foreach ($options as $option) { $this->assertSame($snapshot, get_option($option)); }
                    $this->assertNotFalse(wp_next_scheduled($unrelated_hook));
                } finally {
                    restore_current_blog();
                }
            }
            $this->assertSame($original_blog_id, get_current_blog_id());
        } finally {
            foreach ($site_ids as $site_id) {
                switch_to_blog($site_id);
                try {
                    foreach (array_merge($hooks, [$unrelated_hook]) as $hook) { wp_unschedule_hook($hook); }
                    foreach ($options as $option) { delete_option($option); }
                    if (!empty($capabilities[$site_id])) { get_role('administrator')->add_cap('view_ll_tools'); }
                } finally {
                    restore_current_blog();
                }
            }
        }
    }

    public function test_network_user_deletion_fences_and_erases_lms_rows_on_every_site(): void
    {
        global $wpdb;

        if (!function_exists('wpmu_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/ms.php';
        }
        $originalBlogId = get_current_blog_id();
        $secondBlogId = (int) self::factory()->blog->create();
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        // Core test installations may reuse an ID while LL custom tables
        // survive. Prepare this fixture's empty local surfaces before adding
        // the LMS rows whose per-site deletion this regression verifies.
        $this->assertIsArray(ll_tools_privacy_delete_user_personal_data_verified($userId));
        add_user_to_blog($originalBlogId, $userId, 'subscriber');
        add_user_to_blog($secondBlogId, $userId, 'subscriber');
        $siteIds = [$originalBlogId, $secondBlogId];
        $allowedLmsTables = [];
        $temporaryLmsTables = [];
        $localProbeTables = [];
        $temporaryStatusShim = static function (string $query) use (&$allowedLmsTables, &$temporaryLmsTables, &$localProbeTables): string {
            $trimmed = trim($query);
            if (
                preg_match('/^CREATE TEMPORARY TABLE\s+`?([A-Za-z0-9_]+)`?/i', $trimmed, $matches) === 1
                && isset($allowedLmsTables[$matches[1]])
                && preg_match('/\bENGINE\s*=\s*InnoDB\b/i', $trimmed) === 1
            ) {
                $temporaryLmsTables[$matches[1]] = true;
                return $query;
            }
            if (preg_match('/^SHOW TABLE STATUS\b/i', $trimmed) === 1) {
                $normalized = str_replace(['\\\\_', '\\_'], '_', $trimmed);
                foreach (array_keys($temporaryLmsTables) as $tableName) {
                    if (str_contains($normalized, "'{$tableName}'")) {
                        return "SELECT '{$tableName}' AS Name, 'InnoDB' AS Engine";
                    }
                }
            }
            if (preg_match('/^SHOW TABLES LIKE\b/i', $trimmed) === 1) {
                $normalized = str_replace(['\\\\_', '\\_'], '_', $trimmed);
                foreach (array_keys($temporaryLmsTables) as $tableName) {
                    if (isset($localProbeTables[$tableName]) && str_contains($normalized, "'{$tableName}'")) {
                        return "SELECT '{$tableName}'";
                    }
                }
            }
            return $query;
        };
        // Runs after WP_UnitTestCase's CREATE->CREATE TEMPORARY rewrite. Only
        // exact plugin tables whose real DDL declares InnoDB receive a
        // synthetic status row; real column/index reads still inspect MySQL.
        add_filter('query', $temporaryStatusShim, 20);

        try {
            foreach ($siteIds as $siteId) {
                switch_to_blog($siteId);
                $localProbeTables += array_fill_keys(array_merge(
                    array_values(ll_tools_user_progress_table_names()),
                    [ll_tools_offline_app_session_table()]
                ), true);
                $siteTables = array_merge(
                    array_values(ll_tools_lms_assignment_table_names()),
                    array_values(ll_tools_grade_delivery_table_names()),
                    array_values(ll_tools_google_classroom_table_names()),
                    array_values(ll_tools_user_progress_table_names()),
                    [ll_tools_offline_app_session_table()]
                );
                $allowedLmsTables = array_fill_keys($siteTables, true);
                $this->assertTrue(
                    ll_tools_install_lms_assignment_schema(),
                    'Temporary LMS tables seen: ' . wp_json_encode(array_keys($temporaryLmsTables))
                        . '; DB error: ' . (string) $wpdb->last_error
                );
                $this->assertTrue(ll_tools_install_grade_delivery_schema());
                $this->assertTrue(ll_tools_install_google_classroom_schema());
                $this->assertTrue(ll_tools_install_user_progress_schema());
                $this->assertTrue(ll_tools_install_offline_app_session_schema());
                $now = gmdate('Y-m-d H:i:s');
                $assignments = ll_tools_lms_assignment_table_names();
                $deliveries = ll_tools_grade_delivery_table_names();
                $google = ll_tools_google_classroom_table_names();
                $this->assertSame(1, $wpdb->insert($assignments['grades'], [
                    'assignment_id' => 700000 + $siteId,
                    'revision_id' => 710000 + $siteId,
                    'user_id' => $userId,
                    'selected_attempt_id' => 720000 + $siteId,
                    'grade_revision' => 1,
                    'score_given' => 1,
                    'score_maximum' => 1,
                    'points_given' => '1.0000',
                    'points_maximum' => '1.0000',
                    'grade_policy' => 'latest',
                    'updated_at' => $now,
                ]));
                $this->assertSame(1, $wpdb->insert($deliveries['identities'], [
                    'adapter' => 'multisite_test',
                    'connection_key_hash' => hash('sha256', 'connection-' . $siteId),
                    'subject_key_hash' => hash('sha256', 'subject-' . $siteId),
                    'learner_user_id' => $userId,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
                $this->assertSame(1, $wpdb->insert($google['connections'], [
                    'teacher_user_id' => $userId,
                    'google_sub_hash' => hash('sha256', 'sub-' . $siteId),
                    'credential_envelope' => 'multisite-test-envelope',
                    'scopes_json' => '[]',
                    'status' => 'connected',
                    'token_version' => 1,
                    'connected_at' => $now,
                    'updated_at' => $now,
                    'disconnected_at' => null,
                ]));
                restore_current_blog();
            }

            $this->assertTrue(wpmu_delete_user($userId));
            $this->assertFalse(get_userdata($userId));

            foreach ($siteIds as $siteId) {
                switch_to_blog($siteId);
                // The hook may finish a small site synchronously; calling the
                // consumer again is intentionally a no-op once dequeued.
                $pendingCleanup = ll_tools_privacy_deleted_user_lms_cleanup_row($userId);
                if (is_array($pendingCleanup) && !empty($pendingCleanup['exists'])
                    && is_array($pendingCleanup['value'])
                    && (int) ($pendingCleanup['value']['next_attempt_at'] ?? 0) > time()) {
                    // The network boundary marks only its current site. A
                    // secondary site's native continuation follows its own
                    // persisted deadline after the global account is gone.
                    $this->assertEarlyRetryRemainsFencedThenMakeDue($userId);
                }
                ll_tools_privacy_cleanup_deleted_user_lms_data($userId);
                $assignments = ll_tools_lms_assignment_table_names();
                $deliveries = ll_tools_grade_delivery_table_names();
                $google = ll_tools_google_classroom_table_names();
                $this->assertSame('0', (string) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$assignments['grades']} WHERE user_id = %d",
                    $userId
                )));
                $this->assertSame('0', (string) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$deliveries['identities']} WHERE learner_user_id = %d",
                    $userId
                )));
                $this->assertSame('0', (string) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$google['connections']} WHERE teacher_user_id = %d",
                    $userId
                )));
                $this->assertFalse(ll_tools_privacy_user_lms_deletion_is_pending($userId));
                restore_current_blog();
            }
        } finally {
            while (ms_is_switched()) {
                restore_current_blog();
            }
            foreach ($siteIds as $siteId) {
                switch_to_blog($siteId);
                wp_clear_scheduled_hook(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId]);
                ll_tools_privacy_dequeue_deleted_user_lms_cleanup($userId);
                restore_current_blog();
            }
            foreach (array_keys($temporaryLmsTables) as $tableName) {
                if (preg_match('/^[A-Za-z0-9_]+$/D', $tableName) === 1) {
                    $wpdb->query("DROP TABLE IF EXISTS `{$tableName}`");
                }
            }
            remove_filter('query', $temporaryStatusShim, 20);
            if (get_userdata($userId)) {
                wpmu_delete_user($userId);
            }
        }
    }

    public function test_direct_site_membership_removal_unlinks_classes_and_continues_bounded_lms_cleanup(): void
    {
        global $wpdb;

        if (!function_exists('wpmu_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/ms.php';
        }

        $blogId = get_current_blog_id();
        $teacherId = self::factory()->user->create(['role' => 'll_tools_teacher']);
        $userId = self::factory()->user->create(['role' => 'll_tools_learner']);
        $suffix = strtolower(wp_generate_password(8, false, false));
        $wordsetId = 0;
        $classId = 0;
        $tables = ll_tools_lms_assignment_table_names();
        $now = gmdate('Y-m-d H:i:s');

        try {
            $this->assertNotFalse(has_action(
                'remove_user_from_blog',
                'll_tools_teacher_class_cleanup_removed_user'
            ));
            $this->assertNotFalse(has_action(
                'remove_user_from_blog',
                'll_tools_privacy_prepare_removed_user_lms_cleanup'
            ));
            $this->assertTrue(ll_tools_install_lms_assignment_schema());
            $this->assertTrue(ll_tools_install_grade_delivery_schema());
            $this->assertTrue(ll_tools_install_google_classroom_schema());

            $wordset = wp_insert_term(
                'Multisite Removal Wordset ' . $suffix,
                'wordset',
                ['slug' => 'multisite-removal-' . $suffix]
            );
            $this->assertIsArray($wordset);
            $wordsetId = (int) $wordset['term_id'];
            $class = ll_tools_teacher_class_create(
                $teacherId,
                'Multisite Removal Class ' . $suffix,
                $wordsetId
            );
            $this->assertIsInt($class);
            $classId = (int) $class;
            $this->assertTrue(ll_tools_teacher_class_add_student($classId, $userId));
            $this->assertTrue(ll_tools_teacher_class_user_is_student($classId, $userId));
            $this->assertContains($classId, ll_tools_teacher_class_get_ids_for_student($userId));
            $this->assertTrue(is_user_member_of_blog($userId, $blogId));

            for ($index = 1; $index <= 3; $index++) {
                $this->assertSame(1, $wpdb->insert($tables['grades'], [
                    'assignment_id' => 760000 + $index,
                    'revision_id' => 770000 + $index,
                    'user_id' => $userId,
                    'selected_attempt_id' => 780000 + $index,
                    'grade_revision' => 1,
                    'score_given' => 1,
                    'score_maximum' => 1,
                    'points_given' => '1.0000',
                    'points_maximum' => '1.0000',
                    'grade_policy' => 'latest',
                    'updated_at' => $now,
                ]));
            }

            add_filter('ll_tools_lms_deleted_user_cleanup_passes', static fn(): int => 1);
            add_filter('ll_tools_lms_assignment_erasure_batch_size', static fn(): int => 1);

            $this->assertTrue(remove_user_from_blog($userId, $blogId));

            $this->assertInstanceOf(WP_User::class, get_userdata($userId));
            $this->assertFalse(is_user_member_of_blog($userId, $blogId));
            $this->assertFalse(ll_tools_teacher_class_user_is_student($classId, $userId));
            $this->assertNotContains($classId, ll_tools_teacher_class_get_ids_for_student($userId));
            $this->assertFalse(ll_tools_privacy_deleted_user_post_seen($userId));
            $this->assertTrue(ll_tools_privacy_user_lms_deletion_is_pending($userId));
            $this->assertFalse(ll_tools_lms_assignment_lock_user($userId));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId]));
            $this->assertSame('2', (string) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables['grades']} WHERE user_id = %d",
                $userId
            )));

            remove_all_filters('ll_tools_lms_deleted_user_cleanup_passes');
            remove_all_filters('ll_tools_lms_assignment_erasure_batch_size');
            $this->assertEarlyRetryRemainsFencedThenMakeDue($userId);
            ll_tools_privacy_cleanup_deleted_user_lms_data($userId);

            $this->assertSame('0', (string) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables['grades']} WHERE user_id = %d",
                $userId
            )));
            $this->assertFalse(ll_tools_privacy_user_lms_deletion_is_pending($userId));
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId]));
        } finally {
            remove_all_filters('ll_tools_lms_deleted_user_cleanup_passes');
            remove_all_filters('ll_tools_lms_assignment_erasure_batch_size');
            wp_clear_scheduled_hook(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId]);
            ll_tools_privacy_dequeue_deleted_user_lms_cleanup($userId);
            if ($classId > 0) {
                wp_delete_post($classId, true);
            }
            if ($wordsetId > 0) {
                wp_delete_term($wordsetId, 'wordset');
            }
            foreach ([$userId, $teacherId] as $cleanupUserId) {
                if (get_userdata($cleanupUserId)) {
                    wpmu_delete_user($cleanupUserId);
                }
                ll_tools_privacy_cleanup_deleted_user_lms_data($cleanupUserId);
                wp_clear_scheduled_hook(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$cleanupUserId]);
                ll_tools_privacy_dequeue_deleted_user_lms_cleanup($cleanupUserId);
            }
        }
    }

    public function test_site_only_user_removal_persists_post_delete_proof_until_bounded_cleanup_finishes(): void
    {
        global $wpdb;

        if (!function_exists('wp_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        if (!function_exists('wpmu_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/ms.php';
        }

        $blogId = get_current_blog_id();
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        add_user_to_blog($blogId, $userId, 'subscriber');
        $tables = ll_tools_lms_assignment_table_names();
        $now = gmdate('Y-m-d H:i:s');

        try {
            $this->assertTrue(ll_tools_install_lms_assignment_schema());
            for ($index = 1; $index <= 3; $index++) {
                $this->assertSame(1, $wpdb->insert($tables['grades'], [
                    'assignment_id' => 730000 + $index,
                    'revision_id' => 740000 + $index,
                    'user_id' => $userId,
                    'selected_attempt_id' => 750000 + $index,
                    'grade_revision' => 1,
                    'score_given' => 1,
                    'score_maximum' => 1,
                    'points_given' => '1.0000',
                    'points_maximum' => '1.0000',
                    'grade_policy' => 'latest',
                    'updated_at' => $now,
                ]));
            }

            add_filter('ll_tools_lms_deleted_user_cleanup_passes', static fn(): int => 1);
            add_filter('ll_tools_lms_assignment_erasure_batch_size', static fn(): int => 1);
            $this->assertTrue(wp_delete_user($userId));

            $this->assertInstanceOf(WP_User::class, get_userdata($userId));
            $this->assertFalse(is_user_member_of_blog($userId, $blogId));
            $this->assertTrue(ll_tools_privacy_deleted_user_post_seen($userId));
            $this->assertTrue(ll_tools_privacy_user_lms_deletion_is_pending($userId));
            $tombstoneName = ll_tools_privacy_deleted_user_lms_cleanup_option_name($userId);
            wp_cache_delete($tombstoneName, 'options');
            $tombstone = get_option($tombstoneName, false);
            $this->assertIsArray($tombstone);
            $this->assertGreaterThan(0, (int) ($tombstone['post_seen_at'] ?? 0));
            $this->assertSame('1', (string) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables['grades']} WHERE user_id = %d",
                $userId
            )));

            remove_all_filters('ll_tools_lms_deleted_user_cleanup_passes');
            remove_all_filters('ll_tools_lms_assignment_erasure_batch_size');
            $this->assertEarlyRetryRemainsFencedThenMakeDue($userId);
            ll_tools_privacy_cleanup_deleted_user_lms_data($userId);

            $this->assertSame('0', (string) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables['grades']} WHERE user_id = %d",
                $userId
            )));
            $this->assertFalse(ll_tools_privacy_user_lms_deletion_is_pending($userId));
            $this->assertFalse(ll_tools_privacy_deleted_user_post_seen($userId));
        } finally {
            remove_all_filters('ll_tools_lms_deleted_user_cleanup_passes');
            remove_all_filters('ll_tools_lms_assignment_erasure_batch_size');
            wp_clear_scheduled_hook(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId]);
            ll_tools_privacy_dequeue_deleted_user_lms_cleanup($userId);
            if (get_userdata($userId)) {
                wpmu_delete_user($userId);
            }
        }
    }

    public function test_site_only_removal_can_finish_when_post_marker_write_transiently_fails(): void
    {
        global $wpdb;

        if (!function_exists('wp_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        if (!function_exists('wpmu_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/ms.php';
        }

        $blogId = get_current_blog_id();
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        add_user_to_blog($blogId, $userId, 'subscriber');
        $optionName = ll_tools_privacy_deleted_user_lms_cleanup_option_name($userId);
        $tables = ll_tools_lms_assignment_table_names();
        $now = gmdate('Y-m-d H:i:s');
        // Keep the bounded job alive at deleted_user, so its fresh marker
        // update is actually attempted after the membership-removal hook.
        for ($index = 1; $index <= 3; $index++) {
            $this->assertSame(1, $wpdb->insert($tables['grades'], [
                'assignment_id' => 810000 + $index,
                'revision_id' => 820000 + $index,
                'user_id' => $userId,
                'selected_attempt_id' => 830000 + $index,
                'grade_revision' => 1,
                'score_given' => 1,
                'score_maximum' => 1,
                'points_given' => '1.0000',
                'points_maximum' => '1.0000',
                'grade_policy' => 'latest',
                'updated_at' => $now,
            ]));
        }
        add_filter('ll_tools_lms_deleted_user_cleanup_passes', static fn(): int => 1);
        add_filter('ll_tools_lms_assignment_erasure_batch_size', static fn(): int => 1);
        $blockedUpdates = 0;
        $updatePattern = '/^UPDATE\s+' . preg_quote($wpdb->options, '/')
            . '\s+SET option_value\s*=.*\sWHERE option_name\s*=\s*'
            . preg_quote($wpdb->prepare('%s', $optionName), '/')
            . '\s+AND BINARY option_value\s*=\s*UNHEX\(/s';
        $blockPostMarker = static function (string $query) use ($wpdb, $optionName, $updatePattern, &$blockedUpdates): string {
            if (preg_match($updatePattern, trim($query)) === 1) {
                $blockedUpdates++;
                // Affect only this fixture's exact tombstone CAS. A valid
                // no-op returns zero affected rows without any SQL error.
                return $wpdb->prepare(
                    "UPDATE {$wpdb->options} SET option_value = option_value WHERE option_name = %s AND 1 = 0",
                    $optionName
                );
            }
            return $query;
        };
        add_filter('query', $blockPostMarker, 30);

        try {
            $this->assertTrue(wp_delete_user($userId));
            $this->assertGreaterThan(0, $blockedUpdates);
            $this->assertInstanceOf(WP_User::class, get_userdata($userId));
            $this->assertFalse(is_user_member_of_blog($userId, $blogId));
            $this->assertFalse(ll_tools_privacy_deleted_user_post_seen($userId));
            $this->assertTrue(ll_tools_privacy_user_lms_deletion_is_pending($userId));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId]));
            $this->assertSame('1', (string) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables['grades']} WHERE user_id = %d",
                $userId
            )));

            remove_filter('query', $blockPostMarker, 30);
            remove_all_filters('ll_tools_lms_deleted_user_cleanup_passes');
            remove_all_filters('ll_tools_lms_assignment_erasure_batch_size');
            // This exact write fault also prevented persisting a retry delay.
            // The fence and scheduled recovery survive; the now-due native
            // worker can finish once the storage write succeeds again.
            $row = ll_tools_privacy_deleted_user_lms_cleanup_row($userId);
            $this->assertIsArray($row);
            $this->assertSame(0, (int) ($row['value']['next_attempt_at'] ?? 0));
            ll_tools_privacy_cleanup_deleted_user_lms_data($userId);

            $this->assertSame('0', (string) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables['grades']} WHERE user_id = %d",
                $userId
            )));
            $this->assertFalse(ll_tools_privacy_user_lms_deletion_is_pending($userId));
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId]));
        } finally {
            remove_filter('query', $blockPostMarker, 30);
            remove_all_filters('ll_tools_lms_deleted_user_cleanup_passes');
            remove_all_filters('ll_tools_lms_assignment_erasure_batch_size');
            wp_clear_scheduled_hook(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId]);
            ll_tools_privacy_dequeue_deleted_user_lms_cleanup($userId);
            if (get_userdata($userId)) {
                wpmu_delete_user($userId);
            }
        }
    }

    private function assertEarlyRetryRemainsFencedThenMakeDue(int $userId): void
    {
        $before = ll_tools_privacy_deleted_user_lms_cleanup_row($userId);
        $this->assertIsArray($before);
        $this->assertIsArray($before['value']);
        $this->assertGreaterThan(time(), (int) ($before['value']['next_attempt_at'] ?? 0));

        ll_tools_privacy_cleanup_deleted_user_lms_data($userId);

        $after = ll_tools_privacy_deleted_user_lms_cleanup_row($userId);
        $this->assertIsArray($after);
        $this->assertSame($before['raw_hex'], $after['raw_hex']);
        $this->assertTrue(ll_tools_privacy_user_lms_deletion_is_pending($userId));
        $this->assertGreaterThanOrEqual(
            (int) $before['value']['next_attempt_at'],
            (int) wp_next_scheduled(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId])
        );

        // Model elapsed time without bypassing the native continuation or
        // losing the persisted queue age, post-delete proof and retry history.
        $payload = $after['value'];
        $payload['next_attempt_at'] = time() - 1;
        $this->assertTrue(ll_tools_privacy_deleted_user_lms_cleanup_cas($userId, $after['raw_hex'], $payload));
        wp_clear_scheduled_hook(LL_TOOLS_LMS_DELETED_USER_CLEANUP_HOOK, [$userId]);
    }
}
