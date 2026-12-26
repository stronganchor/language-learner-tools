<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Browse a curated public edition alongside the site's dictionary. The edition
 * contains only public display fields. The dictionary link works without JS.
 */
function ll_tools_source_glossary_shortcode($atts): string {
    $args = shortcode_atts([
        'source' => '', 'edition' => '', 'dictionary' => 0, 'lang' => 'en',
        'search' => __('Search spellings or meanings', 'll-tools-text-domain'), 'page' => __('Page', 'll-tools-text-domain'),
        'pages' => __('All pages', 'll-tools-text-domain'), 'open' => __('Browse the dictionary', 'll-tools-text-domain'),
        'previous' => __('Previous', 'll-tools-text-domain'), 'next' => __('Next', 'll-tools-text-domain'), 'empty' => __('No matches', 'll-tools-text-domain'),
    ], $atts, 'll_source_glossary');
    $source = (string) $args['source'];
    $edition = (string) $args['edition'];
    $dictionary = absint($args['dictionary']);
    if (!preg_match('/^[a-z0-9-]+$/D', $source) || !preg_match('/^[a-z0-9-]+$/D', $edition)
        || !isset(ll_tools_get_dictionary_source_registry()[$source])
        || !$dictionary || get_post_status($dictionary) !== 'publish' || post_password_required($dictionary)) {
        return '';
    }
    $url = get_permalink($dictionary);
    $base = trailingslashit(wp_get_upload_dir()['baseurl']) . "ll-source-glossaries/$source/$edition/";
    $lang = in_array($args['lang'], ['tr', 'en', 'de'], true) ? $args['lang'] : 'en';
    ll_enqueue_asset_by_timestamp('/css/source-glossary.css', 'll-source-glossary', []);
    ll_enqueue_asset_by_timestamp('/js/source-glossary.js', 'll-source-glossary-script', [], true);
    ob_start();
    ?>
    <div class="ll-sg" data-base="<?php echo esc_url($base); ?>" data-dictionary="<?php echo esc_url($url); ?>"
         data-lang="<?php echo esc_attr($lang); ?>" data-empty="<?php echo esc_attr($args['empty']); ?>"
         data-page="<?php echo esc_attr($args['page']); ?>">
        <a class="ll-sg__dictionary" href="<?php echo esc_url(add_query_arg('ll_dictionary_source', $source, $url)); ?>"><?php echo esc_html($args['open']); ?> →</a>
        <div class="ll-sg__browser" hidden>
            <div class="ll-sg__tools">
                <input type="search" aria-label="<?php echo esc_attr($args['search']); ?>" placeholder="<?php echo esc_attr($args['search']); ?>">
                <select aria-label="<?php echo esc_attr($args['page']); ?>"><option value=""><?php echo esc_html($args['pages']); ?></option></select>
                <span role="status" aria-live="polite"></span>
            </div>
            <div class="ll-sg__results" tabindex="-1"></div>
            <div class="ll-sg__nav">
                <button type="button" data-step="-1">← <?php echo esc_html($args['previous']); ?></button>
                <span></span>
                <button type="button" data-step="1"><?php echo esc_html($args['next']); ?> →</button>
            </div>
        </div>
    </div>
    <?php
    return trim(ob_get_clean());
}
add_shortcode('ll_source_glossary', 'll_tools_source_glossary_shortcode');
