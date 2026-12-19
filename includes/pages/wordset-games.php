<?php
// /includes/pages/wordset-games.php
if (!defined('WPINC')) { die; }
require_once dirname(__DIR__) . '/lib/mutation-job-state.php';

function ll_tools_wordset_games_min_word_count(): int {
    return max(5, (int) apply_filters('ll_tools_wordset_games_min_word_count', 5));
}

function ll_tools_wordset_games_round_options(): array {
    $raw_options = apply_filters('ll_tools_wordset_games_round_options', [20, 50, 100, 'all']);
    $options = [];

    foreach ((array) $raw_options as $raw_option) {
        if (is_string($raw_option) && strtolower(trim($raw_option)) === 'all') {
            $options['all'] = 'all';
            continue;
        }

        $count = (int) $raw_option;
        if ($count > 0) {
            $options[(string) $count] = $count;
        }
    }

    if (empty($options)) {
        $options['20'] = 20;
        $options['50'] = 50;
        $options['100'] = 100;
        $options['all'] = 'all';
    }

    return array_values($options);
}

function ll_tools_wordset_games_default_round_option() {
    $default = apply_filters('ll_tools_wordset_games_default_round_option', 50);
    if (is_string($default) && strtolower(trim($default)) === 'all') {
        return 'all';
    }

    $default = (int) $default;
    if ($default > 0) {
        return $default;
    }

    return 50;
}

function ll_tools_wordset_games_space_shooter_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_space_shooter_launch_word_cap', 60));
}

function ll_tools_wordset_games_bubble_pop_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_bubble_pop_launch_word_cap', 60));
}

function ll_tools_wordset_games_speaking_practice_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_speaking_practice_launch_word_cap', 60));
}

function ll_tools_wordset_games_speaking_stack_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_speaking_stack_launch_word_cap', 60));
}

function ll_tools_wordset_games_speaking_match_candidate_cap(): int {
    return max(1, (int) apply_filters('ll_tools_wordset_games_speaking_match_candidate_cap', 8));
}

function ll_tools_wordset_games_unscramble_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_unscramble_launch_word_cap', 60));
}

function ll_tools_wordset_games_lineup_min_sequence_length(): int {
    return max(2, min(60, (int) apply_filters('ll_tools_wordset_games_lineup_min_sequence_length', 3)));
}

function ll_tools_wordset_games_lineup_launch_sequence_cap(): int {
    return max(1, min(10, (int) apply_filters('ll_tools_wordset_games_lineup_launch_sequence_cap', 3)));
}

function ll_tools_wordset_games_lineup_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_lineup_min_sequence_length();
    return max($minimum, min(60, (int) apply_filters('ll_tools_wordset_games_lineup_launch_word_cap', 24)));
}

function ll_tools_wordset_games_unscramble_min_tile_count(): int {
    return max(2, (int) apply_filters('ll_tools_wordset_games_unscramble_min_tile_count', 3));
}

function ll_tools_wordset_games_unscramble_max_tile_count(): int {
    return max(
        ll_tools_wordset_games_unscramble_min_tile_count(),
        (int) apply_filters('ll_tools_wordset_games_unscramble_max_tile_count', 18)
    );
}

function ll_tools_wordset_games_unscramble_max_unit_count(): int {
    return max(
        ll_tools_wordset_games_unscramble_min_tile_count(),
        (int) apply_filters('ll_tools_wordset_games_unscramble_max_unit_count', 14)
    );
}

function ll_tools_wordset_games_speaking_isolation_max_duration_seconds(): float {
    return max(0.5, (float) apply_filters('ll_tools_wordset_games_speaking_isolation_max_duration_seconds', 3.25));
}

function ll_tools_wordset_games_speaking_isolation_max_word_count(): int {
    return max(1, (int) apply_filters('ll_tools_wordset_games_speaking_isolation_max_word_count', 2));
}

function ll_tools_wordset_games_render_page_icon(string $class = 'll-wordset-games-icon'): string {
    $class_attr = $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    return '<svg' . $class_attr . ' viewBox="0 0 256 256" width="18" height="18" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">'
        . '<path d="M72 88C52 88 38 102 34 122L26 162C22 184 38 202 58 202C70 202 80 197 88 188L102 172H154L168 188C176 197 186 202 198 202C218 202 234 184 230 162L222 122C218 102 204 88 184 88H72Z" fill="#2F3B52"/>'
        . '<rect x="72" y="114" width="14" height="40" rx="4" fill="#FFFFFF"/>'
        . '<rect x="59" y="127" width="40" height="14" rx="4" fill="#FFFFFF"/>'
        . '<circle cx="178" cy="121" r="10" fill="#FFFFFF"/>'
        . '<circle cx="196" cy="139" r="10" fill="#FFFFFF"/>'
        . '<circle cx="160" cy="139" r="10" fill="#FFFFFF"/>'
        . '<circle cx="178" cy="157" r="10" fill="#FFFFFF"/>'
        . '<rect x="112" y="124" width="14" height="8" rx="4" fill="#D9E2F2"/>'
        . '<rect x="130" y="124" width="14" height="8" rx="4" fill="#D9E2F2"/>'
        . '</svg>';
}

function ll_tools_wordset_games_render_icon(string $class = 'll-wordset-games-icon'): string {
    $class_attr = $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    return '<svg' . $class_attr . ' viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg" fill="none" aria-hidden="true" focusable="false">'
        . '<path d="M12 3.2L17.95 17.9L12 14.65L6.05 17.9L12 3.2Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>'
        . '<path d="M12 6.55L14.15 11.9H9.85L12 6.55Z" fill="currentColor"/>'
        . '<path d="M9.65 15.1C9.86 16.44 10.74 17.45 12 17.45C13.26 17.45 14.14 16.44 14.35 15.1H9.65Z" fill="currentColor"/>'
        . '<path d="M9.25 14.1H14.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>'
        . '<path d="M8.15 18.05L6.35 20.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>'
        . '<path d="M15.85 18.05L17.65 20.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>'
        . '</svg>';
}

function ll_tools_wordset_games_render_bubble_icon(string $class = 'll-wordset-games-icon'): string {
    $class_attr = $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    return '<svg' . $class_attr . ' viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg" fill="none" aria-hidden="true" focusable="false">'
        . '<circle cx="10.8" cy="12" r="5.8" fill="currentColor" fill-opacity="0.18" stroke="currentColor" stroke-width="1.5"/>'
        . '<circle cx="8.8" cy="9.9" r="1.4" fill="currentColor" fill-opacity="0.72"/>'
        . '<circle cx="17.2" cy="7" r="2.6" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.3"/>'
        . '<circle cx="16.1" cy="6.1" r="0.8" fill="currentColor" fill-opacity="0.64"/>'
        . '<circle cx="6.5" cy="6.4" r="1.8" fill="currentColor" fill-opacity="0.14" stroke="currentColor" stroke-width="1.1"/>'
        . '</svg>';
}

function ll_tools_wordset_games_render_speaking_icon(string $class = 'll-wordset-games-icon'): string {
    $class_attr = $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    return '<svg' . $class_attr . ' viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg" fill="none" aria-hidden="true" focusable="false">'
        . '<path d="M12 3.5c-1.93 0-3.5 1.57-3.5 3.5v4.15c0 1.93 1.57 3.5 3.5 3.5s3.5-1.57 3.5-3.5V7c0-1.93-1.57-3.5-3.5-3.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>'
        . '<path d="M8.4 11.3c0 1.96 1.64 3.55 3.6 3.55s3.6-1.59 3.6-3.55" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>'
        . '<path d="M12 15.1v3.4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>'
        . '<path d="M9.1 18.5h5.8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>'
        . '</svg>';
}

function ll_tools_wordset_games_render_speaking_stack_icon(string $class = 'll-wordset-games-icon'): string {
    $class_attr = $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    return '<svg' . $class_attr . ' viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg" fill="none" aria-hidden="true" focusable="false">'
        . '<rect x="4.1" y="4.4" width="6.4" height="6" rx="1.35" fill="currentColor" fill-opacity="0.14" stroke="currentColor" stroke-width="1.5"/>'
        . '<rect x="13.5" y="4.4" width="6.4" height="6" rx="1.35" fill="currentColor" fill-opacity="0.2" stroke="currentColor" stroke-width="1.5"/>'
        . '<rect x="4.1" y="13.6" width="6.4" height="6" rx="1.35" fill="currentColor" fill-opacity="0.2" stroke="currentColor" stroke-width="1.5"/>'
        . '<rect x="13.5" y="13.6" width="6.4" height="6" rx="1.35" fill="currentColor" fill-opacity="0.14" stroke="currentColor" stroke-width="1.5"/>'
        . '</svg>';
}

function ll_tools_wordset_games_render_lineup_icon(string $class = 'll-wordset-games-icon'): string {
    $class_attr = $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    return '<svg' . $class_attr . ' viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg" fill="none" aria-hidden="true" focusable="false">'
        . '<rect x="3.5" y="6.1" width="4.1" height="11.8" rx="1.2" fill="currentColor" fill-opacity="0.14" stroke="currentColor" stroke-width="1.4"/>'
        . '<rect x="9.95" y="6.1" width="4.1" height="11.8" rx="1.2" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.4"/>'
        . '<rect x="16.4" y="6.1" width="4.1" height="11.8" rx="1.2" fill="currentColor" fill-opacity="0.14" stroke="currentColor" stroke-width="1.4"/>'
        . '<path d="M5.55 4.2H18.6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>'
        . '<path d="M17.15 3L18.85 4.2L17.15 5.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';
}

function ll_tools_wordset_games_render_unscramble_icon(string $class = 'll-wordset-games-icon'): string {
    $class_attr = $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    return '<svg' . $class_attr . ' viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg" fill="none" aria-hidden="true" focusable="false">'
        . '<rect x="3.6" y="5.1" width="5.6" height="5.6" rx="1.4" fill="currentColor" fill-opacity="0.14" stroke="currentColor" stroke-width="1.4"/>'
        . '<rect x="10.4" y="12.7" width="5.6" height="5.6" rx="1.4" fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.4"/>'
        . '<rect x="17.1" y="5.1" width="3.3" height="3.3" rx="1.05" fill="currentColor" fill-opacity="0.14" stroke="currentColor" stroke-width="1.2"/>'
        . '<path d="M9.7 7.9H14.2" stroke="currentColor" stroke-width="1.35" stroke-linecap="round"/>'
        . '<path d="M13 6.7L14.45 7.9L13 9.1" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';
}

function ll_tools_wordset_games_render_game_icon(string $slug, string $class = 'll-wordset-games-icon'): string {
    $normalized_slug = sanitize_key($slug);
    if ($normalized_slug === 'bubble-pop') {
        return ll_tools_wordset_games_render_bubble_icon($class);
    }
    if ($normalized_slug === 'unscramble') {
        return ll_tools_wordset_games_render_unscramble_icon($class);
    }
    if ($normalized_slug === 'line-up') {
        return ll_tools_wordset_games_render_lineup_icon($class);
    }
    if ($normalized_slug === 'speaking-stack') {
        return ll_tools_wordset_games_render_speaking_stack_icon($class);
    }
    if ($normalized_slug === 'speaking-practice') {
        return ll_tools_wordset_games_render_speaking_icon($class);
    }

    return ll_tools_wordset_games_render_icon($class);
}

function ll_tools_wordset_games_base_catalog(): array {
    return [
        'space-shooter' => [
            'slug' => 'space-shooter',
            'title' => __('Space Shooter', 'll-tools-text-domain'),
            'description' => __('Hear the word. Blast the matching picture.', 'll-tools-text-domain'),
        ],
        'bubble-pop' => [
            'slug' => 'bubble-pop',
            'title' => __('Bubble Pop', 'll-tools-text-domain'),
            'description' => __('Hear the word. Pop the matching bubble.', 'll-tools-text-domain'),
        ],
    ];
}

function ll_tools_wordset_games_default_catalog(): array {
    $wordset_term = function_exists('ll_tools_get_wordset_page_term') ? ll_tools_get_wordset_page_term() : null;
    if ($wordset_term instanceof WP_Term && !is_wp_error($wordset_term)) {
        return ll_tools_wordset_games_build_catalog((int) $wordset_term->term_id, get_current_user_id(), false);
    }

    return ll_tools_wordset_games_base_catalog();
}

function ll_tools_wordset_games_current_user_can_manage_settings(int $wordset_id, int $user_id = 0): bool {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0 || $uid <= 0) {
        return false;
    }

    if (function_exists('ll_tools_user_can_manage_wordset_content')) {
        return ll_tools_user_can_manage_wordset_content($wordset_id, $uid);
    }

    return user_can($uid, 'manage_options');
}

function ll_tools_wordset_games_get_speaking_hidden_notice(int $wordset_id, int $user_id = 0, array $args = []): array {
    $default = [
        'show' => false,
        'reason_code' => '',
        'message' => '',
        'settings_url' => '',
        'settings_label' => '',
    ];

    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0 || !ll_tools_wordset_games_current_user_can_manage_settings($wordset_id, $uid)) {
        return $default;
    }

    if (!function_exists('ll_tools_get_wordset_speaking_game_config')) {
        return $default;
    }

    $settings_url = trim((string) ($args['settings_url'] ?? ''));
    $settings_label = __('Open speaking settings', 'll-tools-text-domain');
    $config = ll_tools_get_wordset_speaking_game_config([$wordset_id], true);
    if (!is_array($config) || !empty($config['enabled'])) {
        return $default;
    }

    $reason_code = '';
    $message = '';
    if (empty($config['enabled_flag'])) {
        $reason_code = 'speaking_disabled';
        $message = __('Speaking games are hidden because speaking practice is turned off for this word set.', 'll-tools-text-domain');
    } elseif (empty($config['compatible'])) {
        $reason_code = 'speaking_configuration_incompatible';
        $compatibility_message = trim((string) ($config['compatibility_message'] ?? ''));
        $message = $compatibility_message !== ''
            ? sprintf(
                /* translators: %s: speaking configuration compatibility problem */
                __('Speaking games are hidden because the current speaking configuration is incompatible: %s', 'll-tools-text-domain'),
                $compatibility_message
            )
            : __('Speaking games are hidden because the current speaking configuration is incompatible.', 'll-tools-text-domain');
    } else {
        $reason_code = 'speaking_configuration_incomplete';
        $message = __('Speaking games are hidden because the current speaking configuration is incomplete for this word set.', 'll-tools-text-domain');
    }

    return [
        'show' => ($message !== ''),
        'reason_code' => $reason_code,
        'message' => $message,
        'settings_url' => $settings_url,
        'settings_label' => $settings_label,
    ];
}

function ll_tools_wordset_games_categories_for_wordset(
    int $wordset_id,
    ?bool &$complete = null,
    ?string &$source_operation = null
): array {
    global $wpdb;

    $complete = true;
    $source_operation = '';
    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0) {
        return [];
    }

    $category_ids_complete = true;
    $category_ids_operation = '';
    $category_ids = ll_tools_wordset_games_category_ids_for_wordset(
        $wordset_id,
        $category_ids_complete,
        $category_ids_operation
    );
    if (!$category_ids_complete) {
        $complete = false;
        $source_operation = $category_ids_operation !== ''
            ? $category_ids_operation
            : 'category_id_query';
        return [];
    }
    if (empty($category_ids)) {
        return [];
    }

    $wpdb->last_error = '';
    $terms = get_terms([
        'taxonomy' => 'word-category',
        'hide_empty' => false,
        'include' => $category_ids,
    ]);
    $terms_query_failed = is_wp_error($terms) || (string) $wpdb->last_error !== '';
    $wpdb->last_error = '';
    if ($terms_query_failed || !is_array($terms)) {
        $complete = false;
        $source_operation = 'category_terms_query';
        return [];
    }

    $terms = array_values(array_filter($terms, static function ($term): bool {
        return ($term instanceof WP_Term)
            && $term->taxonomy === 'word-category'
            && (string) $term->slug !== 'uncategorized';
    }));
    if (empty($terms)) {
        return [];
    }

    if (function_exists('ll_tools_filter_category_terms_for_user')) {
        $visibility_complete = true;
        $terms = ll_tools_filter_category_terms_for_user($terms, 0, $visibility_complete);
        if (!$visibility_complete) {
            $complete = false;
            $source_operation = 'category_visibility';
            return [];
        }
    }
    if (empty($terms)) {
        return [];
    }

    $category_name_map = [];
    $category_ids = [];
    $terms_by_id = [];
    foreach ($terms as $term) {
        if (!($term instanceof WP_Term)) {
            continue;
        }

        $category_id = (int) $term->term_id;
        if ($category_id <= 0) {
            continue;
        }

        $category_ids[] = $category_id;
        $category_name_map[$category_id] = (string) $term->name;
        $terms_by_id[$category_id] = $term;
    }

    if (empty($category_ids)) {
        return [];
    }

    if (function_exists('ll_tools_wordset_sort_category_ids')) {
        $category_ids = ll_tools_wordset_sort_category_ids(
            $category_ids,
            $wordset_id,
            ['category_name_map' => $category_name_map]
        );
    }

    $level_info = function_exists('ll_tools_wordset_get_prereq_level_info')
        ? ll_tools_wordset_get_prereq_level_info($wordset_id, $category_ids)
        : ['has_cycle' => false, 'levels' => []];
    $levels = (is_array($level_info) && isset($level_info['levels']) && is_array($level_info['levels']))
        ? $level_info['levels']
        : [];
    $prereq_mode = function_exists('ll_tools_wordset_get_category_ordering_mode')
        ? (ll_tools_wordset_get_category_ordering_mode($wordset_id) === 'prerequisite')
        : false;

    $categories = [];
    foreach ($category_ids as $category_id) {
        if (!isset($terms_by_id[$category_id])) {
            continue;
        }

        $term = $terms_by_id[$category_id];
        $row = [
            'id' => (int) $term->term_id,
            'name' => (string) $term->name,
            'slug' => (string) $term->slug,
        ];
        if ($prereq_mode && empty($level_info['has_cycle'])) {
            $row['logical_order_level'] = (int) ($levels[$category_id] ?? 0);
        }
        $categories[] = $row;
    }

    return $categories;
}

function ll_tools_wordset_games_category_ids_for_wordset(
    int $wordset_id,
    ?bool &$complete = null,
    ?string &$source_operation = null
): array {
    global $wpdb;

    $complete = true;
    $source_operation = '';
    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0) {
        return [];
    }

    $sql = $wpdb->prepare(
        "
        SELECT DISTINCT category_tt.term_id
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} wordset_rel
            ON wordset_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} wordset_tt
            ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
            AND wordset_tt.taxonomy = %s
            AND wordset_tt.term_id = %d
        INNER JOIN {$wpdb->term_relationships} category_rel
            ON category_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} category_tt
            ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id
            AND category_tt.taxonomy = %s
        WHERE p.post_type = %s
            AND p.post_status = %s
        ",
        'wordset',
        $wordset_id,
        'word-category',
        'words',
        'publish'
    );

    $wpdb->last_error = '';
    $category_ids = $wpdb->get_col($sql);
    $query_failed = (string) $wpdb->last_error !== '';
    $wpdb->last_error = '';
    if ($query_failed) {
        $complete = false;
        $source_operation = 'category_id_query';
        return [];
    }

    return array_values(array_unique(array_filter(array_map('intval', (array) $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));
}

function ll_tools_wordset_games_visible_categories(
    int $wordset_id,
    int $user_id = 0,
    string $game_slug = '',
    ?bool &$complete = null,
    ?string &$source_operation = null
): array {
    $complete = true;
    $source_operation = '';
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $game_slug = sanitize_key($game_slug);
    if ($wordset_id <= 0) {
        return [];
    }

    $categories_payload = ll_tools_wordset_games_categories_for_wordset(
        $wordset_id,
        $complete,
        $source_operation
    );
    if (!$complete) {
        return [];
    }
    if (empty($categories_payload)) {
        return [];
    }

    // Restrict the candidate list before game-specific checks and launch caps.
    $category_scope = apply_filters('ll_tools_wordset_games_candidate_category_ids', null, $wordset_id);
    if (is_array($category_scope)) {
        $scope = array_fill_keys(array_map('intval', $category_scope), true);
        $categories_payload = array_values(array_filter($categories_payload, static fn($row): bool =>
            is_array($row) && isset($scope[(int) ($row['id'] ?? 0)])));
    }

    if ($game_slug !== '' && function_exists('ll_tools_is_category_enabled_for_game')) {
        $enabled_categories = [];
        foreach ($categories_payload as $row) {
            $category_id = is_array($row) ? (int) ($row['id'] ?? 0) : 0;
            if ($category_id <= 0) {
                continue;
            }

            $enabled_games_complete = true;
            if (ll_tools_is_category_enabled_for_game($category_id, $game_slug, $enabled_games_complete)) {
                $enabled_categories[] = $row;
            }
            if (!$enabled_games_complete) {
                $complete = false;
                $source_operation = 'category_enabled_games';
                return [];
            }
        }
        $categories_payload = array_values($enabled_categories);
    }
    if (
        $game_slug === 'unscramble'
        && function_exists('ll_tools_wordset_hide_lesson_text_for_non_text_quiz')
        && ll_tools_wordset_hide_lesson_text_for_non_text_quiz($wordset_id)
    ) {
        return [];
    }
    if (empty($categories_payload)) {
        return [];
    }

    if (function_exists('ll_tools_user_progress_category_ids_in_scope')) {
        $goals = function_exists('ll_tools_get_user_study_goals') && $uid > 0
            ? ll_tools_get_user_study_goals($uid)
            : [];
        $visible_ids = ll_tools_user_progress_category_ids_in_scope($categories_payload, [], $goals, false);
        if (!empty($visible_ids)) {
            $visible_lookup = array_fill_keys(array_map('intval', (array) $visible_ids), true);
            return array_values(array_filter($categories_payload, static function ($row) use ($visible_lookup): bool {
                return is_array($row) && !empty($visible_lookup[(int) ($row['id'] ?? 0)]);
            }));
        }
    }

    return $categories_payload;
}

function ll_tools_wordset_games_has_enabled_categories(int $wordset_id, int $user_id = 0): bool {
    static $request_cache = [];

    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0) {
        return false;
    }

    $cache_key = $wordset_id . ':' . $uid;
    if (array_key_exists($cache_key, $request_cache)) {
        return (bool) $request_cache[$cache_key];
    }

    if (!function_exists('ll_tools_get_category_game_slugs') || !function_exists('ll_tools_is_category_enabled_for_game')) {
        $request_cache[$cache_key] = false;
        return false;
    }

    $categories_payload = ll_tools_wordset_games_categories_for_wordset($wordset_id);
    $game_slugs = array_values(array_filter(array_map('sanitize_key', ll_tools_get_category_game_slugs())));

    foreach ($categories_payload as $row) {
        $category_id = is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        if ($category_id <= 0) {
            continue;
        }

        foreach ($game_slugs as $game_slug) {
            if ($game_slug !== '' && ll_tools_is_category_enabled_for_game($category_id, $game_slug)) {
                $request_cache[$cache_key] = true;
                return true;
            }
        }
    }

    $request_cache[$cache_key] = false;
    return false;
}

function ll_tools_wordset_games_visible_category_ids(
    int $wordset_id,
    int $user_id = 0,
    string $game_slug = '',
    ?bool &$complete = null,
    ?string &$source_operation = null
): array {
    return array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, ll_tools_wordset_games_visible_categories(
        $wordset_id,
        $user_id,
        $game_slug,
        $complete,
        $source_operation
    )), static function (int $id): bool {
        return $id > 0;
    }));
}

function ll_tools_wordset_games_word_has_recording_type(array $word, string $recording_type): bool {
    $target = ll_tools_normalize_practice_recording_type_slug($recording_type);
    if ($target === '') {
        return false;
    }

    $practice_types = ll_tools_decode_practice_recording_types($word['practice_recording_types'] ?? []);
    if (in_array($target, $practice_types, true)) {
        return true;
    }

    $audio_files = isset($word['audio_files']) && is_array($word['audio_files']) ? $word['audio_files'] : [];
    foreach ($audio_files as $audio_file) {
        if (!is_array($audio_file)) {
            continue;
        }
        $entry_type = ll_tools_normalize_practice_recording_type_slug($audio_file['recording_type'] ?? '');
        $url = trim((string) ($audio_file['url'] ?? ''));
        if ($entry_type === $target && $url !== '') {
            return true;
        }
    }

    return false;
}

/**
 * Wordset games render card art into a canvas, so animated WebPs degrade to a still frame.
 */
function ll_tools_wordset_games_word_has_supported_image(array $word): bool {
    $image_url = trim((string) ($word['image'] ?? ''));
    if ($image_url === '') {
        return false;
    }

    $is_animated_webp = !empty($word['image_is_animated_webp']);
    $allow_animated_webp = (bool) apply_filters('ll_tools_wordset_games_allow_animated_webp_images', false, $word);

    return !$is_animated_webp || $allow_animated_webp;
}

function ll_tools_wordset_games_supported_image_word_lookup(array $word_ids, array $has_image_by_word): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $lookup = [];
    foreach ($word_ids as $word_id) {
        if (!empty($has_image_by_word[$word_id])) {
            $lookup[$word_id] = true;
        }
    }
    if (empty($lookup) || !function_exists('ll_tools_get_effective_word_image_attachment_id_for_word') || !function_exists('ll_tools_is_attachment_animated_webp')) {
        return $lookup;
    }

    foreach (array_keys($lookup) as $word_id) {
        $attachment_id = (int) ll_tools_get_effective_word_image_attachment_id_for_word((int) $word_id, true);
        if ($attachment_id <= 0 || !ll_tools_is_attachment_animated_webp($attachment_id)) {
            continue;
        }

        $allow_animated_webp = (bool) apply_filters('ll_tools_wordset_games_allow_animated_webp_images', false, [
            'id' => (int) $word_id,
            'image_is_animated_webp' => true,
        ]);
        if (!$allow_animated_webp) {
            unset($lookup[$word_id]);
        }
    }

    return $lookup;
}

function ll_tools_wordset_games_prompt_recording_types(): array {
    $types = function_exists('ll_tools_get_main_recording_types')
        ? ll_tools_get_main_recording_types()
        : ['isolation', 'question', 'introduction'];

    return function_exists('ll_tools_sort_practice_recording_types')
        ? ll_tools_sort_practice_recording_types($types)
        : array_values(array_unique(array_filter(array_map('sanitize_key', (array) $types))));
}

function ll_tools_wordset_games_get_word_prompt_recording_types(array $word): array {
    $allowed = array_flip(ll_tools_wordset_games_prompt_recording_types());
    if (empty($allowed)) {
        return [];
    }

    $available = [];
    $practice_types = ll_tools_decode_practice_recording_types($word['practice_recording_types'] ?? []);
    foreach ($practice_types as $type) {
        if (isset($allowed[$type]) && ll_tools_wordset_games_word_has_recording_type($word, $type)) {
            $available[$type] = $type;
        }
    }

    $audio_files = isset($word['audio_files']) && is_array($word['audio_files']) ? $word['audio_files'] : [];
    foreach ($audio_files as $audio_file) {
        if (!is_array($audio_file)) {
            continue;
        }
        $url = trim((string) ($audio_file['url'] ?? ''));
        $type = ll_tools_normalize_practice_recording_type_slug($audio_file['recording_type'] ?? '');
        if ($url === '' || $type === '' || !isset($allowed[$type])) {
            continue;
        }
        $available[$type] = $type;
    }

    $out = array_values($available);
    return function_exists('ll_tools_sort_practice_recording_types')
        ? ll_tools_sort_practice_recording_types($out)
        : $out;
}

function ll_tools_wordset_games_collect_visible_words(int $wordset_id, int $user_id = 0, string $game_slug = ''): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_categories = ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $wordset_ids = [$wordset_id];
    $words_by_id = [];

    foreach ($visible_categories as $category_row) {
        $category_id = is_array($category_row) ? (int) ($category_row['id'] ?? 0) : 0;
        if ($category_id <= 0) {
            continue;
        }
        $term = get_term($category_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : ['prompt_type' => 'audio', 'option_type' => 'image'];
        $merged_config = array_merge((array) $config, [
            'prompt_type' => 'audio',
            'option_type' => 'image',
        ]);

        $words = ll_get_words_by_category($term, 'image', $wordset_ids, $merged_config);
        foreach ((array) $words as $word) {
            if (!is_array($word)) {
                continue;
            }

            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id <= 0) {
                continue;
            }

            if (!isset($words_by_id[$word_id])) {
                $word['category_id'] = $category_id;
                $word['category_name'] = (string) $term->name;
                $word['category_ids'] = [$category_id];
                $word['category_names'] = [(string) $term->name];
                $words_by_id[$word_id] = $word;
                continue;
            }

            $existing_category_ids = isset($words_by_id[$word_id]['category_ids']) && is_array($words_by_id[$word_id]['category_ids'])
                ? $words_by_id[$word_id]['category_ids']
                : [];
            $existing_category_names = isset($words_by_id[$word_id]['category_names']) && is_array($words_by_id[$word_id]['category_names'])
                ? $words_by_id[$word_id]['category_names']
                : [];

            if (!in_array($category_id, $existing_category_ids, true)) {
                $existing_category_ids[] = $category_id;
            }
            if (!in_array((string) $term->name, $existing_category_names, true)) {
                $existing_category_names[] = (string) $term->name;
            }

            $words_by_id[$word_id]['category_ids'] = array_values(array_unique(array_filter(array_map('intval', $existing_category_ids), static function (int $id): bool {
                return $id > 0;
            })));
            $words_by_id[$word_id]['category_names'] = array_values(array_unique(array_filter(array_map('strval', $existing_category_names), static function (string $name): bool {
                return $name !== '';
            })));
        }
    }

    return [
        'categories' => $visible_categories,
        'category_ids' => $visible_category_ids,
        'words' => array_values($words_by_id),
    ];
}

function ll_tools_wordset_games_collect_visible_speaking_words(int $wordset_id, int $user_id = 0, string $game_slug = ''): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_categories = ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $wordset_ids = [$wordset_id];
    $words_by_id = [];
    foreach ($visible_categories as $category_row) {
        $category_id = is_array($category_row) ? (int) ($category_row['id'] ?? 0) : 0;
        if ($category_id <= 0) {
            continue;
        }
        $term = get_term($category_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : ['prompt_type' => 'text_title', 'option_type' => 'text_title'];
        $merged_config = array_merge((array) $config, [
            'prompt_type' => 'text_title',
            'option_type' => 'text_title',
        ]);

        $words = ll_get_words_by_category($term, 'text_title', $wordset_ids, $merged_config);
        foreach ((array) $words as $word) {
            if (!is_array($word)) {
                continue;
            }

            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id <= 0) {
                continue;
            }

            if (!isset($words_by_id[$word_id])) {
                $word['category_id'] = $category_id;
                $word['category_name'] = (string) $term->name;
                $word['category_ids'] = [$category_id];
                $word['category_names'] = [(string) $term->name];
                $words_by_id[$word_id] = $word;
                continue;
            }

            $existing_category_ids = isset($words_by_id[$word_id]['category_ids']) && is_array($words_by_id[$word_id]['category_ids'])
                ? $words_by_id[$word_id]['category_ids']
                : [];
            $existing_category_names = isset($words_by_id[$word_id]['category_names']) && is_array($words_by_id[$word_id]['category_names'])
                ? $words_by_id[$word_id]['category_names']
                : [];

            if (!in_array($category_id, $existing_category_ids, true)) {
                $existing_category_ids[] = $category_id;
            }
            if (!in_array((string) $term->name, $existing_category_names, true)) {
                $existing_category_names[] = (string) $term->name;
            }

            $words_by_id[$word_id]['category_ids'] = array_values(array_unique(array_filter(array_map('intval', $existing_category_ids), static function (int $id): bool {
                return $id > 0;
            })));
            $words_by_id[$word_id]['category_names'] = array_values(array_unique(array_filter(array_map('strval', $existing_category_names), static function (string $name): bool {
                return $name !== '';
            })));
        }
    }

    return [
        'categories' => $visible_categories,
        'category_ids' => $visible_category_ids,
        'words' => array_values($words_by_id),
    ];
}

