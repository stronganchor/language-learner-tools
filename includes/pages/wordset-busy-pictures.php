<?php
defined('ABSPATH') || exit;

const LL_TOOLS_BUSY_PICTURES_3D_RELEASE_KEY = 'll_tools_busy_pictures_3d_release';
const LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY = 'll_tools_busy_pictures_scenes_v1';
const LL_TOOLS_BUSY_PICTURES_YES_WORD_META_KEY = 'll_tools_busy_pictures_yes_word_id';
const LL_TOOLS_BUSY_PICTURES_NO_WORD_META_KEY = 'll_tools_busy_pictures_no_word_id';
const LL_TOOLS_BUSY_PICTURES_MAX_SCENES = 12;
const LL_TOOLS_BUSY_PICTURES_MIN_TARGETS = 6;
const LL_TOOLS_BUSY_PICTURES_MAX_TARGETS = 40;
const LL_TOOLS_BUSY_PICTURES_MAX_VOICE_ALIASES = 4;
const LL_TOOLS_BUSY_PICTURES_MAX_ACCEPTED_ANSWER_REGIONS = 64;
const LL_TOOLS_BUSY_PICTURES_MAX_REGIONS = 32;
const LL_TOOLS_BUSY_PICTURES_MAX_RING_VERTICES = 128;
const LL_TOOLS_BUSY_PICTURES_MAX_HOLES = 8;
const LL_TOOLS_BUSY_PICTURES_MAX_TARGET_VERTICES = 768;

/**
 * Scene coordinates follow the original image. A word may have multiple
 * polygon or box regions and a legacy percentage box as a fallback.
 */
function ll_tools_busy_pictures_scene_definitions(int $wordset_id): array {
    $stored = get_term_meta($wordset_id, LL_TOOLS_BUSY_PICTURES_SCENES_META_KEY, true);
    return is_array($stored) ? array_slice($stored, 0, LL_TOOLS_BUSY_PICTURES_MAX_SCENES) : [];
}

/** The card needs only an authored scene. Word, recording and learner visibility are checked on Play. */
function ll_tools_busy_pictures_has_authored_scenes(int $wordset_id): bool {
    if ($wordset_id <= 0 || !ll_tools_user_can_view_wordset($wordset_id)) {
        return false;
    }
    foreach (ll_tools_busy_pictures_scene_definitions($wordset_id) as $scene) {
        if (!empty($scene['image_id']) && !empty($scene['id']) && !empty($scene['titles'])
            && is_array($scene['targets'] ?? null) && count($scene['targets']) >= LL_TOOLS_BUSY_PICTURES_MIN_TARGETS) {
            return true;
        }
    }
    return false;
}

function ll_tools_busy_pictures_rotation_key(int $wordset_id): string {
    return wp_hash('busy-pictures:' . get_current_blog_id() . ':' . $wordset_id . ':' . get_current_user_id());
}

function ll_tools_busy_pictures_frontend_catalog(int $wordset_id): array {
    if (!ll_tools_busy_pictures_has_authored_scenes($wordset_id)) {
        return [];
    }
    $text = ll_tools_busy_pictures_text();
    if (!ll_tools_zipa_can_play($wordset_id, ll_tools_zipa_get_settings($wordset_id))) {
        $text['description'] = $text['listen'];
    }
    return [
        'rotationKey' => ll_tools_busy_pictures_rotation_key($wordset_id),
        'request' => [
            'url' => admin_url('admin-ajax.php'), 'wordsetId' => $wordset_id,
            'locale' => ll_tools_current_entity_translation_locale(),
            'nonce' => wp_create_nonce('ll_busy_pictures_' . $wordset_id),
        ],
        'correctSoundUrl' => LL_TOOLS_BASE_URL . 'media/busy-pictures-correct.mp3',
        'transitionSoundUrl' => LL_TOOLS_BASE_URL . 'media/busy-pictures-transition.mp3',
        'text' => $text,
    ];
}

function ll_tools_busy_pictures_image(int $image_id): array {
    $image = get_post($image_id);
    if (!$image instanceof WP_Post || $image->post_type !== 'attachment'
        || !in_array($image->post_status, ['inherit', 'publish'], true) || $image->post_password !== ''
        || !in_array($image->post_mime_type, ['image/webp', 'image/jpeg', 'image/png', 'image/avif'], true)) {
        return [];
    }
    if ($image->post_parent > 0) {
        $parent = get_post($image->post_parent);
        if (!$parent instanceof WP_Post || !is_post_publicly_viewable($parent)
            || $parent->post_password !== '' || !ll_tools_user_can_view_vocab_post($parent)) {
            return [];
        }
    }
    $source = wp_get_attachment_image_src($image_id, 'full');
    $url = is_array($source) ? esc_url_raw((string) $source[0], ['http', 'https']) : '';
    if ($url === '' || (int) $source[1] <= 0 || (int) $source[2] <= 0) {
        return [];
    }
    return ['imageUrl' => $url, 'width' => (int) $source[1], 'height' => (int) $source[2]];
}

