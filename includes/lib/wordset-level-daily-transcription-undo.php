<?php
if (!defined('ABSPATH')) { exit; }

function ll_tools_daily_transcription_undo_descriptor(array $queue): ?array {
    $id = array_key_last($queue['approved']);
    $receipt = $id === null ? null : $queue['approved'][$id];
    if (!is_array($receipt) || !isset($receipt['undo_revision'])) { return null; }
    return ['recording_id' => (int) $id, 'revision' => $receipt['undo_revision']];
}

/** Keep an older approve request from accepting a recording again after Undo. */
function ll_tools_daily_transcription_action_revision(array $queue, array $item): string {
    $token = $queue['reopened'][$item['id']] ?? '';
    return $token === '' ? $item['revision'] : hash('sha256', $item['revision'] . '|' . $token);
}

/** Delete exactly the credited review event and restore the proven previous progress row. */
function ll_tools_daily_transcription_restore_progress(int $uid, int $wordset_id, array $receipt): bool {
    global $wpdb;
    $tables = ll_tools_user_progress_table_names();
    $where = ['user_id' => $uid, 'word_id' => $receipt['word_id']];
    $deleted = $wpdb->delete($tables['events'], $where + [
        'wordset_id' => $wordset_id, 'event_uuid' => $receipt['event_uuid'], 'event_type' => 'word_outcome', 'mode' => 'practice',
    ]);
    if ($deleted !== 1 || $wpdb->last_error !== '') { return false; }
    $row = $receipt['before_progress'];
    if ($row === null) {
        $restored = $wpdb->delete($tables['words'], $where);
    } else {
        unset($row['user_id'], $row['word_id']);
        $restored = $wpdb->update($tables['words'], $row, $where);
    }
    return $restored === 1 && $wpdb->last_error === '';
}

/** A confirmed concurrent change must not leave a stale intent blocking the editor. */
function ll_tools_daily_transcription_cancel_undo(int $uid, int $wordset_id, array &$state, array &$queue, array $command, string $day): WP_Error {
    $next_state = $state;
    $next_queue = $queue;
    unset($next_state['undo_intents'][$wordset_id]);
    if (empty($next_state['undo_intents'])) { unset($next_state['undo_intents']); }
    $descriptor = ['recording_id' => $command['recording_id'], 'revision' => $command['revision']];
    if ($day === $state['day'] && ll_tools_daily_transcription_undo_descriptor($queue) === $descriptor) {
        unset($next_queue['approved'][$descriptor['recording_id']]['undo_revision']);
    }
    if (!ll_tools_daily_transcription_save_state($uid, $wordset_id, $next_state, $next_queue)) {
        return ll_tools_daily_transcription_save_error('intent');
    }
    $state = $next_state;
    $queue = $next_queue;
    return ll_tools_daily_transcription_conflict();
}

