<?php
if (!defined('WPINC')) { die; }

if (!defined('LL_TOOLS_TEACHER_CLASS_POST_TYPE')) {
    define('LL_TOOLS_TEACHER_CLASS_POST_TYPE', 'll_teacher_class');
}
if (!defined('LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META')) {
    define('LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META', '_ll_teacher_class_student_ids');
}
if (!defined('LL_TOOLS_TEACHER_CLASS_WORDSET_ID_META')) {
    define('LL_TOOLS_TEACHER_CLASS_WORDSET_ID_META', '_ll_teacher_class_wordset_id');
}
if (!defined('LL_TOOLS_STUDENT_CLASS_IDS_META')) {
    define('LL_TOOLS_STUDENT_CLASS_IDS_META', 'll_tools_teacher_class_ids');
}
if (!defined('LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG')) {
    define('LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG', 'll_tools_class_invite');
}
if (!defined('LL_TOOLS_TEACHER_CLASS_NOTICE_QUERY_ARG')) {
    define('LL_TOOLS_TEACHER_CLASS_NOTICE_QUERY_ARG', 'll_tools_class_notice');
}

if (!function_exists('ll_tools_register_teacher_class_post_type')) {
    function ll_tools_register_teacher_class_post_type(): void {
        $labels = [
            'name' => __('Classes', 'll-tools-text-domain'),
            'singular_name' => __('Class', 'll-tools-text-domain'),
        ];

        register_post_type(LL_TOOLS_TEACHER_CLASS_POST_TYPE, [
            'labels' => $labels,
            'public' => false,
            'show_ui' => false,
            'show_in_menu' => false,
            'show_in_admin_bar' => false,
            'exclude_from_search' => true,
            'publicly_queryable' => false,
            'query_var' => false,
            'rewrite' => false,
            'supports' => ['title', 'author'],
            'map_meta_cap' => false,
            'capability_type' => 'post',
        ]);
    }
}
add_action('init', 'll_tools_register_teacher_class_post_type', 5);

if (!function_exists('ll_tools_teacher_class_normalize_ids')) {
    function ll_tools_teacher_class_normalize_ids($raw): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $raw), static function (int $id): bool {
            return $id > 0;
        })));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }
}

if (!function_exists('ll_tools_get_teacher_class')) {
    function ll_tools_get_teacher_class(int $class_id): ?WP_Post {
        if ($class_id <= 0) {
            return null;
        }

        $post = get_post($class_id);
        if (!($post instanceof WP_Post) || $post->post_type !== LL_TOOLS_TEACHER_CLASS_POST_TYPE) {
            return null;
        }

        return $post;
    }
}

if (!function_exists('ll_tools_teacher_class_exists')) {
    function ll_tools_teacher_class_exists(int $class_id): bool {
        return ll_tools_get_teacher_class($class_id) instanceof WP_Post;
    }
}

if (!function_exists('ll_tools_teacher_class_get_owner_id')) {
    function ll_tools_teacher_class_get_owner_id(int $class_id): int {
        $class_post = ll_tools_get_teacher_class($class_id);
        if (!($class_post instanceof WP_Post)) {
            return 0;
        }

        return max(0, (int) $class_post->post_author);
    }
}

if (!function_exists('ll_tools_teacher_class_get_name')) {
    function ll_tools_teacher_class_get_name(int $class_id): string {
        $class_post = ll_tools_get_teacher_class($class_id);
        if (!($class_post instanceof WP_Post)) {
            return '';
        }

        return sanitize_text_field((string) $class_post->post_title);
    }
}

if (!function_exists('ll_tools_teacher_class_get_available_wordsets')) {
    function ll_tools_teacher_class_get_available_wordsets(): array {
        $terms = get_terms([
            'taxonomy' => 'wordset',
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);

        if (is_wp_error($terms) || !is_array($terms)) {
            return [];
        }

        return array_values(array_filter($terms, static function ($term): bool {
            return ($term instanceof WP_Term) && !is_wp_error($term);
        }));
    }
}

if (!function_exists('ll_tools_teacher_class_is_valid_wordset_id')) {
    function ll_tools_teacher_class_is_valid_wordset_id(int $wordset_id): bool {
        if ($wordset_id <= 0) {
            return false;
        }

        $term = get_term($wordset_id, 'wordset');
        return ($term instanceof WP_Term) && !is_wp_error($term);
    }
}

if (!function_exists('ll_tools_teacher_class_get_single_wordset_id')) {
    function ll_tools_teacher_class_get_single_wordset_id(): int {
        $wordsets = ll_tools_teacher_class_get_available_wordsets();
        if (count($wordsets) !== 1 || !($wordsets[0] instanceof WP_Term)) {
            return 0;
        }

        return max(0, (int) $wordsets[0]->term_id);
    }
}

if (!function_exists('ll_tools_teacher_class_resolve_wordset_id')) {
    function ll_tools_teacher_class_resolve_wordset_id($wordset = 0): int {
        if ($wordset instanceof WP_Term) {
            return ($wordset->taxonomy === 'wordset')
                ? max(0, (int) $wordset->term_id)
                : 0;
        }

        if (is_numeric($wordset)) {
            $wordset_id = max(0, (int) $wordset);
            if (ll_tools_teacher_class_is_valid_wordset_id($wordset_id)) {
                return $wordset_id;
            }
        } elseif (is_string($wordset)) {
            $candidate = trim($wordset);
            if ($candidate !== '') {
                $term = get_term_by('slug', sanitize_title($candidate), 'wordset');
                if (!($term instanceof WP_Term) || is_wp_error($term)) {
                    $term = get_term_by('name', $candidate, 'wordset');
                }
                if (($term instanceof WP_Term) && !is_wp_error($term)) {
                    return max(0, (int) $term->term_id);
                }
            }
        }

        return ll_tools_teacher_class_get_single_wordset_id();
    }
}

if (!function_exists('ll_tools_teacher_class_require_wordset_id')) {
    function ll_tools_teacher_class_require_wordset_id($wordset = 0) {
        $resolved_wordset_id = ll_tools_teacher_class_resolve_wordset_id($wordset);
        if ($resolved_wordset_id > 0) {
            return $resolved_wordset_id;
        }

        $available_wordsets = ll_tools_teacher_class_get_available_wordsets();
        if (empty($available_wordsets)) {
            return new WP_Error('missing_wordset', __('Create a word set before creating a class.', 'll-tools-text-domain'));
        }

        return new WP_Error('missing_wordset', __('Select a word set for this class.', 'll-tools-text-domain'));
    }
}

if (!function_exists('ll_tools_teacher_class_get_wordset_id')) {
    function ll_tools_teacher_class_get_wordset_id(int $class_id): int {
        if (!ll_tools_teacher_class_exists($class_id)) {
            return 0;
        }

        $stored_wordset_id = max(0, (int) get_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_WORDSET_ID_META, true));
        if (ll_tools_teacher_class_is_valid_wordset_id($stored_wordset_id)) {
            return $stored_wordset_id;
        }

        return ll_tools_teacher_class_get_single_wordset_id();
    }
}

if (!function_exists('ll_tools_teacher_class_get_wordset_term')) {
    function ll_tools_teacher_class_get_wordset_term(int $class_id): ?WP_Term {
        $wordset_id = ll_tools_teacher_class_get_wordset_id($class_id);
        if ($wordset_id <= 0) {
            return null;
        }

        $term = get_term($wordset_id, 'wordset');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            return null;
        }

        return $term;
    }
}

if (!function_exists('ll_tools_teacher_class_get_wordset_name')) {
    function ll_tools_teacher_class_get_wordset_name(int $class_id): string {
        $wordset_term = ll_tools_teacher_class_get_wordset_term($class_id);
        if (!($wordset_term instanceof WP_Term)) {
            return '';
        }

        return sanitize_text_field((string) $wordset_term->name);
    }
}

if (!function_exists('ll_tools_teacher_class_matches_wordset')) {
    function ll_tools_teacher_class_matches_wordset(int $class_id, int $wordset_id): bool {
        $wordset_id = max(0, $wordset_id);
        if ($wordset_id <= 0) {
            return true;
        }

        return ll_tools_teacher_class_get_wordset_id($class_id) === $wordset_id;
    }
}

if (!function_exists('ll_tools_teacher_class_user_can_access')) {
    function ll_tools_teacher_class_user_can_access(int $class_id, int $user_id = 0): bool {
        $uid = (int) ($user_id ?: get_current_user_id());
        if ($uid <= 0 || !ll_tools_teacher_class_exists($class_id)) {
            return false;
        }

        if (user_can($uid, 'manage_options')) {
            return true;
        }

        if (!function_exists('ll_tools_user_can_view_class_progress') || !ll_tools_user_can_view_class_progress($uid)) {
            return false;
        }

        return ll_tools_teacher_class_get_owner_id($class_id) === $uid;
    }
}

if (!function_exists('ll_tools_teacher_class_get_student_ids')) {
    function ll_tools_teacher_class_get_student_ids(int $class_id): array {
        if (!ll_tools_teacher_class_exists($class_id)) {
            return [];
        }

        return ll_tools_teacher_class_normalize_ids(
            get_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, true)
        );
    }
}

if (!function_exists('ll_tools_teacher_class_get_ids_for_student')) {
    function ll_tools_teacher_class_get_ids_for_student(int $user_id): array {
        if ($user_id <= 0) {
            return [];
        }

        return ll_tools_teacher_class_normalize_ids(
            get_user_meta($user_id, LL_TOOLS_STUDENT_CLASS_IDS_META, true)
        );
    }
}

if (!function_exists('ll_tools_teacher_class_user_is_student')) {
    function ll_tools_teacher_class_user_is_student(int $class_id, int $user_id): bool {
        if ($class_id <= 0 || $user_id <= 0) {
            return false;
        }

        return in_array($user_id, ll_tools_teacher_class_get_student_ids($class_id), true);
    }
}

if (!function_exists('ll_tools_teacher_class_deletion_lease_option_name')) {
    function ll_tools_teacher_class_deletion_lease_option_name(int $class_id): string {
        return 'll_tools_teacher_class_delete_' . max(0, $class_id);
    }
}

if (!function_exists('ll_tools_teacher_class_deletion_lease_ttl')) {
    function ll_tools_teacher_class_deletion_lease_ttl(int $class_id): int {
        return max(MINUTE_IN_SECONDS, min(30 * MINUTE_IN_SECONDS, (int) apply_filters(
            'll_tools_teacher_class_deletion_lease_ttl',
            5 * MINUTE_IN_SECONDS,
            $class_id
        )));
    }
}

