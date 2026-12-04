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

function ll_tools_family_profile_initial(string $name): string {
    if (!preg_match('/^\X/u', trim($name), $match)) {
        return '';
    }

    // Admin Ajax uses a separate WordPress locale from the page that requested the profile.
    $locale = wp_doing_ajax()
        ? (ll_tools_login_window_get_frontend_request_locale() ?: ll_tools_get_site_default_locale_preference())
        : get_locale();
    return ll_tools_uppercase_first_char_for_language($match[0], ll_tools_is_turkish_locale($locale) ? 'tr' : '');
}

/** State for the signed-in identity in the shared account menu, scoped to this visitor's session. */
function ll_tools_family_profile_menu_context(WP_User $user): array {
    $user_id = (int) $user->ID;
    $can_manage = ll_tools_family_can_manage_profiles($user_id);
    $is_child = !$can_manage && (bool) ll_tools_family_parent_ids($user_id);
    if (!$can_manage && !$is_child) {
        return [];
    }
    ll_enqueue_asset_by_timestamp('/css/family-profiles.css', 'll-tools-family-profiles-css', ['ll-tools-frontend-utility-menu-css']);
    ll_enqueue_asset_by_timestamp('/js/family-profiles.js', 'll-tools-family-profiles-js', [], true);

    return [
        'canManage' => $can_manage,
        'isChild' => $is_child,
        'children' => $can_manage ? ll_tools_family_list_child_profiles($user_id) : [],
        'avatar' => ll_tools_family_get_avatar($user_id) + [
            'id' => $user_id,
            'initial' => ll_tools_family_profile_initial($is_child
                ? ($user->display_name ?: $user->user_login)
                : ($user->user_login ?: $user->display_name)),
            'showSilhouette' => !$is_child,
        ],
        'avatarChoices' => ll_tools_family_avatar_choices($user_id),
        'switch' => ll_tools_family_switch_state(),
    ];
}

function ll_tools_family_avatar_crop_style(array $picture): string {
    return empty($picture['crop']) ? '' : sprintf(
        '--ll-family-photo-left:%.6F;--ll-family-photo-top:%.6F;--ll-family-photo-size:%.6F',
        ...$picture['crop']
    );
}

/** Both placements of the profile menu share one initial standings read. */
function ll_tools_family_points_initial_standings(int $viewer_id): array|WP_Error {
    static $standings = [];
    $key = get_current_blog_id() . ':' . $viewer_id;
    return $standings[$key] ??= ll_tools_family_points_standings($viewer_id);
}

function ll_tools_family_render_points_crown(bool $visible = false): void {
    ?>
    <span class="ll-family-points-crown" data-family-points-crown aria-hidden="true"<?php if (!$visible) echo ' hidden'; ?>>
        <svg viewBox="0 0 24 24" width="13" height="13" focusable="false"><path d="m3 7 5 4 4-6 4 6 5-4-2 11H5L3 7Z"/><path d="M6 21h12"/></svg>
    </span>
    <?php
}

function ll_tools_family_render_avatar_silhouette(): void {
    ?>
    <svg class="ll-family-avatar-silhouette" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true" focusable="false">
        <circle cx="12" cy="8" r="3.5"/><path d="M5 20v-1a7 7 0 0 1 14 0v1"/>
    </svg>
    <?php
}

function ll_tools_family_render_avatar(array $avatar): void {
    ?>
    <span class="ll-family-avatar" data-family-avatar="<?php echo esc_attr((string) $avatar['id']); ?>" data-family-points-badge="<?php echo esc_attr((string) $avatar['id']); ?>" aria-hidden="true">
        <span class="ll-family-photo-frame">
            <?php if (!empty($avatar['showSilhouette'])) ll_tools_family_render_avatar_silhouette(); ?>
            <span data-family-avatar-symbol><?php echo esc_html(empty($avatar['url']) ? ($avatar['symbol'] ?? '') : ''); ?></span>
            <?php if (!empty($avatar['url'])) : ?><img src="<?php echo esc_url($avatar['url']); ?>" style="<?php echo esc_attr(ll_tools_family_avatar_crop_style($avatar)); ?>" width="40" height="40" alt=""><?php endif; ?>
        </span>
        <span class="ll-account-menu__initial" data-family-initial><?php echo esc_html($avatar['initial']); ?></span>
        <?php ll_tools_family_render_points_crown(!empty($avatar['leader'])); ?>
    </span>
    <?php
}

