<?php
if (!defined('WPINC')) { die; }

/**
 * Both HTML caches must agree on their storage location in web, cron and CLI
 * processes. A configured private base is provisioned by the site operator.
 * Never fall back to public uploads when a mount is missing.
 */
function ll_tools_static_cache_directory(string $dirname): string {
    $base = apply_filters('ll_tools_static_cache_base_dir', defined('LL_TOOLS_STATIC_CACHE_BASE_DIR')
        ? LL_TOOLS_STATIC_CACHE_BASE_DIR : null);
    $relative = wp_normalize_path($dirname);
    if ($base === null) {
        $uploads = wp_upload_dir(null, false, false);
        if (!empty($uploads['error']) || empty($uploads['basedir'])) {
            return '';
        }
        $base = $uploads['basedir'];
    } else {
        if (!is_string($base) || $base === '' || str_contains($base, "\0") || wp_is_stream($base)
            || !preg_match('#^(?:[a-zA-Z]:)?/#', wp_normalize_path($base)) || !is_dir($base) || !is_writable($base)) {
            return '';
        }
        $base = realpath($base);
        if ($base === false) {
            return '';
        }
        $relative = 'site-' . get_current_blog_id() . '/' . $relative;
    }

    // Only descend into dedicated directories. Reject both symlinks and
    // Windows junctions before writing access rules or enumerating for purge.
    $dir = untrailingslashit($base);
    foreach (explode('/', $relative) as $part) {
        if (!preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*$/D', $part) || str_ends_with($part, '.')) {
            return '';
        }
        $child = $dir . '/' . $part;
        if (is_link($child) || (file_exists($child) && (!is_dir($child)
            || wp_normalize_path((string) realpath($child)) !== wp_normalize_path((string) realpath($dir)) . '/' . $part))) {
            return '';
        }
        $dir = $child;
    }
    return $dir;
}

/** Best effort for Apache. Existing operator rules always take precedence. */
function ll_tools_static_cache_protect_directory(string $dir): void {
    if ($dir === '' || !is_dir($dir) || !in_array(basename($dir), ['ll-public-static-cache', 'll-dictionary-cache'], true)) {
        return;
    }
    $path = trailingslashit($dir) . '.htaccess';
    if (file_exists($path) || is_link($path)) {
        return;
    }
    $handle = @fopen($path, 'xb');
    if ($handle) {
        $rules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
        $written = @fwrite($handle, $rules);
        @fclose($handle);
        if ($written !== strlen($rules)) {
            @unlink($path);
        }
    }
}

function ll_tools_static_cache_prepare_directory(string $dir): bool {
    if ($dir === '' || !wp_mkdir_p($dir)) {
        return false;
    }
    ll_tools_static_cache_protect_directory($dir);
    return true;
}

/**
 * Enumerate only plugin-generated files. An enumeration error is not an empty
 * directory and must never acknowledge a security-schema migration.
 *
 * @return array|false
 */
function ll_tools_static_cache_generated_files(string $pattern) {
    $files = apply_filters('ll_tools_static_cache_generated_files', glob($pattern), $pattern);
    return is_array($files) ? $files : false;
}

/**
 * Admit static-cache cleanup only at a maintenance boundary, with a durable
 * cooldown even after an interrupted attempt. Public readers only schedule it.
 *
 * @param callable():bool $is_current
 * @param callable():bool $installer
 */
function ll_tools_maybe_run_static_cache_maintenance(string $key, callable $is_current, callable $installer): bool {
    if ($is_current()) {
        return true;
    }

    $retry_option = 'll_tools_' . $key . '_retry_after';
    $retry_after = (int) get_option($retry_option, 0);
    if ($retry_after > time()) {
        ll_tools_schedule_schema_maintenance($key, $retry_after - time());
        return false;
    }

    return ll_tools_maybe_run_schema_maintenance($key, $is_current, static function () use ($retry_option, $installer): bool {
        // Persist before touching files/providers so a killed worker also backs
        // off. The shared exact-owner lease admits only one cleanup worker.
        $retry_after = time() + 5 * MINUTE_IN_SECONDS;
        update_option($retry_option, $retry_after, false);
        if ((int) get_option($retry_option, 0) !== $retry_after) {
            return false;
        }
        if (!$installer()) {
            return false;
        }
        delete_option($retry_option);
        return true;
    });
}