function ll_tools_busy_pictures_scene_title(array $titles, string $page_locale = ''): string {
    $locales = $page_locale === '' ? ll_tools_entity_translation_locale_candidates() : [$page_locale, explode('_', $page_locale)[0]];
    foreach (array_unique(array_merge($locales, ['en'])) as $locale) {
        $title = $titles[$locale] ?? null;
        if (is_string($title) && trim($title) !== '') {
            return wp_html_excerpt(sanitize_text_field($title), 120);
        }
    }
    return '';
}

function ll_tools_busy_pictures_box($raw): array {
    if (!is_array($raw) || array_keys($raw) !== [0, 1, 2, 3]) {
        return [];
    }
    $box = [];
    foreach ($raw as $value) {
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0 || (float) $value > 100) {
            return [];
        }
        $box[] = round((float) $value, 3);
    }
    [$left, $top, $width, $height] = $box;
    return $width > 0 && $height > 0
        && round($left + $width, 3) <= 100 && round($top + $height, 3) <= 100 ? $box : [];
}

function ll_tools_busy_pictures_ring($raw): array {
    if (!is_array($raw) || count($raw) < 3 || count($raw) > LL_TOOLS_BUSY_PICTURES_MAX_RING_VERTICES) {
        return [];
    }
    $ring = [];
    foreach ($raw as $point) {
        if (!is_array($point) || array_keys($point) !== [0, 1]) {
            return [];
        }
        $coordinates = [];
        foreach ($point as $value) {
            if (!is_numeric($value) || !is_finite((float) $value) || $value < 0 || $value > 1) {
                return [];
            }
            $coordinates[] = round((float) $value, 6);
        }
        $ring[] = $coordinates;
    }
    if ($ring[0] === end($ring)) {
        array_pop($ring);
    }
    if (count($ring) < 3) {
        return [];
    }

    $area = 0.0;
    $previous = end($ring);
    foreach ($ring as $point) {
        $area += $previous[0] * $point[1] - $point[0] * $previous[1];
        $previous = $point;
    }
    return abs($area) > 1e-12 ? $ring : [];
}

function ll_tools_busy_pictures_ring_contains(array $ring, array $point): bool {
    [$x, $y] = $point;
    $inside = false;
    [$previous_x, $previous_y] = end($ring);
    foreach ($ring as [$next_x, $next_y]) {
        if (($previous_y > $y) !== ($next_y > $y)
            && $x < $next_x + ($previous_x - $next_x) * ($y - $next_y) / ($previous_y - $next_y)) {
            $inside = !$inside;
        }
        [$previous_x, $previous_y] = [$next_x, $next_y];
    }
    return $inside;
}

function ll_tools_busy_pictures_outline_region(array $raw): array {
    $outline = ll_tools_busy_pictures_ring($raw['outline']);
    $raw_holes = $raw['holes'] ?? [];
    if (!$outline || !is_array($raw_holes) || count($raw_holes) > LL_TOOLS_BUSY_PICTURES_MAX_HOLES) {
        return [];
    }
    $region = ['outline' => $outline];
    foreach ($raw_holes as $raw_hole) {
        $hole = ll_tools_busy_pictures_ring($raw_hole);
        if (!$hole) {
            return [];
        }
        foreach ($hole as $point) {
            if (!ll_tools_busy_pictures_ring_contains($outline, $point)) {
                return [];
            }
        }
        $region['holes'][] = $hole;
    }
    return $region;
}

function ll_tools_busy_pictures_regions($raw, bool $is_target = true): array {
    if (!is_array($raw)) {
        return [];
    }
    $regions = [];
    $vertex_count = 0;
    foreach (array_slice($raw, 0, LL_TOOLS_BUSY_PICTURES_MAX_REGIONS) as $definition) {
        if (!is_array($definition)) {
            continue;
        }
        if (array_key_exists('outline', $definition)) {
            $region = ll_tools_busy_pictures_outline_region($definition);
            if (!$region) {
                continue;
            }
            $size = count($region['outline']) + array_sum(array_map('count', $region['holes'] ?? []));
            if ($vertex_count + $size > LL_TOOLS_BUSY_PICTURES_MAX_TARGET_VERTICES) {
                continue;
            }
            $vertex_count += $size;
        } else {
            $box = ll_tools_busy_pictures_box($definition['box'] ?? null);
            if (!$box) {
                continue;
            }
            $region = ['box' => $box];
        }
        $instance = $definition['instance'] ?? null;
        if ($is_target && is_int($instance) && $instance > 0 && $instance <= LL_TOOLS_BUSY_PICTURES_MAX_REGIONS) {
            $region['instance'] = $instance;
        }
        if ($is_target && ($definition['voice_only'] ?? false) === true) {
            $region['voiceOnly'] = true;
        }
        $regions[] = $region;
    }
    return $regions;
}

