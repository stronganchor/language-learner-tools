<?php
if (!defined('ABSPATH')) { exit; }

const LL_TOOLS_DAILY_TRANSCRIPTION_LIMIT = 50;

function ll_tools_daily_transcription_meta_key(): string {
    global $wpdb;
    return $wpdb->get_blog_prefix() . 'll_tools_level_daily_transcriptions';
}

function ll_tools_daily_transcription_can_access(int $uid, int $wordset_id, ?bool &$complete = null): bool {
    $complete = true;
    return $uid > 0 && $uid === get_current_user_id() && ll_tools_child_profile_allows_advanced_quizzes($uid)
        && ll_tools_wordset_transcription_review_can_access($wordset_id, $complete);
}

/** Borrow the existing recording editor's course and object authorization for every item. */
function ll_tools_daily_transcription_item(int $wordset_id, int $id, bool $pending_only = true) {
    global $wpdb;
    $wpdb->last_error = '';
    $recording = get_post($id);
    $word = $recording instanceof WP_Post ? get_post((int) $recording->post_parent) : null;
    if ($wpdb->last_error !== '') { return ll_tools_wordset_transcription_review_access_error(false); }
    if (!$recording || !$word || $recording->post_status !== 'publish' || $word->post_status !== 'publish') { return null; }
    $fields = ll_tools_recording_review_fields_from_meta(get_post_meta($id, 'll_auto_transcription_review_fields', true), '');
    if ($wpdb->last_error !== '') { return ll_tools_wordset_transcription_review_access_error(false); }
    if ($pending_only && !$fields['recording_text']) { return null; }
    if (!ll_tools_wordset_transcription_review_can_access_recording($id, $wordset_id, $complete)) {
        return $complete ? null : ll_tools_wordset_transcription_review_access_error(false);
    }

    $audio = ll_tools_word_grid_get_recording_audio_url($id);
    $text = $audio !== '' ? (string) get_post_meta($id, 'recording_text', true) : '';
    if ($wpdb->last_error !== '') { return ll_tools_wordset_transcription_review_access_error(false); }
    if ($audio === '') { return null; }

    return ['id' => $id, 'word_id' => $word->ID, 'audio_url' => $audio, 'text' => $text, 'needs_review' => $fields['recording_text'],
        'revision' => ll_tools_wordset_transcription_review_revision('daily_orthography', [$id, $audio, $text])];
}

/** Fetch a bounded batch of pending orthography rows, then verify flags and permission in PHP. */
function ll_tools_daily_transcription_fill(int $wordset_id, array &$queue) {
    global $wpdb;
    $batch_size = 100;
    $queue_size = 2 * LL_TOOLS_DAILY_TRANSCRIPTION_LIMIT;
    $queued = array_fill_keys(array_merge($queue['pending'], $queue['skipped']), true);
    for ($batch = 0; $batch < 5 && !$queue['end'] && count($queue['pending']) < $queue_size; ++$batch) {
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT a.ID, w.ID AS word_id FROM {$wpdb->posts} a
             INNER JOIN {$wpdb->posts} w ON w.ID = a.post_parent AND w.post_type = 'words' AND w.post_status = 'publish'
             WHERE a.ID > %d AND a.post_type = 'word_audio' AND a.post_status = 'publish'
               AND EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt
                   ON tt.term_taxonomy_id = tr.term_taxonomy_id
                   WHERE tr.object_id = w.ID AND tt.taxonomy = 'wordset' AND tt.term_id = %d)
               AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = a.ID
                   AND pm.meta_key = 'll_auto_transcription_review_fields' AND (pm.meta_value LIKE %s OR pm.meta_value LIKE %s))
             ORDER BY a.ID LIMIT %d", $queue['cursor'], $wordset_id, '%text%', '%ortho%', $batch_size
        ), ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($rows)) { return ll_tools_wordset_transcription_review_access_error(false); }
        $ids = array_map('intval', array_column($rows, 'ID'));
        _prime_post_caches(array_merge($ids, array_map('intval', array_column($rows, 'word_id'))), false, true);
        if ($wpdb->last_error !== '') { return ll_tools_wordset_transcription_review_access_error(false); }
        foreach ($ids as $id) {
            $queue['cursor'] = (int) $id;
            if (isset($queued[$id]) || isset($queue['approved'][$id])) { continue; }
            $item = ll_tools_daily_transcription_item($wordset_id, (int) $id);
            if (is_wp_error($item)) { return $item; }
            if ($item) { $queue['pending'][] = (int) $id; }
            if (count($queue['pending']) >= $queue_size) { return true; }
        }
        $queue['end'] = count($ids) < $batch_size;
    }
    return true;
}

