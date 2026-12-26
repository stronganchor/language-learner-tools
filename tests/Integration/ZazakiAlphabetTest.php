<?php
declare(strict_types=1);

final class ZazakiAlphabetTest extends LL_Tools_TestCase
{
    protected function tearDown(): void
    {
        remove_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        remove_filter('ll_tools_zza_alphabet_enabled', '__return_false');
        parent::tearDown();
    }

    public function test_single_pass_and_unicode_cases(): void
    {
        $this->assertSame('Daykî lacek vana bidi.', ll_tools_zza_bedirxan('Dayki lacek vana bıdı.'));
        $this->assertSame('Daykî kêynek vana bore.', ll_tools_zza_bedirxan('Dayki kêynek vana bore.'));
        $this->assertSame('Încir Xele I i î x X ü â ê', ll_tools_zza_bedirxan("I\u{0307}ncır G\u{0306}ele I ı i x X ü â ê"));
        $this->assertSame('xila xila', ll_tools_zza_bedirxan('ğıla xıla'));
        $this->assertSame('Êya yo tirmixa.', ll_tools_zza_bedirxan('Êya yo tırmıxa.'));
    }

    public function test_isolated_controls_and_cached_html_keep_source(): void
    {
        add_filter('ll_tools_zza_alphabet_enabled', '__return_false');
        $this->assertSame('A &amp; B', ll_tools_zza_markup('A &amp; B'));
        $this->assertSame('', ll_tools_zza_switch());
        remove_filter('ll_tools_zza_alphabet_enabled', '__return_false');
        add_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        $this->assertTrue(ll_tools_zza_target_wordset(7970));
        $this->assertFalse(ll_tools_zza_target_wordset(8606));
        $this->assertStringContainsString('data-ll-zza-slot', ll_tools_zza_switch());
        $this->assertSame('<span lang="zza" data-ll-zza>Dayki &amp; ğıla</span>', ll_tools_zza_markup('Dayki &amp; ğıla'));
        $this->assertSame('', ll_tools_zza_markup(''));
    }

    public function test_subtitles_are_scoped_and_do_not_change_navigation_or_course_titles(): void
    {
        $hani = get_term(wp_insert_term('Hani', 'wordset')['term_id'], 'wordset');
        add_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        update_option('blogname', 'Another school');
        $this->assertSame('', ll_tools_zza_subtitle());
        $this->assertSame('', ll_tools_zza_subtitle($hani));
        update_option('blogname', 'Zazaca Öğren');
        $header = ll_tools_render_compact_site_header('');
        $this->assertStringContainsString('Zazaca Öğren <span class="ll-zza-subtitle" lang="zza" data-ll-zza>Zazaki Bımus</span>', $header);
        foreach ([
            'bingol-merkez' => 'Merkezê Çolig',
            'genc-sivan' => 'Darê Yêni – Siwan',
            'dicle' => 'Piran',
            'dersim' => 'Dêrsım',
            'aksaray' => 'Kurdasî Sukke Aksaray',
        ] as $slug => $text) {
            $term = get_term(wp_insert_term($slug, 'wordset', ['slug' => $slug])['term_id'], 'wordset');
            $subtitle = ll_tools_zza_subtitle($term);
            $this->assertStringContainsString('>' . $text . '</span>', $subtitle);
            $this->assertSame($slug !== 'aksaray', str_contains($subtitle, 'data-ll-zza'));
        }
        $meb = get_term(wp_insert_term('MEB Zazaki', 'wordset', ['slug' => 'meb'])['term_id'], 'wordset');
        $this->assertSame('', ll_tools_zza_subtitle($meb));
        $this->assertSame('Hani', ll_tools_get_wordset_page_display_title($hani));
        $item = ['term' => $hani, 'lesson_count' => 31];
        foreach ([
            ll_tools_wordset_buttons_shortcode_card_html($item, true),
            ll_tools_wordset_buttons_shortcode_card_html($item, false, 2),
            ll_tools_render_wordset_page_content($hani),
        ] as $html) {
            $this->assertSame(1, substr_count($html, '>Hêni</span>'));
            $this->assertMatchesRegularExpression('/aria-describedby="(ll-[-\\w]+)"[^>]*>.*?Hani <span class="ll-zza-subtitle" lang="zza" id="\\1">Hêni<\\/span>/s', $html);
        }
        remove_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        add_filter('ll_tools_zza_alphabet_enabled', '__return_false');
        $this->assertSame('', ll_tools_zza_subtitle($hani));
    }

    public function test_preference_is_personal_and_validated(): void
    {
        add_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        $reader = self::factory()->user->create(['role' => 'subscriber']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($reader);
        $die = static fn() => static function () { throw new RuntimeException('endofajax'); };
        add_filter('wp_die_ajax_handler', $die);
        add_filter('wp_doing_ajax', '__return_true');
        $saved = [$_REQUEST, $_POST];
        try {
            foreach (['bedirxan' => true, 'unknown' => false, 'jacobson' => true] as $choice => $allowed) {
                $_REQUEST = $_POST = [
                    'nonce' => wp_create_nonce('ll_zza_alphabet'), 'alphabet' => $choice, 'user_id' => $other,
                ];
                ob_start();
                try {
                    do_action('wp_ajax_ll_zza_alphabet');
                } catch (RuntimeException $e) {
                    $this->assertSame('endofajax', $e->getMessage());
                } finally {
                    $result = json_decode((string) ob_get_clean(), true);
                }
                $this->assertSame($allowed, $result['success']);
                $this->assertSame($allowed ? $choice : 'bedirxan', get_user_meta($reader, 'll_zza_alphabet', true));
                $this->assertSame('', get_user_meta($other, 'll_zza_alphabet', true));
            }
        } finally {
            [$_REQUEST, $_POST] = $saved;
            remove_filter('wp_die_ajax_handler', $die);
            remove_filter('wp_doing_ajax', '__return_true');
        }
    }

    public function test_written_search_accepts_both_forms_and_ipa_is_independent(): void
    {
        add_filter('ll_tools_zza_alphabet_enabled', '__return_true');
        $row = ['word_text' => 'Buğday', 'recording_text' => 'Ğele', 'recording_ipa' => 'ʁɛlɪ'];
        $this->assertTrue(ll_tools_ipa_keyboard_recording_matches_search($row, 'Xele', 'written'));
        $this->assertTrue(ll_tools_ipa_keyboard_recording_matches_search($row, 'Ğele', 'written'));
        $this->assertFalse(ll_tools_ipa_keyboard_recording_matches_search($row, 'Xele', 'transcription'));
        $this->assertFalse(ll_tools_ipa_keyboard_recording_matches_search($row, 'Buxday', 'written'));
    }
}
