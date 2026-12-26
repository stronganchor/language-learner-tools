<?php
declare(strict_types=1);

final class DictionaryFeatureTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ll_tools_dictionary_browser_clear_query_error();

        if (function_exists('ll_tools_reset_dictionary_static_cache_purge_once_state')) {
            ll_tools_reset_dictionary_static_cache_purge_once_state();
        }
        if (function_exists('ll_tools_cloudflare_static_cache_reset_purge_once_state')) {
            ll_tools_cloudflare_static_cache_reset_purge_once_state();
        }
    }

    protected function tearDown(): void
    {
        global $wpdb;

        if (function_exists('ll_tools_dictionary_import_get_job_option_key')) {
            $like = $wpdb->esc_like(LL_TOOLS_DICTIONARY_IMPORT_JOB_OPTION_PREFIX) . '%';
            $option_names = $wpdb->get_col($wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                $like
            ));
            foreach ((array) $option_names as $option_name) {
                $job = get_option((string) $option_name);
                if (is_array($job) && function_exists('ll_tools_dictionary_import_delete_path')) {
                    ll_tools_dictionary_import_delete_path((string) ($job['job_dir'] ?? ''));
                }
                delete_option((string) $option_name);
            }
        }
        if (defined('LL_TOOLS_DICTIONARY_IMPORT_LOCK_OPTION_PREFIX')) {
            $lock_like = $wpdb->esc_like(LL_TOOLS_DICTIONARY_IMPORT_LOCK_OPTION_PREFIX) . '%';
            $lock_option_names = $wpdb->get_col($wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                $lock_like
            ));
            foreach ((array) $lock_option_names as $option_name) {
                delete_option((string) $option_name);
            }
        }
        if (defined('LL_TOOLS_DICTIONARY_STATIC_CACHE_REBUILD_LOCK_OPTION_PREFIX')) {
            $static_cache_lock_like = $wpdb->esc_like(LL_TOOLS_DICTIONARY_STATIC_CACHE_REBUILD_LOCK_OPTION_PREFIX) . '%';
            $static_cache_lock_option_names = $wpdb->get_col($wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                $static_cache_lock_like
            ));
            foreach ((array) $static_cache_lock_option_names as $option_name) {
                delete_option((string) $option_name);
            }
        }
        if (defined('LL_TOOLS_DICTIONARY_AJAX_CACHE_BUILD_LOCK_OPTION_PREFIX')) {
            $ajax_cache_lock_like = $wpdb->esc_like(LL_TOOLS_DICTIONARY_AJAX_CACHE_BUILD_LOCK_OPTION_PREFIX) . '%';
            $ajax_cache_lock_option_names = $wpdb->get_col($wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                $ajax_cache_lock_like
            ));
            foreach ((array) $ajax_cache_lock_option_names as $option_name) {
                delete_option((string) $option_name);
            }
        }
        unset($GLOBALS['ll_tools_dictionary_ajax_cache_build_leases']);
        unset($GLOBALS['ll_tools_dictionary_html_admitted']);
        if (function_exists('ll_tools_dictionary_import_clear_active_job_id')) {
            ll_tools_dictionary_import_clear_active_job_id();
        }
        if (defined('LL_TOOLS_DICTIONARY_IMPORT_LAST_JOB_META_KEY')) {
            $wpdb->delete(
                $wpdb->usermeta,
                ['meta_key' => LL_TOOLS_DICTIONARY_IMPORT_LAST_JOB_META_KEY],
                ['%s']
            );
        }
        if (function_exists('ll_tools_dictionary_import_read_history')) {
            foreach (ll_tools_dictionary_import_read_history() as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $backup_path = (string) ($entry['backup_snapshot_path'] ?? '');
                if ($backup_path !== '' && file_exists($backup_path)) {
                    if (function_exists('ll_tools_dictionary_delete_snapshot_backup_artifact')) {
                        ll_tools_dictionary_delete_snapshot_backup_artifact($backup_path);
                    } else {
                        @unlink($backup_path);
                    }
                }
            }
        }
        $_GET = [];
        $_POST = [];
        $_FILES = [];
        unset($_COOKIE[LL_TOOLS_I18N_COOKIE]);
        unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
        delete_option(LL_TOOLS_DICTIONARY_SOURCES_OPTION);
        delete_option(LL_TOOLS_DICTIONARY_IMPORT_HISTORY_OPTION);
        delete_option(LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION);
        if (defined('LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION')) {
            delete_option(LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION);
        }
        delete_option(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_STATE_OPTION);
        delete_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_VERSION_OPTION);
        delete_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_CURSOR_OPTION);
        delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_LOCK_KEY);
        if (defined('LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT')) {
            delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);
        }
        wp_clear_scheduled_hook(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK);
        foreach (get_posts([
            'post_type' => ['ll_dictionary_entry', 'words'],
            'post_status' => 'any',
            'numberposts' => -1,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
            'suppress_filters' => false,
        ]) as $post_id) {
            wp_delete_post((int) $post_id, true);
        }
        if (function_exists('ll_tools_dictionary_lookup_table_name') && function_exists('ll_tools_dictionary_lookup_table_exists') && ll_tools_dictionary_lookup_table_exists()) {
            $wpdb->query('TRUNCATE TABLE ' . ll_tools_dictionary_lookup_table_name());
        }
        unset($GLOBALS['ll_tools_dictionary_source_registry_cache']);
        unset($GLOBALS['ll_tools_dictionary_browser_cache_version']);
        if (function_exists('ll_tools_reset_dictionary_static_cache_purge_once_state')) {
            ll_tools_reset_dictionary_static_cache_purge_once_state();
        }
        ll_tools_bump_dictionary_browser_cache_version();
        if (function_exists('ll_tools_reset_dictionary_static_cache_purge_once_state')) {
            ll_tools_reset_dictionary_static_cache_purge_once_state();
        }
        if (function_exists('ll_tools_cloudflare_static_cache_reset_purge_once_state')) {
            ll_tools_cloudflare_static_cache_reset_purge_once_state();
        }
        parent::tearDown();
        ll_tools_dictionary_browser_clear_query_error();
    }

    public function test_dictionary_shortcode_defaults_to_unscoped_page_configuration(): void
    {
        $this->assertSame(0, ll_tools_dictionary_shortcode_resolve_wordset_id(''));
        $this->assertSame('[ll_dictionary wordset="0"]', ll_tools_get_dictionary_page_config()['post_content']);
    }

    public function test_dictionary_part_of_speech_labels_are_translatable(): void
    {
        $filter = static function ($translation, $text, $domain) {
            if ($domain !== 'll-tools-text-domain') {
                return $translation;
            }
            if ($text === 'Adjective') {
                return 'Sıfat';
            }
            if ($text === 'Noun') {
                return 'İsim';
            }

            return $translation;
        };

        add_filter('gettext', $filter, 10, 3);
        try {
            $this->assertSame('Sıfat', ll_tools_dictionary_get_part_of_speech_label('adjective', 'Adjective'));
            $this->assertSame('İsim', ll_tools_dictionary_get_part_of_speech_label('noun', 'Noun'));
            $this->assertSame('Custom POS', ll_tools_dictionary_get_part_of_speech_label('custom-pos', 'Custom POS'));
        } finally {
            remove_filter('gettext', $filter, 10);
        }
    }

    public function test_dictionary_interprets_combined_source_part_of_speech_abbreviations(): void
    {
        $this->ensurePartOfSpeechTerm('pronoun', 'Pronoun');
        $this->ensurePartOfSpeechTerm('postposition', 'Postposition');
        $this->ensurePartOfSpeechTerm('particle', 'Particle');

        $this->assertSame('pronoun', ll_tools_dictionary_resolve_pos_slug_from_entry_type('zm. || pn'));
        $this->assertSame('postposition', ll_tools_dictionary_resolve_pos_slug_from_entry_type('arka ed. || postp'));
        $this->assertSame('particle', ll_tools_dictionary_resolve_pos_slug_from_entry_type('f.ilgeci || v.prt'));

        $this->assertSame('Pronoun', ll_tools_dictionary_format_entry_type_label('zm. || pn'));
        $this->assertSame('Postposition', ll_tools_dictionary_format_entry_type_label('arka ed. || postp'));
        $this->assertSame('Particle', ll_tools_dictionary_format_entry_type_label('f.ilgeci || v.prt'));

        $sense = ll_tools_dictionary_sanitize_sense([
            'definition' => 'o (d.), su (d.)',
            'entry_type' => 'zm. || pn',
        ]);
        $this->assertSame('zm. || pn', (string) ($sense['entry_type'] ?? ''));
        $this->assertSame('pronoun', (string) ($sense['part_of_speech_slug'] ?? ''));

        $prepared = ll_tools_dictionary_prepare_import_row([
            'entry' => 'a',
            'definition_tr' => 'ile, -le/-la',
            'part_of_speech_abbr_tr' => 'arka ed. || postp',
        ], [
            'def_lang' => 'tr',
        ]);
        $this->assertSame('arka ed. || postp', (string) ($prepared['entry_type'] ?? ''));
        $this->assertSame('postposition', (string) ($prepared['part_of_speech_slug'] ?? ''));
    }

    public function test_dictionary_result_card_links_hidden_sense_count_to_entry_detail(): void
    {
        $html = ll_tools_dictionary_render_result_card([
            'title' => 'a ci finayis',
            'sense_count' => 2,
            'senses' => [
                [
                    'definition' => 'one visible sense',
                    'entry_type' => 'zm. || pn',
                ],
            ],
        ], 'https://example.test/sozluk/?ll_dictionary_entry=123');

        $this->assertStringContainsString('ll-dictionary__more-link', $html);
        $this->assertStringContainsString('data-ll-dictionary-detail-link', $html);
        $this->assertStringContainsString('href="https://example.test/sozluk/?ll_dictionary_entry=123"', $html);
        $this->assertStringContainsString('View details', $html);
        $this->assertStringContainsString('+ 1 more sense', $html);
    }

    public function test_dictionary_result_card_links_single_sense_with_examples_to_entry_detail(): void
    {
        $html = ll_tools_dictionary_render_result_card([
            'id' => 456,
            'title' => 'pising',
            'sense_count' => 1,
            'senses' => [
                [
                    'definition' => 'cat',
                    'entry_type' => 'noun',
                    'examples' => ['Pising kewt mal.'],
                    'example_translations' => ['The cat entered the house.'],
                ],
            ],
        ], 'https://example.test/sozluk/?ll_dictionary_entry=456');

        $this->assertStringContainsString('data-ll-dictionary-detail-link', $html);
        $this->assertStringContainsString('data-entry-id="456"', $html);
        $this->assertStringContainsString('View details', $html);
        $this->assertStringContainsString('1 example', $html);
    }

    public function test_dictionary_detail_renders_sense_breakdown_with_combined_definitions(): void
    {
        $this->ensurePartOfSpeechTerm('pronoun', 'Pronoun');
        $this->ensurePartOfSpeechTerm('postposition', 'Postposition');
        $this->ensurePartOfSpeechTerm('particle', 'Particle');

        $entry_id = wp_insert_post([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'a',
            'post_content' => 'o (d.), su (d.); ile, -le/-la; -a dogru',
        ], true);
        $this->assertIsInt($entry_id);
        $this->assertGreaterThan(0, $entry_id);

        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [
            [
                'definition' => 'o (d.), su (d.)',
                'translations' => ['tr' => 'o (d.), su (d.)'],
                'entry_type' => 'zm. || pn',
                'def_lang' => 'tr',
            ],
            [
                'definition' => 'ile, -le/-la',
                'translations' => ['tr' => 'ile, -le/-la'],
                'entry_type' => 'arka ed. || postp',
                'def_lang' => 'tr',
            ],
            [
                'definition' => '-a dogru',
                'translations' => ['tr' => '-a dogru'],
                'entry_type' => 'f.ilgeci || v.prt',
                'def_lang' => 'tr',
            ],
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, 'pronoun');

        $html = ll_tools_dictionary_render_detail_view((int) $entry_id, 'https://example.test/sozluk/', ['tr']);

        $this->assertStringContainsString('Definitions', $html);
        $this->assertStringContainsString('Senses', $html);
        $this->assertStringContainsString('o (d.), su (d.)', $html);
        $this->assertStringContainsString('ile, -le/-la', $html);
        $this->assertStringContainsString('-a dogru', $html);
        $this->assertStringContainsString('Pronoun', $html);
        $this->assertStringContainsString('Postposition', $html);
        $this->assertStringContainsString('Particle', $html);
        $this->assertStringNotContainsString('zm. || pn', $html);
        $this->assertStringNotContainsString('arka ed. || postp', $html);
        $this->assertStringNotContainsString('f.ilgeci || v.prt', $html);
    }

    public function test_dictionary_pos_metadata_backfill_updates_existing_senses(): void
    {
        delete_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_VERSION_OPTION);
        delete_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_CURSOR_OPTION);

        $entry_id = wp_insert_post([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'a',
            'post_content' => 'o (d.), su (d.)',
        ], true);
        $this->assertIsInt($entry_id);
        $this->assertGreaterThan(0, $entry_id);

        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [
            [
                'definition' => 'o (d.), su (d.)',
                'entry_type' => 'zm. || pn',
                'def_lang' => 'tr',
            ],
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TYPE_META_KEY, 'zm. || pn');

        $result = ll_tools_dictionary_backfill_sense_part_of_speech_metadata(25);

        $this->assertSame(1, (int) ($result['processed'] ?? 0));
        $this->assertSame(1, (int) ($result['updated'] ?? 0));
        $this->assertTrue((bool) ($result['complete'] ?? false));
        $this->assertSame(LL_TOOLS_DICTIONARY_SENSE_POS_META_TARGET_VERSION, (int) get_option(LL_TOOLS_DICTIONARY_SENSE_POS_META_VERSION_OPTION, 0));

        $senses = ll_tools_get_dictionary_entry_senses((int) $entry_id);
        $this->assertSame('pronoun', (string) ($senses[0]['part_of_speech_slug'] ?? ''));
        $this->assertSame('pronoun', (string) get_post_meta((int) $entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, true));
    }

    public function test_dictionary_language_key_normalizes_common_labels_for_browse_alphabets(): void
    {
        $this->assertSame('zza', ll_tools_dictionary_normalize_language_key('Zazaki'));
        $this->assertSame('zza', ll_tools_dictionary_normalize_language_key('Kirmanckî'));
        $this->assertSame('zza', ll_tools_dictionary_normalize_language_key('Dımılki'));
        $this->assertSame('tr', ll_tools_dictionary_normalize_language_key('Türkçe'));
        $this->assertSame('en', ll_tools_dictionary_normalize_language_key('English'));

        $this->assertSame('Â', ll_tools_dictionary_normalize_browse_letter('âlaverdiye', 'Zazaki'));
        $this->assertSame('Ç', ll_tools_dictionary_normalize_browse_letter('çermıqnayış', 'Zazaki'));
        $this->assertSame('Ê', ll_tools_dictionary_normalize_browse_letter('êk', 'Zazaki'));
        $this->assertSame('Ö', ll_tools_dictionary_normalize_browse_letter('öğretmen', 'Zazaki'));
        $this->assertSame('Ü', ll_tools_dictionary_normalize_browse_letter('üstad', 'Zazaki'));
        $this->assertSame('Û', ll_tools_dictionary_normalize_browse_letter('ûs', 'Zazaki'));
        $this->assertSame('', ll_tools_dictionary_normalize_browse_letter("'her", 'Zazaki'));

        $zazaki_alphabet = ll_tools_dictionary_get_language_browse_alphabet('Zazaki');
        $positions = array_flip($zazaki_alphabet);
        $this->assertContains('Ç', $zazaki_alphabet);
        $this->assertContains('Ş', $zazaki_alphabet);
        $this->assertContains('Â', $zazaki_alphabet);
        $this->assertContains('Ê', $zazaki_alphabet);
        $this->assertNotContains('Ħ', $zazaki_alphabet);
        $this->assertContains('Ö', $zazaki_alphabet);
        $this->assertContains('Ô', $zazaki_alphabet);
        $this->assertContains('Ü', $zazaki_alphabet);
        $this->assertContains('Û', $zazaki_alphabet);
        $this->assertLessThan($positions['Â'], $positions['A']);
        $this->assertLessThan($positions['B'], $positions['Â']);
        $this->assertLessThan($positions['Ö'], $positions['O']);
        $this->assertLessThan($positions['P'], $positions['Ô']);
        $this->assertLessThan($positions['Ü'], $positions['U']);
        $this->assertLessThan($positions['V'], $positions['Û']);
        $this->assertSame(
            ['A', 'Â', 'H', 'O', 'Ö', 'U', 'Ü', 'Û', 'Z'],
            ll_tools_dictionary_order_browse_letters(array_fill_keys(['Z', 'Â', 'A', 'Ħ', 'H', 'Ö', 'O', 'Û', 'Ü', 'U'], true), 'Zazaki')
        );
    }

    public function test_dictionary_static_cache_key_normalizes_display_args_and_ignores_nonce_noise(): void
    {
        $identity = [
            'page_id' => 123,
            'path' => '/sozluk',
        ];
        $first_key = ll_tools_dictionary_static_cache_key($identity, [
            'letter' => 'H',
            'll_dictionary_entry' => '70456',
            'll_dictionary_letter' => 'I',
            'll_dictionary_page' => '1',
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => 'first',
            'll_tools_auth' => 'register',
            'll_wordset_back' => home_url('/?ll_tools_auth=register'),
            'utm_source' => 'crawler',
        ], 'tr_TR');
        $second_key = ll_tools_dictionary_static_cache_key($identity, [
            'utm_source' => 'other',
            'll_tools_auth' => 'login',
            'll_wordset_back' => home_url('/?ll_tools_auth=login'),
            'll_locale_nonce' => 'second',
            'll_locale' => 'tr_TR',
            'll_dictionary_letter' => 'J',
            'll_dictionary_entry' => '70456',
        ], 'tr_TR');

        $this->assertSame($first_key, $second_key);
        $this->assertNotSame(
            $first_key,
            ll_tools_dictionary_static_cache_key($identity, [
                'll_dictionary_entry' => '70457',
            ], 'tr_TR')
        );
        $source_detail_key = ll_tools_dictionary_static_cache_key($identity, [
            'll_dictionary_entry' => '70456',
            'll_dictionary_source' => 'harun-turgut',
            'll_dictionary_letter' => 'I',
        ], 'tr_TR');
        $this->assertNotSame($first_key, $source_detail_key);

        $normalized = ll_tools_dictionary_static_cache_normalize_query_args([
            'letter' => 'H',
            'll_dictionary_entry' => '70456',
            'll_dictionary_letter' => 'I',
            'll_dictionary_page' => '9',
            'll_locale_nonce' => 'ignored',
            'll_tools_auth' => 'ignored',
            'll_wordset_back' => home_url('/?ll_tools_auth=register'),
            'll_locale' => 'tr_TR',
        ]);
        $this->assertSame([
            'll_dictionary_entry' => '70456',
        ], $normalized);
        $source_normalized = ll_tools_dictionary_static_cache_normalize_query_args([
            'll_dictionary_entry' => '70456',
            'll_dictionary_source' => 'harun-turgut',
            'll_dictionary_letter' => 'I',
        ]);
        $this->assertSame([
            'll_dictionary_entry' => '70456',
            'll_dictionary_source' => 'harun-turgut',
        ], $source_normalized);

        $legacy_normalized = ll_tools_dictionary_static_cache_normalize_query_args(['letter' => 'H']);
        $this->assertSame(['ll_dictionary_letter' => 'H'], $legacy_normalized);

        $search_normalized = ll_tools_dictionary_static_cache_normalize_query_args([
            'll_dictionary_q' => 'ro',
            'll_dictionary_letter' => 'B',
        ]);
        $this->assertSame(['ll_dictionary_q' => 'ro'], $search_normalized);

        $page_cap = static function (): int {
            return 25;
        };
        add_filter('ll_tools_dictionary_anonymous_live_search_page_cap', $page_cap);
        try {
            $this->assertSame(
                ['ll_dictionary_letter' => 'H', 'll_dictionary_page' => '25'],
                ll_tools_dictionary_static_cache_normalize_query_args([
                    'll_dictionary_letter' => 'H',
                    'll_dictionary_page' => '999999',
                ])
            );
        } finally {
            remove_filter('ll_tools_dictionary_anonymous_live_search_page_cap', $page_cap);
        }
    }

    public function test_dictionary_live_base_url_rejects_external_and_nonexistent_pages(): void
    {
        $dictionary_page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Canonical Dictionary Base',
            'post_content' => '[ll_dictionary]',
        ]);
        update_option('ll_default_dictionary_page_id', $dictionary_page_id);

        $this->assertSame(
            get_permalink($dictionary_page_id),
            ll_tools_dictionary_resolve_live_base_url('https://attacker.example/dictionary')
        );
        $this->assertSame(
            get_permalink($dictionary_page_id),
            ll_tools_dictionary_resolve_live_base_url(home_url('/not-a-real-dictionary-page/?random=1'))
        );
    }

    public function test_dictionary_static_cache_size_limit_is_filterable(): void
    {
        $limit = static function (): int {
            return 1234;
        };
        add_filter('ll_tools_dictionary_static_cache_max_bytes', $limit);
        try {
            $this->assertSame(1234, ll_tools_dictionary_static_cache_max_bytes());
        } finally {
            remove_filter('ll_tools_dictionary_static_cache_max_bytes', $limit);
        }
    }

    public function test_dictionary_static_cache_canonical_url_drops_conflicting_and_unsigned_args(): void
    {
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Canonical Dar',
        ]);
        $identity = [
            'page_id' => 123,
            'path' => '/sozluk',
        ];

        $canonical = ll_tools_dictionary_static_cache_canonical_url($identity, [
            'letter' => 'J',
            'll_dictionary_entry' => (string) $entry_id,
            'll_dictionary_letter' => 'Ü',
            'll_dictionary_page' => '9',
            'll_dictionary_source' => 'harun-turgut',
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => 'nonce',
            'll_wordset_back' => home_url('/?ll_tools_auth=register'),
            'foo' => 'bar',
        ]);
        $query = [];
        wp_parse_str((string) wp_parse_url($canonical, PHP_URL_QUERY), $query);

        $this->assertStringContainsString('/sozluk/', $canonical);
        $this->assertSame([
            'll_dictionary_entry' => (string) $entry_id,
            'll_dictionary_source' => 'harun-turgut',
        ], $query);

        $invalid = ll_tools_dictionary_static_cache_canonical_url($identity, [
            'll_dictionary_entry' => '999999',
            'll_dictionary_letter' => 'A',
            'll_locale_nonce' => 'nonce',
        ]);

        $this->assertSame('', (string) wp_parse_url($invalid, PHP_URL_QUERY));
    }

    public function test_dictionary_canonical_redirect_runs_on_front_page_without_static_cache(): void
    {
        $previous_show_on_front = get_option('show_on_front');
        $previous_page_on_front = get_option('page_on_front');

        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Dictionary Front Page',
            'post_content' => '[ll_dictionary]',
        ]);
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Front Page Dar',
        ]);

        try {
            update_option('show_on_front', 'page');
            update_option('page_on_front', $page_id);

            wp_set_current_user(0);
            $back_url = home_url('/?ll_tools_auth=register');
            $request_uri = '/?ll_wordset_back=' . rawurlencode($back_url)
                . '&ll_dictionary_entry=' . rawurlencode((string) $entry_id)
                . '&ll_locale_nonce=stale';
            $this->go_to(home_url($request_uri));
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = $request_uri;
            $_GET = [
                'll_wordset_back' => $back_url,
                'll_dictionary_entry' => (string) $entry_id,
                'll_locale_nonce' => 'stale',
            ];
            $_REQUEST = $_GET;

            $this->assertTrue(is_front_page());
            $this->assertFalse(ll_tools_dictionary_static_cache_has_safe_request_shape());
            $this->assertTrue(ll_tools_dictionary_static_cache_has_safe_canonical_request_shape());

            $redirect = $this->captureDictionaryRedirect(static function (): void {
                ll_tools_dictionary_static_cache_maybe_redirect_canonical_request();
            });

            $this->assertSame(home_url('/?ll_dictionary_entry=' . rawurlencode((string) $entry_id)), $redirect);

            $reject_redirect = static function (string $location): string {
                throw new RuntimeException('Auth request redirected to: ' . $location);
            };
            add_filter('wp_redirect', $reject_redirect);
            try {
                foreach ([
                    ['ll_tools_auth' => 'login'],
                    ['ll_tools_auth' => 'register'],
                    ['ll_tools_auth_feedback' => 'examplefeedback'],
                ] as $auth_args) {
                    $_GET = $auth_args;
                    $_REQUEST = $auth_args;
                    $_SERVER['REQUEST_URI'] = '/?' . http_build_query($auth_args);
                    ll_tools_dictionary_static_cache_maybe_redirect_canonical_request();
                    ll_tools_serve_dictionary_static_cache();
                    $this->assertArrayNotHasKey('ll_tools_dictionary_static_cache_request', $GLOBALS);
                }
            } finally {
                remove_filter('wp_redirect', $reject_redirect);
            }
        } finally {
            update_option('show_on_front', $previous_show_on_front);
            update_option('page_on_front', $previous_page_on_front);
        }
    }

    public function test_distinct_free_text_searches_share_budget_and_never_capture_html_on_dictionary_front_page(): void
    {
        $page_id = self::factory()->post->create([
            'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '[ll_dictionary]',
        ]);
        $old_show_on_front = get_option('show_on_front');
        $old_page_on_front = get_option('page_on_front');
        $old_ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $ip = '203.0.113.81';
        $config = static fn(): array => ['window' => 3600, 'ip_limit' => 1, 'site_limit' => 0];
        $die = static fn() => static function ($message, $title, $args): void {
            throw new RuntimeException('response-' . (int) $args['response']);
        };
        add_filter('ll_tools_dictionary_static_search_throttle', $config);
        add_filter('wp_die_handler', $die, PHP_INT_MAX);
        try {
            update_option('show_on_front', 'page');
            update_option('page_on_front', $page_id);
            wp_set_current_user(0);
            $this->go_to(home_url('/'));
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REMOTE_ADDR'] = $ip;
            $this->assertTrue(is_front_page());

            $_GET = ['ll_dictionary_q' => 'first query'];
            $_SERVER['REQUEST_URI'] = '/?ll_dictionary_q=first+query';
            ll_tools_serve_dictionary_static_cache();
            $this->assertArrayNotHasKey('ll_tools_dictionary_static_cache_request', $GLOBALS);
            $first_key = ll_tools_dictionary_static_cache_key();
            $this->assertFileDoesNotExist(ll_tools_dictionary_static_cache_file_path($first_key));

            $_GET = ['ll_dictionary_q' => 'different query', 'll_dictionary_entry' => '999999999', 'll_tools_auth' => 'login'];
            $_SERVER['REQUEST_URI'] = '/?' . http_build_query($_GET);
            $this->assertNotSame($first_key, ll_tools_dictionary_static_cache_key());
            try {
                ll_tools_serve_dictionary_static_cache();
                $this->fail('Distinct queries must share a bounded render budget.');
            } catch (RuntimeException $error) {
                $this->assertSame('response-429', $error->getMessage());
            }
            $this->assertArrayNotHasKey('ll_tools_dictionary_static_cache_request', $GLOBALS);

            $_GET = ['ll_dictionary_letter' => 'A'];
            $_SERVER['REQUEST_URI'] = '/?ll_dictionary_letter=A';
            ll_tools_serve_dictionary_static_cache();
            $this->assertArrayNotHasKey('ll_tools_dictionary_static_cache_request', $GLOBALS);
        } finally {
            remove_filter('ll_tools_dictionary_static_search_throttle', $config);
            remove_filter('wp_die_handler', $die, PHP_INT_MAX);
            ll_tools_public_ajax_reset_counter('ll_dict_static_search_ip_', $ip);
            update_option('show_on_front', $old_show_on_front);
            update_option('page_on_front', $old_page_on_front);
            if ($old_ip === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $old_ip;
            }
            $_GET = [];
        }
    }

    public function test_cold_dictionary_cache_lock_loser_defers_without_releasing_the_owner(): void
    {
        $page_id = self::factory()->post->create([
            'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '[ll_dictionary]',
        ]);
        wp_set_current_user(0);
        $this->go_to((string) get_permalink($page_id));
        // Simulate a competing request for a cacheable permalink.
        $key = $this->prepare_dictionary_html_request(['ll_dictionary_letter' => 'A']);
        $lock = ll_tools_dictionary_static_cache_rebuild_lock_option($key);
        $this->assertFileDoesNotExist(ll_tools_dictionary_static_cache_file_path($key));
        $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
        $expiry = get_option($lock);
        $disable_wait = static fn(): int => 0;
        $die = static fn() => static function ($message, $title, $args): void {
            throw new RuntimeException('response-' . (int) $args['response']);
        };
        add_filter('ll_tools_dictionary_static_cache_wait_ms', $disable_wait);
        add_filter('wp_die_handler', $die, PHP_INT_MAX);
        try {
            try {
                ll_tools_serve_dictionary_static_cache();
                $this->fail('A cold lock loser must not start another origin render.');
            } catch (RuntimeException $error) {
                $this->assertSame('response-503', $error->getMessage());
            }
            $this->assertSame($expiry, get_option($lock));
            $this->assertArrayNotHasKey('ll_tools_dictionary_static_cache_request', $GLOBALS);
        } finally {
            ll_tools_dictionary_static_cache_release_rebuild_lock($key);
            remove_filter('ll_tools_dictionary_static_cache_wait_ms', $disable_wait);
            remove_filter('wp_die_handler', $die, PHP_INT_MAX);
            $_GET = [];
        }
    }

    public function test_dictionary_static_cache_debug_logging_is_filterable(): void
    {
        $disabled = static function (): bool {
            return false;
        };
        $enabled = static function (): bool {
            return true;
        };

        add_filter('ll_tools_dictionary_static_cache_debug_enabled', $disabled);
        $this->assertFalse(ll_tools_dictionary_static_cache_debug_enabled());
        remove_filter('ll_tools_dictionary_static_cache_debug_enabled', $disabled);

        add_filter('ll_tools_dictionary_static_cache_debug_enabled', $enabled);
        $this->assertTrue(ll_tools_dictionary_static_cache_debug_enabled());
        remove_filter('ll_tools_dictionary_static_cache_debug_enabled', $enabled);
    }

    public function test_dictionary_static_cache_status_defaults_unset_php_status_to_success(): void
    {
        $this->assertSame(200, ll_tools_dictionary_static_cache_current_status_code());
        $this->assertSame(404, ll_tools_dictionary_static_cache_status_code_from_headers([
            'Content-Type: text/html',
            'HTTP/1.1 404 Not Found',
        ]));
        $this->assertSame(503, ll_tools_dictionary_static_cache_status_code_from_headers([
            'Status: 503 Service Unavailable',
        ]));
    }

    public function test_dictionary_static_cache_miss_uses_no_cache_until_response_is_known(): void
    {
        $this->assertSame('no-cache, must-revalidate', ll_tools_dictionary_static_cache_cache_control_value(false));
        $this->assertStringStartsWith('public, max-age=', ll_tools_dictionary_static_cache_cache_control_value(true));
    }

    public function test_dictionary_static_cache_storage_ttl_is_longer_than_browser_max_age(): void
    {
        $this->assertSame(7 * DAY_IN_SECONDS, ll_tools_dictionary_static_cache_ttl());
        $this->assertSame(5 * MINUTE_IN_SECONDS, ll_tools_dictionary_static_cache_browser_max_age());
        $this->assertSame('public, max-age=' . (5 * MINUTE_IN_SECONDS), ll_tools_dictionary_static_cache_cache_control_value(true));
        $this->assertSame('no-cache, must-revalidate', ll_tools_dictionary_static_cache_cache_control_value(false));
    }

    public function test_dictionary_static_cache_ttls_are_filterable_independently(): void
    {
        $ttl_filter = static function (): int {
            return 2 * DAY_IN_SECONDS;
        };
        $browser_filter = static function (): int {
            return 2 * HOUR_IN_SECONDS;
        };

        add_filter('ll_tools_dictionary_static_cache_ttl', $ttl_filter);
        add_filter('ll_tools_dictionary_static_cache_browser_max_age', $browser_filter);

        try {
            $this->assertSame(2 * DAY_IN_SECONDS, ll_tools_dictionary_static_cache_ttl());
            $this->assertSame(2 * HOUR_IN_SECONDS, ll_tools_dictionary_static_cache_browser_max_age());
            $this->assertSame('public, max-age=' . (2 * HOUR_IN_SECONDS), ll_tools_dictionary_static_cache_cache_control_value(true));
        } finally {
            remove_filter('ll_tools_dictionary_static_cache_ttl', $ttl_filter);
            remove_filter('ll_tools_dictionary_static_cache_browser_max_age', $browser_filter);
        }
    }

    public function test_dictionary_static_cache_rebuild_lock_blocks_parallel_rebuilds_until_released(): void
    {
        $key = md5('dictionary-static-cache-lock-test');
        $option = ll_tools_dictionary_static_cache_rebuild_lock_option($key);
        delete_option($option);

        try {
            $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
            $this->assertFalse(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));

            ll_tools_dictionary_static_cache_release_rebuild_lock($key);
            $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));

            update_option($option, (string) (time() - 10), false);
            $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
        } finally {
            delete_option($option);
        }
    }

    public function test_dictionary_static_cache_file_freshness_helpers_detect_stale_files(): void
    {
        $dir = ll_tools_dictionary_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = trailingslashit($dir) . 'dictionary-stale-helper-test.html';
        file_put_contents($file, '<!doctype html><html><body>stale helper</body></html>');
        touch($file, time() - 120);
        clearstatcache(true, $file);

        $this->assertFalse(ll_tools_dictionary_static_cache_file_is_fresh($file, 60));
        $this->assertTrue(ll_tools_dictionary_static_cache_file_is_stale($file, 60));

        touch($file, time());
        clearstatcache(true, $file);

        $this->assertTrue(ll_tools_dictionary_static_cache_file_is_fresh($file, 60));
        $this->assertFalse(ll_tools_dictionary_static_cache_file_is_stale($file, 60));
    }

    public function test_dictionary_static_cache_purge_clears_rebuild_locks(): void
    {
        $dir = ll_tools_dictionary_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $key = md5('dictionary-static-cache-purge-lock-test');
        $option = ll_tools_dictionary_static_cache_rebuild_lock_option($key);
        delete_option($option);

        $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
        $this->assertNotFalse(get_option($option, false));

        ll_tools_purge_dictionary_static_cache();

        $this->assertFalse(get_option($option, false));
    }

    public function test_dictionary_static_cache_locale_strategy_allows_only_site_default_locale(): void
    {
        if (function_exists('ll_tools_get_plugin_locales') && !in_array('tr_TR', ll_tools_get_plugin_locales(), true)) {
            $this->markTestSkipped('Turkish locale is not available in this test environment.');
        }

        $old_wplang = get_option('WPLANG');
        $old_autoswitch = get_option('ll_enable_browser_language_autoswitch');

        try {
            update_option('WPLANG', '');
            update_option('ll_enable_browser_language_autoswitch', 1);
            unset($_COOKIE[LL_TOOLS_I18N_COOKIE], $_SERVER['HTTP_ACCEPT_LANGUAGE']);
            $_GET = [];
            $_REQUEST = [];

            $this->assertSame('en_US', ll_tools_dictionary_static_cache_default_locale());
            $this->assertSame('', ll_tools_dictionary_static_cache_locale_bypass_reason());

            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'tr-TR,tr;q=0.9,en-US;q=0.8,en;q=0.7';

            $this->assertSame('tr_TR', ll_tools_dictionary_static_cache_current_public_locale());
            $this->assertSame('browser_locale', ll_tools_dictionary_static_cache_locale_bypass_reason());
            $this->assertSame('private, no-store, max-age=0', ll_tools_dictionary_static_cache_bypass_cache_control_value());

            unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
            $_COOKIE[LL_TOOLS_I18N_COOKIE] = 'tr_TR';

            $this->assertSame('tr_TR', ll_tools_dictionary_static_cache_current_public_locale());
            $this->assertSame('locale_cookie', ll_tools_dictionary_static_cache_locale_bypass_reason());
        } finally {
            update_option('WPLANG', $old_wplang);
            update_option('ll_enable_browser_language_autoswitch', $old_autoswitch);
            unset($_COOKIE[LL_TOOLS_I18N_COOKIE], $_SERVER['HTTP_ACCEPT_LANGUAGE']);
            $_GET = [];
            $_REQUEST = [];
        }
    }

    public function test_cacheable_dictionary_request_rejects_browser_locale_variant(): void
    {
        if (function_exists('ll_tools_get_plugin_locales') && !in_array('tr_TR', ll_tools_get_plugin_locales(), true)) {
            $this->markTestSkipped('Turkish locale is not available in this test environment.');
        }

        $old_wplang = get_option('WPLANG');
        $old_autoswitch = get_option('ll_enable_browser_language_autoswitch');
        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Cacheable Dictionary Locale',
            'post_name' => 'sozluk',
            'post_content' => '[ll_dictionary]',
        ]);
        $url = (string) get_permalink($page_id);

        try {
            update_option('WPLANG', '');
            update_option('ll_enable_browser_language_autoswitch', 1);
            wp_set_current_user(0);
            $_GET = [];
            $_REQUEST = [];
            unset($_COOKIE[LL_TOOLS_I18N_COOKIE]);

            $this->go_to($url);
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-US,en;q=0.9';
            $this->assertTrue(ll_tools_is_cacheable_dictionary_request());

            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'tr-TR,tr;q=0.9,en-US;q=0.8,en;q=0.7';
            $this->assertFalse(ll_tools_is_cacheable_dictionary_request());
            $this->assertSame('browser_locale', ll_tools_dictionary_static_cache_locale_bypass_reason());
        } finally {
            update_option('WPLANG', $old_wplang);
            update_option('ll_enable_browser_language_autoswitch', $old_autoswitch);
            unset($_COOKIE[LL_TOOLS_I18N_COOKIE], $_SERVER['HTTP_ACCEPT_LANGUAGE']);
            $_GET = [];
            $_REQUEST = [];
        }
    }

    public function test_cold_dictionary_search_capacity_is_shared_across_peers_without_creating_html(): void
    {
        $old_server = $_SERVER;
        $old_get = $_GET;
        $site_limit = static fn(): int => 1;
        $die = static fn() => static function ($message, $title, $args): void {
            throw new RuntimeException('response-' . (int) $args['response']);
        };
        $page_id = self::factory()->post->create([
            'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '[ll_dictionary]',
        ]);
        $url = (string) get_permalink($page_id);
        $first_peer = '203.0.113.207';
        $second_peer = '203.0.113.208';
        add_filter('ll_tools_dictionary_html_search_site_limit', $site_limit);
        add_filter('wp_die_handler', $die, PHP_INT_MAX);
        ll_tools_public_ajax_reset_counter('ll_dict_live_search_rl_', 'html-search-site');
        ll_tools_dictionary_live_search_reset_rate_limit($first_peer);
        ll_tools_dictionary_live_search_reset_rate_limit($second_peer);
        try {
            wp_set_current_user(0);
            $this->go_to($url);
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REMOTE_ADDR'] = $first_peer;
            $_GET = ['ll_dictionary_q' => 'cold search one'];
            $_SERVER['REQUEST_URI'] = wp_make_link_relative(ll_tools_dictionary_static_cache_canonical_url(
                ll_tools_dictionary_static_cache_request_identity(), $_GET
            ));
            ll_tools_serve_dictionary_static_cache();
            $this->assertEmpty($GLOBALS['ll_tools_dictionary_static_cache_request'] ?? []);

            $_SERVER['REMOTE_ADDR'] = $second_peer;
            $_GET['ll_dictionary_q'] = 'cold search two';
            $_SERVER['REQUEST_URI'] = wp_make_link_relative(ll_tools_dictionary_static_cache_canonical_url(
                ll_tools_dictionary_static_cache_request_identity(), $_GET
            ));
            try {
                ll_tools_serve_dictionary_static_cache();
                $this->fail('Expected a retryable site limit for a second search.');
            } catch (RuntimeException $error) {
                $this->assertSame('response-429', $error->getMessage());
            }
            $status = ll_tools_public_ajax_counter_status(
                'll_dict_live_search_rl_', $second_peer, ll_tools_dictionary_live_search_rate_limit_max_requests(),
                ll_tools_dictionary_live_search_rate_limit_window()
            );
            $this->assertSame(0, $status['count'], 'Site refusal refunds the peer reservation.');
        } finally {
            ll_tools_public_ajax_reset_counter('ll_dict_live_search_rl_', 'html-search-site');
            ll_tools_dictionary_live_search_reset_rate_limit($first_peer);
            ll_tools_dictionary_live_search_reset_rate_limit($second_peer);
            remove_filter('wp_die_handler', $die, PHP_INT_MAX);
            remove_filter('ll_tools_dictionary_html_search_site_limit', $site_limit);
            $_SERVER = $old_server;
            $_GET = $old_get;
        }
    }

    private function prepare_dictionary_html_request(array $args, string $method = 'GET'): string
    {
        $_GET = $args;
        $_SERVER['REQUEST_METHOD'] = $method;
        $identity = ll_tools_dictionary_static_cache_request_identity();
        $this->assertNotNull($identity);
        $_SERVER['REQUEST_URI'] = wp_make_link_relative(ll_tools_dictionary_static_cache_canonical_url($identity, $args));
        $key = ll_tools_dictionary_static_cache_key($identity, $args);
        $this->assertNotSame('', $key);
        @unlink(ll_tools_dictionary_static_cache_file_path($key));
        return $key;
    }

    public function test_dictionary_static_cache_only_publishes_visible_entries_and_populated_alphabet_pages(): void
    {
        $old_server = $_SERVER;
        $level = ob_get_level();
        $page_id = self::factory()->post->create([
            'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '[ll_dictionary]',
        ]);
        $visible = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry', 'post_status' => 'publish', 'post_title' => 'Admitted',
            'post_content' => 'Allowed dictionary entry',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($visible);
        $private_scope = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($private_scope, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $hidden = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry', 'post_status' => 'publish', 'post_title' => 'Hidden',
        ]);
        update_post_meta($hidden, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY, $private_scope);
        ll_tools_refresh_dictionary_entry_wordset_scope_meta($hidden);
        ll_tools_dictionary_refresh_entry_search_meta($hidden);
        $peer = '203.0.113.209';
        $files = [];
        try {
            wp_set_current_user(0);
            $this->go_to((string) get_permalink($page_id));
            $_SERVER['REMOTE_ADDR'] = $peer;
            $this->assertFalse(ll_tools_dictionary_static_cache_can_capture(['page_id' => $page_id, 'path' => '/other'], []));
            foreach ([
                [[], 'GET', true, true],
                [['ll_dictionary_entry' => (string) $visible], 'HEAD', true, true],
                [['ll_dictionary_letter' => 'A'], 'GET', true, true],
                [['ll_dictionary_entry' => (string) $hidden], 'GET', true, false],
                [['ll_dictionary_letter' => 'Q'], 'GET', true, false],
                [['ll_dictionary_letter' => 'A', 'll_dictionary_page' => '25'], 'GET', true, false],
                [['ll_dictionary_entry' => (string) $visible, 'll_dictionary_source' => 'invented'], 'GET', false, false],
                [['ll_dictionary_dialect' => 'invented'], 'GET', false, false],
                [['ll_dictionary_pos' => 'invented'], 'GET', false, false],
                [['ll_dictionary_source' => 'invented'], 'GET', false, false],
            ] as [$args, $method, $captures, $publishes]) {
                $key = $this->prepare_dictionary_html_request($args, $method);
                $files[] = $file = ll_tools_dictionary_static_cache_file_path($key);
                $label = $method . ' ' . wp_json_encode($args);
                ll_tools_serve_dictionary_static_cache();
                $this->assertSame($captures, !empty($GLOBALS['ll_tools_dictionary_static_cache_request']['active']), $label);
                if ($captures) {
                    echo '<!doctype html><html><body>' . ll_tools_dictionary_shortcode() . '</body></html>';
                    ll_tools_store_dictionary_static_cache();
                    if ($method === 'HEAD') {
                        $this->assertSame('', ob_get_contents());
                    }
                    ob_end_clean();
                    unset($GLOBALS['ll_tools_dictionary_static_cache_request']);
                }
                $this->assertSame($publishes, is_file($file), $label);
                $this->assertSame('', ll_tools_dictionary_static_cache_get_rebuild_lease_value($key), $label);
            }
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_dictionary_static_cache_request']);
            foreach ($files as $file) {
                @unlink($file);
            }
            ll_tools_public_ajax_reset_counter('ll_dict_live_search_rl_', 'html-browse-site');
            ll_tools_public_ajax_reset_counter('ll_dict_live_search_rl_', 'html-browse-peer:' . $peer);
            $_SERVER = $old_server;
        }
    }

    public function test_dictionary_cold_waiter_preserves_owner_and_browse_budget_covers_templates_and_cold_keys(): void
    {
        $old_server = $_SERVER;
        $level = ob_get_level();
        $site_limit = static fn(): int => 1;
        $die = static fn() => static function ($message, $title, $args): void {
            throw new RuntimeException('response-' . (int) $args['response']);
        };
        $page_id = self::factory()->post->create([
            'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '[ll_dictionary]',
        ]);
        $peers = ['203.0.113.210', '203.0.113.211'];
        add_filter('ll_tools_dictionary_html_browse_site_limit', $site_limit);
        add_filter('wp_die_handler', $die, PHP_INT_MAX);
        ll_tools_public_ajax_reset_counter('ll_dict_live_search_rl_', 'html-browse-site');
        try {
            wp_set_current_user(0);
            $this->go_to((string) get_permalink($page_id));
            $_SERVER['REMOTE_ADDR'] = $peers[0];
            $key = $this->prepare_dictionary_html_request([], 'HEAD');
            $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
            $lease = ll_tools_dictionary_static_cache_get_rebuild_lease_value($key);
            try {
                ll_tools_serve_dictionary_static_cache();
                $this->fail('A second cold request must not render the same page.');
            } catch (RuntimeException $error) {
                $this->assertSame('response-503', $error->getMessage());
            }
            $this->assertSame($lease, ll_tools_public_static_cache_read_generation_option(
                ll_tools_dictionary_static_cache_rebuild_lock_option($key)
            ));
            ll_tools_dictionary_static_cache_release_rebuild_lock($key);

            // Simulate two shortcode instances on one template outside the static route.
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_GET = ['ll_dictionary_dialect' => 'other'];
            $this->assertStringContainsString('data-ll-dictionary-root', ll_tools_dictionary_shortcode());
            $this->assertStringContainsString('data-ll-dictionary-root', ll_tools_dictionary_shortcode());
            $_SERVER['REMOTE_ADDR'] = $peers[1];
            $next_key = $this->prepare_dictionary_html_request(['ll_dictionary_letter' => 'Z']);
            try {
                ll_tools_serve_dictionary_static_cache();
                $this->fail('The site budget must also apply to a different cold key.');
            } catch (RuntimeException $error) {
                $this->assertSame('response-429', $error->getMessage());
            }
            $this->assertSame('', ll_tools_dictionary_static_cache_get_rebuild_lease_value($next_key));
            $this->assertEmpty($GLOBALS['ll_tools_dictionary_static_cache_request'] ?? []);
            $status = ll_tools_public_ajax_counter_status('ll_dict_live_search_rl_', 'html-browse-peer:' . $peers[1],
                60, ll_tools_dictionary_live_search_rate_limit_window());
            $this->assertSame(0, $status['count']);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_dictionary_static_cache_request']);
            ll_tools_public_ajax_reset_counter('ll_dict_live_search_rl_', 'html-browse-site');
            foreach ($peers as $peer) {
                ll_tools_public_ajax_reset_counter('ll_dict_live_search_rl_', 'html-browse-peer:' . $peer);
            }
            remove_filter('wp_die_handler', $die, PHP_INT_MAX);
            remove_filter('ll_tools_dictionary_html_browse_site_limit', $site_limit);
            $_SERVER = $old_server;
        }
    }

    public function test_dictionary_static_cache_store_writes_when_php_status_is_unset(): void
    {
        $dir = ll_tools_dictionary_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = trailingslashit($dir) . 'dictionary-store-test.html';
        @unlink($file);

        $key = md5('dictionary-store-test');
        $lock_option = ll_tools_dictionary_static_cache_rebuild_lock_option($key);
        delete_option($lock_option);
        $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $buffer_level = ob_get_level();
        $GLOBALS['ll_tools_dictionary_static_cache_request'] = [
            'active' => true,
            'publishable' => true,
            'key' => $key,
            'file' => $file,
            'lock_acquired' => true,
            'generation' => ll_tools_dictionary_static_cache_generation(),
            'lease_value' => ll_tools_dictionary_static_cache_get_rebuild_lease_value($key),
            'buffer_level' => $buffer_level,
        ];

        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('dictionary cache store test ', 40) . '</body></html>';
            ll_tools_store_dictionary_static_cache();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_dictionary_static_cache_request']);
        }

        $this->assertFileExists($file);
        $this->assertStringContainsString('dictionary cache store test', (string) file_get_contents($file));
        $this->assertFalse(get_option($lock_option, false));
        delete_option($lock_option);
    }

    public function test_dictionary_static_cache_rejects_a_capture_and_file_from_a_purged_generation(): void
    {
        $identity = ['page_id' => 71, 'path' => '/dictionary/'];
        $generation = ll_tools_dictionary_static_cache_generation();
        $key = ll_tools_dictionary_static_cache_key($identity, [], 'en_US', $generation);
        $file = ll_tools_dictionary_static_cache_file_path($key);
        $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
        $lease = ll_tools_dictionary_static_cache_get_rebuild_lease_value($key);

        ll_tools_purge_dictionary_static_cache();

        $this->assertNotSame($generation, ll_tools_dictionary_static_cache_generation());
        $this->assertNotSame($key, ll_tools_dictionary_static_cache_key($identity, [], 'en_US'));
        $this->storeDictionaryStaticCacheCapture($key, $file, $generation, $lease);
        $this->assertFileDoesNotExist($file);

        // Even if a filesystem race leaves the old body behind, it is inaccessible.
        file_put_contents($file, '<!doctype html><html><body>purged body</body></html>');
        try {
            $this->assertNull(ll_tools_dictionary_static_cache_read_prepared_file($file, $generation));
        } finally {
            unlink($file);
        }
    }

    public function test_dictionary_static_cache_old_owner_cannot_publish_or_release_a_successor(): void
    {
        $key = md5('dictionary-exact-owner-test');
        $file = ll_tools_dictionary_static_cache_file_path($key);
        $option = ll_tools_dictionary_static_cache_rebuild_lock_option($key);
        $generation = ll_tools_dictionary_static_cache_generation();
        $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
        $lease = ll_tools_dictionary_static_cache_get_rebuild_lease_value($key);
        $expired_lease = (time() - 1) . '|' . explode('|', $lease, 2)[1];
        update_option($option, $expired_lease, false);
        $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
        $successor = ll_tools_dictionary_static_cache_get_rebuild_lease_value($key);

        try {
            file_put_contents($file, '<!doctype html><html><body>successor body</body></html>');
            $this->storeDictionaryStaticCacheCapture($key, $file, $generation, $expired_lease);
            $this->assertStringContainsString('successor body', (string) file_get_contents($file));
            $this->assertSame($successor, get_option($option));
        } finally {
            ll_tools_dictionary_static_cache_release_rebuild_lock($key, $successor);
            @unlink($file);
        }
    }

    public function test_dictionary_static_cache_quarantines_reads_after_generation_write_failure(): void
    {
        global $wpdb;
        $generation = ll_tools_dictionary_static_cache_generation();
        $key = ll_tools_dictionary_static_cache_key(['page_id' => 72, 'path' => '/dictionary/'], [], 'en_US', $generation);
        $file = ll_tools_dictionary_static_cache_file_path($key);
        file_put_contents($file, '<!doctype html><html><body>retired body</body></html>');

        $fail = static function (string $query): string {
            if (stripos(ltrim($query), 'INSERT INTO') === 0
                && strpos($query, "'" . LL_TOOLS_DICTIONARY_STATIC_CACHE_GENERATION_OPTION . "'") !== false) {
                return 'SELECT * FROM ll_tools_nonexistent_dictionary_generation_test';
            }
            return $query;
        };
        $was_suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            $this->assertFalse(ll_tools_dictionary_static_cache_invalidate_generation());
            ll_tools_reset_dictionary_static_cache_purge_once_state();
            $this->assertFileExists(ll_tools_dictionary_static_cache_quarantine_file());
            $this->assertFileExists($file);
            $this->assertSame('', ll_tools_dictionary_static_cache_generation());
            $this->assertNull(ll_tools_dictionary_static_cache_read_prepared_file($file, $generation));
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($was_suppressed);
            $recovered = ll_tools_dictionary_static_cache_invalidate_generation();
            @unlink($file);
        }

        $this->assertTrue($recovered);
        $this->assertFileDoesNotExist(ll_tools_dictionary_static_cache_quarantine_file());
        $this->assertNotSame($generation, ll_tools_dictionary_static_cache_generation());
    }

    public function test_dictionary_static_cache_can_serve_private_files_while_legacy_retirement_is_pending(): void
    {
        $uploads = tempnam(sys_get_temp_dir(), 'll-dictionary-legacy-');
        $this->assertIsString($uploads);
        unlink($uploads);
        $this->assertTrue(wp_mkdir_p($uploads));
        $unsafe_legacy_path = trailingslashit($uploads) . LL_TOOLS_DICTIONARY_STATIC_CACHE_DIRNAME;
        file_put_contents($unsafe_legacy_path, 'leave untouched');
        $upload_dir = static function (array $paths) use ($uploads): array {
            $paths['basedir'] = $uploads;
            return $paths;
        };
        $schema = LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA_OPTION;
        $retired = LL_TOOLS_DICTIONARY_STATIC_CACHE_RETIRED_UPLOADS_OPTION;
        $retry = 'll_tools_dictionary_static_cache_retry_after';
        $previous = [];
        foreach ([$schema, $retired, $retry] as $option) {
            $previous[$option] = get_option($option, false);
            delete_option($option);
        }
        $file = '';
        add_filter('upload_dir', $upload_dir);

        try {
            ll_tools_dictionary_static_cache_maybe_purge_legacy_schema();

            $this->assertSame(LL_TOOLS_DICTIONARY_STATIC_CACHE_SCHEMA, (int) get_option($schema));
            $this->assertFalse(get_option($retired));
            $this->assertSame('leave untouched', file_get_contents($unsafe_legacy_path));

            $generation = ll_tools_dictionary_static_cache_generation();
            $key = ll_tools_dictionary_static_cache_key(['page_id' => 73, 'path' => '/dictionary/'], [], 'en_US', $generation);
            $file = ll_tools_dictionary_static_cache_file_path($key);
            $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
            $this->storeDictionaryStaticCacheCapture($key, $file, $generation, ll_tools_dictionary_static_cache_get_rebuild_lease_value($key));
            $this->assertStringContainsString('captured dictionary body', (string) ll_tools_dictionary_static_cache_read_prepared_file($file, $generation));

            unlink($unsafe_legacy_path);
            delete_option($retry);
            ll_tools_dictionary_static_cache_maybe_purge_legacy_schema();

            $this->assertTrue((bool) get_option($retired));
            $this->assertSame($generation, ll_tools_dictionary_static_cache_generation());
            $this->assertFileExists($file);
        } finally {
            remove_filter('upload_dir', $upload_dir);
            if ($file !== '') {
                @unlink($file);
            }
            @unlink($unsafe_legacy_path);
            rmdir($uploads);
            foreach ($previous as $option => $value) {
                if ($value === false) {
                    delete_option($option);
                } else {
                    update_option($option, $value, false);
                }
            }
        }
    }

    private function storeDictionaryStaticCacheCapture(string $key, string $file, string $generation, string $lease): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [];
        $buffer_level = ob_get_level();
        $GLOBALS['ll_tools_dictionary_static_cache_request'] = [
            'active' => true,
            'publishable' => true,
            'key' => $key,
            'file' => $file,
            'lock_acquired' => true,
            'generation' => $generation,
            'lease_value' => $lease,
            'buffer_level' => $buffer_level,
        ];
        ob_start();
        try {
            echo '<!doctype html><html><body>' . str_repeat('captured dictionary body ', 40) . '</body></html>';
            ll_tools_store_dictionary_static_cache();
        } finally {
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }
            unset($GLOBALS['ll_tools_dictionary_static_cache_request']);
        }
    }

    public function test_warm_read_lock_allows_a_distinct_dictionary_rebuild_lease(): void
    {
        $generation = ll_tools_dictionary_static_cache_generation();
        $warm_file = ll_tools_dictionary_static_cache_file_path(md5('warm-dictionary-reader'));
        $cold_key = md5('distinct-dictionary-rebuild');
        $this->assertTrue(wp_mkdir_p(dirname($warm_file)));
        file_put_contents($warm_file, '<!doctype html><html><body>warm dictionary body</body></html>');
        $reader = ll_tools_dictionary_static_cache_open_publication_lock(LOCK_SH | LOCK_NB);
        try {
            $this->assertIsResource($reader);
            $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($cold_key));
            $this->assertFalse(ll_tools_dictionary_static_cache_acquire_rebuild_lock($cold_key));
            $this->assertStringContainsString('warm dictionary body',
                (string) ll_tools_dictionary_static_cache_read_prepared_file($warm_file, $generation));
            $this->assertNull(ll_tools_dictionary_static_cache_open_publication_lock(LOCK_EX | LOCK_NB));
        } finally {
            ll_tools_dictionary_static_cache_release_rebuild_lock($cold_key);
            ll_tools_public_static_cache_close_publication_lock($reader);
            @unlink($warm_file);
        }
    }

    public function test_dictionary_payload_generation_does_not_adopt_another_requests_invalidation_mid_build(): void
    {
        $namespace = 'inflight_payload_test';
        $cache = [];
        $key = ll_tools_dictionary_browser_build_cache_key($namespace);

        // A separate request advances the stored generation while this builder
        // already has a snapshot. It must not relabel its output with the new key.
        $this->assertTrue(ll_tools_public_static_cache_write_generation_option(
            LL_TOOLS_DICTIONARY_STATIC_CACHE_GENERATION_OPTION,
            wp_generate_uuid4()
        ));
        try {
            ll_tools_dictionary_browser_store_cached_payload($namespace, [], ['version' => 'old'], 60, $cache);
            $this->assertSame(['version' => 'old'], get_transient($key));
            ll_tools_reset_dictionary_static_cache_purge_once_state();
            $this->assertNotSame($key, ll_tools_dictionary_browser_build_cache_key($namespace));
            $this->assertNull(ll_tools_dictionary_browser_get_cached_payload($namespace, [], $cache));
        } finally {
            delete_transient($key);
        }
    }

    public function test_dictionary_browser_counter_advances_from_database_even_with_a_stale_request_snapshot(): void
    {
        $option = LL_TOOLS_DICTIONARY_BROWSER_CACHE_VERSION_OPTION;
        update_option($option, 10, false);
        unset($GLOBALS['ll_tools_dictionary_browser_cache_version']);
        $this->assertSame(10, ll_tools_get_dictionary_browser_cache_version());
        update_option($option, 11, false);
        $this->assertSame(12, ll_tools_bump_dictionary_browser_cache_version());
        $this->assertSame(12, (int) get_option($option));
    }

    public function test_dictionary_browser_payloads_are_retired_after_a_legacy_counter_write_fault(): void
    {
        global $wpdb;
        $namespace = 'failed_dictionary_counter_test';
        $cache = [];
        ll_tools_dictionary_browser_store_cached_payload($namespace, [], ['version' => 'old'], 60, $cache);
        $key = ll_tools_dictionary_browser_build_cache_key($namespace);
        $crawler_key = ll_tools_ai_crawler_export_cache_key(['key' => 'dictionary']);
        $fault_count = 0;
        $fail = static function (string $query) use (&$fault_count): string {
            if (str_contains($query, "'" . LL_TOOLS_DICTIONARY_BROWSER_CACHE_VERSION_OPTION . "'")
                && stripos(ltrim($query), 'INSERT INTO') === 0) {
                $fault_count++;
                return 'SELECT * FROM ll_tools_missing_dictionary_counter_test';
            }
            return $query;
        };
        $was_suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            ll_tools_bump_dictionary_browser_cache_version();
            $this->assertSame(1, $fault_count);
            $this->assertNotSame($key, ll_tools_dictionary_browser_build_cache_key($namespace));
            $this->assertNotSame($crawler_key, ll_tools_ai_crawler_export_cache_key(['key' => 'dictionary']));
            $this->assertNull(ll_tools_dictionary_browser_get_cached_payload($namespace, [], $cache));
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($was_suppressed);
            delete_transient($key);
        }
    }


    public function test_dictionary_rebuild_release_cannot_match_a_case_only_different_owner(): void
    {
        $key = md5('dictionary-case-sensitive-owner');
        $option = ll_tools_dictionary_static_cache_rebuild_lock_option($key);
        $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
        $lease = ll_tools_dictionary_static_cache_get_rebuild_lease_value($key);
        $successor = $lease . 'a';
        update_option($option, $successor, false);
        try {
            ll_tools_dictionary_static_cache_release_rebuild_lock($key, strtoupper($successor));
            $this->assertSame($successor, get_option($option));
            ll_tools_dictionary_static_cache_release_rebuild_lock($key, $successor);
            $this->assertFalse(get_option($option, false));
        } finally {
            ll_tools_dictionary_static_cache_release_rebuild_lock($key, $lease);
        }
    }

    public function test_dictionary_password_change_prevents_an_older_public_capture_from_reappearing(): void
    {
        $entry = self::factory()->post->create(['post_type' => 'll_dictionary_entry', 'post_status' => 'publish',
            'post_title' => 'Previously public dictionary entry']);
        $this->completeLlToolsSimulatedRequest();
        $_GET = [];
        $generation = ll_tools_dictionary_static_cache_generation();
        $identity = ['page_id' => 74, 'path' => '/dictionary/'];
        $key = ll_tools_dictionary_static_cache_key($identity, [], 'en_US', $generation);
        $file = ll_tools_dictionary_static_cache_file_path($key);
        $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($key));
        $lease = ll_tools_dictionary_static_cache_get_rebuild_lease_value($key);
        $this->assertTrue(ll_tools_dictionary_static_cache_entry_is_public($entry));
        wp_update_post(['ID' => $entry, 'post_password' => 'private-now']);
        $this->assertFalse(ll_tools_dictionary_static_cache_entry_is_public($entry));
        $this->assertNotSame($generation, ll_tools_dictionary_static_cache_generation());
        $this->storeDictionaryStaticCacheCapture($key, $file, $generation, $lease);
        $this->assertFileDoesNotExist($file);
        // A retained obsolete file is rejected even when deletion was unavailable.
        file_put_contents($file, '<!doctype html><html><body>Previously public dictionary entry</body></html>');
        try {
            $this->assertNull(ll_tools_dictionary_static_cache_read_prepared_file($file, $generation));
            $current = ll_tools_dictionary_static_cache_generation();
            $current_key = ll_tools_dictionary_static_cache_key($identity, [], 'en_US', $current);
            $this->assertNotSame($key, $current_key);
            $this->assertTrue(ll_tools_dictionary_static_cache_acquire_rebuild_lock($current_key));
            $current_file = ll_tools_dictionary_static_cache_file_path($current_key);
            try {
                $this->storeDictionaryStaticCacheCapture($current_key, $current_file, $current,
                    ll_tools_dictionary_static_cache_get_rebuild_lease_value($current_key));
                $this->assertStringContainsString('captured dictionary body',
                    (string) ll_tools_dictionary_static_cache_read_prepared_file($current_file, $current));
            } finally {
                @unlink($current_file);
            }
        } finally {
            @unlink($file);
        }
    }

    public function test_dictionary_public_navigation_drops_nonce_auth_and_tracking_noise(): void
    {
        $clean_url = ll_tools_dictionary_strip_noise_query_args_from_url(
            'https://example.com/sozluk/?ll_locale=tr_TR&ll_locale_nonce=abc&ll_tools_auth=login&ll_wordset_back=https%3A%2F%2Fexample.com%2F%3Fll_tools_auth%3Dregister&utm_source=news&fbclid=1&foo=bar'
        );

        $this->assertStringContainsString('ll_locale=tr_TR', $clean_url);
        $this->assertStringContainsString('foo=bar', $clean_url);
        $this->assertStringNotContainsString('ll_locale_nonce', $clean_url);
        $this->assertStringNotContainsString('ll_tools_auth', $clean_url);
        $this->assertStringNotContainsString('ll_wordset_back', $clean_url);
        $this->assertStringNotContainsString('utm_source', $clean_url);
        $this->assertStringNotContainsString('fbclid', $clean_url);

        $_GET = [
            'll_dictionary_q' => 'ro',
            'll_locale' => 'tr_TR',
            'll_locale_nonce' => 'abc',
            'll_tools_auth' => 'register',
            'll_wordset_back' => home_url('/?ll_tools_auth=register'),
            'utm_source' => 'crawler',
            'foo' => 'bar',
        ];
        $hidden_inputs = ll_tools_dictionary_preserve_non_dictionary_query_inputs();

        $this->assertStringContainsString('name="ll_locale"', $hidden_inputs);
        $this->assertStringContainsString('name="foo"', $hidden_inputs);
        $this->assertStringNotContainsString('ll_dictionary_q', $hidden_inputs);
        $this->assertStringNotContainsString('ll_locale_nonce', $hidden_inputs);
        $this->assertStringNotContainsString('ll_tools_auth', $hidden_inputs);
        $this->assertStringNotContainsString('ll_wordset_back', $hidden_inputs);
        $this->assertStringNotContainsString('utm_source', $hidden_inputs);
    }

    public function test_dictionary_browser_cache_bump_purges_static_html_files(): void
    {
        $dir = ll_tools_dictionary_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $file = trailingslashit($dir) . 'dictionary-test.html';
        file_put_contents($file, '<!doctype html><html><body>cached</body></html>');
        $this->assertFileExists($file);

        ll_tools_bump_dictionary_browser_cache_version();

        $this->assertFileDoesNotExist($file);
    }

    public function test_dictionary_browser_cache_bump_purges_cloudflare_dictionary_url_when_configured(): void
    {
        $dictionary_page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Cloudflare Dictionary',
            'post_content' => '[ll_dictionary]',
        ]);
        update_option('ll_default_dictionary_page_id', $dictionary_page_id);
        $dictionary_url = (string) get_permalink($dictionary_page_id);
        $this->assertNotSame('', $dictionary_url);

        $zone_filter = static function (): string {
            return 'test-zone-id';
        };
        $token_filter = static function (): string {
            return 'test-api-token';
        };
        $http_requests = [];
        $http_filter = static function ($preempt, $args, $url) use (&$http_requests) {
            $http_requests[] = [
                'url' => $url,
                'args' => $args,
            ];

            return [
                'headers' => [],
                'body' => wp_json_encode(['success' => true]),
                'response' => [
                    'code' => 200,
                    'message' => 'OK',
                ],
                'cookies' => [],
                'filename' => null,
            ];
        };

        ll_tools_cloudflare_static_cache_reset_purge_once_state();
        if (function_exists('ll_tools_reset_dictionary_static_cache_purge_once_state')) {
            ll_tools_reset_dictionary_static_cache_purge_once_state();
        }
        add_filter('ll_tools_cloudflare_static_cache_zone_id', $zone_filter);
        add_filter('ll_tools_cloudflare_static_cache_api_token', $token_filter);
        add_filter('pre_http_request', $http_filter, 10, 3);
        try {
            ll_tools_bump_dictionary_browser_cache_version();
        } finally {
            remove_filter('pre_http_request', $http_filter, 10);
            remove_filter('ll_tools_cloudflare_static_cache_api_token', $token_filter);
            remove_filter('ll_tools_cloudflare_static_cache_zone_id', $zone_filter);
        }

        $this->assertCount(1, $http_requests);
        $this->assertSame('https://api.cloudflare.com/client/v4/zones/test-zone-id/purge_cache', (string) ($http_requests[0]['url'] ?? ''));
        $body = json_decode((string) ($http_requests[0]['args']['body'] ?? ''), true);
        $purged_files = array_values(array_filter(array_map('strval', (array) ($body['files'] ?? []))));
        $this->assertContains($dictionary_url, $purged_files);
        $this->assertSame($purged_files, array_values(array_unique($purged_files)));
    }

    public function test_dictionary_browser_cache_bump_purges_static_html_once_per_request(): void
    {
        $dir = ll_tools_dictionary_static_cache_dir();
        $this->assertNotSame('', $dir);
        $this->assertTrue(wp_mkdir_p($dir));

        $first_file = trailingslashit($dir) . 'dictionary-once-first.html';
        $second_file = trailingslashit($dir) . 'dictionary-once-second.html';
        @unlink($first_file);
        @unlink($second_file);

        if (function_exists('ll_tools_reset_dictionary_static_cache_purge_once_state')) {
            ll_tools_reset_dictionary_static_cache_purge_once_state();
        }

        file_put_contents($first_file, '<!doctype html><html><body>first</body></html>');
        $this->assertFileExists($first_file);

        ll_tools_bump_dictionary_browser_cache_version();
        $this->assertFileDoesNotExist($first_file);

        file_put_contents($second_file, '<!doctype html><html><body>second</body></html>');
        $this->assertFileExists($second_file);
        $generation = ll_tools_dictionary_static_cache_generation();

        $generation = ll_tools_dictionary_static_cache_generation();
        ll_tools_bump_dictionary_browser_cache_version();
        $this->assertFileExists($second_file);
        $this->assertNotSame($generation, ll_tools_dictionary_static_cache_generation());
        $this->assertNull(ll_tools_dictionary_static_cache_read_prepared_file($second_file, $generation));

        if (function_exists('ll_tools_reset_dictionary_static_cache_purge_once_state')) {
            ll_tools_reset_dictionary_static_cache_purge_once_state();
        }
        @unlink($second_file);
    }

    public function test_dictionary_browser_word_invalidation_skips_unlinked_words(): void
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Unlinked Cache Word',
        ]);
        $post = get_post($word_id);
        $this->assertInstanceOf(WP_Post::class, $post);

        $version = ll_tools_get_dictionary_browser_cache_version();
        ll_tools_dictionary_browser_invalidate_on_post_save($word_id, $post);
        $this->assertSame($version, ll_tools_get_dictionary_browser_cache_version());

        ll_tools_dictionary_browser_invalidate_on_terms_change($word_id, [], [], 'wordset');
        $this->assertSame($version, ll_tools_get_dictionary_browser_cache_version());

        ll_tools_dictionary_browser_invalidate_on_post_delete($word_id);
        $this->assertSame($version, ll_tools_get_dictionary_browser_cache_version());
    }

    public function test_dictionary_browser_word_invalidation_keeps_linked_words_fresh(): void
    {
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Linked Cache Entry',
        ]);
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Linked Cache Word',
        ]);
        update_post_meta($word_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, $entry_id);
        $post = get_post($word_id);
        $this->assertInstanceOf(WP_Post::class, $post);

        $version = ll_tools_get_dictionary_browser_cache_version();
        ll_tools_dictionary_browser_invalidate_on_post_save($word_id, $post);
        $this->assertGreaterThan($version, ll_tools_get_dictionary_browser_cache_version());

        $version = ll_tools_get_dictionary_browser_cache_version();
        ll_tools_dictionary_browser_invalidate_on_terms_change($word_id, [], [], 'wordset');
        $this->assertGreaterThan($version, ll_tools_get_dictionary_browser_cache_version());

        $version = ll_tools_get_dictionary_browser_cache_version();
        ll_tools_dictionary_browser_invalidate_on_post_delete($word_id);
        $this->assertGreaterThan($version, ll_tools_get_dictionary_browser_cache_version());
    }

    public function test_dictionary_browser_link_meta_changes_invalidate_without_word_save(): void
    {
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Meta Cache Entry',
        ]);
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Meta Cache Word',
        ]);

        $version = ll_tools_get_dictionary_browser_cache_version();
        update_post_meta($word_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, $entry_id);
        $this->assertGreaterThan($version, ll_tools_get_dictionary_browser_cache_version());

        $version = ll_tools_get_dictionary_browser_cache_version();
        update_post_meta($word_id, 'll_dictionary_unrelated_test_meta', '1');
        $this->assertSame($version, ll_tools_get_dictionary_browser_cache_version());

        $version = ll_tools_get_dictionary_browser_cache_version();
        delete_post_meta($word_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, $entry_id);
        $this->assertGreaterThan($version, ll_tools_get_dictionary_browser_cache_version());
    }

    public function test_dictionary_static_cache_refreshes_embedded_public_nonces(): void
    {
        $dictionary_nonce = wp_create_nonce('ll_tools_dictionary_live_search');
        $locale_nonce = wp_create_nonce(ll_tools_get_locale_switch_nonce_action());
        $stored = ll_tools_dictionary_static_cache_prepare_html_for_storage(
            '<script>' . $dictionary_nonce . '</script><form method="post"><input type="hidden" name="ll_locale_nonce" value="' . $locale_nonce . '"><button>Locale</button></form>'
        );

        $this->assertStringContainsString(LL_TOOLS_DICTIONARY_STATIC_CACHE_NONCE_PLACEHOLDER, $stored);
        $this->assertStringContainsString(LL_TOOLS_DICTIONARY_STATIC_CACHE_LOCALE_NONCE_PLACEHOLDER, $stored);
        $this->assertStringNotContainsString($dictionary_nonce, $stored);
        $this->assertStringNotContainsString($locale_nonce, $stored);

        $output = ll_tools_dictionary_static_cache_prepare_html_for_output($stored);
        $this->assertStringContainsString($dictionary_nonce, $output);
        $this->assertStringContainsString($locale_nonce, $output);
        $this->assertStringNotContainsString(LL_TOOLS_DICTIONARY_STATIC_CACHE_NONCE_PLACEHOLDER, $output);
        $this->assertStringNotContainsString(LL_TOOLS_DICTIONARY_STATIC_CACHE_LOCALE_NONCE_PLACEHOLDER, $output);
    }

    public function test_dictionary_ajax_cache_refreshes_with_browser_cache_version(): void
    {
        wp_set_current_user(0);

        $args = [
            'wordset_id' => 0,
            'search' => 'roc',
            'page' => 1,
        ];
        $payload = [
            'html' => '<article>Cached</article>',
            'has_active_query' => true,
            'url' => 'https://example.com/sozluk/?ll_dictionary_q=roc',
        ];

        ll_tools_dictionary_ajax_cache_set('live_search', $args, $payload);

        $this->assertSame($payload, ll_tools_dictionary_ajax_cache_get('live_search', $args));

        ll_tools_bump_dictionary_browser_cache_version();

        $this->assertNull(ll_tools_dictionary_ajax_cache_get('live_search', $args));
    }

    public function test_dictionary_ajax_cache_build_lock_blocks_parallel_builds_until_released(): void
    {
        wp_set_current_user(0);

        $args = [
            'wordset_id' => 0,
            'base_url' => 'https://example.com/sozluk/',
        ];
        $key = ll_tools_dictionary_ajax_cache_build_lock_key('toolbar_bootstrap', $args);
        $option = ll_tools_dictionary_ajax_cache_build_lock_option($key);
        delete_option($option);

        try {
            $this->assertNotSame('', $key);
            $this->assertTrue(ll_tools_dictionary_ajax_cache_acquire_build_lock($key));
            $this->assertFalse(ll_tools_dictionary_ajax_cache_acquire_build_lock($key));

            ll_tools_dictionary_ajax_cache_release_build_lock($key);
            $this->assertTrue(ll_tools_dictionary_ajax_cache_acquire_build_lock($key));

            update_option($option, (string) (time() - 10), false);
            $this->assertTrue(ll_tools_dictionary_ajax_cache_acquire_build_lock($key));
        } finally {
            delete_option($option);
        }
    }

    public function test_dictionary_toolbar_bootstrap_returns_retryable_warming_response_while_locked(): void
    {
        wp_set_current_user(0);

        $_POST = [
            'action' => 'll_tools_dictionary_toolbar_bootstrap',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'wordset_id' => 0,
        ];
        $_REQUEST = $_POST;

        $cache_args = [
            'wordset_id' => 0,
            'base_url' => ll_tools_dictionary_resolve_live_base_url('https://example.com/sozluk/'),
            'search_scopes' => ll_tools_dictionary_shortcode_resolve_search_scopes_from_request($_POST),
            'letter' => '',
            'pos_slug' => '',
            'source_ids' => [],
            'dialect' => '',
            'title_language' => function_exists('ll_tools_dictionary_get_effective_title_language_code')
                ? ll_tools_dictionary_get_effective_title_language_code(0)
                : '',
            'browse_letter_schema' => 8,
        ];
        $lock_key = ll_tools_dictionary_ajax_cache_build_lock_key('toolbar_bootstrap', $cache_args);
        $this->assertTrue(ll_tools_dictionary_ajax_cache_acquire_build_lock($lock_key));

        try {
            $warming = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_toolbar_bootstrap();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
            ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
        }

        $this->assertFalse((bool) ($warming['success'] ?? true));
        $this->assertSame('cache_warming', (string) ($warming['data']['code'] ?? ''));
        $this->assertSame(5, (int) ($warming['data']['retry_after'] ?? 0));
        $this->assertNull(ll_tools_dictionary_ajax_cache_get('toolbar_bootstrap', $cache_args));

        $_POST = [
            'action' => 'll_tools_dictionary_toolbar_bootstrap',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'wordset_id' => 0,
        ];
        $_REQUEST = $_POST;

        try {
            $ready = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_toolbar_bootstrap();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue((bool) ($ready['success'] ?? false));
        $this->assertIsArray(ll_tools_dictionary_ajax_cache_get('toolbar_bootstrap', $cache_args));
    }

    public function test_dictionary_live_search_returns_retryable_warming_response_before_consuming_client_budget(): void
    {
        wp_set_current_user(0);
        $previous_remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.84';
        $no_wait = static function (): int {
            return 0;
        };
        $one_request = static function (): int {
            return 1;
        };
        add_filter('ll_tools_dictionary_live_search_build_wait_ms', $no_wait);
        add_filter('ll_tools_dictionary_live_search_rate_limit_max_requests', $one_request);
        ll_tools_dictionary_live_search_reset_rate_limit();

        $_POST = [
            'action' => 'll_tools_dictionary_live_search',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'wordset_id' => 0,
            'll_dictionary_q' => 'roc',
            'll_dictionary_page' => '1',
        ];
        $_REQUEST = $_POST;
        $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes_from_request($_POST);
        $cache_args = [
            'wordset_id' => 0,
            'per_page' => 20,
            'sense_limit' => 3,
            'linked_word_limit' => 4,
            'gloss_lang' => '',
            'base_url' => ll_tools_dictionary_resolve_live_base_url('https://example.com/sozluk/'),
            'search' => 'roc',
            'search_scopes' => $search_scopes,
            'letter' => '',
            'page' => 1,
            'pos_slug' => '',
            'source_ids' => [],
            'dialect' => '',
            'preferred_languages' => ll_tools_dictionary_shortcode_resolve_display_languages($search_scopes, 0, ''),
            'title_language' => ll_tools_dictionary_get_effective_title_language_code(0),
            'browse_letter_schema' => 8,
            'has_active_query' => true,
            'query_limits' => [
                'result_depth_limit' => ll_tools_dictionary_anonymous_live_search_result_depth_cap(),
                'candidate_scan_limit' => ll_tools_dictionary_anonymous_live_search_candidate_scan_cap(),
            ],
        ];
        $lock_key = ll_tools_dictionary_ajax_cache_build_lock_key('live_search', $cache_args);
        $this->assertTrue(ll_tools_dictionary_ajax_cache_acquire_build_lock($lock_key));

        try {
            $warming = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_live_search();
            });
            $first_budget_reservation = ll_tools_dictionary_live_search_rate_limit_status();
        } finally {
            ll_tools_dictionary_ajax_cache_release_build_lock($lock_key);
            ll_tools_dictionary_live_search_reset_rate_limit();
            remove_filter('ll_tools_dictionary_live_search_rate_limit_max_requests', $one_request);
            remove_filter('ll_tools_dictionary_live_search_build_wait_ms', $no_wait);
            $_POST = [];
            $_REQUEST = [];
            if ($previous_remote_addr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $previous_remote_addr;
            }
        }

        $this->assertFalse((bool) ($warming['success'] ?? true));
        $this->assertSame('cache_warming', (string) ($warming['data']['code'] ?? ''));
        $this->assertGreaterThan(0, (int) ($warming['data']['retry_after'] ?? 0));
        $this->assertTrue((bool) ($first_budget_reservation['allowed'] ?? false));
        $this->assertNull(ll_tools_dictionary_ajax_cache_get('live_search', $cache_args));
    }

    public function test_clearing_dictionary_search_does_not_cache_an_empty_result_for_each_page_size(): void
    {
        wp_set_current_user(0);
        $writes = 0;
        $trackWrites = static function ($ttl) use (&$writes) {
            ++$writes;
            return $ttl;
        };
        add_filter('ll_tools_dictionary_ajax_cache_ttl', $trackWrites);
        try {
            $url = ll_tools_dictionary_resolve_live_base_url();
            foreach ([17, 21] as $size) {
                $_REQUEST = $_POST = [
                    'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
                    'base_url' => $url,
                    'll_dictionary_q' => '  ',
                    'per_page' => $size,
                    'll_dictionary_page' => '4',
                ];
                $response = $this->run_json_endpoint('ll_tools_dictionary_handle_live_search');
                $this->assertTrue($response['success']);
                $this->assertFalse($response['data']['has_active_query']);
                $this->assertFalse($response['data']['is_limited']);
                $this->assertSame('', $response['data']['html']);
                $this->assertSame($url, $response['data']['url']);
            }
            $this->assertSame(0, $writes);
        } finally {
            remove_filter('ll_tools_dictionary_ajax_cache_ttl', $trackWrites);
            $_REQUEST = $_POST = [];
        }
    }

    public function test_dictionary_live_search_accepts_direct_one_character_ajax_search_without_filters(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        $result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Ava',
                'definition' => 'water',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $this->assertIsArray($result);
        ll_tools_bump_dictionary_browser_cache_version();

        wp_set_current_user(0);

        $_POST = [
            'action' => 'll_tools_dictionary_live_search',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'll_dictionary_q' => 'a',
            'll_dictionary_page' => '1',
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_live_search();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue((bool) ($response['success'] ?? false));
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $this->assertTrue((bool) ($data['has_active_query'] ?? false));
        $this->assertStringContainsString('Ava', (string) ($data['html'] ?? ''));
        $this->assertStringContainsString('ll_dictionary_q=a', (string) ($data['url'] ?? ''));
    }

    public function test_dictionary_shortcode_accepts_direct_one_character_search_without_filters(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        $result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Ava',
                'definition' => 'water',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $this->assertIsArray($result);

        ll_tools_install_dictionary_lookup_schema();
        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();
        ll_tools_bump_dictionary_browser_cache_version();
        wp_set_current_user(0);

        $_GET = [
            'll_dictionary_q' => 'a',
        ];

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('query', $capture);
        try {
            $html = do_shortcode('[ll_dictionary]');
        } finally {
            remove_filter('query', $capture);
            $_GET = [];
        }

        $this->assertStringNotContainsString('No entries found.', $html);
        $this->assertStringContainsString('Ava', $html);
        $queries_sql = implode("\n", $queries);
        $this->assertStringContainsString(ll_tools_dictionary_lookup_table_name(), $queries_sql);
        $this->assertStringContainsString("LIKE 'a%'", $queries_sql);
        $this->assertStringNotContainsString("LIKE '%a%'", $queries_sql);
        $this->assertStringNotContainsString('GROUP BY l.entry_id', $queries_sql);
        $this->assertStringNotContainsString('search_index.meta_value', $queries_sql);
    }

    public function test_dictionary_live_search_clamps_anonymous_page_cache_keys(): void
    {
        wp_set_current_user(0);
        $cap_filter = static function (): int {
            return 3;
        };
        add_filter('ll_tools_dictionary_anonymous_live_search_page_cap', $cap_filter);

        $_POST = [
            'action' => 'll_tools_dictionary_live_search',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'll_dictionary_q' => 'a',
            'll_dictionary_page' => '999',
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_live_search();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
            remove_filter('ll_tools_dictionary_anonymous_live_search_page_cap', $cap_filter);
        }

        $this->assertTrue((bool) ($response['success'] ?? false));

        $search_scopes = ll_tools_dictionary_shortcode_resolve_search_scopes_from_request([]);
        $base_cache_args = [
            'wordset_id' => 0,
            'per_page' => 20,
            'sense_limit' => 3,
            'linked_word_limit' => 4,
            'gloss_lang' => '',
            'base_url' => ll_tools_dictionary_resolve_live_base_url('https://example.com/sozluk/'),
            'search' => 'a',
            'search_scopes' => $search_scopes,
            'letter' => '',
            'pos_slug' => '',
            'source_ids' => [],
            'dialect' => '',
            'preferred_languages' => ll_tools_dictionary_shortcode_resolve_display_languages($search_scopes, 0, ''),
            'title_language' => ll_tools_dictionary_get_effective_title_language_code(0),
            'browse_letter_schema' => 8,
            'has_active_query' => true,
            'query_limits' => [
                'result_depth_limit' => ll_tools_dictionary_anonymous_live_search_result_depth_cap(),
                'candidate_scan_limit' => ll_tools_dictionary_anonymous_live_search_candidate_scan_cap(),
            ],
        ];

        $this->assertIsArray(ll_tools_dictionary_ajax_cache_get('live_search', array_merge($base_cache_args, [
            'page' => 3,
        ])));
        $this->assertNull(ll_tools_dictionary_ajax_cache_get('live_search', array_merge($base_cache_args, [
            'page' => 999,
        ])));
    }

    public function test_dictionary_live_search_caps_anonymous_candidate_scan_depth(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        foreach (['Cap Alpha', 'Cap Beta', 'Cap Gamma'] as $title) {
            $result = ll_tools_dictionary_upsert_entry_from_rows([
                [
                    'entry' => $title,
                    'definition' => strtolower($title),
                    'entry_type' => 'noun',
                    'entry_lang' => 'Zazaki',
                    'def_lang' => 'English',
                ],
            ], [
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ]);
            $this->assertIsArray($result);
        }
        ll_tools_bump_dictionary_browser_cache_version();

        wp_set_current_user(0);
        $depth_cap_filter = static function (): int {
            return 2;
        };
        $candidate_cap_filter = static function (): int {
            return 2;
        };
        add_filter('ll_tools_dictionary_anonymous_live_search_result_depth_cap', $depth_cap_filter);
        add_filter('ll_tools_dictionary_anonymous_live_search_candidate_scan_cap', $candidate_cap_filter);

        $_POST = [
            'action' => 'll_tools_dictionary_live_search',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'll_dictionary_q' => 'cap',
            'll_dictionary_page' => '999',
            'per_page' => '5',
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_live_search();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
            remove_filter('ll_tools_dictionary_anonymous_live_search_result_depth_cap', $depth_cap_filter);
            remove_filter('ll_tools_dictionary_anonymous_live_search_candidate_scan_cap', $candidate_cap_filter);
        }

        $this->assertTrue((bool) ($response['success'] ?? false));
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $html = (string) ($data['html'] ?? '');

        $this->assertTrue((bool) ($data['is_limited'] ?? false));
        $this->assertStringNotContainsString('Showing 1-2 of 2', $html);
        $this->assertStringContainsString('Results may be incomplete.', $html);
        $this->assertStringContainsString('Cap Alpha', $html);
        $this->assertStringContainsString('Cap Beta', $html);
        $this->assertStringNotContainsString('Cap Gamma', $html);

        $this->assertSame(2, ll_tools_dictionary_clamp_page_to_result_depth(999, 2, 3));
        $args = [
            'search' => 'cap',
            'per_page' => 2,
            'page' => 999,
            'candidate_scan_limit' => 5,
            'result_depth_limit' => 3,
        ];
        $last = ll_tools_dictionary_query_entries($args);
        $this->assertSame(2, $last['page']);
        $this->assertSame(2, $last['total_pages']);
        $this->assertCount(1, $last['items']);
        $this->assertFalse(ll_tools_dictionary_browse_results_limited($last));

        $args['result_depth_limit'] = 2;
        $restricted = ll_tools_dictionary_query_entries($args);
        $this->assertSame(1, $restricted['total_pages']);
        $this->assertCount(2, $restricted['items']);
        $this->assertTrue(ll_tools_dictionary_browse_results_limited($restricted));

        add_filter('ll_tools_dictionary_anonymous_live_search_candidate_scan_cap', $candidate_cap_filter);
        $_GET = ['ll_dictionary_letter' => 'C'];
        $GLOBALS['ll_tools_dictionary_static_cache_request'] = ['active' => true, 'args' => $_GET, 'publishable' => true];
        try {
            $letterHtml = do_shortcode('[ll_dictionary]');
            $this->assertStringContainsString('Results may be incomplete.', $letterHtml);
            $this->assertFalse($GLOBALS['ll_tools_dictionary_static_cache_request']['publishable']);
        } finally {
            unset($GLOBALS['ll_tools_dictionary_static_cache_request']);
            $_GET = [];
            remove_filter('ll_tools_dictionary_anonymous_live_search_candidate_scan_cap', $candidate_cap_filter);
        }
    }

    public function test_dictionary_limited_empty_slice_does_not_claim_there_are_no_matches(): void
    {
        $html = ll_tools_dictionary_render_browse_results(
            ['items' => [], 'total' => 0, 'candidate_scan_limited' => true],
            home_url('/'), '', [], 'C', 'noun'
        );
        $this->assertStringContainsString('Results may be incomplete.', $html);
        $this->assertStringNotContainsString('No entries', $html);
    }

    public function test_dictionary_ajax_rejects_private_wordset_scope_for_logged_out_users(): void
    {
        $wordset = wp_insert_term('Private Dictionary Ajax ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);

        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');

        wp_set_current_user(0);

        $_POST = [
            'action' => 'll_tools_dictionary_live_search',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'wordset_id' => $wordset_id,
            'll_dictionary_q' => 'secret',
        ];
        $_REQUEST = $_POST;

        try {
            $live_search = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_live_search();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertFalse((bool) ($live_search['success'] ?? true));
        $this->assertStringContainsString('permission', (string) ($live_search['data']['message'] ?? ''));

        $_POST = [
            'action' => 'll_tools_dictionary_toolbar_bootstrap',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'wordset_id' => $wordset_id,
        ];
        $_REQUEST = $_POST;

        try {
            $toolbar = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_toolbar_bootstrap();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertFalse((bool) ($toolbar['success'] ?? true));
        $this->assertStringContainsString('permission', (string) ($toolbar['data']['message'] ?? ''));
    }

    public function test_dictionary_entry_detail_hides_pending_captions_in_page_and_ajax_cache(): void
    {
        $entry = $this->createDictionaryLanguageEntry('Linked audio', 'zza', 'zza');
        $set = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Hani']);
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Card']);
        wp_set_object_terms($word, [$set], 'wordset');
        update_post_meta($word, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, (string) $entry);
        foreach (['isolation', 'question', 'introduction'] as $type) {
            $term = term_exists($type, 'recording_type') ?: wp_insert_term($type, 'recording_type', ['slug' => $type]);
            $audio = self::factory()->post->create([
                'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word,
            ]);
            wp_set_post_terms($audio, [(int) $term['term_id']], 'recording_type');
            update_post_meta($audio, 'audio_file_path', 'https://example.org/' . $type . '.mp3');
            update_post_meta($audio, 'recording_text', 'caption-' . $type);
            update_post_meta($audio, 'recording_ipa', 'ipa-' . $type);
            $ids[$type] = $audio;
        }
        ll_tools_dictionary_refresh_entry_search_meta($entry);
        $detail = function () use ($entry): string {
            $old_post = $_POST;
            $old_request = $_REQUEST;
            $_REQUEST = $_POST = [
                'action' => 'll_tools_dictionary_entry_detail',
                'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
                'entry_id' => (string) $entry,
                'base_url' => 'https://example.org/sozluk/',
            ];
            try {
                $response = $this->run_json_endpoint('ll_tools_dictionary_handle_entry_detail');
                $this->assertTrue($response['success']);
                return $response['data']['html'];
            } finally {
                $_POST = $old_post;
                $_REQUEST = $old_request;
            }
        };
        wp_set_current_user(0);
        $this->assertStringContainsString('caption-question', $detail());
        $identity = ['wordset_id' => $set, 'type' => 'vocab_lesson'];
        $before = ll_tools_public_static_cache_generation($identity);
        $dictionary_before = ll_tools_dictionary_static_cache_generation();
        update_post_meta($ids['question'], 'll_auto_transcription_review_fields', ['recording_text' => true]);
        $this->assertNotSame($before, ll_tools_public_static_cache_generation($identity));
        $this->assertNotSame($dictionary_before, ll_tools_dictionary_static_cache_generation());
        $this->assertStringNotContainsString('caption-question', $detail());
        update_post_meta($ids['introduction'], 'll_auto_transcription_review_fields', 'recording_text,recording_ipa');
        update_post_meta($ids['introduction'], 'll_auto_transcription_review_note', 'Internal note');
        update_post_meta($ids['isolation'], 'll_auto_transcription_needs_review', '1');
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->assertStringContainsString('caption-introduction', $detail());
        foreach ([0, self::factory()->user->create(['role' => 'subscriber'])] as $user) {
            wp_set_current_user($user);
            // Dictionary grids without a fixed wordset may skip the IPA row.
            // Confirm the shared data itself drops only the flagged fields.
            $recordings = array_column(ll_tools_word_grid_collect_audio_files([$word], true)[$word], null, 'recording_type');
            $this->assertSame('ipa-question', $recordings['question']['recording_ipa']);
            $this->assertSame('', $recordings['introduction']['recording_ipa']);
            $this->assertSame('', $recordings['isolation']['recording_ipa']);
            $this->assertSame('', $recordings['question']['recording_text']);
            foreach ([ll_tools_dictionary_render_detail_view($entry, 'https://example.org/sozluk/'), $detail(), $detail()] as $html) {
                foreach (['caption-introduction', 'caption-question', 'ipa-introduction', 'ipa-isolation', 'Internal note', '--needs-review'] as $hidden) {
                    $this->assertStringNotContainsString($hidden, $html);
                }
                foreach (['question.mp3', 'introduction.mp3', 'caption-isolation', 'll-dictionary__word-sets'] as $visible) {
                    $this->assertStringContainsString($visible, $html);
                }
            }
        }
        wp_set_current_user(0);
        delete_post_meta($ids['question'], 'll_auto_transcription_review_fields');
        $this->assertStringContainsString('caption-question', $detail());
    }

    public function test_dictionary_entry_detail_ajax_returns_in_place_detail_payload(): void
    {
        wp_set_current_user(0);

        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Ajax Detail Pising',
            'post_content' => 'cat',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [
            [
                'definition' => 'cat',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
                'examples' => ['Pising kewt mal.'],
                'example_translations' => ['The cat entered the house.'],
            ],
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);

        $_POST = [
            'action' => 'll_tools_dictionary_entry_detail',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'entry_id' => (string) $entry_id,
            'll_dictionary_q' => 'pising',
            'll_dictionary_page' => '2',
        ];
        $_REQUEST = $_POST;

        try {
            $response = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_entry_detail();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue((bool) ($response['success'] ?? false));
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $html = (string) ($data['html'] ?? '');

        $this->assertStringContainsString('ll-dictionary__detail', $html);
        $this->assertStringContainsString('Back to dictionary', $html);
        $this->assertStringContainsString('Ajax Detail Pising', $html);
        $this->assertStringContainsString('Pising kewt mal.', $html);

        $detail_url = (string) ($data['url'] ?? '');
        $back_url = (string) ($data['back_url'] ?? '');
        $this->assertStringContainsString('ll_dictionary_entry=' . $entry_id, $detail_url);
        $this->assertStringNotContainsString('ll_dictionary_q=pising', $detail_url);
        $this->assertStringNotContainsString('ll_dictionary_page=2', $detail_url);
        $this->assertStringContainsString('ll_dictionary_q=pising', $back_url);
        $this->assertStringContainsString('ll_dictionary_page=2', $back_url);
        $this->assertStringNotContainsString('ll_dictionary_entry=', $back_url);
    }

    public function test_dictionary_entry_detail_source_fault_is_retryable_and_not_cached(): void
    {
        global $wpdb;

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);
        $entry_id = (int) self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Retryable Ajax Detail',
            'post_content' => 'retryable detail',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [[
            'definition' => 'retryable detail definition',
            'entry_type' => 'noun',
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        ll_tools_bump_dictionary_browser_cache_version();

        $_POST = [
            'action' => 'll_tools_dictionary_entry_detail',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'entry_id' => (string) $entry_id,
        ];
        $_REQUEST = $_POST;

        $fault_count = 0;
        $fail_linked_word_detail = static function (string $query) use ($wpdb, &$fault_count): string {
            if (
                $fault_count === 0
                && stripos($query, "{$wpdb->posts}.ID") !== false
                && stripos($query, "post_type = 'words'") !== false
                && stripos($query, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY) !== false
            ) {
                $fault_count++;
                return "SELECT ID FROM {$wpdb->prefix}missing_dictionary_detail_words";
            }
            return $query;
        };

        add_filter('query', $fail_linked_word_detail);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $failed = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_entry_detail();
            });
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_linked_word_detail);
        }

        $this->assertSame(1, $fault_count);
        $this->assertFalse((bool) ($failed['success'] ?? true));
        $this->assertSame('dictionary_source_incomplete', (string) ($failed['data']['code'] ?? ''));
        $this->assertTrue((bool) ($failed['data']['retryable'] ?? false));
        $this->assertSame(
            'Dictionary data is temporarily unavailable. Please try again in a moment.',
            (string) ($failed['data']['message'] ?? '')
        );

        try {
            $retried = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_entry_detail();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue((bool) ($retried['success'] ?? false));
        $retried_html = (string) ($retried['data']['html'] ?? '');
        $this->assertStringContainsString('Retryable Ajax Detail', $retried_html);
        $this->assertStringNotContainsString('temporarily unavailable', $retried_html);
    }

    public function test_dictionary_shortcode_requested_entry_source_fault_is_retryable(): void
    {
        global $wpdb;

        $entry_id = (int) self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Retryable Shortcode Entry',
            'post_content' => 'retryable shortcode detail',
        ]);
        clean_post_cache($entry_id);

        $original_get = $_GET;
        $_GET = ['ll_dictionary_entry' => (string) $entry_id];
        $fault_count = 0;
        $fail_entry_read = static function (string $query) use ($wpdb, $entry_id, &$fault_count): string {
            if (
                $fault_count === 0
                && stripos($query, "FROM {$wpdb->posts}") !== false
                && stripos($query, "ID = {$entry_id}") !== false
                && stripos($query, 'LIMIT 1') !== false
            ) {
                $fault_count++;
                return "SELECT * FROM {$wpdb->prefix}missing_dictionary_shortcode_entry";
            }
            return $query;
        };

        add_filter('query', $fail_entry_read);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $failed_html = do_shortcode('[ll_dictionary]');
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_entry_read);
        }

        $this->assertSame(1, $fault_count);
        $this->assertStringContainsString('temporarily unavailable', $failed_html);
        $this->assertStringNotContainsString('Retryable Shortcode Entry', $failed_html);

        clean_post_cache($entry_id);
        try {
            $retried_html = do_shortcode('[ll_dictionary]');
        } finally {
            $_GET = $original_get;
        }

        $this->assertStringContainsString('Retryable Shortcode Entry', $retried_html);
        $this->assertStringNotContainsString('temporarily unavailable', $retried_html);
    }

    public function test_dictionary_public_linked_word_helper_uses_bounded_published_query(): void
    {
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Bounded Linked Helper Entry',
            'post_content' => 'bounded helper',
        ]);

        $draft_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'draft',
            'post_title' => 'Bounded Linked 00 Draft',
        ]);
        update_post_meta($draft_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, (string) $entry_id);

        $published_ids = [];
        for ($index = 1; $index <= 3; $index++) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => sprintf('Bounded Linked %02d', $index),
            ]);
            update_post_meta($word_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, (string) $entry_id);
            $published_ids[] = (int) $word_id;
        }

        $this->assertSame(
            array_slice($published_ids, 0, 2),
            ll_tools_dictionary_get_public_word_ids_for_entry((int) $entry_id, 2)
        );
    }

    public function test_child_result_cards_and_detail_previews_only_count_and_show_visible_linked_words(): void
    {
        $parent = self::factory()->user->create(['role' => 'administrator']);
        ll_tools_register_or_refresh_learner_role();
        $child = self::factory()->user->create(['role' => 'll_tools_learner']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry', 'post_status' => 'publish', 'post_title' => 'Independent headword',
        ]);
        $words = [];
        foreach (['A curated word', 'B hidden category', 'C draft', 'D visible word'] as $index => $title) {
            $words[] = $id = self::factory()->post->create([
                'post_type' => 'words', 'post_status' => $index === 2 ? 'draft' : 'publish', 'post_title' => $title,
            ]);
            update_post_meta($id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, (string) $entry_id);
        }
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        wp_set_object_terms($words[1], [$category], 'word-category');
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$words[0]], 'categories' => [$category]]);

        wp_set_current_user(0);
        $guest = ll_tools_dictionary_get_entry_data($entry_id, 3, 1);
        $this->assertStringContainsString('A curated word', ll_tools_dictionary_render_result_card($guest));
        wp_set_current_user($child);
        $child_entry = ll_tools_dictionary_get_entry_data($entry_id, 3, 1);
        $this->assertSame(1, $child_entry['linked_word_count']);
        $html = ll_tools_dictionary_render_result_card($child_entry);
        $this->assertStringContainsString('Independent headword', $html);
        $this->assertStringContainsString('D visible word', $html);
        $this->assertStringNotContainsString('A curated word', $html);
        $this->assertSame([$words[3]], ll_tools_dictionary_get_public_word_ids_for_entry($entry_id, 1));

        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$words[3]], 'categories' => [$category]]);
        $this->assertStringContainsString('A curated word', ll_tools_dictionary_render_result_card(
            ll_tools_dictionary_get_entry_data($entry_id, 3, 1)
        ));
        wp_set_current_user(0);
        $this->assertSame($guest, ll_tools_dictionary_get_entry_data($entry_id, 3, 1));
    }

    public function test_dictionary_entry_detail_caps_linked_words_before_rendering_word_grid(): void
    {
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Bounded Linked Detail Entry',
            'post_content' => 'bounded detail',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [
            [
                'definition' => 'bounded detail',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);

        $published_ids = [];
        for ($index = 1; $index <= 4; $index++) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => sprintf('Bounded Detail Linked %02d', $index),
            ]);
            update_post_meta($word_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, (string) $entry_id);
            $published_ids[] = (int) $word_id;
        }

        $captured_word_ids = [];
        $preview_limit = static function (): int {
            return 2;
        };
        $shortcode_capture = static function ($return, $tag, $attr = []) use (&$captured_word_ids) {
            if ($tag !== 'word_grid') {
                return $return;
            }

            $attr = is_array($attr) ? $attr : [];
            $captured_word_ids = array_values(array_filter(array_map('intval', preg_split('/[\s,|]+/', (string) ($attr['word_ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [])));
            return '<div class="captured-word-grid"></div>';
        };

        add_filter('ll_tools_dictionary_detail_linked_words_preview_limit', $preview_limit);
        add_filter('pre_do_shortcode_tag', $shortcode_capture, 10, 3);
        try {
            $html = ll_tools_dictionary_render_detail_view((int) $entry_id, 'https://example.test/sozluk/', ['en']);
        } finally {
            remove_filter('pre_do_shortcode_tag', $shortcode_capture, 10);
            remove_filter('ll_tools_dictionary_detail_linked_words_preview_limit', $preview_limit);
        }

        $this->assertSame(array_slice($published_ids, 0, 2), $captured_word_ids);
        $this->assertStringContainsString('Linked Words', $html);
        $this->assertStringContainsString('data-ll-linked-words-truncated="1"', $html);
        $this->assertStringContainsString('data-ll-linked-words-limit="2"', $html);
    }

    public function test_unscoped_dictionary_hides_entries_explicitly_assigned_to_private_wordsets(): void
    {
        $wordset = wp_insert_term('Private Dictionary Entry Scope ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);

        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');

        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Private Dictionary Secret ' . wp_generate_password(4, false),
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY, $wordset_id);
        ll_tools_refresh_dictionary_entry_wordset_scope_meta($entry_id);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);

        wp_set_current_user(0);

        $this->assertNotContains($entry_id, ll_tools_dictionary_get_published_entry_ids_for_scope(0));

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
        ];
        try {
            $this->assertSame(0, ll_tools_dictionary_shortcode_resolve_requested_entry_id(0));
        } finally {
            $_GET = [];
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->assertContains($entry_id, ll_tools_dictionary_get_published_entry_ids_for_scope(0));

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
        ];
        try {
            $this->assertSame($entry_id, ll_tools_dictionary_shortcode_resolve_requested_entry_id(0));
        } finally {
            $_GET = [];
        }
    }

    public function test_password_protected_dictionary_entry_is_excluded_from_shared_output_but_staff_can_edit(): void
    {
        $password = 'dictionary-shared-cache-secret';
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Protected Dictionary Headword',
            'post_content' => 'Protected dictionary definition',
            'post_password' => $password,
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [[
            'definition' => 'Protected dictionary definition',
            'entry_type' => 'noun',
        ]]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        ll_tools_bump_dictionary_browser_cache_version();

        $cookie_name = 'wp-postpass_' . COOKIEHASH;
        $original_cookie = $_COOKIE[$cookie_name] ?? null;
        require_once ABSPATH . WPINC . '/class-phpass.php';
        $hasher = new PasswordHash(8, true);
        $_COOKIE[$cookie_name] = $hasher->HashPassword($password);
        wp_set_current_user(0);

        try {
            $this->assertFalse(post_password_required(get_post($entry_id)));
            $this->assertFalse(ll_tools_dictionary_current_user_can_view_entry($entry_id));
            $this->assertSame(0, ll_tools_dictionary_resolve_entry_id((string) $entry_id));
            $this->assertSame([], ll_tools_dictionary_get_entry_data($entry_id));
            $this->assertNotContains($entry_id, ll_tools_dictionary_get_published_entry_ids_for_scope(0));

            $query = ll_tools_dictionary_query_entries([
                'search' => 'Protected Dictionary Headword',
                'per_page' => 20,
            ]);
            $this->assertNotContains($entry_id, array_column((array) ($query['items'] ?? []), 'id'));

            $admin_id = self::factory()->user->create(['role' => 'administrator']);
            wp_set_current_user($admin_id);

            $this->assertTrue(ll_tools_dictionary_current_user_can_view_entry($entry_id));
            $this->assertTrue(ll_tools_dictionary_user_can_inline_edit_entry($entry_id));
            $this->assertSame($entry_id, ll_tools_dictionary_resolve_entry_id((string) $entry_id));
            $this->assertSame($entry_id, (int) (ll_tools_dictionary_get_entry_data($entry_id)['id'] ?? 0));
        } finally {
            if ($original_cookie === null) {
                unset($_COOKIE[$cookie_name]);
            } else {
                $_COOKIE[$cookie_name] = $original_cookie;
            }
        }
    }

    public function test_anonymous_dictionary_indexes_exclude_password_protected_entries_before_limits(): void
    {
        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        $this->ensurePartOfSpeechTerm('secret-pos', 'Secret protected type');

        $public_id = $this->createDictionaryLanguageEntry('Azz Public Entry', 'English');
        update_post_meta($public_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, 'noun');
        ll_tools_dictionary_refresh_entry_search_meta($public_id);

        $protected_ids = [
            $this->createDictionaryLanguageEntry('Aaa Protected Entry', 'Turkish'),
            $this->createDictionaryLanguageEntry('Qqq Protected Entry', 'Turkish'),
        ];
        wp_update_post([
            'ID' => $protected_ids[0],
            'post_password' => 'dictionary-index-secret',
        ]);
        wp_update_post([
            'ID' => $protected_ids[1],
            'post_password' => '   ',
        ]);
        foreach ($protected_ids as $protected_id) {
            update_post_meta($protected_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, 'secret-pos');
            ll_tools_dictionary_refresh_entry_search_meta($protected_id);
        }

        wp_set_current_user(0);
        ll_tools_bump_dictionary_browser_cache_version();

        $this->assertSame('en', ll_tools_dictionary_infer_title_language_code_from_entries(0));
        $this->assertContains('A', ll_tools_dictionary_get_available_letters(0));
        $this->assertNotContains('Q', ll_tools_dictionary_get_available_letters(0));
        $this->assertNotContains(
            'secret-pos',
            array_column(ll_tools_dictionary_get_pos_filter_options(0), 'slug')
        );
        $this->assertSame(
            [$public_id],
            ll_tools_dictionary_query_entry_ids_by_browse_constraints(
                ['publish'],
                0,
                'A',
                '',
                '',
                '',
                1,
                'en'
            )
        );
        $this->assertSame([], ll_tools_dictionary_get_entry_data($protected_ids[1]));
        $this->assertFalse(ll_tools_dictionary_static_cache_entry_is_public($protected_ids[1]));
    }

    public function test_anonymous_scoped_dictionary_excludes_protected_entries_without_post_hydration(): void
    {
        global $wpdb;

        $wordset = wp_insert_term('Protected scoped index ' . wp_generate_password(6, false), 'wordset');
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        $public_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Scoped public entry',
        ]);
        $protected_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Scoped protected entry',
            'post_password' => 'scoped-dictionary-secret',
        ]);
        foreach ([$public_id, $protected_id] as $entry_id) {
            update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY, $wordset_id);
            ll_tools_refresh_dictionary_entry_wordset_scope_meta($entry_id);
            clean_post_cache($entry_id);
        }

        wp_set_current_user(0);
        ll_tools_bump_dictionary_browser_cache_version();
        $post_hydration_queries = [];
        $published_query = '';
        $observe_queries = static function (string $query) use (
            $wpdb,
            $public_id,
            $protected_id,
            &$post_hydration_queries,
            &$published_query
        ): string {
            if (
                stripos($query, "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'll_dictionary_entry'") !== false
            ) {
                $published_query = $query;
            }
            if (
                stripos($query, "FROM {$wpdb->posts}") !== false
                && preg_match('/\\bID\\s*=\\s*(' . $public_id . '|' . $protected_id . ')\\b/i', $query) === 1
            ) {
                $post_hydration_queries[] = $query;
            }

            return $query;
        };

        add_filter('query', $observe_queries);
        try {
            $ids = ll_tools_dictionary_get_published_entry_ids_for_scope($wordset_id);
        } finally {
            remove_filter('query', $observe_queries);
        }

        $this->assertContains($public_id, $ids);
        $this->assertNotContains($protected_id, $ids);
        $this->assertStringContainsString('OCTET_LENGTH(post_password) = 0', $published_query);
        $this->assertSame([], $post_hydration_queries);
    }

    public function test_import_groups_duplicate_headwords_and_shortcode_paginates_results(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        $this->ensurePartOfSpeechTerm('verb', 'Verb');

        $suffix = wp_generate_password(6, false, false);
        $wordset = wp_insert_term(
            'Dictionary Test Wordset ' . $suffix,
            'wordset',
            ['slug' => 'dictionary-test-wordset-' . $suffix]
        );
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Roce',
                'definition' => 'day',
                'entry_type' => 'noun',
                'page_number' => '12',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'Turkish',
            ],
            [
                'entry' => 'Roce',
                'definition' => 'sun',
                'entry_type' => 'noun',
                'page_number' => '12',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'Turkish',
            ],
            [
                'entry' => 'Bari',
                'definition' => 'shore',
                'entry_type' => 'noun',
                'page_number' => '17',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'Turkish',
            ],
            [
                'entry' => 'Biya',
                'definition' => 'come',
                'entry_type' => 'verb',
                'page_number' => '18',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'Turkish',
            ],
            [
                'entry' => 'Ava',
                'definition' => 'water',
                'entry_type' => 'noun',
                'page_number' => '6',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'Turkish',
            ],
        ], [
            'wordset_id' => $wordset_id,
            'entry_lang' => 'Zazaki',
            'def_lang' => 'Turkish',
        ]);

        $this->assertSame(4, (int) ($summary['rows_grouped'] ?? 0));
        $this->assertSame(4, (int) ($summary['entries_created'] ?? 0));

        $roce_entry_id = ll_tools_dictionary_find_entry_by_title('Roce', $wordset_id);
        $this->assertGreaterThan(0, $roce_entry_id);
        $this->assertSame(2, count(ll_tools_get_dictionary_entry_senses($roce_entry_id)));
        $this->assertSame('noun', ll_tools_get_dictionary_entry_primary_pos_slug($roce_entry_id));
        $this->assertSame('day; sun', ll_tools_get_dictionary_entry_translation($roce_entry_id));

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Roce',
        ]);
        update_post_meta($word_id, 'word_translation', 'day');
        update_post_meta($word_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, $roce_entry_id);
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);

        $_GET = [
            'll_dictionary_q' => 'Ro',
            'll_dictionary_page' => '1',
        ];

        $search_html = do_shortcode(sprintf('[ll_dictionary wordset="%d" per_page="2" linked_word_limit="2"]', $wordset_id));
        $this->assertStringContainsString('Roce', $search_html);
        $this->assertStringContainsString('day; sun', $search_html);
        $this->assertStringContainsString('Showing 1-1 of 1', $search_html);
        $this->assertStringContainsString('linked word', strtolower($search_html));

        $_GET = [
            'll_dictionary_letter' => 'B',
            'll_dictionary_page' => '2',
        ];

        $paged_html = do_shortcode(sprintf('[ll_dictionary wordset="%d" per_page="1"]', $wordset_id));
        $this->assertStringContainsString('Showing 2-2 of 2', $paged_html);
        $this->assertStringContainsString('Biya', $paged_html);
    }

    public function test_import_keeps_review_flagged_rows_after_skip_option_removal(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Rae',
                'definition' => 'sun',
                'entry_type' => 'noun',
                'needs_review' => 'manual-check',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertSame(1, (int) ($summary['rows_grouped'] ?? 0));
        $this->assertSame(1, (int) ($summary['entries_created'] ?? 0));

        $entry_id = ll_tools_dictionary_find_entry_by_title('Rae', 0);
        $this->assertGreaterThan(0, $entry_id);

        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        $this->assertCount(1, $senses);
        $this->assertSame('manual-check', (string) ($senses[0]['needs_review'] ?? ''));
    }

    public function test_bulk_translation_lookup_prefers_imported_dictionary_entries(): void
    {
        $entry_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Mij',
                'definition' => 'moon',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertIsArray($entry_result);
        $this->assertSame('moon', ll_tools_dictionary_lookup_best('Mij', 'Zazaki', 'English', false));
        $this->assertSame('Mij', ll_tools_dictionary_lookup_best('moon', 'English', 'Zazaki', true));
        $this->assertSame('moon', ll_dictionary_lookup_best('Mij', 'Zazaki', 'English', false));
    }

    public function test_dictionary_lookup_rebuild_populates_index_rows_for_existing_entries(): void
    {
        global $wpdb;

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        ll_tools_install_dictionary_lookup_schema();

        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Roj, Ruec',
            'post_content' => 'sun',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [
            [
                'definition' => 'sun',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
                'raw_headword' => 'ruec',
                'title_keys' => 'ruec|roj',
                'translations' => [
                    'en' => 'sun',
                    'tr' => 'gunes',
                ],
            ],
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);

        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();

        $table = ll_tools_dictionary_lookup_table_name();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT lookup_kind, lookup_value
             FROM {$table}
             WHERE entry_id = %d
             ORDER BY lookup_kind ASC, lookup_value ASC",
            $entry_id
        ), ARRAY_A);

        $this->assertNotEmpty($rows);
        $pairs = array_map(static function (array $row): string {
            return (string) ($row['lookup_kind'] ?? '') . ':' . (string) ($row['lookup_value'] ?? '');
        }, $rows);

        $this->assertContains('headword:roj, ruec', $pairs);
        $this->assertContains('headword:roj', $pairs);
        $this->assertContains('headword:ruec', $pairs);
        $this->assertContains('translation:sun', $pairs);
        $this->assertContains('translation:gunes', $pairs);
        $this->assertTrue(ll_tools_dictionary_lookup_is_ready());
    }

    public function test_additive_dictionary_browse_backfill_preserves_cache_through_progress_failure_and_completion(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_ids = [];
        for ($index = 1; $index <= 30; $index++) {
            $entry_ids[] = $this->createDictionaryLanguageEntry('Additive Browse ' . $index, 'Zazaki');
        }
        wp_set_current_user(0);
        ll_tools_update_dictionary_lookup_rebuild_state([
            'status' => 'completed', 'last_id' => max($entry_ids), 'processed' => 30,
            'started_at' => gmdate('c'), 'completed_at' => gmdate('c'),
            'truncate_pending' => 0, 'browse_version' => '', 'browse_only' => 0,
        ]);
        $batch_size = static fn(): int => 25;
        add_filter('ll_tools_dictionary_lookup_rebuild_batch_size', $batch_size);
        try {
            $cache_args = ['search' => 'additive cache lifecycle'];
            $payload = ['html' => '<p>Existing complete search</p>'];
            ll_tools_dictionary_ajax_cache_set('live_search', $cache_args, $payload);
            $version = ll_tools_get_dictionary_browser_cache_version();

            ll_tools_dictionary_lookup_process_rebuild_batch();
            $partial = ll_tools_get_dictionary_lookup_rebuild_state();
            $this->assertSame('running', $partial['status']);
            $this->assertSame(25, $partial['processed']);
            $this->assertSame(1, $partial['browse_only']);
            $this->assertTrue(ll_tools_dictionary_lookup_is_ready());
            $this->assertFalse(ll_tools_dictionary_browse_lookup_is_ready());
            $this->assertSame($version, ll_tools_get_dictionary_browser_cache_version());
            $this->assertSame($payload, ll_tools_dictionary_ajax_cache_get('live_search', $cache_args));

            // A real source edit still invalidates immediately during backfill.
            wp_update_post(['ID' => $entry_ids[0], 'post_title' => 'Changed During Additive Backfill']);
            $this->assertGreaterThan($version, ll_tools_get_dictionary_browser_cache_version());
            $this->assertNull(ll_tools_dictionary_ajax_cache_get('live_search', $cache_args));
            ll_tools_dictionary_ajax_cache_set('live_search', $cache_args, $payload);
            $version = ll_tools_get_dictionary_browser_cache_version();

            $fail_insert = static function (string $query) use ($wpdb): string {
                return strpos($query, 'll_tools_dictionary_lookup_sync') !== false
                    ? "INSERT INTO {$wpdb->prefix}missing_dictionary_additive_lookup (entry_id) VALUES (1)"
                    : $query;
            };
            add_filter('query', $fail_insert);
            $previous_suppress_errors = $wpdb->suppress_errors(true);
            try {
                ll_tools_dictionary_lookup_process_rebuild_batch();
            } finally {
                remove_filter('query', $fail_insert);
                $wpdb->suppress_errors($previous_suppress_errors);
            }
            $failed = ll_tools_get_dictionary_lookup_rebuild_state();
            $this->assertSame($partial['last_id'], $failed['last_id']);
            $this->assertSame(25, $failed['processed']);
            $this->assertSame('running', $failed['status']);
            $this->assertSame($version, ll_tools_get_dictionary_browser_cache_version());
            $this->assertSame($payload, ll_tools_dictionary_ajax_cache_get('live_search', $cache_args));
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK));

            ll_tools_dictionary_lookup_process_rebuild_batch();
            $completed = ll_tools_get_dictionary_lookup_rebuild_state();
            $this->assertSame('completed', $completed['status']);
            $this->assertSame(30, $completed['processed']);
            $this->assertSame(0, $completed['browse_only']);
            $this->assertTrue(ll_tools_dictionary_browse_lookup_is_ready());
            $this->assertGreaterThan($version, ll_tools_get_dictionary_browser_cache_version());
            $this->assertNull(ll_tools_dictionary_ajax_cache_get('live_search', $cache_args));
        } finally {
            remove_filter('ll_tools_dictionary_lookup_rebuild_batch_size', $batch_size);
        }
    }

    public function test_full_dictionary_lookup_rebuild_still_invalidates_after_partial_batch(): void
    {
        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        for ($index = 1; $index <= 30; $index++) {
            $this->createDictionaryLanguageEntry('Full Lookup ' . $index, 'Zazaki');
        }
        $batch_size = static fn(): int => 25;
        add_filter('ll_tools_dictionary_lookup_rebuild_batch_size', $batch_size);
        try {
            ll_tools_schedule_dictionary_lookup_rebuild(true);
            $version = ll_tools_get_dictionary_browser_cache_version();
            ll_tools_dictionary_lookup_process_rebuild_batch();
            $state = ll_tools_get_dictionary_lookup_rebuild_state();
            $this->assertSame('running', $state['status']);
            $this->assertSame(25, $state['processed']);
            $this->assertSame(0, $state['browse_only']);
            $this->assertFalse(ll_tools_dictionary_lookup_is_ready());
            $this->assertGreaterThan($version, ll_tools_get_dictionary_browser_cache_version());
        } finally {
            remove_filter('ll_tools_dictionary_lookup_rebuild_batch_size', $batch_size);
        }
    }

    public function test_dictionary_lookup_sync_accepts_collation_equivalent_candidates(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Cafe, Café',
            'post_content' => 'coffee',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);

        $built_rows = ll_tools_dictionary_build_lookup_rows_for_entry($entry_id);
        $headword_values = array_values(array_map(
            static function (array $row): string {
                return (string) $row['lookup_value'];
            },
            array_filter($built_rows, static function (array $row): bool {
                return (string) $row['lookup_kind'] === 'headword';
            })
        ));
        $this->assertContains('cafe', $headword_values);
        $this->assertContains('café', $headword_values);

        // These are byte-distinct in PHP but equivalent under the normal
        // accent-insensitive WordPress table collation. The unique index may
        // keep either row; that must not fail or wedge the rebuild cursor.
        $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));
        $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));

        $stored_count = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . ll_tools_dictionary_lookup_table_name() . ' WHERE entry_id = %d',
            $entry_id
        ));
        $this->assertGreaterThan(0, $stored_count);
        $this->assertLessThanOrEqual(count($built_rows), $stored_count);
    }

    public function test_dictionary_lookup_save_failure_marks_index_unavailable_and_queues_rebuild(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = (int) self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Save Hook Retry Entry',
            'post_content' => 'save hook retry',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));
        ll_tools_update_dictionary_lookup_rebuild_state([
            'status' => 'completed',
            'last_id' => $entry_id,
            'processed' => 1,
            'started_at' => gmdate('c'),
            'completed_at' => gmdate('c'),
            'truncate_pending' => 0,
        ]);
        update_option(
            LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION,
            LL_TOOLS_DICTIONARY_LOOKUP_TABLE_VERSION,
            false
        );
        wp_clear_scheduled_hook(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK);

        $failed_writes = 0;
        $fail_lookup_insert = static function (string $query) use ($wpdb, &$failed_writes): string {
            if ($failed_writes === 0 && strpos($query, 'll_tools_dictionary_lookup_sync') !== false) {
                $failed_writes++;
                return "INSERT INTO {$wpdb->prefix}missing_dictionary_save_lookup (entry_id) VALUES (1)";
            }
            return $query;
        };

        $post = get_post($entry_id);
        $this->assertInstanceOf(WP_Post::class, $post);
        add_filter('query', $fail_lookup_insert);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            ll_tools_dictionary_sync_lookup_rows_on_save($entry_id, $post, true);
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_lookup_insert);
        }

        $this->assertSame(1, $failed_writes);
        $this->assertSame('', (string) get_option(LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION, ''));
        $state = ll_tools_get_dictionary_lookup_rebuild_state();
        $this->assertSame('pending', $state['status']);
        $this->assertSame(0, (int) $state['last_id']);
        $this->assertSame(0, (int) $state['processed']);
        $this->assertSame(1, (int) $state['truncate_pending']);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK));
    }

    public function test_dictionary_lookup_schema_version_is_not_published_when_verification_fails(): void
    {
        $force_missing = static function (): bool {
            return false;
        };

        delete_option(LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION);
        delete_option(LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION);
        delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);
        add_filter('ll_tools_dictionary_lookup_schema_exists_after_install', $force_missing);
        try {
            $this->assertFalse(ll_tools_install_dictionary_lookup_schema());
            $this->assertSame('', (string) get_option(LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION, ''));
            $this->assertSame('', (string) get_option(LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION, ''));
            $this->assertSame('0', (string) get_option(LL_TOOLS_DICTIONARY_LOOKUP_EXISTS_OPTION, ''));
            $this->assertNotFalse(get_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT));
        } finally {
            remove_filter('ll_tools_dictionary_lookup_schema_exists_after_install', $force_missing);
            delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);
            $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        }
    }

    public function test_dictionary_lookup_upgrade_fast_path_skips_schema_queries_for_verified_version(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $fail_schema_probe = static function (string $query): string {
            if (stripos($query, 'SHOW TABLES LIKE') !== false) {
                return "SHOW TABLES LIKE 'll_tools_missing_dictionary_lookup'";
            }
            return $query;
        };
        add_filter('query', $fail_schema_probe);
        try {
            // Prime the in-request schema cache with a false value. The old
            // init path then fell through to dbDelta despite both durable
            // version markers being current.
            $this->assertFalse(ll_tools_dictionary_lookup_schema_is_ready(true));
        } finally {
            remove_filter('query', $fail_schema_probe);
        }

        update_option(
            LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION,
            LL_TOOLS_DICTIONARY_LOOKUP_TABLE_VERSION,
            false
        );
        update_option(
            LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION,
            LL_TOOLS_DICTIONARY_LOOKUP_TABLE_VERSION,
            false
        );
        update_option(LL_TOOLS_DICTIONARY_LOOKUP_EXISTS_OPTION, '1', false);
        delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);

        $schema_queries = [];
        $observe_schema_queries = static function (string $query) use (&$schema_queries): string {
            if (preg_match(
                '/\b(?:SHOW\s+(?:TABLES|TABLE\s+STATUS|COLUMNS|INDEX)|CREATE\s+TABLE|ALTER\s+TABLE)\b/i',
                $query
            ) === 1) {
                $schema_queries[] = $query;
            }
            return $query;
        };
        add_filter('query', $observe_schema_queries);
        try {
            ll_tools_maybe_upgrade_dictionary_lookup_schema();
        } finally {
            remove_filter('query', $observe_schema_queries);
        }

        $this->assertSame([], $schema_queries);
        $this->assertTrue(ll_tools_dictionary_lookup_schema_is_ready(true));
    }

    public function test_dictionary_lookup_v3_upgrade_queues_bounded_rebuild_without_insert_select(): void
    {
        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        update_option(LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION, '3', false);
        delete_option(LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION);
        ll_tools_update_dictionary_lookup_rebuild_state([
            'status' => 'completed',
            'last_id' => 999,
            'processed' => 999,
            'started_at' => gmdate('c'),
            'completed_at' => gmdate('c'),
            'truncate_pending' => 0,
        ]);
        delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);
        wp_clear_scheduled_hook(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK);

        $unbounded_backfills = [];
        $observe_queries = static function (string $query) use (&$unbounded_backfills): string {
            if (
                stripos($query, 'INSERT IGNORE INTO') !== false
                && stripos($query, 'SELECT src.entry_id') !== false
            ) {
                $unbounded_backfills[] = $query;
            }
            return $query;
        };
        add_filter('query', $observe_queries);
        try {
            ll_tools_maybe_upgrade_dictionary_lookup_schema();
        } finally {
            remove_filter('query', $observe_queries);
        }

        $this->assertSame([], $unbounded_backfills);
        $this->assertSame(
            LL_TOOLS_DICTIONARY_LOOKUP_TABLE_VERSION,
            (string) get_option(LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION, '')
        );
        $state = ll_tools_get_dictionary_lookup_rebuild_state();
        $this->assertSame('pending', $state['status']);
        $this->assertSame(0, (int) $state['last_id']);
        $this->assertSame(0, (int) $state['processed']);
        $this->assertSame(1, (int) $state['truncate_pending']);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK));
    }

    public function test_dictionary_lookup_schema_requires_and_repairs_expected_contract(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $table = ll_tools_dictionary_lookup_table_name();
        $wpdb->query("ALTER TABLE {$table} DROP INDEX idx_value_kind");
        $wpdb->query("ALTER TABLE {$table} MODIFY lookup_value varchar(32) NOT NULL");

        try {
            $this->assertFalse(ll_tools_dictionary_lookup_schema_is_ready(true));
            delete_option(LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION);
            delete_option(LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION);
            delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);

            $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
            $this->assertTrue(ll_tools_dictionary_lookup_schema_is_ready(true));
        } finally {
            if (!ll_tools_dictionary_lookup_schema_is_ready(true)) {
                delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);
                ll_tools_install_dictionary_lookup_schema();
            }
        }
    }

    public function test_dictionary_lookup_schema_rejects_and_repairs_prefix_indexes(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $table = ll_tools_dictionary_lookup_table_name();
        $altered = $wpdb->query(
            "ALTER TABLE {$table}
             DROP INDEX uniq_entry_lookup,
             DROP INDEX idx_kind_value,
             ADD UNIQUE KEY uniq_entry_lookup (entry_id, lookup_kind, lookup_value(24)),
             ADD KEY idx_kind_value (lookup_kind, lookup_value(24))"
        );
        $this->assertNotFalse($altered);

        try {
            $prefixed_rows = array_values(array_filter(
                (array) $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A),
                static function (array $row): bool {
                    return in_array(
                        (string) ($row['Key_name'] ?? ''),
                        ['uniq_entry_lookup', 'idx_kind_value'],
                        true
                    ) && isset($row['Sub_part']) && (int) $row['Sub_part'] > 0;
                }
            ));
            $this->assertNotEmpty($prefixed_rows);
            $this->assertFalse(ll_tools_dictionary_lookup_schema_is_ready(true));

            delete_option(LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION);
            delete_option(LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION);
            delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);
            $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
            $this->assertTrue(ll_tools_dictionary_lookup_schema_is_ready(true));

            $remaining_prefixes = array_values(array_filter(
                (array) $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A),
                static function (array $row): bool {
                    return in_array(
                        (string) ($row['Key_name'] ?? ''),
                        ['uniq_entry_lookup', 'idx_kind_value'],
                        true
                    ) && isset($row['Sub_part']) && (int) $row['Sub_part'] > 0;
                }
            ));
            $this->assertSame([], $remaining_prefixes);
        } finally {
            if (!ll_tools_dictionary_lookup_schema_is_ready(true)) {
                if (ll_tools_dictionary_lookup_table_exists(true)) {
                    $previous_suppress_errors = $wpdb->suppress_errors(true);
                    $wpdb->query("ALTER TABLE {$table} DROP INDEX uniq_entry_lookup");
                    $wpdb->query("ALTER TABLE {$table} DROP INDEX idx_kind_value");
                    $wpdb->suppress_errors($previous_suppress_errors);
                    $wpdb->query(
                        "ALTER TABLE {$table}
                         ADD UNIQUE KEY uniq_entry_lookup (entry_id, lookup_kind, lookup_value),
                         ADD KEY idx_kind_value (lookup_kind, lookup_value)"
                    );
                }
                delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);
                ll_tools_install_dictionary_lookup_schema();
            }
        }
    }

    public function test_dictionary_lookup_missing_table_read_queues_lightweight_bounded_repair(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        ll_tools_dictionary_lookup_reset_request_schema_cache();
        ll_tools_update_dictionary_lookup_rebuild_state([
            'status' => 'completed',
            'last_id' => 123,
            'processed' => 123,
            'started_at' => gmdate('c'),
            'completed_at' => gmdate('c'),
            'truncate_pending' => 0,
        ]);
        update_option(
            LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION,
            LL_TOOLS_DICTIONARY_LOOKUP_TABLE_VERSION,
            false
        );
        update_option(
            LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION,
            LL_TOOLS_DICTIONARY_LOOKUP_TABLE_VERSION,
            false
        );
        update_option(LL_TOOLS_DICTIONARY_LOOKUP_EXISTS_OPTION, '1', false);
        wp_clear_scheduled_hook(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK);

        ll_tools_dictionary_lookup_reset_request_schema_cache();

        $schema_queries = [];
        $observe_schema_queries = static function (string $query) use ($wpdb, &$schema_queries): string {
            if (preg_match(
                '/\b(?:SHOW\s+(?:TABLES|TABLE\s+STATUS|COLUMNS|INDEX)|CREATE\s+TABLE|ALTER\s+TABLE)\b/i',
                $query
            ) === 1) {
                $schema_queries[] = $query;
            }
            if (stripos($query, 'SHOW TABLES LIKE') !== false) {
                return "SHOW TABLES LIKE '" . $wpdb->prefix . "missing_dictionary_lookup'";
            }
            return $query;
        };

        try {
            add_filter('query', $observe_schema_queries);
            try {
                $ids = ll_tools_dictionary_query_entry_ids_from_lookup_table(
                    'missing-table-probe',
                    ['publish'],
                    'all',
                    10
                );
            } finally {
                remove_filter('query', $observe_schema_queries);
            }

            $this->assertSame([], $ids);
            $this->assertCount(1, $schema_queries);
            $this->assertStringContainsString('SHOW TABLES LIKE', $schema_queries[0]);
            $this->assertSame(
                LL_TOOLS_DICTIONARY_LOOKUP_TABLE_VERSION,
                (string) get_option(LL_TOOLS_DICTIONARY_LOOKUP_VERSION_OPTION, '')
            );
            $this->assertSame(
                '',
                (string) get_option(LL_TOOLS_DICTIONARY_LOOKUP_VERIFIED_VERSION_OPTION, '')
            );
            $this->assertSame('0', (string) get_option(LL_TOOLS_DICTIONARY_LOOKUP_EXISTS_OPTION, ''));
            $state = ll_tools_get_dictionary_lookup_rebuild_state();
            $this->assertSame('pending', $state['status']);
            $this->assertSame(0, (int) $state['last_id']);
            $this->assertSame(0, (int) $state['processed']);
            $this->assertSame(1, (int) $state['truncate_pending']);
            $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK));

            ll_tools_maybe_upgrade_dictionary_lookup_schema();
            ll_tools_dictionary_lookup_process_rebuild_batch();
            $this->assertTrue(ll_tools_dictionary_lookup_schema_is_ready(true));
            $this->assertSame('completed', ll_tools_get_dictionary_lookup_rebuild_state()['status']);
        } finally {
            remove_filter('query', $observe_schema_queries);
            delete_transient(LL_TOOLS_DICTIONARY_LOOKUP_SCHEMA_RETRY_TRANSIENT);
            if (!ll_tools_dictionary_lookup_schema_is_ready(true)) {
                ll_tools_install_dictionary_lookup_schema();
            }
            ll_tools_dictionary_lookup_reset_request_schema_cache();
        }
    }

    public function test_dictionary_lookup_rebuild_does_not_complete_after_id_query_error(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Rebuild Query Failure',
            'post_content' => 'retryable',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        ll_tools_schedule_dictionary_lookup_rebuild(true);

        $fail_id_query = static function (string $query) use ($wpdb): string {
            if (
                stripos($query, 'SELECT ID') !== false
                && stripos($query, "post_type = 'll_dictionary_entry'") !== false
                && stripos($query, 'ORDER BY ID ASC') !== false
            ) {
                return "SELECT ll_tools_missing_rebuild_column FROM {$wpdb->posts}";
            }
            return $query;
        };

        $previous_suppress_errors = $wpdb->suppress_errors(true);
        add_filter('query', $fail_id_query);
        try {
            ll_tools_dictionary_lookup_process_rebuild_batch();
        } finally {
            remove_filter('query', $fail_id_query);
            $wpdb->suppress_errors($previous_suppress_errors);
        }

        $failed_state = ll_tools_get_dictionary_lookup_rebuild_state();
        $this->assertNotSame('completed', $failed_state['status']);
        $this->assertSame(0, (int) $failed_state['last_id']);
        $this->assertSame(0, (int) $failed_state['processed']);
        $this->assertFalse(ll_tools_dictionary_lookup_is_ready());

        ll_tools_dictionary_lookup_process_rebuild_batch();
        $this->assertTrue(ll_tools_dictionary_lookup_is_ready());
        $this->assertGreaterThan(
            0,
            (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM ' . ll_tools_dictionary_lookup_table_name() . ' WHERE entry_id = %d',
                $entry_id
            ))
        );
    }

    public function test_dictionary_lookup_sync_rolls_back_failed_replacement(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Atomic Lookup Row',
            'post_content' => 'preserved',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id));

        $table = ll_tools_dictionary_lookup_table_name();
        $before = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE entry_id = %d",
            $entry_id
        ));
        $this->assertGreaterThan(0, $before);

        $fail_insert = static function (string $query) use ($table): string {
            if (stripos($query, "INSERT IGNORE INTO {$table}") !== false) {
                return "INSERT INTO {$table} (ll_tools_missing_column) VALUES (1)";
            }
            return $query;
        };
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        add_filter('query', $fail_insert);
        try {
            $this->assertFalse(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id));
        } finally {
            remove_filter('query', $fail_insert);
            $wpdb->suppress_errors($previous_suppress_errors);
        }

        $this->assertSame(
            $before,
            (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE entry_id = %d",
                $entry_id
            ))
        );
    }

    public function test_dictionary_lookup_sync_rolls_back_ignored_truncation_warning(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Warning Original',
            'post_content' => 'preserved',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));

        $table = ll_tools_dictionary_lookup_table_name();
        $read_rows = static function () use ($wpdb, $table, $entry_id): array {
            return (array) $wpdb->get_results($wpdb->prepare(
                "SELECT lookup_kind, lookup_value, value_length
                 FROM {$table}
                 WHERE entry_id = %d
                 ORDER BY lookup_kind ASC, lookup_value ASC",
                $entry_id
            ), ARRAY_A);
        };
        $before_rows = $read_rows();
        $this->assertNotEmpty($before_rows);

        $wpdb->update(
            $wpdb->posts,
            ['post_title' => 'Warning Replacement With Multiple Values'],
            ['ID' => $entry_id],
            ['%s'],
            ['%d']
        );
        clean_post_cache($entry_id);

        $force_truncation_warning = static function (string $query) use ($table, $entry_id): string {
            if (strpos($query, 'll_tools_dictionary_lookup_sync') !== false) {
                return "INSERT IGNORE INTO {$table} /* ll_tools_dictionary_lookup_sync */ (entry_id, lookup_kind, lookup_value, value_length)
                    VALUES ({$entry_id}, 'headword', REPEAT('x', 250), 1)";
            }
            return $query;
        };
        add_filter('query', $force_truncation_warning);
        try {
            $this->assertFalse(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));
        } finally {
            remove_filter('query', $force_truncation_warning);
        }

        $this->assertSame($before_rows, $read_rows());
        $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));
        $this->assertNotSame($before_rows, $read_rows());
    }

    public function test_dictionary_lookup_source_post_error_preserves_rows_and_rebuild_cursor(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Source Read Preserved',
            'post_content' => 'source read failure',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));

        $table = ll_tools_dictionary_lookup_table_name();
        $read_rows = static function () use ($wpdb, $table, $entry_id): array {
            return (array) $wpdb->get_results($wpdb->prepare(
                "SELECT lookup_kind, lookup_value, value_length FROM {$table} WHERE entry_id = %d ORDER BY lookup_kind, lookup_value",
                $entry_id
            ), ARRAY_A);
        };
        $before_rows = $read_rows();
        $this->assertNotEmpty($before_rows);

        $fault_count = 0;
        $fail_post_read = static function (string $query) use ($wpdb, $entry_id, &$fault_count): string {
            if (
                $fault_count === 0
                && stripos($query, 'SELECT *') !== false
                && stripos($query, "FROM {$wpdb->posts}") !== false
                && preg_match('/WHERE\s+ID\s*=\s*' . $entry_id . '\s+LIMIT\s+1/i', $query) === 1
            ) {
                $fault_count++;
                return "SELECT * FROM {$wpdb->prefix}missing_dictionary_source_post WHERE ID = {$entry_id}";
            }
            return $query;
        };

        clean_post_cache($entry_id);
        add_filter('query', $fail_post_read);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $this->assertFalse(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_post_read);
        }
        $this->assertSame(1, $fault_count);
        $this->assertSame($before_rows, $read_rows());

        ll_tools_update_dictionary_lookup_rebuild_state([
            'status' => 'pending',
            'last_id' => $entry_id - 1,
            'processed' => 0,
            'started_at' => '',
            'completed_at' => '',
            'truncate_pending' => 0,
            'browse_version' => LL_TOOLS_DICTIONARY_BROWSE_LOOKUP_VERSION,
        ]);
        wp_clear_scheduled_hook(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK);
        clean_post_cache($entry_id);
        $fault_count = 0;
        add_filter('query', $fail_post_read);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            ll_tools_dictionary_lookup_process_rebuild_batch();
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_post_read);
        }

        $failed_state = ll_tools_get_dictionary_lookup_rebuild_state();
        $this->assertSame(1, $fault_count);
        $this->assertSame($entry_id - 1, (int) $failed_state['last_id']);
        $this->assertSame(0, (int) $failed_state['processed']);
        $this->assertNotSame('completed', (string) $failed_state['status']);
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_DICTIONARY_LOOKUP_REBUILD_HOOK));
        $this->assertSame($before_rows, $read_rows());
    }

    public function test_dictionary_lookup_source_meta_error_preserves_existing_rows(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Meta Source Preserved',
            'post_content' => 'meta read failure',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_TRANSLATION_META_KEY, 'preserved translation');
        $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));

        $table = ll_tools_dictionary_lookup_table_name();
        $before_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT lookup_kind, lookup_value, value_length FROM {$table} WHERE entry_id = %d ORDER BY lookup_kind, lookup_value",
            $entry_id
        ), ARRAY_A);
        $this->assertNotEmpty($before_rows);

        $fault_count = 0;
        $fail_meta_read = static function (string $query) use ($wpdb, $entry_id, &$fault_count): string {
            if (
                $fault_count === 0
                && stripos($query, "FROM {$wpdb->postmeta}") !== false
                && preg_match('/post_id\s+IN\s*\(\s*' . $entry_id . '\s*\)/i', $query) === 1
            ) {
                $fault_count++;
                return "SELECT post_id, meta_key, meta_value FROM {$wpdb->prefix}missing_dictionary_source_meta";
            }
            return $query;
        };

        wp_cache_delete($entry_id, 'post_meta');
        add_filter('query', $fail_meta_read);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $this->assertFalse(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_meta_read);
        }

        $this->assertSame(1, $fault_count);
        $this->assertSame($before_rows, (array) $wpdb->get_results($wpdb->prepare(
            "SELECT lookup_kind, lookup_value, value_length FROM {$table} WHERE entry_id = %d ORDER BY lookup_kind, lookup_value",
            $entry_id
        ), ARRAY_A));
    }

    public function test_dictionary_indexed_browse_constraint_fault_does_not_cache_empty(): void
    {
        global $wpdb;

        $letter = "\xC3\x87";
        $this->seedDictionaryEntriesDirectly(501, $letter . ' Browse Source');
        $this->prepareBrowseLookup();
        $query_count = 0;
        $fail_query = static function (string $query) use ($wpdb, &$query_count): string {
            if (str_contains($query, 'browse_initial.lookup_value =')) {
                $query_count++;
                return "SELECT ID FROM {$wpdb->prefix}missing_dictionary_browse_initial";
            }
            return $query;
        };
        add_filter('query', $fail_query);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $failed = ll_tools_dictionary_query_entry_ids_by_browse_constraints(['publish'], 0, $letter, '', '', '', 0, 'tr');
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_query);
        }
        $this->assertSame([], $failed);
        $this->assertSame(1, $query_count);
        $this->assertInstanceOf(WP_Error::class, ll_tools_dictionary_browser_get_query_error());

        $retry = ll_tools_dictionary_query_entry_ids_by_browse_constraints(['publish'], 0, $letter, '', '', '', 0, 'tr');
        $this->assertCount(501, $retry, 'A failed indexed query must not publish an empty cache entry or cap the healthy retry.');
    }

    public function test_dictionary_final_browse_query_fault_returns_uncached_retryable_result(): void
    {
        global $wpdb;

        self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Alpha final source',
        ]);
        ll_tools_bump_dictionary_browser_cache_version();

        $fault_count = 0;
        $fail_final = static function (string $query) use ($wpdb, &$fault_count): string {
            if (
                $fault_count === 0
                && stripos($query, 'SELECT p.ID') !== false
                && stripos($query, 'p.ID, p.post_title') === false
                && stripos($query, 'ORDER BY p.post_title ASC') !== false
            ) {
                $fault_count++;
                return "SELECT ID FROM {$wpdb->prefix}missing_dictionary_browse_final";
            }
            return $query;
        };

        add_filter('query', $fail_final);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $failed = ll_tools_dictionary_query_entries([
                'letter' => 'A',
                'page' => 1,
                'per_page' => 20,
                'post_status' => ['publish'],
            ]);
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_final);
        }

        $this->assertSame(1, $fault_count);
        $this->assertTrue((bool) ($failed['retryable'] ?? false));
        $this->assertSame('dictionary_source_incomplete', (string) ($failed['error_code'] ?? ''));
        $this->assertSame([], (array) ($failed['items'] ?? []));

        $retried = ll_tools_dictionary_query_entries([
            'letter' => 'A',
            'page' => 1,
            'per_page' => 20,
            'post_status' => ['publish'],
        ]);
        $this->assertFalse((bool) ($retried['retryable'] ?? false));
        $this->assertSame(1, (int) ($retried['total'] ?? 0));
    }

    public function test_dictionary_candidate_meta_prime_fault_returns_uncached_retryable_result(): void
    {
        global $wpdb;

        $entry_id = (int) self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Candidate Meta Source',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, 'noun');
        clean_post_cache($entry_id);
        ll_tools_bump_dictionary_browser_cache_version();

        $fault_count = 0;
        $fail_meta_prime = static function (string $query) use ($wpdb, &$fault_count): string {
            if (
                $fault_count === 0
                && stripos($query, "FROM {$wpdb->postmeta}") !== false
                && stripos($query, 'post_id IN (') !== false
            ) {
                $fault_count++;
                return "SELECT post_id, meta_key, meta_value FROM {$wpdb->prefix}missing_dictionary_candidate_meta";
            }
            return $query;
        };

        add_filter('query', $fail_meta_prime);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $failed = ll_tools_dictionary_query_entries([
                'pos_slug' => 'noun',
                'page' => 1,
                'per_page' => 20,
                'post_status' => ['publish'],
            ]);
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_meta_prime);
        }

        $this->assertSame(1, $fault_count);
        $this->assertTrue((bool) ($failed['retryable'] ?? false));
        $this->assertSame('dictionary_source_incomplete', (string) ($failed['error_code'] ?? ''));
        $this->assertSame([], (array) ($failed['items'] ?? []));

        $retried = ll_tools_dictionary_query_entries([
            'pos_slug' => 'noun',
            'page' => 1,
            'per_page' => 20,
            'post_status' => ['publish'],
        ]);
        $this->assertFalse((bool) ($retried['retryable'] ?? false));
        $this->assertContains($entry_id, array_column((array) ($retried['items'] ?? []), 'id'));
    }

    public function test_dictionary_final_hydration_fault_returns_uncached_retryable_result(): void
    {
        global $wpdb;

        $entry_id = (int) self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Final Hydration Source',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [[
            'definition' => 'final hydration definition',
            'entry_type' => 'noun',
        ]]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        ll_tools_bump_dictionary_browser_cache_version();

        $fault_count = 0;
        $fail_linked_count = static function (string $query) use ($wpdb, &$fault_count): string {
            if (
                $fault_count === 0
                && stripos($query, 'COUNT(DISTINCT p.ID)') !== false
                && stripos($query, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY) !== false
            ) {
                $fault_count++;
                return "SELECT entry_id, linked_word_count FROM {$wpdb->prefix}missing_dictionary_linked_counts";
            }
            return $query;
        };

        add_filter('query', $fail_linked_count);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $failed = ll_tools_dictionary_query_entries([
                'search' => 'Final Hydration Source',
                'page' => 1,
                'per_page' => 20,
                'post_status' => ['publish'],
            ]);
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_linked_count);
        }

        $this->assertSame(1, $fault_count);
        $this->assertTrue((bool) ($failed['retryable'] ?? false));
        $this->assertSame('dictionary_source_incomplete', (string) ($failed['error_code'] ?? ''));
        $this->assertSame([], (array) ($failed['items'] ?? []));

        $retried = ll_tools_dictionary_query_entries([
            'search' => 'Final Hydration Source',
            'page' => 1,
            'per_page' => 20,
            'post_status' => ['publish'],
        ]);
        $this->assertFalse((bool) ($retried['retryable'] ?? false));
        $this->assertContains($entry_id, array_column((array) ($retried['items'] ?? []), 'id'));
    }

    public function test_dictionary_filter_source_query_faults_do_not_publish_empty_caches(): void
    {
        global $wpdb;

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Cache Filter Source',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, 'noun');

        $operations = [
            [
                'match' => "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'll_dictionary_entry'",
                'missing' => "SELECT ID FROM {$wpdb->prefix}missing_dictionary_published_ids",
                'call' => static function (): array {
                    return ll_tools_dictionary_get_published_entry_ids_for_scope(0);
                },
                'assert_retry' => function (array $value) use ($entry_id): void {
                    $this->assertContains($entry_id, $value);
                },
            ],
            [
                'match' => 'SELECT LEFT(TRIM(p.post_title), 1)',
                'missing' => "SELECT first_letter FROM {$wpdb->prefix}missing_dictionary_letters",
                'call' => static function (): array {
                    return ll_tools_dictionary_get_available_letters(0);
                },
                'assert_retry' => function (array $value): void {
                    $this->assertContains('C', $value);
                },
            ],
            [
                'match' => 'SELECT DISTINCT pos_meta.meta_value',
                'missing' => "SELECT meta_value FROM {$wpdb->prefix}missing_dictionary_pos",
                'call' => static function (): array {
                    return ll_tools_dictionary_get_pos_filter_options(0);
                },
                'assert_retry' => function (array $value): void {
                    $this->assertContains('noun', array_column($value, 'slug'));
                },
            ],
        ];

        foreach ($operations as $operation) {
            ll_tools_bump_dictionary_browser_cache_version();
            $fault_count = 0;
            $query_fault = static function (string $query) use (&$fault_count, $operation): string {
                if ($fault_count === 0 && stripos($query, (string) $operation['match']) !== false) {
                    $fault_count++;
                    return (string) $operation['missing'];
                }
                return $query;
            };

            add_filter('query', $query_fault);
            $previous_suppress_errors = $wpdb->suppress_errors(true);
            try {
                $failed = $operation['call']();
            } finally {
                $wpdb->suppress_errors($previous_suppress_errors);
                remove_filter('query', $query_fault);
            }
            $this->assertSame(1, $fault_count);
            $this->assertSame([], $failed);
            $this->assertInstanceOf(WP_Error::class, ll_tools_dictionary_browser_get_query_error());

            $retried = $operation['call']();
            $operation['assert_retry']($retried);
        }
    }

    public function test_dictionary_pos_source_fault_propagates_to_ajax_and_shortcode_responses(): void
    {
        global $wpdb;

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Retryable POS Source',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, 'noun');
        ll_tools_bump_dictionary_browser_cache_version();

        $fault_count = 0;
        $fail_pos_source = static function (string $query) use ($wpdb, &$fault_count): string {
            if ($fault_count === 0 && stripos($query, 'SELECT DISTINCT pos_meta.meta_value') !== false) {
                $fault_count++;
                return "SELECT meta_value FROM {$wpdb->prefix}missing_dictionary_pos_public";
            }
            return $query;
        };

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);
        $_POST = [
            'action' => 'll_tools_dictionary_live_search',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'll_dictionary_pos' => 'noun',
            'll_dictionary_page' => '1',
        ];
        $_REQUEST = $_POST;

        add_filter('query', $fail_pos_source);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $ajax_response = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_live_search();
            });
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_pos_source);
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertSame(1, $fault_count);
        $this->assertFalse((bool) ($ajax_response['success'] ?? true));
        $this->assertSame('dictionary_source_incomplete', (string) ($ajax_response['data']['code'] ?? ''));
        $this->assertTrue((bool) ($ajax_response['data']['retryable'] ?? false));

        ll_tools_bump_dictionary_browser_cache_version();
        ll_tools_dictionary_browser_clear_query_error();
        $fault_count = 0;
        $_GET = ['ll_dictionary_pos' => 'noun'];
        add_filter('query', $fail_pos_source);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $shortcode_html = do_shortcode('[ll_dictionary]');
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_pos_source);
            $_GET = [];
        }

        $this->assertSame(1, $fault_count);
        $this->assertStringContainsString('temporarily unavailable', $shortcode_html);
        $this->assertStringNotContainsString('No entries found.', $shortcode_html);
    }

    public function test_dictionary_lookup_sync_preserves_an_enclosing_transaction(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Outer Transaction Original',
            'post_content' => 'transaction',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id));

        $original_title = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d",
            $entry_id
        ));
        $first_savepoint_name = ll_tools_dictionary_lookup_unique_savepoint_name('sync', $entry_id);
        $second_savepoint_name = ll_tools_dictionary_lookup_unique_savepoint_name('sync', $entry_id);
        $this->assertNotSame($first_savepoint_name, $second_savepoint_name);
        $this->assertMatchesRegularExpression('/^[a-z0-9_]{1,64}$/', $first_savepoint_name);

        $transaction_open = $wpdb->query('START TRANSACTION') !== false;
        $this->assertTrue($transaction_open);
        try {
            $wpdb->update(
                $wpdb->posts,
                ['post_title' => 'Outer Transaction Pending'],
                ['ID' => $entry_id],
                ['%s'],
                ['%d']
            );
            clean_post_cache($entry_id);

            $legacy_probe = 'll_tools_dictionary_lookup_transaction_probe';
            $this->assertNotFalse($wpdb->query("SAVEPOINT {$legacy_probe}"));
            $this->assertTrue(ll_tools_dictionary_lookup_connection_in_transaction());
            $this->assertNotFalse($wpdb->query("ROLLBACK TO SAVEPOINT {$legacy_probe}"));
            $this->assertNotFalse($wpdb->query("RELEASE SAVEPOINT {$legacy_probe}"));

            $legacy_sync = 'll_tools_dictionary_lookup_sync_' . $entry_id;
            $this->assertNotFalse($wpdb->query("SAVEPOINT {$legacy_sync}"));
            $this->assertTrue(ll_tools_dictionary_sync_lookup_rows_for_entry($entry_id, false));
            $this->assertNotFalse($wpdb->query("ROLLBACK TO SAVEPOINT {$legacy_sync}"));
            $this->assertNotFalse($wpdb->query("RELEASE SAVEPOINT {$legacy_sync}"));

            $wpdb->query('ROLLBACK');
            $transaction_open = false;
        } finally {
            if ($transaction_open) {
                $wpdb->query('ROLLBACK');
            }
            clean_post_cache($entry_id);
        }

        $this->assertSame(
            $original_title,
            (string) $wpdb->get_var($wpdb->prepare(
                "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d",
                $entry_id
            ))
        );
    }

    public function test_dictionary_lookup_query_error_falls_back_without_caching_empty_results(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Fallbackneedle',
            'post_content' => 'lookup fallback',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();
        $this->assertTrue(ll_tools_dictionary_lookup_is_ready());

        $table = ll_tools_dictionary_lookup_table_name();
        $fail_lookup = static function (string $query) use ($wpdb, $table): string {
            if (stripos($query, "FROM {$table} l") !== false) {
                return "SELECT ll_tools_missing_lookup_column FROM {$wpdb->posts}";
            }
            return $query;
        };
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        add_filter('query', $fail_lookup);
        try {
            $ids = ll_tools_dictionary_query_entry_ids_from_lookup_table(
                'Fallbackneedle',
                ['publish'],
                'all',
                10
            );
        } finally {
            remove_filter('query', $fail_lookup);
            $wpdb->suppress_errors($previous_suppress_errors);
        }

        $this->assertContains($entry_id, $ids);
        $state = ll_tools_get_dictionary_lookup_rebuild_state();
        $this->assertSame('pending', $state['status']);
        $this->assertSame(1, (int) $state['truncate_pending']);
        $this->assertFalse(ll_tools_dictionary_lookup_is_ready());
    }

    public function test_dictionary_lookup_and_search_meta_fault_returns_uncached_retryable_result(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Doublefallbackneedle',
            'post_content' => 'lookup and fallback fault',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($entry_id);
        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();
        $this->assertTrue(ll_tools_dictionary_lookup_is_ready());
        ll_tools_bump_dictionary_browser_cache_version();

        $table = ll_tools_dictionary_lookup_table_name();
        $lookup_faults = 0;
        $fallback_faults = 0;
        $fail_both_sources = static function (string $query) use ($wpdb, $table, &$lookup_faults, &$fallback_faults): string {
            if ($lookup_faults === 0 && stripos($query, "FROM {$table} l") !== false) {
                $lookup_faults++;
                return "SELECT lookup_value FROM {$wpdb->prefix}missing_dictionary_lookup_source";
            }
            if (
                $fallback_faults === 0
                && stripos($query, 'SELECT DISTINCT p.ID') !== false
                && stripos($query, 'lookup_title.meta_value') !== false
            ) {
                $fallback_faults++;
                return "SELECT ID FROM {$wpdb->prefix}missing_dictionary_search_meta_source";
            }
            return $query;
        };

        add_filter('query', $fail_both_sources);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $failed = ll_tools_dictionary_query_entries([
                'search' => 'Doublefallbackneedle',
                'page' => 1,
                'per_page' => 20,
                'post_status' => ['publish'],
            ]);
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_both_sources);
        }

        $this->assertSame(1, $lookup_faults);
        $this->assertSame(1, $fallback_faults);
        $this->assertTrue((bool) ($failed['retryable'] ?? false));
        $this->assertSame('dictionary_source_incomplete', (string) ($failed['error_code'] ?? ''));
        $this->assertSame([], (array) ($failed['items'] ?? []));

        $retried = ll_tools_dictionary_query_entries([
            'search' => 'Doublefallbackneedle',
            'page' => 1,
            'per_page' => 20,
            'post_status' => ['publish'],
        ]);
        $this->assertFalse((bool) ($retried['retryable'] ?? false));
        $this->assertContains($entry_id, array_column((array) ($retried['items'] ?? []), 'id'));
    }

    public function test_dictionary_search_uses_lookup_table_when_ready(): void
    {
        global $wpdb;

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        ll_tools_install_dictionary_lookup_schema();

        $exact_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Roj, Ruec',
                'definition' => 'sun',
                'entry_type' => 'noun',
                'raw_headword' => 'ruec',
                'title_keys' => 'ruec|roj',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $prefix_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Ruecarek',
                'definition' => 'sunlight',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertIsArray($exact_result);
        $this->assertIsArray($prefix_result);
        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('query', $capture);
        try {
            $results = ll_tools_dictionary_query_entries([
                'search' => 'ruec',
                'page' => 1,
                'per_page' => 10,
                'sense_limit' => 1,
                'linked_word_limit' => 0,
                'post_status' => ['publish'],
            ]);
        } finally {
            remove_filter('query', $capture);
        }

        $titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($results['items'] ?? [])));

        $this->assertSame('Roj, Ruec', $titles[0] ?? '');

        $queries_sql = implode("\n", $queries);
        $this->assertStringContainsString(ll_tools_dictionary_lookup_table_name(), $queries_sql);
        $this->assertStringNotContainsString('lookup_title.meta_value', $queries_sql);
        $this->assertStringNotContainsString('lookup_translation.meta_value', $queries_sql);
        $this->assertStringNotContainsString('search_index.meta_value', $queries_sql);

        $lookup_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . ll_tools_dictionary_lookup_table_name());
        $this->assertGreaterThan(0, $lookup_count);

        $limited_lookup_ids = ll_tools_dictionary_query_entry_ids_from_lookup_table('ruec', ['publish'], 'all', 1);
        $this->assertCount(1, $limited_lookup_ids);
    }

    public function test_dictionary_lookup_table_avoids_contains_search_for_anonymous_users(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        ll_tools_install_dictionary_lookup_schema();

        $result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Roj, Ruecarek',
                'definition' => 'sunlight',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $this->assertIsArray($result);

        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();
        ll_tools_bump_dictionary_browser_cache_version();
        wp_set_current_user(0);

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('query', $capture);
        try {
            $ids = ll_tools_dictionary_query_entry_ids_from_lookup_table('uecar', ['publish'], 'all', 10);
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertSame([], $ids);
        $queries_sql = implode("\n", $queries);
        $this->assertStringContainsString(ll_tools_dictionary_lookup_table_name(), $queries_sql);
        $this->assertStringContainsString("LIKE 'uecar%'", $queries_sql);
        $this->assertStringNotContainsString("LIKE '%uecar%'", $queries_sql);
        $this->assertStringNotContainsString("REPLACE(l.lookup_value, CHAR(39), '')", $queries_sql);
    }

    public function test_dictionary_short_search_prioritizes_exact_title_headword_before_exact_aliases(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        ll_tools_install_dictionary_lookup_schema();

        $main_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Ra',
                'definition' => 'main short headword',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $alias_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Ber, Ra',
                'definition' => 'entry with ra as an alias',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $prefix_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Raye',
                'definition' => 'prefix match',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertIsArray($main_result);
        $this->assertIsArray($alias_result);
        $this->assertIsArray($prefix_result);

        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();

        $query = ll_tools_dictionary_query_entries([
            'search' => 'ra',
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);

        $titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($query['items'] ?? [])));

        $this->assertSame('Ra', $titles[0] ?? '', wp_json_encode($titles));
        $this->assertContains('Ber, Ra', $titles, wp_json_encode($titles));
        $this->assertContains('Raye', $titles, wp_json_encode($titles));
    }

    public function test_dictionary_lookup_table_contains_search_requires_explicit_opt_in(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        ll_tools_install_dictionary_lookup_schema();

        $result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Roj, Ruecarek',
                'definition' => 'sunlight',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $this->assertIsArray($result);

        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();
        ll_tools_bump_dictionary_browser_cache_version();
        wp_set_current_user(0);

        $allow_contains = static function (): bool {
            return true;
        };
        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('ll_tools_dictionary_allow_lookup_contains_fallback', $allow_contains);
        add_filter('query', $capture);
        try {
            $ids = ll_tools_dictionary_query_entry_ids_from_lookup_table('uecar', ['publish'], 'all', 10);
        } finally {
            remove_filter('query', $capture);
            remove_filter('ll_tools_dictionary_allow_lookup_contains_fallback', $allow_contains);
        }

        $this->assertNotEmpty($ids);
        $queries_sql = implode("\n", $queries);
        $this->assertStringContainsString("LIKE 'uecar%'", $queries_sql);
        $this->assertStringContainsString("LIKE '%uecar%'", $queries_sql);
    }

    public function test_dictionary_search_matches_configured_close_character_groups(): void
    {
        global $wpdb;

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        ll_tools_install_dictionary_lookup_schema();

        $plain_wordset = wp_insert_term('Plain Close Search ' . wp_generate_password(6, false), 'wordset');
        $this->assertIsArray($plain_wordset);
        $plain_wordset_id = (int) $plain_wordset['term_id'];

        $zazaki_wordset = wp_insert_term('Zazaki Close Search ' . wp_generate_password(6, false), 'wordset');
        $this->assertIsArray($zazaki_wordset);
        $zazaki_wordset_id = (int) $zazaki_wordset['term_id'];

        $dotless_i = "\u{0131}";
        $soft_g = "\u{011F}";
        update_term_meta($zazaki_wordset_id, LL_TOOLS_WORDSET_DICTIONARY_CLOSE_MATCH_GROUPS_META_KEY, [
            ['i', $dotless_i, "\u{00EE}", 'y'],
            ['u', "\u{00FC}", "\u{00FB}", 'w'],
            ['o', "\u{00F6}"],
            ['c', "\u{00E7}"],
            ['s', "\u{015F}"],
            ['e', "\u{00EA}"],
            [$soft_g, 'x'],
            ['k', 'q', 'g'],
        ]);
        update_term_meta($zazaki_wordset_id, LL_TOOLS_WORDSET_DICTIONARY_OPTIONAL_APOSTROPHES_META_KEY, 1);

        $plain_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Kue Plain',
                'definition' => 'unconfigured spelling',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
            'wordset_id' => $plain_wordset_id,
        ]);
        $exact_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Kwe',
                'definition' => 'exact spelling',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
            'wordset_id' => $zazaki_wordset_id,
        ]);
        $close_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Kue',
                'definition' => 'close spelling',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
            'wordset_id' => $zazaki_wordset_id,
        ]);

        $pising_title = 'P' . $dotless_i . 'sing';
        $pising_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => $pising_title,
                'definition' => 'close i spelling',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
            'wordset_id' => $zazaki_wordset_id,
        ]);

        $soft_g_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => "\u{011E}" . 'ale',
                'definition' => 'soft g close spelling',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
            'wordset_id' => $zazaki_wordset_id,
        ]);

        $q_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Qal',
                'definition' => 'q close spelling',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
            'wordset_id' => $zazaki_wordset_id,
        ]);

        $apostrophe_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => "K'al",
                'definition' => 'apostrophe spelling',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
            'wordset_id' => $zazaki_wordset_id,
        ]);

        $this->assertIsArray($plain_result);
        $this->assertIsArray($exact_result);
        $this->assertIsArray($close_result);
        $this->assertIsArray($pising_result);
        $this->assertIsArray($soft_g_result);
        $this->assertIsArray($q_result);
        $this->assertIsArray($apostrophe_result);

        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();

        $exact_id = (int) ($exact_result['entry_id'] ?? 0);
        $close_id = (int) ($close_result['entry_id'] ?? 0);
        $pising_id = (int) ($pising_result['entry_id'] ?? 0);
        $apostrophe_id = (int) ($apostrophe_result['entry_id'] ?? 0);
        $this->assertGreaterThan(0, $exact_id);
        $this->assertGreaterThan(0, $close_id);
        $this->assertGreaterThan(0, $pising_id);
        $this->assertGreaterThan(0, $apostrophe_id);
        $this->assertSame("K'al", (string) get_post_field('post_title', $apostrophe_id));
        $dotless_query = 'p' . $dotless_i . 's' . $dotless_i . 'ng';

        $table = ll_tools_dictionary_lookup_table_name();
        $this->assertSame(0, (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table} WHERE lookup_kind IN ('headword_close', 'translation_close')"
        ));
        $apostrophe_lookups = array_values(array_map('strval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT CONCAT(lookup_kind, ':', lookup_value) FROM {$table} WHERE entry_id = %d AND lookup_kind IN ('headword', 'headword_apos')",
            $apostrophe_id
        ))));
        $this->assertContains("headword:k'al", $apostrophe_lookups, wp_json_encode($apostrophe_lookups));
        $this->assertContains('headword_apos:kal', $apostrophe_lookups, wp_json_encode($apostrophe_lookups));

        $variant_queries = [];
        $variant_capture = static function (string $query) use (&$variant_queries): string {
            $variant_queries[] = $query;
            return $query;
        };

        add_filter('query', $variant_capture);
        try {
            $dotless_lookup_ids = ll_tools_dictionary_query_entry_ids_from_lookup_table(
                $dotless_query,
                ['publish'],
                'all',
                0,
                $zazaki_wordset_id
            );
        } finally {
            remove_filter('query', $variant_capture);
        }

        $this->assertContains($pising_id, $dotless_lookup_ids);
        $variant_queries_sql = implode("\n", $variant_queries);
        $this->assertSame(
            0,
            substr_count($variant_queries_sql, "REPLACE(l.lookup_value, CHAR(39), '')"),
            $variant_queries_sql
        );
        $this->assertStringContainsString('headword_apos', $variant_queries_sql);

        $plain_query = ll_tools_dictionary_query_entries([
            'search' => 'kwe',
            'wordset_id' => $plain_wordset_id,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $plain_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($plain_query['items'] ?? [])));

        $this->assertNotContains('Kue Plain', $plain_titles);

        $kwe_query = ll_tools_dictionary_query_entries([
            'search' => 'kwe',
            'wordset_id' => $zazaki_wordset_id,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $kwe_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($kwe_query['items'] ?? [])));

        $this->assertSame('Kwe', $kwe_titles[0] ?? '');
        $this->assertContains('Kue', $kwe_titles);

        $short_kw_query = ll_tools_dictionary_query_entries([
            'search' => 'kw',
            'wordset_id' => $zazaki_wordset_id,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $short_kw_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($short_kw_query['items'] ?? [])));
        $this->assertContains('Kwe', $short_kw_titles);
        $this->assertNotContains('Kue', $short_kw_titles);

        $short_pi_query = ll_tools_dictionary_query_entries([
            'search' => 'pi',
            'wordset_id' => $zazaki_wordset_id,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $short_pi_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($short_pi_query['items'] ?? [])));
        $this->assertNotContains($pising_title, $short_pi_titles);

        $global_kwe_query = ll_tools_dictionary_query_entries([
            'search' => 'kwe',
            'wordset_id' => 0,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $global_kwe_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($global_kwe_query['items'] ?? [])));

        $this->assertContains('Kue', $global_kwe_titles);

        $pising_query = ll_tools_dictionary_query_entries([
            'search' => 'pising',
            'wordset_id' => $zazaki_wordset_id,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $dotless_query_results = ll_tools_dictionary_query_entries([
            'search' => $dotless_query,
            'wordset_id' => $zazaki_wordset_id,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);

        $pising_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($pising_query['items'] ?? [])));
        $dotless_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($dotless_query_results['items'] ?? [])));

        $this->assertContains($pising_title, $pising_titles);
        $this->assertContains($pising_title, $dotless_titles);

        $global_pising_query = ll_tools_dictionary_query_entries([
            'search' => 'pising',
            'wordset_id' => 0,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $global_pising_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($global_pising_query['items'] ?? [])));
        $this->assertContains($pising_title, $global_pising_titles);

        $x_query = ll_tools_dictionary_query_entries([
            'search' => 'xale',
            'wordset_id' => $zazaki_wordset_id,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $x_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($x_query['items'] ?? [])));
        $this->assertContains("\u{011E}" . 'ale', $x_titles);

        $g_query = ll_tools_dictionary_query_entries([
            'search' => 'gal',
            'wordset_id' => $zazaki_wordset_id,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $g_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($g_query['items'] ?? [])));
        $this->assertContains('Qal', $g_titles);

        $apostrophe_query = ll_tools_dictionary_query_entries([
            'search' => 'kal',
            'wordset_id' => $zazaki_wordset_id,
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $apostrophe_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($apostrophe_query['items'] ?? [])));
        $apostrophe_titles_normalized = array_map(static function (string $title): string {
            $title = html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return str_replace("\u{2019}", "'", $title);
        }, $apostrophe_titles);
        $this->assertContains("K'al", $apostrophe_titles_normalized, wp_json_encode($apostrophe_titles));
    }

    public function test_dictionary_postmeta_search_fallback_avoids_contains_search_by_default(): void
    {
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Roj, Ruecarek',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY, 'roj, ruecarek');
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TRANSLATION_META_KEY, 'sunlight');
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY, 'roj ruecarek sunlight');
        ll_tools_bump_dictionary_browser_cache_version();
        wp_set_current_user(0);

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('query', $capture);
        try {
            $ids = ll_tools_dictionary_query_entry_ids_from_search_meta('uecar', ['publish'], 'all', 0, '', 10);
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertSame([], $ids);
        $queries_sql = implode("\n", $queries);
        $this->assertStringContainsString('lookup_title.meta_value LIKE', $queries_sql);
        $this->assertStringContainsString("LIKE 'uecar%'", $queries_sql);
        $this->assertStringNotContainsString("LIKE '%uecar%'", $queries_sql);
        $this->assertStringNotContainsString('search_index.meta_value', $queries_sql);
    }

    public function test_dictionary_postmeta_contains_search_requires_explicit_opt_in(): void
    {
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Roj, Ruecarek',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY, 'roj, ruecarek');
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TRANSLATION_META_KEY, 'sunlight');
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY, 'roj ruecarek sunlight');
        ll_tools_bump_dictionary_browser_cache_version();
        wp_set_current_user(0);

        $allow_contains = static function (): bool {
            return true;
        };
        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('ll_tools_dictionary_allow_postmeta_contains_fallback', $allow_contains);
        add_filter('query', $capture);
        try {
            $ids = ll_tools_dictionary_query_entry_ids_from_search_meta('uecar', ['publish'], 'all', 0, '', 10);
        } finally {
            remove_filter('query', $capture);
            remove_filter('ll_tools_dictionary_allow_postmeta_contains_fallback', $allow_contains);
        }

        $this->assertSame([$entry_id], $ids);
        $queries_sql = implode("\n", $queries);
        $this->assertStringContainsString("LIKE 'uecar%'", $queries_sql);
        $this->assertStringContainsString("LIKE '%uecar%'", $queries_sql);
        $this->assertStringContainsString('search_index.meta_value', $queries_sql);
    }

    public function test_dictionary_search_scope_limits_headwords_and_language_specific_translations(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');
        ll_tools_install_dictionary_lookup_schema();

        $translation_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Ava',
                'definition' => 'water',
                'entry_type' => 'noun',
                'translations' => [
                    'tr' => 'su',
                    'en' => 'water',
                    'de' => 'Wasser',
                ],
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $headword_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Su',
                'definition' => 'spring',
                'entry_type' => 'noun',
                'translations' => [
                    'tr' => 'kaynak',
                    'en' => 'spring',
                    'de' => 'Quelle',
                ],
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertIsArray($translation_result);
        $this->assertIsArray($headword_result);

        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();

        $all_query = ll_tools_dictionary_query_entries([
            'search' => 'su',
            'search_scope' => 'all',
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $translation_query = ll_tools_dictionary_query_entries([
            'search' => 'su',
            'search_scope' => 'tr',
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $headword_query = ll_tools_dictionary_query_entries([
            'search' => 'su',
            'search_scope' => 'headword',
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $mixed_scope_query = ll_tools_dictionary_query_entries([
            'search' => 'su',
            'search_scopes' => ['headword', 'tr'],
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);

        $all_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($all_query['items'] ?? [])));
        $translation_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($translation_query['items'] ?? [])));
        $headword_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($headword_query['items'] ?? [])));
        $mixed_scope_titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($mixed_scope_query['items'] ?? [])));

        $this->assertSame(['Su', 'Ava'], array_slice($all_titles, 0, 2));
        $this->assertSame(['Ava'], $translation_titles);
        $this->assertSame(['Su'], $headword_titles);
        $this->assertSame(['Su', 'Ava'], array_slice($mixed_scope_titles, 0, 2));

        $_GET = [
            'll_dictionary_q' => 'su',
            'll_dictionary_scope' => ['headword', 'tr'],
        ];
        $html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('name="ll_dictionary_scope[]"', $html);
        $this->assertMatchesRegularExpression('/value="headword"[^>]*checked/', $html);
        $this->assertMatchesRegularExpression('/value="tr"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="en"[^>]*checked/', $html);
        $this->assertStringContainsString('ll-dictionary__translation-label">TR<', $html);
        $this->assertStringNotContainsString('ll-dictionary__translation-label">EN<', $html);
        $this->assertStringContainsString('kaynak', $html);
        $this->assertStringNotContainsString('spring', $html);
    }

    public function test_dictionary_import_job_processes_rows_in_batches_with_resume_snapshot(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $job = ll_tools_dictionary_import_create_tsv_job_from_rows([
            [
                'entry' => 'Dar',
                'definition' => 'tree',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Roce',
                'definition' => 'day',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Ava',
                'definition' => 'water',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ], 'harun.tsv');

        $this->assertIsArray($job);
        $this->assertSame('running', $job['status']);
        $this->assertNotSame('', ll_tools_dictionary_import_get_active_job_id());

        $runningSnapshot = ll_tools_dictionary_import_get_job_snapshot($job);
        $this->assertSame('running', $runningSnapshot['status']);
        $this->assertSame('backup', $runningSnapshot['phase']);
        $this->assertSame('Backing Up', $runningSnapshot['status_label']);
        $this->assertStringContainsString('Keep', (string) $runningSnapshot['advice_title']);

        $processedJob = $job;
        while (is_array($processedJob) && (string) ($processedJob['status'] ?? '') === 'running') {
            $processedJob = ll_tools_dictionary_import_process_job($processedJob);
        }

        $this->assertIsArray($processedJob);
        $this->assertSame('completed', $processedJob['status']);
        $this->assertSame('', ll_tools_dictionary_import_get_active_job_id());
        $this->assertSame(3, (int) ($processedJob['summary']['entries_created'] ?? 0));

        $completedSnapshot = ll_tools_dictionary_import_get_job_snapshot($processedJob);
        $this->assertSame('completed', $completedSnapshot['status']);
        $this->assertStringContainsString('Safe', (string) $completedSnapshot['advice_title']);
        $this->assertStringContainsString('Processed 3 rows into 3 dictionary headwords', (string) $completedSnapshot['summary_html']);

        $this->assertGreaterThan(0, ll_tools_dictionary_find_entry_by_title('Dar', 0));
        $this->assertGreaterThan(0, ll_tools_dictionary_find_entry_by_title('Roce', 0));
        $this->assertGreaterThan(0, ll_tools_dictionary_find_entry_by_title('Ava', 0));
    }

    public function test_dictionary_tsv_job_streams_bounded_chunks_and_keeps_headword_rows_together(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $seed_summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Ava',
                'definition' => 'old definition',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $this->assertSame(1, (int) ($seed_summary['entries_created'] ?? 0));

        $temp_file = tempnam(sys_get_temp_dir(), 'llts_');
        $this->assertNotFalse($temp_file);
        $tsv = implode("\n", [
            "entry\tdefinition\tentry_type\tsource_id\tsource_dictionary\tsource_attribution_text\tsource_default_dialects",
            "Ava\twater\tnoun\tstream-source\tStream Source\tUsed with permission.\tPalu",
            "Dar\ttree\tnoun\t\t\t\t",
            "Roc\tsun\tnoun\t\t\t\t",
            "Veng\tvoice\tnoun\t\t\t\t",
            "Hewr\tcloud\tnoun\t\t\t\t",
            "Ruec\tday\tnoun\t\t\t\t",
            "Zon\tlanguage\tnoun\t\t\t\t",
            "Ava\tspring\tnoun\tstream-source\tStream Source\t\t",
            "\tempty headword\tnoun\t\t\t\t",
        ]);
        $this->assertNotFalse(file_put_contents($temp_file, $tsv));

        $resource_filter = static function (array $limits): array {
            $limits['bucket_count'] = 4;
            $limits['max_bucket_bytes'] = 64 * KB_IN_BYTES;
            $limits['max_group_bytes'] = 3 * KB_IN_BYTES;
            $limits['max_chunk_bytes'] = 4 * KB_IN_BYTES;
            return $limits;
        };
        add_filter('ll_tools_dictionary_import_resource_limits', $resource_filter);

        try {
            $job = ll_tools_dictionary_import_create_tsv_job_from_file($temp_file, [
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
                'replace_existing_senses' => true,
                'skip_backup_snapshot' => true,
                'chunk_size' => 5,
            ], 'streamed.tsv');

            $this->assertIsArray($job);
            $this->assertSame('running', $job['status']);
            $this->assertSame(9, (int) ($job['summary']['rows_total'] ?? 0));
            $this->assertSame(7, (int) ($job['summary']['rows_grouped'] ?? 0));
            $this->assertSame(1, (int) ($job['summary']['rows_skipped_empty'] ?? 0));
            $this->assertSame(1, (int) ($job['summary']['sources_updated'] ?? 0));
            $this->assertSame(8, (int) ($job['processable_rows'] ?? 0));
            $this->assertArrayNotHasKey('rows', $job);
            $this->assertDirectoryDoesNotExist(trailingslashit((string) $job['job_dir']) . 'spool');
            $this->assertGreaterThan(1, count((array) ($job['chunk_files'] ?? [])));

            foreach ((array) ($job['chunk_files'] ?? []) as $chunk_file) {
                $chunk_path = trailingslashit((string) $job['job_dir']) . (string) $chunk_file;
                $this->assertFileExists($chunk_path);
                $this->assertLessThanOrEqual(4 * KB_IN_BYTES, (int) filesize($chunk_path));
            }

            while ((string) ($job['status'] ?? '') === 'running') {
                $processed_job = ll_tools_dictionary_import_process_job($job);
                $this->assertIsArray($processed_job);
                $job = ll_tools_dictionary_import_save_job((string) $processed_job['id'], $processed_job);
            }
        } finally {
            remove_filter('ll_tools_dictionary_import_resource_limits', $resource_filter);
            @unlink($temp_file);
        }

        $this->assertSame('completed', $job['status']);
        $this->assertSame(6, (int) ($job['summary']['entries_created'] ?? 0));
        $this->assertSame(1, (int) ($job['summary']['entries_updated'] ?? 0));

        $source_registry = ll_tools_get_dictionary_source_registry();
        $this->assertSame('Used with permission.', $source_registry['stream-source']['attribution_text'] ?? '');
        $this->assertSame(['Palu'], $source_registry['stream-source']['default_dialects'] ?? []);

        $ava_id = ll_tools_dictionary_find_entry_by_title('Ava', 0);
        $this->assertGreaterThan(0, $ava_id);
        $ava_definitions = array_values(array_map(
            static fn (array $sense): string => (string) ($sense['definition'] ?? ''),
            ll_tools_get_dictionary_entry_senses($ava_id)
        ));
        $this->assertSame(['water', 'spring'], $ava_definitions);
    }

    public function test_dictionary_tsv_stream_enforces_hard_file_row_and_record_limits(): void
    {
        $temp_file = tempnam(sys_get_temp_dir(), 'lltl_');
        $this->assertNotFalse($temp_file);
        $overrides = [];
        $resource_filter = static function (array $limits) use (&$overrides): array {
            return array_merge($limits, $overrides);
        };
        add_filter('ll_tools_dictionary_import_resource_limits', $resource_filter);

        try {
            $overrides = ['max_rows' => 2];
            $this->assertNotFalse(file_put_contents($temp_file, "entry\tdefinition\nA\tone\nB\ttwo\nC\tthree\n"));
            $result = ll_tools_dictionary_import_create_tsv_job_from_file($temp_file, ['skip_backup_snapshot' => true]);
            $this->assertWPError($result);
            $this->assertSame('ll_tools_dictionary_too_many_rows', $result->get_error_code());

            $overrides = ['max_file_bytes' => 16];
            $result = ll_tools_dictionary_import_create_tsv_job_from_file($temp_file, ['skip_backup_snapshot' => true]);
            $this->assertWPError($result);
            $this->assertSame('ll_tools_dictionary_file_too_large', $result->get_error_code());

            $overrides = [
                'max_file_bytes' => 1024,
                'max_row_bytes' => 20,
            ];
            $this->assertNotFalse(file_put_contents(
                $temp_file,
                "entry\tdefinition\nA\tthis definition is longer than twenty bytes\n"
            ));
            $result = ll_tools_dictionary_import_create_tsv_job_from_file($temp_file, ['skip_backup_snapshot' => true]);
            $this->assertWPError($result);
            $this->assertSame('ll_tools_dictionary_row_too_large', $result->get_error_code());

            $raising_filter = static function (array $limits): array {
                foreach ($limits as $key => $value) {
                    $limits[$key] = PHP_INT_MAX;
                }
                return $limits;
            };
            add_filter('ll_tools_dictionary_import_resource_limits', $raising_filter, 20);
            try {
                $limits = ll_tools_dictionary_import_get_resource_limits();
            } finally {
                remove_filter('ll_tools_dictionary_import_resource_limits', $raising_filter, 20);
            }
            $this->assertSame(LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_BYTES, $limits['max_file_bytes']);
            $this->assertSame(LL_TOOLS_DICTIONARY_IMPORT_MAX_TSV_ROWS, $limits['max_rows']);
            $this->assertSame(LL_TOOLS_DICTIONARY_IMPORT_MAX_CHUNK_BYTES, $limits['max_chunk_bytes']);
        } finally {
            remove_filter('ll_tools_dictionary_import_resource_limits', $resource_filter);
            @unlink($temp_file);
        }
    }

    public function test_dictionary_tsv_direct_post_fallback_creates_resumable_job_without_importing_synchronously(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $temp_file = tempnam(sys_get_temp_dir(), 'lltf_');
        $this->assertNotFalse($temp_file);
        $this->assertNotFalse(file_put_contents(
            $temp_file,
            "entry\tdefinition\nPalu\tcity\nPalu\tplace\n"
        ));

        $previous_request_method = $_SERVER['REQUEST_METHOD'] ?? null;
        $previous_request = $_REQUEST;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'll_dictionary_import_nonce' => wp_create_nonce('ll_tools_dictionary_import'),
            'll_dictionary_action' => 'import_tsv',
            'll_dictionary_entry_lang' => 'Zazaki',
            'll_dictionary_def_lang' => 'English',
            'll_dictionary_replace_existing_senses' => '1',
        ];
        $_REQUEST = $_POST;
        $_FILES = [
            'll_dictionary_tsv' => [
                'name' => 'fallback.tsv',
                'tmp_name' => $temp_file,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($temp_file),
                'type' => 'text/tab-separated-values',
            ],
        ];

        $output_buffer_level = ob_get_level();
        try {
            ob_start();
            ll_tools_render_dictionary_import_page();
            $html = (string) ob_get_clean();

            $job = ll_tools_dictionary_import_get_running_job();
            $this->assertIsArray($job);
            $this->assertSame('running', $job['status']);
            $this->assertSame(0, ll_tools_dictionary_find_entry_by_title('Palu', 0));
            $this->assertStringContainsString('resumable dictionary import job is ready', $html);

            while ((string) ($job['status'] ?? '') === 'running') {
                $processed_job = ll_tools_dictionary_import_process_job($job);
                $this->assertIsArray($processed_job);
                $job = ll_tools_dictionary_import_save_job((string) $processed_job['id'], $processed_job);
            }
        } finally {
            while (ob_get_level() > $output_buffer_level) {
                ob_end_clean();
            }
            if ($previous_request_method === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $previous_request_method;
            }
            $_REQUEST = $previous_request;
            @unlink($temp_file);
        }

        $this->assertSame('completed', $job['status']);
        $palu_id = ll_tools_dictionary_find_entry_by_title('Palu', 0);
        $this->assertGreaterThan(0, $palu_id);
        $this->assertCount(2, ll_tools_get_dictionary_entry_senses($palu_id));
    }

    public function test_dictionary_import_job_can_skip_backup_snapshot_when_requested(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $job = ll_tools_dictionary_import_create_tsv_job_from_rows([
            [
                'entry' => 'Veng',
                'definition' => 'voice',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
            'skip_backup_snapshot' => true,
        ], 'large-local.tsv');

        $this->assertIsArray($job);
        $this->assertSame('', (string) ($job['backup_snapshot_path'] ?? ''));
        $this->assertStringContainsString('skipped', (string) ($job['backup_snapshot_error'] ?? ''));
        $this->assertSame(0, (int) ($job['backup_entry_count'] ?? -1));

        $processedJob = ll_tools_dictionary_import_process_job($job);
        $this->assertIsArray($processedJob);
        $this->assertSame('completed', $processedJob['status']);
        $this->assertGreaterThan(0, ll_tools_dictionary_find_entry_by_title('Veng', 0));
    }

    public function test_dictionary_snapshot_start_defers_large_backup_to_bounded_cursor_batches(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->seedDictionaryEntriesDirectly(2000, 'Backup Resource Entry');

        $unbounded_queries = 0;
        $query_observer = static function (WP_Query $query) use (&$unbounded_queries): void {
            $post_type = $query->get('post_type');
            if (
                ($post_type === 'll_dictionary_entry' || (is_array($post_type) && in_array('ll_dictionary_entry', $post_type, true)))
                && (int) $query->get('posts_per_page') === -1
            ) {
                $unbounded_queries++;
            }
        };
        $backup_batch_filter = static function (): int {
            return 40;
        };
        add_action('pre_get_posts', $query_observer);
        add_filter('ll_tools_dictionary_import_backup_chunk_size', $backup_batch_filter);

        $job = null;
        try {
            $job = ll_tools_dictionary_import_create_snapshot_job_from_snapshot([
                'sources' => [],
                'entries' => [
                    [
                        'import_key' => 'resource:incoming',
                        'title' => 'Incoming Resource Entry',
                        'status' => 'publish',
                        'translation' => 'incoming',
                        'wordset' => null,
                        'senses' => [],
                    ],
                ],
            ], [
                'snapshot_mode' => 'merge',
            ], 'large-resource.json');

            $this->assertIsArray($job);
            $this->assertSame('running', $job['status']);
            $this->assertSame('backup', $job['phase']);
            $this->assertSame('', (string) ($job['backup_snapshot_path'] ?? ''));
            $this->assertSame(0, (int) ($job['backup_processed_entries'] ?? -1));
            $this->assertSame(0, (int) ($job['current_index'] ?? -1));
            $this->assertSame(0, $unbounded_queries);
            $this->assertSame(0, ll_tools_dictionary_find_entry_by_import_key('resource:incoming'));

            $snapshot = ll_tools_dictionary_import_get_job_snapshot($job);
            $this->assertSame('backup', $snapshot['phase']);
            $this->assertSame('Backing Up', $snapshot['status_label']);

            $job = ll_tools_dictionary_import_process_job($job);
            $this->assertIsArray($job);
            $this->assertSame('backup', $job['phase']);
            $this->assertSame(40, (int) ($job['backup_processed_entries'] ?? 0));
            $this->assertSame(2000, (int) ($job['backup_total_entries'] ?? 0));
            $this->assertGreaterThan(0, (int) ($job['backup_cursor'] ?? 0));
            $this->assertSame(0, (int) ($job['current_index'] ?? -1));
            $this->assertSame(0, $unbounded_queries);
            $this->assertSame(0, ll_tools_dictionary_find_entry_by_import_key('resource:incoming'));
        } finally {
            remove_action('pre_get_posts', $query_observer);
            remove_filter('ll_tools_dictionary_import_backup_chunk_size', $backup_batch_filter);
            if (is_array($job)) {
                ll_tools_dictionary_import_delete_path((string) ($job['backup_snapshot_dir'] ?? ''));
            }
        }
    }

    public function test_dictionary_snapshot_override_cleanup_resumes_in_bounded_batches_and_protects_all_incoming_keys(): void
    {
        global $wpdb;

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $protected_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Protected Resource Entry',
        ]);
        $failed_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Failed Resource Entry',
        ]);
        update_post_meta($protected_id, LL_TOOLS_DICTIONARY_ENTRY_IMPORT_KEY_META_KEY, 'resource:protected');
        update_post_meta($failed_id, LL_TOOLS_DICTIONARY_ENTRY_IMPORT_KEY_META_KEY, 'resource:failed');

        $missing_prefix = 'Cleanup Resource Missing';
        $this->seedDictionaryEntriesDirectly(1000, $missing_prefix);
        $count_missing = static function () use ($wpdb, $missing_prefix): int {
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = %s AND post_title LIKE %s",
                'll_dictionary_entry',
                $wpdb->esc_like($missing_prefix) . '%'
            ));
        };

        $entries = [
            [
                'import_key' => 'resource:protected',
                'title' => 'Protected Resource Entry',
                'status' => 'publish',
                'translation' => 'protected',
                'wordset' => null,
                'senses' => [],
            ],
        ];
        for ($index = 1; $index <= 4; $index++) {
            $entries[] = [
                'import_key' => 'resource:new-' . $index,
                'title' => 'New Resource Entry ' . $index,
                'status' => 'publish',
                'translation' => 'new ' . $index,
                'wordset' => null,
                'senses' => [],
            ];
        }
        $entries[] = [
            'import_key' => 'resource:failed',
            'title' => '',
            'status' => 'publish',
            'translation' => 'must remain protected',
            'wordset' => null,
            'senses' => [],
        ];

        $job = ll_tools_dictionary_import_create_snapshot_job_from_snapshot([
            'sources' => [],
            'entries' => $entries,
        ], [
            'snapshot_mode' => 'override',
            'skip_backup_snapshot' => true,
            'chunk_size' => 5,
            'cleanup_chunk_size' => 75,
        ], 'large-override-resource.json');

        $this->assertIsArray($job);
        $this->assertSame('import', $job['phase']);
        $this->assertSame(1000, $count_missing());

        $job = ll_tools_dictionary_import_process_job($job);
        $this->assertIsArray($job);
        $this->assertSame('import', $job['phase']);
        $this->assertSame(1, (int) ($job['current_index'] ?? 0));
        $this->assertSame(1000, $count_missing());
        $this->assertSame($failed_id, ll_tools_dictionary_find_entry_by_import_key('resource:failed'));

        $job = ll_tools_dictionary_import_process_job($job);
        $this->assertIsArray($job);
        $this->assertSame('cleanup', $job['phase']);
        $this->assertSame(1, (int) ($job['summary']['error_count'] ?? 0));
        $this->assertSame(1000, $count_missing());

        $snapshot = ll_tools_dictionary_import_get_job_snapshot($job);
        $this->assertSame('cleanup', $snapshot['phase']);
        $this->assertSame('Cleaning Up', $snapshot['status_label']);

        $job = ll_tools_dictionary_import_process_job($job);
        $this->assertIsArray($job);
        $this->assertSame('cleanup', $job['phase']);
        $this->assertSame(75, (int) ($job['cleanup_processed_entries'] ?? 0));
        $first_cursor = (int) ($job['cleanup_cursor'] ?? 0);
        $this->assertGreaterThan(0, $first_cursor);
        $this->assertGreaterThan(900, $count_missing());

        $job = ll_tools_dictionary_import_save_job((string) $job['id'], $job);
        $job = ll_tools_dictionary_import_get_job((string) $job['id']);
        $this->assertIsArray($job);
        $job = ll_tools_dictionary_import_process_job($job);
        $this->assertIsArray($job);
        $this->assertSame(150, (int) ($job['cleanup_processed_entries'] ?? 0));
        $this->assertGreaterThan($first_cursor, (int) ($job['cleanup_cursor'] ?? 0));

        while (is_array($job) && (string) ($job['status'] ?? '') === 'running') {
            $job = ll_tools_dictionary_import_process_job($job);
        }

        $this->assertIsArray($job);
        $this->assertSame('completed', $job['status']);
        $this->assertSame('complete', $job['phase']);
        $this->assertSame(1000, (int) ($job['summary']['entries_deleted'] ?? 0));
        $this->assertSame(0, $count_missing());
        $this->assertSame($protected_id, ll_tools_dictionary_find_entry_by_import_key('resource:protected'));
        $this->assertSame($failed_id, ll_tools_dictionary_find_entry_by_import_key('resource:failed'));
    }

    public function test_dictionary_import_save_job_trims_large_tracking_arrays(): void
    {
        $summary = ll_tools_dictionary_import_default_summary(250);
        $summary['entries_created'] = LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS + 12;
        $summary['entry_ids'] = range(1, LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS + 40);
        $summary['errors'] = array_map(
            static fn (int $index): string => 'Import error ' . $index,
            range(1, LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS + 10)
        );
        $summary['error_count'] = count($summary['errors']);

        $saved = ll_tools_dictionary_import_save_job('trim-test-job', [
            'status' => 'running',
            'type' => 'tsv',
            'summary' => $summary,
        ]);

        $this->assertCount(LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS, (array) ($saved['summary']['entry_ids'] ?? []));
        $this->assertCount(LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS, (array) ($saved['summary']['errors'] ?? []));
        $this->assertSame(LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS + 10, (int) ($saved['summary']['error_count'] ?? 0));

        $summary_html = ll_tools_get_dictionary_import_summary_html((array) ($saved['summary'] ?? []), 'Trimmed');
        $this->assertStringContainsString(
            (string) (LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ENTRY_IDS + 12) . ' dictionary entries were touched.',
            $summary_html
        );
        $this->assertStringContainsString(
            (string) (LL_TOOLS_DICTIONARY_IMPORT_MAX_TRACKED_ERRORS + 2) . ' more errors not shown.',
            $summary_html
        );
    }

    public function test_dictionary_import_job_lock_blocks_parallel_processing_until_released(): void
    {
        $this->assertTrue(ll_tools_dictionary_import_acquire_job_lock('lock-test-job'));
        $this->assertFalse(ll_tools_dictionary_import_acquire_job_lock('lock-test-job'));

        ll_tools_dictionary_import_release_job_lock('lock-test-job');

        $this->assertTrue(ll_tools_dictionary_import_acquire_job_lock('lock-test-job'));
        ll_tools_dictionary_import_release_job_lock('lock-test-job');
    }

    public function test_dictionary_job_start_serializes_uploads_and_only_publishes_confirmed_checkpoints(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'll-start-');
        $this->assertNotFalse($file);
        file_put_contents($file, "entry\tdefinition\nAva\twater\n");
        $files = $_FILES;
        $_FILES['ll_dictionary_tsv'] = ['tmp_name' => $file, 'name' => 'fixture.tsv'];
        $busy = null;
        $rejected_id = '';
        $veto = false;
        $options = ['skip_backup_snapshot' => true];
        $interleave = function ($new, $option, $old) use (&$busy, &$veto, &$rejected_id, $options) {
            if (!str_starts_with($option, LL_TOOLS_DICTIONARY_IMPORT_JOB_OPTION_PREFIX) || !isset($new['id'])) {
                return $new;
            }
            if ($veto) {
                $rejected_id = $new['id'];
                return $old;
            }
            $this->assertSame('', ll_tools_dictionary_import_get_active_job_id());
            $busy = ll_tools_dictionary_import_start_job('import_tsv', $options);
            return $new;
        };
        add_filter('pre_update_option', $interleave, 10, 3);
        try {
            $job = ll_tools_dictionary_import_start_job('import_tsv', $options);
            $this->assertIsArray($job);
            $this->assertWPError($busy);
            $this->assertSame('ll_tools_mutation_job_locked', $busy->get_error_code());
            $this->assertArrayNotHasKey('start_lease', $job['options']);
            $this->assertSame($job['id'], ll_tools_dictionary_import_get_active_job_id());
            $existing = ll_tools_dictionary_import_start_job('import_tsv', $options);
            $this->assertSame($job['id'], $existing->get_error_data()['running']['id']);
            remove_filter('pre_update_option', $interleave);
            $this->assertSame('completed', ll_tools_dictionary_import_advance_job($job['id'])['status']);

            $veto = true;
            add_filter('pre_update_option', $interleave, 10, 3);
            $failed = ll_tools_dictionary_import_start_job('import_tsv', $options);
            $this->assertWPError($failed);
            $this->assertNotSame('', $rejected_id);
            $this->assertSame('', ll_tools_dictionary_import_get_active_job_id());
            $this->assertNull(ll_tools_dictionary_import_get_running_job());
            $this->assertDirectoryDoesNotExist(ll_tools_dictionary_import_get_job_dir($rejected_id));
        } finally {
            $_FILES = $files;
            remove_filter('pre_update_option', $interleave);
            @unlink($file);
        }
    }

    public function test_dictionary_worker_observes_the_stored_job_after_claiming_ownership(): void
    {
        $id = 'worker-reads-checkpoint';
        $directory = ll_tools_dictionary_import_get_job_dir(wp_generate_uuid4());
        $this->assertTrue(wp_mkdir_p($directory));
        $this->assertSame(2, file_put_contents($directory . '/batch.json', '[]'));
        $old = ll_tools_dictionary_import_save_job($id, [
            'type' => 'tsv', 'status' => 'running', 'job_dir' => $directory,
            'chunk_files' => ['batch.json'], 'total_chunks' => 1, 'current_index' => 0,
        ]);
        $latest = ll_tools_dictionary_import_advance_job($id);
        $this->assertIsArray($latest);
        $this->assertSame('completed', $latest['status']);
        $this->assertSame(1, $latest['current_index']);
        $this->assertDirectoryDoesNotExist($directory);
        wp_cache_set(ll_tools_dictionary_import_get_job_option_key($id), $old, 'options');

        $this->assertSame($latest, ll_tools_dictionary_import_advance_job($id));
        $this->assertSame($latest, ll_tools_mutation_job_read_option(ll_tools_dictionary_import_get_job_option_key($id)));
    }

    public function test_dictionary_worker_keeps_ownership_through_completed_checkpoint_and_blocks_replay(): void
    {
        $id = 'worker-save-failure';
        $option = ll_tools_dictionary_import_get_job_option_key($id);
        $directory = ll_tools_dictionary_import_get_job_dir(wp_generate_uuid4());
        $this->assertTrue(wp_mkdir_p($directory));
        $chunk = $directory . '/batch.json';
        $this->assertSame(2, file_put_contents($chunk, '[]'));
        ll_tools_dictionary_import_save_job($id, [
            'type' => 'tsv', 'status' => 'running', 'job_dir' => $directory,
            'chunk_files' => ['batch.json'], 'total_chunks' => 1, 'current_index' => 0,
        ]);
        ll_tools_dictionary_import_set_active_job_id($id);
        $finalWrites = 0;
        $reject = function ($new, $old) use ($id, $chunk, &$finalWrites) {
            if (($new['status'] ?? '') !== 'completed') {
                return $new;
            }
            $finalWrites++;
            $this->assertFileExists($chunk);
            $this->assertSame($id, ll_tools_dictionary_import_get_active_job_id());
            $this->assertFalse(ll_tools_dictionary_import_acquire_job_lock($id));
            return $old;
        };
        add_filter("pre_update_option_{$option}", $reject, 10, 2);
        try {
            $failed = ll_tools_dictionary_import_advance_job($id);
        } finally {
            remove_filter("pre_update_option_{$option}", $reject);
        }
        $this->assertWPError($failed);
        $this->assertSame(1, $finalWrites);
        $this->assertNotEmpty(ll_tools_mutation_job_read_option($option)['pending_step']);
        ll_tools_dictionary_import_set_active_job_id('newer-job');
        $retry = ll_tools_dictionary_import_advance_job($id);
        $this->assertWPError($retry);
        $this->assertSame('ll_tools_mutation_job_recovery_required', $retry->get_error_code());
        $this->assertSame('failed', ll_tools_mutation_job_read_option($option)['status']);
        $this->assertFileExists($chunk);
        $this->assertSame('newer-job', ll_tools_dictionary_import_get_active_job_id());
    }

    public function test_dictionary_import_recovers_orphaned_running_job_when_active_pointer_is_missing(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $job = ll_tools_dictionary_import_create_tsv_job_from_rows([
            [
                'entry' => 'Hew',
                'definition' => 'cloud',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ], 'orphaned.tsv');

        $this->assertIsArray($job);
        $job_id = (string) ($job['id'] ?? '');
        $this->assertNotSame('', $job_id);

        ll_tools_dictionary_import_clear_active_job_id($job_id);
        delete_user_meta($admin_id, LL_TOOLS_DICTIONARY_IMPORT_LAST_JOB_META_KEY);

        $recovered_job = ll_tools_dictionary_import_get_relevant_job();

        $this->assertIsArray($recovered_job);
        $this->assertSame($job_id, (string) ($recovered_job['id'] ?? ''));
        $this->assertSame($job_id, ll_tools_dictionary_import_get_active_job_id());
        $this->assertSame($job_id, ll_tools_dictionary_import_get_last_job_id($admin_id));
    }

    public function test_dictionary_tsv_parser_handles_bom_before_quoted_fields(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'lltd_');
        $this->assertNotFalse($file);
        try {
            file_put_contents($file, "\xEF\xBB\xBF\"entry\"\tdefinition\r\nAva\twater\r\n");
            $rows = ll_tools_dictionary_parse_tsv_file($file);
            $this->assertSame([['entry' => 'Ava', 'definition' => 'water']], $rows);

            file_put_contents($file, "\xEF\xBB\xBF\"Ava\"\twater\n");
            $rows = ll_tools_dictionary_parse_tsv_file($file);
            $this->assertSame('Ava', $rows[0]['entry']);
        } finally {
            unlink($file);
        }
    }

    public function test_header_tsv_import_supports_multilingual_gloss_columns(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $wordset = wp_insert_term('DEZD Wordset', 'wordset', ['slug' => 'dezd-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $temp_file = tempnam(sys_get_temp_dir(), 'lltd_');
        $this->assertNotFalse($temp_file);

        $tsv = implode("\n", [
            "entry\tdefinition\tgender_number\tentry_type\tparent\tneeds_review\tpage_number\tsource_dictionary\tsource_row_idx\traw_headword\ttitle_keys\tdefinition_full_tr\tdefinition_full_de\tdefinition_full_en",
            "Ava\tsu | Wasser | water\t\tnoun\t\t0\t6\tDEZD\t42\tava\tava|aw\tsu\tWasser\twater",
            "Ava rê\tsu phrase\t\tnoun\t\t0\t7\tDEZD\t43\tava rê\tava-re\tsulu ifade\tWasserphrase\twater phrase",
        ]);
        $this->assertNotFalse(file_put_contents($temp_file, $tsv));

        try {
            $rows = ll_tools_dictionary_parse_tsv_file($temp_file);
            $this->assertIsArray($rows);
            $this->assertSame('Wasser', $rows[0]['definition_full_de'] ?? '');

            $summary = ll_tools_dictionary_import_rows($rows, [
                'wordset_id' => $wordset_id,
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ]);
        } finally {
            @unlink($temp_file);
        }

        $this->assertSame(2, (int) ($summary['entries_created'] ?? 0));

        $entry_id = ll_tools_dictionary_find_entry_by_title('Ava', $wordset_id);
        $this->assertGreaterThan(0, $entry_id);

        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        $this->assertCount(1, $senses);
        $this->assertSame('water', $senses[0]['definition']);
        $this->assertSame([
            'tr' => 'su',
            'de' => 'Wasser',
            'en' => 'water',
        ], $senses[0]['translations']);
        $this->assertSame('water', ll_tools_get_dictionary_entry_translation($entry_id));

        $this->assertSame('Wasser', ll_tools_dictionary_lookup_best('Ava', 'Zazaki', 'German', false));
        $this->assertSame('Ava', ll_tools_dictionary_lookup_best('water', 'English', 'Zazaki', true));
        $this->assertSame('Ava', ll_tools_dictionary_lookup_best('Wasser', 'German', 'Zazaki', true));

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Ava',
        ]);
        update_post_meta($word_id, 'word_translation', 'water');
        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);
        $link_result = ll_tools_assign_dictionary_entry_to_word($word_id, $entry_id, '');
        $this->assertIsArray($link_result);
        $this->assertSame($entry_id, ll_tools_get_word_dictionary_entry_id($word_id));
        $this->assertContains($word_id, ll_tools_get_dictionary_entry_word_ids($entry_id, -1));

        $_COOKIE[LL_TOOLS_I18N_COOKIE] = 'de_DE';

        $_GET = [
            'll_dictionary_q' => 'Ava',
        ];

        $html = do_shortcode(sprintf('[ll_dictionary wordset="%d"]', $wordset_id));
        $this->assertStringContainsString('Wasser', $html);
        $this->assertStringContainsString('water', $html);
        $this->assertStringContainsString('su', $html);
        $this->assertStringContainsString('ll_dictionary_entry=' . $entry_id, $html);

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
        ];

        $detail_html = do_shortcode(sprintf('[ll_dictionary wordset="%d"]', $wordset_id));
        $this->assertStringContainsString('Back to dictionary', $detail_html);
        $this->assertStringContainsString('Definitions', $detail_html);
        $this->assertStringContainsString('Related Entries', $detail_html);
        $this->assertStringContainsString('Ava rê', $detail_html);
        $this->assertStringNotContainsString('ll-dictionary__detail-summary', $detail_html);
        $this->assertSame(1, substr_count($detail_html, 'll-dictionary__translation-label">DE<'));
        $this->assertSame(1, substr_count($detail_html, 'll-dictionary__translation-label">EN<'));
        $this->assertSame(1, substr_count($detail_html, 'll-dictionary__translation-label">TR<'));

        $de_position = strpos($detail_html, '>DE<');
        $en_position = strpos($detail_html, '>EN<');
        $tr_position = strpos($detail_html, '>TR<');
        $this->assertIsInt($de_position);
        $this->assertIsInt($en_position);
        $this->assertIsInt($tr_position);
        $this->assertLessThan($en_position, $de_position);
        $this->assertLessThan($tr_position, $de_position);
    }

    public function test_header_tsv_import_supports_short_gloss_column_names(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $wordset = wp_insert_term('Harun Gloss Wordset', 'wordset', ['slug' => 'harun-gloss-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $temp_file = tempnam(sys_get_temp_dir(), 'lltd_');
        $this->assertNotFalse($temp_file);

        $tsv = implode("\n", [
            "entry\tdefinition\tentry_type\tdefinition_tr\tgloss_de\ttranslation_en",
            "Ruec\t\tnoun\tgüneş\tSonne\tsun",
        ]);
        $this->assertNotFalse(file_put_contents($temp_file, $tsv));

        try {
            $rows = ll_tools_dictionary_parse_tsv_file($temp_file);
            $this->assertIsArray($rows);

            $summary = ll_tools_dictionary_import_rows($rows, [
                'wordset_id' => $wordset_id,
                'entry_lang' => 'Zazaki',
                'def_lang' => 'Turkish',
            ]);
        } finally {
            @unlink($temp_file);
        }

        $this->assertSame(1, (int) ($summary['entries_created'] ?? 0));

        $entry_id = ll_tools_dictionary_find_entry_by_title('Ruec', $wordset_id);
        $this->assertGreaterThan(0, $entry_id);

        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        $this->assertCount(1, $senses);
        $this->assertSame('güneş', $senses[0]['definition']);
        $this->assertSame('tr', ll_tools_dictionary_normalize_language_key((string) $senses[0]['def_lang']));
        $this->assertSame([
            'tr' => 'güneş',
            'de' => 'Sonne',
            'en' => 'sun',
        ], $senses[0]['translations']);
        $this->assertSame('güneş', ll_tools_get_dictionary_entry_translation($entry_id));

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
        ];

        $detail_html = do_shortcode(sprintf('[ll_dictionary wordset="%d"]', $wordset_id));
        $this->assertStringContainsString('Definitions', $detail_html);
        $this->assertGreaterThanOrEqual(1, substr_count($detail_html, 'güneş'));
        $this->assertStringContainsString('>TR<', $detail_html);
    }

    public function test_dictionary_entry_translation_ai_flag_imports_renders_and_round_trips_in_snapshots(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $wordset = wp_insert_term('AI Translation Wordset', 'wordset', ['slug' => 'ai-translation-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Roc',
                'definition' => 'sun',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
                'translation_is_ai' => 'yes',
            ],
        ], [
            'wordset_id' => $wordset_id,
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertSame(1, (int) ($summary['entries_created'] ?? 0));

        $entry_id = ll_tools_dictionary_find_entry_by_title('Roc', $wordset_id);
        $this->assertGreaterThan(0, $entry_id);
        $this->assertSame('sun', ll_tools_get_dictionary_entry_translation($entry_id));
        $this->assertTrue(ll_tools_dictionary_entry_translation_is_ai($entry_id));

        $entry_data = ll_tools_dictionary_get_entry_data($entry_id);
        $this->assertTrue((bool) ($entry_data['translation_is_ai'] ?? false));

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
        ];
        $detail_html = do_shortcode(sprintf('[ll_dictionary wordset="%d"]', $wordset_id));
        $this->assertStringContainsString('ll-dictionary__translation-ai', $detail_html);
        $this->assertStringContainsString('AI translation', $detail_html);

        $snapshot = ll_tools_dictionary_build_entry_snapshot($entry_id);
        $this->assertTrue((bool) ($snapshot['translation_is_ai'] ?? false));

        $snapshot['translation_is_ai'] = false;
        $snapshot['translation'] = 'sun reviewed';
        $snapshot['senses'][0]['definition'] = 'sun reviewed';
        $snapshot_result = ll_tools_dictionary_upsert_entry_from_snapshot($snapshot);
        $this->assertIsArray($snapshot_result);
        $this->assertSame($entry_id, (int) ($snapshot_result['entry_id'] ?? 0));
        $this->assertFalse(ll_tools_dictionary_entry_translation_is_ai($entry_id));
        $this->assertSame('sun reviewed', ll_tools_get_dictionary_entry_translation($entry_id));
    }

    public function test_flex_style_tsv_import_preserves_examples_and_source_metadata(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $wordset = wp_insert_term('FLEx Import Wordset', 'wordset', ['slug' => 'flex-import-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $temp_file = tempnam(sys_get_temp_dir(), 'lltf_');
        $this->assertNotFalse($temp_file);

        $tsv = implode("\n", [
            "entry_guid\tsense_guid\tsense_index\theadword_zza\tall_forms_zza\tpart_of_speech_abbr_tr\tgloss_tr\treversal_tr\texamples_zza\texample_translations_tr\tsemantic_domains\tsource_id\tsource_dictionary\tsource_entry\tsource_attribution_text\tsource_default_dialects\tmorph_type\thomograph_number",
            "entry-guid-1\tsense-guid-1\t1\tViri\tViri || Vire\tis.d. || n.f\tlonging\tmemory\tThis is a sample sentence.\tBu ornek bir cumledir.\t3.4.2: Feelings\thayig-werner\tHayıg/Werner\trh\tProvided with permission for publication.\tÇermik\tstem\t0",
        ]);
        $this->assertNotFalse(file_put_contents($temp_file, $tsv));

        try {
            $rows = ll_tools_dictionary_parse_tsv_file($temp_file);
            $this->assertIsArray($rows);
            $this->assertSame('Viri', $rows[0]['headword_zza'] ?? '');

            $summary = ll_tools_dictionary_import_rows($rows, [
                'wordset_id' => $wordset_id,
                'entry_lang' => 'Zazaki',
                'def_lang' => 'Turkish',
            ]);
        } finally {
            @unlink($temp_file);
        }

        $this->assertSame(1, (int) ($summary['entries_created'] ?? 0));
        $this->assertSame(1, (int) ($summary['sources_updated'] ?? 0));

        $source_registry = ll_tools_get_dictionary_source_registry();
        $this->assertArrayHasKey('hayig-werner', $source_registry);
        $this->assertSame('Provided with permission for publication.', $source_registry['hayig-werner']['attribution_text']);
        $this->assertSame(['Çermik'], $source_registry['hayig-werner']['default_dialects']);

        $entry_id = ll_tools_dictionary_find_entry_by_title('Viri', $wordset_id);
        $this->assertGreaterThan(0, $entry_id);
        $this->assertSame('noun', (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_POS_META_KEY, true));

        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        $this->assertCount(1, $senses);
        $this->assertSame('longing', $senses[0]['definition']);
        $this->assertSame(['tr' => 'longing'], $senses[0]['translations']);
        $this->assertSame(['Viri', 'Vire'], $senses[0]['headword_forms']);
        $this->assertSame(['memory'], $senses[0]['reversal_terms']);
        $this->assertSame(['This is a sample sentence.'], $senses[0]['examples']);
        $this->assertSame(['Bu ornek bir cumledir.'], $senses[0]['example_translations']);
        $this->assertSame(['3.4.2: Feelings'], $senses[0]['semantic_domains']);
        $this->assertSame('rh', $senses[0]['source_entry']);
        $this->assertSame('entry-guid-1:sense-guid-1', $senses[0]['source_row_idx']);

        $search_index = (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SEARCH_INDEX_META_KEY, true);
        $this->assertStringNotContainsString('sample sentence', $search_index);
        $this->assertStringContainsString('feelings', $search_index);

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
        ];

        $detail_html = do_shortcode(sprintf('[ll_dictionary wordset="%d"]', $wordset_id));
        $this->assertStringContainsString('Examples', $detail_html);
        $this->assertStringContainsString('This is a sample sentence.', $detail_html);
        $this->assertStringContainsString('Bu ornek bir cumledir.', $detail_html);
        $this->assertStringContainsString('Hayıg/Werner', $detail_html);
    }

    public function test_import_strips_visible_provenance_prefixes_from_glosses(): void
    {
        $prepared = ll_tools_dictionary_prepare_import_row([
            'entry' => 'Zur',
            'definition' => 'harun@p399: zuma || dezd: zurna',
            'translation_en' => 'harun@p399: shawm || dezd: oboe',
            'source_id' => 'harun | dezd',
            'source_dictionary' => 'Palu - Bingöl Harun Turgut | DEZD - Kirmancki Dictionary',
            'source_row_idx' => 'harun:harun_p399_b0034:entry | dezd:dezd:19662:zurna',
            'entry_lang' => 'Zazaki',
            'def_lang' => 'Turkish',
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'Turkish',
        ]);

        $this->assertSame('Zur', $prepared['entry']);
        $this->assertSame('zuma; zurna', $prepared['definition']);
        $this->assertSame([
            'en' => 'shawm; oboe',
            'tr' => 'zuma; zurna',
        ], $prepared['translations']);
    }

    public function test_dictionary_search_prioritizes_exact_aliases_and_hides_duplicate_entry_type_badges(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $exact_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Roj, Ruec',
                'definition' => 'sun',
                'entry_type' => 'noun',
                'raw_headword' => 'ruec',
                'title_keys' => 'ruec|roj',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $prefix_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Ruecarek',
                'definition' => 'sunlight',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $contains_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Mij û ruec',
                'definition' => 'moon and sun',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertIsArray($exact_result);
        $this->assertIsArray($prefix_result);
        $this->assertIsArray($contains_result);

        $query = ll_tools_dictionary_query_entries([
            'search' => 'ruec',
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 1,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);

        $titles = array_values(array_map(static function (array $item): string {
            return (string) ($item['title'] ?? '');
        }, (array) ($query['items'] ?? [])));

        $this->assertSame('Roj, Ruec', $titles[0] ?? '');

        $entry_id = (int) ($exact_result['entry_id'] ?? 0);
        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
        ];

        $detail_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('ll-dictionary__badge--pos', $detail_html);
        $this->assertStringNotContainsString('ll-dictionary__badge--type', $detail_html);
    }

    public function test_dictionary_search_results_clamp_long_summaries_with_expand_toggle(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $long_definition = 'The way of God, the way of truth, authentic faith of the Alevi Zonê Ma/Kirmancki speakers. '
            . 'A religion that follows the Alevi Four Gates and Forty Level Doctrine. '
            . 'Within this gradual development, the human being can move from ham to insan-i kamil. '
            . 'A humanistic, nature-loving religious community with shared social ethics and mutual aid.';

        $result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Raa haqi',
                'definition' => $long_definition,
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $this->assertIsArray($result);

        $_GET = [
            'll_dictionary_q' => 'Raa',
        ];

        $html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('Show more', $html);
        $this->assertStringContainsString('data-ll-dictionary-text-block', $html);
        $this->assertStringContainsString('Raa haqi', $html);
    }

    public function test_dictionary_scan_glossary_is_bound_to_a_registered_source_and_public_page(): void
    {
        $page = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish']);
        $args = ['source' => 'test-glossary', 'edition' => 'v1', 'dictionary' => $page, 'lang' => 'tr'];
        $before = ll_tools_get_dictionary_source_registry();
        $this->assertSame('', ll_tools_source_glossary_shortcode($args));
        try {
            ll_tools_update_dictionary_source_registry($before + ['test-glossary' => ['label' => 'A glossary']]);
            $html = do_shortcode('[ll_source_glossary source="test-glossary" edition="v1" dictionary="' . $page . '" lang="tr"]');
            $this->assertStringContainsString('ll-source-glossaries/test-glossary/v1/', $html);
            $this->assertStringContainsString('ll_dictionary_source=test-glossary', $html);
            $this->assertStringContainsString('data-lang="tr"', $html);
            $this->assertSame('', ll_tools_source_glossary_shortcode(['edition' => '../x'] + $args));
            wp_update_post(['ID' => $page, 'post_status' => 'draft']);
            $this->assertSame('', ll_tools_source_glossary_shortcode($args));
        } finally {
            ll_tools_update_dictionary_source_registry($before);
        }
    }

    public function test_dictionary_scan_paths_are_optional_and_uploads_relative(): void
    {
        foreach (['30.png', 'scans/abc-123.JPG', 'scans/v1/A_1.jpeg', 'scans/v1/B199-01.webp'] as $valid) {
            $this->assertSame($valid, ll_tools_dictionary_sanitize_sense(['source_scan' => $valid])['source_scan']);
        }
        foreach (['', [], '/30.png', '//example.org/1.png', 'https://example.org/1.png', 'a/../1.jpg',
            'a\\1.png', 'a/%2e%2e/1.png', 'a%2fb.png', 'a.svg', 'a.png?x', "a.png\n", 'x"y.png'] as $invalid) {
            $this->assertArrayNotHasKey('source_scan', ll_tools_dictionary_sanitize_sense(['source_scan' => $invalid]));
            $this->assertSame('', ll_tools_dictionary_render_source_scan(['source_scan' => $invalid], 0, []));
        }

        $row = ['source_id' => 'lerch-1858', 'source_row_idx' => '317', 'raw_headword' => 'doγán'];
        $merged = ll_tools_dictionary_merge_senses([$row], [$row + ['source_scan' => 'v1/317.png']]);
        $merged = ll_tools_dictionary_merge_senses($merged, [$row + ['source_scan' => 'v2/317.png'], $row]);
        $this->assertCount(1, $merged);
        $this->assertSame('v2/317.png', $merged[0]['source_scan']);
    }

    public function test_dictionary_scan_follows_its_sense_through_search_filters_and_edits(): void
    {
        $path = 'll-source-glossaries/lerch-1858/v1/317.png';
        $row = ll_tools_dictionary_prepare_import_row([
            'entry' => 'doğan', 'entry_lang' => 'zza', 'raw_headword' => 'doγán',
            'source_id' => 'lerch-1858', 'source_dictionary' => 'Peter Lerch (1858)',
            'source_row_idx' => '317', 'source_scan' => $path, 'page_number' => '202',
            'def_lang' => 'tr', 'definition_tr' => 'doğan', 'definition_en' => 'falcon',
        ]);
        $result = ll_tools_dictionary_upsert_entry_from_rows([$row], ['skip_entry_lookup' => true]);
        $this->assertIsArray($result);
        $entry_id = (int) $result['entry_id'];
        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        $this->assertSame($path, $senses[0]['source_scan']);
        $this->assertSame('317', $senses[0]['source_row_idx']);
        $this->assertSame('doğan', get_the_title($entry_id));
        $rows = ll_tools_dictionary_build_lookup_rows_for_entry($entry_id);
        $headwords = array_filter($rows, static fn($item) => $item['lookup_kind'] === 'headword');
        $this->assertContains('doγán', array_column($headwords, 'lookup_value'));
        $this->assertContains('doğan', array_column($headwords, 'lookup_value'));
        $this->assertStringNotContainsString($path, wp_json_encode($rows, JSON_UNESCAPED_SLASHES));

        $base = 'https://example.org/sozluk/';
        $html = ll_tools_dictionary_render_detail_view($entry_id, $base, ['en']);
        $this->assertSame(1, substr_count($html, '<figure '));
        $this->assertStringContainsString('Peter Lerch (1858) · Page 202', $html);
        $this->assertStringContainsString('lang="zza">doγán</span>', $html);
        $this->assertStringContainsString('lang="en">falcon</span>', $html);
        $this->assertStringContainsString('href="' . trailingslashit(wp_get_upload_dir()['baseurl']) . $path . '"', $html);

        $senses[0]['translations']['en'] = 'a falcon';
        $senses[] = array_merge($senses[0], [
            'source_row_idx' => 'B202-01', 'source_scan' => 'scans/B202-01.webp',
            'raw_headword' => 'doγā́n', 'translations' => ['en' => 'a second sense'],
        ]);
        $senses[] = ['source_id' => 'dezd', 'source_dictionary' => 'DEZD', 'definition' => 'modern gloss'];
        $this->assertTrue(ll_tools_dictionary_persist_entry_senses($entry_id, $senses, ['en']));
        add_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        try {
            $mixed = ll_tools_dictionary_render_detail_view($entry_id, $base, ['en']);
            $this->assertStringContainsString('data-ll-zza>doğan</span>', $mixed);
            $this->assertSame(2, substr_count($mixed, '<figure '));
            $this->assertStringContainsString('lang="en">a falcon</span>', $mixed);
            $this->assertStringContainsString('lang="zza">doγā́n</span>', $mixed);
            $this->assertStringContainsString('scans/B202-01.webp', $mixed);
            $this->assertStringNotContainsString('data-ll-zza>doγ', $mixed);
            $modern = ll_tools_dictionary_render_detail_view($entry_id, $base, ['en'], ['dezd']);
            $this->assertStringContainsString('modern gloss', $modern);
            $this->assertStringNotContainsString('<figure ', $modern);
            $this->assertStringNotContainsString('doγán', $modern);
            $historic = ll_tools_dictionary_render_detail_view($entry_id, $base, ['tr'], ['lerch-1858']);
            $this->assertSame(2, substr_count($historic, '<figure '));
            $this->assertStringContainsString('lang="tr">doğan</span>', $historic);
            $this->assertStringNotContainsString('modern gloss', $historic);
        } finally {
            remove_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        }
    }

    public function test_dictionary_sources_apply_defaults_and_render_attribution_filters(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        ll_tools_update_dictionary_source_registry([
            [
                'id' => 'dezd',
                'label' => 'DEZD',
                'attribution_text' => 'Used with permission from the DEZD glossary.',
                'attribution_url' => 'https://example.com/dezd-license',
                'default_dialects' => [],
            ],
            [
                'id' => 'harun-turgut',
                'label' => 'Harun Turgut',
                'attribution_text' => 'Used with permission from Harun Turgut.',
                'attribution_url' => 'https://example.com/harun-license',
                'default_dialects' => ['Palu - Bingöl'],
            ],
        ]);

        $summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Dar',
                'definition' => 'tree',
                'entry_type' => 'noun',
                'source_dictionary' => 'Harun Turgut',
                'page_number' => '400',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Dar',
                'definition' => 'tree trunk',
                'entry_type' => 'noun',
                'source_dictionary' => 'DEZD',
                'dialects' => 'Siverek',
                'page_number' => '52',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Av',
                'definition' => 'water',
                'entry_type' => 'noun',
                'source_dictionary' => 'DEZD',
                'dialects' => 'Siverek',
                'page_number' => '53',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Zel',
                'definition' => 'grass',
                'entry_type' => 'noun',
                'source_id' => 'dezd-kirmancki-dictionary',
                'source_dictionary' => 'DEZD - Kirmancki Dictionary',
                'dialects' => 'Siverek',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Roj',
                'definition' => 'sun',
                'entry_type' => 'noun',
                'source_id' => 'palu-bingol-harun-turgut',
                'source_dictionary' => 'Palu - Bingöl Harun Turgut',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Miv',
                'definition' => 'fruit',
                'entry_type' => 'noun',
                'source_id' => 'other-dictionary',
                'source_dictionary' => 'Other Dictionary',
                'source_attribution_text' => 'Other test source.',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertSame(5, (int) ($summary['entries_created'] ?? 0));
        $this->prepareBrowseLookup();

        $entry_id = ll_tools_dictionary_find_entry_by_title('Dar', 0);
        $this->assertGreaterThan(0, $entry_id);

        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        $this->assertCount(2, $senses);
        $source_ids = array_values(array_filter(array_map(static function (array $sense): string {
            return (string) ($sense['source_id'] ?? '');
        }, $senses)));
        $this->assertContains('dezd', $source_ids);
        $this->assertContains('harun-turgut', $source_ids);

        $dialects = ll_tools_dictionary_collect_dialects($senses);
        $this->assertContains('Palu - Bingöl', $dialects);
        $this->assertContains('Siverek', $dialects);

        $find_item = static function (array $query, string $title): array {
            foreach ((array) ($query['items'] ?? []) as $item) {
                if (is_array($item) && (string) ($item['title'] ?? '') === $title) {
                    return $item;
                }
            }

            return [];
        };
        $source_labels = static function (array $item): array {
            return array_values(array_map(static function (array $source): string {
                return (string) ($source['label'] ?? '');
            }, array_values(array_filter((array) ($item['sources'] ?? []), 'is_array'))));
        };

        $harun_query = ll_tools_dictionary_query_entries([
            'source_ids' => ['harun-turgut'],
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 3,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $harun_dar = $find_item($harun_query, 'Dar');
        $this->assertNotEmpty($harun_dar);
        $this->assertSame('tree', (string) ($harun_dar['translation'] ?? ''));
        $this->assertSame(['Harun Turgut'], $source_labels($harun_dar));
        $this->assertStringNotContainsString('tree trunk', (string) wp_json_encode($harun_dar));

        $dezd_query = ll_tools_dictionary_query_entries([
            'source_ids' => ['dezd'],
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 3,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $dezd_dar = $find_item($dezd_query, 'Dar');
        $this->assertNotEmpty($dezd_dar);
        $this->assertSame('tree trunk', (string) ($dezd_dar['translation'] ?? ''));
        $this->assertSame(['DEZD'], $source_labels($dezd_dar));
        $this->assertStringNotContainsString('"tree"', (string) wp_json_encode($dezd_dar));

        $multi_query = ll_tools_dictionary_query_entries([
            'source_ids' => ['harun-turgut', 'dezd'],
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 3,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);
        $multi_dar = $find_item($multi_query, 'Dar');
        $this->assertNotEmpty($multi_dar);
        $this->assertStringContainsString('tree', (string) wp_json_encode($multi_dar));
        $this->assertStringContainsString('tree trunk', (string) wp_json_encode($multi_dar));

        $_GET = [
            'll_dictionary_source' => 'harun-turgut',
        ];

        $filtered_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('name="ll_dictionary_source[]"', $filtered_html);
        $this->assertStringNotContainsString('name="ll_dictionary_dialect"', $filtered_html);
        $this->assertStringContainsString('Source dictionaries', $filtered_html);
        $this->assertStringContainsString('Dialect not marked', $filtered_html);
        $this->assertStringContainsString('Palu - Bing', $filtered_html);
        $this->assertStringContainsString('Dar', $filtered_html);
        $this->assertStringContainsString('sun', $filtered_html);
        $this->assertStringNotContainsString('tree trunk', $filtered_html);
        $this->assertStringNotContainsString('water', $filtered_html);
        $this->assertStringNotContainsString('grass', $filtered_html);
        $this->assertStringContainsString('Harun Turgut', $filtered_html);
        $this->assertStringContainsString('ll_dictionary_source=harun-turgut', $filtered_html);
        $this->assertStringContainsString('ll-dictionary__badge--external', $filtered_html);
        $this->assertStringContainsString('aria-label="Open source page for Harun Turgut"', $filtered_html);

        $_GET = [
            'll_dictionary_source' => 'dezd',
        ];

        $dezd_filtered_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('tree trunk', $dezd_filtered_html);
        $this->assertStringContainsString('water', $dezd_filtered_html);
        $this->assertStringContainsString('grass', $dezd_filtered_html);
        $this->assertStringNotContainsString('sun', $dezd_filtered_html);

        $_GET = [
            'll_dictionary_source' => ['harun-turgut', 'dezd'],
        ];

        $multi_filtered_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('Dar', $multi_filtered_html);
        $this->assertStringContainsString('water', $multi_filtered_html);
        $this->assertStringContainsString('grass', $multi_filtered_html);
        $this->assertStringContainsString('sun', $multi_filtered_html);
        $this->assertStringNotContainsString('fruit', $multi_filtered_html);

        $source_filter_url = ll_tools_dictionary_build_url('https://example.com/sozluk/', [
            'll_dictionary_source' => ['harun-turgut', 'dezd'],
        ]);
        $this->assertStringContainsString('ll_dictionary_source=harun-turgut_dezd', $source_filter_url);

        $_GET = [
            'll_dictionary_source' => 'harun-turgut_dezd',
        ];

        $canonical_filtered_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('Dar', $canonical_filtered_html);
        $this->assertStringContainsString('water', $canonical_filtered_html);
        $this->assertStringContainsString('grass', $canonical_filtered_html);
        $this->assertStringContainsString('sun', $canonical_filtered_html);
        $this->assertStringNotContainsString('fruit', $canonical_filtered_html);

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
            'll_dictionary_source' => 'harun-turgut',
        ];

        $harun_detail_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('tree', $harun_detail_html);
        $this->assertStringContainsString('Harun Turgut', $harun_detail_html);
        $this->assertStringContainsString('https://example.com/harun-license', $harun_detail_html);
        $this->assertStringNotContainsString('tree trunk', $harun_detail_html);
        $this->assertStringNotContainsString('DEZD', $harun_detail_html);
        $this->assertStringNotContainsString('https://example.com/dezd-license', $harun_detail_html);
        $this->assertStringNotContainsString('Siverek', $harun_detail_html);

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
            'll_dictionary_source' => 'dezd',
        ];

        $dezd_detail_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('tree trunk', $dezd_detail_html);
        $this->assertStringContainsString('DEZD', $dezd_detail_html);
        $this->assertStringContainsString('https://example.com/dezd-license', $dezd_detail_html);
        $this->assertStringContainsString('Siverek', $dezd_detail_html);
        $this->assertStringNotContainsString('Harun Turgut', $dezd_detail_html);
        $this->assertStringNotContainsString('https://example.com/harun-license', $dezd_detail_html);

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
        ];

        $detail_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('DEZD', $detail_html);
        $this->assertStringContainsString('Harun Turgut', $detail_html);
        $this->assertStringContainsString('Palu - Bingöl', $detail_html);
        $this->assertStringContainsString('Siverek', $detail_html);
        $this->assertStringContainsString('View source page', $detail_html);
        $this->assertStringContainsString('https://example.com/dezd-license', $detail_html);
        $this->assertStringContainsString('https://example.com/harun-license', $detail_html);
        $this->assertStringNotContainsString('Page 400', $detail_html);
        $this->assertStringNotContainsString('Page 52', $detail_html);
    }

    public function test_dictionary_search_matches_flex_apostrophe_headwords_with_ascii_input(): void
    {
        $headword = "\xE2\x80\x98sa";

        $summary = ll_tools_dictionary_import_rows([
            [
                'entry' => $headword,
                'definition' => 'apple',
                'source_id' => 'hayig-werner',
                'source_dictionary' => 'Hayıg/Werner',
                'dialects' => 'Çermik',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertSame(1, (int) ($summary['entries_created'] ?? 0));

        $_GET = [
            'll_dictionary_q' => "'sa",
            'll_dictionary_source' => 'hayig-werner',
        ];

        $html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString($headword, $html);
        $this->assertStringContainsString('apple', $html);
        $this->assertStringContainsString('Hayıg/Werner', $html);
        $this->assertStringContainsString('Çermik', $html);
    }

    public function test_dictionary_admin_pages_render_source_navigation_and_stacked_source_fields(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        ll_tools_update_dictionary_source_registry([
            [
                'id' => 'harun',
                'label' => 'Harun Turgut',
                'attribution_text' => 'Used with permission from Harun Turgut.',
                'attribution_url' => 'https://example.com/harun-license',
                'default_dialects' => ['Palu - Bingol'],
            ],
        ]);

        $previous_server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';

        ob_start();
        ll_tools_render_dictionary_import_page();
        $manager_html = (string) ob_get_clean();

        ob_start();
        ll_tools_render_dictionary_sources_page();
        $sources_html = (string) ob_get_clean();

        $_SERVER = $previous_server;

        $this->assertStringContainsString('Manage Dictionary Sources', $manager_html);
        $this->assertStringContainsString('tools.php?page=ll-dictionary-sources', $manager_html);
        $this->assertStringNotContainsString('ll_dictionary_skip_review_rows', $manager_html);
        $this->assertStringNotContainsString('Legacy Migration', $manager_html);
        $this->assertStringNotContainsString('Migrate Legacy Dictionary Table', $manager_html);
        $this->assertStringContainsString('Back to Dictionary Manager', $sources_html);
        $this->assertStringContainsString('ll-dictionary-sources-admin__rows', $sources_html);
        $this->assertStringContainsString('ll-dictionary-sources-admin__field--full', $sources_html);
        $this->assertStringContainsString('ll_dictionary_sources[0][attribution_url]', $sources_html);
        $this->assertStringContainsString('Harun Turgut', $sources_html);
    }

    public function test_dictionary_source_filter_matches_registered_label_against_short_import_source_id(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        ll_tools_update_dictionary_source_registry([
            [
                'id' => 'harun-turgut',
                'label' => 'Harun Turgut',
                'attribution_text' => 'Used with permission from Harun Turgut.',
                'attribution_url' => 'https://example.com/harun-license',
                'default_dialects' => ['Palu - Bingol'],
            ],
            [
                'id' => 'dezd',
                'label' => 'DEZD',
                'attribution_text' => 'Used with permission from DEZD.',
                'attribution_url' => 'https://example.com/dezd-license',
                'default_dialects' => [],
            ],
        ]);

        $summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Ava Alias Harun',
                'definition' => 'harun alias water',
                'entry_type' => 'noun',
                'source_id' => 'harun',
                'source_dictionary' => 'Palu - Bingol Harun Turgut',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Ava Alias Dezd',
                'definition' => 'dezd alias water',
                'entry_type' => 'noun',
                'source_id' => 'dezd',
                'source_dictionary' => 'DEZD',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertSame(2, (int) ($summary['entries_created'] ?? 0));

        $entry_id = ll_tools_dictionary_find_entry_by_title('Ava Alias Harun', 0);
        $this->assertGreaterThan(0, $entry_id);
        $senses = ll_tools_get_dictionary_entry_senses($entry_id);
        $this->assertSame('harun', (string) ($senses[0]['source_id'] ?? ''));

        $results = ll_tools_dictionary_query_entries([
            'source_ids' => ['harun-turgut'],
            'page' => 1,
            'per_page' => 10,
            'sense_limit' => 3,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ]);

        $this->assertSame(1, (int) ($results['total'] ?? 0));
        $this->assertSame('Ava Alias Harun', (string) ($results['items'][0]['title'] ?? ''));

        $_GET = [
            'll_dictionary_source' => 'harun-turgut',
        ];

        $html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('Ava Alias Harun', $html);
        $this->assertStringContainsString('harun alias water', $html);
        $this->assertStringNotContainsString('Ava Alias Dezd', $html);
        $this->assertStringNotContainsString('No entries matched this filter yet.', $html);
    }

    public function test_dictionary_scope_filter_index_refreshes_after_source_and_entry_updates(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $wordset = wp_insert_term('Dictionary Cache Wordset', 'wordset', ['slug' => 'dictionary-cache-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, 'll_language', 'zza');

        ll_tools_update_dictionary_source_registry([
            [
                'id' => 'harun',
                'label' => 'Harun Turgut',
                'attribution_text' => 'Original attribution.',
                'attribution_url' => 'https://example.com/harun',
                'default_dialects' => ['Palu - Bingöl'],
            ],
        ]);

        $summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Ava',
                'definition' => 'water',
                'entry_type' => 'noun',
                'source_id' => 'harun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'wordset_id' => $wordset_id,
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertSame(1, (int) ($summary['entries_created'] ?? 0));

        $this->prepareBrowseLookup();
        $initial_index = ll_tools_dictionary_get_scope_filter_index($wordset_id);
        $this->assertSame(['A'], (array) ($initial_index['letters'] ?? []));
        $this->assertContains('Palu - Bingöl', (array) ($initial_index['dialect_options'] ?? []));
        $this->assertSame('noun', (string) ($initial_index['pos_options'][0]['slug'] ?? ''));
        $this->assertSame('Harun Turgut', (string) ($initial_index['source_options'][0]['label'] ?? ''));

        ll_tools_update_dictionary_source_registry([
            [
                'id' => 'harun',
                'label' => 'Harun Updated',
                'attribution_text' => 'Updated attribution.',
                'attribution_url' => 'https://example.com/harun-updated',
                'default_dialects' => ['Palu - Bingöl'],
            ],
        ]);

        $updated_index = ll_tools_dictionary_get_scope_filter_index($wordset_id);
        $this->assertSame('Harun Updated', (string) ($updated_index['source_options'][0]['label'] ?? ''));

        $follow_up_summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Êvar',
                'definition' => 'evening',
                'entry_type' => 'noun',
                'source_id' => 'harun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'wordset_id' => $wordset_id,
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertSame(1, (int) ($follow_up_summary['entries_created'] ?? 0));
        $this->assertContains('Ê', ll_tools_dictionary_get_available_letters($wordset_id));
        $this->assertNotContains('Î', ll_tools_dictionary_get_available_letters($wordset_id));
    }

    public function test_dictionary_query_cache_refreshes_after_linked_word_updates(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $entry_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Dar',
                'definition' => 'tree',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertIsArray($entry_result);
        $entry_id = (int) ($entry_result['entry_id'] ?? 0);
        $this->assertGreaterThan(0, $entry_id);

        $palu_wordset = wp_insert_term('Palu Cache Wordset', 'wordset', ['slug' => 'palu-cache-wordset']);
        $bingol_wordset = wp_insert_term('Bingol Cache Wordset', 'wordset', ['slug' => 'bingol-cache-wordset']);
        $this->assertIsArray($palu_wordset);
        $this->assertIsArray($bingol_wordset);
        $palu_wordset_id = (int) $palu_wordset['term_id'];
        $bingol_wordset_id = (int) $bingol_wordset['term_id'];

        $palu_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Dar',
        ]);
        update_post_meta($palu_word_id, 'word_translation', 'tree');
        wp_set_object_terms($palu_word_id, [$palu_wordset_id], 'wordset', false);
        $this->assertIsArray(ll_tools_assign_dictionary_entry_to_word($palu_word_id, $entry_id, ''));

        $first_query = ll_tools_dictionary_query_entries([
            'search' => 'Dar',
            'page' => 1,
            'per_page' => 5,
            'sense_limit' => 1,
            'linked_word_limit' => 4,
            'post_status' => ['publish'],
        ]);

        $this->assertSame(1, (int) ($first_query['total'] ?? 0));
        $first_item = (array) (($first_query['items'][0] ?? []));
        $this->assertSame(1, (int) ($first_item['linked_word_count'] ?? 0));
        $this->assertSame(['Palu Cache Wordset'], array_values(array_map('strval', (array) ($first_item['wordset_names'] ?? []))));

        $bingol_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Dar',
        ]);
        update_post_meta($bingol_word_id, 'word_translation', 'tree');
        wp_set_object_terms($bingol_word_id, [$bingol_wordset_id], 'wordset', false);
        $this->assertIsArray(ll_tools_assign_dictionary_entry_to_word($bingol_word_id, $entry_id, ''));

        $second_query = ll_tools_dictionary_query_entries([
            'search' => 'Dar',
            'page' => 1,
            'per_page' => 5,
            'sense_limit' => 1,
            'linked_word_limit' => 4,
            'post_status' => ['publish'],
        ]);

        $this->assertSame(1, (int) ($second_query['total'] ?? 0));
        $second_item = (array) (($second_query['items'][0] ?? []));
        $wordset_names = array_values(array_map('strval', (array) ($second_item['wordset_names'] ?? [])));
        sort($wordset_names);
        $this->assertSame(['Bingol Cache Wordset', 'Palu Cache Wordset'], $wordset_names);
        $this->assertSame(2, (int) ($second_item['linked_word_count'] ?? 0));
    }

    public function test_dictionary_query_batches_linked_word_counts_for_visible_entries(): void
    {
        $entry_ids = [];
        foreach (['Batch Alpha', 'Batch Bravo', 'Batch Charlie'] as $title) {
            $entry_ids[] = self::factory()->post->create([
                'post_type' => 'll_dictionary_entry',
                'post_status' => 'publish',
                'post_title' => $title,
            ]);
        }

        foreach ([$entry_ids[0], $entry_ids[0], $entry_ids[2]] as $index => $entry_id) {
            $word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => 'Batch Linked Word ' . $index,
            ]);
            update_post_meta($word_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, $entry_id);
        }
        ll_tools_bump_dictionary_browser_cache_version();

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            if (str_contains($query, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY)) {
                $queries[] = $query;
            }
            return $query;
        };
        add_filter('query', $capture);
        try {
            $result = ll_tools_dictionary_query_entries([
                'page' => 1,
                'per_page' => 3,
                'sense_limit' => 1,
                'linked_word_limit' => 0,
                'post_status' => ['publish'],
            ]);
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertCount(3, (array) ($result['items'] ?? []));
        $counts = array_map(static function (array $item): int {
            return (int) ($item['linked_word_count'] ?? 0);
        }, (array) ($result['items'] ?? []));
        sort($counts);
        $this->assertSame([0, 1, 2], $counts);
        $aggregate_queries = array_values(array_filter($queries, static function (string $query): bool {
            return str_contains($query, 'COUNT(DISTINCT p.ID)');
        }));
        $queries_sql = implode("\n", $queries);
        $this->assertCount(1, $aggregate_queries, $queries_sql);
        $this->assertStringContainsString('GROUP BY pm.meta_value', $aggregate_queries[0]);
        $this->assertStringNotContainsString('SQL_CALC_FOUND_ROWS', $queries_sql);
    }

    public function test_dictionary_query_cache_stores_ordered_ids_and_hydrates_equivalent_result(): void
    {
        global $wpdb;

        $entry_ids = [];
        foreach (['Compact Cache Alpha', 'Compact Cache Bravo', 'Compact Cache Charlie'] as $title) {
            $result = ll_tools_dictionary_upsert_entry_from_rows([[
                'entry' => $title,
                'definition' => 'Compact cache definition for ' . $title,
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ]], [
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ]);
            $this->assertIsArray($result);
            $entry_ids[] = (int) ($result['entry_id'] ?? 0);
        }
        $this->assertNotContains(0, $entry_ids);
        ll_tools_bump_dictionary_browser_cache_version();

        $args = [
            'search' => 'Compact Cache',
            'page' => 1,
            'per_page' => 3,
            'sense_limit' => 2,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ];
        $result = ll_tools_dictionary_query_entries($args);
        $result_ids = array_values(array_map(static function (array $item): int {
            return (int) ($item['id'] ?? 0);
        }, (array) ($result['items'] ?? [])));
        $this->assertCount(3, $result_ids);

        $option_name = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT option_name
             FROM {$wpdb->options}
             WHERE option_name LIKE %s
             ORDER BY option_id DESC
             LIMIT 1",
            $wpdb->esc_like('_transient_ll_dict_query_entries_') . '%'
        ));
        $this->assertNotSame('', $option_name);
        $cached = get_option($option_name);
        $this->assertIsArray($cached);
        $this->assertSame(
            LL_TOOLS_DICTIONARY_QUERY_CACHE_PAYLOAD_SCHEMA,
            (int) ($cached['_ll_tools_dictionary_query_cache_schema'] ?? 0)
        );
        $this->assertArrayNotHasKey('items', $cached);
        $this->assertSame($result_ids, array_values(array_map('intval', (array) ($cached['entry_ids'] ?? []))));

        $expected_metadata = $result;
        unset($expected_metadata['items']);
        $this->assertSame($expected_metadata, (array) ($cached['metadata'] ?? []));
        $this->assertLessThan(strlen(serialize($result)), strlen(serialize($cached)));

        $hydrated = ll_tools_dictionary_query_entries_hydrate_cached_payload($cached, 2, 0, [], []);
        $this->assertSame($result, $hydrated);
        $this->assertSame($result, ll_tools_dictionary_query_entries($args));
    }

    public function test_dictionary_compact_query_cache_hydration_fault_is_retryable_and_not_published_as_partial(): void
    {
        global $wpdb;

        $upserted = ll_tools_dictionary_upsert_entry_from_rows([[
            'entry' => 'Compact Fault Source',
            'definition' => 'compact fault definition',
            'entry_type' => 'noun',
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $this->assertIsArray($upserted);
        $entry_id = (int) ($upserted['entry_id'] ?? 0);
        $this->assertGreaterThan(0, $entry_id);
        ll_tools_bump_dictionary_browser_cache_version();

        $args = [
            'search' => 'Compact Fault Source',
            'page' => 1,
            'per_page' => 5,
            'sense_limit' => 2,
            'linked_word_limit' => 0,
            'post_status' => ['publish'],
        ];
        $first = ll_tools_dictionary_query_entries($args);
        $this->assertContains($entry_id, array_column((array) ($first['items'] ?? []), 'id'));

        $entry_cache_args = ll_tools_dictionary_entry_data_cache_args($entry_id, 2, 0, [], []);
        $entry_cache_key = ll_tools_dictionary_browser_build_cache_key('entry_data', $entry_cache_args);
        delete_transient($entry_cache_key);
        wp_cache_delete($entry_cache_key, LL_TOOLS_DICTIONARY_BROWSER_CACHE_GROUP);
        $entry_request_cache =& ll_tools_dictionary_entry_data_request_cache();
        $entry_request_cache = [];
        clean_post_cache($entry_id);

        $fault_count = 0;
        $fail_meta_hydration = static function (string $query) use ($wpdb, &$fault_count): string {
            if (
                $fault_count === 0
                && stripos($query, "FROM {$wpdb->postmeta}") !== false
                && stripos($query, 'post_id IN (') !== false
            ) {
                $fault_count++;
                return "SELECT post_id, meta_key, meta_value FROM {$wpdb->prefix}missing_dictionary_compact_meta";
            }
            return $query;
        };

        add_filter('query', $fail_meta_hydration);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $failed = ll_tools_dictionary_query_entries($args);
        } finally {
            $wpdb->suppress_errors($previous_suppress_errors);
            remove_filter('query', $fail_meta_hydration);
        }

        $this->assertSame(1, $fault_count);
        $this->assertTrue((bool) ($failed['retryable'] ?? false));
        $this->assertSame('dictionary_source_incomplete', (string) ($failed['error_code'] ?? ''));
        $this->assertSame([], (array) ($failed['items'] ?? []));

        $retried = ll_tools_dictionary_query_entries($args);
        $this->assertFalse((bool) ($retried['retryable'] ?? false));
        $this->assertContains($entry_id, array_column((array) ($retried['items'] ?? []), 'id'));
    }

    public function test_dictionary_query_cache_accepts_legacy_full_payloads(): void
    {
        $legacy = [
            'items' => [
                [
                    'id' => 321,
                    'title' => 'Legacy Cached Entry',
                    'translation' => 'legacy value',
                ],
            ],
            'total' => 1,
            'page' => 1,
            'per_page' => 20,
            'total_pages' => 1,
            'search' => 'legacy',
        ];

        $this->assertSame(
            $legacy,
            ll_tools_dictionary_query_entries_hydrate_cached_payload($legacy, 3, 4, [], [])
        );
        $this->assertNull(ll_tools_dictionary_query_entries_hydrate_cached_payload([
            '_ll_tools_dictionary_query_cache_schema' => 999,
            'entry_ids' => [321],
            'metadata' => [],
        ], 3, 4, [], []));
    }

    public function test_dictionary_compact_query_cache_batch_primes_entry_transients(): void
    {
        $entry_ids = [];
        foreach (['Primed Cache Alpha', 'Primed Cache Bravo', 'Primed Cache Charlie', 'Primed Cache Delta'] as $title) {
            $entry_ids[] = self::factory()->post->create([
                'post_type' => 'll_dictionary_entry',
                'post_status' => 'publish',
                'post_title' => $title,
            ]);
        }
        ll_tools_bump_dictionary_browser_cache_version();

        foreach ($entry_ids as $entry_id) {
            $cache_args = ll_tools_dictionary_entry_data_cache_args($entry_id, 1, 0, [], []);
            $persistent_key = ll_tools_dictionary_browser_build_cache_key('entry_data', $cache_args);
            set_transient($persistent_key, [
                'id' => $entry_id,
                'title' => (string) get_the_title($entry_id),
            ], 10 * MINUTE_IN_SECONDS);
            wp_cache_delete($persistent_key, LL_TOOLS_DICTIONARY_BROWSER_CACHE_GROUP);
            wp_cache_delete('_transient_' . $persistent_key, 'options');
            wp_cache_delete('_transient_timeout_' . $persistent_key, 'options');
            clean_post_cache($entry_id);
        }

        $compact = [
            '_ll_tools_dictionary_query_cache_schema' => LL_TOOLS_DICTIONARY_QUERY_CACHE_PAYLOAD_SCHEMA,
            'entry_ids' => $entry_ids,
            'metadata' => [
                'total' => count($entry_ids),
                'page' => 1,
                'per_page' => count($entry_ids),
                'total_pages' => 1,
            ],
        ];

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };
        add_filter('query', $capture);
        try {
            $hydrated = ll_tools_dictionary_query_entries_hydrate_cached_payload($compact, 1, 0, [], []);
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertIsArray($hydrated);
        $this->assertSame($entry_ids, array_values(array_map(static function (array $item): int {
            return (int) ($item['id'] ?? 0);
        }, (array) ($hydrated['items'] ?? []))));

        $entry_transient_queries = array_values(array_filter($queries, static function (string $query): bool {
            return str_contains($query, '_transient_ll_dict_entry_data_');
        }));
        $this->assertCount(1, $entry_transient_queries, implode("\n", $queries));
        $this->assertStringContainsString(' IN (', $entry_transient_queries[0]);
        $this->assertStringNotContainsString('COUNT(DISTINCT p.ID)', implode("\n", $queries));
    }

    public function test_find_entry_by_title_backfills_lookup_meta_without_wordset_join_regression(): void
    {
        $wordset = wp_insert_term('Legacy Dictionary Wordset', 'wordset', ['slug' => 'legacy-dictionary-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Legacy Dar',
        ]);
        update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY, $wordset_id);
        delete_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY);

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('query', $capture);
        try {
            $resolved_id = ll_tools_dictionary_find_entry_by_title('Legacy Dar', $wordset_id);
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertSame($entry_id, $resolved_id);
        $this->assertSame('legacy dar', (string) get_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_LOOKUP_TITLE_META_KEY, true));

        $queries_sql = implode("\n", $queries);
        $this->assertStringContainsString('ll_dictionary_entry_lookup_title', $queries_sql);
        $this->assertStringNotContainsString('ll_dictionary_entry_wordset_id', $queries_sql);
        $this->assertStringNotContainsString('CAST(COALESCE', $queries_sql);
        $this->assertStringNotContainsString('ORDER BY p.ID ASC LIMIT 1', $queries_sql);
    }

    public function test_dictionary_letter_browse_avoids_search_meta_join_regression(): void
    {
        global $wpdb;

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $first = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Dar',
                'definition' => 'tree',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $second = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Dımılki',
                'definition' => 'Zazaki',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertIsArray($first);
        $this->assertIsArray($second);
        ll_tools_bump_dictionary_browser_cache_version();

        $queries = [];
        $capture = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('query', $capture);
        try {
            $results = ll_tools_dictionary_query_entries([
                'letter' => 'D',
                'page' => 1,
                'per_page' => 10,
                'sense_limit' => 1,
                'linked_word_limit' => 0,
                'post_status' => ['publish'],
            ]);
        } finally {
            remove_filter('query', $capture);
        }

        $this->assertSame(2, (int) ($results['total'] ?? 0));
        $browse_queries_sql = implode("\n", array_filter($queries, static function (string $query) use ($wpdb): bool {
            return strpos($query, "FROM {$wpdb->posts} p") !== false;
        }));
        $this->assertStringContainsString('BINARY TRIM(p.post_title) LIKE BINARY', $browse_queries_sql);
        $this->assertStringContainsString("p.post_type = 'll_dictionary_entry'", $browse_queries_sql);
        $this->assertStringNotContainsString('ll_dictionary_entry_lookup_title', $browse_queries_sql);
        $this->assertStringNotContainsString('lookup_title.meta_value LIKE', $browse_queries_sql);
        $this->assertStringNotContainsString('lookup_translation.meta_value', $browse_queries_sql);
        $this->assertStringNotContainsString('search_index.meta_value', $browse_queries_sql);
    }

    public function test_dictionary_entry_detail_spans_multiple_wordsets_when_words_share_one_entry(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $entry_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Dar',
                'definition' => 'tree',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertIsArray($entry_result);
        $entry_id = (int) ($entry_result['entry_id'] ?? 0);
        $this->assertGreaterThan(0, $entry_id);

        $palu_wordset = wp_insert_term('Palu Wordset', 'wordset', ['slug' => 'palu-wordset']);
        $bingol_wordset = wp_insert_term('Bingol Wordset', 'wordset', ['slug' => 'bingol-wordset']);
        $this->assertIsArray($palu_wordset);
        $this->assertIsArray($bingol_wordset);
        $palu_wordset_id = (int) $palu_wordset['term_id'];
        $bingol_wordset_id = (int) $bingol_wordset['term_id'];

        $palu_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Dar',
        ]);
        update_post_meta($palu_word_id, 'word_translation', 'tree');
        wp_set_object_terms($palu_word_id, [$palu_wordset_id], 'wordset', false);

        $bingol_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Dar',
        ]);
        update_post_meta($bingol_word_id, 'word_translation', 'tree');
        wp_set_object_terms($bingol_word_id, [$bingol_wordset_id], 'wordset', false);

        $first_link_result = ll_tools_assign_dictionary_entry_to_word($palu_word_id, $entry_id, '');
        $second_link_result = ll_tools_assign_dictionary_entry_to_word($bingol_word_id, $entry_id, '');
        $this->assertIsArray($first_link_result);
        $this->assertIsArray($second_link_result);

        $scope_wordset_ids = ll_tools_get_dictionary_entry_scope_wordset_ids($entry_id);
        sort($scope_wordset_ids);
        $expected_scope_ids = [$palu_wordset_id, $bingol_wordset_id];
        sort($expected_scope_ids);
        $this->assertSame($expected_scope_ids, $scope_wordset_ids);
        $this->assertSame(0, ll_tools_get_dictionary_entry_wordset_id($entry_id));

        $_GET = [
            'll_dictionary_q' => 'Dar',
        ];

        $search_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('Palu Wordset', $search_html);
        $this->assertStringContainsString('Bingol Wordset', $search_html);

        $_GET = [
            'll_dictionary_entry' => (string) $entry_id,
        ];

        $detail_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('Palu Wordset', $detail_html);
        $this->assertStringContainsString('Bingol Wordset', $detail_html);
    }

    public function test_dictionary_snapshot_override_and_undo_preserve_linked_words(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        ll_tools_update_dictionary_source_registry([
            [
                'id' => 'dezd',
                'label' => 'DEZD',
                'attribution_text' => 'Original DEZD attribution.',
                'attribution_url' => 'https://example.com/dezd',
                'default_dialects' => [],
            ],
            [
                'id' => 'harun',
                'label' => 'Harun Turgut',
                'attribution_text' => 'Original Harun attribution.',
                'attribution_url' => 'https://example.com/harun',
                'default_dialects' => ['Palu - Bingöl'],
            ],
        ]);

        $dar_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Dar',
                'definition' => 'tree',
                'entry_type' => 'noun',
                'source_dictionary' => 'Harun Turgut',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $this->assertIsArray($dar_result);

        $roc_result = ll_tools_dictionary_upsert_entry_from_rows([
            [
                'entry' => 'Roc',
                'definition' => 'day',
                'entry_type' => 'noun',
                'source_dictionary' => 'DEZD',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);
        $this->assertIsArray($roc_result);

        $dar_entry_id = (int) ($dar_result['entry_id'] ?? 0);
        $roc_entry_id = (int) ($roc_result['entry_id'] ?? 0);
        $this->assertGreaterThan(0, $dar_entry_id);
        $this->assertGreaterThan(0, $roc_entry_id);

        $dar_import_key = ll_tools_get_dictionary_entry_import_key($dar_entry_id, true);
        $this->assertNotSame('', $dar_import_key);

        $palu_wordset = wp_insert_term('Palu Snapshot Wordset', 'wordset', ['slug' => 'palu-snapshot-wordset']);
        $bingol_wordset = wp_insert_term('Bingol Snapshot Wordset', 'wordset', ['slug' => 'bingol-snapshot-wordset']);
        $this->assertIsArray($palu_wordset);
        $this->assertIsArray($bingol_wordset);
        $palu_wordset_id = (int) $palu_wordset['term_id'];
        $bingol_wordset_id = (int) $bingol_wordset['term_id'];

        $palu_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Dar',
        ]);
        wp_set_object_terms($palu_word_id, [$palu_wordset_id], 'wordset', false);
        update_post_meta($palu_word_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, $dar_entry_id);

        $bingol_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Dar',
        ]);
        wp_set_object_terms($bingol_word_id, [$bingol_wordset_id], 'wordset', false);
        update_post_meta($bingol_word_id, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, $dar_entry_id);

        $snapshot = ll_tools_dictionary_build_snapshot();
        $this->assertSame(2, (int) ($snapshot['entry_count'] ?? 0));
        $this->assertSame('ll-tools-dictionary-snapshot', $snapshot['format'] ?? '');

        $snapshot['sources'] = [
            [
                'id' => 'dezd',
                'label' => 'DEZD',
                'attribution_text' => 'Updated DEZD attribution.',
                'attribution_url' => 'https://example.com/dezd-updated',
                'default_dialects' => ['Siverek'],
            ],
            [
                'id' => 'harun',
                'label' => 'Harun Turgut',
                'attribution_text' => 'Updated Harun attribution.',
                'attribution_url' => 'https://example.com/harun-updated',
                'default_dialects' => ['Palu - Bingöl'],
            ],
        ];

        $snapshot['entries'] = array_values(array_filter(array_map(static function (array $entry): ?array {
            if (($entry['title'] ?? '') === 'Roc') {
                return null;
            }
            if (($entry['title'] ?? '') === 'Dar') {
                $entry['translation'] = 'tree updated';
                $entry['senses'][0]['definition'] = 'tree updated';
                $entry['senses'][0]['source_id'] = 'harun';
                $entry['senses'][0]['source_dictionary'] = 'Harun Turgut';
                return $entry;
            }

            return $entry;
        }, (array) ($snapshot['entries'] ?? []))));

        $snapshot['entries'][] = [
            'import_key' => ll_tools_dictionary_generate_import_key(),
            'title' => 'Ava',
            'status' => 'publish',
            'translation' => 'water',
            'wordset' => null,
            'senses' => [
                [
                    'definition' => 'water',
                    'entry_type' => 'noun',
                    'entry_lang' => 'Zazaki',
                    'def_lang' => 'English',
                    'source_id' => 'dezd',
                    'source_dictionary' => 'DEZD',
                    'dialects' => ['Siverek'],
                    'translations' => [
                        'en' => 'water',
                    ],
                ],
            ],
        ];
        $snapshot['entry_count'] = count($snapshot['entries']);

        $job = ll_tools_dictionary_import_create_snapshot_job_from_snapshot($snapshot, [
            'snapshot_mode' => 'override',
        ], 'dictionary-site.json');
        $this->assertIsArray($job);
        $this->assertSame('running', $job['status']);
        $this->assertSame('backup', $job['phase']);
        $this->assertSame('', (string) ($job['backup_snapshot_path'] ?? ''));
        $this->assertFileExists((string) ($job['backup_snapshot_manifest_path'] ?? ''));

        while (is_array($job) && (string) ($job['status'] ?? '') === 'running') {
            $job = ll_tools_dictionary_import_process_job($job);
        }

        $this->assertIsArray($job);
        $this->assertSame('completed', $job['status']);
        $this->assertSame(1, (int) ($job['summary']['entries_created'] ?? 0));
        $this->assertGreaterThanOrEqual(1, (int) ($job['summary']['entries_updated'] ?? 0));
        $this->assertSame(1, (int) ($job['summary']['entries_deleted'] ?? 0));
        $this->assertFileExists((string) ($job['backup_snapshot_path'] ?? ''));

        $dar_entry_after_id = ll_tools_dictionary_find_entry_by_import_key($dar_import_key);
        $this->assertSame($dar_entry_id, $dar_entry_after_id);
        $this->assertContains($palu_word_id, ll_tools_get_dictionary_entry_word_ids($dar_entry_after_id, -1));
        $this->assertContains($bingol_word_id, ll_tools_get_dictionary_entry_word_ids($dar_entry_after_id, -1));
        $this->assertSame('tree updated', ll_tools_get_dictionary_entry_translation($dar_entry_after_id));
        $this->assertSame(0, ll_tools_dictionary_find_entry_by_title('Roc', 0));
        $this->assertGreaterThan(0, ll_tools_dictionary_find_entry_by_title('Ava', 0));

        $sources_after_override = ll_tools_get_dictionary_source_registry();
        $this->assertSame('Updated DEZD attribution.', $sources_after_override['dezd']['attribution_text'] ?? '');
        $this->assertSame('https://example.com/harun-updated', $sources_after_override['harun']['attribution_url'] ?? '');

        $history = ll_tools_dictionary_import_read_history();
        $this->assertNotEmpty($history);
        $latest_history = $history[0];
        $this->assertSame('snapshot', $latest_history['type'] ?? '');
        $this->assertSame('dictionary-site.json', $latest_history['source_label'] ?? '');

        $undo_job = ll_tools_dictionary_import_create_undo_job((string) ($latest_history['id'] ?? ''));
        $this->assertIsArray($undo_job);

        while (is_array($undo_job) && (string) ($undo_job['status'] ?? '') === 'running') {
            $undo_job = ll_tools_dictionary_import_process_job($undo_job);
        }

        $this->assertIsArray($undo_job);
        $this->assertSame('completed', $undo_job['status']);
        $this->assertSame($dar_entry_id, ll_tools_dictionary_find_entry_by_import_key($dar_import_key));
        $this->assertSame('tree', ll_tools_get_dictionary_entry_translation($dar_entry_id));
        $this->assertGreaterThan(0, ll_tools_dictionary_find_entry_by_title('Roc', 0));
        $this->assertSame(0, ll_tools_dictionary_find_entry_by_title('Ava', 0));
        $this->assertContains($palu_word_id, ll_tools_get_dictionary_entry_word_ids($dar_entry_id, -1));
        $this->assertContains($bingol_word_id, ll_tools_get_dictionary_entry_word_ids($dar_entry_id, -1));

        $history_after_undo = ll_tools_dictionary_import_read_history();
        $this->assertNotEmpty($history_after_undo);
        $this->assertSame('undo', $history_after_undo[0]['history_mode'] ?? '');
        $this->assertNotEmpty($history_after_undo[1]['undone_at'] ?? 0);

        $sources_after_undo = ll_tools_get_dictionary_source_registry();
        $this->assertSame('Original DEZD attribution.', $sources_after_undo['dezd']['attribution_text'] ?? '');
        $this->assertSame('https://example.com/harun', $sources_after_undo['harun']['attribution_url'] ?? '');
    }

    public function test_shortcode_starts_compact_and_exposes_language_specific_letter_browse(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $wordset = wp_insert_term('Zazaki Browse Wordset', 'wordset', ['slug' => 'zazaki-browse-wordset']);
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, 'll_language', 'zza');

        $summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Ava',
                'definition' => 'water',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Êvar',
                'definition' => 'evening',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'İnce',
                'definition' => 'thin',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Ûsiv',
                'definition' => 'something',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'wordset_id' => $wordset_id,
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertSame(4, (int) ($summary['entries_created'] ?? 0));
        $this->prepareBrowseLookup();

        $_GET = [];
        $idle_queries = [];
        $query_watcher = static function (string $query) use (&$idle_queries): string {
            $idle_queries[] = $query;
            return $query;
        };
        add_filter('query', $query_watcher);
        try {
            $idle_html = do_shortcode(sprintf('[ll_dictionary wordset="%d"]', $wordset_id));
        } finally {
            remove_filter('query', $query_watcher);
        }
        $this->assertStringContainsString('ll-dictionary__toolbar is-collapsed', $idle_html);
        $this->assertStringContainsString('name="ll_dictionary_q"', $idle_html);
        $this->assertStringNotContainsString('ll-dictionary__results', $idle_html);
        $this->assertStringNotContainsString('Showing 1-20', $idle_html);
        $this->assertStringContainsString('data-ll-dictionary-toolbar-deferred="1"', $idle_html);
        $this->assertStringContainsString('ll-dictionary__toolbar-panel--deferred', $idle_html);
        $this->assertStringNotContainsString('name="ll_dictionary_scope[]"', $idle_html);
        $this->assertStringNotContainsString('Search settings', $idle_html);
        $this->assertStringNotContainsString('Search in languages', $idle_html);
        $this->assertStringNotContainsString('name="ll_dictionary_pos[]"', $idle_html);
        $this->assertStringNotContainsString('ll-dictionary__hint', $idle_html);
        $this->assertStringNotContainsString('ll-dictionary__letters', $idle_html);
        $this->assertStringNotContainsString('ll_dictionary_letter=', $idle_html);
        $this->assertStringContainsString('autocomplete="off"', $idle_html);
        $this->assertStringContainsString('data-ll-dictionary-form', $idle_html);
        $this->assertStringContainsString('toolname="searchLlToolsDictionary"', $idle_html);
        $this->assertStringContainsString('tooldescription="Searches the public LL Tools dictionary', $idle_html);
        $this->assertStringContainsString('toolautosubmit', $idle_html);
        $this->assertStringContainsString('toolparamdescription="Dictionary search query.', $idle_html);
        $this->assertStringContainsString('name="ll_dictionary_q"', $idle_html);
        $this->assertStringContainsString('autocomplete="off"', $idle_html);
        $this->assertStringContainsString('autocapitalize="none"', $idle_html);
        $this->assertStringContainsString('autocorrect="off"', $idle_html);
        $this->assertStringContainsString('spellcheck="false"', $idle_html);
        $this->assertStringNotContainsString(
            'GROUP BY BINARY LEFT(TRIM(p.post_title), 1)',
            implode("\n", $idle_queries)
        );

        $_GET = [
            'll_dictionary_letter' => 'Ê',
        ];
        $letter_html = do_shortcode(sprintf('[ll_dictionary wordset="%d"]', $wordset_id));
        $this->assertStringContainsString('Êvar', $letter_html);
        $this->assertStringNotContainsString('Ava', $letter_html);
        $this->assertStringContainsString('Showing 1-1 of 1', $letter_html);
        $this->assertStringContainsString('data-ll-dictionary-toolbar-deferred="0"', $letter_html);
        $this->assertStringContainsString('name="ll_dictionary_scope[]"', $letter_html);
        $this->assertStringContainsString('ll-dictionary__letters', $letter_html);
    }

    public function test_logged_in_unscoped_title_language_skips_full_dictionary_hydration(): void
    {
        global $wpdb;

        for ($index = 1; $index <= 24; $index++) {
            $entry_id = $this->createDictionaryLanguageEntry('Logged In Aggregate ' . $index, $index <= 6 ? 'English' : 'Zazaki');
            wp_cache_delete($entry_id, 'post_meta');
        }
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        ll_tools_bump_dictionary_browser_cache_version();

        $queries = [];
        $watcher = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };
        add_filter('query', $watcher);
        try {
            $language = ll_tools_dictionary_infer_title_language_code_from_entries(0);
        } finally {
            remove_filter('query', $watcher);
        }

        $sql = implode("\n", $queries);
        $this->assertSame('zza', $language);
        $this->assertSame(1, substr_count($sql, 'll_tools_dictionary_direct_language_candidates'));
        $this->assertStringNotContainsString(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'll_dictionary_entry' AND post_status = 'publish'",
            $sql
        );
        $this->assertStringNotContainsString("SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN", $sql);
        $this->assertNull(ll_tools_dictionary_browser_get_query_error());
    }

    public function test_logged_in_direct_language_aggregate_keeps_protected_dictionary_fallback(): void
    {
        $entry_id = $this->createDictionaryLanguageEntry('Protected Language', 'Zazaki');
        wp_update_post(['ID' => $entry_id, 'post_password' => 'protected']);
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        $this->assertNull(ll_tools_dictionary_get_unscoped_direct_title_language_counts());
        $this->assertNull(ll_tools_dictionary_browser_get_query_error());
    }

    public function test_logged_in_empty_dictionary_caches_completed_unknown_language(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        ll_tools_bump_dictionary_browser_cache_version();
        $key = ll_tools_dictionary_browser_build_cache_key('inferred_title_language', [
            'wordset_id' => 0,
            'normalizer' => 2,
            'viewer' => ll_tools_dictionary_viewer_cache_key(),
        ]);

        $this->assertSame('', ll_tools_dictionary_infer_title_language_code_from_entries(0));
        $this->assertNull(ll_tools_dictionary_browser_get_query_error());
        $this->assertSame('', get_transient($key));
    }

    public function test_logged_in_title_language_inference_keeps_private_scope_visibility(): void
    {
        $wordset = wp_insert_term('Private Language Aggregate ' . wp_generate_password(6, false), 'wordset');
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $this->createDictionaryLanguageEntry('Visible English Aggregate', 'English');
        $this->createDictionaryLanguageEntry('Private Zazaki Aggregate One', 'Zazaki', '', $wordset_id);
        $this->createDictionaryLanguageEntry('Private Zazaki Aggregate Two', 'Zazaki', '', $wordset_id);
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        ll_tools_bump_dictionary_browser_cache_version();

        $this->assertSame('en', ll_tools_dictionary_infer_title_language_code_from_entries(0));
        $this->assertNull(ll_tools_dictionary_browser_get_query_error());
    }

    public function test_title_language_aggregate_fault_does_not_scan_or_cache_empty_language(): void
    {
        global $wpdb;

        $this->createDictionaryLanguageEntry('Aggregate Source Retry', 'Zazaki');
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        ll_tools_bump_dictionary_browser_cache_version();
        $key = ll_tools_dictionary_browser_build_cache_key('inferred_title_language', [
            'wordset_id' => 0,
            'normalizer' => 2,
            'viewer' => ll_tools_dictionary_viewer_cache_key(),
        ]);
        $queries = [];
        $fault = static function (string $query) use ($wpdb, &$queries): string {
            $queries[] = $query;
            return strpos($query, 'll_tools_dictionary_direct_language_candidates') !== false
                ? "SELECT raw_language FROM {$wpdb->prefix}missing_dictionary_language_aggregate"
                : $query;
        };
        add_filter('query', $fault);
        $previous_suppress_errors = $wpdb->suppress_errors(true);
        try {
            $this->assertSame('', ll_tools_dictionary_infer_title_language_code_from_entries(0));
        } finally {
            remove_filter('query', $fault);
            $wpdb->suppress_errors($previous_suppress_errors);
        }

        $this->assertInstanceOf(WP_Error::class, ll_tools_dictionary_browser_get_query_error());
        $this->assertFalse(get_transient($key));
        $this->assertStringNotContainsString(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'll_dictionary_entry' AND post_status = 'publish'",
            implode("\n", $queries)
        );
        ll_tools_dictionary_browser_clear_query_error();
        $this->assertSame('zza', ll_tools_dictionary_infer_title_language_code_from_entries(0));
    }

    public function test_anonymous_unscoped_title_language_uses_grouped_direct_meta_majority(): void
    {
        $this->createDictionaryLanguageEntry('Aggregate English', 'English');
        $this->createDictionaryLanguageEntry('Aggregate Zazaki One', 'Zazaki');
        $this->createDictionaryLanguageEntry('Aggregate Zazaki Two', 'Zazaki');
        wp_set_current_user(0);
        ll_tools_bump_dictionary_browser_cache_version();

        $queries = [];
        $query_watcher = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };
        add_filter('query', $query_watcher);
        try {
            $language = ll_tools_dictionary_infer_title_language_code_from_entries(0);
        } finally {
            remove_filter('query', $query_watcher);
        }

        $this->assertSame('zza', $language);
        $this->assertStringContainsString('ll_tools_dictionary_direct_language_candidates', implode("\n", $queries));
    }

    public function test_anonymous_unscoped_title_language_merges_raw_language_aliases(): void
    {
        $this->createDictionaryLanguageEntry('Alias English One', 'English');
        $this->createDictionaryLanguageEntry('Alias English Two', 'English');
        $this->createDictionaryLanguageEntry('Alias Zazaki Label', 'Zazaki');
        $this->createDictionaryLanguageEntry('Alias Zza One', 'zza');
        $this->createDictionaryLanguageEntry('Alias Zza Two', 'zza');
        wp_set_current_user(0);
        ll_tools_bump_dictionary_browser_cache_version();

        $this->assertSame('zza', ll_tools_dictionary_infer_title_language_code_from_entries(0));
    }

    public function test_anonymous_unscoped_title_language_fast_path_skips_entry_id_and_meta_hydration(): void
    {
        global $wpdb;

        for ($index = 1; $index <= 20; $index++) {
            $this->createDictionaryLanguageEntry('Bounded Aggregate ' . $index, 'Zazaki');
        }
        wp_set_current_user(0);
        ll_tools_bump_dictionary_browser_cache_version();

        $queries = [];
        $query_watcher = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };
        add_filter('query', $query_watcher);
        try {
            $language = ll_tools_dictionary_infer_title_language_code_from_entries(0);
        } finally {
            remove_filter('query', $query_watcher);
        }

        $queries_sql = implode("\n", $queries);
        $this->assertSame('zza', $language);
        $this->assertSame(1, substr_count($queries_sql, 'll_tools_dictionary_direct_language_candidates'));
        $this->assertStringNotContainsString(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'll_dictionary_entry' AND post_status = 'publish'",
            $queries_sql
        );
        $this->assertStringNotContainsString(
            "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN",
            $queries_sql
        );
    }

    public function test_anonymous_unscoped_title_language_falls_back_for_structured_sense_language(): void
    {
        global $wpdb;

        $this->createDictionaryLanguageEntry('Structured Sense Language', '', 'Zazaki');
        wp_set_current_user(0);
        ll_tools_bump_dictionary_browser_cache_version();

        $queries = [];
        $query_watcher = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };
        add_filter('query', $query_watcher);
        try {
            $language = ll_tools_dictionary_infer_title_language_code_from_entries(0);
        } finally {
            remove_filter('query', $query_watcher);
        }

        $queries_sql = implode("\n", $queries);
        $this->assertSame('zza', $language);
        $this->assertStringContainsString('ll_tools_dictionary_direct_language_candidates', $queries_sql);
        $this->assertStringContainsString(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'll_dictionary_entry' AND post_status = 'publish'",
            $queries_sql
        );
    }

    public function test_title_language_inference_keeps_private_scope_and_logged_in_visibility(): void
    {
        $wordset = wp_insert_term('Inference Private Scope ' . wp_generate_password(6, false), 'wordset');
        $this->assertIsArray($wordset);
        $private_wordset_id = (int) $wordset['term_id'];
        update_term_meta($private_wordset_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');

        $this->createDictionaryLanguageEntry('Inference Shared English', 'English');
        $this->createDictionaryLanguageEntry('Inference Private Zazaki One', 'Zazaki', '', $private_wordset_id);
        $this->createDictionaryLanguageEntry('Inference Private Zazaki Two', 'Zazaki', '', $private_wordset_id);
        ll_tools_bump_dictionary_browser_cache_version();

        wp_set_current_user(0);
        $this->assertSame('en', ll_tools_dictionary_infer_title_language_code_from_entries(0));

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);
        $this->assertSame('zza', ll_tools_dictionary_infer_title_language_code_from_entries(0));
    }

    public function test_unscoped_dictionary_infers_zazaki_letters_and_keeps_i_buckets_distinct(): void
    {
        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $this->ensurePartOfSpeechTerm('noun', 'Noun');

        $summary = ll_tools_dictionary_import_rows([
            [
                'entry' => 'Lapik',
                'definition' => 'glove',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Işık',
                'definition' => 'light',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'İnce',
                'definition' => 'thin',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'ire',
                'definition' => 'this',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'ârd',
                'definition' => 'flour',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'ħer',
                'definition' => 'soil',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Çare',
                'definition' => 'remedy',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Şew',
                'definition' => 'night',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'Ûsiv',
                'definition' => 'Joseph',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'öf',
                'definition' => 'anger',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
            [
                'entry' => 'üniversite',
                'definition' => 'university',
                'entry_type' => 'noun',
                'entry_lang' => 'Zazaki',
                'def_lang' => 'English',
            ],
        ], [
            'entry_lang' => 'Zazaki',
            'def_lang' => 'English',
        ]);

        $this->assertSame(11, (int) ($summary['entries_created'] ?? 0));
        $this->prepareBrowseLookup();
        $this->assertSame('zza', ll_tools_dictionary_get_effective_title_language_code(0));

        $_GET = [];
        $idle_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('data-ll-dictionary-toolbar-deferred="1"', $idle_html);
        $this->assertStringContainsString('ll-dictionary__toolbar-panel--deferred', $idle_html);
        $this->assertStringNotContainsString('ll-dictionary__letters', $idle_html);

        wp_set_current_user(0);
        $_POST = [
            'action' => 'll_tools_dictionary_toolbar_bootstrap',
            'nonce' => wp_create_nonce('ll_tools_dictionary_live_search'),
            'base_url' => 'https://example.com/sozluk/',
            'wordset_id' => 0,
        ];
        $_REQUEST = $_POST;

        try {
            $toolbar = $this->run_json_endpoint(static function (): void {
                ll_tools_dictionary_handle_toolbar_bootstrap();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }

        $this->assertTrue((bool) ($toolbar['success'] ?? false));
        $toolbar_html = (string) ($toolbar['data']['html'] ?? '');
        $this->assertMatchesRegularExpression('/ll-dictionary__letter[^>]*>\s*Â\s*<\/a>/u', $toolbar_html);
        $this->assertMatchesRegularExpression('/ll-dictionary__letter[^>]*>\s*Ç\s*<\/a>/u', $toolbar_html);
        $this->assertMatchesRegularExpression('/ll-dictionary__letter[^>]*>\s*Ş\s*<\/a>/u', $toolbar_html);
        $this->assertMatchesRegularExpression('/ll-dictionary__letter[^>]*>\s*İ\s*<\/a>/u', $toolbar_html);
        $this->assertMatchesRegularExpression('/ll-dictionary__letter[^>]*>\s*Û\s*<\/a>/u', $toolbar_html);
        $this->assertMatchesRegularExpression('/ll-dictionary__letter[^>]*>\s*Ö\s*<\/a>/u', $toolbar_html);
        $this->assertMatchesRegularExpression('/ll-dictionary__letter[^>]*>\s*Ü\s*<\/a>/u', $toolbar_html);
        $this->assertDoesNotMatchRegularExpression('/ll-dictionary__letter[^>]*>\s*Î\s*<\/a>/u', $toolbar_html);
        $this->assertDoesNotMatchRegularExpression('/ll-dictionary__letter[^>]*>\s*Ħ\s*<\/a>/u', $toolbar_html);

        $_GET = [
            'll_dictionary_letter' => 'I',
        ];
        $dotless_i_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('Işık', $dotless_i_html);
        $this->assertStringNotContainsString('Lapik', $dotless_i_html);
        $this->assertStringNotContainsString('İnce', $dotless_i_html);
        $this->assertStringNotContainsString('ire', $dotless_i_html);
        $this->assertStringContainsString('Showing 1-1 of 1', $dotless_i_html);

        $_GET = [
            'll_dictionary_letter' => 'İ',
        ];
        $dotted_i_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('İnce', $dotted_i_html);
        $this->assertStringContainsString('ire', $dotted_i_html);
        $this->assertStringNotContainsString('Işık', $dotted_i_html);
        $this->assertStringNotContainsString('Lapik', $dotted_i_html);
        $this->assertStringContainsString('Showing 1-2 of 2', $dotted_i_html);

        $_GET = [
            'll_dictionary_letter' => 'Ç',
        ];
        $ccedilla_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('Çare', $ccedilla_html);
        $this->assertStringNotContainsString('Lapik', $ccedilla_html);
        $this->assertStringContainsString('Showing 1-1 of 1', $ccedilla_html);

        $_GET = [
            'll_dictionary_letter' => 'Ö',
        ];
        $oumlaut_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('öf', $oumlaut_html);
        $this->assertStringNotContainsString('Lapik', $oumlaut_html);
        $this->assertStringContainsString('Showing 1-1 of 1', $oumlaut_html);

        $_GET = [
            'll_dictionary_letter' => 'Ü',
        ];
        $uumlaut_html = do_shortcode('[ll_dictionary]');
        $this->assertStringContainsString('üniversite', $uumlaut_html);
        $this->assertStringNotContainsString('Lapik', $uumlaut_html);
        $this->assertStringContainsString('Showing 1-1 of 1', $uumlaut_html);
    }

    private function prepareBrowseLookup(): void
    {
        $this->assertTrue(ll_tools_install_dictionary_lookup_schema());
        ll_tools_schedule_dictionary_lookup_rebuild(true);
        for ($batch = 0; $batch < 20 && !ll_tools_dictionary_browse_lookup_is_ready(); $batch++) {
            ll_tools_dictionary_lookup_process_rebuild_batch();
        }
        $this->assertTrue(ll_tools_dictionary_browse_lookup_is_ready());
        ll_tools_bump_dictionary_browser_cache_version();
    }

    private function seedDictionaryEntriesDirectly(int $count, string $title_prefix): void
    {
        global $wpdb;

        $timestamp = current_time('mysql');
        $timestamp_gmt = current_time('mysql', true);
        for ($index = 1; $index <= $count; $index++) {
            $title = $title_prefix . ' ' . $index;
            $inserted = $wpdb->insert($wpdb->posts, [
                'post_author' => 0,
                'post_date' => $timestamp,
                'post_date_gmt' => $timestamp_gmt,
                'post_content' => '',
                'post_title' => $title,
                'post_excerpt' => '',
                'post_status' => 'publish',
                'comment_status' => 'closed',
                'ping_status' => 'closed',
                'post_password' => '',
                'post_name' => sanitize_title($title . '-' . $index),
                'to_ping' => '',
                'pinged' => '',
                'post_modified' => $timestamp,
                'post_modified_gmt' => $timestamp_gmt,
                'post_content_filtered' => '',
                'post_parent' => 0,
                'guid' => '',
                'menu_order' => 0,
                'post_type' => 'll_dictionary_entry',
                'post_mime_type' => '',
                'comment_count' => 0,
            ]);
            $this->assertSame(1, $inserted);
        }
    }

    private function createDictionaryLanguageEntry(
        string $title,
        string $direct_language = '',
        string $sense_language = '',
        int $wordset_id = 0
    ): int {
        $entry_id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => $title . ' ' . wp_generate_password(5, false),
        ]);
        if ($direct_language !== '') {
            update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_ENTRY_LANG_META_KEY, $direct_language);
        }
        if ($sense_language !== '') {
            update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [[
                'definition' => 'Structured definition',
                'entry_lang' => $sense_language,
            ]]);
        }
        if ($wordset_id > 0) {
            update_post_meta($entry_id, LL_TOOLS_DICTIONARY_ENTRY_WORDSET_META_KEY, $wordset_id);
            ll_tools_refresh_dictionary_entry_wordset_scope_meta($entry_id);
        }

        return (int) $entry_id;
    }

    private function ensurePartOfSpeechTerm(string $slug, string $label): void
    {
        $existing = get_term_by('slug', $slug, 'part_of_speech');
        if ($existing && !is_wp_error($existing)) {
            return;
        }

        $result = wp_insert_term($label, 'part_of_speech', ['slug' => $slug]);
        $this->assertTrue(is_array($result) || is_wp_error($result));
    }

    private function captureDictionaryRedirect(callable $callback): string
    {
        $redirect_url = '';
        $redirect_filter = static function ($location) use (&$redirect_url) {
            $redirect_url = (string) $location;
            throw new RuntimeException('redirect_intercepted');
        };

        add_filter('wp_redirect', $redirect_filter, 10, 1);

        try {
            $callback();
            $this->fail('Expected dictionary canonical redirect.');
        } catch (RuntimeException $e) {
            $this->assertSame('redirect_intercepted', $e->getMessage());
        } finally {
            remove_filter('wp_redirect', $redirect_filter, 10);
        }

        $this->assertNotSame('', $redirect_url);
        return $redirect_url;
    }

    /**
     * @return array<string, mixed>
     */
    private function run_json_endpoint(callable $callback): array
    {
        $die_handler = static function (): void {
            throw new RuntimeException('wp_die');
        };
        $die_filter = static function () use ($die_handler) {
            return $die_handler;
        };
        $die_ajax_filter = static function () use ($die_handler) {
            return $die_handler;
        };
        $doing_ajax_filter = static function (): bool {
            return true;
        };

        add_filter('wp_die_handler', $die_filter);
        add_filter('wp_die_ajax_handler', $die_ajax_filter);
        add_filter('wp_doing_ajax', $doing_ajax_filter);

        ob_start();
        try {
            $callback();
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_handler', $die_filter);
            remove_filter('wp_die_ajax_handler', $die_ajax_filter);
            remove_filter('wp_doing_ajax', $doing_ajax_filter);
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected JSON response payload.');
        return $decoded;
    }
}
