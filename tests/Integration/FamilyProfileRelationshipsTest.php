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

    public function test_child_photo_initials_and_standings_use_the_viewers_site_language(): void
    {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber', 'display_name' => 'ipek']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $owner = self::factory()->post->create(['post_status' => 'publish']);
        $photo = $this->attachment('owl.jpg', $owner);
        update_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION, [$photo]);
        update_user_meta($child, ll_tools_family_avatar_meta_key(), (string) $photo);
        update_user_meta($child, LL_TOOLS_PUBLIC_LOCALE_META, 'de_DE');
        ll_tools_install_user_progress_schema();
        wp_set_current_user($parent);

        $cookies = $_COOKIE;
        try {
            foreach (['en_US' => 'I', 'tr_TR' => 'İ'] as $locale => $expected) {
                $this->assertTrue(ll_tools_persist_locale_preference($locale, $parent));
                $row = ll_tools_family_list_child_profiles($parent)[0];
                $this->assertSame('ipek', $row['name']);
                $this->assertSame($expected, $row['initial']);
                $this->assertStringEndsWith('/owl.jpg', $row['avatarUrl']);

                ob_start();
                ll_tools_family_render_child_button($row);
                $html = (string) ob_get_clean();
                $this->assertStringContainsString('data-family-initial>' . $expected . '</span>', $html);

                $standings = ll_tools_family_points_standings($parent);
                $this->assertNotWPError($standings);
                $rows = array_column($standings, 'initial', 'id');
                $this->assertSame($expected, $rows[$child]);
            }
        } finally {
            $_COOKIE = $cookies;
        }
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

    public function test_photo_crop_reaches_the_picker_saved_avatar_and_parent_row_without_changing_the_image_url(): void
    {
        $owner = self::factory()->post->create(['post_status' => 'publish']);
        $photo = $this->attachment('owl.jpg', $owner);
        $url = wp_get_attachment_image_url($photo, 'thumbnail');
        update_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION, [$photo]);
        update_option(LL_TOOLS_FAMILY_AVATAR_CROPS_OPTION, [$photo => ['0.20', '0.10', '0.40']]);
        $crop = [0.20, 0.10, 0.40];
        [$parent, $child] = self::factory()->user->create_many(2, ['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));

        $choices = ll_tools_family_avatar_choices($child);
        $this->assertSame($crop, $choices[0]['crop']);
        $this->assertSame($url, $choices[0]['url']);
        wp_set_current_user($child);
        $cookies = $_COOKIE;
        try {
            $expires = time() + HOUR_IN_SECONDS;
            $token = WP_Session_Tokens::get_instance($child)->create($expires);
            $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($child, $expires, 'logged_in', $token);
            $saved = ll_tools_family_switch_request('ll_tools_family_change_avatar', [
                '_ajax_nonce' => wp_create_nonce('ll_tools_family_switch'), 'avatar' => $choices[0]['value'],
            ], 'POST');
        } finally {
            $_COOKIE = $cookies;
        }
        $this->assertNotWPError($saved);
        $this->assertSame(['url' => $url, 'symbol' => '', 'crop' => $crop], $saved['avatar']);
        $this->assertSame($crop, $saved['choices'][0]['crop']);
        $this->assertTrue($saved['choices'][0]['selected']);
        $this->assertSame($saved['avatar'], ll_tools_family_get_avatar($child));
        $row = ll_tools_family_list_child_profiles($parent)[0];
        $this->assertSame($crop, $row['avatarCrop']);
        $this->assertSame($url, $row['avatarUrl']);

        ob_start();
        ll_tools_family_render_child_button($row);
        ll_tools_family_render_avatar_picker($child, $choices);
        $html = (string) ob_get_clean();
        $images = new WP_HTML_Tag_Processor($html);
        foreach (['parent row', 'picker'] as $location) {
            $this->assertTrue($images->next_tag('img'), $location);
            $this->assertSame($url, $images->get_attribute('src'), $location);
            $style = (string) $images->get_attribute('style');
            foreach (array_combine(['left', 'top', 'size'], $crop) as $name => $expected) {
                $this->assertSame(1, preg_match('/--ll-family-photo-' . $name . ':\s*([.\d]+)/', $style, $matches), $location);
                $this->assertSame($expected, (float) $matches[1], $location);
            }
        }
        $this->assertSame($url, wp_get_attachment_image_url($photo, 'thumbnail'));
    }

    public function test_missing_or_malformed_avatar_crop_leaves_the_photo_uncropped(): void
    {
        $owner = self::factory()->post->create(['post_status' => 'publish']);
        $photo = $this->attachment('rabbit.jpg', $owner);
        $url = wp_get_attachment_image_url($photo, 'thumbnail');
        delete_option(LL_TOOLS_FAMILY_AVATAR_CROPS_OPTION);
        $expected = ['url' => $url, 'symbol' => ''];
        $this->assertSame($expected, ll_tools_family_avatar_photo($photo));
        foreach (['broken', [$photo => ['0', 'invalid', '.5']], [$photo => ['left' => 0, 'top' => 0, 'size' => .5]],
            [$photo => [0, .1]], [$photo => [-.1, 0, .5]], [$photo => [0, 0, .34]],
            [$photo => [.6, 0, .5]], [$photo => [0, .6, .5]]] as $setting) {
            update_option(LL_TOOLS_FAMILY_AVATAR_CROPS_OPTION, $setting);
            $this->assertSame($expected, ll_tools_family_avatar_photo($photo));
        }
        wp_update_post(['ID' => $owner, 'post_password' => 'locked']);
        update_option(LL_TOOLS_FAMILY_AVATAR_CROPS_OPTION, [$photo => [0, 0, .5]]);
        $this->assertSame(['url' => '', 'symbol' => ''], ll_tools_family_avatar_photo($photo));
    }

    public function test_adult_avatar_picker_saves_approved_pictures_and_restores_the_silhouette(): void
    {
        $adult = self::factory()->user->create(['role' => 'subscriber', 'user_login' => 'andrea']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($adult);
        $default = ['url' => '', 'symbol' => ''];
        $this->assertSame($default, ll_tools_family_get_avatar($adult));
        $choices = array_column(ll_tools_family_avatar_choices($adult), null, 'value');
        $this->assertCount(17, $choices);
        $this->assertTrue($choices['default']['selected']);
        $this->assertSame($default, array_intersect_key($choices['default'], $default));
        $photos = array_column(array_diff_key($choices, ['default' => true]), 'url');
        $this->assertCount(16, array_unique($photos));
        foreach ($photos as $url) {
            $this->assertStringStartsWith(LL_TOOLS_BASE_URL . 'media/adult-avatars/', $url);
            $this->assertStringEndsWith('.webp', $url);
        }

        $cookies = $_COOKIE;
        try {
            $expires = time() + HOUR_IN_SECONDS;
            $token = WP_Session_Tokens::get_instance($adult)->create($expires);
            $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($adult, $expires, 'logged_in', $token);
            $save = static fn(string $value, string $nonce) => ll_tools_family_switch_request('ll_tools_family_change_avatar', [
                '_ajax_nonce' => $nonce, 'avatar' => $value, 'child_id' => $other, 'user_id' => $other,
            ], 'POST');
            $nonce = wp_create_nonce('ll_tools_family_switch');
            $invalid = $save('mountain', 'invalid');
            $this->assertWPError($invalid);
            $this->assertSame('invalid_session', $invalid->get_error_code());
            $this->assertSame($default, ll_tools_family_get_avatar($adult));

            $saved = $save('mountain', $nonce);
            $this->assertNotWPError($saved);
            $url = $choices['mountain']['url'];
            $this->assertSame($url, $saved['avatar']['url']);
            $this->assertSame($saved['avatar'], ll_tools_family_get_avatar($adult));
            $this->assertSame($default, ll_tools_family_get_avatar($other));
            $this->assertSame(['mountain'], array_column(array_filter($saved['choices'], static fn(array $choice): bool => $choice['selected']), 'value'));

            $html = do_shortcode('[ll_account_menu]');
            $this->assertMatchesRegularExpression('/<summary\b[^>]*class="ll-account-menu__trigger"[^>]*>.*?<img\b[^>]*src="' . preg_quote(esc_url($url), '/') . '"/s', $html);
            $this->assertStringContainsString('data-family-initial>A</span>', $html);
            $this->assertStringNotContainsString('Back to parent profile', $html);

            foreach (['https://example.org/picture.webp', '🐱'] as $value) {
                $rejected = $save($value, $nonce);
                $this->assertWPError($rejected);
                $this->assertSame('ll_family_avatar_invalid', $rejected->get_error_code());
                $this->assertSame($url, ll_tools_family_get_avatar($adult)['url']);
            }
            $reset = $save('default', $nonce);
            $this->assertNotWPError($reset);
            $this->assertSame($default, $reset['avatar']);
            $this->assertSame($default, ll_tools_family_get_avatar($adult));
            $html = do_shortcode('[ll_account_menu]');
            preg_match('/<summary\b[^>]*class="ll-account-menu__trigger"[^>]*>(.*?)<\/summary>/s', $html, $trigger);
            $this->assertStringContainsString('ll-family-avatar-silhouette', $trigger[1] ?? '');
            $this->assertStringContainsString('data-family-initial>A</span>', $trigger[1] ?? '');
            $this->assertStringNotContainsString('<img ', $trigger[1] ?? '');
        } finally {
            $_COOKIE = $cookies;
        }
    }

    public function test_linked_children_can_only_choose_from_the_animal_pool(): void
    {
        delete_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION);
        [$parent, $child] = self::factory()->user->create_many(2, ['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertNotWPError(ll_tools_family_change_avatar($child, '🦊'));
        foreach (['0-4', '5-9', '10+'] as $range) {
            $this->assertNotWPError(ll_tools_family_set_child_age_range($parent, $child, $range));
            $choices = ll_tools_family_avatar_choices($child);
            $this->assertSame(LL_TOOLS_FAMILY_ANIMAL_SYMBOLS, array_column($choices, 'value'));
            foreach (['default', 'mountain'] as $value) {
                $rejected = ll_tools_family_change_avatar($child, $value);
                $this->assertWPError($rejected);
                $this->assertSame('ll_family_avatar_invalid', $rejected->get_error_code());
            }
            $this->assertSame(['url' => '', 'symbol' => '🦊'], ll_tools_family_get_avatar($child));
        }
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

    public function test_age_range_applies_only_to_linked_children_and_create_retries_preserve_parent_edits(): void
    {
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $legacy = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $legacy));
        $this->assertSame('10+', ll_tools_child_profile_age_range($legacy));
        $key = ll_tools_family_age_range_meta_key();
        update_user_meta($legacy, $key, '5+');
        $this->assertSame('10+', ll_tools_child_profile_age_range($legacy));
        $this->assertFalse(ll_tools_is_restricted_child_profile($legacy));
        $this->assertSame('5+', get_user_meta($legacy, $key, true));
        update_user_meta($parent, $key, '0-4');
        $this->assertSame('', ll_tools_child_profile_age_range($parent));
        $this->assertSame('', ll_tools_child_profile_age_range(0));

        $this->assertWPError(ll_tools_family_create_child([$parent], 'Young learner', '', 'adult'));
        $created = ll_tools_family_create_child([$parent], 'Young learner', '', '0-4');
        $this->assertNotWPError($created);
        $id = $created['id'];
        $this->assertSame('0-4', $created['ageRange']);
        wp_set_current_user($id);
        $this->assertTrue(ll_tools_is_young_child_profile());
        $this->assertTrue(ll_tools_is_restricted_child_profile());
        $this->assertSame('0-4', ll_tools_child_profile_age_range());
        $this->assertSame('0-4', ll_tools_family_create_child([$parent], 'Young learner')['ageRange']);
        $this->assertSame(['childId' => $id, 'ageRange' => '5-9'], ll_tools_family_set_child_age_range($parent, $id, '5-9'));
        $this->assertSame('5-9', ll_tools_family_create_child([$parent], 'Young learner', '', '0-4')['ageRange']);
        $this->assertTrue(ll_tools_is_middle_child_profile());
        $this->assertTrue(ll_tools_is_restricted_child_profile());
        $this->assertFalse(ll_tools_is_young_child_profile());
        $this->assertNotWPError(ll_tools_family_set_child_age_range($parent, $id, '5+'));
        $this->assertSame('10+', get_user_meta($id, $key, true));
        $this->assertSame('10+', ll_tools_family_create_child([$parent], 'Young learner', '', '0-4')['ageRange']);
        $this->assertFalse(ll_tools_is_restricted_child_profile());
        delete_user_meta($id, ll_tools_family_parent_meta_key(), $parent);
        $this->assertSame('', ll_tools_child_profile_age_range());
        $this->assertSame('10+', ll_tools_family_create_child([$parent], 'Default range')['ageRange']);
    }

    private function attachment(string $file, int $owner): int
    {
        return (int) self::factory()->attachment->create_object($file, $owner, [
            'post_mime_type' => 'image/jpeg',
            'post_status' => 'inherit',
        ]);
    }
}
