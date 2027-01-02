<?php
defined('ABSPATH') || exit;

require_once dirname(__DIR__) . '/pages/lesson-map.php';

/** Read an explicit, bounded allowlist. No course, category or title heuristics. */
function ll_tools_lesson_activity_categories(int $wordset_id, string $id): array {
    if ($wordset_id < 1 || !in_array($id, ['map-labels', 'family-tree'], true)) { return []; }
    $all = get_term_meta($wordset_id, 'll_tools_lesson_activities', true);
    $entry = is_array($all) ? ($all[$id] ?? null) : null;
    if (!is_array($entry) || !is_array($entry['categories'] ?? null) || count($entry['categories']) > 64
        || ($id === 'map-labels' && ($entry['map'] ?? '') !== 'biblical-geography')) {
        return [];
    }
    $ids = [];
    foreach ($entry['categories'] as $value) {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)
            || !filter_var($value, FILTER_VALIDATE_INT)) { return []; }
        $ids[(int) $value] = (int) $value;
    }
    return array_values($ids);
}

/** Use the existing two-segment lesson route only when its exact leaf is free. */
function ll_tools_lesson_map_quiz_route(WP_Term $term, array $entry): array {
    $number = $entry['quiz_number'] ?? '';
    if (($entry['placement'] ?? '') !== 'level-card' || !is_string($number) || strlen($number) > 24
        || !preg_match('/^([1-9][0-9]*)(?:\.[0-9]+)*$/D', $number, $parts)
        || !filter_var($parts[1], FILTER_VALIDATE_INT) || !get_option('permalink_structure')
        || !ll_tools_content_route_wordset_enabled($term)) {
        return [];
    }
    $slug = 'quiz-' . str_replace('.', '-', $number);
    $path = $term->slug . '/' . $slug;
    // A course landing page at /course/ is compatible with /course/quiz-55-5/.
    if (ll_tools_content_route_conflicting_post($path)
        || ll_tools_find_vocab_lesson_post_id($term->slug, $slug, $ambiguous) || $ambiguous) {
        return [];
    }
    return ['path' => $path, 'level' => (int) $parts[1]];
}