function ll_tools_wordset_games_parse_lineup_word_order_meta($raw_value, int $unique_limit = 0, ?bool &$truncated = null): array {
    $unique_limit = max(0, $unique_limit);
    $truncated = false;
    $inspection_limit = $unique_limit > 0
        ? min(4000, $unique_limit > 1000 ? 4000 : max(1, $unique_limit * 4))
        : 0;

    // Learner requests pass a hard limit. Parse string fallbacks incrementally
    // so a legacy oversized value does not first expand into an unbounded array.
    // Bound bytes and inspected tokens separately because invalid or duplicate
    // prefixes never advance the unique-ID limit.
    if (is_string($raw_value) && $unique_limit > 0) {
        $seen = [];
        $ordered_ids = [];
        $token = '';
        $token_overflow = false;
        $inspected_tokens = 0;
        $raw_length = strlen($raw_value);
        $byte_limit = max(4096, min(128 * 1024, $inspection_limit * 64));
        $scan_length = min($raw_length, $byte_limit);
        for ($offset = 0; $offset < $scan_length; $offset++) {
            $character = $raw_value[$offset];
            $is_delimiter = $character === ','
                || $character === '['
                || $character === ']'
                || $character === '{'
                || $character === '}'
                || $character === ':'
                || $character === '"'
                || $character === "'"
                || ctype_space($character);
            if (!$is_delimiter) {
                if (strlen($token) < 32) {
                    $token .= $character;
                } else {
                    $token_overflow = true;
                }
                continue;
            }

            if ($token !== '') {
                $inspected_tokens++;
                if (!$token_overflow) {
                    $word_id = (int) $token;
                    if ($word_id > 0 && !isset($seen[$word_id])) {
                        $seen[$word_id] = true;
                        $ordered_ids[] = $word_id;
                    }
                }
            }
            $token = '';
            $token_overflow = false;

            if (count($ordered_ids) >= $unique_limit || $inspected_tokens >= $inspection_limit) {
                // Conservatively treat any remaining bytes as an unscanned
                // suffix rather than walking an arbitrarily large string.
                $truncated = $offset < ($raw_length - 1);
                return $ordered_ids;
            }
        }

        if ($scan_length < $raw_length) {
            $truncated = true;
            return $ordered_ids;
        }

        if ($token !== '') {
            $inspected_tokens++;
            if (!$token_overflow) {
                $word_id = (int) $token;
                if ($word_id > 0 && !isset($seen[$word_id])) {
                    $ordered_ids[] = $word_id;
                }
            }
        }

        return $ordered_ids;
    }

    if (is_string($raw_value)) {
        $trimmed = trim($raw_value);
        if ($trimmed === '') {
            return [];
        }

        if ($trimmed[0] === '[' || $trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $raw_value = $decoded;
            } else {
                $raw_value = preg_split('/[\s,]+/', $trimmed);
            }
        } else {
            $raw_value = preg_split('/[\s,]+/', $trimmed);
        }
    }

    if (!is_array($raw_value)) {
        return [];
    }

    $seen = [];
    $ordered_ids = [];
    $raw_count = count($raw_value);
    $processed_count = 0;
    foreach ($raw_value as $raw_word_id) {
        if ($inspection_limit > 0 && $processed_count >= $inspection_limit) {
            $truncated = true;
            break;
        }
        $processed_count++;
        $word_id = (int) $raw_word_id;
        if ($word_id <= 0 || isset($seen[$word_id])) {
            continue;
        }
        $seen[$word_id] = true;
        $ordered_ids[] = $word_id;
        if ($unique_limit > 0 && count($ordered_ids) >= $unique_limit) {
            $truncated = $processed_count < $raw_count;
            break;
        }
    }

    return $ordered_ids;
}

/**
 * Resolve only the bounded Line Up prefix needed by a learner request.
 *
 * The taxonomy manager deliberately expands the complete category so an
 * administrator can edit every row. Learner catalog and launch requests must
 * not reuse that unbounded representation merely to decide availability or
 * build a capped sequence.
 */
function ll_tools_wordset_games_get_category_lineup_runtime_config(int $category_id, int $word_limit = 0): array {
    global $wpdb;

    $empty = [
        'direction' => 'auto',
        'word_ids' => [],
        'configured_word_count' => 0,
        'configured_word_count_lower_bound' => 0,
        'configured_word_count_is_exact' => true,
        'sequence_truncated' => false,
        'saved_order_scan_truncated' => false,
        'source_complete' => true,
        'retryable' => false,
        'reason_code' => '',
    ];
    $category_id = max(0, $category_id);
    if ($category_id <= 0) {
        return $empty;
    }

    $minimum_length = ll_tools_wordset_games_lineup_min_sequence_length();
    $word_limit = $word_limit > 0 ? $word_limit : ll_tools_wordset_games_lineup_launch_word_cap();
    $word_limit = max($minimum_length, min(60, $word_limit));
    $wpdb->last_error = '';
    $term = get_term($category_id, 'word-category');
    $term_source_complete = (string) $wpdb->last_error === '';
    $wpdb->last_error = '';
    if (!$term_source_complete) {
        return array_merge($empty, [
            'configured_word_count_is_exact' => false,
            'source_complete' => false,
            'retryable' => true,
            'reason_code' => 'source_incomplete',
            'source_operation' => 'category_term_read',
        ]);
    }
    if (!($term instanceof WP_Term) || is_wp_error($term)) {
        return $empty;
    }

    $order_key = defined('LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY')
        ? LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY
        : 'll_category_lineup_word_order';
    $direction_key = defined('LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY')
        ? LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY
        : 'll_category_lineup_direction';
    $order_source_complete = true;
    $direction_source_complete = true;
    if (function_exists('ll_tools_get_category_meta_with_source_fallback')) {
        $raw_order = ll_tools_get_category_meta_with_source_fallback(
            $term,
            $order_key,
            false,
            $order_source_complete
        );
        $raw_direction = ll_tools_get_category_meta_with_source_fallback(
            $term,
            $direction_key,
            false,
            $direction_source_complete
        );
    } else {
        $wpdb->last_error = '';
        $raw_order = get_term_meta($category_id, $order_key, true);
        $order_source_complete = (string) $wpdb->last_error === '';

        $wpdb->last_error = '';
        $raw_direction = get_term_meta($category_id, $direction_key, true);
        $direction_source_complete = (string) $wpdb->last_error === '';
    }
    $wpdb->last_error = '';

    if (!$order_source_complete || !$direction_source_complete) {
        return array_merge($empty, [
            'configured_word_count_is_exact' => false,
            'source_complete' => false,
            'retryable' => true,
            'reason_code' => 'source_incomplete',
            'source_operation' => !$order_source_complete
                ? 'saved_order_meta_read'
                : 'direction_meta_read',
        ]);
    }

    $scan_cap = (int) apply_filters(
        'll_tools_wordset_games_lineup_saved_scan_cap',
        max(240, $word_limit * 4),
        $category_id,
        $word_limit
    );
    $scan_cap = max($word_limit, min(1000, $scan_cap));
    $saved_order_scan_truncated = false;
    $saved_ids = ll_tools_wordset_games_parse_lineup_word_order_meta(
        $raw_order,
        $scan_cap,
        $saved_order_scan_truncated
    );

    // Only hash the bounded representation that can affect this request.
    $signature = md5((string) wp_json_encode([
        'limit' => $word_limit,
        'count' => (int) $term->count,
        'saved_ids' => $saved_ids,
        'saved_order_scan_truncated' => $saved_order_scan_truncated,
        'direction' => $raw_direction,
    ]));
    static $cache = [];
    if (isset($cache[$category_id][$signature])) {
        return $cache[$category_id][$signature];
    }

    $scan_batch_size = max($word_limit, 60);
    $ordered_ids = [];
    $ordered_lookup = [];
    $has_more = false;

    foreach (array_chunk($saved_ids, $scan_batch_size) as $saved_chunk) {
        $wpdb->last_error = '';
        $valid_ids = get_posts([
            'post_type' => 'words',
            'post_status' => 'publish',
            'posts_per_page' => count($saved_chunk),
            'fields' => 'ids',
            'orderby' => 'post__in',
            'post__in' => $saved_chunk,
            'no_found_rows' => true,
            'cache_results' => false,
            'tax_query' => [
                [
                    'taxonomy' => 'word-category',
                    'field' => 'term_id',
                    'terms' => [$category_id],
                    'include_children' => false,
                ],
            ],
        ]);
        $query_failed = is_wp_error($valid_ids) || (string) $wpdb->last_error !== '';
        $wpdb->last_error = '';
        if ($query_failed) {
            return array_merge($empty, [
                'configured_word_count_is_exact' => false,
                'saved_order_scan_truncated' => $saved_order_scan_truncated,
                'source_complete' => false,
                'retryable' => true,
                'reason_code' => 'source_incomplete',
                'source_operation' => 'saved_order_validation',
            ]);
        }
        $valid_lookup = array_fill_keys(array_map('intval', (array) $valid_ids), true);

        foreach ($saved_chunk as $saved_id) {
            $saved_id = (int) $saved_id;
            if ($saved_id <= 0 || empty($valid_lookup[$saved_id]) || isset($ordered_lookup[$saved_id])) {
                continue;
            }
            if (count($ordered_ids) >= $word_limit) {
                $has_more = true;
                break;
            }
            $ordered_lookup[$saved_id] = true;
            $ordered_ids[] = $saved_id;
        }
        if (count($ordered_ids) >= $word_limit) {
            break;
        }
    }

    if (count($ordered_ids) < $word_limit || !$has_more) {
        $remaining = max(0, $word_limit - count($ordered_ids));
        $wpdb->last_error = '';
        $default_query = new WP_Query([
            'post_type' => 'words',
            'post_status' => 'publish',
            'posts_per_page' => max(1, $remaining + 1),
            'fields' => 'ids',
            'orderby' => 'title',
            'order' => 'ASC',
            'post__not_in' => $ordered_ids,
            'no_found_rows' => true,
            'cache_results' => false,
            'tax_query' => [
                [
                    'taxonomy' => 'word-category',
                    'field' => 'term_id',
                    'terms' => [$category_id],
                    'include_children' => false,
                ],
            ],
        ]);
        $query_failed = (string) $wpdb->last_error !== '';
        $wpdb->last_error = '';
        if ($query_failed) {
            return array_merge($empty, [
                'configured_word_count_is_exact' => false,
                'saved_order_scan_truncated' => $saved_order_scan_truncated,
                'source_complete' => false,
                'retryable' => true,
                'reason_code' => 'source_incomplete',
                'source_operation' => 'default_order_query',
            ]);
        }
        foreach (array_map('intval', (array) $default_query->posts) as $default_id) {
            if ($default_id <= 0 || isset($ordered_lookup[$default_id])) {
                continue;
            }
            if (count($ordered_ids) >= $word_limit) {
                $has_more = true;
                break;
            }
            $ordered_lookup[$default_id] = true;
            $ordered_ids[] = $default_id;
        }
    }

    $direction = sanitize_key((string) $raw_direction);
    if (!in_array($direction, ['auto', 'ltr', 'rtl'], true)) {
        $direction = 'auto';
    }
    $configured_word_count = count($ordered_ids) + ($has_more ? 1 : 0);
    $config = [
        'direction' => $direction,
        'word_ids' => array_values($ordered_ids),
        // Retain the historical field while stating whether its bounded value
        // is exact. When truncated it is explicitly a lower bound.
        'configured_word_count' => $configured_word_count,
        'configured_word_count_lower_bound' => $configured_word_count,
        'configured_word_count_is_exact' => !$has_more,
        'sequence_truncated' => $has_more,
        'saved_order_scan_truncated' => $saved_order_scan_truncated,
        'source_complete' => true,
        'retryable' => false,
        'reason_code' => '',
    ];
    $cache[$category_id][$signature] = $config;

    return $config;
}

function ll_tools_wordset_games_get_category_lineup_word_order(int $category_id): array {
    $category_id = max(0, $category_id);
    if ($category_id <= 0) {
        return [];
    }

    if (function_exists('ll_tools_get_category_lineup_config')) {
        $config = ll_tools_get_category_lineup_config($category_id);
        $ordered_ids = is_array($config) ? ($config['word_ids'] ?? []) : [];
        return array_values(array_filter(array_map('intval', (array) $ordered_ids), static function (int $word_id): bool {
            return $word_id > 0;
        }));
    }

    if (function_exists('ll_tools_get_category_lineup_word_order')) {
        $ordered_ids = ll_tools_get_category_lineup_word_order($category_id);
        return array_values(array_filter(array_map('intval', (array) $ordered_ids), static function (int $word_id): bool {
            return $word_id > 0;
        }));
    }

    return ll_tools_wordset_games_parse_lineup_word_order_meta(
        get_term_meta(
            $category_id,
            defined('LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY')
                ? LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY
                : 'll_category_lineup_word_order',
            true
        )
    );
}

function ll_tools_wordset_games_get_category_lineup_direction(int $category_id): string {
    $category_id = max(0, $category_id);
    if ($category_id <= 0) {
        return 'auto';
    }

    $direction_key = defined('LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY')
        ? LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY
        : 'll_category_lineup_direction';
    $term = get_term($category_id, 'word-category');
    $direction = ($term instanceof WP_Term && function_exists('ll_tools_get_category_meta_with_source_fallback'))
        ? (string) ll_tools_get_category_meta_with_source_fallback($term, $direction_key)
        : (string) get_term_meta($category_id, $direction_key, true);

    $direction = sanitize_key($direction);
    return in_array($direction, ['auto', 'ltr', 'rtl'], true) ? $direction : 'auto';
}

function ll_tools_wordset_games_lineup_default_direction_for_wordset(int $wordset_id): string {
    $language = function_exists('ll_tools_get_wordset_target_language')
        ? (string) ll_tools_get_wordset_target_language([$wordset_id])
        : '';
    if (function_exists('ll_tools_wordset_games_normalize_text_language_code')) {
        $language = ll_tools_wordset_games_normalize_text_language_code($language);
    } else {
        $language = strtolower((string) preg_replace('/[^a-z_-]/', '', $language));
    }
    if (!is_string($language) || $language === '') {
        return 'ltr';
    }

    $language = str_replace('_', '-', $language);
    $base_code = preg_replace('/-.*/', '', $language);
    $rtl_codes = (array) apply_filters('ll_tools_wordset_games_lineup_rtl_language_codes', [
        'ar',
        'arc',
        'dv',
        'fa',
        'ha',
        'he',
        'khw',
        'ks',
        'ku',
        'ps',
        'sd',
        'ug',
        'ur',
        'yi',
    ]);
    $rtl_codes = array_values(array_filter(array_map(static function ($code): string {
        return strtolower(trim((string) $code));
    }, $rtl_codes), static function (string $code): bool {
        return $code !== '';
    }));

    return in_array($base_code, $rtl_codes, true) ? 'rtl' : 'ltr';
}

function ll_tools_wordset_games_resolve_lineup_direction(string $stored_direction, int $wordset_id): string {
    $stored_direction = sanitize_key($stored_direction);
    if ($stored_direction === 'ltr' || $stored_direction === 'rtl') {
        return $stored_direction;
    }

    return ll_tools_wordset_games_lineup_default_direction_for_wordset($wordset_id);
}

function ll_tools_wordset_games_split_graphemes(string $text): array {
    $text = (string) $text;
    if ($text === '') {
        return [];
    }

    if (preg_match_all('/\X/u', $text, $matches) && !empty($matches[0])) {
        return array_values($matches[0]);
    }

    $units = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    if (is_array($units) && !empty($units)) {
        return array_values($units);
    }

    return str_split($text);
}

function ll_tools_wordset_games_unscramble_unit_is_movable(string $unit): bool {
    return $unit !== '' && preg_match('/[\p{L}\p{N}]/u', $unit) === 1;
}

function ll_tools_wordset_games_build_unscramble_units(string $text): array {
    $units = [];
    foreach (ll_tools_wordset_games_split_graphemes($text) as $index => $unit) {
        $units[] = [
            'id' => (int) $index + 1,
            'text' => (string) $unit,
            'movable' => ll_tools_wordset_games_unscramble_unit_is_movable((string) $unit),
            'target_position' => (int) $index,
        ];
    }

    return $units;
}

function ll_tools_wordset_games_count_unscramble_movable_units(array $units): int {
    return count(array_filter($units, static function ($unit): bool {
        return is_array($unit) && !empty($unit['movable']);
    }));
}

function ll_tools_wordset_games_unscramble_normalize_compare_text(string $text): string {
    $text = trim((string) preg_replace('/[\p{P}\p{S}]+/u', '', $text));
    $text = trim((string) preg_replace('/\s+/u', '', $text));
    if ($text === '') {
        return '';
    }

    if (function_exists('mb_strtolower')) {
        return mb_strtolower($text, 'UTF-8');
    }

    return strtolower($text);
}

function ll_tools_wordset_games_prepare_unscramble_answer_text(string $text): string {
    $text = trim((string) preg_replace('/[\p{P}\p{S}]+/u', '', $text));
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    return trim($text);
}

function ll_tools_wordset_games_resolve_unscramble_display_texts(array $word): array {
    $word_id = (int) ($word['id'] ?? 0);
    $wordset_ids = isset($word['wordset_ids']) && is_array($word['wordset_ids'])
        ? array_values(array_filter(array_map('intval', $word['wordset_ids']), static function (int $id): bool {
            return $id > 0;
        }))
        : [];
    if (empty($wordset_ids) && $word_id > 0 && function_exists('ll_tools_get_post_wordset_ids')) {
        $wordset_ids = array_values(array_filter(array_map('intval', (array) ll_tools_get_post_wordset_ids($word_id)), static function (int $id): bool {
            return $id > 0;
        }));
    }

    $display_texts = ($word_id > 0 && function_exists('ll_tools_get_word_text_parts'))
        ? ll_tools_get_word_text_parts($word_id, null, true, $wordset_ids)
        : [];
    $answer_text = trim((string) ($display_texts['word_text'] ?? ''));
    $translation_text = trim((string) ($display_texts['translation_text'] ?? ''));

    $answer_text = ll_tools_wordset_games_prepare_unscramble_answer_text($answer_text);
    $translation_text = trim($translation_text);

    if ($answer_text !== '' && function_exists('ll_tools_protect_maqqef_for_display')) {
        $answer_text = ll_tools_protect_maqqef_for_display($answer_text);
    }
    if ($translation_text !== '' && function_exists('ll_tools_protect_maqqef_for_display')) {
        $translation_text = ll_tools_protect_maqqef_for_display($translation_text);
    }

    return [
        'answer_text' => trim($answer_text),
        'translation_text' => trim($translation_text),
    ];
}

function ll_tools_wordset_games_resolve_unscramble_answer_text(array $word): string {
    $texts = ll_tools_wordset_games_resolve_unscramble_display_texts($word);
    return trim((string) ($texts['answer_text'] ?? ''));
}

function ll_tools_wordset_games_resolve_unscramble_prompt(array $word, string $answer_text = ''): array {
    $image = trim((string) ($word['image'] ?? ''));
    if ($image !== '') {
        return [
            'type' => 'image',
            'text' => '',
            'image' => $image,
        ];
    }

    $answer = $answer_text !== ''
        ? $answer_text
        : ll_tools_wordset_games_resolve_unscramble_answer_text($word);
    $normalized_answer = ll_tools_wordset_games_unscramble_normalize_compare_text($answer);
    $display_texts = ll_tools_wordset_games_resolve_unscramble_display_texts($word);
    $candidates = [
        trim((string) ($display_texts['translation_text'] ?? '')),
        trim((string) ($word['translation'] ?? '')),
        trim((string) ($word['prompt_label'] ?? '')),
        trim((string) ($word['recording_translation'] ?? '')),
    ];

    foreach ($candidates as $candidate) {
        if ($candidate === '') {
            continue;
        }

        if (ll_tools_wordset_games_unscramble_normalize_compare_text($candidate) === $normalized_answer) {
            continue;
        }

        return [
            'type' => 'text',
            'text' => $candidate,
            'image' => '',
        ];
    }

    return [
        'type' => '',
        'text' => '',
        'image' => '',
    ];
}

function ll_tools_wordset_games_build_unscramble_word_entry(array $word, int $wordset_id): ?array {
    $word_id = (int) ($word['id'] ?? 0);
    $answer_text = ll_tools_wordset_games_resolve_unscramble_answer_text($word);
    if ($answer_text === '') {
        return null;
    }

    $units = ll_tools_wordset_games_build_unscramble_units($answer_text);
    $unit_count = count($units);
    $movable_unit_count = ll_tools_wordset_games_count_unscramble_movable_units($units);
    $minimum_tile_count = ll_tools_wordset_games_unscramble_min_tile_count();
    $maximum_tile_count = ll_tools_wordset_games_unscramble_max_tile_count();
    $maximum_unit_count = ll_tools_wordset_games_unscramble_max_unit_count();
    if (
        $movable_unit_count < $minimum_tile_count
        || $movable_unit_count > $maximum_tile_count
        || $unit_count > $maximum_unit_count
    ) {
        return null;
    }

    $prompt = ll_tools_wordset_games_resolve_unscramble_prompt($word, $answer_text);
    if (($prompt['type'] ?? '') === '') {
        return null;
    }

    $word['unscramble_answer_text'] = $answer_text;
    $word['unscramble_units'] = $units;
    $word['unscramble_unit_count'] = $unit_count;
    $word['unscramble_movable_unit_count'] = $movable_unit_count;
    $word['unscramble_prompt_type'] = (string) ($prompt['type'] ?? '');
    $word['unscramble_prompt_text'] = (string) ($prompt['text'] ?? '');
    $word['unscramble_prompt_image'] = (string) ($prompt['image'] ?? '');
    $word['unscramble_direction'] = ll_tools_wordset_games_lineup_default_direction_for_wordset($wordset_id);
    $word['speaking_best_correct_audio_url'] = trim((string) ($word['speaking_best_correct_audio_url'] ?? ''));
    if ($word['speaking_best_correct_audio_url'] === '' && $word_id > 0) {
        $word['speaking_best_correct_audio_url'] = trim((string) ll_tools_wordset_games_get_best_correct_audio_url($word_id, $word));
    }

    return $word;
}

function ll_tools_wordset_games_unscramble_candidate_word_cap(int $launch_word_cap): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    $default = max($minimum, $launch_word_cap * 3);
    return max(
        $minimum,
        min(500, (int) apply_filters('ll_tools_wordset_games_unscramble_candidate_word_cap', $default, $launch_word_cap))
    );
}

function ll_tools_wordset_games_count_wordset_category_words(int $wordset_id, array $category_ids): int {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));
    if ($wordset_id <= 0 || empty($category_ids)) {
        return 0;
    }

    $category_placeholders = implode(',', array_fill(0, count($category_ids), '%d'));
    $sql = $wpdb->prepare(
        "SELECT COUNT(DISTINCT words.ID)
         FROM {$wpdb->posts} words
         INNER JOIN {$wpdb->term_relationships} wordset_relationship
            ON wordset_relationship.object_id = words.ID
         INNER JOIN {$wpdb->term_taxonomy} wordset_taxonomy
            ON wordset_taxonomy.term_taxonomy_id = wordset_relationship.term_taxonomy_id
           AND wordset_taxonomy.taxonomy = 'wordset'
           AND wordset_taxonomy.term_id = %d
         INNER JOIN {$wpdb->term_relationships} category_relationship
            ON category_relationship.object_id = words.ID
         INNER JOIN {$wpdb->term_taxonomy} category_taxonomy
            ON category_taxonomy.term_taxonomy_id = category_relationship.term_taxonomy_id
           AND category_taxonomy.taxonomy = 'word-category'
           AND category_taxonomy.term_id IN ({$category_placeholders})
         WHERE words.post_type = 'words'
           AND words.post_status = 'publish'",
        array_merge([$wordset_id], $category_ids)
    );

    return max(0, (int) $wpdb->get_var($sql));
}

function ll_tools_wordset_games_collect_unscramble_candidate_rows(
    array $word_ids,
    int $user_id,
    array $visible_category_ids
): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    $visible_category_ids = array_values(array_filter(array_map('intval', $visible_category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    }));
    if (empty($word_ids) || empty($visible_category_ids)) {
        return [];
    }

    $visible_category_lookup = array_fill_keys($visible_category_ids, true);
    $category_ids_by_word = function_exists('ll_tools_get_object_term_ids_map')
        ? ll_tools_get_object_term_ids_map($word_ids, 'word-category')
        : [];
    $progress_rows = ($user_id > 0 && function_exists('ll_tools_get_user_word_progress_rows'))
        ? ll_tools_get_user_word_progress_rows($user_id, $word_ids)
        : [];

    $rows = [];
    foreach ($word_ids as $word_id) {
        $word_category_ids = isset($category_ids_by_word[$word_id]) && is_array($category_ids_by_word[$word_id])
            ? array_values(array_filter(array_map('intval', $category_ids_by_word[$word_id]), static function (int $category_id) use ($visible_category_lookup): bool {
                return $category_id > 0 && !empty($visible_category_lookup[$category_id]);
            }))
            : [];
        if (empty($word_category_ids)) {
            continue;
        }

        $progress = isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id])
            ? $progress_rows[$word_id]
            : [];
        $rows[] = [
            'id' => $word_id,
            'category_id' => (int) reset($word_category_ids),
            'category_ids' => $word_category_ids,
            'progress_status' => function_exists('ll_tools_user_progress_word_status')
                ? ll_tools_user_progress_word_status($progress)
                : (!empty($progress) ? 'studied' : 'new'),
        ];
    }

    return $rows;
}

function ll_tools_wordset_games_prepare_unscramble_candidates(
    int $wordset_id,
    int $user_id,
    array $candidate_rows
): array {
    if (empty($candidate_rows)) {
        return [];
    }

    $collected = ll_tools_wordset_games_collect_visible_speaking_words_for_candidate_pool(
        $wordset_id,
        $user_id,
        'unscramble',
        $candidate_rows
    );
    $prepared = [];
    foreach ((array) ($collected['words'] ?? []) as $word) {
        if (!is_array($word)) {
            continue;
        }
        $entry = ll_tools_wordset_games_build_unscramble_word_entry($word, $wordset_id);
        if (is_array($entry)) {
            $prepared[] = $entry;
        }
    }

    return $prepared;
}

function ll_tools_wordset_games_collect_unscramble_frontier_candidate_rows(
    int $wordset_id,
    int $user_id,
    array $visible_categories,
    array $visible_category_ids,
    int $candidate_cap,
    array $exclude_word_ids = []
): array {
    $frontier_category_ids = ll_tools_wordset_games_lowest_frontier_category_ids($wordset_id, $visible_categories);
    $ordered_category_ids = array_values(array_unique(array_merge($frontier_category_ids, $visible_category_ids)));
    $exclude_lookup = array_fill_keys(array_map('intval', $exclude_word_ids), true);
    $candidate_ids = [];
    $scan_cap = max($candidate_cap, min(1500, $candidate_cap * 3));
    $scanned = 0;

    foreach ($ordered_category_ids as $category_id) {
        $offset = 0;
        while (count($candidate_ids) < $candidate_cap && $scanned < $scan_cap) {
            $batch_limit = min($candidate_cap, $scan_cap - $scanned);
            $batch_ids = ll_tools_wordset_games_query_word_ids_for_category_batch(
                $wordset_id,
                (int) $category_id,
                $batch_limit,
                $offset
            );
            if (empty($batch_ids)) {
                break;
            }
            $scanned += count($batch_ids);
            $offset += count($batch_ids);
            foreach ($batch_ids as $word_id) {
                $word_id = (int) $word_id;
                if ($word_id <= 0 || isset($exclude_lookup[$word_id])) {
                    continue;
                }
                $candidate_ids[] = $word_id;
                $exclude_lookup[$word_id] = true;
                if (count($candidate_ids) >= $candidate_cap) {
                    break 2;
                }
            }
            if (count($batch_ids) < $batch_limit) {
                break;
            }
        }
        if ($scanned >= $scan_cap) {
            break;
        }
    }

    return ll_tools_wordset_games_collect_unscramble_candidate_rows(
        $candidate_ids,
        $user_id,
        $visible_category_ids
    );
}

function ll_tools_wordset_games_build_unscramble_pool(int $wordset_id, int $user_id = 0): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $minimum_word_count = ll_tools_wordset_games_min_word_count();
    $launch_word_cap = ll_tools_wordset_games_unscramble_launch_word_cap();

    if ($wordset_id <= 0) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'available_word_count' => 0,
            'launch_word_cap' => $launch_word_cap,
            'launch_word_count' => 0,
            'pool_source' => 'invalid_wordset',
            'category_ids' => [],
            'enabled_category_count' => 0,
            'words' => [],
        ];
    }

    $categories = ll_tools_wordset_games_visible_categories($wordset_id, $uid, 'unscramble');
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $categories), static function (int $category_id): bool {
        return $category_id > 0;
    }));
    if (empty($visible_category_ids)) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'available_word_count' => 0,
            'launch_word_cap' => $launch_word_cap,
            'launch_word_count' => 0,
            'pool_source' => 'no_visible_categories',
            'category_ids' => [],
            'enabled_category_count' => 0,
            'words' => [],
        ];
    }

    $candidate_cap = ll_tools_wordset_games_unscramble_candidate_word_cap($launch_word_cap);
    $progress_word_ids = ll_tools_wordset_games_query_progress_word_ids_for_wordset(
        $wordset_id,
        $uid,
        $candidate_cap,
        0
    );
    $progress_candidates = ll_tools_wordset_games_collect_unscramble_candidate_rows(
        $progress_word_ids,
        $uid,
        $visible_category_ids
    );
    $prepared_progress_words = ll_tools_wordset_games_prepare_unscramble_candidates(
        $wordset_id,
        $uid,
        $progress_candidates
    );

    $studied_words = [];
    $mastered_words = [];
    foreach ($prepared_progress_words as $prepared_word) {
        $status = (string) ($prepared_word['progress_status'] ?? 'new');
        if ($status === 'studied') {
            $studied_words[] = $prepared_word;
        } elseif ($status === 'mastered') {
            $mastered_words[] = $prepared_word;
        }
    }
    $has_recorded_progress = !empty($prepared_progress_words);

    $pool = $studied_words;
    $pool_source = 'studied';
    if (count($pool) < $minimum_word_count && !empty($mastered_words)) {
        $pool = array_merge($studied_words, $mastered_words);
        $pool_source = 'studied_mastered';
    }

    $frontier_candidate_count = 0;
    $frontier_truncated = false;
    if (count($pool) < $minimum_word_count && !$has_recorded_progress) {
        $frontier_candidates = ll_tools_wordset_games_collect_unscramble_frontier_candidate_rows(
            $wordset_id,
            $uid,
            $categories,
            $visible_category_ids,
            $candidate_cap,
            $progress_word_ids
        );
        $frontier_candidate_count = count($frontier_candidates);
        $frontier_truncated = $frontier_candidate_count >= $candidate_cap;
        $eligible_words = ll_tools_wordset_games_prepare_unscramble_candidates(
            $wordset_id,
            $uid,
            $frontier_candidates
        );
        $frontier_category_ids = ll_tools_wordset_games_lowest_frontier_category_ids($wordset_id, $categories);
        $ordered_category_ids = array_values(array_unique(array_merge(
            $frontier_category_ids,
            $visible_category_ids
        )));
        $pool = ll_tools_wordset_games_expand_pool_by_category_order($eligible_words, $ordered_category_ids, $minimum_word_count);
        $pool_source = 'frontier_new';
    }

    $available_word_count = count($pool);
    if ($pool_source === 'frontier_new' && $frontier_truncated && $available_word_count >= $minimum_word_count) {
        $available_word_count = max(
            $available_word_count,
            ll_tools_wordset_games_count_wordset_category_words($wordset_id, $visible_category_ids)
        );
    }
    $launch_words = ll_tools_wordset_games_limit_launch_words((array) $pool, $launch_word_cap);
    if (!empty($launch_words) && function_exists('ll_tools_attach_user_practice_progress_to_words')) {
        $launch_words = ll_tools_attach_user_practice_progress_to_words($launch_words, $uid);
    }

    return [
        'minimum_word_count' => $minimum_word_count,
        'available_word_count' => $available_word_count,
        'launch_word_cap' => $launch_word_cap,
        'launch_word_count' => count($launch_words),
        'pool_source' => $pool_source,
        'category_ids' => $visible_category_ids,
        'enabled_category_count' => count($visible_category_ids),
        'candidate_word_cap' => $candidate_cap,
        'candidate_word_count' => $has_recorded_progress ? count($progress_candidates) : $frontier_candidate_count,
        'words' => array_values($launch_words),
    ];
}

