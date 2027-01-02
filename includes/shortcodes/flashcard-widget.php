<?php
/**
 * [flashcard_widget] shortcode
 *
 * Thin controller + helpers + AJAX. Markup is in /templates/flashcard-widget-template.php
 */

if (!defined('WPINC')) { die; }
require_once __DIR__ . '/../lib/complete-source-reads.php';

/** ---------------------------
 *  Helpers (small + focused)
 *  ---------------------------
 */

/** Apply the same personal progress and public media fields to AJAX and inline quiz rows. */
function ll_tools_flashcards_prepare_client_rows(array $rows, array $wordset_ids, WP_Term $term, array $config): array {
    $rows = ll_tools_child_profile_filter_quiz_rows($rows);
    if (is_user_logged_in() && function_exists('ll_tools_attach_user_practice_progress_to_words')) {
        $rows = ll_tools_attach_user_practice_progress_to_words($rows, get_current_user_id(), [
            'wordset_id' => count($wordset_ids) === 1 ? (int) $wordset_ids[0] : 0,
            'category_id' => (int) $term->term_id,
            'category_name' => (string) $term->name,
            'quiz_config' => $config,
        ]);
    }
    return ll_tools_flashcards_redact_public_speaker_ids($rows);
}

/** Playable recordings for the target post aliased as w in a prepared query. */
function ll_tools_flashcards_playable_target_sql(): string {
    global $wpdb;
    return "((w.post_type = 'words' AND EXISTS (SELECT 1 FROM {$wpdb->posts} a
      INNER JOIN {$wpdb->postmeta} am ON am.post_id = a.ID AND am.meta_key = 'audio_file_path'
      WHERE a.post_parent = w.ID AND a.post_type = 'word_audio' AND a.post_status = 'publish'
        AND a.post_password = '' AND am.meta_value REGEXP '[^[:space:]]'))
    OR (w.post_type = 'll_prompt_card' AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} pcm
      WHERE pcm.post_id = w.ID AND (
        (pcm.meta_key = '_ll_prompt_card_prompt_audio_url' AND pcm.meta_value REGEXP '[^[:space:]]')
        OR (pcm.meta_key = '_ll_prompt_card_prompt_audio_attachment_id' AND EXISTS (SELECT 1
          FROM {$wpdb->posts} attachment INNER JOIN {$wpdb->postmeta} af ON af.post_id = attachment.ID
          WHERE attachment.ID = CAST(pcm.meta_value AS UNSIGNED) AND attachment.post_type = 'attachment'
            AND attachment.post_mime_type LIKE 'audio/%%' AND attachment.post_status <> 'trash'
            AND af.meta_key = '_wp_attached_file' AND af.meta_value REGEXP '[^[:space:]]'))))))";
}

/**
 * A bounded existence check for actual published recordings in this exact scope.
 * No word/audio objects are hydrated, and failures never become cached absence.
 */
function ll_tools_category_has_playable_audio(int $category_id, array $wordset_ids = [], ?bool &$complete = null): bool {
    global $wpdb;
    $complete = true;
    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', $wordset_ids), static function (int $id): bool { return $id > 0; })));
    if ($wordset_ids && function_exists('ll_tools_filter_viewable_wordset_ids')) {
        $wordset_ids = ll_tools_filter_viewable_wordset_ids($wordset_ids, get_current_user_id(), $complete);
        if (!$complete || !$wordset_ids) {
            return false;
        }
    }
    $wpdb->last_error = '';
    // The caller owns the effective category identity. A read must never create
    // an isolated category copy or change membership merely to render Listen.
    $category = get_term($category_id, 'word-category');
    if ($wpdb->last_error !== '') {
        $complete = false;
        return false;
    }
    if (!($category instanceof WP_Term) || $category->taxonomy !== 'word-category') {
        return false;
    }
    if (function_exists('ll_tools_user_can_view_category') && !ll_tools_user_can_view_category($category, 0, $complete)) {
        return false;
    }
    if (!$complete) {
        return false;
    }
    $params = [(int) $category->term_id];
    $wordset_where = '';
    if ($wordset_ids) {
        $placeholders = implode(',', array_fill(0, count($wordset_ids), '%d'));
        $wordset_where = " AND EXISTS (SELECT 1 FROM {$wpdb->term_relationships} wr
            INNER JOIN {$wpdb->term_taxonomy} wt ON wt.term_taxonomy_id = wr.term_taxonomy_id
            WHERE wr.object_id = w.ID AND wt.taxonomy = 'wordset' AND wt.term_id IN ({$placeholders}))";
        $params = array_merge($params, $wordset_ids);
    } else {
        // Without an authorized scope, only legacy unassigned content is safe.
        $wordset_where = " AND NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} wr
            INNER JOIN {$wpdb->term_taxonomy} wt ON wt.term_taxonomy_id = wr.term_taxonomy_id
            WHERE wr.object_id = w.ID AND wt.taxonomy = 'wordset')";
    }
    $sql = $wpdb->prepare("SELECT 1 FROM {$wpdb->term_relationships} cr
        INNER JOIN {$wpdb->term_taxonomy} ct ON ct.term_taxonomy_id = cr.term_taxonomy_id
        INNER JOIN {$wpdb->posts} w ON w.ID = cr.object_id
        WHERE ct.taxonomy = 'word-category' AND ct.term_id = %d
          AND w.post_status = 'publish' AND w.post_password = ''
          {$wordset_where}
          AND " . ll_tools_flashcards_playable_target_sql() . "
        LIMIT 1", $params);
    $wpdb->last_error = '';
    $found = $wpdb->get_var($sql);
    $complete = $wpdb->last_error === '';
    return $complete && $found !== null;
}

/** Normalize and decide if translations should be used */
function ll_flashcards_should_use_translations(array $wordset_ids = []): bool {
    if (function_exists('ll_tools_should_use_category_translations')) {
        return ll_tools_should_use_category_translations($wordset_ids, (string) get_locale());
    }

    $enable_translation = (int) get_option('ll_enable_category_translation', 0);
    $target_language    = strtolower((string) get_option('ll_translation_language', 'en'));
    $site_language      = strtolower(get_locale());
    return $enable_translation && strpos($site_language, $target_language) === 0;
}

function ll_tools_log_missing_flashcard_category_once(string $category_ref): void {
    $category_ref = trim($category_ref);
    if ($category_ref === '') {
        return;
    }

    static $request_seen = [];
    $request_key = strtolower($category_ref);
    if (isset($request_seen[$request_key])) {
        return;
    }
    $request_seen[$request_key] = true;

    $cache_key = 'll_tools_missing_flashcard_category_' . md5($request_key);
    if (function_exists('get_transient') && get_transient($cache_key)) {
        return;
    }

    if (function_exists('set_transient')) {
        set_transient($cache_key, 1, 15 * MINUTE_IN_SECONDS);
    }

    error_log("LL Tools: Category '{$category_ref}' not found.");
}

/**
 * Resolve the effective wordset term IDs for the widget.
 * - If an explicit spec is provided, use only that (no silent fallback).
 * - If no spec is provided, fall back to the active/default wordset when available.
 *
 * @param string $wordset_spec Wordset slug|name|id
 * @param bool   $fallback_to_active When true, fall back to the active/default wordset if no spec is provided.
 * @param bool|null $complete Whether wordset resolution and visibility reads completed.
 * @param int[]|null $requested_ids IDs resolved before viewer filtering.
 * @return int[] Term IDs (unique, >0)
 */
function ll_flashcards_resolve_wordset_ids(
    string $wordset_spec = '',
    bool $fallback_to_active = true,
    ?bool &$complete = null,
    ?array &$requested_ids = null
): array {
    $complete = true;
    $requested_ids = [];
    $wordset_spec = trim($wordset_spec);
    $ids = [];

    if ($fallback_to_active && $wordset_spec === '' && function_exists('ll_tools_get_active_wordset_id')) {
        $active = ll_tools_get_active_wordset_id(0, $complete);
        if (!$complete) {
            return [];
        }
        if ($active > 0) {
            $ids = [$active];
        }
    }

    if ($wordset_spec === '' && empty($ids)) {
        return [];
    }

    $result = ll_tools_with_complete_source_reads(
        static function () use ($wordset_spec, $ids, &$requested_ids) {
            $source_complete = true;
            if ($wordset_spec !== '' && function_exists('ll_raw_resolve_wordset_term_ids')) {
                $ids = ll_raw_resolve_wordset_term_ids($wordset_spec, $source_complete);
            }
            if (!$source_complete) {
                return new WP_Error('source_incomplete');
            }
            $requested_ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
            if (!function_exists('ll_tools_filter_viewable_wordset_ids')) {
                return $requested_ids;
            }
            $visible_ids = ll_tools_filter_viewable_wordset_ids($requested_ids, (int) get_current_user_id(), $source_complete);
            return $source_complete ? $visible_ids : new WP_Error('source_incomplete');
        },
        static fn() => new WP_Error('source_incomplete')
    );
    $complete = !is_wp_error($result);
    return $complete ? $result : [];
}

/**
 * Cache the expensive processed category metadata used by the flashcard picker.
 *
 * This avoids re-running ll_process_categories() (and many ll_get_words_by_category()
 * calls) on every page request.
 *
 * @param array $terms Array of WP_Term objects.
 * @return array
 */
function ll_flashcards_get_processed_categories_cached(
    array $terms,
    bool $use_translations,
    int $min_word_count,
    array $wordset_ids = [],
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = true;
    $wordset_ids = array_values(array_filter(array_map('intval', (array) $wordset_ids), static function ($id): bool {
        return $id > 0;
    }));

    $term_ids = [];
    foreach ($terms as $term) {
        if (!($term instanceof WP_Term)) {
            continue;
        }
        $term_id = (int) $term->term_id;
        if ($term_id > 0) {
            $term_ids[] = $term_id;
        }
    }

    $structure_epoch = function_exists('ll_tools_get_category_dependency_epoch')
        ? (int) ll_tools_get_category_dependency_epoch()
        : 1;
    if ($structure_epoch < 1) {
        $structure_epoch = 1;
    }
    $wordset_epoch = function_exists('ll_tools_get_wordset_cache_epoch')
        ? max(1, (int) ll_tools_get_wordset_cache_epoch())
        : 1;

    $wpdb->last_error = '';
    $category_versions = function_exists('ll_tools_get_category_cache_versions')
        ? ll_tools_get_category_cache_versions($term_ids)
        : array_fill_keys($term_ids, 1);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $wpdb->last_error = '';
    $aspect_versions = function_exists('ll_tools_get_category_aspect_cache_versions')
        ? ll_tools_get_category_aspect_cache_versions($term_ids)
        : array_fill_keys($term_ids, 1);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return [];
    }
    $content_epoch = function_exists('ll_tools_get_quiz_content_cache_epoch')
        // An empty caller scope is genuinely site-wide; category-owner
        // metadata alone cannot prove every legacy/direct wordset consumer.
        ? ll_tools_get_category_versioned_content_epoch($wordset_ids, $term_ids)
        : 'qce0:' . $structure_epoch;

    $cache_key = 'll_fc_proc_cats_' . md5(wp_json_encode([
        'term_ids' => $term_ids,
        'category_versions' => $category_versions,
        'aspect_versions' => $aspect_versions,
        'use_translations' => $use_translations ? 1 : 0,
        'min_word_count' => $min_word_count,
        'wordset_ids' => $wordset_ids,
        'structure_epoch' => $structure_epoch,
        'wordset_epoch' => $wordset_epoch,
        'content_epoch' => $content_epoch,
        'viewer' => (int) get_current_user_id(),
        'capabilities' => wp_get_current_user()->allcaps,
        'locale' => get_locale(),
        'schema' => 10,
    ]));
    $cache_group = 'll_tools_flashcards';
    // Versioned, bounded pieces are reusable when a different category changes.
    $default_ttl = count($term_ids) <= 16 && count($wordset_ids) === 1 ? MONTH_IN_SECONDS : DAY_IN_SECONDS;
    $cache_ttl = (int) apply_filters('ll_tools_flashcard_categories_cache_ttl', $default_ttl);
    if ($cache_ttl < 1) {
        $cache_ttl = 10 * MINUTE_IN_SECONDS;
    }

    static $request_cache = [];
    if (isset($request_cache[$cache_key])) {
        return $request_cache[$cache_key];
    }

    $cached = wp_cache_get($cache_key, $cache_group);
    if ($cached === false) {
        $cached = get_transient($cache_key);
    }
    if (is_array($cached)) {
        $request_cache[$cache_key] = $cached;
        return $cached;
    }

    $processing_complete = true;
    if (count($term_ids) > 16 && count($wordset_ids) === 1) {
        // Stable ID ranges survive additions and sorting. Preserve the caller's display order.
        $batches = [];
        foreach ($terms as $term) {
            if ($term instanceof WP_Term) {
                $batches[intdiv((int) $term->term_id, 16)][$term->term_id] = $term;
            }
        }
        $by_id = [];
        foreach ($batches as $batch) {
            ksort($batch, SORT_NUMERIC);
            $rows = ll_flashcards_get_processed_categories_cached($batch, $use_translations, $min_word_count, $wordset_ids, $batch_complete);
            $processing_complete = $processing_complete && $batch_complete;
            foreach ($rows as $row) {
                $by_id[$row['id']] = $row;
            }
        }
        $processed = [];
        foreach ($term_ids as $id) {
            if (isset($by_id[$id])) {
                $processed[] = $by_id[$id];
            }
        }
    } else {
        $processed = ll_process_categories($terms, $use_translations, $min_word_count, $wordset_ids, $processing_complete);
    }
    $processed = is_array($processed) ? $processed : [];

    if (!$processing_complete) {
        $complete = false;
        return $processed;
    }
    $request_cache[$cache_key] = $processed;
    wp_cache_set($cache_key, $processed, $cache_group, $cache_ttl);
    if ((bool) apply_filters(
        'll_tools_flashcard_categories_persist_transient',
        true,
        $cache_key,
        $term_ids,
        $wordset_ids
    )) {
        set_transient($cache_key, $processed, $cache_ttl);
    }

    return $processed;
}

/**
 * Build the categories list used by the widget.
 * Returns [array $categories, bool $categoriesPreselected, array $catalogPage]
 */
function ll_flashcards_catalog_page_size(): int {
    $page_size = (int) apply_filters('ll_tools_flashcard_catalog_page_size', 24);
    return max(6, min(48, $page_size));
}

