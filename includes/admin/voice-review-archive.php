<?php
/** Recorder removals are kept outside both the active recording pool and WordPress Trash. */
if (!defined('WPINC')) { die; }

add_action('init', static function (): void {
    register_post_status('ll_archived', ['internal' => true, 'exclude_from_search' => true]);
    register_post_type('ll_voice_archive', [
        'public' => false, 'show_ui' => false, 'rewrite' => false, 'query_var' => false,
        'delete_with_user' => false, 'supports' => false, 'taxonomies' => ['recording_type'],
        'capabilities' => array_fill_keys([
            'read_post', 'edit_post', 'delete_post', 'edit_posts', 'delete_posts',
            'publish_posts', 'create_posts', 'read_private_posts',
        ], 'manage_options'),
        'map_meta_cap' => false,
    ]);
});

function ll_voice_archive_error(): WP_Error {
    return new WP_Error('ll_voice_archive_failed',
        __('The recording could not be moved. Reload and try again.', 'll-tools-text-domain'), ['status' => 409]);
}

/** The caller verifies scope, speaker and revision under the recording and processor locks. */
function ll_voice_review_archive(int $audio_id, int $replacement_id = 0) {
    $audio = $audio_id > 0 ? get_post($audio_id) : null;
    $word = $audio && $audio->post_parent ? get_post($audio->post_parent) : null;
    if (!$audio || $audio->post_type !== 'word_audio' || !$word || $word->post_type !== 'words'
        || !in_array($audio->post_status, ['draft', 'publish', 'pending', 'private', 'future'], true)) {
        return ll_voice_archive_error();
    }

    $state = [
        'status' => $audio->post_status, 'word_published' => $word->post_status === 'publish',
        'by' => get_current_user_id(), 'at' => time(), 'replacement' => $replacement_id,
        'token' => wp_generate_uuid4(),
    ];
    if (!update_post_meta($audio_id, '_ll_voice_archive', $state)) {
        return ll_voice_archive_error();
    }

    // Change type and status in one post write. Some processor and maintenance
    // paths accept any non-trashed word_audio, even with a custom status.
    $result = wp_update_post([
        'ID' => $audio_id, 'post_type' => 'll_voice_archive', 'post_status' => 'll_archived',
    ], true);
    if (is_wp_error($result) || !$result || get_post_type($audio_id) !== 'll_voice_archive') {
        if (get_post_type($audio_id) === 'word_audio') { delete_post_meta($audio_id, '_ll_voice_archive', $state); }
        return ll_voice_archive_error();
    }
    if ($audio->post_status === 'future') {
        wp_clear_scheduled_hook('publish_future_post', [$audio_id]);
    }
    // The normal save hooks only see the new type. Invalidate the old word
    // explicitly, including recorder summaries and lessons with indirect references.
    $word_id = (int) $word->ID;
    $synced = $audio->post_status !== 'publish' || ll_audio_processor_cleanup_deleted_recording_parent($word_id);
    if (!$synced) { $synced = ll_audio_processor_cleanup_deleted_recording_parent($word_id); }
    $legacy = (string) get_post_meta($word_id, 'word_audio_file', true);
    if ($legacy !== '') {
        $path = wp_parse_url(ll_tools_resolve_audio_file_url($legacy), PHP_URL_PATH);
        foreach (ll_voice_archive_paths($audio_id) as $stored) {
            if ($path && $path === wp_parse_url(ll_tools_resolve_audio_file_url($stored), PHP_URL_PATH)) {
                delete_post_meta($word_id, 'word_audio_file', wp_slash($legacy));
                if (get_post_meta($word_id, 'word_audio_file', true) === $legacy) { $synced = false; }
                break;
            }
        }
    }
    if (!$synced) {
        // The take is already safely archived. Surface any remaining cleanup
        // for an administrator instead of rolling back a verified replacement.
        update_post_meta($audio_id, '_ll_voice_archive', $state + ['check_word' => true]);
    }
    $categories = ll_tools_bump_content_post_quiz_cache($word_id, [], [], true, true);
    do_action('ll_tools_word_audio_parent_category_cache_bumped', $categories, $audio_id, $word_id);
    ll_tools_bump_audio_credit_grid_cache_version();
    ll_tools_public_static_cache_purge_on_post_change($word_id);
    ll_tools_bump_dictionary_browser_cache_version();
    if (function_exists('ll_tools_ipa_keyboard_mark_post_aggregates_stale')) {
        ll_tools_ipa_keyboard_mark_post_aggregates_stale($word_id, $word);
    }
    return true;
}

