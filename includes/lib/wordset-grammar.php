<?php
if (!defined('WPINC')) { die; }
require_once __DIR__ . '/mutation-job-state.php';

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

/** Read physical checkpoint bytes; option caches cannot coordinate worker/queue writers. */
function ll_tools_wordset_grammar_rewrite_snapshot() {
    global $wpdb;
    $wpdb->last_error = '';
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT option_value, HEX(option_value) AS option_value_hex FROM {$wpdb->options} WHERE option_name = %s",
        LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION
    ), ARRAY_A);
    if ($wpdb->last_error !== '') {
        return ll_tools_mutation_job_recovery_error();
    }
    $states = is_array($row) ? maybe_unserialize($row['option_value']) : [];
    if (!is_array($states)) {
        return ll_tools_mutation_job_recovery_error();
    }
    return ['row' => $row, 'states' => $states];
}

/**
 * Apply an idempotent checkpoint transform against the exact snapshot it read.
 * Queue writers may append while a worker runs; retries merge those appends.
 */
function ll_tools_wordset_grammar_rewrite_mutate_states(callable $transform, array $lease = []) {
    global $wpdb;
    $option = LL_TOOLS_WORDSET_GRAMMAR_REWRITE_STATE_OPTION;
    for ($attempt = 0; $attempt < 8; $attempt++) {
        if ($lease && !ll_tools_mutation_job_owns($lease)) {
            return ll_tools_mutation_job_recovery_error();
        }
        $snapshot = ll_tools_wordset_grammar_rewrite_snapshot();
        if (is_wp_error($snapshot)) { return $snapshot; }
        $before = $snapshot['states'];
        $after = $transform($before);
        if (is_wp_error($after)) { return $after; }
        if (!is_array($after)) { return ll_tools_mutation_job_recovery_error(); }
        if ($after === $before) { return $before; }
        $old_value = is_array($snapshot['row']) ? $before : false;
        $filtered = apply_filters("pre_update_option_{$option}", $after, $old_value, $option);
        $filtered = apply_filters('pre_update_option', $filtered, $option, $old_value);
        if ($filtered !== $after || ($lease && !ll_tools_mutation_job_owns($lease))) {
            return ll_tools_mutation_job_recovery_error();
        }
        $fence = $lease ? ' AND CONNECTION_ID() = %d AND IS_USED_LOCK(%s) = %d' : '';
        $fence_args = $lease ? [(int) $lease['connection_id'], $lease['name'], (int) $lease['connection_id']] : [];
        if (is_array($snapshot['row'])) {
            $sql = $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s, autoload = 'off' WHERE option_name = %s AND BINARY option_value = UNHEX(%s)" . $fence,
                array_merge([maybe_serialize($after), $option, $snapshot['row']['option_value_hex']], $fence_args)
            );
        } else {
            $sql = $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) SELECT %s, %s, 'off' FROM DUAL WHERE 1=1" . $fence,
                array_merge([$option, maybe_serialize($after)], $fence_args)
            );
        }
        $wpdb->last_error = '';
        $written = $wpdb->query($sql);
        $write_failed = $written === false || $wpdb->last_error !== '';
        wp_cache_delete($option, 'options');
        wp_cache_delete('notoptions', 'options');
        wp_cache_delete('alloptions', 'options');
        if ($write_failed || ($lease && !ll_tools_mutation_job_owns($lease))) {
            return ll_tools_mutation_job_recovery_error();
        }
        if ($written !== 1) { continue; }
        if (is_array($snapshot['row'])) {
            do_action("update_option_{$option}", $before, $after, $option);
            do_action('updated_option', $option, $before, $after);
        } else {
            do_action("add_option_{$option}", $option, $after);
            do_action('added_option', $option, $after);
        }
        // A concurrent append may already be present. Reapplying the transform
        // must be a no-op on the readback rather than requiring a stale equality.
        $saved = ll_tools_wordset_grammar_rewrite_snapshot();
        if (is_wp_error($saved)) { return $saved; }
        $verified = $transform($saved['states']);
        if (!is_wp_error($verified) && $verified === $saved['states']) {
            return $saved['states'];
        }
    }
    return ll_tools_mutation_job_recovery_error();
}

