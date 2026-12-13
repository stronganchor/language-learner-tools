<?php
defined('ABSPATH') || exit;

/** The private Bingöl preview belongs to one account, including on sites with multiple administrators. */
function ll_tools_game_demos_allowed(WP_Term $term): bool {
    return $term->taxonomy === 'wordset' && (int) $term->term_id === 7970 && $term->slug === 'bingol-merkez'
        && get_current_user_id() === 2 && wp_parse_url(home_url('/'), PHP_URL_HOST) === 'zazacaogren.com'
        && ll_tools_current_user_can_manage_wordset_content($term) && ll_tools_user_can_view_wordset($term)
        && !ll_tools_is_restricted_child_profile();
}

/** A reviewed question can provide an idle hint only with an unambiguous agreement word. */
function ll_tools_game_demo_question(array $question, string $gender): string {
    $text = (string) ($question['text'] ?? '');
    if (empty($question['url']) || !preg_match_all('/(?<![\p{L}\p{M}\p{N}_])(?:ho|ha)(?![\p{L}\p{M}\p{N}_])/iu', $text, $matches)) {
        return '';
    }
    $cues = array_unique(array_map('strtolower', $matches[0]));
    $expected = ['masculine' => 'ho', 'feminine' => 'ha'][$gender] ?? '';
    return $cues === [$expected] ? $question['url'] : '';
}

/** Keep the real isolation and introduction for the same word. Never substitute a question. */
function ll_tools_game_demo_word(array $word, string $gender, array $recordings): array {
    $isolation = $recordings['isolation']['url'] ?? '';
    $intro = $recordings['introduction']['url'] ?? '';
    if (!in_array($gender, ['masculine', 'feminine'], true) || !$isolation || !$intro || $intro === $isolation
        || empty($word['image']) || !empty($word['is_prompt_card_support_only'])
        || !in_array(strtolower(trim($word['grammatical_plurality'] ?? '')), ['', 'singular', 'sg', 'tekil'], true)) {
        return [];
    }
    foreach ($word['audio_files'] ?? [] as $clip) {
        if ($clip['recording_type'] !== 'isolation' || $clip['url'] !== $isolation) {
            continue;
        }
        return [
            'label' => $recordings['isolation']['text'] ?: $word['title'],
            'gender' => $gender,
            'audio' => $isolation,
            'intro' => $intro,
            'question' => ll_tools_game_demo_question($recordings['question'] ?? [], $gender),
            'audio_files' => [array_intersect_key($clip, array_flip([
                'url', 'recording_type', 'recording_text', 'option_blocked_ids', 'option_blocked_image_keys',
            ]))],
        ] + array_intersect_key($word, array_flip([
            'id', 'title', 'translation', 'image', 'image_attachment_id', 'similar_word_id',
            'option_blocked_ids', 'option_blocked_ids_by_recording_type', 'option_blocked_image_keys',
            'option_image_keys', 'option_image_hash', 'option_image_hash_threshold',
            'option_image_source_word_id', 'option_similar_image_allowed_ids',
        ]));
    }
    return [];
}

/**
 * Some older recordings are WAV data saved as .mp3. WebKit rejects them
 * when served as audio/mpeg. Keep the originals and serve a byte-identical
 * .wav from the local uploads cache, with native HTTP range support.
 */
function ll_tools_game_demo_audio_url(string $url, array $uploads): string {
    if (empty($uploads['baseurl']) || empty($uploads['basedir']) || !empty($uploads['error'])) {
        return $url;
    }
    $base = trailingslashit($uploads['baseurl']);
    $clean = explode('?', $url, 2)[0];
    if (strpos($clean, $base) !== 0 || !preg_match('/\.mp3$/i', $clean)) {
        return $url;
    }
    $root = realpath($uploads['basedir']);
    $file = $root ? realpath($root . '/' . rawurldecode(substr($clean, strlen($base)))) : false;
    if (!$file || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($file) || !is_readable($file)) {
        return $url;
    }
    $size = filesize($file);
    if ($size < 44 || $size > 2 * MB_IN_BYTES) {
        return $url;
    }
    $header = file_get_contents($file, false, null, 0, 12);
    if (substr($header, 0, 4) !== 'RIFF' || substr($header, 8, 4) !== 'WAVE') {
        return $url;
    }
    $folder = 'll-tools-game-audio';
    $dir = $root . '/' . $folder;
    $name = hash('sha256', $file . '|' . filemtime($file) . '|' . $size) . '.wav';
    $cache = $dir . '/' . $name;
    if (is_link($dir) || is_link($cache)) {
        return $url;
    }
    if (!is_file($cache) || filesize($cache) !== $size) {
        if (!wp_mkdir_p($dir) || !wp_is_writable($dir)) {
            return $url;
        }
        $bytes = file_get_contents($file);
        if (strlen($bytes) !== $size || file_put_contents($cache, $bytes, LOCK_EX) !== $size) {
            return $url;
        }
    }
    return $base . $folder . '/' . $name;
}

