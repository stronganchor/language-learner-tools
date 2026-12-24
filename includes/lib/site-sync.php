<?php
require_once __DIR__ . '/recording-metadata.php';
if (!defined('WPINC')) { die; }

if (!defined('LL_TOOLS_SITE_SYNC_SCHEMA_VERSION')) {
    define('LL_TOOLS_SITE_SYNC_SCHEMA_VERSION', 1);
}

function ll_tools_site_sync_uuid_meta_key(): string {
    return '_ll_tools_sync_uuid';
}

function ll_tools_site_sync_capability(): string {
    return (string) apply_filters('ll_tools_site_sync_capability', 'manage_options');
}

function ll_tools_site_sync_supported_surfaces(): array {
    $surfaces = [
        'transcriptions' => [
            'label' => __('Recording transcriptions', 'll-tools-text-domain'),
            'record_type' => 'word_audio_transcription',
        ],
        'metadata' => [
            'label' => __('Word metadata', 'll-tools-text-domain'),
            'record_type' => 'word_metadata',
        ],
    ];

    return (array) apply_filters('ll_tools_site_sync_supported_surfaces', $surfaces);
}

function ll_tools_site_sync_normalize_surface(string $surface): string {
    $surface = sanitize_key($surface);
    return isset(ll_tools_site_sync_supported_surfaces()[$surface]) ? $surface : 'transcriptions';
}

function ll_tools_site_sync_transcription_value_keys(): array {
    return ['recording_text', 'recording_translation', 'recording_ipa', 'needs_review', 'review_fields', 'review_note'];
}

function ll_tools_site_sync_get_or_create_post_uuid(int $post_id, bool $ensure = true): string {
    if ($post_id <= 0) {
        return '';
    }

    $meta_key = ll_tools_site_sync_uuid_meta_key();
    $uuid = trim((string) get_post_meta($post_id, $meta_key, true));
    if ($uuid !== '' || !$ensure) {
        return $uuid;
    }

    $uuid = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : md5((string) wp_rand() . '|' . microtime(true));
    update_post_meta($post_id, $meta_key, $uuid);
    return $uuid;
}

function ll_tools_site_sync_get_or_create_term_uuid(int $term_id, bool $ensure = true): string {
    if ($term_id <= 0) {
        return '';
    }

    $meta_key = ll_tools_site_sync_uuid_meta_key();
    $uuid = trim((string) get_term_meta($term_id, $meta_key, true));
    if ($uuid !== '' || !$ensure) {
        return $uuid;
    }

    $uuid = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : md5((string) wp_rand() . '|' . microtime(true));
    update_term_meta($term_id, $meta_key, $uuid);
    return $uuid;
}

function ll_tools_site_sync_normalize_review_fields($fields): array {
    if (function_exists('ll_tools_ipa_keyboard_normalize_review_fields')) {
        $fields = ll_tools_ipa_keyboard_normalize_review_fields($fields);
    } elseif (is_string($fields)) {
        $fields = preg_split('/[,;|]/', $fields);
    }

    $normalized = [];
    foreach ((array) $fields as $key => $value) {
        if (is_string($key)) {
            if (!$value) {
                continue;
            }
            $field = sanitize_key($key);
        } else {
            $field = sanitize_key((string) $value);
        }
        if (in_array($field, ['recording_text', 'recording_ipa'], true)) {
            $normalized[$field] = true;
        }
    }

    $fields = array_keys($normalized);
    sort($fields);
    return $fields;
}

function ll_tools_site_sync_review_fields_meta_key(): string {
    return function_exists('ll_tools_ipa_keyboard_review_fields_meta_key')
        ? ll_tools_ipa_keyboard_review_fields_meta_key()
        : 'll_auto_transcription_review_fields';
}

function ll_tools_site_sync_review_note_meta_key(): string {
    return function_exists('ll_tools_ipa_keyboard_review_note_meta_key')
        ? ll_tools_ipa_keyboard_review_note_meta_key()
        : 'll_auto_transcription_review_note';
}

function ll_tools_site_sync_auto_review_meta_key(): string {
    return function_exists('ll_tools_ipa_keyboard_auto_review_meta_key')
        ? ll_tools_ipa_keyboard_auto_review_meta_key()
        : 'll_auto_transcription_needs_review';
}

function ll_tools_site_sync_get_recording_review_fields(int $recording_id): array {
    if (function_exists('ll_tools_ipa_keyboard_get_recording_review_field_list')) {
        return ll_tools_site_sync_normalize_review_fields(ll_tools_ipa_keyboard_get_recording_review_field_list($recording_id));
    }

    $fields = ll_tools_site_sync_normalize_review_fields(get_post_meta($recording_id, ll_tools_site_sync_review_fields_meta_key(), true));
    if (empty($fields) && (string) get_post_meta($recording_id, ll_tools_site_sync_auto_review_meta_key(), true) === '1') {
        $fields = ['recording_ipa'];
    }

    return $fields;
}

function ll_tools_site_sync_recording_needs_review(int $recording_id): bool {
    if (function_exists('ll_tools_ipa_keyboard_recording_needs_auto_review')) {
        return (bool) ll_tools_ipa_keyboard_recording_needs_auto_review($recording_id);
    }

    return !empty(ll_tools_site_sync_get_recording_review_fields($recording_id));
}

function ll_tools_site_sync_get_recording_review_note(int $recording_id): string {
    if (function_exists('ll_tools_ipa_keyboard_get_recording_review_note')) {
        return ll_tools_ipa_keyboard_get_recording_review_note($recording_id);
    }

    return trim((string) get_post_meta($recording_id, ll_tools_site_sync_review_note_meta_key(), true));
}

function ll_tools_site_sync_set_recording_review_note(int $recording_id, string $review_note): void {
    if (function_exists('ll_tools_ipa_keyboard_set_recording_review_note')) {
        ll_tools_ipa_keyboard_set_recording_review_note($recording_id, $review_note);
        return;
    }

    $review_note = sanitize_textarea_field($review_note);
    if ($review_note === '') {
        ll_tools_recording_delete_post_meta($recording_id, ll_tools_site_sync_review_note_meta_key());
        return;
    }

    ll_tools_recording_update_post_meta($recording_id, ll_tools_site_sync_review_note_meta_key(), $review_note);
}

function ll_tools_site_sync_clear_recording_review_state(int $recording_id): void {
    $result = ll_tools_recording_write_run((int) $recording_id, static fn() => ll_tools_site_sync_clear_recording_review_state_unlocked($recording_id));
}

function ll_tools_site_sync_clear_recording_review_state_unlocked(int $recording_id): void {
    if (function_exists('ll_tools_ipa_keyboard_clear_recording_auto_review')) {
        ll_tools_ipa_keyboard_clear_recording_auto_review($recording_id);
        return;
    }

    ll_tools_recording_delete_post_meta($recording_id, ll_tools_site_sync_auto_review_meta_key());
    ll_tools_recording_delete_post_meta($recording_id, ll_tools_site_sync_review_fields_meta_key());
    ll_tools_recording_delete_post_meta($recording_id, ll_tools_site_sync_review_note_meta_key());
}

function ll_tools_site_sync_apply_recording_review_state(int $recording_id, bool $needs_review, array $review_fields, string $review_note): void {
    $result = ll_tools_recording_write_run((int) $recording_id, static fn() => ll_tools_site_sync_apply_recording_review_state_unlocked($recording_id, $needs_review, $review_fields, $review_note));
}

function ll_tools_site_sync_apply_recording_review_state_unlocked(int $recording_id, bool $needs_review, array $review_fields, string $review_note): void {
    if (!$needs_review) {
        ll_tools_site_sync_clear_recording_review_state($recording_id);
        return;
    }

    $review_fields = ll_tools_site_sync_normalize_review_fields($review_fields);
    if (empty($review_fields)) {
        $review_fields = ['recording_ipa'];
    }

    ll_tools_site_sync_clear_recording_review_state($recording_id);
    if (function_exists('ll_tools_ipa_keyboard_set_recording_review_state')) {
        foreach ($review_fields as $review_field) {
            ll_tools_ipa_keyboard_set_recording_review_state($recording_id, true, $review_field, $review_note);
        }
        if ($review_note === '') {
            ll_tools_site_sync_set_recording_review_note($recording_id, '');
        }
        return;
    }

    ll_tools_recording_update_post_meta($recording_id, ll_tools_site_sync_auto_review_meta_key(), '1');
    ll_tools_recording_update_post_meta($recording_id, ll_tools_site_sync_review_fields_meta_key(), array_fill_keys($review_fields, true));
    ll_tools_site_sync_set_recording_review_note($recording_id, $review_note);
}

function ll_tools_site_sync_sanitize_recording_text_for_sync(string $recording_text): string {
    return function_exists('ll_tools_word_grid_sanitize_non_ipa_text')
        ? ll_tools_word_grid_sanitize_non_ipa_text($recording_text)
        : sanitize_text_field($recording_text);
}

function ll_tools_site_sync_write_recording_text(int $recording_id, string $recording_text): void {
    $recording_text = ll_tools_site_sync_sanitize_recording_text_for_sync($recording_text);
    if ($recording_text === '') {
        ll_tools_recording_delete_post_meta($recording_id, 'recording_text');
        return;
    }

    ll_tools_recording_update_post_meta($recording_id, 'recording_text', $recording_text);
}

function ll_tools_site_sync_sanitize_recording_translation_for_sync(string $recording_translation): string {
    return sanitize_text_field($recording_translation);
}

function ll_tools_site_sync_write_recording_translation(int $recording_id, string $recording_translation): void {
    $recording_translation = ll_tools_site_sync_sanitize_recording_translation_for_sync($recording_translation);
    if ($recording_translation === '') {
        ll_tools_recording_delete_post_meta($recording_id, 'recording_translation');
        return;
    }

    ll_tools_recording_update_post_meta($recording_id, 'recording_translation', $recording_translation);
}

function ll_tools_site_sync_record_values(int $recording_id, int $wordset_id): array {
    $transcription_mode = function_exists('ll_tools_get_wordset_recording_transcription_mode')
        ? (string) ll_tools_get_wordset_recording_transcription_mode([$wordset_id], true)
        : 'ipa';
    $recording_ipa = (string) get_post_meta($recording_id, 'recording_ipa', true);

    return [
        'recording_text' => ll_tools_site_sync_sanitize_recording_text_for_sync((string) get_post_meta($recording_id, 'recording_text', true)),
        'recording_translation' => ll_tools_site_sync_sanitize_recording_translation_for_sync((string) get_post_meta($recording_id, 'recording_translation', true)),
        'recording_ipa' => function_exists('ll_tools_word_grid_normalize_ipa_output')
            ? ll_tools_word_grid_normalize_ipa_output($recording_ipa, $transcription_mode)
            : $recording_ipa,
        'needs_review' => ll_tools_site_sync_recording_needs_review($recording_id),
        'review_fields' => ll_tools_site_sync_get_recording_review_fields($recording_id),
        'review_note' => ll_tools_site_sync_get_recording_review_note($recording_id),
    ];
}

function ll_tools_site_sync_normalize_record_values(array $values): array {
    $needs_review = !empty($values['needs_review']);
    $review_fields = ll_tools_site_sync_normalize_review_fields($values['review_fields'] ?? []);
    if ($needs_review && empty($review_fields)) {
        $review_fields = ['recording_ipa'];
    }

    return [
        'recording_text' => ll_tools_site_sync_sanitize_recording_text_for_sync((string) ($values['recording_text'] ?? '')),
        'recording_translation' => ll_tools_site_sync_sanitize_recording_translation_for_sync((string) ($values['recording_translation'] ?? '')),
        'recording_ipa' => (string) ($values['recording_ipa'] ?? ''),
        'needs_review' => $needs_review,
        'review_fields' => $review_fields,
        'review_note' => (string) ($values['review_note'] ?? ''),
    ];
}

function ll_tools_site_sync_value_hash(array $values): string {
    $values = ll_tools_site_sync_normalize_record_values($values);
    return hash('sha256', wp_json_encode($values));
}

function ll_tools_site_sync_normalize_remote_url($url): string {
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }

    if (strpos($url, '//') === 0) {
        $url = (is_ssl() ? 'https:' : 'http:') . $url;
    }

    $url = esc_url_raw($url);
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        return '';
    }

    $validated = wp_http_validate_url($url);
    return is_string($validated) ? $validated : '';
}

function ll_tools_site_sync_urls_equal($a, $b): bool {
    return rtrim(trim((string) $a), '/') === rtrim(trim((string) $b), '/');
}

function ll_tools_site_sync_resolve_local_file_path(string $path_or_url): string {
    $path_or_url = trim($path_or_url);
    if ($path_or_url === '') {
        return '';
    }

    $candidate = wp_normalize_path($path_or_url);
    if ($candidate !== '' && is_file($candidate) && is_readable($candidate)) {
        return $candidate;
    }

    $path = $path_or_url;
    if (preg_match('#^https?://#i', $path_or_url)) {
        $upload_dir = wp_upload_dir();
        $base_url = isset($upload_dir['baseurl']) ? (string) $upload_dir['baseurl'] : '';
        $base_dir = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
        if ($base_url !== '' && $base_dir !== '' && strpos($path_or_url, $base_url) === 0) {
            $relative = ltrim(substr($path_or_url, strlen($base_url)), '/');
            $candidate = wp_normalize_path(trailingslashit($base_dir) . $relative);
            if ($candidate !== '' && is_file($candidate) && is_readable($candidate)) {
                return $candidate;
            }
        }

        $url_path = wp_parse_url($path_or_url, PHP_URL_PATH);
        if (!is_string($url_path) || $url_path === '') {
            return '';
        }
        $path = $url_path;
    }

    $path = wp_normalize_path($path);
    if ($path === '') {
        return '';
    }

    if (is_file($path) && is_readable($path)) {
        return $path;
    }

    $candidate = $path[0] === '/'
        ? wp_normalize_path(untrailingslashit(ABSPATH) . $path)
        : wp_normalize_path(untrailingslashit(ABSPATH) . '/' . ltrim($path, '/'));

    return ($candidate !== '' && is_file($candidate) && is_readable($candidate)) ? $candidate : '';
}

function ll_tools_site_sync_audio_media(int $recording_id): array {
    $stored_path = trim((string) get_post_meta($recording_id, 'audio_file_path', true));
    $local_path = ll_tools_site_sync_resolve_local_file_path($stored_path);
    $url = '';
    if ($stored_path !== '') {
        $url = function_exists('ll_tools_resolve_audio_file_url')
            ? (string) ll_tools_resolve_audio_file_url($stored_path)
            : (preg_match('#^https?://#i', $stored_path) ? $stored_path : site_url($stored_path));
    }

    $mime_type = '';
    $mime_source = $local_path !== '' ? $local_path : (string) wp_parse_url($url, PHP_URL_PATH);
    if ($mime_source !== '') {
        $filetype = wp_check_filetype(basename($mime_source), null);
        $mime_type = isset($filetype['type']) ? (string) $filetype['type'] : '';
    }

    return [
        'path' => $stored_path,
        'url' => ll_tools_site_sync_normalize_remote_url($url),
        'mime_type' => $mime_type,
        'has_local_file' => $local_path !== '',
    ];
}

function ll_tools_site_sync_attachment_has_local_file(int $attachment_id): bool {
    if ($attachment_id <= 0) {
        return false;
    }

    $file = (string) get_attached_file($attachment_id, true);
    return $file !== '' && is_file($file) && is_readable($file);
}