/** The same eligibility checks serve cards, next steps, lesson banners and direct map launches. */
function ll_tools_lesson_activities_for_category(int $wordset_id, int $category_id): array {
    $settings = $wordset_id > 0 ? get_term_meta($wordset_id, 'll_tools_lesson_activities', true) : [];
    if ($category_id < 1 || !is_array($settings) || !$settings) {
        return [];
    }
    $map = in_array($category_id, ll_tools_lesson_activity_categories($wordset_id, 'map-labels'), true);
    $tree = in_array($category_id, ll_tools_lesson_activity_categories($wordset_id, 'family-tree'), true);
    if ((!$map && !$tree) || ll_tools_is_young_child_profile()) { return []; }

    $term = get_term($wordset_id, 'wordset');
    if (!$term instanceof WP_Term || !ll_tools_user_can_view_wordset($term)
        || !ll_tools_user_can_view_category($category_id)
        || ll_tools_get_category_wordset_owner_id($category_id, $complete) !== $wordset_id || !$complete) {
        return [];
    }
    $uid = get_current_user_id();
    if ($uid && !ll_tools_user_progress_category_ids_in_scope([['id' => $category_id]], [], ll_tools_get_user_study_goals($uid))) {
        return [];
    }
    $lessons = ll_tools_wordset_page_get_published_vocab_lesson_category_map($wordset_id);
    $lesson = (int) ($lessons['map'][$category_id] ?? 0);
    if (!$lesson || empty($lessons['complete']) || !empty($lessons['stale'])
        || get_post_status($lesson) !== 'publish' || ll_tools_vocab_lesson_is_preview_only($lesson)
        || !ll_tools_vocab_lesson_activity_context_is_accessible($lesson, $category_id, $wordset_id)) {
        return [];
    }

    $games = [];
    if ($map) {
        $games[] = [
            'id' => 'map-labels', 'icon' => 'map', 'label' => __('Label the map', 'll-tools-text-domain'),
            'url' => add_query_arg(['ll_lesson_activity' => 'map-labels', 'll_activity_lesson' => $lesson], home_url('/')),
        ];
    }
    if ($tree && ll_tools_family_tree_enabled($term)) {
        // The same authored tree can be linked to several cards on one page.
        $cache =& ll_tools_site_request_cache(__FUNCTION__);
        $key = $wordset_id . ':' . $uid . ':' . ll_tools_get_wordset_cache_epoch() . ':' . ll_tools_get_quiz_content_cache_epoch([$wordset_id]);
        $cache[$key] ??= (bool) ll_tools_family_tree_config($term);
        if ($cache[$key]) {
            $games[] = [
                'id' => 'family-tree', 'icon' => 'tree', 'label' => ll_tools_family_tree_text()['title'],
                'url' => add_query_arg('ll_game', 'family-tree', ll_tools_get_wordset_page_view_url($term, 'games')),
            ];
        }
    }
    // Keep the same authorized lesson launch even when several lessons share one card.
    foreach ($games as $key => $game) {
        $entry = $settings[$game['id']];
        if (($entry['placement'] ?? '') !== 'level-card') { continue; }
        $number = $entry['quiz_number'] ?? '';
        $numbered = is_string($number) && strlen($number) <= 24 && preg_match('/^[0-9]+(?:\.[0-9]+)*$/D', $number);
        $games[$key]['placement'] = 'level-card';
        // Translators: %s is a quiz number, for example 55.5.
        $games[$key]['title'] = $numbered ? sprintf(__('Quiz %s', 'll-tools-text-domain'), $number) : $game['label'];
        $games[$key]['image'] = LL_TOOLS_BASE_URL . ($game['id'] === 'map-labels'
            ? 'media/lesson-maps/nile.webp' : 'media/family-tree/card.svg');
        // Keep the lesson-specific URL for video returns and cards on other levels.
        if ($game['id'] === 'map-labels' && ($route = ll_tools_lesson_map_quiz_route($term, $entry))) {
            $games[$key]['quiz_url'] = home_url(user_trailingslashit($route['path']));
            $games[$key]['quiz_level'] = $route['level'];
        }
    }
    return $games;
}

function ll_tools_lesson_activities_changed($meta_id, $term_id, $key): void {
    if ($key === 'll_tools_lesson_activities'
        || (in_array($key, ['ll_tools_family_tree_live', 'll_tools_family_tree'], true)
            && ll_tools_lesson_activity_categories((int) $term_id, 'family-tree'))) {
        ll_tools_bump_wordset_cache_epoch([(int) $term_id]);
    }
}
foreach (['added_term_meta', 'updated_term_meta', 'deleted_term_meta'] as $ll_activity_hook) {
    add_action($ll_activity_hook, 'll_tools_lesson_activities_changed', 20, 3);
}
unset($ll_activity_hook);

