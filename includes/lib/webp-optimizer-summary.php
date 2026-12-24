<?php
if (!defined('WPINC')) { die; }

require_once __DIR__ . '/mutation-job-state.php';
require_once __DIR__ . '/complete-source-reads.php';

const LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK = 'll_tools_webp_optimizer_summary_rebuild';
if (!defined('LL_TOOLS_WEBP_OPTIMIZER_QUEUE_INDEX_CACHE_VERSION_OPTION')) {
    define('LL_TOOLS_WEBP_OPTIMIZER_QUEUE_INDEX_CACHE_VERSION_OPTION', 'll_tools_webp_optimizer_queue_index_cache_version');
}

add_action(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, 'll_tools_webp_optimizer_summary_run');
add_action('deleted_user', 'll_tools_webp_optimizer_summary_cleanup');
add_action('remove_user_from_blog', 'll_tools_webp_optimizer_summary_cleanup', 10, 2);
add_action('ll_tools_epoch_bump_failed', static function ($kind, $id, $key): void {
    if ($kind === 'option' && $key === LL_TOOLS_WEBP_OPTIMIZER_QUEUE_INDEX_CACHE_VERSION_OPTION) {
        ll_tools_atomic_increment_option_epoch('ll_tools_webp_optimizer_summary_failsafe_epoch');
    }
}, 10, 3);

function ll_tools_webp_optimizer_summary_option(int $user_id): string {
    return 'll_tools_webp_optimizer_summary_' . $user_id;
}

function ll_tools_webp_optimizer_summary_cleanup(int $user_id, int $blog_id = 0): void {
    $switch = $blog_id > 0 && $blog_id !== get_current_blog_id();
    if ($switch) { switch_to_blog($blog_id); }
    try {
        delete_option(ll_tools_webp_optimizer_summary_option($user_id));
        wp_clear_scheduled_hook(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, [$user_id]);
    } finally {
        if ($switch) { restore_current_blog(); }
    }
}

function ll_tools_webp_optimizer_summary_source_error(): WP_Error {
    return new WP_Error('ll_tools_webp_optimizer_summary_incomplete');
}

/** Permission is the same as the explicit optimizer page and queue endpoint. */
function ll_tools_webp_optimizer_summary_authorized(int $user_id) {
    return ll_tools_with_complete_source_reads(static function () use ($user_id) {
        global $wpdb;
        $exists = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE ID = %d", $user_id));
        if ($wpdb->last_error !== '') { return ll_tools_webp_optimizer_summary_source_error(); }
        if (!$exists) { return false; }
        wp_cache_delete($user_id, 'user_meta');
        return user_can(new WP_User($user_id), 'view_ll_tools');
    }, 'll_tools_webp_optimizer_summary_source_error');
}

/** No image queries: durable source/privacy epochs plus current viewer/configuration. */
function ll_tools_webp_optimizer_summary_signature() {
    return ll_tools_with_complete_source_reads(static function () {
        global $wpdb;
        $names = [
            LL_TOOLS_WEBP_OPTIMIZER_QUEUE_INDEX_CACHE_VERSION_OPTION,
            'll_tools_webp_optimizer_summary_failsafe_epoch', 'll_tools_wc_cache_epoch',
            'll_tools_wordset_cache_epoch', 'll_tools_structural_failsafe_epoch',
        ];
        $epochs = array_fill_keys($names, 1);
        $slots = implode(',', array_fill(0, count($names), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ({$slots})", $names
        ), ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($rows)) { return ll_tools_webp_optimizer_summary_source_error(); }
        foreach ($rows as $row) { $epochs[$row['option_name']] = max(1, (int) $row['option_value']); }
        wp_cache_delete(get_current_user_id(), 'user_meta');
        $user = new WP_User(get_current_user_id());
        $caps = $user->allcaps;
        ksort($caps);
        return [
            'schema' => 1, 'user_id' => (int) $user->ID, 'caps' => $caps,
            'managed_wordsets' => get_user_meta($user->ID, 'managed_wordsets', true),
            'epochs' => $epochs, 'statuses' => ll_tools_webp_optimizer_post_statuses(),
            'threshold' => ll_tools_webp_optimizer_threshold_bytes(),
            'animated_threshold' => ll_tools_webp_optimizer_animated_webp_threshold_bytes(),
            'encoding' => ll_tools_webp_optimizer_can_encode_webp(),
            'animated_encoding' => ll_tools_webp_optimizer_can_optimize_animated_webp(),
            'mimes' => ll_tools_webp_optimizer_supported_source_mimes(),
        ];
    }, 'll_tools_webp_optimizer_summary_source_error');
}

