<?php
declare(strict_types=1);

final class ExpiredTransientMaintenanceTest extends LL_Tools_TestCase
{
    /** @var array<int,string> */
    private array $createdOptions = [];

    /** @var array<int,array{hook:string,callback:callable,priority:int}> */
    private array $filters = [];

    private bool $originalExternalObjectCache = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalExternalObjectCache = (bool) wp_using_ext_object_cache();
        wp_using_ext_object_cache(false);
        delete_option(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_LOCK_OPTION);
    }

    protected function tearDown(): void
    {
        foreach ($this->filters as $filter) {
            remove_filter($filter['hook'], $filter['callback'], $filter['priority']);
        }
        $this->filters = [];

        foreach (array_unique($this->createdOptions) as $optionName) {
            delete_option($optionName);
        }
        $this->createdOptions = [];

        delete_option(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_LOCK_OPTION);
        wp_using_ext_object_cache($this->originalExternalObjectCache);
        parent::tearDown();
    }

    public function test_run_deletes_only_expired_allowlisted_pairs_and_timeout_only_rows(): void
    {
        $suffix = $this->uniqueSuffix('protections');
        $expiredPair = 'll_dict_' . $suffix . '_pair';
        $timeoutOnly = 'll_dict_' . $suffix . '_timeout_only';
        $activePair = 'll_dict_' . $suffix . '_active';
        $gracePair = 'll_dict_' . $suffix . '_grace';
        $valueOnly = 'll_dict_' . $suffix . '_value_only';
        $foreignPair = 'other_plugin_' . $suffix;
        $excludedLlPair = 'll_tools_background_job_' . $suffix;
        $persistentJob = 'll_tools_background_job_' . $suffix . '_persistent';
        $secretValue = 'secret-value-' . $suffix;

        $this->addTransientRows($expiredPair, $secretValue, time() - 10 * MINUTE_IN_SECONDS);
        $this->addTimeoutRow($timeoutOnly, time() - 10 * MINUTE_IN_SECONDS);
        $this->addTransientRows($activePair, 'active-value', time() + HOUR_IN_SECONDS);
        $this->addTransientRows($gracePair, 'grace-value', time() - 2 * MINUTE_IN_SECONDS);
        $this->addValueRow($valueOnly, 'orphan-value');
        $this->addTransientRows($foreignPair, 'foreign-value', time() - HOUR_IN_SECONDS);
        $this->addTransientRows($excludedLlPair, 'operational-value', time() - HOUR_IN_SECONDS);
        $this->addOption($persistentJob, 'persistent-job-state');

        $this->addFilter('ll_tools_expired_transient_maintenance_runtime_seconds', static fn (): float => 2.0);
        $capturedTelemetry = null;
        $capture = static function (array $telemetry) use (&$capturedTelemetry): void {
            $capturedTelemetry = $telemetry;
        };
        add_action('ll_tools_expired_transient_maintenance_telemetry', $capture, 10, 1);

        try {
            $telemetry = ll_tools_run_expired_transient_maintenance();
        } finally {
            remove_action('ll_tools_expired_transient_maintenance_telemetry', $capture, 10);
        }

        $this->assertFalse(get_option('_transient_' . $expiredPair, false));
        $this->assertFalse(get_option('_transient_timeout_' . $expiredPair, false));
        $this->assertFalse(get_option('_transient_timeout_' . $timeoutOnly, false));

        $this->assertSame('active-value', get_option('_transient_' . $activePair));
        $this->assertNotFalse(get_option('_transient_timeout_' . $activePair, false));
        $this->assertSame('grace-value', get_option('_transient_' . $gracePair));
        $this->assertNotFalse(get_option('_transient_timeout_' . $gracePair, false));
        $this->assertSame('orphan-value', get_option('_transient_' . $valueOnly));
        $this->assertSame('foreign-value', get_option('_transient_' . $foreignPair));
        $this->assertNotFalse(get_option('_transient_timeout_' . $foreignPair, false));
        $this->assertSame('operational-value', get_option('_transient_' . $excludedLlPair));
        $this->assertNotFalse(get_option('_transient_timeout_' . $excludedLlPair, false));
        $this->assertSame('persistent-job-state', get_option($persistentJob));

        $this->assertSame(2, $telemetry['selected_count']);
        $this->assertSame(2, $telemetry['processed_count']);
        $this->assertSame(2, $telemetry['deleted_transient_count']);
        $this->assertSame(3, $telemetry['deleted_row_count']);
        $this->assertSame(1, $telemetry['deleted_value_row_count']);
        $this->assertSame(1, $telemetry['deleted_timeout_only_count']);
        $this->assertGreaterThan(0, $telemetry['deleted_value_bytes']);
        $this->assertSame(2, $telemetry['namespaces']['dictionary-cache']['deleted_transient_count']);
        $this->assertSame($telemetry, $capturedTelemetry);

        $encodedTelemetry = wp_json_encode($telemetry);
        $this->assertIsString($encodedTelemetry);
        $this->assertStringNotContainsString($secretValue, $encodedTelemetry);
        $this->assertStringNotContainsString($expiredPair, $encodedTelemetry);
    }

    public function test_conditional_delete_preserves_a_timeout_renewed_after_selection(): void
    {
        global $wpdb;

        $key = 'll_wsp_' . $this->uniqueSuffix('renewed');
        $oldTimeout = time() - YEAR_IN_SECONDS;
        $futureTimeout = time() + HOUR_IN_SECONDS;
        $this->addTransientRows($key, 'renewed-value', $oldTimeout);

        $candidates = ll_tools_expired_transient_maintenance_select_candidates(time() - 5 * MINUTE_IN_SECONDS, 200);
        $candidate = $this->findCandidate($candidates, $key);
        $this->assertNotNull($candidate);

        $updated = $wpdb->update(
            $wpdb->options,
            ['option_value' => (string) $futureTimeout],
            ['option_name' => '_transient_timeout_' . $key],
            ['%s'],
            ['%s']
        );
        $this->assertSame(1, $updated);
        wp_cache_delete('_transient_timeout_' . $key, 'options');

        $result = ll_tools_expired_transient_maintenance_delete_candidate(
            (array) $candidate,
            time() - 5 * MINUTE_IN_SECONDS
        );

        $this->assertFalse($result['deleted']);
        $this->assertSame(0, $result['deleted_rows']);
        $this->assertSame('renewed-value', get_option('_transient_' . $key));
        $this->assertSame((string) $futureTimeout, get_option('_transient_timeout_' . $key));
    }

    public function test_direct_lease_cleanup_preserves_takeover_and_deletes_crashed_expiry(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_expired_transient_maintenance_is_direct_db_lease(
            'll_ap_delete_0123456789abcdef01234567_1'
        ));
        $this->assertFalse(ll_tools_expired_transient_maintenance_is_direct_db_lease(
            'll_ap_delete_receipt_0123456789abcdef0123456789abcdef'
        ));

        $key = 'll_tools_vocab_grid_lock_' . $this->uniqueSuffix('takeover');
        $oldTimeout = time() - YEAR_IN_SECONDS;
        $cutoff = time() - 5 * MINUTE_IN_SECONDS;
        $this->addTransientRows($key, ($cutoff - 1) . '|expired-owner', $oldTimeout);

        $candidates = ll_tools_expired_transient_maintenance_select_candidates(
            $cutoff,
            200,
            array_values(ll_tools_expired_transient_maintenance_direct_db_namespaces())
        );
        $candidate = $this->findCandidate($candidates, $key);
        $this->assertNotNull($candidate);

        $successorValue = (time() + HOUR_IN_SECONDS) . '|successor-owner';
        $updated = $wpdb->update(
            $wpdb->options,
            ['option_value' => $successorValue],
            ['option_name' => '_transient_' . $key],
            ['%s'],
            ['%s']
        );
        $this->assertSame(1, $updated);
        wp_cache_delete('_transient_' . $key, 'options');

        $preserved = ll_tools_expired_transient_maintenance_delete_candidate((array) $candidate, $cutoff);
        $this->assertFalse($preserved['deleted']);
        $this->assertSame($successorValue, get_option('_transient_' . $key));
        $this->assertSame((string) $oldTimeout, get_option('_transient_timeout_' . $key));

        update_option('_transient_' . $key, ($cutoff - 1) . '|crashed-owner', false);
        $deleted = ll_tools_expired_transient_maintenance_delete_candidate((array) $candidate, $cutoff);
        $this->assertTrue($deleted['deleted']);
        $this->assertFalse(get_option('_transient_' . $key, false));
        $this->assertFalse(get_option('_transient_timeout_' . $key, false));
    }

    public function test_public_direct_guards_are_cleaned_with_external_object_cache(): void
    {
        wp_using_ext_object_cache(true);
        $keys = [];
        foreach (['ll_ai_export_build_', 'll_ai_export_inflight_', 'll_ai_export_miss_', 'll_guest_activity_site_'] as $prefix) {
            $key = $prefix . $this->uniqueSuffix('public');
            $keys[] = $key;
            $is_lease = in_array($prefix, ['ll_ai_export_build_', 'll_ai_export_inflight_'], true);
            $this->assertSame($is_lease, ll_tools_expired_transient_maintenance_is_direct_db_lease($key));
            $this->addTransientRows($key, $is_lease ? '1|crashed-owner' : '1', 1);
        }
        $candidates = ll_tools_expired_transient_maintenance_select_candidates(
            time() - 5 * MINUTE_IN_SECONDS, 200,
            array_values(ll_tools_expired_transient_maintenance_direct_db_namespaces())
        );
        foreach ($keys as $key) {
            $candidate = $this->findCandidate($candidates, $key);
            $this->assertNotNull($candidate);
            $result = ll_tools_expired_transient_maintenance_delete_candidate($candidate, time() - 5 * MINUTE_IN_SECONDS);
            $this->assertTrue($result['deleted']);
            $this->assertFalse(get_option('_transient_' . $key, false));
            $this->assertFalse(get_option('_transient_timeout_' . $key, false));
        }
    }

    public function test_batch_limit_is_hard_capped_and_a_run_processes_only_the_configured_batch(): void
    {
        wp_clear_scheduled_hook(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_CONTINUATION_HOOK);
        $this->addFilter('ll_tools_expired_transient_maintenance_batch_limit', static fn (): int => 999);
        $this->assertSame(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_HARD_BATCH_LIMIT, ll_tools_expired_transient_maintenance_batch_limit());
        $this->removeAllFilters();

        $this->addFilter('ll_tools_expired_transient_maintenance_runtime_seconds', static fn (): float => 99.0);
        $this->assertSame(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_MAX_RUNTIME_SECONDS, ll_tools_expired_transient_maintenance_runtime_seconds());
        $this->removeAllFilters();

        $this->addFilter('ll_tools_expired_transient_maintenance_grace_seconds', static fn (): int => 0);
        $this->assertSame(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_MIN_GRACE_SECONDS, ll_tools_expired_transient_maintenance_grace_seconds());
        $this->removeAllFilters();

        $keys = [];
        for ($index = 1; $index <= 4; $index++) {
            $key = 'll_tools_aspect_stats_' . $this->uniqueSuffix('cap_' . $index);
            $keys[] = $key;
            $this->addTransientRows($key, 'value-' . $index, $index);
        }

        $this->addFilter('ll_tools_expired_transient_maintenance_batch_limit', static fn (): int => 2);
        $this->addFilter('ll_tools_expired_transient_maintenance_runtime_seconds', static fn (): float => 2.0);

        $telemetry = ll_tools_run_expired_transient_maintenance();

        $this->assertSame(2, $telemetry['selected_count']);
        $this->assertSame(2, $telemetry['processed_count']);
        $this->assertSame(2, $telemetry['deleted_transient_count']);
        $this->assertSame(1, $telemetry['continuation_scheduled_count']);
        $continuationTimestamp = wp_next_scheduled(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_CONTINUATION_HOOK);
        $this->assertIsInt($continuationTimestamp);
        $remainingTimeouts = 0;
        foreach ($keys as $key) {
            if (get_option('_transient_timeout_' . $key, false) !== false) {
                $remainingTimeouts++;
            }
        }
        $this->assertSame(2, $remainingTimeouts);

        $secondTelemetry = ll_tools_run_expired_transient_maintenance();
        $this->assertSame(2, $secondTelemetry['deleted_transient_count']);
        $this->assertSame(0, $secondTelemetry['continuation_scheduled_count']);
        $this->assertSame(
            $continuationTimestamp,
            wp_next_scheduled(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_CONTINUATION_HOOK)
        );
        wp_clear_scheduled_hook(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_CONTINUATION_HOOK);
    }

    public function test_active_lock_skips_work_and_stale_lock_release_cannot_remove_successor(): void
    {
        $key = 'll_wc_words_' . $this->uniqueSuffix('lock');
        $this->addTransientRows($key, 'locked-value', time() - HOUR_IN_SECONDS);

        $activePayload = ll_tools_expired_transient_maintenance_lock_payload(time() + 10 * MINUTE_IN_SECONDS, 'active-owner');
        $this->addOption(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_LOCK_OPTION, $activePayload);

        $telemetry = ll_tools_run_expired_transient_maintenance();

        $this->assertSame(1, $telemetry['lock_bypass_count']);
        $this->assertSame('locked-value', get_option('_transient_' . $key));
        $this->assertSame($activePayload, get_option(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_LOCK_OPTION));

        delete_option(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_LOCK_OPTION);
        $stalePayload = ll_tools_expired_transient_maintenance_lock_payload(time() - 1, 'stale-owner');
        $this->addOption(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_LOCK_OPTION, $stalePayload);

        $successorPayload = ll_tools_expired_transient_maintenance_acquire_lock(time());
        $this->assertNotSame('', $successorPayload);
        $this->assertNotSame($stalePayload, $successorPayload);
        $this->assertSame($successorPayload, get_option(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_LOCK_OPTION));

        ll_tools_expired_transient_maintenance_release_lock($stalePayload);
        $this->assertSame($successorPayload, get_option(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_LOCK_OPTION));

        ll_tools_expired_transient_maintenance_release_lock($successorPayload);
        $this->assertFalse(get_option(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_LOCK_OPTION, false));
    }

    public function test_candidate_selection_keeps_global_numeric_order_and_deduplicates_overlapping_prefixes(): void
    {
        $suffix = $this->uniqueSuffix('selection');
        $broad = 'll_dict_' . $suffix . '_';
        $narrow = $broad . 'nested_';
        $other = 'll_tools_aspect_stats_' . $suffix . '_';
        $first = $other . 'first';
        $second = $broad . 'second';
        $third = $narrow . 'third';
        $fourth = $broad . 'fourth';
        $this->addOption('_transient_timeout_' . $first, '0005');
        $this->addTransientRows($second, 'é🙂', 5);
        $this->addTransientRows($third, 'nested-value', 6);
        $this->addTransientRows($fourth, 'later-value', 7);
        $this->addTransientRows($broad . 'future', 'future-value', 11);
        foreach (['4x', '-1', '1e2', '1.0', ''] as $index => $invalid) {
            $this->addOption('_transient_timeout_' . $broad . 'invalid_' . $index, $invalid);
        }
        $this->addTransientRows('ll_wsp_' . $suffix . '_excluded', 'excluded-value', 0);
        $this->addValueRow($broad . 'value_only', 'value-only');

        $selected = ll_tools_expired_transient_maintenance_select_candidates(10, 3, [$narrow, $other, $broad, $narrow]);

        $this->assertSame([$first, $second, $third], array_column($selected, 'transient_key'));
        $this->assertSame(['0005', '5', '6'], array_column($selected, 'timeout_value'));
        $this->assertSame([4, 1, 1], array_column($selected, 'timeout_bytes'));
        $this->assertSame([0, strlen('é🙂'), strlen('nested-value')], array_column($selected, 'value_bytes'));
        $this->assertSame(0, $selected[0]['value_option_id']);
        $this->assertSame(['aspect-stats-cache', 'dictionary-cache', 'dictionary-cache'], array_column($selected, 'namespace'));
        $this->assertSame(
            [$first, $second, $third, $fourth],
            array_column(ll_tools_expired_transient_maintenance_select_candidates(10, 4, [$broad, $other]), 'transient_key')
        );
    }

    public function test_candidate_selection_escapes_literal_prefix_wildcards_and_preserves_database_case_matching(): void
    {
        $suffix = $this->uniqueSuffix('literal');
        $prefix = 'll_dict_' . $suffix . '_%_\\literal_';
        $key = $prefix . 'owned';
        $this->addTransientRows($key, 'literal-prefix', 5);
        $this->addTransientRows('ll_dict_' . $suffix . '_anything_Xliteral_owned', 'lookalike', 1);
        $this->addTransientRows('ll_dict_' . $suffix . '_%_literal_owned', 'missing-backslash', 2);

        $selected = ll_tools_expired_transient_maintenance_select_candidates(10, 200, [$prefix]);
        $this->assertSame([$key], array_column($selected, 'transient_key'));
        $caseSelected = ll_tools_expired_transient_maintenance_select_candidates(10, 200, ['LL_DICT_' . substr($prefix, strlen('ll_dict_'))]);
        $this->assertSame($selected, $caseSelected);
    }

    /** @return array<string,array{bool}> */
    public static function slowCandidateOutcomes(): array
    {
        return ['expired candidate' => [false], 'renewed candidate' => [true]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('slowCandidateOutcomes')]
    public function test_slow_candidate_selection_still_attempts_one_delete_before_the_soft_deadline_stops_work(bool $renewFirst): void
    {
        global $wpdb;

        $suffix = $this->uniqueSuffix('slow_selection');
        $first = 'll_dict_' . $suffix . '_first';
        $second = 'll_dict_' . $suffix . '_second';
        $this->addTransientRows($first, 'first-value', 1);
        $this->addTransientRows($second, 'second-value', 2);
        $this->addFilter('ll_tools_expired_transient_maintenance_batch_limit', static fn (): int => 2);
        $this->addFilter('ll_tools_expired_transient_maintenance_runtime_seconds', static fn (): float => 0.05);
        $selections = 0;
        $renewed = false;
        $this->addFilter('query', static function (string $query) use (&$selections, &$renewed, $renewFirst, $first, $wpdb): string {
            if (strpos($query, 'SELECT timeout_row.option_id AS timeout_option_id') !== false) {
                $selections++;
                usleep(60000);
            }
            if ($renewFirst && !$renewed && strpos($query, 'DELETE timeout_row, value_row') !== false) {
                $renewed = true;
                $wpdb->update($wpdb->options, ['option_value' => (string) (time() + HOUR_IN_SECONDS)], ['option_name' => '_transient_timeout_' . $first]);
                wp_cache_delete('_transient_timeout_' . $first, 'options');
            }
            return $query;
        });
        wp_clear_scheduled_hook(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_CONTINUATION_HOOK);
        try {
            $telemetry = ll_tools_run_expired_transient_maintenance();

            $this->assertSame(1, $selections);
            $this->assertSame(2, $telemetry['selected_count']);
            $this->assertSame(1, $telemetry['processed_count']);
            $this->assertSame($renewFirst ? 0 : 1, $telemetry['deleted_transient_count']);
            $this->assertSame($renewFirst ? 1 : 0, $telemetry['renewed_race_count']);
            $this->assertSame(1, $telemetry['wall_time_stop_count']);
            $this->assertSame(1, $telemetry['continuation_scheduled_count']);
            $this->assertSame($renewFirst ? 'first-value' : false, get_option('_transient_' . $first, false));
            $this->assertSame('second-value', get_option('_transient_' . $second));
        } finally {
            wp_clear_scheduled_hook(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_CONTINUATION_HOOK);
        }
    }

    public function test_external_object_cache_cleans_direct_guard_rows_but_bypasses_general_cache_rows(): void
    {
        $key = 'll_vl_grid_' . $this->uniqueSuffix('external_cache');
        $guardKey = 'll_tools_login_attempt_' . $this->uniqueSuffix('external_guard');
        $this->addTransientRows($key, 'external-cache-value', time() - HOUR_IN_SECONDS);
        $this->addTransientRows($guardKey, '1', time() - HOUR_IN_SECONDS);
        wp_using_ext_object_cache(true);

        $telemetry = ll_tools_run_expired_transient_maintenance();

        $this->assertSame(1, $telemetry['external_cache_bypass_count']);
        $this->assertSame(1, $telemetry['selected_count']);
        $this->assertSame(1, $telemetry['deleted_transient_count']);
        $this->assertFalse(get_option('_transient_' . $guardKey, false));
        $this->assertFalse(get_option('_transient_timeout_' . $guardKey, false));
        $this->assertSame('external-cache-value', get_option('_transient_' . $key));
        $this->assertNotFalse(get_option('_transient_timeout_' . $key, false));
    }

    public function test_schedule_is_hourly_idempotent_and_clearable(): void
    {
        wp_clear_scheduled_hook(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_HOOK);
        wp_clear_scheduled_hook(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_CONTINUATION_HOOK);
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_HOOK));

        ll_tools_schedule_expired_transient_maintenance();
        $firstTimestamp = wp_next_scheduled(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_HOOK);
        $this->assertIsInt($firstTimestamp);
        $this->assertSame('hourly', wp_get_schedule(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_HOOK));

        ll_tools_schedule_expired_transient_maintenance();
        $this->assertSame($firstTimestamp, wp_next_scheduled(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_HOOK));

        ll_tools_clear_expired_transient_maintenance_schedule();
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_HOOK));
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_EXPIRED_TRANSIENT_MAINTENANCE_CONTINUATION_HOOK));

        // Restore the normal plugin runtime state for any later integration tests.
        ll_tools_schedule_expired_transient_maintenance();
    }

    private function uniqueSuffix(string $label): string
    {
        return 'codex_' . preg_replace('/[^a-z0-9_]/', '_', strtolower($label)) . '_' . strtolower(wp_generate_password(10, false, false));
    }

    private function addOption(string $optionName, string $value): void
    {
        delete_option($optionName);
        $this->assertTrue(add_option($optionName, $value, '', false));
        $this->createdOptions[] = $optionName;
    }

    private function addValueRow(string $transientKey, string $value): void
    {
        $this->addOption('_transient_' . $transientKey, $value);
    }

    private function addTimeoutRow(string $transientKey, int $timeout): void
    {
        $this->addOption('_transient_timeout_' . $transientKey, (string) $timeout);
    }

    private function addTransientRows(string $transientKey, string $value, int $timeout): void
    {
        $this->addValueRow($transientKey, $value);
        $this->addTimeoutRow($transientKey, $timeout);
    }

    private function addFilter(string $hook, callable $callback, int $priority = 10): void
    {
        add_filter($hook, $callback, $priority);
        $this->filters[] = [
            'hook' => $hook,
            'callback' => $callback,
            'priority' => $priority,
        ];
    }

    private function removeAllFilters(): void
    {
        foreach ($this->filters as $filter) {
            remove_filter($filter['hook'], $filter['callback'], $filter['priority']);
        }
        $this->filters = [];
    }

    /**
     * @param array<int,array<string,mixed>> $candidates
     * @return array<string,mixed>|null
     */
    private function findCandidate(array $candidates, string $transientKey): ?array
    {
        foreach ($candidates as $candidate) {
            if (($candidate['transient_key'] ?? '') === $transientKey) {
                return $candidate;
            }
        }

        return null;
    }
}