function ll_flashcards_build_categories(
    ?string $raw,
    bool $use_translations,
    array $wordset_ids = [],
    int $offset = 0,
    bool $bounded_catalog = false,
    ?bool &$complete = null
): array {
    $complete = true;
    $min_word_count = (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ);
    $offset = max(0, min(10000, $offset));
    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', $wordset_ids), static function (int $id): bool {
        return $id > 0;
    })));
    $wanted = array_map('trim', explode(',', (string) $raw));
    $wanted = array_values(array_filter($wanted, static function ($value): bool {
        return $value !== '';
    }));

    $allowed_term_ids = null;
    if (!empty($wordset_ids) && function_exists('ll_collect_wc_ids_for_wordset_term_ids')) {
        $allowed_terms_complete = true;
        $allowed_term_ids = ll_collect_wc_ids_for_wordset_term_ids($wordset_ids, $allowed_terms_complete);
        $complete = $complete && $allowed_terms_complete;
        $allowed_term_ids = array_map('intval', (array) $allowed_term_ids);
        $allowed_term_ids = array_values(array_unique(array_filter($allowed_term_ids, function ($id) { return $id > 0; })));
    }

    $fetch_terms = static function (array $args = []) use ($allowed_term_ids, &$complete): array {
        $query_args = array_merge([
            'taxonomy'   => 'word-category',
            'hide_empty' => false,
        ], $args);

        if (is_array($allowed_term_ids)) {
            if (empty($allowed_term_ids)) {
                return [];
            }

            $requested_include = isset($query_args['include'])
                ? array_values(array_filter(array_map('intval', (array) $query_args['include']), static function (int $id): bool {
                    return $id > 0;
                }))
                : [];
            $query_args['include'] = empty($requested_include)
                ? $allowed_term_ids
                : array_values(array_intersect($requested_include, $allowed_term_ids));
            if (empty($query_args['include'])) {
                return [];
            }
        }

        $terms = get_terms($query_args);
        if (is_wp_error($terms)) {
            $complete = false;
            return [];
        }
        return array_values((array) $terms);
    };

    if (!empty($wanted)) {
        $candidate_terms = [];
        $candidate_term_ids = [];
        $resolved_ids_by_wanted = [];
        $add_candidate_terms = static function (array $terms) use (&$candidate_terms, &$candidate_term_ids): void {
            foreach ($terms as $term) {
                if (!($term instanceof WP_Term) || is_wp_error($term)) {
                    continue;
                }
                $term_id = (int) $term->term_id;
                if ($term_id <= 0 || isset($candidate_term_ids[$term_id])) {
                    continue;
                }
                $candidate_terms[] = $term;
                $candidate_term_ids[$term_id] = true;
            }
        };

        if (
            count($wordset_ids) === 1
            && function_exists('ll_tools_resolve_word_category_term')
            && function_exists('ll_tools_get_effective_category_id_for_wordset')
        ) {
            $wordset_id = (int) $wordset_ids[0];
            foreach ($wanted as $w) {
                $base_term = ll_tools_resolve_word_category_term($w);
                if (!($base_term instanceof WP_Term) || is_wp_error($base_term)) {
                    continue;
                }

                $effective_id = (int) ll_tools_get_effective_category_id_for_wordset((int) $base_term->term_id, $wordset_id, false);
                if ($effective_id <= 0) {
                    $effective_id = (int) $base_term->term_id;
                }
                if (is_array($allowed_term_ids) && !in_array($effective_id, $allowed_term_ids, true)) {
                    continue;
                }

                $term = get_term($effective_id, 'word-category');
                if (is_wp_error($term)) {
                    $complete = false;
                    continue;
                }
                if ($term instanceof WP_Term && !is_wp_error($term)) {
                    $resolved_ids_by_wanted[strtolower($w)] = (int) $term->term_id;
                    $add_candidate_terms([$term]);
                }
            }
        }

        $wanted_ids = [];
        $wanted_slugs = [];
        $wanted_names = [];
        foreach ($wanted as $w) {
            if (preg_match('/^\d+$/', $w) === 1) {
                $wanted_ids[] = (int) $w;
            }

            $slug = sanitize_title($w);
            if ($slug !== '') {
                $wanted_slugs[] = $slug;
            }

            $wanted_names[] = $w;
            $decoded = html_entity_decode($w, ENT_QUOTES, 'UTF-8');
            if ($decoded !== $w) {
                $wanted_names[] = $decoded;
            }
        }
        $wanted_ids = array_values(array_unique(array_filter($wanted_ids, static function (int $id): bool {
            return $id > 0;
        })));
        $wanted_slugs = array_values(array_unique(array_filter($wanted_slugs, static function (string $slug): bool {
            return $slug !== '';
        })));
        $wanted_names = array_values(array_unique(array_filter($wanted_names, static function (string $name): bool {
            return $name !== '';
        })));

        if (!empty($wanted_ids)) {
            $add_candidate_terms($fetch_terms(['include' => $wanted_ids]));
        }
        if (!empty($wanted_slugs)) {
            $add_candidate_terms($fetch_terms(['slug' => $wanted_slugs]));
        }
        if (!empty($wanted_names)) {
            $add_candidate_terms($fetch_terms(['name' => $wanted_names]));
        }

        if (function_exists('ll_tools_filter_category_terms_for_user')) {
            $candidate_terms = ll_tools_filter_category_terms_for_user((array) $candidate_terms);
        }

        $terms_by_id = [];
        $terms_by_slug = [];
        $terms_by_name = [];
        foreach ($candidate_terms as $term) {
            if (!($term instanceof WP_Term)) {
                continue;
            }
            $term_id = (int) $term->term_id;
            if ($term_id > 0 && !isset($terms_by_id[(string) $term_id])) {
                $terms_by_id[(string) $term_id] = $term;
            }

            $slug_key = strtolower((string) $term->slug);
            if ($slug_key !== '' && !isset($terms_by_slug[$slug_key])) {
                $terms_by_slug[$slug_key] = $term;
            }

            $name_raw_key = strtolower((string) $term->name);
            if ($name_raw_key !== '' && !isset($terms_by_name[$name_raw_key])) {
                $terms_by_name[$name_raw_key] = $term;
            }

            $name_decoded_key = strtolower(html_entity_decode((string) $term->name, ENT_QUOTES, 'UTF-8'));
            if ($name_decoded_key !== '' && !isset($terms_by_name[$name_decoded_key])) {
                $terms_by_name[$name_decoded_key] = $term;
            }
        }

        $requested_terms = [];
        $requested_term_ids = [];
        foreach ($wanted as $w) {
            $w_lc = strtolower($w);
            $matched = null;
            $resolved_id = $resolved_ids_by_wanted[$w_lc] ?? 0;
            if ($resolved_id > 0 && isset($terms_by_id[(string) $resolved_id])) {
                $matched = $terms_by_id[(string) $resolved_id];
            } elseif (isset($terms_by_id[$w])) {
                $matched = $terms_by_id[$w];
            } elseif (isset($terms_by_slug[$w_lc])) {
                $matched = $terms_by_slug[$w_lc];
            } elseif (isset($terms_by_name[$w_lc])) {
                $matched = $terms_by_name[$w_lc];
            }

            if ($matched instanceof WP_Term) {
                $tid = (int) $matched->term_id;
                if ($tid > 0 && !isset($requested_term_ids[$tid])) {
                    $requested_terms[] = $matched;
                    $requested_term_ids[$tid] = true;
                }
            }
        }

        $processing_complete = true;
        $all_processed = ll_flashcards_get_processed_categories_cached(
            $requested_terms,
            $use_translations,
            $min_word_count,
            $wordset_ids,
            $processing_complete
        );
        $complete = $complete && $processing_complete;

        $processed_by_id = [];
        $processed_by_slug = [];
        $processed_by_name = [];
        foreach ($all_processed as $cat) {
            if (!is_array($cat)) {
                continue;
            }
            if (isset($cat['id'])) {
                $processed_by_id[(string) $cat['id']] = $cat;
            }
            if (!empty($cat['slug'])) {
                $processed_by_slug[strtolower((string) $cat['slug'])] = $cat;
            }
            if (!empty($cat['name'])) {
                $processed_by_name[strtolower((string) $cat['name'])] = $cat;
            }
        }

        $out = [];
        foreach ($wanted as $w) {
            $w_lc = strtolower($w);
            $cat = null;
            $resolved_id = $resolved_ids_by_wanted[$w_lc] ?? 0;

            if ($resolved_id > 0 && isset($processed_by_id[(string) $resolved_id])) {
                $cat = $processed_by_id[(string) $resolved_id];
            } elseif (isset($processed_by_id[$w])) {
                $cat = $processed_by_id[$w];
            } elseif (isset($processed_by_slug[$w_lc])) {
                $cat = $processed_by_slug[$w_lc];
            } elseif (isset($processed_by_name[$w_lc])) {
                $cat = $processed_by_name[$w_lc];
            }

            if (is_array($cat)) {
                $out[] = $cat;
            } else {
                ll_tools_log_missing_flashcard_category_once((string) $w);
            }
        }
        return [$out, true, [
            'has_more' => false,
            'next_offset' => 0,
            'page_size' => 0,
        ]];
    }

    if (!$bounded_catalog) {
        $all_terms = $fetch_terms();
        if (function_exists('ll_tools_filter_category_terms_for_user')) {
            $all_terms = ll_tools_filter_category_terms_for_user((array) $all_terms);
        }

        $processing_complete = true;
        $all_processed = ll_flashcards_get_processed_categories_cached(
            $all_terms,
            $use_translations,
            $min_word_count,
            $wordset_ids,
            $processing_complete
        );
        $complete = $complete && $processing_complete;
        return [$all_processed, false, [
            'has_more' => false,
            'next_offset' => 0,
            'page_size' => 0,
        ]];
    }

    $page_size = ll_flashcards_catalog_page_size();
    $all_terms = $fetch_terms([
        'number' => $page_size + 1,
        'offset' => $offset,
        'orderby' => 'name',
        'order' => 'ASC',
    ]);
    $has_more = count($all_terms) > $page_size;
    if ($has_more) {
        $all_terms = array_slice($all_terms, 0, $page_size);
    }
    $raw_term_count = count($all_terms);
    if (function_exists('ll_tools_filter_category_terms_for_user')) {
        $all_terms = ll_tools_filter_category_terms_for_user((array) $all_terms);
    }

    // No specific categories provided: return one bounded picker page.
    $processing_complete = true;
    $all_processed = ll_flashcards_get_processed_categories_cached(
        $all_terms,
        $use_translations,
        $min_word_count,
        $wordset_ids,
        $processing_complete
    );
    $complete = $complete && $processing_complete;
    return [$all_processed, false, [
        'has_more' => $has_more,
        'next_offset' => $offset + $raw_term_count,
        'page_size' => $page_size,
    ]];
}

/**
 * Pick an initial category and fetch its words (so first render isn’t empty).
 * Returns [$selected_category_data, $firstCategoryName, $words_data]
 */
function ll_flashcards_pick_initial_batch(array $categories, array $wordset_ids = [], bool $wordset_explicit = false): array {
    $words_data = [];
    $firstCategoryName = '';
    $selected_category_data = null;

    $wordset_ids = array_map('intval', $wordset_ids);
    $wordset_ids = array_filter($wordset_ids, function ($id) { return $id > 0; });
    $wordset_ids = array_values(array_unique($wordset_ids));
    if ($wordset_explicit && empty($wordset_ids)) {
        return [$selected_category_data, $firstCategoryName, $words_data];
    }

    // The catalog already filters unusable categories. Select metadata only;
    // the client opens its loading state and reads the durable payload in
    // bounded pages instead of making page rendering proportional to wordset
    // size.
    $categories_by_key = [];
    foreach ($categories as $cat) {
        if (!is_array($cat)) {
            continue;
        }
        $category_key = !empty($cat['slug'])
            ? (string) $cat['slug']
            : (!empty($cat['name']) ? (string) $cat['name'] : '');
        if ($category_key === '') {
            continue;
        }
        $categories_by_key[$category_key] = $cat;
    }
    $tries = array_keys($categories_by_key);
    if (!empty($tries)) {
        shuffle($tries);
    }

    if (!empty($tries)) {
        $category_key = (string) $tries[0];
        $selected_category_data = $categories_by_key[$category_key] ?? null;
        $firstCategoryName = is_array($selected_category_data) && !empty($selected_category_data['name'])
            ? (string) $selected_category_data['name']
            : $category_key;
    }

    return [$selected_category_data, $firstCategoryName, $words_data];
}

/** Compute the category label shown above the play button (non-embed only) */
function ll_flashcards_category_label(?array $selected_category_data, string $firstCategoryName, bool $embed, array $wordset_ids = []): string {
    if ($embed) return '';
    if (!empty($selected_category_data['id'])) {
        return (string) ll_tools_get_category_display_name($selected_category_data['id'], [
            'wordset_ids' => $wordset_ids,
        ]);
    }
    if ($firstCategoryName !== '') {
        return (string) ll_tools_get_category_display_name($firstCategoryName, [
            'wordset_ids' => $wordset_ids,
        ]);
    }
    return '';
}

/** Prepare translatable UI messages for JavaScript */
function ll_flashcards_get_messages(): array {
    static $messages = null;
    if (is_array($messages)) {
        return $messages;
    }

    $messages = [
        'learningComplete'        => __('Learning Complete!', 'll-tools-text-domain'),
        'learningCompleteMessage' => __('✓', 'll-tools-text-domain'),
        'learningContinuePrompt'  => __('Great work. Continue?', 'll-tools-text-domain'),
        'learningContinueButton'  => __('Continue Learning', 'll-tools-text-domain'),
        'listeningComplete'       => __('Listening Complete', 'll-tools-text-domain'),
        'listeningToggleAria'     => __('Pause / Play', 'll-tools-text-domain'),
        'listeningBackAria'       => __('Back', 'll-tools-text-domain'),
        'listeningForwardAria'    => __('Forward', 'll-tools-text-domain'),
        'listeningRapidAria'      => __('Rapid listening', 'll-tools-text-domain'),
        'listeningLoopAria'       => __('Loop', 'll-tools-text-domain'),
        'perfect'                 => __('Perfect!', 'll-tools-text-domain'),
        'goodJob'                 => __('Good job!', 'll-tools-text-domain'),
        'keepPracticingTitle'     => __('Keep practicing!', 'll-tools-text-domain'),
        'keepPracticingMessage'   => __("You're on the right track...", 'll-tools-text-domain'),
        'categoriesLabel'         => __('Categories', 'll-tools-text-domain'),
        'selfCheckTitle'          => __('Self check', 'll-tools-text-domain'),
        'selfCheckFlip'           => __('Show answer', 'll-tools-text-domain'),
        'selfCheckHideAnswer'     => __('Hide answer', 'll-tools-text-domain'),
        'selfCheckKnow'           => __('I know it', 'll-tools-text-domain'),
        'selfCheckDontKnow'       => __("I don't know it", 'll-tools-text-domain'),
        'selfCheckThinkKnow'      => __('I think I know it', 'll-tools-text-domain'),
        'selfCheckGotWrong'       => __('I got it wrong', 'll-tools-text-domain'),
        'selfCheckGotClose'       => __('I got close', 'll-tools-text-domain'),
        'selfCheckGotRight'       => __('I got it right', 'll-tools-text-domain'),
        'selfCheckMicPending'     => __('Opening microphone…', 'll-tools-text-domain'),
        'selfCheckListening'      => __('Listening…', 'll-tools-text-domain'),
        'selfCheckRecordingUnavailable' => __('Microphone unavailable', 'll-tools-text-domain'),
        'selfCheckRevealAnswer'   => __('Reveal answer', 'll-tools-text-domain'),
        'selfCheckPlayAttempt'    => __('Play my recording', 'll-tools-text-domain'),
        /* translators: %s: numerical percentage. */
        'selfCheckSpeechSimilarity' => __('%s%% similarity', 'll-tools-text-domain'),
        'selfCheckSpeechScore'    => __('Similarity', 'll-tools-text-domain'),
        'selfCheckSpeechChecking' => __('Checking your word…', 'll-tools-text-domain'),
        'selfCheckPlayAudio'      => __('Play audio', 'll-tools-text-domain'),
        'selfCheckMultipleAnswers'=> __('%d answers', 'll-tools-text-domain'),
        'noContentAvailable'      => __('No content available.', 'll-tools-text-domain'),
        'soundRequiredContinue'   => __('Turn on sound to continue the quiz.', 'll-tools-text-domain'),
        'soundRequiredResume'     => __('Resume audio', 'll-tools-text-domain'),
        'playAudio'               => __('Play audio', 'll-tools-text-domain'),
        'playWordAudio'           => __('Play word audio', 'll-tools-text-domain'),
        'playOptionAudio'         => __('Play option audio', 'll-tools-text-domain'),
        'pauseAudio'              => __('Pause audio', 'll-tools-text-domain'),
        'starWord'                => __('Star word', 'll-tools-text-domain'),
        'starSaveError'           => __('Unable to save right now.', 'll-tools-text-domain'),
        'practiceModeText'        => __('Practice', 'll-tools-text-domain'),
        'learningModeText'        => __('Learn', 'll-tools-text-domain'),
        'selfCheckModeText'       => __('Self check', 'll-tools-text-domain'),
        'listeningModeText'       => __('Listen', 'll-tools-text-domain'),
        'genderModeText'          => __('Gender', 'll-tools-text-domain'),
        'practiceModeShort'       => __('Practice', 'll-tools-text-domain'),
        'learningModeShort'       => __('Learning', 'll-tools-text-domain'),
        'selfCheckModeShort'      => __('Self check', 'll-tools-text-domain'),
        'listeningModeShort'      => __('Listening', 'll-tools-text-domain'),
        'genderModeShort'         => __('Gender', 'll-tools-text-domain'),
        'playAudioType'           => __('Play %s recording', 'll-tools-text-domain'),
        'recordingIsolation'      => __('Isolation', 'll-tools-text-domain'),
        'recordingIntroduction'   => __('Introduction', 'll-tools-text-domain'),
        'recordingsLabel'         => __('Recordings', 'll-tools-text-domain'),
        'genderDontKnow'          => __("I don't know", 'll-tools-text-domain'),
        'genderResultsTitle'      => __('Gender Round Complete', 'll-tools-text-domain'),
        'genderResultsMessage'    => __('Keep training noun gender with the next activity.', 'll-tools-text-domain'),
        'genderNextActivity'      => __('Next', 'll-tools-text-domain'),
        'genderNextChunk'         => __('Next Set', 'll-tools-text-domain'),
        'genderProgressTitle'     => __('Gender progress', 'll-tools-text-domain'),
        'progressLabel'           => __('Progress', 'll-tools-text-domain'),
        /* translators: 1: completed items, 2: total items. */
        'progressCount'           => __('%1$d of %2$d', 'll-tools-text-domain'),
        'genderProgressCurrentSet'=> __('Current set', 'll-tools-text-domain'),
        'genderProgressWords'     => __('%d words', 'll-tools-text-domain'),
        'genderProgressLevel1'    => __('Level 1', 'll-tools-text-domain'),
        'genderProgressLevel2'    => __('Level 2', 'll-tools-text-domain'),
        'genderProgressLevel3'    => __('Level 3', 'll-tools-text-domain'),
        'genderNextRepeat'        => __('Repeat', 'll-tools-text-domain'),
        'genderNextLevel2'        => __('Level 2', 'll-tools-text-domain'),
        'genderNextLevel3'        => __('Level 3', 'll-tools-text-domain'),
        'genderFallbackLevel1'    => __('Level 1', 'll-tools-text-domain'),
        'genderFallbackLevel2'    => __('Level 2', 'll-tools-text-domain'),
        'genderLevelOneDoneTitle' => __('Level 1 Complete', 'll-tools-text-domain'),
        'genderLevelOneDoneMessage' => __('Advance to the next gender level with the same words.', 'll-tools-text-domain'),
        'genderLevelOneRetryTitle' => __('Level 1: Keep Building', 'll-tools-text-domain'),
        'genderLevelOneRetryMessage' => __('Repeat this level to reinforce word-gender memory.', 'll-tools-text-domain'),
        'genderLevelTwoDoneTitle' => __('Level 2 Complete', 'll-tools-text-domain'),
        'genderLevelTwoDoneMessage' => __('You are ready for pure isolation practice.', 'll-tools-text-domain'),
        'genderLevelTwoRetryTitle' => __('Level 2: Keep Practicing', 'll-tools-text-domain'),
        'genderLevelTwoRetryMessage' => __('Repeat this level to reinforce word-gender memory.', 'll-tools-text-domain'),
        'genderLevelTwoFallbackTitle' => __('Level 2: Reset Needed', 'll-tools-text-domain'),
        'genderLevelTwoFallbackMessage' => __('A quick review cycle in Level 1 should help.', 'll-tools-text-domain'),
        'genderLevelThreeKeepTitle' => __('Level 3 Stable', 'll-tools-text-domain'),
        'genderLevelThreeKeepMessage' => __('Keep practicing isolation-only to maintain speed.', 'll-tools-text-domain'),
        'genderLevelThreeFallbackTitle' => __('Level 3: Rebuild Confidence', 'll-tools-text-domain'),
        'genderLevelThreeFallbackMessage' => __('Some words need context support again.', 'll-tools-text-domain'),
        'closeQuizConfirm'        => __('Exit this activity? Completed rounds are saved, but this activity will restart.', 'll-tools-text-domain'),

        // Error messages
        'loadingError'            => __('Something went wrong', 'll-tools-text-domain'),
        'somethingWentWrong'      => __('Something went wrong', 'll-tools-text-domain'),
        'sessionContinuationError'=> __('Something went wrong. Please try again.', 'll-tools-text-domain'),
        'promptAudioError'        => __('Could not play the audio. Check your connection and try again.', 'll-tools-text-domain'),
        'retry'                   => __('Retry', 'll-tools-text-domain'),
        'categoryCatalogLoadMore' => __('Load more', 'll-tools-text-domain'),
        'categoryCatalogLoading'  => __('Loading categories...', 'll-tools-text-domain'),
        'categoryCatalogError'    => __('Something went wrong', 'll-tools-text-domain'),
        'noWordsFound'            => __('No content available.', 'll-tools-text-domain'),
        'optionsInvariantErrorTitle' => __('Something went wrong', 'll-tools-text-domain'),
        'minimumOptionsInvariantMessage' => __('Quiz round requires at least two options.', 'll-tools-text-domain'),
        'minimumOptionsRoundSummary' => __('Round setup: %1$d of %2$d required options are available.', 'll-tools-text-domain'),
        'errorDetailsLabel'       => __('Error details', 'll-tools-text-domain'),
        'offlineSelectCategories' => __('Select categories to study together', 'll-tools-text-domain'),
        'offlineNoCategories'     => __('No categories are available in this offline app.', 'll-tools-text-domain'),
        'offlineClearSelection'   => __('Clear selection', 'll-tools-text-domain'),
        'offlineSelectAll'        => __('Select all', 'll-tools-text-domain'),
        'offlineDeselectAll'      => __('Deselect all', 'll-tools-text-domain'),
        'offlineSelectionWords'   => __('%d words', 'll-tools-text-domain'),
        'offlineModePractice'     => __('Practice', 'll-tools-text-domain'),
        'offlineModeLearning'     => __('Learn', 'll-tools-text-domain'),
        'offlineModeListening'    => __('Listen', 'll-tools-text-domain'),
        'offlineModeGender'       => __('Gender', 'll-tools-text-domain'),
        'offlineModeSelfCheck'    => __('Self check', 'll-tools-text-domain'),
        'offlinePracticeSelected' => __('Practice', 'll-tools-text-domain'),
        'offlineLearningSelected' => __('Learn', 'll-tools-text-domain'),
        'offlineSelectCategory'   => __('Select category: %s', 'll-tools-text-domain'),
        'offlineNextHeading'      => __('Recommended', 'll-tools-text-domain'),
        'offlineNextLoading'      => __('Loading next recommendation...', 'll-tools-text-domain'),
        'offlineNextEmpty'        => __('Start with a category below, or connect sync to get the next study step.', 'll-tools-text-domain'),
        'offlineNextReady'        => __('Recommended: %1$s in %2$s (%3$d words).', 'll-tools-text-domain'),
        'offlineNextReadyNoCount' => __('Recommended: %1$s in %2$s.', 'll-tools-text-domain'),
        'offlineNextWords'        => __('%d words', 'll-tools-text-domain'),
        'offlineNoMatchingCategories' => __('No categories match this search.', 'll-tools-text-domain'),
        'offlineLearningUnavailable' => __('Learning mode is not available for this selection.', 'll-tools-text-domain'),
        'offlineGenderUnavailable' => __('Gender mode is not available for this selection.', 'll-tools-text-domain'),
        'offlineModeCategoryLabel' => __('%1$s: %2$s', 'll-tools-text-domain'),
    ];

    return $messages;
}

