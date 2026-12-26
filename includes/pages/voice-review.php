<?php
if (!defined('WPINC')) { die; }

/** The dialog is created only on launch. No recorder content is embedded in the page. */
function ll_voice_review_enqueue(array $wordsets): void {
    if (!$wordsets || wp_script_is('ll-voice-review', 'enqueued')) {
        return;
    }
    ll_enqueue_asset_by_timestamp('css/voice-review.css', 'll-voice-review');
    ll_enqueue_asset_by_timestamp('js/voice-review.js', 'll-voice-review', [], true);
    wp_localize_script('ll-voice-review', 'llVoiceReview', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('ll_voice_review'),
        'locale' => get_locale(),
        'wordsets' => array_values($wordsets),
        'strings' => [
            'heading' => __('Review my recordings', 'll-tools-text-domain'),
            'close' => __('Close', 'll-tools-text-domain'),
            'wordset' => __('Word set', 'll-tools-text-domain'),
            'mode' => __('Show words', 'll-tools-text-domain'),
            'pending' => __('To review', 'll-tools-text-domain'),
            'all' => __('All words', 'll-tools-text-domain'),
            'count' => __('Words approved', 'll-tools-text-domain'),
            'loading' => __('Loading recordings…', 'll-tools-text-domain'),
            'complete' => __('All words reviewed', 'll-tools-text-domain'),
            'empty' => __('No recordings to show.', 'll-tools-text-domain'),
            'end' => __('End of the list', 'll-tools-text-domain'),
            'restart' => __('Review remaining words', 'll-tools-text-domain'),
            'browse' => __('Browse all words', 'll-tools-text-domain'),
            'title' => __('Word', 'll-tools-text-domain'),
            'translation' => __('Translation', 'll-tools-text-domain'),
            'text' => __('Recording text', 'll-tools-text-domain'),
            'recordingTranslation' => __('Recording translation', 'll-tools-text-domain'),
            'note' => __('Follow-up note for the admin', 'll-tools-text-domain'),
            'previous' => __('Previous word', 'll-tools-text-domain'),
            'next' => __('Next word', 'll-tools-text-domain'),
            'approve' => __('Approve', 'll-tools-text-domain'),
            'approved' => __('Approved', 'll-tools-text-domain'),
            'play' => __('Play recording', 'll-tools-text-domain'),
            'stop' => __('Stop', 'll-tools-text-domain'),
            'replay' => __('Play all', 'll-tools-text-domain'),
            'playError' => __('This recording could not be played.', 'll-tools-text-domain'),
            'blocked' => __('Tap Play to hear the recordings.', 'll-tools-text-domain'),
            'saving' => __('Saving…', 'll-tools-text-domain'),
            'saved' => __('Saved', 'll-tools-text-domain'),
            'failed' => __('Request failed. Please try again.', 'll-tools-text-domain'),
            'retry' => __('Retry', 'll-tools-text-domain'),
            'reload' => __('Reload word', 'll-tools-text-domain'),
            'discard' => __('Discard unsaved changes to this word?', 'll-tools-text-domain'),
            'archive' => __('Archive recording', 'll-tools-text-domain'),
            'confirmArchive' => __('Remove this recording? An admin can restore it from the archive.', 'll-tools-text-domain'),
            'cancel' => __('Cancel', 'll-tools-text-domain'),
            'again' => __('Record again', 'll-tools-text-domain'),
            'waiting' => __('Allow microphone access to record.', 'll-tools-text-domain'),
            'recording' => __('Recording…', 'll-tools-text-domain'),
            'micError' => __('Could not record. Check microphone access and try again.', 'll-tools-text-domain'),
            'preview' => __('Play new recording', 'll-tools-text-domain'),
            'confirmReplace' => __('Send this take for processing and archive the original?', 'll-tools-text-domain'),
            'replace' => __('Use recording', 'll-tools-text-domain'),
        ],
    ]);
}
