<?php
if (!defined('WPINC')) { die; }

const LL_TOOLS_FAMILY_MAX_CHILD_PROFILES = 12;
const LL_TOOLS_FAMILY_DEFAULT_CHILD_AGE_RANGE = '10+';
const LL_TOOLS_FAMILY_MIN_BIRTH_YEAR = 1900;

function ll_tools_family_parent_meta_key(): string {
    return '_ll_tools_family_parent_' . get_current_blog_id();
}

/** @return int[] */
function ll_tools_family_parent_ids(int $user_id): array {
    return array_values(array_unique(array_filter(
        array_map('intval', get_user_meta($user_id, ll_tools_family_parent_meta_key(), false)),
        static fn(int $id): bool => $id > 0
    )));
}

function ll_tools_family_age_range_meta_key(): string {
    return '_ll_tools_family_age_range_' . get_current_blog_id();
}

function ll_tools_family_birth_year_meta_key(): string {
    return '_ll_tools_family_birth_year_' . get_current_blog_id();
}

function ll_tools_family_current_year(): int {
    return (int) current_datetime()->format('Y');
}

/** Birth year can be omitted. Store only a year, never a full date. */
function ll_tools_family_validate_birth_year(mixed $value): int|null|WP_Error {
    if ($value === null) {
        return null;
    }
    if (is_int($value) || (is_string($value) && strlen($value) <= 16)) {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^[0-9]{4}$/D', $value)
            && (int) $value >= LL_TOOLS_FAMILY_MIN_BIRTH_YEAR && (int) $value <= ll_tools_family_current_year()) {
            return (int) $value;
        }
    }
    return new WP_Error('ll_family_invalid_birth_year', __('Enter a valid birth year.', 'll-tools-text-domain'), 400);
}

function ll_tools_family_child_birth_year(int $child_id): ?int {
    $year = ll_tools_family_validate_birth_year(get_user_meta($child_id, ll_tools_family_birth_year_meta_key(), true));
    return is_int($year) ? $year : null;
}

/** Earlier versions used 5+ for the standard learning view. */
function ll_tools_family_normalize_age_range(mixed $range): string {
    return match ($range) {
        '0-4', '5-9', '10+' => $range,
        '5+' => LL_TOOLS_FAMILY_DEFAULT_CHILD_AGE_RANGE,
        default => '',
    };
}

/** Use the age the learner turns this calendar year. Older profiles may only have a saved age range. */
function ll_tools_child_profile_age_range(?int $user_id = null): string {
    $user_id ??= get_current_user_id();
    if ($user_id < 1 || !ll_tools_family_parent_ids($user_id)) {
        return '';
    }
    $birth_year = ll_tools_family_child_birth_year($user_id);
    if ($birth_year !== null) {
        $age = ll_tools_family_current_year() - $birth_year;
        return $age < 5 ? '0-4' : ($age < 10 ? '5-9' : LL_TOOLS_FAMILY_DEFAULT_CHILD_AGE_RANGE);
    }
    return ll_tools_family_normalize_age_range(get_user_meta($user_id, ll_tools_family_age_range_meta_key(), true))
        ?: LL_TOOLS_FAMILY_DEFAULT_CHILD_AGE_RANGE;
}

function ll_tools_is_young_child_profile(?int $user_id = null): bool {
    return ll_tools_child_profile_age_range($user_id) === '0-4';
}

function ll_tools_is_middle_child_profile(?int $user_id = null): bool {
    return ll_tools_child_profile_age_range($user_id) === '5-9';
}

/** Ages below 10 have a smaller set of study modes and progress tools. */
function ll_tools_is_restricted_child_profile(?int $user_id = null): bool {
    return in_array(ll_tools_child_profile_age_range($user_id), ['0-4', '5-9'], true);
}

function ll_tools_enqueue_child_feedback(): void {
    $age_range = ll_tools_child_profile_age_range();
    if ($age_range === '') {
        return;
    }

    $handle = 'll-tools-child-feedback';
    ll_enqueue_asset_by_timestamp('/js/child-feedback.js', $handle, [], true);
    wp_add_inline_script($handle, 'window.llToolsChildFeedbackAge = ' . wp_json_encode($age_range) . ';', 'before');
}
add_action('wp_enqueue_scripts', 'll_tools_enqueue_child_feedback', 5);

function ll_tools_family_invalid_age_range(): WP_Error {
    return new WP_Error('ll_family_invalid_age_range', __('Choose a valid age range.', 'll-tools-text-domain'), 400);
}

