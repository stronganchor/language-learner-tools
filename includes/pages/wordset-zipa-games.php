<?php
defined('ABSPATH') || exit;

function ll_tools_zipa_can_play(int $wordset_id, array $settings): bool {
    if (empty($settings['enabled']) || !ll_tools_user_can_view_wordset($wordset_id)) {
        return false;
    }
    switch ($settings['audience'] ?? 'learners') {
        case 'everyone':
            return true;
        case 'managers':
            return ll_tools_zipa_current_user_can_study()
                && ll_tools_user_can_manage_wordset_content($wordset_id);
        default:
            return ll_tools_zipa_current_user_can_study();
    }
}

function ll_tools_zipa_current_user_can_study(): bool {
    return is_user_logged_in() && ll_tools_user_study_can_access();
}

function ll_tools_zipa_hosted_service(int $wordset_id): array {
    return (array) apply_filters('ll_tools_zipa_hosted_service', [
        'endpoint' => ll_tools_get_wordset_local_transcription_endpoint([$wordset_id], false),
        'token' => ll_tools_get_wordset_transcription_api_token([$wordset_id], false),
    ], $wordset_id);
}

function ll_tools_zipa_can_use_hosted(int $wordset_id, array $settings): bool {
    return !empty($settings['enabled']) && !empty($settings['hostedEnabled'])
        && !ll_tools_is_young_child_profile()
        && ll_tools_zipa_current_user_can_study() && ll_tools_user_can_view_wordset($wordset_id)
        && ll_tools_user_can_manage_wordset_content($wordset_id)
        && !empty(ll_tools_zipa_hosted_service($wordset_id)['endpoint']);
}

function ll_tools_zipa_games_is_hosted_preview(int $wordset_id): bool {
    return (($_GET['ll_zipa_hosted'] ?? '') === '1' || ($_GET['ll_zipa_pilot'] ?? '') === '1')
        && ll_tools_zipa_can_use_hosted($wordset_id, ll_tools_zipa_get_settings($wordset_id));
}

function ll_tools_zipa_enqueue_games(int $wordset_id, bool $busy_pictures_only = false): bool {
    if (!wp_script_is('ll-wordset-pages-js', 'enqueued')) {
        return false;
    }
    $settings = ll_tools_zipa_get_settings($wordset_id);
    $hosted = ll_tools_zipa_games_is_hosted_preview($wordset_id);
    if (!$hosted && !ll_tools_zipa_can_play($wordset_id, $settings)) {
        return false;
    }
    if ($hosted) {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        nocache_headers();
    }
    $handle = 'll-zipa-games';
    $busy_pictures_only = $busy_pictures_only || ll_tools_is_young_child_profile();
    ll_enqueue_asset_by_timestamp('/js/zipa/zipa-games.js', $handle, $busy_pictures_only ? [] : ['ll-wordset-games-js'], true);
    if (!wp_script_is($handle, 'enqueued')) {
        return false;
    }
    $scripts = wp_scripts();
    $scripts->registered['ll-wordset-pages-js']->deps[] = $handle;
    return ll_tools_zipa_localize_browser_script($handle, $wordset_id, $hosted, false, $busy_pictures_only) && !$busy_pictures_only;
}

function ll_tools_zipa_enqueue_self_check(int $wordset_id): void {
    if (!ll_tools_child_profile_allows_advanced_quizzes() || !ll_tools_zipa_can_play($wordset_id, ll_tools_zipa_get_settings($wordset_id))) {
        return;
    }
    $handle = 'll-zipa-self-check';
    if (wp_script_is($handle, 'enqueued')) {
        return;
    }
    ll_enqueue_asset_by_timestamp('/js/zipa/zipa-games.js', $handle, [], true);
    ll_tools_zipa_localize_browser_script($handle, $wordset_id, false, true);
}

