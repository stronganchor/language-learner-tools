<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * LL Tools — Bulk Word Import admin page.
 *
 * Allows privileged users to paste a list of vocabulary words and quickly
 * generate draft "words" posts. Titles are normalized so the first
 * character is capitalized, respecting Turkish-style dotted/dotless I
 * rules for Turkish and Zazaki wordsets.
 */

/**
 * Register the admin page under Tools.
 */
function ll_tools_get_bulk_word_import_capability(): string {
    return (string) apply_filters('ll_tools_bulk_word_import_capability', 'manage_options');
}

function ll_tools_current_user_can_bulk_word_import(): bool {
    return current_user_can(ll_tools_get_bulk_word_import_capability());
}

function ll_tools_bulk_word_import_max_rows(): int {
    return max(1, min(1000, (int) apply_filters('ll_tools_bulk_word_import_max_rows', 200)));
}

function ll_tools_bulk_word_import_max_bytes(): int {
    return max(1024, min(2 * 1024 * 1024, (int) apply_filters('ll_tools_bulk_word_import_max_bytes', 256 * 1024)));
}

function ll_tools_bulk_word_import_prepare_selectable_category_terms(array $categories, int $wordset_id = 0): array {
    if (function_exists('ll_tools_filter_category_terms_for_user')) {
        $categories = ll_tools_filter_category_terms_for_user((array) $categories);
    }

    $categories = array_values(array_filter((array) $categories, static function ($term): bool {
        if (!($term instanceof WP_Term) || is_wp_error($term) || $term->taxonomy !== 'word-category') {
            return false;
        }

        return (string) $term->slug !== 'uncategorized';
    }));

    if (empty($categories)) {
        return [];
    }

    if ($wordset_id > 0) {
        usort($categories, static function (WP_Term $left, WP_Term $right) use ($wordset_id): int {
            $left_label = function_exists('ll_tools_get_category_display_name')
                ? (string) ll_tools_get_category_display_name($left, ['wordset_ids' => [$wordset_id]])
                : (string) $left->name;
            $right_label = function_exists('ll_tools_get_category_display_name')
                ? (string) ll_tools_get_category_display_name($right, ['wordset_ids' => [$wordset_id]])
                : (string) $right->name;

            if (function_exists('ll_tools_locale_compare_strings')) {
                $cmp = ll_tools_locale_compare_strings($left_label, $right_label);
            } else {
                $cmp = strnatcasecmp($left_label, $right_label);
            }

            return ($cmp !== 0) ? $cmp : (((int) $left->term_id) <=> ((int) $right->term_id));
        });
    } elseif (function_exists('ll_tools_sort_category_terms_for_admin_selection')) {
        $categories = ll_tools_sort_category_terms_for_admin_selection($categories);
    } else {
        usort($categories, static function (WP_Term $left, WP_Term $right): int {
            return strnatcasecmp((string) $left->name, (string) $right->name);
        });
    }

    return $categories;
}

function ll_tools_bulk_word_import_get_selectable_categories(int $wordset_id, ?bool &$complete = null): array {
    $complete = true;
    $wordset_id = (int) $wordset_id;
    $owner_meta_key = defined('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY')
        ? (string) LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY
        : 'll_wordset_owner_id';
    $isolation_enabled = function_exists('ll_tools_is_wordset_isolation_enabled') && ll_tools_is_wordset_isolation_enabled();

    if ($wordset_id > 0 && $isolation_enabled) {
        $category_ids = function_exists('ll_tools_get_word_category_ids_for_wordset_scope')
            ? ll_tools_get_word_category_ids_for_wordset_scope($wordset_id)
            : [];

        if (empty($category_ids)) {
            return [];
        }

        $categories = get_terms([
            'taxonomy'   => 'word-category',
            'hide_empty' => false,
            'include'    => $category_ids,
            'orderby'    => 'name',
            'order'      => 'ASC',
        ]);

        $complete = !is_wp_error($categories);
        return !$complete
            ? []
            : ll_tools_bulk_word_import_prepare_selectable_category_terms((array) $categories, $wordset_id);
    }

    $categories = get_terms([
        'taxonomy'   => 'word-category',
        'hide_empty' => false,
        'orderby'    => 'name',
        'order'      => 'ASC',
        'meta_query' => [
            'relation' => 'OR',
            [
                'key'     => $owner_meta_key,
                'compare' => 'NOT EXISTS',
            ],
            [
                'key'     => $owner_meta_key,
                'value'   => 0,
                'compare' => '=',
                'type'    => 'NUMERIC',
            ],
        ],
    ]);

    $complete = !is_wp_error($categories);
    return !$complete
        ? []
        : ll_tools_bulk_word_import_prepare_selectable_category_terms((array) $categories);
}

