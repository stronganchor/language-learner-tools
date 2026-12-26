<?php
if (!defined('WPINC')) { die; }

/***************************
 * [word_audio] Shortcode
 * 
 * This shortcode displays a word with an interactive audio player icon.
 **************************/

/**
 * Shortcode handler for [word_audio].
 *
 * @param array $atts Shortcode attributes.
 * @param string|null $content The content within the shortcode.
 * @return string The HTML output for the word audio.
 */
function ll_word_audio_shortcode($atts = [], $content = null) {
    // Capture and cache the hosting post ID once per request to avoid pollution from nested queries or prior shortcodes
    $host_post_id = ll_word_audio_get_host_post_id();

    // Ensure content is not empty
    if ($content === null || $content === '') {
        return '';
    }

    if (function_exists('ll_tools_enqueue_public_assets')) {
        ll_tools_enqueue_public_assets();
    }
    ll_enqueue_word_audio_js();

    $context = ll_word_audio_extract_context($atts, $content);
    if (empty($context['visibility_complete'])) {
        ll_tools_mark_vocab_visibility_response_incomplete();
        return do_shortcode($context['original_content']);
    }
    $attributes = $context['attributes'];
    $original_content = $context['original_content'];
    $has_parenthesis = $context['has_parenthesis'];
    $normalized_content = $context['normalized_content'];
    $word_post = $context['word_post'];
    $audio_file = $context['audio_file'];

    $is_missing_audio = empty($word_post) || empty($audio_file);

    // Keep track of instances of word_audio with no matching audio file for site admins.
    if (current_user_can('manage_options')) {
        if ($is_missing_audio) {
            // Cache the missing audio instance
            ll_cache_missing_audio_instance($normalized_content, $host_post_id);
        } else {
            // Remove the word from the missing audio cache if it exists
            ll_remove_missing_audio_instance($normalized_content);
        }
    }
	    
    // If no posts found, return the original content processed for nested shortcodes
    if (empty($word_post)) {
        return do_shortcode($original_content);
    }

	$english_meaning = '';
	
    // Retrieve the English meaning if needed
    if (!$has_parenthesis && $attributes['translate'] !== 'no') {
    	$english_meaning = get_post_meta($word_post->ID, 'word_english_meaning', true);
	}
	
    $controls = ll_word_audio_get_controls_data();

    // Generate unique ID for the audio element
    $audio_id = uniqid('audio_');

    // Construct the output with an interactive audio player icon
    $output = '<span class="ll-word-audio">';
    if (!empty($audio_file)) {
        $output .= sprintf(
            '<button type="button" id="%1$s_button" class="ll-word-audio__button" aria-controls="%1$s" aria-label="%2$s" data-audio-id="%1$s"><span class="ll-word-audio__icon" aria-hidden="true"><img id="%1$s_icon" class="ll-word-audio__icon-image" src="%3$s" width="10" height="10" alt="" data-no-lazy="1" /></span><span id="%1$s_label" class="screen-reader-text ll-word-audio__label">%4$s</span></button>',
            esc_attr($audio_id),
            esc_attr($controls['playLabel']),
            esc_url($controls['playIconUrl']),
            esc_html($controls['playLabel'])
        );
        $output .= sprintf(
            '<audio id="%1$s" class="ll-word-audio__audio" preload="none" hidden><source src="%2$s" type="audio/mpeg"></audio>',
            esc_attr($audio_id),
            esc_url($audio_file)
        );
    }
    $caption = do_shortcode($original_content);
    // The same shortcode also plays IPA, source quotations and translated
    // prompts. Mark only plain captions matching the named transcription.
    if (function_exists('ll_tools_zza_enabled') && ll_tools_zza_enabled()
        && $attributes['word_audio_id'] > 0 && $attributes['translate'] === 'no' && !$has_parenthesis
        && $audio_file !== '' && $caption === $original_content && strpbrk($caption, '<[]>') === false) {
        $source = (string) get_post_meta($attributes['word_audio_id'], 'recording_text', true);
        $trim = " \t\n\r.?!";
        if ($source !== '' && trim(html_entity_decode($caption, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $trim) === trim($source, $trim)) {
            $caption = ll_tools_zza_markup($caption);
        }
    }
    $output .= $caption;
    if (is_string($english_meaning) && $english_meaning !== '') {
        $output .= ' (' . esc_html($english_meaning) . ')';
    }
    $output .= '</span>';

    return $output;
}
add_shortcode('word_audio', 'll_word_audio_shortcode');

/**
 * Extract normalized content and related data for the [word_audio] shortcode.
 *
 * @param array $atts Shortcode attributes.
 * @param string $content Raw shortcode content.
 * @return array {
 *     @type array       $attributes        Parsed shortcode attributes with defaults applied.
 *     @type string      $original_content  Unmodified shortcode content.
 *     @type bool|int    $has_parenthesis   Whether the content already contains a translation in parentheses.
 *     @type string      $normalized_content Content normalized for lookups.
 *     @type WP_Post|false|null $word_post  Matched word post (if any).
 *     @type string      $audio_file        Audio file meta value (if any).
 *     @type bool        $visibility_complete False after an uncertain privacy read.
 * }
 */
function ll_word_audio_extract_context($atts, $content) {
    $attributes = shortcode_atts(array(
        'translate' => 'yes', // Default is to provide a translation in parentheses
        'id' => null, // If set, it will look up the word post by ID
        'recording_type' => '', // Optional recording type slug to use
        'word_audio_id' => null, // Optional exact word_audio post ID to use
    ), $atts);

    $attributes['translate'] = sanitize_key((string) $attributes['translate']);
    $attributes['recording_type'] = sanitize_title((string) $attributes['recording_type']);
    $attributes['word_audio_id'] = !empty($attributes['word_audio_id']) ? (int) $attributes['word_audio_id'] : 0;

    // Store the unmodified content for later
    $original_content = $content;

    // Strip nested shortcodes temporarily
    $stripped_content = preg_replace('/\[.*?\]/', '', $content);

    // Strip out parenthesis if it exists
    $parentheses_regex = '/\s*\(([^)]+)\)/';
    $has_parenthesis = preg_match($parentheses_regex, $stripped_content, $matches);
    $without_parentheses = preg_replace($parentheses_regex, '', $stripped_content);

    $normalized_content = ll_normalize_case($without_parentheses);

    $lookup_statuses = ll_word_audio_get_lookup_statuses();

    if (!empty($attributes['id'])) {
        $post_id = intval($attributes['id']); // Ensure the ID is an integer
        $word_post = get_post($post_id); // Retrieve the post by ID
    } else {
        $word_post = ll_find_post_by_exact_title($normalized_content, 'words', $lookup_statuses);
    }

    $visibility_complete = true;
    if (!ll_word_audio_can_render_word_post($word_post, $visibility_complete)) {
        $word_post = null;
    }

    if (
        $visibility_complete
        && !$word_post
        && $attributes['word_audio_id'] > 0
        && function_exists('ll_get_word_audio_post')
    ) {
        $selected_audio_post = ll_get_word_audio_post(0, [
            'word_audio_id' => $attributes['word_audio_id'],
        ]);

        if ($selected_audio_post instanceof WP_Post && (int) $selected_audio_post->post_parent > 0) {
            $parent_word_post = get_post((int) $selected_audio_post->post_parent);
            if (ll_word_audio_can_render_word_post($parent_word_post, $visibility_complete)) {
                $word_post = $parent_word_post;
            }
        }
    }

    // Retrieve the audio file for this word (prefer processed word_audio posts).
    $audio_file = '';
    if (!empty($word_post) && function_exists('ll_get_word_audio_url')) {
        $audio_file = ll_get_word_audio_url($word_post->ID, array(
            'recording_type' => $attributes['recording_type'],
            'word_audio_id' => $attributes['word_audio_id'],
        ));
    }

    return array(
        'attributes' => $attributes,
        'original_content' => $original_content,
        'has_parenthesis' => $has_parenthesis,
        'normalized_content' => $normalized_content,
        'word_post' => $word_post,
        'audio_file' => $audio_file,
        'visibility_complete' => $visibility_complete,
    );
}

function ll_word_audio_get_lookup_statuses(): array {
    if (current_user_can('edit_posts') || current_user_can('manage_options')) {
        return array('publish', 'draft', 'pending', 'private');
    }

    return array('publish');
}

function ll_word_audio_can_render_word_post($word_post, ?bool &$complete = null): bool {
    $complete = true;
    if (!($word_post instanceof WP_Post) || $word_post->post_type !== 'words') {
        return false;
    }

    if ($word_post->post_status === 'publish') {
        return !function_exists('ll_tools_user_can_view_vocab_post')
            || ll_tools_user_can_view_vocab_post($word_post, 0, $complete);
    }

    return current_user_can('edit_post', (int) $word_post->ID);
}

/**
 * Returns the localized labels and assets used by the word audio controls.
 *
 * @return array<string, string>
 */
function ll_word_audio_get_controls_data() {
    return array(
        'playLabel' => __('Play audio', 'll-tools-text-domain'),
        'pauseLabel' => __('Pause audio', 'll-tools-text-domain'),
        'playIconUrl' => LL_TOOLS_BASE_URL . 'media/play-symbol.svg',
        'pauseIconUrl' => LL_TOOLS_BASE_URL . 'media/stop-symbol.svg',
    );
}

/**
 * Resolve the main-query post hosting this shortcode without caching an empty
 * or earlier query context. WP_Query already memoizes its queried object.
 *
 * @return int
 */
function ll_word_audio_get_host_post_id() {
    $host_id = 0;

    // Prefer the main query's object; this stays stable even when other shortcodes run nested queries.
    if (isset($GLOBALS['wp_the_query']) && $GLOBALS['wp_the_query'] instanceof WP_Query) {
        $host_id = (int) $GLOBALS['wp_the_query']->get_queried_object_id();
    }

    if (!$host_id) {
        $host_id = (int) get_queried_object_id();
    }

    if (!$host_id && isset($GLOBALS['post']) && $GLOBALS['post'] instanceof WP_Post) {
        $host_id = (int) $GLOBALS['post']->ID;
    }

    if (!$host_id) {
        $host_id = (int) get_the_ID();
    }

    return $host_id;
}

/**
 * Enqueues the JavaScript necessary for the word_audio shortcode.
 */
function ll_enqueue_word_audio_js() {
    static $enqueued = false;
    if ($enqueued) {
        return;
    }
    $enqueued = true;

    ll_enqueue_asset_by_timestamp('js/word-audio.js', 'll-word-audio', array(), true);

    // Pass the plugin ROOT url to JS so it can find /media/*.svg reliably
    wp_localize_script('ll-word-audio', 'll_word_audio_data', array(
        'controls' => ll_word_audio_get_controls_data(),
    ));
}

/**
 * Caches instances of missing audio for administrator users.
 *
 * @param string $word The word with missing audio.
 * @param int    $post_id The post ID associated with the word.
 */
function ll_cache_missing_audio_instance($word, $post_id) {
    $post_id = intval($post_id);
    if (function_exists('ll_sanitize_word_title_text')) {
        $word = ll_sanitize_word_title_text($word);
    } else {
        // Basic fallback sanitization: strip shortcodes/tags, parentheses, and trim.
        $word = strip_shortcodes($word);
        $word = wp_strip_all_tags($word);
        $word = preg_replace('/\s*\([^)]*\)/u', '', $word);
        $word = preg_replace('/\s+/u', ' ', $word);
        $word = trim($word);
    }

    $missing_audio_instances = get_option('ll_missing_audio_instances', array());
    $existing_post_id = isset($missing_audio_instances[$word]) ? intval($missing_audio_instances[$word]) : null;

    if ($post_id <= 0) {
        if ($existing_post_id === null) {
            $missing_audio_instances[$word] = 0;
            update_option('ll_missing_audio_instances', $missing_audio_instances);
        }
        return;
    }

    if ($existing_post_id !== $post_id) {
        $missing_audio_instances[$word] = $post_id;
        update_option('ll_missing_audio_instances', $missing_audio_instances);
    }
}

/**
 * Removes a word from the missing audio cache.
 *
 * @param string $word The word to remove from the cache.
 */
function ll_remove_missing_audio_instance($word) {
    $missing_audio_instances = get_option('ll_missing_audio_instances', array());

    if (isset($missing_audio_instances[$word])) {
        unset($missing_audio_instances[$word]);
        update_option('ll_missing_audio_instances', $missing_audio_instances);
    }
}

/**
 * Compares two strings character by character.
 *
 * @param string $str1 The first string.
 * @param string $str2 The second string.
 * @return bool True if strings are identical, false otherwise.
 */
function ll_strcmp($str1, $str2) {
    $len1 = strlen($str1);
    $len2 = strlen($str2);

    if ($len1 !== $len2) {
        return false;
    }

    for ($i = 0; $i < $len1; $i++) {
        if ($str1[$i] !== $str2[$i]) {
            return false;
        }
    }

    return true;
}

/**
 * Finds a post by its exact title, sensitive to special characters.
 *
 * @param string $title The title to search for.
 * @param string $post_type The post type to search within.
 * @return WP_Post|null The matched post or null if not found.
 */
function ll_find_post_by_exact_title($title, $post_type = 'words', $post_statuses = null) {
    if ($post_statuses === null) {
        // Include drafts/pending so admin recording and upload workflows can detect newly created words.
        $post_statuses = array('publish', 'draft', 'pending', 'private');
    }

    $query_args = array(
        'post_type' => $post_type,
        'posts_per_page' => -1, // Retrieve all matching posts
        'post_status' => $post_statuses,
        'title' => sanitize_text_field($title),
        'exact' => true,
    );

    $query = new WP_Query($query_args);

    if ($query->have_posts()) {
        $exact_match = null;
        while ($query->have_posts()) {
            $query->the_post();
            $post = get_post();
            
            if (ll_strcmp($post->post_title, $title)) {
                $exact_match = $post;
                break;
            }
        }
        wp_reset_postdata();
        return $exact_match;
    }

    return null;
}

/**
 * Normalizes the case of a string based on the effective word-title language.
 *
 * @param string $text The text to normalize.
 * @param array  $wordset_ids Optional word set context.
 * @return string The normalized text.
 */
function ll_normalize_case($text, array $wordset_ids = []) {
    $title_language_raw = function_exists('ll_tools_get_wordset_title_language_label')
        ? (string) ll_tools_get_wordset_title_language_label($wordset_ids)
        : '';
    if ($title_language_raw === '') {
        $title_language_raw = (string) get_option('ll_target_language', '');
    }
    $uses_turkish_casing = function_exists('ll_tools_language_uses_turkish_casing')
        ? ll_tools_language_uses_turkish_casing($title_language_raw)
        : false;

	if ($uses_turkish_casing && function_exists('mb_strtolower') && function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        // Normalize the encoding to UTF-8 if not already
        $text = mb_convert_encoding($text, 'UTF-8', mb_detect_encoding($text));

		// Preserve Turkish-style dotted/dotless I casing for Turkish and Zazaki wordsets.
        $firstChar = mb_substr($text, 0, 1, 'UTF-8');
        if ($firstChar === 'i' || $firstChar === "\xC4\xB0" || $firstChar == 'İ') {
			return 'İ' . mb_substr($text, 1, null, 'UTF-8');
        } elseif ($firstChar === 'ı' || $firstChar === 'I') {
            return 'I' . mb_substr($text, 1, null, 'UTF-8');
        } else {
            $firstChar = mb_strtoupper($firstChar, 'UTF-8');
			$text = mb_strtolower($text, 'UTF-8');
       		return $firstChar . mb_substr($text, 1, null, 'UTF-8');
        }
    }

    // Just return the original text if Multibyte String functions aren't available
	return $text;
}

/**
 * Normalize transcription casing to sentence case with Turkish-aware I handling.
 *
 * @param string $text
 * @param array $wordset_ids
 * @return string
 */
function ll_tools_normalize_transcript_case($text, array $wordset_ids = []) {
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }

    $language_raw = '';
    if (!empty($wordset_ids) && function_exists('ll_tools_get_wordset_language_label')) {
        $language_raw = ll_tools_get_wordset_language_label($wordset_ids);
    }
    $uses_turkish_casing = function_exists('ll_tools_language_uses_turkish_casing')
        ? ll_tools_language_uses_turkish_casing($language_raw)
        : false;

    if (function_exists('mb_strtolower') && function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        if ($uses_turkish_casing) {
            $lower = function_exists('ll_tools_lowercase_for_language')
                ? ll_tools_lowercase_for_language($text, $language_raw)
                : mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $text), 'UTF-8');
            $first = mb_substr($lower, 0, 1, 'UTF-8');
            $rest = mb_substr($lower, 1, null, 'UTF-8');
            if ($first === 'i') {
                $first = 'İ';
            } elseif ($first === 'ı') {
                $first = 'I';
            } else {
                $first = mb_strtoupper($first, 'UTF-8');
            }
            return $first . $rest;
        }

        $lower = mb_strtolower($text, 'UTF-8');
        $first = mb_substr($lower, 0, 1, 'UTF-8');
        $rest = mb_substr($lower, 1, null, 'UTF-8');
        return mb_strtoupper($first, 'UTF-8') . $rest;
    }

    return ucfirst(strtolower($text));
}