function ll_tools_zipa_localize_browser_script(string $handle, int $wordset_id, bool $hosted, bool $self_check = false, bool $busy_pictures_only = false): bool {
    $variable = $self_check ? 'llToolsZipaSelfCheck' : 'llToolsZipaGames';
    return wp_add_inline_script($handle, 'window.' . $variable . ' = ' . wp_json_encode([
        'assetBase' => LL_TOOLS_BASE_URL . 'js/zipa/',
        'version' => LL_TOOLS_VERSION,
        'wordsetId' => $wordset_id,
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => $hosted ? wp_create_nonce('ll_user_study') : '',
        'hosted' => $hosted,
        'selfCheck' => $self_check,
        'busyPicturesOnly' => $busy_pictures_only,
        'browserModelManifestUrl' => $self_check ? ll_tools_zipa_get_settings($wordset_id)['browserModelManifestUrl'] : '',
        'text' => [
            'loadingCards' => __('Loading the game cards…', 'll-tools-text-domain'),
            'missingCards' => __('The game cards could not load.', 'll-tools-text-domain'),
            'unsupported' => __('This browser does not support ZIPA speech recognition.', 'll-tools-text-domain'),
            /* translators: %s: download size. */
            'downloadLabel' => __('Download the %s speech model', 'll-tools-text-domain'),
            /* translators: %s: download size in megabytes. */
            'downloadSize' => __('%s MB', 'll-tools-text-domain'),
            'download' => __('Downloading the speech model…', 'll-tools-text-domain'),
            'initialize' => __('Preparing the speech model…', 'll-tools-text-domain'),
            'listening' => __('Processing audio…', 'll-tools-text-domain'),
            'loadFailed' => __('The speech model could not load.', 'll-tools-text-domain'),
            'noSpeech' => __('No speech was detected. Try again.', 'll-tools-text-domain'),
            'decodeFailed' => __('The recording could not be read. Try again.', 'll-tools-text-domain'),
            'inferenceFailed' => __('The recording could not be processed. Try again.', 'll-tools-text-domain'),
            'retry' => __('Try again', 'll-tools-text-domain'),
        ],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
}

function ll_tools_zipa_self_check_reference(int $wordset_id, int $word_id, array $settings): ?array {
    if ($word_id <= 0 || !ll_tools_child_profile_allows_advanced_quizzes() || !ll_tools_zipa_can_play($wordset_id, $settings)) {
        return null;
    }
    $post = get_post($word_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'words' || $post->post_status !== 'publish'
        || $post->post_password !== '' || !has_term($wordset_id, 'wordset', $post)) {
        return null;
    }
    $terms = get_the_terms($post, 'word-category');
    if (!is_array($terms)) {
        return null;
    }
    $visible = ll_tools_filter_category_terms_for_user($terms, get_current_user_id(), $complete);
    if (!$complete || !$visible) {
        return null;
    }
    $reference = ll_tools_get_self_check_reference_map([$word_id])[$word_id] ?? null;
    if (empty($reference['recording_ipa'])) {
        return null;
    }
    $spelling = $reference['text'];
    if ($spelling === '') {
        $display = ll_tools_get_word_text_parts($word_id, null, true, [$wordset_id]);
        $spelling = (string) ($display['word_text'] ?? get_the_title($word_id));
    }
    return [
        'id' => $word_id,
        'title' => $spelling,
        'recording_ipa' => $reference['recording_ipa'],
        'ipaVariants' => $settings['ipaAliases'][$word_id] ?? [],
    ];
}

function ll_tools_zipa_self_check_reference_ajax(): void {
    $wordset_id = filter_var($_GET['wordset_id'] ?? 0, FILTER_VALIDATE_INT);
    $word_id = filter_var($_GET['word_id'] ?? 0, FILTER_VALIDATE_INT);
    if ($wordset_id <= 0 || $word_id <= 0) {
        wp_send_json_error([], 400);
    }
    $settings = ll_tools_zipa_get_settings($wordset_id);
    $card = ll_tools_zipa_self_check_reference($wordset_id, $word_id, $settings);
    if (!$card) {
        wp_send_json_error([], 404);
    }
    wp_send_json_success(['card' => $card, 'matcher' => $settings['matcher']]);
}
add_action('wp_ajax_ll_wordset_zipa_self_check_reference', 'll_tools_zipa_self_check_reference_ajax');
add_action('wp_ajax_nopriv_ll_wordset_zipa_self_check_reference', 'll_tools_zipa_self_check_reference_ajax');

/**
 * Find only a bounded pool of visible word IDs with isolation IPA. The optional
 * curated list is exact and stays bounded independently of wordset size.
 */
function ll_tools_zipa_candidate_statuses(int $wordset_id, int $uid, array $category_ids, bool $has_progress,
    array $priorities = [], ?array &$ranks = null): array {
    $ranks = [];
    if (!$category_ids) { return []; }
    global $wpdb;
    $category_placeholders = implode(',', array_fill(0, count($category_ids), '%d'));
    $isolation = get_term_by('slug', 'isolation', 'recording_type');
    $isolation_id = $isolation instanceof WP_Term ? (int) $isolation->term_taxonomy_id : 0;
    $progress_join = '';
    if ($has_progress) {
        $table = ll_tools_user_progress_table_names()['words'];
        $progress_join = $wpdb->prepare("INNER JOIN {$table} progress ON progress.word_id = word.ID AND progress.user_id = %d
            AND (progress.total_coverage > 0 OR progress.correct_clean > 0 OR progress.correct_after_retry > 0 OR progress.incorrect > 0)", $uid);
    }
    $sql = "
        SELECT DISTINCT word.ID
        FROM {$wpdb->term_taxonomy} wordset
        INNER JOIN {$wpdb->term_relationships} membership ON membership.term_taxonomy_id = wordset.term_taxonomy_id
        INNER JOIN {$wpdb->posts} word ON word.ID = membership.object_id
        INNER JOIN {$wpdb->term_relationships} category ON category.object_id = word.ID
        INNER JOIN {$wpdb->term_taxonomy} category_term ON category_term.term_taxonomy_id = category.term_taxonomy_id
        {$progress_join}
        WHERE wordset.taxonomy = 'wordset' AND wordset.term_id = %d
          AND category_term.taxonomy = 'word-category' AND category_term.term_id IN ({$category_placeholders})
          AND word.post_status = 'publish' AND word.post_type = 'words' AND word.post_password = ''
          AND EXISTS (
              SELECT 1 FROM {$wpdb->posts} clip
              INNER JOIN {$wpdb->postmeta} ipa ON ipa.post_id = clip.ID AND ipa.meta_key = 'recording_ipa'
              INNER JOIN {$wpdb->postmeta} audio ON audio.post_id = clip.ID AND audio.meta_key = 'audio_file_path'
              LEFT JOIN {$wpdb->term_relationships} kind ON kind.object_id = clip.ID AND kind.term_taxonomy_id = %d
              LEFT JOIN {$wpdb->postmeta} legacy_kind ON legacy_kind.post_id = clip.ID AND legacy_kind.meta_key = 'recording_type'
              WHERE clip.post_parent = word.ID AND clip.post_type = 'word_audio'
                AND clip.post_status = 'publish' AND clip.post_password = ''
                AND TRIM(ipa.meta_value) <> '' AND audio.meta_value <> ''
                AND (kind.object_id IS NOT NULL OR LOWER(TRIM(legacy_kind.meta_value)) = 'isolation')
          )
    ";
    $params = array_merge([$wordset_id], $category_ids, [$isolation_id]);
    $limit = 180;
    $selected = [];
    // Find older goals directly instead of scanning every earlier word. Apply
    // the same membership, progress, privacy and isolation checks to both reads.
    $goals = $priorities['goals'] ?? [];
    arsort($goals, SORT_NUMERIC);
    $preferred = array_slice(array_keys($goals + ($priorities['stars'] ?? [])), 0, $limit);
    if ($preferred) {
        $placeholders = implode(',', array_fill(0, count($preferred), '%d'));
        $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            $sql . " AND word.ID IN ({$placeholders}) ORDER BY word.ID DESC LIMIT %d",
            array_merge($params, $preferred, [$limit])
        )));
        ll_tools_wordset_games_keep_speaking_candidates($uid, $ids, $has_progress, $category_ids, $priorities, $limit, $selected);
    }
    // Keep a bounded window for due or in-progress words outside the board,
    // plus ordinary backfill. Only the top 180 IDs proceed to media hydration.
    $before = PHP_INT_MAX;
    for ($page = 0; $page < 3; ++$page) {
        $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            $sql . ' AND word.ID < %d ORDER BY word.ID DESC LIMIT %d',
            array_merge($params, [$before, $limit])
        )));
        ll_tools_wordset_games_keep_speaking_candidates(
            $uid, array_diff($ids, array_keys($selected)), $has_progress, $category_ids, $priorities, $limit, $selected
        );
        if (count($ids) < $limit || !$has_progress) { break; }
        $before = end($ids);
        $last = end($selected);
        if (count($selected) === $limit && $last['progress_status'] === 'mastered'
            && $last['game_priority'] >= ($priorities ? 2 : 0)) {
            break;
        }
    }
    $ranks = array_column($selected, 'game_priority', 'id');
    return array_column($selected, 'progress_status', 'id');
}

