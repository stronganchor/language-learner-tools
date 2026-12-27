<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/listening-game-labels.php';

/** The lesson picker and launch must use the same reviewed allowlist and color assignments. */
function ll_tools_listening_reviewed_deck(array $config, int $id): ?array {
    $deck = $config['decks'][$id] ?? [];
    if (!is_array($deck['ids'] ?? null)) { return null; }
    $ids = [];
    foreach (array_slice($deck['ids'], 0, 50) as $raw) {
        // Do not coerce negative or partially numeric values to another word's ID.
        if (!is_int($raw) && !is_string($raw)) { continue; }
        $word = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($word) { $ids[$word] = $word; }
    }
    $ids = array_values($ids);
    if (count($ids) < 6) { return null; }
    $colors = [];
    if (!empty($deck['colors'])) {
        foreach ($ids as $key) {
            $hex = $deck['colors'][$key] ?? '';
            if (!is_string($hex) || !preg_match('/^#[a-f0-9]{6}$/iD', $hex)) { return null; }
            $colors[$key] = $hex;
        }
    }
    return compact('ids', 'colors');
}

/** Only reviewed lessons are offered. Launch checks access again at play time. */
function ll_tools_listening_games(int $wordset_id, array $lessons, ?int $only): array {
    $config = get_term_meta($wordset_id, 'll_tools_listening_games', true);
    if (!is_array($config) || ($config['wordset'] ?? 0) !== $wordset_id
        || !filter_var($config['speaker'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
        return [];
    }
    $games = $decks = [];
    foreach (['market', 'flight'] as $slug) {
        foreach ((array) ($config[$slug] ?? []) as $id) {
            if (!is_int($id) || ($only !== null && $only !== $id) || empty($lessons[$id]['cards']['bubble-pop'])) {
                continue;
            }
            $deck = ll_tools_listening_reviewed_deck($config, $id);
            if (!$deck) { continue; }
            $decks[$id] = $deck;
            $games[$slug][$id] = $lessons[$id]['label'];
        }
    }
    if (!$games) { return []; }

    $text = ll_tools_listening_text();
    $scripts = ['ll-wordset-pages-js'];
    if (isset($games['flight'])) { $scripts[] = 'll-game-learning'; }
    foreach (array_keys($games) as $slug) {
        ll_enqueue_asset_by_timestamp('/js/listening-' . $slug . '.js', 'll-listening-' . $slug, [], true);
        $scripts[] = 'll-listening-' . $slug;
    }
    ll_enqueue_asset_by_timestamp('/css/listening-games.css', 'll-listening-css', ['ll-wordset-games-css']);
    ll_enqueue_asset_by_timestamp('/js/listening-games.js', 'll-listening-games', $scripts, true);
    wp_localize_script('ll-listening-games', 'LLListeningConfig', [
        'wordset' => $wordset_id,
        'speaker' => (int) $config['speaker'],
        'flightDeckAction' => 'll_listening_flight_deck',
        'audioOnly' => get_term_meta($wordset_id, 'll_tools_picture_games_audio_only', true) === '1',
        'decks' => $decks,
        'three' => LL_TOOLS_BASE_URL . 'js/vendor/three-0.180.0.module.js',
        'text' => $text + ll_tools_listening_engine_labels(),
    ]);
    return $games;
}

add_action('wp_ajax_ll_listening_flight_deck', 'll_tools_listening_flight_deck_ajax');
add_action('wp_ajax_nopriv_ll_listening_flight_deck', 'll_tools_listening_flight_deck_ajax');

/** Use only the reviewed voice. A usable isolation without an introduction still supports practice. */
function ll_tools_listening_flight_clips(array $row, int $speaker, array $uploads): array {
    $clips = [];
    foreach ($row['audio_files'] ?? [] as $file) {
        $type = $file['recording_type'] ?? '';
        if ((int) ($file['speaker_user_id'] ?? 0) !== $speaker || isset($clips[$type])
            || !in_array($type, ['isolation', 'introduction', 'question'], true)
            || ($type === 'isolation' && !empty($file['recording_text']) && $file['recording_text'] !== $row['title'])) {
            continue;
        }
        $url = esc_url_raw($file['url'] ?? '', ['http', 'https']);
        if (!$url) { continue; }
        $clips[$type] = [
            'recording_type' => $type, 'url' => ll_tools_game_demo_audio_url($url, $uploads),
        ] + array_intersect_key($file, ['option_blocked_ids' => true, 'option_blocked_image_keys' => true]);
    }
    if (!isset($clips['isolation'])) { return []; }
    if (($clips['introduction']['url'] ?? '') === $clips['isolation']['url']) { unset($clips['introduction']); }
    return $clips;
}

/** A single bounded lesson contains both familiar targets and potential new introductions. */
function ll_tools_listening_flight_words(int $ws, int $cid, int $uid, array $ids, int $speaker, string $category): ?array {
    $eligible = ll_tools_game_learning_ids($ws, $cid, 0, 0, [], $ids);
    if (!$eligible) { return $eligible; }
    $captioned = ll_tools_wordset_games_bubble_captioned_words($eligible, $ws, $complete);
    if (!$complete) { return null; }
    $eligible = array_diff($eligible, array_keys($captioned));
    $rows = ll_tools_game_learning_rows($ws, $cid, $uid, $eligible);
    if (!$rows) { return $rows; }
    $progress = ll_tools_get_user_word_progress_rows($uid, $eligible, $complete);
    if (!$complete) { return null; }
    $known = $uid && in_array($cid, ll_tools_get_user_study_goals($uid)['placement_known_category_ids'] ?? [], true);
    $uploads = wp_get_upload_dir();
    $words = $seen = [];
    foreach (array_intersect($ids, $eligible) as $id) {
        $row = $rows[$id] ?? null;
        if (!$row || array_map('intval', $row['wordset_ids'] ?? []) !== [$ws]
            || empty($row['translation']) || !empty($row['image_is_animated_webp'])
            || !empty($row['option_groups']) || !empty($row['option_blocked_ids'])
            || !ll_tools_game_learning_has_public_picture($row)) { continue; }
        $keys = array_fill_keys([$row['image'], $row['title'], $row['translation']], true);
        if (array_intersect_key($keys, $seen)) { continue; }
        $clips = ll_tools_listening_flight_clips($row, $speaker, $uploads);
        if (!$clips) { continue; }
        $seen += $keys;
        $words[] = [
            'category_id' => $cid, 'category_ids' => [$cid], 'category_name' => $category, 'wordset_ids' => [$ws],
            'audio' => $clips['isolation']['url'], 'introduction' => $clips['introduction']['url'] ?? '',
            'question' => $clips['question']['url'] ?? '', 'audio_files' => array_values($clips),
            'is_new' => $uid ? !$known && !isset($progress[$id]) : null,
        ] + ll_tools_game_learning_picture_fields($row);
    }
    return $words;
}

function ll_tools_listening_flight_deck_ajax(): void {
    $cid = ll_tools_wordset_games_requested_category($_POST);
    if (!$cid || ($_POST['game_slug'] ?? '') !== 'flight'
        || !filter_var($_POST['wordset_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        || array_intersect_key($_POST, array_flip(['ll_level_game', 'level_game', 'curriculum_level', 'assessment_id', 'test_id']))) {
        wp_send_json_error(['code' => 'invalid_scope'], 400);
    }
    if (!is_string($_POST['nonce'] ?? null)
        || (is_user_logged_in() && !check_ajax_referer('ll_user_study', 'nonce', false))) {
        wp_send_json_error(['code' => 'forbidden'], 403);
    }
    [$ws, $term] = ll_tools_wordset_games_validate_catalog_request();
    $uid = get_current_user_id();
    if ((!$uid && !ll_tools_wordset_games_guest_can_play('bubble-pop', $ws))
        || ll_tools_is_wordset_private($term, $complete) || !$complete
        || ll_tools_is_category_private($cid, $complete) || !$complete) {
        wp_send_json_error(['code' => 'forbidden'], 403);
    }
    $config = get_term_meta($ws, 'll_tools_listening_games', true);
    if (!is_array($config) || ($config['wordset'] ?? 0) !== $ws
        || !filter_var($config['speaker'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        || !in_array($cid, (array) ($config['flight'] ?? []), true)
        || !($deck = ll_tools_listening_reviewed_deck($config, $cid))) {
        wp_send_json_error(['code' => 'unavailable'], 404);
    }
    $lesson = ll_tools_wordset_games_lesson_options($ws, $uid, $cid)[$cid] ?? null;
    if (empty($lesson['cards']['bubble-pop'])) { wp_send_json_error(['code' => 'unavailable'], 404); }
    $words = ll_tools_listening_flight_words($ws, $cid, $uid, $deck['ids'], (int) $config['speaker'], $lesson['category']['name']);
    if ($words === null) {
        wp_send_json_error(['code' => 'source_incomplete', 'retryable' => true], 503);
    }
    if (count($words) < 6) { wp_send_json_error(['code' => 'unavailable'], 404); }
    wp_send_json_success([
        'wordset_id' => $ws, 'progress_known' => $uid > 0,
        'game' => ['slug' => 'flight', 'category_ids' => [$cid], 'launchable' => true, 'words' => $words],
    ]);
}

function ll_tools_listening_text(): array {
    $text = [
        'market' => __('Market', 'll-tools-text-domain'),
        'flight' => __('Word Flight', 'll-tools-text-domain'),
        'lesson' => __('Lesson', 'll-tools-text-domain'),
        'difficulty' => __('Difficulty', 'll-tools-text-domain'),
        'play' => __('Play', 'll-tools-text-domain'),
        'close' => __('Return to games', 'll-tools-text-domain'),
        'hear' => __('Listen again', 'll-tools-text-domain'),
        'pause' => __('Pause', 'll-tools-text-domain'),
        'resume' => __('Resume', 'll-tools-text-domain'),
        'replay' => __('Play again', 'll-tools-text-domain'),
        'unlock' => __('Turn on sound', 'll-tools-text-domain'),
        'loading' => __('Loading', 'll-tools-text-domain'),
        'retry' => __('Try again', 'll-tools-text-domain'),
        'error' => __('This lesson could not load. Try again or choose another lesson.', 'll-tools-text-domain'),
        'finish' => __('Round complete', 'll-tools-text-domain'),
        'score' => __('Points', 'll-tools-text-domain'),
        'review' => __('Review', 'll-tools-text-domain'),
        'slow' => __('Slow audio', 'll-tools-text-domain'),
        'effects' => __('Sound effects', 'll-tools-text-domain'),
    ];
    if (explode('_', ll_tools_current_entity_translation_locale())[0] === 'tr') {
        return [
            'market' => 'Pazar Yeri', 'flight' => 'Kelime Uçuşu', 'lesson' => 'Ders', 'difficulty' => 'Zorluk',
            'play' => 'Oyna', 'close' => 'Oyunlara dön', 'hear' => 'Tekrar dinle', 'pause' => 'Duraklat',
            'resume' => 'Devam et', 'replay' => 'Tekrar oyna', 'unlock' => 'Sesi aç', 'loading' => 'Yükleniyor',
            'retry' => 'Tekrar dene', 'error' => 'Ders yüklenemedi. Tekrar dene veya başka bir ders seç.',
            'finish' => 'Tur tamamlandı', 'score' => 'Puan', 'review' => 'Tekrar', 'slow' => 'Yavaş dinle',
            'effects' => 'Ses efektleri',
        ];
    }
    return $text;
}

function ll_tools_listening_render_cards(array $games): void {
    $text = ll_tools_listening_text();
    foreach ($games as $slug => $lessons) :
        $title = $text[$slug];
        ?>
        <article class="ll-wordset-game-card is-launchable" data-ll-listening-card="<?php echo esc_attr($slug); ?>" data-game-slug="<?php echo esc_attr($slug); ?>">
            <div class="ll-wordset-game-card__preview">
                <img src="<?php echo esc_url(LL_TOOLS_BASE_URL . 'media/listening/' . $slug . '.webp?ver=' . LL_TOOLS_VERSION); ?>" alt="" loading="lazy" decoding="async">
            </div>
            <div class="ll-wordset-game-card__body">
                <h2 class="ll-wordset-game-card__title"><?php echo esc_html($title); ?></h2>
                <select aria-label="<?php echo esc_attr($title . ' · ' . $text['lesson']); ?>" <?php disabled(count($lessons), 1); ?>>
                    <?php foreach ($lessons as $id => $label) : ?>
                        <option value="<?php echo (int) $id; ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="ll-listening-level" role="group" aria-label="<?php echo esc_attr($text['difficulty']); ?>">
                    <?php foreach ([1, 2, 3] as $level) : ?>
                        <button type="button" data-level="<?php echo $level; ?>" aria-pressed="<?php echo $level === 2 ? 'true' : 'false'; ?>"
                            aria-label="<?php echo esc_attr($text['difficulty'] . ' ' . $level); ?>"><?php echo $level; ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="ll-wordset-game-card__actions">
                <button type="button" class="ll-wordset-game-card__launch" data-ll-listening-play aria-haspopup="dialog"
                    aria-label="<?php echo esc_attr($text['play'] . ' ' . $title); ?>">
                    <svg width="12" height="14" viewBox="0 0 12 14" fill="currentColor" aria-hidden="true"><path d="M1 0 12 7 1 14Z"/></svg>
                    <?php echo esc_html($text['play']); ?>
                </button>
            </div>
        </article>
        <?php
    endforeach;
}