function ll_tools_site_sync_attachment_media(int $attachment_id): array {
    $fallback = [
        'id' => 0,
        'url' => '',
        'source_url' => '',
        'mime_type' => '',
        'title' => '',
        'alt' => '',
        'width' => 0,
        'height' => 0,
        'has_local_file' => false,
    ];

    $attachment_id = (int) $attachment_id;
    if ($attachment_id <= 0) {
        return $fallback;
    }

    $attachment = get_post($attachment_id);
    if (!($attachment instanceof WP_Post) || $attachment->post_type !== 'attachment') {
        return $fallback;
    }

    $url = (string) wp_get_attachment_url($attachment_id);
    $external_url = function_exists('ll_tools_get_external_attachment_source_url')
        ? (string) ll_tools_get_external_attachment_source_url($attachment_id)
        : trim((string) get_post_meta($attachment_id, '_ll_tools_external_source_url', true));
    $metadata = wp_get_attachment_metadata($attachment_id);
    $width = is_array($metadata) ? (int) ($metadata['width'] ?? 0) : 0;
    $height = is_array($metadata) ? (int) ($metadata['height'] ?? 0) : 0;

    return [
        'id' => $attachment_id,
        'url' => ll_tools_site_sync_normalize_remote_url($url),
        'source_url' => ll_tools_site_sync_normalize_remote_url($external_url !== '' ? $external_url : $url),
        'mime_type' => (string) $attachment->post_mime_type,
        'title' => (string) get_the_title($attachment_id),
        'alt' => trim((string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true)),
        'width' => max(0, $width),
        'height' => max(0, $height),
        'has_local_file' => ll_tools_site_sync_attachment_has_local_file($attachment_id),
    ];
}

function ll_tools_site_sync_word_image_media(int $word_id, bool $ensure_sync_ids = true): array {
    $word_image_id = function_exists('ll_tools_get_canonical_word_image_post_id_for_word')
        ? (int) ll_tools_get_canonical_word_image_post_id_for_word($word_id, true)
        : (int) get_post_meta($word_id, '_ll_autopicked_image_id', true);
    $attachment_id = 0;
    $source = 'none';

    if ($word_image_id > 0) {
        $attachment_id = (int) get_post_thumbnail_id($word_image_id);
        if ($attachment_id > 0) {
            $source = 'word_image';
        }
    }

    if ($attachment_id <= 0) {
        $attachment_id = (int) get_post_thumbnail_id($word_id);
        if ($attachment_id > 0) {
            $source = 'word';
        }
    }

    $word_image_post = $word_image_id > 0 ? get_post($word_image_id) : null;

    return [
        'id' => $word_image_id,
        'sync_id' => $word_image_id > 0 ? ll_tools_site_sync_get_or_create_post_uuid($word_image_id, $ensure_sync_ids) : '',
        'slug' => $word_image_post instanceof WP_Post ? (string) $word_image_post->post_name : '',
        'title' => $word_image_post instanceof WP_Post ? (string) get_the_title($word_image_id) : '',
        'status' => $word_image_post instanceof WP_Post ? (string) $word_image_post->post_status : '',
        'source' => $source,
        'attachment' => ll_tools_site_sync_attachment_media($attachment_id),
    ];
}

function ll_tools_site_sync_record_media(int $recording_id, int $word_id, bool $ensure_sync_ids = true): array {
    return [
        'audio' => ll_tools_site_sync_audio_media($recording_id),
        'word_image' => ll_tools_site_sync_word_image_media($word_id, $ensure_sync_ids),
    ];
}

function ll_tools_site_sync_normalize_record_media(array $media): array {
    $audio = (array) ($media['audio'] ?? []);
    $word_image = (array) ($media['word_image'] ?? []);
    $attachment = (array) ($word_image['attachment'] ?? []);

    return [
        'audio' => [
            'path' => (string) ($audio['path'] ?? ''),
            'url' => ll_tools_site_sync_normalize_remote_url($audio['url'] ?? ''),
            'mime_type' => sanitize_mime_type((string) ($audio['mime_type'] ?? '')),
            'has_local_file' => !empty($audio['has_local_file']),
        ],
        'word_image' => [
            'id' => (int) ($word_image['id'] ?? 0),
            'sync_id' => trim((string) ($word_image['sync_id'] ?? '')),
            'slug' => sanitize_title((string) ($word_image['slug'] ?? '')),
            'title' => (string) ($word_image['title'] ?? ''),
            'status' => sanitize_key((string) ($word_image['status'] ?? '')),
            'source' => sanitize_key((string) ($word_image['source'] ?? '')),
            'attachment' => [
                'id' => (int) ($attachment['id'] ?? 0),
                'url' => ll_tools_site_sync_normalize_remote_url($attachment['url'] ?? ''),
                'source_url' => ll_tools_site_sync_normalize_remote_url(($attachment['source_url'] ?? '') ?: ($attachment['url'] ?? '')),
                'mime_type' => sanitize_mime_type((string) ($attachment['mime_type'] ?? '')),
                'title' => (string) ($attachment['title'] ?? ''),
                'alt' => (string) ($attachment['alt'] ?? ''),
                'width' => max(0, (int) ($attachment['width'] ?? 0)),
                'height' => max(0, (int) ($attachment['height'] ?? 0)),
                'has_local_file' => !empty($attachment['has_local_file']),
            ],
        ],
    ];
}

function ll_tools_site_sync_record_natural_key(string $word_slug, string $recording_slug, array $recording_types): string {
    $recording_types = array_values(array_unique(array_filter(array_map('sanitize_title', $recording_types))));
    sort($recording_types);
    return 'word:' . sanitize_title($word_slug) . '|audio:' . sanitize_title($recording_slug) . '|types:' . implode(',', $recording_types);
}

function ll_tools_site_sync_word_categories(int $word_id, bool $ensure_sync_ids = true, int $wordset_id = 0): array {
    if ($word_id <= 0) {
        return [];
    }

    $terms = wp_get_post_terms($word_id, 'word-category');
    if (is_wp_error($terms)) {
        return [];
    }

    $categories = [];
    foreach ((array) $terms as $term) {
        if (!($term instanceof WP_Term)) {
            continue;
        }
        $owner_id = $wordset_id > 0 ? ll_tools_get_category_wordset_owner_id($term) : 0;
        if ($owner_id > 0 && $owner_id !== $wordset_id) {
            continue;
        }

        $categories[] = [
            'id' => (int) $term->term_id,
            'sync_id' => ll_tools_site_sync_get_or_create_term_uuid((int) $term->term_id, $ensure_sync_ids),
            'slug' => (string) $term->slug,
            'name' => (string) $term->name,
            'parent_slug' => '',
        ];
    }

    usort($categories, static function (array $a, array $b): int {
        return strcmp((string) ($a['slug'] ?? ''), (string) ($b['slug'] ?? ''));
    });

    return $categories;
}

function ll_tools_site_sync_snapshot_default_per_page(): int {
    $max_per_page = max(1, (int) apply_filters('ll_tools_site_sync_snapshot_max_per_page', 250));
    $per_page = (int) apply_filters('ll_tools_site_sync_snapshot_default_per_page', 100);
    return max(1, min($max_per_page, $per_page));
}

function ll_tools_site_sync_normalize_snapshot_args(array $args = []): array {
    $max_per_page = max(1, (int) apply_filters('ll_tools_site_sync_snapshot_max_per_page', 250));
    $limit = isset($args['limit']) ? (int) $args['limit'] : 0;
    $limit = $limit > 0
        ? min($limit, $max_per_page)
        : ll_tools_site_sync_snapshot_default_per_page();

    return [
        'include_media' => !array_key_exists('include_media', $args) || !empty($args['include_media']),
        'limit' => $limit,
        'offset' => isset($args['offset']) ? max(0, (int) $args['offset']) : 0,
    ];
}

function ll_tools_site_sync_collect_transcription_records(int $wordset_id, bool $ensure_sync_ids = true, array $args = []): array {
    $result = ll_tools_site_sync_collect_transcription_record_page($wordset_id, $ensure_sync_ids, $args);
    return (array) ($result['records'] ?? []);
}

/**
 * Query recording IDs that belong to words in one wordset without hydrating
 * every word in that wordset first.
 *
 * @return array{ids:int[],total:int}
 */
function ll_tools_site_sync_query_transcription_audio_ids(int $wordset_id, int $limit = 100, int $offset = 0): array {
    global $wpdb;

    if ($wordset_id <= 0) {
        return [
            'ids' => [],
            'total' => 0,
        ];
    }

    $limit = (int) ll_tools_site_sync_normalize_snapshot_args(['limit' => $limit])['limit'];
    $offset = max(0, $offset);
    $statuses = ['publish', 'draft', 'pending', 'private', 'future'];
    $status_placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
    $from_sql = "
        FROM {$wpdb->posts} AS sync_audio
        INNER JOIN {$wpdb->posts} AS sync_word
            ON sync_word.ID = sync_audio.post_parent
        INNER JOIN {$wpdb->term_relationships} AS sync_wordset_relationship
            ON sync_wordset_relationship.object_id = sync_word.ID
        INNER JOIN {$wpdb->term_taxonomy} AS sync_wordset_taxonomy
            ON sync_wordset_taxonomy.term_taxonomy_id = sync_wordset_relationship.term_taxonomy_id
    ";
    $where_sql = "
        WHERE sync_audio.post_type = %s
          AND sync_audio.post_status IN ({$status_placeholders})
          AND sync_word.post_type = %s
          AND sync_word.post_status IN ({$status_placeholders})
          AND sync_wordset_taxonomy.taxonomy = %s
          AND sync_wordset_taxonomy.term_id = %d
    ";
    $query_params = array_merge(
        ['word_audio'],
        $statuses,
        ['words'],
        $statuses,
        ['wordset', $wordset_id]
    );

    $ids_sql = "
        SELECT DISTINCT sync_audio.ID
        {$from_sql}
        {$where_sql}
        ORDER BY sync_audio.ID ASC
    ";
    $ids_params = $query_params;
    $ids_sql .= ' LIMIT %d OFFSET %d';
    $ids_params[] = $limit;
    $ids_params[] = $offset;

    $audio_ids = array_values(array_filter(array_map(
        'intval',
        (array) $wpdb->get_col($wpdb->prepare($ids_sql, $ids_params))
    ), static function (int $audio_id): bool {
        return $audio_id > 0;
    }));

    $count_sql = "
        SELECT COUNT(DISTINCT sync_audio.ID)
        {$from_sql}
        {$where_sql}
    ";
    $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $query_params));

    return [
        'ids' => $audio_ids,
        'total' => max(0, $total),
    ];
}

