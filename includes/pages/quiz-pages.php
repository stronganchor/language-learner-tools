<?php
// /includes/pages/quiz-pages.php
if (!defined('WPINC')) { die; }
require_once dirname(__DIR__) . '/lib/mutation-job-state.php';
require_once dirname(__DIR__) . '/lib/simple-quiz.php';

/**
 * This single module handles:
 * - Building quiz page HTML (via a template)
 * - Creating/updating/removing pages per word-category
 * - Daily + on-change resync
 * - Admin UI (manual cleanup button / forced cleanup)
 * - Targeted asset enqueue for quiz pages
 */

if (!defined('LL_TOOLS_QUIZ_PAGE_POST_TYPE')) {
    define('LL_TOOLS_QUIZ_PAGE_POST_TYPE', 'll_quiz_page');
}
if (!defined('LL_TOOLS_QUIZ_PAGE_CATEGORY_META')) {
    define('LL_TOOLS_QUIZ_PAGE_CATEGORY_META', '_ll_tools_word_category_id');
}
if (!defined('LL_TOOLS_QUIZ_PAGE_STORAGE_OPTION')) {
    define('LL_TOOLS_QUIZ_PAGE_STORAGE_OPTION', 'll_tools_quiz_page_storage_schema');
}
if (!defined('LL_TOOLS_QUIZ_PAGE_REWRITE_OPTION')) {
    define('LL_TOOLS_QUIZ_PAGE_REWRITE_OPTION', 'll_tools_quiz_page_rewrite_schema');
}
if (!defined('LL_TOOLS_QUIZ_PAGE_SCHEMA_VERSION')) {
    define('LL_TOOLS_QUIZ_PAGE_SCHEMA_VERSION', '2');
}

/**
 * Generated quiz pages live in a dedicated CPT so they do not clutter normal Pages.
 * Legacy Page records with LL_TOOLS_QUIZ_PAGE_CATEGORY_META are still read during migration.
 */
function ll_tools_register_quiz_page_post_type(): void {
    $labels = [
        'name'                  => esc_html__('Quiz Pages', 'll-tools-text-domain'),
        'singular_name'         => esc_html__('Quiz Page', 'll-tools-text-domain'),
        'menu_name'             => esc_html__('Quiz Pages', 'll-tools-text-domain'),
        'name_admin_bar'        => esc_html__('Quiz Page', 'll-tools-text-domain'),
        'edit_item'             => esc_html__('View Generated Quiz Page', 'll-tools-text-domain'),
        'view_item'             => esc_html__('View Quiz Page', 'll-tools-text-domain'),
        'search_items'          => esc_html__('Search Quiz Pages', 'll-tools-text-domain'),
        'not_found'             => esc_html__('No quiz pages found', 'll-tools-text-domain'),
        'not_found_in_trash'    => esc_html__('No quiz pages found in Trash', 'll-tools-text-domain'),
        'all_items'             => esc_html__('Quiz Pages', 'll-tools-text-domain'),
        'filter_items_list'     => esc_html__('Filter quiz pages list', 'll-tools-text-domain'),
        'items_list_navigation' => esc_html__('Quiz pages list navigation', 'll-tools-text-domain'),
        'items_list'            => esc_html__('Quiz pages list', 'll-tools-text-domain'),
    ];

    register_post_type(LL_TOOLS_QUIZ_PAGE_POST_TYPE, [
        'label'               => esc_html__('Quiz Pages', 'll-tools-text-domain'),
        'labels'              => $labels,
        'description'         => esc_html__('Program-managed public quiz pages generated from word categories.', 'll-tools-text-domain'),
        'public'              => true,
        'publicly_queryable'  => true,
        'show_ui'             => true,
        'show_in_menu'        => true,
        'show_in_admin_bar'   => false,
        'show_in_nav_menus'   => false,
        'exclude_from_search' => true,
        'has_archive'         => false,
        'show_in_rest'        => false,
        'rewrite'             => [
            'slug'       => sanitize_title(apply_filters('ll_tools_quiz_parent_slug', 'quiz')),
            'with_front' => false,
        ],
        'query_var'           => 'll_quiz_page',
        'capability_type'     => 'post',
        'map_meta_cap'        => true,
        'capabilities'        => [
            'create_posts' => 'do_not_allow',
        ],
        'supports'            => ['title'],
    ]);
}
add_action('init', 'll_tools_register_quiz_page_post_type', 0);

/**
 * @return string[]
 */
function ll_tools_get_quiz_page_post_types(bool $include_legacy_pages = true): array {
    $post_types = [LL_TOOLS_QUIZ_PAGE_POST_TYPE];
    if ($include_legacy_pages) {
        $post_types[] = 'page';
    }

    return array_values(array_unique(array_filter($post_types)));
}

/**
 * @param string|string[] $post_status
 * @return int[]
 */
function ll_tools_get_quiz_page_ids_for_category(int $category_id, $post_status = ['publish', 'draft', 'pending', 'private'], bool $include_legacy_pages = true, ?bool &$complete = null): array {
    global $wpdb;
    $complete = true;
    $require_complete = func_num_args() >= 4;
    if ($category_id <= 0) {
        return [];
    }

    $ids = [];
    foreach (ll_tools_get_quiz_page_post_types($include_legacy_pages) as $post_type) {
        $wpdb->last_error = '';
        $matches = get_posts([
            'post_type'      => $post_type,
            'post_status'    => $post_status,
            'meta_key'       => LL_TOOLS_QUIZ_PAGE_CATEGORY_META,
            'meta_value'     => (string) $category_id,
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'no_found_rows'  => true,
            // A failed query must not become a cached empty inventory.
            'cache_results'  => !$require_complete,
        ]);
        if ($wpdb->last_error !== '') {
            $complete = false;
            return [];
        }

        foreach ((array) $matches as $post_id) {
            $post_id = (int) $post_id;
            if ($post_id > 0) {
                $ids[] = $post_id;
            }
        }
    }

    return array_values(array_unique($ids));
}

function ll_tools_mark_quiz_page_rewrite_flush_needed(): void {
    set_transient('ll_tools_quiz_page_flush_rewrite', 1, 10 * MINUTE_IN_SECONDS);
}

function ll_tools_maybe_schedule_quiz_page_rewrite_flush(): void {
    $stored_version = (string) get_option(LL_TOOLS_QUIZ_PAGE_REWRITE_OPTION, '');
    if ($stored_version === LL_TOOLS_QUIZ_PAGE_SCHEMA_VERSION) {
        return;
    }

    ll_tools_mark_quiz_page_rewrite_flush_needed();
    update_option(LL_TOOLS_QUIZ_PAGE_REWRITE_OPTION, LL_TOOLS_QUIZ_PAGE_SCHEMA_VERSION, false);
}
add_action('init', 'll_tools_maybe_schedule_quiz_page_rewrite_flush', 5);

function ll_tools_maybe_flush_quiz_page_rewrite_rules(): void {
    if (!get_transient('ll_tools_quiz_page_flush_rewrite')) {
        return;
    }

    flush_rewrite_rules(false);
    delete_transient('ll_tools_quiz_page_flush_rewrite');
}
add_action('admin_init', 'll_tools_maybe_flush_quiz_page_rewrite_rules', 20);

function ll_tools_prepare_quiz_page_post_update(int $post_id, string $slug, string $status = 'publish'): array {
    $slug = sanitize_title($slug);
    if ($slug === '') {
        $slug = 'quiz-page';
    }

    $post = $post_id > 0 ? get_post($post_id) : null;
    $post_status = $post instanceof WP_Post ? (string) $post->post_status : $status;

    return [
        'post_name'   => wp_unique_post_slug($slug, $post_id, $post_status, LL_TOOLS_QUIZ_PAGE_POST_TYPE, 0),
        'post_parent' => 0,
        'post_type'   => LL_TOOLS_QUIZ_PAGE_POST_TYPE,
    ];
}

function ll_tools_migrate_legacy_quiz_pages_to_post_type(): int {
    $legacy_pages = get_posts([
        'post_type'      => 'page',
        'post_status'    => ['publish', 'draft', 'pending', 'private', 'trash'],
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_key'       => LL_TOOLS_QUIZ_PAGE_CATEGORY_META,
        'orderby'        => 'ID',
        'order'          => 'ASC',
        'no_found_rows'  => true,
    ]);

    $migrated = 0;
    foreach ((array) $legacy_pages as $page_id) {
        $page_id = (int) $page_id;
        if ($page_id <= 0) {
            continue;
        }

        $page = get_post($page_id);
        if (!($page instanceof WP_Post) || $page->post_type !== 'page') {
            continue;
        }

        $update = ll_tools_prepare_quiz_page_post_update($page_id, (string) $page->post_name, (string) $page->post_status);
        $update['ID'] = $page_id;

        $result = wp_update_post($update, true);
        if (!is_wp_error($result) && (int) $result > 0) {
            $migrated++;
        }
    }

    if ($migrated > 0) {
        ll_tools_mark_quiz_page_rewrite_flush_needed();
    }

    return $migrated;
}

function ll_tools_maybe_migrate_legacy_quiz_pages(): void {
    $stored_version = (string) get_option(LL_TOOLS_QUIZ_PAGE_STORAGE_OPTION, '');
    if ($stored_version === LL_TOOLS_QUIZ_PAGE_SCHEMA_VERSION) {
        return;
    }

    ll_tools_migrate_legacy_quiz_pages_to_post_type();
    update_option(LL_TOOLS_QUIZ_PAGE_STORAGE_OPTION, LL_TOOLS_QUIZ_PAGE_SCHEMA_VERSION, false);
}
add_action('admin_init', 'll_tools_maybe_migrate_legacy_quiz_pages', 5);

function ll_tools_hide_legacy_quiz_pages_from_pages_admin(WP_Query $query): void {
    if (!is_admin() || !$query->is_main_query()) {
        return;
    }

    global $pagenow;
    if ($pagenow !== 'edit.php') {
        return;
    }

    $post_type = $query->get('post_type');
    if ($post_type === '') {
        $post_type = 'post';
    }
    if ($post_type !== 'page') {
        return;
    }

    $existing_meta_query = $query->get('meta_query');
    $meta_query = [
        'relation' => 'AND',
        [
            'key'     => LL_TOOLS_QUIZ_PAGE_CATEGORY_META,
            'compare' => 'NOT EXISTS',
        ],
    ];
    if (!empty($existing_meta_query)) {
        $meta_query[] = $existing_meta_query;
    }

    $query->set('meta_query', $meta_query);
}
add_action('pre_get_posts', 'll_tools_hide_legacy_quiz_pages_from_pages_admin');

function ll_tools_quiz_page_admin_columns(array $columns): array {
    $new_columns = [];
    foreach ($columns as $key => $label) {
        $new_columns[$key] = $label;
        if ($key === 'title') {
            $new_columns['ll_quiz_category'] = __('Word Category', 'll-tools-text-domain');
            $new_columns['ll_quiz_public_url'] = __('Public Page', 'll-tools-text-domain');
        }
    }

    return $new_columns;
}
add_filter('manage_' . LL_TOOLS_QUIZ_PAGE_POST_TYPE . '_posts_columns', 'll_tools_quiz_page_admin_columns');

function ll_tools_quiz_page_admin_column_content(string $column, int $post_id): void {
    if ($column === 'll_quiz_category') {
        $term_id = (int) get_post_meta($post_id, LL_TOOLS_QUIZ_PAGE_CATEGORY_META, true);
        $term = $term_id > 0 ? get_term($term_id, 'word-category') : null;
        if ($term instanceof WP_Term && !is_wp_error($term)) {
            $edit_link = get_edit_term_link($term_id, 'word-category', 'words');
            if (is_string($edit_link) && $edit_link !== '') {
                echo '<a href="' . esc_url($edit_link) . '">' . esc_html($term->name) . '</a>';
            } else {
                echo esc_html($term->name);
            }
            echo '<br><span class="description">' . esc_html(sprintf(__('Category ID: %d', 'll-tools-text-domain'), $term_id)) . '</span>';
            return;
        }

        echo esc_html__('Missing category', 'll-tools-text-domain');
        return;
    }

    if ($column === 'll_quiz_public_url') {
        $permalink = get_permalink($post_id);
        if (is_string($permalink) && $permalink !== '') {
            echo '<a class="button button-small" href="' . esc_url($permalink) . '" target="_blank" rel="noopener">' . esc_html__('View', 'll-tools-text-domain') . '</a>';
        }
    }
}
add_action('manage_' . LL_TOOLS_QUIZ_PAGE_POST_TYPE . '_posts_custom_column', 'll_tools_quiz_page_admin_column_content', 10, 2);

