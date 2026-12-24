<?php
if (!defined('WPINC')) { die; }

require_once __DIR__ . '/mutation-job-state.php';
require_once __DIR__ . '/complete-source-reads.php';

const LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK = 'll_tools_admin_quiz_count_rebuild';
add_action(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, 'll_tools_admin_quiz_count_run_scheduled');
add_action('deleted_user', 'll_tools_admin_quiz_count_cleanup');
add_action('remove_user_from_blog', 'll_tools_admin_quiz_count_cleanup', 10, 2);

// A committed draft mutation must invalidate the count even if its primary
// generation cannot advance. Keep this fallback independent of public quizzes.
add_action('ll_tools_epoch_bump_failed', static function ($kind, $id, $key): void {
    if ($kind === 'option' && $key === 'll_tools_admin_quiz_count_epoch') {
        ll_tools_atomic_increment_option_epoch('ll_tools_admin_quiz_count_failsafe_epoch');
    }
}, 10, 3);

/** Quiz epochs intentionally omit unpublished content; this count includes it. */
function ll_tools_admin_quiz_count_invalidate_post(int $post_id, $post = null): void {
    $post = $post instanceof WP_Post ? $post : get_post($post_id);
    if (!$post || !in_array($post->post_type, ['words', 'word_audio', 'll_prompt_card'], true)) { return; }
    if ($post->post_status !== 'publish' || $post->post_type === 'word_audio') {
        ll_tools_atomic_increment_option_epoch('ll_tools_admin_quiz_count_epoch');
    }
}
add_action('wp_after_insert_post', 'll_tools_admin_quiz_count_invalidate_post', 20, 2);
add_action('deleted_post', 'll_tools_admin_quiz_count_invalidate_post', 20, 2);

function ll_tools_admin_quiz_count_invalidate_relationships(int $post_id, $terms, $tt_ids, string $taxonomy): void {
    if (in_array($taxonomy, ['wordset', 'word-category', 'recording_type'], true)) {
        ll_tools_admin_quiz_count_invalidate_post($post_id);
    }
}
add_action('set_object_terms', 'll_tools_admin_quiz_count_invalidate_relationships', 20, 4);
add_action('deleted_term_relationships', static function ($post_id, $tt_ids, $taxonomy): void {
    ll_tools_admin_quiz_count_invalidate_relationships((int) $post_id, [], $tt_ids, (string) $taxonomy);
}, 20, 3);

function ll_tools_admin_quiz_count_invalidate_meta($meta_id, int $post_id, string $key): void {
    $type = get_post_type($post_id);
    if (($type === 'word_audio' && $key === 'audio_file_path')
        || ($type === 'll_prompt_card' && strpos($key, '_ll_prompt_card_') === 0)) {
        ll_tools_atomic_increment_option_epoch('ll_tools_admin_quiz_count_epoch');
    }
}
add_action('added_post_meta', 'll_tools_admin_quiz_count_invalidate_meta', 20, 3);
add_action('updated_post_meta', 'll_tools_admin_quiz_count_invalidate_meta', 20, 3);
add_action('deleted_post_meta', 'll_tools_admin_quiz_count_invalidate_meta', 20, 3);

function ll_tools_admin_quiz_count_option(int $user_id): string {
    return 'll_tools_admin_quiz_count_' . $user_id;
}

/** Exact user/site cleanup; never scan other viewers' snapshots. */
function ll_tools_admin_quiz_count_cleanup(int $user_id, int $blog_id = 0): void {
    $switch = $blog_id > 0 && $blog_id !== get_current_blog_id();
    if ($switch) { switch_to_blog($blog_id); }
    try {
        delete_option(ll_tools_admin_quiz_count_option($user_id));
        wp_clear_scheduled_hook(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$user_id]);
    } finally {
        if ($switch) { restore_current_blog(); }
    }
}

/** Null means unavailable storage, never proof that an account was deleted. */
function ll_tools_admin_quiz_count_user_exists(int $user_id): ?bool {
    global $wpdb;
    $id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE ID = %d", $user_id));
    return $wpdb->last_error !== '' ? null : $id !== null;
}

/** Re-read capabilities after checkpoint hooks; cached WP_User objects can outlive removal. */
function ll_tools_admin_quiz_count_viewer_authorized(int $user_id) {
    return ll_tools_with_complete_source_reads(static function () use ($user_id) {
        $exists = ll_tools_admin_quiz_count_user_exists($user_id);
        if ($exists === null) { return ll_tools_admin_quiz_count_source_error(); }
        if (!$exists) { return false; }
        wp_cache_delete($user_id, 'user_meta');
        return user_can(new WP_User($user_id), 'view_ll_tools');
    }, 'll_tools_admin_quiz_count_source_error');
}