function ll_tools_wordset_games_build_lineup_sequence(
    int $wordset_id,
    WP_Term $category_term,
    int $word_cap = 0,
    ?bool &$complete = null,
    ?string &$source_operation = null
): ?array {
    $complete = true;
    $source_operation = '';
    $minimum_length = ll_tools_wordset_games_lineup_min_sequence_length();
    $word_cap = $word_cap > 0 ? max($minimum_length, min(60, $word_cap)) : ll_tools_wordset_games_lineup_launch_word_cap();
    $runtime_config = ll_tools_wordset_games_get_category_lineup_runtime_config((int) $category_term->term_id, $word_cap);
    if (array_key_exists('source_complete', $runtime_config) && empty($runtime_config['source_complete'])) {
        $complete = false;
        $source_operation = sanitize_key((string) ($runtime_config['source_operation'] ?? 'lineup_runtime_config'));
        return null;
    }
    $ordered_word_ids = (array) ($runtime_config['word_ids'] ?? []);
    if (empty($ordered_word_ids)) {
        return null;
    }
    $configured_word_count = max(count($ordered_word_ids), (int) ($runtime_config['configured_word_count'] ?? 0));

    $config = [
        'prompt_type' => 'text_title',
        'option_type' => 'text_title',
        '__candidate_word_ids' => $ordered_word_ids,
    ];
    $words_complete = true;
    $words = ll_get_words_by_category($category_term, 'text_title', [$wordset_id], $config, $words_complete);
    if (!$words_complete) {
        $complete = false;
        $source_operation = 'sequence_word_hydration';
        return null;
    }
    $category_label = function_exists('ll_tools_get_category_display_name')
        ? (string) ll_tools_get_category_display_name($category_term, ['wordset_ids' => [$wordset_id]])
        : (string) $category_term->name;
    $words_by_id = [];
    foreach ((array) $words as $word) {
        if (!is_array($word)) {
            continue;
        }

        $word_id = (int) ($word['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $word['category_id'] = (int) $category_term->term_id;
        $word['category_name'] = $category_label;
        $word['category_ids'] = [(int) $category_term->term_id];
        $word['category_names'] = [$category_label];
        $words_by_id[$word_id] = $word;
    }

    if (empty($words_by_id)) {
        return null;
    }

    $ordered_words = [];
    foreach ($ordered_word_ids as $position => $word_id) {
        if (!isset($words_by_id[$word_id])) {
            continue;
        }

        $word = $words_by_id[$word_id];
        $word['lineup_position'] = (int) $position;
        $ordered_words[] = $word;
    }

    if (count($ordered_words) < $minimum_length) {
        return null;
    }

    return [
        'category_id' => (int) $category_term->term_id,
        'category_name' => $category_label,
        'category_slug' => (string) $category_term->slug,
        'direction' => ll_tools_wordset_games_resolve_lineup_direction((string) ($runtime_config['direction'] ?? 'auto'), $wordset_id),
        'word_count' => count($ordered_words),
        'configured_word_count' => $configured_word_count,
        'configured_word_count_lower_bound' => max(
            $configured_word_count,
            (int) ($runtime_config['configured_word_count_lower_bound'] ?? 0)
        ),
        'configured_word_count_is_exact' => !empty($runtime_config['configured_word_count_is_exact']),
        'sequence_truncated' => !empty($runtime_config['sequence_truncated']) || count($ordered_words) < $configured_word_count,
        'words' => array_values($ordered_words),
    ];
}

function ll_tools_wordset_games_build_lineup_pool(int $wordset_id, int $user_id = 0): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $source_complete = true;
    $source_operation = '';
    $visible_categories = ll_tools_wordset_games_visible_categories(
        $wordset_id,
        $uid,
        'line-up',
        $source_complete,
        $source_operation
    );
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    $minimum_sequence_length = ll_tools_wordset_games_lineup_min_sequence_length();
    $sequence_cap = ll_tools_wordset_games_lineup_launch_sequence_cap();
    $sequence_word_cap = ll_tools_wordset_games_lineup_launch_word_cap();
    $sequences = [];
    $available_sequence_count = 0;
    $invalid_sequence_count = 0;
    foreach ($visible_category_ids as $category_id) {
        $runtime_config = ll_tools_wordset_games_get_category_lineup_runtime_config((int) $category_id, $sequence_word_cap);
        if (array_key_exists('source_complete', $runtime_config) && empty($runtime_config['source_complete'])) {
            $source_complete = false;
            $source_operation = sanitize_key((string) ($runtime_config['source_operation'] ?? 'lineup_runtime_config'));
            break;
        }
        $configured_word_ids = (array) ($runtime_config['word_ids'] ?? []);
        if (count($configured_word_ids) < $minimum_sequence_length) {
            $invalid_sequence_count++;
            continue;
        }
        $available_sequence_count++;
        if (count($sequences) >= $sequence_cap) {
            continue;
        }

        $wpdb->last_error = '';
        $term = get_term($category_id, 'word-category');
        $term_source_complete = (string) $wpdb->last_error === '';
        $wpdb->last_error = '';
        if (!$term_source_complete) {
            $source_complete = false;
            $source_operation = 'category_term_read';
            break;
        }
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            $available_sequence_count--;
            $invalid_sequence_count++;
            continue;
        }

        $sequence_complete = true;
        $sequence_source_operation = '';
        $sequence = ll_tools_wordset_games_build_lineup_sequence(
            $wordset_id,
            $term,
            $sequence_word_cap,
            $sequence_complete,
            $sequence_source_operation
        );
        if (!$sequence_complete) {
            $source_complete = false;
            $source_operation = sanitize_key($sequence_source_operation !== ''
                ? $sequence_source_operation
                : 'sequence_word_hydration');
            break;
        }
        if ($sequence !== null) {
            $sequences[] = $sequence;
        } else {
            $available_sequence_count--;
            $invalid_sequence_count++;
        }
    }

    if (!$source_complete) {
        $available_sequence_count = 0;
        $invalid_sequence_count = 0;
        $sequences = [];
    }

    return [
        'minimum_word_count' => 1,
        'minimum_sequence_count' => 1,
        'minimum_sequence_length' => $minimum_sequence_length,
        'pool_source' => 'lineup_sequences',
        'category_ids' => $visible_category_ids,
        'enabled_category_count' => count($visible_category_ids),
        'available_sequence_count' => $available_sequence_count,
        'available_sequence_count_is_exact' => $source_complete,
        'invalid_sequence_count' => $source_complete
            ? max($invalid_sequence_count, count($visible_category_ids) - $available_sequence_count)
            : 0,
        'launch_sequence_cap' => $sequence_cap,
        'launch_sequence_count' => count($sequences),
        'sequence_word_cap' => $sequence_word_cap,
        'sequences' => array_values($sequences),
        'words' => [],
        'source_complete' => $source_complete,
        'retryable' => !$source_complete,
        'source_operation' => $source_operation,
        'reason_code' => !$source_complete
            ? 'source_incomplete'
            : ($available_sequence_count > 0 ? '' : 'lineup_not_configured'),
    ];
}

function ll_tools_wordset_games_lowest_frontier_category_ids(int $wordset_id, array $categories): array {
    $category_rows = array_values(array_filter($categories, static function ($row): bool {
        return is_array($row) && !empty($row['id']);
    }));
    if (empty($category_rows)) {
        return [];
    }

    $ordered_ids = array_values(array_filter(array_map(static function ($row): int {
        return (int) ($row['id'] ?? 0);
    }, $category_rows), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($ordered_ids)) {
        return [];
    }

    $ordering_mode = function_exists('ll_tools_wordset_get_category_ordering_mode')
        ? ll_tools_wordset_get_category_ordering_mode($wordset_id)
        : 'none';
    if ($ordering_mode === 'prerequisite') {
        $min_level = null;
        $frontier = [];
        foreach ($category_rows as $row) {
            $level = array_key_exists('logical_order_level', $row)
                ? max(0, (int) $row['logical_order_level'])
                : 0;
            if ($min_level === null || $level < $min_level) {
                $min_level = $level;
                $frontier = [(int) $row['id']];
                continue;
            }
            if ($level === $min_level) {
                $frontier[] = (int) $row['id'];
            }
        }
        $frontier = array_values(array_filter(array_map('intval', $frontier), static function (int $id): bool {
            return $id > 0;
        }));
        if (!empty($frontier)) {
            return $frontier;
        }
    }

    return [(int) $ordered_ids[0]];
}

function ll_tools_wordset_games_expand_pool_by_category_order(array $words, array $ordered_category_ids, int $minimum_word_count): array {
    $minimum_word_count = max(1, $minimum_word_count);
    $ordered_category_ids = array_values(array_filter(array_map('intval', $ordered_category_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($words) || empty($ordered_category_ids)) {
        return [];
    }

    $words_by_category = [];
    foreach ($words as $word) {
        if (!is_array($word)) {
            continue;
        }

        $word_category_ids = isset($word['category_ids']) && is_array($word['category_ids'])
            ? array_values(array_filter(array_map('intval', $word['category_ids']), static function (int $id): bool {
                return $id > 0;
            }))
            : [];
        if (empty($word_category_ids) && !empty($word['category_id'])) {
            $word_category_ids = [(int) $word['category_id']];
        }

        foreach ($word_category_ids as $category_id) {
            if (!isset($words_by_category[$category_id])) {
                $words_by_category[$category_id] = [];
            }
            $words_by_category[$category_id][] = $word;
        }
    }

    $selected = [];
    $selected_lookup = [];
    foreach ($ordered_category_ids as $category_id) {
        $category_words = isset($words_by_category[$category_id]) && is_array($words_by_category[$category_id])
            ? $words_by_category[$category_id]
            : [];
        foreach ($category_words as $word) {
            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id <= 0 || !empty($selected_lookup[$word_id])) {
                continue;
            }
            $selected[] = $word;
            $selected_lookup[$word_id] = true;
        }
        if (count($selected) >= $minimum_word_count) {
            break;
        }
    }

    return $selected;
}

function ll_tools_wordset_games_limit_launch_words(array $words, int $word_cap): array {
    $word_cap = max(1, $word_cap);
    $words = array_values(array_filter($words, 'is_array'));
    if (count($words) <= $word_cap) {
        return $words;
    }

    $groups = [];
    $group_order = [];
    foreach ($words as $word) {
        $category_id = 0;
        if (!empty($word['category_id'])) {
            $category_id = (int) $word['category_id'];
        } elseif (!empty($word['category_ids']) && is_array($word['category_ids'])) {
            $category_id = (int) reset($word['category_ids']);
        }

        $group_key = $category_id > 0 ? (string) $category_id : 'default';
        if (!isset($groups[$group_key])) {
            $groups[$group_key] = [];
            $group_order[] = $group_key;
        }
        $groups[$group_key][] = $word;
    }

    $selected = [];
    $selected_lookup = [];
    while (count($selected) < $word_cap) {
        $added_this_pass = false;
        foreach ($group_order as $group_key) {
            if (empty($groups[$group_key])) {
                continue;
            }

            $word = array_shift($groups[$group_key]);
            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id > 0 && !empty($selected_lookup[$word_id])) {
                continue;
            }

            $selected[] = $word;
            if ($word_id > 0) {
                $selected_lookup[$word_id] = true;
            }
            $added_this_pass = true;

            if (count($selected) >= $word_cap) {
                break;
            }
        }

        if (!$added_this_pass) {
            break;
        }
    }

    if (count($selected) >= $word_cap) {
        return array_slice($selected, 0, $word_cap);
    }

    foreach ($words as $word) {
        $word_id = (int) ($word['id'] ?? 0);
        if ($word_id > 0 && !empty($selected_lookup[$word_id])) {
            continue;
        }

        $selected[] = $word;
        if ($word_id > 0) {
            $selected_lookup[$word_id] = true;
        }

        if (count($selected) >= $word_cap) {
            break;
        }
    }

    return array_slice($selected, 0, $word_cap);
}

function ll_tools_wordset_games_collect_visible_words_for_candidate_pool(
    int $wordset_id,
    int $user_id,
    string $game_slug,
    array $candidate_words
): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $candidate_words = array_values(array_filter($candidate_words, 'is_array'));
    if ($wordset_id <= 0 || empty($candidate_words)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_categories = ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_category_lookup = array_fill_keys($visible_category_ids, true);
    $visible_category_names = [];
    foreach ($visible_categories as $category_row) {
        if (!is_array($category_row)) {
            continue;
        }

        $category_id = (int) ($category_row['id'] ?? 0);
        if ($category_id > 0) {
            $visible_category_names[$category_id] = (string) ($category_row['name'] ?? '');
        }
    }

    $candidate_by_id = [];
    $candidate_ids_by_category = [];
    $candidate_order = [];
    foreach ($candidate_words as $candidate) {
        $word_id = (int) ($candidate['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $category_ids = isset($candidate['category_ids']) && is_array($candidate['category_ids'])
            ? array_values(array_filter(array_map('intval', $candidate['category_ids']), static function (int $category_id) use ($visible_category_lookup): bool {
                return $category_id > 0 && !empty($visible_category_lookup[$category_id]);
            }))
            : [];
        if (empty($category_ids) && !empty($candidate['category_id']) && !empty($visible_category_lookup[(int) $candidate['category_id']])) {
            $category_ids = [(int) $candidate['category_id']];
        }
        if (empty($category_ids)) {
            continue;
        }

        $candidate['category_id'] = (int) reset($category_ids);
        $candidate['category_ids'] = $category_ids;
        $candidate_by_id[$word_id] = $candidate;
        $candidate_order[] = $word_id;
        foreach ($category_ids as $category_id) {
            if (!isset($candidate_ids_by_category[$category_id])) {
                $candidate_ids_by_category[$category_id] = [];
            }
            $candidate_ids_by_category[$category_id][$word_id] = $word_id;
        }
    }
    if (empty($candidate_by_id)) {
        return [
            'categories' => $visible_categories,
            'category_ids' => $visible_category_ids,
            'words' => [],
        ];
    }

    $words_by_id = [];
    foreach ($visible_categories as $category_row) {
        $category_id = is_array($category_row) ? (int) ($category_row['id'] ?? 0) : 0;
        if ($category_id <= 0 || empty($candidate_ids_by_category[$category_id])) {
            continue;
        }

        $term = get_term($category_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : ['prompt_type' => 'audio', 'option_type' => 'image'];
        $merged_config = array_merge((array) $config, [
            'prompt_type' => 'audio',
            'option_type' => 'image',
            '__candidate_word_ids' => array_values($candidate_ids_by_category[$category_id]),
        ]);

        $words = ll_get_words_by_category($term, 'image', [$wordset_id], $merged_config);
        foreach ((array) $words as $word) {
            if (!is_array($word)) {
                continue;
            }

            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id <= 0 || !isset($candidate_by_id[$word_id]) || isset($words_by_id[$word_id])) {
                continue;
            }

            $candidate = $candidate_by_id[$word_id];
            $category_ids = isset($candidate['category_ids']) && is_array($candidate['category_ids'])
                ? array_values(array_filter(array_map('intval', $candidate['category_ids']), static function (int $id): bool {
                    return $id > 0;
                }))
                : [$category_id];
            $category_names = [];
            foreach ($category_ids as $candidate_category_id) {
                $name = (string) ($visible_category_names[$candidate_category_id] ?? '');
                if ($name === '') {
                    $candidate_term = get_term($candidate_category_id, 'word-category');
                    $name = ($candidate_term instanceof WP_Term && !is_wp_error($candidate_term)) ? (string) $candidate_term->name : '';
                }
                if ($name !== '') {
                    $category_names[] = $name;
                }
            }

            $word['category_id'] = (int) ($candidate['category_id'] ?? $category_id);
            $word['category_ids'] = $category_ids;
            $word['category_name'] = (string) ($category_names[0] ?? $term->name);
            $word['category_names'] = array_values(array_unique($category_names));
            $word['progress_status'] = (string) ($candidate['progress_status'] ?? 'new');
            $words_by_id[$word_id] = $word;
        }
    }

    $ordered_words = [];
    $seen = [];
    foreach ($candidate_order as $word_id) {
        if (!isset($words_by_id[$word_id]) || isset($seen[$word_id])) {
            continue;
        }

        $word = $words_by_id[$word_id];
        if (!ll_tools_wordset_games_word_has_supported_image($word)) {
            continue;
        }

        $prompt_recording_types = ll_tools_wordset_games_get_word_prompt_recording_types($word);
        if (empty($prompt_recording_types)) {
            continue;
        }

        $word['game_prompt_recording_types'] = $prompt_recording_types;
        $ordered_words[] = $word;
        $seen[$word_id] = true;
    }

    return [
        'categories' => $visible_categories,
        'category_ids' => $visible_category_ids,
        'words' => $ordered_words,
    ];
}

function ll_tools_wordset_games_collect_visible_speaking_words_for_candidate_pool(
    int $wordset_id,
    int $user_id,
    string $game_slug,
    array $candidate_words
): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $candidate_words = array_values(array_filter($candidate_words, 'is_array'));
    if ($wordset_id <= 0 || empty($candidate_words)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_categories = ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_category_lookup = array_fill_keys($visible_category_ids, true);
    $visible_category_names = [];
    foreach ($visible_categories as $category_row) {
        if (!is_array($category_row)) {
            continue;
        }

        $category_id = (int) ($category_row['id'] ?? 0);
        if ($category_id > 0) {
            $visible_category_names[$category_id] = (string) ($category_row['name'] ?? '');
        }
    }

    $candidate_by_id = [];
    $candidate_ids_by_category = [];
    $candidate_order = [];
    foreach ($candidate_words as $candidate) {
        $word_id = (int) ($candidate['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $category_ids = isset($candidate['category_ids']) && is_array($candidate['category_ids'])
            ? array_values(array_filter(array_map('intval', $candidate['category_ids']), static function (int $category_id) use ($visible_category_lookup): bool {
                return $category_id > 0 && !empty($visible_category_lookup[$category_id]);
            }))
            : [];
        if (empty($category_ids) && !empty($candidate['category_id']) && !empty($visible_category_lookup[(int) $candidate['category_id']])) {
            $category_ids = [(int) $candidate['category_id']];
        }
        if (empty($category_ids)) {
            continue;
        }

        $candidate['category_id'] = (int) reset($category_ids);
        $candidate['category_ids'] = $category_ids;
        $candidate_by_id[$word_id] = $candidate;
        $candidate_order[] = $word_id;
        foreach ($category_ids as $category_id) {
            if (!isset($candidate_ids_by_category[$category_id])) {
                $candidate_ids_by_category[$category_id] = [];
            }
            $candidate_ids_by_category[$category_id][$word_id] = $word_id;
        }
    }
    if (empty($candidate_by_id)) {
        return [
            'categories' => $visible_categories,
            'category_ids' => $visible_category_ids,
            'words' => [],
        ];
    }

    $words_by_id = [];
    foreach ($visible_categories as $category_row) {
        $category_id = is_array($category_row) ? (int) ($category_row['id'] ?? 0) : 0;
        if ($category_id <= 0 || empty($candidate_ids_by_category[$category_id])) {
            continue;
        }

        $term = get_term($category_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : ['prompt_type' => 'text_title', 'option_type' => 'text_title'];
        $merged_config = array_merge((array) $config, [
            'prompt_type' => 'text_title',
            'option_type' => 'text_title',
            '__candidate_word_ids' => array_values($candidate_ids_by_category[$category_id]),
        ]);

        $words = ll_get_words_by_category($term, 'text_title', [$wordset_id], $merged_config);
        foreach ((array) $words as $word) {
            if (!is_array($word)) {
                continue;
            }

            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id <= 0 || !isset($candidate_by_id[$word_id]) || isset($words_by_id[$word_id])) {
                continue;
            }

            $candidate = $candidate_by_id[$word_id];
            $category_ids = isset($candidate['category_ids']) && is_array($candidate['category_ids'])
                ? array_values(array_filter(array_map('intval', $candidate['category_ids']), static function (int $id): bool {
                    return $id > 0;
                }))
                : [$category_id];
            $category_names = [];
            foreach ($category_ids as $candidate_category_id) {
                $name = (string) ($visible_category_names[$candidate_category_id] ?? '');
                if ($name === '') {
                    $candidate_term = get_term($candidate_category_id, 'word-category');
                    $name = ($candidate_term instanceof WP_Term && !is_wp_error($candidate_term)) ? (string) $candidate_term->name : '';
                }
                if ($name !== '') {
                    $category_names[] = $name;
                }
            }

            $word['category_id'] = (int) ($candidate['category_id'] ?? $category_id);
            $word['category_ids'] = $category_ids;
            $word['category_name'] = (string) ($category_names[0] ?? $term->name);
            $word['category_names'] = array_values(array_unique($category_names));
            $word['progress_status'] = (string) ($candidate['progress_status'] ?? 'mastered');
            $words_by_id[$word_id] = $word;
        }
    }

    $ordered_words = [];
    $seen = [];
    foreach ($candidate_order as $word_id) {
        if (!isset($words_by_id[$word_id]) || isset($seen[$word_id])) {
            continue;
        }

        $ordered_words[] = $words_by_id[$word_id];
        $seen[$word_id] = true;
    }

    return [
        'categories' => $visible_categories,
        'category_ids' => $visible_category_ids,
        'words' => $ordered_words,
    ];
}

function ll_tools_wordset_games_build_practice_launch_pool(int $wordset_id, int $user_id = 0, string $game_slug = ''): array {
    $game_slug = sanitize_key($game_slug);
    $launch_word_cap = $game_slug === 'bubble-pop'
        ? ll_tools_wordset_games_bubble_pop_launch_word_cap()
        : ll_tools_wordset_games_space_shooter_launch_word_cap();
    $count_pool = ll_tools_wordset_games_build_practice_deferred_count_pool($wordset_id, $user_id, $game_slug, $launch_word_cap);
    $minimum_word_count = max(1, (int) ($count_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()));
    $available_word_count = max(0, (int) ($count_pool['available_word_count'] ?? 0));
    $resolved_launch_word_cap = max($minimum_word_count, $launch_word_cap);
    $candidate_words = isset($count_pool['launch_candidate_words']) && is_array($count_pool['launch_candidate_words'])
        ? array_values(array_filter($count_pool['launch_candidate_words'], 'is_array'))
        : [];
    $collected = !empty($candidate_words)
        ? ll_tools_wordset_games_collect_visible_words_for_candidate_pool($wordset_id, $user_id, $game_slug, $candidate_words)
        : [
            'category_ids' => isset($count_pool['category_ids']) && is_array($count_pool['category_ids']) ? $count_pool['category_ids'] : [],
            'words' => [],
        ];
    $launch_words = isset($collected['words']) && is_array($collected['words'])
        ? array_values(array_filter($collected['words'], 'is_array'))
        : [];
    if (!empty($launch_words) && function_exists('ll_tools_attach_user_practice_progress_to_words')) {
        $launch_words = ll_tools_attach_user_practice_progress_to_words($launch_words, (int) ($user_id ?: get_current_user_id()));
    }
    $pool_source = (string) ($count_pool['pool_source'] ?? 'deferred_count');
    $deferred_suffix = '_deferred_count';
    if (substr($pool_source, -strlen($deferred_suffix)) === $deferred_suffix) {
        $pool_source = substr($pool_source, 0, -strlen($deferred_suffix));
    }
    if ($pool_source === '') {
        $pool_source = 'deferred_count';
    }

    return [
        'slug' => $game_slug,
        'minimum_word_count' => $minimum_word_count,
        'available_word_count' => $available_word_count,
        'launch_word_cap' => $resolved_launch_word_cap,
        'launch_word_count' => count($launch_words),
        'launchable' => $available_word_count >= $minimum_word_count,
        'pool_source' => $pool_source,
        'category_ids' => isset($count_pool['category_ids']) && is_array($count_pool['category_ids']) ? $count_pool['category_ids'] : [],
        'words' => $launch_words,
    ];
}

function ll_tools_wordset_games_build_practice_source_pool(int $wordset_id, int $user_id = 0, string $game_slug = ''): array {
    $uid = (int) ($user_id ?: get_current_user_id());
    $collected = function_exists('ll_tools_wordset_games_collect_visible_words')
        ? ll_tools_wordset_games_collect_visible_words($wordset_id, $uid, $game_slug)
        : ll_tools_wordset_games_collect_visible_speaking_words($wordset_id, $uid, $game_slug);
    $categories = isset($collected['categories']) && is_array($collected['categories']) ? $collected['categories'] : [];
    $words = isset($collected['words']) && is_array($collected['words']) ? $collected['words'] : [];
    $minimum_word_count = ll_tools_wordset_games_min_word_count();
    $word_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $words), static function (int $id): bool {
        return $id > 0;
    }));
    $progress_rows = (!empty($word_ids) && function_exists('ll_tools_get_user_word_progress_rows'))
        ? ll_tools_get_user_word_progress_rows($uid, $word_ids)
        : [];

    $eligible_words = [];
    $studied_words = [];
    $mastered_words = [];
    $has_recorded_progress = false;
    foreach ($words as $word) {
        if (!is_array($word)) {
            continue;
        }

        $word_id = (int) ($word['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $progress = isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id])
            ? $progress_rows[$word_id]
            : [];
        if (!empty($progress)) {
            $has_recorded_progress = true;
        }
        $status = function_exists('ll_tools_user_progress_word_status')
            ? ll_tools_user_progress_word_status($progress)
            : 'new';

        if (!ll_tools_wordset_games_word_has_supported_image($word)) {
            continue;
        }
        $prompt_recording_types = ll_tools_wordset_games_get_word_prompt_recording_types($word);
        if (empty($prompt_recording_types)) {
            continue;
        }

        $word['game_prompt_recording_types'] = $prompt_recording_types;
        $word['progress_status'] = $status;
        $eligible_words[] = $word;

        if ($status === 'studied') {
            $studied_words[] = $word;
        } elseif ($status === 'mastered') {
            $mastered_words[] = $word;
        }
    }

    $pool = $studied_words;
    $pool_source = 'studied';
    if (count($pool) < $minimum_word_count && !empty($mastered_words)) {
        $pool = array_merge($studied_words, $mastered_words);
        $pool_source = 'studied_mastered';
    }

    if (count($pool) < $minimum_word_count && !$has_recorded_progress && !empty($eligible_words)) {
        $frontier_category_ids = ll_tools_wordset_games_lowest_frontier_category_ids($wordset_id, $categories);
        $ordered_category_ids = array_values(array_unique(array_merge(
            $frontier_category_ids,
            array_values(array_filter(array_map(static function ($row): int {
                return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
            }, $categories), static function (int $id): bool {
                return $id > 0;
            }))
        )));
        $pool = ll_tools_wordset_games_expand_pool_by_category_order($eligible_words, $ordered_category_ids, $minimum_word_count);
        $pool_source = 'frontier_new';
    }

    if (!empty($pool) && function_exists('ll_tools_attach_user_practice_progress_to_words')) {
        $pool = ll_tools_attach_user_practice_progress_to_words($pool, $uid);
    }

    return [
        'minimum_word_count' => $minimum_word_count,
        'pool_source' => $pool_source,
        'category_ids' => isset($collected['category_ids']) && is_array($collected['category_ids']) ? $collected['category_ids'] : [],
        'words' => array_values($pool),
    ];
}

function ll_tools_wordset_games_collect_speaking_ipa_map(array $word_ids, string $recording_type = ''): array {
    $word_ids = array_values(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    }));
    $target_type = ll_tools_normalize_practice_recording_type_slug($recording_type);
    if (empty($word_ids)) {
        return [];
    }

    $audio_posts = get_posts([
        'post_type' => 'word_audio',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'all',
        'orderby' => 'date',
        'order' => 'DESC',
        'post_parent__in' => $word_ids,
        'suppress_filters' => true,
        'no_found_rows' => true,
    ]);
    if (empty($audio_posts)) {
        return [];
    }

    $audio_ids = [];
    $audio_posts_by_word = [];
    foreach ($audio_posts as $audio_post) {
        if (!($audio_post instanceof WP_Post)) {
            continue;
        }
        $audio_ids[] = (int) $audio_post->ID;
        $parent_id = (int) $audio_post->post_parent;
        if ($parent_id <= 0) {
            continue;
        }
        if (!isset($audio_posts_by_word[$parent_id])) {
            $audio_posts_by_word[$parent_id] = [];
        }
        $audio_posts_by_word[$parent_id][] = $audio_post;
    }

    if (!empty($audio_ids)) {
        update_postmeta_cache($audio_ids);
        update_object_term_cache($audio_ids, 'word_audio');
    }

    $map = [];
    foreach ($audio_posts_by_word as $word_id => $word_audio_posts) {
        if ($target_type !== '') {
            $word_audio_posts = array_values(array_filter($word_audio_posts, static function ($audio_post) use ($target_type): bool {
                if (!($audio_post instanceof WP_Post)) {
                    return false;
                }

                $entry_type = ll_tools_wordset_games_get_audio_recording_type($audio_post);

                return $entry_type === $target_type;
            }));
        }
        if (empty($word_audio_posts)) {
            continue;
        }

        $preferred_speaker = function_exists('ll_tools_get_preferred_speaker_from_audio_posts')
            ? ll_tools_get_preferred_speaker_from_audio_posts($word_audio_posts)
            : 0;
        $prioritized_audio = function_exists('ll_get_prioritized_audio')
            ? ll_get_prioritized_audio($word_audio_posts, $preferred_speaker)
            : null;

        $candidate_audio_posts = [];
        if ($prioritized_audio instanceof WP_Post) {
            $candidate_audio_posts[] = $prioritized_audio;
        }
        foreach ($word_audio_posts as $audio_post) {
            if (!($audio_post instanceof WP_Post)) {
                continue;
            }
            if ($prioritized_audio instanceof WP_Post && (int) $audio_post->ID === (int) $prioritized_audio->ID) {
                continue;
            }
            $candidate_audio_posts[] = $audio_post;
        }

        foreach ($candidate_audio_posts as $audio_post) {
            $ipa = trim((string) get_post_meta($audio_post->ID, 'recording_ipa', true));
            if ($ipa !== '') {
                $map[(int) $word_id] = $ipa;
                break;
            }
        }
    }

    return $map;
}

function ll_tools_wordset_games_get_speaking_prompt_text(array $word): string {
    if (empty($word['image'])) {
        $translation = trim((string) ($word['translation'] ?? ''));
        if ($translation !== '') {
            return $translation;
        }
    }

    $prompt = trim((string) ($word['prompt_label'] ?? ''));
    if ($prompt !== '') {
        return $prompt;
    }

    $label = trim((string) ($word['label'] ?? ''));
    if ($label !== '') {
        return $label;
    }

    return trim((string) ($word['title'] ?? ''));
}

function ll_tools_wordset_games_build_speaking_practice_pool(int $wordset_id, int $user_id = 0, string $game_slug = 'speaking-practice'): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $minimum_word_count = ll_tools_wordset_games_min_word_count();
    if ($wordset_id <= 0) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'pool_source' => 'disabled',
            'category_ids' => [],
            'words' => [],
            'target_field' => '',
            'target_label' => '',
            'enabled' => false,
            'reason_code' => 'invalid_wordset',
        ];
    }

    $config = function_exists('ll_tools_get_wordset_speaking_game_config')
        ? ll_tools_get_wordset_speaking_game_config([$wordset_id], true)
        : [
            'enabled' => false,
            'provider' => '',
            'provider_label' => '',
            'uses_local_browser' => false,
            'local_endpoint' => '',
            'service_enabled' => false,
            'target' => 'recording_text',
            'target_label' => __('Written text', 'll-tools-text-domain'),
        ];
    $target_field = sanitize_key((string) ($config['target'] ?? 'recording_text'));
    $target_label = (string) ($config['target_label'] ?? __('Written text', 'll-tools-text-domain'));
    if (function_exists('ll_tools_user_can_access_wordset_speaking_games') && !ll_tools_user_can_access_wordset_speaking_games($wordset_id, $uid)) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'pool_source' => 'access_restricted',
            'category_ids' => [],
            'words' => [],
            'target_field' => $target_field,
            'target_label' => $target_label,
            'enabled' => false,
            'reason_code' => 'speaking_access_restricted',
            'provider' => (string) ($config['provider'] ?? ''),
            'provider_label' => (string) ($config['provider_label'] ?? ''),
            'service_enabled' => !empty($config['service_enabled']),
        ];
    }
    if (empty($config['enabled'])) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'pool_source' => 'stt_disabled',
            'category_ids' => [],
            'words' => [],
            'target_field' => $target_field,
            'target_label' => $target_label,
            'enabled' => false,
            'reason_code' => 'stt_not_enabled',
            'provider' => (string) ($config['provider'] ?? ''),
            'provider_label' => (string) ($config['provider_label'] ?? ''),
            'service_enabled' => !empty($config['service_enabled']),
        ];
    }

    $collected = function_exists('ll_tools_wordset_games_collect_visible_speaking_words')
        ? ll_tools_wordset_games_collect_visible_speaking_words($wordset_id, $uid, $game_slug)
        : ll_tools_wordset_games_collect_visible_words($wordset_id, $uid, $game_slug);
    $categories = isset($collected['categories']) && is_array($collected['categories']) ? $collected['categories'] : [];
    $words = isset($collected['words']) && is_array($collected['words']) ? $collected['words'] : [];
    $word_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $words), static function (int $id): bool {
        return $id > 0;
    }));
    $progress_rows = (!empty($word_ids) && function_exists('ll_tools_get_user_word_progress_rows'))
        ? ll_tools_get_user_word_progress_rows($uid, $word_ids)
        : [];

    $eligible_words = [];
    foreach ($words as $word) {
        if (!is_array($word)) {
            continue;
        }

        $word_id = (int) ($word['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $progress = isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id])
            ? $progress_rows[$word_id]
            : [];
        $status = function_exists('ll_tools_user_progress_word_status')
            ? ll_tools_user_progress_word_status($progress)
            : (!empty($progress) ? 'studied' : 'new');
        if ($status !== 'mastered') {
            continue;
        }

        $prompt_text = ll_tools_wordset_games_get_speaking_prompt_text($word);
        if ($prompt_text === '') {
            $prompt_text = trim((string) ($word['title'] ?? ''));
        }
        $isolation_audio = ll_tools_wordset_games_get_audio_details($word_id, 'isolation', [
            'speaking_short_only' => true,
            'target_field' => $target_field,
        ]);
        $best_correct_audio_url = trim((string) ($isolation_audio['url'] ?? ''));
        if ($best_correct_audio_url === '') {
            continue;
        }

        $word['recording_text'] = trim((string) ($isolation_audio['recording_text'] ?? ''));
        $word['recording_ipa'] = trim((string) ($isolation_audio['recording_ipa'] ?? ''));

        $target_text = ($target_field === 'recording_ipa')
            ? trim((string) ($word['recording_ipa'] ?? ''))
            : ll_tools_get_wordset_speaking_game_target_value($word_id, $target_field, $word);
        if ($target_text === '') {
            continue;
        }

        $display_texts = ll_tools_wordset_games_get_speaking_display_texts($word_id, $target_field, $word);

        $word['speaking_target_field'] = $target_field;
        $word['speaking_target_label'] = $target_label;
        $word['speaking_target_text'] = $target_text;
        $word['speaking_prompt_text'] = $prompt_text;
        $word['speaking_prompt_type'] = !empty($word['image']) ? 'image' : 'text';
        $word['speaking_display_texts'] = $display_texts;
        $word['speaking_best_correct_audio_url'] = $best_correct_audio_url;
        $word['progress_status'] = $status;
        $eligible_words[] = $word;
    }

    if (!empty($eligible_words) && function_exists('ll_tools_attach_user_practice_progress_to_words')) {
        $eligible_words = ll_tools_attach_user_practice_progress_to_words($eligible_words, $uid);
    }

    return [
        'minimum_word_count' => $minimum_word_count,
        'pool_source' => 'mastered',
        'category_ids' => isset($collected['category_ids']) && is_array($collected['category_ids']) ? $collected['category_ids'] : [],
        'words' => array_values($eligible_words),
        'target_field' => $target_field,
        'target_label' => $target_label,
        'enabled' => true,
        'reason_code' => count($eligible_words) >= $minimum_word_count ? '' : 'not_enough_learned_words',
        'provider' => (string) ($config['provider'] ?? ''),
        'provider_label' => (string) ($config['provider_label'] ?? ''),
        'service_enabled' => !empty($config['service_enabled']),
        'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($config['provider'] ?? ''), (string) ($config['local_endpoint'] ?? '')),
    ];
}

function ll_tools_wordset_games_build_speaking_word_entry(array $word, string $target_field, string $target_label): ?array {
    $word_id = (int) ($word['id'] ?? 0);
    if ($word_id <= 0) {
        return null;
    }

    $prompt_text = ll_tools_wordset_games_get_speaking_prompt_text($word);
    if ($prompt_text === '') {
        $prompt_text = trim((string) ($word['title'] ?? ''));
    }
    $isolation_audio = ll_tools_wordset_games_get_audio_details($word_id, 'isolation', [
        'speaking_short_only' => true,
        'target_field' => $target_field,
    ]);
    $best_correct_audio_url = trim((string) ($isolation_audio['url'] ?? ''));
    if ($best_correct_audio_url === '') {
        return null;
    }

    $word['recording_text'] = trim((string) ($isolation_audio['recording_text'] ?? ''));
    $word['recording_ipa'] = trim((string) ($isolation_audio['recording_ipa'] ?? ''));

    $target_text = ($target_field === 'recording_ipa')
        ? trim((string) ($word['recording_ipa'] ?? ''))
        : ll_tools_get_wordset_speaking_game_target_value($word_id, $target_field, $word);
    if ($target_text === '') {
        return null;
    }

    $word['speaking_target_field'] = $target_field;
    $word['speaking_target_label'] = $target_label;
    $word['speaking_target_text'] = $target_text;
    $word['speaking_prompt_text'] = $prompt_text;
    $word['speaking_prompt_type'] = !empty($word['image']) ? 'image' : 'text';
    $word['speaking_display_texts'] = ll_tools_wordset_games_get_speaking_display_texts($word_id, $target_field, $word);
    $word['speaking_best_correct_audio_url'] = $best_correct_audio_url;
    $word['progress_status'] = (string) ($word['progress_status'] ?? 'mastered');

    return $word;
}

function ll_tools_wordset_games_build_speaking_launch_pool(int $wordset_id, int $user_id = 0, string $game_slug = 'speaking-practice', bool $require_image = false): array {
    $game_slug = sanitize_key($game_slug);
    $launch_word_cap = $game_slug === 'speaking-stack'
        ? ll_tools_wordset_games_speaking_stack_launch_word_cap()
        : ll_tools_wordset_games_speaking_practice_launch_word_cap();
    $candidate_word_cap = max($launch_word_cap, $launch_word_cap * 3);
    $count_pool = ll_tools_wordset_games_build_speaking_deferred_count_pool($wordset_id, $user_id, $game_slug, $require_image, $candidate_word_cap);
    $minimum_word_count = max(1, (int) ($count_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()));
    $available_word_count = max(0, (int) ($count_pool['available_word_count'] ?? 0));
    $target_field = (string) ($count_pool['target_field'] ?? '');
    $target_label = (string) ($count_pool['target_label'] ?? '');
    $base = [
        'minimum_word_count' => $minimum_word_count,
        'pool_source' => $require_image ? 'speaking_stack' : 'mastered',
        'category_ids' => isset($count_pool['category_ids']) && is_array($count_pool['category_ids']) ? $count_pool['category_ids'] : [],
        'available_word_count' => $available_word_count,
        'launch_word_cap' => $launch_word_cap,
        'launch_word_count' => 0,
        'launchable' => $available_word_count >= $minimum_word_count,
        'words' => [],
        'target_field' => $target_field,
        'target_label' => $target_label,
        'enabled' => !empty($count_pool['enabled']),
        'reason_code' => (string) ($count_pool['reason_code'] ?? ($available_word_count >= $minimum_word_count ? '' : 'not_enough_learned_words')),
        'provider' => (string) ($count_pool['provider'] ?? ''),
        'provider_label' => (string) ($count_pool['provider_label'] ?? ''),
        'service_enabled' => !empty($count_pool['service_enabled']),
        'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($count_pool['provider'] ?? ''), (string) ($count_pool['local_endpoint'] ?? '')),
    ];
    if (empty($base['enabled']) || empty($base['service_enabled']) || $target_field === '') {
        return $base;
    }

    $candidate_words = isset($count_pool['launch_candidate_words']) && is_array($count_pool['launch_candidate_words'])
        ? array_values(array_filter($count_pool['launch_candidate_words'], 'is_array'))
        : [];
    if (empty($candidate_words)) {
        return $base;
    }

    $collected = ll_tools_wordset_games_collect_visible_speaking_words_for_candidate_pool($wordset_id, $user_id, $game_slug, $candidate_words);
    $rows = isset($collected['words']) && is_array($collected['words'])
        ? array_values(array_filter($collected['words'], 'is_array'))
        : [];
    $launch_words = [];
    foreach ($rows as $word) {
        if ($require_image && !ll_tools_wordset_games_word_has_supported_image($word)) {
            continue;
        }

        $prepared_word = ll_tools_wordset_games_build_speaking_word_entry($word, $target_field, $target_label);
        if (is_array($prepared_word)) {
            $launch_words[] = $prepared_word;
        }
    }
    if (count($launch_words) > $launch_word_cap) {
        $launch_words = array_slice($launch_words, 0, $launch_word_cap);
    }

    if (!empty($launch_words) && function_exists('ll_tools_attach_user_practice_progress_to_words')) {
        $launch_words = ll_tools_attach_user_practice_progress_to_words($launch_words, (int) ($user_id ?: get_current_user_id()));
    }

    $base['words'] = array_values($launch_words);
    $base['launch_word_count'] = count($launch_words);

    return $base;
}

function ll_tools_wordset_games_public_local_endpoint(string $provider, string $endpoint): string {
    return sanitize_key($provider) === 'local_browser' ? trim($endpoint) : '';
}

function ll_tools_wordset_games_build_speaking_stack_pool(int $wordset_id, int $user_id = 0): array {
    $speaking_pool = ll_tools_wordset_games_build_speaking_practice_pool($wordset_id, $user_id, 'speaking-stack');
    $eligible_words = isset($speaking_pool['words']) && is_array($speaking_pool['words'])
        ? array_values(array_filter($speaking_pool['words'], static function ($word): bool {
            return is_array($word) && ll_tools_wordset_games_word_has_supported_image($word);
        }))
        : [];

    return [
        'minimum_word_count' => (int) ($speaking_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()),
        'pool_source' => 'speaking_stack',
        'category_ids' => isset($speaking_pool['category_ids']) && is_array($speaking_pool['category_ids']) ? $speaking_pool['category_ids'] : [],
        'words' => $eligible_words,
        'target_field' => (string) ($speaking_pool['target_field'] ?? ''),
        'target_label' => (string) ($speaking_pool['target_label'] ?? ''),
        'enabled' => !empty($speaking_pool['enabled']),
        'reason_code' => count($eligible_words) >= (int) ($speaking_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count())
            ? ''
            : (!empty($speaking_pool['reason_code']) ? (string) $speaking_pool['reason_code'] : 'not_enough_learned_words'),
        'provider' => (string) ($speaking_pool['provider'] ?? ''),
        'provider_label' => (string) ($speaking_pool['provider_label'] ?? ''),
        'service_enabled' => !empty($speaking_pool['service_enabled']),
        'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($speaking_pool['provider'] ?? ''), (string) ($speaking_pool['local_endpoint'] ?? '')),
    ];
}

function ll_tools_wordset_games_get_audio_recording_type($audio_post): string {
    $audio_post_id = $audio_post instanceof WP_Post
        ? (int) $audio_post->ID
        : (int) $audio_post;
    if ($audio_post_id <= 0) {
        return '';
    }

    $meta_type = ll_tools_normalize_practice_recording_type_slug((string) get_post_meta($audio_post_id, 'recording_type', true));
    if ($meta_type !== '') {
        return $meta_type;
    }

    $terms = get_the_terms($audio_post_id, 'recording_type');
    if (!is_array($terms)) {
        return '';
    }

    foreach ($terms as $term) {
        if (!($term instanceof WP_Term)) {
            continue;
        }

        $slug = ll_tools_normalize_practice_recording_type_slug((string) $term->slug);
        if ($slug !== '') {
            return $slug;
        }
    }

    return '';
}

function ll_tools_wordset_games_finalize_pool(array $source_pool, string $slug, int $launch_word_cap): array {
    $minimum_word_count = max(1, (int) ($source_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()));
    $available_words = isset($source_pool['words']) && is_array($source_pool['words'])
        ? array_values(array_filter($source_pool['words'], 'is_array'))
        : [];
    $available_word_count = count($available_words);
    $resolved_launch_word_cap = max($minimum_word_count, $launch_word_cap);
    $launch_words = ll_tools_wordset_games_limit_launch_words($available_words, $resolved_launch_word_cap);

    return [
        'slug' => sanitize_key($slug),
        'minimum_word_count' => $minimum_word_count,
        'available_word_count' => $available_word_count,
        'launch_word_cap' => $resolved_launch_word_cap,
        'launch_word_count' => count($launch_words),
        'launchable' => $available_word_count >= $minimum_word_count,
        'pool_source' => isset($source_pool['pool_source']) ? (string) $source_pool['pool_source'] : '',
        'category_ids' => isset($source_pool['category_ids']) && is_array($source_pool['category_ids']) ? $source_pool['category_ids'] : [],
        'words' => array_values($launch_words),
    ];
}

function ll_tools_wordset_games_build_space_shooter_pool(int $wordset_id, int $user_id = 0): array {
    return ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $user_id, 'space-shooter');
}

