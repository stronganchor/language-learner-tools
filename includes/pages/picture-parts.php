<?php

if (!defined('WPINC')) { die; }

function ll_tools_picture_parts_is_zazacaogren(): bool {
    return wp_parse_url(home_url('/'), PHP_URL_HOST) === 'zazacaogren.com';
}

function ll_tools_picture_parts_is_available(int $wordset_id): bool {
    if (ll_tools_picture_parts_is_zazacaogren()) {
        return $wordset_id === 7970 && count(ll_tools_picture_parts_zazaki_words($wordset_id)) >= 3;
    }

    $language = ll_tools_get_wordset_target_language([$wordset_id]);
    return $language === '' || ll_tools_resolve_language_code_from_label($language) === 'en';
}

function ll_tools_picture_parts_zazaki_words(int $wordset_id): array {
    static $by_wordset = [];
    if (isset($by_wordset[$wordset_id])) {
        return $by_wordset[$wordset_id];
    }

    // Existing Bingöl Merkez words with native Isolation recordings.
    $word_ids = ['leaves' => 3561, 'branch' => 7317, 'bark' => 3427, 'roots' => 3536];
    $posts = ll_tools_busy_pictures_word_posts($wordset_id, array_values($word_ids));
    $words = ll_tools_busy_pictures_words($posts, []);
    $regions = [];
    foreach ($word_ids as $region_id => $word_id) {
        if (isset($words[$word_id])) {
            $regions[$region_id] = $words[$word_id];
        }
    }
    return $by_wordset[$wordset_id] = $regions;
}

function ll_tools_picture_parts_title(): string {
    return __('Parts of a Tree', 'll-tools-text-domain');
}

function ll_tools_picture_parts_image_url(): string {
    return LL_TOOLS_BASE_URL . 'media/picture-parts-tree.webp';
}

