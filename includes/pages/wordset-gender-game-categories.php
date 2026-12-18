<?php

defined('ABSPATH') || exit;

const LL_TOOLS_GENDER_GAME_MAX_CATEGORY_WORDS = 60;

function ll_tools_gender_game_request_key(WP_Term $wordset): string {
    return implode(':', [get_current_blog_id(), get_current_user_id(), $wordset->term_id]);
}

function ll_tools_gender_game_gender_options(WP_Term $wordset): array {
    return ll_tools_child_profile_allows_advanced_quizzes() ? ll_tools_wordset_game_gender_options($wordset) : [];
}

/** Shared role mapping for the gender quiz and Hungry Monsters, each with its own age check. */
function ll_tools_wordset_game_gender_options(WP_Term $wordset): array {
    $wordset_id = (int) $wordset->term_id;
    if ($wordset->taxonomy !== 'wordset' || !ll_tools_wordset_has_grammatical_gender($wordset_id)
        || !ll_tools_user_can_view_wordset($wordset)) {
        return [];
    }
    $configured = ll_tools_wordset_get_gender_options($wordset_id, $complete);
    if (!$complete || count($configured) < 2) {
        return [];
    }

    $roles = [];
    foreach ($configured as $i => $option) {
        $roles[$i] = ll_tools_wordset_get_gender_role_for_option($option, $i, $configured);
    }
    $counts = array_count_values($roles);
    $options = [];
    foreach ($configured as $i => $option) {
        $role = $roles[$i];
        $options[$option] = [
            'key' => $role !== 'other' && $counts[$role] === 1 ? $role : 'option-' . substr(md5($option), 0, 12),
            'label' => ll_tools_wordset_format_gender_display_label($option),
            'role' => $role,
        ];
    }
    return $options;
}

function ll_tools_gender_game_allowed_category(WP_Term $wordset, int $category_id, array $ignored): ?WP_Term {
    if ($category_id <= 0 || in_array($category_id, $ignored, true)) {
        return null;
    }
    $category = get_term($category_id, 'word-category');
    if (!$category instanceof WP_Term || !ll_tools_user_can_view_category($category, 0, $visible) || !$visible) {
        return null;
    }
    $owner = ll_tools_get_category_wordset_owner_id($category, $owner_complete);
    return $owner_complete && (!$owner || $owner === (int) $wordset->term_id) ? $category : null;
}

function ll_tools_gender_game_ignored_categories(): array {
    $user_id = get_current_user_id();
    $goals = $user_id > 0 ? ll_tools_get_user_study_goals($user_id) : [];
    return wp_parse_id_list((array) ($goals['ignored_category_ids'] ?? []));
}

/**
 * Select only marked vocabulary inside the exact wordset and direct category scope.
 * The first gender metadata row is the one WordPress exposes to the editors.
 */