function ll_tools_site_sync_collect_transcription_record_page(int $wordset_id, bool $ensure_sync_ids = true, array $args = []): array {
    if ($wordset_id <= 0) {
        return [
            'records' => [],
            'total' => 0,
        ];
    }

    $snapshot_args = ll_tools_site_sync_normalize_snapshot_args($args);
    $limit = (int) $snapshot_args['limit'];
    $offset = (int) $snapshot_args['offset'];
    $include_media = !empty($snapshot_args['include_media']);

    $audio_page = ll_tools_site_sync_query_transcription_audio_ids($wordset_id, $limit, $offset);
    $audio_ids = array_values((array) ($audio_page['ids'] ?? []));
    $total_records = (int) ($audio_page['total'] ?? 0);
    if (empty($audio_ids)) {
        return [
            'records' => [],
            'total' => $total_records,
        ];
    }

    if (function_exists('_prime_post_caches')) {
        _prime_post_caches($audio_ids, true, true);
    }

    $audio_posts = array_values(array_filter(array_map('get_post', $audio_ids), static function ($audio_post): bool {
        return $audio_post instanceof WP_Post && $audio_post->post_type === 'word_audio';
    }));
    $word_ids = array_values(array_unique(array_filter(array_map(static function (WP_Post $audio_post): int {
        return (int) $audio_post->post_parent;
    }, $audio_posts), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (!empty($word_ids) && function_exists('_prime_post_caches')) {
        _prime_post_caches($word_ids, true, true);
    }

    $records = [];
    foreach ($audio_posts as $audio_post) {
        if (!($audio_post instanceof WP_Post)) {
            continue;
        }

        $word_id = (int) $audio_post->post_parent;
        if ($word_id <= 0) {
            continue;
        }

        $word_post = get_post($word_id);
        if (!($word_post instanceof WP_Post) || $word_post->post_type !== 'words') {
            continue;
        }

        $recording_types = wp_get_post_terms($audio_post->ID, 'recording_type', ['fields' => 'slugs']);
        $recording_types = is_wp_error($recording_types) ? [] : array_values(array_map('strval', (array) $recording_types));
        sort($recording_types);

        $values = ll_tools_site_sync_record_values((int) $audio_post->ID, $wordset_id);
        $word_sync_id = ll_tools_site_sync_get_or_create_post_uuid($word_id, $ensure_sync_ids);
        $sync_id = ll_tools_site_sync_get_or_create_post_uuid((int) $audio_post->ID, $ensure_sync_ids);
        $word_slug = (string) $word_post->post_name;
        $recording_slug = (string) $audio_post->post_name;
        $word_translation = (string) get_post_meta($word_id, 'word_translation', true);
        $word_english_meaning = (string) get_post_meta($word_id, 'word_english_meaning', true);

        $record = [
            'record_type' => 'word_audio_transcription',
            'sync_id' => $sync_id,
            'natural_key' => ll_tools_site_sync_record_natural_key($word_slug, $recording_slug, $recording_types),
            'word' => [
                'id' => $word_id,
                'sync_id' => $word_sync_id,
                'slug' => $word_slug,
                'title' => get_the_title($word_id),
                'status' => (string) $word_post->post_status,
                'word_translation' => $word_translation,
                'word_english_meaning' => $word_english_meaning,
                'categories' => ll_tools_site_sync_word_categories($word_id, $ensure_sync_ids, $wordset_id),
            ],
            'recording' => [
                'id' => (int) $audio_post->ID,
                'slug' => $recording_slug,
                'title' => get_the_title((int) $audio_post->ID),
                'types' => $recording_types,
            ],
            'values' => $values,
            'value_hash' => ll_tools_site_sync_value_hash($values),
        ];
        if ($include_media) {
            $record['media'] = ll_tools_site_sync_record_media((int) $audio_post->ID, $word_id, $ensure_sync_ids);
        }

        $records[] = $record;
    }

    usort($records, static function (array $a, array $b): int {
        $a_key = (string) ($a['natural_key'] ?? '');
        $b_key = (string) ($b['natural_key'] ?? '');
        if ($a_key === $b_key) {
            return (int) (($a['recording']['id'] ?? 0) <=> ($b['recording']['id'] ?? 0));
        }
        return strcmp($a_key, $b_key);
    });

    return [
        'records' => $records,
        'total' => $total_records,
    ];
}

/**
 * Collect category IDs used by words in one wordset without hydrating word IDs.
 *
 * @return int[]
 */
function ll_tools_site_sync_collect_wordset_category_ids(int $wordset_id): array {
    if ($wordset_id <= 0 || !function_exists('ll_tools_get_word_category_ids_for_wordset_posts')) {
        return [];
    }

    return ll_tools_get_word_category_ids_for_wordset_posts(
        $wordset_id,
        ['words'],
        ['publish', 'draft', 'pending', 'private', 'future']
    );
}

function ll_tools_site_sync_collect_wordset_category_records(int $wordset_id, bool $ensure_sync_ids = true): array {
    $category_ids = ll_tools_site_sync_collect_wordset_category_ids($wordset_id);
    if (empty($category_ids)) {
        return [];
    }

    $terms = get_terms([
        'taxonomy' => 'word-category',
        'hide_empty' => false,
        'include' => $category_ids,
    ]);
    if (is_wp_error($terms) || empty($terms)) {
        return [];
    }

    $records = [];
    foreach ((array) $terms as $term) {
        if (!($term instanceof WP_Term)) {
            continue;
        }

        $owner_id = ll_tools_get_category_wordset_owner_id($term);
        if ($owner_id > 0 && $owner_id !== $wordset_id) {
            continue;
        }
        $config = function_exists('ll_tools_get_category_quiz_config')
            ? (array) ll_tools_get_category_quiz_config($term)
            : [];

        $records[] = [
            'id' => (int) $term->term_id,
            'sync_id' => ll_tools_site_sync_get_or_create_term_uuid((int) $term->term_id, $ensure_sync_ids),
            'slug' => (string) $term->slug,
            'name' => (string) $term->name,
            'display_name' => function_exists('ll_tools_get_category_display_name')
                ? (string) ll_tools_get_category_display_name($term, ['wordset_ids' => [$wordset_id]])
                : (string) $term->name,
            'parent_id' => 0,
            'parent_slug' => '',
            'term_count' => (int) $term->count,
            'quiz_config' => $config,
            'can_generate_quiz' => function_exists('ll_can_category_generate_quiz')
                ? (bool) ll_can_category_generate_quiz($term, defined('LL_TOOLS_MIN_WORDS_PER_QUIZ') ? (int) LL_TOOLS_MIN_WORDS_PER_QUIZ : 5, [$wordset_id])
                : false,
        ];
    }

    usort($records, static function (array $left, array $right): int {
        return strnatcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
    });

    return $records;
}

function ll_tools_site_sync_wordset_metadata_payload(int $wordset_id, bool $ensure_sync_ids = true): array {
    $category_records = ll_tools_site_sync_collect_wordset_category_records($wordset_id, $ensure_sync_ids);
    $category_ids = array_values(array_map('intval', wp_list_pluck($category_records, 'id')));

    $ordering_mode = function_exists('ll_tools_wordset_get_category_ordering_mode')
        ? (string) ll_tools_wordset_get_category_ordering_mode($wordset_id)
        : '';
    $manual_order_ids = (!empty($category_ids) && function_exists('ll_tools_wordset_get_category_manual_order'))
        ? ll_tools_wordset_get_category_manual_order($wordset_id, $category_ids)
        : [];
    $ordered_category_ids = (!empty($category_ids) && function_exists('ll_tools_wordset_sort_category_ids'))
        ? ll_tools_wordset_sort_category_ids($category_ids, $wordset_id)
        : $category_ids;
    $prereq_map = (!empty($category_ids) && function_exists('ll_tools_wordset_get_category_prereq_map'))
        ? ll_tools_wordset_get_category_prereq_map($wordset_id, $category_ids)
        : [];
    $prereq_level_info = (!empty($category_ids) && function_exists('ll_tools_wordset_get_prereq_level_info'))
        ? ll_tools_wordset_get_prereq_level_info($wordset_id, $category_ids)
        : [];

    $prereq_rows = [];
    foreach ($category_ids as $category_id) {
        $prereq_rows[] = [
            'category_id' => (int) $category_id,
            'prerequisite_category_ids' => array_values(array_map('intval', (array) ($prereq_map[$category_id] ?? []))),
        ];
    }

    return [
        'settings' => [
            'visibility' => function_exists('ll_tools_get_wordset_visibility')
                ? (string) ll_tools_get_wordset_visibility($wordset_id)
                : '',
            'target_language' => function_exists('ll_tools_get_wordset_target_language')
                ? (string) ll_tools_get_wordset_target_language([$wordset_id], true)
                : '',
            'translation_language' => function_exists('ll_tools_get_wordset_translation_language')
                ? (string) ll_tools_get_wordset_translation_language([$wordset_id], true)
                : '',
            'word_title_language_role' => function_exists('ll_tools_get_wordset_title_language_role')
                ? (string) ll_tools_get_wordset_title_language_role([$wordset_id], true)
                : '',
            'recording_transcription_mode' => function_exists('ll_tools_get_wordset_recording_transcription_mode')
                ? (string) ll_tools_get_wordset_recording_transcription_mode([$wordset_id], true)
                : '',
            'category_translation_enabled' => function_exists('ll_tools_is_wordset_category_translation_enabled')
                ? (bool) ll_tools_is_wordset_category_translation_enabled([$wordset_id], true)
                : false,
            'category_translation_source' => function_exists('ll_tools_get_wordset_category_translation_source')
                ? (string) ll_tools_get_wordset_category_translation_source([$wordset_id], true)
                : '',
            'dictionary_close_match_groups' => function_exists('ll_tools_get_wordset_dictionary_close_match_groups')
                ? ll_tools_get_wordset_dictionary_close_match_groups([$wordset_id])
                : [],
            'dictionary_optional_apostrophes' => function_exists('ll_tools_is_wordset_dictionary_apostrophe_optional')
                ? (bool) ll_tools_is_wordset_dictionary_apostrophe_optional([$wordset_id])
                : false,
            'gender_enabled' => function_exists('ll_tools_wordset_has_grammatical_gender')
                ? (bool) ll_tools_wordset_has_grammatical_gender($wordset_id)
                : false,
            'plurality_enabled' => function_exists('ll_tools_wordset_has_plurality')
                ? (bool) ll_tools_wordset_has_plurality($wordset_id)
                : false,
            'verb_tense_enabled' => function_exists('ll_tools_wordset_has_verb_tense')
                ? (bool) ll_tools_wordset_has_verb_tense($wordset_id)
                : false,
            'verb_tense_options' => function_exists('ll_tools_wordset_get_verb_tense_options')
                ? ll_tools_wordset_get_verb_tense_options($wordset_id)
                : [],
            'verb_mood_enabled' => function_exists('ll_tools_wordset_has_verb_mood')
                ? (bool) ll_tools_wordset_has_verb_mood($wordset_id)
                : false,
            'verb_mood_options' => function_exists('ll_tools_wordset_get_verb_mood_options')
                ? ll_tools_wordset_get_verb_mood_options($wordset_id)
                : [],
        ],
        'category_ordering' => [
            'mode' => $ordering_mode,
            'category_ids' => $category_ids,
            'ordered_category_ids' => array_values(array_map('intval', $ordered_category_ids)),
            'manual_order_ids' => array_values(array_map('intval', $manual_order_ids)),
            'prerequisites' => $prereq_rows,
            'prereq_level_info' => $prereq_level_info,
        ],
        'categories' => $category_records,
    ];
}

function ll_tools_site_sync_collect_audio_records_for_words(array $word_ids, int $wordset_id, bool $ensure_sync_ids = true, bool $include_media = true): array {
    $word_ids = array_values(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    }));
    if (empty($word_ids)) {
        return [];
    }

    $audio_posts = get_posts([
        'post_type' => 'word_audio',
        'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
        'post_parent__in' => $word_ids,
        'posts_per_page' => -1,
        'orderby' => 'ID',
        'order' => 'ASC',
        'suppress_filters' => true,
    ]);
    if (empty($audio_posts)) {
        return [];
    }

    $audio_ids = array_values(array_filter(array_map(static function ($audio_post): int {
        return $audio_post instanceof WP_Post ? (int) $audio_post->ID : 0;
    }, (array) $audio_posts), static function (int $audio_id): bool {
        return $audio_id > 0;
    }));

    update_meta_cache('post', $audio_ids);

    $recording_types_by_audio = [];
    $recording_terms = wp_get_object_terms($audio_ids, 'recording_type', ['fields' => 'all_with_object_id']);
    if (!is_wp_error($recording_terms) && !empty($recording_terms)) {
        foreach ((array) $recording_terms as $term) {
            $audio_id = isset($term->object_id) ? (int) $term->object_id : 0;
            if ($audio_id <= 0 || empty($term->slug)) {
                continue;
            }
            $recording_types_by_audio[$audio_id][(string) $term->slug] = true;
        }
    }

    $records_by_word = [];
    foreach ((array) $audio_posts as $audio_post) {
        if (!($audio_post instanceof WP_Post)) {
            continue;
        }

        $audio_id = (int) $audio_post->ID;
        $word_id = (int) $audio_post->post_parent;
        if ($audio_id <= 0 || $word_id <= 0) {
            continue;
        }

        $types = array_keys($recording_types_by_audio[$audio_id] ?? []);
        sort($types);

        $record = [
            'id' => $audio_id,
            'sync_id' => ll_tools_site_sync_get_or_create_post_uuid($audio_id, $ensure_sync_ids),
            'slug' => (string) $audio_post->post_name,
            'title' => get_the_title($audio_id),
            'status' => (string) $audio_post->post_status,
            'modified_gmt' => (string) $audio_post->post_modified_gmt,
            'types' => $types,
            'values' => ll_tools_site_sync_record_values($audio_id, $wordset_id),
        ];
        if ($include_media) {
            $record['media'] = [
                'audio' => ll_tools_site_sync_audio_media($audio_id),
            ];
        }

        $records_by_word[$word_id][] = $record;
    }

    return $records_by_word;
}

function ll_tools_site_sync_audio_summary(array $audio_records): array {
    $type_counts = [];
    $published_count = 0;
    $review_count = 0;

    foreach ($audio_records as $record) {
        if (!is_array($record)) {
            continue;
        }
        if ((string) ($record['status'] ?? '') === 'publish') {
            $published_count++;
        }
        if (!empty($record['values']['needs_review'])) {
            $review_count++;
        }
        foreach ((array) ($record['types'] ?? []) as $type) {
            $type = sanitize_key((string) $type);
            if ($type === '') {
                continue;
            }
            $type_counts[$type] = ($type_counts[$type] ?? 0) + 1;
        }
    }
    ksort($type_counts);

    return [
        'record_count' => count($audio_records),
        'published_count' => $published_count,
        'review_count' => $review_count,
        'type_counts' => $type_counts,
    ];
}

function ll_tools_site_sync_build_metadata_record(int $wordset_id, int $word_id, array $row, array $audio_records, bool $ensure_sync_ids = true, bool $include_media = true): array {
    $word_post = get_post($word_id);
    if (!($word_post instanceof WP_Post) || $word_post->post_type !== 'words') {
        return [];
    }

    $word_sync_id = ll_tools_site_sync_get_or_create_post_uuid($word_id, $ensure_sync_ids);
    $word_slug = (string) $word_post->post_name;

    $record = [
        'record_type' => 'word_metadata',
        'sync_id' => $word_sync_id,
        'natural_key' => 'word:' . sanitize_title($word_slug),
        'word' => [
            'id' => $word_id,
            'sync_id' => $word_sync_id,
            'slug' => $word_slug,
            'title' => get_the_title($word_id),
            'status' => (string) $word_post->post_status,
            'modified_gmt' => (string) $word_post->post_modified_gmt,
        ],
        'values' => [
            'word_target_text' => function_exists('ll_tools_get_word_target_text')
                ? (string) ll_tools_get_word_target_text($word_id, true)
                : (string) ($row['word_text'] ?? ''),
            'word_text' => (string) ($row['word_text'] ?? ''),
            'word_translation' => (string) ($row['word_translation'] ?? ''),
            'word_english_meaning' => (string) ($row['word_english_meaning'] ?? ''),
            'default_translation_locale' => function_exists('ll_tools_get_default_translation_locale_for_word')
                ? ll_tools_get_default_translation_locale_for_word($word_id)
                : '',
            'word_translations' => function_exists('ll_tools_get_effective_word_translation_map')
                ? ll_tools_get_effective_word_translation_map($word_id)
                : [],
            'word_note' => (string) (($row['word_note'] ?? '') !== '' ? $row['word_note'] : get_post_meta($word_id, 'word_note', true)),
            'dictionary_entry' => [
                'id' => (int) ($row['dictionary_entry_id'] ?? 0),
                'title' => (string) ($row['dictionary_entry_title'] ?? ''),
            ],
            'part_of_speech' => [
                'slug' => (string) ($row['part_of_speech'] ?? ''),
                'label' => (string) ($row['part_of_speech_label'] ?? ''),
            ],
            'grammatical_gender' => [
                'value' => (string) ($row['grammatical_gender'] ?? ''),
                'label' => (string) ($row['grammatical_gender_label'] ?? ''),
            ],
            'grammatical_plurality' => [
                'value' => (string) ($row['grammatical_plurality'] ?? ''),
                'label' => (string) ($row['grammatical_plurality_label'] ?? ''),
            ],
            'verb_tense' => [
                'value' => (string) ($row['verb_tense'] ?? ''),
                'label' => (string) ($row['verb_tense_label'] ?? ''),
            ],
            'verb_mood' => [
                'value' => (string) ($row['verb_mood'] ?? ''),
                'label' => (string) ($row['verb_mood_label'] ?? ''),
            ],
            'missing_flags' => (array) ($row['missing_flags'] ?? []),
            'missing_fields' => array_values(array_map('strval', (array) ($row['missing_fields'] ?? []))),
            'missing_count' => (int) ($row['missing_count'] ?? 0),
            'has_missing' => !empty($row['has_missing']),
        ],
        'categories' => ll_tools_site_sync_word_categories($word_id, $ensure_sync_ids, $wordset_id),
        'audio' => [
            'summary' => ll_tools_site_sync_audio_summary($audio_records),
            'records' => array_values($audio_records),
        ],
    ];

    if ($include_media) {
        $record['media'] = [
            'word_image' => ll_tools_site_sync_word_image_media($word_id, $ensure_sync_ids),
        ];
    }

    return $record;
}

function ll_tools_site_sync_collect_metadata_record_page(int $wordset_id, bool $ensure_sync_ids = true, array $args = []): array {
    if ($wordset_id <= 0) {
        return [
            'records' => [],
            'total' => 0,
        ];
    }

    $snapshot_args = ll_tools_site_sync_normalize_snapshot_args($args);
    $limit = (int) $snapshot_args['limit'];
    $offset = (int) $snapshot_args['offset'];
    $include_media = !empty($snapshot_args['include_media']);

    $word_query_args = [
        'post_type' => 'words',
        'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
        'posts_per_page' => $limit,
        'fields' => 'ids',
        'orderby' => 'ID',
        'order' => 'ASC',
        'no_found_rows' => false,
        'tax_query' => [
            [
                'taxonomy' => 'wordset',
                'field' => 'term_id',
                'terms' => [$wordset_id],
            ],
        ],
    ];
    if ($offset > 0) {
        $word_query_args['offset'] = $offset;
    }

    $word_query = new WP_Query($word_query_args);
    $word_ids = array_values(array_filter(array_map('intval', (array) $word_query->posts), static function (int $word_id): bool {
        return $word_id > 0;
    }));
    $total_records = (int) $word_query->found_posts;
    if (empty($word_ids)) {
        return [
            'records' => [],
            'total' => $total_records,
        ];
    }

    update_meta_cache('post', $word_ids);

    $rows = function_exists('ll_tools_cli_get_word_rows')
        ? ll_tools_cli_get_word_rows($wordset_id, $word_ids)
        : [];
    $rows_by_word_id = [];
    foreach ((array) $rows as $row) {
        $row_word_id = (int) ($row['word_id'] ?? 0);
        if ($row_word_id > 0) {
            $rows_by_word_id[$row_word_id] = (array) $row;
        }
    }

    $audio_records_by_word = ll_tools_site_sync_collect_audio_records_for_words($word_ids, $wordset_id, $ensure_sync_ids, $include_media);

    $records = [];
    foreach ($word_ids as $word_id) {
        $record = ll_tools_site_sync_build_metadata_record(
            $wordset_id,
            $word_id,
            (array) ($rows_by_word_id[$word_id] ?? []),
            (array) ($audio_records_by_word[$word_id] ?? []),
            $ensure_sync_ids,
            $include_media
        );
        if (!empty($record)) {
            $records[] = $record;
        }
    }

    return [
        'records' => $records,
        'total' => $total_records,
    ];
}

function ll_tools_site_sync_build_snapshot(int $wordset_id, string $surface = 'transcriptions', bool $ensure_sync_ids = true, array $args = []) {
    return ll_tools_with_complete_source_reads(
        static function () use ($wordset_id, $surface, $ensure_sync_ids, $args) {
            return ll_tools_site_sync_read_snapshot_page($wordset_id, $surface, $ensure_sync_ids, $args);
        },
        static function () {
            return new WP_Error('ll_tools_site_sync_snapshot_read_failed', __('The request failed. Please try again.', 'll-tools-text-domain'), ['status' => 503]);
        }
    );
}

function ll_tools_site_sync_read_snapshot_page(int $wordset_id, string $surface, bool $ensure_sync_ids, array $args) {
    $surface = ll_tools_site_sync_normalize_surface($surface);
    $wordset = get_term($wordset_id, 'wordset');
    if (!($wordset instanceof WP_Term) || is_wp_error($wordset)) {
        return new WP_Error(
            'll_tools_site_sync_invalid_wordset',
            __('Select a valid word set for site sync.', 'll-tools-text-domain')
        );
    }

    $records = [];
    $total_records = 0;
    $snapshot_args = ll_tools_site_sync_normalize_snapshot_args($args);
    $wordset_metadata = null;
    if ($surface === 'transcriptions') {
        $record_page = ll_tools_site_sync_collect_transcription_record_page($wordset_id, $ensure_sync_ids, $snapshot_args);
        $records = (array) ($record_page['records'] ?? []);
        $total_records = (int) ($record_page['total'] ?? count($records));
    } elseif ($surface === 'metadata') {
        $record_page = ll_tools_site_sync_collect_metadata_record_page($wordset_id, $ensure_sync_ids, $snapshot_args);
        $records = (array) ($record_page['records'] ?? []);
        $total_records = (int) ($record_page['total'] ?? count($records));
        $wordset_metadata = ll_tools_site_sync_wordset_metadata_payload($wordset_id, $ensure_sync_ids);
    }

    $snapshot = [
        'schema_version' => LL_TOOLS_SITE_SYNC_SCHEMA_VERSION,
        'surface' => $surface,
        'generated_at_gmt' => gmdate('c'),
        'site_url' => home_url('/'),
        'plugin_version' => defined('LL_TOOLS_VERSION') ? LL_TOOLS_VERSION : '',
        'wordset' => [
            'id' => (int) $wordset->term_id,
            'sync_id' => ll_tools_site_sync_get_or_create_term_uuid((int) $wordset->term_id, $ensure_sync_ids),
            'slug' => (string) $wordset->slug,
            'name' => (string) $wordset->name,
        ],
        'record_count' => $total_records,
        'records_returned' => count($records),
        'include_media' => !empty($snapshot_args['include_media']),
        'records' => $records,
    ];

    if (is_array($wordset_metadata)) {
        $snapshot['wordset_metadata'] = $wordset_metadata;
    }

    $next_offset = (int) $snapshot_args['offset'] + count($records);
    $snapshot['pagination'] = [
        'limit' => (int) $snapshot_args['limit'],
        'offset' => (int) $snapshot_args['offset'],
        'returned_count' => count($records),
        'total_count' => $total_records,
        'has_more' => $next_offset < $total_records,
        'next_offset' => $next_offset < $total_records ? $next_offset : null,
    ];

    return $snapshot;
}

/**
 * Build a complete snapshot for an explicit admin comparison while keeping
 * every database hydration bounded to the configured snapshot page size.
 *
 * @return array<string,mixed>|WP_Error
 */
function ll_tools_site_sync_build_complete_snapshot(int $wordset_id, string $surface = 'transcriptions', bool $ensure_sync_ids = true, array $args = []) {
    $snapshot_args = ll_tools_site_sync_normalize_snapshot_args($args);
    $snapshot_args['offset'] = 0;

    $snapshot = ll_tools_site_sync_build_snapshot($wordset_id, $surface, $ensure_sync_ids, $snapshot_args);
    if (is_wp_error($snapshot)) {
        return $snapshot;
    }

    $records = array_values((array) ($snapshot['records'] ?? []));
    $expected_total = (int) ($snapshot['record_count'] ?? count($records));
    $pagination = (array) ($snapshot['pagination'] ?? []);

    while (!empty($pagination['has_more'])) {
        $current_offset = (int) ($pagination['offset'] ?? 0);
        $next_offset = isset($pagination['next_offset']) ? (int) $pagination['next_offset'] : 0;
        if ($next_offset <= $current_offset) {
            return new WP_Error(
                'll_tools_site_sync_snapshot_paging_failed',
                __('The request failed. Please try again.', 'll-tools-text-domain')
            );
        }

        $snapshot_args['offset'] = $next_offset;
        $page = ll_tools_site_sync_build_snapshot($wordset_id, $surface, $ensure_sync_ids, $snapshot_args);
        if (is_wp_error($page)) {
            return $page;
        }

        if ((int) ($page['record_count'] ?? -1) !== $expected_total) {
            return new WP_Error(
                'll_tools_site_sync_snapshot_changed_during_read',
                __('The request failed. Please try again.', 'll-tools-text-domain')
            );
        }

        $page_records = array_values((array) ($page['records'] ?? []));
        if (empty($page_records)) {
            return new WP_Error(
                'll_tools_site_sync_snapshot_paging_failed',
                __('The request failed. Please try again.', 'll-tools-text-domain')
            );
        }

        foreach ($page_records as $page_record) {
            $records[] = $page_record;
        }
        $pagination = (array) ($page['pagination'] ?? []);
    }

    if (count($records) !== $expected_total) {
        return new WP_Error(
            'll_tools_site_sync_snapshot_changed_during_read',
            __('The request failed. Please try again.', 'll-tools-text-domain')
        );
    }

    $snapshot['records'] = $records;
    $snapshot['record_count'] = $expected_total;
    $snapshot['records_returned'] = count($records);
    unset($snapshot['pagination']);

    return $snapshot;
}

function ll_tools_site_sync_record_lookup_key(array $record): string {
    $sync_id = trim((string) ($record['sync_id'] ?? ''));
    if ($sync_id !== '') {
        return 'sync:' . $sync_id;
    }

    $natural_key = trim((string) ($record['natural_key'] ?? ''));
    return $natural_key !== '' ? 'natural:' . $natural_key : '';
}

function ll_tools_site_sync_index_snapshot(array $snapshot): array {
    $index = [
        'by_sync_id' => [],
        'by_natural_key' => [],
        'records' => [],
    ];

    foreach ((array) ($snapshot['records'] ?? []) as $record) {
        if (!is_array($record)) {
            continue;
        }

        $record['values'] = ll_tools_site_sync_normalize_record_values((array) ($record['values'] ?? []));
        $record['media'] = ll_tools_site_sync_normalize_record_media((array) ($record['media'] ?? []));
        $lookup_key = ll_tools_site_sync_record_lookup_key($record);
        if ($lookup_key !== '') {
            $index['records'][$lookup_key] = $record;
        }

        $sync_id = trim((string) ($record['sync_id'] ?? ''));
        if ($sync_id !== '') {
            $index['by_sync_id'][$sync_id] = $record;
        }

        $natural_key = trim((string) ($record['natural_key'] ?? ''));
        if ($natural_key !== '') {
            $index['by_natural_key'][$natural_key] = $record;
        }
    }

    return $index;
}

function ll_tools_site_sync_find_matching_record(array $record, array $index): ?array {
    $sync_id = trim((string) ($record['sync_id'] ?? ''));
    if ($sync_id !== '' && isset($index['by_sync_id'][$sync_id]) && is_array($index['by_sync_id'][$sync_id])) {
        return $index['by_sync_id'][$sync_id];
    }

    $natural_key = trim((string) ($record['natural_key'] ?? ''));
    if ($natural_key !== '' && isset($index['by_natural_key'][$natural_key]) && is_array($index['by_natural_key'][$natural_key])) {
        return $index['by_natural_key'][$natural_key];
    }

    return null;
}

function ll_tools_site_sync_is_list_array($value): bool {
    if (!is_array($value)) {
        return false;
    }

    foreach ($value as $key => $_item) {
        if (!is_int($key)) {
            return false;
        }
    }

    return true;
}

function ll_tools_site_sync_normalize_assoc_for_compare($value) {
    if (is_array($value)) {
        $normalized = [];
        foreach ($value as $key => $item) {
            $normalized[(string) $key] = ll_tools_site_sync_normalize_assoc_for_compare($item);
        }
        ksort($normalized, SORT_NATURAL);
        return $normalized;
    }

    if (is_bool($value)) {
        return $value ? '1' : '0';
    }

    return is_scalar($value) ? (string) $value : '';
}

function ll_tools_site_sync_values_equal($a, $b): bool {
    if (is_array($a) || is_array($b)) {
        if (!ll_tools_site_sync_is_list_array($a) || !ll_tools_site_sync_is_list_array($b)) {
            return ll_tools_site_sync_normalize_assoc_for_compare($a)
                === ll_tools_site_sync_normalize_assoc_for_compare($b);
        }

        $a = array_values(array_map('strval', (array) $a));
        $b = array_values(array_map('strval', (array) $b));
        sort($a);
        sort($b);
        return $a === $b;
    }

    if (is_bool($a) || is_bool($b)) {
        return (bool) $a === (bool) $b;
    }

    return (string) $a === (string) $b;
}

function ll_tools_site_sync_build_conflict_note(array $conflict): string {
    $field = (string) ($conflict['field'] ?? '');
    $word_title = (string) ($conflict['word_title'] ?? '');
    $recording_title = (string) ($conflict['recording_title'] ?? '');
    $live_value = $conflict['remote_value'] ?? '';
    $staging_value = $conflict['local_value'] ?? '';
    $base_value = $conflict['base_value'] ?? '';

    $format_value = static function ($value): string {
        if (is_array($value)) {
            return implode(', ', array_map('strval', $value));
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        return (string) $value;
    };

    $note = sprintf(
        /* translators: 1: field key, 2: word title, 3: recording title */
        __('Site sync conflict for %1$s on "%2$s" / "%3$s".', 'll-tools-text-domain'),
        $field,
        $word_title,
        $recording_title
    );

    return $note . "\n\n"
        . __('Live value:', 'll-tools-text-domain') . "\n" . $format_value($live_value) . "\n\n"
        . __('Staging value:', 'll-tools-text-domain') . "\n" . $format_value($staging_value) . "\n\n"
        . __('Last pulled value:', 'll-tools-text-domain') . "\n" . $format_value($base_value);
}

function ll_tools_site_sync_conflict_review_update_already_applied(array $remote_values, array $review_update): bool {
    $remote_values = ll_tools_site_sync_normalize_record_values($remote_values);
    $expected_values = ll_tools_site_sync_normalize_record_values([
        'needs_review' => true,
        'review_fields' => $review_update['review_fields'] ?? [],
        'review_note' => (string) ($review_update['review_note'] ?? ''),
    ]);

    return (bool) ($remote_values['needs_review'] ?? false) === true
        && ll_tools_site_sync_values_equal($remote_values['review_fields'] ?? [], $expected_values['review_fields'] ?? [])
        && (string) ($remote_values['review_note'] ?? '') === (string) ($expected_values['review_note'] ?? '');
}

function ll_tools_site_sync_plan_empty(string $direction, array $local_snapshot, array $remote_snapshot, array $base_snapshot): array {
    return [
        'direction' => $direction,
        'surface' => ll_tools_site_sync_normalize_surface((string) ($local_snapshot['surface'] ?? $remote_snapshot['surface'] ?? 'transcriptions')),
        'generated_at_gmt' => gmdate('c'),
        'local_wordset' => $local_snapshot['wordset'] ?? [],
        'remote_wordset' => $remote_snapshot['wordset'] ?? [],
        'has_base_snapshot' => !empty($base_snapshot['records']),
        'actions' => [],
        'conflicts' => [],
        'skipped' => [],
        'remote_updates' => [],
        'conflict_review_updates' => [],
        'stats' => [
            'records_checked' => 0,
            'fields_checked' => 0,
            'fields_to_apply' => 0,
            'media_refs_to_apply' => 0,
            'words_to_create' => 0,
            'records_to_create' => 0,
            'conflicts' => 0,
            'skipped' => 0,
        ],
    ];
}

function ll_tools_site_sync_build_push_plan(array $local_snapshot, array $remote_snapshot, array $base_snapshot = []): array {
    $plan = ll_tools_site_sync_plan_empty('push', $local_snapshot, $remote_snapshot, $base_snapshot);
    $local_index = ll_tools_site_sync_index_snapshot($local_snapshot);
    $remote_index = ll_tools_site_sync_index_snapshot($remote_snapshot);
    $base_index = ll_tools_site_sync_index_snapshot($base_snapshot);
    $seen_remote_keys = [];

    foreach ((array) ($local_snapshot['records'] ?? []) as $local_record) {
        if (!is_array($local_record)) {
            continue;
        }

        $plan['stats']['records_checked']++;
        $remote_record = ll_tools_site_sync_find_matching_record($local_record, $remote_index);
        if ($remote_record === null) {
            $plan['skipped'][] = [
                'reason' => 'missing_remote_record',
                'record' => $local_record,
            ];
            $plan['stats']['skipped']++;
            continue;
        }

        $remote_key = ll_tools_site_sync_record_lookup_key($remote_record);
        if ($remote_key !== '') {
            $seen_remote_keys[$remote_key] = true;
        }

        $base_record = ll_tools_site_sync_find_matching_record($local_record, $base_index);
        if ($base_record === null) {
            $plan['skipped'][] = [
                'reason' => 'missing_base_record',
                'record' => $local_record,
                'remote_record' => $remote_record,
            ];
            $plan['stats']['skipped']++;
            continue;
        }

        $local_values = ll_tools_site_sync_normalize_record_values((array) ($local_record['values'] ?? []));
        $remote_values = ll_tools_site_sync_normalize_record_values((array) ($remote_record['values'] ?? []));
        $base_values = ll_tools_site_sync_normalize_record_values((array) ($base_record['values'] ?? []));
        $push_fields = [];
        $conflict_fields = [];

        foreach (ll_tools_site_sync_transcription_value_keys() as $field) {
            $plan['stats']['fields_checked']++;
            $local_value = $local_values[$field] ?? '';
            $remote_value = $remote_values[$field] ?? '';
            $base_value = $base_values[$field] ?? '';

            if (ll_tools_site_sync_values_equal($local_value, $remote_value)) {
                continue;
            }

            $local_changed = !ll_tools_site_sync_values_equal($local_value, $base_value);
            $remote_changed = !ll_tools_site_sync_values_equal($remote_value, $base_value);

            if ($local_changed && !$remote_changed) {
                $push_fields[$field] = $local_value;
                continue;
            }

            if ($local_changed && $remote_changed) {
                $conflict = [
                    'field' => $field,
                    'local_value' => $local_value,
                    'remote_value' => $remote_value,
                    'base_value' => $base_value,
                    'word_title' => (string) (($local_record['word']['title'] ?? '') ?: ($remote_record['word']['title'] ?? '')),
                    'recording_title' => (string) (($local_record['recording']['title'] ?? '') ?: ($remote_record['recording']['title'] ?? '')),
                    'local_record' => $local_record,
                    'remote_record' => $remote_record,
                ];
                $conflict_fields[] = $conflict;
                $plan['conflicts'][] = $conflict;
            }
        }

        if (!empty($push_fields)) {
            $update = ['recording_id' => (int) ($remote_record['recording']['id'] ?? 0)];
            foreach ($push_fields as $field => $value) {
                if (in_array($field, ['recording_text', 'recording_translation', 'recording_ipa'], true)) {
                    $update[$field] = $value;
                }
            }
            if (array_key_exists('needs_review', $push_fields) || array_key_exists('review_fields', $push_fields) || array_key_exists('review_note', $push_fields)) {
                $update['needs_review'] = (bool) $local_values['needs_review'];
                $update['review_fields'] = (array) $local_values['review_fields'];
                $update['review_note'] = (string) $local_values['review_note'];
            }

            $plan['actions'][] = [
                'type' => 'push',
                'fields' => array_keys($push_fields),
                'local_record' => $local_record,
                'remote_record' => $remote_record,
            ];
            $plan['remote_updates'][] = $update;
            $plan['stats']['fields_to_apply'] += count($push_fields);
        }

        $conflicting_keys = array_column($conflict_fields, 'field');
        // Flagging replaces the review fields and note. Keep a conflict in those
        // fields available for the explicit local/live resolution actions.
        if ($conflict_fields && !array_intersect($conflicting_keys, ['needs_review', 'review_fields', 'review_note'])) {
            $review_fields = array_map(static fn(string $field): string =>
                $field === 'recording_translation' ? 'recording_text' : $field, $conflicting_keys);
            $review_update = [
                'recording_id' => (int) ($remote_record['recording']['id'] ?? 0),
                'needs_review' => true,
                'review_fields' => ll_tools_site_sync_normalize_review_fields($review_fields),
                'review_note' => implode("\n\n", array_map('ll_tools_site_sync_build_conflict_note', $conflict_fields)),
            ];
            if (!ll_tools_site_sync_conflict_review_update_already_applied($remote_values, $review_update)) {
                $plan['conflict_review_updates'][] = $review_update;
            }
        }
    }

    foreach ((array) ($remote_snapshot['records'] ?? []) as $remote_record) {
        if (!is_array($remote_record)) {
            continue;
        }
        $remote_key = ll_tools_site_sync_record_lookup_key($remote_record);
        if ($remote_key !== '' && isset($seen_remote_keys[$remote_key])) {
            continue;
        }
        if (ll_tools_site_sync_find_matching_record($remote_record, $local_index) === null) {
            $plan['skipped'][] = [
                'reason' => 'missing_local_record',
                'remote_record' => $remote_record,
            ];
            $plan['stats']['skipped']++;
        }
    }

    $plan['stats']['conflicts'] = count($plan['conflicts']);
    return $plan;
}

function ll_tools_site_sync_build_media_pull_fields(array $local_record, array $remote_record): array {
    $local_media = ll_tools_site_sync_normalize_record_media((array) ($local_record['media'] ?? []));
    $remote_media = ll_tools_site_sync_normalize_record_media((array) ($remote_record['media'] ?? []));
    $fields = [];

    $remote_audio_url = (string) ($remote_media['audio']['url'] ?? '');
    if ($remote_audio_url !== '' && empty($local_media['audio']['has_local_file'])) {
        $local_audio_url = (string) (($local_media['audio']['url'] ?? '') ?: ($local_media['audio']['path'] ?? ''));
        if ($local_audio_url === '' || !ll_tools_site_sync_urls_equal($local_audio_url, $remote_audio_url)) {
            $fields[] = 'audio_file_path';
        }
    }

    $remote_attachment = (array) ($remote_media['word_image']['attachment'] ?? []);
    $remote_image_url = (string) (($remote_attachment['source_url'] ?? '') ?: ($remote_attachment['url'] ?? ''));
    if ($remote_image_url !== '' && empty($local_media['word_image']['attachment']['has_local_file'])) {
        $local_attachment = (array) ($local_media['word_image']['attachment'] ?? []);
        $local_image_url = (string) (($local_attachment['source_url'] ?? '') ?: ($local_attachment['url'] ?? ''));
        $local_word_image_id = (int) ($local_media['word_image']['id'] ?? 0);
        if ($local_word_image_id <= 0 || $local_image_url === '' || !ll_tools_site_sync_urls_equal($local_image_url, $remote_image_url)) {
            $fields[] = 'word_image';
        }
    }

    return array_values(array_unique($fields));
}

function ll_tools_site_sync_find_local_word_for_remote_record(array $remote_record, int $local_wordset_id, bool $allow_mismatched_sync_fallback = true): int {
    if ($local_wordset_id <= 0) {
        return 0;
    }

    $remote_word = (array) ($remote_record['word'] ?? []);
    $remote_word_sync_id = trim((string) ($remote_word['sync_id'] ?? ''));
    if ($remote_word_sync_id !== '') {
        $matches = get_posts([
            'post_type' => 'words',
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'suppress_filters' => true,
            'tax_query' => [
                [
                    'taxonomy' => 'wordset',
                    'field' => 'term_id',
                    'terms' => [$local_wordset_id],
                ],
            ],
            'meta_query' => [
                [
                    'key' => ll_tools_site_sync_uuid_meta_key(),
                    'value' => $remote_word_sync_id,
                ],
            ],
        ]);
        if (!empty($matches)) {
            return (int) $matches[0];
        }
    }

    $remote_word_slug = sanitize_title((string) ($remote_word['slug'] ?? ''));
    if ($remote_word_slug !== '') {
        $matches = get_posts([
            'post_type' => 'words',
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'name' => $remote_word_slug,
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'suppress_filters' => true,
            'tax_query' => [
                [
                    'taxonomy' => 'wordset',
                    'field' => 'term_id',
                    'terms' => [$local_wordset_id],
                ],
            ],
        ]);
        if (!empty($matches)) {
            $candidate_id = (int) $matches[0];
            $candidate_sync_id = trim((string) get_post_meta($candidate_id, ll_tools_site_sync_uuid_meta_key(), true));
            if (!$allow_mismatched_sync_fallback && $remote_word_sync_id !== '' && $candidate_sync_id !== '' && $candidate_sync_id !== $remote_word_sync_id) {
                return 0;
            }
            return $candidate_id;
        }
    }

    $remote_word_title = trim((string) ($remote_word['title'] ?? ''));
    if ($remote_word_title === '') {
        return 0;
    }

    $matches = get_posts([
        'post_type' => 'words',
        'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
        'title' => $remote_word_title,
        'posts_per_page' => 2,
        'fields' => 'ids',
        'no_found_rows' => true,
        'suppress_filters' => true,
        'tax_query' => [
            [
                'taxonomy' => 'wordset',
                'field' => 'term_id',
                'terms' => [$local_wordset_id],
            ],
        ],
    ]);

    if (count((array) $matches) !== 1) {
        return 0;
    }

    $candidate_id = (int) $matches[0];
    $candidate_sync_id = trim((string) get_post_meta($candidate_id, ll_tools_site_sync_uuid_meta_key(), true));
    if (!$allow_mismatched_sync_fallback && $remote_word_sync_id !== '' && $candidate_sync_id !== '' && $candidate_sync_id !== $remote_word_sync_id) {
        return 0;
    }

    return $candidate_id;
}

function ll_tools_site_sync_remote_word_create_key(array $remote_record): string {
    $remote_word = (array) ($remote_record['word'] ?? []);
    $sync_id = trim((string) ($remote_word['sync_id'] ?? ''));
    if ($sync_id !== '') {
        return 'sync:' . $sync_id;
    }

    $slug = sanitize_title((string) ($remote_word['slug'] ?? ''));
    if ($slug !== '') {
        return 'slug:' . $slug;
    }

    $title = trim((string) ($remote_word['title'] ?? ''));
    return $title !== '' ? 'title:' . strtolower($title) : '';
}

function ll_tools_site_sync_find_local_category_by_sync_id(string $sync_id, int $wordset_id, ?bool &$complete = null): int {
    $complete = true;
    $sync_id = trim($sync_id);
    if ($sync_id === '') {
        return 0;
    }

    $owner_key = LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY;
    $scopes = [
        ['key' => $owner_key, 'value' => $wordset_id],
        ['relation' => 'OR', ['key' => $owner_key, 'compare' => 'NOT EXISTS'], ['key' => $owner_key, 'value' => 0]],
    ];
    foreach ($scopes as $scope) {
        $matches = ll_tools_with_complete_source_reads(
            static function () use ($sync_id, $scope) {
                return get_terms([
                    'taxonomy' => 'word-category',
                    'hide_empty' => false,
                    'number' => 1,
                    'fields' => 'ids',
                    'meta_query' => [['key' => ll_tools_site_sync_uuid_meta_key(), 'value' => $sync_id], $scope],
                ]);
            },
            static function () use (&$complete) { $complete = false; return []; }
        );
        if (is_wp_error($matches) || !$complete) {
            $complete = false;
            return 0;
        }
        if ($matches) {
            return (int) $matches[0];
        }
    }

    return 0;
}

function ll_tools_site_sync_get_or_create_local_category_from_remote(array $remote_category, int $wordset_id): int {
    if ($wordset_id <= 0) {
        return 0;
    }

    $sync_id = trim((string) ($remote_category['sync_id'] ?? ''));
    $term_id = ll_tools_site_sync_find_local_category_by_sync_id($sync_id, $wordset_id, $complete);
    if (!$complete) {
        return 0;
    }
    $slug = sanitize_title((string) ($remote_category['slug'] ?? ''));
    if (!$term_id && $slug !== '') {
        $existing = get_term_by('slug', $slug, 'word-category');
        if ($existing instanceof WP_Term) {
            $owner_id = ll_tools_get_category_wordset_owner_id($existing, $complete);
            if (!$complete) {
                return 0;
            }
            if ($owner_id <= 0 || $owner_id === $wordset_id) {
                $term_id = (int) $existing->term_id;
            }
        }
    }

    $name = trim((string) ($remote_category['name'] ?? ''));
    if ($name === '') {
        $name = $slug !== '' ? $slug : __('Synced category', 'll-tools-text-domain');
    }

    if (!$term_id) {
        $created = ll_tools_create_or_get_wordset_category($name, $wordset_id, $slug !== '' ? ['slug' => $slug] : []);
        if (is_wp_error($created)) {
            return 0;
        }
        $term_id = (int) $created;
    }
    if (!$term_id) {
        return 0;
    }
    $owner_id = ll_tools_get_category_wordset_owner_id($term_id, $complete);
    if (!$complete || ($owner_id && $owner_id !== $wordset_id)) {
        return 0;
    }
    if (!$owner_id && ll_tools_is_wordset_isolation_enabled()) {
        $term_id = ll_tools_get_or_create_isolated_category_copy($term_id, $wordset_id);
    }
    if ($term_id > 0 && $sync_id !== '') {
        update_term_meta($term_id, ll_tools_site_sync_uuid_meta_key(), wp_slash($sync_id));
        if ((string) get_term_meta($term_id, ll_tools_site_sync_uuid_meta_key(), true) !== $sync_id) {
            return 0;
        }
    }
    return $term_id;
}

function ll_tools_site_sync_read_word_terms(int $word_id, string $taxonomy, array $args = []) {
    return ll_tools_with_complete_source_reads(
        static function () use ($word_id, $taxonomy, $args) { return wp_get_object_terms($word_id, $taxonomy, $args); },
        static function () { return new WP_Error('ll_tools_site_sync_word_terms_failed', __('The request failed. Please try again.', 'll-tools-text-domain')); }
    );
}

/** Only replace category relationships that belong to the course being synced. */
function ll_tools_site_sync_apply_word_terms(int $word_id, int $wordset_id, array $remote_categories) {
    $error = new WP_Error('ll_tools_site_sync_word_terms_failed', __('The request failed. Please try again.', 'll-tools-text-domain'));
    $wordset_ids = ll_tools_site_sync_read_word_terms($word_id, 'wordset', ['fields' => 'ids']);
    if (is_wp_error($wordset_ids)) {
        return $wordset_ids;
    }
    if (!in_array($wordset_id, array_map('intval', $wordset_ids), true)) {
        $added = wp_add_object_terms($word_id, [$wordset_id], 'wordset');
        if (is_wp_error($added) || !has_term($wordset_id, 'wordset', $word_id)) {
            return $error;
        }
    }
    if (!$remote_categories) {
        return true;
    }

    $category_ids = [];
    foreach ($remote_categories as $remote_category) {
        $category_id = is_array($remote_category) ? ll_tools_site_sync_get_or_create_local_category_from_remote($remote_category, $wordset_id) : 0;
        if (!$category_id) {
            return $error;
        }
        $category_ids[] = $category_id;
    }

    $previous = ll_tools_site_sync_read_word_terms($word_id, 'word-category');
    if (is_wp_error($previous)) {
        return $previous;
    }
    $shared_word = (bool) array_diff($wordset_ids, [$wordset_id]);
    foreach ($previous as $term) {
        $owner_id = ll_tools_get_category_wordset_owner_id($term, $complete);
        if (!$complete) {
            return $error;
        }
        if (($owner_id && $owner_id !== $wordset_id) || (!$owner_id && $shared_word)) {
            $category_ids[] = (int) $term->term_id;
        }
    }
    $category_ids = array_values(array_unique($category_ids));
    $previous_ids = array_map('intval', wp_list_pluck($previous, 'term_id'));
    $to_add = array_values(array_diff($category_ids, $previous_ids));
    $to_remove = array_values(array_diff($previous_ids, $category_ids));
    if ($to_add) {
        $added = wp_add_object_terms($word_id, $to_add, 'word-category');
        if (is_wp_error($added)) {
            return $added;
        }
        $actual = ll_tools_site_sync_read_word_terms($word_id, 'word-category', ['fields' => 'ids']);
        if (is_wp_error($actual) || array_diff($category_ids, $actual)) {
            return $error;
        }
    }
    if ($to_remove) {
        $removed = wp_remove_object_terms($word_id, $to_remove, 'word-category');
        $actual = ll_tools_site_sync_read_word_terms($word_id, 'word-category', ['fields' => 'ids']);
        if (is_wp_error($removed) || is_wp_error($actual) || array_diff($category_ids, $actual) || array_intersect($to_remove, $actual)) {
            return $error;
        }
    }
    return true;
}

function ll_tools_site_sync_apply_remote_word_metadata(int $word_id, int $wordset_id, array $remote_record) {
    $remote_word = (array) ($remote_record['word'] ?? []);
    $remote_values = (array) ($remote_record['values'] ?? []);
    $terms = ll_tools_site_sync_apply_word_terms($word_id, $wordset_id, (array) ($remote_word['categories'] ?? []));
    if (is_wp_error($terms)) {
        return $terms;
    }

    $target_text = trim((string) ($remote_values['word_target_text'] ?? ''));
    if ($target_text === '') {
        $target_text = trim((string) ($remote_values['word_text'] ?? ''));
    }
    if ($target_text !== '') {
        if (function_exists('ll_tools_update_word_target_text')) {
            $target_result = ll_tools_update_word_target_text($word_id, $target_text, true);
        } else {
            $target_result = wp_update_post([
                'ID' => $word_id,
                'post_title' => wp_slash($target_text),
            ], true);
        }
        if (is_wp_error($target_result)) {
            return $target_result;
        }
    }

    $word_translation = (string) ($remote_values['word_translation'] ?? ($remote_word['word_translation'] ?? ''));
    if (!empty($remote_values['word_translations']) && is_array($remote_values['word_translations']) && function_exists('ll_tools_update_word_translation_map')) {
        $expected_translations = ll_tools_normalize_word_translation_map($remote_values['word_translations']);
        ll_tools_update_word_translation_map($word_id, $expected_translations);
        if (ll_tools_get_word_translation_map($word_id) !== $expected_translations) {
            return new WP_Error('ll_tools_site_sync_word_metadata_failed', __('The request failed. Please try again.', 'll-tools-text-domain'));
        }
    }
    if ($word_translation !== '') {
        if (function_exists('ll_tools_update_word_default_translation_text')) {
            ll_tools_update_word_default_translation_text($word_id, $word_translation, true, $saved);
        } else {
            update_post_meta($word_id, 'word_translation', wp_slash($word_translation));
            $saved = get_post_meta($word_id, 'word_translation', true) === $word_translation;
        }
        if (!$saved) {
            return new WP_Error('ll_tools_site_sync_word_metadata_failed', __('The request failed. Please try again.', 'll-tools-text-domain'));
        }
    }

    $word_english_meaning = (string) ($remote_values['word_english_meaning'] ?? ($remote_word['word_english_meaning'] ?? ''));
    $meaning = $word_english_meaning !== '' ? $word_english_meaning : $word_translation;
    if ($meaning !== '') {
        update_post_meta($word_id, 'word_english_meaning', wp_slash($meaning));
        if (get_post_meta($word_id, 'word_english_meaning', true) !== $meaning) {
            return new WP_Error('ll_tools_site_sync_word_metadata_failed', __('The request failed. Please try again.', 'll-tools-text-domain'));
        }
    }

    $remote_sync_id = trim((string) ($remote_word['sync_id'] ?? ''));
    if ($remote_sync_id !== '') {
        update_post_meta($word_id, ll_tools_site_sync_uuid_meta_key(), wp_slash($remote_sync_id));
        if ((string) get_post_meta($word_id, ll_tools_site_sync_uuid_meta_key(), true) !== $remote_sync_id) {
            return new WP_Error('ll_tools_site_sync_word_link_failed', __('The request failed. Please try again.', 'll-tools-text-domain'));
        }
    }
    return true;
}

function ll_tools_site_sync_ensure_local_word_for_remote_record(array $remote_record, int $local_wordset_id, bool $allow_mismatched_sync_fallback = false) {
    $existing_word_id = ll_tools_site_sync_find_local_word_for_remote_record($remote_record, $local_wordset_id, $allow_mismatched_sync_fallback);
    if ($existing_word_id > 0) {
        $written = ll_tools_site_sync_apply_remote_word_metadata($existing_word_id, $local_wordset_id, $remote_record);
        if (is_wp_error($written)) {
            return $written;
        }
        return [
            'word_id' => $existing_word_id,
            'created' => false,
        ];
    }

    $remote_word = (array) ($remote_record['word'] ?? []);
    $title = trim((string) ($remote_word['title'] ?? ''));
    if ($title === '') {
        $title = trim((string) ($remote_record['recording']['title'] ?? ''));
    }
    if ($title === '') {
        $title = __('Synced word', 'll-tools-text-domain');
    }

    $status = sanitize_key((string) ($remote_word['status'] ?? 'publish'));
    if (!in_array($status, ['publish', 'draft', 'pending', 'private', 'future'], true)) {
        $status = 'publish';
    }

    $insert_args = [
        'post_type' => 'words',
        'post_status' => $status,
        'post_title' => sanitize_text_field($title),
    ];

    $slug = sanitize_title((string) ($remote_word['slug'] ?? ''));
    if ($slug !== '') {
        $insert_args['post_name'] = $slug;
    }

    $word_id = wp_insert_post($insert_args, true);
    if (is_wp_error($word_id)) {
        return $word_id;
    }
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return new WP_Error('ll_tools_site_sync_word_create_failed', __('Could not create the synced word.', 'll-tools-text-domain'));
    }

    $written = ll_tools_site_sync_apply_remote_word_metadata($word_id, $local_wordset_id, $remote_record);
    if (is_wp_error($written)) {
        // Creation has not produced a usable linked word or any recordings yet.
        wp_delete_post($word_id, true);
        return $written;
    }

    return [
        'word_id' => $word_id,
        'created' => true,
    ];
}

function ll_tools_site_sync_local_record_stub_for_remote(array $remote_record, int $local_word_id): array {
    $word_post = $local_word_id > 0 ? get_post($local_word_id) : null;
    $remote_word = (array) ($remote_record['word'] ?? []);

    return [
        'record_type' => 'word_audio_transcription',
        'sync_id' => '',
        'natural_key' => '',
        'word' => [
            'id' => $local_word_id,
            'sync_id' => $local_word_id > 0 ? ll_tools_site_sync_get_or_create_post_uuid($local_word_id, false) : '',
            'slug' => $word_post instanceof WP_Post ? (string) $word_post->post_name : sanitize_title((string) ($remote_word['slug'] ?? '')),
            'title' => $local_word_id > 0 ? (string) get_the_title($local_word_id) : (string) ($remote_word['title'] ?? ''),
        ],
        'recording' => [
            'id' => 0,
            'slug' => '',
            'title' => '',
            'types' => (array) ($remote_record['recording']['types'] ?? []),
        ],
        'values' => ll_tools_site_sync_normalize_record_values([]),
        'value_hash' => ll_tools_site_sync_value_hash([]),
        'media' => ll_tools_site_sync_normalize_record_media([]),
    ];
}

function ll_tools_site_sync_find_external_attachment_id(string $source_url): int {
    $source_url = ll_tools_site_sync_normalize_remote_url($source_url);
    if ($source_url === '') {
        return 0;
    }

    $matches = get_posts([
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'suppress_filters' => true,
        'meta_query' => [
            [
                'key' => '_ll_tools_external_source_url',
                'value' => $source_url,
            ],
        ],
    ]);

    return !empty($matches) ? (int) $matches[0] : 0;
}

function ll_tools_site_sync_ensure_external_image_attachment(string $source_url, array $remote_attachment, int $parent_post_id = 0) {
    $source_url = ll_tools_site_sync_normalize_remote_url($source_url);
    if ($source_url === '') {
        return new WP_Error('ll_tools_site_sync_invalid_remote_image_url', __('The remote image URL is invalid.', 'll-tools-text-domain'));
    }

    $existing_id = ll_tools_site_sync_find_external_attachment_id($source_url);
    if ($existing_id > 0) {
        ll_tools_site_sync_update_external_attachment_metadata($existing_id, $source_url, $remote_attachment);
        return $existing_id;
    }

    $path = (string) wp_parse_url($source_url, PHP_URL_PATH);
    $basename = $path !== '' ? sanitize_file_name(basename(rawurldecode($path))) : '';
    if ($basename === '' || $basename === '.' || $basename === '..') {
        $basename = 'site-sync-remote-image';
    }

    $filetype = wp_check_filetype($basename, null);
    $mime_type = sanitize_mime_type((string) ($remote_attachment['mime_type'] ?? ''));
    if ($mime_type === '' && !empty($filetype['type'])) {
        $mime_type = (string) $filetype['type'];
    }
    if ($mime_type === '' || strpos($mime_type, 'image/') !== 0) {
        return new WP_Error('ll_tools_site_sync_invalid_remote_image_mime', __('The remote image is not a supported image type.', 'll-tools-text-domain'));
    }

    $title = trim((string) ($remote_attachment['title'] ?? ''));
    if ($title === '') {
        $title = (string) preg_replace('/\.[^.]+$/', '', $basename);
    }
    if ($title === '') {
        $title = __('Synced remote image', 'll-tools-text-domain');
    }

    $attachment_id = wp_insert_attachment([
        'guid' => $source_url,
        'post_mime_type' => $mime_type,
        'post_title' => sanitize_text_field($title),
        'post_content' => '',
        'post_status' => 'inherit',
    ], false, $parent_post_id);

    if (is_wp_error($attachment_id)) {
        return $attachment_id;
    }
    if (!$attachment_id) {
        return new WP_Error('ll_tools_site_sync_remote_attachment_failed', __('Could not create the remote image placeholder attachment.', 'll-tools-text-domain'));
    }

    ll_tools_site_sync_update_external_attachment_metadata((int) $attachment_id, $source_url, $remote_attachment);
    return (int) $attachment_id;
}

function ll_tools_site_sync_update_external_attachment_metadata(int $attachment_id, string $source_url, array $remote_attachment): void {
    if ($attachment_id <= 0) {
        return;
    }

    update_post_meta($attachment_id, '_ll_tools_external_source_url', ll_tools_site_sync_normalize_remote_url($source_url));

    $alt = trim((string) ($remote_attachment['alt'] ?? ''));
    if ($alt !== '') {
        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($alt));
    }

    $width = max(0, (int) ($remote_attachment['width'] ?? 0));
    $height = max(0, (int) ($remote_attachment['height'] ?? 0));
    if ($width > 0 || $height > 0) {
        $metadata = wp_get_attachment_metadata($attachment_id);
        $metadata = is_array($metadata) ? $metadata : [];
        if ($width > 0) {
            $metadata['width'] = $width;
        }
        if ($height > 0) {
            $metadata['height'] = $height;
        }
        $path = (string) wp_parse_url($source_url, PHP_URL_PATH);
        if (!isset($metadata['file']) && $path !== '') {
            $metadata['file'] = sanitize_file_name(basename(rawurldecode($path)));
        }
        wp_update_attachment_metadata($attachment_id, $metadata);
    }
}

