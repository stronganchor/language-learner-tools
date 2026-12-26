<?php
if (!defined('WPINC')) { die; }
require_once __DIR__ . '/../lib/admin-quiz-counts.php';

// File: includes/post-types/words-post-type.php
/** 
 * Register the "words" custom post type and the "word-category" custom taxonomy.
 * 
 * This file contains the code to define and register the "words" custom post type, which is used to manage vocabulary words.
 * It also registers the "word-category" custom taxonomy, which is used to categorize the vocabulary words.
 */


/**
 * Registers the "words" custom post type.
 *
 * @return void
 */
function ll_tools_register_words_post_type() {

    $labels = [
        "name" => esc_html__( "Words", "ll-tools-text-domain" ),
        "singular_name" => esc_html__( "Word", "ll-tools-text-domain" ),
    ];

    $args = [
        "label" => esc_html__( "Words", "ll-tools-text-domain" ),
        "labels" => $labels,
        "description" => "",
        "public" => true,
        "publicly_queryable" => true,
        "show_ui" => true,
        "show_in_rest" => true,
        "rest_base" => "",
        "rest_controller_class" => "WP_REST_Posts_Controller",
        "rest_namespace" => "wp/v2",
        "has_archive" => false,
        "show_in_menu" => true,
        "show_in_nav_menus" => true,
        "delete_with_user" => false,
        "exclude_from_search" => false,
        "capability_type" => "post",
        "map_meta_cap" => true,
        "hierarchical" => false,
        "can_export" => false,
        "rewrite" => [ "slug" => "words", "with_front" => true ],
        "query_var" => true,
        "supports" => [ "title", "editor", "custom-fields" ],
        "show_in_graphql" => false,
    ];

    register_post_type( "words", $args );
}

add_action( 'init', 'll_tools_register_words_post_type', 0 );

/**
 *  Words metadata functions
 */

if (!defined('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY')) {
    define('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY', '_ll_specific_wrong_answer_ids');
}
if (!defined('LL_TOOLS_SPECIFIC_WRONG_ANSWER_TEXTS_META_KEY')) {
    define('LL_TOOLS_SPECIFIC_WRONG_ANSWER_TEXTS_META_KEY', '_ll_specific_wrong_answer_texts');
}
if (!defined('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION')) {
    define('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION', 'll_tools_specific_wrong_answer_owner_map');
}
if (!defined('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION')) {
    define('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION', 'll_tools_specific_wrong_answer_owner_map_integrity');
}
if (!defined('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_REBUILD_STATE_OPTION')) {
    define('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_REBUILD_STATE_OPTION', 'll_tools_specific_wrong_answer_owner_map_rebuild_state');
}
if (!defined('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_SOURCE_EPOCH_OPTION')) {
    define('LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_SOURCE_EPOCH_OPTION', 'll_tools_specific_wrong_answer_owner_map_source_epoch');
}

// Hook to add the meta boxes
add_action('add_meta_boxes', 'll_tools_add_similar_words_metabox');

/**
 * Adds the Similar Words meta box to the "words" post type.
 *
 * @return void
 */
function ll_tools_add_similar_words_metabox() {
    add_meta_box(
        'similar_words_meta', // ID of the meta box
        __('Similar Words', 'll-tools-text-domain'), // Title of the meta box
        'll_tools_similar_words_metabox_callback', // Callback function
        'words', // Post type
        'side', // Context
        'default' // Priority
    );
}

// The callback function to display the meta box content
function ll_tools_similar_words_metabox_callback($post) {
    // Add a nonce field for security
    wp_nonce_field('similar_words_meta', 'similar_words_meta_nonce');

    // Retrieve the current value if it exists
    $similar_word_id = get_post_meta($post->ID, 'similar_word_id', true);

    // Display the meta box HTML
    echo '<p>' . esc_html__('Enter the Post ID of a word that looks similar:', 'll-tools-text-domain') . '</p>';
    echo '<input type="text" id="similar_word_id" name="similar_word_id" value="' . esc_attr($similar_word_id) . '" class="widefat" />';
    echo '<p>' . esc_html__('Find the Post ID in the list of words. Use numerical ID only.', 'll-tools-text-domain') . '</p>';
}

// Hook to save the post metadata
add_action('save_post', 'll_tools_save_similar_words_metadata');

// Function to save the metadata
function ll_tools_save_similar_words_metadata($post_id) {
    // Check if the nonce is set and valid
    if (!isset($_POST['similar_words_meta_nonce']) || !wp_verify_nonce($_POST['similar_words_meta_nonce'], 'similar_words_meta')) {
        return;
    }

    // Check if the current user has permission to edit the post
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    // Check if the similar word ID is set and save it
    if (isset($_POST['similar_word_id'])) {
        $similar_word_id = sanitize_text_field($_POST['similar_word_id']);
        update_post_meta($post_id, 'similar_word_id', $similar_word_id);
    }
}

function ll_tools_configure_words_image_admin_box(): void {
    remove_meta_box('postimagediv', 'words', 'side');

    add_meta_box(
        'll_tools_linked_word_image_box',
        __('Linked Image', 'll-tools-text-domain'),
        'll_tools_render_words_linked_image_metabox',
        'words',
        'side',
        'low'
    );
}
add_action('add_meta_boxes_words', 'll_tools_configure_words_image_admin_box', 20);

function ll_tools_render_words_linked_image_metabox(WP_Post $post): void {
    $word_id = (int) $post->ID;
    $image_data = function_exists('ll_tools_get_effective_word_image_data_for_word')
        ? ll_tools_get_effective_word_image_data_for_word($word_id, 'medium', true)
        : [
            'word_image_id' => 0,
            'source' => 'none',
        ];
    $image_html = function_exists('ll_tools_get_effective_word_image_html_for_word')
        ? ll_tools_get_effective_word_image_html_for_word($word_id, 'medium', [
            'style' => 'display:block;height:auto;max-width:100%;',
        ], true)
        : '';

    $word_image_id = (int) ($image_data['word_image_id'] ?? 0);
    $image_source = (string) ($image_data['source'] ?? 'none');

    echo '<p>' . esc_html__('Manage images from the linked word image so one change updates connected words.', 'll-tools-text-domain') . '</p>';

    if ($image_html !== '') {
        echo '<div style="margin:0 0 12px 0;">' . $image_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    if ($word_image_id > 0) {
        $edit_link = get_edit_post_link($word_image_id);
        if (is_string($edit_link) && $edit_link !== '') {
            echo '<p><a class="button button-secondary" href="' . esc_url($edit_link) . '">' . esc_html__('Edit linked image', 'll-tools-text-domain') . '</a></p>';
        }

        if ($image_source === 'word') {
            echo '<p class="howto">' . esc_html__('This preview is still falling back to the legacy mirrored thumbnail on the word post. Update the linked image record to finish migrating it.', 'll-tools-text-domain') . '</p>';
        }
    } elseif ($image_html !== '') {
        echo '<p class="howto">' . esc_html__('This word is still using a legacy mirrored thumbnail and does not have a linked image record yet.', 'll-tools-text-domain') . '</p>';
    } else {
        echo '<p class="howto">' . esc_html__('No linked image is available for this word yet.', 'll-tools-text-domain') . '</p>';
    }

    echo '<p class="howto">' . esc_html__('Use the linked image record or the frontend word editor to change images. The standard Featured Image box is hidden during migration.', 'll-tools-text-domain') . '</p>';
}

/**
 * Normalize the configured per-word specific wrong-answer IDs.
 *
 * @param mixed $raw_ids Raw IDs from meta or form input.
 * @param int $self_word_id Word ID the list belongs to (to avoid self-references).
 * @param bool $validate_existing_words Whether to keep only existing `words` posts.
 * @return array
 */
function ll_tools_normalize_specific_wrong_answer_ids($raw_ids, $self_word_id = 0, bool $validate_existing_words = false, ?bool &$complete = null): array {
    $complete = true;
    $tokens = [];
    if (is_string($raw_ids)) {
        $tokens = preg_split('/[\s,]+/', $raw_ids);
    } elseif (is_array($raw_ids)) {
        foreach ($raw_ids as $raw) {
            if (is_string($raw) && (strpos($raw, ',') !== false || strpos($raw, "\n") !== false || strpos($raw, "\r") !== false || strpos($raw, "\t") !== false || strpos($raw, ' ') !== false)) {
                $parts = preg_split('/[\s,]+/', $raw);
                if (is_array($parts)) {
                    $tokens = array_merge($tokens, $parts);
                }
            } else {
                $tokens[] = $raw;
            }
        }
    } elseif ($raw_ids !== null && $raw_ids !== '') {
        $tokens = [$raw_ids];
    }

    $self_word_id = (int) $self_word_id;
    $ids = [];
    foreach ((array) $tokens as $token) {
        $id = (int) $token;
        if ($id <= 0) {
            continue;
        }
        if ($self_word_id > 0 && $id === $self_word_id) {
            continue;
        }
        $ids[$id] = true;
    }

    $ids = array_map('intval', array_keys($ids));
    if (empty($ids) || !$validate_existing_words) {
        return $ids;
    }

    global $wpdb;
    $wpdb->last_error = '';
    $existing = get_posts([
        'post_type'        => 'words',
        'post_status'      => ['publish', 'draft', 'pending', 'future', 'private'],
        'post__in'         => $ids,
        'posts_per_page'   => -1,
        'fields'           => 'ids',
        'orderby'          => 'post__in',
        'no_found_rows'    => true,
        'cache_results'    => false,
        'suppress_filters' => true,
    ]);
    $complete = $wpdb->last_error === '';
    if (!$complete) {
        return $ids;
    }
    $existing_lookup = [];
    foreach ((array) $existing as $existing_id) {
        $existing_lookup[(int) $existing_id] = true;
    }

    return array_values(array_filter($ids, function ($id) use ($existing_lookup) {
        return isset($existing_lookup[(int) $id]);
    }));
}

/**
 * Build a normalized comparison key for specific wrong-answer text.
 *
 * @param string $text
 * @return string
 */
function ll_tools_specific_wrong_answer_text_key(string $text): string {
    $text = trim((string) wp_strip_all_tags($text));
    if ($text === '') {
        return '';
    }
    $text = preg_replace('/\s+/', ' ', $text);
    if (function_exists('mb_strtolower')) {
        return mb_strtolower((string) $text, 'UTF-8');
    }
    return strtolower((string) $text);
}

/**
 * Normalize configured per-word specific wrong-answer texts.
 *
 * @param mixed $raw_texts Raw text list from meta or form input.
 * @param string $exclude_text Text to exclude (usually the correct answer title).
 * @return array<int,string>
 */
function ll_tools_normalize_specific_wrong_answer_texts($raw_texts, string $exclude_text = ''): array {
    $tokens = [];
    if (is_string($raw_texts)) {
        $tokens = preg_split('/[\r\n]+/', $raw_texts);
    } elseif (is_array($raw_texts)) {
        foreach ($raw_texts as $raw) {
            if (is_string($raw) && (strpos($raw, "\n") !== false || strpos($raw, "\r") !== false)) {
                $parts = preg_split('/[\r\n]+/', $raw);
                if (is_array($parts)) {
                    $tokens = array_merge($tokens, $parts);
                }
            } else {
                $tokens[] = $raw;
            }
        }
    } elseif ($raw_texts !== null && $raw_texts !== '') {
        $tokens = [$raw_texts];
    }

    $exclude_key = ll_tools_specific_wrong_answer_text_key($exclude_text);
    $normalized = [];
    foreach ((array) $tokens as $token) {
        $text = sanitize_text_field((string) $token);
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        if ($text === '') {
            continue;
        }
        $key = ll_tools_specific_wrong_answer_text_key($text);
        if ($key === '' || $key === $exclude_key) {
            continue;
        }
        if (!isset($normalized[$key])) {
            $normalized[$key] = $text;
        }
    }

    return array_values($normalized);
}

/**
 * Get specific wrong-answer texts configured on a single word.
 *
 * @param int $word_id
 * @return array<int,string>
 */
function ll_tools_get_word_specific_wrong_answer_texts($word_id): array {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return [];
    }
    $raw = get_post_meta($word_id, LL_TOOLS_SPECIFIC_WRONG_ANSWER_TEXTS_META_KEY, true);
    $exclude = (string) get_the_title($word_id);
    return ll_tools_normalize_specific_wrong_answer_texts($raw, $exclude);
}

/**
 * Get specific wrong-answer IDs configured on a single word.
 *
 * @param int $word_id
 * @return array
 */
function ll_tools_get_word_specific_wrong_answer_ids($word_id): array {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return [];
    }
    $raw = get_post_meta($word_id, LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY, true);
    return ll_tools_normalize_specific_wrong_answer_ids($raw, $word_id, false);
}

function ll_tools_specific_wrong_answer_owner_map_hash(array $map): string {
    return 'v1:' . md5(maybe_serialize($map));
}

function ll_tools_specific_wrong_answer_owner_map_payload_generation($map): string {
    if (!is_array($map)) {
        return '';
    }
    $generation = isset($map['__ll_tools_generation']) && is_scalar($map['__ll_tools_generation'])
        ? sanitize_key((string) $map['__ll_tools_generation'])
        : '';
    return $generation;
}

/** @return array<int|string,mixed> */
function ll_tools_specific_wrong_answer_owner_map_pack(
    array $map,
    string $generation,
    ?int $source_epoch = null
): array {
    $payload = ll_tools_specific_wrong_answer_owner_map_normalize($map);
    $payload['__ll_tools_generation'] = sanitize_key($generation);
    $payload['__ll_tools_schema'] = 2;
    $payload['__ll_tools_source_epoch'] = $source_epoch !== null
        ? max(0, $source_epoch)
        : ll_tools_specific_wrong_answer_owner_map_source_epoch();
    return $payload;
}

function ll_tools_specific_wrong_answer_owner_map_payload_source_epoch($map): int {
    if (!is_array($map) || !isset($map['__ll_tools_source_epoch']) || !is_numeric($map['__ll_tools_source_epoch'])) {
        return -1;
    }
    return max(0, (int) $map['__ll_tools_source_epoch']);
}

function ll_tools_specific_wrong_answer_owner_map_source_epoch(bool $fresh = false): int {
    if (!$fresh) {
        return max(0, (int) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_SOURCE_EPOCH_OPTION, 0));
    }
    global $wpdb;
    $wpdb->last_error = '';
    $value = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
        LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_SOURCE_EPOCH_OPTION
    ));
    return $wpdb->last_error === '' && ($value === null || is_numeric($value))
        ? max(0, (int) $value)
        : -1;
}

function ll_tools_specific_wrong_answer_owner_map_integrity(bool $fresh = false): string {
    if (!$fresh) {
        return (string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '');
    }
    global $wpdb;
    $wpdb->last_error = '';
    $value = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
        LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION
    ));
    return $wpdb->last_error === '' && is_scalar($value) ? (string) $value : '';
}

function ll_tools_specific_wrong_answer_owner_map_payload_fresh() {
    global $wpdb;
    $wpdb->last_error = '';
    $value = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
        LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION
    ));
    return $wpdb->last_error === '' ? maybe_unserialize($value) : null;
}

function ll_tools_bump_specific_wrong_answer_owner_map_source_epoch(): int {
    global $wpdb;

    $updated = $wpdb->query($wpdb->prepare(
        "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
         VALUES (%s, %s, %s)
         ON DUPLICATE KEY UPDATE option_value = CAST(option_value AS UNSIGNED) + 1",
        LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_SOURCE_EPOCH_OPTION,
        '1',
        'no'
    ));
    wp_cache_delete(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_SOURCE_EPOCH_OPTION, 'options');
    wp_cache_delete('alloptions', 'options');
    if ($updated === false) {
        return -1;
    }
    return ll_tools_specific_wrong_answer_owner_map_source_epoch(true);
}