function ll_voice_archive_paths(int $id): array {
    return array_unique(array_filter([
        'audio' => (string) get_post_meta($id, 'audio_file_path', true),
        'original' => ll_tools_get_audio_original_file_path($id),
    ]));
}

/**
 * Keep shared files, including preserved originals and Media Library uploads.
 * A matching basename also conservatively protects aliases and migrated URLs.
 */
function ll_voice_archive_file_in_use(string $path, bool $archives_only): bool {
    global $wpdb;
    $filename = wp_basename($path);
    if ($filename === '') { return true; }
    $scope = $archives_only
        ? "INNER JOIN {$wpdb->posts} a ON a.ID = m.post_id AND a.post_type = 'll_voice_archive'"
        : '';
    $wpdb->last_error = '';
    $reference = $wpdb->get_var($wpdb->prepare(
        "SELECT m.post_id FROM {$wpdb->postmeta} m {$scope}
         WHERE m.meta_key IN ('audio_file_path','_ll_original_audio_file_path','word_audio_file','_wp_attached_file','_wp_attachment_metadata')
         AND (m.meta_value LIKE %s OR m.meta_value LIKE %s) LIMIT 1",
        '%' . $wpdb->esc_like($filename) . '%', '%' . $wpdb->esc_like(rawurlencode($filename)) . '%'
    ));
    return $wpdb->last_error !== '' || $reference !== null;
}

// A sibling still in the Audio Processor may reference the same uploaded file.
add_filter('ll_audio_processor_delete_file_result', static function ($result, string $path) {
    return ll_voice_archive_file_in_use($path, true) ? true : $result;
}, 20, 2);

add_action('admin_menu', static function (): void {
    $title = __('Recording review', 'll-tools-text-domain');
    add_submenu_page('tools.php', $title, $title, 'manage_options', 'll-voice-review', 'll_voice_archive_page');
});

/** Recheck the exact item shown to this admin. A later removal gets a fresh token. */
function ll_voice_archive_change(int $id, string $token, string $operation, bool $confirmed, bool $publish_word) {
    if (!current_user_can('manage_options') || $id < 1 || !in_array($operation, ['delete', 'restore'], true)
        || ($operation === 'delete' && !$confirmed)) {
        return ll_voice_archive_error();
    }
    $lease = ll_audio_processor_acquire_delete_lock($id);
    if (empty($lease['acquired'])) { return ll_voice_archive_error(); }
    try {
        return ll_tools_recording_write_run($id, static function () use ($id, $token, $operation, $publish_word) {
            clean_post_cache($id);
            $post = get_post($id);
            $state = get_post_meta($id, '_ll_voice_archive', true);
            if (!$post || $post->post_type !== 'll_voice_archive' || $post->post_status !== 'll_archived'
                || !is_array($state) || $token === '' || $token !== ($state['token'] ?? null)) {
                return ll_voice_archive_error();
            }
            if ($operation === 'delete') {
                $paths = ll_voice_archive_paths($id);
                if (!wp_delete_post($id, true) || get_post($id)) { return ll_voice_archive_error(); }
                $retained = false;
                foreach ($paths as $stored) {
                    $path = ll_audio_processor_resolve_safe_delete_path($stored);
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    if (!$path || !is_file($path) || !isset(ll_tools_get_allowed_recording_upload_mimes()[$ext])
                        || ll_voice_archive_file_in_use($path, false) || !wp_delete_file_from_directory($path, wp_get_upload_dir()['basedir'])) {
                        $retained = true;
                    }
                }
                return $retained ? 'retained' : 'deleted';
            }
            $word_id = (int) $post->post_parent;
            $word = $word_id ? get_post($word_id) : null;
            $status = $state['status'] ?? '';
            if (!$word || $word->post_type !== 'words' || $word->post_status === 'trash'
                || !in_array($status, ['publish', 'draft', 'pending', 'private', 'future'], true)) {
                return ll_voice_archive_error();
            }
            // A scheduled take whose time has passed must not silently go live.
            if ($status === 'future' && strtotime($post->post_date_gmt . ' UTC') < time() + MINUTE_IN_SECONDS) {
                $status = 'draft';
            }
            $result = wp_update_post(['ID' => $id, 'post_type' => 'word_audio', 'post_status' => $status], true);
            if (is_wp_error($result) || !$result || get_post_type($id) !== 'word_audio') {
                return ll_voice_archive_error();
            }
            delete_post_meta($id, '_ll_voice_archive', $state);
            if ($publish_word && !empty($state['word_published']) && $status === 'publish'
                && $word->post_status === 'draft' && current_user_can('edit_post', $word_id)) {
                wp_update_post(['ID' => $word_id, 'post_status' => 'publish']);
            }
            return $status === 'publish' && get_post_status($word_id) === 'draft' ? 'draft' : 'restored';
        });
    } finally {
        ll_audio_processor_release_delete_lock($lease);
    }
}