function ll_tools_game_demo_words(WP_Term $term): array {
    if (!ll_tools_game_demos_allowed($term)) {
        return [];
    }
    $words = [];
    $uploads = wp_get_upload_dir();
    // Hayvanlar 1 and 2. Bound the candidate query before fetching any images or recordings.
    foreach ([8203, 8183] as $category_id) {
        $candidates = ll_tools_gender_game_word_candidates($term, $category_id, null, 16);
        if (!$candidates) {
            continue;
        }
        $ids = array_keys($candidates);
        $rows = ll_get_words_by_category(get_term($category_id, 'word-category'), 'image', (int) $term->term_id, [
            '__candidate_word_ids' => $ids,
        ], $complete);
        if (!$complete) {
            continue;
        }
        $audio = ll_tools_gender_game_reviewed_audio($ids, 0);
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $word = ll_tools_game_demo_word($row, $candidates[$id] ?? '', $audio[$id] ?? []);
            if ($word) {
                $word['audio'] = ll_tools_game_demo_audio_url($word['audio'], $uploads);
                $word['audio_files'][0]['url'] = $word['audio'];
                $word['intro'] = ll_tools_game_demo_audio_url($word['intro'], $uploads);
                if ($word['question']) {
                    $word['question'] = ll_tools_game_demo_audio_url($word['question'], $uploads);
                }
                $words[$id] = $word;
            }
        }
    }
    return array_values($words);
}

function ll_tools_game_demo_text(): array {
    $english = [
        'section' => __('Private demos', 'll-tools-text-domain'),
        'hungry-monsters' => __('Hungry Monsters', 'll-tools-text-domain'),
        'dragon-hatchery' => __('Dragon Hatchery', 'll-tools-text-domain'),
        'explorer' => __('Explore Bingöl', 'll-tools-text-domain'),
        'sound' => __('Sound effects', 'll-tools-text-domain'),
        'progress' => __('Progress', 'll-tools-text-domain'),
        'retry' => __('Try again', 'll-tools-text-domain'),
        'winMonsters' => __('Two happy monsters!', 'll-tools-text-domain'),
        'winDragon' => __('All your dragons have hatched!', 'll-tools-text-domain'),
    ];
    $turkish = [
        'section' => 'Özel demolar', 'hungry-monsters' => 'Aç Canavarlar', 'dragon-hatchery' => 'Ejderha Yumurtaları',
        'explorer' => 'Bingöl’de Keşif', 'sound' => 'Ses efektleri', 'progress' => 'İlerleme', 'retry' => 'Tekrar dene',
        'winMonsters' => 'İki canavar da doydu!', 'winDragon' => 'Tüm ejderhaların yumurtadan çıktı!',
    ];
    $common = ll_tools_gender_game_text();
    $language = explode('_', ll_tools_current_entity_translation_locale())[0];
    return ($language === 'tr' ? $turkish : $english) + [
        'play' => $common['start'], 'again' => $common['playAgain'], 'close' => $common['close'],
        'replayAudio' => $common['replay'], 'error' => $common['unavailable'], 'loading' => $common['loading'],
        'masculine' => $common['masculine'], 'feminine' => $common['feminine'],
    ];
}

function ll_tools_enqueue_game_demos(WP_Term $term): void {
    if (!ll_tools_game_demos_allowed($term)) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    if (!headers_sent()) {
        nocache_headers();
    }
    foreach (['hungry-monsters', 'dragon-hatchery', 'wordset-game-demos'] as $slug) {
        ll_enqueue_asset_by_timestamp('/css/' . $slug . '.css', 'll-' . $slug . '-css', ['ll-wordset-pages-css']);
    }
    ll_enqueue_asset_by_timestamp('/js/hungry-monsters.js', 'll-hungry-monsters', [], true);
    ll_enqueue_asset_by_timestamp('/js/dragon-hatchery.js', 'll-dragon-hatchery', [], true);
    ll_enqueue_asset_by_timestamp('/js/wordset-game-demos.js', 'll-wordset-game-demos', [
        'll-hungry-monsters', 'll-dragon-hatchery', 'll-tools-option-conflicts',
    ], true);
    $laughs = static function (string $stem): array {
        $takes = [];
        foreach (['', '-2', '-3', '-4'] as $suffix) {
            $takes[] = LL_TOOLS_BASE_URL . 'media/hungry-monsters/' . $stem . $suffix . '.mp3?ver=' . LL_TOOLS_VERSION;
        }
        return $takes;
    };
    wp_localize_script('ll-wordset-game-demos', 'LLToolsGameDemos', [
        'words' => ll_tools_game_demo_words($term),
        'text' => ll_tools_game_demo_text(),
        'assets' => [
            'base' => LL_TOOLS_BASE_URL,
            'version' => LL_TOOLS_VERSION,
            'masculine' => $laughs('ho-ho-ho'),
            'feminine' => $laughs('ha-ha-ha'),
            'munch' => [
                'masculine' => LL_TOOLS_BASE_URL . 'media/hungry-monsters/munch-ho.mp3?ver=' . LL_TOOLS_VERSION,
                'feminine' => LL_TOOLS_BASE_URL . 'media/hungry-monsters/munch-ha.mp3?ver=' . LL_TOOLS_VERSION,
            ],
            'correct' => LL_TOOLS_BASE_URL . 'media/hungry-monsters/correct.mp3?ver=' . LL_TOOLS_VERSION,
        ],
    ]);
}

