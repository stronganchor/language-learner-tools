<?php
/**
 * Admin page for bulk processing uploaded audio recordings
 */

if (!defined('WPINC')) { die; }

function ll_register_audio_processor_page() {
    add_submenu_page(
        'tools.php',
        __('Audio Processor - Language Learner Tools', 'll-tools-text-domain'),
        __('LL Audio Processor', 'll-tools-text-domain'),
        'view_ll_tools',
        'll-audio-processor',
        'll_render_audio_processor_page'
    );
}
add_action('admin_menu', 'll_register_audio_processor_page');

function ll_audio_processor_get_recording_type_icons_map() {
    if (function_exists('ll_get_recording_type_icons_map')) {
        $map = ll_get_recording_type_icons_map();
        if (is_array($map) && !empty($map)) {
            return $map;
        }
    }

    return [
        'isolation'    => '🔍',
        'introduction' => '💬',
        'question'     => '❓',
        'sentence'     => '📝',
        'default'      => '🎙️',
    ];
}

function ll_audio_processor_get_recording_type_icon($slug) {
    if (function_exists('ll_get_recording_type_icon')) {
        return (string) ll_get_recording_type_icon($slug);
    }
    $map = ll_audio_processor_get_recording_type_icons_map();
    $key = sanitize_title((string) $slug);
    if ($key !== '' && !empty($map[$key])) {
        return (string) $map[$key];
    }
    return (string) ($map['default'] ?? '');
}

function ll_audio_processor_get_recording_type_name($slug, $term_name = '') {
    if (function_exists('ll_get_recording_type_name')) {
        return (string) ll_get_recording_type_name($slug, $term_name);
    }
    if ((string) $term_name !== '') {
        return (string) $term_name;
    }
    $normalized = trim((string) $slug);
    if ($normalized === '') {
        return '';
    }
    return ucwords(str_replace(['-', '_'], ' ', $normalized));
}

function ll_audio_processor_get_recording_type_label($slug, $term_name = '') {
    $name = ll_audio_processor_get_recording_type_name($slug, $term_name);
    $icon = ll_audio_processor_get_recording_type_icon($slug);
    return trim($icon . ' ' . $name);
}

function ll_audio_processor_get_page_url($args = []) {
    return add_query_arg($args, admin_url('tools.php?page=ll-audio-processor'));
}

function ll_audio_processor_get_recording_timestamp($recording_date) {
    if (is_numeric($recording_date)) {
        $timestamp = (int) $recording_date;
        return $timestamp > 0 ? $timestamp : 0;
    }

    $recording_date = trim((string) $recording_date);
    if ($recording_date === '') {
        return 0;
    }

    try {
        $timestamp = (new DateTimeImmutable($recording_date, wp_timezone()))->getTimestamp();
        return $timestamp > 0 ? $timestamp : 0;
    } catch (Exception $exception) {
        $fallback = strtotime($recording_date);
        return $fallback ? (int) $fallback : 0;
    }
}

function ll_enqueue_audio_processor_assets($hook) {
    if ($hook !== 'tools_page_ll-audio-processor') return;

    ll_audio_processor_enqueue_assets();
}
add_action('admin_enqueue_scripts', 'll_enqueue_audio_processor_assets');

function ll_audio_processor_enqueue_assets(int $wordset_id = 0): void {
    $recording_type_terms = get_terms([
        'taxonomy'   => 'recording_type',
        'hide_empty' => false,
    ]);

    $recording_type_choices = [];
    if (!is_wp_error($recording_type_terms)) {
        usort($recording_type_terms, static function ($left, $right) {
            if (function_exists('ll_compare_recording_type_slugs')) {
                return ll_compare_recording_type_slugs($left->slug, $right->slug);
            }
            return strnatcasecmp((string) $left->slug, (string) $right->slug);
        });

        foreach ($recording_type_terms as $term) {
            $name = ll_audio_processor_get_recording_type_name($term->slug, $term->name);
            $recording_type_choices[] = [
                'slug' => $term->slug,
                'name' => $name,
                'icon' => ll_audio_processor_get_recording_type_icon($term->slug),
                'label' => ll_audio_processor_get_recording_type_label($term->slug, $term->name),
            ];
        }
    }

    ll_enqueue_asset_by_timestamp('/css/audio-processor.css', 'll-audio-processor-css');
    ll_enqueue_asset_by_timestamp('/js/audio-loudness.js', 'll-tools-audio-loudness', [], true);
    ll_enqueue_asset_by_timestamp('/js/audio-processor.js', 'll-audio-processor-js', ['ll-tools-audio-loudness'], true);

    $settings = [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce(ll_audio_processor_nonce_action($wordset_id)),
        'recordings' => [],
        'deleteConcurrency' => 4,
        'deleteRequestTimeoutMs' => 15000,
        'processRequestTimeoutMs' => 30000,
        'recordingTypes' => $recording_type_choices,
        'recordingTypeIcons' => ll_audio_processor_get_recording_type_icons_map(),
        'i18n' => [
            /* translators: %d: number of processed audio files ready to save */
            'saveConfirmTemplate' => __('Save %d processed audio file(s)?', 'll-tools-text-domain'),
            'saveButtonDefault' => __('Save All Changes', 'll-tools-text-domain'),
            'saveButtonSaving' => __('Saving...', 'll-tools-text-domain'),
            'savePreparing' => __('Preparing uploads...', 'll-tools-text-domain'),
            /* translators: 1: recording title, 2: current item number, 3: total items */
            'saveStatusTemplate' => __('Saving: %1$s (%2$d/%3$d)', 'll-tools-text-domain'),
            /* translators: 1: saved file count, 2: total file count */
            'saveSuccessTemplate' => __('Success! Saved %1$d of %2$d files.', 'll-tools-text-domain'),
            /* translators: 1: confirmed saved count, 2: attempted count, 3: count needing attention */
            'saveReviewSummaryTemplate' => __('%1$d of %2$d recordings confirmed saved. %3$d need attention.', 'll-tools-text-domain'),
            /* translators: %d: recordings remaining in the review */
            'saveRetryTemplate' => __('Retry remaining (%d)', 'll-tools-text-domain'),
            'savePrepareError' => __('Could not prepare this recording. Try again.', 'll-tools-text-domain'),
            'saveUnconfirmed' => __('The server could not confirm this save. Retry to check or finish saving it.', 'll-tools-text-domain'),
            /* translators: 1: files attempted so far, 2: total file count */
            'saveCountTemplate' => __('%1$d of %2$d attempted', 'll-tools-text-domain'),
            'beforeUnloadWarning' => __('Saving is still in progress. Leaving this page will interrupt uploads.', 'll-tools-text-domain'),
            'deleteBeforeUnloadWarning' => __('Deletion is still in progress. Leaving this page may interrupt it.', 'll-tools-text-domain'),
            'editWordButton' => __('Edit word', 'll-tools-text-domain'),
            'saveWordButton' => __('Save changes', 'll-tools-text-domain'),
            'cancelWordButton' => __('Cancel', 'll-tools-text-domain'),
            'wordInputLabel' => __('Word', 'll-tools-text-domain'),
            'wordInputPlaceholder' => __('Enter word', 'll-tools-text-domain'),
            'translationInputLabel' => __('Translation', 'll-tools-text-domain'),
            'translationInputPlaceholder' => __('Enter translation', 'll-tools-text-domain'),
            'wordRequired' => __('Word cannot be empty.', 'll-tools-text-domain'),
            'translationRequired' => __('Translation cannot be empty for this word.', 'll-tools-text-domain'),
            'wordSaving' => __('Saving...', 'll-tools-text-domain'),
            'wordSaveFailed' => __('Could not update word details.', 'll-tools-text-domain'),
            /* translators: %d: number of selected recordings */
            'deleteSelectedConfirmTemplate' => __('Delete %d recording(s)? This action cannot be undone.', 'll-tools-text-domain'),
            'deleteButtonDeleting' => __('Deleting...', 'll-tools-text-domain'),
            /* translators: 1: completed deletion count, 2: total deletion count */
            'deleteProgressTemplate' => __('Deleting %1$d of %2$d...', 'll-tools-text-domain'),
            'deleteSelectedButtonDefault' => __('Delete Selected', 'll-tools-text-domain'),
            'deleteAllButtonDefault' => __('Delete All', 'll-tools-text-domain'),
            /* translators: %d: number of deleted recordings */
            'deleteSuccessTemplate' => __('Deleted %d recording(s).', 'll-tools-text-domain'),
            /* translators: 1: deleted recording count, 2: failed deletion count */
            'deletePartialTemplate' => __('Deleted %1$d recording(s). Failed to delete %2$d.', 'll-tools-text-domain'),
            /* translators: %d: number of failed deletions available to retry */
            'deleteRetryTemplate' => __('Retry %d failed deletion(s)', 'll-tools-text-domain'),
            'deleteSingleSuccess' => __('Recording deleted.', 'll-tools-text-domain'),
            /* translators: 1: deleted recording count, 2: failed deletion count, 3: failed deletion count available to retry */
            'deleteFailureRetryStatusTemplate' => __('Deletion finished: %1$d deleted and %2$d failed. %3$d failed deletion(s) are ready to retry.', 'll-tools-text-domain'),
            /* translators: %d: number of deleted recordings */
            'deleteAllSuccessTemplate' => __('Successfully deleted %d recording(s)', 'll-tools-text-domain'),
            /* translators: %s: recording title */
            'deleteSingleConfirmTemplate' => __('Delete "%s"? This action cannot be undone.', 'll-tools-text-domain'),
            /* translators: %s: recording title */
            'removeFromBatchConfirmTemplate' => __('Remove "%s" from this batch? It will remain unprocessed.', 'll-tools-text-domain'),
            'deleteErrorPrefix' => __('Error:', 'll-tools-text-domain'),
            'deleteFailed' => __('Failed to delete recording', 'll-tools-text-domain'),
            'deleteTimeout' => __('Deletion timed out. It may still finish; retry this recording to confirm.', 'll-tools-text-domain'),
            /* translators: %s: error message */
            'deleteErrorTemplate' => __('Error deleting recording: %s', 'll-tools-text-domain'),
            'recordingFallbackLabel' => __('this recording', 'll-tools-text-domain'),
            'cancelReviewConfirm' => __('Are you sure you want to cancel? All processing will be lost.', 'll-tools-text-domain'),
            'trimLabel' => __('Trim', 'll-tools-text-domain'),
            'noiseReductionLabel' => __('Noise Reduction', 'll-tools-text-domain'),
            'loudnessLabel' => __('Loudness', 'll-tools-text-domain'),
            'recordingTypeLabel' => __('Recording Type', 'll-tools-text-domain'),
            'recordingTypeSelectPlaceholder' => __('Select type', 'll-tools-text-domain'),
            'recordingTypeNoneFound' => __('No recording types found', 'll-tools-text-domain'),
            'removeFromBatchButton' => __('Remove', 'll-tools-text-domain'),
            'removeFromBatchTitle' => __('Remove from this batch', 'll-tools-text-domain'),
            'deleteRecordingButton' => __('Delete', 'll-tools-text-domain'),
            'deleteRecordingTitle' => __('Delete this recording', 'll-tools-text-domain'),
            /* translators: 1: recording title, 2: current item number, 3: total items */
            'processingStatusTemplate' => __('Processing: %1$s (%2$d/%3$d)', 'll-tools-text-domain'),
            /* translators: 1: recording title, 2: error message */
            'processingErrorTemplate' => __('Error processing %1$s: %2$s', 'll-tools-text-domain'),
            /* translators: %s: recording title */
            'processingTimeoutTemplate' => __('Processing %s took too long. It was skipped; select it and try again.', 'll-tools-text-domain'),
            /* translators: 1: processed recording count, 2: skipped recording count */
            'processingPartialTemplate' => __('Processed %1$d recording(s); skipped %2$d. Review the completed recordings, then retry the skipped items.', 'll-tools-text-domain'),
            'processingUnavailable' => __('Audio processing is unavailable. Open this page in a browser that supports Web Audio and try again.', 'll-tools-text-domain'),
            'processingNoneCompleted' => __('No recordings were processed. The skipped recordings remain selected; try again.', 'll-tools-text-domain'),
            'processingComplete' => __('Processing complete! Review the results below.', 'll-tools-text-domain'),
            'queueLoading' => __('Loading recordings...', 'll-tools-text-domain'),
            'queueLoadFailed' => __('Could not load recordings. Please try again.', 'll-tools-text-domain'),
            'queueRetry' => __('Retry', 'll-tools-text-domain'),
            'queueEmpty' => __('No unique recordings in the queue. Check the duplicates tab for additional recordings.', 'll-tools-text-domain'),
            'duplicatesEmpty' => __('No duplicates found.', 'll-tools-text-domain'),
            'movingToDuplicates' => __('Moving on to duplicates…', 'll-tools-text-domain'),
            'frontendQueueComplete' => __('No recordings left to process.', 'll-tools-text-domain'),
            'reprocessEmpty' => __('No recordings with preserved original audio are ready to reprocess.', 'll-tools-text-domain'),
            'queuePrevious' => __('Previous', 'll-tools-text-domain'),
            'queueNext' => __('Next', 'll-tools-text-domain'),
            /* translators: %d: current queue page number */
            'queuePageTemplate' => __('Page %d', 'll-tools-text-domain'),
            'wordsetLabel' => __('Wordset:', 'll-tools-text-domain'),
            'categoryLabel' => __('Category:', 'll-tools-text-domain'),
            'requestTimedOut' => __('The request timed out. Please try again.', 'll-tools-text-domain'),
        ],
    ];
    if ($wordset_id > 0) {
        $settings['frontendWordsetId'] = $wordset_id;
        $settings['i18n'] += [
            'frontendSkip' => __('Skip', 'll-tools-text-domain'),
            'frontendSkipTitle' => __('Move to the end of this queue', 'll-tools-text-domain'),
            'frontendSkipFailed' => __('Could not skip this recording. Try again or refresh the queue.', 'll-tools-text-domain'),
            'frontendSaved' => __('Recording saved.', 'll-tools-text-domain'),
            'frontendProcess' => __('Process recording', 'll-tools-text-domain'),
            'frontendProcessing' => __('Preparing preview…', 'll-tools-text-domain'),
            'frontendProcessFailed' => __('Could not prepare this recording.', 'll-tools-text-domain'),
            'frontendPreviewFailed' => __('Could not update the preview. Change a setting or adjust the trim to try again.', 'll-tools-text-domain'),
            'frontendDiscardPreview' => __('Leave this recording without saving the preview?', 'll-tools-text-domain'),
            'frontendPreview' => __('Processed preview', 'll-tools-text-domain'),
            'frontendOriginal' => __('Original recording', 'll-tools-text-domain'),
            'playAudio' => __('Play audio', 'll-tools-text-domain'),
            'frontendProgress' => __('Progress', 'll-tools-text-domain'),
            'frontendAdjustStart' => __('Trim start', 'll-tools-text-domain'),
            'frontendAdjustEnd' => __('Trim end', 'll-tools-text-domain'),
            /* translators: %s: duration in seconds */
            'frontendTrimSecondsTemplate' => __('%s seconds', 'll-tools-text-domain'),
            'frontendOptions' => __('Processing settings', 'll-tools-text-domain'),
        ];
    }
    wp_localize_script('ll-audio-processor-js', 'llAudioProcessor', $settings);
}

function ll_audio_processor_get_word_editor_values($word_id, ?array $wordset_ids = null) {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return [
            'word_text' => '',
            'translation_text' => '',
            'store_in_title' => true,
        ];
    }

    if (function_exists('ll_tools_get_word_text_parts')) {
        $values = ll_tools_get_word_text_parts($word_id, null, true, $wordset_ids);
        return [
            'word_text' => trim((string) ($values['word_text'] ?? '')),
            'translation_text' => trim((string) ($values['translation_text'] ?? '')),
            'store_in_title' => isset($values['store_in_title']) ? (bool) $values['store_in_title'] : true,
        ];
    }

    if (function_exists('ll_tools_word_grid_resolve_display_text')) {
        $values = ll_tools_word_grid_resolve_display_text($word_id);
        return [
            'word_text' => trim((string) ($values['word_text'] ?? '')),
            'translation_text' => trim((string) ($values['translation_text'] ?? '')),
            'store_in_title' => isset($values['store_in_title']) ? (bool) $values['store_in_title'] : true,
        ];
    }

    $store_in_title = function_exists('ll_tools_should_store_word_in_title')
        ? (bool) ll_tools_should_store_word_in_title($word_id, $wordset_ids)
        : true;
    $word_title = trim((string) get_the_title($word_id));
    $word_translation = trim((string) get_post_meta($word_id, 'word_translation', true));
    if ($store_in_title && $word_translation === '') {
        $word_translation = trim((string) get_post_meta($word_id, 'word_english_meaning', true));
    }

    if ($store_in_title) {
        $word_text = $word_title;
        $translation_text = $word_translation;
    } else {
        $word_text = $word_translation !== '' ? $word_translation : $word_title;
        $translation_text = $word_title;
    }

    return [
        'word_text' => trim((string) $word_text),
        'translation_text' => trim((string) $translation_text),
        'store_in_title' => $store_in_title,
    ];
}

function ll_audio_processor_get_word_audio_child_count_map($parent_word_ids) {
    global $wpdb;

    $parent_word_ids = array_values(array_unique(array_filter(array_map('intval', (array) $parent_word_ids))));
    if (empty($parent_word_ids)) {
        return [];
    }

    $allowed_statuses = ['publish', 'draft', 'pending', 'private', 'future'];
    $status_placeholders = implode(', ', array_fill(0, count($allowed_statuses), '%s'));
    $parent_placeholders = implode(', ', array_fill(0, count($parent_word_ids), '%d'));
    $sql = $wpdb->prepare(
        "
        SELECT post_parent, COUNT(ID) AS child_count
        FROM {$wpdb->posts}
        WHERE post_type = %s
          AND post_status IN ({$status_placeholders})
          AND post_parent IN ({$parent_placeholders})
        GROUP BY post_parent
        ",
        array_merge(['word_audio'], $allowed_statuses, $parent_word_ids)
    );

    $results = $wpdb->get_results($sql, ARRAY_A);
    if (!is_array($results) || empty($results)) {
        return [];
    }

    $count_map = [];
    foreach ($results as $row) {
        $parent_id = isset($row['post_parent']) ? (int) $row['post_parent'] : 0;
        if ($parent_id <= 0) {
            continue;
        }

        $count_map[$parent_id] = isset($row['child_count']) ? (int) $row['child_count'] : 0;
    }

    return $count_map;
}

function ll_audio_processor_get_processing_source_path(int $audio_post_id, string $fallback_path): string {
    if (function_exists('ll_tools_get_audio_processing_source_file_path')) {
        $source_path = ll_tools_get_audio_processing_source_file_path($audio_post_id, $fallback_path);
        if ($source_path !== '') {
            return $source_path;
        }
    }

    return trim($fallback_path);
}

function ll_audio_processor_current_user_has_unrestricted_queue_access(): bool {
    if (current_user_can('manage_options')) {
        return true;
    }

    $user = wp_get_current_user();
    return ($user instanceof WP_User) && in_array('ll_tools_editor', (array) $user->roles, true);
}