function ll_voice_archive_resolve_note(int $word_id, int $speaker_id, string $token): bool {
    if (!current_user_can('manage_options') || !$word_id || !$speaker_id || get_post_type($word_id) !== 'words') {
        return false;
    }
    $lock = ll_tools_recorder_mutation_lock('word:' . $word_id);
    if (!$lock) { return false; }
    try {
        wp_cache_delete($word_id, 'post_meta');
        $key = '_ll_voice_note_' . $speaker_id;
        $note = get_post_meta($word_id, $key, true);
        return is_string($note) && $note !== '' && hash_equals(hash('sha256', $note), $token)
            && delete_post_meta($word_id, $key, wp_slash($note));
    } finally {
        ll_tools_recorder_mutation_unlock($lock);
    }
}

add_action('admin_post_ll_voice_archive', static function (): void {
    if (!current_user_can('manage_options')) { wp_die(403); }
    $id = absint($_POST['item'] ?? 0);
    $speaker = absint($_POST['speaker'] ?? 0);
    $token = sanitize_key(wp_unslash($_POST['token'] ?? ''));
    check_admin_referer("ll_voice_archive_{$id}_{$speaker}_{$token}", "ll_voice_nonce_{$id}_{$speaker}");
    $operation = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
    if ($operation === 'resolve') {
        $result = ll_voice_archive_resolve_note($id, $speaker, $token) ? 'resolved' : 'error';
    } else {
        $result = ll_voice_archive_change($id, $token, $operation,
            ($_POST['confirm'] ?? '') === 'yes', ($_POST['publish_word'] ?? '') === 'yes');
    }
    wp_safe_redirect(ll_tools_get_tools_page_url('ll-voice-review', [
        'view' => $operation === 'resolve' ? 'notes' : 'archive',
        'paged' => max(1, absint($_POST['paged'] ?? 1)),
        'result' => is_wp_error($result) ? 'error' : $result,
    ]));
    exit;
});

/** Only fetch the visible page and one extra row for the Next link. */
function ll_voice_archive_rows(bool $notes, int $page): array {
    global $wpdb;
    $offset = max(0, $page - 1) * 20;
    if ($notes) {
        $sql = $wpdb->prepare(
            "SELECT w.ID AS word_id, m.meta_key, m.meta_value AS note
             FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} w ON w.ID = m.post_id
             WHERE m.meta_key LIKE %s AND m.meta_value <> '' AND w.post_type = 'words'
             ORDER BY m.meta_id DESC LIMIT 21 OFFSET %d",
            $wpdb->esc_like('_ll_voice_note_') . '%', $offset
        );
    } else {
        $sql = $wpdb->prepare(
            "SELECT ID, post_parent AS word_id FROM {$wpdb->posts}
             WHERE post_type = 'll_voice_archive' AND post_status = 'll_archived'
             ORDER BY post_modified_gmt DESC, ID DESC LIMIT 21 OFFSET %d", $offset
        );
    }
    return (array) $wpdb->get_results($sql, ARRAY_A);
}