function ll_tools_bulk_word_import_get_selectable_category_rows(int $wordset_id, ?bool &$complete = null): array {
    $rows = [];

    foreach (ll_tools_bulk_word_import_get_selectable_categories($wordset_id, $complete) as $term) {
        $label = $wordset_id > 0 && function_exists('ll_tools_get_category_display_name')
            ? (string) ll_tools_get_category_display_name($term, ['wordset_ids' => [$wordset_id]])
            : (function_exists('ll_tools_get_category_admin_selection_label')
                ? (string) ll_tools_get_category_admin_selection_label($term)
                : (string) $term->name);

        $rows[] = [
            'id' => (int) $term->term_id,
            'label' => $label !== '' ? $label : (string) $term->name,
        ];
    }

    return $rows;
}

function ll_tools_import_wordset_is_selectable(int $wordset_id): bool {
    if ($wordset_id === 0) {
        return true;
    }
    $term = get_term($wordset_id, 'wordset');
    return $term instanceof WP_Term && ll_tools_user_can_view_wordset($term);
}

function ll_tools_import_get_selectable_wordsets(): array {
    $terms = get_terms(['taxonomy' => 'wordset', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC']);
    return is_wp_error($terms) ? [] : array_values(array_filter($terms, 'll_tools_user_can_view_wordset'));
}

function ll_tools_bulk_word_import_read_category_choices(int $wordset_id) {
    $unavailable = static function () {
        return new WP_Error('categories_unavailable', __('Could not load categories.', 'll-tools-text-domain'), ['status' => 503]);
    };
    return ll_tools_with_complete_source_reads(static function () use ($wordset_id, $unavailable) {
        if (!ll_tools_import_wordset_is_selectable($wordset_id)) {
            return new WP_Error('invalid_wordset', __('Select a valid word set you can access.', 'll-tools-text-domain'), ['status' => 400]);
        }
        $complete = true;
        $rows = ll_tools_bulk_word_import_get_selectable_category_rows($wordset_id, $complete);
        return $complete ? $rows : $unavailable();
    }, $unavailable);
}

function ll_tools_ajax_bulk_word_import_categories(): void {
    $prompt_import = current_action() === 'wp_ajax_ll_tools_prompt_audio_import_categories';
    if (!($prompt_import ? ll_tools_current_user_can_prompt_audio_import() : ll_tools_current_user_can_bulk_word_import())) {
        wp_send_json_error(['message' => __('Permission denied.', 'll-tools-text-domain')], 403);
    }
    check_ajax_referer($prompt_import ? 'll_tools_prompt_audio_import_categories' : 'll_tools_bulk_word_import_categories', 'nonce');
    $scope = $_POST['wordset_id'] ?? null;
    if (!is_scalar($scope) || !ctype_digit((string) $scope)) {
        wp_send_json_error(['message' => __('Select a valid word set.', 'll-tools-text-domain')], 400);
    }
    $wordset_id = (int) $scope;
    $rows = ll_tools_bulk_word_import_read_category_choices($wordset_id);
    if (is_wp_error($rows)) {
        wp_send_json_error(['message' => $rows->get_error_message()], (int) $rows->get_error_data()['status']);
    }
    wp_send_json_success(['wordset_id' => $wordset_id, 'categories' => $rows]);
}
add_action('wp_ajax_ll_tools_bulk_word_import_categories', 'll_tools_ajax_bulk_word_import_categories');
add_action('wp_ajax_ll_tools_prompt_audio_import_categories', 'll_tools_ajax_bulk_word_import_categories');

function ll_tools_bulk_word_import_enqueue_admin_assets(string $hook_suffix): void {
    if ($hook_suffix !== 'tools_page_ll-bulk-word-import' || !ll_tools_current_user_can_bulk_word_import()) {
        return;
    }

    ll_tools_enqueue_import_category_selector('ll_tools_bulk_word_import_categories');
}
add_action('admin_enqueue_scripts', 'll_tools_bulk_word_import_enqueue_admin_assets');

function ll_tools_enqueue_import_category_selector(string $action): void {
    ll_enqueue_asset_by_timestamp('/js/bulk-word-import-admin.js', 'll-tools-bulk-word-import-admin', ['jquery'], true);
    wp_localize_script('ll-tools-bulk-word-import-admin', 'llBulkWordImportData', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'action' => $action,
        'nonce' => wp_create_nonce($action),
        'loading' => __('Loading categories…', 'll-tools-text-domain'),
        'error' => __('Could not load categories.', 'll-tools-text-domain'),
    ]);
}

function ll_tools_render_import_category_selector(int $wordset_id, int $selected_category): void {
    $rows = ll_tools_bulk_word_import_read_category_choices($wordset_id);
    ?>
    <select id="ll-bulk-word-import-category" name="ll_existing_category" class="regular-text" data-wordset="<?php echo $wordset_id; ?>" data-ready="<?php echo is_wp_error($rows) ? '0' : '1'; ?>">
        <option value="0"><?php esc_html_e('Leave uncategorized', 'll-tools-text-domain'); ?></option>
        <?php foreach (is_wp_error($rows) ? [] : $rows as $row) : ?>
            <option value="<?php echo (int) $row['id']; ?>" <?php selected($selected_category, $row['id']); ?>><?php echo esc_html($row['label']); ?></option>
        <?php endforeach; ?>
    </select>
    <span id="ll-bulk-word-import-category-status" role="status"></span>
    <button type="button" class="button button-secondary" id="ll-bulk-word-import-category-retry" hidden><?php esc_html_e('Retry', 'll-tools-text-domain'); ?></button>
    <?php
}

function ll_tools_register_bulk_word_import_page() {
    add_management_page(
        __('LL Bulk Word Import', 'll-tools-text-domain'),
        __('LL Bulk Word Import', 'll-tools-text-domain'),
        ll_tools_get_bulk_word_import_capability(),
        'll-bulk-word-import',
        'll_tools_render_bulk_word_import_page'
    );
}
add_action('admin_menu', 'll_tools_register_bulk_word_import_page');

/**
 * Capitalize the first character of a word, respecting Turkish-style casing rules.
 *
 * @param string $word Raw word from the import list.
 * @param int    $wordset_id Word set context for title-language casing rules.
 * @return string Normalized word title.
 */
function ll_tools_import_capitalize_word($word, int $wordset_id = 0) {
    $word = trim((string) $word);
    if ($word === '') {
        return '';
    }

    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        $first = mb_substr($word, 0, 1, 'UTF-8');
        $rest  = mb_substr($word, 1, null, 'UTF-8');

        $wordset_ids = $wordset_id > 0 ? [$wordset_id] : [];
        $title_language_raw = function_exists('ll_tools_get_wordset_title_language_label')
            ? (string) ll_tools_get_wordset_title_language_label($wordset_ids)
            : '';
        if ($title_language_raw === '') {
            $title_language_raw = (string) get_option('ll_target_language', '');
        }
        $uses_turkish_casing = function_exists('ll_tools_language_uses_turkish_casing')
            ? ll_tools_language_uses_turkish_casing($title_language_raw)
            : false;

        if ($uses_turkish_casing) {
            $first = function_exists('ll_tools_uppercase_first_char_for_language')
                ? ll_tools_uppercase_first_char_for_language($first, $title_language_raw)
                : mb_strtoupper($first, 'UTF-8');
        } else {
            $first = mb_strtoupper($first, 'UTF-8');
        }

        return $first . $rest;
    }

    // Fallback if multibyte functions are unavailable.
    return ucfirst($word);
}

