<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/wordset-gender-game-categories.php';

/** Recheck the authored category, words and recordings without scanning the whole wordset. */
function ll_tools_gender_game_materialize(WP_Term $wordset, array $pilot): array {
    $wordset_id = (int) $wordset->term_id;
    $category_id = (int) ($pilot['category_id'] ?? 0);
    $user_id = get_current_user_id();
    if ($wordset->taxonomy !== 'wordset' || $wordset_id !== (int) ($pilot['wordset_id'] ?? 0) || $category_id <= 0
        || !ll_tools_user_can_view_wordset($wordset, $user_id) || !ll_tools_child_profile_allows_advanced_quizzes($user_id)) {
        return [];
    }

    $category = get_term($category_id, 'word-category');
    $owner = $category instanceof WP_Term ? ll_tools_get_category_wordset_owner_id($category, $owner_complete) : 0;
    if (!$category instanceof WP_Term || !$owner_complete || ($owner && $owner !== $wordset_id)
        || !ll_tools_user_can_view_category($category, $user_id, $category_complete) || !$category_complete) {
        return [];
    }
    $goals = $user_id > 0 ? ll_tools_get_user_study_goals($user_id) : [];
    if (in_array($category_id, array_map('intval', (array) ($goals['ignored_category_ids'] ?? [])), true)) {
        return [];
    }

    $rows = array_slice((array) ($pilot['items'] ?? []), 0, 24);
    $ids = wp_parse_id_list(array_column($rows, 'word_id'));
    $ids = ll_tools_child_profile_filter_word_ids($ids, $user_id, $words_complete);
    if (!$ids || !$words_complete) {
        return [];
    }
    $words = array_column(ll_tools_busy_pictures_word_posts($wordset_id, $ids), null, 'ID');
    $memberships = ll_tools_get_object_term_ids_map(array_keys($words), 'word-category', $terms_complete);
    if (!$terms_complete) {
        return [];
    }
    $options = ll_tools_wordset_get_gender_options($wordset_id, $gender_complete);
    if (!$gender_complete || !$options) {
        return [];
    }

    $items = [];
    foreach ($rows as $row) {
        $id = (int) ($row['word_id'] ?? 0);
        if (!isset($words[$id]) || !in_array($category_id, $memberships[$id] ?? [], true)) {
            continue;
        }
        $gender = (string) ($row['gender'] ?? '');
        $current_gender = (string) get_post_meta($id, 'll_grammatical_gender', true);
        if (!in_array($gender, ['masculine', 'feminine'], true)
            || ll_tools_wordset_get_gender_role_for_value($wordset_id, $current_gender, $options) !== $gender) {
            continue;
        }
        $item = ll_tools_gender_game_materialize_item($row, $id, $gender);
        if (!$item || isset($items[$item['frame']][$id])) {
            continue;
        }
        $items[$item['frame']][$id] = $item;
    }

    // The recorded choices belong to the same frame and still-valid source questions.
    $playable = [];
    foreach ($items as $frame => $entries) {
        $choices = [];
        foreach (['masculine', 'feminine'] as $gender) {
            $choice = $pilot['agreement_choices'][$frame][$gender] ?? [];
            $source = $entries[(int) ($choice['word_id'] ?? 0)] ?? [];
            $url = ll_tools_gender_game_clip_url((string) ($choice['clip'] ?? ''));
            if (($source['gender'] ?? '') === $gender && $url !== '') {
                $choices[$gender] = $url;
            }
        }
        if (count(array_unique($choices)) !== 2) {
            continue;
        }
        foreach ($entries as $entry) {
            $gender = $entry['gender'];
            $opposite = $gender === 'masculine' ? 'feminine' : 'masculine';
            $playable[] = $entry + [
                'agreementChoice' => $choices[$gender],
                'alternateAgreementChoice' => $choices[$opposite],
            ];
        }
    }
    if (!$playable) {
        return [];
    }
    return [
        'categoryId' => $category_id,
        'category' => ll_tools_get_category_display_name($category, ['wordset_ids' => [$wordset_id]]) ?: (string) $category->name,
        'items' => $playable,
    ];
}