function ll_tools_quiz_page_row_actions(array $actions, WP_Post $post): array {
    if ($post->post_type !== LL_TOOLS_QUIZ_PAGE_POST_TYPE) {
        return $actions;
    }

    foreach (['edit', 'inline hide', 'trash', 'delete'] as $key) {
        unset($actions[$key]);
    }

    return $actions;
}
add_filter('post_row_actions', 'll_tools_quiz_page_row_actions', 10, 2);

function ll_tools_quiz_page_admin_edit_notice(): void {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen instanceof WP_Screen || $screen->base !== 'post' || $screen->post_type !== LL_TOOLS_QUIZ_PAGE_POST_TYPE) {
        return;
    }

    echo '<div class="notice notice-info"><p>' . esc_html__('Quiz pages are generated from word categories. Edit the category or its words, then run quiz page sync if the public page needs to be regenerated.', 'll-tools-text-domain') . '</p></div>';
}
add_action('admin_notices', 'll_tools_quiz_page_admin_edit_notice');

/** Helpers */
function ll_qp_is_quiz_page_context() : bool {
    if (!is_singular(ll_tools_get_quiz_page_post_types(true))) return false;
    $post = get_post();
    if (!$post instanceof WP_Post) {
        return false;
    }

    if (!in_array($post->post_type, ll_tools_get_quiz_page_post_types(true), true)) {
        return false;
    }

    return (bool) get_post_meta($post->ID, LL_TOOLS_QUIZ_PAGE_CATEGORY_META, true);
}

if (!defined('LL_TOOLS_QUIZ_PAGE_SYNC_EVENT')) {
    define('LL_TOOLS_QUIZ_PAGE_SYNC_EVENT', 'll_tools_quiz_page_sync_event');
}
if (!defined('LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION')) {
    define('LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION', 'll_tools_quiz_page_sync_state');
}
if (!defined('LL_TOOLS_QUIZ_PAGE_SYNC_LOCK')) {
    define('LL_TOOLS_QUIZ_PAGE_SYNC_LOCK', 'll_tools_quiz_page_sync_lock');
}
if (!defined('LL_TOOLS_QUIZ_PAGE_FULL_SYNC_EVENT')) {
    define('LL_TOOLS_QUIZ_PAGE_FULL_SYNC_EVENT', 'll_tools_quiz_page_full_sync_event');
}
if (!defined('LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION')) {
    define('LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION', 'll_tools_quiz_page_full_sync_request');
}

if (!function_exists('ll_tools_get_category_maintenance_runtime')) {
    /**
     * @return array<string,mixed>
     */
    function &ll_tools_get_category_maintenance_runtime(): array {
        static $state = [
            'defer_depth' => 0,
            'queued_category_ids' => [],
            'synced_quiz_category_ids' => [],
            'synced_vocab_category_ids' => [],
        ];

        return $state;
    }
}

function ll_tools_reset_category_maintenance_runtime(): void {
    $state = &ll_tools_get_category_maintenance_runtime();
    $state = [
        'defer_depth' => 0,
        'queued_category_ids' => [],
        'synced_quiz_category_ids' => [],
        'synced_vocab_category_ids' => [],
    ];
}

function ll_tools_category_maintenance_is_deferred(): bool {
    $state = &ll_tools_get_category_maintenance_runtime();
    return ((int) ($state['defer_depth'] ?? 0)) > 0;
}

/**
 * @param array<int|string> $category_ids
 * @return int[]
 */
function ll_tools_normalize_category_maintenance_ids(array $category_ids): array {
    $normalized = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    })));

    sort($normalized, SORT_NUMERIC);
    return $normalized;
}

/**
 * @param int|array<int|string> $category_ids
 */
function ll_tools_queue_deferred_category_maintenance($category_ids): void {
    $ids = is_array($category_ids) ? $category_ids : [$category_ids];
    $normalized = ll_tools_normalize_category_maintenance_ids($ids);
    if (empty($normalized)) {
        return;
    }

    $state = &ll_tools_get_category_maintenance_runtime();
    if (!isset($state['queued_category_ids']) || !is_array($state['queued_category_ids'])) {
        $state['queued_category_ids'] = [];
    }

    foreach ($normalized as $category_id) {
        $state['queued_category_ids'][$category_id] = true;
    }
}

function ll_tools_begin_deferred_category_maintenance(string $scope = ''): void {
    $state = &ll_tools_get_category_maintenance_runtime();
    $state['defer_depth'] = max(0, (int) ($state['defer_depth'] ?? 0)) + 1;

    if ($scope !== '' && defined('WP_DEBUG') && WP_DEBUG) {
        error_log('LL Tools: Deferring category maintenance for scope "' . $scope . '".');
    }
}

function ll_tools_end_deferred_category_maintenance(bool $flush = true): void {
    $state = &ll_tools_get_category_maintenance_runtime();
    $depth = max(0, (int) ($state['defer_depth'] ?? 0));
    if ($depth <= 0) {
        return;
    }

    $state['defer_depth'] = $depth - 1;
    if ((int) $state['defer_depth'] > 0) {
        return;
    }

    if ($flush) {
        ll_tools_flush_deferred_category_maintenance();
        return;
    }

    $state['queued_category_ids'] = [];
}

/**
 * @return int[]
 */
function ll_tools_flush_deferred_category_maintenance(): array {
    $state = &ll_tools_get_category_maintenance_runtime();
    $queued = isset($state['queued_category_ids']) && is_array($state['queued_category_ids'])
        ? array_keys($state['queued_category_ids'])
        : [];
    $category_ids = ll_tools_normalize_category_maintenance_ids($queued);
    if (empty($category_ids)) {
        return [];
    }

    $failed = [];
    foreach ($category_ids as $category_id) {
        try {
            $result = ll_tools_handle_category_sync_immediate($category_id, true);
            if (is_wp_error($result)) {
                $failed[$category_id] = true;
                unset($state['synced_quiz_category_ids'][$category_id]);
            }
        } catch (Throwable $throwable) {
            $failed[$category_id] = true;
            unset($state['synced_quiz_category_ids'][$category_id]);
        }
    }

    foreach ($category_ids as $category_id) {
        try {
            if (function_exists('ll_tools_sync_vocab_lessons_for_category_immediate')) {
                ll_tools_sync_vocab_lessons_for_category_immediate($category_id, true);
            } elseif (function_exists('ll_tools_sync_vocab_lessons_for_category')) {
                ll_tools_sync_vocab_lessons_for_category($category_id);
            }
        } catch (Throwable $throwable) {
            $failed[$category_id] = true;
            unset($state['synced_vocab_category_ids'][$category_id]);
        }
    }

    foreach ($category_ids as $category_id) {
        if (!isset($failed[$category_id])) {
            unset($state['queued_category_ids'][$category_id]);
        }
    }
    if (!empty($failed)) {
        // Keep request-local retry evidence and also persist both bounded full
        // reconciliation jobs. A maintenance exception must never escape after
        // its originating database mutation has already committed.
        try {
            ll_tools_schedule_quiz_page_full_sync(1, false);
        } catch (Throwable $throwable) {
            // The queued category IDs remain available for another local flush.
        }
        try {
            if (function_exists('ll_tools_schedule_vocab_lesson_full_sync')) {
                ll_tools_schedule_vocab_lesson_full_sync(1);
            }
        } catch (Throwable $throwable) {
            // The queued category IDs remain available for another local flush.
        }
    }

    return array_values(array_filter($category_ids, static function (int $category_id) use ($failed): bool {
        return !isset($failed[$category_id]);
    }));
}

function ll_tools_quiz_page_full_sync_update_request_exact(array $before, array $after): bool {
    global $wpdb;

    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options}
         SET option_value = %s
         WHERE option_name = %s
           AND option_value = %s",
        maybe_serialize($after),
        LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION,
        maybe_serialize($before)
    ));
    wp_cache_delete(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, 'options');
    return $updated === 1 && get_option(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, false) === $after;
}

function ll_tools_quiz_page_full_sync_delete_request_exact($before): bool {
    global $wpdb;

    if ($before === false) {
        return true;
    }
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options}
         WHERE option_name = %s
           AND option_value = %s",
        LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION,
        maybe_serialize($before)
    ));
    wp_cache_delete(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, 'options');
    return $deleted === 1 || get_option(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, false) === false;
}

/**
 * Persist one coalesced full-pass request without allowing a later ordinary
 * request to weaken a pending forced orphan cleanup.
 */
function ll_tools_request_quiz_page_full_sync(bool $delete_orphans = false): array {
    $token = strtolower(wp_generate_password(24, false, false));
    $requested_at = time();

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $existing = get_option(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, false);
        $request = [
            'schema' => 1,
            'token' => $token,
            'delete_orphans' => $delete_orphans || (is_array($existing) && !empty($existing['delete_orphans'])),
            'requested_at' => $requested_at,
        ];

        if ($existing === false) {
            $saved = add_option(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, $request, '', false);
        } elseif (is_array($existing)) {
            $saved = ll_tools_quiz_page_full_sync_update_request_exact($existing, $request);
        } else {
            $saved = ll_tools_quiz_page_full_sync_delete_request_exact($existing)
                && add_option(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, $request, '', false);
        }
        wp_cache_delete(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, 'options');
        if (!$saved) {
            continue;
        }

        $stored = get_option(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, false);
        if (is_array($stored) && hash_equals($token, (string) ($stored['token'] ?? ''))) {
            return $stored;
        }
    }

    return [];
}

function ll_tools_schedule_quiz_page_sync_event(int $delay = 1): bool {
    if (!wp_next_scheduled(LL_TOOLS_QUIZ_PAGE_SYNC_EVENT)) {
        wp_schedule_single_event(time() + max(0, $delay), LL_TOOLS_QUIZ_PAGE_SYNC_EVENT);
    }
    return wp_next_scheduled(LL_TOOLS_QUIZ_PAGE_SYNC_EVENT) !== false;
}

function ll_tools_schedule_quiz_page_full_sync_follow_up(int $delay = MINUTE_IN_SECONDS): bool {
    if (!wp_next_scheduled(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_EVENT)) {
        wp_schedule_single_event(time() + max(1, $delay), LL_TOOLS_QUIZ_PAGE_FULL_SYNC_EVENT);
    }
    return wp_next_scheduled(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_EVENT) !== false;
}

function ll_tools_quiz_page_state_matches_full_sync_request(array $state, array $request): bool {
    return (string) ($state['status'] ?? '') === 'queued'
        && (string) ($state['phase'] ?? '') === 'cleanup'
        && (int) ($state['cursor'] ?? -1) === 0
        && (int) ($state['queued_at'] ?? 0) >= max(1, (int) ($request['requested_at'] ?? 0))
        && (empty($request['delete_orphans']) || !empty($state['delete_orphans']));
}

function ll_tools_run_quiz_page_full_sync_follow_up(): void {
    $request = get_option(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, false);
    if (!is_array($request) || (string) ($request['token'] ?? '') === '') {
        if ($request !== false) {
            ll_tools_quiz_page_full_sync_delete_request_exact($request);
        }
        return;
    }

    // WP-Cron consumes the current event before this callback. Re-arm first so
    // the durable request survives a busy worker, a write failure, or a crash.
    ll_tools_schedule_quiz_page_full_sync_follow_up(MINUTE_IN_SECONDS);

    $state = ll_tools_get_quiz_page_sync_state();
    $is_active = in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true);
    if ($is_active) {
        ll_tools_queue_quiz_page_sync(!empty($request['delete_orphans']), false);
        ll_tools_schedule_quiz_page_sync_event(1);
        return;
    }

    ll_tools_queue_quiz_page_sync(!empty($request['delete_orphans']), false);
    $state = ll_tools_get_quiz_page_sync_state();
    $worker_scheduled = in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true)
        && ll_tools_schedule_quiz_page_sync_event(1);
    if ($worker_scheduled && ll_tools_quiz_page_state_matches_full_sync_request($state, $request)) {
        ll_tools_quiz_page_full_sync_delete_request_exact($request);
    }
}
add_action(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_EVENT, 'll_tools_run_quiz_page_full_sync_follow_up');