/** The caller supplies the authenticated parent or an explicitly authorized parent for site maintenance. */
function ll_tools_family_set_child_age_range(int $parent_id, int $child_id, string $age_range): array|WP_Error {
    if (!ll_tools_family_is_linked($parent_id, $child_id)) {
        return new WP_Error('ll_family_age_not_allowed', __('Only a linked parent can change this age range.', 'll-tools-text-domain'), 403);
    }
    $age_range = ll_tools_family_normalize_age_range($age_range);
    if ($age_range === '') {
        return ll_tools_family_invalid_age_range();
    }
    $key = ll_tools_family_age_range_meta_key();
    if (!update_user_meta($child_id, $key, $age_range) && get_user_meta($child_id, $key, true) !== $age_range) {
        return new WP_Error('ll_family_age_save_failed', __('The age range could not be saved. Try again.', 'll-tools-text-domain'), 500);
    }
    return ['childId' => $child_id, 'ageRange' => ll_tools_child_profile_age_range($child_id)];
}

function ll_tools_family_child_settings_forbidden(): WP_Error {
    return new WP_Error('ll_family_child_settings_not_allowed', __('Only a linked parent can edit this child profile.', 'll-tools-text-domain'), 403);
}

/** The caller supplies the authenticated parent or an explicitly authorized parent for site maintenance. */
function ll_tools_family_set_child_birth_year(int $parent_id, int $child_id, mixed $birth_year): array|WP_Error {
    if (!ll_tools_family_is_linked($parent_id, $child_id)) {
        return ll_tools_family_child_settings_forbidden();
    }
    $birth_year = ll_tools_family_validate_birth_year($birth_year);
    if (is_wp_error($birth_year)) {
        return $birth_year;
    }
    $key = ll_tools_family_birth_year_meta_key();
    if ($birth_year === null) {
        delete_user_meta($child_id, $key);
    } else {
        update_user_meta($child_id, $key, $birth_year);
    }
    $saved = $birth_year === null ? !metadata_exists('user', $child_id, $key)
        : (string) get_user_meta($child_id, $key, true) === (string) $birth_year;
    if (!$saved) {
        return new WP_Error('ll_family_birth_year_save_failed', __('The birth year could not be saved. Try again.', 'll-tools-text-domain'), 500);
    }
    return ['childId' => $child_id, 'birthYear' => $birth_year, 'ageRange' => ll_tools_child_profile_age_range($child_id)];
}

function ll_tools_family_set_child_display_name(int $parent_id, int $child_id, string $name): array|WP_Error {
    if (!ll_tools_family_is_linked($parent_id, $child_id)) {
        return ll_tools_family_child_settings_forbidden();
    }
    $name = trim(sanitize_text_field($name));
    if ($name === '' || strlen($name) > 160) {
        return new WP_Error('ll_family_child_name', __('Enter a name for the child profile.', 'll-tools-text-domain'), 400);
    }
    $updated = wp_update_user(['ID' => $child_id, 'display_name' => wp_slash($name)]);
    $child = get_user_by('id', $child_id);
    if (is_wp_error($updated) || !$child || $child->display_name !== $name) {
        return new WP_Error('ll_family_child_name_save_failed', __('The name could not be saved. Try again.', 'll-tools-text-domain'), 500);
    }
    return ['childId' => $child_id, 'name' => $name, 'initial' => ll_tools_family_profile_initial($name)];
}

function ll_tools_family_is_site_user(WP_User $user): bool {
    return $user->exists() && !($user->spam ?? false) && !($user->deleted ?? false)
        && (!is_multisite() || is_user_member_of_blog($user->ID));
}

function ll_tools_family_can_manage_profiles(int $user_id): bool {
    $user = get_user_by('id', $user_id);
    return $user instanceof WP_User && ll_tools_family_is_site_user($user)
        && user_can($user, 'read') && !ll_tools_family_parent_ids($user_id);
}

function ll_tools_family_is_child_eligible(int $user_id): bool {
    $user = get_user_by('id', $user_id);
    if (!($user instanceof WP_User) || !ll_tools_family_is_site_user($user)
        || is_super_admin($user_id) || !user_can($user, 'read')) {
        return false;
    }

    $roles = (array) $user->roles;
    if (count($roles) !== 1 || !array_intersect($roles, ['ll_tools_learner', 'subscriber'])) {
        return false;
    }
    // Wordfence's own-account login-security link does not grant site privileges.
    $learner_caps = ['read', 'level_0', 'exist', 'll_tools_learner', 'subscriber', 'wfls_show_login_security'];
    return !array_diff(array_keys(array_filter((array) $user->allcaps)), $learner_caps);
}

function ll_tools_family_is_linked(int $parent_id, int $child_id): bool {
    return $parent_id > 0 && $child_id > 0 && $parent_id !== $child_id
        && in_array($parent_id, ll_tools_family_parent_ids($child_id), true)
        && ll_tools_family_can_manage_profiles($parent_id) && ll_tools_family_is_child_eligible($child_id);
}

