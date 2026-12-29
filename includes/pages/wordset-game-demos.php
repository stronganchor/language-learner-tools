<?php
defined('ABSPATH') || exit;
require_once __DIR__ . '/word-rush.php';
require_once __DIR__ . '/wordset-village-demo.php';
require_once __DIR__ . '/family-tree.php';

/** This course also offers a broader Level 1 starter in the public pond. */
function ll_tools_is_bingol_game_wordset(WP_Term $term): bool {
    return $term->taxonomy === 'wordset' && (int) $term->term_id === 7970 && $term->slug === 'bingol-merkez'
        && wp_parse_url(home_url('/'), PHP_URL_HOST) === 'zazacaogren.com';
}

/** Keep the original Level 1 and reviewed Dragon experience specific to Bingöl. */
function ll_tools_bingol_picture_game_term(int $wordset_id): ?WP_Term {
    if ($wordset_id !== 7970) {
        return null;
    }
    $term = get_term($wordset_id, 'wordset');
    return $term instanceof WP_Term && ll_tools_is_bingol_game_wordset($term)
        && ll_tools_user_can_view_wordset($term) ? $term : null;
}

/** A saved 0–4 range alone cannot distinguish a four-year-old from a younger child. */
function ll_tools_bingol_monster_gender_options(WP_Term $term, ?int $user_id = null): array {
    $user_id ??= get_current_user_id();
    if ($term->taxonomy !== 'wordset' || !ll_tools_course_picture_game_term((int) $term->term_id)
        || (ll_tools_is_young_child_profile($user_id)
            && ll_tools_family_child_birth_year($user_id) !== ll_tools_family_current_year() - 4)) {
        return [];
    }
    $options = ll_tools_wordset_game_gender_options($term);
    if (!ll_tools_is_bingol_game_wordset($term)) {
        // Custom noun classes are not necessarily masculine and feminine.
        // Recognize the course's explicit labels, even in reverse order.
        $mapped = [];
        foreach ($options as $label => $option) {
            $role = match (strtolower(strtr((string) $label, ['İ' => 'i', 'Ş' => 'ş']))) {
                'eril' => 'masculine',
                'dişil' => 'feminine',
                default => ll_tools_wordset_get_gender_role_for_option((string) $label),
            };
            if ($role === 'other') { continue; }
            if (isset($mapped[$role])) { return []; }
            $mapped[$role] = [$label => ['key' => $role, 'role' => $role] + $option];
        }
        // Keep aliases such as M/F aligned with localized role names.
        if (count($mapped) !== 2) { return []; }
        return $mapped['masculine'] + $mapped['feminine'];
    }
    $keys = array_column($options, 'key');
    return in_array('masculine', $keys, true) && in_array('feminine', $keys, true) ? $options : [];
}

function ll_tools_bingol_monsters_available(WP_Term $term, ?int $user_id = null): bool {
    return (bool) ll_tools_bingol_monster_gender_options($term, $user_id);
}

/** Child home links bypass the catalog, so only show a link to a playable round. */
function ll_tools_hungry_monsters_can_start(WP_Term $term, ?int $user_id = null): bool {
    $decks = ll_tools_bingol_picture_game_decks($term, $user_id ?? get_current_user_id(), ['hungry-monsters'], false);
    return count($decks['hungry-monsters'] ?? []) >= 2;
}

