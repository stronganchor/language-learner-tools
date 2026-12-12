<?php
if (!defined('WPINC')) { die; }

const LL_TOOLS_YOUNG_CHILD_EARLY_LESSONS_META = 'll_tools_young_child_early_lessons';
const LL_TOOLS_WORDSET_STARTER_LESSON_META = 'll_tools_wordset_starter_lesson';
const LL_TOOLS_WORDSET_CURRICULUM_NUMBERS_META = 'll_tools_wordset_curriculum_level_numbers';

function ll_tools_wordset_curriculum_purge_public_pages($meta_id, int $wordset_id, string $meta_key): void {
    if ($wordset_id > 0 && in_array($meta_key, [
        'll_wordset_category_prerequisites', 'll_wordset_category_ordering_mode', LL_TOOLS_WORDSET_STARTER_LESSON_META,
        LL_TOOLS_WORDSET_CURRICULUM_NUMBERS_META,
    ], true) && function_exists('ll_tools_purge_public_static_cache_once')) {
        ll_tools_purge_public_static_cache_once(['wordset_ids' => [$wordset_id]]);
    }
}
add_action('added_term_meta', 'll_tools_wordset_curriculum_purge_public_pages', 30, 3);
add_action('updated_term_meta', 'll_tools_wordset_curriculum_purge_public_pages', 30, 3);
add_action('deleted_term_meta', 'll_tools_wordset_curriculum_purge_public_pages', 30, 3);

function ll_tools_wordset_curriculum_read_error(): WP_Error {
    return new WP_Error('curriculum_read_incomplete', __('The curriculum could not be loaded. Please try again.', 'll-tools-text-domain'));
}

/**
 * Turkish Textbook publishes its ranked reference list as a playable category.
 * Keep the list in the ordinary catalog without counting it as a course lesson.
 *
 * @return bool|WP_Error
 */
function ll_tools_wordset_curriculum_is_turkish_reference(int $wordset_id, int $category_id) {
    if ($wordset_id !== 8062 || $category_id !== 8121) {
        return false;
    }
    $host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    if (!in_array($host, ['www.turkishtextbook.com', 'turkishtextbook.com'], true)) {
        return false;
    }
    global $wpdb;
    $wpdb->last_error = '';
    $wordset = get_term($wordset_id, 'wordset');
    if ($wpdb->last_error !== '' || is_wp_error($wordset)) {
        return ll_tools_wordset_curriculum_read_error();
    }
    if (!($wordset instanceof WP_Term) || $wordset->slug !== 'vocab') {
        return false;
    }
    $category = get_term($category_id, 'word-category');
    if ($wpdb->last_error !== '' || is_wp_error($category)) {
        return ll_tools_wordset_curriculum_read_error();
    }
    return $category instanceof WP_Term && $category->slug === 'most-common-words-vocab';
}

/**
 * Compute depths on the saved wordset graph before projecting onto the caller's
 * authorized, active category IDs. No hidden category IDs, names or counts are
 * returned. Raw prerequisite depths in storage and existing APIs remain zero-based.
 *
 * @return array{enabled:bool,levels:array<int,int[]>}|WP_Error
 */
function ll_tools_wordset_curriculum_groups(int $wordset_id, array $visible_category_ids, ?array $assignments = null) {
    $disabled = ['enabled' => false, 'levels' => []];
    $visible_category_ids = ll_tools_wordset_normalize_category_id_list($visible_category_ids);
    if ($wordset_id <= 0 || !$visible_category_ids) {
        return $disabled;
    }
    $assignments = $assignments ?? ll_tools_wordset_curriculum_assignment_map($wordset_id);
    if (is_wp_error($assignments)) {
        return $assignments;
    }
    if (!$assignments) {
        return $disabled;
    }
    $groups = ['enabled' => true, 'levels' => []];
    foreach ($visible_category_ids as $category_id) {
        $reference = ll_tools_wordset_curriculum_is_turkish_reference($wordset_id, $category_id);
        if (is_wp_error($reference)) {
            return $reference;
        }
        if ($reference) {
            continue;
        }
        $level = $assignments[$category_id] ?? 1;
        $groups['levels'][$level][] = $category_id;
    }
    if (!empty($groups['levels'][1])) {
        $starter_id = (int) get_term_meta($wordset_id, LL_TOOLS_WORDSET_STARTER_LESSON_META, true);
        $position = array_search($starter_id, $groups['levels'][1], true);
        if ($position !== false && $position > 0) {
            array_splice($groups['levels'][1], $position, 1);
            array_unshift($groups['levels'][1], $starter_id);
        }
    }
    ksort($groups['levels'], SORT_NUMERIC);
    return $groups;
}