function ll_tools_busy_pictures_regions_bounds(array $regions): array {
    if (!$regions) {
        return [];
    }
    $left = $top = 100.0;
    $right = $bottom = 0.0;
    foreach ($regions as $region) {
        if (isset($region['box'])) {
            [$x, $y, $w, $h] = $region['box'];
            $left = min($left, $x);
            $top = min($top, $y);
            $right = max($right, $x + $w);
            $bottom = max($bottom, $y + $h);
            continue;
        }
        foreach ($region['outline'] as [$x, $y]) {
            $left = min($left, 100 * $x);
            $top = min($top, 100 * $y);
            $right = max($right, 100 * $x);
            $bottom = max($bottom, 100 * $y);
        }
    }
    return [round($left, 6), round($top, 6), round($right - $left, 6), round($bottom - $top, 6)];
}

function ll_tools_busy_pictures_exit($raw, string $page_locale = ''): array {
    if (!is_array($raw)) {
        return [];
    }
    $regions = ll_tools_busy_pictures_regions($raw['regions'] ?? null, false);
    $box = ll_tools_busy_pictures_regions_bounds($regions) ?: ll_tools_busy_pictures_box($raw['box'] ?? null);
    if (!$box) {
        return [];
    }
    $label = is_array($raw['titles'] ?? null)
        ? ll_tools_busy_pictures_scene_title($raw['titles'], $page_locale)
        : '';
    if ($label === '' && is_string($raw['label'] ?? null)) {
        $label = wp_html_excerpt(sanitize_text_field($raw['label']), 120);
    }
    // Deferred launches already have the page's translated fallback in the browser.
    $exit = ['box' => $box, 'label' => $label === '' && $page_locale === '' ? __('Next scene', 'll-tools-text-domain') : $label];
    if ($regions) {
        $exit['regions'] = $regions;
    }
    $next_id = is_string($raw['nextId'] ?? null) ? sanitize_key($raw['nextId']) : '';
    if ($next_id !== '' && strlen($next_id) <= 40) {
        $exit['nextId'] = $next_id;
    }
    return $exit;
}

/** @return WP_Post[] */
function ll_tools_busy_pictures_word_posts(int $wordset_id, array $word_ids): array {
    if (!$word_ids) {
        return [];
    }
    $posts = get_posts([
        'post_type' => 'words',
        'post_status' => 'publish',
        'has_password' => false,
        'post__in' => $word_ids,
        'posts_per_page' => count($word_ids),
        'no_found_rows' => true,
        'tax_query' => [[
            'taxonomy' => 'wordset',
            'field' => 'term_id',
            'terms' => [$wordset_id],
            'include_children' => false,
        ]],
    ]);
    $visible = ll_tools_filter_viewable_vocab_posts($posts, get_current_user_id(), $complete);
    return $complete ? $visible : [];
}

function ll_tools_busy_pictures_public_audio(int $word_id, string $type): string {
    $audio = ll_tools_wordset_games_get_audio_details($word_id, $type, ['public_only' => true]);
    return esc_url_raw((string) $audio['url'], ['http', 'https']);
}

function ll_tools_busy_pictures_voice_alias_ids($raw, int $word_id): array {
    $ids = [];
    foreach (is_array($raw) ? array_slice($raw, 0, LL_TOOLS_BUSY_PICTURES_MAX_VOICE_ALIASES) : [] as $value) {
        if (!is_int($value) && !is_string($value)) {
            continue;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id && $id !== $word_id) {
            $ids[$id] = true;
        }
    }
    return array_keys($ids);
}

/** Use actual word-category relationships for the words already authorized by the scene. */
function ll_tools_busy_pictures_visible_categories(array $word_ids): array {
    $category_map = ll_tools_get_object_term_ids_map($word_ids, 'word-category', $terms_complete);
    $visible = [];
    $visibility = [];
    foreach ($terms_complete ? $category_map : [] as $id => $categories) {
        foreach ($categories as $category_id) {
            $visibility[$category_id] ??= ll_tools_user_can_view_category($category_id);
            if ($visibility[$category_id]) {
                $visible[$id][] = $category_id;
            }
        }
    }
    return $visible;
}