if (!function_exists('ll_tools_teacher_class_read_deletion_lease')) {
    /**
     * Read the lease directly so membership checks cannot use a stale options
     * cache populated before a concurrent deletion began.
     *
     * @return array{active:bool,option_name:string,value:string,expires_at:int}|WP_Error
     */
    function ll_tools_teacher_class_read_deletion_lease(int $class_id) {
        global $wpdb;

        if ($class_id <= 0) {
            return new WP_Error('teacher_class_deletion_lease_invalid');
        }

        $option_name = ll_tools_teacher_class_deletion_lease_option_name($class_id);
        $wpdb->last_error = '';
        $stored_value = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            $option_name
        ));
        if ((string) $wpdb->last_error !== '') {
            return new WP_Error('teacher_class_deletion_lease_read_failed');
        }

        $value = $stored_value === null ? '' : (string) $stored_value;
        $separator = strpos($value, '|');
        $expires_at = $separator === false ? 0 : (int) substr($value, 0, $separator);

        return [
            'active' => $value !== '' && $expires_at > time(),
            'option_name' => $option_name,
            'value' => $value,
            'expires_at' => $expires_at,
        ];
    }
}

if (!function_exists('ll_tools_teacher_class_acquire_deletion_lease')) {
    /**
     * Acquire an expiring exact-owner lease for one class deletion.
     *
     * @return array{acquired:bool,option_name:string,value:string,token:string,expires_at:int,error:string}
     */
    function ll_tools_teacher_class_acquire_deletion_lease(int $class_id): array {
        global $wpdb;

        $empty = [
            'acquired' => false,
            'option_name' => '',
            'value' => '',
            'token' => '',
            'expires_at' => 0,
            'error' => 'invalid',
        ];
        if ($class_id <= 0) {
            return $empty;
        }

        $option_name = ll_tools_teacher_class_deletion_lease_option_name($class_id);
        $token = function_exists('wp_generate_uuid4')
            ? wp_generate_uuid4()
            : hash('sha256', $class_id . '|' . microtime(true) . '|' . wp_rand());
        $expires_at = time() + ll_tools_teacher_class_deletion_lease_ttl($class_id);
        $value = $expires_at . '|' . $token;
        $lease = [
            'acquired' => true,
            'option_name' => $option_name,
            'value' => $value,
            'token' => $token,
            'expires_at' => $expires_at,
            'error' => '',
        ];

        if (add_option($option_name, $value, '', false)) {
            return $lease;
        }

        $current = ll_tools_teacher_class_read_deletion_lease($class_id);
        if (is_wp_error($current)) {
            $empty['option_name'] = $option_name;
            $empty['error'] = 'read_failed';
            return $empty;
        }
        if (!empty($current['active'])) {
            $empty['option_name'] = $option_name;
            $empty['error'] = 'busy';
            return $empty;
        }

        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options}
             SET option_value = %s
             WHERE option_name = %s AND option_value = %s",
            $value,
            $option_name,
            (string) ($current['value'] ?? '')
        ));
        wp_cache_delete($option_name, 'options');
        if ($updated !== 1) {
            $empty['option_name'] = $option_name;
            $empty['error'] = 'busy';
            return $empty;
        }

        return $lease;
    }
}

if (!function_exists('ll_tools_teacher_class_refresh_deletion_lease')) {
    /** Refresh only the lease still owned by this exact deletion request. */
    function ll_tools_teacher_class_refresh_deletion_lease(int $class_id, array &$lease): bool {
        global $wpdb;

        $option_name = (string) ($lease['option_name'] ?? '');
        $value = (string) ($lease['value'] ?? '');
        $token = (string) ($lease['token'] ?? '');
        if (
            $class_id <= 0
            || $option_name !== ll_tools_teacher_class_deletion_lease_option_name($class_id)
            || $value === ''
            || $token === ''
        ) {
            return false;
        }

        $expires_at = time() + ll_tools_teacher_class_deletion_lease_ttl($class_id);
        $next_value = $expires_at . '|' . $token;
        if ($next_value === $value) {
            $current = ll_tools_teacher_class_read_deletion_lease($class_id);
            return is_array($current)
                && !empty($current['active'])
                && hash_equals($value, (string) ($current['value'] ?? ''));
        }

        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options}
             SET option_value = %s
             WHERE option_name = %s AND option_value = %s",
            $next_value,
            $option_name,
            $value
        ));
        wp_cache_delete($option_name, 'options');
        if ($updated !== 1) {
            return false;
        }

        $lease['value'] = $next_value;
        $lease['expires_at'] = $expires_at;
        return true;
    }
}

if (!function_exists('ll_tools_teacher_class_release_deletion_lease')) {
    /** Release only the exact lease still owned by this deletion request. */
    function ll_tools_teacher_class_release_deletion_lease(array &$lease): void {
        global $wpdb;

        $option_name = (string) ($lease['option_name'] ?? '');
        $value = (string) ($lease['value'] ?? '');
        if ($option_name !== '' && $value !== '') {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                $option_name,
                $value
            ));
            wp_cache_delete($option_name, 'options');
        }
        $lease = [];
    }
}

if (!function_exists('ll_tools_teacher_class_deletion_lease_allows_mutation')) {
    /**
     * Allow normal mutations when no deletion is active, or the exact deletion
     * owner while it removes the roster. Database read failures fail closed.
     */
    function ll_tools_teacher_class_deletion_lease_allows_mutation(int $class_id, array $lease = []): bool {
        $current = ll_tools_teacher_class_read_deletion_lease($class_id);
        if (is_wp_error($current)) {
            return false;
        }
        if (empty($current['active'])) {
            return true;
        }

        $expected_option_name = (string) ($lease['option_name'] ?? '');
        $expected_value = (string) ($lease['value'] ?? '');
        return $expected_option_name !== ''
            && $expected_option_name === (string) ($current['option_name'] ?? '')
            && $expected_value !== ''
            && hash_equals((string) ($current['value'] ?? ''), $expected_value);
    }
}

if (!function_exists('ll_tools_teacher_class_deletion_lease_is_owned')) {
    /** Verify that the supplied lease is still the active exact owner. */
    function ll_tools_teacher_class_deletion_lease_is_owned(int $class_id, array $lease): bool {
        $current = ll_tools_teacher_class_read_deletion_lease($class_id);
        if (is_wp_error($current) || empty($current['active'])) {
            return false;
        }

        $option_name = (string) ($lease['option_name'] ?? '');
        $value = (string) ($lease['value'] ?? '');
        return $option_name !== ''
            && $option_name === (string) ($current['option_name'] ?? '')
            && $value !== ''
            && hash_equals((string) ($current['value'] ?? ''), $value);
    }
}

if (!function_exists('ll_tools_teacher_class_begin_student_membership_mutation')) {
    /**
     * Start a membership mutation using the privacy-safe lock order.
     *
     * @return array{session_lock:string,transaction:array,user_id:int}|WP_Error
     */
    function ll_tools_teacher_class_begin_student_membership_mutation(
        int $user_id,
        bool $allow_during_privacy = false
    ) {
        if (
            $user_id <= 0
            || !function_exists('ll_tools_offline_app_acquire_user_session_lock')
            || !function_exists('ll_tools_offline_app_release_user_session_lock')
            || !function_exists('ll_tools_user_progress_begin_event_transaction')
            || !function_exists('ll_tools_user_progress_lock_user_for_event')
        ) {
            return new WP_Error('teacher_class_membership_lock_unavailable');
        }

        $session_lock = ll_tools_offline_app_acquire_user_session_lock($user_id);
        if ($session_lock === '') {
            return new WP_Error('teacher_class_membership_lock_unavailable');
        }

        $transaction = ll_tools_user_progress_begin_event_transaction();
        if (!is_array($transaction)) {
            ll_tools_offline_app_release_user_session_lock($session_lock);
            return new WP_Error('teacher_class_membership_transaction_unavailable');
        }
        if (!ll_tools_user_progress_lock_user_for_event($user_id)) {
            ll_tools_user_progress_rollback_event_transaction($transaction, $user_id);
            ll_tools_offline_app_release_user_session_lock($session_lock);
            return new WP_Error('teacher_class_membership_user_lock_unavailable');
        }
        if (
            !$allow_during_privacy
            && (
                !function_exists('ll_tools_offline_app_user_data_write_is_fenced')
                || ll_tools_offline_app_user_data_write_is_fenced($user_id)
            )
        ) {
            ll_tools_user_progress_rollback_event_transaction($transaction, $user_id);
            ll_tools_offline_app_release_user_session_lock($session_lock);
            return new WP_Error('teacher_class_membership_privacy_erasure_in_progress');
        }

        return [
            'session_lock' => $session_lock,
            'transaction' => $transaction,
            'user_id' => $user_id,
        ];
    }
}

if (!function_exists('ll_tools_teacher_class_finish_student_membership_mutation')) {
    /**
     * Commit or roll back a membership mutation and release its advisory lock.
     *
     * @param array{session_lock:string,transaction:array,user_id:int}|array{} $context
     * @param array<int,int>                                                   $class_ids
     */
    function ll_tools_teacher_class_finish_student_membership_mutation(
        array &$context,
        bool $commit,
        array $class_ids = []
    ): bool {
        if ($context === []) {
            return false;
        }

        $transaction = is_array($context['transaction'] ?? null) ? $context['transaction'] : [];
        $user_id = (int) ($context['user_id'] ?? 0);
        $session_lock = (string) ($context['session_lock'] ?? '');
        $committed = false;
        if ($commit && $transaction !== []) {
            $committed = ll_tools_user_progress_commit_event_transaction($transaction);
            if (!$committed) {
                ll_tools_user_progress_rollback_event_transaction($transaction, $user_id);
            }
        } elseif ($transaction !== []) {
            ll_tools_user_progress_rollback_event_transaction($transaction, $user_id);
        }

        if (function_exists('ll_tools_user_progress_clear_user_cache')) {
            ll_tools_user_progress_clear_user_cache($user_id);
        } else {
            wp_cache_delete($user_id, 'user_meta');
            clean_user_cache($user_id);
        }
        foreach (ll_tools_teacher_class_normalize_ids($class_ids) as $class_id) {
            clean_post_cache($class_id);
        }
        ll_tools_offline_app_release_user_session_lock($session_lock);
        $context = [];

        return $commit && $committed;
    }
}

if (!function_exists('ll_tools_teacher_class_lock_for_membership_mutation')) {
    /** Lock the class row before reading its serialized membership meta. */
    function ll_tools_teacher_class_lock_for_membership_mutation(int $class_id): bool {
        global $wpdb;

        if ($class_id <= 0) {
            return false;
        }
        $wpdb->last_error = '';
        $locked_class_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE ID = %d AND post_type = %s FOR UPDATE",
            $class_id,
            LL_TOOLS_TEACHER_CLASS_POST_TYPE
        ));
        $locked = (int) $locked_class_id === $class_id && (string) $wpdb->last_error === '';
        if ($locked) {
            clean_post_cache($class_id);
        }

        return $locked;
    }
}