/** Reverse the latest exact approval, with a durable intent for nontransactional recording metadata. */
function ll_tools_daily_transcription_undo(int $uid, int $wordset_id, array &$state, array &$queue, array $submission = []) {
    $intent = $state['undo_intents'][$wordset_id] ?? null;
    $command = $intent ?? $submission;
    $recording_id = $command['recording_id'];
    $revision = $command['revision'];
    if (!$intent && !isset($queue['approved'][$recording_id]) && ($queue['last_undo'] ?? null) === $command) { return true; }
    if (!$intent && ll_tools_daily_transcription_undo_descriptor($queue) !== $command) {
        return ll_tools_daily_transcription_conflict();
    }
    $receipt = $intent ? $intent['receipt'] : $queue['approved'][$recording_id];
    $day = $intent ? $intent['day'] : $state['day'];

    ll_tools_wordset_transcription_review_load_runtime();
    $engine = ll_tools_daily_transcription_storage_engine();
    if ($engine === '') { return ll_tools_daily_transcription_save_error('storage'); }
    $scope = ll_tools_recording_write_acquire($recording_id);
    if (is_wp_error($scope)) { return $scope; }
    $transaction = null;
    $committed = false;
    try {
        $item = ll_tools_daily_transcription_item($wordset_id, $recording_id, false);
        if (is_wp_error($item)) { return $item; }
        $approved = $item && hash_equals($receipt['approved_revision'], $item['revision']);
        $started = $intent && $item && $item['needs_review'] && hash_equals($receipt['content_revision'], $item['revision']);
        if (!$item || $item['word_id'] !== $receipt['word_id'] || (!$approved && !$started)
            || (!$intent && $item['needs_review'])) {
            return ll_tools_daily_transcription_cancel_undo($uid, $wordset_id, $state, $queue, $command, $day);
        }

        if ($engine === 'myisam' && !$intent) {
            $progress = ll_tools_daily_transcription_progress_row($uid, $item['word_id']);
            if (is_wp_error($progress)) { return $progress; }
            if (!$progress || !hash_equals($receipt['after_progress_revision'], ll_tools_daily_transcription_progress_revision($progress))) {
                return ll_tools_daily_transcription_cancel_undo($uid, $wordset_id, $state, $queue, $command, $day);
            }
            $next_state = $state;
            $next_state['undo_intents'][$wordset_id] = $command + ['day' => $day, 'receipt' => $receipt];
            if (!ll_tools_daily_transcription_save_state($uid, $wordset_id, $next_state, $queue)) {
                return ll_tools_daily_transcription_save_error('intent');
            }
            $state = $next_state;
        }

        $transaction = ll_tools_user_progress_begin_event_transaction();
        if (!$transaction || !ll_tools_user_progress_lock_user_for_event($uid)) { return ll_tools_daily_transcription_save_error('transaction'); }
        $progress = ll_tools_daily_transcription_progress_row($uid, $item['word_id']);
        if (is_wp_error($progress)) { return $progress; }
        if (!$progress || !hash_equals($receipt['after_progress_revision'], ll_tools_daily_transcription_progress_revision($progress))) {
            ll_tools_user_progress_rollback_event_transaction($transaction, $uid);
            $transaction = null;
            return ll_tools_daily_transcription_cancel_undo($uid, $wordset_id, $state, $queue, $command, $day);
        }

        // Flag first so a retry can recognize a partially restored MyISAM recording.
        ll_tools_ipa_keyboard_set_recording_review_state_unlocked($recording_id, true, 'recording_text');
        $note_key = ll_tools_ipa_keyboard_review_note_meta_key();
        if ($receipt['before_note'] !== '' && get_post_meta($recording_id, $note_key, true) === '') {
            ll_tools_recording_update_post_meta($recording_id, $note_key, wp_slash($receipt['before_note']));
        }
        if ($item['text'] !== $receipt['before_text']) {
            // This is a verified previous value from the same field, including any original whitespace.
            if ($receipt['before_text'] === '') {
                ll_tools_recording_delete_post_meta($recording_id, 'recording_text');
            } else {
                ll_tools_recording_update_post_meta($recording_id, 'recording_text', wp_slash($receipt['before_text']));
            }
        }
        if (ll_tools_recording_write_error($recording_id)
            || get_post_meta($recording_id, 'recording_text', true) !== $receipt['before_text']
            || !ll_tools_ipa_keyboard_recording_field_needs_review($recording_id, 'recording_text')) {
            return ll_tools_daily_transcription_save_error('review_flag');
        }
        if ($receipt['content_revision'] !== $receipt['approved_revision']) {
            ll_tools_ipa_keyboard_update_recording_validation($recording_id);
            ll_tools_ipa_keyboard_mark_aggregates_stale($wordset_id);
        }
        if (!ll_tools_daily_transcription_restore_progress($uid, $wordset_id, $receipt)) {
            return ll_tools_daily_transcription_save_error('progress');
        }

        $next_queue = $queue;
        if ($day === $state['day']) {
            unset($next_queue['approved'][$recording_id]);
            $next_queue['pending'] = array_values(array_unique([$recording_id, ...$next_queue['pending']]));
            $next_queue['skipped'] = array_values(array_diff($next_queue['skipped'], [$recording_id]));
            $next_queue['reopened'][$recording_id] = $revision;
            $next_queue['last_undo'] = ['recording_id' => $recording_id, 'revision' => $revision];
        }
        $next_state = $state;
        unset($next_state['undo_intents'][$wordset_id]);
        if (empty($next_state['undo_intents'])) { unset($next_state['undo_intents']); }
        $committed = ll_tools_daily_transcription_save_state($uid, $wordset_id, $next_state, $next_queue)
            && ll_tools_mutation_job_owns($scope['lease']) && ll_tools_user_progress_commit_event_transaction($transaction);
        if (!$committed) { return ll_tools_daily_transcription_save_error('receipt'); }
        $queue = $next_queue;
        $state = $next_state;
        return true;
    } finally {
        if ($transaction && !$committed) {
            ll_tools_user_progress_rollback_event_transaction($transaction, $uid);
            wp_cache_delete($wordset_id, 'term_meta');
            ll_tools_ipa_keyboard_mark_aggregates_stale($wordset_id);
        }
        wp_cache_delete($recording_id, 'post_meta');
        ll_tools_user_progress_clear_user_cache($uid);
        ll_tools_recording_write_release($scope);
    }
}