function ll_audio_processor_current_user_queue_wordset_ids(): array {
    if (ll_audio_processor_current_user_has_unrestricted_queue_access()) {
        return [];
    }

    $user_id = (int) get_current_user_id();
    if ($user_id <= 0) {
        return [];
    }

    $ids = [];
    if (function_exists('ll_tools_get_user_managed_wordset_ids')) {
        $ids = array_merge($ids, (array) ll_tools_get_user_managed_wordset_ids($user_id));
    }
    if (function_exists('ll_tools_get_assigned_recorder_wordset_ids_for_user')) {
        $ids = array_merge($ids, (array) ll_tools_get_assigned_recorder_wordset_ids_for_user($user_id));
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function (int $id): bool {
        return $id > 0;
    })));
    sort($ids, SORT_NUMERIC);

    return $ids;
}

function ll_audio_processor_can_access_wordset(int $wordset_id): bool {
    if ($wordset_id <= 0 || !is_user_logged_in()
        || !current_user_can('view_ll_tools') || !current_user_can('upload_files')
    ) {
        return false;
    }

    $wordset = get_term($wordset_id, 'wordset');
    if (!$wordset instanceof WP_Term || !ll_tools_user_can_manage_wordset_content($wordset)) {
        return false;
    }

    return ll_audio_processor_current_user_has_unrestricted_queue_access()
        || in_array($wordset_id, ll_audio_processor_current_user_queue_wordset_ids(), true);
}

function ll_audio_processor_nonce_action(int $wordset_id): string {
    return $wordset_id > 0 ? 'll_audio_processor_wordset_' . $wordset_id : 'll_audio_processor';
}

/**
 * Return a verified frontend scope or zero for a legacy admin request.
 */
function ll_audio_processor_verify_ajax_request(string $expired_message = ''): int {
    $wordset_id = 0;
    if (isset($_POST['wordset_id'])) {
        $wordset_id = (int) filter_var($_POST['wordset_id'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($wordset_id <= 0 || !ll_audio_processor_can_access_wordset($wordset_id)) {
            wp_send_json_error(__('Permission denied', 'll-tools-text-domain'), 403);
        }
    }

    $nonce_action = ll_audio_processor_nonce_action($wordset_id);
    if (!check_ajax_referer($nonce_action, 'nonce', $expired_message === '')) {
        wp_send_json_error($expired_message, 403);
    }

    return $wordset_id;
}

function ll_audio_processor_parent_matches_wordset(int $parent_word_id, int $wordset_id): bool {
    return $wordset_id === 0
        || ($parent_word_id > 0 && has_term($wordset_id, 'wordset', $parent_word_id));
}

function ll_audio_processor_get_frontend_return_url(int $wordset_id): string {
    if (!ll_audio_processor_can_access_wordset($wordset_id)
        || !function_exists('ll_tools_get_wordset_settings_tool_url')
    ) {
        return '';
    }
    $wordset = get_term($wordset_id, 'wordset');
    if (!$wordset instanceof WP_Term) {
        return '';
    }

    return add_query_arg(
        'll_ap_wordset',
        $wordset_id,
        ll_tools_get_wordset_settings_tool_url($wordset, 'audio-processor')
    );
}

function ll_audio_processor_current_user_can_view_parent_word(int $parent_word_id): bool {
    if ($parent_word_id <= 0) {
        return false;
    }

    // Internal test/CLI calls may build queue payloads without an active user.
    // Web access to the queue is still gated by the admin page/AJAX capability checks.
    if ((int) get_current_user_id() <= 0) {
        return true;
    }

    if (ll_audio_processor_current_user_has_unrestricted_queue_access()) {
        return true;
    }

    $allowed_wordset_ids = ll_audio_processor_current_user_queue_wordset_ids();
    if (empty($allowed_wordset_ids)) {
        return false;
    }

    $wordset_terms = get_the_terms($parent_word_id, 'wordset');
    if (!is_array($wordset_terms) || empty($wordset_terms)) {
        return false;
    }
    $wordset_ids = array_map(static function (WP_Term $term): int {
        return (int) $term->term_id;
    }, $wordset_terms);

    return !empty(array_intersect(array_map('intval', $wordset_ids), $allowed_wordset_ids));
}

/**
 * A draft's initial selection belongs to the path used for audioUrl, which can
 * differ from the current file used for the save receipt.
 */
function ll_audio_processor_get_review_trim(int $audio_post_id, string $source_audio_file): ?array {
    $trim = get_post_meta($audio_post_id, '_ll_audio_processor_review_trim', true);
    if (!is_array($trim)
        || get_post_status($audio_post_id) !== 'draft'
        || get_post_meta($audio_post_id, '_ll_needs_audio_processing', true) !== '1'
        || ($trim['source'] ?? null) !== hash('sha256', $source_audio_file)
        || !is_int($trim['start_ms'] ?? null)
        || !is_int($trim['end_ms'] ?? null)
        || !is_int($trim['duration_ms'] ?? null)
        || $trim['start_ms'] < 0
        || $trim['end_ms'] <= $trim['start_ms']
        || $trim['end_ms'] > $trim['duration_ms']
    ) {
        return null;
    }

    return [
        'startMs' => $trim['start_ms'],
        'endMs' => $trim['end_ms'],
        'durationMs' => $trim['duration_ms'],
    ];
}

function ll_audio_processor_build_recording_payload(
    int $audio_post_id,
    bool $prefer_original_source = false,
    bool $allow_legacy_image_lookup = true,
    bool $include_review_trim = false
) {
    $audio_post_id = (int) $audio_post_id;
    if ($audio_post_id <= 0) {
        return null;
    }

    $audio_file = trim((string) get_post_meta($audio_post_id, 'audio_file_path', true));
    $parent_word_id = (int) wp_get_post_parent_id($audio_post_id);
    if ($audio_file === '' || $parent_word_id <= 0) {
        return null;
    }
    if (!ll_audio_processor_current_user_can_view_parent_word($parent_word_id)) {
        return null;
    }

    $source_audio_file = $prefer_original_source
        ? ll_audio_processor_get_processing_source_path($audio_post_id, $audio_file)
        : $audio_file;
    if ($source_audio_file === '') {
        return null;
    }

    $wordset_terms = get_the_terms($parent_word_id, 'wordset');
    $wordset_names = is_array($wordset_terms)
        ? array_values(array_map(static function (WP_Term $term): string {
            return (string) $term->name;
        }, $wordset_terms))
        : [];
    $wordset_ids = is_array($wordset_terms)
        ? array_values(array_map(static function (WP_Term $term): int {
            return (int) $term->term_id;
        }, $wordset_terms))
        : [];

    $word_values = ll_audio_processor_get_word_editor_values($parent_word_id, $wordset_ids);
    $word_title = (string) ($word_values['word_text'] ?? '');
    $category_terms = get_the_terms($parent_word_id, 'word-category');
    $categories = is_array($category_terms)
        ? array_values(array_map(static function (WP_Term $term): string {
            return (string) $term->name;
        }, $category_terms))
        : [];
    $upload_date = (string) get_post_meta($audio_post_id, 'recording_date', true);

    $recording_type_terms = get_the_terms($audio_post_id, 'recording_type');
    $recording_type_names = [];
    $recording_type_slugs = [];
    $recording_type_items = [];
    if (!is_wp_error($recording_type_terms) && !empty($recording_type_terms)) {
        foreach ($recording_type_terms as $term) {
            $slug = (string) $term->slug;
            $name = ll_audio_processor_get_recording_type_name($slug, $term->name);
            $recording_type_slugs[] = $slug;
            $recording_type_names[] = $name;
            $recording_type_items[] = [
                'slug' => $slug,
                'name' => $name,
                'icon' => ll_audio_processor_get_recording_type_icon($slug),
                'label' => ll_audio_processor_get_recording_type_label($slug, $term->name),
            ];
        }
    }
    $recording_type_slug = !empty($recording_type_slugs) ? $recording_type_slugs[0] : '';
    $original_audio_path = function_exists('ll_tools_get_audio_original_file_path')
        ? ll_tools_get_audio_original_file_path($audio_post_id)
        : '';
    $word_image_data = ll_tools_get_effective_word_image_data_for_word(
        $parent_word_id,
        'thumbnail',
        $allow_legacy_image_lookup
    );
    $word_image_url = (string) ($word_image_data['url'] ?? '');

    $recording = [
        'id' => $audio_post_id,
        'title' => $word_title,
        'wordText' => $word_title,
        'translationText' => (string) ($word_values['translation_text'] ?? ''),
        'storeInTitle' => !empty($word_values['store_in_title']),
        'audioUrl' => site_url($source_audio_file),
        'currentAudioUrl' => site_url($audio_file),
        'saveBase' => hash('sha256', $audio_file),
        'uploadDate' => $upload_date,
        'uploadTimestamp' => ll_audio_processor_get_recording_timestamp($upload_date),
        'categories' => $categories,
        'wordsets' => $wordset_names,
        'recordingTypes' => $recording_type_names,
        'recordingTypeItems' => $recording_type_items,
        'recordingType' => $recording_type_slug,
        'imageUrl' => $word_image_url,
        'parentWordId' => (int) $parent_word_id,
        'hasOriginalAudio' => $original_audio_path !== '',
        'usesOriginalAudio' => $source_audio_file !== $audio_file,
    ];
    if ($include_review_trim) {
        $trim = ll_audio_processor_get_review_trim($audio_post_id, $source_audio_file);
        if ($trim !== null) {
            $recording['reviewTrim'] = $trim;
        }
    }
    return $recording;
}

/**
 * Keep Audio Processor queue responses bounded even when a filter changes the default.
 */
function ll_audio_processor_queue_page_size(): int {
    $page_size = (int) apply_filters('ll_audio_processor_queue_page_size', 40);
    return max(25, min(50, $page_size));
}

/**
 * Absolute ceiling for cursorless legacy queue offsets.
 *
 * This is intentionally not filterable. Sites may lower or raise the normal
 * limit below, but a filter cannot restore arbitrarily deep SQL OFFSET scans.
 */
function ll_audio_processor_legacy_queue_offset_hard_limit(): int {
    return 50000;
}

/**
 * Maximum SQL OFFSET retained for direct legacy Audio Processor page links.
 */
function ll_audio_processor_legacy_queue_offset_limit(): int {
    $limit = (int) apply_filters('ll_audio_processor_legacy_queue_offset_limit', 5000);

    return max(0, min(ll_audio_processor_legacy_queue_offset_hard_limit(), $limit));
}

/**
 * Build an opaque, user-bound cursor for Audio Processor keyset pagination.
 */
function ll_audio_processor_encode_queue_cursor(string $tab, string $sort_value, int $recording_id, int $wordset_id = 0, int $deferred = 0): string {
    $tab = sanitize_key($tab);
    $sort_value = trim($sort_value);
    $recording_id = max(0, $recording_id);
    if (!in_array($tab, ['queue', 'duplicates', 'reprocess'], true) || $sort_value === '' || $recording_id <= 0) {
        return '';
    }

    $cursor = [
        'v' => 1,
        'tab' => $tab,
        'sort' => $sort_value,
        'id' => $recording_id,
        'user_id' => get_current_user_id(),
    ];
    if ($wordset_id > 0) {
        $cursor['wordset_id'] = $wordset_id;
        if ($deferred > 0) {
            $cursor['deferred'] = $deferred;
        }
    }
    $json = wp_json_encode($cursor);
    if (!is_string($json) || $json === '') {
        return '';
    }

    $payload = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    $signature = hash_hmac('sha256', $payload, wp_salt('nonce'));
    return $payload . '.' . $signature;
}

/**
 * @return array{sort:string,id:int,deferred?:int}|array{}
 */
function ll_audio_processor_decode_queue_cursor(string $cursor, string $tab, int $wordset_id = 0): array {
    $cursor = trim($cursor);
    $tab = sanitize_key($tab);
    if ($cursor === '' || strlen($cursor) > 512 || !in_array($tab, ['queue', 'duplicates', 'reprocess'], true)) {
        return [];
    }

    $parts = explode('.', $cursor, 2);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
        return [];
    }
    [$payload, $provided_signature] = $parts;
    $expected_signature = hash_hmac('sha256', $payload, wp_salt('nonce'));
    if (!hash_equals($expected_signature, $provided_signature)) {
        return [];
    }

    $encoded = strtr($payload, '-_', '+/');
    $padding = strlen($encoded) % 4;
    if ($padding > 0) {
        $encoded .= str_repeat('=', 4 - $padding);
    }
    $json = base64_decode($encoded, true);
    $decoded = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($decoded)) {
        return [];
    }

    $sort_value = isset($decoded['sort']) && is_scalar($decoded['sort'])
        ? trim((string) $decoded['sort'])
        : '';
    $recording_id = isset($decoded['id']) ? (int) $decoded['id'] : 0;
    if (
        (int) ($decoded['v'] ?? 0) !== 1
        || sanitize_key((string) ($decoded['tab'] ?? '')) !== $tab
        || (int) ($decoded['user_id'] ?? 0) !== get_current_user_id()
        || (int) ($decoded['wordset_id'] ?? 0) !== $wordset_id
        || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $sort_value)
        || $recording_id <= 0
    ) {
        return [];
    }

    $result = ['sort' => $sort_value, 'id' => $recording_id];
    if ($wordset_id > 0 && !empty($decoded['deferred'])) {
        $result['deferred'] = (int) $decoded['deferred'];
    }
    return $result;
}

/**
 * Calculate a page-derived count offset without overflowing an integer.
 *
 * Cursor-backed requests do not use this value in SQL, but the queue response
 * still reports a best-known count based on the requested logical page.
 */
function ll_audio_processor_safe_queue_page_offset(int $page, int $per_page): int {
    $page = max(1, $page);
    $per_page = max(1, $per_page);
    $page_index = $page - 1;
    $max_offset = PHP_INT_MAX - $per_page;
    if ($page_index > intdiv($max_offset, $per_page)) {
        return $max_offset;
    }

    return $page_index * $per_page;
}

/**
 * Normalize a queue page before selecting its SQL pagination mode.
 *
 * Valid signed cursors always retain keyset continuation, including logical
 * pages beyond the legacy offset ceiling. Cursorless or invalid-cursor pages
 * may use the compatibility OFFSET path only while the computed offset stays
 * within the configured limit; deeper requests rebase to page one.
 *
 * @return array{
 *   page:int,
 *   per_page:int,
 *   offset:int,
 *   cursor:string,
 *   cursor_data:array{sort:string,id:int,deferred?:int}|array{},
 *   cursor_applied:bool,
 *   legacy_page_rebased:bool
 * }
 */
function ll_audio_processor_normalize_queue_page_request(
    string $tab,
    int $page,
    int $per_page,
    string $cursor = '',
    int $wordset_id = 0
): array {
    $tab = sanitize_key($tab);
    if (!in_array($tab, ['queue', 'duplicates', 'reprocess'], true)) {
        $tab = 'queue';
    }

    $page = max(1, $page);
    $per_page = $wordset_id > 0 ? 1 : max(25, min(50, $per_page));
    $cursor_data = $page > 1
        ? ll_audio_processor_decode_queue_cursor($cursor, $tab, $wordset_id)
        : [];
    if (!empty($cursor_data)) {
        return [
            'page' => $page,
            'per_page' => $per_page,
            'offset' => ll_audio_processor_safe_queue_page_offset($page, $per_page),
            'cursor' => trim($cursor),
            'cursor_data' => $cursor_data,
            'cursor_applied' => true,
            'legacy_page_rebased' => false,
        ];
    }

    $legacy_offset_limit = $wordset_id > 0 ? 0 : ll_audio_processor_legacy_queue_offset_limit();
    $legacy_page_limit = intdiv($legacy_offset_limit, $per_page) + 1;
    $legacy_page_rebased = $page > $legacy_page_limit;
    if ($legacy_page_rebased) {
        $page = 1;
    }

    return [
        'page' => $page,
        'per_page' => $per_page,
        'offset' => ll_audio_processor_safe_queue_page_offset($page, $per_page),
        'cursor' => '',
        'cursor_data' => [],
        'cursor_applied' => false,
        'legacy_page_rebased' => $legacy_page_rebased,
    ];
}

/**
 * SQL expression matching the first recording_type term used by the legacy queue grouper.
 */
function ll_audio_processor_recording_type_slug_sql(string $audio_alias): string {
    global $wpdb;

    return "COALESCE((
        SELECT recording_type_term.slug
        FROM {$wpdb->term_relationships} recording_type_relationship
        INNER JOIN {$wpdb->term_taxonomy} recording_type_taxonomy
            ON recording_type_taxonomy.term_taxonomy_id = recording_type_relationship.term_taxonomy_id
        INNER JOIN {$wpdb->terms} recording_type_term
            ON recording_type_term.term_id = recording_type_taxonomy.term_id
        WHERE recording_type_relationship.object_id = {$audio_alias}.ID
          AND recording_type_taxonomy.taxonomy = 'recording_type'
        ORDER BY recording_type_term.name ASC, recording_type_term.term_id ASC
        LIMIT 1
    ), '')";
}

/**
 * Restrict queue discovery before payload hydration for scoped LL Tools users.
 */
function ll_audio_processor_queue_access_sql(string $audio_alias, int $wordset_id = 0): string {
    global $wpdb;

    $unrestricted = ll_audio_processor_current_user_has_unrestricted_queue_access();
    if ($unrestricted && $wordset_id === 0) {
        return '';
    }

    if ($wordset_id > 0) {
        $allowed_wordset_ids = ll_audio_processor_can_access_wordset($wordset_id) ? [$wordset_id] : [];
    } else {
        $allowed_wordset_ids = ll_audio_processor_current_user_queue_wordset_ids();
    }
    if (empty($allowed_wordset_ids)) {
        return ' AND 1 = 0';
    }

    $allowed_wordset_ids = implode(', ', array_map('intval', $allowed_wordset_ids));
    return " AND EXISTS (
        SELECT 1
        FROM {$wpdb->term_relationships} queue_access_relationship
        INNER JOIN {$wpdb->term_taxonomy} queue_access_taxonomy
            ON queue_access_taxonomy.term_taxonomy_id = queue_access_relationship.term_taxonomy_id
        WHERE queue_access_relationship.object_id = {$audio_alias}.post_parent
          AND queue_access_taxonomy.taxonomy = 'wordset'
          AND queue_access_taxonomy.term_id IN ({$allowed_wordset_ids})
    )";
}

/**
 * SQL for recordings currently waiting for audio processing.
 */
function ll_audio_processor_get_processing_candidates_sql(int $wordset_id = 0): string {
    $candidate_type_sql = ll_audio_processor_recording_type_slug_sql('audio');
    $conditions_sql = ll_audio_processor_get_processing_candidate_conditions_sql($wordset_id);

    return "
        SELECT audio.ID, audio.post_parent, audio.post_date, {$candidate_type_sql} AS recording_type_slug
        {$conditions_sql}
    ";
}