function ll_tools_webp_optimizer_summary_schedule(int $user_id, int $delay = 1): void {
    if ($user_id > 0 && !wp_next_scheduled(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, [$user_id])) {
        wp_schedule_single_event(time() + max(1, $delay), LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK, [$user_id]);
    }
}

/** Hooks provide immediate invalidation; this only repairs out-of-band file changes. */
function ll_tools_webp_optimizer_summary_ttl(): int {
    return max(MINUTE_IN_SECONDS, min(DAY_IN_SECONDS, (int) apply_filters('ll_tools_webp_optimizer_summary_ttl', HOUR_IN_SECONDS)));
}

function ll_tools_webp_optimizer_summary_fresh(array $snapshot, array $signature): bool {
    return ($snapshot['signature'] ?? null) === $signature && isset($snapshot['count'], $snapshot['built_at'])
        && (int) $snapshot['built_at'] + ll_tools_webp_optimizer_summary_ttl() > time();
}

/** Global notices only read a count; the explicit optimizer still builds its exact queue. */
function ll_tools_get_webp_optimizer_summary_snapshot(): array {
    if (!get_current_user_id() || !current_user_can('view_ll_tools')) {
        return ['status' => 'unavailable', 'count' => null];
    }
    $user_id = (int) get_current_user_id();
    try {
        $signature = ll_tools_webp_optimizer_summary_signature();
        $state = ll_tools_mutation_job_read_option(ll_tools_webp_optimizer_summary_option($user_id));
        $snapshot = is_array($state) && is_array($state['snapshot'] ?? null) ? $state['snapshot'] : [];
        if (!is_wp_error($signature) && ll_tools_webp_optimizer_summary_fresh($snapshot, $signature)) {
            return ['status' => 'ready', 'count' => max(0, (int) $snapshot['count'])];
        }
    } catch (Throwable $error) {
        // The former notice also contained optimizer/filter failures locally.
    }
    ll_tools_webp_optimizer_summary_schedule($user_id);
    return ['status' => 'pending', 'count' => null];
}

/** @return array|WP_Error A readable image, an excluded image, or an incomplete source read. */
function ll_tools_webp_optimizer_read_queue_item(int $id, bool $with_presentation = true) {
    return ll_tools_with_complete_source_reads(static function () use ($id, $with_presentation) {
        $item = ll_tools_webp_optimizer_build_item($id, $complete, $with_presentation);
        return $complete ? $item : ll_tools_webp_optimizer_summary_source_error();
    }, 'll_tools_webp_optimizer_summary_source_error');
}

/** One bounded image page, using the optimizer's exact visibility and conversion predicates. */
function ll_tools_webp_optimizer_summary_step(array $state) {
    global $wpdb;
    $limit = max(1, min(25, (int) apply_filters('ll_tools_webp_optimizer_summary_batch_size', 25)));
    $statuses = $state['signature']['statuses'];
    $slots = implode(',', array_fill(0, count($statuses), '%s'));
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'word_images' AND post_status IN ({$slots}) AND ID > %d ORDER BY ID ASC LIMIT %d",
        array_merge($statuses, [(int) $state['cursor'], $limit])
    ));
    if ($wpdb->last_error !== '') { return ll_tools_webp_optimizer_summary_source_error(); }
    foreach ($ids as $id) {
        // Check each item's final query before the next cached item can clear
        // last_error in its own permission helpers.
        $item = ll_tools_webp_optimizer_read_queue_item((int) $id, false);
        if (is_wp_error($item)) { return $item; }
        if (!empty($item['needs_conversion'])) { $state['count']++; }
        $state['cursor'] = (int) $id;
    }
    if (count($ids) < $limit) {
        $state['phase'] = 'complete';
        $state['snapshot'] = ['signature' => $state['signature'], 'count' => $state['count'], 'built_at' => time()];
    }
    return $state;
}