function ll_tools_specific_wrong_answer_owner_map_is_complete($map, bool $fresh_integrity = false): bool {
    if (!is_array($map)) {
        return false;
    }
    $integrity = ll_tools_specific_wrong_answer_owner_map_integrity($fresh_integrity);
    $generation = ll_tools_specific_wrong_answer_owner_map_payload_generation($map);
    $payload_source_epoch = ll_tools_specific_wrong_answer_owner_map_payload_source_epoch($map);
    $current_source_epoch = ll_tools_specific_wrong_answer_owner_map_source_epoch($fresh_integrity);
    // The stable marker must name the generation embedded in the map option.
    // This keeps the hot-path check O(1) while making a stale-writer overwrite
    // fail closed instead of trusting whichever array happened to land last.
    return $generation !== ''
        && $payload_source_epoch >= 0
        && $payload_source_epoch === $current_source_epoch
        && hash_equals('v2:' . $generation, $integrity);
}

/** @return array<int,int[]> */
function ll_tools_specific_wrong_answer_owner_map_normalize($raw): array {
    if (!is_array($raw)) {
        return [];
    }

    $normalized = [];
    foreach ($raw as $wrong_id_raw => $owner_ids_raw) {
        $wrong_id = (int) $wrong_id_raw;
        if ($wrong_id <= 0 || !is_array($owner_ids_raw)) {
            continue;
        }
        $owner_lookup = [];
        foreach ($owner_ids_raw as $owner_id_raw) {
            $owner_id = (int) $owner_id_raw;
            if ($owner_id > 0) {
                $owner_lookup[$owner_id] = true;
            }
        }
        if ($owner_lookup === []) {
            continue;
        }
        $owner_ids = array_map('intval', array_keys($owner_lookup));
        sort($owner_ids, SORT_NUMERIC);
        $normalized[$wrong_id] = $owner_ids;
    }
    ksort($normalized, SORT_NUMERIC);
    return $normalized;
}

/**
 * Acquire the reverse-map writer fence without displacing another writer.
 *
 * @param string|null $expected_integrity Null accepts the current stable marker.
 * @return string Dirty token, or an empty string when another writer won.
 */
function ll_tools_specific_wrong_answer_owner_map_acquire_writer(?string $expected_integrity = null): string {
    global $wpdb;

    $current_raw = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, null);
    $current = is_scalar($current_raw) ? (string) $current_raw : '';
    if ($expected_integrity !== null && !hash_equals($expected_integrity, $current)) {
        return '';
    }
    if (strpos($current, 'stale-error:') === 0) {
        return '';
    }
    if (strpos($current, 'dirty:') === 0) {
        $parts = explode(':', $current, 3);
        $started_at = isset($parts[1]) && ctype_digit((string) $parts[1]) ? (int) $parts[1] : 0;
        $stale_after = max(300, (int) apply_filters('ll_tools_specific_wrong_answer_owner_writer_stale_after', 10 * MINUTE_IN_SECONDS));
        if ($started_at > 0 && (time() - $started_at) < $stale_after) {
            return '';
        }
        // Pre-fence dirty markers carried no timestamp. Treat those as stale so
        // the scheduled maintenance rebuild can recover an interrupted upgrade.
    }

    $dirty_marker = 'dirty:' . time() . ':' . wp_generate_uuid4();
    if ($current_raw === null) {
        if (!add_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, $dirty_marker, '', false)) {
            return '';
        }
    } else {
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options}
             SET option_value = %s
             WHERE option_name = %s AND option_value = %s",
            $dirty_marker,
            LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION,
            $current
        ));
        if ($updated !== 1) {
            return '';
        }
        wp_cache_delete(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, 'options');
        wp_cache_delete('alloptions', 'options');
    }

    return (string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '') === $dirty_marker
        ? $dirty_marker
        : '';
}

/** Restore the previous stable marker when a writer failed before publishing. */
function ll_tools_specific_wrong_answer_owner_map_abandon_writer(string $dirty_marker, ?string $fallback_integrity): void {
    global $wpdb;

    if ($dirty_marker === '') {
        return;
    }
    if ($fallback_integrity === null) {
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION,
            $dirty_marker
        ));
    } else {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options}
             SET option_value = %s
             WHERE option_name = %s AND option_value = %s",
            $fallback_integrity,
            LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION,
            $dirty_marker
        ));
    }
    wp_cache_delete(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, 'options');
    wp_cache_delete('alloptions', 'options');
}

/** Publish one normalized map while the caller owns the dirty-token fence. */
function ll_tools_specific_wrong_answer_owner_map_publish(array $map, string $dirty_marker, ?int $expected_source_epoch = null): bool {
    global $wpdb;

    if ($dirty_marker === ''
        || ($expected_source_epoch !== null && $expected_source_epoch < 0)
        || (string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '') !== $dirty_marker
        || ($expected_source_epoch !== null && ll_tools_specific_wrong_answer_owner_map_source_epoch(true) !== $expected_source_epoch)) {
        return false;
    }

    $map = ll_tools_specific_wrong_answer_owner_map_normalize($map);
    $generation = sanitize_key(wp_generate_uuid4());
    if ($generation === '') {
        return false;
    }
    $publish_source_epoch = $expected_source_epoch !== null
        ? max(0, $expected_source_epoch)
        : ll_tools_specific_wrong_answer_owner_map_source_epoch(true);
    if ($publish_source_epoch < 0) {
        return false;
    }
    $payload = ll_tools_specific_wrong_answer_owner_map_pack($map, $generation, $publish_source_epoch);
    update_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION, $payload, false);
    $stored_map = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION, null);
    if (!is_array($stored_map)
        || ll_tools_specific_wrong_answer_owner_map_payload_generation($stored_map) !== $generation
        || ll_tools_specific_wrong_answer_owner_map_payload_source_epoch($stored_map) !== $publish_source_epoch
        || ll_tools_specific_wrong_answer_owner_map_normalize($stored_map) !== $map
        || (string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '') !== $dirty_marker
        || ($expected_source_epoch !== null && ll_tools_specific_wrong_answer_owner_map_source_epoch(true) !== $expected_source_epoch)) {
        return false;
    }

    $integrity = 'v2:' . $generation;
    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options}
         SET option_value = %s
         WHERE option_name = %s AND option_value = %s",
        $integrity,
        LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION,
        $dirty_marker
    ));
    wp_cache_delete(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, 'options');
    wp_cache_delete('alloptions', 'options');

    if ($updated !== 1) {
        return false;
    }

    // A stale writer may have passed its pre-write token check immediately
    // before another worker took over. Re-read both rows after the integrity
    // CAS; a generation mismatch is never considered complete.
    $published_payload = ll_tools_specific_wrong_answer_owner_map_payload_fresh();
    $published_integrity = ll_tools_specific_wrong_answer_owner_map_integrity(true);
    $published = is_array($published_payload)
        && hash_equals($generation, ll_tools_specific_wrong_answer_owner_map_payload_generation($published_payload))
        && ll_tools_specific_wrong_answer_owner_map_payload_source_epoch($published_payload) === $publish_source_epoch
        && hash_equals($integrity, $published_integrity)
        && ($expected_source_epoch === null || ll_tools_specific_wrong_answer_owner_map_source_epoch(true) === $expected_source_epoch);
    if (!$published) {
        $recovery_marker = 'dirty:' . time() . ':' . wp_generate_uuid4();
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options}
             SET option_value = %s
             WHERE option_name = %s AND option_value = %s",
            $recovery_marker,
            LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION,
            $integrity
        ));
        wp_cache_delete(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, 'options');
        wp_cache_delete('alloptions', 'options');
        return false;
    }

    return true;
}

function ll_tools_specific_wrong_answer_owner_map_repair_failed(): void {
    ll_tools_schedule_specific_wrong_answer_owner_map_rebuild();
    if (function_exists('ll_tools_bump_quiz_content_cache_epoch')) {
        ll_tools_bump_quiz_content_cache_epoch([], false);
    }
}

/**
 * Apply one bounded mutation to the last complete materialization.
 *
 * @param callable $mutator function(array<int,int[]>): array<int,int[]>
 */
function ll_tools_specific_wrong_answer_owner_map_mutate(callable $mutator): bool {
    $source_epoch = ll_tools_specific_wrong_answer_owner_map_source_epoch(true);
    if ($source_epoch < 0) {
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(5);
        return false;
    }
    $raw = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION, null);
    if (!is_array($raw)) {
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(5);
        return false;
    }

    $raw_generation = ll_tools_specific_wrong_answer_owner_map_payload_generation($raw);
    $raw_source_epoch = ll_tools_specific_wrong_answer_owner_map_payload_source_epoch($raw);
    $integrity = ll_tools_specific_wrong_answer_owner_map_integrity(true);
    $expected_integrity = $raw_generation !== '' ? 'v2:' . $raw_generation : '';
    $stable_snapshot = $expected_integrity !== ''
        && hash_equals($expected_integrity, $integrity)
        && $raw_source_epoch === $source_epoch;
    $recoverable_single_mutation = $source_epoch > 0
        && $raw_source_epoch === ($source_epoch - 1)
        && strpos($integrity, 'stale:' . $source_epoch . ':') === 0;
    if (!$stable_snapshot && !$recoverable_single_mutation) {
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(5);
        return false;
    }
    $current = ll_tools_specific_wrong_answer_owner_map_normalize($raw);
    $next = ll_tools_specific_wrong_answer_owner_map_normalize($mutator($current));
    if ($next === $current && !$recoverable_single_mutation) {
        return true;
    }

    $dirty_marker = ll_tools_specific_wrong_answer_owner_map_acquire_writer($integrity);
    if ($dirty_marker === '') {
        ll_tools_specific_wrong_answer_owner_map_repair_failed();
        return false;
    }
    if (!ll_tools_specific_wrong_answer_owner_map_publish($next, $dirty_marker, $source_epoch)) {
        if ((string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '') === $dirty_marker) {
            $fallback = ll_tools_specific_wrong_answer_owner_map_source_epoch(true) === $source_epoch
                ? $integrity
                : 'stale:' . ll_tools_specific_wrong_answer_owner_map_source_epoch(true) . ':' . wp_generate_uuid4();
            ll_tools_specific_wrong_answer_owner_map_abandon_writer($dirty_marker, $fallback);
        }
        ll_tools_specific_wrong_answer_owner_map_repair_failed();
        return false;
    }
    return true;
}

function ll_tools_repair_specific_wrong_answer_owner_map_for_owner(int $owner_id, array $previous_ids, array $next_ids): bool {
    $owner_id = max(0, $owner_id);
    if ($owner_id <= 0) {
        return false;
    }
    $previous_ids = ll_tools_normalize_specific_wrong_answer_ids($previous_ids, $owner_id, false);
    $next_ids = ll_tools_normalize_specific_wrong_answer_ids($next_ids, $owner_id, false);

    return ll_tools_specific_wrong_answer_owner_map_mutate(static function (array $map) use ($owner_id, $previous_ids, $next_ids): array {
        foreach ($previous_ids as $wrong_id) {
            $wrong_id = (int) $wrong_id;
            $owners = array_values(array_filter(array_map('intval', (array) ($map[$wrong_id] ?? [])), static function (int $candidate_owner_id) use ($owner_id): bool {
                return $candidate_owner_id > 0 && $candidate_owner_id !== $owner_id;
            }));
            if ($owners === []) {
                unset($map[$wrong_id]);
            } else {
                $map[$wrong_id] = $owners;
            }
        }
        foreach ($next_ids as $wrong_id) {
            $wrong_id = (int) $wrong_id;
            if ($wrong_id <= 0) {
                continue;
            }
            $owners = array_values(array_unique(array_merge((array) ($map[$wrong_id] ?? []), [$owner_id])));
            sort($owners, SORT_NUMERIC);
            $map[$wrong_id] = $owners;
        }
        return $map;
    });
}

function ll_tools_repair_specific_wrong_answer_owner_map_for_deleted_word(int $word_id, array $owned_wrong_ids): bool {
    $word_id = max(0, $word_id);
    if ($word_id <= 0) {
        return false;
    }
    $owned_wrong_ids = ll_tools_normalize_specific_wrong_answer_ids($owned_wrong_ids, $word_id, false);

    return ll_tools_specific_wrong_answer_owner_map_mutate(static function (array $map) use ($word_id, $owned_wrong_ids): array {
        foreach ($owned_wrong_ids as $wrong_id) {
            $wrong_id = (int) $wrong_id;
            $owners = array_values(array_filter(array_map('intval', (array) ($map[$wrong_id] ?? [])), static function (int $candidate_owner_id) use ($word_id): bool {
                return $candidate_owner_id > 0 && $candidate_owner_id !== $word_id;
            }));
            if ($owners === []) {
                unset($map[$wrong_id]);
            } else {
                $map[$wrong_id] = $owners;
            }
        }
        unset($map[$word_id]);
        return $map;
    });
}

/**
 * Establish a durable empty materialization with a bounded existence probe.
 * This keeps fresh sites and tests on the narrow path without triggering the
 * full maintenance rebuild from a public read.
 */
function ll_tools_specific_wrong_answer_owner_map_initialize_empty_if_unused(): bool {
    $raw = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION, null);
    if (is_array($raw)) {
        $complete = ll_tools_specific_wrong_answer_owner_map_is_complete($raw);
        if ($complete) {
            return true;
        }
        $integrity = (string) get_option(
            LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION,
            ''
        );
        if ($raw !== [] || $integrity !== '') {
            // Legacy/unverified arrays must fail closed, but they must also
            // have a path to recovery from an anonymous quiz-catalog request.
            // The scheduled worker is bounded and publishes atomically.
            ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(5);
            return false;
        }
        // An exact legacy empty array with no writer/integrity marker can use
        // the same fenced empty-source proof as a missing option. This avoids
        // making quiz payload hydration depend on a delayed WP-Cron repair on
        // older sites that never configured specific wrong answers.
    }
    if ((string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '') !== '') {
        return false;
    }

    global $wpdb;
    $statuses = ['publish', 'draft', 'pending', 'future', 'private'];
    $status_placeholders = implode(',', array_fill(0, count($statuses), '%s'));
    $has_owner = static function () use ($wpdb, $statuses, $status_placeholders): ?bool {
        $wpdb->last_error = '';
        $found = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1
             FROM {$wpdb->postmeta} AS postmeta
             INNER JOIN {$wpdb->posts} AS posts ON posts.ID = postmeta.post_id
             WHERE postmeta.meta_key = %s
               AND posts.post_type = %s
               AND posts.post_status IN ({$status_placeholders})
             LIMIT 1",
            array_merge([LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY, 'words'], $statuses)
        ));
        return $wpdb->last_error === '' ? $found : null;
    };

    $initial_probe = $has_owner();
    if ($initial_probe !== false) {
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild();
        return false;
    }

    $dirty_marker = ll_tools_specific_wrong_answer_owner_map_acquire_writer('');
    if ($dirty_marker === '') {
        return false;
    }

    // Fence the probe-to-publish race. A concurrent first owner observes the
    // dirty marker, fails its incremental repair closed, and queues a rebuild.
    $fenced_probe = $has_owner();
    if ($fenced_probe !== false) {
        ll_tools_specific_wrong_answer_owner_map_abandon_writer($dirty_marker, null);
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild();
        return false;
    }

    $published = ll_tools_specific_wrong_answer_owner_map_publish(
        [],
        $dirty_marker,
        ll_tools_specific_wrong_answer_owner_map_source_epoch(true)
    );
    if (!$published && (string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '') === $dirty_marker) {
        ll_tools_specific_wrong_answer_owner_map_abandon_writer($dirty_marker, null);
    }
    return $published;
}

