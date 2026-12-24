<?php
declare(strict_types=1);

$phpunit_util_compat = __DIR__ . '/phpunit-util-test-compat.php';
if (file_exists($phpunit_util_compat)) {
    require_once $phpunit_util_compat;
}

$autoload = __DIR__ . '/vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}

if (!defined('WP_TESTS_PHPUNIT_POLYFILLS_PATH')) {
    $polyfills_path = __DIR__ . '/vendor/yoast/phpunit-polyfills';
    if (is_dir($polyfills_path)) {
        define('WP_TESTS_PHPUNIT_POLYFILLS_PATH', $polyfills_path);
    }
}

$tests_dir = getenv('WP_TESTS_DIR');
if (!$tests_dir) {
    $tests_dir = '/tmp/wordpress-tests-lib';
}

if (!file_exists($tests_dir . '/includes/functions.php')) {
    fwrite(
        STDERR,
        "WordPress test library not found.\n" .
        "Set WP_TESTS_DIR to a valid wordpress-tests-lib path.\n" .
        "Example: export WP_TESTS_DIR=/tmp/wordpress-tests-lib\n"
    );
    exit(1);
}

require_once $tests_dir . '/includes/functions.php';

tests_add_filter('muplugins_loaded', static function (): void {
    require dirname(__DIR__) . '/language-learner-tools.php';
});

// WP's installer and group notices otherwise send PHP response headers before
// the first login test can set cookies. Keep those diagnostics on the CLI stream
// and leave PHPUnit's own output buffers (including isolated children) alone.
if (PHP_SAPI === 'cli' && defined('STDOUT') && ob_get_level() === 0) {
    ob_start();
    try {
        require $tests_dir . '/includes/bootstrap.php';
    } finally {
        fwrite(STDOUT, (string) ob_get_clean());
    }
} else {
    require $tests_dir . '/includes/bootstrap.php';
}
require_once __DIR__ . '/TestCase.php';