function ll_voice_archive_render_item(array $row, bool $notes, int $page): void {
    $word_id = (int) $row['word_id'];
    $word = $word_id ? get_post($word_id) : null;
    $id = $notes ? $word_id : (int) $row['ID'];
    $state = $notes ? [] : get_post_meta($id, '_ll_voice_archive', true);
    $speaker = $notes ? (int) substr($row['meta_key'], strlen('_ll_voice_note_')) : (int) ($state['by'] ?? 0);
    $token = $notes ? hash('sha256', $row['note']) : (string) ($state['token'] ?? '');
    $person = get_userdata($speaker);
    $edit_url = $word ? get_edit_post_link($word_id, 'raw') : '';
    ?>
    <article class="card">
        <h2>
            <?php if ($edit_url) : ?><a href="<?php echo esc_url($edit_url); ?>"><?php endif; ?>
            <?php echo esc_html($word ? $word->post_title : (string) get_post_field('post_title', $id, 'raw')); ?>
            <?php if ($edit_url) : ?></a><?php endif; ?>
        </h2>
        <p><?php echo esc_html($person ? $person->display_name : '#' . $speaker); ?>
        <?php if (!$notes) :
            $types = wp_get_post_terms($id, 'recording_type', ['fields' => 'names']);
            echo esc_html(' · #' . $id . ' · ' . wp_date(get_option('date_format'), (int) ($state['at'] ?? 0)));
            if (!is_wp_error($types) && $types) { echo esc_html(' · ' . implode(', ', $types)); }
            if (!empty($state['replacement'])) {
                /* translators: %d is the replacement recording ID. */
                echo esc_html(' · ' . sprintf(__('Replaced by #%d', 'll-tools-text-domain'), $state['replacement']));
            }
        endif; ?></p>
        <?php if (!empty($state['check_word'])) : ?>
            <p><strong><?php esc_html_e('Check this word’s publication status and audio link.', 'll-tools-text-domain'); ?></strong></p>
        <?php endif; ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="ll_voice_archive">
            <input type="hidden" name="item" value="<?php echo (int) $id; ?>">
            <input type="hidden" name="speaker" value="<?php echo (int) $speaker; ?>">
            <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
            <input type="hidden" name="paged" value="<?php echo (int) $page; ?>">
            <?php wp_nonce_field("ll_voice_archive_{$id}_{$speaker}_{$token}", "ll_voice_nonce_{$id}_{$speaker}", false); ?>
            <?php if ($notes) : ?>
                <p><?php echo nl2br(esc_html($row['note'])); ?></p>
                <button class="button" name="operation" value="resolve"><?php esc_html_e('Mark resolved', 'll-tools-text-domain'); ?></button>
            <?php else : ?>
                <?php foreach (ll_voice_archive_paths($id) as $kind => $path) :
                    $url = ll_tools_resolve_audio_file_url($path);
                    $label = $kind === 'original' ? __('Download original', 'll-tools-text-domain') : __('Download recording', 'll-tools-text-domain');
                    ?>
                    <p><audio src="<?php echo esc_url($url, ['http', 'https']); ?>" controls preload="none"></audio>
                        <a download href="<?php echo esc_url($url, ['http', 'https']); ?>"><?php echo esc_html($label); ?></a></p>
                <?php endforeach; ?>
                <?php if ($word && $word->post_status !== 'trash') : ?>
                    <?php if (!empty($state['word_published']) && $state['status'] === 'publish' && $word->post_status === 'draft') : ?>
                        <p><label><input type="checkbox" name="publish_word" value="yes"><?php esc_html_e('Republish the word when restoring this recording', 'll-tools-text-domain'); ?></label></p>
                    <?php endif; ?>
                    <button class="button" name="operation" value="restore"><?php esc_html_e('Restore recording', 'll-tools-text-domain'); ?></button>
                <?php endif; ?>
                <details>
                    <summary><?php esc_html_e('Delete permanently', 'll-tools-text-domain'); ?></summary>
                    <p><label><input type="checkbox" name="confirm" value="yes"><?php esc_html_e('Permanently remove this take and its unshared audio files. This cannot be undone.', 'll-tools-text-domain'); ?></label></p>
                    <button class="button button-link-delete" name="operation" value="delete"><?php esc_html_e('Delete permanently', 'll-tools-text-domain'); ?></button>
                </details>
            <?php endif; ?>
        </form>
    </article>
    <?php
}