/** Return UI metadata (icon + labels) for each quiz mode */
function ll_flashcards_get_mode_ui_config(): array {
    static $config = null;
    if (is_array($config)) {
        return $config;
    }

    $config = [
        'practice' => [
            'icon'              => '❓',
            'className'         => 'practice-mode',
            'resultsButtonText' => __('Practice', 'll-tools-text-domain'),
        ],
        'learning' => [
            'icon'              => '🎓',
            'className'         => 'learning-mode',
            'resultsButtonText' => __('Learn', 'll-tools-text-domain'),
        ],
        'self-check' => [
            'icon'              => '✔✖',
            'className'         => 'self-check-mode',
            'resultsButtonText' => __('Self check', 'll-tools-text-domain'),
        ],
        'listening' => [
            'icon'              => '🎧',
            'className'         => 'listening-mode',
            'resultsButtonText' => __('Listen', 'll-tools-text-domain'),
        ],
        'gender' => [
            'icon'              => '⚥',
            'className'         => 'gender-mode',
            'resultsButtonText' => __('Gender', 'll-tools-text-domain'),
        ],
    ];

    // All mode controls share the same inline artwork.
    // Older clients use the icon field.
    foreach (array_keys($config) as $mode) {
        $path = LL_TOOLS_BASE_PATH . 'media/' . $mode . '-symbol.svg';
        if (is_readable($path)) {
            $config[$mode]['svg'] = trim((string) file_get_contents($path));
        }
    }

    return $config;
}