function ll_tools_zipa_build_cards(int $wordset_id, array $settings, string $slug): array {
    $curated = !empty($settings['cardIds']);
    $pools = ll_tools_zipa_collect_cards($wordset_id, $settings, $curated ? '' : $slug);
    return $pools[$slug];
}

function ll_tools_zipa_collect_cards(int $wordset_id, array $settings, string $category_scope, ?array $level_owners = null): array {
    $uid = get_current_user_id();
    $curated = $settings['cardIds'] ?? [];
    $pools = ['speaking-practice' => [], 'speaking-stack' => []];
    $scope = ll_tools_wordset_games_progress_scope($wordset_id, $uid);
    $category_ids = $level_owners === null
        ? ll_tools_wordset_games_visible_category_ids($wordset_id, $uid, $category_scope)
        : array_values(array_unique($level_owners));
    if (!$scope['has_progress']) {
        $category_ids = array_values(array_intersect($category_ids, [$scope['starter_category_id']]));
    }
    if (!$category_ids) { return $pools; }
    // A level has already selected its roster. Its cold media checks must
    // not reload the daily board for each small batch.
    $priorities = $level_owners === null ? ll_tools_wordset_games_priorities($wordset_id, $uid, $category_ids) : [];
    $ranks = [];
    if ($level_owners !== null || $curated) {
        $ids = $level_owners === null
            ? array_intersect($curated, ll_tools_wordset_games_filter_visible_candidate_word_ids($curated, $wordset_id, $category_ids))
            : array_keys(array_intersect($level_owners, $category_ids));
        if ($curated && $level_owners !== null) { $ids = array_intersect($ids, $curated); }
        $selected = [];
        foreach (array_chunk($ids, 250) as $batch) {
            ll_tools_wordset_games_keep_speaking_candidates(
                $uid, $batch, $scope['has_progress'], $category_ids, $priorities, count($ids), $selected
            );
        }
        $statuses = array_column($selected, 'progress_status', 'id');
        $ranks = array_column($selected, 'game_priority', 'id');
    } else {
        $statuses = ll_tools_zipa_candidate_statuses($wordset_id, $uid, $category_ids, $scope['has_progress'], $priorities, $ranks);
    }
    return ll_tools_zipa_hydrate_cards($wordset_id, $settings, $category_scope, $category_ids, $statuses, $level_owners, $ranks);
}