/**
 * Build and persist reverse ownership map: wrong-answer word ID => owner word IDs.
 *
 * @return array
 */
function ll_tools_rebuild_specific_wrong_answer_owner_map(): array {
    global $wpdb;
    $source_epoch = ll_tools_specific_wrong_answer_owner_map_source_epoch(true);
    $last_known_map = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION, []);
    $last_known_map = ll_tools_specific_wrong_answer_owner_map_normalize($last_known_map);
    if ($source_epoch < 0) {
        $GLOBALS['ll_tools_specific_wrong_answer_owner_map_rebuild_complete'] = false;
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild();
        return $last_known_map;
    }
    $previous_integrity_raw = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, null);
    $previous_integrity = is_scalar($previous_integrity_raw) ? (string) $previous_integrity_raw : '';
    $fallback_integrity = $previous_integrity !== '' && strpos($previous_integrity, 'dirty:') !== 0
        ? $previous_integrity
        : null;
    $dirty_marker = ll_tools_specific_wrong_answer_owner_map_acquire_writer();
    if ($dirty_marker === '') {
        $GLOBALS['ll_tools_specific_wrong_answer_owner_map_rebuild_complete'] = false;
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild();
        return $last_known_map;
    }

    $wpdb->last_error = '';
    $owner_ids = get_posts([
        'post_type'        => 'words',
        'post_status'      => ['publish', 'draft', 'pending', 'future', 'private'],
        'posts_per_page'   => -1,
        'fields'           => 'ids',
        'no_found_rows'    => true,
        'cache_results'    => false,
        'suppress_filters' => true,
        'meta_query'       => [
            [
                'key'     => LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY,
                'compare' => 'EXISTS',
            ],
        ],
    ]);
    $rebuild_complete = $wpdb->last_error === '';

    $owner_to_wrong_ids = [];
    $all_wrong_ids = [];
    foreach ((array) $owner_ids as $owner_id_raw) {
        $owner_id = (int) $owner_id_raw;
        if ($owner_id <= 0) {
            continue;
        }
        $wrong_ids = ll_tools_get_word_specific_wrong_answer_ids($owner_id);
        if (empty($wrong_ids)) {
            continue;
        }
        $owner_to_wrong_ids[$owner_id] = $wrong_ids;
        foreach ($wrong_ids as $wrong_id) {
            $all_wrong_ids[(int) $wrong_id] = true;
        }
    }

    $existing_wrong_lookup = [];
    if (!empty($all_wrong_ids)) {
        $wpdb->last_error = '';
        $existing_wrong_ids = get_posts([
            'post_type'        => 'words',
            'post_status'      => ['publish', 'draft', 'pending', 'future', 'private'],
            'post__in'         => array_map('intval', array_keys($all_wrong_ids)),
            'posts_per_page'   => -1,
            'fields'           => 'ids',
            'orderby'          => 'post__in',
            'no_found_rows'    => true,
            'cache_results'    => false,
            'suppress_filters' => true,
        ]);
        $rebuild_complete = $rebuild_complete && $wpdb->last_error === '';
        foreach ((array) $existing_wrong_ids as $wrong_id_raw) {
            $existing_wrong_lookup[(int) $wrong_id_raw] = true;
        }
    }

    $map = [];
    foreach ($owner_to_wrong_ids as $owner_id => $wrong_ids) {
        foreach ((array) $wrong_ids as $wrong_id_raw) {
            $wrong_id = (int) $wrong_id_raw;
            if ($wrong_id <= 0 || !isset($existing_wrong_lookup[$wrong_id])) {
                continue;
            }
            if (!isset($map[$wrong_id])) {
                $map[$wrong_id] = [];
            }
            $map[$wrong_id][$owner_id] = true;
        }
    }

    $normalized = [];
    foreach ($map as $wrong_id => $owners_lookup) {
        $owners = array_map('intval', array_keys((array) $owners_lookup));
        sort($owners, SORT_NUMERIC);
        if (!empty($owners)) {
            $normalized[(int) $wrong_id] = $owners;
        }
    }
    $normalized = ll_tools_specific_wrong_answer_owner_map_normalize($normalized);

    if (!$rebuild_complete) {
        ll_tools_specific_wrong_answer_owner_map_abandon_writer($dirty_marker, $fallback_integrity);
    } else {
        $rebuild_complete = ll_tools_specific_wrong_answer_owner_map_publish($normalized, $dirty_marker, $source_epoch);
        if (!$rebuild_complete && (string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '') === $dirty_marker) {
            $publish_fallback = ll_tools_specific_wrong_answer_owner_map_source_epoch(true) === $source_epoch
                ? $fallback_integrity
                : 'stale:' . ll_tools_specific_wrong_answer_owner_map_source_epoch(true) . ':' . wp_generate_uuid4();
            ll_tools_specific_wrong_answer_owner_map_abandon_writer($dirty_marker, $publish_fallback);
        }
    }
    $GLOBALS['ll_tools_specific_wrong_answer_owner_map_rebuild_complete'] = $rebuild_complete;
    if (!$rebuild_complete) {
        ll_tools_specific_wrong_answer_owner_map_repair_failed();
    }

    if ($rebuild_complete && function_exists('ll_tools_bump_quiz_content_cache_epoch')) {
        // A maintenance rebuild can affect arbitrary owner/reference scopes.
        // Rotate one conservative content epoch instead of issuing one term
        // query and version write per word in the site-wide materialization.
        ll_tools_bump_quiz_content_cache_epoch([], false);
    }

    return $rebuild_complete ? $normalized : $last_known_map;
}

/**
 * Read reverse ownership map for specific wrong answers.
 *
 * @param array<int,int>|null $candidate_word_ids Optional wrong-answer IDs to normalize.
 * @return array
 */
function ll_tools_get_specific_wrong_answer_owner_map(?array $candidate_word_ids = null): array {
    if ($candidate_word_ids !== null) {
        $candidate_word_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_word_ids), static function ($word_id): bool {
            return $word_id > 0;
        })));
        if (empty($candidate_word_ids)) {
            return [];
        }
    }

    $raw = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION, null);
    $snapshot = $raw;
    $map_complete = ll_tools_specific_wrong_answer_owner_map_is_complete($raw);
    $GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete'] = $map_complete;
    if (!$map_complete) {
        $GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete'] = false;
        $raw = [];
    } else {
        $GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete'] = true;
    }
    if ($candidate_word_ids !== null) {
        $raw = array_intersect_key($raw, array_fill_keys($candidate_word_ids, true));
    }

    $normalized = [];
    foreach ($raw as $wrong_id_raw => $owners_raw) {
        $wrong_id = (int) $wrong_id_raw;
        if ($wrong_id <= 0 || !is_array($owners_raw)) {
            continue;
        }
        $owners_lookup = [];
        foreach ($owners_raw as $owner_id_raw) {
            $owner_id = (int) $owner_id_raw;
            if ($owner_id > 0) {
                $owners_lookup[$owner_id] = true;
            }
        }
        if (empty($owners_lookup)) {
            continue;
        }
        $owners = array_map('intval', array_keys($owners_lookup));
        sort($owners, SORT_NUMERIC);
        $normalized[$wrong_id] = $owners;
    }
    ksort($normalized, SORT_NUMERIC);
    if (!ll_tools_specific_wrong_answer_owner_map_is_complete($snapshot, true)) {
        $GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete'] = false;
        return [];
    }
    return $normalized;
}

/**
 * Read the materialized reverse map while preserving whether a fallback
 * rebuild observed every owner row.
 *
 * @return array{owner_map:array<int,int[]>,complete:bool}
 */
function ll_tools_get_specific_wrong_answer_owner_scope(array $candidate_word_ids): array {
    $candidate_word_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($candidate_word_ids)) {
        return ['owner_map' => [], 'complete' => true];
    }

    unset($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete']);
    $owner_map = ll_tools_get_specific_wrong_answer_owner_map($candidate_word_ids);
    $read_complete = !empty($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete']);

    $owner_limit = max(50, min(5000, (int) apply_filters('ll_tools_specific_wrong_answer_scope_owner_limit', 500)));
    $bounded_owner_map = [];
    $owner_lookup = [];
    $owner_overflow = false;
    foreach ($owner_map as $wrong_id => $owner_ids) {
        foreach ((array) $owner_ids as $owner_id_raw) {
            $owner_id = (int) $owner_id_raw;
            if ($owner_id <= 0) {
                continue;
            }
            if (!isset($owner_lookup[$owner_id]) && count($owner_lookup) >= $owner_limit) {
                $owner_overflow = true;
                continue;
            }
            $owner_lookup[$owner_id] = true;
            $bounded_owner_map[(int) $wrong_id][] = $owner_id;
        }
    }

    return [
        'owner_map' => $bounded_owner_map,
        'complete' => !$owner_overflow && $read_complete,
    ];
}

/**
 * Process one bounded batch of the durable reverse-index rebuild.
 *
 * The staging map is checkpointed between cron runs. Source-meta mutations
 * advance a separate epoch; a worker that did not observe a stable epoch is
 * discarded and restarted instead of publishing a stale generation.
 */
function ll_tools_run_specific_wrong_answer_owner_map_rebuild_batch(): void {
    global $wpdb;

    $integrity = ll_tools_specific_wrong_answer_owner_map_integrity(true);
    if (strpos($integrity, 'stale-error:') === 0) {
        $repaired_source_epoch = ll_tools_bump_specific_wrong_answer_owner_map_source_epoch();
        if ($repaired_source_epoch < 0) {
            ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(MINUTE_IN_SECONDS);
            return;
        }
        $repaired_marker = 'stale:' . $repaired_source_epoch . ':' . wp_generate_uuid4();
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options}
             SET option_value = %s
             WHERE option_name = %s AND option_value = %s",
            $repaired_marker,
            LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION,
            $integrity
        ));
        wp_cache_delete(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, 'options');
        wp_cache_delete('alloptions', 'options');
        if ($updated !== 1) {
            ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(5);
            return;
        }
        delete_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_REBUILD_STATE_OPTION);
    }

    $source_epoch = ll_tools_specific_wrong_answer_owner_map_source_epoch(true);
    if ($source_epoch < 0) {
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(MINUTE_IN_SECONDS);
        return;
    }
    $state = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_REBUILD_STATE_OPTION, []);
    if (!is_array($state)
        || (int) ($state['schema'] ?? 0) !== 1
        || (int) ($state['source_epoch'] ?? -1) !== $source_epoch
        || !isset($state['map'])
        || !is_array($state['map'])) {
        $state = [
            'schema' => 1,
            'source_epoch' => $source_epoch,
            'cursor' => 0,
            'map' => [],
            'started_at' => time(),
            'updated_at' => time(),
        ];
    }

    $batch_size = max(25, min(250, (int) apply_filters(
        'll_tools_specific_wrong_answer_owner_rebuild_batch_size',
        100
    )));
    $statuses = ['publish', 'draft', 'pending', 'future', 'private'];
    $status_placeholders = implode(',', array_fill(0, count($statuses), '%s'));
    $cursor = max(0, (int) ($state['cursor'] ?? 0));
    $wpdb->last_error = '';
    $owner_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT posts.ID
         FROM {$wpdb->postmeta} AS postmeta
         INNER JOIN {$wpdb->posts} AS posts ON posts.ID = postmeta.post_id
         WHERE postmeta.meta_key = %s
           AND posts.post_type = %s
           AND posts.post_status IN ({$status_placeholders})
           AND posts.ID > %d
         ORDER BY posts.ID ASC
         LIMIT %d",
        array_merge(
            [LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY, 'words'],
            $statuses,
            [$cursor, $batch_size + 1]
        )
    ));
    if ($wpdb->last_error !== '') {
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(MINUTE_IN_SECONDS);
        return;
    }

    $owner_ids = array_values(array_filter(array_map('intval', (array) $owner_ids), static function (int $owner_id): bool {
        return $owner_id > 0;
    }));
    $has_more = count($owner_ids) > $batch_size;
    if ($has_more) {
        $owner_ids = array_slice($owner_ids, 0, $batch_size);
    }

    $owner_to_wrong_ids = [];
    $candidate_wrong_ids = [];
    if (!empty($owner_ids)) {
        $wpdb->last_error = '';
        update_meta_cache('post', $owner_ids);
        if ($wpdb->last_error !== '') {
            ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(MINUTE_IN_SECONDS);
            return;
        }
        foreach ($owner_ids as $owner_id) {
            $wrong_ids = ll_tools_get_word_specific_wrong_answer_ids($owner_id);
            if (empty($wrong_ids)) {
                continue;
            }
            $owner_to_wrong_ids[$owner_id] = $wrong_ids;
            foreach ($wrong_ids as $wrong_id) {
                $wrong_id = (int) $wrong_id;
                if ($wrong_id > 0) {
                    $candidate_wrong_ids[$wrong_id] = true;
                }
            }
        }
    }

    $existing_wrong_lookup = [];
    foreach (array_chunk(array_map('intval', array_keys($candidate_wrong_ids)), 500) as $wrong_id_chunk) {
        if (empty($wrong_id_chunk)) {
            continue;
        }
        $id_placeholders = implode(',', array_fill(0, count($wrong_id_chunk), '%d'));
        $wpdb->last_error = '';
        $existing_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID
             FROM {$wpdb->posts}
             WHERE post_type = %s
               AND post_status IN ({$status_placeholders})
               AND ID IN ({$id_placeholders})",
            array_merge(['words'], $statuses, $wrong_id_chunk)
        ));
        if ($wpdb->last_error !== '') {
            ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(MINUTE_IN_SECONDS);
            return;
        }
        foreach ((array) $existing_ids as $existing_id) {
            $existing_wrong_lookup[(int) $existing_id] = true;
        }
    }

    $map = ll_tools_specific_wrong_answer_owner_map_normalize((array) $state['map']);
    foreach ($owner_to_wrong_ids as $owner_id => $wrong_ids) {
        foreach ($wrong_ids as $wrong_id) {
            $wrong_id = (int) $wrong_id;
            if ($wrong_id <= 0 || empty($existing_wrong_lookup[$wrong_id])) {
                continue;
            }
            $owners = array_values(array_unique(array_merge((array) ($map[$wrong_id] ?? []), [(int) $owner_id])));
            sort($owners, SORT_NUMERIC);
            $map[$wrong_id] = $owners;
        }
    }

    if (!empty($owner_ids)) {
        $state['cursor'] = max($owner_ids);
    }
    $state['map'] = ll_tools_specific_wrong_answer_owner_map_normalize($map);
    $state['updated_at'] = time();

    if ($has_more) {
        update_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_REBUILD_STATE_OPTION, $state, false);
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(5);
        return;
    }

    if (ll_tools_specific_wrong_answer_owner_map_source_epoch(true) !== $source_epoch) {
        delete_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_REBUILD_STATE_OPTION);
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(5);
        return;
    }

    $previous_integrity = (string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '');
    $dirty_marker = ll_tools_specific_wrong_answer_owner_map_acquire_writer();
    if ($dirty_marker === '') {
        update_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_REBUILD_STATE_OPTION, $state, false);
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(MINUTE_IN_SECONDS);
        return;
    }
    if (!ll_tools_specific_wrong_answer_owner_map_publish($state['map'], $dirty_marker, $source_epoch)) {
        if ((string) get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, '') === $dirty_marker) {
            $publish_fallback = ll_tools_specific_wrong_answer_owner_map_source_epoch(true) === $source_epoch
                ? ($previous_integrity !== '' && strpos($previous_integrity, 'dirty:') !== 0 ? $previous_integrity : null)
                : 'stale:' . ll_tools_specific_wrong_answer_owner_map_source_epoch(true) . ':' . wp_generate_uuid4();
            ll_tools_specific_wrong_answer_owner_map_abandon_writer($dirty_marker, $publish_fallback);
        }
        update_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_REBUILD_STATE_OPTION, $state, false);
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(MINUTE_IN_SECONDS);
        return;
    }

    delete_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_REBUILD_STATE_OPTION);
    if (function_exists('ll_tools_bump_quiz_content_cache_epoch')) {
        ll_tools_bump_quiz_content_cache_epoch([], false);
    }
}

