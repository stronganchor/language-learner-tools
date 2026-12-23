<?php

if (!defined('ABSPATH')) {
    exit;
}

function ll_tools_render_wordset_audio_processor(int $wordset_id, string $close_url): string {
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
    $pending_total = ll_audio_processor_wordset_pending_total($wordset_id);
    $active_page = isset($_GET['ll_ap_page']) && is_string($_GET['ll_ap_page'])
        ? max(1, (int) wp_unslash($_GET['ll_ap_page']))
        : 1;
    $active_cursor = isset($_GET['ll_ap_cursor']) && is_string($_GET['ll_ap_cursor']) && strlen($_GET['ll_ap_cursor']) <= 512
        ? sanitize_text_field(wp_unslash($_GET['ll_ap_cursor']))
        : '';

    ob_start();
    ?>
    <dialog
        id="ll-audio-processor-dialog"
        class="ll-audio-processor-wrap ll-audio-processor-frontend"
        data-active-tab="<?php echo esc_attr($active_tab); ?>"
        <?php if ($pending_total !== null) : ?>data-pending-total="<?php echo esc_attr((string) $pending_total); ?>"<?php endif; ?>
        aria-labelledby="ll-audio-processor-title"
        aria-busy="false"
    >
        <div class="ll-audio-processor-frontend__layout">
            <header class="ll-audio-processor-frontend__header">
                <h2 id="ll-audio-processor-title" tabindex="-1" autofocus><?php esc_html_e('Audio Processor', 'll-tools-text-domain'); ?></h2>
                <a
                    class="ll-audio-processor-frontend__close"
                    data-ll-audio-processor-close
                    href="<?php echo esc_url($close_url); ?>"
                    aria-label="<?php esc_attr_e('Close', 'll-tools-text-domain'); ?>"
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                        <path d="m7 7 10 10M17 7 7 17" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </a>
            </header>
            <div class="ll-audio-processor-frontend__tools">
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

            </div>

            <div class="ll-audio-processor-frontend__body">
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
                        <button type="button" id="ll-save-all" class="ll-btn-save-all">
                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" aria-hidden="true" focusable="false">
                                <path d="m4 12 5 5L20 6" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                            <?php esc_html_e('Approve', 'll-tools-text-domain'); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </dialog>
    <?php
    return (string) ob_get_clean();
}