/** The launchers are deliberately outside the public game registry, level rotation and offline export. */
function ll_tools_render_game_demos(WP_Term $term, bool $picture_parts): void {
    if (!ll_tools_game_demos_allowed($term)) {
        return;
    }
    $text = ll_tools_game_demo_text();
    ?>
    <section class="ll-game-demos" data-ll-game-demos aria-labelledby="ll-game-demos-title">
        <h2 id="ll-game-demos-title">
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="10" width="16" height="12" rx="3"/><path d="M7 10V7a5 5 0 0 1 10 0v3m-5 4v4"/></svg>
            <?php echo esc_html($text['section']); ?>
        </h2>
        <div class="ll-wordset-games-catalog">
            <?php foreach (['hungry-monsters', 'dragon-hatchery'] as $slug) : ?>
                <article class="ll-wordset-game-card is-launchable" data-ll-demo-card="<?php echo esc_attr($slug); ?>">
                    <div class="ll-wordset-game-card__preview">
                        <img loading="lazy" decoding="async" src="<?php echo esc_url(LL_TOOLS_BASE_URL . 'media/game-preview-' . $slug . '.webp?ver=' . LL_TOOLS_VERSION); ?>" alt="">
                    </div>
                    <div class="ll-wordset-game-card__body">
                        <h3 class="ll-wordset-game-card__title"><?php echo esc_html($text[$slug]); ?></h3>
                    </div>
                    <div class="ll-wordset-game-card__actions">
                        <button type="button" class="ll-wordset-game-card__launch" data-ll-demo-play aria-haspopup="dialog">
                            <?php echo esc_html($text['play']); ?><span class="screen-reader-text"> <?php echo esc_html($text[$slug]); ?></span>
                        </button>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if (function_exists('zo_bingol_explorer_allowed') && zo_bingol_explorer_allowed()) : ?>
                <article class="ll-wordset-game-card is-launchable" data-ll-demo-card="explorer">
                    <div class="ll-wordset-game-card__preview ll-game-demos__map" aria-hidden="true">
                        <svg viewBox="0 0 320 200" width="100%" height="100%">
                            <path d="M0 120 85 20l90 100 66-84 79 91v73H0Z" fill="#55988e"/>
                            <path d="m57 53 28-33 33 37-20-4-11 9-14-14Zm158 16 26-33 26 30-18-4-12 9-9-10Z" fill="#fffbee"/>
                            <path d="M0 102q140 65 320-4v102H0Z" fill="#9eca72"/>
                            <path d="M0 184q90-60 320-42v58H0Z" fill="#50996e"/>
                            <path d="M176 200q-62-22-3-40t-11-22" fill="none" stroke="#ffe2a5" stroke-width="13"/>
                            <path d="M160 145c-9-9-40-44-40-69a40 40 0 1 1 80 0c0 25-31 60-40 69" fill="#e95436" stroke="#fff" stroke-width="5"/>
                            <circle cx="160" cy="76" r="17" fill="white"/>
                        </svg>
                    </div>
                    <div class="ll-wordset-game-card__body"><h3 class="ll-wordset-game-card__title"><?php echo esc_html($text['explorer']); ?></h3></div>
                    <div class="ll-wordset-game-card__actions"><a class="ll-wordset-game-card__launch" href="<?php echo esc_url(admin_url('admin.php?page=zo-bingol-3d')); ?>"><?php echo esc_html($text['play']); ?></a></div>
                </article>
            <?php endif; ?>
            <?php if ($picture_parts) { ll_tools_render_picture_parts_card((int) $term->term_id); } ?>
        </div>
    </section>
    <?php
}
