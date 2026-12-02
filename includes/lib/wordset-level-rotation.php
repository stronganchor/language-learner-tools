<?php
if (!defined('ABSPATH')) { exit; }

function ll_tools_wordset_level_rotation_meta_key(): string {
    global $wpdb;
    return $wpdb->get_blog_prefix() . 'll_tools_level_rotation';
}

/** The same recommendation can be open in two tabs or replayed from the offline event journal. */
function ll_tools_wordset_level_rotation_token(int $uid, int $ws, int $level, int $revision, string $slot): string {
    $turn = "$level.$revision.$slot";
    $signature = hash_hmac('sha256', get_current_blog_id() . ":$uid:$ws:$turn", wp_salt('auth'));
    return "$turn.$signature";
}

/** Select the first playable activity after the last turn the learner actually studied. */
function ll_tools_wordset_level_rotation(int $ws, int $uid, int $level, array $categories, array $members,
    array $eligible, array $progress, array $studied, int &$cold_batches, bool $launch_practice = false) {
    global $wpdb;
    $wpdb->last_error = '';
    $history = get_user_meta($uid, ll_tools_wordset_level_rotation_meta_key(), true);
    if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    $previous = $history[$ws][$level] ?? [];
    $slots = array_merge(ll_tools_wordset_level_game_slugs($uid), ['practice']);
    // The next activity after the old Speaking Practice turn was Word Stack.
    $last_slot = $previous['slot'] ?? '';
    $last = array_search($last_slot === 'speaking-practice' ? 'line-up' : $last_slot, $slots, true);
    if ($last !== false) {
        $slots = array_merge(array_slice($slots, $last + 1), array_slice($slots, 0, $last + 1));
    }

    $learned = array_filter($eligible, static fn($word) => $word['status'] === 'mastered');
    // A beginner can also reach the rotation by doing today's core work before mastering the level.
    if (!$learned && $previous) {
        $learned = array_filter($eligible, static fn($word) => $word['status'] !== 'unseen');
    }
    $fresh = array_diff_key($learned, $studied);
    $practice = ll_tools_wordset_level_exact_practice(array_slice($fresh ?: $learned, 0, 12, true), true);
    foreach ($slots as $slot) {
        $activity = $practice;
        if ($slot !== 'practice') {
            $activity = ll_tools_wordset_level_game_for_slug($ws, $uid, $slot, $categories, $members, $studied, $cold_batches, $progress);
            if (!$activity && $studied) {
                // A small level may reuse the same words across several different games.
                $activity = ll_tools_wordset_level_game_for_slug($ws, $uid, $slot, $categories, $members, [], $cold_batches, $progress);
            }
            if (is_wp_error($activity)) {
                // Keep the card usable while optional game media warms. This fallback does not consume a turn.
                return $activity->get_error_code() === 'll_level_progress_preparing' ? $practice : $activity;
            }
        }
        if ($activity) {
            // A fallback Practice button can already be on screen when the next game's media becomes ready.
            if ($launch_practice && $slot !== 'practice') { return $practice; }
            $activity['rotation_turn'] = ll_tools_wordset_level_rotation_token($uid, $ws, $level, (int) ($previous['revision'] ?? 0), $slot);
            return $activity;
        }
    }
    return null;
}

/** Called inside the existing learner-locked event transaction. A stale turn is a successful no-op. */
function ll_tools_wordset_level_credit_rotation(int $uid, array $event): bool {
    global $wpdb;
    $token = $event['payload']['level_rotation_turn'];
    $ws = (int) $event['wordset_id'];
    if (!$ws || $event['mode'] !== 'practice'
        || !preg_match('/\A([1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,14})\.([a-z-]{1,30})\.[a-f0-9]{64}\z/', $token, $parts)) { return true; }
    [, $level, $revision, $slot] = $parts;
    $level = (int) $level;
    $revision = (int) $revision;
    if ($slot === 'practice') {
        if ($event['event_type'] !== 'mode_session_complete' || empty($event['payload']['result'])) { return true; }
    } elseif ($event['event_type'] !== 'word_outcome' || empty($event['is_correct']) || ($event['payload']['game_slug'] ?? '') !== $slot) {
        return true;
    }
    if (!hash_equals(ll_tools_wordset_level_rotation_token($uid, $ws, $level, $revision, $slot), $token)) { return true; }
    $key = ll_tools_wordset_level_rotation_meta_key();
    $wpdb->last_error = '';
    $history = get_user_meta($uid, $key, true);
    if ($wpdb->last_error !== '') { return false; }
    $history = is_array($history) ? $history : [];
    if ((int) ($history[$ws][$level]['revision'] ?? 0) !== $revision) { return true; }
    $history[$ws][$level] = ['slot' => $slot, 'revision' => $revision + 1];
    return (bool) update_user_meta($uid, $key, $history);
}
