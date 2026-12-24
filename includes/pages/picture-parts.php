<?php

if (!defined('WPINC')) { die; }

require_once __DIR__ . '/picture-parts-body.php';

function ll_tools_picture_parts_is_zazacaogren(): bool {
    return wp_parse_url(home_url('/'), PHP_URL_HOST) === 'zazacaogren.com';
}

function ll_tools_picture_parts_is_staff_preview_wordset(int $wordset_id): bool {
    return $wordset_id === 7970 && ll_tools_picture_parts_is_zazacaogren();
}

function ll_tools_picture_parts_staff_can_preview(int $wordset_id): bool {
    // The Bingöl tree and body pilots have ended. Do not fall back to the
    // English tree on this site, even for the course owner.
    return $wordset_id > 0 && !ll_tools_picture_parts_is_zazacaogren()
        && ll_tools_current_user_can_manage_wordset_content($wordset_id);
}

function ll_tools_picture_parts_is_available(int $wordset_id): bool {
    if (!ll_tools_picture_parts_staff_can_preview($wordset_id)) {
        return false;
    }
    $language = ll_tools_get_wordset_target_language([$wordset_id]);
    return $language === '' || ll_tools_resolve_language_code_from_label($language) === 'en';
}

function ll_tools_picture_parts_tree_view(): array {
    return [
        'id' => 'tree',
        'title' => __('Parts of a Tree', 'll-tools-text-domain'),
        'imageUrl' => LL_TOOLS_BASE_URL . 'media/picture-parts-tree.webp',
        'width' => 1536,
        'height' => 1024,
        // Vocabulary belongs to the scene's target language. Interface text uses the page locale.
        'regions' => [
            [
                'id' => 'leaves',
                'label' => 'Leaves',
                'wordId' => 3561,
                'recordingId' => 3563,
                'keyboardLabel' => __('Top of the picture', 'll-tools-text-domain'),
                'path' => trim((string) file_get_contents(LL_TOOLS_BASE_PATH . 'data/picture-parts-tree-leaves.svgpath')),
                'hitStroke' => 4,
            ],
            [
                'id' => 'branch',
                'label' => 'Branch',
                'wordId' => 7317,
                'recordingId' => 7318,
                'keyboardLabel' => __('Middle right of the picture', 'll-tools-text-domain'),
                'path' => 'M788 537 C829 484 887 456 924 417 C943 394 977 377 1008 365 C1035 352 1036 319 1054 295
                    C1077 269 1088 241 1086 209 L1104 188 C1104 218 1101 230 1110 230 C1141 221 1185 207 1218 193
                    L1265 183 L1230 199 C1176 218 1147 228 1125 241 C1091 278 1070 311 1052 345 C1088 328 1127 307 1164 309
                    L1203 294 L1235 279 L1249 280 C1227 295 1202 306 1184 315 C1222 323 1258 341 1286 360 L1255 348
                    C1220 335 1187 323 1164 323 C1119 332 1080 348 1049 372 C1017 400 973 405 946 453
                    C925 482 879 510 848 552 L817 593 L807 619 L790 601 Z',
            ],
            [
                'id' => 'trunk',
                'label' => 'Trunk',
                // Dictionary entry 25443 attests the standing trunk. There is no scoped recording.
                'zazakiLabel' => 'Sate',
                'keyboardLabel' => __('Center of the picture, above ground', 'll-tools-text-domain'),
                'path' => 'M662 542 C679 555 691 548 709 552 C743 567 765 563 787 549 L791 601 L809 619
                    C811 671 817 702 817 743 C822 775 837 798 858 821 L888 840 C847 840 818 828 795 816
                    C775 804 747 813 726 827 C694 850 653 851 610 848 L653 818 C676 803 686 782 691 759
                    C700 727 695 692 692 657 C687 611 675 581 662 542 Z',
            ],
            [
                'id' => 'roots',
                'label' => 'Roots',
                'wordId' => 3536,
                'recordingId' => 3538,
                'keyboardLabel' => __('Bottom of the picture, below ground', 'll-tools-text-domain'),
                'path' => 'M214 917 C290 886 331 869 408 870 C482 866 551 854 610 848 C653 851 694 850 726 827
                    C747 813 775 804 795 816 C819 828 846 840 888 840 C929 857 961 874 997 878
                    C1046 867 1082 867 1126 879 C1183 890 1237 906 1292 919 L1341 952 C1298 957 1253 939 1212 946
                    L1188 980 L1156 983 L1096 954 L1051 1002 L1009 998 L964 963 L931 949 L895 974 L856 956 L819 978
                    L782 962 L755 988 L725 966 L681 948 L640 999 L602 1007 L565 982 L511 991 L444 958 L411 978
                    L367 974 L324 949 L254 972 L208 961 L163 949 Z',
            ],
        ],
    ];
}

