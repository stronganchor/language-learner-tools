<?php
declare(strict_types=1);

final class AutomationTranslationLessonLookupTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    private function wordset(): WP_Term
    {
        $id = self::factory()->term->create(['taxonomy' => 'wordset']);
        return get_term($id, 'wordset');
    }

    private function lesson(WP_Term $wordset, string $title, string $slug, string $type = 'll_content_lesson', string $status = 'draft'): int
    {
        $id = self::factory()->post->create([
            'post_type' => $type,
            'post_status' => $status,
            'post_title' => $title,
            'post_name' => $slug,
        ]);
        $key = $type === 'll_vocab_lesson' ? LL_TOOLS_VOCAB_LESSON_WORDSET_META : LL_TOOLS_CONTENT_LESSON_WORDSET_META;
        update_post_meta($id, $key, (string) $wordset->term_id);
        return $id;
    }

    private function request(WP_Term $wordset, array $params, string $method = 'POST'): WP_REST_Request
    {
        $request = new WP_REST_Request($method, '/ll-tools/v1/wordsets/' . $wordset->slug . '/translations');
        $request->set_param('wordset', $wordset->slug);
        foreach ($params as $key => $value) {
            $request->set_param($key, $value);
        }
        return $request;
    }

    private function readCatalog(WP_Term $wordset, array $params)
    {
        return ll_tools_rest_automation_wordset_translations($this->request($wordset, $params, 'GET'));
    }

    public function test_catalog_pages_keep_owned_and_assigned_categories_in_scope_without_duplicate_ids(): void
    {
        $wordset = $this->wordset();
        $foreign = $this->wordset();
        $category = static fn($name) => self::factory()->term->create(['taxonomy' => 'word-category', 'name' => $name]);
        $first = $category('Zebra');
        $unrelated = $category('Other');
        $second = $category('Bee');
        $last = $category('Ant');
        update_term_meta($first, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, (string) $wordset->term_id);
        update_term_meta($unrelated, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, (string) $foreign->term_id);
        update_term_meta($second, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, (string) $wordset->term_id);
        // Assign while owned so normal editing hooks don't isolate a copy.
        update_term_meta($last, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, (string) $wordset->term_id);
        foreach ([$wordset, $wordset, $foreign] as $scope) {
            $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
            wp_set_object_terms($word, [(int) $scope->term_id], 'wordset');
            wp_set_object_terms($word, $scope === $foreign ? [$unrelated] : [$second, $last], 'word-category');
        }
        // Simulate a legacy category whose only membership is via words.
        delete_term_meta($last, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY);
        $params = ['catalog' => 'categories', 'per_page' => '2'];
        $page = $this->readCatalog($wordset, $params)->get_data();
        $this->assertSame([$first, $second], array_column($page['categories'], 'id'));
        $this->assertArrayNotHasKey('lessons', $page);
        $this->assertSame(1, $page['pagination']['version']);
        $this->assertSame($second, $page['pagination']['next_after_id']);
        $tail = $this->readCatalog($wordset, $params + ['after_id' => (string) $second])->get_data();
        $this->assertSame([$last], array_column($tail['categories'], 'id'));
        $this->assertFalse($tail['pagination']['has_more']);
        $this->assertNull($tail['pagination']['next_after_id']);
        $legacy = $this->readCatalog($wordset, [])->get_data();
        $this->assertArrayNotHasKey('pagination', $legacy);
        $this->assertSame([$last, $second, $first], array_column($legacy['categories'], 'id'));
        $this->assertSame($legacy['categories'][0], $tail['categories'][0]);
    }

    public function test_lesson_page_only_hydrates_the_requested_rows_and_excludes_other_wordsets_and_trash(): void
    {
        $wordset = $this->wordset();
        $first = $this->lesson($wordset, 'Zulu', 'zulu', 'll_vocab_lesson', 'private');
        $this->lesson($this->wordset(), 'Foreign', 'foreign');
        $this->lesson($wordset, 'Discarded', 'discarded', 'll_content_lesson', 'trash');
        $last = $this->lesson($wordset, 'Alpha', 'alpha');
        $read = [];
        $observer = static function ($title, $id) use (&$read) {
            $read[] = $id;
            return $title;
        };
        $params = ['catalog' => 'lessons', 'per_page' => 1];
        add_filter('the_title', $observer, 10, 2);
        try {
            $page = $this->readCatalog($wordset, $params)->get_data();
        } finally {
            remove_filter('the_title', $observer, 10);
        }
        $this->assertSame([$first], array_column($page['lessons'], 'id'));
        $this->assertNotContains($last, $read, 'The lookahead ID must not be formatted.');
        $this->assertArrayNotHasKey('categories', $page);
        $this->assertTrue($page['pagination']['has_more']);
        $this->assertSame($first, $page['pagination']['next_after_id']);
        $tail = $this->readCatalog($wordset, $params + ['after_id' => $first])->get_data();
        $this->assertSame([$last], array_column($tail['lessons'], 'id'));
        $this->assertNull($tail['pagination']['next_after_id']);
        $empty = $this->readCatalog($wordset, $params + ['after_id' => $last])->get_data();
        $this->assertSame([], $empty['lessons']);
        $this->assertFalse($empty['pagination']['has_more']);
    }

    public function test_invalid_catalog_parameters_never_trigger_the_full_catalog(): void
    {
        $wordset = $this->wordset();
        foreach ([['per_page' => 5], ['catalog' => 'all'], ['catalog' => ['categories']],
            ['catalog' => 'categories', 'per_page' => 0], ['catalog' => 'lessons', 'per_page' => 101],
            ['catalog' => 'categories', 'after_id' => '-1'], ['catalog' => 'lessons', 'after_id' => '99999999999999999999'],
            ['catalog' => 'lessons', 'after_id' => ['3']]] as $invalid) {
            $result = $this->readCatalog($wordset, $invalid);
            $this->assertWPError($result);
            $this->assertSame(400, $result->get_error_data()['status']);
        }
    }

    public function test_large_lesson_catalog_uses_keyset_limits_and_leaves_the_rest_unhydrated(): void
    {
        global $wpdb;
        $wordset = $this->wordset();
        $ids = [];
        for ($i = 0; $i < 251; $i++) {
            $wpdb->insert($wpdb->posts, [
                'post_type' => 'll_content_lesson', 'post_status' => 'draft',
                'post_title' => 'Lesson ' . (251 - $i), 'post_name' => 'bulk-' . $i,
                'post_content' => '', 'post_excerpt' => str_repeat('Sample excerpt ', 30),
                'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '',
            ]);
            $id = (int) $wpdb->insert_id;
            $ids[] = $id;
            $wpdb->insert($wpdb->postmeta, [
                'post_id' => $id, 'meta_key' => LL_TOOLS_CONTENT_LESSON_WORDSET_META,
                'meta_value' => (string) $wordset->term_id,
            ]);
        }
        $seen = [];
        $after = 0;
        foreach ([100, 100, 51] as $count) {
            $data = $this->readCatalog($wordset, ['catalog' => 'lessons', 'after_id' => $after, 'per_page' => 100])->get_data();
            $this->assertCount($count, $data['lessons']);
            $seen = array_merge($seen, array_column($data['lessons'], 'id'));
            $after = $data['pagination']['next_after_id'];
            if ($after !== null) {
                $this->assertFalse(wp_cache_get($ids[count($seen)], 'posts'));
                $this->assertFalse(wp_cache_get($ids[count($seen)], 'post_meta'));
            }
        }
        $this->assertNull($after);
        $this->assertSame($ids, $seen);
    }

    public function test_failed_catalog_query_does_not_advertise_the_final_page(): void
    {
        global $wpdb;
        $wordset = $this->wordset();
        $fail = static fn($sql) => str_contains($sql, 'SELECT category.term_id FROM') ? 'SELECT * FROM ll_missing_catalog_table' : $sql;
        $previous = $wpdb->suppress_errors();
        add_filter('query', $fail);
        try {
            $result = $this->readCatalog($wordset, ['catalog' => 'categories']);
            $this->assertWPError($result);
            $this->assertSame(503, $result->get_error_data()['status']);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame([], $this->readCatalog($wordset, ['catalog' => 'categories'])->get_data()['categories']);
    }

    /** @return array<int,WP_Post> */
    private function synthetic_catalog(int $count): array
    {
        $posts = [];
        for ($index = 0; $index < $count; $index++) {
            $posts[] = new WP_Post((object) [
                'ID' => 1000000 + $index,
                'post_type' => 'll_content_lesson',
                'post_status' => 'draft',
                'post_password' => '',
                'post_title' => sprintf('Catalog %04d', $index),
                'post_name' => sprintf('catalog-%04d', $index),
                'post_content' => '',
                'post_excerpt' => '',
                'filter' => 'raw',
            ]);
        }
        return $posts;
    }

    public function test_canonical_slug_is_one_scoped_row_and_never_matches_a_filtered_title(): void
    {
        $wordset = $this->wordset();
        $foreign = $this->wordset();
        $filtered = $this->lesson($wordset, 'A Filtered title', 'different-slug');
        $expected = $this->lesson($wordset, 'B Canonical slug', 'stable-lesson', 'll_vocab_lesson', 'private');
        $this->lesson($foreign, '0 Foreign lesson', 'stable-lesson');
        $title_filter = static fn($title, $id) => (int) $id === $filtered ? 'Stable Lesson' : $title;
        $queries = [];
        $observer = static function (WP_Query $query) use (&$queries): void {
            if ($query->get('ll_tools_translation_lesson_lookup')) {
                $queries[] = $query->query_vars;
            }
        };
        add_filter('the_title', $title_filter, 10, 2);
        add_action('pre_get_posts', $observer);
        try {
            $context = [];
            $post = ll_tools_rest_automation_translation_resolve_lesson($wordset, ['lookup' => 'slug', 'lesson_slug' => 'Stable Lesson'], $context);
            $this->assertInstanceOf(WP_Post::class, $post, is_wp_error($post) ? $post->get_error_code() : '');
            $this->assertSame($expected, (int) $post->ID);
            $again = ll_tools_rest_automation_translation_resolve_lesson($wordset, ['lookup' => 'slug', 'post_slug' => 'stable-lesson'], $context);
            $this->assertSame($expected, (int) $again->ID);
            $this->assertCount(1, $queries, 'Repeated canonical selectors reuse only this write request\'s result.');
            $this->assertSame(1, $queries[0]['posts_per_page']);
            $this->assertSame('stable-lesson', $queries[0]['name']);
            $this->assertFalse($queries[0]['update_post_meta_cache']);
            $this->assertFalse($queries[0]['update_post_term_cache']);
            $this->assertStringContainsString((string) $wordset->term_id, wp_json_encode($queries[0]['meta_query']));
        } finally {
            remove_filter('the_title', $title_filter, 10);
            remove_action('pre_get_posts', $observer);
        }
    }

    public function test_legacy_names_preserve_filtered_title_or_slug_first_match_and_id_precedence(): void
    {
        $wordset = $this->wordset();
        $first = $this->lesson($wordset, 'A First by raw title', 'first-lesson');
        $slug = $this->lesson($wordset, 'B Later slug match', 'requested-lesson');
        $title_filter = static fn($title, $id) => (int) $id === $first ? 'Requested Lesson' : $title;
        add_filter('the_title', $title_filter, 10, 2);
        try {
            $context = [];
            foreach (['lesson', 'post_slug', 'lesson_slug', 'slug', 'title', 'name'] as $key) {
                $post = ll_tools_rest_automation_translation_resolve_lesson($wordset, [$key => 'REQUESTED LESSON'], $context);
                $this->assertInstanceOf(WP_Post::class, $post);
                $this->assertSame($first, (int) $post->ID, $key);
            }
            $post = ll_tools_rest_automation_translation_resolve_lesson($wordset, ['id' => $slug, 'lesson' => 'Requested Lesson'], $context);
            $this->assertSame($slug, (int) $post->ID);
        } finally { remove_filter('the_title', $title_filter, 10); }
    }

    public function test_missing_canonical_slugs_and_foreign_ids_stay_fail_closed(): void
    {
        $wordset = $this->wordset();
        $foreign = $this->wordset();
        $foreign_id = $this->lesson($foreign, 'Foreign target', 'foreign-target');
        $missing = ll_tools_rest_automation_translation_resolve_lesson($wordset, ['lookup' => 'slug', 'lesson_slug' => 'foreign-target']);
        $this->assertWPError($missing);
        $this->assertSame('ll_tools_rest_translation_lesson_not_found', $missing->get_error_code());
        $denied = ll_tools_rest_automation_translation_resolve_lesson($wordset, ['id' => $foreign_id]);
        $this->assertWPError($denied);
        $this->assertSame('ll_tools_rest_translation_lesson_forbidden', $denied->get_error_code());
        $invalid = ll_tools_rest_automation_translation_resolve_lesson($wordset, ['lookup' => 'guess', 'lesson' => 'anything']);
        $this->assertWPError($invalid);
        $this->assertSame('ll_tools_rest_translation_lesson_lookup_invalid', $invalid->get_error_code());
    }

    public function test_legacy_pages_are_shared_between_items_and_stop_at_the_request_budget(): void
    {
        $wordset = $this->wordset();
        $rows = $this->synthetic_catalog(1001);
        $pages = [];
        $short_circuit = static function ($posts, WP_Query $query) use ($rows, &$pages) {
            if (!$query->get('ll_tools_translation_lesson_lookup')) return $posts;
            $limit = (int) $query->get('posts_per_page');
            $offset = (int) $query->get('offset');
            $pages[] = [$limit, $offset];
            return array_slice($rows, $offset, $limit);
        };
        add_filter('posts_pre_query', $short_circuit, 10, 2);
        try {
            $context = [];
            foreach (['missing first name', 'missing second name', 'missing third name'] as $name) {
                $result = ll_tools_rest_automation_translation_resolve_lesson($wordset, ['lesson' => $name], $context);
                $this->assertWPError($result);
                $this->assertSame('ll_tools_rest_translation_lesson_lookup_limit', $result->get_error_code(), wp_json_encode($pages));
            }
            $this->assertCount(11, $pages);
            $this->assertSame([1, 1000], $pages[10]);
            $this->assertSame(1001, array_sum(array_column($pages, 0)));
            $this->assertSame(1000, $context['legacy'][(int) $wordset->term_id]['offset']);
        } finally { remove_filter('posts_pre_query', $short_circuit, 10); }
    }

    public function test_complete_thousand_row_catalog_reports_missing_instead_of_budget_exhaustion(): void
    {
        $wordset = $this->wordset();
        $rows = $this->synthetic_catalog(1000);
        $short_circuit = static function ($posts, WP_Query $query) use ($rows) {
            return $query->get('ll_tools_translation_lesson_lookup')
                ? array_slice($rows, (int) $query->get('offset'), (int) $query->get('posts_per_page')) : $posts;
        };
        add_filter('posts_pre_query', $short_circuit, 10, 2);
        try {
            $result = ll_tools_rest_automation_translation_resolve_lesson($wordset, ['title' => 'missing title']);
            $this->assertWPError($result);
            $this->assertSame('ll_tools_rest_translation_lesson_not_found', $result->get_error_code());
        } finally { remove_filter('posts_pre_query', $short_circuit, 10); }
    }

    public function test_failed_lookup_query_is_retryable_and_never_applies_other_translation_items(): void
    {
        global $wpdb;
        $wordset = $this->wordset();
        $short_circuit = static function ($posts, WP_Query $query) use ($wpdb) {
            if ($query->get('ll_tools_translation_lesson_lookup')) {
                $wpdb->last_error = 'Injected lesson lookup read failure';
                return [];
            }
            return $posts;
        };
        add_filter('posts_pre_query', $short_circuit, 10, 2);
        try {
            $result = ll_tools_rest_automation_wordset_translations($this->request($wordset, [
                'locale' => 'tr_TR',
                'wordset_translation' => ['name' => 'Must stay unapplied'],
                'lessons' => [['lookup' => 'slug', 'lesson_slug' => 'missing-lesson', 'title' => 'Must stay unapplied']],
            ]));
            $this->assertWPError($result);
            $this->assertSame(503, $result->get_error_data()['status']);
            $this->assertSame('ll_tools_rest_translation_lesson_lookup_unavailable', $result->get_error_data()['errors'][0]['code']);
            $this->assertSame([], ll_tools_get_entity_translations('term', (int) $wordset->term_id));
        } finally { remove_filter('posts_pre_query', $short_circuit, 10); }
    }

    public function test_write_item_limit_rejects_the_batch_before_translation_mutations(): void
    {
        $wordset = $this->wordset();
        $result = ll_tools_rest_automation_wordset_translations($this->request($wordset, [
            'locale' => 'tr_TR',
            'items' => array_fill(0, 101, ['type' => 'wordset', 'name' => 'Must stay unapplied']),
        ]));
        $this->assertWPError($result);
        $this->assertSame('ll_tools_rest_translation_item_limit', $result->get_error_code());
        $this->assertSame([], ll_tools_get_entity_translations('term', (int) $wordset->term_id));
    }
}