if (!function_exists('ll_tools_teacher_class_establish_deletion_barrier')) {
    /**
     * Wait for membership mutations that reached the class row before the
     * deletion lease was published. The class row is released before deletion
     * waits on any learner, preserving the privacy order of user then class.
     */
    function ll_tools_teacher_class_establish_deletion_barrier(int $class_id, array $lease): bool {
        if (
            $class_id <= 0
            || !function_exists('ll_tools_user_progress_begin_event_transaction')
            || !function_exists('ll_tools_user_progress_commit_event_transaction')
            || !function_exists('ll_tools_user_progress_rollback_event_transaction')
        ) {
            return false;
        }

        $transaction = ll_tools_user_progress_begin_event_transaction();
        if (!is_array($transaction)) {
            return false;
        }

        $committed = false;
        try {
            if (!ll_tools_teacher_class_lock_for_membership_mutation($class_id)) {
                return false;
            }
            if (!ll_tools_teacher_class_deletion_lease_is_owned($class_id, $lease)) {
                return false;
            }

            $committed = ll_tools_user_progress_commit_event_transaction($transaction);
            return $committed;
        } finally {
            if (!$committed) {
                ll_tools_user_progress_rollback_event_transaction($transaction, 0);
            }
        }
    }
}

if (!function_exists('ll_tools_teacher_class_read_membership_ids')) {
    /** Read a fresh membership side; a failed query is never an empty roster. */
    function ll_tools_teacher_class_read_membership_ids(string $meta_type, int $object_id): ?array {
        global $wpdb;

        if ($object_id <= 0 || !in_array($meta_type, ['post', 'user'], true)) {
            return null;
        }

        // WordPress can cache an empty metadata snapshot after a failed SELECT.
        // Reads under the membership locks must not reuse that snapshot.
        wp_cache_delete($object_id, $meta_type . '_meta');
        $wpdb->last_error = '';
        $raw = $meta_type === 'post'
            ? get_post_meta($object_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, true)
            : get_user_meta($object_id, LL_TOOLS_STUDENT_CLASS_IDS_META, true);
        if ((string) $wpdb->last_error !== '') {
            wp_cache_delete($object_id, $meta_type . '_meta');
            return null;
        }

        return ll_tools_teacher_class_normalize_ids($raw);
    }
}

if (!function_exists('ll_tools_teacher_class_mutate_student_membership')) {
    /**
     * Atomically update both sides of one learner/class membership.
     *
     * The per-user session lock makes the operation mutually exclusive with
     * privacy erasure. The user row is locked before the class row, matching
     * privacy's ordering. A fresh class-meta read after the row lock prevents a
     * concurrent update for another learner from restoring a stale roster.
     */
    function ll_tools_teacher_class_mutate_student_membership(
        int $class_id,
        int $user_id,
        bool $add,
        array $deletion_lease = []
    ): bool {
        if ($class_id <= 0 || $user_id <= 0) {
            return false;
        }

        $context = ll_tools_teacher_class_begin_student_membership_mutation($user_id);
        if (is_wp_error($context)) {
            return false;
        }

        try {
            if (!ll_tools_teacher_class_lock_for_membership_mutation($class_id)) {
                return false;
            }
            if (!ll_tools_teacher_class_deletion_lease_allows_mutation($class_id, $deletion_lease)) {
                return false;
            }
            if (!ll_tools_teacher_class_exists($class_id) || !get_userdata($user_id)) {
                return false;
            }

            $student_ids = ll_tools_teacher_class_read_membership_ids('post', $class_id);
            if ($student_ids === null) {
                return false;
            }
            $class_ids = ll_tools_teacher_class_read_membership_ids('user', $user_id);
            if ($class_ids === null) {
                return false;
            }
            if ($add) {
                $target_student_ids = ll_tools_teacher_class_normalize_ids(array_merge($student_ids, [$user_id]));
                $target_class_ids = ll_tools_teacher_class_normalize_ids(array_merge($class_ids, [$class_id]));
            } else {
                $target_student_ids = array_values(array_filter(
                    $student_ids,
                    static function (int $student_id) use ($user_id): bool {
                        return $student_id !== $user_id;
                    }
                ));
                $target_class_ids = array_values(array_filter(
                    $class_ids,
                    static function (int $student_class_id) use ($class_id): bool {
                        return $student_class_id !== $class_id;
                    }
                ));
            }

            if ($target_student_ids !== $student_ids) {
                update_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, $target_student_ids);
            }
            if ($target_class_ids !== $class_ids) {
                if ($target_class_ids === []) {
                    delete_user_meta($user_id, LL_TOOLS_STUDENT_CLASS_IDS_META);
                } else {
                    update_user_meta($user_id, LL_TOOLS_STUDENT_CLASS_IDS_META, $target_class_ids);
                }
            }

            clean_post_cache($class_id);
            if (function_exists('ll_tools_user_progress_clear_user_cache')) {
                ll_tools_user_progress_clear_user_cache($user_id);
            } else {
                wp_cache_delete($user_id, 'user_meta');
                clean_user_cache($user_id);
            }
            $stored_student_ids = ll_tools_teacher_class_read_membership_ids('post', $class_id);
            if ($stored_student_ids === null) {
                return false;
            }
            $stored_class_ids = ll_tools_teacher_class_read_membership_ids('user', $user_id);
            if ($stored_student_ids !== $target_student_ids || $stored_class_ids !== $target_class_ids) {
                return false;
            }

            return ll_tools_teacher_class_finish_student_membership_mutation(
                $context,
                true,
                [$class_id]
            );
        } finally {
            if ($context !== []) {
                ll_tools_teacher_class_finish_student_membership_mutation($context, false, [$class_id]);
            }
        }
    }
}

if (!function_exists('ll_tools_teacher_class_add_student')) {
    function ll_tools_teacher_class_add_student(int $class_id, int $user_id): bool {
        return ll_tools_teacher_class_mutate_student_membership($class_id, $user_id, true);
    }
}

if (!function_exists('ll_tools_teacher_class_user_can_be_teacher')) {
    function ll_tools_teacher_class_user_can_be_teacher($user): bool {
        if (!($user instanceof WP_User)) {
            return false;
        }

        return (bool) apply_filters('ll_tools_teacher_class_user_can_be_teacher', true, $user);
    }
}

if (!function_exists('ll_tools_teacher_class_create')) {
    function ll_tools_teacher_class_create(int $teacher_user_id, string $class_name, int $wordset_id = 0) {
        $teacher_user_id = max(0, $teacher_user_id);
        $class_name = sanitize_text_field($class_name);

        if ($teacher_user_id <= 0) {
            return new WP_Error('missing_teacher', __('A teacher account is required to create a class.', 'll-tools-text-domain'));
        }

        if ($class_name === '') {
            return new WP_Error('empty_name', __('Please enter a class name.', 'll-tools-text-domain'));
        }

        $resolved_wordset_id = ll_tools_teacher_class_require_wordset_id($wordset_id);
        if (is_wp_error($resolved_wordset_id)) {
            return $resolved_wordset_id;
        }

        $teacher_user = get_userdata($teacher_user_id);
        if (!($teacher_user instanceof WP_User) || !ll_tools_teacher_class_user_can_be_teacher($teacher_user)) {
            return new WP_Error('invalid_teacher', __('Select a valid teacher account.', 'll-tools-text-domain'));
        }

        if (function_exists('ll_tools_assign_teacher_role')) {
            $teacher_user = ll_tools_assign_teacher_role($teacher_user_id);
            if (is_wp_error($teacher_user)) {
                return $teacher_user;
            }
        }

        $class_id = wp_insert_post([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => $class_name,
            'post_author' => $teacher_user_id,
        ], true, false);

        if (is_wp_error($class_id)) {
            return $class_id;
        }

        update_post_meta((int) $class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, []);
        update_post_meta((int) $class_id, LL_TOOLS_TEACHER_CLASS_WORDSET_ID_META, (int) $resolved_wordset_id);
        return (int) $class_id;
    }
}

if (!function_exists('ll_tools_teacher_class_assign_teacher')) {
    function ll_tools_teacher_class_assign_teacher(int $class_id, int $teacher_user_id) {
        if (!ll_tools_teacher_class_exists($class_id)) {
            return new WP_Error('missing_class', __('This class no longer exists.', 'll-tools-text-domain'));
        }

        $teacher_user = get_userdata($teacher_user_id);
        if (!($teacher_user instanceof WP_User) || !ll_tools_teacher_class_user_can_be_teacher($teacher_user)) {
            return new WP_Error('invalid_teacher', __('Select a valid teacher account.', 'll-tools-text-domain'));
        }

        $previous_teacher_id = ll_tools_teacher_class_get_owner_id($class_id);
        $had_teacher_role = function_exists('ll_tools_user_has_teacher_role')
            ? ll_tools_user_has_teacher_role($teacher_user)
            : false;

        if (function_exists('ll_tools_assign_teacher_role')) {
            $teacher_user = ll_tools_assign_teacher_role($teacher_user_id);
            if (is_wp_error($teacher_user)) {
                return $teacher_user;
            }
        }

        $ownership_changed = ($previous_teacher_id !== $teacher_user_id);
        if ($ownership_changed) {
            $update_result = wp_update_post([
                'ID' => $class_id,
                'post_author' => $teacher_user_id,
            ], true, false);

            if (is_wp_error($update_result)) {
                return $update_result;
            }

            clean_post_cache($class_id);
        }

        return [
            'class_id' => $class_id,
            'class_name' => ll_tools_teacher_class_get_name($class_id),
            'user_id' => $teacher_user_id,
            'user' => $teacher_user,
            'previous_teacher_id' => $previous_teacher_id,
            'ownership_changed' => $ownership_changed,
            'teacher_role_added' => !$had_teacher_role,
        ];
    }
}

if (!function_exists('ll_tools_teacher_classes_for_user')) {
    function ll_tools_teacher_classes_for_user(int $user_id = 0, int $wordset_id = 0, array $args = []): array {
        $uid = (int) ($user_id ?: get_current_user_id());
        if ($uid <= 0) {
            return [];
        }

        $number = isset($args['number']) ? max(0, min(101, (int) $args['number'])) : 0;
        $offset = isset($args['offset']) ? max(0, (int) $args['offset']) : 0;
        $search = isset($args['search']) ? sanitize_text_field((string) $args['search']) : '';

        $query_args = [
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'orderby' => [
                'title' => 'ASC',
                'ID' => 'ASC',
            ],
            'posts_per_page' => ($number > 0) ? $number : -1,
            'no_found_rows' => true,
            'suppress_filters' => false,
        ];

        if ($offset > 0) {
            $query_args['offset'] = $offset;
        }
        if ($search !== '') {
            $query_args['s'] = $search;
        }

        if (!user_can($uid, 'manage_options')) {
            $query_args['author'] = $uid;
        }

        if ($wordset_id > 0) {
            $wordset_meta_query = [
                'key' => LL_TOOLS_TEACHER_CLASS_WORDSET_ID_META,
                'value' => $wordset_id,
                'compare' => '=',
                'type' => 'NUMERIC',
            ];

            if (ll_tools_teacher_class_get_single_wordset_id() === $wordset_id) {
                $wordset_meta_query = [
                    'relation' => 'OR',
                    $wordset_meta_query,
                    [
                        'key' => LL_TOOLS_TEACHER_CLASS_WORDSET_ID_META,
                        'compare' => 'NOT EXISTS',
                    ],
                ];
            }

            $query_args['meta_query'] = [$wordset_meta_query];
        }

        $posts = get_posts($query_args);
        if (!is_array($posts)) {
            return [];
        }

        return array_values(array_filter($posts, static function ($post) use ($wordset_id): bool {
            if (!($post instanceof WP_Post)) {
                return false;
            }

            return ($wordset_id <= 0)
                ? true
                : ll_tools_teacher_class_matches_wordset((int) $post->ID, $wordset_id);
        }));
    }
}

