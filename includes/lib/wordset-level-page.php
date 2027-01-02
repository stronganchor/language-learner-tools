<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/wordset-level-daily-layout.php';

const LL_TOOLS_LEVEL_REVIEW_INTERVALS_META = 'll_tools_level_review_intervals';

/**
 * Project a complete, already visibility-filtered category catalog into public
 * cards and a signed-in request scope. Neither projection reads vocabulary.
 */
function ll_tools_wordset_level_page_catalog(int $wordset_id, array $categories, array $mixed_lessons, ?bool &$complete = null, ?array $assignments = null): array {
    $complete = true;
    $by_id = [];
    foreach ($categories as $cat) {
        $id = (int) ($cat['id'] ?? 0);
        if ($id <= 0 || !empty($cat['hidden']) || empty($cat['is_public']) || !empty($cat['is_virtual_category'])) {
            continue;
        }
        $by_id[$id] = $cat;
    }
    $groups = ll_tools_wordset_curriculum_groups($wordset_id, array_keys($by_id), $assignments);
    if (is_wp_error($groups)) {
        $complete = false;
        return [];
    }
    if (empty($groups['enabled']) || empty($groups['levels'])) {
        return [];
    }
    $cards = [];
    $scope = [];
    foreach ($groups['levels'] as $level => $ids) {
        $card = [
            'level' => (int) $level, 'categoryIds' => [], 'contentIds' => [],
            'nextId' => 0, 'practiceId' => 0,
        ];
        foreach ($ids as $id) {
            if (!isset($by_id[$id])) {
                continue;
            }
            $row = $by_id[$id];
            $learning = !empty($row['learning_supported']);
            $practice = !array_key_exists('practice_supported', $row) || !empty($row['practice_supported']);
            $card['categoryIds'][] = (int) $id;
            if (!$card['nextId'] && $learning && (int) ($row['count'] ?? 0) >= LL_TOOLS_LEVEL_RECOMMENDED_LEARN_MIN_WORDS) {
                $card['nextId'] = (int) $id;
            }
            if (!$card['practiceId'] && $practice) {
                $card['practiceId'] = (int) $id;
            }
            $scope[$level][] = ['id' => (int) $id, 'learning_supported' => $learning, 'practice_supported' => $practice,
                'listening_supported' => !empty($row['listening_supported']),
                'gender_supported' => !empty($row['gender_supported']),
                'self_check_supported' => !isset($row['self_check_supported']) || $row['self_check_supported']];
        }
        if ($card['categoryIds']) {
            $card['modes'] = ll_tools_wordset_level_quiz_modes($scope[$level]);
            $cards[$level] = $card;
        }
    }
    if (!$cards) {
        return [];
    }
    foreach ($mixed_lessons as $lesson) {
        $id = (int) ($lesson['id'] ?? 0);
        $level = (int) ($lesson['menu_order'] ?? 0);
        if ($id > 0 && isset($cards[$level])) {
            $cards[$level]['contentIds'][] = $id;
        }
    }
    ksort($cards, SORT_NUMERIC);
    return [
        'scope' => $scope,
        'public' => ['levels' => array_values($cards), 'recommendedLearnMinimum' => LL_TOOLS_LEVEL_RECOMMENDED_LEARN_MIN_WORDS],
    ];
}

/** Remember filter count and card geometry only. A dash is an unseen level. */
function ll_tools_wordset_level_badge_layout(int $user_id, int $wordset_id): array {
    $scope = get_current_blog_id() . ':' . $user_id . ':' . $wordset_id;
    if (ll_tools_is_middle_child_profile($user_id)) { $scope .= ':5-9'; }
    $cookie = 'll_level_badges_' . substr(wp_hash($scope), 0, 16);
    $slots = $_COOKIE[$cookie] ?? '';
    if (!is_string($slots) || strlen($slots) > 3800 || !preg_match('/\A[0-3-]*\z/', $slots)) {
        $slots = '';
    }
    // Each row digit is twice its action count plus one when the level is complete.
    $rows = $_COOKIE[$cookie . '_rows'] ?? '';
    if (!is_string($rows) || strlen($rows) > 1024 || !preg_match('/\A[0-7-]*\z/', $rows)) {
        $rows = '';
    }
    return ['cookie' => $cookie, 'slots' => $slots, 'rows' => $rows];
}

