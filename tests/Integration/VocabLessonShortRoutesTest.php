<?php
declare(strict_types=1);

final class VocabLessonShortRoutesTest extends LL_Tools_TestCase
{
    private array $getBefore;
    private array $postBefore;
    private array $serverBefore;
    private WP_Rewrite $rewriteBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->getBefore = $_GET;
        $this->postBefore = $_POST;
        $this->serverBefore = $_SERVER;
        $this->rewriteBefore = clone $GLOBALS['wp_rewrite'];
        update_option('permalink_structure', '/%postname%/');
        $GLOBALS['wp_rewrite']->init();
        update_option('rewrite_rules', ll_tools_content_route_rules());
    }

    protected function tearDown(): void
    {
        $_GET = $this->getBefore;
        $_POST = $this->postBefore;
        $_SERVER = $this->serverBefore;
        $GLOBALS['wp_rewrite'] = $this->rewriteBefore;
        unset($GLOBALS['ll_tools_vocab_lesson_request']);
        parent::tearDown();
    }

    public function test_single_and_double_suffixes_resolve_within_their_own_wordsets(): void
    {
        $first = $this->createWordset('short-routes-east');
        $second = $this->createWordset('short-routes-west');
        $intermediate_slug = 'insects-short-routes-east';
        $double_slug = 'insects-short-routes-east-short-routes-east';
        $single_slug = 'insects-short-routes-west';
        foreach (['insects', $intermediate_slug] as $unused_slug) {
            $source_id = self::factory()->term->create([
                'taxonomy' => 'word-category',
                'name' => $unused_slug,
                'slug' => $unused_slug,
            ]);
            $this->assertIsInt($source_id);
        }
        $first_lesson = $this->createLesson($first, $double_slug);
        $second_lesson = $this->createLesson($second, $single_slug);

        $this->assertSame(home_url('/short-routes-east/insects/'), get_permalink($first_lesson));
        $this->assertSame(home_url('/short-routes-west/insects/'), get_permalink($second_lesson));
        $this->assertSame($first_lesson, ll_tools_find_vocab_lesson_post_id($first->slug, 'insects'));
        $this->assertSame($second_lesson, ll_tools_find_vocab_lesson_post_id($second->slug, 'insects'));
        $this->assertSame($first_lesson, ll_tools_find_vocab_lesson_post_id($first->slug, $intermediate_slug));
        $this->assertSame($first_lesson, ll_tools_find_vocab_lesson_post_id($first->slug, $double_slug));
        $this->assertSame($second_lesson, ll_tools_find_vocab_lesson_post_id($second->slug, $single_slug));
        $this->assertSame(0, ll_tools_find_vocab_lesson_post_id($second->slug, $double_slug));
    }

    public function test_an_exact_category_keeps_its_link_when_another_slug_could_shorten_to_it(): void
    {
        $wordset = $this->createWordset('short-routes-exact');
        $exact = $this->createLesson($wordset, 'plants');
        $stored_slug = 'plants-short-routes-exact-short-routes-exact';
        $suffixed = $this->createLesson($wordset, $stored_slug);

        $this->assertSame(home_url('/short-routes-exact/plants/'), get_permalink($exact));
        $this->assertSame(home_url('/short-routes-exact/' . $stored_slug . '/'), get_permalink($suffixed));
        $this->assertSame($exact, ll_tools_find_vocab_lesson_post_id($wordset->slug, 'plants'));
        $this->assertSame($suffixed, ll_tools_find_vocab_lesson_post_id($wordset->slug, $stored_slug));
    }

    public function test_two_lessons_with_the_same_short_alias_keep_their_individual_links(): void
    {
        $wordset = $this->createWordset('short-routes-ambiguous');
        $first_slug = 'birds-short-routes-ambiguous';
        $second_slug = 'birds-short-routes-ambiguous-short-routes-ambiguous';
        $first = $this->createLesson($wordset, $first_slug);
        $second = $this->createLesson($wordset, $second_slug);

        $this->assertSame(0, ll_tools_find_vocab_lesson_post_id($wordset->slug, 'birds'));
        $this->assertSame($first, ll_tools_find_vocab_lesson_post_id($wordset->slug, $first_slug));
        $this->assertSame($second, ll_tools_find_vocab_lesson_post_id($wordset->slug, $second_slug));
        $this->assertSame(home_url('/short-routes-ambiguous/' . $first_slug . '/'), get_permalink($first));
        $this->assertSame(home_url('/short-routes-ambiguous/' . $second_slug . '/'), get_permalink($second));
    }

    public function test_reserved_wordset_views_keep_their_routes(): void
    {
        $wordset = $this->createWordset('short-routes-reserved');

        foreach (['progress', 'games'] as $view) {
            $stored_slug = $view . '-' . $wordset->slug;
            $lesson = $this->createLesson($wordset, $stored_slug);
            $this->assertSame(home_url('/' . $wordset->slug . '/' . $stored_slug . '/'), get_permalink($lesson));
            $query_vars = ll_tools_route_vocab_lesson_request([
                'll_vocab_lesson_wordset' => $wordset->slug,
                'll_vocab_lesson_category' => $view,
            ]);

            $this->assertSame($wordset->slug, $query_vars['ll_wordset_page'] ?? null);
            $this->assertSame($view, $query_vars['ll_wordset_view'] ?? null);
            $this->assertArrayNotHasKey('p', $query_vars);
        }
    }

    public function test_only_get_and_head_on_the_old_path_offer_a_redirect_with_query_parameters(): void
    {
        $wordset = $this->createWordset('short-routes-redirect');
        $stored_slug = 'animals-short-routes-redirect-short-routes-redirect';
        $lesson = $this->createLesson($wordset, $stored_slug);
        $this->installLessonRewrite($wordset);
        $query_args = ['ll_locale' => 'tr', 'utm_source' => 'shared-link'];
        $old_url = add_query_arg($query_args, home_url('/' . $wordset->slug . '/' . $stored_slug . '/'));
        $short_url = add_query_arg($query_args, home_url('/' . $wordset->slug . '/animals/'));

        $this->go_to($old_url);
        $this->assertTrue(is_singular('ll_vocab_lesson'));
        $this->assertSame($lesson, get_queried_object_id());
        foreach (['GET', 'HEAD'] as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $redirect_url = ll_tools_vocab_lesson_get_legacy_redirect_url();
            $this->assertSame(wp_parse_url($short_url, PHP_URL_PATH), wp_parse_url($redirect_url, PHP_URL_PATH));
            parse_str((string) wp_parse_url($redirect_url, PHP_URL_QUERY), $actual_query_args);
            $this->assertEquals($query_args, $actual_query_args);
        }

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->assertSame('', ll_tools_vocab_lesson_get_legacy_redirect_url());

        $this->go_to($short_url);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertSame($lesson, get_queried_object_id());
        $this->assertSame('', ll_tools_vocab_lesson_get_legacy_redirect_url());
    }

    public function test_anonymous_requests_do_not_disclose_a_private_or_preview_only_lesson_alias(): void
    {
        $wordset = $this->createWordset('short-routes-privacy');
        $stored_slug = 'colors-short-routes-privacy';
        $lesson = $this->createLesson($wordset, $stored_slug);
        $category_id = (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        $this->installLessonRewrite($wordset);
        wp_set_current_user(0);
        $old_url = home_url('/' . $wordset->slug . '/' . $stored_slug . '/');

        $this->go_to($old_url);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertSame(home_url('/short-routes-privacy/colors/'), ll_tools_vocab_lesson_get_legacy_redirect_url());

        update_term_meta($category_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->assertSame('', ll_tools_vocab_lesson_get_legacy_redirect_url());

        delete_term_meta($category_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, '1');
        $this->assertSame('', ll_tools_vocab_lesson_get_legacy_redirect_url());
    }

    public function test_numbered_map_uses_an_unclaimed_lesson_path_even_with_a_course_landing_page(): void
    {
        [$term, $lesson, , $category] = $this->createWordLinkFixture();
        $course = (int) $term->term_id;
        $parent = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $term->slug]);
        $setting = ['map' => 'biblical-geography', 'categories' => [$category], 'placement' => 'level-card', 'quiz_number' => '55.5'];
        update_term_meta($course, 'll_tools_lesson_activities', ['map-labels' => $setting]);
        $this->completeLlToolsSimulatedRequest();
        $url = home_url('/word-links/quiz-55-5/');
        $game = ll_tools_lesson_activities_for_category($course, $category)[0];
        $this->assertSame($url, $game['quiz_url']);
        $this->assertSame(55, $game['quiz_level']);
        parse_str(wp_parse_url($game['url'], PHP_URL_QUERY), $query);
        $this->assertSame($lesson, ll_tools_lesson_map_target($query));
        foreach ([$url, untrailingslashit($url) . '?ll_locale=es_ES'] as $link) {
            $this->go_to($link);
            foreach (['GET', 'HEAD'] as $method) {
                $_SERVER['REQUEST_METHOD'] = $method;
                $this->assertSame(['lesson' => $lesson, 'level' => 55], ll_tools_lesson_map_bookmark());
            }
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $this->assertSame([], ll_tools_lesson_map_bookmark());
        }
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->go_to(home_url('/word-links/quiz-55-50/'));
        $this->assertSame([], ll_tools_lesson_map_bookmark());
        $this->go_to($url);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, '1');
        $this->assertSame(0, ll_tools_lesson_map_bookmark()['lesson']);
        delete_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META);
        update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->assertSame(0, ll_tools_lesson_map_bookmark()['lesson']);
        delete_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY);
        $this->assertSame($lesson, ll_tools_lesson_map_bookmark()['lesson']);
        update_term_meta($course, 'll_tools_lesson_activities', ['map-labels' => ['placement' => 'buttons'] + $setting]);
        $this->assertSame([], ll_tools_lesson_map_bookmark());
        update_term_meta($course, 'll_tools_lesson_activities', ['map-labels' => $setting]);
        self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_parent' => $parent, 'post_name' => 'quiz-55-5']);
        $this->assertSame([], ll_tools_lesson_map_bookmark());
        $this->assertArrayNotHasKey('quiz_url', ll_tools_lesson_activities_for_category($course, $category)[0]);
    }

    public function test_numbered_map_never_replaces_a_published_quiz_or_ambiguous_alias(): void
    {
        [$term, , , $category] = $this->createWordLinkFixture();
        $setting = ['map' => 'biblical-geography', 'categories' => [$category], 'placement' => 'level-card', 'quiz_number' => '55.5'];
        update_term_meta($term->term_id, 'll_tools_lesson_activities', ['map-labels' => $setting]);
        $existing = $this->createLesson($term, 'quiz-55-5-word-links');
        $url = home_url('/word-links/quiz-55-5/');
        $this->go_to($url);
        $this->assertSame($existing, get_queried_object_id());
        $this->assertSame([], ll_tools_lesson_map_bookmark());
        $this->assertSame([], ll_tools_lesson_map_quiz_route($term, $setting));
        $this->createLesson($term, 'quiz-55-5-word-links-word-links');
        $this->go_to($url);
        $this->assertSame([], ll_tools_lesson_map_bookmark());
        $this->assertSame([], ll_tools_lesson_map_quiz_route($term, $setting));
    }

    public function test_word_title_and_translation_reach_the_same_card_for_get_and_head(): void
    {
        [$wordset, $lesson, $word] = $this->createWordLinkFixture();
        foreach (['simbwale', 'sincap/', rawurlencode('sımbwale')] as $slug) {
            $this->go_to(home_url('/' . $wordset->slug . '/' . $slug . '?ll_locale=tr'));
            foreach (['GET', 'HEAD'] as $method) {
                $_SERVER['REQUEST_METHOD'] = $method;
                $this->assertSame(
                    get_permalink($lesson) . '?ll_locale=tr#word-' . $word,
                    ll_tools_vocab_lesson_get_word_redirect_url(),
                    $method . ' ' . $slug
                );
            }
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
        }
        $this->go_to(get_permalink($lesson));
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertSame($lesson, get_queried_object_id());
        $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
    }

    public function test_ambiguous_aliases_do_not_claim_another_card_or_category(): void
    {
        [$wordset] = $this->createWordLinkFixture(true);
        foreach (['sincap', 'sinc', 'unknown'] as $slug) {
            $this->go_to(home_url('/' . $wordset->slug . '/' . $slug . '/'));
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $this->assertTrue(is_404());
            $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
        }
        $category_lesson = $this->createLesson($wordset, 'simbwale-' . $wordset->slug);
        $this->go_to(home_url('/' . $wordset->slug . '/simbwale/'));
        $this->assertSame($category_lesson, get_queried_object_id());
        $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
        $this->createLesson($wordset, 'simbwale-' . $wordset->slug . '-' . $wordset->slug);
        $this->go_to(home_url('/' . $wordset->slug . '/simbwale/'));
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertTrue(is_404());
        $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
    }

    public function test_word_alias_cannot_disclose_restricted_lessons_or_hidden_words(): void
    {
        [$wordset, $lesson, $word, $category] = $this->createWordLinkFixture();
        $this->go_to(home_url('/' . $wordset->slug . '/sincap/'));
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertNotSame('', ll_tools_vocab_lesson_get_word_redirect_url());
        update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
        delete_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, '1');
        $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
        delete_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META);
        update_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META, ['embedded_mode' => 'practice']);
        $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
        delete_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_ACTIVITIES_META);
        wp_update_post(['ID' => $lesson, 'post_password' => 'protected']);
        $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
        wp_update_post(['ID' => $lesson, 'post_password' => '']);
        $this->assertNotSame('', ll_tools_vocab_lesson_get_word_redirect_url());
        wp_update_post(['ID' => $word, 'post_status' => 'draft']);
        $this->assertSame('', ll_tools_vocab_lesson_get_word_redirect_url());
    }

    public function test_alias_waits_for_a_stable_search_index_without_affecting_the_lesson(): void
    {
        [$wordset, $lesson] = $this->createWordLinkFixture();
        $wordset_id = (int) $wordset->term_id;
        $lock = ll_tools_acquire_wordset_category_search_lock($wordset_id, 30);
        $this->assertTrue((bool) $lock['acquired']);
        try {
            $this->assertSame([], ll_tools_vocab_lesson_find_word_alias($wordset_id, 'sincap'));
            $this->assertSame($lesson, ll_tools_find_vocab_lesson_post_id($wordset->slug, 'animals'));
        } finally {
            ll_tools_release_wordset_category_search_lock($lock);
        }
        $this->assertNotEmpty(ll_tools_vocab_lesson_find_word_alias($wordset_id, 'sincap'));
    }

    private function createWordLinkFixture(bool $duplicate = false): array
    {
        $wordset = $this->createWordset('word-links');
        $lesson = $this->createLesson($wordset, 'animals-word-links');
        $category = (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        update_term_meta($category, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category, 'll_quiz_option_type', 'text_translation');
        $words = [];
        foreach ($duplicate ? ['Sımbwale', 'Other name'] : ['Sımbwale'] as $title) {
            $word = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => $title,
                'meta_input' => ['word_translation' => 'Sincap'],
            ]);
            wp_set_object_terms($word, [(int) $wordset->term_id], 'wordset');
            wp_set_object_terms($word, [$category], 'word-category');
            $words[] = $word;
        }
        $state = ll_tools_wordset_category_search_process_rebuild_batch((int) $wordset->term_id);
        $this->assertSame('completed', $state['status']);
        $this->installLessonRewrite($wordset);
        wp_set_current_user(0);
        return [$wordset, $lesson, $words[0], $category];
    }

    private function createWordset(string $slug): WP_Term
    {
        $wordset = self::factory()->term->create_and_get([
            'taxonomy' => 'wordset',
            'name' => $slug,
            'slug' => $slug,
        ]);
        $this->assertInstanceOf(WP_Term::class, $wordset);
        $enabled = ll_tools_get_vocab_lesson_wordset_ids();
        $enabled[] = (int) $wordset->term_id;
        update_option('ll_vocab_lesson_wordsets', array_values(array_unique($enabled)));
        return $wordset;
    }

    private function createLesson(WP_Term $wordset, string $category_slug): int
    {
        $category_id = self::factory()->term->create([
            'taxonomy' => 'word-category',
            'name' => $category_slug,
            'slug' => $category_slug,
        ]);
        $this->assertIsInt($category_id);
        ll_tools_set_category_wordset_owner($category_id, (int) $wordset->term_id, $category_id);
        return self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'meta_input' => [
                LL_TOOLS_VOCAB_LESSON_WORDSET_META => (int) $wordset->term_id,
                LL_TOOLS_VOCAB_LESSON_CATEGORY_META => $category_id,
            ],
        ]);
    }

    private function installLessonRewrite(WP_Term $wordset): void
    {
        update_option('permalink_structure', '/%postname%/');
        update_option('rewrite_rules', ll_tools_content_route_rules() + [
            '^' . preg_quote($wordset->slug, '/') . '/([^/]+)/?$' =>
                'index.php?ll_vocab_lesson_wordset=' . $wordset->slug . '&ll_vocab_lesson_category=$matches[1]',
        ]);
    }
}
