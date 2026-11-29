<?php
/** Wordset configuration for ZIPA speaking games. */

defined('WPINC') || exit;

const LL_TOOLS_ZIPA_SETTINGS_META_KEY = '_ll_tools_zipa_settings';
const LL_TOOLS_ZIPA_CARD_LIMIT = 1000;
const LL_TOOLS_ZIPA_ROUND_WORD_LIMIT = 60;

function ll_tools_zipa_default_settings(): array {
    return [
        'enabled' => false,
        'audience' => 'learners',
        'browserModelManifestUrl' => '',
        'hostedEnabled' => false,
        'cardIds' => [],
        'cardReferences' => [],
        'ipaAliases' => [],
        'matcher' => [],
        'stackCapture' => [],
    ];
}

function ll_tools_zipa_get_settings(int $wordset_id): array {
    $stored = $wordset_id > 0 ? get_term_meta($wordset_id, LL_TOOLS_ZIPA_SETTINGS_META_KEY, true) : [];
    if (is_string($stored)) {
        $stored = strlen($stored) <= 294912 ? json_decode($stored, true, 24) : null;
    }
    if (!is_array($stored)) {
        return ll_tools_zipa_default_settings();
    }

    try {
        return ll_tools_zipa_sanitize_settings($stored);
    } catch (InvalidArgumentException $error) {
        return ll_tools_zipa_default_settings();
    }
}

function ll_tools_zipa_setting_error(string $field): InvalidArgumentException {
    /* translators: %s: ZIPA setting name. */
    return new InvalidArgumentException(sprintf(__('Check the ZIPA setting “%s”.', 'll-tools-text-domain'), $field));
}

function ll_tools_zipa_config_text($raw, string $field, int $max = 256, bool $allow_empty = false): string {
    if (!is_string($raw) || (!$allow_empty && trim($raw) === '') || strlen($raw) > $max
        || preg_match('/\A[^\p{Cc}<>]*\z/u', $raw) !== 1) {
        throw ll_tools_zipa_setting_error($field);
    }
    return $raw;
}

function ll_tools_zipa_config_array($raw, string $field, int $max, bool $list = false): array {
    if (!is_array($raw) || count($raw) > $max || ($list && array_values($raw) !== $raw)) {
        throw ll_tools_zipa_setting_error($field);
    }
    return $raw;
}

function ll_tools_zipa_config_text_list($raw, string $field, int $max, int $max_bytes, bool $allow_empty = false): array {
    return array_values(array_unique(array_map(
        static fn($value): string => ll_tools_zipa_config_text($value, $field, $max_bytes, $allow_empty),
        ll_tools_zipa_config_array($raw, $field, $max, true)
    )));
}

function ll_tools_zipa_config_id($raw, string $field): int {
    if ((!is_string($raw) && !is_int($raw)) || !preg_match('/\A[1-9][0-9]{0,15}\z/', (string) $raw)
        || (float) $raw > 9007199254740991 || (float) $raw > PHP_INT_MAX) {
        throw ll_tools_zipa_setting_error($field);
    }
    return (int) $raw;
}

function ll_tools_zipa_config_text_map($raw, string $field, bool $allow_empty = false, bool $single_symbol_keys = false): array {
    $map = [];
    foreach (ll_tools_zipa_config_array($raw, $field, 256) as $from => $to) {
        ll_tools_zipa_config_text($from, $field, 64);
        if ($single_symbol_keys && preg_match('/\A.\z/u', $from) !== 1) {
            throw ll_tools_zipa_setting_error($field);
        }
        $map[$from] = ll_tools_zipa_config_text($to, $field, 64, $allow_empty);
    }
    return $map;
}

