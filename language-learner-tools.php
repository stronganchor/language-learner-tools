<?php
/*
Plugin Name: Language Learner Tools
Plugin URI: https://github.com/stronganchor/language-learner-tools
Description: WordPress tools for building language-learning vocabulary content with word management, audio/image uploads, and ready-to-use flashcard quizzes and embeddable practice pages.
Version: 6.7.51
Author: Strong Anchor Tech
Author URI: https://stronganchortech.com
Text Domain: ll-tools-text-domain
Domain Path: /languages
Requires at least: 6.1
Requires PHP: 8.0
*/

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

define('LL_TOOLS_BASE_URL', plugin_dir_url(__FILE__));
define('LL_TOOLS_BASE_PATH', plugin_dir_path(__FILE__));
define('LL_TOOLS_MAIN_FILE', __FILE__);
define('LL_TOOLS_VERSION', '6.7.51');
define('LL_TOOLS_MIN_PHP_VERSION', '8.0');
define('LL_TOOLS_MIN_WORDS_PER_QUIZ', 5);
define('LL_TOOLS_SETTINGS_SLUG', 'language-learning-tools-settings');
define('LL_TOOLS_VERSION_OPTION', 'll_tools_plugin_version');
define('LL_TOOLS_RECENT_VERSION_HISTORY_OPTION', 'll_tools_recent_plugin_versions');
define('LL_TOOLS_RECENT_VERSION_HISTORY_LIMIT', 8);
define('LL_TOOLS_DOTLESS_I_IPA_MIGRATION_OPTION', 'll_tools_dotless_i_ipa_migrated');
define('LL_TOOLS_DOTLESS_I_IPA_MIGRATION_STATE_OPTION', 'll_tools_dotless_i_ipa_migration_state');
define('LL_TOOLS_DOTLESS_I_IPA_MIGRATION_LOCK_OPTION', 'll_tools_dotless_i_ipa_migration_lock');
define('LL_TOOLS_DOTLESS_I_IPA_MIGRATION_HOOK', 'll_tools_dotless_i_ipa_migration_batch');

function ll_tools_is_supported_php_version($version = null): bool {
    if (!is_string($version) || $version === '') {
        $version = PHP_VERSION;
    }

    return version_compare($version, LL_TOOLS_MIN_PHP_VERSION, '>=');
}

function ll_tools_get_unsupported_php_notice_message($current_version = null): string {
    if (!is_string($current_version) || $current_version === '') {
        $current_version = PHP_VERSION;
    }

    return sprintf(
        /* translators: 1: minimum supported PHP version, 2: current PHP version */
        __('Language Learner Tools requires PHP %1$s or newer. This site is running PHP %2$s, so the plugin was not loaded to prevent a fatal error.', 'll-tools-text-domain'),
        LL_TOOLS_MIN_PHP_VERSION,
        $current_version
    );
}

function ll_tools_render_unsupported_php_notice(): void {
    if (function_exists('current_user_can') && !current_user_can('activate_plugins')) {
        return;
    }

    echo '<div class="notice notice-error"><p>' . esc_html(ll_tools_get_unsupported_php_notice_message()) . '</p></div>';
}

function ll_tools_block_activation_on_unsupported_php(): void {
    if (ll_tools_is_supported_php_version()) {
        return;
    }

    if (function_exists('deactivate_plugins')) {
        deactivate_plugins(plugin_basename(__FILE__));
    }

    wp_die(
        esc_html(ll_tools_get_unsupported_php_notice_message()),
        esc_html__('Plugin Activation Error', 'll-tools-text-domain'),
        ['back_link' => true]
    );
}
register_activation_hook(__FILE__, 'll_tools_block_activation_on_unsupported_php');

if (!ll_tools_is_supported_php_version()) {
    add_action('admin_notices', 'll_tools_render_unsupported_php_notice');
    add_action('network_admin_notices', 'll_tools_render_unsupported_php_notice');
    return;
}

function ll_tools_normalize_update_branch($branch) {
    return ($branch === 'dev') ? 'dev' : 'main';
}

function ll_tools_get_update_branch() {
    $branch = get_option('ll_update_branch', 'main');
    return ll_tools_normalize_update_branch($branch);
}

function ll_tools_get_release_asset_name_regex() {
    return '/^language-learner-tools(?:-[0-9][0-9A-Za-z._-]*)?\.zip$/i';
}

function ll_tools_get_release_asset_required_strategy() {
    $constant = '\\YahnisElsts\\PluginUpdateChecker\\v5p4\\Vcs\\Api::REQUIRE_RELEASE_ASSETS';

    return defined($constant) ? constant($constant) : 2;
}

function ll_tools_get_latest_release_strategy_name() {
    $constant = '\\YahnisElsts\\PluginUpdateChecker\\v5p4\\Vcs\\Api::STRATEGY_LATEST_RELEASE';

    return defined($constant) ? constant($constant) : 'latest_release';
}

/**
 * Configure the GitHub update checker for the selected channel.
 *
 * Main/stable intentionally uses packaged release assets only so production
 * sites never fall back to raw repository archives.
 *
 * @param object|null $update_checker Plugin Update Checker instance.
 * @param string      $branch         Selected update branch.
 * @return void
 */