function ll_tools_maybe_schedule_quiz_page_full_sync_follow_up(): void {
    $request = get_option(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, false);
    if (is_array($request) && (string) ($request['token'] ?? '') !== '') {
        ll_tools_schedule_quiz_page_full_sync_follow_up(1);
    }
    $state = ll_tools_get_quiz_page_sync_state();
    if (in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true)) {
        ll_tools_schedule_quiz_page_sync_event(1);
    }
}
add_action('admin_init', 'll_tools_maybe_schedule_quiz_page_full_sync_follow_up', 6);

function ll_tools_schedule_quiz_page_full_sync(int $delay = 30, bool $delete_orphans = false): void {
    $delay = max(0, $delay);
    $request = ll_tools_request_quiz_page_full_sync($delete_orphans);
    $state = ll_tools_get_quiz_page_sync_state();
    $is_active = in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true);

    if ($is_active) {
        // Preserve the current cursor. The distinct request event will launch a
        // fresh pass only after this pass is no longer active.
        ll_tools_queue_quiz_page_sync(!empty($request['delete_orphans']) || $delete_orphans, false);
        ll_tools_schedule_quiz_page_sync_event($delay);
        if (!empty($request)) {
            ll_tools_schedule_quiz_page_full_sync_follow_up(max(1, $delay));
        }
        return;
    }

    ll_tools_queue_quiz_page_sync(!empty($request['delete_orphans']) || $delete_orphans, false);
    $state = ll_tools_get_quiz_page_sync_state();
    $worker_scheduled = in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true)
        && ll_tools_schedule_quiz_page_sync_event($delay);
    $consumed = $worker_scheduled
        && !empty($request)
        && ll_tools_quiz_page_state_matches_full_sync_request($state, $request)
        && ll_tools_quiz_page_full_sync_delete_request_exact($request);
    if (!$consumed && !empty($request)) {
        ll_tools_schedule_quiz_page_full_sync_follow_up(max(1, $delay));
    }
}

/** Ensure the daily safety net without chaining another pass behind this one. */
function ll_tools_ensure_daily_quiz_page_full_sync(int $delay = 30): void {
    $request = get_option(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_REQUEST_OPTION, false);
    if (is_array($request) && (string) ($request['token'] ?? '') !== '') {
        ll_tools_schedule_quiz_page_full_sync_follow_up(1);
        return;
    }

    $state = ll_tools_get_quiz_page_sync_state();
    if (in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true)) {
        ll_tools_schedule_quiz_page_sync_event($delay);
        return;
    }

    ll_tools_schedule_quiz_page_full_sync($delay);
}

function ll_tools_quiz_page_enforce_category_access(): void {
    if (!ll_qp_is_quiz_page_context()) {
        return;
    }

    $post = get_post();
    $term_id = $post ? (int) get_post_meta($post->ID, LL_TOOLS_QUIZ_PAGE_CATEGORY_META, true) : 0;
    if ($term_id <= 0) {
        return;
    }

    if (!function_exists('ll_tools_user_can_view_category') || ll_tools_user_can_view_category($term_id)) {
        return;
    }

    global $wp_query;
    if ($wp_query instanceof WP_Query) {
        $wp_query->set_404();
    }
    status_header(404);
    nocache_headers();
}
add_action('template_redirect', 'll_tools_quiz_page_enforce_category_access', 1);

/**
 * Format a human-friendly quiz title for a category.
 *
 * @param int|WP_Term $term
 * @param bool        $include_site_name  Append the site name (useful for share previews on embed pages).
 * @param bool        $use_entity_translation Disable per-locale names when syncing the stored post title.
 * @return string
 */
function ll_tools_get_quiz_title_for_term($term, bool $include_site_name = false, bool $use_entity_translation = true) : string {
    if (!($term instanceof WP_Term)) {
        $term = get_term($term, 'word-category');
    }
    if (!($term instanceof WP_Term) || is_wp_error($term)) return '';

    $display_name = function_exists('ll_tools_get_category_display_name')
        ? ll_tools_get_category_display_name($term, ['use_entity_translation' => $use_entity_translation])
        : $term->name;

    $base_title = sprintf(__('Quiz: %s', 'll-tools-text-domain'), $display_name);
    $site_name  = trim(wp_strip_all_tags((string) get_bloginfo('name')));

    $title = ($include_site_name && $site_name !== '')
        ? sprintf(__('%1$s | %2$s', 'll-tools-text-domain'), $base_title, $site_name)
        : $base_title;

    /**
     * Filter the generated quiz page/embed title.
     *
     * @param string  $title
     * @param string  $display_name
     * @param WP_Term $term
     * @param bool    $include_site_name
     * @param string  $site_name
     */
    return (string) apply_filters('ll_tools_quiz_page_title', $title, $display_name, $term, $include_site_name, $site_name);
}

/**
 * Return the maximum legacy embed category candidates inspected per request.
 */
function ll_tools_legacy_embed_candidate_limit(): int {
    $limit = (int) apply_filters('ll_tools_legacy_embed_candidate_limit', 25);
    return min(100, max(1, $limit));
}

/**
 * Find a bounded list of owned categories whose slug extends a legacy embed slug.
 *
 * The prefix predicate can use the terms.slug index and avoids hydrating every
 * isolated category. Empty lists are cached too, which also avoids repeating a
 * lookup when context resolution reaches the compatibility fallback twice.
 *
 * @return int[]
 */
function ll_tools_get_legacy_embed_candidate_ids(string $legacy_slug, int $wordset_id = 0): array {
    global $wpdb;

    $legacy_slug = sanitize_title($legacy_slug);
    $wordset_id = max(0, $wordset_id);
    if ($legacy_slug === '' || !defined('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY')) {
        return [];
    }

    $category_epoch = function_exists('ll_tools_get_category_cache_epoch')
        ? max(1, (int) ll_tools_get_category_cache_epoch())
        : 1;
    $cache_key = 'legacy_embed_candidates:' . md5(implode('|', [
        $legacy_slug,
        (string) $wordset_id,
        (string) $category_epoch,
        (string) ll_tools_legacy_embed_candidate_limit(),
    ]));
    $cache_found = false;
    $cached = wp_cache_get($cache_key, 'll_tools_quiz_pages', false, $cache_found);
    if ($cache_found && is_array($cached)) {
        return array_values(array_filter(array_map('intval', $cached)));
    }

    $query = "
        SELECT STRAIGHT_JOIN terms.term_id
        FROM {$wpdb->terms} AS terms
        INNER JOIN {$wpdb->term_taxonomy} AS taxonomy
            ON taxonomy.term_id = terms.term_id
            AND taxonomy.taxonomy = %s
        INNER JOIN {$wpdb->termmeta} AS owner_meta
            ON owner_meta.term_id = terms.term_id
            AND owner_meta.meta_key = %s
        WHERE terms.slug LIKE %s
            AND CAST(owner_meta.meta_value AS UNSIGNED) > 0
    ";
    $query_args = [
        'word-category',
        LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY,
        $wpdb->esc_like($legacy_slug . '-') . '%',
    ];

    if ($wordset_id > 0) {
        $query .= ' AND owner_meta.meta_value = %s';
        $query_args[] = (string) $wordset_id;
        $query .= ' ORDER BY terms.term_id ASC';
    } else {
        $query .= ' ORDER BY CAST(owner_meta.meta_value AS UNSIGNED) ASC, terms.term_id ASC';
    }

    $query .= ' LIMIT %d';
    $query_args[] = ll_tools_legacy_embed_candidate_limit();

    $prepared_query = $wpdb->prepare($query, $query_args);
    $candidate_ids = is_string($prepared_query)
        ? $wpdb->get_col($prepared_query)
        : [];
    $candidate_ids = array_values(array_filter(array_map('intval', (array) $candidate_ids)));

    wp_cache_set($cache_key, $candidate_ids, 'll_tools_quiz_pages', 5 * MINUTE_IN_SECONDS);
    return $candidate_ids;
}

/**
 * Resolve a wordset-owned category whose current slug was derived from an old
 * embed slug after the original source category is no longer resolvable.
 *
 * @param string       $embed_category Legacy embed route slug.
 * @param WP_Term|null $wordset_term   Optional explicit wordset term.
 * @param int          $min_word_count Minimum words required to treat the match as usable.
 * @return array{term:WP_Term,wordset_term:WP_Term,wordset:string}|null
 */
function ll_tools_resolve_legacy_embed_isolated_category(string $embed_category, ?WP_Term $wordset_term, int $min_word_count): ?array {
    $legacy_slug = sanitize_title(trim($embed_category));
    if ($legacy_slug === '' || !defined('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY')) {
        return null;
    }

    $owner_wordset_id = $wordset_term instanceof WP_Term
        ? (int) $wordset_term->term_id
        : 0;
    $candidate_ids = ll_tools_get_legacy_embed_candidate_ids($legacy_slug, $owner_wordset_id);
    if (empty($candidate_ids)) {
        return null;
    }

    $prefixes = [
        $legacy_slug . '--',
        $legacy_slug . '-',
    ];
    $best_context = null;
    $best_owner_wordset_id = 0;
    $best_term_id = 0;

    foreach ($candidate_ids as $candidate_id) {
        $term = get_term((int) $candidate_id, 'word-category');
        if (!($term instanceof WP_Term) || $term->taxonomy !== 'word-category') {
            continue;
        }

        $term_slug = sanitize_title((string) $term->slug);
        $matches_legacy_slug = false;
        foreach ($prefixes as $prefix) {
            if (strpos($term_slug, $prefix) === 0 && strlen($term_slug) > strlen($prefix)) {
                $matches_legacy_slug = true;
                break;
            }
        }
        if (!$matches_legacy_slug) {
            continue;
        }

        $owner_wordset_id = function_exists('ll_tools_get_category_wordset_owner_id')
            ? (int) ll_tools_get_category_wordset_owner_id($term)
            : max(0, (int) get_term_meta((int) $term->term_id, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, true));
        if ($owner_wordset_id <= 0) {
            continue;
        }
        if ($wordset_term instanceof WP_Term && $owner_wordset_id !== (int) $wordset_term->term_id) {
            continue;
        }

        $candidate_wordset = $wordset_term instanceof WP_Term
            ? $wordset_term
            : get_term($owner_wordset_id, 'wordset');
        if (!($candidate_wordset instanceof WP_Term) || is_wp_error($candidate_wordset)) {
            continue;
        }

        if (
            function_exists('ll_can_category_generate_quiz')
            && !ll_can_category_generate_quiz($term, $min_word_count, [$owner_wordset_id])
        ) {
            continue;
        }

        $context = [
            'term' => $term,
            'wordset_term' => $candidate_wordset,
            'wordset' => (string) $candidate_wordset->slug,
        ];

        if ($wordset_term instanceof WP_Term) {
            return $context;
        }

        $term_id = (int) $term->term_id;
        if (
            $best_context === null
            || $owner_wordset_id < $best_owner_wordset_id
            || ($owner_wordset_id === $best_owner_wordset_id && $term_id < $best_term_id)
        ) {
            $best_context = $context;
            $best_owner_wordset_id = $owner_wordset_id;
            $best_term_id = $term_id;
        }
    }

    return $best_context;
}

