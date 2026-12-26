<?php
if (!defined('ABSPATH')) { exit; }

function ll_tools_daily_transcription_storage_engine(): string {
    global $wpdb;
    $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($wpdb->postmeta)), ARRAY_A);
    $engine = strtolower(trim((string) ($status['Engine'] ?? '')));
    return in_array($engine, ['innodb', 'myisam'], true) && !empty(ll_tools_user_progress_core_engine_status()['ready'])
        && !empty(ll_tools_user_progress_runtime_schema_status()['ready']) ? $engine : '';
}

/** Capture the exact progress row under the learner and progress-row locks. */
function ll_tools_daily_transcription_progress_row(int $uid, int $word_id) {
    global $wpdb;
    $table = ll_tools_user_progress_table_names()['words'];
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE user_id = %d AND word_id = %d FOR UPDATE", $uid, $word_id), ARRAY_A);
    return $wpdb->last_error === '' ? $row : ll_tools_daily_transcription_save_error('progress');
}

function ll_tools_daily_transcription_progress_revision(array $row): string {
    ksort($row);
    return ll_tools_wordset_transcription_review_revision('daily_orthography_progress', $row);
}

/** Save the sanitized spelling under the recording lease. Metadata hooks queue validation. */
function ll_tools_daily_transcription_write_approval(array $item, string $wanted) {
    $recording_id = $item['id'];
    if ($wanted !== $item['text']) {
        ll_tools_recording_update_post_meta($recording_id, 'recording_text', wp_slash($wanted));
        if (ll_tools_recording_write_error($recording_id)
            || (string) get_post_meta($recording_id, 'recording_text', true) !== $wanted) {
            return ll_tools_daily_transcription_save_error('recording_text');
        }
    }
    if ($item['needs_review']) {
        ll_tools_ipa_keyboard_set_recording_review_state_unlocked($recording_id, false, 'recording_text');
    }
    if (ll_tools_recording_write_error($recording_id)
        || (string) get_post_meta($recording_id, 'recording_text', true) !== $wanted
        || ll_tools_ipa_keyboard_recording_field_needs_review($recording_id, 'recording_text')) {
        return ll_tools_daily_transcription_save_error('review_flag');
    }
    return true;
}

