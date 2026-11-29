<?php
declare(strict_types=1);

final class ZipaSettingsTest extends LL_Tools_TestCase {
    public function test_settings_and_word_aliases_are_isolated_to_the_selected_wordset(): void {
        $wordset = $this->createWordset();
        $other = $this->createWordset();
        $this->assertFalse(ll_tools_zipa_get_settings($wordset)['enabled']);
        $this->assertSame([], ll_tools_zipa_get_settings($wordset)['matcher']);

        $word = $this->createWord($wordset);
        $settings = [
            'enabled' => true,
            'audience' => 'everyone',
            'cardIds' => [$word],
            'ipaAliases' => [$word => ['kæt', 'kat']],
            'matcher' => [
                'confusableGraphemes' => ['p' => 'b'],
                'closeForms' => [$word => ['target' => 'kæt', 'heard' => ['kət']]],
            ],
        ];
        $this->assertTrue(ll_tools_zipa_save_settings($wordset, $settings));
        $this->assertSame(array_replace(ll_tools_zipa_default_settings(), $settings), ll_tools_zipa_get_settings($wordset));
        $this->assertSame(ll_tools_zipa_default_settings(), ll_tools_zipa_get_settings($other));

        $result = ll_tools_zipa_save_settings($other, $settings);
        $this->assertWPError($result);
        $this->assertSame('ll_zipa_invalid_word', $result->get_error_code());
        $this->assertSame(ll_tools_zipa_default_settings(), ll_tools_zipa_get_settings($other));
    }

    public function test_unrelated_recording_and_offsite_model_do_not_replace_existing_settings(): void {
        $wordset = $this->createWordset();
        $word = $this->createWord($wordset);
        $other_word = $this->createWord($wordset);
        $recording = self::factory()->post->create(['post_type' => 'word_audio', 'post_parent' => $other_word]);
        $valid = ['enabled' => true, 'audience' => 'managers'];
        $this->assertTrue(ll_tools_zipa_save_settings($wordset, $valid));

        $result = ll_tools_zipa_save_settings($wordset, ['cardReferences' => [$word => ['recordingId' => $recording]]]);
        $this->assertWPError($result);
        $this->assertSame('ll_zipa_invalid_recording', $result->get_error_code());

        $result = ll_tools_zipa_save_settings($wordset, ['browserModelManifestUrl' => 'https://external.example/model.json']);
        $this->assertWPError($result);
        $this->assertSame(array_replace(ll_tools_zipa_default_settings(), $valid), ll_tools_zipa_get_settings($wordset));
    }

    public function test_curated_settings_accept_one_thousand_ids_and_reject_an_oversized_deck(): void {
        $ids = range(10001, 11000);
        $this->assertSame($ids, ll_tools_zipa_sanitize_settings(['cardIds' => $ids])['cardIds']);

        $this->expectException(InvalidArgumentException::class);
        ll_tools_zipa_sanitize_settings(['cardIds' => [...$ids, 11001]]);
    }

    public function test_audio_attachment_references_require_reviewed_ipa_and_exclude_recording_ids(): void {
        foreach ([
            ['audioAttachmentId' => 27],
            ['audioAttachmentId' => 27, 'ipa' => ' '],
            ['audioAttachmentId' => 27, 'ipa' => 'gʷɛʃ', 'recordingId' => 28],
        ] as $reference) {
            try {
                ll_tools_zipa_sanitize_card_references([14 => $reference]);
                $this->fail('Invalid reference accepted.');
            } catch (InvalidArgumentException $error) {
                $this->assertStringContainsString('ZIPA setting', $error->getMessage());
            }
        }
    }

    public function test_sound_similarity_rejects_invalid_pairs_features_and_context_without_replacing_settings(): void {
        $wordset = $this->createWordset();
        $this->assertTrue(ll_tools_zipa_save_settings($wordset, ['enabled' => true]));
        foreach ([
            ['vowelPairs' => [['â', 'â']]],
            ['vowelPairs' => [['â', 'ae']]],
            ['consonantPairs' => [['k', 'q'], ['q', 'k']]],
            ['consonantPairs' => [['k', 'Q']]],
            ['consonantPairs' => [['h', "h'"]]],
            ['consonantPairs' => [['h', "'"]]],
            ['consonantPairs' => [['h', "'hhhhh"]]],
            ['consonantPairs' => [['h', "'h"], ["'h", 'h']]],
            ['consonantFeatures' => ['B' => [0, 'stop', true]]],
            ['consonantFeatures' => ['b' => [8, 'stop', true]]],
            ['consonantFeatures' => ['b' => [0, 'stop', 1]]],
            ['consonantFeatures' => ['b' => [0, 'in valid', true]]],
            ['consonantFeatures' => ['b' => [0, 'stop', true, false]]],
            ['vowelFeatures' => ['ae' => [0, 0, false]]],
            ['vowelFeatures' => ['a' => [7, 0, false]]],
            ['vowelFeatures' => ['a' => [0, -1, false]]],
            ['vowelFeatures' => ['a' => [0, 0, 'false']]],
            ['initialPharyngealVowels' => [['â', 'a']], 'vowelLetters' => 'aâ', 'pharyngeals' => []],
            ['initialPharyngealVowels' => [['â', 'a']], 'vowelLetters' => 'ae', 'pharyngeals' => ["'h"]],
            ['vowelLetters' => 'a-e'],
            ['pharyngeals' => "'h"],
            ['pharyngeals' => ["'hh"]],
            ['other' => []],
        ] as $invalid_rules) {
            $result = ll_tools_zipa_save_settings($wordset, ['matcher' => ['soundSimilarity' => $invalid_rules]]);
            $this->assertWPError($result);
            $this->assertSame('ll_zipa_invalid_setting', $result->get_error_code());
        }
        $this->assertSame(array_replace(ll_tools_zipa_default_settings(), ['enabled' => true]), ll_tools_zipa_get_settings($wordset));
    }

