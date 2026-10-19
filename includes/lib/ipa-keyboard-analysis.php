<?php
if (!defined('WPINC')) { die; }

/** Shared transcription analysis and bounded wordset queries. */
function ll_tools_ipa_keyboard_count_special_symbols(string $recording_ipa, string $transcription_mode = 'ipa'): array {
    if (function_exists('ll_tools_word_grid_normalize_ipa_output')) {
        $recording_ipa = ll_tools_word_grid_normalize_ipa_output($recording_ipa, $transcription_mode);
    } else {
        $recording_ipa = trim($recording_ipa);
    }

    if ($recording_ipa === '') {
        return [];
    }

    $tokens = function_exists('ll_tools_word_grid_tokenize_ipa')
        ? ll_tools_word_grid_tokenize_ipa($recording_ipa, $transcription_mode)
        : preg_split('//u', $recording_ipa, -1, PREG_SPLIT_NO_EMPTY);

    if (empty($tokens)) {
        return [];
    }

    $counts = [];
    foreach ($tokens as $token) {
        $token = (string) $token;
        if ($token === '') {
            continue;
        }
        if (function_exists('ll_tools_word_grid_is_special_ipa_token')
            && !ll_tools_word_grid_is_special_ipa_token($token, $transcription_mode)) {
            continue;
        }
        $counts[$token] = (int) ($counts[$token] ?? 0) + 1;
    }

    return $counts;
}


function ll_tools_ipa_keyboard_normalize_letter_key(string $letter, string $language = ''): string {
    $letter = function_exists('ll_tools_word_grid_lowercase')
        ? ll_tools_word_grid_lowercase($letter, $language)
        : strtolower($letter);
    $letter = preg_replace('/[^\p{L}]+/u', '', $letter);
    return (string) $letter;
}

function ll_tools_ipa_keyboard_normalize_ipa_token(string $token, string $mode = 'ipa'): string {
    $token = trim($token);
    if ($token === '') {
        return '';
    }
    if (function_exists('ll_tools_word_grid_normalize_ipa_output')) {
        $token = ll_tools_word_grid_normalize_ipa_output($token, $mode);
    }
    if (function_exists('ll_tools_word_grid_strip_ipa_stress_markers')) {
        $token = ll_tools_word_grid_strip_ipa_stress_markers($token, $mode);
    }
    $token = trim((string) $token);
    if (function_exists('ll_tools_word_grid_is_ipa_stress_marker')
        && ll_tools_word_grid_is_ipa_stress_marker($token, $mode)) {
        return '';
    }
    return $token;
}

function ll_tools_ipa_keyboard_build_recording_letter_map_matches(
    string $recording_text,
    string $recording_ipa,
    string $wordset_language = '',
    string $transcription_mode = 'ipa'
): array {
    $recording_text = trim($recording_text);
    $recording_ipa = function_exists('ll_tools_word_grid_normalize_ipa_output')
        ? ll_tools_word_grid_normalize_ipa_output($recording_ipa, $transcription_mode)
        : trim($recording_ipa);

    if ($recording_text === '' || $recording_ipa === ''
        || !function_exists('ll_tools_word_grid_prepare_text_letters')
        || !function_exists('ll_tools_word_grid_tokenize_ipa')
        || !function_exists('ll_tools_word_grid_align_text_to_ipa')
        || !function_exists('ll_tools_word_grid_is_ipa_stress_marker')) {
        return [];
    }

    $letters = ll_tools_word_grid_prepare_text_letters($recording_text, $wordset_language);
    $tokens = ll_tools_word_grid_tokenize_ipa($recording_ipa, $transcription_mode);
    if (!empty($tokens)) {
        $tokens = array_values(array_filter($tokens, function ($token) use ($transcription_mode) {
            return !ll_tools_word_grid_is_ipa_stress_marker((string) $token, $transcription_mode);
        }));
    }
    if (empty($letters) || empty($tokens)) {
        return [];
    }

    $alignment = ll_tools_word_grid_align_text_to_ipa($letters, $tokens, $transcription_mode);
    if (empty($alignment['matches'])) {
        return [];
    }

    $letter_coverage = $alignment['matched_letters'] / max(1, count($letters));
    $token_coverage = $alignment['matched_tokens'] / max(1, count($tokens));
    if ($alignment['avg_score'] < 0.55 || $letter_coverage < 0.55 || $token_coverage < 0.45) {
        return [];
    }

    $map = [];
    foreach ($alignment['matches'] as $match) {
        $letter_key = ll_tools_ipa_keyboard_normalize_letter_key((string) ($match['text'] ?? ''), $wordset_language);
        $ipa_key = ll_tools_ipa_keyboard_normalize_ipa_token((string) ($match['ipa'] ?? ''), $transcription_mode);
        if ($letter_key === '' || $ipa_key === '') {
            continue;
        }
        if (!isset($map[$letter_key])) {
            $map[$letter_key] = [];
        }
        $map[$letter_key][$ipa_key] = (int) ($map[$letter_key][$ipa_key] ?? 0) + 1;
    }

    return $map;
}