function ll_tools_site_sync_find_word_image_by_sync_id(string $sync_id, int $wordset_id = 0): int {
    $sync_id = trim($sync_id);
    if ($sync_id === '') {
        return 0;
    }

    $meta_query = [['key' => ll_tools_site_sync_uuid_meta_key(), 'value' => $sync_id]];
    if ($wordset_id > 0) {
        $meta_query[] = ll_tools_get_word_image_owner_meta_query([$wordset_id]);
    }
    $matches = get_posts([
        'post_type' => 'word_images',
        'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'suppress_filters' => true,
        'meta_query' => $meta_query,
    ]);

    return !empty($matches) ? (int) $matches[0] : 0;
}

function ll_tools_site_sync_find_word_image_by_slug(string $slug, int $wordset_id): int {
    $slug = sanitize_title($slug);
    if ($slug === '') {
        return 0;
    }

    $matches = get_posts([
        'post_type' => 'word_images',
        'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
        'name' => $slug,
        'posts_per_page' => 5,
        'fields' => 'ids',
        'no_found_rows' => true,
        'suppress_filters' => true,
    ]);

    foreach ((array) $matches as $candidate_id) {
        $candidate_id = (int) $candidate_id;
        if ($candidate_id <= 0) {
            continue;
        }

        $owner_id = function_exists('ll_tools_get_word_image_wordset_owner_id')
            ? (int) ll_tools_get_word_image_wordset_owner_id($candidate_id)
            : 0;
        if ($owner_id <= 0 || $owner_id === $wordset_id) {
            return $candidate_id;
        }
    }

    return 0;
}

