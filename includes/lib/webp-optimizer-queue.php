<?php
if (!defined('WPINC')) { die; }

/**
 * The interactive optimizer needs exact counts and a global size/title order.
 * Checkpoint one keyset page at a time, then merge sorted blocks in bounded
 * steps. Only a finished generation is addressable by page number or bulk ID.
 */
function ll_tools_webp_optimizer_queue_index_cache_key(array $args, int $scan_batch_size, bool $selection = false): string {
    $signature = ll_tools_webp_optimizer_summary_signature();
    if (is_wp_error($signature)) {
        return '';
    }
    if ($selection) {
        // Conversions change the image epoch. Keep the original ordering while
        // rechecking access and eligibility for each subsequent batch.
        unset($signature['epochs'][LL_TOOLS_WEBP_OPTIMIZER_QUEUE_INDEX_CACHE_VERSION_OPTION]);
    }
    $parts = [
        'schema' => 3,
        'site' => get_current_blog_id(),
        'locale' => determine_locale(),
        'signature' => $signature,
        'category_id' => max(0, (int) ($args['category_id'] ?? 0)),
        'search' => trim((string) ($args['search'] ?? '')),
        'include_non_flagged' => !empty($args['include_non_flagged']),
        'scan_batch_size' => $scan_batch_size,
        'selection' => $selection ? (int) $args['per_page'] : 0,
    ];
    return 'll_webp_queue_index_' . md5(serialize($parts));
}

function ll_tools_webp_optimizer_queue_source_ids(array $args, int $limit, int $cursor) {
    return ll_tools_with_complete_source_reads(static function () use ($args, $limit, $cursor) {
        $query_args = [
            'post_type' => 'word_images',
            'post_status' => ll_tools_webp_optimizer_post_statuses(),
            'posts_per_page' => $limit,
            'fields' => 'ids',
            'no_found_rows' => true,
            'orderby' => 'ID',
            'order' => 'ASC',
            'ignore_sticky_posts' => true,
            'cache_results' => false,
        ];
        if ((int) $args['category_id'] > 0) {
            $query_args['tax_query'] = [[
                'taxonomy' => 'word-category',
                'field' => 'term_id',
                'terms' => [(int) $args['category_id']],
                'include_children' => false,
            ]];
        }
        // Search also matches category labels, format and #IDs, so apply it
        // only to the readable item, not to the post's title/content alone.
        $query = new WP_Query();
        $after_id = static function ($where, $current) use ($query, $cursor) {
            global $wpdb;
            return $current === $query ? $where . $wpdb->prepare(" AND {$wpdb->posts}.ID > %d", $cursor) : $where;
        };
        add_filter('posts_where', $after_id, 10, 2);
        try {
            $ids = array_map('intval', $query->query($query_args));
        } finally {
            remove_filter('posts_where', $after_id, 10);
        }
        if ($ids) {
            _prime_post_caches($ids, false, true);
        }
        return $ids;
    }, 'll_tools_webp_optimizer_summary_source_error');
}

function ll_tools_webp_optimizer_compare_queue_rows(array $left, array $right): int {
    return ($right['needs_conversion'] <=> $left['needs_conversion'])
        ?: ($right['file_size_bytes'] <=> $left['file_size_bytes'])
        ?: strcasecmp($left['title'], $right['title'])
        ?: ($left['word_image_id'] <=> $right['word_image_id']);
}

function ll_tools_webp_optimizer_queue_block_key(array $state, int $pass, int $block): string {
    return 'll_webp_queue_index_' . $state['generation'] . "_{$pass}_{$block}";
}

function ll_tools_webp_optimizer_store_queue_block(array $state, int $pass, int $block, array $rows): bool {
    $key = ll_tools_webp_optimizer_queue_block_key($state, $pass, $block);
    // A failed checkpoint may replay an identical block. Orphans expire with
    // the plugin's existing queue-index transient cleanup.
    return set_transient($key, $rows, 6 * HOUR_IN_SECONDS) || get_transient($key) === $rows;
}

/** Read at most one block's worth of consecutive rows, possibly across a boundary. */
function ll_tools_webp_optimizer_queue_rows(array $state, int $start, int $end): ?array {
    $size = $state['scan_batch_size'];
    $end = min($end, $start + $size, $state['total_items']);
    $rows = [];
    while ($start < $end) {
        $block = intdiv($start, $size);
        $data = get_transient(ll_tools_webp_optimizer_queue_block_key($state, $state['pass'], $block));
        $length = min($end - $start, $size - $start % $size);
        if (!is_array($data) || count($data) < $start % $size + $length) {
            return null;
        }
        $rows = array_merge($rows, array_slice($data, $start % $size, $length));
        $start += $length;
    }
    return $rows;
}