function ll_tools_admin_quiz_count_source_error(): WP_Error {
    // Internal retry state; the notice presents one translated pending message.
    return new WP_Error('ll_tools_admin_quiz_count_incomplete');
}

/** Cheap freshness identity, including the canonical viewer-sensitive quiz epochs. */
function ll_tools_admin_quiz_count_signature() {
    return ll_tools_with_complete_source_reads(static function () {
        global $wpdb;
        ll_tools_epoch_request_cache_reset();
        // Epoch helpers deliberately fall back on read failure for existing
        // callers. Publication instead requires one verified complete read.
        $epoch_names = [
            'll_tools_wc_cache_epoch', 'll_tools_wordset_cache_epoch',
            'll_tools_structural_failsafe_epoch', 'll_tools_quiz_content_cache_epoch',
            'll_tools_quiz_content_failsafe_epoch',
            'll_tools_admin_quiz_count_epoch', 'll_tools_admin_quiz_count_failsafe_epoch',
        ];
        $epochs = array_fill_keys($epoch_names, 1);
        $placeholders = implode(',', array_fill(0, count($epoch_names), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ({$placeholders})", $epoch_names
        ), ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($rows)) { return ll_tools_admin_quiz_count_source_error(); }
        foreach ($rows as $row) { $epochs[$row['option_name']] = max(1, (int) $row['option_value']); }
        $user = wp_get_current_user();
        $caps = $user->allcaps;
        ksort($caps);
        return [
            'schema' => 1,
            'user_id' => (int) $user->ID,
            'caps' => $caps,
            'managed_wordsets' => get_user_meta($user->ID, 'managed_wordsets', true),
            'epochs' => $epochs,
            'minimum' => max(1, (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ)),
            'statuses' => ll_tools_get_words_admin_list_statuses(),
        ];
    }, 'll_tools_admin_quiz_count_source_error');
}

function ll_tools_admin_quiz_count_schedule(int $user_id, int $delay = 1): void {
    if ($user_id > 0 && !wp_next_scheduled(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$user_id])) {
        wp_schedule_single_event(time() + max(1, $delay), LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK, [$user_id]);
    }
}

/** Notice reads never advance a scan or hydrate category/word inventories. */
function ll_tools_get_admin_quiz_count_snapshot(): array {
    $pending = ['status' => 'pending', 'count' => null];
    if (!get_current_user_id() || !current_user_can('view_ll_tools')) {
        return ['status' => 'unavailable', 'count' => null];
    }
    $user_id = (int) get_current_user_id();
    $signature = ll_tools_admin_quiz_count_signature();
    $state = ll_tools_mutation_job_read_option(ll_tools_admin_quiz_count_option($user_id));
    $snapshot = is_array($state) ? ($state['snapshot'] ?? []) : [];
    if (!is_wp_error($signature) && is_array($snapshot)
        && ($snapshot['signature'] ?? null) === $signature
        && isset($snapshot['count'], $snapshot['built_at'])
        && (int) $snapshot['built_at'] + HOUR_IN_SECONDS > time()) {
        return ['status' => 'ready', 'count' => max(0, (int) $snapshot['count'])];
    }
    ll_tools_admin_quiz_count_schedule($user_id);
    return $pending;
}

/** Advance a fixed category page, with resumable raw-item eligibility budgets. */
function ll_tools_admin_quiz_count_category_step(array $state) {
    global $wpdb;
    $limit = max(1, min(25, (int) apply_filters('ll_tools_admin_quiz_count_category_batch_size', 5)));
    if (empty($state['queue'])) {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'word-category' AND term_id > %d ORDER BY term_id ASC LIMIT %d",
            $state['category_cursor'], $limit
        ));
        if ($wpdb->last_error !== '') { return ll_tools_admin_quiz_count_source_error(); }
        if (empty($ids)) { $state['phase'] = 'drafts'; return $state; }
        $complete = true;
        $state['queue'] = ll_tools_get_quizzable_category_candidate_ids([], $state['signature']['minimum'], array_map('intval', $ids), $complete);
        if (!$complete) { return ll_tools_admin_quiz_count_source_error(); }
        $state['category_cursor'] = (int) end($ids);
    }
    $budget = [
        'max_raw_queries' => 4, 'max_raw_rows' => 100,
        'max_prompt_queries' => 2, 'max_prompt_cards' => 25,
        'raw_queries_used' => 0, 'raw_rows_used' => 0,
        'prompt_queries_used' => 0, 'prompt_cards_used' => 0,
    ];
    $processed = 0;
    while (!empty($state['queue']) && $processed++ < $limit) {
        $id = (int) $state['queue'][0];
        $scan = $state['scan'] ?? [];
        $scan['schema'] = 1;
        $scan['enabled'] = true;
        $scan['budget'] = &$budget;
        $complete = true;
        $eligible = ll_can_category_generate_quiz($id, $state['signature']['minimum'], [], $complete, $scan);
        if (!$complete) {
            if (empty($scan['budget_exhausted'])) { return ll_tools_admin_quiz_count_source_error(); }
            $state['scan'] = ['schema' => 1, 'phase' => $scan['phase'] ?? 'primary', 'phases' => $scan['phases'] ?? []];
            break;
        }
        if ($eligible) { $state['category_ids'][] = $id; }
        array_shift($state['queue']);
        unset($state['scan']);
    }
    return $state;
}

