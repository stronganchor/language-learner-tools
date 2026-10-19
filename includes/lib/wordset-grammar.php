<?php
if (!defined('WPINC')) { die; }

/**
 * Wordset grammar options, presentation, and bounded label rewrites.
 *
 * Loaded by wordset-taxonomy.php at the original grammar block boundary.
 * Keep public helper names and rewrite hook registration stable.
 */

function ll_tools_wordset_strip_variation_selectors(string $value): string {
    return str_replace(["\u{FE0E}", "\u{FE0F}"], '', $value);
}

function ll_tools_wordset_get_gender_legacy_default_options(): array {
    return ['Masculine', 'Feminine'];
}

function ll_tools_wordset_get_gender_default_options(): array {
    return ['♂', '♀'];
}

function ll_tools_wordset_get_gender_color_defaults(): array {
    return [
        'masculine' => '#1D4D99',
        'feminine' => '#EC4899',
        'other' => '#6B7280',
    ];
}

function ll_tools_wordset_get_gender_colors(int $wordset_id): array {
    $defaults = ll_tools_wordset_get_gender_color_defaults();
    if ($wordset_id <= 0) {
        return $defaults;
    }

    $out = $defaults;
    foreach (array_keys($defaults) as $role) {
        $raw = (string) get_term_meta($wordset_id, 'll_wordset_gender_color_' . $role, true);
        $color = sanitize_hex_color($raw);
        if ($color) {
            $out[$role] = strtoupper($color);
        }
    }
    return $out;
}

function ll_tools_wordset_get_gender_symbol_meta_key(string $role): string {
    $role = strtolower(trim($role));
    if ($role !== 'masculine' && $role !== 'feminine') {
        return '';
    }
    return 'll_wordset_gender_symbol_' . $role;
}

function ll_tools_wordset_get_gender_symbol_allowed_html(): array {
    return [
        'svg' => [
            'xmlns' => true,
            'viewbox' => true,
            'viewBox' => true,
            'width' => true,
            'height' => true,
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'stroke-linecap' => true,
            'stroke-linejoin' => true,
            'role' => true,
            'aria-label' => true,
            'focusable' => true,
            'class' => true,
            'style' => true,
        ],
        'g' => [
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'stroke-linecap' => true,
            'stroke-linejoin' => true,
            'transform' => true,
            'class' => true,
            'style' => true,
        ],
        'path' => [
            'd' => true,
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'stroke-linecap' => true,
            'stroke-linejoin' => true,
            'transform' => true,
            'class' => true,
            'style' => true,
        ],
        'circle' => [
            'cx' => true,
            'cy' => true,
            'r' => true,
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'class' => true,
            'style' => true,
        ],
        'ellipse' => [
            'cx' => true,
            'cy' => true,
            'rx' => true,
            'ry' => true,
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'class' => true,
            'style' => true,
        ],
        'rect' => [
            'x' => true,
            'y' => true,
            'width' => true,
            'height' => true,
            'rx' => true,
            'ry' => true,
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'class' => true,
            'style' => true,
            'transform' => true,
        ],
        'line' => [
            'x1' => true,
            'y1' => true,
            'x2' => true,
            'y2' => true,
            'stroke' => true,
            'stroke-width' => true,
            'stroke-linecap' => true,
            'stroke-linejoin' => true,
            'class' => true,
            'style' => true,
            'transform' => true,
        ],
        'polyline' => [
            'points' => true,
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'stroke-linecap' => true,
            'stroke-linejoin' => true,
            'class' => true,
            'style' => true,
            'transform' => true,
        ],
        'polygon' => [
            'points' => true,
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'stroke-linecap' => true,
            'stroke-linejoin' => true,
            'class' => true,
            'style' => true,
            'transform' => true,
        ],
        'defs' => [],
        'title' => [],
        'desc' => [],
    ];
}

function ll_tools_wordset_gender_symbol_is_svg(string $value): bool {
    $value = trim($value);
    if ($value === '') {
        return false;
    }
    $lc = strtolower($value);
    return (strpos($lc, '<svg') !== false) && (strpos($lc, '</svg>') !== false);
}

function ll_tools_wordset_sanitize_gender_symbol_raw($raw): string {
    if (!is_string($raw)) {
        return '';
    }
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }

    if (strpos($raw, '<') !== false) {
        $svg = wp_kses($raw, ll_tools_wordset_get_gender_symbol_allowed_html());
        $svg = trim($svg);
        if (ll_tools_wordset_gender_symbol_is_svg($svg)) {
            return $svg;
        }
    }

    $text = wp_strip_all_tags($raw, true);
    $text = preg_replace('/[\r\n\t]+/u', ' ', (string) $text);
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }

    return ll_tools_wordset_strip_variation_selectors($text);
}