function ll_tools_wordset_get_grammar_rewrite_states(): array {
    $snapshot = ll_tools_wordset_grammar_rewrite_snapshot();
    return is_wp_error($snapshot) ? [] : $snapshot['states'];
}

function ll_tools_wordset_get_grammar_rewrite_state(int $wordset_id): array {
    $states = ll_tools_wordset_get_grammar_rewrite_states();
    return isset($states[$wordset_id]) && is_array($states[$wordset_id]) ? $states[$wordset_id] : [];
}

function ll_tools_wordset_schedule_grammar_rewrite(int $delay = 1): void {
    if (!wp_next_scheduled(LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK)) {
        wp_schedule_single_event(time() + max(1, $delay), LL_TOOLS_WORDSET_GRAMMAR_REWRITE_HOOK);
    }
}

function ll_tools_wordset_schedule_pending_grammar_rewrites(array $states): void {
    foreach ($states as $candidate) {
        if (is_array($candidate) && in_array((string) ($candidate['status'] ?? ''), ['queued', 'running'], true)) {
            ll_tools_wordset_schedule_grammar_rewrite();
            return;
        }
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
    $task = [
        'task_id' => wp_generate_uuid4(),
        'meta_key' => $meta_key,
        'map' => $normalized_map,
        'strip_variation_selectors' => $strip_variation_selectors,
        'cursor' => 0,
        'processed' => 0,
        'updated' => 0,
        'status' => 'queued',
    ];
    $saved = ll_tools_wordset_grammar_rewrite_mutate_states(static function (array $states) use ($wordset_id, $now, $task): array {
        foreach ($states as $state_wordset_id => $state) {
            if (!is_array($state)) {
                unset($states[$state_wordset_id]);
                continue;
            }
            $completed_at = (int) ($state['completed_at'] ?? 0);
            if (empty($state['pending_batch']) && $completed_at > 0 && $completed_at < ($now - 7 * DAY_IN_SECONDS)) {
                unset($states[$state_wordset_id]);
            }
        }
        $state = isset($states[$wordset_id]) && is_array($states[$wordset_id]) ? $states[$wordset_id] : [];
        foreach ((array) ($state['tasks'] ?? []) as $existing) {
            if (($existing['task_id'] ?? '') === $task['task_id']) { return $states; }
        }
        if (empty($state) || (empty($state['pending_batch']) && in_array((string) ($state['status'] ?? ''), ['completed', 'failed'], true))) {
            $state = [
                'status' => 'queued', 'tasks' => [], 'processed' => 0, 'updated' => 0,
                'queued_at' => $now, 'updated_at' => $now, 'completed_at' => 0, 'message' => '',
            ];
        }
        $state['tasks'][] = $task;
        // A conflicted pending batch needs explicit recovery, never silent replay.
        if (($state['status'] ?? '') !== 'failed') {
            $state['status'] = 'queued';
            $state['completed_at'] = 0;
            $state['message'] = '';
        }
        $state['updated_at'] = $now;
        $states[$wordset_id] = $state;
        return $states;
    });
    ll_tools_wordset_schedule_grammar_rewrite(is_wp_error($saved) ? 60 : 1);
    return is_wp_error($saved) ? [] : (array) ($saved[$wordset_id] ?? []);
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

/** Read one bounded metadata snapshot, retaining storage bytes for write fences. */
function ll_tools_wordset_grammar_rewrite_meta_rows(array $word_ids, string $meta_key) {
    global $wpdb;
    if (!$word_ids) { return []; }
    $placeholders = implode(',', array_fill(0, count($word_ids), '%d'));
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT meta_id, post_id, meta_value, HEX(meta_value) AS meta_value_hex FROM {$wpdb->postmeta}
         WHERE post_id IN ({$placeholders}) AND meta_key = %s ORDER BY meta_id LIMIT 1001",
        array_merge($word_ids, [$meta_key])
    ), ARRAY_A);
    return $wpdb->last_error !== '' || !is_array($rows) || count($rows) > 1000
        ? ll_tools_mutation_job_recovery_error() : $rows;
}