/**
 * Resolve the effective category + wordset context for an embed request.
 *
 * Legacy embed URLs may still point at the source category slug even after the
 * real quiz content moved into a wordset-isolated copy. When no explicit
 * wordset is provided, discover the default wordset first, then re-resolve the
 * category within that wordset so the flashcard widget receives the right slug.
 *
 * @param string $embed_category Embed route category slug or term reference.
 * @param string $wordset_spec   Optional wordset slug|id from the query string.
 * @return array{term:?WP_Term,wordset_term:?WP_Term,wordset:string}
 */
function ll_tools_resolve_embed_quiz_context(string $embed_category, string $wordset_spec = ''): array {
    $embed_category = trim($embed_category);
    $wordset_spec = trim($wordset_spec);
    $min_word_count = (int) apply_filters('ll_tools_quiz_min_words', LL_TOOLS_MIN_WORDS_PER_QUIZ);
    if ($min_word_count < 1) {
        $min_word_count = 1;
    }

    $resolve_wordset_term = static function (string $raw_wordset): ?WP_Term {
        if ($raw_wordset === '') {
            return null;
        }

        $wordset_field = ctype_digit($raw_wordset) ? 'term_id' : 'slug';
        $wordset_value = ctype_digit($raw_wordset) ? (int) $raw_wordset : sanitize_title($raw_wordset);
        $wordset_term = get_term_by($wordset_field, $wordset_value, 'wordset');

        return ($wordset_term instanceof WP_Term && !is_wp_error($wordset_term))
            ? $wordset_term
            : null;
    };

    $resolve_category_term = static function (string $category_ref, ?WP_Term $wordset_term): ?WP_Term {
        if ($category_ref === '') {
            return null;
        }

        if (function_exists('ll_tools_resolve_word_category_term_for_wordsets')) {
            return ll_tools_resolve_word_category_term_for_wordsets(
                $category_ref,
                $wordset_term ? [(int) $wordset_term->term_id] : []
            );
        }

        $term = get_term_by('slug', $category_ref, 'word-category');
        return ($term instanceof WP_Term && !is_wp_error($term)) ? $term : null;
    };

    $wordset_term = $resolve_wordset_term($wordset_spec);
    if ($wordset_term instanceof WP_Term) {
        $wordset_spec = (string) $wordset_term->slug;
    }

    $term = $resolve_category_term($embed_category, $wordset_term);
    if (!($term instanceof WP_Term) && function_exists('ll_tools_resolve_legacy_embed_isolated_category')) {
        $legacy_context = ll_tools_resolve_legacy_embed_isolated_category($embed_category, $wordset_term, $min_word_count);
        if (is_array($legacy_context)) {
            return $legacy_context;
        }
    }

    if (
        $wordset_term === null
        && $term instanceof WP_Term
        && function_exists('ll_get_default_wordset_id_for_category')
    ) {
        $default_wordset_id = ll_get_default_wordset_id_for_category($term, $min_word_count);
        if ($default_wordset_id > 0) {
            $default_wordset_term = get_term($default_wordset_id, 'wordset');
            if ($default_wordset_term instanceof WP_Term && !is_wp_error($default_wordset_term)) {
                $wordset_term = $default_wordset_term;
                $wordset_spec = (string) $default_wordset_term->slug;

                $resolved_term = $resolve_category_term($embed_category, $wordset_term);
                if ($resolved_term instanceof WP_Term) {
                    $term = $resolved_term;
                }
            }
        }
    }

    if (
        function_exists('ll_tools_resolve_legacy_embed_isolated_category')
        && (
            !($term instanceof WP_Term)
            || $wordset_term === null
            || (
                $wordset_term instanceof WP_Term
                && function_exists('ll_can_category_generate_quiz')
                && !ll_can_category_generate_quiz($term, $min_word_count, [(int) $wordset_term->term_id])
            )
        )
    ) {
        $legacy_context = ll_tools_resolve_legacy_embed_isolated_category($embed_category, $wordset_term, $min_word_count);
        if (is_array($legacy_context)) {
            return $legacy_context;
        }
    }

    return [
        'term' => ($term instanceof WP_Term && !is_wp_error($term)) ? $term : null,
        'wordset_term' => ($wordset_term instanceof WP_Term && !is_wp_error($wordset_term)) ? $wordset_term : null,
        'wordset' => $wordset_spec,
    ];
}

/**
 * Ensure the parent "/quiz" page exists and return its ID.
 * If a page with slug "quiz" is in the Trash, automatically restore it
 * (so we never end up with /quiz-2, /quiz-3 duplicates).
 */
function ll_tools_get_or_create_quiz_parent_page() {
    $parent_slug = sanitize_title( apply_filters( 'll_tools_quiz_parent_slug', 'quiz' ) );

    // 1) Any non-trashed match?
    $parent = get_page_by_path( $parent_slug );
    if ( $parent instanceof WP_Post && $parent->post_type === 'page' ) {
        return (int) $parent->ID;
    }

    // 2) Specifically look *inside* the trash.
    $trashed = get_posts( [
        'name'        => $parent_slug,
        'post_type'   => 'page',
        'post_status' => 'trash',
        'numberposts' => 1,
        'post_parent' => 0,
        'fields'      => 'all',
    ] );
    if ( $trashed ) {
        // Un-trash it and return the ID
        $trashed_id = (int) $trashed[0]->ID;
        wp_untrash_post( $trashed_id );
        wp_update_post( [
            'ID'         => $trashed_id,
            'post_name'  => $parent_slug, // ensure slug is correct
            'post_status'=> 'publish',
        ] );
        return $trashed_id;
    }

    // 3) Last resort – create a fresh one.
    $parent_id = wp_insert_post( [
        'post_title'   => ucfirst( $parent_slug ),
        'post_name'    => $parent_slug,
        'post_content' => '',
        'post_status'  => 'publish',
        'post_type'    => 'page',
        'post_parent'  => 0,
    ], true );

    return is_wp_error( $parent_id ) ? 0 : (int) $parent_id;
}

/** Build HTML via template */
function ll_tools_build_quiz_page_content(WP_Term $term) : string {
    if (!function_exists('ll_tools_render_template')) {
        require_once LL_TOOLS_BASE_PATH . 'includes/template-loader.php';
    }

    $vh           = (int) apply_filters('ll_tools_quiz_iframe_vh', 95);
    $src          = home_url('/embed/' . $term->slug);

    if (function_exists('ll_get_default_wordset_id_for_category')) {
        $default_ws_id = ll_get_default_wordset_id_for_category($term, 5);
        if ($default_ws_id > 0) {
            $wordset_term = get_term($default_ws_id, 'wordset');
            if ($wordset_term && !is_wp_error($wordset_term)) {
                $src = add_query_arg('wordset', $wordset_term->slug, $src);
            }
        }
    }

    // Check for mode parameter in URL (support practice, learning, self-check, listening)
    if (isset($_GET['mode']) && in_array($_GET['mode'], ['practice', 'learning', 'self-check', 'listening'], true)) {
        $src = add_query_arg('mode', sanitize_text_field($_GET['mode']), $src);
    }

    $display_name = function_exists('ll_tools_get_category_display_name')
        ? ll_tools_get_category_display_name($term)
        : $term->name;
    ob_start();
    ll_tools_render_template('quiz-page-template.php', [
        'vh'           => $vh,
        'src'          => $src,
        'display_name' => $display_name,
        'iframe_title' => __('Quiz Content', 'll-tools-text-domain'),
        'loading_status' => __('Loading quiz...', 'll-tools-text-domain'),
        'retry_label' => __('Retry', 'll-tools-text-domain'),
        'open_direct_label' => __('Open quiz in a new tab', 'll-tools-text-domain'),
        'slug'         => $term->slug,
    ]);
    return (string) ob_get_clean();
}

function ll_tools_quiz_page_sync_error(): WP_Error {
    return new WP_Error('ll_tools_quiz_page_sync_incomplete', __('Quiz page synchronization will retry after a temporary database error.', 'll-tools-text-domain'));
}

/** Verify identity writes; update_post_meta also returns false when unchanged. */
function ll_tools_quiz_page_store_category_meta(int $post_id, int $category_id): bool {
    global $wpdb;
    $wpdb->last_error = '';
    update_post_meta($post_id, LL_TOOLS_QUIZ_PAGE_CATEGORY_META, (string) $category_id);
    $write_failed = $wpdb->last_error !== '';
    wp_cache_delete($post_id, 'post_meta');
    if ($write_failed) { return false; }
    $values = get_post_meta($post_id, LL_TOOLS_QUIZ_PAGE_CATEGORY_META, false);
    if ($wpdb->last_error !== '' || !$values) {
        wp_cache_delete($post_id, 'post_meta');
        return false;
    }
    foreach ($values as $value) {
        if (!is_scalar($value) || (string) $value !== (string) $category_id) { return false; }
    }
    return true;
}

/** Create or update the page for a category */
function ll_tools_get_or_create_quiz_page_for_category($term_id) {
    global $wpdb;
    $wpdb->last_error = '';
    $term = get_term($term_id, 'word-category');
    if ($wpdb->last_error !== '') { return ll_tools_quiz_page_sync_error(); }
    if (!$term || is_wp_error($term)) {
        return new WP_Error('invalid_term', __('Invalid category.', 'll-tools-text-domain'));
    }

    $child_slug = apply_filters('ll_tools_quiz_child_slug', sanitize_title($term->slug), $term);

    // Find active generated records, preferring the dedicated CPT over legacy Pages.
    $complete = true;
    $active_pages = ll_tools_get_quiz_page_ids_for_category(
        (int) $term->term_id,
        ['publish', 'draft', 'pending', 'private'],
        true,
        $complete
    );
    if (!$complete) { return ll_tools_quiz_page_sync_error(); }

    // Separately find trashed generated records.
    $trashed_pages = ll_tools_get_quiz_page_ids_for_category((int) $term->term_id, 'trash', true, $complete);
    if (!$complete) { return ll_tools_quiz_page_sync_error(); }

    $post_id = 0;
    $title   = ll_tools_get_quiz_title_for_term($term, false, false);
    $content = ll_tools_build_quiz_page_content($term);

    // If we have active (non-trashed) pages, use the first one
    if (!empty($active_pages)) {
        $post_id = (int) $active_pages[0];

        // Update it
        $existing_post = get_post($post_id);
        if ($existing_post) {
            $needs_post_type = ($existing_post->post_type !== LL_TOOLS_QUIZ_PAGE_POST_TYPE);
            $needs_parent = ((int) $existing_post->post_parent !== 0);
            $needs_slug   = ($existing_post->post_name !== $child_slug);

            $update = [
                'ID'           => $post_id,
                'post_title'   => $title,
                'post_content' => $content,
                'post_status'  => 'publish',
                'post_type'    => LL_TOOLS_QUIZ_PAGE_POST_TYPE,
                'post_parent'  => 0,
            ];
            if ($needs_slug || $needs_parent || $needs_post_type) {
                $update = array_merge(
                    $update,
                    ll_tools_prepare_quiz_page_post_update($post_id, $child_slug, 'publish')
                );
            }
            $updated = wp_update_post($update, true);
            if (is_wp_error($updated)) { return $updated; }
            if (!$updated) { return ll_tools_quiz_page_sync_error(); }
            if (!ll_tools_quiz_page_store_category_meta($post_id, (int) $term->term_id)) { return ll_tools_quiz_page_sync_error(); }

            if ($needs_post_type) {
                ll_tools_mark_quiz_page_rewrite_flush_needed();
            }
        } else { return ll_tools_quiz_page_sync_error(); }

        // Trash any duplicate active pages
        foreach (array_slice($active_pages, 1) as $duplicate_id) {
            if (!wp_trash_post((int) $duplicate_id)) { return ll_tools_quiz_page_sync_error(); }
        }

        // Permanently delete any trashed duplicates
        foreach ($trashed_pages as $trash_id) {
            if (!wp_delete_post((int) $trash_id, true)) { return ll_tools_quiz_page_sync_error(); }
        }

    } elseif (!empty($trashed_pages)) {
        // No active pages, but we have trashed ones - restore the first one
        $post_id = (int) $trashed_pages[0];
        if (!wp_untrash_post($post_id)) { return ll_tools_quiz_page_sync_error(); }

        // Update it
        $updated = wp_update_post([
            'ID'           => $post_id,
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => 'publish',
        ] + ll_tools_prepare_quiz_page_post_update($post_id, $child_slug, 'publish'), true);
        if (is_wp_error($updated)) { return $updated; }
        if (!$updated) { return ll_tools_quiz_page_sync_error(); }
        if (!ll_tools_quiz_page_store_category_meta($post_id, (int) $term->term_id)) { return ll_tools_quiz_page_sync_error(); }
        ll_tools_mark_quiz_page_rewrite_flush_needed();

        // Permanently delete any other trashed duplicates
        foreach (array_slice($trashed_pages, 1) as $trash_id) {
            if (!wp_delete_post((int) $trash_id, true)) { return ll_tools_quiz_page_sync_error(); }
        }

    } else {
        // No generated records exist - create a new dedicated quiz page record.
        $unique_slug = wp_unique_post_slug($child_slug, 0, 'publish', LL_TOOLS_QUIZ_PAGE_POST_TYPE, 0);
        $postarr = [
            'post_title'   => $title,
            'post_name'    => $unique_slug,
            'post_content' => $content,
            'post_status'  => 'publish',
            'post_type'    => LL_TOOLS_QUIZ_PAGE_POST_TYPE,
            'post_parent'  => 0,
            'comment_status' => 'closed',
            'ping_status'    => 'closed',
        ];
        $post_id = wp_insert_post($postarr, true);
        if (is_wp_error($post_id)) return $post_id;
        if (!$post_id) { return ll_tools_quiz_page_sync_error(); }
        if (!ll_tools_quiz_page_store_category_meta($post_id, (int) $term->term_id)) {
            // Only this call's new post is disposable. Without identity meta,
            // a retry cannot find it and would create another orphan page.
            $error = ll_tools_quiz_page_sync_error();
            $deleted = wp_delete_post((int) $post_id, true);
            $wpdb->last_error = '';
            $remaining = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID = %d", $post_id));
            if (!$deleted || $remaining !== null || $wpdb->last_error !== '') {
                $error->add_data(['cleanup_failed' => true, 'created_post_id' => (int) $post_id]);
            }
            return $error;
        }
    }

    return $post_id;
}