    public function test_settings_form_round_trips_linguistic_rules_and_model_reference(): void {
        require_once LL_TOOLS_BASE_PATH . 'includes/admin/zipa-settings.php';
        $home_filter = static fn(): string => 'https://zipa.example.org';
        add_filter('home_url', $home_filter);
        try {
            $wordset = $this->createWordset();
            $word = $this->createWord($wordset);
            $competitor = $this->createWord($wordset);
            $recording = self::factory()->post->create(['post_type' => 'word_audio', 'post_parent' => $word]);
            $settings = array_replace(ll_tools_zipa_default_settings(), [
                'enabled' => true,
                'browserModelManifestUrl' => '/uploads/models/tuned.json',
                'cardReferences' => [$word => ['recordingId' => $recording, 'title' => "'Baga", 'ipa' => 'ʕbæɢæ']],
                'ipaAliases' => [$word => ['ʔbaɡa']],
                'matcher' => [
                    'tiedPairs' => [],
                    'inputSymbols' => ['▁' => ' '],
                    'ipaReplacements' => [
                        ['from' => '̥', 'to' => '', 'followedBy' => ['', ' ']],
                        ['from' => "d\u{10784}", 'to' => 'dʷ'],
                    ],
                    'soundSimilarity' => [
                        'vowelPairs' => [['â', 'a'], ['â', 'e']],
                        'consonantPairs' => [['k', 'q'], ['s', 'z'], ['h', "'h"], ['tt', 'tttt']],
                        'initialPharyngealVowels' => [['â', 'a'], ['â', 'e']],
                        'vowelLetters' => 'aâeêiıou',
                        'pharyngeals' => ["'h", "'", 'ʕ'],
                        'vowelFeatures' => ['a' => [6, 2, false], 'â' => [5, 2, false], 'e' => [4, 0, false]],
                        'consonantFeatures' => [
                            'b' => [0, 'stop', true],
                            'v' => [0, 'fricative', true],
                            "'h" => [6, 'fricative', false],
                            "'" => [6, 'fricative', true],
                        ],
                    ],
                    'closeForms' => [$word => ['target' => 'ʕbæɢæ', 'heard' => ['baɢæ'], 'inactiveCompetitorWordId' => $competitor]],
                ],
                'stackCapture' => ['speechStartThreshold' => 0.04, 'silenceThreshold' => 0.02, 'feedbackHoldMs' => 900, 'closeMic' => true],
            ]);
            $input = ll_tools_zipa_admin_format_settings($settings);
            $this->assertTrue(ll_tools_zipa_admin_save_input($wordset, $input));
            $raw = get_term_meta($wordset, LL_TOOLS_ZIPA_SETTINGS_META_KEY, true);
            $this->assertIsString($raw);
            $this->assertMatchesRegularExpression('/^[\x20-\x7E]+$/D', $raw);
            $stored = ll_tools_zipa_get_settings($wordset);
            $settings['browserModelManifestUrl'] = 'https://zipa.example.org/uploads/models/tuned.json';
            $this->assertSame($settings, $stored);
        } finally {
            remove_filter('home_url', $home_filter);
        }
    }

    public function test_close_form_inactive_competitor_must_be_a_different_word_in_the_same_wordset(): void {
        $wordset = $this->createWordset();
        $word = $this->createWord($wordset);
        $other_word = $this->createWord($this->createWordset());
        $form = ['target' => 'baka', 'heard' => ['bæka']];
        foreach ([$word, $other_word, 0, null] as $id) {
            $settings = ['matcher' => ['closeForms' => [$word => $form + ['inactiveCompetitorWordId' => $id]]]];
            $this->assertWPError(ll_tools_zipa_save_settings($wordset, $settings));
        }
        $this->assertTrue(ll_tools_zipa_save_settings($wordset, ['matcher' => ['closeForms' => [$word => $form]]]));
        $this->assertSame($form, ll_tools_zipa_get_settings($wordset)['matcher']['closeForms'][$word]);
    }