function ll_tools_retry_specific_wrong_answer_owner_map_rebuild(): void {
    ll_tools_run_specific_wrong_answer_owner_map_rebuild_batch();
}
add_action('ll_tools_retry_specific_wrong_answer_owner_map_rebuild', 'll_tools_retry_specific_wrong_answer_owner_map_rebuild');

function ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(int $delay = MINUTE_IN_SECONDS): void {
    if (!wp_next_scheduled('ll_tools_retry_specific_wrong_answer_owner_map_rebuild')) {
        wp_schedule_single_event(time() + max(1, $delay), 'll_tools_retry_specific_wrong_answer_owner_map_rebuild');
    }
}

/** Mark the materialization stale whenever its authoritative owner meta changes. */
function ll_tools_note_specific_wrong_answer_owner_source_mutation($meta_id, $object_id, $meta_key, $meta_value = null): void {
    if ((string) $meta_key !== LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY) {
        return;
    }
    $object_id = (int) $object_id;
    if ($object_id <= 0) {
        return;
    }

    $source_epoch = ll_tools_bump_specific_wrong_answer_owner_map_source_epoch();
    $integrity = ll_tools_specific_wrong_answer_owner_map_integrity(true);
    if ($integrity !== '' && ($source_epoch < 0 || strpos($integrity, 'stale:') !== 0)) {
        global $wpdb;
        $stale_marker = $source_epoch >= 0
            ? 'stale:' . $source_epoch . ':' . wp_generate_uuid4()
            : 'stale-error:' . time() . ':' . wp_generate_uuid4();
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options}
             SET option_value = %s
             WHERE option_name = %s AND option_value = %s",
            $stale_marker,
            LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION,
            $integrity
        ));
        wp_cache_delete(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_INTEGRITY_OPTION, 'options');
        wp_cache_delete('alloptions', 'options');
    }

    ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(5);
    if (function_exists('ll_tools_bump_quiz_content_cache_epoch')) {
        ll_tools_bump_quiz_content_cache_epoch([], false);
    }
}
add_action('added_post_meta', 'll_tools_note_specific_wrong_answer_owner_source_mutation', 10, 4);
add_action('updated_post_meta', 'll_tools_note_specific_wrong_answer_owner_source_mutation', 10, 4);
add_action('deleted_post_meta', 'll_tools_note_specific_wrong_answer_owner_source_mutation', 10, 4);

/** Queue first-time/legacy repair from an authenticated maintenance request. */
function ll_tools_maybe_schedule_specific_wrong_answer_owner_map_rebuild(): void {
    if (!is_admin() || !current_user_can('view_ll_tools')) {
        return;
    }
    $raw = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION, null);
    if (!ll_tools_specific_wrong_answer_owner_map_is_complete($raw, true)) {
        ll_tools_schedule_specific_wrong_answer_owner_map_rebuild(5);
    }
}
add_action('admin_init', 'll_tools_maybe_schedule_specific_wrong_answer_owner_map_rebuild', 50);

/**
 * Return only the integer keys present in the reverse owner option.
 *
 * This lets aggregate wordset queries scope the usually-small wrong-answer
 * candidate set in SQL without first loading every word ID in the wordset or
 * normalizing/hydrating every owner entry site-wide.
 *
 * @return int[]
 */
function ll_tools_get_specific_wrong_answer_owner_candidate_word_ids(): array {
    $raw = get_option(LL_TOOLS_SPECIFIC_WRONG_ANSWERS_OWNER_OPTION, null);
    $map_complete = ll_tools_specific_wrong_answer_owner_map_is_complete($raw);
    $GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete'] = $map_complete;
    if (!$map_complete) {
        $raw = [];
    }

    $word_ids = array_values(array_unique(array_filter(array_map('intval', array_keys($raw)), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (!ll_tools_specific_wrong_answer_owner_map_is_complete($raw, true)) {
        $GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete'] = false;
        return [];
    }
    return $word_ids;
}

/**
 * Build a lookup of words that are configured as wrong-answer-only.
 *
 * Passing candidate IDs keeps request-time rendering proportional to the
 * current category/page instead of hydrating every distractor site-wide.
 * A null candidate list retains the complete lookup for maintenance flows.
 *
 * @param array<int,int>|null $candidate_word_ids
 * @return array<int,bool> Map of word_id => true.
 */
function ll_tools_get_specific_wrong_answer_only_word_lookup(?array $candidate_word_ids = null, ?bool &$complete = null): array {
    $complete = true;
    if ($candidate_word_ids !== null) {
        $candidate_word_ids = array_values(array_unique(array_filter(array_map('intval', $candidate_word_ids), static function ($word_id): bool {
            return $word_id > 0;
        })));
        if (empty($candidate_word_ids)) {
            return [];
        }
    }

    unset($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete']);
    $owner_map = ll_tools_get_specific_wrong_answer_owner_map($candidate_word_ids);
    $complete = isset($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete'])
        && !empty($GLOBALS['ll_tools_specific_wrong_answer_owner_map_read_complete']);
    if (empty($owner_map)) {
        return [];
    }
    if ($candidate_word_ids === null) {
        $candidate_word_ids = array_keys($owner_map);
    }

    $bounded_owner_map = [];
    $candidate_wrong_ids = [];
    foreach ($candidate_word_ids as $wrong_id_raw) {
        $wrong_id = (int) $wrong_id_raw;
        if ($wrong_id <= 0) {
            continue;
        }
        $owners_raw = $owner_map[$wrong_id] ?? [];
        $owner_ids = array_values(array_filter(array_map('intval', (array) $owners_raw), static function ($owner_id): bool {
            return $owner_id > 0;
        }));
        if (!empty($owner_ids)) {
            $bounded_owner_map[$wrong_id] = $owner_ids;
            $candidate_wrong_ids[] = $wrong_id;
        }
    }
    global $wpdb;
    $wpdb->last_error = '';
    if (!empty($candidate_wrong_ids)) {
        // The semantic pass below reads both metadata and the title for every
        // candidate. Prime exactly that already-bounded owner-map set so a
        // large distractor pool does not issue one post and one meta query per
        // word.
        _prime_post_caches($candidate_wrong_ids, false, true);
    }
    $complete = $complete && $wpdb->last_error === '';

    $lookup = [];
    foreach ($bounded_owner_map as $wrong_id_raw => $owners_raw) {
        $wrong_id = (int) $wrong_id_raw;
        if ($wrong_id <= 0) {
            continue;
        }
        $owner_ids = array_values(array_filter(array_map('intval', (array) $owners_raw), static function ($owner_id): bool {
            return $owner_id > 0;
        }));
        if (empty($owner_ids)) {
            continue;
        }

        // A word is "wrong-answer-only" only when it has owners but does not define
        // its own specific wrong answers (reserved distractor pattern).
        $own_specific_ids = ll_tools_get_word_specific_wrong_answer_ids($wrong_id);
        $own_specific_texts = function_exists('ll_tools_get_word_specific_wrong_answer_texts')
            ? ll_tools_get_word_specific_wrong_answer_texts($wrong_id)
            : [];
        if (empty($own_specific_ids) && empty($own_specific_texts)) {
            $lookup[$wrong_id] = true;
        }
    }
    $complete = $complete && $wpdb->last_error === '';

    return $lookup;
}

/**
 * Filter out words that are configured as wrong-answer-only.
 *
 * @param array $word_ids
 * @return array<int,int>
 */
function ll_tools_filter_specific_wrong_answer_only_word_ids(array $word_ids): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', (array) $word_ids), static function ($word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $wrong_only_lookup = ll_tools_get_specific_wrong_answer_only_word_lookup($word_ids);
    if (empty($wrong_only_lookup)) {
        return $word_ids;
    }

    return array_values(array_filter($word_ids, static function ($word_id) use ($wrong_only_lookup): bool {
        return !isset($wrong_only_lookup[(int) $word_id]);
    }));
}

/**
 * Collect related category IDs for cache invalidation.
 *
 * @param int $owner_word_id
 * @param array $related_word_ids
 * @return array
 */
function ll_tools_collect_specific_wrong_answer_related_category_ids($owner_word_id, array $related_word_ids = []): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', array_merge([(int) $owner_word_id], $related_word_ids)), function ($id) {
        return $id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $category_lookup = [];
    foreach ($word_ids as $word_id) {
        $term_ids = wp_get_post_terms($word_id, 'word-category', ['fields' => 'ids']);
        if (is_wp_error($term_ids) || empty($term_ids)) {
            continue;
        }
        foreach ((array) $term_ids as $term_id_raw) {
            $term_id = (int) $term_id_raw;
            if ($term_id > 0) {
                $category_lookup[$term_id] = true;
            }
        }
    }

    return array_map('intval', array_keys($category_lookup));
}

/**
 * Resolve direct and prompt-reference scope for word-content invalidation.
 *
 * @return array{category_ids:int[],wordset_ids:int[],complete:bool}
 */
function ll_tools_collect_word_quiz_cache_scope(array $word_ids): array {
    global $wpdb;

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $id): bool {
        return $id > 0;
    })));
    if (empty($word_ids)) {
        return ['category_ids' => [], 'wordset_ids' => [], 'complete' => true];
    }

    $category_lookup = [];
    $wordset_lookup = [];
    $complete = true;

    // A referenced distractor affects the quiz payload of each reverse owner,
    // which can live in an entirely different category or wordset.
    $scope_word_lookup = array_fill_keys($word_ids, true);
    if (function_exists('ll_tools_get_specific_wrong_answer_owner_scope')) {
        $owner_scope = ll_tools_get_specific_wrong_answer_owner_scope($word_ids);
        foreach ((array) ($owner_scope['owner_map'] ?? []) as $owner_ids) {
            foreach ((array) $owner_ids as $owner_id_raw) {
                $owner_id = (int) $owner_id_raw;
                if ($owner_id > 0) {
                    $scope_word_lookup[$owner_id] = true;
                }
            }
        }
        $complete = $complete && !empty($owner_scope['complete']);
    }
    $scope_word_ids = array_map('intval', array_keys($scope_word_lookup));

    // Resolve each taxonomy once for the complete bounded word chunk instead
    // of issuing two taxonomy queries per word during saves/imports.
    $wpdb->last_error = '';
    $term_ids = wp_get_object_terms($scope_word_ids, 'word-category', [
        'fields' => 'ids',
        'cache_results' => false,
    ]);
    if (is_wp_error($term_ids) || $wpdb->last_error !== '') {
        $complete = false;
    } else {
        foreach ((array) $term_ids as $term_id_raw) {
            $term_id = (int) $term_id_raw;
            if ($term_id > 0) {
                $category_lookup[$term_id] = true;
            }
        }
    }

    $wpdb->last_error = '';
    $direct_wordset_ids = wp_get_object_terms($scope_word_ids, 'wordset', [
        'fields' => 'ids',
        'cache_results' => false,
    ]);
    if (is_wp_error($direct_wordset_ids) || $wpdb->last_error !== '') {
        $complete = false;
    } else {
        foreach ((array) $direct_wordset_ids as $wordset_id_raw) {
            $wordset_id = (int) $wordset_id_raw;
            if ($wordset_id > 0) {
                $wordset_lookup[$wordset_id] = true;
            }
        }
    }

    if (function_exists('ll_tools_prompt_card_get_scope_for_word_references')) {
        $reference_scope = ll_tools_prompt_card_get_scope_for_word_references($scope_word_ids);
        foreach ((array) ($reference_scope['category_ids'] ?? []) as $term_id_raw) {
            $term_id = (int) $term_id_raw;
            if ($term_id > 0) {
                $category_lookup[$term_id] = true;
            }
        }
        foreach ((array) ($reference_scope['wordset_ids'] ?? []) as $wordset_id_raw) {
            $wordset_id = (int) $wordset_id_raw;
            if ($wordset_id > 0) {
                $wordset_lookup[$wordset_id] = true;
            }
        }
        $complete = $complete && !empty($reference_scope['complete']);
    } elseif (function_exists('ll_tools_prompt_card_get_category_ids_for_word_references')) {
        foreach (ll_tools_prompt_card_get_category_ids_for_word_references($word_ids) as $term_id_raw) {
            $term_id = (int) $term_id_raw;
            if ($term_id > 0) {
                $category_lookup[$term_id] = true;
            }
        }
        // The compatibility helper cannot prove direct prompt-card wordsets.
        $complete = false;
    }

    $category_ids = array_map('intval', array_keys($category_lookup));
    $wordset_ids = array_map('intval', array_keys($wordset_lookup));
    sort($category_ids, SORT_NUMERIC);
    sort($wordset_ids, SORT_NUMERIC);
    return [
        'category_ids' => $category_ids,
        'wordset_ids' => $wordset_ids,
        'complete' => $complete,
    ];
}

function ll_tools_collect_word_quiz_cache_category_ids(array $word_ids): array {
    $scope = ll_tools_collect_word_quiz_cache_scope($word_ids);
    return (array) ($scope['category_ids'] ?? []);
}

function ll_tools_bump_word_quiz_cache_for_words(array $word_ids): array {
    $scope = ll_tools_collect_word_quiz_cache_scope($word_ids);
    $category_ids = (array) ($scope['category_ids'] ?? []);
    if (!empty($category_ids) && function_exists('ll_tools_bump_category_cache_version')) {
        ll_tools_bump_category_cache_version(
            $category_ids,
            (array) ($scope['wordset_ids'] ?? []),
            !empty($scope['complete'])
        );
    } elseif (function_exists('ll_tools_bump_quiz_content_cache_epoch')) {
        ll_tools_bump_quiz_content_cache_epoch(
            (array) ($scope['wordset_ids'] ?? []),
            !empty($scope['complete'])
        );
    }

    return $category_ids;
}

/**
 * Add metabox for configuring per-word specific wrong answers.
 */
function ll_tools_add_specific_wrong_answers_metabox() {
    add_meta_box(
        'll-tools-specific-wrong-answers',
        __('Specific Wrong Answers', 'll-tools-text-domain'),
        'll_tools_render_specific_wrong_answers_metabox',
        'words',
        'side',
        'default'
    );
}
add_action('add_meta_boxes_words', 'll_tools_add_specific_wrong_answers_metabox');

/**
 * Render metabox UI for specific wrong answers.
 *
 * @param WP_Post $post
 * @return void
 */