function ll_tools_wordset_get_default_gender_symbol(string $role): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
    }

    $role = strtolower(trim($role));
    if ($role !== 'masculine' && $role !== 'feminine') {
        return '';
    }
    if (isset($cache[$role])) {
        return $cache[$role];
    }

    $path = ($role === 'masculine')
        ? LL_TOOLS_BASE_PATH . 'media/gender-masculine-default.svg'
        : LL_TOOLS_BASE_PATH . 'media/gender-feminine-default.svg';
    $svg = '';
    if (file_exists($path)) {
        $svg = trim((string) file_get_contents($path));
    }
    $svg = ll_tools_wordset_sanitize_gender_symbol_raw($svg);
    if (!ll_tools_wordset_gender_symbol_is_svg($svg)) {
        if ($role === 'masculine') {
            $svg = '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><circle cx="9" cy="15" r="5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M13 11l6-6M19 5h-3M19 5v3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
        } else {
            $svg = '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><circle cx="12" cy="9" r="5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 14v7M9 18h6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
        }
    }
    $cache[$role] = $svg;
    return $cache[$role];
}

function ll_tools_wordset_get_gender_symbol(int $wordset_id, string $role): string {
    $role = strtolower(trim($role));
    if ($role !== 'masculine' && $role !== 'feminine') {
        return '';
    }
    if ($wordset_id <= 0) {
        return ll_tools_wordset_get_default_gender_symbol($role);
    }

    $meta_key = ll_tools_wordset_get_gender_symbol_meta_key($role);
    if ($meta_key === '') {
        return ll_tools_wordset_get_default_gender_symbol($role);
    }
    $raw = (string) get_term_meta($wordset_id, $meta_key, true);
    $sanitized = ll_tools_wordset_sanitize_gender_symbol_raw($raw);
    if ($sanitized === '') {
        return ll_tools_wordset_get_default_gender_symbol($role);
    }
    return $sanitized;
}

function ll_tools_wordset_hex_to_rgb(string $hex): array {
    $hex = trim($hex);
    if ($hex === '') {
        return [107, 114, 128];
    }
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
        return [107, 114, 128];
    }
    return [
        hexdec(substr($hex, 0, 2)),
        hexdec(substr($hex, 2, 2)),
        hexdec(substr($hex, 4, 2)),
    ];
}

function ll_tools_wordset_build_gender_style_string(string $color): string {
    $color = strtoupper((string) sanitize_hex_color($color));
    if ($color === '') {
        $color = '#6B7280';
    }
    [$r, $g, $b] = ll_tools_wordset_hex_to_rgb($color);
    $bg = sprintf('rgba(%d,%d,%d,0.14)', $r, $g, $b);
    $border = sprintf('rgba(%d,%d,%d,0.38)', $r, $g, $b);

    return '--ll-gender-accent:' . $color . ';--ll-gender-bg:' . $bg . ';--ll-gender-border:' . $border . ';';
}

function ll_tools_wordset_get_gender_role_aliases(): array {
    return [
        'masculine' => ['masculine', 'masc', 'male', 'm', '♂'],
        'feminine' => ['feminine', 'fem', 'female', 'f', '♀'],
    ];
}

function ll_tools_wordset_get_gender_role_for_option(string $option, int $index = -1, array $options = []): string {
    $clean = ll_tools_wordset_strip_variation_selectors(trim($option));
    $key = strtolower($clean);
    if ($key !== '') {
        $aliases = ll_tools_wordset_get_gender_role_aliases();
        foreach ($aliases as $role => $variants) {
            foreach ($variants as $variant) {
                if ($key === strtolower(ll_tools_wordset_strip_variation_selectors((string) $variant))) {
                    return $role;
                }
            }
        }
    }

    if ($index === 0) {
        return 'masculine';
    }
    if ($index === 1) {
        return 'feminine';
    }
    return 'other';
}

function ll_tools_wordset_normalize_gender_options($raw): array {
    if (is_string($raw)) {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $lines = preg_split("/[\r\n]+/", $raw);
        if ($lines && count($lines) === 1 && strpos($lines[0], ',') !== false) {
            $lines = preg_split('/\s*,\s*/', $lines[0]);
        }
        $raw = $lines ?: [];
    }

    if (!is_array($raw)) {
        return [];
    }

    $options = [];
    $seen = [];
    foreach ($raw as $option) {
        $option = sanitize_text_field($option);
        $option = ll_tools_wordset_strip_variation_selectors($option);
        $option = trim($option);
        if ($option === '') {
            continue;
        }
        $key = strtolower($option);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $options[] = $option;
    }

    return $options;
}

function ll_tools_wordset_gender_options_equal(array $left, array $right): bool {
    if (count($left) !== count($right)) {
        return false;
    }
    foreach ($left as $index => $value) {
        if (!array_key_exists($index, $right)) {
            return false;
        }
        if ((string) $value !== (string) $right[$index]) {
            return false;
        }
    }
    return true;
}