/** The authored word IDs supply the exact-word scope for ZIPA, as in Self Check. */
function ll_tools_busy_pictures_speech_references(int $wordset_id, array $categories, array $zipa): array {
    $owners = array_map(static fn(array $ids): int => $ids[0], $categories);
    $references = [];
    foreach (array_chunk($owners, LL_TOOLS_ZIPA_ROUND_WORD_LIMIT, true) as $chunk) {
        $references += ll_tools_zipa_hydrate_cards(
            $wordset_id,
            $zipa,
            'speaking-practice',
            array_values(array_unique($chunk)),
            array_fill_keys(array_keys($chunk), 'new'),
            $chunk
        )['speaking-practice'];
    }
    return $references;
}

function ll_tools_busy_pictures_progress_targets(array $categories, int $learner_id): array {
    $ignored = array_fill_keys(ll_tools_get_user_study_goals($learner_id)['ignored_category_ids'], true);
    $names = [];
    $targets = [];
    foreach ($categories as $word_id => $ids) {
        foreach ($ids as $category_id) {
            if (isset($ignored[$category_id])) {
                continue;
            }
            if (!array_key_exists($category_id, $names)) {
                $term = get_term($category_id, 'word-category');
                $names[$category_id] = $term instanceof WP_Term && $term->slug !== 'uncategorized'
                    ? sanitize_text_field($term->name)
                    : null;
            }
            if ($names[$category_id] !== null) {
                $targets[$word_id] = ['categoryId' => $category_id, 'categoryName' => $names[$category_id]];
                break;
            }
        }
    }
    return $targets;
}

function ll_tools_busy_pictures_words(array $posts, array $references): array {
    $words = [];
    foreach ($posts as $post) {
        $id = (int) $post->ID;
        $reference = $references[$id] ?? null;
        $title = sanitize_text_field((string) ($reference['title'] ?? $post->post_title));
        $url = isset($reference['audio'])
            ? esc_url_raw((string) $reference['audio'], ['http', 'https'])
            : ll_tools_busy_pictures_public_audio($id, 'isolation');
        if ($title === '' || $url === '') {
            continue;
        }
        $words[$id] = ['id' => $id, 'label' => $title, 'title' => $title, 'audioUrl' => $url];
        foreach (['introduction', 'question'] as $type) {
            $extra_url = ll_tools_busy_pictures_public_audio($id, $type);
            if ($extra_url !== '') {
                $words[$id][$type . 'Url'] = $extra_url;
            }
        }
        if ($reference !== null && !empty($reference['recording_ipa'])) {
            $words[$id]['recording_ipa'] = $reference['recording_ipa'];
            $words[$id]['ipaVariants'] = $reference['ipaVariants'] ?? [];
        }
    }
    return $words;
}

function ll_tools_busy_pictures_voice_aliases(array $references, array $words): array {
    $aliases = [];
    foreach ($references as $id => $reference) {
        $title = sanitize_text_field((string) ($reference['title'] ?? ''));
        $url = esc_url_raw($reference['audio'] ?? '', ['http', 'https']);
        if ($title === '' || $url === '' || empty($reference['recording_ipa'])) {
            continue;
        }
        $aliases[$id] = [
            'id' => $id,
            'title' => $title,
            'recording_ipa' => $reference['recording_ipa'],
            'ipaVariants' => $reference['ipaVariants'] ?? [],
            'audioUrl' => $url,
        ];
        $introduction = isset($words[$id])
            ? ($words[$id]['introductionUrl'] ?? '')
            : ll_tools_busy_pictures_public_audio($id, 'introduction');
        if ($introduction !== '') {
            $aliases[$id]['introductionUrl'] = $introduction;
        }
    }
    return $aliases;
}

/**
 * Each answer points from an active child instance to an expected instance.
 * Indices follow the sanitized regions. A target with a legacy box has one instance.
 */
function ll_tools_busy_pictures_accepted_answer_regions($raw, int $word_id, array $scene_targets): array {
    if (!is_array($raw)) {
        return [];
    }
    $accepted = [];
    $expected_count = max(1, count($scene_targets[$word_id]['regions']));
    foreach (array_slice($raw, 0, LL_TOOLS_BUSY_PICTURES_MAX_ACCEPTED_ANSWER_REGIONS) as $entry) {
        if (!is_array($entry) || array_keys($entry) !== [0, 1, 2]) {
            continue;
        }
        [$child_id, $child_index, $expected_index] = $entry;
        if (!is_int($child_id) || $child_id === $word_id || !isset($scene_targets[$child_id])
            || !is_int($child_index) || $child_index < 0
            || $child_index >= max(1, count($scene_targets[$child_id]['regions']))
            || !is_int($expected_index) || $expected_index < 0 || $expected_index >= $expected_count) {
            continue;
        }
        $accepted[$child_id . ':' . $child_index] ??= $entry;
    }
    return array_values($accepted);
}

