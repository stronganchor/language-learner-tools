<?php
declare(strict_types=1);

final class CategoryVideoDataTest extends LL_Tools_TestCase
{
    private int $wordset;
    private int $category;
    private int $speaker;
    private int $isolation;
    private int $attachment;

    protected function setUp(): void
    {
        parent::setUp();
        require_once LL_TOOLS_BASE_PATH . 'includes/lib/category-video-data.php';
        $admin = self::factory()->user->create(['role' => 'administrator']);
        get_userdata($admin)->add_cap('view_ll_tools');
        wp_set_current_user($admin);
        $this->wordset = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Video language']);
        $this->category = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Video fruit']);
        ll_tools_set_category_wordset_owner($this->category, $this->wordset);
        $this->speaker = self::factory()->user->create(['role' => 'subscriber', 'display_name' => 'Video speaker']);
        $term = get_term_by('slug', 'isolation', 'recording_type');
        $this->isolation = $term instanceof WP_Term ? $term->term_id : self::factory()->term->create(['taxonomy' => 'recording_type', 'slug' => 'isolation', 'name' => 'Isolation']);
        $this->attachment = self::factory()->post->create(['post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/webp', 'guid' => 'https://example.org/wp-content/uploads/video-fruit.webp']);
        update_post_meta($this->attachment, '_wp_attached_file', 'video-fruit.webp');
        update_post_meta($this->attachment, '_wp_attachment_metadata', ['width' => 640, 'height' => 640, 'file' => 'video-fruit.webp', 'sizes' => []]);
    }