function ll_tools_family_render_child_button(array $child): void {
    ?>
    <button type="button" class="ll-family__child" data-family-child="<?php echo esc_attr((string) $child['id']); ?>">
        <?php ll_tools_family_render_avatar(['id' => $child['id'], 'initial' => $child['initial'], 'url' => $child['avatarUrl'], 'symbol' => $child['avatarSymbol'], 'crop' => $child['avatarCrop'] ?? [], 'leader' => !empty($child['leader'])]); ?>
        <span class="ll-family__child-name"><?php echo esc_html($child['name']); ?></span>
        <span class="ll-family__next" aria-hidden="true"></span>
    </button>
    <?php
}

/** Age controls share the same labels and default for newly created and existing children. */
function ll_tools_family_render_age_select(string $range, ?int $child_id = null): void {
    ?>
    <select name="age_range"<?php if ($child_id !== null) : ?> data-family-age-child="<?php echo esc_attr((string) $child_id); ?>"<?php endif; ?>>
        <option value="0-4" <?php selected($range, '0-4'); ?>><?php esc_html_e('Ages 0–4', 'll-tools-text-domain'); ?></option>
        <option value="5-9" <?php selected($range, '5-9'); ?>><?php esc_html_e('Ages 5–9', 'll-tools-text-domain'); ?></option>
        <option value="10+" <?php selected($range, '10+'); ?>><?php esc_html_e('Ages 10+', 'll-tools-text-domain'); ?></option>
    </select>
    <?php
}

function ll_tools_family_render_child_age(array $child): void {
    ?>
    <label><span data-family-age-name><?php echo esc_html($child['name']); ?></span>
        <?php ll_tools_family_render_age_select($child['ageRange'] ?? LL_TOOLS_FAMILY_DEFAULT_CHILD_AGE_RANGE, (int) $child['id']); ?>
    </label>
    <?php
}

function ll_tools_family_render_return_icon(): void {
    ?>
    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="15" cy="7" r="3.25"/><path d="M9 20v-1a6 6 0 0 1 12 0v1M7 7l-4 4 4 4m-4-4h7"/></svg>
    <?php
}

function ll_tools_family_render_avatar_picker(int $user_id, array $choices, string $preview_initial = ''): void {
    ?>
    <details class="ll-family__action ll-family-avatar-picker<?php if ($preview_initial !== '') echo ' ll-family-avatar-picker--with-initial'; ?>">
        <summary>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8" cy="8" r="1.5"/><path d="m4 18 5-5 3 3 4-6 5 7"/></svg>
            <span class="ll-family__control-label"><?php esc_html_e('Change picture', 'll-tools-text-domain'); ?></span>
        </summary>
        <form method="post" data-family-form="avatar" data-family-avatar-user="<?php echo esc_attr((string) $user_id); ?>">
            <fieldset class="ll-family-avatar-picker__choices" aria-label="<?php esc_attr_e('Change picture', 'll-tools-text-domain'); ?>">
                <?php foreach ($choices as $choice) : ?>
                    <?php $is_default = $choice['value'] === 'default'; ?>
                    <label class="ll-family-avatar-choice<?php if ($is_default) echo ' ll-family-avatar-choice--default'; ?>" title="<?php echo esc_attr($choice['label']); ?>">
                        <input type="radio" name="avatar" value="<?php echo esc_attr($choice['value']); ?>" aria-label="<?php echo esc_attr($choice['label']); ?>" <?php checked($choice['selected']); ?> <?php disabled(!$choice['available']); ?>>
                        <span class="ll-family-avatar-choice__picture" aria-hidden="true">
                            <span class="ll-family-photo-frame">
                                <?php if ($is_default) ll_tools_family_render_avatar_silhouette(); ?>
                                <span data-family-choice-symbol><?php echo esc_html($choice['url'] === '' ? $choice['symbol'] : ''); ?></span>
                                <?php if ($choice['url'] !== '') : ?><img src="<?php echo esc_url($choice['url']); ?>" style="<?php echo esc_attr(ll_tools_family_avatar_crop_style($choice)); ?>" width="44" height="44" alt="" loading="lazy" decoding="async"><?php endif; ?>
                            </span>
                            <?php if ($preview_initial !== '') : ?><span class="ll-account-menu__initial"><?php echo esc_html($preview_initial); ?></span><?php endif; ?>
                        </span>
                        <?php if ($is_default) : ?><span aria-hidden="true"><?php echo esc_html($choice['label']); ?></span><?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <button type="submit" data-family-avatar-retry hidden>
                <svg class="ll-family__pictorial-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20 4v5h-5M20 9a8 8 0 1 0 .2 6"/></svg>
                <span class="ll-family__control-label"><?php esc_html_e('Try again', 'll-tools-text-domain'); ?></span>
            </button>
        </form>
    </details>
    <?php
}