function ll_tools_wordset_build_gender_update_map(array $old_options, array $new_options): array {
    $map = [];
    $lookup = [];
    foreach ($new_options as $index => $value) {
        $normalized = ll_tools_wordset_strip_variation_selectors((string) $value);
        $lookup[strtolower($normalized)] = $index;
    }
    foreach ($old_options as $index => $value) {
        $normalized = ll_tools_wordset_strip_variation_selectors((string) $value);
        $key = strtolower($normalized);
        if (isset($lookup[$key])) {
            $map[$key] = $new_options[$lookup[$key]];
        } elseif (array_key_exists($index, $new_options)) {
            $map[$key] = $new_options[$index];
        } else {
            $map[$key] = '';
        }
    }
    return $map;
}

function ll_tools_wordset_get_grammar_rewrite_states(): array {
    $states = get_option(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, []);
    return is_array($states) ? $states : [];
}

function ll_tools_wordset_get_grammar_rewrite_state(int $wordset_id): array {
    $states = ll_tools_wordset_get_grammar_rewrite_states();
    return isset($states[$wordset_id]) && is_array($states[$wordset_id]) ? $states[$wordset_id] : [];
}

function ll_tools_wordset_schedule_grammar_rewrite(): void {
    if (!wp_next_scheduled(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK)) {
        wp_schedule_single_event(time() + 1, LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK);
    }
}

function ll_tools_wordset_queue_grammar_rewrite(
    int $wordset_id,
    string $meta_key,
    array $map,
    bool $strip_variation_selectors = false
): array {
    $allowed_meta_keys = [
        'll_grammatical_gender',
        'll_grammatical_plurality',
        'll_verb_tense',
        'll_verb_mood',
    ];
    if ($wordset_id <= 0 || !in_array($meta_key, $allowed_meta_keys, true)) {
        return [];
    }

    $normalized_map = [];
    foreach ($map as $old_value => $new_value) {
        $old_value = strtolower(trim((string) $old_value));
        if ($old_value !== '') {
            $normalized_map[$old_value] = (string) $new_value;
        }
    }
    if (empty($normalized_map)) {
        return [];
    }

    $now = time();
    $states = ll_tools_wordset_get_grammar_rewrite_states();
    foreach ($states as $state_wordset_id => $state) {
        if (!is_array($state)) {
            unset($states[$state_wordset_id]);
            continue;
        }
        $completed_at = (int) ($state['completed_at'] ?? 0);
        if ($completed_at > 0 && $completed_at < ($now - 7 * DAY_IN_SECONDS)) {
            unset($states[$state_wordset_id]);
        }
    }

    $state = isset($states[$wordset_id]) && is_array($states[$wordset_id]) ? $states[$wordset_id] : [];
    if (empty($state) || in_array((string) ($state['status'] ?? ''), ['completed', 'failed'], true)) {
        $state = [
            'status' => 'queued',
            'tasks' => [],
            'processed' => 0,
            'updated' => 0,
            'queued_at' => $now,
            'updated_at' => $now,
            'completed_at' => 0,
            'message' => '',
        ];
    }

    $state['tasks'][] = [
        'task_id' => wp_generate_uuid4(),
        'meta_key' => $meta_key,
        'map' => $normalized_map,
        'strip_variation_selectors' => $strip_variation_selectors,
        'cursor' => 0,
        'processed' => 0,
        'updated' => 0,
        'status' => 'queued',
    ];
    $state['status'] = 'queued';
    $state['updated_at'] = $now;
    $state['completed_at'] = 0;
    $state['message'] = '';
    $states[$wordset_id] = $state;
    update_option(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $states, false);
    ll_tools_wordset_schedule_grammar_rewrite();

    return $state;
}

function ll_tools_wordset_grammar_rewrite_category_ids(array $word_ids): array {
    global $wpdb;

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids))));
    if (empty($word_ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($word_ids), '%d'));
    $params = array_merge(['word-category'], $word_ids);
    $sql = $wpdb->prepare(
        "SELECT DISTINCT tt.term_id
         FROM {$wpdb->term_relationships} tr
         INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
         WHERE tt.taxonomy = %s
           AND tr.object_id IN ({$placeholders})",
        $params
    );

    return array_values(array_filter(array_map('intval', (array) $wpdb->get_col($sql))));
}