function ll_tools_daily_transcription_state(int $uid, string $day) {
    global $wpdb;
    $wpdb->last_error = '';
    $state = get_user_meta($uid, ll_tools_daily_transcription_meta_key(), true);
    if ($wpdb->last_error !== '' || ($state !== '' && !is_array($state))) {
        return ll_tools_wordset_level_progress_error();
    }
    // An interrupted approval survives rollover until its original study event can be settled.
    return ($state['day'] ?? '') === $day ? $state : ['day' => $day, 'courses' => []]
        + array_intersect_key((array) $state, ['approval_intents' => true, 'undo_intents' => true]);
}

function ll_tools_daily_transcription_save_state(int $uid, int $wordset_id, array $state, array $queue): bool {
    $state['courses'][$wordset_id] = $queue;
    return ll_tools_user_progress_update_meta_verified($uid, ll_tools_daily_transcription_meta_key(), $state, preserve_slashes: true);
}

function ll_tools_daily_transcription_new_queue(int $wordset_id) {
    $queue = ['target' => 0, 'pending' => [], 'skipped' => [], 'approved' => [], 'cursor' => 0, 'end' => false];
    $filled = ll_tools_daily_transcription_fill($wordset_id, $queue);
    if (is_wp_error($filled)) { return $filled; }
    $queue['target'] = min(LL_TOOLS_DAILY_TRANSCRIPTION_LIMIT, count($queue['pending']));
    return $queue;
}

/** The main daily planner calls this with its existing per-learner write lock. */
function ll_tools_daily_transcription_goal(int $uid, int $wordset_id, string $day, bool $allow_board_creation = true) {
    if (!ll_tools_daily_transcription_can_access($uid, $wordset_id, $complete)) {
        return $complete ? null : ll_tools_wordset_transcription_review_access_error(false);
    }
    $state = ll_tools_daily_transcription_state($uid, $day);
    if (is_wp_error($state)) { return $state; }
    $previous = $state['courses'][$wordset_id] ?? null;
    $queue = $previous;
    if ($previous === null) {
        if (!$allow_board_creation) { return new WP_Error('ll_level_daily_board_recheck'); }
        $queue = ll_tools_daily_transcription_new_queue($wordset_id);
        if (is_wp_error($queue)) { return $queue; }
    }
    if (isset($state['approval_intents'][$wordset_id])) {
        if (!$allow_board_creation) { return new WP_Error('ll_level_daily_board_recheck'); }
        // Retry the saved editor action without withholding the rest of the board on a temporary save error.
        ll_tools_daily_transcription_approve($uid, $wordset_id, $state, $queue);
        if (!isset($state['approval_intents'][$wordset_id])) { $previous = $queue; }
    }
    if (isset($state['undo_intents'][$wordset_id])) {
        if (!$allow_board_creation) { return new WP_Error('ll_level_daily_board_recheck'); }
        ll_tools_daily_transcription_undo($uid, $wordset_id, $state, $queue);
        if (!isset($state['undo_intents'][$wordset_id])) { $previous = $queue; }
    }
    // Staff may have opened this course before today's transcriptions arrived. Recheck even older
    // recording IDs for newly flagged text without disturbing pending order, skips or completed goals.
    $done = count($queue['approved']);
    if ($previous !== null && $queue['target'] < LL_TOOLS_DAILY_TRANSCRIPTION_LIMIT
        && (!$queue['target'] || $done < $queue['target'])
        && !isset($state['approval_intents'][$wordset_id]) && !isset($state['undo_intents'][$wordset_id])) {
        if ($queue['end']) {
            $queue['end'] = false;
            $queue['cursor'] = 0;
        }
        $filled = ll_tools_daily_transcription_fill($wordset_id, $queue);
        if (is_wp_error($filled)) { return $filled; }
        $queue['target'] = min(LL_TOOLS_DAILY_TRANSCRIPTION_LIMIT, $done + count($queue['pending']) + count($queue['skipped']));
    }
    // An interrupted approval may already have removed its review flag. Keep the goal reachable until its credit settles.
    if ($previous !== null && !isset($state['approval_intents'][$wordset_id]) && count($queue['approved']) < $queue['target']) {
        $head = ll_tools_daily_transcription_head($wordset_id, $queue);
        if (is_wp_error($head)) { return $head; }
    }
    if ($previous !== $queue) {
        if (!$allow_board_creation) { return new WP_Error('ll_level_daily_board_recheck'); }
        if (!ll_tools_daily_transcription_save_state($uid, $wordset_id, $state, $queue)) {
            return ll_tools_wordset_level_progress_error();
        }
    }
    if (!$queue['target']) { return null; }
    $done = count($queue['approved']);
    return ['reason' => 'orthography', 'mode' => 'orthography', 'target' => $queue['target'],
        'done' => $done, 'count' => max(0, $queue['target'] - $done)]
        + ($done >= $queue['target'] && ll_tools_daily_transcription_undo_descriptor($queue) ? ['undo_available' => true] : []);
}