/** Unlisted categories belong to level one when the wordset has a prerequisite graph. */
function ll_tools_wordset_curriculum_assignment_map(int $wordset_id) {
    global $wpdb;
    $wpdb->last_error = '';
    $mode = ll_tools_wordset_get_category_ordering_mode($wordset_id);
    if ($wpdb->last_error !== '') {
        return ll_tools_wordset_curriculum_read_error();
    }
    if ($mode !== 'prerequisite') {
        return [];
    }

    $raw = get_term_meta($wordset_id, 'll_wordset_category_prerequisites', true);
    if ($wpdb->last_error !== '') {
        return ll_tools_wordset_curriculum_read_error();
    }
    $source_graph = ll_tools_wordset_normalize_category_prereq_map($raw);
    if (!$source_graph) {
        return [];
    }
    $graph = ll_tools_wordset_isolation_remap_prerequisite_map_for_wordset($source_graph, $wordset_id, false, $complete);
    if (!$complete || $wpdb->last_error !== '' || !$graph) {
        return ll_tools_wordset_curriculum_read_error();
    }
    $graph_nodes = [];
    foreach ($graph as $category_id => $dependencies) {
        $graph_nodes[$category_id] = true;
        foreach ($dependencies as $dependency_id) {
            $graph_nodes[$dependency_id] = true;
        }
    }
    $level_info = ll_tools_wordset_calculate_prereq_levels(array_keys($graph_nodes), $graph);
    if ($level_info['has_cycle']) {
        return [];
    }

    $jumps = get_term_meta($wordset_id, LL_TOOLS_WORDSET_CURRICULUM_NUMBERS_META, true);
    if ($wpdb->last_error !== '') {
        return ll_tools_wordset_curriculum_read_error();
    }
    $numbers = ll_tools_wordset_curriculum_level_numbers($level_info['levels'], $jumps);
    if (is_wp_error($numbers)) {
        return $numbers;
    }

    $assignments = [];
    foreach ($level_info['levels'] as $category_id => $depth) {
        $assignments[$category_id] = $numbers[$depth + 1] ?? ($depth + 1);
    }
    return $assignments;
}

/**
 * Allow gaps in a course's published lesson sequence, without placeholder prerequisites.
 * A jump [3 => 5] numbers successive graph levels 1, 2, 5, 6, ... . Level 1 always
 * remains the starter. Keep custom numbers within the browser's layout slot budget.
 *
 * @return array<int,int>|WP_Error
 */
function ll_tools_wordset_curriculum_level_numbers(array $depths, $jumps) {
    if ($jumps === '' || $jumps === [] || !$depths) {
        return [];
    }
    if (!is_array($jumps) || count($jumps) > 1024) {
        return ll_tools_wordset_curriculum_read_error();
    }
    $numbers = [];
    $offset = 0;
    $last = max($depths) + 1;
    ksort($jumps, SORT_NUMERIC);
    foreach ($jumps as $index => $number) {
        if (!is_int($index) || $index < 2 || !is_int($number) || $number < $index + $offset || $number > 1024) {
            return ll_tools_wordset_curriculum_read_error();
        }
        $offset = $number - $index;
    }

    // A graph has at least one category at each depth through the longest path.
    $offset = 0;
    for ($index = 1; $index <= $last; ++$index) {
        if (isset($jumps[$index])) {
            $offset = $jumps[$index] - $index;
        }
        if ($index + $offset > 1024) {
            return ll_tools_wordset_curriculum_read_error();
        }
        $numbers[$index] = $index + $offset;
    }
    return $numbers;
}