function ll_tools_configure_update_checker($update_checker, $branch) {
    if (!is_object($update_checker) || !method_exists($update_checker, 'setBranch')) {
        return;
    }

    $branch = ll_tools_normalize_update_branch($branch);
    $update_checker->setBranch($branch);

    $vcs_api = null;
    if (method_exists($update_checker, 'getVcsApi')) {
        $vcs_api = $update_checker->getVcsApi();
    }

    if ($branch !== 'main') {
        if (is_object($vcs_api) && method_exists($vcs_api, 'disableReleaseAssets')) {
            $vcs_api->disableReleaseAssets();
        }
        return;
    }

    if (!is_object($vcs_api) || !method_exists($vcs_api, 'enableReleaseAssets')) {
        return;
    }

    $vcs_api->enableReleaseAssets(
        ll_tools_get_release_asset_name_regex(),
        ll_tools_get_release_asset_required_strategy()
    );
}

/**
 * Keep stable updates on GitHub release assets only.
 *
 * Dev remains branch-based for testing; main fails closed if a release asset
 * is missing so live sites don't ingest repository source archives.
 *
 * @param array $strategies PUC strategy map.
 * @return array
 */
function ll_tools_filter_update_detection_strategies($strategies) {
    if (ll_tools_get_update_branch() !== 'main') {
        return $strategies;
    }

    if (!is_array($strategies)) {
        return [];
    }

    $release_strategy = ll_tools_get_latest_release_strategy_name();
    if (empty($strategies[$release_strategy]) || !is_callable($strategies[$release_strategy])) {
        return [];
    }

    return [
        $release_strategy => $strategies[$release_strategy],
    ];
}

/**
 * Only boot the plugin update checker where it is useful.
 *
 * Front-end page requests don't need PUC hooks and object setup.
 */
function ll_tools_should_boot_update_checker() {
    if (function_exists('wp_doing_cron') && wp_doing_cron()) {
        return true;
    }

    if (defined('WP_CLI') && WP_CLI) {
        return true;
    }

    if (!is_admin()) {
        return false;
    }

    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
        $ajax_action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash((string) $_REQUEST['action'])) : '';
        if ($ajax_action === 'update-plugin') {
            $plugin = isset($_REQUEST['plugin']) ? sanitize_text_field(wp_unslash((string) $_REQUEST['plugin'])) : '';
            return $plugin === plugin_basename(__FILE__);
        }

        return false;
    }

    global $pagenow;
    $admin_page = is_string($pagenow ?? null) ? (string) $pagenow : '';
    if (in_array($admin_page, ['plugins.php', 'plugin-install.php', 'update-core.php', 'update.php', 'admin-post.php'], true)) {
        return true;
    }

    $settings_slug = defined('LL_TOOLS_SETTINGS_SLUG') ? (string) LL_TOOLS_SETTINGS_SLUG : 'language-learning-tools-settings';
    $request_page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';
    if ($request_page !== '' && in_array($request_page, [$settings_slug, 'language-learning-tools-settings'], true)) {
        return true;
    }

    return false;
}

require_once LL_TOOLS_BASE_PATH . 'includes/bootstrap.php';

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

add_filter('puc_vcs_update_detection_strategies-language-learner-tools', 'll_tools_filter_update_detection_strategies');

$ll_tools_update_checker = null;
if (ll_tools_should_boot_update_checker()) {
    $ll_tools_update_branch = ll_tools_get_update_branch();
    $ll_tools_update_checker = PucFactory::buildUpdateChecker(
        'https://github.com/stronganchor/language-learner-tools',
        __FILE__,
        'language-learner-tools'
    );
    ll_tools_configure_update_checker($ll_tools_update_checker, $ll_tools_update_branch);
}

add_action('update_option_ll_update_branch', function ($old_value, $value, $option_name) {
    global $ll_tools_update_checker;
    if (empty($ll_tools_update_checker)) {
        return;
    }
    $branch = ll_tools_normalize_update_branch($value);
    ll_tools_configure_update_checker($ll_tools_update_checker, $branch);
    $ll_tools_update_checker->resetUpdateState();
    $ll_tools_update_checker->checkForUpdates();
}, 10, 3);

/**
 * Determine whether the current user should see plugin update UI.
 */
function ll_tools_user_can_manage_plugin_updates() {
    if (!is_user_logged_in()) {
        return false;
    }

    if (!current_user_can('update_plugins')) {
        return false;
    }

    return current_user_can('view_ll_tools')
        || current_user_can('manage_options')
        || current_user_can('manage_network_plugins');
}

/**
 * Treat administrators as LL Tools viewers even if the stored role cap drifts.
 *
 * Some production environments lose the persisted custom role capability during
 * updates or syncs. All administrators already have stricter capabilities than
 * `view_ll_tools`, so mirroring that cap for those users keeps the plugin's
 * admin pages routable without weakening access.
 *
 * @param array<string,bool> $allcaps
 * @param array<int,string>  $caps
 * @param array<int,mixed>   $args
 * @param WP_User            $user
 * @return array<string,bool>
 */
function ll_tools_grant_view_cap_to_administrators($allcaps, $caps, $args, $user) {
    if (!$user instanceof WP_User || !is_array($allcaps) || !is_array($caps)) {
        return $allcaps;
    }

    if (!in_array('view_ll_tools', $caps, true)) {
        return $allcaps;
    }

    $has_admin_cap = !empty($allcaps['manage_options'])
        || !empty($allcaps['manage_network'])
        || !empty($allcaps['manage_network_options'])
        || !empty($allcaps['manage_network_plugins']);

    if ($has_admin_cap) {
        $allcaps['view_ll_tools'] = true;
    }

    return $allcaps;
}
add_filter('user_has_cap', 'll_tools_grant_view_cap_to_administrators', 10, 4);