/** Enqueue styles/scripts and localize data. Returns the localized data array for per-instance scoping. */
function ll_flashcards_enqueue_and_localize(array $atts, array $categories, bool $preselected, array $initial_words, string $firstCategoryName, array $catalog_page = [], bool $defer_assets = false): array {
    wp_enqueue_script('jquery');

    // ---- Robust defaults to avoid "Undefined array key" notices ----
    $mode      = isset($atts['mode']) ? sanitize_text_field((string) $atts['mode']) : 'random';
    $quiz_mode = isset($atts['quiz_mode']) ? sanitize_text_field((string) $atts['quiz_mode']) : 'practice';
    $wordset   = isset($atts['wordset']) ? sanitize_text_field((string) $atts['wordset']) : '';
    $wordset_fallback = isset($atts['wordset_fallback'])
        ? (bool) $atts['wordset_fallback']
        : ($wordset === '');

    $styles = [];
    $asset = static function ($path, $handle, $deps = [], $footer = false) use ($defer_assets, &$styles) {
        ll_enqueue_asset_by_timestamp($path, $handle, $deps, $footer, $defer_assets);
        if ($defer_assets && str_ends_with($path, '.css')) {
            $styles[] = $handle;
        }
    };

    $asset('/css/flashcard/base.css', 'll-tools-flashcard-style');
    $asset('/css/self-check-shared.css', 'll-tools-self-check-shared', ['ll-tools-flashcard-style']);
    $asset(
        '/css/flashcard/mode-practice.css',
        'll-tools-flashcard-mode-practice',
        ['ll-tools-flashcard-style']
    );
    $asset(
        '/css/flashcard/mode-learning.css',
        'll-tools-flashcard-mode-learning',
        ['ll-tools-flashcard-style']
    );
    $asset(
        '/css/flashcard/mode-listening.css',
        'll-tools-flashcard-mode-listening',
        ['ll-tools-flashcard-style']
    );
    $asset(
        '/css/flashcard/mode-gender.css',
        'll-tools-flashcard-mode-gender',
        ['ll-tools-flashcard-style']
    );

    $shortcode_folder = '/js/flashcard-widget/';

    // Core & modules - enqueue in dependency order
    $asset($shortcode_folder . 'audio.js',    'll-tools-flashcard-audio',   ['jquery'], true);
    $asset($shortcode_folder . 'loader.js',   'll-tools-flashcard-loader',  ['jquery', 'll-tools-flashcard-audio'], true);
    $asset($shortcode_folder . 'options.js',  'll-tools-flashcard-options', ['jquery', 'll-tools-flashcard-audio'], true);
    $asset($shortcode_folder . 'option-conflicts.js', 'll-tools-option-conflicts', [], true);

    $asset($shortcode_folder . 'util.js',       'll-flc-util',        ['jquery', 'll-tools-flashcard-audio'], true);
    $asset('/js/self-check-shared.js', 'll-tools-self-check-shared-script', ['jquery'], true);
    $asset($shortcode_folder . 'state.js',      'll-flc-state',       ['ll-flc-util'], true);
    $asset($shortcode_folder . 'progress-tracker.js', 'll-flc-progress-tracker', ['ll-flc-state'], true);
    $asset($shortcode_folder . 'dom.js',       'll-flc-dom',       ['ll-flc-state'], true);
    $asset($shortcode_folder . 'audio-visualizer.js', 'll-flc-audio-visualizer', ['ll-flc-dom'], true);
    $asset($shortcode_folder . 'effects.js',   'll-flc-effects',   ['ll-flc-dom'], true);
    $asset($shortcode_folder . 'cards.js',     'll-flc-cards',     ['ll-flc-dom', 'll-flc-state', 'll-flc-effects'], true);
    $asset($shortcode_folder . 'selection.js', 'll-flc-selection', ['ll-flc-cards', 'll-tools-option-conflicts'], true);
    $asset($shortcode_folder . 'results.js',   'll-flc-results',   ['ll-flc-state', 'll-flc-dom', 'll-flc-effects'], true);

    // New mode-specific modules (loaded after selection.js)
    $asset($shortcode_folder . 'modes/learning.js',  'll-flc-mode-learning',  ['ll-flc-selection', 'll-flc-progress-tracker'], true);
    $asset($shortcode_folder . 'modes/practice.js',  'll-flc-mode-practice',  ['ll-flc-selection', 'll-flc-progress-tracker'], true);
    $asset($shortcode_folder . 'modes/self-check.js', 'll-flc-mode-self-check', ['ll-flc-selection', 'll-tools-self-check-shared-script', 'll-flc-progress-tracker'], true);
    $asset($shortcode_folder . 'modes/listening.js', 'll-flc-mode-listening', ['ll-flc-selection', 'll-flc-audio-visualizer', 'll-flc-progress-tracker'], true);
    $asset($shortcode_folder . 'modes/gender.js',    'll-flc-mode-gender',    ['ll-flc-selection', 'll-flc-progress-tracker'], true);
    $asset('/js/locale-sort.js', 'll-tools-locale-sort', [], true);

    // Main orchestrator depends on the mode modules as well
    $asset('/js/star-save.js', 'll-tools-star-save', [], true);
    $asset(
        $shortcode_folder . 'main.js',
        'll-flc-main',
        [
            'll-tools-star-save',
            'll-flc-selection',
            'll-flc-results',
            'll-tools-flashcard-audio',
            'll-tools-flashcard-loader',
            'll-tools-flashcard-options',
            'll-flc-progress-tracker',
            'll-flc-mode-learning',
            'll-flc-mode-practice',
            'll-flc-mode-self-check',
            'll-flc-mode-listening',
            'll-flc-mode-gender'
        ],
        true
    );

    // Category selector script remains the same
    $asset(
        $shortcode_folder . 'category-selection.js',
        'll-tools-category-selection-script',
        ['jquery', 'll-flc-main', 'll-tools-locale-sort'],
        true
    );

    // Stop parallel audio playback when the grid is present
    wp_add_inline_script('jquery', <<<JS
      jQuery(function($){
        var audios = $("#word-grid audio");
        audios.on("play", function(){
          var cur = this;
          audios.each(function(){ if (this !== cur) this.pause(); });
        });
      });
    JS);

    // Build one bootstrap payload. It is localized once on the audio handle,
    // which is an explicit dependency of every module that reads it at startup.
    $wordset_ids = [];
    if (isset($atts['wordset_ids_for_popup'])) {
        $wordset_ids = array_map('intval', (array) $atts['wordset_ids_for_popup']);
    } else {
        $wordset_ids = ll_flashcards_resolve_wordset_ids($atts['wordset'], $wordset_fallback);
    }
    $wordset_ids = array_map('intval', (array) $wordset_ids);
    $wordset_ids = array_values(array_filter(array_unique($wordset_ids), function ($id) { return $id > 0; }));
    $gender_wordset_id = (count($wordset_ids) === 1) ? (int) $wordset_ids[0] : 0;
    $allow_advanced_quizzes = ll_tools_child_profile_allows_advanced_quizzes();
    if ($allow_advanced_quizzes && $gender_wordset_id && function_exists('ll_tools_zipa_enqueue_self_check')) {
        ll_tools_zipa_enqueue_self_check($gender_wordset_id);
    }
    $gender_enabled = ($allow_advanced_quizzes && $gender_wordset_id > 0 && function_exists('ll_tools_wordset_has_grammatical_gender'))
        ? ll_tools_wordset_has_grammatical_gender($gender_wordset_id)
        : false;
    $gender_options = ($gender_enabled && function_exists('ll_tools_wordset_get_gender_options'))
        ? ll_tools_wordset_get_gender_options($gender_wordset_id)
        : [];
    $gender_visual_config = ($gender_enabled && function_exists('ll_tools_wordset_get_gender_visual_config'))
        ? ll_tools_wordset_get_gender_visual_config($gender_wordset_id)
        : [];
    $answer_option_text_style = function_exists('ll_tools_wordset_get_answer_option_text_style_config')
        ? ll_tools_wordset_get_answer_option_text_style_config((count($wordset_ids) === 1) ? (int) $wordset_ids[0] : 0)
        : [];
    $autoplay_text_audio_answer_options = function_exists('ll_tools_should_autoplay_text_audio_answer_options')
        ? ll_tools_should_autoplay_text_audio_answer_options($wordset_ids)
        : false;

    // Pull saved study prefs (stars/fast transitions) for logged-in users so the widget can reflect them outside the dashboard.
    $user_study_state = [
        'wordset_id'       => 0,
        'category_ids'     => [],
        'starred_word_ids' => [],
        'star_mode'        => 'normal',
        'fast_transitions' => false,
    ];
    if (is_user_logged_in() && function_exists('ll_tools_get_user_study_state')) {
        $user_study_state = ll_tools_get_user_study_state();
    }

    if (is_user_logged_in() && function_exists('ll_tools_attach_user_practice_progress_to_words')) {
        $initial_category_context = [];
        foreach ($categories as $category_row) {
            if (!is_array($category_row)) {
                continue;
            }

            $row_name = (string) ($category_row['name'] ?? '');
            $row_slug = (string) ($category_row['slug'] ?? '');
            if ($row_name !== $firstCategoryName && $row_slug !== $firstCategoryName) {
                continue;
            }
            $initial_category_context = [
                'wordset_id' => $gender_wordset_id,
                'category_id' => (int) ($category_row['id'] ?? 0),
                'category_name' => $row_name !== '' ? $row_name : $firstCategoryName,
                'quiz_config' => [
                    'prompt_type' => (string) ($category_row['prompt_type'] ?? 'audio'),
                    'option_type' => (string) ($category_row['option_type'] ?? ($category_row['mode'] ?? 'image')),
                ],
            ];
            break;
        }

        $initial_words = ll_tools_attach_user_practice_progress_to_words(
            (array) $initial_words,
            get_current_user_id(),
            $initial_category_context
        );
    }

    $launch_context = '';
    if (isset($atts['launch_context'])) {
        $launch_context = sanitize_key((string) $atts['launch_context']);
    }
    if ($launch_context === '' && isset($_GET['ll_context'])) {
        $launch_context = sanitize_key((string) wp_unslash($_GET['ll_context']));
    }
    if (!in_array($launch_context, ['vocab_lesson', 'dashboard', 'quiz_pages'], true)) {
        $launch_context = '';
    }
    $guest_lesson_account = [];
    if (!is_user_logged_in() && $launch_context === 'vocab_lesson' && count($wordset_ids) === 1) {
        $lesson_wordset = get_term((int) reset($wordset_ids), 'wordset');
        if ($lesson_wordset instanceof WP_Term) {
            $guest_lesson_account = ll_tools_guest_lesson_account_action(ll_tools_get_wordset_page_view_url($lesson_wordset));
        }
    }

    $available_modes = null;
    $lesson_id = absint($atts['lesson_id'] ?? 0);
    if ($lesson_id > 0) {
        $category_ids = array_map('intval', array_column($categories, 'id'));
        $valid_lesson = count($wordset_ids) === 1 && count($category_ids) === 1
            && function_exists('ll_tools_vocab_lesson_activity_context_is_accessible')
            && ll_tools_vocab_lesson_activity_context_is_accessible($lesson_id, $category_ids[0], $wordset_ids[0]);
        $available_modes = $valid_lesson && function_exists('ll_tools_get_vocab_lesson_available_modes')
            ? ll_tools_get_vocab_lesson_available_modes($lesson_id)
            : [];
    }
    $pre_reader = ll_tools_is_young_child_profile();
    $profile_option_limit = $pre_reader ? 4 : (ll_tools_is_middle_child_profile() ? 6 : null);
    $max_options_override = get_option('ll_max_options_override', 9);
    if ($profile_option_limit !== null) {
        $profile_option_limit = min($profile_option_limit, ll_tools_site_tools_normalize_max_options_override($max_options_override));
        $max_options_override = $profile_option_limit;
    }
    if (!$allow_advanced_quizzes) {
        $allowed = ll_tools_get_study_launch_mode_order();
        $available_modes = $available_modes === null ? $allowed : array_values(array_intersect($available_modes, $allowed));
    }
    if ($available_modes && !in_array($quiz_mode, $available_modes, true)) {
        $quiz_mode = reset($available_modes);
    }

    $is_embed = isset($atts['embed']) && strtolower((string) $atts['embed']) === 'true';
    $preload_tuning_defaults = [
        'categoryAjaxConcurrency'    => 1,
        'categoryAjaxSpacingMs'      => 300,
        'categoryAjaxTimeoutMs'      => 30000,
        'categoryAjaxMaxRetriesOn429'=> 2,
        'categoryPayloadWarmingMaxRetries' => 60,
        'categoryPayloadWarmingDeadlineMs' => 15000,
        'categoryAjaxRetryBaseMs'    => 900,
        'categoryAjaxRetryMaxMs'     => 10000,
        'categoryMediaChunkSize'     => 5,
        'categoryMediaChunkDelayMs'  => 160,
        'categoryMediaChunkConcurrency' => 1,
        'listeningCategoryLoadWindow' => 3,
    ];
    $preload_tuning = apply_filters('ll_tools_flashcards_preload_tuning', $preload_tuning_defaults, $atts, $categories, $wordset_ids);
    if (!is_array($preload_tuning)) {
        $preload_tuning = [];
    }
    $preload_tuning = [
        'categoryAjaxConcurrency'       => max(1, min(4, (int) ($preload_tuning['categoryAjaxConcurrency'] ?? $preload_tuning_defaults['categoryAjaxConcurrency']))),
        'categoryAjaxSpacingMs'         => max(0, min(6000, (int) ($preload_tuning['categoryAjaxSpacingMs'] ?? $preload_tuning_defaults['categoryAjaxSpacingMs']))),
        'categoryAjaxTimeoutMs'         => max(5000, min(120000, (int) ($preload_tuning['categoryAjaxTimeoutMs'] ?? $preload_tuning_defaults['categoryAjaxTimeoutMs']))),
        'categoryAjaxMaxRetriesOn429'   => max(0, min(6, (int) ($preload_tuning['categoryAjaxMaxRetriesOn429'] ?? $preload_tuning_defaults['categoryAjaxMaxRetriesOn429']))),
        'categoryPayloadWarmingMaxRetries' => max(1, min(120, (int) ($preload_tuning['categoryPayloadWarmingMaxRetries'] ?? $preload_tuning_defaults['categoryPayloadWarmingMaxRetries']))),
        'categoryPayloadWarmingDeadlineMs' => max(1000, min(120000, (int) ($preload_tuning['categoryPayloadWarmingDeadlineMs'] ?? $preload_tuning_defaults['categoryPayloadWarmingDeadlineMs']))),
        'categoryAjaxRetryBaseMs'       => max(100, min(30000, (int) ($preload_tuning['categoryAjaxRetryBaseMs'] ?? $preload_tuning_defaults['categoryAjaxRetryBaseMs']))),
        'categoryAjaxRetryMaxMs'        => max(500, min(90000, (int) ($preload_tuning['categoryAjaxRetryMaxMs'] ?? $preload_tuning_defaults['categoryAjaxRetryMaxMs']))),
        'categoryMediaChunkSize'        => max(1, min(30, (int) ($preload_tuning['categoryMediaChunkSize'] ?? $preload_tuning_defaults['categoryMediaChunkSize']))),
        'categoryMediaChunkDelayMs'     => max(0, min(10000, (int) ($preload_tuning['categoryMediaChunkDelayMs'] ?? $preload_tuning_defaults['categoryMediaChunkDelayMs']))),
        'categoryMediaChunkConcurrency' => max(1, min(8, (int) ($preload_tuning['categoryMediaChunkConcurrency'] ?? $preload_tuning_defaults['categoryMediaChunkConcurrency']))),
        'listeningCategoryLoadWindow'   => max(1, min(5, (int) ($preload_tuning['listeningCategoryLoadWindow'] ?? $preload_tuning_defaults['listeningCategoryLoadWindow']))),
    ];
    $rapid_listening_gap_ms = max(250, min(2000, (int) apply_filters('ll_tools_rapid_listening_gap_ms', 750, $atts, $categories, $wordset_ids)));
    $localized_data = [
        'runtimeMode'           => 'wp',
        'mode'                  => $mode,
        'quiz_mode'             => $quiz_mode,
        'availableModes'        => $available_modes,
        'lessonId'              => $lesson_id,
        'isEmbed'               => $is_embed,
        'preReader'             => $pre_reader,
        'childListening'        => ll_tools_is_restricted_child_profile(),
        'allowStars'            => ll_tools_child_profile_allows_stars(),
        'allowAdvancedQuizzes'  => $allow_advanced_quizzes,
        'debug'                 => (bool) apply_filters('ll_tools_flashcards_debug', false),
        'plugin_dir'            => LL_TOOLS_BASE_URL,
        'ajaxurl'               => admin_url('admin-ajax.php'),
        'ajaxNonce'             => is_user_logged_in() ? wp_create_nonce('ll_get_words_by_category') : '',
        'categories'            => $categories,
        'categoryCatalog'       => [
            'hasMore' => !empty($catalog_page['has_more']),
            'nextOffset' => max(0, (int) ($catalog_page['next_offset'] ?? 0)),
            'pageSize' => max(0, (int) ($catalog_page['page_size'] ?? 0)),
        ],
        'isUserLoggedIn'        => is_user_logged_in(),
        'guestActivityNonce'    => ll_tools_guest_activity_nonce(),
        'progressStorageScope'  => is_user_logged_in() ? ll_tools_user_progress_storage_scope() : '',
        'categoriesPreselected' => $preselected,
        'firstCategoryData'     => ll_tools_add_self_check_references(ll_tools_simple_quiz_picture_rows(
            $initial_words, $wordset_ids, count($categories) === 1 ? (int) ($categories[array_key_first($categories)]['id'] ?? 0) : 0
        )),
        'firstCategoryName'     => $firstCategoryName,
        'imageSize'             => get_option('ll_flashcard_image_size', 'small'),
        'quizFont'              => (string) get_option('ll_quiz_font', ''),
        'quiz_font'             => (string) get_option('ll_quiz_font', ''),
        'maxOptionsOverride'    => $max_options_override,
        'profileOptionLimit'    => $profile_option_limit,
        'wordset'               => $wordset,
        'wordsetFallback'       => $wordset_fallback,
        'wordsetIds'            => $wordset_ids,
        'modeUi'                => ll_flashcards_get_mode_ui_config(),
        'starredWordIds'       => $user_study_state['starred_word_ids'],
        'starred_word_ids'     => $user_study_state['starred_word_ids'],
        'starMode'             => $user_study_state['star_mode'] ?? 'normal',
        'star_mode'            => $user_study_state['star_mode'] ?? 'normal',
        'fastTransitions'      => !empty($user_study_state['fast_transitions']),
        'fast_transitions'     => !empty($user_study_state['fast_transitions']),
        'rapidListeningGapMs'  => $rapid_listening_gap_ms,
        'rapid_listening_gap_ms' => $rapid_listening_gap_ms,
        'sessionWordIds'       => [],
        'session_word_ids'     => [],
        'orderedWordIds'       => [],
        'ordered_word_ids'     => [],
        'preserveWordOrder'    => false,
        'preserve_word_order'  => false,
        'listeningRapidMode'   => false,
        'listening_rapid_mode' => false,
        'userStudyState'       => $user_study_state,
        'userStudyNonce'       => is_user_logged_in() ? wp_create_nonce('ll_user_study') : '',
        'progressSyncTimeoutMs'=> max(5000, min(120000, (int) apply_filters(
            'll_tools_progress_sync_request_timeout_ms',
            60000
        ))),
        'genderEnabled'        => $gender_enabled,
        'genderWordsetId'      => $gender_wordset_id,
        'genderOptions'        => $gender_options,
        'genderVisualConfig'   => $gender_visual_config,
        'answerOptionTextStyle'=> $answer_option_text_style,
        'answer_option_text_style' => $answer_option_text_style,
        'autoplayTextAudioAnswerOptions' => $autoplay_text_audio_answer_options,
        'autoplay_text_audio_answer_options' => $autoplay_text_audio_answer_options,
        'genderMinCount'       => (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ),
        'resultsCategoryPreviewLimit' => (int) apply_filters('ll_tools_results_category_preview_limit', 3),
        'guestLessonAccount'   => $guest_lesson_account,
        'launchContext'        => $launch_context,
        'launch_context'       => $launch_context,
        'sortLocale'           => get_locale(),
        'preloadTuning'        => $preload_tuning,
    ];

    $messages = ll_flashcards_get_messages();
    $globals = [
        'll-tools-flashcard-audio' => ['llToolsFlashcardsData', $localized_data],
        'll-flc-util' => ['llToolsFlashcardsMessages', $messages],
    ];
    // Native dashboard fallbacks already own the popup at footer priority 19.
    // Progress and child games can use shared dependencies before the quiz opens.
    // A quiz grid must still give any independent widget first choice of data.
    $localize_late = $defer_assets && ($atts['launch_context'] ?? '') !== 'dashboard';
    if (!$localize_late) {
        foreach ($globals as $handle => [$name, $data]) {
            wp_localize_script($handle, $name, $data);
        }
    }
    if ($defer_assets) {
        ll_enqueue_asset_by_timestamp('/js/flashcard-asset-loader.js', 'll-tools-flashcard-asset-loader', [], true);
        // Let regular widgets and shared dependencies print first, in either shortcode order.
        // WordPress emits only the remaining handles, with their normal localization and filters.
        add_action('wp_footer', static function () use ($styles, $globals, $localize_late) {
            $scripts = wp_scripts();
            // Launchers can extend the catalog before the learner opens a quiz.
            foreach ($globals as $handle => [$name, $data]) {
                if (!wp_script_is($handle, 'done')) {
                    if ($localize_late) {
                        wp_localize_script($handle, $name, $data);
                    }
                    $scripts->print_extra_script($handle);
                    $scripts->add_data($handle, 'data', '');
                }
            }
            ob_start();
            wp_styles()->do_items($styles);
            $scripts->do_items(['ll-tools-category-selection-script']);
            $markup = ob_get_clean();
            if ($markup !== '') {
                echo '<template data-ll-quiz-assets>' . $markup . '</template>';
            }
        }, 100);
    }

    return $localized_data;
}

/** ---------------------------
 *  Shortcode Controller
 *  ---------------------------
 */

function ll_tools_flashcard_widget_reset_render_guard(): void {
    $GLOBALS['ll_tools_flashcard_widget_rendered_once'] = false;
}

function ll_tools_flashcard_widget_is_rendered_once(): bool {
    return !empty($GLOBALS['ll_tools_flashcard_widget_rendered_once']);
}

function ll_tools_flashcard_widget_mark_rendered_once(): void {
    $GLOBALS['ll_tools_flashcard_widget_rendered_once'] = true;
}

ll_tools_flashcard_widget_reset_render_guard();

/**
 * [flashcard_widget] handler
 * @param array $atts
 * @return string
 */
function ll_tools_flashcard_widget($atts) {
    return ll_tools_render_flashcard_widget($atts);
}

function ll_tools_render_flashcard_widget($atts, bool $defer_assets = false) {
    if (ll_tools_flashcard_widget_is_rendered_once()) {
        // The widget template uses fixed IDs and must only be emitted once per request.
        // Additional launches on the page reuse the same popup container.
        return '';
    }
    ll_tools_flashcard_widget_mark_rendered_once();

    $atts = shortcode_atts([
        'category'  => '',
        'mode'      => 'random',
        'embed'     => 'false',
        'wordset'   => '',
        'wordset_fallback' => true,
        'quiz_mode' => 'practice',
        'launch_context' => '',
        'lesson_id' => 0,
    ], $atts);

    $atts['wordset'] = isset($atts['wordset']) ? sanitize_text_field((string) $atts['wordset']) : '';
    // If a wordset is explicitly provided, do NOT fall back to other wordsets.
    $atts['wordset_fallback'] = ($atts['wordset'] !== '')
        ? false
        : filter_var($atts['wordset_fallback'], FILTER_VALIDATE_BOOLEAN);
    $wordset_resolution_complete = true;
    $requested_wordset_ids = [];
    $wordset_ids = ll_flashcards_resolve_wordset_ids(
        $atts['wordset'],
        $atts['wordset_fallback'],
        $wordset_resolution_complete,
        $requested_wordset_ids
    );
    $wordset_ids = array_map('intval', (array) $wordset_ids);
    $wordset_ids = array_values(array_filter(array_unique($wordset_ids), function ($id) { return $id > 0; }));
    $explicit_wordset_requested = ($atts['wordset'] !== '');
    $blocked_explicit_wordset = !$wordset_resolution_complete
        || (!empty($requested_wordset_ids) && empty($wordset_ids))
        || ($explicit_wordset_requested && empty($wordset_ids));

    $embed     = strtolower((string)$atts['embed']) === 'true';
    $quiz_font = (string) get_option('ll_quiz_font');

    // 1) translations on/off
    $use_translations = ll_flashcards_should_use_translations($wordset_ids);

    // 2) categories list (+ whether they were preselected)
    if ($blocked_explicit_wordset) {
        $categories = [];
        $preselected = false;
        $catalog_page = ['has_more' => false, 'next_offset' => 0, 'page_size' => 0];
        $selected_category_data = [];
        $firstCategoryName = '';
        $words_data = [];
    } else {
        [$categories, $preselected, $catalog_page] = ll_flashcards_build_categories($atts['category'], $use_translations, $wordset_ids, 0, true);

        // 3) Fetch the first category payload only when the page will consume it immediately.
        if ($preselected) {
            [$selected_category_data, $firstCategoryName, $words_data] = ll_flashcards_pick_initial_batch($categories, $wordset_ids, $explicit_wordset_requested);
        } else {
            $selected_category_data = (count($categories) === 1 && is_array($categories[0])) ? $categories[0] : [];
            $firstCategoryName = !empty($selected_category_data['name'])
                ? (string) $selected_category_data['name']
                : '';
            $words_data = [];
        }
    }

    // 4) label shown above play button
    $category_label_text = ll_flashcards_category_label($selected_category_data, $firstCategoryName, $embed, $wordset_ids);

    // 5) assets + localized data for JS - NOW INCLUDES WORDSET
    $localized_data = ll_flashcards_enqueue_and_localize($atts, $categories, $preselected, $words_data, $firstCategoryName, $catalog_page, $defer_assets);

    // 6) render the template (single source of truth for markup)
    if (!function_exists('ll_tools_render_template')) {
        require_once LL_TOOLS_BASE_PATH . 'includes/template-loader.php';
    }

    ob_start();
    ll_tools_render_template('flashcard-widget-template.php', [
        'embed'               => $embed,
        'category_label_text' => $category_label_text,
        'quiz_font'           => $quiz_font,
        'mode_ui'             => ll_flashcards_get_mode_ui_config(),
        'wordset'             => $atts['wordset'],
        'wordset_fallback'    => $atts['wordset_fallback'],
        'll_config'           => $localized_data,
    ]);
    echo "<script>document.addEventListener('DOMContentLoaded',function(){var c=document.getElementById('ll-tools-flashcard-container');if(c){c.removeAttribute('style');}});</script>";
    return (string) ob_get_clean();
}

/**
 * Determines display mode by counts.
 */