function ll_tools_wordset_run_grammar_rewrite_batch(): array {
    global $wpdb;

    if (get_transient(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_LOCK)) {
        return [];
    }
    set_transient(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_LOCK, 1, 5 * MINUTE_IN_SECONDS);

    $states = ll_tools_wordset_get_grammar_rewrite_states();
    $active_wordset_id = 0;
    foreach ($states as $wordset_id => $candidate) {
        if (is_array($candidate) && in_array((string) ($candidate['status'] ?? ''), ['queued', 'running'], true)) {
            $active_wordset_id = (int) $wordset_id;
            break;
        }
    }
    if ($active_wordset_id <= 0) {
        delete_transient(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_LOCK);
        return [];
    }

    $state = $states[$active_wordset_id];
    $state['status'] = 'running';
    $state['message'] = '';
    $state['updated_at'] = time();
    $states[$active_wordset_id] = $state;
    update_option(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $states, false);

    try {
        $task_index = null;
        foreach ((array) ($state['tasks'] ?? []) as $index => $task) {
            if (is_array($task) && (string) ($task['status'] ?? '') !== 'completed') {
                $task_index = (int) $index;
                break;
            }
        }
        if ($task_index === null) {
            $state['status'] = 'completed';
            $state['completed_at'] = time();
        } else {
            $task = $state['tasks'][$task_index];
            $batch_size = (int) apply_filters('ll_tools_wordset_grammar_rewrite_batch_size', 100, $active_wordset_id, $task);
            $batch_size = max(1, min(250, $batch_size));
            $word_ids = array_values(array_filter(array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT p.ID
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
                 INNER JOIN {$wpdb->term_taxonomy} tt
                    ON tt.term_taxonomy_id = tr.term_taxonomy_id
                   AND tt.taxonomy = 'wordset'
                   AND tt.term_id = %d
                 INNER JOIN {$wpdb->postmeta} pm
                    ON pm.post_id = p.ID
                   AND pm.meta_key = %s
                 WHERE p.post_type = 'words'
                   AND p.ID > %d
                 ORDER BY p.ID ASC
                 LIMIT %d",
                $active_wordset_id,
                (string) $task['meta_key'],
                (int) ($task['cursor'] ?? 0),
                $batch_size + 1
            )))));
            $has_more = count($word_ids) > $batch_size;
            $batch_ids = array_slice($word_ids, 0, $batch_size);
            $changed_word_ids = [];
            foreach ($batch_ids as $word_id) {
                $current = trim((string) get_post_meta($word_id, (string) $task['meta_key'], true));
                if ($current === '') {
                    continue;
                }
                $lookup_value = !empty($task['strip_variation_selectors'])
                    ? ll_tools_wordset_strip_variation_selectors($current)
                    : $current;
                $lookup_key = strtolower($lookup_value);
                $map = (array) ($task['map'] ?? []);
                if (!array_key_exists($lookup_key, $map)) {
                    continue;
                }
                $new_value = (string) $map[$lookup_key];
                if ($new_value === '') {
                    delete_post_meta($word_id, (string) $task['meta_key']);
                    $changed_word_ids[] = $word_id;
                } elseif ($new_value !== $current) {
                    update_post_meta($word_id, (string) $task['meta_key'], $new_value);
                    $changed_word_ids[] = $word_id;
                }
            }

            if (!empty($changed_word_ids) && function_exists('ll_tools_bump_word_quiz_cache_for_words')) {
                ll_tools_bump_word_quiz_cache_for_words($changed_word_ids);
            }

            $processed_count = count($batch_ids);
            $updated_count = count($changed_word_ids);
            if (!empty($batch_ids)) {
                $task['cursor'] = (int) end($batch_ids);
            }
            $task['processed'] = (int) ($task['processed'] ?? 0) + $processed_count;
            $task['updated'] = (int) ($task['updated'] ?? 0) + $updated_count;
            $state['processed'] = (int) ($state['processed'] ?? 0) + $processed_count;
            $state['updated'] = (int) ($state['updated'] ?? 0) + $updated_count;
            if ($has_more) {
                $task['status'] = 'queued';
                $state['status'] = 'queued';
            } else {
                $task['status'] = 'completed';
                $has_pending_tasks = false;
                foreach ((array) $state['tasks'] as $index => $pending_task) {
                    if ((int) $index !== $task_index && (string) ($pending_task['status'] ?? '') !== 'completed') {
                        $has_pending_tasks = true;
                        break;
                    }
                }
                $state['status'] = $has_pending_tasks ? 'queued' : 'completed';
                if (!$has_pending_tasks) {
                    $state['completed_at'] = time();
                }
            }
            $state['tasks'][$task_index] = $task;
        }
    } catch (Throwable $error) {
        $state['status'] = 'failed';
        $state['completed_at'] = time();
        $state['message'] = sanitize_text_field($error->getMessage());
    } finally {
        delete_transient(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_LOCK);
    }

    $latest_states = ll_tools_wordset_get_grammar_rewrite_states();
    $latest_state = isset($latest_states[$active_wordset_id]) && is_array($latest_states[$active_wordset_id])
        ? $latest_states[$active_wordset_id]
        : [];
    $known_task_ids = [];
    foreach ((array) ($state['tasks'] ?? []) as $known_task) {
        $task_id = (string) ($known_task['task_id'] ?? '');
        if ($task_id !== '') {
            $known_task_ids[$task_id] = true;
        }
    }
    foreach ((array) ($latest_state['tasks'] ?? []) as $latest_task) {
        $task_id = (string) ($latest_task['task_id'] ?? '');
        if ($task_id !== '' && !isset($known_task_ids[$task_id])) {
            $state['tasks'][] = $latest_task;
            $state['status'] = 'queued';
            $state['completed_at'] = 0;
            $known_task_ids[$task_id] = true;
        }
    }

    $state['updated_at'] = time();
    $states = $latest_states;
    $states[$active_wordset_id] = $state;
    update_option(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION, $states, false);
    if ($state['status'] === 'queued') {
        ll_tools_wordset_schedule_grammar_rewrite();
    } else {
        foreach ($states as $candidate) {
            if (is_array($candidate) && in_array((string) ($candidate['status'] ?? ''), ['queued', 'running'], true)) {
                ll_tools_wordset_schedule_grammar_rewrite();
                break;
            }
        }
    }

    return $state;
}
add_action(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK, 'll_tools_wordset_run_grammar_rewrite_batch');

