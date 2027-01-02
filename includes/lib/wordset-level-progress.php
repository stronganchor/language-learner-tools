<?php
if (!defined('ABSPATH')) { exit; }
/** Learner-specific level summaries. Callers supply the complete, access-checked public lesson map. */
require_once __DIR__ . '/wordset-level-daily.php';
require_once __DIR__ . '/wordset-level-game.php';
require_once __DIR__ . '/wordset-level-rotation.php';

function ll_tools_wordset_level_progress_error(): WP_Error {
    return new WP_Error('ll_level_progress_unavailable', __('Could not load level progress.', 'll-tools-text-domain'), ['status' => 503]);
}

function ll_tools_wordset_level_preparing(int $resume_after = 0): WP_Error {
    $data = ['status' => 503, 'retry_after' => 2];
    if ($resume_after > 0) { $data['resume_after'] = $resume_after; }
    return new WP_Error('ll_level_progress_preparing', __('Preparing level progress…', 'll-tools-text-domain'), $data);
}

/** Legacy level notification metadata must stay local when importing or copying content. */
function ll_tools_wordset_level_is_availability_meta(string $key): bool {
    return strpos($key, '_ll_level_') === 0;
}

/**
 * A published target may be a word or a prompt with answer-word tracking.
 * Multiple prompt forms of the same word count once. Standalone prompts are exercises.
 */
