<?php
declare(strict_types=1);

final class WordsetGrammarRewriteReliabilityTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        delete_option(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION);
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK);
    }

    protected function tearDown(): void
    {
        foreach ((array) ($GLOBALS['ll_tools_mutation_job_owners'] ?? []) as $lease) {
            ll_tools_mutation_job_release($lease);
        }
        delete_option(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION);
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK);
        parent::tearDown();
    }

    public function test_consecutive_canonical_maps_keep_the_checkpoint_locked_and_apply_once(): void
    {
        [$wordset, $words] = $this->fixture(3);
        ll_tools_wordset_sync_plurality_values($wordset, ['a', 'c'], ['b', 'd']);
        ll_tools_wordset_sync_plurality_values($wordset, ['b', 'd'], ['c', 'e']);
        $other = $this->otherConnection();
        $nested = null;
        $other_lock_result = null;
        $lock_name = $this->lockName();
        $filter = static function ($value, $old) use ($wordset, $other, $lock_name, &$nested, &$other_lock_result) {
            if ($nested === null && !empty($old[$wordset]['pending_batch']) && empty($value[$wordset]['pending_batch'])) {
                $other_lock_result = $other->get_var($other->prepare('SELECT GET_LOCK(%s, 0)', $lock_name));
                $nested = ll_tools_wordset_run_grammar_rewrite_batch();
            }
            return $value;
        };
        $size = static fn(): int => 1;
        add_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter, 10, 2);
        add_filter('ll_tools_wordset_grammar_rewrite_batch_size', $size);
        try { $state = $this->drain(); }
        finally {
            remove_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter);
            remove_filter('ll_tools_wordset_grammar_rewrite_batch_size', $size);
            $other->close();
        }
        $this->assertSame([], $nested);
        $this->assertSame('0', (string) $other_lock_result);
        $this->assertSame('completed', $state['status']);
        $this->assertSame(6, $state['processed']);
        $this->assertSame(6, $state['updated']);
        $this->assertValues($words, 'c');
    }

    public function test_another_connection_owning_the_worker_lock_prevents_any_batch_write(): void
    {
        [$wordset, $words] = $this->fixture();
        ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
        $other = $this->otherConnection();
        $name = $this->lockName();
        try {
            $this->assertSame('1', (string) $other->get_var($other->prepare('SELECT GET_LOCK(%s, 0)', $name)));
            $this->assertSame([], ll_tools_wordset_run_grammar_rewrite_batch());
            $this->assertValues($words, 'a');
            $state = ll_tools_wordset_get_grammar_rewrite_state($wordset);
            $this->assertSame(0, $state['tasks'][0]['cursor']);
            $this->assertArrayNotHasKey('pending_batch', $state);
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK));
        } finally {
            $other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)', $name));
            $other->close();
        }
        $this->assertSame('completed', $this->drain()['status']);
        $this->assertValues($words, 'b');
    }

    public function test_concurrent_initial_queue_writes_preserve_both_wordsets(): void
    {
        [$first] = $this->fixture();
        [$second] = $this->fixture();
        $inserted = false;
        $filter = static function ($value) use ($second, &$inserted) {
            if (!$inserted) {
                $inserted = true;
                ll_tools_wordset_sync_plurality_values($second, ['a'], ['c']);
            }
            return $value;
        };
        add_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter);
        try { ll_tools_wordset_sync_plurality_values($first, ['a'], ['b']); }
        finally { remove_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter); }
        $this->assertTrue($inserted);
        $states = ll_tools_wordset_get_grammar_rewrite_states();
        $this->assertCount(2, $states);
        $this->assertSame(['a' => 'b'], $states[$first]['tasks'][0]['map']);
        $this->assertSame(['a' => 'c'], $states[$second]['tasks'][0]['map']);
    }

    public function test_queue_append_during_final_checkpoint_is_merged_without_rejecting_the_save(): void
    {
        [$wordset, $words] = $this->fixture();
        ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
        $appended = false;
        $filter = static function ($value, $old) use ($wordset, &$appended) {
            if (!$appended && !empty($old[$wordset]['pending_batch']) && empty($value[$wordset]['pending_batch'])) {
                $appended = true;
                ll_tools_wordset_sync_plurality_values($wordset, ['b'], ['c']);
            }
            return $value;
        };
        add_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter, 10, 2);
        try { $first = ll_tools_wordset_run_grammar_rewrite_batch(); }
        finally { remove_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter); }
        $this->assertTrue($appended);
        $this->assertSame('queued', $first['status']);
        $this->assertCount(2, $first['tasks']);
        $this->assertValues($words, 'b');
        $this->assertSame('completed', $this->drain()['status']);
        $this->assertValues($words, 'c');
    }

    public function test_failed_state_read_does_not_replace_the_queue_with_an_empty_state(): void
    {
        global $wpdb;
        [$wordset, $words] = $this->fixture();
        ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
        $before = ll_tools_wordset_get_grammar_rewrite_state($wordset);
        $filter = static function (string $sql): string {
            return str_contains($sql, 'SELECT option_value, HEX(option_value) AS option_value_hex')
                && str_contains($sql, LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION)
                ? 'SELECT * FROM ll_tools_missing_grammar_source' : $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $filter);
        try { $result = ll_tools_wordset_run_grammar_rewrite_batch(); }
        finally { remove_filter('query', $filter); $wpdb->suppress_errors($previous); }
        $this->assertSame([], $result);
        $this->assertSame($before, ll_tools_wordset_get_grammar_rewrite_state($wordset));
        $this->assertValues($words, 'a');
    }

    public function test_failed_candidate_or_metadata_read_does_not_exhaust_a_task(): void
    {
        global $wpdb;
        foreach (['candidates', 'metadata'] as $failed_source) {
            [$wordset, $words] = $this->fixture();
            ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
            $failed = false;
            $filter = static function (string $sql) use ($failed_source, &$failed): string {
                $matches = $failed_source === 'candidates'
                    ? str_contains($sql, 'SELECT DISTINCT p.ID') && str_contains($sql, "pm.meta_key = 'll_grammatical_plurality'")
                    : str_contains($sql, 'SELECT meta_id, post_id, meta_value, HEX(meta_value) AS meta_value_hex');
                if ($matches) { $failed = true; return 'SELECT * FROM ll_tools_missing_grammar_source'; }
                return $sql;
            };
            $previous = $wpdb->suppress_errors(true);
            add_filter('query', $filter);
            try { $result = ll_tools_wordset_run_grammar_rewrite_batch(); }
            finally { remove_filter('query', $filter); $wpdb->suppress_errors($previous); }
            $this->assertTrue($failed);
            $this->assertSame('queued', $result['status']);
            $this->assertSame(0, $result['processed']);
            $this->assertSame(0, $result['tasks'][0]['cursor']);
            $this->assertArrayNotHasKey('pending_batch', $result);
            $this->assertValues($words, 'a');
            $this->assertSame('completed', $this->drain()['status']);
            $this->assertValues($words, 'b');
        }
    }

    public function test_failed_pending_batch_write_prevents_metadata_mutation(): void
    {
        [$wordset, $words] = $this->fixture();
        ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
        $blocked = false;
        $filter = static function ($value, $old) use ($wordset, &$blocked) {
            if (!empty($value[$wordset]['pending_batch'])) { $blocked = true; return $old; }
            return $value;
        };
        add_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter, 10, 2);
        try { $state = ll_tools_wordset_run_grammar_rewrite_batch(); }
        finally { remove_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter); }
        $this->assertTrue($blocked);
        $this->assertSame('queued', $state['status']);
        $this->assertArrayNotHasKey('pending_batch', $state);
        $this->assertValues($words, 'a');
    }

    public function test_failed_metadata_write_keeps_the_batch_cursor_and_resumes_frozen_operations(): void
    {
        [$wordset, $words] = $this->fixture(2);
        ll_tools_wordset_queue_grammar_rewrite($wordset, 'll_grammatical_plurality', ['a' => 'b', 'b' => 'c']);
        $filter = static function ($check, $post_id, $key) use ($words) {
            return (int) $post_id === $words[1] && $key === 'll_grammatical_plurality' ? false : $check;
        };
        add_filter('update_post_metadata', $filter, 10, 3);
        try { $first = ll_tools_wordset_run_grammar_rewrite_batch(); }
        finally { remove_filter('update_post_metadata', $filter); }
        $this->assertSame('queued', $first['status']);
        $this->assertSame(0, $first['processed']);
        $this->assertSame(0, $first['tasks'][0]['cursor']);
        $this->assertNotEmpty($first['pending_batch']);
        $this->assertValues([$words[0]], 'b');
        $this->assertValues([$words[1]], 'a');
        $second = $this->drain();
        $this->assertSame('completed', $second['status']);
        $this->assertSame(2, $second['processed']);
        $this->assertSame(2, $second['updated']);
        $this->assertValues($words, 'b');
    }

    public function test_failed_final_checkpoint_does_not_apply_a_non_idempotent_map_twice(): void
    {
        [$wordset, $words] = $this->fixture();
        ll_tools_wordset_queue_grammar_rewrite($wordset, 'll_grammatical_plurality', ['a' => 'b', 'b' => 'c']);
        $first = $this->runWithBlockedFinalCheckpoint($wordset);
        $this->assertNotEmpty($first['pending_batch']);
        $this->assertSame(0, $first['tasks'][0]['cursor']);
        $this->assertValues($words, 'b');
        $second = $this->drain();
        $this->assertSame('completed', $second['status']);
        $this->assertSame(1, $second['processed']);
        $this->assertSame(1, $second['updated']);
        $this->assertArrayNotHasKey('pending_batch', $second);
        $this->assertValues($words, 'b');
    }

    public function test_pending_batch_never_overwrites_a_later_external_edit(): void
    {
        [$wordset, $words] = $this->fixture();
        ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
        $this->runWithBlockedFinalCheckpoint($wordset);
        update_post_meta($words[0], 'll_grammatical_plurality', 'owner correction');
        $state = ll_tools_wordset_run_grammar_rewrite_batch();
        $this->assertSame('failed', $state['status']);
        $this->assertNotEmpty($state['pending_batch']);
        $this->assertSame(0, $state['tasks'][0]['cursor']);
        $this->assertValues($words, 'owner correction');
        ll_tools_wordset_sync_plurality_values($wordset, ['b'], ['c']);
        $appended = ll_tools_wordset_get_grammar_rewrite_state($wordset);
        $this->assertSame('failed', $appended['status']);
        $this->assertCount(2, $appended['tasks']);
        $this->assertSame([], ll_tools_wordset_run_grammar_rewrite_batch());
        $this->assertValues($words, 'owner correction');
    }

    public function test_a_lost_connection_lease_fences_the_metadata_sql_and_preserves_recovery(): void
    {
        global $wpdb;
        [$wordset, $words] = $this->fixture();
        ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
        $other = $this->otherConnection();
        $name = $this->lockName();
        $taken = null;
        $filter = static function (string $sql) use ($wpdb, $other, $name, &$taken): string {
            if ($taken === null && str_starts_with($sql, "UPDATE `{$wpdb->postmeta}`") && str_contains($sql, "`meta_key` = 'll_grammatical_plurality'")) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
                $taken = $other->get_var($other->prepare('SELECT GET_LOCK(%s, 0)', $name));
            }
            return $sql;
        };
        add_filter('query', $filter, 1);
        try {
            $state = ll_tools_wordset_run_grammar_rewrite_batch();
            $this->assertSame('1', (string) $taken);
            $this->assertValues($words, 'a');
            $this->assertNotEmpty($state['pending_batch']);
            $this->assertSame(0, $state['tasks'][0]['cursor']);
            $this->assertSame((string) $other->get_var('SELECT CONNECTION_ID()'), (string) $other->get_var($other->prepare('SELECT IS_USED_LOCK(%s)', $name)));
        } finally {
            remove_filter('query', $filter, 1);
            $other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)', $name));
            $other->close();
        }
        $this->assertSame('completed', $this->drain()['status']);
        $this->assertValues($words, 'b');
    }

    public function test_pending_batch_does_not_rewrite_a_word_moved_to_another_wordset(): void
    {
        [$wordset, $words] = $this->fixture();
        [$other_wordset] = $this->fixture(0);
        ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
        $block = static fn($check, $id, $key) => (int) $id === $words[0] && $key === 'll_grammatical_plurality' ? false : $check;
        add_filter('update_post_metadata', $block, 10, 3);
        try { $pending = ll_tools_wordset_run_grammar_rewrite_batch(); }
        finally { remove_filter('update_post_metadata', $block); }
        $this->assertNotEmpty($pending['pending_batch']);
        $this->assertValues($words, 'a');
        $this->assertNotWPError(wp_set_object_terms($words[0], [$other_wordset], 'wordset', false));
        $state = ll_tools_wordset_run_grammar_rewrite_batch();
        $this->assertValues($words, 'a');
        $this->assertSame('failed', $state['status']);
        $this->assertSame(0, $state['tasks'][0]['cursor']);
    }

    public function test_metadata_sql_rechecks_wordset_membership_after_metadata_hooks(): void
    {
        global $wpdb;
        [$wordset, $words] = $this->fixture();
        ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
        $changed = false;
        $remove_scope = static function ($check, $id, $key) use ($words, &$changed) {
            if ((int) $id === $words[0] && $key === 'll_grammatical_plurality') {
                $changed = true;
                wp_set_object_terms($words[0], [], 'wordset', false);
            }
            return $check;
        };
        add_filter('update_post_metadata', $remove_scope, 10, 3);
        try { $state = ll_tools_wordset_run_grammar_rewrite_batch(); }
        finally { remove_filter('update_post_metadata', $remove_scope); }
        $this->assertTrue($changed);
        $this->assertValues($words, 'a');
        $this->assertNotEmpty($state['pending_batch']);
        $this->assertSame(0, $state['tasks'][0]['cursor']);
    }

    public function test_conflicted_wordset_still_schedules_other_queued_wordsets(): void
    {
        [$first, $first_words] = $this->fixture();
        [$second, $second_words] = $this->fixture();
        ll_tools_wordset_sync_plurality_values($first, ['a'], ['b']);
        $this->runWithBlockedFinalCheckpoint($first);
        ll_tools_wordset_sync_plurality_values($second, ['a'], ['c']);
        update_post_meta($first_words[0], 'll_grammatical_plurality', 'owner correction');
        // WP-Cron consumes its single event before invoking the callback.
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK);

        $state = ll_tools_wordset_run_grammar_rewrite_batch();

        $this->assertSame('failed', $state['status']);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK));
        $this->assertSame('queued', ll_tools_wordset_get_grammar_rewrite_state($second)['status']);
        $this->assertSame('completed', $this->drain()['status']);
        $this->assertValues($first_words, 'owner correction');
        $this->assertValues($second_words, 'c');
    }

    public function test_failed_conflict_checkpoint_keeps_a_recovery_event_scheduled(): void
    {
        [$wordset, $words] = $this->fixture();
        ll_tools_wordset_sync_plurality_values($wordset, ['a'], ['b']);
        $this->runWithBlockedFinalCheckpoint($wordset);
        update_post_meta($words[0], 'll_grammatical_plurality', 'owner correction');
        wp_clear_scheduled_hook(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK);
        $blocked = false;
        $filter = static function ($value, $old) use ($wordset, &$blocked) {
            if (($value[$wordset]['status'] ?? '') === 'failed') {
                $blocked = true;
                return $old;
            }
            return $value;
        };
        add_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter, 10, 2);
        try { $state = ll_tools_wordset_run_grammar_rewrite_batch(); }
        finally { remove_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter); }

        $this->assertTrue($blocked);
        $this->assertSame('running', $state['status']);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK));
        $this->assertSame('failed', ll_tools_wordset_run_grammar_rewrite_batch()['status']);
        $this->assertValues($words, 'owner correction');
    }

    public function test_serialized_looking_labels_preserve_wordpress_metadata_value_semantics(): void
    {
        [$wordset, $words] = $this->fixture();
        update_post_meta($words[0], 'll_grammatical_plurality', 'b:0;');
        ll_tools_wordset_sync_plurality_values($wordset, ['b:0;'], ['N;']);

        $first = $this->runWithBlockedFinalCheckpoint($wordset);

        $this->assertNotEmpty($first['pending_batch']);
        $this->assertValues($words, 'N;');
        $state = $this->drain();
        $this->assertSame('completed', $state['status']);
        $this->assertSame(1, $state['updated']);
        $this->assertValues($words, 'N;');
    }

    private function runWithBlockedFinalCheckpoint(int $wordset): array
    {
        $filter = static function ($value, $old) use ($wordset) {
            return !empty($old[$wordset]['pending_batch']) && empty($value[$wordset]['pending_batch']) ? $old : $value;
        };
        add_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter, 10, 2);
        try { return ll_tools_wordset_run_grammar_rewrite_batch(); }
        finally { remove_filter('pre_update_option_' . LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $filter); }
    }

    private function fixture(int $count = 1): array
    {
        $term = wp_insert_term('Grammar Reliability ' . wp_generate_uuid4(), 'wordset');
        $this->assertNotWPError($term);
        $wordset = (int) $term['term_id'];
        $words = [];
        for ($index = 0; $index < $count; $index++) {
            $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft', 'post_title' => 'Grammar reliability ' . $index]);
            wp_set_object_terms($word, [$wordset], 'wordset', false);
            update_post_meta($word, 'll_grammatical_plurality', 'a');
            $words[] = $word;
        }
        return [$wordset, $words];
    }

    private function drain(): array
    {
        $state = [];
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $state = ll_tools_wordset_run_grammar_rewrite_batch();
            if (in_array(($state['status'] ?? ''), ['completed', 'failed'], true)) { break; }
        }
        return $state;
    }

    private function assertValues(array $words, string $expected): void
    {
        foreach ($words as $word) {
            wp_cache_delete($word, 'post_meta');
            $this->assertSame($expected, get_post_meta($word, 'll_grammatical_plurality', true));
        }
    }

    private function lockName(): string
    {
        global $wpdb;
        return substr('ll_job_' . hash('sha256', DB_NAME . '|' . $wpdb->options . '|wordset_grammar_rewrite|batch'), 0, 64);
    }

    private function otherConnection(): wpdb
    {
        return new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
    }
}
