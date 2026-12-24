<?php
declare(strict_types=1);

final class BulkTranslationEditablePostsFilterTest extends LL_Tools_TestCase
{
    public function test_admin_queue_and_total_follow_the_current_edit_scope(): void
    {
        $author = self::factory()->user->create(['role' => 'author']);
        $editor = self::factory()->user->create(['role' => 'editor']);
        $fixture = 'BulkQueueScope';
        $own = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft', 'post_title' => $fixture, 'post_author' => $author]);
        $other = self::factory()->post->create(['post_type' => 'word_images', 'post_status' => 'private', 'post_title' => $fixture, 'post_author' => $editor]);
        $previous = $_GET;
        $_GET = ['s' => $fixture];
        try {
            wp_set_current_user($author);
            $total = 0;
            $this->assertSame([$own], wp_list_pluck(ll_bulk_translation_query_posts(10, 0, $total), 'ID'));
            $this->assertSame(1, $total);
            wp_set_current_user($editor);
            $this->assertSame([$own, $other], wp_list_pluck(ll_bulk_translation_query_posts(10, 0, $total), 'ID'));
            $this->assertSame(2, $total);
        } finally {
            $_GET = $previous;
        }
    }

    public function test_filter_editable_post_ids_excludes_non_editable_and_non_target_posts(): void
    {
        $author_id = self::factory()->user->create(['role' => 'author']);
        $other_author_id = self::factory()->user->create(['role' => 'author']);

        $own_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_author' => $author_id,
            'post_title' => 'Own Word',
        ]);
        $other_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_author' => $other_author_id,
            'post_title' => 'Other Word',
        ]);
        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_author' => $author_id,
            'post_title' => 'Page Post',
        ]);

        wp_set_current_user($author_id);

        $filtered = ll_bulk_translations_filter_editable_post_ids([
            $own_word_id,
            $other_word_id,
            $page_id,
            0,
            -3,
            'abc',
            $own_word_id,
        ]);

        $this->assertSame([$own_word_id], $filtered);
    }
}