/** Create/update or remove a page when a category changes */
function ll_tools_handle_category_sync_immediate($term_id, bool $force = false) {
    $term = get_term($term_id);
    if (is_wp_error($term)) {
        return $term;
    }
    if (!$term || $term->taxonomy !== 'word-category') return;

    $category_id = (int) $term->term_id;
    $state = &ll_tools_get_category_maintenance_runtime();
    if (!$force && isset($state['synced_quiz_category_ids'][$category_id])) {
        return;
    }
    $state['synced_quiz_category_ids'][$category_id] = true;

    $eligibility_complete = true;
    $ok = function_exists('ll_can_category_generate_quiz')
        ? ll_can_category_generate_quiz(
            $term,
            LL_TOOLS_MIN_WORDS_PER_QUIZ,
            [],
            $eligibility_complete
        )
        : true;
    if (!$eligibility_complete) {
        unset($state['synced_quiz_category_ids'][$category_id]);
        ll_tools_schedule_quiz_page_full_sync(30, false);
        return;
    }
    if ($ok) {
        $result = ll_tools_get_or_create_quiz_page_for_category($category_id);
        if (is_wp_error($result)) {
            unset($state['synced_quiz_category_ids'][$category_id]);
            return $result;
        }
    } else {
        $existing = ll_tools_get_quiz_page_ids_for_category($category_id, ['publish','draft','pending','private'], true);
        foreach ($existing as $post_id) {
            wp_trash_post((int) $post_id);
        }
    }
}

function ll_tools_handle_category_sync($term_id) {
    $category_id = (int) $term_id;
    if ($category_id <= 0) {
        return;
    }

    if (ll_tools_category_maintenance_is_deferred()) {
        ll_tools_queue_deferred_category_maintenance([$category_id]);
        return;
    }

    ll_tools_handle_category_sync_immediate($category_id);
}

function ll_tools_category_has_active_quiz_page_shell(int $category_id): bool {
    if ($category_id <= 0) {
        return false;
    }

    $existing = ll_tools_get_quiz_page_ids_for_category(
        $category_id,
        ['publish', 'draft', 'pending', 'private'],
        true
    );

    return !empty($existing);
}

function ll_tools_sync_category_shell_for_content_change(int $category_id): void {
    $category_id = (int) $category_id;
    if ($category_id <= 0) {
        return;
    }

    if (ll_tools_category_maintenance_is_deferred()) {
        ll_tools_queue_deferred_category_maintenance([$category_id]);
        return;
    }

    if (ll_tools_category_has_active_quiz_page_shell($category_id)) {
        return;
    }

    ll_tools_handle_category_sync_immediate($category_id);
}

function ll_tools_handle_category_delete($term_id) {
    $existing = ll_tools_get_quiz_page_ids_for_category((int) $term_id, ['publish','draft','pending','private'], true);
    foreach ($existing as $post_id) {
        wp_trash_post((int) $post_id);
    }
}

function ll_tools_get_quiz_page_sync_state(): array {
    $state = get_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION, []);
    return is_array($state) ? $state : [];
}

function ll_tools_queue_quiz_page_sync(bool $delete_orphans = false, bool $restart = true): array {
    $state = ll_tools_get_quiz_page_sync_state();
    $is_active = in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true);
    if ($is_active && !$restart) {
        if ($delete_orphans && empty($state['delete_orphans'])) {
            $state['delete_orphans'] = true;
            update_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION, $state, false);
        }
        return $state;
    }

    $state = [
        'generation' => wp_generate_uuid4(),
        'status' => 'queued',
        'phase' => 'cleanup',
        'cursor' => 0,
        'cleanup_processed' => 0,
        'categories_processed' => 0,
        'removed' => 0,
        'synced' => 0,
        'orphans_deleted' => 0,
        'delete_orphans' => $delete_orphans,
        'queued_at' => time(),
        'completed_at' => 0,
        'message' => '',
    ];
    update_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION, $state, false);
    return $state;
}

function ll_tools_quiz_page_sync_batch_size(): int {
    return max(1, min(100, (int) apply_filters('ll_tools_quiz_page_sync_batch_size', 25)));
}

function ll_tools_run_quiz_page_sync_batch(): array {
    global $wpdb;

    $lease = ll_tools_mutation_job_acquire('page_reconciliation', LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION);
    if (is_wp_error($lease)) {
        ll_tools_schedule_quiz_page_sync_event(60);
        return ll_tools_get_quiz_page_sync_state();
    }
    try {
        $state = ll_tools_mutation_job_read_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION);
        if (is_wp_error($state)) { ll_tools_schedule_quiz_page_sync_event(60); return []; }
        if (!is_array($state) || !in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true)) {
            ll_tools_queue_quiz_page_sync(false, true);
            $state = ll_tools_mutation_job_read_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION);
            if (!is_array($state) || !in_array((string) ($state['status'] ?? ''), ['queued', 'running'], true)) {
                ll_tools_schedule_quiz_page_sync_event(60);
                return is_array($state) ? $state : [];
            }
        }
        $before = $state;
        $state['status'] = 'running';
        $state['message'] = '';

        try {
            $batch_size = ll_tools_quiz_page_sync_batch_size();
            for ($phase_pass = 0; $phase_pass < 2; $phase_pass++) {
                if ((string) ($state['phase'] ?? '') === 'cleanup') {
                    $wpdb->last_error = '';
                    $page_ids = array_values(array_filter(array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT p.ID
                         FROM {$wpdb->posts} p
                         INNER JOIN {$wpdb->postmeta} pm
                            ON pm.post_id = p.ID
                           AND pm.meta_key = %s
                         WHERE p.post_type IN ('ll_quiz_page', 'page')
                           AND p.post_status IN ('publish', 'draft', 'pending', 'private')
                           AND p.ID > %d
                         ORDER BY p.ID ASC
                         LIMIT %d",
                        LL_TOOLS_QUIZ_PAGE_CATEGORY_META,
                        (int) ($state['cursor'] ?? 0),
                        $batch_size + 1
                    )))));
                    if ($wpdb->last_error !== '') {
                        $state['status'] = 'queued';
                        $state['message'] = __('Quiz page cleanup will retry after a temporary database error.', 'll-tools-text-domain');
                        break;
                    }
                    $has_more = count($page_ids) > $batch_size;
                    $batch_ids = array_slice($page_ids, 0, $batch_size);
                    $batch_incomplete = false;
                    $processed_in_batch = 0;
                    foreach ($batch_ids as $page_id) {
                        $wpdb->last_error = '';
                        $term_id = (int) get_post_meta($page_id, LL_TOOLS_QUIZ_PAGE_CATEGORY_META, true);
                        if ($wpdb->last_error !== '') {
                            wp_cache_delete($page_id, 'post_meta');
                            $batch_incomplete = true;
                            break;
                        }
                        $term = $term_id > 0 ? get_term($term_id, 'word-category') : null;
                        if ($wpdb->last_error !== '' || is_wp_error($term)) {
                            $batch_incomplete = true;
                            break;
                        }
                        if (!($term instanceof WP_Term)) {
                            if (!empty($state['delete_orphans'])) {
                                if (!wp_delete_post($page_id, true)) { $batch_incomplete = true; break; }
                                $state['orphans_deleted']++;
                            }
                            $state['cursor'] = $page_id;
                            $processed_in_batch++;
                            continue;
                        }
                        $eligibility_complete = true;
                        $can_generate = function_exists('ll_can_category_generate_quiz')
                            && ll_can_category_generate_quiz(
                                $term,
                                LL_TOOLS_MIN_WORDS_PER_QUIZ,
                                [],
                                $eligibility_complete
                            );
                        if (!$eligibility_complete) {
                            $batch_incomplete = true;
                            break;
                        }
                        if (!$can_generate) {
                            if (!wp_trash_post($page_id)) { $batch_incomplete = true; break; }
                            $state['removed']++;
                        }
                        $state['cursor'] = $page_id;
                        $processed_in_batch++;
                    }
                    $state['cleanup_processed'] += $processed_in_batch;
                    if ($batch_incomplete) {
                        $state['status'] = 'queued';
                        $state['message'] = __('Quiz page cleanup paused because category eligibility was incomplete.', 'll-tools-text-domain');
                        break;
                    }
                    if ($has_more) {
                        $state['status'] = 'queued';
                        break;
                    }
                    $state['phase'] = 'sync';
                    $state['cursor'] = 0;
                    continue;
                }

                $wpdb->last_error = '';
                $term_ids = array_values(array_filter(array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                    "SELECT t.term_id
                     FROM {$wpdb->terms} t
                     INNER JOIN {$wpdb->term_taxonomy} tt
                        ON tt.term_id = t.term_id
                       AND tt.taxonomy = 'word-category'
                     WHERE t.term_id > %d
                     ORDER BY t.term_id ASC
                     LIMIT %d",
                    (int) ($state['cursor'] ?? 0),
                    $batch_size + 1
                )))));
                if ($wpdb->last_error !== '') {
                    $state['status'] = 'queued';
                    $state['message'] = __('Quiz page synchronization will retry after a temporary database error.', 'll-tools-text-domain');
                    break;
                }
                $has_more = count($term_ids) > $batch_size;
                $batch_ids = array_slice($term_ids, 0, $batch_size);
                $batch_incomplete = false;
                $processed_in_batch = 0;
                foreach ($batch_ids as $term_id) {
                    $wpdb->last_error = '';
                    $term = get_term($term_id, 'word-category');
                    if ($wpdb->last_error !== '' || is_wp_error($term)) {
                        $batch_incomplete = true;
                        break;
                    }
                    if (!($term instanceof WP_Term)) {
                        $state['cursor'] = $term_id;
                        $processed_in_batch++;
                        continue;
                    }
                    $eligibility_complete = true;
                    $can_generate = function_exists('ll_can_category_generate_quiz')
                        && ll_can_category_generate_quiz(
                            $term,
                            LL_TOOLS_MIN_WORDS_PER_QUIZ,
                            [],
                            $eligibility_complete
                        );
                    if (!$eligibility_complete) {
                        $batch_incomplete = true;
                        break;
                    }
                    if ($can_generate) {
                        $result = ll_tools_get_or_create_quiz_page_for_category($term_id);
                        if (is_wp_error($result) || !$result) { $batch_incomplete = true; break; }
                        $state['synced']++;
                    }
                    $state['cursor'] = $term_id;
                    $processed_in_batch++;
                }
                $state['categories_processed'] += $processed_in_batch;
                if ($batch_incomplete) {
                    $state['status'] = 'queued';
                    $state['message'] = __('Quiz page synchronization paused because category eligibility was incomplete.', 'll-tools-text-domain');
                    break;
                }
                if ($has_more) {
                    $state['status'] = 'queued';
                } else {
                    $state['status'] = 'completed';
                    $state['completed_at'] = time();
                }
                break;
            }
        } catch (Throwable $error) {
            $state['status'] = 'failed';
            $state['completed_at'] = time();
            $state['message'] = sanitize_text_field($error->getMessage());
        }

        $saved = ll_tools_mutation_job_write_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION, $state, $lease, $before);
        $current = ll_tools_mutation_job_read_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION);
        if (is_wp_error($saved) || $current !== $state) {
            ll_tools_schedule_quiz_page_sync_event(60);
            return is_array($current) ? $current : [];
        }
        if ($state['status'] === 'completed') {
            update_option('ll_tools_quiz_page_sync_last', time(), false);
            wp_clear_scheduled_hook(LL_TOOLS_QUIZ_PAGE_SYNC_EVENT);
            // Completion hooks can queue another generation, even on this
            // connection. Restore its event if completion just removed it.
            $current = ll_tools_mutation_job_read_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION);
            if ($current !== $state) {
                ll_tools_schedule_quiz_page_sync_event(60);
                return is_array($current) ? $current : [];
            }
        }
        if ($state['status'] === 'queued' && !wp_next_scheduled(LL_TOOLS_QUIZ_PAGE_SYNC_EVENT)) {
            wp_schedule_single_event(time() + 1, LL_TOOLS_QUIZ_PAGE_SYNC_EVENT);
        }
        return $state;
    } finally { ll_tools_mutation_job_release($lease); }
}