function ll_audio_processor_get_processing_candidate_conditions_sql(int $wordset_id): string {
    global $wpdb;

    $access_sql = ll_audio_processor_queue_access_sql('audio', $wordset_id);

    return "
        FROM {$wpdb->posts} audio
        WHERE audio.post_type = 'word_audio'
          AND audio.post_status IN ('publish', 'draft')
          AND audio.post_parent > 0
          AND EXISTS (
              SELECT 1 FROM {$wpdb->postmeta} processing_flag
              WHERE processing_flag.post_id = audio.ID
                AND processing_flag.meta_key = '_ll_needs_audio_processing'
                AND processing_flag.meta_value = '1'
          )
          AND EXISTS (
              SELECT 1 FROM {$wpdb->postmeta} audio_path
              WHERE audio_path.post_id = audio.ID
                AND audio_path.meta_key = 'audio_file_path'
                AND TRIM(COALESCE(audio_path.meta_value, '')) <> ''
          )
          {$access_sql}
    ";
}

/** Queue and Duplicates together contain every pending candidate exactly once. */
function ll_audio_processor_wordset_pending_total(int $wordset_id): ?int {
    global $wpdb;

    if (!ll_audio_processor_can_access_wordset($wordset_id)) {
        return null;
    }

    $conditions_sql = ll_audio_processor_get_processing_candidate_conditions_sql($wordset_id);
    $total = $wpdb->get_var("SELECT COUNT(*) {$conditions_sql}");
    return $total !== null && $wpdb->last_error === '' ? (int) $total : null;
}

/**
 * Count Queue and Duplicates for visible wordsets in one query. A parent can
 * belong to multiple sets, so authorize each group even for scoped reviewers.
 *
 * @return array<int,int> Positive totals keyed by wordset ID.
 */
function ll_audio_processor_wordset_pending_totals(array $wordset_ids): array {
    global $wpdb;

    $allowed = array_filter(array_unique(array_map('intval', $wordset_ids)), 'll_audio_processor_can_access_wordset');
    if (!$allowed) {
        return [];
    }

    $ids = implode(', ', $allowed);
    $conditions_sql = ll_audio_processor_get_processing_candidate_conditions_sql(0);
    $rows = $wpdb->get_results("
        SELECT ws.term_id, COUNT(*) AS pending
        FROM (SELECT audio.post_parent {$conditions_sql}) candidates
        INNER JOIN {$wpdb->term_relationships} rel ON rel.object_id = candidates.post_parent
        INNER JOIN {$wpdb->term_taxonomy} ws ON ws.term_taxonomy_id = rel.term_taxonomy_id
        WHERE ws.taxonomy = 'wordset' AND ws.term_id IN ({$ids})
        GROUP BY ws.term_id
    ");

    $totals = [];
    foreach ((array) $rows as $row) {
        $totals[(int) $row->term_id] = (int) $row->pending;
    }
    return $totals;
}

function ll_audio_processor_wordset_has_pending(int $wordset_id): bool {
    global $wpdb;

    if (!ll_audio_processor_can_access_wordset($wordset_id)) {
        return false;
    }

    $conditions_sql = ll_audio_processor_get_processing_candidate_conditions_sql($wordset_id);
    return (bool) $wpdb->get_var("SELECT 1 {$conditions_sql} LIMIT 1");
}

/**
 * CASE expression used to classify queued recordings with duplicate audio.
 */
function ll_audio_processor_get_queue_candidate_duplicate_reason_sql(): string {
    global $wpdb;

    $published_type_sql = ll_audio_processor_recording_type_slug_sql('published_audio');
    $earlier_type_sql = ll_audio_processor_recording_type_slug_sql('earlier_audio');

    $published_duplicate_sql = "EXISTS (
        SELECT 1
        FROM {$wpdb->posts} published_audio
        WHERE published_audio.post_type = 'word_audio'
          AND published_audio.post_status = 'publish'
          AND published_audio.post_parent = candidate.post_parent
          AND published_audio.ID <> candidate.ID
          AND {$published_type_sql} = candidate.recording_type_slug
    )";
    $earlier_pending_sql = "EXISTS (
        SELECT 1
        FROM {$wpdb->posts} earlier_audio
        WHERE earlier_audio.post_type = 'word_audio'
          AND earlier_audio.post_status IN ('publish', 'draft')
          AND earlier_audio.post_parent = candidate.post_parent
          AND (
              earlier_audio.post_date > candidate.post_date
              OR (earlier_audio.post_date = candidate.post_date AND earlier_audio.ID > candidate.ID)
          )
          AND EXISTS (
              SELECT 1 FROM {$wpdb->postmeta} earlier_processing_flag
              WHERE earlier_processing_flag.post_id = earlier_audio.ID
                AND earlier_processing_flag.meta_key = '_ll_needs_audio_processing'
                AND earlier_processing_flag.meta_value = '1'
          )
          AND EXISTS (
              SELECT 1 FROM {$wpdb->postmeta} earlier_audio_path
              WHERE earlier_audio_path.post_id = earlier_audio.ID
                AND earlier_audio_path.meta_key = 'audio_file_path'
                AND TRIM(COALESCE(earlier_audio_path.meta_value, '')) <> ''
          )
          AND {$earlier_type_sql} = candidate.recording_type_slug
    )";

    return "CASE
        WHEN {$published_duplicate_sql} THEN 'published'
        WHEN {$earlier_pending_sql} THEN 'queued'
        ELSE ''
    END";
}

/**
 * Count every item in each Audio Processor tab without hydrating queue rows.
 *
 * @return array{queue:?int,duplicates:?int,reprocess:?int}
 */
function ll_audio_processor_get_queue_counts(int $wordset_id = 0): array {
    global $wpdb;

    $counts = [
        'queue' => null,
        'duplicates' => null,
        'reprocess' => null,
    ];

    $candidate_sql = ll_audio_processor_get_processing_candidates_sql($wordset_id);
    $duplicate_reason_sql = ll_audio_processor_get_queue_candidate_duplicate_reason_sql();
    $processing_counts = $wpdb->get_row(
        "
        SELECT
            COALESCE(SUM(CASE WHEN counted.duplicate_reason = '' THEN 1 ELSE 0 END), 0) AS queue_count,
            COALESCE(SUM(CASE WHEN counted.duplicate_reason <> '' THEN 1 ELSE 0 END), 0) AS duplicates_count
        FROM (
            SELECT {$duplicate_reason_sql} AS duplicate_reason
            FROM ({$candidate_sql}) candidate
        ) counted
        ",
        ARRAY_A
    );
    if (is_array($processing_counts) && $wpdb->last_error === '') {
        $counts['queue'] = max(0, (int) ($processing_counts['queue_count'] ?? 0));
        $counts['duplicates'] = max(0, (int) ($processing_counts['duplicates_count'] ?? 0));
    }

    if (!defined('LL_TOOLS_ORIGINAL_AUDIO_FILE_PATH_META_KEY')) {
        $counts['reprocess'] = 0;
        return $counts;
    }

    $original_meta_key = esc_sql((string) LL_TOOLS_ORIGINAL_AUDIO_FILE_PATH_META_KEY);
    $access_sql = ll_audio_processor_queue_access_sql('audio', $wordset_id);
    $reprocess_count = $wpdb->get_var(
        "
        SELECT COUNT(*)
        FROM {$wpdb->posts} audio
        WHERE audio.post_type = 'word_audio'
          AND audio.post_status IN ('publish', 'draft')
          AND audio.post_parent > 0
          AND EXISTS (
              SELECT 1 FROM {$wpdb->postmeta} source_path
              WHERE source_path.post_id = audio.ID
                AND source_path.meta_key = '{$original_meta_key}'
                AND TRIM(COALESCE(source_path.meta_value, '')) <> ''
          )
          AND EXISTS (
              SELECT 1 FROM {$wpdb->postmeta} audio_path
              WHERE audio_path.post_id = audio.ID
                AND audio_path.meta_key = 'audio_file_path'
                AND TRIM(COALESCE(audio_path.meta_value, '')) <> ''
          )
          AND NOT EXISTS (
              SELECT 1 FROM {$wpdb->postmeta} processing_flag
              WHERE processing_flag.post_id = audio.ID
                AND processing_flag.meta_key = '_ll_needs_audio_processing'
                AND processing_flag.meta_value = '1'
          )
          {$access_sql}
        "
    );
    if ($reprocess_count !== null && $wpdb->last_error === '') {
        $counts['reprocess'] = max(0, (int) $reprocess_count);
    }

    return $counts;
}

/**
 * Prime only the posts, metadata, and terms needed by the current queue page.
 *
 * @param array<int,array<string,mixed>> $rows
 */
function ll_audio_processor_prime_queue_payload_caches(array $rows): void {
    if (!function_exists('_prime_post_caches') || empty($rows)) {
        return;
    }

    $audio_ids = [];
    $parent_word_ids = [];
    foreach ($rows as $row) {
        $audio_id = (int) ($row['ID'] ?? 0);
        $parent_word_id = (int) ($row['post_parent'] ?? 0);
        if ($audio_id > 0) {
            $audio_ids[] = $audio_id;
        }
        if ($parent_word_id > 0) {
            $parent_word_ids[] = $parent_word_id;
        }
    }

    $audio_ids = array_values(array_unique($audio_ids));
    $parent_word_ids = array_values(array_unique($parent_word_ids));
    if (!empty($audio_ids)) {
        _prime_post_caches($audio_ids, true, true);
        foreach ($audio_ids as $audio_id) {
            if (wp_cache_get($audio_id, 'recording_type_relationships') === false) {
                wp_cache_add($audio_id, [], 'recording_type_relationships');
            }
        }
    }
    if (!empty($parent_word_ids)) {
        _prime_post_caches($parent_word_ids, true, true);
        foreach ($parent_word_ids as $parent_word_id) {
            foreach (['word-category', 'wordset'] as $taxonomy) {
                $cache_group = $taxonomy . '_relationships';
                if (wp_cache_get($parent_word_id, $cache_group) === false) {
                    wp_cache_add($parent_word_id, [], $cache_group);
                }
            }
        }
    }

    // The queue cards render canonical word images. Prime their post and
    // attachment metadata in batches so card hydration does not add one query
    // per visible word when those links are already materialized.
    $word_image_ids = [];
    $attachment_ids = [];
    foreach ($parent_word_ids as $parent_word_id) {
        $word_image_id = (int) get_post_meta($parent_word_id, '_ll_autopicked_image_id', true);
        if ($word_image_id > 0) {
            $word_image_ids[] = $word_image_id;
        }

        $word_attachment_id = (int) get_post_meta($parent_word_id, '_thumbnail_id', true);
        if ($word_attachment_id > 0) {
            $attachment_ids[] = $word_attachment_id;
        }
    }

    $word_image_ids = array_values(array_unique($word_image_ids));
    if (!empty($word_image_ids)) {
        _prime_post_caches($word_image_ids, true, true);
        foreach ($word_image_ids as $word_image_id) {
            $attachment_id = (int) get_post_meta($word_image_id, '_thumbnail_id', true);
            if ($attachment_id > 0) {
                $attachment_ids[] = $attachment_id;
            }
        }
    }

    $attachment_ids = array_values(array_unique($attachment_ids));
    if (!empty($attachment_ids)) {
        _prime_post_caches($attachment_ids, false, true);
    }
}

/**
 * A reviewer's skips are independent of upload dates and of duplicate selection.
 */
function ll_audio_processor_skip_key(int $wordset_id, string $tab): string {
    return '_ll_ap_skip_' . get_current_user_id() . '_' . $wordset_id . '_' . sanitize_key($tab);
}

/**
 * Keep unskipped recordings first. Skips follow in the order they were made.
 * Include that order in the cursor so crossing into skipped items never drops an older row.
 */
function ll_audio_processor_queue_order_sql(string $tab, int $wordset_id, array $cursor): array {
    global $wpdb;

    $alias = $tab === 'reprocess' ? 'audio' : 'candidate';
    $date = $tab === 'reprocess' ? 'audio.post_modified' : 'candidate.post_date';
    $join = '';
    $rank = '0';
    $where = '';
    $order = "{$date} DESC, {$alias}.ID DESC";
    if ($wordset_id > 0) {
        $join = $wpdb->prepare(
            "LEFT JOIN (
                SELECT post_id, MAX(CAST(meta_value AS UNSIGNED)) AS skipped_at
                FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY post_id
            ) skips ON skips.post_id = {$alias}.ID",
            ll_audio_processor_skip_key($wordset_id, $tab)
        );
        $rank = 'COALESCE(skips.skipped_at, 0)';
        $order = "queue_deferred ASC, {$order}";
    }
    if ($cursor) {
        $where = $wpdb->prepare(
            "({$date} < %s OR ({$date} = %s AND {$alias}.ID < %d))",
            $cursor['sort'], $cursor['sort'], $cursor['id']
        );
        if ($wordset_id > 0) {
            $previous = max(0, (int) ($cursor['deferred'] ?? 0));
            $where = "({$rank} > {$previous} OR ({$rank} = {$previous} AND {$where}))";
        }
        $where = ($tab === 'reprocess' ? 'AND ' : 'WHERE ') . $where;
    }
    return [$join, $rank, $where, $order];
}

/**
 * Load one bounded Audio Processor tab page without hydrating the rest of the queue.
 *
 * @return array{tab:string,page:int,perPage:int,hasMore:bool,knownCount:int,cursorApplied:bool,legacyPageRebased:bool,nextCursor:string,recordings:array<int,array<string,mixed>>}
 */
function ll_audio_processor_get_queue_page(
    string $tab,
    int $page = 1,
    ?int $per_page = null,
    string $cursor = '',
    int $wordset_id = 0
): array {
    global $wpdb;

    $allowed_tabs = ['queue', 'duplicates', 'reprocess'];
    if (!in_array($tab, $allowed_tabs, true)) {
        $tab = 'queue';
    }

    $per_page = $per_page === null ? ll_audio_processor_queue_page_size() : max(25, min(50, $per_page));
    $request_page = ll_audio_processor_normalize_queue_page_request(
        $tab,
        $page,
        $per_page,
        $cursor,
        $wordset_id
    );
    $page = (int) $request_page['page'];
    $per_page = (int) $request_page['per_page'];
    $offset = (int) $request_page['offset'];
    $query_limit = $per_page + 1;
    $cursor_data = (array) $request_page['cursor_data'];
    $cursor_applied = !empty($request_page['cursor_applied']);
    $legacy_page_rebased = !empty($request_page['legacy_page_rebased']);

    [$skip_join, $skip_rank, $keyset_sql, $order_sql] = ll_audio_processor_queue_order_sql($tab, $wordset_id, $cursor_data);
    if ($tab === 'reprocess') {
        if (!defined('LL_TOOLS_ORIGINAL_AUDIO_FILE_PATH_META_KEY')) {
            $rows = [];
        } else {
            $original_meta_key = esc_sql((string) LL_TOOLS_ORIGINAL_AUDIO_FILE_PATH_META_KEY);
            $access_sql = ll_audio_processor_queue_access_sql('audio', $wordset_id);
            $page_sql = $cursor_applied
                ? "LIMIT {$query_limit}"
                : "LIMIT {$query_limit} OFFSET {$offset}";
            $rows = $wpdb->get_results(
                "
                SELECT audio.ID, audio.post_parent, audio.post_modified AS queue_sort, {$skip_rank} AS queue_deferred, '' AS duplicate_reason
                FROM {$wpdb->posts} audio
                {$skip_join}
                WHERE audio.post_type = 'word_audio'
                  AND audio.post_status IN ('publish', 'draft')
                  AND audio.post_parent > 0
                  AND EXISTS (
                      SELECT 1 FROM {$wpdb->postmeta} source_path
                      WHERE source_path.post_id = audio.ID
                        AND source_path.meta_key = '{$original_meta_key}'
                        AND TRIM(COALESCE(source_path.meta_value, '')) <> ''
                  )
                  AND EXISTS (
                      SELECT 1 FROM {$wpdb->postmeta} audio_path
                      WHERE audio_path.post_id = audio.ID
                        AND audio_path.meta_key = 'audio_file_path'
                        AND TRIM(COALESCE(audio_path.meta_value, '')) <> ''
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM {$wpdb->postmeta} processing_flag
                      WHERE processing_flag.post_id = audio.ID
                        AND processing_flag.meta_key = '_ll_needs_audio_processing'
                        AND processing_flag.meta_value = '1'
                  )
                  {$access_sql}
                  {$keyset_sql}
                ORDER BY {$order_sql}
                {$page_sql}
                ",
                ARRAY_A
            );
        }
    } else {
        $candidate_sql = ll_audio_processor_get_processing_candidates_sql($wordset_id);
        $duplicate_reason_sql = ll_audio_processor_get_queue_candidate_duplicate_reason_sql();
        $having_sql = $tab === 'duplicates'
            ? "HAVING duplicate_reason <> ''"
            : "HAVING duplicate_reason = ''";
        $page_sql = $cursor_applied
            ? "LIMIT {$query_limit}"
            : "LIMIT {$query_limit} OFFSET {$offset}";

        $rows = $wpdb->get_results(
            "
            SELECT candidate.ID, candidate.post_parent, candidate.post_date AS queue_sort, {$skip_rank} AS queue_deferred, {$duplicate_reason_sql} AS duplicate_reason
            FROM ({$candidate_sql}) candidate
            {$skip_join}
            {$keyset_sql}
            {$having_sql}
            ORDER BY {$order_sql}
            {$page_sql}
            ",
            ARRAY_A
        );
    }

    $rows = is_array($rows) ? $rows : [];
    $has_more = count($rows) > $per_page;
    if ($has_more) {
        array_pop($rows);
    }
    $next_cursor = '';
    if ($has_more && !empty($rows)) {
        $last_row = end($rows);
        if (is_array($last_row)) {
            $next_cursor = ll_audio_processor_encode_queue_cursor(
                $tab,
                (string) ($last_row['queue_sort'] ?? ''),
                (int) ($last_row['ID'] ?? 0),
                $wordset_id,
                (int) ($last_row['queue_deferred'] ?? 0)
            );
        }
        reset($rows);
    }

    ll_audio_processor_prime_queue_payload_caches($rows);

    $recordings = [];
    $parent_word_ids = [];
    foreach ($rows as $row) {
        $recording = ll_audio_processor_build_recording_payload((int) ($row['ID'] ?? 0), true, false, $wordset_id > 0);
        if (!is_array($recording)) {
            continue;
        }

        $recording['duplicateReason'] = (string) ($row['duplicate_reason'] ?? '');
        $recording['reprocessAvailable'] = !empty($recording['hasOriginalAudio']);
        if ($tab === 'reprocess') {
            $recording['isReprocessSource'] = true;
        }
        $recordings[] = $recording;
        $parent_word_ids[] = (int) ($recording['parentWordId'] ?? 0);
    }

    $audio_child_count_map = ll_audio_processor_get_word_audio_child_count_map($parent_word_ids);
    foreach ($recordings as &$recording) {
        $parent_word_id = (int) ($recording['parentWordId'] ?? 0);
        $recording['splitWordEnabled'] = $parent_word_id > 0
            && ((int) ($audio_child_count_map[$parent_word_id] ?? 0) > 1);
    }
    unset($recording);

    $known_count = $offset > PHP_INT_MAX - count($recordings)
        ? PHP_INT_MAX
        : $offset + count($recordings);

    return [
        'tab' => $tab,
        'page' => $page,
        'perPage' => $per_page,
        'hasMore' => $has_more,
        'knownCount' => $known_count,
        'cursorApplied' => $cursor_applied,
        'legacyPageRebased' => $legacy_page_rebased,
        'nextCursor' => $next_cursor,
        'recordings' => $recordings,
    ];
}