function ll_tools_zipa_hydrate_cards(int $wordset_id, array $settings, string $category_scope, array $category_ids,
    array $statuses, ?array $level_owners = null, array $ranks = []): array {
    $uid = get_current_user_id();
    $curated = $settings['cardIds'] ?? [];
    $pools = ['speaking-practice' => [], 'speaking-stack' => []];
    $ids = array_keys($statuses);
    if (!$ids) {
        return $pools;
    }
    $categories_by_word = $level_owners === null ? ll_tools_get_object_term_ids_map($ids, 'word-category') : [];
    $categories = array_fill_keys($category_ids, true);
    $candidates = [];
    foreach ($ids as $id) {
        $word_categories = $level_owners !== null ? [$level_owners[$id]] : array_values(array_filter(
            $categories_by_word[$id] ?? [], static fn($category) => isset($categories[$category])
        ));
        $candidates[] = ['id' => $id, 'category_ids' => $word_categories, 'progress_status' => $statuses[$id],
            'game_priority' => $ranks[$id] ?? 0];
    }
    $visible = $level_owners === null ? null : array_map(static fn($id) => ['id' => $id], $category_ids);
    $words = ll_tools_wordset_games_collect_visible_speaking_words_for_candidate_pool(
        $wordset_id, $uid, $category_scope, $candidates, $visible
    )['words'];
    $audio_ids = [];
    foreach ($words as $word) {
        $reference = $settings['cardReferences'][$word['id']] ?? [];
        $audio_id = $reference['recordingId'] ?? $reference['audioAttachmentId'] ?? 0;
        if ($audio_id > 0) {
            $audio_ids[] = $audio_id;
        }
    }
    foreach (array_chunk(array_unique($audio_ids), 250) as $chunk) {
        _prime_post_caches($chunk, true, true);
    }

    $limit = $curated ? LL_TOOLS_ZIPA_CARD_LIMIT : LL_TOOLS_ZIPA_ROUND_WORD_LIMIT;
    $target_label = ll_tools_get_wordset_speaking_game_target_label('recording_ipa', [$wordset_id]);
    foreach ($words as $word) {
        $id = (int) $word['id'];
        $post = get_post($id);
        if (!($post instanceof WP_Post) || $post->post_password !== '') {
            continue;
        }
        $configured = $settings['cardReferences'][$id] ?? [];
        $attachment_id = (int) ($configured['audioAttachmentId'] ?? 0);
        if (!empty($configured['title'])) {
            if ($attachment_id > 0) {
                foreach (['label', 'prompt_label'] as $label_key) {
                    if (($word[$label_key] ?? '') === $word['title']) {
                        $word[$label_key] = $configured['title'];
                    }
                }
            }
            $word['title'] = $configured['title'];
        }
        $recording_id = (int) ($configured['recordingId'] ?? 0);
        if ($attachment_id > 0) {
            $url = ll_tools_zipa_public_audio_attachment_url($attachment_id);
            if ($url === '' || empty($configured['ipa'])) {
                continue;
            }
            $word['recording_ipa'] = $configured['ipa'];
            $word['recording_text'] = $word['title'];
            $word['speaking_best_correct_audio_url'] = $url;
        } elseif ($recording_id) {
            $recording = get_post($recording_id);
            if (!($recording instanceof WP_Post) || $recording->post_type !== 'word_audio' || $recording->post_status !== 'publish'
                || $recording->post_password !== '' || (int) $recording->post_parent !== $id
                || ll_tools_wordset_games_get_audio_recording_type($recording) !== 'isolation') {
                continue;
            }
            $path = (string) get_post_meta($recording_id, 'audio_file_path', true);
            $url = ll_tools_resolve_audio_file_url($path);
            $ipa = trim((string) ($configured['ipa'] ?? get_post_meta($recording_id, 'recording_ipa', true)));
            $recording_text = (string) get_post_meta($recording_id, 'recording_text', true);
            if ($path === '' || $url === '' || $ipa === ''
                || !ll_tools_wordset_games_is_speaking_suitable_isolation_audio($recording_id, $path, $recording_text, 'recording_ipa')) {
                continue;
            }
            $word['recording_ipa'] = $ipa;
            $word['recording_text'] = $recording_text;
            $word['speaking_best_correct_audio_url'] = $url;
        } else {
            $audio = ll_tools_wordset_games_get_audio_details($id, 'isolation', [
                'speaking_short_only' => true,
                'target_field' => 'recording_ipa',
                'public_only' => true,
            ]);
            if (empty($audio['recording_ipa']) || empty($audio['url'])) {
                continue;
            }
            $word['recording_ipa'] = $audio['recording_ipa'];
            $word['recording_text'] = $audio['recording_text'];
            $word['speaking_best_correct_audio_url'] = $audio['url'];
        }
        if (!empty($configured['imageUrl'])) {
            $word['image'] = $configured['imageUrl'];
            $word['image_is_animated_webp'] = false;
        }
        $stack_eligible = ll_tools_wordset_games_word_has_supported_image($word);
        $word['speaking_target_field'] = 'recording_ipa';
        $word['speaking_target_label'] = $target_label;
        $word['speaking_target_text'] = $word['recording_ipa'];
        $word['speaking_prompt_text'] = ll_tools_wordset_games_get_speaking_prompt_text($word);
        $word['speaking_prompt_type'] = !empty($word['image']) ? 'image' : 'text';
        $word['speaking_display_texts'] = ll_tools_wordset_games_get_speaking_display_texts($id, 'recording_ipa', $word);
        $word['ipaVariants'] = $settings['ipaAliases'][$id] ?? [];
        $card = array_intersect_key($word, array_fill_keys([
            'id', 'title', 'translation', 'label', 'image', 'category_id', 'category_ids', 'category_name', 'category_names',
            'progress_status', 'game_priority', 'recording_ipa', 'speaking_target_field', 'speaking_target_label', 'speaking_target_text',
            'speaking_prompt_text', 'speaking_prompt_type', 'speaking_display_texts', 'speaking_best_correct_audio_url', 'ipaVariants',
        ], true));
        $card['audio'] = $word['speaking_best_correct_audio_url'];
        if ($category_scope !== 'speaking-stack' && count($pools['speaking-practice']) < $limit) {
            $pools['speaking-practice'][$id] = $card;
        }
        if ($category_scope !== 'speaking-practice' && $stack_eligible && count($pools['speaking-stack']) < $limit) {
            $pools['speaking-stack'][$id] = $card;
        }
        if ($category_scope !== '' && count($pools[$category_scope]) >= $limit) {
            break;
        }
    }
    return $pools;
}

