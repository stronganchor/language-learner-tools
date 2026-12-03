<?php
if (!defined('ABSPATH')) { exit; }

function ll_tools_user_study_store_stars(int $user_id, array $ids): bool {
    if (!ll_tools_user_progress_update_meta_verified($user_id, LL_TOOLS_USER_STARRED_META, $ids)) {
        return false;
    }
    // Metadata filters can report a handled update without writing the requested value.
    return get_user_meta($user_id, LL_TOOLS_USER_STARRED_META, true) === $ids;
}

/**
 * Apply idempotent word-level changes to the current learner's stored list.
 * Read after acquiring the shared progress/privacy lock so other tabs' edits survive.
 *
 * @param int[] $add_ids
 * @param int[] $remove_ids
 * @return array|WP_Error
 */
function ll_tools_user_study_set_stars_request(int $user_id, array $add_ids, array $remove_ids) {
    return ll_tools_offline_app_run_user_data_write_locked($user_id, static function () use ($user_id, $add_ids, $remove_ids) {
        return ll_tools_user_study_apply_star_edits_locked($user_id, $add_ids, $remove_ids);
    });
}

/** Called only while holding this learner's shared progress/privacy lock. */
function ll_tools_user_study_apply_star_edits_locked(int $user_id, array $add_ids, array $remove_ids) {
    if (!ll_tools_child_profile_allows_stars($user_id)) {
        return new WP_Error('star_unavailable', __('You do not have permission.', 'll-tools-text-domain'), ['status' => 403]);
    }
    if ((!$add_ids && !$remove_ids) || array_intersect($add_ids, $remove_ids)) {
        return new WP_Error('invalid_star_change', __('Invalid request.', 'll-tools-text-domain'), ['status' => 400]);
    }
    global $wpdb;
    $wpdb->last_error = '';
    $stored = get_user_meta($user_id, LL_TOOLS_USER_STARRED_META, true);
    if ($wpdb->last_error !== '' || ($stored !== '' && !is_array($stored))) {
        return new WP_Error('star_state_unavailable', __('Something went wrong. Please try again.', 'll-tools-text-domain'), ['status' => 503]);
    }
    $current = array_filter(array_map('intval', (array) $stored), static fn ($id) => $id > 0);
    $ids = array_fill_keys($current, true);
    foreach ($remove_ids as $id) { unset($ids[$id]); }
    foreach ($add_ids as $id) { $ids[$id] = true; }
    $next = array_keys($ids);
    // If the administrator lowers the limit, still allow removing existing stars.
    if (count($next) > max(count($current), ll_tools_user_study_state_array_limit('starred_word_ids'))) {
        return new WP_Error('star_limit_reached', __('Unable to save changes.', 'll-tools-text-domain'), ['status' => 422]);
    }
    if ($next !== $current && !ll_tools_user_study_store_stars($user_id, $next)) {
        return new WP_Error('star_save_failed', __('Something went wrong. Please try again.', 'll-tools-text-domain'), ['status' => 503]);
    }
    return ['starred_word_ids' => $next];
}

function ll_tools_user_study_set_star_ajax(): void {
    ll_tools_user_study_require_save_access();
    if (isset($_POST['word_id']) && in_array($_POST['starred'] ?? '', ['0', '1'], true)) {
        $add = $_POST['starred'] === '1';
        $raw_adds = $add ? [$_POST['word_id']] : [];
        $raw_removes = $add ? [] : [$_POST['word_id']];
    } else {
        $raw_adds = $_POST['add_ids'] ?? [];
        $raw_removes = $_POST['remove_ids'] ?? [];
    }
    $adds = ll_tools_user_study_parse_request_id_collection($raw_adds, 'word_ids');
    $removes = ll_tools_user_study_parse_request_id_collection($raw_removes, 'word_ids');
    if (is_wp_error($adds) || is_wp_error($removes)) {
        ll_tools_user_study_send_request_collection_error(is_wp_error($adds) ? $adds : $removes);
    }
    $result = ll_tools_user_study_set_stars_request(get_current_user_id(), $adds, $removes);
    if (is_wp_error($result)) {
        if (!empty($result->get_error_data()['retryable'])) {
            ll_tools_offline_app_send_user_data_write_error($result);
        }
        wp_send_json_error(['code' => $result->get_error_code(), 'message' => $result->get_error_message()], $result->get_error_data()['status']);
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_ll_user_study_set_star', 'll_tools_user_study_set_star_ajax');