function ll_tools_gender_game_materialize_item(array $row, int $word_id, string $gender): array {
    $frame = ll_tools_normalize_practice_recording_type_slug((string) ($row['frame'] ?? ''));
    if ($frame === 'intro') {
        $frame = 'introduction';
    }
    if (!in_array($frame, ['introduction', 'question'], true)) {
        return [];
    }
    $audio_id = (int) ($row['sentence_audio_id'] ?? 0);
    $source_path = ll_tools_gender_game_recording_path($audio_id, $word_id, $frame);

    $sentence_text = trim((string) ($row['sentence_text'] ?? ''));
    $alternate_text = trim((string) ($row['alternate_text'] ?? ''));
    $noun_masked_text = trim((string) ($row['noun_masked_text'] ?? ''));
    $source_text = trim((string) ($row['source_transcript'] ?? $sentence_text));
    if ($sentence_text === '' || $alternate_text === '' || $alternate_text === $sentence_text || $source_path === ''
        || $source_text !== trim((string) get_post_meta($audio_id, 'recording_text', true))
        || (isset($row['source_audio_path']) && $source_path !== $row['source_audio_path'])) {
        return [];
    }

    $image = ll_tools_get_effective_word_image_data_for_word($word_id, 'medium_large', true);
    $photo = ll_tools_busy_pictures_image((int) ($image['attachment_id'] ?? 0));
    $isolation_path = ll_tools_gender_game_recording_path((int) ($row['isolation_audio_id'] ?? 0), $word_id, 'isolation');
    $isolation = $isolation_path !== '' ? esc_url_raw(ll_tools_resolve_audio_file_url($isolation_path), ['http', 'https']) : '';
    $sentence = esc_url_raw(ll_tools_resolve_audio_file_url($source_path), ['http', 'https']);
    $noun_clip = ll_tools_gender_game_clip_url((string) ($row['noun_clip'] ?? ''));
    $agreement_clip = ll_tools_gender_game_clip_url((string) ($row['agreement_clip'] ?? ''));
    if (!$photo || $isolation === '' || $sentence === '' || $noun_clip === '' || $agreement_clip === '') {
        return [];
    }
    return [
        'wordId' => $word_id,
        'gender' => $gender,
        'frame' => $frame === 'introduction' ? 'intro' : $frame,
        'image' => esc_url_raw((string) ($image['url'] ?? $photo['imageUrl']), ['http', 'https']) ?: $photo['imageUrl'],
        'isolation' => $isolation,
        'sentence' => $sentence,
        'nounClip' => $noun_clip,
        'agreementClip' => $agreement_clip,
        'sentenceText' => $sentence_text,
        'alternateText' => $alternate_text,
        'nounMaskedText' => substr_count($noun_masked_text, '{blank}') === 1 ? $noun_masked_text : '{blank}',
    ];
}

function ll_tools_gender_game_recording_path(int $audio_id, int $word_id, string $recording_type): string {
    $audio = $audio_id > 0 ? get_post($audio_id) : null;
    if (!$audio instanceof WP_Post || $audio->post_type !== 'word_audio' || $audio->post_status !== 'publish'
        || $audio->post_password !== '' || (int) $audio->post_parent !== $word_id
        || ll_tools_wordset_games_get_audio_recording_type($audio) !== $recording_type
        || ll_tools_wordset_page_recording_text_review_is_pending($audio_id)) {
        return '';
    }
    return trim((string) get_post_meta($audio_id, 'audio_file_path', true));
}

function ll_tools_gender_game_clip_url(string $path): string {
    if (!preg_match('#\Amedia/game-gender/[a-zA-Z0-9_-]+\.mp3\z#', $path) || !is_file(LL_TOOLS_BASE_PATH . $path)) {
        return '';
    }
    $version = filemtime(LL_TOOLS_BASE_PATH . $path) ?: LL_TOOLS_VERSION;
    return add_query_arg('ver', (string) $version, LL_TOOLS_BASE_URL . $path);
}