/**
 * Remove a word from the missing-audio cache when a recording exists.
 */
function ll_tools_clear_missing_audio_for_word($word_id, $word_title = '') {
    if (!function_exists('ll_remove_missing_audio_instance') || !$word_id) {
        return;
    }

    // Prefer the provided title, otherwise pull from the word post.
    if ($word_title === '') {
        $word_post = get_post($word_id);
        if ($word_post && $word_post->post_type === 'words') {
            $word_title = $word_post->post_title;
        }
    }

    // Match the same normalization pipeline used when populating the cache.
    $canonicalize_apostrophes = function ($text) {
        return str_replace(
            array("\u{2019}", "\u{2018}", "\u{201B}", "\u{02BC}", "\u{FF07}"),
            "'",
            (string) $text
        );
    };

    $candidates = [];

    $normalized = $word_title;
    if (function_exists('ll_normalize_case')) {
        $normalized = ll_normalize_case($normalized);
    }
    if (function_exists('ll_missing_audio_sanitize_word_text')) {
        $normalized = ll_missing_audio_sanitize_word_text($normalized);
    }
    if ($normalized !== '') {
        $candidates[] = $normalized;
        $candidates[] = $canonicalize_apostrophes($normalized);
        $candidates[] = preg_replace("/['’ʼ`´]/u", '', $normalized);
    }
    if ($word_title !== '') {
        $candidates[] = $word_title;
        $candidates[] = $canonicalize_apostrophes($word_title);
        $candidates[] = preg_replace("/['’ʼ`´]/u", '', $word_title);
        if (function_exists('ll_normalize_case')) {
            $norm = ll_normalize_case($word_title);
            $candidates[] = $norm;
            $candidates[] = $canonicalize_apostrophes($norm);
            $candidates[] = preg_replace("/['’ʼ`´]/u", '', $norm);
        }
    }

    foreach (array_unique(array_filter($candidates, function ($v) { return is_string($v) && $v !== ''; })) as $cand) {
        ll_remove_missing_audio_instance($cand);
    }
}

/**
 * When saving a word_audio child, automatically clear any missing-audio cache entries for its parent word.
 */
function ll_tools_clear_missing_audio_on_word_audio_save($post_id, $post, $update) {
    if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
        return;
    }
    if (!$post || $post->post_type !== 'word_audio') {
        return;
    }
    $parent_id = (int) $post->post_parent;
    if ($parent_id > 0) {
        ll_tools_clear_missing_audio_for_word($parent_id);
    }
}
add_action('save_post_word_audio', 'll_tools_clear_missing_audio_on_word_audio_save', 20, 3);

?>