function ll_tools_wordset_render_grammar_rewrite_notice(): void {
    if (!current_user_can('view_ll_tools') || !function_exists('get_current_screen')) {
        return;
    }
    $screen = get_current_screen();
    if (!$screen || (string) ($screen->taxonomy ?? '') !== 'wordset') {
        return;
    }

    $now = time();
    foreach (ll_tools_wordset_get_grammar_rewrite_states() as $wordset_id => $state) {
        if (!is_array($state)) {
            continue;
        }
        $status = (string) ($state['status'] ?? '');
        $completed_at = (int) ($state['completed_at'] ?? 0);
        if (!in_array($status, ['queued', 'running', 'failed'], true)
            && !($status === 'completed' && $completed_at >= ($now - DAY_IN_SECONDS))) {
            continue;
        }

        $class = $status === 'failed' ? 'notice notice-error' : 'notice notice-info';
        if ($status === 'completed') {
            $message = sprintf(
                __('Grammar label update completed for wordset #%1$d: %2$d words checked, %3$d updated.', 'll-tools-text-domain'),
                (int) $wordset_id,
                (int) ($state['processed'] ?? 0),
                (int) ($state['updated'] ?? 0)
            );
        } elseif ($status === 'failed') {
            $message = sprintf(
                __('Grammar label update failed for wordset #%1$d after checking %2$d words: %3$s', 'll-tools-text-domain'),
                (int) $wordset_id,
                (int) ($state['processed'] ?? 0),
                (string) ($state['message'] ?? '')
            );
        } else {
            $message = sprintf(
                __('Grammar label update is queued or running for wordset #%1$d: %2$d words checked, %3$d updated.', 'll-tools-text-domain'),
                (int) $wordset_id,
                (int) ($state['processed'] ?? 0),
                (int) ($state['updated'] ?? 0)
            );
        }
        echo '<div class="' . esc_attr($class) . '"><p>' . esc_html($message) . '</p></div>';
    }
}
add_action('admin_notices', 'll_tools_wordset_render_grammar_rewrite_notice');

function ll_tools_wordset_sync_gender_values(int $wordset_id, array $old_options, array $new_options, array $legacy_options = []): void {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return;
    }

    $old_options = ll_tools_wordset_normalize_gender_options($old_options);
    $new_options = ll_tools_wordset_normalize_gender_options($new_options);
    if (empty($new_options)) {
        $new_options = ll_tools_wordset_get_gender_default_options();
    }

    $map = ll_tools_wordset_build_gender_update_map($old_options, $new_options);
    if (!empty($legacy_options)) {
        $legacy_map = ll_tools_wordset_build_gender_update_map($legacy_options, $new_options);
        foreach ($legacy_map as $key => $value) {
            if (!array_key_exists($key, $map)) {
                $map[$key] = $value;
            }
        }
    }
    if (empty($map)) {
        return;
    }

    ll_tools_wordset_queue_grammar_rewrite(
        $wordset_id,
        'll_grammatical_gender',
        $map,
        true
    );
}

function ll_tools_wordset_has_grammatical_gender(int $wordset_id, ?bool &$complete = null): bool {
    global $wpdb;

    $complete = true;
    if ($wordset_id <= 0) {
        return false;
    }
    $wpdb->last_error = '';
    $enabled = (bool) get_term_meta($wordset_id, 'll_wordset_has_gender', true);
    if ($wpdb->last_error !== '') {
        $complete = false;
        return false;
    }
    return $enabled;
}

function ll_tools_wordset_hide_lesson_text_for_non_text_quiz(int $wordset_id): bool {
    if ($wordset_id <= 0) {
        return false;
    }
    return (bool) get_term_meta($wordset_id, 'll_wordset_hide_lesson_text_for_non_text_quiz', true);
}

function ll_tools_wordset_get_gender_options(int $wordset_id, ?bool &$complete = null): array {
    global $wpdb;

    $complete = true;
    $wordset_id = (int) $wordset_id;
    $wpdb->last_error = '';
    $raw = $wordset_id > 0 ? get_term_meta($wordset_id, 'll_wordset_gender_options', true) : [];
    if ($wpdb->last_error !== '') {
        $complete = false;
        return ll_tools_wordset_get_gender_default_options();
    }
    $options = ll_tools_wordset_normalize_gender_options($raw);
    if (empty($options)) {
        $options = ll_tools_wordset_get_gender_default_options();
    }
    return $options;
}