if (!function_exists('ll_tools_teacher_class_get_assignable_teachers')) {
    function ll_tools_teacher_class_get_assignable_teachers(array $args = []): array {
        $query_args = [
            'orderby' => [
                'display_name' => 'ASC',
                'ID' => 'ASC',
            ],
            'fields' => 'all_with_meta',
        ];

        $number = isset($args['number']) ? max(0, min(101, (int) $args['number'])) : 0;
        if ($number > 0) {
            $query_args['number'] = $number;
            $query_args['offset'] = isset($args['offset']) ? max(0, (int) $args['offset']) : 0;
        }

        $search = isset($args['search']) ? sanitize_text_field((string) $args['search']) : '';
        if ($search !== '') {
            $query_args['search'] = '*' . $search . '*';
            $query_args['search_columns'] = ['user_login', 'user_email', 'display_name'];
        }

        $users = get_users($query_args);

        if (!is_array($users)) {
            return [];
        }

        return array_values(array_filter($users, static function ($user): bool {
            return ($user instanceof WP_User) && ll_tools_teacher_class_user_can_be_teacher($user);
        }));
    }
}

if (!function_exists('ll_tools_teacher_class_user_can_be_student')) {
    function ll_tools_teacher_class_user_can_be_student($user): bool {
        if (!($user instanceof WP_User)) {
            return false;
        }

        if (in_array('ll_tools_learner', (array) $user->roles, true)) {
            return true;
        }

        return (bool) apply_filters('ll_tools_teacher_class_user_can_be_student', false, $user);
    }
}

if (!function_exists('ll_tools_teacher_class_get_invitable_learner_by_email')) {
    function ll_tools_teacher_class_get_invitable_learner_by_email(string $email): ?WP_User {
        $email = sanitize_email($email);
        if (!is_email($email)) {
            return null;
        }

        $user = get_user_by('email', $email);
        if (!($user instanceof WP_User) || !ll_tools_teacher_class_user_can_be_student($user)) {
            return null;
        }

        return $user;
    }
}

if (!function_exists('ll_tools_teacher_class_assign_student')) {
    function ll_tools_teacher_class_assign_student(int $class_id, int $user_id) {
        if (!ll_tools_teacher_class_exists($class_id)) {
            return new WP_Error('missing_class', __('This class no longer exists.', 'll-tools-text-domain'));
        }

        $user = get_userdata($user_id);
        if (!($user instanceof WP_User)) {
            return new WP_Error('missing_user', __('Select a valid learner account.', 'll-tools-text-domain'));
        }

        if (!ll_tools_teacher_class_user_can_be_student($user)) {
            return new WP_Error('invalid_student', __('Only learner accounts can be added to a class manually.', 'll-tools-text-domain'));
        }

        $already_member = ll_tools_teacher_class_user_is_student($class_id, $user_id);
        if (!$already_member && !ll_tools_teacher_class_add_student($class_id, $user_id)) {
            return new WP_Error('join_failed', __('The learner could not be added to the class.', 'll-tools-text-domain'));
        }

        return [
            'class_id' => $class_id,
            'class_name' => ll_tools_teacher_class_get_name($class_id),
            'user_id' => $user_id,
            'user' => $user,
            'already_member' => $already_member,
        ];
    }
}

if (!function_exists('ll_tools_teacher_class_remove_student')) {
    function ll_tools_teacher_class_remove_student(int $class_id, int $user_id) {
        if (!ll_tools_teacher_class_exists($class_id)) {
            return new WP_Error('missing_class', __('This class no longer exists.', 'll-tools-text-domain'));
        }

        $user = get_userdata($user_id);
        if (!($user instanceof WP_User)) {
            return new WP_Error('missing_user', __('Select a valid learner account.', 'll-tools-text-domain'));
        }

        $already_removed = !ll_tools_teacher_class_user_is_student($class_id, $user_id);
        if (!ll_tools_teacher_class_mutate_student_membership($class_id, $user_id, false)) {
            return new WP_Error('remove_failed', __('The class membership could not be updated.', 'll-tools-text-domain'));
        }

        return [
            'class_id' => $class_id,
            'class_name' => ll_tools_teacher_class_get_name($class_id),
            'user_id' => $user_id,
            'user' => $user,
            'already_removed' => $already_removed,
        ];
    }
}

if (!function_exists('ll_tools_teacher_class_membership_ids_for_privacy')) {
    /**
     * Read every class post-meta row that still contains this learner ID.
     *
     * A locking read lets the privacy transaction verify the reverse side of
     * the relationship without hydrating an unbounded post collection.
     *
     * @return array<int,int>|WP_Error
     */
    function ll_tools_teacher_class_membership_ids_for_privacy(int $user_id) {
        global $wpdb;

        if ($user_id <= 0) {
            return new WP_Error('teacher_class_privacy_invalid_user');
        }

        $scan_limit = max(1, min(10000, (int) apply_filters(
            'll_tools_teacher_class_privacy_roster_scan_limit',
            5000,
            $user_id
        )));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID, pm.meta_value
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
             WHERE p.post_type = %s
               AND pm.meta_key = %s
               AND pm.meta_value LIKE %s
             ORDER BY p.ID ASC, pm.meta_id ASC
             LIMIT %d
             FOR UPDATE",
            LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META,
            '%' . $wpdb->esc_like('i:' . $user_id . ';') . '%',
            $scan_limit + 1
        ), ARRAY_A);
        if (!is_array($rows) || (string) $wpdb->last_error !== '') {
            return new WP_Error(
                'teacher_class_privacy_read_failed',
                __('LL Tools personal data could not be erased safely.', 'll-tools-text-domain')
            );
        }
        if (count($rows) > $scan_limit) {
            return new WP_Error(
                'teacher_class_privacy_scope_too_large',
                __('LL Tools personal data could not be erased safely.', 'll-tools-text-domain')
            );
        }

        // The serialized integer token can occur as either an array key or a
        // roster value. Treat SQL LIKE only as a bounded candidate filter and
        // certify membership from the decoded values before returning a class.
        $class_ids = [];
        foreach ($rows as $row) {
            $student_ids = ll_tools_teacher_class_normalize_ids(
                maybe_unserialize((string) ($row['meta_value'] ?? ''))
            );
            if (in_array($user_id, $student_ids, true)) {
                $class_id = (int) ($row['ID'] ?? 0);
                if ($class_id > 0) {
                    $class_ids[$class_id] = $class_id;
                }
            }
        }

        return array_values($class_ids);
    }
}

if (!function_exists('ll_tools_teacher_class_unlink_student_verified')) {
    /**
     * Remove and verify both sides of a learner's class memberships.
     *
     * @return array{removed:int,class_ids:array<int,int>}|WP_Error
     */
    function ll_tools_teacher_class_unlink_student_verified(int $user_id) {
        if ($user_id <= 0) {
            return new WP_Error('teacher_class_privacy_invalid_user');
        }

        $class_ids = ll_tools_teacher_class_get_ids_for_student($user_id);
        $matching_class_ids = ll_tools_teacher_class_membership_ids_for_privacy($user_id);
        if (is_wp_error($matching_class_ids)) {
            return $matching_class_ids;
        }
        $class_ids = ll_tools_teacher_class_normalize_ids(array_merge($class_ids, $matching_class_ids));
        $removed = 0;

        foreach ($class_ids as $class_id) {
            $class_id = (int) $class_id;
            clean_post_cache($class_id);
            $student_ids = ll_tools_teacher_class_normalize_ids(
                get_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, true)
            );
            if (!in_array($user_id, $student_ids, true)) {
                continue;
            }

            $remaining_ids = array_values(array_filter(
                $student_ids,
                static function (int $student_id) use ($user_id): bool {
                    return $student_id !== $user_id;
                }
            ));
            update_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, $remaining_ids);
            clean_post_cache($class_id);
            $stored_ids = ll_tools_teacher_class_normalize_ids(
                get_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, true)
            );
            if (in_array($user_id, $stored_ids, true)) {
                return new WP_Error(
                    'teacher_class_privacy_write_failed',
                    __('LL Tools personal data could not be erased safely.', 'll-tools-text-domain'),
                    ['class_ids' => $class_ids]
                );
            }
            $removed++;
        }

        $student_meta_existed = metadata_exists('user', $user_id, LL_TOOLS_STUDENT_CLASS_IDS_META);
        if ($student_meta_existed) {
            delete_user_meta($user_id, LL_TOOLS_STUDENT_CLASS_IDS_META);
            wp_cache_delete($user_id, 'user_meta');
        }
        if (metadata_exists('user', $user_id, LL_TOOLS_STUDENT_CLASS_IDS_META)) {
            return new WP_Error(
                'teacher_class_privacy_user_meta_retained',
                __('LL Tools personal data could not be erased safely.', 'll-tools-text-domain'),
                ['class_ids' => $class_ids]
            );
        }

        $remaining_class_ids = ll_tools_teacher_class_membership_ids_for_privacy($user_id);
        if (is_wp_error($remaining_class_ids)) {
            $remaining_class_ids->add_data(['class_ids' => $class_ids]);
            return $remaining_class_ids;
        }
        if ($remaining_class_ids !== []) {
            return new WP_Error(
                'teacher_class_privacy_membership_retained',
                __('LL Tools personal data could not be erased safely.', 'll-tools-text-domain'),
                ['class_ids' => array_values(array_unique(array_merge($class_ids, $remaining_class_ids)))]
            );
        }

        return [
            'removed' => $removed + ($student_meta_existed ? 1 : 0),
            'class_ids' => $class_ids,
        ];
    }
}

if (!function_exists('ll_tools_teacher_class_unlink_student')) {
    function ll_tools_teacher_class_unlink_student(int $user_id): bool {
        $context = ll_tools_teacher_class_begin_student_membership_mutation($user_id, true);
        if (is_wp_error($context)) {
            return false;
        }

        $class_ids = [];
        try {
            $result = ll_tools_teacher_class_unlink_student_verified($user_id);
            if (is_wp_error($result)) {
                $error_data = $result->get_error_data();
                if (is_array($error_data)) {
                    $class_ids = (array) ($error_data['class_ids'] ?? []);
                }
                return false;
            }
            $class_ids = (array) ($result['class_ids'] ?? []);
            $removed = (int) ($result['removed'] ?? 0);
            if (!ll_tools_teacher_class_finish_student_membership_mutation($context, true, $class_ids)) {
                return false;
            }

            return $removed > 0;
        } finally {
            if ($context !== []) {
                ll_tools_teacher_class_finish_student_membership_mutation($context, false, $class_ids);
            }
        }
    }
}

