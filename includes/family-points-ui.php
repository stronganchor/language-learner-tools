<?php
if (!defined('ABSPATH')) exit;

/** Use the same shapes for the signed-in total and the scores alongside family names. */
function ll_tools_family_render_coin(): void {
    ?>
    <svg class="ll-family-points__coin" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <circle cx="12" cy="12" r="10" fill="#f8d571" stroke="#916723" stroke-width="1.45"/>
        <circle cx="12" cy="12" r="7.7" fill="none" stroke="#fff0b8" stroke-width="1.4"/>
        <path d="m12 6.7 1.55 3.25 3.56.49-2.58 2.52.63 3.55L12 14.83l-3.16 1.68.63-3.55-2.58-2.52 3.56-.49z" fill="#986319"/>
    </svg>
    <?php
}

/** A single template is used on first render and when a family member joins. */
function ll_tools_family_render_points_row(array $member, int $viewer_id, int $top_score = 1): void {
    $id = (int) ($member['id'] ?? 0);
    $url = (string) ($member['avatarUrl'] ?? '');
    $fallback = (string) ($member['avatarSymbol'] ?: $member['initial']);
    $points = (int) ($member['points'] ?? 0);
    ?>
    <li class="ll-family-points__row" data-family-points-member="<?php echo esc_attr((string) $id); ?>"<?php if ($id && $id === $viewer_id) : ?> aria-current="true"<?php endif; ?>>
        <span class="ll-family-points__rank" data-family-points-rank><?php echo esc_html(number_format_i18n((int) ($member['rank'] ?? 0))); ?></span>
        <span class="ll-family-avatar ll-family-points__avatar" data-family-points-badge="<?php echo esc_attr((string) $id); ?>" aria-hidden="true">
            <span class="ll-family-photo-frame">
                <span data-family-points-avatar-fallback><?php echo esc_html($url === '' ? $fallback : $member['initial']); ?></span>
                <?php if ($url !== '') : ?>
                    <img src="<?php echo esc_url($url); ?>" style="<?php echo esc_attr(ll_tools_family_avatar_crop_style(['crop' => $member['avatarCrop'] ?? []])); ?>" width="36" height="36" loading="lazy" alt="">
                <?php endif; ?>
            </span>
            <?php ll_tools_family_render_points_crown(!empty($member['leader'])); ?>
        </span>
        <span class="ll-family-points__name" data-family-points-name><?php echo esc_html((string) ($member['name'] ?? '')); ?></span>
        <span class="ll-family-points__score"><?php ll_tools_family_render_coin(); ?><span data-family-points-score><?php echo esc_html(number_format_i18n($points)); ?></span></span>
        <meter class="ll-family-points__meter" min="0" max="<?php echo max(1, $top_score); ?>" value="<?php echo $points; ?>" aria-hidden="true"></meter>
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
    ?>
    <details class="ll-family-points" data-family-points data-viewer="<?php echo esc_attr((string) $viewer_id); ?>"
        data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('ll_tools_family_switch')); ?>">
        <summary class="ll-family-points__trigger" title="<?php esc_attr_e('Family points', 'll-tools-text-domain'); ?>">
            <?php ll_tools_family_render_coin(); ?>
            <span class="ll-family-points__sr"><?php esc_html_e('Family points', 'll-tools-text-domain'); ?> </span>
            <span data-family-points-total><?php echo $points === null ? '–' : esc_html(number_format_i18n($points)); ?></span>
        </summary>
        <div class="ll-family-points__panel" data-family-points-panel>
            <div class="ll-family-points__heading">
                <strong><?php esc_html_e('Family points', 'll-tools-text-domain'); ?></strong>
                <span><?php esc_html_e('Last 30 days', 'll-tools-text-domain'); ?></span>
            </div>
            <ol class="ll-family-points__list" data-family-points-list role="list">
                <?php foreach ($rows as $row) { ll_tools_family_render_points_row($row, $viewer_id, (int) $rows[0]['points']); } ?>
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
