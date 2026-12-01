<?php
if (!defined('ABSPATH')) exit;

// The shared header can render a session-specific family menu on any front-end page.
function ll_tools_family_private_account_headers(): void {
    if (!is_user_logged_in()) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
}
add_action('send_headers', 'll_tools_family_private_account_headers');

/** State for the signed-in identity in the shared account menu, scoped to this visitor's session. */
function ll_tools_family_profile_menu_context(WP_User $user): array {
    $user_id = (int) $user->ID;
    $can_manage = ll_tools_family_can_manage_profiles($user_id);
    if (!$can_manage && !ll_tools_family_parent_ids($user_id)) {
        return [];
    }
    ll_enqueue_asset_by_timestamp('/css/family-profiles.css', 'll-tools-family-profiles-css', ['ll-tools-frontend-utility-menu-css']);
    ll_enqueue_asset_by_timestamp('/js/family-profiles.js', 'll-tools-family-profiles-js', [], true);

    return [
        'canManage' => $can_manage,
        'children' => $can_manage ? ll_tools_family_list_child_profiles($user_id) : [],
        'avatar' => $can_manage ? [] : ll_tools_family_get_avatar($user_id),
        'switch' => ll_tools_family_switch_state(),
    ];
}

function ll_tools_family_render_avatar(array $avatar): void {
    ?>
    <span class="ll-family-avatar" aria-hidden="true">
        <span><?php echo esc_html(!empty($avatar['symbol']) ? $avatar['symbol'] : '🐾'); ?></span>
        <?php if (!empty($avatar['url'])) : ?><img src="<?php echo esc_url($avatar['url']); ?>" width="40" height="40" alt=""><?php endif; ?>
    </span>
    <?php
}

function ll_tools_family_render_child_button(array $child): void {
    ?>
    <button type="button" class="ll-family__child" data-family-child="<?php echo esc_attr((string) $child['id']); ?>">
        <?php ll_tools_family_render_avatar(['url' => $child['avatarUrl'], 'symbol' => $child['avatarSymbol']]); ?>
        <span class="ll-family__child-name"><?php echo esc_html($child['name']); ?></span>
        <span class="ll-family__next" aria-hidden="true"></span>
    </button>
    <?php
}

function ll_tools_family_render_profile_actions(array $context): void {
    $switch = $context['switch'];
    if (!$context['canManage'] && empty($switch['canReturn'])) {
        return;
    }
    ?>
    <div class="ll-family" data-family-menu data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
        data-nonce="<?php echo esc_attr(wp_create_nonce('ll_tools_family_switch')); ?>"
        data-error="<?php esc_attr_e('Please try again.', 'll-tools-text-domain'); ?>"
        data-added="<?php esc_attr_e('Child profile added.', 'll-tools-text-domain'); ?>"
        data-saved="<?php esc_attr_e('Parent PIN saved.', 'll-tools-text-domain'); ?>"
        data-removed="<?php esc_attr_e('Parent PIN removed.', 'll-tools-text-domain'); ?>">
        <?php echo ll_tools_login_window_locale_fields_markup(); // Already escaped by the locale helper. ?>
        <?php if ($context['canManage']) : ?>
            <div class="ll-family__children" data-family-children <?php if (!$context['children']) echo 'hidden'; ?>>
                <h3 class="ll-family__heading"><?php esc_html_e('Switch profile', 'll-tools-text-domain'); ?></h3>
                <?php foreach ($context['children'] as $child) ll_tools_family_render_child_button($child); ?>
            </div>
            <template data-family-child-template><?php ll_tools_family_render_child_button(['id' => '', 'name' => '', 'avatarUrl' => '', 'avatarSymbol' => '']); ?></template>
            <details class="ll-family__action">
                <summary><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                    <?php esc_html_e('Parent PIN', 'll-tools-text-domain'); ?></summary>
                <form method="post" data-family-form="pin">
                    <p><?php esc_html_e('Ask for a PIN when switching back to your profile.', 'll-tools-text-domain'); ?></p>
                    <label><?php esc_html_e('New 4-digit PIN', 'll-tools-text-domain'); ?>
                        <input name="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" minlength="4" maxlength="4" autocomplete="off" required>
                    </label>
                    <div class="ll-family__form-buttons">
                        <button type="submit"><?php esc_html_e('Save PIN', 'll-tools-text-domain'); ?></button>
                        <button type="button" data-family-clear-pin <?php if (empty($switch['hasPin'])) echo 'hidden'; ?>><?php esc_html_e('Remove PIN', 'll-tools-text-domain'); ?></button>
                    </div>
                </form>
            </details>
            <details class="ll-family__action">
                <summary><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    <?php esc_html_e('Add child profile', 'll-tools-text-domain'); ?></summary>
                <form method="post" data-family-form="create">
                    <label><?php esc_html_e('Child’s name', 'll-tools-text-domain'); ?>
                        <input name="display_name" type="text" autocomplete="off" required>
                    </label>
                    <button type="submit"><?php esc_html_e('Add profile', 'll-tools-text-domain'); ?></button>
                </form>
            </details>
        <?php else : ?>
            <details class="ll-family__action" data-family-return-with-pin <?php if (empty($switch['requiresPin'])) echo 'hidden'; ?>>
                <summary><span class="ll-family__return-icon" aria-hidden="true">↩</span><?php esc_html_e('Back to parent profile', 'll-tools-text-domain'); ?></summary>
                <form method="post" data-family-form="return">
                    <label><?php esc_html_e('Parent PIN', 'll-tools-text-domain'); ?>
                        <input name="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" minlength="4" maxlength="4" autocomplete="off" required>
                    </label>
                    <button type="submit"><?php esc_html_e('Switch profile', 'll-tools-text-domain'); ?></button>
                </form>
            </details>
            <button type="button" class="ll-family__return" data-family-return <?php if (!empty($switch['requiresPin'])) echo 'hidden'; ?>><span class="ll-family__return-icon" aria-hidden="true">↩</span><?php esc_html_e('Back to parent profile', 'll-tools-text-domain'); ?></button>
        <?php endif; ?>
        <p data-family-status role="status" aria-live="polite"></p>
    </div>
    <?php
}
