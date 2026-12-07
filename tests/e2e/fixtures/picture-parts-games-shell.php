<?php

// Load the production Games renderer without a database or authenticated user.
define('WPINC', 'wp-includes');
define('ABSPATH', __DIR__ . '/');
define('LL_TOOLS_BASE_PATH', dirname(__DIR__, 3) . '/');
define('LL_TOOLS_BASE_URL', 'https://picture-parts.test/');

class WP_Term {
    public int $term_id = 77;
    public string $taxonomy = 'wordset';
    public string $slug = 'starter';
    public string $name = 'Starter';
}

$is_zazacaogren = ($argv[1] ?? '') === 'zazacaogren';
$native_words = [
    3561 => ['label' => 'Pel', 'audioUrl' => 'https://zazacaogren.com/wp-content/uploads/2025/11/Yaprak_isolation_3563_1762523917.mp3'],
    7317 => ['label' => 'Şak', 'audioUrl' => 'https://zazacaogren.com/wp-content/uploads/2025/12/Dal_isolation_7318_1765894704.mp3'],
    3427 => ['label' => 'Twale', 'audioUrl' => 'https://zazacaogren.com/wp-content/uploads/2025/11/Agac-kabugu_isolation_3429_1762515424.mp3'],
    3536 => ['label' => 'Rıstım', 'audioUrl' => 'https://zazacaogren.com/wp-content/uploads/2025/11/Kok-kokler_isolation_3538_1762523944.mp3'],
];

function add_action(...$args) {}
function add_filter(...$args) {}
function add_shortcode(...$args) {}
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
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function home_url($path) { return ($GLOBALS['is_zazacaogren'] ? 'https://zazacaogren.com' : 'https://picture-parts.test') . $path; }
function wp_login_url($redirect = '') { return '/wp-login.php'; }
function wp_script_is($handle, $status = 'enqueued') { return isset($GLOBALS['assets'][$handle]); }
function wp_localize_script($handle, $object_name, $data) { $GLOBALS['config'][$object_name] = $data; }
function ll_enqueue_asset_by_timestamp($path, $handle, $dependencies = [], $in_footer = false) { $GLOBALS['assets'][$handle] = $path; }
function ll_tools_get_current_request_url() { return LL_TOOLS_BASE_URL . 'wordsets/starter/games/'; }
function ll_tools_get_wordset_target_language($wordset) { return $GLOBALS['is_zazacaogren'] ? 'Zazaki' : ''; }
function ll_tools_resolve_language_code_from_label($label) { return $label; }
function ll_tools_render_login_window($args) { return ''; }
function ll_tools_gender_game_render_card($term) {}

// Substitute the read from published WordPress records at the vocabulary boundary.
function ll_tools_busy_pictures_word_posts(int $wordset_id, array $word_ids): array {
    return $wordset_id === 7970 ? array_intersect_key($GLOBALS['native_words'], array_flip($word_ids)) : [];
}
function ll_tools_busy_pictures_words(array $posts, array $references): array { return $posts; }

require LL_TOOLS_BASE_PATH . 'includes/pages/wordset-pages.php';
require LL_TOOLS_BASE_PATH . 'includes/pages/wordset-games.php';
require LL_TOOLS_BASE_PATH . 'includes/pages/picture-parts.php';

$wordset = new WP_Term();
if ($is_zazacaogren) {
    $wordset->term_id = 7970;
    $wordset->slug = 'bingol-merkez';
    $wordset->name = 'Bingöl Merkez';
}
$html = ll_tools_render_wordset_games_shell([
    'wordset_term' => $wordset,
    'back_url' => '/wordsets/starter/',
    'include_picture_parts' => true,
]);

ll_tools_enqueue_picture_parts_assets($wordset->term_id);
echo wp_json_encode(['html' => $html, 'assets' => $assets, 'config' => $config]);