function ll_tools_site_sync_get_or_create_word_image_for_remote(int $word_id, int $wordset_id, array $remote_word_image) {
    $remote_word_image = ll_tools_site_sync_normalize_record_media(['word_image' => $remote_word_image])['word_image'];
    $remote_sync_id = trim((string) ($remote_word_image['sync_id'] ?? ''));
    $word_image_id = $remote_sync_id !== '' ? ll_tools_site_sync_find_word_image_by_sync_id($remote_sync_id, $wordset_id) : 0;

    if ($word_image_id <= 0 && function_exists('ll_tools_get_canonical_word_image_post_id_for_word')) {
        $word_image_id = (int) ll_tools_get_canonical_word_image_post_id_for_word($word_id, true);
    }

    if ($word_image_id <= 0) {
        $word_image_id = ll_tools_site_sync_find_word_image_by_slug((string) ($remote_word_image['slug'] ?? ''), $wordset_id);
    }

    if ($word_image_id > 0 && $wordset_id > 0) {
        if (ll_tools_is_wordset_isolation_enabled()) {
            $word_image_id = ll_tools_get_effective_word_image_id_for_wordset($word_image_id, $wordset_id);
            if (!$word_image_id) {
                return new WP_Error('ll_tools_site_sync_word_image_missing', __('Could not create the synced word image.', 'll-tools-text-domain'));
            }
        } else {
            $owner_id = ll_tools_get_word_image_wordset_owner_id($word_image_id);
            if ($owner_id && $owner_id !== $wordset_id) {
                $word_image_id = 0;
            }
        }
    }

    if ($word_image_id <= 0) {
        $title = trim((string) ($remote_word_image['title'] ?? ''));
        if ($title === '') {
            $title = trim((string) get_the_title($word_id));
        }
        if ($title === '') {
            $title = __('Synced word image', 'll-tools-text-domain');
        }

        $status = sanitize_key((string) ($remote_word_image['status'] ?? 'publish'));
        if (!in_array($status, ['publish', 'draft', 'pending', 'private', 'future'], true)) {
            $status = 'publish';
        }

        $insert_args = [
            'post_type' => 'word_images',
            'post_status' => $status,
            'post_title' => sanitize_text_field($title),
        ];
        $slug = sanitize_title((string) ($remote_word_image['slug'] ?? ''));
        if ($slug !== '') {
            $insert_args['post_name'] = $slug;
        }

        $created_id = wp_insert_post($insert_args, true);
        if (is_wp_error($created_id)) {
            return $created_id;
        }
        $word_image_id = (int) $created_id;
    }

    if ($word_image_id <= 0) {
        return new WP_Error('ll_tools_site_sync_word_image_missing', __('Could not create the synced word image.', 'll-tools-text-domain'));
    }

    if ($remote_sync_id !== '') {
        update_post_meta($word_image_id, ll_tools_site_sync_uuid_meta_key(), $remote_sync_id);
    }

    $category_ids = wp_get_post_terms($word_id, 'word-category', ['fields' => 'ids']);
    if (!is_wp_error($category_ids) && !empty($category_ids)) {
        wp_set_post_terms($word_image_id, array_map('intval', (array) $category_ids), 'word-category', false);
    }

    if ($wordset_id > 0 && !ll_tools_get_word_image_wordset_owner_id($word_image_id)) {
        ll_tools_set_word_image_wordset_owner($word_image_id, $wordset_id, $word_image_id);
    }

    update_post_meta($word_id, '_ll_autopicked_image_id', $word_image_id);
    return $word_image_id;
}