/**
 * Queue one-time post-update tasks that depend on runtime-registered routes.
 */
function ll_tools_schedule_post_update_maintenance(): void {
    set_transient('ll_tools_vocab_lesson_flush_rewrite', 1, 10 * MINUTE_IN_SECONDS);
    if (function_exists('ll_tools_request_wordset_category_search_rebuild_sweep')) {
        ll_tools_request_wordset_category_search_rebuild_sweep(5);
    }
}

function ll_tools_dotless_i_recording_ipa_migration_batch_size(): int {
    return max(1, min(250, (int) apply_filters('ll_tools_dotless_i_ipa_migration_batch_size', 50)));
}

function ll_tools_dotless_i_recording_ipa_migration_state(): array {
    $state = get_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_STATE_OPTION, []);
    $state = is_array($state) ? $state : [];

    return [
        'cursor' => max(0, (int) ($state['cursor'] ?? 0)),
        'processed' => max(0, (int) ($state['processed'] ?? 0)),
        'updated' => max(0, (int) ($state['updated'] ?? 0)),
        'status' => sanitize_key((string) ($state['status'] ?? 'pending')),
        'updated_at' => max(0, (int) ($state['updated_at'] ?? 0)),
    ];
}

function ll_tools_schedule_dotless_i_recording_ipa_migration(int $delay_seconds = 5): bool {
    if ((int) get_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_OPTION, 0) >= 1) {
        return true;
    }
    if (wp_next_scheduled(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_HOOK)) {
        return true;
    }

    return wp_schedule_single_event(
        time() + max(1, min(HOUR_IN_SECONDS, $delay_seconds)),
        LL_TOOLS_DOTLESS_I_IPA_MIGRATION_HOOK
    ) !== false;
}

/**
 * Acquire an exact-owner lease for the bounded IPA data migration.
 *
 * @return array{acquired:bool,value:string}
 */
function ll_tools_acquire_dotless_i_recording_ipa_migration_lease(int $ttl = 300): array {
    global $wpdb;

    $ttl = max(MINUTE_IN_SECONDS, min(HOUR_IN_SECONDS, $ttl));
    $now = time();
    $value = ($now + $ttl) . '|' . (function_exists('wp_generate_uuid4')
        ? wp_generate_uuid4()
        : hash('sha256', microtime(true) . '|' . wp_rand()));
    if (add_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_LOCK_OPTION, $value, '', false)) {
        return ['acquired' => true, 'value' => $value];
    }

    $current = (string) get_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_LOCK_OPTION, '');
    $separator = strpos($current, '|');
    $expires_at = $separator === false ? (int) $current : (int) substr($current, 0, $separator);
    if ($expires_at > $now) {
        return ['acquired' => false, 'value' => ''];
    }

    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
        $value,
        LL_TOOLS_DOTLESS_I_IPA_MIGRATION_LOCK_OPTION,
        $current
    ));
    wp_cache_delete(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_LOCK_OPTION, 'options');

    return ['acquired' => $updated === 1, 'value' => $updated === 1 ? $value : ''];
}

function ll_tools_release_dotless_i_recording_ipa_migration_lease(array $lease): void {
    global $wpdb;

    $value = (string) ($lease['value'] ?? '');
    if ($value === '') {
        return;
    }
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
        LL_TOOLS_DOTLESS_I_IPA_MIGRATION_LOCK_OPTION,
        $value
    ));
    wp_cache_delete(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_LOCK_OPTION, 'options');
}

/**
 * Rewrite one keyset page of accidental dotless-i IPA characters.
 *
 * @return array{processed:int,updated:int,next_cursor:int,has_more:bool,failed:bool,word_ids:int[]}
 */
function ll_tools_normalize_dotless_i_recording_ipa_meta_batch(int $after_meta_id = 0, int $batch_size = 0): array {
    global $wpdb;

    if (!($wpdb instanceof wpdb)) {
        return [
            'processed' => 0,
            'updated' => 0,
            'next_cursor' => max(0, $after_meta_id),
            'has_more' => false,
            'failed' => true,
            'word_ids' => [],
        ];
    }

    $after_meta_id = max(0, $after_meta_id);
    $batch_size = $batch_size > 0
        ? min(250, $batch_size)
        : ll_tools_dotless_i_recording_ipa_migration_batch_size();
    $dotless_i = "\u{0131}";
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT pm.meta_id, pm.post_id, pm.meta_value, p.post_parent
         FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = %s
           AND p.post_type = %s
           AND pm.meta_id > %d
           AND pm.meta_value LIKE %s
         ORDER BY pm.meta_id ASC
         LIMIT %d",
        'recording_ipa',
        'word_audio',
        $after_meta_id,
        '%' . $wpdb->esc_like($dotless_i) . '%',
        $batch_size + 1
    ));
    if ($wpdb->last_error !== '') {
        return [
            'processed' => 0,
            'updated' => 0,
            'next_cursor' => $after_meta_id,
            'has_more' => true,
            'failed' => true,
            'word_ids' => [],
        ];
    }

    $has_more = count((array) $rows) > $batch_size;
    $rows = array_slice((array) $rows, 0, $batch_size);
    $processed = 0;
    $updated_count = 0;
    $word_ids = [];
    foreach ($rows as $row) {
        $meta_id = max(0, (int) ($row->meta_id ?? 0));
        $recording_id = (int) ($row->post_id ?? 0);
        if ($meta_id <= 0 || $recording_id <= 0) {
            continue;
        }

        $current = (string) ($row->meta_value ?? '');
        $normalized = function_exists('ll_tools_word_grid_normalize_ipa_output')
            ? ll_tools_word_grid_normalize_ipa_output($current, 'ipa')
            : str_replace($dotless_i, "\u{026A}", $current);
        if ($current === $normalized) {
            $after_meta_id = $meta_id;
            $processed++;
            continue;
        }

        if (update_metadata_by_mid('post', $meta_id, $normalized, 'recording_ipa') === false) {
            return [
                'processed' => $processed,
                'updated' => $updated_count,
                'next_cursor' => $after_meta_id,
                'has_more' => true,
                'failed' => true,
                'word_ids' => array_map('intval', array_keys($word_ids)),
            ];
        }
        $after_meta_id = $meta_id;
        $processed++;
        $updated_count++;

        $word_id = (int) ($row->post_parent ?? 0);
        if ($word_id > 0) {
            $word_ids[$word_id] = true;
        }
    }

    return [
        'processed' => $processed,
        'updated' => $updated_count,
        'next_cursor' => $after_meta_id,
        'has_more' => $has_more,
        'failed' => false,
        'word_ids' => array_map('intval', array_keys($word_ids)),
    ];
}