    private function word(int $category = 0, int $wordset = 0, string $status = 'publish', bool $image = true): int
    {
        $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => $status, 'post_title' => 'Translation title']);
        wp_set_object_terms($id, [$wordset ?: $this->wordset], 'wordset');
        wp_set_object_terms($id, [$category ?: $this->category], 'word-category');
        update_post_meta($id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, 'Canonical twe');
        if ($image) { update_post_meta($id, '_thumbnail_id', $this->attachment); }
        return $id;
    }

    private function audio(int $word, int $speaker = 0, string $text = 'twe', string $status = 'publish'): int
    {
        $id = self::factory()->post->create(['post_type' => 'word_audio', 'post_parent' => $word, 'post_status' => $status, 'post_author' => get_current_user_id()]);
        wp_set_object_terms($id, [$this->isolation], 'recording_type');
        update_post_meta($id, 'speaker_user_id', $speaker ?: $this->speaker);
        update_post_meta($id, 'recording_text', $text);
        update_post_meta($id, 'audio_file_path', 'wp-content/uploads/video-test/' . $id . '.mp3');
        return $id;
    }

    public function test_preserves_exact_recording_spelling_and_selects_matching_speaker(): void
    {
        $word = $this->word();
        $matching = $this->audio($word, 0, 'twe / twı');
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $this->audio($word, $other, 'Different speaker');
        $page = ll_tools_category_video_get_items($this->wordset, $this->category, $this->speaker);
        $this->assertIsArray($page);
        $this->assertCount(1, $page['items']);
        $this->assertSame('twe / twı', $page['items'][0]['text']);
        $this->assertSame($matching, $page['items'][0]['recording_id']);
        $this->assertSame($this->speaker, $page['items'][0]['speaker_id']);
        $this->assertSame('recording', $page['items'][0]['text_source']);
        $this->assertStringContainsString($matching . '.mp3', $page['items'][0]['audio_url']);
        $this->assertArrayNotHasKey('review_note', $page['items'][0]);
    }

    public function test_text_review_is_skipped_but_ipa_review_preserves_usable_audio(): void
    {
        $word = $this->word();
        $reviewed = $this->audio($word, 0, 'Reviewed spelling');
        update_post_meta($reviewed, ll_tools_ipa_keyboard_review_fields_meta_key(), ['recording_ipa' => true]);
        $unreviewed = $this->audio($word, 0, 'Uncertain spelling');
        update_post_meta($unreviewed, ll_tools_ipa_keyboard_review_fields_meta_key(), ['recording_text' => true]);
        $page = ll_tools_category_video_get_items($this->wordset, $this->category);
        $this->assertSame($reviewed, $page['items'][0]['recording_id']);
        $this->assertSame('Reviewed spelling', $page['items'][0]['text']);
        wp_update_post(['ID' => $reviewed, 'post_status' => 'draft']);
        $page = ll_tools_category_video_get_items($this->wordset, $this->category);
        $this->assertSame([], $page['items']);
        $this->assertSame('text_needs_review', $page['skipped'][0]['reason']);
    }

    public function test_empty_recording_text_uses_canonical_target_not_translation_title(): void
    {
        $word = $this->word();
        $this->audio($word, 0, '');
        $page = ll_tools_category_video_get_items($this->wordset, $this->category);
        $this->assertSame('Canonical twe', $page['items'][0]['text']);
        $this->assertSame('word', $page['items'][0]['text_source']);
    }

    public function test_exact_category_and_wordset_exclude_descendants_foreign_and_unpublished_words(): void
    {
        $valid = $this->word();
        $this->audio($valid);
        $child = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Child fruit', 'parent' => $this->category]);
        ll_tools_set_category_wordset_owner($child, $this->wordset);
        $this->audio($this->word($child));
        $this->audio($this->word(0, 0, 'draft'));
        $foreign_set = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Other video language']);
        $this->audio($this->word(0, $foreign_set));
        $page = ll_tools_category_video_get_items($this->wordset, $this->category);
        $this->assertSame([$valid], array_column($page['items'], 'id'));
    }

    public function test_missing_image_audio_and_wrong_type_are_explicit_skips(): void
    {
        $missing_image = $this->word(0, 0, 'publish', false);
        $this->audio($missing_image);
        $missing_audio = $this->word();
        $wrong_type = $this->word();
        $audio = $this->audio($wrong_type);
        wp_set_object_terms($audio, [], 'recording_type');
        $page = ll_tools_category_video_get_items($this->wordset, $this->category);
        $this->assertSame([], $page['items']);
        $this->assertSame(['missing_image', 'missing_audio', 'missing_audio'], array_column($page['skipped'], 'reason'));
        $this->assertSame([$missing_image, $missing_audio, $wrong_type], array_column($page['skipped'], 'id'));
    }

    public function test_paging_caps_candidates_and_advances_over_skips_without_duplicates(): void
    {
        $words = [];
        for ($i = 0; $i < 28; $i++) { $words[] = $this->word(0, 0, 'publish', false); }
        $page = ll_tools_category_video_get_items($this->wordset, $this->category, 0, 0, 1000);
        $this->assertCount(25, $page['skipped']);
        $this->assertTrue($page['has_more']);
        $this->assertSame($words[24], $page['next_cursor']);
        $next = ll_tools_category_video_get_items($this->wordset, $this->category, 0, $page['next_cursor']);
        $this->assertCount(3, $next['skipped']);
        $this->assertFalse($next['has_more']);
        $this->assertSame($words, array_merge(array_column($page['skipped'], 'id'), array_column($next['skipped'], 'id')));
    }

    public function test_sources_use_exact_scope_and_effective_speaker_not_post_author(): void
    {
        $word = $this->word();
        $this->audio($word);
        $this->assertContains($this->wordset, array_column(ll_tools_category_video_get_sources()['wordsets'], 'id'));
        $this->assertSame([$this->category], array_column(ll_tools_category_video_get_sources($this->wordset)['categories'], 'id'));
        $speakers = ll_tools_category_video_get_sources($this->wordset, $this->category);
        $this->assertSame([$this->speaker], array_column($speakers['speakers'], 'id'));
        $this->assertSame('Video speaker', $speakers['speakers'][0]['name']);
        $this->assertFalse($speakers['has_more']);
    }

    public function test_speaker_cursor_groups_recordings_and_keeps_missing_users_without_individual_user_queries(): void
    {
        global $wpdb;
        $word = $this->word();
        $missing = 700000000;
        foreach ([$missing + 1, $missing, $this->speaker, $missing, $this->speaker] as $speaker) {
            $this->audio($word, $speaker);
        }
        $reads = [];
        $watch = static function (string $query) use ($wpdb, &$reads): string {
            if (str_contains($query, "FROM {$wpdb->users} ") || str_contains($query, "JOIN {$wpdb->users} ")) {
                $reads[] = $query;
            }
            return $query;
        };
        add_filter('query', $watch);
        try {
            $page = ll_tools_category_video_get_sources($this->wordset, $this->category);
        } finally {
            remove_filter('query', $watch);
        }
        $this->assertNotWPError($page);
        $this->assertSame([$this->speaker, $missing, $missing + 1], array_column($page['speakers'], 'id'));
        $this->assertSame('Video speaker', $page['speakers'][0]['name']);
        $this->assertSame(sprintf(__('Speaker %d', 'll-tools-text-domain'), $missing), $page['speakers'][1]['name']);
        $this->assertCount(1, $reads);
        $next = ll_tools_category_video_get_sources($this->wordset, $this->category, $missing);
        $this->assertSame([$page['speakers'][2]], $next['speakers']);
        $this->assertSame($missing + 1, $next['next_cursor']);
        $this->assertFalse($next['has_more']);
    }

    public function test_requires_both_administration_and_ll_tools_access(): void
    {
        wp_set_current_user($this->speaker);
        get_userdata($this->speaker)->add_cap('view_ll_tools');
        $this->assertWPError(ll_tools_category_video_get_sources());
        $this->assertWPError(ll_tools_category_video_get_items($this->wordset, $this->category));
        get_userdata($this->speaker)->remove_cap('view_ll_tools');
        get_userdata($this->speaker)->add_cap('manage_options');
        $this->assertFalse(ll_tools_category_video_can_access());
        wp_set_current_user(0);
        $this->assertWPError(ll_tools_category_video_get_sources());
    }

    public function test_source_query_failure_is_retryable_instead_of_empty_success(): void
    {
        global $wpdb;
        $filter = static function (string $sql): string {
            return strpos($sql, "SELECT w.ID FROM") !== false && strpos($sql, "ORDER BY w.ID ASC LIMIT") !== false
                ? 'SELECT ll_video_deliberately_missing_column' : $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $filter);
        try { $page = ll_tools_category_video_get_items($this->wordset, $this->category); }
        finally { remove_filter('query', $filter); $wpdb->suppress_errors($previous); }
        $this->assertWPError($page);
        $this->assertSame(503, $page->get_error_data()['status']);
    }

    public function test_image_resolution_does_not_create_cross_wordset_copies_or_change_links(): void
    {
        $word = $this->word();
        $other = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Image owner']);
        $image = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'publish']);
        update_post_meta($image, '_thumbnail_id', $this->attachment);
        ll_tools_set_word_image_wordset_owner($image, $other);
        update_post_meta($word, '_ll_autopicked_image_id', $image);
        $before = wp_count_posts('word_images')->publish;
        $this->assertSame('', ll_tools_category_video_image_url($word, $this->wordset));
        $this->assertSame($image, (int) get_post_meta($word, '_ll_autopicked_image_id', true));
        $this->assertSame($before, wp_count_posts('word_images')->publish);
    }

    public function test_nested_image_metadata_failure_returns_retryable_error_and_retry_uses_the_same_cursor(): void
    {
        global $wpdb;
        $word = $this->word();
        $this->audio($word);
        $image = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'publish']);
        update_post_meta($image, '_thumbnail_id', $this->attachment);
        ll_tools_set_word_image_wordset_owner($image, $this->wordset);
        update_post_meta($word, '_ll_autopicked_image_id', $image);
        wp_cache_delete($image, 'post_meta');
        $faults = 0;
        $fault = static function (string $sql) use ($wpdb, $image, &$faults): string {
            if (str_contains($sql, "FROM {$wpdb->postmeta}")
                && preg_match('/post_id IN\s*\(\s*' . $image . '\s*\)/', $sql)) {
                $faults++;
                return 'SELECT ll_video_missing_nested_image_column';
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fault);
        try {
            $failed = ll_tools_category_video_get_items($this->wordset, $this->category, 0, 0);
        } finally {
            remove_filter('query', $fault);
            $wpdb->suppress_errors($previous);
            $wpdb->last_error = '';
        }
        $this->assertGreaterThan(0, $faults);
        $this->assertWPError($failed);
        $this->assertSame(503, $failed->get_error_data()['status']);
        // No global cache flush: the failed read must evict its poisoned metadata.
        $retry = ll_tools_category_video_get_items($this->wordset, $this->category, 0, 0);
        $this->assertNotWPError($retry);
        $this->assertSame([$word], array_column($retry['items'], 'id'));
        $this->assertSame([], $retry['skipped']);
        $this->assertSame($word, $retry['next_cursor']);
    }

    public function test_duplicate_and_legacy_speaker_rows_use_the_same_attribution_in_both_reads(): void
    {
        $author = get_current_user_id();
        $word = $this->word();
        $explicit = $this->audio($word);
        delete_post_meta($explicit, 'speaker_user_id');
        foreach (['-1', '0', (string) $this->speaker, (string) $author] as $value) {
            add_post_meta($explicit, 'speaker_user_id', $value);
        }

        $legacy_word = $this->word();
        $legacy = $this->audio($legacy_word);
        update_post_meta($legacy, 'speaker_user_id', 'invalid');

        $sources = ll_tools_category_video_get_sources($this->wordset, $this->category);
        $this->assertSame([$author, $this->speaker], array_column($sources['speakers'], 'id'));
        $selected = ll_tools_category_video_get_items($this->wordset, $this->category, $this->speaker);
        $this->assertSame([$explicit], array_column($selected['items'], 'recording_id'));
        $this->assertSame([$this->speaker], array_column($selected['items'], 'speaker_id'));
        $fallback = ll_tools_category_video_get_items($this->wordset, $this->category, $author);
        $this->assertSame([$legacy], array_column($fallback['items'], 'recording_id'));
        $this->assertSame([$author], array_column($fallback['items'], 'speaker_id'));
    }

    public function test_nested_linked_image_read_failure_clears_partial_metadata_and_allows_same_cursor_retry(): void
    {
        global $wpdb;
        $word = $this->word(0, 0, 'publish', false);
        $this->audio($word);
        $image = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'publish']);
        update_post_meta($image, '_thumbnail_id', $this->attachment);
        update_post_meta($word, '_ll_autopicked_image_id', $image);
        clean_post_cache($image);
        $failed = false;
        $filter = static function (string $sql) use ($wpdb, $image, &$failed): string {
            $from = "FROM {$wpdb->postmeta} WHERE post_id IN ({$image})";
            if (!$failed && strpos($sql, $from) !== false) {
                $failed = true;
                return 'SELECT ll_video_deliberately_missing_image_meta';
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $filter);
        try {
            $result = ll_tools_category_video_get_items($this->wordset, $this->category, 0, $word - 1);
        } finally {
            remove_filter('query', $filter);
            $wpdb->suppress_errors($previous);
        }
        $this->assertTrue($failed);
        $this->assertWPError($result);
        $this->assertSame(503, $result->get_error_data()['status']);
        $this->assertFalse(wp_cache_get($image, 'post_meta'));

        $retry = ll_tools_category_video_get_items($this->wordset, $this->category, 0, $word - 1);
        $this->assertSame([$word], array_column($retry['items'], 'id'));
        $this->assertSame([], $retry['skipped']);
        $this->assertSame($word, $retry['next_cursor']);
    }

    public function test_duplicate_speaker_metadata_uses_the_same_first_positive_rule_everywhere(): void
    {
        $word = $this->word();
        $audio = $this->audio($word);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        delete_post_meta($audio, 'speaker_user_id');
        add_post_meta($audio, 'speaker_user_id', 0);
        add_post_meta($audio, 'speaker_user_id', $this->speaker);
        add_post_meta($audio, 'speaker_user_id', $other);
        $sources = ll_tools_category_video_get_sources($this->wordset, $this->category);
        $this->assertSame([$this->speaker], array_column($sources['speakers'], 'id'));
        foreach ([0, $this->speaker] as $filter) {
            $page = ll_tools_category_video_get_items($this->wordset, $this->category, $filter);
            $this->assertSame($audio, $page['items'][0]['recording_id']);
            $this->assertSame($this->speaker, $page['items'][0]['speaker_id']);
        }
        $this->assertSame([], ll_tools_category_video_get_items($this->wordset, $this->category, $other)['items']);
    }

    public function test_absent_or_zero_speaker_metadata_falls_back_to_the_recording_author(): void
    {
        $word = $this->word();
        $audio = $this->audio($word);
        delete_post_meta($audio, 'speaker_user_id');
        $author = (int) get_post_field('post_author', $audio);
        foreach ([false, true] as $zero_metadata) {
            if ($zero_metadata) { add_post_meta($audio, 'speaker_user_id', 0); }
            $sources = ll_tools_category_video_get_sources($this->wordset, $this->category);
            $this->assertSame([$author], array_column($sources['speakers'], 'id'));
            $page = ll_tools_category_video_get_items($this->wordset, $this->category, $author);
            $this->assertSame($audio, $page['items'][0]['recording_id']);
            $this->assertSame($author, $page['items'][0]['speaker_id']);
        }
    }

    public function test_real_ajax_validates_nonce_capabilities_and_foreign_category_scope(): void
    {
        $word = $this->word();
        $audio = $this->audio($word);
        $request = ['nonce' => wp_create_nonce('ll_tools_category_video'), 'wordset_id' => $this->wordset,
            'category_id' => $this->category, 'speaker_id' => $this->speaker, 'cursor' => 0];
        $valid = $this->ajax($request);
        $this->assertTrue($valid['json']['success']);
        $this->assertSame($audio, $valid['json']['data']['items'][0]['recording_id']);
        $invalid = $this->ajax(array_merge($request, ['nonce' => 'invalid']));
        $this->assertSame('-1', (string) $invalid['die_message']);
        $this->assertSame(403, $invalid['die_response']);
        $foreign = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Foreign source']);
        $denied_scope = $this->ajax(array_merge($request, ['wordset_id' => $foreign]));
        $this->assertFalse($denied_scope['json']['success']);
        wp_set_current_user($this->speaker);
        get_userdata($this->speaker)->add_cap('view_ll_tools');
        $denied_user = $this->ajax($request);
        $this->assertFalse($denied_user['json']['success']);
    }

    private function ajax(array $request): array
    {
        $original_post = $_POST;
        $original_request = $_REQUEST;
        $die_message = null;
        $die_response = null;
        $die = static function ($message = '', $title = '', $args = []) use (&$die_message, &$die_response): void {
            $die_message = $message;
            $die_response = is_array($args) ? ($args['response'] ?? null) : null;
            throw new RuntimeException('video_ajax_complete');
        };
        $die_filter = static fn() => $die;
        $ajax_filter = static fn(): bool => true;
        add_filter('wp_die_ajax_handler', $die_filter);
        add_filter('wp_die_handler', $die_filter);
        add_filter('wp_doing_ajax', $ajax_filter);
        $_POST = $_REQUEST = $request;
        ob_start();
        try {
            do_action('wp_ajax_ll_tools_category_video_items');
            $this->fail('Expected the AJAX handler to finish its response.');
        } catch (RuntimeException $error) {
            $this->assertSame('video_ajax_complete', $error->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            $_POST = $original_post;
            $_REQUEST = $original_request;
            remove_filter('wp_die_ajax_handler', $die_filter);
            remove_filter('wp_die_handler', $die_filter);
            remove_filter('wp_doing_ajax', $ajax_filter);
        }
        return ['json' => json_decode($output, true), 'die_message' => $die_message, 'die_response' => $die_response];
    }

}
