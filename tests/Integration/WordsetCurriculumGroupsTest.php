<?php
declare(strict_types=1);

final class WordsetCurriculumGroupsTest extends LL_Tools_TestCase
{
    public function test_grouping_uses_full_depth_and_returns_only_visible_ids_in_display_order(): void
    {
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $categories = [];
        for ($i = 0; $i < 5; $i++) {
            $id = self::factory()->term->create(['taxonomy' => 'word-category']);
            ll_tools_set_category_wordset_owner($id, $wordset);
            $categories[] = $id;
        }
        [$hiddenRoot, $middle, $leaf, $otherRoot, $independent] = $categories;
        update_term_meta($wordset, 'll_wordset_category_ordering_mode', 'prerequisite');
        update_term_meta($wordset, 'll_wordset_category_prerequisites', [
            $middle => [$hiddenRoot],
            $leaf => [$middle, $otherRoot],
        ]);

        $this->assertSame([
            'enabled' => true,
            'levels' => [1 => [$independent, $otherRoot], 2 => [$middle], 3 => [$leaf]],
        ], ll_tools_wordset_curriculum_groups($wordset, [$leaf, $middle, $independent, $otherRoot, $leaf]));
        $this->assertSame([3 => [$leaf]], ll_tools_wordset_curriculum_groups($wordset, [$leaf])['levels']);
        update_term_meta($wordset, 'll_wordset_category_prerequisites', [$middle => [$leaf], $leaf => [$middle]]);
        $disabled = ['enabled' => false, 'levels' => []];
        $this->assertSame($disabled, ll_tools_wordset_curriculum_groups($wordset, [$otherRoot]));
        delete_term_meta($wordset, 'll_wordset_category_prerequisites');
        $this->assertSame($disabled, ll_tools_wordset_curriculum_groups($wordset, [$otherRoot]));
        update_term_meta($wordset, 'll_wordset_category_ordering_mode', 'manual');
        update_term_meta($wordset, 'll_wordset_category_prerequisites', [$middle => [$otherRoot]]);
        $this->assertSame($disabled, ll_tools_wordset_curriculum_groups($wordset, [$otherRoot, $middle]));
    }

    public function test_numbered_course_skips_missing_lessons_in_catalog_badges_and_study_scope(): void
    {
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $ids = self::factory()->term->create_many(5, ['taxonomy' => 'word-category']);
        foreach ($ids as $id) {
            ll_tools_set_category_wordset_owner($id, $wordset);
        }
        [$first, $second, $third, $sibling, $fourth] = $ids;
        $graph = [$second => [$first], $third => [$second], $sibling => [$second], $fourth => [$third]];
        update_term_meta($wordset, 'll_wordset_category_ordering_mode', 'prerequisite');
        update_term_meta($wordset, 'll_wordset_category_prerequisites', $graph);
        $policy = ll_tools_wordset_level_policy_signature($wordset);
        $defaults = [1 => [$first], 2 => [$second], 3 => [$third, $sibling], 4 => [$fourth]];
        $this->assertSame($defaults, ll_tools_wordset_curriculum_groups($wordset, $ids)['levels']);

        ll_tools_public_static_cache_reset_purge_once_state();
        update_term_meta($wordset, LL_TOOLS_WORDSET_CURRICULUM_NUMBERS_META, [3 => 5]);
        $criteria = ll_tools_public_static_cache_normalize_purge_criteria(['wordset_ids' => [$wordset]]);
        $this->assertArrayHasKey(md5(wp_json_encode($criteria)), $GLOBALS['ll_tools_public_static_cache_purged_keys']);
        $this->assertNotSame($policy, ll_tools_wordset_level_policy_signature($wordset));
        $this->assertSame([6 => [$fourth]], ll_tools_wordset_curriculum_groups($wordset, [$fourth])['levels']);
        $this->assertSame($graph, get_term_meta($wordset, 'll_wordset_category_prerequisites', true));

        $rows = array_map(static fn(int $id): array => ['id' => $id, 'is_public' => true], $ids);
        $content = [['id' => 321, 'menu_order' => 3], ['id' => 987, 'menu_order' => 5]];
        $catalog = ll_tools_wordset_level_page_catalog($wordset, $rows, $content, $complete);
        $this->assertTrue($complete);
        $this->assertSame([1, 2, 5, 6], array_keys($catalog['scope']));
        $this->assertSame([$third, $sibling], array_column($catalog['scope'][5], 'id'));
        $this->assertSame([1 => [], 2 => [], 5 => [987], 6 => []],
            array_column($catalog['public']['levels'], 'contentIds', 'level'));
        $markup = ll_tools_wordset_level_render_initial_catalog($catalog['public'] + ['i18n' => ['level' => 'Level %d']], false);
        $this->assertStringContainsString('data-ll-level-card="5"', $markup);
        $this->assertStringNotContainsString('data-ll-level-card="3"', $markup);
        $this->assertStringContainsString('data-ll-level-badge="5"', ll_tools_wordset_level_badge(5));

        delete_term_meta($wordset, LL_TOOLS_WORDSET_CURRICULUM_NUMBERS_META);
        $this->assertSame($policy, ll_tools_wordset_level_policy_signature($wordset));
        $this->assertSame($defaults, ll_tools_wordset_curriculum_groups($wordset, $ids)['levels']);
    }

