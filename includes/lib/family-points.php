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

// Freeze the old inclusive lower bound once per site, even for inactive families.
function ll_tools_family_points_start_utc(): ?string {
    $key = 'll_tools_family_points_start_utc';
    $start = get_option($key);
    if ($start === false) {
        add_option($key, time() - 30 * DAY_IN_SECONDS, '', true);
        $start = get_option($key);
    }
    return is_numeric($start) && (int) $start > 0 ? gmdate('Y-m-d H:i:s', (int) $start) : null;
}
add_action('init', 'll_tools_family_points_start_utc');

function ll_tools_family_points_saved_meta_key(): string {
    return '_ll_tools_family_points_saved_' . get_current_blog_id();
}

/** Use the same credit rules for standings and for retiring detail rows. */
function ll_tools_family_points_condition(): string {
    return "((event_type = 'word_exposure' AND mode NOT IN ('gender', 'self-check'))
          OR (mode = 'self-check' AND event_type = 'word_outcome' AND is_correct = 1)
          OR (mode = 'gender' AND event_type = 'word_outcome')
          OR (mode = 'listening' AND event_type = 'listening_activity'))";
}

/**
 * Preserve earned coins when retiring details in a retention batch, resetting
 * a course or deleting a word. Personal data erasure deliberately bypasses
 * this helper and removes both the journal and the saved total.
 *
 * @param string $where Internal event scope with wpdb placeholders.
 */
function ll_tools_family_points_retire_events(string $where, array $args): int|false {
    global $wpdb;
    $start = ll_tools_family_points_start_utc();
    if ($start === null || empty(ll_tools_user_progress_core_engine_status()['ready'])) {
        return false;
    }

    $table = ll_tools_user_progress_table_names()['events'];
    $earns = ll_tools_family_points_condition();
    $key = ll_tools_family_points_saved_meta_key();
    $transaction = ll_tools_user_progress_begin_event_transaction();
    if (!$transaction) { return false; }
    $credits = [];
    $committed = false;
    try {
        // Lock the matching rows until their exact count has been removed.
        // Return just one aggregate per learner, even on a whole-course reset.
        $groups = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, COUNT(*) AS records,
                    SUM(created_at BETWEEN %s AND %s AND {$earns}) AS earned
             FROM {$table} WHERE {$where} GROUP BY user_id ORDER BY user_id FOR UPDATE",
            array_merge([$start, gmdate('Y-m-d H:i:s')], $args)
        ));
        if ($wpdb->last_error !== '' || !is_array($groups)) { return false; }
        $expected = 0;
        foreach ($groups as $group) {
            $expected += (int) $group->records;
            if ($group->user_id > 0 && $group->earned > 0) {
                $credits[(int) $group->user_id] = (int) $group->earned;
            }
        }

        $deleted = $expected ? $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE {$where}", $args)) : 0;
        if ($deleted !== $expected) { return false; }

        foreach ($credits as $id => $points) {
            // Serialize the first insert as well as increments across concurrent cleanups.
            $owner = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $id));
            if ($wpdb->last_error !== '') { return false; }
            if ($owner === null) { continue; } // Do not recreate metadata for a removed account.
            $written = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->usermeta} SET meta_value = CAST(meta_value AS UNSIGNED) + %d
                 WHERE user_id = %d AND meta_key = %s",
                $points, $id, $key
            ));
            if ($written === 0) {
                $written = $wpdb->insert($wpdb->usermeta, [
                    'user_id' => $id, 'meta_key' => $key, 'meta_value' => $points,
                ]);
            }
            if ($written !== 1) { return false; }
        }
        $committed = ll_tools_user_progress_commit_event_transaction($transaction);
        return $committed ? $deleted : false;
    } finally {
        if (!$committed) {
            ll_tools_user_progress_rollback_event_transaction($transaction, 0);
        }
        foreach ($credits as $id => $_) {
            wp_cache_delete($id, 'user_meta');
        }
    }
}

/** Read both sides of activity cleanup in one database snapshot. */
function ll_tools_family_points_totals(array $ids, int $now): ?array {
    global $wpdb;
    $start = ll_tools_family_points_start_utc();
    if ($start === null) { return null; }
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    $table = ll_tools_user_progress_table_names()['events'];
    $earns = ll_tools_family_points_condition();
    $counts = $wpdb->get_results($wpdb->prepare(
        "SELECT user_id, SUM(credits) AS points FROM (
            SELECT user_id, COUNT(*) AS credits FROM {$table}
            WHERE user_id IN ({$placeholders}) AND created_at >= %s AND created_at <= %s
              AND {$earns}
            GROUP BY user_id
            UNION ALL
            SELECT user_id, CAST(meta_value AS UNSIGNED) FROM {$wpdb->usermeta}
            WHERE user_id IN ({$placeholders}) AND meta_key = %s
         ) AS totals GROUP BY user_id",
        array_merge($ids, [$start, gmdate('Y-m-d H:i:s', $now)], $ids, [ll_tools_family_points_saved_meta_key()])
    ), OBJECT_K);
    return $wpdb->last_error === '' ? $counts : null;
}

/** Family coins earned across wordsets since the site's fixed starting instant. */
function ll_tools_family_points_standings(int $viewer_id, ?int $now = null): array|WP_Error {
    $members = ll_tools_family_points_members($viewer_id);
    if (!$members) { return []; }

    $counts = ll_tools_family_points_totals(array_keys($members), $now ?? time());
    if ($counts === null) {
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
