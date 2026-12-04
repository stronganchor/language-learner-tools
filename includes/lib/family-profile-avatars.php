<?php
if (!defined('WPINC')) { die; }

const LL_TOOLS_FAMILY_AVATAR_POOL_OPTION = 'll_tools_family_avatar_pool';
const LL_TOOLS_FAMILY_AVATAR_CROPS_OPTION = 'll_tools_family_avatar_crops';
const LL_TOOLS_FAMILY_ANIMAL_SYMBOLS = ['🐱', '🐶', '🐦', '🐴', '🐐', '🐑', '🐔', '🐮', '🐇', '🐿️', '🦊', '🦉'];

function ll_tools_family_avatar_meta_key(): string {
    return '_ll_tools_family_avatar_' . get_current_blog_id();
}

function ll_tools_family_adult_avatar_meta_key(): string {
    return '_ll_tools_adult_avatar_' . get_current_blog_id();
}

/** The bundled picture IDs are the only custom avatar values an adult can save. */
function ll_tools_family_adult_avatar_labels(): array {
    return [
        'default' => __('Default silhouette', 'll-tools-text-domain'),
        'mountain' => __('Mountain', 'll-tools-text-domain'),
        'coast' => __('Coast', 'll-tools-text-domain'),
        'forest' => __('Forest', 'll-tools-text-domain'),
        'lake' => __('Lake', 'll-tools-text-domain'),
        'wildflowers' => __('Wildflowers', 'll-tools-text-domain'),
        'olive' => __('Olive branch', 'll-tools-text-domain'),
        'moon' => __('Moon', 'll-tools-text-domain'),
        'dunes' => __('Sand dunes', 'll-tools-text-domain'),
        'tea' => __('Tea', 'll-tools-text-domain'),
        'books' => __('Books', 'll-tools-text-domain'),
        'camera' => __('Camera', 'll-tools-text-domain'),
        'oud' => __('Oud', 'll-tools-text-domain'),
        'cat' => __('Cat', 'll-tools-text-domain'),
        'owl' => __('Owl', 'll-tools-text-domain'),
        'horse' => __('Horse', 'll-tools-text-domain'),
        'kingfisher' => __('Kingfisher', 'll-tools-text-domain'),
    ];
}

/** Build the shared avatar shape for an allowed catalog ID. */
function ll_tools_family_adult_avatar_picture(string $id): array {
    return [
        'url' => $id === 'default' ? '' : LL_TOOLS_BASE_URL . 'media/adult-avatars/' . $id . '.webp',
        'symbol' => '',
    ];
}