/** Resolve only the exact authored, published word and audio IDs. */
function ll_tools_picture_parts_load_zazaki_views(int $wordset_id, array $views): array {
    if (ll_tools_picture_parts_is_zazacaogren()) {
        return [];
    }
    $word_ids = [];
    $recording_ids = [];
    foreach ($views as $view) {
        foreach ($view['regions'] as $region) {
            if (!empty($region['wordId'])) {
                $word_ids[(int) $region['wordId']] = true;
            }
            if (!empty($region['recordingId'])) {
                $recording_ids[(int) $region['recordingId']] = true;
            }
        }
    }

    $words = [];
    foreach (ll_tools_busy_pictures_word_posts($wordset_id, array_keys($word_ids)) as $word) {
        $words[(int) $word->ID] = sanitize_text_field($word->post_title);
    }
    $recordings = [];
    if ($recording_ids) {
        $posts = get_posts([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'has_password' => false,
            'post__in' => array_keys($recording_ids),
            'posts_per_page' => count($recording_ids),
            'no_found_rows' => true,
        ]);
        foreach ($posts as $post) {
            $path = (string) get_post_meta($post->ID, 'audio_file_path', true);
            $recordings[(int) $post->ID] = [
                'wordId' => (int) $post->post_parent,
                'url' => $path === '' ? '' : esc_url_raw(ll_tools_resolve_audio_file_url($path), ['http', 'https']),
            ];
        }
    }

    $loaded = [];
    foreach ($views as $view) {
        $regions = [];
        foreach ($view['regions'] as $region) {
            $word_id = (int) ($region['wordId'] ?? 0);
            $label = $words[$word_id] ?? $region['zazakiLabel'] ?? '';
            if ($label === '' || $region['path'] === '') {
                continue;
            }
            $recording = $recordings[(int) ($region['recordingId'] ?? 0)] ?? null;
            $region['label'] = $label;
            if ($recording && $recording['wordId'] === $word_id && $recording['url'] !== '') {
                $region['audioUrl'] = $recording['url'];
            }
            unset($region['wordId'], $region['recordingId'], $region['zazakiLabel']);
            $regions[] = $region;
        }
        if ($regions) {
            $view['regions'] = $regions;
            $loaded[$view['id']] = $view;
        }
    }
    return $loaded;
}

function ll_tools_picture_parts_activities(int $wordset_id): array {
    static $activities_by_wordset = [];
    if (!ll_tools_picture_parts_is_available($wordset_id)) {
        return [];
    }
    if (isset($activities_by_wordset[$wordset_id])) {
        return $activities_by_wordset[$wordset_id];
    }

    $tree = ll_tools_picture_parts_tree_view();
    $tree_activity = [
        'title' => $tree['title'],
        'description' => __('Explore the picture and find each part of the tree.', 'll-tools-text-domain'),
        'views' => [$tree],
    ];
    if (!ll_tools_picture_parts_is_staff_preview_wordset($wordset_id)) {
        foreach ($tree['regions'] as &$region) {
            unset($region['wordId'], $region['recordingId'], $region['zazakiLabel']);
        }
        unset($region);
        $tree_activity['speechLang'] = 'en-US';
        $tree_activity['views'] = [$tree];
        return $activities_by_wordset[$wordset_id] = ['tree' => $tree_activity];
    }

    $body_views = ll_tools_picture_parts_body_views();
    $views = ll_tools_picture_parts_load_zazaki_views($wordset_id, [$tree, ...$body_views]);
    $activities = [];
    if (!empty($views['tree']) && count($views['tree']['regions']) >= 3) {
        $tree_activity['lang'] = 'zza';
        $tree_activity['views'] = [$views['tree']];
        $activities['tree'] = $tree_activity;
    }
    unset($views['tree']);
    if ($views) {
        $activities['body'] = [
            'title' => __('Body Parts', 'll-tools-text-domain'),
            'description' => __('Explore the body from head to toe.', 'll-tools-text-domain'),
            'lang' => 'zza',
            'views' => array_values($views),
        ];
    }
    return $activities_by_wordset[$wordset_id] = $activities;
}

