<?php
if (!defined('WPINC')) { die; }

/** Called after the review endpoint verifies the word, speaker and revision under lock. */
function ll_voice_review_replace(int $audio_id, array $file) {
    if (!ll_voice_review_allowed()) { return ll_voice_review_error(403); }
    foreach (['name', 'tmp_name', 'size', 'error', 'type'] as $key) {
        if (isset($file[$key]) && !is_scalar($file[$key])) {
            return new WP_Error('invalid_audio', __('Invalid audio upload.', 'll-tools-text-domain'), ['status' => 400]);
        }
    }
    // Reuse the recorder's uploaded-file, audio content, size and MIME validation.
    // A new take is always raw audio, even for a recorder with auto-processing enabled.
    $upload = ll_tools_save_preserved_original_recording_upload($file, 'voice-review-' . wp_generate_uuid4(), time());
    if (is_wp_error($upload)) { return $upload; }
    return ll_voice_review_commit_replacement($audio_id, $upload);
}

/** Roll back only this request's uncommitted draft. Preserve both files on an ambiguous result. */
function ll_voice_review_discard_staged_take(int $source_id, int $draft_id, string $file): void {
    $source = ll_audio_processor_read_post_state($source_id);
    if ($source['post_type'] !== 'word_audio') { return; }
    if ($draft_id > 0) {
        $draft = ll_audio_processor_read_post_state($draft_id);
        if ($draft_id === $source_id || $draft['post_type'] !== 'word_audio' || $draft['post_status'] !== 'draft') {
            return;
        }
        // Deleting a child runs the parent's last-published-audio check. A failed
        // upload must never change the original word's status or legacy pointer.
        if ($draft['post_parent']) {
            wp_update_post(['ID' => $draft_id, 'post_parent' => 0]);
            $draft = ll_audio_processor_read_post_state($draft_id);
            if (!$draft['known'] || $draft['post_parent']) { return; }
        }
        if (!wp_delete_post($draft_id, true)) { return; }
    }
    if (str_starts_with(wp_basename($file), 'voice-review-')) {
        wp_delete_file_from_directory($file, wp_get_upload_dir()['basedir']);
    }
}

/**
 * Commit the recorder's newly uploaded file. The original remains active until
 * the complete replacement can be read back as a normal processor queue item.
 *
 * @param array{file_path:string,relative_path:string} $upload Server-side upload result.
 * @return int|WP_Error
 */