/**
 * Backward-compatible explicit maintenance helper; automatic work uses cron.
 */
function ll_tools_normalize_dotless_i_recording_ipa_meta(): int {
    $batch = ll_tools_normalize_dotless_i_recording_ipa_meta_batch(
        0,
        ll_tools_dotless_i_recording_ipa_migration_batch_size()
    );
    foreach ((array) ($batch['word_ids'] ?? []) as $word_id) {
        if (function_exists('ll_tools_word_grid_schedule_wordset_ipa_rebuild')) {
            ll_tools_word_grid_schedule_wordset_ipa_rebuild((int) $word_id, 5 * MINUTE_IN_SECONDS);
        }
    }

    return (int) ($batch['updated'] ?? 0);
}

function ll_tools_run_dotless_i_recording_ipa_migration_batch(): void {
    if ((int) get_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_OPTION, 0) >= 1) {
        return;
    }

    $lease = ll_tools_acquire_dotless_i_recording_ipa_migration_lease();
    if (empty($lease['acquired'])) {
        ll_tools_schedule_dotless_i_recording_ipa_migration(30);
        return;
    }

    try {
        $state = ll_tools_dotless_i_recording_ipa_migration_state();
        $batch = ll_tools_normalize_dotless_i_recording_ipa_meta_batch((int) $state['cursor']);
        $state['cursor'] = max((int) $state['cursor'], (int) ($batch['next_cursor'] ?? 0));
        $state['processed'] += max(0, (int) ($batch['processed'] ?? 0));
        $state['updated'] += max(0, (int) ($batch['updated'] ?? 0));
        $state['updated_at'] = time();
        foreach ((array) ($batch['word_ids'] ?? []) as $word_id) {
            if (function_exists('ll_tools_word_grid_schedule_wordset_ipa_rebuild')) {
                ll_tools_word_grid_schedule_wordset_ipa_rebuild((int) $word_id, 5 * MINUTE_IN_SECONDS);
            }
        }

        if (!empty($batch['failed'])) {
            $state['status'] = 'retry';
            update_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_STATE_OPTION, $state, false);
            ll_tools_schedule_dotless_i_recording_ipa_migration(5 * MINUTE_IN_SECONDS);
            return;
        }

        if (!empty($batch['has_more'])) {
            $state['status'] = 'running';
            update_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_STATE_OPTION, $state, false);
            ll_tools_schedule_dotless_i_recording_ipa_migration(5);
            return;
        }

        $state['status'] = 'complete';
        update_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_STATE_OPTION, $state, false);
        update_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_OPTION, 1, false);
    } finally {
        ll_tools_release_dotless_i_recording_ipa_migration_lease($lease);
    }
}
add_action(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_HOOK, 'll_tools_run_dotless_i_recording_ipa_migration_batch');

function ll_tools_maybe_normalize_dotless_i_recording_ipa_meta(): void {
    $stored_version = (int) get_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_OPTION, 0);
    if ($stored_version >= 1) {
        return;
    }

    ll_tools_schedule_dotless_i_recording_ipa_migration(5);
}
add_action('init', 'll_tools_maybe_normalize_dotless_i_recording_ipa_meta', 6);

/**
 * Detect deployed version changes even when WordPress update hooks were skipped.
 */
function ll_tools_normalize_recent_plugin_versions($versions): array {
    $normalized = [];
    $seen = [];
    $limit = max(1, min(20, (int) LL_TOOLS_RECENT_VERSION_HISTORY_LIMIT));

    foreach (is_array($versions) ? $versions : [] as $version) {
        $version = trim((string) $version);
        if (
            $version === ''
            || strlen($version) > 64
            || !preg_match('/^[0-9A-Za-z][0-9A-Za-z._+-]*$/', $version)
            || isset($seen[$version])
        ) {
            continue;
        }
        $seen[$version] = true;
        $normalized[] = $version;
        if (count($normalized) >= $limit) {
            break;
        }
    }

    return $normalized;
}

function ll_tools_get_recent_plugin_versions(): array {
    return ll_tools_normalize_recent_plugin_versions(
        get_option(LL_TOOLS_RECENT_VERSION_HISTORY_OPTION, [])
    );
}