function ll_tools_picture_parts_scene(int $wordset_id): array {
    $scene = [
        'title' => ll_tools_picture_parts_title(),
        'imageUrl' => ll_tools_picture_parts_image_url(),
        'width' => 1536,
        'height' => 1024,
        'speechLang' => 'en-US',
        // Vocabulary belongs to the scene's target language. Interface text uses the page locale.
        'regions' => [
            [
                'id' => 'leaves',
                'label' => 'Leaves',
                'keyboardLabel' => __('Upper left of the picture', 'll-tools-text-domain'),
                'path' => 'M51 258 L101 221 L126 238 L157 212 L188 202 L204 177 L168 174 L189 143 L149 137 L165 111 L118 119
                    L146 82 L171 72 L179 52 L229 39 L244 24 L270 29 L292 15 L327 19 L352 34 L375 29 L389 57
                    L414 46 L414 29 L457 23 L476 41 L499 21 L526 26 L554 51 L583 39 L607 63 L592 88 L624 101
                    L612 132 L639 152 L616 179 L600 175 L575 211 L558 213 L567 246 L542 273 L511 269 L500 298
                    L463 297 L476 321 L455 344 L425 338 L401 365 L372 356 L372 394 L341 409 L325 391 L303 421
                    L270 409 L244 428 L223 402 L184 416 L173 388 L146 410 L119 389 L135 357 L82 380 L102 344
                    L143 315 L170 279 L134 295 L111 282 L78 297 L57 285 L31 305 Z',
            ],
            [
                'id' => 'branch',
                'label' => 'Branch',
                'keyboardLabel' => __('Middle right of the picture', 'll-tools-text-domain'),
                'path' => 'M788 537 C829 484 887 456 924 417 C943 394 977 377 1008 365 C1035 352 1036 319 1054 295
                    C1077 269 1088 241 1086 209 L1104 188 C1104 218 1101 230 1110 230 C1141 221 1185 207 1218 193
                    L1265 183 L1230 199 C1176 218 1147 228 1125 241 C1091 278 1070 311 1052 345 C1088 328 1127 307 1164 309
                    L1203 294 L1235 279 L1249 280 C1227 295 1202 306 1184 315 C1222 323 1258 341 1286 360 L1255 348
                    C1220 335 1187 323 1164 323 C1119 332 1080 348 1049 372 C1017 400 973 405 946 453
                    C925 482 879 510 848 552 L817 593 L807 619 L790 601 Z',
            ],
            [
                'id' => 'bark',
                'label' => 'Bark',
                'keyboardLabel' => __('Center of the picture, above ground', 'll-tools-text-domain'),
                'path' => 'M662 542 C679 555 691 548 709 552 C743 567 765 563 787 549 L791 601 L809 619
                    C811 671 817 702 817 743 C822 775 837 798 858 821 L888 840 C847 840 818 828 795 816
                    C775 804 747 813 726 827 C694 850 653 851 610 848 L653 818 C676 803 686 782 691 759
                    C700 727 695 692 692 657 C687 611 675 581 662 542 Z',
            ],
            [
                'id' => 'roots',
                'label' => 'Roots',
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

    if (ll_tools_picture_parts_is_zazacaogren()) {
        $words = ll_tools_picture_parts_zazaki_words($wordset_id);
        $scene['lang'] = 'zza';
        unset($scene['speechLang']);
        $regions = [];
        foreach ($scene['regions'] as $region) {
            $word = $words[$region['id']] ?? null;
            if ($word !== null) {
                $region['label'] = $word['label'];
                $region['audioUrl'] = $word['audioUrl'];
                $regions[] = $region;
            }
        }
        $scene['regions'] = $regions;
    }

    return $scene;
}

function ll_tools_enqueue_picture_parts_assets(int $wordset_id): void {
    $script_handle = 'll-picture-parts-js';
    if (wp_script_is($script_handle, 'enqueued')) {
        return;
    }

    ll_enqueue_asset_by_timestamp('/css/picture-parts.css', 'll-picture-parts-css');
    ll_enqueue_asset_by_timestamp('/js/picture-parts.js', $script_handle, [], true);
    $config = ll_tools_picture_parts_scene($wordset_id);
    $config['i18n'] = [
        'close' => __('Close', 'll-tools-text-domain'),
        'listen' => __('Listen', 'll-tools-text-domain'),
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
    ];
    wp_localize_script($script_handle, 'LLToolsPictureParts', $config);
}

function ll_tools_render_picture_parts_card(): void {
    ?>
    <article class="ll-wordset-game-card" data-game-slug="picture-parts">
        <div class="ll-wordset-game-card__preview" aria-hidden="true">
            <img
                class="ll-wordset-game-card__thumbnail"
                src="<?php echo esc_url(ll_tools_picture_parts_image_url()); ?>"
                width="1536" height="1024" loading="lazy" decoding="async" alt="">
        </div>
        <div class="ll-wordset-game-card__body">
            <h2 class="ll-wordset-game-card__title"><?php echo esc_html(ll_tools_picture_parts_title()); ?></h2>
            <p class="ll-wordset-game-card__description"><?php esc_html_e('Explore the picture and find each part of the tree.', 'll-tools-text-domain'); ?></p>
        </div>
        <div class="ll-wordset-game-card__actions">
            <button type="button" class="ll-wordset-game-card__launch" data-ll-picture-parts-launch="learn" aria-haspopup="dialog">
                <?php esc_html_e('Learn', 'll-tools-text-domain'); ?>
            </button>
            <button type="button" class="ll-wordset-game-card__launch" data-ll-picture-parts-launch="practice" aria-haspopup="dialog">
                <?php esc_html_e('Practice', 'll-tools-text-domain'); ?>
            </button>
        </div>
    </article>
    <?php
}

function ll_tools_render_picture_parts_activity(): void {
    echo '<dialog class="ll-picture-parts" data-ll-picture-parts-dialog></dialog>';
}