/** Labels shared by the initial page and the deferred catalog. */
function ll_tools_zipa_catalog_metadata(bool $hosted_preview = false): array {
    if (ll_tools_is_young_child_profile()) {
        return [];
    }
    $catalog = [
        'speaking-stack' => [
            'slug' => 'speaking-stack',
            'title' => __('Word Stack', 'll-tools-text-domain'),
            'description' => __('Say the picture before the stack reaches the top.', 'll-tools-text-domain'),
        ],
    ];
    if (!$hosted_preview) {
        return $catalog;
    }
    return [
        'speaking-practice' => [
            'slug' => 'speaking-practice',
            'title' => __('Speaking Practice', 'll-tools-text-domain'),
            'description' => __('Say the word aloud. Compare what you said to the target text.', 'll-tools-text-domain'),
        ],
    ] + $catalog;
}

function ll_tools_zipa_build_catalog(int $wordset_id, array $settings, bool $hosted): array {
    if (ll_tools_is_young_child_profile()) {
        return [];
    }
    $games = [];
    $curated_pools = !empty($settings['cardIds']) ? ll_tools_zipa_collect_cards($wordset_id, $settings, '') : null;
    foreach (ll_tools_zipa_catalog_metadata($hosted) as $slug => $metadata) {
        $cards = array_values($curated_pools[$slug] ?? ll_tools_zipa_build_cards($wordset_id, $settings, $slug));
        $minimum = ll_tools_wordset_games_min_word_count();
        if (count($cards) < $minimum) {
            continue;
        }
        $games[$slug] = $metadata + [
            'provider' => 'embedded_model',
            'provider_label' => $hosted ? __('Hosted ZIPA', 'll-tools-text-domain') : __('On-device ZIPA', 'll-tools-text-domain'),
            'minimum_word_count' => $minimum,
            'available_word_count' => count($cards),
            'launch_word_count' => count($cards),
            'launch_word_cap' => count($cards),
            'round_word_cap' => LL_TOOLS_ZIPA_ROUND_WORD_LIMIT,
            'launchable' => true,
            'payload_deferred' => false,
            'category_ids' => array_values(array_unique(array_column($cards, 'category_id'))),
            'target_field' => 'recording_ipa',
            'target_label' => ll_tools_get_wordset_speaking_game_target_label('recording_ipa', [$wordset_id]),
            'words' => $cards,
        ];
        if ($hosted) {
            $ids = implode(',', array_column($cards, 'id'));
            $games[$slug]['score_roster_nonce'] = wp_create_nonce(ll_tools_zipa_score_roster_action($wordset_id, $slug, $ids));
        }
    }
    return $games;
}

