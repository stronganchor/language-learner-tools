<?php
declare(strict_types=1);

final class ExportWorkerReliabilityTest extends LL_Tools_TestCase
{
    private array $jobs = [];
    private array $uploads = [];
    private $batchSize;

    protected function setUp(): void
    {
        parent::setUp();
        $this->batchSize = static fn(): int => 1;
        add_filter('ll_tools_export_stt_job_batch_size', $this->batchSize);
    }

    protected function tearDown(): void
    {
        remove_filter('ll_tools_export_stt_job_batch_size', $this->batchSize);
        foreach ($this->jobs as $job) {
            ll_tools_export_delete_batch_job_artifacts($job, true);
            delete_transient(ll_tools_export_download_transient_key($job['token']));
        }
        foreach ($this->uploads as $path) { @unlink($path); }
        parent::tearDown();
    }

    public function test_stale_preloaded_job_reloads_under_lock_and_cannot_recreate_completed_export(): void
    {
        $job = $this->createJob();
        $first = ll_tools_export_run_batch_job($job['token']);
        $second = ll_tools_export_run_stt_training_job($job);
        $this->assertSame(1, $first['sampleCount']);
        $this->assertSame(2, $second['sampleCount']);
        $complete = ll_tools_export_run_stt_training_job($job);
        $this->assertSame('completed', $complete['status']);
        $this->assertExportRows($job, ['Alpha', 'Bravo', 'Charlie']);
        $hash = hash_file('sha256', $job['zip_path']);
        $this->assertWPError(ll_tools_export_run_stt_training_job($job));
        $this->assertSame($hash, hash_file('sha256', $job['zip_path']));
        $this->assertFileDoesNotExist($job['manifest_path']);
        $this->assertFileDoesNotExist($job['csv_path']);
        $this->assertFileDoesNotExist($job['jsonl_path']);
    }

    public function test_reentry_during_source_read_cannot_append_a_second_copy(): void
    {
        $job = $this->createJob();
        $nested = null;
        $entered = false;
        $filter = static function (string $query) use ($job, &$nested, &$entered): string {
            if (!$entered && str_contains($query, 'SELECT a.ID AS recording_id')) {
                $entered = true;
                $nested = ll_tools_export_run_batch_job($job['token']);
            }
            return $query;
        };
        add_filter('query', $filter);
        try { $response = ll_tools_export_run_batch_job($job['token']); }
        finally { remove_filter('query', $filter); }
        $this->assertTrue($entered);
        $this->assertWPError($nested);
        $this->assertSame('ll_tools_export_batch_busy', $nested->get_error_code());
        $this->assertSame(1, $response['sampleCount']);
        $this->drain($job);
        $this->assertExportRows($job, ['Alpha', 'Bravo', 'Charlie']);
    }

