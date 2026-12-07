<?php

// Load the production Games renderer without a database or authenticated user.
define('WPINC', 'wp-includes');
define('LL_TOOLS_BASE_PATH', dirname(__DIR__, 3) . '/');
define('LL_TOOLS_BASE_URL', 'https://picture-parts.test/');

class WP_Term {
    public int $term_id = 77;
    public string $taxonomy = 'wordset';
    public string $slug = 'starter';
    public string $name = 'Starter';
}

function add_action(...$args) {}
function add_filter(...$args) {}
function apply_filters($tag, $value) { return $value; }
function is_wp_error($value) { return false; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)); }
function __($message, $domain = '') { return $message; }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function esc_html__($message, $domain = '') { return esc_html($message); }
function esc_html_e($message, $domain = '') { echo esc_html($message); }
function esc_attr__($message, $domain = '') { return esc_attr($message); }
function esc_html_x($message, $context, $domain = '') { return esc_html($message); }
function wp_json_encode($value, $flags = 0, $depth = 512) { return json_encode($value, $flags, $depth); }
function wp_login_url($redirect = '') { return '/wp-login.php'; }
function wp_script_is($handle, $status = 'enqueued') { return isset($GLOBALS['assets'][$handle]); }
function wp_localize_script($handle, $object_name, $data) { $GLOBALS['config'][$object_name] = $data; }
function ll_enqueue_asset_by_timestamp($path, $handle, $dependencies = [], $in_footer = false) { $GLOBALS['assets'][$handle] = $path; }
function ll_tools_get_current_request_url() { return LL_TOOLS_BASE_URL . 'wordsets/starter/games/'; }
function ll_tools_get_wordset_target_language($wordset) { return 'en'; }
function ll_tools_resolve_language_code_from_label($label) { return $label; }
function ll_tools_render_login_window($args) { return ''; }

require LL_TOOLS_BASE_PATH . 'includes/pages/wordset-pages.php';
require LL_TOOLS_BASE_PATH . 'includes/pages/wordset-games.php';
require LL_TOOLS_BASE_PATH . 'includes/pages/picture-parts.php';

$wordset = new WP_Term();
$html = ll_tools_render_wordset_games_shell([
    'wordset_term' => $wordset,
    'games_catalog' => ll_tools_wordset_games_base_catalog(),
    'back_url' => '/wordsets/starter/',
    'include_picture_parts' => true,
]);

ll_tools_enqueue_picture_parts_assets();
echo wp_json_encode(['html' => $html, 'assets' => $assets, 'config' => $config]);
