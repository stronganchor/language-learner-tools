<?php
if (!defined('WPINC')) { die; }

/** Review never grants general post edit, publication, or processing privileges. */
function ll_voice_review_allowed(): bool {
    return ll_tools_user_can_record() && current_user_can('view_ll_tools')
        && !ll_tools_is_young_child_profile();
}

/** This per-speaker restriction covers content edits, leaving follow-up notes independent. */
function ll_voice_review_can_edit_text(int $user_id): bool {
    return $user_id > 0 && get_user_meta($user_id, '_ll_voice_review_text_disabled', true) !== '1';
}

function ll_voice_review_error(int $status = 503): WP_Error {
    $messages = [
        400 => __('Please check the recording fields and try again.', 'll-tools-text-domain'),
        403 => __('You do not have access to these recordings.', 'll-tools-text-domain'),
        409 => __('This word has changed. Reload it before continuing.', 'll-tools-text-domain'),
        503 => __('The recordings could not be verified. Please try again.', 'll-tools-text-domain'),
    ];
    return new WP_Error('ll_voice_review_' . $status, $messages[$status], ['status' => $status]);
}

function ll_voice_review_scope(int $set) {
    if ($set <= 0 || !ll_voice_review_allowed()) { return ll_voice_review_error(403); }
    $term = ll_tools_recording_history_scope($set);
    if (!is_wp_error($term)) { return $term; }

    // A recorder without an assignment may still have their own recordings
    // in public collections. Never turn a broken or revoked assignment into
    // access to a private collection. Object access is checked separately.
    $user = wp_get_current_user();
    if (!in_array('audio_recorder', $user->roles, true) || ll_tools_get_assigned_recorder_wordset_ids_for_user($user->ID)) {
        return ll_voice_review_error(403);
    }
    $term = get_term($set, 'wordset');
    if (!($term instanceof WP_Term) || ll_tools_is_wordset_private($set, $complete) || !$complete
        || !ll_tools_user_can_view_wordset($term, $user->ID, $complete) || !$complete) {
        return ll_voice_review_error(403);
    }
    return $term;
}

/** Match the first stored speaker row used by recording history, including legacy uploads. */
function ll_voice_review_speaker_sql(): string {
    global $wpdb;
    return $wpdb->prepare("COALESCE(NULLIF(GREATEST(0, (SELECT CAST(s.meta_value AS SIGNED)
        FROM {$wpdb->postmeta} s WHERE s.post_id = a.ID AND s.meta_key = 'speaker_user_id'
        ORDER BY s.meta_id LIMIT 1)),0),a.post_author) = %d", get_current_user_id());
}

/** Start from indexed speaker/author candidates and still require the exact speaker check. */
function ll_voice_review_candidates_sql(): string {
    global $wpdb;
    $uid = get_current_user_id();
    return $wpdb->prepare("(SELECT post_id FROM {$wpdb->postmeta}
        WHERE meta_key = 'speaker_user_id' AND meta_value = %s
        UNION SELECT ID FROM {$wpdb->posts} WHERE post_author = %d AND post_type = 'word_audio')", (string) $uid, $uid);
}