/** Make useful cron progress without turning a scheduled invocation into a full scan. */
function ll_tools_webp_optimizer_summary_run(int $user_id): void {
    $deadline = microtime(true) + 2.0;
    for ($step = 0; $step < 20; $step++) {
        if (ll_tools_webp_optimizer_summary_rebuild($user_id) !== true) { return; }
        $state = ll_tools_mutation_job_read_option(ll_tools_webp_optimizer_summary_option($user_id));
        if (!is_array($state) || ($state['phase'] ?? '') === 'complete' || microtime(true) >= $deadline) { return; }
    }
}

function ll_tools_webp_optimizer_summary_rebuild(int $user_id) {
    $previous_user_id = get_current_user_id();
    $lease = [];
    $retry = false;
    try {
        $authorized = ll_tools_webp_optimizer_summary_authorized($user_id);
        if (is_wp_error($authorized)) { $retry = true; return $authorized; }
        if (!$authorized) { ll_tools_webp_optimizer_summary_cleanup($user_id); return false; }
        wp_set_current_user(0);
        wp_set_current_user($user_id);
        // Admin code is normally absent from cron; load only for an authorized job.
        require_once dirname(__DIR__) . '/admin/image-webp-optimizer-admin.php';
        $retry = true;
        $lease = ll_tools_mutation_job_acquire('webp-summary', (string) $user_id);
        if (is_wp_error($lease)) { return $lease; }
        $option = ll_tools_webp_optimizer_summary_option($user_id);
        $old = ll_tools_mutation_job_read_option($option);
        if (is_wp_error($old)) { return $old; }
        $signature = ll_tools_webp_optimizer_summary_signature();
        if (is_wp_error($signature)) { return $signature; }
        $state = is_array($old) ? $old : [];
        $snapshot = is_array($state['snapshot'] ?? null) ? $state['snapshot'] : [];
        if (ll_tools_webp_optimizer_summary_fresh($snapshot, $signature)) { $retry = false; return true; }
        if (($state['signature'] ?? null) !== $signature || ($state['phase'] ?? '') === 'complete') {
            $state = ['signature' => $signature, 'phase' => 'images', 'cursor' => 0, 'count' => 0, 'snapshot' => $snapshot];
        }
        $next = ll_tools_with_complete_source_reads(static function () use ($state) {
            return ll_tools_webp_optimizer_summary_step($state);
        }, 'll_tools_webp_optimizer_summary_source_error');
        if (is_wp_error($next)) { return $next; }
        if (ll_tools_webp_optimizer_summary_signature() !== $signature) { return ll_tools_webp_optimizer_summary_source_error(); }
        $saved = ll_tools_mutation_job_write_option($option, $next, $lease, $old === null ? false : $old);
        if (is_wp_error($saved)) { return $saved; }
        // Deletion/revocation can happen inside the very first checkpoint hook.
        $authorized = ll_tools_webp_optimizer_summary_authorized($user_id);
        if (is_wp_error($authorized)) { return $authorized; }
        if (!$authorized) { ll_tools_webp_optimizer_summary_cleanup($user_id); $retry = false; return false; }
        if (ll_tools_webp_optimizer_summary_signature() !== $signature) { return ll_tools_webp_optimizer_summary_source_error(); }
        $retry = $next['phase'] !== 'complete';
        return true;
    } catch (Throwable $error) {
        return ll_tools_webp_optimizer_summary_source_error();
    } finally {
        if ($retry) {
            // A failed checkpoint can return before the post-write account
            // check, including when deletion happened inside its filters.
            $authorized = ll_tools_webp_optimizer_summary_authorized($user_id);
            if ($authorized === false) { ll_tools_webp_optimizer_summary_cleanup($user_id); }
            else { ll_tools_webp_optimizer_summary_schedule($user_id, 5); }
        }
        if (is_array($lease) && !empty($lease)) { ll_tools_mutation_job_release($lease); }
        wp_set_current_user($previous_user_id);
    }
}