/** Return a playable head; a skipped item stays at the back even across reloads. */
function ll_tools_daily_transcription_head(int $wordset_id, array &$queue) {
    if (count($queue['approved']) >= $queue['target']) { return null; }
    // Check the ready batch, one refill, and then items previously sent to the back.
    for ($pass = 0; $pass < 3; ++$pass) {
        if (!$queue['pending'] && !$queue['end']) {
            $filled = ll_tools_daily_transcription_fill($wordset_id, $queue);
            if (is_wp_error($filled)) { return $filled; }
        }
        if (!$queue['pending'] && $queue['end'] && !empty($queue['skipped'])) {
            $queue['pending'] = $queue['skipped'];
            $queue['skipped'] = [];
        }
        while ($queue['pending']) {
            $item = ll_tools_daily_transcription_item($wordset_id, $queue['pending'][0]);
            if (is_wp_error($item) || $item) { return $item; }
            // A colleague may already have reviewed or retired this recording.
            array_shift($queue['pending']);
        }
        if ($queue['end'] && empty($queue['skipped'])) {
            $queue['target'] = count($queue['approved']);
            return null;
        }
    }
    return ll_tools_wordset_transcription_review_access_error(false);
}

function ll_tools_daily_transcription_conflict(): WP_Error {
    return new WP_Error('edit_conflict', __('This recording changed. Reload it before editing again.', 'll-tools-text-domain'), ['status' => 409]);
}

function ll_tools_daily_transcription_save_error(string $stage): WP_Error {
    return new WP_Error('ll_daily_transcription_save_failed', __('Could not save the transcription.', 'll-tools-text-domain'),
        ['status' => 503, 'stage' => $stage]);
}