/** Settings may refer only to publicly reachable files on this installation's origin. */
function ll_tools_zipa_config_asset_url($raw, string $field): string {
    $url = trim(ll_tools_zipa_config_text($raw, $field, 2048, true));
    if ($url === '') {
        return '';
    }
    $origin = wp_parse_url(home_url('/'));
    $parts = wp_parse_url($url);
    if (!is_array($origin) || !is_array($parts) || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['fragment']) || !str_starts_with($parts['path'] ?? '', '/')
        || str_contains($url, '\\') || str_starts_with($url, '//')) {
        throw ll_tools_zipa_setting_error($field);
    }
    if (str_starts_with($url, '/')) {
        $url = $origin['scheme'] . '://' . $origin['host'] . (isset($origin['port']) ? ':' . $origin['port'] : '') . $url;
        $parts = wp_parse_url($url);
    }

    $local_http = ($origin['scheme'] ?? '') === 'http'
        && in_array($origin['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true);
    $scheme = $local_http ? 'http' : 'https';
    $port = $local_http ? 80 : 443;
    if (($parts['scheme'] ?? '') !== $scheme || ($origin['scheme'] ?? '') !== $scheme
        || strcasecmp($parts['host'] ?? '', $origin['host'] ?? '') !== 0
        || ($parts['port'] ?? $port) !== ($origin['port'] ?? $port)
        || esc_url_raw($url, [$scheme]) !== $url) {
        throw ll_tools_zipa_setting_error($field);
    }
    return $url;
}

function ll_tools_zipa_sanitize_matcher_profile($raw): array {
    $profile = [];
    foreach (ll_tools_zipa_config_array($raw, 'matcher', 20) as $field => $value) {
        $profile[$field] = match ($field) {
            'inputSymbols' => ll_tools_zipa_config_text_map($value, $field, true, true),
            'lowercaseMap', 'uppercaseMap' => ll_tools_zipa_config_text_map($value, $field, false, true),
            'confusableGraphemes' => ll_tools_zipa_config_text_map($value, $field),
            'tiedPairs', 'ignorableIpaMarks', 'roundedVowels', 'joinedConfusables', 'internalJoinedConfusables'
                => ll_tools_zipa_config_text_list($value, $field, 96, 24),
            'roundedVowelOnsets', 'repairableConsonants', 'repairableVowels'
                => ll_tools_zipa_config_text($value, $field, 256, true),
            'openVowelAlternatives' => ll_tools_zipa_sanitize_vowel_alternatives($value),
            'soundSimilarity' => ll_tools_zipa_sanitize_sound_similarity($value),
            'closeForms' => ll_tools_zipa_sanitize_close_forms($value),
            'displayRules' => ll_tools_zipa_sanitize_display_rules($value),
            'ipaReplacements' => ll_tools_zipa_sanitize_ipa_replacements($value),
            default => throw ll_tools_zipa_setting_error((string) $field),
        };
    }
    return $profile;
}

function ll_tools_zipa_config_sound_pairs($raw, string $field): array {
    $pairs = ll_tools_zipa_config_array($raw, $field, 128, true);
    $unit_pattern = $field === 'consonantPairs' ? "/\\A'?[\\p{Ll}ʕ]{1,4}\\z/u" : '/\A[\p{Ll}ʕ]\z/u';
    $seen = [];
    foreach ($pairs as $pair) {
        $pair = ll_tools_zipa_config_array($pair, $field, 2, true);
        if (count($pair) !== 2 || $pair[0] === $pair[1]) {
            throw ll_tools_zipa_setting_error($field);
        }
        foreach ($pair as $symbol) {
            if (!is_string($symbol) || preg_match($unit_pattern, $symbol) !== 1) {
                throw ll_tools_zipa_setting_error($field);
            }
        }
        [$first, $second] = $pair;
        if (isset($seen[$first][$second])) {
            throw ll_tools_zipa_setting_error($field);
        }
        $seen[$first][$second] = $seen[$second][$first] = true;
    }
    return $pairs;
}

function ll_tools_zipa_sanitize_sound_similarity($raw): array {
    $rules = [];
    foreach (ll_tools_zipa_config_array($raw, 'soundSimilarity', 7) as $field => $value) {
        $rules[$field] = match ($field) {
            'vowelPairs', 'consonantPairs', 'initialPharyngealVowels' => ll_tools_zipa_config_sound_pairs($value, $field),
            'vowelFeatures', 'consonantFeatures' => ll_tools_zipa_config_sound_features($value, $field),
            'vowelLetters' => ll_tools_zipa_config_text($value, $field, 256, true),
            'pharyngeals' => ll_tools_zipa_config_text_list($value, $field, 96, 8),
            default => throw ll_tools_zipa_setting_error((string) $field),
        };
    }
    $vowels = $rules['vowelLetters'] ?? '';
    $pharyngeals = $rules['pharyngeals'] ?? [];
    if (preg_match('/\A\p{Ll}*\z/u', $vowels) !== 1) {
        throw ll_tools_zipa_setting_error('vowelLetters');
    }
    foreach ($pharyngeals as $marker) {
        // U+0295 has been classified as both a lowercase and an uncased letter.
        if (preg_match("/\\A[\\p{Ll}ʕ']{1,2}\\z/u", $marker) !== 1) {
            throw ll_tools_zipa_setting_error('pharyngeals');
        }
    }
    foreach ($rules['initialPharyngealVowels'] ?? [] as [$first, $second]) {
        if (!$pharyngeals || !str_contains($vowels, $first) || !str_contains($vowels, $second)) {
            throw ll_tools_zipa_setting_error('initialPharyngealVowels');
        }
    }
    return $rules;
}

function ll_tools_zipa_config_sound_features($raw, string $field): array {
    $vowels = $field === 'vowelFeatures';
    $features = ll_tools_zipa_config_array($raw, $field, 128);
    $unit_pattern = $vowels ? '/\A[\p{Ll}ʕ]\z/u' : "/\\A(?:'|'?[\\p{Ll}ʕ]{1,4})\\z/u";
    foreach ($features as $unit => $row) {
        $row = ll_tools_zipa_config_array($row, $field, 3, true);
        if (!is_string($unit) || preg_match($unit_pattern, $unit) !== 1 || count($row) !== 3) {
            throw ll_tools_zipa_setting_error($field);
        }
        [$position, $quality, $flag] = $row;
        $valid_quality = $vowels ? is_int($quality) && $quality >= 0 && $quality <= 4
            : is_string($quality) && preg_match('/\A[a-z]{1,24}\z/', $quality) === 1;
        if (!is_int($position) || $position < 0 || $position > ($vowels ? 6 : 7) || !$valid_quality || !is_bool($flag)) {
            throw ll_tools_zipa_setting_error($field);
        }
    }
    return $features;
}

function ll_tools_zipa_sanitize_vowel_alternatives($raw): array {
    $alternatives = [];
    foreach (ll_tools_zipa_config_array($raw, 'openVowelAlternatives', 96) as $vowel => $forms) {
        ll_tools_zipa_config_text($vowel, 'openVowelAlternatives', 24);
        $alternatives[$vowel] = ll_tools_zipa_config_text_list($forms, 'openVowelAlternatives', 24, 24);
    }
    return $alternatives;
}

function ll_tools_zipa_sanitize_close_forms($raw): array {
    $forms = [];
    foreach (ll_tools_zipa_config_array($raw, 'closeForms', LL_TOOLS_ZIPA_CARD_LIMIT) as $word_id => $entry) {
        $word_id = ll_tools_zipa_config_id($word_id, 'closeForms');
        $entry = ll_tools_zipa_config_array($entry, 'closeForms', 3);
        if (array_diff_key($entry, ['target' => true, 'heard' => true, 'inactiveCompetitorWordId' => true])) {
            throw ll_tools_zipa_setting_error('closeForms');
        }
        $forms[$word_id] = [
            'target' => ll_tools_zipa_config_text($entry['target'] ?? null, 'target'),
            'heard' => ll_tools_zipa_config_text_list($entry['heard'] ?? null, 'heard', 64, 256),
        ];
        if (array_key_exists('inactiveCompetitorWordId', $entry)) {
            $competitor = ll_tools_zipa_config_id($entry['inactiveCompetitorWordId'], 'inactiveCompetitorWordId');
            if ($competitor === $word_id) {
                throw ll_tools_zipa_setting_error('inactiveCompetitorWordId');
            }
            $forms[$word_id]['inactiveCompetitorWordId'] = $competitor;
        }
    }
    return $forms;
}

function ll_tools_zipa_sanitize_display_rules($raw): array {
    $rules = [];
    foreach (ll_tools_zipa_config_array($raw, 'displayRules', 4) as $field => $value) {
        $rules[$field] = match ($field) {
            'phones', 'finalPhones' => ll_tools_zipa_config_text_map($value, $field, true),
            'ignoredMarks' => ll_tools_zipa_config_text_list($value, $field, 96, 24),
            'clusters' => array_map(static function ($pair): array {
                $pair = ll_tools_zipa_config_array($pair, 'clusters', 2, true);
                return [ll_tools_zipa_config_text($pair[0] ?? null, 'clusters', 64),
                    ll_tools_zipa_config_text($pair[1] ?? null, 'clusters', 64, true)];
            }, ll_tools_zipa_config_array($value, 'clusters', 256, true)),
            default => throw ll_tools_zipa_setting_error((string) $field),
        };
    }
    return $rules;
}

function ll_tools_zipa_sanitize_ipa_replacements($raw): array {
    $rules = [];
    foreach (ll_tools_zipa_config_array($raw, 'ipaReplacements', 256, true) as $entry) {
        $rule = [];
        foreach (ll_tools_zipa_config_array($entry, 'ipaReplacements', 5) as $field => $value) {
            $rule[$field] = match ($field) {
                'from' => ll_tools_zipa_config_text($value, $field, 64),
                'to', 'ignorePreceding' => ll_tools_zipa_config_text($value, $field, 64, true),
                'precededBy', 'followedBy' => ll_tools_zipa_config_text_list($value, $field, 64, 64, true),
                default => throw ll_tools_zipa_setting_error((string) $field),
            };
        }
        if (!isset($rule['from'], $rule['to'])) {
            throw ll_tools_zipa_setting_error('ipaReplacements');
        }
        $rules[] = $rule;
    }
    return $rules;
}

function ll_tools_zipa_sanitize_card_references($raw): array {
    $cards = [];
    foreach (ll_tools_zipa_config_array($raw, 'cardReferences', LL_TOOLS_ZIPA_CARD_LIMIT) as $word_id => $entry) {
        $card = [];
        foreach (ll_tools_zipa_config_array($entry, 'cardReferences', 4) as $field => $value) {
            $card[$field] = match ($field) {
                'recordingId', 'audioAttachmentId' => ll_tools_zipa_config_id($value, $field),
                'imageUrl' => ll_tools_zipa_config_asset_url($value, $field),
                'ipa', 'title' => trim(ll_tools_zipa_config_text($value, $field)),
                default => throw ll_tools_zipa_setting_error((string) $field),
            };
        }
        if (isset($card['audioAttachmentId']) && (isset($card['recordingId']) || empty($card['ipa']))) {
            throw ll_tools_zipa_setting_error('audioAttachmentId');
        }
        $cards[ll_tools_zipa_config_id($word_id, 'cardReferences')] = $card;
    }
    return $cards;
}

/** A ZIPA-only reference must point to existing public audio on this site. */
function ll_tools_zipa_public_audio_attachment_url(int $attachment_id): string {
    $attachment = get_post($attachment_id);
    if (!$attachment instanceof WP_Post || $attachment->post_type !== 'attachment'
        || !in_array($attachment->post_status, ['publish', 'inherit'], true) || $attachment->post_password !== ''
        || !str_starts_with($attachment->post_mime_type, 'audio/')) {
        return '';
    }
    if ($attachment->post_parent) {
        $parent = get_post($attachment->post_parent);
        if (!$parent instanceof WP_Post || !is_post_publicly_viewable($parent) || $parent->post_password !== ''
            || !ll_tools_user_can_view_vocab_post($parent)) {
            return '';
        }
    }
    $path = get_attached_file($attachment_id);
    if (!is_string($path) || !is_file($path) || !is_readable($path)) {
        return '';
    }
    try {
        return ll_tools_zipa_config_asset_url((string) wp_get_attachment_url($attachment_id), 'audioAttachmentId');
    } catch (InvalidArgumentException $error) {
        return '';
    }
}

function ll_tools_zipa_sanitize_stack_capture($raw): array {
    $settings = [];
    foreach (ll_tools_zipa_config_array($raw, 'stackCapture', 4) as $field => $value) {
        if ($field === 'closeMic' && is_bool($value)) {
            $settings[$field] = $value;
            continue;
        }
        if (!is_int($value) && !is_float($value)) {
            throw ll_tools_zipa_setting_error((string) $field);
        }
        $settings[$field] = match ($field) {
            'speechStartThreshold', 'silenceThreshold' => $value > 0 && $value <= 1 ? $value : throw ll_tools_zipa_setting_error($field),
            'feedbackHoldMs' => is_int($value) && $value >= 0 && $value <= 5000 ? $value : throw ll_tools_zipa_setting_error($field),
            default => throw ll_tools_zipa_setting_error((string) $field),
        };
    }
    if (isset($settings['speechStartThreshold'], $settings['silenceThreshold'])
        && $settings['silenceThreshold'] > $settings['speechStartThreshold']) {
        throw ll_tools_zipa_setting_error('silenceThreshold');
    }
    return $settings;
}

function ll_tools_zipa_sanitize_settings(array $raw): array {
    $defaults = ll_tools_zipa_default_settings();
    $raw += $defaults;
    if (!is_bool($raw['enabled']) || !is_bool($raw['hostedEnabled'])
        || !in_array($raw['audience'], ['everyone', 'learners', 'managers'], true)) {
        throw ll_tools_zipa_setting_error('access');
    }
    $settings = array_intersect_key($raw, $defaults);
    $settings['browserModelManifestUrl'] = ll_tools_zipa_config_asset_url($raw['browserModelManifestUrl'], 'browserModelManifestUrl');
    $settings['cardIds'] = array_values(array_unique(array_map(
        static fn($id): int => ll_tools_zipa_config_id($id, 'cardIds'),
        ll_tools_zipa_config_array($raw['cardIds'], 'cardIds', LL_TOOLS_ZIPA_CARD_LIMIT, true)
    )));
    $settings['cardReferences'] = ll_tools_zipa_sanitize_card_references($raw['cardReferences']);
    $settings['matcher'] = ll_tools_zipa_sanitize_matcher_profile($raw['matcher']);
    $settings['stackCapture'] = ll_tools_zipa_sanitize_stack_capture($raw['stackCapture']);
    $settings['ipaAliases'] = [];
    foreach (ll_tools_zipa_config_array($raw['ipaAliases'], 'ipaAliases', LL_TOOLS_ZIPA_CARD_LIMIT) as $word_id => $aliases) {
        $settings['ipaAliases'][ll_tools_zipa_config_id($word_id, 'ipaAliases')] = ll_tools_zipa_config_text_list($aliases, 'ipaAliases', 64, 256);
    }
    $encoded = wp_json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($encoded) || strlen($encoded) > 98304) {
        throw ll_tools_zipa_setting_error('settings');
    }
    return array_replace($defaults, $settings);
}

