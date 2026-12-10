<?php

if (!defined('ABSPATH')) {
    exit;
}

function ll_tools_render_wordset_audio_processor(int $wordset_id): string {
    if (!ll_audio_processor_can_access_wordset($wordset_id)) {
        return '';
    }

    $tabs = [
        'queue' => __('Queue', 'll-tools-text-domain'),
        'duplicates' => __('Duplicates', 'll-tools-text-domain'),
        'reprocess' => __('Reprocess', 'll-tools-text-domain'),
    ];
    $requested_tab = isset($_GET['ll_ap_tab']) && is_string($_GET['ll_ap_tab'])
        ? sanitize_key(wp_unslash($_GET['ll_ap_tab']))
        : '';
    $active_tab = isset($tabs[$requested_tab]) ? $requested_tab : 'queue';
    $active_page = isset($_GET['ll_ap_page']) && is_string($_GET['ll_ap_page'])
        ? max(1, (int) wp_unslash($_GET['ll_ap_page']))
        : 1;
    $active_cursor = isset($_GET['ll_ap_cursor']) && is_string($_GET['ll_ap_cursor']) && strlen($_GET['ll_ap_cursor']) <= 512
        ? sanitize_text_field(wp_unslash($_GET['ll_ap_cursor']))
        : '';

    $options = [
        'trim' => __('Trim silence from start and end', 'll-tools-text-domain'),
        'noise' => __('Apply noise reduction', 'll-tools-text-domain'),
        'loudness' => __('Normalize loudness', 'll-tools-text-domain'),
    ];

    ob_start();
    ?>
    <section class="ll-audio-processor-wrap ll-audio-processor-frontend" aria-busy="false">
        <div
            class="ll-audio-processor-tabs"
            role="tablist"
            aria-label="<?php esc_attr_e('Recordings', 'll-tools-text-domain'); ?>"
            data-initial-tab="<?php echo esc_attr($active_tab); ?>"
            data-auto-select-work="<?php echo $requested_tab === '' ? 'true' : 'false'; ?>"
        >
            <?php foreach ($tabs as $tab => $label) : ?>
                <?php $is_active = $active_tab === $tab; ?>
                <button
                    type="button"
                    class="ll-audio-processor-tab<?php echo $is_active ? ' is-active' : ''; ?>"
                    data-tab="<?php echo esc_attr($tab); ?>"
                    role="tab"
                    aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>"
                    aria-controls="ll-recordings-<?php echo esc_attr($tab); ?>"
                >
                    <span class="ll-tab-label"><?php echo esc_html($label); ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <details class="ll-audio-processor-frontend__options">
            <summary><?php esc_html_e('Processing Options', 'll-tools-text-domain'); ?></summary>
            <div class="ll-processing-options">
                <?php foreach ($options as $option => $label) : ?>
                    <label>
                        <input type="checkbox" id="ll-enable-<?php echo esc_attr($option); ?>" checked>
                        <span><?php echo esc_html($label); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </details>

        <div id="ll-processor-status" class="ll-processor-status" style="display:none;">
            <div class="ll-progress-bar">
                <div class="ll-progress-fill" style="width: 0%"></div>
            </div>
            <p class="ll-status-text" role="status"><?php esc_html_e('Processing...', 'll-tools-text-domain'); ?></p>
        </div>
        <p id="ll-delete-status" class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true"></p>

        <?php foreach (array_keys($tabs) as $tab) : ?>
            <?php
            $is_active = $active_tab === $tab;
            ll_render_audio_processor_queue_panel($tab, $is_active, $is_active ? $active_page : 1, $is_active ? $active_cursor : '');
            ?>
        <?php endforeach; ?>

        <div id="ll-review-interface" class="ll-review-interface">
            <p id="ll-save-status" class="ll-review-save-status" role="status" aria-live="polite" aria-atomic="true"></p>
            <div id="ll-review-files-container"></div>
            <div class="ll-review-actions">
                <button type="button" id="ll-cancel-review" class="ll-btn-cancel"><?php esc_html_e('Back', 'll-tools-text-domain'); ?></button>
                <button type="button" id="ll-save-all" class="ll-btn-save-all"><?php esc_html_e('Save and continue', 'll-tools-text-domain'); ?></button>
            </div>
        </div>
    </section>
    <?php
    return (string) ob_get_clean();
}