function ll_audio_processor_render_queue_page_html(array $page_data, string $return_url = ''): string {
    $tab = (string) ($page_data['tab'] ?? 'queue');
    $recordings = isset($page_data['recordings']) && is_array($page_data['recordings'])
        ? $page_data['recordings']
        : [];

    ob_start();
    if ($tab === 'duplicates' && !empty($recordings)) {
        echo '<div class="ll-duplicate-note">';
        echo esc_html__('Duplicates are hidden so you can process one recording per word and recording type first.', 'll-tools-text-domain');
        echo '</div>';
    } elseif ($tab === 'reprocess' && !empty($recordings)) {
        echo '<div class="ll-duplicate-note">';
        echo esc_html__('These recordings use their saved original audio source. Saving replaces the current processed audio for the same word.', 'll-tools-text-domain');
        echo '</div>';
    }

    foreach ($recordings as $recording) {
        ll_render_audio_processor_recording_item(
            $recording,
            $tab === 'duplicates' ? (string) ($recording['duplicateReason'] ?? '') : '',
            $return_url
        );
    }

    return (string) ob_get_clean();
}

function ll_audio_processor_load_queue_page_handler(): void {
    $wordset_id = ll_audio_processor_verify_ajax_request(__('The queue request expired. Refresh the page and try again.', 'll-tools-text-domain'));

    if (!current_user_can('view_ll_tools')) {
        wp_send_json_error(__('Permission denied', 'll-tools-text-domain'), 403);
    }

    $tab = isset($_POST['tab']) ? sanitize_key((string) wp_unslash($_POST['tab'])) : 'queue';
    if (!in_array($tab, ['queue', 'duplicates', 'reprocess'], true)) {
        wp_send_json_error(__('Invalid queue.', 'll-tools-text-domain'), 400);
    }

    $page = isset($_POST['page']) ? max(1, (int) $_POST['page']) : 1;
    $cursor = isset($_POST['cursor']) && !is_array($_POST['cursor'])
        ? sanitize_text_field(wp_unslash((string) $_POST['cursor']))
        : '';
    $page_data = ll_audio_processor_get_queue_page($tab, $page, null, $cursor, $wordset_id);
    $return_url = $wordset_id > 0 ? ll_audio_processor_get_frontend_return_url($wordset_id) : '';
    $page_data['html'] = ll_audio_processor_render_queue_page_html($page_data, $return_url);
    wp_send_json_success($page_data);
}
add_action('wp_ajax_ll_audio_processor_load_queue_page', 'll_audio_processor_load_queue_page_handler');

/**
 * Recheck one recording under the same lease used by Save and Delete. An old
 * preview must not defer a replacement file or change another tab's order.
 */
function ll_audio_processor_defer_recording(int $id, int $wordset_id, string $tab, string $base): bool {
    global $wpdb;

    $lease = ll_audio_processor_acquire_delete_lock($id);
    if (empty($lease['acquired'])) {
        return false;
    }
    try {
        wp_cache_delete($id, 'posts');
        wp_cache_delete($id, 'post_meta');
        $audio = get_post($id);
        $path = trim((string) get_post_meta($id, 'audio_file_path', true));
        if (!$audio || $audio->post_type !== 'word_audio' || !in_array($audio->post_status, ['draft', 'publish'], true)
            || !$audio->post_parent || !ll_audio_processor_parent_matches_wordset($audio->post_parent, $wordset_id)
            || $path === '' || !hash_equals(hash('sha256', $path), $base)) {
            return false;
        }

        if ($tab === 'reprocess') {
            if (get_post_meta($id, '_ll_needs_audio_processing', true) === '1'
                || !defined('LL_TOOLS_ORIGINAL_AUDIO_FILE_PATH_META_KEY')
                || trim((string) get_post_meta($id, LL_TOOLS_ORIGINAL_AUDIO_FILE_PATH_META_KEY, true)) === '') {
                return false;
            }
        } else {
            $candidates = ll_audio_processor_get_processing_candidates_sql($wordset_id);
            $reason = ll_audio_processor_get_queue_candidate_duplicate_reason_sql();
            $duplicate = $wpdb->get_var($wpdb->prepare(
                "SELECT ({$reason}) <> '' FROM ({$candidates} AND audio.ID = %d) candidate",
                $id
            ));
            if ($duplicate === null || (bool) $duplicate !== ($tab === 'duplicates')) {
                return false;
            }
        }

        $key = ll_audio_processor_skip_key($wordset_id, $tab);
        $rank = (int) (microtime(true) * 1000000);
        return ll_audio_processor_save_lease_is_owned($id, $lease)
            && (bool) update_post_meta($id, $key, $rank);
    } finally {
        ll_audio_processor_release_delete_lock($lease);
    }
}

