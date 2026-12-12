<?php

if (!defined('WPINC')) { die; }

function ll_tools_picture_parts_is_available(int $wordset_id): bool {
    $language = ll_tools_get_wordset_target_language([$wordset_id]);
    return $language === '' || ll_tools_resolve_language_code_from_label($language) === 'en';
}

function ll_tools_picture_parts_title(): string {
    return __('Parts of a Tree', 'll-tools-text-domain');
}

function ll_tools_picture_parts_image_url(): string {
    return LL_TOOLS_BASE_URL . 'media/picture-parts-tree.webp';
}

function ll_tools_picture_parts_scene(): array {
    return [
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
                'path' => 'M39 282 L62 266 L93 261 L84 240 L50 245 L45 217 L65 194 L105 181 L95 151 L119 134 L147 137 L140 109 L174 95 L207 102 L214 79 L199 56 L229 33 L258 34 L287 22 L321 38 L334 74 L354 56 L386 63 L402 38 L444 37 L470 55 L477 86 L509 91 L528 118 L517 147 L548 165 L541 197 L517 220 L537 244 L511 274 L490 270 L510 302 L497 342 L517 355 L493 380 L445 391 L416 408 L398 397 L376 421 L350 418 L315 441 L283 419 L249 448 L216 443 L204 415 L169 421 L154 397 L129 419 L106 408 L91 431 L67 420 L41 435 L26 416 L31 377 L56 353 L24 353 L29 324 L17 310 Z',
            ],
            [
                'id' => 'apple',
                'label' => 'Apple',
                'keyboardLabel' => __('Upper right of the picture', 'll-tools-text-domain'),
                'path' => 'M1125 145 C1100 123 1071 132 1055 156 C1036 185 1048 220 1072 249 C1090 273 1108 270 1125 266 C1142 274 1163 266 1176 250 C1197 224 1209 190 1193 160 C1177 133 1149 127 1125 145 Z',
            ],
            [
                'id' => 'branch',
                'label' => 'Branch',
                'keyboardLabel' => __('Middle right of the picture', 'll-tools-text-domain'),
                'path' => 'M818 480 C875 444 951 428 1010 413 C1052 397 1091 371 1118 345 C1151 309 1171 273 1204 251 L1193 278 C1174 313 1160 337 1140 359 C1182 357 1224 374 1252 372 C1290 358 1330 334 1381 321 L1406 320 C1369 336 1334 353 1296 371 L1268 387 C1302 406 1329 417 1361 433 L1342 432 C1304 421 1275 409 1247 399 C1204 399 1163 388 1122 397 C1089 421 1047 449 1009 462 C943 486 894 491 848 546 L837 568 L816 531 Z',
            ],
            [
                'id' => 'trunk',
                'label' => 'Trunk',
                'keyboardLabel' => __('Center of the picture, above ground', 'll-tools-text-domain'),
                'path' => 'M632 456 C675 481 697 491 731 476 C767 463 786 446 815 453 C821 486 812 518 836 562 C844 591 836 626 845 655 C858 685 850 711 876 740 L908 777 C865 780 820 769 784 756 C762 745 745 746 711 763 C681 779 613 786 567 783 L600 744 C630 704 631 659 636 630 C641 596 648 568 633 537 L616 503 Z',
            ],
            [
                'id' => 'roots',
                'label' => 'Roots',
                'keyboardLabel' => __('Bottom of the picture, below ground', 'll-tools-text-domain'),
                'path' => 'M149 889 L207 852 L295 842 L350 815 L463 799 L567 783 C630 782 670 774 711 763 C746 746 764 745 784 756 C826 771 858 779 908 777 L1041 801 L1141 808 L1228 837 L1293 858 L1333 902 L1336 944 L1288 935 L1205 912 L1169 970 L1127 965 L1067 943 L1024 1008 L983 990 L937 945 L890 968 L852 1005 L804 982 L765 1007 L726 992 L674 951 L633 1006 L589 997 L518 953 L475 994 L431 977 L406 935 L354 941 L302 985 L267 961 L234 931 L181 953 L138 955 Z',
            ],
        ],
    ];
}

function ll_tools_enqueue_picture_parts_assets(): void {
    $script_handle = 'll-picture-parts-js';
    if (wp_script_is($script_handle, 'enqueued')) {
        return;
    }

    ll_enqueue_asset_by_timestamp('/css/picture-parts.css', 'll-picture-parts-css');
    ll_enqueue_asset_by_timestamp('/js/picture-parts.js', $script_handle, [], true);
    $config = ll_tools_picture_parts_scene();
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
        'loading' => __('Loading…', 'll-tools-text-domain'),
        'retryImage' => __('Retry', 'll-tools-text-domain'),
    ];
    wp_localize_script($script_handle, 'LLToolsPictureParts', $config);
}

function ll_tools_render_picture_parts_card(): void {
    ?>
    <article class="ll-wordset-game-card" data-game-slug="picture-parts">
        <div class="ll-wordset-game-card__icon" aria-hidden="true">
            <img
                class="ll-wordset-game-card__thumbnail"
                src="<?php echo esc_url(LL_TOOLS_BASE_URL . 'media/picture-parts-tree-thumbnail.webp'); ?>"
                width="68" height="68" loading="lazy" decoding="async" alt="">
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