function ll_tools_busy_pictures_tap_effect($raw, int $wordset_id, array $targets): array {
    $type = is_array($raw) ? ($raw['type'] ?? null) : null;
    if (!in_array($type, ['rooster-crow', 'fish-bubbles', 'rabbit-ears'], true)) {
        return [];
    }
    $word_id = filter_var($raw['word_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$word_id || !isset($targets[$word_id])) {
        return [];
    }
    $effect = ['type' => $type, 'wordId' => $word_id];
    if ($type === 'rooster-crow') {
        $effect['soundUrl'] = LL_TOOLS_BASE_URL . 'media/busy-pictures-rooster.mp3';
        $neck_outline = ll_tools_busy_pictures_ring($raw['neck_outline'] ?? null);
        if ($neck_outline) {
            $effect['neckOutline'] = $neck_outline;
        }
    } elseif ($type === 'rabbit-ears') {
        $ears = $raw['ear_outlines'] ?? null;
        if (!is_array($ears) || count($ears) !== 2 || array_keys($ears) !== [0, 1]) {
            return [];
        }
        $outlines = array_map('ll_tools_busy_pictures_ring', $ears);
        if (!$outlines[0] || !$outlines[1]) {
            return [];
        }
        $effect['earOutlines'] = $outlines;
    }
    $action_id = filter_var($raw['action_word_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($action_id && ll_tools_busy_pictures_word_posts($wordset_id, [$action_id])) {
        $url = ll_tools_busy_pictures_public_audio($action_id, 'introduction');
        if ($url !== '') {
            $effect['actionUrl'] = $url;
        }
    }
    return $effect;
}

function ll_tools_busy_pictures_config(int $wordset_id, string $page_locale = ''): array {
    if ($wordset_id <= 0 || !ll_tools_user_can_view_wordset($wordset_id)) {
        return [];
    }
    $scenes = [];
    $tap_effects = [];
    $word_ids = [];
    $voice_alias_ids = [];
    foreach (ll_tools_busy_pictures_scene_definitions($wordset_id) as $definition) {
        if (!is_array($definition) || !is_string($definition['id'] ?? null)
            || !is_array($definition['titles'] ?? null) || !is_array($definition['targets'] ?? null)) {
            continue;
        }
        $id = sanitize_key($definition['id']);
        $title = ll_tools_busy_pictures_scene_title($definition['titles'], $page_locale);
        $image_id = filter_var($definition['image_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === '' || strlen($id) > 40 || isset($scenes[$id]) || $title === '' || !$image_id) {
            continue;
        }
        $image = ll_tools_busy_pictures_image($image_id);
        if (!$image) {
            continue;
        }
        $targets = [];
        foreach (array_slice($definition['targets'], 0, LL_TOOLS_BUSY_PICTURES_MAX_TARGETS) as $target) {
            if (!is_array($target)) {
                continue;
            }
            $word_id = filter_var($target['word_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$word_id || isset($targets[$word_id])) {
                continue;
            }
            $regions = ll_tools_busy_pictures_regions($target['regions'] ?? null);
            $box = ll_tools_busy_pictures_box($target['box'] ?? null) ?: ll_tools_busy_pictures_regions_bounds($regions);
            if (!$box) {
                continue;
            }
            $targets[$word_id] = [
                'box' => $box,
                'regions' => $regions,
                'alias_ids' => ll_tools_busy_pictures_voice_alias_ids($target['voice_alias_word_ids'] ?? null, $word_id),
                'accepted_answers' => $target['accepted_answer_regions'] ?? null,
            ];
        }
        if (count($targets) >= LL_TOOLS_BUSY_PICTURES_MIN_TARGETS) {
            $scenes[$id] = ['id' => $id, 'title' => $title, 'targets' => $targets] + $image;
            $focus_box = ll_tools_busy_pictures_box($definition['focus_box'] ?? null);
            if ($focus_box) {
                $scenes[$id]['focusBox'] = $focus_box;
            }
            $inactive_regions = ll_tools_busy_pictures_regions($definition['inactive_regions'] ?? null, false);
            if ($inactive_regions) {
                $scenes[$id]['inactiveRegions'] = $inactive_regions;
            }
            if (isset($definition['tap_effect'])) {
                $tap_effects[$id] = $definition['tap_effect'];
            }
            $exit = ll_tools_busy_pictures_exit($definition['exit'] ?? null, $page_locale);
            if ($exit) {
                $scenes[$id]['exit'] = $exit;
            }
            $word_ids += array_fill_keys(array_keys($targets), true);
            foreach ($targets as $target) {
                $voice_alias_ids += array_fill_keys($target['alias_ids'], true);
            }
        }
    }
    if (!$scenes) {
        return [];
    }

    $settings = ll_tools_zipa_get_settings($wordset_id);
    $zipa = ll_tools_zipa_can_play($wordset_id, $settings) ? $settings : null;
    $learner_id = ll_tools_zipa_current_user_can_study() ? get_current_user_id() : 0;
    $lookup_ids = $zipa === null ? $word_ids : $word_ids + $voice_alias_ids;
    $posts = array_column(ll_tools_busy_pictures_word_posts($wordset_id, array_keys($lookup_ids)), null, 'ID');
    $categories = ($zipa !== null || $learner_id > 0) ? ll_tools_busy_pictures_visible_categories(array_keys($posts)) : [];
    $references = $zipa === null ? [] : ll_tools_busy_pictures_speech_references($wordset_id, $categories, $zipa);
    $words = ll_tools_busy_pictures_words(array_intersect_key($posts, $word_ids), $references);
    $voice_aliases = ll_tools_busy_pictures_voice_aliases(array_intersect_key($references, $voice_alias_ids), $words);
    $progress_targets = $learner_id > 0 && $words
        ? ll_tools_busy_pictures_progress_targets(array_intersect_key($categories, $words), $learner_id)
        : [];
    $progress_categories = [];
    $statuses_complete = false;
    $statuses = $learner_id > 0 && $words
        ? ll_tools_wordset_games_speaking_statuses($learner_id, array_keys($words), true, $statuses_complete)
        : [];
    $recording_types = $progress_targets ? ll_tools_get_word_practice_recording_types_map(array_keys($progress_targets)) : [];
    foreach ($scenes as $id => &$scene) {
        $targets = [];
        $scene_progress_categories = [];
        $learned_count = 0;
        $scene_targets = array_intersect_key($scene['targets'], $words);
        foreach ($scene_targets as $word_id => $target) {
            $payload = $words[$word_id] + ['box' => $target['box']];
            if ($target['regions']) {
                $payload['regions'] = $target['regions'];
            }
            $accepted_answers = ll_tools_busy_pictures_accepted_answer_regions($target['accepted_answers'], $word_id, $scene_targets);
            if ($accepted_answers) {
                $payload['acceptedAnswerRegions'] = $accepted_answers;
            }
            if (isset($progress_targets[$word_id])) {
                $payload += $progress_targets[$word_id];
                $payload['isNew'] = $statuses_complete && !isset($statuses[$word_id]);
                $payload['practiceRecordingTypes'] = $recording_types[$word_id] ?? [];
                $scene_progress_categories[$payload['categoryId']] = true;
            }
            foreach ($target['alias_ids'] as $alias_id) {
                if (isset($voice_aliases[$alias_id])) {
                    $payload['voiceAliases'][] = $voice_aliases[$alias_id];
                }
            }
            $targets[] = $payload;
            $learned_count += ($statuses[$word_id] ?? '') === 'mastered' ? 1 : 0;
        }
        if (count($targets) < LL_TOOLS_BUSY_PICTURES_MIN_TARGETS) {
            unset($scenes[$id]);
        } else {
            $scene['targets'] = $targets;
            $scene['learnedCount'] = $learned_count;
            $effect = ll_tools_busy_pictures_tap_effect($tap_effects[$id] ?? null, $wordset_id, $scene_targets);
            if ($effect) {
                $scene['tapEffect'] = $effect;
            }
            $progress_categories += $scene_progress_categories;
        }
    }
    unset($scene);
    if (!$scenes) {
        return [];
    }

    foreach ($scenes as $id => $scene) {
        $next_id = $scene['exit']['nextId'] ?? null;
        if ($next_id !== null && ($next_id === $id || !isset($scenes[$next_id]))) {
            unset($scenes[$id]['exit']['nextId']);
        }
    }
    $config = [
        'scenes' => array_values($scenes),
        'rotationKey' => ll_tools_busy_pictures_rotation_key($wordset_id),
        'speech' => $zipa === null ? null : [
            'modelManifestUrl' => $zipa['browserModelManifestUrl'],
            'matcher' => $zipa['matcher'],
        ],
        'progress' => $progress_categories ? [
            'wordsetId' => $wordset_id,
            'categoryIds' => array_keys($progress_categories),
            'signedIn' => true,
        ] : null,
        'text' => ll_tools_busy_pictures_text(),
        'correctSoundUrl' => LL_TOOLS_BASE_URL . 'media/busy-pictures-correct.mp3',
        'transitionSoundUrl' => LL_TOOLS_BASE_URL . 'media/busy-pictures-transition.mp3',
    ];
    $answer_recordings = [
        'yesUrl' => LL_TOOLS_BUSY_PICTURES_YES_WORD_META_KEY,
        'noUrl' => LL_TOOLS_BUSY_PICTURES_NO_WORD_META_KEY,
    ];
    foreach ($answer_recordings as $field => $meta_key) {
        $word_id = filter_var(get_term_meta($wordset_id, $meta_key, true), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if (!$word_id || !ll_tools_busy_pictures_word_posts($wordset_id, [$word_id])) {
            continue;
        }
        $url = ll_tools_busy_pictures_public_audio($word_id, 'isolation');
        if ($url !== '') {
            $config[$field] = $url;
        }
    }
    return $config;
}

function ll_tools_busy_pictures_text(): array {
    return [
        'title' => __('Busy Pictures', 'll-tools-text-domain'),
        'description' => __('Tap or say something you see.', 'll-tools-text-domain'),
        'close' => __('Close', 'll-tools-text-domain'),
        'next' => __('Next scene', 'll-tools-text-domain'),
        'listen' => __('Tap something to hear its word.', 'll-tools-text-domain'),
        /* translators: %s: matched word. */
        'matched' => __('You found %s!', 'll-tools-text-domain'),
        'loading' => __('Loading…', 'll-tools-text-domain'),
        'imageFailed' => __('This picture could not load.', 'll-tools-text-domain'),
        'unavailable' => __('Game is unavailable right now.', 'll-tools-text-domain'),
        'tryAgain' => __('Try again', 'll-tools-text-domain'),
        'enableMic' => __('Enable microphone', 'll-tools-text-domain'),
        'muteMic' => __('Mute microphone', 'll-tools-text-domain'),
        /* translators: %s: download size, e.g. 56 MB. */
        'download' => __('Download the %s speech model', 'll-tools-text-domain'),
        'downloadWithoutSize' => __('Enable speaking', 'll-tools-text-domain'),
        'recording' => __('Microphone recording…', 'll-tools-text-domain'),
        'recognizing' => __('Listening for a match…', 'll-tools-text-domain'),
        'audioFailed' => __('Something went wrong. Please try again.', 'll-tools-text-domain'),
    ];
}

function ll_tools_busy_pictures_scene_count_label(int $count): string {
    /* translators: %s: number of available scenes. */
    return sprintf(_n('%s scene', '%s scenes', $count, 'll-tools-text-domain'), number_format_i18n($count));
}

function ll_tools_busy_pictures_load_ajax(): void {
    $id = filter_var($_POST['wordset_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id || !ll_tools_user_can_view_wordset($id)) {
        wp_send_json_error(['code' => 'game_unavailable'], 404);
    }
    $scope = $_POST['scope'] ?? '';
    if (!is_string($scope) || !hash_equals(ll_tools_busy_pictures_rotation_key($id), $scope)) {
        wp_send_json_error(['code' => 'profile_changed'], 409);
    }
    $action = 'll_busy_pictures_' . $id;
    if (!check_ajax_referer($action, 'nonce', false)) {
        $renewal = ll_tools_is_same_origin_ajax_post() ? ['code' => 'invalid_nonce', 'nonce' => wp_create_nonce($action)] : [];
        wp_send_json_error($renewal, 403);
    }
    $locale = isset($_POST['locale']) && is_string($_POST['locale'])
        ? ll_tools_normalize_entity_translation_locale(wp_unslash($_POST['locale'])) : '';
    $switched = $locale !== '' && switch_to_locale($locale);
    try {
        $config = ll_tools_busy_pictures_config($id, $locale);
        if ($config) {
            $config['sceneCountLabel'] = ll_tools_busy_pictures_scene_count_label(count($config['scenes']));
        }
    } finally {
        if ($switched) {
            restore_previous_locale();
        }
    }
    if (!$config) {
        wp_send_json_error(['code' => 'game_unavailable'], 404);
    }
    wp_send_json_success($config);
}
add_action('wp_ajax_ll_busy_pictures_load', 'll_tools_busy_pictures_load_ajax');
add_action('wp_ajax_nopriv_ll_busy_pictures_load', 'll_tools_busy_pictures_load_ajax');

function ll_tools_busy_pictures_enqueue(array $config): void {
    if (!$config) {
        return;
    }
    if (is_user_logged_in()) {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        if (!headers_sent()) {
            nocache_headers();
        }
    }
    ll_enqueue_asset_by_timestamp('/js/busy-pictures-mic.js', 'll-busy-pictures-mic-js', [], true);
    ll_enqueue_asset_by_timestamp('/js/busy-pictures-audio.js', 'll-busy-pictures-audio-js', ['ll-busy-pictures-mic-js'], true);
    ll_enqueue_asset_by_timestamp('/js/busy-pictures-effects.js', 'll-busy-pictures-effects-js', [], true);
    $deps = ['ll-busy-pictures-audio-js', 'll-busy-pictures-effects-js', 'll-wordset-pages-js'];
    if (wp_script_is('ll-zipa-games', 'enqueued')) {
        $deps[] = 'll-zipa-games';
    }
    ll_enqueue_asset_by_timestamp('/js/busy-pictures.js', 'll-busy-pictures-js', $deps, true);
    ll_enqueue_asset_by_timestamp('/css/busy-pictures.css', 'll-busy-pictures-css', ['ll-wordset-pages-css']);
    wp_add_inline_script('ll-busy-pictures-js', 'window.llToolsBusyPictures = ' . wp_json_encode(
        $config,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) . ';', 'before');
}

/**
 * A release is a self-contained, anonymous game served by this site. Never derive
 * script paths or links from an arbitrary URL or fall back to another course.
 */
function ll_tools_busy_pictures_render_3d_card(int $wordset_id): void {
    $release = get_term_meta($wordset_id, LL_TOOLS_BUSY_PICTURES_3D_RELEASE_KEY, true);
    if (!is_array($release) || !is_string($release['id'] ?? null)
        || !preg_match('/\A[a-f0-9]{16}\z/', $release['id'])
        || !is_int($release['places'] ?? null) || $release['places'] < 1
        || get_term_meta($wordset_id, 'll_wordset_visibility', true) !== 'public') {
        return;
    }

    $path = '/ll-games/' . $wordset_id . '/' . $release['id'] . '/';
    if (!is_readable(WP_CONTENT_DIR . $path . 'index.html') || !is_readable(WP_CONTENT_DIR . $path . 'cover.webp')) {
        return;
    }
    $url = content_url($path);
    $title = __('Busy Pictures 3D', 'll-tools-text-domain');
    /* translators: %d is the number of places to explore. */
    $count = sprintf(_n('%d place', '%d places', $release['places'], 'll-tools-text-domain'), $release['places']);
    ?>
    <article class="ll-wordset-game-card is-launchable" data-ll-busy-pictures-3d-card>
        <div class="ll-wordset-game-card__preview">
            <img src="<?php echo esc_url($url . 'cover.webp'); ?>" alt="" loading="lazy" decoding="async">
        </div>
        <div class="ll-wordset-game-card__body">
            <h2 class="ll-wordset-game-card__title"><?php echo esc_html($title); ?></h2>
            <p class="ll-wordset-game-card__description"><?php esc_html_e('Explore in 3D. Tap to hear a word, then listen and find it.', 'll-tools-text-domain'); ?></p>
            <p class="ll-wordset-game-card__status"><?php echo esc_html($count); ?></p>
        </div>
        <div class="ll-wordset-game-card__actions">
            <a class="ll-wordset-game-card__launch" href="<?php echo esc_url($url . 'index.html'); ?>"><?php echo esc_html_x('Play', 'launch game action', 'll-tools-text-domain'); ?><span class="screen-reader-text"> <?php echo esc_html($title); ?></span></a>
        </div>
    </article>
    <?php
}

function ll_tools_busy_pictures_render_card(array $config): void {
    $count_label = !empty($config['scenes']) ? ll_tools_busy_pictures_scene_count_label(count($config['scenes'])) : '';
    ?>
    <article class="ll-wordset-game-card is-launchable" data-ll-busy-pictures-card>
        <?php echo ll_tools_wordset_games_render_catalog_preview('busy-pictures'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <div class="ll-wordset-game-card__body">
            <h2 class="ll-wordset-game-card__title"><?php echo esc_html($config['text']['title']); ?></h2>
            <p class="ll-wordset-game-card__description"><?php echo esc_html($config['text']['description']); ?></p>
            <p class="ll-wordset-game-card__status" data-ll-busy-pictures-status<?php if ($count_label === '') echo ' hidden'; ?>><?php echo esc_html($count_label); ?></p>
        </div>
        <div class="ll-wordset-game-card__actions">
            <button type="button" class="ll-wordset-game-card__launch" data-ll-busy-pictures-open aria-haspopup="dialog"<?php disabled(!empty($config['preview_only'])); ?>>
                <?php echo esc_html_x('Play', 'launch game action', 'll-tools-text-domain'); ?>
            </button>
        </div>
    </article>
    <?php
}