function ll_tools_record_recent_plugin_version(string $version): bool {
    $candidate = ll_tools_normalize_recent_plugin_versions([$version]);
    if (empty($candidate)) {
        return false;
    }

    $version = (string) $candidate[0];
    $history = ll_tools_get_recent_plugin_versions();
    $next_history = ll_tools_normalize_recent_plugin_versions(
        array_merge([$version], $history)
    );
    $existing = get_option(LL_TOOLS_RECENT_VERSION_HISTORY_OPTION, null);
    if ($existing === null) {
        add_option(
            LL_TOOLS_RECENT_VERSION_HISTORY_OPTION,
            $next_history,
            '',
            false
        );
    } elseif ($history !== $next_history || !is_array($existing)) {
        update_option(
            LL_TOOLS_RECENT_VERSION_HISTORY_OPTION,
            $next_history,
            false
        );
    }
    wp_cache_delete(LL_TOOLS_RECENT_VERSION_HISTORY_OPTION, 'options');

    return in_array($version, ll_tools_get_recent_plugin_versions(), true);
}

function ll_tools_maybe_run_version_maintenance(): void {
    $current_version = defined('LL_TOOLS_VERSION') ? (string) LL_TOOLS_VERSION : '';
    if ($current_version === '') {
        return;
    }

    $stored_version = (string) get_option(LL_TOOLS_VERSION_OPTION, '');
    if ($stored_version === $current_version) {
        return;
    }

    ll_tools_schedule_post_update_maintenance();
    $normalized_stored_version = ll_tools_normalize_recent_plugin_versions([$stored_version]);
    if (
        !empty($normalized_stored_version)
        && !ll_tools_record_recent_plugin_version((string) $normalized_stored_version[0])
    ) {
        // Keep the old marker so a later request can retry recording the
        // compatibility signature before the deployed version is advanced.
        return;
    }

    update_option(LL_TOOLS_VERSION_OPTION, $current_version, false);
}
add_action('init', 'll_tools_maybe_run_version_maintenance', 5);

/**
 * Returns plugin update status for this plugin from WordPress/PUC caches.
 *
 * @return array{
 *   status:string,
 *   version:string,
 *   raw:object|null
 * }
 */
function ll_tools_get_plugin_update_status_details() {
    static $has_checked = false;
    static $cached_result = null;

    if ($has_checked) {
        return $cached_result;
    }
    $has_checked = true;

    $plugin_file = plugin_basename(LL_TOOLS_MAIN_FILE);
    $raw_update = null;
    $known_no_update = false;
    $known_checked = false;

    $updates = get_site_transient('update_plugins');
    if (is_object($updates)) {
        if (isset($updates->response)) {
            $response = is_array($updates->response) ? $updates->response : (array) $updates->response;
            if (!empty($response[$plugin_file]) && is_object($response[$plugin_file])) {
                $raw_update = $response[$plugin_file];
            }
        }

        if ($raw_update === null && isset($updates->no_update)) {
            $no_update = is_array($updates->no_update) ? $updates->no_update : (array) $updates->no_update;
            if (array_key_exists($plugin_file, $no_update)) {
                $known_no_update = true;
            }
        }

        if ($raw_update === null && isset($updates->checked)) {
            $checked = is_array($updates->checked) ? $updates->checked : (array) $updates->checked;
            if (array_key_exists($plugin_file, $checked)) {
                $known_checked = true;
            }
        }
    }

    if ($raw_update === null) {
        global $ll_tools_update_checker;
        if (is_object($ll_tools_update_checker) && method_exists($ll_tools_update_checker, 'getUpdate')) {
            $puc_update = $ll_tools_update_checker->getUpdate();
            if (is_object($puc_update)) {
                $raw_update = $puc_update;
            }
        }
    }

    $version = '';
    if (is_object($raw_update)) {
        if (!empty($raw_update->new_version) && is_string($raw_update->new_version)) {
            $version = trim((string) $raw_update->new_version);
        } elseif (!empty($raw_update->version) && is_string($raw_update->version)) {
            $version = trim((string) $raw_update->version);
        }
    }

    if ($version !== '') {
        $cached_result = [
            'status' => 'available',
            'version' => $version,
            'raw' => $raw_update,
        ];
        return $cached_result;
    }

    if ($known_no_update || $known_checked) {
        $cached_result = [
            'status' => 'none',
            'version' => '',
            'raw' => null,
        ];
        return $cached_result;
    }

    $cached_result = [
        'status' => 'unknown',
        'version' => '',
        'raw' => null,
    ];

    return $cached_result;
}

/**
 * Returns available update info for this plugin from WordPress/PUC caches.
 *
 * @return array|null {
 *   @type string $version Available version string.
 *   @type object $raw     Raw update object from WP/PUC.
 * }
 */
function ll_tools_get_available_plugin_update_details() {
    $status = ll_tools_get_plugin_update_status_details();
    if (!is_array($status) || ($status['status'] ?? '') !== 'available') {
        return null;
    }

    return [
        'version' => (string) ($status['version'] ?? ''),
        'raw' => isset($status['raw']) && is_object($status['raw']) ? $status['raw'] : null,
    ];
}

/**
 * Build the authenticated update URL for this plugin.
 */