/**
 * Read up to one row beyond the limit so callers can reject oversized pastes
 * before changing any records. Empty physical rows do not consume the limit.
 * Each row contains its first two cells and the count of any further cells.
 *
 * @return array|WP_Error
 */
function ll_tools_read_import_spreadsheet(string $paste, int $max_rows, int &$skipped_empty) {
    $paste = str_replace(["\r\n", "\r"], "\n", $paste);
    $start = str_starts_with($paste, "\xEF\xBB\xBF") ? 3 : 0;
    $field_start = true;
    $tabs = $commas = 0;
    $second_tab = $second_comma = null;
    $copy_from = $start;
    $quoted_prefix = '';
    $inserted_quotes = 0;
    $length = strlen($paste);
    $rows = [];

    for ($i = $start; $i <= $length; ++$i) {
        $char = $paste[$i] ?? "\n";
        if ($char === '"' && $field_start) {
            // Spreadsheet exports escape an embedded quote by doubling it.
            $legacy_quote_open = false;
            do {
                $end = strpos($paste, '"', $i + 1);
                if ($end === false) {
                    return new WP_Error('unclosed_quote', __('A quoted field is missing its closing quotation mark.', 'll-tools-text-domain'));
                }
                $i = $end;
                // Older pastes also used backslash-quoted speech. Convert an
                // interior escaped quote to CSV's doubled form while preserving
                // the literal backslash. A trailing path separator closes normally.
                if ($paste[$i - 1] === '\\') {
                    $next = $i + 1 + strspn($paste, ' ', $i + 1);
                    $suffix = $paste[$next] ?? "\n";
                    $boundary = ",\t\n";
                    if (($legacy_quote_open && $suffix === ',')
                        || ($suffix === '"' && str_contains($boundary, $paste[$next + 1] ?? "\n"))
                        || ($suffix !== '"' && !str_contains($boundary, $suffix))) {
                        $quoted_prefix .= substr($paste, $copy_from, $i - $copy_from + 1) . '"';
                        $copy_from = $i + 1;
                        $legacy_quote_open = !$legacy_quote_open;
                        ++$inserted_quotes;
                        continue;
                    }
                }
                if (($paste[$i + 1] ?? '') !== '"') {
                    break;
                }
                ++$i;
            } while (true);
            $field_start = false;
        } elseif ($char === "\n") {
            // Prefer spreadsheet tabs. Ignore remaining columns without allocating them.
            $width = ($tabs ? $second_tab : $second_comma) ?? ($i - $start + $inserted_quotes);
            $line = $inserted_quotes
                ? substr($quoted_prefix . substr($paste, $copy_from, $i - $copy_from), 0, $width)
                : substr($paste, $start, $width);
            $cells = str_getcsv($line, $tabs ? "\t" : ',', '"', '');
            $row = [trim((string) $cells[0]), trim((string) ($cells[1] ?? '')), max(0, ($tabs ?: $commas) - 1)];
            if ($row === ['', '', 0]) {
                ++$skipped_empty;
            } else {
                $rows[] = $row;
                if (count($rows) > $max_rows) {
                    break;
                }
            }
            $start = $i + 1;
            $copy_from = $start;
            $quoted_prefix = '';
            $inserted_quotes = 0;
            $tabs = $commas = 0;
            $second_tab = $second_comma = null;
            $field_start = true;
        } elseif ($char === "\t") {
            if (++$tabs === 2) {
                $second_tab = $i - $start + $inserted_quotes;
            }
            $field_start = true;
        } elseif ($char === ',') {
            if (++$commas === 2) {
                $second_comma = $i - $start + $inserted_quotes;
            }
            $field_start = $tabs === 0;
        } elseif ($char !== ' ') {
            $field_start = false;
        }
    }
    return $rows;
}

