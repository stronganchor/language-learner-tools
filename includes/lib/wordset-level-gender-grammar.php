<?php
if (!defined('ABSPATH')) { exit; }

const LL_TOOLS_LEVEL_GENDER_GRAMMAR_PILOT_META = '_ll_gender_grammar_daily_goal_wordset';
const LL_TOOLS_LEVEL_GENDER_GRAMMAR_GOAL_SIZE = 15;
const LL_TOOLS_LEVEL_GENDER_GRAMMAR_ANSWER = 'll_tools_gender_grammar_daily_answer';

function ll_tools_wordset_level_uses_gender_grammar(int $user_id, int $wordset_id): bool {
    if ($user_id <= 0 || $wordset_id <= 0 || !ll_tools_child_profile_allows_advanced_quizzes($user_id)) { return false; }
    $enrolled_wordset = get_user_meta($user_id, LL_TOOLS_LEVEL_GENDER_GRAMMAR_PILOT_META, true);
    return is_scalar($enrolled_wordset) && (string) $enrolled_wordset === (string) $wordset_id;
}

/** Only familiar, direct words from visible categories can become daily practice targets. */
function ll_tools_wordset_level_gender_grammar_pool(int $wordset_id, array $scope, array $progress) {
    $has_gender = ll_tools_wordset_has_grammatical_gender($wordset_id, $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    if (!$has_gender || empty($scope['levels'])) { return []; }
    $options = ll_tools_wordset_get_gender_options($wordset_id, $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    if (count($options) < 2) { return []; }

    $studied = array_filter($progress, 'll_tools_user_progress_word_is_studied');
    $owners = [];
    foreach ($scope['levels'] as $categories) {
        foreach ($categories as $category_id => $_) {
            foreach (array_intersect_key($scope['members'][$category_id] ?? [], $studied) as $word_id => $flags) {
                if ($flags & LL_TOOLS_LEVEL_MEMBER_DIRECT) { $owners[$word_id] ??= (int) $category_id; }
            }
        }
    }
    if (!$owners) { return []; }

    $genders = ll_tools_user_progress_get_word_gender_meta_map(array_keys($owners), $complete);
    if (!$complete) { return ll_tools_wordset_level_progress_error(); }
    $owners = array_intersect_key($owners, array_filter($genders, static fn($gender) =>
        in_array(ll_tools_wordset_normalize_gender_value_for_options($gender, $options), $options, true)));
    uksort($owners, static fn($a, $b) => strcmp($progress[$a]['last_seen_at'] ?? '', $progress[$b]['last_seen_at'] ?? '') ?: ($a <=> $b));
    return $owners;
}

/** Keep earned answers when switching between grammar and the adaptive Gender quiz. */
function ll_tools_wordset_level_switch_gender_cohort(int $wordset_id, array &$board, array $pool, array $credit,
    bool $use_grammar, bool $new_roster = false): void {
    $previous = $board['items']['gender'] ?? [];
    $previous_credit = isset($previous['after_id'])
        ? array_filter($credit, static fn($event_id) => $event_id > $previous['after_id']) : $credit;
    $answered = array_intersect_key(array_fill_keys($previous['ids'] ?? [], true), $previous_credit);
    $done = max(count($answered), (int) ($previous['carried_done'] ?? 0));
    $target = $new_roster ? LL_TOOLS_LEVEL_GENDER_GRAMMAR_GOAL_SIZE
        : ($previous['target'] ?? LL_TOOLS_LEVEL_GENDER_GRAMMAR_GOAL_SIZE);
    if ($done >= $target) { return; }

    $remaining = array_diff_key($pool, $credit);
    $activity = $use_grammar ? null : ll_tools_wordset_level_gender_activity($wordset_id, $remaining, $target - $done, true);
    $words = $use_grammar ? array_slice($remaining, 0, $target - $done, true)
        : array_fill_keys($activity['session_word_ids'] ?? [], true);
    $target = $done + count($words);
    if (!$target) {
        unset($board['items']['gender']);
        return;
    }
    $item = ['target' => $target, 'ids' => array_keys($answered + $words)]
        + array_intersect_key($previous, ['carried_done' => true, 'after_id' => true]);
    if ($activity) { $item['stage'] = $activity['bounded']['chunks'][0]['details']['gender_level']; }
    $board['items']['gender'] = $item;
}

function ll_tools_wordset_level_gender_grammar_activity(array $owners): ?array {
    if (!$owners) { return null; }
    return ll_tools_wordset_level_activity('gender', array_values($owners), array_keys($owners))
        + ['word_category_ids' => $owners, 'grammar' => true];
}

function ll_tools_wordset_level_gender_grammar_nonce_action(int $wordset_id, string $day, string $session_id, int $word_id, int $category_id): string {
    return implode(':', [LL_TOOLS_LEVEL_GENDER_GRAMMAR_ANSWER, get_current_blog_id(), $wordset_id, $day, $session_id, $word_id, $category_id]);
}

/** Materialize only reauthorized roster targets, on launch instead of during dashboard loading. */
function ll_tools_wordset_level_gender_grammar_launch(int $user_id, int $wordset_id, string $day, array $activity): ?array {
    if ($user_id !== get_current_user_id() || !ll_tools_wordset_level_uses_gender_grammar($user_id, $wordset_id)
        || empty($activity['grammar']) || !function_exists('ll_tools_gender_game_category_payload')) { return null; }
    $wordset = get_term($wordset_id, 'wordset');
    if (!$wordset instanceof WP_Term) { return null; }

    $grouped = [];
    $target_owners = $activity['word_category_ids'] ?? [];
    foreach ($target_owners as $word_id => $category_id) { $grouped[$category_id][] = $word_id; }
    $session_id = wp_generate_uuid4();
    $items = $targets = $settings = [];
    foreach ($grouped as $category_id => $word_ids) {
        $payload = ll_tools_gender_game_category_payload($wordset, $category_id, $word_ids, count($word_ids));
        $settings += array_intersect_key($payload, ['genderOptions' => true, 'agreementSamples' => true, 'wordLanguage' => true]);
        foreach ($payload['items'] ?? [] as $item) {
            $word_id = (int) ($item['wordId'] ?? 0);
            if (($target_owners[$word_id] ?? 0) !== $category_id) { continue; }
            $targets[$word_id] ??= ['categoryId' => $category_id,
                'nonce' => wp_create_nonce(ll_tools_wordset_level_gender_grammar_nonce_action($wordset_id, $day, $session_id, $word_id, $category_id))];
            $items[] = $item;
        }
    }
    if (!$targets) { return null; }

    return $settings + [
        'category' => '', 'items' => ll_tools_gender_game_add_question_foils($wordset, $items),
        'targetWordIds' => array_keys($targets), 'study' => [
        'action' => LL_TOOLS_LEVEL_GENDER_GRAMMAR_ANSWER, 'wordsetId' => $wordset_id, 'day' => $day,
        'sessionId' => $session_id, 'targets' => $targets,
    ]];
}

/** Record each attempt at an issued target once, including across network retries. */
function ll_tools_wordset_level_gender_grammar_record_answer(int $user_id, array $request) {
    $wordset_id = (int) filter_var($request['wordset_id'] ?? 0, FILTER_VALIDATE_INT);
    $word_id = (int) filter_var($request['word_id'] ?? 0, FILTER_VALIDATE_INT);
    $category_id = (int) filter_var($request['category_id'] ?? 0, FILTER_VALIDATE_INT);
    $day = $request['day'] ?? '';
    $session_id = $request['session_id'] ?? '';
    $nonce = $request['nonce'] ?? '';
    $correct = $request['is_correct'] ?? '';
    $attempt = filter_var($request['attempt'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1024]]);
    if ($word_id <= 0 || $category_id <= 0 || !is_string($session_id) || !wp_is_uuid($session_id, 4)
        || !is_string($nonce) || !in_array($correct, ['1', '0'], true) || $attempt === false
        || $day !== ll_tools_wordset_level_day_start(time())->format('Y-m-d')) {
        return new WP_Error('ll_level_action_invalid', __('Unknown level action.', 'll-tools-text-domain'), ['status' => 400]);
    }
    if ($user_id !== get_current_user_id() || !ll_tools_user_study_can_access($user_id)
        || !ll_tools_wordset_level_uses_gender_grammar($user_id, $wordset_id)
        || !wp_verify_nonce($nonce, ll_tools_wordset_level_gender_grammar_nonce_action($wordset_id, $day, $session_id, $word_id, $category_id))) {
        return new WP_Error('ll_level_access', __('This level is unavailable.', 'll-tools-text-domain'), ['status' => 403]);
    }
    // Preserve the original idempotency key for clients that omit the first attempt.
    $event_key = implode(':', [LL_TOOLS_LEVEL_GENDER_GRAMMAR_ANSWER, $session_id, $word_id]);
    $event_uuid = hash('sha256', $attempt === 1 ? $event_key : $event_key . ':' . $attempt);
    return ll_tools_offline_app_run_user_data_write_locked($user_id, static function () use ($user_id, $wordset_id, $word_id, $category_id, $event_uuid, $correct, $attempt) {
        $wordset = get_term($wordset_id, 'wordset');
        if (!$wordset instanceof WP_Term || !ll_tools_wordset_level_uses_gender_grammar($user_id, $wordset_id)
            || !ll_tools_gender_game_word_candidates($wordset, $category_id, [$word_id], 1)) {
            return new WP_Error('ll_level_access', __('This level is unavailable.', 'll-tools-text-domain'), ['status' => 403]);
        }
        $stats = ll_tools_process_progress_events_batch_locked($user_id, [[
            'event_type' => 'word_outcome', 'event_uuid' => $event_uuid, 'mode' => 'gender',
            'wordset_id' => $wordset_id, 'word_id' => $word_id, 'category_id' => $category_id, 'is_correct' => $correct === '1',
            'had_wrong_before' => $attempt > 1,
            'payload' => ['event_source' => 'gender_grammar_daily'],
        ]]);
        if (empty($stats['processed']) && empty($stats['duplicates'])) { return ll_tools_wordset_level_progress_error(); }
        return ['recorded' => true];
    });
}

function ll_tools_wordset_level_gender_grammar_answer_ajax(): void {
    ll_tools_public_static_cache_send_auth_bypass_headers();
    $result = ll_tools_wordset_level_gender_grammar_record_answer(get_current_user_id(), wp_unslash($_POST));
    if (is_wp_error($result)) {
        $details = (array) $result->get_error_data();
        wp_send_json_error(['code' => $result->get_error_code(), 'message' => $result->get_error_message()] + $details,
            (int) ($details['status'] ?? 503));
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_' . LL_TOOLS_LEVEL_GENDER_GRAMMAR_ANSWER, 'll_tools_wordset_level_gender_grammar_answer_ajax');