function ll_tools_family_render_profile_actions(array $context): void {
    $switch = $context['switch'];
    $choices = $context['avatarChoices'] ?? [];
    ?>
    <div class="ll-family" data-family-menu data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
        data-nonce="<?php echo esc_attr(wp_create_nonce('ll_tools_family_switch')); ?>"
        data-error="<?php esc_attr_e('Please try again.', 'll-tools-text-domain'); ?>"
        data-added="<?php esc_attr_e('Child profile added.', 'll-tools-text-domain'); ?>"
        data-avatar-saved="<?php esc_attr_e('Picture saved.', 'll-tools-text-domain'); ?>"
        data-age-saved="<?php esc_attr_e('Age range saved.', 'll-tools-text-domain'); ?>"
        data-saved="<?php esc_attr_e('Parent PIN saved.', 'll-tools-text-domain'); ?>"
        data-removed="<?php esc_attr_e('Parent PIN removed.', 'll-tools-text-domain'); ?>">
        <?php echo ll_tools_login_window_locale_fields_markup(); // Already escaped by the locale helper. ?>
        <?php if (!$context['isChild'] && $choices) ll_tools_family_render_avatar_picker($context['avatar']['id'], $choices, $context['avatar']['initial']); ?>
        <?php if ($context['canManage']) : ?>
            <div class="ll-family__children" data-family-children <?php if (!$context['children']) echo 'hidden'; ?>>
                <h3 class="ll-family__heading"><?php esc_html_e('Switch profile', 'll-tools-text-domain'); ?></h3>
                <?php foreach ($context['children'] as $child) ll_tools_family_render_child_button($child); ?>
            </div>
            <template data-family-child-template><?php ll_tools_family_render_child_button(['id' => '', 'name' => '', 'initial' => '', 'avatarUrl' => '', 'avatarSymbol' => '']); ?></template>
            <details class="ll-family__action" data-family-age-settings <?php if (!$context['children']) echo 'hidden'; ?>>
                <summary><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h9m4 0h3M4 17h3m4 0h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/></svg>
                    <?php esc_html_e('Child age ranges', 'll-tools-text-domain'); ?></summary>
                <div class="ll-family__age-settings" data-family-age-list>
                    <?php foreach ($context['children'] as $child) ll_tools_family_render_child_age($child); ?>
                </div>
                <template data-family-age-template><?php ll_tools_family_render_child_age(['id' => 0, 'name' => '']); ?></template>
            </details>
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
                    <label><?php esc_html_e('Age range', 'll-tools-text-domain'); ?>
                        <?php ll_tools_family_render_age_select(LL_TOOLS_FAMILY_DEFAULT_CHILD_AGE_RANGE); ?>
                    </label>
                    <button type="submit"><?php esc_html_e('Add profile', 'll-tools-text-domain'); ?></button>
                </form>
            </details>
        <?php elseif (!empty($switch['canReturn'])) : ?>
            <details class="ll-family__action" data-family-return-with-pin <?php if (empty($switch['requiresPin'])) echo 'hidden'; ?>>
                <summary><?php ll_tools_family_render_return_icon(); ?><span class="ll-family__control-label"><?php esc_html_e('Back to parent profile', 'll-tools-text-domain'); ?></span></summary>
                <form method="post" data-family-form="return">
                    <label><span class="ll-family__control-label"><?php esc_html_e('Parent PIN', 'll-tools-text-domain'); ?></span>
                        <input name="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" minlength="4" maxlength="4" autocomplete="off" required>
                    </label>
                    <button type="submit">
                        <svg class="ll-family__pictorial-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m5 12 4 4L19 6"/></svg>
                        <span class="ll-family__control-label"><?php esc_html_e('Switch profile', 'll-tools-text-domain'); ?></span>
                    </button>
                </form>
            </details>
            <button type="button" class="ll-family__return" data-family-return <?php if (!empty($switch['requiresPin'])) echo 'hidden'; ?>><?php ll_tools_family_render_return_icon(); ?><span class="ll-family__control-label"><?php esc_html_e('Back to parent profile', 'll-tools-text-domain'); ?></span></button>
        <?php endif; ?>
        <?php if ($context['isChild']) : ?>
            <a class="ll-family__return" data-family-parent-signin data-ll-force-hard-nav="1" href="<?php echo esc_url(ll_tools_family_parent_signin_url()); ?>"<?php if (!empty($switch['canReturn'])) echo ' hidden'; ?>>
                <?php ll_tools_family_render_return_icon(); ?><span class="ll-family__control-label"><?php esc_html_e('Back to parent profile', 'll-tools-text-domain'); ?></span>
            </a>
        <?php endif; ?>
        <?php if ($context['isChild'] && $choices) ll_tools_family_render_avatar_picker($context['avatar']['id'], $choices); ?>
        <p data-family-status role="status" aria-live="polite"></p>
    </div>
    <?php
}