function ll_audio_processor_defer_recording_handler(): void {
    $wordset_id = ll_audio_processor_verify_ajax_request(__('The queue request expired. Refresh the page and try again.', 'll-tools-text-domain'));
    $id = (int) filter_var($_POST['post_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $tab = $_POST['tab'] ?? '';
    $base = $_POST['save_base'] ?? '';
    if ($wordset_id <= 0 || !$id || !current_user_can('edit_post', $id)
        || !current_user_can('edit_post', wp_get_post_parent_id($id))) {
        wp_send_json_error(__('Permission denied', 'll-tools-text-domain'), 403);
    }
    if (!in_array($tab, ['queue', 'duplicates', 'reprocess'], true) || !is_string($base)) {
        wp_send_json_error(__('Invalid queue.', 'll-tools-text-domain'), 400);
    }
    if (!ll_audio_processor_defer_recording($id, $wordset_id, $tab, $base)) {
        wp_send_json_error(__('Could not skip this recording. Try again or refresh the queue.', 'll-tools-text-domain'), 409);
    }
    wp_send_json_success(['id' => $id]);
}
add_action('wp_ajax_ll_audio_processor_defer_recording', 'll_audio_processor_defer_recording_handler');

function ll_audio_processor_load_queue_counts_handler(): void {
    $wordset_id = ll_audio_processor_verify_ajax_request(__('The queue request expired. Refresh the page and try again.', 'll-tools-text-domain'));
    if ($wordset_id === 0) {
        wp_send_json_error(__('Permission denied', 'll-tools-text-domain'), 403);
    }

    wp_send_json_success(ll_audio_processor_get_queue_counts($wordset_id));
}
add_action('wp_ajax_ll_audio_processor_load_queue_counts', 'll_audio_processor_load_queue_counts_handler');

function ll_render_audio_processor_recording_item($recording, $duplicate_reason = '', string $return_url = '') {
    $recording_type_items = [];
    if (!empty($recording['recordingTypeItems']) && is_array($recording['recordingTypeItems'])) {
        foreach ($recording['recordingTypeItems'] as $item) {
            $slug = sanitize_title((string) ($item['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $name = ll_audio_processor_get_recording_type_name($slug, (string) ($item['name'] ?? ''));
            $recording_type_items[] = [
                'slug' => $slug,
                'name' => $name,
                'icon' => ll_audio_processor_get_recording_type_icon($slug),
            ];
        }
    } elseif (!empty($recording['recordingType'])) {
        $slug = sanitize_title((string) $recording['recordingType']);
        if ($slug !== '') {
            $fallback_name = !empty($recording['recordingTypes'][0]) ? (string) $recording['recordingTypes'][0] : '';
            $recording_type_items[] = [
                'slug' => $slug,
                'name' => ll_audio_processor_get_recording_type_name($slug, $fallback_name),
                'icon' => ll_audio_processor_get_recording_type_icon($slug),
            ];
        }
    }

    $duplicate_label = '';
    if ($duplicate_reason === 'published') {
        $duplicate_label = __('Published audio exists', 'll-tools-text-domain');
    } elseif ($duplicate_reason === 'queued') {
        $duplicate_label = __('Duplicate in queue', 'll-tools-text-domain');
    }
    $source_label = !empty($recording['isReprocessSource'])
        ? __('Saved original source', 'll-tools-text-domain')
        : '';

    $word_text = trim((string) ($recording['wordText'] ?? $recording['title'] ?? ''));
    $translation_text = trim((string) ($recording['translationText'] ?? ''));
    $store_in_title = !empty($recording['storeInTitle']);
    $parent_word_id = (int) ($recording['parentWordId'] ?? 0);
    $processor_return_url = $return_url !== '' ? $return_url : ll_audio_processor_get_page_url();
    $split_word_url = '';
    if (
        $parent_word_id > 0 &&
        current_user_can('view_ll_tools') &&
        current_user_can('edit_post', $parent_word_id) &&
        !empty($recording['splitWordEnabled']) &&
        function_exists('ll_tools_get_split_word_page_url')
    ) {
        $split_word_url = ll_tools_get_split_word_page_url($parent_word_id, [], $processor_return_url);
    }
    $display_word_text = function_exists('ll_tools_esc_html_display')
        ? ll_tools_esc_html_display($word_text)
        : esc_html($word_text);
    $display_translation_text = function_exists('ll_tools_esc_html_display')
        ? ll_tools_esc_html_display($translation_text)
        : esc_html($translation_text);
    $upload_date = trim((string) ($recording['uploadDate'] ?? ''));
    $upload_timestamp = isset($recording['uploadTimestamp'])
        ? (int) $recording['uploadTimestamp']
        : ll_audio_processor_get_recording_timestamp($upload_date);
    $fallback_upload_label = $upload_date;
    $upload_datetime_attr = '';

    if ($upload_timestamp > 0) {
        $fallback_upload_label = wp_date('Y-m-d H:i', $upload_timestamp, wp_timezone());
        $upload_datetime_attr = gmdate('c', $upload_timestamp);
    }
    ?>
    <div
        class="ll-recording-item"
        data-id="<?php echo esc_attr($recording['id']); ?>"
        data-parent-word-id="<?php echo esc_attr($parent_word_id); ?>"
    >
        <div class="ll-recording-label">
            <input type="checkbox" class="ll-recording-checkbox" id="ll-select-recording-<?php echo (int) $recording['id']; ?>" value="<?php echo esc_attr($recording['id']); ?>">
            <div class="ll-recording-info">
                <div
                    class="ll-word-title-block"
                    data-parent-word-id="<?php echo esc_attr($parent_word_id); ?>"
                    data-word-text="<?php echo esc_attr($word_text); ?>"
                    data-translation-text="<?php echo esc_attr($translation_text); ?>"
                    data-store-in-title="<?php echo $store_in_title ? '1' : '0'; ?>"
                >
                    <div class="ll-word-title-display-row">
                        <label for="ll-select-recording-<?php echo (int) $recording['id']; ?>" class="ll-word-title-display-text">
                            <strong class="ll-recording-title-text" dir="auto"><?php echo $display_word_text; ?></strong>
                            <span class="ll-recording-translation-text" dir="auto" <?php echo $translation_text === '' ? 'hidden' : ''; ?>>
                                <?php echo $display_translation_text; ?>
                            </span>
                        </label>
                        <span class="ll-word-title-actions">
                            <button type="button" class="ll-edit-word-title-btn button-link">
                                <?php echo esc_html__('Edit word', 'll-tools-text-domain'); ?>
                            </button>
                            <?php if ($split_word_url !== '') : ?>
                                <a
                                    href="<?php echo esc_url($split_word_url); ?>"
                                    class="button button-secondary button-small ll-split-word-link"
                                    data-split-word-url="<?php echo esc_attr($split_word_url); ?>"
                                    data-return-base-url="<?php echo esc_attr($processor_return_url); ?>"
                                >
                                    <?php echo esc_html__('Split word', 'll-tools-text-domain'); ?>
                                </a>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="ll-word-title-editor" hidden>
                        <div class="ll-word-editor-field">
                            <label for="<?php echo esc_attr('ll-word-title-input-' . (int) $recording['id']); ?>">
                                <?php echo esc_html__('Word', 'll-tools-text-domain'); ?>
                            </label>
                            <input
                                id="<?php echo esc_attr('ll-word-title-input-' . (int) $recording['id']); ?>"
                                type="text"
                                class="ll-word-title-input"
                                value="<?php echo esc_attr($word_text); ?>"
                                placeholder="<?php echo esc_attr__('Enter word', 'll-tools-text-domain'); ?>"
                                maxlength="200"
                                dir="auto"
                            >
                        </div>
                        <div class="ll-word-editor-field">
                            <label for="<?php echo esc_attr('ll-word-translation-input-' . (int) $recording['id']); ?>">
                                <?php echo esc_html__('Translation', 'll-tools-text-domain'); ?>
                            </label>
                            <input
                                id="<?php echo esc_attr('ll-word-translation-input-' . (int) $recording['id']); ?>"
                                type="text"
                                class="ll-word-translation-input"
                                value="<?php echo esc_attr($translation_text); ?>"
                                placeholder="<?php echo esc_attr__('Enter translation', 'll-tools-text-domain'); ?>"
                                dir="auto"
                            >
                        </div>
                        <div class="ll-word-editor-actions">
                            <button type="button" class="button button-small ll-save-word-title-btn">
                                <?php echo esc_html__('Save changes', 'll-tools-text-domain'); ?>
                            </button>
                            <button type="button" class="button button-small ll-cancel-word-title-btn">
                                <?php echo esc_html__('Cancel', 'll-tools-text-domain'); ?>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="ll-recording-meta">
                    <?php if (!empty($recording['categories'])): ?>
                        <span class="ll-recording-categories">
                            <?php echo esc_html(implode(', ', $recording['categories'])); ?>
                        </span>
                    <?php endif; ?>
                    <span class="ll-recording-type">
                        <span class="ll-recording-meta-label"><?php echo esc_html__('Type', 'll-tools-text-domain'); ?>:</span>
                        <span class="ll-recording-meta-value">
                            <?php if (!empty($recording_type_items)): ?>
                                <?php foreach ($recording_type_items as $index => $type): ?>
                                    <span class="ll-recording-type-entry" data-recording-type="<?php echo esc_attr($type['slug']); ?>">
                                        <span class="ll-recording-type-icon" aria-hidden="true"><?php echo esc_html($type['icon']); ?></span>
                                        <span class="ll-recording-type-text"><?php echo esc_html($type['name']); ?></span>
                                    </span>
                                    <?php if ($index < (count($recording_type_items) - 1)): ?>
                                        <span class="ll-recording-type-separator" aria-hidden="true">, </span>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="ll-recording-type-entry">
                                    <span class="ll-recording-type-text"><?php echo esc_html__('Unassigned', 'll-tools-text-domain'); ?></span>
                                </span>
                            <?php endif; ?>
                        </span>
                    </span>
                    <?php if ($duplicate_label): ?>
                        <span class="ll-recording-duplicate"><?php echo esc_html($duplicate_label); ?></span>
                    <?php endif; ?>
                    <?php if ($source_label): ?>
                        <span class="ll-recording-duplicate"><?php echo esc_html($source_label); ?></span>
                    <?php endif; ?>
                    <time
                        class="ll-recording-date"
                        <?php echo $upload_datetime_attr !== '' ? 'datetime="' . esc_attr($upload_datetime_attr) . '"' : ''; ?>
                        <?php echo $upload_timestamp > 0 ? 'data-upload-timestamp="' . esc_attr((string) $upload_timestamp) . '"' : ''; ?>
                    >
                        <?php echo esc_html($fallback_upload_label); ?>
                    </time>
                </div>
            </div>
        </div>
        <audio controls preload="none" src="<?php echo esc_url($recording['audioUrl']); ?>"></audio>
    </div>
    <?php
}

function ll_render_audio_processor_queue_panel(
    string $tab,
    bool $is_active,
    int $initial_page = 1,
    string $initial_cursor = ''
): void {
    $initial_page = max(1, $initial_page);
    ?>
    <div
        id="ll-recordings-<?php echo esc_attr($tab); ?>"
        class="ll-recordings-list <?php echo $is_active ? 'is-active' : ''; ?>"
        data-tab="<?php echo esc_attr($tab); ?>"
        data-page="<?php echo esc_attr((string) $initial_page); ?>"
        data-cursor="<?php echo esc_attr($initial_page > 1 ? $initial_cursor : ''); ?>"
        data-loaded="false"
        role="tabpanel"
        aria-hidden="<?php echo $is_active ? 'false' : 'true'; ?>"
    >
        <div class="ll-queue-status is-loading" role="status" aria-live="polite">
            <span class="ll-queue-status-text"><?php echo esc_html__('Loading recordings...', 'll-tools-text-domain'); ?></span>
            <button type="button" class="button ll-queue-retry" hidden>
                <?php echo esc_html__('Retry', 'll-tools-text-domain'); ?>
            </button>
        </div>
        <div class="ll-queue-items"></div>
        <div class="ll-queue-pagination" hidden>
            <button type="button" class="button ll-queue-page-previous">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" aria-hidden="true" focusable="false">
                    <path d="M20 12H4m7-7-7 7 7 7" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <?php echo esc_html__('Previous', 'll-tools-text-domain'); ?>
            </button>
            <span class="ll-queue-page-label" aria-live="polite"></span>
            <button type="button" class="button ll-queue-page-next">
                <?php echo esc_html__('Next', 'll-tools-text-domain'); ?>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" aria-hidden="true" focusable="false">
                    <path d="M4 12h16m-7-7 7 7-7 7" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </button>
        </div>
    </div>
    <?php
}

function ll_render_audio_processor_page() {
    if (function_exists('ll_tools_acknowledge_recording_notification_batch_from_processor_page')) {
        ll_tools_acknowledge_recording_notification_batch_from_processor_page();
    }

    $active_tab = 'queue';
    $requested_tab = isset($_GET['ll_ap_tab']) ? sanitize_key((string) $_GET['ll_ap_tab']) : '';
    if (in_array($requested_tab, ['queue', 'duplicates', 'reprocess'], true)) {
        $active_tab = $requested_tab;
    }
    $active_page = isset($_GET['ll_ap_page'])
        ? max(1, (int) wp_unslash((string) $_GET['ll_ap_page']))
        : 1;
    $active_cursor = isset($_GET['ll_ap_cursor']) && !is_array($_GET['ll_ap_cursor'])
        ? sanitize_text_field(wp_unslash((string) $_GET['ll_ap_cursor']))
        : '';
    if (strlen($active_cursor) > 512) {
        $active_cursor = '';
    }
    $active_request_page = ll_audio_processor_normalize_queue_page_request(
        $active_tab,
        $active_page,
        ll_audio_processor_queue_page_size(),
        $active_cursor
    );
    $active_page = (int) $active_request_page['page'];
    $active_cursor = (string) $active_request_page['cursor'];
    $queue_counts = ll_audio_processor_get_queue_counts();
    ?>
    <div class="wrap ll-audio-processor-wrap" aria-busy="false">
        <h1><?php esc_html_e('Audio Processor', 'll-tools-text-domain'); ?></h1>
        <p><?php esc_html_e('Process uploaded audio recordings with configurable noise reduction, loudness normalization, and silence trimming.', 'll-tools-text-domain'); ?></p>

            <div class="ll-processing-options">
                <h3><?php esc_html_e('Processing Options', 'll-tools-text-domain'); ?></h3>
                <label>
                    <input type="checkbox" id="ll-enable-trim" checked>
                    <span><?php esc_html_e('Trim silence from start and end', 'll-tools-text-domain'); ?></span>
                </label>
                <label>
                    <input type="checkbox" id="ll-enable-noise" checked>
                    <span><?php esc_html_e('Apply noise reduction', 'll-tools-text-domain'); ?></span>
                </label>
                <label>
                    <input type="checkbox" id="ll-enable-loudness" checked>
                    <span><?php esc_html_e('Normalize loudness', 'll-tools-text-domain'); ?></span>
                </label>
            </div>

            <div class="ll-processor-controls">
                <button id="ll-select-all" class="button"><?php esc_html_e('Select All', 'll-tools-text-domain'); ?></button>
                <button id="ll-deselect-all" class="button"><?php esc_html_e('Deselect All', 'll-tools-text-domain'); ?></button>
                <button id="ll-process-selected" class="button button-primary" disabled>
                    <?php esc_html_e('Process Selected', 'll-tools-text-domain'); ?> (<span id="ll-selected-count">0</span>)
                </button>
                <button id="ll-delete-selected" class="ll-btn-danger" type="button" disabled>
                    <span class="ll-btn-label"><?php esc_html_e('Delete Selected', 'll-tools-text-domain'); ?></span> (<span id="ll-delete-selected-count">0</span>)
                </button>
            </div>

            <div id="ll-processor-status" class="ll-processor-status" style="display:none;">
                <div class="ll-progress-bar">
                    <div class="ll-progress-fill" style="width: 0%"></div>
                </div>
                <p class="ll-status-text" role="status"><?php esc_html_e('Processing...', 'll-tools-text-domain'); ?></p>
            </div>
            <p id="ll-delete-status" class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true"></p>

            <div id="ll-save-progress-overlay" class="ll-save-progress-overlay" hidden aria-hidden="true">
                <div class="ll-save-progress-panel" role="status" aria-live="assertive" aria-atomic="true">
                    <h2 class="ll-save-progress-title"><?php echo esc_html__('Saving Processed Audio', 'll-tools-text-domain'); ?></h2>
                    <p id="ll-save-progress-current" class="ll-save-progress-current"><?php echo esc_html__('Preparing uploads...', 'll-tools-text-domain'); ?></p>
                    <div class="ll-progress-bar ll-save-progress-bar" aria-hidden="true">
                        <div id="ll-save-progress-fill" class="ll-progress-fill" style="width: 0%"></div>
                    </div>
                    <p id="ll-save-progress-count" class="ll-save-progress-count">0 / 0</p>
                    <p class="ll-save-progress-note">
                        <?php echo esc_html__('Keep this page open until saving is complete. Navigating away will interrupt remaining uploads.', 'll-tools-text-domain'); ?>
                    </p>
                </div>
            </div>

            <div
                class="ll-audio-processor-tabs"
                role="tablist"
                data-initial-tab="<?php echo esc_attr($active_tab); ?>"
                data-auto-select-work="<?php echo $requested_tab === '' ? 'true' : 'false'; ?>"
            >
                <button
                    type="button"
                    class="ll-audio-processor-tab <?php echo $active_tab === 'queue' ? 'is-active' : ''; ?>"
                    data-tab="queue"
                    role="tab"
                    aria-selected="<?php echo $active_tab === 'queue' ? 'true' : 'false'; ?>"
                    aria-controls="ll-recordings-queue"
                >
                    <span class="ll-tab-label"><?php echo esc_html__('Queue', 'll-tools-text-domain'); ?></span>
                    <span class="ll-tab-count" data-tab-count="queue"><?php echo esc_html($queue_counts['queue'] === null ? '…' : number_format_i18n((int) $queue_counts['queue'])); ?></span>
                </button>
                <button
                    type="button"
                    class="ll-audio-processor-tab <?php echo $active_tab === 'duplicates' ? 'is-active' : ''; ?>"
                    data-tab="duplicates"
                    role="tab"
                    aria-selected="<?php echo $active_tab === 'duplicates' ? 'true' : 'false'; ?>"
                    aria-controls="ll-recordings-duplicates"
                >
                    <span class="ll-tab-label"><?php echo esc_html__('Duplicates', 'll-tools-text-domain'); ?></span>
                    <span class="ll-tab-count" data-tab-count="duplicates"><?php echo esc_html($queue_counts['duplicates'] === null ? '…' : number_format_i18n((int) $queue_counts['duplicates'])); ?></span>
                </button>
                <button
                    type="button"
                    class="ll-audio-processor-tab <?php echo $active_tab === 'reprocess' ? 'is-active' : ''; ?>"
                    data-tab="reprocess"
                    role="tab"
                    aria-selected="<?php echo $active_tab === 'reprocess' ? 'true' : 'false'; ?>"
                    aria-controls="ll-recordings-reprocess"
                >
                    <span class="ll-tab-label"><?php echo esc_html__('Reprocess', 'll-tools-text-domain'); ?></span>
                    <span class="ll-tab-count" data-tab-count="reprocess"><?php echo esc_html($queue_counts['reprocess'] === null ? '…' : number_format_i18n((int) $queue_counts['reprocess'])); ?></span>
                </button>
            </div>

            <?php ll_render_audio_processor_queue_panel('queue', $active_tab === 'queue', $active_tab === 'queue' ? $active_page : 1, $active_tab === 'queue' ? $active_cursor : ''); ?>
            <?php ll_render_audio_processor_queue_panel('duplicates', $active_tab === 'duplicates', $active_tab === 'duplicates' ? $active_page : 1, $active_tab === 'duplicates' ? $active_cursor : ''); ?>
            <?php ll_render_audio_processor_queue_panel('reprocess', $active_tab === 'reprocess', $active_tab === 'reprocess' ? $active_page : 1, $active_tab === 'reprocess' ? $active_cursor : ''); ?>

            <!-- Review Interface (shown after processing) -->
            <div id="ll-review-interface" class="ll-review-interface">
                <h2><?php esc_html_e('Review Processed Audio', 'll-tools-text-domain'); ?></h2>
                <p id="ll-save-status" class="ll-review-save-status" role="status" aria-live="polite" aria-atomic="true"></p>
                <div id="ll-review-files-container"></div>
                <div class="ll-review-actions">
                    <button id="ll-save-all" class="ll-btn-save-all"><?php esc_html_e('Save All Changes', 'll-tools-text-domain'); ?></button>
                    <button id="ll-delete-all-review" class="button button-link-delete"><?php esc_html_e('Delete All', 'll-tools-text-domain'); ?></button>
                    <button id="ll-cancel-review" class="ll-btn-cancel"><?php esc_html_e('Cancel', 'll-tools-text-domain'); ?></button>
                </div>
            </div>
    </div>
    <?php
}

/**
 * AJAX handler to save processed audio file
 */
add_action('wp_ajax_ll_save_processed_audio', 'll_save_processed_audio_handler');

/**
 * Resolve a stored recording or durable-receipt path to a safe deletable file
 * path inside uploads.
 *
 * Stored `audio_file_path` values are expected to be ABSPATH-relative. This
 * helper rejects anything that resolves outside the current uploads base dir.
 */
function ll_audio_processor_resolve_safe_delete_path($stored_path) {
    $stored_path = trim((string) $stored_path);
    if ($stored_path === '') {
        return '';
    }

    $uploads = wp_get_upload_dir();
    if (!empty($uploads['error']) || empty($uploads['basedir'])) {
        return '';
    }

    $normalized_input = wp_normalize_path($stored_path);
    $is_windows_absolute = preg_match('~^[a-zA-Z]:/~', $normalized_input) === 1;
    $is_existing_unix_absolute = strpos($normalized_input, '/') === 0 && file_exists($normalized_input);
    $candidate = ($is_windows_absolute || $is_existing_unix_absolute)
        ? $normalized_input
        : wp_normalize_path(ABSPATH . ltrim($stored_path, "/\\"));
    if (!file_exists($candidate)) {
        return '';
    }

    $real = realpath($candidate);
    if (!is_string($real) || $real === '') {
        return '';
    }

    $uploads_real = realpath((string) $uploads['basedir']);
    if (!is_string($uploads_real) || $uploads_real === '') {
        return '';
    }

    $real_norm = wp_normalize_path($real);
    $uploads_base = wp_normalize_path(untrailingslashit($uploads_real));
    if ($uploads_base === '') {
        return '';
    }

    // Windows paths are case-insensitive. Unix paths are not: lowercasing
    // there would make a case-distinct sibling such as `UPLOADS` pass the
    // containment check for an `uploads` base directory.
    $case_insensitive = DIRECTORY_SEPARATOR === '\\';
    $real_cmp = $case_insensitive ? strtolower($real_norm) : $real_norm;
    $base_cmp = $case_insensitive ? strtolower($uploads_base) : $uploads_base;
    if ($real_cmp !== $base_cmp && strpos($real_cmp, $base_cmp . '/') !== 0) {
        return '';
    }

    return $real_norm;
}

function ll_audio_processor_collect_processing_settings_from_request(): array {
    $int_fields = [
        'trim_start' => 'trim_start',
        'trim_end' => 'trim_end',
        'source_samples' => 'source_samples',
        'sample_rate' => 'sample_rate',
    ];
    $settings = [];
    foreach ($int_fields as $request_key => $setting_key) {
        if (!isset($_POST[$request_key])) {
            continue;
        }
        $settings[$setting_key] = max(0, (int) wp_unslash((string) $_POST[$request_key]));
    }

    foreach (['enable_trim', 'enable_noise', 'enable_loudness', 'used_original_source'] as $request_key) {
        if (!isset($_POST[$request_key])) {
            continue;
        }
        $settings[$request_key] = ((string) wp_unslash((string) $_POST[$request_key]) === '1') ? 1 : 0;
    }

    if (!empty($settings)) {
        $settings['processed_at'] = current_time('mysql');
        $settings['processed_by'] = (int) get_current_user_id();
    }

    return $settings;
}

function ll_audio_processor_save_error(string $code, string $message, ?int $status = null, bool $definitive = true, bool $retryable = false): WP_Error {
    return new WP_Error('audio_processor_save_' . $code, $message, [
        'status' => $status,
        'definitive' => $definitive,
        'retryable' => $retryable,
    ]);
}

function ll_audio_processor_save_unconfirmed(): WP_Error {
    return ll_audio_processor_save_error('unconfirmed', __('This save could not be verified. Check the recording before starting a new save.', 'll-tools-text-domain'), 409, false);
}

/** Read fresh metadata so an incomplete commit cannot be acknowledged from cached state. */
function ll_audio_processor_refresh_save_meta(int $audio_post_id): bool {
    global $wpdb;
    wp_cache_delete($audio_post_id, 'post_meta');
    $wpdb->last_error = '';
    return is_array(update_meta_cache('post', [$audio_post_id])) && $wpdb->last_error === '';
}

function ll_audio_processor_read_save_result(int $audio_post_id, array $intent): ?array {
    global $wpdb;
    $relative_path = $intent['file_path'];
    $file = ll_audio_processor_resolve_safe_delete_path($relative_path);
    if ($file === '' || !is_file($file) || !is_readable($file) || filesize($file) <= 0
        || !ll_audio_processor_refresh_save_meta($audio_post_id)) {
        return null;
    }
    $audio_post = ll_audio_processor_read_post_state($audio_post_id);
    if (!$audio_post['known'] || $audio_post['post_type'] !== 'word_audio' || $audio_post['post_status'] !== 'publish'
        || $audio_post['post_parent'] !== $intent['parent_id']
        || get_post_meta($audio_post_id, 'audio_file_path', true) !== $relative_path
        || get_post_meta($audio_post_id, '_ll_processed_audio_date', true) !== $intent['processed_at']
        || metadata_exists('post', $audio_post_id, '_ll_needs_audio_processing')
        || metadata_exists('post', $audio_post_id, '_ll_needs_audio_review')
        || ($intent['processing_settings'] && get_post_meta($audio_post_id, LL_TOOLS_AUDIO_PROCESSING_SETTINGS_META_KEY, true) !== $intent['processing_settings'])) {
        return null;
    }
    if ($intent['publish_parent']) {
        $parent = ll_audio_processor_read_post_state($intent['parent_id']);
        if (!$parent['known'] || $parent['post_type'] !== 'words' || $parent['post_status'] !== 'publish') {
            return null;
        }
    }
    if ($intent['recording_type'] !== '') {
        wp_cache_delete($audio_post_id, 'recording_type_relationships');
        $types = wp_get_object_terms($audio_post_id, 'recording_type', ['fields' => 'slugs']);
        if ($wpdb->last_error !== '' || $types !== [$intent['recording_type']]) {
            return null;
        }
    }
    return [
        'message' => __('Audio processed and published successfully', 'll-tools-text-domain'),
        'file_path' => $relative_path,
        'save_base' => hash('sha256', $relative_path),
        'audio_post_id' => $audio_post_id,
        'recording_type' => $intent['recording_type'],
        'save_request_id' => $intent['request_id'],
    ];
}

function ll_audio_processor_save_lease_is_owned(int $audio_post_id, array $lease): bool {
    return time() < $lease['expires_at']
        && ll_audio_processor_delete_lock_value($audio_post_id) === $lease['lease_value'];
}

function ll_audio_processor_write_save_intent(int $audio_post_id, array $intent): bool {
    update_post_meta($audio_post_id, '_ll_audio_processor_save_intent', wp_slash($intent));
    return ll_audio_processor_refresh_save_meta($audio_post_id)
        && get_post_meta($audio_post_id, '_ll_audio_processor_save_intent', true) === $intent;
}

function ll_audio_processor_mark_save_complete(int $audio_post_id, array $intent, array $lease): bool {
    if ($intent['request_id'] === '' || !empty($intent['complete'])) {
        return true;
    }
    $intent['complete'] = true;
    return ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)
        && ll_audio_processor_write_save_intent($audio_post_id, $intent);
}

/** Complete the same staged upload on retry without moving a second file. */
function ll_audio_processor_finish_save(int $audio_post_id, array $intent, string $current_path, array $lease) {
    $relative_path = $intent['file_path'];
    $file = ll_audio_processor_resolve_safe_delete_path($relative_path);
    if ($file === '' || !is_file($file) || !is_readable($file) || filesize($file) <= 0
        || !ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)) {
        return ll_audio_processor_save_unconfirmed();
    }
    if ($current_path !== $relative_path) {
        if ($current_path !== '' && function_exists('ll_tools_store_original_audio_if_enabled')) {
            ll_tools_store_original_audio_if_enabled($audio_post_id, $current_path, [], 'audio_processor');
        }
        if (!ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)) {
            return ll_audio_processor_save_unconfirmed();
        }
        update_post_meta($audio_post_id, 'audio_file_path', wp_slash($relative_path));
        if (!ll_audio_processor_refresh_save_meta($audio_post_id)
            || get_post_meta($audio_post_id, 'audio_file_path', true) !== $relative_path) {
            return ll_audio_processor_save_unconfirmed();
        }
    }
    if (!ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)) {
        return ll_audio_processor_save_unconfirmed();
    }
    update_post_meta($audio_post_id, '_ll_processed_audio_date', $intent['processed_at']);
    if ($intent['processing_settings']) {
        update_post_meta($audio_post_id, LL_TOOLS_AUDIO_PROCESSING_SETTINGS_META_KEY, wp_slash($intent['processing_settings']));
    }
    if ($intent['recording_type'] !== '' && is_wp_error(wp_set_object_terms($audio_post_id, $intent['recording_type'], 'recording_type'))) {
        return ll_audio_processor_save_unconfirmed();
    }
    if (!ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)
        || is_wp_error(wp_update_post(['ID' => $audio_post_id, 'post_status' => 'publish'], true))) {
        return ll_audio_processor_save_unconfirmed();
    }
    if ($intent['publish_parent'] && (!ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)
        || is_wp_error(wp_update_post(['ID' => $intent['parent_id'], 'post_status' => 'publish'], true)))) {
        return ll_audio_processor_save_unconfirmed();
    }
    if (!ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)) {
        return ll_audio_processor_save_unconfirmed();
    }
    // Leave the queue entry available until the processor has applied the rest of the change.
    delete_post_meta($audio_post_id, '_ll_needs_audio_processing');
    delete_post_meta($audio_post_id, '_ll_needs_audio_review');
    $result = ll_audio_processor_read_save_result($audio_post_id, $intent);
    if ($result === null || !ll_audio_processor_mark_save_complete($audio_post_id, $intent, $lease)) {
        return ll_audio_processor_save_unconfirmed();
    }
    // A later processing pass starts fresh, including for other reviewers.
    foreach (array_keys(get_post_meta($audio_post_id)) as $key) {
        if (preg_match('/^_ll_ap_skip_\d+_\d+_(queue|duplicates|reprocess)$/D', (string) $key)) {
            delete_post_meta($audio_post_id, $key);
        }
    }
    return $result;
}

