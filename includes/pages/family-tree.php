<?php
defined('ABSPATH') || exit;

/** Publishing a tree is a separate decision from saving its course definition. */
function ll_tools_family_tree_enabled(WP_Term $term): bool {
    return $term->taxonomy === 'wordset'
        && get_term_meta($term->term_id, 'll_tools_family_tree_live', true) === '1'
        && ll_tools_user_can_view_wordset($term);
}

/** Resolve only the authored IDs, with the current viewer's lesson permissions. */
function ll_tools_family_tree_config(WP_Term $term): array {
    if (!ll_tools_family_tree_enabled($term)) {
        return [];
    }
    $ws = (int) $term->term_id;
    $saved = get_term_meta($ws, 'll_tools_family_tree', true);
    $definition = apply_filters('ll_tools_family_tree', is_array($saved) ? $saved : [], $term);
    if (!is_array($definition) || !$definition) {
        return [];
    }
    $graph = ll_tools_family_tree_graph($definition);
    if (!$graph) {
        return [];
    }
    $ids = array_unique(array_merge(array_column($graph['people'], 'photo'), array_column($graph['cues'], 'word')));
    if (count($ids) > 140) {
        return [];
    }

    // Share the authored-scene membership and password checks. Never accept
    // URLs from the graph or substitute a different word's published media.
    $words = array_column(ll_tools_busy_pictures_word_posts($ws, array_values($ids)), null, 'ID');
    $words = array_intersect_key($words, ll_tools_busy_pictures_visible_categories(array_keys($words)));
    $images = [];
    foreach ($graph['people'] as &$person) {
        if (isset($person['photo'])) {
            if (!isset($words[$person['photo']])) {
                return [];
            }
            $attachment = ll_tools_get_effective_word_image_attachment_id_for_word($person['photo']);
        } else {
            $attachment = $person['attachment'];
        }
        if (!$attachment) {
            return [];
        }
        $images[$attachment] ??= ll_tools_busy_pictures_image($attachment);
        if (!$images[$attachment]) {
            return [];
        }
        $person['image'] = $images[$attachment]['imageUrl'];
    }
    unset($person);
    $graph['cues'] = ll_tools_family_tree_recordings($graph['cues'], $words);
    return $graph['cues'] ? $graph : [];
}

/** Only these four structures cross into the browser. Preserve case in person IDs. */
function ll_tools_family_tree_graph(array $definition): array {
    foreach (['people' => 80, 'speakers' => 4, 'families' => 80, 'cues' => 400] as $name => $max) {
        if (empty($definition[$name]) || !is_array($definition[$name]) || count($definition[$name]) > $max) {
            return [];
        }
    }
    $people = [];
    foreach ($definition['people'] as $id => $person) {
        if (!is_string($id) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $id)
            || !is_array($person) || !is_numeric($person['x'] ?? null) || !is_numeric($person['y'] ?? null)
            || !is_finite((float) $person['x']) || !is_finite((float) $person['y'])
            || abs((float) $person['x']) > 100000 || abs((float) $person['y']) > 100000) {
            return [];
        }
        $source = isset($person['photo']) ? 'photo' : 'attachment';
        $crop = $person['crop'] ?? [50, 50, 100];
        if (!is_int($person[$source] ?? null) || $person[$source] < 1
            || !is_array($crop) || count($crop) !== 3 || count(array_filter($crop, 'is_numeric')) !== 3
            || array_keys($crop) !== [0, 1, 2] || min($crop) < 0 || max($crop) > 100 || $crop[2] <= 0) {
            return [];
        }
        $people[$id] = [
            'x' => (float) $person['x'], 'y' => (float) $person['y'],
            $source => $person[$source], 'crop' => array_map('floatval', $crop),
        ];
    }
    $references = static function ($list, int $min, int $max) use ($people): bool {
        if (!is_array($list) || count($list) < $min || count($list) > $max) {
            return false;
        }
        foreach ($list as $id) {
            if (!is_string($id) || !isset($people[$id])) {
                return false;
            }
        }
        return count($list) === count(array_unique($list));
    };
    if (!$references($definition['speakers'], 1, 4)) {
        return [];
    }
    $speakers = array_values($definition['speakers']);
    $families = [];
    foreach ($definition['families'] as $family) {
        if (!is_array($family) || !$references($family['parents'] ?? null, 1, 2)
            || !$references($family['children'] ?? [], 0, count($people))
            || array_intersect($family['parents'], $family['children'] ?? [])
            || !in_array($family['kind'] ?? '', ['', 'engaged', 'step'], true)) {
            return [];
        }
        $row = ['parents' => array_values($family['parents']), 'children' => array_values($family['children'] ?? [])];
        if (!empty($family['kind'])) {
            $row['kind'] = $family['kind'];
        }
        $families[] = $row;
    }
    $cues = [];
    foreach ($definition['cues'] as $cue) {
        if (!is_array($cue) || !$references([$cue['from'] ?? null], 1, 1)
            || !$references($cue['to'] ?? null, 1, count($people))
            || !is_int($cue['word'] ?? null) || $cue['word'] < 1
            || !in_array($cue['kind'] ?? '', ['isolation', 'introduction', 'question'], true)
            || !is_string($cue['group'] ?? null) || $cue['group'] === '' || strlen($cue['group']) > 96
            || (isset($cue['recording']) && (!is_int($cue['recording']) || $cue['recording'] < 1))) {
            return [];
        }
        if (array_key_exists('alsoFrom', $cue)
            && (!$references([$cue['from'], $cue['alsoFrom']], 2, 2) || in_array($cue['alsoFrom'], $cue['to'], true))) {
            return [];
        }
        $row = array_intersect_key($cue, array_flip(['from', 'alsoFrom', 'kind', 'group', 'word', 'recording']));
        $row['to'] = array_values($cue['to']);
        $row['tourOnly'] = !empty($cue['tourOnly']) || count($row['to']) > 1;
        $cues[] = $row;
    }
    return compact('people', 'speakers', 'families', 'cues');
}