function ll_tools_get_plugin_update_action_url() {
    if (!ll_tools_user_can_manage_plugin_updates()) {
        return '';
    }

    $plugin_file = plugin_basename(LL_TOOLS_MAIN_FILE);
    $url = self_admin_url('update.php?action=upgrade-plugin&plugin=' . rawurlencode($plugin_file));

    return wp_nonce_url($url, 'upgrade-plugin_' . $plugin_file);
}

/**
 * Build the authenticated manual "check for updates" URL for this plugin.
 */
function ll_tools_get_plugin_update_check_action_url($redirect_to = '') {
    if (!ll_tools_user_can_manage_plugin_updates()) {
        return '';
    }

    $url = add_query_arg(
        [
            'action' => 'll_tools_check_plugin_update',
        ],
        admin_url('admin-post.php')
    );

    if (is_string($redirect_to) && $redirect_to !== '') {
        $url = add_query_arg('redirect_to', $redirect_to, $url);
    }

    return wp_nonce_url($url, 'll_tools_check_plugin_update');
}

/**
 * Manual update check endpoint for admins using the custom UI.
 */
function ll_tools_handle_manual_plugin_update_check() {
    if (!ll_tools_user_can_manage_plugin_updates()) {
        wp_die(esc_html__('You are not allowed to check plugin updates.', 'll-tools-text-domain'), 403);
    }

    check_admin_referer('ll_tools_check_plugin_update');

    $redirect_to = '';
    if (isset($_GET['redirect_to'])) {
        $redirect_to = wp_unslash((string) $_GET['redirect_to']);
    }
    $redirect_to = wp_validate_redirect($redirect_to, self_admin_url('plugins.php'));

    global $ll_tools_update_checker;
    if (is_object($ll_tools_update_checker)) {
        if (method_exists($ll_tools_update_checker, 'resetUpdateState')) {
            $ll_tools_update_checker->resetUpdateState();
        }
    }

    delete_site_transient('update_plugins');
    if (!function_exists('wp_update_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/update.php';
    }
    if (function_exists('wp_update_plugins')) {
        wp_update_plugins();
    } elseif (is_object($ll_tools_update_checker) && method_exists($ll_tools_update_checker, 'checkForUpdates')) {
        $ll_tools_update_checker->checkForUpdates();
    }

    wp_safe_redirect($redirect_to);
    exit;
}
add_action('admin_post_ll_tools_check_plugin_update', 'll_tools_handle_manual_plugin_update_check');

/**
 * Dashboard notice for plugin updates (when detected by WordPress/PUC).
 */
function ll_tools_maybe_render_plugin_update_dashboard_notice() {
    static $rendered = false;
    if ($rendered) {
        return;
    }

    if (!ll_tools_user_can_manage_plugin_updates()) {
        return;
    }

    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
        return;
    }

    if (!function_exists('get_current_screen')) {
        return;
    }

    $screen = get_current_screen();
    if (!$screen || !in_array($screen->base, ['dashboard', 'dashboard-network'], true)) {
        return;
    }

    $update = ll_tools_get_available_plugin_update_details();
    if (!is_array($update) || empty($update['version'])) {
        return;
    }

    $rendered = true;
    $version = (string) $update['version'];
    $update_url = ll_tools_get_plugin_update_action_url();
    if ($update_url === '') {
        return;
    }
    ?>
    <div class="notice notice-warning">
        <p>
            <?php
            echo esc_html(
                sprintf(
                    /* translators: %s: available plugin version */
                    __('Language Learner Tools update available: version %s.', 'll-tools-text-domain'),
                    $version
                )
            );
            ?>
            <a class="button button-primary" href="<?php echo esc_url($update_url); ?>">
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: %s: available plugin version */
                        __('Update to %s', 'll-tools-text-domain'),
                        $version
                    )
                );
                ?>
            </a>
        </p>
    </div>
    <?php
}
add_action('admin_notices', 'll_tools_maybe_render_plugin_update_dashboard_notice');
add_action('network_admin_notices', 'll_tools_maybe_render_plugin_update_dashboard_notice');

add_filter('upgrader_source_selection', function ($source, $remote_source, $upgrader) {
    global $wp_filesystem;
    if (!isset($source, $remote_source, $upgrader, $upgrader->skin, $wp_filesystem)) {
        return $source;
    }

    $plugin_basename = plugin_basename(__FILE__);
    $maybe_plugin = '';
    if (!empty($upgrader->skin->plugin)) {
        $maybe_plugin = $upgrader->skin->plugin;
    } elseif (!empty($upgrader->skin->plugin_info['Name'])) {
        // Handle manual uploads where plugin basename isn't set.
        $plugin_name = $upgrader->skin->plugin_info['Name'];
        $plugin_domain = !empty($upgrader->skin->plugin_info['TextDomain']) ? $upgrader->skin->plugin_info['TextDomain'] : '';
        if ($plugin_name === 'Language Learner Tools' || $plugin_domain === 'll-tools-text-domain') {
            $maybe_plugin = $plugin_basename;
        }
    } elseif (is_string($source) && strpos(basename($source), 'language-learner-tools') !== false) {
        // Fallback for cases where the installer can't determine plugin headers yet.
        $maybe_plugin = $plugin_basename;
    }

    // Only adjust the directory for this plugin.
    if ($maybe_plugin !== $plugin_basename) {
        return $source;
    }

    $corrected_source = trailingslashit($remote_source) . 'language-learner-tools/';
    if ($source === $corrected_source) {
        return $source;
    }

    if ($wp_filesystem->move($source, $corrected_source, true)) {
        return $corrected_source;
    }

    // Fall back to the original source if rename fails to avoid aborting the upgrade.
    return $source;
}, 9, 3);