function ll_tools_zipa_catalog_ajax(): void {
    $id = (int) ($_GET['wordset_id'] ?? 0);
    $hosted = ($_GET['hosted'] ?? '') === '1';
    $settings = ll_tools_zipa_get_settings($id);
    if (ll_tools_is_young_child_profile() || ($hosted ? !ll_tools_zipa_can_use_hosted($id, $settings) : !ll_tools_zipa_can_play($id, $settings))) {
        wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
    }
    if ($hosted) {
        check_ajax_referer('ll_user_study', 'nonce');
    }
    $games = ll_tools_zipa_build_catalog($id, $settings, $hosted);
    wp_send_json_success([
        'games' => $games,
        'matcher' => $settings['matcher'] ?? [],
        'browserModelManifestUrl' => $settings['browserModelManifestUrl'] ?? '',
        'stackCapture' => $settings['stackCapture'] ?? [],
    ]);
}
add_action('wp_ajax_ll_wordset_zipa_catalog', 'll_tools_zipa_catalog_ajax');
add_action('wp_ajax_nopriv_ll_wordset_zipa_catalog', 'll_tools_zipa_catalog_ajax');

function ll_tools_zipa_require_hosted(): array {
    ll_tools_wordset_games_require_speaking_permissions();
    $id = (int) ($_POST['wordset_id'] ?? 0);
    $settings = ll_tools_zipa_get_settings($id);
    if (!ll_tools_zipa_can_use_hosted($id, $settings)) {
        wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
    }
    return [$id, $settings];
}

function ll_tools_zipa_transcribe_ajax(): void {
    [$wordset_id] = ll_tools_zipa_require_hosted();
    $status = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status(get_current_user_id());
    if (!empty($status['limited'])) {
        ll_tools_wordset_games_send_speaking_rate_limit_error(new WP_Error(
            'rate_limited',
            $status['message'] ?? ll_tools_wordset_games_speaking_transcription_rate_limit_message(),
            $status
        ));
    }
    $file = $_FILES['audio'] ?? [];
    if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
        wp_send_json_error(['message' => __('Missing audio file.', 'll-tools-text-domain')], 400);
    }
    $validation = ll_tools_validate_recording_upload_file($file);
    if (empty($validation['valid'])) {
        wp_send_json_error(['message' => $validation['error'] ?? __('Invalid audio upload.', 'll-tools-text-domain')], (int) ($validation['status'] ?? 400));
    }
    ll_tools_wordset_games_record_speaking_transcription_attempt(get_current_user_id());
    ll_tools_wordset_games_record_stt_api_call(get_current_user_id(), $wordset_id, 'hosted_api', ['target_field' => 'recording_ipa']);
    $service = ll_tools_zipa_hosted_service($wordset_id);
    $result = ll_tools_remote_stt_transcribe_audio_file((string) $service['endpoint'], $file['tmp_name'], [
        'token' => (string) ($service['token'] ?? ''),
        'filename' => sanitize_file_name((string) ($file['name'] ?? 'speaking-attempt.webm')),
        'fields' => [
            'wordset_id' => (string) $wordset_id,
            'recording_type' => 'speaking_attempt',
            'target_field' => 'recording_ipa',
        ],
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => __('The recording could not be processed. Try again.', 'll-tools-text-domain')], 502);
    }
    wp_send_json_success(['transcript' => trim((string) ($result['transcript'] ?? ''))]);
}
add_action('wp_ajax_ll_wordset_zipa_transcribe', 'll_tools_zipa_transcribe_ajax');

function ll_tools_zipa_match_transcript(
    LL_Tools_Zipa_Matcher $matcher,
    Closure $display,
    string $transcript,
    array $references,
    array $spellings,
    bool $allow_close
): array {
    $heard = $display($transcript);
    return [$matcher->score($transcript, $references, $allow_close, $heard, $spellings), $heard];
}

/** Preserve a unique exact winner unless a configured active card names that inactive competitor. */
function ll_tools_zipa_inactive_competitor_fallback(
    array $result,
    array $active_ids,
    array $references,
    array $close_forms,
    callable $normalize
): ?array {
    if (empty($result['matched']) || $result['reason'] !== 'phonemic_match' || in_array($result['word_id'], $active_ids, true)) {
        return null;
    }
    $fallback = null;
    foreach ($active_ids as $word_id) {
        $rule = $close_forms[$word_id] ?? [];
        if (($rule['inactiveCompetitorWordId'] ?? null) !== $result['word_id'] || !isset($references[$word_id])) {
            continue;
        }
        $target = $normalize($rule['target']);
        if ($target === '' || !in_array($target, array_map($normalize, $references[$word_id]), true)
            || !in_array($result['normalized_transcript_text'], array_map($normalize, $rule['heard']), true)) {
            continue;
        }
        if ($fallback !== null) {
            return null;
        }
        $fallback = array_replace($result, [
            'word_id' => $word_id,
            'bucket' => 'close',
            'score' => 85,
            'reason' => 'close_match',
            'normalized_target_text' => $target,
            'matching_word_ids' => [$word_id],
        ]);
    }
    return $fallback;
}