function ll_tools_render_specific_wrong_answers_metabox($post): void {
    if (!$post || $post->post_type !== 'words') {
        return;
    }

    wp_nonce_field('ll_tools_specific_wrong_answers_meta', 'll_tools_specific_wrong_answers_meta_nonce');

    $selected_ids = ll_tools_get_word_specific_wrong_answer_ids((int) $post->ID);
    $selected_lookup = array_fill_keys($selected_ids, true);
    $selected_texts = function_exists('ll_tools_get_word_specific_wrong_answer_texts')
        ? ll_tools_get_word_specific_wrong_answer_texts((int) $post->ID)
        : [];

    $category_ids = wp_get_post_terms((int) $post->ID, 'word-category', ['fields' => 'ids']);
    if (is_wp_error($category_ids)) {
        $category_ids = [];
    }
    $category_ids = array_values(array_filter(array_map('intval', (array) $category_ids), function ($id) {
        return $id > 0;
    }));

    $candidate_args = [
        'post_type'        => 'words',
        'post_status'      => ['publish', 'draft', 'pending', 'future', 'private'],
        'posts_per_page'   => 250,
        'fields'           => 'ids',
        'orderby'          => 'title',
        'order'            => 'ASC',
        'post__not_in'     => [(int) $post->ID],
        'no_found_rows'    => true,
        'suppress_filters' => true,
    ];
    if (!empty($category_ids)) {
        $candidate_args['tax_query'] = [[
            'taxonomy' => 'word-category',
            'field'    => 'term_id',
            'terms'    => $category_ids,
        ]];
    }

    $candidate_ids = get_posts($candidate_args);
    $candidate_lookup = [];
    foreach ((array) $candidate_ids as $candidate_id_raw) {
        $candidate_id = (int) $candidate_id_raw;
        if ($candidate_id > 0) {
            $candidate_lookup[$candidate_id] = true;
        }
    }
    foreach ($selected_ids as $selected_id) {
        $candidate_lookup[(int) $selected_id] = true;
    }

    $all_candidate_ids = array_map('intval', array_keys($candidate_lookup));
    sort($all_candidate_ids, SORT_NUMERIC);

    echo '<p>' . esc_html__('Choose words that should appear only as wrong answers for this word.', 'll-tools-text-domain') . '</p>';
    echo '<select name="ll_specific_wrong_answer_ids[]" multiple size="10" class="widefat">';

    foreach ($all_candidate_ids as $candidate_id) {
        if ($candidate_id <= 0 || $candidate_id === (int) $post->ID) {
            continue;
        }

        $display = '';
        if (function_exists('ll_tools_word_grid_resolve_display_text')) {
            $resolved = ll_tools_word_grid_resolve_display_text($candidate_id);
            $word_text = trim((string) ($resolved['word_text'] ?? ''));
            $translation_text = trim((string) ($resolved['translation_text'] ?? ''));
            if ($word_text !== '' && $translation_text !== '') {
                $display = $word_text . ' - ' . $translation_text;
            } elseif ($word_text !== '') {
                $display = $word_text;
            } elseif ($translation_text !== '') {
                $display = $translation_text;
            }
        }
        if ($display === '') {
            $title = get_the_title($candidate_id);
            $display = $title !== '' ? $title : sprintf(__('Word #%d', 'll-tools-text-domain'), $candidate_id);
        }

        echo '<option value="' . esc_attr($candidate_id) . '" ' . selected(isset($selected_lookup[$candidate_id]), true, false) . '>';
        echo esc_html($display . ' (#' . $candidate_id . ')');
        echo '</option>';
    }

    echo '</select>';
    echo '<p class="description">' . esc_html__('Selected words are excluded from prompt rounds across quiz modes and only appear as wrong answers for this word.', 'll-tools-text-domain') . '</p>';
    echo '<p>' . esc_html__('Or enter custom wrong-answer text (one per line):', 'll-tools-text-domain') . '</p>';
    echo '<textarea name="ll_specific_wrong_answer_texts" rows="4" class="widefat" dir="auto">'
        . esc_textarea(implode("\n", $selected_texts))
        . '</textarea>';
    echo '<p class="description">' . esc_html__('Text entries are used directly for text-based quiz options and do not need separate word posts.', 'll-tools-text-domain') . '</p>';
}

/**
 * Save specific wrong-answer selections from the word edit screen.
 *
 * @param int $post_id
 * @param WP_Post $post
 * @param bool $update
 * @return void
 */
function ll_tools_save_specific_wrong_answers_metabox($post_id, $post, $update): void {
    if (!$post || $post->post_type !== 'words') {
        return;
    }
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if (!isset($_POST['ll_tools_specific_wrong_answers_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ll_tools_specific_wrong_answers_meta_nonce'])), 'll_tools_specific_wrong_answers_meta')) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $previous_ids = ll_tools_get_word_specific_wrong_answer_ids((int) $post_id);
    $previous_texts = function_exists('ll_tools_get_word_specific_wrong_answer_texts')
        ? ll_tools_get_word_specific_wrong_answer_texts((int) $post_id)
        : [];
    $incoming = isset($_POST['ll_specific_wrong_answer_ids']) ? (array) wp_unslash($_POST['ll_specific_wrong_answer_ids']) : [];
    $ids_validation_complete = true;
    $next_ids = ll_tools_normalize_specific_wrong_answer_ids($incoming, (int) $post_id, true, $ids_validation_complete);
    if (!$ids_validation_complete) {
        // Never erase a configured relationship because its validation query
        // timed out. The next successful save can safely retry.
        return;
    }
    $incoming_text = isset($_POST['ll_specific_wrong_answer_texts']) ? wp_unslash($_POST['ll_specific_wrong_answer_texts']) : '';
    $exclude_text = (string) get_the_title((int) $post_id);
    $next_texts = function_exists('ll_tools_normalize_specific_wrong_answer_texts')
        ? ll_tools_normalize_specific_wrong_answer_texts($incoming_text, $exclude_text)
        : [];

    if (!empty($next_ids)) {
        update_post_meta($post_id, LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY, $next_ids);
    } else {
        delete_post_meta($post_id, LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY);
    }
    if (!empty($next_texts)) {
        update_post_meta($post_id, LL_TOOLS_SPECIFIC_WRONG_ANSWER_TEXTS_META_KEY, $next_texts);
    } else {
        delete_post_meta($post_id, LL_TOOLS_SPECIFIC_WRONG_ANSWER_TEXTS_META_KEY);
    }

    $ids_changed = (count($previous_ids) !== count($next_ids));
    if (!$ids_changed) {
        foreach ($previous_ids as $idx => $value) {
            if (!isset($next_ids[$idx]) || (int) $next_ids[$idx] !== (int) $value) {
                $ids_changed = true;
                break;
            }
        }
    }
    $changed = $ids_changed;
    if (!$changed && count($previous_texts) !== count($next_texts)) {
        $changed = true;
    }
    if (!$changed) {
        foreach ($previous_texts as $idx => $value) {
            if (!isset($next_texts[$idx]) || (string) $next_texts[$idx] !== (string) $value) {
                $changed = true;
                break;
            }
        }
    }
    if (!$changed) {
        return;
    }

    if ($ids_changed) {
        ll_tools_repair_specific_wrong_answer_owner_map_for_owner((int) $post_id, $previous_ids, $next_ids);
    }
    if (function_exists('ll_tools_bump_category_cache_version')) {
        $related_category_ids = ll_tools_collect_specific_wrong_answer_related_category_ids((int) $post_id, array_merge($previous_ids, $next_ids));
        if (!empty($related_category_ids)) {
            ll_tools_bump_category_cache_version($related_category_ids);
        }
    }
}
add_action('save_post_words', 'll_tools_save_specific_wrong_answers_metabox', 20, 3);

/**
 * Capture specific wrong-answer relationships before deleting a word.
 *
 * @param int $post_id
 * @return void
 */
function ll_tools_before_delete_word_specific_wrong_answers($post_id): void {
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'words') {
        return;
    }

    $related_word_ids = ll_tools_get_word_specific_wrong_answer_ids((int) $post_id);
    $category_ids = ll_tools_collect_specific_wrong_answer_related_category_ids((int) $post_id, $related_word_ids);
    $GLOBALS['ll_tools_specific_wrong_answer_delete_ctx'][(int) $post_id] = [
        'category_ids' => $category_ids,
        'owned_wrong_ids' => $related_word_ids,
    ];
}
add_action('before_delete_post', 'll_tools_before_delete_word_specific_wrong_answers', 10, 1);

/**
 * Rebuild reverse map and invalidate related category caches after a word is deleted.
 *
 * @param int $post_id
 * @return void
 */
function ll_tools_after_delete_word_specific_wrong_answers($post_id): void {
    $post_id = (int) $post_id;
    $ctx_all = isset($GLOBALS['ll_tools_specific_wrong_answer_delete_ctx']) && is_array($GLOBALS['ll_tools_specific_wrong_answer_delete_ctx'])
        ? $GLOBALS['ll_tools_specific_wrong_answer_delete_ctx']
        : [];
    if (!isset($ctx_all[$post_id]) || !is_array($ctx_all[$post_id])) {
        return;
    }
    $ctx = $ctx_all[$post_id];
    unset($ctx_all[$post_id]);
    $GLOBALS['ll_tools_specific_wrong_answer_delete_ctx'] = $ctx_all;

    $owned_wrong_ids = isset($ctx['owned_wrong_ids']) && is_array($ctx['owned_wrong_ids'])
        ? $ctx['owned_wrong_ids']
        : [];
    ll_tools_repair_specific_wrong_answer_owner_map_for_deleted_word($post_id, $owned_wrong_ids);
    if (!function_exists('ll_tools_bump_category_cache_version')) {
        return;
    }

    $category_ids = isset($ctx['category_ids']) && is_array($ctx['category_ids'])
        ? array_values(array_filter(array_map('intval', $ctx['category_ids']), function ($id) { return $id > 0; }))
        : [];
    if (!empty($category_ids)) {
        ll_tools_bump_category_cache_version($category_ids);
    }
}
add_action('deleted_post', 'll_tools_after_delete_word_specific_wrong_answers', 10, 1);

/**
 * Keep private categories off the public word template, including theme post
 * classes. Filter after the relationship cache so recorder assignments stay intact.
 */
function ll_tools_public_word_category_terms($terms, int $post_id, string $taxonomy) {
    if ($taxonomy !== 'word-category' || !is_array($terms) || !$terms || is_admin()
        || !is_singular('words') || get_queried_object_id() !== $post_id) {
        return $terms;
    }

    $hidden = ll_tools_child_profile_hidden_category_ids();
    return array_values(array_filter($terms, static function ($term) use ($hidden): bool {
        if (!($term instanceof WP_Term) || in_array((int) $term->term_id, $hidden, true)) {
            return false;
        }
        $visibility = ll_tools_get_category_visibility($term, $complete);
        return $complete && $visibility === 'public';
    }));
}
add_filter('get_the_terms', 'll_tools_public_word_category_terms', 10, 3);

/**
 * Displays the content of custom fields on the "words" posts.
 *
 * @param string $content The original post content.
 * @return string Modified content with vocab details prepended.
 */
function ll_tools_display_vocab_content($content) {
    // Only modify output on single 'words' posts inside the main loop.
    if (is_singular('words') && in_the_loop() && is_main_query()) {
        global $post;

        // Retrieve custom field values for this word.
        $word_audio_url                = function_exists('ll_get_word_audio_url') ? ll_get_word_audio_url($post->ID) : '';
        $word_english_meaning          = get_post_meta($post->ID, 'word_english_meaning', true);
        $word_example_sentence         = get_post_meta($post->ID, 'word_example_sentence', true);
        $word_example_translation      = get_post_meta($post->ID, 'word_example_sentence_translation', true);

        // Build the category list from explicitly assigned terms only.
        $word_categories_content = '';
        $word_categories = get_the_terms($post->ID, 'word-category');
        if (!empty($word_categories) && !is_wp_error($word_categories)) {
            $word_categories_content .= '<div class="word-categories">' . esc_html__('Word categories:', 'll-tools-text-domain') . ' ';
            $category_links = array();

            foreach ($word_categories as $category) {
                // Decode any HTML entities, then escape for safe output.
                $decoded_name = html_entity_decode($category->name, ENT_QUOTES, 'UTF-8');
                $category_links[] = '<a href="' . esc_url(get_term_link($category)) . '">'
                                    . ll_tools_esc_html_display($decoded_name)
                                    . '</a>';
            }

            // Remove duplicates and join with commas.
            $category_links = array_unique($category_links);
            $word_categories_content .= implode(', ', $category_links);
            $word_categories_content .= '</div>';
        }

        // Begin assembling the custom vocab display.
        $custom_content = "<div class='vocab-item'>";

        // Prepend the category list.
        $custom_content .= $word_categories_content;

        // Display the linked/canonical image if one is set.
        $image_html = function_exists('ll_tools_get_effective_word_image_html_for_word')
            ? ll_tools_get_effective_word_image_html_for_word((int) $post->ID, 'full', [
                'class' => 'vocab-featured-image',
            ], true)
            : '';
        if ($image_html !== '') {
            $custom_content .= $image_html;
        }

        // Show the English meaning as a heading.
        $custom_content .= '<h2>' . esc_html__('Meaning:', 'll-tools-text-domain') . ' ' . ll_tools_esc_html_display($word_english_meaning) . '</h2>';

        // Show example sentence and its translation, if available.
        if ($word_example_sentence && $word_example_translation) {
            $custom_content .= '<p>' . ll_tools_esc_html_display($word_example_sentence) . '</p>';
            $custom_content .= '<p><em>' . ll_tools_esc_html_display($word_example_translation) . '</em></p>';
        }

        // Include an audio player if an audio file URL is provided.
        if ($word_audio_url) {
            $custom_content .= '<audio controls src="' . esc_url($word_audio_url) . '"></audio>';
        }

        $custom_content .= "</div>";

        // Prepend our custom vocab block to the existing post content.
        $content = $custom_content . $content;
    }

    return $content;
}
add_filter('the_content', 'll_tools_display_vocab_content');

/**
 * Words admin page functions
 */

// Modify the "Words" admin page
function ll_modify_words_admin_page() {
    add_filter('manage_words_posts_columns', 'll_modify_words_columns');
    add_action('manage_words_posts_custom_column', 'll_render_words_columns', 10, 2);
    add_filter('manage_edit-words_sortable_columns', 'll_make_words_columns_sortable');
    add_action('restrict_manage_posts', 'll_add_words_filters');
    add_action('pre_get_posts', 'll_apply_words_filters');
}
add_action('admin_init', 'll_modify_words_admin_page');

// Modify the columns in the "Words" table
function ll_modify_words_columns($columns) {
    unset($columns['date']);
    $columns['translation'] = __('Translation', 'll-tools-text-domain');
    $columns['word_categories'] = __('Categories', 'll-tools-text-domain');
    $columns['featured_image'] = __('Featured Image', 'll-tools-text-domain');
    $columns['wordset'] = __('Word Set', 'll-tools-text-domain');
    $columns['audio_file'] = __('Audio Recordings', 'll-tools-text-domain');
    $columns['date'] = __('Date', 'll-tools-text-domain');
    return $columns;
}

