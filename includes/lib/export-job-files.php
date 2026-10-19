<?php
if (!defined('ABSPATH')) { exit; }

/**
 * File-backed jobs need lifetime ownership independent of database reconnects.
 * Keep these small per-job sidecars: unlinking a lock path can admit two owners.
 */
function ll_tools_export_batch_lock_path(string $token): string {
    return trailingslashit(ll_tools_get_export_dir()) . 'll-tools-worker-' . hash('sha256', $token) . '.lock';
}

function ll_tools_export_with_batch_lock(string $token, callable $callback) {
    $handle = @fopen(ll_tools_export_batch_lock_path($token), 'c+b');
    if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) {
        if (is_resource($handle)) { fclose($handle); }
        return new WP_Error('ll_tools_export_batch_busy', __('This job is already processing. Wait and retry.', 'll-tools-text-domain'));
    }
    try {
        return $callback();
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function ll_tools_export_append_paths(array $job): array {
    return array_filter(array_intersect_key($job, array_flip([
        'payload_path', 'attachment_manifest_path', 'csv_path', 'jsonl_path',
    ])), static fn($path): bool => is_string($path) && $path !== '');
}

function ll_tools_export_capture_append_offsets(array $job) {
    $offsets = [];
    foreach (ll_tools_export_append_paths($job) as $key => $path) {
        clearstatcache(true, $path);
        $size = is_file($path) ? @filesize($path) : 0;
        if ($size === false) { return ll_tools_mutation_job_recovery_error(); }
        $offsets[$key] = $size;
    }
    return $offsets;
}

/** Restore only append tails not included in the last durable checkpoint. */
function ll_tools_export_restore_append_checkpoint(array &$job) {
    $paths = ll_tools_export_append_paths($job);
    if (!isset($job['append_offsets'])) {
        // Adopt older, already-running jobs before their next append. Their
        // prior release did not record enough information to trim old tails.
        $offsets = ll_tools_export_capture_append_offsets($job);
        if (is_wp_error($offsets)) { return $offsets; }
        $job['append_offsets'] = $offsets;
        $saved = ll_tools_export_write_batch_job_manifest((string) $job['manifest_path'], $job);
        if (is_wp_error($saved)) { return $saved; }
    }
    foreach ($paths as $key => $path) {
        $offset = $job['append_offsets'][$key] ?? null;
        if ($path === '' || !is_int($offset) || $offset < 0) { return ll_tools_mutation_job_recovery_error(); }
        clearstatcache(true, $path);
        if (!is_file($path)) {
            if ($offset !== 0) { return ll_tools_mutation_job_recovery_error(); }
            continue;
        }
        $handle = @fopen($path, 'r+b');
        if (!$handle) { return ll_tools_mutation_job_recovery_error(); }
        try {
            $stat = fstat($handle);
            if (!is_array($stat) || $stat['size'] < $offset
                || ($stat['size'] > $offset && (!ftruncate($handle, $offset) || !fflush($handle)))) {
                return ll_tools_mutation_job_recovery_error();
            }
        } finally {
            fclose($handle);
        }
    }
    return true;
}

/** fwrite/fputcsv may report a positive short write when storage fills. */
function ll_tools_export_write_all($handle, string $bytes): bool {
    $offset = 0;
    $length = strlen($bytes);
    while ($offset < $length) {
        $written = fwrite($handle, substr($bytes, $offset));
        if ($written === false || $written === 0) { return false; }
        $offset += $written;
    }
    return true;
}

function ll_tools_export_write_csv_record($handle, array $row): bool {
    $buffer = fopen('php://memory', 'r+');
    if (!$buffer) { return false; }
    try {
        $length = fputcsv($buffer, $row, ',', '"', '\\');
        rewind($buffer);
        $bytes = stream_get_contents($buffer);
        return $length !== false && is_string($bytes) && strlen($bytes) === $length
            && ll_tools_export_write_all($handle, $bytes);
    } finally {
        fclose($buffer);
    }
}

function ll_tools_export_source_read_error(): WP_Error {
    return new WP_Error('ll_tools_export_source_unavailable', __('Could not read the export source data. Please retry this batch.', 'll-tools-text-domain'), ['status' => 503]);
}

/** Refuse partial source snapshots and evict only caches touched by the read. */
function ll_tools_export_with_complete_source_reads(callable $read) {
    global $wpdb;
    $failed = false;
    $meta_ids = ['post' => [], 'term' => []];
    $relationships = [];
    $watch = static function (string $query) use (&$failed, $wpdb): string {
        // query runs before wpdb flushes the preceding error. The last query
        // is checked separately so success cannot mask an earlier failure.
        $failed = $failed || $wpdb->last_error !== '';
        return $query;
    };
    $post_meta = static function ($check, $ids) use (&$meta_ids) {
        foreach ((array) $ids as $id) { $meta_ids['post'][(int) $id] = true; }
        return $check;
    };
    $term_meta = static function ($check, $ids) use (&$meta_ids) {
        foreach ((array) $ids as $id) { $meta_ids['term'][(int) $id] = true; }
        return $check;
    };
    $object_terms = static function ($args, $ids, $taxonomies) use (&$relationships) {
        foreach ((array) $taxonomies as $taxonomy) {
            foreach ((array) $ids as $id) { $relationships[(string) $taxonomy][(int) $id] = true; }
        }
        return $args;
    };
    $wpdb->last_error = '';
    add_filter('query', $watch, PHP_INT_MIN);
    add_filter('update_post_metadata_cache', $post_meta, PHP_INT_MIN, 2);
    add_filter('update_term_metadata_cache', $term_meta, PHP_INT_MIN, 2);
    add_filter('wp_get_object_terms_args', $object_terms, PHP_INT_MIN, 3);
    $exception = null;
    $result = null;
    try {
        $result = $read();
    } catch (Throwable $error) {
        $exception = $error;
    } finally {
        $failed = $failed || $wpdb->last_error !== '';
        remove_filter('query', $watch, PHP_INT_MIN);
        remove_filter('update_post_metadata_cache', $post_meta, PHP_INT_MIN);
        remove_filter('update_term_metadata_cache', $term_meta, PHP_INT_MIN);
        remove_filter('wp_get_object_terms_args', $object_terms, PHP_INT_MIN);
    }
    if ($failed) {
        // Core can cache an empty query/meta/relationship result on SQL error.
        foreach ($meta_ids as $type => $ids) {
            foreach (array_keys($ids) as $id) { wp_cache_delete($id, $type . '_meta'); }
        }
        foreach ($relationships as $taxonomy => $ids) {
            foreach (array_keys($ids) as $id) { wp_cache_delete($id, $taxonomy . '_relationships'); }
        }
        wp_cache_set_posts_last_changed();
        wp_cache_set_terms_last_changed();
        return ll_tools_export_source_read_error();
    }
    if ($exception) { throw $exception; }
    return $result;
}
