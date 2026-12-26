<?php
declare(strict_types=1);

final class IpaKeyboardInventoryTest extends LL_Tools_TestCase
{
    private array $wordsets = [];

    protected function tearDown(): void
    {
        foreach ($this->wordsets as $id) {
            delete_option(ll_tools_ipa_inventory_option($id));
            wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        }
        parent::tearDown();
    }

    public function test_modal_uses_off_page_symbols_and_letter_aids_without_scanning_recordings(): void
    {
        $id = $this->wordset();
        [$first] = $this->recording($id, 'a', 'a');
        $this->recording($id, 'sha', 'ʃa');
        $this->drain($id);
        $queries = [];
        $observe = static function ($sql) use (&$queries) {
            $queries[] = $sql;
            return $sql;
        };
        add_filter('query', $observe);
        try {
            $config = ll_tools_word_grid_build_base_frontend_config([
                'wordset_id' => $id, 'can_edit_words' => true, 'specific_word_ids' => [$first],
            ]);
        } finally { remove_filter('query', $observe); }
        $this->assertContains('ʃ', $config['ipaSpecialChars']);
        $this->assertNotEmpty($config['ipaLetterMap']);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString("post_type = 'word_audio'", $sql);
            $this->assertStringNotContainsString("post_type = 'words'", $sql);
        }
    }

    public function test_cold_read_schedules_work_and_resumes_with_a_strict_batch_limit(): void
    {
        $id = $this->wordset();
        foreach (['ʃ', 'ʒ', 'ɬ', 'ɛ', 'ʔ'] as $symbol) { $this->recording($id, 'a', $symbol); }
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        $before = get_option(ll_tools_ipa_inventory_option($id));
        $this->assertSame([], ll_tools_ipa_inventory_get($id)['symbols']);
        $this->assertSame($before, get_option(ll_tools_ipa_inventory_option($id)));
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
        $limit = static fn(): int => 2;
        add_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $limit);
        try {
            $first = ll_tools_ipa_inventory_step($id);
            $this->assertSame(2, $first['processed']);
            $this->assertSame([], ll_tools_ipa_inventory_get($id)['symbols']);
            $second = ll_tools_ipa_inventory_step($id);
            $this->assertSame(4, $second['processed']);
            $this->assertSame([], ll_tools_ipa_inventory_get($id)['symbols']);
            $final = ll_tools_ipa_inventory_step($id);
            $this->assertSame('complete', $final['state']);
            $this->assertSame(5, $final['processed']);
            $this->assertCount(5, ll_tools_ipa_inventory_get($id)['symbols']);
        } finally { remove_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $limit); }
    }

    public function test_duplicate_occurrences_and_last_recording_removal_are_recounted(): void
    {
        $id = $this->wordset();
        [, $first] = $this->recording($id, 'a', 'ˈʃˌʃ');
        [, $second] = $this->recording($id, 'a', 'ʃ');
        $snapshot = $this->drain($id);
        $this->assertSame(2, $snapshot['recording_counts']['ʃ']);
        $this->assertSame(3, $snapshot['occurrence_counts']['ʃ']);
        $this->assertSame(['ʃ'], $snapshot['symbols'], 'Standalone stress marks are not wordset symbols.');
        wp_delete_post($first, true);
        $this->assertSame($snapshot, ll_tools_ipa_inventory_get($id), 'Dirty reads retain the last complete inventory.');
        $snapshot = $this->drain($id);
        $this->assertSame(1, $snapshot['recording_counts']['ʃ']);
        wp_delete_post($second, true);
        $this->assertSame([], $this->drain($id)['symbols']);
    }

    public function test_review_flags_rebuild_symbols_but_preserve_letter_alignment_semantics(): void
    {
        $id = $this->wordset();
        [, $first] = $this->recording($id, 'sha', 'ʃa');
        [, $second] = $this->recording($id, 'sha', 'ʃa');
        $initial = $this->drain($id);
        update_post_meta($first, 'll_auto_transcription_review_fields', ['recording_ipa' => true]);
        $snapshot = $this->drain($id);
        $this->assertSame(1, $snapshot['recording_counts']['ʃ']);
        $this->assertSame($initial['letter_map'], $snapshot['letter_map']);
        update_post_meta($second, 'll_auto_transcription_needs_review', 1);
        $this->assertSame([], $this->drain($id)['symbols']);
        delete_post_meta($first, 'll_auto_transcription_review_fields');
        $this->assertSame(1, $this->drain($id)['recording_counts']['ʃ']);
    }

    public function test_recording_parent_move_invalidates_both_wordsets_and_old_samples_are_private(): void
    {
        $first = $this->wordset();
        $second = $this->wordset();
        [, $recording] = $this->recording($first, 'sha', 'ʃa');
        [$destination] = $this->recording($second, 'a', 'a');
        $this->drain($first);
        $this->drain($second);
        wp_update_post(['ID' => $recording, 'post_parent' => $destination]);
        $this->assertTrue(get_option(ll_tools_ipa_inventory_option($first))['dirty']);
        $this->assertTrue(get_option(ll_tools_ipa_inventory_option($second))['dirty']);
        $this->assertSame([], ll_tools_ipa_keyboard_build_sample_payloads([$recording], $first));
        $this->assertSame([], $this->drain($first)['symbols']);
        $this->assertContains('ʃ', $this->drain($second)['symbols']);
    }

    public function test_wordset_membership_removal_and_word_status_changes_refresh_each_scope(): void
    {
        $first = $this->wordset();
        $second = $this->wordset();
        [$word] = $this->recording($first, 'sha', 'ʃa');
        wp_set_object_terms($word, [$first, $second], 'wordset');
        $this->assertContains('ʃ', $this->drain($first)['symbols']);
        $this->assertContains('ʃ', $this->drain($second)['symbols']);
        wp_remove_object_terms($word, [$first], 'wordset');
        $this->assertSame([], $this->drain($first)['symbols']);
        $this->assertContains('ʃ', $this->drain($second)['symbols']);
        wp_update_post(['ID' => $word, 'post_status' => 'draft']);
        $this->assertSame([], $this->drain($second)['symbols']);
    }

    public function test_recording_unpublish_and_word_deletion_remove_the_last_occurrence(): void
    {
        $id = $this->wordset();
        [$word, $recording] = $this->recording($id, 'sha', 'ʃa');
        $this->drain($id);
        wp_update_post(['ID' => $recording, 'post_status' => 'draft']);
        $this->assertSame([], $this->drain($id)['symbols']);
        wp_update_post(['ID' => $recording, 'post_status' => 'publish']);
        $this->assertSame('draft', get_post_status($word), 'Restoring audio does not automatically publish its parent.');
        $this->assertSame([], $this->drain($id)['symbols']);
        wp_update_post(['ID' => $word, 'post_status' => 'publish']);
        $this->assertContains('ʃ', $this->drain($id)['symbols']);
        wp_delete_post($word, true);
        $this->assertSame([], $this->drain($id)['symbols']);
    }

    public function test_manual_symbols_maps_and_blocklists_are_live_without_rebuilding(): void
    {
        $id = $this->wordset();
        $this->recording($id, 'sha', 'ʃa');
        $snapshot = $this->drain($id);
        $state = get_option(ll_tools_ipa_inventory_option($id));
        update_term_meta($id, 'll_wordset_ipa_manual_symbols', ['ɬ']);
        update_term_meta($id, 'll_wordset_ipa_letter_manual_map', ['x' => ['ɬ']]);
        $letter = (string) array_key_first($snapshot['letter_map']);
        $symbol = (string) array_key_first($snapshot['letter_map'][$letter]);
        update_term_meta($id, 'll_wordset_ipa_letter_blocklist', [$letter => [$symbol]]);
        $config = ll_tools_word_grid_build_base_frontend_config(['wordset_id' => $id, 'can_edit_words' => true, 'specific_word_ids' => [1]]);
        $this->assertContains('ɬ', $config['ipaSpecialChars']);
        $this->assertContains('ɬ', $config['ipaLetterMap']['x']);
        $this->assertNotContains($symbol, $config['ipaLetterMap'][$letter] ?? []);
        $this->assertSame($state, get_option(ll_tools_ipa_inventory_option($id)));
    }

    public function test_mode_and_language_changes_do_not_serve_incompatible_pairs(): void
    {
        $id = $this->wordset();
        $this->recording($id, 'Ina', 'ɨna');
        update_term_meta($id, 'll_language', 'en');
        $this->drain($id);
        update_term_meta($id, 'll_language', 'tr');
        $this->assertSame([], ll_tools_ipa_inventory_get($id));
        $this->assertSame(1, $this->drain($id)['letter_map']['ı']['ɨ']);
        update_term_meta($id, LL_TOOLS_WORDSET_RECORDING_TRANSCRIPTION_MODE_META_KEY, 'transliteration');
        $this->assertSame([], ll_tools_ipa_inventory_get($id));
        $this->assertSame('transliteration', $this->drain($id)['settings']['mode']);
    }

    public function test_warm_reads_do_not_rebuild_and_missing_cron_is_repaired_when_stale(): void
    {
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'sha', 'ʃa');
        $snapshot = $this->drain($id);
        $state = get_option(ll_tools_ipa_inventory_option($id));
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        for ($i = 0; $i < 3; $i++) { $this->assertSame($snapshot, ll_tools_ipa_inventory_get($id)); }
        $this->assertSame($state, get_option(ll_tools_ipa_inventory_option($id)));
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
        update_post_meta($recording, 'recording_ipa', 'ʒ');
        $first = get_option(ll_tools_ipa_inventory_option($id));
        update_post_meta($recording, 'recording_text', 'zha');
        $this->assertSame($first, get_option(ll_tools_ipa_inventory_option($id)), 'Repeated invalidations coalesce before work starts.');
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        ll_tools_ipa_inventory_get($id);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
    }

    public function test_legacy_language_option_change_queues_only_the_requested_scope(): void
    {
        $previous = get_option('ll_target_language', null);
        $id = $this->wordset();
        $this->recording($id, 'Ina', 'ɨna');
        try {
            update_option('ll_target_language', 'en');
            $this->drain($id);
            update_option('ll_target_language', 'tr');
            wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
            $this->assertSame([], ll_tools_ipa_inventory_get($id));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
            $this->assertSame(1, $this->drain($id)['letter_map']['ı']['ɨ']);
        } finally {
            if ($previous === null) { delete_option('ll_target_language'); }
            else { update_option('ll_target_language', $previous); }
        }
    }

    public function test_periodic_refresh_detects_out_of_band_removal(): void
    {
        global $wpdb;
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'sha', 'ʃa');
        $this->drain($id);
        $wpdb->update($wpdb->postmeta, ['meta_value' => 'a'], ['post_id' => $recording, 'meta_key' => 'recording_ipa']);
        wp_cache_delete($recording, 'post_meta');
        $this->assertFalse(get_option(ll_tools_ipa_inventory_option($id))['dirty']);
        do_action(LL_TOOLS_IPA_INVENTORY_HOOK, $id);
        $this->assertSame([], ll_tools_ipa_inventory_get($id)['symbols']);
    }

    public function test_failed_source_query_keeps_snapshot_and_retries_without_losing_symbols(): void
    {
        global $wpdb;
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'sha', 'ʃa');
        $snapshot = $this->drain($id);
        update_post_meta($recording, 'recording_ipa', 'ʒ');
        $fail = static function ($sql) {
            return str_contains($sql, 'SELECT a.ID, a.post_parent') ? 'SELECT * FROM ll_tools_missing_ipa_source' : $sql;
        };
        $old = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { $result = ll_tools_ipa_inventory_step($id); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($old); }
        $this->assertWPError($result);
        $this->assertSame($snapshot, ll_tools_ipa_inventory_get($id));
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
        $this->assertSame(['ʒ'], $this->drain($id)['symbols']);
    }

    public function test_failed_publication_preserves_the_complete_snapshot_and_retries_exactly_once(): void
    {
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'sha', 'ʃa');
        $snapshot = $this->drain($id);
        update_post_meta($recording, 'recording_ipa', 'ʒʒ');
        $fail = static fn($next, $old) => empty($next['dirty']) ? $old : $next;
        add_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $fail, 10, 2);
        try { $result = ll_tools_ipa_inventory_step($id); }
        finally { remove_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $fail); }
        $this->assertWPError($result);
        $this->assertSame($snapshot, ll_tools_ipa_inventory_get($id));
        $this->assertSame(2, $this->drain($id)['occurrence_counts']['ʒ']);
    }

    public function test_failed_metadata_hydration_cannot_publish_an_empty_inventory(): void
    {
        global $wpdb;
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'sha', 'ʃa');
        $snapshot = $this->drain($id);
        update_post_meta($recording, 'recording_ipa', 'ʒ');
        wp_cache_delete($recording, 'post_meta');
        $fail = static function ($sql) use ($wpdb) {
            return str_contains($sql, 'SELECT post_id, meta_key, meta_value FROM ' . $wpdb->postmeta)
                ? 'SELECT * FROM ll_tools_missing_ipa_meta' : $sql;
        };
        $old = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { $result = ll_tools_ipa_inventory_step($id); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($old); }
        $this->assertWPError($result);
        $this->assertSame($snapshot, ll_tools_ipa_inventory_get($id));
        $this->assertSame(['ʒ'], $this->drain($id)['symbols']);
    }

    public function test_failed_dirty_checkpoint_is_repaired_by_the_queued_refresh(): void
    {
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'sha', 'ʃa');
        $snapshot = $this->drain($id);
        $fail = static fn($next, $old) => $old;
        add_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $fail, 10, 2);
        try { update_post_meta($recording, 'recording_ipa', 'ʒ'); }
        finally { remove_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $fail); }
        $this->assertFalse(get_option(ll_tools_ipa_inventory_option($id))['dirty']);
        $this->assertSame($snapshot, ll_tools_ipa_inventory_get($id));
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
        do_action(LL_TOOLS_IPA_INVENTORY_HOOK, $id);
        $this->assertSame(['ʒ'], ll_tools_ipa_inventory_get($id)['symbols']);
    }

    public function test_failed_settings_hydration_does_not_replace_or_poison_the_snapshot(): void
    {
        global $wpdb;
        $id = $this->wordset();
        $this->recording($id, 'Ina', 'ɨna');
        update_term_meta($id, 'll_language', 'en');
        $snapshot = $this->drain($id);
        update_term_meta($id, 'll_language', 'tr');
        wp_cache_delete($id, 'term_meta');
        $fail = static function ($sql) use ($wpdb) {
            return str_contains($sql, 'SELECT term_id, meta_key, meta_value FROM ' . $wpdb->termmeta)
                ? 'SELECT * FROM ll_tools_missing_ipa_settings' : $sql;
        };
        $old = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { $result = ll_tools_ipa_inventory_step($id); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($old); }
        $this->assertWPError($result);
        $this->assertSame($snapshot, get_option(ll_tools_ipa_inventory_option($id))['snapshot']);
        $this->assertSame(1, $this->drain($id)['letter_map']['ı']['ɨ']);
    }

    public function test_unrelated_word_and_recording_titles_do_not_dirty_a_complete_inventory(): void
    {
        $id = $this->wordset();
        [$word, $recording] = $this->recording($id, 'sha', 'ʃa');
        $this->drain($id);
        $before = get_option(ll_tools_ipa_inventory_option($id));
        wp_update_post(['ID' => $word, 'post_title' => 'Renamed word']);
        wp_update_post(['ID' => $recording, 'post_title' => 'Renamed recording']);
        update_post_meta($word, 'word_translation', 'translation');
        update_post_meta($recording, 'recording_translation', 'translation');
        $this->assertSame($before, get_option(ll_tools_ipa_inventory_option($id)));
    }

    public function test_edit_during_first_batch_cannot_publish_a_mixed_snapshot(): void
    {
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'sha', 'ʃa');
        $snapshot = $this->drain($id);
        update_post_meta($recording, 'recording_ipa', 'ʒ');
        $changed = false;
        $race = static function ($next) use ($recording, &$changed) {
            if (!$changed && empty($next['dirty'])) {
                $changed = true;
                update_post_meta($recording, 'recording_ipa', 'ɬ');
            }
            return $next;
        };
        add_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $race);
        try { $result = ll_tools_ipa_inventory_step($id); }
        finally { remove_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $race); }
        $this->assertTrue($changed);
        $this->assertWPError($result);
        $this->assertSame($snapshot, ll_tools_ipa_inventory_get($id));
        $this->assertSame(['ɬ'], $this->drain($id)['symbols']);
    }

    public function test_another_worker_cannot_process_the_same_checkpoint(): void
    {
        $id = $this->wordset();
        $this->recording($id, 'sha', 'ʃa');
        $lease = ll_tools_mutation_job_acquire('ipa_inventory', (string) $id);
        $this->assertIsArray($lease);
        try { $this->assertWPError(ll_tools_ipa_inventory_step($id)); }
        finally { ll_tools_mutation_job_release($lease); }
        $this->assertSame(['ʃ'], $this->drain($id)['symbols']);
    }

    public function test_deleted_wordset_during_initial_checkpoint_leaves_no_orphan_job(): void
    {
        $id = $this->wordset();
        $this->recording($id, 'sha', 'ʃa');
        delete_option(ll_tools_ipa_inventory_option($id));
        $deleted = false;
        $race = static function ($next) use ($id, &$deleted) {
            if (!$deleted && !empty($next['job']['initializing'])) {
                $deleted = true;
                wp_delete_term($id, 'wordset');
            }
            return $next;
        };
        add_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $race);
        try { $result = ll_tools_ipa_inventory_step($id); }
        finally { remove_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $race); }
        $this->assertTrue($deleted);
        $this->assertWPError($result);
        $this->assertFalse(get_option(ll_tools_ipa_inventory_option($id)));
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
    }

    public function test_legacy_review_field_encodings_match_admin_and_cron_inventory_rules(): void
    {
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'sha', 'ʃa');
        foreach ([[], 'ipa', ['pronunciation' => true], ['recording_ipa']] as $fields) {
            update_post_meta($recording, 'll_auto_transcription_review_fields', $fields);
            update_post_meta($recording, 'll_auto_transcription_needs_review', 1);
            $this->assertFalse(ll_tools_word_grid_recording_ipa_is_reviewed($recording));
            $this->assertSame([], $this->drain($id)['symbols']);
        }
        update_post_meta($recording, 'll_auto_transcription_review_fields', ['recording_text' => true]);
        $this->assertTrue(ll_tools_word_grid_recording_ipa_is_reviewed($recording));
        $this->assertSame(['ʃ'], $this->drain($id)['symbols']);
    }

    public function test_failed_cron_schedule_never_triggers_a_synchronous_scan_and_next_read_repairs_it(): void
    {
        $id = $this->wordset();
        $this->recording($id, 'sha', 'ʃa');
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        $before = get_option(ll_tools_ipa_inventory_option($id));
        $fail = static fn() => false;
        add_filter('pre_schedule_event', $fail);
        try { $this->assertSame([], ll_tools_ipa_inventory_get($id)['symbols']); }
        finally { remove_filter('pre_schedule_event', $fail); }
        $this->assertSame($before, get_option(ll_tools_ipa_inventory_option($id)));
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
        ll_tools_ipa_inventory_get($id);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
    }

    public function test_source_change_advances_a_later_periodic_event(): void
    {
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'sha', 'ʃa');
        $this->drain($id);
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        ll_tools_ipa_inventory_schedule($id, HOUR_IN_SECONDS);
        $this->assertGreaterThan(time() + 60, wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
        update_post_meta($recording, 'recording_ipa', 'ʒ');
        $this->assertLessThanOrEqual(time() + 8, wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
    }

    public function test_non_editor_config_contains_no_inventory_from_a_private_scope(): void
    {
        $id = $this->wordset();
        update_term_meta($id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $this->recording($id, 'sha', 'ʃa');
        $this->drain($id);
        $config = ll_tools_word_grid_build_base_frontend_config(['wordset_id' => $id, 'can_edit_words' => false]);
        $this->assertSame([], $config['ipaSpecialChars']);
        $this->assertSame([], $config['ipaLetterMap']);
        $other = $this->wordset();
        $this->assertSame([], ll_tools_word_grid_get_wordset_reviewed_ipa_symbol_inventory($other, [1])['symbols']);
    }

    public function test_legacy_schedule_preserves_the_filtered_delay_without_synchronous_work(): void
    {
        $id = $this->wordset();
        [$word] = $this->recording($id, 'sha', 'ʃa');
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        $seen = [];
        $delay = static function ($seconds, $word_id) use (&$seen): int {
            $seen = [$seconds, $word_id];
            return 45;
        };
        add_filter('ll_tools_word_grid_ipa_rebuild_delay_seconds', $delay, 10, 2);
        $started = time();
        try { ll_tools_word_grid_schedule_wordset_ipa_rebuild($word, 23); }
        finally { remove_filter('ll_tools_word_grid_ipa_rebuild_delay_seconds', $delay); }
        $this->assertSame([23, $word], $seen);
        $scheduled = wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        $this->assertGreaterThanOrEqual($started + 45, $scheduled);
        $this->assertLessThanOrEqual(time() + 45, $scheduled);
        $this->assertEmpty(get_option(ll_tools_ipa_inventory_option($id))['snapshot'] ?? []);
    }

    public function test_cron_groups_batches_and_stops_at_completion_with_only_periodic_refresh(): void
    {
        $id = $this->wordset();
        foreach (['ʃ', 'ʒ', 'ɬ', 'ɛ', 'ʔ'] as $symbol) { $this->recording($id, 'a', $symbol); }
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        $limit = static fn(): int => 2;
        $checkpoints = [];
        $watch = static function ($value) use (&$checkpoints) {
            if (empty($value['job']['initializing'])) { $checkpoints[] = $value['job']['processed'] ?? 0; }
            return $value;
        };
        add_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $limit);
        add_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $watch);
        try { ll_tools_ipa_inventory_run($id); }
        finally {
            remove_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $limit);
            remove_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $watch);
        }
        $this->assertSame([2, 4, 5], $checkpoints, 'Completion must not start a new generation in this cron invocation.');
        $this->assertCount(5, ll_tools_ipa_inventory_get($id)['symbols']);
        $this->assertGreaterThanOrEqual(time() + ll_tools_ipa_inventory_ttl() - 2, wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
    }

    public function test_completed_cron_callback_does_not_cancel_a_concurrent_source_edit_event(): void
    {
        $id = $this->wordset();
        [, $recording] = $this->recording($id, 'a', 'ʃ');
        $this->drain($id);
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        $edited = false;
        $edit = static function ($value, $event) use ($id, $recording, &$edited) {
            if (!$edited && $event->hook === LL_TOOLS_IPA_INVENTORY_HOOK && $event->args === [$id]) {
                $edited = true;
                update_post_meta($recording, 'recording_ipa', 'ʒ');
            }
            return $value;
        };
        add_filter('pre_schedule_event', $edit, 10, 2);
        try { ll_tools_ipa_inventory_run($id); }
        finally { remove_filter('pre_schedule_event', $edit); }
        $this->assertTrue($edited);
        $this->assertTrue(get_option(ll_tools_ipa_inventory_option($id))['dirty']);
        $this->assertLessThanOrEqual(time() + 8, wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
        $this->assertSame(['ʒ'], $this->drain($id)['symbols']);
    }

    public function test_cron_keeps_a_continuation_after_its_twenty_step_work_bound(): void
    {
        $id = $this->wordset();
        for ($i = 0; $i < 21; ++$i) { $this->recording($id, 'a', 'ʃ'); }
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        $limit = static fn(): int => 1;
        add_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $limit);
        try { ll_tools_ipa_inventory_run($id); }
        finally { remove_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $limit); }
        $job = get_option(ll_tools_ipa_inventory_option($id))['job'];
        $this->assertSame('running', $job['state']);
        $this->assertGreaterThan(1, $job['processed']);
        $this->assertLessThanOrEqual(20, $job['processed']);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
        $this->assertLessThanOrEqual(time() + 8, wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
    }

    public function test_cron_stops_after_a_slow_batch_and_keeps_its_retry_event(): void
    {
        $id = $this->wordset();
        $this->recording($id, 'a', 'ʃ');
        $this->recording($id, 'a', 'ʒ');
        wp_clear_scheduled_hook(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]);
        $limit = static fn(): int => 1;
        $slow = static function ($value) {
            if (($value['job']['processed'] ?? 0) === 1) { usleep(2100000); }
            return $value;
        };
        add_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $limit);
        add_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $slow);
        try { ll_tools_ipa_inventory_run($id); }
        finally {
            remove_filter('ll_tools_ipa_keyboard_aggregate_rebuild_batch_size', $limit);
            remove_filter('pre_update_option_' . ll_tools_ipa_inventory_option($id), $slow);
        }
        $this->assertSame(1, get_option(ll_tools_ipa_inventory_option($id))['job']['processed']);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
        $this->assertLessThanOrEqual(time() + 8, wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
    }

    public function test_cron_stops_on_source_failure_and_preserves_its_retry(): void
    {
        global $wpdb;
        $id = $this->wordset();
        $this->recording($id, 'a', 'ʃ');
        $failures = 0;
        $fail = static function ($sql) use (&$failures) {
            if (str_contains($sql, "post_type = 'word_audio'") && str_contains($sql, 'MAX(')) {
                ++$failures;
                return 'SELECT * FROM ll_tools_missing_ipa_cron_source';
            }
            return $sql;
        };
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try { ll_tools_ipa_inventory_run($id); }
        finally { remove_filter('query', $fail); $wpdb->suppress_errors($suppressed); }
        $this->assertSame(1, $failures);
        $this->assertSame([], ll_tools_ipa_inventory_get($id)['symbols']);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_IPA_INVENTORY_HOOK, [$id]));
    }

    private function wordset(): int
    {
        $term = wp_insert_term('Inventory ' . wp_generate_uuid4(), 'wordset');
        $this->assertIsArray($term);
        $id = (int) $term['term_id'];
        $this->wordsets[] = $id;
        update_term_meta($id, LL_TOOLS_WORDSET_RECORDING_TRANSCRIPTION_MODE_META_KEY, 'ipa');
        return $id;
    }

    private function recording(int $wordset, string $text, string $ipa): array
    {
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => $text]);
        wp_set_object_terms($word, [$wordset], 'wordset');
        $recording = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
        update_post_meta($recording, 'recording_text', $text);
        update_post_meta($recording, 'recording_ipa', $ipa);
        return [$word, $recording];
    }

    private function drain(int $id): array
    {
        for ($i = 0; $i < 20; $i++) {
            $job = ll_tools_ipa_inventory_step($id);
            $this->assertNotWPError($job);
            if ($job['state'] === 'complete') { return ll_tools_ipa_inventory_get($id); }
        }
        $this->fail('Inventory did not finish within the fixture batch bound.');
    }
}