function ll_audio_processor_save_recording_under_lease(
    int $audio_post_id,
    string $recording_type,
    string $request_id,
    string $save_base,
    array $file,
    array $processing_settings,
    array $lease,
    int $wordset_id = 0
) {
    $audio_post = ll_audio_processor_read_post_state($audio_post_id);
    if (!$audio_post['known']) {
        return ll_audio_processor_save_unconfirmed();
    }
    if ($audio_post['post_type'] !== 'word_audio' || $audio_post['post_status'] === 'trash') {
        return ll_audio_processor_save_error('invalid', __('Invalid audio post', 'll-tools-text-domain'));
    }
    wp_cache_delete($audio_post_id, 'posts');
    if (!current_user_can('edit_post', $audio_post_id)) {
        return ll_audio_processor_save_error('permission', __('Insufficient permissions to edit this recording.', 'll-tools-text-domain'));
    }
    $parent_id = $audio_post['post_parent'];
    if ($parent_id <= 0) {
        return ll_audio_processor_save_error('invalid', __('No parent word post found', 'll-tools-text-domain'));
    }
    wp_cache_delete($parent_id, 'posts');
    $parent_word = get_post($parent_id);
    if (!$parent_word || $parent_word->post_type !== 'words' || $parent_word->post_status === 'trash') {
        return ll_audio_processor_save_error('invalid', __('Invalid parent word post', 'll-tools-text-domain'));
    }
    if (!current_user_can('edit_post', $parent_word->ID)) {
        return ll_audio_processor_save_error('permission', __('Insufficient permissions to edit the parent word.', 'll-tools-text-domain'));
    }
    if (!ll_audio_processor_parent_matches_wordset($parent_id, $wordset_id)) {
        return ll_audio_processor_save_error('permission', __('Permission denied', 'll-tools-text-domain'), 403);
    }
    if (!ll_audio_processor_refresh_save_meta($audio_post_id)) {
        return ll_audio_processor_save_unconfirmed();
    }

    $current_path = trim((string) get_post_meta($audio_post_id, 'audio_file_path', true));
    $previous_intent = get_post_meta($audio_post_id, '_ll_audio_processor_save_intent', true);
    $user_id = get_current_user_id();
    if ($previous_intent !== '') {
        if (!is_array($previous_intent) || !isset($previous_intent['request_id'], $previous_intent['save_base'], $previous_intent['user_id'],
            $previous_intent['file_path'], $previous_intent['parent_id'], $previous_intent['publish_parent'], $previous_intent['recording_type'],
            $previous_intent['processed_at'], $previous_intent['processing_settings'])) {
            return ll_audio_processor_save_unconfirmed();
        }
        $confirmed = ll_audio_processor_read_save_result($audio_post_id, $previous_intent);
        // The processing fields are only written after switching to a staged file.
        // An unchanged source with no usable staged path can start the upload again.
        $can_restage = empty($previous_intent['complete']) && $previous_intent['parent_id'] === (int) $parent_word->ID
            && $previous_intent['save_base'] === hash('sha256', $current_path)
            && ll_audio_processor_resolve_safe_delete_path($previous_intent['file_path']) === '';
        if ($request_id !== '' && $previous_intent['request_id'] === $request_id && $previous_intent['user_id'] === $user_id) {
            if ($previous_intent['save_base'] !== $save_base) {
                return ll_audio_processor_save_unconfirmed();
            }
            if ($confirmed !== null) {
                return ll_audio_processor_mark_save_complete($audio_post_id, $previous_intent, $lease)
                    ? $confirmed : ll_audio_processor_save_unconfirmed();
            }
            if (!$can_restage) {
                if (empty($previous_intent['complete']) && $previous_intent['parent_id'] === (int) $parent_word->ID
                    && ($current_path === $previous_intent['file_path'] || hash('sha256', $current_path) === $save_base)) {
                    return ll_audio_processor_finish_save($audio_post_id, $previous_intent, $current_path, $lease);
                }
                return ll_audio_processor_save_unconfirmed();
            }
        }
        if (empty($previous_intent['complete']) && $confirmed === null && !$can_restage) {
            return ll_audio_processor_save_unconfirmed();
        }
    }
    if ($request_id !== '' && !hash_equals(hash('sha256', $current_path), $save_base)) {
        return ll_audio_processor_save_error('stale', __('The recording has changed. Reload it before saving.', 'll-tools-text-domain'), 409);
    }
    if (!$file) {
        return ll_audio_processor_save_error('invalid', __('Missing required data', 'll-tools-text-domain'));
    }
    if (!function_exists('ll_tools_validate_recording_upload_file')) {
        return ll_audio_processor_save_error('unavailable', __('Audio upload validation is unavailable', 'll-tools-text-domain'));
    }
    $upload_validation = ll_tools_validate_recording_upload_file($file);
    if (empty($upload_validation['valid'])) {
        return ll_audio_processor_save_error('upload', $upload_validation['error'] ?: __('Invalid audio upload.', 'll-tools-text-domain'), (int) $upload_validation['status']);
    }
    $upload_dir = wp_upload_dir();
    if (!empty($upload_dir['error']) || empty($upload_dir['path']) || !wp_mkdir_p((string) $upload_dir['path'])) {
        return ll_audio_processor_save_error('upload', __('Upload directory is unavailable', 'll-tools-text-domain'), null, true, true);
    }

    $processed_at = current_time('mysql');
    if ($request_id !== '') {
        $processing_settings['save_request_id'] = $request_id;
        $processing_settings['processed_at'] = $processed_at;
        $processing_settings['processed_by'] = $user_id;
    }
    $intent = [
        'request_id' => $request_id,
        'save_base' => $save_base,
        'user_id' => $user_id,
        'file_path' => '',
        'parent_id' => (int) $parent_word->ID,
        'publish_parent' => $parent_word->post_status === 'draft',
        'recording_type' => $recording_type,
        'processed_at' => $processed_at,
        'processing_settings' => $processing_settings,
        'complete' => false,
    ];
    if (!ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)
        || ($request_id !== '' && !ll_audio_processor_write_save_intent($audio_post_id, $intent))) {
        return ll_audio_processor_save_unconfirmed();
    }

    $title = sanitize_file_name($parent_word->post_title);
    $existing_types = wp_get_post_terms($audio_post_id, 'recording_type', ['fields' => 'slugs']);
    $type_for_filename = $recording_type ?: (!is_wp_error($existing_types) && $existing_types ? $existing_types[0] : '');
    $type_suffix = $type_for_filename ? '_' . $type_for_filename : '';
    $ext = sanitize_key((string) $upload_validation['ext']) ?: 'mp3';
    $file['name'] = $title . $type_suffix . '_' . $audio_post_id . '_' . time() . '.' . $ext;
    if (!empty($upload_validation['mime'])) {
        $file['type'] = (string) $upload_validation['mime'];
    }
    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    $upload = wp_handle_upload($file, [
        'test_form' => false,
        'test_type' => false,
        'mimes' => ll_tools_get_allowed_recording_upload_mimes(),
    ]);
    if (!is_array($upload) || !empty($upload['error']) || empty($upload['file'])) {
        if ($request_id !== '') {
            if (!ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)) {
                return ll_audio_processor_save_unconfirmed();
            }
            if ($previous_intent === '') {
                delete_post_meta($audio_post_id, '_ll_audio_processor_save_intent');
            } else {
                ll_audio_processor_write_save_intent($audio_post_id, $previous_intent);
            }
            if (!ll_audio_processor_refresh_save_meta($audio_post_id)
                || get_post_meta($audio_post_id, '_ll_audio_processor_save_intent', true) !== $previous_intent) {
                return ll_audio_processor_save_unconfirmed();
            }
        }
        $upload_error = is_array($upload) ? (string) ($upload['error'] ?? '') : '';
        return ll_audio_processor_save_error('upload', $upload_error !== '' ? sprintf(
            /* translators: %s: upload subsystem error message */
            __('Failed to save file: %s', 'll-tools-text-domain'), $upload_error
        ) : __('Failed to save file', 'll-tools-text-domain'), $upload_error !== '' ? 400 : null, true, true);
    }
    $intent['file_path'] = str_replace(
        wp_normalize_path(untrailingslashit(ABSPATH)), '', wp_normalize_path((string) $upload['file'])
    );
    if (!ll_audio_processor_save_lease_is_owned($audio_post_id, $lease)
        || ($request_id !== '' && !ll_audio_processor_write_save_intent($audio_post_id, $intent))) {
        return ll_audio_processor_save_unconfirmed();
    }
    return ll_audio_processor_finish_save($audio_post_id, $intent, $current_path, $lease);
}

function ll_audio_processor_save_recording(
    int $audio_post_id,
    string $recording_type,
    string $request_id,
    string $save_base,
    array $file,
    array $processing_settings,
    int $wordset_id = 0
) {
    if (!current_user_can('view_ll_tools') || !current_user_can('upload_files')) {
        return ll_audio_processor_save_error('permission', __('Permission denied', 'll-tools-text-domain'));
    }
    if ($audio_post_id <= 0 || ($request_id !== '' && (!preg_match('/^[a-f0-9]{32}$/D', $request_id) || !preg_match('/^[a-f0-9]{64}$/D', $save_base)))) {
        return ll_audio_processor_save_error('invalid', __('Invalid audio save request.', 'll-tools-text-domain'), 400);
    }
    $lease = ll_audio_processor_acquire_delete_lock($audio_post_id);
    if (empty($lease['acquired'])) {
        return ll_audio_processor_save_error('busy', __('The recording is being saved or deleted. Try again shortly.', 'll-tools-text-domain'), 409, false, true);
    }
    try {
        return ll_audio_processor_save_recording_under_lease(
            $audio_post_id,
            $recording_type,
            $request_id,
            $save_base,
            $file,
            $processing_settings,
            $lease,
            $wordset_id
        );
    } finally {
        ll_audio_processor_release_delete_lock($lease);
    }
}

function ll_save_processed_audio_handler() {
    $wordset_id = ll_audio_processor_verify_ajax_request();
    $request_id = $_POST['save_request_id'] ?? '';
    $save_base = $_POST['save_base'] ?? '';
    $result = ll_audio_processor_save_recording(
        (int) filter_var($_POST['post_id'] ?? 0, FILTER_VALIDATE_INT),
        isset($_POST['recording_type']) && is_string($_POST['recording_type']) ? sanitize_title(wp_unslash($_POST['recording_type'])) : '',
        is_string($request_id) ? $request_id : 'invalid',
        is_string($save_base) ? $save_base : '',
        (array) ($_FILES['audio'] ?? []),
        ll_audio_processor_collect_processing_settings_from_request(),
        $wordset_id
    );
    if (is_wp_error($result)) {
        $details = $result->get_error_data();
        $message = $result->get_error_message();
        wp_send_json_error($request_id === '' ? $message : [
            'code' => $result->get_error_code(),
            'message' => $message,
            'definitive' => $details['definitive'],
            'retryable' => $details['retryable'],
        ], $details['status']);
    }
    if ($request_id === '') {
        unset($result['save_request_id']);
    }
    wp_send_json_success($result);
}

add_action('wp_ajax_ll_audio_processor_update_word_text', 'll_audio_processor_update_word_text_handler');
add_action('wp_ajax_ll_audio_processor_update_word_title', 'll_audio_processor_update_word_text_handler');

function ll_audio_processor_update_word_text_handler() {
    $wordset_id = ll_audio_processor_verify_ajax_request();

    if (!current_user_can('view_ll_tools')) {
        wp_send_json_error(__('Permission denied', 'll-tools-text-domain'));
    }

    $word_id = isset($_POST['word_id']) ? intval($_POST['word_id']) : 0;
    $word_text_raw = isset($_POST['word_text'])
        ? wp_unslash($_POST['word_text'])
        : (isset($_POST['title']) ? wp_unslash($_POST['title']) : '');
    $translation_text_raw = isset($_POST['translation_text']) ? wp_unslash($_POST['translation_text']) : '';

    $word_text = function_exists('ll_sanitize_word_title_text')
        ? ll_sanitize_word_title_text($word_text_raw)
        : trim(sanitize_text_field((string) $word_text_raw));
    $translation_text = sanitize_text_field((string) $translation_text_raw);
    if (function_exists('ll_tools_strip_display_word_joiners')) {
        $translation_text = ll_tools_strip_display_word_joiners($translation_text);
    }
    $translation_text = trim((string) $translation_text);

    if (!$word_id || $word_text === '') {
        wp_send_json_error(__('Missing required data', 'll-tools-text-domain'));
    }

    $word_post = get_post($word_id);
    if (!$word_post || $word_post->post_type !== 'words') {
        wp_send_json_error(__('Invalid word post', 'll-tools-text-domain'));
    }

    if (!current_user_can('edit_post', $word_id)) {
        wp_send_json_error(__('Insufficient permissions to edit this word.', 'll-tools-text-domain'));
    }
    if (!ll_audio_processor_parent_matches_wordset($word_id, $wordset_id)) {
        wp_send_json_error(__('Permission denied', 'll-tools-text-domain'), 403);
    }

    $updated = function_exists('ll_tools_update_word_target_text')
        ? ll_tools_update_word_target_text($word_id, $word_text, true)
        : wp_update_post([
            'ID' => $word_id,
            'post_title' => $word_text,
        ], true);

    if (is_wp_error($updated)) {
        wp_send_json_error(__('Could not update word details.', 'll-tools-text-domain'));
    }

    if (!ll_tools_save_word_editor_translation($word_id, $translation_text)) {
        wp_send_json_error(__('Could not update word details.', 'll-tools-text-domain'), 503);
    }

    $word_values = ll_audio_processor_get_word_editor_values($word_id);

    wp_send_json_success([
        'word_id' => $word_id,
        'title' => (string) ($word_values['word_text'] ?? ''),
        'wordText' => (string) ($word_values['word_text'] ?? ''),
        'translationText' => (string) ($word_values['translation_text'] ?? ''),
        'storeInTitle' => !empty($word_values['store_in_title']),
    ]);
}

/**
 * AJAX handler to delete an audio recording
 */
add_action('wp_ajax_ll_delete_audio_recording', 'll_delete_audio_recording_handler');

function ll_audio_processor_delete_receipt_key(int $user_id, int $audio_post_id): string {
    return 'll_ap_delete_receipt_' . md5(max(0, $user_id) . ':' . max(0, $audio_post_id));
}

function ll_audio_processor_delete_lease_prefix(): string {
    return 'll_ap_delete_';
}

/**
 * @return array{value:string,timeout:string}
 */
function ll_audio_processor_delete_lock_option_names(int $audio_post_id): array {
    return ll_tools_public_ajax_client_lease_option_names(
        ll_audio_processor_delete_lease_prefix(),
        (string) max(0, $audio_post_id),
        1
    );
}

function ll_audio_processor_delete_lock_key(int $audio_post_id): string {
    $names = ll_audio_processor_delete_lock_option_names($audio_post_id);
    return (string) $names['value'];
}

function ll_audio_processor_delete_lock_timeout_key(int $audio_post_id): string {
    $names = ll_audio_processor_delete_lock_option_names($audio_post_id);
    return (string) $names['timeout'];
}

function ll_audio_processor_delete_receipt_ttl(): int {
    $ttl = (int) apply_filters('ll_audio_processor_delete_receipt_ttl', 5 * MINUTE_IN_SECONDS);
    return max(30, min(15 * MINUTE_IN_SECONDS, $ttl));
}

function ll_audio_processor_delete_pending_journal_ttl(): int {
    $ttl = (int) apply_filters('ll_audio_processor_delete_pending_journal_ttl', 30 * DAY_IN_SECONDS);
    return max(DAY_IN_SECONDS, min(90 * DAY_IN_SECONDS, $ttl));
}

function ll_audio_processor_delete_lock_seconds(): int {
    $seconds = (int) apply_filters('ll_audio_processor_delete_lock_seconds', 120);
    return max(30, min(5 * MINUTE_IN_SECONDS, $seconds));
}

/**
 * Read one post directly from the database so absence can be distinguished
 * from a failed lookup. Destructive cleanup must proceed only after a
 * successful read has proved that the recording row is absent.
 *
 * @return array{known:bool,exists:bool,post_type:string,post_status:string,post_parent:int}
 */
function ll_audio_processor_read_post_state(int $post_id): array {
    global $wpdb;

    $unknown = [
        'known' => false,
        'exists' => false,
        'post_type' => '',
        'post_status' => '',
        'post_parent' => 0,
    ];
    if ($post_id <= 0 || !($wpdb instanceof wpdb)) {
        return $unknown;
    }

    $wpdb->last_error = '';
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT ID, post_type, post_status, post_parent
         FROM {$wpdb->posts}
         WHERE ID = %d
         LIMIT 1 /* ll_audio_processor_post_state */",
        $post_id
    ), ARRAY_A);
    if ((string) $wpdb->last_error !== '' || ($row !== null && !is_array($row))) {
        return $unknown;
    }
    if ($row === null) {
        return array_merge($unknown, [
            'known' => true,
            'exists' => false,
        ]);
    }

    return [
        'known' => true,
        'exists' => true,
        'post_type' => (string) ($row['post_type'] ?? ''),
        'post_status' => (string) ($row['post_status'] ?? ''),
        'post_parent' => max(0, (int) ($row['post_parent'] ?? 0)),
    ];
}

/**
 * Read one exact post-meta key without treating a query error as absence.
 *
 * @return array{known:bool,exists:bool}
 */
function ll_audio_processor_read_post_meta_state(int $post_id, string $meta_key): array {
    global $wpdb;

    if ($post_id <= 0 || $meta_key === '' || !($wpdb instanceof wpdb)) {
        return [
            'known' => false,
            'exists' => false,
        ];
    }

    $wpdb->last_error = '';
    $meta_id = $wpdb->get_var($wpdb->prepare(
        "SELECT meta_id
         FROM {$wpdb->postmeta}
         WHERE post_id = %d AND meta_key = %s
         LIMIT 1 /* ll_audio_processor_post_meta_state */",
        $post_id,
        $meta_key
    ));
    if ((string) $wpdb->last_error !== '') {
        return [
            'known' => false,
            'exists' => false,
        ];
    }

    return [
        'known' => true,
        'exists' => $meta_id !== null,
    ];
}

/**
 * @return array<string,mixed>
 */
function ll_audio_processor_get_delete_receipt(int $user_id, int $audio_post_id): array {
    if ($user_id <= 0 || $audio_post_id <= 0) {
        return [];
    }

    $receipt_key = ll_audio_processor_delete_receipt_key($user_id, $audio_post_id);
    $durable_receipt = get_option($receipt_key, false);
    if (
        is_array($durable_receipt)
        && (int) ($durable_receipt['user_id'] ?? 0) === $user_id
        && (int) ($durable_receipt['post_id'] ?? 0) === $audio_post_id
        && in_array((string) ($durable_receipt['status'] ?? ''), ['pending', 'post_deleted', 'cleanup_failed'], true)
    ) {
        $pending_expired = false;
        if (
            (string) ($durable_receipt['status'] ?? '') === 'pending'
            && (int) ($durable_receipt['pending_expires_at'] ?? 0) <= time()
        ) {
            $pending_post_state = ll_audio_processor_read_post_state($audio_post_id);
            $pending_expired = !empty($pending_post_state['known'])
                && !empty($pending_post_state['exists']);
        }
        if (!$pending_expired) {
            return $durable_receipt;
        }
        delete_option($receipt_key);
    } elseif ($durable_receipt !== false) {
        delete_option($receipt_key);
    }

    $receipt = get_transient($receipt_key);
    if (
        !is_array($receipt)
        || (int) ($receipt['user_id'] ?? 0) !== $user_id
        || (int) ($receipt['post_id'] ?? 0) !== $audio_post_id
        || !in_array((string) ($receipt['status'] ?? ''), ['pending', 'post_deleted', 'cleanup_failed', 'deleted'], true)
        || (int) ($receipt['expires_at'] ?? 0) <= time()
    ) {
        if ($receipt !== false) {
            delete_transient($receipt_key);
        }
        return [];
    }

    return $receipt;
}

/**
 * Store a durable non-autoloaded cleanup journal before deletion while keeping
 * the short authorization/idempotency receipt. Nonterminal journals survive a
 * delayed WP-Cron run; terminal publication removes the durable option.
 */