// Render the content for custom columns
function ll_render_words_columns($column, $post_id) {
    switch ($column) {
        case 'word_categories':
            $categories = get_the_terms($post_id, 'word-category');
            if ($categories && !is_wp_error($categories)) {
                $names = array();
                foreach ($categories as $category) {
                    $names[] = $category->name;
                }
                echo implode(', ', $names);
            } else {
                echo '—';
            }
            break;

        case 'featured_image':
            if (function_exists('ll_tools_get_effective_word_image_html_for_word')) {
                $thumbnail = ll_tools_get_effective_word_image_html_for_word((int) $post_id, 'full', ['style' => 'width:50px;height:auto;'], true);
            } elseif (function_exists('ll_tools_get_post_thumbnail_html_with_repair')) {
                $thumbnail = ll_tools_get_post_thumbnail_html_with_repair($post_id, 'full', array('style' => 'width:50px;height:auto;'));
            } else {
                $thumbnail = get_the_post_thumbnail($post_id, 'full', array('style' => 'width:50px;height:auto;'));
            }
            echo $thumbnail ? $thumbnail : '—';
            break;

        case 'audio_file':
            $audio_posts = get_posts([
                'post_type'      => 'word_audio',
                'post_parent'    => $post_id,
                'post_status'    => ['publish', 'draft', 'pending', 'private'],
                'posts_per_page' => -1,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'suppress_filters' => true,
            ]);

            if (empty($audio_posts)) {
                echo '—';
                break;
            }

            echo '<div class="ll-tools-word-audio-list">';
            foreach ($audio_posts as $audio_post_id) {
                $audio_post_id = (int) $audio_post_id;
                $edit_link = get_edit_post_link($audio_post_id);
                $types = wp_get_post_terms($audio_post_id, 'recording_type', ['fields' => 'names']);
                $type_label = (!is_wp_error($types) && !empty($types)) ? implode(', ', $types) : __('Recording', 'll-tools-text-domain');
                $status = get_post_status($audio_post_id);
                $status_suffix = ($status && $status !== 'publish') ? ' (' . $status . ')' : '';
                $link_label = trim($type_label) !== '' ? $type_label : __('Recording', 'll-tools-text-domain');
                $link_label .= ' #' . $audio_post_id . $status_suffix;

                echo '<div class="ll-tools-word-audio-item" style="margin:0 0 6px 0;">';
                if ($edit_link) {
                    echo '<a href="' . esc_url($edit_link) . '">' . esc_html($link_label) . '</a>';
                } else {
                    echo esc_html($link_label);
                }

                $audio_path = get_post_meta($audio_post_id, 'audio_file_path', true);
                if ($audio_path) {
                    $audio_url = (0 === strpos($audio_path, 'http')) ? $audio_path : site_url($audio_path);
                    echo '<br><audio controls preload="none" style="height:30px;max-width:220px;width:100%;" src="' . esc_url($audio_url) . '"></audio>';
                }
                echo '</div>';
            }
            echo '</div>';
            break;

        case 'translation':
            // New key first; fallback to legacy for visibility if present
            $translation = get_post_meta($post_id, 'word_translation', true);
            if ($translation === '') {
                $translation = get_post_meta($post_id, 'word_english_meaning', true);
            }
            echo $translation ? esc_html($translation) : '—';
            break;

        case 'wordset':
            // Show assigned taxonomy term names (not the legacy meta ID)
            $terms = get_the_terms($post_id, 'wordset');
            if ($terms && !is_wp_error($terms)) {
                $links = array();
                foreach ($terms as $t) {
                    // Link to filter the list by this wordset
                    $url = add_query_arg(
                        array('post_type' => 'words', 'wordset' => $t->slug),
                        admin_url('edit.php')
                    );
                    $links[] = '<a href="' . esc_url($url) . '">' . esc_html($t->name) . '</a>';
                }
                echo implode(', ', $links);
            } else {
                echo '—';
            }
            break;
    }
}

// Make custom columns sortable
function ll_make_words_columns_sortable($columns) {
    $columns['word_categories'] = 'word_categories';
    $columns['featured_image'] = 'featured_image';
    $columns['translation'] = 'translation';
    $columns['wordset'] = 'wordset';
    return $columns;
}

/**
 * Value used by the words admin list filter for words with no quizzable category.
 */
function ll_tools_get_words_no_quizzable_category_filter_value(): string {
    return 'no_quizzable';
}

/**
 * Return the post statuses shown on the default admin "All" view for words.
 *
 * @return string[]
 */
function ll_tools_get_words_admin_list_statuses(): array {
    $statuses = get_post_stati(['show_in_admin_all_list' => true], 'names');
    if (!is_array($statuses) || empty($statuses)) {
        return ['publish', 'future', 'draft', 'pending', 'private'];
    }

    $statuses = array_values(array_filter(array_map('sanitize_key', $statuses), static function (string $status): bool {
        return $status !== '';
    }));

    return !empty($statuses) ? $statuses : ['publish', 'future', 'draft', 'pending', 'private'];
}

/**
 * Build the taxonomy clause that keeps only words outside all currently quizzable categories.
 *
 * @return array<string,mixed>|null
 */
function ll_tools_get_words_without_quizzable_categories_tax_clause(?array $quizzable_category_ids = null): ?array {
    if ($quizzable_category_ids === null && !function_exists('ll_tools_get_quizzable_category_ids')) {
        return null;
    }

    $quizzable_category_ids = $quizzable_category_ids ?? ll_tools_get_quizzable_category_ids([]);
    if (empty($quizzable_category_ids)) {
        return null;
    }

    return [
        'taxonomy' => 'word-category',
        'field'    => 'term_id',
        'terms'    => array_map('intval', $quizzable_category_ids),
        'operator' => 'NOT IN',
    ];
}

/**
 * Build query args for words that are not assigned to any currently quizzable category.
 *
 * Precomputed arrays are only for a complete background count generation.
 * Null retains the explicit Words screen's synchronous discovery.
 *
 * @param array<string,mixed> $overrides
 * @param int[]|null $quizzable_category_ids
 * @param int[]|null $audio_waiting_ids
 * @return array<string,mixed>
 */
function ll_tools_get_words_without_quizzable_categories_query_args(array $overrides = [], ?array $quizzable_category_ids = null, ?array $audio_waiting_ids = null): array {
    $args = [
        'post_type'      => 'words',
        'post_status'    => ll_tools_get_words_admin_list_statuses(),
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'no_found_rows'  => false,
        'suppress_filters' => true,
    ];

    $tax_clause = ll_tools_get_words_without_quizzable_categories_tax_clause($quizzable_category_ids);
    if (is_array($tax_clause) && !empty($tax_clause)) {
        $args['tax_query'] = [$tax_clause];
    }

    return ll_tools_exclude_waiting_audio_drafts_from_no_quizzable_categories_query_args(array_merge($args, $overrides), $audio_waiting_ids);
}

/**
 * Count words that are not assigned to any currently quizzable category.
 */
function ll_tools_get_words_without_quizzable_categories_count(): int {
    $query = new WP_Query(ll_tools_get_words_without_quizzable_categories_query_args());
    $count = (int) $query->found_posts;
    wp_reset_postdata();

    return max(0, $count);
}

/**
 * Build the admin URL for the filtered words list showing words with no quizzable category.
 *
 * @param array<string,string|int> $args
 */
function ll_tools_get_words_without_quizzable_categories_admin_url(array $args = []): string {
    $base_args = [
        'post_type' => 'words',
        'll_quiz_category_status' => ll_tools_get_words_no_quizzable_category_filter_value(),
    ];

    return add_query_arg(array_merge($base_args, $args), admin_url('edit.php'));
}

// Add dropdown filters for categories and featured image
function ll_add_words_filters() {
    global $typenow;
    if ($typenow === 'words') {
        $selected_category = isset($_GET['word_category']) ? (string) $_GET['word_category'] : '';
        $selected_quiz_category_status = isset($_GET['ll_quiz_category_status']) ? sanitize_key((string) $_GET['ll_quiz_category_status']) : '';
        $selected_image = isset($_GET['has_image']) ? $_GET['has_image'] : '';
        $uncategorized_value = 'll_uncategorized';
        $no_quizzable_value = ll_tools_get_words_no_quizzable_category_filter_value();

        // Category filter with accurate counts
        echo '<select name="word_category">';
        echo '<option value="">' . __('All Categories', 'll-tools-text-domain') . '</option>';
        $uncategorized_count = ll_get_uncategorized_term_count('word-category', 'words');
        printf(
            '<option value="%s"%s>%s (%d)</option>',
            esc_attr($uncategorized_value),
            selected($selected_category, $uncategorized_value, false),
            esc_html__('Uncategorized', 'll-tools-text-domain'),
            intval($uncategorized_count)
        );
        ll_render_category_dropdown_with_counts('word-category', 'words', $selected_category);
        echo '</select>';

        echo '<select name="ll_quiz_category_status">';
        echo '<option value="">' . esc_html__('All Quiz Category Statuses', 'll-tools-text-domain') . '</option>';
        printf(
            '<option value="%s"%s>%s (%d)</option>',
            esc_attr($no_quizzable_value),
            selected($selected_quiz_category_status, $no_quizzable_value, false),
            esc_html__('No Quizzable Category', 'll-tools-text-domain'),
            ll_tools_get_words_without_quizzable_categories_count()
        );
        echo '</select>';

        // Word set filter
        $selected_wordset = isset($_GET['wordset']) ? $_GET['wordset'] : '';
        $wordsets = get_terms(array(
            'taxonomy' => 'wordset',
            'hide_empty' => false,
        ));

        echo '<select name="wordset">';
        echo '<option value="">' . esc_html__('All Word Sets', 'll-tools-text-domain') . '</option>';
        foreach ($wordsets as $wordset) {
            echo '<option value="' . esc_attr((string) $wordset->slug) . '"' . selected($selected_wordset, $wordset->slug, false) . '>' . esc_html((string) $wordset->name) . '</option>';
        }
        echo '</select>';

        // Featured image filter
        echo '<select name="has_image">';
        echo '<option value="">' . esc_html__('Has Featured Image', 'll-tools-text-domain') . '</option>';
        echo '<option value="yes"' . selected($selected_image, 'yes', false) . '>' . esc_html__('Yes', 'll-tools-text-domain') . '</option>';
        echo '<option value="no"' . selected($selected_image, 'no', false) . '>' . esc_html__('No', 'll-tools-text-domain') . '</option>';
        echo '</select>';
    }
}

/**
 * Renders flat category dropdown options with accurate published post counts.
 *
 * @param string $taxonomy  Taxonomy slug (always 'word-category').
 * @param string $post_type Post type to count (e.g. 'words').
 * @param string $selected  Currently selected term ID.
 * @param int    $parent    Deprecated. Ignored because categories are flat.
 * @param int    $level     Deprecated. Ignored because categories are flat.
 */
function ll_render_category_dropdown_with_counts($taxonomy, $post_type, $selected = '', $parent = 0, $level = 0) {
    if ((int) $parent !== 0) {
        return;
    }

    $terms = get_terms([
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'orderby'    => 'name',
        'order'      => 'ASC',
    ]);
    if (is_wp_error($terms)) {
        return;
    }

    foreach ($terms as $term) {
        // Count only published posts of this type in this term
        $q = new WP_Query([
            'post_type'      => $post_type,
            'post_status'    => 'publish',
            'tax_query'      => [[
                'taxonomy' => $taxonomy,
                'field'    => 'term_id',
                'terms'    => $term->term_id,
                'include_children' => false,
            ]],
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => false,
        ]);
        $count = $q->found_posts;
        wp_reset_postdata();

        $is_selected = selected($selected, $term->term_id, false);

        printf(
            '<option value="%d"%s>%s (%d)</option>',
            esc_attr($term->term_id),
            $is_selected,
            esc_html($term->name),
            intval($count)
        );
    }
}

/**
 * Count published posts that have no assigned terms in a taxonomy.
 *
 * @param string $taxonomy  Taxonomy slug.
 * @param string $post_type Post type to count (e.g. 'words').
 * @return int
 */
function ll_get_uncategorized_term_count($taxonomy, $post_type) {
    $q = new WP_Query([
        'post_type'      => $post_type,
        'post_status'    => 'publish',
        'tax_query'      => [[
            'taxonomy' => $taxonomy,
            'operator' => 'NOT EXISTS',
        ]],
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'no_found_rows'  => false,
    ]);
    $count = $q->found_posts;
    wp_reset_postdata();

    return (int) $count;
}

/**
 * Normalize a Words admin search token for Turkish-aware matching.
 */
function ll_tools_words_admin_normalize_search_token(string $token): string {
    $token = html_entity_decode((string) $token, ENT_QUOTES, 'UTF-8');
    $token = trim((string) wp_strip_all_tags($token));
    if ($token === '') {
        return '';
    }

    $token = preg_replace('/\s+/u', ' ', $token);

    if (function_exists('ll_tools_turkish_lowercase')) {
        return ll_tools_turkish_lowercase((string) $token);
    }

    if (function_exists('mb_strtolower')) {
        return mb_strtolower((string) $token, 'UTF-8');
    }

    return strtolower((string) $token);
}

/**
 * Split an admin search string into normalized Turkish-aware tokens.
 *
 * @return array<int,string>
 */
function ll_tools_words_admin_search_tokens(string $search): array {
    $search = trim((string) preg_replace('/\s+/u', ' ', $search));
    if ($search === '') {
        return [];
    }

    $tokens = preg_split('/\s+/u', $search);
    if (!is_array($tokens)) {
        return [];
    }

    $normalized = [];
    foreach ($tokens as $token) {
        $token = ll_tools_words_admin_normalize_search_token((string) $token);
        if ($token !== '') {
            $normalized[$token] = $token;
        }
    }

    return array_values($normalized);
}

/**
 * Expand a normalized token with Turkish dotted/dotless-i fallback variants.
 *
 * @return array<int,string>
 */
function ll_tools_words_admin_search_token_variants(string $token): array {
    $token = ll_tools_words_admin_normalize_search_token($token);
    if ($token === '') {
        return [];
    }

    $variants = [$token => $token];

    if (strpos($token, 'ı') !== false) {
        $variants[str_replace('ı', 'i', $token)] = str_replace('ı', 'i', $token);
    }

    if (strpos($token, 'i') !== false) {
        $variants[str_replace('i', 'ı', $token)] = str_replace('i', 'ı', $token);
    }

    return array_values($variants);
}

/**
 * Add visible-case variants that commonly appear in word titles and translations.
 *
 * @return array<int,string>
 */
function ll_tools_words_admin_search_visual_variants(string $token): array {
    $variants = ll_tools_words_admin_search_token_variants($token);
    if (empty($variants)) {
        return [];
    }

    $visuals = [];
    foreach ($variants as $variant) {
        $visuals[$variant] = $variant;

        if (function_exists('ll_tools_uppercase_first_char_for_language')) {
            $capitalized = ll_tools_uppercase_first_char_for_language($variant, 'tr');
        } elseif (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
            $capitalized = mb_strtoupper(mb_substr($variant, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($variant, 1, null, 'UTF-8');
        } else {
            $capitalized = ucfirst($variant);
        }

        if ($capitalized !== '') {
            $visuals[$capitalized] = $capitalized;
        }
    }

    return array_values($visuals);
}

/**
 * Build SQL that lowercases Turkish text consistently for LIKE matching.
 */
function ll_tools_words_admin_sql_casefold_expression(string $column_sql): string {
    return "LOWER(REPLACE(REPLACE({$column_sql}, 'I', 'ı'), 'İ', 'i'))";
}

/**
 * Replace default Words admin search with a Turkish-aware title/translation search.
 */
function ll_tools_prepare_words_admin_search_query(WP_Query $query): void {
    $search = $query->get('s');
    if (!is_string($search)) {
        $search = (string) $search;
    }

    $tokens = ll_tools_words_admin_search_tokens($search);
    if (empty($tokens)) {
        return;
    }

    $query->set('ll_tools_words_admin_search_tokens', $tokens);
    $query->set('s', '');
}

/**
 * Apply Turkish-aware title/translation search on the Words admin list.
 */
function ll_tools_filter_words_admin_search_where($where, $query) {
    if (!($query instanceof WP_Query)) {
        return $where;
    }

    $tokens = $query->get('ll_tools_words_admin_search_tokens');
    if (!is_array($tokens) || empty($tokens)) {
        return $where;
    }

    global $wpdb;

    $title_expression = ll_tools_words_admin_sql_casefold_expression("{$wpdb->posts}.post_title");
    $meta_expression = ll_tools_words_admin_sql_casefold_expression('ll_tools_word_search_meta.meta_value');
    $token_clauses = [];

    foreach ($tokens as $token) {
        $variants = ll_tools_words_admin_search_token_variants((string) $token);
        $visual_variants = ll_tools_words_admin_search_visual_variants((string) $token);
        if (empty($variants) && empty($visual_variants)) {
            continue;
        }

        $variant_clauses = [];
        foreach ($variants as $variant) {
            $like = '%' . $wpdb->esc_like($variant) . '%';
            $variant_clauses[] = $wpdb->prepare(
                '(' . $title_expression . ' LIKE %s OR EXISTS (
                    SELECT 1
                    FROM ' . $wpdb->postmeta . ' ll_tools_word_search_meta
                    WHERE ll_tools_word_search_meta.post_id = ' . $wpdb->posts . '.ID
                        AND ll_tools_word_search_meta.meta_key IN (\'word_translation\', \'word_english_meaning\')
                        AND ' . $meta_expression . ' LIKE %s
                ))',
                $like,
                $like
            );
        }

        foreach ($visual_variants as $variant) {
            $like = '%' . $wpdb->esc_like($variant) . '%';
            $variant_clauses[] = $wpdb->prepare(
                '(' . $wpdb->posts . '.post_title LIKE %s OR EXISTS (
                    SELECT 1
                    FROM ' . $wpdb->postmeta . ' ll_tools_word_search_meta
                    WHERE ll_tools_word_search_meta.post_id = ' . $wpdb->posts . '.ID
                        AND ll_tools_word_search_meta.meta_key IN (\'word_translation\', \'word_english_meaning\')
                        AND ll_tools_word_search_meta.meta_value LIKE %s
                ))',
                $like,
                $like
            );
        }

        if (!empty($variant_clauses)) {
            $token_clauses[] = '(' . implode(' OR ', $variant_clauses) . ')';
        }
    }

    if (empty($token_clauses)) {
        return $where;
    }

    return $where . ' AND (' . implode(' AND ', $token_clauses) . ')';
}
add_filter('posts_where', 'll_tools_filter_words_admin_search_where', 20, 2);