function ll_tools_gender_game_pilot(WP_Term $wordset): array {
    if ($wordset->slug !== 'bingol-merkez' || !ll_tools_child_profile_allows_advanced_quizzes()) {
        return [];
    }
    static $cache = [];
    $key = get_current_blog_id() . ':' . $wordset->term_id . ':' . get_current_user_id();
    if (!array_key_exists($key, $cache)) {
        $file = LL_TOOLS_BASE_PATH . 'includes/data/wordset-gender-game-pilot.php';
        $pilot = is_file($file) ? require $file : [];
        $materialized = $pilot ? ll_tools_gender_game_materialize($wordset, $pilot) : [];
        // Each variation uses a separate prompt before a word can repeat.
        $cache[$key] = count(array_unique(array_column($materialized['items'] ?? [], 'wordId'))) >= 3 ? $materialized : [];
    }
    return $cache[$key];
}

function ll_tools_gender_game_requested(): bool {
    return ll_tools_get_wordset_page_view() === 'games' && !array_key_exists('ll_game_category', $_GET)
        && ($_GET['ll_game'] ?? '') === 'listen-for-gender';
}

function ll_tools_gender_game_catalogue_category_deck(WP_Term $wordset, int $category_id): array {
    $deck = ll_tools_gender_game_category_payload($wordset, $category_id);
    if ($deck) {
        $deck['targetWordIds'] = array_column($deck['items'], 'wordId');
        $deck['items'] = ll_tools_gender_game_add_question_foils($wordset, $deck['items']);
    }
    return $deck;
}

function ll_tools_gender_game_deck(WP_Term $wordset): array {
    $requested = ll_tools_gender_game_requested() ? ($_GET['ll_gender_category'] ?? null) : null;
    if ($requested !== null && (!is_string($requested) || !preg_match('/^[1-9][0-9]*$/D', $requested))) {
        return [];
    }
    static $decks = [];
    $category_id = (int) $requested;
    $key = implode(':', [get_current_blog_id(), get_current_user_id(), (int) $wordset->term_id, $category_id]);
    if (isset($decks[$key])) {
        return $decks[$key];
    }

    $pilot = ll_tools_gender_game_pilot($wordset);
    if ($pilot && (!$category_id || $category_id === (int) $pilot['categoryId'])) {
        $category = ll_tools_gender_game_category_payload($wordset, (int) $pilot['categoryId']);
        $authored_ids = array_fill_keys(array_column($pilot['items'], 'wordId'), true);
        $generic_items = array_filter($category['items'] ?? [], static fn(array $item): bool => !isset($authored_ids[$item['wordId']]));
        $items = array_merge($pilot['items'], $generic_items);
        return $decks[$key] = ['items' => array_values($items)] + $pilot + $category;
    }
    if ($category_id) {
        return $decks[$key] = ll_tools_gender_game_catalogue_category_deck($wordset, $category_id);
    }
    foreach (array_slice(ll_tools_gender_game_category_choices($wordset), 0, 3) as $choice) {
        $deck = ll_tools_gender_game_catalogue_category_deck($wordset, (int) $choice['id']);
        if (!empty($deck['items'])) {
            return $decks[$key] = $deck;
        }
    }
    return $decks[$key] = [];
}

function ll_tools_gender_game_back_url(WP_Term $wordset): string {
    return ll_tools_wordset_page_with_back_url(
        ll_tools_get_wordset_page_view_url($wordset, 'games'),
        ll_tools_wordset_home_return_url(ll_tools_get_wordset_page_view_url($wordset))
    );
}