if (!function_exists('ll_tools_teacher_class_cleanup_deleted_user')) {
    function ll_tools_teacher_class_cleanup_deleted_user(int $user_id): void {
        ll_tools_teacher_class_unlink_student($user_id);
    }
}

if (!function_exists('ll_tools_teacher_class_cleanup_removed_user')) {
    /** Unlink site-local class membership before WordPress removes site caps. */
    function ll_tools_teacher_class_cleanup_removed_user(int $user_id, int $blog_id): void {
        if (
            $user_id <= 0
            || $blog_id <= 0
            || !is_multisite()
            || get_current_blog_id() !== $blog_id
        ) {
            return;
        }

        ll_tools_teacher_class_unlink_student($user_id);
    }
}
add_action('delete_user', 'll_tools_teacher_class_cleanup_deleted_user', 10, 1);
add_action('wpmu_delete_user', 'll_tools_teacher_class_cleanup_deleted_user', 10, 1);
add_action('remove_user_from_blog', 'll_tools_teacher_class_cleanup_removed_user', 10, 2);

if (!function_exists('ll_tools_teacher_class_delete')) {
    function ll_tools_teacher_class_delete(int $class_id) {
        if (!ll_tools_teacher_class_exists($class_id)) {
            return new WP_Error('missing_class', __('This class no longer exists.', 'll-tools-text-domain'));
        }

        $lease = ll_tools_teacher_class_acquire_deletion_lease($class_id);
        if (empty($lease['acquired'])) {
            $error_code = ($lease['error'] ?? '') === 'busy'
                ? 'delete_in_progress'
                : 'delete_lock_failed';
            return new WP_Error($error_code, __('The class could not be deleted.', 'll-tools-text-domain'));
        }

        try {
            // The lease is visible before this barrier. A mutation already past
            // its lease check must commit before the barrier takes the row; a
            // later mutation observes the lease after taking that same row.
            if (!ll_tools_teacher_class_establish_deletion_barrier($class_id, $lease)) {
                return new WP_Error('delete_lock_failed', __('The class could not be deleted.', 'll-tools-text-domain'));
            }

            clean_post_cache($class_id);
            $class_name = ll_tools_teacher_class_get_name($class_id);
            $student_ids = ll_tools_teacher_class_normalize_ids(
                get_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, true)
            );

            foreach ($student_ids as $student_id) {
                $student_id = (int) $student_id;
                if ($student_id <= 0 || !get_userdata($student_id)) {
                    continue;
                }
                if (!ll_tools_teacher_class_refresh_deletion_lease($class_id, $lease)) {
                    return new WP_Error('delete_lock_failed', __('The class could not be deleted.', 'll-tools-text-domain'));
                }
                if (!ll_tools_teacher_class_mutate_student_membership(
                    $class_id,
                    $student_id,
                    false,
                    $lease
                )) {
                    return new WP_Error(
                        'delete_membership_failed',
                        __('The class membership could not be updated.', 'll-tools-text-domain')
                    );
                }
            }

            if (!ll_tools_teacher_class_refresh_deletion_lease($class_id, $lease)) {
                return new WP_Error('delete_lock_failed', __('The class could not be deleted.', 'll-tools-text-domain'));
            }

            $transaction = ll_tools_user_progress_begin_event_transaction();
            if (!is_array($transaction)) {
                return new WP_Error('delete_lock_failed', __('The class could not be deleted.', 'll-tools-text-domain'));
            }

            $committed = false;
            try {
                if (!ll_tools_teacher_class_lock_for_membership_mutation($class_id)) {
                    return new WP_Error('delete_lock_failed', __('The class could not be deleted.', 'll-tools-text-domain'));
                }
                if (!ll_tools_teacher_class_deletion_lease_is_owned($class_id, $lease)) {
                    return new WP_Error('delete_lock_failed', __('The class could not be deleted.', 'll-tools-text-domain'));
                }

                // Re-read under the final class-row lock. This catches any
                // mutation that began while an expired lease was being taken
                // over instead of deleting a class with a live reverse link.
                clean_post_cache($class_id);
                $remaining_student_ids = ll_tools_teacher_class_normalize_ids(
                    get_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, true)
                );
                foreach ($remaining_student_ids as $remaining_student_id) {
                    if (get_userdata((int) $remaining_student_id)) {
                        return new WP_Error(
                            'delete_membership_failed',
                            __('The class membership could not be updated.', 'll-tools-text-domain')
                        );
                    }
                }

                delete_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META);
                delete_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_WORDSET_ID_META);
                $deleted = wp_delete_post($class_id, true);
                if (!($deleted instanceof WP_Post)) {
                    return new WP_Error('delete_failed', __('The class could not be deleted.', 'll-tools-text-domain'));
                }

                $committed = ll_tools_user_progress_commit_event_transaction($transaction);
                if (!$committed) {
                    return new WP_Error('delete_failed', __('The class could not be deleted.', 'll-tools-text-domain'));
                }
            } finally {
                if (!$committed) {
                    ll_tools_user_progress_rollback_event_transaction($transaction, 0);
                    clean_post_cache($class_id);
                }
            }

            return [
                'class_id' => $class_id,
                'class_name' => $class_name,
                'student_count' => count($student_ids),
            ];
        } finally {
            ll_tools_teacher_class_release_deletion_lease($lease);
        }
    }
}

if (!function_exists('ll_tools_teacher_class_get_assignable_students')) {
    function ll_tools_teacher_class_get_assignable_students(int $class_id = 0, array $args = []): array {
        $query_args = [
            'orderby' => [
                'display_name' => 'ASC',
                'ID' => 'ASC',
            ],
            'fields' => 'all_with_meta',
        ];

        if (!has_filter('ll_tools_teacher_class_user_can_be_student')) {
            $query_args['role__in'] = ['ll_tools_learner'];
        }

        $number = isset($args['number']) ? max(0, min(101, (int) $args['number'])) : 0;
        if ($number > 0) {
            $query_args['number'] = $number;
            $query_args['offset'] = isset($args['offset']) ? max(0, (int) $args['offset']) : 0;
        }

        $search = isset($args['search']) ? sanitize_text_field((string) $args['search']) : '';
        if ($search !== '') {
            $query_args['search'] = '*' . $search . '*';
            $query_args['search_columns'] = ['user_login', 'user_email', 'display_name'];
        }

        if ($class_id > 0) {
            $assigned_student_ids = ll_tools_teacher_class_get_student_ids($class_id);
            if (!empty($assigned_student_ids)) {
                $query_args['exclude'] = $assigned_student_ids;
            }
        }

        $users = get_users($query_args);
        if (!is_array($users)) {
            return [];
        }

        return array_values(array_filter($users, static function ($user): bool {
            return ($user instanceof WP_User) && ll_tools_teacher_class_user_can_be_student($user);
        }));
    }
}

if (!function_exists('ll_tools_teacher_class_user_label')) {
    function ll_tools_teacher_class_user_label(WP_User $user): string {
        $label = trim((string) $user->display_name);
        if ($label === '') {
            $label = trim((string) $user->user_login);
        }
        if ($label === '') {
            $label = trim((string) $user->user_email);
        }

        return $label;
    }
}

if (!function_exists('ll_tools_teacher_class_user_option_label')) {
    function ll_tools_teacher_class_user_option_label(WP_User $user): string {
        $label = ll_tools_teacher_class_user_label($user);
        if ($user->user_email !== '') {
            $label .= ' (' . (string) $user->user_email . ')';
        }

        return $label;
    }
}

if (!function_exists('ll_tools_teacher_class_practice_result_display_data')) {
    function ll_tools_teacher_class_practice_result_display_data(array $student_row): array {
        $query_failed = !empty($student_row['practice_query_failed']);
        $display = [
            'score_label' => '',
            'date_label' => '',
            'datetime' => '',
            'sort_value' => '',
            'attempts_30d' => max(0, (int) ($student_row['practice_attempts_30d'] ?? 0)),
            'attempts_sort_value' => '',
            'attempts_30d_label' => '',
            'query_failed' => $query_failed,
            'unavailable_label' => '',
        ];
        if ($query_failed) {
            $display['attempts_30d_label'] = __('Unavailable', 'll-tools-text-domain');
            $display['unavailable_label'] = __('Practice data is temporarily unavailable.', 'll-tools-text-domain');
            return $display;
        }

        $display['attempts_sort_value'] = (string) $display['attempts_30d'];
        $display['attempts_30d_label'] = !empty($student_row['practice_attempts_30d_truncated'])
            ? sprintf(
                /* translators: %d: minimum number of practice attempts */
                _x('%d+', 'minimum practice attempt count', 'll-tools-text-domain'),
                $display['attempts_30d']
            )
            : number_format_i18n($display['attempts_30d']);

        $latest_result = isset($student_row['latest_practice_result']) && is_array($student_row['latest_practice_result'])
            ? $student_row['latest_practice_result']
            : null;
        if (!is_array($latest_result)) {
            return $display;
        }

        $score_given = max(0, (int) ($latest_result['score_given'] ?? 0));
        $score_maximum = max(0, (int) ($latest_result['score_maximum'] ?? 0));
        if ($score_maximum <= 0 || $score_given > $score_maximum) {
            return $display;
        }

        $percentage = max(0, min(100, (float) ($latest_result['percentage'] ?? 0)));
        $percentage_decimals = abs($percentage - round($percentage)) < 0.05 ? 0 : 1;
        $percentage_label = number_format_i18n($percentage, $percentage_decimals);
        $display['sort_value'] = (string) $percentage;
        $display['score_label'] = sprintf(
            /* translators: 1: correct words, 2: total words, 3: percentage */
            _x('%1$d / %2$d (%3$s%%)', 'practice result score', 'll-tools-text-domain'),
            $score_given,
            $score_maximum,
            $percentage_label
        );

        $created_at = isset($latest_result['created_at']) ? (string) $latest_result['created_at'] : '';
        $created_timestamp = $created_at !== '' ? strtotime($created_at . ' UTC') : false;
        if ($created_timestamp !== false) {
            $display['datetime'] = gmdate('c', $created_timestamp);
            $display['date_label'] = sprintf(
                /* translators: %s: UTC date and time */
                __('Recorded %s UTC', 'll-tools-text-domain'),
                gmdate('Y-m-d H:i', $created_timestamp)
            );
        }

        return $display;
    }
}

if (!function_exists('ll_tools_teacher_class_render_frontend_practice_help')) {
    function ll_tools_teacher_class_render_frontend_practice_help(): void {
        ?>
        <p class="ll-teacher-classes__practice-help">
            <?php echo esc_html__('Latest practice shows the number of distinct words answered correctly on the first try. These formative results support learning and are not verified exam grades.', 'll-tools-text-domain'); ?>
        </p>
        <?php
    }
}

