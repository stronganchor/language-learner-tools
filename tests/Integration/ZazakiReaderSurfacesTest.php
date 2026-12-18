<?php
declare(strict_types=1);

final class ZazakiReaderSurfacesTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        add_filter('ll_tools_zza_alphabet_enabled', '__return_true');
    }

    protected function tearDown(): void
    {
        remove_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        parent::tearDown();
    }

    public function test_only_known_dictionary_and_modern_reading_forms_get_markers(): void
    {
        $sources = [['id' => 'dezd'], ['id' => 'harun']];
        $this->assertStringContainsString('data-ll-zza>ğıla &amp; xıla</span>', ll_tools_dictionary_display_spelling('ğıla & xıla', $sources));
        $this->assertSame('zêrra safî', ll_tools_dictionary_display_spelling('zêrra safî', $sources));
        $this->assertSame('sıra', ll_tools_dictionary_display_spelling('sıra', []));
        $this->assertSame('sıra', ll_tools_dictionary_display_spelling('sıra', array_merge($sources, [['id' => 'other']])));
        $unit = ['source' => 'Kawğê', 'translations' => ['tr' => 'Kavga ışığı']];
        $reader = ll_tools_text_document_render_reader(['source_label' => 'Zazaki', 'reading_units' => [$unit]], 'tr');
        $this->assertSame(1, substr_count($reader, 'data-ll-zza'));
        $this->assertStringContainsString('data-ll-zza>Kawğê</span>', $reader);
        $this->assertStringContainsString('>Kavga ışığı</div>', $reader);
        $witness = ll_tools_text_document_render_reader(['source_label' => 'Zazaki', 'source_lines' => [['text' => 'Kauγé']]], 'tr');
        $this->assertStringNotContainsString('data-ll-zza', $witness);
    }

    public function test_both_alphabets_search_existing_headwords_only(): void
    {
        $this->assertEqualsCanonicalizing(['xıla', 'ğıla'], ll_tools_dictionary_zza_headword_variants('xila', 'headword'));
        $this->assertContains('dayki', ll_tools_dictionary_zza_headword_variants('daykî', 'all'));
        $this->assertContains('dayki', ll_tools_dictionary_zza_headword_variants("dayki\u{0302}", 'all'));
        $this->assertContains('xıği', ll_tools_dictionary_zza_headword_variants('xixî', 'headword'));
        $this->assertSame([], ll_tools_dictionary_zza_headword_variants('xila', 'tr'));
        $this->assertLessThanOrEqual(8, count(ll_tools_dictionary_zza_headword_variants(str_repeat('x', 101), 'all')));

        $id = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'ğıla',
        ]);
        ll_tools_dictionary_refresh_entry_search_meta($id);
        $this->assertContains($id, ll_tools_dictionary_query_entry_ids_from_search_meta('xila', ['publish'], 'headword', 0, '', 15));
        $rank = ll_tools_dictionary_get_entry_search_rank($id, 'xila', 'headword');
        $this->assertSame(0, $rank['bucket']);
        $this->assertSame('ğıla', get_post($id)->post_title);

        ll_tools_install_dictionary_lookup_schema();
        ll_tools_schedule_dictionary_lookup_rebuild(true);
        ll_tools_dictionary_lookup_process_rebuild_batch();
        $this->assertTrue(ll_tools_dictionary_lookup_is_ready());
        foreach (['xila', 'xil', 'xi', 'ğıla'] as $query) {
            $this->assertContains($id, ll_tools_dictionary_query_entry_ids_from_lookup_table($query, ['publish'], 'headword', 15), $query);
        }
        $this->assertNotContains($id, ll_tools_dictionary_query_entry_ids_from_lookup_table('xila', ['publish'], 'tr', 15));
    }

    public function test_word_audio_marks_only_a_plain_matching_caption(): void
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'A Turkish prompt',
        ]);
        $audio_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
        ]);
        update_post_meta($audio_id, 'audio_file_path', '/wp-content/uploads/zza-reader-test.mp3');
        update_post_meta($audio_id, 'recording_text', 'dayki');
        $render = static function (string $caption) use ($audio_id): string {
            return do_shortcode('[word_audio word_audio_id="' . $audio_id . '" translate="no"]' . $caption . '[/word_audio]');
        };
        $html = $render('dayki.');
        $this->assertStringContainsString('zza-reader-test.mp3', $html);
        $this->assertStringContainsString('data-ll-zza>dayki.</span>', $html);
        $this->assertSame(1, substr_count($html, 'data-ll-zza'));
        $this->assertStringNotContainsString('data-ll-zza', $render('Türkçe karşılığı'));
        $this->assertStringNotContainsString('data-ll-zza', $render('<span class="ll-phon-ipa">dayki</span>'));
        $this->assertSame('dayki', get_post_meta($audio_id, 'recording_text', true));
    }

    public function test_disabled_site_does_not_reinterpret_dictionary_text(): void
    {
        remove_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        add_filter('ll_tools_zza_alphabet_enabled', '__return_false');
        try {
            $this->assertSame('ğıla', ll_tools_dictionary_display_spelling('ğıla', [['id' => 'dezd']]));
            $this->assertSame([], ll_tools_dictionary_zza_headword_variants('xila', 'all'));
        } finally {
            remove_filter('ll_tools_zza_alphabet_enabled', '__return_false');
        }
    }
}