function ll_tools_gender_game_text(): array {
    $en = [
        'title' => __('Listen for gender', 'll-tools-text-domain'),
        'start' => _x('Play', 'launch game action', 'll-tools-text-domain'),
        'playAgain' => __('Play again', 'll-tools-text-domain'),
        'listen' => __('Listen', 'll-tools-text-domain'),
        'choose' => __('Choose', 'll-tools-text-domain'),
        'replay' => __('Replay', 'll-tools-text-domain'),
        'isolation' => __('Hear the word', 'll-tools-text-domain'),
        'next' => __('Next', 'll-tools-text-domain'),
        'correct' => __('That matches!', 'll-tools-text-domain'),
        'incorrect' => __('That doesn’t match.', 'll-tools-text-domain'),
        'model' => __('Here’s how it sounds.', 'll-tools-text-domain'),
        'masculine' => __('Masculine', 'll-tools-text-domain'),
        'feminine' => __('Feminine', 'll-tools-text-domain'),
        'complete' => __('You finished the activity!', 'll-tools-text-domain'),
        'perfect' => __('Perfect!', 'll-tools-text-domain'),
        'goodJob' => __('Good job!', 'll-tools-text-domain'),
        'keepPracticingTitle' => __('Keep practicing!', 'll-tools-text-domain'),
        'scoreCorrect' => __('Correct', 'll-tools-text-domain'),
        'scoreFirstTry' => __('Correct on the first try', 'll-tools-text-domain'),
        'progress' => __('Round {current} of {total}', 'll-tools-text-domain'),
        'chooseSentence' => __('Which recording goes with this picture?', 'll-tools-text-domain'),
        'choosePicture' => __('Which picture goes with this recording?', 'll-tools-text-domain'),
        'chooseText' => __('Which sound fills the gap?', 'll-tools-text-domain'),
        'chooseAgreement' => __('Which recording goes with this word?', 'll-tools-text-domain'),
        'chooseGender' => __('Which gender does this word have?', 'll-tools-text-domain'),
        'back' => __('Back to games', 'll-tools-text-domain'),
        'backToGoals' => __('Back to goals', 'll-tools-text-domain'),
        'categories' => __('Choose a lesson', 'll-tools-text-domain'),
        'close' => __('Close activity', 'll-tools-text-domain'),
        'loading' => __('Loading the game', 'll-tools-text-domain'),
        'javascript' => __('Turn on JavaScript to play.', 'll-tools-text-domain'),
        'retryAudio' => __('Play audio', 'll-tools-text-domain'),
        'audioError' => __('Could not play the recording. Try replaying it.', 'll-tools-text-domain'),
        'unavailable' => __('Game is unavailable right now.', 'll-tools-text-domain'),
    ];
    $language = explode('_', ll_tools_current_entity_translation_locale())[0];
    $translations = [
        'tr' => [
            'title' => 'Eril mi, dişil mi?',
            'start' => 'Oyna', 'playAgain' => 'Tekrar oyna', 'listen' => 'Dinle', 'choose' => 'Seç', 'replay' => 'Tekrar dinle',
            'isolation' => 'Kelimeyi dinle', 'next' => 'Sonraki', 'correct' => 'Doğru!', 'model' => 'Doğrusu böyle.',
            'incorrect' => 'Eşleşmedi.', 'masculine' => 'Eril', 'feminine' => 'Dişil', 'retryAudio' => 'Sesi oynat',
            'complete' => 'Etkinliği tamamladın!', 'progress' => '{current} / {total}. tur', 'chooseSentence' => 'Hangi kayıt bu resme uyuyor?',
            'perfect' => 'Mükemmel!', 'goodJob' => 'Aferin!', 'keepPracticingTitle' => 'Çalışmaya devam et!', 'scoreCorrect' => 'Doğru',
            'scoreFirstTry' => 'İlk denemede doğru',
            'choosePicture' => 'Hangi resim bu kayda uyuyor?', 'chooseText' => 'Boşluğa hangisi geliyor?',
            'chooseAgreement' => 'Hangi kayıt bu kelimeye uyuyor?', 'chooseGender' => 'Bu kelimenin dilbilgisel cinsiyeti ne?',
            'back' => 'Oyunlara dön', 'close' => 'Etkinliği kapat', 'loading' => 'Oyun yükleniyor',
            'backToGoals' => 'Hedeflere dön', 'categories' => 'Ders seç',
            'javascript' => 'Oynamak için JavaScript’i aç.', 'audioError' => 'Kayıt çalınamadı. Tekrar dene.', 'unavailable' => 'Oyun şu anda açılamıyor.',
        ],
        'de' => [
            'title' => 'Genus hören',
            'start' => 'Spielen', 'playAgain' => 'Noch einmal spielen', 'listen' => 'Anhören', 'choose' => 'Auswählen',
            'replay' => 'Noch einmal anhören', 'isolation' => 'Wort anhören', 'next' => 'Weiter', 'correct' => 'Das passt!',
            'incorrect' => 'Das passt nicht.', 'masculine' => 'Maskulin', 'feminine' => 'Feminin', 'retryAudio' => 'Ton abspielen',
            'model' => 'So klingt es richtig.', 'complete' => 'Du hast die Übung abgeschlossen!', 'progress' => 'Runde {current} von {total}',
            'perfect' => 'Perfekt!', 'goodJob' => 'Gut gemacht!', 'keepPracticingTitle' => 'Übe weiter!', 'scoreCorrect' => 'Richtig',
            'scoreFirstTry' => 'Beim ersten Versuch richtig',
            'chooseSentence' => 'Welche Aufnahme passt zu diesem Bild?', 'choosePicture' => 'Welches Bild passt zu dieser Aufnahme?',
            'chooseText' => 'Was gehört in die Lücke?', 'back' => 'Zurück zu den Spielen', 'close' => 'Aktivität schließen',
            'chooseAgreement' => 'Welche Aufnahme passt zu diesem Wort?', 'chooseGender' => 'Welches Genus hat dieses Wort?',
            'loading' => 'Das Spiel wird geladen',
            'backToGoals' => 'Zurück zu den Zielen', 'categories' => 'Lektion auswählen',
            'javascript' => 'Aktiviere JavaScript, um zu spielen.', 'audioError' => 'Die Aufnahme konnte nicht abgespielt werden. Versuche es noch einmal.',
            'unavailable' => 'Das Spiel ist gerade nicht verfügbar.',
        ],
    ];
    return ($translations[$language] ?? []) + $en;
}