/** Resolve exact takes or latest public takes in a single bounded media read. */
function ll_tools_family_tree_recordings(array $cues, array $words): array {
    $ids = array_values(array_intersect(array_unique(array_column($cues, 'word')), array_keys($words)));
    if (!$ids) {
        return [];
    }
    $query = [
        'post_type' => 'word_audio', 'post_status' => 'publish', 'has_password' => false,
        'post_parent__in' => $ids, 'posts_per_page' => count($ids) * 12,
        'orderby' => 'ID', 'order' => 'DESC', 'no_found_rows' => true,
    ];
    $pins = array_column($cues, 'recording');
    if (count($pins) === count($cues)) {
        $query['post__in'] = array_values(array_unique($pins));
        $query['posts_per_page'] = count($query['post__in']);
    }
    $clips = [];
    foreach (get_posts($query) as $post) {
        $type = ll_tools_wordset_games_get_audio_recording_type($post);
        $path = trim((string) get_post_meta($post->ID, 'audio_file_path', true));
        $url = $path !== '' ? esc_url_raw(ll_tools_resolve_audio_file_url($path), ['http', 'https']) : '';
        if ($url === '' || !isset($words[$post->post_parent])) {
            continue;
        }
        // Do not send review drafts to the browser, even as assistive labels.
        $review = ll_tools_recording_review_fields_from_meta(
            get_post_meta($post->ID, 'll_auto_transcription_review_fields', true),
            (string) get_post_meta($post->ID, 'll_auto_transcription_needs_review', true)
        );
        $text = empty($review['recording_text']) ? trim((string) get_post_meta($post->ID, 'recording_text', true)) : '';
        $clip = [
            'label' => wp_strip_all_tags($text !== '' ? $text : $words[$post->post_parent]->post_title),
            'audio' => $url, 'recording' => (int) $post->ID,
        ];
        $clips[$post->post_parent][$type][$post->ID] = $clip;
        $clips[$post->post_parent][$type][0] ??= $clip;
    }
    $result = [];
    $uploads = wp_get_upload_dir();
    $urls = [];
    foreach ($cues as $cue) {
        $clip = $clips[$cue['word']][$cue['kind']][$cue['recording'] ?? 0] ?? null;
        if ($clip) {
            $url = $clip['audio'];
            $clip['audio'] = $urls[$url] ??= ll_tools_game_demo_audio_url($url, $uploads);
            $result[] = $clip + $cue;
        }
    }
    return $result;
}

