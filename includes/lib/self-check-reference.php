<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/recording-metadata.php';

/** Timed recall is intended for vocabulary, including short compounds and expressions. */
function ll_tools_self_check_reference_is_short(string $transcription): bool {
    $tokens = preg_split('/[\s\p{Z}]+/u', $transcription, -1, PREG_SPLIT_NO_EMPTY);
    if ($tokens === false) { return false; }
    $count = count(array_filter($tokens, static fn(string $token): bool => preg_match('/[\p{L}\p{N}]/u', $token) === 1));
    return $count >= 1 && $count <= 3;
}

/**
 * Read current, reviewed short Self Check references for already scoped words.
 *
 * The bounded query reads recording metadata only. A populated field with no
 * pending flag is reviewed, since the review workflow removes flags on approval.
 *
 * @return array<int,array{url:string,text:string,recording_ipa:string}>
 */
function ll_tools_get_self_check_reference_map(array $word_ids, ?bool &$complete = null): array {
    global $wpdb;
    $complete = true;
    $references = [];
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static fn(int $id): bool => $id > 0)));

    foreach (array_chunk($word_ids, 200) as $batch) {
        $placeholders = implode(',', array_fill(0, count($batch), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT clip.post_parent AS word_id, clip.ID AS recording_id, m.meta_key, m.meta_value
             FROM {$wpdb->posts} clip
             INNER JOIN {$wpdb->posts} word ON word.ID = clip.post_parent
             INNER JOIN {$wpdb->postmeta} m ON m.post_id = clip.ID AND m.meta_key IN (
               'audio_file_path', 'recording_text', 'recording_ipa',
               'll_auto_transcription_review_fields', 'll_auto_transcription_needs_review'
             )
             WHERE clip.post_parent IN ({$placeholders})
               AND word.post_type = 'words' AND word.post_status = 'publish' AND word.post_password = ''
               AND clip.post_type = 'word_audio' AND clip.post_status = 'publish' AND clip.post_password = ''
               AND EXISTS (
                   SELECT 1 FROM {$wpdb->postmeta} path
                   WHERE path.post_id = clip.ID AND path.meta_key = 'audio_file_path'
                     AND path.meta_value REGEXP '[^[:space:]]'
               )
               AND EXISTS (
                   SELECT 1 FROM {$wpdb->postmeta} transcription
                   WHERE transcription.post_id = clip.ID
                     AND transcription.meta_key IN ('recording_text', 'recording_ipa')
                     AND transcription.meta_value REGEXP '[^[:space:]]'
               )
               AND (
                   EXISTS (
                       SELECT 1 FROM {$wpdb->term_relationships} relation
                       INNER JOIN {$wpdb->term_taxonomy} type ON type.term_taxonomy_id = relation.term_taxonomy_id
                       INNER JOIN {$wpdb->terms} term ON term.term_id = type.term_id
                       WHERE relation.object_id = clip.ID AND type.taxonomy = 'recording_type'
                         AND term.slug = 'isolation'
                   )
                   OR (
                       NOT EXISTS (
                           SELECT 1 FROM {$wpdb->term_relationships} relation
                           INNER JOIN {$wpdb->term_taxonomy} type ON type.term_taxonomy_id = relation.term_taxonomy_id
                           WHERE relation.object_id = clip.ID AND type.taxonomy = 'recording_type'
                       )
                       AND EXISTS (
                           SELECT 1 FROM {$wpdb->postmeta} legacy
                           WHERE legacy.post_id = clip.ID AND legacy.meta_key = 'recording_type'
                             AND LOWER(TRIM(legacy.meta_value)) = 'isolation'
                       )
                   )
               )
             ORDER BY clip.post_parent, clip.post_date DESC, clip.ID DESC, m.meta_id",
            $batch
        ), ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($rows)) {
            $complete = false;
            return [];
        }

        $recordings = [];
        foreach ($rows as $row) {
            $word_id = (int) $row['word_id'];
            $recording_id = (int) $row['recording_id'];
            $field = (string) $row['meta_key'];
            if (!isset($recordings[$word_id][$recording_id][$field])) {
                $recordings[$word_id][$recording_id][$field] = (string) $row['meta_value'];
            }
        }
        foreach ($recordings as $word_id => $clips) {
            $best_rank = 0;
            foreach ($clips as $metadata) {
                $pending = ll_tools_recording_review_fields_from_meta(
                    maybe_unserialize($metadata['ll_auto_transcription_review_fields'] ?? ''),
                    $metadata['ll_auto_transcription_needs_review'] ?? ''
                );
                $text = $pending['recording_text'] ? '' : trim($metadata['recording_text'] ?? '');
                $ipa = $pending['recording_ipa'] ? '' : trim($metadata['recording_ipa'] ?? '');
                // Keep pronunciation scoring available when one of the reviewed clips supports it.
                $rank = ($ipa !== '' ? 2 : 0) + ($text !== '' ? 1 : 0);
                if ($rank <= $best_rank) {
                    continue;
                }
                if (($text !== '' && !ll_tools_self_check_reference_is_short($text))
                    || ($ipa !== '' && !ll_tools_self_check_reference_is_short($ipa))) {
                    continue;
                }
                $url = esc_url_raw(ll_tools_resolve_audio_file_url($metadata['audio_file_path'] ?? ''), ['http', 'https']);
                if ($url === '') {
                    continue;
                }
                $references[$word_id] = [
                    'url' => $url,
                    'text' => $text !== '' ? ll_tools_trim_isolation_transcript($text) : '',
                    'recording_ipa' => $ipa,
                ];
                $best_rank = $rank;
                if ($best_rank === 3) {
                    break;
                }
            }
        }
    }
    return $references;
}

/** @return int[] */
function ll_tools_get_self_check_reference_word_ids(array $word_ids, ?bool &$complete = null): array {
    return array_keys(ll_tools_get_self_check_reference_map($word_ids, $complete));
}

/** Attach reference audio and spelling late, so cached quiz rows cannot retain review eligibility. */
function ll_tools_add_self_check_references(array $rows): array {
    $references = ll_tools_child_profile_allows_advanced_quizzes()
        ? ll_tools_get_self_check_reference_map(array_column($rows, 'id'))
        : [];
    foreach ($rows as $index => $row) {
        if (!is_array($row)) {
            continue;
        }
        unset($rows[$index]['self_check_reference']);
        $reference = $references[(int) ($row['id'] ?? 0)] ?? null;
        if ($reference) {
            $rows[$index]['self_check_reference'] = [
                'url' => $reference['url'],
                'text' => $reference['text'] !== '' ? $reference['text'] : (string) ($row['title'] ?? ''),
            ];
        }
    }
    return $rows;
}