function ll_determine_display_mode($categoryName, $min_word_count = LL_TOOLS_MIN_WORDS_PER_QUIZ, $wordset_ids = [], ?bool &$complete = null) {
    $complete = true;
    $term = function_exists('ll_tools_resolve_word_category_term')
        ? ll_tools_resolve_word_category_term($categoryName)
        : null;
    $config_complete = true;
    $config = ($term instanceof WP_Term) ? ll_tools_get_category_quiz_config($term, $config_complete) : ['prompt_type' => 'audio', 'option_type' => 'image'];
    $complete = $complete && $config_complete;
    if (function_exists('ll_tools_apply_wordset_quiz_presentation_overrides')) {
        $presentation_complete = true;
        $config = ll_tools_apply_wordset_quiz_presentation_overrides(
            (array) $config,
            $wordset_ids,
            $presentation_complete
        );
        $complete = $complete && $presentation_complete;
    }

    $option_type = $config['option_type'] ?? 'image';
    $primary_complete = true;
    $words_in_mode_count = ll_get_words_by_category_count($categoryName, $option_type, $wordset_ids, $config, $primary_complete, $min_word_count);
    $complete = $complete && $primary_complete;
    if ($words_in_mode_count >= $min_word_count) {
        return $option_type;
    }

    // Try a text fallback for audio-based options
    if (in_array($option_type, ['audio', 'text_audio'], true)) {
        $fallback_config = $config;
        $fallback_config['option_type'] = 'text_translation';
        $fallback_complete = true;
        $text_count = ll_get_words_by_category_count($categoryName, 'text', $wordset_ids, $fallback_config, $fallback_complete, $min_word_count);
        $complete = $complete && $fallback_complete;
        if ($text_count >= $min_word_count) {
            return 'text_translation';
        }
    }

    // Last resort: compare image/text availability to pick the better one
    $image_complete = true;
    $text_complete = true;
    $image_count = ll_get_words_by_category_count($categoryName, 'image', $wordset_ids, $config, $image_complete, $min_word_count);
    $text_count  = ll_get_words_by_category_count($categoryName, 'text', $wordset_ids, array_merge($config, ['option_type' => 'text_translation']), $text_complete, $min_word_count);
    $complete = $complete && $image_complete && $text_complete;

    if ($image_count < $min_word_count && $text_count < $min_word_count) return null;
    if ($image_count < $min_word_count) return 'text';
    if ($text_count  < $min_word_count) return 'image';
    return ($image_count >= $text_count) ? 'image' : 'text';
}

/**
 * Resolve the effective quiz config for a category, including the audio-to-text
 * fallback used by category availability checks and dashboard card metadata.
 */
function ll_tools_resolve_effective_category_quiz_config(
    $category,
    int $min_word_count = LL_TOOLS_MIN_WORDS_PER_QUIZ,
    array $wordset_ids = [],
    ?bool &$complete = null
): array {
    $complete = true;
    if (!($category instanceof WP_Term)) {
        $category = function_exists('ll_tools_resolve_word_category_term')
            ? ll_tools_resolve_word_category_term($category)
            : get_term($category, 'word-category');
    }
    if (!($category instanceof WP_Term)) {
        return [
            'prompt_type' => 'audio',
            'option_type' => 'image',
            'learning_supported' => true,
            'self_check_supported' => true,
            'use_titles' => false,
            'word_count' => 0,
        ];
    }

    $config_complete = true;
    $config = ll_tools_get_category_quiz_config($category, $config_complete);
    $complete = $complete && $config_complete;
    if (function_exists('ll_tools_apply_wordset_quiz_presentation_overrides')) {
        $presentation_complete = true;
        $config = ll_tools_apply_wordset_quiz_presentation_overrides(
            $config,
            $wordset_ids,
            $presentation_complete
        );
        $complete = $complete && $presentation_complete;
    }
    $prompt_type = isset($config['prompt_type']) ? (string) $config['prompt_type'] : 'audio';
    $option_type = isset($config['option_type']) ? (string) $config['option_type'] : 'image';
    $learning_supported = !array_key_exists('learning_supported', $config) || !empty($config['learning_supported']);
    $self_check_supported = !array_key_exists('self_check_supported', $config) || !empty($config['self_check_supported']);
    $primary_complete = true;
    $word_count = ll_get_words_by_category_count(
        $category,
        $option_type,
        $wordset_ids,
        $config,
        $primary_complete,
        $min_word_count
    );
    $complete = $complete && $primary_complete;

    if ($word_count < $min_word_count && in_array($option_type, ['audio', 'text_audio'], true)) {
        $fallback_config = $config;
        $fallback_config['option_type'] = 'text_translation';
        $fallback_complete = true;
        $fallback_count = ll_get_words_by_category_count(
            $category,
            'text',
            $wordset_ids,
            $fallback_config,
            $fallback_complete,
            $min_word_count
        );
        $complete = $complete && $fallback_complete;
        if ($fallback_count >= $min_word_count) {
            $option_type = 'text_translation';
            $learning_supported = (function_exists('ll_tools_quiz_prompt_type_has_image') && ll_tools_quiz_prompt_type_has_image($prompt_type))
                ? false
                : (($prompt_type === 'image') ? false : $learning_supported);
            $self_check_supported = true;
            $word_count = $fallback_count;
        }
    }

    $config['prompt_type'] = $prompt_type;
    $config['option_type'] = $option_type;
    $config['learning_supported'] = $learning_supported;
    $config['self_check_supported'] = $self_check_supported;
    $audio_complete = true;
    $config['listening_supported'] = ll_tools_category_has_playable_audio((int) $category->term_id, $wordset_ids, $audio_complete);
    $complete = $complete && $audio_complete;
    $config['word_count'] = (int) $word_count;

    return $config;
}

/**
 * Processes categories for the flashcard widget.
 */
function ll_process_categories(
    $categories,
    $use_translations,
    $min_word_count = LL_TOOLS_MIN_WORDS_PER_QUIZ,
    $wordset_ids = [],
    ?bool &$complete = null
) {
    $complete = true;
    $processed = [];
    $gender_wordset_id = (count((array) $wordset_ids) === 1) ? (int) $wordset_ids[0] : 0;
    $gender_enabled = (ll_tools_child_profile_allows_advanced_quizzes() && $gender_wordset_id > 0 && function_exists('ll_tools_wordset_has_grammatical_gender'))
        ? ll_tools_wordset_has_grammatical_gender($gender_wordset_id)
        : false;
    $gender_options = ($gender_enabled && function_exists('ll_tools_wordset_get_gender_options'))
        ? ll_tools_wordset_get_gender_options($gender_wordset_id)
        : [];

    foreach ($categories as $category) {
        if (!($category instanceof WP_Term)) {
            continue;
        }
        if ((string) ($category->slug ?? '') === 'uncategorized') {
            continue;
        }

        $config_complete = true;
        $config = ll_tools_resolve_effective_category_quiz_config(
            $category,
            $min_word_count,
            $wordset_ids,
            $config_complete
        );
        $complete = $complete && $config_complete;
        $learning_supported = !empty($config['learning_supported']);
        $self_check_supported = !array_key_exists('self_check_supported', $config) || !empty($config['self_check_supported']);
        $option_type = (string) ($config['option_type'] ?? 'image');
        $word_count = (int) ($config['word_count'] ?? 0);
        if ($word_count < $min_word_count) {
            continue;
        }

        // Keep legacy name "mode" for frontend compatibility (now represents the option type)
        $mode = $option_type;

        $label_complete = true;
        $translation = ll_tools_get_category_display_name($category, [
            'wordset_ids' => $wordset_ids,
            'enable_translation' => $use_translations,
        ], $label_complete);
        $complete = $complete && $label_complete;

        $aspect_bucket = function_exists('ll_tools_get_category_aspect_bucket_key')
            ? (string) ll_tools_get_category_aspect_bucket_key((int) $category->term_id)
            : '';
        if ($aspect_bucket === '') {
            $aspect_bucket = 'no-image';
        }

        $gender_word_count = 0;
        if ($gender_enabled && function_exists('ll_tools_count_gender_eligible_words_for_category')) {
            $gender_complete = true;
            $gender_word_count = ll_tools_count_gender_eligible_words_for_category(
                $category,
                $wordset_ids,
                $config,
                $gender_options,
                $gender_complete
            );
            $complete = $complete && $gender_complete;
        }

        $processed[] = [
            'id'          => $category->term_id,
            'slug'        => $category->slug,
            'name'        => html_entity_decode($category->name, ENT_QUOTES, 'UTF-8'),
            'translation' => html_entity_decode($translation,     ENT_QUOTES, 'UTF-8'),
            'mode'        => $mode,
            'option_type' => $option_type,
            'prompt_type' => $config['prompt_type'],
            'learning_prompt_type' => (string) ($config['learning_prompt_type'] ?? ''),
            'learning_option_type' => (string) ($config['learning_option_type'] ?? ''),
            'learning_supported' => $learning_supported,
            'self_check_supported' => $self_check_supported,
            'listening_supported' => !empty($config['listening_supported']),
            'question_limit' => (int) ($config['question_limit'] ?? 0),
            'use_titles'  => $config['use_titles'],
            'word_count'  => $word_count,
            'gender_word_count' => $gender_word_count,
            'gender_supported' => ($gender_enabled && $gender_word_count >= $min_word_count),
            'sign_language_mode' => !empty($config['sign_language_mode']),
            'aspect_bucket' => $aspect_bucket,
        ];
    }
    return $processed;
}

/** ---------------------------
 *  AJAX + Shortcode registration
 *  ---------------------------
 */

add_action('wp_ajax_ll_get_words_by_category',        'll_get_words_by_category_ajax');
add_action('wp_ajax_nopriv_ll_get_words_by_category', 'll_get_words_by_category_ajax');
add_action('wp_ajax_ll_get_flashcard_payload_page',        'll_get_flashcard_payload_page_ajax');
add_action('wp_ajax_nopriv_ll_get_flashcard_payload_page', 'll_get_flashcard_payload_page_ajax');
add_action('wp_ajax_ll_get_flashcard_category_catalog', 'll_tools_get_flashcard_category_catalog_ajax');
add_action('wp_ajax_nopriv_ll_get_flashcard_category_catalog', 'll_tools_get_flashcard_category_catalog_ajax');

function ll_tools_get_flashcard_category_catalog_ajax(): void {
    $throttle = ll_tools_flashcards_public_ajax_throttle_status();
    if (empty($throttle['allowed'])) {
        ll_tools_flashcards_public_ajax_send_throttle_response($throttle);
    }

    $offset = isset($_POST['offset']) && is_scalar($_POST['offset'])
        ? absint(wp_unslash($_POST['offset']))
        : 0;
    $offset = min(10000, $offset);
    $wordset_spec = isset($_POST['wordset'])
        ? ll_tools_flashcards_public_ajax_request_value($_POST['wordset'], 120)
        : '';
    $wordset_fallback = isset($_POST['wordset_fallback'])
        ? ll_tools_flashcards_public_ajax_bool_value($_POST['wordset_fallback'])
        : ($wordset_spec === '');
    if ($wordset_spec !== '') {
        $wordset_fallback = false;
    }

    $wordset_resolution_complete = true;
    $requested_wordset_ids = [];
    $wordset_ids = ll_flashcards_resolve_wordset_ids(
        $wordset_spec,
        $wordset_fallback,
        $wordset_resolution_complete,
        $requested_wordset_ids
    );
    if (!$wordset_resolution_complete) {
        ll_tools_flashcards_send_source_incomplete_error(
            __('The category catalog is temporarily unavailable. Please try again.', 'll-tools-text-domain')
        );
    }
    $wordset_ids = array_values(array_unique(array_filter(array_map('intval', (array) $wordset_ids), static function (int $id): bool {
        return $id > 0;
    })));
    if (
        (!empty($requested_wordset_ids) && empty($wordset_ids))
        || ($wordset_spec !== '' && empty($wordset_ids))
    ) {
        wp_send_json_success([
            'categories' => [],
            'catalog' => ['hasMore' => false, 'nextOffset' => 0, 'pageSize' => ll_flashcards_catalog_page_size()],
        ]);
    }

    $lock_args = [
        'kind' => 'category_catalog',
        'offset' => $offset,
        'wordset_ids' => $wordset_ids,
        'use_translations' => ll_flashcards_should_use_translations($wordset_ids) ? 1 : 0,
    ];
    if (!ll_tools_flashcards_public_ajax_acquire_build_lock($lock_args)) {
        ll_tools_flashcards_public_ajax_send_build_lock_response();
    }

    $catalog_complete = true;
    try {
        [$categories, , $catalog_page] = ll_flashcards_build_categories(
            '',
            !empty($lock_args['use_translations']),
            $wordset_ids,
            $offset,
            true,
            $catalog_complete
        );
    } finally {
        ll_tools_flashcards_public_ajax_release_build_lock($lock_args);
    }

    if (!$catalog_complete) {
        if (!headers_sent()) {
            header('Retry-After: 2');
        }
        wp_send_json_error([
            'code' => 'source_incomplete',
            'message' => __('The category catalog is temporarily unavailable. Please try again.', 'll-tools-text-domain'),
            'retry_after' => 2,
        ], 503);
    }

    wp_send_json_success([
        'categories' => $categories,
        'catalog' => [
            'hasMore' => !empty($catalog_page['has_more']),
            'nextOffset' => max(0, (int) ($catalog_page['next_offset'] ?? 0)),
            'pageSize' => max(0, (int) ($catalog_page['page_size'] ?? 0)),
        ],
    ]);
}

/**
 * Remove internal speaker identifiers from public flashcard payloads.
 *
 * @param array $rows
 * @return array
 */
function ll_tools_flashcards_redact_public_speaker_ids(array $rows): array {
    foreach ($rows as $idx => $row) {
        if (!is_array($row)) {
            continue;
        }

        $rows[$idx]['preferred_speaker_user_id'] = 0;

        if (!empty($row['audio_files']) && is_array($row['audio_files'])) {
            foreach ($row['audio_files'] as $audio_idx => $audio_file) {
                if (!is_array($audio_file)) {
                    continue;
                }
                $rows[$idx]['audio_files'][$audio_idx]['speaker_user_id'] = 0;
            }
        }
    }

    return $rows;
}

function ll_tools_flashcards_public_ajax_cache_ttl(): int {
    $ttl = (int) apply_filters('ll_tools_flashcards_public_ajax_cache_ttl', 10 * MINUTE_IN_SECONDS);
    return max(60, $ttl);
}

function ll_tools_flashcards_public_ajax_cache_enabled(): bool {
    return !is_user_logged_in();
}

function ll_tools_flashcards_public_ajax_cache_epoch_args(array $args = []): array {
    $term_id = isset($args['term_id']) ? max(0, (int) $args['term_id']) : 0;
    $wordset_ids = isset($args['wordset_ids'])
        ? array_values(array_filter(array_map('intval', (array) $args['wordset_ids']), static function (int $wordset_id): bool {
            return $wordset_id > 0;
        }))
        : [];
    if (empty($wordset_ids) && $term_id > 0 && function_exists('ll_tools_get_quiz_content_wordset_scope_for_categories')) {
        $content_scope = ll_tools_get_quiz_content_wordset_scope_for_categories([$term_id]);
        if (!empty($content_scope['complete'])) {
            $wordset_ids = (array) ($content_scope['wordset_ids'] ?? []);
        }
    }

    return [
        'category_epoch' => function_exists('ll_tools_get_category_cache_epoch') ? max(1, (int) ll_tools_get_category_cache_epoch()) : 1,
        'wordset_epoch' => function_exists('ll_tools_get_wordset_cache_epoch') ? max(1, (int) ll_tools_get_wordset_cache_epoch()) : 1,
        'category_version' => $term_id > 0
            ? (function_exists('ll_tools_get_category_cache_version')
                ? max(1, (int) ll_tools_get_category_cache_version($term_id))
                : max(1, (int) get_term_meta($term_id, '_ll_wc_cache_version', true)))
            : 1,
        'quiz_content_epoch' => function_exists('ll_tools_get_quiz_content_cache_epoch')
            ? ll_tools_get_quiz_content_cache_epoch($wordset_ids)
            : '',
        'plugin_version' => defined('LL_TOOLS_VERSION') ? (string) LL_TOOLS_VERSION : '',
        'locale' => function_exists('determine_locale') ? (string) determine_locale() : (function_exists('get_locale') ? (string) get_locale() : ''),
    ];
}

function ll_tools_flashcards_public_ajax_request_value($value, int $max_length = 120): string {
    $value = is_scalar($value) ? (string) wp_unslash($value) : '';
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $value = sanitize_text_field($value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max_length);
    }

    return substr($value, 0, $max_length);
}

function ll_tools_flashcards_public_ajax_slug_value($value, int $max_length = 120): string {
    $slug = sanitize_title(is_scalar($value) ? wp_unslash((string) $value) : '');
    if ($slug === '') {
        return '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($slug, 0, $max_length);
    }

    return substr($slug, 0, $max_length);
}

