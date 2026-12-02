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

    public function test_avatar_picker_reserves_siblings_animals_across_both_parents_and_allows_reuse_by_other_families(): void
    {
        delete_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION);
        [$firstParent, $secondParent, $otherParent, $child, $firstSibling, $secondSibling, $otherChild] =
            self::factory()->user->create_many(7, ['role' => 'subscriber']);
        foreach ([[$firstParent, $child], [$secondParent, $child], [$firstParent, $firstSibling],
            [$secondParent, $secondSibling], [$otherParent, $otherChild]] as [$parentId, $childId]) {
            $this->assertTrue(ll_tools_family_link_child($parentId, $childId));
        }

        [$initial, $firstTaken, $secondTaken, $otherAnimal] = LL_TOOLS_FAMILY_ANIMAL_SYMBOLS;
        $avatarKey = ll_tools_family_avatar_meta_key();
        foreach ([$child => $initial, $firstSibling => $firstTaken, $secondSibling => $secondTaken,
            $otherChild => $otherAnimal] as $id => $symbol) {
            update_user_meta($id, $avatarKey, $symbol);
        }

        $choices = array_column(ll_tools_family_avatar_choices($child), null, 'symbol');
        $this->assertTrue($choices[$initial]['selected']);
        $this->assertTrue($choices[$initial]['available']);
        foreach ([$firstTaken, $secondTaken] as $taken) {
            $this->assertFalse($choices[$taken]['selected']);
            $this->assertFalse($choices[$taken]['available']);
            $denied = ll_tools_family_change_avatar($child, $choices[$taken]['value']);
            $this->assertWPError($denied);
            $this->assertSame('ll_family_avatar_taken', $denied->get_error_code());
            $fresh = array_column($denied->get_error_data()['choices'], null, 'symbol');
            $this->assertFalse($fresh[$taken]['available']);
            $this->assertTrue($fresh[$otherAnimal]['available']);
            $this->assertSame($initial, get_user_meta($child, $avatarKey, true));
        }
        $this->assertTrue($choices[$otherAnimal]['available']);
        $picked = ll_tools_family_change_avatar($child, $choices[$otherAnimal]['value']);
        $this->assertNotWPError($picked);
        $this->assertSame(['url' => '', 'symbol' => $otherAnimal], $picked['avatar']);
        $this->assertSame($picked['avatar'], ll_tools_family_get_avatar($otherChild));
        $updated = array_column($picked['choices'], null, 'symbol');
        $this->assertTrue($updated[$otherAnimal]['selected']);
        $this->assertFalse($updated[$initial]['selected']);

        // Older profiles can already share an animal. Opening the picker must preserve both profiles.
        update_user_meta($firstSibling, $avatarKey, $otherAnimal);
        $duplicates = array_column(ll_tools_family_avatar_choices($child), null, 'symbol');
        $this->assertTrue($duplicates[$otherAnimal]['selected']);
        $this->assertFalse($duplicates[$otherAnimal]['available']);
        $this->assertSame($otherAnimal, get_user_meta($child, $avatarKey, true));
        $this->assertSame($otherAnimal, get_user_meta($firstSibling, $avatarKey, true));
    }

    public function test_avatar_picker_checks_the_public_image_pool_again_when_saving(): void
    {
        $public = self::factory()->post->create(['post_status' => 'publish']);
        $restricted = self::factory()->post->create(['post_status' => 'private']);
        $current = $this->attachment('cat.jpg', $public);
        $candidate = $this->attachment('owl.jpg', $public);
        $private = $this->attachment('rabbit.jpg', $restricted);
        $outsidePool = $this->attachment('other.jpg', $public);
        update_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION, [$current, $candidate, $private]);
        [$parent, $child] = self::factory()->user->create_many(2, ['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        update_user_meta($child, ll_tools_family_avatar_meta_key(), (string) $current);

        $choices = array_column(ll_tools_family_avatar_choices($child), null, 'url');
        $currentUrl = ll_tools_family_avatar_image_url($current);
        $candidateUrl = ll_tools_family_avatar_image_url($candidate);
        $this->assertTrue($choices[$currentUrl]['selected']);
        $this->assertTrue($choices[$candidateUrl]['available']);
        $this->assertNotSame('', $choices[$candidateUrl]['label']);
        $this->assertStringNotContainsString('rabbit.jpg', wp_json_encode($choices));
        $this->assertArrayNotHasKey(ll_tools_family_avatar_image_url($outsidePool), $choices);

        // A valid choice can become restricted after the child opens the menu.
        wp_update_post(['ID' => $candidate, 'post_password' => 'locked']);
        foreach ([$choices[$candidateUrl]['value'], (string) $outsidePool, 'https://example.org/avatar.svg'] as $choice) {
            $denied = ll_tools_family_change_avatar($child, $choice);
            $this->assertWPError($denied);
            $this->assertSame('ll_family_avatar_invalid', $denied->get_error_code());
            $this->assertSame($currentUrl, ll_tools_family_get_avatar($child)['url']);
        }

        wp_update_post(['ID' => $candidate, 'post_password' => '']);
        $picked = ll_tools_family_change_avatar($child, $choices[$candidateUrl]['value']);
        $this->assertNotWPError($picked);
        $this->assertSame(['url' => $candidateUrl, 'symbol' => ''], $picked['avatar']);
        $this->assertSame($candidateUrl, ll_tools_family_list_child_profiles($parent)[0]['avatarUrl']);
    }

    public function test_avatar_and_picker_render_only_the_selected_photo_or_symbol(): void
    {
        $photo = home_url('/animal-pictures/owl.jpg');
        foreach ([
            [$photo, '', ''],
            [$photo, '🦉', ''],
            ['', '', ''],
            ['', '🦉', '🦉'],
        ] as [$url, $symbol, $expectedSymbol]) {
            ob_start();
            ll_tools_family_render_avatar(['id' => 21, 'initial' => 'A', 'url' => $url, 'symbol' => $symbol]);
            ll_tools_family_render_avatar_picker(21, [[
                'value' => 'test-choice', 'label' => 'Owl', 'url' => $url, 'symbol' => $symbol,
                'selected' => true, 'available' => true,
            ]]);
            $html = (string) ob_get_clean();

            $this->assertStringNotContainsString('🐾', $html);
            $this->assertStringContainsString('<span data-family-avatar-symbol>' . $expectedSymbol . '</span>', $html);
            $this->assertStringContainsString('<span data-family-choice-symbol>' . $expectedSymbol . '</span>', $html);
            $this->assertStringContainsString('data-family-initial>A</span>', $html);
            $this->assertSame($url !== '' ? 2 : 0, substr_count($html, '<img '));
            $this->assertSame($url !== '' ? 2 : 0, substr_count($html, 'src="' . esc_url($photo) . '"'));
        }
    }

    private function attachment(string $file, int $owner): int
    {
        return (int) self::factory()->attachment->create_object($file, $owner, [
            'post_mime_type' => 'image/jpeg',
            'post_status' => 'inherit',
        ]);
    }
}