/** Resolve only a published assignment. A bad launch may never open the course deck. */
function ll_tools_lesson_map_target(array $query): int {
    $raw = $query['ll_activity_lesson'] ?? null;
    if (($query['ll_lesson_activity'] ?? null) !== 'map-labels' || (!is_string($raw) && !is_int($raw))
        || !preg_match('/^[1-9][0-9]*$/D', (string) $raw) || !filter_var($raw, FILTER_VALIDATE_INT)) {
        return 0;
    }
    $lesson = (int) $raw;
    if (get_post_type($lesson) !== 'll_vocab_lesson' || get_post_status($lesson) !== 'publish') { return 0; }
    $ws = (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true);
    $cat = (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    foreach (ll_tools_lesson_activities_for_category($ws, $cat) as $activity) {
        if ($activity['id'] === 'map-labels') {
            $lessons = ll_tools_wordset_page_get_published_vocab_lesson_category_map($ws);
            return (int) ($lessons['map'][$cat] ?? 0) === $lesson ? $lesson : 0;
        }
    }
    return 0;
}

/** Only an actual parent lesson can replace the vocabulary lesson as the return destination. */
function ll_tools_lesson_map_return_lesson(int $lesson, array $query): int {
    $from = filter_var($query['ll_activity_from'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$from || get_post_type($from) !== 'll_content_lesson' || get_post_status($from) !== 'publish'
        || post_password_required($from)
        || ll_tools_get_content_lesson_wordset_id($from) !== (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true)) {
        return $lesson;
    }
    $category = (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true);
    return in_array($category, ll_tools_get_content_lesson_related_category_ids($from), true) ? $from : $lesson;
}

/** Only unresolved, unambiguous lesson paths can be map bookmarks. */
function ll_tools_lesson_map_bookmark(): array {
    if (!is_404() || !get_query_var('_ll_try_lesson_word')
        || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
        || !str_starts_with((string) get_query_var('ll_vocab_lesson_category'), 'quiz-')) {
        return [];
    }
    $term = get_term_by('slug', get_query_var('ll_vocab_lesson_wordset'), 'wordset');
    if (!$term instanceof WP_Term) { return []; }
    $ws = (int) $term->term_id;
    $categories = ll_tools_lesson_activity_categories($ws, 'map-labels');
    if (!$categories) { return []; }
    $entry = get_term_meta($ws, 'll_tools_lesson_activities', true)['map-labels'] ?? null;
    $route = is_array($entry) ? ll_tools_lesson_map_quiz_route($term, $entry) : [];
    if (!$route || ll_tools_content_route_request_path() !== $route['path']) { return []; }

    // The link belongs to the shared game, even if one linked lesson becomes hidden.
    $lessons = ll_tools_wordset_page_get_published_vocab_lesson_category_map($ws);
    foreach ($categories as $category) {
        $lesson = (int) ($lessons['map'][$category] ?? 0);
        if ($lesson && (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_WORDSET_META, true) === $ws
            && (int) get_post_meta($lesson, LL_TOOLS_VOCAB_LESSON_CATEGORY_META, true) === $category
            && ll_tools_lesson_map_target(['ll_lesson_activity' => 'map-labels', 'll_activity_lesson' => $lesson])) {
            return ['lesson' => $lesson, 'level' => $route['level']];
        }
    }
    return ['lesson' => 0, 'level' => $route['level']];
}

function ll_tools_output_lesson_map(int $lesson, int $level): void {
    nocache_headers();
    if (!$lesson) {
        wp_die(esc_html__('Game is unavailable right now.', 'll-tools-text-domain'), '', ['response' => 404]);
    }
    status_header(200);
    header('X-Robots-Tag: noindex, nofollow');
    ll_tools_lesson_map_page($lesson, $level);
    exit;
}

// Resolve an explicitly numbered activity before the optional single-word redirect.
function ll_tools_serve_lesson_map_bookmark(): void {
    $bookmark = ll_tools_lesson_map_bookmark();
    if (!$bookmark) { return; }
    if (isset($_GET['ll_lesson_activity']) || isset($_GET['ll_activity_lesson'])) {
        ll_tools_output_lesson_map(0, 0);
    }
    ll_tools_output_lesson_map($bookmark['lesson'], $bookmark['level']);
}
add_action('template_redirect', 'll_tools_serve_lesson_map_bookmark', -1);

function ll_tools_serve_lesson_map(): void {
    if (!array_key_exists('ll_lesson_activity', $_GET)) { return; }
    $lesson = ll_tools_lesson_map_target($_GET);
    $level = filter_var($_GET['ll_activity_level'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    ll_tools_output_lesson_map($lesson ? ll_tools_lesson_map_return_lesson($lesson, $_GET) : 0, (int) $level);
}
add_action('template_redirect', 'll_tools_serve_lesson_map', 5);