/**
 * Expose roots and curated early lessons first, then reachable lessons as prerequisites are mastered.
 * Keep inaccessible prerequisites in the graph so a hidden branch cannot become a root.
 * An unavailable membership projection can be retried without unlocking that branch.
 */
function ll_tools_wordset_young_child_lessons(int $wordset_id, int $user_id, array $categories, ?bool &$preparing = null): array {
    global $wpdb;
    $preparing = false;
    $wpdb->last_error = '';
    $goals = ll_tools_get_user_study_goals($user_id);
    if ($wpdb->last_error !== '' || is_wp_error(ll_tools_user_progress_get_source_error())) {
        $preparing = true;
        return [];
    }
    $hidden = array_fill_keys(array_merge($goals['ignored_category_ids'] ?? [], ll_tools_child_profile_hidden_category_ids($user_id)), true);
    $remaining = [];
    foreach ($categories as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id && !isset($hidden[$id]) && !empty($row['is_public']) && empty($row['hidden']) && empty($row['is_virtual_category'])) {
            $row['url'] = $row['card_reference_url'] = '';
            $row['gender_supported'] = $row['self_check_supported'] = false;
            $row['learning_supported'] = !empty($row['learning_supported']) && ll_tools_young_child_picture_quiz_config($row, 'learning');
            $row['practice_supported'] = ll_tools_young_child_picture_quiz_config($row);
            $remaining[$id] = $row;
        }
    }
    $mode = ll_tools_wordset_get_category_ordering_mode($wordset_id);
    $raw = $mode === 'prerequisite' ? get_term_meta($wordset_id, 'll_wordset_category_prerequisites', true) : [];
    if ($wpdb->last_error !== '') {
        $preparing = true;
        return [];
    }
    $graph = ll_tools_wordset_isolation_remap_prerequisite_map_for_wordset($raw, $wordset_id, false, $complete);
    if (!$complete) {
        $preparing = true;
        return [];
    }
    $needed = [];
    foreach (array_intersect_key($graph, $remaining) as $parents) {
        $needed += array_fill_keys($parents, true);
    }
    $unlocked = array_diff_key($remaining, $graph);
    $early_lessons = $graph ? get_term_meta($wordset_id, LL_TOOLS_YOUNG_CHILD_EARLY_LESSONS_META, true) : [];
    if ($wpdb->last_error !== '') {
        $preparing = true;
        return [];
    }
    foreach (ll_tools_wordset_normalize_category_id_list((array) $early_lessons) as $id) {
        if (isset($remaining[$id])) {
            // Offer this card without advancing any other lesson's prerequisite chain.
            $unlocked[$id] = $remaining[$id];
        }
    }
    $mastered = [];
    while ($remaining) {
        $ready = [];
        foreach ($remaining as $id => $row) {
            if (!array_diff_key(array_fill_keys($graph[$id] ?? [], true), $mastered)) {
                $unlocked[$id] = $row;
                unset($remaining[$id]);
                if (isset($needed[$id])) {
                    $ready[$id] = [$row];
                }
            }
        }
        if (!$ready || !$remaining) { break; }
        // A separate group per lesson lets the existing bounded projection report ready lessons independently.
        $data = ll_tools_wordset_level_member_progress($wordset_id, $user_id, $ready, reported_levels: []);
        if (is_wp_error($data)) {
            $preparing = true;
            break;
        }
        $preparing = $preparing || !empty($data['preparing']);
        $learned = array_filter($data['progress'], 'll_tools_user_progress_word_is_mastered');
        foreach ($data['members'] as $id => $words) {
            if ($words && !array_diff_key($words, $learned)) {
                $mastered[$id] = true;
            }
        }
    }
    // Preserve mastered text prerequisites, but only offer lessons the child can play without reading.
    return array_values(array_filter($unlocked, static fn(array $row): bool => $row['learning_supported'] || $row['practice_supported']));
}
