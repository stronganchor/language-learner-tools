<?php
if (!defined('ABSPATH')) { exit; }

/** Read a same-day layout hint for the first paint. Quiz launches and credit use the authoritative board. */
function ll_tools_wordset_level_daily_layout(string $badge_cookie, string $day, int $now): ?array {
    $raw = $_COOKIE[$badge_cookie . '_daily'] ?? '';
    if (!is_string($raw) || $raw === '' || strlen($raw) > 200) { return null; }
    $parts = explode('|', $raw);
    if (count($parts) !== 3 || $parts[0] !== $day || !preg_match('/\A[0-9]\z/', $parts[1])) { return null; }
    $pending = (int) $parts[1];
    $entries = explode(',', $parts[2]);
    $reasons = ll_tools_wordset_level_daily_reasons(ll_tools_is_young_child_profile(), ll_tools_is_middle_child_profile());
    if (count($entries) + $pending > count($reasons)) { return null; }
    $completed = [];
    foreach ($entries as $entry) {
        if (!preg_match('/\A([a-z_]+):([1-9][0-9]{0,4}):([1-9][0-9]{0,4})\z/', $entry, $matches)) { return null; }
        [, $token, $done, $target] = $matches;
        $reason = $token === 'mastered' ? 'least_recent' : $token;
        if (!in_array($reason, $reasons, true) || isset($completed[$reason]) || (int) $done < (int) $target) { return null; }
        $completed[$reason] = ['reason' => $reason, 'done' => (int) $done, 'target' => (int) $target];
        if ($token === 'mastered') { $completed[$reason]['focus'] = 'mastered'; }
    }
    return ['day' => $day, 'resetIn' => ll_tools_wordset_level_day_start($now, 1)->getTimestamp() - $now,
        'pending' => $pending, 'completed' => array_values($completed)];
}

/** Match the live daily goal tile while the authenticated summary loads. */
function ll_tools_wordset_level_render_daily_completion(array $goal, array $labels, array $mode_ui): void {
    $reason = $goal['reason'];
    [$status, $heading] = match ($reason) {
        'due' => ['older', $labels['reviewAll']],
        'learn' => ['new', $labels['learn']],
        'working' => ['studied', $labels['working']],
        'hard' => ['hard', $labels['hard']],
        'starred' => ['starred', $labels['starred']],
        'gender' => ['gender', __('Gender', 'll-tools-text-domain')],
        'least_recent' => ($goal['focus'] ?? '') === 'mastered'
            ? ['mastered', $labels['practiceLearned']] : ['practice', $labels['leastRecent']],
    };
    $progress = strtr($labels['goalProgress'], ['%1$d' => number_format_i18n($goal['done']), '%2$d' => number_format_i18n($goal['target'])]);
    $label = implode(' · ', [$heading, $progress, $labels['goalComplete']]);
    ?>
    <button type="button" class="ll-level-button ll-level-review-all ll-level-metric-<?php echo esc_attr($status); ?> is-complete"
        data-ll-daily-goal="<?php echo esc_attr($reason); ?>" data-ll-focus-key="daily-<?php echo esc_attr($reason); ?>"
        aria-disabled="true" aria-label="<?php echo esc_attr($label); ?>" title="<?php echo esc_attr($label); ?>">
        <svg class="ll-level-glyph ll-level-glyph--target-arrow" viewBox="0 0 24 24" aria-hidden="true" focusable="false" data-ll-goal-hit><path d="M13.2 4.65a9.25 9.25 0 1 0 6.15 6.15M11.9 8.6a5.1 5.1 0 1 0 3.5 3.5M10.5 13.5l6-6M16.5 4.5l3-3v3h3l-3 3h-3z"/></svg>
        <?php
        $mode_icon = match ($reason) {
            'learn' => ['learning', '🎓'], 'gender' => ['gender', '⚥'], 'least_recent' => ['practice', '❓'],
            default => null,
        };
        if ($mode_icon) {
            echo ll_tools_wordset_page_render_mode_icon($mode_icon[0], $mode_ui, $mode_icon[1], 'll-level-daily-icon ll-level-mode-icon');
        } else {
            echo ll_tools_wordset_page_render_progress_icon($status, 'll-level-daily-icon');
        }
        ?>
    </button>
    <?php
}