/** Build fixed-size sorted runs. Retain at most one partial block between scans. */
function ll_tools_webp_optimizer_scan_queue(array &$state, array $args): bool {
    $size = $state['scan_batch_size'];
    $ids = ll_tools_webp_optimizer_queue_source_ids($args, $size, $state['cursor']);
    if (is_wp_error($ids) || count($ids) > $size) {
        return false;
    }
    $summary = &$state['summary'];
    foreach ($ids as $id) {
        if ($id <= $state['cursor']) {
            return false;
        }
        $state['cursor'] = $id;
        $item = ll_tools_webp_optimizer_read_queue_item($id, false);
        if (is_wp_error($item)) {
            return false;
        }
        if (!$item || !ll_tools_webp_optimizer_item_matches_filters($item, $args)) {
            continue;
        }
        $summary['supported_count'] += (int) !empty($item['is_supported_source']);
        $needs = !empty($item['needs_conversion']);
        if ($needs) {
            $summary['queued_count']++;
            $summary['queued_bytes'] += (int) $item['file_size_bytes'];
            $summary['non_webp_count'] += (int) in_array('non_webp', $item['reason_codes'], true);
            $summary['oversize_count'] += (int) in_array('oversize', $item['reason_codes'], true);
        }
        if ($needs || !empty($args['include_non_flagged'])) {
            $state['pending'][] = [
                'word_image_id' => $id, 'needs_conversion' => $needs,
                'file_size_bytes' => (int) $item['file_size_bytes'], 'title' => (string) $item['title'],
            ];
            $state['total_items']++;
        }
    }
    $state['scanned'] += count($ids);
    $state['scanning'] = count($ids) === $size;
    while ($state['pending'] && (!$state['scanning'] || count($state['pending']) >= $size)) {
        $block = array_splice($state['pending'], 0, $size);
        usort($block, 'll_tools_webp_optimizer_compare_queue_rows');
        if (!ll_tools_webp_optimizer_store_queue_block($state, 0, $state['blocks']++, $block)) {
            return false;
        }
    }
    return true;
}

/** One output block of a bottom-up merge sort. Every pass doubles the run length. */
function ll_tools_webp_optimizer_merge_queue_block(array &$state, array &$retired): bool {
    $width = 1 << $state['pass'];
    $size = $state['scan_batch_size'];
    $output = $state['output'];
    $base = $output - $output % (2 * $width);
    $middle = ($base + $width) * $size;
    if ($output === $base) {
        $state['left'] = $base * $size;
        $state['right'] = $middle;
    }
    $left = ll_tools_webp_optimizer_queue_rows($state, $state['left'], $middle);
    $right = ll_tools_webp_optimizer_queue_rows($state, $state['right'], $middle + $width * $size);
    if ($left === null || $right === null) {
        return false;
    }
    $rows = [];
    $i = $j = 0;
    while (count($rows) < $size && (isset($left[$i]) || isset($right[$j]))) {
        if (!isset($right[$j]) || (isset($left[$i]) && ll_tools_webp_optimizer_compare_queue_rows($left[$i], $right[$j]) <= 0)) {
            $rows[] = $left[$i++];
        } else {
            $rows[] = $right[$j++];
        }
    }
    if (!ll_tools_webp_optimizer_store_queue_block($state, $state['pass'] + 1, $output, $rows)) {
        return false;
    }
    foreach (['left' => $i, 'right' => $j] as $side => $consumed) {
        if (!$consumed) {
            continue;
        }
        $block = intdiv($state[$side], $size);
        $state[$side] += $consumed;
        // A slice may end with both a block boundary and a short final block.
        while ($block < $state['blocks'] && $state[$side] >= min(($block + 1) * $size, $state['total_items'])) {
            $retired[] = ll_tools_webp_optimizer_queue_block_key($state, $state['pass'], $block);
            $block++;
        }
    }
    if (++$state['output'] === $state['blocks']) {
        $state['pass']++;
        $state['output'] = 0;
    }
    return true;
}