function ll_voice_archive_page(): void {
    if (!current_user_can('manage_options')) { wp_die(403); }
    $notes = ($_GET['view'] ?? '') === 'notes';
    $page = max(1, absint($_GET['paged'] ?? 1));
    $result = sanitize_key(wp_unslash($_GET['result'] ?? ''));
    $messages = [
        'restored' => __('Recording restored.', 'll-tools-text-domain'),
        'draft' => __('Recording restored. The word is still a draft.', 'll-tools-text-domain'),
        'deleted' => __('Recording deleted.', 'll-tools-text-domain'),
        'retained' => __('Recording deleted. Shared or unavailable files were left untouched.', 'll-tools-text-domain'),
        'resolved' => __('Note resolved.', 'll-tools-text-domain'),
        'error' => __('Action failed. Check the item and try again.', 'll-tools-text-domain'),
    ];
    $rows = ll_voice_archive_rows($notes, $page);
    $url = ll_tools_get_tools_page_url('ll-voice-review', ['view' => $notes ? 'notes' : 'archive']);
    ?>
    <div class="wrap ll-voice-archive">
        <h1><?php esc_html_e('Recording review', 'll-tools-text-domain'); ?></h1>
        <?php if (isset($messages[$result])) : ?>
            <div class="notice <?php echo $result === 'error' ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html($messages[$result]); ?></p></div>
        <?php endif; ?>
        <nav class="nav-tab-wrapper">
            <a class="nav-tab <?php echo $notes ? '' : 'nav-tab-active'; ?>" href="<?php echo esc_url(add_query_arg('view', 'archive', $url)); ?>"><?php esc_html_e('Archived recordings', 'll-tools-text-domain'); ?></a>
            <a class="nav-tab <?php echo $notes ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('view', 'notes', $url)); ?>"><?php esc_html_e('Follow-up notes', 'll-tools-text-domain'); ?></a>
        </nav>
        <div class="ll-voice-archive-items">
            <?php if (!$rows) : ?><p><?php esc_html_e('No items to review.', 'll-tools-text-domain'); ?></p><?php endif; ?>
            <?php foreach (array_slice($rows, 0, 20) as $row) { ll_voice_archive_render_item($row, $notes, $page); } ?>
        </div>
        <?php if ($page > 1) : ?><a class="button" href="<?php echo esc_url(add_query_arg('paged', $page - 1, $url)); ?>"><?php esc_html_e('Previous', 'll-tools-text-domain'); ?></a><?php endif; ?>
        <?php if (count($rows) > 20) : ?><a class="button" href="<?php echo esc_url(add_query_arg('paged', $page + 1, $url)); ?>"><?php esc_html_e('Next', 'll-tools-text-domain'); ?></a><?php endif; ?>
    </div>
    <style>
        .ll-voice-archive-items { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(100%,330px),1fr)); gap:16px; margin:16px 0; }
        .ll-voice-archive-items .card { min-width:0; max-width:none; margin:0; overflow-wrap:anywhere; }
        .ll-voice-archive-items audio { width:100%; display:block; margin-bottom:6px; }
        .ll-voice-archive-items summary { cursor:pointer; margin:14px 0; color:#b32d2e; }
    </style>
    <?php
}