add_action('upgrader_process_complete', function ($upgrader, $options) {
    if (empty($options['action']) || empty($options['type'])) {
        return;
    }
    if ($options['action'] !== 'update' || $options['type'] !== 'plugin') {
        return;
    }

    $plugins = [];
    if (!empty($options['plugins'])) {
        $plugins = (array) $options['plugins'];
    } elseif (!empty($options['plugin'])) {
        $plugins = [(string) $options['plugin']];
    }

    if (empty($plugins)) {
        return;
    }

    if (in_array(plugin_basename(LL_TOOLS_MAIN_FILE), $plugins, true)) {
        set_transient('ll_tools_seed_default_wordset', 1, 10 * MINUTE_IN_SECONDS);
        ll_tools_schedule_post_update_maintenance();
        if (function_exists('ll_tools_mark_vocab_lesson_recent_update')) {
            ll_tools_mark_vocab_lesson_recent_update();
        } else {
            set_transient('ll_tools_vocab_lesson_recent_update', time(), 30 * MINUTE_IN_SECONDS);
        }
    }
}, 10, 2);

/**
 * Resume durable LMS work that intentionally survives deactivation.
 */
function ll_tools_resume_lms_background_work(): void {
    // Deactivation clears the delivery event but intentionally preserves its
    // durable rows. Re-establish the earliest pending/retry/lease boundary so
    // a reactivated plugin cannot strand an already-queued grade.
    if (function_exists('ll_tools_grade_delivery_schedule_next_due')) {
        ll_tools_grade_delivery_schedule_next_due();
    }
    if (function_exists('ll_tools_privacy_resume_deleted_user_lms_cleanup')) {
        ll_tools_privacy_resume_deleted_user_lms_cleanup();
    }
    if (function_exists('ll_tools_google_classroom_schedule_oauth_state_cleanup')) {
        ll_tools_google_classroom_schedule_oauth_state_cleanup();
    }
}

// Actions to take on plugin activation
register_activation_hook(__FILE__, function () {
    // Add 'view_ll_tools' capability to administrator role
    $role = get_role('administrator');
    if ($role && !$role->has_cap('view_ll_tools')) {
        $role->add_cap('view_ll_tools');
    }
    // Flag post-activation tasks to run on the next init (after taxonomies are available).
    set_transient('ll_tools_seed_default_wordset', 1, 10 * MINUTE_IN_SECONDS);
    ll_tools_schedule_post_update_maintenance();
    set_transient('ll_tools_create_recording_page', 1, 10 * MINUTE_IN_SECONDS);
    // Safeguard to skip quiz page sync until seeding completes
    set_transient('ll_tools_skip_sync_until_seeded', 1, 10 * MINUTE_IN_SECONDS);

    if (function_exists('ll_tools_install_user_progress_schema')) {
        ll_tools_install_user_progress_schema();
    }
    if (function_exists('ll_tools_install_lms_assignment_schema')) {
        ll_tools_install_lms_assignment_schema();
    }
    if (function_exists('ll_tools_install_grade_delivery_schema')) {
        ll_tools_install_grade_delivery_schema();
    }
    if (function_exists('ll_tools_install_google_classroom_schema')) {
        ll_tools_install_google_classroom_schema();
    }
    if (function_exists('ll_tools_install_offline_app_session_schema')) {
        ll_tools_install_offline_app_session_schema();
    }
    if (function_exists('ll_tools_offline_app_schedule_session_cleanup')) {
        ll_tools_offline_app_schedule_session_cleanup();
    }
    if (function_exists('ll_tools_install_dictionary_lookup_schema')) {
        ll_tools_install_dictionary_lookup_schema();
    }
    if (function_exists('ll_tools_install_wordset_category_search_schema')) {
        ll_tools_install_wordset_category_search_schema();
    }
    if (
        function_exists('ll_tools_install_image_match_index_schema')
        && ll_tools_install_image_match_index_schema()
        && function_exists('ll_tools_image_match_index_schedule_rebuild')
    ) {
        ll_tools_image_match_index_schedule_rebuild(true);
    }
    if (function_exists('ll_tools_install_flashcard_payload_schema')) {
        ll_tools_install_flashcard_payload_schema();
    }
    if (function_exists('ll_tools_schedule_dictionary_lookup_rebuild')) {
        ll_tools_schedule_dictionary_lookup_rebuild(true);
    }
    ll_tools_resume_lms_background_work();
    if (function_exists('ll_tools_maybe_schedule_quiz_page_full_sync_follow_up')) {
        ll_tools_maybe_schedule_quiz_page_full_sync_follow_up();
    }
    if (function_exists('ll_tools_maybe_schedule_vocab_lesson_full_sync_follow_up')) {
        ll_tools_maybe_schedule_vocab_lesson_full_sync_follow_up();
    }
});

// Ensure this runs after CPTs/taxonomies are included (bootstrap requires them early).
add_action('init', 'll_tools_maybe_seed_default_wordset_and_assign', 20);

add_action('admin_init', function () {
    if (current_user_can('manage_options')) {
        $role = get_role('administrator');
        if ($role && !$role->has_cap('view_ll_tools')) {
            $role->add_cap('view_ll_tools');
        }
    }
});