function ll_tools_gender_game_enqueue(WP_Term $wordset, bool $daily_home = false): void {
    ll_enqueue_asset_by_timestamp('/css/wordset-gender-game.css', 'll-wordset-gender-game-css', ['ll-wordset-pages-css']);
    if (!$daily_home && !ll_tools_gender_game_requested() && !ll_tools_gender_game_pilot($wordset)) {
        return;
    }
    $deck = $daily_home ? [] : ll_tools_gender_game_deck($wordset);
    if (!$daily_home && empty($deck['items'])) {
        return;
    }
    $handle = 'll-wordset-gender-game-js';
    ll_enqueue_asset_by_timestamp('/js/wordset-gender-game.js', $handle, [], true);
    $text = ll_tools_gender_game_text();
    if ($daily_home) {
        $text['back'] = $text['backToGoals'];
    }
    $config = $deck + [
        'backUrl' => $daily_home ? ll_tools_get_wordset_page_view_url($wordset) : ll_tools_gender_game_back_url($wordset),
        'locale' => ll_tools_current_entity_translation_locale(),
        'i18n' => $text,
        'feedback' => [
            'correct' => LL_TOOLS_BASE_URL . 'media/right-answer.mp3?ver=2',
            'incorrect' => LL_TOOLS_BASE_URL . 'media/wrong-answer.mp3?ver=2',
        ],
    ];
    wp_add_inline_script($handle, 'window.llGenderGameConfig = ' . wp_json_encode(
        $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) . ';', 'before');
}

function ll_tools_gender_game_disable_profile_cache(): void {
    if (!is_user_logged_in() || !ll_tools_is_wordset_page_context()) {
        return;
    }
    $wordset = ll_tools_get_wordset_page_term();
    if (!$wordset instanceof WP_Term || (ll_tools_get_wordset_page_view() !== 'games' && !ll_tools_gender_game_daily_home($wordset))) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
}
add_action('template_redirect', 'll_tools_gender_game_disable_profile_cache');