function ll_tools_zipa_span_result_payload(
    int $wordset_id,
    array $spans,
    array $cards,
    array $active_ids,
    int $asked_id,
    string $normalized_transcript
): array {
    $stack = $asked_id === 0;
    $matches = [];
    foreach ($spans as $item) {
        if ($item['result'] === null) {
            continue;
        }
        $heard = $stack && $item['result']['bucket'] === 'close' ? ($item['heard'] ?? '') : $item['display'];
        $payload = ll_tools_zipa_result_payload($wordset_id, $item['result'], $heard, $cards, $active_ids, $asked_id);
        $id = $payload['word_id'];
        if ($payload['matched'] && $payload['score'] > ($matches[$id]['score'] ?? -1)) {
            $matches[$id] = $payload;
        }
    }
    if ($matches === []) {
        return [];
    }
    $payload = reset($matches);
    if ($stack) {
        $payload['matches'] = array_values($matches);
    }
    $display_parts = $stack
        ? array_map(static fn($item) => $item['heard'] ?? $item['display'], $spans)
        : array_column($spans, 'display');
    $payload['display_transcript_text'] = implode(' ', array_filter($display_parts));
    $payload['normalized_transcript_text'] = $normalized_transcript;
    return $payload;
}

function ll_tools_zipa_score(
    int $wordset_id,
    string $transcript,
    array $cards,
    array $active_ids,
    int $asked_id,
    array $profile
): array {
    $matcher = new LL_Tools_Zipa_Matcher($profile);
    $display = $matcher->create_display($cards);
    $references = array_map(static fn($card) => [$card['recording_ipa'], ...$card['ipaVariants']], $cards);
    $spellings = array_column($cards, 'title', 'id');
    $stack = $asked_id === 0;
    $close_forms = $profile['closeForms'] ?? [];
    // A whole exact answer or ambiguity takes precedence over partial spans.
    [$result, $heard] = ll_tools_zipa_match_transcript($matcher, $display, $transcript, $references, $spellings, $stack);
    if ($close_forms) {
        $result = ll_tools_zipa_inactive_competitor_fallback($result, $active_ids, $references, $close_forms,
            [$matcher, 'normalize']) ?? $result;
    }
    if ($result['reason'] === 'no_match') {
        $spans = $matcher->match_spans($transcript, $references, $spellings, $display, $stack);
        if ($close_forms) {
            foreach ($spans as $index => $span) {
                if ($span['result'] === null) {
                    continue;
                }
                $fallback = ll_tools_zipa_inactive_competitor_fallback($span['result'], $active_ids, $references, $close_forms,
                    [$matcher, 'normalize_span']);
                if ($fallback !== null) {
                    $spans[$index]['result'] = $fallback;
                    $spans[$index]['heard'] = $span['display'];
                }
            }
        }
        $payload = ll_tools_zipa_span_result_payload($wordset_id, $spans, $cards, $active_ids, $asked_id,
            $result['normalized_transcript_text']);
        if ($payload !== []) {
            return $payload;
        }
        if ($asked_id > 0 && isset($references[$asked_id]) && !array_filter(array_column($spans, 'result'))) {
            $similarity = $matcher->practice_similarity($result['normalized_transcript_text'], $heard,
                $references[$asked_id], $spellings[$asked_id]);
            if ($similarity['close']) {
                $result['matched'] = true;
                $result['word_id'] = $asked_id;
                $result['bucket'] = 'close';
                $result['score'] = $similarity['score'];
                $result['reason'] = 'similarity_match';
                $result['normalized_target_text'] = $matcher->normalize($references[$asked_id][0]);
                return ll_tools_zipa_result_payload($wordset_id, $result, $heard, $cards, $active_ids, $asked_id);
            }
            $payload = ll_tools_zipa_result_payload($wordset_id, $result, $heard, $cards, $active_ids, $asked_id);
            $payload['score'] = $similarity['score'];
            return $payload;
        }
    }
    return ll_tools_zipa_result_payload($wordset_id, $result, $heard, $cards, $active_ids, $asked_id);
}