/** Save one settings record. The caller must authorize the wordset and the action. */
function ll_tools_zipa_save_settings(int $wordset_id, array $raw) {
    $term = $wordset_id > 0 ? get_term($wordset_id, 'wordset') : null;
    if (!($term instanceof WP_Term)) {
        return new WP_Error('ll_zipa_invalid_wordset', __('Choose a valid wordset.', 'll-tools-text-domain'));
    }

    try {
        $settings = ll_tools_zipa_sanitize_settings($raw);
    } catch (InvalidArgumentException $error) {
        return new WP_Error('ll_zipa_invalid_setting', $error->getMessage());
    }

    $close_forms = $settings['matcher']['closeForms'] ?? [];
    $word_ids = array_unique(array_merge($settings['cardIds'], array_keys($settings['cardReferences']),
        array_keys($settings['ipaAliases']), array_keys($close_forms), array_column($close_forms, 'inactiveCompetitorWordId')));
    foreach (array_chunk($word_ids, 250) as $chunk) {
        _prime_post_caches($chunk, true, false);
    }
    foreach ($word_ids as $word_id) {
        if (get_post_type($word_id) !== 'words' || !has_term($wordset_id, 'wordset', $word_id)) {
            /* translators: %d: Word post ID. */
            return new WP_Error('ll_zipa_invalid_word', sprintf(__('Word %d must belong to this wordset.', 'll-tools-text-domain'), $word_id));
        }
    }
    foreach ($settings['cardReferences'] as $word_id => $reference) {
        if (isset($reference['recordingId']) && (get_post_type($reference['recordingId']) !== 'word_audio'
            || (int) wp_get_post_parent_id($reference['recordingId']) !== $word_id)) {
            /* translators: %d: Word post ID. */
            return new WP_Error('ll_zipa_invalid_recording', sprintf(__('Choose a recording that belongs to word %d.', 'll-tools-text-domain'), $word_id));
        }
        if (isset($reference['audioAttachmentId']) && ll_tools_zipa_public_audio_attachment_url($reference['audioAttachmentId']) === '') {
            return new WP_Error('ll_zipa_invalid_attachment', ll_tools_zipa_setting_error('audioAttachmentId')->getMessage());
        }
    }

    $picture_conflict = ll_tools_zipa_find_new_picture_conflict($settings, ll_tools_zipa_get_settings($wordset_id));
    if ($picture_conflict) {
        /* translators: 1: first word ID, 2: second word ID. */
        return new WP_Error('ll_zipa_duplicate_picture', sprintf(
            __('Words %1$d and %2$d use the same picture in this deck.', 'll-tools-text-domain'),
            $picture_conflict[0],
            $picture_conflict[1]
        ));
    }

    // Escaped Unicode keeps IPA extensions usable on legacy utf8mb3 termmeta tables.
    $encoded = wp_json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    if (!is_string($encoded)) {
        return new WP_Error('ll_zipa_save_failed', __('WordPress could not save the ZIPA settings.', 'll-tools-text-domain'));
    }
    if (get_term_meta($wordset_id, LL_TOOLS_ZIPA_SETTINGS_META_KEY, true) === $encoded) {
        return true;
    }
    $result = update_term_meta($wordset_id, LL_TOOLS_ZIPA_SETTINGS_META_KEY, wp_slash($encoded));
    if (is_wp_error($result)) {
        return $result;
    }
    return get_term_meta($wordset_id, LL_TOOLS_ZIPA_SETTINGS_META_KEY, true) === $encoded
        ? true
        : new WP_Error('ll_zipa_save_failed', __('WordPress could not save the ZIPA settings.', 'll-tools-text-domain'));
}