/** Paint the level shell and any verified completions without loading progress. */
function ll_tools_wordset_level_render_initial_catalog(array $catalog, bool $signed_in, array $mode_ui = []): string {
    ob_start();
    if ($signed_in && !empty($catalog['gamesUrl'])) {
        echo ll_tools_render_level_game_loading_dialog(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    ?>
    <section data-ll-wordset-levels<?php if (!empty($catalog['lessonsOnly'])) : ?> hidden<?php else : ?> aria-label="<?php esc_attr_e('Course levels', 'll-tools-text-domain'); ?>"<?php endif; ?>>
        <?php if (empty($catalog['lessonsOnly'])) : ?>
        <?php if ($signed_in) : $daily_layout = $catalog['dailyGoalLayout'] ?? []; ?>
            <section class="ll-level-daily-board" data-ll-daily-goals data-day="<?php echo esc_attr($catalog['dailyGoalDay'] ?? ''); ?>" aria-label="<?php esc_attr_e("Today's goals", 'll-tools-text-domain'); ?>"<?php if ($daily_layout['pending'] ?? 3) { echo ' aria-busy="true"'; } ?>>
                <h2 class="ll-level-daily-heading"><svg class="ll-level-glyph ll-level-glyph--target" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/></svg><span><?php esc_html_e("Today's goals", 'll-tools-text-domain'); ?></span></h2>
                <div class="ll-level-daily-track" data-ll-daily-track>
                    <?php for ($slot = 0; $slot < ($daily_layout['pending'] ?? 3); $slot++) : ?>
                        <span class="ll-level-button ll-level-review-placeholder ll-level-placeholder ll-level-sheen" aria-hidden="true"></span>
                    <?php endfor; ?>
                    <?php foreach ($daily_layout['completed'] ?? [] as $goal) {
                        ll_tools_wordset_level_render_daily_completion($goal, $catalog['i18n'], $mode_ui);
                    } ?>
                </div>
            </section>
        <?php endif; ?>
        <div class="ll-level-grid">
            <?php foreach ($catalog['levels'] as $group) :
                $level = (int) $group['level'];
                $has_activity = !empty($group['nextId']) || !empty($group['practiceId']);
                $has_categories = !empty($group['categoryIds']);
                $slot = $catalog['badgeLayout']['slots'][$level - 1] ?? '-';
                $badge_count = $slot === '-' ? 1 : (int) $slot;
                $row = $signed_in ? ($catalog['badgeLayout']['rows'][$level - 1] ?? '-') : '-';
                $action_count = $row === '-' ? (int) $has_activity : intdiv((int) $row, 2);
                $level_complete = $signed_in && !empty($catalog['completedLevels'][$level]);
                $check_id = $level_complete ? 'll-level-complete-' . (int) $catalog['wordsetId'] . '-' . $level : '';
                ?>
                <article class="<?php echo $level_complete ? 'll-level-card is-complete' : 'll-level-card'; ?>" data-ll-level-card="<?php echo $level; ?>">
                    <div class="ll-level-row">
                        <div class="ll-level-overview">
                            <div class="ll-level-card-head">
                                <?php if ($level_complete) : ?>
                                    <details class="ll-level-complete">
                                        <summary class="ll-level-complete-trigger" id="<?php echo esc_attr($check_id); ?>"
                                            aria-label="<?php echo esc_attr($catalog['i18n']['complete']); ?>" aria-controls="<?php echo esc_attr($check_id . '-help'); ?>"
                                            data-ll-focus-key="<?php echo esc_attr('completion-' . $level); ?>">
                                            <span class="ll-level-complete-icon">
                                                <svg class="ll-level-glyph ll-level-glyph--check" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                                    <path d="m4 12 5 5L20 6"></path>
                                                </svg>
                                            </span>
                                        </summary>
                                        <p class="ll-level-complete-help" id="<?php echo esc_attr($check_id . '-help'); ?>"><?php echo esc_html($catalog['i18n']['completeHelp']); ?></p>
                                    </details>
                                <?php endif; ?>
                                <h2 class="ll-level-title"<?php if ($level_complete) : ?> aria-describedby="<?php echo esc_attr($check_id); ?>"<?php endif; ?>><span class="ll-level-shell-title"><?php
                                    echo esc_html(sprintf($catalog['i18n']['level'], $level));
                                ?></span></h2>
                                <?php if ($signed_in && $has_categories && $badge_count) : ?>
                                    <div class="ll-level-badges" aria-hidden="true">
                                        <?php for ($i = 0; $i < $badge_count; ++$i) : ?>
                                            <span class="ll-level-badge-placeholder"><span class="ll-level-badge ll-level-sheen"></span></span>
                                        <?php endfor; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($action_count) : ?>
                            <div class="ll-level-activities" aria-hidden="true">
                                <?php for ($i = 0; $i < $action_count; ++$i) : ?>
                                    <span class="ll-level-button ll-level-activity ll-level-placeholder ll-level-sheen"></span>
                                <?php endfor; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($has_categories && !empty($catalog['middleChildProfile'])) : ?>
                        <?php echo ll_tools_wordset_page_render_progress_stars($level_complete ? LL_TOOLS_WORDSET_PROGRESS_STAR_GOAL : 0, !$level_complete); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php elseif ($has_categories && !$level_complete) : ?>
                        <div class="ll-wordset-card__progress" aria-hidden="true">
                            <span class="ll-wordset-card__progress-toggle"><span class="ll-wordset-card__progress-track is-loading"></span></span>
                        </div>
                    <?php endif; ?>
                    <div class="ll-level-details" aria-hidden="true"></div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}

function ll_tools_wordset_level_intervals(int $user_id, int $wordset_id, array $levels) {
    global $wpdb;
    $wpdb->last_error = '';
    $settings = get_user_meta($user_id, LL_TOOLS_LEVEL_REVIEW_INTERVALS_META, true);
    if ($wpdb->last_error !== '' || ($settings !== '' && !is_array($settings))
        || (isset($settings[$wordset_id]) && !is_array($settings[$wordset_id]))) {
        return ll_tools_wordset_level_read_error();
    }
    $days = [];
    foreach ($levels as $level) {
        $override = (int) ($settings[$wordset_id][$level] ?? 0);
        $days[$level] = $override >= 1 && $override <= 365 ? $override : 30;
    }
    return $days;
}

function ll_tools_wordset_level_read_error(): WP_Error {
    return new WP_Error('ll_level_data_unavailable', __('Could not load level progress. Please try again.', 'll-tools-text-domain'), ['status' => 503]);
}

function ll_tools_wordset_level_save_interval(int $user_id, int $wordset_id, int $level, int $days) {
    if (!ll_tools_child_profile_allows_due_review($user_id)) {
        return new WP_Error('ll_level_action_invalid', __('Unknown level action.', 'll-tools-text-domain'), ['status' => 400]);
    }
    if ($user_id <= 0 || $wordset_id <= 0 || $level < 1 || $days < 1 || $days > 365) {
        return new WP_Error('ll_level_interval_invalid', __('Choose a review interval from 1 to 365 days.', 'll-tools-text-domain'), ['status' => 400]);
    }
    return ll_tools_offline_app_run_user_data_write_locked($user_id, static function () use ($user_id, $wordset_id, $level, $days) {
        global $wpdb;
        $wpdb->last_error = '';
        // A concurrent tab may have changed another level before we acquired the lock.
        wp_cache_delete($user_id, 'user_meta');
        $saved = get_user_meta($user_id, LL_TOOLS_LEVEL_REVIEW_INTERVALS_META, true);
        if ($wpdb->last_error !== '' || ($saved !== '' && !is_array($saved))
            || (isset($saved[$wordset_id]) && !is_array($saved[$wordset_id]))) {
            return ll_tools_wordset_level_read_error();
        }
        $saved = is_array($saved) ? $saved : [];
        $saved[$wordset_id][$level] = $days;
        if (!ll_tools_user_progress_update_meta_verified($user_id, LL_TOOLS_LEVEL_REVIEW_INTERVALS_META, $saved)) {
            return new WP_Error('ll_level_interval_unsaved', __('Could not save this review interval. Please try again.', 'll-tools-text-domain'), ['status' => 503]);
        }
        return ['level' => $level, 'days' => $days];
    });
}

/** Split an already ranked, exactly owned practice plan without reordering or hydrating it. */
function ll_tools_wordset_level_bounded_plan(array $activity, int $chunk_size = 12, bool $fast_start = false): array {
    $chunks = [];
    $chunk = ['category_ids' => [], 'word_ids' => []];
    $category_limit = $fast_start ? 2 : 8;
    foreach ($activity['session_word_ids'] as $word_id) {
        $category_id = $activity['word_category_ids'][$word_id];
        $new_category = !in_array($category_id, $chunk['category_ids'], true);
        // Only one lesson's rows are needed before the first round can start.
        $starter_full = $fast_start && !$chunks && $chunk['word_ids'] && ($new_category || count($chunk['word_ids']) >= 4);
        if ($starter_full || count($chunk['word_ids']) >= $chunk_size || ($new_category && count($chunk['category_ids']) >= $category_limit)) {
            $chunks[] = $chunk;
            $chunk = ['category_ids' => [], 'word_ids' => []];
            $new_category = true;
        }
        if ($new_category) { $chunk['category_ids'][] = $category_id; }
        $chunk['word_ids'][] = $word_id;
    }
    if ($chunk['word_ids']) { $chunks[] = $chunk; }
    $count = count($activity['session_word_ids']);
    return ($chunks[0] ?? $chunk) + ['mode' => $activity['mode'], 'chunks' => $chunks, 'chunk_count' => count($chunks),
        'matched_count' => $count, 'planned_count' => $count, 'truncated' => false];
}

function ll_tools_wordset_level_visible_study_scope(array $scope, int $user_id, ?bool &$complete = null): array {
    global $wpdb;
    $wpdb->last_error = '';
    $goals = ll_tools_get_user_study_goals($user_id);
    $complete = $wpdb->last_error === '' && !is_wp_error(ll_tools_user_progress_get_source_error());
    if (!$complete) { return []; }
    $ignored = array_fill_keys((array) ($goals['ignored_category_ids'] ?? []), true);
    if ($ignored) {
        foreach ($scope as $key => $rows) {
            $scope[$key] = array_values(array_filter($rows, static function ($row) use ($ignored): bool {
                return !isset($ignored[$row['id']]);
            }));
        }
    }
    return $scope;
}

/** Dashboard and Progress must agree on the complete course before applying table filters. */
function ll_tools_wordset_level_analytics_due_lookup(int $wordset_id, int $user_id, ?array $categories = null, ?int $resume_after = null) {
    if (!ll_tools_child_profile_allows_due_review($user_id)) { return []; }
    if (!$wordset_id || $user_id !== get_current_user_id() || !$user_id) { return null; }
    if (!ll_tools_user_can_view_wordset($wordset_id, $user_id, $complete)) {
        return $complete ? [] : ll_tools_wordset_level_read_error();
    }
    $assignments = ll_tools_wordset_curriculum_assignment_map($wordset_id);
    if (is_wp_error($assignments)) { return $assignments; }
    if (!$assignments) { return null; } // Flat wordsets use the ordinary 30-day review window.
    if ($categories === null) {
        $categories = ll_tools_get_wordset_page_categories($wordset_id, 2, ['defer_previews' => true], $complete);
        if (!$complete) { return ll_tools_wordset_level_read_error(); }
    }
    $catalog = ll_tools_wordset_level_page_catalog($wordset_id, $categories, [], $complete, $assignments);
    if (!$complete) { return ll_tools_wordset_level_read_error(); }
    if (!$catalog) { return []; }
    $scope = ll_tools_wordset_level_visible_study_scope($catalog['scope'], $user_id, $complete);
    if (!$complete) { return ll_tools_wordset_level_read_error(); }
    $intervals = ll_tools_wordset_level_intervals($user_id, $wordset_id, array_keys($scope));
    if (is_wp_error($intervals)) { return $intervals; }
    $data = ll_tools_wordset_level_member_progress($wordset_id, $user_id, $scope, true, resume_after: $resume_after);
    if (is_wp_error($data)) { return $data; }
    $reviews = ll_tools_wordset_level_course_reviews($wordset_id, $user_id, $data['levels'], $data['members'], $data['progress'], $intervals, time());
    if (is_wp_error($reviews)) { return $reviews; }
    return array_filter(array_column($reviews, 'due', 'id'));
}

/** Handle only the current learner's own level data and server-issued catalog scope. */
function ll_tools_wordset_level_request(int $user_id, array $request) {
    if ($user_id !== get_current_user_id() || ($user_id ? !ll_tools_user_study_can_access($user_id) : ($request['operation'] ?? '') !== 'quiz')) {
        return new WP_Error('ll_level_access', __('Please sign in to view your progress.', 'll-tools-text-domain'), ['status' => 403]);
    }
    $wordset_id = (int) filter_var($request['wordset_id'] ?? 0, FILTER_VALIDATE_INT);
    $token = $request['token'] ?? '';
    $payload = is_string($token) ? ll_tools_wordset_page_get_category_search_payload($token) : null;
    if (!$payload || empty($payload['level_scope'])) {
        return new WP_Error('ll_level_scope_expired', __('Reload this page to update your levels.', 'll-tools-text-domain'), ['status' => 410]);
    }
    if ($wordset_id <= 0 || $wordset_id !== (int) ($payload['wordset_id'] ?? 0) || $user_id !== (int) ($payload['user_id'] ?? 0)) {
        return new WP_Error('ll_level_scope_changed', __('Reload this page to update your levels.', 'll-tools-text-domain'), ['status' => 403]);
    }
    // admin-ajax can run in a different language from the tab that issued this catalog.
    $restore = ll_tools_flashcard_payload_enter_locale($payload['level_locale'] ?? determine_locale());
    if (is_wp_error($restore)) {
        return new WP_Error('ll_level_scope_expired', __('Reload this page to update your levels.', 'll-tools-text-domain'), ['status' => 410]);
    }
    try {
        if (ll_tools_is_young_child_profile($user_id)) {
            return ll_tools_wordset_level_request_in_scope($user_id, $wordset_id, $payload, $request);
        }
        $operation = $request['operation'] ?? '';
        $daily_launch = $operation === 'launch' && ($request['launch_mode'] ?? '') === 'review';
        $needs_board = $operation === 'summary' && empty($request['levels_only'])
            && $user_id && !ll_tools_wordset_level_daily_has_board($user_id, $wordset_id, time());
        if (!$daily_launch && !$needs_board) {
            $result = ll_tools_wordset_level_request_in_scope($user_id, $wordset_id, $payload, $request);
            if (!is_wp_error($result) || !in_array($result->get_error_code(), ['ll_level_daily_board_recheck', 'll_level_completion_recheck'], true)) {
                return $result;
            }
        }
        // Reread progress under the learner's write lock before saving goals or completion.
        return ll_tools_offline_app_run_user_data_write_locked($user_id, static function () use ($user_id, $wordset_id, $payload, $request) {
            wp_cache_delete($user_id, 'user_meta');
            return ll_tools_wordset_level_request_in_scope($user_id, $wordset_id, $payload, $request, true);
        });
    } finally {
        $restore();
    }
}

/** Use the exact, bounded Starred round to preview images without opening lesson catalogs. */
function ll_tools_wordset_level_starred_thumbnails(array $levels): array {
    $targets = [];
    $word_ids = [];
    foreach ($levels as $level => $row) {
        $activity = $row['practice_activity'] ?? [];
        if (($activity['focus'] ?? '') !== 'starred') { continue; }
        $targets[$level] = wp_parse_id_list($activity['session_word_ids']);
        foreach ($targets[$level] as $word_id) { $word_ids[$word_id] = $word_id; }
    }
    if (!$word_ids) { return []; }

    $public = ll_tools_wordset_page_get_public_lesson_preview_word_lookup($word_ids, false, $complete);
    if (!$complete) { return []; }
    $urls = ll_tools_user_progress_get_word_image_url_map(array_keys(array_filter($public)), 'medium');

    $previews = [];
    foreach ($targets as $level => $level_ids) {
        $previews[$level] = [];
        foreach ($level_ids as $word_id) {
            $url = $urls[$word_id] ?? '';
            if ($url === '' || in_array($url, $previews[$level], true)) { continue; }
            $previews[$level][] = $url;
            if (count($previews[$level]) === 2) { break; }
        }
    }
    return $previews;
}

function ll_tools_wordset_level_request_in_scope(int $user_id, int $wordset_id, array $payload, array $request, bool $write_locked = false) {
    $current_access = ll_tools_wordset_page_category_search_payload_access_signature($wordset_id, $user_id);
    if ($current_access === '' || !hash_equals($current_access, (string) ($payload['access_signature'] ?? ''))
        || empty($payload['level_policy']) || !hash_equals($payload['level_policy'], ll_tools_wordset_level_policy_signature($wordset_id))) {
        // Identity was already verified. Keep the displayed progress during refresh only while access still exists.
        return new WP_Error('ll_level_scope_changed', __('Reload this page to update your levels.', 'll-tools-text-domain'), [
            'status' => 403,
            'preserve_progress' => $user_id > 0 && $current_access !== '',
        ]);
    }
    $operation = $request['operation'] ?? '';
    $complete = true;
    if (ll_tools_is_young_child_profile($user_id)) {
        if ($operation !== 'summary') {
            return new WP_Error('ll_level_action_invalid', __('Unknown level action.', 'll-tools-text-domain'), ['status' => 400]);
        }
        // The child may have just mastered a prerequisite or lost access to a previously unlocked branch.
        $categories = ll_tools_get_wordset_page_categories($wordset_id, 2, ['defer_previews' => true], $complete);
        if (!$complete) { return ll_tools_wordset_level_read_error(); }
        $available = ll_tools_wordset_young_child_lessons($wordset_id, $user_id, $categories, $preparing);
        if ($preparing) { return ll_tools_wordset_level_preparing(); }
        $ids = wp_list_pluck($available, 'id');
        $previous = $payload['category_ids'] ?? [];
        if (array_diff($ids, $previous) || array_diff($previous, $ids)) {
            return new WP_Error('ll_level_scope_changed', __('Reload this page to update your levels.', 'll-tools-text-domain'), ['status' => 403]);
        }
        // Lesson cards fetch their star metrics separately. Only check whether prerequisites changed here.
        return ['levels' => []];
    }
    $scope = $user_id ? ll_tools_wordset_level_visible_study_scope($payload['level_scope'], $user_id, $complete) : $payload['level_scope'];
    if (!$complete) { return ll_tools_wordset_level_read_error(); }
    if ($operation === 'completion_seen') {
        return ll_tools_wordset_level_observe_completions($user_id, $wordset_id, $scope, $request['levels'] ?? []);
    }
    $level = filter_var($request['level'] ?? 0, FILTER_VALIDATE_INT);
    $mode = $request['launch_mode'] ?? '';
    $allow_due_review = ll_tools_child_profile_allows_due_review($user_id);
    if (($operation === 'interval' && !$allow_due_review) || ($operation === 'launch' && (
        ($mode === 'due' && !$allow_due_review)
        || ($mode === 'starred' && !ll_tools_child_profile_allows_stars($user_id))
        || ($mode === 'suggest_gender' && !ll_tools_child_profile_allows_advanced_quizzes($user_id))
    ))) {
        return new WP_Error('ll_level_action_invalid', __('Unknown level action.', 'll-tools-text-domain'), ['status' => 400]);
    }
    $global_review = $operation === 'launch' && in_array($mode, ['due', 'review'], true) && $level === 0;
    if ($operation !== 'summary' && !$global_review && (!$level || empty($scope[$level]))) {
        return new WP_Error('ll_level_unknown', __('This level is unavailable.', 'll-tools-text-domain'), ['status' => 400]);
    }
    if ($operation === 'quiz') {
        if (!in_array($mode, ll_tools_get_study_launch_mode_order(true, $user_id), true)) {
            return new WP_Error('ll_level_action_invalid', __('Unknown level action.', 'll-tools-text-domain'), ['status' => 400]);
        }
        return ll_tools_wordset_level_quiz($wordset_id, $user_id, $scope[$level], $mode, !empty($request['fast_start']))
            ?? new WP_Error('ll_level_no_activity', __('No quiz words are available for this selection.', 'll-tools-text-domain'), ['status' => 409]);
    }
    if ($operation === 'interval') {
        return ll_tools_wordset_level_save_interval($user_id, $wordset_id, $level, (int) filter_var($request['days'] ?? 0, FILTER_VALIDATE_INT));
    }
    $days = $allow_due_review ? ll_tools_wordset_level_intervals($user_id, $wordset_id, array_keys($scope))
        : array_fill_keys(array_keys($scope), 30);
    if (is_wp_error($days)) {
        return $days;
    }
    $now = time();
    if ($operation === 'summary') {
        // A browser with unsaved study events can display saved counters before
        // it is safe to freeze today's goals or persist mastery receipts.
        $levels_only = !empty($request['levels_only']);
        $reported_levels = !empty($request['progressive'])
            ? array_intersect(array_keys($scope), wp_parse_id_list($request['ready_levels'] ?? []))
            : null;
        $resume_after = (int) filter_var($request['resume_after'] ?? 0, FILTER_VALIDATE_INT);
        $cache = ll_tools_wordset_level_completion_cache($user_id);
        $saved = $cache === null ? null : (array) ($cache[$wordset_id] ?? []);
        $dashboard = ll_tools_wordset_level_dashboard($wordset_id, $user_id, $scope, $days, $now, !$levels_only,
            $reported_levels, $resume_after, $write_locked && !$levels_only, false, $saved);
        if (is_wp_error($dashboard)) {
            return $dashboard;
        }
        if ($levels_only) {
            unset($dashboard['completion_updates']);
        } elseif ($cache !== null && !empty($dashboard['completion_updates'])) {
            if (!$write_locked) { return new WP_Error('ll_level_completion_recheck'); }
            ll_tools_wordset_level_save_completions($user_id, $wordset_id, $cache, $dashboard['completion_updates']);
            unset($dashboard['completion_updates']);
        }
        $starred_thumbnails = ll_tools_wordset_level_starred_thumbnails($dashboard['levels']);
        foreach ($dashboard['levels'] as $key => &$row) {
            // One optional follow-up to the last lesson studied in this level.
            // It never replaces a planned round or counts as completing one.
            foreach (($row['last_studied_category_ids'] ?? []) as $category_id) {
                $activities = ll_tools_lesson_activities_for_category($wordset_id, $category_id);
                if (!$activities) { continue; }
                $activity = reset($activities);
                $row['lesson_activity'] = [
                    'id' => $activity['id'], 'category_id' => $category_id,
                    'label' => $activity['label'], 'url' => $activity['url'], 'icon' => $activity['icon'],
                ];
                if (($activity['placement'] ?? '') === 'level-card') {
                    $row['lesson_activity']['title'] = $activity['title'];
                    if ($activity['id'] === 'map-labels') {
                        $row['lesson_activity']['url'] = ($activity['quiz_level'] ?? null) === (int) $key
                            ? $activity['quiz_url'] : add_query_arg('ll_activity_level', (int) $key, $activity['url']);
                    }
                }
                break;
            }
            $row['days'] = $days[$key];
            $row['learn_word_count_label'] = ll_tools_wordset_level_activity_word_count($row['learn_word_count']);
            unset($row['learn_word_ids'], $row['learn_word_category_ids'], $row['last_studied_category_ids']);
            if ($row['practice_activity']) {
                // Cards need only the preview. Resolve exact targets again when the learner starts.
                $word_count = count($row['practice_activity']['session_word_ids']);
                $row['practice_activity']['word_count'] = $word_count;
                $row['practice_activity']['word_count_label'] = ll_tools_wordset_level_activity_word_count($word_count);
                if (($row['practice_activity']['focus'] ?? '') === 'starred') {
                    $row['practice_activity']['thumbnail_urls'] = $starred_thumbnails[$key] ?? [];
                }
                unset($row['practice_activity']['session_word_ids'], $row['practice_activity']['word_category_ids'],
                    $row['practice_activity']['bounded'], $row['practice_activity']['rotation_turn']);
            }
        }
        unset($row);
        if ($levels_only) { return $dashboard + ['levels_only' => true]; }
        if (!empty($dashboard['preparing'])) { return $dashboard; }
        $overall = $dashboard['overall'];
        $next_midnight = ll_tools_wordset_level_day_start($now, 1);
        return [
            'levels' => $dashboard['levels'],
            'due' => $overall['due'],
            'next_reset_in' => $next_midnight->getTimestamp() - $now,
            'review' => ['reason' => $overall['reason'], 'count' => $overall['count'], 'due' => $overall['due']]
                + array_intersect_key($overall, ['day' => true, 'goals' => true, 'completed' => true, 'focus' => true]),
        ];
    }
    if ($operation === 'level_game' && in_array($mode, ll_tools_wordset_level_game_slugs(), true)) {
        $levels = ll_tools_wordset_level_progress($wordset_id, $user_id, [$level => $scope[$level]], [$level => $days[$level]], $now);
        if (is_wp_error($levels)) { return $levels; }
        $plan = $levels[$level]['practice_activity'] ?? null;
        $entry = ($plan['game_slug'] ?? '') === $mode ? ll_tools_wordset_level_game_entry($wordset_id, $user_id, $plan) : null;
        return $entry ? ['game' => $entry + array_intersect_key($plan, ['rotation_turn' => true])] : new WP_Error('ll_level_no_activity', __('Game is unavailable right now.', 'll-tools-text-domain'), ['status' => 409]);
    }
    if ($global_review) {
        $reason = $request['goal_reason'] ?? '';
        if ($reason !== '' && ($mode !== 'review' || !in_array($reason, ll_tools_wordset_level_daily_reasons(false, ll_tools_is_middle_child_profile($user_id)), true))) {
            return new WP_Error('ll_level_action_invalid', __('Unknown level action.', 'll-tools-text-domain'), ['status' => 400]);
        }
        if ($reason !== '' && isset($request['goal_day']) && $request['goal_day'] !== ll_tools_wordset_level_day_start($now)->format('Y-m-d')) {
            return new WP_Error('ll_level_goal_changed', __('There is nothing to practice in this selection right now.', 'll-tools-text-domain'), ['status' => 409]);
        }
        // The board may still be visible after lesson caches expire. Resume preparation in
        // bounded steps, checking the full current scope and the selected goal on every attempt.
        $resume_after = $mode === 'review' ? (int) filter_var($request['resume_after'] ?? 0, FILTER_VALIDATE_INT) : null;
        $overall = ll_tools_wordset_level_overall_review($wordset_id, $user_id, $scope, $days, $now, $mode === 'review', $reason, $resume_after);
        if (is_wp_error($overall)) { return $overall; }
        $activity = $mode === 'due' && !$overall['due'] ? null : $overall['activity'];
        if ($reason !== '' && (!$activity || $reason !== $overall['reason'])) {
            return new WP_Error('ll_level_goal_changed', __('There is nothing to practice in this selection right now.', 'll-tools-text-domain'), ['status' => 409]);
        }
        if (!empty($activity['grammar'])) {
            $grammar = ll_tools_wordset_level_gender_grammar_launch($user_id, $wordset_id, $overall['day'], $activity);
            return $grammar ? ['reason' => 'gender', 'mode' => 'gender', 'gender_grammar' => $grammar]
                : new WP_Error('ll_level_no_activity', __('No quiz words are available for this selection.', 'll-tools-text-domain'), ['status' => 409]);
        }
        if ($activity && $mode === 'review') { $activity['reason'] = $overall['reason']; }
    } elseif ($operation === 'launch' && in_array($mode, ['learn', 'practice', 'due', 'hard', 'starred', 'suggest_gender'], true)) {
        // The finished words can only narrow an independently authorized selection.
        // A comma-delimited list avoids PHP's per-field limits on long review sequences.
        $finished = $request['finished_word_ids'] ?? '';
        if (!is_string($finished) || strlen($finished) > 120000 || ($finished !== '' && !preg_match('/\A[0-9]+(?:,[0-9]+)*+\z/', $finished))) {
            return new WP_Error('ll_level_action_invalid', __('Unknown level action.', 'll-tools-text-domain'), ['status' => 400]);
        }
        $excluded = wp_parse_id_list($finished);
        $activity = ll_tools_wordset_level_launch($wordset_id, $user_id, $scope[$level], $days[$level], $mode, $now, $level, $excluded);
    } else {
        return new WP_Error('ll_level_action_invalid', __('Unknown level action.', 'll-tools-text-domain'), ['status' => 400]);
    }
    if (!is_wp_error($activity ?? null) && !empty($activity['session_word_ids']) && !isset($activity['bounded'])) {
        $activity['bounded'] = ll_tools_wordset_level_bounded_plan($activity, 12, !empty($request['fast_start']));
    }
    return $activity ?? new WP_Error('ll_level_no_activity', __('There is nothing to practice in this selection right now.', 'll-tools-text-domain'), ['status' => 409]);
}

function ll_tools_wordset_levels_ajax(): void {
    check_ajax_referer('ll_tools_wordset_levels', 'nonce');
    $lease = [];
    if (!is_user_logged_in()) {
        $throttle = ll_tools_flashcards_public_ajax_throttle_status();
        if (empty($throttle['allowed'])) { ll_tools_flashcards_public_ajax_send_throttle_response($throttle); }
        $lease = ll_tools_flashcards_public_ajax_acquire_client_inflight();
        if (empty($lease['acquired'])) { ll_tools_flashcards_public_ajax_send_client_busy_response($lease); }
    }
    try {
        $result = ll_tools_wordset_level_request(get_current_user_id(), wp_unslash($_POST));
    } finally {
        if ($lease) { ll_tools_flashcards_public_ajax_release_client_inflight($lease); }
    }
    if (is_wp_error($result)) {
        $details = (array) $result->get_error_data();
        wp_send_json_error(array_merge($details, [
            'code' => $result->get_error_code(), 'message' => $result->get_error_message(),
        ]), (int) ($details['status'] ?? 503));
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_ll_tools_wordset_levels', 'll_tools_wordset_levels_ajax');
add_action('wp_ajax_nopriv_ll_tools_wordset_levels', 'll_tools_wordset_levels_ajax');

function ll_tools_wordset_level_badge(int $level): string {
    if ($level <= 0) {
        return '';
    }
    return '<span class="ll-wordset-level-badge" data-ll-level-badge="' . esc_attr((string) $level) . '">'
        . esc_html(sprintf(__('Level %d', 'll-tools-text-domain'), $level)) . '</span>';
}

/** Curriculum settings can change the next lesson without changing category visibility. */
function ll_tools_wordset_level_policy_signature(int $wordset_id): string {
    global $wpdb;
    $policy = [];
    foreach (['ll_wordset_category_ordering_mode', 'll_wordset_category_prerequisites', LL_TOOLS_WORDSET_STARTER_LESSON_META] as $key) {
        $wpdb->last_error = '';
        $policy[] = get_term_meta($wordset_id, $key, false);
        if ($wpdb->last_error !== '') {
            return '';
        }
    }
    $numbers = get_term_meta($wordset_id, LL_TOOLS_WORDSET_CURRICULUM_NUMBERS_META, false);
    if ($wpdb->last_error !== '') {
        return '';
    }
    if ($numbers) {
        $policy[] = $numbers;
    }
    return hash('sha256', serialize($policy));
}

/** Identify the rendered audience and catalog independently of broad cache generations. */
function ll_tools_wordset_level_recovery_scope(array $payload, array $catalog): string {
    $user_id = (int) ($payload['user_id'] ?? 0);
    $wordset_id = (int) ($payload['wordset_id'] ?? 0);
    if (!$user_id || !$wordset_id || empty($payload['level_scope']) || empty($payload['access_signature'])
        || empty($payload['level_policy']) || empty($payload['level_locale'])) {
        return '';
    }

    $levels = $payload['level_scope'];
    ksort($levels, SORT_NUMERIC);
    foreach ($levels as &$categories) {
        usort($categories, static fn(array $left, array $right): int => $left['id'] <=> $right['id']);
    }
    unset($categories);
    $search_ids = wp_parse_id_list($payload['category_ids'] ?? []);
    sort($search_ids, SORT_NUMERIC);
    $content = [];
    foreach ($catalog['levels'] ?? [] as $level) {
        $ids = wp_parse_id_list($level['contentIds'] ?? []);
        sort($ids, SORT_NUMERIC);
        $content[(int) $level['level']] = $ids;
    }
    ksort($content, SORT_NUMERIC);

    return hash_hmac('sha256', serialize([
        'wordset_level_recovery_v1',
        get_current_blog_id(),
        $wordset_id,
        $user_id,
        $payload['level_locale'],
        $payload['level_policy'],
        $levels,
        $search_ids,
        $content,
        ll_tools_child_profile_content_signature($user_id),
        ll_tools_wordset_page_current_user_can_preview_inactive_categories($wordset_id),
        !empty($catalog['lessonsOnly']),
        !empty($catalog['middleChildProfile']),
        !empty($catalog['allowStars']),
        !empty($catalog['allowDueReview']),
        !empty($catalog['allowAdvancedQuizzes']),
        !empty($catalog['gamesUrl']),
        !empty($catalog['transcriptionReviewNonce']),
    ]), wp_salt('nonce'));
}

function ll_tools_wordset_level_completion_key(): string {
    global $wpdb;
    return $wpdb->get_blog_prefix() . 'll_tools_level_completions_seen';
}

function ll_tools_wordset_level_completion_history(int $user_id) {
    global $wpdb;
    $wpdb->last_error = '';
    $history = get_user_meta($user_id, ll_tools_wordset_level_completion_key(), true);
    if ($wpdb->last_error !== '' || ($history !== '' && !is_array($history))) { return ll_tools_wordset_level_read_error(); }
    return $history === '' ? [] : $history;
}

/** These receipts record what this learner has seen. They never grant or change mastery. */
function ll_tools_wordset_level_observe_completions(int $user_id, int $wordset_id, array $scope, $observed) {
    if (!$user_id || !$wordset_id || !is_array($observed) || !$observed || count($observed) > 32) {
        return ll_tools_wordset_level_read_error();
    }
    foreach ($observed as $level => $value) {
        if (!is_int($level) || empty($scope[$level]) || !in_array($value, [0, 1, '0', '1'], true)) {
            return ll_tools_wordset_level_read_error();
        }
    }
    return ll_tools_offline_app_run_user_data_write_locked($user_id, static function () use ($user_id, $wordset_id, $observed) {
        wp_cache_delete($user_id, 'user_meta');
        $courses = ll_tools_wordset_level_completion_history($user_id);
        if (is_wp_error($courses)) { return $courses; }
        $history = $courses[$wordset_id] ?? [];
        if (!is_array($history)) { return ll_tools_wordset_level_read_error(); }
        $next = $history;
        $celebrate = [];
        foreach ($observed as $level => $value) {
            if (($history[$level] ?? null) === 0 && (int) $value === 1) { $celebrate[] = $level; }
            // Unknown completed levels establish a quiet baseline; old tabs cannot reset it.
            $next[$level] = max((int) ($history[$level] ?? 0), (int) $value);
        }
        if ($next !== $history) {
            $courses[$wordset_id] = $next;
            if (!ll_tools_user_progress_update_meta_verified($user_id, ll_tools_wordset_level_completion_key(), $courses)) {
                return ll_tools_wordset_level_read_error();
            }
        }
        return ['history' => array_intersect_key($next, $observed), 'celebrate' => $celebrate];
    });
}