function ll_tools_zipa_result_payload(int $wordset_id, array $result, string $heard, array $cards, array $active_ids, int $asked_id): array {
    $stack = $asked_id === 0;
    $winner = (int) ($result['word_id'] ?? 0);
    $matched = !empty($result['matched']) && in_array($winner, $active_ids, true);
    $display_id = $stack ? ($matched ? $winner : 0) : $asked_id;
    $display = $cards[$display_id] ?? [];
    $target = (string) ($display['speaking_target_text'] ?? '');
    if ($matched && in_array($result['reason'], ['duplicate_consonant_match', 'duplicate_vowel_match'], true)) {
        $heard = (string) ($display['speaking_display_texts']['title'] ?? $heard);
    }
    $reason = !empty($result['matched']) && !$matched ? ($stack ? 'inactive_card' : 'different_card')
        : (string) ($result['reason'] ?? '');
    return [
        'wordset_id' => $wordset_id,
        'word_id' => $display_id ?: null,
        'matched' => $matched,
        'score' => $matched ? $result['score'] : 0,
        'bucket' => $matched ? $result['bucket'] : 'wrong',
        'reason' => $reason,
        'target_field' => 'recording_ipa',
        'target_label' => (string) ($display['speaking_target_label'] ?? ''),
        'target_text' => $target,
        'normalized_target_text' => $matched ? (string) ($result['normalized_target_text'] ?? '') : '',
        'normalized_transcript_text' => (string) ($result['normalized_transcript_text'] ?? ''),
        'display_target_text' => (string) ($display['speaking_display_texts']['title'] ?? ''),
        'display_transcript_text' => $heard,
        'display_texts' => $display['speaking_display_texts'] ?? [],
        'best_correct_audio_url' => (string) ($display['speaking_best_correct_audio_url'] ?? ''),
        'provider' => 'hosted_api',
        'comparison_mode' => 'recording_ipa',
        'candidate_word_ids' => $active_ids,
        'candidate_count' => count($active_ids),
    ];
}

function ll_tools_zipa_score_roster_action(int $wordset_id, string $slug, string $ids): string {
    return 'll_zipa_score:' . $wordset_id . ':' . $slug . ':' . hash('sha256', $ids);
}

/** Keep the catalog's opponents for this run even after its first answer changes the learner's progress. */
function ll_tools_zipa_hosted_score_cards(int $wordset_id, array $settings, string $slug, $raw_roster, $nonce): array {
    if ($raw_roster === null && $nonce === null) {
        return ll_tools_zipa_build_cards($wordset_id, $settings, $slug);
    }
    if (!is_string($raw_roster) || !is_string($nonce) || strlen($raw_roster) > 21 * LL_TOOLS_ZIPA_CARD_LIMIT
        || !wp_verify_nonce($nonce, ll_tools_zipa_score_roster_action($wordset_id, $slug, $raw_roster))) {
        return [];
    }
    // The nonce authenticates our own comma-separated list. Recheck publication, category access and media.
    $ids = array_map('intval', explode(',', $raw_roster));
    $curated = $settings['cardIds'] ?? [];
    $category_scope = $curated ? '' : $slug;
    $category_ids = ll_tools_wordset_games_visible_category_ids($wordset_id, get_current_user_id(), $category_scope);
    if ($curated) { $ids = array_intersect($ids, $curated); }
    $ids = ll_tools_wordset_games_filter_visible_candidate_word_ids($ids, $wordset_id, $category_ids);
    // Only word identity and speech references participate in scoring.
    return ll_tools_zipa_hydrate_cards($wordset_id, $settings, $category_scope, $category_ids, array_fill_keys($ids, 'new'))[$slug];
}

function ll_tools_zipa_score_ajax(): void {
    [$wordset_id, $settings] = ll_tools_zipa_require_hosted();
    $transcript = $_POST['transcript'] ?? null;
    $transcript = is_string($transcript) && strlen($transcript) <= 512 ? trim(wp_unslash($transcript)) : '';
    $asked_id = (int) ($_POST['word_id'] ?? 0);
    $raw_ids = $_POST['word_ids'] ?? null;
    $active_ids = $asked_id > 0 ? [$asked_id] : [];
    if (is_string($raw_ids) && strlen($raw_ids) <= 160 && preg_match('/^[1-9][0-9]*(?:,[1-9][0-9]*){0,7}$/D', $raw_ids)) {
        $active_ids = array_map('intval', explode(',', $raw_ids));
    }
    if (!$active_ids || count(array_unique($active_ids)) !== count($active_ids) || ($asked_id > 0 && $raw_ids !== null)
        || $transcript === '' || strlen($transcript) > 256 || !preg_match('//u', $transcript)) {
        wp_send_json_error(['message' => __('Invalid speaking attempt.', 'll-tools-text-domain')], 400);
    }
    $slug = $asked_id > 0 ? 'speaking-practice' : 'speaking-stack';
    $cards = ll_tools_zipa_hosted_score_cards($wordset_id, $settings, $slug,
        wp_unslash($_POST['score_roster'] ?? null), wp_unslash($_POST['score_roster_nonce'] ?? null));
    if (array_diff($active_ids, array_keys($cards))) {
        wp_send_json_error(['message' => __('A speaking card is unavailable.', 'll-tools-text-domain')], 403);
    }

    wp_send_json_success(ll_tools_zipa_score($wordset_id, $transcript, $cards, $active_ids, $asked_id, $settings['matcher']));
}
add_action('wp_ajax_ll_wordset_zipa_score', 'll_tools_zipa_score_ajax');