function ll_tools_gender_game_marked_rows(
    WP_Term $wordset,
    array $options,
    int $category_id,
    ?array $target_word_ids,
    int $limit,
    int $after_category = 0
): array {
    global $wpdb;

    $configured = array_map('strval', array_keys($options));
    $values = $configured;
    foreach (ll_tools_wordset_get_gender_role_aliases() as $aliases) {
        foreach ($aliases as $alias) {
            if (isset($options[ll_tools_wordset_normalize_gender_value_for_options($alias, $configured)])) {
                $values[] = $alias;
            }
        }
    }
    // Some WordPress databases store UTF-8 application bytes written through a
    // latin1 connection. Match both the Unicode value and its stored legacy
    // spelling independently of the connection used for this request.
    $values = array_values(array_unique(array_map('bin2hex', $values)));
    $unicode = 'LOWER(CONVERT(UNHEX(%s) USING utf8mb4))';
    $latin1 = 'LOWER(CONVERT(CONVERT(UNHEX(%s) USING latin1) USING utf8mb4))';
    $in_values = implode(',', array_fill(0, count($values), "$unicode,$latin1"));
    $params = [(int) $wordset->term_id];
    foreach ($values as $value) {
        $params[] = $value;
        $params[] = $value;
    }
    $clean_gender = 'CONVERT(gender.meta_value USING utf8mb4)';
    foreach (['EFB88E', 'EFB88F'] as $selector) {
        $clean_gender = "REPLACE(REPLACE($clean_gender, CONVERT(0x$selector USING utf8mb4), ''),"
            . " CONVERT(CONVERT(0x$selector USING latin1) USING utf8mb4), '')";
    }
    $scope = '';
    if ($category_id > 0) {
        $scope .= ' AND category_tt.term_id = %d';
        $params[] = $category_id;
    } elseif ($after_category > 0) {
        $scope .= ' AND category_tt.term_id > %d';
        $params[] = $after_category;
    }
    if ($target_word_ids !== null) {
        if (!$target_word_ids) {
            return [];
        }
        $ids = implode(',', array_fill(0, count($target_word_ids), '%d'));
        $scope .= " AND word.ID IN ($ids)";
        $params = array_merge($params, $target_word_ids);
    }
    $hidden_words = ll_tools_child_profile_hidden_content_ids('words');
    if ($hidden_words) {
        $ids = implode(',', array_fill(0, count($hidden_words), '%d'));
        $scope .= " AND word.ID NOT IN ($ids)";
        $params = array_merge($params, $hidden_words);
    }
    $hidden_categories = ll_tools_child_profile_hidden_category_ids();
    if ($hidden_categories) {
        $ids = implode(',', array_fill(0, count($hidden_categories), '%d'));
        $scope .= " AND NOT EXISTS (
            SELECT 1 FROM {$wpdb->term_relationships} hidden_rel
            INNER JOIN {$wpdb->term_taxonomy} hidden_tt ON hidden_tt.term_taxonomy_id = hidden_rel.term_taxonomy_id
            WHERE hidden_rel.object_id = word.ID AND hidden_tt.taxonomy = 'word-category' AND hidden_tt.term_id IN ($ids)
        )";
        $params = array_merge($params, $hidden_categories);
    }

    $columns = $category_id > 0
        ? 'word.ID, HEX(CONVERT(gender.meta_value USING utf8mb4)) AS unicode_hex, HEX(CONVERT(gender.meta_value USING latin1)) AS legacy_hex'
        : 'DISTINCT category_tt.term_id AS ID';
    $order = 'category_tt.term_id ASC';
    if ($category_id > 0) {
        $order = $target_word_ids === null ? 'RAND()' : 'word.ID ASC';
    }
    $params[] = $limit;
    $sql = $wpdb->prepare(
        "SELECT $columns
         FROM {$wpdb->term_taxonomy} wordset_tt
         INNER JOIN {$wpdb->term_relationships} wordset_rel ON wordset_rel.term_taxonomy_id = wordset_tt.term_taxonomy_id
         INNER JOIN {$wpdb->posts} word ON word.ID = wordset_rel.object_id
         INNER JOIN {$wpdb->postmeta} gender ON gender.post_id = word.ID AND gender.meta_key = 'll_grammatical_gender'
         INNER JOIN {$wpdb->term_relationships} category_rel ON category_rel.object_id = word.ID
         INNER JOIN {$wpdb->term_taxonomy} category_tt
             ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id AND category_tt.taxonomy = 'word-category'
         WHERE wordset_tt.taxonomy = 'wordset' AND wordset_tt.term_id = %d
           AND word.post_type = 'words' AND word.post_status = 'publish' AND word.post_password = ''
           AND BINARY LOWER(TRIM($clean_gender)) IN ($in_values)
           AND gender.meta_id = (
               SELECT MIN(first_gender.meta_id) FROM {$wpdb->postmeta} first_gender
               WHERE first_gender.post_id = word.ID AND first_gender.meta_key = 'll_grammatical_gender'
           )
           $scope
         ORDER BY $order LIMIT %d",
        $params
    );
    return (array) $wpdb->get_results($sql, ARRAY_A);
}

/** Discover category names without loading a wordset's images or recordings. */
function ll_tools_gender_game_category_choices(WP_Term $wordset): array {
    $options = ll_tools_gender_game_gender_options($wordset);
    if (!$options) {
        return [];
    }
    static $choices_by_scope = [];
    $scope = ll_tools_gender_game_request_key($wordset) . ':' . ll_tools_current_entity_translation_locale();
    if (isset($choices_by_scope[$scope])) {
        return $choices_by_scope[$scope];
    }

    $ids = [];
    $after_category = 0;
    do {
        $rows = ll_tools_gender_game_marked_rows($wordset, $options, 0, null, 500, $after_category);
        $page = array_map('intval', array_column($rows, 'ID'));
        $ids = array_merge($ids, $page);
        $after_category = $page ? end($page) : 0;
    } while (count($page) === 500);
    if (!$ids) {
        return [];
    }
    $terms = get_terms(['taxonomy' => 'word-category', 'include' => $ids, 'hide_empty' => false]);
    if (!is_array($terms)) {
        return [];
    }
    $wordset_id = (int) $wordset->term_id;
    $ignored = ll_tools_gender_game_ignored_categories();
    $choices = [];
    foreach ($terms as $term) {
        $id = (int) $term->term_id;
        if (ll_tools_gender_game_allowed_category($wordset, $id, $ignored)) {
            $choices[] = [
                'id' => $id,
                'label' => ll_tools_get_category_display_name($term, ['wordset_ids' => [$wordset_id]]) ?: (string) $term->name,
            ];
        }
    }
    return $choices_by_scope[$scope] = $choices;
}