/** Match generated sizes to their upload, while retaining dynamic URL query parameters. */
function ll_tools_zipa_picture_url_key(string $url, string $upload_base): string {
    $origin_and_path = preg_replace('~^https?://~i', '', strtok($url, '?#') ?: '');
    $upload_path = preg_replace('~^https?://~i', '', $upload_base);
    if ($upload_path !== '' && str_starts_with($origin_and_path, $upload_path)) {
        return preg_replace('/-(?:\d+x\d+|scaled)(?=\.[a-z0-9]+$)/i', '', $origin_and_path);
    }
    return $url;
}

/** The explicit deck picture takes precedence over the word's default attachment. */
function ll_tools_zipa_picture_keys(int $word_id, string $override, string $upload_base): array {
    $attachment_id = ll_tools_get_effective_word_image_attachment_id_for_word($word_id);
    $default_url = $attachment_id ? wp_get_attachment_url($attachment_id) : '';
    $default_key = ll_tools_zipa_picture_url_key((string) $default_url, $upload_base);
    $url_key = $override === '' ? $default_key : ll_tools_zipa_picture_url_key($override, $upload_base);

    if ($override !== '' && $url_key !== $default_key) {
        $attachment_id = 0;
        if ($url_key !== $override) {
            // Try the original URL before removing WordPress's generated suffix.
            $attachment_id = attachment_url_to_postid(strtok($override, '?#'))
                ?: attachment_url_to_postid(wp_parse_url($override, PHP_URL_SCHEME) . '://' . $url_key);
        } elseif (wp_parse_url($override, PHP_URL_PATH) === wp_parse_url(home_url('/'), PHP_URL_PATH)) {
            wp_parse_str((string) wp_parse_url($override, PHP_URL_QUERY), $query);
            $proxy_id = is_scalar($query['lltools-img'] ?? null) ? absint($query['lltools-img']) : 0;
            $size = is_string($query['lltools-size'] ?? null) ? $query['lltools-size'] : '';
            $signature = is_string($query['lltools-sig'] ?? null) ? $query['lltools-sig'] : '';
            if ($proxy_id && hash_equals(hash_hmac('sha256', $proxy_id . '|' . $size, wp_salt('ll-tools-image-proxy')), $signature)) {
                $attachment_id = $proxy_id;
            }
        }
    }

    $keys = ll_tools_get_attachment_image_identity_keys($attachment_id);
    if ($url_key !== '') {
        $keys[] = 'url:' . $url_key;
    }
    return $keys;
}

