<?php
declare(strict_types=1);

final class ExportBundleRegressionTest extends LL_Tools_TestCase
{
    private const ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAoMBgQf4xX0AAAAASUVORK5CYII=';

    public function test_full_bundle_zip_can_be_created_when_target_file_does_not_exist(): void
    {
        $fixture = $this->create_full_bundle_fixture();
        $wordset_id = (int) $fixture['wordset_id'];
        $category_id = (int) $fixture['category_id'];

        $payload = ll_tools_build_export_payload($category_id, [
            'include_full_bundle' => true,
            'full_wordset_id' => $wordset_id,
        ]);
        $this->assertFalse(is_wp_error($payload));
        $this->assertIsArray($payload);
        $this->assertNotEmpty((array) ($payload['attachments'] ?? []));

        $zip_path = wp_normalize_path(trailingslashit(sys_get_temp_dir()) . 'll-tools-export-regression-' . wp_generate_password(10, false, false) . '.zip');
        @unlink($zip_path);
        $this->assertFalse(file_exists($zip_path));

        try {
            $zip_result = ll_tools_write_export_bundle_zip(
                $zip_path,
                (array) ($payload['data'] ?? []),
                (array) ($payload['attachments'] ?? [])
            );
            $this->assertTrue($zip_result === true, is_wp_error($zip_result) ? $zip_result->get_error_message() : '');
            $this->assertFileExists($zip_path);

            $zip = new ZipArchive();
            $this->assertTrue($zip->open($zip_path) === true);
            $this->assertNotFalse($zip->locateName('data.json'));

            $entry_names = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if (is_array($stat) && isset($stat['name'])) {
                    $entry_names[] = (string) $stat['name'];
                }
            }
            $zip->close();

            $has_audio_entry = false;
            $has_image_entry = false;
            foreach ($entry_names as $entry_name) {
                if (strpos($entry_name, 'audio/') === 0) {
                    $has_audio_entry = true;
                }
                if (strpos($entry_name, 'media/') === 0) {
                    $has_image_entry = true;
                }
            }

            $this->assertTrue($has_audio_entry, 'Expected at least one exported audio file in zip.');
            $this->assertTrue($has_image_entry, 'Expected at least one exported image file in zip.');
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_full_bundle_payload_can_exceed_export_safeguards_and_still_build(): void
    {
        $fixture = $this->create_full_bundle_fixture();
        $wordset_id = (int) $fixture['wordset_id'];
        $category_id = (int) $fixture['category_id'];

        $filters = [
            'll_tools_export_soft_limit_bytes' => static function (): int {
                return 1;
            },
            'll_tools_export_hard_limit_bytes' => static function (): int {
                return 1;
            },
            'll_tools_export_hard_limit_files' => static function (): int {
                return 1;
            },
            'll_tools_export_multi_full_bundle_limit_bytes' => static function (): int {
                return 1;
            },
        ];

        foreach ($filters as $hook => $callback) {
            add_filter($hook, $callback);
        }

        try {
            $payload = ll_tools_build_export_payload($category_id, [
                'include_full_bundle' => true,
                'full_wordset_id' => $wordset_id,
            ]);

            $this->assertFalse(is_wp_error($payload), is_wp_error($payload) ? $payload->get_error_message() : '');
            $this->assertIsArray($payload);

            $stats = isset($payload['stats']) && is_array($payload['stats']) ? $payload['stats'] : [];
            $attachment_count = (int) ($stats['attachment_count'] ?? 0);
            $attachment_bytes = (int) ($stats['attachment_bytes'] ?? 0);

            $this->assertGreaterThan(1, $attachment_count);
            $this->assertGreaterThan(1, $attachment_bytes);

            $warnings = ll_tools_export_get_preflight_warnings($attachment_count, $attachment_bytes, true);
            $this->assertNotEmpty($warnings);

            $warning_text = implode("\n", $warnings);
            $this->assertStringContainsString('warning threshold', $warning_text);
            $this->assertStringContainsString('large-export safeguard', $warning_text);
            $this->assertStringContainsString('reliability safeguard', $warning_text);
        } finally {
            foreach ($filters as $hook => $callback) {
                remove_filter($hook, $callback);
            }
        }
    }

    public function test_full_bundle_can_be_built_in_multiple_export_batches_and_finish_as_one_zip(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is not available in this test environment.');
        }

        $fixture = $this->create_full_bundle_fixture();
        $wordset_id = (int) $fixture['wordset_id'];
        $category_id = (int) $fixture['category_id'];
        $token = '';
        $zip_path = '';

        $filters = [
            'll_tools_export_batch_max_files_per_request' => static function (): int {
                return 1;
            },
            'll_tools_export_batch_max_bytes_per_request' => static function (): int {
                return 64 * MB_IN_BYTES;
            },
        ];

        foreach ($filters as $hook => $callback) {
            add_filter($hook, $callback);
        }

        try {
            $start = ll_tools_export_prepare_batch_job([
                'll_word_category' => (string) $category_id,
                'll_export_include_full' => '1',
                'll_full_export_wordset_id' => (string) $wordset_id,
                'll_allow_large_export' => '1',
            ]);

            $this->assertFalse(is_wp_error($start), is_wp_error($start) ? $start->get_error_message() : '');
            $this->assertIsArray($start);
            $this->assertSame('processing', (string) ($start['status'] ?? ''));

            $token = (string) ($start['token'] ?? '');
            $this->assertNotSame('', $token);

            $result = $start;
            $iterations = 0;
            while ((string) ($result['status'] ?? '') !== 'completed' && $iterations < 10) {
                $result = ll_tools_export_run_batch_job($token);
                $this->assertFalse(is_wp_error($result), is_wp_error($result) ? $result->get_error_message() : '');
                $this->assertIsArray($result);
                $iterations++;
            }

            $this->assertSame('completed', (string) ($result['status'] ?? ''));
            $this->assertGreaterThan(1, $iterations, 'Expected multiple export batch requests.');
            $this->assertSame(1.0, (float) ($result['progressRatio'] ?? 0));
            $this->assertNotSame('', (string) ($result['downloadUrl'] ?? ''));

            $download_manifest = get_transient(ll_tools_export_download_transient_key($token));
            $this->assertIsArray($download_manifest);
            $zip_path = isset($download_manifest['zip_path']) ? wp_normalize_path((string) $download_manifest['zip_path']) : '';
            $this->assertNotSame('', $zip_path);
            $this->assertFileExists($zip_path);

            $zip = new ZipArchive();
            $this->assertTrue($zip->open($zip_path) === true);
            $this->assertNotFalse($zip->locateName('data.json'));

            $entry_names = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if (is_array($stat) && isset($stat['name'])) {
                    $entry_names[] = (string) $stat['name'];
                }
            }
            $zip->close();

            $has_audio_entry = false;
            $has_image_entry = false;
            foreach ($entry_names as $entry_name) {
                if (strpos($entry_name, 'audio/') === 0) {
                    $has_audio_entry = true;
                }
                if (strpos($entry_name, 'media/') === 0) {
                    $has_image_entry = true;
                }
            }

            $this->assertTrue($has_audio_entry, 'Expected at least one exported audio file in batched zip.');
            $this->assertTrue($has_image_entry, 'Expected at least one exported image file in batched zip.');
        } finally {
            foreach ($filters as $hook => $callback) {
                remove_filter($hook, $callback);
            }

            if ($token !== '') {
                delete_transient(ll_tools_export_download_transient_key($token));
                delete_transient(ll_tools_export_batch_job_transient_key($token));
            }
            if ($zip_path !== '' && is_file($zip_path)) {
                @unlink($zip_path);
            }
        }
    }

    public function test_export_start_defers_payload_and_preparation_pages_all_posts_without_skips(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is not available in this test environment.');
        }

        $fixture = $this->create_full_bundle_fixture();
        $wordset_id = (int) $fixture['wordset_id'];
        $category_id = (int) $fixture['category_id'];
        $resolved_category_ids = ll_tools_export_resolve_wordset_scoped_category_root_ids([$category_id], $wordset_id);
        $export_category_id = (int) ($resolved_category_ids[0] ?? $category_id);
        for ($index = 2; $index <= 12; $index++) {
            $word_image_id = self::factory()->post->create([
                'post_type' => 'word_images',
                'post_status' => 'publish',
                'post_title' => sprintf('Paged Image %02d', $index),
            ]);
            wp_set_post_terms($word_image_id, [$export_category_id], 'word-category', false);

            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => sprintf('Paged Word %02d', $index),
            ]);
            wp_set_post_terms($word_id, [$export_category_id], 'word-category', false);
            wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        }

        $query_pages = [
            'word_images' => [],
            'words' => [],
        ];
        $query_watcher = static function (WP_Query $query) use (&$query_pages): void {
            $post_type = $query->get('post_type');
            if (!isset($query_pages[$post_type])) {
                return;
            }
            $query_pages[$post_type][] = [
                'limit' => (int) $query->get('posts_per_page'),
                'page' => (int) $query->get('paged'),
            ];
        };
        $page_size = static function (): int {
            return 5;
        };
        add_action('pre_get_posts', $query_watcher);
        add_filter('ll_tools_export_preparation_page_size', $page_size);

        $token = '';
        $zip_path = '';
        try {
            $start = ll_tools_export_prepare_batch_job([
                'll_word_category' => (string) $category_id,
                'll_export_include_full' => '1',
                'll_full_export_wordset_id' => (string) $wordset_id,
                'll_allow_large_export' => '1',
            ]);
            $this->assertIsArray($start);
            $this->assertSame([], $query_pages['word_images'], 'Starting the job must not build the image payload.');
            $this->assertSame([], $query_pages['words'], 'Starting the job must not build the word payload.');

            $token = (string) ($start['token'] ?? '');
            $this->assertNotSame('', $token);
            $job = ll_tools_export_load_batch_job($token);
            $this->assertIsArray($job);
            $this->assertSame('prepare_images', (string) ($job['phase'] ?? ''));
            $this->assertFileDoesNotExist((string) ($job['payload_path'] ?? ''));

            $result = $start;
            for ($iteration = 0; $iteration < 20 && (string) ($result['status'] ?? '') !== 'completed'; $iteration++) {
                $result = ll_tools_export_run_batch_job($token);
                $this->assertIsArray($result);
            }
            $this->assertSame('completed', (string) ($result['status'] ?? ''));
            $this->assertSame([1, 2, 3], array_column($query_pages['word_images'], 'page'));
            $this->assertSame([1, 2, 3], array_column($query_pages['words'], 'page'));
            foreach (array_merge($query_pages['word_images'], $query_pages['words']) as $query_page) {
                $this->assertSame(5, (int) $query_page['limit']);
            }

            $download_manifest = get_transient(ll_tools_export_download_transient_key($token));
            $this->assertIsArray($download_manifest);
            $zip_path = (string) ($download_manifest['zip_path'] ?? '');
            $this->assertFileExists($zip_path);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($zip_path) === true);
            $data_json = $zip->getFromName('data.json');
            $zip->close();
            $this->assertIsString($data_json);
            $data = json_decode($data_json, true);
            $this->assertIsArray($data);
            $this->assertCount(11, (array) ($data['word_images'] ?? []));
            $this->assertCount(12, (array) ($data['words'] ?? []));
        } finally {
            remove_action('pre_get_posts', $query_watcher);
            remove_filter('ll_tools_export_preparation_page_size', $page_size);
            if ($token !== '') {
                delete_transient(ll_tools_export_download_transient_key($token));
                delete_transient(ll_tools_export_batch_job_transient_key($token));
            }
            if ($zip_path !== '' && is_file($zip_path)) {
                @unlink($zip_path);
            }
        }
    }

    public function test_bundle_preparation_retry_restores_both_append_files_before_advancing(): void
    {
        $fixture = $this->create_full_bundle_fixture();
        $categories = ll_tools_export_resolve_wordset_scoped_category_root_ids([$fixture['category_id']], $fixture['wordset_id']);
        $categoryId = (int) ($categories[0] ?? $fixture['category_id']);
        for ($i = 0; $i < 6; $i++) {
            $image = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'publish', 'post_title' => 'Recover image ' . $i]);
            wp_set_post_terms($image, [$categoryId], 'word-category');
        }
        $pageSize = static fn(): int => 5;
        add_filter('ll_tools_export_preparation_page_size', $pageSize);
        $job = [];
        try {
            $start = ll_tools_export_prepare_batch_job([
                'll_word_category' => (string) $fixture['category_id'], 'll_export_include_full' => '1',
                'll_full_export_wordset_id' => (string) $fixture['wordset_id'], 'll_allow_large_export' => '1',
            ]);
            $this->assertIsArray($start);
            $token = $start['token'];
            $this->assertIsArray(ll_tools_export_run_batch_job($token));
            $job = ll_tools_export_load_batch_job($token);
            $this->assertIsArray($job);
            $this->assertSame('prepare_images', $job['phase']);
            $this->assertSame(2, $job['preparation_page']);
            $prefixes = [];
            foreach (['payload_path', 'attachment_manifest_path'] as $key) {
                $prefixes[$key] = file_get_contents($job[$key]);
                $this->assertSame(strlen($prefixes[$key]), $job['append_offsets'][$key]);
                file_put_contents($job[$key], 'interrupted incomplete append', FILE_APPEND);
            }
            $response = ll_tools_export_run_batch_job($token);
            $this->assertIsArray($response);
            foreach ($prefixes as $key => $prefix) {
                $contents = file_get_contents($job[$key]);
                $this->assertSame($prefix, substr($contents, 0, strlen($prefix)));
                $this->assertStringNotContainsString('interrupted incomplete append', $contents);
            }
            for ($i = 0; $i < 10 && $response['status'] !== 'completed'; $i++) {
                $response = ll_tools_export_run_batch_job($token);
                $this->assertIsArray($response);
            }
            $this->assertSame('completed', $response['status']);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($job['zip_path']));
            try { $data = json_decode((string) $zip->getFromName('data.json'), true); }
            finally { $zip->close(); }
            $this->assertIsArray($data);
            $this->assertSame(
                ['Recover image 0', 'Recover image 1', 'Recover image 2', 'Recover image 3', 'Recover image 4', 'Recover image 5'],
                array_column($data['word_images'], 'title')
            );
            $this->assertCount(1, $data['words']);
        } finally {
            remove_filter('ll_tools_export_preparation_page_size', $pageSize);
            if ($job) {
                ll_tools_export_delete_batch_job_artifacts($job, true);
                delete_transient(ll_tools_export_download_transient_key($job['token']));
            }
        }
    }

    public static function damagedBundleArtifacts(): array
    {
        return [['zip'], ['media'], ['manifest']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('damagedBundleArtifacts')]
    public function test_missing_prepared_bundle_content_never_publishes_a_partial_download(string $fault): void
    {
        $fixture = $this->create_full_bundle_fixture();
        $oneFile = static fn(): int => 1;
        add_filter('ll_tools_export_batch_max_files_per_request', $oneFile);
        $job = [];
        try {
            $start = ll_tools_export_prepare_batch_job([
                'll_word_category' => (string) $fixture['category_id'], 'll_export_include_full' => '1',
                'll_full_export_wordset_id' => (string) $fixture['wordset_id'], 'll_allow_large_export' => '1',
            ]);
            $this->assertIsArray($start);
            for ($step = 0; $step < 10; $step++) {
                $job = ll_tools_export_load_batch_job($start['token']);
                $this->assertIsArray($job);
                if (!empty($job['payload_written'])) { break; }
                $this->assertIsArray(ll_tools_export_run_batch_job($start['token']));
            }
            $this->assertTrue($job['payload_written']);
            $this->assertGreaterThan($job['cursor'], $job['total_files']);
            if ($fault === 'zip') {
                $this->assertTrue(unlink($job['zip_path']));
            } elseif ($fault === 'media') {
                $lines = file($job['attachment_manifest_path']);
                $next = json_decode($lines[$job['cursor']], true);
                file_put_contents($next['path'], 'changed after preparation');
            } else {
                // A legacy job can adopt an already-shortened manifest.
                $lines = file($job['attachment_manifest_path']);
                file_put_contents($job['attachment_manifest_path'], implode('', array_slice($lines, 0, $job['cursor'])));
                unset($job['append_offsets']);
                $this->assertTrue(ll_tools_export_write_batch_job_manifest($job['manifest_path'], $job));
            }
            $result = ll_tools_export_run_batch_job($start['token']);
            $this->assertWPError($result);
            $this->assertFalse(get_transient(ll_tools_export_download_transient_key($start['token'])));
        } finally {
            remove_filter('ll_tools_export_batch_max_files_per_request', $oneFile);
            if ($job) {
                ll_tools_export_delete_batch_job_artifacts($job, true);
                delete_transient(ll_tools_export_download_transient_key($job['token']));
            }
        }
    }

    public static function sourceReadFailures(): array
    {
        return [['candidate'], ['metadata'], ['relationships']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sourceReadFailures')]
    public function test_failed_bundle_source_reads_leave_the_same_batch_retryable(string $kind): void
    {
        global $wpdb;
        $fixture = $this->create_full_bundle_fixture();
        $categories = ll_tools_export_resolve_wordset_scoped_category_root_ids([$fixture['category_id']], $fixture['wordset_id']);
        $image = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'publish', 'post_title' => 'Read recovery image']);
        wp_set_post_terms($image, [(int) $categories[0]], 'word-category');
        update_post_meta($image, 'export_read_marker', 'preserved');
        wp_cache_delete($image, 'post_meta');
        clean_object_term_cache($image, 'word_images');
        $start = ll_tools_export_prepare_batch_job([
            'll_word_category' => (string) $fixture['category_id'], 'll_export_include_full' => '1',
            'll_full_export_wordset_id' => (string) $fixture['wordset_id'], 'll_allow_large_export' => '1',
        ]);
        $this->assertIsArray($start);
        $job = ll_tools_export_load_batch_job($start['token']);
        $failed = false;
        $filter = static function (string $query) use ($kind, $image, $wpdb, &$failed): string {
            $hasImage = preg_match('/(?<![0-9])' . $image . '(?![0-9])/', $query) === 1;
            $matches = $kind === 'candidate'
                ? str_contains($query, "post_type = 'word_images'")
                : ($kind === 'metadata'
                    ? str_contains($query, "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}") && $hasImage
                    : str_contains($query, $wpdb->term_relationships) && str_contains($query, 'object_id IN') && $hasImage);
            if (!$failed && $matches) {
                $failed = true;
                return 'SELECT * FROM ll_tools_missing_export_source';
            }
            return $query;
        };
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $filter);
        try { $response = ll_tools_export_run_batch_job($job['token']); }
        finally { remove_filter('query', $filter); $wpdb->suppress_errors($suppressed); }
        try {
            $this->assertTrue($failed, 'The requested source boundary must execute.');
            $this->assertWPError($response);
            $this->assertSame('ll_tools_export_source_unavailable', $response->get_error_code());
            $this->assertSame($job, ll_tools_export_load_batch_job($job['token']));
            $this->assertFileDoesNotExist($job['payload_path']);
            for ($i = 0; $i < 10; $i++) {
                $response = ll_tools_export_run_batch_job($job['token']);
                $this->assertIsArray($response);
                if ($response['status'] === 'completed') { break; }
            }
            $this->assertSame('completed', $response['status']);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($job['zip_path']));
            try { $data = json_decode((string) $zip->getFromName('data.json'), true); }
            finally { $zip->close(); }
            $this->assertIsArray($data);
            $this->assertSame(['Read recovery image'], array_column($data['word_images'], 'title'));
            $this->assertSame(['preserved'], $data['word_images'][0]['meta']['export_read_marker']);
            $this->assertCount(1, $data['word_images'][0]['categories']);
            $this->assertCount(1, $data['words']);
        } finally {
            ll_tools_export_delete_batch_job_artifacts($job, true);
            delete_transient(ll_tools_export_download_transient_key($job['token']));
        }
    }

    /**
     * @return array{wordset_id:int,category_id:int}
     */
    private function create_full_bundle_fixture(): array
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('Export Bundle Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_term = wp_insert_term('Export Bundle Category ' . wp_generate_password(6, false), 'word-category');
        $this->assertFalse(is_wp_error($category_term));
        $this->assertIsArray($category_term);
        $category_id = (int) $category_term['term_id'];

        $recording_term = wp_insert_term('Isolation', 'recording_type', ['slug' => 'isolation']);
        if (is_wp_error($recording_term)) {
            $existing = get_term_by('slug', 'isolation', 'recording_type');
            $this->assertInstanceOf(WP_Term::class, $existing);
            $recording_type_id = (int) $existing->term_id;
        } else {
            $this->assertIsArray($recording_term);
            $recording_type_id = (int) $recording_term['term_id'];
        }

        $image_attachment_id = $this->create_image_attachment('export-regression-image.png');
        $word_image_id = self::factory()->post->create([
            'post_type' => 'word_images',
            'post_status' => 'publish',
            'post_title' => 'Export Regression Image Post',
        ]);
        wp_set_post_terms($word_image_id, [$category_id], 'word-category', false);
        set_post_thumbnail($word_image_id, $image_attachment_id);

        $word_attachment_id = $this->create_image_attachment('export-regression-word-image.png');
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Export Regression Word',
        ]);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        set_post_thumbnail($word_id, $word_attachment_id);

        $audio_path = $this->create_audio_upload_file('export-regression-audio.mp3');
        $audio_post_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Export Regression Audio',
        ]);
        update_post_meta($audio_post_id, 'audio_file_path', $audio_path);
        wp_set_post_terms($audio_post_id, [$recording_type_id], 'recording_type', false);

        return [
            'wordset_id' => $wordset_id,
            'category_id' => $category_id,
        ];
    }

    private function create_image_attachment(string $filename): int
    {
        $bytes = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($bytes);

        $upload = wp_upload_bits($filename, null, $bytes);
        $this->assertIsArray($upload);
        $this->assertArrayHasKey('error', $upload);
        $this->assertSame('', (string) $upload['error']);

        $file_path = (string) ($upload['file'] ?? '');
        $this->assertNotSame('', $file_path);
        $this->assertFileExists($file_path);

        $filetype = wp_check_filetype(basename($file_path), null);
        $attachment_id = wp_insert_attachment([
            'post_mime_type' => (string) ($filetype['type'] ?? 'image/png'),
            'post_title' => preg_replace('/\\.[^.]+$/', '', basename($file_path)),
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

    private function create_audio_upload_file(string $filename): string
    {
        $upload = wp_upload_bits($filename, null, "fake audio bytes\n");
        $this->assertIsArray($upload);
        $this->assertArrayHasKey('error', $upload);
        $this->assertSame('', (string) $upload['error']);

        $file_path = (string) ($upload['file'] ?? '');
        $this->assertNotSame('', $file_path);
        $this->assertFileExists($file_path);

        return wp_normalize_path($file_path);
    }
}