function ll_tools_family_adult_avatar_choices(int $user_id): array {
    $labels = ll_tools_family_adult_avatar_labels();
    $selected = (string) get_user_meta($user_id, ll_tools_family_adult_avatar_meta_key(), true);
    if (!isset($labels[$selected])) {
        $selected = 'default';
    }
    $choices = [];
    foreach ($labels as $id => $label) {
        $choices[] = ll_tools_family_adult_avatar_picture($id) + [
            'value' => $id,
            'label' => $label,
            'selected' => $id === $selected,
            'available' => true,
        ];
    }
    return $choices;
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

/** Build the avatar-only photo presentation from a public attachment. */
function ll_tools_family_avatar_photo(int $attachment_id): array {
    $url = ll_tools_family_avatar_image_url($attachment_id);
    $picture = ['url' => $url, 'symbol' => ''];
    $crops = get_option(LL_TOOLS_FAMILY_AVATAR_CROPS_OPTION, []);
    $crop = is_array($crops) ? ($crops[$attachment_id] ?? null) : null;
    if ($url === '' || !is_array($crop) || array_keys($crop) !== [0, 1, 2]
        || count(array_filter($crop, 'is_numeric')) !== 3) {
        return $picture;
    }
    [$left, $top, $size] = array_map('floatval', $crop);
    if (is_finite($left) && is_finite($top) && is_finite($size) && $size >= .35 && $size <= 1
        && $left >= 0 && $top >= 0 && $left + $size <= 1 && $top + $size <= 1) {
        $picture['crop'] = [$left, $top, $size];
    }
    return $picture;
}

/** @return array{url:string,symbol:string,crop?:array} */
function ll_tools_family_get_avatar(int $user_id): array {
    if (!ll_tools_family_parent_ids($user_id)) {
        $id = (string) get_user_meta($user_id, ll_tools_family_adult_avatar_meta_key(), true);
        return ll_tools_family_adult_avatar_picture(isset(ll_tools_family_adult_avatar_labels()[$id]) ? $id : 'default');
    }
    $avatar = (string) get_user_meta($user_id, ll_tools_family_avatar_meta_key(), true);
    if (ctype_digit($avatar)) {
        return ll_tools_family_avatar_photo((int) $avatar);
    }
    $symbol = in_array($avatar, LL_TOOLS_FAMILY_ANIMAL_SYMBOLS, true) ? $avatar : '';
    return ['url' => '', 'symbol' => $symbol];
}

/** @return int[] */
function ll_tools_family_avatar_parents(int $child_id): array {
    return ll_tools_family_is_child_eligible($child_id)
        ? array_values(array_filter(ll_tools_family_parent_ids($child_id), 'll_tools_family_can_manage_profiles'))
        : [];
}

function ll_tools_family_avatar_pool(): array {
    $configured = array_slice((array) get_option(LL_TOOLS_FAMILY_AVATAR_POOL_OPTION, []), 0, 30);
    $ids = [];
    foreach ($configured as $id) {
        if ((is_int($id) || is_string($id)) && ctype_digit((string) $id) && (int) $id > 0) {
            $ids[(int) $id] = true;
        }
    }
    if ($ids) {
        _prime_post_caches(array_keys($ids), false, true);
    }
    $choices = [];
    foreach (array_keys($ids) as $id) {
        $picture = ll_tools_family_avatar_photo($id);
        if ($picture['url'] === '') {
            continue;
        }
        $label = trim(wp_strip_all_tags((string) get_post_meta($id, '_wp_attachment_image_alt', true)));
        if ($label === '') {
            $label = trim(wp_strip_all_tags(get_the_title($id)));
        }
        $choices[] = $picture + [
            'value' => (string) $id,
            'label' => $label !== '' ? $label : sprintf(
                /* translators: %d: picture number in the avatar picker. */
                __('Animal picture %d', 'll-tools-text-domain'), count($choices) + 1
            ),
        ];
    }
    if ($choices) {
        return $choices;
    }

    $animal_names = [
        __('Cat', 'll-tools-text-domain'),
        __('Dog', 'll-tools-text-domain'),
        __('Bird', 'll-tools-text-domain'),
        __('Horse', 'll-tools-text-domain'),
        __('Goat', 'll-tools-text-domain'),
        __('Sheep', 'll-tools-text-domain'),
        __('Hen', 'll-tools-text-domain'),
        __('Cow', 'll-tools-text-domain'),
        __('Rabbit', 'll-tools-text-domain'),
        __('Squirrel', 'll-tools-text-domain'),
        __('Fox', 'll-tools-text-domain'),
        __('Owl', 'll-tools-text-domain'),
    ];
    return array_map(
        static fn(string $symbol, string $label): array => ['value' => $symbol, 'url' => '', 'symbol' => $symbol, 'label' => $label],
        LL_TOOLS_FAMILY_ANIMAL_SYMBOLS, $animal_names
    );
}

function ll_tools_family_avatar_choices_for_parents(int $child_id, array $parents, bool $refresh = false): array {
    $siblings = array_values(array_diff(array_unique(array_merge(...array_map('ll_tools_family_child_ids', $parents))), [$child_id]));
    if ($refresh) {
        wp_cache_delete_multiple($siblings, 'user_meta');
    }
    if ($siblings) {
        update_meta_cache('user', $siblings);
    }
    $key = ll_tools_family_avatar_meta_key();
    $selected = (string) get_user_meta($child_id, $key, true);
    $used = array_fill_keys(array_map(static fn(int $id): string => (string) get_user_meta($id, $key, true), $siblings), true);
    return array_map(static function (array $choice) use ($selected, $used): array {
        return $choice + [
            'selected' => $choice['value'] === $selected,
            'available' => !isset($used[$choice['value']]),
        ];
    }, ll_tools_family_avatar_pool());
}

function ll_tools_family_avatar_choices(int $user_id): array {
    if (ll_tools_family_can_manage_profiles($user_id)) {
        return ll_tools_family_adult_avatar_choices($user_id);
    }
    $parents = ll_tools_family_avatar_parents($user_id);
    return $parents ? ll_tools_family_avatar_choices_for_parents($user_id, $parents) : [];
}

/** Serialize picture assignments and changes across every parent shared by siblings. */
function ll_tools_family_with_avatar_locks(int $child_id, callable $change): array|bool|WP_Error {
    $parents = ll_tools_family_avatar_parents($child_id);
    if (!$parents) {
        return new WP_Error('ll_family_avatar_not_allowed', __('Only linked child profiles can choose a picture.', 'll-tools-text-domain'), 403);
    }
    sort($parents, SORT_NUMERIC);
    $leases = [];
    try {
        foreach ($parents as $id) {
            $lease = ll_tools_mutation_job_acquire('family-avatar', (string) $id);
            if (is_wp_error($lease)) {
                return new WP_Error('ll_family_avatar_busy', __('Please try changing your picture again.', 'll-tools-text-domain'), 409);
            }
            $leases[] = $lease;
        }
        wp_cache_delete($child_id, 'user_meta');
        $current_parents = ll_tools_family_avatar_parents($child_id);
        sort($current_parents, SORT_NUMERIC);
        if ($current_parents !== $parents) {
            return new WP_Error('ll_family_avatar_busy', __('Please try changing your picture again.', 'll-tools-text-domain'), 409);
        }
        return $change($parents);
    } finally {
        foreach (array_reverse($leases) as $lease) {
            ll_tools_mutation_job_release($lease);
        }
    }
}

/** Assign once. Validate a requested picture, or prefer animals the child's siblings do not have yet. */
function ll_tools_family_assign_avatar(int $user_id, string $preferred = ''): bool {
    return ll_tools_family_with_avatar_locks($user_id, static function (array $parents) use ($user_id, $preferred): bool {
        $avatar = ll_tools_family_get_avatar($user_id);
        if ($avatar['url'] !== '' || $avatar['symbol'] !== '') {
            return true;
        }
        $choices = ll_tools_family_avatar_choices_for_parents($user_id, $parents, true);
        $unused = array_values(array_filter($choices, static fn(array $choice): bool => $choice['available']));
        if ($preferred !== '') {
            return in_array($preferred, array_column($unused, 'value'), true)
                && (bool) update_user_meta($user_id, ll_tools_family_avatar_meta_key(), $preferred);
        }
        $pool = $unused ?: $choices;
        $value = $pool[wp_rand(0, count($pool) - 1)]['value'];
        return (bool) update_user_meta($user_id, ll_tools_family_avatar_meta_key(), $value);
    }) === true;
}

/** Change the authenticated user's picture. Callers supply the trusted user ID. */
function ll_tools_family_change_avatar(int $user_id, string $value): array|WP_Error {
    if (ll_tools_family_can_manage_profiles($user_id)) {
        return ll_tools_family_change_adult_avatar($user_id, $value);
    }
    return ll_tools_family_change_child_avatar($user_id, $value);
}

function ll_tools_family_get_child_avatar_settings(int $parent_id, int $child_id): array|WP_Error {
    if (!ll_tools_family_is_linked($parent_id, $child_id)) {
        return ll_tools_family_child_settings_forbidden();
    }
    return [
        'avatar' => ll_tools_family_get_avatar($child_id),
        'choices' => ll_tools_family_avatar_choices($child_id),
    ];
}

/** A parent setting requires a current relationship, even after taking the sibling locks. */
function ll_tools_family_change_child_avatar(int $child_id, string $value, int $parent_id = 0): array|WP_Error {
    if ($parent_id !== 0 && !ll_tools_family_is_linked($parent_id, $child_id)) {
        return ll_tools_family_child_settings_forbidden();
    }
    return ll_tools_family_with_avatar_locks($child_id, static function (array $parents) use ($child_id, $value, $parent_id): array|WP_Error {
        if ($parent_id !== 0 && !in_array($parent_id, $parents, true)) {
            return ll_tools_family_child_settings_forbidden();
        }
        $choices = ll_tools_family_avatar_choices_for_parents($child_id, $parents, true);
        $choice = array_column($choices, null, 'value')[$value] ?? null;
        if (!$choice || !$choice['available']) {
            $details = [
                'choices' => $choices,
                'avatar' => ll_tools_family_get_avatar($child_id),
            ];
            if (!$choice) {
                return ll_tools_family_avatar_invalid($details);
            }
            return new WP_Error('ll_family_avatar_taken', __('A sibling already uses this picture.', 'll-tools-text-domain'), ['status' => 409] + $details);
        }
        if (!$choice['selected'] && !update_user_meta($child_id, ll_tools_family_avatar_meta_key(), $value)) {
            return new WP_Error('ll_family_avatar_save_failed', __('Your picture could not be saved. Try again.', 'll-tools-text-domain'), 503);
        }
        foreach ($choices as &$option) {
            $option['selected'] = $option['value'] === $value;
        }
        unset($option);
        return ['avatar' => array_intersect_key($choice, ['url' => true, 'symbol' => true, 'crop' => true]), 'choices' => $choices];
    });
}

function ll_tools_family_change_adult_avatar(int $user_id, string $value): array|WP_Error {
    $choices = ll_tools_family_adult_avatar_choices($user_id);
    $choice = array_column($choices, null, 'value')[$value] ?? null;
    if (!$choice) {
        return ll_tools_family_avatar_invalid(['choices' => $choices, 'avatar' => ll_tools_family_get_avatar($user_id)]);
    }
    $key = ll_tools_family_adult_avatar_meta_key();
    if (!$choice['selected'] && !update_user_meta($user_id, $key, $value) && get_user_meta($user_id, $key, true) !== $value) {
        return new WP_Error('ll_family_avatar_save_failed', __('Your picture could not be saved. Try again.', 'll-tools-text-domain'), 503);
    }
    foreach ($choices as &$option) {
        $option['selected'] = $option['value'] === $value;
    }
    unset($option);
    return ['avatar' => ll_tools_family_adult_avatar_picture($value), 'choices' => $choices];
}

function ll_tools_family_avatar_invalid(array $details = []): WP_Error {
    return new WP_Error('ll_family_avatar_invalid', __('Choose an available profile picture.', 'll-tools-text-domain'), ['status' => 400] + $details);
}