function ll_voice_review_commit_replacement(int $audio_id, array $upload) {
    global $wpdb;
    $error = ll_voice_review_error();
    if ($audio_id <= 0 || in_array($upload['relative_path'], ll_voice_archive_paths($audio_id), true)) {
        return $error;
    }
    $new_id = 0;
    $lease = [];
    $committed = false;
    try {
        $old = get_post($audio_id);
        $user_id = get_current_user_id();
        $speaker = (int) get_post_meta($audio_id, 'speaker_user_id', true);
        if (!ll_voice_review_allowed() || !$old || $old->post_type !== 'word_audio'
            || ($speaker > 0 ? $speaker : (int) $old->post_author) !== $user_id
            || !$old->post_parent || get_post_type($old->post_parent) !== 'words') {
            return $error;
        }
        $word_id = (int) $old->post_parent;
        $path = $upload['relative_path'];
        $sha1 = ll_tools_get_recording_upload_sha1_for_file($upload['file_path']);
        if ($sha1 === '' || !ll_tools_audio_relative_file_exists($path)
            || wp_normalize_path(ABSPATH . ltrim($path, '/')) !== wp_normalize_path($upload['file_path'])) {
            return $error;
        }
        $type_args = ['fields' => 'ids', 'orderby' => 'term_id'];
        $types = wp_get_post_terms($audio_id, 'recording_type', $type_args);
        if (is_wp_error($types) || $wpdb->last_error !== '') { return $error; }
        $metadata = [
            'speaker_user_id' => (string) $user_id,
            'recording_date' => current_time('mysql'),
            'audio_file_path' => $path,
            '_ll_raw_recording_format' => '.' . strtolower(pathinfo($path, PATHINFO_EXTENSION)),
            ll_tools_get_recording_upload_sha1_meta_key() => $sha1,
            '_ll_needs_audio_processing' => '1',
        ];
        // IPA, processing settings, approvals and attribution describe the old take.
        foreach (['recording_text', 'recording_translation'] as $key) {
            $value = get_post_meta($audio_id, $key, true);
            if (!is_string($value) || $wpdb->last_error !== '') { return $error; }
            if ($value !== '') { $metadata[$key] = $value; }
        }
        $preserve = ll_tools_should_keep_original_audio_for_audio_post($audio_id);
        if ($wpdb->last_error !== '') { return $error; }

        // Keep the draft detached until all metadata and recording types are ready.
        $inserted = wp_insert_post(wp_slash([
            'post_type' => 'word_audio', 'post_status' => 'draft',
            'post_title' => get_post_field('post_title', $word_id, 'raw'), 'post_author' => $user_id,
        ]), true);
        if (!$inserted || is_wp_error($inserted)) { return $error; }
        $new_id = (int) $inserted;
        $lease = ll_audio_processor_acquire_delete_lock($new_id);
        if (empty($lease['acquired'])) { return $error; }
        foreach ($metadata as $key => $value) {
            ll_tools_recording_update_post_meta($new_id, $key, wp_slash($value));
            if (ll_tools_recording_write_error($new_id)) { return $error; }
        }
        if ($preserve) {
            ll_tools_store_original_audio_file_path($new_id, $path, 'recorder_upload');
            $metadata[LL_TOOLS_ORIGINAL_AUDIO_FILE_PATH_META_KEY] = $path;
            $metadata[LL_TOOLS_ORIGINAL_AUDIO_SOURCE_META_KEY] = 'recorder_upload';
        }
        if (is_wp_error(wp_set_object_terms($new_id, array_map('intval', $types), 'recording_type'))
            || is_wp_error(wp_update_post(['ID' => $new_id, 'post_parent' => $word_id], true))) {
            return $error;
        }
        clean_post_cache($new_id);
        $draft = get_post($new_id);
        if (!$draft || $draft->post_type !== 'word_audio' || $draft->post_status !== 'draft'
            || (int) $draft->post_parent !== $word_id || (int) $draft->post_author !== $user_id
            || wp_get_post_terms($new_id, 'recording_type', $type_args) !== $types || $wpdb->last_error !== '') {
            return $error;
        }
        foreach ($metadata as $key => $value) {
            if (get_post_meta($new_id, $key, false) !== [$value]) { return $error; }
        }
        if (!ll_audio_processor_save_lease_is_owned($new_id, $lease)
            || $sha1 !== ll_tools_get_recording_upload_sha1_for_file($upload['file_path'])) {
            return $error;
        }
        // Re-enter the source scope to verify connection ownership after staging.
        $archived = ll_tools_recording_write_run($audio_id, static fn() => ll_voice_review_archive($audio_id, $new_id));
        if ($archived !== true) { return is_wp_error($archived) ? $archived : $error; }
        $committed = true;
    } finally {
        try {
            if (!$committed && (!$new_id || (!empty($lease['acquired']) && ll_audio_processor_save_lease_is_owned($new_id, $lease)))) {
                ll_voice_review_discard_staged_take($audio_id, $new_id, $upload['file_path']);
            }
        } finally {
            if (!empty($lease['acquired'])) { ll_audio_processor_release_delete_lock($lease); }
        }
    }

    if (apply_filters('ll_tools_should_queue_recording_notification', true, $new_id, $word_id, $user_id)) {
        ll_tools_queue_recording_upload_notification($new_id, $user_id);
    }
    return $new_id;
}
