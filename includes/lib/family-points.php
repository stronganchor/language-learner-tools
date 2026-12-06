<?php
if (!defined('ABSPATH')) { exit; }

/**
 * A child can compare with parents and their children. A parent can compare with
 * their own children and those children's other parents. Stop at that boundary:
 * a co-parent's other children can belong to a different household.
 *
 * @return array<int,WP_User> Site members keyed by user ID.
 */
function ll_tools_family_points_members(int $viewer_id): array {
    if ($viewer_id <= 0) { return []; }
    $viewer_is_parent = ll_tools_family_can_manage_profiles($viewer_id);
    $parents = $viewer_is_parent ? [$viewer_id] : ll_tools_family_avatar_parents($viewer_id);
    if (!$parents) { return []; }

    $ids = array_fill_keys($parents, true);
    $ids[$viewer_id] = true;
    foreach ($parents as $parent_id) {
        $children = ll_tools_family_child_ids($parent_id);
        if ($children) { cache_users($children); }
        foreach ($children as $child_id) {
            if (!ll_tools_family_is_linked($parent_id, $child_id)) { continue; }
            $ids[$child_id] = true;
            if ($viewer_is_parent) {
                foreach (ll_tools_family_avatar_parents($child_id) as $other_parent_id) {
                    $ids[$other_parent_id] = true;
                }
            }
        }
    }
    if (count($ids) < 2) { return []; }

    $members = [];
    foreach (array_keys($ids) as $id) {
        $user = get_userdata($id);
        if ($user instanceof WP_User) { $members[$id] = $user; }
    }
    return $members;
}

/** Family coins earned across wordsets during the last 30 × 24 hours. */
function ll_tools_family_points_standings(int $viewer_id, ?int $now = null): array|WP_Error {
    global $wpdb;
    $members = ll_tools_family_points_members($viewer_id);
    if (!$members) { return []; }

    $now ??= time();
    $ids = array_keys($members);
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    $table = ll_tools_user_progress_table_names()['events'];
    $counts = $wpdb->get_results($wpdb->prepare(
        "SELECT user_id, COUNT(*) AS points FROM {$table}
         WHERE user_id IN ({$placeholders}) AND created_at >= %s AND created_at <= %s
           AND ((event_type = 'word_exposure' AND mode NOT IN ('gender', 'self-check'))
             OR (mode = 'self-check' AND event_type = 'word_outcome' AND is_correct = 1)
             OR (mode = 'gender' AND event_type = 'word_outcome')
             OR (mode = 'listening' AND event_type = 'listening_activity'))
         GROUP BY user_id",
        array_merge($ids, [gmdate('Y-m-d H:i:s', $now - 30 * DAY_IN_SECONDS), gmdate('Y-m-d H:i:s', $now)])
    ), OBJECT_K);
    if ($wpdb->last_error !== '') {
        return new WP_Error('ll_family_points_unavailable', __('Could not load progress.', 'll-tools-text-domain'), 503);
    }

    $rows = [];
    foreach ($members as $id => $member) {
        $profile = wp_array_slice_assoc(ll_tools_family_child_profile($member), [
            'id', 'name', 'initial', 'avatarUrl', 'avatarSymbol', 'avatarCrop',
        ]);
        $rows[] = $profile + ['points' => (int) ($counts[$id]->points ?? 0)];
    }
    usort($rows, static function (array $a, array $b): int {
        return ($b['points'] <=> $a['points'])
            ?: ll_tools_locale_compare_strings($a['name'], $b['name'])
            ?: ($a['id'] <=> $b['id']);
    });
    $previous_points = null;
    $rank = 0;
    foreach ($rows as $position => &$row) {
        if ($row['points'] !== $previous_points) {
            $rank = $position + 1;
            $previous_points = $row['points'];
        }
        $row['rank'] = $rank;
        $row['leader'] = $rank === 1 && $row['points'] > 0;
    }
    unset($row);
    return $rows;
}

function ll_tools_family_points_ajax(): void {
    ll_tools_public_static_cache_send_auth_bypass_headers();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_send_json_error(['message' => __('Only POST requests are supported.', 'll-tools-text-domain')], 405);
    }
    $nonce = $_POST['nonce'] ?? '';
    if (!is_user_logged_in() || !is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), 'll_tools_family_switch')) {
        wp_send_json_error(['message' => __('Your session expired. Refresh and try again.', 'll-tools-text-domain')], 403);
    }
    $rows = ll_tools_family_points_standings(get_current_user_id());
    if (is_wp_error($rows)) {
        wp_send_json_error(['message' => $rows->get_error_message()], (int) $rows->get_error_data());
    }
    wp_send_json_success(['rows' => $rows]);
}
add_action('wp_ajax_ll_tools_family_points', 'll_tools_family_points_ajax');