/** @return int[] */
function ll_tools_family_child_ids(int $parent_id): array {
    return array_map('intval', get_users([
        'blog_id' => get_current_blog_id(),
        'meta_key' => ll_tools_family_parent_meta_key(),
        'meta_value' => (string) $parent_id,
        'fields' => 'ID',
        'number' => LL_TOOLS_FAMILY_MAX_CHILD_PROFILES,
        'orderby' => ['display_name' => 'ASC', 'ID' => 'ASC'],
        'count_total' => false,
    ]));
}

/** Link an existing learner. Only trusted server-side callers may supply these IDs. */
function ll_tools_family_link_child(int $parent_id, int $child_id) {
    if ($parent_id === $child_id || !ll_tools_family_can_manage_profiles($parent_id)
        || !ll_tools_family_is_child_eligible($child_id) || ll_tools_family_child_ids($child_id)) {
        return new WP_Error('ll_family_invalid_relationship', __('Choose a learner account for this child profile.', 'll-tools-text-domain'));
    }
    if (in_array($parent_id, ll_tools_family_parent_ids($child_id), true)) {
        return true;
    }
    if (count(ll_tools_family_child_ids($parent_id)) >= LL_TOOLS_FAMILY_MAX_CHILD_PROFILES) {
        return new WP_Error('ll_family_child_limit', __('You have reached the child profile limit.', 'll-tools-text-domain'));
    }
    if (!add_user_meta($child_id, ll_tools_family_parent_meta_key(), $parent_id)) {
        return new WP_Error('ll_family_link_failed', __('The child profile could not be linked.', 'll-tools-text-domain'));
    }
    clean_user_cache($child_id);
    return true;
}

function ll_tools_family_child_profile(WP_User $user): array {
    $avatar = ll_tools_family_get_avatar((int) $user->ID);
    $name = (string) ($user->display_name ?: $user->user_login);
    return [
        'id' => (int) $user->ID,
        'name' => $name,
        'initial' => ll_tools_family_profile_initial($name),
        'ageRange' => ll_tools_child_profile_age_range((int) $user->ID),
        'avatarUrl' => $avatar['url'],
        'avatarSymbol' => $avatar['symbol'],
        'avatarCrop' => $avatar['crop'] ?? [],
    ];
}

function ll_tools_family_list_child_profiles(int $parent_id): array {
    if (!ll_tools_family_can_manage_profiles($parent_id)) {
        return [];
    }
    $ids = ll_tools_family_child_ids($parent_id);
    if ($ids) {
        cache_users($ids);
    }
    $profiles = [];
    foreach ($ids as $id) {
        $user = get_user_by('id', $id);
        if ($user instanceof WP_User && ll_tools_family_is_child_eligible($id)) {
            $profiles[] = ll_tools_family_child_profile($user);
        }
    }
    return $profiles;
}