/** A single writer advances the generation. Failed reads never advance a cursor. */
function ll_tools_webp_optimizer_build_queue_index(array $args, int $size, string $key): ?array {
    $ttl = ll_tools_webp_optimizer_queue_index_cache_ttl();
    $cached = $ttl > 0 ? get_transient($key) : false;
    if (is_array($cached)) {
        return $cached;
    }
    $lease = ll_tools_mutation_job_acquire('webp-queue', $key);
    if (is_wp_error($lease)) {
        return null;
    }
    try {
        $checkpoint = $key . '_work';
        $state = get_transient($checkpoint);
        if (!is_array($state)) {
            $state = [
                'generation' => wp_generate_uuid4(), 'scan_batch_size' => $size,
                'summary' => ll_tools_webp_optimizer_queue_summary_template(), 'total_items' => 0,
                'scanning' => true, 'cursor' => 0, 'scanned' => 0, 'pending' => [],
                'blocks' => 0, 'pass' => 0, 'output' => 0, 'step' => 0,
            ];
        }
        if ($state['scanning'] && !ll_tools_webp_optimizer_scan_queue($state, $args)) {
            return null;
        }
        // A merge reads compact rows only. Cap work on large generations too.
        $retired = [];
        for ($i = 0; !$state['scanning'] && (1 << $state['pass']) < $state['blocks'] && $i < 16; $i++) {
            if (!ll_tools_webp_optimizer_merge_queue_block($state, $retired)) {
                delete_transient($checkpoint);
                return null;
            }
        }
        if (!ll_tools_mutation_job_owns($lease) || ll_tools_webp_optimizer_queue_index_cache_key($args, $size) !== $key) {
            return null;
        }
        if ($state['scanning'] || (1 << $state['pass']) < $state['blocks']) {
            $state['step']++;
            if (!set_transient($checkpoint, $state, 30 * MINUTE_IN_SECONDS)) {
                return null;
            }
            $result = ['preparing' => true, 'step' => $state['step'], 'scanned' => $state['scanned']];
        } else {
            $state['summary']['queued_bytes_label'] = ll_tools_webp_optimizer_bytes_label($state['summary']['queued_bytes']);
            if ($ttl > 0) {
                set_transient($key, $state, $ttl);
            }
            delete_transient($checkpoint);
            $result = $state;
        }
        // Keep storage linear and leave replayable inputs until the next
        // cursor is durable.
        foreach ($retired as $input) {
            delete_transient($input);
        }
        return $result;
    } finally {
        ll_tools_mutation_job_release($lease);
    }
}

function ll_tools_webp_optimizer_get_queue(array $args = [], ?bool &$complete = null): array {
    $args = wp_parse_args($args, [
        'category_id' => 0, 'search' => '', 'page' => 1, 'per_page' => 18,
        'ids_only' => false, 'include_non_flagged' => false, 'selection' => '',
    ]);
    $args['per_page'] = $per_page = max(1, min(100, (int) $args['per_page']));
    $ids_only = !empty($args['ids_only']);
    $selection = $ids_only ? (string) $args['selection'] : '';
    $size = ll_tools_webp_optimizer_queue_scan_batch_size($per_page);
    $key = ll_tools_webp_optimizer_queue_index_cache_key($args, $size, $selection !== '');
    $complete = false;
    $empty = [
        'items' => [], 'ids' => [], 'page' => 1, 'per_page' => $per_page,
        'total_items' => 0, 'total_pages' => 1, 'summary' => ll_tools_webp_optimizer_queue_summary_template(),
    ];
    if ($key === '') {
        return $empty;
    }
    if ($selection !== '') {
        // Never fall through to a newly sorted, shorter queue on expiry.
        $index = wp_is_uuid($selection, 4) ? get_transient($key . '_' . $selection) : false;
    } else {
        $index = ll_tools_webp_optimizer_build_queue_index($args, $size, $key);
    }
    if (!is_array($index)) {
        return $empty;
    }
    if (!empty($index['preparing'])) {
        $complete = true;
        return $index;
    }

    $total = $index['total_items'];
    $total_pages = max(1, (int) ceil($total / $per_page));
    $page = min(max(1, (int) $args['page']), $total_pages);
    $offset = ($page - 1) * $per_page;
    $rows = ll_tools_webp_optimizer_queue_rows($index, $offset, $offset + $per_page);
    if ($rows === null) {
        delete_transient($selection !== '' ? $key . '_' . $selection : $key);
        return $empty;
    }
    $items = $ids = [];
    foreach ($rows as $row) {
        $item = ll_tools_webp_optimizer_read_queue_item($row['word_image_id'], !$ids_only);
        if (is_wp_error($item) || !$item || !ll_tools_webp_optimizer_item_matches_filters($item, $args)
            || (empty($item['needs_conversion']) && empty($args['include_non_flagged']))) {
            if ($selection === '') {
                delete_transient($key);
            }
            return $empty;
        }
        if ($ids_only) {
            $ids[] = $row['word_image_id'];
        } else {
            $items[] = $item;
        }
    }
    if (ll_tools_webp_optimizer_queue_index_cache_key($args, $size, $selection !== '') !== $key) {
        return $empty;
    }
    if ($ids_only && $total_pages > 1 && $selection === '') {
        $selection = wp_generate_uuid4();
        $scope = ll_tools_webp_optimizer_queue_index_cache_key($args, $size, true);
        if ($scope === '' || !set_transient($scope . '_' . $selection, $index, 4 * HOUR_IN_SECONDS)) {
            return $empty;
        }
    }
    $complete = true;
    return [
        'items' => $items, 'ids' => $ids, 'selection' => $selection,
        'summary' => $index['summary'], 'total_items' => $total,
        'page' => $page, 'per_page' => $per_page, 'total_pages' => $total_pages,
    ];
}