function ll_tools_wordset_games_build_bubble_pop_pool(int $wordset_id, int $user_id = 0): array {
    return ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $user_id, 'bubble-pop');
}

function ll_tools_wordset_games_pool_category_ids(array $pool): array {
    return array_values(array_filter(array_map('intval', (array) ($pool['category_ids'] ?? [])), static function (int $id): bool {
        return $id > 0;
    }));
}

function ll_tools_wordset_games_count_visible_category_words(
    int $wordset_id,
    int $user_id,
    string $game_slug,
    string $display_mode,
    array $forced_config
): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0) {
        return [
            'category_ids' => [],
            'available_word_count' => 0,
        ];
    }

    $visible_categories = ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids) || !function_exists('ll_get_words_by_category_count')) {
        return [
            'category_ids' => $visible_category_ids,
            'available_word_count' => 0,
        ];
    }

    $available_word_count = 0;
    foreach ($visible_categories as $category_row) {
        $category_id = is_array($category_row) ? (int) ($category_row['id'] ?? 0) : 0;
        if ($category_id <= 0) {
            continue;
        }

        $term = get_term($category_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : $forced_config;
        $merged_config = array_merge((array) $config, $forced_config);
        $available_word_count += max(0, (int) ll_get_words_by_category_count(
            $term,
            $display_mode,
            [$wordset_id],
            $merged_config
        ));
    }

    return [
        'category_ids' => $visible_category_ids,
        'available_word_count' => $available_word_count,
    ];
}

function ll_tools_wordset_games_build_deferred_count_pool(
    int $wordset_id,
    int $user_id,
    string $game_slug,
    string $display_mode,
    array $forced_config
): array {
    $counted = ll_tools_wordset_games_count_visible_category_words(
        $wordset_id,
        $user_id,
        $game_slug,
        $display_mode,
        $forced_config
    );

    return [
        'minimum_word_count' => ll_tools_wordset_games_min_word_count(),
        'pool_source' => 'deferred_count',
        'category_ids' => isset($counted['category_ids']) && is_array($counted['category_ids']) ? $counted['category_ids'] : [],
        'available_word_count' => (int) ($counted['available_word_count'] ?? 0),
        'words' => [],
    ];
}

function ll_tools_wordset_games_finalize_deferred_count_pool(array $source_pool, string $slug, int $launch_word_cap): array {
    $minimum_word_count = max(1, (int) ($source_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()));
    $available_word_count = max(0, (int) ($source_pool['available_word_count'] ?? 0));
    $resolved_launch_word_cap = max($minimum_word_count, $launch_word_cap);

    return [
        'slug' => sanitize_key($slug),
        'minimum_word_count' => $minimum_word_count,
        'available_word_count' => $available_word_count,
        'launch_word_cap' => $resolved_launch_word_cap,
        'launch_word_count' => min($available_word_count, $resolved_launch_word_cap),
        'launchable' => $available_word_count >= $minimum_word_count,
        'pool_source' => isset($source_pool['pool_source']) ? (string) $source_pool['pool_source'] : 'deferred_count',
        'category_ids' => ll_tools_wordset_games_pool_category_ids($source_pool),
        'words' => [],
    ];
}

function ll_tools_wordset_games_query_progress_word_ids_for_wordset(int $wordset_id, int $user_id, int $limit = 0, int $offset = 0): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $user_id = max(0, $user_id);
    if ($wordset_id <= 0 || $user_id <= 0 || !function_exists('ll_tools_user_progress_table_names')) {
        return [];
    }

    $tables = ll_tools_user_progress_table_names();
    $progress_table = isset($tables['words']) ? (string) $tables['words'] : '';
    if ($progress_table === '') {
        return [];
    }

    $limit = max(0, $limit);
    $offset = max(0, $offset);
    $limit_sql = '';
    $params = [
        'words',
        'publish',
        'wordset',
        $wordset_id,
        $user_id,
    ];
    if ($limit > 0) {
        $limit_sql = ' LIMIT %d OFFSET %d';
        $params[] = min(500, $limit);
        $params[] = $offset;
    }

    $sql = $wpdb->prepare(
        "
        SELECT DISTINCT progress.word_id
        FROM {$progress_table} progress
        INNER JOIN {$wpdb->posts} p
            ON p.ID = progress.word_id
           AND p.post_type = %s
           AND p.post_status = %s
        INNER JOIN {$wpdb->term_relationships} wordset_rel
            ON wordset_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} wordset_tt
            ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
           AND wordset_tt.taxonomy = %s
           AND wordset_tt.term_id = %d
        WHERE progress.user_id = %d
        ORDER BY p.post_date DESC, p.ID DESC
        {$limit_sql}
        ",
        $params
    );

    return array_values(array_unique(array_filter(array_map('intval', (array) $wpdb->get_col($sql)), static function (int $word_id): bool {
        return $word_id > 0;
    })));
}

function ll_tools_wordset_games_query_word_ids_for_category_batch(int $wordset_id, int $category_id, int $limit, int $offset = 0): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $category_id = max(0, $category_id);
    $limit = max(1, min(500, $limit));
    $offset = max(0, $offset);
    if ($wordset_id <= 0 || $category_id <= 0) {
        return [];
    }

    $sql = $wpdb->prepare(
        "
        SELECT DISTINCT p.ID
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} wordset_rel
            ON wordset_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} wordset_tt
            ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
           AND wordset_tt.taxonomy = %s
           AND wordset_tt.term_id = %d
        INNER JOIN {$wpdb->term_relationships} category_rel
            ON category_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} category_tt
            ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id
           AND category_tt.taxonomy = %s
           AND category_tt.term_id = %d
        WHERE p.post_type = %s
          AND p.post_status = %s
        ORDER BY p.post_date DESC, p.ID DESC
        LIMIT %d OFFSET %d
        ",
        'wordset',
        $wordset_id,
        'word-category',
        $category_id,
        'words',
        'publish',
        $limit,
        $offset
    );

    return array_values(array_unique(array_filter(array_map('intval', (array) $wpdb->get_col($sql)), static function (int $word_id): bool {
        return $word_id > 0;
    })));
}

function ll_tools_wordset_games_collect_practice_candidate_rows_for_word_ids(
    array $word_ids,
    int $user_id,
    array $visible_category_ids
): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    $visible_category_ids = array_values(array_filter(array_map('intval', $visible_category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    }));
    if (empty($word_ids) || empty($visible_category_ids)) {
        return [];
    }

    $visible_category_lookup = array_fill_keys($visible_category_ids, true);
    $word_category_ids_map = function_exists('ll_tools_get_object_term_ids_map')
        ? ll_tools_get_object_term_ids_map($word_ids, 'word-category')
        : [];
    $has_image_by_word = function_exists('ll_tools_get_word_effective_image_presence_map')
        ? ll_tools_get_word_effective_image_presence_map($word_ids)
        : [];
    $supported_image_word_lookup = ll_tools_wordset_games_supported_image_word_lookup($word_ids, $has_image_by_word);
    $recording_types_by_word = function_exists('ll_tools_get_word_practice_recording_types_map')
        ? ll_tools_get_word_practice_recording_types_map($word_ids)
        : [];
    $progress_rows = ($user_id > 0 && function_exists('ll_tools_get_user_word_progress_rows'))
        ? ll_tools_get_user_word_progress_rows($user_id, $word_ids)
        : [];
    $allowed_recording_types = array_flip(ll_tools_wordset_games_prompt_recording_types());

    $rows = [];
    foreach ($word_ids as $word_id) {
        if (empty($supported_image_word_lookup[$word_id])) {
            continue;
        }

        $recording_types = isset($recording_types_by_word[$word_id]) && is_array($recording_types_by_word[$word_id])
            ? $recording_types_by_word[$word_id]
            : [];
        $has_prompt_recording = false;
        foreach ($recording_types as $recording_type) {
            $recording_type = ll_tools_normalize_practice_recording_type_slug((string) $recording_type);
            if ($recording_type !== '' && isset($allowed_recording_types[$recording_type])) {
                $has_prompt_recording = true;
                break;
            }
        }
        if (!$has_prompt_recording) {
            continue;
        }

        $word_category_ids = isset($word_category_ids_map[$word_id]) && is_array($word_category_ids_map[$word_id])
            ? array_values(array_filter(array_map('intval', $word_category_ids_map[$word_id]), static function (int $category_id) use ($visible_category_lookup): bool {
                return $category_id > 0 && !empty($visible_category_lookup[$category_id]);
            }))
            : [];
        if (empty($word_category_ids)) {
            continue;
        }

        $progress = isset($progress_rows[$word_id]) && is_array($progress_rows[$word_id])
            ? $progress_rows[$word_id]
            : [];
        $status = function_exists('ll_tools_user_progress_word_status')
            ? ll_tools_user_progress_word_status($progress)
            : (!empty($progress) ? 'studied' : 'new');

        $rows[] = [
            'id' => $word_id,
            'category_id' => (int) reset($word_category_ids),
            'category_ids' => $word_category_ids,
            'progress_status' => $status,
        ];
    }

    return $rows;
}

function ll_tools_wordset_games_collect_frontier_new_practice_candidates(
    int $wordset_id,
    int $user_id,
    array $visible_categories,
    array $visible_category_ids,
    int $target_count,
    int $minimum_source_count = 0
): array {
    $target_count = max(1, $target_count);
    $minimum_source_count = max(1, $minimum_source_count > 0 ? $minimum_source_count : $target_count);
    $frontier_category_ids = ll_tools_wordset_games_lowest_frontier_category_ids($wordset_id, $visible_categories);
    $ordered_category_ids = array_values(array_unique(array_merge($frontier_category_ids, $visible_category_ids)));
    if (empty($ordered_category_ids)) {
        return [
            'available_word_count' => 0,
            'launch_candidate_words' => [],
        ];
    }

    $selected = [];
    $selected_lookup = [];
    $counted_lookup = [];
    $available_word_count = 0;
    $batch_size = max(50, min(500, $target_count * 4));
    foreach ($ordered_category_ids as $category_id) {
        $category_id = (int) $category_id;
        if ($category_id <= 0) {
            continue;
        }

        $offset = 0;
        $category_available_word_count = 0;
        while (true) {
            $batch_ids = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, $category_id, $batch_size, $offset);
            if (empty($batch_ids)) {
                break;
            }

            $candidate_rows = ll_tools_wordset_games_collect_practice_candidate_rows_for_word_ids($batch_ids, $user_id, $visible_category_ids);
            foreach ($candidate_rows as $candidate) {
                $word_id = (int) ($candidate['id'] ?? 0);
                if ($word_id <= 0 || isset($counted_lookup[$word_id])) {
                    continue;
                }

                $available_word_count++;
                $category_available_word_count++;
                $counted_lookup[$word_id] = true;

                if (count($selected) < $target_count && !isset($selected_lookup[$word_id])) {
                    $selected[] = $candidate;
                    $selected_lookup[$word_id] = true;
                }
            }

            if (count($batch_ids) < $batch_size) {
                break;
            }
            $offset += $batch_size;
        }

        if ($category_available_word_count > 0 && $available_word_count >= $minimum_source_count) {
            break;
        }
    }

    return [
        'available_word_count' => $available_word_count,
        'launch_candidate_words' => $selected,
    ];
}

function ll_tools_wordset_games_build_practice_deferred_count_pool(int $wordset_id, int $user_id = 0, string $game_slug = '', int $launch_word_cap = 0): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $minimum_word_count = ll_tools_wordset_games_min_word_count();
    if ($wordset_id <= 0) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'pool_source' => 'deferred_count',
            'category_ids' => [],
            'available_word_count' => 0,
            'words' => [],
        ];
    }

    $visible_categories = ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids)) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'pool_source' => 'deferred_count',
            'category_ids' => [],
            'available_word_count' => 0,
            'words' => [],
        ];
    }

    $launch_candidate_target_count = $launch_word_cap > 0 ? max($minimum_word_count, $launch_word_cap) : 0;
    $progress_batch_size = $launch_candidate_target_count > 0
        ? max(50, min(500, $launch_candidate_target_count * 4))
        : 250;
    $eligible_progress_count = 0;
    $studied_count = 0;
    $mastered_count = 0;
    $studied_words = [];
    $mastered_words = [];
    $studied_retained_counts_by_category = [];
    $mastered_retained_counts_by_category = [];
    $retained_candidate_count = $launch_candidate_target_count > 0 ? $launch_candidate_target_count : $minimum_word_count;
    $progress_offset = 0;
    while (true) {
        $progress_word_id_batch = ll_tools_wordset_games_query_progress_word_ids_for_wordset($wordset_id, $uid, $progress_batch_size, $progress_offset);
        if (empty($progress_word_id_batch)) {
            break;
        }

        $progress_candidates = ll_tools_wordset_games_collect_practice_candidate_rows_for_word_ids($progress_word_id_batch, $uid, $visible_category_ids);
        foreach ($progress_candidates as $word) {
            $eligible_progress_count++;
            $status = (string) ($word['progress_status'] ?? 'new');
            $category_id = !empty($word['category_id'])
                ? (int) $word['category_id']
                : (!empty($word['category_ids']) && is_array($word['category_ids']) ? (int) reset($word['category_ids']) : 0);
            if ($status === 'studied') {
                $studied_count++;
                $retained_count = (int) ($studied_retained_counts_by_category[$category_id] ?? 0);
                if ($retained_count < $retained_candidate_count) {
                    $studied_words[] = $word;
                    $studied_retained_counts_by_category[$category_id] = $retained_count + 1;
                }
            } elseif ($status === 'mastered') {
                $mastered_count++;
                $retained_count = (int) ($mastered_retained_counts_by_category[$category_id] ?? 0);
                if ($retained_count < $retained_candidate_count) {
                    $mastered_words[] = $word;
                    $mastered_retained_counts_by_category[$category_id] = $retained_count + 1;
                }
            }
        }

        if (count($progress_word_id_batch) < $progress_batch_size) {
            break;
        }
        $progress_offset += $progress_batch_size;
    }
    $has_recorded_progress = $eligible_progress_count > 0;

    $pool = $studied_words;
    $pool_available_word_count = $studied_count;
    $pool_source = 'studied';
    if ($studied_count < $minimum_word_count && $mastered_count > 0) {
        $pool = array_merge($studied_words, $mastered_words);
        $pool_available_word_count = $studied_count + $mastered_count;
        $pool_source = 'studied_mastered';
    }

    if ($pool_available_word_count < $minimum_word_count && !$has_recorded_progress) {
        $frontier_target_count = max($minimum_word_count, $launch_word_cap);
        $frontier_pool = ll_tools_wordset_games_collect_frontier_new_practice_candidates(
            $wordset_id,
            $uid,
            $visible_categories,
            $visible_category_ids,
            $frontier_target_count,
            $minimum_word_count
        );
        $frontier_words = isset($frontier_pool['launch_candidate_words']) && is_array($frontier_pool['launch_candidate_words'])
            ? array_values(array_filter($frontier_pool['launch_candidate_words'], 'is_array'))
            : [];
        if (!empty($frontier_words)) {
            $pool = $frontier_words;
            $pool_available_word_count = max(count($frontier_words), (int) ($frontier_pool['available_word_count'] ?? 0));
            $pool_source = 'frontier_new';
        }
    }

    $launch_candidate_words = $launch_word_cap > 0
        ? ll_tools_wordset_games_limit_launch_words($pool, max($minimum_word_count, $launch_word_cap))
        : [];
    $launch_candidate_word_ids = array_values(array_filter(array_map(static function ($word): int {
        return is_array($word) ? (int) ($word['id'] ?? 0) : 0;
    }, $launch_candidate_words), static function (int $word_id): bool {
        return $word_id > 0;
    }));

    return [
        'minimum_word_count' => $minimum_word_count,
        'pool_source' => $pool_source . '_deferred_count',
        'category_ids' => $visible_category_ids,
        'available_word_count' => $pool_available_word_count,
        'launch_candidate_words' => $launch_candidate_words,
        'launch_candidate_word_ids' => $launch_candidate_word_ids,
        'words' => [],
    ];
}

function ll_tools_wordset_games_build_unscramble_deferred_count_pool(int $wordset_id, int $user_id = 0): array {
    $pool = ll_tools_wordset_games_build_deferred_count_pool(
        $wordset_id,
        $user_id,
        'unscramble',
        'text_title',
        [
            'prompt_type' => 'text_title',
            'option_type' => 'text_title',
        ]
    );
    $launch_word_cap = ll_tools_wordset_games_unscramble_launch_word_cap();
    $minimum_word_count = max(1, (int) ($pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()));
    $available_word_count = max(0, (int) ($pool['available_word_count'] ?? 0));

    return array_merge($pool, [
        'launch_word_cap' => max($minimum_word_count, $launch_word_cap),
        'launch_word_count' => min($available_word_count, max($minimum_word_count, $launch_word_cap)),
        'enabled_category_count' => count(ll_tools_wordset_games_pool_category_ids($pool)),
    ]);
}

function ll_tools_wordset_games_build_lineup_deferred_count_pool(int $wordset_id, int $user_id = 0): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $minimum_sequence_length = ll_tools_wordset_games_lineup_min_sequence_length();
    $source_complete = true;
    $source_operation = '';
    $visible_category_ids = ll_tools_wordset_games_visible_category_ids(
        $wordset_id,
        $uid,
        'line-up',
        $source_complete,
        $source_operation
    );
    $available_sequence_count = 0;

    foreach ($visible_category_ids as $category_id) {
        $runtime_config = ll_tools_wordset_games_get_category_lineup_runtime_config((int) $category_id, $minimum_sequence_length);
        if (array_key_exists('source_complete', $runtime_config) && empty($runtime_config['source_complete'])) {
            $source_complete = false;
            $source_operation = sanitize_key((string) ($runtime_config['source_operation'] ?? 'lineup_runtime_config'));
            break;
        }
        $ordered_word_ids = (array) ($runtime_config['word_ids'] ?? []);
        if (count($ordered_word_ids) >= $minimum_sequence_length) {
            $available_sequence_count++;
        }
    }

    if (!$source_complete) {
        $available_sequence_count = 0;
    }

    return [
        'minimum_word_count' => 1,
        'minimum_sequence_count' => 1,
        'minimum_sequence_length' => $minimum_sequence_length,
        'pool_source' => 'lineup_deferred_count',
        'category_ids' => $visible_category_ids,
        'enabled_category_count' => count($visible_category_ids),
        'available_sequence_count' => $available_sequence_count,
        'available_sequence_count_is_exact' => $source_complete,
        'invalid_sequence_count' => $source_complete
            ? max(0, count($visible_category_ids) - $available_sequence_count)
            : 0,
        'launch_sequence_cap' => ll_tools_wordset_games_lineup_launch_sequence_cap(),
        'launch_sequence_count' => min($available_sequence_count, ll_tools_wordset_games_lineup_launch_sequence_cap()),
        'sequence_word_cap' => ll_tools_wordset_games_lineup_launch_word_cap(),
        'sequences' => [],
        'words' => [],
        'source_complete' => $source_complete,
        'retryable' => !$source_complete,
        'source_operation' => $source_operation,
        'reason_code' => !$source_complete
            ? 'source_incomplete'
            : ($available_sequence_count > 0 ? '' : 'lineup_not_configured'),
    ];
}

function ll_tools_wordset_games_filter_visible_candidate_word_ids(array $word_ids, int $wordset_id, array $category_ids): array {
    $wordset_id = max(0, $wordset_id);
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    $category_ids = array_values(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if ($wordset_id <= 0 || empty($word_ids) || empty($category_ids)) {
        return [];
    }

    $visible_lookup = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $query = new WP_Query([
            'post_type' => 'words',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'post__in' => $chunk,
            'no_found_rows' => true,
            'suppress_filters' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'tax_query' => [
                'relation' => 'AND',
                [
                    'taxonomy' => 'wordset',
                    'field' => 'term_id',
                    'terms' => [$wordset_id],
                ],
                [
                    'taxonomy' => 'word-category',
                    'field' => 'term_id',
                    'terms' => $category_ids,
                ],
            ],
        ]);

        foreach ((array) $query->posts as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id > 0) {
                $visible_lookup[$word_id] = true;
            }
        }
    }

    return array_values(array_map('intval', array_keys($visible_lookup)));
}

function ll_tools_wordset_games_query_speaking_mastered_word_id_batch(
    int $wordset_id,
    int $user_id,
    array $category_ids,
    int $limit,
    int $offset = 0
): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $user_id = max(0, $user_id);
    $category_ids = array_values(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    }));
    $limit = max(1, min(500, $limit));
    $offset = max(0, $offset);
    if ($wordset_id <= 0 || $user_id <= 0 || empty($category_ids) || !function_exists('ll_tools_user_progress_table_names')) {
        return [
            'row_count' => 0,
            'word_ids' => [],
        ];
    }

    $tables = ll_tools_user_progress_table_names();
    $table = isset($tables['words']) ? (string) $tables['words'] : '';
    if ($table === '') {
        return [
            'row_count' => 0,
            'word_ids' => [],
        ];
    }

    $stage_threshold = function_exists('ll_tools_user_progress_mastered_stage_threshold')
        ? ll_tools_user_progress_mastered_stage_threshold()
        : 5;
    $clean_threshold = function_exists('ll_tools_user_progress_mastered_clean_threshold')
        ? ll_tools_user_progress_mastered_clean_threshold()
        : 3;
    $category_placeholders = implode(',', array_fill(0, count($category_ids), '%d'));

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "
            SELECT DISTINCT
                progress.word_id,
                progress.total_coverage,
                progress.correct_clean,
                progress.correct_after_retry,
                progress.current_correct_streak,
                progress.mastery_unlocked,
                progress.incorrect,
                progress.lapse_count,
                progress.stage,
                progress.practice_required_recording_types,
                progress.practice_correct_recording_types,
                progress.updated_at,
                word_post.post_date
            FROM {$table} progress
            INNER JOIN {$wpdb->posts} word_post
                ON word_post.ID = progress.word_id
               AND word_post.post_type = %s
               AND word_post.post_status = %s
            INNER JOIN {$wpdb->term_relationships} wordset_rel
                ON wordset_rel.object_id = word_post.ID
            INNER JOIN {$wpdb->term_taxonomy} wordset_tt
                ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
               AND wordset_tt.taxonomy = %s
               AND wordset_tt.term_id = %d
            INNER JOIN {$wpdb->term_relationships} category_rel
                ON category_rel.object_id = word_post.ID
            INNER JOIN {$wpdb->term_taxonomy} category_tt
                ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id
               AND category_tt.taxonomy = %s
               AND category_tt.term_id IN ({$category_placeholders})
            WHERE progress.user_id = %d
              AND progress.wordset_id = %d
              AND (progress.mastery_unlocked = 1 OR (progress.stage >= %d AND progress.correct_clean >= %d))
              AND (progress.total_coverage > 0 OR progress.correct_clean > 0 OR progress.correct_after_retry > 0 OR progress.incorrect > 0)
            ORDER BY progress.updated_at DESC, word_post.post_date DESC, progress.word_id DESC
            LIMIT %d OFFSET %d
            ",
            array_merge([
                'words',
                'publish',
                'wordset',
                $wordset_id,
                'word-category',
            ], $category_ids, [
                $user_id,
                $wordset_id,
                $stage_threshold,
                $clean_threshold,
                $limit,
                $offset,
            ])
        ),
        ARRAY_A
    );
    $row_count = count((array) $rows);
    if (empty($rows)) {
        return [
            'row_count' => 0,
            'word_ids' => [],
        ];
    }

    $mastered_ids = [];
    foreach ((array) $rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $word_id = isset($row['word_id']) ? (int) $row['word_id'] : 0;
        if ($word_id <= 0) {
            continue;
        }

        $row['practice_required_recording_types_json'] = (string) ($row['practice_required_recording_types'] ?? '');
        $row['practice_correct_recording_types_json'] = (string) ($row['practice_correct_recording_types'] ?? '');
        $status = function_exists('ll_tools_user_progress_word_status')
            ? ll_tools_user_progress_word_status($row)
            : (!empty($row['mastery_unlocked']) ? 'mastered' : 'studied');
        if ($status === 'mastered') {
            $mastered_ids[] = $word_id;
        }
    }

    return [
        'row_count' => $row_count,
        'word_ids' => array_values(array_unique(array_filter(array_map('intval', $mastered_ids), static function (int $word_id): bool {
            return $word_id > 0;
        }))),
    ];
}