/** The private preview belongs to one account, including on sites with multiple administrators. */
function ll_tools_game_demos_allowed(WP_Term $term): bool {
    return get_current_user_id() === 2 && ll_tools_is_bingol_game_wordset($term)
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

/** Retain conflict metadata for the exact clips used in this round. */
function ll_tools_game_demo_card(array $word, array $recordings, bool $dragon): array {
    $isolation = $recordings['isolation']['url'] ?? '';
    $intro = $recordings['introduction']['url'] ?? '';
    $question = $recordings['question']['url'] ?? '';
    if (!$isolation || !$intro || $intro === $isolation || empty($word['image'])
        || !empty($word['is_prompt_card_support_only'])) {
        return [];
    }
    $required = ['isolation' => $isolation];
    if ($dragon) {
        if (!$question || $question === $isolation || $question === $intro) {
            return [];
        }
        $required['question'] = $question;
    }
    $clips = [];
    foreach ($word['audio_files'] ?? [] as $clip) {
        $type = $clip['recording_type'] ?? '';
        if (isset($required[$type]) && $required[$type] === ($clip['url'] ?? '')) {
            $clips[$type] = array_intersect_key($clip, array_flip([
                'url', 'recording_type', 'recording_text', 'option_blocked_ids', 'option_blocked_image_keys',
            ]));
            if (!isset($recordings[$type]['text'])) {
                unset($clips[$type]['recording_text']);
            }
        }
    }
    if (count($clips) !== count($required)) {
        return [];
    }
    return [
        'label' => ($recordings['isolation']['text'] ?? '') ?: $word['title'],
        'audio' => $isolation,
        'intro' => $intro,
        'question' => $question,
        'audio_files' => array_values($clips),
    ] + array_intersect_key($word, array_flip([
        'id', 'title', 'translation', 'image', 'image_attachment_id', 'similar_word_id',
        'category_id', 'category_name', 'practice_recording_types', 'game_priority',
        'option_blocked_ids', 'option_blocked_ids_by_recording_type', 'option_blocked_image_keys',
        'option_image_keys', 'option_image_hash', 'option_image_hash_threshold',
        'option_image_source_word_id', 'option_similar_image_allowed_ids',
    ]));
}

/** Only Monster needs a singular gender and an agreement-matched idle hint. */
function ll_tools_game_demo_word(array $word, string $gender, array $recordings): array {
    if (!in_array($gender, ['masculine', 'feminine'], true)
        || !in_array(strtolower(trim($word['grammatical_plurality'] ?? '')), ['', 'singular', 'sg', 'tekil'], true)) {
        return [];
    }
    $card = ll_tools_game_demo_card($word, $recordings, false);
    if ($card) {
        $card['gender'] = $gender;
        $card['question'] = ll_tools_game_demo_question($recordings['question'] ?? [], $gender);
    }
    return $card;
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

/** Keep both genders in the launch window, even when the highest priorities all agree. */
function ll_tools_bingol_monster_pool(array $ranked): array {
    // One word per picture. Where two words share a picture, use the rarer
    // gender first, breaking ties by the existing learner priority.
    $pictures = [];
    foreach ($ranked as $index => $card) {
        $picture = !empty($card['image_attachment_id']) ? $card['image_attachment_id'] : $card['image'];
        // Two imported attachments can represent the same photograph.
        foreach ($card['option_image_keys'] ?? [] as $key) {
            if (str_starts_with($key, 'sha256:')) { $picture = $key; break; }
        }
        $pictures[$picture][$card['gender']] ??= $index;
    }
    $groups = ['masculine' => [], 'feminine' => []];
    $shared = [];
    foreach ($pictures as $choices) {
        if (count($choices) === 1) {
            $groups[array_key_first($choices)][] = reset($choices);
        } else {
            $shared[] = $choices;
        }
    }
    foreach ($shared as $choices) {
        $gender = match (count($groups['masculine']) <=> count($groups['feminine'])) {
            -1 => 'masculine',
            1 => 'feminine',
            default => array_key_first($choices),
        };
        $groups[$gender][] = $choices[$gender];
    }
    $pairs = min(array_map('count', $groups));
    if (!$pairs) {
        return [];
    }
    // Reserve half the 36 places for each gender and reuse any spare places.
    $limit = 36 - min(18, $pairs);
    $keep = [];
    foreach ($groups as $indices) {
        sort($indices);
        array_push($keep, ...array_slice($indices, 0, $limit));
    }
    return array_values(array_intersect_key($ranked, array_flip($keep)));
}

/**
 * Use only public recordings offered by this lesson, paired by word and speaker.
 * A pending spelling review does not withdraw a published learner recording.
 * Do not use its transcript or infer a hint from another dialect's agreement cues.
 */
function ll_tools_hungry_monsters_lesson_audio(array $rows): array {
    $allowed = [];
    foreach ($rows as $row) {
        foreach ($row['audio_files'] ?? [] as $file) {
            $type = $file['recording_type'] ?? '';
            if (in_array($type, ['isolation', 'introduction'], true) && !empty($file['url'])) {
                $allowed[$row['id']][$type][$file['url']] = true;
            }
        }
    }
    if (!$allowed) { return []; }
    $posts = get_posts([
        'post_type' => 'word_audio', 'post_status' => 'publish', 'has_password' => false,
        'post_parent__in' => array_keys($allowed), 'posts_per_page' => count($allowed) * 12,
        'orderby' => 'ID', 'order' => 'DESC', 'no_found_rows' => true, 'suppress_filters' => true,
    ]);
    $takes = $pairs = [];
    foreach ($posts as $post) {
        $id = (int) $post->post_parent;
        if (isset($pairs[$id])) { continue; }
        $type = ll_tools_wordset_games_get_audio_recording_type($post);
        if (!isset($allowed[$id][$type])) { continue; }
        $url = esc_url_raw(ll_tools_resolve_audio_file_url(get_post_meta($post->ID, 'audio_file_path', true)), ['http', 'https']);
        if (!isset($allowed[$id][$type][$url])) { continue; }
        $speaker = ll_tools_gender_game_audio_speaker($post);
        $takes[$id][$speaker][$type] ??= ['url' => $url];
        $pair = $takes[$id][$speaker];
        if (isset($pair['isolation'], $pair['introduction']) && $pair['isolation'] !== $pair['introduction']) {
            $pairs[$id] = $pair;
        }
    }
    return $pairs;
}

/** Share a bounded sample between the two public cards. Use the same lesson
 * and word windows for availability and launch. The games shuffle each round.
 */
function ll_tools_bingol_picture_game_decks(WP_Term $term, int $uid, array $slugs, bool $payload): array {
    $ws = (int) $term->term_id;
    $uid = $uid ?: get_current_user_id();
    if ($uid !== get_current_user_id() || $term->taxonomy !== 'wordset' || !ll_tools_course_picture_game_term($ws)) {
        return [];
    }
    $bingol = ll_tools_is_bingol_game_wordset($term);
    $supported = $bingol ? ['hungry-monsters', 'dragon-hatchery'] : ['hungry-monsters'];
    $decks = array_fill_keys(array_intersect($slugs, $supported), []);
    $monster_options = isset($decks['hungry-monsters']) ? ll_tools_bingol_monster_gender_options($term, $uid) : [];
    if (!$monster_options) {
        unset($decks['hungry-monsters']);
    }
    if (!$decks) {
        return [];
    }
    $categories = ll_tools_wordset_games_visible_categories($ws, $uid, ll_tools_course_picture_game_lesson_scope($term), $complete);
    if (!$complete || !$categories) {
        return $decks;
    }
    $ids = [];
    $genders = [];
    $lessons = array_column($categories, 'id');
    $seed = $uid . ':' . intdiv(time(), HOUR_IN_SECONDS) . ':';
    $rank = static fn(int $a, int $b): int => crc32($seed . $a) <=> crc32($seed . $b);
    usort($lessons, $rank);
    $priorities = ll_tools_wordset_games_priorities($ws, $uid, $lessons);
    if ($priorities) {
        // The ordinary rotating sample can miss a learner's entire review list.
        // Add at most 24 targets from a bounded, membership-checked window.
        $goal_ids = array_keys($priorities['goals'] + $priorities['stars']);
        usort($goal_ids, $rank);
        $recent = ll_tools_wordset_games_query_progress_word_ids_for_wordset($ws, $uid, 120);
        $window = array_unique(array_merge(array_slice($goal_ids, 0, 120), $recent));
        $visible = ll_tools_wordset_games_filter_visible_candidate_word_ids($window, $ws, $lessons);
        $preferred = ll_tools_wordset_games_scoped_candidate_rows($visible, $uid, $lessons, $checked, $priorities);
        usort($preferred, static fn($a, $b) => ($b['game_priority'] <=> $a['game_priority']) ?: $rank($a['id'], $b['id']));
        $extra = [];
        foreach (array_slice($preferred, 0, 24) as $word) {
            if (!$checked || !$word['game_priority']) { break; }
            $extra[$word['category_id']][] = $word['id'];
            $ids[] = $word['id'];
        }
        if (isset($decks['hungry-monsters'])) {
            foreach ($extra as $cid => $sample) {
                $genders += ll_tools_wordset_game_gender_candidates($term, $monster_options, $cid, $sample, count($sample));
            }
        }
    }
    $sample_lessons = $lessons;
    if (!$bingol) {
        // A small gender lesson can be surrounded by many unmarked lessons.
        // Prefer marked categories, still intersecting the viewer's game permissions.
        $marked = array_column(ll_tools_gender_game_marked_rows($term, $monster_options, 0, null, 60), 'ID');
        $sample_lessons = array_intersect($lessons, $marked);
        if (count($marked) === 60) {
            // The bounded index may have omitted later lessons.
            $sample_lessons = array_merge($sample_lessons, array_diff($lessons, $marked));
        }
    }
    $sample_lessons = array_slice($sample_lessons, 0, 12);
    $window_size = $bingol ? 16 : LL_TOOLS_GENDER_GAME_MAX_CATEGORY_WORDS;
    foreach ($sample_lessons as $category_id) {
        $category = get_term($category_id, 'word-category');
        if (!$category instanceof WP_Term) {
            continue;
        }
        $size = (int) $category->count > $window_size ? ll_tools_get_category_published_word_count($category, [$ws]) : 0;
        $offset = abs(crc32($seed . 'offset:' . $category_id)) % max(1, $size - $window_size + 1);
        $batch = ll_tools_wordset_games_query_word_ids_for_category_batch($ws, $category_id, $window_size, $offset, $complete);
        if (!$complete || !$batch) {
            continue;
        }
        usort($batch, $rank);
        $sample = $bingol ? array_slice($batch, 0, 5) : $batch;
        if (isset($decks['hungry-monsters'])) {
            $matches = ll_tools_wordset_game_gender_candidates($term, $monster_options, $category_id, $sample, count($sample));
            $genders += $matches;
            if (!$bingol) {
                // Preserve a minority gender before the bounded media read. A
                // short course can use more of its lesson window.
                $ordered = array_unique($matches) + $matches;
                $sample = array_slice(array_keys($ordered), 0, intdiv(60, count($sample_lessons)));
            }
        }
        array_push($ids, ...$sample);
    }
    if (!$ids) {
        return $decks;
    }
    $public_ids = get_posts([
        'post_type' => 'words', 'post_status' => 'publish', 'has_password' => false,
        'post__in' => $ids, 'orderby' => 'post__in', 'posts_per_page' => count($ids), 'fields' => 'ids',
    ]);
    $candidates = ll_tools_wordset_games_collect_practice_candidate_rows_for_word_ids($public_ids, $uid, $lessons, $complete, $priorities);
    $captioned = ll_tools_wordset_games_bubble_captioned_words(array_column($candidates, 'id'), $ws, $checked);
    if (!$complete || !$checked) {
        return $decks;
    }
    $candidates = array_filter($candidates, static function ($row) use ($captioned) {
        return !isset($captioned[$row['id']]);
    });
    if ($priorities) {
        usort($candidates, static fn($a, $b) => $b['game_priority'] <=> $a['game_priority']);
    }
    $rows = ll_tools_wordset_games_collect_visible_words_for_candidate_pool(
        $ws, $uid, 'bubble-pop', $candidates, $categories
    )['words'];
    if (!$bingol) {
        $rows = array_filter($rows, static fn($row) => ll_tools_game_learning_has_public_picture($row));
    }
    $recordings = $bingol
        ? ll_tools_gender_game_reviewed_audio(array_column($rows, 'id'), 0)
        : ll_tools_hungry_monsters_lesson_audio($rows);
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $audio = $recordings[$id] ?? [];
        foreach (array_keys($decks) as $key) {
            if ($key === 'dragon-hatchery' && count($decks[$key]) >= 36) {
                continue;
            }
            $card = $key === 'hungry-monsters'
                ? ll_tools_game_demo_word($row, $genders[$id] ?? '', $audio)
                : ll_tools_game_demo_card($row, $audio, true);
            if ($card) {
                $decks[$key][] = $card;
            }
        }
    }
    if (isset($decks['hungry-monsters'])) {
        $decks['hungry-monsters'] = ll_tools_bingol_monster_pool($decks['hungry-monsters']);
    }
    if (!$payload) {
        return array_map(static fn($deck) => array_column($deck, 'id'), $decks);
    }
    $uploads = wp_get_upload_dir();
    $urls = [];
    foreach ($decks as $key => $deck) {
        foreach ($deck as $index => $card) {
            foreach (['audio', 'intro', 'question'] as $field) {
                $url = $card[$field];
                if ($url !== '') {
                    $card[$field] = $urls[$url] ??= ll_tools_game_demo_audio_url($url, $uploads);
                }
            }
            foreach ($card['audio_files'] as $i => $clip) {
                $card['audio_files'][$i]['url'] = $urls[$clip['url']];
            }
            $decks[$key][$index] = $card;
        }
    }
    return $decks;
}

/** Deferred bootstrap returns counts only. Launch hydrates just the requested deck. */
function ll_tools_bingol_picture_game_entries(WP_Term $term, int $uid, array $cards, bool $payload): array {
    $entries = [];
    foreach (ll_tools_bingol_picture_game_decks($term, $uid, array_keys($cards), $payload) as $slug => $deck) {
        $count = count($deck);
        $entries[$slug] = ll_tools_wordset_games_bubble_catalog_entry($cards[$slug], [
            'minimum_word_count' => 2, 'available_word_count' => $count, 'launch_word_cap' => 36,
            'launch_word_count' => $count, 'launchable' => $count >= 2, 'words' => $payload ? $deck : [],
        ], $payload);
    }
    return $entries;
}

function ll_tools_game_demo_text(): array {
    $english = [
        'section' => __('Private demos', 'll-tools-text-domain'),
        'hungry-monsters' => __('Hungry Monsters', 'll-tools-text-domain'),
        'dragon-hatchery' => __('Dragon Hatchery', 'll-tools-text-domain'),
        'explorer' => __('Explore Bingöl', 'll-tools-text-domain'),
        'village' => __('A day in the village', 'll-tools-text-domain'),
        'sound' => __('Sound effects', 'll-tools-text-domain'),
        'progress' => __('Progress', 'll-tools-text-domain'),
        'retry' => __('Try again', 'll-tools-text-domain'),
        'winMonsters' => __('Two happy monsters!', 'll-tools-text-domain'),
        'winDragon' => __('All your dragons have hatched!', 'll-tools-text-domain'),
    ];
    $turkish = [
        'section' => 'Özel demolar', 'hungry-monsters' => 'Aç Canavarlar', 'dragon-hatchery' => 'Ejderha Yumurtaları',
        'village' => 'Köyde bir gün',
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

/** Keep the fixed recording preview separate from the public picture game settings. */
function ll_tools_do_what_i_say_text(): array {
    $common = ll_tools_gender_game_text();
    $english = [
        'title' => __('Do What I Say', 'll-tools-text-domain'),
        'desk' => __('Activity table', 'll-tools-text-domain'),
        'places' => __('Where is the apple?', 'll-tools-text-domain'),
        'chair' => __('Chair', 'll-tools-text-domain'),
        'boy' => __('Boy', 'll-tools-text-domain'),
        'piano' => __('Piano', 'll-tools-text-domain'),
        'playPiano' => __('Play the piano', 'll-tools-text-domain'),
        'flower' => __('Flower', 'll-tools-text-domain'),
        'clock' => __('Clock', 'll-tools-text-domain'),
        'pull' => __('Pull out', 'll-tools-text-domain'),
        'sit' => __('Sit down', 'll-tools-text-domain'),
        'stand' => __('Stand up', 'll-tools-text-domain'),
        'find' => __('Point to', 'll-tools-text-domain'),
        'cloth' => __('Stain', 'll-tools-text-domain'),
        'wipe' => __('Wipe', 'll-tools-text-domain'),
        'paper' => __('Paper', 'll-tools-text-domain'),
        'write' => __('Write', 'll-tools-text-domain'),
        'pen' => __('Pencil', 'll-tools-text-domain'),
        'toss' => __('Toss', 'll-tools-text-domain'),
        'water' => __('Water', 'll-tools-text-domain'),
        'apple' => __('Apple', 'll-tools-text-domain'),
        'hands' => __('Hands', 'll-tools-text-domain'),
        'wash' => __('Wash', 'll-tools-text-domain'),
        'eat' => __('Eat', 'll-tools-text-domain'),
        'drink' => __('Drink', 'll-tools-text-domain'),
        'under' => __('Under the chair', 'll-tools-text-domain'),
        'seat' => __('On the chair', 'll-tools-text-domain'),
        'front' => __('In front of the chair', 'll-tools-text-domain'),
        'behind' => __('Behind the chair', 'll-tools-text-domain'),
        'between' => __('Between the chairs', 'll-tools-text-domain'),
        'beside' => __('Between the chair and the box', 'll-tools-text-domain'),
        'inside' => __('Inside the box', 'll-tools-text-domain'),
        'listen' => __('Tap for sound', 'll-tools-text-domain'),
        'toys' => __('Toys', 'll-tools-text-domain'),
        'room' => __('Room', 'll-tools-text-domain'),
        'up' => __('Pick up', 'll-tools-text-domain'),
        'down' => __('Put down', 'll-tools-text-domain'),
        'open' => __('Open', 'll-tools-text-domain'),
        'shut' => __('Close', 'll-tools-text-domain'),
        'on' => __('Turn on', 'll-tools-text-domain'),
        'off' => __('Turn off', 'll-tools-text-domain'),
        'give' => __('Give', 'll-tools-text-domain'),
        'knock' => __('Knock', 'll-tools-text-domain'),
        'door' => __('Door', 'll-tools-text-domain'),
        'light' => __('Light', 'll-tools-text-domain'),
        'cupboard' => __('Cupboard', 'll-tools-text-domain'),
        'bird' => __('Bird', 'll-tools-text-domain'),
        'lion' => __('Lion', 'll-tools-text-domain'),
        'cow' => __('Cow', 'll-tools-text-domain'),
        'ball' => __('Ball', 'll-tools-text-domain'),
    ];
    $turkish = [
        'desk' => 'Etkinlik masası',
        'places' => 'Elma nerede?',
        'chair' => 'Sandalye',
        'boy' => 'Çocuk',
        'piano' => 'Piyano',
        'playPiano' => 'Piyano çal',
        'flower' => 'Çiçek',
        'clock' => 'Saat',
        'pull' => 'Çek',
        'sit' => 'Otur',
        'stand' => 'Ayağa kalk',
        'find' => 'Göster',
        'cloth' => 'Leke',
        'wipe' => 'Sil',
        'paper' => 'Kağıt',
        'write' => 'Yaz',
        'pen' => 'Kalem',
        'toss' => 'At',
        'water' => 'Su',
        'apple' => 'Elma',
        'hands' => 'Eller',
        'wash' => 'Yıka',
        'eat' => 'Ye',
        'drink' => 'İç',
        'under' => 'Sandalyenin altında',
        'seat' => 'Sandalyenin üstünde',
        'front' => 'Sandalyenin önünde',
        'behind' => 'Sandalyenin arkasında',
        'between' => 'Sandalyelerin arasında',
        'beside' => 'Sandalye ile kutunun arasında',
        'inside' => 'Kutunun içinde',
        'listen' => 'Ses için dokun',
        'title' => 'Dediğimi Yap', 'toys' => 'Oyuncaklar', 'room' => 'Oda',
        'up' => 'Al', 'down' => 'Bırak', 'open' => 'Aç', 'shut' => 'Kapat',
        'on' => 'Aç', 'off' => 'Kapat', 'give' => 'Ver', 'knock' => 'Kapıyı çal',
        'door' => 'Kapı', 'light' => 'Işık', 'cupboard' => 'Dolap',
        'bird' => 'Kuş', 'lion' => 'Aslan', 'cow' => 'İnek', 'ball' => 'Top',
    ];
    $language = explode('_', ll_tools_current_entity_translation_locale())[0];
    return ($language === 'tr' ? $turkish : $english) + [
        'next' => $common['next'], 'win' => $common['goodJob'], 'audioError' => $common['audioError'],
    ] + array_intersect_key(ll_tools_game_demo_text(), array_flip([
        'play', 'again', 'close', 'replayAudio', 'error', 'loading', 'progress', 'retry', 'sound',
    ]));
}

function ll_tools_word_rush_text(): array {
    $english = [
        'title' => __('Word Rush', 'll-tools-text-domain'),
        'back' => __('Back to Games', 'll-tools-text-domain'),
        'score' => __('Score', 'll-tools-text-domain'),
        'coins' => __('Coins earned', 'll-tools-text-domain'),
        'peak' => __('Best streak', 'll-tools-text-domain'),
        'best' => __('Personal best', 'll-tools-text-domain'),
        'previous' => __('Previous best', 'll-tools-text-domain'),
        'finish' => __('Finish and see score', 'll-tools-text-domain'),
        'checking' => __('Checking personal best…', 'll-tools-text-domain'),
        'record' => __('New personal best!', 'll-tools-text-domain'),
        'tied' => __('You matched your best!', 'll-tools-text-domain'),
        'below' => __('No new record', 'll-tools-text-domain'),
        'none' => __('No record yet', 'll-tools-text-domain'),
        'scoreError' => __('Could not check your record.', 'll-tools-text-domain'),
        'correct' => __('Correct answers', 'll-tools-text-domain'),
        'streak' => __('Streak', 'll-tools-text-domain'),
        'pause' => __('Pause', 'll-tools-text-domain'),
        'instructions' => __('Tap the pictures you hear in any order before they leave the screen.', 'll-tools-text-domain'),
        'pending' => __('Unanswered words', 'll-tools-text-domain'),
        'pace' => __('Pace', 'll-tools-text-domain'),
        'resume' => __('Resume', 'll-tools-text-domain'),
        'loadError' => __('Could not load the words. Please try again.', 'll-tools-text-domain'),
        'sessionError' => __('Reload to refresh your session.', 'll-tools-text-domain'),
        'reload' => __('Reload', 'll-tools-text-domain'),
        'sync' => __('Practice progress could not be saved. Reload the page and try again.', 'll-tools-text-domain'),
        'empty' => __('This game needs more studied words with pictures and individual recordings.', 'll-tools-text-domain'),
        'audioError' => __('Could not play the audio. Check your connection and try again.', 'll-tools-text-domain'),
        'queued' => __('Practice progress is waiting to sync.', 'll-tools-text-domain'),
    ];
    $turkish = [
        'title' => 'Kelime Yarışı',
        'back' => 'Oyunlara dön',
        'score' => 'Puan',
        'coins' => 'Kazanılan altınlar',
        'peak' => 'En uzun seri',
        'best' => 'Kişisel rekor',
        'previous' => 'Önceki rekor',
        'finish' => 'Bitir ve puanı gör',
        'checking' => 'Rekor kontrol ediliyor…',
        'record' => 'Yeni kişisel rekor!',
        'tied' => 'Rekorunu egale ettin!',
        'below' => 'Rekorunu geçemedin',
        'none' => 'Henüz rekor yok',
        'scoreError' => 'Rekorun kontrol edilemedi.',
        'correct' => 'Doğru cevaplar',
        'streak' => 'Seri',
        'pause' => 'Duraklat',
        'instructions' => 'Duyduğun kelimelerin resimlerine ekrandan çıkmadan önce istediğin sırayla dokun.',
        'pending' => 'Bekleyen kelimeler',
        'pace' => 'Hız',
        'resume' => 'Devam et',
        'loadError' => 'Kelimeler yüklenemedi. Lütfen tekrar dene.',
        'sessionError' => 'Oturumunu yenilemek için sayfayı yeniden yükle.',
        'reload' => 'Yenile',
        'sync' => 'Alıştırma ilerlemesi kaydedilemedi. Sayfayı yenileyip tekrar dene.',
        'empty' => 'Oyun için resimli ve tek başına seslendirilmiş daha fazla kelime çalışman gerekiyor.',
        'audioError' => 'Ses çalınamadı. Bağlantını kontrol edip tekrar dene.',
        'queued' => 'Alıştırma ilerlemesi eşitlemeyi bekliyor.',
    ];
    $language = explode('_', ll_tools_current_entity_translation_locale())[0];
    return ($language === 'tr' ? $turkish : $english) + array_intersect_key(ll_tools_game_demo_text(), array_flip([
        'play', 'error', 'loading', 'retry',
    ]));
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
    ll_enqueue_asset_by_timestamp('/css/wordset-game-demos.css', 'll-wordset-game-demos-css', ['ll-wordset-pages-css']);
    ll_enqueue_asset_by_timestamp('/css/do-what-i-say.css', 'll-do-what-i-say-css', ['ll-wordset-game-demos-css']);
    ll_enqueue_asset_by_timestamp('/js/do-what-i-say.js', 'll-do-what-i-say', [], true);
    $dependencies = ['ll-do-what-i-say', 'll-wordset-pages-js'];
    $demos = [
        'text' => ll_tools_game_demo_text(),
        'say' => [
            'text' => ll_tools_do_what_i_say_text(),
            'assets' => ['base' => LL_TOOLS_BASE_URL, 'version' => LL_TOOLS_VERSION],
        ],
    ];
    ll_enqueue_asset_by_timestamp('/js/wordset-game-demos.js', 'll-wordset-game-demos', $dependencies, true);
    wp_localize_script('ll-wordset-game-demos', 'LLToolsGameDemos', $demos);
}

function ll_tools_hungry_monsters_config(): array {
    $text = ll_tools_game_demo_text();
    $voices = static function (string $stem): array {
        $takes = [];
        foreach (['', '-2', '-3', '-4'] as $suffix) {
            $takes[] = LL_TOOLS_BASE_URL . 'media/hungry-monsters/' . $stem . $suffix . '.mp3?ver=' . LL_TOOLS_VERSION;
        }
        return $takes;
    };
    return [
        'text' => ['title' => $text['hungry-monsters'], 'win' => $text['winMonsters']] + array_intersect_key(
            $text, array_flip(['play', 'again', 'close', 'masculine', 'feminine', 'progress', 'loading', 'retry', 'replayAudio', 'error'])
        ),
        'assets' => [
            'base' => LL_TOOLS_BASE_URL,
            'version' => LL_TOOLS_VERSION,
            'masculine' => $voices('oh'),
            'feminine' => $voices('ah'),
            'munch' => LL_TOOLS_BASE_URL . 'media/hungry-monsters/munch.mp3?ver=' . LL_TOOLS_VERSION,
            'correct' => LL_TOOLS_BASE_URL . 'media/hungry-monsters/correct.mp3?ver=' . LL_TOOLS_VERSION,
        ],
    ];
}

/** Keep remaining previews and admin links in the owner-only section. */
function ll_tools_render_game_demos(WP_Term $term, bool $picture_parts): void {
    if (!ll_tools_game_demos_allowed($term)) {
        return;
    }
    $text = ll_tools_game_demo_text();
    $cards = [
        'do-what-i-say' => [ll_tools_do_what_i_say_text()['title'], 'media/do-what-i-say/card.webp'],
    ];
    ?>
    <section class="ll-game-demos" data-ll-game-demos aria-labelledby="ll-game-demos-title">
        <h2 id="ll-game-demos-title">
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="10" width="16" height="12" rx="3"/><path d="M7 10V7a5 5 0 0 1 10 0v3m-5 4v4"/></svg>
            <?php echo esc_html($text['section']); ?>
        </h2>
        <div class="ll-wordset-games-catalog">
            <?php foreach ($cards as $slug => [$title, $image]) : ?>
            <article class="ll-wordset-game-card is-launchable" data-ll-demo-card="<?php echo esc_attr($slug); ?>">
                <div class="ll-wordset-game-card__preview">
                    <img src="<?php echo esc_url(LL_TOOLS_BASE_URL . $image . '?ver=' . LL_TOOLS_VERSION); ?>" alt="" loading="lazy" decoding="async">
                </div>
                <div class="ll-wordset-game-card__body">
                    <h3 class="ll-wordset-game-card__title"><?php echo esc_html($title); ?></h3>
                </div>
                <div class="ll-wordset-game-card__actions">
                    <button type="button" class="ll-wordset-game-card__launch" data-ll-demo-play aria-haspopup="dialog"
                        aria-label="<?php echo esc_attr($text['play'] . ' ' . $title); ?>">
                        <svg width="12" height="14" viewBox="0 0 12 14" fill="currentColor" aria-hidden="true"><path d="M1 0 12 7 1 14Z"/></svg>
                        <?php echo esc_html($text['play']); ?>
                    </button>
                </div>
            </article>
            <?php endforeach; ?>
            <?php if (ll_tools_village_demo_directory() !== '') : ?>
                <article class="ll-wordset-game-card is-launchable" data-ll-demo-card="village">
                    <div class="ll-wordset-game-card__preview">
                        <img src="<?php echo esc_url(home_url('/koyde-bir-gun/card.webp')); ?>" alt="" loading="lazy" decoding="async">
                    </div>
                    <div class="ll-wordset-game-card__body"><h3 class="ll-wordset-game-card__title"><?php echo esc_html($text['village']); ?></h3></div>
                    <div class="ll-wordset-game-card__actions">
                        <a class="ll-wordset-game-card__launch" data-ll-force-hard-nav="1" href="<?php echo esc_url(home_url('/koyde-bir-gun/')); ?>"
                           aria-label="<?php echo esc_attr($text['play'] . ' ' . $text['village']); ?>"><?php echo esc_html($text['play']); ?></a>
                    </div>
                </article>
            <?php endif; ?>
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
