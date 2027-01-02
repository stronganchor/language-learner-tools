<?php
declare(strict_types=1);

final class SimpleBrowserTest extends LL_Tools_TestCase
{
    private array $before;

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $_GET;
        $_GET = ['ll_simple' => '1'];
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        $_GET = $this->before;
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function test_only_ordinary_learner_pages_can_opt_in(): void
    {
        $this->assertTrue(ll_tools_simple_view_requested());
        foreach (['preview', 'action', 'll_tools_auth', 'assignment_id', '_wpnonce'] as $key) {
            $_GET[$key] = '1';
            $this->assertFalse(ll_tools_simple_view_requested());
            unset($_GET[$key]);
        }
        foreach (['0', 'true', ['1'], 1] as $value) {
            $_GET['ll_simple'] = $value;
            $this->assertFalse(ll_tools_simple_view_requested());
        }
        $_GET['ll_simple'] = '1';
        $learner = self::factory()->user->create(['role' => 'll_tools_learner']);
        $admin = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin);
        $this->assertFalse(ll_tools_simple_view_requested());
        wp_set_current_user($learner);
        $this->assertTrue(ll_tools_simple_view_requested());
        $this->assertTrue(ll_tools_family_link_child($admin, $learner));
        $this->assertFalse(ll_tools_simple_view_requested());
    }

    public function test_quiz_links_use_a_matching_published_lesson_only(): void
    {
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $cat = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($cat, $ws, $cat);
        $id = self::factory()->post->create(['post_type' => 'll_vocab_lesson', 'post_status' => 'publish', 'post_title' => 'Accessible phrase']);
        update_post_meta($id, LL_TOOLS_VOCAB_LESSON_WORDSET_META, $ws);
        update_post_meta($id, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, $cat);
        $out = ll_tools_simple_quiz_link($cat, $ws, $id);
        $this->assertStringContainsString('Accessible phrase', $out);
        $this->assertStringContainsString('ll_simple=1', $out);
        wp_update_post(['ID' => $id, 'post_password' => 'test-only']);
        $this->assertStringNotContainsString('Accessible phrase', ll_tools_simple_quiz_link($cat, $ws, $id));
        wp_update_post(['ID' => $id, 'post_password' => '', 'post_status' => 'draft']);
        $this->assertStringNotContainsString('Accessible phrase', ll_tools_simple_quiz_link($cat, $ws, $id));
    }
}