// Apply the selected filters to the query
function ll_apply_words_filters($query) {
    global $pagenow;

    if (!is_admin() || $pagenow !== 'edit.php' || empty($_GET['post_type']) || $_GET['post_type'] !== 'words') {
        return;
    }

    if (!$query->is_main_query()) {
        return;
    }

    // Build a combined tax_query so category + wordset can both apply
    $tax_query = array();

    // Filter by category (term_id)
    if (!empty($_GET['word_category'])) {
        $category_filter = (string) $_GET['word_category'];
        if ($category_filter === 'll_uncategorized') {
            $tax_query[] = array(
                'taxonomy' => 'word-category',
                'operator' => 'NOT EXISTS',
            );
        } else {
            $tax_query[] = array(
                'taxonomy' => 'word-category',
                'field'    => 'term_id',
                'terms'    => (int) $category_filter,
            );
        }
    }

    // Filter by word set (slug from the dropdown)
    if (!empty($_GET['wordset'])) {
        $tax_query[] = array(
            'taxonomy' => 'wordset',
            'field'    => 'slug',
            'terms'    => sanitize_text_field($_GET['wordset']),
        );
    }

    if (
        !empty($_GET['ll_quiz_category_status'])
        && sanitize_key((string) $_GET['ll_quiz_category_status']) === ll_tools_get_words_no_quizzable_category_filter_value()
    ) {
        $tax_clause = ll_tools_get_words_without_quizzable_categories_tax_clause();
        if (is_array($tax_clause) && !empty($tax_clause)) {
            $tax_query[] = $tax_clause;
        }

        $query->set(
            'post__not_in',
            ll_tools_exclude_waiting_audio_drafts_from_no_quizzable_categories_query_args([
                'post__not_in' => (array) $query->get('post__not_in'),
            ])['post__not_in']
        );
    }

    if (!empty($tax_query)) {
        $query->set('tax_query', $tax_query);
    }

    // Filter by featured image
    if (!empty($_GET['has_image'])) {
        $compare = ($_GET['has_image'] === 'yes') ? 'EXISTS' : 'NOT EXISTS';
        $query->set('meta_query', array(
            array(
                'key'     => '_thumbnail_id',
                'compare' => $compare,
            ),
        ));
    }

    // Sort by translation (new key)
    if (!empty($_GET['orderby']) && $_GET['orderby'] === 'translation') {
        $query->set('meta_key', 'word_translation');
        $query->set('orderby', 'meta_value');
    }

    ll_tools_prepare_words_admin_search_query($query);
}

/**
 * Register bulk action for marking words for reprocessing
 */
function ll_words_register_bulk_reprocess_action($bulk_actions) {
    $bulk_actions['ll_mark_reprocess'] = __('Mark for Audio Reprocessing', 'll-tools-text-domain');
    return $bulk_actions;
}
add_filter('bulk_actions-edit-words', 'll_words_register_bulk_reprocess_action');

/**
 * Handle bulk action for marking words for reprocessing
 */
function ll_words_handle_bulk_reprocess_action($redirect_to, $doaction, $post_ids) {
    if ($doaction !== 'll_mark_reprocess') {
        return $redirect_to;
    }

    $processed = 0;
    $skipped = 0;

    foreach ($post_ids as $word_post_id) {
        // Find all word_audio children of this word
        $audio_posts = get_posts([
            'post_type' => 'word_audio',
            'post_parent' => $word_post_id,
            'post_status' => ['publish', 'draft'],
            'posts_per_page' => -1,
            'fields' => 'ids',
        ]);

        if (!empty($audio_posts)) {
            foreach ($audio_posts as $audio_post_id) {
                update_post_meta($audio_post_id, '_ll_needs_audio_processing', '1');
                $processed++;
            }
        } else {
            $skipped++;
        }
    }

    $redirect_to = add_query_arg([
        'll_reprocess_marked' => $processed,
        'll_reprocess_skipped' => $skipped
    ], $redirect_to);

    return $redirect_to;
}
add_filter('handle_bulk_actions-edit-words', 'll_words_handle_bulk_reprocess_action', 10, 3);

/**
 * Display admin notice after bulk reprocessing action
 */
function ll_words_bulk_reprocess_admin_notice() {
    if (!isset($_GET['ll_reprocess_marked'])) {
        return;
    }

    $processed = intval($_GET['ll_reprocess_marked']);
    $skipped = isset($_GET['ll_reprocess_skipped']) ? intval($_GET['ll_reprocess_skipped']) : 0;

    if ($processed > 0) {
        $message = sprintf(
            _n(
                '%d word marked for audio reprocessing.',
                '%d words marked for audio reprocessing.',
                $processed,
                'll-tools-text-domain'
            ),
            $processed
        );

        if ($skipped > 0) {
            $message .= ' ' . sprintf(
                _n(
                    '%d word skipped (no audio file).',
                    '%d words skipped (no audio file).',
                    $skipped,
                    'll-tools-text-domain'
                ),
                $skipped
            );
        }

        $processor_url = admin_url('tools.php?page=ll-audio-processor');
        $message .= sprintf(
            ' <a href="%s">%s</a>',
            esc_url($processor_url),
            __('Go to Audio Processor', 'll-tools-text-domain')
        );

        printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', $message);
    } elseif ($skipped > 0) {
        printf(
            '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
            sprintf(
                _n(
                    '%d word skipped (no audio recordings).',
                    '%d words skipped (no audio recordings).',
                    $skipped,
                    'll-tools-text-domain'
                ),
                $skipped
            )
        );
    }
}
add_action('admin_notices', 'll_words_bulk_reprocess_admin_notice');

/**
 * Build quick-edit category visibility IDs keyed by word set ID.
 *
 * Categories are grouped by their isolation origin so each word set prefers its
 * isolated copy while still falling back to the shared source term if isolation
 * is incomplete. Ancestors are included so the checklist tree keeps context.
 *
 * @return array<string,array<int,int>>
 */
function ll_words_get_quick_edit_category_ids_by_wordset(): array {
    $wordsets = get_terms([
        'taxonomy'   => 'wordset',
        'hide_empty' => false,
    ]);
    if (is_wp_error($wordsets) || empty($wordsets)) {
        return [];
    }

    $categories = get_terms([
        'taxonomy'   => 'word-category',
        'hide_empty' => false,
    ]);
    if (is_wp_error($categories) || empty($categories)) {
        return [];
    }

    $source_by_origin = [];
    $isolated_by_origin = [];

    foreach ($categories as $category) {
        if (!($category instanceof WP_Term) || $category->taxonomy !== 'word-category') {
            continue;
        }

        $term_id = (int) $category->term_id;
        if ($term_id <= 0) {
            continue;
        }

        $origin_id = function_exists('ll_tools_get_category_isolation_source_id')
            ? (int) ll_tools_get_category_isolation_source_id($category)
            : 0;
        if ($origin_id <= 0) {
            $origin_id = $term_id;
        }

        $owner_wordset_id = function_exists('ll_tools_get_category_wordset_owner_id')
            ? (int) ll_tools_get_category_wordset_owner_id($category)
            : 0;

        if ($owner_wordset_id > 0) {
            if (!isset($isolated_by_origin[$origin_id])) {
                $isolated_by_origin[$origin_id] = [];
            }

            if (
                !isset($isolated_by_origin[$origin_id][$owner_wordset_id])
                || $term_id < (int) $isolated_by_origin[$origin_id][$owner_wordset_id]
            ) {
                $isolated_by_origin[$origin_id][$owner_wordset_id] = $term_id;
            }
            continue;
        }

        if (!isset($source_by_origin[$origin_id]) || $term_id < (int) $source_by_origin[$origin_id]) {
            $source_by_origin[$origin_id] = $term_id;
        }
    }

    $origin_ids = array_values(array_unique(array_merge(
        array_map('intval', array_keys($source_by_origin)),
        array_map('intval', array_keys($isolated_by_origin))
    )));
    sort($origin_ids, SORT_NUMERIC);

    $category_ids_by_wordset = [];
    foreach ($wordsets as $wordset) {
        if (!($wordset instanceof WP_Term) || $wordset->taxonomy !== 'wordset') {
            continue;
        }

        $wordset_id = (int) $wordset->term_id;
        if ($wordset_id <= 0) {
            continue;
        }

        $visible_ids = [];
        foreach ($origin_ids as $origin_id) {
            $effective_id = isset($isolated_by_origin[$origin_id][$wordset_id])
                ? (int) $isolated_by_origin[$origin_id][$wordset_id]
                : (int) ($source_by_origin[$origin_id] ?? 0);
            if ($effective_id <= 0) {
                continue;
            }

            $visible_ids[$effective_id] = $effective_id;
        }

        $ids = array_values(array_map('intval', array_keys($visible_ids)));
        sort($ids, SORT_NUMERIC);
        $category_ids_by_wordset[(string) $wordset_id] = $ids;
    }

    return $category_ids_by_wordset;
}

/**
 * Build quick-edit word set term rows for client-side scope resolution.
 *
 * @return array<int,array{id:int,name:string,slug:string}>
 */
function ll_words_get_quick_edit_wordset_rows(): array {
    $wordsets = get_terms([
        'taxonomy'   => 'wordset',
        'hide_empty' => false,
    ]);
    if (is_wp_error($wordsets) || empty($wordsets)) {
        return [];
    }

    usort($wordsets, static function (WP_Term $left, WP_Term $right): int {
        $left_name = (string) $left->name;
        $right_name = (string) $right->name;

        if (function_exists('ll_tools_locale_compare_strings')) {
            $cmp = ll_tools_locale_compare_strings($left_name, $right_name);
        } else {
            $cmp = strnatcasecmp($left_name, $right_name);
        }

        return ($cmp !== 0) ? $cmp : (((int) $left->term_id) <=> ((int) $right->term_id));
    });

    $rows = [];
    foreach ($wordsets as $wordset) {
        if (!($wordset instanceof WP_Term) || $wordset->taxonomy !== 'wordset') {
            continue;
        }

        $rows[] = [
            'id' => (int) $wordset->term_id,
            'name' => (string) $wordset->name,
            'slug' => (string) $wordset->slug,
        ];
    }

    return $rows;
}

/**
 * Build the localized quick-edit scope configuration for words list tables.
 *
 * @return array<string,mixed>
 */
function ll_words_get_quick_edit_scope_config(): array {
    return [
        'wordsets' => ll_words_get_quick_edit_wordset_rows(),
        'categoryIdsByWordset' => ll_words_get_quick_edit_category_ids_by_wordset(),
        'strings' => [
            'selectWordsetNotice' => __('Select a word set to edit categories.', 'll-tools-text-domain'),
            'outOfScopeCategoryTitle' => __('This category is currently assigned but does not belong to the selected word set.', 'll-tools-text-domain'),
        ],
    ];
}

/**
 * Enqueue admin script for bulk edit category handling
 */
function ll_words_enqueue_bulk_edit_script($hook) {
    ll_enqueue_bulk_category_edit_script('words', 'll-words-bulk-edit', 'js/bulk-category-edit.js', 'll_words_get_common_categories');

    global $pagenow, $typenow;
    if ($pagenow !== 'edit.php' || $typenow !== 'words') {
        return;
    }

    wp_localize_script('ll-words-bulk-edit', 'llWordsQuickEditData', ll_words_get_quick_edit_scope_config());
}
add_action('admin_enqueue_scripts', 'll_words_enqueue_bulk_edit_script');

/**
 * AJAX handler to get common categories for selected posts
 */
function ll_words_get_common_categories() {
    ll_get_common_categories_for_post_type('words');
}
add_action('wp_ajax_ll_words_get_common_categories', 'll_words_get_common_categories');

/**
 * Handle bulk edit category removal - runs after WordPress processes bulk edit
 */
function ll_words_handle_bulk_edit_categories($post_id) {
    ll_handle_bulk_category_edit($post_id, 'words');
}
add_action('edit_post', 'll_words_handle_bulk_edit_categories', 999, 1);

/**
 * Prevent publishing a words post without at least one published word_audio
 */
add_action('save_post_words', 'll_validate_word_audio_before_publish', 10, 3);
add_action('rest_after_insert_words', 'll_validate_word_audio_after_rest_insert', 10, 3);
add_filter('rest_pre_dispatch', 'll_tools_track_rest_dispatch_start', 10, 3);
add_filter('rest_post_dispatch', 'll_tools_track_rest_dispatch_end', 10, 3);

/**
 * Mark active REST dispatch scope.
 *
 * @param mixed           $result
 * @param WP_REST_Server  $server
 * @param WP_REST_Request $request
 * @return mixed
 */
function ll_tools_track_rest_dispatch_start($result, $server, $request) {
    $depth = isset($GLOBALS['ll_tools_active_rest_request_depth'])
        ? (int) $GLOBALS['ll_tools_active_rest_request_depth']
        : 0;
    $GLOBALS['ll_tools_active_rest_request_depth'] = $depth + 1;
    $GLOBALS['ll_tools_active_rest_request'] = true;
    return $result;
}

/**
 * Clear active REST dispatch scope.
 *
 * @param mixed           $response
 * @param WP_REST_Server  $server
 * @param WP_REST_Request $request
 * @return mixed
 */
function ll_tools_track_rest_dispatch_end($response, $server, $request) {
    $depth = isset($GLOBALS['ll_tools_active_rest_request_depth'])
        ? (int) $GLOBALS['ll_tools_active_rest_request_depth']
        : 0;
    $depth = max(0, $depth - 1);
    $GLOBALS['ll_tools_active_rest_request_depth'] = $depth;
    $GLOBALS['ll_tools_active_rest_request'] = ($depth > 0);
    return $response;
}

/**
 * Detect whether current execution is serving a REST request.
 *
 * @return bool
 */
function ll_tools_is_rest_request_context() {
    if (!empty($GLOBALS['ll_tools_active_rest_request'])) {
        return true;
    }

    if (defined('REST_REQUEST') && REST_REQUEST) {
        return true;
    }

    if (function_exists('wp_is_serving_rest_request') && wp_is_serving_rest_request()) {
        return true;
    }

    return false;
}

function ll_validate_word_audio_before_publish($post_id, $post, $update) {
    // REST saves (Gutenberg) set terms after save_post, so enforce in rest_after_insert_words instead.
    if (ll_tools_is_rest_request_context()) {
        return;
    }

    ll_enforce_word_audio_publish_requirement((int) $post_id, $post, (bool) $update);
}

/**
 * REST counterpart of the publish requirement guard.
 *
 * @param WP_Post         $post
 * @param WP_REST_Request $request
 * @param bool            $creating
 * @return void
 */