function ll_tools_site_sync_apply_remote_audio_media(int $recording_id, array $remote_record): bool {
    $remote_media = ll_tools_site_sync_normalize_record_media((array) ($remote_record['media'] ?? []));
    $remote_url = (string) ($remote_media['audio']['url'] ?? '');
    if ($remote_url === '') {
        return false;
    }

    $current_path = trim((string) get_post_meta($recording_id, 'audio_file_path', true));
    if (ll_tools_site_sync_resolve_local_file_path($current_path) !== '') {
        return false;
    }

    $current_url = '';
    if ($current_path !== '') {
        $current_url = function_exists('ll_tools_resolve_audio_file_url')
            ? (string) ll_tools_resolve_audio_file_url($current_path)
            : $current_path;
    }

    if ($current_url !== '' && ll_tools_site_sync_urls_equal($current_url, $remote_url)) {
        return false;
    }

    ll_tools_recording_update_post_meta($recording_id, 'audio_file_path', $remote_url);
    return true;
}

function ll_tools_site_sync_apply_remote_word_image_media(int $word_id, int $wordset_id, array $remote_record) {
    $remote_media = ll_tools_site_sync_normalize_record_media((array) ($remote_record['media'] ?? []));
    $remote_word_image = (array) ($remote_media['word_image'] ?? []);
    $remote_attachment = (array) ($remote_word_image['attachment'] ?? []);
    $remote_url = (string) (($remote_attachment['source_url'] ?? '') ?: ($remote_attachment['url'] ?? ''));
    if ($remote_url === '') {
        return false;
    }

    $current_word_image_id = function_exists('ll_tools_get_canonical_word_image_post_id_for_word')
        ? (int) ll_tools_get_canonical_word_image_post_id_for_word($word_id, true)
        : (int) get_post_meta($word_id, '_ll_autopicked_image_id', true);
    $current_attachment_id = function_exists('ll_tools_get_effective_word_image_attachment_id_for_word')
        ? (int) ll_tools_get_effective_word_image_attachment_id_for_word($word_id, true)
        : (int) get_post_thumbnail_id($word_id);

    if ($current_attachment_id > 0 && ll_tools_site_sync_attachment_has_local_file($current_attachment_id)) {
        return false;
    }

    $current_attachment = ll_tools_site_sync_attachment_media($current_attachment_id);
    $current_url = (string) (($current_attachment['source_url'] ?? '') ?: ($current_attachment['url'] ?? ''));
    if ($current_word_image_id > 0 && $current_url !== '' && ll_tools_site_sync_urls_equal($current_url, $remote_url)) {
        return false;
    }

    $word_image_id = ll_tools_site_sync_get_or_create_word_image_for_remote($word_id, $wordset_id, $remote_word_image);
    if (is_wp_error($word_image_id)) {
        return $word_image_id;
    }
    $word_image_id = (int) $word_image_id;

    if ($current_attachment_id > 0 && $current_url !== '' && ll_tools_site_sync_urls_equal($current_url, $remote_url)) {
        $attachment_id = $current_attachment_id;
    } else {
        $attachment_id = ll_tools_site_sync_ensure_external_image_attachment($remote_url, $remote_attachment, $word_image_id);
        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }
        $attachment_id = (int) $attachment_id;
    }

    $changed = false;
    if ((int) get_post_thumbnail_id($word_image_id) !== $attachment_id) {
        set_post_thumbnail($word_image_id, $attachment_id);
        $changed = true;
    }
    if ((int) get_post_thumbnail_id($word_id) !== $attachment_id) {
        set_post_thumbnail($word_id, $attachment_id);
        $changed = true;
    }
    if ((int) get_post_meta($word_id, '_ll_autopicked_image_id', true) !== $word_image_id) {
        update_post_meta($word_id, '_ll_autopicked_image_id', $word_image_id);
        $changed = true;
    }

    return $changed;
}