/** Waiting-for-audio drafts are excluded by the same predicate as the Words list. */
function ll_tools_admin_quiz_count_prompt_references(int $word_id, array &$state, int &$remaining, ?bool &$complete = null) {
    global $wpdb;
    $complete = false;
    if ($remaining <= 0) { return false; }
    $cursor = (int) ($state['draft_prompt_cursor'] ?? 0);
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
         WHERE p.post_type = %s AND p.post_status IN ('publish','draft','pending','future','private') AND p.ID > %d
         AND ((pm.meta_key IN (%s,%s) AND pm.meta_value = %s)
              OR (pm.meta_key = %s AND (pm.meta_value LIKE %s OR pm.meta_value LIKE %s)))
         ORDER BY p.ID ASC LIMIT %d",
        LL_TOOLS_PROMPT_CARD_POST_TYPE, $cursor,
        LL_TOOLS_PROMPT_CARD_PROMPT_IMAGE_WORD_ID_META_KEY, LL_TOOLS_PROMPT_CARD_CORRECT_ANSWER_WORD_ID_META_KEY, (string) $word_id,
        LL_TOOLS_PROMPT_CARD_WRONG_ANSWER_WORD_IDS_META_KEY,
        '%' . $wpdb->esc_like('i:' . $word_id . ';') . '%', '%' . $wpdb->esc_like('"' . $word_id . '"') . '%', $remaining
    ));
    if ($wpdb->last_error !== '') { return ll_tools_admin_quiz_count_source_error(); }
    $limit = $remaining;
    $remaining -= count($ids);
    foreach ($ids as $id) {
        $source_complete = true;
        $allows = ll_tools_prompt_card_reference_allows_no_audio((int) $id, $source_complete);
        if (!$source_complete) { return ll_tools_admin_quiz_count_source_error(); }
        if ($allows) { $complete = true; return true; }
    }
    if (!empty($ids)) { $state['draft_prompt_cursor'] = (int) end($ids); }
    $complete = count($ids) < $limit;
    return false;
}

function ll_tools_admin_quiz_count_draft_step(array $state) {
    global $wpdb;
    $limit = max(1, min(100, (int) apply_filters('ll_tools_admin_quiz_count_draft_batch_size', 25)));
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'words' AND post_status = 'draft' AND ID > %d ORDER BY ID ASC LIMIT %d",
        $state['draft_cursor'], $limit
    ));
    if ($wpdb->last_error !== '') { return ll_tools_admin_quiz_count_source_error(); }
    $prompt_remaining = 25;
    foreach ((array) $ids as $id) {
        // First apply the ordinary category/audio checks with prompt references
        // disabled. Only potentially waiting words need the resumable lookup.
        $source_complete = true;
        $waiting = ll_tools_is_word_waiting_for_published_audio((int) $id, false, $source_complete);
        if (!$source_complete) { return ll_tools_admin_quiz_count_source_error(); }
        if ($waiting) {
            $complete = true;
            $no_audio_reference = ll_tools_admin_quiz_count_prompt_references((int) $id, $state, $prompt_remaining, $complete);
            if (is_wp_error($no_audio_reference)) { return $no_audio_reference; }
            if (!$complete) { return $state; }
            $waiting = !$no_audio_reference;
        }
        if ($waiting) {
            $state['audio_waiting_ids'][] = (int) $id;
        }
        $state['draft_cursor'] = (int) $id;
        unset($state['draft_prompt_cursor']);
    }
    if (count($ids) < $limit) { $state['phase'] = 'count'; }
    return $state;
}