/** Create a learner who can sign in through a linked parent without an email address. */
function ll_tools_family_create_child(
    array $parent_ids,
    string $name,
    string $login = '',
    string $age_range = LL_TOOLS_FAMILY_DEFAULT_CHILD_AGE_RANGE,
    string $preferred_avatar = '',
    int|string|null $birth_year = null
) {
    $parent_ids = array_values(array_unique(array_map('intval', $parent_ids)));
    sort($parent_ids, SORT_NUMERIC);
    $name = trim(sanitize_text_field($name));
    if ($name === '' || strlen($name) > 160) {
        return new WP_Error('ll_family_child_name', __('Enter a name for the child profile.', 'll-tools-text-domain'), ['status' => 400]);
    }
    $age_range = ll_tools_family_normalize_age_range($age_range);
    if ($age_range === '') {
        return ll_tools_family_invalid_age_range();
    }
    $birth_year = ll_tools_family_validate_birth_year($birth_year);
    if (is_wp_error($birth_year)) {
        return $birth_year;
    }
    if (!$parent_ids || array_filter($parent_ids, static fn(int $id): bool => !ll_tools_family_can_manage_profiles($id))) {
        return new WP_Error('ll_family_no_parent', __('You cannot add a child profile from this account.', 'll-tools-text-domain'), ['status' => 403]);
    }
    if ($login !== '' && (!validate_username($login) || strlen($login) > 60)) {
        return new WP_Error('ll_family_child_login', __('Choose a valid username for the child profile.', 'll-tools-text-domain'), ['status' => 400]);
    }

    $leases = [];
    try {
        foreach ($parent_ids as $id) {
            $lease = ll_tools_mutation_job_acquire('family-child-create', (string) $id);
            if (is_wp_error($lease)) {
                return $lease;
            }
            $leases[] = $lease;
        }
        // Repeated submissions of the same name in the parent's menu keep the existing profile.
        $known = $login !== '' ? get_user_by('login', $login) : null;
        if ($login === '' && count($parent_ids) === 1) {
            foreach (ll_tools_family_list_child_profiles($parent_ids[0]) as $profile) {
                if ($profile['name'] === $name) {
                    $known = get_user_by('id', $profile['id']);
                    break;
                }
            }
        }
        if ($known instanceof WP_User) {
            if ((string) $known->display_name === $name
                && !array_filter($parent_ids, static fn(int $id): bool => !ll_tools_family_is_linked($id, (int) $known->ID))) {
                return ll_tools_family_child_profile($known);
            }
            return new WP_Error('ll_family_child_login_used', __('That username is already in use.', 'll-tools-text-domain'), ['status' => 409]);
        }

        if (array_filter($parent_ids, static fn(int $id): bool =>
            count(ll_tools_family_child_ids($id)) >= LL_TOOLS_FAMILY_MAX_CHILD_PROFILES)) {
            return new WP_Error('ll_family_child_limit', __('You have reached the child profile limit.', 'll-tools-text-domain'), ['status' => 409]);
        }
        ll_tools_register_or_refresh_learner_role();
        $profile_meta = [ll_tools_family_age_range_meta_key() => $age_range];
        if ($birth_year !== null) {
            $profile_meta[ll_tools_family_birth_year_meta_key()] = $birth_year;
        }
        $child_id = wp_insert_user([
            'user_login' => $login !== '' ? $login : 'll-child-' . wp_generate_uuid4(),
            'user_pass' => wp_generate_password(48, true, true),
            'display_name' => $name,
            'nickname' => $name,
            'role' => 'll_tools_learner',
            'meta_input' => $profile_meta,
        ]);
        if (is_wp_error($child_id)) {
            return $child_id;
        }
        // Persist the age settings before the account becomes switchable from any parent.
        $ready = get_user_meta($child_id, ll_tools_family_age_range_meta_key(), true) === $age_range
            && ll_tools_family_child_birth_year($child_id) === $birth_year;
        foreach ($parent_ids as $id) {
            if (!$ready) break;
            $ready = !is_wp_error(ll_tools_family_link_child($id, $child_id));
        }
        if (!$ready || !ll_tools_family_assign_avatar($child_id, $preferred_avatar)) {
            if (is_multisite()) {
                require_once ABSPATH . 'wp-admin/includes/ms.php';
                wpmu_delete_user($child_id);
            } else {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($child_id);
            }
            return new WP_Error('ll_family_child_create_failed', __('The child profile could not be created. Try again.', 'll-tools-text-domain'));
        }
        return ll_tools_family_child_profile(get_user_by('id', $child_id));
    } finally {
        foreach (array_reverse($leases) as $lease) {
            ll_tools_mutation_job_release($lease);
        }
    }
}

function ll_tools_family_create_child_ajax(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_send_json_error(['code' => 'll_family_post_required'], 405);
    }
    $requested = isset($_POST['redirect_to']) && is_string($_POST['redirect_to']) ? wp_unslash($_POST['redirect_to']) : '';
    ll_tools_login_window_switch_to_frontend_request_locale(ll_tools_family_switch_redirect_url($requested));
    $parent_id = get_current_user_id();
    $nonce = isset($_POST['_ajax_nonce']) && is_string($_POST['_ajax_nonce']) ? wp_unslash($_POST['_ajax_nonce']) : '';
    if (ll_tools_family_switch_browser_token($parent_id) === '' || !wp_verify_nonce($nonce, 'll_tools_family_switch')) {
        wp_send_json_error([
            'code' => 'll_family_invalid_nonce',
            'message' => __('This page has expired. Refresh it and try again.', 'll-tools-text-domain'),
        ], 403);
    }
    $name = isset($_POST['display_name']) && is_string($_POST['display_name']) ? wp_unslash($_POST['display_name']) : '';
    $has_birth_year = array_key_exists('birth_year', $_POST);
    $birth_year = ll_tools_family_validate_birth_year($has_birth_year ? wp_unslash($_POST['birth_year']) : null);
    // Cached forms from before the profile settings rollout may still send their range.
    $age_range = !$has_birth_year && array_key_exists('age_range', $_POST) ? $_POST['age_range'] : LL_TOOLS_FAMILY_DEFAULT_CHILD_AGE_RANGE;
    $child = is_wp_error($birth_year) ? $birth_year : ll_tools_family_create_child(
        [$parent_id], $name, '', is_string($age_range) ? wp_unslash($age_range) : '', '', $birth_year
    );
    if (is_wp_error($child)) {
        $details = $child->get_error_data();
        wp_send_json_error([
            'code' => $child->get_error_code(),
            'message' => $child->get_error_message(),
        ], (int) (is_array($details) ? ($details['status'] ?? 400) : ($details ?: 400)));
    }
    wp_send_json_success(['child' => $child + ['birthYear' => ll_tools_family_child_birth_year($child['id'])]]);
}
add_action('wp_ajax_ll_tools_family_create_child', 'll_tools_family_create_child_ajax');
