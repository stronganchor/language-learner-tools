<?php
declare(strict_types=1);

// Counting only probes codec support; conversion itself is covered separately.
final class LL_Tools_Webp_Summary_Test_Editor
{
    public static function test($args = []): bool { return true; }
    public static function supports_mime_type($mime): bool { return true; }
}

final class WebpOptimizerSummaryTest extends LL_Tools_TestCase
{
    private int $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $user = self::factory()->user->create_and_get(['role' => 'administrator']);
        $user->add_cap('view_ll_tools');
        $this->viewer = (int) $user->ID;
        wp_set_current_user($this->viewer);
        add_filter('wp_image_editors', [$this, 'editors']);
        add_filter('ll_tools_webp_optimizer_summary_batch_size', [$this, 'batchSize']);
    }

    protected function tearDown(): void
    {
        ll_tools_webp_optimizer_summary_cleanup($this->viewer);
        remove_filter('wp_image_editors', [$this, 'editors']);
        remove_filter('ll_tools_webp_optimizer_summary_batch_size', [$this, 'batchSize']);
        parent::tearDown();
    }

    public function editors(): array { return [LL_Tools_Webp_Summary_Test_Editor::class]; }
    public function batchSize(): int { return 2; }

    public function test_cold_global_notice_schedules_once_without_building_image_inventory(): void
    {
        $this->image();
        $queries = [];
        $watch = static function ($sql) use (&$queries) { $queries[] = $sql; return $sql; };
        add_filter('query', $watch);
        try {
            $this->assertSame(['status' => 'pending', 'count' => null], ll_tools_get_webp_optimizer_summary_snapshot());
            $tasks = ll_tools_get_admin_maintenance_tasks();
            ll_tools_get_webp_optimizer_summary_snapshot();
        } finally { remove_filter('query', $watch); }
        $tasks = array_values(array_filter($tasks, static fn($task) => $task['key'] === 'image_webp_optimization'));
        $this->assertCount(1, $tasks);
        $this->assertSame(__('Preparing the count of images needing WebP optimization.', 'll-tools-text-domain'), $tasks[0]['message']);
        foreach ($queries as $sql) {
            $this->assertDoesNotMatchRegularExpression('/post_type\s*(?:=\s*|IN\s*\()\x27word_images\x27/i', $sql);
        }
        $events = 0;
        foreach (_get_cron_array() as $hooks) {
            foreach (($hooks[LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK] ?? []) as $event) {
                if ($event['args'] === [$this->viewer]) { $events++; }
            }
        }
        $this->assertSame(1, $events);
        $this->assertNull($this->state());
    }

    public function test_fixed_pages_resume_and_publish_only_the_complete_exact_queue_count(): void
    {
        $ids = [$this->image(), $this->image(), $this->image()];
        $this->assertTrue(ll_tools_webp_optimizer_summary_rebuild($this->viewer));
        $this->assertSame($ids[1], $this->state()['cursor']);
        $this->assertSame(2, $this->state()['count']);
        $this->assertSame('pending', ll_tools_get_webp_optimizer_summary_snapshot()['status']);
        $this->assertTrue(ll_tools_webp_optimizer_summary_rebuild($this->viewer));
        $this->assertSame(['status' => 'ready', 'count' => 3], ll_tools_get_webp_optimizer_summary_snapshot());
        $queue = ll_tools_webp_optimizer_get_queue(['ids_only' => true]);
        $this->assertSame($queue['summary']['queued_count'], ll_tools_get_webp_optimizer_summary_snapshot()['count']);
        global $wpdb;
        $autoload = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", ll_tools_webp_optimizer_summary_option($this->viewer)));
        $this->assertNotContains($autoload, wp_autoload_values_to_autoload());
    }

    public function test_source_change_and_expired_snapshot_require_a_fresh_count(): void
    {
        $this->image();
        $this->drain();
        $this->image();
        $this->assertSame('pending', ll_tools_get_webp_optimizer_summary_snapshot()['status']);
        $this->drain();
        $this->assertSame(2, ll_tools_get_webp_optimizer_summary_snapshot()['count']);
        $state = $this->state();
        $state['snapshot']['built_at'] = time() - HOUR_IN_SECONDS;
        update_option(ll_tools_webp_optimizer_summary_option($this->viewer), $state, false);
        $this->assertSame('pending', ll_tools_get_webp_optimizer_summary_snapshot()['status']);
        $this->drain();
        $this->assertSame(2, ll_tools_get_webp_optimizer_summary_snapshot()['count']);
    }

    public function test_summary_repair_ttl_is_independent_of_the_explicit_queue_cache(): void
    {
        $this->image();
        $this->drain();
        $this->assertSame(HOUR_IN_SECONDS, ll_tools_webp_optimizer_summary_ttl());
        $this->assertSame(2 * MINUTE_IN_SECONDS, ll_tools_webp_optimizer_queue_index_cache_ttl());
        $state = $this->state();
        $state['snapshot']['built_at'] = time() - 30 * MINUTE_IN_SECONDS;
        update_option(ll_tools_webp_optimizer_summary_option($this->viewer), $state, false);
        $this->assertSame('ready', ll_tools_get_webp_optimizer_summary_snapshot()['status']);
        $short = static fn() => 0;
        add_filter('ll_tools_webp_optimizer_summary_ttl', $short);
        try {
            $this->assertSame(MINUTE_IN_SECONDS, ll_tools_webp_optimizer_summary_ttl());
            $this->assertSame('pending', ll_tools_get_webp_optimizer_summary_snapshot()['status']);
            $this->assertSame(2 * MINUTE_IN_SECONDS, ll_tools_webp_optimizer_queue_index_cache_ttl());
        } finally { remove_filter('ll_tools_webp_optimizer_summary_ttl', $short); }
    }

    public function test_private_scope_and_managed_membership_match_explicit_queue_visibility(): void
    {
        $scope = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($scope, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        ll_tools_bump_wordset_cache_epoch([$scope]);
        ll_tools_set_word_image_wordset_owner($this->image(), $scope);
        $this->image();
        $user = self::factory()->user->create_and_get(['role' => 'subscriber']);
        $user->add_cap('view_ll_tools');
        $this->viewer = (int) $user->ID;
        wp_set_current_user($this->viewer);
        $this->assertFalse(ll_tools_user_can_view_wordset($scope, $this->viewer));
        $this->drain();
        $this->assertSame(1, ll_tools_get_webp_optimizer_summary_snapshot()['count']);
        update_user_meta($this->viewer, 'managed_wordsets', [$scope]);
        $this->assertSame('pending', ll_tools_get_webp_optimizer_summary_snapshot()['status']);
        $this->drain();
        $this->assertSame(2, ll_tools_get_webp_optimizer_summary_snapshot()['count']);
        $this->assertSame(ll_tools_webp_optimizer_get_queue(['ids_only' => true])['summary']['queued_count'], ll_tools_get_webp_optimizer_summary_snapshot()['count']);
    }

    public static function failedSources(): array { return [['candidates'], ['image_row'], ['attachment_row'], ['image_meta'], ['attachment_meta'], ['scope_meta']]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('failedSources')]
    public function test_failed_source_read_does_not_advance_or_publish_and_retries_cleanly(string $source): void
    {
        global $wpdb;
        $image = $this->image();
        $attachment = get_post_thumbnail_id($image);
        $this->image(); // The next item stays warm, exposing masked preceding read failures.
        $scope = self::factory()->term->create(['taxonomy' => 'wordset']);
        ll_tools_set_word_image_wordset_owner($image, $scope);
        if ($source === 'image_row') { wp_cache_delete($image, 'posts'); }
        if ($source === 'attachment_row') { wp_cache_delete($attachment, 'posts'); }
        wp_cache_delete($image, 'post_meta');
        wp_cache_delete($attachment, 'post_meta');
        wp_cache_delete($scope, 'term_meta');
        $failed = false;
        $fail = static function ($sql) use ($source, $wpdb, $image, $attachment, $scope, &$failed) {
            $matches = in_array($source, ['image_row', 'attachment_row'], true)
                ? str_contains($sql, "FROM {$wpdb->posts} WHERE ID = " . ($source === 'image_row' ? $image : $attachment))
                : ($source === 'candidates' ? str_contains($sql, "post_type = 'word_images' AND post_status IN")
                : ($source === 'scope_meta' ? str_contains($sql, "FROM {$wpdb->termmeta}") && str_contains($sql, "IN ({$scope})")
                : str_contains($sql, "FROM {$wpdb->postmeta}") && str_contains($sql, 'IN (' . ($source === 'image_meta' ? $image : $attachment) . ')')));
            if (!$failed && $matches) { $failed = true; return 'SELECT * FROM ll_tools_missing_webp_summary_source'; }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { $this->assertWPError(ll_tools_webp_optimizer_summary_rebuild($this->viewer)); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($previous); }
        $this->assertTrue($failed);
        $this->assertNull($this->state());
        $this->drain();
        $this->assertSame(2, ll_tools_get_webp_optimizer_summary_snapshot()['count']);
    }

    public function test_failed_checkpoint_keeps_prior_cursor_and_does_not_double_count_on_retry(): void
    {
        $this->image(); $this->image(); $this->image();
        $this->assertTrue(ll_tools_webp_optimizer_summary_rebuild($this->viewer));
        $before = $this->state();
        $filter = 'pre_update_option_' . ll_tools_webp_optimizer_summary_option($this->viewer);
        $fail = static fn($value, $old) => $old;
        add_filter($filter, $fail, 10, 2);
        try { $this->assertWPError(ll_tools_webp_optimizer_summary_rebuild($this->viewer)); }
        finally { remove_filter($filter, $fail); }
        $this->assertSame($before, $this->state());
        $this->drain();
        $this->assertSame(3, ll_tools_get_webp_optimizer_summary_snapshot()['count']);
    }

    public function test_generation_change_during_item_read_discards_the_batch(): void
    {
        $image = $this->image();
        $changed = false;
        $race = static function ($value, $id, $key) use ($image, &$changed) {
            if (!$changed && (int) $id === $image && $key === '_thumbnail_id') {
                $changed = true;
                ll_tools_webp_optimizer_bump_queue_index_cache_version();
            }
            return $value;
        };
        add_filter('get_post_metadata', $race, 10, 3);
        try { $this->assertWPError(ll_tools_webp_optimizer_summary_rebuild($this->viewer)); }
        finally { remove_filter('get_post_metadata', $race); }
        $this->assertTrue($changed);
        $this->assertNull($this->state());
        $this->drain();
    }

    public function test_source_change_inside_checkpoint_never_exposes_the_old_generation(): void
    {
        $this->image();
        $filter = 'pre_update_option_' . ll_tools_webp_optimizer_summary_option($this->viewer);
        $race = static function ($value) { ll_tools_webp_optimizer_bump_queue_index_cache_version(); return $value; };
        add_filter($filter, $race);
        try { $this->assertWPError(ll_tools_webp_optimizer_summary_rebuild($this->viewer)); }
        finally { remove_filter($filter, $race); }
        $this->assertSame('pending', ll_tools_get_webp_optimizer_summary_snapshot()['status']);
        $this->drain();
        $this->assertSame(1, ll_tools_get_webp_optimizer_summary_snapshot()['count']);
    }

    public function test_scheduled_hook_advances_multiple_pages_but_direct_api_stays_single_page(): void
    {
        $this->image(); $this->image(); $this->image(); $this->image(); $this->image();
        $this->assertTrue(ll_tools_webp_optimizer_summary_rebuild($this->viewer));
        $this->assertSame(2, $this->state()['count']);
        do_action(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, $this->viewer);
        $this->assertSame(['status' => 'ready', 'count' => 5], ll_tools_get_webp_optimizer_summary_snapshot());
    }

    public function test_scheduled_driver_stops_after_a_failed_step(): void
    {
        global $wpdb;
        $this->image();
        $attempts = 0;
        $fail = static function ($sql) use (&$attempts) {
            if (str_contains($sql, "post_type = 'word_images' AND post_status IN")) {
                $attempts++;
                return 'SELECT * FROM ll_tools_missing_webp_driver_source';
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { do_action(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, $this->viewer); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($previous); }
        $this->assertSame(1, $attempts);
        $this->assertNull($this->state());
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, [$this->viewer]));
    }

    public function test_scheduled_driver_checks_deadline_between_bounded_steps(): void
    {
        $this->image(); $this->image(); $this->image();
        $filter = 'pre_update_option_' . ll_tools_webp_optimizer_summary_option($this->viewer);
        $delay = static function ($value) { usleep(2100000); return $value; };
        add_filter($filter, $delay);
        try { do_action(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, $this->viewer); }
        finally { remove_filter($filter, $delay); }
        $this->assertSame(2, $this->state()['count']);
        $this->assertSame('images', $this->state()['phase']);
        $this->drain();
    }

    public function test_reentry_at_final_checkpoint_cannot_run_a_second_worker(): void
    {
        $this->image();
        $nested = null;
        $filter = 'pre_update_option_' . ll_tools_webp_optimizer_summary_option($this->viewer);
        $race = function ($value) use (&$nested) { $nested = ll_tools_webp_optimizer_summary_rebuild($this->viewer); return $value; };
        add_filter($filter, $race);
        try { $this->assertTrue(ll_tools_webp_optimizer_summary_rebuild($this->viewer)); }
        finally { remove_filter($filter, $race); }
        $this->assertWPError($nested);
        $this->assertSame('ll_tools_mutation_job_locked', $nested->get_error_code());
        $this->assertSame(1, ll_tools_get_webp_optimizer_summary_snapshot()['count']);
    }

    public function test_another_database_connection_blocks_worker_admission(): void
    {
        $this->image();
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $name = ll_tools_mutation_job_lock_name('webp-summary', (string) $this->viewer);
        $this->assertSame('1', (string) $other->get_var($other->prepare('SELECT GET_LOCK(%s, 0)', $name)));
        try {
            $this->assertWPError(ll_tools_webp_optimizer_summary_rebuild($this->viewer));
            $this->assertNull($this->state());
        } finally { $other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)', $name)); $other->close(); }
        $this->drain();
    }

    public static function viewerRemoval(): array { return [['revoke'], ['delete']]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('viewerRemoval')]
    public function test_removal_during_initial_checkpoint_leaves_no_snapshot_or_job(string $mode): void
    {
        $this->image();
        $filter = 'pre_update_option_' . ll_tools_webp_optimizer_summary_option($this->viewer);
        $changed = false;
        $race = function ($value) use ($mode, &$changed) {
            if (!$changed) {
                $changed = true;
                if ($mode === 'delete') { wp_delete_user($this->viewer); }
                else { $user = new WP_User($this->viewer); $user->set_role('subscriber'); $user->add_cap('view_ll_tools', false); }
            }
            return $value;
        };
        add_filter($filter, $race);
        try { $this->assertFalse(ll_tools_webp_optimizer_summary_rebuild($this->viewer)); }
        finally { remove_filter($filter, $race); }
        $this->assertTrue($changed);
        $this->assertNull($this->state());
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, [$this->viewer]));
    }

    public function test_exception_releases_lease_and_restores_calling_user(): void
    {
        $this->image();
        wp_set_current_user(0);
        $fail = static function ($sql) {
            if (str_contains($sql, "post_type = 'word_images' AND post_status IN")) { throw new RuntimeException('Interrupted source'); }
            return $sql;
        };
        add_filter('query', $fail);
        try { $this->assertWPError(ll_tools_webp_optimizer_summary_rebuild($this->viewer)); }
        finally { remove_filter('query', $fail); }
        $this->assertSame(0, get_current_user_id());
        $this->assertFalse(ll_tools_mutation_job_is_locked('webp-summary', (string) $this->viewer));
        $this->assertTrue(ll_tools_webp_optimizer_summary_rebuild($this->viewer));
    }

    public function test_deletion_during_failed_initial_checkpoint_does_not_recreate_retry_event(): void
    {
        $this->image();
        $filter = 'pre_update_option_' . ll_tools_webp_optimizer_summary_option($this->viewer);
        $fail = function ($value, $old) { wp_delete_user($this->viewer); return $old; };
        add_filter($filter, $fail, 10, 2);
        try { $this->assertWPError(ll_tools_webp_optimizer_summary_rebuild($this->viewer)); }
        finally { remove_filter($filter, $fail); }
        $this->assertNull($this->state());
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, [$this->viewer]));
    }

    public function test_snapshot_failure_keeps_global_notice_available_and_pending(): void
    {
        $fail = static function () { throw new RuntimeException('Unavailable optimizer configuration'); };
        add_filter('ll_tools_webp_optimizer_threshold_bytes', $fail);
        try { $this->assertSame(['status' => 'pending', 'count' => null], ll_tools_get_webp_optimizer_summary_snapshot()); }
        finally { remove_filter('ll_tools_webp_optimizer_threshold_bytes', $fail); }
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, [$this->viewer]));
    }

    public function test_direct_builder_ignores_an_unrelated_prior_error_when_post_is_cached(): void
    {
        global $wpdb;
        $image = $this->image();
        $this->assertInstanceOf(WP_Post::class, get_post($image));
        $wpdb->last_error = 'Unrelated earlier SQL failure';
        $complete = true;
        $item = ll_tools_webp_optimizer_build_item($image, $complete);
        $this->assertTrue($complete);
        $this->assertSame($image, $item['word_image_id']);
        $this->assertTrue($item['needs_conversion']);
    }

    private function state() { return ll_tools_mutation_job_read_option(ll_tools_webp_optimizer_summary_option($this->viewer)); }

    private function drain(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->assertTrue(ll_tools_webp_optimizer_summary_rebuild($this->viewer));
            if (($this->state()['phase'] ?? '') === 'complete') { return; }
        }
        $this->fail('Bounded fixture summary did not complete.');
    }

    private function image(): int
    {
        $image = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'publish', 'post_author' => $this->viewer]);
        $attachment = self::factory()->post->create([
            'post_type' => 'attachment', 'post_status' => 'inherit', 'post_author' => $this->viewer,
            'post_mime_type' => 'image/png', 'post_title' => 'WebP summary source',
        ]);
        update_post_meta($attachment, '_wp_attached_file', 'webp-summary-fixture.png');
        wp_update_attachment_metadata($attachment, ['file' => 'webp-summary-fixture.png', 'width' => 32, 'height' => 32, 'filesize' => 1000]);
        update_post_meta($image, '_thumbnail_id', $attachment);
        return $image;
    }
}