function ll_tools_flashcards_normalize_public_ajax_cache_value($value) {
    if (is_array($value)) {
        $normalized = [];
        foreach ($value as $key => $item) {
            if (!is_string($key) && !is_int($key)) {
                continue;
            }
            $normalized[$key] = ll_tools_flashcards_normalize_public_ajax_cache_value($item);
        }

        $keys = array_keys($normalized);
        if ($keys === range(0, count($normalized) - 1)) {
            sort($normalized, SORT_REGULAR);
        } else {
            ksort($normalized, SORT_STRING);
        }

        return $normalized;
    }

    if (is_bool($value)) {
        return $value ? '1' : '0';
    }

    if (is_scalar($value)) {
        return trim((string) $value);
    }

    return '';
}

function ll_tools_flashcards_public_ajax_cache_key(array $args): string {
    $payload = array_merge(
        ll_tools_flashcards_public_ajax_cache_epoch_args($args),
        ll_tools_flashcards_normalize_public_ajax_cache_value($args)
    );

    return 'll_fc_ajax_' . md5((string) wp_json_encode($payload));
}

function ll_tools_flashcards_public_ajax_cache_get(array $args) {
    if (!ll_tools_flashcards_public_ajax_cache_enabled()) {
        return null;
    }

    $key = ll_tools_flashcards_public_ajax_cache_key($args);
    $cached = wp_cache_get($key, 'll_tools_flashcards');
    if ($cached === false) {
        $cached = get_transient($key);
    }

    return is_array($cached) ? $cached : null;
}

function ll_tools_flashcards_public_ajax_cache_set(array $args, array $rows): void {
    if (!ll_tools_flashcards_public_ajax_cache_enabled()) {
        return;
    }

    $key = ll_tools_flashcards_public_ajax_cache_key($args);
    $ttl = ll_tools_flashcards_public_ajax_cache_ttl();
    wp_cache_set($key, $rows, 'll_tools_flashcards', $ttl);
    set_transient($key, $rows, $ttl);
}

function ll_tools_flashcards_public_ajax_build_lock_ttl(): int {
    $ttl = (int) apply_filters('ll_tools_flashcards_public_ajax_build_lock_ttl', 20);
    return max(2, min(120, $ttl));
}

function ll_tools_flashcards_public_ajax_build_lock_key(array $args): string {
    return 'll_fc_ajax_build_' . md5(ll_tools_flashcards_public_ajax_cache_key($args));
}

function ll_tools_flashcards_public_ajax_acquire_build_lock(array $args): bool {
    if (!ll_tools_flashcards_public_ajax_cache_enabled()) {
        return true;
    }

    $key = ll_tools_flashcards_public_ajax_build_lock_key($args);
    $lease = ll_tools_public_ajax_acquire_client_lease(
        'll_fc_ajax_build_',
        $key,
        1,
        ll_tools_flashcards_public_ajax_build_lock_ttl()
    );
    if (empty($lease['acquired'])) {
        return false;
    }

    if (!empty($lease['option_name'])) {
        if (
            !isset($GLOBALS['ll_tools_flashcards_public_ajax_build_leases'])
            || !is_array($GLOBALS['ll_tools_flashcards_public_ajax_build_leases'])
        ) {
            $GLOBALS['ll_tools_flashcards_public_ajax_build_leases'] = [];
        }
        $GLOBALS['ll_tools_flashcards_public_ajax_build_leases'][$key] = $lease;
    }

    return true;
}

function ll_tools_flashcards_public_ajax_release_build_lock(array $args): void {
    $key = ll_tools_flashcards_public_ajax_build_lock_key($args);
    $leases = isset($GLOBALS['ll_tools_flashcards_public_ajax_build_leases'])
        && is_array($GLOBALS['ll_tools_flashcards_public_ajax_build_leases'])
        ? $GLOBALS['ll_tools_flashcards_public_ajax_build_leases']
        : [];
    if (!empty($leases[$key]) && is_array($leases[$key])) {
        ll_tools_public_ajax_release_client_lease($leases[$key]);
        unset($GLOBALS['ll_tools_flashcards_public_ajax_build_leases'][$key]);
    }
}

function ll_tools_flashcards_public_ajax_send_build_lock_response(): void {
    $retry_after = 1;
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'code' => 'cache_warming',
        'message' => __('Too many flashcard category requests. Please try again shortly.', 'll-tools-text-domain'),
        'retry_after' => $retry_after,
    ], 429);
}

function ll_tools_flashcards_public_ajax_throttle_config(): array {
    $defaults = [
        'window' => MINUTE_IN_SECONDS,
        'request_limit' => 60,
    ];
    $config = (array) apply_filters('ll_tools_flashcards_public_ajax_throttle_config', [
        'window' => apply_filters('ll_tools_flashcards_public_ajax_throttle_window', $defaults['window']),
        'request_limit' => apply_filters('ll_tools_flashcards_public_ajax_throttle_request_limit', $defaults['request_limit']),
    ]);

    return [
        'window' => max(10, (int) ($config['window'] ?? $defaults['window'])),
        'request_limit' => max(0, (int) ($config['request_limit'] ?? $defaults['request_limit'])),
    ];
}

function ll_tools_flashcards_public_ajax_client_identifier(): string {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? trim((string) wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    if ($ip === '') {
        $ip = 'unknown';
    }

    return substr(md5($ip), 0, 24);
}

function ll_tools_flashcards_public_ajax_throttle_key(string $identifier): string {
    return 'll_fc_ajax_throttle_' . substr(md5($identifier), 0, 24);
}

function ll_tools_flashcards_public_ajax_throttle_status(string $identifier = '', int $cost = 1): array {
    $config = ll_tools_flashcards_public_ajax_throttle_config();
    if ((int) ($config['request_limit'] ?? 0) <= 0) {
        return [
            'allowed' => true,
            'retry_after' => 0,
            'count' => 0,
            'limit' => 0,
        ];
    }

    if ($identifier === '') {
        $identifier = ll_tools_flashcards_public_ajax_client_identifier();
    }

    $window = max(10, (int) ($config['window'] ?? MINUTE_IN_SECONDS));
    $limit = max(1, (int) ($config['request_limit'] ?? 60));
    $cost = max(1, (int) apply_filters(
        'll_tools_flashcards_public_ajax_throttle_request_cost',
        $cost,
        $identifier
    ));

    return ll_tools_public_ajax_reserve_counter(
        'll_fc_ajax_throttle_',
        $identifier,
        $limit,
        $window,
        $cost
    );
}

function ll_tools_flashcards_payload_page_throttle_status(string $identifier = ''): array {
    if ($identifier === '') {
        $identifier = ll_tools_flashcards_public_ajax_client_identifier();
    }
    $window = max(10, min(300, (int) apply_filters(
        'll_tools_flashcards_payload_page_throttle_window',
        MINUTE_IN_SECONDS
    )));
    $limit = max(1, min(600, (int) apply_filters(
        'll_tools_flashcards_payload_page_throttle_request_limit',
        240
    )));

    return ll_tools_public_ajax_reserve_counter(
        'll_fc_payload_throttle_',
        $identifier,
        $limit,
        $window,
        1
    );
}

function ll_tools_flashcards_reset_payload_page_throttle(string $identifier = ''): void {
    if ($identifier === '') {
        $identifier = ll_tools_flashcards_public_ajax_client_identifier();
    }
    ll_tools_public_ajax_reset_counter('ll_fc_payload_throttle_', $identifier);
}

function ll_tools_flashcards_reset_public_ajax_throttle(string $identifier = ''): void {
    if ($identifier === '') {
        $identifier = ll_tools_flashcards_public_ajax_client_identifier();
    }

    ll_tools_public_ajax_reset_counter('ll_fc_ajax_throttle_', $identifier);
    // Clear the pre-atomic transient shape during the compatibility window.
    delete_transient(ll_tools_flashcards_public_ajax_throttle_key($identifier));
}

function ll_tools_flashcards_public_ajax_candidate_request_cost(int $candidate_count): int {
    $candidate_count = max(0, $candidate_count);
    $chunk_size = max(25, min(500, (int) apply_filters(
        'll_tools_flashcards_public_ajax_candidate_cost_chunk_size',
        100
    )));

    return max(1, (int) ceil(max(1, $candidate_count) / $chunk_size));
}

function ll_tools_flashcards_public_ajax_candidate_word_ids($value, int $limit): array {
    $limit = max(0, min(1000, $limit));
    if ($limit <= 0 || !function_exists('ll_tools_parse_request_id_list')) {
        return [];
    }

    if (is_array($value)) {
        // Normal clients send unique IDs. Bound raw array traversal as well as
        // the normalized result so duplicate-heavy payloads cannot force an
        // unbounded pre-admission scan.
        $value = array_slice($value, 0, $limit);
    } elseif (is_scalar($value)) {
        $max_bytes = max(1024, min(65536, $limit * 24));
        $value = substr((string) $value, 0, $max_bytes);
    } else {
        return [];
    }

    return ll_tools_parse_request_id_list($value, $limit);
}

function ll_tools_flashcards_public_ajax_client_inflight_limit(): int {
    return max(0, min(10, (int) apply_filters(
        'll_tools_flashcards_public_ajax_client_inflight_limit',
        2
    )));
}

function ll_tools_flashcards_public_ajax_client_inflight_ttl(): int {
    return max(5, min(120, (int) apply_filters(
        'll_tools_flashcards_public_ajax_client_inflight_ttl',
        30
    )));
}

function ll_tools_flashcards_public_ajax_acquire_client_inflight(): array {
    return ll_tools_public_ajax_acquire_client_lease(
        'll_fc_ajax_inflight_',
        ll_tools_flashcards_public_ajax_client_identifier(),
        ll_tools_flashcards_public_ajax_client_inflight_limit(),
        ll_tools_flashcards_public_ajax_client_inflight_ttl()
    );
}

function ll_tools_flashcards_public_ajax_reset_client_inflight(string $identifier = ''): void {
    if ($identifier === '') {
        $identifier = ll_tools_flashcards_public_ajax_client_identifier();
    }

    ll_tools_public_ajax_reset_client_leases('ll_fc_ajax_inflight_', $identifier);
}

function ll_tools_flashcards_public_ajax_release_client_inflight(array &$lease): void {
    if (!empty($lease['option_name'])) {
        ll_tools_public_ajax_release_client_lease($lease);
    }
    $lease = [
        'acquired' => true,
        'retry_after' => 0,
    ];
}

function ll_tools_flashcards_public_ajax_send_client_busy_response(array $lease): void {
    $retry_after = max(1, min(2, (int) ($lease['retry_after'] ?? 1)));
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'code' => 'cache_warming',
        'message' => __('Lesson words are still being prepared. Please try again in a moment.', 'll-tools-text-domain'),
        'retry_after' => $retry_after,
    ], 429);
}

function ll_tools_flashcards_public_ajax_send_throttle_response(array $status): void {
    $retry_after = max(1, (int) ($status['retry_after'] ?? 1));
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'code' => 'rate_limited',
        'message' => __('Too many flashcard category requests. Please try again shortly.', 'll-tools-text-domain'),
        'retry_after' => $retry_after,
    ], 429);
}

function ll_tools_flashcards_send_public_ajax_cache_header(string $status): void {
    if (!headers_sent()) {
        header('X-LL-Flashcard-Ajax-Cache: ' . strtoupper($status));
    }
}

function ll_tools_flashcards_public_ajax_bool_value($value): bool {
    if (is_bool($value)) {
        return $value;
    }

    if (is_numeric($value)) {
        return ((int) $value) !== 0;
    }

    $normalized = strtolower(trim(is_scalar($value) ? (string) wp_unslash($value) : ''));
    return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
}

function ll_tools_flashcards_public_ajax_option_pool_limit($value): int {
    $requested = is_scalar($value) ? absint(wp_unslash($value)) : 0;
    $default = (int) apply_filters('ll_tools_flashcards_public_ajax_option_pool_limit', 12);
    $limit = $requested > 0 ? $requested : $default;
    return max(0, min(50, $limit));
}