function ll_tools_wordset_games_query_speaking_mastered_word_ids(int $wordset_id, int $user_id, array $category_ids, int $limit = 0, int $offset = 0): array {
    $limit = max(0, $limit);
    if ($limit > 0) {
        $batch = ll_tools_wordset_games_query_speaking_mastered_word_id_batch($wordset_id, $user_id, $category_ids, $limit, $offset);
        return isset($batch['word_ids']) && is_array($batch['word_ids']) ? $batch['word_ids'] : [];
    }

    $word_ids = [];
    $batch_size = 500;
    $current_offset = 0;
    while (true) {
        $batch = ll_tools_wordset_games_query_speaking_mastered_word_id_batch(
            $wordset_id,
            $user_id,
            $category_ids,
            $batch_size,
            $current_offset
        );
        $row_count = max(0, (int) ($batch['row_count'] ?? 0));
        $batch_ids = isset($batch['word_ids']) && is_array($batch['word_ids']) ? $batch['word_ids'] : [];
        foreach ($batch_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id > 0) {
                $word_ids[$word_id] = $word_id;
            }
        }

        if ($row_count < $batch_size) {
            break;
        }
        $current_offset += $batch_size;
    }

    return array_values($word_ids);
}

function ll_tools_wordset_games_speaking_text_overflow_regex(int $max_word_count): string {
    $max_word_count = max(1, $max_word_count);
    return '([^[:space:][:punct:]]+[[:space:][:punct:]]+){' . $max_word_count . '}[^[:space:][:punct:]]+';
}

function ll_tools_wordset_games_build_speaking_eligible_sql_parts(
    int $wordset_id,
    int $user_id,
    array $category_ids,
    string $target_field
): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $user_id = max(0, $user_id);
    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    })));
    if ($wordset_id <= 0 || $user_id <= 0 || empty($category_ids) || !function_exists('ll_tools_user_progress_table_names')) {
        return [
            'sql' => '',
            'params' => [],
        ];
    }

    $tables = ll_tools_user_progress_table_names();
    $table = isset($tables['words']) ? (string) $tables['words'] : '';
    if ($table === '') {
        return [
            'sql' => '',
            'params' => [],
        ];
    }

    $target_field = function_exists('ll_tools_sanitize_wordset_speaking_game_target')
        ? ll_tools_sanitize_wordset_speaking_game_target($target_field)
        : sanitize_key($target_field);
    $stage_threshold = function_exists('ll_tools_user_progress_mastered_stage_threshold')
        ? ll_tools_user_progress_mastered_stage_threshold()
        : 5;
    $clean_threshold = function_exists('ll_tools_user_progress_mastered_clean_threshold')
        ? ll_tools_user_progress_mastered_clean_threshold()
        : 3;
    $hard_threshold = function_exists('ll_tools_user_progress_hard_difficulty_threshold')
        ? ll_tools_user_progress_hard_difficulty_threshold()
        : 4;
    $duration_meta_key = ll_tools_wordset_games_get_audio_duration_cache_meta_key();
    $isolation_term = get_term_by('slug', 'isolation', 'recording_type');
    $isolation_ttid = ($isolation_term instanceof WP_Term) ? (int) $isolation_term->term_taxonomy_id : 0;
    $category_placeholders = implode(',', array_fill(0, count($category_ids), '%d'));
    $difficulty_sql = "
        (
            (CAST(progress.incorrect AS SIGNED) * 3)
            + (CAST(progress.lapse_count AS SIGNED) * 2)
            + GREATEST(0, 2 - CAST(progress.stage AS SIGNED))
            - LEAST(4, CAST(progress.correct_clean AS SIGNED))
            - LEAST(2, CAST(progress.correct_after_retry AS SIGNED))
            - FLOOR((CAST(progress.current_correct_streak AS SIGNED) * (CAST(progress.current_correct_streak AS SIGNED) + 1)) / 2)
        )
    ";
    $target_sql = $target_field === 'recording_ipa'
        ? "AND TRIM(COALESCE(ipa_meta.meta_value, '')) <> ''"
        : "AND TRIM(COALESCE(text_meta.meta_value, '')) <> ''
           AND TRIM(COALESCE(text_meta.meta_value, '')) NOT REGEXP %s";
    $target_params = $target_field === 'recording_ipa'
        ? []
        : [ll_tools_wordset_games_speaking_text_overflow_regex(ll_tools_wordset_games_speaking_isolation_max_word_count())];

    $sql = "
        FROM {$table} progress
        INNER JOIN {$wpdb->posts} word_post
            ON word_post.ID = progress.word_id
           AND word_post.post_type = %s
           AND word_post.post_status = %s
        INNER JOIN {$wpdb->term_relationships} wordset_rel
            ON wordset_rel.object_id = word_post.ID
        INNER JOIN {$wpdb->term_taxonomy} wordset_tt
            ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
           AND wordset_tt.taxonomy = %s
           AND wordset_tt.term_id = %d
        INNER JOIN {$wpdb->term_relationships} category_rel
            ON category_rel.object_id = word_post.ID
        INNER JOIN {$wpdb->term_taxonomy} category_tt
            ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id
           AND category_tt.taxonomy = %s
           AND category_tt.term_id IN ({$category_placeholders})
        WHERE progress.user_id = %d
          AND progress.wordset_id = %d
          AND (progress.total_coverage > 0 OR progress.correct_clean > 0 OR progress.correct_after_retry > 0 OR progress.incorrect > 0)
          AND (
              progress.mastery_unlocked = 1
              OR (
                  progress.stage >= %d
                  AND progress.correct_clean >= %d
                  AND (
                      progress.practice_required_recording_types IS NULL
                      OR progress.practice_required_recording_types = ''
                      OR progress.practice_required_recording_types = progress.practice_correct_recording_types
                  )
              )
          )
          AND {$difficulty_sql} < %d
          AND EXISTS (
              SELECT 1
              FROM {$wpdb->posts} audio_post
              LEFT JOIN {$wpdb->term_relationships} recording_type_rel
                  ON recording_type_rel.object_id = audio_post.ID
                 AND recording_type_rel.term_taxonomy_id = %d
              LEFT JOIN {$wpdb->postmeta} type_meta
                  ON type_meta.post_id = audio_post.ID
                 AND type_meta.meta_key = %s
              INNER JOIN {$wpdb->postmeta} path_meta
                  ON path_meta.post_id = audio_post.ID
                 AND path_meta.meta_key = %s
                 AND path_meta.meta_value <> ''
              LEFT JOIN {$wpdb->postmeta} text_meta
                  ON text_meta.post_id = audio_post.ID
                 AND text_meta.meta_key = %s
              LEFT JOIN {$wpdb->postmeta} ipa_meta
                  ON ipa_meta.post_id = audio_post.ID
                 AND ipa_meta.meta_key = %s
              LEFT JOIN {$wpdb->postmeta} duration_meta
                  ON duration_meta.post_id = audio_post.ID
                 AND duration_meta.meta_key = %s
              WHERE audio_post.post_parent = progress.word_id
                AND audio_post.post_type = %s
                AND audio_post.post_status = %s
                AND (recording_type_rel.object_id IS NOT NULL OR LOWER(TRIM(type_meta.meta_value)) = %s)
                AND (
                    duration_meta.meta_value IS NULL
                    OR duration_meta.meta_value = ''
                    OR CAST(duration_meta.meta_value AS DECIMAL(10,3)) <= %f
                )
                {$target_sql}
              LIMIT 1
          )
    ";

    $params = array_merge([
        'words',
        'publish',
        'wordset',
        $wordset_id,
        'word-category',
    ], $category_ids, [
        $user_id,
        $wordset_id,
        $stage_threshold,
        $clean_threshold,
        $hard_threshold,
        $isolation_ttid,
        'recording_type',
        'audio_file_path',
        'recording_text',
        'recording_ipa',
        $duration_meta_key,
        'word_audio',
        'publish',
        'isolation',
        ll_tools_wordset_games_speaking_isolation_max_duration_seconds(),
    ], $target_params);

    return [
        'sql' => $sql,
        'params' => $params,
    ];
}

function ll_tools_wordset_games_count_speaking_eligible_word_ids(int $wordset_id, int $user_id, array $category_ids, string $target_field): int {
    global $wpdb;

    $parts = ll_tools_wordset_games_build_speaking_eligible_sql_parts($wordset_id, $user_id, $category_ids, $target_field);
    $sql = isset($parts['sql']) ? (string) $parts['sql'] : '';
    $params = isset($parts['params']) && is_array($parts['params']) ? $parts['params'] : [];
    if ($sql === '' || empty($params)) {
        return 0;
    }

    return max(0, (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT progress.word_id) {$sql}",
        $params
    )));
}

function ll_tools_wordset_games_speaking_can_use_sql_eligibility(string $target_field): bool {
    $target_field = function_exists('ll_tools_sanitize_wordset_speaking_game_target')
        ? ll_tools_sanitize_wordset_speaking_game_target($target_field)
        : sanitize_key($target_field);

    if ($target_field !== 'recording_ipa') {
        return false;
    }

    return !has_filter('ll_tools_user_progress_streak_difficulty_relief');
}

function ll_tools_wordset_games_has_ambiguous_speaking_mastery_rows(int $wordset_id, int $user_id): bool {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $user_id = max(0, $user_id);
    if ($wordset_id <= 0 || $user_id <= 0 || !function_exists('ll_tools_user_progress_table_names')) {
        return false;
    }

    $tables = ll_tools_user_progress_table_names();
    $table = isset($tables['words']) ? (string) $tables['words'] : '';
    if ($table === '') {
        return false;
    }

    $stage_threshold = function_exists('ll_tools_user_progress_mastered_stage_threshold')
        ? ll_tools_user_progress_mastered_stage_threshold()
        : 5;
    $clean_threshold = function_exists('ll_tools_user_progress_mastered_clean_threshold')
        ? ll_tools_user_progress_mastered_clean_threshold()
        : 3;

    $found = $wpdb->get_var($wpdb->prepare(
        "
        SELECT 1
        FROM {$table}
        WHERE user_id = %d
          AND wordset_id = %d
          AND mastery_unlocked = 0
          AND stage >= %d
          AND correct_clean >= %d
          AND (practice_required_recording_types IS NULL OR practice_required_recording_types = '')
          AND practice_correct_recording_types IS NOT NULL
          AND practice_correct_recording_types <> ''
        LIMIT 1
        ",
        $user_id,
        $wordset_id,
        $stage_threshold,
        $clean_threshold
    ));

    return $found !== null;
}

function ll_tools_wordset_games_query_speaking_eligible_word_ids(
    int $wordset_id,
    int $user_id,
    array $category_ids,
    string $target_field,
    int $limit = 0,
    int $offset = 0
): array {
    global $wpdb;

    $parts = ll_tools_wordset_games_build_speaking_eligible_sql_parts($wordset_id, $user_id, $category_ids, $target_field);
    $sql = isset($parts['sql']) ? (string) $parts['sql'] : '';
    $params = isset($parts['params']) && is_array($parts['params']) ? $parts['params'] : [];
    if ($sql === '' || empty($params)) {
        return [];
    }

    $limit = max(0, $limit);
    $offset = max(0, $offset);
    $limit_sql = '';
    if ($limit > 0) {
        $limit_sql = ' LIMIT %d OFFSET %d';
        $params[] = $limit;
        $params[] = $offset;
    }

    $rows = $wpdb->get_col($wpdb->prepare(
        "
        SELECT DISTINCT progress.word_id
        {$sql}
        ORDER BY progress.updated_at DESC, word_post.post_date DESC, progress.word_id DESC
        {$limit_sql}
        ",
        $params
    ));

    return array_values(array_unique(array_filter(array_map('intval', (array) $rows), static function (int $word_id): bool {
        return $word_id > 0;
    })));
}

function ll_tools_wordset_games_filter_supported_image_word_ids(array $word_ids): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    if (!function_exists('ll_tools_get_word_effective_image_presence_map')) {
        return $word_ids;
    }

    $has_image_by_word = ll_tools_get_word_effective_image_presence_map($word_ids);
    $supported_image_word_lookup = ll_tools_wordset_games_supported_image_word_lookup($word_ids, $has_image_by_word);

    return array_values(array_filter($word_ids, static function (int $word_id) use ($supported_image_word_lookup): bool {
        return !empty($supported_image_word_lookup[$word_id]);
    }));
}

function ll_tools_wordset_games_collect_speaking_eligible_word_ids(
    int $wordset_id,
    int $user_id,
    array $category_ids,
    string $target_field,
    bool $require_image,
    int $candidate_limit = 0
): array {
    $candidate_limit = max(0, $candidate_limit);
    if (
        !ll_tools_wordset_games_speaking_can_use_sql_eligibility($target_field)
        || ll_tools_wordset_games_has_ambiguous_speaking_mastery_rows($wordset_id, $user_id)
    ) {
        $available_count = 0;
        $candidate_ids = [];
        $counted_lookup = [];
        $candidate_lookup = [];
        $offset = 0;
        $batch_size = max(50, min(500, $candidate_limit > 0 ? $candidate_limit * 4 : 250));
        while (true) {
            $batch = ll_tools_wordset_games_query_speaking_mastered_word_id_batch(
                $wordset_id,
                $user_id,
                $category_ids,
                $batch_size,
                $offset
            );
            $row_count = max(0, (int) ($batch['row_count'] ?? 0));
            $mastered_ids = isset($batch['word_ids']) && is_array($batch['word_ids'])
                ? array_values(array_filter(array_map('intval', $batch['word_ids']), static function (int $word_id): bool {
                    return $word_id > 0;
                }))
                : [];
            if (!empty($mastered_ids)) {
                if ($require_image) {
                    $mastered_ids = ll_tools_wordset_games_filter_supported_image_word_ids($mastered_ids);
                }
                $eligible_ids = ll_tools_wordset_games_word_ids_with_speaking_isolation_audio($mastered_ids, $target_field);
                foreach ($eligible_ids as $word_id) {
                    $word_id = (int) $word_id;
                    if ($word_id <= 0 || isset($counted_lookup[$word_id])) {
                        continue;
                    }

                    $available_count++;
                    $counted_lookup[$word_id] = true;
                    if ($candidate_limit > 0 && count($candidate_ids) < $candidate_limit && !isset($candidate_lookup[$word_id])) {
                        $candidate_ids[] = $word_id;
                        $candidate_lookup[$word_id] = true;
                    }
                }
            }

            if ($row_count < $batch_size) {
                break;
            }
            $offset += $batch_size;
        }

        return [
            'available_word_count' => $available_count,
            'candidate_word_ids' => $candidate_ids,
        ];
    }

    if (!$require_image) {
        $available_count = ll_tools_wordset_games_count_speaking_eligible_word_ids($wordset_id, $user_id, $category_ids, $target_field);
        $candidate_ids = $candidate_limit > 0
            ? ll_tools_wordset_games_query_speaking_eligible_word_ids($wordset_id, $user_id, $category_ids, $target_field, $candidate_limit, 0)
            : [];

        return [
            'available_word_count' => $available_count,
            'candidate_word_ids' => $candidate_ids,
        ];
    }

    $available_count = 0;
    $candidate_ids = [];
    $offset = 0;
    $batch_size = max(50, min(500, $candidate_limit > 0 ? $candidate_limit * 4 : 250));
    while (true) {
        $batch_ids = ll_tools_wordset_games_query_speaking_eligible_word_ids(
            $wordset_id,
            $user_id,
            $category_ids,
            $target_field,
            $batch_size,
            $offset
        );
        if (empty($batch_ids)) {
            break;
        }

        $supported_ids = ll_tools_wordset_games_filter_supported_image_word_ids($batch_ids);
        $available_count += count($supported_ids);
        if ($candidate_limit > 0 && count($candidate_ids) < $candidate_limit) {
            foreach ($supported_ids as $word_id) {
                if (count($candidate_ids) >= $candidate_limit) {
                    break;
                }
                $candidate_ids[] = (int) $word_id;
            }
        }

        if (count($batch_ids) < $batch_size) {
            break;
        }
        $offset += $batch_size;
    }

    return [
        'available_word_count' => $available_count,
        'candidate_word_ids' => $candidate_ids,
    ];
}

function ll_tools_wordset_games_word_ids_with_speaking_isolation_audio(array $word_ids, string $target_field): array {
    global $wpdb;

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $target_field = function_exists('ll_tools_sanitize_wordset_speaking_game_target')
        ? ll_tools_sanitize_wordset_speaking_game_target($target_field)
        : sanitize_key($target_field);
    $duration_meta_key = ll_tools_wordset_games_get_audio_duration_cache_meta_key();
    $isolation_term = get_term_by('slug', 'isolation', 'recording_type');
    $isolation_ttid = ($isolation_term instanceof WP_Term) ? (int) $isolation_term->term_taxonomy_id : 0;

    $eligible_lookup = [];
    $checked_lookup = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $sql = $wpdb->prepare(
            "
            SELECT p.ID, p.post_parent, path.meta_value AS audio_path,
                   text_meta.meta_value AS recording_text,
                   ipa_meta.meta_value AS recording_ipa,
                   duration_meta.meta_value AS duration_seconds
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->term_relationships} tr
                ON tr.object_id = p.ID
               AND tr.term_taxonomy_id = %d
            LEFT JOIN {$wpdb->postmeta} type_meta
                ON type_meta.post_id = p.ID
               AND type_meta.meta_key = %s
            INNER JOIN {$wpdb->postmeta} path
                ON path.post_id = p.ID
               AND path.meta_key = %s
               AND path.meta_value <> ''
            LEFT JOIN {$wpdb->postmeta} text_meta
                ON text_meta.post_id = p.ID
               AND text_meta.meta_key = %s
            LEFT JOIN {$wpdb->postmeta} ipa_meta
                ON ipa_meta.post_id = p.ID
               AND ipa_meta.meta_key = %s
            LEFT JOIN {$wpdb->postmeta} duration_meta
                ON duration_meta.post_id = p.ID
               AND duration_meta.meta_key = %s
            WHERE p.post_type = %s
              AND p.post_status = %s
              AND (tr.object_id IS NOT NULL OR LOWER(TRIM(type_meta.meta_value)) = %s)
              AND p.post_parent IN ({$placeholders})
            ORDER BY p.post_parent ASC, p.post_date DESC, p.ID DESC
            ",
            array_merge([
                $isolation_ttid,
                'recording_type',
                'audio_file_path',
                'recording_text',
                'recording_ipa',
                $duration_meta_key,
                'word_audio',
                'publish',
                'isolation',
            ], $chunk)
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        foreach ((array) $rows as $row) {
            $word_id = isset($row['post_parent']) ? (int) $row['post_parent'] : 0;
            if ($word_id <= 0 || isset($checked_lookup[$word_id])) {
                continue;
            }

            $recording_text = trim((string) ($row['recording_text'] ?? ''));
            if ($recording_text !== '' && function_exists('ll_tools_trim_isolation_transcript')) {
                $recording_text = ll_tools_trim_isolation_transcript($recording_text);
            }
            $recording_ipa = trim((string) ($row['recording_ipa'] ?? ''));

            if (
                $target_field !== 'recording_ipa'
                && $recording_text !== ''
                && ll_tools_wordset_games_count_isolation_words($recording_text) > ll_tools_wordset_games_speaking_isolation_max_word_count()
            ) {
                continue;
            }

            $duration = isset($row['duration_seconds']) && is_numeric($row['duration_seconds'])
                ? (float) $row['duration_seconds']
                : null;
            if ($duration !== null && $duration > ll_tools_wordset_games_speaking_isolation_max_duration_seconds()) {
                continue;
            }

            $checked_lookup[$word_id] = true;
            if ($target_field === 'recording_ipa' && $recording_ipa === '') {
                continue;
            }
            if ($target_field === 'recording_text' && $recording_text === '') {
                continue;
            }

            $eligible_lookup[$word_id] = true;
        }
    }

    return array_values(array_map('intval', array_keys($eligible_lookup)));
}

function ll_tools_wordset_games_build_speaking_deferred_count_pool(
    int $wordset_id,
    int $user_id = 0,
    string $game_slug = 'speaking-practice',
    bool $require_image = false,
    int $launch_word_cap = 0
): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $minimum_word_count = ll_tools_wordset_games_min_word_count();
    $disabled = [
        'minimum_word_count' => $minimum_word_count,
        'pool_source' => 'speaking_deferred_count',
        'category_ids' => [],
        'available_word_count' => 0,
        'words' => [],
        'target_field' => '',
        'target_label' => '',
        'enabled' => false,
        'reason_code' => 'invalid_wordset',
        'provider' => '',
        'provider_label' => '',
        'service_enabled' => false,
        'local_endpoint' => '',
    ];
    if ($wordset_id <= 0) {
        return $disabled;
    }

    $config = function_exists('ll_tools_get_wordset_speaking_game_config')
        ? ll_tools_get_wordset_speaking_game_config([$wordset_id], true)
        : [
            'enabled' => false,
            'provider' => '',
            'provider_label' => '',
            'uses_local_browser' => false,
            'local_endpoint' => '',
            'service_enabled' => false,
            'target' => 'recording_text',
            'target_label' => __('Written text', 'll-tools-text-domain'),
        ];
    $target_field = function_exists('ll_tools_sanitize_wordset_speaking_game_target')
        ? ll_tools_sanitize_wordset_speaking_game_target((string) ($config['target'] ?? 'recording_text'))
        : sanitize_key((string) ($config['target'] ?? 'recording_text'));
    $target_label = (string) ($config['target_label'] ?? __('Written text', 'll-tools-text-domain'));
    $base = array_merge($disabled, [
        'target_field' => $target_field,
        'target_label' => $target_label,
        'provider' => (string) ($config['provider'] ?? ''),
        'provider_label' => (string) ($config['provider_label'] ?? ''),
        'service_enabled' => !empty($config['service_enabled']),
        'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($config['provider'] ?? ''), (string) ($config['local_endpoint'] ?? '')),
    ]);

    if (function_exists('ll_tools_user_can_access_wordset_speaking_games') && !ll_tools_user_can_access_wordset_speaking_games($wordset_id, $uid)) {
        $base['pool_source'] = 'access_restricted';
        $base['reason_code'] = 'speaking_access_restricted';
        return $base;
    }
    if (empty($config['enabled'])) {
        $base['pool_source'] = 'stt_disabled';
        $base['reason_code'] = 'stt_not_enabled';
        return $base;
    }
    if (empty($config['service_enabled'])) {
        $base['pool_source'] = 'speaking_service_disabled';
        $base['enabled'] = true;
        $base['reason_code'] = 'speaking_service_unavailable';
        return $base;
    }

    $visible_category_ids = ll_tools_wordset_games_visible_category_ids($wordset_id, $uid, $game_slug);
    $candidate_limit = $launch_word_cap > 0 ? max($minimum_word_count, $launch_word_cap) : 0;
    $eligible_pool = ll_tools_wordset_games_collect_speaking_eligible_word_ids(
        $wordset_id,
        $uid,
        $visible_category_ids,
        $target_field,
        $require_image,
        $candidate_limit
    );
    $available_count = max(0, (int) ($eligible_pool['available_word_count'] ?? 0));
    $candidate_ids = isset($eligible_pool['candidate_word_ids']) && is_array($eligible_pool['candidate_word_ids'])
        ? array_values(array_filter(array_map('intval', $eligible_pool['candidate_word_ids']), static function (int $word_id): bool {
            return $word_id > 0;
        }))
        : [];
    $launch_candidate_words = [];
    $launch_candidate_word_ids = [];
    if ($launch_word_cap > 0 && !empty($candidate_ids)) {
        $word_category_ids_map = function_exists('ll_tools_get_object_term_ids_map')
            ? ll_tools_get_object_term_ids_map($candidate_ids, 'word-category')
            : [];
        $visible_category_lookup = array_fill_keys($visible_category_ids, true);
        $candidate_words = [];
        foreach ($candidate_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0) {
                continue;
            }

            $raw_category_ids = isset($word_category_ids_map[$word_id]) && is_array($word_category_ids_map[$word_id])
                ? $word_category_ids_map[$word_id]
                : wp_get_object_terms($word_id, 'word-category', ['fields' => 'ids']);
            if (is_wp_error($raw_category_ids)) {
                $raw_category_ids = [];
            }
            $word_category_ids = array_values(array_filter(array_map('intval', (array) $raw_category_ids), static function (int $category_id) use ($visible_category_lookup): bool {
                return $category_id > 0 && !empty($visible_category_lookup[$category_id]);
            }));
            if (empty($word_category_ids)) {
                continue;
            }

            $candidate_words[] = [
                'id' => $word_id,
                'category_id' => (int) reset($word_category_ids),
                'category_ids' => $word_category_ids,
                'progress_status' => 'mastered',
            ];
        }

        $launch_candidate_words = ll_tools_wordset_games_limit_launch_words($candidate_words, $launch_word_cap);
        $launch_candidate_word_ids = array_values(array_filter(array_map(static function ($word): int {
            return is_array($word) ? (int) ($word['id'] ?? 0) : 0;
        }, $launch_candidate_words), static function (int $word_id): bool {
            return $word_id > 0;
        }));
    }

    return array_merge($base, [
        'pool_source' => $require_image ? 'speaking_stack_deferred_count' : 'speaking_deferred_count',
        'category_ids' => $visible_category_ids,
        'available_word_count' => $available_count,
        'launch_candidate_words' => $launch_candidate_words,
        'launch_candidate_word_ids' => $launch_candidate_word_ids,
        'enabled' => true,
        'launchable' => $available_count >= $minimum_word_count,
        'reason_code' => $available_count >= $minimum_word_count ? '' : 'not_enough_learned_words',
    ]);
}

function ll_tools_wordset_games_defer_catalog_entry_payload(array $entry, bool $include_payload): array {
    if ($include_payload) {
        return $entry;
    }

    $entry['payload_deferred'] = true;
    if (array_key_exists('words', $entry)) {
        $entry['words'] = [];
    }
    if (array_key_exists('sequences', $entry)) {
        $entry['sequences'] = [];
    }

    return $entry;
}