/** Queue and advance one bounded maintenance step. */
function ll_tools_sync_quiz_pages(): array {
    if (get_transient('ll_tools_skip_sync_until_seeded')) {
        return ll_tools_get_quiz_page_sync_state();
    }
    ll_tools_queue_quiz_page_sync(false, false);
    return ll_tools_run_quiz_page_sync_batch();
}

/** Wire term create/edit/delete to sync */
add_action('created_word-category', 'll_tools_handle_category_sync', 15, 1);
add_action('edited_word-category',  'll_tools_handle_category_sync', 15, 1);
add_action('delete_word-category',  'll_tools_handle_category_delete', 10, 1);

/** Daily safety net (admin only) */
add_action('admin_init', function () {
    // Remove transient after seeding completes to allow normal sync
    if (get_transient('ll_tools_seed_default_wordset')) {
        delete_transient('ll_tools_skip_sync_until_seeded');
    }

    $last = (int) get_option('ll_tools_quiz_page_sync_last', 0);
    if ($last < (time() - DAY_IN_SECONDS)) {
        ll_tools_ensure_daily_quiz_page_full_sync();
    }
});

add_action(LL_TOOLS_QUIZ_PAGE_SYNC_EVENT, 'll_tools_sync_quiz_pages');

/** Keep pages in sync when content in those categories changes */
function ll_tools_get_content_post_word_category_ids(int $post_id): array {
    $term_ids = wp_get_post_terms($post_id, 'word-category', ['fields' => 'ids']);
    if (is_wp_error($term_ids) || empty($term_ids)) {
        return [];
    }

    return ll_tools_normalize_category_maintenance_ids($term_ids);
}

/**
 * Resolve the complete wordset scope affected by one content-post mutation.
 *
 * Direct/extra wordsets cover legacy unowned categories. Category owners cover
 * prompt-card and other related category invalidations discovered for a word.
 *
 * @return array{wordset_ids:int[],complete:bool}
 */
function ll_tools_get_content_post_quiz_cache_wordset_scope(
    int $post_id,
    array $category_ids = [],
    array $extra_wordset_ids = [],
    bool $extra_scope_complete = true,
    bool $category_lookup_complete = true
): array {
    $post_wordset_ids = $extra_wordset_ids;
    $direct_scope_complete = true;
    $term_ids = wp_get_post_terms($post_id, 'wordset', ['fields' => 'ids']);
    if (is_wp_error($term_ids)) {
        $direct_scope_complete = false;
    } else {
        $post_wordset_ids = array_merge($post_wordset_ids, (array) $term_ids);
    }

    $post = get_post($post_id);
    if ($post && $post->post_type === 'word_images' && defined('LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY')) {
        $post_wordset_ids[] = (int) get_post_meta($post_id, LL_TOOLS_WORD_IMAGE_WORDSET_OWNER_META_KEY, true);
    }
    $post_wordset_ids = function_exists('ll_tools_normalize_quiz_content_wordset_ids')
        ? ll_tools_normalize_quiz_content_wordset_ids($post_wordset_ids)
        : ll_tools_normalize_category_maintenance_ids($post_wordset_ids);

    $category_scope = function_exists('ll_tools_get_quiz_content_wordset_scope_for_categories')
        ? ll_tools_get_quiz_content_wordset_scope_for_categories($category_ids)
        : ['wordset_ids' => [], 'complete' => false];
    $wordset_ids = function_exists('ll_tools_normalize_quiz_content_wordset_ids')
        ? ll_tools_normalize_quiz_content_wordset_ids(array_merge($post_wordset_ids, (array) ($category_scope['wordset_ids'] ?? [])))
        : ll_tools_normalize_category_maintenance_ids(array_merge($post_wordset_ids, (array) ($category_scope['wordset_ids'] ?? [])));

    return [
        'wordset_ids' => $wordset_ids,
        'complete' => $extra_scope_complete
            && $category_lookup_complete
            && $direct_scope_complete
            && (!empty($category_ids)
                ? !empty($category_scope['complete'])
                : !empty($post_wordset_ids)),
    ];
}

function ll_tools_finalize_quiz_content_cache_invalidation(): void {
    $state = isset($GLOBALS['ll_tools_quiz_content_final_invalidation_state'])
        && is_array($GLOBALS['ll_tools_quiz_content_final_invalidation_state'])
        ? $GLOBALS['ll_tools_quiz_content_final_invalidation_state']
        : [];
    if (empty($state['dirty'])) {
        return;
    }

    $GLOBALS['ll_tools_quiz_content_final_invalidation_state'] = [
        'dirty' => false,
        'category_id_set' => [],
        'wordset_id_set' => [],
        'complete' => true,
        'registered' => false,
    ];
    remove_action('shutdown', 'll_tools_finalize_quiz_content_cache_invalidation', PHP_INT_MAX);

    if (function_exists('ll_tools_public_static_cache_reset_purge_once_state')) {
        ll_tools_public_static_cache_reset_purge_once_state();
    }
    if (function_exists('ll_tools_cloudflare_static_cache_reset_purge_once_state')) {
        ll_tools_cloudflare_static_cache_reset_purge_once_state();
    }

    $category_ids = ll_tools_normalize_category_maintenance_ids(array_keys((array) ($state['category_id_set'] ?? [])));
    $wordset_ids = function_exists('ll_tools_normalize_quiz_content_wordset_ids')
        ? ll_tools_normalize_quiz_content_wordset_ids(array_keys((array) ($state['wordset_id_set'] ?? [])))
        : array_values(array_filter(array_map('intval', array_keys((array) ($state['wordset_id_set'] ?? [])))));
    $complete = !empty($state['complete']) && !empty($wordset_ids);
    if (!empty($category_ids) && function_exists('ll_tools_bump_category_cache_version')) {
        ll_tools_bump_category_cache_version($category_ids, $wordset_ids, $complete);
    } elseif (function_exists('ll_tools_bump_quiz_content_cache_epoch')) {
        ll_tools_bump_quiz_content_cache_epoch($wordset_ids, $complete);
    }
}

/**
 * Publish a final generation after core finishes post/term/meta cache cleanup.
 */
function ll_tools_schedule_quiz_content_cache_final_invalidation(
    array $category_ids,
    array $wordset_ids,
    bool $scope_complete
): void {
    $state = isset($GLOBALS['ll_tools_quiz_content_final_invalidation_state'])
        && is_array($GLOBALS['ll_tools_quiz_content_final_invalidation_state'])
        ? $GLOBALS['ll_tools_quiz_content_final_invalidation_state']
        : [
            'dirty' => false,
            'category_id_set' => [],
            'wordset_id_set' => [],
            'complete' => true,
            'registered' => false,
        ];
    $state['dirty'] = true;
    // Associative sets keep both time and memory proportional to the unique
    // scope instead of repeatedly sorting an ever-growing import history.
    $category_id_set = (array) ($state['category_id_set'] ?? []);
    foreach (ll_tools_normalize_category_maintenance_ids($category_ids) as $category_id) {
        $category_id_set[(string) $category_id] = true;
    }
    $state['category_id_set'] = $category_id_set;

    $normalized_wordset_ids = function_exists('ll_tools_normalize_quiz_content_wordset_ids')
        ? ll_tools_normalize_quiz_content_wordset_ids($wordset_ids)
        : array_values(array_unique(array_filter(array_map('intval', $wordset_ids))));
    $wordset_id_set = (array) ($state['wordset_id_set'] ?? []);
    foreach ($normalized_wordset_ids as $wordset_id) {
        $wordset_id_set[(string) $wordset_id] = true;
    }
    $state['wordset_id_set'] = $wordset_id_set;
    $state['complete'] = !empty($state['complete']) && $scope_complete;
    if (empty($state['registered'])) {
        add_action('shutdown', 'll_tools_finalize_quiz_content_cache_invalidation', PHP_INT_MAX, 0);
        $state['registered'] = true;
    }
    $GLOBALS['ll_tools_quiz_content_final_invalidation_state'] = $state;
}

function ll_tools_bump_content_post_quiz_cache(
    int $post_id,
    array $extra_category_ids = [],
    array $extra_wordset_ids = [],
    bool $extra_scope_complete = true,
    bool $schedule_final = false
): array {
    $post = get_post($post_id);
    if (!$post || !in_array($post->post_type, ['words','word_images'], true)) {
        return [];
    }

    $category_lookup = [];
    foreach (ll_tools_normalize_category_maintenance_ids($extra_category_ids) as $term_id) {
        $category_lookup[(int) $term_id] = true;
    }

    $collected_scope_complete = true;
    if ($post->post_type === 'words' && function_exists('ll_tools_collect_word_quiz_cache_scope')) {
        $collected_scope = ll_tools_collect_word_quiz_cache_scope([$post_id]);
        foreach ((array) ($collected_scope['category_ids'] ?? []) as $term_id) {
            $category_lookup[(int) $term_id] = true;
        }
        $extra_wordset_ids = array_merge($extra_wordset_ids, (array) ($collected_scope['wordset_ids'] ?? []));
        $collected_scope_complete = !empty($collected_scope['complete']);
    } elseif ($post->post_type === 'words' && function_exists('ll_tools_collect_word_quiz_cache_category_ids')) {
        foreach (ll_tools_collect_word_quiz_cache_category_ids([$post_id]) as $term_id) {
            $category_lookup[(int) $term_id] = true;
        }
        $collected_scope_complete = false;
    } else {
        $direct_category_ids = wp_get_post_terms($post_id, 'word-category', ['fields' => 'ids']);
        if (is_wp_error($direct_category_ids)) {
            $collected_scope_complete = false;
        } else {
            foreach ((array) $direct_category_ids as $term_id) {
                $category_lookup[(int) $term_id] = true;
            }
        }
        if ($post->post_type === 'word_images') {
            // Shared/legacy images can be selected by words in a different
            // direct wordset. Until every reverse reference is enumerated,
            // do not claim that category-owner scope is exhaustive.
            $collected_scope_complete = false;
        }
    }

    $category_ids = array_values(array_filter(array_map('intval', array_keys($category_lookup)), static function (int $term_id): bool {
        return $term_id > 0;
    }));
    sort($category_ids, SORT_NUMERIC);

    $scope = ll_tools_get_content_post_quiz_cache_wordset_scope(
        $post_id,
        $category_ids,
        $extra_wordset_ids,
        $collected_scope_complete && $extra_scope_complete,
        $collected_scope_complete && $extra_scope_complete
    );
    if (!empty($category_ids)) {
        ll_tools_bump_category_cache_version(
            $category_ids,
            $scope['wordset_ids'],
            !empty($scope['complete'])
        );
    } elseif (function_exists('ll_tools_bump_quiz_content_cache_epoch')) {
        ll_tools_bump_quiz_content_cache_epoch(
            $scope['wordset_ids'],
            !empty($scope['complete'])
        );
    }
    if ($schedule_final) {
        ll_tools_schedule_quiz_content_cache_final_invalidation(
            $category_ids,
            (array) ($scope['wordset_ids'] ?? []),
            !empty($scope['complete'])
        );
    }

    return $category_ids;
}