function ll_audio_processor_store_delete_receipt(
    int $user_id,
    int $audio_post_id,
    int $parent_word_id,
    string $status,
    array $state = []
): bool {
    if ($user_id <= 0 || $audio_post_id <= 0 || !in_array($status, ['pending', 'post_deleted', 'cleanup_failed', 'deleted'], true)) {
        return false;
    }

    $ttl = ll_audio_processor_delete_receipt_ttl();
    $existing = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
    $receipt_token = sanitize_text_field((string) ($state['receipt_token'] ?? ($existing['receipt_token'] ?? '')));
    if ($receipt_token === '') {
        $receipt_token = wp_generate_password(32, false, false);
    }

    $delete_paths = isset($state['delete_paths']) && is_array($state['delete_paths'])
        ? $state['delete_paths']
        : (array) ($existing['delete_paths'] ?? []);
    $delete_paths = array_values(array_unique(array_filter(array_map(static function ($path): string {
        return ll_audio_processor_resolve_safe_delete_path(is_scalar($path) ? (string) $path : '');
    }, $delete_paths))));

    $now = time();
    $receipt = [
        'user_id' => $user_id,
        'post_id' => $audio_post_id,
        'parent_word_id' => max(0, $parent_word_id),
        'status' => $status,
        'receipt_token' => $receipt_token,
        'delete_paths' => $delete_paths,
        'parent_cleanup_pending' => !empty($state['parent_cleanup_pending']),
        'cleanup_attempt' => max(0, (int) ($state['cleanup_attempt'] ?? ($existing['cleanup_attempt'] ?? 0))),
        'automatic_retry_exhausted' => !empty($state['automatic_retry_exhausted']),
        'updated_at' => $now,
        'expires_at' => $now + $ttl,
        'pending_expires_at' => $now + ll_audio_processor_delete_pending_journal_ttl(),
    ];
    $wordset_id = (int) ($state['wordset_id'] ?? ($existing['wordset_id'] ?? 0));
    if ($wordset_id > 0) {
        $receipt['wordset_id'] = $wordset_id;
    }
    $receipt_key = ll_audio_processor_delete_receipt_key($user_id, $audio_post_id);

    if ($status !== 'deleted') {
        update_option($receipt_key, $receipt, false);
        $stored_journal = get_option($receipt_key, false);
        if (!is_array($stored_journal) || $stored_journal !== $receipt) {
            return false;
        }
        set_transient($receipt_key, $receipt, $ttl);
        return true;
    }

    set_transient($receipt_key, $receipt, $ttl);
    $stored_receipt = get_transient($receipt_key);
    if (!is_array($stored_receipt) || $stored_receipt !== $receipt) {
        return false;
    }
    delete_option($receipt_key);
    return get_option($receipt_key, false) === false;
}

function ll_audio_processor_delete_lock_value(int $audio_post_id): string {
    global $wpdb;

    if ($audio_post_id <= 0 || !($wpdb instanceof wpdb)) {
        return '';
    }

    $lock_key = ll_audio_processor_delete_lock_key($audio_post_id);
    $value = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
        $lock_key
    ));
    return is_string($value) ? $value : '';
}

function ll_audio_processor_delete_lock_is_active(int $audio_post_id): bool {
    $value = ll_audio_processor_delete_lock_value($audio_post_id);
    if ($value === '') {
        return false;
    }
    $parts = explode('|', $value, 2);
    $expires_at = (int) ($parts[0] ?? 0);
    if ($expires_at <= 0) {
        $timeout_key = ll_audio_processor_delete_lock_timeout_key($audio_post_id);
        $expires_at = (int) get_option($timeout_key, 0);
    }
    return $expires_at > time();
}

/**
 * Acquire an atomic option-backed per-post lease. Receipts remain user-scoped,
 * while the destructive work itself is serialized across every authorized
 * user who could act on the same recording.
 *
 * @return array<string,mixed> Lease payload required for exact-token release.
 */
function ll_audio_processor_acquire_delete_lock(int $audio_post_id, int $now = 0): array {
    if ($audio_post_id <= 0) {
        return [
            'acquired' => false,
            'retry_after' => 1,
        ];
    }

    return ll_tools_public_ajax_acquire_client_lease(
        ll_audio_processor_delete_lease_prefix(),
        (string) $audio_post_id,
        1,
        ll_audio_processor_delete_lock_seconds(),
        $now
    );
}

function ll_audio_processor_release_delete_lock(array $lease): void {
    ll_tools_public_ajax_release_client_lease($lease);
}

/**
 * Give an authorized concurrent retry a bounded chance to observe the first
 * request's receipt without launching duplicate destructive work.
 *
 * @return array<string,mixed>
 */
function ll_audio_processor_wait_for_delete_receipt(int $user_id, int $audio_post_id): array {
    $wait_milliseconds = (int) apply_filters('ll_audio_processor_delete_receipt_wait_milliseconds', 1250);
    $wait_milliseconds = max(0, min(3000, $wait_milliseconds));
    $deadline = microtime(true) + ($wait_milliseconds / 1000);

    do {
        $receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
        if ((string) ($receipt['status'] ?? '') === 'deleted') {
            return $receipt;
        }
        if (!ll_audio_processor_delete_lock_is_active($audio_post_id)) {
            return $receipt;
        }
        if (microtime(true) >= $deadline) {
            return $receipt;
        }
        usleep(50000);
    } while (true);
}

/**
 * @param array<string,mixed> $receipt
 */
function ll_audio_processor_send_delete_success(bool $already_deleted, array $receipt = []): void {
    wp_send_json_success([
        'message' => __('Audio recording deleted', 'll-tools-text-domain'),
        'already_deleted' => $already_deleted,
        'receipt_status' => (string) ($receipt['status'] ?? 'deleted'),
    ]);
}

function ll_audio_processor_cleanup_deleted_recording_parent(int $parent_word_id): bool {
    global $wpdb;

    if ($parent_word_id <= 0) {
        return true;
    }

    $wpdb->last_error = '';
    $remaining_id = $wpdb->get_var($wpdb->prepare(
        "SELECT ID
         FROM {$wpdb->posts}
         WHERE post_parent = %d
           AND post_type = 'word_audio'
           AND post_status = 'publish'
         LIMIT 1 /* ll_audio_processor_parent_recording_state */",
        $parent_word_id
    ));
    if ((string) $wpdb->last_error !== '') {
        return false;
    }
    if ($remaining_id !== null) {
        return true;
    }

    $parent_state = ll_audio_processor_read_post_state($parent_word_id);
    if (empty($parent_state['known'])) {
        return false;
    }
    if (!empty($parent_state['exists']) && (string) ($parent_state['post_status'] ?? '') === 'publish') {
        $updated = wp_update_post([
            'ID'          => $parent_word_id,
            'post_status' => 'draft',
        ], true);
        if (is_wp_error($updated) || (int) $updated !== $parent_word_id) {
            return false;
        }

        clean_post_cache($parent_word_id);
        $parent_state = ll_audio_processor_read_post_state($parent_word_id);
        if (
            empty($parent_state['known'])
            || empty($parent_state['exists'])
            || (string) ($parent_state['post_status'] ?? '') !== 'draft'
        ) {
            return false;
        }
    }

    // Remove legacy meta to prevent stale fallbacks elsewhere.
    $legacy_meta_state = ll_audio_processor_read_post_meta_state($parent_word_id, 'word_audio_file');
    if (empty($legacy_meta_state['known'])) {
        return false;
    }
    if (!empty($legacy_meta_state['exists'])) {
        delete_post_meta($parent_word_id, 'word_audio_file');
        $legacy_meta_state = ll_audio_processor_read_post_meta_state($parent_word_id, 'word_audio_file');
        if (empty($legacy_meta_state['known']) || !empty($legacy_meta_state['exists'])) {
            return false;
        }
    }

    return true;
}

function ll_audio_processor_delete_cleanup_max_attempts(): int {
    return max(0, min(5, (int) apply_filters('ll_audio_processor_delete_cleanup_max_attempts', 3)));
}

function ll_audio_processor_schedule_delete_cleanup_attempt(array $receipt, int $attempt): bool {
    $user_id = max(0, (int) ($receipt['user_id'] ?? 0));
    $audio_post_id = max(0, (int) ($receipt['post_id'] ?? 0));
    $receipt_token = sanitize_text_field((string) ($receipt['receipt_token'] ?? ''));
    if (
        $user_id <= 0
        || $audio_post_id <= 0
        || $receipt_token === ''
        || $attempt <= 0
        || $attempt > ll_audio_processor_delete_cleanup_max_attempts()
    ) {
        return false;
    }

    $delay = (int) apply_filters(
        'll_audio_processor_delete_cleanup_retry_delay',
        min(5 * MINUTE_IN_SECONDS, 30 * (2 ** ($attempt - 1))),
        $attempt,
        $receipt
    );
    $delay = max(5, min(15 * MINUTE_IN_SECONDS, $delay));
    $args = [$user_id, $audio_post_id, $receipt_token, $attempt];
    if (wp_next_scheduled('ll_audio_processor_retry_delete_cleanup', $args)) {
        return true;
    }

    return (bool) wp_schedule_single_event(time() + $delay, 'll_audio_processor_retry_delete_cleanup', $args);
}

function ll_audio_processor_schedule_delete_cleanup_retry(array $receipt): bool {
    return ll_audio_processor_schedule_delete_cleanup_attempt(
        $receipt,
        max(0, (int) ($receipt['cleanup_attempt'] ?? 0)) + 1
    );
}

/**
 * Retain the exact cleanup state after automatic retry transport is exhausted.
 *
 * @return array<string,mixed>
 */
function ll_audio_processor_retain_failed_delete_cleanup(array $receipt, string $status = 'cleanup_failed'): array {
    $user_id = max(0, (int) ($receipt['user_id'] ?? 0));
    $audio_post_id = max(0, (int) ($receipt['post_id'] ?? 0));
    $parent_word_id = max(0, (int) ($receipt['parent_word_id'] ?? 0));
    $status = $status === 'pending' ? 'pending' : 'cleanup_failed';
    $state = [
        'receipt_token' => (string) ($receipt['receipt_token'] ?? ''),
        'delete_paths' => (array) ($receipt['delete_paths'] ?? []),
        'parent_cleanup_pending' => !empty($receipt['parent_cleanup_pending']),
        'cleanup_attempt' => max(0, (int) ($receipt['cleanup_attempt'] ?? 0)),
        'automatic_retry_exhausted' => true,
    ];

    if ($user_id > 0 && $audio_post_id > 0) {
        ll_audio_processor_store_delete_receipt(
            $user_id,
            $audio_post_id,
            $parent_word_id,
            $status,
            $state
        );
        $stored_receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
        if ($stored_receipt !== [] && (string) ($stored_receipt['status'] ?? '') === $status) {
            return $stored_receipt;
        }
    }

    return array_merge($receipt, $state, ['status' => $status]);
}

/**
 * Finish filesystem and parent cleanup using the durable pre-delete receipt.
 *
 * @return array{success:bool,already_deleted:bool,receipt:array<string,mixed>,message?:string,status_code?:int}
 */
function ll_audio_processor_finalize_delete_cleanup(array $receipt): array {
    $user_id = max(0, (int) ($receipt['user_id'] ?? 0));
    $audio_post_id = max(0, (int) ($receipt['post_id'] ?? 0));
    $parent_word_id = max(0, (int) ($receipt['parent_word_id'] ?? 0));

    $post_state = ll_audio_processor_read_post_state($audio_post_id);
    if (empty($post_state['known']) || !empty($post_state['exists'])) {
        $status = in_array((string) ($receipt['status'] ?? ''), ['pending', 'post_deleted', 'cleanup_failed'], true)
            ? (string) $receipt['status']
            : 'pending';
        $state = [
            'receipt_token' => (string) ($receipt['receipt_token'] ?? ''),
            'delete_paths' => (array) ($receipt['delete_paths'] ?? []),
            'parent_cleanup_pending' => !empty($receipt['parent_cleanup_pending']),
            'cleanup_attempt' => max(0, (int) ($receipt['cleanup_attempt'] ?? 0)),
        ];
        ll_audio_processor_store_delete_receipt(
            $user_id,
            $audio_post_id,
            $parent_word_id,
            $status,
            $state
        );
        $retry_receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
        if ($retry_receipt === []) {
            $retry_receipt = array_merge($receipt, $state, ['status' => $status]);
        }
        if (!ll_audio_processor_schedule_delete_cleanup_retry($retry_receipt)) {
            $retry_receipt = ll_audio_processor_retain_failed_delete_cleanup(
                $retry_receipt,
                $status === 'pending' ? 'pending' : 'cleanup_failed'
            );
        }

        return [
            'success' => false,
            'already_deleted' => false,
            'receipt' => $retry_receipt,
            'message' => __('Could not prepare this deletion safely. Please retry.', 'll-tools-text-domain'),
            'status_code' => 503,
        ];
    }

    $remaining_paths = [];

    foreach ((array) ($receipt['delete_paths'] ?? []) as $delete_path) {
        $delete_path = ll_audio_processor_resolve_safe_delete_path(is_scalar($delete_path) ? (string) $delete_path : '');
        if ($delete_path === '' || !file_exists($delete_path)) {
            continue;
        }

        $filtered_result = apply_filters('ll_audio_processor_delete_file_result', null, $delete_path, $receipt);
        $deleted = is_bool($filtered_result) ? $filtered_result : @unlink($delete_path);
        if (!$deleted && file_exists($delete_path)) {
            $remaining_paths[] = $delete_path;
        }
    }

    $parent_cleanup_complete = ll_audio_processor_cleanup_deleted_recording_parent($parent_word_id);
    $status = ($remaining_paths === [] && $parent_cleanup_complete) ? 'deleted' : 'post_deleted';
    $state = [
        'receipt_token' => (string) ($receipt['receipt_token'] ?? ''),
        'delete_paths' => $remaining_paths,
        'parent_cleanup_pending' => !$parent_cleanup_complete,
        'cleanup_attempt' => max(0, (int) ($receipt['cleanup_attempt'] ?? 0)),
    ];
    $stored = ll_audio_processor_store_delete_receipt(
        $user_id,
        $audio_post_id,
        $parent_word_id,
        $status,
        $state
    );
    $stored_receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);

    if ($status !== 'deleted' || !$stored) {
        $retry_receipt = $stored_receipt !== [] ? $stored_receipt : array_merge($receipt, $state, ['status' => 'post_deleted']);
        if (!ll_audio_processor_schedule_delete_cleanup_retry($retry_receipt)) {
            $retry_receipt = ll_audio_processor_retain_failed_delete_cleanup($retry_receipt);
        }
        return [
            'success' => false,
            'already_deleted' => true,
            'receipt' => $retry_receipt,
            'message' => __('The recording was deleted, but cleanup is still pending. Please retry.', 'll-tools-text-domain'),
            'status_code' => 503,
        ];
    }

    return [
        'success' => true,
        'already_deleted' => true,
        'receipt' => $stored_receipt,
    ];
}

function ll_audio_processor_retry_delete_cleanup(int $user_id, int $audio_post_id, string $receipt_token, int $attempt): void {
    if (
        $user_id <= 0
        || $audio_post_id <= 0
        || $receipt_token === ''
        || $attempt <= 0
        || $attempt > ll_audio_processor_delete_cleanup_max_attempts()
    ) {
        return;
    }

    $lease = ll_audio_processor_acquire_delete_lock($audio_post_id);
    if (empty($lease['acquired'])) {
        // The current owner is responsible for advancing the durable
        // generation. Requeue this same generation after its bounded lease
        // rather than consuming an attempt without owning the state machine.
        $contended_receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
        if (
            $contended_receipt !== []
            && in_array((string) ($contended_receipt['status'] ?? ''), ['pending', 'post_deleted'], true)
            && hash_equals((string) ($contended_receipt['receipt_token'] ?? ''), $receipt_token)
            && $attempt === max(0, (int) ($contended_receipt['cleanup_attempt'] ?? 0)) + 1
        ) {
            ll_audio_processor_schedule_delete_cleanup_attempt($contended_receipt, $attempt);
        }
        return;
    }

    try {
        // Claim exactly the next generation while holding the per-recording
        // lease. Duplicate or stale cron deliveries must never move the
        // durable attempt counter backwards or re-arm an exhausted journal.
        $receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
        if (
            $receipt === []
            || !in_array((string) ($receipt['status'] ?? ''), ['pending', 'post_deleted'], true)
            || !hash_equals((string) ($receipt['receipt_token'] ?? ''), $receipt_token)
            || $attempt !== max(0, (int) ($receipt['cleanup_attempt'] ?? 0)) + 1
        ) {
            return;
        }

        $claimed_status = (string) $receipt['status'];
        if (!ll_audio_processor_store_delete_receipt(
            $user_id,
            $audio_post_id,
            max(0, (int) ($receipt['parent_word_id'] ?? 0)),
            $claimed_status,
            [
                'receipt_token' => $receipt_token,
                'delete_paths' => (array) ($receipt['delete_paths'] ?? []),
                'parent_cleanup_pending' => !empty($receipt['parent_cleanup_pending']),
                'cleanup_attempt' => $attempt,
            ]
        )) {
            ll_audio_processor_schedule_delete_cleanup_attempt($receipt, $attempt);
            return;
        }
        $receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
        if (
            $receipt === []
            || (string) ($receipt['status'] ?? '') !== $claimed_status
            || !hash_equals((string) ($receipt['receipt_token'] ?? ''), $receipt_token)
            || (int) ($receipt['cleanup_attempt'] ?? 0) !== $attempt
        ) {
            return;
        }

        $post_state = ll_audio_processor_read_post_state($audio_post_id);
        if (empty($post_state['known']) || !empty($post_state['exists'])) {
            // A prearmed event can legitimately run while the originating
            // request still has a live post. Consume only this claimed
            // generation and reschedule the next bounded generation; never
            // unlink unless a successful query confirms absence.
            if (!ll_audio_processor_schedule_delete_cleanup_retry($receipt)) {
                ll_audio_processor_retain_failed_delete_cleanup(
                    $receipt,
                    $claimed_status === 'pending' ? 'pending' : 'cleanup_failed'
                );
            }
            return;
        }

        ll_audio_processor_finalize_delete_cleanup($receipt);
    } finally {
        ll_audio_processor_release_delete_lock($lease);
    }
}
add_action('ll_audio_processor_retry_delete_cleanup', 'll_audio_processor_retry_delete_cleanup', 10, 4);

/**
 * Complete one authorized deletion while its per-post lease is held.
 * This helper returns instead of sending JSON so the caller can always release
 * the lease before WordPress terminates the request.
 *
 * @return array{success:bool,already_deleted?:bool,receipt?:array<string,mixed>,message?:string,status_code?:int}
 */
function ll_audio_processor_delete_receipt_matches_wordset(array $receipt, int $wordset_id): bool {
    return $wordset_id === 0 || (int) ($receipt['wordset_id'] ?? 0) === $wordset_id;
}

