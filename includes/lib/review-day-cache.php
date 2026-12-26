<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Reuse today's review decisions for unchanged study dates and intervals. Evaluate only the rows in
 * the current authorized scope, after projecting contextual credit. The cache holds no word IDs.
 */
function ll_tools_context_review_daily_flags(int $uid, int $wordset_id, string $scope, array &$rows,
    int $days, int $now, array $days_by_word = [], ?array $scope_ids = null, ?bool &$complete = null, ?array $edges = null): array {
    $complete = true;
    if (!$rows) { return []; }
    $zone = wp_timezone();
    $today = (new DateTimeImmutable('@' . $now))->setTimezone($zone);
    $calendar = $zone->getName() . ':' . $today->format('Y-m-d');
    $key = 'll_review_day_' . md5($uid . ':' . $wordset_id . ':' . $scope);
    $saved = $uid > 0 ? get_transient($key) : false;
    $known = ($saved['calendar'] ?? '') === $calendar && is_array($saved['flags'] ?? null) ? $saved['flags'] : [];
    $flags = [];
    $changed = false;
    $is_due = static function (string $last, int $interval) use (&$known, &$flags, &$changed, $now, $zone): ?bool {
        if ($last === '') { return null; }
        $input = md5($interval . ':' . $last);
        if (!array_key_exists($input, $known)) {
            $known[$input] = ll_tools_context_review_date_due($last, $interval, $now, $zone);
            $changed = true;
        }
        $flags[$input] = $known[$input];
        return $flags[$input];
    };
    if ($scope_ids !== null) {
        ll_tools_context_review_mark_rows($uid, $wordset_id, $rows, $scope_ids, $days, $now, $complete, $days_by_word, $is_due, $edges);
    }
    $due = [];
    foreach ($rows as $id => $row) {
        if (empty($row['review_in_context']) && $is_due(ll_tools_context_review_last_studied_at($row), $days_by_word[$id] ?? $days)) {
            $due[$id] = true;
        }
    }
    if ($complete && $changed && $uid > 0) {
        // Limit storage to this scope's current inputs. A concurrent writer or eviction only costs a cache miss.
        $ttl = ll_tools_wordset_level_day_start($now, 1)->getTimestamp() - $now;
        set_transient($key, ['calendar' => $calendar, 'flags' => $flags], $ttl);
    }
    return $due;
}