function ll_tools_bulk_word_import_parse_line($raw_line): array {
    $empty = 0;
    $rows = ll_tools_read_import_spreadsheet((string) $raw_line, 1, $empty);
    [$title, $translation, $extra] = is_wp_error($rows) ? ['', '', 0] : ($rows[0] ?? ['', '', 0]);
    return ['title' => $title, 'translation' => $translation, 'extra_columns' => $extra];
}

/** An incomplete new draft must not shadow the same spreadsheet row on retry. */
function ll_tools_import_incomplete_draft_error(int $post_id, string $label): string {
    $draft = get_post($post_id);
    if ($draft instanceof WP_Post && $draft->post_status === 'draft' && (int) $draft->post_author === get_current_user_id()
        && wp_trash_post($post_id) && in_array(get_post_status($post_id), ['trash', false], true)) {
        return sprintf(__('Could not save all fields for "%s". Retry this row.', 'll-tools-text-domain'), esc_html($label));
    }
    return sprintf(
        /* translators: 1: imported title, 2: ID of the incomplete post */
        __('Could not save all fields for "%1$s". Check post #%2$d before retrying this row.', 'll-tools-text-domain'),
        esc_html($label), $post_id
    );
}

function ll_tools_assign_import_draft_scope(int $post_id, int $category_id, int $wordset_id): bool {
    $terms = ['word-category' => $category_id, 'wordset' => $wordset_id];
    foreach ($terms as $taxonomy => $term_id) {
        if ($term_id > 0 && is_wp_error(wp_set_object_terms($post_id, [$term_id], $taxonomy, false))) {
            return false;
        }
    }
    foreach ($terms as $taxonomy => $term_id) {
        if ($term_id > 0 && !has_term($term_id, $taxonomy, $post_id)) {
            return false;
        }
    }
    return true;
}

