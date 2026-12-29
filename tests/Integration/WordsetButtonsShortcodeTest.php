<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class WordsetButtonsShortcodeTest extends LL_Tools_TestCase
{
    private const ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+yZ5kAAAAASUVORK5CYII=';

    /** @var array<string,true> Exact public worker counter identifiers touched by this test. */
    private array $publicWorkerAdmissionKeys = [];

    protected function tearDown(): void
    {
        if (function_exists('ll_tools_reset_wordset_buttons_navigation_manifests')) {
            ll_tools_reset_wordset_buttons_navigation_manifests();
        }
        if (function_exists('ll_tools_public_ajax_reset_counter')) {
            foreach (array_keys($this->publicWorkerAdmissionKeys) as $identifier) {
                ll_tools_public_ajax_reset_counter('ll_ws_btn_worker_', $identifier);
            }
        }
        $this->publicWorkerAdmissionKeys = [];
        if (function_exists('ll_tools_purge_wordset_buttons_shortcode_cache')) {
            ll_tools_purge_wordset_buttons_shortcode_cache();
        }
        parent::tearDown();
    }

    public function test_durable_published_counts_survive_expiry_and_quiz_edits_and_follow_membership_changes(): void
    {
        $term = wp_insert_term('Durable lesson totals', 'wordset');
        $id = (int) $term['term_id'];
        $first = $this->createPublishedLessonForWordset($id, 'First durable lesson');
        $second = $this->createPublishedLessonForWordset($id, 'Second durable lesson');
        wp_set_current_user(0);
        $this->warmCurrentWordsetButtonCounts();
        $snapshot = get_option('ll_tools_wordset_button_public_counts');
        $this->assertSame(2, $snapshot['counts'][$id]);
        $epoch = ll_tools_wordset_button_membership_epoch();
        wp_update_post(['ID' => $first, 'post_content' => 'Edited lesson text']);
        $this->assertSame($epoch, ll_tools_wordset_button_membership_epoch());

        delete_option(ll_tools_wordset_button_counts_state_key($snapshot['generation']));
        ll_tools_purge_wordset_buttons_shortcode_html_cache();
        ll_tools_bump_quiz_content_cache_epoch([$id], true, true);
        $learner = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($learner);
        $html = do_shortcode('[ll_wordset_buttons]');
        $this->assertStringContainsString('2 lessons', $html);
        $this->assertStringNotContainsString('data-ll-wordset-buttons-refresh', $html);
        $this->assertFalse(get_user_option('ll_tools_wordset_button_counts', $learner));
        $this->assertNotFalse(wp_next_scheduled('ll_tools_refresh_wordset_button_lesson_counts', [[$id], 0]));

        wp_set_current_user(0);
        wp_update_post(['ID' => $second, 'post_status' => 'draft']);
        $this->assertGreaterThan($epoch, ll_tools_wordset_button_membership_epoch());
        $this->assertStringNotContainsString('2 lessons', do_shortcode('[ll_wordset_buttons]'));
        $this->warmCurrentWordsetButtonCounts();
        $this->assertStringContainsString('1 lesson', do_shortcode('[ll_wordset_buttons]'));
        wp_update_post(['ID' => $second, 'post_status' => 'publish']);
        $this->warmCurrentWordsetButtonCounts();
        $this->assertStringContainsString('2 lessons', do_shortcode('[ll_wordset_buttons]'));
        update_post_meta($second, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, '1');
        $this->warmCurrentWordsetButtonCounts();
        $this->assertStringContainsString('1 lesson', do_shortcode('[ll_wordset_buttons]'));
        wp_delete_post($first, true);
        $this->warmCurrentWordsetButtonCounts();
        $this->assertSame('', do_shortcode('[ll_wordset_buttons]'));
    }

    public function test_publishing_a_lesson_keeps_confirmed_public_and_personal_totals_until_their_workers_finish(): void
    {
        $id = (int) wp_insert_term('Existing course', 'wordset')['term_id'];
        $other = (int) wp_insert_term('Growing course', 'wordset')['term_id'];
        $admin = self::factory()->user->create(['role' => 'administrator']);
        $this->createPublishedLessonForWordset($id, 'Public lesson');
        $private = $this->createPublishedLessonForWordset($id, 'Staff lesson');
        $category = (int) get_post_meta($private, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->createPublishedLessonForWordset($other, 'Original lesson');
        $shortcode = '[ll_wordset_buttons hide_empty="1"]';
        $ids = ll_tools_wordset_button_normalize_wordset_ids([$id, $other]);
        foreach ([0, $admin] as $viewer) {
            wp_set_current_user($viewer);
            $this->warmCurrentWordsetButtonCounts(true);
            $before[$viewer] = do_shortcode($shortcode);
            $this->assertSame($viewer ? 1 : 2, substr_count($before[$viewer], '>1 lesson<'));
            $this->assertSame($viewer ? 1 : 0, substr_count($before[$viewer], '>2 lessons<'));
        }

        $atts = ['class' => '', 'hide_empty' => '1'];
        $old_key = ll_tools_wordset_buttons_shortcode_cache_key($atts);
        $old = get_option('ll_tools_wordset_button_public_counts');
        // The editor provisions the category after the previous totals were saved.
        $next = $this->createOwnedLessonCategory($other, 'New lesson');
        $this->assertSame($other, ll_tools_get_category_wordset_owner_id($next));
        $this->assertSame($next, ll_tools_get_category_isolation_source_id($next));
        $this->assertSame($old['epoch'], ll_tools_wordset_button_membership_epoch());
        // The publisher inserts a published post, then writes its two identities.
        $added = $this->createLessonPostForWordsetCategory($other, $next, 'New publication');
        $this->assertNotSame($old_key, ll_tools_wordset_buttons_shortcode_cache_key($atts));
        $this->assertNotSame($old['generation'], ll_tools_wordset_button_counts_generation_key($ids, $this->quizMinWordCount(), 0));
        ll_tools_purge_wordset_buttons_shortcode_html_cache();
        $scans = did_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned');
        foreach ([$admin, 0] as $viewer) {
            wp_set_current_user($viewer);
            $html = do_shortcode($shortcode);
            $this->assertSame($before[$viewer], $html);
            $this->assertStringNotContainsString('data-ll-wordset-buttons-refresh', $html);
            $this->assertNotFalse(wp_next_scheduled('ll_tools_refresh_wordset_button_lesson_counts', [$ids, $viewer]));
        }
        $this->assertSame($scans, did_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned'));
        $this->assertFalse(get_transient(ll_tools_wordset_buttons_shortcode_cache_key($atts)));
        $this->assertSame($old, get_option('ll_tools_wordset_button_public_counts'));

        foreach ([0, $admin] as $viewer) {
            ll_tools_refresh_wordset_button_lesson_counts($ids, $viewer);
            wp_set_current_user($viewer);
            $this->assertSame($viewer ? 2 : 1, substr_count(do_shortcode($shortcode), '>2 lessons<'));
        }
        // A move can shrink an existing total. A subsequent addition must never revive it.
        update_post_meta($added, LL_TOOLS_VOCAB_LESSON_WORDSET_META, (string) $id);
        $this->createLessonPostForWordsetCategory($other, $next, 'Another publication');
        foreach ([0, $admin] as $viewer) {
            wp_set_current_user($viewer);
            $this->assertStringNotContainsString('>2 lessons<', do_shortcode($shortcode));
        }
    }

    public function test_initial_category_setup_cannot_exempt_later_changes_or_isolated_copies(): void
    {
        $id = (int) wp_insert_term('Original owner', 'wordset')['term_id'];
        $other = (int) wp_insert_term('Other owner', 'wordset')['term_id'];
        $epoch = ll_tools_wordset_button_membership_epoch();
        $first = ll_tools_create_or_get_wordset_category('First addition', $id);
        $second = ll_tools_create_or_get_wordset_category('Second addition', $id);
        $this->assertIsInt($first);
        $this->assertIsInt($second);
        update_term_meta($second, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'public');
        $this->assertSame($epoch, ll_tools_wordset_button_membership_epoch());
        ll_tools_set_category_wordset_owner($second, $other);
        $this->assertGreaterThan($epoch, ll_tools_wordset_button_membership_epoch());

        $epoch = ll_tools_wordset_button_membership_epoch();
        $copy = (int) wp_insert_term('Isolated copy', 'word-category')['term_id'];
        ll_tools_set_category_wordset_owner($copy, $other, $first);
        $this->assertGreaterThan($epoch, ll_tools_wordset_button_membership_epoch());

        $existing = $this->createPublishedLessonForWordset($id, 'Existing lesson');
        $category = (int) get_post_meta($existing, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        $this->warmCurrentWordsetButtonCounts();
        $epoch = ll_tools_wordset_button_membership_epoch();
        ll_tools_set_category_wordset_owner($category, $other);
        $this->assertGreaterThan($epoch, ll_tools_wordset_button_membership_epoch());
    }

    public function test_promoting_a_preview_preserves_the_previous_count_only_until_refreshed(): void
    {
        $id = (int) wp_insert_term('Preview course', 'wordset')['term_id'];
        $this->createPublishedLessonForWordset($id, 'First lesson');
        $category = $this->createOwnedLessonCategory($id, 'Preview');
        wp_set_current_user(0);
        $this->warmCurrentWordsetButtonCounts();
        $epoch = ll_tools_wordset_button_membership_epoch();
        $result = ll_tools_get_or_create_vocab_lesson_preview_page($category, $id);
        $this->assertIsArray($result);
        $preview = $result['post_id'];
        $this->assertTrue(ll_tools_vocab_lesson_is_preview_only($preview));
        $this->assertSame($epoch, ll_tools_wordset_button_membership_epoch());
        $this->assertStringContainsString('>1 lesson<', do_shortcode('[ll_wordset_buttons]'));
        delete_post_meta($preview, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META);
        $this->assertSame('publish', get_post_status($preview));
        $this->assertSame($category, (int) get_post_meta($preview, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true));
        $this->assertSame($id, (int) get_post_meta($preview, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true));
        $this->assertFalse(ll_tools_vocab_lesson_is_preview_only($preview));
        $this->assertSame($epoch, ll_tools_wordset_button_membership_epoch());
        $this->assertStringContainsString('>1 lesson<', do_shortcode('[ll_wordset_buttons]'));
        $this->warmCurrentWordsetButtonCounts();
        $this->assertStringContainsString('>2 lessons<', do_shortcode('[ll_wordset_buttons]'));
        update_post_meta($preview, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, '1');
        $this->assertGreaterThan($epoch, ll_tools_wordset_button_membership_epoch());
        $this->assertStringNotContainsString('>2 lessons<', do_shortcode('[ll_wordset_buttons]'));
    }

    public function test_open_homepage_reuses_a_completed_worker_snapshot_for_a_wider_scope(): void
    {
        $id = (int) wp_insert_term('Has lessons', 'wordset')['term_id'];
        wp_insert_term('Empty course', 'wordset');
        $this->createPublishedLessonForWordset($id, 'Visible lesson');
        wp_set_current_user(0);
        $atts = ['class' => '', 'hide_empty' => '1'];
        $this->assertStringContainsString('data-ll-wordset-buttons-refresh', do_shortcode('[ll_wordset_buttons hide_empty="1"]'));
        $this->warmCurrentWordsetButtonCounts(false);
        $snapshot = get_option('ll_tools_wordset_button_public_counts');
        $this->assertCount(2, $snapshot['counts']);
        $scans = did_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned');
        $payload = ll_tools_wordset_buttons_shortcode_refresh_payload($atts, 'll_wordset_buttons', false);
        $this->assertTrue($payload['complete']);
        $this->assertStringContainsString('>1 lesson<', $payload['html']);
        $this->assertStringNotContainsString('Empty course', $payload['html']);
        $this->assertSame($scans, did_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned'));
        $this->assertSame($snapshot, get_option('ll_tools_wordset_button_public_counts'));

        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $categories = get_terms(['taxonomy' => 'word-category', 'fields' => 'ids', 'hide_empty' => false]);
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['categories' => $categories]);
        wp_set_current_user($child);
        $payload = ll_tools_wordset_buttons_shortcode_refresh_payload($atts, 'll_wordset_buttons', false);
        $this->assertFalse($payload['complete'], 'A public recount does not establish a restricted child’s total.');
        $this->assertStringNotContainsString('>1 lesson<', $payload['html']);
    }

    public function test_new_wordset_preserves_authorized_badges_without_publishing_an_incomplete_total(): void
    {
        $id = (int) wp_insert_term('Known course', 'wordset')['term_id'];
        $admin = self::factory()->user->create(['role' => 'administrator']);
        $this->createPublishedLessonForWordset($id, 'Visible');
        $lesson = $this->createPublishedLessonForWordset($id, 'Restricted');
        $category = (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $new_id = (int) wp_insert_term('New course', 'wordset')['term_id'];
        $shortcode = '[ll_wordset_buttons hide_empty="1"]';
        foreach ([$admin, 0] as $viewer) {
            wp_set_current_user($viewer);
            $this->warmCurrentWordsetButtonCounts(true);
            do_shortcode($shortcode);
        }
        $snapshot = get_option('ll_tools_wordset_button_public_counts');
        $this->assertArrayNotHasKey($new_id, $snapshot['counts']);
        $next = $this->createLessonCategoryForWordset($new_id, 'New lesson', 0);
        ll_tools_set_category_wordset_owner($next, $new_id);
        for ($i = 1; $i <= $this->quizMinWordCount(); $i++) {
            $this->createWordWithAudio("New word $i", "New meaning $i", $next, $new_id, "new-$i.mp3");
        }
        $this->createLessonPostForWordsetCategory($new_id, $next, 'Just added');
        $this->assertSame($snapshot['epoch'], ll_tools_wordset_button_membership_epoch());
        $ids = ll_tools_wordset_button_normalize_wordset_ids([$id, $new_id]);
        foreach ([0, $admin] as $viewer) {
            wp_set_current_user($viewer);
            $html = do_shortcode($shortcode);
            $this->assertStringContainsString('data-ll-wordset-buttons-refresh', $html);
            $this->assertStringContainsString($viewer ? '>2 lessons<' : '>1 lesson<', $html);
            $this->assertStringNotContainsString('New course', $html);
            $this->assertNotFalse(wp_next_scheduled('ll_tools_refresh_wordset_button_lesson_counts', [$ids, $viewer]));
        }
        $this->assertSame($snapshot, get_option('ll_tools_wordset_button_public_counts'));
        wp_set_current_user(0);
        $this->warmCurrentWordsetButtonCounts(true);
        $html = do_shortcode($shortcode);
        $this->assertStringContainsString('New course', $html);
        $this->assertSame(2, substr_count($html, '>1 lesson<'));
        $this->assertStringNotContainsString('data-ll-wordset-buttons-refresh', $html);
        wp_set_current_user($admin);
        $html = do_shortcode($shortcode);
        $this->assertSame(1, substr_count($html, '>2 lessons<'));
        $this->assertSame(1, substr_count($html, 'data-ll-wordset-card-state="hydrating"'));
        $this->assertStringNotContainsString('>1 lesson<', $html);
        ll_tools_set_category_wordset_owner($next, $id);
        $this->assertGreaterThan($snapshot['epoch'], ll_tools_wordset_button_membership_epoch());
        $this->assertStringNotContainsString('>2 lessons<', do_shortcode($shortcode));
    }

    public function test_publication_during_snapshot_write_keeps_the_new_generation_queued(): void
    {
        wp_set_current_user(0);
        $id = (int) wp_insert_term('Publishing course', 'wordset')['term_id'];
        $this->createPublishedLessonForWordset($id, 'Earlier lesson');
        $draft = $this->createPublishedLessonForWordset($id, 'Incoming lesson');
        wp_update_post(['ID' => $draft, 'post_status' => 'draft']);
        $this->warmCurrentWordsetButtonCounts();
        ll_tools_bump_wordset_buttons_shortcode_generation_epoch();
        $publish = static function () use ($draft): void {
            wp_update_post(['ID' => $draft, 'post_status' => 'publish']);
        };
        add_action('update_option_ll_tools_wordset_button_public_counts', $publish);
        try {
            $result = ll_tools_public_aggregate_worker_process_event('ll_tools_refresh_wordset_button_lesson_counts', [[$id], 0]);
        } finally {
            remove_action('update_option_ll_tools_wordset_button_public_counts', $publish);
        }
        $this->assertFalse($result['complete']);
        $this->assertNotFalse(wp_next_scheduled('ll_tools_refresh_wordset_button_lesson_counts', [[$id], 0]));
        $this->assertStringContainsString('>1 lesson<', do_shortcode('[ll_wordset_buttons]'));
        $this->warmCurrentWordsetButtonCounts();
        $this->assertStringContainsString('>2 lessons<', do_shortcode('[ll_wordset_buttons]'));
        $this->assertFalse(wp_next_scheduled('ll_tools_refresh_wordset_button_lesson_counts', [[$id], 0]));
    }

    public function test_shortcode_renders_viewable_wordsets_with_published_lesson_counts_only(): void
    {
        $public_term = wp_insert_term('Buttons Public Wordset', 'wordset');
        $private_term = wp_insert_term('Buttons Private Wordset', 'wordset');
        $empty_term = wp_insert_term('Buttons Empty Wordset', 'wordset');
        $draft_only_term = wp_insert_term('Buttons Draft Only Wordset', 'wordset');

        $this->assertIsArray($public_term);
        $this->assertIsArray($private_term);
        $this->assertIsArray($empty_term);
        $this->assertIsArray($draft_only_term);
        $this->assertFalse(is_wp_error($public_term));
        $this->assertFalse(is_wp_error($private_term));
        $this->assertFalse(is_wp_error($empty_term));
        $this->assertFalse(is_wp_error($draft_only_term));

        $public_term_id = (int) ($public_term['term_id'] ?? 0);
        $private_term_id = (int) ($private_term['term_id'] ?? 0);
        $empty_term_id = (int) ($empty_term['term_id'] ?? 0);
        $draft_only_term_id = (int) ($draft_only_term['term_id'] ?? 0);
        update_term_meta($private_term_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');

        $this->createPublishedLessonForWordset($public_term_id, 'Public Buttons Lesson A');
        $this->createPublishedLessonForWordset($public_term_id, 'Public Buttons Lesson B');
        $this->createUnquizzablePublishedLessonForWordset($public_term_id, 'Public Buttons Unquizzable Lesson');
        $this->createPreviewOnlyLessonForWordset($public_term_id, 'Public Buttons Preview Lesson');
        $this->createPublishedLessonForWordset($private_term_id, 'Private Buttons Lesson');
        $this->createPreviewOnlyLessonForWordset($draft_only_term_id, 'Draft Only Buttons Preview Lesson');
        $this->createUnquizzablePublishedLessonForWordset($draft_only_term_id, 'Draft Only Buttons Unquizzable Lesson');

        $public_wordset = get_term($public_term_id, 'wordset');
        $private_wordset = get_term($private_term_id, 'wordset');
        $empty_wordset = get_term($empty_term_id, 'wordset');
        $draft_only_wordset = get_term($draft_only_term_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $public_wordset);
        $this->assertInstanceOf(WP_Term::class, $private_wordset);
        $this->assertInstanceOf(WP_Term::class, $empty_wordset);
        $this->assertInstanceOf(WP_Term::class, $draft_only_wordset);

        $lesson_counts = ll_tools_get_wordset_button_lesson_counts([$public_term_id, $draft_only_term_id, $empty_term_id]);
        $this->assertSame(2, (int) ($lesson_counts[$public_term_id] ?? 0));
        $this->assertSame(0, (int) ($lesson_counts[$draft_only_term_id] ?? 0));
        $this->assertSame(0, (int) ($lesson_counts[$empty_term_id] ?? 0));

        $this->warmCurrentWordsetButtonCounts();
        $html = do_shortcode('[ll_wordset_buttons]');

        $this->assertStringContainsString('ll-wordset-buttons-shortcode', $html);
        $this->assertStringContainsString('ll-study-btn', $html);
        $this->assertStringContainsString('ll-wordset-buttons-shortcode__count', $html);
        $this->assertStringContainsString($public_wordset->name, $html);
        $this->assertStringContainsString('2 lessons', $html);
        $this->assertStringContainsString(
            esc_url(ll_tools_get_wordset_page_view_url($public_wordset)),
            $html
        );
        $this->assertStringNotContainsString($private_wordset->name, $html);
        $this->assertStringNotContainsString($empty_wordset->name, $html);
        $this->assertStringNotContainsString($draft_only_wordset->name, $html);

        $this->assertTrue(wp_style_is('ll-wordset-pages-css', 'enqueued'));
        $this->assertTrue(wp_style_is('ll-tools-style', 'enqueued'));
    }

    public function test_private_category_grant_and_revocation_change_the_saved_total_in_a_public_wordset(): void
    {
        $term = wp_insert_term('Public set with a private lesson', 'wordset');
        $id = (int) $term['term_id'];
        $this->createPublishedLessonForWordset($id, 'Public lesson');
        $lesson = $this->createPublishedLessonForWordset($id, 'Restricted lesson');
        $category = (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        $learner = self::factory()->user->create(['role' => 'subscriber']);
        update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        update_term_meta($category, LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY, [$learner]);
        wp_set_current_user(0);
        $this->warmCurrentWordsetButtonCounts();
        $this->assertStringContainsString('1 lesson', do_shortcode('[ll_wordset_buttons]'));
        wp_set_current_user($learner);
        $this->assertFalse(ll_tools_wordset_button_can_share_public_counts([get_term($id)]));
        $this->warmCurrentWordsetButtonCounts();
        $this->assertStringContainsString('2 lessons', do_shortcode('[ll_wordset_buttons]'));
        delete_term_meta($category, LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY);
        $this->assertStringNotContainsString('2 lessons', do_shortcode('[ll_wordset_buttons]'));
        wp_set_current_user(0);
        $this->warmCurrentWordsetButtonCounts();
        wp_set_current_user($learner);
        $html = do_shortcode('[ll_wordset_buttons]');
        $this->assertStringContainsString('1 lesson', $html);
        $this->assertStringNotContainsString('data-ll-wordset-buttons-refresh', $html);
    }

    public function test_shortcode_orders_wordsets_from_most_lessons_to_fewest(): void
    {
        $small_term = wp_insert_term('Buttons Small Wordset', 'wordset');
        $large_term = wp_insert_term('Buttons Large Wordset', 'wordset');
        $medium_term = wp_insert_term('Buttons Medium Wordset', 'wordset');

        $this->assertIsArray($small_term);
        $this->assertIsArray($large_term);
        $this->assertIsArray($medium_term);
        $this->assertFalse(is_wp_error($small_term));
        $this->assertFalse(is_wp_error($large_term));
        $this->assertFalse(is_wp_error($medium_term));

        $small_term_id = (int) ($small_term['term_id'] ?? 0);
        $large_term_id = (int) ($large_term['term_id'] ?? 0);
        $medium_term_id = (int) ($medium_term['term_id'] ?? 0);

        for ($index = 1; $index <= 4; $index++) {
            $this->createPublishedLessonForWordset($large_term_id, 'Buttons Large Lesson ' . $index);
        }
        for ($index = 1; $index <= 2; $index++) {
            $this->createPublishedLessonForWordset($medium_term_id, 'Buttons Medium Lesson ' . $index);
        }
        $this->createPublishedLessonForWordset($small_term_id, 'Buttons Small Lesson 1');

        $small_wordset = get_term($small_term_id, 'wordset');
        $large_wordset = get_term($large_term_id, 'wordset');
        $medium_wordset = get_term($medium_term_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $small_wordset);
        $this->assertInstanceOf(WP_Term::class, $large_wordset);
        $this->assertInstanceOf(WP_Term::class, $medium_wordset);

        $this->warmCurrentWordsetButtonCounts();
        $html = do_shortcode('[ll_wordset_buttons]');

        $large_pos = strpos($html, $large_wordset->name);
        $medium_pos = strpos($html, $medium_wordset->name);
        $small_pos = strpos($html, $small_wordset->name);

        $this->assertIsInt($large_pos);
        $this->assertIsInt($medium_pos);
        $this->assertIsInt($small_pos);
        $this->assertTrue($large_pos < $medium_pos);
        $this->assertTrue($medium_pos < $small_pos);
        $this->assertStringContainsString('4 lessons', $html);
        $this->assertStringContainsString('2 lessons', $html);
        $this->assertStringContainsString('1 lesson', $html);
    }

    public function test_shortcode_renders_configured_wordset_images(): void
    {
        $image_term = wp_insert_term('Buttons Image Wordset', 'wordset');
        $plain_term = wp_insert_term('Buttons Plain Wordset', 'wordset');

        $this->assertIsArray($image_term);
        $this->assertIsArray($plain_term);
        $this->assertFalse(is_wp_error($image_term));
        $this->assertFalse(is_wp_error($plain_term));

        $image_term_id = (int) ($image_term['term_id'] ?? 0);
        $plain_term_id = (int) ($plain_term['term_id'] ?? 0);
        $this->createPublishedLessonForWordset($image_term_id, 'Buttons Image Lesson');
        $this->createPublishedLessonForWordset($plain_term_id, 'Buttons Plain Lesson');

        $attachment_id = $this->createImageAttachment('wordset-button-image.png');
        update_term_meta($image_term_id, LL_TOOLS_WORDSET_BUTTON_IMAGE_ATTACHMENT_ID_META_KEY, $attachment_id);

        $this->warmCurrentWordsetButtonCounts();
        $html = do_shortcode('[ll_wordset_buttons]');
        $preview = ll_tools_get_wordset_button_image_preview_data($image_term_id, 'large', true);
        $preview_url = trim((string) ($preview['url'] ?? ''));

        $this->assertStringContainsString('Buttons Image Wordset', $html);
        $this->assertStringContainsString('Buttons Plain Wordset', $html);
        $this->assertStringContainsString('ll-wordset-buttons-shortcode__button--has-image', $html);
        $this->assertStringContainsString('ll-wordset-buttons-shortcode__image', $html);
        $this->assertSame(1, substr_count($html, 'll-wordset-buttons-shortcode__media'));
        $this->assertNotSame('', $preview_url);
        $this->assertStringContainsString('src="' . esc_url($preview_url) . '"', $html);
        $this->assertStringContainsString('alt="" loading="lazy" decoding="async"', $html);
        $this->assertSame(2, substr_count($html, 'data-ll-wordset-id="' . $image_term_id . '"'));
        $this->assertSame(2, substr_count($html, 'data-ll-wordset-id="' . $plain_term_id . '"'));
        $this->assertSame(2, substr_count($html, 'data-ll-wordset-card-state="ready"'));
        $this->assertStringNotContainsString('data-ll-wordset-card-state="hydrating"', $html);
    }

    public function test_shortcode_returns_anonymous_cached_html_when_available(): void
    {
        wp_set_current_user(0);
        $cache_key = ll_tools_wordset_buttons_shortcode_cache_key([
            'class' => '',
            'hide_empty' => '0',
        ], 'll_wordset_buttons');
        $cached_html = '<div class="ll-wordset-buttons-shortcode"><a class="ll-wordset-buttons-shortcode__button">Cached wordsets</a></div>';
        ll_tools_wordset_buttons_shortcode_cache_set($cache_key, $cached_html);
        $stale_key = ll_tools_wordset_buttons_shortcode_stale_key([
            'class' => '',
            'hide_empty' => '0',
        ], 'll_wordset_buttons');
        $stable_payload = [
            'schema' => 1,
            'stored_at' => time() - 10,
            'html' => $cached_html,
        ];
        set_transient($stale_key, $stable_payload, HOUR_IN_SECONDS);

        $this->assertSame($cached_html, do_shortcode('[ll_wordset_buttons]'));
        $this->assertSame($stable_payload, get_transient($stale_key), 'A warm exact hit must not rewrite a still-valid LKG transient.');

        delete_transient($stale_key);
        $this->assertSame($cached_html, do_shortcode('[ll_wordset_buttons]'));
        $this->assertSame($cached_html, ll_tools_wordset_buttons_shortcode_stale_get($stale_key));

        ll_tools_purge_wordset_buttons_shortcode_cache();
        $this->assertFalse(get_transient($cache_key));
    }

    public function test_anonymous_epoch_rebuild_resumes_without_rescanning_completed_pairs(): void
    {
        wp_set_current_user(0);
        $first_term = wp_insert_term('Buttons Epoch First Wordset', 'wordset');
        $second_term = wp_insert_term('Buttons Epoch Second Wordset', 'wordset');
        $this->assertIsArray($first_term);
        $this->assertIsArray($second_term);
        $this->assertFalse(is_wp_error($first_term));
        $this->assertFalse(is_wp_error($second_term));

        $first_wordset_id = (int) ($first_term['term_id'] ?? 0);
        $second_wordset_id = (int) ($second_term['term_id'] ?? 0);
        for ($index = 1; $index <= 2; $index++) {
            $this->createPublishedLessonForWordset($first_wordset_id, 'Buttons Epoch First Lesson ' . $index);
            $this->createPublishedLessonForWordset($second_wordset_id, 'Buttons Epoch Second Lesson ' . $index);
        }

        $atts = ['class' => '', 'hide_empty' => '0'];
        $this->warmCurrentWordsetButtonCounts();
        $initial_html = do_shortcode('[ll_wordset_buttons]');
        $this->assertStringContainsString('Buttons Epoch First Wordset', $initial_html);
        $this->assertStringContainsString('Buttons Epoch Second Wordset', $initial_html);
        $this->assertStringContainsString('2 lessons', $initial_html);

        $initial_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $initial_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertSame($initial_html, ll_tools_wordset_buttons_shortcode_stale_get($initial_stale_key));

        $scanned_pairs = [];
        $capture_pair = static function (int $wordset_id, int $category_id) use (&$scanned_pairs): void {
            $scanned_pairs[] = $wordset_id . ':' . $category_id;
        };
        $batch_size = static function (): int {
            return 2;
        };
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10, 2);
        add_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $batch_size);
        try {
            // A generation refresh whose category versions have already been recorded.
            ll_tools_bump_quiz_content_cache_epoch([$first_wordset_id, $second_wordset_id], true, true);
            $next_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
            $this->assertNotSame($initial_exact_key, $next_exact_key);
            $this->assertSame($initial_stale_key, ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons'));

            $first_rebuild_html = do_shortcode('[ll_wordset_buttons]');
            $this->assertStringContainsString('Buttons Epoch First Wordset', $first_rebuild_html);
            $this->assertStringContainsString('Buttons Epoch Second Wordset', $first_rebuild_html);
            $this->assertSame($initial_html, $first_rebuild_html);
            $this->assertSame(2, substr_count($first_rebuild_html, 'data-ll-wordset-card-state="ready"'));
            $this->assertStringNotContainsString('data-ll-wordset-buttons-refresh', $first_rebuild_html);
            $this->assertNotFalse(wp_next_scheduled('ll_tools_refresh_wordset_button_lesson_counts', [[$first_wordset_id, $second_wordset_id], 0]));
            $this->assertFalse(get_transient($next_exact_key), 'Partial pair counts must never publish the current HTML generation.');

            $counts_complete = false;
            $retry_after_ms = 0;
            for ($attempt = 0; $attempt < 20 && !$counts_complete; $attempt++) {
                ll_tools_refresh_wordset_button_lesson_counts(
                    [$first_wordset_id, $second_wordset_id],
                    0
                );
                ll_tools_get_wordset_button_lesson_counts_bounded(
                    [$first_wordset_id, $second_wordset_id],
                    $counts_complete,
                    $retry_after_ms,
                    false
                );
            }
            $this->assertTrue($counts_complete);
            $completed_html = do_shortcode('[ll_wordset_buttons]');
            $cached_html = do_shortcode('[ll_wordset_buttons]');
        } finally {
            remove_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $batch_size);
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10);
        }

        $this->assertSame($initial_html, $completed_html);
        $this->assertSame($completed_html, $cached_html);
        $this->assertSame([], $scanned_pairs, 'Unchanged category versions must reuse their exact eligibility across a scoped count-generation rebuild.');
        $this->assertIsString(get_transient($next_exact_key));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_incomplete_anonymous_response_is_explicitly_not_cacheable(): void
    {
        wp_set_current_user(0);
        $this->assertFalse(defined('DONOTCACHEPAGE'));

        $html = ll_tools_wordset_buttons_shortcode_refresh_html(
            ['class' => 'isolated-cold-shell', 'hide_empty' => '0'],
            'll_wordset_buttons',
            ll_tools_wordset_buttons_shortcode_loading_html(['class' => 'isolated-cold-shell'])
        );

        $this->assertTrue(defined('DONOTCACHEPAGE'));
        $this->assertTrue(DONOTCACHEPAGE);
        $this->assertStringContainsString('data-ll-wordset-buttons-refresh', $html);
        $this->assertStringContainsString('data-status-token="', $html);
        $this->assertSame(
            'no-cache, no-store, must-revalidate, max-age=0, private',
            ll_tools_wordset_buttons_shortcode_incomplete_cache_control()
        );
    }

    public function test_cold_anonymous_rebuild_uses_fixed_skeleton_while_public_status_advances_to_completion(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Cold Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $wordset = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset);
        for ($index = 1; $index <= 3; $index++) {
            $this->createPublishedLessonForWordset($wordset_id, 'Buttons Cold Lesson ' . $index);
        }

        $atts = ['class' => 'homepage-wordsets', 'hide_empty' => '0'];
        $exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertFalse(get_transient($exact_key));
        $this->assertSame('', ll_tools_wordset_buttons_shortcode_stale_get($stale_key));
        $this->assertNull(ll_tools_wordset_buttons_navigation_manifest_get($atts, 'll_wordset_buttons'));

        $scanned_pairs = [];
        $capture_pair = static function (int $scanned_wordset_id, int $category_id) use (&$scanned_pairs): void {
            $scanned_pairs[] = $scanned_wordset_id . ':' . $category_id;
        };
        $batch_size = static function (): int {
            return 1;
        };
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10, 2);
        add_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $batch_size);

        $wordset_ids = [$wordset_id];
        $generation = ll_tools_wordset_button_counts_generation_key(
            $wordset_ids,
            ll_tools_wordset_button_quiz_min_word_count()
        );
        $state_key = ll_tools_wordset_button_counts_state_key($generation);
        $lock_key = ll_tools_wordset_button_count_lock_option($state_key);
        $lock_additions = 0;
        $capture_lock_addition = static function () use (&$lock_additions): void {
            $lock_additions++;
        };
        add_action('add_option_' . $lock_key, $capture_lock_addition);
        try {
            $first_html = do_shortcode('[ll_wordset_buttons class="homepage-wordsets"]');
            $this->assertFalse(get_transient($exact_key));
            $this->assertSame([], $scanned_pairs, 'The initial shortcode render must not scan an eligibility pair.');
            $this->assertSame(0, $lock_additions, 'The initial shortcode render must not acquire the count-builder lock.');

            $this->assertStringContainsString('ll-wordset-buttons-shortcode--loading', $first_html);
            $this->assertStringContainsString('homepage-wordsets', $first_html);
            $this->assertStringContainsString('data-ll-wordset-buttons-refresh', $first_html);
            $this->assertStringContainsString('data-ajax-action="ll_tools_wordset_buttons_status"', $first_html);
            $this->assertStringContainsString('data-status-token="', $first_html);
            $this->assertStringNotContainsString('data-shortcode-tag=', $first_html);
            $this->assertStringNotContainsString('data-shortcode-class=', $first_html);
            $this->assertStringNotContainsString('data-hide-empty=', $first_html);
            $this->assertStringNotContainsString('data-nonce=', $first_html);
            $this->assertStringNotContainsString('data-ll-wordset-buttons-navigation', $first_html);
            $this->assertStringNotContainsString('Buttons Cold Wordset', $first_html);
            $this->assertStringNotContainsString(esc_url(ll_tools_get_wordset_page_view_url($wordset)), $first_html);
            $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__button', $first_html);
            $this->assertSame(3, substr_count($first_html, 'll-wordset-buttons-shortcode__loading-card'));
            $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__count', $first_html);
            $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__media', $first_html);
            $this->assertTrue(wp_script_is('ll-tools-wordset-buttons-refresh', 'enqueued'));

            $this->assertSame(1, preg_match('/data-status-token="([^"]+)"/', $first_html, $token_match));
            $token = html_entity_decode((string) ($token_match[1] ?? ''), ENT_QUOTES, 'UTF-8');
            $token_error = '';
            $scope = ll_tools_wordset_buttons_shortcode_verify_status_token($token, $token_error);
            $this->assertSame('', $token_error);
            $this->assertSame([
                'tag' => 'll_wordset_buttons',
                'atts' => ['class' => 'homepage-wordsets', 'hide_empty' => '0'],
            ], $scope);

            ll_tools_schedule_wordset_button_count_refresh($wordset_ids, false);
            $this->assertFalse(wp_next_scheduled(
                'll_tools_refresh_wordset_button_lesson_counts',
                [$wordset_ids, 0]
            ));

            $status_ip = '192.0.2.10';
            $peer_status_ip = '192.0.2.11';
            ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($status_ip);
            ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($peer_status_ip);
            ll_tools_wordset_buttons_shortcode_reset_public_worker_admission($atts, 'll_wordset_buttons');
            $state_before_status = get_option($state_key, null);
            $status_response = $this->runWordsetButtonsStatusAjax([
                'token' => $token,
                'tag' => 'hostile_tag',
                'class' => 'hostile-class',
                'hide_empty' => '1',
            ], $status_ip);
            $this->assertTrue((bool) ($status_response['success'] ?? false));
            $status_payload = (array) ($status_response['data'] ?? []);
            $this->assertFalse($status_payload['complete']);
            $this->assertCount(1, $scanned_pairs, 'The signed public status request must advance one bounded pair.');
            $this->assertNotSame($state_before_status, get_option($state_key, null));
            $this->assertSame(1, $lock_additions);
            $this->assertStringContainsString('homepage-wordsets', (string) $status_payload['html']);
            $this->assertStringNotContainsString('Buttons Cold Wordset', (string) $status_payload['html']);
            $this->assertStringNotContainsString('data-ll-wordset-buttons-navigation', (string) $status_payload['html']);
            $this->assertSame(
                3,
                substr_count((string) $status_payload['html'], 'll-wordset-buttons-shortcode__loading-card')
            );
            $this->assertStringNotContainsString('hostile-class', (string) $status_payload['html']);
            $this->assertStringNotContainsString(
                'data-ll-wordset-buttons-refresh',
                (string) $status_payload['html']
            );
            $first_schedule = wp_next_scheduled(
                'll_tools_refresh_wordset_button_lesson_counts',
                [$wordset_ids, 0]
            );
            $this->assertNotFalse($first_schedule);
            $this->assertSame(1, $this->countScheduledWordsetButtonRefreshes($wordset_ids, 0));

            $state_after_admitted_status = get_option($state_key, null);
            $second_status_response = $this->runWordsetButtonsStatusAjax(['token' => $token], $peer_status_ip);
            $this->assertTrue((bool) ($second_status_response['success'] ?? false));
            $second_status_payload = (array) ($second_status_response['data'] ?? []);
            $this->assertFalse((bool) ($second_status_payload['complete'] ?? true));
            $this->assertSame($first_schedule, wp_next_scheduled(
                'll_tools_refresh_wordset_button_lesson_counts',
                [$wordset_ids, 0]
            ));
            $this->assertSame(1, $this->countScheduledWordsetButtonRefreshes($wordset_ids, 0));
            $this->assertSame($state_after_admitted_status, get_option($state_key, null));
            $this->assertCount(1, $scanned_pairs, 'Worker admission must be global across client IPs.');
            $this->assertSame(1, $lock_additions);
            $this->assertGreaterThanOrEqual(1000, (int) ($second_status_payload['retryAfterMs'] ?? 0));

            for ($attempt = 0; $attempt < 10 && empty($status_payload['complete']); $attempt++) {
                // Advance fixed worker windows deterministically without invoking
                // cron: every admitted batch still runs through signed status.
                ll_tools_wordset_buttons_shortcode_reset_public_worker_admission($atts, 'll_wordset_buttons');
                $status_response = $this->runWordsetButtonsStatusAjax(['token' => $token], $status_ip);
                $this->assertTrue((bool) ($status_response['success'] ?? false));
                $status_payload = (array) ($status_response['data'] ?? []);
            }
        } finally {
            if (isset($status_ip)) {
                ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($status_ip);
            }
            if (isset($peer_status_ip)) {
                ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($peer_status_ip);
            }
            if (isset($atts)) {
                ll_tools_wordset_buttons_shortcode_reset_public_worker_admission($atts, 'll_wordset_buttons');
            }
            if (isset($lock_key, $capture_lock_addition)) {
                remove_action('add_option_' . $lock_key, $capture_lock_addition);
            }
            remove_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $batch_size);
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10);
            ll_tools_schedule_wordset_button_count_refresh([$wordset_id], false);
        }

        $this->assertFalse(has_action(
            'wp_ajax_nopriv_ll_tools_wordset_buttons_refresh',
            'll_tools_wordset_buttons_shortcode_refresh_ajax'
        ));
        $this->assertNotFalse(has_action(
            'wp_ajax_nopriv_ll_tools_wordset_buttons_status',
            'll_tools_wordset_buttons_shortcode_status_ajax'
        ));
        $this->assertTrue((bool) ($status_payload['complete'] ?? false));
        $this->assertStringContainsString('Buttons Cold Wordset', (string) ($status_payload['html'] ?? ''));
        $this->assertStringContainsString('3 lessons', (string) ($status_payload['html'] ?? ''));
        $this->assertCount(3, $scanned_pairs);
        $this->assertCount(3, array_unique($scanned_pairs));
        $this->assertIsString(get_transient($exact_key));
        $manifest = ll_tools_wordset_buttons_navigation_manifest_get($atts, 'll_wordset_buttons');
        $this->assertIsArray($manifest);
        $this->assertSame([
            ['term_id' => $wordset_id, 'lesson_count' => 3],
        ], $manifest['entries'] ?? []);
    }

    public function test_public_status_tokens_are_tamper_evident_context_bound_and_rate_limited(): void
    {
        wp_set_current_user(0);
        $atts = ['class' => 'homepage-wordsets extra-class', 'hide_empty' => '1'];
        $token = ll_tools_wordset_buttons_shortcode_create_status_token($atts, 'll_wordset_buttons');
        $this->assertNotSame('', $token);

        $error = '';
        $this->assertSame([
            'tag' => 'll_wordset_buttons',
            'atts' => ['class' => 'homepage-wordsets extra-class', 'hide_empty' => '1'],
        ], ll_tools_wordset_buttons_shortcode_verify_status_token($token, $error));
        $this->assertSame('', $error);

        $rejected_scan_count = 0;
        $capture_rejected_scan = static function () use (&$rejected_scan_count): void {
            $rejected_scan_count++;
        };
        $cron_before_rejections = _get_cron_array();
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_rejected_scan);

        $tampered = substr($token, 0, -1) . (substr($token, -1) === 'A' ? 'B' : 'A');
        $this->assertNull(ll_tools_wordset_buttons_shortcode_verify_status_token($tampered, $error));
        $this->assertSame('invalid_status_token', $error);
        $tampered_response = $this->runWordsetButtonsStatusAjax(
            ['token' => $tampered],
            '192.0.2.20'
        );
        $this->assertFalse((bool) ($tampered_response['success'] ?? true));
        $this->assertSame(
            'invalid_status_token',
            (string) ($tampered_response['data']['code'] ?? '')
        );
        $this->assertSame(403, ll_tools_wordset_buttons_shortcode_status_error_http_code('invalid_status_token'));
        $this->assertArrayNotHasKey('statusToken', $tampered_response['data']);
        ll_tools_wordset_buttons_shortcode_reset_public_status_throttle('192.0.2.20');

        ll_tools_bump_wordset_buttons_shortcode_generation_epoch();
        $this->assertNull(ll_tools_wordset_buttons_shortcode_verify_status_token($token, $error));
        $this->assertSame('stale_status_token', $error);
        $stale_response = $this->runWordsetButtonsStatusAjax([
            'token' => $token,
            'tag' => 'hostile_tag',
            'class' => 'hostile-class',
            'hide_empty' => '0',
        ], '192.0.2.21');
        $this->assertFalse((bool) ($stale_response['success'] ?? true));
        $this->assertSame('stale_status_token', (string) ($stale_response['data']['code'] ?? ''));
        $this->assertSame(409, ll_tools_wordset_buttons_shortcode_status_error_http_code('stale_status_token'));
        $replacement_token = (string) ($stale_response['data']['statusToken'] ?? '');
        $this->assertNotSame('', $replacement_token);
        $this->assertNotSame($token, $replacement_token);
        $this->assertSame([
            'tag' => 'll_wordset_buttons',
            'atts' => $atts,
        ], ll_tools_wordset_buttons_shortcode_verify_status_token($replacement_token, $error));
        $this->assertSame('', $error);
        ll_tools_wordset_buttons_shortcode_reset_public_status_throttle('192.0.2.21');

        $scope = ll_tools_wordset_buttons_shortcode_public_scope($atts, 'll_wordset_buttons');
        $expired_payload = [
            'schema' => 1,
            'expires_at' => time() - 1,
            'tag' => $scope['tag'],
            'atts' => $scope['atts'],
            'context' => ll_tools_wordset_buttons_shortcode_cache_key($scope['atts'], $scope['tag']),
        ];
        $encoded = ll_tools_wordset_buttons_shortcode_base64url_encode((string) wp_json_encode($expired_payload));
        $expired_token = $encoded . '.' . ll_tools_wordset_buttons_shortcode_base64url_encode(
            hash_hmac('sha256', $encoded, wp_salt('nonce'), true)
        );
        $this->assertNull(ll_tools_wordset_buttons_shortcode_verify_status_token($expired_token, $error));
        $this->assertSame('expired_status_token', $error);
        $expired_response = $this->runWordsetButtonsStatusAjax(
            ['token' => $expired_token],
            '192.0.2.22'
        );
        $this->assertFalse((bool) ($expired_response['success'] ?? true));
        $this->assertSame(
            'expired_status_token',
            (string) ($expired_response['data']['code'] ?? '')
        );
        $this->assertSame(410, ll_tools_wordset_buttons_shortcode_status_error_http_code('expired_status_token'));
        $this->assertArrayNotHasKey('statusToken', $expired_response['data']);
        ll_tools_wordset_buttons_shortcode_reset_public_status_throttle('192.0.2.22');
        remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_rejected_scan);
        $this->assertSame(0, $rejected_scan_count);
        $this->assertSame($cron_before_rejections, _get_cron_array());

        $identifier = '192.0.2.23';
        $one_request = static function (): int {
            return 1;
        };
        $fresh_token = ll_tools_wordset_buttons_shortcode_create_status_token($atts, 'll_wordset_buttons');
        $fresh_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        set_transient(
            $fresh_exact_key,
            '<div class="ll-wordset-buttons-shortcode"><a class="ll-wordset-buttons-shortcode__button">Ready</a></div>',
            MINUTE_IN_SECONDS
        );
        add_filter('ll_tools_wordset_buttons_shortcode_public_status_limit', $one_request);
        try {
            ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($identifier);
            $allowed_response = $this->runWordsetButtonsStatusAjax(['token' => $fresh_token], $identifier);
            $this->assertTrue((bool) ($allowed_response['success'] ?? false));

            $limited_response = $this->runWordsetButtonsStatusAjax(['token' => $fresh_token], $identifier);
            $this->assertFalse((bool) ($limited_response['success'] ?? true));
            $this->assertSame('rate_limited', (string) ($limited_response['data']['code'] ?? ''));
            $this->assertGreaterThan(0, (int) ($limited_response['data']['retryAfterMs'] ?? 0));
        } finally {
            ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($identifier);
            remove_filter('ll_tools_wordset_buttons_shortcode_public_status_limit', $one_request);
        }
    }

    public function test_signed_malformed_status_scopes_cannot_renew(): void
    {
        wp_set_current_user(0);
        $token = ll_tools_wordset_buttons_shortcode_create_status_token(
            ['class' => 'normalized-class', 'hide_empty' => '1'],
            'll_wordset_buttons'
        );
        [$encoded] = explode('.', $token, 2);
        $valid_payload = json_decode(ll_tools_wordset_buttons_shortcode_base64url_decode($encoded), true);
        $this->assertIsArray($valid_payload);
        ll_tools_bump_wordset_buttons_shortcode_generation_epoch();

        $malformed_payloads = [];
        $payload = $valid_payload;
        $payload['atts']['class'] = ['invalid-type'];
        $malformed_payloads[] = $payload;
        $payload = $valid_payload;
        $payload['atts']['class'] = ' normalized-class ';
        $malformed_payloads[] = $payload;
        $payload = $valid_payload;
        $payload['tag'] = 'unknown_shortcode';
        $malformed_payloads[] = $payload;
        $payload = $valid_payload;
        $payload['context'] = 'invalid-context';
        $malformed_payloads[] = $payload;

        foreach ($malformed_payloads as $index => $payload) {
            $encoded = ll_tools_wordset_buttons_shortcode_base64url_encode((string) wp_json_encode($payload));
            $malformed_token = $encoded . '.' . ll_tools_wordset_buttons_shortcode_base64url_encode(
                hash_hmac('sha256', $encoded, wp_salt('nonce'), true)
            );
            $error = '';
            $context = 'untrusted';
            $renewable_scope = ['untrusted'];
            $this->assertNull(ll_tools_wordset_buttons_shortcode_verify_status_token(
                $malformed_token,
                $error,
                $context,
                $renewable_scope
            ));
            $this->assertSame('invalid_status_token', $error);
            $this->assertNull($context);
            $this->assertNull($renewable_scope);
            $address = '192.0.2.' . (30 + $index);
            try {
                $response = $this->runWordsetButtonsStatusAjax(['token' => $malformed_token], $address);
                $this->assertFalse($response['success']);
                $this->assertSame('invalid_status_token', $response['data']['code']);
                $this->assertArrayNotHasKey('statusToken', $response['data']);
            } finally {
                ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($address);
            }
        }
    }

    public function test_cold_navigation_shell_uses_the_current_wordset_visibility_scope(): void
    {
        $public_term = wp_insert_term('Buttons Navigation Public Wordset', 'wordset');
        $private_term = wp_insert_term('Buttons Navigation Private Wordset', 'wordset');
        $this->assertIsArray($public_term);
        $this->assertIsArray($private_term);
        $this->assertFalse(is_wp_error($public_term));
        $this->assertFalse(is_wp_error($private_term));

        $public_wordset_id = (int) ($public_term['term_id'] ?? 0);
        $private_wordset_id = (int) ($private_term['term_id'] ?? 0);
        $this->createPublishedLessonForWordset($public_wordset_id, 'Buttons Navigation Public Lesson');
        $this->createPublishedLessonForWordset($private_wordset_id, 'Buttons Navigation Private Lesson');

        $public_wordset = get_term($public_wordset_id, 'wordset');
        $private_wordset = get_term($private_wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $public_wordset);
        $this->assertInstanceOf(WP_Term::class, $private_wordset);

        wp_set_current_user(0);
        $this->warmCurrentWordsetButtonCounts();
        $seed_html = do_shortcode('[ll_wordset_buttons]');
        $this->assertStringContainsString('Buttons Navigation Public Wordset', $seed_html);
        $this->assertStringContainsString('Buttons Navigation Private Wordset', $seed_html);
        $seed_manifest = ll_tools_wordset_buttons_navigation_manifest_get(
            ['class' => '', 'hide_empty' => '0'],
            'll_wordset_buttons'
        );
        $this->assertIsArray($seed_manifest);
        $this->assertCount(2, $seed_manifest['entries'] ?? []);

        update_term_meta($private_wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        ll_tools_bump_wordset_cache_epoch([$private_wordset_id]);

        $scanned_pairs = [];
        $capture_pair = static function (int $wordset_id, int $category_id) use (&$scanned_pairs): void {
            $scanned_pairs[] = $wordset_id . ':' . $category_id;
        };
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10, 2);
        try {
            wp_set_current_user(0);
            $anonymous_html = do_shortcode('[ll_wordset_buttons]');
            $this->assertStringContainsString('data-ll-wordset-buttons-navigation', $anonymous_html);
            $this->assertStringContainsString('Buttons Navigation Public Wordset', $anonymous_html);
            $this->assertStringContainsString(
                esc_url(ll_tools_get_wordset_page_view_url($public_wordset)),
                $anonymous_html
            );
            $this->assertStringNotContainsString('Buttons Navigation Private Wordset', $anonymous_html);
            $this->assertSame(
                2,
                substr_count($anonymous_html, 'data-ll-wordset-id="' . $public_wordset_id . '"')
            );
            $this->assertStringContainsString('data-ll-wordset-card-state="hydrating"', $anonymous_html);

            $admin_id = self::factory()->user->create(['role' => 'administrator']);
            wp_set_current_user($admin_id);
            $authorized_html = do_shortcode('[ll_wordset_buttons]');
            $this->assertStringContainsString('data-ll-wordset-buttons-navigation', $authorized_html);
            $this->assertStringContainsString('Buttons Navigation Public Wordset', $authorized_html);
            $this->assertStringContainsString('Buttons Navigation Private Wordset', $authorized_html);
            $this->assertStringContainsString(
                esc_url(ll_tools_get_wordset_page_view_url($private_wordset)),
                $authorized_html
            );
            $this->assertStringContainsString('ll-wordset-buttons-shortcode__privacy-badge', $authorized_html);
            $this->assertStringContainsString(
                'aria-label="Buttons Navigation Private Wordset, Private word set"',
                $authorized_html
            );

            wp_set_current_user(0);
            update_term_meta($public_wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
            ll_tools_bump_wordset_cache_epoch([$public_wordset_id]);
            $after_privacy_change = do_shortcode('[ll_wordset_buttons]');
            $this->assertSame('', $after_privacy_change, 'An authoritative empty visible scope should not render stale private cards.');
        } finally {
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10);
            wp_set_current_user(0);
        }

        $this->assertSame([], $scanned_pairs);
    }

    public function test_missing_public_manifest_keeps_authorized_private_navigation_without_publishing_counts(): void
    {
        wp_set_current_user(0);
        $public_id = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Cold Public Navigation']);
        $private_id = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Cold Private Navigation']);
        update_term_meta($private_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $manager_id = self::factory()->user->create(['role' => 'wordset_manager']);
        $outsider_id = self::factory()->user->create(['role' => 'wordset_manager']);
        $this->assertTrue(ll_tools_set_wordset_manager_user_ids($private_id, [$manager_id], $manager_id));
        $this->createPublishedLessonForWordset($public_id, 'Cold Public Navigation Lesson');
        $this->createPublishedLessonForWordset($private_id, 'Cold Private Navigation Lesson One');
        $this->createPublishedLessonForWordset($private_id, 'Cold Private Navigation Lesson Two');
        ll_tools_reset_wordset_buttons_navigation_manifests();
        $atts = ['class' => 'cold-private-navigation', 'hide_empty' => '0'];
        $tag = 'll_wordset_buttons';
        $this->assertNull(ll_tools_wordset_buttons_navigation_manifest_get($atts, $tag));

        $scanned_pairs = 0;
        $raw_word_queries = [];
        $pending_audio_queries = [];
        $capture_pair = static function () use (&$scanned_pairs): void { $scanned_pairs++; };
        $capture_query = static function (string $sql) use (&$raw_word_queries, &$pending_audio_queries): string {
            if (str_contains($sql, '_ll_needs_audio_processing')) {
                $pending_audio_queries[] = $sql;
            } elseif (preg_match('/\bpost_type\b[\s\S]*\x27(?:words|word_audio)\x27/', $sql)) {
                $raw_word_queries[] = $sql;
            }
            return $sql;
        };
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair);
        add_filter('query', $capture_query);
        try {
            wp_set_current_user($manager_id);
            $complete = true;
            $manifest_found = true;
            $navigation = ll_tools_wordset_buttons_shortcode_navigation_html($atts, $tag, $complete, $manifest_found);
            $this->assertTrue($complete);
            $this->assertFalse($manifest_found, 'Private access does not manufacture a public manifest.');
            $this->assertStringContainsString('data-ll-wordset-id="' . $private_id . '"', $navigation);
            $this->assertStringNotContainsString('data-ll-wordset-id="' . $public_id . '"', $navigation);
            $this->assertStringContainsString('data-ll-wordset-card-state="hydrating"', $navigation);
            $this->assertStringContainsString('ll-wordset-buttons-shortcode__button--private', $navigation);
            $this->assertStringContainsString('ll-wordset-buttons-shortcode__count--loading', $navigation);
            $this->assertStringNotContainsString('1 lesson', $navigation);
            $this->assertStringNotContainsString('2 lessons', $navigation);
            $this->assertCount(1, $pending_audio_queries, 'The manager can see the pending audio badge during hydration.');

            $retry_after_ms = 0;
            $html = ll_tools_wordset_buttons_shortcode_render($atts, $tag, true, $complete, $retry_after_ms, false);
            $this->assertFalse($complete, 'Navigation must not claim that the count generation is complete.');
            $this->assertStringContainsString('Cold Private Navigation', $html);
            $this->assertStringNotContainsString('Cold Public Navigation', $html);
            $this->assertStringContainsString('data-ll-wordset-card-state="hydrating"', $html);
            $this->assertFalse(get_transient(ll_tools_wordset_buttons_shortcode_cache_key($atts, $tag)));
            $this->assertNull(ll_tools_wordset_buttons_navigation_manifest_get($atts, $tag));

            // Each authorized render may count pending audio only for its visible, managed wordsets.
            $this->assertCount(2, $pending_audio_queries);
            foreach ($pending_audio_queries as $sql) {
                $this->assertStringContainsString('COUNT(*) AS pending', $sql);
                $this->assertStringContainsString("ws.term_id IN ({$private_id})", $sql);
                $this->assertStringContainsString('GROUP BY ws.term_id', $sql);
            }
            $pending_audio_queries = [];
            foreach ([0, $outsider_id] as $viewer_id) {
                wp_set_current_user($viewer_id);
                $this->assertSame('', ll_tools_wordset_buttons_shortcode_navigation_html($atts, $tag, $complete, $manifest_found));
                $this->assertTrue($complete);
                $this->assertFalse($manifest_found);
            }
            $this->assertTrue(ll_tools_set_wordset_manager_user_ids($private_id, []));
            wp_set_current_user($manager_id);
            $this->assertSame('', ll_tools_wordset_buttons_shortcode_navigation_html($atts, $tag, $complete, $manifest_found));
            $this->assertTrue($complete);
            $this->assertFalse($manifest_found);
        } finally {
            remove_filter('query', $capture_query);
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair);
            wp_set_current_user(0);
        }
        $this->assertSame(0, $scanned_pairs);
        $this->assertSame([], $raw_word_queries, 'Private navigation must not scan word/audio eligibility.');
        $this->assertSame([], $pending_audio_queries, 'Guests, outsiders and revoked managers must not query pending audio.');

        // Exact count publication still follows the existing bounded worker.
        $this->assertTrue(ll_tools_set_wordset_manager_user_ids($private_id, [$manager_id], $manager_id));
        wp_set_current_user($manager_id);
        try {
            $this->warmCurrentWordsetButtonCounts();
            $ready = ll_tools_wordset_buttons_shortcode_render($atts, $tag, true, $complete, $retry_after_ms, false);
            $this->assertTrue($complete);
            $this->assertStringContainsString('Cold Public Navigation', $ready);
            $this->assertStringContainsString('Cold Private Navigation', $ready);
            $this->assertStringContainsString('2 lessons', $ready);
            $this->assertStringNotContainsString('data-ll-wordset-card-state="hydrating"', $ready);
            $this->assertNull(ll_tools_wordset_buttons_navigation_manifest_get($atts, $tag));
        } finally {
            wp_set_current_user(0);
        }
    }

    public function test_missing_public_manifest_private_navigation_fails_closed_on_visibility_read_error(): void
    {
        global $wpdb;
        $private_id = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Cold Private Visibility Failure']);
        update_term_meta($private_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $manager_id = self::factory()->user->create(['role' => 'wordset_manager']);
        $this->assertTrue(ll_tools_set_wordset_manager_user_ids($private_id, [$manager_id], $manager_id));
        wp_set_current_user($manager_id);
        ll_tools_reset_wordset_buttons_navigation_manifests();
        wp_cache_delete($private_id, 'term_meta');
        $injected = false;
        $fail_visibility = static function (string $sql) use ($wpdb, &$injected): string {
            if (str_contains($sql, "FROM {$wpdb->termmeta}") && str_starts_with(ltrim($sql), 'SELECT')) {
                $injected = true;
                return "SELECT term_id FROM {$wpdb->termmeta}_ll_missing_private_navigation";
            }
            return $sql;
        };
        $previous_suppress = $wpdb->suppress_errors(true);
        add_filter('query', $fail_visibility);
        try {
            $complete = true;
            $manifest_found = true;
            $html = ll_tools_wordset_buttons_shortcode_navigation_html(
                ['class' => 'cold-private-visibility-failure', 'hide_empty' => '0'],
                'll_wordset_buttons',
                $complete,
                $manifest_found
            );
        } finally {
            remove_filter('query', $fail_visibility);
            $wpdb->suppress_errors($previous_suppress);
            wp_cache_delete($private_id, 'term_meta');
            wp_set_current_user(0);
        }
        $this->assertTrue($injected, 'A signed-in private supplement must resolve current visibility even without a public manifest.');
        $this->assertFalse($complete);
        $this->assertFalse($manifest_found);
        $this->assertSame('', $html);
    }

    public function test_last_complete_manifest_keeps_positive_cards_stable_while_exact_counts_rebuild(): void
    {
        wp_set_current_user(0);
        $small_term = wp_insert_term('Buttons Manifest Small Wordset', 'wordset');
        $large_term = wp_insert_term('Buttons Manifest Large Wordset', 'wordset');
        $private_term = wp_insert_term('Buttons Manifest Private Wordset', 'wordset');
        $this->assertIsArray($small_term);
        $this->assertIsArray($large_term);
        $this->assertIsArray($private_term);
        $this->assertFalse(is_wp_error($small_term));
        $this->assertFalse(is_wp_error($large_term));
        $this->assertFalse(is_wp_error($private_term));

        $small_id = (int) ($small_term['term_id'] ?? 0);
        $large_id = (int) ($large_term['term_id'] ?? 0);
        $private_id = (int) ($private_term['term_id'] ?? 0);
        $this->createPublishedLessonForWordset($small_id, 'Buttons Manifest Small Lesson');
        for ($index = 1; $index <= 3; $index++) {
            $this->createPublishedLessonForWordset($large_id, 'Buttons Manifest Large Lesson ' . $index);
        }
        for ($index = 1; $index <= 2; $index++) {
            $this->createPublishedLessonForWordset($private_id, 'Buttons Manifest Private Lesson ' . $index);
        }

        $atts = ['class' => '', 'hide_empty' => '1'];
        $this->warmCurrentWordsetButtonCounts(true);
        $seed_html = do_shortcode('[ll_wordset_buttons hide_empty="1"]');
        $this->assertStringContainsString('3 lessons', $seed_html);
        $this->assertStringContainsString('2 lessons', $seed_html);
        $this->assertStringContainsString('1 lesson', $seed_html);

        $seed_manifest = ll_tools_wordset_buttons_navigation_manifest_get($atts, 'll_wordset_buttons');
        $this->assertIsArray($seed_manifest);
        $this->assertSame([
            ['term_id' => $large_id, 'lesson_count' => 3],
            ['term_id' => $private_id, 'lesson_count' => 2],
            ['term_id' => $small_id, 'lesson_count' => 1],
        ], $seed_manifest['entries'] ?? []);

        $large_image_id = $this->createImageAttachment('wordset-manifest-large.png');
        $small_image_id = $this->createImageAttachment('wordset-manifest-small.png');
        update_term_meta($large_id, LL_TOOLS_WORDSET_BUTTON_IMAGE_ATTACHMENT_ID_META_KEY, $large_image_id);
        update_term_meta($small_id, LL_TOOLS_WORDSET_BUTTON_IMAGE_ATTACHMENT_ID_META_KEY, $small_image_id);
        update_term_meta($private_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');

        $zero_term = wp_insert_term('Buttons Manifest New Zero Wordset', 'wordset');
        $this->assertIsArray($zero_term);
        $this->assertFalse(is_wp_error($zero_term));
        $zero_id = (int) ($zero_term['term_id'] ?? 0);
        $this->createUnquizzablePublishedLessonForWordset($zero_id, 'Buttons Manifest New Zero Lesson');
        ll_tools_bump_wordset_cache_epoch([$large_id, $small_id, $private_id, $zero_id]);

        $large_preview = ll_tools_get_wordset_button_image_preview_data($large_id, 'large', true);
        $small_preview = ll_tools_get_wordset_button_image_preview_data($small_id, 'large', true);
        $large_preview_url = trim((string) ($large_preview['url'] ?? ''));
        $small_preview_url = trim((string) ($small_preview['url'] ?? ''));
        $this->assertNotSame('', $large_preview_url);
        $this->assertNotSame('', $small_preview_url);

        $scanned_pairs = [];
        $capture_pair = static function (int $wordset_id, int $category_id) use (&$scanned_pairs): void {
            $scanned_pairs[] = $wordset_id . ':' . $category_id;
        };
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10, 2);
        try {
            $navigation_html = do_shortcode('[ll_wordset_buttons hide_empty="1"]');
            $this->assertSame([], $scanned_pairs);
            $this->assertStringContainsString('data-ll-wordset-buttons-navigation', $navigation_html);
            $this->assertStringContainsString('Buttons Manifest Large Wordset', $navigation_html);
            $this->assertStringContainsString('Buttons Manifest Small Wordset', $navigation_html);
            $this->assertStringNotContainsString('Buttons Manifest Private Wordset', $navigation_html);
            $this->assertStringNotContainsString('Buttons Manifest New Zero Wordset', $navigation_html);
            $this->assertTrue(
                strpos($navigation_html, 'Buttons Manifest Large Wordset')
                < strpos($navigation_html, 'Buttons Manifest Small Wordset')
            );
            $this->assertSame(2, substr_count($navigation_html, 'data-ll-wordset-id="' . $large_id . '"'));
            $this->assertSame(2, substr_count($navigation_html, 'data-ll-wordset-id="' . $small_id . '"'));
            $this->assertStringNotContainsString('data-ll-wordset-id="' . $private_id . '"', $navigation_html);
            $this->assertStringNotContainsString('data-ll-wordset-id="' . $zero_id . '"', $navigation_html);
            $this->assertSame(2, substr_count($navigation_html, 'data-ll-wordset-card-state="hydrating"'));
            $this->assertSame(2, substr_count($navigation_html, 'll-wordset-buttons-shortcode__count--loading'));
            $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__loading-card', $navigation_html);
            $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__loading-line', $navigation_html);
            $this->assertStringNotContainsString('3 lessons', $navigation_html);
            $this->assertStringNotContainsString('1 lesson', $navigation_html);
            $this->assertStringContainsString('src="' . esc_url($large_preview_url) . '"', $navigation_html);
            $this->assertStringContainsString('src="' . esc_url($small_preview_url) . '"', $navigation_html);

            $this->warmCurrentWordsetButtonCounts(true);
            $complete_html = do_shortcode('[ll_wordset_buttons hide_empty="1"]');
        } finally {
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10);
        }

        $this->assertStringContainsString('Buttons Manifest Large Wordset', $complete_html);
        $this->assertStringContainsString('Buttons Manifest Small Wordset', $complete_html);
        $this->assertStringNotContainsString('Buttons Manifest Private Wordset', $complete_html);
        $this->assertStringNotContainsString('Buttons Manifest New Zero Wordset', $complete_html);
        $this->assertTrue(
            strpos($complete_html, 'Buttons Manifest Large Wordset')
            < strpos($complete_html, 'Buttons Manifest Small Wordset')
        );
        $this->assertStringContainsString('3 lessons', $complete_html);
        $this->assertStringContainsString('1 lesson', $complete_html);
        $this->assertSame(2, substr_count($complete_html, 'data-ll-wordset-card-state="ready"'));
        $this->assertStringNotContainsString('data-ll-wordset-card-state="hydrating"', $complete_html);
        $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__count--loading', $complete_html);
        $this->assertStringNotContainsString('data-ll-wordset-buttons-navigation', $complete_html);
        $this->assertStringContainsString('src="' . esc_url($large_preview_url) . '"', $complete_html);
        $this->assertStringContainsString('src="' . esc_url($small_preview_url) . '"', $complete_html);
    }

    public function test_authoritative_empty_manifest_suppresses_older_positive_lkg_during_next_rebuild(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Empty Manifest Precedence Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $lesson_id = $this->createPublishedLessonForWordset(
            $wordset_id,
            'Buttons Empty Manifest Precedence Lesson'
        );

        $atts = ['class' => 'empty-manifest-precedence', 'hide_empty' => '0'];
        $this->warmCurrentWordsetButtonCounts();
        $positive_html = do_shortcode('[ll_wordset_buttons class="empty-manifest-precedence"]');
        $stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertStringContainsString('Buttons Empty Manifest Precedence Wordset', $positive_html);
        $this->assertStringContainsString('1 lesson', $positive_html);
        $this->assertSame($positive_html, ll_tools_wordset_buttons_shortcode_stale_get($stale_key));
        $this->assertSame([
            ['term_id' => $wordset_id, 'lesson_count' => 1],
        ], ll_tools_wordset_buttons_navigation_manifest_get($atts, 'll_wordset_buttons')['entries'] ?? []);

        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, '1');
        ll_tools_bump_quiz_content_cache_epoch([$wordset_id], true);
        $this->warmCurrentWordsetButtonCounts();
        $empty_html = do_shortcode('[ll_wordset_buttons class="empty-manifest-precedence"]');
        $this->assertSame('', $empty_html);
        $this->assertSame([], ll_tools_wordset_buttons_navigation_manifest_get($atts, 'll_wordset_buttons')['entries'] ?? null);
        $this->assertSame(
            $positive_html,
            ll_tools_wordset_buttons_shortcode_stale_get($stale_key),
            'Publishing authoritative empty membership must not fabricate or overwrite ready-card LKG HTML.'
        );

        ll_tools_bump_quiz_content_cache_epoch([$wordset_id], true);
        $navigation_complete = false;
        $manifest_found = false;
        $this->assertSame('', ll_tools_wordset_buttons_shortcode_navigation_html(
            $atts,
            'll_wordset_buttons',
            $navigation_complete,
            $manifest_found
        ));
        $this->assertTrue($navigation_complete);
        $this->assertTrue($manifest_found, 'An empty manifest is authoritative data, not a cache miss.');

        $scanned_pairs = [];
        $capture_pair = static function (int $scanned_wordset_id, int $category_id) use (&$scanned_pairs): void {
            $scanned_pairs[] = $scanned_wordset_id . ':' . $category_id;
        };
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10, 2);
        try {
            $incomplete_html = do_shortcode('[ll_wordset_buttons class="empty-manifest-precedence"]');
        } finally {
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10);
        }

        $this->assertSame([], $scanned_pairs, 'Initial shortcode rendering must not advance the new exact generation.');
        $this->assertSame('', $incomplete_html, 'A confirmed empty scope stays empty while the background job rechecks quiz content.');
        $this->assertNotFalse(wp_next_scheduled('ll_tools_refresh_wordset_button_lesson_counts', [[$wordset_id], 0]));
        $this->assertSame($positive_html, ll_tools_wordset_buttons_shortcode_stale_get($stale_key));
    }

    public function test_anonymous_cache_publication_refuses_structural_epoch_drift(): void
    {
        wp_set_current_user(0);
        $atts = ['class' => 'epoch-fence-' . wp_generate_password(8, false), 'hide_empty' => '0'];
        $old_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $old_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $html = '<div class="ll-wordset-buttons-shortcode"><a class="ll-wordset-buttons-shortcode__button">Old</a></div>';

        ll_tools_bump_wordset_cache_epoch();

        $new_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $new_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertNotSame($old_exact_key, $new_exact_key);
        $this->assertNotSame($old_stale_key, $new_stale_key);
        $this->assertFalse(ll_tools_wordset_buttons_shortcode_publish_anonymous_html(
            $atts,
            'll_wordset_buttons',
            $html,
            $old_exact_key,
            $old_stale_key
        ));
        $this->assertFalse(get_transient($old_exact_key));
        $this->assertFalse(get_transient($old_stale_key));
        $this->assertFalse(get_transient($new_exact_key));
        $this->assertFalse(get_transient($new_stale_key));
    }

    public function test_navigation_manifest_publication_restores_prior_manifest_after_structural_epoch_drift(): void
    {
        wp_set_current_user(0);
        $term_result = wp_insert_term('Buttons Manifest Restore Race Wordset', 'wordset');
        $this->assertIsArray($term_result);
        $this->assertFalse(is_wp_error($term_result));
        $wordset_id = (int) ($term_result['term_id'] ?? 0);
        $term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $term);

        $atts = ['class' => 'manifest-restore-race', 'hide_empty' => '0'];
        $tag = 'll_wordset_buttons';
        $manifest_key = ll_tools_wordset_buttons_navigation_manifest_key($atts, $tag);
        $previous = [
            'schema' => 1,
            'stored_at' => time() - 30,
            'source_context' => 'prior-valid-context',
            'write_token' => 'prior-' . wp_generate_uuid4(),
            'entries' => [
                ['term_id' => $wordset_id, 'lesson_count' => 1],
            ],
        ];
        update_option($manifest_key, $previous, false);
        ll_tools_wordset_buttons_navigation_manifest_record_key($manifest_key);

        $expected_cache_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, $tag);
        $expected_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, $tag);
        $drift_injected = false;
        $inject_structural_drift = static function ($old_value, $new_value, string $option) use (
            &$drift_injected,
            $expected_cache_key,
            $manifest_key,
            $wordset_id
        ): void {
            if (
                $drift_injected
                || $option !== $manifest_key
                || !is_array($new_value)
                || (string) ($new_value['source_context'] ?? '') !== $expected_cache_key
            ) {
                return;
            }

            $drift_injected = true;
            ll_tools_bump_wordset_cache_epoch([$wordset_id]);
        };
        add_action('update_option_' . $manifest_key, $inject_structural_drift, 10, 3);

        try {
            $published = ll_tools_wordset_buttons_navigation_manifest_publish(
                $atts,
                $tag,
                [[
                    'term' => $term,
                    'lesson_count' => 2,
                    'is_private' => false,
                ]],
                $expected_cache_key,
                $expected_stale_key
            );
        } finally {
            remove_action('update_option_' . $manifest_key, $inject_structural_drift, 10);
        }

        $this->assertTrue($drift_injected);
        $this->assertFalse($published);
        $this->assertNotSame(
            $expected_cache_key,
            ll_tools_wordset_buttons_shortcode_cache_key($atts, $tag)
        );
        $this->assertSame($previous, get_option($manifest_key));
        $this->assertSame([
            'schema' => 1,
            'stored_at' => $previous['stored_at'],
            'entries' => $previous['entries'],
        ], ll_tools_wordset_buttons_navigation_manifest_get($atts, $tag));
    }

    public function test_navigation_manifest_publication_preserves_foreign_candidate_readback(): void
    {
        wp_set_current_user(0);
        $term_result = wp_insert_term('Buttons Manifest Foreign Readback Wordset', 'wordset');
        $this->assertIsArray($term_result);
        $this->assertFalse(is_wp_error($term_result));
        $wordset_id = (int) ($term_result['term_id'] ?? 0);
        $term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $term);

        $atts = ['class' => 'manifest-foreign-readback', 'hide_empty' => '0'];
        $tag = 'll_wordset_buttons';
        $manifest_key = ll_tools_wordset_buttons_navigation_manifest_key($atts, $tag);
        $previous = [
            'schema' => 1,
            'stored_at' => time() - 60,
            'source_context' => 'previous-context',
            'write_token' => 'previous-' . wp_generate_uuid4(),
            'entries' => [
                ['term_id' => $wordset_id, 'lesson_count' => 1],
            ],
        ];
        $foreign = [
            'schema' => 1,
            'stored_at' => time(),
            'source_context' => 'foreign-context',
            'write_token' => 'foreign-' . wp_generate_uuid4(),
            'entries' => [
                ['term_id' => $wordset_id, 'lesson_count' => 9],
            ],
        ];
        update_option($manifest_key, $previous, false);
        ll_tools_wordset_buttons_navigation_manifest_record_key($manifest_key);

        $expected_cache_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, $tag);
        $expected_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, $tag);
        $foreign_write_injected = false;
        $inject_foreign_write = static function ($old_value, $new_value, string $option) use (
            &$foreign_write_injected,
            $expected_cache_key,
            $foreign,
            $manifest_key
        ): void {
            if (
                $foreign_write_injected
                || $option !== $manifest_key
                || !is_array($new_value)
                || (string) ($new_value['source_context'] ?? '') !== $expected_cache_key
            ) {
                return;
            }

            $foreign_write_injected = true;
            update_option($manifest_key, $foreign, false);
        };
        add_action('update_option_' . $manifest_key, $inject_foreign_write, 10, 3);

        try {
            $published = ll_tools_wordset_buttons_navigation_manifest_publish(
                $atts,
                $tag,
                [[
                    'term' => $term,
                    'lesson_count' => 2,
                    'is_private' => false,
                ]],
                $expected_cache_key,
                $expected_stale_key
            );
        } finally {
            remove_action('update_option_' . $manifest_key, $inject_foreign_write, 10);
        }

        $this->assertTrue($foreign_write_injected);
        $this->assertFalse($published, 'A foreign write-token readback must never be reported as our publication.');
        $this->assertSame($foreign, get_option($manifest_key));
        $this->assertNotSame($previous, get_option($manifest_key));
        $this->assertSame([
            'schema' => 1,
            'stored_at' => $foreign['stored_at'],
            'entries' => $foreign['entries'],
        ], ll_tools_wordset_buttons_navigation_manifest_get($atts, $tag));
    }

    public function test_navigation_manifest_read_rejects_oversized_payload_without_truncation(): void
    {
        wp_set_current_user(0);
        $atts = ['class' => 'manifest-oversized-read', 'hide_empty' => '1'];
        $tag = 'll_wordset_buttons';
        $manifest_key = ll_tools_wordset_buttons_navigation_manifest_key($atts, $tag);
        $entries = [];
        for ($term_id = 1; $term_id <= 5001; $term_id++) {
            $entries[] = [
                'term_id' => $term_id,
                'lesson_count' => 1,
            ];
        }
        $payload = [
            'schema' => 1,
            'stored_at' => time(),
            'source_context' => 'oversized-test-context',
            'write_token' => 'oversized-' . wp_generate_uuid4(),
            'entries' => $entries,
        ];
        update_option($manifest_key, $payload, false);
        ll_tools_wordset_buttons_navigation_manifest_record_key($manifest_key);

        $stored = get_option($manifest_key);
        $this->assertIsArray($stored);
        $this->assertCount(5001, $stored['entries'] ?? []);
        $this->assertNull(
            ll_tools_wordset_buttons_navigation_manifest_get($atts, $tag),
            'Oversized stored manifests must be rejected wholesale instead of exposing a truncated prefix.'
        );
    }

    public function test_anonymous_render_returns_recovery_shell_when_context_changes_mid_render(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Render Fence Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $this->createPublishedLessonForWordset($wordset_id, 'Buttons Render Fence Lesson');

        $counts_complete = false;
        $retry_after_ms = 0;
        for ($attempt = 0; $attempt < 10 && !$counts_complete; $attempt++) {
            ll_tools_get_wordset_button_lesson_counts_bounded(
                [$wordset_id],
                $counts_complete,
                $retry_after_ms
            );
        }
        $this->assertTrue($counts_complete);

        $atts = ['class' => 'render-fence-' . wp_generate_password(8, false), 'hide_empty' => '0'];
        $old_permalink_structure = get_option('permalink_structure', '');
        update_option('permalink_structure', '/%postname%/');
        $epoch_bumped = false;
        $bump_during_url = static function (bool $allow) use (&$epoch_bumped, $wordset_id): bool {
            if (!$epoch_bumped) {
                $epoch_bumped = true;
                ll_tools_bump_wordset_cache_epoch([$wordset_id]);
            }
            return $allow;
        };
        add_filter('ll_tools_wordset_page_allow_conflict', $bump_during_url);

        try {
            $complete = true;
            $html = ll_tools_wordset_buttons_shortcode_render(
                $atts,
                'll_wordset_buttons',
                true,
                $complete
            );
        } finally {
            remove_filter('ll_tools_wordset_page_allow_conflict', $bump_during_url);
            update_option('permalink_structure', $old_permalink_structure);
        }

        $this->assertTrue($epoch_bumped);
        $this->assertFalse($complete);
        $this->assertStringContainsString('data-ll-wordset-buttons-refresh', $html);
        $this->assertStringContainsString('data-ajax-action="ll_tools_wordset_buttons_status"', $html);
        $this->assertStringNotContainsString('Buttons Render Fence Wordset', $html);
        $this->assertFalse(get_transient(
            ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons')
        ));
        $this->assertFalse(get_transient(
            ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons')
        ));
    }

    public function test_public_status_handler_rejects_context_change_during_payload_build(): void
    {
        wp_set_current_user(0);
        $atts = ['class' => 'status-fence-' . wp_generate_password(8, false), 'hide_empty' => '0'];
        $token = ll_tools_wordset_buttons_shortcode_create_status_token($atts, 'll_wordset_buttons');
        $old_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $old_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $marker_html = '<div class="ll-wordset-buttons-shortcode"><a class="ll-wordset-buttons-shortcode__button">Old</a></div>';
        $epoch_bumped = false;
        $race_cache_read = static function () use (&$epoch_bumped, $marker_html) {
            if (!$epoch_bumped) {
                $epoch_bumped = true;
                ll_tools_bump_wordset_buttons_shortcode_generation_epoch();
            }
            return $marker_html;
        };
        $scan_count = 0;
        $capture_scan = static function () use (&$scan_count): void {
            $scan_count++;
        };
        $status_ip = '192.0.2.24';
        ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($status_ip);
        add_filter('pre_transient_' . $old_exact_key, $race_cache_read);
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_scan);

        try {
            $response = $this->runWordsetButtonsStatusAjax(['token' => $token], $status_ip);
        } finally {
            remove_filter('pre_transient_' . $old_exact_key, $race_cache_read);
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_scan);
            ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($status_ip);
        }

        $new_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $new_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertTrue($epoch_bumped);
        $this->assertNotSame($old_exact_key, $new_exact_key);
        $this->assertFalse((bool) ($response['success'] ?? true));
        $this->assertSame('stale_status_token', (string) ($response['data']['code'] ?? ''));
        $replacement_error = '';
        $this->assertSame([
            'tag' => 'll_wordset_buttons',
            'atts' => $atts,
        ], ll_tools_wordset_buttons_shortcode_verify_status_token(
            (string) ($response['data']['statusToken'] ?? ''),
            $replacement_error
        ));
        $this->assertSame('', $replacement_error);
        $this->assertSame(0, $scan_count);
        $this->assertFalse(get_transient($old_exact_key));
        $this->assertFalse(get_transient($new_exact_key));
        $this->assertFalse(get_transient($old_stale_key));
        $this->assertFalse(get_transient($new_stale_key));
    }

    public function test_public_status_handler_accepts_authoritative_complete_empty_generation(): void
    {
        wp_set_current_user(0);
        $atts = ['class' => 'status-empty-' . wp_generate_password(8, false), 'hide_empty' => '0'];
        $token = ll_tools_wordset_buttons_shortcode_create_status_token($atts, 'll_wordset_buttons');
        $exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $scan_count = 0;
        $capture_scan = static function () use (&$scan_count): void {
            $scan_count++;
        };
        $status_ip = '192.0.2.25';
        ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($status_ip);
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_scan);

        try {
            $response = $this->runWordsetButtonsStatusAjax(['token' => $token], $status_ip);
        } finally {
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_scan);
            ll_tools_wordset_buttons_shortcode_reset_public_status_throttle($status_ip);
        }

        $this->assertTrue((bool) ($response['success'] ?? false));
        $this->assertTrue((bool) ($response['data']['complete'] ?? false));
        $this->assertSame('', (string) ($response['data']['html'] ?? 'missing'));
        $this->assertSame(0, $scan_count);
        $this->assertFalse(get_transient($exact_key));
        $this->assertFalse(get_transient($stale_key));
    }

    public function test_logged_in_recorder_loader_advances_bounded_batches_until_exact_cards_are_ready(): void
    {
        $term = wp_insert_term('Buttons Recorder Refresh Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        for ($index = 1; $index <= 3; $index++) {
            $this->createPublishedLessonForWordset(
                $wordset_id,
                'Buttons Recorder Refresh Lesson ' . $index
            );
        }

        $user_id = self::factory()->user->create(['role' => 'audio_recorder']);
        wp_set_current_user($user_id);
        $atts = ['class' => 'homepage-wordsets recorder-home', 'hide_empty' => '0'];
        $one_pair = static function (): int {
            return 1;
        };

        add_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $one_pair);
        try {
            $initial_html = do_shortcode('[ll_wordset_buttons class="homepage-wordsets recorder-home"]');
            $this->assertStringContainsString('data-ll-wordset-buttons-refresh', $initial_html);
            $this->assertStringContainsString('data-shortcode-tag="ll_wordset_buttons"', $initial_html);
            $this->assertStringContainsString('data-shortcode-class="homepage-wordsets recorder-home"', $initial_html);
            $this->assertStringContainsString('data-ajax-url="', $initial_html);
            $this->assertStringContainsString('data-error-message="Something went wrong"', $initial_html);
            $this->assertStringContainsString('data-retry-label="Try again"', $initial_html);
            $this->assertStringContainsString('data-ajax-action="ll_tools_wordset_buttons_refresh"', $initial_html);
            $this->assertStringContainsString('data-nonce="', $initial_html);
            $this->assertStringContainsString('aria-busy="true"', $initial_html);
            $this->assertTrue(wp_script_is('ll-tools-wordset-buttons-refresh', 'enqueued'));
            $this->assertNotFalse(has_action(
                'wp_ajax_ll_tools_wordset_buttons_refresh',
                'll_tools_wordset_buttons_shortcode_refresh_ajax'
            ));
            $this->assertFalse(has_action(
                'wp_ajax_nopriv_ll_tools_wordset_buttons_refresh',
                'll_tools_wordset_buttons_shortcode_refresh_ajax'
            ));

            $localized_data = (string) wp_scripts()->get_data('ll-tools-wordset-buttons-refresh', 'data');
            $this->assertStringContainsString('llToolsWordsetButtonsRefresh', $localized_data);
            $this->assertStringContainsString('ll_tools_wordset_buttons_refresh', $localized_data);
            $this->assertStringContainsString('maxFailures', $localized_data);
            $this->assertStringContainsString('maxWaitMs', $localized_data);
            $this->assertStringContainsString('retryLabel', $localized_data);

            $payload = ['complete' => false, 'html' => ''];
            for ($attempt = 0; $attempt < 10 && empty($payload['complete']); $attempt++) {
                $payload = ll_tools_wordset_buttons_shortcode_refresh_payload($atts, 'll_wordset_buttons');
                $this->assertArrayHasKey('complete', $payload);
                $this->assertArrayHasKey('html', $payload);
                $this->assertArrayHasKey('retryAfterMs', $payload);
                $this->assertStringNotContainsString(
                    'data-ll-wordset-buttons-refresh',
                    (string) $payload['html'],
                    'AJAX payloads must not nest another polling root.'
                );
            }
        } finally {
            remove_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $one_pair);
            wp_set_current_user(0);
        }

        $this->assertTrue((bool) ($payload['complete'] ?? false));
        $this->assertStringContainsString('Buttons Recorder Refresh Wordset', (string) ($payload['html'] ?? ''));
        $this->assertStringContainsString('3 lessons', (string) ($payload['html'] ?? ''));
        $this->assertGreaterThanOrEqual(500, (int) ($payload['retryAfterMs'] ?? 0));
    }

    public function test_logged_in_singular_page_enqueues_refresh_fallback_before_cached_shortcode_markup(): void
    {
        $user_id = self::factory()->user->create(['role' => 'administrator']);
        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Cached Wordset Buttons Shell',
            'post_content' => 'Page-builder content is cached outside post_content.',
        ]);

        wp_set_current_user($user_id);
        $this->go_to(get_permalink($page_id));
        ll_tools_wordset_buttons_shortcode_enqueue_logged_in_fallback();

        $this->assertTrue(wp_script_is('ll-tools-wordset-buttons-refresh', 'enqueued'));
        $localized_data = (string) wp_scripts()->get_data('ll-tools-wordset-buttons-refresh', 'data');
        $this->assertStringContainsString('llToolsWordsetButtonsRefresh', $localized_data);
        $this->assertStringContainsString('errorMessage', $localized_data);
        $this->assertStringContainsString('retryLabel', $localized_data);
    }

    public function test_anonymous_elementor_page_pre_enqueues_refresh_runtime_for_cached_shortcode_markup(): void
    {
        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Anonymous Cached Wordset Buttons Shell',
            'post_content' => 'Page-builder content is cached outside post_content.',
        ]);
        update_post_meta($page_id, '_elementor_data', wp_json_encode([
            [
                'elType' => 'widget',
                'widgetType' => 'shortcode',
                'settings' => ['shortcode' => '[ll_wordset_buttons]'],
            ],
        ]));

        wp_dequeue_script('ll-tools-wordset-buttons-refresh');
        wp_deregister_script('ll-tools-wordset-buttons-refresh');
        wp_set_current_user(0);
        $this->go_to(get_permalink($page_id));
        ll_tools_wordset_buttons_shortcode_maybe_enqueue_assets();

        $this->assertTrue(wp_script_is('ll-tools-wordset-buttons-refresh', 'enqueued'));
        $localized_data = (string) wp_scripts()->get_data('ll-tools-wordset-buttons-refresh', 'data');
        $this->assertStringContainsString('llToolsWordsetButtonsRefresh', $localized_data);
        $this->assertStringContainsString('errorMessage', $localized_data);
        $this->assertStringContainsString('retryLabel', $localized_data);
        $this->assertStringNotContainsString('ll_tools_wordset_buttons_refresh', $localized_data);
        $this->assertStringNotContainsString('"nonce"', $localized_data);
    }

    public function test_structural_privacy_epoch_never_reuses_the_previous_complete_render(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Structural Privacy Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $this->createPublishedLessonForWordset($wordset_id, 'Buttons Structural Privacy Lesson');

        $atts = ['class' => '', 'hide_empty' => '0'];
        $this->warmCurrentWordsetButtonCounts();
        $public_html = do_shortcode('[ll_wordset_buttons]');
        $old_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $old_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertStringContainsString('Buttons Structural Privacy Wordset', $public_html);
        $this->assertSame($public_html, ll_tools_wordset_buttons_shortcode_stale_get($old_stale_key));

        update_term_meta($wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        ll_tools_bump_wordset_cache_epoch([$wordset_id]);

        $new_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $new_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertNotSame($old_exact_key, $new_exact_key);
        $this->assertNotSame($old_stale_key, $new_stale_key);
        $this->assertSame($public_html, ll_tools_wordset_buttons_shortcode_stale_get($old_stale_key));
        $this->assertSame('', ll_tools_wordset_buttons_shortcode_stale_get($new_stale_key));
        $this->assertSame('', do_shortcode('[ll_wordset_buttons]'));
    }

    public function test_structural_privacy_change_during_rebuild_never_serves_the_previous_public_render(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Racing Privacy Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $this->createPublishedLessonForWordset($wordset_id, 'Buttons Racing Privacy Lesson A');
        $this->createPublishedLessonForWordset($wordset_id, 'Buttons Racing Privacy Lesson B');

        $atts = ['class' => '', 'hide_empty' => '0'];
        $this->warmCurrentWordsetButtonCounts();
        $public_html = do_shortcode('[ll_wordset_buttons]');
        $old_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertStringContainsString('Buttons Racing Privacy Wordset', $public_html);
        $this->assertSame($public_html, ll_tools_wordset_buttons_shortcode_stale_get($old_stale_key));

        ll_tools_bump_quiz_content_cache_epoch([], false);
        $visibility_changed = false;
        $make_private_after_first_scan = static function () use (&$visibility_changed, $wordset_id): void {
            if ($visibility_changed) {
                return;
            }
            $visibility_changed = true;
            update_term_meta($wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
            ll_tools_bump_wordset_cache_epoch([$wordset_id]);
        };

        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $make_private_after_first_scan, 10, 0);
        try {
            $racing_html = $this->renderAdvancingWordsetButtons();
        } finally {
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $make_private_after_first_scan, 10);
        }

        $new_stale_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertTrue($visibility_changed);
        $this->assertNotSame($old_stale_key, $new_stale_key);
        $this->assertSame('', ll_tools_wordset_buttons_shortcode_stale_get($new_stale_key));
        $this->assertStringContainsString('ll-wordset-buttons-shortcode--loading', $racing_html);
        $this->assertStringNotContainsString('Buttons Racing Privacy Wordset', $racing_html);
        $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__button', $racing_html);
    }

    public function test_previous_version_exact_cache_bridges_only_the_6_6_75_rebuild(): void
    {
        wp_set_current_user(0);
        $this->assertFalse(ll_tools_wordset_buttons_shortcode_previous_version_bridge_enabled('6.6.74'));
        $this->assertTrue(ll_tools_wordset_buttons_shortcode_previous_version_bridge_enabled('6.6.75'));
        $this->assertFalse(ll_tools_wordset_buttons_shortcode_previous_version_bridge_enabled('6.6.76'));
        $this->assertFalse(ll_tools_wordset_buttons_shortcode_legacy_bridge_enabled('6.6.71'));
        $this->assertTrue(ll_tools_wordset_buttons_shortcode_legacy_bridge_enabled('6.6.72'));
        $this->assertTrue(ll_tools_wordset_buttons_shortcode_legacy_bridge_enabled('6.6.73'));
        $this->assertTrue(ll_tools_wordset_buttons_shortcode_legacy_bridge_enabled('6.6.74'));
        $this->assertFalse(ll_tools_wordset_buttons_shortcode_legacy_bridge_enabled('6.6.75'));

        $legacy_atts = ['class' => '', 'hide_empty' => '0'];
        $legacy_key = ll_tools_wordset_buttons_shortcode_legacy_cache_key(
            $legacy_atts,
            'll_wordset_buttons',
            '6.6.74'
        );
        $legacy_html = '<div class="ll-wordset-buttons-shortcode"><a class="ll-wordset-buttons-shortcode__button">Schema 3 complete render</a></div>';
        $this->assertNotSame('', $legacy_key);
        $this->assertSame('', ll_tools_wordset_buttons_shortcode_legacy_cache_key(
            $legacy_atts,
            'll_wordset_buttons',
            '6.6.75'
        ));
        set_transient($legacy_key, $legacy_html, HOUR_IN_SECONDS);
        $this->assertSame(
            $legacy_html,
            ll_tools_wordset_buttons_shortcode_legacy_cache_get($legacy_atts, 'll_wordset_buttons', '6.6.74')
        );
        delete_transient($legacy_key);

        $term = wp_insert_term('Buttons Previous Version Bridge Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $this->createPublishedLessonForWordset($wordset_id, 'Buttons Previous Version Bridge Lesson 1');
        $this->createPublishedLessonForWordset($wordset_id, 'Buttons Previous Version Bridge Lesson 2');

        $atts = ['class' => '', 'hide_empty' => '0'];
        $previous_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons', '6.6.74');
        $previous_html = '<div class="ll-wordset-buttons-shortcode"><a class="ll-wordset-buttons-shortcode__button">6.6.74 complete render</a></div>';
        set_transient($previous_key, $previous_html, HOUR_IN_SECONDS);
        $this->assertSame('', ll_tools_wordset_buttons_shortcode_previous_version_cache_get($atts, 'll_wordset_buttons'));
        try {
            $current_html = do_shortcode('[ll_wordset_buttons]');
        } finally {
            delete_transient($previous_key);
        }

        $this->assertStringNotContainsString('6.6.74 complete render', $current_html);
    }

    public function test_incomplete_pair_is_retried_without_publishing_partial_counts(): void
    {
        global $wpdb;

        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Pair Retry Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $lesson_id = $this->createPublishedLessonForWordset($wordset_id, 'Buttons Pair Retry Lesson');
        $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        $this->assertGreaterThan(0, $category_id);

        $atts = ['class' => '', 'hide_empty' => '0'];
        $exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $injected = false;
        $break_query = static function (string $sql) use ($wpdb, &$injected): string {
            if (!$injected && strpos($sql, "{$wpdb->posts}.post_type = 'words'") !== false) {
                $injected = true;
                return "SELECT ID FROM {$wpdb->posts}_ll_tools_missing_button_pair";
            }
            return $sql;
        };
        $scanned_pairs = [];
        $capture_pair = static function (int $scanned_wordset_id, int $scanned_category_id) use (&$scanned_pairs): void {
            $scanned_pairs[] = $scanned_wordset_id . ':' . $scanned_category_id;
        };
        $logical_now = 1700000000;
        $now_filter = static function () use (&$logical_now): int {
            return $logical_now;
        };

        $previous_suppress = $wpdb->suppress_errors(true);
        add_filter('query', $break_query);
        add_filter('ll_tools_wordset_buttons_shortcode_now', $now_filter);
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10, 2);
        try {
            $failed_html = $this->renderAdvancingWordsetButtons();
        } finally {
            remove_filter('query', $break_query);
            $wpdb->suppress_errors($previous_suppress);
        }
        $this->assertTrue($injected);
        $this->assertFalse(get_transient($exact_key));
        $this->assertStringContainsString('ll-wordset-buttons-shortcode--loading', $failed_html);
        $this->assertStringNotContainsString('Buttons Pair Retry Wordset', $failed_html);
        $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__button--navigation', $failed_html);
        $this->assertSame(3, substr_count($failed_html, 'll-wordset-buttons-shortcode__loading-card'));
        $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__count', $failed_html);

        $generation_key = ll_tools_wordset_button_counts_generation_key(
            [$wordset_id],
            ll_tools_wordset_button_quiz_min_word_count()
        );
        $state_key = ll_tools_wordset_button_counts_state_key($generation_key);
        $failed_state = ll_tools_get_wordset_button_count_state($state_key);
        $this->assertIsArray($failed_state);
        $this->assertSame(1, (int) ($failed_state['attempts'] ?? 0));
        $this->assertGreaterThan($logical_now, (int) ($failed_state['next_retry_at'] ?? 0));
        $backoff_payload = ll_tools_wordset_buttons_shortcode_refresh_payload(
            $atts,
            'll_wordset_buttons'
        );
        $this->assertFalse((bool) ($backoff_payload['complete'] ?? true));
        $this->assertSame(
            ((int) $failed_state['next_retry_at'] - $logical_now) * 1000,
            (int) ($backoff_payload['retryAfterMs'] ?? 0),
            'The browser must honor the durable server backoff instead of polling every 1.5 seconds.'
        );
        $backoff_html = do_shortcode('[ll_wordset_buttons]');
        $this->assertStringContainsString('ll-wordset-buttons-shortcode--loading', $backoff_html);
        $this->assertStringNotContainsString('Buttons Pair Retry Wordset', $backoff_html);
        $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__button--navigation', $backoff_html);
        $this->assertSame(3, substr_count($backoff_html, 'll-wordset-buttons-shortcode__loading-card'));
        $this->assertCount(1, $scanned_pairs);

        try {
            $logical_now = (int) ($failed_state['next_retry_at'] ?? 0);
            $recovered_html = $this->renderAdvancingWordsetButtons();
        } finally {
            remove_filter('ll_tools_wordset_buttons_shortcode_now', $now_filter);
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture_pair, 10);
        }

        $this->assertStringContainsString('Buttons Pair Retry Wordset', $recovered_html);
        $this->assertSame([
            $wordset_id . ':' . $category_id,
            $wordset_id . ':' . $category_id,
        ], $scanned_pairs, 'The incomplete pair must remain at the cursor and be retried after the source recovers.');
        $this->assertIsString(get_transient($exact_key));
    }

    public function test_sparse_raw_scan_resumes_with_strict_per_request_caps(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Sparse Scan Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $category_id = $this->createCustomLessonCategoryForWordset(
            $wordset_id,
            'Buttons Sparse Scan Lesson',
            27,
            false,
            'audio',
            'text_title'
        );
        $this->createLessonPostForWordsetCategory($wordset_id, $category_id, 'Buttons Sparse Scan Lesson');

        $generation_key = ll_tools_wordset_button_counts_generation_key(
            [$wordset_id],
            ll_tools_wordset_button_quiz_min_word_count()
        );
        $state_key = ll_tools_wordset_button_counts_state_key($generation_key);
        $raw_queries = [];
        $capture_raw_query = static function (string $sql) use (&$raw_queries): string {
            if (strpos($sql, 'SELECT DISTINCT p.ID') !== false && strpos($sql, "p.post_type = 'words'") !== false) {
                $raw_queries[] = $sql;
            }
            return $sql;
        };
        $one_query = static function (): int {
            return 1;
        };
        $ten_rows = static function (): int {
            return 10;
        };

        add_filter('query', $capture_raw_query);
        add_filter('ll_tools_wordset_buttons_shortcode_raw_query_budget', $one_query);
        add_filter('ll_tools_wordset_buttons_shortcode_raw_row_budget', $ten_rows);
        try {
            $first_html = $this->renderAdvancingWordsetButtons();
            $first_state = ll_tools_get_wordset_button_count_state($state_key);
            $first_query_count = count($raw_queries);

            $second_html = $this->renderAdvancingWordsetButtons();
            $second_state = ll_tools_get_wordset_button_count_state($state_key);
            $second_query_count = count($raw_queries);

            $third_html = $this->renderAdvancingWordsetButtons();
            $third_state = ll_tools_get_wordset_button_count_state($state_key);
            $third_query_count = count($raw_queries);

            $fourth_html = $this->renderAdvancingWordsetButtons();
            $fourth_query_count = count($raw_queries);
        } finally {
            remove_filter('ll_tools_wordset_buttons_shortcode_raw_row_budget', $ten_rows);
            remove_filter('ll_tools_wordset_buttons_shortcode_raw_query_budget', $one_query);
            remove_filter('query', $capture_raw_query);
        }

        $this->assertStringContainsString('ll-wordset-buttons-shortcode--loading', $first_html);
        $this->assertStringContainsString('ll-wordset-buttons-shortcode--loading', $second_html);
        $this->assertSame('', $third_html);
        $this->assertSame('', $fourth_html);
        $this->assertSame(1, $first_query_count);
        $this->assertSame(2, $second_query_count);
        $this->assertSame(3, $third_query_count);
        $this->assertSame(3, $fourth_query_count, 'A completed false result must not restart the raw scan.');
        $this->assertIsArray($first_state);
        $this->assertIsArray($second_state);
        $this->assertIsArray($third_state);
        $first_cursor = (int) ($first_state['active_pair']['scan']['phases']['primary']['raw_cursor_id'] ?? 0);
        $second_cursor = (int) ($second_state['active_pair']['scan']['phases']['primary']['raw_cursor_id'] ?? 0);
        $this->assertGreaterThan(0, $first_cursor);
        $this->assertGreaterThan($first_cursor, $second_cursor);
        $this->assertFalse((bool) ($first_state['complete'] ?? true));
        $this->assertFalse((bool) ($second_state['complete'] ?? true));
        $this->assertTrue((bool) ($third_state['complete'] ?? false));
        $this->assertSame([], (array) ($third_state['active_pair'] ?? []));
        $this->assertSame(0, (int) ($third_state['counts'][$wordset_id] ?? -1));
        foreach ($raw_queries as $sql) {
            $this->assertMatchesRegularExpression('/LIMIT\s+10\s*$/i', trim($sql));
        }
    }

    public function test_logged_in_render_is_bounded_and_schedules_scoped_continuation(): void
    {
        $user_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($user_id);
        $term = wp_insert_term('Buttons Logged In Bound Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $category_id = $this->createCustomLessonCategoryForWordset(
            $wordset_id,
            'Buttons Logged In Bound Lesson',
            15,
            true,
            'audio',
            'text_title'
        );
        $this->createLessonPostForWordsetCategory($wordset_id, $category_id, 'Buttons Logged In Bound Lesson');

        $raw_query_count = 0;
        $capture_raw_query = static function (string $sql) use (&$raw_query_count): string {
            if (strpos($sql, 'SELECT DISTINCT p.ID') !== false && strpos($sql, "p.post_type = 'words'") !== false) {
                $raw_query_count++;
            }
            return $sql;
        };
        $minimum = static function (): int {
            return 15;
        };
        $one_query = static function (): int {
            return 1;
        };
        $ten_rows = static function (): int {
            return 10;
        };
        $cron_args = [[$wordset_id], $user_id];

        add_filter('query', $capture_raw_query);
        add_filter('ll_tools_quiz_min_words', $minimum);
        add_filter('ll_tools_wordset_buttons_shortcode_raw_query_budget', $one_query);
        add_filter('ll_tools_wordset_buttons_shortcode_raw_row_budget', $ten_rows);
        try {
            $renders = [];
            $query_deltas = [];
            $scheduled = [];
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $before_queries = $raw_query_count;
                $renders[] = $this->renderAdvancingWordsetButtons();
                $query_deltas[] = $raw_query_count - $before_queries;
                $scheduled[] = wp_next_scheduled('ll_tools_refresh_wordset_button_lesson_counts', $cron_args);
                $latest_render = (string) end($renders);
                if (
                    strpos($latest_render, 'Buttons Logged In Bound Wordset') !== false
                    && strpos($latest_render, 'data-ll-wordset-buttons-navigation') === false
                ) {
                    break;
                }
            }
            $completed_html = (string) end($renders);
            $queries_at_completion = $raw_query_count;
            $cached_state_html = do_shortcode('[ll_wordset_buttons]');
            $queries_after_cached_state = $raw_query_count;
        } finally {
            remove_filter('ll_tools_wordset_buttons_shortcode_raw_row_budget', $ten_rows);
            remove_filter('ll_tools_wordset_buttons_shortcode_raw_query_budget', $one_query);
            remove_filter('ll_tools_quiz_min_words', $minimum);
            remove_filter('query', $capture_raw_query);
            wp_set_current_user(0);
        }

        $this->assertGreaterThanOrEqual(2, count($renders));
        $this->assertStringContainsString('Buttons Logged In Bound Wordset', $completed_html);
        $this->assertStringNotContainsString('data-ll-wordset-buttons-navigation', $completed_html);
        foreach ($query_deltas as $query_delta) {
            $this->assertLessThanOrEqual(1, $query_delta, 'Each logged-in request must share the same strict raw-query cap.');
        }
        $this->assertNotEmpty(array_filter($scheduled), 'Incomplete logged-in progress must enqueue its scoped continuation.');
        $this->assertGreaterThanOrEqual(2, $queries_at_completion);
        $this->assertSame($completed_html, $cached_state_html);
        $this->assertSame($queries_at_completion, $queries_after_cached_state);
    }

    public function test_count_rebuild_reuses_unchanged_pairs_after_scoped_content_changes(): void
    {
        $user_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($user_id);
        $term = wp_insert_term('Buttons Active Recording Wordset', 'wordset');
        $wordset_id = (int) $term['term_id'];
        $category_ids = [];
        for ($index = 0; $index < 4; $index++) {
            $lesson_id = $this->createPublishedLessonForWordset($wordset_id, 'Buttons Recording Lesson ' . $index);
            $category_ids[] = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        }
        $one_cold_pair = static function (): int { return 1; };
        $scanned_pairs = [];
        $capture = static function (int $ws_id, int $category_id) use (&$scanned_pairs): void {
            $scanned_pairs[] = $category_id;
        };
        add_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $one_cold_pair);
        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture, 10, 2);
        try {
            $complete = false;
            ll_tools_get_wordset_button_lesson_counts_bounded([$wordset_id], $complete);
            $this->assertFalse($complete);
            $this->assertCount(1, $scanned_pairs, 'Cold work retains the explicit one-pair budget.');
            $first_scanned_id = $scanned_pairs[0];
            $unchanged_key = ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $first_scanned_id, 5);
            $changed_id = (int) end($category_ids);
            $changed_key = ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $changed_id, 5);

            $effective_changed = ll_tools_resolve_vocab_lesson_category_for_wordset($changed_id, $wordset_id, false);
            $word_ids = get_posts([
                'post_type' => 'words',
                'post_status' => 'publish',
                'fields' => 'ids',
                'posts_per_page' => 1,
                'tax_query' => [
                    ['taxonomy' => 'wordset', 'field' => 'term_id', 'terms' => [$wordset_id]],
                    ['taxonomy' => 'word-category', 'field' => 'term_id', 'terms' => [(int) $effective_changed->term_id]],
                ],
            ]);
            $this->assertNotEmpty($word_ids);
            $audio_ids = get_posts([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => (int) $word_ids[0],
                'fields' => 'ids',
                'posts_per_page' => 1,
            ]);
            $this->assertNotEmpty($audio_ids);
            update_post_meta((int) $audio_ids[0], 'audio_file_path', '/wp-content/uploads/buttons-recording-changed.mp3');
            $this->assertSame($unchanged_key, ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $first_scanned_id, 5));
            $this->assertNotSame($changed_key, ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $changed_id, 5));
            for ($attempt = 0; $attempt < 4 && !$complete; $attempt++) {
                $before = count($scanned_pairs);
                $counts = ll_tools_get_wordset_button_lesson_counts_bounded([$wordset_id], $complete);
                $this->assertLessThanOrEqual(1, count($scanned_pairs) - $before);
            }
            $this->assertTrue($complete);
            $this->assertSame([$wordset_id => 4], $counts);
            $this->assertCount(4, $scanned_pairs, 'A fresh generation must reuse the already proven unchanged pair.');
            $this->assertCount(4, array_unique($scanned_pairs));

            ll_tools_bump_quiz_content_cache_epoch([], false);
            $this->assertNotSame($unchanged_key, ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $first_scanned_id, 5));
            $complete = false;
            ll_tools_get_wordset_button_lesson_counts_bounded([$wordset_id], $complete);
            $this->assertFalse($complete, 'An unknown content mutation must revalidate every pair.');
            $this->assertCount(5, $scanned_pairs);
        } finally {
            remove_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $one_cold_pair);
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture, 10);
        }
    }

    public function test_pair_eligibility_reuse_is_isolated_by_viewer_capabilities_and_minimum(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user_id);
        $term = wp_insert_term('Buttons Pair Cache Scope Wordset', 'wordset');
        $wordset_id = (int) $term['term_id'];
        $lesson_id = $this->createPublishedLessonForWordset($wordset_id, 'Buttons Pair Cache Scope Lesson');
        $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        $key = ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $category_id, 5);
        $this->assertNotSame($key, ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $category_id, 6));
        ll_tools_bump_wordset_buttons_shortcode_generation_epoch();
        $this->assertSame($key, ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $category_id, 5));
        ll_tools_bump_quiz_content_cache_epoch([$wordset_id], true);
        $this->assertNotSame($key, ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $category_id, 5));
        $key = ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $category_id, 5);
        $user = get_userdata($user_id);
        $user->set_role('administrator');
        wp_set_current_user(0);
        wp_set_current_user($user_id);
        $this->assertNotSame($key, ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $category_id, 5));
        wp_set_current_user(0);
        $this->assertNotSame($key, ll_tools_wordset_button_pair_eligibility_cache_key($wordset_id, $category_id, 5));
    }

    public function test_logged_in_incomplete_scope_uses_public_manifest_then_cron_resumes_exact_private_access(): void
    {
        wp_set_current_user(0);
        $public_term = wp_insert_term('Buttons LKG Public Wordset', 'wordset');
        $private_term = wp_insert_term('Buttons LKG Private Wordset', 'wordset');
        $this->assertIsArray($public_term);
        $this->assertIsArray($private_term);
        $this->assertFalse(is_wp_error($public_term));
        $this->assertFalse(is_wp_error($private_term));
        $public_wordset_id = (int) ($public_term['term_id'] ?? 0);
        $private_wordset_id = (int) ($private_term['term_id'] ?? 0);
        update_term_meta($private_wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $user_id = self::factory()->user->create(['role' => 'wordset_manager']);
        $this->assertTrue(ll_tools_set_wordset_manager_user_ids(
            $private_wordset_id,
            [$user_id],
            $user_id
        ));

        $this->createPublishedLessonForWordset($public_wordset_id, 'Buttons LKG Public Lesson');
        for ($index = 1; $index <= 2; $index++) {
            $lesson_id = $this->createPublishedLessonForWordset(
                $private_wordset_id,
                'Buttons LKG Private Lesson ' . $index
            );
            $category_id = (int) get_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
            $this->assertGreaterThan(0, $category_id);
            update_term_meta($category_id, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
            update_term_meta($category_id, LL_TOOLS_CATEGORY_ACCESS_USER_IDS_META_KEY, [$user_id]);
        }

        $anonymous_generation = ll_tools_wordset_button_counts_generation_key(
            [$public_wordset_id],
            ll_tools_wordset_button_quiz_min_word_count()
        );
        $this->warmCurrentWordsetButtonCounts();
        $anonymous_html = do_shortcode('[ll_wordset_buttons]');
        $this->assertStringContainsString('Buttons LKG Public Wordset', $anonymous_html);
        $this->assertStringNotContainsString('Buttons LKG Private Wordset', $anonymous_html);
        $atts = ['class' => '', 'hide_empty' => '0'];
        $anonymous_exact_key = ll_tools_wordset_buttons_shortcode_cache_key($atts, 'll_wordset_buttons');
        $public_lkg_key = ll_tools_wordset_buttons_shortcode_stale_key($atts, 'll_wordset_buttons');
        $this->assertSame($anonymous_html, get_transient($anonymous_exact_key));
        $this->assertSame($anonymous_html, ll_tools_wordset_buttons_shortcode_stale_get($public_lkg_key));
        delete_transient($public_lkg_key);
        $this->assertSame('', ll_tools_wordset_buttons_shortcode_stale_get($public_lkg_key));

        $unassigned_user_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($unassigned_user_id);
        $unassigned_html = do_shortcode('[ll_wordset_buttons]');
        $this->assertStringContainsString('Buttons LKG Public Wordset', $unassigned_html);
        $this->assertStringNotContainsString('Buttons LKG Private Wordset', $unassigned_html);

        wp_set_current_user($user_id);
        $private_scope_ids = ll_tools_wordset_button_normalize_wordset_ids([
            $public_wordset_id,
            $private_wordset_id,
        ]);
        $logged_in_generation = ll_tools_wordset_button_counts_generation_key(
            $private_scope_ids,
            ll_tools_wordset_button_quiz_min_word_count()
        );
        $one_pair = static function (): int {
            return 1;
        };
        add_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $one_pair);
        try {
            $incomplete_html = do_shortcode('[ll_wordset_buttons]');
            $scheduled_at = wp_next_scheduled(
                'll_tools_refresh_wordset_button_lesson_counts',
                [$private_scope_ids, $user_id]
            );
        } finally {
            remove_filter('ll_tools_wordset_buttons_shortcode_eligibility_batch_size', $one_pair);
        }

        $this->assertNotSame($anonymous_generation, $logged_in_generation, 'Authorization-specific count scopes must remain isolated.');
        $this->assertStringContainsString('Buttons LKG Public Wordset', $incomplete_html);
        $this->assertStringContainsString('Buttons LKG Private Wordset', $incomplete_html);
        $this->assertStringContainsString('ll-wordset-buttons-shortcode__button--private', $incomplete_html);
        $this->assertStringContainsString('data-ll-wordset-buttons-navigation', $incomplete_html);
        $this->assertStringContainsString('data-ll-wordset-card-state="hydrating"', $incomplete_html);
        $this->assertStringContainsString('ll-wordset-buttons-shortcode__count--loading', $incomplete_html);
        $this->assertStringNotContainsString('1 lesson', $incomplete_html);
        $this->assertStringNotContainsString($anonymous_html, $incomplete_html);
        $this->assertStringContainsString('data-ll-wordset-buttons-refresh', $incomplete_html);
        $this->assertIsInt($scheduled_at);

        wp_set_current_user(0);
        ll_tools_refresh_wordset_button_lesson_counts($private_scope_ids, $user_id);
        $this->assertSame(0, get_current_user_id(), 'The cron worker must restore its prior authorization context.');

        wp_set_current_user($user_id);
        $complete_html = do_shortcode('[ll_wordset_buttons]');
        $this->assertStringContainsString('Buttons LKG Public Wordset', $complete_html);
        $this->assertStringContainsString('Buttons LKG Private Wordset', $complete_html);
        $this->assertStringContainsString('2 lessons', $complete_html);
        $this->assertFalse(wp_next_scheduled(
            'll_tools_refresh_wordset_button_lesson_counts',
            [$private_scope_ids, $user_id]
        ));
        wp_set_current_user(0);
    }

    public function test_count_builder_schema_rotates_the_generation_key(): void
    {
        wp_set_current_user(0);
        $wordset_ids = [19, 7, 19];
        $minimum = 5;
        $current_generation = ll_tools_wordset_button_counts_generation_key($wordset_ids, $minimum);
        $next_schema = static function (): int {
            return 3;
        };

        add_filter('ll_tools_wordset_buttons_shortcode_count_builder_schema', $next_schema);
        try {
            $next_generation = ll_tools_wordset_button_counts_generation_key($wordset_ids, $minimum);
        } finally {
            remove_filter('ll_tools_wordset_buttons_shortcode_count_builder_schema', $next_schema);
        }

        $this->assertNotSame($current_generation, $next_generation);
    }

    public function test_count_generation_separates_users_with_the_same_wordset_ids(): void
    {
        $first_user_id = self::factory()->user->create(['role' => 'subscriber']);
        $second_user_id = self::factory()->user->create(['role' => 'subscriber']);
        $wordset_ids = [19, 7];

        wp_set_current_user($first_user_id);
        $first_generation = ll_tools_wordset_button_counts_generation_key($wordset_ids, 5);
        wp_set_current_user($second_user_id);
        $second_generation = ll_tools_wordset_button_counts_generation_key($wordset_ids, 5);
        wp_set_current_user(0);

        $this->assertNotSame(
            $first_generation,
            $second_generation,
            'Private-category grants can differ even when two users have the same visible wordset IDs.'
        );
    }

    public function test_completed_primary_phase_does_not_starve_budgeted_text_fallback(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Fallback Resume Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $category_id = $this->createCustomLessonCategoryForWordset(
            $wordset_id,
            'Buttons Fallback Resume Lesson',
            $this->quizMinWordCount(),
            false,
            'text_title',
            'audio'
        );
        $raw_query_count = 0;
        $capture_raw_query = static function (string $sql) use (&$raw_query_count): string {
            if (strpos($sql, 'SELECT DISTINCT p.ID') !== false && strpos($sql, "p.post_type = 'words'") !== false) {
                $raw_query_count++;
            }
            return $sql;
        };
        $one_query = static function (): int {
            return 1;
        };
        $ten_rows = static function (): int {
            return 10;
        };

        add_filter('query', $capture_raw_query);
        add_filter('ll_tools_wordset_buttons_shortcode_raw_query_budget', $one_query);
        add_filter('ll_tools_wordset_buttons_shortcode_raw_row_budget', $ten_rows);
        try {
            $resume_context = [
                'schema' => 1,
                'enabled' => true,
                'budget' => [
                    'max_raw_queries' => 1,
                    'max_raw_rows' => 10,
                    'raw_queries_used' => 0,
                    'raw_rows_used' => 0,
                ],
            ];
            $first_complete = true;
            $first_result = ll_can_category_generate_quiz(
                $category_id,
                $this->quizMinWordCount(),
                [$wordset_id],
                $first_complete,
                $resume_context
            );
            $first_query_count = $raw_query_count;

            $resume_context['budget'] = [
                'max_raw_queries' => 1,
                'max_raw_rows' => 10,
                'raw_queries_used' => 0,
                'raw_rows_used' => 0,
            ];
            $second_complete = true;
            $second_result = ll_can_category_generate_quiz(
                $category_id,
                $this->quizMinWordCount(),
                [$wordset_id],
                $second_complete,
                $resume_context
            );
            $second_query_count = $raw_query_count;

            $third_complete = true;
            $third_result = ll_can_category_generate_quiz(
                $category_id,
                $this->quizMinWordCount(),
                [$wordset_id],
                $third_complete
            );
            $third_query_count = $raw_query_count;
        } finally {
            remove_filter('ll_tools_wordset_buttons_shortcode_raw_row_budget', $ten_rows);
            remove_filter('ll_tools_wordset_buttons_shortcode_raw_query_budget', $one_query);
            remove_filter('query', $capture_raw_query);
        }

        $this->assertFalse($first_result);
        $this->assertFalse($first_complete);
        $this->assertTrue((bool) ($resume_context['phases']['primary']['source_complete'] ?? false));
        $this->assertSame(1, $first_query_count);
        $this->assertTrue($second_result);
        $this->assertTrue($second_complete);
        $this->assertSame(2, $second_query_count);
        $this->assertTrue($third_result);
        $this->assertTrue($third_complete);
        $this->assertSame(2, $third_query_count);
    }

    public function test_epoch_change_after_pair_scan_rejects_the_stale_generation(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Epoch Race Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $first_lesson_id = $this->createPublishedLessonForWordset($wordset_id, 'Buttons Epoch Race Lesson A');
        $second_lesson_id = $this->createPublishedLessonForWordset($wordset_id, 'Buttons Epoch Race Lesson B');
        $first_category_id = (int) get_post_meta($first_lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
        $second_category_id = (int) get_post_meta($second_lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);

        $minimum = ll_tools_wordset_button_quiz_min_word_count();
        $old_generation = ll_tools_wordset_button_counts_generation_key([$wordset_id], $minimum);
        $old_state_key = ll_tools_wordset_button_counts_state_key($old_generation);
        $old_exact_key = ll_tools_wordset_buttons_shortcode_cache_key(
            ['class' => '', 'hide_empty' => '0'],
            'll_wordset_buttons'
        );
        $scanned_pairs = [];
        $bumped = false;
        $bump_after_first_scan = static function (
            int $scanned_wordset_id,
            int $scanned_category_id
        ) use (&$scanned_pairs, &$bumped, $wordset_id): void {
            $scanned_pairs[] = $scanned_wordset_id . ':' . $scanned_category_id;
            if (!$bumped) {
                $bumped = true;
                ll_tools_bump_category_cache_version([$scanned_category_id], [$wordset_id], true);
            }
        };

        add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $bump_after_first_scan, 10, 2);
        try {
            $stale_worker_html = $this->renderAdvancingWordsetButtons();
            $new_generation = ll_tools_wordset_button_counts_generation_key([$wordset_id], $minimum);
            $new_state_key = ll_tools_wordset_button_counts_state_key($new_generation);
            $new_exact_key = ll_tools_wordset_buttons_shortcode_cache_key(
                ['class' => '', 'hide_empty' => '0'],
                'll_wordset_buttons'
            );
            $recovered_html = $this->renderAdvancingWordsetButtons();
        } finally {
            remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $bump_after_first_scan, 10);
        }

        $this->assertTrue($bumped);
        $this->assertStringContainsString('ll-wordset-buttons-shortcode--loading', $stale_worker_html);
        $this->assertStringNotContainsString('Buttons Epoch Race Wordset', $stale_worker_html);
        $this->assertStringNotContainsString('ll-wordset-buttons-shortcode__button', $stale_worker_html);
        $this->assertNotSame($old_generation, $new_generation);
        $this->assertNotSame($old_exact_key, $new_exact_key);
        $this->assertNull(ll_tools_get_wordset_button_count_state($old_state_key));
        $this->assertFalse(get_transient($old_exact_key));
        $this->assertStringContainsString('Buttons Epoch Race Wordset', $recovered_html);
        $this->assertStringContainsString('2 lessons', $recovered_html);
        $this->assertIsArray(ll_tools_get_wordset_button_count_state($new_state_key));
        $this->assertIsString(get_transient($new_exact_key));
        $this->assertSame($wordset_id . ':' . $first_category_id, $scanned_pairs[0] ?? '');
        $this->assertContains($wordset_id . ':' . $second_category_id, $scanned_pairs);
        $scan_counts = array_count_values($scanned_pairs);
        $this->assertGreaterThanOrEqual(2, (int) ($scan_counts[$scanned_pairs[0] ?? ''] ?? 0));
    }

    public function test_purge_fences_a_stale_writer_that_already_loaded_state(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Stale Writer Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $minimum = ll_tools_wordset_button_quiz_min_word_count();
        $generation = ll_tools_wordset_button_counts_generation_key([$wordset_id], $minimum);
        $state_key = ll_tools_wordset_button_counts_state_key($generation);

        $state = [
            'schema' => 2,
            'generation' => $generation,
            'wordset_ids' => [$wordset_id],
            'min_word_count' => $minimum,
            'lesson_cursor_id' => 0,
            'counts' => [$wordset_id => 0],
            'seen_pairs' => [],
            'active_pair' => [],
            'attempts' => 0,
            'next_retry_at' => 0,
            'last_failure_reason' => '',
            'complete' => false,
            'revision' => 0,
        ];

        $first_token = ll_tools_acquire_wordset_button_count_lock($state_key);
        $this->assertNotSame('', $first_token);
        try {
            $this->assertTrue(ll_tools_store_wordset_button_count_state($state_key, $state, null, $first_token));
        } finally {
            ll_tools_release_wordset_button_count_lock($state_key, $first_token);
        }

        $second_token = ll_tools_acquire_wordset_button_count_lock($state_key);
        $this->assertNotSame('', $second_token);
        $expected_state = ll_tools_get_wordset_button_count_state($state_key);
        $this->assertIsArray($expected_state);
        $next_state = $expected_state;
        $next_state['lesson_cursor_id'] = 123;
        $this->assertSame(
            $generation,
            ll_tools_wordset_button_counts_generation_key([$wordset_id], $minimum),
            'The stale worker has passed its earlier generation check.'
        );

        ll_tools_purge_wordset_buttons_shortcode_cache();
        $write_succeeded = ll_tools_store_wordset_button_count_state(
            $state_key,
            $next_state,
            $expected_state,
            $second_token
        );

        $this->assertFalse($write_succeeded);
        $this->assertNotSame($generation, ll_tools_wordset_button_counts_generation_key([$wordset_id], $minimum));
        $this->assertFalse(get_option($state_key, false));
        $this->assertFalse(get_option(ll_tools_wordset_button_count_lock_option($state_key), false));
    }

    public function test_audio_content_change_preserves_other_count_scopes_without_reusing_affected_counts(): void
    {
        wp_set_current_user(0);
        $changed_term = wp_insert_term('Buttons Changed Audio Scope', 'wordset');
        $other_term = wp_insert_term('Buttons Unchanged Audio Scope', 'wordset');
        $this->assertIsArray($changed_term);
        $this->assertIsArray($other_term);
        $changed_id = (int) $changed_term['term_id'];
        $other_id = (int) $other_term['term_id'];
        $this->createPublishedLessonForWordset($changed_id, 'Buttons Changed Audio Lesson');
        $this->createPublishedLessonForWordset($other_id, 'Buttons Unchanged Audio Lesson');
        // Wordset assignment may isolate the helper's legacy lesson category.
        // Select the fixture word by its exact wordset rather than that source ID.
        $word_ids = get_posts([
            'post_type' => 'words',
            'post_status' => 'publish',
            'fields' => 'ids',
            'posts_per_page' => 1,
            'tax_query' => [['taxonomy' => 'wordset', 'field' => 'term_id', 'terms' => [$changed_id]]],
        ]);
        $this->assertNotEmpty($word_ids);
        $audio_ids = get_posts([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => (int) $word_ids[0],
            'fields' => 'ids',
            'posts_per_page' => 1,
        ]);
        $this->assertNotEmpty($audio_ids);

        $minimum = ll_tools_wordset_button_quiz_min_word_count();
        $generations = [];
        $states = [];
        foreach ([$changed_id, $other_id] as $wordset_id) {
            $complete = false;
            for ($attempt = 0; $attempt < 100 && !$complete; $attempt++) {
                $counts = ll_tools_get_wordset_button_lesson_counts_bounded([$wordset_id], $complete);
            }
            $this->assertTrue($complete);
            $this->assertSame(1, $counts[$wordset_id] ?? 0);
            $generations[$wordset_id] = ll_tools_wordset_button_counts_generation_key([$wordset_id], $minimum);
            $key = ll_tools_wordset_button_counts_state_key($generations[$wordset_id]);
            $states[$wordset_id] = ll_tools_get_wordset_button_count_state($key);
        }
        $buttons_epoch = ll_tools_wordset_buttons_shortcode_generation_epoch();
        $old_changed_key = ll_tools_wordset_button_counts_state_key($generations[$changed_id]);
        $old_other_key = ll_tools_wordset_button_counts_state_key($generations[$other_id]);
        $token = ll_tools_acquire_wordset_button_count_lock($old_changed_key);
        $this->assertNotSame('', $token);
        ll_tools_reset_wordset_buttons_shortcode_cache_purge_once_state();
        try {
            update_post_meta((int) $audio_ids[0], 'audio_file_path', '/wp-content/uploads/changed-scope.mp3');

            $this->assertSame($buttons_epoch, ll_tools_wordset_buttons_shortcode_generation_epoch());
            $this->assertNotSame($generations[$changed_id], ll_tools_wordset_button_counts_generation_key([$changed_id], $minimum));
            $this->assertSame($generations[$other_id], ll_tools_wordset_button_counts_generation_key([$other_id], $minimum));
            $this->assertSame($states[$other_id], ll_tools_get_wordset_button_count_state($old_other_key));
            $this->assertSame($states[$changed_id], ll_tools_get_wordset_button_count_state($old_changed_key));

            $scanned_pairs = [];
            $capture = static function ($wordset_id, $category_id) use (&$scanned_pairs): void {
                $scanned_pairs[] = [(int) $wordset_id, (int) $category_id];
            };
            add_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture, 10, 2);
            try {
                $complete = false;
                $this->assertSame([$other_id => 1], ll_tools_get_wordset_button_lesson_counts_bounded([$other_id], $complete));
                $this->assertTrue($complete);
                $this->assertSame([], $scanned_pairs);
                $affected_complete = true;
                $retry_ms = 0;
                $this->assertSame([], ll_tools_get_wordset_button_lesson_counts_bounded([$changed_id], $affected_complete, $retry_ms, false));
                $this->assertFalse($affected_complete, 'A retained old state must not become the current affected count.');
            } finally {
                remove_action('ll_tools_wordset_buttons_shortcode_eligibility_pair_scanned', $capture, 10);
            }

            $candidate = $states[$changed_id];
            $candidate['lesson_cursor_id'] = (int) $candidate['lesson_cursor_id'] + 1;
            $this->assertFalse(ll_tools_store_wordset_button_count_state($old_changed_key, $candidate, $states[$changed_id], $token));
        } finally {
            ll_tools_release_wordset_button_count_lock($old_changed_key, $token);
        }

        // An incomplete mutation scope must still rotate every scoped signature.
        ll_tools_bump_quiz_content_cache_epoch([], false);
        $this->assertNotSame($generations[$other_id], ll_tools_wordset_button_counts_generation_key([$other_id], $minimum));
        $this->assertSame($states[$other_id], ll_tools_get_wordset_button_count_state($old_other_key));
        $complete = true;
        $retry_ms = 0;
        $this->assertSame([], ll_tools_get_wordset_button_lesson_counts_bounded([$other_id], $complete, $retry_ms, false));
        $this->assertFalse($complete);
    }

    public function test_content_purge_does_not_suppress_later_structural_purge(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Content Then Structure', 'wordset');
        $this->assertIsArray($term);
        $wordset_id = (int) $term['term_id'];
        $this->createPublishedLessonForWordset($wordset_id, 'Buttons Content Then Structure Lesson');
        $this->warmCurrentWordsetButtonCounts();
        $generation = ll_tools_wordset_button_counts_generation_key([$wordset_id], $this->quizMinWordCount());
        $key = ll_tools_wordset_button_counts_state_key($generation);
        // Materialize this exact single-wordset scope as well as the full catalog.
        $complete = false;
        for ($attempt = 0; $attempt < 100 && !$complete; $attempt++) {
            ll_tools_get_wordset_button_lesson_counts_bounded([$wordset_id], $complete);
        }
        $this->assertTrue($complete);
        $this->assertIsArray(get_option($key, null));
        $html_key = ll_tools_wordset_buttons_shortcode_cache_key(['class' => '', 'hide_empty' => '0'], 'll_wordset_buttons');
        ll_tools_wordset_buttons_shortcode_cache_set($html_key, '<div>exact html</div>');
        ll_tools_reset_wordset_buttons_shortcode_cache_purge_once_state();

        ll_tools_purge_wordset_buttons_shortcode_content_cache_once();
        $this->assertFalse(get_transient($html_key));
        $this->assertIsArray(get_option($key, null));
        $this->assertSame($generation, ll_tools_wordset_button_counts_generation_key([$wordset_id], $this->quizMinWordCount()));

        ll_tools_bump_category_cache_epoch([$wordset_id]);
        $this->assertNotSame($generation, ll_tools_wordset_button_counts_generation_key([$wordset_id], $this->quizMinWordCount()));
        $this->assertFalse(get_option($key, false));
    }

    public function test_state_registry_evicts_old_state_and_paired_lock_options(): void
    {
        $state_keys = [];
        $lock_keys = [];
        for ($index = 1; $index <= 51; $index++) {
            $state_key = 'll_ws_button_counts_registry_' . $index;
            $lock_key = ll_tools_wordset_button_count_lock_option($state_key);
            add_option($state_key, [
                'index' => $index,
                'expires_at' => time() + HOUR_IN_SECONDS,
            ], '', 'no');
            add_option($lock_key, 'token-' . $index . '|' . (time() + 60), '', 'no');
            ll_tools_wordset_buttons_shortcode_record_lock_key($lock_key);
            ll_tools_wordset_buttons_shortcode_record_state_key($state_key);
            $state_keys[] = $state_key;
            $lock_keys[] = $lock_key;
        }

        $registered_states = get_option('ll_tools_wordset_buttons_shortcode_state_keys', []);
        $registered_locks = get_option('ll_tools_wordset_buttons_shortcode_lock_keys', []);
        $this->assertIsArray($registered_states);
        $this->assertIsArray($registered_locks);
        $this->assertCount(50, $registered_states);
        $this->assertLessThanOrEqual(50, count($registered_locks));
        $this->assertNotContains($state_keys[0], $registered_states);
        $this->assertFalse(get_option($state_keys[0], false));
        $this->assertFalse(get_option($lock_keys[0], false));
        $this->assertContains($state_keys[50], $registered_states);
        $this->assertIsArray(get_option($state_keys[50], false));
    }

    public function test_prompt_card_source_uses_budgeted_keyset_pages(): void
    {
        wp_set_current_user(0);
        $term = wp_insert_term('Buttons Prompt Page Wordset', 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));
        $wordset_id = (int) ($term['term_id'] ?? 0);
        $category_id = $this->createCustomLessonCategoryForWordset(
            $wordset_id,
            'Buttons Prompt Page Category',
            1,
            false,
            'audio',
            'text_title'
        );
        $word_ids = get_posts([
            'post_type' => 'words',
            'post_status' => 'publish',
            'fields' => 'ids',
            'posts_per_page' => 1,
            'tax_query' => [[
                'taxonomy' => 'wordset',
                'field' => 'term_id',
                'terms' => [$wordset_id],
            ]],
        ]);
        $word_id = (int) ($word_ids[0] ?? 0);
        $this->assertGreaterThan(0, $word_id);
        for ($index = 1; $index <= $this->quizMinWordCount(); $index++) {
            $this->createWordWithAudio(
                'Buttons Prompt Page Eligible Word ' . $index,
                'Buttons Prompt Page Eligible Translation ' . $index,
                $category_id,
                $wordset_id,
                'buttons-prompt-page-eligible-' . $index . '.mp3'
            );
        }

        $category_context = ll_tools_get_word_category_query_context($category_id);
        $category_context = ll_tools_remap_word_category_query_context_for_wordset($category_context, [$wordset_id]);
        $scoped_category_id = (int) ($category_context['term_id'] ?? $category_id);
        $prompt_category_ids = array_values(array_unique(array_filter([$category_id, $scoped_category_id])));
        $prompt_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE')
            ? (string) LL_TOOLS_PROMPT_CARD_POST_TYPE
            : 'll_prompt_card';
        for ($index = 1; $index <= 25; $index++) {
            $prompt_card_id = self::factory()->post->create([
                'post_type' => $prompt_post_type,
                'post_status' => 'publish',
                'post_title' => 'Buttons Prompt Page Card ' . $index,
            ]);
            wp_set_post_terms($prompt_card_id, $prompt_category_ids, 'word-category', false);
            wp_set_post_terms($prompt_card_id, [$wordset_id], 'wordset', false);
            update_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY, $word_id);
        }

        $all_prompt_ids_complete = true;
        $all_prompt_ids = ll_tools_get_quiz_eligibility_prompt_card_id_batch(
            $scoped_category_id,
            [$wordset_id],
            0,
            100,
            $all_prompt_ids_complete
        );
        $this->assertTrue($all_prompt_ids_complete);
        $this->assertCount(25, $all_prompt_ids);

        $prompt_queries = [];
        $raw_query_count = 0;
        $capture_source_queries = static function (string $sql) use (&$prompt_queries, &$raw_query_count, $prompt_post_type): string {
            if (strpos($sql, 'SELECT DISTINCT p.ID') === false) {
                return $sql;
            }
            if (strpos($sql, "p.post_type = '" . $prompt_post_type . "'") !== false) {
                $prompt_queries[] = $sql;
            } elseif (strpos($sql, "p.post_type = 'words'") !== false) {
                $raw_query_count++;
            }
            return $sql;
        };
        add_filter('query', $capture_source_queries);
        try {
            $resume_context = [
                'schema' => 1,
                'enabled' => true,
                'phases' => [],
            ];
            $query_deltas = [];
            $prompt_cursors = [];
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $before_prompt = count($prompt_queries);
                $before_raw = $raw_query_count;
                $resume_context['budget'] = [
                    'max_raw_queries' => 1,
                    'max_raw_rows' => 10,
                    'raw_queries_used' => 0,
                    'raw_rows_used' => 0,
                    'max_prompt_queries' => 1,
                    'max_prompt_cards' => 10,
                    'prompt_queries_used' => 0,
                    'prompt_cards_used' => 0,
                ];
                $eligibility_complete = true;
                $can_generate = ll_can_category_generate_quiz(
                    $category_id,
                    $this->quizMinWordCount(),
                    [$wordset_id],
                    $eligibility_complete,
                    $resume_context
                );
                $query_deltas[] = [
                    'prompt' => count($prompt_queries) - $before_prompt,
                    'raw' => $raw_query_count - $before_raw,
                ];
                $prompt_cursors[] = (int) ($resume_context['phases']['primary']['prompt_cursor_id'] ?? 0);
                if ($eligibility_complete) {
                    break;
                }
            }
            $before_cached_prompt = count($prompt_queries);
            $before_cached_raw = $raw_query_count;
            $cached_complete = true;
            $cached_result = ll_can_category_generate_quiz(
                $category_id,
                $this->quizMinWordCount(),
                [$wordset_id],
                $cached_complete
            );
        } finally {
            remove_filter('query', $capture_source_queries);
        }

        $this->assertTrue($eligibility_complete);
        $this->assertTrue($can_generate);
        $this->assertCount(3, $prompt_queries);
        $this->assertSame(1, $raw_query_count);
        $this->assertGreaterThan(0, $prompt_cursors[0] ?? 0);
        $this->assertGreaterThan($prompt_cursors[0] ?? 0, $prompt_cursors[1] ?? 0);
        $this->assertSame(max($all_prompt_ids), $prompt_cursors[2] ?? 0);
        foreach ($query_deltas as $query_delta) {
            $this->assertLessThanOrEqual(1, (int) ($query_delta['prompt'] ?? 0));
            $this->assertLessThanOrEqual(1, (int) ($query_delta['raw'] ?? 0));
        }
        foreach ($prompt_queries as $sql) {
            $this->assertMatchesRegularExpression('/LIMIT\s+10\s*$/i', trim($sql));
        }
        $this->assertTrue($cached_complete);
        $this->assertTrue($cached_result);
        $this->assertSame($before_cached_prompt, count($prompt_queries));
        $this->assertSame($before_cached_raw, $raw_query_count);
    }

    public function test_resumable_non_sign_count_preserves_raw_prompt_support_words(): void
    {
        wp_set_current_user(0);
        $wordset_term = wp_insert_term('Buttons Prompt Support Wordset', 'wordset');
        $this->assertIsArray($wordset_term);
        $this->assertFalse(is_wp_error($wordset_term));
        $wordset_id = (int) ($wordset_term['term_id'] ?? 0);
        $category_id = $this->createCustomLessonCategoryForWordset(
            $wordset_id,
            'Buttons Prompt Support Category',
            0,
            true,
            'audio',
            'text_title'
        );

        $word_ids = [];
        for ($index = 1; $index <= $this->quizMinWordCount(); $index++) {
            $word_ids[] = $this->createWordWithAudio(
                'Buttons Prompt Support Word ' . $index,
                'Buttons Prompt Support Translation ' . $index,
                $category_id,
                $wordset_id,
                'buttons-prompt-support-' . $index . '.mp3'
            );
        }
        $this->assertGreaterThanOrEqual(2, count($word_ids));

        $category_context = ll_tools_get_word_category_query_context($category_id);
        $category_context = ll_tools_remap_word_category_query_context_for_wordset($category_context, [$wordset_id]);
        $scoped_category_id = (int) ($category_context['term_id'] ?? $category_id);
        $prompt_category_ids = array_values(array_unique(array_filter([$category_id, $scoped_category_id])));
        $prompt_post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE')
            ? (string) LL_TOOLS_PROMPT_CARD_POST_TYPE
            : 'll_prompt_card';
        $prompt_card_id = self::factory()->post->create([
            'post_type' => $prompt_post_type,
            'post_status' => 'publish',
            'post_title' => 'Buttons Prompt Support Card',
        ]);
        wp_set_post_terms($prompt_card_id, $prompt_category_ids, 'word-category', false);
        wp_set_post_terms($prompt_card_id, [$wordset_id], 'wordset', false);
        update_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY, $word_ids[0]);
        update_post_meta($prompt_card_id, LL_TOOLS_PROMPT_CARD_WRONG_ANSWER_WORD_IDS_META_KEY, [$word_ids[1]]);

        $category_term = get_term($category_id, 'word-category');
        $this->assertInstanceOf(WP_Term::class, $category_term);
        $config = ll_tools_get_category_quiz_config($category_term);
        $default_complete = true;
        $default_count = ll_get_words_by_category_count(
            $category_term,
            'text_title',
            [$wordset_id],
            $config,
            $default_complete,
            $this->quizMinWordCount()
        );

        $resume_context = [
            'schema' => 1,
            'enabled' => true,
            'phases' => [],
            'budget' => [
                'max_prompt_queries' => 1,
                'max_prompt_cards' => 10,
                'prompt_queries_used' => 0,
                'prompt_cards_used' => 0,
                'max_raw_queries' => 1,
                'max_raw_rows' => 10,
                'raw_queries_used' => 0,
                'raw_rows_used' => 0,
            ],
        ];
        $resumable_complete = true;
        $resumable_count = ll_get_words_by_category_count(
            $category_term,
            'text_title',
            [$wordset_id],
            $config,
            $resumable_complete,
            $this->quizMinWordCount(),
            $resume_context
        );

        $this->assertTrue($default_complete);
        $this->assertSame($this->quizMinWordCount(), $default_count);
        $this->assertTrue($resumable_complete);
        $this->assertSame($default_count, $resumable_count);
        $this->assertArrayNotHasKey('prompt_support_ids', $resume_context['phases']['primary'] ?? []);
        $this->assertContains($word_ids[1], $resume_context['phases']['primary']['seen_ids'] ?? []);

        $legacy_seen_ids = array_values(array_filter($word_ids, static function (int $word_id) use ($word_ids): bool {
            return $word_id !== $word_ids[1];
        }));
        $legacy_resume_context = [
            'schema' => 1,
            'enabled' => true,
            'phases' => [
                'primary' => [
                    'schema' => 1,
                    'count' => count($legacy_seen_ids),
                    'seen_ids' => $legacy_seen_ids,
                    'prompt_cursor_id' => $prompt_card_id,
                    'prompt_source_complete' => true,
                    'raw_cursor_id' => max($word_ids),
                    'source_complete' => true,
                    'prompt_support_ids' => [$word_ids[0], $word_ids[1]],
                ],
            ],
            'budget' => [
                'max_prompt_queries' => 1,
                'max_prompt_cards' => 10,
                'prompt_queries_used' => 0,
                'prompt_cards_used' => 0,
                'max_raw_queries' => 1,
                'max_raw_rows' => 10,
                'raw_queries_used' => 0,
                'raw_rows_used' => 0,
            ],
        ];
        $legacy_complete = true;
        $legacy_count = ll_get_words_by_category_count(
            $category_term,
            'text_title',
            [$wordset_id],
            $config,
            $legacy_complete,
            $this->quizMinWordCount(),
            $legacy_resume_context
        );

        $this->assertTrue($legacy_complete);
        $this->assertSame($this->quizMinWordCount(), $legacy_count);
        $this->assertArrayNotHasKey('prompt_support_ids', $legacy_resume_context['phases']['primary'] ?? []);
        $this->assertContains($word_ids[1], $legacy_resume_context['phases']['primary']['seen_ids'] ?? []);
    }

    private function warmCurrentWordsetButtonCounts(bool $hide_empty = false): void
    {
        $terms_complete = true;
        $terms = ll_tools_get_wordset_button_visible_terms($hide_empty, $terms_complete);
        $this->assertTrue($terms_complete);

        $wordset_ids = ll_tools_wordset_button_normalize_wordset_ids(
            wp_list_pluck($terms, 'term_id')
        );
        $complete = empty($wordset_ids);
        $retry_after_ms = 0;
        for ($attempt = 0; $attempt < 100 && !$complete; $attempt++) {
            ll_tools_get_wordset_button_lesson_counts_bounded(
                $wordset_ids,
                $complete,
                $retry_after_ms,
                true
            );
        }

        $this->assertTrue($complete, 'Expected the bounded wordset-button count generation to complete.');
    }

    private function renderAdvancingWordsetButtons(
        array $atts = ['class' => '', 'hide_empty' => '0'],
        string $tag = 'll_wordset_buttons'
    ): string {
        $complete = true;
        $retry_after_ms = 0;
        return ll_tools_wordset_buttons_shortcode_render(
            $atts,
            $tag,
            true,
            $complete,
            $retry_after_ms,
            true
        );
    }

    /**
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    private function runWordsetButtonsStatusAjax(array $post, string $remote_addr): array
    {
        $token = isset($post['token']) && is_string($post['token'])
            ? trim((string) $post['token'])
            : '';
        if ($token !== '' && function_exists('ll_tools_wordset_buttons_shortcode_verify_status_token')) {
            $scope_error = '';
            $scope = ll_tools_wordset_buttons_shortcode_verify_status_token($token, $scope_error);
            if (is_array($scope)) {
                $identifier = ll_tools_wordset_buttons_navigation_manifest_key(
                    (array) ($scope['atts'] ?? []),
                    (string) ($scope['tag'] ?? 'll_wordset_buttons')
                );
                $this->publicWorkerAdmissionKeys[$identifier] = true;
            }
        }

        $original_post = $_POST;
        $original_request = $_REQUEST;
        $had_remote_addr = array_key_exists('REMOTE_ADDR', $_SERVER);
        $original_remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;

        $die_handler = static function (): void {
            throw new RuntimeException('wp_die');
        };
        $die_filter = static function () use ($die_handler) {
            return $die_handler;
        };
        $doing_ajax_filter = static function (): bool {
            return true;
        };
        $_POST = $post;
        $_REQUEST = $post;
        $_SERVER['REMOTE_ADDR'] = $remote_addr;
        add_filter('wp_die_handler', $die_filter);
        add_filter('wp_die_ajax_handler', $die_filter);
        add_filter('wp_doing_ajax', $doing_ajax_filter);

        ob_start();
        try {
            ll_tools_wordset_buttons_shortcode_status_ajax();
            $this->fail('Expected wp_die to be called.');
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_handler', $die_filter);
            remove_filter('wp_die_ajax_handler', $die_filter);
            remove_filter('wp_doing_ajax', $doing_ajax_filter);
            $_POST = $original_post;
            $_REQUEST = $original_request;
            if ($had_remote_addr) {
                $_SERVER['REMOTE_ADDR'] = $original_remote_addr;
            } else {
                unset($_SERVER['REMOTE_ADDR']);
            }
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected JSON response payload.');

        return $decoded;
    }

    private function countScheduledWordsetButtonRefreshes(array $wordset_ids, int $user_id): int
    {
        $count = 0;
        foreach ((array) _get_cron_array() as $hooks) {
            foreach ((array) ($hooks['ll_tools_refresh_wordset_button_lesson_counts'] ?? []) as $event) {
                if (($event['args'] ?? null) === [$wordset_ids, $user_id]) {
                    $count++;
                }
            }
        }
        return $count;
    }

    private function createOwnedLessonCategory(int $wordset_id, string $title): int
    {
        $category = ll_tools_create_new_wordset_category($title, $wordset_id);
        $this->assertIsInt($category);
        update_term_meta($category, 'll_quiz_prompt_type', 'audio');
        update_term_meta($category, 'll_quiz_option_type', 'text_title');
        for ($i = 1; $i <= $this->quizMinWordCount(); $i++) {
            $this->createWordWithAudio("$title $i", "Meaning $i", $category, $wordset_id, "added-$i.mp3");
        }
        return $category;
    }

    private function createPublishedLessonForWordset(int $wordset_id, string $title): int
    {
        $category_id = $this->createLessonCategoryForWordset($wordset_id, $title, $this->quizMinWordCount());
        return $this->createLessonPostForWordsetCategory($wordset_id, $category_id, $title);
    }

    private function createUnquizzablePublishedLessonForWordset(int $wordset_id, string $title): int
    {
        $category_id = $this->createLessonCategoryForWordset($wordset_id, $title, max(0, $this->quizMinWordCount() - 1));
        return $this->createLessonPostForWordsetCategory($wordset_id, $category_id, $title);
    }

    private function createPreviewOnlyLessonForWordset(int $wordset_id, string $title): int
    {
        $category_id = $this->createLessonCategoryForWordset($wordset_id, $title, $this->quizMinWordCount());
        $lesson_id = $this->createLessonPostForWordsetCategory($wordset_id, $category_id, $title);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_PREVIEW_ONLY_META, '1');

        return $lesson_id;
    }

    private function createLessonPostForWordsetCategory(int $wordset_id, int $category_id, string $title): int
    {
        $lesson_id = self::factory()->post->create([
            'post_type' => 'll_vocab_lesson',
            'post_status' => 'publish',
            'post_title' => $title,
        ]);

        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, (string) $wordset_id);
        update_post_meta($lesson_id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, (string) $category_id);

        return (int) $lesson_id;
    }

    private function createLessonCategoryForWordset(int $wordset_id, string $title, int $word_count): int
    {
        return $this->createCustomLessonCategoryForWordset(
            $wordset_id,
            $title,
            $word_count,
            true,
            'audio',
            'text_title'
        );
    }

    private function createCustomLessonCategoryForWordset(
        int $wordset_id,
        string $title,
        int $word_count,
        bool $with_audio,
        string $prompt_type,
        string $option_type
    ): int
    {
        $term = wp_insert_term($title . ' Category ' . wp_generate_password(4, false), 'word-category');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));

        $category_id = (int) ($term['term_id'] ?? 0);
        $this->assertGreaterThan(0, $category_id);

        update_term_meta($category_id, 'll_quiz_prompt_type', $prompt_type);
        update_term_meta($category_id, 'll_quiz_option_type', $option_type);

        for ($index = 1; $index <= $word_count; $index++) {
            if ($with_audio) {
                $this->createWordWithAudio(
                    $title . ' Word ' . $index,
                    $title . ' Translation ' . $index,
                    $category_id,
                    $wordset_id,
                    sanitize_title($title) . '-' . $index . '.mp3'
                );
            } else {
                $this->createWordWithoutAudio(
                    $title . ' Word ' . $index,
                    $title . ' Translation ' . $index,
                    $category_id,
                    $wordset_id
                );
            }
        }

        return $category_id;
    }

    private function createWordWithAudio(string $title, string $translation, int $category_id, int $wordset_id, string $audio_file_name): int
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title . ' ' . wp_generate_password(4, false),
        ]);

        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', $translation);

        $audio_post_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'Audio ' . $title,
        ]);
        update_post_meta($audio_post_id, 'audio_file_path', '/wp-content/uploads/' . $audio_file_name);

        return (int) $word_id;
    }

    private function createWordWithoutAudio(
        string $title,
        string $translation,
        int $category_id,
        int $wordset_id
    ): int {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title . ' ' . wp_generate_password(4, false),
        ]);

        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        update_post_meta($word_id, 'word_translation', $translation);

        return (int) $word_id;
    }

    private function quizMinWordCount(): int
    {
        $min_word_count = defined('LL_TOOLS_MIN_WORDS_PER_QUIZ')
            ? (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ)
            : 5;

        return max(1, $min_word_count);
    }

    private function createImageAttachment(string $filename): int
    {
        $bytes = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($bytes);

        $upload = wp_upload_bits($filename, null, $bytes);
        $this->assertIsArray($upload);
        $this->assertSame('', (string) ($upload['error'] ?? ''));

        $file_path = (string) ($upload['file'] ?? '');
        $this->assertNotSame('', $file_path);
        $this->assertFileExists($file_path);

        $filetype = wp_check_filetype(basename($file_path), null);
        $attachment_id = wp_insert_attachment([
            'post_mime_type' => (string) ($filetype['type'] ?? 'image/png'),
            'post_title' => preg_replace('/\.[^.]+$/', '', basename($file_path)),
            'post_content' => '',
            'post_status' => 'inherit',
        ], $file_path);

        $this->assertIsInt($attachment_id);
        $this->assertGreaterThan(0, $attachment_id);

        $metadata = function_exists('wp_generate_attachment_metadata')
            ? wp_generate_attachment_metadata($attachment_id, $file_path)
            : [];
        if (is_array($metadata) && !empty($metadata)) {
            wp_update_attachment_metadata($attachment_id, $metadata);
        }

        $relative_path = function_exists('_wp_relative_upload_path')
            ? (string) _wp_relative_upload_path($file_path)
            : '';
        if ($relative_path === '') {
            $relative_path = ltrim((string) wp_normalize_path($file_path), '/');
        }
        update_post_meta($attachment_id, '_wp_attached_file', $relative_path);

        return (int) $attachment_id;
    }
}
