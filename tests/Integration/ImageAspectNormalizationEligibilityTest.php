<?php
declare(strict_types=1);

final class ImageAspectNormalizationEligibilityTest extends LL_Tools_TestCase
{
    private function createCategory(string $name, string $prompt_type, string $option_type): int
    {
        $term = wp_insert_term($name, 'word-category');
        $this->assertFalse(is_wp_error($term));
        $this->assertIsArray($term);

        $term_id = (int) $term['term_id'];
        update_term_meta($term_id, 'll_quiz_prompt_type', $prompt_type);
        update_term_meta($term_id, 'll_quiz_option_type', $option_type);

        return $term_id;
    }

    private function createWordWithImage(int $category_id, string $title, int $width, int $height, string $suffix): int
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title,
        ]);

        wp_set_post_terms($word_id, [$category_id], 'word-category', false);

        $attachment_id = self::factory()->post->create([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_title' => 'Image ' . $suffix,
            'post_mime_type' => 'image/jpeg',
        ]);

        $relative_path = '2026/03/image-aspect-' . sanitize_title($suffix) . '.jpg';
        update_post_meta($attachment_id, '_wp_attached_file', $relative_path);
        wp_update_attachment_metadata($attachment_id, [
            'width' => $width,
            'height' => $height,
            'file' => $relative_path,
        ]);
        set_post_thumbnail($word_id, $attachment_id);

        return (int) $word_id;
    }

    public function test_prompt_only_image_categories_do_not_need_aspect_normalization(): void
    {
        $category_id = $this->createCategory(
            'Prompt Only Aspect Category ' . (string) wp_rand(1000, 9999),
            'image',
            'text_translation'
        );

        $this->createWordWithImage($category_id, 'Prompt Only Square', 100, 100, 'prompt-only-square');
        $this->createWordWithImage($category_id, 'Prompt Only Wide', 200, 100, 'prompt-only-wide');

        $stats = ll_tools_get_category_image_aspect_stats($category_id);

        $this->assertCount(2, (array) ($stats['ratios'] ?? []));
        $this->assertFalse(ll_tools_category_requires_image_answer_aspect_normalization($category_id));
        $this->assertFalse(ll_tools_category_needs_aspect_normalization($category_id));
        $this->assertSame('no-image', ll_tools_get_category_aspect_bucket_key($category_id));
        $this->assertSame([], ll_tools_get_categories_needing_aspect_normalization([$category_id]));
    }

    public function test_image_answer_categories_still_need_aspect_normalization_when_ratios_mix(): void
    {
        $category_id = $this->createCategory(
            'Image Answer Aspect Category ' . (string) wp_rand(1000, 9999),
            'audio',
            'image'
        );

        $this->createWordWithImage($category_id, 'Image Answer Square', 100, 100, 'image-answer-square');
        $this->createWordWithImage($category_id, 'Image Answer Wide', 200, 100, 'image-answer-wide');

        $stats = ll_tools_get_category_image_aspect_stats($category_id);

        $this->assertCount(2, (array) ($stats['ratios'] ?? []));
        $this->assertTrue(ll_tools_category_requires_image_answer_aspect_normalization($category_id));
        $this->assertTrue(ll_tools_category_needs_aspect_normalization($category_id));
        $this->assertStringStartsWith('ratio:', ll_tools_get_category_aspect_bucket_key($category_id));
        $this->assertSame([$category_id], ll_tools_get_categories_needing_aspect_normalization([$category_id]));
    }

    public function test_saved_and_forced_buckets_match_full_statistics_without_media_queries(): void
    {
        foreach ([
            ['400:300', [], 'ratio:4:3'],
            ['3:4', ['canonical_ratio_key' => '200:100'], 'ratio:2:1'],
            ['300:200', ['canonical_ratio_key' => 'invalid'], 'ratio:3:2'],
        ] as [$saved, $args, $expected]) {
            $category_id = $this->createCategory('Configured Aspect ' . wp_generate_uuid4(), 'audio', 'image');
            update_term_meta($category_id, LL_TOOLS_CATEGORY_CANONICAL_ASPECT_META_KEY, $saved);
            $queries = [];
            $watch = static function ($sql) use (&$queries) { $queries[] = $sql; return $sql; };
            add_filter('query', $watch);
            try { $actual = ll_tools_get_category_aspect_bucket_key($category_id, $args); }
            finally { remove_filter('query', $watch); }
            $this->assertSame($expected, $actual);
            global $wpdb;
            foreach ($queries as $sql) {
                $this->assertStringNotContainsString($wpdb->posts, $sql, 'A configured bucket does not query words or images.');
                $this->assertStringNotContainsString($wpdb->postmeta, $sql, 'A configured bucket does not hydrate attachment metadata.');
            }
            $stats = ll_tools_get_category_image_aspect_stats($category_id, $args);
            $this->assertSame('ratio:' . $stats['canonical']['key'], $actual);
            $this->assertSame(0, $stats['total_attachments'], 'Saved and forced ratios apply even without images.');
        }
    }

    public function test_invalid_configured_ratio_retains_detected_bucket_behavior(): void
    {
        $category_id = $this->createCategory('Detected Aspect ' . wp_generate_uuid4(), 'audio', 'image');
        update_term_meta($category_id, LL_TOOLS_CATEGORY_CANONICAL_ASPECT_META_KEY, 'invalid');
        $this->createWordWithImage($category_id, 'Detected wide', 200, 100, wp_generate_uuid4());
        $this->assertSame('ratio:2:1', ll_tools_get_category_aspect_bucket_key($category_id, ['canonical_ratio_key' => '0:3']));
        $this->assertSame('detected', ll_tools_get_category_image_aspect_stats($category_id)['canonical']['source']);
    }

    public function test_non_image_gate_precedes_saved_and_forced_ratios(): void
    {
        $category_id = $this->createCategory('Text Answer Aspect ' . wp_generate_uuid4(), 'image', 'text_translation');
        update_term_meta($category_id, LL_TOOLS_CATEGORY_CANONICAL_ASPECT_META_KEY, '4:3');
        $this->assertSame('no-image', ll_tools_get_category_aspect_bucket_key($category_id, ['canonical_ratio_key' => '2:1']));
    }

    public function test_large_statistics_prime_bounded_batches_and_preserve_getter_filters_and_usage(): void
    {
        global $wpdb;
        $category_id = $this->createCategory('Bounded Aspect ' . wp_generate_uuid4(), 'audio', 'image');
        $words = [];
        $attachments = [];
        for ($i = 0; $i < 105; ++$i) {
            $words[] = $this->createWordWithImage($category_id, 'Batch word ' . $i, 200, 100, wp_generate_uuid4());
            $attachments[] = (int) get_post_thumbnail_id(end($words));
        }
        $image = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'publish']);
        wp_set_post_terms($image, [$category_id], 'word-category');
        set_post_thumbnail($image, $attachments[0]);
        foreach (array_merge($words, $attachments, [$image]) as $id) {
            wp_cache_delete($id, 'posts');
            wp_cache_delete($id, 'post_meta');
        }
        $batches = [];
        $queries = [];
        $prime = static function ($value, $ids) use (&$batches) { $batches[] = array_values($ids); return $value; };
        $watch = static function ($sql) use (&$queries, $wpdb) {
            if (preg_match('/^\s*SELECT/i', $sql) && (str_contains($sql, $wpdb->posts) || str_contains($sql, $wpdb->postmeta))) { $queries[] = $sql; }
            return $sql;
        };
        $thumbnail = static fn($id, $post) => $post->ID === $words[0] ? $attachments[1] : $id;
        $metadata = static function ($data, $id) use ($attachments) {
            if ((int) $id === $attachments[0]) { $data['width'] = 300; }
            return $data;
        };
        $title = static fn($value, $id) => (int) $id === $attachments[0] ? 'Filtered attachment title' : $value;
        add_filter('update_post_metadata_cache', $prime, 10, 2);
        add_filter('query', $watch);
        add_filter('post_thumbnail_id', $thumbnail, 10, 2);
        add_filter('wp_get_attachment_metadata', $metadata, 10, 2);
        add_filter('the_title', $title, 10, 2);
        try { $stats = ll_tools_get_category_image_aspect_stats($category_id, [], $complete); }
        finally {
            remove_filter('update_post_metadata_cache', $prime);
            remove_filter('query', $watch);
            remove_filter('post_thumbnail_id', $thumbnail);
            remove_filter('wp_get_attachment_metadata', $metadata);
            remove_filter('the_title', $title);
        }
        $this->assertTrue($complete);
        $this->assertLessThanOrEqual(24, count($queries), implode("\n", $queries));
        $this->assertGreaterThanOrEqual(5, count($batches));
        foreach ($batches as $batch) { $this->assertLessThanOrEqual(100, count($batch)); }
        $this->assertSame(105, $stats['total_words']);
        $this->assertSame(1, $stats['total_word_images']);
        $this->assertSame(105, $stats['total_attachments']);
        $this->assertSame('2:1', $stats['canonical']['key']);
        $this->assertSame('detected', $stats['canonical']['source']);
        $this->assertSame([$attachments[0]], $stats['offending_attachment_ids']);
        $this->assertSame(104, $stats['ratios'][0]['attachment_count']);
        $this->assertSame(105, $stats['ratios'][0]['word_count']);
        $this->assertSame(2, $stats['attachments'][$attachments[1]]['word_count']);
        $this->assertSame([$image], $stats['attachments'][$attachments[0]]['word_image_ids']);
        $this->assertSame('Filtered attachment title', $stats['attachments'][$attachments[0]]['title']);
        $this->assertSame('3:1', $stats['attachments'][$attachments[0]]['ratio_key']);
    }

    public function test_failed_word_or_attachment_hydration_does_not_publish_partial_statistics_and_retries(): void
    {
        global $wpdb;
        foreach (['word', 'attachment'] as $stage) {
            $category_id = $this->createCategory('Failed Prime ' . wp_generate_uuid4(), 'audio', 'image');
            $word = $this->createWordWithImage($category_id, 'Retry wide', 200, 100, wp_generate_uuid4());
            $attachment = (int) get_post_thumbnail_id($word);
            $target = $stage === 'word' ? $word : $attachment;
            foreach ([$word, $attachment] as $id) { wp_cache_delete($id, 'posts'); wp_cache_delete($id, 'post_meta'); }
            $armed = false;
            $injected = false;
            $published = [];
            $arm = static function ($value, $ids) use ($target, &$armed) {
                if (in_array($target, array_map('intval', (array) $ids), true)) { $armed = true; }
                return $value;
            };
            $fail = static function ($sql) use (&$armed, &$injected, $wpdb) {
                if ($armed && !$injected && str_contains($sql, "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}")) {
                    $injected = true;
                    return 'SELECT * FROM ll_tools_missing_aspect_prime_metadata';
                }
                return $sql;
            };
            $publish = static function ($persist, $kind) use (&$published) { $published[] = $kind; return $persist; };
            $suppressed = $wpdb->suppress_errors(true);
            add_filter('update_post_metadata_cache', $arm, 10, 2);
            add_filter('query', $fail);
            add_filter('ll_tools_category_aspect_persist_transient', $publish, 10, 2);
            try {
                $stats = ll_tools_get_category_image_aspect_stats($category_id, [], $complete);
                $this->assertTrue($injected, $stage);
                $this->assertFalse($complete, $stage);
                $this->assertSame(0, $stats['total_attachments']);
                $this->assertNotContains('stats', $published);
                if ($stage === 'word') { $this->assertNotContains('usage', $published); }
                $this->assertFalse(wp_cache_get($target, 'post_meta'), 'Core failed-read metadata must be evicted for retry.');
            } finally {
                remove_filter('update_post_metadata_cache', $arm);
                remove_filter('query', $fail);
                remove_filter('ll_tools_category_aspect_persist_transient', $publish);
                $wpdb->suppress_errors($suppressed);
            }
            $retried = ll_tools_get_category_image_aspect_stats($category_id, [], $complete);
            $this->assertTrue($complete);
            $this->assertSame(1, $retried['total_words']);
            $this->assertSame(1, $retried['total_attachments']);
            $this->assertSame('2:1', $retried['canonical']['key']);
        }
    }

    public function test_catalog_mode_bypasses_expired_transient_churn_while_default_reads_still_refresh_it(): void
    {
        global $wpdb;
        foreach ([false, true] as $use_transients) {
            $category_id = $this->createCategory('Transient Policy ' . wp_generate_uuid4(), 'audio', 'image');
            $word = $this->createWordWithImage($category_id, 'Fresh wide image', 200, 100, wp_generate_uuid4());
            $version = ll_tools_get_category_aspect_cache_version($category_id);
            $base = ['cache_version' => $version, 'post_statuses' => ['publish'], 'include_word_images' => true];
            $keys = [
                'll_tools_aspect_usage_' . $category_id . '_' . md5(wp_json_encode($base)),
                'll_tools_aspect_stats_' . $category_id . '_' . md5(wp_json_encode(array_merge($base, ['forced_canonical_key' => '']))),
            ];
            foreach ($keys as $key) {
                add_option('_transient_timeout_' . $key, time() - 60, '', false);
                add_option('_transient_' . $key, ['expired-sentinel' => true], '', false);
                wp_cache_delete($key, 'll_tools');
            }
            $queries = [];
            $reads = [];
            $watch = static function ($sql) use (&$queries, $keys, $wpdb) {
                foreach ($keys as $key) {
                    if (str_contains($sql, $wpdb->options) && str_contains($sql, $key)) { $queries[] = $sql; break; }
                }
                return $sql;
            };
            $read = static function ($value, $key) use (&$reads) { $reads[] = $key; return $value; };
            add_filter('query', $watch);
            foreach ($keys as $key) { add_filter('pre_transient_' . $key, $read, 10, 2); }
            try {
                $args = $use_transients ? [] : ['use_transient_cache' => false];
                $this->assertSame('ratio:2:1', ll_tools_get_category_aspect_bucket_key($category_id, $args, $complete));
                $stats = ll_tools_get_category_image_aspect_stats($category_id, $args, $stats_complete);
            } finally {
                remove_filter('query', $watch);
                foreach ($keys as $key) { remove_filter('pre_transient_' . $key, $read); }
            }
            $this->assertTrue($complete);
            $this->assertTrue($stats_complete);
            $this->assertSame(1, $stats['total_words']);
            $this->assertSame(1, $stats['total_attachments']);
            $this->assertSame([$word], $stats['attachments'][(int) get_post_thumbnail_id($word)]['word_ids']);
            if ($use_transients) {
                $this->assertNotEmpty($queries, 'Default callers retain persistent refresh behavior.');
                $this->assertCount(2, $reads);
                $this->assertSame($stats, get_transient($keys[1]));
            } else {
                $this->assertSame([], $queries, 'The catalog must not read, delete or rewrite per-category transient rows.');
                $this->assertSame([], $reads);
                foreach ($keys as $key) { $this->assertSame(['expired-sentinel' => true], get_option('_transient_' . $key)); }
                $this->assertSame($stats, wp_cache_get($keys[1], 'll_tools'), 'The object/request cache remains useful.');
            }
        }
    }

    public function test_wordset_catalog_persists_its_bucket_without_per_category_transients(): void
    {
        $previous_user = get_current_user_id();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = $this->createCategory('Catalog Aspect ' . wp_generate_uuid4(), 'text_title', 'image');
        ll_tools_set_category_wordset_owner($category, $wordset, $category);
        $word = $this->createWordWithImage($category, 'Catalog wide', 200, 100, wp_generate_uuid4());
        wp_set_post_terms($word, [$wordset], 'wordset');
        $writes = [];
        $watch = static function ($option) use (&$writes) {
            if (preg_match('/^_transient_(?:timeout_)?ll_tools_aspect_(?:usage|stats)_/', $option)) { $writes[] = $option; }
        };
        add_action('added_option', $watch);
        add_action('updated_option', $watch);
        try { $rows = ll_tools_get_wordset_page_categories($wordset, 2, ['defer_previews' => true]); }
        finally {
            remove_action('added_option', $watch);
            remove_action('updated_option', $watch);
            wp_set_current_user($previous_user);
        }
        $by_id = array_column($rows, null, 'id');
        $this->assertArrayHasKey($category, $by_id);
        $this->assertSame('ratio:2:1', $by_id[$category]['aspect_bucket']);
        $this->assertSame([], $writes);
    }

    public function test_detected_snapshot_is_compact_shared_and_reused_after_object_cache_flush(): void
    {
        global $wpdb;
        $previous_user = get_current_user_id();
        $first_user = self::factory()->user->create(['role' => 'administrator']);
        $second_user = self::factory()->user->create(['role' => 'administrator']);
        $wide = $this->createCategory('Shared wide ' . wp_generate_uuid4(), 'text_title', 'image');
        $empty = $this->createCategory('Shared empty ' . wp_generate_uuid4(), 'text_title', 'image');
        $word = $this->createWordWithImage($wide, 'Shared image', 200, 100, wp_generate_uuid4());
        $key = '';
        $writes = 0;
        $capture = static function ($persist, $kind, $cache_key) use (&$key, &$writes) {
            if ($kind === 'detected_ratios') { $key = $cache_key; ++$writes; }
            return $persist;
        };
        add_filter('ll_tools_category_aspect_persist_transient', $capture, 10, 3);
        try {
            wp_set_current_user($first_user);
            $this->assertSame([$wide => 'ratio:2:1', $empty => 'no-image'], ll_tools_get_category_aspect_bucket_keys([$wide, $empty]));
            $this->assertSame([$wide => '2:1', $empty => ''], get_transient($key));
            // Model a newer complete snapshot published by another request.
            // The current request deliberately still has its old full-stat cache.
            $attachment = (int) get_post_thumbnail_id($word);
            $metadata = wp_get_attachment_metadata($attachment);
            $metadata['width'] = 300;
            wp_update_attachment_metadata($attachment, $metadata);
            set_transient($key, [$wide => '3:1', $empty => ''], 10 * MINUTE_IN_SECONDS);
            $this->assertSame('2:1', ll_tools_get_category_image_aspect_stats($wide)['canonical']['key']);
            wp_cache_flush();
            wp_set_current_user($second_user);
            $media_queries = [];
            $watch = static function ($sql) use (&$media_queries, $wpdb) {
                if (preg_match('/^\s*SELECT/i', $sql) && (str_contains($sql, $wpdb->posts) || str_contains($sql, $wpdb->postmeta))) { $media_queries[] = $sql; }
                return $sql;
            };
            add_filter('query', $watch);
            try { $second = ll_tools_get_category_aspect_bucket_keys([$empty, $wide], [], $complete); }
            finally { remove_filter('query', $watch); }
            $this->assertTrue($complete);
            $this->assertSame([$wide => 'ratio:3:1', $empty => 'no-image'], $second);
            $this->assertSame([], $media_queries);
            $this->assertSame(1, $writes, 'The second viewer must read the shared durable snapshot, not republish full stats.');
        } finally {
            remove_filter('ll_tools_category_aspect_persist_transient', $capture);
            wp_set_current_user($previous_user);
        }
    }

    public function test_warm_detected_snapshot_keeps_saved_forced_and_non_image_rules_live(): void
    {
        $id = $this->createCategory('Live aspect ' . wp_generate_uuid4(), 'text_title', 'image');
        $this->createWordWithImage($id, 'Live wide', 200, 100, wp_generate_uuid4());
        $this->assertSame([$id => 'ratio:2:1'], ll_tools_get_category_aspect_bucket_keys([$id]));
        update_term_meta($id, LL_TOOLS_CATEGORY_CANONICAL_ASPECT_META_KEY, '400:300');
        $this->assertSame([$id => 'ratio:4:3'], ll_tools_get_category_aspect_bucket_keys([$id]));
        $this->assertSame([$id => 'ratio:3:2'], ll_tools_get_category_aspect_bucket_keys([$id], ['canonical_ratio_key' => '300:200']));
        update_term_meta($id, 'll_quiz_option_type', 'text_title');
        ll_tools_bump_category_cache_version([$id]);
        $this->assertSame([$id => 'no-image'], ll_tools_get_category_aspect_bucket_keys([$id], ['canonical_ratio_key' => '3:2']));
    }

    public function test_fresh_bulk_version_cannot_republish_stale_request_stats(): void
    {
        global $wpdb;
        $id = $this->createCategory('Version fence ' . wp_generate_uuid4(), 'text_title', 'image');
        $word = $this->createWordWithImage($id, 'Versioned image', 200, 100, wp_generate_uuid4());
        update_term_meta($id, LL_TOOLS_CATEGORY_ASPECT_CACHE_VERSION_META_KEY, 41);
        $this->assertSame('2:1', ll_tools_get_category_image_aspect_stats($id)['canonical']['key']);
        $attachment = (int) get_post_thumbnail_id($word);
        $metadata = wp_get_attachment_metadata($attachment);
        $metadata['width'] = 300;
        wp_update_attachment_metadata($attachment, $metadata);
        $wpdb->update($wpdb->termmeta, ['meta_value' => '42'], ['term_id' => $id, 'meta_key' => LL_TOOLS_CATEGORY_ASPECT_CACHE_VERSION_META_KEY]);
        $this->assertSame(41, ll_tools_get_category_aspect_cache_version($id), 'The current request still has the old metadata version.');
        $this->assertSame([$id => 'ratio:3:1'], ll_tools_get_category_aspect_bucket_keys([$id], [], $complete));
        $this->assertTrue($complete);
        $this->assertSame(42, ll_tools_get_category_aspect_cache_version($id));
    }

    public function test_bulk_generation_change_during_build_prevents_publication_and_retry_succeeds(): void
    {
        $id = $this->createCategory('Moving version ' . wp_generate_uuid4(), 'text_title', 'image');
        $word = $this->createWordWithImage($id, 'Moving image', 200, 100, wp_generate_uuid4());
        $attachment = (int) get_post_thumbnail_id($word);
        $changed = false;
        $writes = [];
        $change = static function ($data, $attachment_id) use ($id, $attachment, &$changed) {
            if (!$changed && (int) $attachment_id === $attachment) { $changed = true; ll_tools_clear_category_aspect_cache($id); }
            return $data;
        };
        $capture = static function ($persist, $kind) use (&$writes) { $writes[] = $kind; return $persist; };
        add_filter('wp_get_attachment_metadata', $change, 10, 2);
        add_filter('ll_tools_category_aspect_persist_transient', $capture, 10, 2);
        try {
            $this->assertSame([], ll_tools_get_category_aspect_bucket_keys([$id], [], $complete));
            $this->assertFalse($complete);
            $this->assertTrue($changed);
            $this->assertNotContains('detected_ratios', $writes);
        } finally {
            remove_filter('wp_get_attachment_metadata', $change);
            remove_filter('ll_tools_category_aspect_persist_transient', $capture);
        }
        $this->assertSame([$id => 'ratio:2:1'], ll_tools_get_category_aspect_bucket_keys([$id], [], $complete));
        $this->assertTrue($complete);
    }

    public function test_bulk_version_or_source_failure_does_not_publish_an_empty_snapshot(): void
    {
        global $wpdb;
        foreach (['version', 'source'] as $stage) {
            $id = $this->createCategory('Failed bulk ' . wp_generate_uuid4(), 'text_title', 'image');
            $word = $this->createWordWithImage($id, 'Failed bulk image', 200, 100, wp_generate_uuid4());
            wp_cache_delete($word, 'post_meta');
            $failed = false;
            $published = [];
            $fail = static function ($sql) use ($stage, $wpdb, &$failed) {
                $matches = $stage === 'version'
                    ? str_starts_with($sql, 'SELECT term_id, MAX(CAST(meta_value AS UNSIGNED)) AS version FROM')
                    : str_contains($sql, "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}");
                if (!$failed && $matches) { $failed = true; return 'SELECT * FROM ll_tools_missing_bulk_aspect_source'; }
                return $sql;
            };
            $capture = static function ($persist, $kind) use (&$published) { $published[] = $kind; return $persist; };
            $suppressed = $wpdb->suppress_errors(true);
            add_filter('query', $fail);
            add_filter('ll_tools_category_aspect_persist_transient', $capture, 10, 2);
            try {
                $this->assertSame([], ll_tools_get_category_aspect_bucket_keys([$id], [], $complete));
                $this->assertTrue($failed, $stage);
                $this->assertFalse($complete);
                $this->assertNotContains('detected_ratios', $published);
            } finally {
                remove_filter('query', $fail);
                remove_filter('ll_tools_category_aspect_persist_transient', $capture);
                $wpdb->suppress_errors($suppressed);
            }
            $this->assertSame([$id => 'ratio:2:1'], ll_tools_get_category_aspect_bucket_keys([$id], [], $complete));
            $this->assertTrue($complete);
        }
    }

    public function test_bulk_version_queries_are_bounded_and_persistence_veto_is_respected(): void
    {
        $ids = [];
        for ($i = 0; $i < 205; ++$i) { $ids[] = $this->createCategory('Version page ' . wp_generate_uuid4(), 'text_title', 'text_title'); }
        $queries = [];
        $watch = static function ($sql) use (&$queries) {
            if (str_starts_with($sql, 'SELECT term_id, MAX(CAST(meta_value AS UNSIGNED)) AS version FROM')) { $queries[] = $sql; }
            return $sql;
        };
        add_filter('query', $watch);
        try { $buckets = ll_tools_get_category_aspect_bucket_keys($ids, [], $complete); }
        finally { remove_filter('query', $watch); }
        $this->assertTrue($complete);
        $this->assertCount(205, $buckets);
        $this->assertCount(3, $queries);
        foreach ($queries as $sql) {
            preg_match('/term_id IN \(([^)]+)\)/', $sql, $matches);
            $this->assertLessThanOrEqual(100, count(explode(',', $matches[1])));
        }
        $image_id = $this->createCategory('No durable bulk ' . wp_generate_uuid4(), 'text_title', 'image');
        $this->createWordWithImage($image_id, 'No durable image', 200, 100, wp_generate_uuid4());
        $key = '';
        $veto = static function ($persist, $kind, $cache_key, $category) use (&$key) {
            if ($kind === 'detected_ratios') { $key = $cache_key; }
            return false;
        };
        add_filter('ll_tools_category_aspect_persist_transient', $veto, 10, 4);
        try { $this->assertSame([$image_id => 'ratio:2:1'], ll_tools_get_category_aspect_bucket_keys([$image_id])); }
        finally { remove_filter('ll_tools_category_aspect_persist_transient', $veto); }
        $this->assertNotSame('', $key);
        $this->assertFalse(get_transient($key));
        $this->assertSame([$image_id => '2:1'], wp_cache_get($key, 'll_tools'));
    }

    public function test_failed_canonical_meta_read_does_not_cache_a_detected_fallback(): void
    {
        global $wpdb;
        $category_id = $this->createCategory('Retry Aspect ' . wp_generate_uuid4(), 'audio', 'image');
        update_term_meta($category_id, LL_TOOLS_CATEGORY_CANONICAL_ASPECT_META_KEY, '4:3');
        $armed = false;
        $injected = false;
        $evict = static function ($value, $term_id, $key) use ($category_id, &$armed, &$injected) {
            if ((int) $term_id === $category_id && $key === LL_TOOLS_CATEGORY_CANONICAL_ASPECT_META_KEY && !$injected) {
                wp_cache_delete($category_id, 'term_meta');
                $armed = true;
            }
            return $value;
        };
        $fail = static function ($sql) use (&$armed, &$injected, $wpdb) {
            if ($armed && !$injected && str_contains($sql, "SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta}")) {
                $injected = true;
                return 'SELECT * FROM ll_tools_missing_aspect_metadata_table';
            }
            return $sql;
        };
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('get_term_metadata', $evict, 10, 3);
        add_filter('query', $fail);
        try {
            $this->assertSame('', ll_tools_get_category_aspect_bucket_key($category_id));
            $this->assertTrue($injected);
            $this->assertFalse(wp_cache_get($category_id, 'term_meta'));
        } finally {
            remove_filter('get_term_metadata', $evict);
            remove_filter('query', $fail);
            $wpdb->suppress_errors($suppressed);
        }
        $this->assertSame('ratio:4:3', ll_tools_get_category_aspect_bucket_key($category_id));
    }
}