/** Freeze the next bounded batch before any word metadata can change. */
function ll_tools_wordset_grammar_rewrite_prepare_batch(int $wordset_id, array $task) {
    global $wpdb;
    $batch_size = max(1, min(250, (int) apply_filters('ll_tools_wordset_grammar_rewrite_batch_size', 100, $wordset_id, $task)));
    $wpdb->last_error = '';
    $word_ids = $wpdb->get_col($wpdb->prepare(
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
        $wordset_id, (string) $task['meta_key'], (int) ($task['cursor'] ?? 0), $batch_size + 1
    ));
    if ($wpdb->last_error !== '' || !is_array($word_ids)) { return ll_tools_mutation_job_recovery_error(); }
    $word_ids = array_values(array_filter(array_map('intval', $word_ids)));
    $batch_ids = array_slice($word_ids, 0, $batch_size);
    $rows = ll_tools_wordset_grammar_rewrite_meta_rows($batch_ids, (string) $task['meta_key']);
    if (is_wp_error($rows)) { return $rows; }
    $by_word = [];
    foreach ($rows as $row) { $by_word[(int) $row['post_id']][] = $row; }
    $operations = [];
    foreach ($batch_ids as $word_id) {
        $before = $by_word[$word_id] ?? [];
        $current = trim((string) maybe_unserialize($before[0]['meta_value'] ?? ''));
        if ($current === '') { continue; }
        $lookup_value = !empty($task['strip_variation_selectors']) ? ll_tools_wordset_strip_variation_selectors($current) : $current;
        $lookup_key = strtolower($lookup_value);
        $map = (array) ($task['map'] ?? []);
        if (!array_key_exists($lookup_key, $map)) { continue; }
        $after = (string) $map[$lookup_key];
        if ($after === $current) { continue; }
        $operations[] = ['word_id' => $word_id, 'before' => $before, 'after' => $after];
    }
    return [
        'id' => wp_generate_uuid4(), 'task_id' => (string) $task['task_id'],
        'meta_key' => (string) $task['meta_key'], 'cursor_before' => (int) ($task['cursor'] ?? 0),
        'cursor' => $batch_ids ? (int) end($batch_ids) : (int) ($task['cursor'] ?? 0),
        'processed' => count($batch_ids), 'has_more' => count($word_ids) > $batch_size, 'operations' => $operations,
    ];
}

/** Recheck the frozen batch's wordset boundary without trusting object caches. */
function ll_tools_wordset_grammar_rewrite_scope_sql(int $word_id, int $wordset_id): string {
    global $wpdb;
    return $wpdb->prepare(
        "EXISTS (SELECT 1 FROM {$wpdb->posts} grammar_word
         INNER JOIN {$wpdb->term_relationships} grammar_relationship ON grammar_relationship.object_id = grammar_word.ID
         INNER JOIN {$wpdb->term_taxonomy} grammar_taxonomy ON grammar_taxonomy.term_taxonomy_id = grammar_relationship.term_taxonomy_id
         WHERE grammar_word.ID = %d AND grammar_word.post_type = 'words'
           AND grammar_taxonomy.taxonomy = 'wordset' AND grammar_taxonomy.term_id = %d)",
        $word_id, $wordset_id
    );
}

