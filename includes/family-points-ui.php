<?php
if (!defined('ABSPATH')) exit;

/** Share one collectible coin across the profile button and standings. */
function ll_tools_family_render_coin(): void {
    ?>
    <img class="ll-family-points__coin" src="<?php echo esc_url(LL_TOOLS_BASE_URL . 'media/family-points-coin.svg'); ?>" width="24" height="24" alt="" aria-hidden="true" decoding="async">
    <?php
}

/** A single template is used on first render and when a family member joins. */
function ll_tools_family_render_points_row(array $member, int $viewer_id): void {
    $id = (int) ($member['id'] ?? 0);
    $url = (string) ($member['avatarUrl'] ?? '');
    $fallback = (string) ($member['avatarSymbol'] ?: $member['initial']);
    $points = (int) ($member['points'] ?? 0);
    ?>
    <li class="ll-family-points__row" data-family-points-member="<?php echo esc_attr((string) $id); ?>"<?php if ($id && $id === $viewer_id) : ?> aria-current="true"<?php endif; ?>>
        <span class="ll-family-points__rank" data-family-points-rank><?php echo esc_html(number_format_i18n((int) ($member['rank'] ?? 0))); ?></span>
        <span class="ll-family-points__score">
            <?php ll_tools_family_render_coin(); ?>
            <span data-family-points-score><?php echo esc_html(number_format_i18n($points)); ?></span>
        </span>
        <span class="ll-family-avatar ll-family-points__avatar" data-family-points-badge="<?php echo esc_attr((string) $id); ?>" aria-hidden="true">
            <span class="ll-family-photo-frame">
                <span data-family-points-avatar-fallback><?php echo esc_html($url === '' ? $fallback : $member['initial']); ?></span>
                <?php if ($url !== '') : ?>
                    <img src="<?php echo esc_url($url); ?>" style="<?php echo esc_attr(ll_tools_family_avatar_crop_style(['crop' => $member['avatarCrop'] ?? []])); ?>" width="36" height="36" loading="lazy" alt="">
                <?php endif; ?>
            </span>
            <?php ll_tools_family_render_points_crown(!empty($member['leader'])); ?>
        </span>
        <span class="ll-family-points__name" data-family-points-name dir="auto"><?php echo esc_html((string) ($member['name'] ?? '')); ?></span>
    </li>
    <?php
}

/** Output a private, initially usable standings disclosure next to the active profile. */
function ll_tools_family_render_points(int $viewer_id): void {
    if ($viewer_id <= 0 || $viewer_id !== get_current_user_id()) {
        return;
    }
    $standings = ll_tools_family_points_initial_standings($viewer_id);
    if ($standings === []) {
        return;
    }
    $failed = is_wp_error($standings);
    $rows = $failed ? [] : $standings;
    $points = null;
    foreach ($rows as $row) {
        if ((int) $row['id'] === $viewer_id) {
            $points = (int) $row['points'];
            break;
        }
    }
    ll_enqueue_asset_by_timestamp('/css/family-points.css', 'll-tools-family-points-css', ['ll-tools-family-profiles-css']);
    ll_enqueue_asset_by_timestamp('/js/family-points.js', 'll-tools-family-points-js', ['jquery'], true);
    $animate_points = !ll_tools_is_young_child_profile($viewer_id);
    $points_text = $points === null ? '–' : number_format_i18n($points);
    ?>
    <details class="ll-family-points" data-family-points data-viewer="<?php echo esc_attr((string) $viewer_id); ?>"
        <?php if ($animate_points) : ?>data-family-points-animate="<?php echo (int) get_current_blog_id(); ?>"<?php endif; ?>
        data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('ll_tools_family_switch')); ?>">
        <summary class="ll-family-points__trigger" title="<?php esc_attr_e('Family points', 'll-tools-text-domain'); ?>">
            <?php ll_tools_family_render_coin(); ?>
            <span class="ll-family-points__sr"><?php esc_html_e('Family points', 'll-tools-text-domain'); ?> </span>
            <?php if ($animate_points) : ?><span class="ll-family-points__counter" data-family-points-reserve="<?php echo esc_attr($points_text); ?>"><?php endif; ?>
            <span data-family-points-total<?php if ($points !== null) : ?> data-family-points-value="<?php echo $points; ?>"<?php endif; ?>><?php echo esc_html($points_text); ?></span>
            <?php if ($animate_points) : ?></span><?php endif; ?>
        </summary>
        <div class="ll-family-points__panel" data-family-points-panel>
            <?php echo ll_tools_login_window_locale_fields_markup(); // Already escaped by the locale helper. ?>
            <div class="ll-family-points__heading">
                <strong><?php esc_html_e('Family points', 'll-tools-text-domain'); ?></strong>
                <span><?php esc_html_e('Last 30 days', 'll-tools-text-domain'); ?></span>
            </div>
            <ol class="ll-family-points__list" data-family-points-list role="list">
                <?php foreach ($rows as $row) { ll_tools_family_render_points_row($row, $viewer_id); } ?>
            </ol>
            <template data-family-points-row-template><?php ll_tools_family_render_points_row(['initial' => '', 'avatarSymbol' => ''], $viewer_id); ?></template>
            <div class="ll-family-points__status" data-family-points-status <?php if (!$failed) echo 'hidden'; ?>>
                <span role="status"><?php esc_html_e('Points are temporarily unavailable.', 'll-tools-text-domain'); ?></span>
                <button type="button" data-family-points-retry>
                    <svg class="ll-family__pictorial-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20 4v5h-5M20 9a8 8 0 1 0 .2 6"/></svg>
                    <span class="ll-family__control-label"><?php esc_html_e('Try again', 'll-tools-text-domain'); ?></span>
                </button>
            </div>
        </div>
    </details>
    <?php
}