function ll_tools_ipa_keyboard_get_scoped_recording_batch(
    int $wordset_id,
    int $after_id,
    int $limit,
    int $max_id = 0
): array {
    global $wpdb;

    $wordset_id = (int) $wordset_id;
    $after_id = max(0, (int) $after_id);
    $limit = max(1, min(250, (int) $limit));
    $max_id = $max_id > 0 ? $max_id : PHP_INT_MAX;
    if ($wordset_id <= 0 || $after_id >= $max_id) {
        return [];
    }

    $sql = $wpdb->prepare(
        "SELECT a.ID, a.post_parent
         FROM {$wpdb->posts} a
         INNER JOIN {$wpdb->posts} w ON w.ID = a.post_parent
         INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = w.ID
         INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
         WHERE a.post_type = 'word_audio'
           AND a.post_status = 'publish'
           AND w.post_type = 'words'
           AND w.post_status = 'publish'
           AND tt.taxonomy = 'wordset'
           AND tt.term_id = %d
           AND a.ID > %d
           AND a.ID <= %d
         GROUP BY a.ID, a.post_parent
         ORDER BY a.ID ASC
         LIMIT %d",
        $wordset_id,
        $after_id,
        $max_id,
        $limit
    );
    $rows = $wpdb->get_results($sql, ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function ll_tools_ipa_keyboard_get_scoped_recording_snapshot(int $wordset_id): array {
    global $wpdb;

    $sql = $wpdb->prepare(
        "SELECT COUNT(DISTINCT a.ID) AS total, COALESCE(MAX(a.ID), 0) AS max_id
         FROM {$wpdb->posts} a
         INNER JOIN {$wpdb->posts} w ON w.ID = a.post_parent
         INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = w.ID
         INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
         WHERE a.post_type = 'word_audio'
           AND a.post_status = 'publish'
           AND w.post_type = 'words'
           AND w.post_status = 'publish'
           AND tt.taxonomy = 'wordset'
           AND tt.term_id = %d",
        $wordset_id
    );
    $row = $wpdb->get_row($sql, ARRAY_A);
    return [
        'total' => max(0, (int) ($row['total'] ?? 0)),
        'max_id' => max(0, (int) ($row['max_id'] ?? 0)),
    ];
}


function ll_tools_ipa_keyboard_auto_review_meta_key(): string {
    return 'll_auto_transcription_needs_review';
}

function ll_tools_ipa_keyboard_review_fields_meta_key(): string {
    return 'll_auto_transcription_review_fields';
}

function ll_tools_ipa_keyboard_normalize_review_field(string $field): string {
    $field = sanitize_key($field);
    if (in_array($field, ['recording_text', 'recordingtext', 'text', 'orthography', 'ortho'], true)) {
        return 'recording_text';
    }
    if (in_array($field, ['recording_ipa', 'recordingipa', 'ipa', 'transcription', 'pronunciation', 'phonetic'], true)) {
        return 'recording_ipa';
    }

    return '';
}

function ll_tools_ipa_keyboard_normalize_review_fields($fields): array {
    if (is_string($fields)) {
        $fields = preg_split('/[,;|]/', $fields);
    }

    $normalized = [];
    foreach ((array) $fields as $key => $field) {
        if (is_string($key)) {
            if (!$field) {
                continue;
            }
            $field_key = ll_tools_ipa_keyboard_normalize_review_field($key);
            if ($field_key !== '') {
                $normalized[$field_key] = true;
            }
            continue;
        }

        if (is_array($field)) {
            foreach ($field as $nested_field => $enabled) {
                if (!$enabled) {
                    continue;
                }
                $field_key = is_string($nested_field)
                    ? ll_tools_ipa_keyboard_normalize_review_field($nested_field)
                    : ll_tools_ipa_keyboard_normalize_review_field((string) $enabled);
                if ($field_key !== '') {
                    $normalized[$field_key] = true;
                }
            }
            continue;
        }

        $field_key = ll_tools_ipa_keyboard_normalize_review_field((string) $field);
        if ($field_key !== '') {
            $normalized[$field_key] = true;
        }
    }

    return array_values(array_keys($normalized));
}

function ll_tools_ipa_keyboard_get_recording_review_fields(int $recording_id): array {
    if ($recording_id <= 0) {
        return [
            'recording_text' => false,
            'recording_ipa' => false,
        ];
    }

    $fields = [
        'recording_text' => false,
        'recording_ipa' => false,
    ];
    $raw = get_post_meta($recording_id, ll_tools_ipa_keyboard_review_fields_meta_key(), true);
    if (is_array($raw)) {
        foreach ($raw as $field => $enabled) {
            $field_key = is_string($field)
                ? ll_tools_ipa_keyboard_normalize_review_field($field)
                : ll_tools_ipa_keyboard_normalize_review_field((string) $enabled);
            if ($field_key !== '') {
                $fields[$field_key] = is_string($field) ? !empty($enabled) : true;
            }
        }
    } elseif (is_string($raw) && trim($raw) !== '') {
        foreach (ll_tools_ipa_keyboard_normalize_review_fields($raw) as $field_key) {
            $fields[$field_key] = true;
        }
    }

    $has_field_meta = is_array($raw) ? !empty($raw) : (is_string($raw) && trim($raw) !== '');
    if (!$has_field_meta && (string) get_post_meta($recording_id, ll_tools_ipa_keyboard_auto_review_meta_key(), true) === '1') {
        $fields['recording_ipa'] = true;
    }

    return $fields;
}

function ll_tools_ipa_keyboard_get_recording_review_field_list(int $recording_id): array {
    $fields = ll_tools_ipa_keyboard_get_recording_review_fields($recording_id);
    return array_values(array_keys(array_filter($fields)));
}

function ll_tools_ipa_keyboard_recording_field_needs_review(int $recording_id, string $field): bool {
    $field_key = ll_tools_ipa_keyboard_normalize_review_field($field);
    if ($recording_id <= 0 || $field_key === '') {
        return false;
    }

    $fields = ll_tools_ipa_keyboard_get_recording_review_fields($recording_id);
    return !empty($fields[$field_key]);
}