function ll_tools_wordset_games_build_catalog(int $wordset_id, int $user_id = 0, bool $include_payload = true): array {
    $catalog = ll_tools_wordset_games_base_catalog();
    if ($include_payload) {
        $space_source_pool = ll_tools_wordset_games_build_practice_source_pool($wordset_id, $user_id, 'space-shooter');
        $space_shooter = ll_tools_wordset_games_finalize_pool(
            $space_source_pool,
            'space-shooter',
            ll_tools_wordset_games_space_shooter_launch_word_cap()
        );

        $space_category_ids = ll_tools_wordset_games_pool_category_ids($space_source_pool);
        $bubble_category_ids = ll_tools_wordset_games_visible_category_ids($wordset_id, $user_id, 'bubble-pop');
        $bubble_source_pool = ($bubble_category_ids === $space_category_ids)
            ? $space_source_pool
            : ll_tools_wordset_games_build_practice_source_pool($wordset_id, $user_id, 'bubble-pop');
        $bubble_pop = ll_tools_wordset_games_finalize_pool(
            $bubble_source_pool,
            'bubble-pop',
            ll_tools_wordset_games_bubble_pop_launch_word_cap()
        );
    } else {
        $space_source_pool = ll_tools_wordset_games_build_practice_deferred_count_pool($wordset_id, $user_id, 'space-shooter');
        $space_shooter = ll_tools_wordset_games_finalize_deferred_count_pool(
            $space_source_pool,
            'space-shooter',
            ll_tools_wordset_games_space_shooter_launch_word_cap()
        );

        $space_category_ids = ll_tools_wordset_games_pool_category_ids($space_source_pool);
        $bubble_category_ids = ll_tools_wordset_games_visible_category_ids($wordset_id, $user_id, 'bubble-pop');
        $bubble_source_pool = ($bubble_category_ids === $space_category_ids)
            ? $space_source_pool
            : ll_tools_wordset_games_build_practice_deferred_count_pool($wordset_id, $user_id, 'bubble-pop');
        $bubble_pop = ll_tools_wordset_games_finalize_deferred_count_pool(
            $bubble_source_pool,
            'bubble-pop',
            ll_tools_wordset_games_bubble_pop_launch_word_cap()
        );
    }
    $minimum = (int) ($space_shooter['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
    $available = (int) ($space_shooter['available_word_count'] ?? 0);

    $catalog['space-shooter'] = ll_tools_wordset_games_defer_catalog_entry_payload(array_merge($catalog['space-shooter'], [
        'minimum_word_count' => $minimum,
        'available_word_count' => $available,
        'launch_word_cap' => (int) ($space_shooter['launch_word_cap'] ?? ll_tools_wordset_games_space_shooter_launch_word_cap()),
        'launch_word_count' => (int) ($space_shooter['launch_word_count'] ?? 0),
        'launchable' => !empty($space_shooter['launchable']),
        'reason_code' => $available >= $minimum ? '' : 'not_enough_words',
        'category_ids' => isset($space_shooter['category_ids']) && is_array($space_shooter['category_ids']) ? $space_shooter['category_ids'] : [],
        'words' => isset($space_shooter['words']) && is_array($space_shooter['words']) ? $space_shooter['words'] : [],
    ]), $include_payload);

    $bubble_minimum = (int) ($bubble_pop['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
    $bubble_available = (int) ($bubble_pop['available_word_count'] ?? 0);
    $catalog['bubble-pop'] = ll_tools_wordset_games_defer_catalog_entry_payload(array_merge($catalog['bubble-pop'], [
        'minimum_word_count' => $bubble_minimum,
        'available_word_count' => $bubble_available,
        'launch_word_cap' => (int) ($bubble_pop['launch_word_cap'] ?? ll_tools_wordset_games_bubble_pop_launch_word_cap()),
        'launch_word_count' => (int) ($bubble_pop['launch_word_count'] ?? 0),
        'launchable' => !empty($bubble_pop['launchable']),
        'reason_code' => $bubble_available >= $bubble_minimum ? '' : 'not_enough_words',
        'category_ids' => isset($bubble_pop['category_ids']) && is_array($bubble_pop['category_ids']) ? $bubble_pop['category_ids'] : [],
        'words' => isset($bubble_pop['words']) && is_array($bubble_pop['words']) ? $bubble_pop['words'] : [],
    ]), $include_payload);

    $unscramble_pool = $include_payload
        ? ll_tools_wordset_games_build_unscramble_pool($wordset_id, $user_id)
        : ll_tools_wordset_games_build_unscramble_deferred_count_pool($wordset_id, $user_id);
    $unscramble_minimum = (int) ($unscramble_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
    $unscramble_available = (int) ($unscramble_pool['available_word_count'] ?? 0);
    if ($unscramble_available > 0) {
        $catalog['unscramble'] = ll_tools_wordset_games_defer_catalog_entry_payload([
            'slug' => 'unscramble',
            'title' => __('Unscramble', 'll-tools-text-domain'),
            'description' => __('See the clue. Put the letters back in order.', 'll-tools-text-domain'),
            'minimum_word_count' => $unscramble_minimum,
            'available_word_count' => $unscramble_available,
            'minimum_tile_count' => ll_tools_wordset_games_unscramble_min_tile_count(),
            'maximum_tile_count' => ll_tools_wordset_games_unscramble_max_tile_count(),
            'maximum_unit_count' => ll_tools_wordset_games_unscramble_max_unit_count(),
            'launch_word_cap' => (int) ($unscramble_pool['launch_word_cap'] ?? ll_tools_wordset_games_unscramble_launch_word_cap()),
            'launch_word_count' => (int) ($unscramble_pool['launch_word_count'] ?? 0),
            'launchable' => $unscramble_available >= $unscramble_minimum,
            'reason_code' => $unscramble_available >= $unscramble_minimum ? '' : 'not_enough_words',
            'category_ids' => isset($unscramble_pool['category_ids']) && is_array($unscramble_pool['category_ids']) ? $unscramble_pool['category_ids'] : [],
            'words' => isset($unscramble_pool['words']) && is_array($unscramble_pool['words']) ? $unscramble_pool['words'] : [],
        ], $include_payload);
    }

    $lineup_pool = $include_payload
        ? ll_tools_wordset_games_build_lineup_pool($wordset_id, $user_id)
        : ll_tools_wordset_games_build_lineup_deferred_count_pool($wordset_id, $user_id);
    $lineup_enabled_category_count = (int) ($lineup_pool['enabled_category_count'] ?? 0);
    $lineup_available_sequence_count = (int) ($lineup_pool['available_sequence_count'] ?? 0);
    $lineup_source_complete = !array_key_exists('source_complete', $lineup_pool)
        || !empty($lineup_pool['source_complete']);
    if (!$lineup_source_complete || $lineup_enabled_category_count > 0 || $lineup_available_sequence_count > 0) {
        $catalog['line-up'] = ll_tools_wordset_games_defer_catalog_entry_payload([
            'slug' => 'line-up',
            'title' => __('Line Up', 'll-tools-text-domain'),
            'description' => __('Put the cards in the correct order.', 'll-tools-text-domain'),
            'minimum_word_count' => 1,
            'minimum_sequence_count' => 1,
            'minimum_sequence_length' => (int) ($lineup_pool['minimum_sequence_length'] ?? ll_tools_wordset_games_lineup_min_sequence_length()),
            'available_word_count' => $lineup_available_sequence_count,
            'available_sequence_count' => $lineup_available_sequence_count,
            'available_sequence_count_is_exact' => $lineup_source_complete
                && !empty($lineup_pool['available_sequence_count_is_exact']),
            'enabled_category_count' => $lineup_enabled_category_count,
            'launch_word_cap' => (int) ($lineup_pool['launch_sequence_cap'] ?? ll_tools_wordset_games_lineup_launch_sequence_cap()),
            'launch_sequence_cap' => (int) ($lineup_pool['launch_sequence_cap'] ?? ll_tools_wordset_games_lineup_launch_sequence_cap()),
            'launch_word_count' => (int) ($lineup_pool['launch_sequence_count'] ?? 0),
            'launch_sequence_count' => (int) ($lineup_pool['launch_sequence_count'] ?? 0),
            'sequence_word_cap' => (int) ($lineup_pool['sequence_word_cap'] ?? ll_tools_wordset_games_lineup_launch_word_cap()),
            'launchable' => $lineup_source_complete && $lineup_available_sequence_count > 0,
            'source_complete' => $lineup_source_complete,
            'retryable' => !$lineup_source_complete && !empty($lineup_pool['retryable']),
            'source_operation' => sanitize_key((string) ($lineup_pool['source_operation'] ?? '')),
            'reason_code' => $lineup_source_complete && $lineup_available_sequence_count > 0
                ? ''
                : (string) ($lineup_pool['reason_code'] ?? 'lineup_not_configured'),
            'category_ids' => isset($lineup_pool['category_ids']) && is_array($lineup_pool['category_ids']) ? $lineup_pool['category_ids'] : [],
            'sequences' => isset($lineup_pool['sequences']) && is_array($lineup_pool['sequences']) ? $lineup_pool['sequences'] : [],
        ], $include_payload);
    }

    $speaking_pool = $include_payload
        ? ll_tools_wordset_games_build_speaking_launch_pool($wordset_id, $user_id, 'speaking-practice', false)
        : ll_tools_wordset_games_build_speaking_deferred_count_pool($wordset_id, $user_id, 'speaking-practice', false);
    $speaking_minimum = (int) ($speaking_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
    $speaking_words = isset($speaking_pool['words']) && is_array($speaking_pool['words']) ? $speaking_pool['words'] : [];
    $speaking_available = $include_payload
        ? (int) ($speaking_pool['available_word_count'] ?? count((array) $speaking_words))
        : (int) ($speaking_pool['available_word_count'] ?? 0);
    $speaking_launch_cap = (int) ($speaking_pool['launch_word_cap'] ?? ll_tools_wordset_games_speaking_practice_launch_word_cap());
    $speaking_launch_words = $include_payload
        ? $speaking_words
        : [];
    $speaking_launch_count = $include_payload
        ? (int) ($speaking_pool['launch_word_count'] ?? count($speaking_launch_words))
        : min($speaking_available, $speaking_launch_cap);
    $speaking_enabled = !empty($speaking_pool['enabled']) && !empty($speaking_pool['service_enabled']);
    if ($speaking_enabled) {
        $catalog['speaking-practice'] = ll_tools_wordset_games_defer_catalog_entry_payload([
            'slug' => 'speaking-practice',
            'title' => __('Speaking Practice', 'll-tools-text-domain'),
            'description' => __('Say the word aloud. Compare what you said to the target text.', 'll-tools-text-domain'),
            'minimum_word_count' => $speaking_minimum,
            'available_word_count' => $speaking_available,
            'launch_word_cap' => $speaking_launch_cap,
            'launch_word_count' => $speaking_launch_count,
            'launchable' => $speaking_available >= $speaking_minimum,
            'reason_code' => $speaking_available >= $speaking_minimum
                ? ''
                : (!empty($speaking_pool['reason_code']) ? (string) ($speaking_pool['reason_code']) : 'not_enough_learned_words'),
            'category_ids' => isset($speaking_pool['category_ids']) && is_array($speaking_pool['category_ids']) ? $speaking_pool['category_ids'] : [],
            'words' => $speaking_launch_words,
            'target_field' => (string) ($speaking_pool['target_field'] ?? ''),
            'target_label' => (string) ($speaking_pool['target_label'] ?? ''),
            'provider' => (string) ($speaking_pool['provider'] ?? ''),
            'provider_label' => (string) ($speaking_pool['provider_label'] ?? ''),
            'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($speaking_pool['provider'] ?? ''), (string) ($speaking_pool['local_endpoint'] ?? '')),
        ], $include_payload);
    }

    $speaking_stack_pool = $include_payload
        ? ll_tools_wordset_games_build_speaking_launch_pool($wordset_id, $user_id, 'speaking-stack', true)
        : ll_tools_wordset_games_build_speaking_deferred_count_pool($wordset_id, $user_id, 'speaking-stack', true);
    $speaking_stack_minimum = (int) ($speaking_stack_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
    $speaking_stack_words = isset($speaking_stack_pool['words']) && is_array($speaking_stack_pool['words']) ? $speaking_stack_pool['words'] : [];
    $speaking_stack_available = $include_payload
        ? (int) ($speaking_stack_pool['available_word_count'] ?? count((array) $speaking_stack_words))
        : (int) ($speaking_stack_pool['available_word_count'] ?? 0);
    $speaking_stack_launch_cap = (int) ($speaking_stack_pool['launch_word_cap'] ?? ll_tools_wordset_games_speaking_stack_launch_word_cap());
    $speaking_stack_launch_words = $include_payload
        ? $speaking_stack_words
        : [];
    $speaking_stack_launch_count = $include_payload
        ? (int) ($speaking_stack_pool['launch_word_count'] ?? count($speaking_stack_launch_words))
        : min($speaking_stack_available, $speaking_stack_launch_cap);
    $speaking_stack_enabled = !empty($speaking_stack_pool['enabled']) && !empty($speaking_stack_pool['service_enabled']);
    if ($speaking_stack_enabled) {
        $catalog['speaking-stack'] = ll_tools_wordset_games_defer_catalog_entry_payload([
            'slug' => 'speaking-stack',
            'title' => __('Word Stack', 'll-tools-text-domain'),
            'description' => __('Say the picture before the stack reaches the top.', 'll-tools-text-domain'),
            'minimum_word_count' => $speaking_stack_minimum,
            'available_word_count' => $speaking_stack_available,
            'launch_word_cap' => $speaking_stack_launch_cap,
            'launch_word_count' => $speaking_stack_launch_count,
            'launchable' => $speaking_stack_available >= $speaking_stack_minimum,
            'reason_code' => $speaking_stack_available >= $speaking_stack_minimum
                ? ''
                : (!empty($speaking_stack_pool['reason_code']) ? (string) ($speaking_stack_pool['reason_code']) : 'not_enough_learned_words'),
            'category_ids' => isset($speaking_stack_pool['category_ids']) && is_array($speaking_stack_pool['category_ids']) ? $speaking_stack_pool['category_ids'] : [],
            'words' => $speaking_stack_launch_words,
            'target_field' => (string) ($speaking_stack_pool['target_field'] ?? ''),
            'target_label' => (string) ($speaking_stack_pool['target_label'] ?? ''),
            'provider' => (string) ($speaking_stack_pool['provider'] ?? ''),
            'provider_label' => (string) ($speaking_stack_pool['provider_label'] ?? ''),
            'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($speaking_stack_pool['provider'] ?? ''), (string) ($speaking_stack_pool['local_endpoint'] ?? '')),
        ], $include_payload);
    }

    return $catalog;
}

function ll_tools_wordset_games_strip_speaking_stress_marks(string $text): string {
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    $text = str_replace(["\u{02C8}", "\u{02CC}", "'", '’'], '', $text);
    $text = preg_replace('/\s+/u', ' ', $text);

    return trim((string) $text);
}

function ll_tools_wordset_games_normalize_text_language_code(string $raw): string {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }

    if (function_exists('ll_tools_resolve_language_code_from_label')) {
        return (string) ll_tools_resolve_language_code_from_label($raw, 'lower');
    }
    if (function_exists('ll_tools_normalize_language_code')) {
        return (string) ll_tools_normalize_language_code($raw, 'lower');
    }

    return sanitize_key($raw);
}

function ll_tools_wordset_games_get_text_comparison_language_code(int $wordset_id): string {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0 || !function_exists('ll_tools_get_wordset_target_language')) {
        return '';
    }

    return ll_tools_wordset_games_normalize_text_language_code(
        (string) ll_tools_get_wordset_target_language([$wordset_id], true)
    );
}

function ll_tools_wordset_games_is_turkish_text_language(string $language_code): bool {
    return ll_tools_wordset_games_normalize_text_language_code($language_code) === 'tr';
}

function ll_tools_wordset_games_strip_speaking_text_punctuation(string $text): string {
    $text = wp_strip_all_tags($text);
    $text = str_replace(["\r", "\n", "\t", "\u{00A0}"], ' ', $text);
    $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
    $text = preg_replace('/\s+/u', ' ', (string) $text);

    return trim((string) $text);
}

function ll_tools_wordset_games_prepare_stt_result_text(string $text, string $target_field = 'recording_text', string $language_code = ''): string {
    $target_field = sanitize_key($target_field);
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }

    if ($target_field === 'recording_ipa') {
        return ll_tools_wordset_games_strip_speaking_stress_marks($text);
    }

    return ll_tools_wordset_games_strip_speaking_text_punctuation($text);
}

function ll_tools_wordset_games_turkish_lowercase(string $text): string {
    $text = strtr($text, [
        'I' => 'ı',
        'İ' => 'i',
        'Ç' => 'ç',
        'Ğ' => 'ğ',
        'Ö' => 'ö',
        'Ş' => 'ş',
        'Ü' => 'ü',
    ]);

    if (function_exists('mb_strtolower')) {
        $text = mb_strtolower($text, 'UTF-8');
    } else {
        $text = strtolower($text);
    }

    return str_replace("\u{0307}", '', $text);
}

function ll_tools_wordset_games_normalize_speaking_text(string $text, string $target_field, string $language_code = ''): string {
    $target_field = sanitize_key($target_field);
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    if ($target_field === 'recording_ipa') {
        if (function_exists('ll_tools_word_grid_normalize_ipa_output')) {
            $text = ll_tools_word_grid_normalize_ipa_output($text, 'ipa');
        } else {
            $text = trim($text);
        }
        $text = ll_tools_wordset_games_strip_speaking_stress_marks($text);
        return trim($text);
    }

    if (function_exists('ll_tools_word_grid_normalize_non_ipa_text')) {
        $text = ll_tools_word_grid_normalize_non_ipa_text($text);
    } else {
        $text = wp_strip_all_tags($text);
        $text = str_replace(["\r", "\n", "\t", "\u{00A0}"], ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);
    }

    $text = ll_tools_wordset_games_strip_speaking_text_punctuation((string) $text);
    if ($text === '') {
        return '';
    }

    if (ll_tools_wordset_games_is_turkish_text_language($language_code)) {
        $text = ll_tools_wordset_games_turkish_lowercase($text);
    } elseif (function_exists('mb_strtolower')) {
        $text = mb_strtolower($text, 'UTF-8');
    } else {
        $text = strtolower($text);
    }

    return trim($text);
}

function ll_tools_wordset_games_tokenize_speaking_text(string $text, string $target_field, string $language_code = ''): array {
    $target_field = sanitize_key($target_field);
    $normalized = ll_tools_wordset_games_normalize_speaking_text($text, $target_field, $language_code);
    if ($normalized === '') {
        return [];
    }

    if ($target_field === 'recording_ipa' && function_exists('ll_tools_word_grid_tokenize_ipa')) {
        $tokens = ll_tools_word_grid_tokenize_ipa($normalized, 'ipa');
        return array_values(array_filter(array_map('trim', (array) $tokens), static function (string $token): bool {
            return $token !== '';
        }));
    }

    $parts = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
    if (is_array($parts) && count($parts) > 1) {
        return array_values(array_filter(array_map('trim', $parts), static function (string $token): bool {
            return $token !== '';
        }));
    }

    $chars = preg_split('//u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($chars) ? array_values(array_filter(array_map('trim', $chars), static function (string $token): bool {
        return $token !== '';
    })) : [];
}

function ll_tools_wordset_games_array_weighted_levenshtein(array $left, array $right, callable $substitution_cost, float $insert_delete_cost = 1.0): float {
    $left = array_values($left);
    $right = array_values($right);
    $left_count = count($left);
    $right_count = count($right);
    $insert_delete_cost = max(0.0, $insert_delete_cost);

    if ($left_count === 0) {
        return (float) $right_count * $insert_delete_cost;
    }
    if ($right_count === 0) {
        return (float) $left_count * $insert_delete_cost;
    }

    $previous = [];
    for ($index = 0; $index <= $right_count; $index++) {
        $previous[$index] = $index * $insert_delete_cost;
    }

    for ($i = 1; $i <= $left_count; $i++) {
        $current = [$i * $insert_delete_cost];
        $left_token = $left[$i - 1] ?? '';
        for ($j = 1; $j <= $right_count; $j++) {
            $right_token = $right[$j - 1] ?? '';
            $substitution = max(0.0, min(1.0, (float) $substitution_cost($left_token, $right_token)));
            $current[] = min(
                $previous[$j] + $insert_delete_cost,
                $current[$j - 1] + $insert_delete_cost,
                $previous[$j - 1] + $substitution
            );
        }
        $previous = $current;
    }

    return (float) ($previous[$right_count] ?? 0.0);
}

function ll_tools_wordset_games_array_levenshtein(array $left, array $right): int {
    $left = array_values($left);
    $right = array_values($right);
    $left_count = count($left);
    $right_count = count($right);

    if ($left_count === 0) {
        return $right_count;
    }
    if ($right_count === 0) {
        return $left_count;
    }

    $previous = range(0, $right_count);
    for ($i = 1; $i <= $left_count; $i++) {
        $current = [$i];
        $left_token = (string) ($left[$i - 1] ?? '');
        for ($j = 1; $j <= $right_count; $j++) {
            $right_token = (string) ($right[$j - 1] ?? '');
            $cost = ($left_token === $right_token) ? 0 : 1;
            $current[] = min(
                $previous[$j] + 1,
                $current[$j - 1] + 1,
                $previous[$j - 1] + $cost
            );
        }
        $previous = $current;
    }

    return (int) $previous[$right_count];
}

function ll_tools_wordset_games_ipa_similarity_feature_map(): array {
    static $map = null;
    if (is_array($map)) {
        return $map;
    }

    $map = [
        'i' => ['type' => 'vowel', 'height' => 0.0, 'back' => 0.0, 'round' => 0.0],
        'y' => ['type' => 'vowel', 'height' => 0.0, 'back' => 0.0, 'round' => 1.0],
        'ɨ' => ['type' => 'vowel', 'height' => 0.0, 'back' => 2.0, 'round' => 0.0],
        'ʉ' => ['type' => 'vowel', 'height' => 0.0, 'back' => 2.0, 'round' => 1.0],
        'ɯ' => ['type' => 'vowel', 'height' => 0.0, 'back' => 4.0, 'round' => 0.0],
        'u' => ['type' => 'vowel', 'height' => 0.0, 'back' => 4.0, 'round' => 1.0],
        'ɪ' => ['type' => 'vowel', 'height' => 1.0, 'back' => 0.5, 'round' => 0.0],
        'ʏ' => ['type' => 'vowel', 'height' => 1.0, 'back' => 0.5, 'round' => 1.0],
        'ʊ' => ['type' => 'vowel', 'height' => 1.0, 'back' => 3.5, 'round' => 1.0],
        'e' => ['type' => 'vowel', 'height' => 2.0, 'back' => 0.0, 'round' => 0.0],
        'ø' => ['type' => 'vowel', 'height' => 2.0, 'back' => 0.0, 'round' => 1.0],
        'ɘ' => ['type' => 'vowel', 'height' => 2.0, 'back' => 2.0, 'round' => 0.0],
        'ɵ' => ['type' => 'vowel', 'height' => 2.0, 'back' => 2.0, 'round' => 1.0],
        'ɤ' => ['type' => 'vowel', 'height' => 2.0, 'back' => 4.0, 'round' => 0.0],
        'o' => ['type' => 'vowel', 'height' => 2.0, 'back' => 4.0, 'round' => 1.0],
        'ə' => ['type' => 'vowel', 'height' => 3.0, 'back' => 2.0, 'round' => 0.0],
        'ɛ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 0.0, 'round' => 0.0],
        'œ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 0.0, 'round' => 1.0],
        'ɜ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 2.0, 'round' => 0.0],
        'ɞ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 2.0, 'round' => 1.0],
        'ʌ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 3.5, 'round' => 0.0],
        'ɔ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 4.0, 'round' => 1.0],
        'æ' => ['type' => 'vowel', 'height' => 5.0, 'back' => 0.0, 'round' => 0.0],
        'ɐ' => ['type' => 'vowel', 'height' => 5.0, 'back' => 2.0, 'round' => 0.0],
        'a' => ['type' => 'vowel', 'height' => 6.0, 'back' => 1.5, 'round' => 0.0],
        'ɶ' => ['type' => 'vowel', 'height' => 6.0, 'back' => 0.0, 'round' => 1.0],
        'ɑ' => ['type' => 'vowel', 'height' => 6.0, 'back' => 4.0, 'round' => 0.0],
        'ɒ' => ['type' => 'vowel', 'height' => 6.0, 'back' => 4.0, 'round' => 1.0],
        'j' => ['type' => 'glide', 'height' => 0.0, 'back' => 0.0, 'round' => 0.0],
        'ɥ' => ['type' => 'glide', 'height' => 0.0, 'back' => 0.0, 'round' => 1.0],
        'ɰ' => ['type' => 'glide', 'height' => 0.0, 'back' => 4.0, 'round' => 0.0],
        'w' => ['type' => 'glide', 'height' => 0.0, 'back' => 4.0, 'round' => 1.0],
        'p' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'b' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'm' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɸ' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'β' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'f' => ['type' => 'consonant', 'place' => 1.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'v' => ['type' => 'consonant', 'place' => 1.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɱ' => ['type' => 'consonant', 'place' => 1.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'θ' => ['type' => 'consonant', 'place' => 2.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ð' => ['type' => 'consonant', 'place' => 2.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        't' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'd' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'n' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        's' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'z' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɾ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'tap', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'r' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'trill', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'ɹ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'l' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'ɫ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'ɬ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'ɮ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'ʃ' => ['type' => 'consonant', 'place' => 4.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʒ' => ['type' => 'consonant', 'place' => 4.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʈ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɖ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɳ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʂ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʐ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɻ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'c' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɟ' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɲ' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ç' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʝ' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʎ' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'k' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'g' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ŋ' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'x' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɣ' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'q' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɢ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɴ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'χ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʁ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'ʀ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'trill', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'ħ' => ['type' => 'consonant', 'place' => 9.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʕ' => ['type' => 'consonant', 'place' => 9.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'h' => ['type' => 'consonant', 'place' => 10.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɦ' => ['type' => 'consonant', 'place' => 10.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʔ' => ['type' => 'consonant', 'place' => 10.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
    ];

    return $map;
}

function ll_tools_wordset_games_parse_ipa_similarity_token(string $token): array {
    $token = ll_tools_wordset_games_normalize_speaking_text($token, 'recording_ipa');
    if ($token === '') {
        return [
            'base_units' => [],
            'modifiers' => [],
        ];
    }

    $chars = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY);
    if (!$chars) {
        return [
            'base_units' => [$token],
            'modifiers' => [],
        ];
    }

    $base_units = [];
    $modifiers = [];
    foreach ($chars as $char) {
        if (function_exists('ll_tools_word_grid_is_ipa_separator') && ll_tools_word_grid_is_ipa_separator($char, 'ipa')) {
            continue;
        }
        if (function_exists('ll_tools_word_grid_is_ipa_tie_bar') && ll_tools_word_grid_is_ipa_tie_bar($char, 'ipa')) {
            continue;
        }
        if ((function_exists('ll_tools_word_grid_is_ipa_combining_mark') && ll_tools_word_grid_is_ipa_combining_mark($char))
            || (function_exists('ll_tools_word_grid_is_ipa_post_modifier') && ll_tools_word_grid_is_ipa_post_modifier($char, 'ipa'))) {
            $modifiers[] = $char;
            continue;
        }
        $base_units[] = $char;
    }

    if (empty($base_units)) {
        $base_units[] = $token;
    }

    return [
        'base_units' => array_values($base_units),
        'modifiers' => array_values(array_unique($modifiers)),
    ];
}

function ll_tools_wordset_games_ipa_modifier_weight(string $modifier): float {
    static $weights = [
        'ʰ' => 0.08,
        'ʷ' => 0.08,
        'ʲ' => 0.08,
        'ˠ' => 0.08,
        'ˤ' => 0.08,
        'ʱ' => 0.08,
        '̪' => 0.06,
        '̥' => 0.06,
        '̬' => 0.06,
        '̟' => 0.05,
        '̠' => 0.05,
        '̃' => 0.06,
        'ː' => 0.05,
        'ˑ' => 0.04,
    ];

    return (float) ($weights[$modifier] ?? 0.06);
}

function ll_tools_wordset_games_ipa_modifier_penalty(array $left_modifiers, array $right_modifiers): float {
    $left_lookup = array_fill_keys(array_values(array_filter(array_map('strval', $left_modifiers))), true);
    $right_lookup = array_fill_keys(array_values(array_filter(array_map('strval', $right_modifiers))), true);
    $difference = array_unique(array_merge(
        array_diff(array_keys($left_lookup), array_keys($right_lookup)),
        array_diff(array_keys($right_lookup), array_keys($left_lookup))
    ));

    if (empty($difference)) {
        return 0.0;
    }

    $penalty = 0.0;
    foreach ($difference as $modifier) {
        $penalty += ll_tools_wordset_games_ipa_modifier_weight((string) $modifier);
    }

    return min(0.32, $penalty);
}

function ll_tools_wordset_games_ipa_symbol_similarity(string $left_symbol, string $right_symbol): float {
    $left_symbol = trim((string) $left_symbol);
    $right_symbol = trim((string) $right_symbol);
    if ($left_symbol === '' || $right_symbol === '') {
        return 0.0;
    }
    if ($left_symbol === $right_symbol) {
        return 1.0;
    }

    $feature_map = ll_tools_wordset_games_ipa_similarity_feature_map();
    $left = $feature_map[$left_symbol] ?? null;
    $right = $feature_map[$right_symbol] ?? null;
    if (!is_array($left) || !is_array($right)) {
        return 0.0;
    }

    $left_type = (string) ($left['type'] ?? '');
    $right_type = (string) ($right['type'] ?? '');
    $left_vowel_like = in_array($left_type, ['vowel', 'glide'], true);
    $right_vowel_like = in_array($right_type, ['vowel', 'glide'], true);

    if ($left_vowel_like && $right_vowel_like) {
        $height_penalty = abs((float) ($left['height'] ?? 0.0) - (float) ($right['height'] ?? 0.0)) / 6.0;
        $back_penalty = abs((float) ($left['back'] ?? 0.0) - (float) ($right['back'] ?? 0.0)) / 4.0;
        $round_penalty = abs((float) ($left['round'] ?? 0.0) - (float) ($right['round'] ?? 0.0));
        $type_penalty = ($left_type === $right_type) ? 0.0 : 0.12;
        $score = 1.0 - (($height_penalty * 0.45) + ($back_penalty * 0.35) + ($round_penalty * 0.20) + $type_penalty);
        return max(0.0, min(1.0, $score));
    }

    if ($left_type === 'consonant' && $right_type === 'consonant') {
        $left_manner = (string) ($left['manner'] ?? '');
        $right_manner = (string) ($right['manner'] ?? '');
        if ($left_manner === $right_manner) {
            $manner_penalty = 0.0;
        } elseif (in_array($left_manner, ['tap', 'trill', 'approximant'], true) && in_array($right_manner, ['tap', 'trill', 'approximant'], true)) {
            $manner_penalty = 0.14;
        } elseif (in_array($left_manner, ['fricative', 'approximant'], true) && in_array($right_manner, ['fricative', 'approximant'], true)) {
            $manner_penalty = 0.20;
        } elseif (in_array($left_manner, ['stop', 'fricative'], true) && in_array($right_manner, ['stop', 'fricative'], true)) {
            $manner_penalty = 0.28;
        } elseif (in_array($left_manner, ['stop', 'nasal'], true) && in_array($right_manner, ['stop', 'nasal'], true)) {
            $manner_penalty = 0.24;
        } else {
            $manner_penalty = 0.34;
        }

        $place_penalty = min(0.36, abs((float) ($left['place'] ?? 0.0) - (float) ($right['place'] ?? 0.0)) * 0.075);
        $voice_penalty = ((float) ($left['voice'] ?? 0.0) === (float) ($right['voice'] ?? 0.0)) ? 0.0 : 0.10;
        $lateral_penalty = ((float) ($left['lateral'] ?? 0.0) === (float) ($right['lateral'] ?? 0.0)) ? 0.0 : 0.08;
        $rhotic_penalty = ((float) ($left['rhotic'] ?? 0.0) === (float) ($right['rhotic'] ?? 0.0)) ? 0.0 : 0.06;

        $score = 1.0 - ($manner_penalty + $place_penalty + $voice_penalty + $lateral_penalty + $rhotic_penalty);
        return max(0.0, min(1.0, $score));
    }

    return 0.0;
}

function ll_tools_wordset_games_ipa_token_similarity(string $left_token, string $right_token): float {
    $left_token = trim((string) $left_token);
    $right_token = trim((string) $right_token);
    if ($left_token === '' || $right_token === '') {
        return 0.0;
    }
    if ($left_token === $right_token) {
        return 1.0;
    }

    $left_parts = ll_tools_wordset_games_parse_ipa_similarity_token($left_token);
    $right_parts = ll_tools_wordset_games_parse_ipa_similarity_token($right_token);
    $left_units = (array) ($left_parts['base_units'] ?? []);
    $right_units = (array) ($right_parts['base_units'] ?? []);

    if (empty($left_units) || empty($right_units)) {
        return 0.0;
    }

    $base_distance = ll_tools_wordset_games_array_weighted_levenshtein(
        $left_units,
        $right_units,
        static function ($left_unit, $right_unit): float {
            return 1.0 - ll_tools_wordset_games_ipa_symbol_similarity((string) $left_unit, (string) $right_unit);
        }
    );
    $base_score = max(0.0, 1.0 - ($base_distance / max(count($left_units), count($right_units), 1)));
    $modifier_penalty = ll_tools_wordset_games_ipa_modifier_penalty(
        (array) ($left_parts['modifiers'] ?? []),
        (array) ($right_parts['modifiers'] ?? [])
    );

    return max(0.0, min(1.0, $base_score - $modifier_penalty));
}

function ll_tools_wordset_games_similarity_score_ipa(string $expected, string $actual): float {
    $expected_tokens = ll_tools_wordset_games_tokenize_speaking_text($expected, 'recording_ipa');
    $actual_tokens = ll_tools_wordset_games_tokenize_speaking_text($actual, 'recording_ipa');
    if (empty($expected_tokens) || empty($actual_tokens)) {
        return 0.0;
    }
    if ($expected_tokens === $actual_tokens) {
        return 100.0;
    }

    $token_distance = ll_tools_wordset_games_array_weighted_levenshtein(
        $expected_tokens,
        $actual_tokens,
        static function ($left_token, $right_token): float {
            return 1.0 - ll_tools_wordset_games_ipa_token_similarity((string) $left_token, (string) $right_token);
        }
    );
    $max_tokens = max(count($expected_tokens), count($actual_tokens), 1);
    $token_score = max(0.0, (1.0 - ($token_distance / $max_tokens)) * 100.0);

    $expected_units = [];
    foreach ($expected_tokens as $token) {
        $expected_units = array_merge($expected_units, (array) (ll_tools_wordset_games_parse_ipa_similarity_token((string) $token)['base_units'] ?? []));
    }
    $actual_units = [];
    foreach ($actual_tokens as $token) {
        $actual_units = array_merge($actual_units, (array) (ll_tools_wordset_games_parse_ipa_similarity_token((string) $token)['base_units'] ?? []));
    }

    if (empty($expected_units) || empty($actual_units)) {
        return round($token_score, 2);
    }

    $unit_distance = ll_tools_wordset_games_array_weighted_levenshtein(
        $expected_units,
        $actual_units,
        static function ($left_unit, $right_unit): float {
            return 1.0 - ll_tools_wordset_games_ipa_symbol_similarity((string) $left_unit, (string) $right_unit);
        }
    );
    $max_units = max(count($expected_units), count($actual_units), 1);
    $unit_score = max(0.0, (1.0 - ($unit_distance / $max_units)) * 100.0);

    return round(($token_score * 0.72) + ($unit_score * 0.28), 2);
}

function ll_tools_wordset_games_similarity_score(string $expected, string $actual, string $target_field, string $language_code = ''): float {
    $target_field = sanitize_key($target_field);
    if ($target_field === 'recording_ipa') {
        return ll_tools_wordset_games_similarity_score_ipa($expected, $actual);
    }

    $expected_tokens = ll_tools_wordset_games_tokenize_speaking_text($expected, $target_field, $language_code);
    $actual_tokens = ll_tools_wordset_games_tokenize_speaking_text($actual, $target_field, $language_code);

    if (empty($expected_tokens) || empty($actual_tokens)) {
        return 0.0;
    }

    if ($expected_tokens === $actual_tokens) {
        return 100.0;
    }

    $distance = ll_tools_wordset_games_array_levenshtein($expected_tokens, $actual_tokens);
    $max_tokens = max(count($expected_tokens), count($actual_tokens), 1);
    $token_score = max(0.0, (1.0 - ($distance / $max_tokens)) * 100.0);

    $expected_string = implode(' ', $expected_tokens);
    $actual_string = implode(' ', $actual_tokens);
    $char_distance = ll_tools_wordset_games_array_levenshtein(
        preg_split('//u', $expected_string, -1, PREG_SPLIT_NO_EMPTY) ?: [],
        preg_split('//u', $actual_string, -1, PREG_SPLIT_NO_EMPTY) ?: []
    );
    $expected_char_count = function_exists('mb_strlen') ? mb_strlen($expected_string, 'UTF-8') : strlen($expected_string);
    $actual_char_count = function_exists('mb_strlen') ? mb_strlen($actual_string, 'UTF-8') : strlen($actual_string);
    $max_chars = max((int) $expected_char_count, (int) $actual_char_count, 1);
    $char_score = max(0.0, (1.0 - ($char_distance / $max_chars)) * 100.0);

    return round(($token_score + $char_score) / 2.0, 2);
}

function ll_tools_wordset_games_score_bucket(float $score): string {
    if ($score >= 90.0) {
        return 'right';
    }
    if ($score >= 65.0) {
        return 'close';
    }
    return 'wrong';
}

function ll_tools_wordset_games_get_word_audio_posts(int $word_id): array {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return [];
    }

    $audio_posts = get_posts([
        'post_type' => 'word_audio',
        'post_status' => 'publish',
        'post_parent' => $word_id,
        'posts_per_page' => -1,
        'orderby' => 'date',
        'order' => 'DESC',
        'suppress_filters' => true,
        'no_found_rows' => true,
    ]);

    return array_values(array_filter((array) $audio_posts, static function ($post): bool {
        return $post instanceof WP_Post;
    }));
}

function ll_tools_wordset_games_get_audio_duration_cache_meta_key(): string {
    return '_ll_wordset_games_audio_duration_seconds';
}

function ll_tools_wordset_games_get_audio_duration_signature_meta_key(): string {
    return '_ll_wordset_games_audio_duration_signature';
}

function ll_tools_wordset_games_count_isolation_words(string $text): int {
    $text = trim($text);
    if ($text === '') {
        return 0;
    }

    if (function_exists('ll_tools_trim_isolation_transcript')) {
        $text = ll_tools_trim_isolation_transcript($text);
    }

    $text = preg_replace('/[.,!?;:()\[\]{}"“”«»…]+/u', ' ', $text);
    $tokens = preg_split('/\s+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY);

    return is_array($tokens) ? count($tokens) : 0;
}

function ll_tools_wordset_games_build_audio_duration_signature(string $stored_audio_path): string {
    $stored_audio_path = trim((string) $stored_audio_path);
    if ($stored_audio_path === '') {
        return '';
    }

    $absolute_path = ll_tools_wordset_games_resolve_audio_absolute_path($stored_audio_path);
    if ($absolute_path === '') {
        return md5($stored_audio_path);
    }

    $size = @filesize($absolute_path);
    $mtime = @filemtime($absolute_path);

    return md5(wp_normalize_path($absolute_path) . '|' . (string) $size . '|' . (string) $mtime . '|' . $stored_audio_path);
}

function ll_tools_wordset_games_get_audio_duration_seconds(int $audio_post_id, string $stored_audio_path = ''): ?float {
    $audio_post_id = (int) $audio_post_id;
    if ($audio_post_id <= 0) {
        return null;
    }

    if ($stored_audio_path === '') {
        $stored_audio_path = trim((string) get_post_meta($audio_post_id, 'audio_file_path', true));
    }
    if ($stored_audio_path === '') {
        return null;
    }

    $signature = ll_tools_wordset_games_build_audio_duration_signature($stored_audio_path);
    $duration_meta_key = ll_tools_wordset_games_get_audio_duration_cache_meta_key();
    $signature_meta_key = ll_tools_wordset_games_get_audio_duration_signature_meta_key();
    $cached_signature = (string) get_post_meta($audio_post_id, $signature_meta_key, true);
    $cached_duration = get_post_meta($audio_post_id, $duration_meta_key, true);

    if ($signature !== '' && $cached_signature === $signature && $cached_duration !== '') {
        return round((float) $cached_duration, 3);
    }

    $absolute_path = ll_tools_wordset_games_resolve_audio_absolute_path($stored_audio_path);
    if ($absolute_path === '') {
        return null;
    }

    $info = ll_tools_analyze_audio_file($absolute_path);
    $seconds = null;
    if (isset($info['playtime_seconds']) && is_numeric($info['playtime_seconds'])) {
        $seconds = (float) $info['playtime_seconds'];
    } elseif (isset($info['audio']['playtime_seconds']) && is_numeric($info['audio']['playtime_seconds'])) {
        $seconds = (float) $info['audio']['playtime_seconds'];
    }

    if ($seconds === null || $seconds <= 0) {
        return null;
    }

    $seconds = round($seconds, 3);
    update_post_meta($audio_post_id, $duration_meta_key, $seconds);
    if ($signature !== '') {
        update_post_meta($audio_post_id, $signature_meta_key, $signature);
    }

    return $seconds;
}

function ll_tools_wordset_games_is_speaking_suitable_isolation_audio(
    int $audio_post_id,
    string $stored_audio_path = '',
    string $recording_text = '',
    string $target_field = 'recording_text'
): bool {
    $target_field = (($target_field === 'recording_ipa') ? 'recording_ipa' : 'recording_text');
    $max_word_count = ll_tools_wordset_games_speaking_isolation_max_word_count();
    $recording_text = trim((string) $recording_text);
    if ($target_field !== 'recording_ipa'
        && $recording_text !== ''
        && ll_tools_wordset_games_count_isolation_words($recording_text) > $max_word_count) {
        return false;
    }

    $duration_seconds = ll_tools_wordset_games_get_audio_duration_seconds($audio_post_id, $stored_audio_path);
    if ($duration_seconds !== null && $duration_seconds > ll_tools_wordset_games_speaking_isolation_max_duration_seconds()) {
        return false;
    }

    return true;
}

function ll_tools_wordset_games_get_audio_details(int $word_id, string $recording_type = '', array $args = []): array {
    $word_id = (int) $word_id;
    $target_type = ll_tools_normalize_practice_recording_type_slug($recording_type);
    $args = wp_parse_args($args, [
        'speaking_short_only' => false,
        'target_field' => 'recording_text',
    ]);
    $speaking_short_only = !empty($args['speaking_short_only']);
    $target_field = (($args['target_field'] ?? '') === 'recording_ipa') ? 'recording_ipa' : 'recording_text';
    if ($word_id <= 0) {
        return [
            'audio_post_id' => 0,
            'recording_type' => $target_type,
            'url' => '',
            'recording_ipa' => '',
            'recording_text' => '',
            'stored_path' => '',
            'duration_seconds' => null,
        ];
    }

    $word_audio_posts = ll_tools_wordset_games_get_word_audio_posts($word_id);
    if ($target_type !== '') {
        $word_audio_posts = array_values(array_filter($word_audio_posts, static function ($audio_post) use ($target_type): bool {
            if (!($audio_post instanceof WP_Post)) {
                return false;
            }

            $entry_type = ll_tools_wordset_games_get_audio_recording_type($audio_post);

            return $entry_type === $target_type;
        }));
    }
    if (empty($word_audio_posts)) {
        return [
            'audio_post_id' => 0,
            'recording_type' => $target_type,
            'url' => '',
            'recording_ipa' => '',
            'recording_text' => '',
            'stored_path' => '',
            'duration_seconds' => null,
        ];
    }

    $preferred_speaker = function_exists('ll_tools_get_preferred_speaker_from_audio_posts')
        ? ll_tools_get_preferred_speaker_from_audio_posts($word_audio_posts)
        : 0;
    $prioritized_audio = function_exists('ll_get_prioritized_audio')
        ? ll_get_prioritized_audio($word_audio_posts, $preferred_speaker)
        : null;

    $candidate_audio_posts = [];
    if ($prioritized_audio instanceof WP_Post) {
        $candidate_audio_posts[] = $prioritized_audio;
    }
    foreach ($word_audio_posts as $audio_post) {
        if (!($audio_post instanceof WP_Post)) {
            continue;
        }
        if ($prioritized_audio instanceof WP_Post && (int) $audio_post->ID === (int) $prioritized_audio->ID) {
            continue;
        }
        $candidate_audio_posts[] = $audio_post;
    }

    foreach ($candidate_audio_posts as $audio_post) {
        $audio_path = trim((string) get_post_meta($audio_post->ID, 'audio_file_path', true));
        if ($audio_path === '') {
            continue;
        }

        $recording_text = trim((string) get_post_meta($audio_post->ID, 'recording_text', true));
        if ($target_type === 'isolation' && $recording_text !== '' && function_exists('ll_tools_trim_isolation_transcript')) {
            $recording_text = ll_tools_trim_isolation_transcript($recording_text);
        }

        if ($speaking_short_only && $target_type === 'isolation'
            && !ll_tools_wordset_games_is_speaking_suitable_isolation_audio((int) $audio_post->ID, $audio_path, $recording_text, $target_field)) {
            continue;
        }

        $duration_seconds = ($speaking_short_only && $target_type === 'isolation')
            ? ll_tools_wordset_games_get_audio_duration_seconds((int) $audio_post->ID, $audio_path)
            : null;

        if (function_exists('ll_tools_resolve_audio_file_url')) {
            $audio_url = (string) ll_tools_resolve_audio_file_url($audio_path);
        } else {
            $audio_url = (0 === strpos($audio_path, 'http')) ? $audio_path : site_url($audio_path);
        }
        if ($audio_url === '') {
            continue;
        }

        $resolved_type = ll_tools_wordset_games_get_audio_recording_type($audio_post);

        return [
            'audio_post_id' => (int) $audio_post->ID,
            'recording_type' => $resolved_type !== '' ? $resolved_type : $target_type,
            'url' => $audio_url,
            'recording_ipa' => trim((string) get_post_meta($audio_post->ID, 'recording_ipa', true)),
            'recording_text' => $recording_text,
            'stored_path' => $audio_path,
            'duration_seconds' => $duration_seconds,
        ];
    }

    return [
        'audio_post_id' => 0,
        'recording_type' => $target_type,
        'url' => '',
        'recording_ipa' => '',
        'recording_text' => '',
        'stored_path' => '',
        'duration_seconds' => null,
    ];
}

function ll_tools_wordset_games_get_best_correct_audio_url(int $word_id, array $word_data = []): string {
    return (string) (ll_tools_wordset_games_get_audio_details((int) $word_id, '')['url'] ?? '');
}

function ll_tools_wordset_games_get_speaking_display_texts(int $word_id, string $target_field, array $word_data = []): array {
    $word_id = (int) $word_id;
    $target_field = sanitize_key($target_field);

    $title = trim((string) ($word_data['title'] ?? ''));
    if ($title === '' && $word_id > 0) {
        $title = html_entity_decode((string) get_the_title($word_id), ENT_QUOTES, 'UTF-8');
    }
    $title = trim((string) $title);

    $ipa = trim((string) ($word_data['recording_ipa'] ?? ''));
    if ($ipa === '' && $word_id > 0) {
        $ipa = trim((string) ll_tools_get_wordset_speaking_game_target_value($word_id, 'recording_ipa', $word_data));
    }

    $target_text = ll_tools_get_wordset_speaking_game_target_value($word_id, $target_field, $word_data);

    return [
        'title' => $title,
        'ipa' => $ipa,
        'target_text' => $target_text,
        'target_field' => $target_field,
        'target_label' => $target_field === 'recording_ipa'
            ? __('IPA', 'll-tools-text-domain')
            : ($target_field === 'reference_stt'
                ? __('Cached reference STT', 'll-tools-text-domain')
                : __('Written text', 'll-tools-text-domain')),
    ];
}

function ll_tools_wordset_games_get_assemblyai_reference_cache_meta_key(): string {
    return '_ll_speaking_game_assemblyai_reference_cache';
}

function ll_tools_wordset_games_resolve_audio_absolute_path(string $stored_audio_path): string {
    $stored_audio_path = trim((string) $stored_audio_path);
    if ($stored_audio_path === '' || preg_match('#^https?://#i', $stored_audio_path)) {
        return '';
    }

    $candidate = wp_normalize_path(ABSPATH . ltrim($stored_audio_path, "/\\"));
    if (!is_readable($candidate) || !is_file($candidate)) {
        return '';
    }

    $real = realpath($candidate);
    if (!is_string($real) || $real === '') {
        return '';
    }

    return wp_normalize_path($real);
}

function ll_tools_wordset_games_get_audio_signature(string $absolute_path, string $stored_audio_path = ''): string {
    $absolute_path = wp_normalize_path($absolute_path);
    $stored_audio_path = trim((string) $stored_audio_path);
    if ($absolute_path === '' || !is_file($absolute_path)) {
        return '';
    }

    $file_size = (string) @filesize($absolute_path);
    $file_mtime = (string) @filemtime($absolute_path);

    return md5($stored_audio_path . '|' . $absolute_path . '|' . $file_size . '|' . $file_mtime);
}

function ll_tools_wordset_games_get_assemblyai_reference_cache_key(array $request_config): string {
    $payload = [
        'profile' => sanitize_key((string) ($request_config['profile'] ?? '')),
        'language_code' => sanitize_key((string) ($request_config['language_code'] ?? '')),
        'speech_models' => array_values(array_map('sanitize_key', (array) ($request_config['speech_models'] ?? []))),
        'language_detection' => !empty($request_config['language_detection']),
        'language_detection_options' => is_array($request_config['language_detection_options'] ?? null)
            ? $request_config['language_detection_options']
            : [],
    ];

    return md5((string) wp_json_encode($payload));
}

/** Only a cache miss can start provider work. Serialize all variants stored in the same meta row. */
function ll_tools_wordset_games_cached_reference(
    int $audio_post_id,
    string $meta_key,
    string $cache_key,
    string $signature,
    callable $generate
): array|WP_Error {
    global $wpdb;

    $read = static function () use ($audio_post_id, $meta_key, $cache_key, $signature, $wpdb): array {
        $wpdb->last_error = '';
        $rows = get_post_meta($audio_post_id, $meta_key, true);
        if ($wpdb->last_error !== '') {
            wp_cache_delete($audio_post_id, 'post_meta');
            return [null, null];
        }
        $rows = is_array($rows) ? $rows : [];
        $row = $rows[$cache_key] ?? null;
        $hit = is_array($row) && ($row['signature'] ?? '') === $signature && trim((string) ($row['text'] ?? '')) !== '';
        return [$rows, $hit ? $row : null];
    };

    [, $cached] = $read();
    if ($cached !== null) {
        return $cached;
    }

    $lease = ll_tools_mutation_job_acquire('speaking_reference', $audio_post_id . ':' . $meta_key);
    if (is_wp_error($lease)) {
        return ll_tools_wordset_games_speaking_busy_error();
    }
    try {
        // A concurrent request may have filled the row since the first read.
        wp_cache_delete($audio_post_id, 'post_meta');
        [$rows, $cached] = $read();
        if ($cached !== null) {
            return $cached;
        }
        if ($rows === null) {
            return ll_tools_wordset_games_speaking_busy_error();
        }

        $error = ll_tools_wordset_games_reserve_transcription_attempt();
        if (is_wp_error($error)) {
            return $error;
        }
        $row = $generate();
        if (is_wp_error($row)) {
            return $row;
        }
        if (ll_tools_mutation_job_owns($lease)) {
            $rows[$cache_key] = $row;
            update_post_meta($audio_post_id, $meta_key, wp_slash($rows));
        }
        return $row;
    } finally {
        ll_tools_mutation_job_release($lease);
    }
}

function ll_tools_wordset_games_get_cached_assemblyai_reference_transcript(int $audio_post_id, string $stored_audio_path, array $request_config) {
    $audio_post_id = (int) $audio_post_id;
    if ($audio_post_id <= 0) {
        return new WP_Error('missing_reference_audio', __('This word does not have a saved isolation recording for speaking practice.', 'll-tools-text-domain'));
    }

    if (!function_exists('ll_tools_assemblyai_transcribe_audio_file')) {
        return new WP_Error('assemblyai_unavailable', __('AssemblyAI integration is not available.', 'll-tools-text-domain'));
    }

    $absolute_path = ll_tools_wordset_games_resolve_audio_absolute_path($stored_audio_path);
    if ($absolute_path === '') {
        return new WP_Error('missing_reference_audio_file', __('The saved isolation recording could not be found on disk.', 'll-tools-text-domain'));
    }

    $cache_key = ll_tools_wordset_games_get_assemblyai_reference_cache_key($request_config);
    $signature = ll_tools_wordset_games_get_audio_signature($absolute_path, $stored_audio_path);
    $meta_key = ll_tools_wordset_games_get_assemblyai_reference_cache_meta_key();

    return ll_tools_wordset_games_cached_reference(
        $audio_post_id, $meta_key, $cache_key, $signature,
        static function () use ($absolute_path, $request_config, $signature) {
            $language_code = sanitize_key((string) ($request_config['language_code'] ?? ''));
            $assembly_options = [
                'speech_models' => array_values(array_filter(array_map('sanitize_key', (array) ($request_config['speech_models'] ?? [])))),
                'language_detection' => !empty($request_config['language_detection']),
                'language_detection_options' => is_array($request_config['language_detection_options'] ?? null)
                    ? $request_config['language_detection_options']
                    : [],
            ];
            $result = ll_tools_assemblyai_transcribe_audio_file($absolute_path, $language_code, $assembly_options);
            if (is_wp_error($result)) {
                return $result;
            }

            $text = ll_tools_wordset_games_prepare_stt_result_text(
                trim((string) ($result['text'] ?? '')),
                'recording_text'
            );
            if ($text === '') {
                return new WP_Error('empty_reference_transcript', __('The saved isolation recording could not be transcribed.', 'll-tools-text-domain'));
            }

            return [
                'text' => $text,
                'signature' => $signature,
                'profile' => sanitize_key((string) ($request_config['profile'] ?? '')),
                'profile_label' => trim((string) ($request_config['profile_label'] ?? '')),
                'language_code' => sanitize_key((string) ($result['language_code'] ?? $language_code)),
                'speech_model_used' => trim((string) ($result['speech_model_used'] ?? '')),
                'cached_at' => time(),
            ];
        }
    );
}

function ll_tools_wordset_games_get_hosted_reference_cache_key(string $endpoint, string $target_field): string {
    $endpoint = function_exists('ll_tools_sanitize_wordset_local_transcription_endpoint')
        ? ll_tools_sanitize_wordset_local_transcription_endpoint($endpoint)
        : trim($endpoint);
    $target_field = (($target_field === 'recording_ipa') ? 'recording_ipa' : 'recording_text');

    return md5($endpoint . '|' . $target_field);
}

function ll_tools_wordset_games_get_cached_hosted_reference_transcript(
    int $wordset_id,
    int $word_id,
    string $word_title,
    int $audio_post_id,
    string $stored_audio_path,
    array $service_config
) {
    $audio_post_id = (int) $audio_post_id;
    if ($audio_post_id <= 0) {
        return new WP_Error('missing_reference_audio', __('This word does not have a saved isolation recording for speaking practice.', 'll-tools-text-domain'));
    }

    $endpoint = trim((string) ($service_config['local_endpoint'] ?? ''));
    if ($endpoint === '' || !function_exists('ll_tools_remote_stt_transcribe_audio_file')) {
        return new WP_Error('stt_missing_endpoint', __('Hosted STT API is not configured for reference transcript scoring.', 'll-tools-text-domain'));
    }

    $absolute_path = ll_tools_wordset_games_resolve_audio_absolute_path($stored_audio_path);
    if ($absolute_path === '') {
        return new WP_Error('missing_reference_audio_file', __('The saved isolation recording could not be found on disk.', 'll-tools-text-domain'));
    }

    $target_field = (($service_config['target_field'] ?? '') === 'recording_ipa') ? 'recording_ipa' : 'recording_text';
    $cache_key = ll_tools_wordset_games_get_hosted_reference_cache_key($endpoint, $target_field);
    $signature = ll_tools_wordset_games_get_audio_signature($absolute_path, $stored_audio_path);
    $meta_key = '_ll_speaking_game_hosted_reference_cache';

    return ll_tools_wordset_games_cached_reference(
        $audio_post_id, $meta_key, $cache_key, $signature,
        static function () use ($wordset_id, $word_id, $word_title, $absolute_path, $target_field, $endpoint, $signature) {
            $token = function_exists('ll_tools_get_wordset_transcription_api_token')
                ? ll_tools_get_wordset_transcription_api_token([$wordset_id], true)
                : '';
            $result = ll_tools_remote_stt_transcribe_audio_file($endpoint, $absolute_path, [
                'token' => $token,
                'filename' => sanitize_file_name(wp_basename($absolute_path)),
                'fields' => [
                    'wordset_id' => (string) $wordset_id,
                    'word_id' => $word_id > 0 ? (string) $word_id : '',
                    'word_title' => $word_title,
                    'recording_type' => 'speaking_reference',
                    'target_field' => $target_field,
                ],
            ]);
            if (is_wp_error($result)) {
                return $result;
            }

            $text = ll_tools_wordset_games_prepare_stt_result_text(
                trim((string) ($result['transcript'] ?? '')),
                $target_field
            );
            if ($text === '') {
                return new WP_Error('empty_reference_transcript', __('The saved isolation recording could not be transcribed.', 'll-tools-text-domain'));
            }

            return [
                'text' => $text,
                'signature' => $signature,
                'endpoint' => $endpoint,
                'target_field' => $target_field,
                'cached_at' => time(),
            ];
        }
    );
}

/** Check only this word's memberships, never the whole launch pool on each turn. */
function ll_tools_wordset_games_speaking_word_is_visible(int $word_id, string $game_slug): bool {
    global $wpdb;
    $wpdb->last_error = '';
    $category_ids = wp_get_object_terms($word_id, 'word-category', [
        'fields' => 'ids',
        'suppress_filter' => true,
    ]);
    if (!is_array($category_ids) || $wpdb->last_error !== '') {
        return false;
    }

    $complete = true;
    $visible_ids = ll_tools_filter_category_ids_for_user($category_ids, get_current_user_id(), $complete);
    if (!$complete) {
        return false;
    }
    foreach ($visible_ids as $category_id) {
        if (ll_tools_is_category_enabled_for_game($category_id, $game_slug, $complete) && $complete) {
            return true;
        }
        if (!$complete) {
            return false;
        }
    }
    return false;
}

function ll_tools_wordset_games_score_speaking_transcript(
    int $wordset_id,
    int $word_id,
    string $transcript,
    string $target_field = '',
    string $game_slug = 'speaking-practice'
): array|WP_Error {
    $wordset_id = (int) $wordset_id;
    $word_id = (int) $word_id;
    $transcript = trim((string) $transcript);
    $target_field = sanitize_key($target_field);

    if ($wordset_id <= 0 || $word_id <= 0) {
        return new WP_Error('invalid_context', __('Invalid word or word set.', 'll-tools-text-domain'));
    }

    $wordset_term = get_term($wordset_id, 'wordset');
    if (!($wordset_term instanceof WP_Term) || is_wp_error($wordset_term)) {
        return new WP_Error('invalid_wordset', __('Word set not found.', 'll-tools-text-domain'));
    }

    $word = get_post($word_id);
    if (!($word instanceof WP_Post) || $word->post_type !== 'words' || $word->post_status !== 'publish') {
        return new WP_Error('invalid_word', __('Word not found.', 'll-tools-text-domain'));
    }
    if (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_term)) {
        return new WP_Error('forbidden', __('You do not have permission.', 'll-tools-text-domain'));
    }
    if (!has_term($wordset_id, 'wordset', $word)) {
        return new WP_Error('invalid_word', __('Word does not belong to the selected word set.', 'll-tools-text-domain'));
    }
    if (!ll_tools_wordset_games_speaking_word_is_visible($word_id, $game_slug)) {
        return new WP_Error('invalid_word', __('Word not found.', 'll-tools-text-domain'));
    }
    if ($transcript === '') {
        return new WP_Error('empty_transcript', __('Transcript is empty.', 'll-tools-text-domain'));
    }

    $config = function_exists('ll_tools_get_wordset_speaking_game_config')
        ? ll_tools_get_wordset_speaking_game_config([$wordset_id], true)
        : [];
    $configured_target = sanitize_key((string) ($config['target'] ?? 'recording_text'));
    $provider = sanitize_key((string) ($config['provider'] ?? ''));
    if ($target_field === '') {
        $target_field = $configured_target;
    }
    if ($target_field !== $configured_target) {
        return new WP_Error('target_mismatch', __('Invalid speaking target.', 'll-tools-text-domain'));
    }

    $isolation_audio = ll_tools_wordset_games_get_audio_details($word_id, 'isolation', [
        'speaking_short_only' => true,
        'target_field' => $target_field,
    ]);
    $display_word_data = [
        'title' => $word->post_title,
        'recording_text' => trim((string) ($isolation_audio['recording_text'] ?? '')),
    ];
    if ($target_field === 'recording_ipa') {
        $display_word_data['recording_ipa'] = trim((string) ($isolation_audio['recording_ipa'] ?? ''));
    }

    $isolation_ipa = trim((string) ($isolation_audio['recording_ipa'] ?? ''));
    $display_texts = ll_tools_wordset_games_get_speaking_display_texts($word_id, $target_field, $display_word_data);
    if ($target_field === 'recording_ipa') {
        $display_texts['ipa'] = $isolation_ipa;
        $display_texts['target_text'] = $isolation_ipa;
    }
    $display_target = ($target_field === 'recording_ipa')
        ? $isolation_ipa
        : trim((string) ($display_texts['target_text'] ?? ''));
    if ($display_target === '') {
        return new WP_Error('missing_target', __('Target text is missing for this word.', 'll-tools-text-domain'));
    }

    $comparison_target = $display_target;
    $comparison_mode = $target_field;
    $comparison_language_code = ($target_field === 'recording_ipa')
        ? ''
        : ll_tools_wordset_games_get_text_comparison_language_code($wordset_id);
    $reference_transcript = '';
    if ($target_field === 'reference_stt') {
        if ($provider === 'assemblyai') {
            $request_config = is_array($config['assemblyai_request'] ?? null) ? $config['assemblyai_request'] : [];
            $cached_reference = ll_tools_wordset_games_get_cached_assemblyai_reference_transcript(
                (int) ($isolation_audio['audio_post_id'] ?? 0),
                (string) ($isolation_audio['stored_path'] ?? ''),
                $request_config
            );
            if (is_wp_error($cached_reference)) {
                return $cached_reference;
            }

            $reference_transcript = trim((string) ($cached_reference['text'] ?? ''));
            if ($reference_transcript === '') {
                return new WP_Error('empty_reference_transcript', __('The saved isolation recording could not be transcribed.', 'll-tools-text-domain'));
            }

            $comparison_target = $reference_transcript;
            $comparison_mode = 'recording_text';
            $comparison_language_code = ll_tools_wordset_games_get_text_comparison_language_code($wordset_id);
        } elseif ($provider === 'hosted_api') {
            $service = function_exists('ll_tools_get_wordset_transcription_service_config')
                ? ll_tools_get_wordset_transcription_service_config([$wordset_id], true)
                : [];
            $cached_reference = ll_tools_wordset_games_get_cached_hosted_reference_transcript(
                $wordset_id,
                $word_id,
                trim((string) $word->post_title),
                (int) ($isolation_audio['audio_post_id'] ?? 0),
                (string) ($isolation_audio['stored_path'] ?? ''),
                $service
            );
            if (is_wp_error($cached_reference)) {
                return $cached_reference;
            }

            $reference_transcript = trim((string) ($cached_reference['text'] ?? ''));
            if ($reference_transcript === '') {
                return new WP_Error('empty_reference_transcript', __('The saved isolation recording could not be transcribed.', 'll-tools-text-domain'));
            }

            $comparison_target = $reference_transcript;
            $comparison_mode = (($service['target_field'] ?? '') === 'recording_ipa') ? 'recording_ipa' : 'recording_text';
            $comparison_language_code = ($comparison_mode === 'recording_ipa')
                ? ''
                : ll_tools_wordset_games_get_text_comparison_language_code($wordset_id);
        } else {
            return new WP_Error('reference_stt_unavailable', __('Cached reference STT is only available with server-side speaking providers.', 'll-tools-text-domain'));
        }
    }

    $normalized_expected = ll_tools_wordset_games_normalize_speaking_text($comparison_target, $comparison_mode, $comparison_language_code);
    $normalized_transcript = ll_tools_wordset_games_normalize_speaking_text($transcript, $comparison_mode, $comparison_language_code);
    if ($normalized_expected === '' || $normalized_transcript === '') {
        return new WP_Error('empty_transcript', __('Transcript could not be normalized.', 'll-tools-text-domain'));
    }

    $score = ll_tools_wordset_games_similarity_score($normalized_expected, $normalized_transcript, $comparison_mode, $comparison_language_code);
    $bucket = ll_tools_wordset_games_score_bucket($score);

    $best_audio_url = trim((string) ($isolation_audio['url'] ?? ''));

    return [
        'wordset_id' => $wordset_id,
        'word_id' => $word_id,
        'target_field' => $target_field,
        'target_label' => (string) ($display_texts['target_label'] ?? ''),
        'target_text' => ($target_field === 'reference_stt' && $reference_transcript !== '') ? $reference_transcript : $display_target,
        'normalized_target_text' => $normalized_expected,
        'normalized_transcript_text' => $normalized_transcript,
        'score' => $score,
        'bucket' => $bucket,
        'display_texts' => $display_texts,
        'best_correct_audio_url' => $best_audio_url,
        'provider' => $provider,
        'comparison_mode' => $comparison_mode,
        'reference_transcript' => $reference_transcript,
    ];
}

function ll_tools_wordset_games_score_best_speaking_match(int $wordset_id, array $word_ids, string $transcript, string $target_field = '') {
    $candidate_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($candidate_ids)) {
        return new WP_Error('missing_words', __('No active words were provided.', 'll-tools-text-domain'));
    }

    $candidate_cap = ll_tools_wordset_games_speaking_match_candidate_cap();
    if (count($candidate_ids) > $candidate_cap) {
        return new WP_Error(
            'too_many_candidates',
            sprintf(
                /* translators: %d: maximum candidate word count */
                __('Too many active words were provided. Maximum is %d.', 'll-tools-text-domain'),
                $candidate_cap
            ),
            [
                'candidate_count' => count($candidate_ids),
                'max_candidates' => $candidate_cap,
            ]
        );
    }

    $best_result = null;
    $scored_ids = [];
    $bucket_rank = [
        'wrong' => 0,
        'close' => 1,
        'right' => 2,
    ];

    foreach ($candidate_ids as $candidate_id) {
        $result = ll_tools_wordset_games_score_speaking_transcript($wordset_id, $candidate_id, $transcript, $target_field, 'speaking-stack');
        if (is_wp_error($result)) {
            if ($result->get_error_code() === 'rate_limited') {
                return $result;
            }
            continue;
        }

        $scored_ids[] = $candidate_id;
        if (!is_array($best_result)) {
            $best_result = $result;
            continue;
        }

        $result_score = (float) ($result['score'] ?? 0.0);
        $best_score = (float) ($best_result['score'] ?? 0.0);
        $result_rank = (int) ($bucket_rank[(string) ($result['bucket'] ?? 'wrong')] ?? 0);
        $best_rank = (int) ($bucket_rank[(string) ($best_result['bucket'] ?? 'wrong')] ?? 0);

        if ($result_score > $best_score || ($result_score === $best_score && $result_rank > $best_rank)) {
            $best_result = $result;
        }
    }

    if (!is_array($best_result)) {
        return new WP_Error('no_candidates', __('No playable words were available for matching.', 'll-tools-text-domain'));
    }

    $matched = (string) ($best_result['bucket'] ?? 'wrong') !== 'wrong';

    return array_merge($best_result, [
        'matched' => $matched,
        'candidate_word_ids' => $scored_ids,
        'candidate_count' => count($scored_ids),
    ]);
}

function ll_tools_wordset_games_speaking_busy_error(): WP_Error {
    return new WP_Error('rate_limited', ll_tools_wordset_games_speaking_transcription_rate_limit_message(), [
        'status' => 429,
        'scope' => 'busy',
        'retry_after' => 1,
    ]);
}

/** Lock the two shared counters only for admission. Never hold them over a provider request. */
function ll_tools_wordset_games_reserve_transcription_attempt(): ?WP_Error {
    $uid = get_current_user_id();
    $ip = ll_tools_wordset_games_get_client_ip();
    $leases = [];
    try {
        foreach (['user' => (string) $uid, 'ip' => $ip] as $scope => $identifier) {
            if ($identifier === '') {
                continue;
            }
            $lease = ll_tools_mutation_job_acquire('speaking_quota', $scope . ':' . $identifier);
            if (is_wp_error($lease)) {
                return ll_tools_wordset_games_speaking_busy_error();
            }
            $leases[] = $lease;
            // Discard request-local reads from preflight before checking under the lock.
            if (!wp_using_ext_object_cache()) {
                foreach (['short', 'daily', 'weekly'] as $window) {
                    $key = ll_tools_wordset_games_speaking_transcription_rate_limit_key($scope, $window, $identifier);
                    wp_cache_delete('_transient_' . $key, 'options');
                    wp_cache_delete('_transient_timeout_' . $key, 'options');
                }
            }
        }
        if (!wp_using_ext_object_cache()) {
            wp_cache_delete('notoptions', 'options');
        }
        $status = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($uid, $ip);
        if ($status['limited']) {
            return new WP_Error('rate_limited', $status['message'], [
                'status' => 429,
                'scope' => $status['scope'],
                'retry_after' => $status['retry_after'],
            ]);
        }
        $updated = ll_tools_wordset_games_record_speaking_transcription_attempt($uid, $ip);
        foreach (['user', 'ip'] as $scope) {
            foreach ($status[$scope]['windows'] as $window => $before) {
                if ($before['identifier'] !== '' && $before['limit'] > 0
                    && $updated[$scope]['windows'][$window]['attempts'] <= $before['attempts']) {
                    return ll_tools_wordset_games_speaking_busy_error();
                }
            }
        }
        return null;
    } finally {
        foreach (array_reverse($leases) as $lease) {
            ll_tools_mutation_job_release($lease);
        }
    }
}

function ll_tools_wordset_games_send_speaking_rate_limit_error(WP_Error $error): void {
    $error_data = $error->get_error_data();
    $error_data = is_array($error_data) ? $error_data : [];
    $retry_after = max(0, (int) ($error_data['retry_after'] ?? 0));
    if ($retry_after > 0 && !headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'code' => $error->get_error_code(),
        'message' => $error->get_error_message(),
        'scope' => (string) ($error_data['scope'] ?? ''),
        'retry_after' => $retry_after,
    ], 429);
}

function ll_tools_wordset_games_speaking_transcription_rate_limit_config(): array {
    $config = (array) apply_filters('ll_tools_wordset_games_speaking_transcription_rate_limit_config', [
        'user' => [
            'short' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_limit', 90),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_window', 5 * MINUTE_IN_SECONDS),
            ],
            'daily' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_daily_limit', 1500),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_daily_window', DAY_IN_SECONDS),
            ],
            'weekly' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', 6000),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_weekly_window', 7 * DAY_IN_SECONDS),
            ],
        ],
        'ip' => [
            'short' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_limit', 500),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_window', 10 * MINUTE_IN_SECONDS),
            ],
            'daily' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', 8000),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_daily_window', DAY_IN_SECONDS),
            ],
            'weekly' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', 30000),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_weekly_window', 7 * DAY_IN_SECONDS),
            ],
        ],
    ]);

    $normalize_rule = static function ($rule, int $default_limit, int $default_window): array {
        $rule = is_array($rule) ? $rule : [];
        return [
            'limit' => max(0, (int) ($rule['limit'] ?? $default_limit)),
            'window' => max(MINUTE_IN_SECONDS, (int) ($rule['window'] ?? $default_window)),
        ];
    };

    $normalized = [
        'user' => [
            'short' => $normalize_rule($config['user']['short'] ?? null, 90, 5 * MINUTE_IN_SECONDS),
            'daily' => $normalize_rule($config['user']['daily'] ?? null, 1500, DAY_IN_SECONDS),
            'weekly' => $normalize_rule($config['user']['weekly'] ?? null, 6000, 7 * DAY_IN_SECONDS),
        ],
        'ip' => [
            'short' => $normalize_rule($config['ip']['short'] ?? null, 500, 10 * MINUTE_IN_SECONDS),
            'daily' => $normalize_rule($config['ip']['daily'] ?? null, 8000, DAY_IN_SECONDS),
            'weekly' => $normalize_rule($config['ip']['weekly'] ?? null, 30000, 7 * DAY_IN_SECONDS),
        ],
    ];

    $normalized['user_limit'] = (int) $normalized['user']['short']['limit'];
    $normalized['user_window'] = (int) $normalized['user']['short']['window'];
    $normalized['ip_limit'] = (int) $normalized['ip']['short']['limit'];
    $normalized['ip_window'] = (int) $normalized['ip']['short']['window'];

    return $normalized;
}