if (!function_exists('ll_tools_teacher_class_render_frontend_practice_headers')) {
    function ll_tools_teacher_class_render_frontend_practice_headers(): void {
        ?>
        <th class="ll-teacher-classes__table-head ll-teacher-classes__table-head--sortable" scope="col" aria-sort="none">
            <button type="button" class="ll-teacher-classes__sort-button" data-ll-teacher-classes-sort="latest_practice" data-sort-type="number" data-sort-default="desc">
                <span><?php echo esc_html__('Latest practice', 'll-tools-text-domain'); ?></span>
                <span class="ll-teacher-classes__sort-indicator" aria-hidden="true"></span>
            </button>
        </th>
        <th class="ll-teacher-classes__table-head ll-teacher-classes__table-head--sortable" scope="col" aria-sort="none">
            <button type="button" class="ll-teacher-classes__sort-button" data-ll-teacher-classes-sort="practice_attempts_30d" data-sort-type="number" data-sort-default="desc">
                <span><?php echo esc_html__('30d attempts', 'll-tools-text-domain'); ?></span>
                <span class="ll-teacher-classes__sort-indicator" aria-hidden="true"></span>
            </button>
        </th>
        <?php
    }
}

if (!function_exists('ll_tools_teacher_class_render_frontend_practice_cells')) {
    function ll_tools_teacher_class_render_frontend_practice_cells(array $student_row): void {
        $display = ll_tools_teacher_class_practice_result_display_data($student_row);
        ?>
        <td data-sort-value="<?php echo esc_attr((string) ($display['sort_value'] ?? '')); ?>">
            <?php if (!empty($display['query_failed'])) : ?>
                <span class="ll-teacher-classes__practice-empty" aria-label="<?php echo esc_attr((string) ($display['unavailable_label'] ?? '')); ?>"><?php echo esc_html((string) ($display['attempts_30d_label'] ?? '')); ?></span>
            <?php elseif (!empty($display['score_label'])) : ?>
                <span class="ll-teacher-classes__practice-result">
                    <strong class="ll-teacher-classes__practice-score"><?php echo esc_html((string) $display['score_label']); ?></strong>
                    <?php if (!empty($display['date_label'])) : ?>
                        <time class="ll-teacher-classes__practice-date" datetime="<?php echo esc_attr((string) ($display['datetime'] ?? '')); ?>"><?php echo esc_html((string) $display['date_label']); ?></time>
                    <?php endif; ?>
                </span>
            <?php else : ?>
                <span class="ll-teacher-classes__practice-empty" aria-label="<?php echo esc_attr__('No practice result', 'll-tools-text-domain'); ?>">&mdash;</span>
            <?php endif; ?>
        </td>
        <td data-sort-value="<?php echo esc_attr((string) ($display['attempts_sort_value'] ?? '')); ?>">
            <?php if (!empty($display['query_failed'])) : ?>
                <span class="ll-teacher-classes__practice-empty" aria-label="<?php echo esc_attr((string) ($display['unavailable_label'] ?? '')); ?>"><?php echo esc_html((string) ($display['attempts_30d_label'] ?? '')); ?></span>
            <?php else : ?>
                <?php echo esc_html((string) ($display['attempts_30d_label'] ?? '0')); ?>
            <?php endif; ?>
        </td>
        <?php
    }
}

if (!function_exists('ll_tools_teacher_class_progress_stat_display_data')) {
    function ll_tools_teacher_class_progress_stat_display_data(array $student_row, string $metric): array {
        $stats = isset($student_row['stats']) && is_array($student_row['stats'])
            ? $student_row['stats']
            : [];

        if (function_exists('ll_tools_user_progress_report_stat_display_data')) {
            return ll_tools_user_progress_report_stat_display_data($stats, $metric);
        }

        $query_failed = !empty($student_row['stats_query_failed']) || !empty($stats['query_failed']);
        if ($query_failed) {
            return [
                'label' => __('Unavailable', 'll-tools-text-domain'),
                'sort_value' => '',
                'query_failed' => true,
            ];
        }

        $value = $metric === 'last_activity'
            ? (string) ($student_row['last_activity'] ?? '')
            : (string) max(0, (int) ($stats[$metric] ?? 0));

        return [
            'label' => $value,
            'sort_value' => $value,
            'query_failed' => false,
        ];
    }
}

if (!function_exists('ll_tools_teacher_class_render_frontend_progress_cells')) {
    function ll_tools_teacher_class_render_frontend_progress_cells(array $student_row): void {
        foreach (['rounds_30d', 'studied_words', 'mastered_words', 'hard_words', 'last_activity'] as $metric) {
            $display = ll_tools_teacher_class_progress_stat_display_data($student_row, $metric);
            ?>
            <td data-sort-value="<?php echo esc_attr((string) ($display['sort_value'] ?? '')); ?>">
                <?php if (!empty($display['query_failed'])) : ?>
                    <span aria-label="<?php echo esc_attr__('Unavailable', 'll-tools-text-domain'); ?>"><?php echo esc_html((string) ($display['label'] ?? '')); ?></span>
                <?php else : ?>
                    <?php echo esc_html((string) ($display['label'] ?? '')); ?>
                <?php endif; ?>
            </td>
            <?php
        }
    }
}

if (!function_exists('ll_tools_teacher_class_student_progress_rows')) {
    function ll_tools_teacher_class_student_progress_rows(array $student_ids, int $wordset_id = 0, array $args = []): array {
        $student_ids = array_values(array_filter(array_map('intval', $student_ids), static function (int $user_id): bool {
            return $user_id > 0;
        }));
        if (empty($student_ids)) {
            return [];
        }

        $query_args = [
            'include' => $student_ids,
            'orderby' => [
                'display_name' => 'ASC',
                'ID' => 'ASC',
            ],
            'count_total' => false,
        ];
        $number = isset($args['number']) ? max(0, min(101, (int) $args['number'])) : 0;
        if ($number > 0) {
            $query_args['number'] = $number;
            $query_args['offset'] = isset($args['offset']) ? max(0, (int) $args['offset']) : 0;
        }

        $users = get_users($query_args);
        if (!is_array($users)) {
            return [];
        }

        $hydrated_student_ids = array_values(array_filter(array_map(static function ($user): int {
            return ($user instanceof WP_User) ? (int) $user->ID : 0;
        }, $users)));

        $resolved_wordset_id = ll_tools_teacher_class_resolve_wordset_id($wordset_id);
        $resolved_wordset_name = ($resolved_wordset_id > 0 && function_exists('ll_tools_user_progress_report_wordset_name'))
            ? ll_tools_user_progress_report_wordset_name($resolved_wordset_id)
            : '';

        $stats = function_exists('ll_tools_user_progress_report_stats_for_users')
            ? ll_tools_user_progress_report_stats_for_users($hydrated_student_ids, $resolved_wordset_id)
            : [];
        $practice_results = ($resolved_wordset_id > 0 && function_exists('ll_tools_user_progress_report_practice_results_for_users'))
            ? ll_tools_user_progress_report_practice_results_for_users($hydrated_student_ids, $resolved_wordset_id)
            : [];

        $rows = [];
        foreach ($users as $user) {
            if (!($user instanceof WP_User)) {
                continue;
            }

            $user_id = (int) $user->ID;
            $row_stats = isset($stats[$user_id]) && is_array($stats[$user_id]) ? $stats[$user_id] : [];
            $practice_summary = isset($practice_results[$user_id]) && is_array($practice_results[$user_id])
                ? $practice_results[$user_id]
                : [];
            $current_wordset_name = $resolved_wordset_name;
            if ($current_wordset_name === '' && function_exists('ll_tools_user_progress_report_user_wordset_id')) {
                $current_wordset_id = ll_tools_user_progress_report_user_wordset_id($user_id);
                $current_wordset_name = function_exists('ll_tools_user_progress_report_wordset_name')
                    ? ll_tools_user_progress_report_wordset_name($current_wordset_id)
                    : '';
            }

            $rows[] = [
                'user' => $user,
                'stats' => $row_stats,
                'stats_query_failed' => !empty($row_stats['query_failed']),
                'wordset_name' => $current_wordset_name,
                'latest_practice_result' => isset($practice_summary['latest_result']) && is_array($practice_summary['latest_result'])
                    ? $practice_summary['latest_result']
                    : null,
                'practice_attempts_30d' => max(0, (int) ($practice_summary['attempts_30d'] ?? 0)),
                'practice_attempts_30d_truncated' => !empty($practice_summary['attempts_30d_truncated']),
                'practice_query_failed' => !empty($practice_summary['query_failed']),
                'last_activity' => function_exists('ll_tools_user_progress_report_last_activity')
                    ? ll_tools_user_progress_report_last_activity($row_stats)
                    : '',
            ];
        }

        return $rows;
    }
}

if (!function_exists('ll_tools_teacher_class_progress_summary')) {
    function ll_tools_teacher_class_progress_summary(array $student_rows): array {
        $summary = [
            'students' => count($student_rows),
            'stats_available_students' => 0,
            'stats_unavailable_students' => 0,
            'query_failed' => false,
            'rounds_30d' => 0,
            'studied_words' => 0,
            'mastered_words' => 0,
            'hard_words' => 0,
        ];

        foreach ($student_rows as $row) {
            $row_stats = (array) ($row['stats'] ?? []);
            if (!empty($row['stats_query_failed']) || !empty($row_stats['query_failed'])) {
                $summary['stats_unavailable_students']++;
                $summary['query_failed'] = true;
                continue;
            }

            $summary['stats_available_students']++;
            $summary['rounds_30d'] += max(0, (int) ($row_stats['rounds_30d'] ?? 0));
            $summary['studied_words'] += max(0, (int) ($row_stats['studied_words'] ?? 0));
            $summary['mastered_words'] += max(0, (int) ($row_stats['mastered_words'] ?? 0));
            $summary['hard_words'] += max(0, (int) ($row_stats['hard_words'] ?? 0));
        }

        return $summary;
    }
}

if (!function_exists('ll_tools_get_teacher_classes_frontend_wordset_term')) {
    function ll_tools_get_teacher_classes_frontend_wordset_term(): ?WP_Term {
        if (function_exists('ll_tools_get_wordset_page_term')) {
            $current_wordset = ll_tools_get_wordset_page_term();
            if ($current_wordset instanceof WP_Term && !is_wp_error($current_wordset)) {
                return $current_wordset;
            }
        }

        if (function_exists('ll_tools_get_learner_redirect_wordset_term')) {
            $learner_wordset = ll_tools_get_learner_redirect_wordset_term();
            if ($learner_wordset instanceof WP_Term && !is_wp_error($learner_wordset)) {
                return $learner_wordset;
            }
        }

        $terms = get_terms([
            'taxonomy' => 'wordset',
            'hide_empty' => false,
            'number' => 1,
            'orderby' => 'term_id',
            'order' => 'ASC',
        ]);

        if (is_wp_error($terms) || empty($terms) || !($terms[0] instanceof WP_Term)) {
            return null;
        }

        return $terms[0];
    }
}