function ll_tools_wordset_normalize_gender_value_for_options(string $value, array $options): string {
    $clean = ll_tools_wordset_strip_variation_selectors(trim($value));
    if ($clean === '') {
        return '';
    }

    $lookup = [];
    foreach ($options as $option) {
        $opt_clean = ll_tools_wordset_strip_variation_selectors(trim((string) $option));
        if ($opt_clean === '') {
            continue;
        }
        $lookup[strtolower($opt_clean)] = $opt_clean;
    }
    $key = strtolower($clean);
    if (isset($lookup[$key])) {
        return $lookup[$key];
    }

    $desired_role = '';
    $aliases = ll_tools_wordset_get_gender_role_aliases();
    foreach ($aliases as $role => $variants) {
        foreach ($variants as $variant) {
            $variant_key = strtolower(ll_tools_wordset_strip_variation_selectors((string) $variant));
            if ($variant_key !== '' && $key === $variant_key) {
                $desired_role = $role;
                break 2;
            }
        }
    }

    if ($desired_role !== '') {
        foreach ($options as $index => $option) {
            $role = ll_tools_wordset_get_gender_role_for_option((string) $option, (int) $index, $options);
            if ($role === $desired_role) {
                $opt_clean = ll_tools_wordset_strip_variation_selectors(trim((string) $option));
                if ($opt_clean !== '') {
                    return $opt_clean;
                }
            }
        }
    }

    return $clean;
}

function ll_tools_wordset_format_gender_display_label(string $value): string {
    $clean = ll_tools_wordset_strip_variation_selectors(trim($value));
    if ($clean === '♂' || $clean === '♀') {
        return $clean . "\u{FE0E}";
    }
    return $clean;
}

function ll_tools_wordset_get_gender_label(int $wordset_id, string $value): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $options = ll_tools_wordset_get_gender_options($wordset_id);
    $normalized = ll_tools_wordset_normalize_gender_value_for_options($value, $options);
    if ($normalized === '') {
        return '';
    }
    return ll_tools_wordset_format_gender_display_label($normalized);
}

function ll_tools_wordset_get_gender_role_for_value(int $wordset_id, string $value, array $options = []): string {
    $value = ll_tools_wordset_strip_variation_selectors(trim($value));
    if ($value === '') {
        return 'other';
    }

    if (empty($options)) {
        $options = ll_tools_wordset_get_gender_options($wordset_id);
    }
    $normalized = ll_tools_wordset_normalize_gender_value_for_options($value, $options);
    $needle = strtolower(ll_tools_wordset_strip_variation_selectors(trim($normalized !== '' ? $normalized : $value)));
    if ($needle === '') {
        return 'other';
    }

    foreach ($options as $index => $option) {
        $opt_clean = strtolower(ll_tools_wordset_strip_variation_selectors(trim((string) $option)));
        if ($opt_clean === $needle) {
            return ll_tools_wordset_get_gender_role_for_option((string) $option, (int) $index, $options);
        }
    }

    return ll_tools_wordset_get_gender_role_for_option($value, -1, $options);
}

function ll_tools_wordset_get_gender_visual_config(int $wordset_id): array {
    $options = ll_tools_wordset_get_gender_options($wordset_id);
    $colors = ll_tools_wordset_get_gender_colors($wordset_id);
    $masculine_symbol = ll_tools_wordset_get_gender_symbol($wordset_id, 'masculine');
    $feminine_symbol = ll_tools_wordset_get_gender_symbol($wordset_id, 'feminine');

    $options_out = [];
    foreach ($options as $index => $option) {
        $option = (string) $option;
        if ($option === '') {
            continue;
        }
        $normalized = ll_tools_wordset_normalize_gender_value_for_options($option, $options);
        if ($normalized === '') {
            $normalized = ll_tools_wordset_strip_variation_selectors($option);
        }
        $role = ll_tools_wordset_get_gender_role_for_option($option, (int) $index, $options);
        $color = (string) ($colors[$role] ?? $colors['other']);

        if ($role === 'masculine' || $role === 'feminine') {
            $symbol = ($role === 'masculine') ? $masculine_symbol : $feminine_symbol;
            $symbol_type = ll_tools_wordset_gender_symbol_is_svg($symbol) ? 'svg' : 'text';
            $symbol_value = ($symbol_type === 'svg')
                ? $symbol
                : ll_tools_wordset_format_gender_display_label($symbol);
        } else {
            $symbol_type = 'text';
            $symbol_value = ll_tools_wordset_format_gender_display_label($option);
        }

        $options_out[] = [
            'value' => $option,
            'normalized' => strtolower(ll_tools_wordset_strip_variation_selectors(trim((string) $normalized))),
            'label' => ll_tools_wordset_format_gender_display_label($option),
            'role' => $role,
            'color' => $color,
            'style' => ll_tools_wordset_build_gender_style_string($color),
            'symbol' => [
                'type' => $symbol_type,
                'value' => $symbol_value,
            ],
        ];
    }

    return [
        'colors' => $colors,
        'symbols' => [
            'masculine' => [
                'type' => ll_tools_wordset_gender_symbol_is_svg($masculine_symbol) ? 'svg' : 'text',
                'value' => ll_tools_wordset_gender_symbol_is_svg($masculine_symbol)
                    ? $masculine_symbol
                    : ll_tools_wordset_format_gender_display_label($masculine_symbol),
            ],
            'feminine' => [
                'type' => ll_tools_wordset_gender_symbol_is_svg($feminine_symbol) ? 'svg' : 'text',
                'value' => ll_tools_wordset_gender_symbol_is_svg($feminine_symbol)
                    ? $feminine_symbol
                    : ll_tools_wordset_format_gender_display_label($feminine_symbol),
            ],
        ],
        'options' => $options_out,
    ];
}