function ll_tools_family_tree_text(): array {
    $terms = [
        'title' => __('Family tree', 'll-tools-text-domain'),
        'explore' => __('Explore', 'll-tools-text-domain'),
        'practice' => __('Practice', 'll-tools-text-domain'),
        'home' => __('Return to the speaker', 'll-tools-text-domain'),
        'zoomIn' => __('Zoom in', 'll-tools-text-domain'),
        'zoomOut' => __('Zoom out', 'll-tools-text-domain'),
        'fit' => __('Show the whole family', 'll-tools-text-domain'),
        'speaker' => __('Change speaker', 'll-tools-text-domain'),
        'pause' => __('Pause', 'll-tools-text-domain'),
        'resume' => __('Resume', 'll-tools-text-domain'),
        'previous' => __('Previous', 'll-tools-text-domain'),
        'retry' => __('Try again', 'll-tools-text-domain'),
        'sound' => __('Enable sound', 'll-tools-text-domain'),
        'again' => __('Try again', 'll-tools-text-domain'),
        /* translators: %d is the family member's number in the tree. */
        'person' => __('Family member %d', 'll-tools-text-domain'),
        'more' => __('Another recording', 'll-tools-text-domain'),
    ];
    if (explode('_', ll_tools_current_entity_translation_locale())[0] === 'tr') {
        $terms = [
            'title' => 'Aile ağacı', 'explore' => 'Keşfet', 'practice' => 'Alıştırma',
            'home' => 'Konuşan kişiye dön', 'zoomIn' => 'Yakınlaştır', 'zoomOut' => 'Uzaklaştır',
            'fit' => 'Tüm aileyi göster', 'speaker' => 'Konuşan kişiyi değiştir',
            'pause' => 'Duraklat', 'resume' => 'Devam et', 'previous' => 'Önceki',
            'retry' => 'Tekrar dene', 'sound' => 'Sesi aç', 'again' => 'Tekrar dene',
            'person' => '%d. aile üyesi', 'more' => 'Diğer kayıt',
        ];
    }
    return $terms + array_intersect_key(ll_tools_gender_game_text(), array_flip([
        'listen', 'replay', 'next', 'close', 'loading', 'correct',
    ]));
}

/** The tree spans several lessons. Resolve its authorized deck once on the full Games page. */
function ll_tools_family_tree_enqueue(WP_Term $term): bool {
    if (ll_tools_wordset_games_requested_category($_GET) !== null) {
        return false;
    }
    $tree = ll_tools_family_tree_config($term);
    if (!$tree) {
        return false;
    }
    ll_enqueue_asset_by_timestamp('/css/family-tree.css', 'll-family-tree-css', ['ll-wordset-games-css']);
    ll_enqueue_asset_by_timestamp('/js/family-tree.js', 'll-family-tree', [], true);
    ll_enqueue_asset_by_timestamp('/js/family-tree-launch.js', 'll-family-tree-launch', ['ll-family-tree'], true);
    wp_script_add_data('ll-family-tree-launch', 'll_family_tree_context', [(int) $term->term_id, get_current_user_id()]);
    return wp_localize_script('ll-family-tree-launch', 'LLToolsFamilyTree', [
        'data' => $tree,
        'text' => ll_tools_family_tree_text(),
        'practiceIcon' => ll_flashcards_get_mode_ui_config()['practice']['svg'] ?? '',
        'correctSoundUrl' => LL_TOOLS_BASE_URL . 'media/right-answer.mp3?ver=2',
        'wrongSoundUrl' => LL_TOOLS_BASE_URL . 'media/wrong-answer.mp3?ver=2',
    ]);
}

function ll_tools_family_tree_render_card(WP_Term $term): void {
    if (!wp_script_is('ll-family-tree-launch', 'enqueued')
        || wp_scripts()->get_data('ll-family-tree-launch', 'll_family_tree_context') !== [(int) $term->term_id, get_current_user_id()]) {
        return;
    }
    $title = ll_tools_family_tree_text()['title'];
    $play = ll_tools_gender_game_text()['start'];
    ?>
    <article class="ll-wordset-game-card is-launchable" data-ll-family-tree-card data-game-slug="family-tree">
        <div class="ll-wordset-game-card__preview">
            <img src="<?php echo esc_url(LL_TOOLS_BASE_URL . 'media/family-tree/card.svg?ver=' . LL_TOOLS_VERSION); ?>" alt="" loading="lazy" decoding="async">
        </div>
        <div class="ll-wordset-game-card__body">
            <h2 class="ll-wordset-game-card__title"><?php echo esc_html($title); ?></h2>
        </div>
        <div class="ll-wordset-game-card__actions">
            <button type="button" class="ll-wordset-game-card__launch" data-ll-family-tree-play aria-haspopup="dialog"
                aria-label="<?php echo esc_attr($play . ' ' . $title); ?>">
                <svg width="12" height="14" viewBox="0 0 12 14" fill="currentColor" aria-hidden="true"><path d="M1 0 12 7 1 14Z"/></svg>
                <?php echo esc_html($play); ?>
            </button>
        </div>
    </article>
    <?php
}
