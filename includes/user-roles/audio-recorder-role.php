<?php
if (!defined('WPINC')) { die; }

/**
 * Role & capability: Audio Recorder
 * Grants minimal caps: read + upload_files
 *
 * NOTE:
 * - We DO NOT rely on register_activation_hook here (it only works in the main plugin file).
 * - Instead, we "create or refresh" the role on every load (fast & idempotent).
 */

/**
 * Create the Audio Recorder role if missing, and ensure required caps.
 * Safe to run on every request.
 */
function ll_tools_register_or_refresh_audio_recorder_role() {
    $role = get_role('audio_recorder');

    // Create role if missing
    if (!$role) {
        add_role(
            'audio_recorder',
            __('Audio Recorder', 'll-tools-text-domain'),
            array(
                'read'         => true,
                'upload_files' => true,
                'view_ll_tools' => true,
            )
        );
        $role = get_role('audio_recorder'); // re-fetch for safety
    }

    // Ensure caps exist (guard against other plugins removing them)
    if ($role) {
        if (!$role->has_cap('read')) {
            $role->add_cap('read');
        }
        if (!$role->has_cap('upload_files')) {
            $role->add_cap('upload_files');
        }
        if (!$role->has_cap('view_ll_tools')) {
            $role->add_cap('view_ll_tools');
        }
    }
}

/**
 * Run early so the role is always available (front & admin).
 * This replaces the need for an activation hook in the main file.
 */
add_action('plugins_loaded', 'll_tools_register_or_refresh_audio_recorder_role', 1);

/**
 * Helper: who can record?
 * Recording access requires media upload capability plus LL Tools access
 * (or stricter manage_options access).
 */
function ll_tools_user_can_record() {
    return is_user_logged_in()
        && current_user_can('upload_files')
        && (current_user_can('view_ll_tools') || current_user_can('manage_options'));
}

/**
 * Helper function to set recording configuration for a user
 */
function ll_set_user_recording_config($user_id, $config) {
    $allowed_keys = ['wordset', 'category', 'language', 'include_recording_types', 'exclude_recording_types', 'allow_new_words', 'auto_process_recordings'];
    $filtered_config = [];

    foreach ($allowed_keys as $key) {
        if (isset($config[$key])) {
            $filtered_config[$key] = sanitize_text_field($config[$key]);
        }
    }

    $updated = update_user_meta($user_id, 'll_recording_config', $filtered_config);
    if ($updated !== false) {
        do_action('ll_tools_recorder_config_saved', (int) $user_id, $filtered_config);
    }

    return $updated;
}

/**
 * Helper function to get recording configuration for a user
 */
function ll_get_user_recording_config($user_id) {
    return get_user_meta($user_id, 'll_recording_config', true);
}

/**
 * Add recording configuration fields to user profile
 */
