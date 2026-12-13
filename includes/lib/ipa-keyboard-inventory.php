<?php
/** Bounded keyboard inventory shared by the transcription manager and frontend editors. */
if (!defined('WPINC')) { die; }

function ll_tools_ipa_keyboard_aggregate_schema_version(): int {
    return 1;
}

function ll_tools_ipa_keyboard_symbol_summary_meta_key(): string {
    return 'll_tools_ipa_symbol_summary';
}

function ll_tools_ipa_keyboard_get_transcription_mode_for_wordset(int $wordset_id): string {
    static $runtime_cache = [];

    $cache_key = (int) $wordset_id;
    if (isset($runtime_cache[$cache_key])) {
        return $runtime_cache[$cache_key];
    }

    $mode = function_exists('ll_tools_get_wordset_recording_transcription_mode')
        ? sanitize_key((string) ll_tools_get_wordset_recording_transcription_mode($wordset_id > 0 ? [$wordset_id] : [], true))
        : 'ipa';
    $runtime_cache[$cache_key] = in_array($mode, ['disabled', 'ipa', 'transliteration', 'transcription'], true) ? $mode : 'ipa';
    return $runtime_cache[$cache_key];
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

function ll_tools_ipa_keyboard_get_cached_keyboard_inventory(
    int $wordset_id,
    string $transcription_mode = '',
    array $candidate_recordings = []
): array {
    $mode = in_array($transcription_mode, ['ipa', 'transliteration', 'transcription'], true)
        ? $transcription_mode
        : ll_tools_ipa_keyboard_get_transcription_mode_for_wordset($wordset_id);
    $illegal_symbols = function_exists('ll_tools_get_wordset_secondary_text_illegal_symbols')
        ? ll_tools_get_wordset_secondary_text_illegal_symbols($wordset_id, $mode)
        : [];
    // Search and save responses deliberately pass only a bounded recording
    // window here. Keep the keyboard complete by starting from the compact,
    // materialized wordset inventory and its last-known recording counts, then
    // merge any symbols that are new in the current window. Reading these term
    // meta values is bounded by the IPA symbol inventory, not by wordset size.
    $cached_symbols = function_exists('ll_tools_word_grid_get_wordset_ipa_special_chars')
        ? ll_tools_word_grid_get_wordset_ipa_special_chars($wordset_id)
        : array_values((array) get_term_meta($wordset_id, 'll_wordset_ipa_special_chars', true));
    $summary_raw = get_term_meta($wordset_id, ll_tools_ipa_keyboard_symbol_summary_meta_key(), true);
    $summary = is_array($summary_raw) ? $summary_raw : [];
    $summary_counts = (int) ($summary['version'] ?? 0) === ll_tools_ipa_keyboard_aggregate_schema_version()
        && is_array($summary['recording_counts'] ?? null)
        ? (array) $summary['recording_counts']
        : [];

    $recording_counts = [];
    foreach ($summary_counts as $symbol => $count) {
        $normalized = ll_tools_ipa_keyboard_normalize_ipa_token((string) $symbol, $mode);
        if ($normalized === '') {
            continue;
        }
        if (function_exists('ll_tools_secondary_text_token_has_illegal_symbol')
            && ll_tools_secondary_text_token_has_illegal_symbol($normalized, $illegal_symbols) !== '') {
            continue;
        }
        $recording_counts[$normalized] = max(0, (int) $count);
    }

    $candidate_recording_counts = [];
    foreach ($candidate_recordings as $recording) {
        if (!is_array($recording) || !empty($recording['review_fields']['recording_ipa'])) {
            continue;
        }
        $tokens = function_exists('ll_tools_word_grid_tokenize_ipa')
            ? ll_tools_word_grid_tokenize_ipa((string) ($recording['recording_ipa'] ?? ''), $mode)
            : preg_split('//u', (string) ($recording['recording_ipa'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $seen = [];
        foreach ((array) $tokens as $token) {
            $token = ll_tools_ipa_keyboard_normalize_ipa_token((string) $token, $mode);
            if ($token === '' || isset($seen[$token])) {
                continue;
            }
            if (function_exists('ll_tools_word_grid_is_special_ipa_token')
                && !ll_tools_word_grid_is_special_ipa_token($token, $mode)) {
                continue;
            }
            if (function_exists('ll_tools_secondary_text_token_has_illegal_symbol')
                && ll_tools_secondary_text_token_has_illegal_symbol($token, $illegal_symbols) !== '') {
                continue;
            }
            $seen[$token] = true;
            $candidate_recording_counts[$token] = (int) ($candidate_recording_counts[$token] ?? 0) + 1;
        }
    }
    foreach ($candidate_recording_counts as $symbol => $count) {
        $recording_counts[$symbol] = max((int) ($recording_counts[$symbol] ?? 0), (int) $count);
    }

    $symbols = [];
    foreach (array_merge((array) $cached_symbols, array_keys($recording_counts)) as $symbol) {
        $normalized = ll_tools_ipa_keyboard_normalize_ipa_token((string) $symbol, $mode);
        if ($normalized === '' || in_array($normalized, $symbols, true)) {
            continue;
        }
        if (function_exists('ll_tools_secondary_text_token_has_illegal_symbol')
            && ll_tools_secondary_text_token_has_illegal_symbol($normalized, $illegal_symbols) !== '') {
            continue;
        }
        $symbols[] = $normalized;
    }
    if (function_exists('ll_tools_sort_secondary_text_symbols')) {
        $symbols = ll_tools_sort_secondary_text_symbols($symbols, $mode);
    }

    return [
        'symbols' => array_values((array) $symbols),
        'recording_counts' => $recording_counts,
        'illegal_symbols' => array_values((array) $illegal_symbols),
        'mode' => $mode,
    ];
}