function ll_tools_webp_optimizer_get_queue_index_cache_version(): int {
    if (isset($GLOBALS['ll_tools_webp_optimizer_queue_index_cache_version'])) {
        return max(1, (int) $GLOBALS['ll_tools_webp_optimizer_queue_index_cache_version']);
    }

    $version = (int) get_option((string) LL_TOOLS_WEBP_OPTIMIZER_QUEUE_INDEX_CACHE_VERSION_OPTION, 1);
    $version = max(1, $version);
    $GLOBALS['ll_tools_webp_optimizer_queue_index_cache_version'] = $version;

    return $version;
}

function ll_tools_webp_optimizer_bump_queue_index_cache_version(): void {
    $next = ll_tools_atomic_increment_option_epoch(LL_TOOLS_WEBP_OPTIMIZER_QUEUE_INDEX_CACHE_VERSION_OPTION);
    $GLOBALS['ll_tools_webp_optimizer_queue_index_cache_version'] = $next;
}

function ll_tools_webp_optimizer_maybe_bump_queue_index_for_post(int $post_id): void {
    $post_type = get_post_type($post_id);
    if ($post_type === 'word_images' || $post_type === 'attachment') {
        ll_tools_webp_optimizer_bump_queue_index_cache_version();
    }
}
add_action('save_post_word_images', 'll_tools_webp_optimizer_maybe_bump_queue_index_for_post', 30, 1);
add_action('save_post_attachment', 'll_tools_webp_optimizer_maybe_bump_queue_index_for_post', 30, 1);
add_action('before_delete_post', 'll_tools_webp_optimizer_maybe_bump_queue_index_for_post', 30, 1);
add_action('delete_post', 'll_tools_webp_optimizer_maybe_bump_queue_index_for_post', 30, 1);

function ll_tools_webp_optimizer_maybe_bump_queue_index_for_terms($object_id, $terms, $tt_ids, $taxonomy): void {
    if (!in_array((string) $taxonomy, ['word-category', 'wordset'], true)) {
        return;
    }

    if (get_post_type((int) $object_id) !== 'word_images') {
        return;
    }

    ll_tools_webp_optimizer_bump_queue_index_cache_version();
}
add_action('set_object_terms', 'll_tools_webp_optimizer_maybe_bump_queue_index_for_terms', 30, 4);

function ll_tools_webp_optimizer_maybe_bump_queue_index_for_meta($meta_id, $object_id, $meta_key): void {
    $watched_meta_keys = [
        '_thumbnail_id',
        '_wp_attached_file',
        '_wp_attachment_metadata',
        '_ll_tools_external_source_url',
        LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY,
    ];
    if (!in_array((string) $meta_key, $watched_meta_keys, true)) {
        return;
    }

    ll_tools_webp_optimizer_maybe_bump_queue_index_for_post((int) $object_id);
}
add_action('added_post_meta', 'll_tools_webp_optimizer_maybe_bump_queue_index_for_meta', 30, 3);
add_action('updated_post_meta', 'll_tools_webp_optimizer_maybe_bump_queue_index_for_meta', 30, 3);
add_action('deleted_post_meta', 'll_tools_webp_optimizer_maybe_bump_queue_index_for_meta', 30, 3);

add_action('deleted_term_relationships', static function ($object_id, $tt_ids, $taxonomy): void {
    ll_tools_webp_optimizer_maybe_bump_queue_index_for_terms($object_id, [], $tt_ids, $taxonomy);
}, 30, 3);
