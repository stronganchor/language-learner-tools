<?php
declare(strict_types=1);

final class LessonActivityPlacementTest extends LL_Tools_TestCase
{
    private const META = 'll_tools_lesson_activities';

    private function fixture(): int
    {
        require_once LL_TOOLS_BASE_PATH . 'includes/admin/lesson-activity-placement.php';
        $admin = wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $admin->add_cap('edit_wordsets');
        $id = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $category = (int) self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($category, $id);
        update_term_meta($id, self::META, [
            'map-labels' => ['map' => 'biblical-geography', 'categories' => [$category], 'extra' => 'preserve'],
            'family-tree' => ['categories' => [$category]],
            'future-game' => ['settings' => ['keep' => true]],
        ]);
        return $id;
    }

    private function editor(int $id): string
    {
        ob_start();
        ll_tools_render_lesson_activity_placement(get_term($id, 'wordset'));
        return (string) ob_get_clean();
    }

    private function request(int $id): array
    {
        $html = $this->editor($id);
        $this->assertSame(1, preg_match('/name="ll_activity_placement_nonce" value="([^"]+)"/', $html, $match));
        return [
            'action' => 'editedtag', 'taxonomy' => 'wordset', 'tag_ID' => (string) $id,
            '_wpnonce' => wp_create_nonce('update-tag_' . $id),
            'll_activity_placement_nonce' => $match[1],
            'll_activity_placement' => [
                'map-labels' => ['placement' => 'level-card', 'quiz_number' => '55.5'],
                'family-tree' => ['placement' => 'level-card', 'quiz_number' => ''],
            ],
        ];
    }

    public function test_cards_can_be_numbered_or_unnumbered_and_buttons_restore_the_original_assignments(): void
    {
        $id = $this->fixture();
        $before = get_term_meta($id, self::META, true);
        $this->assertSame(2, preg_match_all('/value="buttons"\s+checked\b/', $this->editor($id)));
        $this->assertStringNotContainsString('future-game', $this->editor($id));
        $request = $this->request($id);
        $post = $_POST;
        try {
            $_POST = wp_slash($request);
            ll_tools_handle_lesson_activity_placement($id);
        } finally {
            $_POST = $post;
        }
        $expected = $before;
        $expected['map-labels'] += ['placement' => 'level-card', 'quiz_number' => '55.5'];
        $expected['family-tree']['placement'] = 'level-card';
        $this->assertSame($expected, get_term_meta($id, self::META, true));
        $this->assertStringContainsString('value="55.5"', $this->editor($id));
        $this->assertFalse(ll_tools_save_lesson_activity_placement($id, $request));
        $request = $this->request($id);
        foreach (['map-labels', 'family-tree'] as $activity) {
            $request['ll_activity_placement'][$activity]['placement'] = 'buttons';
        }
        $this->assertTrue(ll_tools_save_lesson_activity_placement($id, $request));
        $this->assertSame($before, get_term_meta($id, self::META, true));
    }

    public function test_incomplete_invalid_or_reassigned_activities_cannot_partially_save(): void
    {
        $id = $this->fixture();
        $before = get_term_meta($id, self::META, true);
        $request = $this->request($id);
        foreach (['.2', '3.', '4..4', '1.2a', '-1', '0x5', '3 4', str_repeat('1', 25), ['5']] as $number) {
            $bad = $request;
            $bad['ll_activity_placement']['family-tree']['quiz_number'] = $number;
            $this->assertFalse(ll_tools_save_lesson_activity_placement($id, $bad));
        }
        $missing = $request;
        unset($missing['ll_activity_placement']['family-tree']);
        $this->assertFalse(ll_tools_save_lesson_activity_placement($id, $missing));
        $bad = $request;
        $bad['ll_activity_placement']['map-labels']['categories'] = [999];
        $this->assertFalse(ll_tools_save_lesson_activity_placement($id, $bad));
        $bad = $request;
        $bad['ll_activity_placement']['family-tree']['placement'] = 'unknown';
        $this->assertFalse(ll_tools_save_lesson_activity_placement($id, $bad));
        $this->assertSame($before, get_term_meta($id, self::META, true));
        $before['future-game']['settings']['keep'] = false;
        update_term_meta($id, self::META, $before);
        $this->assertFalse(ll_tools_save_lesson_activity_placement($id, $request));
        $this->assertSame($before, get_term_meta($id, self::META, true));
    }

    public function test_term_form_and_capabilities_are_required_and_unassigned_terms_stay_empty(): void
    {
        $id = $this->fixture();
        $before = get_term_meta($id, self::META, true);
        $request = $this->request($id);
        $empty = (int) self::factory()->term->create(['taxonomy' => 'wordset']);
        $this->assertSame('', $this->editor($empty));
        $this->assertFalse(ll_tools_save_lesson_activity_placement($empty, $request));
        $this->assertFalse(metadata_exists('term', $empty, self::META));
        $bad = $request;
        $bad['ll_activity_placement_nonce'] = 'wrong';
        $this->assertFalse(ll_tools_save_lesson_activity_placement($id, $bad));
        $post = $_POST;
        try {
            $_POST = $request;
            $_POST['_wpnonce'] = wp_create_nonce('update-tag_' . $empty);
            ll_tools_handle_lesson_activity_placement($id);
            $url = apply_filters('redirect_term_location', '/wp-admin/edit-tags.php?message=3', get_taxonomy('wordset'));
            $this->assertStringContainsString('ll_activity_error=1', $url);
            $this->assertStringNotContainsString('message=3', $url);
        } finally {
            remove_filter('redirect_term_location', 'll_tools_lesson_placement_error_redirect');
            $_POST = $post;
        }
        $editor = wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $editor->add_cap('edit_wordsets');
        $this->assertSame('', $this->editor($id));
        $this->assertFalse(ll_tools_save_lesson_activity_placement($id, $request));
        $this->assertSame($before, get_term_meta($id, self::META, true));
    }
}