/** Return exact, ordered word ID => gender key matches without looking up any recordings. */
function ll_tools_gender_game_word_candidates(
    WP_Term $wordset,
    int $category_id,
    ?array $target_word_ids = null,
    int $limit = 24
): array {
    return ll_tools_wordset_game_gender_candidates(
        $wordset, ll_tools_gender_game_gender_options($wordset), $category_id, $target_word_ids, $limit
    );
}

/** Resolve only the requested category and word window using the game's allowed options. */
function ll_tools_wordset_game_gender_candidates(
    WP_Term $wordset,
    array $options,
    int $category_id,
    ?array $target_word_ids,
    int $limit
): array {
    if (!$options || !ll_tools_gender_game_allowed_category($wordset, $category_id, ll_tools_gender_game_ignored_categories())) {
        return [];
    }
    $limit = max(1, min(LL_TOOLS_GENDER_GAME_MAX_CATEGORY_WORDS, $limit));
    $selected = $target_word_ids === null
        ? null
        : array_slice(wp_parse_id_list($target_word_ids), 0, LL_TOOLS_GENDER_GAME_MAX_CATEGORY_WORDS);
    $rows = ll_tools_gender_game_marked_rows(
        $wordset,
        $options,
        $category_id,
        $selected,
        $selected === null ? $limit : count($selected)
    );
    $configured = array_map('strval', array_keys($options));
    $matches = [];
    foreach ($rows as $row) {
        foreach (['unicode_hex', 'legacy_hex'] as $encoding) {
            $raw = hex2bin($row[$encoding] ?? '');
            if (!$raw || !preg_match('//u', $raw)) {
                continue;
            }
            $value = ll_tools_wordset_normalize_gender_value_for_options($raw, $configured);
            if (isset($options[$value])) {
                $matches[(int) $row['ID']] = $options[$value]['key'];
                break;
            }
        }
    }
    if ($selected === null) {
        return $matches;
    }
    $ordered = [];
    foreach ($selected as $word_id) {
        if (isset($matches[$word_id])) {
            $ordered[$word_id] = $matches[$word_id];
        }
    }
    return array_slice($ordered, 0, $limit, true);
}

function ll_tools_gender_game_audio_speaker(WP_Post $audio): int {
    return (int) get_post_meta($audio->ID, 'speaker_user_id', true) ?: (int) $audio->post_author;
}

/**
 * Make the authored Bingöl Merkez agreement samples available to other lessons in the same dialect.
 * Confirm that both published, reviewed source sentences still match the clips checked by the editor.
 */
function ll_tools_gender_game_agreement_samples(WP_Term $wordset): array {
    $wordset_id = (int) $wordset->term_id;
    if ($wordset->slug !== 'bingol-merkez') {
        return [];
    }
    static $samples_by_scope = [];
    $scope = ll_tools_gender_game_request_key($wordset);
    if (isset($samples_by_scope[$scope])) {
        return $samples_by_scope[$scope];
    }
    $pilot = require LL_TOOLS_BASE_PATH . 'includes/data/wordset-gender-game-pilot.php';
    return $samples_by_scope[$scope] = $wordset_id === (int) $pilot['wordset_id']
        ? ll_tools_gender_game_verify_agreement_samples($wordset, $pilot)
        : [];
}