function ll_audio_recorder_profile_fields($user) {
    // Only show for users with audio_recorder role or admins editing audio recorders
    if (!in_array('audio_recorder', (array) $user->roles) && !current_user_can('manage_options')) {
        return;
    }

    if (!current_user_can('manage_options')) {
        return; // Only admins can edit these settings
    }

    $config = ll_get_user_recording_config($user->ID);
    $custom_page_id = (int) get_user_meta($user->ID, 'll_recording_page_id', true);
    if ($custom_page_id <= 0) {
        $custom_page_id = function_exists('ll_tools_resolve_internal_page_id_from_url')
            ? ll_tools_resolve_internal_page_id_from_url((string) get_user_meta($user->ID, 'll_recording_page_url', true))
            : 0;
    }

    // Get available wordsets
    $wordsets = get_terms([
        'taxonomy' => 'wordset',
        'hide_empty' => false,
    ]);

    // Get available recording types
    $recording_types = get_terms([
        'taxonomy' => 'recording_type',
        'hide_empty' => false,
    ]);

    ?>
    <h2><?php _e('Audio Recording Configuration', 'll-tools-text-domain'); ?></h2>
    <p class="description">
        <?php _e('Configure what this user should record when they use the audio recording interface.', 'll-tools-text-domain'); ?>
    </p>

    <table class="form-table">
        <tr>
            <th><label for="ll_recording_wordset"><?php _e('Word Set', 'll-tools-text-domain'); ?></label></th>
            <td>
                <select name="ll_recording_config[wordset]" id="ll_recording_wordset" class="regular-text">
                    <option value=""><?php _e('-- Default --', 'll-tools-text-domain'); ?></option>
                    <?php foreach ($wordsets as $wordset): ?>
                        <option value="<?php echo esc_attr($wordset->slug); ?>"
                                <?php selected(isset($config['wordset']) ? $config['wordset'] : '', $wordset->slug); ?>>
                            <?php echo esc_html($wordset->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php _e('Which word set should this user record?', 'll-tools-text-domain'); ?></p>
            </td>
        </tr>

        <tr>
            <th><label for="ll_include_recording_types"><?php _e('Include Recording Types', 'll-tools-text-domain'); ?></label></th>
            <td>
                <select name="ll_recording_config[include_recording_types][]" id="ll_include_recording_types" class="regular-text" multiple size="4">
                    <?php
                    $current_include = isset($config['include_recording_types']) ? explode(',', $config['include_recording_types']) : [];
                    foreach ($recording_types as $type):
                    ?>
                        <option value="<?php echo esc_attr($type->slug); ?>"
                                <?php echo in_array($type->slug, $current_include) ? 'selected' : ''; ?>>
                            <?php echo esc_html($type->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php _e('Leave empty to allow all types. Select specific types to limit what they record. Hold Ctrl/Cmd to select multiple.', 'll-tools-text-domain'); ?></p>
            </td>
        </tr>

        <tr>
            <th><label for="ll_exclude_recording_types"><?php _e('Exclude Recording Types', 'll-tools-text-domain'); ?></label></th>
            <td>
                <select name="ll_recording_config[exclude_recording_types][]" id="ll_exclude_recording_types" class="regular-text" multiple size="4">
                    <?php
                    $current_exclude = isset($config['exclude_recording_types']) ? explode(',', $config['exclude_recording_types']) : [];
                    foreach ($recording_types as $type):
                    ?>
                        <option value="<?php echo esc_attr($type->slug); ?>"
                                <?php echo in_array($type->slug, $current_exclude) ? 'selected' : ''; ?>>
                            <?php echo esc_html($type->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php _e('Types to exclude from this user. Only used if "Include Types" is empty.', 'll-tools-text-domain'); ?></p>
            </td>
        </tr>

        <tr>
            <th><label for="ll_recording_page_id"><?php _e('Custom Recording Page', 'll-tools-text-domain'); ?></label></th>
            <td>
                <?php
                wp_dropdown_pages([
                    'name' => 'll_recording_page_id',
                    'id' => 'll_recording_page_id',
                    'class' => 'regular-text',
                    'echo' => 1,
                    'show_option_none' => __('-- Default recording page --', 'll-tools-text-domain'),
                    'option_none_value' => '0',
                    'selected' => $custom_page_id,
                    'sort_column' => 'post_title',
                    'post_status' => 'publish',
                ]);
                ?>
                <p class="description">
                    <?php _e('Optional: Choose a published page to redirect this user to on login. Leave the default option selected to use the shared recording page.', 'll-tools-text-domain'); ?>
                </p>
            </td>
        </tr>
        <tr>
            <th><label for="ll_allow_new_words"><?php _e('Allow New Words', 'll-tools-text-domain'); ?></label></th>
            <td>
                <input type="hidden" name="ll_recording_config[allow_new_words]" value="0" />
                <label>
                    <input type="checkbox" name="ll_recording_config[allow_new_words]" id="ll_allow_new_words" value="1"
                        <?php checked(isset($config['allow_new_words']) ? $config['allow_new_words'] : '', '1'); ?> />
                    <?php _e('Allow this user to record brand new words without existing posts or images.', 'll-tools-text-domain'); ?>
                </label>
            </td>
        </tr>
        <tr>
            <th><label for="ll_voice_review_allow_text"><?php esc_html_e('Review text editing', 'll-tools-text-domain'); ?></label></th>
            <td>
                <?php wp_nonce_field('ll_voice_review_settings_' . $user->ID, 'll_voice_review_settings_nonce', false); ?>
                <input type="hidden" name="ll_voice_review_allow_text" value="0" />
                <label>
                    <input type="checkbox" name="ll_voice_review_allow_text" id="ll_voice_review_allow_text" value="1"
                        <?php checked(ll_voice_review_can_edit_text($user->ID)); ?> />
                    <?php esc_html_e('Allow this user to edit words, recording text and translations during review.', 'll-tools-text-domain'); ?>
                </label>
            </td>
        </tr>
        <tr>
            <th><label for="ll_auto_process_recordings"><?php _e('Auto-process Recordings', 'll-tools-text-domain'); ?></label></th>
            <td>
                <input type="hidden" name="ll_recording_config[auto_process_recordings]" value="0" />
                <label>
                    <input type="checkbox" name="ll_recording_config[auto_process_recordings]" id="ll_auto_process_recordings" value="1"
                        <?php checked(isset($config['auto_process_recordings']) ? $config['auto_process_recordings'] : '', '1'); ?> />
                    <?php _e('Process recordings immediately and publish them after review.', 'll-tools-text-domain'); ?>
                </label>
                <p class="description">
                    <?php _e('Applies trimming, noise reduction, and loudness normalization in the recording interface so the recorder can review and adjust trim boundaries before saving.', 'll-tools-text-domain'); ?>
                </p>
            </td>
        </tr>
    </table>
    <?php
}
add_action('show_user_profile', 'll_audio_recorder_profile_fields');
add_action('edit_user_profile', 'll_audio_recorder_profile_fields');

/**
 * Add recording configuration fields to the "Add New User" page
 */
function ll_audio_recorder_new_user_fields() {
    if (!current_user_can('manage_options')) {
        return;
    }

    // Get available wordsets
    $wordsets = get_terms([
        'taxonomy' => 'wordset',
        'hide_empty' => false,
    ]);

    // Get available recording types
    $recording_types = get_terms([
        'taxonomy' => 'recording_type',
        'hide_empty' => false,
    ]);

    ?>
    <table class="form-table ll-audio-recorder-config" style="display: none;">
        <tr>
            <th colspan="2">
                <h2><?php _e('Audio Recording Configuration', 'll-tools-text-domain'); ?></h2>
                <p class="description">
                    <?php _e('Configure what this user should record when they use the audio recording interface.', 'll-tools-text-domain'); ?>
                </p>
            </th>
        </tr>
        <tr>
            <th><label for="ll_recording_wordset"><?php _e('Word Set', 'll-tools-text-domain'); ?></label></th>
            <td>
                <select name="ll_recording_config[wordset]" id="ll_recording_wordset" class="regular-text">
                    <option value=""><?php _e('-- Default --', 'll-tools-text-domain'); ?></option>
                    <?php foreach ($wordsets as $wordset): ?>
                        <option value="<?php echo esc_attr($wordset->slug); ?>">
                            <?php echo esc_html($wordset->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php _e('Which word set should this user record?', 'll-tools-text-domain'); ?></p>
            </td>
        </tr>

        <tr>
            <th><label for="ll_include_recording_types"><?php _e('Include Recording Types', 'll-tools-text-domain'); ?></label></th>
            <td>
                <select name="ll_recording_config[include_recording_types][]" id="ll_include_recording_types" class="regular-text" multiple size="4">
                    <?php foreach ($recording_types as $type): ?>
                        <option value="<?php echo esc_attr($type->slug); ?>">
                            <?php echo esc_html($type->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php _e('Leave empty to allow all types. Select specific types to limit what they record. Hold Ctrl/Cmd to select multiple.', 'll-tools-text-domain'); ?></p>
            </td>
        </tr>

        <tr>
            <th><label for="ll_exclude_recording_types"><?php _e('Exclude Recording Types', 'll-tools-text-domain'); ?></label></th>
            <td>
                <select name="ll_recording_config[exclude_recording_types][]" id="ll_exclude_recording_types" class="regular-text" multiple size="4">
                    <?php foreach ($recording_types as $type): ?>
                        <option value="<?php echo esc_attr($type->slug); ?>">
                            <?php echo esc_html($type->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php _e('Types to exclude from this user. Only used if "Include Types" is empty.', 'll-tools-text-domain'); ?></p>
            </td>
        </tr>

        <tr>
            <th><label for="ll_recording_page_id"><?php _e('Custom Recording Page', 'll-tools-text-domain'); ?></label></th>
            <td>
                <?php
                wp_dropdown_pages([
                    'name' => 'll_recording_page_id',
                    'id' => 'll_recording_page_id',
                    'class' => 'regular-text',
                    'echo' => 1,
                    'show_option_none' => __('-- Default recording page --', 'll-tools-text-domain'),
                    'option_none_value' => '0',
                    'selected' => 0,
                    'sort_column' => 'post_title',
                    'post_status' => 'publish',
                ]);
                ?>
                <p class="description">
                    <?php _e('Optional: Choose a published page to redirect this user to on login. Leave the default option selected to use the shared recording page.', 'll-tools-text-domain'); ?>
                </p>
            </td>
        </tr>
        <tr>
            <th><label for="ll_allow_new_words"><?php _e('Allow New Words', 'll-tools-text-domain'); ?></label></th>
            <td>
                <input type="hidden" name="ll_recording_config[allow_new_words]" value="0" />
                <label>
                    <input type="checkbox" name="ll_recording_config[allow_new_words]" id="ll_allow_new_words" value="1" />
                    <?php _e('Allow this user to record brand new words without existing posts or images.', 'll-tools-text-domain'); ?>
                </label>
            </td>
        </tr>
        <tr>
            <th><label for="ll_auto_process_recordings"><?php _e('Auto-process Recordings', 'll-tools-text-domain'); ?></label></th>
            <td>
                <input type="hidden" name="ll_recording_config[auto_process_recordings]" value="0" />
                <label>
                    <input type="checkbox" name="ll_recording_config[auto_process_recordings]" id="ll_auto_process_recordings" value="1" />
                    <?php _e('Process recordings immediately and publish them after review.', 'll-tools-text-domain'); ?>
                </label>
                <p class="description">
                    <?php _e('Applies trimming, noise reduction, and loudness normalization in the recording interface so the recorder can review and adjust trim boundaries before saving.', 'll-tools-text-domain'); ?>
                </p>
            </td>
        </tr>
    </table>

    <script>
    jQuery(document).ready(function($) {
        var roleSelect = $('#role');
        var configSection = $('.ll-audio-recorder-config');

        function toggleConfigSection() {
            if (roleSelect.val() === 'audio_recorder') {
                configSection.show();
            } else {
                configSection.hide();
            }
        }

        // Initial check
        toggleConfigSection();

        // Watch for role changes
        roleSelect.on('change', toggleConfigSection);
    });
    </script>
    <?php
}
add_action('user_new_form', 'll_audio_recorder_new_user_fields');

/**
 * Save recording configuration fields
 */
function ll_save_audio_recorder_profile_fields($user_id) {
    if (!current_user_can('edit_user', $user_id)) {
        return false;
    }

    // Separate from recording assignments, which can be replaced by other recorder tools.
    $allow_text = $_POST['ll_voice_review_allow_text'] ?? null;
    $review_nonce = $_POST['ll_voice_review_settings_nonce'] ?? null;
    if (current_user_can('manage_options') && in_array($allow_text, ['0', '1'], true)
        && is_string($review_nonce) && wp_verify_nonce(wp_unslash($review_nonce), 'll_voice_review_settings_' . $user_id)) {
        if ($allow_text === '1') {
            delete_user_meta($user_id, '_ll_voice_review_text_disabled');
        } else {
            update_user_meta($user_id, '_ll_voice_review_text_disabled', '1');
        }
    }

    // Save recording config
    if (isset($_POST['ll_recording_config']) && is_array($_POST['ll_recording_config'])) {
        $config = $_POST['ll_recording_config'];

        // Handle multi-select for include/exclude types
        if (isset($config['include_recording_types'])) {
            if (is_array($config['include_recording_types'])) {
                $config['include_recording_types'] = implode(',', array_map('sanitize_text_field', $config['include_recording_types']));
            }
        }

        if (isset($config['exclude_recording_types'])) {
            if (is_array($config['exclude_recording_types'])) {
                $config['exclude_recording_types'] = implode(',', array_map('sanitize_text_field', $config['exclude_recording_types']));
            }
        }

        ll_set_user_recording_config($user_id, $config);
    }

    if (isset($_POST['ll_recording_page_id'])) {
        $page_id = max(0, (int) wp_unslash((string) $_POST['ll_recording_page_id']));
        if ($page_id > 0 && function_exists('ll_tools_get_published_page_permalink')
            && ll_tools_get_published_page_permalink($page_id) !== ''
        ) {
            update_user_meta($user_id, 'll_recording_page_id', $page_id);
        } else {
            delete_user_meta($user_id, 'll_recording_page_id');
        }

        // Remove the legacy raw URL meta once an explicit page selection is saved.
        delete_user_meta($user_id, 'll_recording_page_url');
    }
}
add_action('personal_options_update', 'll_save_audio_recorder_profile_fields');
add_action('edit_user_profile_update', 'll_save_audio_recorder_profile_fields');
add_action('user_register', 'll_save_audio_recorder_profile_fields');

/**
 * Hide admin toolbar for limited front-end focused roles.
 */
function ll_hide_admin_bar_for_ll_tools_limited_roles($show) {
    if (!is_user_logged_in()) {
        return $show;
    }

    $user = wp_get_current_user();
    if (!$user) {
        return $show;
    }
    if (user_can($user, 'manage_options')) {
        return $show;
    }
    if (function_exists('ll_tools_user_can_manage_classes') && ll_tools_user_can_manage_classes((int) $user->ID)) {
        return $show;
    }

    $roles = (array) $user->roles;
    $hide_for_roles = ['audio_recorder', 'll_tools_learner', 'll_tools_editor'];
    foreach ($hide_for_roles as $role) {
        if (in_array($role, $roles, true)) {
            return false;
        }
    }

    return $show;
}
add_filter('show_admin_bar', 'll_hide_admin_bar_for_ll_tools_limited_roles', 999);

/**
 * Resolve wp-admin redirect targets for limited study-only roles.
 *
 * Returns an empty string when the current request should be allowed through.
 */
function ll_tools_limited_role_admin_post_action_is_allowed($user = null): bool {
    $pagenow = isset($GLOBALS['pagenow']) ? (string) $GLOBALS['pagenow'] : '';
    $script_names = [
        $pagenow,
        isset($_SERVER['PHP_SELF']) ? (string) wp_unslash($_SERVER['PHP_SELF']) : '',
        isset($_SERVER['SCRIPT_NAME']) ? (string) wp_unslash($_SERVER['SCRIPT_NAME']) : '',
    ];

    $is_admin_post = false;
    foreach ($script_names as $script_name) {
        if (basename($script_name) === 'admin-post.php') {
            $is_admin_post = true;
            break;
        }
    }

    if (!$is_admin_post) {
        return false;
    }

    $action = isset($_REQUEST['action'])
        ? sanitize_key((string) wp_unslash($_REQUEST['action']))
        : '';
    if ($action === '') {
        return false;
    }

    $allowed_actions = [
        'll_tools_teacher_create_class',
        'll_tools_teacher_assign_class_teacher',
        'll_tools_teacher_send_class_invite',
        'll_tools_teacher_assign_class_student',
        'll_tools_teacher_remove_class_student',
        'll_tools_teacher_delete_class',
        'll_tools_google_classroom_oauth_start',
        'll_tools_google_classroom_oauth_callback',
        'll_tools_google_classroom_disconnect',
    ];
    $allowed_actions = (array) apply_filters('ll_tools_limited_role_allowed_admin_post_actions', $allowed_actions, $user);

    if (!in_array($action, $allowed_actions, true)) {
        return false;
    }

    if (!($user instanceof WP_User)) {
        $user = wp_get_current_user();
    }
    if (!($user instanceof WP_User) || !$user->exists()) {
        return false;
    }

    // These two handlers authenticate their learner, require a nonce and do not expose staff controls.
    if (in_array($action, ['ll_tools_lti_confirm_account', 'll_tools_lti_unlink_account'], true)) {
        return function_exists('ll_tools_lti_account_is_learner')
            && ll_tools_lti_account_is_learner((int) $user->ID);
    }

    return function_exists('ll_tools_user_can_manage_classes')
        && ll_tools_user_can_manage_classes((int) $user->ID);
}

function ll_tools_get_limited_role_admin_redirect_target($user = null, $is_admin_request = null, $doing_ajax = null): string {
    if ($is_admin_request === null) {
        $is_admin_request = is_admin();
    }
    if ($doing_ajax === null) {
        $doing_ajax = wp_doing_ajax();
    }

    if (!$is_admin_request || $doing_ajax) {
        return '';
    }

    if (!($user instanceof WP_User)) {
        $user = wp_get_current_user();
    }
    if (!($user instanceof WP_User) || !$user->exists()) {
        return '';
    }
    if (user_can($user, 'manage_options')) {
        return '';
    }
    if (ll_tools_limited_role_admin_post_action_is_allowed($user)) {
        return '';
    }
    if (function_exists('ll_tools_user_can_manage_classes') && ll_tools_user_can_manage_classes((int) $user->ID)) {
        $page = isset($_GET['page'])
            ? sanitize_key((string) wp_unslash($_GET['page']))
            : '';
        $allowed_pages = (array) apply_filters(
            'll_tools_limited_role_allowed_admin_page_slugs',
            ['ll-tools-google-classroom'],
            $user
        );
        $allowed_pages = array_values(array_filter(array_map('sanitize_key', $allowed_pages)));
        if ($page !== '' && in_array($page, $allowed_pages, true)) {
            return '';
        }

        if (function_exists('ll_tools_get_teacher_classes_frontend_url')) {
            return (string) wp_validate_redirect(ll_tools_get_teacher_classes_frontend_url(), home_url('/'));
        }

        return (string) wp_validate_redirect(home_url('/'), home_url('/'));
    }

    $roles = (array) $user->roles;
    $is_recorder = in_array('audio_recorder', $roles, true);
    $is_learner = in_array('ll_tools_learner', $roles, true);

    if (!$is_recorder && !$is_learner) {
        return '';
    }

    $target = home_url('/');
    if ($is_recorder && function_exists('ll_get_recording_redirect_url')) {
        $target = ll_get_recording_redirect_url((int) $user->ID);
    } elseif ($is_learner && function_exists('ll_tools_get_learner_redirect_url')) {
        $target = ll_tools_get_learner_redirect_url((int) $user->ID);
    }

    return (string) wp_validate_redirect($target, home_url('/'));
}

/**
 * Prevent recorder/learner users from accessing wp-admin and redirect them.
 */
function ll_block_admin_for_recorder_and_learner() {
    $target = ll_tools_get_limited_role_admin_redirect_target();
    if ($target === '') {
        return;
    }

    wp_safe_redirect($target);
    exit;
}
// Priority 1 so it runs early during admin bootstrap.
add_action('admin_init', 'll_block_admin_for_recorder_and_learner', 1);