function ll_tools_site_sync_apply_record_media_refs(int $recording_id, int $word_id, int $wordset_id, array $remote_record): array {
    $summary = [
        'updated' => 0,
        'errors' => [],
    ];

    if (ll_tools_site_sync_apply_remote_audio_media($recording_id, $remote_record)) {
        $summary['updated']++;
    }

    if ($word_id > 0) {
        $image_result = ll_tools_site_sync_apply_remote_word_image_media($word_id, $wordset_id, $remote_record);
        if (is_wp_error($image_result)) {
            $summary['errors'][] = $image_result->get_error_message();
        } elseif ($image_result) {
            $summary['updated']++;
        }
    }

    return $summary;
}

function ll_tools_site_sync_build_pull_plan(array $local_snapshot, array $remote_snapshot, array $base_snapshot = []): array {
    $plan = ll_tools_site_sync_plan_empty('pull', $local_snapshot, $remote_snapshot, $base_snapshot);
    $local_index = ll_tools_site_sync_index_snapshot($local_snapshot);
    $base_index = ll_tools_site_sync_index_snapshot($base_snapshot);
    $local_wordset_id = (int) ($local_snapshot['wordset']['id'] ?? 0);
    $word_create_keys = [];
    $allow_word_identity_fallback = empty($base_snapshot['records']);

    foreach ((array) ($remote_snapshot['records'] ?? []) as $remote_record) {
        if (!is_array($remote_record)) {
            continue;
        }

        $plan['stats']['records_checked']++;
        $local_record = ll_tools_site_sync_find_matching_record($remote_record, $local_index);
        if ($local_record === null) {
            $local_word_id = ll_tools_site_sync_find_local_word_for_remote_record($remote_record, $local_wordset_id, $allow_word_identity_fallback);
            $remote_values = ll_tools_site_sync_normalize_record_values((array) ($remote_record['values'] ?? []));
            $local_record_stub = ll_tools_site_sync_local_record_stub_for_remote($remote_record, $local_word_id);
            $media_fields = ll_tools_site_sync_build_media_pull_fields($local_record_stub, $remote_record);
            $plan['actions'][] = [
                'type' => 'create_local_recording',
                'fields' => array_merge(ll_tools_site_sync_transcription_value_keys(), $media_fields),
                'value_fields' => ll_tools_site_sync_transcription_value_keys(),
                'media_fields' => $media_fields,
                'local_record' => $local_record_stub,
                'remote_record' => $remote_record,
                'values' => $remote_values,
            ];
            if ($local_word_id <= 0) {
                $word_create_key = ll_tools_site_sync_remote_word_create_key($remote_record);
                if ($word_create_key === '') {
                    $word_create_key = 'record:' . ll_tools_site_sync_record_lookup_key($remote_record);
                }
                if ($word_create_key !== '' && empty($word_create_keys[$word_create_key])) {
                    $word_create_keys[$word_create_key] = true;
                    $plan['stats']['words_to_create']++;
                }
            }
            $plan['stats']['records_to_create']++;
            $plan['stats']['fields_to_apply'] += count(ll_tools_site_sync_transcription_value_keys());
            $plan['stats']['media_refs_to_apply'] += count($media_fields);
            continue;
        }

        $base_record = ll_tools_site_sync_find_matching_record($remote_record, $base_index);
        $local_values = ll_tools_site_sync_normalize_record_values((array) ($local_record['values'] ?? []));
        $remote_values = ll_tools_site_sync_normalize_record_values((array) ($remote_record['values'] ?? []));
        $base_values = $base_record === null
            ? null
            : ll_tools_site_sync_normalize_record_values((array) ($base_record['values'] ?? []));
        $pull_fields = [];

        foreach (ll_tools_site_sync_transcription_value_keys() as $field) {
            $plan['stats']['fields_checked']++;
            $local_value = $local_values[$field] ?? '';
            $remote_value = $remote_values[$field] ?? '';

            if (ll_tools_site_sync_values_equal($local_value, $remote_value)) {
                continue;
            }

            if ($base_values === null) {
                $pull_fields[$field] = $remote_value;
                continue;
            }

            $base_value = $base_values[$field] ?? '';
            $local_changed = !ll_tools_site_sync_values_equal($local_value, $base_value);
            $remote_changed = !ll_tools_site_sync_values_equal($remote_value, $base_value);

            if (!$local_changed && $remote_changed) {
                $pull_fields[$field] = $remote_value;
                continue;
            }

            if ($local_changed && $remote_changed) {
                $plan['conflicts'][] = [
                    'field' => $field,
                    'local_value' => $local_value,
                    'remote_value' => $remote_value,
                    'base_value' => $base_value,
                    'word_title' => (string) (($local_record['word']['title'] ?? '') ?: ($remote_record['word']['title'] ?? '')),
                    'recording_title' => (string) (($local_record['recording']['title'] ?? '') ?: ($remote_record['recording']['title'] ?? '')),
                    'local_record' => $local_record,
                    'remote_record' => $remote_record,
                ];
            }
        }

        $needs_sync_link = trim((string) ($remote_record['sync_id'] ?? '')) !== ''
            && trim((string) ($remote_record['sync_id'] ?? '')) !== trim((string) ($local_record['sync_id'] ?? ''));
        $remote_word_sync_id = trim((string) ($remote_record['word']['sync_id'] ?? ''));
        if ($remote_word_sync_id !== '' && $remote_word_sync_id !== trim((string) ($local_record['word']['sync_id'] ?? ''))) {
            $needs_sync_link = true;
        }

        $media_fields = ll_tools_site_sync_build_media_pull_fields($local_record, $remote_record);

        if (!empty($pull_fields) || $needs_sync_link || !empty($media_fields)) {
            $plan['actions'][] = [
                'type' => (!empty($pull_fields) || !empty($media_fields)) ? 'pull' : 'link_sync_id',
                'fields' => array_merge(array_keys($pull_fields), $media_fields),
                'value_fields' => array_keys($pull_fields),
                'media_fields' => $media_fields,
                'allow_word_sync_relink' => $allow_word_identity_fallback,
                'local_record' => $local_record,
                'remote_record' => $remote_record,
                'values' => $pull_fields,
            ];
            $plan['stats']['fields_to_apply'] += count($pull_fields);
            $plan['stats']['media_refs_to_apply'] += count($media_fields);
        }
    }

    $plan['stats']['conflicts'] = count($plan['conflicts']);
    return $plan;
}

function ll_tools_site_sync_merge_base_snapshot_after_pull(array $base_snapshot, array $remote_snapshot, array $pull_plan): array {
    $base_index = ll_tools_site_sync_index_snapshot($base_snapshot);
    $conflict_fields = [];

    foreach ((array) ($pull_plan['conflicts'] ?? []) as $conflict) {
        if (!is_array($conflict)) {
            continue;
        }
        $remote_record = (array) ($conflict['remote_record'] ?? []);
        $key = ll_tools_site_sync_record_lookup_key($remote_record);
        $field = (string) ($conflict['field'] ?? '');
        if ($key !== '' && $field !== '') {
            $conflict_fields[$key][$field] = true;
        }
    }

    $merged = $remote_snapshot;
    $records = [];
    foreach ((array) ($remote_snapshot['records'] ?? []) as $remote_record) {
        if (!is_array($remote_record)) {
            continue;
        }

        $key = ll_tools_site_sync_record_lookup_key($remote_record);
        $base_record = ll_tools_site_sync_find_matching_record($remote_record, $base_index);
        if ($key !== '' && $base_record !== null && !empty($conflict_fields[$key])) {
            $remote_values = ll_tools_site_sync_normalize_record_values((array) ($remote_record['values'] ?? []));
            $base_values = ll_tools_site_sync_normalize_record_values((array) ($base_record['values'] ?? []));
            foreach (array_keys($conflict_fields[$key]) as $field) {
                if (array_key_exists($field, $base_values)) {
                    $remote_values[$field] = $base_values[$field];
                }
            }
            $remote_record['values'] = $remote_values;
            $remote_record['value_hash'] = ll_tools_site_sync_value_hash($remote_values);
        }

        $records[] = $remote_record;
    }

    $merged['records'] = $records;
    $merged['record_count'] = count($records);
    $merged['generated_at_gmt'] = gmdate('c');
    return $merged;
}

/** Confirm the final requested values, including conflict flags, before any further push. */
function ll_tools_site_sync_remote_updates_verified(array $snapshot, array $updates): bool {
    $pending = [];
    $field_keys = array_flip(ll_tools_site_sync_transcription_value_keys());
    foreach ($updates as $update) {
        $id = (int) ($update['recording_id'] ?? 0);
        $pending[$id] = array_replace($pending[$id] ?? [], array_intersect_key($update, $field_keys));
    }
    if (!$pending) {
        return true;
    }
    foreach ($snapshot['records'] as $record) {
        $id = (int) ($record['recording']['id'] ?? 0);
        if (!isset($pending[$id])) {
            continue;
        }
        $values = (array) ($record['values'] ?? []);
        foreach ($pending[$id] as $field => $wanted) {
            if (!array_key_exists($field, $values) || !ll_tools_site_sync_values_equal($values[$field], $wanted)) {
                return false;
            }
        }
        unset($pending[$id]);
        if (!$pending) {
            return true;
        }
    }
    return false;
}

function ll_tools_site_sync_merge_base_snapshot_after_push(array $base_snapshot, array $fresh_remote_snapshot, array $sent_updates): array {
    $sent_updates = array_values(array_filter($sent_updates, 'is_array'));
    if (empty($sent_updates)) {
        return $base_snapshot;
    }

    $fresh_remote_by_recording_id = [];
    foreach ((array) ($fresh_remote_snapshot['records'] ?? []) as $remote_record) {
        if (!is_array($remote_record)) {
            continue;
        }
        $recording_id = (int) ($remote_record['recording']['id'] ?? 0);
        if ($recording_id > 0) {
            $fresh_remote_by_recording_id[$recording_id] = $remote_record;
        }
    }

    $updates_by_key = [];
    foreach ($sent_updates as $update) {
        $recording_id = (int) ($update['recording_id'] ?? 0);
        if ($recording_id <= 0 || !isset($fresh_remote_by_recording_id[$recording_id])) {
            continue;
        }

        $remote_record = $fresh_remote_by_recording_id[$recording_id];
        $key = ll_tools_site_sync_record_lookup_key($remote_record);
        if ($key === '') {
            continue;
        }

        $remote_values = ll_tools_site_sync_normalize_record_values((array) ($remote_record['values'] ?? []));
        $verified_fields = [];
        foreach (ll_tools_site_sync_transcription_value_keys() as $field) {
            if (!array_key_exists($field, $update)) {
                continue;
            }
            if (ll_tools_site_sync_values_equal($remote_values[$field] ?? '', $update[$field])) {
                $verified_fields[$field] = $remote_values[$field] ?? '';
            }
        }

        if (!empty($verified_fields)) {
            $existing_fields = isset($updates_by_key[$key]['fields']) && is_array($updates_by_key[$key]['fields'])
                ? $updates_by_key[$key]['fields']
                : [];
            $updates_by_key[$key] = [
                'record' => $remote_record,
                'fields' => array_merge($existing_fields, $verified_fields),
            ];
        }
    }

    if (empty($updates_by_key)) {
        return $base_snapshot;
    }

    $merged = $base_snapshot;
    $records = [];
    $seen_keys = [];
    foreach ((array) ($base_snapshot['records'] ?? []) as $base_record) {
        if (!is_array($base_record)) {
            continue;
        }

        $key = ll_tools_site_sync_record_lookup_key($base_record);
        if ($key !== '' && isset($updates_by_key[$key])) {
            $base_values = ll_tools_site_sync_normalize_record_values((array) ($base_record['values'] ?? []));
            foreach ($updates_by_key[$key]['fields'] as $field => $value) {
                $base_values[$field] = $value;
            }
            $base_record['values'] = $base_values;
            $base_record['value_hash'] = ll_tools_site_sync_value_hash($base_values);
            $seen_keys[$key] = true;
        }

        $records[] = $base_record;
    }

    foreach ($updates_by_key as $key => $update) {
        if (isset($seen_keys[$key])) {
            continue;
        }
        $remote_record = $update['record'];
        $remote_values = ll_tools_site_sync_normalize_record_values((array) ($remote_record['values'] ?? []));
        $remote_record['values'] = $remote_values;
        $remote_record['value_hash'] = ll_tools_site_sync_value_hash($remote_values);
        $records[] = $remote_record;
    }

    $merged['records'] = $records;
    $merged['record_count'] = count($records);
    $merged['generated_at_gmt'] = gmdate('c');
    return $merged;
}

function ll_tools_site_sync_compact_base_snapshot(array $snapshot): array {
    $compacted = $snapshot;
    $records = [];

    foreach ((array) ($snapshot['records'] ?? []) as $record) {
        if (!is_array($record)) {
            continue;
        }

        $values = ll_tools_site_sync_normalize_record_values((array) ($record['values'] ?? []));
        $word = (array) ($record['word'] ?? []);
        $recording = (array) ($record['recording'] ?? []);
        $recording_types = array_values(array_unique(array_filter(array_map(
            'sanitize_title',
            (array) ($recording['types'] ?? [])
        ))));
        sort($recording_types);

        $records[] = [
            'record_type' => (string) ($record['record_type'] ?? 'word_audio_transcription'),
            'sync_id' => trim((string) ($record['sync_id'] ?? '')),
            'natural_key' => trim((string) ($record['natural_key'] ?? '')),
            'word' => [
                'sync_id' => trim((string) ($word['sync_id'] ?? '')),
                'slug' => sanitize_title((string) ($word['slug'] ?? '')),
            ],
            'recording' => [
                'slug' => sanitize_title((string) ($recording['slug'] ?? '')),
                'types' => $recording_types,
            ],
            'values' => $values,
            'value_hash' => ll_tools_site_sync_value_hash($values),
        ];
    }

    $compacted['records'] = $records;
    $compacted['record_count'] = count($records);
    return $compacted;
}

function ll_tools_site_sync_apply_record_values(int $recording_id, int $wordset_id, array $values) {
    $result = ll_tools_site_sync_apply_record_fields($recording_id, $wordset_id, ll_tools_site_sync_normalize_record_values($values));
    return $result['error'] ?? $result['values'];
}

