<?php
defined('ABSPATH') || exit;

/** Only these files from the separate, private village build are playable. */
function ll_tools_village_demo_types(): array {
    return [
        'index.html' => 'text/html; charset=UTF-8',
        'card.webp' => 'image/webp',
        'style.css' => 'text/css; charset=UTF-8',
        'start.js' => 'text/javascript; charset=UTF-8',
        'village.js' => 'text/javascript; charset=UTF-8',
        'models.bin' => 'application/octet-stream',
        'surfaces.bin' => 'application/octet-stream',
        'voices.bin' => 'application/octet-stream',
        'three.txt' => 'text/plain; charset=UTF-8',
    ];
}

/** A partial upload must not expose a game that cannot be opened. */
function ll_tools_village_demo_directory(): string {
    $dir = dirname(untrailingslashit(ABSPATH)) . '/.zo-bingol-explorer/yayla/';
    if (realpath($dir) !== untrailingslashit($dir)) {
        return '';
    }
    foreach (ll_tools_village_demo_types() as $name => $type) {
        $file = $dir . $name;
        if (is_link($file) || !is_file($file) || !is_readable($file) || !filesize($file)) {
            return '';
        }
    }
    return $dir;
}

/** Check the same course and owner on each request, including the preview image. */
function ll_tools_serve_village_demo(): void {
    $path = explode('?', (string) ($_SERVER['REQUEST_URI'] ?? ''), 2)[0];
    $prefix = '/koyde-bir-gun/';
    if (($path !== untrailingslashit($prefix) && !str_starts_with($path, $prefix))
        || wp_parse_url(home_url('/'), PHP_URL_HOST) !== 'zazacaogren.com') {
        return;
    }

    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
    header('Cache-Control: private, no-store, no-cache, max-age=0, must-revalidate');
    header('CDN-Cache-Control: no-store');
    header('Vary: Cookie', false);
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('X-Frame-Options: DENY');

    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $name = strlen($path) <= strlen($prefix) ? 'index.html' : substr($path, strlen($prefix));
    $types = ll_tools_village_demo_types();
    $term = get_term(7970, 'wordset');
    if (!isset($types[$name]) || !in_array($method, ['GET', 'HEAD'], true)
        || !$term instanceof WP_Term || !ll_tools_game_demos_allowed($term)) {
        status_header(404);
        exit;
    }
    $dir = ll_tools_village_demo_directory();
    if ($dir === '') {
        status_header(404);
        exit;
    }
    if ($path === untrailingslashit($prefix)) {
        wp_safe_redirect(home_url($prefix));
        exit;
    }
    $file = $dir . $name;
    header('Content-Type: ' . $types[$name]);
    header('Content-Length: ' . filesize($file));
    if ($method === 'GET') {
        readfile($file);
    }
    exit;
}
add_action('init', 'll_tools_serve_village_demo', 99);
