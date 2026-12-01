<?php
if (!defined('WPINC')) { die; }

const LL_TOOLS_FAMILY_AVATAR_POOL_OPTION = 'll_tools_family_avatar_pool';
const LL_TOOLS_FAMILY_ANIMAL_SYMBOLS = ['🐱', '🐶', '🐦', '🐴', '🐐', '🐑', '🐔', '🐮', '🐇', '🐿️', '🦊', '🦉'];

function ll_tools_family_avatar_meta_key(): string {
    return '_ll_tools_family_avatar_' . get_current_blog_id();
}

function ll_tools_family_avatar_image_url(int $attachment_id): string {
    $image = get_post($attachment_id);
    if (!$image instanceof WP_Post || $image->post_type !== 'attachment' || $image->post_password !== ''
        || get_post_status($image) !== 'publish' || !wp_attachment_is_image($image)) {
        return '';
    }
    $owner = $image->post_parent ? get_post($image->post_parent) : null;
    if ($owner instanceof WP_Post && ($owner->post_password !== '' || $owner->post_status !== 'publish')) {
        return '';
    }
    return (string) wp_get_attachment_image_url($attachment_id, 'thumbnail');
}

/** @return array{url:string,symbol:string} */
function ll_tools_family_get_avatar(int $user_id): array {
    $avatar = (string) get_user_meta($user_id, ll_tools_family_avatar_meta_key(), true);
    if ($avatar === '' || !ll_tools_family_parent_ids($user_id)) {
        return ['url' => '', 'symbol' => ''];
    }
    $url = ctype_digit($avatar) ? ll_tools_family_avatar_image_url((int) $avatar) : '';
    $symbol = in_array($avatar, LL_TOOLS_FAMILY_ANIMAL_SYMBOLS, true) ? $avatar : '';
    return ['url' => $url, 'symbol' => $symbol];
}

/** Assign once. Prefer animals that the child's siblings do not have yet. */
function ll_tools_family_assign_avatar(int $user_id): bool {
    $parents = ll_tools_family_parent_ids($user_id);
    if (!$parents || !ll_tools_family_is_child_eligible($user_id)) {
        return false;
    }
    $avatar = ll_tools_family_get_avatar($user_id);
    if ($avatar['url'] !== '' || $avatar['symbol'] !== '') {
        return true;
    }

    $configured = array_slice((array) get_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION, []), 0, 30);
    $animals = [];
    foreach ($configured as $attachment_id) {
        if (is_scalar($attachment_id) && ctype_digit((string) $attachment_id)
            && ll_tools_family_avatar_image_url((int) $attachment_id) !== '') {
            $animals[] = (string) (int) $attachment_id;
        }
    }
    $animals = $animals ? array_values(array_unique($animals)) : LL_TOOLS_FAMILY_ANIMAL_SYMBOLS;

    $used = [];
    foreach ($parents as $parent_id) {
        foreach (ll_tools_family_child_ids($parent_id) as $sibling_id) {
            if ($sibling_id !== $user_id) {
                $used[] = (string) get_user_meta($sibling_id, ll_tools_family_avatar_meta_key(), true);
            }
        }
    }
    $unused = array_values(array_diff($animals, $used));
    $pool = $unused ?: $animals;
    $choice = $pool[wp_rand(0, count($pool) - 1)];
    return (bool) update_user_meta($user_id, ll_tools_family_avatar_meta_key(), $choice);
}
