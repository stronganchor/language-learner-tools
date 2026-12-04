<?php
if (!defined('WPINC')) { die; }

/** Validate optional signup rows before creating the adult account. */
function ll_tools_family_registration_validate_children(mixed $submitted): array {
    $result = ['prefill' => [], 'errors' => [], 'children' => []];
    if ($submitted === null || $submitted === '' || $submitted === []) {
        return $result;
    }
    if (!is_array($submitted) || count($submitted) > LL_TOOLS_FAMILY_MAX_CHILD_PROFILES) {
        $result['errors'][] = __('Check the child profiles and try again.', 'll-tools-text-domain');
        return $result;
    }

    $avatar_choices = array_column(ll_tools_family_avatar_pool(), null, 'value');
    $used_avatars = [];
    foreach (array_values($submitted) as $index => $row) {
        $number = $index + 1;
        if (!is_array($row)
            || !is_string($row['first_name'] ?? '')
            || !is_string($row['birth_year'] ?? '')
            || !is_string($row['avatar'] ?? '')) {
            $result['errors'][] = __('Check the child profiles and try again.', 'll-tools-text-domain');
            continue;
        }
        $raw_name = $row['first_name'] ?? '';
        $raw_year = $row['birth_year'] ?? '';
        $raw_avatar = $row['avatar'] ?? '';
        $name = strlen($raw_name) <= 640 ? trim(sanitize_text_field(wp_unslash($raw_name))) : '';
        $birth_year = ll_tools_family_validate_birth_year(wp_unslash($raw_year));
        $avatar = strlen($raw_avatar) <= 32 ? wp_unslash($raw_avatar) : '';
        $valid_name = $name !== '' && strlen($name) <= 160;
        $valid_year = !is_wp_error($birth_year);

        if (!$valid_name) {
            $result['errors'][] = sprintf(
                /* translators: %d: the child profile's position in the signup form. */
                __('Enter a first name for child %d.', 'll-tools-text-domain'),
                $number
            );
        }
        if (!$valid_year) {
            $result['errors'][] = sprintf(
                /* translators: %d: the child profile's position in the signup form. */
                __('Enter a valid birth year for child %d.', 'll-tools-text-domain'),
                $number
            );
        }
        if ($raw_avatar !== '' && (!isset($avatar_choices[$avatar]) || isset($used_avatars[$avatar]))) {
            $result['errors'][] = sprintf(
                /* translators: %d: the child profile's position in the signup form. */
                __('Choose an available picture for child %d.', 'll-tools-text-domain'),
                $number
            );
            $avatar = '';
        }
        if ($avatar !== '') {
            $used_avatars[$avatar] = true;
        }
        $result['prefill'][] = [
            'first_name' => $valid_name ? $name : '',
            'birth_year' => $valid_year ? (string) $birth_year : '',
            'avatar' => $avatar,
        ];
        $result['children'][] = [
            'name' => $name,
            'birth_year' => $valid_year ? $birth_year : null,
            'avatar' => $avatar,
        ];
    }

    if ($result['errors']) {
        $result['children'] = [];
    }
    return $result;
}

/** Create validated profiles for the newly registered parent. */
function ll_tools_family_registration_create_children(int $parent_id, array $children): array {
    $result = ['created' => [], 'failed' => 0];
    // Reserve the chosen pictures by creating those profiles before automatic assignments.
    $explicit = array_filter($children, static fn(array $child): bool => $child['avatar'] !== '');
    foreach ($explicit + $children as $index => $child) {
        // First names need not be unique within a family.
        $profile = ll_tools_family_create_child(
            [$parent_id],
            $child['name'],
            'll-child-' . wp_generate_uuid4(),
            preferred_avatar: $child['avatar'],
            birth_year: $child['birth_year']
        );
        if (is_wp_error($profile)) {
            $result['failed']++;
        } else {
            $result['created'][$index] = $profile;
        }
    }
    ksort($result['created']);
    $result['created'] = array_values($result['created']);
    return $result;
}