/** Apply only the selected fields under the recording lock and count confirmed changes. */
function ll_tools_site_sync_apply_record_fields(int $recording_id, int $wordset_id, array $fields, array $expected = []): array {
    $updated = 0;
    $result = ll_tools_recording_write_run($recording_id, static function () use ($recording_id, $wordset_id, $fields, $expected, &$updated) {
        $before = ll_tools_site_sync_record_values($recording_id, $wordset_id);
        $desired = ll_tools_site_sync_normalize_record_values(array_replace($before, $fields));
        $changes = [];
        foreach (array_intersect_key($desired, $fields) as $field => $value) {
            if (ll_tools_site_sync_values_equal($before[$field], $value)) {
                continue;
            }
            if (array_key_exists($field, $expected) && !ll_tools_site_sync_values_equal($before[$field], $expected[$field])) {
                return new WP_Error('ll_tools_site_sync_record_changed', __('The recording has changed. Reload it before saving.', 'll-tools-text-domain'));
            }
            $changes[$field] = $value;
        }
        if (!$changes) {
            return $before;
        }

        // The review flag, field list and note share one setter.
        $write_values = $changes;
        $review = array_intersect_key($desired, array_flip(['needs_review', 'review_fields', 'review_note']));
        if (array_intersect_key($changes, $review)) {
            $write_values += $review;
        }
        $after = ll_tools_site_sync_apply_record_values_unlocked($recording_id, $wordset_id, $write_values);
        foreach ($changes as $field => $value) {
            if (ll_tools_site_sync_values_equal($after[$field], $value)) {
                $updated++;
            }
        }
        if ($updated !== count($changes)) {
            return new WP_Error('ll_tools_site_sync_write_failed', __('The save could not be verified. Reload this recording before editing again.', 'll-tools-text-domain'));
        }
        return $after;
    });
    return [
        'fields_updated' => $updated,
        'values' => is_wp_error($result) ? [] : $result,
        'error' => is_wp_error($result) ? $result : null,
    ];
}

function ll_tools_site_sync_apply_record_values_unlocked(int $recording_id, int $wordset_id, array $values): array {
    $field_updates = [];
    $desired_recording_text = null;
    $desired_recording_translation = null;
    foreach (['recording_text', 'recording_ipa'] as $field) {
        if (array_key_exists($field, $values)) {
            $field_updates[$field] = (string) $values[$field];
            if ($field === 'recording_text') {
                $desired_recording_text = (string) $values[$field];
            }
        }
    }
    if (array_key_exists('recording_translation', $values)) {
        $desired_recording_translation = (string) $values['recording_translation'];
    }

    if (!empty($field_updates)) {
        if (function_exists('ll_tools_ipa_keyboard_update_recording_fields')) {
            ll_tools_ipa_keyboard_update_recording_fields($recording_id, $wordset_id, $field_updates);
        } else {
            foreach ($field_updates as $meta_key => $value) {
                $value = sanitize_text_field($value);
                if ($value === '') {
                    ll_tools_recording_delete_post_meta($recording_id, $meta_key);
                } else {
                    ll_tools_recording_update_post_meta($recording_id, $meta_key, $value);
                }
            }
        }
    }

    if ($desired_recording_text !== null) {
        $desired_recording_text = ll_tools_site_sync_sanitize_recording_text_for_sync($desired_recording_text);
    }
    if ($desired_recording_text !== null && (string) get_post_meta($recording_id, 'recording_text', true) !== $desired_recording_text) {
        ll_tools_site_sync_write_recording_text($recording_id, $desired_recording_text);
    }
    if ($desired_recording_translation !== null) {
        $desired_recording_translation = ll_tools_site_sync_sanitize_recording_translation_for_sync($desired_recording_translation);
    }
    if ($desired_recording_translation !== null && (string) get_post_meta($recording_id, 'recording_translation', true) !== $desired_recording_translation) {
        ll_tools_site_sync_write_recording_translation($recording_id, $desired_recording_translation);
    }

    if (array_key_exists('needs_review', $values)) {
        ll_tools_site_sync_apply_recording_review_state(
            $recording_id,
            (bool) $values['needs_review'],
            (array) ($values['review_fields'] ?? []),
            (string) ($values['review_note'] ?? '')
        );
    }

    return ll_tools_site_sync_record_values($recording_id, $wordset_id);
}

function ll_tools_site_sync_ensure_recording_type_term(string $slug): int {
    $slug = sanitize_title($slug);
    if ($slug === '') {
        return 0;
    }

    $existing = get_term_by('slug', $slug, 'recording_type');
    if ($existing instanceof WP_Term) {
        return (int) $existing->term_id;
    }

    $label = ucwords(str_replace(['-', '_'], ' ', $slug));
    $inserted = wp_insert_term($label, 'recording_type', ['slug' => $slug]);
    if (is_wp_error($inserted) || !is_array($inserted)) {
        return 0;
    }

    return (int) ($inserted['term_id'] ?? 0);
}

function ll_tools_site_sync_apply_recording_types(int $recording_id, array $recording_types): void {
    if ($recording_id <= 0) {
        return;
    }

    $term_ids = [];
    foreach ($recording_types as $recording_type) {
        $term_id = ll_tools_site_sync_ensure_recording_type_term((string) $recording_type);
        if ($term_id > 0) {
            $term_ids[] = $term_id;
        }
    }

    wp_set_object_terms($recording_id, array_values(array_unique($term_ids)), 'recording_type', false);
}

function ll_tools_site_sync_create_local_recording_from_remote(int $word_id, int $wordset_id, array $remote_record) {
    if ($word_id <= 0) {
        return new WP_Error('ll_tools_site_sync_missing_local_word', __('Could not create the synced recording because the local word is missing.', 'll-tools-text-domain'));
    }

    $remote_recording = (array) ($remote_record['recording'] ?? []);
    $title = trim((string) ($remote_recording['title'] ?? ''));
    if ($title === '') {
        $title = trim((string) get_the_title($word_id));
    }
    if ($title === '') {
        $title = __('Synced recording', 'll-tools-text-domain');
    }

    $status = sanitize_key((string) ($remote_recording['status'] ?? 'publish'));
    if (!in_array($status, ['publish', 'draft', 'pending', 'private', 'future'], true)) {
        $status = 'publish';
    }

    $insert_args = [
        'post_type' => 'word_audio',
        'post_status' => $status,
        'post_parent' => $word_id,
        'post_title' => sanitize_text_field($title),
    ];

    $slug = sanitize_title((string) ($remote_recording['slug'] ?? ''));
    if ($slug !== '') {
        $insert_args['post_name'] = $slug;
    }

    $recording_id = wp_insert_post($insert_args, true);
    if (is_wp_error($recording_id)) {
        return $recording_id;
    }
    $recording_id = (int) $recording_id;
    if ($recording_id <= 0) {
        return new WP_Error('ll_tools_site_sync_recording_create_failed', __('Could not create the synced recording.', 'll-tools-text-domain'));
    }

    $remote_recording_sync_id = trim((string) ($remote_record['sync_id'] ?? ''));
    if ($remote_recording_sync_id !== '') {
        ll_tools_recording_update_post_meta($recording_id, ll_tools_site_sync_uuid_meta_key(), $remote_recording_sync_id);
    }

    $remote_word_sync_id = trim((string) ($remote_record['word']['sync_id'] ?? ''));
    if ($remote_word_sync_id !== '') {
        update_post_meta($word_id, ll_tools_site_sync_uuid_meta_key(), $remote_word_sync_id);
    }

    ll_tools_site_sync_apply_recording_types($recording_id, (array) ($remote_recording['types'] ?? []));
    $written = ll_tools_site_sync_apply_record_values($recording_id, $wordset_id, (array) ($remote_record['values'] ?? []));
    if (is_wp_error($written)) { return $written; }

    return $recording_id;
}

function ll_tools_site_sync_apply_pull_plan(array $plan, int $local_wordset_id): array {
    $summary = [
        'words_created' => 0,
        'records_created' => 0,
        'records_updated' => 0,
        'recordings_reparented' => 0,
        'fields_updated' => 0,
        'media_refs_updated' => 0,
        'sync_ids_linked' => 0,
        'errors' => [],
    ];

    foreach ((array) ($plan['actions'] ?? []) as $action) {
        if (!is_array($action) || !in_array((string) ($action['type'] ?? ''), ['pull', 'link_sync_id', 'create_local_recording'], true)) {
            continue;
        }

        $local_record = (array) ($action['local_record'] ?? []);
        $remote_record = (array) ($action['remote_record'] ?? []);
        if ((string) ($action['type'] ?? '') === 'create_local_recording') {
            $local_word_id = (int) ($local_record['word']['id'] ?? 0);
            if ($local_word_id <= 0) {
                $word_result = ll_tools_site_sync_ensure_local_word_for_remote_record($remote_record, $local_wordset_id);
                if (is_wp_error($word_result)) {
                    $summary['errors'][] = $word_result->get_error_message();
                    continue;
                }

                $local_word_id = (int) ($word_result['word_id'] ?? 0);
                if (!empty($word_result['created'])) {
                    $summary['words_created']++;
                }
            } else {
                $written = ll_tools_site_sync_apply_remote_word_metadata($local_word_id, $local_wordset_id, $remote_record);
                if (is_wp_error($written)) {
                    $summary['errors'][] = $written->get_error_message();
                    continue;
                }
            }

            $created_recording_id = ll_tools_site_sync_create_local_recording_from_remote($local_word_id, $local_wordset_id, $remote_record);
            if (is_wp_error($created_recording_id)) {
                $summary['errors'][] = $created_recording_id->get_error_message();
                continue;
            }

            $summary['records_created']++;
            $summary['fields_updated'] += count((array) ($action['value_fields'] ?? []));
            if (!empty($action['media_fields'])) {
                $media_result = ll_tools_site_sync_apply_record_media_refs((int) $created_recording_id, $local_word_id, $local_wordset_id, $remote_record);
                $summary['media_refs_updated'] += (int) ($media_result['updated'] ?? 0);
                foreach ((array) ($media_result['errors'] ?? []) as $error) {
                    $summary['errors'][] = (string) $error;
                }
            }
            continue;
        }

        $recording_id = (int) ($local_record['recording']['id'] ?? 0);
        if ($recording_id <= 0) {
            $summary['errors'][] = __('Skipped a pull row because the local recording ID was missing.', 'll-tools-text-domain');
            continue;
        }

        $local_sync_id = trim((string) ($local_record['sync_id'] ?? ''));
        $remote_sync_id = trim((string) ($remote_record['sync_id'] ?? ''));
        if ($remote_sync_id !== '' && $local_sync_id !== $remote_sync_id) {
            ll_tools_recording_update_post_meta($recording_id, ll_tools_site_sync_uuid_meta_key(), wp_slash($remote_sync_id));
            if ((string) get_post_meta($recording_id, ll_tools_site_sync_uuid_meta_key(), true) !== $remote_sync_id) {
                $summary['errors'][] = __('The save could not be verified. Reload this recording before editing again.', 'll-tools-text-domain');
                continue;
            }
            $summary['sync_ids_linked']++;
        }

        $remote_word_sync_id = trim((string) ($remote_record['word']['sync_id'] ?? ''));
        $local_word_id = (int) ($local_record['word']['id'] ?? 0);
        $local_word_sync_id = trim((string) ($local_record['word']['sync_id'] ?? ''));
        if ($local_word_id > 0 && $remote_word_sync_id !== '' && $local_word_sync_id !== $remote_word_sync_id) {
            if ($local_word_sync_id !== '' && empty($action['allow_word_sync_relink'])) {
                $word_result = ll_tools_site_sync_ensure_local_word_for_remote_record($remote_record, $local_wordset_id, false);
                if (is_wp_error($word_result)) {
                    $summary['errors'][] = $word_result->get_error_message();
                    continue;
                }

                $target_word_id = (int) ($word_result['word_id'] ?? 0);
                if (!empty($word_result['created'])) {
                    $summary['words_created']++;
                }
                if ($target_word_id > 0 && $target_word_id !== $local_word_id) {
                    $reparented = wp_update_post([
                        'ID' => $recording_id,
                        'post_parent' => $target_word_id,
                    ], true);
                    if (is_wp_error($reparented)) {
                        $summary['errors'][] = $reparented->get_error_message();
                        continue;
                    }
                    $local_word_id = $target_word_id;
                    $summary['recordings_reparented']++;
                }
            } else {
                $written = ll_tools_site_sync_apply_remote_word_metadata($local_word_id, $local_wordset_id, $remote_record);
                if (is_wp_error($written)) {
                    $summary['errors'][] = $written->get_error_message();
                    continue;
                }
                $summary['sync_ids_linked']++;
            }
        }

        if ((string) ($action['type'] ?? '') === 'pull') {
            $written = ll_tools_site_sync_apply_record_fields($recording_id, $local_wordset_id, (array) ($action['values'] ?? []), (array) ($local_record['values'] ?? []));
            if ($written['fields_updated'] > 0) {
                $summary['records_updated']++;
                $summary['fields_updated'] += $written['fields_updated'];
            }
            if ($written['error']) {
                $summary['errors'][] = $written['error']->get_error_message();
                continue;
            }

            if (!empty($action['media_fields'])) {
                $media_result = ll_tools_site_sync_apply_record_media_refs($recording_id, $local_word_id, $local_wordset_id, $remote_record);
                $summary['media_refs_updated'] += (int) ($media_result['updated'] ?? 0);
                foreach ((array) ($media_result['errors'] ?? []) as $error) {
                    $summary['errors'][] = (string) $error;
                }
            }
        }
    }

    return $summary;
}

function ll_tools_site_sync_snapshot_endpoint(WP_REST_Request $request) {
    if (!function_exists('ll_tools_rest_automation_resolve_wordset_term')) {
        return new WP_Error(
            'll_tools_site_sync_rest_unavailable',
            __('LL Tools automation helpers are unavailable.', 'll-tools-text-domain'),
            ['status' => 500]
        );
    }

    $wordset_term = ll_tools_rest_automation_resolve_wordset_term($request);
    if (is_wp_error($wordset_term)) {
        return $wordset_term;
    }

    $surface = ll_tools_site_sync_normalize_surface((string) ($request->get_param('surface') ?? 'transcriptions'));
    $ensure_sync_ids = !($request->get_param('ensure_sync_ids') === '0' || $request->get_param('ensure_sync_ids') === false);
    $include_media = !($request->get_param('include_media') === '0' || $request->get_param('include_media') === false);
    $snapshot_args = ll_tools_site_sync_normalize_snapshot_args([
        'limit' => (int) $request->get_param('per_page'),
    ]);
    $per_page = (int) $snapshot_args['limit'];
    $page = max(1, (int) $request->get_param('page'));
    $offset_param = $request->get_param('offset');
    $offset = is_numeric($offset_param) ? max(0, (int) $offset_param) : ($per_page > 0 ? ($page - 1) * $per_page : 0);
    $snapshot = ll_tools_site_sync_build_snapshot((int) $wordset_term->term_id, $surface, $ensure_sync_ids, [
        'include_media' => $include_media,
        'limit' => $per_page,
        'offset' => $offset,
    ]);
    if (is_wp_error($snapshot)) {
        return $snapshot;
    }

    return rest_ensure_response($snapshot);
}

function ll_tools_site_sync_register_rest_routes(): void {
    register_rest_route('ll-tools/v1', '/wordsets/(?P<wordset>[^/]+)/site-sync/snapshot', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'll_tools_site_sync_snapshot_endpoint',
        'permission_callback' => function (WP_REST_Request $request) {
            if (!function_exists('ll_tools_rest_automation_require_wordset_access')) {
                return new WP_Error(
                    'll_tools_site_sync_rest_unavailable',
                    __('LL Tools automation helpers are unavailable.', 'll-tools-text-domain'),
                    ['status' => 500]
                );
            }
            return ll_tools_rest_automation_require_wordset_access($request);
        },
        'args' => [
            'surface' => [
                'required' => false,
                'type' => 'string',
            ],
            'ensure_sync_ids' => [
                'required' => false,
                'type' => 'boolean',
            ],
            'include_media' => [
                'required' => false,
                'type' => 'boolean',
            ],
            'per_page' => [
                'required' => false,
                'type' => 'integer',
            ],
            'page' => [
                'required' => false,
                'type' => 'integer',
            ],
            'offset' => [
                'required' => false,
                'type' => 'integer',
            ],
        ],
    ]);
}
add_action('rest_api_init', 'll_tools_site_sync_register_rest_routes');