/** Fence WordPress metadata SQL itself, including its reconnect retry. */
function ll_tools_wordset_grammar_rewrite_fence_query(string $sql, array $lease, array $operation, string $meta_key, int $wordset_id): string {
    global $wpdb;
    $word_id = (int) $operation['word_id'];
    $table = preg_quote($wpdb->postmeta, '/');
    if (!preg_match('/^\s*(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\s+`?' . $table . '`?\s/i', $sql, $match)) { return $sql; }
    $kind = strtoupper(trim($match[1]));
    if ($kind === 'INSERT INTO') {
        if (str_contains($sql, $wpdb->prepare('VALUES (%d, %s,', $word_id, $meta_key))) {
            throw new RuntimeException('grammar_metadata_disappeared');
        }
        return $sql;
    }
    if ($kind === 'UPDATE' && (!preg_match('/`post_id`\s*=\s*' . $word_id . '(?![0-9])/', $sql)
        || !str_contains($sql, $wpdb->prepare('`meta_key` = %s', $meta_key)))) { return $sql; }
    if ($kind === 'DELETE FROM' && !preg_match('/WHERE\s+meta_id\s+IN\s*\(([^)]*)\)/i', $sql)) { return $sql; }
    $owner = $GLOBALS['ll_tools_mutation_job_owners'][$lease['name']] ?? null;
    $fence = $owner === $lease
        ? $wpdb->prepare('CONNECTION_ID() = %d AND IS_USED_LOCK(%s) = %d', (int) $lease['connection_id'], $lease['name'], (int) $lease['connection_id'])
        : '1 = 0';
    $fence .= ' AND ' . ll_tools_wordset_grammar_rewrite_scope_sql($word_id, $wordset_id);
    $preimages = [];
    foreach ($operation['before'] as $row) {
        $value = $row['meta_value_hex'] === null ? 'NULL' : $wpdb->prepare('UNHEX(%s)', $row['meta_value_hex']);
        $preimages[] = $wpdb->prepare('(meta_id = %d AND BINARY meta_value <=> ', (int) $row['meta_id']) . $value . ')';
    }
    $preimage = $preimages ? '(' . implode(' OR ', $preimages) . ')' : '1 = 0';
    if ($kind === 'DELETE FROM') {
        return $sql . $wpdb->prepare(' AND (post_id <> %d OR meta_key <> %s OR (', $word_id, $meta_key) . $fence . ' AND ' . $preimage . '))';
    }
    return $sql . ' AND (' . $fence . ') AND ' . $preimage;
}

function ll_tools_wordset_grammar_rewrite_rows_match_result(array $rows, array $operation): bool {
    if ($operation['after'] === '') { return $rows === []; }
    if (count($rows) !== count($operation['before'])) { return false; }
    $expected = maybe_serialize($operation['after']);
    foreach ($rows as $row) {
        if ((string) $row['meta_value'] !== $expected) { return false; }
    }
    return true;
}

/** Replay only frozen operations; never apply the label map a second time. */
function ll_tools_wordset_grammar_rewrite_apply_operation(array $operation, string $meta_key, array $lease, int $wordset_id) {
    global $wpdb;
    $word_id = (int) $operation['word_id'];
    $wpdb->last_error = '';
    $in_scope = $wpdb->get_var('SELECT ' . ll_tools_wordset_grammar_rewrite_scope_sql($word_id, $wordset_id));
    if ($wpdb->last_error !== '' || $in_scope === null) { return ll_tools_mutation_job_recovery_error(); }
    if ((string) $in_scope !== '1') {
        return new WP_Error('ll_tools_grammar_rewrite_conflict', ll_tools_mutation_job_recovery_error()->get_error_message());
    }
    $rows = ll_tools_wordset_grammar_rewrite_meta_rows([$word_id], $meta_key);
    if (is_wp_error($rows)) { return $rows; }
    if (ll_tools_wordset_grammar_rewrite_rows_match_result($rows, $operation)) { return true; }
    if ($rows !== $operation['before']) {
        return new WP_Error('ll_tools_grammar_rewrite_conflict', ll_tools_mutation_job_recovery_error()->get_error_message());
    }
    if (!ll_tools_mutation_job_owns($lease)) { return ll_tools_mutation_job_recovery_error(); }
    wp_cache_delete($word_id, 'post_meta');
    $fence = static fn(string $sql): string => ll_tools_wordset_grammar_rewrite_fence_query($sql, $lease, $operation, $meta_key, $wordset_id);
    add_filter('query', $fence, PHP_INT_MAX);
    try {
        if ($operation['after'] === '') { delete_post_meta($word_id, $meta_key); }
        else { update_post_meta($word_id, $meta_key, wp_slash($operation['after'])); }
    } finally {
        remove_filter('query', $fence, PHP_INT_MAX);
        wp_cache_delete($word_id, 'post_meta');
    }
    $after = ll_tools_wordset_grammar_rewrite_meta_rows([$word_id], $meta_key);
    return !is_wp_error($after) && ll_tools_mutation_job_owns($lease) && ll_tools_wordset_grammar_rewrite_rows_match_result($after, $operation)
        ? true : ll_tools_mutation_job_recovery_error();
}