/** Clear inventory rebuild transports while preserving their reusable snapshots. */
function ll_tools_clear_inventory_rebuild_schedules(bool $network_wide = false): void {
    $clear_current_site = static function (): void {
        // These hooks have per-viewer/wordset arguments; remove every argument set.
        if (defined('LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK')) {
            wp_unschedule_hook(LL_TOOLS_ADMIN_QUIZ_COUNT_HOOK);
        }
        if (defined('LL_TOOLS_IPA_INVENTORY_HOOK')) {
            wp_unschedule_hook(LL_TOOLS_IPA_INVENTORY_HOOK);
        }
        if (defined('LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK')) {
            wp_unschedule_hook(LL_TOOLS_WEBP_OPTIMIZER_SUMMARY_HOOK);
        }
    };
    if (!$network_wide || !is_multisite()) {
        $clear_current_site();
        return;
    }

    // Match the bounded site iteration used by media-cache deactivation.
    $offset = 0;
    do {
        $site_ids = get_sites([
            'network_id' => get_current_network_id(),
            'fields' => 'ids', 'number' => 100, 'offset' => $offset,
        ]);
        foreach ($site_ids as $site_id) {
            switch_to_blog((int) $site_id);
            try {
                $clear_current_site();
            } finally {
                restore_current_blog();
            }
        }
        $offset += count($site_ids);
    } while (count($site_ids) === 100);
}

/**
 * Removes 'view_ll_tools' capability on deactivation
 */
register_deactivation_hook(__FILE__, function ($network_wide = false) {
    $role = get_role('administrator');
    if ($role) {
        $role->remove_cap('view_ll_tools');
    }

    if (function_exists('ll_tools_clear_user_progress_retention_schedule')) {
        ll_tools_clear_user_progress_retention_schedule();
    }
    if (function_exists('ll_tools_clear_example_sentence_migration_schedule')) {
        ll_tools_clear_example_sentence_migration_schedule();
    }
    if (defined('LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK')) {
        wp_clear_scheduled_hook(LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK);
        wp_clear_scheduled_hook(LL_TOOLS_OFFLINE_APP_SESSION_CLEANUP_HOOK, ['continuation']);
    }
    if (defined('LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK')) {
        wp_clear_scheduled_hook(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK);
        wp_clear_scheduled_hook(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, ['continuation']);
    }
    if (defined('LL_TOOLS_GRADE_DELIVERY_WORKER_HOOK')) {
        wp_clear_scheduled_hook(LL_TOOLS_GRADE_DELIVERY_WORKER_HOOK);
    }
    if (defined('LL_TOOLS_GOOGLE_CLASSROOM_OAUTH_CLEANUP_HOOK')) {
        wp_clear_scheduled_hook(LL_TOOLS_GOOGLE_CLASSROOM_OAUTH_CLEANUP_HOOK);
    }
    if (defined('LL_TOOLS_QUIZ_PAGE_FULL_SYNC_EVENT')) {
        wp_clear_scheduled_hook(LL_TOOLS_QUIZ_PAGE_FULL_SYNC_EVENT);
    }
    if (defined('LL_TOOLS_QUIZ_PAGE_SYNC_EVENT')) {
        wp_clear_scheduled_hook(LL_TOOLS_QUIZ_PAGE_SYNC_EVENT);
    }
    if (defined('LL_TOOLS_VOCAB_LESSON_FULL_SYNC_EVENT')) {
        wp_clear_scheduled_hook(LL_TOOLS_VOCAB_LESSON_FULL_SYNC_EVENT);
    }
    if (defined('LL_TOOLS_VOCAB_LESSON_SYNC_EVENT')) {
        wp_clear_scheduled_hook(LL_TOOLS_VOCAB_LESSON_SYNC_EVENT);
    }
    ll_tools_clear_inventory_rebuild_schedules((bool) $network_wide);
});

/**
 * Loads the plugin text domain for internationalization.
 */
function ll_tools_load_textdomain() {
    load_plugin_textdomain('ll-tools-text-domain', false, basename(dirname(__FILE__)) . '/languages');
}
add_action('plugins_loaded', 'll_tools_load_textdomain');

/* Embed Flashcard Pages - create embeddable quiz pages for each category */
function ll_embed_rewrite_rule() {
    add_rewrite_rule('^embed/([^/]+)/?$', 'index.php?embed_category=$matches[1]', 'top');
}
add_action('init', 'll_embed_rewrite_rule');

function ll_embed_query_vars($vars) {
    $vars[] = 'embed_category';
    return $vars;
}
add_filter('query_vars', 'll_embed_query_vars');

function ll_embed_template_include($template) {
    if (get_query_var('embed_category')) {
        return LL_TOOLS_BASE_PATH . 'includes/pages/embed-page.php';
    }
    return $template;
}
add_filter('template_include', 'll_embed_template_include');

/**
 * Hide the admin bar on embed quiz pages for all users/roles.
 *
 * @param bool $show Whether to show the admin bar.
 * @return bool
 */
function ll_hide_admin_bar_on_embed_pages($show) {
    if (get_query_var('embed_category')) {
        return false;
    }

    return $show;
}
add_filter('show_admin_bar', 'll_hide_admin_bar_on_embed_pages', 1000);

/**
 * Add a "Settings" link on the Plugins screen row for this plugin.
 */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    if (is_network_admin()) {
        return $links;
    }

    $url = admin_url('admin.php?page=' . LL_TOOLS_SETTINGS_SLUG);
    $settings_link = '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'll-tools-text-domain') . '</a>';

    array_unshift($links, $settings_link);
    return $links;
});

?>