function ll_tools_gender_game_daily_home(WP_Term $wordset): bool {
    return in_array(ll_tools_get_wordset_page_view(), ['', 'main'], true)
        && ll_tools_wordset_level_uses_gender_grammar(get_current_user_id(), (int) $wordset->term_id);
}

function ll_tools_gender_game_render_stage(WP_Term $wordset): string {
    $text = ll_tools_gender_game_text();
    $back = ll_tools_gender_game_back_url($wordset);
    $has_game = !empty(ll_tools_gender_game_deck($wordset)['items']);
    ob_start();
    ?>
    <main class="ll-wordset-page ll-gender-game ll-gender-game--fallback-page">
        <div class="ll-gender-game__shell">
            <header class="ll-gender-game__header">
                <a class="ll-gender-game__back" href="<?php echo esc_url($back); ?>" aria-label="<?php echo esc_attr($text['back']); ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 5-7 7 7 7M5 12h15"/></svg>
                </a>
                <h1 class="ll-gender-game__sr"><?php echo esc_html($text['title']); ?></h1>
            </header>
            <div class="ll-gender-game__splash ll-gender-game__fallback">
                <?php if ($has_game) : ?>
                    <div class="ll-gender-game__opening-sheen" aria-hidden="true"></div>
                    <span class="ll-gender-game__sr" role="status"><?php echo esc_html($text['loading']); ?></span>
                    <noscript><?php echo esc_html($text['javascript']); ?></noscript>
                <?php else : ?>
                    <p><?php echo esc_html($text['unavailable']); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <?php if ($has_game) : ?>
        <dialog id="ll-gender-game" class="ll-wordset-page ll-gender-game"></dialog>
    <?php endif; ?>
    <?php
    return (string) ob_get_clean();
}

function ll_tools_gender_game_render_card(WP_Term $wordset): void {
    $pilot = ll_tools_gender_game_pilot($wordset);
    $choices = ll_tools_gender_game_category_choices($wordset);
    if (!$choices && !$pilot) {
        return;
    }
    $text = ll_tools_gender_game_text();
    $url = add_query_arg('ll_game', 'listen-for-gender', ll_tools_gender_game_back_url($wordset));
    $screenshot = 'media/game-preview-gender.webp';
    $preview_image = is_file(LL_TOOLS_BASE_PATH . $screenshot) ? LL_TOOLS_BASE_URL . $screenshot : ($pilot['items'][0]['image'] ?? '');
    ?>
    <article class="ll-wordset-game-card is-launchable" data-ll-gender-game-card>
        <div class="ll-wordset-game-card__preview">
            <img src="<?php echo esc_url($preview_image); ?>" alt="" loading="lazy" decoding="async">
        </div>
        <div class="ll-wordset-game-card__body">
            <h2 class="ll-wordset-game-card__title"><?php echo esc_html($text['title']); ?></h2>
            <p class="screen-reader-text"><?php echo esc_html($pilot['category'] ?? $choices[0]['label']); ?></p>
            <?php if (count($choices) > 1) : ?>
                <details class="ll-gender-game-categories">
                    <summary><?php echo esc_html($text['categories']); ?></summary>
                    <ul>
                        <?php foreach ($choices as $choice) : ?>
                            <li><a data-ll-gender-category="<?php echo esc_attr($choice['id']); ?>" href="<?php echo esc_url(add_query_arg('ll_gender_category', $choice['id'], $url)); ?>"><?php echo esc_html($choice['label']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>
        </div>
        <div class="ll-wordset-game-card__actions">
            <a class="ll-wordset-game-card__launch" href="<?php echo esc_url($url); ?>" aria-label="<?php echo esc_attr($text['start']); ?>" data-ll-gender-default-launch>
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="m8.5 5 11 7-11 7z" fill="currentColor"/></svg>
            </a>
        </div>
    </article>
    <?php
}