function ll_audio_processor_delete_recording_under_lease(int $user_id, int $audio_post_id, int $wordset_id = 0): array {
    $receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
    if (!empty($receipt) && !ll_audio_processor_delete_receipt_matches_wordset($receipt, $wordset_id)) {
        return [
            'success' => false,
            'message' => __('Permission denied', 'll-tools-text-domain'),
            'status_code' => 403,
        ];
    }
    if ((string) ($receipt['status'] ?? '') === 'deleted') {
        return [
            'success' => true,
            'already_deleted' => true,
            'receipt' => $receipt,
        ];
    }

    $post_state = ll_audio_processor_read_post_state($audio_post_id);
    if (empty($post_state['known'])) {
        return [
            'success' => false,
            'message' => __('Could not prepare this deletion safely. Please retry.', 'll-tools-text-domain'),
            'status_code' => 503,
        ];
    }
    if (empty($post_state['exists'])) {
        if (in_array((string) ($receipt['status'] ?? ''), ['pending', 'post_deleted', 'cleanup_failed'], true)) {
            return ll_audio_processor_finalize_delete_cleanup($receipt);
        }
        return [
            'success' => false,
            'message' => __('Invalid audio post', 'll-tools-text-domain'),
        ];
    }
    if ((string) ($post_state['post_type'] ?? '') !== 'word_audio') {
        return [
            'success' => false,
            'message' => __('Invalid audio post', 'll-tools-text-domain'),
        ];
    }

    $audio_post = get_post($audio_post_id);
    if (!($audio_post instanceof WP_Post) || $audio_post->post_type !== 'word_audio') {
        return [
            'success' => false,
            'message' => __('Could not prepare this deletion safely. Please retry.', 'll-tools-text-domain'),
            'status_code' => 503,
        ];
    }
    if (!current_user_can('delete_post', $audio_post_id)) {
        return [
            'success' => false,
            'message' => __('Insufficient permissions to delete this recording.', 'll-tools-text-domain'),
        ];
    }

    // Resolve parent word before deletion.
    $parent_word_id = (int) $audio_post->post_parent;
    if (!ll_audio_processor_parent_matches_wordset($parent_word_id, $wordset_id)) {
        return [
            'success' => false,
            'message' => __('Permission denied', 'll-tools-text-domain'),
            'status_code' => 403,
        ];
    }
    // Resolve the files while post meta is still available, but do not unlink
    // until WordPress has committed the post deletion. A pre_delete_post veto
    // or database failure must leave the still-live recording usable.
    $delete_paths = [];
    $audio_file_path = get_post_meta($audio_post_id, 'audio_file_path', true);
    if ($audio_file_path) {
        $full_path = ll_audio_processor_resolve_safe_delete_path($audio_file_path);
        if ($full_path !== '') {
            $delete_paths[] = $full_path;
        }
    }
    if (function_exists('ll_tools_get_audio_original_file_path')) {
        $original_audio_file_path = ll_tools_get_audio_original_file_path((int) $audio_post_id);
        if ($original_audio_file_path !== '' && $original_audio_file_path !== $audio_file_path) {
            $original_full_path = ll_audio_processor_resolve_safe_delete_path($original_audio_file_path);
            if ($original_full_path !== '') {
                $delete_paths[] = $original_full_path;
            }
        }
    }
    $delete_paths = array_values(array_unique($delete_paths));

    if (!ll_audio_processor_store_delete_receipt($user_id, $audio_post_id, $parent_word_id, 'pending', [
        'delete_paths' => $delete_paths,
        'parent_cleanup_pending' => true,
        'cleanup_attempt' => 0,
        'wordset_id' => $wordset_id,
    ])) {
        return [
            'success' => false,
            'message' => __('Could not prepare this deletion safely. Please retry.', 'll-tools-text-domain'),
        ];
    }
    $receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
    if (!ll_audio_processor_schedule_delete_cleanup_retry($receipt)) {
        return [
            'success' => false,
            'message' => __('Could not prepare this deletion safely. Please retry.', 'll-tools-text-domain'),
            'status_code' => 503,
        ];
    }

    $deleted = wp_delete_post($audio_post_id, true);
    if (!$deleted) {
        return [
            'success' => false,
            'message' => __('Failed to delete audio recording', 'll-tools-text-domain'),
        ];
    }

    $result = ll_audio_processor_finalize_delete_cleanup($receipt);
    if (!empty($result['success'])) {
        $result['already_deleted'] = false;
    }
    return $result;
}

function ll_delete_audio_recording_handler() {
    $wordset_id = ll_audio_processor_verify_ajax_request();

    if (!current_user_can('view_ll_tools')) {
        wp_send_json_error(__('Permission denied', 'll-tools-text-domain'));
    }

    $audio_post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;

    if (!$audio_post_id) {
        wp_send_json_error(__('Invalid post ID', 'll-tools-text-domain'));
    }

    $user_id = (int) get_current_user_id();
    $receipt = ll_audio_processor_get_delete_receipt($user_id, $audio_post_id);
    if (!empty($receipt) && !ll_audio_processor_delete_receipt_matches_wordset($receipt, $wordset_id)) {
        wp_send_json_error(__('Permission denied', 'll-tools-text-domain'), 403);
    }
    // A deleted receipt is written only after this same user passed the exact
    // delete_post check. It is the scoped authorization proof for a retry once
    // the post no longer exists and WordPress cannot map that capability.
    if ((string) ($receipt['status'] ?? '') === 'deleted') {
        ll_audio_processor_send_delete_success(true, $receipt);
    }

    $audio_post = get_post($audio_post_id);
    if (!$audio_post && !empty($receipt)) {
        $receipt = ll_audio_processor_wait_for_delete_receipt($user_id, $audio_post_id);
        if ((string) ($receipt['status'] ?? '') === 'deleted'
            && ll_audio_processor_delete_receipt_matches_wordset($receipt, $wordset_id)
        ) {
            ll_audio_processor_send_delete_success(true, $receipt);
        }
        if (ll_audio_processor_delete_lock_is_active($audio_post_id)) {
            wp_send_json_error(__('Deletion is already in progress. Please retry shortly.', 'll-tools-text-domain'), 409);
        }

        $recovery_lease = ll_audio_processor_acquire_delete_lock($audio_post_id);
        if (empty($recovery_lease['acquired'])) {
            wp_send_json_error(__('Deletion is already in progress. Please retry shortly.', 'll-tools-text-domain'), 409);
        }
        try {
            $recovery_result = ll_audio_processor_delete_recording_under_lease($user_id, $audio_post_id, $wordset_id);
        } finally {
            ll_audio_processor_release_delete_lock($recovery_lease);
        }
        if (!empty($recovery_result['success'])) {
            ll_audio_processor_send_delete_success(
                true,
                isset($recovery_result['receipt']) && is_array($recovery_result['receipt'])
                    ? $recovery_result['receipt']
                    : []
            );
        }
        wp_send_json_error(
            (string) ($recovery_result['message'] ?? __('The recording was deleted, but cleanup is still pending. Please retry.', 'll-tools-text-domain')),
            isset($recovery_result['status_code']) ? (int) $recovery_result['status_code'] : 503
        );
    }
    if (!$audio_post || $audio_post->post_type !== 'word_audio') {
        wp_send_json_error(__('Invalid audio post', 'll-tools-text-domain'));
    }
    if (!current_user_can('delete_post', $audio_post_id)) {
        wp_send_json_error(__('Insufficient permissions to delete this recording.', 'll-tools-text-domain'));
    }
    if (!ll_audio_processor_parent_matches_wordset((int) $audio_post->post_parent, $wordset_id)) {
        wp_send_json_error(__('Permission denied', 'll-tools-text-domain'), 403);
    }

    $lease = ll_audio_processor_acquire_delete_lock($audio_post_id);
    if (empty($lease['acquired'])) {
        $receipt = ll_audio_processor_wait_for_delete_receipt($user_id, $audio_post_id);
        if ((string) ($receipt['status'] ?? '') === 'deleted'
            && ll_audio_processor_delete_receipt_matches_wordset($receipt, $wordset_id)
        ) {
            ll_audio_processor_send_delete_success(true, $receipt);
        }
        wp_send_json_error(__('Deletion is already in progress. Please retry shortly.', 'll-tools-text-domain'), 409);
    }

    try {
        $result = ll_audio_processor_delete_recording_under_lease($user_id, $audio_post_id, $wordset_id);
    } finally {
        ll_audio_processor_release_delete_lock($lease);
    }

    if (!empty($result['success'])) {
        ll_audio_processor_send_delete_success(
            !empty($result['already_deleted']),
            isset($result['receipt']) && is_array($result['receipt']) ? $result['receipt'] : []
        );
    }

    wp_send_json_error(
        (string) ($result['message'] ?? __('Failed to delete audio recording', 'll-tools-text-domain')),
        isset($result['status_code']) ? (int) $result['status_code'] : null
    );
}

/**
 * Get count of audio recordings waiting for processing.
 */
function ll_tools_get_audio_processing_queue_count(): int {
    $args = [
        'post_type' => 'word_audio',
        'post_status' => ['publish', 'draft'],
        'posts_per_page' => 1,
        'meta_query' => [
            [
                'key' => '_ll_needs_audio_processing',
                'value' => '1',
                'compare' => '='
            ]
        ],
        'fields' => 'ids'
    ];

    $query = new WP_Query($args);
    $unprocessed_count = (int) $query->found_posts;
    wp_reset_postdata();

    return max(0, $unprocessed_count);
}

/**
 * Build LL Tools maintenance task list for the global admin notice.
 *
 * @return array<int,array{key:string,url:string,screen_id:string,title:string,message:string,screen_query_args?:array<string,string>}>
 */
function ll_tools_get_admin_maintenance_tasks(): array {
    $tasks = [];
    $ipa_notice_counts = function_exists('ll_tools_ipa_keyboard_get_admin_notice_recording_counts_by_wordset')
        ? ll_tools_ipa_keyboard_get_admin_notice_recording_counts_by_wordset()
        : null;

    $audio_count = ll_tools_get_audio_processing_queue_count();
    if ($audio_count > 0) {
        $tasks[] = [
            'key' => 'audio_processing',
            'url' => admin_url('tools.php?page=ll-audio-processor'),
            'screen_id' => 'tools_page_ll-audio-processor',
            'title' => __('Audio Processor', 'll-tools-text-domain'),
            'message' => sprintf(
                /* translators: %d: number of audio recordings */
                _n(
                    '%d audio recording needs processing',
                    '%d audio recordings need processing',
                    $audio_count,
                    'll-tools-text-domain'
                ),
                $audio_count
            ),
        ];
    }

    if (
        current_user_can('manage_options')
        && function_exists('ll_tools_get_aspect_normalization_needs_lookup')
        && function_exists('ll_tools_get_aspect_normalizer_admin_url')
    ) {
        $aspect_needs_lookup = ll_tools_get_aspect_normalization_needs_lookup();
        $aspect_category_count = count($aspect_needs_lookup);
        if ($aspect_category_count > 0) {
            $tasks[] = [
                'key' => 'image_aspect_normalization',
                'url' => ll_tools_get_aspect_normalizer_admin_url(),
                'screen_id' => 'tools_page_' . ll_tools_get_aspect_normalizer_page_slug(),
                'title' => __('Image Aspect Normalizer', 'll-tools-text-domain'),
                'message' => sprintf(
                    /* translators: %d: number of categories */
                    _n(
                        'Images need aspect ratio normalization in %d category',
                        'Images need aspect ratio normalization in %d categories',
                        $aspect_category_count,
                        'll-tools-text-domain'
                    ),
                    $aspect_category_count
                ),
            ];
        }
    }

    if (function_exists('ll_tools_get_webp_optimizer_summary_snapshot') && function_exists('ll_tools_get_webp_optimizer_admin_url')) {
        $webp_snapshot = ll_tools_get_webp_optimizer_summary_snapshot();
        $webp_pending = ($webp_snapshot['status'] ?? '') === 'pending';
        $webp_queued_count = (int) ($webp_snapshot['count'] ?? 0);
        if ($webp_pending || $webp_queued_count > 0) {
            $tasks[] = [
                'key' => 'image_webp_optimization',
                'url' => ll_tools_get_webp_optimizer_admin_url(),
                'screen_id' => 'tools_page_' . ll_tools_get_webp_optimizer_page_slug(),
                'title' => __('WebP Image Optimizer', 'll-tools-text-domain'),
                'message' => $webp_pending
                    ? __('Preparing the count of images needing WebP optimization.', 'll-tools-text-domain')
                    : sprintf(
                    /* translators: %d: number of word images */
                    _n(
                        '%d image needs WebP optimization',
                        '%d images need WebP optimization',
                        $webp_queued_count,
                        'll-tools-text-domain'
                    ),
                    $webp_queued_count
                ),
            ];
        }
    }

    if (
        function_exists('ll_tools_get_admin_quiz_count_snapshot')
        && function_exists('ll_tools_get_words_without_quizzable_categories_admin_url')
        && function_exists('ll_tools_get_words_no_quizzable_category_filter_value')
    ) {
        $quiz_count = ll_tools_get_admin_quiz_count_snapshot();
        $missing_quizzable_category_count = $quiz_count['count'];
        if ($quiz_count['status'] === 'pending' || $missing_quizzable_category_count > 0) {
            $tasks[] = [
                'key' => 'words_without_quizzable_category',
                'url' => ll_tools_get_words_without_quizzable_categories_admin_url(),
                'screen_id' => 'edit-words',
                'screen_query_args' => [
                    'll_quiz_category_status' => ll_tools_get_words_no_quizzable_category_filter_value(),
                ],
                'title' => __('Words', 'll-tools-text-domain'),
                'message' => $quiz_count['status'] === 'pending'
                    ? __('Preparing the count of words outside quizzable categories.', 'll-tools-text-domain')
                    : sprintf(
                    /* translators: %d: number of words */
                    _n(
                        '%d word is not in any quizzable category',
                        '%d words are not in any quizzable category',
                        $missing_quizzable_category_count,
                        'll-tools-text-domain'
                    ),
                    $missing_quizzable_category_count
                ),
            ];
        }
    }

    if (function_exists('ll_tools_ipa_keyboard_get_flagged_validation_recording_counts_by_wordset')) {
        $flagged_by_wordset = is_array($ipa_notice_counts)
            ? (array) ($ipa_notice_counts['validation'] ?? [])
            : ll_tools_ipa_keyboard_get_flagged_validation_recording_counts_by_wordset();
        foreach ($flagged_by_wordset as $wordset_entry) {
            $wordset_id = (int) ($wordset_entry['wordset_id'] ?? 0);
            $wordset_name = (string) ($wordset_entry['wordset_name'] ?? '');
            $flagged_transcription_count = (int) ($wordset_entry['count'] ?? 0);
            if ($wordset_id <= 0 || $wordset_name === '' || $flagged_transcription_count <= 0) {
                continue;
            }

            $tasks[] = [
                'key' => 'transcription_validation_' . $wordset_id,
                'url' => add_query_arg([
                    'page' => 'll-ipa-keyboard',
                    'tab' => 'search',
                    'issues' => '1',
                    'wordset_id' => $wordset_id,
                ], admin_url('tools.php')),
                'screen_id' => 'tools_page_ll-ipa-keyboard',
                'screen_query_args' => [
                    'tab' => 'search',
                    'issues' => '1',
                    'wordset_id' => (string) $wordset_id,
                ],
                'title' => sprintf(
                    /* translators: %s: wordset name */
                    __('Transcription Manager: %s', 'll-tools-text-domain'),
                    $wordset_name
                ),
                'message' => sprintf(
                    /* translators: 1: number of recordings, 2: wordset name */
                    _n(
                        '%1$d recording in %2$s has possible transcription issues',
                        '%1$d recordings in %2$s have possible transcription issues',
                        $flagged_transcription_count,
                        'll-tools-text-domain'
                    ),
                    $flagged_transcription_count,
                    $wordset_name
                ),
            ];
        }
    }

    if (function_exists('ll_tools_ipa_keyboard_get_auto_review_recording_counts_by_wordset')) {
        $review_counts_by_wordset = is_array($ipa_notice_counts)
            ? (array) ($ipa_notice_counts['auto_review'] ?? [])
            : ll_tools_ipa_keyboard_get_auto_review_recording_counts_by_wordset();
        foreach ($review_counts_by_wordset as $wordset_entry) {
            $wordset_id = (int) ($wordset_entry['wordset_id'] ?? 0);
            $wordset_name = (string) ($wordset_entry['wordset_name'] ?? '');
            $review_count = (int) ($wordset_entry['count'] ?? 0);
            if ($wordset_id <= 0 || $wordset_name === '' || $review_count <= 0) {
                continue;
            }

            $tasks[] = [
                'key' => 'transcription_review_' . $wordset_id,
                'url' => add_query_arg([
                    'page' => 'll-ipa-keyboard',
                    'tab' => 'search',
                    'review' => '1',
                    'wordset_id' => $wordset_id,
                ], admin_url('tools.php')),
                'screen_id' => 'tools_page_ll-ipa-keyboard',
                'screen_query_args' => [
                    'tab' => 'search',
                    'review' => '1',
                    'wordset_id' => (string) $wordset_id,
                ],
                'title' => sprintf(
                    /* translators: %s: wordset name */
                    __('Transcription Manager: %s', 'll-tools-text-domain'),
                    $wordset_name
                ),
                'message' => sprintf(
                    /* translators: 1: number of recordings, 2: wordset name */
                    _n(
                        '%1$d recording in %2$s has auto-generated transcription data that needs review',
                        '%1$d recordings in %2$s have auto-generated transcription data that needs review',
                        $review_count,
                        'll-tools-text-domain'
                    ),
                    $review_count,
                    $wordset_name
                ),
            ];
        }
    }

    return (array) apply_filters('ll_tools_admin_maintenance_tasks', $tasks);
}

/**
 * Determine whether the current admin screen already matches a maintenance task destination.
 *
 * @param array<string,mixed> $task
 * @param WP_Screen|null $screen
 */
function ll_tools_is_current_admin_task_screen(array $task, $screen = null): bool {
    if (!($screen instanceof WP_Screen) && function_exists('get_current_screen')) {
        $screen = get_current_screen();
    }
    if (!($screen instanceof WP_Screen)) {
        return false;
    }

    $task_screen_id = isset($task['screen_id']) ? (string) $task['screen_id'] : '';
    if ($task_screen_id === '' || $task_screen_id !== (string) $screen->id) {
        return false;
    }

    $required_query_args = isset($task['screen_query_args']) && is_array($task['screen_query_args'])
        ? $task['screen_query_args']
        : [];

    foreach ($required_query_args as $key => $value) {
        $actual = isset($_GET[$key]) ? sanitize_text_field(wp_unslash((string) $_GET[$key])) : '';
        if ($actual !== (string) $value) {
            return false;
        }
    }

    return true;
}

/**
 * Show admin notice if LL Tools maintenance tasks need attention.
 */
add_action('admin_notices', 'll_audio_processor_admin_notice');

function ll_audio_processor_admin_notice() {
    if (!current_user_can('view_ll_tools')) {
        return;
    }

    $tasks = ll_tools_get_admin_maintenance_tasks();
    if (empty($tasks)) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (count($tasks) === 1 && ll_tools_is_current_admin_task_screen($tasks[0], $screen)) {
        return;
    }

    echo '<div class="notice notice-warning is-dismissible">';
    echo '<p><strong>' . esc_html__('LL Tools Admin Tasks', 'll-tools-text-domain') . ':</strong> ';
    echo esc_html__('The following maintenance tasks need attention.', 'll-tools-text-domain');
    echo '</p>';

    if (count($tasks) > 1) {
        echo '<ul>';
        foreach ($tasks as $task) {
            echo '<li>';
            echo '<a href="' . esc_url((string) $task['url']) . '">' . esc_html((string) $task['title']) . '</a>: ';
            echo esc_html((string) $task['message']);
            echo '</li>';
        }
        echo '</ul>';
    } else {
        $task = $tasks[0];
        echo '<p>';
        echo '<a href="' . esc_url((string) $task['url']) . '">' . esc_html((string) $task['title']) . '</a>: ';
        echo esc_html((string) $task['message']);
        echo '</p>';
    }

    echo '</div>';
}
