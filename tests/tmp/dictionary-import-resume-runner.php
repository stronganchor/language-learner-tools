<?php
declare(strict_types=1);

define('WP_DEBUG_DISPLAY', false);
define('WP_USE_THEMES', false);

$plugin_root = dirname(__DIR__, 2);
$wp_root = dirname($plugin_root, 3);

require $wp_root . '/wp-load.php';
require_once $plugin_root . '/includes/admin/dictionary-import-admin.php';

$job_id = isset($argv[1]) ? sanitize_text_field((string) $argv[1]) : '';
if ($job_id === '') {
    fwrite(STDERR, "missing-job-id\n");
    exit(1);
}

$job = ll_tools_dictionary_import_advance_job($job_id);
if (is_wp_error($job)) {
    if ($job->get_error_code() === 'll_tools_mutation_job_locked') {
        echo wp_json_encode(['status' => 'locked', 'timestamp' => time()]) . "\n";
        exit(10);
    }
    fwrite(STDERR, $job->get_error_message() . "\n");
    exit(1);
}

$status = (string) ($job['status'] ?? '');
echo wp_json_encode([
    'status' => $status,
    'current_index' => (int) ($job['current_index'] ?? 0),
    'total_chunks' => (int) ($job['total_chunks'] ?? 0),
    'processed_groups' => (int) ($job['processed_groups'] ?? 0),
    'total_groups' => (int) ($job['total_groups'] ?? 0),
    'timestamp' => time(),
]) . "\n";

exit($status === 'running' ? 10 : ($status === 'completed' ? 0 : 1));