function ll_tools_enqueue_picture_parts_assets(int $wordset_id): void {
    $script_handle = 'll-picture-parts-js';
    if (wp_script_is($script_handle, 'enqueued')) {
        return;
    }

    $activities = ll_tools_picture_parts_activities($wordset_id);
    if (!$activities) {
        return;
    }
    ll_enqueue_asset_by_timestamp('/css/picture-parts.css', 'll-picture-parts-css');
    ll_enqueue_asset_by_timestamp('/js/picture-parts.js', $script_handle, [], true);
    $config = [
        'activities' => $activities,
        'incorrectAudioUrl' => LL_TOOLS_BASE_URL . 'media/wrong-answer.mp3',
    ];
    $config['i18n'] = [
        'close' => __('Close', 'll-tools-text-domain'),
        'listen' => __('Listen', 'll-tools-text-domain'),
        'zoom' => __('Zoom picture', 'll-tools-text-domain'),
        'learnInstruction' => __('Tap a part to learn its name.', 'll-tools-text-domain'),
        'practiceInstruction' => __('Find this part', 'll-tools-text-domain'),
        'correct' => __('Correct!', 'll-tools-text-domain'),
        'retry' => __('Try again.', 'll-tools-text-domain'),
        'complete' => __('Practice complete!', 'll-tools-text-domain'),
        'replay' => __('Play again', 'll-tools-text-domain'),
        /* translators: 1: Number of parts found. 2: Number of parts in the picture. */
        'progress' => __('%1$d / %2$d', 'll-tools-text-domain'),
        /* translators: %d: Region number. */
        'regionLabel' => __('Picture region %d', 'll-tools-text-domain'),
        'imageError' => __('The picture could not load.', 'll-tools-text-domain'),
        'loadingImage' => __('Loading picture', 'll-tools-text-domain'),
        'views' => __('Picture views', 'll-tools-text-domain'),
        'retryImage' => __('Retry image', 'll-tools-text-domain'),
    ];
    wp_localize_script($script_handle, 'LLToolsPictureParts', $config);
}

function ll_tools_render_picture_parts_card(int $wordset_id): void {
    $activities = ll_tools_picture_parts_activities($wordset_id);
    foreach ($activities as $key => $activity) {
        $preview = $key === 'tree'
            ? ['imageUrl' => LL_TOOLS_BASE_URL . 'media/picture-parts-tree-thumbnail.webp', 'width' => 204, 'height' => 136]
            : $activity['views'][0];
        ?>
        <article class="ll-wordset-game-card" data-game-slug="picture-parts" data-ll-picture-parts-card="<?php echo esc_attr($key); ?>">
            <div class="ll-wordset-game-card__preview" aria-hidden="true">
                <img class="ll-wordset-game-card__thumbnail" src="<?php echo esc_url($preview['imageUrl']); ?>"
                    width="<?php echo (int) $preview['width']; ?>" height="<?php echo (int) $preview['height']; ?>"
                    loading="lazy" decoding="async" alt="">
            </div>
            <div class="ll-wordset-game-card__body">
                <h2 class="ll-wordset-game-card__title"><?php echo esc_html($activity['title']); ?></h2>
                <p class="ll-wordset-game-card__description"><?php echo esc_html($activity['description']); ?></p>
            </div>
            <div class="ll-wordset-game-card__actions">
                <button type="button" class="ll-wordset-game-card__launch" data-ll-picture-parts-launch="learn"
                    data-ll-picture-parts-activity="<?php echo esc_attr($key); ?>" aria-haspopup="dialog">
                    <?php esc_html_e('Learn', 'll-tools-text-domain'); ?>
                </button>
                <button type="button" class="ll-wordset-game-card__launch" data-ll-picture-parts-launch="practice"
                    data-ll-picture-parts-activity="<?php echo esc_attr($key); ?>" aria-haspopup="dialog">
                    <?php esc_html_e('Practice', 'll-tools-text-domain'); ?>
                </button>
            </div>
        </article>
        <?php
    }
    if ($activities) {
        echo '<dialog class="ll-picture-parts" data-ll-picture-parts-dialog></dialog>';
    }
}
