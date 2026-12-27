<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/listening-game-labels.php';

/** Only reviewed lessons are offered. The ordinary lesson launch checks access again at play time. */
function ll_tools_listening_games(int $wordset_id, array $lessons, ?int $only): array {
    $config = get_term_meta($wordset_id, 'll_tools_listening_games', true);
    if (!is_array($config) || ($config['wordset'] ?? 0) !== $wordset_id || empty($config['speaker'])) {
        return [];
    }
    $games = $decks = [];
    foreach (['market', 'flight'] as $slug) {
        foreach ((array) ($config[$slug] ?? []) as $id) {
            if (!is_int($id) || ($only !== null && $only !== $id) || empty($lessons[$id]['cards']['bubble-pop'])) {
                continue;
            }
            $deck = $config['decks'][$id] ?? [];
            if (!is_array($deck['ids'] ?? null)) { continue; }
            $ids = array_values(array_unique(array_filter(array_map('absint', array_slice($deck['ids'], 0, 50)))));
            if (count($ids) < 6) { continue; }
            $colors = [];
            if (!empty($deck['colors'])) {
                foreach ($ids as $key) {
                    $hex = $deck['colors'][$key] ?? '';
                    if (is_string($hex) && preg_match('/^#[a-f0-9]{6}$/iD', $hex)) { $colors[$key] = $hex; }
                }
                if (count($colors) !== count($ids)) { continue; }
            }
            $decks[$id] = compact('ids', 'colors');
            $games[$slug][$id] = $lessons[$id]['label'];
        }
    }
    if (!$games) { return []; }

    $text = ll_tools_listening_text();
    $scripts = ['ll-wordset-pages-js'];
    foreach (array_keys($games) as $slug) {
        ll_enqueue_asset_by_timestamp('/js/listening-' . $slug . '.js', 'll-listening-' . $slug, [], true);
        $scripts[] = 'll-listening-' . $slug;
    }
    ll_enqueue_asset_by_timestamp('/css/listening-games.css', 'll-listening-css', ['ll-wordset-games-css']);
    ll_enqueue_asset_by_timestamp('/js/listening-games.js', 'll-listening-games', $scripts, true);
    wp_localize_script('ll-listening-games', 'LLListeningConfig', [
        'wordset' => $wordset_id,
        'speaker' => (int) $config['speaker'],
        'audioOnly' => get_term_meta($wordset_id, 'll_tools_picture_games_audio_only', true) === '1',
        'decks' => $decks,
        'three' => LL_TOOLS_BASE_URL . 'js/vendor/three-0.180.0.module.js',
        'text' => $text + ll_tools_listening_engine_labels(),
    ]);
    return $games;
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