function ll_tools_sync_categories_for_post($post_id, $post, $update) {
    if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return;
    if (!$post) return;
    if (!in_array($post->post_type, ['words','word_images'], true)) return;
    if ($post->post_status !== 'publish') return;

    $term_ids = ll_tools_get_content_post_word_category_ids((int) $post_id);
    foreach ($term_ids as $tid) ll_tools_sync_category_shell_for_content_change((int) $tid);
    ll_tools_bump_content_post_quiz_cache((int) $post_id, $term_ids);
}
add_action('save_post_words',       'll_tools_sync_categories_for_post', 10, 3);
add_action('save_post_word_images', 'll_tools_sync_categories_for_post', 10, 3);

/** @return array{term_ids:int[],complete:bool} */
function ll_tools_quiz_pages_term_taxonomy_id_scope(array $term_taxonomy_ids, string $taxonomy): array {
    global $wpdb;

    $term_taxonomy_ids = array_values(array_unique(array_filter(array_map('intval', $term_taxonomy_ids), static function (int $term_taxonomy_id): bool {
        return $term_taxonomy_id > 0;
    })));
    if (empty($term_taxonomy_ids) || !isset($wpdb) || !($wpdb instanceof wpdb)) {
        return ['term_ids' => [], 'complete' => empty($term_taxonomy_ids)];
    }

    $placeholders = implode(',', array_fill(0, count($term_taxonomy_ids), '%d'));
    $sql = $wpdb->prepare(
        "SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND term_taxonomy_id IN ({$placeholders})",
        array_merge([$taxonomy], $term_taxonomy_ids)
    );
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($sql, ARRAY_A);
    $term_ids = array_values(array_unique(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['term_id'] ?? 0) : 0;
    }, (array) $rows), static function (int $term_id): bool {
        return $term_id > 0;
    })));
    sort($term_ids, SORT_NUMERIC);
    return [
        'term_ids' => $term_ids,
        'complete' => $wpdb->last_error === '' && count((array) $rows) === count($term_taxonomy_ids),
    ];
}

function ll_tools_quiz_pages_term_taxonomy_ids_to_term_ids(array $term_taxonomy_ids, string $taxonomy): array {
    $scope = ll_tools_quiz_pages_term_taxonomy_id_scope($term_taxonomy_ids, $taxonomy);
    return (array) ($scope['term_ids'] ?? []);
}

function ll_tools_sync_categories_on_term_set($object_id, $terms, $tt_ids, $taxonomy, $append = false, $old_tt_ids = []) {
    if ($taxonomy === 'wordset' && get_transient('ll_tools_wordset_backfill_running')) {
        return;
    }
    $post = get_post($object_id);
    if (!$post) return;

    if ($post->post_type === 'word_audio') {
        if ($taxonomy === 'recording_type') {
            ll_tools_bump_word_audio_parent_category_cache((int) $object_id);
        }
        return;
    }

    if (!in_array($post->post_type, ['words','word_images'], true)) return;

    $term_ids = [];
    $wordset_ids = [];
    $mapping_complete = true;
    if ($taxonomy === 'word-category') {
        $new_scope = ll_tools_quiz_pages_term_taxonomy_id_scope((array) $tt_ids, 'word-category');
        $old_scope = ll_tools_quiz_pages_term_taxonomy_id_scope((array) $old_tt_ids, 'word-category');
        $term_ids = array_merge((array) $new_scope['term_ids'], (array) $old_scope['term_ids']);
        $mapping_complete = !empty($new_scope['complete']) && !empty($old_scope['complete']);
    } elseif ($taxonomy === 'wordset') {
        $term_ids = wp_get_post_terms($object_id, 'word-category', ['fields' => 'ids']);
        if (is_wp_error($term_ids)) {
            $term_ids = [];
            $mapping_complete = false;
        }
        $new_scope = ll_tools_quiz_pages_term_taxonomy_id_scope((array) $tt_ids, 'wordset');
        $old_scope = ll_tools_quiz_pages_term_taxonomy_id_scope((array) $old_tt_ids, 'wordset');
        $wordset_ids = array_merge((array) $new_scope['term_ids'], (array) $old_scope['term_ids']);
        $mapping_complete = $mapping_complete && !empty($new_scope['complete']) && !empty($old_scope['complete']);
    } else {
        return;
    }

    $term_ids = ll_tools_normalize_category_maintenance_ids($term_ids);
    foreach ($term_ids as $tid) ll_tools_sync_category_shell_for_content_change((int) $tid);
    ll_tools_bump_content_post_quiz_cache((int) $object_id, $term_ids, $wordset_ids, $mapping_complete);
}
add_action('set_object_terms', 'll_tools_sync_categories_on_term_set', 10, 6);

function ll_tools_sync_categories_before_delete($post_id) {
    $post = get_post($post_id);
    if (!$post) return;

    if ($post->post_type === 'word_audio') {
        ll_tools_bump_word_audio_parent_category_cache($post_id, true);
        return;
    }

    if (!in_array($post->post_type, ['words','word_images'], true)) return;
    $term_ids = ll_tools_get_content_post_word_category_ids((int) $post_id);
    foreach ($term_ids as $tid) ll_tools_handle_category_sync((int) $tid);
    ll_tools_bump_content_post_quiz_cache((int) $post_id, $term_ids, [], true, true);
}
add_action('before_delete_post', 'll_tools_sync_categories_before_delete');

function ll_tools_sync_cache_on_content_post_status_change($new_status, $old_status, $post): void {
    if (!$post || !in_array($post->post_type, ['words','word_images'], true) || (string) $new_status === (string) $old_status) {
        return;
    }

    if ((string) $new_status !== 'publish' && (string) $old_status !== 'publish') {
        return;
    }

    $term_ids = ll_tools_get_content_post_word_category_ids((int) $post->ID);
    foreach ($term_ids as $tid) ll_tools_sync_category_shell_for_content_change((int) $tid);
    ll_tools_bump_content_post_quiz_cache((int) $post->ID, $term_ids);
}
add_action('transition_post_status', 'll_tools_sync_cache_on_content_post_status_change', 20, 3);

function ll_tools_sync_cache_on_content_post_trash_change($post_id): void {
    $post = get_post($post_id);
    if (!$post || !in_array($post->post_type, ['words','word_images'], true)) {
        return;
    }

    $term_ids = ll_tools_get_content_post_word_category_ids((int) $post_id);
    foreach ($term_ids as $tid) ll_tools_sync_category_shell_for_content_change((int) $tid);
    ll_tools_bump_content_post_quiz_cache((int) $post_id, $term_ids);
}
add_action('trashed_post', 'll_tools_sync_cache_on_content_post_trash_change', 20, 1);
add_action('untrashed_post', 'll_tools_sync_cache_on_content_post_trash_change', 20, 1);

function ll_tools_get_word_audio_parent_category_ids(int $audio_post_id): array {
    $post = get_post($audio_post_id);
    if (!$post || $post->post_type !== 'word_audio') {
        return [];
    }

    $parent_id = (int) $post->post_parent;
    if ($parent_id <= 0) {
        return [];
    }

    $term_ids = wp_get_post_terms($parent_id, 'word-category', ['fields' => 'ids']);
    if (is_wp_error($term_ids) || empty($term_ids)) {
        return [];
    }

    return ll_tools_normalize_category_maintenance_ids($term_ids);
}

function ll_tools_get_word_audio_parent_word_id(int $audio_post_id): int {
    $post = get_post($audio_post_id);
    if (!$post || $post->post_type !== 'word_audio') {
        return 0;
    }

    return max(0, (int) $post->post_parent);
}

function ll_tools_bump_word_audio_parent_category_cache(int $audio_post_id, bool $schedule_final = false): array {
    $parent_word_id = ll_tools_get_word_audio_parent_word_id($audio_post_id);
    if ($parent_word_id > 0) {
        // The content helper resolves direct, prompt-card, and specific-wrong
        // references in one pass. Pre-collecting categories here duplicated the
        // expensive reverse-scope discovery for every audio mutation.
        $category_ids = ll_tools_bump_content_post_quiz_cache($parent_word_id, [], [], true, $schedule_final);
        do_action(
            'll_tools_word_audio_parent_category_cache_bumped',
            $category_ids,
            $audio_post_id,
            $parent_word_id
        );
        return $category_ids;
    }

    $term_ids = ll_tools_get_word_audio_parent_category_ids($audio_post_id);
    if (!empty($term_ids)) {
        ll_tools_bump_category_cache_version($term_ids);
    }

    do_action(
        'll_tools_word_audio_parent_category_cache_bumped',
        $term_ids,
        $audio_post_id,
        0
    );

    return $term_ids;
}

function ll_tools_sync_cache_on_word_audio_save($post_id, $post, $update) {
    if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return;
    if (!$post || $post->post_type !== 'word_audio') return;

    ll_tools_bump_word_audio_parent_category_cache((int) $post_id);
}
add_action('save_post_word_audio', 'll_tools_sync_cache_on_word_audio_save', 10, 3);

function ll_tools_sync_cache_before_word_audio_parent_change($post_id, $data): void {
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'word_audio') {
        return;
    }

    $old_parent_id = (int) $post->post_parent;
    $new_parent_id = isset($data['post_parent']) ? (int) $data['post_parent'] : $old_parent_id;
    if ($old_parent_id <= 0 || $new_parent_id === $old_parent_id) {
        return;
    }

    ll_tools_bump_word_audio_parent_category_cache((int) $post_id, true);
}
add_action('pre_post_update', 'll_tools_sync_cache_before_word_audio_parent_change', 10, 2);

function ll_tools_sync_cache_on_word_audio_quiz_meta_change($meta_id, $object_id, $meta_key, $_meta_value = null): void {
    if (!in_array($meta_key, [
        'audio_file_path', '_ll_quiz_blocked_option_word_ids', 'recording_type', 'recording_text', 'recording_ipa',
        'll_auto_transcription_review_fields', 'll_auto_transcription_needs_review',
    ], true)) {
        return;
    }

    ll_tools_bump_word_audio_parent_category_cache((int) $object_id);
}
add_action('added_post_meta', 'll_tools_sync_cache_on_word_audio_quiz_meta_change', 10, 4);
add_action('updated_post_meta', 'll_tools_sync_cache_on_word_audio_quiz_meta_change', 10, 4);
add_action('deleted_post_meta', 'll_tools_sync_cache_on_word_audio_quiz_meta_change', 10, 4);

function ll_tools_sync_cache_on_word_audio_status_change($new_status, $old_status, $post): void {
    if (!$post || $post->post_type !== 'word_audio' || (string) $new_status === (string) $old_status) {
        return;
    }

    if ((string) $new_status !== 'publish' && (string) $old_status !== 'publish') {
        return;
    }

    ll_tools_bump_word_audio_parent_category_cache((int) $post->ID);
}
add_action('transition_post_status', 'll_tools_sync_cache_on_word_audio_status_change', 20, 3);