function ll_validate_word_audio_after_rest_insert($post, $request, $creating) {
    if (!($post instanceof WP_Post) || $post->post_type !== 'words') {
        return;
    }

    $blocked = ll_enforce_word_audio_publish_requirement((int) $post->ID, $post, !$creating);

    // keep REST response payload aligned with persisted status when we block publish
    if ($blocked) {
        $post->post_status = 'draft';
    }
}

/**
 * Shared enforcement for the word-audio publish requirement.
 *
 * @param int     $post_id
 * @param WP_Post $post
 * @param bool    $update
 * @return bool True when publish was blocked.
 */
function ll_enforce_word_audio_publish_requirement($post_id, $post, $update) {
    static $is_enforcing = false;

    if ($is_enforcing || !($post instanceof WP_Post) || $post->post_type !== 'words') {
        return false;
    }

    if ($post_id <= 0 || wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
        return false;
    }

    // Allow one-time skip set during programmatic creation (e.g., non-audio image imports)
    if (get_post_meta($post_id, '_ll_skip_audio_requirement_once', true) === '1') {
        delete_post_meta($post_id, '_ll_skip_audio_requirement_once');
        return false;
    }

    // Filter hook for programmatic opt-outs
    if (apply_filters('ll_tools_skip_audio_requirement', false, $post_id, $post, $update)) {
        return false;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return false;
    }

    // Only intervene if trying to publish
    if ($post->post_status !== 'publish') {
        return false;
    }

    // Skip enforcement for categories whose quiz config does not require audio
    if (!ll_word_requires_audio_to_publish($post_id)) {
        return false;
    }

    if (ll_tools_word_has_published_audio($post_id)) {
        return false;
    }

    $is_enforcing = true;
    try {
        wp_update_post([
            'ID' => $post_id,
            'post_status' => 'draft',
        ]);
    } finally {
        $is_enforcing = false;
    }

    // Set a transient to show admin notice
    set_transient('ll_word_publish_blocked_' . get_current_user_id(), $post_id, 60);
    return true;
}

/**
 * Determine whether prompt-card context allows a referenced word to publish without audio.
 *
 * @param int $word_id Word post ID.
 * @return bool True when a no-audio prompt-card context references the word.
 */
function ll_tools_word_prompt_card_reference_allows_no_audio(int $word_id): bool {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return false;
    }

    $post_type = defined('LL_TOOLS_PROMPT_CARD_POST_TYPE') ? LL_TOOLS_PROMPT_CARD_POST_TYPE : 'll_prompt_card';
    $prompt_image_meta_key = defined('LL_TOOLS_PROMPT_CARD_PROMPT_IMAGE_WORD_ID_META_KEY') ? LL_TOOLS_PROMPT_CARD_PROMPT_IMAGE_WORD_ID_META_KEY : '_ll_prompt_card_prompt_image_word_id';
    $correct_answer_meta_key = defined('LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY') ? LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY : '_ll_prompt_card_correct_answer_word_id';
    $wrong_answer_meta_key = defined('LL_TOOLS_PROMPT_CARD_WRONG_ANSWER_WORD_IDS_META_KEY') ? LL_TOOLS_PROMPT_CARD_WRONG_ANSWER_WORD_IDS_META_KEY : '_ll_prompt_card_wrong_answer_word_ids';

    $prompt_card_ids = get_posts([
        'post_type'      => $post_type,
        'post_status'    => ['publish', 'draft', 'pending', 'future', 'private'],
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'suppress_filters' => true,
        'meta_query'     => [
            'relation' => 'OR',
            [
                'key'     => $prompt_image_meta_key,
                'value'   => (string) $word_id,
                'compare' => '=',
            ],
            [
                'key'     => $correct_answer_meta_key,
                'value'   => (string) $word_id,
                'compare' => '=',
            ],
            [
                'key'     => $wrong_answer_meta_key,
                'value'   => 'i:' . $word_id . ';',
                'compare' => 'LIKE',
            ],
            [
                'key'     => $wrong_answer_meta_key,
                'value'   => '"' . $word_id . '"',
                'compare' => 'LIKE',
            ],
        ],
    ]);

    $prompt_card_ids = array_values(array_filter(array_map('intval', (array) $prompt_card_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($prompt_card_ids)) {
        return false;
    }

    foreach ($prompt_card_ids as $prompt_card_id) {
        if (ll_tools_prompt_card_reference_allows_no_audio($prompt_card_id)) { return true; }
    }

    return false;
}

/** Shared exact no-audio rule for one already-matched prompt-card reference. */
function ll_tools_prompt_card_reference_allows_no_audio(int $prompt_card_id, ?bool &$complete = null): bool {
    global $wpdb;
    $complete = true;
    $wordset_ids = wp_get_post_terms($prompt_card_id, 'wordset', ['fields' => 'ids']);
    $complete = !is_wp_error($wordset_ids) && $wpdb->last_error === '';
    $wordset_ids = is_wp_error($wordset_ids)
        ? []
        : array_values(array_filter(array_map('intval', (array) $wordset_ids), static function (int $id): bool {
            return $id > 0;
        }));

    $read_complete = true;
    if (
        !empty($wordset_ids)
        && function_exists('ll_tools_wordset_uses_sign_language_mode')
        && ll_tools_wordset_uses_sign_language_mode($wordset_ids, $read_complete)
    ) {
        $complete = $complete && $read_complete;
        return true;
    }
    $complete = $complete && $read_complete;

    $category_ids = wp_get_post_terms($prompt_card_id, 'word-category', ['fields' => 'ids']);
    $complete = $complete && !is_wp_error($category_ids) && $wpdb->last_error === '';
    if (is_wp_error($category_ids) || empty($category_ids)) {
        return false;
    }

    foreach ((array) $category_ids as $category_id) {
        $category_id = (int) $category_id;
        if ($category_id <= 0) {
            continue;
        }

        $read_complete = true;
        if (function_exists('ll_tools_is_category_recording_disabled') && ll_tools_is_category_recording_disabled($category_id, $read_complete)) {
            $complete = $complete && $read_complete;
            return true;
        }
        $complete = $complete && $read_complete;

        if (!function_exists('ll_tools_get_category_quiz_config') || !function_exists('ll_tools_quiz_requires_audio')) {
            continue;
        }

        $config = ll_tools_get_category_quiz_config($category_id, $read_complete);
        $complete = $complete && $read_complete;
        if (function_exists('ll_tools_apply_wordset_quiz_presentation_overrides')) {
            $config = ll_tools_apply_wordset_quiz_presentation_overrides((array) $config, $wordset_ids, $read_complete);
            $complete = $complete && $read_complete;
        }

        $option_type = isset($config['option_type']) ? (string) $config['option_type'] : '';
        $is_text_only = get_term_meta($category_id, 'use_word_titles_for_audio', true) === '1';
        $complete = $complete && $wpdb->last_error === '';
        if (!ll_tools_quiz_requires_audio((array) $config, $option_type) || $is_text_only) {
            return true;
        }
    }
    return false;
}

/**
 * Determine whether the word needs audio based on its categories' quiz config.
 *
 * @param int $post_id Word post ID.
 * @return bool True when audio is required; false when all categories quiz without audio.
 */
function ll_word_requires_audio_to_publish($post_id, ?bool $prompt_reference_no_audio = null, ?bool &$complete = null) {
    global $wpdb;
    $complete = true;
    // Default to requiring audio if quiz helpers aren't available
    if (!function_exists('ll_tools_get_category_quiz_config') || !function_exists('ll_tools_quiz_requires_audio')) {
        return true;
    }

    $wordset_ids = wp_get_post_terms((int) $post_id, 'wordset', ['fields' => 'ids']);
    $complete = !is_wp_error($wordset_ids) && $wpdb->last_error === '';
    $read_complete = true;
    if (
        !is_wp_error($wordset_ids)
        && function_exists('ll_tools_wordset_uses_sign_language_mode')
        && ll_tools_wordset_uses_sign_language_mode((array) $wordset_ids, $read_complete)
    ) {
        $complete = $complete && $read_complete;
        return false;
    }
    $complete = $complete && $read_complete;

    if ($prompt_reference_no_audio ?? ll_tools_word_prompt_card_reference_allows_no_audio((int) $post_id)) {
        return false;
    }

    $cat_ids = wp_get_post_terms((int) $post_id, 'word-category', ['fields' => 'ids']);
    $complete = $complete && !is_wp_error($cat_ids) && $wpdb->last_error === '';
    if (is_wp_error($cat_ids) || empty($cat_ids)) {
        return true;
    }

    $has_non_audio_category = false;
    foreach ($cat_ids as $tid) {
        $cfg = ll_tools_get_category_quiz_config((int) $tid, $read_complete);
        $complete = $complete && $read_complete;
        $needs_audio = ll_tools_quiz_requires_audio($cfg, isset($cfg['option_type']) ? $cfg['option_type'] : '');

        // If recording is explicitly disabled for the category, treat it as non-audio.
        if (function_exists('ll_tools_is_category_recording_disabled') && ll_tools_is_category_recording_disabled((int) $tid, $read_complete)) {
            $complete = $complete && $read_complete;
            $has_non_audio_category = true;
            continue;
        }

        $complete = $complete && $read_complete;

        // Legacy/text-only flag also signals no audio requirement.
        $is_text_only = get_term_meta((int) $tid, 'use_word_titles_for_audio', true) === '1';

        $complete = $complete && $wpdb->last_error === '';

        if (!$needs_audio || $is_text_only) {
            $has_non_audio_category = true;
        }
    }

    // If any assigned category can quiz without audio, allow publish without audio.
    // Audio remains required only when every assigned category needs it.
    return $has_non_audio_category ? false : true;
}

/**
 * Whether a word currently has at least one published audio child.
 *
 * @param int $word_id Word post ID.
 * @return bool
 */
function ll_tools_word_has_published_audio($word_id): bool {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return false;
    }

    global $wpdb;

    $audio_post_id = (int) $wpdb->get_var(
        $wpdb->prepare(
            "
            SELECT p.ID
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm
                ON pm.post_id = p.ID
               AND pm.meta_key = %s
               AND pm.meta_value <> ''
            WHERE p.post_type = %s
              AND p.post_status = %s
              AND p.post_parent = %d
            LIMIT 1
            ",
            'audio_file_path',
            'word_audio',
            'publish',
            $word_id
        )
    );

    return $audio_post_id > 0;
}

/**
 * Whether the word is a draft only because it is still waiting on published audio.
 *
 * @param int $word_id Word post ID.
 * @return bool
 */
function ll_tools_is_word_waiting_for_published_audio($word_id, ?bool $prompt_reference_no_audio = null, ?bool &$complete = null): bool {
    global $wpdb;
    $complete = true;
    $word = get_post((int) $word_id);
    $complete = $wpdb->last_error === '';
    if (!($word instanceof WP_Post) || $word->post_type !== 'words' || $word->post_status !== 'draft') {
        return false;
    }

    $category_ids = wp_get_post_terms($word->ID, 'word-category', ['fields' => 'ids']);
    $complete = $complete && !is_wp_error($category_ids) && $wpdb->last_error === '';
    if (is_wp_error($category_ids) || empty($category_ids)) {
        return false;
    }

    $read_complete = true;
    if (!ll_word_requires_audio_to_publish($word->ID, $prompt_reference_no_audio, $read_complete)) {
        $complete = $complete && $read_complete;
        return false;
    }
    $complete = $complete && $read_complete;

    $waiting = !ll_tools_word_has_published_audio($word->ID);
    $complete = $complete && $wpdb->last_error === '';
    return $waiting;
}

/**
 * Exclude draft words that are only waiting on audio from the no-quizzable-category task.
 *
 * @return int[]
 */
function ll_tools_get_no_quizzable_categories_audio_waiting_word_ids(): array {
    $query_args = [
        'post_type'              => 'words',
        'post_status'            => ['draft'],
        'posts_per_page'         => -1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'suppress_filters'       => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ];

    $tax_clause = ll_tools_get_words_without_quizzable_categories_tax_clause();
    if (is_array($tax_clause) && !empty($tax_clause)) {
        $query_args['tax_query'] = [$tax_clause];
    }

    $candidate_ids = get_posts($query_args);
    $excluded_ids = [];

    foreach ((array) $candidate_ids as $candidate_id) {
        $candidate_id = (int) $candidate_id;
        if ($candidate_id <= 0 || !ll_tools_is_word_waiting_for_published_audio($candidate_id)) {
            continue;
        }

        $excluded_ids[] = $candidate_id;
    }

    return array_values(array_unique(array_map('intval', $excluded_ids)));
}

/**
 * Apply exclusions for draft words that are waiting on audio.
 *
 * @param array<string,mixed> $query_args
 * @return array<string,mixed>
 */
function ll_tools_exclude_waiting_audio_drafts_from_no_quizzable_categories_query_args(array $query_args, ?array $excluded_ids = null): array {
    $excluded_ids = $excluded_ids ?? ll_tools_get_no_quizzable_categories_audio_waiting_word_ids();
    if (empty($excluded_ids)) {
        return $query_args;
    }

    $existing_ids = array_values(array_filter(array_map('intval', (array) ($query_args['post__not_in'] ?? [])), static function (int $post_id): bool {
        return $post_id > 0;
    }));

    $query_args['post__not_in'] = array_values(array_unique(array_merge($existing_ids, $excluded_ids)));

    return $query_args;
}

/**
 * Show admin notice when word publishing is blocked
 */
add_action('admin_notices', 'll_show_word_publish_blocked_notice');
function ll_show_word_publish_blocked_notice() {
    $post_id = get_transient('ll_word_publish_blocked_' . get_current_user_id());
    if (!$post_id) {
        return;
    }

    delete_transient('ll_word_publish_blocked_' . get_current_user_id());

    $edit_url = get_edit_post_link($post_id);
    $title = get_the_title($post_id);
    $message = sprintf(
        /* translators: 1: blocked word title, 2: edit post URL */
        __('"%1$s" cannot be published until it has at least one approved audio recording. The post has been saved as a draft. <a href="%2$s">Edit post</a>', 'll-tools-text-domain'),
        esc_html($title),
        esc_url($edit_url)
    );

    echo '<div class="notice notice-warning is-dismissible"><p><strong>' .
        esc_html__('Publishing Blocked:', 'll-tools-text-domain') .
        '</strong> ' . wp_kses_post($message) . '</p></div>';
}

/**
 * Filter words queries to only include posts with published audio
 * This ensures unpublished words don't appear in quizzes/frontend
 */
add_action('pre_get_posts', 'll_filter_words_by_audio_status');
function ll_filter_words_by_audio_status($query) {
    // Only filter frontend queries for words post type
    if (is_admin() || !$query->is_main_query()) {
        return;
    }

    if ($query->get('post_type') !== 'words') {
        return;
    }

    // Add a meta query to check for published audio
    $existing_meta_query = $query->get('meta_query') ?: [];

    // We can't directly join to word_audio in meta_query, so we'll use a different approach
    // We'll filter in a more direct way using posts_where
    add_filter('posts_where', 'll_filter_words_with_audio_where', 10, 2);
}

/**
 * SQL WHERE clause to filter words with published audio
 */
function ll_filter_words_with_audio_where($where, $query) {
    global $wpdb;

    // Only apply to our specific query
    if (is_admin() || $query->get('post_type') !== 'words') {
        return $where;
    }

    // Remove this filter after use to prevent affecting other queries
    remove_filter('posts_where', 'll_filter_words_with_audio_where', 10);

    // Add condition: words post must have at least one published word_audio child
    $where .= " AND {$wpdb->posts}.ID IN (
        SELECT DISTINCT post_parent
        FROM {$wpdb->posts}
        WHERE post_type = 'word_audio'
        AND post_status = 'publish'
        AND post_parent IS NOT NULL
        AND post_parent > 0
    )";

    return $where;
}
