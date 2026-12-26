<?php
declare(strict_types=1);

final class ChildProfileContentTest extends LL_Tools_TestCase {
    public function test_both_child_ranges_hide_mature_categories_and_words_shared_with_visible_lessons(): void {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $older = self::factory()->user->create(['role' => 'subscriber']);
        $younger = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $older));
        $this->assertTrue(ll_tools_family_link_child($parent, $younger));
        $this->assertFalse(is_wp_error(ll_tools_family_set_child_age_range($parent, $younger, '0-4')));

        $outdoors = self::factory()->term->create(['taxonomy' => 'word-category']);
        $restricted = self::factory()->term->create(['taxonomy' => 'word-category']);
        $safe = self::factory()->post->create(['post_type' => 'words']);
        $shared = self::factory()->post->create(['post_type' => 'words']);
        $hidden = self::factory()->post->create(['post_type' => 'words']);
        $prompt = self::factory()->post->create(['post_type' => 'll_prompt_card']);
        update_post_meta($prompt, LL_TOOLS_PROMPT_CARD_PROMPT_IMAGE_WORD_ID_META_KEY, $hidden);
        wp_set_object_terms($safe, [$outdoors], 'word-category');
        wp_set_object_terms($shared, [$outdoors, $restricted], 'word-category');
        wp_set_object_terms($hidden, [$outdoors], 'word-category');
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['categories' => [$restricted], 'words' => [$hidden]]);

        $word_ids = [$safe, $shared, $hidden];
        $posts = array_map('get_post', $word_ids);
        $rows = [
            ['id' => $safe],
            ['id' => $shared],
            ['id' => $hidden],
            ['id' => $safe + 10000, 'answer_word_id' => $shared],
            ['id' => $safe + 10001, 'prompt_image_word_id' => $hidden],
            ['id' => $prompt, 'prompt_card_id' => $prompt, 'answer_word_id' => $safe],
        ];
        foreach ([$older, $younger] as $child) {
            wp_set_current_user($child);
            $this->assertSame([$safe], ll_tools_child_profile_filter_word_ids($word_ids));
            $this->assertSame([$safe], array_map('intval', wp_list_pluck(ll_tools_filter_viewable_vocab_posts($posts), 'ID')));
            $this->assertSame([['id' => $safe]], ll_tools_child_profile_filter_quiz_rows($rows));
            $this->assertTrue(ll_tools_user_can_view_category($outdoors));
            $this->assertFalse(ll_tools_user_can_view_category($restricted));
        }

        // The ordinary adult and guest readers keep the shared vocabulary unchanged.
        foreach ([$parent, 0] as $viewer) {
            wp_set_current_user($viewer);
            $this->assertSame($word_ids, ll_tools_child_profile_filter_word_ids($word_ids));
            $this->assertSame($rows, ll_tools_child_profile_filter_quiz_rows($rows));
            $this->assertTrue(ll_tools_user_can_view_category($restricted));
        }
    }

    public function test_younger_profiles_leave_the_progress_page_and_age_changes_invalidate_their_access_scope(): void {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $wordset_id = self::factory()->term->create(['taxonomy' => 'wordset']);
        $wordset = get_term($wordset_id, 'wordset');

        wp_set_current_user($child);
        set_query_var('ll_wordset_page', $wordset->slug);
        set_query_var('ll_wordset_view', 'progress');
        try {
            $older_signature = ll_tools_wordset_page_payload_access_signature($wordset_id, $child);
            $this->assertSame('', ll_tools_child_profile_blocked_page_destination());
            $this->assertFalse(is_wp_error(ll_tools_family_set_child_age_range($parent, $child, '0-4')));
            $this->assertNotSame($older_signature, ll_tools_wordset_page_payload_access_signature($wordset_id, $child));
            $this->assertSame(ll_tools_wordset_page_get_pretty_view_url($wordset), ll_tools_child_profile_blocked_page_destination());

            set_query_var('ll_wordset_view', 'games');
            $this->assertSame(ll_tools_wordset_page_get_pretty_view_url($wordset), ll_tools_child_profile_blocked_page_destination());
            $this->assertFalse(is_wp_error(ll_tools_family_set_child_age_range($parent, $child, '5+')));
            $this->assertSame('', ll_tools_child_profile_blocked_page_destination());
        } finally {
            set_query_var('ll_wordset_page', null);
            set_query_var('ll_wordset_view', null);
        }
    }

    public function test_site_footer_is_hidden_for_the_youngest_profiles_on_any_page(): void {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $page = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish']);
        $wordset = self::factory()->term->create_and_get(['taxonomy' => 'wordset']);

        $this->assertNotFalse(has_action('wp_head', 'll_tools_child_profile_render_young_styles'));
        $footer_css = static function (): string {
            ob_start();
            try {
                ll_tools_child_profile_render_young_styles();
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };

        wp_set_current_user($child);
        $this->assertFalse(is_wp_error(ll_tools_family_set_child_age_range($parent, $child, '0-4')));
        $this->go_to(get_permalink($page));
        $this->assertTrue(is_page($page));
        $this->assertFalse(ll_tools_request_needs_public_assets());
        ll_tools_maybe_enqueue_public_assets();
        $this->assertTrue(wp_script_is('ll-tools-public-viewport-guard', 'enqueued'));
        $ordinary_page_css = $footer_css();
        $this->assertStringContainsString('id="ll-tools-young-profile-ui-css"', $ordinary_page_css);
        $this->assertStringContainsString('#colophon', $ordinary_page_css);
        $this->assertStringContainsString('overscroll-behavior: none', $ordinary_page_css);
        $this->assertStringContainsString('touch-action: pan-x pan-y', $ordinary_page_css);
        $this->assertContains('ll-tools-young-profile', get_body_class());

        set_query_var('ll_wordset_page', $wordset->slug);
        $this->assertSame($ordinary_page_css, $footer_css());
        set_query_var('ll_wordset_page', null);

        foreach (['5-9', '10+'] as $age_range) {
            $this->assertFalse(is_wp_error(ll_tools_family_set_child_age_range($parent, $child, $age_range)));
            $this->assertSame('', $footer_css());
            $this->assertNotContains('ll-tools-young-profile', get_body_class());
        }

        foreach ([$parent, 0] as $viewer) {
            wp_set_current_user($viewer);
            $this->assertSame('', $footer_css());
            $this->assertNotContains('ll-tools-young-profile', get_body_class());
        }
    }
}