function ll_tools_wordset_games_normalize_ip($candidate): string {
    $candidate = trim((string) $candidate);
    if ($candidate === '') {
        return '';
    }

    if (strpos($candidate, ',') !== false) {
        foreach (array_map('trim', explode(',', $candidate)) as $part) {
            $normalized = ll_tools_wordset_games_normalize_ip($part);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return '';
    }

    $candidate = trim($candidate, "[] \t\n\r\0\x0B");
    if (substr_count($candidate, ':') === 1 && strpos($candidate, '.') !== false) {
        $segments = explode(':', $candidate, 2);
        if (count($segments) === 2 && filter_var($segments[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $candidate = $segments[0];
        }
    }

    return filter_var($candidate, FILTER_VALIDATE_IP) ? $candidate : '';
}

function ll_tools_wordset_games_get_client_ip(): string {
    $candidates = (array) apply_filters('ll_tools_wordset_games_speaking_ip_candidates', [
        isset($_SERVER['REMOTE_ADDR']) ? wp_unslash((string) $_SERVER['REMOTE_ADDR']) : '',
    ]);

    foreach ($candidates as $candidate) {
        $normalized = ll_tools_wordset_games_normalize_ip($candidate);
        if ($normalized !== '') {
            return $normalized;
        }
    }

    return '';
}

function ll_tools_wordset_games_speaking_transcription_rate_limit_key(string $scope, string $window_key, string $identifier): string {
    return 'll_tools_speaking_txn_rl_' . sanitize_key($scope) . '_' . sanitize_key($window_key) . '_' . substr(md5($identifier), 0, 24);
}

function ll_tools_wordset_games_speaking_transcription_rate_limit_bucket(string $scope, string $window_key, string $identifier): array {
    if ($identifier === '') {
        return [
            'attempts' => 0,
            'expires_at' => 0,
        ];
    }

    $stored = get_transient(ll_tools_wordset_games_speaking_transcription_rate_limit_key($scope, $window_key, $identifier));
    if (!is_array($stored)) {
        return [
            'attempts' => max(0, (int) $stored),
            'expires_at' => 0,
        ];
    }

    return [
        'attempts' => max(0, (int) ($stored['attempts'] ?? 0)),
        'expires_at' => max(0, (int) ($stored['expires_at'] ?? 0)),
    ];
}

function ll_tools_wordset_games_get_speaking_transcription_bucket_status(string $scope, string $identifier, array $rules): array {
    $resolved_rules = is_array($rules) ? $rules : [];
    $window_keys = ['short', 'daily', 'weekly'];
    $windows = [];
    $limited_window = '';

    foreach ($window_keys as $window_key) {
        $rule = is_array($resolved_rules[$window_key] ?? null) ? $resolved_rules[$window_key] : [];
        $limit = max(0, (int) ($rule['limit'] ?? 0));
        $window = max(MINUTE_IN_SECONDS, (int) ($rule['window'] ?? MINUTE_IN_SECONDS));
        $bucket = ll_tools_wordset_games_speaking_transcription_rate_limit_bucket($scope, $window_key, $identifier);
        $retry_after = 0;
        if (!empty($bucket['expires_at']) && (int) $bucket['expires_at'] > time()) {
            $retry_after = max(1, (int) $bucket['expires_at'] - time());
        }

        $windows[$window_key] = [
            'scope' => $scope,
            'window_key' => $window_key,
            'identifier' => $identifier,
            'limited' => ($identifier !== '' && $limit > 0 && (int) $bucket['attempts'] >= $limit),
            'attempts' => (int) $bucket['attempts'],
            'limit' => $limit,
            'window' => $window,
            'retry_after' => $retry_after,
        ];

        if ($limited_window === '' && !empty($windows[$window_key]['limited'])) {
            $limited_window = $window_key;
        }
    }

    $limited_status = ($limited_window !== '') ? $windows[$limited_window] : [];

    return [
        'scope' => $scope,
        'identifier' => $identifier,
        'limited' => ($limited_window !== ''),
        'window_key' => $limited_window,
        'attempts' => max(0, (int) ($limited_status['attempts'] ?? 0)),
        'limit' => max(0, (int) ($limited_status['limit'] ?? 0)),
        'window' => max(MINUTE_IN_SECONDS, (int) ($limited_status['window'] ?? MINUTE_IN_SECONDS)),
        'retry_after' => max(0, (int) ($limited_status['retry_after'] ?? 0)),
        'windows' => $windows,
    ];
}

function ll_tools_wordset_games_record_speaking_transcription_bucket_attempt(string $scope, string $window_key, string $identifier, int $window): array {
    if ($identifier === '') {
        return [
            'attempts' => 0,
            'expires_at' => 0,
        ];
    }

    $bucket = ll_tools_wordset_games_speaking_transcription_rate_limit_bucket($scope, $window_key, $identifier);
    $attempts = max(0, (int) ($bucket['attempts'] ?? 0)) + 1;
    // Later attempts must not push an active daily or weekly window forward.
    $now = time();
    $expires_at = $bucket['expires_at'] > $now ? $bucket['expires_at'] : $now + max(MINUTE_IN_SECONDS, $window);

    set_transient(
        ll_tools_wordset_games_speaking_transcription_rate_limit_key($scope, $window_key, $identifier),
        [
            'attempts' => $attempts,
            'expires_at' => $expires_at,
        ],
        $expires_at - $now
    );

    return [
        'attempts' => $attempts,
        'expires_at' => $expires_at,
    ];
}

function ll_tools_wordset_games_reset_speaking_transcription_rate_limit(int $user_id = 0, string $ip = ''): void {
    $config = ll_tools_wordset_games_speaking_transcription_rate_limit_config();
    $window_keys = ['short', 'daily', 'weekly'];
    $uid = max(0, (int) $user_id);
    if ($uid > 0) {
        foreach ($window_keys as $window_key) {
            if (!empty($config['user'][$window_key])) {
                delete_transient(ll_tools_wordset_games_speaking_transcription_rate_limit_key('user', $window_key, (string) $uid));
            }
        }
    }

    $normalized_ip = ($ip !== '') ? ll_tools_wordset_games_normalize_ip($ip) : '';
    if ($normalized_ip !== '') {
        foreach ($window_keys as $window_key) {
            if (!empty($config['ip'][$window_key])) {
                delete_transient(ll_tools_wordset_games_speaking_transcription_rate_limit_key('ip', $window_key, $normalized_ip));
            }
        }
    }
}

function ll_tools_wordset_games_speaking_transcription_rate_limit_message(string $scope = '', string $window_key = ''): string {
    if ($scope === 'ip') {
        if ($window_key === 'daily') {
            return __('The daily speaking limit for this connection has been reached. Please try again tomorrow.', 'll-tools-text-domain');
        }
        if ($window_key === 'weekly') {
            return __('The weekly speaking limit for this connection has been reached. Please try again in a few days.', 'll-tools-text-domain');
        }
        return __('Too many speaking attempts from this connection. Please wait a few minutes and try again.', 'll-tools-text-domain');
    }

    if ($window_key === 'daily') {
        return __('The daily speaking limit for this account has been reached. Please try again tomorrow.', 'll-tools-text-domain');
    }
    if ($window_key === 'weekly') {
        return __('The weekly speaking limit for this account has been reached. Please try again in a few days.', 'll-tools-text-domain');
    }

    return __('Too many speaking attempts in a short time. Please wait a few minutes and try again.', 'll-tools-text-domain');
}

function ll_tools_wordset_games_get_speaking_transcription_rate_limit_status(int $user_id = 0, string $ip = ''): array {
    $config = ll_tools_wordset_games_speaking_transcription_rate_limit_config();
    $uid = max(0, (int) $user_id);
    $normalized_ip = ($ip !== '') ? ll_tools_wordset_games_normalize_ip($ip) : ll_tools_wordset_games_get_client_ip();

    $user_status = ll_tools_wordset_games_get_speaking_transcription_bucket_status(
        'user',
        $uid > 0 ? (string) $uid : '',
        (array) ($config['user'] ?? [])
    );
    $ip_status = ll_tools_wordset_games_get_speaking_transcription_bucket_status(
        'ip',
        $normalized_ip,
        (array) ($config['ip'] ?? [])
    );

    $limited_status = [];
    if (!empty($user_status['limited'])) {
        $limited_status = $user_status;
    } elseif (!empty($ip_status['limited'])) {
        $limited_status = $ip_status;
    }

    return [
        'limited' => !empty($limited_status),
        'scope' => (string) ($limited_status['scope'] ?? ''),
        'window_key' => (string) ($limited_status['window_key'] ?? ''),
        'retry_after' => max(0, (int) ($limited_status['retry_after'] ?? 0)),
        'message' => ll_tools_wordset_games_speaking_transcription_rate_limit_message(
            (string) ($limited_status['scope'] ?? ''),
            (string) ($limited_status['window_key'] ?? '')
        ),
        'user' => $user_status,
        'ip' => $ip_status,
    ];
}

function ll_tools_wordset_games_record_speaking_transcription_attempt(int $user_id = 0, string $ip = ''): array {
    $config = ll_tools_wordset_games_speaking_transcription_rate_limit_config();
    $uid = max(0, (int) $user_id);
    $normalized_ip = ($ip !== '') ? ll_tools_wordset_games_normalize_ip($ip) : ll_tools_wordset_games_get_client_ip();

    foreach (['short', 'daily', 'weekly'] as $window_key) {
        $user_rule = is_array($config['user'][$window_key] ?? null) ? $config['user'][$window_key] : [];
        if ($uid > 0 && (int) ($user_rule['limit'] ?? 0) > 0) {
            ll_tools_wordset_games_record_speaking_transcription_bucket_attempt(
                'user',
                $window_key,
                (string) $uid,
                (int) ($user_rule['window'] ?? MINUTE_IN_SECONDS)
            );
        }

        $ip_rule = is_array($config['ip'][$window_key] ?? null) ? $config['ip'][$window_key] : [];
        if ($normalized_ip !== '' && (int) ($ip_rule['limit'] ?? 0) > 0) {
            ll_tools_wordset_games_record_speaking_transcription_bucket_attempt(
                'ip',
                $window_key,
                $normalized_ip,
                (int) ($ip_rule['window'] ?? MINUTE_IN_SECONDS)
            );
        }
    }

    return ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($uid, $normalized_ip);
}

function ll_tools_wordset_games_record_stt_api_call(int $user_id, int $wordset_id, string $provider, array $args = []): void {
    if (!function_exists('ll_tools_record_server_progress_event')) {
        return;
    }

    $uid = max(0, $user_id);
    if ($uid <= 0) {
        return;
    }

    $word_id = max(0, (int) ($args['word_id'] ?? 0));
    $payload = [
        'source' => 'wordset_speaking_game',
        'provider' => sanitize_key($provider),
        'target_field' => sanitize_key((string) ($args['target_field'] ?? '')),
    ];

    ll_tools_record_server_progress_event($uid, [
        'event_type' => 'stt_api_call',
        'mode' => 'practice',
        'word_id' => $word_id,
        'wordset_id' => max(0, $wordset_id),
        'payload' => $payload,
    ]);
}

function ll_tools_wordset_games_require_speaking_permissions(): void {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    if (function_exists('ll_tools_user_study_can_access')) {
        if (!ll_tools_user_study_can_access()) {
            wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
        }
    } elseif (!current_user_can('read')) {
        wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
    }
    check_ajax_referer('ll_user_study', 'nonce');
}

function ll_tools_wordset_games_validate_speaking_wordset_request(): array {
    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    if ($wordset_id <= 0) {
        return [null, new WP_Error('invalid_wordset', __('Invalid word set.', 'll-tools-text-domain'))];
    }

    $wordset_term = get_term($wordset_id, 'wordset');
    if (!($wordset_term instanceof WP_Term) || is_wp_error($wordset_term)) {
        return [null, new WP_Error('invalid_wordset', __('Word set not found.', 'll-tools-text-domain'))];
    }

    if (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_term)) {
        return [null, new WP_Error('forbidden', __('You do not have permission.', 'll-tools-text-domain'))];
    }
    if (function_exists('ll_tools_user_can_access_wordset_speaking_games') && !ll_tools_user_can_access_wordset_speaking_games($wordset_term, get_current_user_id())) {
        return [null, new WP_Error('forbidden', __('You do not have permission.', 'll-tools-text-domain'))];
    }

    $config = function_exists('ll_tools_get_wordset_speaking_game_config')
        ? ll_tools_get_wordset_speaking_game_config([$wordset_id], true)
        : [];
    if (empty($config['enabled'])) {
        return [null, new WP_Error('speaking_disabled', __('Speaking practice is not enabled for this word set.', 'll-tools-text-domain'))];
    }

    return [$wordset_id, $config];
}

function ll_tools_wordset_games_transcribe_attempt_ajax(): void {
    ll_tools_wordset_games_require_speaking_permissions();

    [$wordset_id, $config_or_error] = ll_tools_wordset_games_validate_speaking_wordset_request();
    if (is_wp_error($config_or_error)) {
        wp_send_json_error([
            'code' => $config_or_error->get_error_code(),
            'message' => $config_or_error->get_error_message(),
        ], 400);
    }

    $config = (array) $config_or_error;
    $provider = sanitize_key((string) ($config['provider'] ?? ''));
    if (!in_array($provider, ['assemblyai', 'hosted_api'], true)) {
        wp_send_json_error([
            'code' => 'provider_unsupported',
            'message' => __('This speaking set is not configured for server-side transcription.', 'll-tools-text-domain'),
        ], 400);
    }

    $rate_limit_status = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status(get_current_user_id());
    if (!empty($rate_limit_status['limited'])) {
        $retry_after = max(0, (int) ($rate_limit_status['retry_after'] ?? 0));
        if ($retry_after > 0 && !headers_sent()) {
            header('Retry-After: ' . $retry_after);
        }

        wp_send_json_error([
            'code' => 'rate_limited',
            'message' => (string) ($rate_limit_status['message'] ?? ll_tools_wordset_games_speaking_transcription_rate_limit_message()),
            'scope' => (string) ($rate_limit_status['scope'] ?? ''),
            'retry_after' => $retry_after,
        ], 429);
    }

    if (empty($_FILES['audio']) || !is_array($_FILES['audio']) || empty($_FILES['audio']['tmp_name'])) {
        wp_send_json_error([
            'code' => 'missing_audio',
            'message' => __('Missing audio file.', 'll-tools-text-domain'),
        ], 400);
    }

    $upload_validation = ll_tools_validate_recording_upload_file((array) $_FILES['audio']);
    if (empty($upload_validation['valid'])) {
        wp_send_json_error([
            'code' => 'invalid_audio',
            'message' => (string) ($upload_validation['error'] ?? __('Invalid audio upload.', 'll-tools-text-domain')),
        ], (int) ($upload_validation['status'] ?? 400));
    }

    $error = ll_tools_wordset_games_reserve_transcription_attempt();
    if (is_wp_error($error)) {
        ll_tools_wordset_games_send_speaking_rate_limit_error($error);
    }

    $text = '';
    if ($provider === 'assemblyai') {
        if (!function_exists('ll_tools_assemblyai_transcribe_audio_file')) {
            wp_send_json_error([
                'code' => 'assemblyai_unavailable',
                'message' => __('AssemblyAI integration is not available.', 'll-tools-text-domain'),
            ], 500);
        }

        $assemblyai_request = is_array($config['assemblyai_request'] ?? null)
            ? $config['assemblyai_request']
            : [];
        $language_code = sanitize_key((string) ($assemblyai_request['language_code'] ?? ''));
        ll_tools_wordset_games_record_stt_api_call(get_current_user_id(), $wordset_id, $provider, [
            'word_id' => isset($_POST['word_id']) ? (int) $_POST['word_id'] : 0,
            'target_field' => (string) ($config['target'] ?? 'recording_text'),
        ]);
        $result = ll_tools_assemblyai_transcribe_audio_file((string) $_FILES['audio']['tmp_name'], $language_code, $assemblyai_request);
        if (is_wp_error($result)) {
            wp_send_json_error([
                'code' => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ], 400);
        }

        $text = trim((string) ($result['text'] ?? ''));
    } else {
        $service = function_exists('ll_tools_get_wordset_transcription_service_config')
            ? ll_tools_get_wordset_transcription_service_config([$wordset_id], true)
            : [];
        $endpoint = trim((string) ($service['local_endpoint'] ?? ''));
        $token = function_exists('ll_tools_get_wordset_transcription_api_token')
            ? ll_tools_get_wordset_transcription_api_token([$wordset_id], true)
            : '';
        $word_id = isset($_POST['word_id']) ? (int) $_POST['word_id'] : 0;
        $word_title = isset($_POST['word_title']) ? sanitize_text_field(wp_unslash((string) $_POST['word_title'])) : '';
        $target_field = (($service['target_field'] ?? '') === 'recording_ipa') ? 'recording_ipa' : 'recording_text';
        ll_tools_wordset_games_record_stt_api_call(get_current_user_id(), $wordset_id, $provider, [
            'word_id' => $word_id,
            'target_field' => $target_field,
        ]);
        $result = ll_tools_remote_stt_transcribe_audio_file($endpoint, (string) $_FILES['audio']['tmp_name'], [
            'token' => $token,
            'filename' => sanitize_file_name((string) ($_FILES['audio']['name'] ?? 'speaking-attempt.webm')),
            'fields' => [
                'wordset_id' => (string) $wordset_id,
                'word_id' => $word_id > 0 ? (string) $word_id : '',
                'word_title' => $word_title,
                'recording_type' => 'speaking_attempt',
                'target_field' => $target_field,
            ],
        ]);
        if (is_wp_error($result)) {
            wp_send_json_error([
                'code' => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ], 400);
        }

        $text = trim((string) ($result['transcript'] ?? ''));
    }

    $normalize_target_field = sanitize_key((string) ($config['target'] ?? 'recording_text'));
    $normalize_language_code = ($normalize_target_field === 'recording_ipa')
        ? ''
        : ll_tools_wordset_games_get_text_comparison_language_code($wordset_id);
    $text = ll_tools_wordset_games_prepare_stt_result_text($text, $normalize_target_field, $normalize_language_code);

    wp_send_json_success([
        'wordset_id' => $wordset_id,
        'provider' => $provider,
        'status' => 'completed',
        'transcript' => $text,
        'text' => $text,
        'assemblyai_profile' => (string) ($config['assemblyai_profile'] ?? ''),
        'normalized_transcript' => ll_tools_wordset_games_normalize_speaking_text($text, $normalize_target_field, $normalize_language_code),
    ]);
}
add_action('wp_ajax_ll_wordset_speaking_game_transcribe_attempt', 'll_tools_wordset_games_transcribe_attempt_ajax');

function ll_tools_wordset_games_score_attempt_ajax(): void {
    ll_tools_wordset_games_require_speaking_permissions();

    [$wordset_id, $config_or_error] = ll_tools_wordset_games_validate_speaking_wordset_request();
    if (is_wp_error($config_or_error)) {
        wp_send_json_error([
            'code' => $config_or_error->get_error_code(),
            'message' => $config_or_error->get_error_message(),
        ], 400);
    }

    $word_id = isset($_POST['word_id']) ? (int) $_POST['word_id'] : 0;
    $transcript = isset($_POST['transcript']) ? wp_unslash((string) $_POST['transcript']) : '';
    if ($word_id <= 0 || trim($transcript) === '') {
        wp_send_json_error([
            'code' => 'missing_data',
            'message' => __('Missing word or transcript.', 'll-tools-text-domain'),
        ], 400);
    }

    $target_field = sanitize_key((string) ($_POST['target_field'] ?? ''));
    $result = ll_tools_wordset_games_score_speaking_transcript($wordset_id, $word_id, $transcript, $target_field);
    if (is_wp_error($result)) {
        if ($result->get_error_code() === 'rate_limited') {
            ll_tools_wordset_games_send_speaking_rate_limit_error($result);
        }
        wp_send_json_error([
            'code' => $result->get_error_code(),
            'message' => $result->get_error_message(),
        ], 400);
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_ll_wordset_speaking_game_score_attempt', 'll_tools_wordset_games_score_attempt_ajax');

function ll_tools_wordset_games_match_attempt_ajax(): void {
    ll_tools_wordset_games_require_speaking_permissions();

    [$wordset_id, $config_or_error] = ll_tools_wordset_games_validate_speaking_wordset_request();
    if (is_wp_error($config_or_error)) {
        wp_send_json_error([
            'code' => $config_or_error->get_error_code(),
            'message' => $config_or_error->get_error_message(),
        ], 400);
    }

    $transcript = isset($_POST['transcript']) ? wp_unslash((string) $_POST['transcript']) : '';
    $word_ids = isset($_POST['word_ids']) ? (array) $_POST['word_ids'] : [];
    if (trim($transcript) === '' || empty($word_ids)) {
        wp_send_json_error([
            'code' => 'missing_data',
            'message' => __('Missing active words or transcript.', 'll-tools-text-domain'),
        ], 400);
    }

    $target_field = sanitize_key((string) ($_POST['target_field'] ?? ''));
    $candidate_count = count(array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    }))));
    $candidate_cap = ll_tools_wordset_games_speaking_match_candidate_cap();
    if ($candidate_count > $candidate_cap) {
        wp_send_json_error([
            'code' => 'too_many_candidates',
            'message' => sprintf(
                /* translators: %d: maximum candidate word count */
                __('Too many active words were provided. Maximum is %d.', 'll-tools-text-domain'),
                $candidate_cap
            ),
            'candidate_count' => $candidate_count,
            'max_candidates' => $candidate_cap,
        ], 400);
    }

    $result = ll_tools_wordset_games_score_best_speaking_match($wordset_id, $word_ids, $transcript, $target_field);
    if (is_wp_error($result)) {
        if ($result->get_error_code() === 'rate_limited') {
            ll_tools_wordset_games_send_speaking_rate_limit_error($result);
        }
        $error_data = $result->get_error_data();
        $error_data = is_array($error_data) ? $error_data : [];
        wp_send_json_error([
            'code' => $result->get_error_code(),
            'message' => $result->get_error_message(),
            'candidate_count' => (int) ($error_data['candidate_count'] ?? 0),
            'max_candidates' => (int) ($error_data['max_candidates'] ?? 0),
        ], 400);
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_ll_wordset_speaking_game_match_attempt', 'll_tools_wordset_games_match_attempt_ajax');

function ll_tools_wordset_games_validate_catalog_request(): array {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    if (!ll_tools_user_study_can_access()) {
        wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
    }
    check_ajax_referer('ll_user_study', 'nonce');

    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    if ($wordset_id <= 0) {
        wp_send_json_error(['message' => __('Invalid word set.', 'll-tools-text-domain')], 400);
    }

    $wordset_term = get_term($wordset_id, 'wordset');
    if (!($wordset_term instanceof WP_Term) || is_wp_error($wordset_term)) {
        wp_send_json_error(['message' => __('Word set not found.', 'll-tools-text-domain')], 404);
    }
    if (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_term)) {
        wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
    }

    return [$wordset_id, $wordset_term];
}

function ll_tools_wordset_games_send_lineup_source_incomplete_error(): void {
    $retry_after = max(1, min(60, (int) apply_filters(
        'll_tools_wordset_games_lineup_source_incomplete_retry_after',
        2
    )));
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'code' => 'source_incomplete',
        'message' => __('Game is unavailable right now.', 'll-tools-text-domain'),
        'retryable' => true,
        'retry_after' => $retry_after,
        'game_slug' => 'line-up',
    ], 503);
}