function ll_tools_flashcards_public_ajax_option_pool_word_ids(WP_Term $term, array $wordset_ids, array $exclude_word_ids, int $limit, array $base_config): array {
    $limit = max(0, min(50, $limit));
    if ($limit <= 0) {
        return [];
    }

    $exclude_word_ids = array_values(array_unique(array_filter(array_map('intval', $exclude_word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    $wordset_terms = array_values(array_filter(array_map('intval', $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    }));
    if (!empty($wordset_terms) && function_exists('ll_tools_filter_viewable_wordset_ids')) {
        $wordset_terms = ll_tools_filter_viewable_wordset_ids($wordset_terms, (int) get_current_user_id());
        if (empty($wordset_terms)) {
            return [];
        }
    }

    if (function_exists('ll_tools_get_word_category_query_context')) {
        $category_context = ll_tools_get_word_category_query_context($term);
    } else {
        $category_context = [
            'query_field' => 'term_id',
            'query_terms' => [(int) $term->term_id],
            'term' => $term,
        ];
    }
    if (function_exists('ll_tools_remap_word_category_query_context_for_wordset')) {
        $category_context = ll_tools_remap_word_category_query_context_for_wordset($category_context, $wordset_terms);
    }

    $tax_query = [[
        'taxonomy' => 'word-category',
        'field' => (string) ($category_context['query_field'] ?? 'term_id'),
        'terms' => $category_context['query_terms'] ?? [(int) $term->term_id],
        'include_children' => false,
    ]];
    if (!empty($wordset_terms)) {
        $tax_query[] = [
            'taxonomy' => 'wordset',
            'field' => 'term_id',
            'terms' => $wordset_terms,
        ];
        $tax_query['relation'] = 'AND';
    }

    // The first raw posts in a category are not necessarily quiz-eligible. Scan
    // a larger but strictly capped window, then project those IDs through the
    // canonical eligibility path before adding them to the public payload.
    $scan_limit = max($limit, min(200, (int) apply_filters(
        'll_tools_flashcards_public_ajax_option_pool_scan_limit',
        max(50, $limit * 4),
        $limit,
        (int) $term->term_id,
        $wordset_terms
    )));
    $args = [
        'post_type' => 'words',
        'post_status' => 'publish',
        'posts_per_page' => $scan_limit,
        'fields' => 'ids',
        'orderby' => 'ID',
        'order' => 'ASC',
        'no_found_rows' => true,
        'suppress_filters' => true,
        'cache_results' => false,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'tax_query' => $tax_query,
    ];
    if (!empty($exclude_word_ids)) {
        $args['post__not_in'] = $exclude_word_ids;
    }

    $query = new WP_Query($args);
    $raw_word_ids = array_values(array_unique(array_filter(array_map('intval', (array) $query->posts), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($raw_word_ids)) {
        return [];
    }

    $eligible_word_ids = [];
    $seen_eligible_word_ids = [];
    foreach (array_chunk($raw_word_ids, 50) as $raw_word_id_chunk) {
        $projection_config = $base_config;
        $projection_config['__skip_quiz_config_merge'] = true;
        $projection_config['__candidate_word_ids'] = $raw_word_id_chunk;
        $projection_config['__eligibility_projection'] = true;
        $projection_config['__skip_image_similarity_pairs'] = true;

        $projection_complete = true;
        $rows = ll_get_words_by_category(
            $term,
            (string) ($base_config['option_type'] ?? 'image'),
            $wordset_terms,
            $projection_config,
            $projection_complete
        );
        if (!$projection_complete) {
            return [];
        }

        $raw_word_lookup = array_fill_keys(array_map('intval', $raw_word_id_chunk), true);
        $eligible_raw_word_lookup = [];
        foreach ((array) $rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            // Prompt-card projections use the prompt-card post as the row ID,
            // while the bounded candidate contract remains keyed by its canonical
            // answer/progress word. Preserve that canonical ID so the subsequent
            // payload materialization can recreate the playable prompt-card row.
            foreach (['id', 'answer_word_id', 'progress_word_id'] as $row_id_key) {
                $eligible_raw_word_id = (int) ($row[$row_id_key] ?? 0);
                if ($eligible_raw_word_id > 0 && isset($raw_word_lookup[$eligible_raw_word_id])) {
                    $eligible_raw_word_lookup[$eligible_raw_word_id] = true;
                }
            }
        }

        foreach ($raw_word_id_chunk as $word_id) {
            $word_id = (int) $word_id;
            if (
                $word_id <= 0
                || !isset($eligible_raw_word_lookup[$word_id])
                || isset($seen_eligible_word_ids[$word_id])
            ) {
                continue;
            }
            $eligible_word_ids[] = $word_id;
            $seen_eligible_word_ids[$word_id] = true;
            if (count($eligible_word_ids) >= $limit) {
                break 2;
            }
        }
    }

    return $eligible_word_ids;
}

function ll_tools_flashcards_public_ajax_row_option_identity(array $row): int {
    $answer_word_id = (int) ($row['answer_word_id'] ?? 0);
    return $answer_word_id > 0
        ? $answer_word_id
        : max(0, (int) ($row['id'] ?? 0));
}

function ll_tools_flashcards_public_ajax_normalize_option_text($value): string {
    $value = trim(is_scalar($value) ? (string) $value : '');
    if ($value === '') {
        return '';
    }

    // Match the browser's Turkish-aware comparison so dotted/dotless I does
    // not turn a duplicate rendered label into an apparent fallback option.
    $value = strtr($value, [
        'I' => 'ı',
        'İ' => 'i',
    ]);
    $value = function_exists('mb_strtolower')
        ? mb_strtolower($value, 'UTF-8')
        : strtolower($value);

    return str_replace("\u{0307}", '', $value);
}

function ll_tools_flashcards_public_ajax_rows_have_minimum_options(
    array $rows,
    array $candidate_word_ids,
    array $base_config
): bool {
    $option_id_lookup = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $support_roles = array_values(array_filter(array_map(static function ($role): string {
            return trim((string) $role);
        }, (array) ($row['prompt_card_support_roles'] ?? []))));
        if (
            !empty($row['is_prompt_card_prompt_image_support'])
            || (
                in_array('prompt', $support_roles, true)
                && !in_array('correct', $support_roles, true)
            )
        ) {
            continue;
        }
        $option_id = ll_tools_flashcards_public_ajax_row_option_identity($row);
        if ($option_id > 0) {
            $option_id_lookup[$option_id] = true;
        }
    }
    if (count($option_id_lookup) >= 2) {
        return true;
    }

    $option_type = strtolower(trim((string) ($base_config['option_type'] ?? '')));
    if (!in_array($option_type, ['text', 'text_title', 'text_translation'], true)) {
        return false;
    }

    $candidate_lookup = array_fill_keys(array_values(array_filter(array_map(
        'intval',
        $candidate_word_ids
    ), static function (int $word_id): bool {
        return $word_id > 0;
    })), true);
    if (empty($candidate_lookup)) {
        return false;
    }

    $target_count = 0;
    foreach ($rows as $row) {
        if (!is_array($row) || !empty($row['is_prompt_card_support_only'])) {
            continue;
        }
        $matches_candidate = false;
        foreach (['id', 'answer_word_id', 'progress_word_id'] as $word_id_key) {
            $word_id = (int) ($row[$word_id_key] ?? 0);
            if ($word_id > 0 && isset($candidate_lookup[$word_id])) {
                $matches_candidate = true;
                break;
            }
        }
        if (!$matches_candidate) {
            continue;
        }

        $target_count++;
        $rendered_text_lookup = [];
        foreach (['title', 'label'] as $text_key) {
            $normalized = ll_tools_flashcards_public_ajax_normalize_option_text(
                $row[$text_key] ?? ''
            );
            if ($normalized !== '') {
                $rendered_text_lookup[$normalized] = true;
            }
        }
        if ($option_type === 'text_translation') {
            $translation_values = [$row['translation'] ?? ''];
            foreach ((array) ($row['recording_translations_by_type'] ?? []) as $translation) {
                $translation_values[] = $translation;
            }
            foreach ((array) ($row['audio_files'] ?? []) as $audio_file) {
                if (is_array($audio_file)) {
                    $translation_values[] = $audio_file['recording_translation'] ?? '';
                }
            }
            foreach ($translation_values as $translation) {
                $normalized = ll_tools_flashcards_public_ajax_normalize_option_text($translation);
                if ($normalized !== '') {
                    $rendered_text_lookup[$normalized] = true;
                }
            }
        }

        $has_usable_text_fallback = false;
        foreach ((array) ($row['specific_wrong_answer_texts'] ?? []) as $wrong_text) {
            $normalized = ll_tools_flashcards_public_ajax_normalize_option_text($wrong_text);
            if ($normalized !== '' && !isset($rendered_text_lookup[$normalized])) {
                $has_usable_text_fallback = true;
                break;
            }
        }
        if (!$has_usable_text_fallback) {
            return false;
        }
    }

    return $target_count > 0;
}

function ll_tools_flashcards_public_ajax_row_exclusion_ids(array $rows, array $seed_ids = []): array {
    $lookup = [];
    foreach ($seed_ids as $seed_id) {
        $seed_id = (int) $seed_id;
        if ($seed_id > 0) {
            $lookup[$seed_id] = true;
        }
    }
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        foreach (['id', 'answer_word_id', 'progress_word_id'] as $word_id_key) {
            $word_id = (int) ($row[$word_id_key] ?? 0);
            if ($word_id > 0) {
                $lookup[$word_id] = true;
            }
        }
    }

    return array_map('intval', array_keys($lookup));
}

function ll_tools_flashcards_public_ajax_merge_option_rows(array $rows, array $option_rows): array {
    $seen = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $row_id = (int) ($row['id'] ?? 0);
        if ($row_id > 0) {
            $seen[(!empty($row['is_prompt_card']) ? 'prompt:' : 'word:') . $row_id] = true;
        }
    }
    foreach ($option_rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $row_id = (int) ($row['id'] ?? 0);
        if ($row_id <= 0) {
            continue;
        }
        $key = (!empty($row['is_prompt_card']) ? 'prompt:' : 'word:') . $row_id;
        if (isset($seen[$key])) {
            continue;
        }
        $rows[] = $row;
        $seen[$key] = true;
    }

    return $rows;
}

function ll_tools_flashcards_public_ajax_cache_args(WP_Term $term, array $wordset_ids, bool $wordset_fallback, array $base_config, array $candidate_word_ids = [], bool $include_option_pool = false, int $option_pool_limit = 0): array {
    $public_wordset_ids = array_values(array_filter(array_map('intval', $wordset_ids), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    }));
    sort($public_wordset_ids, SORT_NUMERIC);

    $args = [
        'wordset_ids' => $public_wordset_ids,
        'wordset_fallback' => $wordset_fallback,
        'prompt_type' => (string) ($base_config['prompt_type'] ?? ''),
        'option_type' => (string) ($base_config['option_type'] ?? ''),
        'use_titles' => !empty($base_config['use_titles']),
        'term_id' => (int) $term->term_id,
        'term_slug' => (string) $term->slug,
        'payload_conflict_schema' => 5,
        'quiz_config' => $base_config,
    ];

    if (!empty($candidate_word_ids)) {
        $args['candidate_word_ids'] = array_values(array_map('intval', $candidate_word_ids));
    }
    if ($include_option_pool) {
        $args['include_option_pool'] = true;
        $args['option_pool_limit'] = max(0, min(50, $option_pool_limit));
    }

    return $args;
}

/**
 * Send a stable HTTP mapping for materializer/read errors.
 */
function ll_tools_flashcards_send_payload_page_error(WP_Error $error, array $context = []): void {
    $code = (string) $error->get_error_code();
    $data = $error->get_error_data();
    $data = is_array($data) ? $data : [];
    if ($code === 'flashcard_payload_warming') {
        $retry_after = max(1, min(10, (int) ($data['retry_after'] ?? 1)));
        if (!headers_sent()) {
            header('Retry-After: ' . $retry_after);
        }
        ll_tools_flashcards_send_public_ajax_cache_header('WARMING');
        $response = [
            'code' => 'cache_warming',
            'message' => __('Preparing flashcard data. Please wait a moment.', 'll-tools-text-domain'),
            'retry_after' => $retry_after,
        ];
        if ((string) ($context['reason'] ?? '') === 'option_pool_materializing') {
            $response['reason'] = 'option_pool_materializing';
        }
        wp_send_json_error($response, 429);
    }
    if ($code === 'stale_flashcard_payload_cursor') {
        wp_send_json_error([
            'code' => 'restart_required',
            'message' => __('Flashcard data changed. Please restart the quiz.', 'll-tools-text-domain'),
        ], 409);
    }
    if ($code === 'invalid_flashcard_payload_cursor') {
        wp_send_json_error([
            'code' => 'invalid_cursor',
            'message' => __('Invalid flashcard page cursor.', 'll-tools-text-domain'),
        ], 400);
    }

    $status = max(400, min(503, (int) ($data['status'] ?? 503)));
    wp_send_json_error([
        'code' => $code !== '' ? $code : 'flashcard_payload_unavailable',
        'message' => $error->get_error_message() !== ''
            ? $error->get_error_message()
            : __('Flashcard data is temporarily unavailable.', 'll-tools-text-domain'),
    ], $status);
}

/**
 * Fail a public flashcard read closed when an underlying source was incomplete.
 */
function ll_tools_flashcards_send_source_incomplete_error(string $message = ''): void {
    $retry_after = 2;
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }
    ll_tools_flashcards_send_public_ajax_cache_header('BYPASS');
    wp_send_json_error([
        'code' => 'source_incomplete',
        'message' => $message !== ''
            ? $message
            : __('Flashcard data is temporarily unavailable.', 'll-tools-text-domain'),
        'retry_after' => $retry_after,
    ], 503);
}

/**
 * Keep AJAX materialization on the locale that rendered the front-end page.
 *
 * @return string|WP_Error
 */
function ll_tools_flashcards_payload_page_request_locale(array $request) {
    $site_locale = (string) get_option('WPLANG', '');
    if ($site_locale === '') {
        $site_locale = 'en_US';
    }
    $requested = isset($request['locale'])
        ? (string) wp_unslash($request['locale'])
        : $site_locale;
    $requested = function_exists('ll_tools_flashcard_payload_normalize_locale')
        ? ll_tools_flashcard_payload_normalize_locale($requested)
        : preg_replace('/[^A-Za-z0-9_-]/', '', $requested);
    $allowed = [
        $site_locale,
        get_locale(),
        function_exists('determine_locale') ? determine_locale() : '',
        is_user_logged_in() && function_exists('get_user_locale')
            ? get_user_locale(get_current_user_id())
            : '',
        'en_US',
    ];
    if (function_exists('get_available_languages')) {
        $allowed = array_merge($allowed, (array) get_available_languages());
    }
    if (function_exists('ll_tools_get_plugin_locales')) {
        $allowed = array_merge($allowed, (array) ll_tools_get_plugin_locales());
    }
    $allowed = array_values(array_unique(array_filter(array_map(
        static function ($locale): string {
            return function_exists('ll_tools_flashcard_payload_normalize_locale')
                ? ll_tools_flashcard_payload_normalize_locale($locale)
                : preg_replace('/[^A-Za-z0-9_-]/', '', (string) $locale);
        },
        $allowed
    ))));
    if (!in_array($requested, $allowed, true)) {
        return new WP_Error(
            'invalid_flashcard_payload_locale',
            __('Invalid flashcard locale.', 'll-tools-text-domain'),
            ['status' => 400]
        );
    }

    return $requested;
}

/**
 * Resolve the canonical, cardinality-bounded materializer scope for a request.
 *
 * @return array{term:WP_Term,wordset_ids:int[],config:array,scope:array}|WP_Error
 */
function ll_tools_flashcards_resolve_payload_page_scope(array $request) {
    $request_locale = ll_tools_flashcards_payload_page_request_locale($request);
    if (is_wp_error($request_locale)) {
        return $request_locale;
    }
    $category = isset($request['category'])
        ? ll_tools_flashcards_public_ajax_request_value($request['category'])
        : '';
    $category_slug = isset($request['category_slug'])
        ? ll_tools_flashcards_public_ajax_slug_value($request['category_slug'])
        : '';
    $category_id = isset($request['category_id']) ? max(0, (int) $request['category_id']) : 0;
    if ($category === '' && $category_slug === '' && $category_id <= 0) {
        return new WP_Error(
            'invalid_category',
            __('Invalid category.', 'll-tools-text-domain'),
            ['status' => 400]
        );
    }

    $wordset_spec = isset($request['wordset'])
        ? ll_tools_flashcards_public_ajax_request_value($request['wordset'], 120)
        : '';
    $wordset_fallback = isset($request['wordset_fallback'])
        ? (wp_unslash((string) $request['wordset_fallback']) !== '0')
        : true;
    $wordset_resolution_complete = true;
    $requested_wordset_ids = [];
    $wordset_ids = ll_flashcards_resolve_wordset_ids(
        $wordset_spec,
        $wordset_fallback,
        $wordset_resolution_complete,
        $requested_wordset_ids
    );
    $wordset_ids = array_values(array_unique(array_filter(array_map(
        'intval',
        (array) $wordset_ids
    ), static function (int $wordset_id): bool {
        return $wordset_id > 0;
    })));
    if (!$wordset_resolution_complete) {
        return new WP_Error(
            'source_incomplete',
            __('Flashcard data is temporarily unavailable.', 'll-tools-text-domain'),
            ['status' => 503]
        );
    }
    if (
        (!empty($requested_wordset_ids) && empty($wordset_ids))
        || ($wordset_spec !== '' && empty($wordset_ids))
    ) {
        return new WP_Error(
            'invalid_wordset',
            __('Invalid wordset.', 'll-tools-text-domain'),
            ['status' => 404]
        );
    }

    $term = null;
    if ($category_id > 0) {
        $candidate = get_term($category_id, 'word-category');
        if ($candidate instanceof WP_Term) {
            $term = $candidate;
        }
    }
    if (!($term instanceof WP_Term) && $category_slug !== '' && function_exists('ll_tools_resolve_word_category_term')) {
        $term = ll_tools_resolve_word_category_term($category_slug);
    }
    if (!($term instanceof WP_Term) && $category !== '' && function_exists('ll_tools_resolve_word_category_term')) {
        $term = ll_tools_resolve_word_category_term($category);
    }
    if (!($term instanceof WP_Term)) {
        return new WP_Error(
            'invalid_category',
            __('Invalid category.', 'll-tools-text-domain'),
            ['status' => 404]
        );
    }
    if (
        (function_exists('ll_tools_user_can_view_category') && !ll_tools_user_can_view_category($term))
        || !ll_tools_child_profile_can_load_quiz_category((int) $term->term_id, $wordset_ids)
    ) {
        return new WP_Error(
            'flashcard_payload_forbidden',
            __('You do not have permission to view this flashcard content.', 'll-tools-text-domain'),
            ['status' => 403]
        );
    }

    $restore_locale = ll_tools_flashcard_payload_enter_locale($request_locale);
    if (is_wp_error($restore_locale)) {
        return $restore_locale;
    }
    try {
        $config = ll_tools_get_category_quiz_config($term);
        if (function_exists('ll_tools_apply_wordset_quiz_presentation_overrides')) {
            $config = ll_tools_apply_wordset_quiz_presentation_overrides(
                (array) $config,
                $wordset_ids
            );
        }
        $requested_prompt_type = isset($request['prompt_type'])
            ? ll_tools_flashcards_public_ajax_slug_value($request['prompt_type'], 60)
            : '';
        $requested_option_type = isset($request['option_type'])
            ? ll_tools_flashcards_public_ajax_slug_value($request['option_type'], 60)
            : '';
        $requested_display_mode = isset($request['display_mode'])
            ? ll_tools_flashcards_public_ajax_slug_value($request['display_mode'], 60)
            : '';
        $normalized_prompt_type = ll_tools_normalize_quiz_prompt_type(
            $requested_prompt_type !== ''
                ? $requested_prompt_type
                : (string) ($config['prompt_type'] ?? 'audio'),
            !empty($config['use_titles'])
        );
        $option_override = $requested_option_type !== ''
            ? $requested_option_type
            : $requested_display_mode;
        $config['prompt_type'] = $normalized_prompt_type;
        $config['option_type'] = ll_tools_normalize_quiz_option_type(
            $option_override !== ''
                ? $option_override
                : (string) ($config['option_type'] ?? 'image'),
            !empty($config['use_titles']),
            $normalized_prompt_type
        );
        $config = function_exists('ll_tools_flashcard_payload_normalize_config')
            ? ll_tools_flashcard_payload_normalize_config((array) $config)
            : (array) $config;
        $scope = function_exists('ll_tools_flashcard_payload_build_scope')
            ? ll_tools_flashcard_payload_build_scope($term, $wordset_ids, $config)
            : new WP_Error('flashcard_payload_unavailable');
    } finally {
        $restore_locale();
    }
    if (is_wp_error($scope)) {
        return $scope;
    }

    return [
        'term' => $term,
        'wordset_ids' => $wordset_ids,
        'config' => $config,
        'scope' => $scope,
    ];
}

/**
 * Versioned, immutable page reader used by current flashcard clients.
 */
function ll_get_flashcard_payload_page_ajax(): void {
    if (!is_user_logged_in()) {
        $throttle_status = ll_tools_flashcards_payload_page_throttle_status();
        if (empty($throttle_status['allowed'])) {
            ll_tools_flashcards_public_ajax_send_throttle_response($throttle_status);
        }
    }

    $client_lease = [
        'acquired' => true,
        'retry_after' => 0,
    ];
    if (!is_user_logged_in()) {
        $client_lease = ll_tools_flashcards_public_ajax_acquire_client_inflight();
        if (empty($client_lease['acquired'])) {
            ll_tools_flashcards_public_ajax_send_client_busy_response($client_lease);
        }
    }
    $resolved = ll_tools_flashcards_resolve_payload_page_scope($_POST);
    if (is_wp_error($resolved)) {
        ll_tools_flashcards_public_ajax_release_client_inflight($client_lease);
        ll_tools_flashcards_send_payload_page_error($resolved);
    }

    $cursor = isset($_POST['cursor'])
        ? substr(trim((string) wp_unslash($_POST['cursor'])), 0, 2048)
        : '';
    $page_size = isset($_POST['page_size'])
        ? max(10, min(200, (int) $_POST['page_size']))
        : 200;
    try {
        $sample_seed = isset($_POST['sample_seed']) && is_string($_POST['sample_seed']) ? wp_unslash($_POST['sample_seed']) : '';
        $sample_limit_complete = true;
        $sample_limit = ll_tools_get_quiz_question_limit($resolved['term'], $sample_limit_complete);
        if (array_key_exists('sample_seed', $_POST) && !preg_match('/^[a-f0-9]{32}$/D', $sample_seed)) {
            $page = new WP_Error('invalid_quiz_sample', __('Invalid request.', 'll-tools-text-domain'), ['status' => 400]);
        } elseif (!$sample_limit_complete) {
            $page = new WP_Error('flashcard_payload_read_failed');
        } elseif ($sample_seed !== '' && $sample_limit > 0) {
            $page = ll_tools_quiz_sample_read_page((array) $resolved['scope'], $sample_limit, $sample_seed, $cursor);
        } else {
            $page = ll_tools_flashcard_payload_read_page((array) $resolved['scope'], $cursor, $page_size);
        }
        if (is_wp_error($page)) {
            ll_tools_flashcards_public_ajax_release_client_inflight($client_lease);
            ll_tools_flashcards_send_payload_page_error($page);
        }

        $rows = isset($page['rows']) && is_array($page['rows'])
            ? $page['rows']
            : [];
        $page['rows'] = ll_tools_add_self_check_references(
            ll_tools_flashcards_prepare_client_rows($rows, $resolved['wordset_ids'], $resolved['term'], $resolved['config'])
        );
        $page['rows'] = ll_tools_simple_quiz_picture_rows($page['rows'], $resolved['wordset_ids'], (int) $resolved['term']->term_id);
    } finally {
        ll_tools_flashcards_public_ajax_release_client_inflight($client_lease);
    }

    ll_tools_flashcards_send_public_ajax_cache_header('MATERIALIZED');
    wp_send_json_success($page);
}

function ll_get_words_by_category_ajax() {
    $category = isset($_POST['category']) ? ll_tools_flashcards_public_ajax_request_value($_POST['category']) : '';
    $category_slug = isset($_POST['category_slug']) ? ll_tools_flashcards_public_ajax_slug_value($_POST['category_slug']) : '';
    $display_mode = isset($_POST['display_mode']) ? ll_tools_flashcards_public_ajax_slug_value($_POST['display_mode'], 60) : 'image';
    if ($display_mode === '') {
        $display_mode = 'image';
    }
    $wordset_spec = isset($_POST['wordset']) ? ll_tools_flashcards_public_ajax_request_value($_POST['wordset'], 120) : '';
    $wordset_fallback = isset($_POST['wordset_fallback']) ? (wp_unslash((string) $_POST['wordset_fallback']) !== '0') : true;
    $prompt_type = isset($_POST['prompt_type']) ? ll_tools_flashcards_public_ajax_slug_value($_POST['prompt_type'], 60) : '';
    $option_type = isset($_POST['option_type']) ? ll_tools_flashcards_public_ajax_slug_value($_POST['option_type'], 60) : '';
    $candidate_word_limit = max(0, min(1000, (int) apply_filters(
        'll_tools_flashcards_public_ajax_candidate_word_id_limit',
        1000
    )));
    $candidate_word_ids = isset($_POST['candidate_word_ids'])
        ? ll_tools_flashcards_public_ajax_candidate_word_ids($_POST['candidate_word_ids'], $candidate_word_limit)
        : [];
    if ($candidate_word_ids && ll_tools_child_profile_age_range() !== '') {
        $candidate_word_ids = ll_tools_child_profile_filter_word_ids($candidate_word_ids, null, $candidate_scope_complete);
        if (!$candidate_scope_complete) {
            ll_tools_flashcards_send_source_incomplete_error();
        }
        if (!$candidate_word_ids) {
            wp_send_json_success([]);
        }
    }
    $include_option_pool = !empty($candidate_word_ids)
        && isset($_POST['include_option_pool'])
        && ll_tools_flashcards_public_ajax_bool_value($_POST['include_option_pool']);
    $option_pool_limit = $include_option_pool
        ? ll_tools_flashcards_public_ajax_option_pool_limit($_POST['option_pool_limit'] ?? null)
        : 0;

    if (!$category && !$category_slug) { wp_send_json_error(__('Invalid category.', 'll-tools-text-domain')); }

    $wordset_resolution_complete = true;
    $requested_wordset_ids = [];
    $wordset_ids = ll_flashcards_resolve_wordset_ids(
        $wordset_spec,
        $wordset_fallback,
        $wordset_resolution_complete,
        $requested_wordset_ids
    );
    if (!$wordset_resolution_complete) {
        ll_tools_flashcards_send_source_incomplete_error();
    }
    if (
        (!empty($requested_wordset_ids) && empty($wordset_ids))
        || ($wordset_spec !== '' && empty($wordset_ids))
    ) {
        wp_send_json_success([]);
    }

    $term = null;
    $category_resolution_complete = true;
    if ($category_slug !== '' && function_exists('ll_tools_resolve_word_category_term')) {
        $term = ll_tools_resolve_word_category_term($category_slug, $category_resolution_complete);
    }
    if (
        $category_resolution_complete
        && !($term instanceof WP_Term)
        && $category !== ''
        && function_exists('ll_tools_resolve_word_category_term')
    ) {
        $term = ll_tools_resolve_word_category_term($category, $category_resolution_complete);
    }
    if (!$category_resolution_complete) {
        ll_tools_flashcards_send_source_incomplete_error();
    }

    if ($term instanceof WP_Term && function_exists('ll_tools_user_can_view_category')) {
        $visibility_complete = true;
        $can_view_category = ll_tools_user_can_view_category($term, 0, $visibility_complete);
        if (!$visibility_complete) {
            ll_tools_flashcards_send_source_incomplete_error();
        }
        if (!$can_view_category || !ll_tools_child_profile_can_load_quiz_category((int) $term->term_id, $wordset_ids)) {
            wp_send_json_success([]);
        }
    }

    if (!($term instanceof WP_Term)) {
        ll_tools_flashcards_send_public_ajax_cache_header('BYPASS');
        wp_send_json_success([]);
    }

    $meta_config = ($term instanceof WP_Term) ? ll_tools_get_category_quiz_config($term) : [];
    if (function_exists('ll_tools_apply_wordset_quiz_presentation_overrides')) {
        $meta_config = ll_tools_apply_wordset_quiz_presentation_overrides((array) $meta_config, $wordset_ids);
    }
    $normalized_prompt_type = ll_tools_normalize_quiz_prompt_type(
        $prompt_type ?: ($meta_config['prompt_type'] ?? 'audio'),
        !empty($meta_config['use_titles'])
    );
    $base_config = [
        'prompt_type' => $normalized_prompt_type,
        'option_type' => ll_tools_normalize_quiz_option_type(
            $option_type ?: $display_mode,
            !empty($meta_config['use_titles']),
            $normalized_prompt_type
        ),
    ];
    if (!empty($meta_config)) {
        $base_config = array_merge($meta_config, $base_config);
    }
    $public_cache_args = ll_tools_flashcards_public_ajax_cache_args(
        $term,
        $wordset_ids,
        $wordset_fallback,
        $base_config,
        $candidate_word_ids,
        $include_option_pool,
        $option_pool_limit
    );
    $cached_words = ll_tools_flashcards_public_ajax_cache_get($public_cache_args);
    if (is_array($cached_words)) {
        ll_tools_flashcards_send_public_ajax_cache_header('HIT');
        wp_send_json_success(ll_tools_add_self_check_references(
            ll_tools_simple_quiz_picture_rows($cached_words, $wordset_ids, (int) $term->term_id)
        ));
    }

    if (!is_user_logged_in()) {
        $throttle_status = ll_tools_flashcards_public_ajax_throttle_status(
            '',
            ll_tools_flashcards_public_ajax_candidate_request_cost(count($candidate_word_ids))
        );
        if (empty($throttle_status['allowed'])) {
            ll_tools_flashcards_public_ajax_send_throttle_response($throttle_status);
        }
    }

    $public_client_lease = [
        'acquired' => true,
        'retry_after' => 0,
    ];
    if (!is_user_logged_in()) {
        $public_client_lease = ll_tools_flashcards_public_ajax_acquire_client_inflight();
        if (empty($public_client_lease['acquired'])) {
            ll_tools_flashcards_send_public_ajax_cache_header('BUSY');
            ll_tools_flashcards_public_ajax_send_client_busy_response($public_client_lease);
        }
    }

    $public_cache_build_lock_acquired = false;
    if (!is_user_logged_in()) {
        $public_cache_build_lock_acquired = ll_tools_flashcards_public_ajax_acquire_build_lock($public_cache_args);
        if (!$public_cache_build_lock_acquired) {
            if (!empty($public_client_lease['option_name'])) {
                ll_tools_public_ajax_release_client_lease($public_client_lease);
                $public_client_lease = [
                    'acquired' => true,
                    'retry_after' => 0,
                ];
            }
            ll_tools_flashcards_send_public_ajax_cache_header('WARMING');
            ll_tools_flashcards_public_ajax_send_build_lock_response();
        }

        $cached_words = ll_tools_flashcards_public_ajax_cache_get($public_cache_args);
        if (is_array($cached_words)) {
            ll_tools_flashcards_public_ajax_release_build_lock($public_cache_args);
            $public_cache_build_lock_acquired = false;
            if (!empty($public_client_lease['option_name'])) {
                ll_tools_public_ajax_release_client_lease($public_client_lease);
                $public_client_lease = [
                    'acquired' => true,
                    'retry_after' => 0,
                ];
            }
            ll_tools_flashcards_send_public_ajax_cache_header('WAIT_HIT');
            wp_send_json_success(ll_tools_add_self_check_references(
                ll_tools_simple_quiz_picture_rows($cached_words, $wordset_ids, (int) $term->term_id)
            ));
        }
    }

    try {
        $effective_candidate_word_ids = $candidate_word_ids;
        if ($include_option_pool && $option_pool_limit > 0) {
            $option_pool_word_ids = ll_tools_flashcards_public_ajax_option_pool_word_ids(
                $term,
                $wordset_ids,
                $candidate_word_ids,
                $option_pool_limit,
                $base_config
            );
            if (!empty($option_pool_word_ids)) {
                $seen_candidate_word_ids = array_fill_keys(array_map('intval', $effective_candidate_word_ids), true);
                foreach ($option_pool_word_ids as $option_pool_word_id) {
                    $option_pool_word_id = (int) $option_pool_word_id;
                    if ($option_pool_word_id <= 0 || isset($seen_candidate_word_ids[$option_pool_word_id])) {
                        continue;
                    }
                    $effective_candidate_word_ids[] = $option_pool_word_id;
                    $seen_candidate_word_ids[$option_pool_word_id] = true;
                }
            }
        }
        if (!empty($effective_candidate_word_ids)) {
            $base_config['__candidate_word_ids'] = $effective_candidate_word_ids;
            // Candidate/session reads are already bounded; carry image hashes so
            // the client can compare only the handful of proposed options.
            $base_config['__skip_image_similarity_pairs'] = true;
        }

        $category_ref = $term instanceof WP_Term
            ? $term
            : ($category_slug !== '' ? $category_slug : $category);
        if (empty($effective_candidate_word_ids) && function_exists('ll_tools_flashcard_payload_read_page')) {
            $canonical_config = ll_tools_flashcard_payload_normalize_config((array) $base_config);
            $scope = ll_tools_flashcard_payload_build_scope(
                $term,
                $wordset_ids,
                $canonical_config
            );
            if (is_wp_error($scope)) {
                ll_tools_flashcards_public_ajax_release_client_inflight($public_client_lease);
                if ($public_cache_build_lock_acquired) {
                    ll_tools_flashcards_public_ajax_release_build_lock($public_cache_args);
                    $public_cache_build_lock_acquired = false;
                }
                ll_tools_flashcards_send_payload_page_error($scope);
            }
            $legacy_page = ll_tools_flashcard_payload_read_page($scope, '', 200);
            if (is_wp_error($legacy_page)) {
                ll_tools_flashcards_public_ajax_release_client_inflight($public_client_lease);
                if ($public_cache_build_lock_acquired) {
                    ll_tools_flashcards_public_ajax_release_build_lock($public_cache_args);
                    $public_cache_build_lock_acquired = false;
                }
                ll_tools_flashcards_send_payload_page_error($legacy_page);
            }
            if (empty($legacy_page['complete'])) {
                ll_tools_flashcards_public_ajax_release_client_inflight($public_client_lease);
                if ($public_cache_build_lock_acquired) {
                    ll_tools_flashcards_public_ajax_release_build_lock($public_cache_args);
                    $public_cache_build_lock_acquired = false;
                }
                wp_send_json_error([
                    'code' => 'paged_payload_required',
                    'message' => __('This flashcard category must be loaded in pages. Please refresh the page.', 'll-tools-text-domain'),
                ], 409);
            }
            $words = isset($legacy_page['rows']) && is_array($legacy_page['rows'])
                ? $legacy_page['rows']
                : [];
        } else {
            $words_complete = true;
            $words = ll_get_words_by_category(
                $category_ref,
                $base_config['option_type'],
                $wordset_ids,
                $base_config,
                $words_complete
            );
            if (!$words_complete) {
                ll_tools_flashcards_public_ajax_release_client_inflight($public_client_lease);
                if ($public_cache_build_lock_acquired) {
                    ll_tools_flashcards_public_ajax_release_build_lock($public_cache_args);
                    $public_cache_build_lock_acquired = false;
                }
                ll_tools_flashcards_send_source_incomplete_error();
            }
        }

        if (ll_tools_child_profile_age_range() !== '') {
            $words = ll_tools_child_profile_filter_quiz_rows((array) $words);
        }
        if (
            $include_option_pool
            && !empty($candidate_word_ids)
            && !ll_tools_flashcards_public_ajax_rows_have_minimum_options(
                (array) $words,
                $candidate_word_ids,
                $base_config
            )
            && function_exists('ll_tools_flashcard_payload_read_option_rows')
        ) {
            $canonical_config = ll_tools_flashcard_payload_normalize_config((array) $base_config);
            $option_scope = ll_tools_flashcard_payload_build_scope(
                $term,
                $wordset_ids,
                $canonical_config
            );
            if (is_wp_error($option_scope)) {
                ll_tools_flashcards_public_ajax_release_client_inflight($public_client_lease);
                if ($public_cache_build_lock_acquired) {
                    ll_tools_flashcards_public_ajax_release_build_lock($public_cache_args);
                    $public_cache_build_lock_acquired = false;
                }
                ll_tools_flashcards_send_payload_page_error($option_scope);
            }

            $option_rows = ll_tools_flashcard_payload_read_option_rows(
                $option_scope,
                ll_tools_flashcards_public_ajax_row_exclusion_ids(
                    (array) $words,
                    $candidate_word_ids
                ),
                min(12, max(1, $option_pool_limit))
            );
            if (is_wp_error($option_rows)) {
                ll_tools_flashcards_public_ajax_release_client_inflight($public_client_lease);
                if ($public_cache_build_lock_acquired) {
                    ll_tools_flashcards_public_ajax_release_build_lock($public_cache_args);
                    $public_cache_build_lock_acquired = false;
                }
                ll_tools_flashcards_send_payload_page_error($option_rows, [
                    'reason' => 'option_pool_materializing',
                ]);
            }
            $words = ll_tools_flashcards_public_ajax_merge_option_rows(
                (array) $words,
                (array) $option_rows
            );
        }

        $words = ll_tools_flashcards_prepare_client_rows((array) $words, $wordset_ids, $term, $base_config);

        if (
            !$include_option_pool
            || empty($candidate_word_ids)
            || ll_tools_flashcards_public_ajax_rows_have_minimum_options(
                (array) $words,
                $candidate_word_ids,
                $base_config
            )
        ) {
            ll_tools_flashcards_public_ajax_cache_set($public_cache_args, $words);
        }
    } finally {
        ll_tools_flashcards_public_ajax_release_client_inflight($public_client_lease);
        if ($public_cache_build_lock_acquired) {
            ll_tools_flashcards_public_ajax_release_build_lock($public_cache_args);
        }
    }
    ll_tools_flashcards_send_public_ajax_cache_header('MISS');
    wp_send_json_success(ll_tools_add_self_check_references(
        ll_tools_simple_quiz_picture_rows($words, $wordset_ids, (int) $term->term_id)
    ));
}

function ll_tools_register_flashcard_widget_shortcode() {
    add_shortcode('flashcard_widget', 'll_tools_flashcard_widget');
}
add_action('init', 'll_tools_register_flashcard_widget_shortcode');
