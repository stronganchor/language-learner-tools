<?php
declare(strict_types=1);

final class FamilyProfileRelationshipsTest extends LL_Tools_TestCase
{
    public function test_two_parents_only_see_their_linked_learners(): void
    {
        $first = self::factory()->user->create(['role' => 'administrator']);
        $second = self::factory()->user->create(['role' => 'editor']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'll_tools_learner', 'display_name' => 'Learner']);
        update_user_meta($child, 'family_test_existing_study', 'preserved');

        $this->assertTrue(ll_tools_family_link_child($first, $child));
        $this->assertTrue(ll_tools_family_link_child($second, $child));
        $this->assertTrue(ll_tools_family_link_child($first, $child));
        $this->assertSame([$first, $second], ll_tools_family_parent_ids($child));
        $this->assertTrue(ll_tools_family_is_linked($first, $child));
        $this->assertFalse(ll_tools_family_is_linked($other, $child));
        $this->assertFalse(ll_tools_family_can_manage_profiles($child));
        $this->assertSame([$child], array_column(ll_tools_family_list_child_profiles($second), 'id'));
        $this->assertSame([], ll_tools_family_list_child_profiles($other));
        $this->assertSame('preserved', get_user_meta($child, 'family_test_existing_study', true));

        $learner = get_userdata($child);
        $learner->add_cap('edit_posts');
        $this->assertFalse(ll_tools_family_is_linked($first, $child));
        $this->assertSame([], ll_tools_family_list_child_profiles($first));
        $this->assertWPError(ll_tools_family_link_child($first, $second));
    }

    public function test_child_creation_keeps_empty_email_and_is_idempotent_for_both_parents(): void
    {
        $first = self::factory()->user->create(['role' => 'administrator']);
        $second = self::factory()->user->create(['role' => 'editor']);
        $created = ll_tools_family_create_child([$first, $second], 'Neşe', 'nese');
        $this->assertNotWPError($created);
        $this->assertSame('Neşe', $created['name']);
        $this->assertSame([$first, $second], ll_tools_family_parent_ids($created['id']));
        $this->assertSame($created, ll_tools_family_create_child([$first, $second], 'Neşe', 'nese'));
        $user = get_userdata($created['id']);
        $this->assertSame(['ll_tools_learner'], $user->roles);
        $this->assertSame('', $user->user_email);
        $this->assertFalse(user_can($user, 'edit_posts'));
        $this->assertWPError(ll_tools_family_create_child([$created['id']], 'Another child'));
        $this->assertWPError(ll_tools_family_create_child([$first], 'Someone else', 'nese'));
    }

    public function test_new_profiles_receive_distinct_animal_avatars_and_create_retries_do_not_duplicate_them(): void
    {
        delete_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION);
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $one = ll_tools_family_create_child([$parent], 'First');
        $two = ll_tools_family_create_child([$parent], 'Second');
        $this->assertNotWPError($one);
        $this->assertNotWPError($two);
        $this->assertContains($one['avatarSymbol'], LL_TOOLS_FAMILY_ANIMAL_SYMBOLS);
        $this->assertContains($two['avatarSymbol'], LL_TOOLS_FAMILY_ANIMAL_SYMBOLS);
        $this->assertNotSame($one['avatarSymbol'], $two['avatarSymbol']);
        $this->assertSame($one, ll_tools_family_create_child([$parent], 'First'));
        $this->assertTrue(ll_tools_family_assign_avatar($one['id']));
        $this->assertSame($one['avatarSymbol'], ll_tools_family_get_avatar($one['id'])['symbol']);
        $this->assertSame([$one['id'], $two['id']], array_column(ll_tools_family_list_child_profiles($parent), 'id'));
    }

    public function test_avatar_pool_skips_images_owned_by_private_or_password_protected_posts(): void
    {
        $public = self::factory()->post->create(['post_status' => 'publish']);
        $restricted = self::factory()->post->create(['post_status' => 'publish', 'post_password' => 'locked']);
        $valid = $this->attachment('bear.jpg', $public);
        $invalid = $this->attachment('fox.jpg', $restricted);
        update_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION, [$invalid, $valid]);
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $result = ll_tools_family_create_child([$parent], 'Learner');
        $this->assertNotWPError($result);
        $this->assertSame('', ll_tools_family_avatar_image_url($invalid));
        $this->assertStringEndsWith('/bear.jpg', $result['avatarUrl']);
        $this->assertSame('', $result['avatarSymbol']);
    }

    private function attachment(string $file, int $owner): int
    {
        return (int) self::factory()->attachment->create_object($file, $owner, [
            'post_mime_type' => 'image/jpeg',
            'post_status' => 'inherit',
        ]);
    }
}