function ll_tools_wordset_get_gender_display_data(int $wordset_id, string $value): array {
    $value = trim($value);
    if ($value === '') {
        return [
            'value' => '',
            'label' => '',
            'role' => 'other',
            'color' => ll_tools_wordset_get_gender_color_defaults()['other'],
            'style' => '',
            'html' => '',
        ];
    }

    $options = ll_tools_wordset_get_gender_options($wordset_id);
    $normalized = ll_tools_wordset_normalize_gender_value_for_options($value, $options);
    if ($normalized === '') {
        $normalized = ll_tools_wordset_strip_variation_selectors($value);
    }

    $label = ll_tools_wordset_format_gender_display_label($normalized);
    $role = ll_tools_wordset_get_gender_role_for_value($wordset_id, $normalized, $options);
    $colors = ll_tools_wordset_get_gender_colors($wordset_id);
    $color = (string) ($colors[$role] ?? $colors['other']);
    $style = ll_tools_wordset_build_gender_style_string($color);

    $symbol_html = '';
    if ($role === 'masculine' || $role === 'feminine') {
        $symbol_raw = ll_tools_wordset_get_gender_symbol($wordset_id, $role);
        if (ll_tools_wordset_gender_symbol_is_svg($symbol_raw)) {
            $symbol_html = '<span class="ll-gender-symbol ll-gender-symbol--svg" aria-hidden="true">' . $symbol_raw . '</span>';
        } else {
            $symbol_text = ll_tools_wordset_format_gender_display_label($symbol_raw);
            if ($symbol_text === '') {
                $symbol_text = $label;
            }
            $symbol_html = '<span class="ll-gender-symbol ll-gender-symbol--text" aria-hidden="true">' . esc_html($symbol_text) . '</span>';
        }
    } else {
        $symbol_html = '<span class="ll-gender-symbol ll-gender-symbol--text" aria-hidden="true">' . esc_html($label) . '</span>';
    }

    $symbol_html .= '<span class="screen-reader-text">' . esc_html($label) . '</span>';

    return [
        'value' => $normalized,
        'label' => $label,
        'role' => $role,
        'color' => $color,
        'style' => $style,
        'html' => $symbol_html,
    ];
}

function ll_tools_wordset_get_plurality_default_options(): array {
    return ['Singular', 'Plural'];
}

function ll_tools_wordset_normalize_plurality_options($raw): array {
    return ll_tools_wordset_normalize_gender_options($raw);
}

function ll_tools_wordset_plurality_options_equal(array $left, array $right): bool {
    return ll_tools_wordset_gender_options_equal($left, $right);
}

function ll_tools_wordset_build_plurality_update_map(array $old_options, array $new_options): array {
    return ll_tools_wordset_build_gender_update_map($old_options, $new_options);
}

function ll_tools_wordset_sync_plurality_values(int $wordset_id, array $old_options, array $new_options): void {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return;
    }

    $old_options = ll_tools_wordset_normalize_plurality_options($old_options);
    $new_options = ll_tools_wordset_normalize_plurality_options($new_options);
    if (empty($new_options)) {
        $new_options = ll_tools_wordset_get_plurality_default_options();
    }

    $map = ll_tools_wordset_build_plurality_update_map($old_options, $new_options);
    if (empty($map)) {
        return;
    }

    ll_tools_wordset_queue_grammar_rewrite($wordset_id, 'll_grammatical_plurality', $map);
}

function ll_tools_wordset_has_plurality(int $wordset_id): bool {
    if ($wordset_id <= 0) {
        return false;
    }
    return (bool) get_term_meta($wordset_id, 'll_wordset_has_plurality', true);
}

function ll_tools_wordset_get_plurality_options(int $wordset_id): array {
    $wordset_id = (int) $wordset_id;
    $raw = $wordset_id > 0 ? get_term_meta($wordset_id, 'll_wordset_plurality_options', true) : [];
    $options = ll_tools_wordset_normalize_plurality_options($raw);
    if (empty($options)) {
        $options = ll_tools_wordset_get_plurality_default_options();
    }
    return $options;
}

