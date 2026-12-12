<?php
if (!defined('ABSPATH')) { exit; }

/** A learner's status belongs to a word, including words shared by several wordsets. */
function ll_tools_wordset_games_progress_scope(int $wordset_id, int $user_id, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $scope = ['has_progress' => false, 'starter_category_id' => 0];
    if ($wordset_id <= 0) { return $scope; }
    if ($user_id > 0) {
        $tables = ll_tools_user_progress_table_names();
        // Match ll_tools_user_progress_word_is_studied(). An empty or star-only row is not study.
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$tables['words']} progress
             JOIN {$wpdb->posts} word ON word.ID = progress.word_id
             JOIN {$wpdb->term_relationships} rel ON rel.object_id = word.ID
             JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = rel.term_taxonomy_id
             WHERE progress.user_id = %d AND tt.taxonomy = 'wordset' AND tt.term_id = %d
               AND word.post_type = 'words' AND word.post_status = 'publish'
               AND (progress.total_coverage > 0 OR progress.correct_clean > 0
                    OR progress.correct_after_retry > 0 OR progress.incorrect > 0)
             LIMIT 1",
            $user_id, $wordset_id
        ));
        $complete = $wpdb->last_error === '';
        // A failed progress read must not switch a returning learner into the beginner pool.
        if ($found !== null || !$complete) {
            $scope['has_progress'] = true;
            return $scope;
        }
    }

    $scope['starter_category_id'] = ll_tools_wordset_games_starter_category_id($wordset_id, $complete);
    return $scope;
}

/** Resolve the lesson within the wordset, including isolated copies with wordset-specific slugs. */
function ll_tools_wordset_games_starter_category_id(int $wordset_id, ?bool &$complete = null): int {
    $complete = true;
    if ($wordset_id <= 0) { return 0; }
    // A course may choose a specific owned lesson without matching translated names.
    // The game pools still enforce visibility, exclusions and each game's media rules.
    global $wpdb;
    $wpdb->last_error = '';
    $configured = get_term_meta($wordset_id, 'll_tools_games_starter_category_id', true);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return 0;
    }
    if ($configured !== '') {
        $id = filter_var($configured, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id || ll_tools_get_category_wordset_owner_id($id, $complete) !== $wordset_id || !$complete) {
            return 0;
        }
        $members = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, $id, 1, 0, $complete);
        return $complete && $members ? $id : 0;
    }

    $name = (string) apply_filters('ll_tools_wordset_games_starter_lesson_name', 'Hayvanlar 1', $wordset_id);
    if ($name === '') { return 0; }
    $candidates = get_terms(['taxonomy' => 'word-category', 'name' => $name, 'hide_empty' => false, 'fields' => 'ids']);
    if (is_wp_error($candidates)) {
        $complete = false;
        return 0;
    }
    foreach ($candidates as $id) {
        $word_ids = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, (int) $id, 1, 0, $category_complete);
        $complete = $complete && $category_complete;
        if ($word_ids) {
            return (int) $id;
        }
    }
    return 0;
}
