<?php
if (!defined('WPINC')) { die; }

/** Request-local lookup results belong to the current site's tables and object cache. */
function &ll_tools_site_request_cache(string $name): array {
    static $site_id = null;
    static $caches = [];
    $current_site_id = get_current_blog_id();
    if ($site_id !== $current_site_id) {
        $caches = [];
        $site_id = $current_site_id;
    }
    if (!isset($caches[$name])) {
        $caches[$name] = [];
    }
    return $caches[$name];
}