// Store mode eligibility in the same compact membership used by the overview.
const LL_TOOLS_LEVEL_MEMBER_RECORDED = 2;
const LL_TOOLS_LEVEL_MEMBER_DIRECT = 4;
const LL_TOOLS_LEVEL_INLINE_TARGET_LIMIT = 64;
function ll_tools_wordset_level_project_targets(array $ids, array &$members, bool $materialized_targets = false) {
    global $wpdb;
    if (!$ids) { return true; }
    $slots = implode(',', array_fill(0, count($ids), '%d'));
    $recorded = ll_tools_flashcards_playable_target_sql();
    $sql = "SELECT ID, post_type, $recorded AS recorded FROM {$wpdb->posts} w
        WHERE ID IN ($slots) AND post_status='publish' AND post_type IN ('words','ll_prompt_card')";
    $records = $wpdb->get_results($wpdb->prepare($sql, $ids), ARRAY_A);
    if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    $words = [];
    $prompts = [];
    foreach ($records as $record) {
        if ($record['post_type'] === 'words') { $words[] = (int) $record['ID']; }
        else { $prompts[] = (int) $record['ID']; }
    }
    $complete = true;
    // The public flashcard worker already removes all distractors from target
    // sort groups. The ordinary renderable-items resolver can include them.
    $wrong = $materialized_targets ? [] : ll_tools_get_specific_wrong_answer_only_word_lookup($words, $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $answers = ll_tools_user_progress_prompt_card_answer_word_id_map($prompts, $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    foreach ($records as $record) {
        $id = (int) $record['ID'];
        if (isset($wrong[$id])) { continue; }
        $word = $record['post_type'] === 'words' ? $id : (int) ($answers[$id] ?? 0);
        if ($word) {
            $members[$word] = ($members[$word] ?? 0) | 1
                | ($record['recorded'] ? LL_TOOLS_LEVEL_MEMBER_RECORDED : 0)
                | ($record['post_type'] === 'words' ? LL_TOOLS_LEVEL_MEMBER_DIRECT : 0);
        }
    }
    return true;
}

function ll_tools_wordset_level_member_key(int $wordset_id, int $category_id): string {
    return 'll_lvl_m5_' . md5(wp_json_encode([$wordset_id, $category_id, get_locale(),
        ll_tools_get_category_cache_versions([$category_id]), ll_tools_get_category_dependency_epoch(), ll_tools_get_wordset_cache_epoch(),
        ll_tools_get_category_versioned_content_epoch([$wordset_id], [$category_id]),
        (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ)]));
}

/**
 * Prime one bounded chunk of the authorized catalog. The single-category
 * reader still checks source and local visibility, the current viewer, and
 * expiration through WordPress. Cache keys and invalidation are identical.
 */
function ll_tools_wordset_level_prime_member_keys(int $wordset_id, array $category_ids, ?array &$object_cache = null) {
    global $wpdb;
    $wpdb->last_error = '';
    _prime_term_caches($category_ids, false);
    if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    update_meta_cache('term', $category_ids);
    if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    // The source of an isolated copy may impose stricter visibility.
    $sources = [];
    foreach ($category_ids as $category_id) {
        $source = (int) get_term_meta($category_id, LL_TOOLS_CATEGORY_ISOLATION_SOURCE_META_KEY, true);
        if ($source > 0 && $source !== $category_id) { $sources[$source] = $source; }
    }
    if ($sources) {
        update_meta_cache('term', $sources);
        if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    }
    ll_tools_get_category_cache_versions($category_ids);
    $keys = [];
    foreach ($category_ids as $category_id) {
        $key = ll_tools_wordset_level_member_key($wordset_id, $category_id);
        if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
        $keys[$category_id] = $key;
    }
    if ($object_cache !== null) {
        $primed = ll_tools_wordset_level_prime_member_transients($keys);
        if (is_wp_error($primed)) { return $primed; }
        $object_cache = $primed;
    }
    return $keys;
}

/** Prime both public and viewer-specific values without rebuilding a cold category. */
function ll_tools_wordset_level_prime_member_transients(array $keys) {
    global $wpdb;
    $viewer = get_current_user_id();
    $transients = [];
    foreach ($keys as $key) {
        $transients[] = $key;
        $transients[] = $key . '_u' . $viewer;
    }
    if (wp_using_ext_object_cache()) {
        return wp_cache_get_multiple($transients, 'transient');
    } elseif (function_exists('wp_prime_option_caches')) {
        $options = [];
        foreach ($transients as $transient) {
            $options[] = '_transient_' . $transient;
            $options[] = '_transient_timeout_' . $transient;
        }
        wp_prime_option_caches($options);
        if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    }
    return [];
}

/**
 * Word IDs are the keys, including in older projections whose values were dates.
 * Small lessons use the standard renderable item resolver after proving
 * their raw input is bounded. Large lessons reuse the flashcard worker and read
 * compact IDs out of its completed generation without loading media or posts.
 */
function ll_tools_wordset_level_members(int $wordset_id, int $category_id, int &$cold_budget, ?string $key = null, array $object_cache = []) {
    global $wpdb;
    $complete = true;
    $category_private = ll_tools_is_category_private($category_id, $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $wordset_private = ll_tools_is_wordset_private($wordset_id, $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $public = !$category_private && !$wordset_private;
    $key = $key ?? ll_tools_wordset_level_member_key($wordset_id, $category_id);
    $personal_key = $key . '_u' . get_current_user_id();
    $cached = $public ? ($object_cache[$key] ?? get_transient($key)) : false;
    if (!is_array($cached)) { $cached = $object_cache[$personal_key] ?? get_transient($personal_key); }
    if (is_array($cached)) { return $cached; }
    if ($cold_budget <= 0) { return ll_tools_wordset_level_preparing(); }
    --$cold_budget;
    $complete = true;
    $lookahead = LL_TOOLS_LEVEL_INLINE_TARGET_LIMIT + 1;
    $raw_words = ll_tools_get_quiz_eligibility_raw_word_id_batch($category_id, [$wordset_id], 0, $lookahead, $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $remaining = $lookahead - count($raw_words);
    $raw_prompts = $remaining > 0
        ? ll_tools_get_quiz_eligibility_prompt_card_id_batch($category_id, [$wordset_id], 0, $remaining, $complete)
        : [];
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $members = [];
    if (count($raw_words) + count($raw_prompts) <= LL_TOOLS_LEVEL_INLINE_TARGET_LIMIT) {
        $targets = ll_tools_user_study_renderable_word_ids_by_category([$category_id], $wordset_id, $complete);
        if (!$complete) { return ll_tools_wordset_level_progress_error(); }
        $primary_targets = array_intersect($targets[$category_id] ?? [], array_merge($raw_words, $raw_prompts));
        $ready = ll_tools_wordset_level_project_targets($primary_targets, $members);
        if (is_wp_error($ready)) { return $ready; }
        // Regular published words belonging to the public wordset and public
        // category share a scope. Small prompt lessons can reference words from
        // other scopes; keep that projection isolated for the viewing account.
        if (!$public || $raw_prompts) { $key = $personal_key; }
    } else {
        $term = get_term($category_id, 'word-category');
        if (!$term instanceof WP_Term) { return ll_tools_wordset_level_progress_error(); }
        $minimum = (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ);
        $config = ll_tools_resolve_effective_category_quiz_config($term, $minimum, [$wordset_id], $complete);
        if (!$complete) { return ll_tools_wordset_level_progress_error(); }
        $scope = ll_tools_flashcard_payload_build_scope($term, [$wordset_id], $config);
        if (is_wp_error($scope)) { return $scope; }
        if (!$public || !empty($scope['viewer_user_id'])) { $key = $personal_key; }
        $ready = ll_tools_flashcard_payload_ensure_ready($scope);
        if (is_wp_error($ready)) { return $ready; }
        if (!$ready) { return ll_tools_wordset_level_preparing(); }
        $hash = ll_tools_flashcard_payload_scope_hash($scope);
        $state = ll_tools_get_flashcard_payload_state($hash);
        $generation = (string) ($state['published_generation'] ?? '');
        if ($generation === '' || $state['generation'] !== $generation) { return ll_tools_wordset_level_preparing(); }
        // Spend the remainder of the cold budget on this larger page.
        $cold_budget = 0;
        return ll_tools_wordset_level_project_generation($key, $hash, $generation);
    }
    set_transient($key, $members, DAY_IN_SECONDS);
    return $members;
}

/** Checkpoint one compact target page, retaining only complete published generations. */
function ll_tools_wordset_level_project_generation(string $key, string $hash, string $generation) {
    global $wpdb;
    $checkpoint_key = $key . '_p_' . substr($generation, 0, 20);
    if (!ll_tools_wordset_page_acquire_cache_rebuild_lock($checkpoint_key, 60)) {
        return ll_tools_wordset_level_preparing();
    }
    try {
        $cached = get_transient($key);
        if (is_array($cached)) { return $cached; }
        $checkpoint = get_transient($checkpoint_key);
        // Never resume past an unreadable prefix. Rebuild from the beginning
        // if an interrupted or older writer left an incomplete checkpoint.
        $resume = is_array($checkpoint['members'] ?? null)
            && is_int($checkpoint['cursor'] ?? null) && $checkpoint['cursor'] > 0
            && in_array($checkpoint['sort_group'] ?? null, [0, 1], true);
        $members = $resume ? $checkpoint['members'] : [];
        $cursor = $resume ? $checkpoint['cursor'] : 0;
        $group = $resume ? $checkpoint['sort_group'] : 0;
        $table = ll_tools_flashcard_payload_table_name();
        $page = $wpdb->get_results($wpdb->prepare("SELECT sort_group, row_id FROM {$table}
            WHERE scope_hash=%s AND generation=%s AND sort_group<=1
                AND (sort_group>%d OR (sort_group=%d AND row_id>%d))
            ORDER BY sort_group,row_id LIMIT 250", $hash, $generation, $group, $group, $cursor), ARRAY_A);
        if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
        $ids = array_column($page, 'row_id');
        $step = ll_tools_wordset_level_project_targets($ids, $members, true);
        if (is_wp_error($step)) { return $step; }
        $latest = ll_tools_get_flashcard_payload_state($hash);
        if ($latest['generation'] !== $generation || $latest['published_generation'] !== $generation
            || !ll_tools_wordset_page_renew_cache_rebuild_lock($checkpoint_key, 60)) {
            return ll_tools_wordset_level_preparing();
        }
        if (count($ids) === 250) {
            $last = end($page);
            $next = ['cursor' => (int) $last['row_id'], 'sort_group' => (int) $last['sort_group'], 'members' => $members];
            if (!set_transient($checkpoint_key, $next, HOUR_IN_SECONDS) && get_transient($checkpoint_key) !== $next) {
                return ll_tools_wordset_level_progress_error();
            }
            return ll_tools_wordset_level_preparing();
        }
        // Do not drop the last good checkpoint when the final cache write fails.
        if (!set_transient($key, $members, DAY_IN_SECONDS) && get_transient($key) !== $members) {
            return ll_tools_wordset_level_progress_error();
        }
        delete_transient($checkpoint_key);
        return $members;
    } finally {
        ll_tools_wordset_page_release_cache_rebuild_lock($checkpoint_key);
    }
}

/** Most recent actual study in these lessons. Merely viewing the level does not move the baseline. */
function ll_tools_wordset_level_history(int $uid, int $wordset_id, array $category_ids) {
    global $wpdb;
    if ($uid <= 0 || !$category_ids) { return []; }
    $tables = ll_tools_user_progress_table_names();
    $history = [];
    foreach (array_chunk($category_ids, 200) as $chunk) {
        $slots = implode(',', array_fill(0, count($chunk), '%d'));
        $params = array_merge([$uid, $wordset_id], $chunk);
        $sources = [
            "SELECT category_id, MAX(created_at) AS last_seen FROM {$tables['events']}
            WHERE user_id=%d AND wordset_id=%d AND category_id IN ($slots)
              AND event_type IN ('word_exposure','word_outcome','mode_session_complete') GROUP BY category_id",
            "SELECT category_id, MAX(last_seen_at) AS last_seen FROM {$tables['words']}
            WHERE user_id=%d AND wordset_id=%d AND category_id IN ($slots) GROUP BY category_id",
        ];
        foreach ($sources as $sql) {
            $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
            if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
            foreach ($rows as $row) {
                $cid = (int) $row['category_id'];
                $history[$cid] = max((string) ($history[$cid] ?? ''), (string) $row['last_seen']);
            }
        }
    }
    // Session batches can include additional categories which have no dedicated
    // event row. The legacy category store also predates the durable event stream.
    ll_tools_user_progress_prepare_source_read();
    $stored = get_user_meta($uid, LL_TOOLS_USER_CATEGORY_PROGRESS_META, true);
    if (ll_tools_user_progress_capture_source_error('category_progress_meta') instanceof WP_Error) {
        return ll_tools_wordset_level_progress_error();
    }
    $legacy = array_filter((array) $stored, static function ($row) use ($wordset_id) {
        return (int) ($row['wordset_id'] ?? 0) === $wordset_id && !empty($row['last_seen_at']);
    });
    // Owned lesson IDs already identify their own isolated copy. Only older
    // rows with different ownership need the historical remap and merge.
    $unresolved = [];
    foreach (array_chunk(array_keys($legacy), 200) as $ids) {
        $terms = get_terms(['taxonomy' => 'word-category', 'include' => $ids, 'hide_empty' => false, 'suppress_filter' => true]);
        if (ll_tools_user_progress_capture_source_error('category_isolation', $terms) instanceof WP_Error) {
            return ll_tools_wordset_level_progress_error();
        }
        foreach ($terms as $term) {
            $owner = ll_tools_get_category_wordset_owner_id($term, $complete);
            if (!$complete) { return ll_tools_wordset_level_progress_error(); }
            if ($owner !== $wordset_id) {
                $unresolved[$term->term_id] = $legacy[$term->term_id];
                unset($legacy[$term->term_id]);
            }
        }
    }
    if ($unresolved) {
        $repaired = ll_tools_repair_user_category_progress_store_for_isolation($unresolved);
        if (ll_tools_user_progress_get_source_error() instanceof WP_Error) { return ll_tools_wordset_level_progress_error(); }
        foreach ($repaired as $cid => $row) {
            if (($row['last_seen_at'] ?? '') > ($legacy[$cid]['last_seen_at'] ?? '')) { $legacy[$cid] = $row; }
        }
    }
    foreach ($category_ids as $cid) {
        $row = $legacy[$cid] ?? [];
        if ((int) ($row['wordset_id'] ?? 0) === $wordset_id && !empty($row['last_seen_at'])) {
            $history[$cid] = max((string) ($history[$cid] ?? ''), (string) $row['last_seen_at']);
        }
    }
    return $history;
}

function ll_tools_wordset_level_activity(string $mode, array $categories, array $ids = []): array {
    return ['mode' => $mode, 'category_ids' => array_values(array_unique(array_map('intval', $categories))),
        'session_word_ids' => array_values(array_map('intval', $ids))];
}

/** Oldest effective review first, with a stable order for equal timestamps. */
function ll_tools_wordset_level_sort_candidates(array &$candidates): void {
    uasort($candidates, static function (array $left, array $right): int {
        return strcmp($left['date'], $right['date']) ?: ($left['id'] <=> $right['id']);
    });
}

/** Keep filtered rounds near 12 words, avoiding a small leftover round. */
function ll_tools_wordset_level_filter_batch_size(int $count): int {
    if ($count <= 15) { return $count; }
    $rounds = max((int) ceil($count / 15), (int) round($count / 12));
    return (int) ceil($count / $rounds);
}

// Preserve the chosen order and the category that can actually present each word.
// Only compact IDs cross the launch boundary. Widgets hydrate one segment at a time.
function ll_tools_wordset_level_exact_practice(array $selected, bool $describe_mix = false): ?array {
    if (!$selected) { return null; }
    $ownership = array_column($selected, 'category_id', 'id');
    $activity = ll_tools_wordset_level_activity('practice', array_values($ownership), array_keys($ownership));
    $activity['word_category_ids'] = $ownership;
    if ($describe_mix) {
        // Learned peers reinforce an unfinished target without changing the focus of its button.
        $counts = array_count_values(array_column($selected, 'status'));
        $focus = match (true) {
            isset($counts['unseen']) && (isset($counts['working']) || isset($counts['hard'])) => 'mixed',
            isset($counts['working']) => 'working',
            isset($counts['hard']) => 'hard',
            isset($counts['unseen']) => 'unseen',
            ($counts['mastered'] ?? 0) === count($selected) => 'mastered',
            default => '',
        };
        if ($focus !== '') { $activity['focus'] = $focus; }
        if (count($activity['category_ids']) > 1 || $focus === 'mixed') {
            $activity['label'] = $focus === 'hard'
                ? __('Hard words', 'll-tools-text-domain') . ' · ' . number_format_i18n($counts['hard'])
                : ll_tools_wordset_level_practice_label($counts);
        }
    }
    return $activity;
}

/** Practice in-progress words together. Small pools can draw familiar peers from the same lessons. */
function ll_tools_wordset_level_focused_practice(array $ordered, array $members, int $mastered, int $total, array $studied_today): ?array {
    $finished = array_intersect_key($ordered, $studied_today);
    $ordered = array_diff_key($ordered, $finished);
    $in_progress = array_filter($ordered, static function (array $word): bool {
        return $word['status'] === 'working' || $word['status'] === 'hard';
    });
    if (count($in_progress) >= 10) {
        return ll_tools_wordset_level_exact_practice($in_progress, true);
    }
    // Today's study advances the suggestion without changing the level's mastery counts.
    $ready = $mastered + count(array_filter($finished, static fn($word) => $word['status'] !== 'mastered'));
    $near_completion = $ready > 0 && ($ready * 5 >= $total * 4 || ($ready * 2 > $total && $total - $ready <= 3));
    $familiar = [];
    $focus = [];
    foreach ($ordered as $wid => $word) {
        if ($word['status'] === 'mastered') {
            $familiar[$wid] = $word;
        } elseif ($word['status'] !== 'unseen' || $near_completion) {
            $focus[$wid] = $word;
        }
    }
    if (!$focus) { return ll_tools_wordset_level_exact_practice(array_slice($familiar, 0, 12, true), true); }

    $selected = array_slice($focus, 0, 10, true);
    $peer_limit = min(2, (int) ceil(count($selected) / 3));
    $focus_categories = array_unique(array_column($selected, 'category_id'));
    $peers = [];
    foreach ($focus_categories as $cid) {
        // A shared word can reinforce this lesson even if it appeared earlier in another one.
        foreach (array_intersect_key($familiar, $members[$cid]) as $wid => $word) {
            $word['category_id'] = $cid;
            $peers[$wid] = $word;
            if (count($peers) >= $peer_limit) { break 2; }
        }
    }
    return ll_tools_wordset_level_exact_practice(array_slice($selected + $peers + $focus, 0, 12, true), true);
}

/**
 * Resolve each word's shortest applicable interval first, then apply contextual
 * review to the entire course. A due richer phrase can cover a learned word in
 * another level. Table filters are deliberately applied after this projection.
 */
function ll_tools_wordset_level_course_reviews(int $wordset_id, int $user_id, array $levels, array $members, array $progress, array $intervals, int $now, array $starred = [], ?array $review_edges = null) {
    $owners = [];
    $word_days = [];
    foreach ($levels as $level => $categories) {
        $days = max(1, min(365, (int) ($intervals[$level] ?? 30)));
        foreach ($categories as $cid => $category) {
            if (isset($category['practice_supported']) && !$category['practice_supported']) { continue; }
            foreach ($members[$cid] as $wid => $_) {
                if (!isset($word_days[$wid]) || $days < $word_days[$wid]) {
                    $owners[$wid] = $cid;
                    $word_days[$wid] = $days;
                }
            }
        }
    }
    $rows = array_intersect_key($progress, $owners);
    $scope = count($levels) === 1 ? 'level_' . array_key_first($levels) : 'course';
    $complete = true;
    $due = !ll_tools_child_profile_allows_due_review($user_id) ? []
        : ll_tools_context_review_daily_flags($user_id, $wordset_id, $scope, $rows, 30, $now, $word_days, array_keys($owners), $complete, $review_edges);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $candidates = [];
    foreach ($owners as $wid => $cid) {
        $row = $rows[$wid] ?? [];
        $studied = ll_tools_user_progress_word_is_studied($row);
        if (!$studied && !isset($starred[$wid])) { continue; }
        $candidates[$wid] = ['id' => $wid, 'category_id' => $cid, 'days' => $word_days[$wid],
            'date' => ll_tools_context_review_last_studied_at($row),
            'review_in_context' => !empty($row['review_in_context']),
            'due' => $studied && isset($due[$wid])];
    }
    return $candidates;
}

/** Load exact membership IDs and bounded progress columns for the complete visible course. */
function ll_tools_wordset_level_member_progress(int $wordset_id, int $user_id, array $level_categories, bool $practice_only = false, string $quiz_mode = '', bool $cache_only = false, ?array $reported_levels = null, ?int $resume_after = null) {
    $levels = [];
    $category_ids = [];
    foreach ($level_categories as $level => $rows) {
        $levels[$level] = [];
        foreach ((array) $rows as $row) {
            $row = is_array($row) ? $row : ['id' => (int) $row];
            $cid = (int) ($row['id'] ?? 0);
            if ($cid <= 0 || (isset($row['is_public']) && !$row['is_public'])) { continue; }
            if ($practice_only && isset($row['practice_supported']) && !$row['practice_supported']) { continue; }
            $levels[$level][$cid] = $row;
            $category_ids[$cid] = $cid;
        }
    }
    $progressive = $reported_levels !== null;
    $resumable = $progressive || $resume_after !== null;
    $work_order = array_values($category_ids);
    $after = $resumable && $resume_after > 0 ? array_search($resume_after, $work_order, true) : false;
    if ($after !== false) {
        // Rotate work only. Level order, word ownership and readiness still use the authorized catalog.
        $work_order = array_merge(array_slice($work_order, $after + 1), array_slice($work_order, 0, $after + 1));
    }
    $cold_budget = $cache_only ? 0 : ($resumable ? 32 : 8);
    $deadline = microtime(true) + 0.75;
    $last_attempted = 0;
    $members = [];
    $member_keys = [];
    $all_ids = [];
    $preparing = false;
    // Listen needs recorded items, and Gender needs direct nouns rather than tracked prompt answers.
    $required_flag = ['listening' => LL_TOOLS_LEVEL_MEMBER_RECORDED, 'gender' => LL_TOOLS_LEVEL_MEMBER_DIRECT][$quiz_mode] ?? 0;
    foreach (array_chunk($work_order, 100) as $chunk) {
        $object_cache = [];
        $keys = ll_tools_wordset_level_prime_member_keys($wordset_id, $chunk, $object_cache);
        if (is_wp_error($keys)) { return $keys; }
        $member_keys += $keys;
        foreach ($keys as $cid => $key) {
            $before = $cold_budget;
            $items = ll_tools_wordset_level_members($wordset_id, $cid, $cold_budget, $key, $object_cache);
            if ($resumable && $cold_budget < $before) {
                $last_attempted = $cid;
                // Fast lessons can finish together. On a busy host always finish at least one cold step.
                if (microtime(true) >= $deadline) { $cold_budget = 0; }
            }
            if (is_wp_error($items) && $items->get_error_code() === 'll_level_progress_preparing') {
                $preparing = true;
                if ($cold_budget <= 0 && !$progressive) { return ll_tools_wordset_level_preparing($last_attempted); }
                continue;
            }
            if (is_wp_error($items)) { return $items; }
            if ($required_flag) {
                $items = array_filter($items, static function ($flags) use ($required_flag) { return $flags & $required_flag; });
            }
            $members[$cid] = $items;
            $all_ids += $items;
        }
    }
    $partial = [];
    if ($preparing) {
        if (!$progressive) { return ll_tools_wordset_level_preparing($last_attempted); }
        // A cold lesson blocks just its own level. Never count a partially projected level.
        $levels = array_filter($levels, static fn($categories) => !array_diff_key($categories, $members));
        $partial = ['preparing' => true, 'ready_levels' => array_keys($levels), 'ready_lessons' => count($members)];
        if ($last_attempted) { $partial['resume_after'] = $last_attempted; }
        $levels = array_diff_key($levels, array_fill_keys($reported_levels, true));
        $category_ids = [];
        foreach ($levels as $categories) {
            foreach ($categories as $cid => $_) { $category_ids[$cid] = $cid; }
        }
        $members = array_intersect_key($members, $category_ids);
        $all_ids = [];
        foreach ($members as $items) { $all_ids += $items; }
    }
    $complete = true;
    if (ll_tools_child_profile_age_range($user_id) !== '') {
        $allowed = ll_tools_child_profile_filter_word_ids(array_keys($all_ids), $user_id, $complete);
        if (!$complete) { return ll_tools_wordset_level_progress_error(); }
        $all_ids = array_intersect_key($all_ids, array_fill_keys($allowed, true));
        foreach ($members as &$items) {
            $items = array_intersect_key($items, $all_ids);
        }
        unset($items);
    }
    $progress = $quiz_mode === ''
        ? ll_tools_get_user_word_progress_summary_rows($user_id, array_keys($all_ids), $complete)
        : ll_tools_get_user_word_recency_planning_rows($user_id, array_keys($all_ids), $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    return ['levels' => $levels, 'members' => $members, 'progress' => $progress,
        'category_ids' => $category_ids, 'member_keys' => $member_keys] + $partial;
}

function ll_tools_wordset_level_dashboard(int $wordset_id, int $user_id, array $level_categories, array $review_days_by_level = [], ?int $now = null, bool $include_overall = true, ?array $reported_levels = null, int $resume_after = 0, bool $allow_board_creation = true, bool $launch_practice = false, ?array $saved_completions = null) {
    global $wpdb;
    $now = $now ?? time();
    $data = ll_tools_wordset_level_member_progress($wordset_id, $user_id, $level_categories, false, '', false,
        $reported_levels, $reported_levels === null ? null : $resume_after);
    if (is_wp_error($data)) { return $data; }
    ['levels' => $levels, 'members' => $members, 'progress' => $progress, 'category_ids' => $category_ids] = $data;
    $partial = array_intersect_key($data, array_flip(['preparing', 'ready_levels', 'ready_lessons', 'resume_after']));
    if ($partial && !$levels) { return ['levels' => []] + $partial; }
    $history = ll_tools_wordset_level_history($user_id, $wordset_id, array_values($category_ids));
    if (is_wp_error($history)) { return $history; }
    $placement = [];
    $starred = [];
    if ($user_id > 0) {
        $goals = ll_tools_get_user_study_goals($user_id);
        if (ll_tools_user_progress_get_source_error() instanceof WP_Error) { return ll_tools_wordset_level_progress_error(); }
        $placement = array_fill_keys((array) ($goals['placement_known_category_ids'] ?? []), true);
        $wpdb->last_error = '';
        $starred = array_fill_keys(ll_tools_get_user_study_starred_word_ids($user_id), true);
        if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    }
    $completion_revisions = $saved_completions === null ? []
        : ll_tools_wordset_level_completion_revisions($user_id, $levels, $data['member_keys']);
    $summary = ll_tools_wordset_level_summarize($wordset_id, $user_id, $levels, $members, $history, $progress, $review_days_by_level, $now, $placement, $starred, $include_overall && !$partial, $allow_board_creation, $launch_practice, $saved_completions ?? [], $completion_revisions);
    return is_wp_error($summary) ? $summary : $summary + $partial;
}

function ll_tools_wordset_level_summarize(int $wordset_id, int $user_id, array $levels, array $members, array $history, array $progress, array $review_days_by_level, int $now, array $placement = [], array $starred = [], bool $include_overall = true, bool $allow_board_creation = true, bool $launch_practice = false, array $saved_completions = [], array $completion_revisions = []) {
    $result = [];
    $completion_updates = [];
    $young_child = ll_tools_is_young_child_profile($user_id);
    $allow_due_review = ll_tools_child_profile_allows_due_review($user_id);
    if (!ll_tools_child_profile_allows_stars($user_id)) { $starred = []; }
    $study = ['studied' => [], 'outcomes' => [], 'gender_outcomes' => [], 'gender_categories' => []];
    if ($user_id > 0 && $wordset_id > 0) {
        $study = ll_tools_wordset_level_daily_study($user_id, $wordset_id, ll_tools_wordset_level_day_start($now));
        if (is_wp_error($study)) { return $study; }
    }
    $gender_by_category = ll_tools_wordset_level_gender_candidates($wordset_id, $user_id, $levels, $members, $progress);
    if (is_wp_error($gender_by_category)) { return $gender_by_category; }
    // Read the course graph once per dashboard. Each level still applies its own
    // scope, progress and interval. A later dashboard must see relationship edits.
    $review_edges = null;
    $cold_game_batches = 6;
    foreach ($levels as $level => $categories) {
        $days = max(1, min(365, (int) ($review_days_by_level[$level] ?? 30)));
        $available = [];
        $practice_category = [];
        $learning_categories = [];
        $untouched = [];
        $started = [];
        $last = '';
        $last_categories = [];
        $revision = $completion_revisions[$level] ?? '';
        $saved = $saved_completions[$level] ?? [];
        $mastery_cached = $revision !== '' && $revision === ($saved['revision'] ?? '');
        foreach ($categories as $cid => $category) {
            // A mixed session can stamp several lessons in the same second.
            // Keep ties in curriculum order, limited to this visible level.
            $seen = (string) ($history[$cid] ?? '');
            if ($seen > $last) {
                $last = $seen;
                $last_categories = [];
            }
            if ($seen !== '' && $seen === $last) { $last_categories[] = $cid; }
            $has_new = false;
            foreach ($members[$cid] as $wid => $_) {
                $available[$wid] = true;
                if (!isset($practice_category[$wid]) && (!isset($category['practice_supported']) || $category['practice_supported'])) {
                    $practice_category[$wid] = $cid;
                }
                if (!$mastery_cached && !isset($study['studied'][$wid]) && !ll_tools_user_progress_word_is_studied($progress[$wid] ?? [])) {
                    $has_new = true;
                }
            }
            if (!ll_tools_wordset_level_category_supports_quiz($category, 'learning')) { continue; }
            $learning_categories[$cid] = true;
            if (isset($placement[$cid])) { continue; }
            // Exercise-only lessons may have no trackable answer words. Their
            // own category history still distinguishes a first visit.
            if (empty($history[$cid]) && (!$members[$cid] || $has_new)) {
                $untouched[] = $cid;
            } elseif ($has_new) {
                $started[] = $cid;
            }
        }
        $total = count($available);
        $members_hash = '';
        if (!$mastery_cached && $total > 0 && !empty($saved['members'])) {
            // A broader content revision can change while the level's vocabulary stays the same.
            $members_hash = ll_tools_wordset_level_completion_members_hash($available);
            $mastery_cached = $members_hash === $saved['members'];
        }
        $rows = array_intersect_key($progress, $available);
        $reviewable = array_intersect_key($rows, $practice_category);
        if ($allow_due_review && $reviewable && $wordset_id > 0 && $review_edges === null) {
            $snapshot = ll_tools_context_review_snapshot($wordset_id);
            if (is_wp_error($snapshot)) { return ll_tools_wordset_level_progress_error(); }
            $review_edges = $snapshot['edges'];
            unset($snapshot);
        }
        $complete = true;
        $due_ids = !$allow_due_review ? []
            : ll_tools_context_review_daily_flags($user_id, $wordset_id, 'level_' . $level, $reviewable, $days, $now, [], array_keys($practice_category), $complete, $review_edges);
        if (!$complete) { return ll_tools_wordset_level_progress_error(); }
        $studied = $mastered = $mastery_cached ? $total : 0;
        $hard = 0;
        $starred_count = 0;
        $candidates = [];
        foreach ($available as $wid => $_) {
            $row = $rows[$wid] ?? [];
            $is_studied = $mastery_cached || ll_tools_user_progress_word_is_studied($row);
            $is_mastered = $mastery_cached || ($is_studied && ll_tools_user_progress_word_is_mastered($row));
            $is_hard = !$young_child && $is_studied && ll_tools_user_progress_word_is_hard($row);
            if (!$mastery_cached) {
                if ($is_studied) { ++$studied; }
                if ($is_mastered) { ++$mastered; }
            }
            $practice_owner = $practice_category[$wid] ?? 0;
            if ($practice_owner) {
                if ($is_hard) { ++$hard; }
                if (isset($starred[$wid])) { ++$starred_count; }
            } elseif (!$untouched && !$started) {
                continue;
            }
            $status = 'unseen';
            if ($is_mastered) {
                $status = 'mastered';
            } elseif ($is_studied) {
                $status = $is_hard ? 'hard' : 'working';
            }
            $candidates[$wid] = ['id' => $wid, 'category_id' => $practice_owner,
                'date' => ll_tools_context_review_last_studied_at($row), 'status' => $status,
                'days' => $days, 'due' => $is_studied && isset($due_ids[$wid]),
                'hard' => $is_hard, 'starred' => isset($starred[$wid])];
        }
        ll_tools_wordset_level_sort_candidates($candidates);
        $eligible = array_intersect_key($candidates, $practice_category);
        $due = array_filter($eligible, static function (array $word): bool { return $word['due']; });
        if ($revision !== '' && $revision !== ($saved['revision'] ?? '')) {
            if ($total > 0 && $mastered === $total) {
                $completion_updates[$level] = ['revision' => $revision,
                    'members' => $members_hash ?: ll_tools_wordset_level_completion_members_hash($available)];
            } elseif ($saved) {
                $completion_updates[$level] = null;
            }
        }
        $learn_lessons = array_merge($untouched, $started);
        $learn = $learn_lessons ? ll_tools_wordset_level_suggested_learning($wordset_id, $learn_lessons,
            array_intersect_key($members, $learning_categories), $rows, $study['studied'], $candidates) : null;
        if (is_wp_error($learn)) { return $learn; }
        $next = $learn['category_id'] ?? 0;
        $learn_owners = $learn['owners'] ?? [];
        $has_study_today = (bool) array_intersect_key($available, $study['studied']);
        $practice_activity = null;
        $fresh = array_diff_key($eligible, $study['studied']);
        $finished_basics = !$young_child && $user_id > 0 && $studied > 0 && !$next && !array_intersect_key($due, $fresh)
            && ($total === $mastered
                || !array_filter($fresh, static fn($word) => $word['status'] !== 'mastered'));
        if ($finished_basics) {
            foreach (['hard', 'starred'] as $focus) {
                $matching = array_filter($eligible, static fn($word) => $word[$focus]);
                $fresh = array_slice(array_diff_key($matching, $study['studied']), 0, 12, true);
                if ($fresh) {
                    $practice_activity = ll_tools_wordset_level_exact_practice($fresh) + ['focus' => $focus];
                    break;
                }
            }
            if (!$practice_activity && !array_intersect_key($categories, $study['gender_categories'] ?? [])) {
                $pool = ll_tools_wordset_level_gender_pool($gender_by_category, array_keys($categories));
                $practice_activity = ll_tools_wordset_level_gender_activity($wordset_id, array_diff_key($pool, $study['studied']), 15);
            }
            if (!$practice_activity) {
                $practice_activity = ll_tools_wordset_level_rotation($wordset_id, $user_id, $level, $categories, $members,
                    $eligible, $rows, $study['studied'], $cold_game_batches, $launch_practice);
                if (is_wp_error($practice_activity)) { return $practice_activity; }
            }
        } elseif (!$young_child) {
            $practice_activity = ll_tools_wordset_level_focused_practice($eligible, $members, $mastered, $total, $study['studied']);
        }
        if (!$young_child && !$finished_basics && !$practice_activity && !$next && ($has_study_today || $learn_lessons)) {
            // When Learn has no viable round, Practice can still offer the remaining targets.
            $practice_activity = ll_tools_wordset_level_exact_practice(array_slice(array_diff_key($eligible, $study['studied']), 0, 12, true), true);
        }
        $due_activity = ll_tools_wordset_level_exact_practice(array_slice($due, 0, ll_tools_wordset_level_filter_batch_size(count($due)), true));
        $result[$level] = ['total' => $total, 'studied' => $studied, 'mastered' => $mastered,
            'modes' => ll_tools_wordset_level_quiz_modes($categories, $members, $user_id),
            'working' => $studied - $mastered, 'new' => $total - $studied, 'due' => count($due),
            'hard' => $hard, 'starred' => $starred_count,
            'last_studied_at' => $last, 'last_studied_category_ids' => $last_categories,
            'next_category_id' => $next, 'learn_word_ids' => array_keys($learn_owners),
            'learn_word_category_ids' => $learn_owners, 'learn_padded' => $learn['padded'] ?? false,
            'learn_word_count' => $learn['count'] ?? 0,
            'has_study_today' => $has_study_today,
            'practice_category_id' => $practice_activity['category_ids'][0] ?? 0,
            'due_category_id' => $due_activity['category_ids'][0] ?? 0,
            'practice_activity' => $practice_activity, 'due_activity' => $due_activity];
    }
    $summary = ['levels' => $result];
    if ($completion_updates) { $summary['completion_updates'] = $completion_updates; }
    if (!$include_overall) { return $summary; }
    $global = ll_tools_wordset_level_course_reviews($wordset_id, $user_id, $levels, $members, $progress, $review_days_by_level, $now, $starred, $review_edges);
    if (is_wp_error($global)) { return $global; }
    $overall = ll_tools_wordset_level_daily_plan($user_id, $wordset_id, $global, $progress, $starred, $now,
        ll_tools_wordset_level_gender_pool($gender_by_category, array_keys($gender_by_category)), $study, '', $allow_board_creation,
        compact('levels', 'members', 'placement'));
    return is_wp_error($overall) ? $overall : $summary + ['overall' => $overall];
}

function ll_tools_wordset_level_progress(int $wordset_id, int $user_id, array $level_categories, array $review_days_by_level = [], ?int $now = null) {
    $dashboard = ll_tools_wordset_level_dashboard($wordset_id, $user_id, $level_categories, $review_days_by_level, $now, false);
    return is_wp_error($dashboard) ? $dashboard : $dashboard['levels'];
}

function ll_tools_wordset_level_overall_review(int $wordset_id, int $user_id, array $level_categories, array $review_days_by_level = [], ?int $now = null, bool $start_daily = false, string $reason = '', ?int $resume_after = null) {
    global $wpdb;
    // Daily Learning, Gender and Self Check may use lessons with Practice disabled. Explicit Due keeps its scope.
    $review_scope = $start_daily ? array_map(static fn($categories) => array_filter($categories, static fn($category) =>
        !is_array($category) || ($category['practice_supported'] ?? true) || ($category['learning_supported'] ?? true)
            || !empty($category['gender_supported']) || !empty($category['self_check_supported'])), $level_categories) : $level_categories;
    $data = ll_tools_wordset_level_member_progress($wordset_id, $user_id, $review_scope, !$start_daily, resume_after: $resume_after);
    if (is_wp_error($data)) { return $data; }
    $wpdb->last_error = '';
    $starred = $user_id > 0 ? array_fill_keys(ll_tools_get_user_study_starred_word_ids($user_id), true) : [];
    if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
    $now = $now ?? time();
    $reviews = ll_tools_wordset_level_course_reviews($wordset_id, $user_id, $data['levels'], $data['members'],
        $data['progress'], $review_days_by_level, $now, $starred);
    if (is_wp_error($reviews)) { return $reviews; }
    if (!$start_daily) {
        $due = array_filter($reviews, static fn($word) => $word['due']);
        ll_tools_wordset_level_sort_candidates($due);
        $budget = ll_tools_wordset_level_due_budget($reviews, $data['progress']);
        return ['due' => count($due), 'due_word_ids' => array_keys($due),
            'activity' => ll_tools_wordset_level_exact_practice(array_slice($due, 0, $budget, true))];
    }
    $gender = ll_tools_wordset_level_gender_candidates($wordset_id, $user_id, $data['levels'], $data['members'], $data['progress']);
    if (is_wp_error($gender)) { return $gender; }
    $goals = $user_id ? ll_tools_get_user_study_goals($user_id) : [];
    if ($user_id && ll_tools_user_progress_get_source_error() instanceof WP_Error) { return ll_tools_wordset_level_progress_error(); }
    $learning_scope = ['levels' => $data['levels'], 'members' => $data['members'], 'launch' => $reason === '' || $reason === 'learn',
        'placement' => array_fill_keys((array) ($goals['placement_known_category_ids'] ?? []), true)];
    return ll_tools_wordset_level_daily_plan($user_id, $wordset_id, $reviews, $data['progress'], $starred,
        $now, ll_tools_wordset_level_gender_pool($gender, array_keys($gender)), null, $reason, true, $learning_scope);
}

function ll_tools_wordset_level_launch(int $wordset_id, int $user_id, array $categories, int $review_days, string $action, ?int $now = null, int $level = 0, array $excluded = []) {
    if ($action === 'suggest_gender' && !ll_tools_child_profile_allows_advanced_quizzes($user_id)) { return null; }
    if (in_array($action, ['due', 'hard', 'starred'], true)) {
        return ll_tools_wordset_level_filtered_practice($wordset_id, $user_id, $level, $categories, $review_days, $action, $now ?? time(), $excluded);
    }
    $dashboard = ll_tools_wordset_level_dashboard($wordset_id, $user_id, [$level => $categories], [$level => $review_days],
        $now, include_overall: false, launch_practice: $action === 'practice');
    if (is_wp_error($dashboard)) { return $dashboard; }
    $row = $dashboard['levels'][$level];
    if ($action === 'learn' && $row['next_category_id']) {
        $cid = $row['next_category_id'];
        $owners = $row['learn_word_category_ids'];
        $activity = ll_tools_wordset_level_activity('learning', $owners ? array_values($owners) : [$cid], array_keys($owners));
        if ($row['learn_word_count']) {
            $activity['recommended_learn_minimum'] = LL_TOOLS_LEVEL_RECOMMENDED_LEARN_MIN_WORDS;
        }
        if ($owners) {
            $meta = ll_tools_user_progress_selection_category_payload_map([$cid], $wordset_id, $complete);
            if (!$complete) { return ll_tools_wordset_level_progress_error(); }
            if (!isset($meta[$cid]) || !ll_tools_category_meta_supports_progress_mode('learning', $meta[$cid])) { return null; }
            $activity['word_category_ids'] = $owners;
            $activity['bounded'] = ll_tools_wordset_level_learning_plan($activity, ll_tools_user_study_learning_compatibility_key($meta[$cid]));
        }
        return $activity;
    }
    $mode = $action === 'suggest_gender' ? 'gender' : 'practice';
    return in_array($action, ['practice', 'suggest_gender'], true) && ($row['practice_activity']['mode'] ?? '') === $mode
        ? $row['practice_activity'] : null;
}

/** Re-evaluate the live filter in this level and take the next bite-sized set. */
function ll_tools_wordset_level_filtered_practice(int $wordset_id, int $user_id, int $level, array $categories, int $review_days, string $action, int $now, array $excluded) {
    global $wpdb;
    if ($user_id <= 0 || ($action === 'due' && !ll_tools_child_profile_allows_due_review($user_id))
        || ($action === 'starred' && !ll_tools_child_profile_allows_stars($user_id))) { return null; }
    // Only practice-eligible members and their compact progress rows are needed.
    $data = ll_tools_wordset_level_member_progress($wordset_id, $user_id, [$level => $categories], true);
    if (is_wp_error($data)) { return $data; }
    if ($action === 'due') {
        $reviews = ll_tools_wordset_level_course_reviews($wordset_id, $user_id, $data['levels'], $data['members'],
            $data['progress'], [$level => $review_days], $now);
        if (is_wp_error($reviews)) { return $reviews; }
        $selected = array_filter($reviews, static fn(array $candidate): bool => $candidate['due']);
    } else {
        if ($action === 'starred') {
            $wpdb->last_error = '';
            $matches = array_fill_keys(ll_tools_get_user_study_starred_word_ids($user_id), true);
            if ($wpdb->last_error !== '') { return ll_tools_wordset_level_progress_error(); }
        } else {
            $matches = array_filter($data['progress'], 'll_tools_user_progress_word_is_hard');
        }
        $selected = [];
        foreach ($data['members'] as $cid => $members) {
            foreach (array_intersect_key($members, $matches) as $wid => $_) {
                if (isset($selected[$wid])) { continue; }
                $row = $data['progress'][$wid] ?? [];
                $selected[$wid] = ['id' => $wid, 'category_id' => $cid, 'date' => ll_tools_context_review_last_studied_at($row)];
            }
        }
    }
    $selected = array_diff_key($selected, array_fill_keys($excluded, true));
    ll_tools_wordset_level_sort_candidates($selected);
    return ll_tools_wordset_level_exact_practice(array_slice($selected, 0, ll_tools_wordset_level_filter_batch_size(count($selected)), true));
}