function ll_tools_daily_transcription_progress_event(int $uid, int $wordset_id, array $item, string $day, int $now) {
    global $wpdb;
    $wpdb->last_error = '';
    $recording_types = wp_get_object_terms($item['id'], 'recording_type', ['fields' => 'slugs']);
    if (is_wp_error($recording_types) || $wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    $types = ll_tools_get_word_practice_recording_types_map([$item['word_id']], $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $payload = ['event_source' => 'orthography_review', 'available_recording_types' => $types[$item['word_id']] ?? []];
    foreach ($recording_types as $slug) {
        $type = ll_tools_normalize_practice_recording_type_slug($slug);
        if ($type !== '') { $payload['recording_type'] = $type; break; }
    }
    return [
        'event_uuid' => hash_hmac('sha256', implode('|', ['orthography_review', $uid, $wordset_id, $day, $item['id']]), wp_salt()),
        'event_type' => 'word_outcome', 'mode' => 'practice', 'word_id' => $item['word_id'],
        'wordset_id' => $wordset_id, 'is_correct' => true, 'had_wrong_before' => false, 'payload' => $payload,
        'client_created_at' => gmdate(DATE_ATOM, $now),
    ];
}

require_once __DIR__ . '/wordset-level-daily-transcription-approval.php';
require_once __DIR__ . '/wordset-level-daily-transcription-undo.php';

function ll_tools_daily_transcription_response(string $day, array $queue, ?array $item): array {
    if ($item) {
        $item['revision'] = ll_tools_daily_transcription_action_revision($queue, $item);
        // Resolve the picture only for the authorized recording returned to the editor.
        $image = ll_tools_get_effective_word_image_data_for_word($item['word_id'], 'medium');
        $image_url = esc_url_raw($image['url']);
        if ($image_url !== '') {
            $item['image_url'] = $image_url;
            $item['image_alt'] = ll_tools_word_grid_decode_plain_text_entities($image['alt']);
        }
        unset($item['word_id'], $item['needs_review']);
    }
    $undo = ll_tools_daily_transcription_undo_descriptor($queue);
    return ['day' => $day, 'target' => $queue['target'], 'done' => count($queue['approved']), 'item' => $item]
        + ($undo ? ['undo' => $undo] : []);
}

function ll_tools_daily_transcription_matches_approval(array $approval, string $revision, string $text): bool {
    return hash_equals($approval['revision'], $revision) && hash_equals($approval['submitted_hash'], hash('sha256', $text));
}

function ll_tools_daily_transcription_request(int $uid, array $request, ?int $now = null) {
    foreach (['wordset_id', 'operation', 'day', 'recording_id', 'revision', 'text'] as $key) {
        if (isset($request[$key]) && !is_scalar($request[$key])) {
            return new WP_Error('invalid_request', __('Invalid request.', 'll-tools-text-domain'), ['status' => 400]);
        }
    }
    $operation = (string) ($request['operation'] ?? 'load');
    $wordset_id = absint($request['wordset_id'] ?? 0);
    $id = absint($request['recording_id'] ?? 0);
    $revision = (string) ($request['revision'] ?? '');
    $text = (string) ($request['text'] ?? '');
    $now = $now ?? time();
    $day = ll_tools_wordset_level_day_start($now)->format('Y-m-d');
    if (!in_array($operation, ['summary', 'load', 'approve', 'skip', 'undo'], true)
        || (!in_array($operation, ['summary', 'load'], true) && (!$id || !preg_match('/^[a-f0-9]{64}$/D', $revision)))
        || ($operation === 'approve' && (strlen($text) > 8000 || ll_tools_word_grid_sanitize_non_ipa_text($text) === ''))) {
        return new WP_Error('invalid_request', __('Invalid request.', 'll-tools-text-domain'), ['status' => 400]);
    }
    if (!ll_tools_daily_transcription_can_access($uid, $wordset_id, $complete)) {
        return ll_tools_wordset_transcription_review_access_error($complete);
    }
    if (!empty($request['day']) && $request['day'] !== $day) { return ll_tools_daily_transcription_conflict(); }
    $lock = ll_tools_offline_app_acquire_user_session_lock($uid);
    if ($lock === '') { return ll_tools_offline_app_user_data_write_error('user_data_mutation_lock_unavailable'); }
    try {
        if (ll_tools_offline_app_user_data_write_is_fenced($uid)) {
            return ll_tools_offline_app_user_data_write_error('user_data_privacy_erasure_in_progress');
        }
        // Courses without curriculum levels use the same daily queue without creating a learner board.
        if ($operation === 'summary') {
            $goal = ll_tools_daily_transcription_goal($uid, $wordset_id, $day);
            if (is_wp_error($goal)) { return $goal; }
            return ['review' => ['day' => $day, 'goals' => $goal ? [$goal] : []],
                'next_reset_in' => ll_tools_wordset_level_day_start($now, 1)->getTimestamp() - $now];
        }
        $state = ll_tools_daily_transcription_state($uid, $day);
        if (is_wp_error($state)) { return $state; }
        $previous = $state['courses'][$wordset_id] ?? null;
        $queue = $previous ?? ll_tools_daily_transcription_new_queue($wordset_id);
        if (is_wp_error($queue)) { return $queue; }
        $settled = false;
        $pending = $state['approval_intents'][$wordset_id] ?? null;
        if (is_array($pending)) {
            if ($operation === 'approve' && $id === $pending['id']
                && !ll_tools_daily_transcription_matches_approval($pending, $revision, $text)) {
                return ll_tools_daily_transcription_conflict();
            }
            $settled = ll_tools_daily_transcription_approve($uid, $wordset_id, $state, $queue);
            if (is_wp_error($settled)) { return $settled; }
            $previous = $queue;
        }
        if (isset($state['undo_intents'][$wordset_id])) {
            $settled = ll_tools_daily_transcription_undo($uid, $wordset_id, $state, $queue);
            if (is_wp_error($settled)) { return $settled; }
            $previous = $queue;
        }
        if ($operation === 'undo') {
            $settled = ll_tools_daily_transcription_undo($uid, $wordset_id, $state, $queue, ['recording_id' => $id, 'revision' => $revision]);
            if (is_wp_error($settled)) { return $settled; }
            $previous = $queue;
            $operation = 'load';
        }
        $approved = $operation === 'approve' && isset($queue['approved'][$id]);
        if ($approved && is_array($queue['approved'][$id])
            && !ll_tools_daily_transcription_matches_approval($queue['approved'][$id], $revision, $text)) {
            return ll_tools_daily_transcription_conflict();
        }
        if (!$approved) {
            $item = ll_tools_daily_transcription_head($wordset_id, $queue);
            if (is_wp_error($item)) {
                return $settled ? ll_tools_daily_transcription_response($day, $previous, null) + ['load_pending' => true] : $item;
            }
            if ($operation !== 'load' && !isset($queue['approved'][$id])) {
                if (!$item || $item['id'] !== $id || !hash_equals(ll_tools_daily_transcription_action_revision($queue, $item), $revision)) {
                    return ll_tools_daily_transcription_conflict();
                }
                if ($operation === 'approve') {
                    $saved = ll_tools_daily_transcription_approve($uid, $wordset_id, $state, $queue,
                        ['id' => $id, 'revision' => $revision, 'content_revision' => $item['revision'],
                            'text' => $text, 'day' => $day, 'timestamp' => $now]);
                    if (is_wp_error($saved)) { return $saved; }
                    $previous = $queue;
                    $approved = true;
                } else {
                    $queue['skipped'][] = array_shift($queue['pending']);
                    $item = ll_tools_daily_transcription_head($wordset_id, $queue);
                }
            }
        }
        if ($approved) {
            $item = ll_tools_daily_transcription_head($wordset_id, $queue);
        }
        if (is_wp_error($item)) {
            // The receipt is authoritative even when projecting the next item fails.
            if ($approved || $settled) { return ll_tools_daily_transcription_response($day, $previous, null) + ['load_pending' => true]; }
            return $item;
        }
        if ($previous !== $queue && !ll_tools_daily_transcription_save_state($uid, $wordset_id, $state, $queue)) {
            if ($approved || $settled) { return ll_tools_daily_transcription_response($day, $previous, null) + ['load_pending' => true]; }
            return ll_tools_daily_transcription_save_error('queue');
        }
        return ll_tools_daily_transcription_response($day, $queue, $item);
    } finally {
        ll_tools_offline_app_release_user_session_lock($lock);
    }
}

function ll_tools_daily_transcription_ajax(): void {
    check_ajax_referer('ll_tools_daily_transcription_review', 'nonce');
    if (function_exists('ll_tools_recorder_apply_ajax_locale')) { ll_tools_recorder_apply_ajax_locale(); }
    nocache_headers();
    $result = ll_tools_daily_transcription_request(get_current_user_id(), wp_unslash($_POST));
    if (is_wp_error($result)) {
        $details = $result->get_error_data();
        $payload = ['code' => $result->get_error_code(), 'message' => $result->get_error_message()];
        if (isset($details['stage'])) { $payload['stage'] = $details['stage']; }
        wp_send_json_error($payload, (int) ($details['status'] ?? 503));
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_ll_tools_daily_transcription_review', 'll_tools_daily_transcription_ajax');