if (!function_exists('ll_tools_get_teacher_classes_frontend_url')) {
    function ll_tools_get_teacher_classes_frontend_url(array $args = [], $wordset = null): string {
        $wordset_term = null;
        if ($wordset !== null && function_exists('ll_tools_resolve_wordset_term')) {
            $resolved_wordset = ll_tools_resolve_wordset_term($wordset);
            if ($resolved_wordset instanceof WP_Term && !is_wp_error($resolved_wordset)) {
                $wordset_term = $resolved_wordset;
            }
        }

        if (!($wordset_term instanceof WP_Term)) {
            $wordset_term = ll_tools_get_teacher_classes_frontend_wordset_term();
        }

        if ($wordset_term instanceof WP_Term && function_exists('ll_tools_get_wordset_page_view_url')) {
            $url = ll_tools_get_wordset_page_view_url($wordset_term, 'classes');
        } else {
            $url = home_url('/');
        }

        if (!empty($args)) {
            $url = (string) add_query_arg($args, $url);
        }

        return (string) $url;
    }
}

if (!function_exists('ll_tools_teacher_class_base64url_encode')) {
    function ll_tools_teacher_class_base64url_encode(string $value): string {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}

if (!function_exists('ll_tools_teacher_class_base64url_decode')) {
    function ll_tools_teacher_class_base64url_decode(string $value): string {
        $padded = strtr($value, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder > 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($padded, true);
        return is_string($decoded) ? $decoded : '';
    }
}

if (!function_exists('ll_tools_teacher_class_invite_secret')) {
    function ll_tools_teacher_class_invite_secret(): string {
        return (string) wp_salt('auth');
    }
}

if (!function_exists('ll_tools_teacher_class_build_invite_token')) {
    function ll_tools_teacher_class_build_invite_token(int $class_id, array $args = []): string {
        if (!ll_tools_teacher_class_exists($class_id)) {
            return '';
        }

        $mode = isset($args['mode']) ? sanitize_key((string) $args['mode']) : 'signup';
        if (!in_array($mode, ['signup', 'existing'], true)) {
            $mode = 'signup';
        }

        $email = '';
        if (!empty($args['email'])) {
            $email = strtolower(trim(sanitize_email((string) $args['email'])));
        }

        if ($mode === 'existing' && !is_email($email)) {
            return '';
        }

        $expiry = isset($args['expires_at']) ? (int) $args['expires_at'] : 0;
        if ($expiry <= time()) {
            $expiry = time() + (int) apply_filters('ll_tools_teacher_class_invite_expiration_seconds', 30 * DAY_IN_SECONDS, $mode, $class_id);
        }

        $payload = [
            'cid' => $class_id,
            'mode' => $mode,
            'email' => $email,
            'exp' => $expiry,
        ];

        $encoded_payload = ll_tools_teacher_class_base64url_encode((string) wp_json_encode($payload));
        if ($encoded_payload === '') {
            return '';
        }

        $signature = hash_hmac('sha256', $encoded_payload, ll_tools_teacher_class_invite_secret());
        return $encoded_payload . '.' . $signature;
    }
}

if (!function_exists('ll_tools_teacher_class_parse_invite_token')) {
    function ll_tools_teacher_class_parse_invite_token(string $token) {
        $token = trim((string) $token);
        if ($token === '' || strpos($token, '.') === false) {
            return new WP_Error('invalid_invite', __('This class invitation link is invalid.', 'll-tools-text-domain'));
        }

        [$encoded_payload, $signature] = explode('.', $token, 2);
        $expected_signature = hash_hmac('sha256', $encoded_payload, ll_tools_teacher_class_invite_secret());
        if (!hash_equals($expected_signature, (string) $signature)) {
            return new WP_Error('invalid_invite', __('This class invitation link is invalid.', 'll-tools-text-domain'));
        }

        $decoded = ll_tools_teacher_class_base64url_decode($encoded_payload);
        if ($decoded === '') {
            return new WP_Error('invalid_invite', __('This class invitation link is invalid.', 'll-tools-text-domain'));
        }

        $payload = json_decode($decoded, true);
        if (!is_array($payload)) {
            return new WP_Error('invalid_invite', __('This class invitation link is invalid.', 'll-tools-text-domain'));
        }

        $class_id = max(0, (int) ($payload['cid'] ?? 0));
        $mode = sanitize_key((string) ($payload['mode'] ?? ''));
        $email = strtolower(trim(sanitize_email((string) ($payload['email'] ?? ''))));
        $expires_at = (int) ($payload['exp'] ?? 0);

        if ($class_id <= 0 || !ll_tools_teacher_class_exists($class_id)) {
            return new WP_Error('missing_class', __('This class no longer exists.', 'll-tools-text-domain'));
        }
        if (!in_array($mode, ['signup', 'existing'], true)) {
            return new WP_Error('invalid_invite', __('This class invitation link is invalid.', 'll-tools-text-domain'));
        }
        if ($mode === 'existing' && !is_email($email)) {
            return new WP_Error('invalid_invite', __('This class invitation link is invalid.', 'll-tools-text-domain'));
        }
        if ($expires_at <= time()) {
            return new WP_Error('expired_invite', __('This class invitation link has expired.', 'll-tools-text-domain'));
        }

        return [
            'class_id' => $class_id,
            'class_name' => ll_tools_teacher_class_get_name($class_id),
            'mode' => $mode,
            'email' => $email,
            'expires_at' => $expires_at,
        ];
    }
}

if (!function_exists('ll_tools_teacher_class_get_invite_landing_url')) {
    function ll_tools_teacher_class_get_invite_landing_url(int $class_id = 0): string {
        $url = '';
        $wordset_term = ($class_id > 0)
            ? ll_tools_teacher_class_get_wordset_term($class_id)
            : null;

        if (($wordset_term instanceof WP_Term) && function_exists('ll_tools_get_wordset_page_view_url')) {
            $url = (string) ll_tools_get_wordset_page_view_url($wordset_term);
        }

        if ($url === '') {
            $url = function_exists('ll_tools_get_learner_redirect_url')
                ? ll_tools_get_learner_redirect_url()
                : home_url('/');
        }

        return (string) wp_validate_redirect($url, home_url('/'));
    }
}

if (!function_exists('ll_tools_teacher_class_get_invite_url')) {
    function ll_tools_teacher_class_get_invite_url(int $class_id, array $args = []): string {
        $token = ll_tools_teacher_class_build_invite_token($class_id, $args);
        if ($token === '') {
            return '';
        }

        $url = ll_tools_teacher_class_get_invite_landing_url($class_id);
        return (string) add_query_arg(LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG, $token, $url);
    }
}

if (!function_exists('ll_tools_teacher_class_get_signup_invite_url')) {
    function ll_tools_teacher_class_get_signup_invite_url(int $class_id): string {
        return ll_tools_teacher_class_get_invite_url($class_id, ['mode' => 'signup']);
    }
}

if (!function_exists('ll_tools_teacher_class_get_existing_invite_url')) {
    function ll_tools_teacher_class_get_existing_invite_url(int $class_id, string $email): string {
        return ll_tools_teacher_class_get_invite_url($class_id, [
            'mode' => 'existing',
            'email' => $email,
        ]);
    }
}

if (!function_exists('ll_tools_teacher_class_get_request_invite_token')) {
    function ll_tools_teacher_class_get_request_invite_token(): string {
        $raw = isset($_REQUEST[LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG])
            ? (string) wp_unslash($_REQUEST[LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG])
            : '';
        $token = preg_replace('/[^A-Za-z0-9\-\_\.]/', '', $raw);
        return is_string($token) ? $token : '';
    }
}

if (!function_exists('ll_tools_teacher_class_get_invite_request_context')) {
    function ll_tools_teacher_class_get_invite_request_context() {
        if (array_key_exists('ll_tools_teacher_class_invite_request_context', $GLOBALS)) {
            return $GLOBALS['ll_tools_teacher_class_invite_request_context'];
        }

        $token = ll_tools_teacher_class_get_request_invite_token();
        if ($token === '') {
            $GLOBALS['ll_tools_teacher_class_invite_request_context'] = [];
            return $GLOBALS['ll_tools_teacher_class_invite_request_context'];
        }

        $parsed = ll_tools_teacher_class_parse_invite_token($token);
        if (is_wp_error($parsed)) {
            $GLOBALS['ll_tools_teacher_class_invite_request_context'] = $parsed;
            return $GLOBALS['ll_tools_teacher_class_invite_request_context'];
        }

        $parsed['token'] = $token;
        $GLOBALS['ll_tools_teacher_class_invite_request_context'] = $parsed;
        return $GLOBALS['ll_tools_teacher_class_invite_request_context'];
    }
}

if (!function_exists('ll_tools_teacher_class_reset_invite_request_context')) {
    function ll_tools_teacher_class_reset_invite_request_context(): void {
        unset($GLOBALS['ll_tools_teacher_class_invite_request_context']);
    }
}

if (!function_exists('ll_tools_teacher_class_get_signup_redirect_invite_token')) {
    function ll_tools_teacher_class_get_signup_redirect_invite_token($raw_redirect): string {
        $redirect = is_string($raw_redirect) ? wp_validate_redirect(wp_unslash($raw_redirect), '') : '';
        $target = $redirect !== '' ? wp_parse_url($redirect) : false;
        if (empty($target['query'])) {
            return '';
        }

        if (isset($target['host'])) {
            $home = wp_parse_url(home_url('/'));
            $scheme = $target['scheme'] ?? '';
            $default_port = $scheme === 'https' ? 443 : 80;
            if ($scheme !== ($home['scheme'] ?? null)
                || strcasecmp($target['host'], $home['host'] ?? '') !== 0
                || ($target['port'] ?? $default_port) !== ($home['port'] ?? $default_port)
                || isset($target['user']) || isset($target['pass'])) {
                return '';
            }
        } elseif (!str_starts_with($redirect, '/')) {
            return '';
        }

        parse_str($target['query'], $args);
        $token = $args[LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG] ?? '';
        return is_string($token) ? $token : '';
    }
}

if (!function_exists('ll_tools_teacher_class_current_request_allows_signup_registration')) {
    function ll_tools_teacher_class_current_request_allows_signup_registration(): bool {
        $context = ll_tools_teacher_class_get_invite_request_context();
        if ($context === []) {
            // The form posts the invite landing URL, where the token will be
            // validated again when the signed-in learner returns to join.
            $token = ll_tools_teacher_class_get_signup_redirect_invite_token($_POST['redirect_to'] ?? '');
            $context = $token !== '' ? ll_tools_teacher_class_parse_invite_token($token) : [];
        }
        return is_array($context) && (($context['mode'] ?? '') === 'signup')
            && get_post_status((int) $context['class_id']) === 'publish';
    }
}

if (!function_exists('ll_tools_teacher_class_accept_invite_for_user')) {
    function ll_tools_teacher_class_accept_invite_for_user(string $token, int $user_id) {
        $context = ll_tools_teacher_class_parse_invite_token($token);
        if (is_wp_error($context)) {
            return $context;
        }

        $user = get_userdata($user_id);
        if (!($user instanceof WP_User)) {
            return new WP_Error('missing_user', __('Please sign in with a valid learner account.', 'll-tools-text-domain'));
        }

        $requires_learner_role = (($context['mode'] ?? '') === 'existing') || (($context['mode'] ?? '') === 'signup');
        if ($requires_learner_role && !ll_tools_teacher_class_user_can_be_student($user)) {
            return new WP_Error('invalid_student', __('This invitation is only for learner accounts.', 'll-tools-text-domain'));
        }

        $expected_email = isset($context['email']) ? strtolower(trim((string) $context['email'])) : '';
        if ($expected_email !== '' && strtolower(trim((string) $user->user_email)) !== $expected_email) {
            return new WP_Error('wrong_user', __('Please sign in with the invited learner email address.', 'll-tools-text-domain'));
        }

        $class_id = max(0, (int) ($context['class_id'] ?? 0));
        $assignment = ll_tools_teacher_class_assign_student($class_id, $user_id);
        if (is_wp_error($assignment)) {
            return $assignment;
        }

        return [
            'class_id' => $class_id,
            'class_name' => (string) ($assignment['class_name'] ?? ($context['class_name'] ?? '')),
            'already_member' => !empty($assignment['already_member']),
        ];
    }
}

if (!function_exists('ll_tools_teacher_class_notice_storage_key')) {
    function ll_tools_teacher_class_notice_storage_key(string $token): string {
        return 'll_tools_teacher_class_notice_' . $token;
    }
}

if (!function_exists('ll_tools_teacher_class_store_notice')) {
    function ll_tools_teacher_class_store_notice(array $notice): string {
        $token = strtolower(wp_generate_password(18, false, false));
        $token = preg_replace('/[^a-z0-9]/', '', $token);
        $token = is_string($token) ? substr($token, 0, 30) : '';
        if ($token === '') {
            return '';
        }

        set_transient(ll_tools_teacher_class_notice_storage_key($token), $notice, 10 * MINUTE_IN_SECONDS);
        return $token;
    }
}

if (!function_exists('ll_tools_teacher_class_append_notice_to_url')) {
    function ll_tools_teacher_class_append_notice_to_url(string $url, array $notice): string {
        $token = ll_tools_teacher_class_store_notice($notice);
        if ($token === '') {
            return $url;
        }

        return (string) add_query_arg(LL_TOOLS_TEACHER_CLASS_NOTICE_QUERY_ARG, $token, $url);
    }
}

if (!function_exists('ll_tools_teacher_class_consume_notice_from_request')) {
    function ll_tools_teacher_class_consume_notice_from_request(): array {
        $raw_token = isset($_GET[LL_TOOLS_TEACHER_CLASS_NOTICE_QUERY_ARG])
            ? (string) wp_unslash($_GET[LL_TOOLS_TEACHER_CLASS_NOTICE_QUERY_ARG])
            : '';
        $token = preg_replace('/[^a-z0-9]/', '', strtolower($raw_token));
        $token = is_string($token) ? substr($token, 0, 30) : '';
        if ($token === '') {
            return [];
        }

        $notice = get_transient(ll_tools_teacher_class_notice_storage_key($token));
        delete_transient(ll_tools_teacher_class_notice_storage_key($token));

        return is_array($notice) ? $notice : [];
    }
}

if (!function_exists('ll_tools_teacher_class_render_frontend_notice')) {
    function ll_tools_teacher_class_render_frontend_notice(): string {
        $notice = ll_tools_teacher_class_consume_notice_from_request();
        $message = isset($notice['message']) ? trim((string) $notice['message']) : '';
        if ($message === '') {
            return '';
        }

        $type = (isset($notice['type']) && $notice['type'] === 'success') ? 'success' : 'error';

        ob_start();
        ?>
        <div
            class="ll-wordset-progress-reset-notice ll-wordset-progress-reset-notice--<?php echo esc_attr($type); ?>"
            role="<?php echo esc_attr($type === 'success' ? 'status' : 'alert'); ?>">
            <?php echo esc_html($message); ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }
}

if (!function_exists('ll_tools_teacher_class_strip_invite_query_args')) {
    function ll_tools_teacher_class_strip_invite_query_args(string $url): string {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        return (string) remove_query_arg([
            LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG,
            LL_TOOLS_TEACHER_CLASS_NOTICE_QUERY_ARG,
            'll_tools_auth',
            'll_tools_auth_feedback',
        ], $url);
    }
}

if (!function_exists('ll_tools_teacher_class_get_current_invite_base_url')) {
    function ll_tools_teacher_class_get_current_invite_base_url(): string {
        $current_url = function_exists('ll_tools_get_current_request_url')
            ? ll_tools_get_current_request_url()
            : home_url('/');
        $current_url = ll_tools_teacher_class_strip_invite_query_args($current_url);

        return $current_url !== '' ? $current_url : home_url('/');
    }
}

if (!function_exists('ll_tools_teacher_class_build_auth_redirect_url')) {
    function ll_tools_teacher_class_build_auth_redirect_url(string $invite_url, string $mode, string $message): string {
        $feedback = [
            'type' => 'success',
            'form' => $mode,
            'messages' => [$message],
        ];

        if (function_exists('ll_tools_login_window_append_feedback_to_url')) {
            return ll_tools_login_window_append_feedback_to_url($invite_url, $feedback, $mode);
        }

        if (function_exists('ll_tools_get_frontend_auth_url')) {
            return ll_tools_get_frontend_auth_url($invite_url, $mode);
        }

        return $invite_url;
    }
}

if (!function_exists('ll_tools_teacher_class_send_existing_learner_invitation')) {
    function ll_tools_teacher_class_send_existing_learner_invitation(int $class_id, string $email, int $teacher_user_id = 0) {
        $learner = ll_tools_teacher_class_get_invitable_learner_by_email($email);
        if (!($learner instanceof WP_User)) {
            return new WP_Error('invalid_learner', __('Enter the email address of an existing learner account.', 'll-tools-text-domain'));
        }

        $invite_url = ll_tools_teacher_class_get_existing_invite_url($class_id, (string) $learner->user_email);
        if ($invite_url === '') {
            return new WP_Error('invite_link_failed', __('The class invitation link could not be generated.', 'll-tools-text-domain'));
        }

        $teacher_user = ($teacher_user_id > 0) ? get_userdata($teacher_user_id) : null;
        $teacher_name = '';
        if ($teacher_user instanceof WP_User) {
            $teacher_name = $teacher_user->display_name ?: $teacher_user->user_login;
        }

        $class_name = ll_tools_teacher_class_get_name($class_id);
        $site_name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $subject = sprintf(
            /* translators: %s: class name */
            __('Invitation to join %s', 'll-tools-text-domain'),
            $class_name
        );

        $lines = [
            sprintf(
                /* translators: %1$s: site name, %2$s: class name */
                __('You have been invited on %1$s to join the class "%2$s".', 'll-tools-text-domain'),
                $site_name,
                $class_name
            ),
        ];

        if ($teacher_name !== '') {
            $lines[] = sprintf(
                /* translators: %s: teacher display name */
                __('Teacher: %s', 'll-tools-text-domain'),
                $teacher_name
            );
        }

        $lines[] = '';
        $lines[] = __('Open this link and sign in with your learner account to join the class:', 'll-tools-text-domain');
        $lines[] = $invite_url;

        $headers = ['Content-Type: text/plain; charset=UTF-8'];
        if (function_exists('ll_tools_get_notification_sender_email') && function_exists('ll_tools_override_mail_from_header')) {
            $from_email = ll_tools_get_notification_sender_email();
            if ($from_email !== '') {
                $headers = ll_tools_override_mail_from_header(
                    $headers,
                    function_exists('ll_tools_get_notification_sender_name')
                        ? ll_tools_get_notification_sender_name()
                        : 'WordPress',
                    $from_email
                );
            }
        }

        $sent = wp_mail((string) $learner->user_email, $subject, implode("\n", $lines), $headers);
        if (!$sent) {
            return new WP_Error('mail_failed', __('The invitation email could not be sent.', 'll-tools-text-domain'));
        }

        return true;
    }
}

if (!function_exists('ll_tools_teacher_class_maybe_handle_invite_request')) {
    function ll_tools_teacher_class_maybe_handle_invite_request(): void {
        if (is_admin() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            return;
        }

        $token = ll_tools_teacher_class_get_request_invite_token();
        if ($token === '') {
            return;
        }

        $context = ll_tools_teacher_class_get_invite_request_context();
        $base_url = ll_tools_teacher_class_get_current_invite_base_url();
        if (is_wp_error($context)) {
            $message = $context->get_error_message();
            wp_safe_redirect(ll_tools_teacher_class_append_notice_to_url($base_url, [
                'type' => 'error',
                'message' => $message,
            ]));
            exit;
        }

        $current_url = function_exists('ll_tools_get_current_request_url')
            ? ll_tools_get_current_request_url()
            : $base_url;
        $desired_mode = (($context['mode'] ?? '') === 'signup') ? 'register' : 'login';

        if (!is_user_logged_in()) {
            $requested_mode = function_exists('ll_tools_login_window_requested_mode')
                ? ll_tools_login_window_requested_mode()
                : '';
            if ($requested_mode === $desired_mode) {
                return;
            }

            $message = ($desired_mode === 'register')
                ? sprintf(
                    /* translators: %s: class name */
                    __('Create a learner account to join %s.', 'll-tools-text-domain'),
                    (string) ($context['class_name'] ?? __('this class', 'll-tools-text-domain'))
                )
                : sprintf(
                    /* translators: %s: class name */
                    __('Sign in with the invited learner account to join %s.', 'll-tools-text-domain'),
                    (string) ($context['class_name'] ?? __('this class', 'll-tools-text-domain'))
                );

            wp_safe_redirect(ll_tools_teacher_class_build_auth_redirect_url($current_url, $desired_mode, $message));
            exit;
        }

        $result = ll_tools_teacher_class_accept_invite_for_user($token, get_current_user_id());
        if (is_wp_error($result)) {
            wp_safe_redirect(ll_tools_teacher_class_append_notice_to_url($base_url, [
                'type' => 'error',
                'message' => $result->get_error_message(),
            ]));
            exit;
        }

        $message = !empty($result['already_member'])
            ? sprintf(
                /* translators: %s: class name */
                __('You are already a member of %s.', 'll-tools-text-domain'),
                (string) ($result['class_name'] ?? __('this class', 'll-tools-text-domain'))
            )
            : sprintf(
                /* translators: %s: class name */
                __('You joined %s.', 'll-tools-text-domain'),
                (string) ($result['class_name'] ?? __('this class', 'll-tools-text-domain'))
            );

        wp_safe_redirect(ll_tools_teacher_class_append_notice_to_url($base_url, [
            'type' => 'success',
            'message' => $message,
        ]));
        exit;
    }
}
add_action('template_redirect', 'll_tools_teacher_class_maybe_handle_invite_request', 1);