function ll_tools_wordset_games_build_launch_entry(string $slug, int $wordset_id, int $user_id = 0): ?array {
    $slug = sanitize_key($slug);
    $catalog = ll_tools_wordset_games_base_catalog();
    $uid = (int) ($user_id ?: get_current_user_id());

    if ($slug === 'space-shooter' || $slug === 'bubble-pop') {
        $launch_pool = ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $uid, $slug);
        $minimum = (int) ($launch_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
        $base_entry = isset($catalog[$slug]) && is_array($catalog[$slug]) ? $catalog[$slug] : [
            'slug' => $slug,
            'title' => '',
            'description' => '',
        ];
        $available_count = (int) ($launch_pool['available_word_count'] ?? 0);
        $launch_word_cap = $slug === 'space-shooter'
            ? ll_tools_wordset_games_space_shooter_launch_word_cap()
            : ll_tools_wordset_games_bubble_pop_launch_word_cap();

        return array_merge($base_entry, [
            'minimum_word_count' => $minimum,
            'available_word_count' => $available_count,
            'launch_word_cap' => (int) ($launch_pool['launch_word_cap'] ?? max($minimum, $launch_word_cap)),
            'launch_word_count' => count((array) ($launch_pool['words'] ?? [])),
            'launchable' => !empty($launch_pool['launchable']),
            'reason_code' => $available_count >= $minimum ? '' : 'not_enough_words',
            'category_ids' => isset($launch_pool['category_ids']) && is_array($launch_pool['category_ids']) ? $launch_pool['category_ids'] : [],
            'words' => isset($launch_pool['words']) && is_array($launch_pool['words']) ? $launch_pool['words'] : [],
        ]);
    }

    if ($slug === 'unscramble') {
        $unscramble_pool = ll_tools_wordset_games_build_unscramble_pool($wordset_id, $uid);
        $available_count = (int) ($unscramble_pool['available_word_count'] ?? 0);
        if ($available_count <= 0) {
            return null;
        }

        return [
            'slug' => 'unscramble',
            'title' => __('Unscramble', 'll-tools-text-domain'),
            'description' => __('See the clue. Put the letters back in order.', 'll-tools-text-domain'),
            'minimum_word_count' => (int) ($unscramble_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()),
            'available_word_count' => $available_count,
            'minimum_tile_count' => ll_tools_wordset_games_unscramble_min_tile_count(),
            'maximum_tile_count' => ll_tools_wordset_games_unscramble_max_tile_count(),
            'maximum_unit_count' => ll_tools_wordset_games_unscramble_max_unit_count(),
            'launch_word_cap' => (int) ($unscramble_pool['launch_word_cap'] ?? ll_tools_wordset_games_unscramble_launch_word_cap()),
            'launch_word_count' => (int) ($unscramble_pool['launch_word_count'] ?? 0),
            'launchable' => $available_count >= (int) ($unscramble_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()),
            'reason_code' => $available_count >= (int) ($unscramble_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count())
                ? ''
                : 'not_enough_words',
            'category_ids' => isset($unscramble_pool['category_ids']) && is_array($unscramble_pool['category_ids']) ? $unscramble_pool['category_ids'] : [],
            'words' => isset($unscramble_pool['words']) && is_array($unscramble_pool['words']) ? $unscramble_pool['words'] : [],
        ];
    }

    if ($slug === 'line-up') {
        $lineup_pool = ll_tools_wordset_games_build_lineup_pool($wordset_id, $uid);
        $available_sequence_count = (int) ($lineup_pool['available_sequence_count'] ?? 0);
        $enabled_category_count = (int) ($lineup_pool['enabled_category_count'] ?? 0);
        $source_complete = !array_key_exists('source_complete', $lineup_pool)
            || !empty($lineup_pool['source_complete']);
        if ($source_complete && $available_sequence_count <= 0 && $enabled_category_count <= 0) {
            return null;
        }

        return [
            'slug' => 'line-up',
            'title' => __('Line Up', 'll-tools-text-domain'),
            'description' => __('Put the cards in the correct order.', 'll-tools-text-domain'),
            'minimum_word_count' => 1,
            'minimum_sequence_count' => 1,
            'minimum_sequence_length' => (int) ($lineup_pool['minimum_sequence_length'] ?? ll_tools_wordset_games_lineup_min_sequence_length()),
            'available_word_count' => $available_sequence_count,
            'available_sequence_count' => $available_sequence_count,
            'available_sequence_count_is_exact' => $source_complete
                && !empty($lineup_pool['available_sequence_count_is_exact']),
            'enabled_category_count' => $enabled_category_count,
            'launch_word_cap' => (int) ($lineup_pool['launch_sequence_cap'] ?? ll_tools_wordset_games_lineup_launch_sequence_cap()),
            'launch_sequence_cap' => (int) ($lineup_pool['launch_sequence_cap'] ?? ll_tools_wordset_games_lineup_launch_sequence_cap()),
            'launch_word_count' => (int) ($lineup_pool['launch_sequence_count'] ?? 0),
            'launch_sequence_count' => (int) ($lineup_pool['launch_sequence_count'] ?? 0),
            'sequence_word_cap' => (int) ($lineup_pool['sequence_word_cap'] ?? ll_tools_wordset_games_lineup_launch_word_cap()),
            'launchable' => $source_complete && $available_sequence_count > 0,
            'source_complete' => $source_complete,
            'retryable' => !$source_complete && !empty($lineup_pool['retryable']),
            'source_operation' => sanitize_key((string) ($lineup_pool['source_operation'] ?? '')),
            'reason_code' => $source_complete && $available_sequence_count > 0
                ? ''
                : (string) ($lineup_pool['reason_code'] ?? 'lineup_not_configured'),
            'category_ids' => isset($lineup_pool['category_ids']) && is_array($lineup_pool['category_ids']) ? $lineup_pool['category_ids'] : [],
            'sequences' => isset($lineup_pool['sequences']) && is_array($lineup_pool['sequences']) ? $lineup_pool['sequences'] : [],
        ];
    }

    if ($slug === 'speaking-practice') {
        $speaking_pool = ll_tools_wordset_games_build_speaking_launch_pool($wordset_id, $uid, 'speaking-practice', false);
        if (empty($speaking_pool['enabled']) || empty($speaking_pool['service_enabled'])) {
            return null;
        }

        $available_words = isset($speaking_pool['words']) && is_array($speaking_pool['words'])
            ? array_values(array_filter($speaking_pool['words'], 'is_array'))
            : [];
        $minimum = (int) ($speaking_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
        $available_count = (int) ($speaking_pool['available_word_count'] ?? count($available_words));
        $launch_word_cap = (int) ($speaking_pool['launch_word_cap'] ?? ll_tools_wordset_games_speaking_practice_launch_word_cap());
        $launch_words = $available_words;

        return [
            'slug' => 'speaking-practice',
            'title' => __('Speaking Practice', 'll-tools-text-domain'),
            'description' => __('Say the word aloud. Compare what you said to the target text.', 'll-tools-text-domain'),
            'minimum_word_count' => $minimum,
            'available_word_count' => $available_count,
            'launch_word_cap' => $launch_word_cap,
            'launch_word_count' => (int) ($speaking_pool['launch_word_count'] ?? count($launch_words)),
            'launchable' => $available_count >= $minimum,
            'reason_code' => $available_count >= $minimum
                ? ''
                : (!empty($speaking_pool['reason_code']) ? (string) ($speaking_pool['reason_code']) : 'not_enough_learned_words'),
            'category_ids' => isset($speaking_pool['category_ids']) && is_array($speaking_pool['category_ids']) ? $speaking_pool['category_ids'] : [],
            'words' => $launch_words,
            'target_field' => (string) ($speaking_pool['target_field'] ?? ''),
            'target_label' => (string) ($speaking_pool['target_label'] ?? ''),
            'provider' => (string) ($speaking_pool['provider'] ?? ''),
            'provider_label' => (string) ($speaking_pool['provider_label'] ?? ''),
            'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($speaking_pool['provider'] ?? ''), (string) ($speaking_pool['local_endpoint'] ?? '')),
        ];
    }

    if ($slug === 'speaking-stack') {
        $speaking_stack_pool = ll_tools_wordset_games_build_speaking_launch_pool($wordset_id, $uid, 'speaking-stack', true);
        if (empty($speaking_stack_pool['enabled']) || empty($speaking_stack_pool['service_enabled'])) {
            return null;
        }

        $available_words = isset($speaking_stack_pool['words']) && is_array($speaking_stack_pool['words'])
            ? array_values(array_filter($speaking_stack_pool['words'], 'is_array'))
            : [];
        $minimum = (int) ($speaking_stack_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
        $available_count = (int) ($speaking_stack_pool['available_word_count'] ?? count($available_words));
        $launch_word_cap = (int) ($speaking_stack_pool['launch_word_cap'] ?? ll_tools_wordset_games_speaking_stack_launch_word_cap());
        $launch_words = $available_words;

        return [
            'slug' => 'speaking-stack',
            'title' => __('Word Stack', 'll-tools-text-domain'),
            'description' => __('Say the picture before the stack reaches the top.', 'll-tools-text-domain'),
            'minimum_word_count' => $minimum,
            'available_word_count' => $available_count,
            'launch_word_cap' => $launch_word_cap,
            'launch_word_count' => (int) ($speaking_stack_pool['launch_word_count'] ?? count($launch_words)),
            'launchable' => $available_count >= $minimum,
            'reason_code' => $available_count >= $minimum
                ? ''
                : (!empty($speaking_stack_pool['reason_code']) ? (string) ($speaking_stack_pool['reason_code']) : 'not_enough_learned_words'),
            'category_ids' => isset($speaking_stack_pool['category_ids']) && is_array($speaking_stack_pool['category_ids']) ? $speaking_stack_pool['category_ids'] : [],
            'words' => $launch_words,
            'target_field' => (string) ($speaking_stack_pool['target_field'] ?? ''),
            'target_label' => (string) ($speaking_stack_pool['target_label'] ?? ''),
            'provider' => (string) ($speaking_stack_pool['provider'] ?? ''),
            'provider_label' => (string) ($speaking_stack_pool['provider_label'] ?? ''),
            'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($speaking_stack_pool['provider'] ?? ''), (string) ($speaking_stack_pool['local_endpoint'] ?? '')),
        ];
    }

    return null;
}

function ll_tools_wordset_games_bootstrap_ajax(): void {
    [$wordset_id] = ll_tools_wordset_games_validate_catalog_request();
    $games = ll_tools_wordset_games_build_catalog($wordset_id, get_current_user_id(), false);
    $lineup_entry = isset($games['line-up']) && is_array($games['line-up']) ? $games['line-up'] : null;
    if (is_array($lineup_entry) && array_key_exists('source_complete', $lineup_entry) && empty($lineup_entry['source_complete'])) {
        ll_tools_wordset_games_send_lineup_source_incomplete_error();
    }

    wp_send_json_success([
        'wordset_id' => $wordset_id,
        'games' => $games,
        'speaking_hidden_notice' => ll_tools_wordset_games_get_speaking_hidden_notice($wordset_id, get_current_user_id()),
    ]);
}
add_action('wp_ajax_ll_wordset_games_bootstrap', 'll_tools_wordset_games_bootstrap_ajax');

function ll_tools_wordset_games_launch_ajax(): void {
    [$wordset_id] = ll_tools_wordset_games_validate_catalog_request();

    $game_slug = isset($_POST['game_slug']) ? sanitize_key(wp_unslash((string) $_POST['game_slug'])) : '';
    if ($game_slug === '') {
        wp_send_json_error(['message' => __('Invalid game.', 'll-tools-text-domain')], 400);
    }

    $entry = ll_tools_wordset_games_build_launch_entry($game_slug, $wordset_id, get_current_user_id());
    if (!is_array($entry)) {
        wp_send_json_error(['message' => __('Game is unavailable right now.', 'll-tools-text-domain')], 404);
    }
    if (
        $game_slug === 'line-up'
        && array_key_exists('source_complete', $entry)
        && empty($entry['source_complete'])
    ) {
        ll_tools_wordset_games_send_lineup_source_incomplete_error();
    }

    wp_send_json_success([
        'wordset_id' => $wordset_id,
        'game' => $entry,
    ]);
}
add_action('wp_ajax_ll_wordset_games_launch', 'll_tools_wordset_games_launch_ajax');