/** Amortize cron delivery while each step retains its own bounded checkpoint. */
function ll_tools_admin_quiz_count_run_scheduled(int $user_id) {
    $deadline = microtime(true) + 2.0;
    for ($step = 0; $step < 20 && microtime(true) < $deadline; $step++) {
        $result = ll_tools_admin_quiz_count_rebuild($user_id);
        if ($result !== true) { return $result; }
        $state = ll_tools_mutation_job_read_option(ll_tools_admin_quiz_count_option($user_id));
        if (is_wp_error($state)) { return $state; }
        if (!is_array($state) || ($state['phase'] ?? '') === 'complete') { return true; }
    }
    return true;
}

/** One bounded step owns its checkpoint through publication and retry scheduling. */
function ll_tools_admin_quiz_count_rebuild(int $user_id) {
    $previous_user_id = (int) get_current_user_id();
    $lease = [];
    $retry = false;
    try {
        $authorized = ll_tools_admin_quiz_count_viewer_authorized($user_id);
        if ($authorized !== true) { $retry = is_wp_error($authorized) && $user_id > 0; return $authorized; }
        wp_set_current_user(0);
        wp_set_current_user($user_id);
        if ($user_id <= 0 || !current_user_can('view_ll_tools')) { return false; }
        $retry = true;
        $lease = ll_tools_mutation_job_acquire('admin-quiz-count', (string) $user_id);
        if (is_wp_error($lease)) { return $lease; }
        $option = ll_tools_admin_quiz_count_option($user_id);
        $old = ll_tools_mutation_job_read_option($option);
        if (is_wp_error($old)) { return $old; }
        $signature = ll_tools_admin_quiz_count_signature();
        if (is_wp_error($signature)) { return $signature; }
        $state = is_array($old) ? $old : [];
        $snapshot = $state['snapshot'] ?? [];
        if (($snapshot['signature'] ?? null) === $signature
            && (int) ($snapshot['built_at'] ?? 0) + HOUR_IN_SECONDS > time()) {
            $retry = false;
            return true;
        }
        if (($state['signature'] ?? null) !== $signature || ($state['phase'] ?? '') === 'complete') {
            $state = [
                'signature' => $signature, 'snapshot' => $snapshot,
                'phase' => 'categories', 'category_cursor' => 0, 'draft_cursor' => 0,
                'queue' => [], 'category_ids' => [], 'audio_waiting_ids' => [],
            ];
        }
        $next = ll_tools_with_complete_source_reads(static function () use ($state) {
            if ($state['phase'] === 'categories') { return ll_tools_admin_quiz_count_category_step($state); }
            if ($state['phase'] === 'drafts') { return ll_tools_admin_quiz_count_draft_step($state); }
            $query = new WP_Query(ll_tools_get_words_without_quizzable_categories_query_args(
                ['cache_results' => false, 'update_post_meta_cache' => false, 'update_post_term_cache' => false],
                $state['category_ids'], $state['audio_waiting_ids']
            ));
            $state['snapshot'] = ['signature' => $state['signature'], 'count' => max(0, (int) $query->found_posts), 'built_at' => time()];
            $state['phase'] = 'complete';
            unset($state['category_ids'], $state['audio_waiting_ids'], $state['queue'], $state['scan']);
            return $state;
        }, 'll_tools_admin_quiz_count_source_error');
        if (is_wp_error($next)) { return $next; }
        if (ll_tools_admin_quiz_count_signature() !== $signature || !current_user_can('view_ll_tools')) {
            return ll_tools_admin_quiz_count_source_error();
        }
        $saved = ll_tools_mutation_job_write_option($option, $next, $lease, $old === null ? false : $old);
        if (is_wp_error($saved)) { return $saved; }
        // Account/site removal can run inside checkpoint filters, including
        // the first option, where an expected-absent CAS alone cannot fence it.
        $authorized = ll_tools_admin_quiz_count_viewer_authorized($user_id);
        if (is_wp_error($authorized)) { return $authorized; }
        if (!$authorized) {
            ll_tools_admin_quiz_count_cleanup($user_id);
            $retry = false;
            return false;
        }
        $retry = $next['phase'] !== 'complete';
        return true;
    } catch (Throwable $error) {
        return ll_tools_admin_quiz_count_source_error();
    } finally {
        if ($retry && ll_tools_admin_quiz_count_user_exists($user_id) !== false) {
            ll_tools_admin_quiz_count_schedule($user_id, 5);
        }
        if (is_array($lease) && !empty($lease)) { ll_tools_mutation_job_release($lease); }
        wp_set_current_user($previous_user_id);
    }
}