    public function test_legacy_picture_duplicates_allow_unrelated_settings_and_a_new_unique_card(): void {
        $wordset = $this->createWordset();
        $first = $this->createWord($wordset);
        $second = $this->createWord($wordset);
        $unique = $this->createWord($wordset);
        $another_duplicate = $this->createWord($wordset);
        $picture = $this->createPicture('rss.png');
        foreach ([$first, $second, $another_duplicate] as $word) {
            update_post_meta($word, '_thumbnail_id', $picture);
        }
        update_post_meta($unique, '_thumbnail_id', $this->createPicture('w-logo-blue.png'));
        // Simulate a deck stored before picture validation existed.
        $legacy = ['enabled' => true, 'cardIds' => [$first, $second]];
        update_term_meta($wordset, LL_TOOLS_ZIPA_SETTINGS_META_KEY, wp_slash((string) wp_json_encode($legacy)));

        $legacy['audience'] = 'everyone';
        $this->assertTrue(ll_tools_zipa_save_settings($wordset, $legacy));
        $legacy['cardIds'][] = $unique;
        $this->assertTrue(ll_tools_zipa_save_settings($wordset, $legacy));
        $stored = get_term_meta($wordset, LL_TOOLS_ZIPA_SETTINGS_META_KEY, true);

        $legacy['cardIds'][] = $another_duplicate;
        $result = ll_tools_zipa_save_settings($wordset, $legacy);
        $this->assertWPError($result);
        $this->assertSame('ll_zipa_duplicate_picture', $result->get_error_code());
        $this->assertSame($stored, get_term_meta($wordset, LL_TOOLS_ZIPA_SETTINGS_META_KEY, true));
    }

    public function test_card_batch_rejects_byte_identical_photos_uploaded_under_different_attachment_ids(): void {
        $wordset = $this->createWordset();
        $first = $this->createWord($wordset);
        $second = $this->createWord($wordset);
        $picture = $this->createPicture('rss.png');
        $copy = $this->createPicture('rss.png');
        $this->assertNotSame($picture, $copy);
        $this->assertNotSame(get_attached_file($picture), get_attached_file($copy));
        update_post_meta($first, '_thumbnail_id', $picture);
        update_post_meta($second, '_thumbnail_id', $copy);

        $result = ll_tools_zipa_save_settings($wordset, ['cardIds' => [$first, $second]]);
        $this->assertWPError($result);
        $this->assertSame('ll_zipa_duplicate_picture', $result->get_error_code());
        $this->assertSame('', get_term_meta($wordset, LL_TOOLS_ZIPA_SETTINGS_META_KEY, true));
    }

    public function test_editing_a_card_cannot_reuse_another_cards_resized_or_masked_photo(): void {
        $wordset = $this->createWordset();
        $first = $this->createWord($wordset);
        $second = $this->createWord($wordset);
        $photo = $this->createPicture('rss.png');
        update_post_meta($first, '_thumbnail_id', $photo);
        update_post_meta($second, '_thumbnail_id', $this->createPicture('w-logo-blue.png'));
        $relative_file = (string) get_post_meta($photo, '_wp_attached_file', true);
        $resized_file = pathinfo($relative_file, PATHINFO_FILENAME) . '-12x12.png';
        wp_update_attachment_metadata($photo, [
            'width' => 24, 'height' => 24, 'file' => $relative_file,
            'sizes' => ['thumbnail' => ['file' => $resized_file, 'width' => 12, 'height' => 12, 'mime-type' => 'image/png']],
        ]);

        $use_https = static fn(string $url): string => set_url_scheme($url, 'https');
        add_filter('home_url', $use_https);
        add_filter('ll_tools_use_masked_image_proxy', '__return_true');
        try {
            $settings = ['cardIds' => [$first, $second]];
            $this->assertTrue(ll_tools_zipa_save_settings($wordset, $settings));
            $stored = get_term_meta($wordset, LL_TOOLS_ZIPA_SETTINGS_META_KEY, true);
            $resized = set_url_scheme((string) wp_get_attachment_image_url($photo, 'thumbnail'), 'https');
            $this->assertStringContainsString($resized_file, $resized);
            foreach ([add_query_arg('version', '4', $resized), ll_tools_get_masked_image_url($photo, 'small')] as $url) {
                $settings['cardReferences'][$second] = ['imageUrl' => $url];
                $result = ll_tools_zipa_save_settings($wordset, $settings);
                $this->assertWPError($result);
                $this->assertSame('ll_zipa_duplicate_picture', $result->get_error_code());
                $this->assertSame($stored, get_term_meta($wordset, LL_TOOLS_ZIPA_SETTINGS_META_KEY, true));
            }
        } finally {
            remove_filter('ll_tools_use_masked_image_proxy', '__return_true');
            remove_filter('home_url', $use_https);
        }
    }

    private function createPicture(string $filename): int {
        $attachment = self::factory()->attachment->create_upload_object(ABSPATH . WPINC . '/images/' . $filename);
        $this->assertIsInt($attachment);
        $this->assertFileExists(get_attached_file($attachment));
        return $attachment;
    }

    private function createWordset(): int {
        $term = wp_insert_term('ZIPA setting test ' . wp_generate_uuid4(), 'wordset');
        $this->assertIsArray($term);
        return (int) $term['term_id'];
    }

    private function createWord(int $wordset_id): int {
        $word = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'draft']);
        $this->assertIsArray(wp_set_object_terms($word, [$wordset_id], 'wordset'));
        return $word;
    }
}
