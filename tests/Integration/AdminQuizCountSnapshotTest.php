<?php
declare(strict_types=1);

final class AdminQuizCountSnapshotTest extends LL_Tools_TestCase
{
    private int $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $user = self::factory()->user->create_and_get(['role' => 'administrator']);
        $user->add_cap('view_ll_tools');
        $this->viewer = (int) $user->ID;
        wp_set_current_user($this->viewer);
        add_filter('ll_tools_quiz_min_words', [$this, 'minimum']);
    }

    protected function tearDown(): void
    {
        delete_option(ll_tools_admin_quiz_count_option($this->viewer));
        wp_clear_scheduled_hook(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$this->viewer]);
        remove_filter('ll_tools_quiz_min_words', [$this, 'minimum']);
        parent::tearDown();
    }

    public function minimum(): int { return 3; }

    public function test_notice_reads_are_pending_and_schedule_once_without_scanning_categories_or_drafts(): void
    {
        global $wpdb;
        $this->word();
        $queries = [];
        $watch = static function ($sql) use (&$queries) { $queries[] = $sql; return $sql; };
        add_filter('query', $watch);
        try {
            $this->assertSame(['status' => 'pending', 'count' => null], ll_tools_get_admin_quiz_count_snapshot());
            $tasks = ll_tools_get_admin_maintenance_tasks();
            ll_tools_get_admin_quiz_count_snapshot();
        } finally { remove_filter('query', $watch); }
        $matches = array_values(array_filter($tasks, static fn($task) => $task['key'] === 'words_without_quizzable_category'));
        $this->assertCount(1, $matches);
        $this->assertSame(__('Preparing the count of words outside quizzable categories.', 'll-tools-text-domain'), $matches[0]['message']);
        foreach ($queries as $query) {
            $this->assertStringNotContainsString('GROUP BY wc_tt.term_id', $query);
            $this->assertStringNotContainsString("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'words' AND post_status = 'draft'", $query);
        }
        $events = 0;
        foreach (_get_cron_array() as $hooks) {
            foreach (($hooks[LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK] ?? []) as $event) {
                if ($event['args'] === [$this->viewer]) { $events++; }
            }
        }
        $this->assertSame(1, $events);
        $this->assertNull(ll_tools_mutation_job_read_option(ll_tools_admin_quiz_count_option($this->viewer)));
    }

    public function test_registered_cron_advances_at_most_20_bounded_steps_then_continues(): void
    {
        $ids = [];
        for ($i = 0; $i < 21; $i++) { $ids[] = $this->category(); }
        $small = static fn(): int => 1;
        add_filter('ll_tools_admin_quiz_count_category_batch_size', $small);
        try {
            do_action(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, $this->viewer);
            $state = $this->state();
            $this->assertSame('categories', $state['phase']);
            $this->assertLessThanOrEqual($ids[19], $state['category_cursor']);
            $this->assertGreaterThan($ids[0], $state['category_cursor']);
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$this->viewer]));
            do_action(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, $this->viewer);
            $this->assertSame(['status' => 'ready', 'count' => 0], ll_tools_get_admin_quiz_count_snapshot());
        } finally { remove_filter('ll_tools_admin_quiz_count_category_batch_size', $small); }
    }

    public function test_registered_cron_stops_between_steps_after_its_time_budget(): void
    {
        for ($i = 0; $i < 4; $i++) { $this->category(); }
        $queries = 0;
        $slow = static function ($sql) use (&$queries) {
            if (str_contains($sql, 'SELECT term_id FROM')) { $queries++; usleep(1100000); }
            return $sql;
        };
        $small = static fn(): int => 1;
        add_filter('ll_tools_admin_quiz_count_category_batch_size', $small);
        add_filter('query', $slow);
        try { do_action(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, $this->viewer); }
        finally { remove_filter('query', $slow); remove_filter('ll_tools_admin_quiz_count_category_batch_size', $small); }
        $this->assertGreaterThanOrEqual(1, $queries);
        $this->assertLessThanOrEqual(2, $queries);
        $this->assertSame('categories', $this->state()['phase']);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$this->viewer]));
    }

    public function test_registered_cron_stops_on_failed_step_without_advancing_cursor(): void
    {
        global $wpdb;
        $attempts = 0;
        $fail = static function ($sql) use (&$attempts) {
            if (str_contains($sql, 'SELECT term_id FROM')) { $attempts++; return 'SELECT * FROM ll_tools_missing_cron_count_source'; }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { do_action(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, $this->viewer); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($previous); }
        $this->assertSame(1, $attempts);
        $this->assertNull($this->state());
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$this->viewer]));
    }

    public function test_complete_count_matches_the_explicit_words_filter_including_waiting_drafts(): void
    {
        $category = $this->category();
        for ($i = 0; $i < 3; $i++) { $this->word($category); }
        $this->word();
        $audio_category = $this->category();
        update_term_meta($audio_category, 'll_quiz_prompt_type', 'audio');
        $this->word($audio_category, 'draft');
        $this->word(0, 'draft');
        $expected = ll_tools_get_words_without_quizzable_categories_count();
        $this->assertSame(2, $expected);
        $this->drain();
        $this->assertSame(['status' => 'ready', 'count' => $expected], ll_tools_get_admin_quiz_count_snapshot());
        global $wpdb;
        $this->assertSame('off', $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", ll_tools_admin_quiz_count_option($this->viewer))));
    }

    public function test_category_and_draft_cursors_advance_by_bounded_pages(): void
    {
        for ($i = 0; $i < 4; $i++) { $this->category(); $this->word(0, 'draft'); }
        $small = static fn(): int => 2;
        add_filter('ll_tools_admin_quiz_count_category_batch_size', $small);
        add_filter('ll_tools_admin_quiz_count_draft_batch_size', $small);
        try {
            $this->assertTrue(ll_tools_admin_quiz_count_rebuild($this->viewer));
            $first = $this->state();
            $this->assertSame('categories', $first['phase']);
            $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
            $this->advanceTo('drafts');
            $this->assertTrue(ll_tools_admin_quiz_count_rebuild($this->viewer));
            $drafts = $this->state();
            $this->assertSame('drafts', $drafts['phase']);
            global $wpdb;
            $this->assertSame(2, (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'words' AND post_status = 'draft' AND ID <= %d", $drafts['draft_cursor'])));
            $this->drain();
            $this->assertSame(4, ll_tools_get_admin_quiz_count_snapshot()['count']);
        } finally {
            remove_filter('ll_tools_admin_quiz_count_category_batch_size', $small);
            remove_filter('ll_tools_admin_quiz_count_draft_batch_size', $small);
        }
    }

    public function test_content_change_and_expired_snapshot_rebuild_without_publishing_stale_count(): void
    {
        $this->word();
        $this->drain();
        $previous = $this->state()['snapshot'];
        $this->word();
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $this->assertTrue(ll_tools_admin_quiz_count_rebuild($this->viewer));
        $this->assertSame($previous, $this->state()['snapshot']);
        $this->drain();
        $this->assertSame(2, ll_tools_get_admin_quiz_count_snapshot()['count']);
        $expired = $this->state();
        $expired['snapshot']['built_at'] = time() - HOUR_IN_SECONDS;
        update_option(ll_tools_admin_quiz_count_option($this->viewer), $expired, false);
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $this->drain();
        $this->assertSame(2, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public function test_new_unclassified_draft_invalidates_a_complete_snapshot(): void
    {
        $this->drain();
        self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $this->drain();
        $this->assertSame(1, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public function test_waiting_draft_changed_to_pending_invalidates_a_complete_snapshot(): void
    {
        $category = $this->category();
        update_term_meta($category, 'll_quiz_prompt_type', 'audio');
        $id = $this->word($category, 'draft');
        $this->drain();
        $this->assertSame(0, ll_tools_get_admin_quiz_count_snapshot()['count']);
        wp_update_post(['ID' => $id, 'post_status' => 'pending']);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $this->drain();
        $this->assertSame(1, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public function test_prompt_reference_scan_resumes_at_25_cards_and_keeps_exact_words_filter_semantics(): void
    {
        $audio = $this->category();
        update_term_meta($audio, 'll_quiz_prompt_type', 'audio');
        $word = $this->word($audio, 'draft');
        $cards = [];
        for ($i = 0; $i < 26; $i++) { $cards[] = $this->promptReference($word, $audio); }
        wp_set_object_terms($cards[25], [$this->category()], 'word-category');
        $this->advanceTo('drafts');
        $this->assertTrue(ll_tools_admin_quiz_count_rebuild($this->viewer));
        $partial = $this->state();
        $this->assertSame(0, $partial['draft_cursor']);
        $this->assertSame($cards[24], $partial['draft_prompt_cursor']);
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $this->drain();
        $this->assertSame(1, ll_tools_get_admin_quiz_count_snapshot()['count']);
        $this->assertSame(ll_tools_get_words_without_quizzable_categories_count(), ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public function test_prompt_reference_metadata_change_invalidates_a_complete_count(): void
    {
        $audio = $this->category();
        update_term_meta($audio, 'll_quiz_prompt_type', 'audio');
        $word = $this->word($audio, 'draft');
        $card = $this->promptReference(0, $this->category());
        $this->drain();
        $this->assertSame(0, ll_tools_get_admin_quiz_count_snapshot()['count']);
        update_post_meta($card, LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY, $word);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $this->drain();
        $this->assertSame(1, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public static function draftMetadataSources(): array
    {
        return [['word'], ['prompt']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('draftMetadataSources')]
    public function test_failed_draft_category_metadata_does_not_advance_or_cache_partial_decision(string $source): void
    {
        global $wpdb;
        $audio = $this->category();
        update_term_meta($audio, 'll_quiz_prompt_type', 'audio');
        $word = $this->word($audio, 'draft');
        $prompt_category = $this->category();
        $this->promptReference($word, $prompt_category);
        $this->advanceTo('drafts');
        $before = $this->state();
        $target = $source === 'word' ? $audio : $prompt_category;
        wp_cache_delete($target, 'term_meta');
        $injected = false;
        $fail = static function ($sql) use ($wpdb, $target, &$injected) {
            if (!$injected && str_contains($sql, "FROM {$wpdb->termmeta}") && str_contains($sql, "IN ({$target})")) {
                $injected = true;
                return 'SELECT * FROM ll_tools_missing_draft_category_metadata';
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { $this->assertWPError(ll_tools_admin_quiz_count_rebuild($this->viewer)); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($previous); }
        $this->assertTrue($injected);
        $this->assertSame($before, $this->state());
        $this->drain();
        $this->assertSame(1, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public function test_failed_draft_epoch_write_invalidates_through_count_only_failsafe(): void
    {
        global $wpdb;
        $this->word(0, 'draft');
        $this->drain();
        $injected = 0;
        $fail = static function ($sql) use (&$injected) {
            if (str_starts_with($sql, 'UPDATE ') && str_contains($sql, "option_name = 'll_tools_admin_quiz_count_epoch'")) {
                $injected++;
                return 'UPDATE ll_tools_missing_admin_count_epoch SET missing = 1';
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($previous); }
        $this->assertGreaterThanOrEqual(3, $injected);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $this->drain();
        $this->assertSame(2, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    private function promptReference(int $word, int $category): int
    {
        $id = self::factory()->post->create(['post_type' => LL_TOOLS_PROMPT_CARD_POST_TYPE, 'post_status' => 'draft']);
        wp_set_object_terms($id, [$category], 'word-category');
        update_post_meta($id, LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY, $word);
        return $id;
    }

    public function test_one_large_ineligible_category_resumes_after_its_raw_item_budget(): void
    {
        $category = $this->category();
        update_term_meta($category, 'll_quiz_prompt_type', 'image');
        $ids = [];
        for ($i = 0; $i < 105; $i++) { $ids[] = $this->word($category); }
        $this->completeLlToolsSimulatedRequest();
        $this->assertTrue(ll_tools_admin_quiz_count_rebuild($this->viewer));
        $state = $this->state();
        $this->assertSame([$category], $state['queue']);
        $this->assertSame($ids[99], $state['scan']['phases']['primary']['raw_cursor_id']);
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $this->drain();
        $this->assertSame(105, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public function test_viewer_membership_changes_invalidate_and_revoked_capability_stops_work(): void
    {
        $this->word();
        $this->drain();
        update_user_meta($this->viewer, 'managed_wordsets', [123]);
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $before = $this->state();
        wp_get_current_user()->set_role('subscriber');
        wp_get_current_user()->add_cap('view_ll_tools', false);
        $this->assertFalse(ll_tools_admin_quiz_count_rebuild($this->viewer));
        $this->assertSame($before, $this->state());
        $this->assertSame('unavailable', ll_tools_get_admin_quiz_count_snapshot()['status']);
    }

    public function test_wordset_visibility_change_requires_a_fresh_exact_snapshot(): void
    {
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = $this->category();
        for ($i = 0; $i < 3; $i++) {
            wp_set_object_terms($this->word($category), [$wordset], 'wordset');
        }
        $this->drain();
        update_term_meta($wordset, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        ll_tools_bump_wordset_cache_epoch([$wordset]);
        $this->completeLlToolsSimulatedRequest();
        $this->assertSame('pending', ll_tools_get_admin_quiz_count_snapshot()['status']);
        $expected = ll_tools_get_words_without_quizzable_categories_count();
        $this->drain();
        $this->assertSame($expected, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public static function sourcePhases(): array
    {
        return [['categories', 'SELECT term_id FROM'], ['drafts', "post_type = 'words' AND post_status = 'draft'"], ['count', 'SQL_CALC_FOUND_ROWS']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sourcePhases')]
    public function test_failed_source_read_does_not_advance_or_publish_and_can_retry(string $phase, string $needle): void
    {
        global $wpdb;
        $this->word(0, 'draft');
        $this->advanceTo($phase);
        $before = $this->state();
        $injected = false;
        $fail = static function ($sql) use ($needle, &$injected) {
            if (!$injected && str_contains($sql, $needle)) {
                $injected = true;
                return 'SELECT * FROM ll_tools_missing_admin_count_source';
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { $this->assertWPError(ll_tools_admin_quiz_count_rebuild($this->viewer)); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($previous); }
        $this->assertTrue($injected);
        $this->assertSame($before, $this->state());
        $this->drain();
        $this->assertSame(1, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public function test_failed_checkpoint_keeps_previous_state_and_retries(): void
    {
        $this->word();
        $this->advanceTo('drafts');
        $before = $this->state();
        $filter = 'pre_update_option_' . ll_tools_admin_quiz_count_option($this->viewer);
        $fail = static fn($new, $old) => $old;
        add_filter($filter, $fail, 10, 2);
        try { $this->assertWPError(ll_tools_admin_quiz_count_rebuild($this->viewer)); }
        finally { remove_filter($filter, $fail); }
        $this->assertSame($before, $this->state());
        $this->drain();
        $this->assertSame(1, ll_tools_get_admin_quiz_count_snapshot()['count']);
    }

    public function test_failed_viewer_metadata_read_evicts_empty_cache_before_retry(): void
    {
        global $wpdb;
        update_user_meta($this->viewer, 'managed_wordsets', [42]);
        wp_cache_delete($this->viewer, 'user_meta');
        $injected = false;
        $fail = static function ($sql) use ($wpdb, &$injected) {
            if (!$injected && str_contains($sql, "FROM {$wpdb->usermeta}") && str_contains($sql, 'user_id IN')) {
                $injected = true;
                return 'SELECT * FROM ll_tools_missing_viewer_source';
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { $this->assertWPError(ll_tools_admin_quiz_count_signature()); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($previous); }
        $this->assertTrue($injected);
        $this->assertSame([42], ll_tools_admin_quiz_count_signature()['managed_wordsets']);
    }

    public function test_failed_epoch_read_never_accepts_cached_fallback_as_complete(): void
    {
        global $wpdb;
        $before = ll_tools_admin_quiz_count_signature();
        $fail = static function ($sql) {
            return str_contains($sql, 'SELECT option_name, option_value') && str_contains($sql, 'll_tools_wc_cache_epoch')
                ? 'SELECT * FROM ll_tools_missing_epoch_source' : $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { $this->assertWPError(ll_tools_admin_quiz_count_signature()); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($previous); }
        $this->assertSame($before, ll_tools_admin_quiz_count_signature());
    }

    public function test_complete_source_guard_recovers_option_absence_cached_on_read_failure(): void
    {
        global $wpdb;
        $option = 'll_tools_count_source_guard_probe';
        update_option($option, 'present', false);
        wp_cache_delete($option, 'options');
        wp_cache_delete('notoptions', 'options');
        $fail = static function ($sql) use ($option) {
            return str_contains($sql, 'SELECT option_value') && str_contains($sql, $option)
                ? 'SELECT * FROM ll_tools_missing_option_source' : $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            $this->assertWPError(ll_tools_with_complete_source_reads(
                static fn() => get_option($option), 'll_tools_admin_quiz_count_source_error'
            ));
        } finally { remove_filter('query', $fail); $wpdb->suppress_errors($previous); }
        try { $this->assertSame('present', get_option($option)); }
        finally { delete_option($option); }
    }

    public function test_source_generation_change_during_work_discards_prepared_checkpoint(): void
    {
        $this->word();
        $this->advanceTo('drafts');
        $before = $this->state();
        $changed = false;
        $race = static function ($sql) use (&$changed) {
            if (!$changed && str_contains($sql, "post_type = 'words' AND post_status = 'draft'")) {
                $changed = true;
                ll_tools_bump_quiz_content_cache_epoch([]);
            }
            return $sql;
        };
        add_filter('query', $race);
        try { $this->assertWPError(ll_tools_admin_quiz_count_rebuild($this->viewer)); }
        finally { remove_filter('query', $race); }
        $this->assertTrue($changed);
        $this->assertSame($before, $this->state());
        $this->drain();
    }

    public function test_reentrant_worker_cannot_advance_the_owned_checkpoint(): void
    {
        $nested = null;
        $filter = 'pre_update_option_' . ll_tools_admin_quiz_count_option($this->viewer);
        $race = function ($value) use (&$nested) { $nested = ll_tools_admin_quiz_count_rebuild($this->viewer); return $value; };
        add_filter($filter, $race);
        try { $this->assertTrue(ll_tools_admin_quiz_count_rebuild($this->viewer)); }
        finally { remove_filter($filter, $race); }
        $this->assertWPError($nested);
        $this->assertSame('ll_tools_mutation_job_locked', $nested->get_error_code());
        $this->drain();
    }

    public function test_exception_releases_lease_and_restores_calling_user(): void
    {
        wp_set_current_user(0);
        $fail = static function ($sql) {
            if (str_contains($sql, 'SELECT term_id FROM')) { throw new RuntimeException('test interrupted read'); }
            return $sql;
        };
        add_filter('query', $fail);
        try { $this->assertWPError(ll_tools_admin_quiz_count_rebuild($this->viewer)); }
        finally { remove_filter('query', $fail); }
        $this->assertSame(0, get_current_user_id());
        $this->assertNull($this->state());
        $lease = ll_tools_mutation_job_acquire('admin-quiz-count', (string) $this->viewer);
        $this->assertIsArray($lease);
        ll_tools_mutation_job_release($lease);
        wp_set_current_user($this->viewer);
        $this->drain();
    }

    public function test_user_deletion_during_first_checkpoint_does_not_leave_state_or_retry(): void
    {
        $deleted = false;
        $filter = 'pre_update_option_' . ll_tools_admin_quiz_count_option($this->viewer);
        $race = function ($value) use (&$deleted) {
            if (!$deleted) { $deleted = true; wp_delete_user($this->viewer); }
            return $value;
        };
        add_filter($filter, $race);
        try { $this->assertFalse(ll_tools_admin_quiz_count_rebuild($this->viewer)); }
        finally { remove_filter($filter, $race); }
        $this->assertTrue($deleted);
        $this->assertNull($this->state());
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$this->viewer]));
    }

    public function test_deleting_viewer_removes_only_their_complete_snapshot_and_event(): void
    {
        $this->word();
        $this->drain();
        ll_tools_admin_quiz_count_schedule($this->viewer);
        $other = self::factory()->user->create();
        update_option(ll_tools_admin_quiz_count_option($other), ['sentinel' => true], false);
        ll_tools_admin_quiz_count_schedule($other);
        wp_delete_user($this->viewer);
        $this->assertNull($this->state());
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$this->viewer]));
        $this->assertSame(['sentinel' => true], get_option(ll_tools_admin_quiz_count_option($other)));
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$other]));
        ll_tools_admin_quiz_count_cleanup($other);
    }

    public function test_revocation_inside_checkpoint_cannot_recreate_a_viewer_job(): void
    {
        $filter = 'pre_update_option_' . ll_tools_admin_quiz_count_option($this->viewer);
        $race = function ($value) {
            $user = new WP_User($this->viewer);
            $user->set_role('subscriber');
            $user->add_cap('view_ll_tools', false);
            ll_tools_admin_quiz_count_cleanup($this->viewer);
            return $value;
        };
        add_filter($filter, $race);
        try { $this->assertFalse(ll_tools_admin_quiz_count_rebuild($this->viewer)); }
        finally { remove_filter($filter, $race); }
        $this->assertNull($this->state());
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$this->viewer]));
    }

    public function test_plugin_deactivation_clears_only_owned_transports_and_retains_snapshots(): void
    {
        $this->drain();
        $count_state = $this->state();
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $ipa_state = ['snapshot' => ['sentinel' => true]];
        update_option(ll_tools_ipa_inventory_option($wordset), $ipa_state, false);
        foreach ([$this->viewer, $this->viewer + 1000] as $id) { ll_tools_admin_quiz_count_schedule($id); }
        wp_schedule_single_event(time() + 60, LL_TOOLS_IPA_INVENTORY_HOOK, [$wordset]);
        wp_schedule_single_event(time() + 60, 'll_tools_admin_count_unrelated_test');
        $role = get_role('administrator');
        $had_capability = $role->has_cap('view_ll_tools');
        try {
            do_action('deactivate_' . plugin_basename(LL_TOOLS_MAIN_FILE));
            foreach ([$this->viewer, $this->viewer + 1000] as $id) {
                $this->assertFalse(wp_next_scheduled(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$id]));
            }
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$wordset]));
            $this->assertNotFalse(wp_next_scheduled('ll_tools_admin_count_unrelated_test'));
            $this->assertSame($count_state, $this->state());
            $this->assertSame($ipa_state, get_option(ll_tools_ipa_inventory_option($wordset)));
        } finally {
            if ($had_capability) { $role->add_cap('view_ll_tools'); }
            wp_clear_scheduled_hook('ll_tools_admin_count_unrelated_test');
            delete_option(ll_tools_ipa_inventory_option($wordset));
        }
    }

    private function state(): ?array
    {
        $state = ll_tools_mutation_job_read_option(ll_tools_admin_quiz_count_option($this->viewer));
        $this->assertFalse(is_wp_error($state));
        return $state;
    }

    private function advanceTo(string $phase): void
    {
        for ($i = 0; $i < 100; $i++) {
            if (($this->state()['phase'] ?? 'categories') === $phase) { return; }
            $this->assertTrue(ll_tools_admin_quiz_count_rebuild($this->viewer));
        }
        $this->fail('Count worker did not reach ' . $phase);
    }

    private function drain(): void
    {
        $this->completeLlToolsSimulatedRequest();
        for ($i = 0; $i < 100; $i++) {
            $this->assertTrue(ll_tools_admin_quiz_count_rebuild($this->viewer));
            if (ll_tools_get_admin_quiz_count_snapshot()['status'] === 'ready') { return; }
        }
        $this->fail('Count worker did not complete.');
    }

    private function category(): int
    {
        $term = self::factory()->term->create(['taxonomy' => 'word-category']);
        update_term_meta($term, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($term, 'll_quiz_option_type', 'text_translation');
        return $term;
    }

    private function word(int $category = 0, string $status = 'publish'): int
    {
        $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => $status, 'post_title' => 'Count word']);
        if ($category) { wp_set_object_terms($id, [$category], 'word-category'); }
        update_post_meta($id, 'word_translation', 'Translation ' . $id);
        return $id;
    }
}