function ll_tools_sync_cache_on_word_audio_trash_change($post_id): void {
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'word_audio') {
        return;
    }

    ll_tools_bump_word_audio_parent_category_cache((int) $post_id);
}
add_action('trashed_post', 'll_tools_sync_cache_on_word_audio_trash_change', 20, 1);
add_action('untrashed_post', 'll_tools_sync_cache_on_word_audio_trash_change', 20, 1);

/** Hide the title on these auto pages */
add_filter('the_title', function ($title, $post_id) {
    if (is_admin()) return $title;
    return (in_array(get_post_type($post_id), ll_tools_get_quiz_page_post_types(true), true) && get_post_meta($post_id, LL_TOOLS_QUIZ_PAGE_CATEGORY_META, true)) ? '' : $title;
}, 10, 2);

function ll_qp_enqueue_popup_assets(): void {
    static $enqueued = false;
    if ($enqueued || is_admin()) {
        return;
    }
    $enqueued = true;

    ll_enqueue_asset_by_timestamp('/js/quiz-pages.js', 'll-quiz-pages-js', [], true);
    ll_enqueue_asset_by_timestamp('/css/quiz-pages.css', 'll-quiz-pages-css');
    wp_localize_script('ll-quiz-pages-js', 'llQuizPages', [
        'vh' => (int) apply_filters('ll_tools_quiz_iframe_vh', 95),
        'labels' => [
            'defaultTitle' => __('Quiz', 'll-tools-text-domain'),
            'closeLabel'   => __('Close', 'll-tools-text-domain'),
            'iframeTitle'  => __('Quiz Content', 'll-tools-text-domain'),
            'closeConfirm' => __('Exit this activity? Completed rounds are saved, but this activity will restart.', 'll-tools-text-domain'),
            'loadingLabel' => __('Loading quiz...', 'll-tools-text-domain'),
            'readyLabel' => __('Quiz ready.', 'll-tools-text-domain'),
            'loadErrorLabel' => __('The quiz could not be loaded.', 'll-tools-text-domain'),
            'loadTimeoutLabel' => __('The quiz is taking too long to load.', 'll-tools-text-domain'),
            'retryLabel' => __('Retry', 'll-tools-text-domain'),
            'reloadLabel' => __('Reload', 'll-tools-text-domain'),
            'openDirectLabel' => __('Open quiz in a new tab', 'll-tools-text-domain'),
        ],
    ]);
}

/** Enqueue quiz page assets directly. Callers are responsible for context gating when needed. */
function ll_qp_enqueue_assets() {
    if (is_admin()) {
        return;
    }

    ll_qp_enqueue_popup_assets();
}

/** Enqueue quiz page assets only when WordPress is rendering a quiz page context. */
function ll_qp_maybe_enqueue_assets(): void {
    if (is_admin()) {
        return;
    }

    if (!function_exists('ll_qp_is_quiz_page_context') || !ll_qp_is_quiz_page_context()) {
        return;
    }

    ll_qp_enqueue_assets();
}
add_action('wp_enqueue_scripts', 'll_qp_maybe_enqueue_assets');

/** Manual cleanup UI on the word-category admin screen */
function ll_tools_add_manual_cleanup_button() {
    if (!current_user_can('manage_options')) return;

    $cleanup_nonce = isset($_POST['ll_cleanup_nonce']) ? sanitize_text_field(wp_unslash($_POST['ll_cleanup_nonce'])) : '';
    if (isset($_POST['ll_cleanup_quiz_pages']) && wp_verify_nonce($cleanup_nonce, 'll_cleanup_quiz_pages')) {
        ll_tools_queue_quiz_page_sync(false, true);
        $sync_state = ll_tools_run_quiz_page_sync_batch();
        echo '<div class="notice notice-info is-dismissible"><p>';
        printf(
            esc_html__('Quiz page maintenance queued: %1$d pages checked, %2$d categories checked, %3$d pages removed.', 'll-tools-text-domain'),
            (int) ($sync_state['cleanup_processed'] ?? 0),
            (int) ($sync_state['categories_processed'] ?? 0),
            (int) ($sync_state['removed'] ?? 0)
        );
        echo '</p></div>';
    }

    $sync_state = ll_tools_get_quiz_page_sync_state();
    if (in_array((string) ($sync_state['status'] ?? ''), ['queued', 'running'], true)) {
        echo '<div class="notice notice-info inline"><p>' . esc_html(sprintf(
            __('Quiz page maintenance is running: %1$d pages checked, %2$d categories checked.', 'll-tools-text-domain'),
            (int) ($sync_state['cleanup_processed'] ?? 0),
            (int) ($sync_state['categories_processed'] ?? 0)
        )) . '</p></div>';
    }

    echo '<div class="wrap" style="margin: 20px 0; padding: 15px; background: #fff; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
          <h2>' . esc_html__('Quiz Page Management', 'll-tools-text-domain') . '</h2>
          <p>' . esc_html__('Clean up quiz pages for categories that can no longer generate valid quizzes and sync pages for valid categories.', 'll-tools-text-domain') . '</p>
          <form method="post">';
    wp_nonce_field('ll_cleanup_quiz_pages', 'll_cleanup_nonce');
    echo '<input type="submit" name="ll_cleanup_quiz_pages" class="button button-secondary" value="' . esc_attr__('Clean Up & Sync Quiz Pages', 'll-tools-text-domain') . '"></form></div>';
}
add_action('after-word-category-table', 'll_tools_add_manual_cleanup_button');

/** Force cleanup via query param (admin only) */
function ll_tools_force_quiz_cleanup() {
    if (!is_admin() || !isset($_GET['ll_force_quiz_cleanup']) || !current_user_can('manage_options')) return;

    $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
    if (!wp_verify_nonce($nonce, 'll_force_quiz_cleanup')) {
        wp_die(esc_html__('Security check failed.', 'll-tools-text-domain'), 403);
    }

    ll_tools_queue_quiz_page_sync(true, true);
    $sync_state = ll_tools_run_quiz_page_sync_batch();
    if (in_array((string) ($sync_state['status'] ?? ''), ['queued', 'running'], true)) {
        ll_tools_schedule_quiz_page_sync_event(1);
    }

    $message = sprintf(
        esc_html__('Quiz page cleanup queued. %1$d pages checked and %2$d invalid or orphaned pages removed so far.', 'll-tools-text-domain'),
        (int) ($sync_state['cleanup_processed'] ?? 0),
        (int) ($sync_state['removed'] ?? 0) + (int) ($sync_state['orphans_deleted'] ?? 0)
    );
    $link = sprintf(
        ' <a href="%s">%s</a>',
        esc_url(admin_url('edit.php?post_type=' . LL_TOOLS_QUIZ_PAGE_POST_TYPE)),
        esc_html__('Go to Quiz Pages', 'll-tools-text-domain')
    );

    wp_die($message . $link);
}
add_action('admin_init', 'll_tools_force_quiz_cleanup', LL_TOOLS_MIN_WORDS_PER_QUIZ);

/** Resync when source files change (this file, template, JS, CSS) */
add_action('admin_init', function () {
    if (!current_user_can('manage_options')) return;

    $watch = [
        __FILE__,
        LL_TOOLS_BASE_PATH . 'templates/quiz-page-template.php',
        LL_TOOLS_BASE_PATH . 'js/quiz-pages.js',
        LL_TOOLS_BASE_PATH . 'css/quiz-pages.css',
    ];
    $current_mtime = 0;
    foreach ($watch as $f) { if (file_exists($f)) { $t = (int) @filemtime($f); if ($t > $current_mtime) $current_mtime = $t; } }
    if (!$current_mtime) return;

    $opt_key    = 'll_tools_autopage_source_mtime';
    $last_mtime = (int) get_option($opt_key, 0);
    $force = false;
    if (isset($_GET['lltools-resync'])) {
        $resync_nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        $force = (bool) wp_verify_nonce($resync_nonce, 'lltools-resync');
    }

    if (!$force && $current_mtime === $last_mtime) return;
    if (!$force) {
        ll_tools_schedule_quiz_page_full_sync();
        update_option($opt_key, $current_mtime, false);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[LL Tools] Quiz page re-sync scheduled after source change (mtime=' . $current_mtime . ').');
        }
        return;
    }

    ll_tools_queue_quiz_page_sync(true, true);
    $sync_state = ll_tools_run_quiz_page_sync_batch();
    if (in_array((string) ($sync_state['status'] ?? ''), ['queued', 'running'], true)) {
        ll_tools_schedule_quiz_page_sync_event(1);
    }
    update_option($opt_key, $current_mtime, false);

    if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log('[LL Tools] Quiz page re-sync queued after source change (mtime=' . $current_mtime . ').');
    }
});

/** Allow bootstrap to register an activation hook */
function ll_tools_register_autopage_activation($main_file) {
    if (function_exists('register_activation_hook')) {
        register_activation_hook($main_file, function() {
            // Set transient to skip aggressive sync until seeding completes
            set_transient('ll_tools_skip_sync_until_seeded', 1, 10 * MINUTE_IN_SECONDS);
            ll_tools_schedule_quiz_page_full_sync(60);
        });
    }
}

/** Manual cleanup UI on admin pages (expanded from just category edit) */
add_action('admin_notices', function() {
    if (!current_user_can('manage_options')) return;

    $screen = get_current_screen();
    $expected_screen_id = 'tools_page_ll-tools';
    if (function_exists('ll_tools_get_tools_hub_screen_id')) {
        $expected_screen_id = ll_tools_get_tools_hub_screen_id();
    } elseif (function_exists('ll_tools_get_tools_hub_page_slug')) {
        $expected_screen_id = 'toplevel_page_' . ll_tools_get_tools_hub_page_slug();
    }
    if (!$screen || $screen->id !== $expected_screen_id) return;

    $cleanup_nonce = isset($_POST['ll_cleanup_nonce']) ? sanitize_text_field(wp_unslash($_POST['ll_cleanup_nonce'])) : '';
    if (isset($_POST['ll_cleanup_quiz_pages']) && wp_verify_nonce($cleanup_nonce, 'll_cleanup_quiz_pages')) {
        ll_tools_queue_quiz_page_sync(false, true);
        $sync_state = ll_tools_run_quiz_page_sync_batch();
        echo '<div class="notice notice-info"><p>';
        printf(
            esc_html__('Quiz page maintenance queued: %1$d pages checked, %2$d categories checked, %3$d pages removed.', 'll-tools-text-domain'),
            (int) ($sync_state['cleanup_processed'] ?? 0),
            (int) ($sync_state['categories_processed'] ?? 0),
            (int) ($sync_state['removed'] ?? 0)
        );
        echo '</p></div>';
    }

    $sync_state = ll_tools_get_quiz_page_sync_state();
    if (in_array((string) ($sync_state['status'] ?? ''), ['queued', 'running'], true)) {
        echo '<div class="notice notice-info"><p>' . esc_html(sprintf(
            __('Quiz page maintenance is running: %1$d pages checked, %2$d categories checked.', 'll-tools-text-domain'),
            (int) ($sync_state['cleanup_processed'] ?? 0),
            (int) ($sync_state['categories_processed'] ?? 0)
        )) . '</p></div>';
    }

    echo '<div class="wrap"><h2>' . esc_html__('Quiz Page Management', 'll-tools-text-domain') . '</h2>
          <p>' . esc_html__('Clean up quiz pages for categories that can no longer generate valid quizzes and sync pages for valid categories.', 'll-tools-text-domain') . '</p>
          <form method="post">';
    wp_nonce_field('ll_cleanup_quiz_pages', 'll_cleanup_nonce');
    echo '<input type="submit" name="ll_cleanup_quiz_pages" class="button button-secondary" value="' . esc_attr__('Clean Up & Sync Quiz Pages', 'll-tools-text-domain') . '"></form></div>';
});