/** Existing conflicts can be edited or removed. Reject new cards or image edits that add a conflict. */
function ll_tools_zipa_find_new_picture_conflict(array $settings, array $previous): array {
    $active_before = array_fill_keys($previous['cardIds'], true);
    $changed = [];
    foreach ($settings['cardIds'] as $word_id) {
        if (!isset($active_before[$word_id])
            || ($settings['cardReferences'][$word_id]['imageUrl'] ?? '') !== ($previous['cardReferences'][$word_id]['imageUrl'] ?? '')) {
            $changed[$word_id] = true;
        }
    }
    if (!$changed) {
        return [];
    }

    update_meta_cache('post', $settings['cardIds']);
    $upload_base = trailingslashit((string) (wp_get_upload_dir()['baseurl'] ?? ''));
    $owners = [];
    foreach ($settings['cardIds'] as $word_id) {
        $override = $settings['cardReferences'][$word_id]['imageUrl'] ?? '';
        foreach (ll_tools_zipa_picture_keys($word_id, $override, $upload_base) as $key) {
            if (isset($owners[$key]) && (isset($changed[$word_id]) || isset($changed[$owners[$key]]))) {
                return [$owners[$key], $word_id];
            }
            $owners[$key] ??= $word_id;
        }
    }
    return [];
}
