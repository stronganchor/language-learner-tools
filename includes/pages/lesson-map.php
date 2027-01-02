<?php
defined('ABSPATH') || exit;

/** Two north-up, square maps. Coordinates in percent: feature x/y, callout x/y. */
function ll_tools_biblical_map_boards(): array {
    $base = LL_TOOLS_BASE_URL . 'media/lesson-maps/';
    return [
        [
            'image' => $base . 'nile.webp',
            'name' => __('From Egypt to Israel', 'll-tools-text-domain'),
            'places' => [
                ['הַיָּם הַגָּדוֹל', 40, 24, 33, 14],
                ['יִשְׂרָאֵל', 76.3, 23.8, 80, 12],
                ['מִצְרַיִם', 18.9, 61, 15.6, 47],
                ['הַיְאֹר', 26.7, 74, 15.6, 86],
                ['יָם־סוּף', 63, 89, 81, 81],
            ],
        ],
        [
            'image' => $base . 'jordan.webp',
            'name' => __('The Jordan Valley', 'll-tools-text-domain'),
            'places' => [
                ['יָם־כִּנֶרֶת', 56.5, 26.3, 79, 14],
                ['הַיָּרְדֵּן', 54.45, 43.8, 30, 36],
                ['עֵבֶר הַיַּרְדֵּן', 63.1, 47.4, 81, 55],
                ['יְרוּשָׁלִַם', 45, 61.6, 22, 64],
                ['יָם הַמֶּלַח', 52.5, 69.3, 64, 87],
            ],
        ],
    ];
}

function ll_tools_lesson_map_options(int $lesson, int $level = 0): array {
    $return_url = get_permalink($lesson);
    if ($level > 0 && get_post_type($lesson) === 'll_vocab_lesson') {
        $course = get_term((int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true), 'wordset');
        if ($course instanceof WP_Term) {
            $return_url = ll_tools_get_wordset_page_view_url($course) . '#ll-level-' . $level;
        }
    }
    return [
        'boards' => ll_tools_biblical_map_boards(),
        'returnUrl' => $return_url,
        'text' => [
            'title' => __('Label the map', 'll-tools-text-domain'),
            'close' => __('Back to lesson', 'll-tools-text-domain'),
            'how' => __('Tap a Hebrew label, then its spot on the map. You can also drag it.', 'll-tools-text-domain'),
            'choose' => __('Choose a label', 'll-tools-text-domain'),
            'place' => __('Choose a spot', 'll-tools-text-domain'),
            'miss' => __('Try another spot', 'll-tools-text-domain'),
            'correct' => __('Correct!', 'll-tools-text-domain'),
            'finish' => __('Both maps complete!', 'll-tools-text-domain'),
            'next' => __('Next map', 'll-tools-text-domain'),
            'again' => __('Play again', 'll-tools-text-domain'),
            'retry' => __('Try again', 'll-tools-text-domain'),
            'error' => __('The map could not load.', 'll-tools-text-domain'),
            'done' => __('Map complete!', 'll-tools-text-domain'),
            'spot' => __('Spot', 'll-tools-text-domain'),
            'hint' => __('Show a hint', 'll-tools-text-domain'),
            'credits' => __('Map credits', 'll-tools-text-domain'),
            'first' => __('Correct on the first try', 'll-tools-text-domain'),
            'overview' => __('Review maps', 'll-tools-text-domain'),
        ],
    ];
}

function ll_tools_lesson_map_page(int $lesson, int $level = 0): void {
    $data = ll_tools_lesson_map_options($lesson, $level);
    ll_enqueue_asset_by_timestamp('/css/lesson-map.css', 'll-lesson-map-style');
    ll_enqueue_asset_by_timestamp('/js/lesson-map.js', 'll-lesson-map');
    wp_localize_script('ll-lesson-map', 'LLLessonMap', $data);
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo('charset'); ?>">
        <meta name="robots" content="noindex,nofollow">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <title><?php echo esc_html($data['text']['title']); ?></title>
        <?php wp_print_styles(['ll-lesson-map-style']); ?>
    </head>
    <body class="ll-map-page">
        <main id="ll-lesson-map" dir="ltr">
            <a href="<?php echo esc_url($data['returnUrl']); ?>"><?php echo esc_html($data['text']['close']); ?></a>
        </main>
        <?php wp_print_scripts(['ll-lesson-map']); ?>
    </body>
    </html>
    <?php
}