function ll_tools_wordset_run_grammar_rewrite_batch(): array {
    $lease = ll_tools_mutation_job_acquire('wordset_grammar_rewrite', 'batch');
    if (is_wp_error($lease)) {
        ll_tools_wordset_schedule_grammar_rewrite(60);
        return [];
    }
    $active_wordset_id = 0;
    $pending = [];
    try {
        $snapshot = ll_tools_wordset_grammar_rewrite_snapshot();
        if (is_wp_error($snapshot)) { ll_tools_wordset_schedule_grammar_rewrite(60); return []; }
        foreach ($snapshot['states'] as $wordset_id => $candidate) {
            if (is_array($candidate) && in_array((string) ($candidate['status'] ?? ''), ['queued', 'running'], true)) {
                $active_wordset_id = (int) $wordset_id;
                break;
            }
        }
        if ($active_wordset_id <= 0) { return []; }
        $state = $snapshot['states'][$active_wordset_id];
        $pending = (array) ($state['pending_batch'] ?? []);
        if (!$pending) {
            $task = null;
            foreach ((array) ($state['tasks'] ?? []) as $candidate) {
                if (is_array($candidate) && ($candidate['status'] ?? '') !== 'completed') { $task = $candidate; break; }
            }
            $pending = $task ? ll_tools_wordset_grammar_rewrite_prepare_batch($active_wordset_id, $task) : [
                'id' => wp_generate_uuid4(), 'task_id' => '', 'meta_key' => '', 'cursor_before' => 0,
                'cursor' => 0, 'processed' => 0, 'has_more' => false, 'operations' => [],
            ];
            if (is_wp_error($pending)) { ll_tools_wordset_schedule_grammar_rewrite(60); return $state; }
            $now = time();
            $saved = ll_tools_wordset_grammar_rewrite_mutate_states(static function (array $states) use ($active_wordset_id, $pending, $now) {
                $current = $states[$active_wordset_id] ?? [];
                if (($current['pending_batch']['id'] ?? '') === $pending['id']) { return $states; }
                if (!empty($current['pending_batch'])) { return ll_tools_mutation_job_recovery_error(); }
                if ($pending['task_id'] !== '') {
                    $matches = array_filter((array) ($current['tasks'] ?? []), static fn($item): bool => ($item['task_id'] ?? '') === $pending['task_id'] && (int) ($item['cursor'] ?? 0) === $pending['cursor_before']);
                    if (!$matches) { return ll_tools_mutation_job_recovery_error(); }
                }
                $current['pending_batch'] = $pending;
                $current['status'] = 'running';
                $current['message'] = '';
                $current['updated_at'] = $now;
                $states[$active_wordset_id] = $current;
                return $states;
            }, $lease);
            if (is_wp_error($saved)) { ll_tools_wordset_schedule_grammar_rewrite(60); return ll_tools_wordset_get_grammar_rewrite_state($active_wordset_id); }
        }
        if (empty($pending['id']) || !is_array($pending['operations'] ?? null) || count($pending['operations']) > 250) {
            throw new RuntimeException('grammar_pending_batch_invalid');
        }
        try {
            foreach ($pending['operations'] as $operation) {
                $result = ll_tools_wordset_grammar_rewrite_apply_operation($operation, (string) $pending['meta_key'], $lease, $active_wordset_id);
                if (is_wp_error($result)) {
                    $now = time();
                    $failed = $result->get_error_code() === 'll_tools_grammar_rewrite_conflict';
                    $saved = ll_tools_wordset_grammar_rewrite_mutate_states(static function (array $states) use ($active_wordset_id, $pending, $now, $failed, $result): array {
                        if (($states[$active_wordset_id]['pending_batch']['id'] ?? '') === $pending['id']) {
                            $states[$active_wordset_id]['status'] = $failed ? 'failed' : 'queued';
                            $states[$active_wordset_id]['message'] = $result->get_error_message();
                            $states[$active_wordset_id]['updated_at'] = $now;
                            $states[$active_wordset_id]['completed_at'] = $failed ? $now : 0;
                        }
                        return $states;
                    }, $lease);
                    if (is_wp_error($saved) || !$failed) {
                        ll_tools_wordset_schedule_grammar_rewrite(60);
                    } else {
                        ll_tools_wordset_schedule_pending_grammar_rewrites($saved);
                    }
                    return ll_tools_wordset_get_grammar_rewrite_state($active_wordset_id);
                }
            }
        } finally {
            if ($pending['operations'] && function_exists('ll_tools_bump_word_quiz_cache_for_words')) {
                ll_tools_bump_word_quiz_cache_for_words(array_column($pending['operations'], 'word_id'));
            }
        }
        $now = time();
        $saved = ll_tools_wordset_grammar_rewrite_mutate_states(static function (array $states) use ($active_wordset_id, $pending, $now) {
            $current = $states[$active_wordset_id] ?? [];
            if (empty($current['pending_batch'])) { return $states; }
            if (($current['pending_batch']['id'] ?? '') !== $pending['id']) { return ll_tools_mutation_job_recovery_error(); }
            foreach ((array) ($current['tasks'] ?? []) as $index => $task) {
                if (($task['task_id'] ?? '') !== $pending['task_id']) { continue; }
                $task['cursor'] = $pending['cursor'];
                $task['processed'] = (int) ($task['processed'] ?? 0) + $pending['processed'];
                $task['updated'] = (int) ($task['updated'] ?? 0) + count($pending['operations']);
                $task['status'] = $pending['has_more'] ? 'queued' : 'completed';
                $current['tasks'][$index] = $task;
                break;
            }
            $current['processed'] = (int) ($current['processed'] ?? 0) + $pending['processed'];
            $current['updated'] = (int) ($current['updated'] ?? 0) + count($pending['operations']);
            unset($current['pending_batch']);
            $remaining = array_filter((array) ($current['tasks'] ?? []), static fn($task): bool => ($task['status'] ?? '') !== 'completed');
            $current['status'] = $remaining ? 'queued' : 'completed';
            $current['completed_at'] = $remaining ? 0 : $now;
            $current['updated_at'] = $now;
            $current['message'] = '';
            $states[$active_wordset_id] = $current;
            return $states;
        }, $lease);
        if (is_wp_error($saved)) { ll_tools_wordset_schedule_grammar_rewrite(60); return ll_tools_wordset_get_grammar_rewrite_state($active_wordset_id); }
        ll_tools_wordset_schedule_pending_grammar_rewrites($saved);
        return (array) ($saved[$active_wordset_id] ?? []);
    } catch (Throwable $error) {
        ll_tools_wordset_schedule_grammar_rewrite(60);
        return $active_wordset_id > 0 ? ll_tools_wordset_get_grammar_rewrite_state($active_wordset_id) : [];
    } finally {
        ll_tools_mutation_job_release($lease);
    }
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