    public function test_foreign_file_handle_holds_admission_without_modifying_job(): void
    {
        $job = $this->createJob();
        $handle = fopen(ll_tools_export_batch_lock_path($job['token']), 'c+b');
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));
        try {
            $response = ll_tools_export_run_batch_job($job['token']);
            $this->assertWPError($response);
            $this->assertSame($job, ll_tools_export_load_batch_job($job['token']));
            $this->assertFileDoesNotExist($job['csv_path']);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        $this->assertSame(1, ll_tools_export_run_batch_job($job['token'])['sampleCount']);
    }

    public function test_retry_trims_only_uncheckpointed_tails_and_retains_exact_committed_bytes(): void
    {
        $job = $this->createJob();
        ll_tools_export_run_batch_job($job['token']);
        $saved = ll_tools_export_load_batch_job($job['token']);
        $csv = file_get_contents($job['csv_path']);
        $jsonl = file_get_contents($job['jsonl_path']);
        $this->assertSame(strlen($csv), $saved['append_offsets']['csv_path']);
        $this->assertSame(strlen($jsonl), $saved['append_offsets']['jsonl_path']);
        file_put_contents($job['csv_path'], "uncheckpointed,csv,tail\n", FILE_APPEND);
        file_put_contents($job['jsonl_path'], "{\"interrupted\":true}\n", FILE_APPEND);
        $second = ll_tools_export_run_batch_job($job['token']);
        $this->assertSame(2, $second['sampleCount']);
        $after = ll_tools_export_load_batch_job($job['token']);
        $this->assertStringStartsWith($csv, file_get_contents($job['csv_path']));
        $this->assertStringStartsWith($jsonl, file_get_contents($job['jsonl_path']));
        $this->assertStringNotContainsString('uncheckpointed', file_get_contents($job['csv_path']));
        $this->assertStringNotContainsString('interrupted', file_get_contents($job['jsonl_path']));
        $this->assertSame(strlen(file_get_contents($job['csv_path'])), $after['append_offsets']['csv_path']);
        $this->assertSame(strlen(file_get_contents($job['jsonl_path'])), $after['append_offsets']['jsonl_path']);
        $this->drain($job);
        $this->assertExportRows($job, ['Alpha', 'Bravo', 'Charlie']);
    }

    public function test_missing_committed_metadata_never_publishes_a_partial_export(): void
    {
        $job = $this->createJob();
        ll_tools_export_run_batch_job($job['token']);
        $saved = ll_tools_export_load_batch_job($job['token']);
        file_put_contents($job['jsonl_path'], '');
        $this->assertWPError(ll_tools_export_write_batch_job_manifest($job['manifest_path'], $saved));
        $this->assertWPError(ll_tools_export_run_batch_job($job['token']));
        $this->assertSame($saved, ll_tools_export_load_batch_job($job['token']));
        $this->assertFalse(get_transient(ll_tools_export_download_transient_key($job['token'])));
    }

    public function test_missing_committed_audio_archive_cannot_be_replaced_by_a_later_stt_batch(): void
    {
        $job = $this->createJob();
        $this->assertSame(1, ll_tools_export_run_batch_job($job['token'])['sampleCount']);
        $this->assertTrue(unlink($job['zip_path']));
        $result = ll_tools_export_run_batch_job($job['token']);
        $this->assertWPError($result);
        $this->assertSame('ll_tools_stt_export_zip_open_failed', $result->get_error_code());
        $this->assertFalse(get_transient(ll_tools_export_download_transient_key($job['token'])));
        $this->assertFileDoesNotExist($job['zip_path']);
    }

    public function test_failed_candidate_read_does_not_complete_existing_partial_export(): void
    {
        global $wpdb;
        $job = $this->createJob();
        ll_tools_export_run_batch_job($job['token']);
        $saved = ll_tools_export_load_batch_job($job['token']);
        $filter = static function (string $query): string {
            return str_contains($query, 'SELECT a.ID AS recording_id') ? 'SELECT * FROM ll_tools_missing_stt_source' : $query;
        };
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $filter);
        try { $response = ll_tools_export_run_batch_job($job['token']); }
        finally { remove_filter('query', $filter); $wpdb->suppress_errors($suppressed); }
        $this->assertWPError($response);
        $this->assertSame($saved, ll_tools_export_load_batch_job($job['token']));
        $this->assertFalse(get_transient(ll_tools_export_download_transient_key($job['token'])));
        $this->drain($job);
        $this->assertExportRows($job, ['Alpha', 'Bravo', 'Charlie']);
    }

    public function test_positive_short_csv_and_json_writes_are_failures(): void
    {
        $this->assertTrue(stream_wrapper_register('llshortexport', LL_Tools_Short_Export_Stream::class));
        try {
            $handle = fopen('llshortexport://csv', 'wb');
            $this->assertFalse(ll_tools_export_write_csv_record($handle, ['a long field', 'another field']));
            fclose($handle);
            $handle = fopen('llshortexport://json', 'wb');
            $this->assertFalse(ll_tools_export_write_all($handle, "{\"text\":\"long value\"}\n"));
            fclose($handle);
        } finally { stream_wrapper_unregister('llshortexport'); }
    }

    public function test_different_export_jobs_do_not_contend_on_a_shared_lock_stripe(): void
    {
        ll_tools_ensure_export_dir(ll_tools_get_export_dir());
        // These tokens share the first SHA-256 byte. Unrelated admin exports
        // must not receive a busy error just because a stripe collided.
        $result = ll_tools_export_with_batch_lock('export-collision-11', static function () {
            return ll_tools_export_with_batch_lock('export-collision-14', static fn(): string => 'independent');
        });
        $this->assertSame('independent', $result);
    }

    public function test_unknown_job_does_not_create_a_retained_lock_sidecar(): void
    {
        $token = wp_generate_uuid4();
        $this->assertWPError(ll_tools_export_run_batch_job($token));
        $this->assertFileDoesNotExist(ll_tools_export_batch_lock_path($token));
    }

    public function test_failed_bulk_metadata_read_remains_retryable_without_skipping_a_sample(): void
    {
        global $wpdb;
        $job = $this->createJob();
        $rows = ll_tools_export_get_stt_candidate_page((int) $job['wordset_id'], [], 1);
        $audioId = (int) $rows[0]['recording_id'];
        wp_cache_delete($audioId, 'post_meta');
        $failed = false;
        $filter = static function (string $query) use (&$failed, $wpdb, $audioId): string {
            if (!$failed && str_contains($query, "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}")
                && str_contains($query, (string) $audioId)) {
                $failed = true;
                return 'SELECT * FROM ll_tools_missing_stt_metadata';
            }
            return $query;
        };
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $filter);
        try { $response = ll_tools_export_run_batch_job($job['token']); }
        finally { remove_filter('query', $filter); $wpdb->suppress_errors($suppressed); }
        $this->assertTrue($failed);
        $this->assertWPError($response);
        $this->assertSame($job, ll_tools_export_load_batch_job($job['token']));
        $this->assertFalse(get_transient(ll_tools_export_download_transient_key($job['token'])));
        $this->drain($job);
        $this->assertExportRows($job, ['Alpha', 'Bravo', 'Charlie']);
    }

    private function createJob(): array
    {
        $term = wp_insert_term('Export reliable ' . wp_generate_uuid4(), 'wordset');
        $this->assertIsArray($term);
        foreach (['Alpha', 'Bravo', 'Charlie'] as $title) {
            $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft', 'post_title' => $title]);
            wp_set_post_terms($word, [$term['term_id']], 'wordset');
            $audio = self::factory()->post->create(['post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word]);
            $upload = wp_upload_bits('reliable-' . wp_generate_uuid4() . '.mp3', null, "fake audio bytes\n");
            $this->assertSame('', (string) $upload['error']);
            $this->uploads[] = $upload['file'];
            update_post_meta($audio, 'audio_file_path', wp_normalize_path($upload['file']));
            update_post_meta($audio, 'recording_text', $title . ' text');
        }
        $start = ll_tools_export_prepare_stt_training_job(['ll_stt_wordset_id' => $term['term_id'], 'll_stt_text_field' => 'recording_text', 'll_stt_only_reviewed' => '0']);
        $this->assertIsArray($start);
        $job = ll_tools_export_load_batch_job($start['token']);
        $this->assertIsArray($job);
        $this->jobs[] = $job;
        return $job;
    }

    private function drain(array $job): void
    {
        for ($i = 0; $i < 5; $i++) {
            $response = ll_tools_export_run_batch_job($job['token']);
            $this->assertIsArray($response);
            if ($response['status'] === 'completed') { return; }
        }
        $this->fail('Export did not complete in bounded fixture steps.');
    }

    private function assertExportRows(array $job, array $titles): void
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($job['zip_path']));
        try {
            $jsonl = $zip->getFromName('metadata.jsonl');
            $csv = $zip->getFromName('metadata.csv');
            $this->assertIsString($jsonl);
            $this->assertIsString($csv);
            $rows = array_map(static fn(string $line): array => json_decode($line, true), explode("\n", trim($jsonl)));
            $this->assertSame($titles, array_column($rows, 'word_title'));
            foreach ($rows as $row) {
                $this->assertSame("fake audio bytes\n", $zip->getFromName($row['audio']));
            }
            $lines = explode("\n", trim($csv));
            $this->assertCount(count($titles) + 1, $lines);
            $this->assertSame('audio', str_getcsv($lines[0], ',', '"', '\\')[0]);
        } finally { $zip->close(); }
    }
}

final class LL_Tools_Short_Export_Stream
{
    public $context;
    private bool $written = false;
    public function stream_open($path, $mode, $options, &$openedPath): bool { return true; }
    public function stream_write(string $bytes): int
    {
        if ($this->written) { return 0; }
        $this->written = true;
        return min(3, strlen($bytes));
    }
    public function stream_close(): void {}
}