/**
 * Render the Bulk Word Import page.
 */
function ll_tools_render_bulk_word_import_page() {
    if (!ll_tools_current_user_can_bulk_word_import()) {
        return;
    }

    $messages = [];
    $created = $created_with_translation = $skipped_existing = $skipped_empty = $rows_with_ignored_extra_columns = 0;
    $skipped_existing_words = [];
    $errors  = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ll_bulk_word_import_nonce'])) {
        check_admin_referer('ll_bulk_word_import', 'll_bulk_word_import_nonce');

        $raw_list = isset($_POST['ll_word_list']) ? (string) wp_unslash($_POST['ll_word_list']) : '';
        $parsed_rows = [];
        if (strlen($raw_list) > ll_tools_bulk_word_import_max_bytes()) {
            $errors[] = sprintf(
                __('Bulk word import is limited to %s of pasted text per request.', 'll-tools-text-domain'),
                size_format(ll_tools_bulk_word_import_max_bytes())
            );
        } else {
            $max_rows = ll_tools_bulk_word_import_max_rows();
            $parsed_rows = ll_tools_read_import_spreadsheet($raw_list, $max_rows, $skipped_empty);
            if (is_wp_error($parsed_rows)) {
                $errors[] = $parsed_rows->get_error_message();
            } elseif (count($parsed_rows) > $max_rows) {
                $errors[] = sprintf(
                    _n(
                        'Bulk word import is limited to %d row per request. Split the list and submit the remaining rows separately.',
                        'Bulk word import is limited to %d rows per request. Split the list and submit the remaining rows separately.',
                        $max_rows,
                        'll-tools-text-domain'
                    ),
                    $max_rows
                );
            }
        }

        if (empty($errors) && !array_filter(array_column($parsed_rows, 0), static fn(string $title): bool => ll_tools_sanitize_word_target_text($title) !== '')) {
            $errors[] = __('Please provide at least one word to import.', 'll-tools-text-domain');
        }

        $selected_category = isset($_POST['ll_existing_category']) ? (int) wp_unslash($_POST['ll_existing_category']) : 0;
        $selected_wordset  = isset($_POST['ll_existing_wordset']) ? (int) wp_unslash($_POST['ll_existing_wordset']) : 0;
        $new_category_name = isset($_POST['ll_new_category']) ? sanitize_text_field(wp_unslash($_POST['ll_new_category'])) : '';
        $category_id = 0;

        if (!ll_tools_import_wordset_is_selectable($selected_wordset)) {
            $errors[] = __('Select a valid word set you can access.', 'll-tools-text-domain');
        }
        if (empty($errors) && $selected_wordset > 0 && $selected_category > 0 && function_exists('ll_tools_get_effective_category_id_for_wordset')) {
            $effective_category_id = (int) ll_tools_get_effective_category_id_for_wordset($selected_category, $selected_wordset, true);
            if ($effective_category_id > 0) {
                $selected_category = $effective_category_id;
            }
        }

        if (empty($errors) && $new_category_name !== '') {
            if (function_exists('ll_tools_create_or_get_wordset_category')) {
                $result = ll_tools_create_or_get_wordset_category($new_category_name, $selected_wordset);
            } else {
                $existing = term_exists($new_category_name, 'word-category');
                if ($existing) {
                    $result = (int) (is_array($existing) ? $existing['term_id'] : $existing);
                } else {
                    $result = wp_insert_term($new_category_name, 'word-category');
                }
            }

            if (is_wp_error($result)) {
                $errors[] = sprintf(
                    __('Could not create the "%1$s" category: %2$s', 'll-tools-text-domain'),
                    esc_html($new_category_name),
                    esc_html($result->get_error_message())
                );
            } else {
                $category_id = (int) (is_array($result) ? ($result['term_id'] ?? 0) : $result);
                if ($category_id > 0) {
                    $messages[] = [
                        'type' => 'success',
                        'text' => sprintf(
                            __('Created or reused category "%s".', 'll-tools-text-domain'),
                            esc_html($new_category_name)
                        ),
                    ];
                }
            }
        } elseif ($selected_category > 0) {
            $category_id = $selected_category;
        }

        if (empty($errors)) {
            foreach ($parsed_rows as [$word, $translation, $extra_columns]) {
                $translation = sanitize_text_field($translation);
                if ($extra_columns > 0) {
                    $rows_with_ignored_extra_columns++;
                }

                $normalized = ll_tools_import_capitalize_word(ll_tools_sanitize_word_target_text($word), $selected_wordset);
                if ($normalized === '') {
                    $skipped_empty++;
                    continue;
                }

                // Duplicate detection scoped to selected wordset (or unassigned if none chosen), excluding trash
                $existing_ids = ll_tools_find_existing_word_ids_by_title_in_wordset($normalized, $selected_wordset);
                if (!empty($existing_ids)) {
                    $skipped_existing++;
                    $skipped_existing_words[] = $normalized;
                    continue;
                }

                $postarr = [
                    'post_type'   => 'words',
                    'post_status' => 'draft',
                    'post_title'  => $normalized,
                    'post_author' => get_current_user_id(),
                ];

                $post_id = wp_insert_post(wp_slash($postarr), true);
                if (is_wp_error($post_id)) {
                    $errors[] = sprintf(
                        __('Failed to create "%1$s": %2$s', 'll-tools-text-domain'),
                        esc_html($normalized),
                        esc_html($post_id->get_error_message())
                    );
                    continue;
                }

                if (!ll_tools_assign_import_draft_scope((int) $post_id, $category_id, $selected_wordset)) {
                    $errors[] = ll_tools_import_incomplete_draft_error((int) $post_id, $normalized);
                    continue;
                }

                if (is_wp_error(ll_tools_update_word_target_text((int) $post_id, $normalized, true))) {
                    $errors[] = ll_tools_import_incomplete_draft_error((int) $post_id, $normalized);
                    continue;
                }

                if ($translation !== '') {
                    ll_tools_update_word_default_translation_text((int) $post_id, $translation, true, $saved);
                    if (!$saved) {
                        $errors[] = ll_tools_import_incomplete_draft_error((int) $post_id, $normalized);
                        continue;
                    }
                    $created_with_translation++;
                }

                $created++;
            }

            if ($created > 0) {
                $messages[] = [
                    'type' => 'success',
                    'text' => sprintf(
                        _n('%d word was imported as a draft.', '%d words were imported as drafts.', $created, 'll-tools-text-domain'),
                        $created
                    ),
                ];
            }

            if ($created_with_translation > 0) {
                $messages[] = [
                    'type' => 'success',
                    'text' => sprintf(
                        _n(
                            '%d imported word included a translation.',
                            '%d imported words included translations.',
                            $created_with_translation,
                            'll-tools-text-domain'
                        ),
                        $created_with_translation
                    ),
                ];
            }

            if ($skipped_existing > 0) {
                // Show which specific words were skipped for easier review.
                $skipped_list = esc_html(implode(', ', $skipped_existing_words));
                $messages[] = [
                    'type' => 'info',
                    'text' => sprintf(
                        _n(
                            '%1$d word was skipped because it already exists: %2$s',
                            '%1$d words were skipped because they already exist: %2$s',
                            $skipped_existing,
                            'll-tools-text-domain'
                        ),
                        $skipped_existing,
                        $skipped_list
                    ),
                ];
            }

            if ($skipped_empty > 0) {
                $messages[] = [
                    'type' => 'info',
                    'text' => sprintf(
                        _n('%d empty line was ignored.', '%d empty lines were ignored.', $skipped_empty, 'll-tools-text-domain'),
                        $skipped_empty
                    ),
                ];
            }

            if ($rows_with_ignored_extra_columns > 0) {
                $messages[] = [
                    'type' => 'info',
                    'text' => sprintf(
                        _n(
                            'Ignored extra columns on %d row. Only the first two columns were imported.',
                            'Ignored extra columns on %d rows. Only the first two columns were imported.',
                            $rows_with_ignored_extra_columns,
                            'll-tools-text-domain'
                        ),
                        $rows_with_ignored_extra_columns
                    ),
                ];
            }
        }
    }

    // Fetch existing word sets for assignment
    $wordsets = ll_tools_import_get_selectable_wordsets();
    // Try to preselect the default wordset when available
    $default_wordset_id = 0;
    if (function_exists('ll_get_default_wordset_term_id')) {
        $default_wordset_id = (int) ll_get_default_wordset_term_id();
    }
    $has_posted_wordset = isset($_POST['ll_existing_wordset']);
    $posted_wordset = $has_posted_wordset ? (int) wp_unslash($_POST['ll_existing_wordset']) : 0;
    $selected_wordset_effective = $has_posted_wordset ? $posted_wordset : $default_wordset_id;
    if (!in_array($selected_wordset_effective, wp_list_pluck($wordsets, 'term_id'), true)) {
        $selected_wordset_effective = 0;
    }
    $selected_category_effective = isset($_POST['ll_existing_category']) ? (int) wp_unslash($_POST['ll_existing_category']) : 0;
    if ($selected_wordset_effective > 0 && $selected_category_effective > 0 && function_exists('ll_tools_get_effective_category_id_for_wordset')) {
        $effective_category_id = (int) ll_tools_get_effective_category_id_for_wordset($selected_category_effective, $selected_wordset_effective, false);
        if ($effective_category_id > 0) {
            $selected_category_effective = $effective_category_id;
        }
    }
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('LL Tools — Bulk Word Import', 'll-tools-text-domain'); ?></h1>

        <?php foreach ($messages as $notice) : ?>
            <div class="notice notice-<?php echo esc_attr($notice['type']); ?>"><p><?php echo wp_kses_post($notice['text']); ?></p></div>
        <?php endforeach; ?>

        <?php if (!empty($errors)) : ?>
            <div class="notice notice-error">
                <ul>
                    <?php foreach ($errors as $error) : ?>
                        <li><?php echo wp_kses_post($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post">
            <?php wp_nonce_field('ll_bulk_word_import', 'll_bulk_word_import_nonce'); ?>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="ll-word-list"><?php esc_html_e('Words to import', 'll-tools-text-domain'); ?></label></th>
                        <td>
                            <textarea id="ll-word-list" name="ll_word_list" rows="12" cols="60" class="large-text code" placeholder="<?php esc_attr_e('Enter one word per line, or word + translation separated by a tab or comma', 'll-tools-text-domain'); ?>"><?php echo isset($_POST['ll_word_list']) ? esc_textarea(wp_unslash($_POST['ll_word_list'])) : ''; ?></textarea>
                            <p class="description"><?php esc_html_e('Each row creates a new draft word post with the title automatically capitalized.', 'll-tools-text-domain'); ?></p>
                            <p class="description"><?php echo wp_kses_post(sprintf(__('Word only: %s', 'll-tools-text-domain'), '<code>bonjour</code>')); ?></p>
                            <p class="description"><?php echo wp_kses_post(sprintf(__('Word + translation with a tab: %s', 'll-tools-text-domain'), '<code>bonjour[TAB]hello</code>')); ?></p>
                            <p class="description"><?php echo wp_kses_post(sprintf(__('Word + translation with a comma: %s', 'll-tools-text-domain'), '<code>bonjour,hello</code>')); ?></p>
                            <p class="description"><?php esc_html_e('Copying two spreadsheet columns from Excel or Google Sheets usually produces tab-separated rows and works as-is. If a word or translation contains a comma, wrap that value in double quotes.', 'll-tools-text-domain'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="ll-bulk-word-import-wordset"><?php esc_html_e('Assign to word set', 'll-tools-text-domain'); ?></label></th>
                        <td>
                            <select id="ll-bulk-word-import-wordset" name="ll_existing_wordset" class="regular-text">
                                <option value="0"><?php esc_html_e('Leave unassigned', 'll-tools-text-domain'); ?></option>
                                <?php foreach ($wordsets as $set) : ?>
                                    <option value="<?php echo (int) $set->term_id; ?>" <?php selected($selected_wordset_effective, (int) $set->term_id); ?>><?php echo esc_html($set->name); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Choose a word set to assign to newly imported words so they appear in the recording interface for that set.', 'll-tools-text-domain'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="ll-bulk-word-import-category"><?php esc_html_e('Assign to existing category', 'll-tools-text-domain'); ?></label></th>
                        <td>
                            <?php ll_tools_render_import_category_selector($selected_wordset_effective, $selected_category_effective); ?>
                            <p class="description"><?php esc_html_e('Choose an existing word category for the imported words, or leave uncategorized.', 'll-tools-text-domain'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="ll-new-category"><?php esc_html_e('Create a new category', 'll-tools-text-domain'); ?></label></th>
                        <td>
                            <input type="text" id="ll-new-category" name="ll_new_category" class="regular-text" value="<?php echo isset($_POST['ll_new_category']) ? esc_attr(wp_unslash($_POST['ll_new_category'])) : ''; ?>" />
                            <p class="description"><?php esc_html_e('Optional. If provided, the new category will be created and used for all imported words.', 'll-tools-text-domain'); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>
            <?php submit_button(__('Import words', 'll-tools-text-domain')); ?>
        </form>
    </div>
    <?php
}

/**
 * Find existing non-trashed "words" posts by exact title within a wordset scope.
 * - If $wordset_term_id > 0: only posts assigned to that wordset.
 * - If $wordset_term_id === 0: only posts with NO wordset assigned.
 * Returns an array of post IDs.
 */
function ll_tools_find_existing_word_ids_by_title_in_wordset($title, $wordset_term_id = 0) {
    if (function_exists('ll_tools_lookup_existing_word_ids_by_title_in_wordset')) {
        return ll_tools_lookup_existing_word_ids_by_title_in_wordset((string) $title, (int) $wordset_term_id);
    }

    global $wpdb;
    $title = (string) $title;
    $wordset_term_id = (int) $wordset_term_id;

    if ($wordset_term_id > 0) {
        $sql = $wpdb->prepare(
            "SELECT p.ID\n             FROM {$wpdb->posts} p\n             INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID\n             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'wordset'\n             WHERE tt.term_id = %d\n               AND p.post_type = 'words'\n               AND p.post_status NOT IN ('trash','auto-draft')\n               AND p.post_title = %s",
            $wordset_term_id,
            $title
        );
        return array_map('intval', (array) $wpdb->get_col($sql));
    }

    $sql = $wpdb->prepare(
        "SELECT p.ID\n         FROM {$wpdb->posts} p\n         LEFT JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID\n         LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'wordset'\n         WHERE tt.term_taxonomy_id IS NULL\n           AND p.post_type = 'words'\n           AND p.post_status NOT IN ('trash','auto-draft')\n           AND p.post_title = %s",
        $title
    );
    return array_map('intval', (array) $wpdb->get_col($sql));
}