function ll_tools_wordset_get_plurality_label(int $wordset_id, string $value): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $options = ll_tools_wordset_get_plurality_options($wordset_id);
    foreach ($options as $option) {
        if (strcasecmp($option, $value) === 0) {
            return $option;
        }
    }
    return $value;
}

function ll_tools_wordset_get_verb_tense_default_options(): array {
    return ['Present', 'Past', 'Future'];
}

function ll_tools_wordset_normalize_verb_tense_options($raw): array {
    return ll_tools_wordset_normalize_gender_options($raw);
}

function ll_tools_wordset_verb_tense_options_equal(array $left, array $right): bool {
    return ll_tools_wordset_gender_options_equal($left, $right);
}

function ll_tools_wordset_build_verb_tense_update_map(array $old_options, array $new_options): array {
    return ll_tools_wordset_build_gender_update_map($old_options, $new_options);
}

function ll_tools_wordset_sync_verb_tense_values(int $wordset_id, array $old_options, array $new_options): void {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return;
    }

    $old_options = ll_tools_wordset_normalize_verb_tense_options($old_options);
    $new_options = ll_tools_wordset_normalize_verb_tense_options($new_options);
    if (empty($new_options)) {
        $new_options = ll_tools_wordset_get_verb_tense_default_options();
    }

    $map = ll_tools_wordset_build_verb_tense_update_map($old_options, $new_options);
    if (empty($map)) {
        return;
    }

    ll_tools_wordset_queue_grammar_rewrite($wordset_id, 'll_verb_tense', $map);
}

function ll_tools_wordset_has_verb_tense(int $wordset_id): bool {
    if ($wordset_id <= 0) {
        return false;
    }
    return (bool) get_term_meta($wordset_id, 'll_wordset_has_verb_tense', true);
}

function ll_tools_wordset_get_verb_tense_options(int $wordset_id): array {
    $wordset_id = (int) $wordset_id;
    $raw = $wordset_id > 0 ? get_term_meta($wordset_id, 'll_wordset_verb_tense_options', true) : [];
    $options = ll_tools_wordset_normalize_verb_tense_options($raw);
    if (empty($options)) {
        $options = ll_tools_wordset_get_verb_tense_default_options();
    }
    return $options;
}

function ll_tools_wordset_get_verb_tense_label(int $wordset_id, string $value): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $options = ll_tools_wordset_get_verb_tense_options($wordset_id);
    foreach ($options as $option) {
        if (strcasecmp($option, $value) === 0) {
            return $option;
        }
    }
    return $value;
}

function ll_tools_wordset_get_verb_mood_default_options(): array {
    return ['Indicative', 'Imperative', 'Subjunctive'];
}

function ll_tools_wordset_normalize_verb_mood_options($raw): array {
    return ll_tools_wordset_normalize_gender_options($raw);
}

function ll_tools_wordset_verb_mood_options_equal(array $left, array $right): bool {
    return ll_tools_wordset_gender_options_equal($left, $right);
}

function ll_tools_wordset_build_verb_mood_update_map(array $old_options, array $new_options): array {
    return ll_tools_wordset_build_gender_update_map($old_options, $new_options);
}

function ll_tools_wordset_sync_verb_mood_values(int $wordset_id, array $old_options, array $new_options): void {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0) {
        return;
    }

    $old_options = ll_tools_wordset_normalize_verb_mood_options($old_options);
    $new_options = ll_tools_wordset_normalize_verb_mood_options($new_options);
    if (empty($new_options)) {
        $new_options = ll_tools_wordset_get_verb_mood_default_options();
    }

    $map = ll_tools_wordset_build_verb_mood_update_map($old_options, $new_options);
    if (empty($map)) {
        return;
    }

    ll_tools_wordset_queue_grammar_rewrite($wordset_id, 'll_verb_mood', $map);
}

function ll_tools_wordset_has_verb_mood(int $wordset_id): bool {
    if ($wordset_id <= 0) {
        return false;
    }
    return (bool) get_term_meta($wordset_id, 'll_wordset_has_verb_mood', true);
}

function ll_tools_wordset_get_verb_mood_options(int $wordset_id): array {
    $wordset_id = (int) $wordset_id;
    $raw = $wordset_id > 0 ? get_term_meta($wordset_id, 'll_wordset_verb_mood_options', true) : [];
    $options = ll_tools_wordset_normalize_verb_mood_options($raw);
    if (empty($options)) {
        $options = ll_tools_wordset_get_verb_mood_default_options();
    }
    return $options;
}

function ll_tools_wordset_get_verb_mood_label(int $wordset_id, string $value): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $options = ll_tools_wordset_get_verb_mood_options($wordset_id);
    foreach ($options as $option) {
        if (strcasecmp($option, $value) === 0) {
            return $option;
        }
    }
    return $value;
}