function ll_voice_review_wordsets(): array {
    global $wpdb;
    if (!ll_voice_review_allowed()) { return []; }
    $ids = array_unique(array_merge(
        ll_tools_get_assigned_recorder_wordset_ids_for_user(get_current_user_id()),
        ll_tools_get_user_managed_wordset_ids(get_current_user_id())
    ));
    if (!$ids) {
        $speaker = ll_voice_review_speaker_sql();
        $candidates = ll_voice_review_candidates_sql();
        $ids = $wpdb->get_col("SELECT DISTINCT t.term_id FROM {$candidates} c
            JOIN {$wpdb->posts} a ON a.ID = c.post_id
            JOIN {$wpdb->term_relationships} tr ON tr.object_id = a.post_parent
            JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = tr.term_taxonomy_id AND t.taxonomy = 'wordset'
            WHERE a.post_type = 'word_audio' AND a.post_status IN ('publish','pending','draft','future','private')
            AND {$speaker} ORDER BY t.term_id");
    }
    $options = [];
    foreach ($ids as $id) {
        $term = ll_voice_review_scope((int) $id);
        if ($term instanceof WP_Term) {
            $options[] = ['id' => (int) $term->term_id, 'name' => wp_strip_all_tags($term->name)];
        }
    }
    return $options;
}

function ll_voice_review_header_sets(): array {
    if (!in_array('audio_recorder', (array) wp_get_current_user()->roles, true)) { return []; }
    return ll_voice_review_wordsets();
}

function ll_voice_review_button(int $set = 0): string {
    ob_start();
    ?>
    <button type="button" class="ll-voice-launch" data-ll-voice-review="<?php echo esc_attr((string) $set); ?>" aria-haspopup="dialog"
            aria-label="<?php esc_attr_e('Review my recordings', 'll-tools-text-domain'); ?>">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <path d="M3 14v-2a9 9 0 0 1 18 0v2M3 13h4v7H5a2 2 0 0 1-2-2zm18 0h-4v7h2a2 2 0 0 0 2-2zM9 10l2 2 4-4"/>
        </svg>
        <?php esc_html_e('Review recordings', 'll-tools-text-domain'); ?>
    </button>
    <?php
    return (string) ob_get_clean();
}

/**
 * Use the same category check as the individual history item. Only category
 * terms are materialized. Uncategorised words remain valid recording targets.
 */
function ll_voice_review_category_sql(WP_Term $term) {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT DISTINCT cat.term_id, cat.term_taxonomy_id
        FROM {$wpdb->term_relationships} scope
        JOIN {$wpdb->term_relationships} rel ON rel.object_id = scope.object_id
        JOIN {$wpdb->term_taxonomy} cat ON cat.term_taxonomy_id = rel.term_taxonomy_id
        WHERE scope.term_taxonomy_id = %d AND cat.taxonomy = 'word-category'", $term->term_taxonomy_id));
    if ($wpdb->last_error !== '' || !is_array($rows)) { return ll_voice_review_error(); }
    if (!$rows) { return ''; }
    $category_ids = array_map('intval', wp_list_pluck($rows, 'term_id'));
    _prime_term_caches($category_ids, false);
    update_meta_cache('term', $category_ids);
    $hidden = [];
    $visible = [];
    foreach ($rows as $row) {
        $owner = ll_tools_get_category_wordset_owner_id((int) $row->term_id, $complete);
        if (!$complete) { return ll_voice_review_error(); }
        $allowed = ll_tools_user_can_view_category((int) $row->term_id, get_current_user_id(), $complete);
        if (!$complete) { return ll_voice_review_error(); }
        if ($allowed && ($owner <= 0 || $owner === (int) $term->term_id)) {
            $visible[] = (int) $row->term_taxonomy_id;
        } else {
            $hidden[] = (int) $row->term_taxonomy_id;
        }
    }
    if (!$hidden) { return ''; }
    $visible_sql = $visible ? ' OR EXISTS (SELECT 1 FROM ' . $wpdb->term_relationships
        . ' vc WHERE vc.object_id = w.ID AND vc.term_taxonomy_id IN (' . implode(',', $visible) . '))' : '';
    return ' AND (NOT EXISTS (SELECT 1 FROM ' . $wpdb->term_relationships
        . ' hc WHERE hc.object_id = w.ID AND hc.term_taxonomy_id IN (' . implode(',', $hidden) . '))' . $visible_sql . ')';
}

/**
 * Select one parent by keyset, plus counts, without fetching a collection of
 * IDs or hydrating a wordset. The receipt belongs to a speaker and covers the
 * exact ordered set of takes. A new or retired take reopens the word.
 * The cursor sorts by the speaker's first active take, then by word ID. It
 * stays usable even if the speaker archives that take before navigating.
 */
function ll_voice_review_progress(WP_Term $term, string $after, bool $all, int $word_id = 0) {
    global $wpdb;
    // Materialize first-row speaker and date metadata once. The empty UNION arm
    // keeps MariaDB from repeating the grouped lookup for every take.
    $speaker = $wpdb->prepare('(CASE WHEN CAST(s.meta_value AS SIGNED) > 0
        THEN CAST(s.meta_value AS SIGNED) ELSE a.post_author END) = %d', get_current_user_id());
    $statuses = current_user_can('manage_options')
        ? "('publish','draft','pending','future','private')" : "('publish','draft','pending','future')";
    $category_sql = ll_voice_review_category_sql($term);
    if (is_wp_error($category_sql)) { return $category_sql; }
    $next = $all ? '1=1' : 'pending = 1';
    $sql = $wpdb->prepare("SELECT COUNT(*) AS total, SUM(pending) AS remaining,
            MIN(CASE WHEN {$next} AND position_key > %s THEN position_key END) AS next_cursor,
            MAX(CASE WHEN word_id = %d THEN position_key END) AS current_cursor
        FROM (
            SELECT w.ID AS word_id,
                CONCAT(DATE_FORMAT(MIN(COALESCE(CASE
                    WHEN recorded.meta_value REGEXP '^[0-9]{1,10}$'
                        THEN FROM_UNIXTIME(CAST(recorded.meta_value AS UNSIGNED))
                    WHEN recorded.meta_value REGEXP '^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$'
                        THEN CAST(recorded.meta_value AS DATETIME)
                    END, a.post_date)), '%%Y%%m%%d%%H%%i%%s'), LPAD(w.ID,20,'0')) AS position_key,
                IF(MAX(ok.meta_value) = GROUP_CONCAT(a.ID ORDER BY a.ID SEPARATOR ','),0,1) AS pending
            FROM {$wpdb->term_relationships} tr
            JOIN {$wpdb->posts} w ON w.ID = tr.object_id AND w.post_type = 'words'
                AND w.post_status IN {$statuses} AND w.post_password = ''
            JOIN {$wpdb->posts} a ON a.post_parent = w.ID AND a.post_type = 'word_audio'
                AND a.post_status IN {$statuses} AND a.post_password = ''
            LEFT JOIN (
                SELECT post_id,
                    MIN(CASE WHEN meta_key = 'speaker_user_id' THEN meta_id END) AS first_id,
                    MIN(CASE WHEN meta_key = 'recording_date' THEN meta_id END) AS date_id
                FROM {$wpdb->postmeta}
                WHERE meta_key IN ('speaker_user_id','recording_date') GROUP BY post_id
                UNION ALL SELECT 0, 0, 0 WHERE 1 = 0
            ) attribution ON attribution.post_id = a.ID
            LEFT JOIN {$wpdb->postmeta} s ON s.meta_id = attribution.first_id
            LEFT JOIN {$wpdb->postmeta} recorded ON recorded.meta_id = attribution.date_id
            LEFT JOIN {$wpdb->postmeta} ok ON ok.post_id = w.ID AND ok.meta_key = %s
            WHERE tr.term_taxonomy_id = %d AND {$speaker} {$category_sql}
            GROUP BY w.ID
        ) review_words", $after, $word_id, '_ll_voice_ok_' . get_current_user_id(), $term->term_taxonomy_id);
    $row = $wpdb->get_row($sql, ARRAY_A);
    if (!$row || $wpdb->last_error !== '') { return ll_voice_review_error(); }
    return [
        'total' => (int) $row['total'], 'remaining' => (int) $row['remaining'],
        'next_cursor' => (string) $row['next_cursor'], 'current_cursor' => (string) $row['current_cursor'],
    ];
}

/** Return the speaker-facing content only. Never include IPA or staff review data. */
function ll_voice_review_word(int $word_id, int $set) {
    global $wpdb;
    $speaker = ll_voice_review_speaker_sql();
    $ids = $wpdb->get_col($wpdb->prepare("SELECT a.ID FROM {$wpdb->posts} a
        WHERE a.post_parent = %d AND a.post_type = 'word_audio'
        AND a.post_status IN ('publish','draft','pending','private','future')
        AND a.post_password = '' AND {$speaker} ORDER BY a.ID LIMIT 65", $word_id));
    if ($wpdb->last_error !== '' || !is_array($ids) || count($ids) > 64) { return ll_voice_review_error(); }
    if (!$ids) { return null; }
    _prime_post_caches(array_merge([$word_id], $ids), false, true);
    if ($wpdb->last_error !== '') { return ll_voice_review_error(); }
    $clips = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        $item = ll_tools_recording_history_item($id, $set, 'll_voice_review_type_label');
        if (is_wp_error($item)) { return $item; }
        if (!$item || get_post_type($id) !== 'word_audio' || (int) wp_get_post_parent_id($id) !== $word_id) { continue; }
        $clips[] = [
            'id' => $id,
            'type' => $item['recording_type'],
            'text' => (string) get_post_meta($id, 'recording_text', true),
            'translation' => (string) get_post_meta($id, 'recording_translation', true),
            'audio_url' => $item['audio_url'],
        ];
    }
    if (!$clips) { return null; }
    $uid = get_current_user_id();
    $values = ll_audio_processor_get_word_editor_values($word_id);
    // Some older sets only have a raw title, with no language metadata.
    if ($values['word_text'] === '' && $values['translation_text'] === '') {
        $values['word_text'] = ll_tools_decode_word_text_value(get_post_field('post_title', $word_id, 'raw'));
    }
    $image = ll_tools_get_effective_word_image_data_for_word($word_id, 'medium', true);
    $word = [
        'id' => $word_id,
        'title' => $values['word_text'],
        'target_lang' => ll_tools_resolve_language_code_from_label(ll_tools_get_wordset_language_label([$set])),
        'translation_lang' => ll_tools_resolve_language_code_from_label(ll_tools_get_wordset_translation_language([$set])),
        'translation' => $values['translation_text'],
        'image_url' => esc_url_raw((string) ($image['url'] ?? ''), ['http','https']),
        'note' => (string) get_post_meta($word_id, '_ll_voice_note_' . $uid, true),
        'approved' => get_post_meta($word_id, '_ll_voice_ok_' . $uid, true) === implode(',', array_column($clips, 'id')),
        'recordings' => $clips,
    ];
    if ($wpdb->last_error !== '') { return ll_voice_review_error(); }
    $word['revision'] = hash('sha256', (string) wp_json_encode([$uid, $set, $word]));
    // A permission change should not invalidate an in-progress audio review.
    $word['can_edit_text'] = ll_voice_review_can_edit_text($uid);
    return $word;
}

/** Validate the entire patch against this speaker's current takes before writing any field. */
function ll_voice_review_patch(array $word, string $json) {
    if (strlen($json) > 524288) { return ll_voice_review_error(400); }
    $input = json_decode($json, true, 6);
    if (!is_array($input) || !$input || array_diff(array_keys($input), ['title','translation','note','recordings'])
        || (array_key_exists('recordings', $input) && !is_array($input['recordings']))) {
        return ll_voice_review_error(400);
    }
    if (empty($word['can_edit_text']) && array_diff(array_keys($input), ['note'])) {
        return ll_voice_review_error(403);
    }
    $known = array_column($word['recordings'], null, 'id');
    $patch = [];
    $seen = [];
    foreach ($input['recordings'] ?? [] as $clip) {
        if (!is_array($clip) || !is_int($clip['id'] ?? null) || !isset($known[$clip['id']])
            || isset($seen[$clip['id']]) || array_diff(array_keys($clip), ['id','text','translation'])) {
            return ll_voice_review_error(400);
        }
        $id = $clip['id'];
        $seen[$id] = true;
        unset($clip['id']);
        foreach ($clip as $key => $raw) {
            if (!is_string($raw) || mb_strlen($raw) > 2000) { return ll_voice_review_error(400); }
            $value = sanitize_text_field($raw);
            if ($known[$id][$key] !== $value) { $patch['recordings'][$id][$key] = $value; }
        }
    }
    unset($input['recordings']);
    foreach ($input as $key => $raw) {
        if (!is_string($raw) || mb_strlen($raw) > ($key === 'title' ? 250 : 2000)) {
            return ll_voice_review_error(400);
        }
        if ($key === 'title') {
            $value = ll_tools_sanitize_word_target_text($raw);
            if ($value === '') { return ll_voice_review_error(400); }
        } else {
            $value = $key === 'note' ? sanitize_textarea_field($raw) : ll_tools_sanitize_word_translation_text($raw);
        }
        if ($word[$key] !== $value) { $patch[$key] = $value; }
    }
    return $patch;
}

function ll_voice_review_save(array $word, array $patch) {
    $id = $word['id'];
    $uid = get_current_user_id();
    if (array_diff(array_keys($patch), ['note']) && !ll_voice_review_can_edit_text($uid)) {
        return ll_voice_review_error(403);
    }
    // WordPress can publish a scheduled post during wp_update_post when its
    // release is imminent. Do not let a speaker trigger that transition.
    if ((isset($patch['title']) || isset($patch['translation'])) && get_post_status($id) === 'future'
        && strtotime(get_post_field('post_date_gmt', $id, 'raw') . ' UTC') < time() + 2 * MINUTE_IN_SECONDS) {
        return ll_voice_review_error(409);
    }
    if (isset($patch['title']) || isset($patch['translation']) || isset($patch['recordings'])) {
        delete_post_meta($id, '_ll_voice_ok_' . $uid);
        if (metadata_exists('post', $id, '_ll_voice_ok_' . $uid)) { return ll_voice_review_error(); }
    }
    if (isset($patch['title'])) {
        if (is_wp_error(ll_tools_update_word_target_text($id, $patch['title'], true))) {
            return ll_voice_review_error();
        }
    }
    // Preserve the translation when moving a legacy translation-as-title
    // word to canonical storage, just like the Audio Processor editor.
    if (isset($patch['translation']) || isset($patch['title'])) {
        $translation = $patch['translation'] ?? $word['translation'];
        if (!isset($patch['title']) && $word['title'] !== '' && !ll_tools_word_translation_meta_stores_default_translation($id)) {
            if (is_wp_error(ll_tools_update_word_target_text($id, $word['title'], true))) { return ll_voice_review_error(); }
        }
        if ($translation === '') {
            delete_post_meta($id, 'word_english_meaning');
        } else {
            update_post_meta($id, 'word_english_meaning', wp_slash($translation));
        }
        ll_tools_update_word_default_translation_text($id, $translation, true);
    }
    foreach ($patch['recordings'] ?? [] as $audio_id => $fields) {
        foreach ($fields as $key => $value) {
            $meta = $key === 'text' ? 'recording_text' : 'recording_translation';
            ll_tools_recording_update_post_meta($audio_id, $meta, wp_slash($value));
            if (ll_tools_recording_write_error($audio_id) || get_post_meta($audio_id, $meta, true) !== $value) {
                return ll_voice_review_error();
            }
        }
    }
    if (isset($patch['note'])) {
        $key = '_ll_voice_note_' . $uid;
        if ($patch['note'] === '') {
            delete_post_meta($id, $key);
        } else {
            update_post_meta($id, $key, wp_slash($patch['note']));
        }
    }
    return true;
}

/** Serialize normal recorder edits and recheck the full word under the relevant leases. */
function ll_voice_review_mutate(int $set, int $id, string $op, array $request, array $file) {
    $audio_id = (int) ($request['recording_id'] ?? 0);
    $revision = $request['revision'] ?? '';
    if (!$id || !is_string($revision) || !preg_match('/^[a-f0-9]{64}$/D', $revision)) {
        return ll_voice_review_error(400);
    }
    $lock = ll_tools_recorder_mutation_lock('word:' . $id);
    if ($lock === '') { return ll_voice_review_error(); }
    $scopes = [];
    $lease = [];
    try {
        $word = ll_voice_review_word($id, $set);
        if (is_wp_error($word)) { return $word; }
        if (!$word || !hash_equals($word['revision'], $revision)) { return ll_voice_review_error(409); }
        $patch = [];
        if ($op === 'save') {
            if (!is_string($request['changes'] ?? null)) { return ll_voice_review_error(400); }
            $patch = ll_voice_review_patch($word, $request['changes']);
            if (is_wp_error($patch)) { return $patch; }
        }
        $ids = array_column($word['recordings'], 'id');
        if ($op === 'replace' || $op === 'archive') {
            if (!in_array($audio_id, $ids, true)) { return ll_voice_review_error(403); }
            $lease = ll_audio_processor_acquire_delete_lock($audio_id);
            if (empty($lease['acquired'])) { return ll_voice_review_error(); }
        }
        foreach ($ids as $clip_id) {
            $scope = ll_tools_recording_write_acquire($clip_id);
            if (is_wp_error($scope)) { return $scope; }
            $scopes[] = $scope;
            wp_cache_delete($clip_id, 'posts');
        }
        wp_cache_delete($id, 'posts');
        wp_cache_delete($id, 'post_meta');
        if (is_wp_error(ll_voice_review_scope($set))) { return ll_voice_review_error(403); }
        $fresh = ll_voice_review_word($id, $set);
        if (is_wp_error($fresh)) { return $fresh; }
        if (!$fresh || !hash_equals($fresh['revision'], $revision)) { return ll_voice_review_error(409); }
        switch ($op) {
            case 'approve':
                $receipt = implode(',', $ids);
                $key = '_ll_voice_ok_' . get_current_user_id();
                update_post_meta($id, $key, $receipt);
                if (get_post_meta($id, $key, true) !== $receipt) { return ll_voice_review_error(); }
                break;
            case 'save':
                $result = ll_voice_review_save($fresh, $patch);
                if (is_wp_error($result)) { return $result; }
                break;
            case 'replace':
            case 'archive':
                if (!ll_audio_processor_save_lease_is_owned($audio_id, $lease)) { return ll_voice_review_error(); }
                $result = $op === 'replace' ? ll_voice_review_replace($audio_id, $file) : ll_voice_review_archive($audio_id);
                if (is_wp_error($result)) { return $result; }
                break;
            default:
                return ll_voice_review_error(400);
        }
        $saved = ll_voice_review_word($id, $set);
        if (is_wp_error($saved)) { return $saved; }
        if (!$saved && $op !== 'archive') { return ll_voice_review_error(409); }
        if ($op === 'approve' && !$saved['approved']) { return ll_voice_review_error(409); }
        foreach (['title','translation','note'] as $field) {
            if (isset($patch[$field]) && $patch[$field] !== $saved[$field]) { return ll_voice_review_error(409); }
        }
        return $saved;
    } finally {
        foreach (array_reverse($scopes) as $scope) { ll_tools_recording_write_release($scope); }
        if (!empty($lease['acquired'])) { ll_audio_processor_release_delete_lock($lease); }
        ll_tools_recorder_mutation_unlock($lock);
    }
}

function ll_voice_review_request(array $request, array $file = []) {
    foreach (['wordset_id','word_id','recording_id','before_id'] as $field) {
        if (isset($request[$field]) && (!is_scalar($request[$field]) || !preg_match('/^[0-9]{1,14}$/D', (string) $request[$field]))) {
            return ll_voice_review_error(400);
        }
    }
    $set = (int) ($request['wordset_id'] ?? 0);
    $term = ll_voice_review_scope($set);
    if (is_wp_error($term)) { return $term; }
    $op = $request['op'] ?? '';
    if (!in_array($op, ['get','save','approve','archive','replace'], true)) { return ll_voice_review_error(400); }
    $id = (int) ($request['word_id'] ?? 0);
    $after = $request['after'] ?? '';
    if (!is_string($after) || ($after !== '' && !preg_match('/^[0-9]{34}$/D', $after))) {
        return ll_voice_review_error(400);
    }
    $all = ($request['mode'] ?? '') === 'all';
    // A tab opened before the update can still supply its previous word ID.
    if ($op === 'get' && !$id && $after === '' && !empty($request['before_id'])) {
        $previous = ll_voice_review_progress($term, '', $all, (int) $request['before_id']);
        if (is_wp_error($previous)) { return $previous; }
        $after = $previous['current_cursor'];
    }
    $word = null;
    if ($op !== 'get') {
        $word = ll_voice_review_mutate($set, $id, $op, $request, $file);
        if (is_wp_error($word)) { return $word; }
    }
    $stats = ll_voice_review_progress($term, $after, $all, $id);
    if (is_wp_error($stats)) { return $stats; }
    $cursor = $id ? $stats['current_cursor'] : $stats['next_cursor'];
    if ($op === 'get') {
        $id = $id ?: (int) substr($cursor, -20);
        if ($id) {
            $word = ll_voice_review_word($id, $set);
            if (is_wp_error($word)) { return $word; }
        }
    }
    if (is_wp_error(ll_voice_review_scope($set))) { return ll_voice_review_error(403); }
    return [
        'word' => $word, 'cursor' => $cursor, 'before_id' => $id, 'has_more' => $cursor !== '',
        'total' => $stats['total'], 'remaining' => $stats['remaining'],
    ];
}

add_action('wp_ajax_ll_voice_review', static function (): void {
    nocache_headers();
    ll_tools_recorder_apply_ajax_locale();
    $nonce = $_POST['nonce'] ?? '';
    if (!is_string($nonce) || !wp_verify_nonce($nonce, 'll_voice_review') || !ll_voice_review_allowed()) {
        wp_send_json_error(['message' => __('Please reload the page and try again.', 'll-tools-text-domain')], 403);
    }
    $data = ll_voice_review_request(wp_unslash($_POST), (array) ($_FILES['audio'] ?? []));
    if (is_wp_error($data)) {
        $info = $data->get_error_data();
        wp_send_json_error(['message' => $data->get_error_message()], (int) ($info['status'] ?? 400));
    }
    wp_send_json_success($data);
});

/** Recorder translations may be whole instructions to record. Here the take already exists. */
function ll_voice_review_type_label(WP_Term $type): string {
    return match ($type->slug) {
        'isolation' => _x('Word alone', 'recording type in speaker review', 'll-tools-text-domain'),
        'introduction' => _x('Introduction', 'recording type in speaker review', 'll-tools-text-domain'),
        'question' => _x('Question', 'recording type in speaker review', 'll-tools-text-domain'),
        'sentence', 'in-sentence' => _x('Sentence', 'recording type in speaker review', 'll-tools-text-domain'),
        default => ll_get_recording_type_name($type->slug, $type->name),
    };
}