    public function test_numbering_rejects_collisions_invalid_values_and_excessive_layout_offsets(): void
    {
        $depths = [0, 1, 2, 3];
        $this->assertSame([1 => 1, 2 => 3, 3 => 4, 4 => 8], ll_tools_wordset_curriculum_level_numbers($depths, [4 => 8, 2 => 3]));
        foreach ([[1 => 2], [2 => 0], [2 => 5, 4 => 6], [3 => '5'], [2 => 1000000], [2 => 1024], 'broken'] as $invalid) {
            $this->assertWPError(ll_tools_wordset_curriculum_level_numbers($depths, $invalid));
        }
    }

    public function test_turkish_reference_requires_the_published_site_wordset_and_category(): void
    {
        // Fixed-ID cached terms model the deployment without inserting or reassigning database IDs.
        $cache = [];
        foreach ([8062 => ['vocab', 'wordset'], 8121 => ['most-common-words-vocab', 'word-category']] as $id => [$slug, $taxonomy]) {
            $cache[$id] = wp_cache_get($id, 'terms');
            $term = self::factory()->term->create_and_get(['taxonomy' => $taxonomy]);
            $term->term_id = $id;
            $term->slug = $slug;
            wp_cache_set($id, $term, 'terms');
        }
        $turkish_home = static function (): string { return 'https://www.turkishtextbook.com/'; };
        try {
            $this->assertFalse(ll_tools_wordset_curriculum_is_turkish_reference(8062, 8121));
            add_filter('home_url', $turkish_home);
            $this->assertTrue(ll_tools_wordset_curriculum_is_turkish_reference(8062, 8121));
            $this->assertFalse(ll_tools_wordset_curriculum_is_turkish_reference(8063, 8121));
            $this->assertFalse(ll_tools_wordset_curriculum_is_turkish_reference(8062, 8122));
            $term = get_term(8121, 'word-category');
            $term->slug = 'another-category';
            wp_cache_set(8121, $term, 'terms');
            $this->assertFalse(ll_tools_wordset_curriculum_is_turkish_reference(8062, 8121));
        } finally {
            remove_filter('home_url', $turkish_home);
            foreach ($cache as $id => $original) {
                wp_cache_delete($id, 'terms');
                if ($original !== false) {
                    wp_cache_set($id, $original, 'terms');
                }
            }
        }
    }

    public function test_starter_lesson_leads_level_one_only_when_visible_and_in_that_level(): void
    {
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        [$first, $starter, $later] = self::factory()->term->create_many(3, ['taxonomy' => 'word-category']);
        $assignments = [$first => 1, $starter => 1, $later => 2];
        $public = static fn(int $id): array => ['id' => $id, 'is_public' => true, 'learning_supported' => true, 'count' => 5];
        $catalog = static function (array $ids) use ($wordset, $assignments, $public): array {
            $complete = null;
            return ll_tools_wordset_level_page_catalog($wordset, array_map($public, $ids), [], $complete, $assignments);
        };
        $before = ll_tools_wordset_level_policy_signature($wordset);
        update_term_meta($wordset, LL_TOOLS_WORDSET_STARTER_LESSON_META, $starter);
        $this->assertNotSame($before, ll_tools_wordset_level_policy_signature($wordset));
        $level_one = $catalog([$first, $starter, $later])['public']['levels'][0];
        $this->assertSame([$starter, $first], $level_one['categoryIds']);
        $this->assertSame($starter, $level_one['nextId']);
        $this->assertSame($first, $catalog([$first, $later])['public']['levels'][0]['nextId']);
        update_term_meta($wordset, LL_TOOLS_WORDSET_STARTER_LESSON_META, $later);
        $this->assertSame($first, $catalog([$first, $starter, $later])['public']['levels'][0]['nextId']);
    }

    public function test_catalog_learn_recommendation_requires_five_words(): void
    {
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        [$first, $second, $later] = self::factory()->term->create_many(3, ['taxonomy' => 'word-category']);
        $catalog = ll_tools_wordset_level_page_catalog($wordset, [
            ['id' => $first, 'is_public' => true, 'learning_supported' => true, 'count' => 4],
            ['id' => $second, 'is_public' => true, 'learning_supported' => true, 'count' => 5],
            ['id' => $later, 'is_public' => true, 'learning_supported' => true, 'count' => 3],
        ], [], $complete, [$first => 1, $second => 1, $later => 2]);
        $this->assertTrue($complete);
        $this->assertSame([$second, 0], array_column($catalog['public']['levels'], 'nextId'));
    }

    public function test_level_cards_include_only_actual_categories_and_content_with_a_matching_level(): void
    {
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $root = self::factory()->term->create(['taxonomy' => 'word-category']);
        $leaf = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($root, $wordset);
        ll_tools_set_category_wordset_owner($leaf, $wordset);
        update_term_meta($wordset, 'll_wordset_category_ordering_mode', 'prerequisite');
        update_term_meta($wordset, 'll_wordset_category_prerequisites', [$leaf => [$root]]);
        $catalog = ll_tools_wordset_level_page_catalog($wordset, [
            ['id' => $root, 'is_public' => true],
            ['id' => $leaf, 'is_public' => true],
            ['id' => 987, 'is_public' => true, 'is_virtual_category' => true],
        ], [['id' => 23, 'menu_order' => 2], ['id' => 39, 'menu_order' => 0]]);
        $this->assertSame([1 => [$root], 2 => [$leaf]], array_column($catalog['public']['levels'], 'categoryIds', 'level'));
        $this->assertSame([1 => [], 2 => [23]], array_column($catalog['public']['levels'], 'contentIds', 'level'));
        $this->assertSame([1, 2], array_keys($catalog['scope']));
    }
}