/** Stage one approved revision before nontransactional writes, and resume it under both existing locks. */
function ll_tools_daily_transcription_approve(int $uid, int $wordset_id, array &$state, array &$queue, array $submission = []) {
    $intent = $state['approval_intents'][$wordset_id] ?? null;
    $approval = $intent ?? $submission;
    $recording_id = $approval['id'];
    $revision = $approval['revision'];
    $text = $approval['text'];
    $day = $approval['day'];
    $now = $approval['timestamp'];
    ll_tools_wordset_transcription_review_load_runtime();
    $engine = ll_tools_daily_transcription_storage_engine();
    if ($engine === '') { return ll_tools_daily_transcription_save_error('storage'); }

    $scope = ll_tools_recording_write_acquire($recording_id);
    if (is_wp_error($scope)) { return $scope; }
    $transaction = null;
    $committed = false;
    try {
        $item = ll_tools_daily_transcription_item($wordset_id, $recording_id, !$intent);
        if (is_wp_error($item)) { return $item; }
        $content_revision = $approval['content_revision'] ?? $revision;
        $unchanged = $item && hash_equals($content_revision, $item['revision']);
        $started = $intent && $item && hash_equals($intent['approved_revision'], $item['revision']);
        if ((!$unchanged && !$started) || ($intent && (!$item || $intent['word_id'] !== $item['word_id']
            || (!$item['needs_review'] && !$started)))) {
            if ($intent) {
                $new_state = $state;
                unset($new_state['approval_intents'][$wordset_id]);
                if (!ll_tools_daily_transcription_save_state($uid, $wordset_id, $new_state, $queue)) {
                    return ll_tools_daily_transcription_save_error('intent');
                }
                $state = $new_state;
            }
            return ll_tools_daily_transcription_conflict();
        }

        // Unedited approval preserves the exact published draft.
        $wanted = $intent ? $intent['text'] : ($text === $item['text'] ? $item['text'] : ll_tools_word_grid_sanitize_non_ipa_text($text));
        if ($wanted === '') { return new WP_Error('invalid_request', __('Invalid request.', 'll-tools-text-domain'), ['status' => 400]); }
        $text_hash = $intent['submitted_hash'] ?? hash('sha256', $text);
        $approved_revision = ll_tools_wordset_transcription_review_revision('daily_orthography', [$recording_id, $item['audio_url'], $wanted]);
        $before_text = $intent ? ($intent['before_text'] ?? null) : $item['text'];
        $before_note = $intent ? ($intent['before_note'] ?? '')
            : (string) get_post_meta($recording_id, ll_tools_ipa_keyboard_review_note_meta_key(), true);
        $event = ll_tools_daily_transcription_progress_event($uid, $wordset_id, $item, $day, $now);
        if (is_wp_error($event)) { return ll_tools_daily_transcription_save_error('recording_event'); }

        if ($engine === 'myisam' && !$intent) {
            $state['approval_intents'][$wordset_id] = [
                'id' => $recording_id, 'word_id' => $item['word_id'], 'revision' => $revision, 'content_revision' => $content_revision,
                'approved_revision' => $approved_revision, 'before_text' => $before_text, 'before_note' => $before_note,
                'text' => $wanted, 'submitted_hash' => $text_hash, 'day' => $day, 'timestamp' => $now,
            ];
            if (!ll_tools_daily_transcription_save_state($uid, $wordset_id, $state, $queue)) {
                return ll_tools_daily_transcription_save_error('intent');
            }
        }

        if ($engine === 'innodb') {
            $transaction = ll_tools_user_progress_begin_event_transaction();
            if (!$transaction) { return ll_tools_daily_transcription_save_error('transaction'); }
        }
        $saved = ll_tools_daily_transcription_write_approval($item, $wanted);
        if (is_wp_error($saved)) { return $saved; }
        if ($started && $approved_revision !== $content_revision) {
            // An older interrupted request may have tried to validate inline after writing this text.
            ll_tools_ipa_keyboard_schedule_recording_validation($recording_id);
        }
        if (!$transaction) {
            // MyISAM changes are already durable. Progress and its receipt still commit together.
            $transaction = ll_tools_user_progress_begin_event_transaction();
        }
        if (!$transaction || !ll_tools_user_progress_lock_user_for_event($uid)) {
            return ll_tools_daily_transcription_save_error('transaction');
        }

        $before_progress = ll_tools_daily_transcription_progress_row($uid, $item['word_id']);
        if (is_wp_error($before_progress)) { return $before_progress; }
        $stats = ll_tools_process_progress_events_batch_locked($uid, [$event]);
        if (($stats['processed'] ?? 0) !== 1) { return ll_tools_daily_transcription_save_error('progress'); }
        $after_progress = ll_tools_daily_transcription_progress_row($uid, $item['word_id']);
        if (!is_array($after_progress)) { return ll_tools_daily_transcription_save_error('progress'); }
        $next_queue = $queue;
        if ($day === $state['day']) {
            $next_queue['pending'] = array_values(array_diff($next_queue['pending'], [$recording_id]));
            $next_queue['skipped'] = array_values(array_diff($next_queue['skipped'], [$recording_id]));
            $next_queue['approved'][$recording_id] = ['revision' => $revision, 'submitted_hash' => $text_hash];
            if ($before_text !== null) {
                $next_queue['approved'][$recording_id] += [
                    'undo_revision' => hash('sha256', wp_generate_uuid4()), 'approved_revision' => $approved_revision,
                    'content_revision' => $content_revision, 'before_text' => $before_text, 'before_note' => $before_note,
                    'word_id' => $item['word_id'], 'event_uuid' => $event['event_uuid'], 'before_progress' => $before_progress,
                    'after_progress_revision' => ll_tools_daily_transcription_progress_revision($after_progress),
                ];
            }
        }
        $next_state = $state;
        unset($next_state['approval_intents'][$wordset_id]);
        if (empty($next_state['approval_intents'])) { unset($next_state['approval_intents']); }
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
