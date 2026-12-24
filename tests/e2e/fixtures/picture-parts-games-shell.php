<?php

// Load the production Games renderer without a database or live user session.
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

$scenario = $argv[1] ?? 'english';
$is_zazacaogren = $scenario === 'zazacaogren';
$native_words = [
    3561 => ['Pel', 3563, '2025/11/Yaprak_isolation_3563_1762523917.mp3'],
    7317 => ['Şak', 7318, '2025/12/Dal_isolation_7318_1765894704.mp3'],
    3536 => ['Rıstım', 3538, '2025/11/Kok-kokler_isolation_3538_1762523944.mp3'],
    2980 => ['Sare', 2982, '2025/10/Kafa_isolation_2982_1761912752.mp3'],
    2930 => ['Mıl', 106201, '2026/09/Boyun_isolation_106201_1790746468.wav'],
    2942 => ['Sine', 2945, '2025/10/Gogus_isolation_2945_1761911858.mp3'],
    77113 => ['Bin çêng', 77712, '2026/05/Koltuk-alti_isolation_77712_1777967222.wav'],
    2793 => ['Çim', 2795, '2025/10/Goz_isolation_2795_1761566449.mp3'],
    2781 => ['Zun', 2783, '2025/10/Dil_isolation_2783_1761565043.mp3'],
    2991 => ['Gışt', 2993, '2025/10/Parmak_isolation_2993_1761912743.mp3'],
    14902 => ['Gıştê şaadêt', 15466, '2026/03/Isaret-parmagi_isolation_15466_1773220368.wav'],
    2995 => ['Nângun', 2997, '2025/10/Tirnak_isolation_2997_1761912739.mp3'],
    14934 => ['Paşna', 14935, '2026/03/Topuk_isolation_14935_1772865180.wav'],
    9082 => ['Mezg', 9085, '2026/01/Beyin_isolation_9085_1768486467.mp3'],
    9070 => ['Iskelet', 9072, '2026/01/Iskelet_isolation_9072_1768486482.mp3'],
    9095 => ['Estê sari', 9097, '2026/01/Kafatasi_isolation_9097_1768486452.mp3'],
    9116 => ['Este', 9119, '2026/01/Kemik_isolation_9119_1768486427.mp3'],
    75581 => ['Mwırık', 76065, '2026/04/Omurga_isolation_76065_1777384757.wav'],
    75588 => ['Câx', 75987, '2026/04/Kaburga_isolation_75987_1777382745.wav'],
    10106 => ['Gwin', 10108, '2026/02/Kan_isolation_10108_1770209474.mp3'],
    79483 => ['Şımumek', 79484, '2026/05/Cilt-beni_isolation_79484_1778659723.wav'],
];
$native_recordings = [];
foreach ($native_words as $word_id => [, $recording_id, $path]) {
    $native_recordings[$recording_id] = [$word_id, '/wp-content/uploads/' . $path];
}

function add_action(...$args) {}
function add_filter(...$args) {}
function add_shortcode(...$args) {}
function apply_filters($tag, $value) { return $value; }
function is_wp_error($value) { return false; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)); }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function __($message, $domain = '') { return $message; }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function esc_url_raw($value, $protocols = []) { return $value; }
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
function ll_tools_family_tree_render_card($term) {}
function ll_tools_game_demos_allowed($term) { return false; }
function ll_tools_current_user_can_manage_wordset_content($wordset_id) { return $GLOBALS['scenario'] !== 'guest'; }
function ll_tools_resolve_audio_file_url($path) { return 'https://zazacaogren.com' . $path; }

// Substitute the read from published WordPress records at the vocabulary boundary.
function ll_tools_busy_pictures_word_posts(int $wordset_id, array $word_ids): array {
    $posts = [];
    if ($wordset_id === 7970) {
        foreach (array_intersect_key($GLOBALS['native_words'], array_flip($word_ids)) as $word_id => [$label]) {
            $posts[] = (object) ['ID' => $word_id, 'post_title' => $label];
        }
    }
    return $posts;
}

function get_posts($args): array {
    $posts = [];
    foreach (array_intersect_key($GLOBALS['native_recordings'], array_flip($args['post__in'])) as $recording_id => [$word_id]) {
        $posts[] = (object) ['ID' => $recording_id, 'post_parent' => $word_id];
    }
    return $posts;
}

function get_post_meta($post_id, $key, $single) { return $GLOBALS['native_recordings'][$post_id][1] ?? ''; }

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

// Exercise native multi-view playback against local fixture data. Retired
// pilots on the production host must still render no cards or assets.
if ($scenario === 'native-body' || $scenario === 'native-tree') {
    $key = $scenario === 'native-body' ? 'body' : 'tree';
    $views = $key === 'body' ? ll_tools_picture_parts_body_views() : [ll_tools_picture_parts_tree_view()];
    $config['LLToolsPictureParts']['activities'] = [
        $key => [
            'title' => $key === 'body' ? 'Body Parts' : 'Parts of a Tree',
            'lang' => 'zza',
            'views' => array_values(ll_tools_picture_parts_load_zazaki_views(7970, $views)),
        ],
    ];
    $html = str_replace('data-ll-picture-parts-activity="tree"', 'data-ll-picture-parts-activity="' . $key . '"', $html);
}
echo wp_json_encode(['html' => $html, 'assets' => $assets ?? [], 'config' => (object) ($config ?? [])]);