function ll_tools_gender_game_verify_agreement_samples(WP_Term $wordset, array $pilot): array {
    $wordset_id = (int) $wordset->term_id;
    $category_id = (int) ($pilot['category_id'] ?? 0);
    if ($wordset->taxonomy !== 'wordset' || !ll_tools_user_can_view_wordset($wordset)
        || !ll_tools_gender_game_allowed_category($wordset, $category_id, [])) {
        return [];
    }

    $rows = array_column($pilot['items'], null, 'word_id');
    $sources = $pilot['agreement_choices']['question'] ?? [];
    $source_words = wp_parse_id_list(array_column($sources, 'word_id'));
    $visible = array_column(ll_tools_busy_pictures_word_posts($wordset_id, $source_words), null, 'ID');
    $memberships = ll_tools_get_object_term_ids_map(array_keys($visible), 'word-category', $complete);
    if (!$complete) {
        return [];
    }
    $samples = [];
    $noun_clips = [];
    $speakers = [];
    foreach (['masculine', 'feminine'] as $role) {
        $source = $sources[$role] ?? [];
        $word_id = (int) ($source['word_id'] ?? 0);
        $row = $rows[$word_id] ?? [];
        $text = trim((string) ($source['text'] ?? ''));
        if (!$row || $text === '') {
            return [];
        }
        $audio_id = (int) $row['sentence_audio_id'];
        $audio = get_post($audio_id);
        $sentence = (string) ($row['source_transcript'] ?? $row['sentence_text']);
        if (!isset($visible[$word_id]) || !in_array($category_id, $memberships[$word_id] ?? [], true)
            || !$audio instanceof WP_Post
            || ll_tools_gender_game_recording_path($audio_id, $word_id, 'question') !== $row['source_audio_path']
            || trim((string) get_post_meta($audio_id, 'recording_text', true)) !== $sentence) {
            return [];
        }
        $url = ll_tools_gender_game_clip_url($source['clip']);
        $speaker = ll_tools_gender_game_audio_speaker($audio);
        if ($url === '' || !$speaker) {
            return [];
        }
        $samples[$role] = ['text' => $text, 'url' => $url];
        $noun_clips[$role] = ll_tools_gender_game_clip_url((string) ($row['noun_clip'] ?? ''));
        $speakers[$speaker] = true;
    }
    if (count($speakers) !== 1) {
        return [];
    }
    return [
        'samples' => $samples,
        'speaker' => (int) array_key_first($speakers),
        'noun_clips' => array_filter($noun_clips),
        'cloze_tail' => ll_tools_gender_game_clip_url((string) ($pilot['question_cloze_tail'] ?? '')),
    ];
}

/** Get current public, reviewed recordings for only the chosen words. */
function ll_tools_gender_game_reviewed_audio(array $word_ids, int $agreement_speaker): array {
    if (!$word_ids) {
        return [];
    }
    $posts = get_posts([
        'post_type' => 'word_audio',
        'post_status' => 'publish',
        'has_password' => false,
        'post_parent__in' => $word_ids,
        'posts_per_page' => count($word_ids) * 12,
        'orderby' => 'ID',
        'order' => 'DESC',
        'no_found_rows' => true,
        'suppress_filters' => true,
    ]);
    $recordings = [];
    foreach ($posts as $audio) {
        $id = (int) $audio->ID;
        $word_id = (int) $audio->post_parent;
        $type = ll_tools_wordset_games_get_audio_recording_type($audio);
        if (!in_array($type, ['isolation', 'question', 'introduction'], true)
            || ll_tools_wordset_page_recording_text_review_is_pending($id)) {
            continue;
        }
        $preferred = $agreement_speaker > 0 && ll_tools_gender_game_audio_speaker($audio) === $agreement_speaker;
        if (isset($recordings[$word_id][$type]) && (!$preferred || $recordings[$word_id][$type]['preferred'])) {
            continue;
        }
        $text = trim((string) get_post_meta($id, 'recording_text', true));
        $path = trim((string) get_post_meta($id, 'audio_file_path', true));
        $url = $path !== '' ? esc_url_raw(ll_tools_resolve_audio_file_url($path), ['http', 'https']) : '';
        if ($url !== '' && ($type === 'isolation' || $text !== '')) {
            $recordings[$word_id][$type] = ['text' => $text, 'url' => $url, 'preferred' => $preferred];
        }
    }
    return $recordings;
}

/**
 * Share this dialect's checked recordings of the same question frame.
 * Complete feedback always comes from the target word's own reviewed question.
 */
function ll_tools_gender_game_shared_question(array $item, array $isolation, array $question, array $agreement): array {
    $role = $item['gender'];
    $opposite = $role === 'masculine' ? 'feminine' : 'masculine';
    $sample = $agreement['samples'][$role] ?? [];
    $distractor = $agreement['samples'][$opposite] ?? [];
    $noun = trim((string) ($isolation['text'] ?? ''));
    $word = $sample['text'] ?? '';
    $alternative = $distractor['text'] ?? '';
    $tail = $agreement['cloze_tail'] ?? '';
    $noun_clip = $agreement['noun_clips'][$role] ?? '';
    if (!$item['agreementSampleEligible'] || empty($question['preferred']) || empty($question['url'])
        || $noun === '' || $word === '' || $alternative === '' || !$tail || !$noun_clip) {
        return [];
    }
    $sentence = preg_replace('/\s+/u', ' ', trim($question['text']));
    $pattern = '/^' . preg_quote($noun . ' ' . $word . ' ça da', '/') . '[.!?]*$/iuD';
    if (!$sentence || !preg_match($pattern, $sentence)) {
        return [];
    }

    return [
        'frame' => 'question',
        'sentence' => $question['url'],
        'sentenceText' => $question['text'],
        'nounClip' => $noun_clip,
        'nounMaskedText' => '{blank} ' . $word . ' ça da',
        'agreementClip' => $tail,
        'agreementPromptIsolation' => true,
        'alternateText' => $noun . ' ' . $alternative . ' ça da',
        'agreementChoice' => $sample['url'],
        'alternateAgreementChoice' => $distractor['url'],
    ];
}

