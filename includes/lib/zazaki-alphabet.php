<?php
// Source strings stay in the site's working alphabet. Never filter stored post metadata.
if (!defined('WPINC')) { die; }

function ll_tools_zza_enabled(): bool {
    static $host;
    $host ??= in_array(wp_parse_url(home_url('/'), PHP_URL_HOST), ['zazacaogren.com', 'www.zazacaogren.com'], true);
    return (bool) apply_filters('ll_tools_zza_alphabet_enabled', $host);
}

function ll_tools_zza_target_wordsets(): array {
    // Hani currently has Turkish text even in its "target" word fields.
    return array_values(array_filter(array_map('absint',
        (array) apply_filters('ll_tools_zza_target_wordsets', [7957, 7958, 7970, 7978]))));
}

function ll_tools_zza_target_wordset(int $wordset_id): bool {
    return ll_tools_zza_enabled() && in_array($wordset_id, ll_tools_zza_target_wordsets(), true);
}

function ll_tools_zza_target_pair(int $wordset_id, string $title, string $translation): bool {
    $target = trim($title);
    $other = trim($translation);
    return $target !== '' && $other !== '' && $target !== $other && ll_tools_zza_target_wordset($wordset_id);
}

function ll_tools_zza_bedirxan(string $text): string {
    if (class_exists('Normalizer')) {
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
    }
    return strtr($text, [
        "I\u{0307}" => 'Î', "G\u{0306}" => 'X', "g\u{0306}" => 'x',
        'ı' => 'i', 'i' => 'î', 'İ' => 'Î', 'ğ' => 'x', 'Ğ' => 'X',
    ]);
}

/** Mark escaped, learner-visible Zazaki. Cache HTML independently of the reader. */
function ll_tools_zza_markup(string $escaped): string {
    return ($escaped === '' || !ll_tools_zza_enabled()) ? $escaped : '<span lang="zza" data-ll-zza>' . $escaped . '</span>';
}

/** Display names only. Keep Turkish titles and the course/lesson language settings intact. */
function ll_tools_zza_subtitle(?WP_Term $wordset = null, string $id = ''): string {
    if (!ll_tools_zza_enabled() || get_option('blogname') !== 'Zazaca Öğren') {
        return '';
    }

    $slug = $wordset->slug ?? null;
    $text = match ($slug) {
        null => 'Zazaki Bımus',
        'bingol-merkez' => 'Merkezê Çolig',
        'hani' => 'Hêni',
        'genc-sivan' => 'Darê Yêni – Siwan',
        'aksaray' => 'Kurdasî Sukke Aksaray',
        'dicle' => 'Piran',
        'dersim' => 'Dêrsım',
        default => '',
    };
    if ($text === '') {
        return '';
    }
    // Keep Hani's local spelling and the original Aksaray wordset wording in both alphabets.
    $project = !in_array($slug, ['hani', 'aksaray'], true);
    return ' <span class="ll-zza-subtitle" lang="zza"'
        . ($id !== '' ? ' id="' . esc_attr($id) . '"' : '')
        . ($project ? ' data-ll-zza' : '') . '>' . esc_html($text) . '</span>';
}

function ll_tools_zza_switch(): string {
    return ll_tools_zza_enabled() ? '<span data-ll-zza-slot></span>' : '';
}

function ll_tools_zza_enqueue(): void {
    if (!ll_tools_zza_enabled()) { return; }
    $admin = is_admin();
    if ($admin && !current_user_can('view_ll_tools')) { return; }
    $user_id = get_current_user_id();
    $stored = $user_id ? get_user_meta($user_id, 'll_zza_alphabet', true) : '';
    $handle = 'll-zazaki-alphabet';
    ll_enqueue_asset_by_timestamp('/css/zazaki-alphabet.css', $handle);
    ll_enqueue_asset_by_timestamp('/js/zazaki-alphabet.js', $handle, [], false);
    $strings = [
        'label' => __('Zazaki alphabet', 'll-tools-text-domain'),
        'error' => __('The alphabet could not be saved. Please try again.', 'll-tools-text-domain'),
        'busy' => __('Finish saving your edits before switching alphabets.', 'll-tools-text-domain'),
        'confirm' => __('Switching alphabets reloads the page. Discard unsaved changes?', 'll-tools-text-domain'),
    ];
    $lang = strtolower(substr(determine_locale(), 0, 2));
    // The site serves these locales even before a release reaches the language packs.
    if ($lang === 'tr') {
        $strings = ['label' => 'Zazaca alfabesi', 'error' => 'Alfabe kaydedilemedi. Lütfen yeniden deneyin.',
            'busy' => 'Alfabeyi değiştirmeden önce düzenlemelerinizi kaydedin.',
            'confirm' => 'Alfabe değişince sayfa yenilenir. Kaydedilmemiş değişiklikler silinsin mi?'];
    } elseif ($lang === 'de') {
        $strings = ['label' => 'Zazaki-Alphabet', 'error' => 'Alphabet konnte nicht gespeichert werden. Bitte erneut versuchen.',
            'busy' => 'Speichere deine Änderungen, bevor du das Alphabet wechselst.',
            'confirm' => 'Die Seite wird neu geladen. Ungespeicherte Änderungen verwerfen?'];
    }
    wp_localize_script($handle, 'llZzaConfig', [
        'stored' => $stored === 'bedirxan' ? 'bedirxan' : 'jacobson',
        'account' => (bool) $user_id, 'targetSets' => ll_tools_zza_target_wordsets(),
        'ajax' => admin_url('admin-ajax.php'), 'nonce' => $user_id ? wp_create_nonce('ll_zza_alphabet') : '',
        'admin' => $admin, 'i18n' => $strings,
    ]);
    if (!$admin) {
        ll_enqueue_asset_by_timestamp('/js/zazaki-extras.js', 'll-zazaki-extras', [$handle], true);
    }
}
add_action('wp_enqueue_scripts', 'll_tools_zza_enqueue', 1);
add_action('admin_enqueue_scripts', 'll_tools_zza_enqueue', 1);

function ll_tools_zza_save_preference(): void {
    // A personal display preference is available to learners, recorders and staff alike.
    check_ajax_referer('ll_zza_alphabet', 'nonce');
    $id = get_current_user_id();
    if (!$id || !ll_tools_zza_enabled() || !current_user_can('read')) {
        wp_send_json_error([], 403);
    }
    $choice = $_POST['alphabet'] ?? null;
    if (!in_array($choice, ['jacobson', 'bedirxan'], true)) { wp_send_json_error([], 400); }
    update_user_meta($id, 'll_zza_alphabet', $choice);
    if (get_user_meta($id, 'll_zza_alphabet', true) !== $choice) { wp_send_json_error([], 503); }
    wp_send_json_success(['alphabet' => $choice]);
}
add_action('wp_ajax_ll_zza_alphabet', 'll_tools_zza_save_preference');