/** Offer the pictured word contrast even if the assigned targets share one gender. */
function ll_tools_gender_game_add_question_foils(WP_Term $wordset, array $items): array {
    $roles = [];
    $target_ids = array_column($items, 'wordId');
    foreach ($items as $item) {
        if ($item['frame'] === 'question' && !empty($item['nounClip']) && !empty($item['image']) && !empty($item['isolation'])) {
            $roles[$item['gender']] = true;
        }
    }
    if (count($roles) !== 1) {
        return $items;
    }
    $pilot = ll_tools_gender_game_pilot($wordset);
    $foils = array_filter($pilot['items'] ?? [], static fn(array $item): bool =>
        $item['frame'] === 'question' && empty($roles[$item['gender']]) && !in_array($item['wordId'], $target_ids, true));
    return array_merge($items, array_slice($foils, 0, 3));
}

/** Materialize reviewed audio for bounded, authorized target words. */
function ll_tools_gender_game_category_payload(
    WP_Term $wordset,
    int $category_id,
    ?array $target_word_ids = null,
    int $limit = 24
): array {
    $matches = ll_tools_gender_game_word_candidates($wordset, $category_id, $target_word_ids, $limit);
    if (!$matches) {
        return [];
    }
    $wordset_id = (int) $wordset->term_id;
    $posts = array_column(ll_tools_busy_pictures_word_posts($wordset_id, array_keys($matches)), null, 'ID');
    if (!$posts) {
        return [];
    }
    $category = get_term($category_id, 'word-category');
    $options = array_column(ll_tools_gender_game_gender_options($wordset), null, 'key');
    $agreement = isset($options['masculine'], $options['feminine']) ? ll_tools_gender_game_agreement_samples($wordset) : [];
    $samples = $agreement['samples'] ?? [];
    $noun_terms = $samples ? ll_tools_get_object_term_slugs_map(array_keys($posts), 'part_of_speech') : [];
    $recordings = ll_tools_gender_game_reviewed_audio(array_keys($posts), $agreement['speaker'] ?? 0);

    $items = [];
    foreach (array_intersect_key($matches, $posts) as $id => $key) {
        $audio = $recordings[$id] ?? [];
        $isolation = $audio['isolation'] ?? [];
        $answer = $audio['introduction'] ?? $audio['question'] ?? [];
        $word_text = ($isolation['text'] ?? '') ?: ll_tools_get_word_target_text($id, true, [$wordset_id]);
        $image = ll_tools_get_effective_word_image_data_for_word($id, 'medium_large', true);
        $photo = ll_tools_busy_pictures_image((int) ($image['attachment_id'] ?? 0));
        if (!$photo && $word_text === '' && empty($isolation['url'])) {
            continue;
        }
        $item = [
            'wordId' => $id,
            'categoryId' => $category_id,
            'frame' => 'gender',
            'gender' => $key,
            'genderRole' => $options[$key]['role'],
            'wordText' => $word_text,
            'wordTextFromIsolation' => !empty($isolation['text']),
            'image' => $photo ? (esc_url_raw((string) ($image['url'] ?? ''), ['http', 'https']) ?: $photo['imageUrl']) : '',
            'isolation' => $isolation['url'] ?? '',
            'sentence' => $answer['url'] ?? '',
            'sentenceText' => $answer['text'] ?? '',
            'question' => $audio['question']['url'] ?? '',
            'agreementSampleEligible' => isset($samples[$key]) && !empty($isolation['preferred'])
                && in_array('noun', $noun_terms[$id] ?? [], true),
        ];
        $items[] = ll_tools_gender_game_shared_question($item, $isolation, $audio['question'] ?? [], $agreement) + $item;
    }
    if (!$items) {
        return [];
    }
    return [
        'categoryId' => $category_id,
        'category' => ll_tools_get_category_display_name($category, ['wordset_ids' => [$wordset_id]]) ?: (string) $category->name,
        'wordLanguage' => ll_tools_resolve_language_code_from_label(ll_tools_get_wordset_target_language([$wordset_id]), 'lower'),
        'genderOptions' => array_values($options),
        'agreementSamples' => $samples,
        'items' => $items,
    ];
}
